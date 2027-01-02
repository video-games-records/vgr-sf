<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Presentation\Admin;

use Symfony\Component\Messenger\MessageBusInterface;
use App\BoundedContext\VideoGamesRecords\Team\Application\Message\UpdateTeamGameRank;
use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Player\UpdatePlayerGameRank;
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
use Sonata\Form\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Contracts\Cache\CacheInterface;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Game;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Serie;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\GameStatus;
use App\BoundedContext\VideoGamesRecords\Core\Presentation\Web\Controller\Game\LatestGames;

class GameAdmin extends BaseAdmin
{
    private const array LOCALES = ['en', 'fr', 'de', 'it', 'ja', 'es', 'pt_BR', 'zh_CN'];

    private CacheInterface $cache;
    /** @var array<Serie> */
    private array $pendingSeries = [];

    private bool $rankingUpdateNeeded = false;

    private MessageBusInterface $bus;

    public function setCache(CacheInterface $cache): static
    {
        $this->cache = $cache;
        return $this;
    }

    public function setBus(MessageBusInterface $bus): static
    {
        $this->bus = $bus;
        return $this;
    }

    protected function generateBaseRouteName(bool $isChildAdmin = false): string
    {
        return 'vgrcorebundle_admin_game';
    }

    public function preUpdate($object): void
    {
        if (!$object instanceof Game) {
            // Sonata's inline "editable" list action for dotted fields (e.g. badge.picture)
            // reassigns $object to the nested associated entity before calling $admin->update().
            return;
        }

        /** @var EntityManager $em */
        $em = $this->getModelManager()->getEntityManager($this->getClass());
        $originalData = $em->getUnitOfWork()->getOriginalEntityData($object);

        if (null == $object->getLibGameFr()) {
            $object->setLibGameFr($object->getLibGameEn());
        }

        if ($object->getStatus() === GameStatus::ACTIVE && $object->getPublishedAt() === null) {
            $object->setPublishedAt(new DateTime());
            $this->invalidateLatestGamesCache();
        }

        // Only active games count in the totals of players and teams
        $originalStatus = $originalData['status'] ?? null;
        $wasActive = ($originalStatus instanceof GameStatus ? $originalStatus->value : $originalStatus) === GameStatus::ACTIVE->value;
        $this->rankingUpdateNeeded = $wasActive !== $object->getStatus()->isActive();

        $originalSerie = $originalData['serie'] ?? null;
        $newSerie = $object->getSerie();
        if ($originalSerie !== $newSerie) {
            $this->pendingSeries = array_values(array_filter([$originalSerie, $newSerie]));
        }
    }

    public function postUpdate($object): void
    {
        if ($this->rankingUpdateNeeded && $object instanceof Game) {
            $this->rankingUpdateNeeded = false;
            $this->bus->dispatch(new UpdatePlayerGameRank((int) $object->getId()));
            $this->bus->dispatch(new UpdateTeamGameRank((int) $object->getId()));
        }

        if (empty($this->pendingSeries)) {
            return;
        }

        /** @var EntityManager $em */
        $em = $this->getModelManager()->getEntityManager($this->getClass());
        foreach ($this->pendingSeries as $serie) {
            $this->majSerie($serie);
        }
        $em->flush();
        $this->pendingSeries = [];
    }

    private function invalidateLatestGamesCache(): void
    {
        foreach (self::LOCALES as $locale) {
            $this->cache->delete(LatestGames::CACHE_KEY . '_' . $locale);
        }
    }

    private function majSerie(Serie $serie): void
    {
        $serie->setNbGame(count($serie->getGames()));
        $nbChart = 0;
        foreach ($serie->getGames() as $game) {
            $nbChart += $game->getNbChart();
        }
        $serie->setNbChart($nbChart);
    }

    /**
     * Batch delete bypasses GameAdminController::preDelete (scores/pictures guard).
     */
    protected function configureBatchActions(array $actions): array
    {
        unset($actions['delete']);
        return $actions;
    }

    /**
     * @param RouteCollectionInterface $collection
     */
    protected function configureRoutes(RouteCollectionInterface $collection): void
    {
        parent::configureRoutes($collection);
        $collection
            ->add('copy', $this->getRouterIdParameter() . '/copy')
            ->add('maj', $this->getRouterIdParameter() . '/maj')
            ->add('set-video-proof-only', $this->getRouterIdParameter() . '/set-video-proof-only')
            ->add('import-csv', $this->getRouterIdParameter() . '/import-csv')
            ->add('upload-picture', $this->getRouterIdParameter() . '/upload-picture')
            ->add('upload-picture-ajax', $this->getRouterIdParameter() . '/upload-picture-ajax')
            ->add('send-message', $this->getRouterIdParameter() . '/send-message');
    }

