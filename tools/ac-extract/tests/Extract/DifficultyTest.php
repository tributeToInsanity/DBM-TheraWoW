<?php

declare(strict_types=1);

namespace AcExtract\Tests\Extract;

use AcExtract\Extract\Difficulty;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DifficultyTest extends TestCase
{
    /** @return iterable<string,array{list<string>,list<string>}> */
    public static function provider(): iterable
    {
        yield 'no condition' => [[], ['10N', '25N', '10H', '25H']];
        yield 'unrelated' => [['_inhaleCounter == 3'], ['10N', '25N', '10H', '25H']];
        yield 'heroic' => [['IsHeroic()'], ['10H', '25H']];
        yield 'not heroic' => [['!IsHeroic()'], ['10N', '25N']];
        yield '25 man via map' => [['me->GetMap()->Is25ManRaid()'], ['25N', '25H']];
        yield 'not 25 man via map' => [['!me->GetMap()->Is25ManRaid()'], ['10N', '10H']];
        yield 'two conditions' => [['IsHeroic()', '!Is25ManRaid()'], ['10H']];
        yield 'and in one condition' => [['IsHeroic() && Is25ManRaid() && foo'], ['25H']];
        yield 'or' => [['IsHeroic() || Is25ManRaid()'], ['25N', '10H', '25H']];
        yield 'or with unknown side' => [['IsHeroic() || !aura'], ['10N', '25N', '10H', '25H']];
        yield 'negated and' => [['!(IsHeroic() && Is25ManRaid())'], ['10N', '25N', '10H']];
        yield 'named difficulty' => [['GetDifficulty() == RAID_DIFFICULTY_25MAN_HEROIC'], ['25H']];
        yield 'named difficulty negated' => [['me->GetMap()->GetDifficulty() != RAID_DIFFICULTY_10MAN_NORMAL'], ['25N', '10H', '25H']];
        yield 'raid mode slot' => [['25N'], ['25N']];
        yield 'two-argument raid mode slot' => [['25'], ['25N', '25H']];
        yield 'contradiction' => [['IsHeroic()', '!IsHeroic()'], []];
    }

    /**
     * @param list<string> $conditions
     * @param list<string> $expected
     */
    #[DataProvider('provider')]
    public function testFromConditions(array $conditions, array $expected): void
    {
        self::assertSame($expected, Difficulty::fromConditions($conditions));
    }
}
