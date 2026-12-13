<?php

declare(strict_types=1);

namespace AcExtract\Cpp;

/** A function or method call found inside a segment. */
final class Call
{
    /**
     * @param list<string> $args raw argument texts, split at top-level commas
     */
    public function __construct(
        public readonly string $name,
        public readonly ?string $receiver,
        public readonly array $args,
        public readonly string $raw,
        public readonly int $offset,
        public readonly int $line,
    ) {
    }

    /**
     * All calls in a segment whose name matches $namePattern (a regex without
     * delimiters, matched against the whole name).
     *
     * @return list<Call>
     */
    public static function find(Segment $segment, Source $source, string $namePattern): array
    {
        $calls = [];
        $masked = $segment->masked;
        if (!preg_match_all(
            '/(?:([\w\]\)]+(?:\(\))?)\s*(?:\.|->)\s*)?\b(' . $namePattern . ')\s*(?:<[^<>();]*>\s*)?\(/',
            $masked,
            $matches,
            PREG_OFFSET_CAPTURE
        )) {
            return [];
        }
        foreach ($matches[0] as $i => [$text, $pos]) {
            $open = $pos + strlen($text) - 1;
            $close = Scanner::matchParen($masked, $open);
            if ($close === null) {
                // A lambda body cut the statement: take what is there.
                $close = strlen($masked);
            }
            $receiver = $matches[1][$i][0] !== '' ? $matches[1][$i][0] : null;
            $calls[] = new self(
                $matches[2][$i][0],
                $receiver,
                self::splitArgs($segment->raw, $masked, $open + 1, $close),
                Scanner::normalize(substr($segment->raw, $pos, $close - $pos + 1)),
                $segment->offset + $pos,
                $source->lineAt($segment->offset + $pos),
            );
        }

        return $calls;
    }

    /**
     * Split text[$from, $to) at commas that are not nested in (), [] or {}.
     *
     * @return list<string>
     */
    public static function splitArgs(string $raw, string $masked, int $from, int $to): array
    {
        $args = [];
        $depth = 0;
        $start = $from;
        for ($i = $from; $i < $to; $i++) {
            $c = $masked[$i];
            if ($c === '(' || $c === '[' || $c === '{') {
                $depth++;
            } elseif ($c === ')' || $c === ']' || $c === '}') {
                $depth--;
            } elseif ($c === ',' && $depth === 0) {
                $args[] = Scanner::normalize(substr($raw, $start, $i - $start));
                $start = $i + 1;
            }
        }
        $last = Scanner::normalize(substr($raw, $start, $to - $start));
        if ($last !== '' || $args) {
            $args[] = $last;
        }

        return $args;
    }
}
