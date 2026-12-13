<?php

declare(strict_types=1);

namespace AcExtract\Transcriptor;

/**
 * Streaming reader for the SavedVariables file of the Transcriptor addon
 * (WTF/Account/<account>/SavedVariables/Transcriptor.lua).
 *
 * The client writes one table element per line:
 *
 *     TranscriptDB = {
 *         ["[2026-12-13]@[20:11:12] - Zone:605 = ..."] = {
 *             ["total"] = {
 *                 "<12.34 20:11:24> [CLEU] SPELL_CAST_START#0xF130...", -- [1]
 *
 * so the file is read line by line and never held in memory as a whole; raid
 * logs easily reach a hundred megabytes. Only the "total" table of each log is
 * handed on: it holds every recorded line in order.
 */
final class LogFile
{
    /**
     * @param callable(string $logName, string $line): void $onLine
     * @return int number of logs seen
     */
    public static function read(string $path, callable $onLine): int
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new \RuntimeException("Cannot read $path");
        }
        $stack = [];
        $logs = 0;
        try {
            while (($raw = fgets($handle)) !== false) {
                $line = trim($raw);
                if ($line === '') {
                    continue;
                }
                $first = $line[0];
                if ($first === '"') {
                    if (count($stack) === 3 && $stack[0] === 'TranscriptDB' && $stack[2] === 'total'
                        && preg_match('/^"((?:[^"\\\\]|\\\\.)*)",?(?:\s*--.*)?$/s', $line, $m)) {
                        $onLine($stack[1], self::unescape($m[1]));
                    }
                } elseif ($first === '}') {
                    array_pop($stack);
                } elseif ($first === '[') {
                    if (preg_match('/^\["((?:[^"\\\\]|\\\\.)*)"\]\s*=\s*\{$/s', $line, $m)) {
                        $stack[] = self::unescape($m[1]);
                        if (count($stack) === 2 && $stack[0] === 'TranscriptDB') {
                            $logs++;
                        }
                    } elseif (preg_match('/^\[[^\]]*\]\s*=\s*\{$/', $line)) {
                        $stack[] = '';
                    }
                } elseif ($first === '{') {
                    $stack[] = '';
                } elseif (preg_match('/^(\w+)\s*=\s*\{$/', $line, $m)) {
                    $stack = [$m[1]];
                }
            }
        } finally {
            fclose($handle);
        }

        return $logs;
    }

    /** Decodes the escapes of a Lua string literal as the client writes them. */
    public static function unescape(string $text): string
    {
        if (!str_contains($text, '\\')) {
            return $text;
        }

        return (string) preg_replace_callback('/\\\\(\d{1,3}|.)/s', static function (array $m): string {
            return match (true) {
                ctype_digit($m[1]) => chr((int) $m[1] & 0xFF),
                $m[1] === 'n' => "\n",
                $m[1] === 'r' => "\r",
                $m[1] === 't' => "\t",
                default => $m[1],
            };
        }, $text);
    }
}
