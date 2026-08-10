<?php

namespace App\Entity;

use App\Enum\ContractType;
use App\Enum\Roles;
use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[UniqueEntity(fields: ['email'], message: 'There is already an account with this email')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $username = null;

    #[ORM\Column(length: 255, unique: true)]
    private ?string $email = null;

    #[ORM\Column(length: 255)]
    private ?string $password = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $googleId = null;

    #[ORM\Column(options: ['default' => 'CURRENT_TIMESTAMP'] )]
    private ?\DateTimeImmutable $createdAt;

    #[ORM\Column(options: ['default' => 'CURRENT_TIMESTAMP'])]
    private ?\DateTimeImmutable $updatedAt;

    /**
     * @var Collection<int, TimeEntry>
     */
    #[ORM\OneToMany(targetEntity: TimeEntry::class, mappedBy: 'user')]
    private Collection $timeEntries;

    #[ORM\Column(enumType: Roles::class)]
    private ?Roles $role = Roles::USER;

    #[ORM\Column]
    private bool $isVerified = false;

    /**
     * Vérification de l'adresse email (clic sur le lien reçu par mail).
     * À distinguer de $isVerified, qui représente la validation par un admin.
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $isEmailVerified = false;

    /**
     * Dernier envoi d'un email de confirmation. Sert à imposer un délai (5 min)
     * avant de pouvoir en redemander un.
     */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastVerificationEmailSentAt = null;

    /**
     * Utilisateur indépendant (auto-suivi) : ses heures ne passent plus par la
     * validation admin, elles sont enregistrées directement en SELF_TRACKED.
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $isIndependent = false;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $firstName = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $lastName = null;

    /**
     * Historique contractuel, du plus ancien au plus récent. Les périodes ne se
     * chevauchent pas mais peuvent laisser des trous (intercontrat).
     *
     * @var Collection<int, Contract>
     */
    #[ORM\OneToMany(targetEntity: Contract::class, mappedBy: 'user', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['startDate' => 'ASC'])]
    private Collection $contracts;

    #[ORM\Column(type: Types::JSON)]
    private array $defaultRemoteDays = [];

    #[ORM\Column(options: ['default' => 60])]
    private int $defaultBreakMinutes = 60;

    /**
     * @var Collection<int, Project>
     */
    #[ORM\OneToMany(targetEntity: Project::class, mappedBy: 'owner')]
    private Collection $projects_owned;

    /**
     * @var Collection<int, Project>
     */
    #[ORM\ManyToMany(targetEntity: Project::class, mappedBy: 'members')]
    private Collection $projects_member;

    public function __construct()
    {
        $this->timeEntries = new ArrayCollection();
        $this->contracts = new ArrayCollection();
        $this->projects_owned = new ArrayCollection();
        $this->projects_member = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function setUsername(string $username): static
    {
        $this->username = $username;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function getGoogleId(): ?string
    {
        return $this->googleId;
    }

    public function setGoogleId(?string $googleId): static
    {
        $this->googleId = $googleId;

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

    public function setUpdatedAt(\DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }

    /**
     * @return Collection<int, TimeEntry>
     */
    public function getTimeEntries(): Collection
    {
        return $this->timeEntries;
    }

    public function addTimeEntry(TimeEntry $timeEntry): static
    {
        if (!$this->timeEntries->contains($timeEntry)) {
            $this->timeEntries->add($timeEntry);
            $timeEntry->setUser($this);
        }

        return $this;
    }

    public function removeTimeEntry(TimeEntry $timeEntry): static
    {
        if ($this->timeEntries->removeElement($timeEntry)) {
            // set the owning side to null (unless already changed)
            if ($timeEntry->getUser() === $this) {
                $timeEntry->setUser(null);
            }
        }

        return $this;
    }

    public function getRole(): ?Roles
    {
        return $this->role;
    }

    public function setRole(Roles $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function getRoles(): array
    {
        return [$this->role->value];
    }

    public function isAdmin(): bool
    {
        return $this->role === Roles::ADMIN;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function isVerified(): bool
    {
        return $this->isVerified;
    }

    public function setIsVerified(bool $isVerified): static
    {
        $this->isVerified = $isVerified;

        return $this;
    }

    public function isEmailVerified(): bool
    {
        return $this->isEmailVerified;
    }

    public function setIsEmailVerified(bool $isEmailVerified): static
    {
        $this->isEmailVerified = $isEmailVerified;

        return $this;
    }

    /**
     * Délai imposé entre deux envois d'email de confirmation.
     */
    public const VERIFICATION_EMAIL_COOLDOWN = 300;

    public function getLastVerificationEmailSentAt(): ?\DateTimeImmutable
    {
        return $this->lastVerificationEmailSentAt;
    }

    public function setLastVerificationEmailSentAt(?\DateTimeImmutable $lastVerificationEmailSentAt): static
    {
        $this->lastVerificationEmailSentAt = $lastVerificationEmailSentAt;

        return $this;
    }

    /**
     * Nombre de secondes restant avant de pouvoir renvoyer un email de
     * confirmation (0 si le délai est écoulé ou si aucun email n'a été envoyé).
     */
    public function getVerificationEmailCooldownRemaining(): int
    {
        if (null === $this->lastVerificationEmailSentAt) {
            return 0;
        }

        $elapsed = time() - $this->lastVerificationEmailSentAt->getTimestamp();

        return max(0, self::VERIFICATION_EMAIL_COOLDOWN - $elapsed);
    }

    public function isIndependent(): bool
    {
        return $this->isIndependent;
    }

    public function setIsIndependent(bool $isIndependent): static
    {
        $this->isIndependent = $isIndependent;

        return $this;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(?string $firstName): static
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(?string $lastName): static
    {
        $this->lastName = $lastName;

        return $this;
    }

    /**
     * @return Collection<int, Contract>
     */
    public function getContracts(): Collection
    {
        return $this->contracts;
    }

    public function addContract(Contract $contract): static
    {
        if (!$this->contracts->contains($contract)) {
            $this->contracts->add($contract);
            $contract->setUser($this);
        }

        return $this;
    }

    public function removeContract(Contract $contract): static
    {
        if ($this->contracts->removeElement($contract)) {
            if ($contract->getUser() === $this) {
                $contract->setUser(null);
            }
        }

        return $this;
    }

    /**
     * Contrat couvrant cette date, ou null (avant le premier contrat, pendant un
     * intercontrat, ou après la fin du dernier).
     */
    public function getContractAt(?\DateTimeInterface $date): ?Contract
    {
        if ($date === null) {
            return null;
        }

        foreach ($this->contracts as $contract) {
            if ($contract->covers($date)) {
                return $contract;
            }
        }

        return null;
    }

    /**
     * Contrat de référence pour l'affichage : celui d'aujourd'hui, à défaut le
     * prochain à venir, à défaut le dernier terminé.
     *
     * À ne pas utiliser pour un calcul d'heures : passer par getContractAt().
     */
    public function getCurrentContract(): ?Contract
    {
        $today = new \DateTimeImmutable('today');

        if (($active = $this->getContractAt($today)) !== null) {
            return $active;
        }

        $upcoming = null;
        $past = null;
        foreach ($this->contracts as $contract) {
            if ($contract->isUpcoming($today)) {
                if ($upcoming === null || $contract->getStartDate() < $upcoming->getStartDate()) {
                    $upcoming = $contract;
                }
            } elseif ($past === null || $contract->getStartDate() > $past->getStartDate()) {
                $past = $contract;
            }
        }

        return $upcoming ?? $past;
    }

    public function hasContractOn(\DateTimeInterface $date): bool
    {
        return $this->getContractAt($date) !== null;
    }

    /**
     * Au moins un contrat en alternance, passé, présent ou futur : on planifie
     * souvent ses semaines de cours avant que le contrat ne démarre.
     */
    public function hasApprenticeship(): bool
    {
        foreach ($this->contracts as $contract) {
            if ($contract->getType() === ContractType::APPRENTICESHIP) {
                return true;
            }
        }

        return false;
    }

    /**
     * Jour couvert par un contrat le plus proche de la date donnée. Sert de cible
     * aux redirections quand l'utilisateur ouvre une date hors contrat.
     */
    public function nearestCoveredDate(\DateTimeInterface $date): ?\DateTime
    {
        $day = \DateTimeImmutable::createFromInterface($date)->setTime(0, 0);
        $best = null;
        $bestGap = null;

        foreach ($this->contracts as $contract) {
            $start = $contract->getStartDate();
            if ($start === null) {
                continue;
            }

            // Le jour couvert le plus proche d'un contrat est soit son début (si
            // la date est avant), soit sa fin (si elle est après).
            $candidate = \DateTimeImmutable::createFromInterface($start)->setTime(0, 0);
            if ($day > $candidate && $contract->getEndDate() !== null) {
                $candidate = \DateTimeImmutable::createFromInterface($contract->getEndDate())->setTime(0, 0);
            }

            $gap = abs($candidate->getTimestamp() - $day->getTimestamp());
            if ($bestGap === null || $gap < $bestGap) {
                $best = $candidate;
                $bestGap = $gap;
            }
        }

        return $best !== null ? \DateTime::createFromImmutable($best) : null;
    }

    /**
     * Début du tout premier contrat : borne basse de navigation dans l'app.
     */
    public function getContractStartDate(): ?\DateTime
    {
        $earliest = null;
        foreach ($this->contracts as $contract) {
            $start = $contract->getStartDate();
            if ($start !== null && ($earliest === null || $start < $earliest)) {
                $earliest = $start;
            }
        }

        return $earliest;
    }

    public function getContractType(): ?ContractType
    {
        return $this->getCurrentContract()?->getType();
    }

    public function getJobTitle(): ?string
    {
        return $this->getCurrentContract()?->getJobTitle();
    }

    public function getWeeklyHours(): ?float
    {
        return $this->getCurrentContract()?->getWeeklyHours();
    }

    public function getWeeklyHoursAt(\DateTimeInterface $date): ?float
    {
        return $this->getContractAt($date)?->getWeeklyHours();
    }

    public function getWorkingDaysPerWeekAt(\DateTimeInterface $date): int
    {
        return $this->getContractAt($date)?->getWorkingDaysPerWeek() ?? 0;
    }

    /**
     * Forfait journalier du contrat couvrant cette date (null hors contrat).
     */
    public function getExpectedDailyHoursAt(\DateTimeInterface $date): ?float
    {
        return $this->getContractAt($date)?->getExpectedDailyHours();
    }

    public function getFullName(): ?string
    {
        $parts = array_filter([$this->firstName, $this->lastName]);

        return $parts !== [] ? implode(' ', $parts) : null;
    }

    public function getInitials(): string
    {
        if ($this->firstName || $this->lastName) {
            return strtoupper(mb_substr($this->firstName ?? '', 0, 1) . mb_substr($this->lastName ?? '', 0, 1));
        }

        return strtoupper(mb_substr($this->email ?? '?', 0, 2));
    }

    /**
     * Forfait journalier du contrat de référence. Pour un calcul sur une journée
     * précise, utiliser getExpectedDailyHoursAt().
     */
    public function getExpectedDailyHours(): ?float
    {
        return $this->getCurrentContract()?->getExpectedDailyHours();
    }

    public function isProfileComplete(): bool
    {
        return $this->firstName !== null
            && $this->lastName !== null
            && !$this->contracts->isEmpty();
    }

    public function getWorkingDaysPerWeek(): int
    {
        return $this->getCurrentContract()?->getWorkingDaysPerWeek() ?? 5;
    }

    /**
     * @return int[] Liste de iso-weekdays (1=lundi … 7=dimanche).
     */
    public function getDefaultRemoteDays(): array
    {
        return $this->defaultRemoteDays;
    }

    /**
     * @param int[]|null $defaultRemoteDays
     */
    public function setDefaultRemoteDays(?array $defaultRemoteDays): static
    {
        $clean = [];
        foreach ($defaultRemoteDays ?? [] as $d) {
            $i = (int) $d;
            if ($i >= 1 && $i <= 7) {
                $clean[$i] = $i;
            }
        }
        sort($clean);
        $this->defaultRemoteDays = $clean;

        return $this;
    }

    public function getDefaultBreakMinutes(): int
    {
        return $this->defaultBreakMinutes;
    }

    public function setDefaultBreakMinutes(int $defaultBreakMinutes): static
    {
        $this->defaultBreakMinutes = max(0, $defaultBreakMinutes);

        return $this;
    }

    /**
     * @return Collection<int, Project>
     */
    public function getProjectsOwned(): Collection
    {
        return $this->projects_owned;
    }

    public function addProject(Project $project): static
    {
        if (!$this->projects_owned->contains($project)) {
            $this->projects_owned->add($project);
            $project->setOwner($this);
        }

        return $this;
    }

    public function removeProject(Project $project): static
    {
        if ($this->projects_owned->removeElement($project)) {
            // set the owning side to null (unless already changed)
            if ($project->getOwner() === $this) {
                $project->setOwner(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Project>
     */
    public function getProjectsMember(): Collection
    {
        return $this->projects_member;
    }

    public function addProjectsMember(Project $projectsMember): static
    {
        if (!$this->projects_member->contains($projectsMember)) {
            $this->projects_member->add($projectsMember);
            $projectsMember->addMember($this);
        }

        return $this;
    }

    public function removeProjectsMember(Project $projectsMember): static
    {
        if ($this->projects_member->removeElement($projectsMember)) {
            $projectsMember->removeMember($this);
        }

        return $this;
    }
}
