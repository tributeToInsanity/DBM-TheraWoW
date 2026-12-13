<?php

declare(strict_types=1);

namespace AcExtract\Report;

use AcExtract\Transcriptor\EncounterParser;

/**
 * Compares what a boss really did in the recorded fights (Transcriptor logs)
 * with the timers of the journal data, which come from the AzerothCore scripts.
 *
 * Per difficulty and ability:
 *
 *   first     time of the first cast in each pull, or after the last stage
 *             change before it for abilities of a later journal phase
 *   interval  gaps between two casts of the same creature, all pulls pooled;
 *             gaps that contain a stage change are left out
 *
 * each as min / median / max / number of samples.
 */
final class Calibration
{
    /** Events of one cast arrive together; the best one to time a cast with comes first. */
    private const PRIORITY = EncounterParser::EVENTS;

    /** Casts of one creature closer together than this are one cast (several targets, several summons). */
    private const SAME_CAST = 1.5;
    private const SAME_AURA = 2.0;

    /** Seconds an observed value may leave the range of the script before it is flagged. */
    private const TOLERANCE_FIRST = 0.5;
    private const TOLERANCE_SHORTER = 0.5;
    private const TOLERANCE_LONGER = 1.5;
    /** DBM notices a stage change a little after the script switched. */
    private const TOLERANCE_STAGE = 2.0;

    private const DIFFICULTIES = ['10N', '25N', '10H', '25H'];

    /**
     * @param list<array<string,mixed>> $encounters encounters of one boss (EncounterParser)
     * @param array<string,mixed>|null $journal     the boss of the composed journal data, if there is one
     * @return array<string,mixed>
     */
    public static function analyse(array $encounters, ?array $journal): array
    {
        $abilities = self::abilities($journal);
        $byDifficulty = [];
        foreach ($encounters as $encounter) {
            $byDifficulty[$encounter['difficulty']][] = $encounter;
        }
        $order = array_flip(self::DIFFICULTIES);
        uksort($byDifficulty, static fn ($x, $y): int => ($order[$x] ?? 9) <=> ($order[$y] ?? 9));

        $difficulties = [];
        foreach ($byDifficulty as $difficulty => $pulls) {
            $difficulty = (string) $difficulty;
            $rows = [];
            $claimed = [];
            foreach ($abilities as $ability) {
                if (($ability['heroicOnly'] && !str_ends_with($difficulty, 'H')) || ($ability['size'] !== null && !str_starts_with($difficulty, (string) $ability['size']))) {
                    continue; // not part of the fight on this difficulty
                }
                $ids = self::seenIds($pulls, $ability, $claimed);
                $claimed += array_flip($ids);
                $rows[] = self::abilityRow($ability, $difficulty, $pulls, $ids);
            }
            $other = [];
            foreach (self::spellIds($pulls) as $id => $info) {
                if (isset($claimed[$id])) {
                    continue;
                }
                $measured = self::measure($pulls, [$id], false);
                unset($measured['gaps']);
                $other[] = ['spellId' => $id] + $info + $measured;
            }
            usort($other, static fn (array $x, array $y): int => [$x['first']['min'] ?? INF, $x['spellId']] <=> [$y['first']['min'] ?? INF, $y['spellId']]);
            $difficulties[$difficulty] = ['pulls' => count($pulls), 'abilities' => $rows, 'other' => $other];
        }

        return ['pulls' => $encounters, 'difficulties' => $difficulties];
    }

    /**
     * Journal abilities in display order; an ability listed in several phases
     * is measured once, for the first phase that lists it. Entries that are
     * neither a spell nor timed (positioning notes and the like) are left out.
     *
     * @param array<string,mixed>|null $journal
     * @return list<array<string,mixed>>
     */
    private static function abilities(?array $journal): array
    {
        $out = [];
        foreach ($journal['phases'] ?? [] as $phaseIndex => $phase) {
            foreach ($phase['abilities'] as $ability) {
                $key = self::key($ability);
                if (isset($out[$key]) || (!isset($ability['spellId']) && !isset($ability['timer']))) {
                    continue;
                }
                $ids = isset($ability['spellId']) ? array_values(array_unique([$ability['spellId'], ...($ability['spellIds'] ?? [])])) : [];
                $out[$key] = [
                    'key' => $key,
                    'name' => (string) $ability['name'],
                    'spellId' => $ability['spellId'] ?? null,
                    'ids' => $ids,
                    'phase' => $phaseIndex,
                    'phaseName' => (string) $phase['name'],
                    'timer' => $ability['timer'] ?? null,
                    'heroicOnly' => !empty($ability['heroicOnly']),
                    'size' => $ability['size'] ?? null,
                ];
            }
        }

        return array_values($out);
    }

