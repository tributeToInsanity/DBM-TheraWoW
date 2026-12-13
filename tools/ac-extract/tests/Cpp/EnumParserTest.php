<?php

declare(strict_types=1);

namespace AcExtract\Tests\Cpp;

use AcExtract\Cpp\EnumParser;
use AcExtract\Cpp\Source;
use PHPUnit\Framework\TestCase;

final class EnumParserTest extends TestCase
{
    public function testValuesLinesAndAutoIncrement(): void
    {
        $source = new Source(<<<'CPP'
            enum Spells
            {
                SPELL_A = 69055, // comment with , and }
                SPELL_B = 0x10,
                SPELL_C,
                SPELL_D = SPELL_A + 2,
                SPELL_E = (1 << 4) | 1,
            };
            enum : uint32 { EVENT_ONE = 1, EVENT_TWO };
            CPP, 'x.cpp');
        $enums = EnumParser::parse($source);

        self::assertCount(2, $enums);
        self::assertSame('Spells', $enums[0]['name']);
        self::assertSame(69055, $enums[0]['values']['SPELL_A']['value']);
        self::assertSame(3, $enums[0]['values']['SPELL_A']['line']);
        self::assertSame(16, $enums[0]['values']['SPELL_B']['value']);
        self::assertSame(17, $enums[0]['values']['SPELL_C']['value']);
        self::assertSame(69057, $enums[0]['values']['SPELL_D']['value']);
        self::assertSame(17, $enums[0]['values']['SPELL_E']['value']);
        self::assertNull($enums[1]['name']);
        self::assertSame(2, $enums[1]['values']['EVENT_TWO']['value']);
    }

    public function testUnknownReferenceStaysNullUnlessKnownFromSharedHeader(): void
    {
        $source = new Source("enum Paths { PATH_A = NPC_X * 10, PATH_B };\n", 'x.cpp');

        $alone = EnumParser::parse($source);
        self::assertNull($alone[0]['values']['PATH_A']['value']);
        self::assertNull($alone[0]['values']['PATH_B']['value'], 'a value after an unknown one is unknown too');

        $withShared = EnumParser::parse($source, ['NPC_X' => 37000]);
        self::assertSame(370000, $withShared[0]['values']['PATH_A']['value']);
        self::assertSame(370001, $withShared[0]['values']['PATH_B']['value']);
    }

    public function testRealScriptEnums(): void
    {
        $enums = EnumParser::parse(Source::fromFile(__DIR__ . '/../fixtures/ac/boss_lord_marrowgar.cpp'));
        $all = array_merge(...array_column($enums, 'values'));

        self::assertSame(69057, $all['SPELL_BONE_SPIKE_GRAVEYARD']['value']);
        self::assertSame(47, $all['SPELL_BONE_SPIKE_GRAVEYARD']['line']);
        self::assertSame(69076, $all['SPELL_BONE_STORM']['value']);
        self::assertSame(1, $all['SAY_AGGRO']['value']);
        self::assertArrayHasKey('EVENT_WARN_BONE_STORM', $all);
    }
}
