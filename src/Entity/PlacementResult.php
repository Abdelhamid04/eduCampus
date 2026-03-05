<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class PlacementResult
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: 'App\\Entity\\User')]
    private $user;

    #[ORM\Column(length: 50)]
    private string $language = 'english';

    #[ORM\Column(type: 'integer')]
    private int $score = 0; // percent

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $levelEstimated = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $takenAt;

    public function __construct()
    {
        $this->takenAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getUser() { return $this->user; }
    public function setUser($u): static { $this->user = $u; return $this; }
    public function getLanguage(): string { return $this->language; }
    public function setLanguage(string $l): static { $this->language = $l; return $this; }
    public function getScore(): int { return $this->score; }
    public function setScore(int $s): static { $this->score = $s; return $this; }
    public function getLevelEstimated(): ?string { return $this->levelEstimated; }
    public function setLevelEstimated(?string $l): static { $this->levelEstimated = $l; return $this; }
    public function getTakenAt(): \DateTimeImmutable { return $this->takenAt; }
}
