<?php

namespace App\Entity;

use App\Enum\ContractType;
use App\Repository\ContractRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Un engagement contractuel daté : stage, alternance, CDD, CDI…
 *
 * Les contrats d'un utilisateur forment un historique. Ils ne se chevauchent
 * jamais (cf. validateNoOverlap), mais peuvent laisser des trous — une période
 * d'intercontrat, pendant laquelle aucune saisie n'est possible.
 */
#[ORM\Entity(repositoryClass: ContractRepository::class)]
class Contract
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'contracts')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $user = null;

    #[ORM\Column(enumType: ContractType::class)]
    #[Assert\NotNull(message: 'Le type de contrat est requis.')]
    private ?ContractType $type = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $jobTitle = null;

    #[ORM\Column(type: Types::DATE_MUTABLE)]
    #[Assert\NotNull(message: 'La date de début est requise.')]
    private ?\DateTime $startDate = null;

    /**
     * Fin prévue du contrat. `null` = durée indéterminée (CDI, freelance).
     */
    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    private ?\DateTime $endDate = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive(message: 'Les heures hebdomadaires doivent être positives.')]
    private ?float $weeklyHours = null;

    #[ORM\Column(options: ['default' => 5])]
    #[Assert\Range(min: 1, max: 7, notInRangeMessage: 'Entre {{ min }} et {{ max }} jours par semaine.')]
    private int $workingDaysPerWeek = 5;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getType(): ?ContractType
    {
        return $this->type;
    }

    public function setType(?ContractType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getJobTitle(): ?string
    {
        return $this->jobTitle;
    }

    public function setJobTitle(?string $jobTitle): static
    {
        $this->jobTitle = $jobTitle;

        return $this;
    }

    public function getStartDate(): ?\DateTime
    {
        return $this->startDate;
    }

    public function setStartDate(?\DateTime $startDate): static
    {
        $this->startDate = $startDate;

        return $this;
    }

    public function getEndDate(): ?\DateTime
    {
        return $this->endDate;
    }

    public function setEndDate(?\DateTime $endDate): static
    {
        $this->endDate = $endDate;

        return $this;
    }

    public function getWeeklyHours(): ?float
    {
        return $this->weeklyHours;
    }

    public function setWeeklyHours(?float $weeklyHours): static
    {
        $this->weeklyHours = $weeklyHours;

        return $this;
    }

    public function getWorkingDaysPerWeek(): int
    {
        return $this->workingDaysPerWeek;
    }

    public function setWorkingDaysPerWeek(?int $workingDaysPerWeek): static
    {
        $this->workingDaysPerWeek = max(1, min(7, $workingDaysPerWeek ?? 5));

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?\DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }

    /**
     * Le contrat couvre-t-il cette journée ? Bornes incluses.
     */
    public function covers(\DateTimeInterface $date): bool
    {
        if ($this->startDate === null) {
            return false;
        }

        $day = self::atMidnight($date);

        if ($day < self::atMidnight($this->startDate)) {
            return false;
        }

        return $this->endDate === null || $day <= self::atMidnight($this->endDate);
    }

    /**
     * Durée indéterminée : pas de fin prévue.
     */
    public function isOpenEnded(): bool
    {
        return $this->endDate === null;
    }

    public function isFinished(?\DateTimeInterface $reference = null): bool
    {
        return $this->endDate !== null
            && self::atMidnight($this->endDate) < self::atMidnight($reference ?? new \DateTimeImmutable('today'));
    }

    public function isUpcoming(?\DateTimeInterface $reference = null): bool
    {
        return $this->startDate !== null
            && self::atMidnight($this->startDate) > self::atMidnight($reference ?? new \DateTimeImmutable('today'));
    }

    /**
     * Heures journalières attendues = weeklyHours / workingDaysPerWeek.
     * Sert de forfait aux journées non chronométrées (télétravail, congés, école).
     */
    public function getExpectedDailyHours(): ?float
    {
        if ($this->weeklyHours === null || $this->workingDaysPerWeek <= 0) {
            return null;
        }

        return round($this->weeklyHours / $this->workingDaysPerWeek, 2);
    }

    /**
     * Libellé court de la période : « depuis le 01/09/2026 » ou « 11/05/2026 → 14/08/2026 ».
     */
    public function getPeriodLabel(): string
    {
        if ($this->startDate === null) {
            return '—';
        }

        return $this->endDate === null
            ? 'depuis le ' . $this->startDate->format('d/m/Y')
            : $this->startDate->format('d/m/Y') . ' → ' . $this->endDate->format('d/m/Y');
    }

    #[Assert\Callback]
    public function validateDates(ExecutionContextInterface $context): void
    {
        if ($this->startDate === null || $this->endDate === null) {
            return;
        }

        if (self::atMidnight($this->endDate) < self::atMidnight($this->startDate)) {
            $context->buildViolation('La date de fin doit être postérieure ou égale à la date de début.')
                ->atPath('endDate')
                ->addViolation();
        }
    }

    /**
     * Deux contrats d'un même utilisateur ne peuvent pas se recouvrir : c'est ce
     * qui garantit qu'une date résout vers au plus un contrat.
     */
    #[Assert\Callback]
    public function validateNoOverlap(ExecutionContextInterface $context): void
    {
        if ($this->user === null || $this->startDate === null) {
            return;
        }

        foreach ($this->user->getContracts() as $other) {
            if ($other === $this || $other->getStartDate() === null) {
                continue;
            }

            if ($this->overlaps($other)) {
                $context->buildViolation(sprintf(
                    'Cette période chevauche un autre contrat (%s, %s).',
                    $other->getType()?->getLabel() ?? 'contrat',
                    $other->getPeriodLabel(),
                ))
                    ->atPath('startDate')
                    ->addViolation();

                return;
            }
        }
    }

    private function overlaps(self $other): bool
    {
        $thisStart = self::atMidnight($this->startDate);
        $thisEnd = $this->endDate !== null ? self::atMidnight($this->endDate) : null;
        $otherStart = self::atMidnight($other->getStartDate());
        $otherEnd = $other->getEndDate() !== null ? self::atMidnight($other->getEndDate()) : null;

        // Intervalles ouverts à droite quand endDate est null : ils se croisent
        // dès que chacun commence avant (ou à) la fin de l'autre.
        if ($thisEnd !== null && $otherStart > $thisEnd) {
            return false;
        }

        if ($otherEnd !== null && $thisStart > $otherEnd) {
            return false;
        }

        return true;
    }

    private static function atMidnight(\DateTimeInterface $date): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($date)->setTime(0, 0);
    }
}
