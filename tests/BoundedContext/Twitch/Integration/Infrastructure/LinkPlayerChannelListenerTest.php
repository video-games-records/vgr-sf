<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\Twitch\Integration\Infrastructure;

use App\BoundedContext\Twitch\Domain\Entity\Channel;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

class LinkPlayerChannelListenerTest extends KernelTestCase
{
    use Factories;

    private EntityManagerInterface $em;
    private string $unique;

    protected function setUp(): void
    {
        self::bootKernel();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em = $em;
        $this->unique = substr(uniqid(), -8);
    }

    public function testCreatingAPlayerWithATwitchLoginCreatesTheChannel(): void
    {
        $player = PlayerFactory::createOne(['twitch' => 'https://twitch.tv/Login' . $this->unique]);

        $this->assertSame('login' . $this->unique, $this->channelOf($player)?->getUsername());
    }

    public function testChangingTheTwitchFieldRenamesTheChannel(): void
    {
        $player = PlayerFactory::createOne(['twitch' => 'before' . $this->unique]);
        $id = $this->channelOf($player)?->getId();

        $player->setTwitch('after' . $this->unique);
        $this->em->flush();

        $channel = $this->channelOf($player);
        $this->assertNotNull($id);
        $this->assertNotNull($channel);
        $this->assertSame($id, $channel->getId());
        $this->assertSame('after' . $this->unique, $channel->getUsername());
    }

    public function testUpdatingAnotherFieldDoesNotTouchTheChannel(): void
    {
        $player = PlayerFactory::createOne(['twitch' => 'quiet' . $this->unique]);
        $this->channelOf($player)?->setIsActive(false);
        $this->em->flush();

        $player->setPseudo('renamed' . $this->unique);
        $this->em->flush();
        $this->em->clear();

        $channels = $this->em->getRepository(Channel::class)->findBy(['player' => $player->getId()]);
        $this->assertCount(1, $channels);
        $this->assertSame('quiet' . $this->unique, $channels[0]->getUsername());
        $this->assertFalse($channels[0]->isActive());
    }

    private function channelOf(Player $player): ?Channel
    {
        return $this->em->getRepository(Channel::class)->findOneBy(['player' => $player]);
    }
}
