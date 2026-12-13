<?php

declare(strict_types=1);

namespace AcExtract\Tests\Cpp;

use AcExtract\Cpp\Source;
use PHPUnit\Framework\TestCase;

final class SourceTest extends TestCase
{
    public function testMaskKeepsLengthAndBlanksCommentsAndStrings(): void
    {
        $raw = "int a = 1; // { not a brace\nTalk(\"if (x) {\"); /* } */ char c = '{';\n";
        $source = new Source($raw, 'x.cpp');

        self::assertSame(strlen($raw), strlen($source->masked));
        self::assertStringNotContainsString('{', $source->masked);
        self::assertStringNotContainsString('}', $source->masked);
        self::assertStringContainsString('Talk("', $source->masked);
        self::assertSame(substr_count($raw, "\n"), substr_count($source->masked, "\n"));
    }

    public function testPreprocessorLinesAreMaskedAndCollected(): void
    {
        $source = new Source("#include \"x.h\"\n#define A(x) \\\n    { x }\nint a;\n", 'x.cpp');

        self::assertCount(2, $source->directives);
        self::assertSame(1, $source->directives[0]['line']);
        self::assertSame(2, $source->directives[1]['line']);
        self::assertStringNotContainsString('{', $source->masked);
        self::assertStringContainsString('int a;', $source->masked);
    }

    public function testDigitSeparatorIsNotACharLiteral(): void
    {
        $source = new Source("int a = 1'000; int b = 2; // x\n", 'x.cpp');

        self::assertStringContainsString('int b = 2;', $source->masked);
    }

    public function testLineLookup(): void
    {
        $source = new Source("a\nbb\nccc\n", 'x.cpp');

        self::assertSame(1, $source->lineAt(0));
        self::assertSame(2, $source->lineAt(2));
        self::assertSame(3, $source->lineAt(6));
        self::assertSame('bb', $source->line(2));
    }
}
