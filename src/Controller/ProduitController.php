<?php

namespace App\Controller;

use App\Entity\Avis;
use App\Entity\Commande;
use App\Entity\LigneCommande;
use App\Entity\Produit;
use App\Entity\User;
use App\Form\AvisType;
use App\Form\ProduitTypeExtended;
use App\Repository\AvisRepository;
use App\Repository\ProduitRepository;
use App\Service\StockForecastAiService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/produit')]
final class ProduitController extends AbstractController
{
    private SluggerInterface $slugger;

    public function __construct(SluggerInterface $slugger)
    {
        $this->slugger = $slugger;
    }

    /**
     * Marketplace avec recherche et pagination
     */
    #[Route('/marketplace', name: 'app_marketplace', methods: ['GET'])]
    public function marketplace(Request $request, ProduitRepository $produitRepository): Response
    {
        $search = $request->query->get('search', '');
        $categorie = $request->query->get('categorie', '');
        $type = $request->query->get('type', '');
        $sortBy = $request->query->get('sort', 'recent');
        $page = (int) $request->query->get('page', 1);
        $limit = 12; // Produits par page

        // Récupérer les produits avec pagination et filtres
        $result = $produitRepository->searchPaginated($search, $categorie, $type, $page, $limit, $sortBy);

        // Récupérer les catégories et types disponibles pour les filtres
        // For front filters we provide the two allowed types and their categories
        $types = [
            'PHYSIQUE',
            'NUMERIQUE',
        ];

        $categories_physical = ['Maquettes', 'Manettes', 'Fournitures scolaires'];
        $categories_numerical = ['Silver', 'Gold'];

        // Also keep legacy distinct categories for broad selection if needed
        $categories = [
            ProduitTypeExtended::TYPE_PHYSIQUE => ['Maquettes', 'Manettes', 'Fournitures scolaires'],
            ProduitTypeExtended::TYPE_NUMERIQUE => ['Silver', 'Gold'],
        ];
        $categories = array_values(array_unique(array_merge($categories[ProduitTypeExtended::TYPE_PHYSIQUE], $categories[ProduitTypeExtended::TYPE_NUMERIQUE])));

        $viewData = [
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
        ];

        if ($request->isXmlHttpRequest() || $request->query->getBoolean('ajax')) {
            return $this->render('frontend/marketplace/_results.html.twig', $viewData);
        }

        return $this->render('frontend/marketplace/index.html.twig', $viewData);
    }

    #[Route(name: 'app_produit_index', methods: ['GET'])]
    public function index(
        Request $request,
        ProduitRepository $produitRepository,
        StockForecastAiService $stockForecastAiService
    ): Response
    {
        $search = trim((string) $request->query->get('search', ''));
        $categorie = $request->query->get('categorie', '');
        $type = $request->query->get('type', '');
        $sortBy = $request->query->get('sort', 'recent');
        $page = (int) $request->query->get('page', 1);
        $limit = 10;
        $analyzeAi = $request->query->getBoolean('analyze_ai');

        $result = $produitRepository->searchPaginated($search, $categorie, $type, $page, $limit, $sortBy);

        $categories = [
            ProduitTypeExtended::TYPE_PHYSIQUE => ['Maquettes', 'Manettes', 'Fournitures scolaires'],
            ProduitTypeExtended::TYPE_NUMERIQUE => ['Silver', 'Gold'],
        ];
        $categories = array_values(array_unique(array_merge($categories[ProduitTypeExtended::TYPE_PHYSIQUE], $categories[ProduitTypeExtended::TYPE_NUMERIQUE])));

        $aiStatus = '';
        if ($analyzeAi) {
            $flag = strtolower((string) (getenv('AI_STOCK_ENABLED') ?: ($_ENV['AI_STOCK_ENABLED'] ?? '0')));
            if (!in_array($flag, ['1', 'true', 'yes', 'on'], true)) {
                $aiStatus = 'AI_STOCK_ENABLED est desactive.';
            } elseif ((string) (getenv('OPENAI_API_KEY') ?: ($_ENV['OPENAI_API_KEY'] ?? '')) === '') {
                $aiStatus = 'OPENAI_API_KEY manquante.';
            }
        }

        $forecasts = $stockForecastAiService->buildForProducts($result['produits'], $analyzeAi);
        if ($analyzeAi) {
            $lastError = trim((string) $stockForecastAiService->getLastAiError());
            if ($lastError !== '') {
                $aiStatus = $aiStatus !== '' ? $aiStatus.' '.$lastError : $lastError;
            }
        }

        return $this->render('produit/index.html.twig', [
            'produits' => $result['produits'],
            'total' => $result['total'],
            'pages' => $result['pages'],
            'current_page' => $result['current_page'],
            'categories' => $categories,
            'types' => $produitRepository->findDistinctTypes(),
            'search' => $search,
            'categorie_filter' => $categorie,
            'type_filter' => $type,
            'sort_by' => $sortBy,
            'analyze_ai' => $analyzeAi,
            'stock_forecasts' => $forecasts,
            'ai_status' => $aiStatus,
        ]);
    }

