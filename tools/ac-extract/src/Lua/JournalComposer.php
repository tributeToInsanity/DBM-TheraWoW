<?php

declare(strict_types=1);

namespace AcExtract\Lua;

use AcExtract\Data\SpellDb;
use AcExtract\Report\Calibration;

/**
 * Builds the journal data shipped with the DBM-Journal addon.
 *
 * Two sources are merged per boss:
 *
 *   data/journal/<raid>/<boss>.php   written by hand: summary, phases, which
 *                                    abilities are shown, roles, texts, strategy
 *   data/ac/<raid>/<boss>.json       the extract: timer values and their sources
 *
 * An optional data/journal/<raid>/_raid.php holds raid-wide texts: the
 * suggested group setup ('group') that the journal shows next to the per-boss
 * 'group' notes.
 *
 * The hand-written file never contains a timer value. It names the AzerothCore
 * event (and, where an event is scheduled from several places, the source
 * line), and the value is looked up in the extract. That keeps every number in
 * the journal traceable to a script line, and a stale line reference fails the
 * build instead of shipping a wrong value.
 *
 * Every spell id is checked against the client's Spell.dbc.
 */
final class JournalComposer
{
    public const ROLES = ['tank', 'healer', 'melee', 'ranged'];

    private const DIFFICULTIES = ['10N', '25N', '10H', '25H'];

    /** @var list<string> */
    private array $errors = [];

    private string $context = '';

    /** @var array<string,mixed> calibration data of the boss being built */
    private array $calibration = [];

    private int $phaseIndex = 0;

    public function __construct(private readonly SpellDb $spells)
    {
    }

    /** @return list<string> */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * @param array<string,mixed> $raid
     * @param array<string,array<string,mixed>> $extracts boss key => extract
     * @param array<string,array<string,mixed>> $texts    boss key => hand-written data
     * @param array<string,array<string,mixed>> $calibration boss key => data/calibration/<raid>/<boss>.json
     * @param array<string,mixed> $raidText data/journal/<raid>/_raid.php
     * @return array<string,mixed>
     */
    public function build(array $raid, array $extracts, array $texts, array $calibration = [], array $raidText = []): array
    {
        $this->errors = [];
        $bosses = [];
        $commit = null;
        foreach ($raid['bosses'] as $boss) {
            $key = $boss['key'];
            $this->context = $key;
            if (!isset($texts[$key])) {
                $this->error('no journal text file');
                continue;
            }
            $commit ??= $extracts[$key]['source']['commit'] ?? null;
            $this->calibration = $calibration[$key]['difficulties'] ?? [];
            $bosses[] = $this->boss($boss, $extracts[$key], $texts[$key]);
        }

        $this->context = '_raid';
        foreach (array_diff(array_keys($raidText), ['group']) as $unknown) {
            $this->error("unknown key '$unknown'");
        }

        return [
            'name' => $raid['name'],
            'zone' => $raid['zone'] ?? $raid['name'],
            'mapId' => $raid['mapId'] ?? null,
            'order' => $raid['order'] ?? 0,
            'source' => ['repo' => 'azerothcore/azerothcore-wotlk', 'commit' => $commit],
            'group' => isset($raidText['group']) ? $this->raidGroup($raidText['group']) : null,
            'bosses' => $bosses,
        ];
    }

