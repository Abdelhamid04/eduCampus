<?php

namespace App\Controller;

use App\Entity\Chapitre;
use App\Form\ChapitreType;
use App\Repository\ChapitreRepository;
use App\Repository\CoursRepository;
use App\Repository\TDRepository;
use App\Repository\VideoExplicativeRepository;
use App\Service\GoogleDriveCourseSyncService;
use App\Service\AiAnimatedVideoService;
use App\Entity\VideoExplicative;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\File\UploadedFile;

#[Route('/chapitre')]
final class ChapitreController extends AbstractController
{
    #[Route(name: 'app_chapitre_index', methods: ['GET'])]
    public function index(Request $request, ChapitreRepository $chapitreRepository, CoursRepository $coursRepository): Response
    {
        return $this->redirectToRoute('app_cours_index');

        // ✅ Paramètres de recherche et tri
        $search = $request->query->get('search', '');
        $sortBy = $request->query->get('sort', 'ordre');
        $sortOrder = $request->query->get('order', 'asc');
        $coursFilter = $request->query->get('cours', '');

        // ✅ Récupérer des chapitres et appliquer les filtres
        $chapitres = $chapitreRepository->findAll();
        
        if ($search) {
            $chapitres = array_filter($chapitres, function ($c) use ($search) {
                return stripos($c->getTitre(), $search) !== false;
            });
        }

        if ($coursFilter) {
            $chapitres = array_filter($chapitres, function ($c) use ($coursFilter) {
                return $c->getCours() && (string)$c->getCours()->getId() === (string)$coursFilter;
            });
        }

        // ✅ Trier les résultats
        usort($chapitres, function ($a, $b) use ($sortBy, $sortOrder) {
            $field = $a->getOrdre() <=> $b->getOrdre();
            return $sortOrder === 'desc' ? -$field : $field;
        });

        // Provide courses for the filter dropdown
        $courses = $coursRepository->findAll();

        return $this->render('chapitre/index.html.twig', [
            'chapitres' => $chapitres,
            'search' => $search,
            'sort' => $sortBy,
            'order' => $sortOrder,
            'courses' => $courses,
            'coursFilter' => $coursFilter,
        ]);
    }


