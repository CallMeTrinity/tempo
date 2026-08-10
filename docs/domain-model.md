# Modèle de données

Le domaine de Tempo tourne autour de quatre entités centrales — `User`, `Contract`, `TimeEntry`, `BlacklistedEmail` — et d'une entité préparatoire (`Project`).

## Schéma synthétique

```
┌────────────────┐  1   *  ┌─────────────────┐
│      User      │─────────│   TimeEntry     │
│ (utilisateur)  │         │  (saisie/jour)  │
└────────────────┘         └─────────────────┘
        │ 1                         │
        │                           │ résolution par date
        │ *                         ▼
┌──────────────────────┐   « quel contrat couvrait ce jour ? »
│      Contract        │
│ (période contractuelle)│
└──────────────────────┘
        │
        │ blacklisted_by
        ▼
┌──────────────────────┐
│  BlacklistedEmail    │
└──────────────────────┘

┌────────────┐
│  Project   │  (entité préparée, non encore reliée à TimeEntry)
└────────────┘
```

## Entité `User`

`src/Entity/User.php` — implémente `UserInterface` et `PasswordAuthenticatedUserInterface`.

### Champs

| Champ                  | Type                  | Notes                                                                  |
|------------------------|-----------------------|------------------------------------------------------------------------|
| `id`                   | int (PK)              | auto-généré                                                            |
| `username`             | ?string(255)          | propriété de lookup du provider Security ; dérivée de l'email à l'inscription. |
| `email`                | string(255)           | unique côté UX (`UniqueEntity`).                                       |
| `password`             | string(255)           | hash, géré par `UserPasswordHasherInterface`.                          |
| `googleId`             | ?string(255)          | préparation pour une auth Google.                                      |
| `createdAt`            | datetime_immutable    | défaut SQL `CURRENT_TIMESTAMP`.                                        |
| `updatedAt`            | datetime_immutable    | défaut SQL `CURRENT_TIMESTAMP`, mis à jour manuellement dans les contrôleurs. |
| `role`                 | `Roles` enum          | `ROLE_USER` (défaut) ou `ROLE_ADMIN`.                                  |
| `isVerified`           | bool                  | « validé par un admin ». Sans cette validation, l'utilisateur peut quand même se connecter et utiliser l'app. |
| `firstName`, `lastName`| ?string(255)          | renseignés via le profil ; `firstName` est pré-rempli depuis l'email à l'inscription. |
| `contracts`            | Collection<`Contract`>| historique contractuel, trié par `startDate` (cascade persist/remove).  |
| `defaultRemoteDays`    | JSON array<int>       | ISO weekdays 1..7 (l'API du setter clamp et trie).                     |
| `defaultBreakMinutes`  | int (défaut 60)       | pré-remplissage du formulaire de saisie.                               |

Les données contractuelles (type, poste, dates, heures hebdo, jours par semaine) ne sont **plus** portées par `User` : elles vivent dans `Contract`. `User` ne garde que les préférences de saisie.

### Méthodes notables

- `getRoles()` retourne `[$this->role->value]` (compat Security).
- `isAdmin()` raccourci sur `role === Roles::ADMIN`.
- `getUserIdentifier()` retourne l'`email` (utilisé pour les logs Security).
- `getFullName()` concatène prénom + nom (ou `null` si rien).
- `getInitials()` premières lettres du prénom + nom (ou les deux premiers de l'email).
- `isProfileComplete()` : prénom + nom + au moins un contrat (utile pour gating UX).

#### Résolution du contrat

- `getContractAt(?\DateTimeInterface $d)` : le contrat couvrant cette date, ou `null`.
- `hasContractOn(\DateTimeInterface $d)` : raccourci booléen. **C'est la garde utilisée partout** (saisie, planification, navigation).
- `getCurrentContract()` : contrat d'aujourd'hui, à défaut le prochain à venir, à défaut le dernier terminé. **Affichage uniquement** — jamais pour un calcul d'heures.
- `nearestCoveredDate(\DateTimeInterface $d)` : jour couvert le plus proche ; cible des redirections « hors contrat ».
- `hasApprenticeship()` : au moins un contrat en alternance (passé, présent ou futur) ; conditionne le type de journée « École ».
- `getContractStartDate()` : `startDate` du **premier** contrat, borne basse de navigation.
- `getWeeklyHoursAt($d)`, `getWorkingDaysPerWeekAt($d)`, `getExpectedDailyHoursAt($d)` : versions datées, utilisées par la logique métier.
- `getContractType()`, `getJobTitle()`, `getWeeklyHours()`, `getWorkingDaysPerWeek()`, `getExpectedDailyHours()` : délégations au contrat de référence, conservées pour l'affichage (templates profil et admin).

## Entité `Contract`

`src/Entity/Contract.php`. Une période contractuelle. Un utilisateur en accumule autant que nécessaire : stage, intercontrat, alternance, CDI…

| Champ                | Type                | Notes                                                        |
|----------------------|---------------------|--------------------------------------------------------------|
| `id`                 | int (PK)            |                                                              |
| `user`               | ManyToOne `User`    | `nullable: false`, `ON DELETE CASCADE`.                      |
| `type`               | `ContractType` enum | CDI, CDD, Freelance, Stage, Alternance.                      |
| `jobTitle`           | ?string(255)        | intitulé de poste, propre à ce contrat.                      |
| `startDate`          | DateTime (DATE)     | requis.                                                      |
| `endDate`            | ?DateTime (DATE)    | **fin prévue** ; `null` = durée indéterminée.                |
| `weeklyHours`        | ?float              | ex : 35, 37.5, 39.                                           |
| `workingDaysPerWeek` | int (défaut 5)      | clampé 1–7 par le setter, borné à 5 par l'UI.                |
| `createdAt`/`updatedAt` | datetime_immutable |                                                            |

### Méthodes notables

- `covers(\DateTimeInterface $d)` : bornes **incluses** ; `endDate === null` ⇒ couvre toute date ≥ `startDate`.
- `getExpectedDailyHours()` = `round(weeklyHours / workingDaysPerWeek, 2)` — le **forfait journalier**.
- `isOpenEnded()`, `isUpcoming()`, `isFinished()`, `getPeriodLabel()` : confort d'affichage.

### Validation

- `validateDates()` : `endDate >= startDate`.
- `validateNoOverlap()` : deux contrats d'un même utilisateur ne peuvent pas se recouvrir. C'est cette contrainte qui garantit qu'une date résout vers **au plus un** contrat. Les trous, eux, sont autorisés : ce sont les intercontrats.

### Setters défensifs

- `setDefaultRemoteDays()` normalise et clamp les valeurs entre 1 et 7 et trie.
- `setDefaultBreakMinutes()` `max(0, …)`.

## Entité `TimeEntry`

`src/Entity/TimeEntry.php`. Une ligne par utilisateur et par date (`unique_user_date`).

### Champs

| Champ            | Type                  | Notes                                                                |
|------------------|-----------------------|----------------------------------------------------------------------|
| `id`             | int (PK)              |                                                                      |
| `user`           | ManyToOne `User`      |                                                                      |
| `date`           | DateTime              | la journée concernée (sans heure).                                   |
| `startTime`      | ?DateTime (TIME)      | obligatoire **uniquement** si `dayType=WORKED`.                      |
| `endTime`        | ?DateTime (TIME)      | obligatoire si WORKED, doit être > `startTime`.                      |
| `breakDuration`  | ?int (minutes)        | pause en minutes. `Assert\PositiveOrZero`.                           |
| `note`           | ?string(255)          | note libre.                                                          |
| `createdAt`      | datetime_immutable    |                                                                      |
| `updatedAt`      | datetime_immutable    | mis à jour manuellement dans les contrôleurs sur chaque mutation.    |
| `status`         | `Status` enum         | DRAFT / SUBMITTED / APPROVED / TO_BE_REVIEWED.                       |
| `dayType`        | `DayType` enum        | WORKED (défaut), REMOTE, SCHOOL, PTO, UTO, OFF.                      |

### Calcul des heures (`getHoursWorked()`)

```text
WORKED                 → (end - start) - break/60   (clamp ≥ 0, arrondi 0.01)
OFF                    → 0
REMOTE/SCHOOL/PTO/UTO  → user.getExpectedDailyHoursAt(entry.date) ?? 0
```

Le forfait est résolu **au contrat couvrant la date de l'entrée**, jamais au contrat courant : passer d'un stage à 35 h à une alternance à 39 h ne réécrit pas la valeur des journées déjà saisies. Une journée forfaitaire tombant hors contrat compte 0 h.

Modifier un contrat existant, en revanche, recalcule bien les journées de sa période — c'est le mécanisme voulu pour corriger une erreur de saisie contractuelle.

### Validation `validateConsistency()`

`Assert\Callback` qui pour un `dayType === WORKED` impose `startTime` ET `endTime` non-nulls et `endTime > startTime`. Pour tout autre type, aucune contrainte horaire — on s'attend à ce que le contrôleur/le form ait nettoyé `startTime`/`endTime` (cf. `TimeEntryType::syncDayTypeFromToggle`).

## Entité `BlacklistedEmail`

`src/Entity/BlacklistedEmail.php`. Empêche la recréation d'un compte avec un email refusé par un admin.

| Champ              | Type                | Notes                                                  |
|--------------------|---------------------|--------------------------------------------------------|
| `id`               | int (PK)            |                                                        |
| `email`            | string(255) unique  | **normalisé** dans le constructeur (`trim` + `mb_strtolower`). |
| `reason`           | ?string(255)        | libre, ex : `Refusé par X`.                            |
| `blacklistedAt`    | datetime_immutable  | rempli dans le constructeur.                           |
| `blacklistedBy`    | ManyToOne `User`    | `ON DELETE SET NULL` — la blacklist survit à la suppression de l'admin. |

L'entité est **immuable côté API** (pas de setters publics, tout passe par le constructeur).

## Entité `Project`

`src/Entity/Project.php` — entité préparée pour une future imputation par projet. Actuellement non reliée à `TimeEntry`. Champs : `id`, `name`, `description?`, `isActive`.

## Enums

### `DayType`

```php
WORKED → 'Bureau'         requiresTimes=true,  isProductive=true,  isPlannedFullDay=false
REMOTE → 'Télétravail'    requiresTimes=false, isProductive=true,  isPlannedFullDay=false
SCHOOL → 'École'          requiresTimes=false, isProductive=true,  isPlannedFullDay=true
PTO    → 'Congé payé'     requiresTimes=false, isProductive=true,  isPlannedFullDay=true
UTO    → 'Congé non-payé' requiresTimes=false, isProductive=true,  isPlannedFullDay=true
OFF    → 'Absent'         requiresTimes=false, isProductive=false, isPlannedFullDay=true
```

`isProductive()` détermine si la journée est comptée dans `daysWorked` (semaine) et `daysFilled` (mois). `OFF` est le seul type non-productif.

`isPlannedFullDay()` marque les journées entières posées à l'avance : `HomeController` masque le formulaire de saisie et n'offre que la suppression de la planification.

`SCHOOL` couvre le **temps école d'un alternant**. Ce n'est ni un congé ni une absence : c'est du temps contractuel plein, valorisé au forfait journalier comme le télétravail. Le type n'est proposé à la planification que si l'utilisateur a au moins un contrat en alternance (`User::hasApprenticeship()`, appliqué dans `DayPlanningType` — qui sert aussi de validation serveur).

### `Status`

```php
DRAFT          → 'Brouillon'      isEditableByUser=true,  canBeSubmitted=true,  canBeUnsubmitted=false
SUBMITTED      → 'À valider'      isEditableByUser=false, canBeSubmitted=false, canBeUnsubmitted=true
APPROVED       → 'Approuvé'       isEditableByUser=false, canBeSubmitted=false, canBeUnsubmitted=false
TO_BE_REVIEWED → 'À revoir'       isEditableByUser=true,  canBeSubmitted=true,  canBeUnsubmitted=false
```

Voir [workflows.md](workflows.md) pour la machine d'état détaillée.

### `Roles`

```php
ROLE_ADMIN
ROLE_USER
```

Stocké côté DB comme la valeur de l'enum (`'ROLE_USER'`, `'ROLE_ADMIN'`).

### `ContractType`

```php
CDI            → 'CDI'
CDD            → 'CDD'
FREELANCE      → 'Freelance'
INTERNSHIP     → 'Stage'
APPRENTICESHIP → 'Alternance'
```

Seule l'alternance a une conséquence métier : elle débloque le type de journée `SCHOOL`. Le reste est informatif.

## Règles métier transverses

### Périodes hors contrat

Une journée non couverte par un contrat — avant le premier, pendant un intercontrat, ou après la date de fin du dernier — est **verrouillée** :

- `HomeController::home` redirige avec un flash vers `nearestCoveredDate()`.
- `MonthController::month` redirige si **aucun** jour du mois n'est couvert (un mois partiellement couvert reste consultable, les cellules non couvertes étant grisées).
- `PlanningController::create` *skip* ces jours en planification de plage (compteur « hors contrat » dans le flash).
- `TimesheetService::buildWeekView` renvoie `isOutsideContract: true` sur la cellule ; aucune suggestion de télétravail n'y est générée.
- `TimesheetService::computeMonthlyExpectation` ne compte ni jour ni heure attendue sur ces journées.

**Exception volontaire** : un utilisateur sans **aucun** contrat n'est bloqué nulle part. Sinon l'app serait inutilisable juste après l'inscription.

### Week-ends chômés

Les jours dont `isoWeekday > 5` (samedi/dimanche) sont systématiquement exclus :

- de la vue semaine d'accueil (`HomeController` filtre à `isoWeekday <= 5`).
- de la planification en plage (`PlanningController` les skip).
- du décompte de jours ouvrés (`TimesheetService` borne `workingCount` à `min(7, …)`, et `Contract::setWorkingDaysPerWeek` clampe à 7, l'UI à 5).

### Forfait journalier

Pour `REMOTE`, `SCHOOL`, `PTO`, `UTO`, le nombre d'heures comptabilisées est `Contract::getExpectedDailyHours()` = `weeklyHours / workingDaysPerWeek` **du contrat couvrant la date**. Pour `OFF`, c'est 0. Pour `WORKED`, c'est le calcul réel `end - start - break`.

Corollaire pour les statistiques : `TimesheetService::computeMonthlyExpectation` cumule l'attendu **jour par jour** plutôt que `jours × forfait`, sans quoi un mois à cheval sur deux contrats serait faux. `computeWeeklyStats` prend le `weekStart` en paramètre pour résoudre l'objectif hebdomadaire du bon contrat.

### Suggestions de télétravail

`defaultRemoteDays` (ISO weekdays 1..7) sert à deux endroits :

1. `TimesheetService::buildWeekView` crée une **`virtualEntry` non persistée** au type `REMOTE` pour les jours sans entrée réelle.
2. `HomeController::buildPrefilledEntry` pré-coche le toggle « Télétravail » et bypasse le bloc start/end/break si le jour ouvert dans le form est un jour de TT prédéfini.
