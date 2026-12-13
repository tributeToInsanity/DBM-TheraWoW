<?php

declare(strict_types=1);

namespace AcExtract\Transcriptor;

/**
 * Cuts Transcriptor logs into encounters and collects what the creatures cast.
 *
 * An encounter runs from a "[DBM_Pull] <mod>#<delay>#..." line to the matching
 * "[DBM_Kill]" or "[DBM_Wipe]" line; Transcriptor writes those from DBM's
 * callbacks. Times are seconds after the pull (line time minus DBM's delay).
 * DBM notices a pull a moment after it happened, so the combat log lines of
 * the last seconds before the pull line are kept and those that fall into
 * the fight (or up to LEAD_IN before it, for what the boss does on engage)
 * are counted as well.
 *
 * Combat log lines of this Transcriptor version (3.3.5a) are
 *
 *     [CLEU] EVENT#sourceGUID#sourceName#destGUID#destName#spellId#spellName#...
 *
 * with the source flags inserted after EVENT when the "log flags" option is
 * on. Only casts, summons and aura applications by creatures are kept.
 */
final class EncounterParser
{
    public const EVENTS = ['SPELL_CAST_START', 'SPELL_CAST_SUCCESS', 'SPELL_SUMMON', 'SPELL_AURA_APPLIED'];

    /** Seconds before the pull that still belong to it: engage auras land just before DBM's pull line. */
    private const LEAD_IN = 0.5;

    /** Seconds of combat log kept while no encounter runs; longer than any pull delay DBM reports. */
    private const KEEP = 10.0;

    /** @var list<array<string,mixed>> */
    private array $encounters = [];

    /** @var array<string,mixed>|null */
    private ?array $current = null;

    private ?string $log = null;

    /** @var list<array{float,string}> combat log lines seen while no encounter runs: [time, text] */
    private array $recent = [];

    private float $lastTime = 0.0;

    public function line(string $log, string $line): void
    {
        if ($log !== $this->log) {
            $this->close('open');
            $this->log = $log;
            $this->recent = [];
        }
        if (!preg_match('/^<(-?\d+(?:\.\d+)?) [\d:]+> \[([^\]]+)\] (.*)$/s', $line, $m)) {
            return;
        }
        $time = (float) $m[1];
        $this->lastTime = $time;
        $type = $m[2];
        if ($type === 'CLEU') {
            if ($this->current !== null) {
                $this->combatLog($time, $m[3]);
            } else {
                $this->recent[] = [$time, $m[3]];
                while ($this->recent[0][0] < $time - self::KEEP) {
                    array_shift($this->recent);
                }
            }

            return;
        }
        $fields = explode('#', $m[3]);
        if ($type === 'DBM_Pull') {
            $this->close('open');
            $this->current = [
                'mod' => $fields[0],
                'start' => $time - (float) ($fields[1] ?? 0),
                'end' => null,
                'result' => 'open',
                'stages' => [],
                'spells' => [],
            ] + self::describeLog($log);
            foreach ($this->recent as [$earlier, $text]) {
                if ($earlier >= $this->current['start'] - self::LEAD_IN) {
                    $this->combatLog($earlier, $text);
                }
            }
            $this->recent = [];
        } elseif (($type === 'DBM_Kill' || $type === 'DBM_Wipe') && $this->current !== null && $fields[0] === $this->current['mod']) {
            $this->close($type === 'DBM_Kill' ? 'kill' : 'wipe');
        } elseif ($type === 'DBM_SetStage' && $this->current !== null && $fields[0] === $this->current['mod']) {
            $this->current['stages'][] = ['stage' => $fields[1] ?? '?', 'time' => round($time - $this->current['start'], 2)];
        }
    }

    /**
     * @return list<array<string,mixed>> encounters in log order, each with
     *   mod, date, clock, difficulty, start, duration, result, stages and
     *   spells[spellId] = { name, npcs: {npcId: name}, events: {EVENT: {sourceGUID: [seconds after pull, ...]}} }
     */
    public function encounters(): array
    {
        $this->close('open');

        return $this->encounters;
    }

    private function close(string $result): void
    {
        if ($this->current === null) {
            return;
        }
        $this->current['result'] = $result;
        $this->current['duration'] = round($this->lastTime - $this->current['start'], 2);
        unset($this->current['end']);
        $this->encounters[] = $this->current;
        $this->current = null;
    }

    private function combatLog(float $time, string $text): void
    {
        $event = strstr($text, '#', true);
        if ($event === false || !in_array($event, self::EVENTS, true)) {
            return;
        }
        $f = explode('#', $text);
        // With "log flags" on, the source flags (a decimal number) sit between the event and the source GUID.
        $at = isset($f[1]) && str_starts_with($f[1], '0x') ? 1 : 2;
        $guid = $f[$at] ?? '';
        $spellId = $f[$at + 4] ?? '';
        if (!self::isCreature($guid) || !ctype_digit($spellId)) {
            return;
        }
        $npcId = (int) hexdec(substr($guid, 7, 5));
        $spell = &$this->current['spells'][(int) $spellId];
        $spell ??= ['name' => $f[$at + 5] ?? '', 'npcs' => [], 'events' => []];
        $spell['npcs'][$npcId] = $f[$at + 1] ?? '';
        $spell['events'][$event][$guid][] = max(0.0, round($time - $this->current['start'], 2));
        unset($spell);
    }

    /** Creature and vehicle GUIDs of the 3.3.5a client: 0xF13... and 0xF15... */
    private static function isCreature(string $guid): bool
    {
        return strlen($guid) >= 12 && str_starts_with($guid, '0x') && ($guid[4] === '3' || $guid[4] === '5');
    }

    /**
     * Date, clock time and difficulty from the log name. The name also holds
     * the character and realm name; those are not passed on.
     *
     * @return array{date:string,clock:string,difficulty:string}
     */
    public static function describeLog(string $name): array
    {
        $date = $clock = '?';
        if (preg_match('/^\[(\d{4}-\d\d-\d\d)\]@\[(\d\d:\d\d:\d\d)\]/', $name, $m)) {
            [$date, $clock] = [$m[1], $m[2]];
        }
        $difficulty = '?';
        if (preg_match('/Difficulty:\d+ \((\d+) (Normal|Heroic)\)/', $name, $m)) {
            $difficulty = $m[1] . ($m[2] === 'Heroic' ? 'H' : 'N');
        }

        return ['date' => $date, 'clock' => $clock, 'difficulty' => $difficulty];
    }
}
