<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\Twitch\Integration\Application;

use App\BoundedContext\Twitch\Domain\Entity\Channel;
use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;

class LinkPlayerChannelsCommandTest extends KernelTestCase
{
    use Factories;

    public function testLinksExistingPlayersAndReportsWhatItCouldNot(): void
    {
        $kernel = self::bootKernel();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $unique = substr(uniqid(), -8);

        $valid = PlayerFactory::createOne(['pseudo' => 'Valid' . $unique]);
        $invalid = PlayerFactory::createOne(['pseudo' => 'Invalid' . $unique]);
        $first = PlayerFactory::createOne(['pseudo' => 'First' . $unique]);
        $second = PlayerFactory::createOne(['pseudo' => 'Second' . $unique]);
        // Values typed before the listener existed: written without going through the ORM.
        $values = [
            [$valid->getId(), 'https://twitch.tv/valid' . $unique],
            [$invalid->getId(), 'foo bar'],
            [$first->getId(), 'shared' . $unique],
            [$second->getId(), 'Shared' . $unique],
        ];
        foreach ($values as [$id, $twitch]) {
            $em->getConnection()->executeStatement('UPDATE vgr_player SET twitch = ? WHERE id = ?', [$twitch, $id]);
        }
        $em->clear();

        $tester = new CommandTester((new Application($kernel))->find('vgr:twitch:link-player-channels'));

        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        $output = $tester->getDisplay();
        $this->assertStringContainsString('Invalid' . $unique, $output);
        $this->assertStringContainsString('Second' . $unique, $output);
        $this->assertStringNotContainsString('Valid' . $unique, $output);
        $this->assertSame($valid->getId(), $this->ownerOf($em, 'valid' . $unique));
        $this->assertSame($first->getId(), $this->ownerOf($em, 'shared' . $unique));

        $tester->execute([]);
        $this->assertMatchesRegularExpression('/created\s*:?\s*0\b/i', $tester->getDisplay());
    }

    private function ownerOf(EntityManagerInterface $em, string $login): ?int
    {
        $channel = $em->getRepository(Channel::class)->findOneBy(['username' => $login]);

        return $channel?->getPlayer()?->getId();
    }
}
