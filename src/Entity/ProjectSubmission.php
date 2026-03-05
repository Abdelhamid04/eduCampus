<?php

namespace App\Entity;

use App\Repository\ProjectSubmissionRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ProjectSubmissionRepository::class)]
class ProjectSubmission
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Project::class)]
    private ?Project $project = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    private ?User $student = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $textResponse = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $cahierPath = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $dossierPath = null;

    #[ORM\Column(type: 'datetime')]
    private ?\DateTimeInterface $submittedAt = null;

    public function __construct()
    {
        $this->submittedAt = new \DateTime();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProject(): ?Project
    {
        return $this->project;
    }

    public function setProject(?Project $project): static
    {
        $this->project = $project;

        return $this;
    }

    public function getStudent(): ?User
    {
        return $this->student;
    }

    public function setStudent(?User $student): static
    {
        $this->student = $student;

        return $this;
    }

    public function getTextResponse(): ?string
    {
        return $this->textResponse;
    }

    public function setTextResponse(?string $textResponse): static
    {
        $this->textResponse = $textResponse;

        return $this;
    }

    public function getCahierPath(): ?string
    {
        return $this->cahierPath;
    }

    public function setCahierPath(?string $cahierPath): static
    {
        $this->cahierPath = $cahierPath;

        return $this;
    }

    public function getDossierPath(): ?string
    {
        return $this->dossierPath;
    }

    public function setDossierPath(?string $dossierPath): static
    {
        $this->dossierPath = $dossierPath;

        return $this;
    }

    public function getSubmittedAt(): ?\DateTimeInterface
    {
        return $this->submittedAt;
    }
}
