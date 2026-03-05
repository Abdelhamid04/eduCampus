<?php

namespace App\Controller;

use App\Entity\VideoExplicative;
use App\Form\AiVideoGenerationType;
use App\Form\VideoExplicativeType;
use App\Repository\VideoExplicativeRepository;
use App\Repository\ChapitreRepository;
use App\Service\AiAnimatedVideoService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/video')]
final class VideoExplicativeController extends AbstractController
{
    #[Route(name: 'app_video_index', methods: ['GET'])]
    public function index(
        VideoExplicativeRepository $videoRepository,
        ChapitreRepository $chapitreRepository,
        Request $request
    ): Response
    {
        // ✅ Get search and sort parameters
        $search = $request->query->get('search', '');
        $sortBy = $request->query->get('sort', 'titre');
        $sortOrder = $request->query->get('order', 'asc');
        $coursFilter = $request->query->get('cours', '');
        $chapitreFilter = $request->query->get('chapitre', '');
        $selectedChapitre = null;
        $backCourseId = null;

        if ($chapitreFilter) {
            $selectedChapitre = $chapitreRepository->find($chapitreFilter);
            $backCourseId = $selectedChapitre?->getCours()?->getId();
        }

        // If sorting by a DB field we can let Doctrine do the ordering
        $dbSortable = ['niveau', 'dateCreation'];
        if (in_array($sortBy, $dbSortable, true)) {
            $order = strtoupper($sortOrder) === 'DESC' ? 'DESC' : 'ASC';
            $videos = $videoRepository->findBy([], [$sortBy => $order]);
        } else {
            // Default fetch (newest first)
            $videos = $videoRepository->findBy([], ['dateCreation' => 'DESC']);
        }

        // ✅ Filter by title (search)
        if ($search) {
            $videos = array_filter($videos, function ($v) use ($search) {
                return stripos($v->getTitre(), $search) !== false;
            });
        }

        if ($coursFilter) {
            $videos = array_filter($videos, function ($v) use ($coursFilter) {
                return $v->getCours() && (string)$v->getCours()->getId() === (string)$coursFilter;
            });
        }

        if ($chapitreFilter) {
            $videos = array_filter($videos, function ($v) use ($chapitreFilter) {
                return $v->getChapitre() && (string)$v->getChapitre()->getId() === (string)$chapitreFilter;
            });
        }

        // ✅ In-memory sorts for fields not handled by DB
        if (!in_array($sortBy, $dbSortable, true)) {
            usort($videos, function ($a, $b) use ($sortBy, $sortOrder) {
                $field = match($sortBy) {
                    'description' => $a->getDescription() <=> $b->getDescription(),
                    default => $a->getTitre() <=> $b->getTitre(),
                };
                return $sortOrder === 'desc' ? -$field : $field;
            });
        }

        return $this->render('video_explicative/index.html.twig', [
            'videos' => $videos,
            'search' => $search,
            'coursFilter' => $coursFilter,
            'chapitreFilter' => $chapitreFilter,
            'sort' => $sortBy,
            'order' => $sortOrder,
            'selectedChapitre' => $selectedChapitre,
            'backCourseId' => $backCourseId,
        ]);
    }

