<?php

namespace App\Controller;

use App\Entity\Panier;
use App\Entity\Produit;
use App\Form\PanierType;
use App\Repository\PanierRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/panier')]
final class PanierController extends AbstractController
{
    #[Route('/admin', name: 'app_panier_index', methods: ['GET'])]
    public function index(Request $request, PanierRepository $panierRepository): Response
    {
        $page = (int) $request->query->get('page', 1);
        $limit = 10;
        $result = $panierRepository->findPaginatedWithProduit($page, $limit);

        return $this->render('panier/index.html.twig', [
            'paniers' => $result['items'],
            'total' => $result['total'],
            'pages' => $result['pages'],
            'current_page' => $result['current_page'],
        ]);
    }

    #[Route('/marketplace/panier', name: 'app_marketplace_panier', methods: ['GET'])]
    public function marketplacePanier(PanierRepository $panierRepository): Response
    {
        $user = $this->getUser();
        if (!$user) {
            $this->addFlash('error', 'Veuillez vous connecter pour voir votre panier.');
            return $this->redirectToRoute('app_login');
        }

        $items = $panierRepository->findByUserWithProduit($user);

        $total = 0.0;
        foreach ($items as $item) {
            $produit = $item->getProduit();
            if (!$produit) {
                continue;
            }
            $total += (float) ($produit->getPrix() ?? 0) * (int) ($item->getQuantite() ?? 0);
        }

        return $this->render('marketplace/panier.html.twig', [
            'paniers' => $items,
            'total' => $total,
        ]);
    }

    #[Route('/new', name: 'app_panier_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $panier = new Panier();
        $user = $this->getUser();
        if (!$user) {
            $this->addFlash('error', 'Veuillez vous connecter pour ajouter un produit au panier.');
            return $this->redirectToRoute('app_login');
        }
        $panier->setUser($user);
        $form = $this->createForm(PanierType::class, $panier);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($panier);
            $entityManager->flush();

            return $this->redirectToRoute('app_panier_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('panier/new.html.twig', [
            'panier' => $panier,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_panier_show', methods: ['GET'])]
    public function show(Panier $panier): Response
    {
        return $this->render('panier/show.html.twig', [
            'panier' => $panier,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_panier_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Panier $panier, EntityManagerInterface $entityManager): Response
    {
        $user = $this->getUser();
        if (!$user) {
            $this->addFlash('error', 'Veuillez vous connecter pour modifier le panier.');
            return $this->redirectToRoute('app_login');
        }
        if ($panier->getUser() === null) {
            $panier->setUser($user);
        }
        $form = $this->createForm(PanierType::class, $panier);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_panier_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('panier/edit.html.twig', [
            'panier' => $panier,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_panier_delete', methods: ['POST'])]
    public function delete(Request $request, Panier $panier, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$panier->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($panier);
            $entityManager->flush();
        }

        $referer = $request->headers->get('referer');
        if (is_string($referer) && $referer !== '') {
            return $this->redirect($referer, Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('app_marketplace_panier', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/toggle/{id}', name: 'app_panier_toggle', methods: ['POST'])]
    public function toggle(Request $request, Produit $produit, PanierRepository $panierRepository, EntityManagerInterface $entityManager): Response
    {
        $user = $this->getUser();
        if (!$user) {
            $this->addFlash('error', 'Veuillez vous connecter pour gÃ©rer votre panier.');
            return $this->redirectToRoute('app_login');
        }

        if (!$this->isCsrfTokenValid('toggle_panier'.$produit->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Action non autorisÃ©e.');
            $referer = $request->headers->get('referer');
            if (is_string($referer) && $referer !== '') {
                return $this->redirect($referer);
            }
            return $this->redirectToRoute('marketplace');
        }

        if (((int) ($produit->getStock() ?? 0)) <= 0) {
            $this->addFlash('error', 'Produit epuise.');
            $referer = $request->headers->get('referer');
            if (is_string($referer) && $referer !== '') {
                return $this->redirect($referer);
            }
            return $this->redirectToRoute('marketplace');
        }

        $existing = $panierRepository->findOneBy([
            'user' => $user,
            'produit' => $produit,
        ]);

        if ($existing) {
            $quantite = (int) $request->request->get('quantite', 1);
            if ($quantite < 1) {
                $quantite = 1;
            }
            $current = (int) ($existing->getQuantite() ?? 0);
            $existing->setQuantite($current + $quantite);
            $entityManager->flush();
            $this->addFlash('success', 'QuantitÃ© mise Ã  jour.');
        } else {
            $quantite = (int) $request->request->get('quantite', 1);
            if ($quantite < 1) {
                $quantite = 1;
            }
            $panier = new Panier();
            $panier->setUser($user);
            $panier->setProduit($produit);
            $panier->setQuantite($quantite);
            $entityManager->persist($panier);
            $entityManager->flush();
            $this->addFlash('success', 'Produit ajoutÃ© au panier.');
        }

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse($this->buildSummary($user, $panierRepository));
        }

        $referer = $request->headers->get('referer');
        if (is_string($referer) && $referer !== '') {
            return $this->redirect($referer);
        }

        return $this->redirectToRoute('marketplace');
    }

    #[Route('/{id}/quantity', name: 'app_panier_quantity', methods: ['POST'])]
    public function updateQuantity(Request $request, Panier $panier, EntityManagerInterface $entityManager): Response
    {
        $user = $this->getUser();
        if (!$user) {
            $this->addFlash('error', 'Veuillez vous connecter pour gÃ©rer votre panier.');
            return $this->redirectToRoute('app_login');
        }

        if ($panier->getUser()?->getId() !== $user->getId()) {
            return $this->redirectToRoute('app_marketplace_panier');
        }

        if (!$this->isCsrfTokenValid('qty_panier'.$panier->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Action non autorisÃ©e.');
            return $this->redirectToRoute('app_marketplace_panier');
        }

        $delta = $request->request->get('delta');
        $quantiteInput = $request->request->get('quantite');
        $current = (int) ($panier->getQuantite() ?? 0);
        if ($quantiteInput !== null && $quantiteInput !== '') {
            $newQty = (int) $quantiteInput;
        } elseif ($delta !== null && $delta !== '') {
            $newQty = $current + (int) $delta;
        } else {
            $newQty = $current;
        }

        if ($newQty < 1) {
            $newQty = 1;
        }

        $panier->setQuantite($newQty);
        $entityManager->flush();

        $referer = $request->headers->get('referer');
        if (is_string($referer) && $referer !== '') {
            return $this->redirect($referer);
        }

        return $this->redirectToRoute('app_marketplace_panier');
    }

    #[Route('/summary', name: 'app_panier_summary', methods: ['GET'])]
    public function summary(Request $request, PanierRepository $panierRepository): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse([
                'count' => 0,
                'items' => [],
            ]);
        }

        return new JsonResponse($this->buildSummary($user, $panierRepository));
    }

    private function buildSummary($user, PanierRepository $panierRepository): array
    {
        $items = $panierRepository->findByUserWithProduit($user);
        $count = 0;
        $total = 0.0;
        $list = [];

        foreach ($items as $item) {
            $produit = $item->getProduit();
            if (!$produit) {
                continue;
            }
            $quantite = $item->getQuantite() ?? 0;
            $count += $quantite;
            $prix = (float) ($produit->getPrix() ?? 0);
            $total += $prix * $quantite;
            $list[] = [
                'id' => $produit->getId(),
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
}

