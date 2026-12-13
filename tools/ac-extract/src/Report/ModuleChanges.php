<?php

declare(strict_types=1);

namespace AcExtract\Report;

/**
 * Lists the timer values of a DBM module that differ from a baseline version
 * of the same file (normally the upstream commit the fork is based on).
 *
 * Works on the source text only: the two versions are compared line by line
 * and every timer definition (`mod:New...Timer(value, ...)`) or timer call
 * (`timer:Start(value, ...)`, `:Restart`, `:Update`) inside a changed block is
 * reported with its old value, its new value and the `-- AC: file:line`
 * comment that justifies it.
 */
final class ModuleChanges
{
    /** How far above a changed line an `AC:` comment may sit and still count as its source. */
    private const SOURCE_LOOKBACK = 8;

    /**
     * @return list<array{timer:string,where:string,old:?string,new:?string,source:?string,line:int}>
     */
    public static function changes(string $old, string $new): array
    {
        $a = self::lines($old);
        $b = self::lines($new);
        $rows = [];
        foreach (self::hunks($a, $b) as $hunk) {
            $removed = [];
            foreach ($hunk['removed'] as $i) {
                foreach (self::expressions($a[$i]) as $expr) {
                    $removed[] = $expr + ['index' => $i, 'used' => false];
                }
            }
            foreach ($hunk['added'] as $i) {
                foreach (self::expressions($b[$i]) as $expr) {
                    $match = self::pair($removed, $expr);
                    if ($match !== null) {
                        $removed[$match]['used'] = true;
                        if ($removed[$match]['value'] === $expr['value']) {
                            continue;
                        }
                    }
                    $rows[] = [
                        'timer' => $expr['timer'],
                        'where' => $expr['method'] ?? self::enclosingFunction($b, $i),
                        'old' => $match !== null ? $removed[$match]['value'] : null,
                        'new' => $expr['value'],
                        'source' => self::source($b, $i) ?? self::definitionSource($b, $expr['timer']),
                        'line' => $i + 1,
                    ];
                }
            }
            foreach ($removed as $expr) {
                if (!$expr['used']) {
                    $rows[] = [
                        'timer' => $expr['timer'],
                        'where' => $expr['method'] ?? self::enclosingFunction($a, $expr['index']),
                        'old' => $expr['value'],
                        'new' => null,
                        'source' => null,
                        'line' => $hunk['at'] + 1,
                    ];
                }
            }
        }

        return self::dropMoved($rows);
    }

    /**
     * A call that only moved (into a helper, to another handler) shows up as
     * one added and one removed row with the same timer and value: drop both.
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private static function dropMoved(array $rows): array
    {
        $added = [];
        $removed = [];
        foreach ($rows as $row) {
            if ($row['old'] === null) {
                $added[$row['timer'] . "\0" . $row['new']] = true;
            } elseif ($row['new'] === null) {
                $removed[$row['timer'] . "\0" . $row['old']] = true;
            }
        }
        $moved = array_intersect_key($added, $removed);

        return array_values(array_filter($rows, static function (array $row) use ($moved): bool {
            $value = $row['old'] === null ? $row['new'] : ($row['new'] === null ? $row['old'] : null);

            return $value === null || !isset($moved[$row['timer'] . "\0" . $value]);
        }));
    }

    /**
     * @param list<array{label:string,file:string,changes:list<array<string,mixed>>}> $files
     */
    public static function render(array $files, string $baseline): string
    {
        $out = "## Changes against upstream\n\n";
        $out .= "Baseline: $baseline. Every timer definition and every `:Start()` / `:Restart()` / `:Update()` value that differs\n";
        $out .= "from the baseline is listed, taken from the module sources. `default` means the call uses the duration of the\n";
        $out .= "timer definition. \"AC source\" is the `-- AC:` comment next to the value (file and line in the AzerothCore scripts).\n\n";
        $total = 0;
        foreach ($files as $file) {
            if (!$file['changes']) {
                continue;
            }
            $out .= "### {$file['label']} (`{$file['file']}`)\n\n";
            $out .= "| Timer | Where | Old | New | AC source | Line |\n|---|---|---|---|---|---|\n";
            foreach ($file['changes'] as $c) {
                $total++;
                $out .= sprintf(
                    "| `%s` | %s | %s | %s | %s | L%d |\n",
                    $c['timer'],
                    self::cell($c['where']),
                    $c['old'] === null ? 'new' : '`' . self::cell($c['old']) . '`',
                    $c['new'] === null ? 'removed' : '`' . self::cell($c['new']) . '`',
                    $c['source'] === null ? '-' : self::cell($c['source']),
                    $c['line']
                );
            }
            $out .= "\n";
        }
        if ($total === 0) {
            $out .= "No timer value differs from the baseline.\n\n";
        }

        return $out;
    }

