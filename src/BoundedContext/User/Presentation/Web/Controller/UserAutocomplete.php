<?php

declare(strict_types=1);

namespace App\BoundedContext\User\Presentation\Web\Controller;

use App\BoundedContext\User\Infrastructure\Persistence\Doctrine\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Recipient autocomplete of the private message form (session-based, members only).
 */
#[AsController]
#[IsGranted('ROLE_USER')]
#[Route('/{_locale}', requirements: ['_locale' => 'en|fr|de|it|ja|es|pt_BR|zh_CN'], defaults: ['_locale' => 'en'])]
class UserAutocomplete extends AbstractController
{
    public function __construct(
        private readonly UserRepository $userRepository,
    ) {
    }

    #[Route('/users/autocomplete', name: 'user_autocomplete', methods: ['GET'])]
    public function __invoke(Request $request): JsonResponse
    {
        $users = $this->userRepository->autocomplete((string) $request->query->get('query', ''));

        return $this->json(array_map(fn ($user) => [
            'id' => $user->getId(),
            'text' => $user->getUsername(),
        ], $users));
    }
}
