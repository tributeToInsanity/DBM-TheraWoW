<?php

declare(strict_types=1);

namespace AcExtract;

use AcExtract\Data\CreatureDb;
use AcExtract\Data\SpellDb;
use AcExtract\Dbm\ModuleParser;
use AcExtract\Extract\BossExtractor;
use AcExtract\Lua\JournalBuilder;
use AcExtract\Lua\JournalComposer;
use AcExtract\Lua\LuaWriter;
use AcExtract\Report\ModuleChanges;
use AcExtract\Report\TimerDiff;

/** Command line front end. */
final class App
{
    private const USAGE = <<<'TXT'
        Usage: ac-extract <command> [raid] [options]

        Commands:
          list             show the configured raids
          extract <raid>   parse the AzerothCore scripts, write data/ac/<raid>/<boss>.json
          diff <raid>      compare the extract with the DBM modules, write reports/timer-diff-<raid>.md
          lua <raid>       write data/generated/<Raid>.lua (journal data skeleton)
          journal <raid>   merge data/journal/<raid>/*.php with the extract,
                           write DBM-Journal/Data/<Raid>.lua
          all <raid>       extract, diff, lua and (if texts exist) journal

        Options:
          --ac=DIR     AzerothCore checkout            (default: <repo>/.refs/ac)
          --dbc=DIR    client DBC files (Spell.dbc...) (default: <repo>/.refs/client-dbc)
          --dbm=DIR    DBM addon folders               (default: <repo>)
          --out=DIR    where data/, reports/ and DBM-Journal/ go (default: <repo>)
          --boss=KEY   only this boss (extract only)
          --baseline=REF  git ref the DBM modules are compared with in the diff report
                          (default: upstream/main, skipped if it does not exist)

        TXT;

    private string $repo;

    /** @var resource */
    private $stdout;

    /** @var resource */
    private $stderr;

    /**
     * @param resource|null $stdout
     * @param resource|null $stderr
     */
    public function __construct(private readonly string $toolDir, $stdout = null, $stderr = null)
    {
        $this->repo = dirname($toolDir, 2);
        $this->stdout = $stdout ?? STDOUT;
        $this->stderr = $stderr ?? STDERR;
    }

    /** @param list<string> $argv */
    public function run(array $argv): int
    {
        $options = ['ac' => $this->repo . '/.refs/ac', 'dbc' => $this->repo . '/.refs/client-dbc', 'dbm' => $this->repo, 'out' => $this->repo, 'boss' => null, 'baseline' => null];
        $args = [];
        foreach ($argv as $arg) {
            if (preg_match('/^--(\w+)=(.*)$/', $arg, $m) && array_key_exists($m[1], $options)) {
                $options[$m[1]] = $m[2];
            } elseif ($arg === '-h' || $arg === '--help') {
                fwrite($this->stdout, self::USAGE);

                return 0;
            } elseif (str_starts_with($arg, '-')) {
                return $this->fail("Unknown option $arg");
            } else {
                $args[] = $arg;
            }
        }
        $command = $args[0] ?? null;
        if ($command === null) {
            fwrite($this->stdout, self::USAGE);

            return 1;
        }

        try {
            if ($command === 'list') {
                foreach ($this->raidKeys() as $key) {
                    $raid = $this->raid($key);
                    fwrite($this->stdout, sprintf("%-6s %s (%d bosses)\n", $key, $raid['name'], count($raid['bosses'])));
                }

                return 0;
            }
            if (!in_array($command, ['extract', 'diff', 'lua', 'journal', 'all'], true)) {
                return $this->fail("Unknown command $command");
            }
            if (!isset($args[1])) {
                return $this->fail("Missing raid. Configured: " . implode(', ', $this->raidKeys()));
            }
            $raid = $this->raid($args[1]);
            if ($command === 'extract' || $command === 'all') {
                $this->extract($raid, $options);
            }
            if ($command === 'diff' || $command === 'all') {
                $this->diff($raid, $options);
            }
            if ($command === 'lua' || $command === 'all') {
                $this->lua($raid, $options);
            }
            if ($command === 'journal' || ($command === 'all' && is_dir("{$options['out']}/data/journal/{$raid['key']}"))) {
                return $this->journal($raid, $options);
            }
        } catch (\RuntimeException $e) {
            return $this->fail($e->getMessage());
        }

        return 0;
    }

