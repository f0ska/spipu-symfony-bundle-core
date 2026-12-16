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
use Spipu\CoreBundle\Entity\EntityInterface;
use Spipu\CoreBundle\Entity\TimestampableInterface;
use Spipu\CoreBundle\Exception\EntityDirectUpdaterException;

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
}
