<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Proof\Presentation\Admin;

use App\BoundedContext\User\Domain\Entity\User;
use DateTime;
use Doctrine\ORM\EntityManager;
use App\SharedKernel\Presentation\Admin\BaseAdmin;
use Sonata\AdminBundle\Datagrid\DatagridMapper;
use Sonata\AdminBundle\Datagrid\ListMapper;
use Sonata\AdminBundle\Form\FormMapper;
use Sonata\AdminBundle\Form\Type\ModelAutocompleteType;
use Sonata\AdminBundle\Form\Type\ModelListType;
use Sonata\AdminBundle\Route\RouteCollectionInterface;
use Sonata\AdminBundle\Show\ShowMapper;
use Sonata\DoctrineORMAdminBundle\Filter\ChoiceFilter;
use Sonata\DoctrineORMAdminBundle\Filter\ModelFilter;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Intl\Locale;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\PlayerChartStatusEnum;
use App\SharedKernel\Presentation\Form\Type\RichTextEditorType;
use App\BoundedContext\VideoGamesRecords\Proof\Domain\Event\ProofRequestAccepted;
use App\BoundedContext\VideoGamesRecords\Proof\Domain\Event\ProofRequestRefused;
use App\BoundedContext\VideoGamesRecords\Proof\Domain\ValueObject\ProofRequestStatus;

class ProofRequestAdmin extends BaseAdmin
{
    private ?object $pendingEvent = null;

    protected function generateBaseRouteName(bool $isChildAdmin = false): string
    {
        return 'vgrcorebundle_admin_proofrequest';
    }

    private function getLibGame(): string
    {
        $locale = Locale::getDefault();
        return ($locale == 'fr') ? 'libGameFr' : 'libGameEn';
    }

    private function getLibChart(): string
    {
        $locale = Locale::getDefault();
        return ($locale == 'fr') ? 'libChartFr' : 'libChartEn';
    }

    /**
     * @param RouteCollectionInterface $collection
     */
    protected function configureRoutes(RouteCollectionInterface $collection): void
    {
        $collection
            ->remove('create')
            ->remove('delete')
            ->remove('export');
    }

    /**
     * @param FormMapper $form
     */
    protected function configureFormFields(FormMapper $form): void
    {
        $form
            ->add(
                'playerRequesting',
                ModelListType::class,
                [
                    'data_class' => null,
                    'btn_add' => false,
                    'btn_list' => false,
                    'btn_edit' => false,
                    'btn_delete' => false,
                    'btn_catalogue' => false,
                    'label' => 'proof_request.form.playerRequesting',
                ]
            )
            ->add(
                'playerResponding',
                ModelListType::class,
                [
                    'data_class' => null,
                    'btn_add' => false,
                    'btn_list' => false,
                    'btn_edit' => false,
                    'btn_delete' => false,
                    'btn_catalogue' => false,
                    'label' => 'proof_request.form.playerResponding',
                ]
            )
            ->add(
                'status',
                ChoiceType::class,
                [
                    'label' => 'proof_request.form.status',
                    'choices' => ProofRequestStatus::getStatusChoices(),
                    'choice_value' => fn ($choice) => $choice instanceof \BackedEnum ? $choice->value : (string) $choice,
                ]
            )
            // Typed by a player: plain text, never injected as HTML into a rich text editor
            ->add('message', TextareaType::class, [
                'label' => 'proof_request.form.message',
                'required' => false,
                'disabled' => true,
                'attr' => [
                    'rows' => 5,
                ],
            ])
            ->add('response', RichTextEditorType::class, [
                'label' => 'proof_request.form.response',
                'required' => false,
            ]);
    }

