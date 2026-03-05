<?php

namespace App\Controller;

use App\Entity\KanbanTask;
use App\Entity\Project;
use App\Repository\KanbanTaskRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/kanban')]
final class KanbanTaskController extends AbstractController
{
    #[Route('/project/{id}', name: 'app_kanban_board', methods: ['GET'])]
    public function board(Project $project, KanbanTaskRepository $repo): Response
    {
        $user = $this->getUser();
        $isTeacher = $this->isGranted('ROLE_TEACHER') || $this->isGranted('ROLE_ADMIN');

        if ($isTeacher) {
            $tasks = $repo->findBy(['project' => $project], ['position' => 'ASC']);
        } else {
            $tasks = $repo->findBy(['project' => $project, 'student' => $user], ['position' => 'ASC']);
        }

        $kanbanStudentEmails = [];
        foreach ($tasks as $task) {
            $email = 'Utilisateur supprime';
            try {
                $student = $task->getStudent();
                if ($student !== null && $student->getEmail()) {
                    $email = $student->getEmail();
                }
            } catch (\Throwable) {
                $email = 'Utilisateur supprime';
            }
            $kanbanStudentEmails[$task->getId()] = $email;
        }

        return $this->render('kanban/board.html.twig', [
            'project' => $project,
            'tasks' => $tasks,
            'kanban_student_emails' => $kanbanStudentEmails,
            'is_teacher' => $isTeacher,
        ]);
    }

    #[Route('/task/reorder', name: 'app_kanban_reorder', methods: ['POST'])]
    public function reorder(Request $request, EntityManagerInterface $em, KanbanTaskRepository $repo): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (!is_array($data) || !isset($data['_token']) || !$this->isCsrfTokenValid('kanban_reorder', $data['_token'])) {
            return new JsonResponse(['ok' => false, 'error' => 'Invalid CSRF or payload'], 400);
        }

        $tasks = $data['tasks'] ?? [];

        foreach ($tasks as $t) {
            if (!isset($t['id'])) {
                continue;
            }

            $task = $repo->find((int) $t['id']);
            if (!$task) {
                continue;
            }

            if (isset($t['status'])) {
                $task->setStatus($t['status']);
            }

            if (isset($t['position'])) {
                $task->setPosition((int) $t['position']);
            }
        }

        $em->flush();

        return new JsonResponse(['ok' => true]);
    }

    #[Route('/project/{id}/task/new', name: 'app_kanban_new', methods: ['POST'])]
    public function new(Request $request, Project $project, EntityManagerInterface $em, KanbanTaskRepository $repo): Response
    {
        $this->denyAccessUnlessGranted('ROLE_STUDENT');

        $title = trim((string) $request->request->get('title', ''));
        $referer = (string) $request->headers->get('referer', '');
        $fromProjectPage = str_contains($referer, '/project/' . $project->getId());

        if ($title === '') {
            $this->addFlash('danger', 'Le titre est requis.');
            if ($fromProjectPage) {
                return $this->redirectToRoute('app_project_show', ['id' => $project->getId()]);
            }
            return $this->redirectToRoute('app_kanban_board', ['id' => $project->getId()]);
        }

        if (mb_strlen($title) < 3 || mb_strlen($title) > 255) {
            $this->addFlash('danger', 'Le titre doit contenir entre 3 et 255 caracteres.');
            if ($fromProjectPage) {
                return $this->redirectToRoute('app_project_show', ['id' => $project->getId()]);
            }
            return $this->redirectToRoute('app_kanban_board', ['id' => $project->getId()]);
        }

        $task = new KanbanTask();
        $task->setTitle($title);
        $task->setDescription(null);
        $task->setProject($project);
        $task->setStudent($this->getUser());

        $count = count($repo->findBy(['project' => $project]));
        $task->setPosition($count + 1);

        $em->persist($task);
        $em->flush();

        $this->addFlash('success', 'Tache creee.');

        if ($fromProjectPage) {
            return $this->redirectToRoute('app_project_show', ['id' => $project->getId()]);
        }

        return $this->redirectToRoute('app_kanban_board', ['id' => $project->getId()]);
    }
}
