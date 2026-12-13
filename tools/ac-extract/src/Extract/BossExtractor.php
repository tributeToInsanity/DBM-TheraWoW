<?php

declare(strict_types=1);

namespace AcExtract\Extract;

use AcExtract\Cpp\EnumParser;
use AcExtract\Cpp\Scanner;
use AcExtract\Cpp\Source;
use AcExtract\Data\CreatureDb;
use AcExtract\Data\SpellDb;

/**
 * Builds the raw extract for one boss: everything the parser found in the
 * boss's script files, joined with spell and creature_text data.
 * The result is what gets written to data/ac/<raid>/<boss>.json.
 */
final class BossExtractor
{
    /** Methods that run when the fight starts; schedules made there are "time from pull". */
    public const ENGAGE_METHODS = ['JustEngagedWith', 'EnterCombat', 'Reset', 'Aggro', 'ScheduleTasks', 'ScheduleEvents'];

    /** Methods that run when an add appears. */
    public const SPAWN_METHODS = ['IsSummonedBy', 'InitializeAI', 'JustAppeared', 'JustRespawned', 'Reset', 'JustEngagedWith', 'EnterCombat'];

    private const ENUM_GROUPS = [
        'spells' => '/^SPELL_/',
        'groups' => '/^EVENT_GROUP_/',
        'events' => '/^EVENT_/',
        'texts' => '/^(SAY|EMOTE|YELL|WHISPER|TEXT|ANNOUNCE|SOUND)_/',
        'actions' => '/^ACTION_/',
        'phases' => '/^PHASE_/',
        'npcs' => '/^NPC_/',
    ];

    /** @var array<string,array<string,int>> cache: header path => constants */
    private array $headerCache = [];

    public function __construct(
        private readonly string $acDir,
        private readonly SpellDb $spells,
        private readonly CreatureDb $creatures,
    ) {
    }

    /**
     * @param array<string,mixed> $raid raid config
     * @param array<string,mixed> $boss boss config
     * @return array<string,mixed>
     */
    public function extract(array $raid, array $boss): array
    {
        $dir = $this->acDir . '/' . $raid['scriptDir'];
        $shared = [];
        foreach ($raid['sharedHeaders'] ?? [] as $header) {
            $shared += $this->headerConstants("$dir/$header");
        }

        /** @var list<ScriptParser> $parsers */
        $parsers = [];
        foreach ($boss['files'] as $file) {
            $parsers[] = new ScriptParser(Source::fromFile("$dir/$file", $file), $shared);
        }

        $constants = $shared;
        $enumLines = [];
        foreach ($parsers as $parser) {
            foreach ($parser->enums as $enum) {
                foreach ($enum['values'] as $name => $entry) {
                    if ($entry['value'] !== null) {
                        $constants[$name] = $entry['value'];
                    }
                    $enumLines[$name] = ['value' => $entry['value'], 'file' => $parser->source->file, 'line' => $entry['line']];
                }
            }
        }

        $classes = $this->classes($parsers, $boss);
        $unparsed = [];
        $schedules = [];
        $casts = [];
        $talks = [];
        $actions = [];
        $raidModes = [];
        $helperCalls = [];
        foreach ($parsers as $parser) {
            array_push($unparsed, ...$parser->unparsed);
            array_push($schedules, ...$parser->schedules);
            array_push($casts, ...$parser->casts);
            array_push($talks, ...$parser->talks);
            array_push($actions, ...$parser->actions);
            array_push($raidModes, ...$parser->raidModes);
            array_push($helperCalls, ...$parser->helperCalls);
        }

        $usedSpells = [];
        foreach ($casts as &$cast) {
            $id = $constants[$cast['spell']] ?? null;
            $cast['spellId'] = $id;
            if ($id === null) {
                $unparsed[] = [
                    'kind' => 'spell',
                    'reason' => 'spell constant has no known value',
                    'raw' => $cast['spell'],
                    'file' => $cast['file'],
                    'line' => $cast['line'],
                ];
            } else {
                $usedSpells[$cast['spell']] = $id;
            }
        }
        unset($cast);

        foreach ($schedules as &$schedule) {
            $schedule['retry'] = self::isRetry($schedule['conditions']);
        }
        unset($schedule);

        $talks = $this->resolveTalks($talks, $constants, $classes, $boss, $unparsed);
        $enums = $this->groupEnums($enumLines, $usedSpells, $shared);
        $events = $this->summarizeEvents($schedules, $casts, $talks, $helperCalls, $classes);

        return [
            'raid' => $raid['key'],
            'boss' => $boss['key'],
            'name' => $boss['name'],
            'npcId' => $boss['npcId'],
            'npcIds' => $boss['npcIds'] ?? [$boss['npcId']],
            'order' => $boss['order'],
            'source' => [
                'repo' => 'azerothcore/azerothcore-wotlk',
                'commit' => self::gitCommit($this->acDir),
                'scriptDir' => $raid['scriptDir'],
                'files' => $boss['files'],
                'sharedHeaders' => $raid['sharedHeaders'] ?? [],
            ],
            'classes' => array_values($classes),
            'enums' => $enums,
            'events' => $events,
            'schedules' => $schedules,
            'casts' => $casts,
            'talks' => $talks,
            'actions' => $actions,
            'phaseTransitions' => $this->phaseTransitions($schedules, $casts, $talks, $actions),
            'difficultyBranches' => $this->difficultyBranches($schedules, $casts, $talks, $raidModes),
            'unparsed' => $unparsed,
        ];
    }

