<?php

namespace App\Controller;

use App\Entity\LigneCommande;
use App\Repository\CommandeRepository;
use App\Repository\AvisRepository;
use App\Repository\ProduitRepository;
use App\Service\PersonalizedRecommendationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class MarketplaceController extends AbstractController
{
    #[Route('/marketplace', name: 'marketplace')]
    public function index(
        Request $request,
        ProduitRepository $produitRepository,
        CommandeRepository $commandeRepository,
        PersonalizedRecommendationService $recommendationService,
        AvisRepository $avisRepository,
        EntityManagerInterface $entityManager
    ): Response
    {
        $search = trim((string) $request->query->get('search', $request->query->get('q', '')));
        $categorie = (string) $request->query->get('categorie', '');
        $type = (string) $request->query->get('type', '');
        $sortBy = (string) $request->query->get('sort', 'recent');
        $page = (int) $request->query->get('page', 1);
        $limit = 12;

        $result = $produitRepository->searchPaginated($search, $categorie, $type, $page, $limit, $sortBy);

        $types = [
            'PHYSIQUE',
            'NUMERIQUE',
        ];

        $categories_physical = ['Maquettes', 'Manettes', 'Fournitures scolaires'];
        $categories_numerical = ['Silver', 'Gold'];

        $categories = $produitRepository->findDistinctCategories();

        $user = $this->getUser();
        $commandes = [];
        $historique = [];
        if ($user) {
            $commandes = $commandeRepository->findBy(
                ['user' => $user],
                ['dateCommande' => 'DESC'],
                8
            );

            $now = new \DateTimeImmutable();
            foreach ($commandes as $commande) {
                $dateCommande = $commande->getDateCommande();
                $canCancel = false;
                $remainingMinutes = 0;

                if ($dateCommande instanceof \DateTimeInterface) {
                    $remainingSeconds = 1800 - ($now->getTimestamp() - $dateCommande->getTimestamp());
                    if ($remainingSeconds > 0) {
                        $canCancel = true;
                        $remainingMinutes = (int) ceil($remainingSeconds / 60);
                    }
                }

                $historique[] = [
                    'commande' => $commande,
                    'can_cancel' => $canCancel,
                    'remaining_minutes' => $remainingMinutes,
                ];
            }
        }

        $recommendationPayload = $recommendationService->buildForUser($user, 6);
        $recommendations = is_array($recommendationPayload['items'] ?? null) ? $recommendationPayload['items'] : [];
        $recommendationMode = (string) ($recommendationPayload['mode'] ?? 'V1');
        $recommendationDebug = (string) ($recommendationPayload['debug_reason'] ?? '');
        $voiceSummaries = $this->buildVoiceSummaries(
            $result['produits'],
            $avisRepository,
            $entityManager
        );

        return $this->render('marketplace/index.html.twig', [
            'controller_name' => 'MarketplaceController',
            'produits' => $result['produits'],
            'total' => $result['total'],
            'pages' => $result['pages'],
            'current_page' => $result['current_page'],
            'search' => $search,
            'categorie_filter' => $categorie,
            'type_filter' => $type,
            'sort_by' => $sortBy,
            'categories' => $categories,
            'types' => $types,
            'categories_physical' => $categories_physical,
            'categories_numerical' => $categories_numerical,
            'commandes' => $commandes,
            'historique' => $historique,
            'recommendations' => $recommendations,
            'recommendation_mode' => $recommendationMode,
            'recommendation_debug' => $recommendationDebug,
            'voice_summaries' => $voiceSummaries,
        ]);
    }

    /**
     * @param array<int, object> $produits
     * @return array<int, string>
     */
    private function buildVoiceSummaries(
        array $produits,
        AvisRepository $avisRepository,
        EntityManagerInterface $entityManager
    ): array {
        $ids = [];
        $byId = [];
        foreach ($produits as $produit) {
            if (!method_exists($produit, 'getId')) {
                continue;
            }
            $id = (int) ($produit->getId() ?? 0);
            if ($id <= 0) {
                continue;
            }
            $ids[] = $id;
            $byId[$id] = $produit;
        }

        if ($ids === []) {
            return [];
        }

        $topRows = $entityManager->createQueryBuilder()
            ->select('IDENTITY(lc.produit) AS produit_id, COALESCE(SUM(lc.quantite), 0) AS qty')
            ->from(LigneCommande::class, 'lc')
            ->where('lc.produit IS NOT NULL')
            ->groupBy('lc.produit')
            ->orderBy('qty', 'DESC')
            ->setMaxResults(5)
            ->getQuery()
            ->getArrayResult();

        $top5ProductIds = [];
        foreach ($topRows as $row) {
            $pid = (int) ($row['produit_id'] ?? 0);
            if ($pid <= 0) {
                continue;
            }
            $top5ProductIds[$pid] = true;
        }

        $voice = [];
        foreach ($byId as $id => $produit) {
            $avisStats = $avisRepository->getStatsForProduit($produit);
            $avg = (float) ($avisStats['avg'] ?? 0);
            $count = (int) ($avisStats['count'] ?? 0);
            $satisfaction = $this->satisfactionLabel($avg);
            $isTop5 = isset($top5ProductIds[$id]);

            if ($count > 0) {
                $voice[$id] = sprintf(
                    'Produit %s. Avis global: note moyenne %.2f sur 5, basee sur %d avis, satisfaction %s. %s.',
                    (string) ($produit->getNom() ?? 'produit'),
                    $avg,
                    $count,
                    $satisfaction,
                    $isTop5 ? 'Ce produit est parmi les top 5 ventes.' : 'Ce produit n est pas parmi les top 5 ventes.'
                );
            } else {
                $voice[$id] = sprintf(
                    'Produit %s. Aucun avis pour le moment. %s.',
                    (string) ($produit->getNom() ?? 'produit'),
                    $isTop5 ? 'Ce produit est parmi les top 5 ventes.' : 'Ce produit n est pas parmi les top 5 ventes.'
                );
            }
        }

        return $voice;
    }

    private function satisfactionLabel(float $avg): string
    {
        if ($avg >= 4.0) {
            return 'satisfaisante';
        }
        if ($avg >= 2.5) {
            return 'moyenne';
        }

        return 'insatisfaisante';
    }
}
