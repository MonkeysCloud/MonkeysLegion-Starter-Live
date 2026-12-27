<?php
declare(strict_types=1);

use MonkeysLegion\Testing\Browser\Browser;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

[$script, $origin, $nodeProject] = $argv;
(new Browser($origin, stepTimeoutMs: 10_000, nodeProject: $nodeProject))
    ->visit('/live-demo')
    ->waitForVisible('#server-count:text-is("0")')
    ->click('button:text-is("Increment on the server")')
    ->waitForVisible('#server-count:text-is("1")')
    ->run();

echo "Testing browser smoke: Live server counter updated.\n";