    /** @return array<string,int> */
    private function headerConstants(string $path): array
    {
        if (!isset($this->headerCache[$path])) {
            $constants = [];
            if (is_file($path)) {
                foreach (EnumParser::parse(Source::fromFile($path)) as $enum) {
                    foreach ($enum['values'] as $name => $entry) {
                        if ($entry['value'] !== null) {
                            $constants[$name] = $entry['value'];
                        }
                    }
                }
            }
            $this->headerCache[$path] = $constants;
        }

        return $this->headerCache[$path];
    }

    /**
     * @param list<ScriptParser> $parsers
     * @param array<string,mixed> $boss
     * @return array<string,array<string,mixed>>
     */
    private function classes(array $parsers, array $boss): array
    {
        $bossIds = $boss['npcIds'] ?? [$boss['npcId']];
        $mainConfigured = $boss['main'] ?? null;
        $out = [];
        foreach ($parsers as $parser) {
            foreach ($parser->classes as $name => $class) {
                $entries = $this->creatures->entriesForScript($class['scriptName']);
                $isAi = $class['base'] !== null && preg_match('/AI$/', $class['base']);
                $main = $mainConfigured !== null
                    ? in_array($name, $mainConfigured, true)
                    : ($isAi && array_intersect($entries, $bossIds) !== []);
                $out[$name] = [
                    'name' => $name,
                    'base' => $class['base'],
                    'scriptName' => $class['scriptName'],
                    'npcIds' => $entries,
                    'npcNames' => array_values(array_filter(array_map($this->creatures->name(...), $entries))),
                    'kind' => $isAi ? 'ai' : ($class['base'] !== null && preg_match('/Script$/', $class['base']) ? 'script' : 'other'),
                    'main' => $main,
                    'file' => $parser->source->file,
                    'line' => $class['line'],
                ];
            }
        }

        // A shared base AI (boss_jormungarAI) has no creature of its own: it stands for its subclasses.
        foreach ($out as $name => $class) {
            for ($base = $class['base']; $base !== null && isset($out[$base]); $base = $out[$base]['base']) {
                $out[$base]['npcIds'] = array_values(array_unique([...$out[$base]['npcIds'], ...$class['npcIds']]));
                $out[$base]['npcNames'] = array_values(array_unique([...$out[$base]['npcNames'], ...$class['npcNames']]));
                $out[$base]['kind'] = 'ai';
                $out[$name]['kind'] = 'ai';
                if ($mainConfigured === null && array_intersect($class['npcIds'], $bossIds) !== []) {
                    $out[$base]['main'] = true;
                    $out[$name]['main'] = true;
                }
            }
        }

        return $out;
    }

