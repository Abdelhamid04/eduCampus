<?php

namespace App\Service;

use App\Entity\Chapitre;

final class ChapitreEntityManager
{
    public function validateRequiredFields(Chapitre $chapitre): bool
    {
        if (trim((string) $chapitre->getTitre()) === '') {
            throw new \InvalidArgumentException('titre is required');
        }

        if ($chapitre->getOrdre() === null) {
            throw new \InvalidArgumentException('ordre is required');
        }

        if (trim((string) $chapitre->getDescription()) === '') {
            throw new \InvalidArgumentException('description is required');
        }

        if ($chapitre->getCours() === null) {
            throw new \InvalidArgumentException('cours is required');
        }

        return true;
    }
}
