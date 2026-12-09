<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Presentation\Web\Controller\Admin;

use App\SharedKernel\Domain\Exception\PictureAlreadyExistsException;
use App\SharedKernel\Presentation\Web\Controller\Admin\AbstractCRUDController;
use Doctrine\ORM\Exception\ORMException;
use Sonata\AdminBundle\Controller\CRUDController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Chart;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\ChartLib;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\ChartType;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Game;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Group;
use App\SharedKernel\Infrastructure\FileSystem\Manager\PictureUploadManager;
use App\SharedKernel\Presentation\Form\DefaultForm;
use App\SharedKernel\Presentation\Form\PictureUploadType;
use App\BoundedContext\VideoGamesRecords\Core\Presentation\Form\ImportCsv;
use App\BoundedContext\VideoGamesRecords\Core\Presentation\Form\SendGroupMessageType;
use App\BoundedContext\VideoGamesRecords\Core\Presentation\Form\VideoProofOnly;
use App\BoundedContext\VideoGamesRecords\Core\Application\Manager\GameManager;
use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Dispatcher\RankingUpdateDispatcher;
use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Game\CopyGame;
use App\BoundedContext\VideoGamesRecords\Core\Application\Service\SendGameGroupMessageService;
use App\BoundedContext\User\Domain\Entity\User;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerChart;
use App\BoundedContext\VideoGamesRecords\Proof\Domain\Entity\Picture;

/**
 * @extends AbstractCRUDController<Game>
 */
class GameAdminController extends AbstractCRUDController
{
    public function __construct(
        private readonly GameManager $gameManager,
        private readonly RankingUpdateDispatcher $rankingUpdateDispatcher,
        private readonly MessageBusInterface $bus,
        private readonly PictureUploadManager $pictureUploadManager,
        private readonly SendGameGroupMessageService $sendGameGroupMessageService,
    ) {
    }

    /**
     * Deleting a game cascades in database to its groups, charts and scores, but not to
     * proof pictures (FK vgr_picture.game_id): refuse a game that still has scores or
     * pictures with an explicit message instead of the generic Sonata delete error.
     */
    protected function preDelete(Request $request, object $object): ?Response
    {
        $em = $this->getEntityManager();

        $nbScore = (int) $em->createQueryBuilder()
            ->select('COUNT(pc.id)')
            ->from(PlayerChart::class, 'pc')
            ->join('pc.chart', 'c')
            ->join('c.group', 'g')
            ->where('g.game = :game')
            ->setParameter('game', $object)
            ->getQuery()
            ->getSingleScalarResult();
        $nbPicture = $em->getRepository(Picture::class)->count(['game' => $object]);

        if ($nbScore === 0 && $nbPicture === 0) {
            return null;
        }

        $this->addFlash(
            'sonata_flash_error',
            $this->trans(
                'game.delete.not_empty',
                ['%nbScore%' => $nbScore, '%nbPicture%' => $nbPicture],
                'VgrCoreAdmin'
            )
        );

        return new RedirectResponse($this->admin->generateObjectUrl('show', $object));
    }

    /**
     * @param int $id
     * @param Request $request
     * @return Response
     */
    public function copyAction(int $id, Request $request): Response
    {
        /** @var Game $game */
        $game = $this->admin->getSubject();

        if (!$this->isGranted(self::ROLE_GAME_COPY)) {
            $this->addFlash('sonata_flash_error', 'The game was not copied.');
            return new RedirectResponse($this->admin->generateUrl('show', ['id' => $game->getId()]));
        }

        $form = $this->createForm(DefaultForm::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->bus->dispatch(new CopyGame((int) $game->getId()));
            $this->addFlash('sonata_flash_success', 'The game copy has been queued and will be available shortly.');
            return new RedirectResponse($this->admin->generateUrl('show', ['id' => $game->getId()]));
        }

        return $this->render(
            '@VideoGamesRecordsCore/admin/form/form.default.html.twig',
            [
                'base_template' => '@SonataAdmin/standard_layout.html.twig',
                'admin' => $this->admin,
                'object' => $game,
                'form' => $form,
                'title' => 'Copy => ' . $game->getName(),
                'action' => 'edit'
            ]
        );
    }