    /**
     * @param array<string,array{value:?int,file:string,line:int}> $enumLines
     * @param array<string,int> $usedSpells spell constants referenced in code (may come from a shared header)
     * @param array<string,int> $shared
     * @return array<string,array<string,array<string,mixed>>>
     */
    private function groupEnums(array $enumLines, array $usedSpells, array $shared): array
    {
        $groups = array_fill_keys([...array_keys(self::ENUM_GROUPS), 'other'], []);
        foreach ($usedSpells as $name => $id) {
            if (!isset($enumLines[$name]) && isset($shared[$name])) {
                $enumLines[$name] = ['value' => $id, 'file' => '(shared header)', 'line' => 0];
            }
        }
        foreach ($enumLines as $name => $entry) {
            $group = 'other';
            foreach (self::ENUM_GROUPS as $key => $pattern) {
                if (preg_match($pattern, $name)) {
                    $group = $key;
                    break;
                }
            }
            $row = ['value' => $entry['value'], 'file' => $entry['file'], 'line' => $entry['line']];
            if ($group === 'spells' && $entry['value'] !== null) {
                $row['spell'] = $this->spells->describe($entry['value']);
            }
            $groups[$group][$name] = $row;
        }

        return $groups;
    }

    /**
     * Attach the creature_text rows to every Talk() call.
     *
     * @param list<array<string,mixed>> $talks
     * @param array<string,int> $constants
     * @param array<string,array<string,mixed>> $classes
     * @param array<string,mixed> $boss
     * @param list<array<string,mixed>> $unparsed
     * @return list<array<string,mixed>>
     */
    private function resolveTalks(array $talks, array $constants, array $classes, array $boss, array &$unparsed): array
    {
        $bossIds = $boss['npcIds'] ?? [$boss['npcId']];
        $allIds = $bossIds;
        foreach ($classes as $class) {
            $allIds = [...$allIds, ...$class['npcIds']];
        }
        $allIds = array_values(array_unique($allIds));

        foreach ($talks as &$talk) {
            $name = $talk['text'];
            $group = $constants[$name] ?? (ctype_digit($name) ? (int) $name : null);
            $talk['group'] = $group;
            $talk['texts'] = [];
            $talk['matchedBy'] = null;
            if ($group === null) {
                $unparsed[] = ['kind' => 'talk', 'reason' => 'text id is not a constant', 'raw' => $talk['raw'], 'file' => $talk['file'], 'line' => $talk['line']];
                continue;
            }
            $own = $talk['receiver'] === null ? ($classes[$talk['class'] ?? '']['npcIds'] ?? []) : [];
            // 1. the speaking class's own creature, 2. a row whose comment names the constant, 3. any creature of this encounter
            foreach ($own as $npc) {
                if ($rows = $this->creatures->texts($npc, $group)) {
                    $talk['texts'] = $rows;
                    $talk['matchedBy'] = 'class';
                    break;
                }
            }
            if ($talk['texts'] === []) {
                $byGroup = [];
                foreach ($allIds as $npc) {
                    $rows = $this->creatures->texts($npc, $group);
                    if ($rows === []) {
                        continue;
                    }
                    $byGroup[] = $rows;
                    if (preg_match('/\b' . preg_quote($name, '/') . '\b/', $rows[0]['comment'])) {
                        $talk['texts'] = $rows;
                        $talk['matchedBy'] = 'comment';
                        break;
                    }
                }
                if ($talk['texts'] === [] && count($byGroup) === 1) {
                    $talk['texts'] = $byGroup[0];
                    $talk['matchedBy'] = 'group';
                }
            }
            if ($talk['texts'] === []) {
                $talk['note'] = 'TODO verify: no creature_text row found for this speaker';
            }
        }
        unset($talk);

        return $talks;
    }

