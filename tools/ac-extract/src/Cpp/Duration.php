<?php

declare(strict_types=1);

namespace AcExtract\Cpp;

/**
 * Evaluates C++ duration expressions as used with EventMap and TaskScheduler:
 *
 *   10s, 3050ms, 10min, 33s + 500ms, randtime(25s, 28s), Milliseconds(urand(60000, 70000)),
 *   IsHeroic() ? 6min : 8min, RAID_MODE<uint32>(20000, 30000, 20000, 30000), plain variables
 *
 * The result is a list of variants. A variant holds the conditions under which
 * it applies (ternary conditions, RAID_MODE slots) and a min/max in milliseconds.
 * Anything that depends on runtime state throws Unresolved.
 *
 * @phpstan-type Variant array{conds:list<string>,min:float,max:float,unit:string}
 */
final class Duration
{
    /** RAID_MODE argument order: 10 normal, 25 normal, 10 heroic, 25 heroic. */
    public const RAID_MODE_4 = ['10N', '25N', '10H', '25H'];
    public const RAID_MODE_2 = ['10', '25'];

    private const UNIT_MS = ['ms' => 1, 's' => 1000, 'min' => 60000, 'h' => 3600000];

    /** @var null|\Closure(string):?string resolves a variable name to its defining expression */
    private ?\Closure $resolver;

    /** @var array<string,true> variables being resolved, to stop cycles */
    private array $resolving = [];

    public function __construct(?\Closure $resolver = null)
    {
        $this->resolver = $resolver;
    }

    /** True if the text is syntactically a duration (as opposed to an event group or phase). */
    public static function looksLikeDuration(string $expr): bool
    {
        return (bool) preg_match(
            '/(?<![\w.])\d+(?:\.\d+)?(?:ms|s|min|h)\b|\b(?:Milliseconds|Seconds|Minutes|Hours|randtime|milliseconds|seconds|minutes)\s*\(/',
            $expr
        );
    }

    /**
     * @return list<array{conds:list<string>,min:int,max:int}>
     */
    public function evaluate(string $expr): array
    {
        $out = [];
        foreach ($this->eval($expr) as $v) {
            // A bare number is taken as milliseconds (old-style uint32 timers).
            $out[] = ['conds' => $v['conds'], 'min' => (int) round($v['min']), 'max' => (int) round($v['max'])];
        }

        return $out;
    }

    /** @return list<Variant> */
    private function eval(string $expr): array
    {
        $expr = self::stripParens(trim($expr));
        if ($expr === '') {
            throw new Unresolved('empty expression');
        }

        // Ternary: condition ? a : b
        $q = self::findTopLevel($expr, '?');
        if ($q !== null) {
            $colon = self::findTernaryColon($expr, $q + 1);
            if ($colon === null) {
                throw new Unresolved("malformed ternary: $expr");
            }
            $cond = self::stripParens(trim(substr($expr, 0, $q)));
            $a = $this->eval(substr($expr, $q + 1, $colon - $q - 1));
            $b = $this->eval(substr($expr, $colon + 1));
            $neg = Scanner::negate($cond);

            return array_merge(
                array_map(static fn (array $v): array => ['conds' => [$cond, ...$v['conds']]] + $v, $a),
                array_map(static fn (array $v): array => ['conds' => [$neg, ...$v['conds']]] + $v, $b),
            );
        }

        // Additive, lowest precedence first: split at the last top-level + or -.
        $pos = self::findLastBinary($expr, ['+', '-']);
        if ($pos !== null) {
            $left = $this->eval(substr($expr, 0, $pos));
            $right = $this->eval(substr($expr, $pos + 1));
            $sign = $expr[$pos] === '+' ? 1 : -1;

            return self::combine($left, $right, static function (array $l, array $r) use ($sign, $expr): array {
                [$l, $r] = self::alignUnits($l, $r, $expr);

                return [
                    'min' => $sign > 0 ? $l['min'] + $r['min'] : $l['min'] - $r['max'],
                    'max' => $sign > 0 ? $l['max'] + $r['max'] : $l['max'] - $r['min'],
                    'unit' => $l['unit'],
                ];
            });
        }

        $pos = self::findLastBinary($expr, ['*', '/']);
        if ($pos !== null) {
            $left = $this->eval(substr($expr, 0, $pos));
            $right = $this->eval(substr($expr, $pos + 1));
            $op = $expr[$pos];

            return self::combine($left, $right, static function (array $l, array $r) use ($op, $expr): array {
                if ($l['unit'] === 'ms' && $r['unit'] === 'ms' && $op === '*') {
                    throw new Unresolved("cannot multiply two durations: $expr");
                }
                if ($op === '/' && ($r['min'] == 0.0 || $r['max'] == 0.0)) {
                    throw new Unresolved("division by zero: $expr");
                }
                $vals = $op === '*'
                    ? [$l['min'] * $r['min'], $l['max'] * $r['max']]
                    : [$l['min'] / $r['max'], $l['max'] / $r['min']];
                $unit = $op === '/' && $l['unit'] === $r['unit'] ? 'num' : ($l['unit'] === 'ms' ? 'ms' : $r['unit']);

                return ['min' => min($vals), 'max' => max($vals), 'unit' => $unit];
            });
        }

        return $this->primary($expr);
    }

