<?php

declare(strict_types=1);

namespace App\BoundedContext\Forum\Presentation\Web\Controller\Admin;

use App\BoundedContext\Forum\Domain\Entity\Forum;
use App\BoundedContext\Forum\Infrastructure\Doctrine\Repository\TopicRepository;
use App\SharedKernel\Presentation\Web\Controller\Admin\AbstractCRUDController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @extends AbstractCRUDController<Forum>
 */
class ForumAdminController extends AbstractCRUDController
{
    public function __construct(
        private readonly TopicRepository $topicRepository,
    ) {
    }

    /**
     * A forum still holding topics cannot be deleted (FK pnf_topic.forum_id):
     * refuse with an explicit message instead of the generic Sonata delete error.
     */
    protected function preDelete(Request $request, object $object): ?Response
    {
        $nbTopic = $this->topicRepository->count(['forum' => $object]);
        if ($nbTopic === 0) {
            return null;
        }

        $this->addFlash(
            'sonata_flash_error',
            $this->trans('forum.delete.not_empty', ['%count%' => $nbTopic], 'ForumAdmin')
        );

        return new RedirectResponse($this->admin->generateObjectUrl('show', $object));
    }
}
