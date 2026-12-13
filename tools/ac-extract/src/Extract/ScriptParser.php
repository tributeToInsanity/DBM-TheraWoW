<?php

declare(strict_types=1);

namespace AcExtract\Extract;

use AcExtract\Cpp\Call;
use AcExtract\Cpp\Duration;
use AcExtract\Cpp\EnumParser;
use AcExtract\Cpp\Scanner;
use AcExtract\Cpp\Segment;
use AcExtract\Cpp\Source;
use AcExtract\Cpp\Unresolved;

/**
 * Extracts everything timer-related from one AzerothCore script file:
 * enums, AI classes, EventMap / TaskScheduler calls, spell casts, Talk() calls
 * and health checks, each with file:line and the context it runs in.
 *
 * Nothing is dropped silently: a call that is recognised but cannot be
 * evaluated ends up in $unparsed with the reason.
 */
final class ScriptParser
{
    private const SCHEDULE_CALLS = 'ScheduleEvent|RescheduleEvent|Repeat|RepeatEvent|DelayEvents|DelayEventsToMax'
        . '|CancelEvent|CancelEventGroup|SetPhase|Schedule|ScheduleTimedEvent|ScheduleUniqueTimedEvent'
        . '|ScheduleEnrageTimer|ScheduleHealthCheckEvent|AddEventAtOffset';

    private const KIND = [
        'ScheduleEvent' => 'schedule',
        'RescheduleEvent' => 'reschedule',
        'Repeat' => 'repeat',
        'RepeatEvent' => 'repeat',
        'DelayEvents' => 'delay',
        'DelayEventsToMax' => 'delayToMax',
        'CancelEvent' => 'cancel',
        'CancelEventGroup' => 'cancelGroup',
        'SetPhase' => 'setPhase',
        'Schedule' => 'task',
        'ScheduleTimedEvent' => 'timedEvent',
        'ScheduleUniqueTimedEvent' => 'timedEvent',
        'ScheduleEnrageTimer' => 'enrage',
        'ScheduleHealthCheckEvent' => 'healthCheck',
        'AddEventAtOffset' => 'offset',
    ];

    /** Calls that put a spell on someone, as opposed to checking or removing it. */
    private const CAST_NAMES = '/Cast|AddAura|ApplyAura|SetAura|DoSpell|EnterVehicle|SummonCreature|DoSummon|SendSpell|AddSpell/';
    private const CORE_SPELL_ENUMS = '/^SPELL_(AURA|EFFECT|FAILED|CUSTOM_ERROR|CAST|SCHOOL|ATTR\d*|STATE|SCRIPT|DAMAGE_CLASS|HIT|MISS|INTERRUPT|LINK|PREVENTION|GROUP|SPECIFIC|FLAG|PROC|MOD|TARGET|RANGE|FACING|DISPEL|DMG|FAMILY)_/';
    private const REMOVE_NAMES = '/Remove|Interrupt|Dispel|Expire/';

    public readonly Source $source;
    public readonly Scanner $scanner;

    /** @var list<array<string,mixed>> */
    public array $enums = [];

    /** @var array<string,int> all enum constants with a known value */
    public array $constants = [];

    /** @var array<string,array<string,mixed>> */
    public array $classes = [];

    /** @var list<array<string,mixed>> */
    public array $schedules = [];

    /** @var list<array<string,mixed>> */
    public array $casts = [];

    /** @var list<array<string,mixed>> */
    public array $talks = [];

    /** @var list<array<string,mixed>> */
    public array $actions = [];

    /** @var list<array<string,mixed>> */
    public array $raidModes = [];

    /** @var list<array<string,mixed>> */
    public array $unparsed = [];

    /** @var list<array<string,mixed>> calls to own methods made from an event case or task */
    public array $helperCalls = [];

    /** @var array<string,array<string,true>> class => method names defined in this file */
    private array $methods = [];

    /** @var array<string,list<array{segment:Segment,expr:string}>> variable assignments by name */
    private array $assignments = [];

    /** @var array<int,array<string,mixed>> lambda block id => owning task / health check */
    private array $lambdaOwners = [];

    /** @var array<int,array{0:array<string,mixed>,1:string,2:array<string,mixed>,3:Call,4:Segment}> ScheduleTimedEvent calls by lambda block id */
    private array $timedEvents = [];

