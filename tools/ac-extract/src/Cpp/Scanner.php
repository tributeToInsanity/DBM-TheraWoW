<?php

declare(strict_types=1);

namespace AcExtract\Cpp;

/**
 * Splits a masked C++ source into statements ("segments") and tracks, for each
 * one, the enclosing class, function, lambda, case labels and if-conditions.
 *
 * This is not a C++ parser. It follows braces and parentheses, classifies the
 * text in front of every opening brace and strips `case X:` labels and
 * brace-less `if (...)` prefixes from statements. That is enough to answer
 * "in which event case and under which conditions is this call made?".
 */
final class Scanner
{
    /** @var list<Block> */
    public array $blocks = [];

    /** @var list<Segment> */
    public array $segments = [];

    private const GUARD = '/Heroic|25Man|10Man|Difficulty|Health(Below|Above)?Pct/';

    private const CONTROL = '/^(else\s+if|if|else|for|while|switch|do|try|catch)\b/';

    public function __construct(private readonly Source $source)
    {
        $this->scan();
    }

    private function scan(): void
    {
        $masked = $this->source->masked;
        $n = strlen($masked);

        $root = new Block(0, null, 'root', '', 0, 1);
        $this->blocks[] = $root;
        $current = $root;

        /** @var list<string|Block> $stack delimiter stack: '(' , '[' , 'init' or a Block */
        $stack = [];
        $segStart = 0;
        $pendingLambda = null; // lambda block that just closed, to receive trailing call arguments

        for ($i = 0; $i < $n; $i++) {
            $c = $masked[$i];
            if ($c !== '{' && $c !== '}' && $c !== ';' && $c !== '(' && $c !== ')' && $c !== '[' && $c !== ']') {
                continue;
            }
            $top = $stack ? $stack[count($stack) - 1] : null;

            switch ($c) {
                case '(':
                case '[':
                    $stack[] = $c;
                    break;

                case ')':
                case ']':
                    if ($top === '(' || $top === '[') {
                        array_pop($stack);
                    }
                    break;

                case ';':
                    if ($top === null || $top instanceof Block) {
                        $this->finishSegment($segStart, $i, $current, null, $pendingLambda);
                        $pendingLambda = null;
                        $segStart = $i + 1;
                    }
                    break;

                case '{':
                    $header = trim(substr($masked, $segStart, $i - $segStart));
                    $insideParens = $top === '(' || $top === '[';
                    $isLambda = (bool) preg_match('/\]\s*(\([^()]*\))?\s*(mutable\s*)?(->\s*[\w:<>\s\*&]+)?$/', $header);
                    $isInit = !$isLambda && ($insideParens
                        || $top === 'init'
                        || preg_match('/(=|,|\breturn|\benum\b[^;{}()]*)$/', $header)
                        || preg_match('/^(typedef\s+)?enum\b/', $header));
                    if ($isInit) {
                        $stack[] = 'init';
                        break;
                    }
                    $block = new Block(count($this->blocks), $current, 'plain', '', $i, $this->source->lineAt($i));
                    $this->blocks[] = $block;
                    $this->finishSegment($segStart, $i, $current, $block, $pendingLambda);
                    $pendingLambda = null;
                    if ($isLambda) {
                        $block->kind = 'lambda';
                    }
                    $stack[] = $block;
                    $current = $block;
                    $segStart = $i + 1;
                    break;

                case '}':
                    if ($top === 'init') {
                        array_pop($stack);
                        break;
                    }
                    // Unwind stray parentheses left open by unbalanced code.
                    while ($stack && !($stack[count($stack) - 1] instanceof Block)) {
                        array_pop($stack);
                    }
                    if (!$stack) {
                        $segStart = $i + 1;
                        break;
                    }
                    /** @var Block $closing */
                    $closing = array_pop($stack);
                    $closing->end = $i;
                    $current = $closing->parent ?? $root;
                    if ($closing->kind === 'control' && $closing->ownCondition !== null
                        && ($closing->name === 'if' || $closing->name === 'else if')
                        && ($closing->terminal === 'break' || ($closing->terminal !== null && preg_match(self::GUARD, $closing->ownCondition)))) {
                        // "if (c) { ...; break; } rest": rest runs only when c was false.
                        $current->guards[] = self::negate($closing->ownCondition);
                    }
                    // A nested block is a statement of its parent: it ends any "last statement was break" state.
                    $current->terminal = null;
                    $pendingLambda = $closing->kind === 'lambda' ? $closing : null;
                    $segStart = $i + 1;
                    break;
            }
        }
        $root->end = $n;
    }

