<?php

declare(strict_types=1);

namespace AcExtract\Tests\Extract;

use AcExtract\Cpp\Source;
use AcExtract\Extract\ScriptParser;
use PHPUnit\Framework\TestCase;

/**
 * Runs the parser over excerpts of real AzerothCore ICC scripts. Line numbers
 * are those of the upstream files because the fixtures are cut from the top.
 */
final class ScriptParserTest extends TestCase
{
    private static function parse(string $file): ScriptParser
    {
        return new ScriptParser(Source::fromFile(__DIR__ . '/../fixtures/ac/' . $file, $file));
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @return array<string,mixed>
     */
    private static function atLine(array $rows, int $line, ?string $event = null): array
    {
        foreach ($rows as $row) {
            if ($row['line'] === $line && ($event === null || ($row['event'] ?? null) === $event)) {
                return $row;
            }
        }
        self::fail("Nothing found at line $line");
    }

    public function testMarrowgarInitialSchedule(): void
    {
        $parser = self::parse('boss_lord_marrowgar.cpp');

        $spike = self::atLine($parser->schedules, 128);
        self::assertSame('schedule', $spike['kind']);
        self::assertSame('EVENT_SPELL_BONE_SPIKE_GRAVEYARD', $spike['event']);
        self::assertSame([10000, 15000], [$spike['min'], $spike['max']]);
        self::assertSame('boss_lord_marrowgar', $spike['class']);
        self::assertSame('Reset', $spike['method']);
        self::assertSame('boss_lord_marrowgar.cpp', $spike['file']);

        $enrage = self::atLine($parser->schedules, 131);
        self::assertSame([600000, 600000], [$enrage['min'], $enrage['max']]);

        self::assertCount(20, $parser->schedules);
        self::assertSame([], $parser->unparsed);
    }

    public function testMarrowgarRepeatIsTiedToItsEventCase(): void
    {
        $parser = self::parse('boss_lord_marrowgar.cpp');

        $repeat = self::atLine($parser->schedules, 201);
        self::assertSame('repeat', $repeat['kind']);
        self::assertSame('EVENT_SPELL_BONE_SPIKE_GRAVEYARD', $repeat['event']);
        self::assertSame([15000, 20000], [$repeat['min'], $repeat['max']]);

        $storm = self::atLine($parser->schedules, 221);
        self::assertSame('EVENT_WARN_BONE_STORM', $storm['event']);
        self::assertSame([90000, 95000], [$storm['min'], $storm['max']]);

        $chained = self::atLine($parser->schedules, 222);
        self::assertSame('EVENT_BEGIN_BONE_STORM', $chained['event']);
        self::assertSame(['EVENT_WARN_BONE_STORM'], $chained['eventCase']);
        self::assertSame(3050, $chained['min']);
    }

    public function testMarrowgarMemberVariableWithRaidMode(): void
    {
        $parser = self::parse('boss_lord_marrowgar.cpp');

        $end = self::atLine($parser->schedules, 230);
        self::assertNull($end['min']);
        self::assertSame(
            ['10N' => 20001, '25N' => 30001, '10H' => 20001, '25H' => 30001],
            array_combine(
                array_map(static fn (array $v): string => $v['difficulty'][0], $end['variants']),
                array_column($end['variants'], 'min')
            )
        );
    }

    public function testMarrowgarDifficultyConditionAndNumericEventIds(): void
    {
        $parser = self::parse('boss_lord_marrowgar.cpp');

        $normalOnly = self::atLine($parser->schedules, 269);
        self::assertSame('reschedule', $normalOnly['kind']);
        self::assertSame(['!IsHeroic()'], $normalOnly['conditions']);
        self::assertSame(['10N', '25N'], $normalOnly['difficulty']);

        $coldflame = self::atLine($parser->schedules, 344);
        self::assertSame('1', $coldflame['event']);
        self::assertSame('npc_coldflameAI', $coldflame['class']);
        self::assertSame(450, $coldflame['min']);

        $tick = self::atLine($parser->schedules, 369);
        self::assertSame(['1'], $tick['eventCase']);
        self::assertSame('1', $tick['event']);
    }

    public function testMarrowgarCastsAndTalks(): void
    {
        $parser = self::parse('boss_lord_marrowgar.cpp');

        $storm = self::atLine($parser->casts, 217);
        self::assertSame('SPELL_BONE_STORM', $storm['spell']);
        self::assertSame('cast', $storm['role']);
        self::assertSame(['EVENT_WARN_BONE_STORM'], $storm['eventCase']);

        $texts = array_column($parser->talks, 'line', 'text');
        self::assertSame(214, $texts['EMOTE_BONE_STORM']);
        self::assertSame(215, $texts['SAY_BONE_STORM']);
        self::assertCount(7, $parser->talks);
    }

    public function testNestedAiClassTakesTheScriptNameOfItsOuterClass(): void
    {
        $parser = self::parse('boss_lord_marrowgar.cpp');

        self::assertSame('npc_coldflame', $parser->classes['npc_coldflameAI']['scriptName']);
        self::assertSame('NullCreatureAI', $parser->classes['npc_coldflameAI']['base']);
        self::assertSame('boss_lord_marrowgar', $parser->classes['boss_lord_marrowgar']['scriptName']);
    }

    public function testFestergutSumsGroupsAndHeroicOnlyEvent(): void
    {
        $parser = self::parse('boss_festergut.cpp');

        $bloat = self::atLine($parser->schedules, 127);
        self::assertSame([12500, 15000], [$bloat['min'], $bloat['max']]);
        self::assertSame('12s + 500ms, 15s', $bloat['time']);

        $vileGas = self::atLine($parser->schedules, 126);
        self::assertSame([30000, 40000], [$vileGas['min'], $vileGas['max']]);
        self::assertSame('1', $vileGas['group'], 'a bare number after the time range is the event group');

        $goo = self::atLine($parser->schedules, 129);
        self::assertSame('EVENT_FESTERGUT_GOO', $goo['event']);
        self::assertSame(['IsHeroic()'], $goo['conditions']);
        self::assertSame(['10H', '25H'], $goo['difficulty']);

        self::assertCount(13, $parser->schedules);
        self::assertSame([], $parser->unparsed);
    }

    public function testFestergutBranchConditionsOnCasts(): void
    {
        $parser = self::parse('boss_festergut.cpp');

        self::assertSame(['_inhaleCounter == 3'], self::atLine($parser->casts, 202)['conditions']);
        self::assertSame(['!(_inhaleCounter == 3)'], self::atLine($parser->casts, 208)['conditions']);
        self::assertSame(
            [['2', '3', '2', '3'], ['3', '8', '3', '8']],
            array_column($parser->raidModes, 'values')
        );
    }

    public function testSindragosaGroupsAndPhaseCheck(): void
    {
        $parser = self::parse('boss_sindragosa.cpp');

        $cleave = self::atLine($parser->schedules, 329);
        self::assertSame(10000, $cleave['min']);
        self::assertSame('EVENT_GROUP_LAND_PHASE', $cleave['group'], 'a constant after a single time is the group, not a maximum');

        $breath = self::atLine($parser->schedules, 331);
        self::assertSame([8000, 12000], [$breath['min'], $breath['max']]);
        self::assertSame('EVENT_GROUP_LAND_PHASE', $breath['group']);

        $grip = self::atLine($parser->schedules, 333);
        self::assertSame(33500, $grip['min']);

        $phaseCheck = self::atLine($parser->schedules, 461);
        self::assertSame('DamageTaken', $phaseCheck['method']);
        self::assertContains('!HealthAbovePct(35)', $phaseCheck['conditions']);

        $landed = self::atLine($parser->schedules, 641);
        self::assertSame(['EVENT_THIRD_PHASE_CHECK'], $landed['eventCase']);
        self::assertSame(['!_isInAirPhase'], $landed['conditions']);
        $poll = self::atLine($parser->schedules, 645);
        self::assertSame(['_isInAirPhase'], $poll['conditions']);
    }

    public function testSindragosaRuntimeDelayIsReportedAsUnparsed(): void
    {
        $parser = self::parse('boss_sindragosa.cpp');

        self::assertCount(1, $parser->unparsed);
        self::assertSame(385, $parser->unparsed[0]['line']);
        self::assertSame('offset', $parser->unparsed[0]['kind']);
        self::assertStringContainsString('GetExactDist', $parser->unparsed[0]['reason']);

        $entry = self::atLine($parser->schedules, 385);
        self::assertNull($entry['min']);
        self::assertArrayHasKey('unresolved', $entry);
    }

    public function testTaskSchedulerAndTernaryEventIds(): void
    {
        $code = <<<'CPP'
            struct npc_testAI : public ScriptedAI
            {
                void JustEngagedWith(Unit*) override
                {
                    _scheduler.Schedule(15s, 25s, [this](TaskContext context)
                    {
                        DoCastVictim(SPELL_CLEAVE);
                        context.Repeat(10s, 12s);
                    }).Schedule(5s, [this](TaskContext /*context*/)
                    {
                        DoCastSelf(SPELL_ROAR);
                    });
                    events.ScheduleEvent(IsHeroic() ? EVENT_SOULS : EVENT_SOUL, 14s, EVENT_GROUP_ABILITIES);
                    events.ScheduleEvent(EVENT_MOVE, Milliseconds(travelTime));
                }
            };
            CPP;
        $parser = new ScriptParser(new Source($code, 'test.cpp'));
        $byKind = [];
        foreach ($parser->schedules as $s) {
            $byKind[$s['kind']][] = $s;
        }

        self::assertCount(2, $byKind['task']);
        self::assertSame([15000, 25000], [$byKind['task'][0]['min'], $byKind['task'][0]['max']]);
        self::assertSame(5000, $byKind['task'][1]['min']);
        self::assertSame($byKind['task'][0]['event'], $byKind['taskRepeat'][0]['event']);
        self::assertSame([10000, 12000], [$byKind['taskRepeat'][0]['min'], $byKind['taskRepeat'][0]['max']]);

        $events = array_column($byKind['schedule'], null, 'event');
        self::assertSame(['10H', '25H'], $events['EVENT_SOULS']['difficulty']);
        self::assertSame(['10N', '25N'], $events['EVENT_SOUL']['difficulty']);
        self::assertSame('EVENT_GROUP_ABILITIES', $events['EVENT_SOULS']['group']);

        self::assertSame('runtime value: travelTime', $events['EVENT_MOVE']['unresolved']);
        self::assertCount(1, $parser->unparsed);

        $cleave = array_values(array_filter($parser->casts, static fn (array $c): bool => $c['spell'] === 'SPELL_CLEAVE'))[0];
        self::assertSame($byKind['task'][0]['event'], $cleave['task']);
    }

    public function testCoreSpellEnumsAreNotTreatedAsSpells(): void
    {
        $code = <<<'CPP'
            enum Spells { SPELL_AURA_OF_TEST = 12345 };
            class spell_test : public SpellScript
            {
                void Register() override
                {
                    OnEffectHit += SpellEffectFn(spell_test::Handle, EFFECT_0, SPELL_EFFECT_DUMMY);
                    GetCaster()->CastSpell(GetCaster(), SPELL_AURA_OF_TEST, true);
                    GetCaster()->RemoveAurasDueToSpell(SPELL_AURA_OF_TEST);
                }
            };
            CPP;
        $parser = new ScriptParser(new Source($code, 'test.cpp'));

        self::assertSame(['SPELL_AURA_OF_TEST', 'SPELL_AURA_OF_TEST'], array_column($parser->casts, 'spell'));
        self::assertSame(['cast', 'remove'], array_column($parser->casts, 'role'));
    }
}