    /** @return list<string> */
    private static function lines(string $text): array
    {
        if ($text === '') {
            return [];
        }

        return preg_split('/\r\n|\n/', rtrim($text, "\r\n")) ?: [];
    }

    /**
     * Timer expressions on one line of Lua.
     *
     * @return list<array{timer:string,method:?string,key:string,value:string}>
     */
    private static function expressions(string $line): array
    {
        $code = self::stripComment($line);
        $found = [];
        if (preg_match('/^\s*local\s+(\w+)\s*=\s*mod:(New\w*Timer)\(/', $code, $m, PREG_OFFSET_CAPTURE)) {
            $args = self::args($code, $m[0][1] + strlen($m[0][0]) - 1);
            $found[] = ['timer' => $m[1][0], 'method' => 'definition (' . $m[2][0] . ')', 'key' => 'def', 'value' => $args[0] ?? ''];

            return $found;
        }
        if (preg_match_all('/\b(\w*[tT]imer\w*):(Start|Restart|Update)\(/', $code, $all, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            foreach ($all as $m) {
                $args = self::args($code, $m[0][1] + strlen($m[0][0]) - 1);
                $value = $m[2][0] === 'Update' ? implode(', ', $args) : ($args[0] ?? '');
                if ($value === '' || $value === 'nil') {
                    $value = 'default';
                }
                $found[] = ['timer' => $m[1][0], 'method' => null, 'key' => 'call', 'value' => $m[2][0] === 'Start' ? $value : $m[2][0] . ': ' . $value];
            }
        }

        return $found;
    }

    /**
     * Index of the removed expression that the added one replaces: same timer
     * and same kind, first unused one in source order.
     *
     * @param list<array<string,mixed>> $removed
     * @param array<string,mixed> $expr
     */
    private static function pair(array $removed, array $expr): ?int
    {
        foreach ($removed as $i => $candidate) {
            if (!$candidate['used'] && $candidate['timer'] === $expr['timer'] && $candidate['key'] === $expr['key']) {
                return $i;
            }
        }

        return null;
    }

    /**
     * The `AC:` note for the timer expression on line $index: its own comment,
     * else the nearest one on the lines directly above it, up to the previous
     * timer expression.
     *
     * @param list<string> $lines
     */
    private static function source(array $lines, int $index): ?string
    {
        for ($i = $index; $i >= 0 && $index - $i <= self::SOURCE_LOOKBACK; $i--) {
            $line = $lines[$i];
            if ($i !== $index && self::expressions($line)) {
                break; // another timer's line: its note belongs to that timer
            }
            if (!preg_match('/--.*?\bAC:\s*(.+)$/', $line, $m)) {
                continue;
            }
            $text = $m[1];
            if (preg_match('/^\s*--/', $line)) {
                // a note on its own line may continue on the comment lines below it
                for ($k = $i + 1; $k < $index && preg_match('/^\s*--\s?(.*)$/', $lines[$k], $next); $k++) {
                    $text .= ' ' . $next[1];
                }
            }
            $text = preg_split('/\s+(?:Was\b|Upstream note|TODO\b)/', $text)[0];

            return rtrim(trim($text), '.');
        }

        return null;
    }

    /**
     * The note on the timer's definition, for calls that carry none of their own.
     *
     * @param list<string> $lines
     */
    private static function definitionSource(array $lines, string $timer): ?string
    {
        foreach ($lines as $i => $line) {
            if (preg_match('/^\s*local\s+' . preg_quote($timer, '/') . '\s*=\s*mod:New\w*Timer\(/', $line)) {
                return self::source($lines, $i);
            }
        }

        return null;
    }

    /** @param list<string> $lines */
    private static function enclosingFunction(array $lines, int $index): string
    {
        for ($i = $index; $i >= 0; $i--) {
            if (preg_match('/^(?:local\s+)?function\s+([\w.:]+)/', $lines[$i], $m)) {
                return '`' . preg_replace('/^mod:/', '', $m[1]) . '`';
            }
            if ($i < $index && preg_match('/^end\b/', $lines[$i])) {
                break;
            }
        }

        return 'file scope';
    }

    /**
     * Changed blocks between two line lists.
     *
     * @param list<string> $a
     * @param list<string> $b
     * @return list<array{at:int,removed:list<int>,added:list<int>}> `at` is the position in $b
     */
    private static function hunks(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);
        $start = 0;
        while ($start < $n && $start < $m && $a[$start] === $b[$start]) {
            $start++;
        }
        $endA = $n;
        $endB = $m;
        while ($endA > $start && $endB > $start && $a[$endA - 1] === $b[$endB - 1]) {
            $endA--;
            $endB--;
        }
        $rows = $endA - $start;
        $cols = $endB - $start;
        // longest common subsequence table of the differing middle part
        $lcs = array_fill(0, $rows + 1, array_fill(0, $cols + 1, 0));
        for ($i = $rows - 1; $i >= 0; $i--) {
            $ai = $a[$start + $i];
            for ($j = $cols - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = $ai === $b[$start + $j] ? $lcs[$i + 1][$j + 1] + 1 : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }
        $hunks = [];
        $current = null;
        $i = 0;
        $j = 0;
        while ($i < $rows || $j < $cols) {
            if ($i < $rows && $j < $cols && $a[$start + $i] === $b[$start + $j]) {
                if ($current !== null) {
                    $hunks[] = $current;
                    $current = null;
                }
                $i++;
                $j++;
                continue;
            }
            $current ??= ['at' => $start + $j, 'removed' => [], 'added' => []];
            if ($j < $cols && ($i === $rows || $lcs[$i][$j + 1] >= $lcs[$i + 1][$j])) {
                $current['added'][] = $start + $j++;
            } else {
                $current['removed'][] = $start + $i++;
            }
        }
        if ($current !== null) {
            $hunks[] = $current;
        }

        return $hunks;
    }

    /**
     * Arguments of the call whose opening parenthesis is at $open.
     *
     * @return list<string>
     */
    private static function args(string $code, int $open): array
    {
        $args = [];
        $depth = 0;
        $inString = false;
        $from = $open + 1;
        $n = strlen($code);
        for ($i = $open; $i < $n; $i++) {
            $c = $code[$i];
            if ($c === '"' && $code[$i - 1] !== '\\') {
                $inString = !$inString;
            } elseif (!$inString) {
                if ($c === '(' || $c === '{') {
                    $depth++;
                } elseif ($c === ')' || $c === '}') {
                    if (--$depth === 0) {
                        break;
                    }
                } elseif ($c === ',' && $depth === 1) {
                    $args[] = trim(substr($code, $from, $i - $from));
                    $from = $i + 1;
                }
            }
        }
        $last = trim(substr($code, $from, $i - $from));
        if ($last !== '' || $args) {
            $args[] = $last;
        }

        return $args;
    }

    private static function stripComment(string $line): string
    {
        $inString = false;
        $n = strlen($line);
        for ($i = 0; $i < $n - 1; $i++) {
            if ($line[$i] === '"' && ($i === 0 || $line[$i - 1] !== '\\')) {
                $inString = !$inString;
            } elseif (!$inString && $line[$i] === '-' && $line[$i + 1] === '-') {
                return substr($line, 0, $i);
            }
        }

        return $line;
    }

    private static function cell(string $text): string
    {
        return str_replace('|', '\\|', $text);
    }
}