    private function finishSegment(int $start, int $end, Block $block, ?Block $opens, ?Block $afterLambda): void
    {
        $masked = substr($this->source->masked, $start, $end - $start);
        $lead = strlen($masked) - strlen(ltrim($masked));
        $offset = $start + $lead;
        $masked = trim($masked);
        if ($masked === '') {
            return;
        }
        $raw = trim(substr($this->source->raw, $start, $end - $start));

        // Text that follows a lambda body inside the same call: ", 10s, 15s)".
        if ($afterLambda !== null && ($masked[0] === ',' || $masked[0] === ')')) {
            $afterLambda->tail = $raw;
            if (preg_match('/^[\s,)]*$/', $masked)) {
                return;
            }
        }

        $inline = [];
        $consumed = 0;

        // 1. case labels
        while (preg_match('/^(?:case\s+((?:[^:?]|::)+?)|default)\s*:(?!:)\s*/', substr($masked, $consumed), $m)) {
            $label = isset($m[1]) && $m[1] !== '' ? trim($m[1]) : 'default';
            if ($block->lastWasLabel) {
                $block->labels[] = $label;
            } else {
                $block->labels = [$label];
                $block->guards = [];
            }
            $block->lastWasLabel = true;
            $consumed += strlen($m[0]);
        }
        $rest = substr($masked, $consumed);
        if ($rest === '' && $opens === null) {
            return;
        }
        if ($rest !== '' || $opens !== null) {
            $block->lastWasLabel = false;
        }

        // 2. control prefixes: block headers and brace-less single statements
        $headerKind = null;
        $branchPrefix = false;
        while (preg_match(self::CONTROL, $rest, $m)) {
            $keyword = preg_replace('/\s+/', ' ', $m[1]);
            $after = ltrim(substr($rest, strlen($m[0])));
            $cond = null;
            if ($after !== '' && $after[0] === '(' && $keyword !== 'else' && $keyword !== 'do' && $keyword !== 'try') {
                $close = self::matchParen($after, 0);
                if ($close === null) {
                    break;
                }
                $condOffset = $offset + $consumed + (strlen($rest) - strlen($after)) + 1;
                $cond = self::normalize(substr($this->source->raw, $condOffset, $close - 1));
                $after = ltrim(substr($after, $close + 1));
            }
            $conds = $this->branchConditions($block, $keyword, $cond);
            if ($after === '') {
                // Header of a braced block (or an empty statement).
                $headerKind = $keyword;
                if ($opens !== null) {
                    $opens->kind = 'control';
                    $opens->name = $keyword;
                    $opens->conditions = $conds;
                    $opens->ownCondition = $cond;
                    if ($keyword === 'switch') {
                        $opens->switchExpr = $cond;
                    }
                }
                $rest = '';
                break;
            }
            foreach ($conds as $c) {
                $inline[] = $c;
            }
            $branchPrefix = $branchPrefix || $keyword === 'if' || $keyword === 'else if' || $keyword === 'else';
            $consumed += strlen($rest) - strlen($after);
            $rest = $after;
        }

        if ($rest === '' && $headerKind !== null) {
            return;
        }
        if ($headerKind === null && !$branchPrefix) {
            // Any other statement ends an if/else chain in this block.
            $block->ifChain = [];
        }

        if ($opens !== null && $opens->kind === 'plain') {
            $this->classifyBlock($opens, $rest);
        }
        // "if (!IsHeroic()) return;" makes everything after it in this block heroic-only.
        // A break always counts (it is local to one switch case). For return and continue
        // only difficulty and health checks are tracked: "if (!UpdateVictim()) return;"
        // would otherwise end up as a condition on every statement of the function.
        if ($opens === null && count($inline) === 1 && $block->ifChain === [$inline[0]]
            && ($rest === 'break' || (preg_match('/^(return\b.*|continue)$/s', $rest) && preg_match(self::GUARD, $inline[0])))) {
            $guard = self::negate($inline[0]);
            $segStart = $offset + $consumed;
            $this->segments[] = new Segment(substr($this->source->raw, $segStart, strlen($rest)), $rest, $segStart, $this->source->lineAt($segStart), $block, null, $inline);
            $block->guards[] = $guard;

            return;
        }

        if ($opens === null) {
            $block->terminal = $inline === [] && preg_match('/^(return|break|continue)\b/', $rest, $tm) ? $tm[1] : null;
        }

        $segStart = $offset + $consumed;
        $length = strlen($rest);
        if ($opens !== null) {
            $opens->header = self::normalize(substr($this->source->raw, $segStart, $length));
        }

        $segment = new Segment(
            substr($this->source->raw, $segStart, $length),
            $rest,
            $segStart,
            $this->source->lineAt($segStart),
            $block,
            $opens,
            $inline,
        );
        $this->segments[] = $segment;
    }