    public function configureActionButtons(array $buttonList, string $action, ?object $object = null): array
    {
        if (in_array($action, ['show', 'edit', 'acl']) && $object) {
            if ($this->getSecurity()->isGranted(self::ROLE_GAME_COPY)) {
                $buttonList['copy'] = [
                    'template' => '@VideoGamesRecordsCore/admin/action_button/btn.copy.html.twig',
                ];
            }
            $buttonList['set-video-proof-only'] = [
                'template' => '@VideoGamesRecordsCore/admin/action_button/btn.set_video_proof_only.html.twig',
            ];
            $buttonList['upload-picture'] = [
                'template' => '@VideoGamesRecordsCore/admin/action_button/btn.upload_picture.html.twig',
            ];
            $buttonList['add-group'] = [
                'template' => '@VideoGamesRecordsCore/admin/object/game/btn.add_group.html.twig',
            ];
            if ($this->getSecurity()->isGranted(self::ROLE_GAME_SEND_MESSAGE)) {
                $buttonList['send-message'] = [
                    'template' => '@VideoGamesRecordsCore/admin/action_button/btn.send_message.html.twig',
                ];
            }
        }
        return $buttonList;
    }

    /**
     * @param array<mixed> $sortValues
     * @return void
     */
    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues['_page'] = 1;
        $sortValues['_sort_order'] = 'DESC';
        $sortValues['_sort_by'] = 'id';
    }

    /**
     * @return string[]
     */
    protected function configureExportFields(): array
    {
        return ['id', 'libGameEn', 'libGameFr', 'serie', 'status', 'picture', 'platforms'];
    }


    /**
     * @param FormMapper $form
     */
    protected function configureFormFields(FormMapper $form): void
    {
        $form
            ->with('section.general.information', [
                'class' => 'col-md-6',
                'label' => 'section.general.information',
                'box_class' => 'box box-primary'
            ])
            ->add('serie', ModelAutocompleteType::class, [
                'property' => 'libSerie',
                'label' => 'game.form.serie',
                'required' => false,
                'btn_add' => false,
            ])
            ->add('libGameEn', TextType::class, [
                'label' => 'game.form.name.en',
                'required' => true,
            ])
            ->add('libGameFr', TextType::class, [
                'label' => 'game.form.name.fr',
                'required' => false,
            ])
            ->end()

            // Configuration et médias - 2ème colonne
            ->with('section.configuration', [
                'class' => 'col-md-6',
                'label' => 'section.configuration',
                'box_class' => 'box box-success'
            ])
            ->add('picture', TextType::class, [
                'label' => 'game.form.picture',
                'required' => false,
            ])
            ->add('downloadUrls', CollectionType::class, [
                'label' => 'game.form.downloadUrls',
                'required' => false,
                'by_reference' => false,
                'type_options' => [
                    'delete' => true,
                ]
            ], [
                'edit' => 'inline',
                'inline' => 'table',
                'admin_code' => 'vgrcorebundle_admin_game_download_url',
            ])
            ->add(
                'status',
                ChoiceType::class,
                [
                    'label' => 'game.form.status',
                    'choices' => GameStatus::getStatusChoices(),
                    'choice_value' => fn ($choice) => $choice instanceof \BackedEnum ? $choice->value : (string) $choice,
                ]
            )
            ->add('publishedAt', DateType::class, [
                'label' => 'game.form.publishedAt',
                'required' => false,
                'years' => range(2004, date('Y'))
            ])
            ->add('isRank', CheckboxType::class, [
                'label' => 'game.form.boolRanking',
                'required' => false,
            ])
            ->end()

            // Associations - 2 colonnes
            ->with('section.associations', [
                'class' => 'col-md-6',
                'label' => 'section.associations',
                'box_class' => 'box box-info'
            ])
            ->add('badge', ModelListType::class, [
                'btn_add' => true,
                'btn_list' => true,
                'btn_edit' => false,
                'btn_delete' => false,
                'btn_catalogue' => true,
                'label' => 'game.form.badge',
            ], [
                'admin_code' => 'sonata.admin.vgr.badge',
            ])
            ->add('forum', ModelListType::class, [
                'btn_add' => true,
                'btn_list' => true,
                'btn_edit' => false,
                'btn_delete' => false,
                'btn_catalogue' => true,
                'label' => 'game.form.forum',
            ])
            ->add('rules', null, [
                'required' => false,
                'expanded' => false,
                'label' => 'game.form.rules'
            ])
            ->add('igdbGame', ModelListType::class, [
                'btn_add' => false,
                'btn_list' => true,
                'btn_edit' => false,
                'btn_delete' => false,
                'btn_catalogue' => true,
                'label' => 'game.form.igdb_game',
            ])
            ->end()

            // Plateformes - 2ème colonne des associations
            ->with('section.platforms', [
                'class' => 'col-md-6',
                'label' => 'section.platforms',
                'box_class' => 'box box-warning'
            ])
            ->add(
                'platforms',
                null,
                [
                    'label' => 'game.form.platforms',
                    'required' => false,
                    'expanded' => false,
                    'query_builder' =>
                        function ($er) {
                            $qb = $er->createQueryBuilder('p');
                            $qb->orderBy('p.name', 'ASC');
                            return $qb;
                        }
                ]
            )
            ->end();

        $form
            ->with('game.form.groups', [
                'class' => 'col-md-12',
                'label' => 'game.form.groups',
                'box_class' => 'box box-default'
            ])
            ->add(
                'groups',
                CollectionType::class,
                [
                    'label' => 'game.form.groups',
                    'by_reference' => false,
                    'type_options' => [
                        'delete' => true,
                        'delete_options' => [
                            'type' => CheckboxType::class,
                            'type_options' => [
                                'mapped' => false,
                                'required' => false,
                            ]
                        ]
                    ],
                ],
                [
                    'edit' => 'inline',
                    'inline' => 'table',
                ]
            )
            ->end();
    }

    /**
     * @param DatagridMapper $filter
     */
    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $filter
            ->add('id', null, ['label' => 'game.filter.id'])
            ->add('serie', ModelFilter::class, [
                'field_type' => ModelAutocompleteType::class,
                'field_options' => ['property' => 'libSerie'],
                'label' => 'game.filter.serie'
            ])
            ->add('igdbGame', ModelFilter::class, [
                'field_type' => ModelAutocompleteType::class,
                'field_options' => ['property' => 'name'],
                'label' => 'game.filter.igdb_game'
            ])
            ->add('libGameEn', null, ['label' => 'game.filter.name.en'])
            ->add('libGameFr', null, ['label' => 'game.filter.name.fr'])
            ->add('nbChart', null, ['label' => 'game.filter.nbChart'])
            ->add(
                'platforms',
                null,
                [
                    'label' => 'game.filter.platforms',
                    'field_options' => [
                        'multiple' => true,
                    ]
                ]
            )
            ->add('status', ChoiceFilter::class, [
                'label' => 'game.filter.status',
                'field_type' => ChoiceType::class,
                'field_options' => [
                    'choices' => GameStatus::getStatusChoices(),
                    'multiple' => false,
                ]
            ])
            ->add('isRank', null, ['label' => 'game.filter.boolRanking']);
    }

    /**
     * @param ListMapper $list
     */
    protected function configureListFields(ListMapper $list): void
    {
        $btns = [
            'maj' => [
                'template' => '@VideoGamesRecordsCore/admin/object_maj_link.html.twig'
            ],
            'history' => [
                'template' => '@VideoGamesRecordsCore/admin/object/game/link.history.html.twig'
            ],
        ];
        if ($this->hasAccess('create')) {
            if ($this->getSecurity()->isGranted(self::ROLE_GAME_COPY)) {
                $btns['copy'] = [
                    'template' => '@VideoGamesRecordsCore/admin/object/game/link.copy.html.twig'
                ];
            }
            $btns['add_group'] = [
                'template' => '@VideoGamesRecordsCore/admin/object/game/link.add_group.html.twig'
            ];
        }

        $list
            ->addIdentifier('id', null, ['label' => 'game.list.id'])
            ->add('libGameEn', null, ['label' => 'game.list.game.en', 'editable' => true])
            //->add('libGameFr', null, ['label' => 'game.list.game.fr', 'editable' => true])
            ->add('igdbGame', null, [
                'label' => 'game.list.igdb_game',
            ])
            ->add('platforms', null, ['label' => 'game.list.platforms'])
            ->add(
                'picture',
                null,
                [
                    'label' => 'game.list.picture',
                    'template' => '@VideoGamesRecordsCore/admin/list/game_picture_upload.html.twig',
                ]
            )
            ->add(
                'badge.picture',
                null,
                [
                    'label' => 'game.list.badge',
                    'template' => '@VideoGamesRecordsCore/admin/list/game_badge_upload.html.twig',
                ]
            )
            ->add(
                'status',
                'enum',
                [
                    'label' => 'game.list.status',
                    'editable' => true,
                    'class' => GameStatus::class,
                    'choices' => GameStatus::getReverseStatusChoices(),
                ]
            )
            ->add('_action', 'actions', [
                'actions' => array_merge(
                    [
                        'show' => [],
                        'edit' => [],
                        'groups' => [
                            'template' => '@VideoGamesRecordsCore/admin/object/game/link.groups.html.twig'
                        ]
                    ],
                    $btns
                )
            ]);
    }

    /**
     * @param ShowMapper $show
     */
    protected function configureShowFields(ShowMapper $show): void
    {
        $show
            ->add('id', null, ['label' => 'game.show.id'])
            ->add('libGameEn', null, ['label' => 'game.show.name.en'])
            ->add('libGameFr', null, ['label' => 'game.show.name.fr'])
            ->add('igdbGame', null, ['label' => 'game.show.igdb_game'])
            ->add('platforms', null, ['label' => 'game.show.platforms'])
            ->add('nbChart', null, ['label' => 'game.show.nbChart'])
            ->add('nbVideo', null, ['label' => 'game.show.nbVideo'])
            ->add('downloadUrls', null, ['label' => 'game.show.downloadUrls'])
            ->add('picture', null, ['label' => 'game.show.picture'])
            ->add('badge', null, ['label' => 'game.show.badge'])
            ->add('status', null, ['label' => 'game.show.status'])
            ->add('forum', null, ['label' => 'game.show.forum'])
            ->add('groups', null, ['label' => 'game.show.groups']);
    }
}
