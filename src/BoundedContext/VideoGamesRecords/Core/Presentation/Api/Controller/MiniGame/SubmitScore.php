<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Presentation\Api\Controller\MiniGame;

use App\BoundedContext\VideoGamesRecords\Core\Application\Service\MiniGame\MiniGameRegistry;
use App\BoundedContext\VideoGamesRecords\Core\Application\Service\MiniGame\MiniGameScoreService;
use App\BoundedContext\VideoGamesRecords\Core\Application\Service\MiniGame\MiniGameTokenManager;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\DataTransformer\UserToPlayerTransformer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Receives a time from a mini-game: {"level": 1, "time": 1284}, time in hundredths of a second.
 */
class SubmitScore extends AbstractController
{
    private const string AUTH_SCHEME = 'MiniGame ';
    private const int MAX_TIME = 360000; // one hour

    public function __construct(
        private readonly MiniGameRegistry $registry,
        private readonly MiniGameTokenManager $tokenManager,
        private readonly MiniGameScoreService $scoreService,
        private readonly UserToPlayerTransformer $userToPlayerTransformer,
    ) {
    }

    #[Route('/api/mini-games/{game}/scores', name: 'vgr_api_mini_game_score', methods: ['POST'])]
    #[RateLimit('mini_game', key: new Expression('request.getClientIp() ?? "unknown"'))]
    public function __invoke(Request $request, string $game): JsonResponse
    {
        $miniGame = $this->registry->find($game) ?? throw $this->createNotFoundException('Mini-game not found');

        // Own scheme: the JWT firewall only looks at "Bearer"
        $authorization = $request->headers->get('Authorization') ?? '';
        $user = str_starts_with($authorization, self::AUTH_SCHEME)
            ? $this->tokenManager->getUserFromAccessToken(substr($authorization, strlen(self::AUTH_SCHEME)), $miniGame)
            : null;

        if ($user === null) {
            return new JsonResponse(['error' => 'Invalid or expired token'], Response::HTTP_UNAUTHORIZED);
        }

        $player = $this->userToPlayerTransformer->transform($user);

        if ($player === null || !$player->canSubmitScores()) {
            return new JsonResponse(['error' => 'This player cannot submit scores'], Response::HTTP_FORBIDDEN);
        }

        $payload = $request->toArray();
        $level = $payload['level'] ?? null;
        $time = $payload['time'] ?? null;
        $chartId = is_int($level) ? $miniGame->charts[$level] ?? null : null;

        if ($chartId === null || !is_int($time) || $time <= 0 || $time > self::MAX_TIME) {
            return new JsonResponse(['error' => 'Invalid level or time'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new JsonResponse(['result' => $this->scoreService->submit($player, $chartId, $time)->value]);
    }
}
