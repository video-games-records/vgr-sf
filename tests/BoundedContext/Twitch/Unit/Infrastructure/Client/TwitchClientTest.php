<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\Twitch\Unit\Infrastructure\Client;

use App\BoundedContext\Twitch\Infrastructure\Client\TwitchClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

class TwitchClientTest extends TestCase
{
    public function testFetchesATokenThenTheLiveStreamsOfTheLogins(): void
    {
        $requests = [];
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options) use (&$requests) {
            $requests[] = [$method, $url, $options];

            return str_contains($url, 'oauth2/token')
                ? new JsonMockResponse(['access_token' => 'token-1'])
                : new JsonMockResponse(['data' => [['id' => '1', 'user_login' => 'foo']]]);
        });

        $streams = (new TwitchClient($httpClient, 'client-id', 'secret'))->getLiveStreams(['foo', 'bar baz']);

        $this->assertSame([['id' => '1', 'user_login' => 'foo']], $streams);
        $this->assertCount(2, $requests);
        $this->assertSame('POST', $requests[0][0]);
        $this->assertSame(
            'https://api.twitch.tv/helix/streams?first=100&user_login=foo&user_login=bar%20baz',
            $requests[1][1]
        );
        $this->assertContains('Client-Id: client-id', $requests[1][2]['headers']);
        $this->assertContains('Authorization: Bearer token-1', $requests[1][2]['headers']);
    }

    public function testSplitsTheLoginsByHundred(): void
    {
        $streamRequests = 0;
        $httpClient = new MockHttpClient(function (string $method, string $url) use (&$streamRequests) {
            if (str_contains($url, 'oauth2/token')) {
                return new JsonMockResponse(['access_token' => 'token']);
            }
            $streamRequests++;

            return new JsonMockResponse(['data' => [['id' => (string) $streamRequests]]]);
        });
        $logins = array_map(static fn(int $i): string => 'channel' . $i, range(1, 150));

        $streams = (new TwitchClient($httpClient, 'client-id', 'secret'))->getLiveStreams($logins);

        $this->assertSame(2, $streamRequests);
        $this->assertSame([['id' => '1'], ['id' => '2']], $streams);
    }

    public function testGetsANewTokenOnceWhenTheTokenIsRejected(): void
    {
        $httpClient = new MockHttpClient([
            new JsonMockResponse(['access_token' => 'expired']),
            new MockResponse('', ['http_code' => 401]),
            new JsonMockResponse(['access_token' => 'fresh']),
            new JsonMockResponse(['data' => []]),
        ]);

        $streams = (new TwitchClient($httpClient, 'client-id', 'secret'))->getLiveStreams(['foo']);

        $this->assertSame([], $streams);
        $this->assertSame(4, $httpClient->getRequestsCount());
    }

    public function testFailsWithoutAccessToken(): void
    {
        $httpClient = new MockHttpClient([new JsonMockResponse(['message' => 'invalid client'])]);

        $this->expectException(\RuntimeException::class);
        (new TwitchClient($httpClient, 'client-id', 'secret'))->getLiveStreams(['foo']);
    }
}
