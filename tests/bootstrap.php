<?php

declare(strict_types=1);

$loader = require is_file(__DIR__.'/../vendor/autoload.php') ? __DIR__.'/../vendor/autoload.php' : __DIR__.'/../../../vendor/autoload.php';
$loader->addPsr4('Survos\\AgentConsoleBundle\\', __DIR__.'/../src', true);
if (is_dir(__DIR__.'/../../../lib/a2ui/src')) {
    $loader->addPsr4('Survos\\A2ui\\', __DIR__.'/../../../lib/a2ui/src', true);
}