    #[Route('/new', name: 'app_chapitre_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        CoursRepository $coursRepository,
        VideoExplicativeRepository $videoRepository,
        AiAnimatedVideoService $aiAnimatedVideoService,
        GoogleDriveCourseSyncService $driveSyncService
    ): Response
    {
        $chapitre = new Chapitre();
        $coursId = $request->query->get('cours');
        if ($coursId) {
            $cours = $coursRepository->find($coursId);
            if ($cours) {
                $chapitre->setCours($cours);
            }
        }
        $form = $this->createForm(ChapitreType::class, $chapitre);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $fichierCFile = $form->get('fichierC')->getData();
            if ($fichierCFile instanceof UploadedFile) {
                $fileName = $this->handleFileUpload($fichierCFile);
                $chapitre->setFichierC($fileName);
            }
            $entityManager->persist($chapitre);
            $entityManager->flush();

            $aiVideo = $this->upsertChapterAiVideo(
                $chapitre,
                $entityManager,
                $videoRepository,
                $aiAnimatedVideoService
            );
            $this->addFlash($aiVideo['ok'] ? 'info' : 'warning', 'Video IA: ' . $aiVideo['message']);

            $sync = $driveSyncService->syncChapter($chapitre);
            $this->addDriveSyncFlash($sync);

            $this->addFlash('success', 'Chapitre ajouté avec succès !');

            $courId = $chapitre->getCours()?->getId();
            if ($courId) {
                $url = $this->generateUrl('app_cours_show', ['id' => $courId]) . '#chapitres';
                return $this->redirect($url, Response::HTTP_SEE_OTHER);
            }

            return $this->redirectToRoute('app_chapitre_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('chapitre/new.html.twig', [
            'chapitre' => $chapitre,
            'form' => $form->createView(),
        ]);
    }


    // 📌 AFFICHAGE DÉTAIL

    #[Route('/{id}', name: 'app_chapitre_show', methods: ['GET'])]
    public function show(
        Chapitre $chapitre,
        TDRepository $tdRepository,
        VideoExplicativeRepository $videoRepository
    ): Response
    {
        $tds = $tdRepository->findBy(
            ['chapitre' => $chapitre],
            ['dateCreation' => 'DESC']
        );
        $videos = $videoRepository->findBy(
            ['chapitre' => $chapitre],
            ['dateCreation' => 'DESC']
        );

        return $this->render('chapitre/show.html.twig', [
            'chapitre' => $chapitre,
            'tds' => $tds,
            'videos' => $videos,
        ]);
    }

    #[Route('/{id}/drive/open', name: 'app_chapitre_drive_open', methods: ['GET'])]
    public function driveOpen(
        Chapitre $chapitre,
        GoogleDriveCourseSyncService $driveSyncService
    ): Response {
        if (!$this->isGranted('ROLE_ADMIN') && !$this->isGranted('ROLE_TEACHER')) {
            throw $this->createAccessDeniedException();
        }

        $sync = $driveSyncService->syncChapter($chapitre);
        $this->addFlash($sync['ok'] ? 'success' : 'warning', 'Google Drive: ' . $sync['message']);

        if (!empty($sync['link'])) {
            return $this->redirect((string) $sync['link']);
        }

        $chapterLink = $driveSyncService->getChapterDriveLink($chapitre);
        if ($chapterLink) {
            return $this->redirect($chapterLink);
        }

        return $this->redirectToRoute('app_chapitre_show', ['id' => $chapitre->getId()]);
    }



    #[Route('/{id}/edit', name: 'app_chapitre_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        Chapitre $chapitre,
        EntityManagerInterface $entityManager,
        VideoExplicativeRepository $videoRepository,
        AiAnimatedVideoService $aiAnimatedVideoService,
        GoogleDriveCourseSyncService $driveSyncService
    ): Response
    {
        $originalDescription = (string) ($chapitre->getDescription() ?? '');

        $form = $this->createForm(ChapitreType::class, $chapitre);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $fichierCFile = $form->get('fichierC')->getData();
            if ($fichierCFile instanceof UploadedFile) {
                $fileName = $this->handleFileUpload($fichierCFile);
                $chapitre->setFichierC($fileName);
            }
            $entityManager->flush();

            if (trim((string) ($chapitre->getDescription() ?? '')) !== trim($originalDescription)) {
                $aiVideo = $this->upsertChapterAiVideo(
                    $chapitre,
                    $entityManager,
                    $videoRepository,
                    $aiAnimatedVideoService
                );
                $this->addFlash($aiVideo['ok'] ? 'info' : 'warning', 'Video IA: ' . $aiVideo['message']);
            }

            $sync = $driveSyncService->syncChapter($chapitre);
            $this->addDriveSyncFlash($sync);

            $this->addFlash('success', 'Chapitre modifié avec succès !');

            return $this->redirectToRoute('app_chapitre_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('chapitre/edit.html.twig', [
            'chapitre' => $chapitre,
            'form' => $form->createView(),
        ]);
    }



    #[Route('/{id}', name: 'app_chapitre_delete', methods: ['POST'])]
    public function delete(Request $request, Chapitre $chapitre, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$chapitre->getId(), $request->request->get('_token'))) {
            $entityManager->remove($chapitre);
            $entityManager->flush();

            $this->addFlash('success', 'Chapitre supprimé avec succès !');
        }

        return $this->redirectToRoute('app_chapitre_index', [], Response::HTTP_SEE_OTHER);
    }

    private function handleFileUpload(UploadedFile $file): string
    {
        // Use original filename with uniqid prefix to avoid collisions
        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $extension = pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION);
        $fileName = uniqid() . '_' . $originalName . '.' . $extension;
        
        $uploadDir = $this->getParameter('kernel.project_dir') . '/public/uploads/chapitres';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        $file->move($uploadDir, $fileName);
        return $fileName;
    }

    /**
     * @param array{ok:bool,message:string} $sync
     */
    private function addDriveSyncFlash(array $sync): void
    {
        $message = (string) ($sync['message'] ?? '');
        $isNotConfigured = str_contains(mb_strtolower($message), 'non connecte');
        $type = ($sync['ok'] ?? false) || $isNotConfigured ? 'info' : 'warning';
        $this->addFlash($type, 'Google Drive: ' . $message);
    }

    /**
     * @return array{ok:bool,message:string}
     */
    private function upsertChapterAiVideo(
        Chapitre $chapitre,
        EntityManagerInterface $entityManager,
        VideoExplicativeRepository $videoRepository,
        AiAnimatedVideoService $aiAnimatedVideoService
    ): array {
        $description = trim((string) ($chapitre->getDescription() ?? ''));
        if ($description === '') {
            return ['ok' => false, 'message' => 'Description du chapitre vide.'];
        }

        $videoTitle = sprintf('Video IA - Chapitre %s', (string) ($chapitre->getId() ?? ''));
        $generated = $aiAnimatedVideoService->generateVideo($videoTitle, $description);
        if (!$generated['ok'] || empty($generated['fileName'])) {
            return ['ok' => false, 'message' => (string) ($generated['message'] ?? 'Echec de generation IA.')];
        }

        $video = $videoRepository->findOneBy([
            'chapitre' => $chapitre,
            'titre' => $videoTitle,
        ]);

        if (!$video) {
            $video = new VideoExplicative();
            $video->setChapitre($chapitre);
            $video->setCours($chapitre->getCours());
            $video->setNiveau($chapitre->getCours()?->getNiveau());
            $video->setTitre($videoTitle);
            $entityManager->persist($video);
        }

        $video->setDescription($description);
        $video->setUrlVideo(null);
        $video->setVideoFile((string) $generated['fileName']);
        $entityManager->flush();

        return ['ok' => true, 'message' => 'Video generee depuis la description du chapitre.'];
    }
}

