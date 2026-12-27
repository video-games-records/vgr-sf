<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Presentation\Api\Controller\MiniGame;

use App\BoundedContext\VideoGamesRecords\Core\Application\Service\MiniGame\MiniGameRegistry;
use App\BoundedContext\VideoGamesRecords\Core\Application\Service\MiniGame\MiniGameTokenManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Exchanges the code received from the connect page for the token used to submit scores.
 */
class CreateToken extends AbstractController
{
    public function __construct(
        private readonly MiniGameRegistry $registry,
        private readonly MiniGameTokenManager $tokenManager,
    ) {
    }

    #[Route('/api/mini-games/{game}/token', name: 'vgr_api_mini_game_token', methods: ['POST'])]
    #[RateLimit('mini_game', key: new Expression('request.getClientIp() ?? "unknown"'))]
    public function __invoke(Request $request, string $game): JsonResponse
    {
        $miniGame = $this->registry->find($game) ?? throw $this->createNotFoundException('Mini-game not found');
        $payload = $request->getPayload();
        $user = $this->tokenManager->getUserFromCode($payload->getString('code'), $miniGame, $payload->getString('verifier'));

        if ($user === null) {
            return new JsonResponse(['error' => 'Invalid or expired code'], Response::HTTP_UNAUTHORIZED);
        }

        return new JsonResponse([
            'token' => $this->tokenManager->createAccessToken($user, $miniGame),
            'player' => $user->getUsername(),
        ]);
    }
}
