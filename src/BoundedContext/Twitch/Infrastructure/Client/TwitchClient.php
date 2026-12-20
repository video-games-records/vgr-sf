<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Infrastructure\Client;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Twitch Helix API, with an app access token (client credentials).
 */
class TwitchClient
{
    private const string TOKEN_URL = 'https://id.twitch.tv/oauth2/token';
    private const string STREAMS_URL = 'https://api.twitch.tv/helix/streams';
    /** The Helix API accepts at most 100 user_login per request. */
    private const int LOGINS_PER_REQUEST = 100;

    private ?string $accessToken = null;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $clientId,
        private readonly string $clientSecret,
    ) {
    }

    /**
     * The streams currently live among the given channel logins.
     *
     * @param list<string> $logins
     * @return list<array<string, mixed>> the Helix stream objects
     */
    public function getLiveStreams(array $logins): array
    {
        $streams = [];
        foreach (array_chunk($logins, self::LOGINS_PER_REQUEST) as $chunk) {
            $query = implode('&', array_map(
                static fn(string $login): string => 'user_login=' . rawurlencode($login),
                $chunk
            ));
            $data = $this->get(self::STREAMS_URL . '?first=' . self::LOGINS_PER_REQUEST . '&' . $query);
            /** @var list<array<string, mixed>> $page */
            $page = $data['data'] ?? [];
            array_push($streams, ...$page);
        }

        return $streams;
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $url): array
    {
        $response = $this->httpClient->request('GET', $url, ['headers' => $this->headers()]);

        // The app token expired or was revoked: get a new one and retry once.
        if ($response->getStatusCode() === Response::HTTP_UNAUTHORIZED) {
            $this->accessToken = null;
            $response = $this->httpClient->request('GET', $url, ['headers' => $this->headers()]);
        }

        return $response->toArray();
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'Client-Id' => $this->clientId,
            'Authorization' => 'Bearer ' . $this->accessToken(),
        ];
    }

    private function accessToken(): string
    {
        if ($this->accessToken === null) {
            $data = $this->httpClient->request('POST', self::TOKEN_URL, [
                'body' => [
                    'client_id' => $this->clientId,
                    'client_secret' => $this->clientSecret,
                    'grant_type' => 'client_credentials',
                ],
            ])->toArray();

            $token = $data['access_token'] ?? null;
            if (!is_string($token) || $token === '') {
                throw new \RuntimeException('Twitch did not return an access token.');
            }
            $this->accessToken = $token;
        }

        return $this->accessToken;
    }
}
