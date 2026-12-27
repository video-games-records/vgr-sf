<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Functional\MiniGame;

use App\BoundedContext\User\Domain\Entity\User;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerChart;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\PlayerChartStatusEnum;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\PlayerScoreBanEnum;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerRepository;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\ChartFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\ChartLibFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\ChartTypeFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Functional\Web\AbstractWebFunctionalTestCase;
use Doctrine\ORM\EntityManagerInterface;

class MiniGameTest extends AbstractWebFunctionalTestCase
{
    private const string GAME_URL = 'https://runner.example/';
    private const string STATE = 'state-0123456789abcdef';
    private const string VERIFIER = 'a-verifier-that-only-the-game-knows-0123456789';

    private int $chartId;
    private ?string $previousConfig;

    protected function setUp(): void
    {
        parent::setUp();

        $chart = ChartFactory::createOne();
        ChartLibFactory::createOne([
            'chart' => $chart,
            'type' => ChartTypeFactory::new()->withMask('30~:|2~.|2~')->orderAsc(),
        ]);
        $this->chartId = (int) $chart->getId();

        $previous = $_ENV['MINI_GAMES'] ?? null;
        $this->previousConfig = is_string($previous) ? $previous : null;
        $games = [];
        foreach (['runner', 'other'] as $id) {
            $games[$id] = ['name' => 'VGR Runner', 'url' => self::GAME_URL, 'charts' => ['1' => $this->chartId]];
        }
        $_ENV['MINI_GAMES'] = $_SERVER['MINI_GAMES'] = json_encode($games, JSON_THROW_ON_ERROR);

        // The registry reads the env var when the container is built
        self::ensureKernelShutdown();
        $this->client = static::createClient();
    }

    protected function tearDown(): void
    {
        if ($this->previousConfig === null) {
            unset($_ENV['MINI_GAMES'], $_SERVER['MINI_GAMES']);
        } else {
            $_ENV['MINI_GAMES'] = $_SERVER['MINI_GAMES'] = $this->previousConfig;
        }
        parent::tearDown();
    }

