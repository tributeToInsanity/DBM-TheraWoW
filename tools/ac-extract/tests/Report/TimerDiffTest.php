<?php

declare(strict_types=1);

namespace AcExtract\Tests\Report;

use AcExtract\Data\CreatureDb;
use AcExtract\Data\SpellDb;
use AcExtract\Dbm\ModuleParser;
use AcExtract\Extract\BossExtractor;
use AcExtract\Report\TimerDiff;
use AcExtract\Tests\Support\DbcBuilder;
use AcExtract\Tests\Support\Workspace;
use PHPUnit\Framework\TestCase;

/** Festergut script excerpt against the module fixture. */
final class TimerDiffTest extends TestCase
{
    private static Workspace $workspace;

    /** @var array<string,mixed> */
    private static array $raid;

    /** @var array<string,mixed> */
    private static array $extract;

    private static TimerDiff $diff;

    private static ModuleParser $module;

    public static function setUpBeforeClass(): void
    {
        self::$workspace = new Workspace();
        DbcBuilder::writeSpellFixtures(self::$workspace->mkdir('dbc'));
        $scripts = self::$workspace->mkdir('ac/src/scripts');
        copy(__DIR__ . '/../fixtures/ac/boss_festergut.cpp', "$scripts/boss_festergut.cpp");
        // SPELL_BERSERK2 lives in the instance header upstream.
        file_put_contents("$scripts/instance.h", "enum SharedSpells\n{\n    SPELL_BERSERK2 = 47008,\n};\n");

        $boss = ['key' => 'festergut', 'journal' => 'Festergut', 'name' => 'Festergut', 'npcId' => 36626, 'order' => 5, 'files' => ['boss_festergut.cpp'], 'main' => ['boss_festergutAI'], 'dbm' => 'Festergut.lua'];
        self::$raid = ['key' => 'mini', 'name' => 'Mini Raid', 'luaKey' => 'MiniRaid', 'scriptDir' => 'src/scripts', 'sharedHeaders' => ['instance.h'], 'dbmDir' => 'DBM-Icecrown', 'bosses' => [$boss]];

        $spells = SpellDb::load(self::$workspace->path('dbc'));
        self::$extract = (new BossExtractor(self::$workspace->path('ac'), $spells, new CreatureDb()))->extract(self::$raid, $boss);
        self::$diff = new TimerDiff($spells);
        self::$module = ModuleParser::fromFile(__DIR__ . '/../fixtures/dbm/Festergut.lua', 'DBM-Icecrown/ThePlagueworks/Festergut.lua');
    }

    public static function tearDownAfterClass(): void
    {
        self::$workspace->remove();
    }

    /** @return array<string,array<string,mixed>> rows by "event/timer" */
    private function rows(): array
    {
        $rows = [];
        foreach (self::$diff->compare(self::$extract, self::$module)['rows'] as $row) {
            $rows[$row['event']['event'] . '/' . ($row['timer']['var'] ?? '-')] = $row;
        }

        return $rows;
    }

    public function testMatchByTriggeredSpellWithExactRanges(): void
    {
        // AC casts Gas Spore 69278; the module keys its timer on another id of the same name.
        $row = $this->rows()['EVENT_GAS_SPORE/timerGasSporeCD'];

        self::assertSame('MISMATCH', $row['verdict'], 'repeat matches, but the pull timer is a single value for a 20-25 s range');
        self::assertContains('matched by name', $row['notes']);
        self::assertContains('first: AC 20–25 vs DBM 20', $row['notes']);
        $byWhat = array_column($row['checks'], 'ok', 'what');
        self::assertTrue($byWhat['repeat']);
        self::assertFalse($byWhat['first']);
    }

    public function testPullTimerMayIncludeTheCastTime(): void
    {
        // Inhale Blight is scheduled at 25-30 s and has a 3.5 s cast; the module times the aura.
        $row = $this->rows()['EVENT_INHALE_BLIGHT/timerInhaledBlight'];

        self::assertContains('matched by triggered', $row['notes']);
        self::assertContains('first: DBM value includes the 3.5 s cast time', $row['notes']);
        // Repeat: AC 34 fixed, DBM 33.5-35. The upper end is off by a second.
        self::assertSame('MISMATCH', $row['verdict']);
        self::assertContains('repeat: AC 34 vs DBM 33.5–35', $row['notes']);
    }

