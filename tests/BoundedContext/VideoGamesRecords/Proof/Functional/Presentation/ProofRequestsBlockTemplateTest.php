<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Proof\Functional\Presentation;

use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Chart;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Game;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Group;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\Player;
use App\BoundedContext\VideoGamesRecords\Core\Domain\Entity\PlayerChart;
use App\BoundedContext\VideoGamesRecords\Proof\Domain\Entity\ProofRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * The proof request message is typed by any registered player and rendered on the admin dashboard:
 * it must never be output as HTML (stored XSS against admins).
 */
class ProofRequestsBlockTemplateTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function maliciousMessages(): iterable
    {
        yield 'short message' => ['<img src=x onerror="alert(1)">'];
        yield 'long message' => ['<img src=x onerror="alert(1)">' . str_repeat('a', 150)];
    }

    #[DataProvider('maliciousMessages')]
    public function testMessageIsEscaped(string $message): void
    {
        self::bootKernel();
        /** @var Environment $twig */
        $twig = self::getContainer()->get('twig');

        $html = $twig->render('@VideoGamesRecordsProof/admin/block/proof_requests.html.twig', [
            'proofRequests' => [$this->createProofRequest($message)],
            'totalRequests' => 1,
            'block' => null,
            'settings' => [],
        ]);

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('onerror=', $html);
    }

    public function testLineBreaksAreKept(): void
    {
        self::bootKernel();
        /** @var Environment $twig */
        $twig = self::getContainer()->get('twig');

        $html = $twig->render('@VideoGamesRecordsProof/admin/block/proof_requests.html.twig', [
            'proofRequests' => [$this->createProofRequest("first line\nsecond line")],
            'totalRequests' => 1,
            'block' => null,
            'settings' => [],
        ]);

        $this->assertStringContainsString("first line<br />\nsecond line", $html);
    }

    private function createProofRequest(string $message): ProofRequest
    {
        $game = $this->createStub(Game::class);
        $game->method('getName')->willReturn('Game');
        $group = $this->createStub(Group::class);
        $group->method('getGame')->willReturn($game);
        $group->method('getName')->willReturn('Group');
        $chart = $this->createStub(Chart::class);
        $chart->method('getGroup')->willReturn($group);
        $chart->method('getName')->willReturn('Chart');
        $player = $this->createStub(Player::class);
        $player->method('getPseudo')->willReturn('player');
        $playerChart = $this->createStub(PlayerChart::class);
        $playerChart->method('getChart')->willReturn($chart);
        $playerChart->method('getPlayer')->willReturn($player);

        $proofRequest = new ProofRequest();
        $proofRequest->setPlayerChart($playerChart);
        $proofRequest->setPlayerRequesting($player);
        $proofRequest->setPlayerResponding($player);
        $proofRequest->setMessage($message);
        $proofRequest->setCreatedAt(new \DateTime());
        (new \ReflectionProperty(ProofRequest::class, 'id'))->setValue($proofRequest, 1);

        return $proofRequest;
    }
}