    #[Route('/new', name: 'app_produit_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, ValidatorInterface $validator): Response
    {
        $produit = new Produit();
        $user = $this->getUser();
        if ($user) {
            $produit->setUser($user);
        }
        $form = $this->createForm(ProduitTypeExtended::class, $produit);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            // Validation des données d'entité
            $errors = $validator->validate($produit);

            // Contrôle cohérence type / catégorie côté contrôleur
            $coherenceErrors = $this->validateTypeAndCategory($produit);

            // Validation du fichier image
            $imageFile = $form->get('image')->getData();
            $imageErrors = $this->validateImageFile($imageFile);

            if (count($errors) === 0 && count($imageErrors) === 0 && count($coherenceErrors) === 0) {
                if ($imageFile) {
                    $produit->setImage($this->saveImageFile($imageFile));
                }

                $entityManager->persist($produit);
                $entityManager->flush();

                $this->addFlash('success', 'Produit créé avec succès !');
                return $this->redirectToRoute('app_produit_index', [], Response::HTTP_SEE_OTHER);
            } else {
                // Afficher les erreurs de validation
                foreach ($errors as $error) {
                    $this->addFlash('error', $error->getPropertyPath() . ' : ' . $error->getMessage());
                }
                foreach ($imageErrors as $error) {
                    $this->addFlash('error', $error);
                }
                foreach ($coherenceErrors as $err) {
                    $this->addFlash('error', $err);
                }
            }
        }

