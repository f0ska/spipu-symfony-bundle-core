<?php

declare(strict_types=1);

namespace Spipu\CoreBundle\Tests\Unit\Service;

use DateTimeInterface;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\EntityManagerClosed;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Spipu\CoreBundle\Entity\EntityInterface;
use Spipu\CoreBundle\Entity\TimestampableInterface;
use Spipu\CoreBundle\Entity\TimestampableTrait;
use Spipu\CoreBundle\Exception\EntityDirectUpdaterException;
use Spipu\CoreBundle\Service\ConnectionQuoterFactory;
use Spipu\CoreBundle\Service\EntityDirectUpdater;
use Throwable;

#[AllowMockObjectsWithoutExpectations]
#[CoversClass(EntityDirectUpdater::class)]
class EntityDirectUpdaterTest extends TestCase
{
    private function getService(EntityManagerInterface $entityManager): EntityDirectUpdater
    {
        return new EntityDirectUpdater($entityManager, new ConnectionQuoterFactory());
    }

    private function getQuotingConnection(): Connection&MockObject
    {
        $connection = $this->createMock(Connection::class);
        $connection
            ->method('quoteSingleIdentifier')
            ->willReturnCallback(fn (string $identifier): string => '`' . $identifier . '`');

        return $connection;
    }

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
        $connection = $this->getQuotingConnection();
        $connection
            ->expects($this->once())
            ->method('update')
            ->with(
                '`my_table`',
                ['`last_message`' => 'The message'],
                ['`entity_id`' => 42],
                ['`entity_id`' => 'integer', '`last_message`' => 'string']
            )
            ->willReturn(1);

        $this->getService($this->getEntityManager($connection))->update(
            new EntityDirectUpdaterEntity(42),
            ['lastMessage']
        );
    }

    public function testUpdateTimestampableEntity(): void
    {
        $entity = new EntityDirectUpdaterTimestampableEntity(42);
        $this->assertNull($entity->getUpdatedAt());

        $connection = $this->getQuotingConnection();
        $connection
            ->expects($this->once())
            ->method('update')
            ->willReturnCallback(
                function (string $table, array $data, array $criteria, array $types) use ($entity): int {
                    $this->assertSame(['`last_message`', '`updated_at`'], array_keys($data));
                    $this->assertInstanceOf(DateTimeInterface::class, $data['`updated_at`']);
                    $this->assertSame($entity->getUpdatedAt(), $data['`updated_at`']);
                    $this->assertSame('datetime', $types['`updated_at`']);
                    return 1;
                }
            );

        $entityManager = $this->getEntityManager($connection, EntityDirectUpdaterTimestampableEntity::class);
        $this->getService($entityManager)->update($entity, ['lastMessage']);
    }

    public function testUpdateWithReservedNames(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement('CREATE TABLE "order" ("index" INTEGER PRIMARY KEY, "group" VARCHAR(255))');
        $connection->executeStatement('INSERT INTO "order" VALUES (41, \'before\'), (42, \'before\')');

        $metadata = new ClassMetadata(EntityDirectUpdaterEntity::class);
        $metadata->initializeReflection(new RuntimeReflectionService());
        $metadata->setPrimaryTable(['name' => 'order']);
        $metadata->mapField(['fieldName' => 'id', 'id' => true, 'type' => 'integer', 'columnName' => 'index']);
        $metadata->mapField(['fieldName' => 'lastMessage', 'type' => 'string', 'columnName' => 'group']);
        $metadata->wakeupReflection(new RuntimeReflectionService());

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getClassMetadata')->willReturn($metadata);
        $entityManager->method('getConnection')->willReturn($connection);

        $this->getService($entityManager)->update(new EntityDirectUpdaterEntity(42), ['lastMessage']);

        $this->assertSame(
            [41 => 'before', 42 => 'The message'],
            $connection->fetchAllKeyValue('SELECT "index", "group" FROM "order" ORDER BY "index"')
        );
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

    public function testFlushOrCloseWithoutError(): void
    {
        $this->assertNull($this->flushOrClose(0, null, true, false));
    }

    public function testFlushOrCloseWithFlushError(): void
    {
        $exception = new RuntimeException('The flush error');

        $this->assertSame($exception, $this->flushOrClose(0, $exception, true, true));
    }

    public function testFlushOrCloseAlreadyClosed(): void
    {
        $this->assertNull($this->flushOrClose(0, EntityManagerClosed::create(), true, true));
    }

    public function testFlushOrCloseWithOpenTransactions(): void
    {
        $this->assertNull($this->flushOrClose(2, null, false, true));
    }

    public function testFlushOrCloseWithRollBackError(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('getTransactionNestingLevel')->willReturn(1);
        $connection->method('rollBack')->willThrowException(new RuntimeException('The rollback error'));
        $connection->expects($this->once())->method('close');

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $entityManager->expects($this->once())->method('close');

        $this->assertNull($this->getService($entityManager)->flushOrClose());
    }

    private function flushOrClose(
        int $nbTransactions,
        ?Throwable $flushException,
        bool $isFlushed,
        bool $isClosed
    ): ?Throwable {
        // With "auto_commit: false", a transaction is always active, even after a rollback.
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn($nbTransactions > 0);
        $connection->method('getTransactionNestingLevel')->willReturn($nbTransactions);
        $connection->expects($this->exactly($nbTransactions))->method('rollBack');
        $connection->expects($this->never())->method('close');

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $entityManager->expects($isClosed ? $this->once() : $this->never())->method('close');
        $flush = $entityManager->expects($isFlushed ? $this->once() : $this->never())->method('flush');
        if ($flushException !== null) {
            $flush->willThrowException($flushException);
        }

        return $this->getService($entityManager)->flushOrClose();
    }

    private function expectFailure(string $message, ?int $entityId, array $fields): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->never())->method('update');

        $this->expectException(EntityDirectUpdaterException::class);
        $this->expectExceptionMessage($message);

        $this->getService($this->getEntityManager($connection))->update(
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
