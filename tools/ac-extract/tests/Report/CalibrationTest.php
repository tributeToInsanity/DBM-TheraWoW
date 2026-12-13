<?php

declare(strict_types=1);

namespace AcExtract\Tests\Report;

use AcExtract\Report\Calibration;
use PHPUnit\Framework\TestCase;

final class CalibrationTest extends TestCase
{
    private const BOSS = '0xF130008F12000001';

    /** @return array<string,mixed> */
    private static function journal(): array
    {
        return [
            'key' => 'Festergut',
            'phases' => [
                ['name' => 'Phase 1', 'abilities' => [
                    ['spellId' => 69278, 'spellIds' => [69278, 71221], 'name' => 'Gas Spore', 'timer' => [
                        'first' => ['min' => 20, 'max' => 25], 'cd' => ['min' => 40, 'max' => 45], 'source' => 'boss_festergut.cpp:221',
                    ]],
                    ['spellId' => 69165, 'name' => 'Inhale Blight', 'timer' => [
                        'first' => ['min' => 25, 'max' => 30],
                        'cd' => ['min' => 30, 'max' => 34, 'byDifficulty' => ['10N' => ['min' => 30, 'max' => 30], '25N' => ['min' => 34, 'max' => 34]]],
                        'source' => 'boss_festergut.cpp:215',
                    ]],
                    ['spellId' => 72219, 'name' => 'Gastric Bloat', 'timer' => ['cd' => ['min' => 15, 'max' => 17.5]]],
                    ['name' => 'Positioning'],
                    ['name' => 'Add Wave', 'timer' => ['cd' => ['min' => 60, 'max' => 60]]],
                    ['spellId' => 72296, 'name' => 'Malleable Goo', 'heroicOnly' => true],
                    ['spellId' => 72297, 'name' => 'Big Room Spell', 'size' => 10],
                    ['spellId' => 99999, 'name' => 'Never Cast', 'timer' => ['first' => ['min' => 5, 'max' => 5]]],
                ]],
                ['name' => 'Phase 2', 'abilities' => [
                    ['spellId' => 69278, 'name' => 'Gas Spore'],
                    ['spellId' => 70000, 'name' => 'Late Spell', 'timer' => ['first' => ['min' => 10, 'max' => 10], 'cd' => ['min' => 5, 'max' => 20, 'conditional' => true]]],
                ]],
            ],
        ];
    }

    /**
     * @param array<int,array{string,array<string,array<string,list<float>>>}> $spells id => [name, events]
     * @param list<array{stage:string,time:float}> $stages
     * @return array<string,mixed>
     */
    private static function pull(string $difficulty, array $spells, array $stages = [], string $result = 'kill'): array
    {
        $out = [];
        foreach ($spells as $id => [$name, $events]) {
            $out[$id] = ['name' => $name, 'npcs' => [36626 => 'Festergut'], 'events' => $events];
        }

        return [
            'mod' => 'Festergut', 'date' => '2026-12-13', 'clock' => '20:00:00', 'difficulty' => $difficulty,
            'start' => 0.0, 'duration' => 185.4, 'result' => $result, 'stages' => $stages, 'spells' => $out,
        ];
    }

    /**
     * @param array<string,mixed> $analysis
     * @return array<string,mixed>
     */
    private static function row(array $analysis, string $difficulty, string $key): array
    {
        foreach ($analysis['difficulties'][$difficulty]['abilities'] as $row) {
            if ($row['key'] === $key) {
                return $row;
            }
        }
        self::fail("no row $key");
    }