    /**
     * Key of an ability in the calibration data: its spell id, or its name
     * for the few abilities that have none.
     *
     * @param array<string,mixed> $ability
     */
    public static function key(array $ability): string
    {
        return isset($ability['spellId']) ? (string) $ability['spellId'] : 'name:' . $ability['name'];
    }

    /**
     * Spell ids of the log that belong to an ability: its own ids, or, when
     * none of them was logged, other spells of the same name (the journal may
     * name the debuff while the log shows the cast).
     *
     * @param list<array<string,mixed>> $pulls
     * @param array<string,mixed> $ability
     * @param array<int,mixed> $claimed
     * @return list<int>
     */
    private static function seenIds(array $pulls, array $ability, array $claimed): array
    {
        $logged = self::spellIds($pulls);
        $ids = array_values(array_filter($ability['ids'], static fn (int $id): bool => isset($logged[$id])));
        if ($ids !== []) {
            return $ids;
        }
        $known = [];
        foreach ($logged as $id => $info) {
            if ($info['name'] === $ability['name'] && !isset($claimed[$id])) {
                $known[] = $id;
            }
        }

        return $known;
    }

    /**
     * @param list<array<string,mixed>> $pulls
     * @return array<int,array{name:string,npcs:array<int,string>}>
     */
    private static function spellIds(array $pulls): array
    {
        $out = [];
        foreach ($pulls as $pull) {
            foreach ($pull['spells'] as $id => $spell) {
                $out[$id]['name'] ??= $spell['name'];
                $out[$id]['npcs'] = ($out[$id]['npcs'] ?? []) + $spell['npcs'];
            }
        }

        return $out;
    }

    /**
     * @param array<string,mixed> $ability
     * @param list<array<string,mixed>> $pulls
     * @param list<int> $ids
     * @return array<string,mixed>
     */
    private static function abilityRow(array $ability, string $difficulty, array $pulls, array $ids): array
    {
        $row = [
            'key' => $ability['key'],
            'name' => $ability['name'],
            'spellId' => $ability['spellId'],
            'phase' => $ability['phase'],
            'phaseName' => $ability['phaseName'],
            'seenAs' => $ids,
            'ac' => ['first' => self::expected($ability['timer']['first'] ?? null, $difficulty), 'cd' => self::expected($ability['timer']['cd'] ?? null, $difficulty)],
            'source' => $ability['timer']['source'] ?? null,
        ] + self::measure($pulls, $ids, $ability['phase'] > 0);
        $row['skipped'] = 0;
        $ac = $row['ac']['cd'];
        if ($ac !== null && empty($ac['conditional'])) {
            $regular = array_values(array_filter($row['gaps'], static fn (float $gap): bool => !self::isSkippedCast($gap, $ac)));
            // Only when ordinary gaps remain: a boss that always takes twice as long does differ.
            if ($regular !== [] && count($regular) < count($row['gaps'])) {
                $row['skipped'] = count($row['gaps']) - count($regular);
                $row['cd'] = self::stats($regular);
            }
        }
        unset($row['gaps']);
        $row['verdict'] = self::verdict($row);

        return $row;
    }

    /**
     * A gap that is a whole multiple of the script interval: one or more
     * casts in between did not happen (school locked by an interrupt, no
     * valid target, boss moving) and the event simply came round again.
     *
     * @param array{min:float,max:float} $ac
     */
    private static function isSkippedCast(float $gap, array $ac): bool
    {
        if ($ac['min'] <= 0 || $gap <= $ac['max'] + self::TOLERANCE_LONGER) {
            return false;
        }
        $times = max(2, (int) round($gap / (($ac['min'] + $ac['max']) / 2)));

        return $gap >= $times * $ac['min'] - self::TOLERANCE_SHORTER && $gap <= $times * $ac['max'] + self::TOLERANCE_LONGER;
    }

