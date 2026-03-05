<?php

namespace App\Entity;

use App\Repository\CommandeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: CommandeRepository::class)]
#[Assert\Callback('validateDateCommandeCreate', groups: ['create'])]
#[Assert\Callback('validateDateCommandeEdit', groups: ['edit'])]
class Commande
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    #[Assert\NotNull(message: 'Le total est obligatoire.')]
    #[Assert\PositiveOrZero(message: 'Le total doit etre positif ou nul.')]
    private ?float $total = null;

    #[ORM\Column]
    #[Assert\NotNull(message: 'La date de commande est obligatoire.')]
    #[Assert\Type(\DateTimeInterface::class, message: 'La date de commande est invalide.')]
    private ?\DateTime $dateCommande = null;

    #[ORM\OneToMany(mappedBy: 'commande', targetEntity: LigneCommande::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Assert\Count(min: 1, minMessage: 'La commande doit contenir au moins un produit.')]
    private Collection $lignesCommande;

    #[ORM\ManyToOne(inversedBy: 'commandes')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $user = null;

    public function __construct()
    {
        $this->lignesCommande = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTotal(): ?float
    {
        return $this->total;
    }

    public function setTotal(float $total): static
    {
        $this->total = $total;

        return $this;
    }

    public function setTotalP(float $total): static
    {
        $this->total = $total;

        return $this;
    }

    public function getDateCommande(): ?\DateTime
    {
        return $this->dateCommande;
    }

    public function setDateCommande(?\DateTime $dateCommande): static
    {
        $this->dateCommande = $dateCommande;

        return $this;
    }

    public function getProduits(): array
    {
        $produits = [];
        foreach ($this->lignesCommande as $ligne) {
            $produits[] = [
                'id' => $ligne->getProduit()?->getId(),
                'nom' => $ligne->getNomProduit(),
                'prix' => $ligne->getPrixUnitaire(),
                'image' => $ligne->getImageProduit(),
                'quantite' => $ligne->getQuantite(),
            ];
        }

        return $produits;
    }

    public function setProduits(array $produits): static
    {
        $this->lignesCommande->clear();

        foreach ($produits as $item) {
            if (!is_array($item)) {
                continue;
            }

            $nom = (string) ($item['nom'] ?? 'Produit');
            $prix = (float) ($item['prix'] ?? $item['price'] ?? 0);
            $image = isset($item['image']) ? (string) $item['image'] : null;
            $quantite = (int) ($item['quantite'] ?? $item['qty'] ?? 1);

            $ligne = (new LigneCommande())
                ->setNomProduit($nom === '' ? 'Produit' : $nom)
                ->setPrixUnitaire($prix)
                ->setImageProduit($image === '' ? null : $image)
                ->setQuantite($quantite > 0 ? $quantite : 1);

            $this->addLigneCommande($ligne);
        }

        $this->recalculateTotal();

        return $this;
    }

    public function recalculateTotal(): void
    {
        $total = 0.0;
        foreach ($this->lignesCommande as $ligne) {
            $prix = (float) ($ligne->getPrixUnitaire() ?? 0);
            $quantite = (int) ($ligne->getQuantite() ?? 1);
            $total += $prix * max(1, $quantite);
        }

        $this->total = $total;
    }

    /**
     * @return Collection<int, LigneCommande>
     */
    public function getLignesCommande(): Collection
    {
        return $this->lignesCommande;
    }

    public function addLigneCommande(LigneCommande $ligneCommande): static
    {
        if (!$this->lignesCommande->contains($ligneCommande)) {
            $this->lignesCommande->add($ligneCommande);
            $ligneCommande->setCommande($this);
        }

        return $this;
    }

    public function removeLigneCommande(LigneCommande $ligneCommande): static
    {
        if ($this->lignesCommande->removeElement($ligneCommande) && $ligneCommande->getCommande() === $this) {
            $ligneCommande->setCommande(null);
        }

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function validateDateCommandeCreate(ExecutionContextInterface $context): void
    {
        if ($this->dateCommande === null) {
            return;
        }
        $today = (new \DateTime('today'))->format('Y-m-d');
        if ($this->dateCommande->format('Y-m-d') !== $today) {
            $context->buildViolation('La date de commande doit etre aujourd\'hui.')
                ->atPath('dateCommande')
                ->addViolation();
        }
    }

    public function validateDateCommandeEdit(ExecutionContextInterface $context): void
    {
        if ($this->dateCommande === null) {
            return;
        }
        $today = new \DateTime('today');
        if ($this->dateCommande < $today) {
            $context->buildViolation('La date de commande doit etre aujourd\'hui ou future.')
                ->atPath('dateCommande')
                ->addViolation();
        }
    }
}
