<?php

declare(strict_types=1);

namespace App\BoundedContext\Forum\Infrastructure\Doctrine\EventListener;

use App\BoundedContext\Forum\Domain\Entity\Forum;
use App\BoundedContext\Forum\Domain\Entity\Message;
use App\BoundedContext\Forum\Domain\Entity\Topic;
use App\BoundedContext\Forum\Infrastructure\Doctrine\Repository\MessageRepository;
use App\BoundedContext\Forum\Infrastructure\Doctrine\Repository\TopicRepository;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;

/**
 * Recomputes the last message and the counters of the topics and forums
 * a message or a topic was removed from, or moved between.
 *
 * The computation waits for postFlush, once the database reflects the change.
 */
#[AsEntityListener(event: Events::preUpdate, method: 'onMessageUpdate', entity: Message::class)]
#[AsEntityListener(event: Events::postRemove, method: 'onMessageRemove', entity: Message::class)]
#[AsEntityListener(event: Events::preUpdate, method: 'onTopicUpdate', entity: Topic::class)]
#[AsEntityListener(event: Events::postRemove, method: 'onTopicRemove', entity: Topic::class)]
#[AsDoctrineListener(event: Events::postFlush, connection: 'default')]
class LastMessageListener
{
    /** @var array<int, Topic> */
    private array $topics = [];

    /** @var array<int, Forum> */
    private array $forums = [];

    public function __construct(
        private readonly MessageRepository $messageRepository,
        private readonly TopicRepository $topicRepository,
    ) {
    }

    public function onMessageUpdate(Message $message, PreUpdateEventArgs $event): void
    {
        if ($event->hasChangedField('topic')) {
            foreach ([$event->getOldValue('topic'), $event->getNewValue('topic')] as $topic) {
                if ($topic instanceof Topic) {
                    $this->scheduleTopic($topic);
                }
            }
        }
    }

    public function onMessageRemove(Message $message): void
    {
        $this->scheduleTopic($message->getTopic());
    }

    public function onTopicUpdate(Topic $topic, PreUpdateEventArgs $event): void
    {
        if ($event->hasChangedField('forum')) {
            foreach ([$event->getOldValue('forum'), $event->getNewValue('forum')] as $forum) {
                if ($forum instanceof Forum) {
                    $this->scheduleForum($forum);
                }
            }
        }
    }

    public function onTopicRemove(Topic $topic): void
    {
        $this->scheduleForum($topic->getForum());
    }

    public function postFlush(PostFlushEventArgs $event): void
    {
        if ($this->topics === [] && $this->forums === []) {
            return;
        }

        $em = $event->getObjectManager();

        // Reset first: the flush below triggers postFlush again.
        // Entities removed by the same flush are no longer managed.
        $topics = array_filter($this->topics, $em->contains(...));
        $forums = array_filter($this->forums, $em->contains(...));
        $this->topics = [];
        $this->forums = [];

        foreach ($topics as $topic) {
            $topic->setLastMessage($this->messageRepository->findLastOfTopic($topic));
            $topic->setNbMessage($this->messageRepository->count(['topic' => $topic]));
        }

        foreach ($forums as $forum) {
            $forum->setLastMessage($this->messageRepository->findLastOfForum($forum));
            $forum->setNbMessage($this->messageRepository->countByForum($forum));
            $forum->setNbTopic($this->topicRepository->count(['forum' => $forum]));
        }

        $em->flush();
    }

    private function scheduleTopic(Topic $topic): void
    {
        $this->topics[spl_object_id($topic)] = $topic;
        $this->scheduleForum($topic->getForum());
    }

    private function scheduleForum(Forum $forum): void
    {
        $this->forums[spl_object_id($forum)] = $forum;
    }
}
