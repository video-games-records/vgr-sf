<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Proof\Presentation\Admin;

use App\SharedKernel\Presentation\Admin\BaseAdmin;
use Sonata\AdminBundle\Datagrid\DatagridMapper;
use Sonata\AdminBundle\Datagrid\ListMapper;
use Sonata\AdminBundle\Form\FormMapper;
use Sonata\AdminBundle\Form\Type\ModelAutocompleteType;
use Sonata\AdminBundle\Form\Type\ModelListType;
use Sonata\AdminBundle\Route\RouteCollectionInterface;
use Sonata\AdminBundle\Show\ShowMapper;
use Sonata\DoctrineORMAdminBundle\Filter\ModelFilter;

class PictureAdmin extends BaseAdmin
{
    protected function generateBaseRouteName(bool $isChildAdmin = false): string
    {
        return 'vgrcorebundle_admin_picture';
    }

    /**
     * @param RouteCollectionInterface $collection
     */
    protected function configureRoutes(RouteCollectionInterface $collection): void
    {
        $collection
            ->remove('create')
            ->remove('export');
    }

    /**
     * Batch delete bypasses PictureAdminController::preDelete (picture used by a proof guard).
     */
    protected function configureBatchActions(array $actions): array
    {
        unset($actions['delete']);
        return $actions;
    }

    /**
     * @param FormMapper $form
     */
    protected function configureFormFields(FormMapper $form): void
    {
        $form
            ->add('id', null, ['label' => 'picture.form.id'])
            ->add('path', null, ['label' => 'picture.form.path'])
            ->add(
                'player',
                ModelListType::class,
                [
                    'data_class' => null,
                    'btn_add' => false,
                    'btn_list' => false,
                    'btn_edit' => false,
                    'btn_delete' => false,
                    'btn_catalogue' => false,
                    'label' => 'picture.form.player',
                ]
            )
            ->add(
                'game',
                ModelListType::class,
                [
                    'data_class' => null,
                    'btn_add' => false,
                    'btn_list' => false,
                    'btn_edit' => false,
                    'btn_delete' => false,
                    'btn_catalogue' => false,
                    'label' => 'picture.form.game',
                ]
            );
    }

    /**
     * @param DatagridMapper $filter
     */
    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $filter
            ->add('id', null, ['label' => 'picture.filter.id'])
            ->add('game', ModelFilter::class, [
                'field_type' => ModelAutocompleteType::class,
                'field_options' => ['property' => 'libGameEn'],
                'label' => 'picture.filter.game',
            ]);
    }


    /**
     * @param ListMapper $list
     */
    protected function configureListFields(ListMapper $list): void
    {
        $list
            ->addIdentifier('id', null, ['label' => 'picture.list.id'])
            ->add('path', null, ['label' => 'picture.list.path'])
            ->add('player', null, ['label' => 'picture.list.player'])
            ->add('game', null, ['label' => 'picture.list.game'])
            ->add('_action', 'actions', [
                'actions' => $this->getSecurity()->isGranted(self::ROLE_PICTURE_DELETE)
                    ? ['show' => [], 'edit' => [], 'delete' => []]
                    : ['show' => [], 'edit' => []],
            ]);
    }

    /**
     * @param ShowMapper $show
     */
    protected function configureShowFields(ShowMapper $show): void
    {
        $show
            ->add('id', null, ['label' => 'picture.show.id'])
            ->add('path', null, ['label' => 'picture.show.path'])
            ->add('player', null, ['label' => 'picture.show.player'])
            ->add('game', null, ['label' => 'picture.show.game']);
    }
}