    /**
     * @param array<string,mixed> $raid
     * @param array<string,?string> $options
     */
    private function extract(array $raid, array $options): void
    {
        $ac = (string) $options['ac'];
        if (!is_dir("$ac/{$raid['scriptDir']}")) {
            throw new \RuntimeException("No scripts at $ac/{$raid['scriptDir']} (use --ac=DIR)");
        }
        $spells = $this->spellDb($options);
        $extractor = new BossExtractor($ac, $spells, CreatureDb::load($ac));
        $dir = "{$options['out']}/data/ac/{$raid['key']}";
        self::mkdir($dir);
        foreach ($raid['bosses'] as $boss) {
            if ($options['boss'] !== null && $options['boss'] !== $boss['key']) {
                continue;
            }
            $data = $extractor->extract($raid, $boss);
            file_put_contents("$dir/{$boss['key']}.json", self::json($data) . "\n");
            fwrite($this->stdout, sprintf(
                "  %-24s %3d schedules, %3d events, %2d transitions, %2d unparsed\n",
                $boss['key'],
                count($data['schedules']),
                count($data['events']),
                count($data['phaseTransitions']),
                count($data['unparsed'])
            ));
        }
        fwrite($this->stdout, "Wrote $dir/*.json\n");
    }

    /**
     * @param array<string,mixed> $raid
     * @param array<string,?string> $options
     */
    private function diff(array $raid, array $options): void
    {
        $extracts = $this->loadExtracts($raid, $options);
        $modules = [];
        foreach ($raid['bosses'] as $boss) {
            $path = "{$options['dbm']}/{$raid['dbmDir']}/{$boss['dbm']}";
            $modules[$boss['key']] = is_file($path) ? ModuleParser::fromFile($path, "{$raid['dbmDir']}/{$boss['dbm']}") : null;
        }
        $report = (new TimerDiff($this->spellDb($options)))->render($raid, $extracts, $modules, $this->moduleChanges($raid, $options));
        self::mkdir("{$options['out']}/reports");
        $file = "{$options['out']}/reports/timer-diff-{$raid['key']}.md";
        file_put_contents($file, $report);
        fwrite($this->stdout, "Wrote $file\n");
    }

    /**
     * "Changes against upstream" section of the diff report: every timer value
     * in the raid's DBM folder that differs from the baseline commit.
     *
     * @param array<string,mixed> $raid
     * @param array<string,?string> $options
     */
    private function moduleChanges(array $raid, array $options): ?string
    {
        $dbm = (string) $options['dbm'];
        $ref = $options['baseline'] ?? 'upstream/main';
        $base = self::git($dbm, 'merge-base', $ref, 'HEAD');
        if ($base === null) {
            if ($options['baseline'] !== null) {
                throw new \RuntimeException("Cannot resolve baseline $ref in $dbm");
            }

            return null;
        }
        $base = trim($base);
        $labels = [];
        foreach ($raid['bosses'] as $boss) {
            $labels["{$raid['dbmDir']}/{$boss['dbm']}"] = $boss['name'];
        }
        $changed = self::git($dbm, 'diff', '--name-only', '--relative', $base, '--', $raid['dbmDir']) ?? '';
        $untracked = self::git($dbm, 'ls-files', '--others', '--exclude-standard', '--', $raid['dbmDir']) ?? '';
        $paths = array_values(array_unique(array_filter(
            preg_split('/\R/', trim("$changed\n$untracked")) ?: [],
            static fn (string $p): bool => str_ends_with($p, '.lua') && is_file("$dbm/$p")
        )));
        // bosses in raid order first, other files (trash, shared code) after them
        $order = array_flip(array_keys($labels));
        usort($paths, static fn (string $x, string $y): int => [$order[$x] ?? PHP_INT_MAX, $x] <=> [$order[$y] ?? PHP_INT_MAX, $y]);
        $files = [];
        foreach ($paths as $path) {
            $old = self::git($dbm, 'show', "$base:./$path") ?? '';
            $files[] = [
                'label' => $labels[$path] ?? basename($path, '.lua'),
                'file' => $path,
                'changes' => ModuleChanges::changes($old, (string) file_get_contents("$dbm/$path")),
            ];
        }

        return ModuleChanges::render($files, "`$ref` at commit `" . substr($base, 0, 10) . '`');
    }