    /**
     * One entry per (class, event): what it casts, when it first fires and how it repeats.
     *
     * @param list<array<string,mixed>> $schedules
     * @param list<array<string,mixed>> $casts
     * @param list<array<string,mixed>> $talks
     * @param list<array<string,mixed>> $helperCalls
     * @param array<string,array<string,mixed>> $classes
     * @return list<array<string,mixed>>
     */
    private function summarizeEvents(array $schedules, array $casts, array $talks, array $helperCalls, array $classes): array
    {
        $events = [];
        $get = static function (string $class, string $event) use (&$events, $classes): string {
            $key = $class . '::' . $event;
            if (!isset($events[$key])) {
                $events[$key] = [
                    'event' => $event,
                    'class' => $class,
                    'main' => $classes[$class]['main'] ?? false,
                    'spells' => [],
                    'talks' => [],
                    'initial' => [],
                    'repeat' => [],
                    'triggers' => [],
                    'cancelledAt' => [],
                ];
            }

            return $key;
        };

        foreach ($schedules as $i => $s) {
            if ($s['class'] === null || $s['event'] === null) {
                continue;
            }
            $ownCase = in_array($s['event'], $s['eventCase'], true) || ($s['task'] !== null && $s['task'] === $s['event']);
            switch ($s['kind']) {
                case 'schedule':
                case 'reschedule':
                case 'task':
                case 'enrage':
                    $key = $get($s['class'], $s['event']);
                    $ref = self::scheduleRef($s, $i);
                    if ($ownCase && $s['kind'] !== 'task') {
                        $events[$key]['repeat'][] = $ref;
                    } else {
                        $ref['from'] = self::origin($s);
                        $events[$key]['initial'][] = $ref;
                        // The case this was scheduled from triggers this event.
                        foreach ($s['eventCase'] as $source) {
                            $events[$get($s['class'], $source)]['triggers'][] = $s['event'];
                        }
                    }
                    break;
                case 'repeat':
                case 'taskRepeat':
                    $events[$get($s['class'], $s['event'])]['repeat'][] = self::scheduleRef($s, $i);
                    break;
                case 'cancel':
                    $events[$get($s['class'], $s['event'])]['cancelledAt'][] = ['file' => $s['file'], 'line' => $s['line'], 'from' => self::origin($s)];
                    break;
            }
        }

        $addSpell = static function (string $key, array $cast, ?string $via) use (&$events): void {
            if ($cast['role'] !== 'cast' || $cast['spellId'] === null) {
                return;
            }
            $events[$key]['spells'][] = array_filter([
                'spell' => $cast['spell'],
                'spellId' => $cast['spellId'],
                'conditions' => $cast['conditions'],
                'difficulty' => $cast['difficulty'],
                'via' => $via,
                'file' => $cast['file'],
                'line' => $cast['line'],
            ], static fn ($v): bool => $v !== null);
        };
        foreach ($casts as $cast) {
            if ($cast['class'] === null) {
                continue;
            }
            foreach ($cast['eventCase'] as $event) {
                $addSpell($get($cast['class'], $event), $cast, null);
            }
            if ($cast['task'] !== null && $cast['eventCase'] === []) {
                $addSpell($get($cast['class'], $cast['task']), $cast, null);
            }
        }
        // Casts made in a helper method called from the event case.
        foreach ($helperCalls as $call) {
            $targets = $call['eventCase'] ?: ($call['task'] !== null ? [$call['task']] : []);
            foreach ($casts as $cast) {
                if ($cast['class'] !== $call['class'] || $cast['method'] !== $call['method'] || $cast['eventCase'] !== []) {
                    continue;
                }
                foreach ($targets as $event) {
                    $addSpell($get($call['class'], $event), $cast, $call['method'] . '()');
                }
            }
        }
        foreach ($talks as $talk) {
            if ($talk['class'] === null) {
                continue;
            }
            foreach ($talk['eventCase'] as $event) {
                $events[$get($talk['class'], $event)]['talks'][] = [
                    'text' => $talk['text'],
                    'say' => $talk['texts'][0]['text'] ?? null,
                    'type' => $talk['texts'][0]['type'] ?? null,
                    'file' => $talk['file'],
                    'line' => $talk['line'],
                ];
            }
        }

        foreach ($events as &$event) {
            $event['triggers'] = array_values(array_unique($event['triggers']));
            $event['spells'] = self::uniqueBy($event['spells'], static fn (array $s): string => $s['spell'] . '@' . $s['line']);
            // "if (ready) { cast; } else Repeat(5s);": a re-arm on the branch where nothing
            // is cast is a poll, not the ability's interval.
            foreach ($event['repeat'] as &$ref) {
                if (!$ref['retry'] && $event['spells'] !== [] && self::excludesAllCasts($ref['conditions'], $event['spells'])) {
                    $ref['retry'] = true;
                }
            }
            unset($ref);
        }
        unset($event);

        // Main classes first, then by first appearance.
        $list = array_values($events);
        usort($list, static fn (array $a, array $b): int => [$b['main'], 0] <=> [$a['main'], 0]);

        return $list;
    }

