<?php

declare(strict_types=1);

namespace Tests\Support;

use PDO;
use PDOStatement;
use PHPUnit\Framework\Assert;

final class DatabaseQuery
{
    public static function run(PDO $database, string $sql): PDOStatement
    {
        $statement = $database->query($sql);
        Assert::assertInstanceOf(PDOStatement::class, $statement, 'Test database query failed: ' . $sql);

        return $statement;
    }

    public static function fetchString(PDO $database, string $sql): string
    {
        $value = self::run($database, $sql)->fetchColumn();
        Assert::assertIsString($value);

        return $value;
    }
}
