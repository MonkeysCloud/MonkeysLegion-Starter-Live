<?php

declare(strict_types=1);

use MonkeysLegion\Testing\Browser\Browser;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$origin = $argv[1] ?? null;
$nodeProject = $argv[2] ?? null;
if (!is_string($origin) || !is_string($nodeProject)) {
    throw new InvalidArgumentException('Usage: php tests/Browser/testing-smoke.php <origin> <node-project>');
}

(new Browser($origin, stepTimeoutMs: 10_000, nodeProject: $nodeProject))
    ->visit('/live-demo')
    ->waitForVisible('#server-count:text-is("0")')
    ->click('button:text-is("Increment on the server")')
    ->waitForVisible('#server-count:text-is("1")')
    ->run();

echo "Testing browser smoke: Live server counter updated.\n";
