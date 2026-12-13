<?php

declare(strict_types=1);

namespace AcExtract\Tests\Transcriptor;

use AcExtract\Tests\Support\TranscriptorLog;
use AcExtract\Tests\Support\Workspace;
use AcExtract\Transcriptor\LogFile;
use PHPUnit\Framework\TestCase;

final class LogFileTest extends TestCase
{
    private Workspace $workspace;

    protected function setUp(): void
    {
        $this->workspace = new Workspace();
    }

    protected function tearDown(): void
    {
        $this->workspace->remove();
    }

    public function testHandsOnTheTotalLinesOfEveryLog(): void
    {
        $first = TranscriptorLog::name('2026-12-12', '20:00:00');
        $second = TranscriptorLog::name('2026-12-13', '21:00:00');
        $file = $this->workspace->write('Transcriptor.lua', TranscriptorLog::render([
            $first => ['<1.00 20:00:01> [DBM_Pull] Festergut#0#false#100', '<2.00 20:00:02> [CHAT_MSG_MONSTER_YELL] He said "Fun time!"\\ok'],
            $second => ["<3.00 21:00:03> [CLEU] SPELL_CAST_START#x\ny"],
        ]));

        $seen = [];
        $logs = LogFile::read($file, static function (string $log, string $line) use (&$seen): void {
            $seen[] = [$log, $line];
        });

        self::assertSame(2, $logs);
        self::assertSame([
            [$first, '<1.00 20:00:01> [DBM_Pull] Festergut#0#false#100'],
            [$first, '<2.00 20:00:02> [CHAT_MSG_MONSTER_YELL] He said "Fun time!"\\ok'],
            [$second, "<3.00 21:00:03> [CLEU] SPELL_CAST_START#x\ny"],
        ], $seen, 'only "total", quotes and escapes decoded, other tables skipped');
    }

    public function testEmptyDatabaseAndMissingFile(): void
    {
        $file = $this->workspace->write('Transcriptor.lua', "\nTranscriptDB = {\n}\nTranscriptIgnore = {\n}\n");
        self::assertSame(0, LogFile::read($file, static fn () => self::fail('no lines expected')));

        $this->expectException(\RuntimeException::class);
        LogFile::read($this->workspace->path('nope.lua'), static fn () => null);
    }

    public function testUnescape(): void
    {
        self::assertSame("a\"b\\c\nd\te", LogFile::unescape('a\\"b\\\\c\\nd\\te'));
        self::assertSame('Über', LogFile::unescape('\\195\\156ber'), 'decimal byte escapes');
        self::assertSame('plain', LogFile::unescape('plain'));
    }
}