    /** @var array<string,string> task id => name of its TaskContext parameter */
    private array $taskParams = [];

    /**
     * @param array<string,int> $sharedConstants constants from shared headers
     */
    public function __construct(Source $source, private readonly array $sharedConstants = [])
    {
        $this->source = $source;
        $this->scanner = new Scanner($source);
        $this->parseEnums();
        $this->parseClasses();
        $this->collectAssignments();
        foreach ($this->scanner->segments as $segment) {
            $this->parseSegment($segment);
        }
        $this->parseTimedEventRepeats();
    }

    /** ScheduleTimedEvent(first..., [&]{ body }, repeatMin, repeatMax): the repeat follows the lambda. */
    private function parseTimedEventRepeats(): void
    {
        foreach ($this->timedEvents as $blockId => [$entry, $id, $context, $call, $segment]) {
            $tail = $this->scanner->blocks[$blockId]->tail ?? '';
            $tail = trim(preg_replace('/\)\s*$/', '', ltrim($tail, ", \t\n")) ?? '');
            if ($tail === '') {
                continue;
            }
            $args = array_values(array_filter(
                Call::splitArgs($tail, $tail, 0, strlen($tail)),
                static fn (string $a): bool => Duration::looksLikeDuration($a)
            ));
            if ($args === []) {
                continue;
            }
            $entry['kind'] = 'taskRepeat';
            $entry['raw'] = $call->raw . ' ... ' . $tail;
            $this->emitSchedule($entry, $id, array_slice($args, 0, 2), $segment, $context, $call, false);
        }
    }

    private function parseEnums(): void
    {
        $this->enums = EnumParser::parse($this->source, $this->sharedConstants);
        foreach ($this->enums as $enum) {
            foreach ($enum['values'] as $name => $entry) {
                if ($entry['value'] !== null) {
                    $this->constants[$name] = $entry['value'];
                } else {
                    $this->unparsed[] = [
                        'kind' => 'enum',
                        'reason' => 'enum value not constant',
                        'raw' => $name . ' = ' . $entry['raw'],
                        'file' => $this->source->file,
                        'line' => $entry['line'],
                    ];
                }
            }
        }
    }

    private function parseClasses(): void
    {
        foreach ($this->scanner->blocks as $block) {
            if ($block->kind === 'function') {
                for ($b = $block->parent; $b !== null; $b = $b->parent) {
                    if ($b->kind === 'class') {
                        $this->methods[$b->name][$block->name] = true;
                        break;
                    }
                }
            }
            if ($block->kind !== 'class') {
                continue;
            }
            $outer = $block->parent !== null && $block->parent->kind === 'class' ? $block->parent : null;
            $scriptName = $block->name;
            if ($outer !== null && $outer->base !== null && str_ends_with($outer->base, 'Script')) {
                // struct xAI nested in class x : public CreatureScript; the registered
                // name is the string passed to the base constructor, usually the class name.
                $scriptName = $outer->name;
                $body = substr($this->source->raw, $outer->start, ($outer->end ?? $outer->start) - $outer->start);
                if (preg_match('/\b' . preg_quote($outer->base, '/') . '\s*\(\s*"(\w+)"/', $body, $m)) {
                    $scriptName = $m[1];
                }
            }
            $this->classes[$block->name] = [
                'name' => $block->name,
                'base' => $block->base,
                'outer' => $outer?->name,
                'scriptName' => $scriptName,
                'line' => $block->line,
            ];
        }
    }

    /** Remember "Type name = expr" and "name = expr" statements for variable lookups. */
    private function collectAssignments(): void
    {
        foreach ($this->scanner->segments as $segment) {
            if ($segment->opens !== null) {
                continue;
            }
            if (preg_match('/^(?:(?:const\s+|static\s+|constexpr\s+)*[\w:]+(?:<[^<>]*>)?[\s\*&]+)?(\w+)\s*=(?!=)\s*(.+)$/s', $segment->masked, $m, PREG_OFFSET_CAPTURE)) {
                $name = $m[1][0];
                $expr = Scanner::normalize(substr($segment->raw, $m[2][1]));
                $this->assignments[$name][] = ['segment' => $segment, 'expr' => $expr];
            }
        }
    }

