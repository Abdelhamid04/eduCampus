<?php

namespace App\Controller;

use App\Entity\Event;
use App\Form\EventType;
use App\Repository\ClubRepository;
use App\Repository\EventRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/events')]
final class AdminEventController extends AbstractController
{
    #[Route('', name: 'app_admin_event_index', methods: ['GET'])]
    public function index(Request $request, EventRepository $eventRepository, ClubRepository $clubRepository): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $q = trim((string) $request->query->get('q', ''));
        $clubParam = $request->query->get('club');
        $clubId = is_numeric($clubParam) ? (int) $clubParam : null;
        $sort = strtoupper((string) $request->query->get('sort', 'DESC'));

        $events = $eventRepository->searchAdmin($q, $clubId, $sort);
        $clubs = $clubRepository->findBy([], ['name' => 'ASC']);

        return $this->render('event/index.html.twig', [
            'events' => $events,
            'clubs' => $clubs,
            'q' => $q,
            'selectedClub' => $clubId,
            'sort' => $sort === 'ASC' ? 'ASC' : 'DESC',
        ]);
    }

    #[Route('/new', name: 'app_admin_event_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, ClubRepository $clubRepository): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $event = new Event();
        $clubParam = $request->query->get('club');
        if (is_numeric($clubParam)) {
            $club = $clubRepository->find((int) $clubParam);
            if ($club) {
                $event->setClub($club);
            }
        }

        $form = $this->createForm(EventType::class, $event);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($event);
            $entityManager->flush();

            $this->addFlash('success', 'Evenement cree avec succes.');

            return $this->redirectToRoute('app_admin_event_index');
        }

        return $this->render('event/new.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/edit', name: 'app_admin_event_edit', methods: ['GET', 'POST'])]
    public function edit(Event $event, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $form = $this->createForm(EventType::class, $event);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->addFlash('success', 'Evenement modifie.');

            return $this->redirectToRoute('app_admin_event_index');
        }

        return $this->render('event/edit.html.twig', [
            'event' => $event,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/delete', name: 'app_admin_event_delete_confirm', methods: ['GET'])]
    public function deleteConfirm(Event $event): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        return $this->render('event/delete_confirm.html.twig', [
            'event' => $event,
        ]);
    }

    #[Route('/{id}', name: 'app_admin_event_delete', methods: ['POST'])]
    public function delete(Event $event, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if ($this->isCsrfTokenValid('delete_event' . $event->getId(), $request->request->get('_token'))) {
            $entityManager->remove($event);
            $entityManager->flush();
            $this->addFlash('success', 'Evenement supprime.');
        } else {
            $this->addFlash('error', 'Token CSRF invalide.');
        }

        return $this->redirectToRoute('app_admin_event_index');
    }
}

