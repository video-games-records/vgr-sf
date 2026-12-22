<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Infrastructure\Doctrine\Repository;

use App\BoundedContext\Twitch\Domain\Entity\Stream;
use DateTime;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Stream>
 */
class StreamRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Stream::class);
    }

    /**
     * Streams live now on active channels, one per channel (the latest), most viewed first.
     *
     * @return list<Stream>
     */
    public function findLive(): array
    {
        /** @var list<Stream> $streams */
        $streams = $this->createQueryBuilder('s')
            ->addSelect('c', 'g', 'p')
            ->join('s.channel', 'c')
            ->join('s.game', 'g')
            ->leftJoin('c.player', 'p')
            ->where('c.isActive = true')
            ->andWhere('s.lastSeenAt >= :since')
            ->setParameter('since', new DateTime(sprintf('-%d minutes', Stream::LIVE_WINDOW_MINUTES)))
            ->orderBy('s.startedAt', 'DESC')
            ->addOrderBy('s.id', 'DESC')
            ->getQuery()
            ->getResult();

        // A channel that restarted its stream within the window keeps only its latest one.
        $live = [];
        foreach ($streams as $stream) {
            $live[$stream->getChannel()->getId()] ??= $stream;
        }
        $live = array_values($live);
        usort($live, static fn(Stream $a, Stream $b) => $b->getViewerCount() <=> $a->getViewerCount());

        return $live;
    }

    /**
     * The latest stream of every channel that ever streamed, indexed by channel id.
     *
     * @return array<int, Stream>
     */
    public function findLastByChannel(): array
    {
        $latestIds = $this->createQueryBuilder('s2')
            ->select('MAX(s2.id)')
            ->groupBy('s2.channel')
            ->getDQL();

        /** @var list<Stream> $streams */
        $streams = $this->createQueryBuilder('s')
            ->addSelect('g')
            ->join('s.game', 'g')
            ->where(sprintf('s.id IN (%s)', $latestIds))
            ->getQuery()
            ->getResult();

        $byChannel = [];
        foreach ($streams as $stream) {
            $byChannel[(int) $stream->getChannel()->getId()] = $stream;
        }

        return $byChannel;
    }
}