    private function parseSegment(Segment $segment): void
    {
        $context = $this->context($segment);

        foreach (Call::find($segment, $this->source, self::SCHEDULE_CALLS) as $call) {
            $this->parseScheduleCall($call, $segment, $context);
        }
        foreach (Call::find($segment, $this->source, 'Talk') as $call) {
            if (($call->args[0] ?? '') === '') {
                continue;
            }
            $this->talks[] = [
                'text' => $call->args[0],
                'receiver' => $this->receiverOf($segment, $call),
                'raw' => $call->raw,
            ] + $context + $this->position($call->line);
        }
        foreach (Call::find($segment, $this->source, 'DoAction|SetData|SetBossState') as $call) {
            if ($segment->opens !== null && $segment->opens->kind === 'function') {
                continue; // the definition, not a call
            }
            $this->actions[] = [
                'call' => $call->name,
                'args' => $call->args,
                'receiver' => $this->receiverOf($segment, $call),
                'raw' => $call->raw,
            ] + $context + $this->position($call->line);
        }
        $this->parseSpellRefs($segment, $context);
        $this->parseRaidModes($segment, $context);

        // Calls to the class's own methods from an event case or task: their casts belong to that event.
        if (($context['eventCase'] || $context['task'] !== null) && $segment->class !== null
            && preg_match_all('/(?<![\w>.:])([A-Za-z_]\w*)\s*\(/', $segment->masked, $m)) {
            foreach (array_unique($m[1]) as $name) {
                if ($name !== $segment->function && isset($this->methods[$segment->class][$name])) {
                    $this->helperCalls[] = ['method' => $name] + $context + $this->position($segment->line);
                }
            }
        }
    }

