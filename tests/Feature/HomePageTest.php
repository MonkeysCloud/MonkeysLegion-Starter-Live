<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class HomePageTest extends FeatureTestCase
{
    #[Test]
    public function homePageLinksToWorkbenchAndQuickStart(): void
    {
        $response = $this->get('/');

        $this->assertStatus($response, 200);
        $this->assertResponseContains($response, '<title>MonkeysLegion Live — PHP-first starter</title>');
        $this->assertResponseContains($response, 'href="/live-demo"');
        $this->assertResponseContains($response, 'id="start"');
        $this->assertResponseContains($response, 'npm run build:live');
        self::assertStringNotContainsString('<script', (string) $response->getBody());
    }

    #[Test]
    public function aboutKeepsItsOwnPage(): void
    {
        $response = $this->get('/about');

        $this->assertStatus($response, 200);
        $this->assertResponseContains($response, '<title>About MonkeysLegion</title>');
    }

    #[Test]
    public function homePageReturnsHtml(): void
    {
        $response = $this->get('/');

        $this->assertStatus($response, 200);
        self::assertStringStartsWith('text/html', $response->getHeaderLine('Content-Type'));
    }
}
