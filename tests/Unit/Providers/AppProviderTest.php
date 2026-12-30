<?php

declare(strict_types=1);

namespace Tests\Unit\Providers;

use App\Providers\AppProvider;
use MonkeysLegion\Core\Attribute\Provider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AppProvider::class)]
final class AppProviderTest extends TestCase
{
    #[Test]
    public function getDefinitionsReturnsNoBindingsByDefault(): void
    {
        $provider = new AppProvider();
        $definitions = $provider->getDefinitions();

        $this->assertSame([], $definitions);
    }

    #[Test]
    public function hasProviderAttribute(): void
    {
        $ref = new \ReflectionClass(AppProvider::class);
        $attributes = $ref->getAttributes(Provider::class);

        $this->assertCount(1, $attributes);
        $this->assertInstanceOf(Provider::class, $attributes[0]->newInstance());
    }

    #[Test]
    public function canBeInstantiated(): void
    {
        $provider = new AppProvider();

        $this->assertInstanceOf(AppProvider::class, $provider);
    }
}
