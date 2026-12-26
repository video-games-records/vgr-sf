<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\Forum\Functional\Web;

use App\BoundedContext\Forum\Domain\Entity\Category;
use App\BoundedContext\Forum\Domain\Entity\Forum;
use App\BoundedContext\Forum\Domain\Entity\Message;
use App\BoundedContext\Forum\Domain\Entity\Topic;
use App\BoundedContext\Forum\Domain\ValueObject\ForumStatus;
use App\BoundedContext\User\Domain\Entity\User;
use App\Tests\BoundedContext\User\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * Unread flag and denormalized data (last message, counters) of the forums
 * when messages and topics are posted, read, deleted or moved.
 */
class ForumUnreadStateTest extends WebTestCase
{
    use Factories;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $author;
    private User $reader;
    private Category $category;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em = $em;

        $this->author = UserFactory::createOne();
        $this->reader = UserFactory::createOne();
        $this->client->loginUser($this->reader, 'user');

        $this->category = new Category();
        $this->category->setName('Category');
        $this->category->setDisplayOnHome(true);
        $this->em->persist($this->category);
    }

    public function testNewMessageMakesTheForumUnreadUntilTheTopicIsRead(): void
    {
        $forum = $this->createForum('Forum A');
        $topic = $this->createTopic($forum, 'Topic');
        $this->post($topic, '-1 hour');

        $this->assertTrue($this->isForumUnread($forum));

        $this->read($topic);

        $this->assertFalse($this->isForumUnread($forum));
    }

    public function testDeletingTheOnlyUnreadMessageClearsTheForum(): void
    {
        $forum = $this->createForum('Forum A');
        $topic = $this->createTopic($forum, 'Topic');
        $first = $this->post($topic, '-2 hours');
        $this->read($topic);
        $unread = $this->post($topic, '+1 hour');
        $this->assertTrue($this->isForumUnread($forum));

        $this->delete($unread);

        $this->assertFalse($this->isForumUnread($forum));
        $this->assertLastMessage($first, $topic);
        $this->assertLastMessage($first, $forum);
        $this->assertCounters($forum, 1, 1);
    }

    /**
     * The forum visit is older than the message read last: only the topics tell
     * that nothing is left to read once the other unread message is gone.
     */
    public function testDeletingAMessageClearsTheForumWhenTheOtherTopicsWereRead(): void
    {
        $forum = $this->createForum('Forum A');
        $readTopic = $this->createTopic($forum, 'Read');
        $otherTopic = $this->createTopic($forum, 'Other');
        $last = $this->post($readTopic, '-2 hours');
        $unread = $this->post($otherTopic, '-1 hour');
        $this->read($readTopic);
        $this->assertTrue($this->isForumUnread($forum));

        $this->delete($unread);

        $this->assertFalse($this->isForumUnread($forum));
        $this->assertLastMessage(null, $otherTopic);
        $this->assertLastMessage($last, $forum);
    }

    public function testDeletingAMessageKeepsTheForumUnreadWhenAnotherTopicIsUnread(): void
    {
        $forum = $this->createForum('Forum A');
        $unreadTopic = $this->createTopic($forum, 'Unread');
        $otherTopic = $this->createTopic($forum, 'Other');
        $old = $this->post($otherTopic, '-3 hours');
        $last = $this->post($unreadTopic, '-2 hours');
        $deleted = $this->post($otherTopic, '-1 hour');
        $this->read($otherTopic);

        $this->delete($deleted);

        $this->assertTrue($this->isForumUnread($forum));
        $this->assertLastMessage($old, $otherTopic);
        $this->assertLastMessage($last, $forum);
    }

    public function testDeletingAnOlderMessageKeepsTheLastMessage(): void
    {
        $forum = $this->createForum('Forum A');
        $topic = $this->createTopic($forum, 'Topic');
        $old = $this->post($topic, '-2 hours');
        $last = $this->post($topic, '-1 hour');

        $this->delete($old);

        $this->assertTrue($this->isForumUnread($forum));
        $this->assertLastMessage($last, $topic);
        $this->assertLastMessage($last, $forum);
    }

    public function testDeletingATopicClearsTheForum(): void
    {
        $forum = $this->createForum('Forum A');
        $readTopic = $this->createTopic($forum, 'Read');
        $deletedTopic = $this->createTopic($forum, 'Deleted');
        $last = $this->post($readTopic, '-2 hours');
        $this->post($deletedTopic, '-1 hour');
        $this->read($readTopic);

        $this->delete($deletedTopic);

        $this->assertFalse($this->isForumUnread($forum));
        $this->assertLastMessage($last, $forum);
        $this->assertCounters($forum, 1, 1);
    }

    public function testMovingAnUnreadTopicMovesTheUnreadFlag(): void
    {
        $source = $this->createForum('Forum A');
        $target = $this->createForum('Forum B');
        $readTopic = $this->createTopic($source, 'Read');
        $movedTopic = $this->createTopic($source, 'Moved');
        $last = $this->post($readTopic, '-2 hours');
        $moved = $this->post($movedTopic, '-1 hour');
        $this->read($readTopic);

        $this->moveTopic($movedTopic, $target);

        $this->assertFalse($this->isForumUnread($source));
        $this->assertTrue($this->isForumUnread($target));
        $this->assertLastMessage($last, $source);
        $this->assertLastMessage($moved, $target);
        $this->assertCounters($source, 1, 1);
        $this->assertCounters($target, 1, 1);
    }

    public function testMovingAReadTopicDoesNotMakeTheTargetUnread(): void
    {
        $source = $this->createForum('Forum A');
        $target = $this->createForum('Forum B');
        $topic = $this->createTopic($source, 'Moved');
        $this->post($topic, '-1 hour');
        $this->read($topic);

        $this->moveTopic($topic, $target);

        $this->assertFalse($this->isForumUnread($source));
        $this->assertFalse($this->isForumUnread($target));
        $this->assertLastMessage(null, $source);
        $this->assertCounters($source, 0, 0);
    }

    public function testMovingAMessageToAnotherTopicUpdatesBothSides(): void
    {
        $source = $this->createForum('Forum A');
        $target = $this->createForum('Forum B');
        $sourceTopic = $this->createTopic($source, 'Source');
        $targetTopic = $this->createTopic($target, 'Target');
        $first = $this->post($sourceTopic, '-3 hours');
        $this->read($sourceTopic);
        $moved = $this->post($sourceTopic, '+1 hour');

        $message = $this->reload($moved);
        $message->setTopic($this->reload($targetTopic));
        $this->em->flush();

        $this->assertFalse($this->isForumUnread($source));
        $this->assertTrue($this->isForumUnread($target));
        $this->assertLastMessage($first, $sourceTopic);
        $this->assertLastMessage($moved, $targetTopic);
        $this->assertCounters($source, 1, 1);
        $this->assertCounters($target, 1, 1);
    }

    /**
     * Archived topics are not listed in the forum: the reader could never clear them.
     */
    public function testArchivedTopicDoesNotMakeTheForumUnread(): void
    {
        $forum = $this->createForum('Forum A');
        $topic = $this->createTopic($forum, 'Archived');
        $this->post($topic, '-1 hour');

        $this->reload($topic)->setBoolArchive(true);
        $this->em->flush();

        $this->assertFalse($this->isForumUnread($forum));
    }

    public function testUnreadFlagIsComputedPerUser(): void
    {
        $forum = $this->createForum('Forum A');
        $topic = $this->createTopic($forum, 'Topic');
        $this->post($topic, '-1 hour');
        $this->read($topic);
        $this->assertFalse($this->isForumUnread($forum));

        $this->client->loginUser($this->reload($this->author), 'user');

        $this->assertTrue($this->isForumUnread($forum));
    }

    public function testRecentTabFlagsUnreadTopicsUntilTheyAreRead(): void
    {
        $forum = $this->createForum('Forum A');
        $topic = $this->createTopic($forum, 'Topic');
        $this->post($topic, '-1 hour');

        $this->assertSame([1, 1], $this->countRecentUnread());

        $this->read($topic);

        $this->assertSame([0, 0], $this->countRecentUnread());
    }

    public function testRecentTabDoesNotCountTopicsOfForumsTheUserCannotSee(): void
    {
        $forum = $this->createForum('Private');
        $forum->setStatus(ForumStatus::PRIVATE);
        $forum->setRole('ROLE_SUPER_ADMIN');
        $this->em->flush();
        $topic = $this->createTopic($forum, 'Secret');
        $this->post($topic, '-1 hour');

        $this->assertSame([0, 0], $this->countRecentUnread());
    }

    /**
     * @return array{int, int} Unread badge of the tab, unread rows of the list
     */
    private function countRecentUnread(): array
    {
        $this->em->clear();
        $crawler = $this->client->request('GET', '/en/forum');
        $this->assertResponseIsSuccessful();
        $this->em->clear();

        return [
            (int) $crawler->filter('#recent-tab .badge.bg-danger')->text('0'),
            $crawler->filter('#recent tr.table-info')->count(),
        ];
    }

    private function createForum(string $name): Forum
    {
        $forum = new Forum();
        $forum->setLibForum($name);
        $forum->setCategory($this->em->contains($this->category) ? $this->category : $this->reload($this->category));
        $this->em->persist($forum);
        $this->em->flush();

        return $forum;
    }

    private function createTopic(Forum $forum, string $name): Topic
    {
        $topic = new Topic();
        $topic->setName($name);
        $topic->setForum($this->reload($forum));
        $topic->setUser($this->reload($this->author));
        $this->em->persist($topic);
        $this->em->flush();

        return $topic;
    }

    private function post(Topic $topic, string $date): Message
    {
        $message = new Message();
        $message->setMessage('<p>Hello</p>');
        $message->setTopic($this->reload($topic));
        $message->setUser($this->reload($this->author));
        $message->setCreatedAt(new \DateTime($date));
        $this->em->persist($message);
        $this->em->flush();

        return $message;
    }

    private function moveTopic(Topic $topic, Forum $forum): void
    {
        $this->reload($topic)->setForum($this->reload($forum));
        $this->em->flush();
    }

    private function delete(Message|Topic $entity): void
    {
        // Work on a fresh entity, as a real request does
        $this->em->clear();
        $this->em->remove($this->reload($entity));
        $this->em->flush();
    }

    private function read(Topic $topic): void
    {
        $this->em->clear();
        $topic = $this->reload($topic);
        $this->client->request('GET', sprintf(
            '/en/forum/%s-f%d/%s-t%d',
            $topic->getForum()->getSlug(),
            $topic->getForum()->getId(),
            $topic->getSlug(),
            $topic->getId()
        ));
        $this->assertResponseIsSuccessful();
        $this->em->clear();
    }

    private function isForumUnread(Forum $forum): bool
    {
        $this->em->clear();
        $crawler = $this->client->request('GET', '/en/forum');
        $this->assertResponseIsSuccessful();
        $this->em->clear();

        $row = $crawler->filter(sprintf('#categories tr:has(a[href$="-f%d"])', $forum->getId()));
        $this->assertCount(1, $row);

        return $row->filter('.badge.bg-primary')->count() > 0;
    }

    private function assertLastMessage(?Message $expected, Topic|Forum $entity): void
    {
        $this->em->clear();
        $this->assertSame($expected?->getId(), $this->reload($entity)->getLastMessage()?->getId());
    }

    private function assertCounters(Forum $forum, int $nbTopic, int $nbMessage): void
    {
        $this->em->clear();
        $forum = $this->reload($forum);
        $this->assertSame([$nbTopic, $nbMessage], [$forum->getNbTopic(), $forum->getNbMessage()]);
    }

    /**
     * @template T of User|Category|Forum|Topic|Message
     * @param T $entity
     * @return T
     */
    private function reload(User|Category|Forum|Topic|Message $entity): User|Category|Forum|Topic|Message
    {
        $managed = $this->em->find($entity::class, $entity->getId());
        $this->assertNotNull($managed);

        return $managed;
    }
}
