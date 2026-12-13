<?php

declare(strict_types=1);

namespace AcExtract\Dbm;

/**
 * Reads a DBM boss module (Lua) far enough to compare its timers with the
 * server script: timer, announce and special warning definitions, where
 * timers are started and with which value, and the combat log events the
 * module listens to.
 *
 * This is line-based pattern matching on DBM's coding style, not a Lua parser.
 */
final class ModuleParser
{
    /** Timer constructors whose value is an interval between casts. */
    public const INTERVAL_TYPES = ['CD', 'Next', 'Var', 'CDCount', 'NextCount', 'VarCount', 'CDSource', 'NextSource', 'AI', 'CDNP', 'NextNP'];

    public string $modName = '';

    /** @var list<int> */
    public array $creatureIds = [];

    public ?int $encounterId = null;

    /** @var array<string,array<string,mixed>> timers by variable name */
    public array $timers = [];

    /** @var array<string,array<string,mixed>> announces and special warnings by variable name */
    public array $warnings = [];

    /** @var array<string,list<int>> combat log event => spell ids registered for it */
    public array $events = [];

    /** @var list<array{line:int,name:string}> */
    private array $functions = [];

    /** @var list<string> */
    private array $lines;

    public function __construct(string $lua, public readonly string $file)
    {
        $this->lines = explode("\n", str_replace("\r\n", "\n", $lua));
        $this->parseHeader($lua);
        $this->parseFunctions();
        $this->parseDefinitions();
        $this->parseUsages();
    }

    public static function fromFile(string $path, ?string $displayName = null): self
    {
        $lua = @file_get_contents($path);
        if ($lua === false) {
            throw new \RuntimeException("Cannot read $path");
        }

        return new self($lua, $displayName ?? basename($path));
    }

    private function parseHeader(string $lua): void
    {
        if (preg_match('/DBM:NewMod\(\s*"([^"]+)"/', $lua, $m)) {
            $this->modName = $m[1];
        }
        if (preg_match_all('/^\s*mod:SetCreatureID\(([^)]*)\)/m', $lua, $m)) {
            foreach ($m[1] as $list) {
                foreach (preg_split('/\s*,\s*/', trim($list)) ?: [] as $id) {
                    if (ctype_digit($id)) {
                        $this->creatureIds[] = (int) $id;
                    }
                }
            }
            $this->creatureIds = array_values(array_unique($this->creatureIds));
        }
        if (preg_match('/^\s*mod:SetEncounterID\((\d+)/m', $lua, $m)) {
            $this->encounterId = (int) $m[1];
        }
        // "SPELL_CAST_START 69057 70826" inside RegisterEvents / RegisterEventsInCombat
        if (preg_match_all('/^\s*"((?:SPELL|RANGE|SWING|UNIT_SPELLCAST)_[A-Z_]+)((?:\s+[\w]+)*)"/m', $lua, $m, PREG_SET_ORDER)) {
            foreach ($m as $match) {
                foreach (preg_split('/\s+/', trim($match[2])) ?: [] as $id) {
                    if (ctype_digit($id)) {
                        $this->events[$match[1]][] = (int) $id;
                    }
                }
                $this->events[$match[1]] = array_values(array_unique($this->events[$match[1]] ?? []));
            }
        }
    }

    /** Top-level functions; DBM modules define them at column 0 and close them with "end" at column 0. */
    private function parseFunctions(): void
    {
        foreach ($this->lines as $i => $line) {
            if (preg_match('/^(?:local\s+)?function\s+([\w.:]+)\s*\(/', $line, $m)) {
                $this->functions[] = ['line' => $i + 1, 'name' => $m[1]];
            } elseif (preg_match('/^mod\.(\w+)\s*=\s*mod\.(\w+)/', $line, $m)) {
                // mod.SPELL_AURA_APPLIED_DOSE = mod.SPELL_AURA_APPLIED
                $this->functions[] = ['line' => $i + 1, 'name' => 'alias:' . $m[1] . '=' . $m[2]];
            }
        }
    }