    /** Output of a git command run in $dir, or null if git fails. */
    private static function git(string $dir, string ...$args): ?string
    {
        if (!is_dir($dir)) {
            return null;
        }
        $process = @proc_open(['git', '-C', $dir, ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            return null;
        }
        $out = (string) stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return proc_close($process) === 0 ? $out : null;
    }

    /**
     * @param array<string,mixed> $raid
     * @param array<string,?string> $options
     */
    private function lua(array $raid, array $options): void
    {
        $extracts = $this->loadExtracts($raid, $options);
        $data = (new JournalBuilder($this->spellDb($options)))->build($raid, $extracts);
        self::mkdir("{$options['out']}/data/generated");
        $file = "{$options['out']}/data/generated/{$raid['luaKey']}.lua";
        $header = [
            "Generated by tools/ac-extract from data/ac/{$raid['key']}/*.json. Do not edit by hand.",
            'Timer values are seconds, taken from the AzerothCore scripts named in "source".',
        ];
        file_put_contents($file, LuaWriter::assignment('DBMJ_Data', $raid['luaKey'], $data, $header));
        fwrite($this->stdout, "Wrote $file\n");
    }

    /**
     * @param array<string,mixed> $raid
     * @param array<string,?string> $options
     */
    private function journal(array $raid, array $options): int
    {
        $extracts = $this->loadExtracts($raid, $options);
        $dir = "{$options['out']}/data/journal/{$raid['key']}";
        $texts = [];
        foreach ($raid['bosses'] as $boss) {
            $file = "$dir/{$boss['key']}.php";
            if (is_file($file)) {
                $texts[$boss['key']] = require $file;
            }
        }
        $composer = new JournalComposer($this->spellDb($options));
        $data = $composer->build($raid, $extracts, $texts);
        if ($composer->errors() !== []) {
            foreach ($composer->errors() as $error) {
                fwrite($this->stderr, "  $error\n");
            }

            return $this->fail(count($composer->errors()) . " problem(s) in $dir, nothing written");
        }
        self::mkdir("{$options['out']}/DBM-Journal/Data");
        $file = "{$options['out']}/DBM-Journal/Data/{$raid['luaKey']}.lua";
        $header = [
            "Generated by tools/ac-extract from data/journal/{$raid['key']}/*.php and data/ac/{$raid['key']}/*.json.",
            'Do not edit by hand: change the text files and run "ac-extract journal ' . $raid['key'] . '".',
            'Timer values are seconds, taken from the AzerothCore scripts named in "source".',
        ];
        file_put_contents($file, LuaWriter::assignment('DBMJ_Data', $raid['luaKey'], $data, $header));
        $abilities = 0;
        foreach ($data['bosses'] as $boss) {
            foreach ($boss['phases'] as $phase) {
                $abilities += count($phase['abilities']);
            }
        }
        fwrite($this->stdout, sprintf("Wrote %s (%d bosses, %d abilities)\n", $file, count($data['bosses']), $abilities));

        return 0;
    }

    /**
     * @param array<string,mixed> $raid
     * @param array<string,?string> $options
     * @return array<string,array<string,mixed>> boss key => extract
     */
    private function loadExtracts(array $raid, array $options): array
    {
        $extracts = [];
        foreach ($raid['bosses'] as $boss) {
            $file = "{$options['out']}/data/ac/{$raid['key']}/{$boss['key']}.json";
            if (!is_file($file)) {
                throw new \RuntimeException("Missing $file. Run: ac-extract extract {$raid['key']}");
            }
            $extracts[$boss['key']] = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        }

        return $extracts;
    }

    /** @param array<string,?string> $options */
    private function spellDb(array $options): SpellDb
    {
        $dbc = (string) $options['dbc'];
        if (!is_file("$dbc/Spell.dbc")) {
            fwrite($this->stderr, "Warning: no Spell.dbc in $dbc. Spell names, cast times and validity checks are skipped.\n");
        }

        return SpellDb::load($dbc, is_dir((string) $options['ac']) ? (string) $options['ac'] : null);
    }

    /** @return list<string> */
    private function raidKeys(): array
    {
        return array_map(static fn (string $f): string => basename($f, '.php'), glob($this->toolDir . '/config/raids/*.php') ?: []);
    }

    /** @return array<string,mixed> */
    private function raid(string $key): array
    {
        $file = $this->toolDir . "/config/raids/$key.php";
        if (!preg_match('/^\w+$/', $key) || !is_file($file)) {
            throw new \RuntimeException("Unknown raid $key. Configured: " . implode(', ', $this->raidKeys()));
        }

        return require $file;
    }

    private function fail(string $message): int
    {
        fwrite($this->stderr, "ac-extract: $message\n");

        return 1;
    }

    private static function mkdir(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create $dir");
        }
    }

    public static function json(mixed $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