    /**
     * @param int $id
     * @return RedirectResponse
     * @throws ExceptionInterface
     */
    public function majAction(int $id): RedirectResponse
    {
        /** @var Game $game */
        $game = $this->admin->getSubject();

        $this->rankingUpdateDispatcher->updatePlayerRankFromGame($game);
        $this->addFlash('sonata_flash_success', 'Game maj successfully');
        return new RedirectResponse($this->admin->generateUrl('list'));
    }

    /**
     * @param int $id
     * @param Request $request
     * @return RedirectResponse|Response
     */
    public function setVideoProofOnlyAction(int $id, Request $request): RedirectResponse|Response
    {
        /** @var Game $game */
        $game = $this->admin->getSubject();

        $form = $this->createForm(VideoProofOnly::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $isVideoProofOnly = $data['isVideoProofOnly'];
            $this->gameManager->updateVideoProofOnly($game, $isVideoProofOnly);
            $this->addFlash('sonata_flash_success', 'All charts are updated successfully');
            return new RedirectResponse($this->admin->generateUrl('show', ['id' => $game->getId()]));
        }

        return $this->render(
            '@VideoGamesRecordsCore/admin/form/form.set_video_proof_only.html.twig',
            [
                'base_template' => '@SonataAdmin/standard_layout.html.twig',
                'admin' => $this->admin,
                'object' => $game,
                'form' => $form,
                'title' => $game->getName(),
                'action' => 'edit'
            ]
        );
    }


    public function uploadPictureAction(int $id, Request $request): RedirectResponse|Response
    {
        /** @var Game $game */
        $game = $this->admin->getSubject();

        $form = $this->createForm(PictureUploadType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile $file */
            $file = $form->get('picture')->getData();

            $result = $this->processPictureUpload($game, $file);
            if ($result['success']) {
                $this->addFlash('sonata_flash_success', 'Picture uploaded successfully');
            } else {
                $this->addFlash('sonata_flash_error', $result['message']);
            }

            return new RedirectResponse($this->admin->generateUrl('show', ['id' => $game->getId()]));
        }

        return $this->render(
            '@VideoGamesRecordsCore/admin/form/form.default.html.twig',
            [
                'base_template' => '@SonataAdmin/standard_layout.html.twig',
                'admin' => $this->admin,
                'object' => $game,
                'form' => $form,
                'title' => $game->getName(),
                'action' => 'edit'
            ]
        );
    }

