<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Infrastructure\Doctrine\Repository;

use App\BoundedContext\Twitch\Domain\Entity\Channel;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Channel>
 */
class ChannelRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Channel::class);
    }
}