    public function testMeasuresFirstCastAndIntervals(): void
    {
        $analysis = Calibration::analyse([
            self::pull('25N', [
                // start and success of the same cast: the start is used; the difficulty variant counts too
                69278 => ['Gas Spore', ['SPELL_CAST_START' => [self::BOSS => [21.0, 62.5]], 'SPELL_CAST_SUCCESS' => [self::BOSS => [22.0, 63.5]]]],
                71221 => ['Gas Spore', ['SPELL_CAST_START' => [self::BOSS => [105.0]]]],
                69165 => ['Inhale Blight', ['SPELL_CAST_START' => [self::BOSS => [27.0, 61.0, 95.2]]]],
                // one cast hits three players: one sample
                72219 => ['Gastric Bloat', ['SPELL_AURA_APPLIED' => [self::BOSS => [13.0, 13.1, 14.9, 29.0, 29.3]]]],
                // the gap from 90 to 112 contains the stage change and is not an interval
                70000 => ['Late Spell', ['SPELL_CAST_SUCCESS' => [self::BOSS => [90.0, 112.0, 130.0]]]],
                555 => ['Add Bolt', ['SPELL_CAST_START' => ['0xF130001111000001' => [50.0], '0xF130001111000002' => [58.0]]]],
            ], [['stage' => '2', 'time' => 100.0]]),
            self::pull('25N', [
                69278 => ['Gas Spore', ['SPELL_CAST_START' => [self::BOSS => [24.0]]]],
                69165 => ['Inhale Blight', ['SPELL_CAST_START' => [self::BOSS => [29.0]]]],
            ], [], 'wipe'),
            self::pull('10N', [
                69165 => ['Inhale Blight', ['SPELL_CAST_START' => [self::BOSS => [12.0, 42.0]]]],
            ]),
        ], self::journal());

        self::assertSame(['10N', '25N'], array_keys($analysis['difficulties']), 'difficulties in a fixed order');
        self::assertSame(2, $analysis['difficulties']['25N']['pulls']);

        $spore = self::row($analysis, '25N', '69278');
        self::assertSame('SPELL_CAST_START', $spore['event']);
        self::assertSame([69278, 71221], $spore['seenAs']);
        self::assertSame(['min' => 21.0, 'median' => 22.5, 'max' => 24.0, 'n' => 2], $spore['first']);
        self::assertSame('pull', $spore['firstFrom']);
        self::assertSame(['min' => 41.5, 'median' => 41.5, 'max' => 41.5, 'n' => 1], $spore['cd'], 'the gap from 62.5 to 105 spans the stage change');
        self::assertSame(4, $spore['casts']);
        self::assertSame('ok', $spore['verdict']);
        self::assertSame(0, $spore['phase'], 'an ability listed in two phases is measured for the first');
        self::assertSame(
            ['69278', '69165', '72219', 'name:Add Wave', '99999', '70000'],
            array_column($analysis['difficulties']['25N']['abilities'], 'key'),
            'no notes, nothing that is heroic only or for the other raid size'
        );
        self::assertContains('72297', array_column($analysis['difficulties']['10N']['abilities'], 'key'));

        $inhale = self::row($analysis, '25N', '69165');
        self::assertSame(['min' => 34.0, 'max' => 34.0], $inhale['ac']['cd'], 'the script value of this difficulty');
        self::assertSame('ok', $inhale['verdict']);

        $bloat = self::row($analysis, '25N', '72219');
        self::assertSame('SPELL_AURA_APPLIED', $bloat['event']);
        self::assertSame(2, $bloat['casts']);
        self::assertSame(['min' => 16.0, 'median' => 16.0, 'max' => 16.0, 'n' => 1], $bloat['cd']);

        $late = self::row($analysis, '25N', '70000');
        self::assertSame('pull', $late['firstFrom'], 'its first cast came before any stage change');
        self::assertSame(['min' => 18.0, 'median' => 18.0, 'max' => 18.0, 'n' => 1], $late['cd']);
        self::assertSame('', $late['verdict'], 'no stage to count from and a conditional interval: nothing to judge');

        self::assertSame('not seen', self::row($analysis, '25N', '99999')['verdict']);
        self::assertSame('not seen', self::row($analysis, '25N', 'name:Add Wave')['verdict']);

        $other = $analysis['difficulties']['25N']['other'];
        self::assertSame([555], array_column($other, 'spellId'));
        self::assertTrue($other[0]['merged'], 'two adds, one cast each');
        self::assertSame(8.0, $other[0]['cd']['median']);

        $inhale10 = self::row($analysis, '10N', '69165');
        self::assertSame(['min' => 30.0, 'max' => 30.0], $inhale10['ac']['cd']);
        self::assertSame('DIFFERS (first)', $inhale10['verdict'], '12 s instead of 25-30 s; the 30 s interval fits');
    }

