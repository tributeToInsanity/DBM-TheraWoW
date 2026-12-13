<?php

declare(strict_types=1);

namespace AcExtract\Cpp;

/**
 * Reads enum definitions. Values are evaluated where they are plain integers,
 * hex numbers, references to earlier constants or simple arithmetic on those.
 */
final class EnumParser
{
    /**
     * @param array<string,int> $known constants from other files (shared headers)
     * @return list<array{name:?string,line:int,values:array<string,array{value:?int,raw:?string,line:int}>}>
     */
    public static function parse(Source $source, array $known = []): array
    {
        $enums = [];
        if (!preg_match_all(
            '/\benum\b\s*(?:class\s+|struct\s+)?(\w+)?\s*(?::\s*[\w:]+\s*)?\{([^{}]*)\}/',
            $source->masked,
            $matches,
            PREG_OFFSET_CAPTURE
        )) {
            return [];
        }
        foreach ($matches[0] as $i => [, $pos]) {
            $name = $matches[1][$i][0] !== '' ? $matches[1][$i][0] : null;
            [$body, $bodyPos] = $matches[2][$i];
            $values = [];
            $next = 0;
            $offset = 0;
            foreach (explode(',', $body) as $part) {
                $partPos = $bodyPos + $offset;
                $offset += strlen($part) + 1;
                $entry = trim($part);
                if ($entry === '' || !preg_match('/^(\w+)\s*(?:=\s*(.+))?$/s', $entry, $m)) {
                    continue;
                }
                $raw = isset($m[2]) ? Scanner::normalize($m[2]) : null;
                $value = $raw === null ? $next : self::evaluate($raw, $values, $known);
                $lead = strlen($part) - strlen(ltrim($part));
                $values[$m[1]] = ['value' => $value, 'raw' => $raw, 'line' => $source->lineAt($partPos + $lead)];
                // After an unresolved value the following implicit values are unknown too.
                $next = $value === null ? null : $value + 1;
            }
            $enums[] = ['name' => $name, 'line' => $source->lineAt($pos), 'values' => $values];
        }

        return $enums;
    }

    /**
     * @param array<string,array{value:?int,raw:?string,line:int}> $local
     * @param array<string,int> $known
     */
    private static function evaluate(string $raw, array $local, array $known): ?int
    {
        $expr = preg_replace_callback('/\b[A-Za-z_]\w*\b/', static function (array $m) use ($local, $known): string {
            $value = $local[$m[0]]['value'] ?? $known[$m[0]] ?? null;

            return $value === null ? '?' : (string) $value;
        }, $raw) ?? $raw;
        $expr = preg_replace('/\b(0[xX][0-9a-fA-F]+|\d+)[uUlL]+\b/', '$1', $expr) ?? $expr;
        if (str_contains($expr, '?') || !preg_match('/^[\s\dxXa-fA-F()+\-*|&<>~]+$/', $expr)) {
            return null;
        }

        return self::arith($expr);
    }

    /** Integer arithmetic with | & << >> + - * and parentheses. */
    private static function arith(string $expr): ?int
    {
        $tokens = [];
        if (!preg_match_all('/0[xX][0-9a-fA-F]+|\d+|<<|>>|[()+\-*|&~]/', $expr, $m)) {
            return null;
        }
        $tokens = $m[0];
        $pos = 0;
        $levels = [['|'], ['&'], ['<<', '>>'], ['+', '-'], ['*']];
        $parse = function (int $level) use (&$parse, &$tokens, &$pos, $levels): ?int {
            if ($level === count($levels)) {
                $t = $tokens[$pos] ?? null;
                if ($t === null) {
                    return null;
                }
                $pos++;
                if ($t === '(') {
                    $v = $parse(0);
                    if (($tokens[$pos] ?? null) !== ')') {
                        return null;
                    }
                    $pos++;

                    return $v;
                }
                if ($t === '-' || $t === '~') {
                    $v = $parse($level);

                    return $v === null ? null : ($t === '-' ? -$v : ~$v);
                }
                if (preg_match('/^0[xX]/', $t)) {
                    return (int) hexdec($t);
                }

                return ctype_digit($t) ? (int) $t : null;
            }
            $left = $parse($level + 1);
            while ($left !== null && in_array($tokens[$pos] ?? null, $levels[$level], true)) {
                $op = $tokens[$pos++];
                $right = $parse($level + 1);
                if ($right === null) {
                    return null;
                }
                $left = match ($op) {
                    '|' => $left | $right,
                    '&' => $left & $right,
                    '<<' => $left << $right,
                    '>>' => $left >> $right,
                    '+' => $left + $right,
                    '-' => $left - $right,
                    '*' => $left * $right,
                };
            }

            return $left;
        };
        $value = $parse(0);

        return $pos === count($tokens) ? $value : null;
    }
}
