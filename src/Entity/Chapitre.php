<?php

namespace App\Entity;

use App\Repository\ChapitreRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ChapitreRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Chapitre
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Le titre est requis')]
    #[Assert\Length(min: 3, max: 255)]
    private ?string $titre = null;

    #[ORM\Column]
    #[Assert\NotNull(message: "L'ordre est requis")]
    #[Assert\PositiveOrZero(message: "L'ordre doit être un nombre positif")]
    private ?int $ordre = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'La description est requise')]
    #[Assert\Length(min: 10)]
    private ?string $description = null;

    #[ORM\ManyToOne(targetEntity: Cours::class, inversedBy: 'chapitres')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Le cours est requis')]
    private ?Cours $cours = null;

    #[ORM\OneToMany(mappedBy: 'chapitre', targetEntity: TD::class, cascade: ['remove'], orphanRemoval: true)]
    private Collection $tds;

    #[ORM\OneToMany(mappedBy: 'chapitre', targetEntity: VideoExplicative::class, cascade: ['remove'], orphanRemoval: true)]
    private Collection $videos;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $fichierC = null;

    #[ORM\Column]
    private ?\DateTime $dateCreation = null;

    public function __construct()
    {
        $this->tds = new ArrayCollection();
        $this->videos = new ArrayCollection();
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
    
    public function getOrdre(): ?int { return $this->ordre; }
    public function setOrdre(?int $ordre): static { $this->ordre = $ordre; return $this; }
    
    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): static { $this->description = $description; return $this; }
    
    public function getCours(): ?Cours { return $this->cours; }
    public function setCours(?Cours $cours): static { $this->cours = $cours; return $this; }

    public function getTds(): Collection { return $this->tds; }
    public function addTd(TD $td): static {
        if (!$this->tds->contains($td)) {
            $this->tds->add($td);
            $td->setChapitre($this);
        }
        return $this;
    }
    public function removeTd(TD $td): static {
        if ($this->tds->removeElement($td)) {
            if ($td->getChapitre() === $this) { $td->setChapitre(null); }
        }
        return $this;
    }

    public function getVideos(): Collection { return $this->videos; }
    public function addVideo(VideoExplicative $video): static {
        if (!$this->videos->contains($video)) {
            $this->videos->add($video);
            $video->setChapitre($this);
        }
        return $this;
    }
    public function removeVideo(VideoExplicative $video): static {
        if ($this->videos->removeElement($video)) {
            if ($video->getChapitre() === $this) { $video->setChapitre(null); }
        }
        return $this;
    }

    public function getFichierC(): ?string { return $this->fichierC; }
    public function setFichierC(?string $fichierC): static { $this->fichierC = $fichierC; return $this; }
    public function getDateCreation(): ?\DateTime { return $this->dateCreation; }
    public function setDateCreation(?\DateTime $dateCreation): static { $this->dateCreation = $dateCreation; return $this; }
}

