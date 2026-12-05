<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Integration\Application\MessageHandler;

use App\BoundedContext\VideoGamesRecords\Core\Application\Message\Player\DeletePlayerScores;
use App\BoundedContext\VideoGamesRecords\Core\Application\MessageHandler\Player\DeletePlayerScoresHandler;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Chart;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerChart;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\PlayerChartStatusEnum;
use App\BoundedContext\VideoGamesRecords\Proof\Domain\Entity\Picture;
use App\BoundedContext\VideoGamesRecords\Proof\Domain\Entity\Proof;
use App\BoundedContext\VideoGamesRecords\Proof\Domain\Entity\ProofRequest;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\ChartFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerChartFactory;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class DeletePlayerScoresHandlerTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private EntityManagerInterface $em;
    private DeletePlayerScoresHandler $handler;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $handler = static::getContainer()->get(DeletePlayerScoresHandler::class);
        $this->assertInstanceOf(EntityManagerInterface::class, $em);
        $this->assertInstanceOf(DeletePlayerScoresHandler::class, $handler);
        $this->em = $em;
        $this->handler = $handler;
    }

    public function testDeletesOnlyThePlayerScoresProofsAndPictures(): void
    {
        $chart1 = ChartFactory::createOne();
        $chart2 = ChartFactory::createOne();
        $player = PlayerFactory::createOne();
        $other = PlayerFactory::createOne();

        $score1 = PlayerChartFactory::new()->forPlayer($player)->forChart($chart1)->create();
        PlayerChartFactory::new()->forPlayer($player)->forChart($chart2)->create();
        $otherScore = PlayerChartFactory::new()->forPlayer($other)->forChart($chart1)->create();

        $chart1Id = (int) $chart1->getId();
        $playerId = (int) $player->getId();
        $otherScoreId = (int) $otherScore->getId();

        /** @var PlayerChart $score1Entity */
        $score1Entity = $this->em->find(PlayerChart::class, $score1->getId());
        /** @var Player $playerEntity */
        $playerEntity = $this->em->find(Player::class, $playerId);
        /** @var Chart $chart1Entity */
        $chart1Entity = $this->em->find(Chart::class, $chart1Id);
        /** @var Player $otherEntity */
        $otherEntity = $this->em->find(Player::class, $other->getId());

        $game = $chart1Entity->getGroup()->getGame();
        $picture = (new Picture())->setPath($playerId . '/1/a.png')->setHash('hash-player')
            ->setPlayer($playerEntity)->setGame($game);
        $otherPicture = (new Picture())->setPath($other->getId() . '/1/b.png')->setHash('hash-other')
            ->setPlayer($otherEntity)->setGame($game);
        $this->em->persist($picture);
        $this->em->persist($otherPicture);
        $otherProof = (new Proof())->setPlayer($otherEntity)->setChart($chart1Entity)->setPicture($otherPicture);
        $this->em->persist($otherProof);

        // A proof request on the score, referenced by an older (detached) proof
        // (ProofRequestListener switches the score to request-pending, so flush it first)
        $proofRequest = (new ProofRequest())->setPlayerChart($score1Entity)->setPlayerRequesting($playerEntity);
        $this->em->persist($proofRequest);
        $oldProof = (new Proof())->setPlayer($playerEntity)->setChart($chart1Entity)->setProofRequest($proofRequest);
        $this->em->persist($oldProof);
        $this->em->flush();

        // Current proof of the score (PROVED: with status NONE, PlayerChartListener::preUpdate detaches it)
        $proof = (new Proof())->setPlayer($playerEntity)->setChart($chart1Entity)->setPicture($picture);
        $this->em->persist($proof);
        $score1Entity->setStatus(PlayerChartStatusEnum::PROVED);
        $score1Entity->setProof($proof);
        $this->em->flush();

        $proofId = (int) $proof->getId();
        $oldProofId = (int) $oldProof->getId();
        $otherProofId = (int) $otherProof->getId();
        $pictureId = (int) $picture->getId();
        $otherPictureId = (int) $otherPicture->getId();
        $nbPostBefore = $chart1Entity->getNbPost();
        $this->em->clear();

        ($this->handler)(new DeletePlayerScores($playerId));

        $remaining = $this->em->getRepository(PlayerChart::class)->findBy(['player' => $playerId]);
        $this->assertCount(0, $remaining);
        $this->assertNotNull($this->em->find(PlayerChart::class, $otherScoreId));

        // Proofs are kept until the last batch, the ones linked to a deleted proof request are detached
        $this->assertNotNull($this->em->find(Proof::class, $proofId));
        /** @var Proof|null $oldProofAfter */
        $oldProofAfter = $this->em->find(Proof::class, $oldProofId);
        $this->assertNotNull($oldProofAfter);
        $this->assertNull($oldProofAfter->getProofRequest());

        /** @var Chart $chart1After */
        $chart1After = $this->em->find(Chart::class, $chart1Id);
        $this->assertSame($nbPostBefore - 1, $chart1After->getNbPost());

        // Next batch: nothing left, finalizes the player
        ($this->handler)(new DeletePlayerScores($playerId, 2));
        $this->em->clear(); // proofs/pictures are deleted with SQL, drop the entities loaded above
        /** @var Player $playerAfter */
        $playerAfter = $this->em->find(Player::class, $playerId);
        $this->assertSame(0, $playerAfter->getNbChartDisabled());

        // All proofs of the player and their pictures are deleted, other players are untouched
        $this->assertNull($this->em->find(Proof::class, $proofId));
        $this->assertNull($this->em->find(Proof::class, $oldProofId));
        $this->assertNull($this->em->find(Picture::class, $pictureId));
        $this->assertNotNull($this->em->find(Proof::class, $otherProofId));
        $this->assertNotNull($this->em->find(Picture::class, $otherPictureId));
    }
}
