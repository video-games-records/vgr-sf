<?php

declare(strict_types=1);

namespace App\BoundedContext\VideoGamesRecords\Core\Application\Manager;

use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerConsole;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerConsoleRepository;
use App\SharedKernel\Infrastructure\FileSystem\Manager\PictureUploadManager;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use League\Flysystem\FilesystemException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;

readonly class PlayerConsoleManager
{
    public function __construct(
        private EntityManagerInterface $em,
        private PlayerConsoleRepository $playerConsoleRepository,
        private PictureUploadManager $pictureUploadManager,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Adds a console at the end of its player's collection.
     */
    public function add(PlayerConsole $console, ?UploadedFile $picture): void
    {
        $consoles = $this->playerConsoleRepository->findByPlayer($console->getPlayer());
        $last = end($consoles);
        $console->setPosition($last === false ? 1 : $last->getPosition() + 1);

        $this->save($console, $picture, false);
    }

    /**
     * A new picture replaces the current one, whatever $removePicture says.
     */
    public function update(PlayerConsole $console, ?UploadedFile $picture, bool $removePicture): void
    {
        $this->save($console, $picture, $removePicture);
    }

    public function remove(PlayerConsole $console): void
    {
        $position = 1;
        foreach ($this->playerConsoleRepository->findByPlayer($console->getPlayer()) as $other) {
            if ($other !== $console) {
                $other->setPosition($position++);
            }
        }

        $this->em->remove($console);
        $this->em->flush();

        $this->deletePicture($console, $console->getPicture());
    }

    /**
     * @param list<int> $ids every console id of the player, in the new order
     * @throws InvalidArgumentException when the list is not exactly the player's collection
     */
    public function reorder(Player $player, array $ids): void
    {
        $consoles = [];
        foreach ($this->playerConsoleRepository->findByPlayer($player) as $console) {
            $consoles[(int) $console->getId()] = $console;
        }

        $expected = array_keys($consoles);
        $actual = $ids;
        sort($expected);
        sort($actual);
        if ($actual !== $expected) {
            throw new InvalidArgumentException('The list does not match the consoles of the player.');
        }

        foreach ($ids as $index => $id) {
            $consoles[$id]->setPosition($index + 1);
        }
        $this->em->flush();
    }

    private function save(PlayerConsole $console, ?UploadedFile $picture, bool $removePicture): void
    {
        $oldPicture = $console->getPicture();
        $newPicture = null;

        if ($picture !== null) {
            $newPicture = $this->pictureUploadManager->upload(
                $picture,
                $this->getDirectory($console),
                bin2hex(random_bytes(16))
            );
            $console->setPicture($newPicture);
        } elseif ($removePicture) {
            $console->setPicture(null);
        }

        try {
            $this->em->persist($console);
            $this->em->flush();
        } catch (Throwable $e) {
            $this->deletePicture($console, $newPicture);
            throw $e;
        }

        if ($console->getPicture() !== $oldPicture) {
            $this->deletePicture($console, $oldPicture);
        }
    }

    /**
     * The database is already up to date at this point: a leftover file must not fail the request.
     */
    private function deletePicture(PlayerConsole $console, ?string $picture): void
    {
        if ($picture === null) {
            return;
        }

        try {
            $this->pictureUploadManager->delete($this->getDirectory($console), $picture);
        } catch (FilesystemException $e) {
            $this->logger->error('Unable to delete a console picture.', [
                'directory' => $this->getDirectory($console),
                'picture' => $picture,
                'exception' => $e,
            ]);
        }
    }

    private function getDirectory(PlayerConsole $console): string
    {
        return 'player-console/' . $console->getPlayer()->getId();
    }
}
