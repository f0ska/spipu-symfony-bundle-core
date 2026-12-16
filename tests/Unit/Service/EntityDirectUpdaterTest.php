<?php

declare(strict_types=1);

namespace Spipu\CoreBundle\Tests\Unit\Service;

use DateTimeInterface;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Spipu\CoreBundle\Entity\EntityInterface;
use Spipu\CoreBundle\Entity\TimestampableInterface;
use Spipu\CoreBundle\Entity\TimestampableTrait;
use Spipu\CoreBundle\Exception\EntityDirectUpdaterException;
use Spipu\CoreBundle\Service\EntityDirectUpdater;

#[AllowMockObjectsWithoutExpectations]
#[CoversClass(EntityDirectUpdater::class)]
class EntityDirectUpdaterTest extends TestCase
{
    private function getEntityManager(
        Connection $connection,
        string $className = EntityDirectUpdaterEntity::class
    ): EntityManagerInterface {
        $metadata = new ClassMetadata($className);
        $metadata->initializeReflection(new RuntimeReflectionService());
        $metadata->setPrimaryTable(['name' => 'my_table']);
        $metadata->mapField(['fieldName' => 'id', 'id' => true, 'type' => 'integer', 'columnName' => 'entity_id']);
        $metadata->mapField(['fieldName' => 'lastMessage', 'type' => 'string', 'columnName' => 'last_message']);
        $metadata->mapField(['fieldName' => 'enabled', 'type' => 'boolean', 'columnName' => 'is_enabled']);
        if (is_a($className, TimestampableInterface::class, true)) {
            $metadata->mapField(['fieldName' => 'updatedAt', 'type' => 'datetime', 'columnName' => 'updated_at']);
        }
        $metadata->wakeupReflection(new RuntimeReflectionService());

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getClassMetadata')->willReturn($metadata);
        $entityManager->method('getConnection')->willReturn($connection);
        $entityManager->expects($this->never())->method('flush');

        return $entityManager;
    }

    public function testUpdateOnlyTheAskedFields(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection
            ->expects($this->once())
            ->method('update')
            ->with(
                'my_table',
                ['last_message' => 'The message'],
                ['entity_id' => 42],
                ['entity_id' => 'integer', 'last_message' => 'string']
            )
            ->willReturn(1);

        (new EntityDirectUpdater($this->getEntityManager($connection)))->update(
            new EntityDirectUpdaterEntity(42),
            ['lastMessage']
        );
    }

    public function testUpdateTimestampableEntity(): void
    {
        $entity = new EntityDirectUpdaterTimestampableEntity(42);
        $this->assertNull($entity->getUpdatedAt());

        $connection = $this->createMock(Connection::class);
        $connection
            ->expects($this->once())
            ->method('update')
            ->willReturnCallback(
                function (string $table, array $data, array $criteria, array $types) use ($entity): int {
                    $this->assertSame(['last_message', 'updated_at'], array_keys($data));
                    $this->assertInstanceOf(DateTimeInterface::class, $data['updated_at']);
                    $this->assertSame($entity->getUpdatedAt(), $data['updated_at']);
                    $this->assertSame('datetime', $types['updated_at']);
                    return 1;
                }
            );

        $entityManager = $this->getEntityManager($connection, EntityDirectUpdaterTimestampableEntity::class);
        (new EntityDirectUpdater($entityManager))->update($entity, ['lastMessage']);
    }

    public function testUpdateWithoutIdentifier(): void
    {
        $this->expectFailure('An entity without identifier can not be updated', null, ['lastMessage']);
    }

    public function testUpdateUnknownField(): void
    {
        $this->expectFailure('Unknown field [wrong]', 42, ['lastMessage', 'wrong']);
    }

    public function testUpdateWithoutField(): void
    {
        $this->expectFailure('At least one field is required', 42, []);
    }

    private function expectFailure(string $message, ?int $entityId, array $fields): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->never())->method('update');

        $this->expectException(EntityDirectUpdaterException::class);
        $this->expectExceptionMessage($message);

        (new EntityDirectUpdater($this->getEntityManager($connection)))->update(
            new EntityDirectUpdaterEntity($entityId),
            $fields
        );
    }
}

class EntityDirectUpdaterEntity implements EntityInterface
{
    public ?int $id;
    public string $lastMessage = 'The message';
    public bool $enabled = true;

    public function __construct(?int $id)
    {
        $this->id = $id;
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}

class EntityDirectUpdaterTimestampableEntity extends EntityDirectUpdaterEntity implements TimestampableInterface
{
    use TimestampableTrait;
}