    public function uploadPictureAjaxAction(int $id, Request $request): JsonResponse
    {
        try {
            $game = $this->admin->getSubject();
        } catch (\LogicException) {
            return new JsonResponse(['success' => false, 'message' => 'Game not found.'], Response::HTTP_NOT_FOUND);
        }

        if (!$this->admin->hasAccess('edit', $game)) {
            return new JsonResponse(['success' => false, 'message' => 'Access denied.'], Response::HTTP_FORBIDDEN);
        }

        if (!$this->isCsrfTokenValid('game_upload_picture_ajax', (string) $request->request->get('_token'))) {
            return new JsonResponse(['success' => false, 'message' => 'Invalid CSRF token.'], Response::HTTP_BAD_REQUEST);
        }

        $file = $request->files->get('picture');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['success' => false, 'message' => 'No file provided.'], Response::HTTP_BAD_REQUEST);
        }

        $error = $this->pictureUploadManager->validate($file);
        if ($error !== null) {
            return new JsonResponse(['success' => false, 'message' => $error], Response::HTTP_BAD_REQUEST);
        }

        $result = $this->processPictureUpload($game, $file);

        return new JsonResponse($result, $result['success'] ? Response::HTTP_OK : Response::HTTP_CONFLICT);
    }

    /**
     * @return array{success: bool, filename?: string, message: string|null}
     */
    private function processPictureUpload(Game $game, UploadedFile $file): array
    {
        try {
            $filename = $this->pictureUploadManager->upload($file, 'game');
            $this->gameManager->updatePicture($game, $filename);

            return ['success' => true, 'filename' => $filename, 'message' => null];
        } catch (PictureAlreadyExistsException $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        } catch (\Throwable) {
            return ['success' => false, 'message' => 'Could not process the uploaded image.'];
        }
    }

    /**
     * @throws ORMException
     */
    public function importCsvAction(int $id, Request $request): Response
    {
        /** @var Game $game */
        $game = $this->admin->getSubject();
        $em = $this->getEntityManager();

        $form = $this->createForm(ImportCsv::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile $csvFile */
            $csvFile = $form->get('csv')->getData();

            $rows = str_getcsv($csvFile->getContent(), "\n");

            /** @var Group|null $group */
            $group = null;
            foreach ($rows as $index => $row) {
                if ($index === 0) {
                    continue;
                }
                $data = str_getcsv((string) $row, ";");
                if (count($data) !== 5) {
                    throw new \RuntimeException('Invalid number of rows.');
                }

                if (!is_numeric($data[4])) {
                    throw new \RuntimeException('Column 5 must be numeric.');
                }
                if ($group === null || $group->getLibGroupEn() !== $data[0]) {
                    $group = new Group();
                    $group->setGame($game);
                    $group->setLibGroupEn((string) $data[0]);
                    $group->setLibGroupFr($data[1]);
                    $em->persist($group);
                }

                $chart = new Chart();
                $chart->setGroup($group);
                $chart->setLibChartEn((string) $data[2]);
                $chart->setLibChartFr($data[3]);
                $em->persist($chart);

                $chartLib = new ChartLib();
                $chartLib->setChart($chart);

                /** @var ChartType $chartType */
                $chartType = $em->getReference(ChartType::class, $data[4]);
                $chartLib->setType($chartType);
                $em->persist($chartLib);
            }
            $em->flush();

            $this->addFlash('sonata_flash_success', 'CSV DATA successfully imported');
            return new RedirectResponse($this->admin->generateUrl('show', ['id' => $game->getId()]));
        }

        return $this->render(
            '@VideoGamesRecordsCore/admin/form/form.default.html.twig',
            [
                'base_template' => '@SonataAdmin/standard_layout.html.twig',
                'admin' => $this->admin,
                'object' => $game,
                'form' => $form,
                'title' => $game->getName(),
                'action' => 'edit'
            ]
        );
    }

    /**
     * @param int $id
     * @param Request $request
     * @return Response
     */
    public function sendMessageAction(int $id, Request $request): Response
    {
        /** @var Game $game */
        $game = $this->admin->getSubject();

        if (!$this->isGranted(self::ROLE_GAME_SEND_MESSAGE)) {
            $this->addFlash('sonata_flash_error', 'You are not allowed to send a message to this group.');
            return new RedirectResponse($this->admin->generateUrl('show', ['id' => $game->getId()]));
        }

        $form = $this->createForm(SendGroupMessageType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var User $admin */
            $admin = $this->getUser();
            /** @var array<string, mixed> $data */
            $data = $form->getData();

            $recipientCount = $this->sendGameGroupMessageService->sendToPlayersOfGame(
                $game,
                $admin,
                (string) $data['subject'],
                (string) $data['message']
            );

            $this->addFlash(
                'sonata_flash_success',
                sprintf('Message sent to %d player(s).', $recipientCount)
            );
            return new RedirectResponse($this->admin->generateUrl('show', ['id' => $game->getId()]));
        }

        return $this->render(
            '@VideoGamesRecordsCore/admin/form/form.default.html.twig',
            [
                'base_template' => '@SonataAdmin/standard_layout.html.twig',
                'admin' => $this->admin,
                'object' => $game,
                'form' => $form,
                'title' => 'Send message => ' . $game->getName(),
                'action' => 'edit'
            ]
        );
    }
}
