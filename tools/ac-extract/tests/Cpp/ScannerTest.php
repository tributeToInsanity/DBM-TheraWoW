<?php

declare(strict_types=1);

namespace AcExtract\Tests\Cpp;

use AcExtract\Cpp\Scanner;
use AcExtract\Cpp\Segment;
use AcExtract\Cpp\Source;
use PHPUnit\Framework\TestCase;

final class ScannerTest extends TestCase
{
    private const CODE = <<<'CPP'
        class boss_test : public CreatureScript
        {
        public:
            boss_test() : CreatureScript("boss_test") { }

            struct boss_testAI : public BossAI
            {
                void JustEngagedWith(Unit* who) override
                {
                    events.ScheduleEvent(EVENT_A, 10s);
                    if (IsHeroic())
                        events.ScheduleEvent(EVENT_B, 20s);
                    else if (Is25ManRaid())
                        events.ScheduleEvent(EVENT_C, 30s);
                    else
                        events.ScheduleEvent(EVENT_D, 40s);
                    events.ScheduleEvent(EVENT_E, 50s);
                }

                void UpdateAI(uint32 diff) override
                {
                    if (!IsHeroic())
                        return;
                    switch (events.ExecuteEvent())
                    {
                        case EVENT_A:
                            DoCastVictim(SPELL_A);
                            events.Repeat(5s);
                            break;
                        case EVENT_B:
                        case EVENT_C:
                        {
                            if (Unit* target = SelectTarget(SelectTargetMethod::Random))
                            {
                                DoCast(target, SPELL_B);
                                events.Repeat(15s);
                                break;
                            }
                            events.Repeat(1s);
                            break;
                        }
                        case EVENT_D:
                            scheduler.Schedule(5s, [this](TaskContext context)
                            {
                                DoCastSelf(SPELL_D);
                                context.Repeat(8s);
                            });
                            break;
                        default:
                            break;
                    }
                }
            };
        };

        void boss_other::Reset()
        {
            events.ScheduleEvent(EVENT_X, 1s);
        }
        CPP;

    /** @var list<Segment> */
    private array $segments;

    protected function setUp(): void
    {
        $this->segments = (new Scanner(new Source(self::CODE, 'test.cpp')))->segments;
    }

    private function find(string $needle): Segment
    {
        foreach ($this->segments as $segment) {
            if (str_contains($segment->raw, $needle)) {
                return $segment;
            }
        }
        self::fail("No segment contains $needle");
    }

    public function testClassAndMethodContext(): void
    {
        $segment = $this->find('EVENT_A, 10s');

        self::assertSame('boss_testAI', $segment->class);
        self::assertSame('BossAI', $segment->classBase);
        self::assertSame('JustEngagedWith', $segment->function);
        self::assertSame([], $segment->conditions);
        self::assertSame(10, $segment->line);
    }

    public function testBracelessIfElseChainCarriesNegatedConditions(): void
    {
        self::assertSame(['IsHeroic()'], $this->find('EVENT_B, 20s')->conditions);
        self::assertSame(['!IsHeroic()', 'Is25ManRaid()'], $this->find('EVENT_C, 30s')->conditions);
        self::assertSame(['!IsHeroic()', '!Is25ManRaid()'], $this->find('EVENT_D, 40s')->conditions);
        self::assertSame([], $this->find('EVENT_E, 50s')->conditions, 'the chain ends with the next statement');
    }

    public function testEarlyReturnOnDifficultyBecomesAGuard(): void
    {
        self::assertContains('IsHeroic()', $this->find('events.Repeat(5s)')->conditions);
    }

    public function testCaseLabels(): void
    {
        self::assertSame(['EVENT_A'], $this->find('events.Repeat(5s)')->caseLabels);
        self::assertSame(['EVENT_B', 'EVENT_C'], $this->find('events.Repeat(15s)')->caseLabels);
        self::assertSame(['EVENT_D'], $this->find('DoCastSelf(SPELL_D)')->caseLabels);
        self::assertSame('events.ExecuteEvent()', $this->find('events.Repeat(5s)')->switchStack[0]);
    }

    public function testCodeAfterABlockEndingInBreakRunsOnlyIfTheConditionFailed(): void
    {
        $taken = $this->find('events.Repeat(15s)');
        $fallback = $this->find('events.Repeat(1s)');

        self::assertContains('Unit* target = SelectTarget(SelectTargetMethod::Random)', $taken->conditions);
        self::assertContains('!(Unit* target = SelectTarget(SelectTargetMethod::Random))', $fallback->conditions);
    }

    public function testLambdaBodyIsScannedAndFlagged(): void
    {
        $header = $this->find('scheduler.Schedule(5s');
        $inner = $this->find('context.Repeat(8s)');

        self::assertNotNull($header->opens);
        self::assertSame('lambda', $header->opens->kind);
        self::assertTrue($inner->inLambda);
        self::assertSame('UpdateAI', $inner->function);
        self::assertSame($header->opens, $inner->block);
    }

    public function testOutOfClassMethodDefinition(): void
    {
        $segment = $this->find('EVENT_X, 1s');

        self::assertSame('boss_other', $segment->class);
        self::assertSame('Reset', $segment->function);
    }

    public function testNegate(): void
    {
        self::assertSame('!IsHeroic()', Scanner::negate('IsHeroic()'));
        self::assertSame('IsHeroic()', Scanner::negate('!IsHeroic()'));
        self::assertSame('!me->GetMap()->Is25ManRaid()', Scanner::negate('me->GetMap()->Is25ManRaid()'));
        self::assertSame('!(a == 3)', Scanner::negate('a == 3'));
        self::assertSame('a == 3', Scanner::negate('!(a == 3)'));
    }

    public function testRealScriptsScanWithBalancedBlocks(): void
    {
        foreach (['boss_lord_marrowgar.cpp', 'boss_festergut.cpp', 'boss_sindragosa.cpp'] as $file) {
            $scanner = new Scanner(Source::fromFile(__DIR__ . '/../fixtures/ac/' . $file));
            foreach ($scanner->blocks as $block) {
                self::assertNotNull($block->end, "$file: block at line {$block->line} is not closed");
            }
        }
    }
}
