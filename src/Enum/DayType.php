<?php

namespace App\Enum;

enum DayType: string
{
    case WORKED = 'worked';
    case REMOTE = 'remote';
    case SCHOOL = 'school';
    case PTO = 'pto';
    case UTO = 'uto';
    case OFF = 'off';

    public function getLabel(): string
    {
        return match ($this) {
            self::WORKED => 'Bureau',
            self::REMOTE => 'Télétravail',
            self::SCHOOL => 'École',
            self::PTO => 'Congé payé',
            self::UTO => 'Congé non-payé',
            self::OFF => 'Absent',
        };
    }

    /**
     * Un jour qui compte comme une journée prestée (pour le décompte des jours saisis et le total d'heures).
     */
    public function isProductive(): bool
    {
        return match ($this) {
            self::WORKED, self::REMOTE, self::SCHOOL, self::PTO, self::UTO => true,
            self::OFF => false,
        };
    }

    /**
     * Le jour nécessite la saisie d'horaires (start/end/break).
     */
    public function requiresTimes(): bool
    {
        return $this === self::WORKED;
    }

    /**
     * Journée entière posée à l'avance : aucun formulaire de saisie quotidienne,
     * le forfait journalier du contrat s'applique tel quel.
     */
    public function isPlannedFullDay(): bool
    {
        return match ($this) {
            self::SCHOOL, self::PTO, self::UTO, self::OFF => true,
            self::WORKED, self::REMOTE => false,
        };
    }
}
