<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Presentation\Admin;

use Sonata\AdminBundle\Admin\AbstractAdmin;
use Sonata\AdminBundle\Datagrid\DatagridInterface;
use Sonata\AdminBundle\Datagrid\DatagridMapper;
use Sonata\AdminBundle\Datagrid\ListMapper;
use Sonata\AdminBundle\Datagrid\ProxyQueryInterface;
use Sonata\AdminBundle\Route\RouteCollectionInterface;
use Sonata\AdminBundle\Show\ShowMapper;

/**
 * Read-only: Twitch streams are filled from the Twitch API.
 *
 * @extends AbstractAdmin<\App\BoundedContext\Twitch\Domain\Entity\Stream>
 */
class StreamAdmin extends AbstractAdmin
{
    protected function generateBaseRouteName(bool $isChildAdmin = false): string
    {
        return 'twitch_stream_admin';
    }

    protected function configureRoutes(RouteCollectionInterface $collection): void
    {
        $collection->clearExcept(['list', 'show', 'delete', 'batch']);
    }

    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues[DatagridInterface::SORT_BY] = 'startedAt';
        $sortValues[DatagridInterface::SORT_ORDER] = 'DESC';
    }

    public function configureQuery(ProxyQueryInterface $query): ProxyQueryInterface
    {
        $query = parent::configureQuery($query);
        $alias = $query->getRootAliases()[0];
        $query->leftJoin($alias . '.channel', 'c')
            ->leftJoin($alias . '.game', 'g')
            ->addSelect('c', 'g');

        return $query;
    }

    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $filter
            ->add('title', null, ['label' => 'stream.filter.title'])
            ->add('channel', null, ['label' => 'stream.filter.channel'])
            ->add('game', null, ['label' => 'stream.filter.game'])
            ->add('language', null, ['label' => 'stream.filter.language']);
    }

    protected function configureListFields(ListMapper $list): void
    {
        $list
            ->addIdentifier('id', null, ['label' => 'stream.list.id'])
            ->add('channel', null, ['label' => 'stream.list.channel'])
            ->add('game', null, ['label' => 'stream.list.game'])
            ->add('title', null, ['label' => 'stream.list.title'])
            ->add('viewerCount', null, ['label' => 'stream.list.viewer_count'])
            ->add('language', null, ['label' => 'stream.list.language'])
            ->add('startedAt', null, ['label' => 'stream.list.started_at'])
            ->add('_action', 'actions', [
                'actions' => [
                    'show' => [],
                    'delete' => [],
                ],
            ]);
    }

    protected function configureShowFields(ShowMapper $show): void
    {
        $show
            ->add('id', null, ['label' => 'stream.show.id'])
            ->add('externalId', null, ['label' => 'stream.show.external_id'])
            ->add('channel', null, ['label' => 'stream.show.channel'])
            ->add('game', null, ['label' => 'stream.show.game'])
            ->add('title', null, ['label' => 'stream.show.title'])
            ->add('type', null, ['label' => 'stream.show.type'])
            ->add('viewerCount', null, ['label' => 'stream.show.viewer_count'])
            ->add('language', null, ['label' => 'stream.show.language'])
            ->add('tags', 'array', ['label' => 'stream.show.tags'])
            ->add('startedAt', null, ['label' => 'stream.show.started_at']);
    }
}