    public function testFlagsIntervalsOutsideTheScriptRange(): void
    {
        $short = Calibration::analyse([self::pull('25N', [69278 => ['Gas Spore', ['SPELL_CAST_START' => [self::BOSS => [22.0, 52.0]]]]])], self::journal());
        self::assertSame('DIFFERS (interval)', self::row($short, '25N', '69278')['verdict']);

        // one skipped cast stretches the maximum but not the median
        $skipped = Calibration::analyse([self::pull('25N', [69278 => ['Gas Spore', ['SPELL_CAST_START' => [self::BOSS => [22.0, 64.0, 106.0, 190.0]]]]])], self::journal());
        self::assertSame('ok', self::row($skipped, '25N', '69278')['verdict']);

        $long = Calibration::analyse([self::pull('25N', [69278 => ['Gas Spore', ['SPELL_CAST_START' => [self::BOSS => [22.0, 72.0]]]]])], self::journal());
        self::assertSame('DIFFERS (interval)', self::row($long, '25N', '69278')['verdict']);

        $late = Calibration::analyse([self::pull('25N', [70000 => ['Late Spell', ['SPELL_CAST_START' => [self::BOSS => [130.0]]]]], [['stage' => '2', 'time' => 100.0]])], self::journal());
        self::assertSame('check first', self::row($late, '25N', '70000')['verdict']);
        self::assertSame('stage 2', self::row($late, '25N', '70000')['firstFrom']);

        $onTime = Calibration::analyse([self::pull('25N', [70000 => ['Late Spell', ['SPELL_CAST_START' => [self::BOSS => [111.5]]]]], [['stage' => '2', 'time' => 100.0]])], self::journal());
        self::assertSame(11.5, self::row($onTime, '25N', '70000')['first']['median'], 'counted from the stage change');
        self::assertSame('ok', self::row($onTime, '25N', '70000')['verdict'], 'within the stage tolerance');
    }

    public function testALateFirstCastIsNormalAnEarlyOneIsNot(): void
    {
        // Script: first Gas Spore after 20-25 s. The boss finishes another cast first.
        $late = Calibration::analyse([self::pull('10N', [69278 => ['Gas Spore', ['SPELL_CAST_SUCCESS' => [self::BOSS => [26.4]]]]])], self::journal());
        self::assertSame('ok', self::row($late, '10N', '69278')['verdict']);

        $tooLate = Calibration::analyse([self::pull('10N', [69278 => ['Gas Spore', ['SPELL_CAST_SUCCESS' => [self::BOSS => [26.6]]]]])], self::journal());
        self::assertSame('DIFFERS (first)', self::row($tooLate, '10N', '69278')['verdict']);

        $early = Calibration::analyse([self::pull('10N', [69278 => ['Gas Spore', ['SPELL_CAST_SUCCESS' => [self::BOSS => [19.4]]]]])], self::journal());
        self::assertSame('DIFFERS (first)', self::row($early, '10N', '69278')['verdict']);
    }