    /**
     * @param array<string,mixed> $context
     */
    private function parseScheduleCall(Call $call, Segment $segment, array $context): void
    {
        $kind = self::KIND[$call->name];
        $isDefinition = $segment->opens !== null && $segment->opens->kind === 'function';
        if ($isDefinition) {
            return;
        }
        $receiver = $call->receiver;
        // Schedule()/Repeat() are common names: require a scheduler-like receiver.
        if ($kind === 'task' && !preg_match('/sched/i', (string) $receiver) && !str_contains($segment->masked, 'TaskContext')) {
            return;
        }
        if ($kind === 'repeat' && $receiver === null) {
            return;
        }
        if ($kind === 'setPhase' && ($receiver === null || !preg_match('/events?\d?$/i', $receiver))) {
            return;
        }

        $entry = [
            'kind' => $kind,
            'event' => null,
            'min' => null,
            'max' => null,
            'raw' => $call->raw,
            'receiver' => $receiver,
            'group' => null,
            'phase' => null,
        ];
        $args = $call->args;
        $timeArgs = [];

        switch ($kind) {
            case 'schedule':
            case 'reschedule':
                $event = array_shift($args) ?? '';
                $timeArgs[] = array_shift($args) ?? '';
                if ($args && $this->isDurationArg($args[0], $segment)) {
                    $timeArgs[] = array_shift($args);
                }
                $entry['group'] = $args[0] ?? null;
                $entry['phase'] = $args[1] ?? null;
                $this->emitSchedule($entry, $event, $timeArgs, $segment, $context, $call);

                return;

            case 'repeat':
                $inTask = $context['task'] !== null && $receiver === ($this->taskParams[$context['task']] ?? null);
                $entry['kind'] = $inTask ? 'taskRepeat' : 'repeat';
                $event = $inTask ? $context['task'] : ($context['eventCase'][0] ?? null);
                if ($args === [] || $args === ['']) {
                    // context.Repeat() repeats with the original delay.
                    $entry['event'] = $event;
                    $entry['sameAsInitial'] = true;
                    $this->schedules[] = $entry + $context + $this->position($call->line);

                    return;
                }
                $timeArgs = array_slice($args, 0, 2);
                if ($event === null) {
                    $this->unparsed[] = [
                        'kind' => 'repeat',
                        'reason' => 'Repeat() outside of an event case',
                        'raw' => $call->raw,
                    ] + $this->position($call->line);
                }
                // A case with several labels repeats whichever event fired.
                $events = $inTask ? [$event] : ($context['eventCase'] ?: [null]);
                foreach ($events as $ev) {
                    $this->emitSchedule($entry, $ev, $timeArgs, $segment, $context, $call, false);
                }

                return;

            case 'delay':
            case 'delayToMax':
                $timeArgs[] = array_shift($args) ?? '';
                $entry['group'] = $args[0] ?? null;
                $this->emitSchedule($entry, null, $timeArgs, $segment, $context, $call, false);

                return;

            case 'cancel':
                $entry['event'] = $args[0] ?? null;
                break;

            case 'cancelGroup':
                $entry['group'] = $args[0] ?? null;
                break;

            case 'setPhase':
                $entry['phase'] = $args[0] ?? null;
                break;

            case 'task':
            case 'timedEvent':
                // Schedule(5s, [this](TaskContext context) {...}) / Schedule(5s, 10s, ...)
                // ScheduleTimedEvent(5s, 8s, [&] {...}, 20s, 25s)
                $lambda = $segment->opens !== null && $segment->opens->kind === 'lambda' ? $segment->opens : null;
                foreach ($args as $arg) {
                    if (str_starts_with($arg, '[') || !$this->isDurationArg($arg, $segment)) {
                        break;
                    }
                    $timeArgs[] = $arg;
                }
                $id = 'task@' . $call->line;
                $entry['kind'] = 'task';
                if ($lambda !== null) {
                    $this->lambdaOwners[$lambda->id] = ['task' => $id];
                    // The TaskContext parameter name is what Repeat() is called on inside the body.
                    if (preg_match('/TaskContext\s*&?\s*(\w+)\s*\)\s*$/', $segment->masked, $pm)) {
                        $this->taskParams[$id] = $pm[1];
                    }
                }
                $this->emitSchedule($entry, $id, array_slice($timeArgs, 0, 2), $segment, $context, $call, false);
                if ($kind === 'timedEvent' && $lambda !== null) {
                    $this->timedEvents[$lambda->id] = [$entry, $id, $context, $call, $segment];
                }

                return;

            case 'enrage':
                $entry['spell'] = $args[0] ?? null;
                $timeArgs[] = $args[1] ?? '';
                $entry['text'] = $args[2] ?? null;
                $this->emitSchedule($entry, 'enrage', $timeArgs, $segment, $context, $call, false);

                return;

            case 'healthCheck':
                $entry['health'] = $args[0] ?? null;
                if ($segment->opens !== null && $segment->opens->kind === 'lambda') {
                    $this->lambdaOwners[$segment->opens->id] = ['health' => 'HealthBelowPct(' . ($args[0] ?? '?') . ')'];
                }
                break;

            case 'offset':
                // AddEventAtOffset(event or lambda, time): the time is the last argument.
                $last = $args ? $args[count($args) - 1] : '';
                if ($last === '' || str_starts_with($last, '[')) {
                    $entry['note'] = 'delay follows the lambda body';
                    break;
                }
                $entry['event'] = $args[0] ?? null;
                $this->emitSchedule($entry, $args[0] ?? null, [$last], $segment, $context, $call, false);

                return;
        }

        $this->schedules[] = $entry + $context + $this->position($call->line);
    }

    /**
     * Resolve the time arguments and append one entry per event id.
     *
     * @param array<string,mixed> $entry
     * @param list<string> $timeArgs
     * @param array<string,mixed> $context
     */
    private function emitSchedule(array $entry, ?string $event, array $timeArgs, Segment $segment, array $context, Call $call, bool $splitEvent = true): void
    {
        $position = $this->position($call->line);
        $entry['time'] = implode(', ', $timeArgs);
        try {
            $variants = $this->evaluateTime($timeArgs, $segment);
            if (count($variants) === 1 && $variants[0]['conds'] === []) {
                $entry['min'] = $variants[0]['min'];
                $entry['max'] = $variants[0]['max'];
            } else {
                $entry['variants'] = array_map(static fn (array $v): array => $v + [
                    'difficulty' => Difficulty::fromConditions([...$context['conditions'], ...$v['conds']]),
                ], $variants);
            }
        } catch (Unresolved $e) {
            $entry['unresolved'] = $e->getMessage();
            $this->unparsed[] = [
                'kind' => $entry['kind'],
                'reason' => $e->getMessage(),
                'raw' => $call->raw,
            ] + $position;
        }

        // ScheduleEvent(IsHeroic() ? EVENT_A : EVENT_B, ...)
        $events = [[$event, []]];
        if ($splitEvent && $event !== null && preg_match('/^(.+?)\?\s*(\w+)\s*:\s*(\w+)$/', $event, $m)) {
            $cond = trim($m[1]);
            while ($cond !== '' && $cond[0] === '(' && Scanner::matchParen($cond, 0) === strlen($cond) - 1) {
                $cond = trim(substr($cond, 1, -1));
            }
            $events = [[$m[2], [$cond]], [$m[3], [Scanner::negate($cond)]]];
        } elseif ($splitEvent && $event !== null && !preg_match('/^\w+$/', $event)) {
            $this->unparsed[] = ['kind' => $entry['kind'], 'reason' => 'event id is not a constant', 'raw' => $call->raw] + $position;
        }
        foreach ($events as [$ev, $extra]) {
            $row = $entry;
            $row['event'] = $ev;
            $ctx = $context;
            if ($extra) {
                $ctx['conditions'] = [...$context['conditions'], ...$extra];
                $ctx['difficulty'] = Difficulty::fromConditions($ctx['conditions']);
            }
            $this->schedules[] = $row + $ctx + $position;
        }
    }

