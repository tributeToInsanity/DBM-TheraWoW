<?php

declare(strict_types=1);

namespace AcExtract\Tests\Lua;

use AcExtract\Lua\LuaWriter;
use PHPUnit\Framework\TestCase;

final class LuaWriterTest extends TestCase
{
    public function testScalars(): void
    {
        self::assertSame('nil', LuaWriter::value(null));
        self::assertSame('true', LuaWriter::value(true));
        self::assertSame('42', LuaWriter::value(42));
        self::assertSame('12.5', LuaWriter::value(12.5));
        self::assertSame('10', LuaWriter::value(10.0));
        self::assertSame('"a \\"b\\"\\n\\\\"', LuaWriter::value("a \"b\"\n\\"));
    }

    public function testTables(): void
    {
        self::assertSame('{}', LuaWriter::value([]));
        self::assertSame('{ 1, 2, 3 }', LuaWriter::value([1, 2, 3]));
        self::assertSame('{ min = 10, max = 15 }', LuaWriter::value(['min' => 10, 'max' => 15]));
        self::assertSame('{ ["10N"] = 1, ["end"] = 2, [5] = 3 }', LuaWriter::value(['10N' => 1, 'end' => 2, 5 => 3]));
        self::assertSame('{ a = 1 }', LuaWriter::value(['a' => 1, 'b' => null]), 'nil fields are left out');
    }

    public function testNestedTablesAreIndented(): void
    {
        $lua = LuaWriter::value(['name' => 'x', 'list' => [['id' => 1], ['id' => 2]]]);

        self::assertSame("{\n\tname = \"x\",\n\tlist = {\n\t\t{ id = 1 },\n\t\t{ id = 2 },\n\t},\n}", $lua);
    }

    public function testAssignment(): void
    {
        $lua = LuaWriter::assignment('DBMJ_Data', 'IcecrownCitadel', ['name' => 'Icecrown Citadel'], ['Generated.']);

        self::assertSame("-- Generated.\n\nDBMJ_Data = DBMJ_Data or {}\n\nDBMJ_Data[\"IcecrownCitadel\"] = { name = \"Icecrown Citadel\" }\n", $lua);
    }
}
