<?php

namespace App\Service;

use App\Entity\Cours;

final class CoursEntityManager
{
    public function validateRequiredFields(Cours $cours): bool
    {
        if (trim((string) $cours->getTitre()) === '') {
            throw new \InvalidArgumentException('titre is required');
        }

        if (trim((string) $cours->getDescription()) === '') {
            throw new \InvalidArgumentException('description is required');
        }

        if (trim((string) $cours->getNiveau()) === '') {
            throw new \InvalidArgumentException('niveau is required');
        }

        if (trim((string) $cours->getDomaine()) === '') {
            throw new \InvalidArgumentException('domaine is required');
        }

        return true;
    }
}
