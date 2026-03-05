<?php

namespace App\Controller;

use App\Entity\Cours;
use App\Entity\Chapitre;
use App\Repository\CoursRepository;
use App\Repository\ChapitreRepository;
use App\Repository\ExamRepository;
use App\Repository\TDRepository;
use App\Repository\VideoExplicativeRepository;
use App\Service\GoogleDriveCourseSyncService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/student')]
final class StudentController extends AbstractController
{
    #[Route('/cours', name: 'app_student_cours_index', methods: ['GET'])]
    public function coursIndex(CoursRepository $coursRepository, Request $request): Response
    {
        $search = $request->query->get('search', '');
        $courses = $coursRepository->findAll();

        if ($search) {
            $courses = array_filter($courses, function ($c) use ($search) {
                return stripos($c->getTitre(), $search) !== false;
            });
        }

        return $this->render('student/cours/index.html.twig', [
            'cours' => $courses,
            'search' => $search,
        ]);
    }

    #[Route('/cours/{id}', name: 'app_student_cours_show', methods: ['GET'])]
    public function coursShow(
        Cours $cour,
        ChapitreRepository $chapitreRepository,
        Request $request
    ): Response {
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
                'titre' => $a->getTitre() <=> $b->getTitre(),
                default => $a->getOrdre() <=> $b->getOrdre(),
            };
            return $sortOrder === 'desc' ? -$field : $field;
        });

        return $this->render('student/cours/show.html.twig', [
            'cour' => $cour,
            'chapitres' => $chapitres,
            'search' => $search,
            'sort' => $sortBy,
            'order' => $sortOrder,
        ]);
    }

    #[Route('/cours/{id}/quiz', name: 'app_student_cours_quiz', methods: ['GET'])]
    public function coursQuiz(Cours $cour, ExamRepository $examRepository): Response
    {
        $this->denyAccessUnlessGranted('ROLE_STUDENT');

        $exams = $examRepository->findByCours((string) $cour->getId());
        if (count($exams) === 0) {
            $this->addFlash('warning', 'Aucun quiz disponible pour ce cours.');
            return $this->redirectToRoute('app_student_cours_show', ['id' => $cour->getId()]);
        }

        return $this->redirectToRoute('exam_take', ['examId' => $exams[0]->getId()]);
    }

    #[Route('/cours/{id}/drive', name: 'app_student_cours_drive_open', methods: ['GET'])]
    public function coursDriveOpen(Cours $cour, GoogleDriveCourseSyncService $driveSyncService): Response
    {
        $this->denyAccessUnlessGranted('ROLE_STUDENT');

        if (!$cour->isDriveStudentAccessEnabled()) {
            $this->addFlash('warning', 'Acces Google Drive non autorise par l enseignant.');
            return $this->redirectToRoute('app_student_cours_show', ['id' => $cour->getId()]);
        }

        $link = $driveSyncService->getCourseDriveLink($cour);
        if ($link) {
            return $this->redirect($link);
        }

        $this->addFlash('warning', 'Dossier Google Drive indisponible pour le moment.');
        return $this->redirectToRoute('app_student_cours_show', ['id' => $cour->getId()]);
    }

    #[Route('/chapitre/{id}', name: 'app_student_chapitre_show', methods: ['GET'])]
    public function chapitreShow(
        Chapitre $chapitre,
        TDRepository $tdRepository,
        VideoExplicativeRepository $videoRepository
    ): Response {
        $tds = $tdRepository->findBy(['chapitre' => $chapitre], ['dateCreation' => 'DESC']);
        $videos = $videoRepository->findBy(
            ['chapitre' => $chapitre, 'studentAccessEnabled' => true],
            ['dateCreation' => 'DESC']
        );

        return $this->render('student/chapitre/show.html.twig', [
            'chapitre' => $chapitre,
            'tds' => $tds,
            'videos' => $videos,
        ]);
    }
}