    public function testWrongRepeatIsAMismatch(): void
    {
        $row = $this->rows()['EVENT_GASTRIC_BLOAT/timerGastricBloatCD'];

        self::assertSame('MISMATCH', $row['verdict']);
        self::assertContains('repeat: AC 15–17.5 vs DBM 20', $row['notes']);
        // 12.5 on pull is the lower end of 12.5-15 and this is a CD timer.
        self::assertContains('first: DBM shows the minimum of the AC range', $row['notes']);
    }

    public function testBerserk(): void
    {
        $row = $this->rows()['EVENT_BERSERK/berserkTimer'];

        self::assertSame('match', $row['verdict']);
        self::assertContains('matched by berserk', $row['notes']);
    }

    public function testAbilityWithoutIntervalTimerIsMissing(): void
    {
        $rows = $this->rows();

        self::assertSame('DBM missing', $rows['EVENT_VILE_GAS/-']['verdict']);
        self::assertContains('DBM warns only: warnVileGas', $rows['EVENT_VILE_GAS/-']['notes']);
        self::assertContains('DBM duration timer: timerVileGas', $rows['EVENT_VILE_GAS/-']['notes']);
        self::assertSame('DBM missing', $rows['EVENT_FESTERGUT_GOO/-']['verdict']);
    }

    public function testDbmOnlyAndDurationTimers(): void
    {
        $result = self::$diff->compare(self::$extract, self::$module);

        self::assertSame(['timerUnrelatedCD'], array_column($result['dbmOnly'], 'var'));
        $durations = array_column($result['durations'], null, 'var');
        self::assertTrue($durations['timerVileGas']['dbc']['ok']);
        self::assertEquals(6.0, $durations['timerVileGas']['dbc']['value']);
        self::assertNull($durations['timerPungentCast']['dbc'], 'no fixed value to check');
        self::assertSame(['match' => 1, 'MISMATCH' => 3, 'DBM missing' => 2, 'tracked' => 0, 'no timer' => 0, 'DBM only' => 1, 'n/a' => 0], $result['counts']);
        self::assertSame([], $result['stale']);
    }

    public function testTriageReplacesTheMissingVerdict(): void
    {
        $result = self::$diff->compare(self::$extract, self::$module, [
            'EVENT_VILE_GAS' => ['tracked', 'Announced on cast.'],
            'boss_festergutAI::*' => ['none', 'Filler.'],
        ]);
        $rows = [];
        foreach ($result['rows'] as $row) {
            $rows[$row['event']['event'] . '/' . ($row['timer']['var'] ?? '-')] = $row;
        }

        // The event key beats the class wildcard; the reason leads the notes.
        self::assertSame('tracked', $rows['EVENT_VILE_GAS/-']['verdict']);
        self::assertSame('Announced on cast.', $rows['EVENT_VILE_GAS/-']['notes'][0]);
        self::assertContains('DBM warns only: warnVileGas', $rows['EVENT_VILE_GAS/-']['notes']);
        self::assertSame('no timer', $rows['EVENT_FESTERGUT_GOO/-']['verdict']);
        // Rows that have a timer keep their verdict.
        self::assertSame('MISMATCH', $rows['EVENT_GASTRIC_BLOAT/timerGastricBloatCD']['verdict']);
        self::assertNotContains('Filler.', $rows['EVENT_GASTRIC_BLOAT/timerGastricBloatCD']['notes']);
        self::assertSame(['match' => 1, 'MISMATCH' => 3, 'DBM missing' => 0, 'tracked' => 1, 'no timer' => 1, 'DBM only' => 1, 'n/a' => 0], $result['counts']);
        self::assertSame([], $result['stale']);
    }

    public function testTriageNoteKeepsTheVerdict(): void
    {
        $result = self::$diff->compare(self::$extract, self::$module, ['boss_festergutAI::EVENT_GASTRIC_BLOAT' => ['note', 'Not a real mismatch.']]);
        $row = array_values(array_filter($result['rows'], static fn (array $r): bool => $r['event']['event'] === 'EVENT_GASTRIC_BLOAT'))[0];

        self::assertSame('MISMATCH', $row['verdict']);
        self::assertContains('Not a real mismatch.', $row['notes']);
        self::assertSame(3, $result['counts']['MISMATCH']);
    }

    public function testCatchAllTriageKey(): void
    {
        $result = self::$diff->compare(self::$extract, self::$module, ['*' => ['none', 'Rotation.'], 'EVENT_VILE_GAS' => ['tracked', 'Announced.']]);

        self::assertSame(0, $result['counts']['DBM missing']);
        self::assertSame(1, $result['counts']['tracked']);
        self::assertSame(1, $result['counts']['no timer']);
    }

