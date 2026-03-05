<?php

namespace App\Controller;

use App\Entity\Event;
use App\Entity\EventParticipation;
use App\Form\EventParticipationType;
use App\Repository\ClubRepository;
use App\Repository\EventRepository;
use App\Repository\EventParticipationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class EventController extends AbstractController
{
    #[Route('/events', name: 'app_event_index')]
    public function index(
        Request $request,
        EventRepository $eventRepository,
        ClubRepository $clubRepository,
        EventParticipationRepository $participationRepository
    ): Response
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            return $this->redirectToRoute('app_admin_event_index');
        }

        $q = trim((string) $request->query->get('q', ''));
        $clubParam = $request->query->get('club');
        $clubId = is_numeric($clubParam) ? (int) $clubParam : null;

        $events = $eventRepository->searchFront($q, $clubId);
        $clubs = $clubRepository->findBy([], ['name' => 'ASC']);
        $joinedEventIds = [];
        $user = $this->getUser();
        if ($user) {
            $participations = $participationRepository->findBy(['user' => $user]);
            foreach ($participations as $participation) {
                $event = $participation->getEvent();
                if ($event) {
                    $joinedEventIds[] = $event->getId();
                }
            }
            $joinedEventIds = array_values(array_unique(array_filter($joinedEventIds)));
        }

        return $this->render('event/front_index.html.twig', [
            'events' => $events,
            'clubs' => $clubs,
            'q' => $q,
            'selectedClub' => $clubId,
            'joinedEventIds' => $joinedEventIds,
        ]);
    }

    #[Route('/events/{id}/join', name: 'app_event_join', methods: ['GET', 'POST'])]
    public function join(
        Event $event,
        Request $request,
        EntityManagerInterface $entityManager,
        EventParticipationRepository $participationRepository
    ): Response
    {
        $this->denyAccessUnlessGranted('ROLE_STUDENT');

        $participation = new EventParticipation();
        $participation->setEvent($event);

        $user = $this->getUser();
        if ($user) {
            $existing = $participationRepository->findOneBy([
                'event' => $event,
                'user' => $user,
            ]);
            if ($existing) {
                $this->addFlash('info', 'Vous etes deja participant a cet evenement.');
                return $this->redirectToRoute('app_event_index');
            }

            $participation->setUser($user);
            if (method_exists($user, 'getName') && $user->getName()) {
                $participation->setFirstName((string) $user->getName());
            }
            if (method_exists($user, 'getLastName') && $user->getLastName()) {
                $participation->setLastName((string) $user->getLastName());
            }
            if (method_exists($user, 'getPhoneNumber') && $user->getPhoneNumber()) {
                $participation->setPhoneNumber((string) $user->getPhoneNumber());
            }
        }

        $form = $this->createForm(EventParticipationType::class, $participation, [
            'attr' => ['novalidate' => 'novalidate'],
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($participation);
            $entityManager->flush();

            $this->addFlash('success', 'Inscription enregistree avec succes.');
            return $this->redirectToRoute('app_event_index');
        }

        return $this->render('event/join.html.twig', [
            'event' => $event,
            'form' => $form->createView(),
        ]);
    }
}
