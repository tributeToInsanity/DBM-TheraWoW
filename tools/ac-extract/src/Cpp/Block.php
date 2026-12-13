<?php

declare(strict_types=1);

namespace AcExtract\Cpp;

/** A braced region of the source: class, function, lambda, control block or plain scope. */
final class Block
{
    public ?int $end = null;
    public ?string $base = null;
    public ?string $ownerClass = null;
    public ?string $switchExpr = null;
    public string $header = '';

    /** Text after a lambda body up to the end of the statement, e.g. ", 10s, 15s)". */
    public ?string $tail = null;

    /** @var list<string> conditions that hold inside this block (from its own if/else header) */
    public array $conditions = [];

    /** @var list<string> case labels currently active in this (switch) block while scanning */
    public array $labels = [];
    public bool $lastWasLabel = false;

    /** @var list<string> conditions established by early returns ("if (!x) return;") so far */
    public array $guards = [];

    /** The block's own if / else-if condition, without the negated conditions of earlier branches. */
    public ?string $ownCondition = null;

    /** "break", "return" or "continue" while that is the last statement seen in this block, else null. */
    public ?string $terminal = null;

    /** @var list<string> conditions of the if/else chain currently open in this block */
    public array $ifChain = [];

    public function __construct(
        public readonly int $id,
        public readonly ?Block $parent,
        public string $kind,
        public string $name,
        public readonly int $start,
        public readonly int $line,
    ) {
    }
}
