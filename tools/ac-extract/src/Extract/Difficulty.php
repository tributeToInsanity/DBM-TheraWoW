<?php

declare(strict_types=1);

namespace AcExtract\Extract;

use AcExtract\Cpp\Scanner;

/**
 * Translates C++ conditions into the set of raid difficulties they allow.
 * Difficulties are written 10N, 25N, 10H, 25H (the RAID_MODE argument order).
 */
final class Difficulty
{
    public const ALL = ['10N', '25N', '10H', '25H'];

    private const NAMED = [
        'RAID_DIFFICULTY_10MAN_NORMAL' => '10N',
        'RAID_DIFFICULTY_25MAN_NORMAL' => '25N',
        'RAID_DIFFICULTY_10MAN_HEROIC' => '10H',
        'RAID_DIFFICULTY_25MAN_HEROIC' => '25H',
    ];

    /**
     * @param list<string> $conditions all conditions that must hold
     * @return list<string> subset of ALL; ALL when no condition is about difficulty
     */
    public static function fromConditions(array $conditions): array
    {
        $allowed = self::ALL;
        foreach ($conditions as $condition) {
            $set = self::evaluate($condition);
            if ($set !== null) {
                $allowed = array_values(array_intersect($allowed, $set));
            }
        }

        return $allowed;
    }

    /**
     * @return list<string>|null null when the condition says nothing about difficulty
     */
    public static function evaluate(string $condition): ?array
    {
        $c = self::stripParens(trim($condition));

        // RAID_MODE slots produced by the duration evaluator
        if (in_array($c, self::ALL, true)) {
            return [$c];
        }
        if ($c === '10' || $c === '25') {
            return [$c . 'N', $c . 'H'];
        }

        $or = self::split($c, '||');
        if (count($or) > 1) {
            $union = [];
            foreach ($or as $part) {
                $set = self::evaluate($part);
                if ($set === null) {
                    return null;
                }
                $union = array_merge($union, $set);
            }

            return array_values(array_intersect(self::ALL, $union));
        }
        $and = self::split($c, '&&');
        if (count($and) > 1) {
            $allowed = self::ALL;
            $any = false;
            foreach ($and as $part) {
                $set = self::evaluate($part);
                if ($set !== null) {
                    $any = true;
                    $allowed = array_values(array_intersect($allowed, $set));
                }
            }

            return $any ? $allowed : null;
        }

        if ($c !== '' && $c[0] === '!') {
            $inner = self::stripParens(trim(substr($c, 1)));
            // !(A && B) cannot be expressed as one set without knowing both sides fully.
            if (count(self::split($inner, '&&')) > 1) {
                $parts = array_map(self::evaluate(...), self::split($inner, '&&'));
                if (in_array(null, $parts, true)) {
                    return null;
                }
                $both = self::ALL;
                foreach ($parts as $set) {
                    $both = array_intersect($both, $set);
                }

                return array_values(array_diff(self::ALL, $both));
            }
            $set = self::evaluate($inner);

            return $set === null ? null : array_values(array_diff(self::ALL, $set));
        }

        // me->GetMap()->IsHeroic(), instance->instance->Is25ManRaid(), IsHeroic()
        if (preg_match('/(?:^|->|\.)(IsHeroic|Is25ManRaid|Is10ManRaid|IsRegularDifficulty)\(\)$/', $c, $m)) {
            return match ($m[1]) {
                'IsHeroic' => ['10H', '25H'],
                'IsRegularDifficulty' => ['10N', '25N'],
                'Is25ManRaid' => ['25N', '25H'],
                'Is10ManRaid' => ['10N', '10H'],
            };
        }
        if (preg_match('/Get(?:Difficulty|SpawnMode|DifficultyID)\(\)\s*(==|!=)\s*(RAID_DIFFICULTY_\w+)$/', $c, $m) && isset(self::NAMED[$m[2]])) {
            $set = [self::NAMED[$m[2]]];

            return $m[1] === '==' ? $set : array_values(array_diff(self::ALL, $set));
        }

        return null;
    }

    /** @return list<string> */
    private static function split(string $expr, string $op): array
    {
        $parts = [];
        $depth = 0;
        $start = 0;
        $n = strlen($expr);
        for ($i = 0; $i < $n; $i++) {
            $ch = $expr[$i];
            if ($ch === '(' || $ch === '[') {
                $depth++;
            } elseif ($ch === ')' || $ch === ']') {
                $depth--;
            } elseif ($depth === 0 && substr($expr, $i, 2) === $op) {
                $parts[] = trim(substr($expr, $start, $i - $start));
                $start = $i + 2;
                $i++;
            }
        }
        $parts[] = trim(substr($expr, $start));

        return $parts;
    }

    private static function stripParens(string $expr): string
    {
        while ($expr !== '' && $expr[0] === '(' && Scanner::matchParen($expr, 0) === strlen($expr) - 1) {
            $expr = trim(substr($expr, 1, -1));
        }

        return $expr;
    }
}
