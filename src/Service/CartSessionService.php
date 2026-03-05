<?php

namespace App\Service;

use App\Repository\ProduitRepository;
use Symfony\Component\HttpFoundation\RequestStack;

class CartSessionService
{
    private const SESSION_KEY = 'marketplace_cart';

    public function __construct(private RequestStack $requestStack)
    {
    }

    public function has(int $produitId): bool
    {
        $cart = $this->getRawCart();

        return isset($cart[$produitId]);
    }

    public function getQuantity(int $produitId): int
    {
        $cart = $this->getRawCart();

        return max(0, (int) ($cart[$produitId] ?? 0));
    }

    public function add(int $produitId, int $quantite = 1): void
    {
        $cart = $this->getRawCart();
        $quantite = max(1, $quantite);
        $cart[$produitId] = ($cart[$produitId] ?? 0) + $quantite;
        $this->setRawCart($cart);
    }

    public function setQuantity(int $produitId, int $quantite): void
    {
        $cart = $this->getRawCart();
        $quantite = max(1, $quantite);
        $cart[$produitId] = $quantite;
        $this->setRawCart($cart);
    }

    public function remove(int $produitId): void
    {
        $cart = $this->getRawCart();
        unset($cart[$produitId]);
        $this->setRawCart($cart);
    }

    public function clear(): void
    {
        $this->setRawCart([]);
    }

    /**
     * @return array<int, array{id: int, produit: object, quantite: int, prix: float}>
     */
    public function getDetailedItems(ProduitRepository $produitRepository): array
    {
        $cart = $this->getRawCart();
        if ($cart === []) {
            return [];
        }

        $ids = array_map('intval', array_keys($cart));
        $produits = $produitRepository->findBy(['id' => $ids]);
        $produitsById = [];
        foreach ($produits as $produit) {
            $produitsById[$produit->getId()] = $produit;
        }

        $items = [];
        $cleanCart = [];
        foreach ($cart as $id => $quantite) {
            $produitId = (int) $id;
            if (!isset($produitsById[$produitId])) {
                continue;
            }

            $quantite = max(1, (int) $quantite);
            $produit = $produitsById[$produitId];
            $cleanCart[$produitId] = $quantite;
            $items[] = [
                'id' => $produitId,
                'produit' => $produit,
                'quantite' => $quantite,
                'prix' => (float) ($produit->getPrix() ?? 0),
            ];
        }

        if ($cleanCart !== $cart) {
            $this->setRawCart($cleanCart);
        }

        return $items;
    }

    public function getSummary(ProduitRepository $produitRepository): array
    {
        $items = $this->getDetailedItems($produitRepository);
        $count = 0;
        $total = 0.0;
        $list = [];

        foreach ($items as $item) {
            $produit = $item['produit'];
            $quantite = $item['quantite'];
            $prix = $item['prix'];
            $count += $quantite;
            $total += $prix * $quantite;
            $list[] = [
                'id' => $item['id'],
                'nom' => $produit->getNom(),
                'image' => $produit->getImage(),
                'quantite' => $quantite,
                'prix' => $prix,
            ];
        }

        return [
            'count' => $count,
            'total' => $total,
            'items' => $list,
        ];
    }

    /**
     * @return array<int, int>
     */
    private function getRawCart(): array
    {
        $session = $this->requestStack->getSession();
        if ($session === null) {
            return [];
        }

        $cart = $session->get(self::SESSION_KEY, []);
        if (!is_array($cart)) {
            return [];
        }

        $normalized = [];
        foreach ($cart as $id => $quantite) {
            $produitId = (int) $id;
            $qty = (int) $quantite;
            if ($produitId > 0 && $qty > 0) {
                $normalized[$produitId] = $qty;
            }
        }

        return $normalized;
    }

    /**
     * @param array<int, int> $cart
     */
    private function setRawCart(array $cart): void
    {
        $session = $this->requestStack->getSession();
        if ($session === null) {
            return;
        }

        $session->set(self::SESSION_KEY, $cart);
    }
}
