<?php

/**
 * This file is part of a Spipu Bundle
 *
 * (c) Laurent Minguet
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Spipu\CoreBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\EntityManagerClosed;
use Spipu\CoreBundle\Entity\EntityInterface;
use Spipu\CoreBundle\Entity\TimestampableInterface;
use Spipu\CoreBundle\Exception\EntityDirectUpdaterException;
use Throwable;

/**
 * A closed entity manager can not flush anymore, but its metadata and its connection are still usable
 */
class EntityDirectUpdater
{
    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    /**
     * @param EntityInterface $entity
     * @param string[] $fields
     * @return void
     * @throws EntityDirectUpdaterException
     */
    public function update(EntityInterface $entity, array $fields): void
    {
        if ($entity->getId() === null) {
            throw new EntityDirectUpdaterException('An entity without identifier can not be updated');
        }

        if (count($fields) === 0) {
            throw new EntityDirectUpdaterException('At least one field is required');
        }

        if ($entity instanceof TimestampableInterface) {
            $entity->setUpdatedAtValue();
            $fields[] = 'updatedAt';
        }

        $metadata = $this->entityManager->getClassMetadata($entity::class);
        $identifier = $metadata->getSingleIdentifierFieldName();

        $values = [];
        $types = [$metadata->getColumnName($identifier) => $metadata->getTypeOfField($identifier)];
        foreach ($fields as $field) {
            if (!$metadata->hasField($field)) {
                throw new EntityDirectUpdaterException(sprintf('Unknown field [%s]', $field));
            }

            $column = $metadata->getColumnName($field);
            $values[$column] = $metadata->getFieldValue($entity, $field);
            $types[$column] = $metadata->getTypeOfField($field);
        }

        $this->entityManager->getConnection()->update(
            $metadata->getTableName(),
            $values,
            [$metadata->getColumnName($identifier) => $entity->getId()],
            $types
        );
    }

    /**
     * To call after an error, before saving its status.
     * If the pending changes can not be flushed, each next flush would fail too: the entity manager is closed.
     * If a transaction is still open, it will never be committed: it is rolled back, and the entity manager is closed.
     */
    public function flushOrClose(): ?Throwable
    {
        if ($this->entityManager->getConnection()->isTransactionActive()) {
            $this->close();

            return null;
        }

        try {
            $this->entityManager->flush();
        } catch (Throwable $exception) {
            $this->close();
            if (!($exception instanceof EntityManagerClosed)) {
                return $exception;
            }
        }

        return null;
    }

    private function close(): void
    {
        $this->entityManager->close();
        $connection = $this->entityManager->getConnection();

        try {
            while ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
        } catch (Throwable) {
            // The connection will be opened again by the next query.
            $connection->close();
        }
    }
}
