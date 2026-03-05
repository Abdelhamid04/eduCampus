<?php

namespace App\Controller;

use App\Entity\Commande;
use App\Entity\LigneCommande;
use App\Entity\Livraison;
use App\Entity\Produit;
use App\Entity\User;
use App\Form\CommandeType;
use App\Repository\CommandeRepository;
use App\Repository\LivraisonRepository;
use App\Repository\PanierRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/commande')]
final class CommandeController extends AbstractController
{
    #[Route(name: 'app_commande_index', methods: ['GET'])]
    public function index(Request $request, CommandeRepository $commandeRepository, LivraisonRepository $livraisonRepository): Response
    {
        $totalFilterRaw = $request->query->get('total', '');
        $totalFilter = is_numeric($totalFilterRaw) ? (float) $totalFilterRaw : null;
        $produitFilter = (string) $request->query->get('produit', '');
        $sortDate = (string) $request->query->get('sort_date', 'desc');
        $page = (int) $request->query->get('page', 1);
        $limit = 10;
        $result = $commandeRepository->searchPaginated($totalFilter, $produitFilter, $sortDate, $page, $limit);

        $commandeIds = array_map(static fn(Commande $c): ?int => $c->getId(), $result['items']);
        $commandeIds = array_values(array_filter($commandeIds, static fn($id) => $id !== null));
        $livraisonsByCommande = $livraisonRepository->findIndexedByCommandeIds($commandeIds);

        return $this->render('commande/index.html.twig', [
            'commandes' => $result['items'],
            'total' => $result['total'],
            'pages' => $result['pages'],
            'current_page' => $result['current_page'],
            'total_filter' => $totalFilterRaw,
            'produit_filter' => $produitFilter,
            'sort_date' => $sortDate,
            'livraisons_by_commande' => $livraisonsByCommande,
        ]);
    }

    #[Route('/new', name: 'app_commande_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, PanierRepository $panierRepository): Response
    {
        $commande = new Commande();
        $user = $this->getUser();
        if (!$user) {
            $this->addFlash('error', 'Veuillez vous connecter pour passer commande.');
            return $this->redirectToRoute('app_login');
        }
        $commande->setUser($user);

        $fromPanier = $request->query->getBoolean('from_panier');

        if ($fromPanier) {
            $items = $panierRepository->findByUserWithProduit($user);
            $produits = [];
            foreach ($items as $item) {
                $produit = $item->getProduit();
                if (!$produit) {
                    continue;
                }
                $produits[] = [
                    'produit_id' => $produit->getId(),
                    'nom' => $produit->getNom(),
                    'prix' => $produit->getPrix(),
                    'image' => $produit->getImage(),
                    'quantite' => $item->getQuantite(),
                ];
            }
            if (!empty($produits)) {
                $commande->setProduits($produits);
            }
        }

        if ($commande->getDateCommande() === null) {
            $commande->setDateCommande(new \DateTime());
        }

        $form = $this->createForm(CommandeType::class, $commande, [
            'validation_groups' => ['Default', 'create'],
        ]);
        if (!$request->isMethod('POST') && method_exists($user, 'getPhoneNumber')) {
            $form->get('phone_number')->setData((string) ($user->getPhoneNumber() ?? ''));
        }
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $paymentMode = (string) $form->get('payment_mode')->getData();
            $deliveryData = [
                'phone_number' => trim((string) $form->get('phone_number')->getData()),
                'adresse_livraison' => trim((string) $form->get('adresse_livraison')->getData()),
                'ville' => trim((string) $form->get('ville')->getData()),
            ];

            if ($fromPanier) {
                $items = $panierRepository->findByUserWithProduit($user);
                $pendingItems = $this->buildPendingItemsFromPanier($items);
                if (empty($pendingItems)) {
                    $this->addFlash('error', 'Votre panier est vide.');
                    return $this->redirectToRoute('app_marketplace_panier');
                }

                if ($paymentMode === 'online') {
                    $payload = [
                        'user_id' => $user->getId(),
                        'produits' => $pendingItems,
                        'delivery_data' => $deliveryData,
                        'created_at' => (new \DateTimeImmutable())->format(DATE_ATOM),
                    ];
                    $request->getSession()->set('checkout.pending_order', $payload);

                    return $this->redirectToRoute('app_commande_payment_pending', [], Response::HTTP_SEE_OTHER);
                }

                try {
                    $commande = $this->createCommandeFromItems($user, $pendingItems, $entityManager, $deliveryData);
                    $entityManager->persist($commande);
                    $entityManager->flush();
                } catch (\RuntimeException $e) {
                    $this->addFlash('error', $e->getMessage());
                    return $this->redirectToRoute('app_marketplace_panier');
                }
            } else {
                if ($paymentMode === 'online') {
                    $this->addFlash('error', 'Le paiement en ligne est disponible uniquement depuis le panier.');
                    return $this->redirectToRoute('app_marketplace_panier');
                }

                $entityManager->persist($commande);
                $this->createOrUpdateLivraisonForCommande($commande, $entityManager, $deliveryData);
                $entityManager->flush();
            }

            return $this->redirectToRoute('app_commande_confirm', [
                'id' => $commande->getId(),
                'mode' => 'cash',
                'clear_cart' => 1,
            ], Response::HTTP_SEE_OTHER);
        }