    /** @return list<Variant> */
    private function primary(string $expr): array
    {
        // 10s, 3050ms, 10min, 2.5s
        if (preg_match('/^(\d+(?:\.\d+)?)(ms|s|min|h)$/', $expr, $m)) {
            $ms = (float) $m[1] * self::UNIT_MS[$m[2]];

            return [['conds' => [], 'min' => $ms, 'max' => $ms, 'unit' => 'ms']];
        }
        // 5000, 5000u, 2.5f, 1'000
        if (preg_match("/^(\d[\d']*(?:\.\d+)?)(?:[uUlLfF]*)$/", $expr, $m)) {
            $n = (float) str_replace("'", '', $m[1]);

            return [['conds' => [], 'min' => $n, 'max' => $n, 'unit' => 'num']];
        }
        if (preg_match('/^0[xX][0-9a-fA-F]+$/', $expr)) {
            $n = (float) hexdec($expr);

            return [['conds' => [], 'min' => $n, 'max' => $n, 'unit' => 'num']];
        }

        // C-style cast: (uint32)x
        if (preg_match('/^\(\s*(?:u?int(?:8|16|32|64)(?:_t)?|float|double|int|unsigned)\s*\)\s*(.+)$/', $expr, $m)) {
            return $this->eval($m[1]);
        }

        // name(args) / name<T>(args)
        if (preg_match('/^([\w:]+)\s*(?:<[^<>()]*>)?\s*\(/', $expr, $m)) {
            $open = strlen($m[0]) - 1;
            $close = Scanner::matchParen($expr, $open);
            if ($close === strlen($expr) - 1) {
                $args = Call::splitArgs($expr, $expr, $open + 1, $close);

                return $this->call($m[1], $args, $expr);
            }
        }

        // Variable
        if (preg_match('/^[A-Za-z_]\w*$/', $expr)) {
            if ($this->resolver !== null && !isset($this->resolving[$expr])) {
                $definition = ($this->resolver)($expr);
                if ($definition !== null) {
                    $this->resolving[$expr] = true;
                    try {
                        return $this->eval($definition);
                    } finally {
                        unset($this->resolving[$expr]);
                    }
                }
            }
            throw new Unresolved("runtime value: $expr");
        }

        throw new Unresolved("unsupported expression: $expr");
    }

    /**
     * @param list<string> $args
     * @return list<Variant>
     */
    private function call(string $name, array $args, string $expr): array
    {
        $short = str_contains($name, '::') ? substr($name, strrpos($name, '::') + 2) : $name;
        switch ($short) {
            case 'Milliseconds':
            case 'milliseconds':
            case 'Seconds':
            case 'seconds':
            case 'Minutes':
            case 'minutes':
            case 'Hours':
                if (count($args) !== 1) {
                    break;
                }
                $factor = match (strtolower($short)) {
                    'milliseconds' => 1,
                    'seconds' => 1000,
                    'minutes' => 60000,
                    default => 3600000,
                };

                return array_map(static function (array $v) use ($factor): array {
                    if ($v['unit'] === 'ms') {
                        return $v; // duration_cast of an existing duration
                    }

                    return ['conds' => $v['conds'], 'min' => $v['min'] * $factor, 'max' => $v['max'] * $factor, 'unit' => 'ms'];
                }, $this->eval($args[0]));

            case 'randtime':
            case 'urand':
            case 'irand':
            case 'frand':
            case 'randtimeMs':
                if (count($args) !== 2) {
                    break;
                }

                return self::combine($this->eval($args[0]), $this->eval($args[1]), static function (array $l, array $r) use ($expr): array {
                    [$l, $r] = self::alignUnits($l, $r, $expr);

                    return ['min' => min($l['min'], $r['min']), 'max' => max($l['max'], $r['max']), 'unit' => $l['unit']];
                });

            case 'RAID_MODE':
                $slots = match (count($args)) {
                    4 => self::RAID_MODE_4,
                    2 => self::RAID_MODE_2,
                    default => null,
                };
                if ($slots === null) {
                    break;
                }
                $out = [];
                foreach ($args as $i => $arg) {
                    foreach ($this->eval($arg) as $v) {
                        $v['conds'] = [$slots[$i], ...$v['conds']];
                        $out[] = $v;
                    }
                }

                return $out;

            case 'uint8':
            case 'uint16':
            case 'uint32':
            case 'uint64':
            case 'int32':
            case 'int64':
            case 'float':
            case 'double':
            case 'int':
            case 'static_cast':
            case 'duration_cast':
                if (count($args) === 1) {
                    return $this->eval($args[0]);
                }
                break;
        }

        throw new Unresolved("runtime value: $expr");
    }