    /**
     * @param DatagridMapper $filter
     */
    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $filter
            ->add('id', null, ['label' => 'proof_request.filter.id'])
            ->add('status', ChoiceFilter::class, [
                'label' => 'proof_request.filter.status',
                'field_type' => ChoiceType::class,
                'field_options' => [
                    'choices' => ProofRequestStatus::getStatusChoices(),
                    'multiple' => false,
                ]
            ])
            ->add('playerChart.player', ModelFilter::class, [
                'field_type' => ModelAutocompleteType::class,
                'field_options' => ['property' => 'pseudo'],
                'label' => 'proof_request.filter.player',
            ])
            ->add('playerRequesting', ModelFilter::class, [
                'field_type' => ModelAutocompleteType::class,
                'field_options' => ['property' => 'pseudo'],
                'label' => 'proof_request.filter.playerRequesting',
            ])
            ->add('playerResponding', ModelFilter::class, [
                'field_type' => ModelAutocompleteType::class,
                'field_options' => ['property' => 'pseudo'],
                'label' => 'proof_request.filter.playerResponding',
            ]);
    }

    /**
     * @param ListMapper $list
     */
    protected function configureListFields(ListMapper $list): void
    {
        $list
            ->addIdentifier('id', null, ['label' => 'proof_request.list.id'])
            ->add('createdAt', null, ['label' => 'proof_request.list.createdAt'])
            ->add('playerRequesting', null, [
                'associated_property' => 'pseudo',
                'label' => 'proof_request.list.playerRequesting',
            ])
            ->add('playerResponding', null, [
                'associated_property' => 'pseudo',
                'label' => 'proof_request.list.playerResponding',
            ])
            ->add('playerChart.player', null, [
                'associated_property' =>  'pseudo',
                'label' => 'proof_request.list.player',
                'sortable' => true,
                'sort_field_mapping' => [
                    'fieldName' => 'pseudo'
                ],
                'sort_parent_association_mappings' => [
                    ['fieldName' => 'playerChart'],
                    ['fieldName' => 'player'],
                ]
            ])
            ->add('playerChart.chart.group.game', null, [
                'associated_property' =>  $this->getLibGame(),
                'label' => 'proof_request.list.game',
                'sortable' => true,
                'sort_field_mapping' => [
                    'fieldName' => $this->getLibGame()
                ],
                'sort_parent_association_mappings' => [
                    ['fieldName' => 'playerChart'],
                    ['fieldName' => 'chart'],
                    ['fieldName' => 'group'],
                    ['fieldName' => 'game'],
                ]
            ])
            ->add('playerChart.chart', null, [
                'associated_property' =>  $this->getLibChart(),
                'label' => 'proof_request.list.chart',
                'sortable' => true,
                'sort_field_mapping' => [
                    'fieldName' => $this->getLibChart()
                ],
                'sort_parent_association_mappings' => [
                    ['fieldName' => 'playerChart'],
                    ['fieldName' => 'chart'],
                ]
            ])
            ->add(
                'status',
                null,
                [
                    'label' => 'proof_request.list.status',
                    'template' => '@VideoGamesRecordsProof/admin/list/proof_request_status.html.twig',
                ]
            )
            ->add('_action', 'actions', [
                'actions' => [
                    'show' => [],
                    'edit' => [],
                ],
                'header_style' => 'width: 220px'
            ]);
    }

    /**
     * @param ShowMapper $show
     */
    protected function configureShowFields(ShowMapper $show): void
    {
        $show
            ->add('id', null, ['label' => 'proof_request.show.id'])
            ->add('createdAt', null, ['label' => 'proof_request.show.createdAt'])
            ->add('playerRequesting', null, ['label' => 'proof_request.show.playerRequesting'])
            ->add('playerResponding', null, ['label' => 'proof_request.show.playerResponding'])
            ->add('playerChart', null, ['label' => 'proof_request.show.playerChart'])
            ->add('message', null, ['label' => 'proof_request.show.message'])
            ->add('status', null, ['label' => 'proof_request.show.status', 'template' => '@VideoGamesRecordsProof/admin/show/proof_request_status.html.twig']);
    }

    /**
     * @param $object
     */
    public function preValidate($object): void
    {
        $player = $this->getPlayer();

        if ($player) {
            if (
                ($object->getPlayerRequesting()->getId() === $player->getId())
                || ($object->getPlayerChart()->getPlayer()->getId() === $player->getId())
            ) {
                $this->getRequestStack()->getSession()->getFlashBag()->add(
                    'error',
                    "You can't update this request"
                );

                $response = new RedirectResponse(
                    $this->generateUrl(
                        'edit',
                        [
                            'id' => $object->getId()
                        ]
                    )
                );
                header('Location: ' . $response->getTargetUrl());
                exit;
            }
        }
    }

    /**
     * @param $object
     */
    public function preUpdate($object): void
    {
        /** @var EntityManager $em */
        $em = $this->getModelManager()->getEntityManager($this->getClass());
        $originalObject = $em->getUnitOfWork()->getOriginalEntityData($object);

        // Statuts finaux non modifiables
        if (in_array($originalObject['status'], [ProofRequestStatus::ACCEPTED, ProofRequestStatus::REFUSED], true)) {
            $object->setStatus($originalObject['status']);
            return;
        }

        if ($originalObject['status'] !== ProofRequestStatus::IN_PROGRESS) {
            return;
        }

        $playerChart = $object->getPlayerChart();

        if ($object->getStatus() === ProofRequestStatus::ACCEPTED) {
            $playerChart->setStatus(PlayerChartStatusEnum::REQUEST_VALIDATED);
            $object->setDateAcceptance(new DateTime());
            $this->pendingEvent = new ProofRequestAccepted($object);
        } elseif ($object->getStatus() === ProofRequestStatus::REFUSED) {
            $playerChart->setStatus(PlayerChartStatusEnum::NONE);
            $object->setDateAcceptance(new DateTime());
            $this->pendingEvent = new ProofRequestRefused($object);
        }
    }

    /**
     * @param $object
     */
    public function postUpdate($object): void
    {
        if ($this->pendingEvent !== null) {
            $this->getEventDispatcher()->dispatch($this->pendingEvent);
            $this->pendingEvent = null;
        }
    }

    private function getPlayer(): ?Player
    {
        /** @var EntityManager $em */
        $em = $this->getModelManager()->getEntityManager($this->getClass());
        $user = $this->getSecurity()->getUser();
        if (!$user instanceof User) {
            return null;
        }

        return $em->getRepository('App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player')->getPlayerFromUser($user);
    }
}
