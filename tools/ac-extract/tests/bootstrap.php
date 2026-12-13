<?php

declare(strict_types=1);

// PHPUnit comes from Composer; the tool itself runs on its own autoloader.
if (is_file(__DIR__ . '/../vendor/autoload.php')) {
    require __DIR__ . '/../vendor/autoload.php';
} else {
    require __DIR__ . '/../src/autoload.php';
}
require_once __DIR__ . '/Support/DbcBuilder.php';
require_once __DIR__ . '/Support/Workspace.php';
