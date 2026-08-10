<?php

namespace App\Tests\Controller;

use App\Entity\Contract;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Enum\ContractType;
use App\Enum\DayType;
use App\Enum\Roles;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Parcours de bout en bout d'un utilisateur qui enchaîne un stage, un
 * intercontrat, puis une alternance : pages accessibles, jours verrouillés, et
 * planification du temps école.
 */
class ContractFlowTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $user;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $this->em->createQuery('DELETE FROM App\Entity\TimeEntry')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\Contract')->execute();
        $this->em->createQuery('DELETE FROM App\Entity\User')->execute();

        $this->user = $this->createUser('alternant@example.test');
        $this->addContract($this->user, ContractType::INTERNSHIP, '2026-05-11', '2026-08-14', 35.0);
        $this->addContract($this->user, ContractType::APPRENTICESHIP, '2026-09-01', '2027-08-31', 39.0);
        $this->em->flush();

        $this->client->loginUser($this->user);
    }

    private function createUser(string $email): User
    {
        $now = new \DateTimeImmutable();
        $user = (new User())
            ->setEmail($email)
            ->setUsername($email)
            ->setPassword('irrelevant')
            ->setFirstName('Test')
            ->setLastName('User')
            ->setRole(Roles::USER)
            ->setCreatedAt($now)
            ->setUpdatedAt($now);

        $this->em->persist($user);

        return $user;
    }

    private function addContract(
        User $user,
        ContractType $type,
        string $start,
        ?string $end,
        float $weeklyHours,
    ): Contract {
        $contract = (new Contract())
            ->setUser($user)
            ->setType($type)
            ->setStartDate(new \DateTime($start))
            ->setEndDate($end !== null ? new \DateTime($end) : null)
            ->setWeeklyHours($weeklyHours)
            ->setWorkingDaysPerWeek(5)
            ->setCreatedAt(new \DateTimeImmutable());

        $user->addContract($contract);
        $this->em->persist($contract);

        return $contract;
    }

    public function testCoveredDayOpensTheEntryForm(): void
    {
        $this->client->request('GET', '/home', ['date' => '2026-06-15']);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'juin 2026');
    }

    public function testInterContractDayIsRedirectedToTheNearestCoveredDay(): void
    {
        $this->client->request('GET', '/home', ['date' => '2026-08-20']);

        self::assertResponseStatusCodeSame(Response::HTTP_FOUND);
        self::assertResponseRedirects('/home?date=2026-08-14');
    }

    public function testPartiallyCoveredMonthStaysReachable(): void
    {
        // Août 2026 : couvert jusqu'au 14, verrouillé ensuite. Pas de redirection.
        $this->client->request('GET', '/month/2026/8');

        self::assertResponseIsSuccessful();
    }

    public function testFullyUncoveredMonthIsRedirected(): void
    {
        $this->client->request('GET', '/month/2026/3');

        self::assertResponseStatusCodeSame(Response::HTTP_FOUND);
    }

    public function testContractsPageListsTheHistory(): void
    {
        $this->client->request('GET', '/profile/contracts');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Alternance');
        self::assertSelectorTextContains('body', 'Stage');
    }

    public function testProfilePageRendersWithoutContractFields(): void
    {
        $crawler = $this->client->request('GET', '/profile');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('#user_profile_weeklyHours'));
        self::assertSelectorTextContains('body', 'Gérer mes contrats');
    }

    public function testSchoolIsOfferedToApprenticesOnly(): void
    {
        $crawler = $this->client->request('GET', '/home', ['date' => '2026-10-05']);
        self::assertStringContainsString('École', $crawler->filter('form[action="/planning"]')->html());

        // Un utilisateur sans contrat d'alternance ne voit pas le choix.
        $other = $this->createUser('cdi@example.test');
        $this->addContract($other, ContractType::CDI, '2026-01-01', null, 35.0);
        $this->em->flush();

        $this->client->loginUser($other);
        $crawler = $this->client->request('GET', '/home', ['date' => '2026-10-05']);
        self::assertStringNotContainsString('École', $crawler->filter('form[action="/planning"]')->html());
    }

    public function testPlanningSchoolWeekCreatesFullDayEntries(): void
    {
        // Semaine du lundi 5 au vendredi 9 octobre 2026, sous alternance à 39h.
        $this->client->request('POST', '/planning', [
            'day_planning' => [
                'dayType' => DayType::SCHOOL->value,
                'startDate' => '2026-10-05',
                'endDate' => '2026-10-09',
                'note' => 'Semaine de cours',
            ],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FOUND);

        $entries = $this->em->getRepository(TimeEntry::class)->findBy(['user' => $this->user]);
        self::assertCount(5, $entries);

        foreach ($entries as $entry) {
            self::assertSame(DayType::SCHOOL, $entry->getDayType());
            // 39 / 5 = 7.8h comptées, comme une journée de travail.
            self::assertSame(7.8, $entry->getHoursWorked());
        }
    }

    public function testPlanningSkipsDaysOutsideAnyContract(): void
    {
        // Du 17 au 21 août 2026 : entièrement dans l'intercontrat.
        $this->client->request('POST', '/planning', [
            'day_planning' => [
                'dayType' => DayType::PTO->value,
                'startDate' => '2026-08-17',
                'endDate' => '2026-08-21',
            ],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FOUND);
        self::assertCount(0, $this->em->getRepository(TimeEntry::class)->findBy(['user' => $this->user]));
    }

    /**
     * Les tableaux admin lisent le contrat via les délégations de User
     * (getContractType, getWeeklyHours, getJobTitle) : ils doivent continuer à
     * rendre sans champ contractuel sur l'entité.
     */
    public function testAdminPagesRenderContractInfo(): void
    {
        $admin = $this->createUser('admin@example.test')->setRole(Roles::ADMIN);
        $this->em->flush();
        $this->client->loginUser($admin);

        // Le contrat affiché dépend de la date du jour (stage, puis alternance) :
        // on vérifie que la délégation produit bien un volume horaire, pas lequel.
        $this->client->request('GET', '/admin/users');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'h/sem.');

        $this->client->request('GET', '/admin/users/' . $this->user->getId());
        self::assertResponseIsSuccessful();
    }

    public function testSchoolIsRejectedForNonApprentices(): void
    {
        $other = $this->createUser('cdi2@example.test');
        $this->addContract($other, ContractType::CDI, '2026-01-01', null, 35.0);
        $this->em->flush();
        $this->client->loginUser($other);

        $this->client->request('POST', '/planning', [
            'day_planning' => [
                'dayType' => DayType::SCHOOL->value,
                'startDate' => '2026-10-05',
                'endDate' => '2026-10-09',
            ],
        ]);

        // Le type n'est pas dans les choix du formulaire : rien n'est créé.
        self::assertCount(0, $this->em->getRepository(TimeEntry::class)->findBy(['user' => $other]));
    }
}