    /**
     * The suggested group setup: an intro, the slots per group size (each size
     * lists what it adds to the smaller one) and general notes.
     *
     * @return array<string,mixed>
     */
    private function raidGroup(mixed $in): array
    {
        if (!is_array($in)) {
            $this->error('group must be a table');

            return [];
        }
        foreach (array_diff(array_keys($in), ['intro', 'sizes', 'notes']) as $unknown) {
            $this->error("unknown group key '$unknown'");
        }
        $sizes = [];
        foreach ((array) ($in['sizes'] ?? []) as $size => $lines) {
            if (!is_int($size) || $size < 1 || $size > 40) {
                $this->error("group size '$size' must be a number of players");
                continue;
            }
            $text = self::lines($lines);
            if ($text === '') {
                $this->error("group size $size is empty");
                continue;
            }
            $sizes[] = ['size' => $size, 'lines' => $text];
        }
        if ($sizes === []) {
            $this->error('group.sizes is empty');
        }
        usort($sizes, fn (array $a, array $b): int => $a['size'] <=> $b['size']);
        $intro = self::lines($in['intro'] ?? '');
        $notes = self::lines($in['notes'] ?? '');

        return [
            'intro' => $intro === '' ? null : $intro,
            'sizes' => $sizes,
            'notes' => $notes === '' ? null : $notes,
        ];
    }

    /**
     * @param array<string,mixed> $boss
     * @param array<string,mixed> $extract
     * @param array<string,mixed> $text
     * @return array<string,mixed>
     */
    private function boss(array $boss, array $extract, array $text): array
    {
        $known = ['summary', 'phases', 'strategy', 'heroic', 'group', 'verify'];
        foreach (array_diff(array_keys($text), $known) as $unknown) {
            $this->error("unknown key '$unknown'");
        }
        $verify = array_values($text['verify'] ?? []);

        $phases = [];
        foreach ($text['phases'] ?? [] as $i => $phase) {
            $abilities = [];
            $this->phaseIndex = $i;
            foreach ($phase['abilities'] ?? [] as $j => $ability) {
                $this->context = sprintf('%s phase %d ability %d', $boss['key'], $i + 1, $j + 1);
                $abilities[] = $this->ability($ability, $extract, $verify);
            }
            $phases[] = [
                'name' => (string) ($phase['name'] ?? ''),
                'trigger' => (string) ($phase['trigger'] ?? ''),
                'abilities' => $abilities,
            ];
        }
        $this->context = $boss['key'];
        if ($phases === []) {
            $this->error('no phases');
        }
        if (trim((string) ($text['summary'] ?? '')) === '') {
            $this->error('empty summary');
        }

        $strategy = [];
        foreach (['general', ...self::ROLES] as $part) {
            $strategy[$part] = self::lines($text['strategy'][$part] ?? '');
            if ($strategy[$part] === '') {
                $this->error("strategy.$part is empty");
            }
        }
        foreach (array_diff(array_keys($text['strategy'] ?? []), ['general', ...self::ROLES]) as $unknown) {
            $this->error("unknown strategy key '$unknown'");
        }

        return [
            'key' => $boss['journal'],
            'name' => $boss['name'],
            'npcId' => $boss['npcId'],
            'npcIds' => $boss['npcIds'] ?? null,
            'order' => $boss['order'],
            'summary' => self::lines($text['summary'] ?? ''),
            'phases' => $phases,
            'strategy' => $strategy,
            'difficulty' => ['heroic' => self::lines($text['heroic'] ?? '')],
            'group' => self::lines($text['group'] ?? '') ?: null,
            'verify' => array_values(array_unique($verify)),
        ];
    }

