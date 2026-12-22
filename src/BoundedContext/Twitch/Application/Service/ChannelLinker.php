<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Application\Service;

use App\BoundedContext\Twitch\Domain\Entity\Channel;
use App\BoundedContext\Twitch\Domain\Service\TwitchLoginNormalizer;
use App\BoundedContext\Twitch\Domain\ValueObject\ChannelLinkOutcome;
use App\BoundedContext\Twitch\Infrastructure\Doctrine\Repository\ChannelRepository;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Keeps the channel linked to a player in line with the Twitch field of their profile.
 * Clearing the field detaches and deactivates the channel; typing a login again attaches and
 * activates it. A rename keeps the active flag set by the admin. A community channel linked by
 * the admin is never renamed nor deactivated. Does not flush.
 *
 * Conflicts and invalid values are logged: the profile is saved anyway, the admin settles them.
 */
class ChannelLinker
{
    public function __construct(
        private readonly ChannelRepository $channelRepository,
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function link(Player $player): ChannelLinkOutcome
    {
        $raw = trim((string) $player->getTwitch());
        $login = TwitchLoginNormalizer::normalize($raw);
        $current = $this->pendingChannel(static fn(Channel $channel) => $channel->getPlayer() === $player)
            ?? ($player->getId() === null ? null : $this->channelRepository->findOneByPlayer($player));

        if ($login === null) {
            if ($current !== null) {
                $current->setPlayer(null);
                if (!$current->isCommunity()) {
                    $current->setIsActive(false);
                }
            }
            if ($raw !== '') {
                return $this->warn(ChannelLinkOutcome::Invalid, $player, 'invalid Twitch login');
            }

            return $current !== null ? ChannelLinkOutcome::Detached : ChannelLinkOutcome::Unchanged;
        }

        if ($current !== null && strtolower($current->getUsername()) === $login) {
            return ChannelLinkOutcome::Unchanged;
        }

        $other = $this->pendingChannel(static fn(Channel $channel) => strtolower($channel->getUsername()) === $login)
            ?? $this->channelRepository->findOneByLogin($login);
        // Switching from one existing channel to another cannot be done in one flush
        // (unique player_id): the admin settles it.
        if ($other !== null && ($other->getPlayer() !== null || $current !== null)) {
            return $this->warn(ChannelLinkOutcome::Conflict, $player, sprintf('channel "%s" already exists', $login));
        }
        if ($current !== null && $current->isCommunity()) {
            return $this->warn(ChannelLinkOutcome::Conflict, $player, 'linked to a community channel');
        }

        if ($current !== null) {
            $current->setUsername($login);

            return ChannelLinkOutcome::Renamed;
        }

        if ($other !== null) {
            // A player taking back their channel after clearing the field is followed again.
            $other->setPlayer($player)->setIsActive(true);

            return ChannelLinkOutcome::Attached;
        }

        $this->em->persist(
            (new Channel())->setName($login)->setUsername($login)->setPlayer($player)
        );

        return ChannelLinkOutcome::Created;
    }

    private function warn(ChannelLinkOutcome $outcome, Player $player, string $reason): ChannelLinkOutcome
    {
        $this->logger->warning('Twitch channel of a player not linked: {reason}', [
            'reason' => $reason,
            'player' => $player->getId(),
            'twitch' => $player->getTwitch(),
            'outcome' => $outcome->value,
        ]);

        return $outcome;
    }

    /**
     * Channels created but not flushed yet are invisible to the repository queries.
     *
     * @param callable(Channel): bool $matches
     */
    private function pendingChannel(callable $matches): ?Channel
    {
        foreach ($this->em->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof Channel && $matches($entity)) {
                return $entity;
            }
        }

        return null;
    }
}
