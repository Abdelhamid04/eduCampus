<?php

namespace App\Service;

use App\Entity\Project;

class ProjectManager
{
    public function validate(Project $project): bool
    {
        if (empty(trim((string) $project->getTitle()))) {
            throw new \InvalidArgumentException('Le titre du projet est obligatoire');
        }

        if ($project->getCreatedBy() === null) {
            throw new \InvalidArgumentException('Le createur du projet est obligatoire');
        }

        if ($project->isPublished() && empty(trim((string) $project->getDeliverables()))) {
            throw new \InvalidArgumentException('Les livrables sont obligatoires pour publier un projet');
        }

        if (
            $project->getDeadline() !== null
            && $project->getCreatedAt() !== null
            && $project->getDeadline() < $project->getCreatedAt()
        ) {
            throw new \InvalidArgumentException('La deadline ne peut pas etre anterieure a la date de creation');
        }

        return true;
    }
}
