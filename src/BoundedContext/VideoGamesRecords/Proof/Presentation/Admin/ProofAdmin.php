<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Proof\Presentation\Admin;

use App\BoundedContext\User\Domain\Entity\User;
use DateTime;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Exception\NotSupported;
use App\SharedKernel\Presentation\Admin\BaseAdmin;
use Sonata\AdminBundle\Datagrid\DatagridMapper;
use Sonata\AdminBundle\Datagrid\ListMapper;
use Sonata\AdminBundle\Datagrid\ProxyQueryInterface;
use Sonata\AdminBundle\Form\FormMapper;
use Sonata\AdminBundle\Form\Type\ModelAutocompleteType;
use Sonata\AdminBundle\Form\Type\ModelListType;
use Sonata\AdminBundle\Route\RouteCollectionInterface;
use Sonata\AdminBundle\Show\ShowMapper;
use Sonata\DoctrineORMAdminBundle\Filter\ChoiceFilter;
use Sonata\DoctrineORMAdminBundle\Filter\DateRangeFilter;
use Sonata\DoctrineORMAdminBundle\Filter\ModelFilter;
use Sonata\DoctrineORMAdminBundle\Filter\NullFilter;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Intl\Locale;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\PlayerChartStatusEnum;
use App\SharedKernel\Presentation\Form\Type\RichTextEditorType;
use App\BoundedContext\VideoGamesRecords\Proof\Domain\Event\ProofAccepted;
use App\BoundedContext\VideoGamesRecords\Proof\Domain\Event\ProofRefused;
use App\BoundedContext\VideoGamesRecords\Proof\Domain\ValueObject\ProofStatus;

class ProofAdmin extends BaseAdmin
{
    private ?object $pendingEvent = null;

    protected function generateBaseRouteName(bool $isChildAdmin = false): string
    {
        return 'vgrcorebundle_admin_proof';
    }

    private function getLibGame(): string
    {
        $locale = Locale::getDefault();
        return ($locale == 'fr') ? 'libGameFr' : 'libGameEn';
    }

    private function getLibGroup(): string
    {
        $locale = Locale::getDefault();
        return ($locale == 'fr') ? 'libGroupFr' : 'libGroupEn';
    }

    private function getLibChart(): string
    {
        $locale = Locale::getDefault();
        return ($locale == 'fr') ? 'libChartFr' : 'libChartEn';
    }

    /**
     * @param ProxyQueryInterface $query
     * @return ProxyQueryInterface
     */
    protected function configureQuery(ProxyQueryInterface $query): ProxyQueryInterface
    {
        $query = parent::configureQuery($query);
        $query->innerJoin($query->getRootAliases()[0] . '.chart', 'chr')
            ->addSelect('chr')
            ->innerJoin('chr.group', 'grp')
            ->addSelect('grp')
            ->innerJoin('grp.game', 'gam')
            ->addSelect('gam');
        return $query;
    }

    /**
     * @param RouteCollectionInterface $collection
     */
    protected function configureRoutes(RouteCollectionInterface $collection): void
    {
        $collection
            ->remove('create')
            ->remove('delete')
            ->remove('export')
            ->add('stats', 'stats')
            ->add('rotate_picture', $this->getRouterIdParameter() . '/rotate-picture');
    }

