<?php

declare(strict_types=1);

namespace App\Tests\SharedKernel\Functional\Web;

class HomeTest extends AbstractWebTestCase
{
    public function testHome(): void
    {
        $this->client->request('GET', '/en/');

        $this->assertResponseIsSuccessful();
    }

    public function testMenuLinksToTheTwitchPages(): void
    {
        $this->client->request('GET', '/en/');

        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('href="/en/twitch/live"', $content);
        $this->assertStringContainsString('href="/en/twitch/channels"', $content);
    }
}