    /**
     * @param array<string,mixed> $in
     * @param array<string,mixed> $extract
     * @param list<string> $verify
     * @return array<string,mixed>
     */
    private function ability(array $in, array $extract, array &$verify): array
    {
        $known = ['spell', 'name', 'icon', 'roles', 'important', 'text', 'heroic', 'heroicOnly', 'size', 'timer', 'arrow'];
        foreach (array_diff(array_keys($in), $known) as $unknown) {
            $this->error("unknown key '$unknown'");
        }

        $out = [];
        $id = $in['spell'] ?? null;
        if ($id !== null) {
            $id = (int) $id;
            $this->context .= " (spell $id)";
            if ($this->spells->hasClientData() && !$this->spells->existsInClient($id)) {
                $this->error('spell is not in the client Spell.dbc');
            }
            $out['spellId'] = $id;
            $out['name'] = $in['name'] ?? $this->spells->name($id);
            $variants = array_values($this->spells->variants($id));
            if (count(array_unique($variants)) > 1) {
                foreach ($variants as $variant) {
                    if ($this->spells->hasClientData() && !$this->spells->existsInClient($variant)) {
                        $this->error("difficulty variant $variant is not in the client Spell.dbc");
                    }
                }
                $out['spellIds'] = $variants;
            }
        } else {
            if (empty($in['name'])) {
                $this->error('needs "spell" or "name"');
            }
            $this->context .= ' (' . ($in['name'] ?? '?') . ')';
            $out['name'] = (string) ($in['name'] ?? '');
            if (isset($in['icon'])) {
                $out['icon'] = (string) $in['icon'];
            }
        }

        $roles = array_values($in['roles'] ?? []);
        foreach (array_diff($roles, self::ROLES) as $bad) {
            $this->error("unknown role '$bad'");
        }
        $out['roles'] = array_values(array_intersect(self::ROLES, $roles));
        $out['important'] = (bool) ($in['important'] ?? false);
        $out['text'] = self::lines($in['text'] ?? '');
        if ($out['text'] === '') {
            $this->error('empty text');
        }
        if (isset($in['heroic'])) {
            $out['heroicText'] = self::lines($in['heroic']);
        }
        if (!empty($in['heroicOnly'])) {
            $out['heroicOnly'] = true;
        }
        if (isset($in['size'])) {
            if (!in_array($in['size'], [10, 25], true)) {
                $this->error('size must be 10 or 25');
            }
            $out['size'] = $in['size'];
        }
        if (isset($in['timer'])) {
            $timer = $this->timer($in['timer'], $extract, $verify);
            if ($timer !== null) {
                $observed = $this->observed($out);
                if ($observed !== []) {
                    $timer['observed'] = $observed;
                }
                $out['timer'] = $timer;
            }
        }
        if (isset($in['arrow'])) {
            $out['arrow'] = $this->arrow($in['arrow']);
        }

        return $out;
    }

    /**
     * 'timer' => 'EVENT_X'                              first cast on engage and the event's own repeat
     * 'timer' => ['event' => 'EVENT_X', 'first' => 1021] first cast from the schedule call on line 1021
     * 'timer' => ['first' => 128, 'cd' => 201]           both by source line
     *
     * "first" and "cd" accept a line number, false (leave out) or null (default).
     * Optional: class, file, note, firstNote.
     *
     * @param string|array<string,mixed> $in
     * @param array<string,mixed> $extract
     * @param list<string> $verify
     * @return array<string,mixed>|null
     */
    private function timer(string|array $in, array $extract, array &$verify): ?array
    {
        if (is_string($in)) {
            $in = ['event' => $in];
        }
        foreach (array_diff(array_keys($in), ['event', 'class', 'file', 'first', 'cd', 'note', 'firstNote']) as $unknown) {
            $this->error("unknown timer key '$unknown'");
        }
        $eventName = $in['event'] ?? null;
        $event = null;
        if ($eventName !== null) {
            $event = $this->findEvent($extract, $eventName, $in['class'] ?? null);
            if ($event === null) {
                $this->error("event $eventName not found in the extract");

                return null;
            }
        }
        $file = $in['file'] ?? $extract['source']['files'][0] ?? null;

        $first = $in['first'] ?? null;
        $cd = $in['cd'] ?? null;
        $firstRef = null;
        $cdRef = null;
        if (is_int($first)) {
            $firstRef = $this->scheduleAt($extract, $file, $first, $eventName);
        } elseif ($first === null && $event !== null) {
            foreach ($event['initial'] as $ref) {
                if (($ref['from']['type'] ?? '') === 'engage' && !$ref['retry']) {
                    $firstRef = $ref;
                    break;
                }
            }
        }
        if (is_int($cd)) {
            $cdRef = $this->scheduleAt($extract, $file, $cd, $eventName);
        } elseif ($cd === null && $event !== null) {
            foreach ($event['repeat'] as $ref) {
                if (!$ref['retry'] && empty($ref['sameAsInitial'])) {
                    $cdRef = $ref;
                    break;
                }
            }
        }
        if ($firstRef === null && $cdRef === null) {
            $this->error('timer resolves to nothing');

            return null;
        }

        $out = [];
        foreach (['first' => $firstRef, 'cd' => $cdRef] as $what => $ref) {
            if ($ref === null) {
                continue;
            }
            $value = self::seconds($ref);
            if ($value === null) {
                $verify[] = sprintf('%s: %s delay is not constant in the script (%s:%d)', $eventName ?? $what, $what, $ref['file'], $ref['line']);
                continue;
            }
            $out[$what] = $value;
        }
        if ($out === []) {
            return null;
        }
        if (isset($in['firstNote'])) {
            $out['firstNote'] = (string) $in['firstNote'];
        }
        if (isset($in['note'])) {
            $out['note'] = (string) $in['note'];
        }
        $main = $cdRef ?? $firstRef;
        $out['source'] = "{$main['file']}:{$main['line']}";
        if ($cdRef !== null && $firstRef !== null) {
            $out['firstSource'] = "{$firstRef['file']}:{$firstRef['line']}";
        }

        return $out;
    }