    /**
     * Conditions that hold inside the branch introduced by $keyword, and
     * bookkeeping of the if/else chain in the parent block.
     *
     * @return list<string>
     */
    private function branchConditions(Block $parent, string $keyword, ?string $cond): array
    {
        switch ($keyword) {
            case 'if':
                $parent->ifChain = [$cond ?? '?'];

                return [$cond ?? '?'];
            case 'else if':
                $conds = array_map(static fn (string $c): string => self::negate($c), $parent->ifChain);
                $conds[] = $cond ?? '?';
                $parent->ifChain[] = $cond ?? '?';

                return $conds;
            case 'else':
                $conds = array_map(static fn (string $c): string => self::negate($c), $parent->ifChain);
                $parent->ifChain = [];

                return $conds;
            default:
                return [];
        }
    }

    public static function negate(string $cond): string
    {
        $cond = trim($cond);
        // A plain call chain such as IsHeroic() or me->GetMap()->Is25ManRaid().
        $chain = '[\w:]+(?:\([^()]*\))?(?:(?:\.|->)\w+(?:\([^()]*\))?)*';
        if (preg_match('/^!\s*(' . $chain . ')$/', $cond, $m)) {
            return $m[1];
        }
        if (preg_match('/^' . $chain . '$/', $cond)) {
            return '!' . $cond;
        }
        if (preg_match('/^!\s*\((.*)\)$/s', $cond, $m) && self::matchParen($cond, strpos($cond, '(')) === strlen($cond) - 1) {
            return trim($m[1]);
        }
        if (preg_match('/^!\s*(.+)$/s', $cond, $m) && self::isPrimary($m[1])) {
            return $m[1];
        }
        if (self::isPrimary($cond)) {
            return '!' . $cond;
        }

        return '!(' . $cond . ')';
    }

    /** A call chain with arbitrary arguments and no operator outside of parentheses: a->b(c, d(e))->f(). */
    private static function isPrimary(string $expr): bool
    {
        $depth = 0;
        $n = strlen($expr);
        for ($i = 0; $i < $n; $i++) {
            $c = $expr[$i];
            if ($c === '(' || $c === '[') {
                $depth++;
            } elseif ($c === ')' || $c === ']') {
                if (--$depth < 0) {
                    return false;
                }
            } elseif ($depth === 0 && !ctype_alnum($c) && $c !== '_' && $c !== ':' && $c !== '.'
                && !($c === '-' && ($expr[$i + 1] ?? '') === '>') && !($c === '>' && $i > 0 && $expr[$i - 1] === '-')) {
                return false;
            }
        }

        return $depth === 0 && $n > 0 && (ctype_alpha($expr[0]) || $expr[0] === '_');
    }

    private function classifyBlock(Block $block, string $header): void
    {
        $header = trim(preg_replace('/\s+/', ' ', $header) ?? $header);
        if ($block->kind === 'lambda') {
            return;
        }
        if (preg_match('/^(?:template\s*<[^{}]*>\s*)?(?:class|struct)\s+(?:\w+\s+)*?(\w+)\s*(?:final\s*)?(?::\s*(?:public|protected|private)?\s*([\w:]+))?/', $header, $m)
            && !str_contains(explode(':', $header)[0], '(')) {
            $block->kind = 'class';
            $block->name = $m[1];
            $block->base = $m[2] ?? null;

            return;
        }
        if (preg_match('/^namespace\b\s*(\w*)/', $header, $m)) {
            $block->kind = 'namespace';
            $block->name = $m[1];

            return;
        }
        $paren = strpos($header, '(');
        if ($paren !== false && preg_match('/([~\w]+(?:::[~\w]+)*)\s*$/', substr($header, 0, $paren), $m)) {
            $name = $m[1];
            if (!preg_match(self::CONTROL, $name)) {
                $block->kind = 'function';
                $block->name = str_contains($name, '::') ? substr($name, strrpos($name, '::') + 2) : $name;
                if (str_contains($name, '::')) {
                    $block->ownerClass = substr($name, 0, strrpos($name, '::'));
                }
            }
        }
    }

    /** Index of the parenthesis closing the one at $open, or null. */
    public static function matchParen(string $masked, int $open): ?int
    {
        $depth = 0;
        $n = strlen($masked);
        for ($i = $open; $i < $n; $i++) {
            $c = $masked[$i];
            if ($c === '(') {
                $depth++;
            } elseif ($c === ')') {
                if (--$depth === 0) {
                    return $i;
                }
            }
        }

        return null;
    }

    public static function normalize(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', $text) ?? $text);
    }
}