    /**
     * Cross product of two variant lists.
     *
     * @param list<Variant> $left
     * @param list<Variant> $right
     * @param \Closure(Variant,Variant):array{min:float,max:float,unit:string} $fn
     * @return list<Variant>
     */
    private static function combine(array $left, array $right, \Closure $fn): array
    {
        $out = [];
        foreach ($left as $l) {
            foreach ($right as $r) {
                $out[] = ['conds' => array_values(array_unique([...$l['conds'], ...$r['conds']]))] + $fn($l, $r);
            }
        }

        return $out;
    }

    /**
     * In "x + 250" inside Milliseconds(...) both sides are numbers; in "t + 5s"
     * both are durations. A mix of the two does not compile in C++ either.
     *
     * @param Variant $l
     * @param Variant $r
     * @return array{0:Variant,1:Variant}
     */
    private static function alignUnits(array $l, array $r, string $expr): array
    {
        if ($l['unit'] !== $r['unit']) {
            throw new Unresolved("mixed duration and number: $expr");
        }

        return [$l, $r];
    }

    private static function stripParens(string $expr): string
    {
        while ($expr !== '' && $expr[0] === '(' && Scanner::matchParen($expr, 0) === strlen($expr) - 1) {
            $expr = trim(substr($expr, 1, -1));
        }

        return $expr;
    }

    private static function findTopLevel(string $expr, string $char): ?int
    {
        $depth = 0;
        $n = strlen($expr);
        for ($i = 0; $i < $n; $i++) {
            $c = $expr[$i];
            if ($c === '(' || $c === '[' || $c === '{') {
                $depth++;
            } elseif ($c === ')' || $c === ']' || $c === '}') {
                $depth--;
            } elseif ($c === $char && $depth === 0) {
                return $i;
            }
        }

        return null;
    }

    /** Position of the ':' that belongs to the '?' before $from (skips '::' and nested ternaries). */
    private static function findTernaryColon(string $expr, int $from): ?int
    {
        $depth = 0;
        $nested = 0;
        $n = strlen($expr);
        for ($i = $from; $i < $n; $i++) {
            $c = $expr[$i];
            if ($c === '(' || $c === '[' || $c === '{') {
                $depth++;
            } elseif ($c === ')' || $c === ']' || $c === '}') {
                $depth--;
            } elseif ($depth === 0) {
                if ($c === '?') {
                    $nested++;
                } elseif ($c === ':') {
                    if (($expr[$i + 1] ?? '') === ':') {
                        $i++;
                        continue;
                    }
                    if ($nested === 0) {
                        return $i;
                    }
                    $nested--;
                }
            }
        }

        return null;
    }

    /**
     * Last top-level binary operator out of $ops. Skips unary signs, "->" and
     * template brackets such as RAID_MODE<uint32>.
     *
     * @param list<string> $ops
     */
    private static function findLastBinary(string $expr, array $ops): ?int
    {
        $depth = 0;
        $found = null;
        $n = strlen($expr);
        for ($i = 0; $i < $n; $i++) {
            $c = $expr[$i];
            if ($c === '(' || $c === '[' || $c === '{') {
                $depth++;
            } elseif ($c === ')' || $c === ']' || $c === '}') {
                $depth--;
            } elseif ($depth === 0 && in_array($c, $ops, true)) {
                if ($c === '-' && ($expr[$i + 1] ?? '') === '>') {
                    continue;
                }
                $before = rtrim(substr($expr, 0, $i));
                if ($before === '' || preg_match('/[+\-*\/%(,?:<>=!&|]$/', $before)) {
                    continue; // unary
                }
                $found = $i;
            }
        }

        return $found;
    }
}
