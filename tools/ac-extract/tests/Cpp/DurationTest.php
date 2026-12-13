<?php

declare(strict_types=1);

namespace AcExtract\Tests\Cpp;

use AcExtract\Cpp\Duration;
use AcExtract\Cpp\Unresolved;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DurationTest extends TestCase
{
    /** @return iterable<string,array{string,int,int}> */
    public static function fixedProvider(): iterable
    {
        yield 'seconds' => ['10s', 10000, 10000];
        yield 'milliseconds' => ['3050ms', 3050, 3050];
        yield 'minutes' => ['10min', 600000, 600000];
        yield 'sum' => ['33s + 500ms', 33500, 33500];
        yield 'difference' => ['45s - 5s', 40000, 40000];
        yield 'scaled' => ['2 * 30s', 60000, 60000];
        yield 'plain integer is milliseconds' => ['5000', 5000, 5000];
        yield 'Milliseconds()' => ['Milliseconds(2500)', 2500, 2500];
        yield 'Seconds(urand)' => ['Seconds(urand(10, 15))', 10000, 15000];
        yield 'randtime' => ['randtime(25s, 28s)', 25000, 28000];
        yield 'cast' => ['Milliseconds(uint32(1500) + 250)', 1750, 1750];
        yield 'parentheses' => ['((7s))', 7000, 7000];
    }

    #[DataProvider('fixedProvider')]
    public function testFixedExpressions(string $expr, int $min, int $max): void
    {
        self::assertSame([['conds' => [], 'min' => $min, 'max' => $max]], (new Duration())->evaluate($expr));
    }

    public function testTernaryYieldsOneVariantPerBranch(): void
    {
        $variants = (new Duration())->evaluate('IsHeroic() ? 6min : 8min');

        self::assertSame([
            ['conds' => ['IsHeroic()'], 'min' => 360000, 'max' => 360000],
            ['conds' => ['!IsHeroic()'], 'min' => 480000, 'max' => 480000],
        ], $variants);
    }

    public function testTernaryOnMethodChain(): void
    {
        $variants = (new Duration())->evaluate('me->GetMap()->Is25ManRaid() ? 20s + 500ms : 30s + 500ms');

        self::assertSame('me->GetMap()->Is25ManRaid()', $variants[0]['conds'][0]);
        self::assertSame(20500, $variants[0]['min']);
        self::assertSame('!me->GetMap()->Is25ManRaid()', $variants[1]['conds'][0]);
        self::assertSame(30500, $variants[1]['min']);
    }

    public function testRaidModeUsesDifficultySlots(): void
    {
        $variants = (new Duration())->evaluate('Milliseconds(RAID_MODE<uint32>(20000, 30000, 20000, 30000) + 1)');

        self::assertSame(['10N', '25N', '10H', '25H'], array_map(static fn (array $v): string => $v['conds'][0], $variants));
        self::assertSame([20001, 30001, 20001, 30001], array_column($variants, 'min'));
    }

    public function testVariablesAreResolvedThroughTheCallback(): void
    {
        $duration = new Duration(static fn (string $name): ?string => ['heroicDelay' => 'IsHeroic() ? 5s : 0s'][$name] ?? null);
        $variants = $duration->evaluate('randtime(25s, 28s) + heroicDelay');

        self::assertSame(['conds' => ['IsHeroic()'], 'min' => 30000, 'max' => 33000], $variants[0]);
        self::assertSame(['conds' => ['!IsHeroic()'], 'min' => 25000, 'max' => 28000], $variants[1]);
    }

    /** @return iterable<string,array{string}> */
    public static function unresolvedProvider(): iterable
    {
        yield 'runtime variable' => ['Milliseconds(uint32(moveTime) + urand(60000, 70000))'];
        yield 'function result' => ['WalkTimeTo(saurfang, corpse)'];
        yield 'member access' => ['sesi_spells[i].cooldown_ms'];
        yield 'duration plus number' => ['10s + 500'];
        yield 'empty' => [''];
    }

    #[DataProvider('unresolvedProvider')]
    public function testRuntimeValuesAreReportedNotGuessed(string $expr): void
    {
        $this->expectException(Unresolved::class);
        (new Duration())->evaluate($expr);
    }

    public function testSelfReferencingVariableDoesNotLoop(): void
    {
        $this->expectException(Unresolved::class);
        (new Duration(static fn (string $name): ?string => 'timer + 1s'))->evaluate('timer');
    }

    public function testLooksLikeDuration(): void
    {
        self::assertTrue(Duration::looksLikeDuration('15s'));
        self::assertTrue(Duration::looksLikeDuration('Milliseconds(x)'));
        self::assertTrue(Duration::looksLikeDuration('12s + 500ms'));
        self::assertFalse(Duration::looksLikeDuration('EVENT_GROUP_LAND_PHASE'));
        self::assertFalse(Duration::looksLikeDuration('1'));
        self::assertFalse(Duration::looksLikeDuration('PHASE_2s'));
    }
}
