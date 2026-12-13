<?php

declare(strict_types=1);

namespace AcExtract\Cpp;

/**
 * A C++ source file plus a "masked" copy of the same length in which comments,
 * preprocessor lines and the contents of string and character literals are
 * replaced by spaces. Structural scanning runs on the masked text; snippets are
 * cut from the raw text at the same offsets.
 */
final class Source
{
    public readonly string $masked;

    /** @var list<int> offset of the first character of every line */
    private array $lineOffsets = [0];

    /** @var list<array{line:int,text:string}> preprocessor directives, continuation lines joined */
    public array $directives = [];

    public function __construct(
        public readonly string $raw,
        public readonly string $file,
    ) {
        $this->masked = $this->mask($raw);
        $offset = 0;
        while (($pos = strpos($raw, "\n", $offset)) !== false) {
            $this->lineOffsets[] = $pos + 1;
            $offset = $pos + 1;
        }
    }

    public static function fromFile(string $path, ?string $displayName = null): self
    {
        $raw = @file_get_contents($path);
        if ($raw === false) {
            throw new \RuntimeException("Cannot read $path");
        }

        return new self(str_replace("\r\n", "\n", $raw), $displayName ?? basename($path));
    }

    /** 1-based line number of a byte offset. */
    public function lineAt(int $offset): int
    {
        $lo = 0;
        $hi = count($this->lineOffsets) - 1;
        while ($lo < $hi) {
            $mid = intdiv($lo + $hi + 1, 2);
            if ($this->lineOffsets[$mid] <= $offset) {
                $lo = $mid;
            } else {
                $hi = $mid - 1;
            }
        }

        return $lo + 1;
    }

    public function line(int $number): string
    {
        $start = $this->lineOffsets[$number - 1] ?? null;
        if ($start === null) {
            return '';
        }
        $end = $this->lineOffsets[$number] ?? strlen($this->raw);

        return rtrim(substr($this->raw, $start, $end - $start));
    }

    private function mask(string $s): string
    {
        $out = $s;
        $n = strlen($s);
        $i = 0;
        $lineStart = true;
        while ($i < $n) {
            $c = $s[$i];
            $next = $s[$i + 1] ?? '';

            if ($lineStart && $c === '#') {
                // Preprocessor directive, including backslash continuations.
                $start = $i;
                while ($i < $n) {
                    if ($s[$i] === "\n") {
                        if ($i > 0 && $s[$i - 1] === '\\') {
                            $i++;
                            continue;
                        }
                        break;
                    }
                    $i++;
                }
                $text = substr($s, $start, $i - $start);
                $this->directives[] = [
                    'line' => substr_count($s, "\n", 0, $start) + 1,
                    'text' => trim(preg_replace('/\\\\\n/', ' ', $text) ?? $text),
                ];
                for ($k = $start; $k < $i; $k++) {
                    if ($out[$k] !== "\n") {
                        $out[$k] = ' ';
                    }
                }
                continue;
            }

            if ($c === '/' && $next === '/') {
                while ($i < $n && $s[$i] !== "\n") {
                    $out[$i++] = ' ';
                }
                continue;
            }
            if ($c === '/' && $next === '*') {
                $end = strpos($s, '*/', $i + 2);
                $end = $end === false ? $n : $end + 2;
                for (; $i < $end; $i++) {
                    if ($out[$i] !== "\n") {
                        $out[$i] = ' ';
                    }
                }
                continue;
            }
            if ($c === '"' || $c === "'") {
                // Digit separators (1'000) are not character literals.
                if ($c === "'" && $i > 0 && ctype_digit($s[$i - 1]) && ctype_digit($next)) {
                    $i++;
                    continue;
                }
                $quote = $c;
                $i++;
                while ($i < $n && $s[$i] !== $quote) {
                    if ($s[$i] === '\\' && $i + 1 < $n) {
                        $out[$i++] = ' ';
                    }
                    if ($s[$i] !== "\n") {
                        $out[$i] = ' ';
                    }
                    $i++;
                }
                $i++;
                $lineStart = false;
                continue;
            }

            if ($c === "\n") {
                $lineStart = true;
            } elseif ($c !== ' ' && $c !== "\t") {
                $lineStart = false;
            }
            $i++;
        }

        return $out;
    }
}
