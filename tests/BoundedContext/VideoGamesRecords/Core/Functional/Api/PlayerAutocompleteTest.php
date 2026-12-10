<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\VideoGamesRecords\Core\Functional\Api;

use App\Tests\BoundedContext\VideoGamesRecords\Core\Factory\PlayerFactory;

/**
 * Public endpoint: results must be bounded (no full player dump / unbounded hydration).
 */
class PlayerAutocompleteTest extends AbstractFunctionalTestCase
{
    public function testResultsAreLimited(): void
    {
        for ($i = 0; $i < 55; ++$i) {
            PlayerFactory::createOne(['pseudo' => sprintf('Autolimit%02d', $i)]);
        }

        $response = $this->apiClient->request('GET', '/api/players/autocomplete?' . http_build_query(['query' => 'Autolimit']));

        $this->assertResponseIsSuccessful();
        $this->assertCount(50, $response->toArray());
    }

    public function testEmptyQueryReturnsNothing(): void
    {
        PlayerFactory::createOne(['pseudo' => 'Autoempty']);

        $response = $this->apiClient->request('GET', '/api/players/autocomplete?query=');

        $this->assertResponseIsSuccessful();
        $this->assertSame([], $response->toArray());
    }
}
