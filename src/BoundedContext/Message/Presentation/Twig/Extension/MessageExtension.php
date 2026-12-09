<?php

declare(strict_types=1);

namespace App\BoundedContext\Message\Presentation\Twig\Extension;

use App\BoundedContext\Message\Domain\Repository\MessageRepositoryInterface;
use App\BoundedContext\User\Domain\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

class MessageExtension
{
    public function __construct(
        private readonly MessageRepositoryInterface $messageRepository,
        private readonly Security $security,
    ) {
    }

    #[AsTwigFunction('get_unread_messages_count')]
    public function getUnreadMessagesCount(): int
    {
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            return 0;
        }

        return $this->messageRepository->getNbNewMessage($user);
    }
}
