<?php

namespace App\Entity;

use App\Repository\CoursRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CoursRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Cours
{
    public const DEFAULT_NIVEAU = '1er';
    public const DEFAULT_DOMAINE = 'General';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Le titre est requis')]
    #[Assert\Length(min: 3, max: 255)]
    private ?string $titre = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'La description est requise')]
    #[Assert\Length(min: 10)]
    private ?string $description = null;

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank(message: 'Le niveau est requis')]
    private ?string $niveau = self::DEFAULT_NIVEAU;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Le domaine est requis')]
    private ?string $domaine = self::DEFAULT_DOMAINE;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $image = null;

    #[ORM\Column]
    private ?\DateTime $dateCreation = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $driveAutoSync = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $driveStudentAccessEnabled = false;

    #[ORM\OneToMany(mappedBy: 'cours', targetEntity: Chapitre::class, cascade: ['persist', 'remove'])]
    #[ORM\OrderBy(['ordre' => 'ASC'])]
    private Collection $chapitres;

    #[ORM\OneToMany(mappedBy: 'cours', targetEntity: TD::class, cascade: ['remove'], orphanRemoval: true)]
    private Collection $tds;

    #[ORM\OneToMany(mappedBy: 'cours', targetEntity: VideoExplicative::class, cascade: ['remove'], orphanRemoval: true)]
    private Collection $videos;

    #[ORM\OneToMany(mappedBy: 'cours', targetEntity: Exam::class)]
    private Collection $exams;

    public function __construct()
    {
        $this->chapitres = new ArrayCollection();
        $this->tds = new ArrayCollection();
        $this->videos = new ArrayCollection();
        $this->dateCreation = new \DateTime();
        $this->exams = new ArrayCollection();
        $this->niveau = self::DEFAULT_NIVEAU;
        $this->domaine = self::DEFAULT_DOMAINE;
    }

    #[ORM\PrePersist]
    public function setCreatedAtValue(): void
    {
        $this->dateCreation = new \DateTime();
    }

    public function getId(): ?int { return $this->id; }
    public function getTitre(): ?string { return $this->titre; }
    public function setTitre(?string $titre): static { $this->titre = $titre; return $this; }
    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): static { $this->description = $description; return $this; }
    public function getNiveau(): ?string { return $this->niveau; }
    public function setNiveau(?string $niveau): static { $this->niveau = $niveau; return $this; }
    public function getDomaine(): ?string { return $this->domaine; }
    public function setDomaine(?string $domaine): static { $this->domaine = $domaine; return $this; }
    public function getImage(): ?string { return $this->image; }
    public function setImage(?string $image): static { $this->image = $image; return $this; }
    public function getDateCreation(): ?\DateTime { return $this->dateCreation; }
    public function setDateCreation(?\DateTime $dateCreation): static { $this->dateCreation = $dateCreation; return $this; }
    public function isDriveAutoSync(): bool { return $this->driveAutoSync; }
    public function setDriveAutoSync(bool $driveAutoSync): static { $this->driveAutoSync = $driveAutoSync; return $this; }
    public function isDriveStudentAccessEnabled(): bool { return $this->driveStudentAccessEnabled; }
    public function setDriveStudentAccessEnabled(bool $driveStudentAccessEnabled): static { $this->driveStudentAccessEnabled = $driveStudentAccessEnabled; return $this; }

    public function getChapitres(): Collection { return $this->chapitres; }
    public function addChapitre(Chapitre $chapitre): static {
        if (!$this->chapitres->contains($chapitre)) {
            $this->chapitres->add($chapitre);
            $chapitre->setCours($this);
        }
        return $this;
    }
    public function removeChapitre(Chapitre $chapitre): static {
        if ($this->chapitres->removeElement($chapitre)) {
            if ($chapitre->getCours() === $this) { $chapitre->setCours(null); }
        }
        return $this;
    }

    public function getTds(): Collection { return $this->tds; }
    public function addTd(TD $td): static {
        if (!$this->tds->contains($td)) {
            $this->tds->add($td);
            $td->setCours($this);
        }
        return $this;
    }
    public function removeTd(TD $td): static {
        if ($this->tds->removeElement($td)) {
            if ($td->getCours() === $this) { $td->setCours(null); }
        }
        return $this;
    }

    public function getVideos(): Collection { return $this->videos; }
    public function addVideo(VideoExplicative $video): static {
        if (!$this->videos->contains($video)) {
            $this->videos->add($video);
            $video->setCours($this);
        }
        return $this;
    }
    public function removeVideo(VideoExplicative $video): static {
        if ($this->videos->removeElement($video)) {
            if ($video->getCours() === $this) { $video->setCours(null); }
        }
        return $this;
    }
    public function getExams(): Collection
    {
        return $this->exams;
    }

}

