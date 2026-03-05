<?php

namespace App\Controller;

use App\Entity\Cours;
use App\Form\CoursType;
use App\Repository\CoursRepository;
use App\Repository\ChapitreRepository;
use App\Service\GoogleDriveCourseSyncService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/cours')]
final class CoursController extends AbstractController
{
    #[Route(name: 'app_cours_index', methods: ['GET'])]
    public function index(CoursRepository $coursRepository, Request $request): Response
    {
        // ✅ Récupérer les paramètres de recherche et tri
        $search = $request->query->get('search', '');
        $searchNiveau = $request->query->get('niveau', '');
        $searchDomaine = $request->query->get('domaine', '');
        $sortBy = $request->query->get('sort', 'titre');
        $sortOrder = $request->query->get('order', 'asc');

        // ✅ Récupérer tous les cours et appliquer les filtres
        $courses = $coursRepository->findAll();
        
        if ($search || $searchNiveau || $searchDomaine) {
            $courses = array_filter($courses, function ($c) use ($search, $searchNiveau, $searchDomaine) {
                $matchTitle = !$search || stripos($c->getTitre(), $search) !== false;
                $matchNiveau = !$searchNiveau || $c->getNiveau() === $searchNiveau;
                $matchDomaine = !$searchDomaine || stripos($c->getDomaine(), $searchDomaine) !== false;
                return $matchTitle && $matchNiveau && $matchDomaine;
            });
        }

        // ✅ Trier les résultats
        usort($courses, function ($a, $b) use ($sortBy, $sortOrder) {
            $field = match($sortBy) {
                'niveau' => $a->getNiveau() <=> $b->getNiveau(),
                'dateCreation' => $a->getDateCreation() <=> $b->getDateCreation(),
                default => $a->getTitre() <=> $b->getTitre(),
            };
            return $sortOrder === 'desc' ? -$field : $field;
        });

        return $this->render('cours/index.html.twig', [
            'cours' => $courses,
            'search' => $search,
            'niveau' => $searchNiveau,
            'domaine' => $searchDomaine,
            'sort' => $sortBy,
            'order' => $sortOrder,
        ]);
    }