    /**
     * The script's range for one difficulty.
     *
     * @param array<string,mixed>|null $value
     * @return array{min:float,max:float,conditional?:bool}|null
     */
    private static function expected(?array $value, string $difficulty): ?array
    {
        if ($value === null) {
            return null;
        }
        $range = $value['byDifficulty'][$difficulty] ?? $value;
        $out = ['min' => (float) $range['min'], 'max' => (float) $range['max']];
        if (!empty($value['conditional'])) {
            $out['conditional'] = true;
        }

        return $out;
    }

    /**
     * @param list<array<string,mixed>> $pulls
     * @param list<int> $ids
     * @param bool $stageRelative measure the first cast from the last stage change before it
     * @return array{event:?string,casts:int,first:?array<string,float|int>,firstFrom:?string,cd:?array<string,float|int>,merged:bool,gaps:list<float>}
     */
    private static function measure(array $pulls, array $ids, bool $stageRelative): array
    {
        $event = null;
        foreach (self::PRIORITY as $candidate) {
            foreach ($pulls as $pull) {
                foreach ($ids as $id) {
                    if (isset($pull['spells'][$id]['events'][$candidate])) {
                        $event = $candidate;
                        break 3;
                    }
                }
            }
        }
        $empty = ['event' => null, 'casts' => 0, 'first' => null, 'firstFrom' => null, 'cd' => null, 'merged' => false, 'gaps' => []];
        if ($event === null) {
            return $empty;
        }
        $window = $event === 'SPELL_AURA_APPLIED' ? self::SAME_AURA : self::SAME_CAST;

        $firsts = [];
        $stageFirsts = [];
        $perSource = [];
        $mergedGaps = [];
        $casts = 0;
        foreach ($pulls as $pull) {
            $bySource = [];
            foreach ($ids as $id) {
                foreach ($pull['spells'][$id]['events'][$event] ?? [] as $guid => $times) {
                    $bySource[$guid] = array_merge($bySource[$guid] ?? [], $times);
                }
            }
            if ($bySource === []) {
                continue;
            }
            $all = [];
            $changes = array_column($pull['stages'], 'time');
            foreach ($bySource as $times) {
                $times = self::dedupe($times, $window);
                $casts += count($times);
                $perSource = array_merge($perSource, self::gaps($times, $changes));
                $all = array_merge($all, $times);
            }
            $all = self::dedupe($all, $window);
            $mergedGaps = array_merge($mergedGaps, self::gaps($all, $changes));
            $first = $all[0];
            $firsts[] = $first;
            $stage = null;
            foreach ($pull['stages'] as $change) {
                if ($change['time'] <= $first + 0.5) {
                    $stage = $change;
                }
            }
            if ($stage !== null) {
                $stageFirsts[(string) $stage['stage']][] = max(0.0, round($first - $stage['time'], 2));
            }
        }

        $out = $empty;
        $out['event'] = $event;
        $out['casts'] = $casts;
        // Triggers and adds that cast once each have no gap of their own;
        // then the casts of all of them are read as one sequence.
        $out['merged'] = $perSource === [] && $mergedGaps !== [];
        $out['gaps'] = $out['merged'] ? $mergedGaps : $perSource;
        $out['cd'] = self::stats($out['gaps']);
        if ($stageRelative && $stageFirsts !== []) {
            // the stage most pulls agree on
            uasort($stageFirsts, static fn (array $x, array $y): int => count($y) <=> count($x));
            $stage = (string) array_key_first($stageFirsts);
            $out['first'] = self::stats($stageFirsts[$stage]);
            $out['firstFrom'] = "stage $stage";
        } else {
            $out['first'] = self::stats($firsts);
            $out['firstFrom'] = 'pull';
        }

        return $out;
    }

