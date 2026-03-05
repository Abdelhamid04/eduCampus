<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class PlacementQuestion
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(length: 50)]
    private string $language = 'english';

    #[ORM\Column(length: 10)]
    private string $level = 'A1';

    #[ORM\Column(type: 'text')]
    private string $question;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $option1 = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $option2 = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $option3 = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $option4 = null;

    #[ORM\Column(length: 255)]
    private string $correct;

    public function getId(): ?int { return $this->id; }
    public function getLanguage(): string { return $this->language; }
    public function setLanguage(string $l): static { $this->language = $l; return $this; }
    public function getLevel(): string { return $this->level; }
    public function setLevel(string $v): static { $this->level = $v; return $this; }
    public function getQuestion(): string { return $this->question; }
    public function setQuestion(string $q): static { $this->question = $q; return $this; }
    public function getOption1(): ?string { return $this->option1; }
    public function setOption1(?string $v): static { $this->option1 = $v; return $this; }
    public function getOption2(): ?string { return $this->option2; }
    public function setOption2(?string $v): static { $this->option2 = $v; return $this; }
    public function getOption3(): ?string { return $this->option3; }
    public function setOption3(?string $v): static { $this->option3 = $v; return $this; }
    public function getOption4(): ?string { return $this->option4; }
    public function setOption4(?string $v): static { $this->option4 = $v; return $this; }
    public function getCorrect(): string { return $this->correct; }
    public function setCorrect(string $v): static { $this->correct = $v; return $this; }
}
