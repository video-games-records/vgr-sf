<?php

declare(strict_types=1);

namespace App\BoundedContext\Partner\Presentation\Admin;

use App\BoundedContext\Partner\Domain\ValueObject\PartnerStatus;
use Sonata\AdminBundle\Admin\AbstractAdmin;
use Sonata\AdminBundle\Datagrid\DatagridInterface;
use Sonata\AdminBundle\Datagrid\DatagridMapper;
use Sonata\AdminBundle\Datagrid\ListMapper;
use Sonata\AdminBundle\Form\FormMapper;
use Sonata\AdminBundle\Show\ShowMapper;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;

/**
 * @extends AbstractAdmin<\App\BoundedContext\Partner\Domain\Entity\Partner>
 */
class PartnerAdmin extends AbstractAdmin
{
    protected function generateBaseRouteName(bool $isChildAdmin = false): string
    {
        return 'partner_admin';
    }

    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues[DatagridInterface::SORT_BY] = 'name';
        $sortValues[DatagridInterface::SORT_ORDER] = 'ASC';
    }

    protected function configureFormFields(FormMapper $form): void
    {
        $form
            ->add('name', TextType::class, ['label' => 'partner.form.name'])
            ->add('url', UrlType::class, ['label' => 'partner.form.url', 'default_protocol' => 'https'])
            ->add('status', EnumType::class, [
                'label' => 'partner.form.status',
                'class' => PartnerStatus::class,
                'choice_label' => fn(PartnerStatus $status) => $status->value,
            ])
            ->add('description', TextType::class, ['label' => 'partner.form.description', 'required' => false])
            ->add('contact', TextType::class, ['label' => 'partner.form.contact', 'required' => false])
            ->add('comment', TextType::class, ['label' => 'partner.form.comment', 'required' => false]);
    }

    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $filter
            ->add('name', null, ['label' => 'partner.filter.name'])
            ->add('status', null, ['label' => 'partner.filter.status']);
    }

    protected function configureListFields(ListMapper $list): void
    {
        $list
            ->addIdentifier('id', null, ['label' => 'partner.list.id'])
            ->add('name', null, ['label' => 'partner.list.name'])
            ->add('url', 'url', ['label' => 'partner.list.url', 'attributes' => ['target' => '_blank']])
            ->add('status', null, ['label' => 'partner.list.status'])
            ->add('createdAt', null, ['label' => 'partner.list.created_at'])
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
            ->add('id', null, ['label' => 'partner.show.id'])
            ->add('name', null, ['label' => 'partner.show.name'])
            ->add('url', 'url', ['label' => 'partner.show.url', 'attributes' => ['target' => '_blank']])
            ->add('status', null, ['label' => 'partner.show.status'])
            ->add('description', null, ['label' => 'partner.show.description'])
            ->add('contact', null, ['label' => 'partner.show.contact'])
            ->add('comment', null, ['label' => 'partner.show.comment'])
            ->add('createdAt', null, ['label' => 'partner.show.created_at'])
            ->add('updatedAt', null, ['label' => 'partner.show.updated_at']);
    }
}
