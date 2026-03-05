<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Uid\Uuid;

#[Route('/project/meeting')]
final class ProjectMeetingController extends AbstractController
{
    #[Route('', name: 'app_project_meeting_index', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        if (!$this->isGranted('ROLE_TEACHER') && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }

        $title = trim((string) $request->request->get('title', ''));
        $room = trim((string) $request->request->get('room', ''));

        if ($request->isMethod('POST')) {
            if ($room === '') {
                if ($title === '') {
                    $title = 'meeting';
                }
                $slugger = new AsciiSlugger();
                $base = strtolower((string) $slugger->slug($title)->trim('-'));
                $room = trim($base !== '' ? $base : 'meeting') . '-' . substr(Uuid::v4()->toRfc4122(), 0, 8);
            }

            return $this->redirectToRoute('app_project_meeting_room', ['room' => $room]);
        }

        return $this->render('project/meeting.html.twig', [
            'room' => null,
            'meeting_url' => null,
            'jitsi_domain' => trim((string) ($_ENV['JITSI_DOMAIN'] ?? $_SERVER['JITSI_DOMAIN'] ?? 'meet.jit.si')),
        ]);
    }

    #[Route('/{room}', name: 'app_project_meeting_room', methods: ['GET'])]
    public function room(string $room): Response
    {
        if (
            !$this->isGranted('ROLE_STUDENT')
            && !$this->isGranted('ROLE_TEACHER')
            && !$this->isGranted('ROLE_ADMIN')
        ) {
            throw $this->createAccessDeniedException();
        }

        $room = trim($room);
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{2,120}$/', $room)) {
            throw $this->createNotFoundException('Salle invalide.');
        }

        $jitsiDomain = trim((string) ($_ENV['JITSI_DOMAIN'] ?? $_SERVER['JITSI_DOMAIN'] ?? 'meet.jit.si'));
        $meetingUrl = sprintf('https://%s/%s', $jitsiDomain, rawurlencode($room));

        return $this->render('project/meeting.html.twig', [
            'room' => $room,
            'meeting_url' => $meetingUrl,
            'jitsi_domain' => $jitsiDomain,
        ]);
    }
}