    private function parseDefinitions(): void
    {
        foreach ($this->lines as $i => $line) {
            if (!preg_match('/^\s*local\s+(\w+)\s*=\s*mod:New(\w+)\(/', $line, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $var = $m[1][0];
            $ctor = $m[2][0];
            $open = $m[0][1] + strlen($m[0][0]) - 1;
            $close = self::matchParen($line, $open);
            if ($close === null) {
                continue;
            }
            $args = self::splitArgs(substr($line, $open + 1, $close - $open - 1));
            $comment = null;
            if (preg_match('/--\s*(.*)$/', substr($line, $close + 1), $cm)) {
                $comment = trim($cm[1]);
            }

            if (preg_match('/^(\w*?)Timer$/', $ctor, $tm)) {
                $type = $tm[1] === '' ? 'Custom' : $tm[1];
                // NewTimer(time, "LocaleKey", icon); every other timer is (time, spellId, ...)
                $spellArg = $type === 'Custom' ? ($args[2] ?? '') : ($args[1] ?? '');
                $time = self::parseTime($args[0] ?? '');
                $achievement = null;
                if ($type === 'Achievement') {
                    $achievement = ctype_digit($spellArg) ? (int) $spellArg : null;
                    $spellArg = '';
                } elseif ($type !== 'Custom' && ctype_digit($args[0] ?? '') && (int) $args[0] > 1000) {
                    // DBM-Core: a first argument above 1000 is the spell id; the time is the spell's cast time.
                    $spellArg = $args[0];
                    $time = ['min' => null, 'max' => null, 'raw' => 'cast time of the spell'];
                }
                $this->timers[$var] = [
                    'var' => $var,
                    'ctor' => 'New' . $ctor,
                    'type' => $type,
                    'interval' => in_array($type, self::INTERVAL_TYPES, true),
                    'time' => $time,
                    'achievementId' => $achievement,
                    'spellId' => ctype_digit($spellArg) ? (int) $spellArg : null,
                    'text' => $type === 'Custom' && isset($args[1]) ? trim($args[1], '"') : null,
                    'optionDefault' => $type === 'Custom' ? null : ($args[3] ?? null),
                    'line' => $i + 1,
                    'comment' => $comment,
                    'starts' => [],
                    'stops' => [],
                ];
                continue;
            }
            if (preg_match('/Announce$|^SpecialWarning|^Yell|^Sound/', $ctor)) {
                $spellArg = $args[0] ?? '';
                $icon = $args[2] ?? '';
                $this->warnings[$var] = [
                    'var' => $var,
                    'ctor' => 'New' . $ctor,
                    'kind' => str_starts_with($ctor, 'SpecialWarning') ? 'specwarn' : (str_contains($ctor, 'Announce') ? 'announce' : 'other'),
                    'spellId' => ctype_digit($spellArg) ? (int) $spellArg : (ctype_digit($icon) && !ctype_digit($spellArg) && str_starts_with($spellArg, '"') ? (int) $icon : null),
                    'text' => str_starts_with($spellArg, '"') ? trim($spellArg, '"') : null,
                    'optionDefault' => $args[3] ?? ($args[2] ?? null),
                    'line' => $i + 1,
                    'uses' => [],
                ];
            }
        }
    }

    private function parseUsages(): void
    {
        $pattern = '/(?<![\w.])(\w+):(Start|Restart|Schedule|Update|AddTime|RemoveTime|Stop|Cancel|Show|ShowDelayed|CombinedShow|Play|Countdown|Yell)\(/';
        foreach ($this->lines as $i => $line) {
            $code = self::stripComment($line);
            if (!preg_match_all($pattern, $code, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($m as $match) {
                $var = $match[1][0];
                $method = $match[2][0];
                $open = $match[0][1] + strlen($match[0][0]) - 1;
                $close = self::matchParen($code, $open);
                $args = $close === null ? [] : self::splitArgs(substr($code, $open + 1, $close - $open - 1));
                $where = $this->locate($i);

                if (isset($this->timers[$var])) {
                    if (in_array($method, ['Start', 'Restart', 'Schedule', 'Update'], true)) {
                        $arg = $args[0] ?? '';
                        $this->timers[$var]['starts'][] = [
                            'method' => $method,
                            'line' => $i + 1,
                            'arg' => $arg,
                            'time' => $method === 'Update' ? null : self::parseStartTime($arg),
                            'pull' => (bool) preg_match('/\bdelay\b/', $arg) || $where['function'] === 'mod:OnCombatStart',
                        ] + $where;
                    } elseif ($method === 'Stop' || $method === 'Cancel') {
                        $this->timers[$var]['stops'][] = ['line' => $i + 1] + $where;
                    }
                } elseif (isset($this->warnings[$var])) {
                    $this->warnings[$var]['uses'][] = ['method' => $method, 'line' => $i + 1] + $where;
                }
            }
        }
    }

    /**
     * Enclosing function and the spell ids tested by the nearest enclosing
     * "if args.spellId == ..." / "args:IsSpellID(...)" / "== GetSpellInfo(...)"
     * condition.
     *
     * @return array{function:?string,event:?string,spellIds:list<int>}
     */
    private function locate(int $index): array
    {
        $function = null;
        $functionLine = 0;
        foreach ($this->functions as $f) {
            if ($f['line'] - 1 <= $index && !str_starts_with($f['name'], 'alias:')) {
                $function = $f['name'];
                $functionLine = $f['line'] - 1;
            }
        }
        // Past the closing "end" of that function: module-level code.
        for ($j = $functionLine + 1; $j <= $index; $j++) {
            if (preg_match('/^end\b/', $this->lines[$j])) {
                $function = null;
                break;
            }
        }

        $spellIds = [];
        if ($function !== null) {
            $indent = self::indent($this->lines[$index]);
            for ($j = $index; $j > $functionLine; $j--) {
                $line = $this->lines[$j];
                if (trim($line) === '') {
                    continue;
                }
                $lineIndent = self::indent($line);
                if ($j !== $index && $lineIndent >= $indent) {
                    continue;
                }
                if (preg_match('/^\s*(?:if|elseif)\b/', $line)) {
                    $ids = self::spellIdsIn(self::stripComment($line));
                    if ($ids) {
                        $spellIds = $ids;
                        break;
                    }
                }
                if ($j !== $index) {
                    $indent = $lineIndent;
                }
            }
        }

        $event = null;
        if ($function !== null && preg_match('/^mod:((?:SPELL|RANGE|SWING|UNIT|CHAT_MSG|RAID_BOSS|INSTANCE|PLAYER|UPDATE)_[A-Z_]+|OnCombatStart|OnCombatEnd|OnSync|OnTimerRecovery)$/', $function, $m)) {
            $event = $m[1];
        }

        return ['function' => $function, 'event' => $event, 'spellIds' => $spellIds];
    }

    /** @return list<int> */
    private static function spellIdsIn(string $code): array
    {
        $ids = [];
        if (preg_match_all('/\b(?:spellId|spellID|args\.spellId)\s*==\s*(\d+)/', $code, $m)) {
            $ids = array_map('intval', $m[1]);
        }
        // UNIT_SPELLCAST_* handlers compare names: spellName == GetSpellInfo(72080)
        if (preg_match_all('/==\s*GetSpellInfo\((\d+)\)/', $code, $m)) {
            array_push($ids, ...array_map('intval', $m[1]));
        }
        if (preg_match_all('/IsSpellID\(([^)]*)\)/', $code, $m)) {
            foreach ($m[1] as $list) {
                foreach (preg_split('/\s*,\s*/', trim($list)) ?: [] as $id) {
                    if (ctype_digit($id)) {
                        $ids[] = (int) $id;
                    }
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Timer value of a constructor: 45, "v20-25" (variance), "d7" (duration prefix)
     * or a Lua expression.
     *
     * @return array{min:?float,max:?float,raw:string,note?:string}
     */
    public static function parseTime(string $arg): array
    {
        $arg = trim($arg);
        if (is_numeric($arg)) {
            return ['min' => (float) $arg, 'max' => (float) $arg, 'raw' => $arg];
        }
        if (preg_match('/^"([a-z]*)(\d+(?:\.\d+)?)(?:-(\d+(?:\.\d+)?))?"$/', $arg, $m)) {
            return ['min' => (float) $m[2], 'max' => (float) ($m[3] ?? $m[2]), 'raw' => $arg];
        }
        // (myRealm == "Lordaeron" ...) and 360 or 600: realm-specific values for other
        // servers; the trailing "or N" is what applies everywhere else.
        if (str_contains($arg, 'myRealm') && preg_match('/\bor\s+(\d+(?:\.\d+)?)\s*\)?$/', $arg, $m)) {
            return ['min' => (float) $m[1], 'max' => (float) $m[1], 'raw' => $arg, 'note' => 'realm-dependent, default branch taken'];
        }

        return ['min' => null, 'max' => null, 'raw' => $arg];
    }

    /**
     * Value passed to :Start(). Null means "use the timer's default".
     *
     * @return array{min:?float,max:?float,raw:string,note?:string,alternatives?:list<float>}|null
     */
    public static function parseStartTime(string $arg): ?array
    {
        $arg = trim($arg);
        if ($arg === '' || $arg === 'nil' || $arg === '-delay') {
            return null;
        }
        if (preg_match('/^(\d+(?:\.\d+)?)\s*-\s*delay$/', $arg, $m)) {
            return ['min' => (float) $m[1], 'max' => (float) $m[1], 'raw' => $arg];
        }
        // ("v%s-%s"):format(12-timeOffset, 17-timeOffset) / sformat("v%s-%s", 20-delay, 25-delay)
        if (preg_match('/"v%s-%s"\)?\s*(?::format\(|,)\s*(\d+(?:\.\d+)?)\s*-\s*(\w+),\s*(\d+(?:\.\d+)?)\s*-\s*\w+\)$/', $arg, $m)) {
            $time = ['min' => (float) $m[1], 'max' => (float) $m[3], 'raw' => $arg];

            return $m[2] === 'delay' ? $time : $time + ['note' => 'minus a runtime offset'];
        }
        // self:IsDifficulty("normal25", "heroic25") and 20.5 or 30.5
        if (preg_match('/^(.+?)\s+and\s+(\d+(?:\.\d+)?)\s+or\s+(\d+(?:\.\d+)?)$/', $arg, $m)) {
            return [
                'min' => min((float) $m[2], (float) $m[3]),
                'max' => max((float) $m[2], (float) $m[3]),
                'raw' => $arg,
                'alternatives' => [(float) $m[2], (float) $m[3]],
                'note' => "{$m[2]} if {$m[1]}, else {$m[3]}",
            ];
        }
        if (preg_match('/^(\d+(?:\.\d+)?)\s*-\s*\w+$/', $arg, $m)) {
            return ['min' => (float) $m[1], 'max' => (float) $m[1], 'raw' => $arg, 'note' => 'minus a runtime offset'];
        }
        $time = self::parseTime($arg);
        if ($time['min'] !== null) {
            return $time;
        }
        // Not a time: a target name, a count or a runtime expression.
        if (preg_match('/^(args\.\w+|\w+Name|target|name|self\.vb\.\w+)$/', $arg)) {
            return null;
        }

        return ['min' => null, 'max' => null, 'raw' => $arg];
    }

    private static function stripComment(string $line): string
    {
        $inString = false;
        $n = strlen($line);
        for ($i = 0; $i < $n - 1; $i++) {
            if ($line[$i] === '"' && ($i === 0 || $line[$i - 1] !== '\\')) {
                $inString = !$inString;
            } elseif (!$inString && $line[$i] === '-' && $line[$i + 1] === '-') {
                return substr($line, 0, $i);
            }
        }

        return $line;
    }

    private static function indent(string $line): int
    {
        return strlen($line) - strlen(ltrim($line, "\t "));
    }

    private static function matchParen(string $text, int $open): ?int
    {
        $depth = 0;
        $inString = false;
        $n = strlen($text);
        for ($i = $open; $i < $n; $i++) {
            $c = $text[$i];
            if ($c === '"' && $text[$i - 1] !== '\\') {
                $inString = !$inString;
            } elseif (!$inString) {
                if ($c === '(') {
                    $depth++;
                } elseif ($c === ')' && --$depth === 0) {
                    return $i;
                }
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function splitArgs(string $text): array
    {
        $args = [];
        $depth = 0;
        $inString = false;
        $start = 0;
        $n = strlen($text);
        for ($i = 0; $i < $n; $i++) {
            $c = $text[$i];
            if ($c === '"' && ($i === 0 || $text[$i - 1] !== '\\')) {
                $inString = !$inString;
            } elseif (!$inString) {
                if ($c === '(' || $c === '{') {
                    $depth++;
                } elseif ($c === ')' || $c === '}') {
                    $depth--;
                } elseif ($c === ',' && $depth === 0) {
                    $args[] = trim(substr($text, $start, $i - $start));
                    $start = $i + 1;
                }
            }
        }
        $last = trim(substr($text, $start));
        if ($last !== '' || $args) {
            $args[] = $last;
        }

        return $args;
    }

    /**
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        return [
            'file' => $this->file,
            'modName' => $this->modName,
            'creatureIds' => $this->creatureIds,
            'encounterId' => $this->encounterId,
            'events' => $this->events,
            'timers' => array_values($this->timers),
            'warnings' => array_values($this->warnings),
        ];
    }
}
