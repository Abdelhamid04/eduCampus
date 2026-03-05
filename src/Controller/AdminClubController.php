<?php

namespace App\Controller;

use App\Entity\Club;
use App\Form\ClubType;
use App\Repository\ClubRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/clubs')]
final class AdminClubController extends AbstractController
{
    #[Route('', name: 'app_admin_club_index', methods: ['GET'])]
    public function index(Request $request, ClubRepository $clubRepository): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $q = trim((string) $request->query->get('q', ''));
        $clubs = $clubRepository->searchByName($q);

        return $this->render('club/index.html.twig', [
            'clubs' => $clubs,
            'q' => $q,
        ]);
    }

    #[Route('/new', name: 'app_admin_club_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $club = new Club();
        $form = $this->createForm(ClubType::class, $club);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($club);
            $entityManager->flush();

            $this->addFlash('success', 'Club cree avec succes.');

            return $this->redirectToRoute('app_admin_club_index');
        }

        return $this->render('club/new.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/edit', name: 'app_admin_club_edit', methods: ['GET', 'POST'])]
    public function edit(Club $club, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $form = $this->createForm(ClubType::class, $club);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->addFlash('success', 'Club modifie.');

            return $this->redirectToRoute('app_admin_club_index');
        }

        return $this->render('club/edit.html.twig', [
            'club' => $club,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/delete', name: 'app_admin_club_delete_confirm', methods: ['GET'])]
    public function deleteConfirm(Club $club): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->render('club/delete_confirm.html.twig', [
            'club' => $club,
        ]);
    }

    #[Route('/{id}', name: 'app_admin_club_delete', methods: ['POST'])]
    public function delete(Club $club, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if ($this->isCsrfTokenValid('delete_club' . $club->getId(), $request->request->get('_token'))) {
            $entityManager->remove($club);
            $entityManager->flush();
            $this->addFlash('success', 'Club supprime.');
        } else {
            $this->addFlash('error', 'Token CSRF invalide.');
        }

        return $this->redirectToRoute('app_admin_club_index');
    }
}