    /**
     * @param list<float> $times
     * @return list<float>
     */
    private static function dedupe(array $times, float $window): array
    {
        sort($times);
        $out = [];
        foreach ($times as $time) {
            if ($out === [] || $time - $out[count($out) - 1] >= $window) {
                $out[] = $time;
            }
        }

        return $out;
    }

    /**
     * Gaps between consecutive casts. A gap with a stage change in it is left
     * out: phase transitions reschedule or pause most events.
     *
     * @param list<float> $times
     * @param list<float> $changes times of the stage changes
     * @return list<float>
     */
    private static function gaps(array $times, array $changes): array
    {
        $out = [];
        for ($i = 1, $n = count($times); $i < $n; $i++) {
            foreach ($changes as $change) {
                if ($change > $times[$i - 1] && $change <= $times[$i]) {
                    continue 2;
                }
            }
            $out[] = round($times[$i] - $times[$i - 1], 2);
        }

        return $out;
    }

    /**
     * @param list<float> $values
     * @return array{min:float,median:float,max:float,n:int}|null
     */
    public static function stats(array $values): ?array
    {
        $n = count($values);
        if ($n === 0) {
            return null;
        }
        sort($values);
        $median = $n % 2 === 1 ? $values[intdiv($n, 2)] : ($values[$n / 2 - 1] + $values[$n / 2]) / 2;

        return ['min' => round($values[0], 2), 'median' => round($median, 2), 'max' => round($values[$n - 1], 2), 'n' => $n];
    }

    /**
     * "ok", "DIFFERS (...)", "check first" (stage relative, so only roughly
     * comparable), "not seen" or "" when there is nothing to compare with.
     *
     * @param array<string,mixed> $row
     */
    private static function verdict(array $row): string
    {
        if ($row['event'] === null) {
            return 'not seen';
        }
        $compared = false;
        $differs = [];
        $soft = false;
        $first = $row['first'];
        $ac = $row['ac']['first'];
        if ($first !== null && $ac !== null && empty($ac['conditional'])) {
            if ($row['phase'] === 0) {
                $compared = true;
                if ($first['min'] < $ac['min'] - self::TOLERANCE_FIRST || $first['max'] > $ac['max'] + self::TOLERANCE_LONGER) {
                    $differs[] = 'first';
                }
            } elseif ($row['firstFrom'] !== 'pull') {
                $compared = true;
                $soft = $first['median'] < $ac['min'] - self::TOLERANCE_STAGE || $first['median'] > $ac['max'] + self::TOLERANCE_STAGE;
            }
        }
        $cd = $row['cd'];
        $ac = $row['ac']['cd'];
        if ($cd !== null && $ac !== null && empty($ac['conditional'])) {
            $compared = true;
            if ($cd['min'] < $ac['min'] - self::TOLERANCE_SHORTER || $cd['median'] > $ac['max'] + self::TOLERANCE_LONGER) {
                $differs[] = 'interval';
            }
        }
        if ($differs !== []) {
            return 'DIFFERS (' . implode(', ', $differs) . ')';
        }
        if ($soft) {
            return 'check first';
        }

        return $compared ? 'ok' : '';
    }

    /**
     * Data for data/calibration/<raid>/<boss>.json: the measured values per
     * difficulty, keyed like the journal abilities. Difficulties that are in
     * $previous but not in this analysis are kept.
     *
     * @param array<string,mixed> $analysis
     * @param array<string,mixed>|null $previous earlier content of the file
     * @return array<string,mixed>
     */
    public static function export(string $bossKey, array $analysis, ?array $previous = null): array
    {
        $difficulties = $previous['difficulties'] ?? [];
        foreach ($analysis['difficulties'] as $difficulty => $data) {
            $dates = [];
            foreach ($analysis['pulls'] as $pull) {
                if ($pull['difficulty'] === $difficulty) {
                    $dates[$pull['date']] = true;
                }
            }
            $abilities = [];
            foreach ($data['abilities'] as $row) {
                if ($row['event'] === null) {
                    continue;
                }
                $entry = ['name' => $row['name'], 'event' => $row['event'], 'seenAs' => $row['seenAs'], 'phase' => $row['phase']];
                if ($row['first'] !== null) {
                    $entry['first'] = $row['first'];
                    $entry['firstFrom'] = $row['firstFrom'];
                }
                if ($row['cd'] !== null) {
                    $entry['cd'] = $row['cd'];
                }
                $abilities[$row['key']] = $entry;
            }
            $difficulties[$difficulty] = ['pulls' => $data['pulls'], 'dates' => array_keys($dates), 'abilities' => $abilities];
        }
        $order = array_flip(self::DIFFICULTIES);
        uksort($difficulties, static fn ($x, $y): int => ($order[$x] ?? 9) <=> ($order[$y] ?? 9));

        return ['boss' => $bossKey, 'difficulties' => $difficulties];
    }

