<?php

declare(strict_types=1);

namespace AcExtract\Tests;

use AcExtract\App;
use AcExtract\Tests\Support\DbcBuilder;
use AcExtract\Tests\Support\Workspace;
use PHPUnit\Framework\TestCase;

/** Runs the command line end to end against a miniature AzerothCore tree. */
final class AppTest extends TestCase
{
    private Workspace $workspace;

    /** @var resource */
    private $stdout;

    /** @var resource */
    private $stderr;

    protected function setUp(): void
    {
        $this->workspace = new Workspace();
        $w = $this->workspace;
        DbcBuilder::writeSpellFixtures($w->mkdir('dbc'));
        $scripts = $w->mkdir('ac/src/scripts');
        copy(__DIR__ . '/fixtures/ac/boss_festergut.cpp', "$scripts/boss_festergut.cpp");
        $w->write('ac/src/scripts/instance.h', "enum SharedSpells\n{\n    SPELL_BERSERK2 = 47008,\n};\n");
        $w->write(
            'ac/data/sql/base/db_world/creature_template.sql',
            "CREATE TABLE `creature_template` (\n  `entry` int unsigned NOT NULL DEFAULT '0',\n  `name` char(100) NOT NULL DEFAULT '0',\n  `ScriptName` char(64) NOT NULL DEFAULT '',\n  PRIMARY KEY (`entry`)\n) ENGINE=InnoDB;\n"
            . "INSERT INTO `creature_template` VALUES\n(36626,'Festergut','boss_festergut');\n"
        );
        $w->write(
            'ac/data/sql/updates/db_world/2026_01_01_00.sql',
            "INSERT INTO `creature_text` (`CreatureID`, `GroupID`, `ID`, `Text`, `Type`, `comment`) VALUES (36626, 1, 0, 'Fun time!', 14, 'Festergut - SAY_AGGRO');\n"
        );
        $w->mkdir('dbm/DBM-Icecrown/ThePlagueworks');
        copy(__DIR__ . '/fixtures/dbm/Festergut.lua', $w->path('dbm/DBM-Icecrown/ThePlagueworks/Festergut.lua'));
        $w->write('tool/config/raids/mini.php', <<<'PHP'
            <?php
            return [
                'key' => 'mini', 'name' => 'Mini Raid', 'luaKey' => 'MiniRaid', 'mapId' => 631,
                'scriptDir' => 'src/scripts', 'sharedHeaders' => ['instance.h'], 'dbmDir' => 'DBM-Icecrown',
                'bosses' => [[
                    'key' => 'festergut', 'journal' => 'Festergut', 'name' => 'Festergut', 'npcId' => 36626, 'order' => 1,
                    'files' => ['boss_festergut.cpp'], 'dbm' => 'ThePlagueworks/Festergut.lua',
                ]],
            ];
            PHP);
        $this->stdout = fopen('php://memory', 'w+');
        $this->stderr = fopen('php://memory', 'w+');
    }

    protected function tearDown(): void
    {
        $this->workspace->remove();
    }

    /** @param list<string> $args */
    private function runApp(array $args): int
    {
        $w = $this->workspace;
        $app = new App($w->path('tool'), $this->stdout, $this->stderr);

        return $app->run([...$args, '--ac=' . $w->path('ac'), '--dbc=' . $w->path('dbc'), '--dbm=' . $w->path('dbm'), '--out=' . $w->path('out')]);
    }

    private function read(mixed $stream): string
    {
        rewind($stream);

        return (string) stream_get_contents($stream);
    }

    public function testAllWritesExtractReportAndLua(): void
    {
        self::assertSame(0, $this->runApp(['all', 'mini']), $this->read($this->stderr));

        $json = json_decode((string) file_get_contents($this->workspace->path('out/data/ac/mini/festergut.json')), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('festergut', $json['boss']);
        self::assertSame(36626, $json['npcId']);
        self::assertCount(13, $json['schedules']);
        self::assertSame([], $json['unparsed']);
        foreach ($json['schedules'] as $schedule) {
            self::assertSame('boss_festergut.cpp', $schedule['file']);
            self::assertGreaterThan(0, $schedule['line']);
        }
        $aggro = array_values(array_filter($json['talks'], static fn (array $t): bool => $t['text'] === 'SAY_AGGRO'))[0];
        self::assertSame('Fun time!', $aggro['texts'][0]['text'], 'creature_text from an update file');

        $report = (string) file_get_contents($this->workspace->path('out/reports/timer-diff-mini.md'));
        self::assertStringContainsString('| 1 | Festergut | 1 | 3 | 2 | 1 | 0 | 0 |', $report);

        $lua = (string) file_get_contents($this->workspace->path('out/data/generated/MiniRaid.lua'));
        self::assertStringContainsString('DBMJ_Data["MiniRaid"] = {', $lua);
        self::assertStringContainsString('key = "Festergut"', $lua);
        self::assertStringContainsString('source = "boss_festergut.cpp:240"', $lua);
        self::assertStringContainsString('difficulties = { "10H", "25H" }', $lua);
    }

    public function testDiffWithoutExtractExplainsWhatToRun(): void
    {
        self::assertSame(1, $this->runApp(['diff', 'mini']));
        self::assertStringContainsString('Run: ac-extract extract mini', $this->read($this->stderr));
    }

    public function testListAndErrors(): void
    {
        self::assertSame(0, $this->runApp(['list']));
        self::assertStringContainsString('mini', $this->read($this->stdout));
        self::assertSame(1, $this->runApp(['extract', 'nope']));
        self::assertStringContainsString('Unknown raid nope', $this->read($this->stderr));
        self::assertSame(1, $this->runApp(['frobnicate', 'mini']));
        self::assertSame(1, $this->runApp(['extract', 'mini', '--bogus']));
    }

    public function testMissingClientDataIsAWarningNotAnError(): void
    {
        $w = $this->workspace;
        $app = new App($w->path('tool'), $this->stdout, $this->stderr);
        $code = $app->run(['extract', 'mini', '--ac=' . $w->path('ac'), '--dbc=' . $w->path('nowhere'), '--out=' . $w->path('out')]);

        self::assertSame(0, $code);
        self::assertStringContainsString('no Spell.dbc', $this->read($this->stderr));
        self::assertFileExists($w->path('out/data/ac/mini/festergut.json'));
    }
}
