<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Infrastructure\Doctrine\EventListener;

use App\BoundedContext\Twitch\Application\Service\ChannelLinker;
use App\BoundedContext\Twitch\Domain\Entity\Channel;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * Links the Twitch channel a player declares on their profile, within the same flush.
 *
 * onFlush rather than postFlush + flush(): in postFlush the unit of work still holds the
 * collection updates of the flush in progress, and a nested flush would replay them.
 */
#[AsDoctrineListener(event: Events::onFlush)]
class LinkPlayerChannelListener
{
    public function __construct(
        private readonly ChannelLinker $channelLinker,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();

        $players = [];
        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof Player && trim((string) $entity->getTwitch()) !== '') {
                $players[] = $entity;
            }
        }
        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if ($entity instanceof Player && array_key_exists('twitch', $uow->getEntityChangeSet($entity))) {
                $players[] = $entity;
            }
        }
        if ($players === []) {
            return;
        }

        foreach ($players as $player) {
            $this->channelLinker->link($player);
        }

        // Let the unit of work see the channels the linker created or changed.
        $metadata = $em->getClassMetadata(Channel::class);
        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof Channel && $uow->getEntityChangeSet($entity) === []) {
                $uow->computeChangeSet($metadata, $entity);
            }
        }
        foreach ($uow->getIdentityMap()[Channel::class] ?? [] as $channel) {
            if ($channel instanceof Channel && !$uow->isScheduledForInsert($channel)) {
                $uow->recomputeSingleEntityChangeSet($metadata, $channel);
            }
        }
    }
}