    /**
     * @param array<string,mixed> $s
     * @return array<string,mixed>
     */
    private static function scheduleRef(array $s, int $index): array
    {
        $ref = [
            'kind' => $s['kind'],
            'min' => $s['min'],
            'max' => $s['max'],
        ];
        foreach (['variants', 'unresolved', 'sameAsInitial', 'group', 'phase'] as $key) {
            if (isset($s[$key])) {
                $ref[$key] = $s[$key];
            }
        }
        $ref['conditions'] = $s['conditions'];
        $ref['difficulty'] = $s['difficulty'];
        $ref['retry'] = $s['retry'];
        $ref['file'] = $s['file'];
        $ref['line'] = $s['line'];
        $ref['schedule'] = $index;

        return $ref;
    }

    /**
     * Where a schedule call sits: engage, another event's case, an action handler, ...
     *
     * @param array<string,mixed> $s
     * @return array{type:string,method:?string,label?:string}
     */
    public static function origin(array $s): array
    {
        if ($s['eventCase']) {
            return ['type' => 'event', 'method' => $s['method'], 'label' => implode('|', $s['eventCase'])];
        }
        if ($s['task'] !== null) {
            return ['type' => 'task', 'method' => $s['method'], 'label' => $s['task']];
        }
        if ($s['case']) {
            return ['type' => 'case', 'method' => $s['method'], 'label' => implode('|', $s['case'])];
        }
        if (in_array($s['method'], self::ENGAGE_METHODS, true)) {
            return ['type' => 'engage', 'method' => $s['method']];
        }

        return ['type' => 'method', 'method' => $s['method']];
    }

    /**
     * An else-branch of "if (Unit* target = SelectTarget(...))" is a retry after a
     * failed cast attempt, not the ability's real interval.
     *
     * @param list<string> $conditions
     */
    private static function isRetry(array $conditions): bool
    {
        foreach ($conditions as $c) {
            if (preg_match('/^!\s*\(?\s*(?:const\s+)?[\w:]+\s*\*\s*\w+\s*=/', $c)) {
                return true;
            }
        }

        return false;
    }

    /**
     * True if the conditions contradict the conditions of every cast.
     *
     * @param list<string> $conditions
     * @param list<array<string,mixed>> $spells
     */
    private static function excludesAllCasts(array $conditions, array $spells): bool
    {
        if ($conditions === []) {
            return false;
        }
        foreach ($spells as $spell) {
            $excluded = false;
            foreach ($spell['conditions'] as $c) {
                if (in_array(Scanner::negate($c), $conditions, true)) {
                    $excluded = true;
                    break;
                }
            }
            if (!$excluded) {
                return false;
            }
        }

        return true;
    }