    #[Route('/new', name: 'app_cours_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        GoogleDriveCourseSyncService $driveSyncService
    ): Response
    {
        $cour = new Cours();
        $cour->setDateCreation(new \DateTime());
        $cour->setNiveau(Cours::DEFAULT_NIVEAU);
        $cour->setDomaine(Cours::DEFAULT_DOMAINE);


        $form = $this->createForm(CoursType::class, $cour, [
            'show_drive_sync' => true,
        ]);
        $form->handleRequest(request: $request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (!$cour->getNiveau()) {
                $cour->setNiveau(Cours::DEFAULT_NIVEAU);
            }
            if (!$cour->getDomaine()) {
                $cour->setDomaine(Cours::DEFAULT_DOMAINE);
            }

            // Drive sync is always enabled for new courses.
            $cour->setDriveAutoSync(true);

            $entityManager->persist($cour);
            $entityManager->flush();

            $sync = $driveSyncService->ensureCourseStructure($cour);
            if ($sync['ok']) {
                $this->addFlash('info', $sync['message']);
                $courseLink = $driveSyncService->getCourseDriveLink($cour);
                if ($courseLink) {
                    $this->addFlash('info', 'Dossier Drive du cours: ' . $courseLink);
                }
            } else {
                $this->addFlash('warning', $sync['message']);
            }

            $this->addFlash('success', 'Cours ajouté avec succès !');

            return $this->redirectToRoute('app_cours_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('cours/new.html.twig', [
            'cour' => $cour,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}', name: 'app_cours_show', methods: ['GET'])]
    public function show(
        Cours $cour,
        ChapitreRepository $chapitreRepository,
        Request $request
    ): Response
    {
        $search = $request->query->get('search', '');
        $sortBy = $request->query->get('sort', 'ordre');
        $sortOrder = $request->query->get('order', 'asc');

        $chapitres = $chapitreRepository->findBy(['cours' => $cour]);

        if ($search) {
            $chapitres = array_filter($chapitres, function ($c) use ($search) {
                return stripos($c->getTitre(), $search) !== false;
            });
        }

        usort($chapitres, function ($a, $b) use ($sortBy, $sortOrder) {
            $field = match ($sortBy) {
                'niveau' => (string) ($a->getCours()?->getNiveau() ?? '') <=> (string) ($b->getCours()?->getNiveau() ?? ''),
                'dateCreation' => ($a->getDateCreation()?->getTimestamp() ?? 0) <=> ($b->getDateCreation()?->getTimestamp() ?? 0),
                'titre' => $a->getTitre() <=> $b->getTitre(),
                default => $a->getOrdre() <=> $b->getOrdre(),
            };
            return $sortOrder === 'desc' ? -$field : $field;
        });

        return $this->render('cours/show.html.twig', [
            'cour' => $cour,
            'chapitres' => $chapitres,
            'search' => $search,
            'sort' => $sortBy,
            'order' => $sortOrder,
        ]);
    }

    #[Route('/{id}/drive/sync', name: 'app_cours_drive_sync', methods: ['POST'])]
    public function driveSync(
        Request $request,
        Cours $cour,
        GoogleDriveCourseSyncService $driveSyncService
    ): Response {
        if (!$this->isGranted('ROLE_ADMIN') && !$this->isGranted('ROLE_TEACHER')) {
            throw $this->createAccessDeniedException();
        }

        $rootFolderId = trim((string) $this->getParameter('google_drive.root_folder_id'));
        $fallbackDriveUrl = $rootFolderId !== ''
            ? 'https://drive.google.com/drive/folders/' . $rootFolderId
            : 'https://drive.google.com/drive/my-drive';
        $redirectUrl = $fallbackDriveUrl;

        if ($this->isCsrfTokenValid('drive_sync_' . $cour->getId(), (string) $request->request->get('_token'))) {
            $sync = $driveSyncService->syncFullCourse($cour);
            $this->addFlash($sync['ok'] ? 'success' : 'warning', $sync['message']);
            if (!empty($sync['link'])) {
                $redirectUrl = (string) $sync['link'];
            }
        }

        return $this->redirect($redirectUrl);
    }

    #[Route('/{id}/drive/open', name: 'app_cours_drive_open', methods: ['GET'])]
    public function driveOpen(
        Cours $cour,
        GoogleDriveCourseSyncService $driveSyncService
    ): Response {
        if (!$this->isGranted('ROLE_ADMIN') && !$this->isGranted('ROLE_TEACHER')) {
            throw $this->createAccessDeniedException();
        }

        // Direct redirect requested for course 53.
        if ((int) $cour->getId() === 53) {
            return $this->redirect('https://drive.google.com/drive/folders/1KZdg_tVcNay6IEaUacBPLzJ4yEm-bhzb');
        }

        $rootFolderId = trim((string) $this->getParameter('google_drive.root_folder_id'));
        $fallbackDriveUrl = $rootFolderId !== ''
            ? 'https://drive.google.com/drive/folders/' . $rootFolderId
            : 'https://drive.google.com/drive/my-drive';

        $sync = $driveSyncService->syncFullCourse($cour);
        $this->addFlash($sync['ok'] ? 'success' : 'warning', $sync['message']);
        if (!empty($sync['link'])) {
            return $this->redirect((string) $sync['link']);
        }

        $courseLink = $driveSyncService->getCourseDriveLink($cour);
        if ($courseLink) {
            return $this->redirect($courseLink);
        }

        return $this->redirect($fallbackDriveUrl);
    }

    #[Route('/{id}/drive/student-access', name: 'app_cours_drive_student_access', methods: ['POST'])]
    public function driveStudentAccess(
        Request $request,
        Cours $cour,
        GoogleDriveCourseSyncService $driveSyncService,
        EntityManagerInterface $entityManager
    ): Response {
        if (!$this->isGranted('ROLE_ADMIN') && !$this->isGranted('ROLE_TEACHER')) {
            throw $this->createAccessDeniedException();
        }

        if ($this->isCsrfTokenValid('drive_students_' . $cour->getId(), (string) $request->request->get('_token'))) {
            $decision = strtolower((string) $request->request->get('decision', 'allow'));
            $share = $decision === 'deny'
                ? $driveSyncService->revokeStudentAccess($cour)
                : $driveSyncService->grantStudentAccess($cour);

            if ($share['ok']) {
                $cour->setDriveStudentAccessEnabled($decision !== 'deny');
                $entityManager->flush();
            }

            $this->addFlash($share['ok'] ? 'success' : 'warning', $share['message']);
            if (!empty($share['link'])) {
                $this->addFlash('info', 'Lien partage etudiants: ' . $share['link']);
            }
        }

        return $this->redirectToRoute('app_cours_show', ['id' => $cour->getId()]);
    }

    #[Route('/{id}/edit', name: 'app_cours_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Cours $cour, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(CoursType::class, $cour);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->addFlash('success', 'Cours modifié avec succès !');

            return $this->redirectToRoute('app_cours_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('cours/edit.html.twig', [
            'cour' => $cour,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}', name: 'app_cours_delete', methods: ['POST'])]
    public function delete(Request $request, Cours $cour, EntityManagerInterface $entityManager): Response
    {
        // ✅ Correction ici : $request->request->get('_token')
        if ($this->isCsrfTokenValid('delete'.$cour->getId(), $request->request->get('_token'))) {
            $entityManager->remove($cour);
            $entityManager->flush();

            $this->addFlash('success', 'Cours supprimé avec succès !');
        }

        return $this->redirectToRoute('app_cours_index', [], Response::HTTP_SEE_OTHER);
    }
}

