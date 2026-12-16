<?php

declare(strict_types=1);

namespace Tvdt\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\Uid\Uuid;
use Tvdt\Enum\ScreenColour;
use Tvdt\Repository\EliminationRepository;

#[Gedmo\SoftDeleteable]
#[ORM\Entity(repositoryClass: EliminationRepository::class)]
class Elimination
{
    use SoftDeleteableTrait;

    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\Id]
    public private(set) Uuid $id;

    /** @var array<string, string> */
    #[ORM\Column(type: Types::JSONB)]
    public array $data = [];

    // ponytail: inlined, go back to Gedmo's TimestampableEntity once it maps datetime_immutable.
    #[Gedmo\Timestampable(on: 'create')]
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public private(set) \DateTimeImmutable $createdAt;

    #[Gedmo\Timestampable(on: 'update')]
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public private(set) \DateTimeImmutable $updatedAt;

    /**
     * Ordered by id (a time-ordered UUIDv7) rather than created, since created has only second precision and
     * screens can be shown less than a second apart.
     *
     * @var Collection<int, EliminationScreenView>
     */
    #[ORM\OneToMany(targetEntity: EliminationScreenView::class, mappedBy: 'elimination', orphanRemoval: true)]
    #[ORM\OrderBy(['id' => \SortDirection::Ascending])]
    public private(set) Collection $screenViews;

    public function __construct(
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        #[ORM\ManyToOne(inversedBy: 'eliminations')]
        public Quiz $quiz,
    ) {
        $this->screenViews = new ArrayCollection();
    }

    /** @param InputBag<bool|float|int|string> $inputBag */
    public function updateFromInputBag(InputBag $inputBag): self
    {
        foreach (array_keys($this->data) as $name) {
            $newColour = $inputBag->get('colour-'.mb_strtolower($name));
            $screenColour = \is_string($newColour) ? ScreenColour::tryFrom($newColour) : null;
            if ($screenColour instanceof ScreenColour) {
                $this->data[$name] = $screenColour->value;
            }
        }

        return $this;
    }

    public function getScreenColour(?string $name): ?ScreenColour
    {
        if (null === $name) {
            return null;
        }

        return isset($this->data[$name]) ? ScreenColour::tryFrom($this->data[$name]) : null;
    }
}