    /**
     * Values measured by "ac-extract calibrate --write", per difficulty:
     * { ["10N"] = { pulls, first = { min, median, max, n }, cd = { ... } } }.
     *
     * The first cast is counted from the pull, or from a stage change for an
     * ability of a later phase, so it only belongs to the phase it was
     * measured for, and it is left out when a later phase had no stage change
     * to count from (the time since the pull says nothing there). The
     * interval is added in every phase that lists the ability.
     *
     * @param array<string,mixed> $ability
     * @return array<string,array<string,mixed>>
     */
    private function observed(array $ability): array
    {
        $key = Calibration::key($ability);
        $out = [];
        foreach (self::DIFFICULTIES as $difficulty) {
            $entry = $this->calibration[$difficulty]['abilities'][$key] ?? null;
            if ($entry === null) {
                continue;
            }
            $values = [];
            $phase = $entry['phase'] ?? 0;
            if (isset($entry['first']) && $phase === $this->phaseIndex && ($phase === 0 || ($entry['firstFrom'] ?? 'pull') !== 'pull')) {
                $values['first'] = $entry['first'];
            }
            if (isset($entry['cd'])) {
                $values['cd'] = $entry['cd'];
            }
            if ($values !== []) {
                $out[$difficulty] = ['pulls' => $this->calibration[$difficulty]['pulls'] ?? 0] + $values;
            }
        }

        return $out;
    }

    /**
     * @param array<string,mixed> $extract
     * @return array<string,mixed>|null
     */
    private function findEvent(array $extract, string $name, ?string $class): ?array
    {
        $fallback = null;
        foreach ($extract['events'] as $event) {
            if ($event['event'] !== $name || ($class !== null && $event['class'] !== $class)) {
                continue;
            }
            if ($event['main']) {
                return $event;
            }
            $fallback ??= $event;
        }

        return $fallback;
    }

    /**
     * @param array<string,mixed> $extract
     * @return array<string,mixed>|null
     */
    private function scheduleAt(array $extract, ?string $file, int $line, ?string $event): ?array
    {
        $hits = [];
        foreach ($extract['schedules'] as $schedule) {
            if ($schedule['line'] !== $line || ($file !== null && $schedule['file'] !== $file)) {
                continue;
            }
            if ($event !== null && ($schedule['event'] ?? null) !== $event) {
                continue;
            }
            if (in_array($schedule['kind'], ['cancel', 'cancelGroup', 'setPhase', 'delay', 'delayToMax', 'healthCheck'], true)) {
                continue; // these carry no delay of their own
            }
            $hits[] = $schedule;
        }
        if ($hits === []) {
            $this->error("no schedule call" . ($event !== null ? " for $event" : '') . " at $file:$line");

            return null;
        }
        if (count($hits) > 1) {
            $this->error("$file:$line has " . count($hits) . ' schedule calls, name the event');
        }

        return $hits[0];
    }

