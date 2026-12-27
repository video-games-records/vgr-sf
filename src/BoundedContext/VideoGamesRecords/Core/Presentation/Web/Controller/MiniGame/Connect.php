<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Presentation\Web\Controller\MiniGame;

use App\BoundedContext\User\Domain\Entity\User;
use App\BoundedContext\VideoGamesRecords\Core\Application\Service\MiniGame\MiniGameRegistry;
use App\BoundedContext\VideoGamesRecords\Core\Application\Service\MiniGame\MiniGameTokenManager;
use App\SharedKernel\Presentation\Web\Controller\AbstractLocalizedController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Asks the player to let a mini-game submit scores, then sends them back to it with a one-minute code.
 */
#[Route('/{_locale}', requirements: ['_locale' => 'en|fr|de|it|ja|es|pt_BR|zh_CN'], defaults: ['_locale' => 'en'])]
#[IsGranted('PLAYER_SUBMIT_SCORE')]
class Connect extends AbstractLocalizedController
{
    public function __construct(
        private readonly MiniGameRegistry $registry,
        private readonly MiniGameTokenManager $tokenManager,
    ) {
    }

    #[Route('/mini-games/{game}/connect', name: 'vgr_mini_game_connect', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, string $game, #[CurrentUser] User $user): Response
    {
        $miniGame = $this->registry->find($game) ?? throw $this->createNotFoundException('Mini-game not found');
        $state = $request->query->getString('state');
        $challenge = $request->query->getString('challenge');

        if (preg_match('/^[\w-]{16,128}$/', $state) !== 1 || preg_match('/^[\w-]{43}$/', $challenge) !== 1) {
            throw $this->createNotFoundException('Invalid connection request');
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('mini_game_connect', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token.');
            }

            // In the fragment, so the code never reaches a server log. The address comes from the configuration only.
            return new RedirectResponse($miniGame->url . '#' . http_build_query([
                'code' => $this->tokenManager->createCode($user, $miniGame, $challenge),
                'state' => $state,
            ]));
        }

        $response = $this->render('@VideoGamesRecordsCore/mini_game/connect.html.twig', ['miniGame' => $miniGame]);
        // Keeps another site from framing the page to steal the click
        $response->headers->set('X-Frame-Options', 'DENY');

        return $response;
    }
}
