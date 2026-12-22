<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\Twitch\Functional\Presentation;

use App\BoundedContext\Partner\Domain\Entity\Partner;
use App\BoundedContext\Twitch\Domain\Entity\Channel;
use App\BoundedContext\Twitch\Domain\Entity\Game;
use App\BoundedContext\Twitch\Domain\Entity\Stream;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;
use App\Tests\BoundedContext\User\Functional\Web\AbstractWebFunctionalTestCase;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;

/**
 * Smoke test of the Partner and Twitch admin screens.
 */
class PartnerAndTwitchAdminTest extends AbstractWebFunctionalTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function pageProvider(): iterable
    {
        yield 'partner list' => ['/admin/partner/domain/partner/list'];
        yield 'partner create' => ['/admin/partner/domain/partner/create'];
        yield 'partner show' => ['/admin/partner/domain/partner/{partner}/show'];
        yield 'partner edit' => ['/admin/partner/domain/partner/{partner}/edit'];
        yield 'channel list' => ['/admin/twitch/domain/channel/list'];
        yield 'channel create' => ['/admin/twitch/domain/channel/create'];
        yield 'channel edit' => ['/admin/twitch/domain/channel/{channel}/edit'];
        yield 'channel show' => ['/admin/twitch/domain/channel/{channel}/show'];
        yield 'stream list' => ['/admin/twitch/domain/stream/list'];
        yield 'stream show' => ['/admin/twitch/domain/stream/{stream}/show'];
        yield 'game list' => ['/admin/twitch/domain/game/list'];
        yield 'game show' => ['/admin/twitch/domain/game/{game}/show'];
    }

    #[DataProvider('pageProvider')]
    public function testSuperAdminCanOpenPage(string $path): void
    {
        $ids = $this->createEntities();
        $admin = $this->createUser();
        $admin->setRoles(['ROLE_SUPER_ADMIN']);
        $this->client->loginUser($admin, 'user');

        $this->client->request('GET', strtr($path, $ids));

        $this->assertResponseIsSuccessful();
        $this->assertDoesNotMatchRegularExpression(
            '/\b(partner|channel|stream|game|group)\.(label|list|form|show|filter|partners|twitch)\b/',
            (string) $this->client->getResponse()->getContent(),
            'Untranslated admin label'
        );
    }

    public function testReadOnlyScreensHaveNoEditRoute(): void
    {
        $ids = $this->createEntities();
        $admin = $this->createUser();
        $admin->setRoles(['ROLE_SUPER_ADMIN']);
        $this->client->loginUser($admin, 'user');

        $this->client->request('GET', strtr('/admin/twitch/domain/stream/{stream}/edit', $ids));

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testDeletingAGameDeletesItsStreams(): void
    {
        $ids = $this->createEntities();
        $this->deleteThroughAdmin(strtr('/admin/twitch/domain/game/{game}/delete', $ids));

        $em = $this->entityManager();
        $this->assertNull($em->find(Game::class, (int) $ids['{game}']));
        $this->assertNull($em->find(Stream::class, (int) $ids['{stream}']));
        $this->assertNotNull($em->find(Channel::class, (int) $ids['{channel}']));
    }

    public function testDeletingAChannelDeletesItsStreams(): void
    {
        $ids = $this->createEntities();
        $this->deleteThroughAdmin(strtr('/admin/twitch/domain/channel/{channel}/delete', $ids));

        $em = $this->entityManager();
        $this->assertNull($em->find(Channel::class, (int) $ids['{channel}']));
        $this->assertNull($em->find(Stream::class, (int) $ids['{stream}']));
    }

    private function deleteThroughAdmin(string $path): void
    {
        $admin = $this->createUser();
        $admin->setRoles(['ROLE_SUPER_ADMIN']);
        $this->client->loginUser($admin, 'user');

        $crawler = $this->client->request('GET', $path);
        $this->assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('button[name="btn_delete"]')->form());

        $this->assertResponseRedirects();
        $this->entityManager()->clear();
    }

    private function entityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);

        return $em;
    }

    /**
     * @return array<string, string>
     */
    private function createEntities(): array
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $unique = uniqid();

        $partner = (new Partner())->setName('Partner ' . $unique)->setUrl('https://example.com');
        $channel = (new Channel())->setName('Channel ' . $unique)->setUsername('channel' . $unique)
            ->setPlayer(PlayerFactory::createOne());
        $game = (new Game())->setExternalId(substr($unique, -10))->setName('Game ' . $unique)
            ->setLastStreamAt(new DateTime());
        $stream = (new Stream())->setChannel($channel)->setGame($game)->setExternalId(strrev(substr($unique, -10)))
            ->setTitle('Stream ' . $unique)->setLanguage('fr')->setTags(['speedrun', 'français'])
            ->setStartedAt(new DateTime());

        foreach ([$partner, $channel, $game, $stream] as $entity) {
            $em->persist($entity);
        }
        $em->flush();

        return [
            '{partner}' => (string) $partner->getId(),
            '{channel}' => (string) $channel->getId(),
            '{game}' => (string) $game->getId(),
            '{stream}' => (string) $stream->getId(),
        ];
    }
}
