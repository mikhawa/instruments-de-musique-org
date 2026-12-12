<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MenuItemRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Entrée de menu : cible une famille, un instrument ou une URL libre (exactement une).
 */
#[ORM\Entity(repositoryClass: MenuItemRepository::class)]
#[ORM\Table(name: 'menu_item')]
#[ORM\Index(name: 'idx_menu_item_menu_position', columns: ['menu_slug', 'position'])]
class MenuItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Menu::class, inversedBy: 'items')]
    #[ORM\JoinColumn(name: 'menu_slug', referencedColumnName: 'slug', nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?Menu $menu = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private ?string $label = null;

    #[ORM\ManyToOne(targetEntity: InstrumentFamily::class)]
    #[ORM\JoinColumn(name: 'family_slug', referencedColumnName: 'slug', nullable: true, onDelete: 'RESTRICT')]
    private ?InstrumentFamily $targetFamily = null;

    #[ORM\ManyToOne(targetEntity: Instrument::class)]
    #[ORM\JoinColumn(name: 'instrument_slug', referencedColumnName: 'slug', nullable: true, onDelete: 'RESTRICT')]
    private ?Instrument $targetInstrument = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $url = null;

    #[ORM\Column(options: ['default' => 0])]
    #[Assert\PositiveOrZero]
    private int $position = 0;

    #[ORM\Column(options: ['default' => true])]
    private bool $isPublished = true;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMenu(): ?Menu
    {
        return $this->menu;
    }

    public function setMenu(?Menu $menu): static
    {
        $this->menu = $menu;

        return $this;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function setLabel(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getTargetFamily(): ?InstrumentFamily
    {
        return $this->targetFamily;
    }

    public function setTargetFamily(?InstrumentFamily $targetFamily): static
    {
        $this->targetFamily = $targetFamily;

        return $this;
    }

    public function getTargetInstrument(): ?Instrument
    {
        return $this->targetInstrument;
    }

    public function setTargetInstrument(?Instrument $targetInstrument): static
    {
        $this->targetInstrument = $targetInstrument;

        return $this;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function setUrl(?string $url): static
    {
        $this->url = ('' === $url) ? null : $url;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function isPublished(): bool
    {
        return $this->isPublished;
    }

    public function setIsPublished(bool $isPublished): static
    {
        $this->isPublished = $isPublished;

        return $this;
    }

    /**
     * Type de la cible (« family », « instrument » ou « url »), null si aucune.
     */
    public function getTargetType(): ?string
    {
        return match (true) {
            null !== $this->targetFamily => 'family',
            null !== $this->targetInstrument => 'instrument',
            null !== $this->url => 'url',
            default => null,
        };
    }

    /**
     * Exactement une cible, et URL limitée aux chemins internes ou aux http(s).
     */
    #[Assert\Callback]
    public function validateTarget(ExecutionContextInterface $context): void
    {
        $count = (null !== $this->targetFamily ? 1 : 0)
            + (null !== $this->targetInstrument ? 1 : 0)
            + (null !== $this->url ? 1 : 0);

        if (1 !== $count) {
            $context->buildViolation('Une entrée de menu doit avoir exactement une cible : une famille, un instrument ou une URL.')
                ->atPath('targetFamily')
                ->addViolation();
        }

        if (null === $this->url) {
            return;
        }

        if (str_starts_with($this->url, '/')) {
            if (str_starts_with($this->url, '//')) {
                $context->buildViolation('Une URL interne ne peut pas commencer par « // ».')
                    ->atPath('url')
                    ->addViolation();
            } elseif (1 !== preg_match('#^/[^\s\\\\\x00-\x1f\x7f]*$#', $this->url)) {
                $context->buildViolation('Une URL interne ne peut contenir ni espace, ni antislash, ni caractère de contrôle.')
                    ->atPath('url')
                    ->addViolation();
            }

            return;
        }

        $violations = $context->getValidator()->validate(
            $this->url,
            new Assert\Url(protocols: ['http', 'https'], requireTld: true),
        );
        foreach ($violations as $violation) {
            $context->buildViolation('L\'URL doit être un chemin interne (« /… ») ou une adresse http(s) valide.')
                ->atPath('url')
                ->addViolation();
            break;
        }
    }
}
