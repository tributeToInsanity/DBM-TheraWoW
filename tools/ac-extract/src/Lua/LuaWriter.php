<?php

declare(strict_types=1);

namespace AcExtract\Lua;

/** Serialises PHP arrays as Lua 5.1 table constructors. */
final class LuaWriter
{
    private const RESERVED = [
        'and', 'break', 'do', 'else', 'elseif', 'end', 'false', 'for', 'function', 'if', 'in',
        'local', 'nil', 'not', 'or', 'repeat', 'return', 'then', 'true', 'until', 'while',
    ];

    /**
     * A file that sets <global>["<key>"] = <data>, creating the global if needed.
     *
     * @param list<string> $header comment lines
     */
    public static function assignment(string $global, string $key, mixed $data, array $header = []): string
    {
        $out = '';
        foreach ($header as $line) {
            $out .= '-- ' . $line . "\n";
        }
        $out .= "\n$global = $global or {}\n\n";
        $out .= $global . '[' . self::string($key) . '] = ' . self::value($data, 0) . "\n";

        return $out;
    }

    public static function value(mixed $value, int $depth = 0): string
    {
        if ($value === null) {
            return 'nil';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            // Shortest representation that reads back as the same number.
            return rtrim(rtrim(sprintf('%.4F', $value), '0'), '.');
        }
        if (is_string($value)) {
            return self::string($value);
        }
        if (!is_array($value)) {
            throw new \InvalidArgumentException('Cannot serialise ' . get_debug_type($value));
        }
        if ($value === []) {
            return '{}';
        }

        $isList = array_is_list($value);
        $parts = [];
        $scalarOnly = true;
        foreach ($value as $k => $v) {
            if ($v === null) {
                continue; // nil fields are simply absent
            }
            if (is_array($v)) {
                $scalarOnly = false;
            }
            $parts[] = ($isList ? '' : self::key($k) . ' = ') . self::value($v, $depth + 1);
        }
        if ($parts === []) {
            return '{}';
        }
        $inline = '{ ' . implode(', ', $parts) . ' }';
        if ($scalarOnly && strlen($inline) <= 100) {
            return $inline;
        }
        $indent = str_repeat("\t", $depth + 1);

        return "{\n$indent" . implode(",\n$indent", $parts) . ",\n" . str_repeat("\t", $depth) . '}';
    }

    private static function key(int|string $key): string
    {
        if (is_int($key)) {
            return "[$key]";
        }
        if (preg_match('/^[A-Za-z_]\w*$/', $key) && !in_array($key, self::RESERVED, true)) {
            return $key;
        }

        return '[' . self::string($key) . ']';
    }

    public static function string(string $s): string
    {
        return '"' . strtr($s, ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n', "\r" => '\\r', "\0" => '\\0']) . '"';
    }
}