    /**
     * @param array<string,mixed> $boss     boss entry of the raid configuration
     * @param array<string,mixed> $analysis result of analyse()
     */
    public static function render(array $boss, array $analysis, bool $hasJournal): string
    {
        $pulls = $analysis['pulls'];
        $out = ["# Calibration: {$boss['name']}", ''];
        $out[] = sprintf(
            'Measured from %d recorded pull%s (Transcriptor) and compared with the AzerothCore timers of the journal data.',
            count($pulls),
            count($pulls) === 1 ? '' : 's'
        );
        $out[] = 'All values are seconds. Regenerate with `tools/ac-extract/bin/ac-extract calibrate`.';
        $out[] = '';
        $out[] = '## Pulls';
        $out[] = '';
        $out[] = '| # | Log started | Difficulty | Result | Length | Stage changes |';
        $out[] = '|--:|---|---|---|--:|---|';
        foreach ($pulls as $i => $pull) {
            $stages = array_map(static fn (array $s): string => sprintf('%s at %s', $s['stage'], self::num($s['time'])), $pull['stages']);
            $out[] = sprintf(
                '| %d | %s %s | %s | %s | %s | %s |',
                $i + 1,
                $pull['date'],
                $pull['clock'],
                $pull['difficulty'],
                $pull['result'] === 'open' ? 'log ended' : $pull['result'],
                self::clock((float) $pull['duration']),
                $stages === [] ? '' : implode(', ', $stages)
            );
        }
        $out[] = '';
        $out[] = 'How to read the tables:';
        $out[] = '';
        $out[] = '- **First**: first cast after the pull. For abilities of a later journal phase it is counted from the';
        $out[] = '  last stage change DBM announced before the cast ("after stage 2"), which is only roughly the moment';
        $out[] = '  the script switched phases. Where DBM announced none, it says "after pull" and is not compared.';
        $out[] = '- **Interval**: gap between two casts of the same creature, all pulls pooled. Gaps with a stage change';
        $out[] = '  in them are left out. "+1 skipped" is a gap of twice (or three times) the script interval: a cast in';
        $out[] = '  between did not happen, for example because an interrupt locked the spell school. It is not counted.';
        $out[] = '- Observed values are `min / median / max (samples)`; a single number means all samples agree.';
        $out[] = '- **AC** is the range the script schedules. The server holds events back while the boss is casting,';
        $out[] = '  so observed values slightly above the range are normal.';
        $out[] = '- **DIFFERS**: observed values leave the script range by more than the tolerance';
        $out[] = sprintf(
            '  (first: %s s earlier or %s s later, interval: %s s shorter or median %s s longer). **check first**: a stage relative first cast is off by more than %s s.',
            self::num(self::TOLERANCE_FIRST),
            self::num(self::TOLERANCE_LONGER),
            self::num(self::TOLERANCE_SHORTER),
            self::num(self::TOLERANCE_LONGER),
            self::num(self::TOLERANCE_STAGE)
        );

        foreach ($analysis['difficulties'] as $difficulty => $data) {
            $out[] = '';
            $out[] = sprintf('## %s (%d pull%s)', $difficulty, $data['pulls'], $data['pulls'] === 1 ? '' : 's');
            $out[] = '';
            if ($data['abilities'] !== []) {
                $out[] = '| Ability | Spell | Timed by | First | First AC | Interval | Interval AC | Verdict | Source |';
                $out[] = '|---|---|---|---|---|---|---|---|---|';
                foreach ($data['abilities'] as $row) {
                    $first = self::observed($row['first']);
                    if ($first !== '' && ($row['firstFrom'] !== 'pull' || $row['phase'] > 0)) {
                        // a later phase without a stage change to count from: say that it is the time since the pull
                        $first .= " after {$row['firstFrom']}";
                    }
                    $out[] = sprintf(
                        '| %s | %s | %s | %s | %s | %s | %s | %s | %s |',
                        self::cell($row['name']),
                        self::spellCell($row),
                        self::eventName($row['event']),
                        $first,
                        self::range($row['ac']['first']),
                        self::observed($row['cd']) . ($row['merged'] ? ' *' : '') . ($row['skipped'] > 0 ? " +{$row['skipped']} skipped" : ''),
                        self::range($row['ac']['cd']),
                        $row['verdict'],
                        $row['source'] === null ? '' : "`{$row['source']}`"
                    );
                }
                if (array_filter(array_column($data['abilities'], 'merged'))) {
                    $out[] = '';
                    $out[] = '\* every creature cast it once; the interval is the gap between the casts of different creatures.';
                }
            } elseif (!$hasJournal) {
                $out[] = 'No journal data for this boss; all spells are listed below.';
            }
            if ($data['other'] !== []) {
                $out[] = '';
                $out[] = $data['abilities'] === [] ? '### Spells' : '### Other creature spells in these pulls';
                $out[] = '';
                $out[] = 'Not in the journal. Guardians of players (totems, treants, ghouls) show up here too.';
                $out[] = '';
                $out[] = '| Spell | Name | Cast by | Timed by | Casts | First | Interval |';
                $out[] = '|--:|---|---|---|--:|---|---|';
                foreach ($data['other'] as $row) {
                    $npcs = [];
                    foreach ($row['npcs'] as $id => $name) {
                        $npcs[] = self::cell($name) . " ($id)";
                    }
                    $out[] = sprintf(
                        '| %d | %s | %s | %s | %d | %s | %s |',
                        $row['spellId'],
                        self::cell($row['name']),
                        implode(', ', $npcs),
                        self::eventName($row['event']),
                        $row['casts'],
                        self::observed($row['first']),
                        self::observed($row['cd']) . ($row['merged'] ? ' *' : '')
                    );
                }
            }
        }
        $out[] = '';

        return implode("\n", $out);
    }

