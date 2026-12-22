<?php

declare(strict_types=1);

namespace App\BoundedContext\Twitch\Presentation\Admin;

use Sonata\AdminBundle\Admin\AbstractAdmin;
use Sonata\AdminBundle\Datagrid\DatagridInterface;
use Sonata\AdminBundle\Datagrid\DatagridMapper;
use Sonata\AdminBundle\Datagrid\ListMapper;
use Sonata\AdminBundle\Form\Type\ModelAutocompleteType;
use Sonata\AdminBundle\Form\FormMapper;
use Sonata\AdminBundle\Show\ShowMapper;
use Sonata\DoctrineORMAdminBundle\Filter\ModelFilter;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;

/**
 * @extends AbstractAdmin<\App\BoundedContext\Twitch\Domain\Entity\Channel>
 */
class ChannelAdmin extends AbstractAdmin
{
    protected function generateBaseRouteName(bool $isChildAdmin = false): string
    {
        return 'twitch_channel_admin';
    }

    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues[DatagridInterface::SORT_BY] = 'name';
        $sortValues[DatagridInterface::SORT_ORDER] = 'ASC';
    }

    protected function configureFormFields(FormMapper $form): void
    {
        $form
            ->add('name', TextType::class, ['label' => 'channel.form.name'])
            ->add('username', TextType::class, ['label' => 'channel.form.username'])
            ->add('isCommunity', CheckboxType::class, ['label' => 'channel.form.is_community', 'required' => false])
            ->add('isActive', CheckboxType::class, ['label' => 'channel.form.is_active', 'required' => false])
            ->add('player', ModelAutocompleteType::class, [
                'label' => 'channel.form.player',
                'property' => 'pseudo',
                'required' => false,
            ]);
    }

    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $filter
            ->add('name', null, ['label' => 'channel.filter.name'])
            ->add('username', null, ['label' => 'channel.filter.username'])
            ->add('isCommunity', null, ['label' => 'channel.filter.is_community'])
            ->add('isActive', null, ['label' => 'channel.filter.is_active'])
            ->add('player', ModelFilter::class, [
                'label' => 'channel.filter.player',
                'field_type' => ModelAutocompleteType::class,
                'field_options' => ['property' => 'pseudo'],
            ]);
    }

    protected function configureListFields(ListMapper $list): void
    {
        $list
            ->addIdentifier('id', null, ['label' => 'channel.list.id'])
            ->add('name', null, ['label' => 'channel.list.name'])
            ->add('username', null, ['label' => 'channel.list.username'])
            ->add('isCommunity', null, ['label' => 'channel.list.is_community', 'editable' => true])
            ->add('isActive', null, ['label' => 'channel.list.is_active', 'editable' => true])
            ->add('player', null, ['label' => 'channel.list.player'])
            ->add('_action', 'actions', [
                'actions' => [
                    'show' => [],
                    'edit' => [],
                    'delete' => [],
                ],
            ]);
    }

    protected function configureShowFields(ShowMapper $show): void
    {
        $show
            ->add('id', null, ['label' => 'channel.show.id'])
            ->add('name', null, ['label' => 'channel.show.name'])
            ->add('username', null, ['label' => 'channel.show.username'])
            ->add('isCommunity', null, ['label' => 'channel.show.is_community'])
            ->add('isActive', null, ['label' => 'channel.show.is_active'])
            ->add('player', null, ['label' => 'channel.show.player']);
    }
}
