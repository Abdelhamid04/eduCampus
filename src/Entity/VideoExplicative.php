<?php

namespace App\Entity;

use App\Repository\VideoExplicativeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: VideoExplicativeRepository::class)]
#[ORM\HasLifecycleCallbacks]
class VideoExplicative
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Le titre est requis')]
    #[Assert\Length(min: 3, max: 255)]
    private ?string $titre = null;

    #[ORM\Column(length: 500, nullable: true)]
    #[Assert\Url(message: "L'URL video n'est pas valide.")]
    private ?string $urlVideo = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $videoFile = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'La description est requise')]
    #[Assert\Length(min: 10)]
    private ?string $description = null;

    #[ORM\ManyToOne(targetEntity: Cours::class, inversedBy: 'videos')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Le cours est requis')]
    private ?Cours $cours = null;

    #[ORM\ManyToOne(targetEntity: Chapitre::class, inversedBy: 'videos')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Le chapitre est requis')]
    private ?Chapitre $chapitre = null;

    #[ORM\Column]
    private ?\DateTime $dateCreation = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $niveau = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $studentAccessEnabled = false;

    public function __construct()
    {
        $this->dateCreation = new \DateTime();
    }

    #[ORM\PrePersist]
    public function setCreatedAtValue(): void
    {
        $this->dateCreation = new \DateTime();
    }

    public function getId(): ?int { return $this->id; }

    public function getTitre(): ?string { return $this->titre; }
    public function setTitre(?string $titre): static { $this->titre = $titre; return $this; }

    public function getUrlVideo(): ?string { return $this->urlVideo; }
    public function setUrlVideo(?string $urlVideo): static { $this->urlVideo = $urlVideo; return $this; }

    public function getVideoFile(): ?string { return $this->videoFile; }
    public function setVideoFile(?string $videoFile): static { $this->videoFile = $videoFile; return $this; }

    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): static { $this->description = $description; return $this; }

    public function getCours(): ?Cours { return $this->cours; }
    public function setCours(?Cours $cours): static { $this->cours = $cours; return $this; }

    public function getChapitre(): ?Chapitre { return $this->chapitre; }
    public function setChapitre(?Chapitre $chapitre): static { $this->chapitre = $chapitre; return $this; }

    public function getDateCreation(): ?\DateTime { return $this->dateCreation; }
    public function setDateCreation(?\DateTime $dateCreation): static { $this->dateCreation = $dateCreation; return $this; }

    public function getNiveau(): ?string { return $this->niveau; }
    public function setNiveau(?string $niveau): static { $this->niveau = $niveau; return $this; }

    public function isStudentAccessEnabled(): bool { return $this->studentAccessEnabled; }
    public function setStudentAccessEnabled(bool $studentAccessEnabled): static { $this->studentAccessEnabled = $studentAccessEnabled; return $this; }
}
