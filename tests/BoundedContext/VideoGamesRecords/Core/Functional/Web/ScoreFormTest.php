<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Functional\Web;

use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\ValueObject\PlayerScoreBanEnum;
use App\BoundedContext\VideoGamesRecords\Core\Infrastructure\Doctrine\Repository\PlayerRepository;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Story\DefaultGameStory;
use Doctrine\ORM\EntityManagerInterface;

class ScoreFormTest extends AbstractWebFunctionalTestCase
{
    public function testScoreFormRequiresAuthentication(): void
    {
        $game = DefaultGameStory::mario();

        $url = sprintf('/en/game/%d-%s/scores', $game->getId(), $game->getSlug());
        $this->client->request('GET', $url);

        // Unauthenticated users are redirected to login
        $this->assertResponseRedirects();
        $this->assertStringContainsString('login', $this->client->getResponse()->headers->get('Location') ?? '');
    }

    public function testScoreFormDisplaysForAuthenticatedPlayer(): void
    {
        $user = $this->getPlayerUser();
        $game = DefaultGameStory::mario();

        $this->client->loginUser($user, 'user');

        $url = sprintf('/en/game/%d-%s/scores', $game->getId(), $game->getSlug());
        $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
    }

    public function testScoreFormIsForbiddenForBannedPlayer(): void
    {
        $user = $this->getPlayerUser();
        $game = DefaultGameStory::mario();

        /** @var PlayerRepository $playerRepository */
        $playerRepository = static::getContainer()->get(PlayerRepository::class);
        $player = $playerRepository->getPlayerFromUser($user);
        $this->assertInstanceOf(Player::class, $player);
        $player->setScoreBan(PlayerScoreBanEnum::MANUAL);

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->flush();

        $this->client->loginUser($user, 'user');

        // Score form is forbidden
        $this->client->request('GET', sprintf('/en/game/%d-%s/scores', $game->getId(), $game->getSlug()));
        $this->assertResponseStatusCodeSame(403);

        // Game page shows the site-wide ban banner instead of the submit button
        $this->client->request('GET', sprintf('/en/game/%d-%s', $game->getId(), $game->getSlug()));
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.alert-danger', 'Your score submission has been suspended by the staff.');
        $this->assertSelectorNotExists(sprintf('a[href$="/game/%d-%s/scores"]', $game->getId(), $game->getSlug()));
    }

    public function testAutoBannedPlayerSeesBannerWithProofsLink(): void
    {
        $user = $this->getPlayerUser();
        $game = DefaultGameStory::mario();

        /** @var PlayerRepository $playerRepository */
        $playerRepository = static::getContainer()->get(PlayerRepository::class);
        $player = $playerRepository->getPlayerFromUser($user);
        $this->assertInstanceOf(Player::class, $player);
        $player->setScoreBan(PlayerScoreBanEnum::AUTO);

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->flush();

        $this->client->loginUser($user, 'user');
        $this->client->request('GET', sprintf('/en/game/%d-%s', $game->getId(), $game->getSlug()));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.alert-warning', 'automatically suspended');
        $this->assertSelectorExists('.alert-warning a[href$="/my-proofs"]');
    }

    public function testEmptyScoreSubmissionRedirectsWithWarning(): void
    {
        $user = $this->getPlayerUser();
        $game = DefaultGameStory::mario();

        $this->client->loginUser($user, 'user');

        $url = sprintf('/en/game/%d-%s/scores', $game->getId(), $game->getSlug());
        $crawler = $this->client->request('GET', $url);

        $form = $crawler->filter('form#score-form')->form();
        $this->client->submit($form, []);

        // Empty submission redirects back (URL may include query params like ?page=1)
        $this->assertResponseRedirects();
        $this->assertStringContainsString(
            sprintf('/en/game/%d-%s/scores', $game->getId(), $game->getSlug()),
            $this->client->getResponse()->headers->get('Location') ?? ''
        );
    }
}
