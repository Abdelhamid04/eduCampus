<?php

namespace App\Controller;

use App\Entity\Project;
use App\Entity\ProjectSubmission;
use App\Entity\User;
use App\Form\ProjectSubmissionType;
use App\Repository\ProjectSubmissionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[Route('/project')]
final class ProjectSubmissionController extends AbstractController
{
    #[Route('/{id}/submit', name: 'app_project_submit', methods: ['GET', 'POST'])]
    public function submit(
        Project $project,
        Request $request,
        EntityManagerInterface $entityManager,
        MailerInterface $mailer
    ): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $form = $this->createForm(ProjectSubmissionType::class);
        $form->handleRequest($request);

        // Required controls on submit: both files (text is validated by NotBlank in PHP validator).
        if ($form->isSubmitted()) {
            $cahier = $form->get('cahier')->getData();
            $dossier = $form->get('dossier')->getData();
            if (!$cahier) {
                $form->get('cahier')->addError(new FormError('Le cahier des charges est obligatoire.'));
            }
            if (!$dossier) {
                $form->get('dossier')->addError(new FormError('Le dossier est obligatoire.'));
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $submission = new ProjectSubmission();
            $submission->setProject($project);
            $submission->setStudent($this->getUser());
            $submission->setTextResponse($form->get('textResponse')->getData());

            /** @var UploadedFile|null $cahier */
            $cahier = $form->get('cahier')->getData();
            /** @var UploadedFile|null $dossier */
            $dossier = $form->get('dossier')->getData();

            $uploadsDir = $this->getParameter('kernel.project_dir').'/public/uploads/projects';
            if (!is_dir($uploadsDir)) {
                mkdir($uploadsDir, 0755, true);
            }

            if ($cahier) {
                $filename = uniqid().'-'.preg_replace('/[^a-zA-Z0-9._-]/', '_', $cahier->getClientOriginalName());
                $cahier->move($uploadsDir, $filename);
                $submission->setCahierPath('uploads/projects/'.$filename);
            }

            if ($dossier) {
                $filename = uniqid().'-'.preg_replace('/[^a-zA-Z0-9._-]/', '_', $dossier->getClientOriginalName());
                $dossier->move($uploadsDir, $filename);
                $submission->setDossierPath('uploads/projects/'.$filename);
            }

            $entityManager->persist($submission);
            $entityManager->flush();

            $this->notifyStaffOnSubmission($project, $submission, $entityManager, $mailer);
            $this->addFlash('success', 'Projet soumis avec succes.');

            return $this->redirectToRoute('app_project_show', ['id' => $project->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('project/submit.html.twig', [
            'project' => $project,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}/submissions', name: 'app_project_submissions', methods: ['GET'])]
    public function listSubmissions(Project $project, Request $request, ProjectSubmissionRepository $repo): Response
    {
        if (!$this->isGranted('ROLE_TEACHER') && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }

        $q = $request->query->get('q');
        $sort = $request->query->get('sort', 'DESC');

        $subs = $repo->searchByProjectTextAndSort($project, $q, $sort);
        $submissionStudentEmails = [];
        foreach ($subs as $submission) {
            $email = 'Utilisateur supprime';
            try {
                $student = $submission->getStudent();
                if ($student !== null && $student->getEmail()) {
                    $email = $student->getEmail();
                }
            } catch (\Throwable) {
                $email = 'Utilisateur supprime';
            }
            $submissionStudentEmails[$submission->getId()] = $email;
        }

        return $this->render('project/submissions.html.twig', [
            'project' => $project,
            'submissions' => $subs,
            'submission_student_emails' => $submissionStudentEmails,
            'q' => $q,
            'sort' => $sort,
        ]);
    }

    #[Route('/submission/{id}/edit', name: 'app_project_submission_edit', methods: ['GET', 'POST'])]
    public function editSubmission(ProjectSubmission $submission, Request $request, EntityManagerInterface $entityManager): Response
    {
        $user = $this->getUser();

        if ($user === null || ($user !== $submission->getStudent() && !($this->isGranted('ROLE_TEACHER') || $this->isGranted('ROLE_ADMIN')))) {
            throw $this->createAccessDeniedException('Vous ne pouvez pas modifier cette soumission.');
        }

        $form = $this->createForm(ProjectSubmissionType::class);
        $form->get('textResponse')->setData($submission->getTextResponse());
        $form->handleRequest($request);

        // Same file controls as submit; text is validated by NotBlank in PHP validator.
        if ($form->isSubmitted()) {
            $cahier = $form->get('cahier')->getData();
            $dossier = $form->get('dossier')->getData();
            if (!$cahier && !$submission->getCahierPath()) {
                $form->get('cahier')->addError(new FormError('Le cahier des charges est obligatoire.'));
            }
            if (!$dossier && !$submission->getDossierPath()) {
                $form->get('dossier')->addError(new FormError('Le dossier est obligatoire.'));
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $submission->setTextResponse($form->get('textResponse')->getData());

            /** @var UploadedFile|null $cahier */
            $cahier = $form->get('cahier')->getData();
            /** @var UploadedFile|null $dossier */
            $dossier = $form->get('dossier')->getData();

            $uploadsDir = $this->getParameter('kernel.project_dir').'/public/uploads/projects';
            if (!is_dir($uploadsDir)) {
                mkdir($uploadsDir, 0755, true);
            }

            if ($cahier) {
                $filename = uniqid().'-'.preg_replace('/[^a-zA-Z0-9._-]/', '_', $cahier->getClientOriginalName());
                $cahier->move($uploadsDir, $filename);
                $submission->setCahierPath('uploads/projects/'.$filename);
            }

            if ($dossier) {
                $filename = uniqid().'-'.preg_replace('/[^a-zA-Z0-9._-]/', '_', $dossier->getClientOriginalName());
                $dossier->move($uploadsDir, $filename);
                $submission->setDossierPath('uploads/projects/'.$filename);
            }

            $entityManager->flush();

            $this->addFlash('success', 'Soumission mise a jour.');

            return $this->redirectToRoute('app_project_show', ['id' => $submission->getProject()->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('project/submit.html.twig', [
            'project' => $submission->getProject(),
            'form' => $form->createView(),
        ]);
    }

    #[Route('/submission/{id}/delete', name: 'app_project_submission_delete', methods: ['POST'])]
    public function deleteSubmission(ProjectSubmission $submission, Request $request, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isGranted('ROLE_TEACHER') && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException('Vous ne pouvez pas supprimer cette soumission.');
        }

        if ($this->isCsrfTokenValid('delete_submission'.$submission->getId(), $request->request->get('_token'))) {
            $projectId = $submission->getProject()->getId();
            $entityManager->remove($submission);
            $entityManager->flush();

            $this->addFlash('success', 'Soumission supprimee.');

            return $this->redirectToRoute('app_project_show', ['id' => $projectId], Response::HTTP_SEE_OTHER);
        }

        $this->addFlash('danger', 'Jeton CSRF invalide.');

        return $this->redirectToRoute('app_project_show', ['id' => $submission->getProject()->getId()], Response::HTTP_SEE_OTHER);
    }

    private function notifyStaffOnSubmission(
        Project $project,
        ProjectSubmission $submission,
        EntityManagerInterface $entityManager,
        MailerInterface $mailer
    ): void {
        $fromAddress = (string) ($_ENV['MAIL_FROM_ADDRESS'] ?? $_SERVER['MAIL_FROM_ADDRESS'] ?? 'no-reply@smartcampus.local');
        $student = $submission->getStudent();
        $studentEmail = $student?->getEmail() ?: 'etudiant@inconnu';
        $studentName = trim(((string) ($student?->getName() ?? '')) . ' ' . ((string) ($student?->getLastName() ?? '')));
        if ($studentName === '') {
            $studentName = $studentEmail;
        }

        $submissionsUrl = $this->generateUrl(
            'app_project_submissions',
            ['id' => $project->getId()],
            UrlGeneratorInterface::ABSOLUTE_URL
        );
        $projectUrl = $this->generateUrl(
            'app_project_show',
            ['id' => $project->getId()],
            UrlGeneratorInterface::ABSOLUTE_URL
        );
        $submittedAt = $submission->getSubmittedAt()?->format('d/m/Y H:i') ?? (new \DateTime())->format('d/m/Y H:i');

        /** @var User[] $users */
        $users = $entityManager->getRepository(User::class)->findAll();
        $emails = [];
        foreach ($users as $user) {
            $roles = $user->getRoles();
            $email = (string) ($user->getEmail() ?? '');
            if ($email === '') {
                continue;
            }
            if (!in_array('ROLE_ADMIN', $roles, true) && !in_array('ROLE_TEACHER', $roles, true)) {
                continue;
            }
            $emails[mb_strtolower($email)] = $email;
        }

        foreach ($emails as $recipient) {
            try {
                $email = (new Email())
                    ->from($fromAddress)
                    ->to($recipient)
                    ->subject(sprintf('Nouveau rendu etudiant - %s', (string) $project->getTitle()))
                    ->html(sprintf(
                        '<p>Un etudiant a soumis un nouveau rendu.</p>
                        <p><strong>Projet:</strong> %s</p>
                        <p><strong>Etudiant:</strong> %s (%s)</p>
                        <p><strong>Date:</strong> %s</p>
                        <p><a href="%s">Voir les soumissions</a> | <a href="%s">Voir le projet</a></p>',
                        htmlspecialchars((string) $project->getTitle(), ENT_QUOTES),
                        htmlspecialchars($studentName, ENT_QUOTES),
                        htmlspecialchars($studentEmail, ENT_QUOTES),
                        htmlspecialchars($submittedAt, ENT_QUOTES),
                        htmlspecialchars($submissionsUrl, ENT_QUOTES),
                        htmlspecialchars($projectUrl, ENT_QUOTES),
                    ));

                $mailer->send($email);
            } catch (\Throwable) {
                // Keep submission flow stable even if mail fails.
            }
        }
    }
}
