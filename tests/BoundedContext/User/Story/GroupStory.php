<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\User\Story;

use App\Tests\BoundedContext\User\Factory\GroupFactory;
use Zenstruck\Foundry\Story;

/**
 * @method static object admin()
 */
final class GroupStory extends Story
{
    public function build(): void
    {
        $this->addState('admin', GroupFactory::admin()->create(['id' => 1]));
    }
}
