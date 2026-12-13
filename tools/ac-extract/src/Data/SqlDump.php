<?php

declare(strict_types=1);

namespace AcExtract\Data;

/**
 * Minimal reader for the INSERT statements in AzerothCore SQL files.
 * It understands value tuples with numbers, NULL and quoted strings; it does
 * not execute SQL. UPDATE and DELETE statements are ignored by rows().
 */
final class SqlDump
{
    /**
     * Column names of a table as declared in a base dump.
     *
     * @return list<string>
     */
    public static function columns(string $sql, string $table): array
    {
        if (!preg_match('/CREATE TABLE `' . preg_quote($table, '/') . '` \((.*?)\n\) ENGINE/s', $sql, $m)) {
            return [];
        }
        preg_match_all('/^\s*`(\w+)`\s/m', $m[1], $cols);

        return $cols[1];
    }

    /**
     * All rows inserted into $table. With an explicit column list in the
     * statement the row is keyed by those names, otherwise by $columns
     * (or by position when $columns is empty).
     *
     * @param list<string> $columns
     * @return \Generator<int,array<int|string,?string>>
     */
    public static function rows(string $sql, string $table, array $columns = []): \Generator
    {
        $pattern = '/\b(?:INSERT|REPLACE)\s+(?:IGNORE\s+)?INTO\s+`?' . preg_quote($table, '/') . '`?\s*(\(([^()]*)\))?\s*VALUES\s*/i';
        $offset = 0;
        while (preg_match($pattern, $sql, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $names = $columns;
            if (isset($m[2]) && $m[2][1] >= 0) {
                $names = array_map(static fn (string $c): string => trim($c, " `\t\r\n"), explode(',', $m[2][0]));
            }
            $pos = $m[0][1] + strlen($m[0][0]);
            while (($row = self::tuple($sql, $pos)) !== null) {
                yield count($names) === count($row) ? array_combine($names, $row) : $row;
                if (!preg_match('/\G\s*,\s*/', $sql, $sep, 0, $pos)) {
                    break;
                }
                $pos += strlen($sep[0]);
            }
            $offset = $pos;
        }
    }

    /**
     * Parse one "(v, v, ...)" tuple at $pos and move $pos behind it.
     *
     * @return list<?string>|null
     */
    private static function tuple(string $sql, int &$pos): ?array
    {
        if (!preg_match('/\G\s*\(/', $sql, $m, 0, $pos)) {
            return null;
        }
        $p = $pos + strlen($m[0]);
        $row = [];
        while (true) {
            if (!preg_match("/\G\s*(?:'((?:[^'\\\\]++|\\\\.|'')*+)'|([^,()']*+))\s*([,)])/s", $sql, $m, 0, $p)) {
                return null;
            }
            $p += strlen($m[0]);
            if (($sql[$p - strlen($m[0]) + strspn($sql, " \t\r\n", $p - strlen($m[0]))] ?? '') === "'") {
                $row[] = self::unescape($m[1]);
            } else {
                $value = trim($m[2]);
                $row[] = strcasecmp($value, 'NULL') === 0 ? null : $value;
            }
            if ($m[3] === ')') {
                break;
            }
        }
        $pos = $p;

        return $row;
    }

    private static function unescape(string $s): string
    {
        $s = str_replace("''", "'", $s);

        return preg_replace_callback('/\\\\(.)/s', static fn (array $m): string => match ($m[1]) {
            'n' => "\n",
            'r' => "\r",
            't' => "\t",
            '0' => "\0",
            default => $m[1],
        }, $s) ?? $s;
    }
}