    /**
     * Everything that happens under a health check, a SetPhase call or inside
     * a DoAction case, grouped by that trigger.
     *
     * @param list<array<string,mixed>> $schedules
     * @param list<array<string,mixed>> $casts
     * @param list<array<string,mixed>> $talks
     * @param list<array<string,mixed>> $actions
     * @return list<array<string,mixed>>
     */
    private function phaseTransitions(array $schedules, array $casts, array $talks, array $actions): array
    {
        $groups = [];
        $add = static function (array $trigger, array $row, array $action) use (&$groups): void {
            $key = json_encode([$trigger, $row['class'], $row['method']]);
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'trigger' => $trigger,
                    'class' => $row['class'],
                    'method' => $row['method'],
                    'file' => $row['file'],
                    'line' => $row['line'],
                    'actions' => [],
                ];
            }
            $groups[$key]['line'] = min($groups[$key]['line'], $row['line']);
            $groups[$key]['actions'][] = $action + ['file' => $row['file'], 'line' => $row['line']];
        };

        $rows = [];
        foreach ($schedules as $s) {
            $rows[] = [$s, array_filter([
                'type' => $s['kind'],
                'event' => $s['event'],
                'min' => $s['min'],
                'max' => $s['max'],
                'variants' => $s['variants'] ?? null,
                'group' => $s['group'],
                'phase' => $s['phase'],
                'raw' => $s['raw'],
            ], static fn ($v): bool => $v !== null)];
        }
        foreach ($casts as $c) {
            if ($c['role'] !== 'ref') {
                $rows[] = [$c, ['type' => $c['role'], 'spell' => $c['spell'], 'spellId' => $c['spellId']]];
            }
        }
        foreach ($talks as $t) {
            $rows[] = [$t, array_filter([
                'type' => 'talk',
                'text' => $t['text'],
                'say' => $t['texts'][0]['text'] ?? null,
                'textType' => $t['texts'][0]['type'] ?? null,
                'receiver' => $t['receiver'],
            ], static fn ($v): bool => $v !== null)];
        }
        foreach ($actions as $a) {
            $rows[] = [$a, ['type' => 'call', 'call' => $a['call'], 'args' => $a['args'], 'receiver' => $a['receiver']]];
        }

        foreach ($rows as [$row, $action]) {
            if ($row['class'] === null) {
                continue;
            }
            $health = self::healthTrigger($row['conditions']);
            if ($health !== null) {
                $add($health, $row, $action);
                continue;
            }
            if (($action['type'] ?? '') === 'setPhase') {
                $add(['type' => 'setPhase', 'phase' => $row['phase'], 'from' => self::origin($row)], $row, $action);
                continue;
            }
            // Handlers of DoAction(ACTION_X): only when they touch the event map.
            if ($row['method'] === 'DoAction' && $row['case'] && isset($action['event']) || ($row['method'] === 'DoAction' && $row['case'] && in_array($action['type'], ['cancelGroup', 'talk', 'cast'], true))) {
                $add(['type' => 'action', 'action' => implode('|', $row['case'])], $row, $action);
            }
        }

        $list = array_values($groups);
        // Drop DoAction groups that only talk or cast: no timer consequence.
        $list = array_values(array_filter($list, static function (array $g): bool {
            if ($g['trigger']['type'] !== 'action') {
                return true;
            }
            foreach ($g['actions'] as $a) {
                if (!in_array($a['type'], ['talk', 'cast', 'remove', 'call'], true)) {
                    return true;
                }
            }

            return false;
        }));
        usort($list, static fn (array $a, array $b): int => [$a['file'], $a['line']] <=> [$b['file'], $b['line']]);

        return $list;
    }

    /**
     * @param list<string> $conditions
     * @return array{type:string,below:float|int,raw:string}|null
     */
    public static function healthTrigger(array $conditions): ?array
    {
        foreach ($conditions as $c) {
            // Split on && so that a negation applies to the right call.
            foreach (preg_split('/\s*&&\s*/', $c) ?: [] as $part) {
                $part = trim($part, " \t()");
                if (preg_match('/^(!?)\s*(?:[\w>\-.]+(?:->|\.))?(HealthBelowPct|HealthBelowPctDamaged|HealthAbovePct)\(\s*(\d+(?:\.\d+)?)/', $part, $m)) {
                    $below = ($m[2] === 'HealthAbovePct') === ($m[1] === '!');
                    if ($below) {
                        return ['type' => 'health', 'below' => $m[3] + 0, 'raw' => $c];
                    }
                }
                if (preg_match('/GetHealthPct\(\)\s*(<=?)\s*(\d+(?:\.\d+)?)/', $part, $m)) {
                    return ['type' => 'health', 'below' => $m[2] + 0, 'raw' => $c];
                }
            }
        }

        return null;
    }

    /**
     * @param list<array<string,mixed>> $schedules
     * @param list<array<string,mixed>> $casts
     * @param list<array<string,mixed>> $talks
     * @param list<array<string,mixed>> $raidModes
     * @return list<array<string,mixed>>
     */
    private function difficultyBranches(array $schedules, array $casts, array $talks, array $raidModes): array
    {
        $out = [];
        $restricted = static fn (array $row): bool => count($row['difficulty']) < 4;
        foreach ($schedules as $s) {
            if ($restricted($s) || isset($s['variants'])) {
                $variantDifficulties = array_map(static fn (array $v): array => $v['difficulty'], $s['variants'] ?? []);
                $byVariant = array_filter($variantDifficulties, static fn (array $d): bool => count($d) < 4);
                if (!$restricted($s) && $byVariant === []) {
                    continue; // variants depend on something else than difficulty
                }
                $out[] = array_filter([
                    'kind' => $s['kind'],
                    'event' => $s['event'],
                    'difficulty' => $s['difficulty'],
                    'min' => $s['min'],
                    'max' => $s['max'],
                    'variants' => $s['variants'] ?? null,
                    'conditions' => $s['conditions'],
                    'raw' => $s['raw'],
                    'class' => $s['class'],
                    'file' => $s['file'],
                    'line' => $s['line'],
                ], static fn ($v): bool => $v !== null);
            }
        }
        foreach ($casts as $c) {
            if ($c['role'] === 'cast' && $restricted($c)) {
                $out[] = [
                    'kind' => 'cast',
                    'spell' => $c['spell'],
                    'spellId' => $c['spellId'],
                    'difficulty' => $c['difficulty'],
                    'conditions' => $c['conditions'],
                    'raw' => $c['raw'],
                    'class' => $c['class'],
                    'file' => $c['file'],
                    'line' => $c['line'],
                ];
            }
        }
        foreach ($talks as $t) {
            if ($restricted($t)) {
                $out[] = [
                    'kind' => 'talk',
                    'text' => $t['text'],
                    'difficulty' => $t['difficulty'],
                    'conditions' => $t['conditions'],
                    'raw' => $t['raw'],
                    'class' => $t['class'],
                    'file' => $t['file'],
                    'line' => $t['line'],
                ];
            }
        }
        foreach ($raidModes as $r) {
            $out[] = [
                'kind' => 'raid_mode',
                'values' => $r['slots'] ? array_combine($r['slots'], $r['values']) : $r['values'],
                'raw' => $r['raw'],
                'class' => $r['class'],
                'file' => $r['file'],
                'line' => $r['line'],
            ];
        }
        usort($out, static fn (array $a, array $b): int => [$a['file'], $a['line']] <=> [$b['file'], $b['line']]);

        return $out;
    }

    /**
     * @template T
     * @param list<T> $items
     * @param callable(T):string $key
     * @return list<T>
     */
    private static function uniqueBy(array $items, callable $key): array
    {
        $seen = [];
        $out = [];
        foreach ($items as $item) {
            $k = $key($item);
            if (!isset($seen[$k])) {
                $seen[$k] = true;
                $out[] = $item;
            }
        }

        return $out;
    }

    public static function gitCommit(string $dir): ?string
    {
        $head = @file_get_contents("$dir/.git/HEAD");
        if ($head === false) {
            return null;
        }
        $head = trim($head);
        if (preg_match('/^ref: (.+)$/', $head, $m)) {
            $ref = @file_get_contents("$dir/.git/" . $m[1]);
            if ($ref !== false) {
                return trim($ref);
            }
            $packed = @file_get_contents("$dir/.git/packed-refs");
            if ($packed !== false && preg_match('/^([0-9a-f]{40}) ' . preg_quote($m[1], '/') . '$/m', $packed, $pm)) {
                return $pm[1];
            }

            return null;
        }

        return preg_match('/^[0-9a-f]{40}$/', $head) ? $head : null;
    }
}
