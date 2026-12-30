<?php

declare(strict_types=1);

use MonkeysLegion\Database\Contracts\ConnectionInterface;
use MonkeysLegion\Database\Types\DatabaseDriver;
use MonkeysLegion\DI\Container;

$container = require dirname(__DIR__) . '/bootstrap.php';
if (!$container instanceof Container) {
    throw new RuntimeException('Application bootstrap did not return a container.');
}

$connection = $container->get(ConnectionInterface::class);
if (!$connection instanceof ConnectionInterface) {
    throw new RuntimeException('The default database connection is not configured.');
}

$sql = match ($connection->getDriver()) {
    DatabaseDriver::SQLite => 'SELECT sqlite_version()',
    DatabaseDriver::MySQL, DatabaseDriver::PostgreSQL => 'SELECT VERSION()',
};

print_r($connection->query($sql)->fetchAll());
