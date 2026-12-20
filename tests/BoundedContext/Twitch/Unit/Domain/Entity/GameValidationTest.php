<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\Twitch\Unit\Domain\Entity;

use App\BoundedContext\Twitch\Domain\Entity\Game;
use DateTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

class GameValidationTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function gameProvider(): iterable
    {
        yield 'valid' => ['12345', 'Final Fantasy XIV', []];
        yield 'empty name' => ['12345', '', ['name']];
        yield 'blank name' => ['12345', '   ', ['name']];
        yield 'empty Twitch ID' => ['', 'Final Fantasy XIV', ['externalId']];
        yield 'stream without category' => ['', '', ['externalId', 'name']];
    }

    /**
     * @param list<string> $expectedInvalidFields
     */
    #[DataProvider('gameProvider')]
    public function testNameAndTwitchIdAreRequired(string $externalId, string $name, array $expectedInvalidFields): void
    {
        $game = (new Game())->setExternalId($externalId)->setName($name)->setLastStreamAt(new DateTime());
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        $invalidFields = [];
        foreach ($validator->validate($game) as $violation) {
            $invalidFields[] = $violation->getPropertyPath();
        }
        sort($invalidFields);

        $this->assertSame($expectedInvalidFields, $invalidFields);
    }
}
