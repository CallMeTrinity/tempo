<?php

namespace App\Tests\Entity;

use App\Entity\Contract;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\ContractType;
use App\Enum\DayType;
use App\Enum\Status;
use PHPUnit\Framework\TestCase;

/**
 * Heures comptabilisées par journée. Le point sensible : les journées
 * forfaitaires (télétravail, école, congés) sont valorisées avec le contrat qui
 * couvre LEUR date, pas avec le contrat courant — sinon un changement de contrat
 * réécrirait rétroactivement tout l'historique.
 */
class TimeEntryHoursTest extends TestCase
{
    private function user(): User
    {
        $user = new User();
        $user->addContract(
            (new Contract())
                ->setType(ContractType::INTERNSHIP)
                ->setStartDate(new \DateTime('2026-05-11'))
                ->setEndDate(new \DateTime('2026-08-14'))
                ->setWeeklyHours(35.0)
                ->setWorkingDaysPerWeek(5)
        );
        $user->addContract(
            (new Contract())
                ->setType(ContractType::APPRENTICESHIP)
                ->setStartDate(new \DateTime('2026-09-01'))
                ->setEndDate(null)
                ->setWeeklyHours(39.0)
                ->setWorkingDaysPerWeek(5)
        );

        return $user;
    }

    private function entry(User $user, string $date, DayType $type): TimeEntry
    {
        return (new TimeEntry())
            ->setUser($user)
            ->setDate(new \DateTime($date))
            ->setDayType($type)
            ->setStatus(Status::DRAFT)
            ->setCreatedAt(new \DateTimeImmutable())
            ->setUpdatedAt(new \DateTimeImmutable());
    }

    public function testFlatRateFollowsTheContractOfTheEntryDate(): void
    {
        $user = $this->user();

        // Stage : 35/5 = 7h. Alternance : 39/5 = 7.8h.
        self::assertSame(7.0, $this->entry($user, '2026-06-15', DayType::REMOTE)->getHoursWorked());
        self::assertSame(7.8, $this->entry($user, '2026-10-05', DayType::REMOTE)->getHoursWorked());
    }

    public function testSchoolDayIsPaidAtTheContractFlatRate(): void
    {
        $user = $this->user();
        $school = $this->entry($user, '2026-10-05', DayType::SCHOOL);

        self::assertSame(7.8, $school->getHoursWorked());
        self::assertTrue($school->getDayType()->isProductive());
        self::assertFalse($school->getDayType()->requiresTimes());
        self::assertTrue($school->getDayType()->isPlannedFullDay());
    }

    public function testDayOutsideAnyContractCountsZero(): void
    {
        $user = $this->user();

        self::assertSame(0.0, $this->entry($user, '2026-08-20', DayType::PTO)->getHoursWorked());
    }

    public function testOffDayCountsZeroAndIsNotProductive(): void
    {
        $user = $this->user();
        $off = $this->entry($user, '2026-10-05', DayType::OFF);

        self::assertSame(0.0, $off->getHoursWorked());
        self::assertFalse($off->getDayType()->isProductive());
    }

    public function testWorkedDayIgnoresTheContractAndUsesRealTimes(): void
    {
        $user = $this->user();
        $worked = $this->entry($user, '2026-10-05', DayType::WORKED)
            ->setStartTime(new \DateTime('09:00'))
            ->setEndTime(new \DateTime('17:30'))
            ->setBreakDuration(45);

        // 8h30 - 45min = 7.75h, quel que soit le forfait contractuel.
        self::assertSame(7.75, $worked->getHoursWorked());
    }
}