    /**
     * @param FormMapper $form
     */
    protected function configureFormFields(FormMapper $form): void
    {
        $form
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
                    'label' => 'proof.form.playerResponding',
                ]
            )
            ->add(
                'playerChart',
                ModelListType::class,
                [
                    'data_class' => null,
                    'btn_add' => false,
                    'btn_list' => false,
                    'btn_edit' => false,
                    'btn_delete' => false,
                    'btn_catalogue' => false,
                    'label' => 'proof.form.playerChart',
                ]
            )
            ->add(
                'status',
                ChoiceType::class,
                [
                    'label' => 'proof.form.status',
                    'choices' => ProofStatus::getStatusChoices(),
                    'choice_value' => fn ($choice) => $choice instanceof \BackedEnum ? $choice->value : (string) $choice,
                    'choice_translation_domain' => false,
                ]
            )
            ->add('response', RichTextEditorType::class, [
                'label' => 'proof.form.response',
                'required' => false,
            ]);
    }

    /**
     * @param DatagridMapper $filter
     */
    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $filter
            ->add('id', null, ['label' => 'proof.filter.id'])
            ->add('player', ModelFilter::class, [
                'field_type' => ModelAutocompleteType::class,
                'field_options' => ['property' => 'pseudo'],
                'label' => 'proof.filter.player'
            ])
            ->add('player.pseudo', null, ['label' => 'proof.filter.pseudo'])
            ->add('chart.group.game.platforms', ModelFilter::class, [
                'field_type' => ModelAutocompleteType::class,
                'field_options' => ['property' => 'name'],
                'label' => 'proof.filter.platform'
            ])
            ->add('chart.group.game', ModelFilter::class, [
                'field_type' => ModelAutocompleteType::class,
                'field_options' => ['property' => $this->getLibGame()],
                'label' => 'proof.filter.game'
            ])
            ->add('chart.group.game.libGameEn', null, ['label' => 'proof.filter.gameEn'])
            ->add('chart.group.game.libGameFr', null, ['label' => 'proof.filter.gameFr'])
            ->add('status', ChoiceFilter::class, [
                'label' => 'proof.filter.status',
                'field_type' => ChoiceType::class,
                'field_options' => [
                    'choices' => ProofStatus::getStatusChoices(),
                    'multiple' => false,
                ]
            ])
            ->add('playerChart.status', null, ['label' => 'proof.filter.playerChartStatus'])
            ->add('playerResponding', ModelFilter::class, [
                'field_type' => ModelAutocompleteType::class,
                'field_options' => ['property' => 'pseudo'],
                'label' => 'proof.filter.playerResponding'
            ])
            ->add('checkedAt', DateRangeFilter::class, ['label' => 'proof.filter.checkedAt'])
            ->add('video', NullFilter::class, ['label' => 'proof.filter.videoIsNull'])
            ->add('picture', NullFilter::class, ['label' => 'proof.filter.pictureIsNull'])
        ;
    }

    /**
     * @param ListMapper $list
     */
    protected function configureListFields(ListMapper $list): void
    {
        $list
            ->addIdentifier('id', null, ['label' => 'proof.list.id'])
            ->add('player', null, [
                'associated_property' => 'pseudo',
                'label' => 'proof.list.player',
            ])
            ->add('chart.group.game', null, [
                'associated_property' =>  $this->getLibGame(),
                'label' => 'proof.list.game',
                'sortable' => true,
                'sort_field_mapping' => [
                    'fieldName' => $this->getLibGame()
                ],
                'sort_parent_association_mappings' => [
                    ['fieldName' => 'chart'],
                    ['fieldName' => 'group'],
                    ['fieldName' => 'game'],
                ]
            ])
            ->add('chart.group', null, [
                'associated_property' =>  $this->getLibGroup(),
                'label' => 'proof.list.group',
                'sortable' => true,
                'sort_field_mapping' => [
                    'fieldName' => $this->getLibGroup()
                ],
                'sort_parent_association_mappings' => [
                    ['fieldName' => 'chart'],
                    ['fieldName' => 'group']
                ]
            ])
            ->add('chart', null, [
                'associated_property' => $this->getLibChart(),
                'label' => 'proof.list.chart',
            ])
            ->add('status', null, [
                'label' => 'proof.list.status',
                'template' => '@VideoGamesRecordsCore/admin/list/proof_status.html.twig'
            ])
            ->add('type', null, [
                'label' => 'proof.list.type',
                'template' => '@VideoGamesRecordsCore/admin/list/proof_type.html.twig',
                'sortable' => false
            ])
            ->add('playerResponding', null, [
                'associated_property' => 'pseudo',
                'label' => 'proof.list.playerResponding',
            ])
            ->add('checkedAt', 'datetime', ['label' => 'proof.list.checkedAt'])
            ->add('created_at', 'datetime', ['label' => 'proof.list.createdAt'])
            ->add('_action', 'actions', [
                'actions' => [
                    'show' => [],
                    'edit' => [],
                ]
            ]);
    }

    /**
     * @param ShowMapper $show
     */
    protected function configureShowFields(ShowMapper $show): void
    {
        $show
            ->add('id', null, ['label' => 'proof.show.id'])
            ->add('Player', null, ['label' => 'proof.show.player'])
            ->add('chart.group.game', null, [
                'associated_property' => $this->getLibGame(),
                'label' => 'proof.show.game',
            ])
            ->add('chart.group', null, [
                'associated_property' => $this->getLibGroup(),
                'label' => 'proof.show.group',
            ])
            ->add('chart', null, [
                'associated_property' => $this->getLibChart(),
                'label' => 'proof.show.chart',
            ])
            ->add('created_at', 'datetime', ['label' => 'proof.show.createdAt'])
            ->add('updated_at', 'datetime', ['label' => 'proof.show.updatedAt'])
            ->add('checkedAt', 'datetime', ['label' => 'proof.show.checkedAt'])
            ->add('playerChart', null, ['label' => 'proof.show.score'])
            ->add('picture', null, ['label' => 'proof.show.picture'])
            ->add('video', null, ['label' => 'proof.show.video'])
            ->add('playerResponding', null, ['label' => 'proof.show.playerResponding'])
            ->add('status', null, ['label' => 'proof.show.status'])
            ->add('proofRequest.message', null, ['label' => 'proof.show.message']);
    }

    /**
     * @param $object
     */
    public function preValidate($object): void
    {
        $player = $this->getPlayer();

        if ($player !== null && $object->getPlayerChart() !== null) {
            if ($object->getPlayerChart()->getPlayer()->getId() === $player->getId()) {
                $this->getRequestStack()->getSession()->getFlashBag()->add(
                    'error',
                    "You can't update this proof"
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
        $originalStatus = $originalObject['status'];

        // Statuts finaux non modifiables
        if (in_array($originalStatus, [ProofStatus::CLOSED, ProofStatus::REFUSED], true)) {
            $object->setStatus($originalStatus);
            return;
        }

        if ($object->getPlayerChart() === null) {
            $object->setStatus(ProofStatus::CLOSED);
            return;
        }

        if ($originalStatus !== ProofStatus::IN_PROGRESS) {
            return;
        }

        $playerChart = $object->getPlayerChart();

        if ($object->getStatus() === ProofStatus::ACCEPTED) {
            $playerChart->setStatus(PlayerChartStatusEnum::PROVED);
            $object->setPlayerResponding($this->getPlayer());
            $object->setCheckedAt(new DateTime());
            $this->pendingEvent = new ProofAccepted($object);
        } elseif ($object->getStatus() === ProofStatus::REFUSED) {
            if ($playerChart->getStatus() === PlayerChartStatusEnum::PROVED) {
                $playerChart->setStatus(PlayerChartStatusEnum::NONE);
            } else {
                $playerChart->setStatus(
                    $playerChart->getStatus() === PlayerChartStatusEnum::PROOF_SENT
                        ? PlayerChartStatusEnum::NONE
                        : PlayerChartStatusEnum::REQUEST_VALIDATED
                );
            }
            $playerChart->setProof(null);
            $object->setPlayerResponding($this->getPlayer());
            $object->setCheckedAt(new DateTime());
            $this->pendingEvent = new ProofRefused($object);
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