    #[Route('/new', name: 'app_video_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        ChapitreRepository $chapitreRepository
    ): Response
    {
        $video = new VideoExplicative();
        $chapitreId = $request->query->get('chapitre');
        $lockChapitre = false;
        $selectedChapitre = null;
        $selectedCours = null;
        if ($chapitreId) {
            $chapitre = $chapitreRepository->find($chapitreId);
            if ($chapitre) {
                $video->setChapitre($chapitre);
                $video->setCours($chapitre->getCours());
                $video->setNiveau($chapitre->getCours()?->getNiveau());
                $lockChapitre = true;
                $selectedChapitre = $chapitre;
                $selectedCours = $chapitre->getCours();
            }
        } else {
            // Default behavior like TD form: preselect a chapitre, then derive cours/niveau.
            $defaultChapitre = $chapitreRepository->findOneBy([], ['id' => 'ASC']);
            if ($defaultChapitre) {
                $video->setChapitre($defaultChapitre);
                $video->setCours($defaultChapitre->getCours());
                $video->setNiveau($defaultChapitre->getCours()?->getNiveau());
            }
        }
        $form = $this->createForm(VideoExplicativeType::class, $video, [
            'lock_chapitre' => $lockChapitre,
            'lock_cours' => $lockChapitre,
            'locked_chapitre' => $selectedChapitre,
            'locked_cours' => $selectedCours,
        ]);
        $form->handleRequest($request);

        if ($video->getChapitre() && $video->getChapitre()->getCours()) {
            $video->setCours($video->getChapitre()->getCours());
        }
        if ($video->getCours()) {
            $video->setNiveau($video->getCours()->getNiveau());
        }

        if ($form->isSubmitted()) {
            $url = trim((string) ($form->get('urlVideo')->getData() ?? ''));
            if ($url === '') {
                $video->setUrlVideo(null);
            }
            $uploadedFile = $form->get('videoFileUpload')->getData();
            if ($url === '' && !$uploadedFile) {
                $form->addError(new FormError('Veuillez fournir une URL video ou un fichier video.'));
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $uploadedFile = $form->get('videoFileUpload')->getData();
            if ($uploadedFile instanceof UploadedFile) {
                $video->setVideoFile($this->handleVideoUpload($uploadedFile));
            }
            $entityManager->persist($video);
            $entityManager->flush();

            $this->addFlash('success', 'CrÃ©ation terminÃ©e â€” retour au cours.');

            $this->addFlash('success', 'Vidéo ajoutée avec succès !');

            $courId = $video->getCours()?->getId();
            if ($courId) {
                $url = $this->generateUrl('app_cours_show', ['id' => $courId]) . '#chapitres';
                return $this->redirect($url, Response::HTTP_SEE_OTHER);
            }

            return $this->redirectToRoute('app_video_index', [
                'chapitre' => $video->getChapitre()?->getId(),
            ], Response::HTTP_SEE_OTHER);
        }

        return $this->render('video_explicative/new.html.twig', [
            'video' => $video,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/ai/new', name: 'app_video_ai_new', methods: ['GET', 'POST'])]
    public function newAi(
        Request $request,
        EntityManagerInterface $entityManager,
        ChapitreRepository $chapitreRepository,
        AiAnimatedVideoService $aiAnimatedVideoService
    ): Response {
        $chapitreId = $request->query->get('chapitre');
        $selectedChapitre = null;
        $lockChapitre = false;

        if ($chapitreId) {
            $selectedChapitre = $chapitreRepository->find($chapitreId);
            $lockChapitre = $selectedChapitre !== null;
        }

        $form = $this->createForm(AiVideoGenerationType::class, null, [
            'lock_chapitre' => $lockChapitre,
            'locked_chapitre' => $selectedChapitre,
        ]);
        if ($lockChapitre && $selectedChapitre) {
            $form->get('chapitre')->setData($selectedChapitre);
        }
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $titre = trim((string) $form->get('titre')->getData());
            $description = trim((string) $form->get('description')->getData());
            /** @var \App\Entity\Chapitre|null $chapitre */
            $chapitre = $form->get('chapitre')->getData();

            if (!$chapitre || !$chapitre->getCours()) {
                $this->addFlash('warning', 'Chapitre/Cours invalide pour la generation.');
                return $this->redirectToRoute('app_video_ai_new', ['chapitre' => $chapitreId]);
            }

            $generated = $aiAnimatedVideoService->generateVideo($titre, $description);
            if (!$generated['ok'] || empty($generated['fileName'])) {
                $this->addFlash('warning', 'IA Video: ' . $generated['message']);
                return $this->redirectToRoute('app_video_ai_new', ['chapitre' => $chapitre->getId()]);
            }

            $video = new VideoExplicative();
            $video->setTitre($titre);
            $video->setDescription($description);
            $video->setVideoFile((string) $generated['fileName']);
            $video->setUrlVideo(null);
            $video->setChapitre($chapitre);
            $video->setCours($chapitre->getCours());
            $video->setNiveau($chapitre->getCours()?->getNiveau());

            $entityManager->persist($video);
            $entityManager->flush();

            $this->addFlash('success', 'Video animee IA generee et ajoutee.');

            return $this->redirectToRoute('app_video_index', ['chapitre' => $chapitre->getId()]);
        }

        return $this->render('video_explicative/ai_new.html.twig', [
            'form' => $form->createView(),
            'chapitreId' => $chapitreId,
        ]);
    }

    #[Route('/{id}', name: 'app_video_show', methods: ['GET'])]
    public function show(VideoExplicative $video): Response
    {
        if ($this->isGranted('ROLE_STUDENT') && !$video->isStudentAccessEnabled()) {
            $this->addFlash('warning', 'Acces video non autorise par l enseignant.');
            if ($video->getCours()) {
                return $this->redirectToRoute('app_student_cours_show', ['id' => $video->getCours()->getId()]);
            }
            throw $this->createAccessDeniedException();
        }

        return $this->render('video_explicative/show.html.twig', [
            'video' => $video,
        ]);
    }

    #[Route('/{id}/student-access', name: 'app_video_student_access', methods: ['POST'])]
    public function studentAccess(Request $request, VideoExplicative $video, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isGranted('ROLE_ADMIN') && !$this->isGranted('ROLE_TEACHER')) {
            throw $this->createAccessDeniedException();
        }

        if ($this->isCsrfTokenValid('video_students_' . $video->getId(), (string) $request->request->get('_token'))) {
            $decision = strtolower((string) $request->request->get('decision', 'allow'));
            $video->setStudentAccessEnabled($decision !== 'deny');
            $entityManager->flush();
            $this->addFlash('success', $decision === 'deny'
                ? 'Acces etudiants a la video refuse.'
                : 'Acces etudiants a la video autorise.');
        }

        $chapterId = $video->getChapitre()?->getId();
        if ($chapterId) {
            return $this->redirectToRoute('app_video_index', ['chapitre' => $chapterId]);
        }

        return $this->redirectToRoute('app_video_index');
    }

    #[Route('/{id}/edit', name: 'app_video_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        VideoExplicative $video,
        EntityManagerInterface $entityManager
    ): Response
    {
        $form = $this->createForm(VideoExplicativeType::class, $video);
        $form->handleRequest($request);

        if ($video->getChapitre() && $video->getChapitre()->getCours()) {
            $video->setCours($video->getChapitre()->getCours());
        }
        if ($video->getCours()) {
            $video->setNiveau($video->getCours()->getNiveau());
        }

        if ($form->isSubmitted()) {
            $url = trim((string) ($form->get('urlVideo')->getData() ?? ''));
            if ($url === '') {
                $video->setUrlVideo(null);
            }
            $uploadedFile = $form->get('videoFileUpload')->getData();
            if ($url === '' && !$uploadedFile && !$video->getVideoFile()) {
                $form->addError(new FormError('Veuillez fournir une URL video ou un fichier video.'));
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $uploadedFile = $form->get('videoFileUpload')->getData();
            if ($uploadedFile instanceof UploadedFile) {
                $video->setVideoFile($this->handleVideoUpload($uploadedFile));
            }
            $entityManager->flush();

            $this->addFlash('success', 'Vidéo modifiée avec succès !');

            return $this->redirectToRoute('app_video_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('video_explicative/edit.html.twig', [
            'video' => $video,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}', name: 'app_video_delete', methods: ['POST'])]
    public function delete(Request $request, VideoExplicative $video, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$video->getId(), $request->request->get('_token'))) {
            $entityManager->remove($video);
            $entityManager->flush();

            $this->addFlash('success', 'Vidéo supprimée avec succès !');
        }

        return $this->redirectToRoute('app_video_index', [], Response::HTTP_SEE_OTHER);
    }

    private function handleVideoUpload(UploadedFile $file): string
    {
        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $extension = strtolower((string) pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));
        $safeOriginal = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $originalName);
        $fileName = uniqid() . '_' . trim((string) $safeOriginal, '_') . '.' . $extension;

        $uploadDir = $this->getParameter('kernel.project_dir') . '/public/uploads/videos';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $file->move($uploadDir, $fileName);

        return $fileName;
    }
}


