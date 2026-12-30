<?php

declare(strict_types=1);

/**
 * MonKeysLegion Framework — Pest PHP Bootstrap
 *
 * Pest loads this file automatically when installed. PHPUnit does not need it.
 *
 * Usage in tests/Pest.php:
 *   <?php
 *   declare(strict_types=1);
 *
 *   uses(\MonkeysLegion\Testing\TestCase::class);
 *   uses(\MonkeysLegion\Testing\PestAdapter::class);
 *   uses(\MonkeysLegion\Testing\Concerns\RefreshDatabase::class);
 *   uses(\MonkeysLegion\Testing\Concerns\InteractsWithDatabase::class);
 *   uses(\MonkeysLegion\Testing\Concerns\FakesServices::class);
 *
 *   // Architecture testing
 *   arch('it uses strict types in all PHP files')
 *       ->expect('App\\')
 *       ->toUseStrictTypes();
 *
 *   arch('controllers are final')
 *       ->expect('App\\Controller\\')
 *       ->toBeFinal();
 *
 *   arch('entities use strict types')
 *       ->expect('App\\Entity\\')
 *       ->toUseStrictTypes();
 *
 *   // Example test
 *   it('can get homepage', function () {
 *       $this->get('/')->assertOk();
 *   });
 */

use MonkeysLegion\Testing\Fakes\EventFake;
use MonkeysLegion\Testing\Fakes\MailFake;
use MonkeysLegion\Testing\Fakes\QueueFake;

// Register global helpers only when Pest's test API is available.
if (!function_exists('test')) {
    return;
}

/** @internal Invoke a FakesServices method through Pest's active-test proxy. */
function starterLivePestFake(string $method): mixed
{
    if (!function_exists('test')) {
        throw new LogicException('This helper requires Pest.');
    }

    $call = [test(), $method];
    if (!is_callable($call)) {
        throw new LogicException('Run this helper from an active Pest test using FakesServices.');
    }

    return $call();
}

if (!function_exists('fakeQueue')) {
    function fakeQueue(): QueueFake
    {
        $fake = starterLivePestFake(__FUNCTION__);
        return $fake instanceof QueueFake ? $fake : throw new LogicException('Expected a QueueFake.');
    }
}

if (!function_exists('fakeMail')) {
    function fakeMail(): MailFake
    {
        $fake = starterLivePestFake(__FUNCTION__);
        return $fake instanceof MailFake ? $fake : throw new LogicException('Expected a MailFake.');
    }
}

if (!function_exists('fakeEvents')) {
    function fakeEvents(): EventFake
    {
        $fake = starterLivePestFake(__FUNCTION__);
        return $fake instanceof EventFake ? $fake : throw new LogicException('Expected an EventFake.');
    }
}
