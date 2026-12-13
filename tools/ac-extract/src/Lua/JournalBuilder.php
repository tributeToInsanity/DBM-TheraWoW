<?php

declare(strict_types=1);

namespace AcExtract\Lua;

use AcExtract\Data\SpellDb;

/**
 * Turns the raw extracts into the journal data schema used by DBM-Journal:
 *
 *   { name, bosses = { { key, npcId, order, summary, phases = { { name, trigger,
 *     abilities = { { spellId, roles, important, text, timer = { first, cd, source } } } } },
 *     strategy = { general, tank, healer, melee, ranged }, difficulty = { heroic }, verify = {} } } }
 *
 * What can be derived from the scripts is filled in: abilities, spell ids,
 * timers and their sources. Texts, roles and phase structure are written by
 * hand and merged in later; they are left empty here.
 */
final class JournalBuilder
{
    public function __construct(private readonly SpellDb $spells)
    {
    }

    /**
     * @param array<string,mixed> $raid
     * @param array<string,array<string,mixed>> $extracts
     * @return array<string,mixed>
     */
    public function build(array $raid, array $extracts): array
    {
        $bosses = [];
        $commit = null;
        foreach ($raid['bosses'] as $boss) {
            $extract = $extracts[$boss['key']];
            $commit ??= $extract['source']['commit'] ?? null;
            $bosses[] = $this->boss($boss, $extract);
        }

        return [
            'name' => $raid['name'],
            'mapId' => $raid['mapId'] ?? null,
            'source' => ['repo' => 'azerothcore/azerothcore-wotlk', 'commit' => $commit],
            'bosses' => $bosses,
        ];
    }

    /**
     * @param array<string,mixed> $boss
     * @param array<string,mixed> $extract
     * @return array<string,mixed>
     */
    private function boss(array $boss, array $extract): array
    {
        $verify = [];
        $abilities = [];
        $seen = [];
        foreach ($extract['events'] as $event) {
            if (!$event['main'] || $event['spells'] === []) {
                continue;
            }
            $spell = $this->primarySpell($event, $verify);
            if ($spell === null || isset($seen[$spell['spellId']])) {
                continue;
            }
            $seen[$spell['spellId']] = true;
            $abilities[] = $this->ability($event, $spell, $verify);
        }

        foreach ($extract['enums']['spells'] as $name => $row) {
            if ($row['value'] !== null && $this->spells->hasClientData() && !$this->spells->existsInClient($row['value'])) {
                $verify[] = sprintf(
                    '%s = %d is not in the client Spell.dbc%s (%s:%d)',
                    $name,
                    $row['value'],
                    $this->spells->isServerOnly($row['value']) ? ' (server-side spell)' : '',
                    $row['file'],
                    $row['line']
                );
            }
        }
        foreach ($extract['unparsed'] as $u) {
            $verify[] = sprintf('unparsed %s at %s:%d: %s', $u['kind'], $u['file'], $u['line'], $u['reason']);
        }

        return [
            'key' => $boss['journal'],
            'name' => $boss['name'],
            'npcId' => $boss['npcId'],
            'npcIds' => $boss['npcIds'] ?? null,
            'order' => $boss['order'],
            'summary' => '',
            'phases' => [
                ['name' => '', 'trigger' => '', 'abilities' => $abilities],
            ],
            'strategy' => ['general' => '', 'tank' => '', 'healer' => '', 'melee' => '', 'ranged' => ''],
            'difficulty' => ['heroic' => ''],
            'verify' => array_values(array_unique($verify)),
        ];
    }

    /**
     * First spell of the event that the client can display.
     *
     * @param array<string,mixed> $event
     * @param list<string> $verify
     * @return array<string,mixed>|null
     */
    private function primarySpell(array $event, array &$verify): ?array
    {
        foreach ($event['spells'] as $spell) {
            if (!$this->spells->hasClientData() || $this->spells->existsInClient($spell['spellId'])) {
                return $spell;
            }
        }

        return null;
    }

    /**
     * @param array<string,mixed> $event
     * @param array<string,mixed> $spell
     * @param list<string> $verify
     * @return array<string,mixed>
     */
    private function ability(array $event, array $spell, array &$verify): array
    {
        $id = $spell['spellId'];
        $variants = $this->spells->variants($id);
        $ability = [
            'spellId' => $id,
            'name' => $this->spells->name($id),
            'spellIds' => count(array_unique($variants)) > 1 ? array_values($variants) : null,
            'event' => $event['event'],
            'roles' => [],
            'important' => false,
            'text' => '',
        ];
        if (count($spell['difficulty']) < 4) {
            $ability['difficulties'] = $spell['difficulty'];
        }

        $first = null;
        $cd = null;
        $source = null;
        foreach ($event['initial'] as $ref) {
            if (($ref['from']['type'] ?? '') === 'engage' && !$ref['retry']) {
                $first = self::seconds($ref);
                $source = "{$ref['file']}:{$ref['line']}";
                if (count($ref['difficulty']) < 4 && !isset($ability['difficulties'])) {
                    $ability['difficulties'] = $ref['difficulty'];
                }
                break;
            }
        }
        $cdSource = null;
        foreach ($event['repeat'] as $ref) {
            if (!$ref['retry'] && empty($ref['sameAsInitial'])) {
                $cd = self::seconds($ref);
                $cdSource = "{$ref['file']}:{$ref['line']}";
                break;
            }
        }
        if ($first !== null || $cd !== null) {
            $ability['timer'] = [
                'first' => $first,
                'cd' => $cd,
                'source' => $cdSource ?? $source,
                'firstSource' => $cdSource !== null && $source !== null ? $source : null,
            ];
        }
        foreach ([...$event['initial'], ...$event['repeat']] as $ref) {
            if (isset($ref['unresolved'])) {
                $verify[] = "{$event['event']}: delay not constant at {$ref['file']}:{$ref['line']} ({$ref['unresolved']})";
            }
        }

        return $ability;
    }

    /**
     * Seconds as { min, max }; per-difficulty values as { min, max, byDifficulty = { ["10N"] = {...} } }.
     *
     * @param array<string,mixed> $ref
     * @return array<string,mixed>|null
     */
    private static function seconds(array $ref): ?array
    {
        if ($ref['min'] !== null) {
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
                $out['conditional'] = true; // depends on runtime state, not on difficulty

                return $out;
            }
            foreach ($v['difficulty'] as $d) {
                $byDifficulty[$d] = ['min' => $v['min'] / 1000, 'max' => $v['max'] / 1000];
            }
        }
        $out['byDifficulty'] = $byDifficulty;

        return $out;
    }
}