    public function testASkippedCastIsNotALongInterval(): void
    {
        // Script: Gastric Bloat every 15-17.5 s. One cast did not happen (gap of 32 s).
        $analysis = Calibration::analyse([self::pull('10N', [
            72219 => ['Gastric Bloat', ['SPELL_CAST_SUCCESS' => [self::BOSS => [13.0, 29.0, 61.0, 77.5]]]],
        ])], self::journal());
        $row = self::row($analysis, '10N', '72219');

        self::assertSame(1, $row['skipped']);
        self::assertEquals(['min' => 16.0, 'median' => 16.25, 'max' => 16.5, 'n' => 2], $row['cd']);
        self::assertSame('ok', $row['verdict']);
        self::assertArrayNotHasKey('gaps', $row);
        self::assertStringContainsString('| 16 / 16.3 / 16.5 (2) +1 skipped | 15-17.5 | ok |', Calibration::render(['name' => 'Festergut'], $analysis, true));

        // The measured values that go into the journal leave the skipped gap out as well.
        self::assertEquals(16.5, Calibration::export('festergut', $analysis)['difficulties']['10N']['abilities']['72219']['cd']['max']);
    }

    public function testGapsThatAreNoMultipleOrHaveNoOrdinaryGapNextToThemStillDiffer(): void
    {
        // 24 s is neither 15-17.5 s nor twice that.
        $odd = Calibration::analyse([self::pull('10N', [
            72219 => ['Gastric Bloat', ['SPELL_CAST_SUCCESS' => [self::BOSS => [13.0, 37.0, 61.0]]]],
        ])], self::journal());
        self::assertSame(0, self::row($odd, '10N', '72219')['skipped']);
        self::assertSame('DIFFERS (interval)', self::row($odd, '10N', '72219')['verdict']);

        // Always twice the script interval: that is a different timer, not a skipped cast.
        $double = Calibration::analyse([self::pull('10N', [
            72219 => ['Gastric Bloat', ['SPELL_CAST_SUCCESS' => [self::BOSS => [13.0, 45.0, 77.0]]]],
        ])], self::journal());
        self::assertSame(0, self::row($double, '10N', '72219')['skipped']);
        self::assertSame('DIFFERS (interval)', self::row($double, '10N', '72219')['verdict']);
    }

    public function testFallsBackToTheSpellName(): void
    {
        // the journal names the debuff, the log only shows the cast with another id
        $analysis = Calibration::analyse([self::pull('25N', [
            69279 => ['Gas Spore', ['SPELL_CAST_START' => [self::BOSS => [22.0]]]],
        ])], self::journal());
        $spore = self::row($analysis, '25N', '69278');
        self::assertSame([69279], $spore['seenAs']);
        self::assertSame(22.0, $spore['first']['median']);
        self::assertSame([], $analysis['difficulties']['25N']['other']);
    }

    public function testWithoutJournalEverySpellIsListed(): void
    {
        $analysis = Calibration::analyse([self::pull('25N', [69165 => ['Inhale Blight', ['SPELL_CAST_START' => [self::BOSS => [27.0, 61.0]]]]])], null);
        self::assertSame([], $analysis['difficulties']['25N']['abilities']);
        self::assertSame([69165], array_column($analysis['difficulties']['25N']['other'], 'spellId'));
        self::assertStringContainsString('No journal data for this boss', Calibration::render(['name' => 'Festergut'], $analysis, false));
    }

    public function testExportKeepsOtherDifficulties(): void
    {
        $analysis = Calibration::analyse([
            self::pull('25N', [
                69278 => ['Gas Spore', ['SPELL_CAST_START' => [self::BOSS => [21.0, 62.5]]]],
                555 => ['Add Bolt', ['SPELL_CAST_START' => [self::BOSS => [5.0]]]],
            ]),
        ], self::journal());
        $previous = ['boss' => 'festergut', 'difficulties' => [
            '25H' => ['pulls' => 1, 'dates' => ['2026-12-01'], 'abilities' => []],
            '25N' => ['pulls' => 9, 'dates' => ['2026-12-01'], 'abilities' => ['1' => []]],
        ]];
        $data = Calibration::export('festergut', $analysis, $previous);

        self::assertSame('festergut', $data['boss']);
        self::assertSame(['25N', '25H'], array_keys($data['difficulties']));
        self::assertSame(1, $data['difficulties']['25H']['pulls'], 'not measured this time: kept');
        self::assertSame(1, $data['difficulties']['25N']['pulls'], 'measured again: replaced');
        self::assertSame(['2026-12-13'], $data['difficulties']['25N']['dates']);
        self::assertSame(['69278'], array_map('strval', array_keys($data['difficulties']['25N']['abilities'])), 'journal abilities that were seen');
        self::assertSame([
            'name' => 'Gas Spore', 'event' => 'SPELL_CAST_START', 'seenAs' => [69278], 'phase' => 0,
            'first' => ['min' => 21.0, 'median' => 21.0, 'max' => 21.0, 'n' => 1], 'firstFrom' => 'pull',
            'cd' => ['min' => 41.5, 'median' => 41.5, 'max' => 41.5, 'n' => 1],
        ], $data['difficulties']['25N']['abilities']['69278']);
    }

