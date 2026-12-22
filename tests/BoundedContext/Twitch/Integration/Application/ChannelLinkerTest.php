<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\Twitch\Integration\Application;

use App\BoundedContext\Twitch\Application\Service\ChannelLinker;
use App\BoundedContext\Twitch\Domain\Entity\Channel;
use App\BoundedContext\Twitch\Domain\ValueObject\ChannelLinkOutcome;
use App\BoundedContext\Twitch\Infrastructure\Doctrine\Repository\ChannelRepository;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

class ChannelLinkerTest extends KernelTestCase
{
    use Factories;

    private EntityManagerInterface $em;
    private string $unique;
    private WarningCollector $logger;

    protected function setUp(): void
    {
        self::bootKernel();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em = $em;
        $this->unique = substr(uniqid(), -8);
        $this->logger = new WarningCollector();
    }

    public function testCreatesAChannelForANewLogin(): void
    {
        $player = PlayerFactory::createOne();

        $this->assertSame(ChannelLinkOutcome::Created, $this->link($player, $this->login('new')));

        $channel = $this->channelOf($player);
        $this->assertNotNull($channel);
        $this->assertSame($this->login('new'), $channel->getUsername());
        $this->assertSame($this->login('new'), $channel->getName());
        $this->assertTrue($channel->isActive());
        $this->assertFalse($channel->isCommunity());
    }

    public function testAttachesAnUnownedChannelIgnoringCase(): void
    {
        $existing = $this->createChannel('SpeedRunner' . $this->unique);
        $player = PlayerFactory::createOne();

        $this->assertSame(ChannelLinkOutcome::Attached, $this->link($player, strtolower('SpeedRunner' . $this->unique)));

        $this->assertSame($existing->getId(), $this->channelOf($player)?->getId());
        $this->assertCount(1, $this->channelsNamed('speedrunner' . $this->unique));
    }

    public function testKeepsAChannelOwnedByAnotherPlayer(): void
    {
        $owner = PlayerFactory::createOne();
        $this->link($owner, $this->login('taken'));
        $other = PlayerFactory::createOne();

        $this->assertSame(ChannelLinkOutcome::Conflict, $this->link($other, $this->login('taken')));

        $this->assertNull($this->channelOf($other));
        $this->assertSame($owner->getId(), $this->channelOf($owner)?->getPlayer()?->getId());
    }

    public function testRenamesTheLinkedChannel(): void
    {
        $player = PlayerFactory::createOne();
        $this->link($player, $this->login('old'));
        $id = $this->channelOf($player)?->getId();

        $this->assertSame(ChannelLinkOutcome::Renamed, $this->link($player, $this->login('renamed')));

        $channel = $this->channelOf($player);
        $this->assertSame($id, $channel?->getId());
        $this->assertSame($this->login('renamed'), $channel?->getUsername());
    }

    public function testRenameToATakenLoginIsAConflict(): void
    {
        $this->createChannel($this->login('busy'));
        $player = PlayerFactory::createOne();
        $this->link($player, $this->login('mine'));

        $this->assertSame(ChannelLinkOutcome::Conflict, $this->link($player, $this->login('busy')));

        $this->assertSame($this->login('mine'), $this->channelOf($player)?->getUsername());
    }

    public function testACommunityChannelIsNeverRenamedNorDeactivated(): void
    {
        $community = $this->createChannel($this->login('community'))->setIsCommunity(true);
        $player = PlayerFactory::createOne();
        $community->setPlayer($player);
        $this->em->flush();

        $this->assertSame(ChannelLinkOutcome::Conflict, $this->link($player, $this->login('perso')));
        $this->em->refresh($community);
        $this->assertSame($this->login('community'), $community->getUsername());
        $this->assertSame($player->getId(), $community->getPlayer()?->getId());
        $this->assertCount(1, $this->logger->warnings);

        $this->assertSame(ChannelLinkOutcome::Detached, $this->link($player, null));
        $this->em->refresh($community);
        $this->assertNull($community->getPlayer());
        $this->assertTrue($community->isActive());
    }

    public function testConflictsAndInvalidValuesAreLogged(): void
    {
        $owner = PlayerFactory::createOne();
        $this->link($owner, $this->login('taken'));
        $other = PlayerFactory::createOne();

        $this->link($other, $this->login('taken'));
        $this->link($other, 'foo bar');

        $this->assertCount(2, $this->logger->warnings);
        $this->assertStringContainsString((string) $other->getId(), $this->logger->warnings[0]);
        $this->assertStringContainsString('foo bar', $this->logger->warnings[1]);
    }

    public function testClearingDetachesAndDeactivates(): void
    {
        $player = PlayerFactory::createOne();
        $this->link($player, $this->login('gone'));
        $channel = $this->channelOf($player);
        $this->assertNotNull($channel);

        $this->assertSame(ChannelLinkOutcome::Detached, $this->link($player, null));

        $this->em->refresh($channel);
        $this->assertNull($channel->getPlayer());
        $this->assertFalse($channel->isActive());
    }

    public function testInvalidValueDetaches(): void
    {
        $player = PlayerFactory::createOne();
        $this->link($player, $this->login('valid'));
        $channel = $this->channelOf($player);
        $this->assertNotNull($channel);

        $this->assertSame(ChannelLinkOutcome::Invalid, $this->link($player, 'foo bar'));

        $this->em->refresh($channel);
        $this->assertNull($channel->getPlayer());
        $this->assertFalse($channel->isActive());
    }

    public function testReenteringTheLoginReactivatesTheChannel(): void
    {
        $player = PlayerFactory::createOne();
        $this->link($player, $this->login('back'));
        $id = $this->channelOf($player)?->getId();
        $this->link($player, null);

        $this->assertSame(ChannelLinkOutcome::Attached, $this->link($player, $this->login('back')));

        $channel = $this->channelOf($player);
        $this->assertSame($id, $channel?->getId());
        $this->assertTrue($channel?->isActive());
    }

    public function testSameLoginIsUnchanged(): void
    {
        $player = PlayerFactory::createOne();
        $this->link($player, $this->login('same'));

        $this->assertSame(ChannelLinkOutcome::Unchanged, $this->link($player, strtoupper($this->login('same'))));
    }

    private function link(Player $player, ?string $twitch): ChannelLinkOutcome
    {
        /** @var ChannelRepository $channels */
        $channels = self::getContainer()->get(ChannelRepository::class);
        $linker = new ChannelLinker($channels, $this->em, $this->logger);
        $player->setTwitch($twitch);
        $outcome = $linker->link($player);
        $this->em->flush();

        return $outcome;
    }

    private function createChannel(string $username): Channel
    {
        $channel = (new Channel())->setName($username)->setUsername($username);
        $this->em->persist($channel);
        $this->em->flush();

        return $channel;
    }

    private function channelOf(Player $player): ?Channel
    {
        return $this->em->getRepository(Channel::class)->findOneBy(['player' => $player]);
    }

    /**
     * @return list<Channel>
     */
    private function channelsNamed(string $login): array
    {
        return array_values(array_filter(
            $this->em->getRepository(Channel::class)->findAll(),
            static fn(Channel $channel) => strtolower($channel->getUsername()) === $login
        ));
    }

    private function login(string $name): string
    {
        return $name . $this->unique;
    }
}
