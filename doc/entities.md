# Core Bundle — Entity Interfaces and Traits

[back](./README.md)

Contracts and traits for Doctrine entities, in the namespace `Spipu\CoreBundle\Entity`.

They are used by all the Spipu bundles: an entity managed by the UiBundle (forms, show pages, grids) must implement `EntityInterface`.

## EntityInterface

```php
interface EntityInterface
{
    public function getId(): ?int;
}
```

Required by the UiBundle managers (`FormManager`, `ShowManager`, grids) and by [EntityDirectUpdater](./services.md#entitydirectupdater).

## TimestampableInterface / TimestampableTrait

Automatic `createdAt` / `updatedAt` values, set by Doctrine lifecycle callbacks. Use the interface with the corresponding trait, and add `#[ORM\HasLifecycleCallbacks]` to the entity.

```php
use Doctrine\ORM\Mapping as ORM;
use Spipu\CoreBundle\Entity\EntityInterface;
use Spipu\CoreBundle\Entity\TimestampableInterface;
use Spipu\CoreBundle\Entity\TimestampableTrait;

#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class MyEntity implements EntityInterface, TimestampableInterface
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function getId(): ?int { return $this->id; }
}
```

## PositionInterface / PositionTrait

Adds a non-nullable integer `position` column (default `0`), with `getPosition(): int` and `setPosition(int $position): void`. Use the interface with the corresponding trait.

## Migration from 5.2 to 5.3

Before 5.3, these interfaces and traits were in the UiBundle (`Spipu\UiBundle\Entity`). They have been removed from it, without any compatibility layer: the namespace must be changed everywhere in the application when updating the bundles. All the Spipu bundles must be updated to 5.3 together.

| Before | After |
|--------|-------|
| `Spipu\UiBundle\Entity\EntityInterface` | `Spipu\CoreBundle\Entity\EntityInterface` |
| `Spipu\UiBundle\Entity\TimestampableInterface` | `Spipu\CoreBundle\Entity\TimestampableInterface` |
| `Spipu\UiBundle\Entity\TimestampableTrait` | `Spipu\CoreBundle\Entity\TimestampableTrait` |
| `Spipu\UiBundle\Entity\PositionInterface` | `Spipu\CoreBundle\Entity\PositionInterface` |
| `Spipu\UiBundle\Entity\PositionTrait` | `Spipu\CoreBundle\Entity\PositionTrait` |

From the root folder of the Symfony application:

```bash
grep -rlE 'Spipu\\UiBundle\\Entity\\(Entity|Timestampable|Position)(Interface|Trait)' src tests config \
    | xargs -r sed -i -E 's/Spipu\\UiBundle\\Entity\\((Entity|Timestampable|Position)(Interface|Trait))/Spipu\\CoreBundle\\Entity\\\1/g'
```

The other classes of `Spipu\UiBundle\Entity` (`Form`, `Grid`, `Menu`, ...) do not change. The database schema does not change either.
