<?php

namespace App\Controller;

use App\Entity\Project;
use App\Entity\ProjectNotificationState;
use App\Entity\User;
use App\Form\ProjectType;
use App\Repository\ProjectNotificationStateRepository;
use App\Repository\ProjectRepository;
use App\Repository\ProjectSubmissionRepository;
use App\Repository\KanbanTaskRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[Route('/project')]
final class ProjectController extends AbstractController
{
    #[Route(name: 'app_project_index', methods: ['GET'])]
    public function index(ProjectRepository $projectRepository): Response
    {
        return $this->render('project/index.html.twig', [
            'projects' => $projectRepository->findAll(),
        ]);
    }

    #[Route('/new', name: 'app_project_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isGranted('ROLE_TEACHER') && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }

        $project = new Project();
        $form = $this->createForm(ProjectType::class, $project);
        $form->handleRequest($request);
        if ($form->isSubmitted() && !$form->isValid()) {
            $this->addFlash('danger', 'Veuillez remplir tous les champs obligatoires.');
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $project->setCreatedBy($this->getUser());
            $entityManager->persist($project);
            $entityManager->flush();

            $this->addFlash('success', 'Annonce de projet créée.');

            return $this->redirectToRoute('app_project_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('project/new.html.twig', [
            'project' => $project,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/mailing', name: 'app_project_mailing', methods: ['GET', 'POST'])]
    public function mailing(
        Request $request,
        EntityManagerInterface $entityManager,
        ProjectRepository $projectRepository,
        ProjectSubmissionRepository $projectSubmissionRepository,
        MailerInterface $mailer
    ): Response {
        if (!$this->isGranted('ROLE_TEACHER') && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }

        $users = $entityManager->getRepository(User::class)->findAll();
        $students = array_values(array_filter($users, static function (User $u): bool {
            return in_array('ROLE_STUDENT', $u->getRoles(), true) && !empty($u->getEmail());
        }));

        $projects = $projectRepository->findAll();

        $formData = [
            'scope' => (string) $request->request->get('scope', 'all'),
            'project_id' => (string) $request->request->get('project_id', ''),
            'subject' => (string) $request->request->get('subject', ''),
            'message' => (string) $request->request->get('message', ''),
            'student_ids' => array_map('intval', (array) $request->request->all('student_ids')),
        ];

        if ($request->isMethod('POST')) {
            $scope = $formData['scope'];
            $subject = trim($formData['subject']);
            $message = trim($formData['message']);
            $projectId = (int) $formData['project_id'];

            if ($subject === '' || $message === '') {
                $this->addFlash('error', 'Sujet et message sont obligatoires.');
            } else {
                $recipients = [];
                $project = null;

                if ($scope === 'selected') {
                    $selectedIds = array_flip($formData['student_ids']);
                    $recipients = array_values(array_filter($students, static fn(User $u): bool => isset($selectedIds[$u->getId() ?? 0])));
                } elseif ($scope === 'project_submitters') {
                    $project = $projectRepository->find($projectId);
                    if ($project !== null) {
                        $subs = $projectSubmissionRepository->findBy(['project' => $project]);
                        $byId = [];
                        foreach ($subs as $submission) {
                            $student = $submission->getStudent();
                            if ($student && $student->getId() && $student->getEmail()) {
                                $byId[$student->getId()] = $student;
                            }
                        }
                        $recipients = array_values($byId);
                    }
                } else {
                    $recipients = $students;
                }

                if (empty($recipients)) {
                    $this->addFlash('error', 'Aucun etudiant cible pour cet envoi.');
                } else {
                    $fromAddress = (string) ($_ENV['MAIL_FROM_ADDRESS'] ?? $_SERVER['MAIL_FROM_ADDRESS'] ?? 'abdlahmid.ellab@gmail.com');
                    $sent = 0;
                    $failed = [];

                    foreach ($recipients as $student) {
                        $studentName = trim(((string) $student->getName()) . ' ' . ((string) $student->getLastName()));
                        if ($studentName === '') {
                            $studentName = 'Etudiant';
                        }

                        $projectTitle = $project?->getTitle() ?? '';
                        $projectDeadline = $project && $project->getDeadline() ? $project->getDeadline()->format('d/m/Y H:i') : '';

                        $personalizedSubject = strtr($subject, [
                            '{{name}}' => $studentName,
                            '{{email}}' => (string) $student->getEmail(),
                            '{{project_title}}' => $projectTitle,
                            '{{project_deadline}}' => $projectDeadline,
                        ]);

                        $personalizedMessage = strtr($message, [
                            '{{name}}' => $studentName,
                            '{{email}}' => (string) $student->getEmail(),
                            '{{project_title}}' => $projectTitle,
                            '{{project_deadline}}' => $projectDeadline,
                        ]);

                        $htmlBody = nl2br(htmlspecialchars($personalizedMessage));

                        try {
                            $email = (new Email())
                                ->from($fromAddress)
                                ->to((string) $student->getEmail())
                                ->subject($personalizedSubject)
                                ->html('<p>' . $htmlBody . '</p>');

                            $mailer->send($email);
                            $sent++;
                        } catch (\Throwable) {
                            $failed[] = (string) $student->getEmail();
                        }
                    }

                    if ($sent > 0) {
                        $this->addFlash('success', sprintf('Mail envoye a %d etudiant(s).', $sent));
                    }
                    if (!empty($failed)) {
                        $this->addFlash('error', 'Echec envoi pour: ' . implode(', ', $failed));
                    }
                }
            }
        }

        return $this->render('project/mailing.html.twig', [
            'students' => $students,
            'projects' => $projects,
            'form_data' => $formData,
        ]);
    }

    #[Route('/mailing/generate', name: 'app_project_mailing_generate', methods: ['POST'])]
    public function generateMailWithAi(
        Request $request,
        ProjectRepository $projectRepository,
        HttpClientInterface $httpClient
    ): JsonResponse {
        if (!$this->isGranted('ROLE_TEACHER') && !$this->isGranted('ROLE_ADMIN')) {
            return new JsonResponse(['ok' => false, 'error' => 'Acces refuse.'], Response::HTTP_FORBIDDEN);
        }

        $token = (string) $request->request->get('_token', '');
        if (!$this->isCsrfTokenValid('ai_generate_mail', $token)) {
            return new JsonResponse(['ok' => false, 'error' => 'Token CSRF invalide.'], Response::HTTP_BAD_REQUEST);
        }

        $subject = trim((string) $request->request->get('subject', ''));
        if ($subject === '') {
            return new JsonResponse(['ok' => false, 'error' => 'Sujet obligatoire.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $projectId = (int) $request->request->get('project_id', 0);
        $scope = trim((string) $request->request->get('scope', 'all'));
        $projectTitle = '';
        $projectDeadline = '';

        if ($projectId > 0) {
            $project = $projectRepository->find($projectId);
            if ($project !== null) {
                $projectTitle = (string) $project->getTitle();
                $projectDeadline = $project->getDeadline() ? $project->getDeadline()->format('d/m/Y H:i') : '';
            }
        }

        $apiKey = trim((string) ($_ENV['OPENAI_API_KEY'] ?? $_SERVER['OPENAI_API_KEY'] ?? ''));
        if ($apiKey === '') {
            return new JsonResponse(['ok' => false, 'error' => 'OPENAI_API_KEY manquante dans .env'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
        $model = trim((string) ($_ENV['OPENAI_MODEL'] ?? $_SERVER['OPENAI_MODEL'] ?? 'gpt-4o-mini'));

        $audience = match ($scope) {
            'selected' => 'Etudiants selectionnes',
            'project_submitters' => 'Soumissionnaires du projet',
            default => 'Tous les etudiants',
        };

        $userPrompt = "Genere un message email en francais base sur ce sujet.\n"
            . "Sujet: {$subject}\n"
            . "Cible: {$audience}\n"
            . "Projet: {$projectTitle}\n"
            . "Deadline projet: {$projectDeadline}\n\n"
            . "Contraintes:\n"
            . "- Ton professionnel, clair, pedagogique.\n"
            . "- 120 a 180 mots.\n"
            . "- Utilise si utile les variables: {{name}}, {{email}}, {{project_title}}, {{project_deadline}}.\n"
            . "- Retourne uniquement le texte du message, sans markdown.";

        try {
            $response = $httpClient->request('POST', 'https://api.openai.com/v1/chat/completions', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'model' => $model,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Tu es un assistant qui redige des mails academiques en francais.',
                        ],
                        [
                            'role' => 'user',
                            'content' => $userPrompt,
                        ],
                    ],
                    'temperature' => 0.7,
                    'max_tokens' => 320,
                ],
                'timeout' => 45,
            ]);

            $data = $response->toArray(false);
            $content = trim((string) ($data['choices'][0]['message']['content'] ?? ''));
            if ($content === '') {
                return new JsonResponse(['ok' => false, 'error' => 'Reponse IA vide.'], Response::HTTP_BAD_GATEWAY);
            }

            if (str_starts_with($content, '```')) {
                $content = preg_replace('/^```[a-zA-Z]*\s*/', '', $content) ?? $content;
                $content = preg_replace('/\s*```$/', '', $content) ?? $content;
                $content = trim($content);
            }

            return new JsonResponse(['ok' => true, 'message' => $content]);
        } catch (\Throwable) {
            return new JsonResponse(['ok' => false, 'error' => 'Erreur pendant la generation IA.'], Response::HTTP_BAD_GATEWAY);
        }
    }

    #[Route('/notifications/read', name: 'app_project_notifications_read', methods: ['GET'])]
    public function markProjectNotificationsRead(
        ProjectSubmissionRepository $projectSubmissionRepository,
        ProjectNotificationStateRepository $projectNotificationStateRepository,
        EntityManagerInterface $entityManager
    ): Response
    {
        $staff = $this->getCurrentProjectStaffUser();
        if ($staff === null) {
            throw $this->createAccessDeniedException();
        }

        $state = $projectNotificationStateRepository->findOneBy(['staff' => $staff]);
        if ($state === null) {
            $state = (new ProjectNotificationState())->setStaff($staff);
        }
        $state->setLastSeenSubmissionId($projectSubmissionRepository->getLatestSubmissionId());
        $entityManager->persist($state);
        $entityManager->flush();

        $this->addFlash('success', 'Notifications projets marquees comme lues.');
        return $this->redirectToRoute('app_project_index');
    }

    #[Route('/notifications/dropdown', name: 'app_project_notifications_dropdown', methods: ['GET'])]
    public function notificationsDropdown(
        ProjectSubmissionRepository $projectSubmissionRepository,
        ProjectNotificationStateRepository $projectNotificationStateRepository
    ): Response {
        $staff = $this->getCurrentProjectStaffUser();
        if ($staff === null) {
            return new Response('');
        }

        $state = $projectNotificationStateRepository->findOneBy(['staff' => $staff]);
        $lastSeenId = max(0, (int) ($state?->getLastSeenSubmissionId() ?? 0));
        $unreadCount = $projectSubmissionRepository->countAfterId($lastSeenId);
        $submissions = $projectSubmissionRepository->findAfterIdWithDetails($lastSeenId, 8);

        return $this->render('project/_navbar_notifications_dropdown.html.twig', [
            'unread_count' => $unreadCount,
            'submissions' => $submissions,
        ]);
    }

    #[Route('/{id}', name: 'app_project_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Project $project, ProjectSubmissionRepository $projectSubmissionRepository, KanbanTaskRepository $kanbanRepo): Response
    {
        $user = $this->getUser();

        // Teachers and admins may view all student submissions.
        $canViewSubmissions = $this->isGranted('ROLE_TEACHER') || $this->isGranted('ROLE_ADMIN');

        // Students may view their own responses.
        $canViewOwnResponses = $user !== null && $this->isGranted('ROLE_STUDENT');

        $submissions = null;
        $submissionStudentEmails = [];
        $ownSubmission = null;

        if ($canViewSubmissions) {
            $submissions = $projectSubmissionRepository->findBy(['project' => $project]);
            foreach ($submissions as $submission) {
                $email = 'Utilisateur supprimé';
                try {
                    $student = $submission->getStudent();
                    if ($student !== null && $student->getEmail()) {
                        $email = $student->getEmail();
                    }
                } catch (\Throwable) {
                    $email = 'Utilisateur supprimé';
                }
                $submissionStudentEmails[$submission->getId()] = $email;
            }
        }

        if ($canViewOwnResponses && $user !== null) {
            $ownSubmission = $projectSubmissionRepository->findOneBy(['project' => $project, 'student' => $user]);
        }

        // Kanban tasks: teachers/admins see all tasks, students only their own
        $isTeacher = $this->isGranted('ROLE_TEACHER') || $this->isGranted('ROLE_ADMIN');
        $kanbanStudentEmails = [];
        if ($isTeacher) {
            $kanbanTasks = $kanbanRepo->findBy(['project' => $project], ['position' => 'ASC']);
        } else {
            $kanbanTasks = $kanbanRepo->findBy(['project' => $project, 'student' => $user], ['position' => 'ASC']);
        }
        foreach ($kanbanTasks as $task) {
            $email = 'Utilisateur supprimé';
            try {
                $student = $task->getStudent();
                if ($student !== null && $student->getEmail()) {
                    $email = $student->getEmail();
                }
            } catch (\Throwable) {
                $email = 'Utilisateur supprimé';
            }
            $kanbanStudentEmails[$task->getId()] = $email;
        }

        return $this->render('project/show.html.twig', [
            'project' => $project,
            'can_view_submissions' => $canViewSubmissions,
            'can_view_own_responses' => $canViewOwnResponses,
            'submissions' => $submissions,
            'submission_student_emails' => $submissionStudentEmails,
            'own_submission' => $ownSubmission,
            'kanban_tasks' => $kanbanTasks,
            'kanban_student_emails' => $kanbanStudentEmails,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_project_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Project $project, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isGranted('ROLE_TEACHER') && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }

        $form = $this->createForm(ProjectType::class, $project);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->addFlash('success', 'Annonce modifiée.');

            return $this->redirectToRoute('app_project_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('project/edit.html.twig', [
            'project' => $project,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/delete', name: 'app_project_delete_confirm', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function confirmDelete(Project $project): Response
    {
        if (!$this->isGranted('ROLE_TEACHER') && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('project/delete_confirm.html.twig', [
            'project' => $project,
        ]);
    }

    #[Route('/{id}', name: 'app_project_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, Project $project, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isGranted('ROLE_TEACHER') && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }

        if ($this->isCsrfTokenValid('delete'.$project->getId(), $request->request->get('_token'))) {
            $entityManager->remove($project);
            $entityManager->flush();

            $this->addFlash('success', 'Annonce supprimée.');
        }

        return $this->redirectToRoute('app_project_index', [], Response::HTTP_SEE_OTHER);
    }

    private function getCurrentProjectStaffUser(): ?User
    {
        if (!$this->isGranted('ROLE_TEACHER') && !$this->isGranted('ROLE_ADMIN')) {
            return null;
        }

        $user = $this->getUser();
        return $user instanceof User ? $user : null;
    }
}
