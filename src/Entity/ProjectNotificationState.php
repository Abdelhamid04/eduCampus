<?php

namespace App\Entity;

use App\Repository\ProjectNotificationStateRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ProjectNotificationStateRepository::class)]
#[ORM\Table(name: 'project_notification_state')]
#[ORM\UniqueConstraint(name: 'uniq_project_notification_state_staff', fields: ['staff'])]
class ProjectNotificationState
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $staff = null;

    #[ORM\Column(type: 'integer')]
    private int $lastSeenSubmissionId = 0;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStaff(): ?User
    {
        return $this->staff;
    }

    public function setStaff(?User $staff): static
    {
        $this->staff = $staff;

        return $this;
    }

    public function getLastSeenSubmissionId(): int
    {
        return $this->lastSeenSubmissionId;
    }

    public function setLastSeenSubmissionId(int $lastSeenSubmissionId): static
    {
        $this->lastSeenSubmissionId = max(0, $lastSeenSubmissionId);

        return $this;
    }
}