    /**
     * @param list<string> $timeArgs one argument (fixed) or two (min, max)
     * @return list<array{conds:list<string>,min:int,max:int}>
     */
    private function evaluateTime(array $timeArgs, Segment $segment): array
    {
        $duration = new Duration(fn (string $name): ?string => $this->resolveVariable($name, $segment));
        $first = $duration->evaluate($timeArgs[0] ?? '');
        if (count($timeArgs) < 2) {
            return $first;
        }
        $second = $duration->evaluate($timeArgs[1]);
        $out = [];
        foreach ($first as $a) {
            foreach ($second as $b) {
                $out[] = [
                    'conds' => array_values(array_unique([...$a['conds'], ...$b['conds']])),
                    'min' => min($a['min'], $b['min']),
                    'max' => max($a['max'], $b['max']),
                ];
            }
        }

        return $out;
    }

    /**
     * Definition of a variable as seen from $segment: a single assignment in the
     * same function before the use, else a single assignment anywhere in the class.
     */
    private function resolveVariable(string $name, Segment $segment): ?string
    {
        $candidates = $this->assignments[$name] ?? [];
        $local = array_values(array_filter(
            $candidates,
            static fn (array $a): bool => $a['segment']->class === $segment->class
                && $a['segment']->function === $segment->function
                && $a['segment']->offset < $segment->offset
        ));
        if (count($local) === 1) {
            return $local[0]['expr'];
        }
        if ($local) {
            return null; // assigned several times: depends on the path taken
        }
        $inClass = array_values(array_filter(
            $candidates,
            static fn (array $a): bool => $a['segment']->class === $segment->class
        ));
        // Ignore "x = 0" style resets next to one real definition.
        $real = array_values(array_filter($inClass, static fn (array $a): bool => !preg_match('/^(0|false|nullptr|0s|0ms)$/', $a['expr'])));
        if (count($real) === 1) {
            return $real[0]['expr'];
        }

        return null;
    }

    private function isDurationArg(string $arg, Segment $segment): bool
    {
        if (Duration::looksLikeDuration($arg)) {
            return true;
        }
        // A lower-case variable that resolves to a duration, e.g. (EVENT_X, minTime, maxTime).
        if (preg_match('/^[a-z_]\w*$/', $arg) && !preg_match('/^(true|false|nullptr)$/', $arg)) {
            $definition = $this->resolveVariable($arg, $segment);

            return $definition !== null && Duration::looksLikeDuration($definition);
        }

        return false;
    }

    /**
     * @param array<string,mixed> $context
     */
    private function parseSpellRefs(Segment $segment, array $context): void
    {
        if (!preg_match_all('/\bSPELL_\w+/', $segment->masked, $matches, PREG_OFFSET_CAPTURE)) {
            return;
        }
        if ($segment->block->kind === 'root' || preg_match('/^\w+\s*(=|$)/', $segment->masked) && $segment->class === null) {
            return;
        }
        foreach ($matches[0] as [$spell, $pos]) {
            // SPELL_AURA_*, SPELL_EFFECT_*, SPELL_FAILED_* ... are core enums, not spells of this script.
            if (!isset($this->constants[$spell]) && !isset($this->sharedConstants[$spell]) && preg_match(self::CORE_SPELL_ENUMS, $spell)) {
                continue;
            }
            $callers = self::enclosingCalls($segment->masked, $pos);
            $role = 'ref';
            foreach ($callers as $name) {
                if (preg_match(self::REMOVE_NAMES, $name)) {
                    $role = 'remove';
                    break;
                }
                if (preg_match(self::CAST_NAMES, $name)) {
                    $role = 'cast';
                }
            }
            $this->casts[] = [
                'spell' => $spell,
                'role' => $role,
                'call' => $callers[0] ?? null,
                'raw' => self::clip(Scanner::normalize($segment->raw)),
            ] + $context + $this->position($this->source->lineAt($segment->offset + $pos));
        }
    }