    /** @param array<string,mixed> $row */
    private static function spellCell(array $row): string
    {
        $own = $row['spellId'] === null ? '' : (string) $row['spellId'];
        $seen = array_values(array_diff($row['seenAs'], [$row['spellId']]));
        if ($seen === []) {
            return $own;
        }

        return trim($own . ' (seen as ' . implode(', ', $seen) . ')');
    }

    /** @param array{min:float,median:float,max:float,n:int}|null $stats */
    private static function observed(?array $stats): string
    {
        if ($stats === null) {
            return '';
        }
        if ($stats['max'] - $stats['min'] < 0.05) {
            return sprintf('%s (%d)', self::num($stats['median']), $stats['n']);
        }

        return sprintf('%s / %s / %s (%d)', self::num($stats['min']), self::num($stats['median']), self::num($stats['max']), $stats['n']);
    }

    /** @param array{min:float,max:float,conditional?:bool}|null $range */
    private static function range(?array $range): string
    {
        if ($range === null) {
            return '';
        }
        $text = $range['min'] === $range['max'] ? self::num($range['min']) : self::num($range['min']) . '-' . self::num($range['max']);

        return $text . (empty($range['conditional']) ? '' : ' (varies)');
    }

    private static function eventName(?string $event): string
    {
        return match ($event) {
            'SPELL_CAST_START' => 'cast start',
            'SPELL_CAST_SUCCESS' => 'cast success',
            'SPELL_SUMMON' => 'summon',
            'SPELL_AURA_APPLIED' => 'aura applied',
            default => '',
        };
    }

    private static function num(float|int $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 1, '.', ''), '0'), '.');
    }

    private static function clock(float $seconds): string
    {
        $seconds = (int) round(max(0, $seconds));

        return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    private static function cell(string $text): string
    {
        return str_replace('|', '\\|', $text);
    }
}
