<?php

declare(strict_types=1);

namespace AcExtract\Cpp;

/**
 * One statement (or block header) with the context it executes in.
 * Context is captured when the segment is created because case labels change
 * while the scanner walks through a switch block.
 */
final class Segment
{
    public readonly ?string $class;
    public readonly ?string $classBase;
    public readonly ?string $function;
    public readonly bool $inLambda;

    /** @var list<string> labels of the innermost switch case */
    public readonly array $caseLabels;

    /** @var list<list<string>> labels of every enclosing switch, outermost first */
    public readonly array $caseStack;

    /** @var list<string> switch expressions matching $caseStack */
    public readonly array $switchStack;

    /** @var list<string> */
    public readonly array $conditions;

    /**
     * $raw and $masked have the same length and the same offsets, so a position
     * found in the masked text can be used to cut the raw text.
     *
     * @param list<string> $inlineConditions conditions from brace-less if/else prefixes
     */
    public function __construct(
        public readonly string $raw,
        public readonly string $masked,
        public readonly int $offset,
        public readonly int $line,
        public readonly Block $block,
        public readonly ?Block $opens,
        array $inlineConditions,
    ) {
        $class = null;
        $classBase = null;
        $function = null;
        $inLambda = false;
        $conditions = [];
        $caseStack = [];
        $switchStack = [];
        for ($b = $block; $b !== null; $b = $b->parent) {
            foreach (array_reverse($b->guards) as $c) {
                array_unshift($conditions, $c);
            }
            if ($b->kind === 'control') {
                foreach (array_reverse($b->conditions) as $c) {
                    array_unshift($conditions, $c);
                }
                if ($b->name === 'switch') {
                    array_unshift($caseStack, $b->labels);
                    array_unshift($switchStack, $b->switchExpr ?? '');
                }
            } elseif ($b->kind === 'lambda') {
                $inLambda = true;
            } elseif ($b->kind === 'function' && $function === null) {
                $function = $b->name;
                if ($class === null && $b->ownerClass !== null) {
                    $class = $b->ownerClass;
                }
            } elseif ($b->kind === 'class' && $class === null) {
                $class = $b->name;
                $classBase = $b->base;
            }
        }
        foreach ($inlineConditions as $c) {
            $conditions[] = $c;
        }
        $this->class = $class;
        $this->classBase = $classBase;
        $this->function = $function;
        $this->inLambda = $inLambda;
        $this->conditions = array_values(array_unique($conditions));
        $this->caseStack = $caseStack;
        $this->switchStack = $switchStack;
        $this->caseLabels = $caseStack ? $caseStack[count($caseStack) - 1] : [];
    }
}
