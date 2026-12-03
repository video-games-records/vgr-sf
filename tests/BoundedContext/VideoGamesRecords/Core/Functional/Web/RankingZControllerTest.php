<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Functional\Web;

use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\PlayerStatusEnum;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerRepository;
use Doctrine\ORM\EntityManagerInterface;

class RankingZControllerTest extends AbstractWebFunctionalTestCase
{
    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/en/ranking/z');

        $this->assertResponseRedirects();
        $this->assertStringContainsString('login', $this->client->getResponse()->headers->get('Location') ?? '');
    }

    public function testNonAdminPlayerGetsForbidden(): void
    {
        $user = $this->getPlayerUser();
        $this->client->loginUser($user, 'user');

        $this->client->request('GET', '/en/ranking/z');

        $this->assertResponseStatusCodeSame(403);
    }

    public function testAdminPlayerSeesThePage(): void
    {
        $user = $this->getPlayerUser();

        /** @var PlayerRepository $playerRepository */
        $playerRepository = static::getContainer()->get(PlayerRepository::class);
        $player = $playerRepository->getPlayerFromUser($user);
        $this->assertInstanceOf(Player::class, $player);
        $player->setStatus(PlayerStatusEnum::ADMINISTRATOR);

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->flush();

        $this->client->loginUser($user, 'user');
        $this->client->request('GET', '/en/ranking/z');

        $this->assertResponseIsSuccessful();
    }
}