        $userName = null;
        $userPhone = null;
        if (method_exists($user, 'getNom')) {
            $userName = $user->getNom();
        } elseif (method_exists($user, 'getName')) {
            $userName = $user->getName();
        }
        if (method_exists($user, 'getPhoneNumber')) {
            $userPhone = $user->getPhoneNumber();
        }

        return $this->render('commande/new.html.twig', [
            'commande' => $commande,
            'form' => $form,
            'user_email' => $user?->getUserIdentifier(),
            'user_name' => $userName,
            'user_phone' => $userPhone,
            'computed_total' => $commande->getTotal(),
            'stripe_publishable_key' => $_ENV['STRIPE_PUBLISHABLE_KEY'] ?? '',
        ]);
    }

    #[Route('/{id<\\d+>}', name: 'app_commande_show', methods: ['GET'])]
    public function show(Commande $commande, LivraisonRepository $livraisonRepository): Response
    {
        $livraison = $livraisonRepository->findOneBy(['commande' => $commande]);

        return $this->render('commande/show.html.twig', [
            'commande' => $commande,
            'livraison' => $livraison,
        ]);
    }

    #[Route('/{id<\\d+>}/edit', name: 'app_commande_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Commande $commande, EntityManagerInterface $entityManager): Response
    {
        $user = $this->getUser();
        if (!$user) {
            $this->addFlash('error', 'Veuillez vous connecter pour modifier une commande.');
            return $this->redirectToRoute('app_login');
        }
        if ($commande->getUser() === null) {
            $commande->setUser($user);
        }
        $form = $this->createForm(CommandeType::class, $commande, [
            'validation_groups' => ['Default', 'edit'],
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_commande_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('commande/edit.html.twig', [
            'commande' => $commande,
            'form' => $form,
        ]);
    }

    #[Route('/{id<\\d+>}', name: 'app_commande_delete', methods: ['POST'])]
    public function delete(Request $request, Commande $commande, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$commande->getId(), $request->getPayload()->getString('_token'))) {
            $this->restoreStockForCommande($commande);
            $this->markLivraisonCancelled($commande, $entityManager);
            $entityManager->remove($commande);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_commande_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id<\\d+>}/cancel', name: 'app_commande_cancel', methods: ['POST'])]
    public function cancel(Request $request, Commande $commande, EntityManagerInterface $entityManager): Response
    {
        $user = $this->getUser();
        if (!$user) {
            $this->addFlash('error', 'Veuillez vous connecter.');
            return $this->redirectToRoute('app_login');
        }

        if ($commande->getUser()?->getId() !== $user->getId()) {
            return $this->redirectToRoute('marketplace');
        }

        if (!$this->isCsrfTokenValid('cancel'.$commande->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'Action non autorisée.');
            return $this->redirectToRoute('marketplace');
        }

        $dateCommande = $commande->getDateCommande();
        if (!$dateCommande) {
            $this->addFlash('error', 'Date de commande invalide.');
            return $this->redirectToRoute('marketplace');
        }

        $now = new \DateTimeImmutable();
        $diffMinutes = ($now->getTimestamp() - $dateCommande->getTimestamp()) / 60;
        if ($diffMinutes > 30) {
            $this->addFlash('error', 'La commande ne peut plus etre annulee (delai de 30 minutes depasse).');
            return $this->redirectToRoute('marketplace');
        }

        $this->restoreStockForCommande($commande);
        $this->markLivraisonCancelled($commande, $entityManager);
        $entityManager->remove($commande);
        $entityManager->flush();
        $this->addFlash('success', 'Commande annulée.');

        return $this->redirectToRoute('marketplace');
    }

    #[Route('/{id<\\d+>}/confirmation', name: 'app_commande_confirm', methods: ['GET'])]
    public function confirm(
        Commande $commande,
        Request $request,
        PanierRepository $panierRepository,
        EntityManagerInterface $entityManager
    ): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User || $commande->getUser()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        if ($request->query->getBoolean('clear_cart')) {
            $this->clearUserCart($user, $panierRepository, $entityManager);
        }

        $mode = (string) $request->query->get('mode', 'cash');

        return $this->render('commande/confirm.html.twig', [
            'commande' => $commande,
            'payment_mode' => $mode,
        ]);
    }

    #[Route('/{id<\\d+>}/payment', name: 'app_commande_payment', methods: ['GET'])]
    public function payment(Commande $commande): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User || $commande->getUser()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        $amountTnd = (float) ($commande->getTotal() ?? 0);
        $tndToUsdRate = $this->getTndToUsdRate();
        $amountUsd = $this->convertTndToUsd($amountTnd);

        return $this->render('commande/payment.html.twig', [
            'commande' => $commande,
            'amount_tnd' => $amountTnd,
            'amount_usd' => $amountUsd,
            'tnd_to_usd_rate' => $tndToUsdRate,
            'checkout_path' => $this->generateUrl('app_commande_checkout', ['id' => $commande->getId()]),
        ]);
    }

    #[Route('/payment', name: 'app_commande_payment_pending', methods: ['GET'])]
    public function paymentPending(Request $request): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            $this->addFlash('error', 'Veuillez vous connecter.');
            return $this->redirectToRoute('app_login');
        }

        $payload = $request->getSession()->get('checkout.pending_order');
        if (!is_array($payload) || (int) ($payload['user_id'] ?? 0) !== (int) $user->getId()) {
            $this->addFlash('error', 'Aucun paiement en attente.');
            return $this->redirectToRoute('app_marketplace_panier');
        }

        $produits = is_array($payload['produits'] ?? null) ? $payload['produits'] : [];
        $amountTnd = $this->calculateTotalFromProduits($produits);
        if ($amountTnd <= 0) {
            $this->addFlash('error', 'Montant invalide.');
            return $this->redirectToRoute('app_marketplace_panier');
        }

        $tndToUsdRate = $this->getTndToUsdRate();
        $amountUsd = $this->convertTndToUsd($amountTnd);

        return $this->render('commande/payment.html.twig', [
            'commande' => null,
            'amount_tnd' => $amountTnd,
            'amount_usd' => $amountUsd,
            'tnd_to_usd_rate' => $tndToUsdRate,
            'checkout_path' => $this->generateUrl('app_commande_checkout_pending'),
        ]);
    }

    #[Route('/{id<\\d+>}/checkout', name: 'app_commande_checkout', methods: ['POST'])]
    public function checkout(Commande $commande, Request $request): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        if ($commande->getUser()?->getId() !== $user->getId()) {
            return $this->redirectToRoute('app_commande_index');
        }

        if ($request->query->getBoolean('debug')) {
            $this->addFlash('success', 'POST checkout reçu.');
            return $this->redirectToRoute('app_commande_payment', ['id' => $commande->getId()]);
        }

        $secretKey = $_ENV['STRIPE_SECRET_KEY'] ?? null;
        if (!$secretKey) {
            $this->addFlash('error', 'Clé Stripe manquante.');
            return $this->redirectToRoute('app_commande_payment', ['id' => $commande->getId()]);
        }

        $amountTnd = (float) ($commande->getTotal() ?? 0);
        if ($amountTnd <= 0) {
            $this->addFlash('error', 'Montant invalide.');
            return $this->redirectToRoute('app_commande_payment', ['id' => $commande->getId()]);
        }
        $amountUsd = $this->convertTndToUsd($amountTnd);

        try {
            \Stripe\Stripe::setApiKey($secretKey);

            $baseUrl = rtrim($request->getSchemeAndHttpHost(), '/');
            $successPath = $this->generateUrl('app_commande_payment_success', ['id' => $commande->getId()]);
            $cancelPath = $this->generateUrl('app_commande_payment', ['id' => $commande->getId()]);

            $session = \Stripe\Checkout\Session::create([
                'mode' => 'payment',
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => 'usd',
                        'unit_amount' => (int) round($amountUsd * 100),
                        'product_data' => [
                            'name' => 'Commande #'.$commande->getId(),
                        ],
                    ],
                ]],
                'success_url' => $baseUrl.$successPath,
                'cancel_url' => $baseUrl.$cancelPath,
            ]);

            return $this->redirect($session->url, Response::HTTP_SEE_OTHER);
        } catch (\Throwable $e) {
            $this->addFlash('error', 'Erreur Stripe: '.$e->getMessage());
            return $this->redirectToRoute('app_commande_payment', ['id' => $commande->getId()]);
        }
    }

    #[Route('/checkout/pending', name: 'app_commande_checkout_pending', methods: ['POST'])]
    public function checkoutPending(Request $request): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $payload = $request->getSession()->get('checkout.pending_order');
        if (!is_array($payload) || (int) ($payload['user_id'] ?? 0) !== (int) $user->getId()) {
            $this->addFlash('error', 'Aucun paiement en attente.');
            return $this->redirectToRoute('app_marketplace_panier');
        }

        $secretKey = $_ENV['STRIPE_SECRET_KEY'] ?? null;
        if (!$secretKey) {
            $this->addFlash('error', 'Cle Stripe manquante.');
            return $this->redirectToRoute('app_commande_payment_pending');
        }

        $produits = is_array($payload['produits'] ?? null) ? $payload['produits'] : [];
        $amountTnd = $this->calculateTotalFromProduits($produits);
        if ($amountTnd <= 0) {
            $this->addFlash('error', 'Montant invalide.');
            return $this->redirectToRoute('app_commande_payment_pending');
        }
        $amountUsd = $this->convertTndToUsd($amountTnd);

        try {
            \Stripe\Stripe::setApiKey($secretKey);

            $baseUrl = rtrim($request->getSchemeAndHttpHost(), '/');
            $successPath = $this->generateUrl('app_commande_payment_success_pending');
            $cancelPath = $this->generateUrl('app_commande_payment_pending');

            $session = \Stripe\Checkout\Session::create([
                'mode' => 'payment',
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => 'usd',
                        'unit_amount' => (int) round($amountUsd * 100),
                        'product_data' => [
                            'name' => 'Commande marketplace',
                        ],
                    ],
                ]],
                'success_url' => $baseUrl.$successPath,
                'cancel_url' => $baseUrl.$cancelPath,
            ]);

            return $this->redirect($session->url, Response::HTTP_SEE_OTHER);
        } catch (\Throwable $e) {
            $this->addFlash('error', 'Erreur Stripe: '.$e->getMessage());
            return $this->redirectToRoute('app_commande_payment_pending');
        }
    }

    #[Route('/payment-intent', name: 'app_commande_payment_intent', methods: ['POST'])]
    public function createPaymentIntent(Request $request, PanierRepository $panierRepository, CommandeRepository $commandeRepository): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['error' => 'unauthorized'], 401);
        }

        $secretKey = $_ENV['STRIPE_SECRET_KEY'] ?? null;
        if (!$secretKey) {
            return new JsonResponse(['error' => 'missing_stripe_key'], 500);
        }

        try {
            \Stripe\Stripe::setApiKey($secretKey);

            $data = json_decode($request->getContent() ?: '[]', true);
            if (!is_array($data)) {
                $data = [];
            }

            $commandeId = (int) ($data['commande_id'] ?? 0);
            $amount = 0.0;

            if ($commandeId > 0) {
                $commande = $commandeRepository->findOneBy(['id' => $commandeId, 'user' => $user]);
                if (!$commande) {
                    return new JsonResponse(['error' => 'commande_not_found'], 404);
                }

                $amount = (float) ($commande->getTotal() ?? 0);
            } else {
                $items = $panierRepository->findByUserWithProduit($user);
                foreach ($items as $item) {
                    $produit = $item->getProduit();
                    if (!$produit) {
                        continue;
                    }
                    $prix = (float) ($produit->getPrix() ?? 0);
                    $quantite = (int) ($item->getQuantite() ?? 0);
                    $amount += $prix * $quantite;
                }
            }

            if ($amount <= 0) {
                return new JsonResponse(['error' => 'empty_cart'], 400);
            }
            $amountUsd = $this->convertTndToUsd($amount);

            $paymentIntent = \Stripe\PaymentIntent::create([
                'amount' => (int) round($amountUsd * 100),
                'currency' => 'usd',
                'automatic_payment_methods' => ['enabled' => true],
            ]);

            return new JsonResponse([
                'clientSecret' => $paymentIntent->client_secret,
            ]);
        } catch (\Throwable $e) {
            return new JsonResponse([
                'error' => 'stripe_error',
                'detail' => $e->getMessage(),
            ], 500);
        }
    }

    #[Route('/payment/success/{id<\\d+>}', name: 'app_commande_payment_success', methods: ['GET'])]
    public function paymentSuccess(Commande $commande, EntityManagerInterface $entityManager): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            $this->addFlash('error', 'Veuillez vous connecter.');
            return $this->redirectToRoute('app_login');
        }

        if ($commande->getUser()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        // Legacy flow safety: if an order already exists, ensure delivery exists too.
        $this->createOrUpdateLivraisonForCommande($commande, $entityManager, []);
        $entityManager->flush();

        return $this->redirectToRoute('app_commande_confirm', [
            'id' => $commande->getId(),
            'mode' => 'online',
            'clear_cart' => 1,
        ], Response::HTTP_SEE_OTHER);
    }

    #[Route('/payment/success', name: 'app_commande_payment_success_pending', methods: ['GET'])]
    public function paymentSuccessPending(
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User) {
            $this->addFlash('error', 'Veuillez vous connecter.');
            return $this->redirectToRoute('app_login');
        }

        $payload = $request->getSession()->get('checkout.pending_order');
        if (!is_array($payload) || (int) ($payload['user_id'] ?? 0) !== (int) $user->getId()) {
            $this->addFlash('error', 'Aucune commande en attente.');
            return $this->redirectToRoute('marketplace');
        }

        $pendingItems = is_array($payload['produits'] ?? null) ? $payload['produits'] : [];
        $deliveryData = is_array($payload['delivery_data'] ?? null) ? $payload['delivery_data'] : [];
        if ($this->calculateTotalFromProduits($pendingItems) <= 0) {
            $this->addFlash('error', 'Commande invalide.');
            return $this->redirectToRoute('marketplace');
        }

        try {
            $commande = $this->createCommandeFromItems($user, $pendingItems, $entityManager, $deliveryData);
            $entityManager->persist($commande);
            $entityManager->flush();
        } catch (\RuntimeException $e) {
            $this->addFlash('error', $e->getMessage());
            return $this->redirectToRoute('app_marketplace_panier');
        }

        $request->getSession()->remove('checkout.pending_order');

        return $this->redirectToRoute('app_commande_confirm', [
            'id' => $commande->getId(),
            'mode' => 'online',
            'clear_cart' => 1,
        ], Response::HTTP_SEE_OTHER);
    }

    private function clearUserCart(User $user, PanierRepository $panierRepository, EntityManagerInterface $entityManager): void
    {
        $items = $panierRepository->findByUserWithProduit($user);
        foreach ($items as $item) {
            $entityManager->remove($item);
        }
        $entityManager->flush();
    }

    private function getTndToUsdRate(): float
    {
        $rate = (float) ($_ENV['TND_TO_USD_RATE'] ?? 0.32);

        return $rate > 0 ? $rate : 0.32;
    }

    private function convertTndToUsd(float $amountTnd): float
    {
        return round($amountTnd * $this->getTndToUsdRate(), 2);
    }

    private function calculateTotalFromProduits(array $produits): float
    {
        $total = 0.0;
        foreach ($produits as $item) {
            if (!is_array($item)) {
                continue;
            }
            $prix = (float) ($item['prix'] ?? $item['price'] ?? 0);
            $quantite = (int) ($item['quantite'] ?? $item['qty'] ?? 1);
            $total += $prix * max(1, $quantite);
        }

        return $total;
    }

    private function buildPendingItemsFromPanier(array $items): array
    {
        $pendingItems = [];
        foreach ($items as $item) {
            $produit = $item->getProduit();
            if (!$produit instanceof Produit) {
                continue;
            }

            $pendingItems[] = [
                'produit_id' => $produit->getId(),
                'nom' => $produit->getNom(),
                'prix' => (float) ($produit->getPrix() ?? 0),
                'image' => $produit->getImage(),
                'quantite' => max(1, (int) ($item->getQuantite() ?? 1)),
            ];
        }

        return $pendingItems;
    }

    private function createCommandeFromItems(
        User $user,
        array $items,
        EntityManagerInterface $entityManager,
        array $deliveryData = []
    ): Commande
    {
        $commande = new Commande();
        $commande->setUser($user);
        $commande->setDateCommande(new \DateTime());

        $produitRepository = $entityManager->getRepository(Produit::class);

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $produitId = (int) ($item['produit_id'] ?? 0);
            $quantite = max(1, (int) ($item['quantite'] ?? $item['qty'] ?? 1));
            if ($produitId <= 0) {
                continue;
            }

            $produit = $produitRepository->find($produitId);
            if (!$produit instanceof Produit) {
                throw new \RuntimeException('Un produit du panier n existe plus.');
            }

            $stock = (int) ($produit->getStock() ?? 0);
            if ($stock < $quantite) {
                throw new \RuntimeException(sprintf('Stock insuffisant pour "%s".', $produit->getNom()));
            }

            $produit->setStock($stock - $quantite);

            $ligne = (new LigneCommande())
                ->setProduit($produit)
                ->setNomProduit((string) ($produit->getNom() ?? 'Produit'))
                ->setPrixUnitaire((float) ($produit->getPrix() ?? 0))
                ->setImageProduit($produit->getImage())
                ->setQuantite($quantite);

            $commande->addLigneCommande($ligne);
        }

        if ($commande->getLignesCommande()->count() === 0) {
            throw new \RuntimeException('Votre panier est vide.');
        }

        $commande->recalculateTotal();
        $this->createOrUpdateLivraisonForCommande($commande, $entityManager, $deliveryData);

        return $commande;
    }

    private function restoreStockForCommande(Commande $commande): void
    {
        foreach ($commande->getLignesCommande() as $ligne) {
            $produit = $ligne->getProduit();
            if (!$produit instanceof Produit) {
                continue;
            }

            $stock = (int) ($produit->getStock() ?? 0);
            $quantite = max(1, (int) ($ligne->getQuantite() ?? 1));
            $produit->setStock($stock + $quantite);
        }
    }

    private function createOrUpdateLivraisonForCommande(
        Commande $commande,
        EntityManagerInterface $entityManager,
        array $deliveryData = []
    ): void
    {
        $repo = $entityManager->getRepository(Livraison::class);
        $livraison = $repo->findOneBy(['commande' => $commande]);
        if (!$livraison instanceof Livraison) {
            $livraison = new Livraison();
            $livraison->setCommande($commande);
            $livraison->setCreatedAt(new \DateTime());
            $entityManager->persist($livraison);
        }

        $adresse = trim((string) ($deliveryData['adresse_livraison'] ?? ''));
        $ville = trim((string) ($deliveryData['ville'] ?? ''));
        $phone = trim((string) ($deliveryData['phone_number'] ?? ''));

        $livraison->setAdresse($adresse !== '' ? $adresse : 'Adresse a confirmer');
        $livraison->setVille($ville !== '' ? $ville : 'Ville a confirmer');
        $livraison->setPhoneNumber($phone !== '' ? $phone : null);
        $livraison->setStatusLivraison(Livraison::STATUS_EN_PREPARATION);
        $livraison->setUpdatedAt(new \DateTime());
    }

    private function markLivraisonCancelled(Commande $commande, EntityManagerInterface $entityManager): void
    {
        $repo = $entityManager->getRepository(Livraison::class);
        $livraison = $repo->findOneBy(['commande' => $commande]);
        if (!$livraison instanceof Livraison) {
            return;
        }

        $livraison->setStatusLivraison(Livraison::STATUS_ANNULEE);
        $livraison->setAnnuleeAt(new \DateTime());
        $livraison->setUpdatedAt(new \DateTime());
    }
}