    /**
     * Names of the calls whose argument list contains $pos, innermost first.
     *
     * @return list<string>
     */
    private static function enclosingCalls(string $masked, int $pos): array
    {
        $names = [];
        $depth = 0;
        for ($i = $pos - 1; $i >= 0; $i--) {
            $c = $masked[$i];
            if ($c === ')') {
                $depth++;
            } elseif ($c === '(') {
                if ($depth > 0) {
                    $depth--;
                    continue;
                }
                if (preg_match('/(\w+)\s*(?:<[^<>()]*>)?\s*$/', substr($masked, 0, $i), $m)) {
                    $names[] = $m[1];
                }
            }
        }

        return $names;
    }

    /**
     * @param array<string,mixed> $context
     */
    private function parseRaidModes(Segment $segment, array $context): void
    {
        foreach (Call::find($segment, $this->source, 'RAID_MODE') as $call) {
            $this->raidModes[] = [
                'values' => $call->args,
                'slots' => count($call->args) === 4 ? Duration::RAID_MODE_4 : (count($call->args) === 2 ? Duration::RAID_MODE_2 : []),
                'raw' => self::clip(Scanner::normalize($segment->raw)),
            ] + $context + $this->position($call->line);
        }
    }

    /**
     * Where a segment runs: class, method, event case, conditions, difficulty.
     *
     * @return array<string,mixed>
     */
    private function context(Segment $segment): array
    {
        $conditions = $segment->conditions;
        $task = null;
        for ($b = $segment->block; $b !== null; $b = $b->parent) {
            $owner = $this->lambdaOwners[$b->id] ?? null;
            if ($owner === null) {
                continue;
            }
            if (isset($owner['health'])) {
                array_unshift($conditions, $owner['health']);
            }
            if (isset($owner['task']) && $task === null) {
                $task = $owner['task'];
            }
        }

        // Innermost switch over event ids, and the labels of any other switch (points, actions).
        $eventCase = [];
        $otherCase = [];
        foreach ($segment->caseStack as $i => $labels) {
            $switch = $segment->switchStack[$i] ?? '';
            $isEventSwitch = preg_match('/ExecuteEvent|GetEvent|event/i', $switch)
                || ($labels && preg_match('/^EVENT_/', $labels[0]));
            if ($isEventSwitch) {
                $eventCase = $labels;
            } else {
                $otherCase = $labels;
            }
        }

        return [
            'class' => $segment->class,
            'method' => $segment->function,
            'eventCase' => $eventCase,
            'case' => $otherCase,
            'task' => $task,
            'conditions' => $conditions,
            'difficulty' => Difficulty::fromConditions($conditions),
        ];
    }

    /** The object a call is made on when it is not the AI itself, e.g. "sindragosa->AI()". */
    private function receiverOf(Segment $segment, Call $call): ?string
    {
        $pos = $call->offset - $segment->offset;
        $before = rtrim(substr($segment->masked, 0, $pos));
        if (preg_match('/([\w\->.()]+?)\s*(?:->|\.)\s*(?:AI\(\)\s*->\s*)?$/', $before . ($call->receiver !== null ? '' : ''), $m)) {
            return $m[1];
        }
        if ($call->receiver !== null) {
            $start = strrpos(substr($segment->masked, 0, $pos + 1), ' ');
            $text = trim(substr($segment->raw, $start === false ? 0 : $start, $pos - ($start === false ? 0 : $start)));

            return $text !== '' ? $text : $call->receiver;
        }

        return null;
    }

    /** @return array{file:string,line:int} */
    private function position(int $line): array
    {
        return ['file' => $this->source->file, 'line' => $line];
    }

    private static function clip(string $text, int $max = 220): string
    {
        return strlen($text) > $max ? substr($text, 0, $max - 3) . '...' : $text;
    }
}
