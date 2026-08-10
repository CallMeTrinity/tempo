<?php

namespace App\Tests\Service;

use App\Entity\Contract;
use App\Entity\User;
use App\Enum\ContractType;
use App\Repository\TimeEntryRepository;
use App\Service\TimesheetService;
use PHPUnit\Framework\TestCase;

/**
 * Attendu contractuel du mois. Le cumul se fait jour par jour : un mois coupé par
 * une fin de contrat ou une bascule de volume horaire ne peut pas être calculé
 * avec un forfait unique.
 */
class MonthlyExpectationTest extends TestCase
{
    private TimesheetService $service;

    protected function setUp(): void
    {
        // L'attendu contractuel ne lit aucune entrée : le repository n'est là que
        // pour satisfaire le constructeur.
        $this->service = new TimesheetService($this->createStub(TimeEntryRepository::class));
    }

    private function contract(string $start, ?string $end, float $weeklyHours): Contract
    {
        return (new Contract())
            ->setType(ContractType::CDD)
            ->setStartDate(new \DateTime($start))
            ->setEndDate($end !== null ? new \DateTime($end) : null)
            ->setWeeklyHours($weeklyHours)
            ->setWorkingDaysPerWeek(5);
    }

    public function testFullMonthUnderOneContract(): void
    {
        $user = new User();
        $user->addContract($this->contract('2026-01-01', null, 35.0));

        // Juin 2026 : 22 jours ouvrés, 7h chacun.
        $expectation = $this->service->computeMonthlyExpectation($user, 2026, 6);

        self::assertSame(22, $expectation['days']);
        self::assertSame(154.0, $expectation['hours']);
    }

    public function testMonthCutByTheEndOfAContract(): void
    {
        $user = new User();
        $user->addContract($this->contract('2026-05-11', '2026-08-14', 35.0));

        // Août 2026 : jours ouvrés jusqu'au 14 inclus, soit 10 jours à 7h.
        $expectation = $this->service->computeMonthlyExpectation($user, 2026, 8);

        self::assertSame(10, $expectation['days']);
        self::assertSame(70.0, $expectation['hours']);
    }

    public function testMonthStraddlingTwoContractsMixesBothRates(): void
    {
        $user = new User();
        // Septembre 2026 : 22 jours ouvrés, 11 avant la bascule du 16/09 à 7h,
        // 11 après à 7.8h.
        $user->addContract($this->contract('2026-01-01', '2026-09-15', 35.0));
        $user->addContract($this->contract('2026-09-16', null, 39.0));

        $expectation = $this->service->computeMonthlyExpectation($user, 2026, 9);

        self::assertSame(22, $expectation['days']);
        self::assertSame(round(11 * 7.0 + 11 * 7.8, 2), $expectation['hours']);
    }

    public function testInterContractMonthExpectsNothing(): void
    {
        $user = new User();
        $user->addContract($this->contract('2026-05-11', '2026-07-31', 35.0));
        $user->addContract($this->contract('2026-09-01', null, 39.0));

        $expectation = $this->service->computeMonthlyExpectation($user, 2026, 8);

        self::assertSame(0, $expectation['days']);
        self::assertSame(0.0, $expectation['hours']);
    }
}
