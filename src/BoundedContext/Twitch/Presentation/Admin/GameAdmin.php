<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Presentation\Admin;

use Sonata\AdminBundle\Admin\AbstractAdmin;
use Sonata\AdminBundle\Datagrid\DatagridInterface;
use Sonata\AdminBundle\Datagrid\DatagridMapper;
use Sonata\AdminBundle\Datagrid\ListMapper;
use Sonata\AdminBundle\Route\RouteCollectionInterface;
use Sonata\AdminBundle\Show\ShowMapper;

/**
 * Read-only: Twitch games are filled from the Twitch API.
 *
 * @extends AbstractAdmin<\App\BoundedContext\Twitch\Domain\Entity\Game>
 */
class GameAdmin extends AbstractAdmin
{
    protected function generateBaseRouteName(bool $isChildAdmin = false): string
    {
        return 'twitch_game_admin';
    }

    protected function configureRoutes(RouteCollectionInterface $collection): void
    {
        $collection->clearExcept(['list', 'show', 'delete', 'batch']);
    }

    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues[DatagridInterface::SORT_BY] = 'lastStreamAt';
        $sortValues[DatagridInterface::SORT_ORDER] = 'DESC';
    }

    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $filter
            ->add('name', null, ['label' => 'game.filter.name'])
            ->add('externalId', null, ['label' => 'game.filter.external_id']);
    }

    protected function configureListFields(ListMapper $list): void
    {
        $list
            ->addIdentifier('id', null, ['label' => 'game.list.id'])
            ->add('name', null, ['label' => 'game.list.name'])
            ->add('externalId', null, ['label' => 'game.list.external_id'])
            ->add('lastStreamAt', null, ['label' => 'game.list.last_stream_at'])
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
            ->add('id', null, ['label' => 'game.show.id'])
            ->add('name', null, ['label' => 'game.show.name'])
            ->add('externalId', null, ['label' => 'game.show.external_id'])
            ->add('picture', null, ['label' => 'game.show.picture'])
            ->add('url', 'url', ['label' => 'game.show.url', 'attributes' => ['target' => '_blank']])
            ->add('lastStreamAt', null, ['label' => 'game.show.last_stream_at']);
    }
}
