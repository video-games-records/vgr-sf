<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Presentation\Web\Controller\Player;

use App\BoundedContext\User\Domain\Entity\User;
use App\BoundedContext\VideoGamesRecords\Core\Application\Manager\PlayerConsoleManager;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerConsole;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerConsoleRepository;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerRepository;
use App\BoundedContext\VideoGamesRecords\Core\Presentation\Form\PlayerConsoleType;
use App\SharedKernel\Presentation\Web\Controller\AbstractLocalizedController;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Intervention\Image\Exceptions\DecoderException;
use InvalidArgumentException;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/{_locale}', requirements: ['_locale' => 'en|fr|de|it|ja|es|pt_BR|zh_CN'], defaults: ['_locale' => 'en'])]
#[IsGranted('ROLE_USER')]
class ConsoleController extends AbstractLocalizedController
{
    public function __construct(
        private readonly PlayerRepository $playerRepository,
        private readonly PlayerConsoleRepository $playerConsoleRepository,
        private readonly PlayerConsoleManager $playerConsoleManager,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/my-consoles', name: 'vgr_my_consoles', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $player = $this->getPlayer();
        $console = (new PlayerConsole())->setPlayer($player);
        $form = $this->createForm(PlayerConsoleType::class, $console, ['player' => $player]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->playerConsoleManager->add($console, $this->getPicture($form));
                $this->addTranslatedFlash('success', 'console.flash.added');

                return $this->redirectToRoute('vgr_my_consoles');
            } catch (UniqueConstraintViolationException) {
                // Form sent twice: the other request has already added the console
                $this->addTranslatedFlash('warning', 'console.error.already_added');

                return $this->redirectToRoute('vgr_my_consoles');
            } catch (DecoderException) {
                $this->addPictureError($form);
            }
        }

        return $this->render('@VideoGamesRecordsCore/player/consoles/index.html.twig', [
            'player' => $player,
            'consoles' => $this->playerConsoleRepository->findByPlayer($player),
            'form' => $form,
        ]);
    }

    #[Route('/my-consoles/{id}/edit', name: 'vgr_my_consoles_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, int $id): Response
    {
        $console = $this->getConsole($id);
        $form = $this->createForm(PlayerConsoleType::class, $console);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $removePicture = $form->has('removePicture') && $form->get('removePicture')->getData() === true;

            try {
                $this->playerConsoleManager->update($console, $this->getPicture($form), $removePicture);
                $this->addTranslatedFlash('success', 'console.flash.updated');

                return $this->redirectToRoute('vgr_my_consoles');
            } catch (DecoderException) {
                $this->addPictureError($form);
            }
        }

        return $this->render('@VideoGamesRecordsCore/player/consoles/edit.html.twig', [
            'console' => $console,
            'form' => $form,
        ]);
    }

    #[Route('/my-consoles/{id}/remove', name: 'vgr_my_consoles_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(Request $request, int $id): Response
    {
        $console = $this->getConsole($id);

        if (!$this->isCsrfTokenValid('remove-console-' . $id, $request->request->getString('_token'))) {
            $this->addFlash('error', 'Invalid CSRF token');

            return $this->redirectToRoute('vgr_my_consoles');
        }

        $this->playerConsoleManager->remove($console);
        $this->addTranslatedFlash('success', 'console.flash.removed');

        return $this->redirectToRoute('vgr_my_consoles');
    }

    #[Route('/my-consoles/reorder', name: 'vgr_my_consoles_reorder', methods: ['POST'])]
    public function reorder(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('reorder-consoles', $request->headers->get('X-CSRF-Token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }

        $ids = $request->getPayload()->all('ids');
        if (!array_is_list($ids) || !array_all($ids, static fn (mixed $id): bool => is_int($id))) {
            throw new BadRequestHttpException('"ids" must be a list of integers.');
        }

        try {
            /** @var list<int> $ids */
            $this->playerConsoleManager->reorder($this->getPlayer(), $ids);
        } catch (InvalidArgumentException $e) {
            throw new BadRequestHttpException($e->getMessage(), $e);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function getPlayer(): Player
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->playerRepository->getPlayerFromUser($user) ?? throw $this->createAccessDeniedException();
    }

    /**
     * Another player's console is reported as missing.
     */
    private function getConsole(int $id): PlayerConsole
    {
        return $this->playerConsoleRepository->findOneForPlayer($id, $this->getPlayer())
            ?? throw $this->createNotFoundException();
    }

    /**
     * @param FormInterface<PlayerConsole> $form
     */
    private function getPicture(FormInterface $form): ?UploadedFile
    {
        $picture = $form->get('picture')->getData();

        return $picture instanceof UploadedFile ? $picture : null;
    }

    /**
     * @param FormInterface<PlayerConsole> $form
     */
    private function addPictureError(FormInterface $form): void
    {
        $message = $this->translator->trans('console.error.picture_invalid', [], 'VgrCore');
        $form->get('picture')->addError(new FormError($message));
    }

    private function addTranslatedFlash(string $type, string $key): void
    {
        $this->addFlash($type, $this->translator->trans($key, [], 'VgrCore'));
    }
}