    public function testRender(): void
    {
        $analysis = Calibration::analyse([
            self::pull('25N', [
                69278 => ['Gas Spore', ['SPELL_CAST_START' => [self::BOSS => [21.0, 62.5]]]],
                71221 => ['Gas Spore', ['SPELL_CAST_START' => [self::BOSS => [105.0]]]],
                70000 => ['Late Spell', ['SPELL_CAST_SUCCESS' => [self::BOSS => [112.0]]]],
                555 => ['Add | Bolt', ['SPELL_CAST_START' => ['0xF130001111000001' => [50.0], '0xF130001111000002' => [58.0]]]],
            ], [['stage' => '2', 'time' => 100.0]]),
            self::pull('25N', [69278 => ['Gas Spore', ['SPELL_CAST_START' => [self::BOSS => [24.0]]]]], [], 'open'),
        ], self::journal());
        $report = Calibration::render(['name' => 'Festergut'], $analysis, true);

        self::assertStringContainsString('# Calibration: Festergut', $report);
        self::assertStringContainsString('Measured from 2 recorded pulls', $report);
        self::assertStringContainsString('| 1 | 2026-12-13 20:00:00 | 25N | kill | 3:05 | 2 at 100 |', $report);
        self::assertStringContainsString('| 2 | 2026-12-13 20:00:00 | 25N | log ended | 3:05 |  |', $report);
        self::assertStringContainsString('## 25N (2 pulls)', $report);
        self::assertStringContainsString(
            '| Gas Spore | 69278 (seen as 71221) | cast start | 21 / 22.5 / 24 (2) | 20-25 | 41.5 (1) | 40-45 | ok | `boss_festergut.cpp:221` |',
            $report
        );
        self::assertStringContainsString('| Late Spell | 70000 | cast success | 12 (1) after stage 2 | 10 |  | 5-20 (varies) | ok |  |', $report);
        $noStage = Calibration::analyse([self::pull('25N', [70000 => ['Late Spell', ['SPELL_CAST_SUCCESS' => [self::BOSS => [112.0]]]]])], self::journal());
        self::assertStringContainsString('| Late Spell | 70000 | cast success | 112 (1) after pull | 10 |', Calibration::render(['name' => 'Festergut'], $noStage, true));
        self::assertStringContainsString('| Never Cast | 99999 |  |  | 5 |  |  | not seen |  |', $report);
        self::assertStringContainsString('| Add Wave |  |  |  |  |  | 60 | not seen |  |', $report);
        self::assertStringNotContainsString('Positioning', $report);
        self::assertStringContainsString('| 555 | Add \\| Bolt | Festergut (36626) | cast start | 2 | 50 (1) | 8 (1) * |', $report);
    }

    public function testStats(): void
    {
        self::assertNull(Calibration::stats([]));
        self::assertSame(['min' => 1.0, 'median' => 2.5, 'max' => 9.0, 'n' => 4], Calibration::stats([9.0, 1.0, 2.0, 3.0]));
        self::assertSame(['min' => 1.0, 'median' => 2.0, 'max' => 3.0, 'n' => 3], Calibration::stats([3.0, 1.0, 2.0]));
    }
}
