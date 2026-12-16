<?php

declare(strict_types=1);

namespace Spipu\CoreBundle\Tests\Unit\Entity;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Spipu\CoreBundle\Entity\PositionInterface;
use Spipu\CoreBundle\Entity\PositionTrait;

#[CoversNothing]
#[AllowMockObjectsWithoutExpectations]
class PositionTest extends TestCase
{
    public function testEntity(): void
    {
        $entity = new PositionEntity(10);
        $this->assertSame(10, $entity->getPosition());
    }
}

class PositionEntity implements PositionInterface
{
    use PositionTrait;

    public function __construct(int $position)
    {
        $this->setPosition($position);
    }
}