    public function testStaleTriageEntriesAreReported(): void
    {
        $result = self::$diff->compare(
            self::$extract,
            self::$module,
            [
                'EVENT_NO_LONGER_THERE' => ['none', 'Gone.'],
                // DBM has a timer for it, so there is nothing left to classify.
                'EVENT_GASTRIC_BLOAT' => ['tracked', 'Outdated.'],
            ],
            ['CalcCastTime()' => 'Looked at.']
        );

        self::assertSame(['EVENT_NO_LONGER_THERE', 'EVENT_GASTRIC_BLOAT', 'unparsed: CalcCastTime()'], $result['stale']);

        $boss = self::$raid['bosses'][0] + ['triage' => ['EVENT_NO_LONGER_THERE' => ['none', 'Gone.']]];
        $report = self::$diff->render(['bosses' => [$boss]] + self::$raid, ['festergut' => self::$extract], ['festergut' => self::$module]);
        self::assertStringContainsString("### Stale triage entries", $report);
        self::assertStringContainsString("- `EVENT_NO_LONGER_THERE`\n", $report);
    }

    public function testUnknownTriageKindIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        self::$diff->compare(self::$extract, self::$module, ['EVENT_VILE_GAS' => ['ignore', 'Typo.']]);
    }

    public function testUnparsedEntriesCanCarryTheResultOfAManualLook(): void
    {
        $extract = self::$extract;
        $extract['unparsed'] = [
            ['file' => 'boss_festergut.cpp', 'line' => 10, 'kind' => 'schedule', 'reason' => 'runtime value: WalkTimeTo(a, b)', 'raw' => 'events.ScheduleEvent(EVENT_X, WalkTimeTo(a, b))'],
            ['file' => 'boss_festergut.cpp', 'line' => 20, 'kind' => 'schedule', 'reason' => 'runtime value: timer', 'raw' => 'events.ScheduleEvent(EVENT_Y, timer)'],
        ];
        $notes = ['WalkTimeTo(' => 'Outro movement.'];

        $result = self::$diff->compare($extract, self::$module, [], $notes);
        self::assertSame(['Outro movement.', null], array_column($result['unparsed'], 'note'));
        self::assertSame([], $result['stale']);

        $boss = self::$raid['bosses'][0] + ['unparsed' => $notes];
        $report = self::$diff->render(['bosses' => [$boss]] + self::$raid, ['festergut' => $extract], ['festergut' => self::$module]);
        self::assertStringContainsString("WalkTimeTo(a, b))`\n  - Looked at: Outro movement.\n", $report);
        // Only the entry nobody looked at counts as open.
        self::assertStringContainsString('| 5 | Festergut | 1 | 3 | 2 | 0 | 0 | 1 | 0 | 1 |', $report);
    }

    public function testMissingModule(): void
    {
        $result = self::$diff->compare(self::$extract, null);

        self::assertSame(0, $result['counts']['match']);
        self::assertSame(6, $result['counts']['DBM missing']);
    }

    public function testRenderedReport(): void
    {
        $report = self::$diff->render(self::$raid, ['festergut' => self::$extract], ['festergut' => self::$module]);

        self::assertStringContainsString('# Timer diff: Mini Raid (AzerothCore vs DBM)', $report);
        self::assertStringContainsString('| 5 | Festergut | 1 | 3 | 2 | 0 | 0 | 1 | 0 | 0 |', $report);
        self::assertStringContainsString('## 5. Festergut (npc 36626)', $report);
        self::assertStringContainsString('| `EVENT_GASTRIC_BLOAT` | Gastric Bloat (72219) | 12.5–15 (L127) | 15–17.5 (L240) |', $report);
        self::assertStringContainsString('15–20 [10H/25H] (L129)', $report);
        self::assertStringContainsString('### DBM only', $report);
        self::assertStringContainsString('`timerUnrelatedCD` (L28)', $report);
        self::assertStringNotContainsString('### Unparsed', $report);
    }

    public function testNumberFormatting(): void
    {
        self::assertSame('33.5', TimerDiff::num(33.5));
        self::assertSame('3.05', TimerDiff::num(3.05));
        self::assertSame('600', TimerDiff::num(600.0));
        self::assertSame('10–15', TimerDiff::range(10000, 15000));
        self::assertSame('5', TimerDiff::range(5000, 5000));
    }
}
