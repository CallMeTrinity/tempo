<?php

namespace App\Tests\Entity;

use App\Entity\Contract;
use App\Entity\User;
use App\Enum\ContractType;
use PHPUnit\Framework\TestCase;

/**
 * Résolution du contrat en vigueur à une date donnée : c'est ce qui permet à un
 * utilisateur d'enchaîner stage → intercontrat → alternance sans réécrire son
 * historique d'heures.
 */
class ContractResolutionTest extends TestCase
{
    private function contract(
        ContractType $type,
        string $start,
        ?string $end,
        ?float $weeklyHours = 35.0,
        int $daysPerWeek = 5,
    ): Contract {
        return (new Contract())
            ->setType($type)
            ->setStartDate(new \DateTime($start))
            ->setEndDate($end !== null ? new \DateTime($end) : null)
            ->setWeeklyHours($weeklyHours)
            ->setWorkingDaysPerWeek($daysPerWeek);
    }

    /**
     * Stage 11/05 → 14/08, puis alternance à partir du 01/09 : septembre est
     * couvert, la seconde moitié d'août ne l'est pas.
     */
    private function userWithGap(): User
    {
        $user = new User();
        $user->addContract($this->contract(ContractType::INTERNSHIP, '2026-05-11', '2026-08-14', 35.0));
        $user->addContract($this->contract(ContractType::APPRENTICESHIP, '2026-09-01', '2027-08-31', 39.0));

        return $user;
    }

    public function testCoversIncludesBothBounds(): void
    {
        $contract = $this->contract(ContractType::INTERNSHIP, '2026-05-11', '2026-08-14');

        self::assertTrue($contract->covers(new \DateTime('2026-05-11')));
        self::assertTrue($contract->covers(new \DateTime('2026-08-14')));
        self::assertFalse($contract->covers(new \DateTime('2026-05-10')));
        self::assertFalse($contract->covers(new \DateTime('2026-08-15')));
    }

    public function testOpenEndedContractCoversAnyLaterDate(): void
    {
        $contract = $this->contract(ContractType::CDI, '2026-01-01', null);

        self::assertTrue($contract->covers(new \DateTime('2030-06-01')));
        self::assertTrue($contract->isOpenEnded());
    }

    public function testContractAtResolvesTheRightPeriod(): void
    {
        $user = $this->userWithGap();

        self::assertSame(
            ContractType::INTERNSHIP,
            $user->getContractAt(new \DateTime('2026-06-15'))?->getType(),
        );
        self::assertSame(
            ContractType::APPRENTICESHIP,
            $user->getContractAt(new \DateTime('2026-10-01'))?->getType(),
        );
    }

    public function testInterContractPeriodIsNotCovered(): void
    {
        $user = $this->userWithGap();

        self::assertNull($user->getContractAt(new \DateTime('2026-08-20')));
        self::assertFalse($user->hasContractOn(new \DateTime('2026-08-20')));
        // Avant le premier contrat et après le dernier : hors contrat aussi.
        self::assertFalse($user->hasContractOn(new \DateTime('2026-04-01')));
        self::assertFalse($user->hasContractOn(new \DateTime('2027-09-01')));
    }

    public function testExpectedDailyHoursFollowTheContractOfTheDate(): void
    {
        $user = $this->userWithGap();

        // 35 / 5 = 7 pendant le stage ; 39 / 5 = 7.8 pendant l'alternance.
        self::assertSame(7.0, $user->getExpectedDailyHoursAt(new \DateTime('2026-06-15')));
        self::assertSame(7.8, $user->getExpectedDailyHoursAt(new \DateTime('2026-10-01')));
        self::assertNull($user->getExpectedDailyHoursAt(new \DateTime('2026-08-20')));
    }

    public function testContractStartDateIsTheEarliestOne(): void
    {
        $user = $this->userWithGap();

        self::assertSame('2026-05-11', $user->getContractStartDate()?->format('Y-m-d'));
    }

    public function testHasApprenticeshipCoversFutureContracts(): void
    {
        $user = new User();
        $user->addContract($this->contract(ContractType::CDD, '2026-01-01', '2026-06-30'));
        self::assertFalse($user->hasApprenticeship());

        // Une alternance qui n'a pas encore commencé compte : on planifie ses
        // semaines de cours à l'avance.
        $user->addContract($this->contract(ContractType::APPRENTICESHIP, '2030-09-01', null));
        self::assertTrue($user->hasApprenticeship());
    }

    public function testNearestCoveredDateTargetsTheClosestBoundary(): void
    {
        $user = $this->userWithGap();

        // Juste après la fin du stage : on retombe sur le dernier jour du stage.
        self::assertSame(
            '2026-08-14',
            $user->nearestCoveredDate(new \DateTime('2026-08-16'))?->format('Y-m-d'),
        );
        // Juste avant l'alternance : on retombe sur son premier jour.
        self::assertSame(
            '2026-09-01',
            $user->nearestCoveredDate(new \DateTime('2026-08-30'))?->format('Y-m-d'),
        );
    }

    public function testCurrentContractFallsBackToUpcomingThenPast(): void
    {
        $future = new User();
        $future->addContract($this->contract(ContractType::APPRENTICESHIP, '2099-09-01', null));
        self::assertSame(ContractType::APPRENTICESHIP, $future->getCurrentContract()?->getType());

        $past = new User();
        $past->addContract($this->contract(ContractType::INTERNSHIP, '2000-01-01', '2000-06-30'));
        $past->addContract($this->contract(ContractType::CDD, '2001-01-01', '2001-06-30'));
        self::assertSame(ContractType::CDD, $past->getCurrentContract()?->getType());
    }
}
