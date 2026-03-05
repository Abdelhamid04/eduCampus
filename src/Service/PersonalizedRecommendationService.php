<?php

namespace App\Service;

use App\Entity\Commande;
use App\Entity\LigneCommande;
use App\Entity\Produit;
use App\Entity\User;
use App\Repository\ProduitRepository;
use Doctrine\ORM\EntityManagerInterface;

class PersonalizedRecommendationService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProduitRepository $produitRepository,
        private readonly AiRecommendationReranker $aiReranker,
    ) {
    }

    /**
     * @return array{items: array<int, array{produit: Produit, score: float, reason: string, source: string}>, mode: string, debug_reason: string}
     */
    public function buildForUser(?User $user, int $limit = 6): array
    {
        $candidates = $this->produitRepository->findBy([], ['id' => 'DESC'], 200);

        if (!$user instanceof User) {
            $fallback = $this->fallbackRecommendations($candidates, $limit);
            return [
                'items' => array_map(static function (array $item): array {
                    $item['source'] = 'V1';
                    return $item;
                }, $fallback),
                'mode' => 'V1',
                'debug_reason' => 'Connectez-vous et passez des commandes pour activer la personnalisation AI.',
            ];
        }

        $purchaseSignals = $this->getUserPurchaseSignals($user);
        $categoryWeights = $purchaseSignals['category_weights'];
        $purchasedProductIds = $purchaseSignals['purchased_product_ids'];

        $coPurchaseWeights = $this->getCoPurchaseSignals(array_keys($purchasedProductIds));
        $similarProfileWeights = $this->getSimilarProfileSignals($user, array_keys($categoryWeights));
        $topSellerWeights = $this->getTopSellerWeights(30);

        $scored = [];
        foreach ($candidates as $produit) {
            if (!$produit instanceof Produit) {
                continue;
            }

            $productId = $produit->getId();
            if ($productId === null) {
                continue;
            }
            $productId = (int) $productId;

            if ((int) ($produit->getStock() ?? 0) <= 0) {
                continue;
            }

            $score = 0.0;
            $reasons = [];
            $categorie = (string) ($produit->getCategorie() ?? '');

            if ($categorie !== '' && isset($categoryWeights[$categorie])) {
                $score += min(14.0, 4.0 + ($categoryWeights[$categorie] * 1.5));
                $qty = (int) round((float) $categoryWeights[$categorie]);
                $reasons[] = sprintf('meme categorie que vos %d achat%s', $qty, $qty > 1 ? 's' : '');
            }

            if (isset($coPurchaseWeights[$productId])) {
                $score += min(12.0, $coPurchaseWeights[$productId] * 2.0);
                $qty = (int) round((float) $coPurchaseWeights[$productId]);
                $reasons[] = sprintf('souvent associe a vos commandes (%d vente%s)', $qty, $qty > 1 ? 's' : '');
            }

            if (isset($similarProfileWeights[$productId])) {
                $score += min(10.0, $similarProfileWeights[$productId]);
                $qty = (int) round((float) $similarProfileWeights[$productId]);
                $reasons[] = sprintf('achete par des profils similaires (%d achat%s)', $qty, $qty > 1 ? 's' : '');
            }

            if (isset($topSellerWeights[$productId])) {
                $score += $topSellerWeights[$productId];
                $reasons[] = 'top vente recente';
            }

            if (isset($purchasedProductIds[$productId])) {
                $score -= 2.0;
            }

            if ($score <= 0.0) {
                continue;
            }

            $scored[] = [
                'produit' => $produit,
                'score' => round($score, 2),
                'reason' => $this->buildReasonText($reasons),
            ];
        }

        usort(
            $scored,
            static fn(array $a, array $b): int => ($b['score'] <=> $a['score'])
                ?: (($b['produit']->getId() ?? 0) <=> ($a['produit']->getId() ?? 0))
        );

        $topCandidates = [];
        $selectedIds = [];
        foreach ($scored as $item) {
            $produit = $item['produit'];
            $id = (int) ($produit->getId() ?? 0);
            if ($id <= 0 || isset($selectedIds[$id])) {
                continue;
            }
            $topCandidates[] = $item;
            $selectedIds[$id] = true;
            if (count($topCandidates) >= 5) {
                break;
            }
        }

        $reranked = $this->aiReranker->rerank($topCandidates, $user, $limit);
        $selected = $reranked['items'];
        $mode = $reranked['used_ai'] ? 'AI' : 'V1';
        $debugReason = (string) ($reranked['debug_reason'] ?? '');
        $source = $reranked['used_ai'] ? 'AI' : 'V1';
        foreach ($selected as $index => $item) {
            $item['source'] = $source;
            $selected[$index] = $item;
        }
        $selectedIds = [];
        foreach ($selected as $item) {
            $id = (int) (($item['produit']->getId() ?? 0));
            if ($id > 0) {
                $selectedIds[$id] = true;
            }
        }

        if (count($selected) < $limit) {
            foreach ($this->fallbackRecommendations($candidates, $limit * 2) as $fallback) {
                $produit = $fallback['produit'];
                $id = (int) ($produit->getId() ?? 0);
                if ($id <= 0 || isset($selectedIds[$id])) {
                    continue;
                }
                $fallback['source'] = 'V1';
                $selected[] = $fallback;
                $selectedIds[$id] = true;
                if (count($selected) >= $limit) {
                    break;
                }
            }
        }

        return [
            'items' => array_slice($selected, 0, $limit),
            'mode' => $mode,
            'debug_reason' => $debugReason,
        ];
    }

    /**
     * @param Produit[] $candidates
     * @return array<int, array{produit: Produit, score: float, reason: string}>
     */
    private function fallbackRecommendations(array $candidates, int $limit): array
    {
        $topSellerWeights = $this->getTopSellerWeights(50);

        $items = [];
        foreach ($candidates as $produit) {
            if (!$produit instanceof Produit || (int) ($produit->getStock() ?? 0) <= 0 || $produit->getId() === null) {
                continue;
            }

            $id = (int) $produit->getId();
            $score = $topSellerWeights[$id] ?? 0.0;
            if ($score <= 0.0) {
                $score = 0.1;
            }

            $items[] = [
                'produit' => $produit,
                'score' => $score,
                'reason' => isset($topSellerWeights[$id]) ? 'top vente recente' : 'nouveau produit',
            ];
        }

        usort(
            $items,
            static fn(array $a, array $b): int => ($b['score'] <=> $a['score'])
                ?: (($b['produit']->getId() ?? 0) <=> ($a['produit']->getId() ?? 0))
        );

        return array_slice($items, 0, $limit);
    }

    /**
     * @return array{category_weights: array<string, float>, purchased_product_ids: array<int, bool>}
     */
    private function getUserPurchaseSignals(User $user): array
    {
        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(lc.produit) AS productId, p.categorie AS categorie, SUM(lc.quantite) AS qty')
            ->from(Commande::class, 'c')
            ->join('c.lignesCommande', 'lc')
            ->join('lc.produit', 'p')
            ->where('c.user = :user')
            ->andWhere('lc.produit IS NOT NULL')
            ->setParameter('user', $user)
            ->groupBy('lc.produit, p.categorie')
            ->getQuery()
            ->getArrayResult();

        $categoryWeights = [];
        $purchasedProductIds = [];
        foreach ($rows as $row) {
            $productId = (int) ($row['productId'] ?? 0);
            if ($productId > 0) {
                $purchasedProductIds[$productId] = true;
            }

            $categorie = (string) ($row['categorie'] ?? '');
            if ($categorie !== '') {
                $categoryWeights[$categorie] = ($categoryWeights[$categorie] ?? 0.0) + (float) ($row['qty'] ?? 0);
            }
        }

        return [
            'category_weights' => $categoryWeights,
            'purchased_product_ids' => $purchasedProductIds,
        ];
    }

    /**
     * @param int[] $seedProductIds
     * @return array<int, float>
     */
    private function getCoPurchaseSignals(array $seedProductIds): array
    {
        if ($seedProductIds === []) {
            return [];
        }

        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(lc2.produit) AS productId, SUM(lc2.quantite) AS qty')
            ->from(LigneCommande::class, 'lc1')
            ->join('lc1.commande', 'cmd')
            ->join('cmd.lignesCommande', 'lc2')
            ->where('lc1.produit IS NOT NULL')
            ->andWhere('lc2.produit IS NOT NULL')
            ->andWhere('IDENTITY(lc1.produit) IN (:seedIds)')
            ->andWhere('IDENTITY(lc2.produit) NOT IN (:seedIds)')
            ->setParameter('seedIds', array_values($seedProductIds))
            ->groupBy('lc2.produit')
            ->orderBy('qty', 'DESC')
            ->setMaxResults(40)
            ->getQuery()
            ->getArrayResult();

        $weights = [];
        foreach ($rows as $row) {
            $productId = (int) ($row['productId'] ?? 0);
            if ($productId <= 0) {
                continue;
            }
            $weights[$productId] = (float) ($row['qty'] ?? 0);
        }

        return $weights;
    }

    /**
     * @param string[] $categories
     * @return array<int, float>
     */
    private function getSimilarProfileSignals(User $user, array $categories): array
    {
        if ($categories === []) {
            return [];
        }

        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(lc.produit) AS productId, SUM(lc.quantite) AS qty')
            ->from(Commande::class, 'c')
            ->join('c.lignesCommande', 'lc')
            ->join('lc.produit', 'p')
            ->where('c.user != :user')
            ->andWhere('p.categorie IN (:categories)')
            ->setParameter('user', $user)
            ->setParameter('categories', $categories)
            ->groupBy('lc.produit')
            ->orderBy('qty', 'DESC')
            ->setMaxResults(50)
            ->getQuery()
            ->getArrayResult();

        $weights = [];
        foreach ($rows as $row) {
            $productId = (int) ($row['productId'] ?? 0);
            if ($productId <= 0) {
                continue;
            }
            $weights[$productId] = (float) ($row['qty'] ?? 0);
        }

        return $weights;
    }

    /**
     * @return array<int, float>
     */
    private function getTopSellerWeights(int $limit = 30): array
    {
        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(lc.produit) AS productId, SUM(lc.quantite) AS qty')
            ->from(LigneCommande::class, 'lc')
            ->where('lc.produit IS NOT NULL')
            ->groupBy('lc.produit')
            ->orderBy('qty', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        $weights = [];
        $rank = 0;
        foreach ($rows as $row) {
            ++$rank;
            $productId = (int) ($row['productId'] ?? 0);
            if ($productId <= 0) {
                continue;
            }
            $weights[$productId] = max(1.0, (float) ($limit - $rank + 1) / 3.0);
        }

        return $weights;
    }

    /**
     * @param string[] $reasons
     */
    private function buildReasonText(array $reasons): string
    {
        if ($reasons === []) {
            return 'selection personnalisee selon votre activite';
        }

        if (count($reasons) === 1) {
            return $reasons[0];
        }

        return $reasons[0] . ' + ' . $reasons[1];
    }
}