        return $this->render('produit/new.html.twig', [
            'produit' => $produit,
            'form' => $form,
        ]);
    }

    #[Route('/details/{id}', name: 'app_produit_show_admin', methods: ['GET'])]
    public function show(Produit $produit): Response
    {
        return $this->render('produit/show.html.twig', [
            'produit' => $produit,
        ]);
    }

    #[Route('/marketplace/{id}', name: 'app_marketplace_produit_show', methods: ['GET', 'POST'])]
    public function showMarketplace(
        Request $request,
        Produit $produit,
        \App\Repository\PanierRepository $panierRepository,
        AvisRepository $avisRepository,
        EntityManagerInterface $entityManager
    ): Response
    {
        $user = $this->getUser();
        $inCart = false;
        $canReview = false;
        $reviewReason = null;
        $avis = new Avis();
        $existingAvis = null;

        if ($user) {
            $inCart = $panierRepository->findOneBy([
                'user' => $user,
                'produit' => $produit,
            ]) !== null;

            if ($user instanceof User) {
                $existingAvis = $avisRepository->findOneBy([
                    'user' => $user,
                    'produit' => $produit,
                ]);

                if ($existingAvis instanceof Avis) {
                    $avis = $existingAvis;
                    $canReview = true;
                    $reviewReason = 'Vous pouvez modifier votre avis.';
                } elseif ($this->hasUserOrderedProduct($user, $produit, $entityManager)) {
                    $canReview = true;
                } else {
                    $reviewReason = 'Vous devez commander ce produit avant de laisser un avis.';
                }
            }
        }

        $avisForm = $this->createForm(AvisType::class, $avis);
        $avisForm->handleRequest($request);
        if (
            $canReview
            && $user instanceof User
            && $avisForm->isSubmitted()
            && $avisForm->isValid()
        ) {
            if (!$existingAvis instanceof Avis) {
                $avis->setUser($user);
                $avis->setProduit($produit);
                $avis->setCreatedAt(new \DateTime());
                $entityManager->persist($avis);
            }
            $entityManager->flush();

            $this->addFlash('success', $existingAvis instanceof Avis ? 'Votre avis a ete modifie.' : 'Merci, votre avis a ete enregistre.');

            return $this->redirectToRoute('app_marketplace_produit_show', ['id' => $produit->getId()]);
        }

        $avisStats = $avisRepository->getStatsForProduit($produit);
        $avisList = $avisRepository->findLatestForProduit($produit, 6);
        $satisfaction = $this->getSatisfactionLabel((float) ($avisStats['avg'] ?? 0));
        $orderStats = $this->getOrderStatsForProduit($produit, $entityManager);

        $voiceSummary = $this->buildVoiceSummary($produit, $avisStats, $satisfaction, $orderStats);

        return $this->render('marketplace/show.html.twig', [
            'produit' => $produit,
            'in_cart' => $inCart,
            'avis_form' => $avisForm,
            'avis_stats' => $avisStats,
            'avis_list' => $avisList,
            'satisfaction_label' => $satisfaction,
            'can_review' => $canReview,
            'review_reason' => $reviewReason,
            'is_edit_review' => $existingAvis instanceof Avis,
            'voice_summary' => $voiceSummary,
            'ordered_qty' => $orderStats['qty'],
            'ordered_count' => $orderStats['orders'],
        ]);
    }

    #[Route('/marketplace/{id}/avis/delete', name: 'app_marketplace_produit_avis_delete', methods: ['POST'])]
    public function deleteMarketplaceAvis(
        Request $request,
        Produit $produit,
        AvisRepository $avisRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User) {
            $this->addFlash('error', 'Veuillez vous connecter.');

            return $this->redirectToRoute('app_login');
        }

        if (!$this->isCsrfTokenValid('delete_avis_'.$produit->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Action non autorisee.');

            return $this->redirectToRoute('app_marketplace_produit_show', ['id' => $produit->getId()]);
        }

        $avis = $avisRepository->findOneBy([
            'user' => $user,
            'produit' => $produit,
        ]);

        if ($avis instanceof Avis) {
            $entityManager->remove($avis);
            $entityManager->flush();
            $this->addFlash('success', 'Votre avis a ete supprime.');
        } else {
            $this->addFlash('error', 'Aucun avis a supprimer.');
        }

        return $this->redirectToRoute('app_marketplace_produit_show', ['id' => $produit->getId()]);
    }

    #[Route('/{id}/edit', name: 'app_produit_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Produit $produit, EntityManagerInterface $entityManager, ValidatorInterface $validator): Response
    {
        $form = $this->createForm(ProduitTypeExtended::class, $produit);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            // Validation des données d'entité
            $errors = $validator->validate($produit);

            // Contrôle cohérence type / catégorie côté contrôleur
            $coherenceErrors = $this->validateTypeAndCategory($produit);

            // Validation du fichier image
            $imageFile = $form->get('image')->getData();
            $imageErrors = $this->validateImageFile($imageFile);

            if (count($errors) === 0 && count($imageErrors) === 0 && count($coherenceErrors) === 0) {
                if ($imageFile) {
                    // Supprimer l'ancienne image
                    if ($produit->getImage()) {
                        $this->deleteImageFile($produit->getImage());
                    }
                    $produit->setImage($this->saveImageFile($imageFile));
                }

                $entityManager->flush();

                $this->addFlash('success', 'Produit modifié avec succès !');
                return $this->redirectToRoute('app_produit_index', [], Response::HTTP_SEE_OTHER);
            } else {
                // Afficher les erreurs de validation
                foreach ($errors as $error) {
                    $this->addFlash('error', $error->getPropertyPath() . ' : ' . $error->getMessage());
                }
                foreach ($imageErrors as $error) {
                    $this->addFlash('error', $error);
                }
                foreach ($coherenceErrors as $err) {
                    $this->addFlash('error', $err);
                }
            }
        }

        return $this->render('produit/edit.html.twig', [
            'produit' => $produit,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_produit_delete', methods: ['POST'])]
    public function delete(Request $request, Produit $produit, EntityManagerInterface $entityManager, \App\Repository\PanierRepository $panierRepository): Response
    {
        if ($this->isCsrfTokenValid('delete'.$produit->getId(), $request->getPayload()->getString('_token'))) {
            // Supprimer l'image
            if ($produit->getImage()) {
                $this->deleteImageFile($produit->getImage());
            }

            $paniers = $panierRepository->findBy(['produit' => $produit]);
            foreach ($paniers as $panier) {
                $entityManager->remove($panier);
            }

            $entityManager->remove($produit);
            $entityManager->flush();
            $this->addFlash('success', 'Produit supprimé avec succès !');
        }

        return $this->redirectToRoute('app_produit_index', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * Valide la cohérence type / catégorie
     *
     * @return array Erreurs (vide si valide)
     */
    private function validateTypeAndCategory(Produit $produit): array
    {
        $errors = [];

        // Allowed types (form constants)
        $allowedTypes = [
            ProduitTypeExtended::TYPE_PHYSIQUE,
            ProduitTypeExtended::TYPE_NUMERIQUE,
        ];

        $type = $produit->getType();
        $categorie = $produit->getCategorie();

        if (!in_array($type, $allowedTypes, true)) {
            $errors[] = 'Type invalide.';
            return $errors;
        }

        $categoriesPhysical = ['Maquettes', 'Manettes', 'Fournitures scolaires'];
        $categoriesNumerical = ['Silver', 'Gold'];

        if ($type === ProduitTypeExtended::TYPE_PHYSIQUE) {
            if (!in_array($categorie, $categoriesPhysical, true)) {
                $errors[] = 'La catégorie sélectionnée n\'est pas valide pour un produit physique.';
            }
        } elseif ($type === ProduitTypeExtended::TYPE_NUMERIQUE) {
            if (!in_array($categorie, $categoriesNumerical, true)) {
                $errors[] = 'La catégorie sélectionnée n\'est pas valide pour un produit numérique.';
            }
        }

        return $errors;
    }

    /**
     * Valide les fichiers image
     *
     * @return array Erreurs (vide si valide)
     */
    private function validateImageFile($imageFile): array
    {
        $errors = [];

        if ($imageFile === null) {
            return $errors;
        }

        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $fileExtension = strtolower($imageFile->getClientOriginalExtension());
        $maxSize = 5 * 1024 * 1024; // 5MB

        if (!in_array($fileExtension, $allowedExtensions)) {
            $errors[] = 'Format d\'image non autorisé. Acceptés : JPEG, PNG, GIF, WebP';
        }

        if ($imageFile->getSize() > $maxSize) {
            $errors[] = 'Le fichier est trop volumineux (max 5 MB)';
        }

        return $errors;
    }

    /**
     * Sauvegarde le fichier image
     */
    private function saveImageFile($imageFile): string
    {
        $originalFilename = pathinfo($imageFile->getClientOriginalName(), PATHINFO_FILENAME);
        $safeFilename = $this->slugger->slug($originalFilename);
        $fileExtension = strtolower($imageFile->getClientOriginalExtension());
        $newFilename = $safeFilename . '-' . uniqid() . '.' . $fileExtension;
        $imageFile->move($this->getParameter('kernel.project_dir') . '/public/uploads', $newFilename);

        return $newFilename;
    }

    /**
     * Supprime un fichier image
     */
    private function deleteImageFile(string $filename): void
    {
        $imagePath = $this->getParameter('kernel.project_dir') . '/public/uploads/' . $filename;
        if (file_exists($imagePath)) {
            unlink($imagePath);
        }
    }

    private function hasUserOrderedProduct(User $user, Produit $produit, EntityManagerInterface $entityManager): bool
    {
        $count = (int) $entityManager->createQueryBuilder()
            ->select('COUNT(lc.id)')
            ->from(LigneCommande::class, 'lc')
            ->join('lc.commande', 'c')
            ->where('c.user = :user')
            ->andWhere('lc.produit = :produit')
            ->setParameter('user', $user)
            ->setParameter('produit', $produit)
            ->getQuery()
            ->getSingleScalarResult();

        return $count > 0;
    }

    /**
     * @return array{qty: int, orders: int}
     */
    private function getOrderStatsForProduit(Produit $produit, EntityManagerInterface $entityManager): array
    {
        $row = $entityManager->createQueryBuilder()
            ->select('COALESCE(SUM(lc.quantite), 0) AS qty, COUNT(DISTINCT c.id) AS orders_count')
            ->from(LigneCommande::class, 'lc')
            ->join('lc.commande', 'c')
            ->where('lc.produit = :produit')
            ->setParameter('produit', $produit)
            ->getQuery()
            ->getSingleResult();

        return [
            'qty' => (int) ($row['qty'] ?? 0),
            'orders' => (int) ($row['orders_count'] ?? 0),
        ];
    }

    private function getSatisfactionLabel(float $avg): string
    {
        if ($avg >= 4.0) {
            return 'Satisfaisant';
        }
        if ($avg >= 2.5) {
            return 'Moyen';
        }

        return 'Insatisfaisant';
    }

    /**
     * @param array{count: int, avg: float} $avisStats
     * @param array{qty: int, orders: int} $orderStats
     */
    private function buildVoiceSummary(Produit $produit, array $avisStats, string $satisfaction, array $orderStats): string
    {
        $stock = (int) ($produit->getStock() ?? 0);

        return sprintf(
            'Produit %s. Categorie %s. Type %s. Prix %.2f dinars. Stock actuel %d. '
            .'Ce produit a ete commande %d fois, dans %d commandes. '
            .'Note moyenne %.2f sur 5, basee sur %d avis. Niveau de satisfaction: %s.',
            (string) ($produit->getNom() ?? 'produit'),
            (string) ($produit->getCategorie() ?? 'non definie'),
            (string) ($produit->getType() ?? 'non defini'),
            (float) ($produit->getPrix() ?? 0),
            $stock,
            (int) ($orderStats['qty'] ?? 0),
            (int) ($orderStats['orders'] ?? 0),
            (float) ($avisStats['avg'] ?? 0),
            (int) ($avisStats['count'] ?? 0),
            strtolower($satisfaction)
        );
    }
}
