<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Presentation\Form;

use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Platform;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerConsole;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlatformRepository;
use App\SharedKernel\Infrastructure\FileSystem\JpegInspector;
use App\SharedKernel\Infrastructure\FileSystem\Manager\PictureUploadManager;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Adds a console when the "player" option is set, edits an existing one otherwise.
 *
 * @extends AbstractType<PlayerConsole>
 */
class PlayerConsoleType extends AbstractType
{
    private const array MIME_TYPES = ['image/jpeg', 'image/png'];

    /** Checked before the image is decoded: a tiny file can need gigabytes of memory once decoded. */
    private const int MAX_PIXELS = 25_000_000;

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $player = $options['player'];
        if ($player instanceof Player) {
            $builder->add('platform', EntityType::class, [
                'label' => 'console.form.platform.label',
                'class' => Platform::class,
                'choice_label' => 'name',
                'placeholder' => 'console.form.platform.placeholder',
                'query_builder' => static fn (PlatformRepository $repository): QueryBuilder
                    => $repository->createAvailableForPlayerQueryBuilder($player),
            ]);
        }

        $builder
            ->add('comment', TextType::class, [
                'label' => 'console.form.comment.label',
                'required' => false,
            ])
            ->add('picture', FileType::class, [
                'label' => 'console.form.picture.label',
                'help' => 'console.form.picture.help',
                'mapped' => false,
                'required' => false,
                'attr' => ['accept' => implode(',', self::MIME_TYPES)],
                'constraints' => [
                    new Assert\Image(
                        maxSize: PictureUploadManager::MAX_FILE_SIZE,
                        mimeTypes: self::MIME_TYPES,
                        maxPixels: self::MAX_PIXELS,
                        maxSizeMessage: $this->trans('console.error.picture_size'),
                        mimeTypesMessage: $this->trans('console.error.picture_type'),
                        sizeNotDetectedMessage: $this->trans('console.error.picture_invalid'),
                        maxPixelsMessage: $this->trans('console.error.picture_dimensions'),
                    ),
                    new Assert\Callback($this->validateJpeg(...)),
                ],
            ]);

        $console = $builder->getData();
        if ($console instanceof PlayerConsole && $console->getPicture() !== null) {
            $builder->add('removePicture', CheckboxType::class, [
                'label' => 'console.form.remove_picture',
                'mapped' => false,
                'required' => false,
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PlayerConsole::class,
            'player' => null,
            'translation_domain' => 'VgrCore',
        ]);
        $resolver->setAllowedTypes('player', ['null', Player::class]);
    }

    private function validateJpeg(?UploadedFile $file, ExecutionContextInterface $context): void
    {
        if ($file === null || !$file->isValid() || $file->getMimeType() !== 'image/jpeg') {
            return;
        }

        if (!JpegInspector::isComplete($file->getContent())) {
            $context->addViolation($this->trans('console.error.picture_invalid'));
        }
    }

    private function trans(string $key): string
    {
        return $this->translator->trans($key, [], 'VgrCore');
    }
}
