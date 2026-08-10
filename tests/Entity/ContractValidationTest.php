<?php

namespace App\Tests\Entity;

use App\Entity\Contract;
use App\Entity\User;
use App\Enum\ContractType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Contraintes de cohérence d'un contrat, via le validateur réel. Le non-chevauchement
 * est ce qui garantit qu'une date résout vers au plus un contrat.
 */
class ContractValidationTest extends KernelTestCase
{
    private ValidatorInterface $validator;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->validator = static::getContainer()->get(ValidatorInterface::class);
    }

    private function contract(User $user, string $start, ?string $end): Contract
    {
        $contract = (new Contract())
            ->setUser($user)
            ->setType(ContractType::CDD)
            ->setStartDate(new \DateTime($start))
            ->setEndDate($end !== null ? new \DateTime($end) : null)
            ->setWeeklyHours(35.0)
            ->setCreatedAt(new \DateTimeImmutable());

        $user->addContract($contract);

        return $contract;
    }

    /** @return string[] propertyPath des violations */
    private function paths(Contract $contract): array
    {
        return array_map(
            static fn ($v) => $v->getPropertyPath(),
            iterator_to_array($this->validator->validate($contract)),
        );
    }

    public function testEndBeforeStartIsRejected(): void
    {
        $contract = $this->contract(new User(), '2026-09-01', '2026-08-01');

        self::assertContains('endDate', $this->paths($contract));
    }

    public function testConsecutiveContractsAreValid(): void
    {
        $user = new User();
        $this->contract($user, '2026-05-11', '2026-08-14');
        $second = $this->contract($user, '2026-08-15', '2027-08-31');

        self::assertNotContains('startDate', $this->paths($second));
    }

    public function testInterContractGapIsValid(): void
    {
        $user = new User();
        $this->contract($user, '2026-05-11', '2026-08-14');
        $second = $this->contract($user, '2026-09-01', null);

        self::assertNotContains('startDate', $this->paths($second));
    }

    public function testOverlappingContractsAreRejected(): void
    {
        $user = new User();
        $this->contract($user, '2026-05-11', '2026-08-14');
        $overlapping = $this->contract($user, '2026-08-14', '2027-08-31');

        self::assertContains('startDate', $this->paths($overlapping));
    }

    public function testOpenEndedContractBlocksAnyLaterContract(): void
    {
        $user = new User();
        $this->contract($user, '2026-01-01', null);
        $later = $this->contract($user, '2027-01-01', '2027-12-31');

        self::assertContains('startDate', $this->paths($later));
    }
}
