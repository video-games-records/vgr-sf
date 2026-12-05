<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Presentation\Web\Controller\Admin;

use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Player\DeletePlayerScores;
use App\SharedKernel\Presentation\Form\DefaultForm;
use App\SharedKernel\Presentation\Web\Controller\Admin\AbstractCRUDController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Messenger\Monitor\Stamp\DescriptionStamp;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Dispatcher\RankingUpdateDispatcher;

/**
 * @extends AbstractCRUDController<Player>
 */
class PlayerAdminController extends AbstractCRUDController
{
    public function __construct(
        private readonly RankingUpdateDispatcher $rankingUpdateDispatcher,
        private readonly MessageBusInterface $bus,
    ) {
    }

    /**
     * @param int $id
     * @return RedirectResponse
     * @throws ExceptionInterface
     */
    public function majAction(int $id): RedirectResponse
    {
        /** @var Player $player */
        $player = $this->admin->getSubject();
        $this->rankingUpdateDispatcher->updatePlayerRankFromPlayer($player);
        $this->addFlash('sonata_flash_success', 'Player maj successfully');
        return new RedirectResponse($this->admin->generateUrl('list'));
    }

    /**
     * Super admin only: deletes all scores of the player asynchronously (see DeletePlayerScoresHandler).
     *
     * @throws ExceptionInterface
     */
    public function deleteScoresAction(int $id, Request $request): Response
    {
        /** @var Player $player */
        $player = $this->admin->getSubject();
        $showUrl = $this->admin->generateUrl('show', ['id' => $player->getId()]);

        if (!$this->isGranted(self::ROLE_SUPER_ADMIN)) {
            $this->addFlash('sonata_flash_error', $this->trans('player.delete_scores.flash.denied', [], 'VgrCoreAdmin'));
            return new RedirectResponse($showUrl);
        }

        $form = $this->createForm(DefaultForm::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->bus->dispatch(
                new DeletePlayerScores((int) $player->getId()),
                [new DescriptionStamp(sprintf('Delete scores of player [%d] (batch 1)', $player->getId()))]
            );
            $this->addFlash(
                'sonata_flash_success',
                $this->trans('player.delete_scores.flash.queued', ['%pseudo%' => $player->getPseudo()], 'VgrCoreAdmin')
            );
            return new RedirectResponse($showUrl);
        }

        return $this->render(
            '@VideoGamesRecordsCore/admin/form/form.default.html.twig',
            [
                'base_template' => '@SonataAdmin/standard_layout.html.twig',
                'admin' => $this->admin,
                'object' => $player,
                'form' => $form,
                'title' => $this->trans('player.delete_scores.confirm', [
                    '%pseudo%' => $player->getPseudo(),
                    '%count%' => $player->getNbChart(),
                ], 'VgrCoreAdmin'),
                'action' => 'edit'
            ]
        );
    }
}
