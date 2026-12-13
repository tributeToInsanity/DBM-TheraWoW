<?php

declare(strict_types=1);

namespace AcExtract\Cpp;

/** Thrown when an expression cannot be reduced to a duration at extraction time. */
final class Unresolved extends \RuntimeException
{
}
