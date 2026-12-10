<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Dwh\Infrastructure\Doctrine\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Symfony\Component\DependencyInjection\Attribute\Target;
use App\BoundedContext\VideoGamesRecords\Dwh\Domain\Entity\Team;

/**
 * Bound to the "dwh" entity manager explicitly: with entity auto-discovery the "default" manager also
 * claims Dwh classes, so a ManagerRegistry-based repository would query the main database.
 *
 * @extends EntityRepository<Team>
 */
class TeamRepository extends EntityRepository
{
    public function __construct(#[Target('dwh')] EntityManagerInterface $em)
    {
        parent::__construct($em, $em->getClassMetadata(Team::class));
    }
}