    public function testConnectPageRequiresLogin(): void
    {
        $this->client->request('GET', $this->connectUrl());

        $this->assertResponseRedirects();
        $this->assertStringContainsString('login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testUnknownGameAndMalformedRequestAreNotFound(): void
    {
        $this->client->loginUser($this->getPlayerUser(), 'user');

        $this->client->request('GET', str_replace('runner', 'unknown', $this->connectUrl()));
        $this->assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/en/mini-games/runner/connect');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testConnectWithoutCsrfTokenIsRefused(): void
    {
        $this->client->loginUser($this->getPlayerUser(), 'user');
        $this->client->request('POST', $this->connectUrl());

        $this->assertResponseStatusCodeSame(403);
    }

    public function testOnlyBetterTimesReplaceTheScore(): void
    {
        $token = $this->connect();

        $this->assertSame('saved', $this->submit($token, 6510));
        $this->assertSame('10510', ltrim($this->score()->getValuesAsString(), '0'));

        $this->assertSame('saved', $this->submit($token, 1284));
        $this->assertSame('1284', ltrim($this->score()->getValuesAsString(), '0'));

        $this->score()->setStatus(PlayerChartStatusEnum::PROVED);
        $this->entityManager()->flush();

        // A worse or equal time keeps the score and its proof
        $this->assertSame('kept', $this->submit($token, 1284));
        $this->assertSame('kept', $this->submit($token, 9000));
        $this->assertSame('1284', ltrim($this->score()->getValuesAsString(), '0'));
        $this->assertSame(PlayerChartStatusEnum::PROVED, $this->score()->getStatus());
    }

    public function testScoreUnderModerationIsLocked(): void
    {
        $token = $this->connect();
        $this->submit($token, 2000);
        $this->score()->setStatus(PlayerChartStatusEnum::UNPROVED);
        $this->entityManager()->flush();

        $this->assertSame('locked', $this->submit($token, 1000));
        $this->assertSame('2000', ltrim($this->score()->getValuesAsString(), '0'));
    }

    public function testCodeNeedsTheVerifierAndItsOwnGame(): void
    {
        $code = $this->authorize();

        $this->postJson('/api/mini-games/runner/token', ['code' => $code, 'verifier' => 'wrong']);
        $this->assertResponseStatusCodeSame(401);
        $this->postJson('/api/mini-games/other/token', ['code' => $code, 'verifier' => self::VERIFIER]);
        $this->assertResponseStatusCodeSame(401);
    }

    public function testTokenIsLimitedToItsGameAndToScores(): void
    {
        $token = $this->connect();
        $score = ['level' => 1, 'time' => 1000];

        $this->postJson('/api/mini-games/other/scores', $score, 'MiniGame ' . $token);
        $this->assertResponseStatusCodeSame(401);
        $this->postJson('/api/mini-games/runner/scores', $score, 'MiniGame ' . $token . 'x');
        $this->assertResponseStatusCodeSame(401);
        $this->postJson('/api/mini-games/runner/scores', $score, 'MiniGame ' . $this->authorize());
        $this->assertResponseStatusCodeSame(401);
        $this->postJson('/api/mini-games/runner/scores', $score);
        $this->assertResponseStatusCodeSame(401);

        // Not a JWT: the rest of the API refuses it (without the session cookie of the site, which a game never sends)
        $this->client->getCookieJar()->clear();
        $this->postJson('/api/player-charts/bulk-upsert', ['playerCharts' => []], 'Bearer ' . $token);
        $this->assertResponseStatusCodeSame(401);
    }

    public function testInvalidLevelOrTimeIsRefused(): void
    {
        $token = $this->connect();

        foreach ([['level' => 9, 'time' => 1000], ['level' => 1, 'time' => 0], ['level' => 1, 'time' => '1000'], []] as $body) {
            $this->postJson('/api/mini-games/runner/scores', $body, 'MiniGame ' . $token);
            $this->assertResponseStatusCodeSame(422);
        }
    }

    public function testBannedPlayerCannotSubmit(): void
    {
        $token = $this->connect();
        $this->player()->setScoreBan(PlayerScoreBanEnum::MANUAL);
        $this->entityManager()->flush();

        $this->postJson('/api/mini-games/runner/scores', ['level' => 1, 'time' => 1000], 'MiniGame ' . $token);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testChangingThePasswordOrDisablingTheAccountRevokesTheToken(): void
    {
        $token = $this->connect();
        $user = $this->user();
        $password = (string) $user->getPassword();

        $user->setPassword('another-hash');
        $this->entityManager()->flush();
        $this->postJson('/api/mini-games/runner/scores', ['level' => 1, 'time' => 1000], 'MiniGame ' . $token);
        $this->assertResponseStatusCodeSame(401);

        $this->user()->setPassword($password)->setEnabled(false);
        $this->entityManager()->flush();
        $this->postJson('/api/mini-games/runner/scores', ['level' => 1, 'time' => 1000], 'MiniGame ' . $token);
        $this->assertResponseStatusCodeSame(401);
    }

    private function connectUrl(): string
    {
        $challenge = rtrim(strtr(base64_encode(hash('sha256', self::VERIFIER, true)), '+/', '-_'), '=');

        return sprintf('/en/mini-games/runner/connect?state=%s&challenge=%s', self::STATE, $challenge);
    }

    /** Goes through the connect page and returns the code handed to the game. */
    private function authorize(): string
    {
        $this->client->loginUser($this->getPlayerUser(), 'user');
        $crawler = $this->client->request('GET', $this->connectUrl());
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('X-Frame-Options', 'DENY');

        $this->client->submit($crawler->filter('form[data-turbo="false"] button.btn-primary')->form());
        $location = (string) $this->client->getResponse()->headers->get('Location');
        $this->assertStringStartsWith(self::GAME_URL . '#', $location);

        parse_str(explode('#', $location, 2)[1], $fragment);
        $this->assertSame(self::STATE, $fragment['state'] ?? null);
        $this->assertIsString($fragment['code'] ?? null);

        return $fragment['code'];
    }

    private function connect(): string
    {
        $data = $this->postJson('/api/mini-games/runner/token', ['code' => $this->authorize(), 'verifier' => self::VERIFIER]);
        $this->assertResponseIsSuccessful();
        $this->assertSame($this->user()->getUsername(), $data['player'] ?? null);
        $this->assertIsString($data['token'] ?? null);

        return $data['token'];
    }

    private function submit(string $token, int $time): mixed
    {
        $data = $this->postJson('/api/mini-games/runner/scores', ['level' => 1, 'time' => $time], 'MiniGame ' . $token);
        $this->assertResponseIsSuccessful();

        return $data['result'] ?? null;
    }

    /**
     * @param array<string, mixed> $body
     * @return array<mixed>
     */
    private function postJson(string $url, array $body, ?string $authorization = null): array
    {
        $server = ['CONTENT_TYPE' => 'application/json'];
        if ($authorization !== null) {
            $server['HTTP_AUTHORIZATION'] = $authorization;
        }
        $this->client->request('POST', $url, server: $server, content: json_encode($body, JSON_THROW_ON_ERROR));
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return is_array($data) ? $data : [];
    }

    private function entityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        return $entityManager;
    }

    private function user(): User
    {
        $user = $this->entityManager()->find(User::class, $this->getPlayerUser()->getId());
        $this->assertInstanceOf(User::class, $user);

        return $user;
    }

    private function player(): Player
    {
        /** @var PlayerRepository $playerRepository */
        $playerRepository = static::getContainer()->get(PlayerRepository::class);
        $player = $playerRepository->getPlayerFromUser($this->user());
        $this->assertInstanceOf(Player::class, $player);

        return $player;
    }

    private function score(): PlayerChart
    {
        $this->entityManager()->clear();
        $score = $this->entityManager()->getRepository(PlayerChart::class)
            ->findOneBy(['player' => $this->player(), 'chart' => $this->chartId]);
        $this->assertInstanceOf(PlayerChart::class, $score);

        return $score;
    }
}
