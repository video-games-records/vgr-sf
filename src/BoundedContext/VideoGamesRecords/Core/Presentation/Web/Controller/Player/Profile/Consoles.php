<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Presentation\Web\Controller\Player\Profile;

use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerConsoleRepository;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/{_locale}', requirements: ['_locale' => 'en|fr|de|it|ja|es|pt_BR|zh_CN'], defaults: ['_locale' => 'en'])]
class Consoles extends AbstractProfileController
{
    #[Route('/player/{id}-{slug}/consoles', name: 'vgr_player_profile_consoles', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function __invoke(int $id, string $slug, PlayerConsoleRepository $playerConsoleRepository): Response
    {
        $player = $this->getPlayer($id, $slug);

        return $this->render('@VideoGamesRecordsCore/player/profile/consoles.html.twig', [
            'player' => $player,
            'consoles' => $playerConsoleRepository->findByPlayer($player),
            'current_tab' => 'consoles',
        ]);
    }
}