    /**
     * Arrow shown by the addon while a raid member carries the marking debuff.
     *
     * mode      'to' or 'away'
     * aura      spell id of the debuff that marks the player; difficulty
     *           variants are matched by name in game
     * show      who sees the arrow: 'others' (default; everybody but the marked
     *           players) or 'marked' (only marked players, pointing at each other)
     * distance  yards at which the arrow hides (optional)
     * time      seconds after which it hides at the latest (optional)
     *
     * @param array<string,mixed> $in
     * @return array<string,mixed>
     */
    private function arrow(array $in): array
    {
        foreach (array_diff(array_keys($in), ['mode', 'aura', 'show', 'distance', 'time']) as $unknown) {
            $this->error("unknown arrow key '$unknown'");
        }
        $mode = $in['mode'] ?? null;
        $show = $in['show'] ?? 'others';
        if (!in_array($mode, ['to', 'away'], true)) {
            $this->error('arrow.mode must be "to" or "away"');
        }
        if (!in_array($show, ['others', 'marked'], true)) {
            $this->error('arrow.show must be "others" or "marked"');
        }
        $aura = $in['aura'] ?? null;
        if (!is_int($aura)) {
            $this->error('arrow.aura must be the spell id of the debuff that marks the player');
        } elseif ($this->spells->hasClientData() && !$this->spells->existsInClient($aura)) {
            $this->error("arrow.aura $aura is not in the client Spell.dbc");
        }
        foreach (['distance', 'time'] as $key) {
            if (isset($in[$key]) && (!is_numeric($in[$key]) || $in[$key] <= 0)) {
                $this->error("arrow.$key must be a positive number");
            }
        }

        return array_filter([
            'mode' => $mode,
            'aura' => $aura,
            'show' => $show === 'others' ? null : $show,
            'distance' => $in['distance'] ?? null,
            'time' => $in['time'] ?? null,
        ], static fn (mixed $v): bool => $v !== null);
    }

    /**
     * Seconds as { min, max }. Values that differ by difficulty add
     * byDifficulty = { ["10N"] = { min, max }, ... }; values that depend on
     * runtime state add conditional = true and give the overall range.
     *
     * @param array<string,mixed> $ref
     * @return array<string,mixed>|null
     */
    private static function seconds(array $ref): ?array
    {
        if (($ref['min'] ?? null) !== null) {
            return ['min' => $ref['min'] / 1000, 'max' => $ref['max'] / 1000];
        }
        $variants = $ref['variants'] ?? [];
        if ($variants === []) {
            return null;
        }
        $out = [
            'min' => min(array_column($variants, 'min')) / 1000,
            'max' => max(array_column($variants, 'max')) / 1000,
        ];
        $byDifficulty = [];
        foreach ($variants as $v) {
            if (count($v['difficulty']) === 4) {
                $out['conditional'] = true;

                return $out;
            }
            foreach ($v['difficulty'] as $d) {
                $byDifficulty[$d] = ['min' => $v['min'] / 1000, 'max' => $v['max'] / 1000];
            }
        }
        $ordered = [];
        foreach (self::DIFFICULTIES as $d) {
            if (isset($byDifficulty[$d])) {
                $ordered[$d] = $byDifficulty[$d];
            }
        }
        $out['byDifficulty'] = $ordered;

        return $out;
    }

    /** A string, or a list of lines joined with newlines. */
    private static function lines(mixed $text): string
    {
        if (is_array($text)) {
            $text = implode("\n", array_map('trim', $text));
        }

        return trim((string) $text);
    }

    private function error(string $message): void
    {
        $this->errors[] = "{$this->context}: $message";
    }
}
