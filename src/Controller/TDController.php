<?php

namespace App\Controller;

use App\Entity\TD;
use App\Form\TDType;
use App\Repository\ChapitreRepository;
use App\Repository\TDRepository;
use App\Service\GoogleDriveCourseSyncService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/td')]
final class TDController extends AbstractController
{
    #[Route(name: 'app_td_index', methods: ['GET'])]
    public function index(TDRepository $tdRepository, Request $request, \App\Repository\CoursRepository $coursRepository, ChapitreRepository $chapitreRepository): Response
    {
        $search = $request->query->get('search', '');
        $coursFilter = $request->query->get('cours', '');
        $chapitreFilter = $request->query->get('chapitre', '');
        $sortBy = $request->query->get('sort', 'titre');
        $sortOrder = $request->query->get('order', 'asc');
        $backCourseId = null;
        $qb = $tdRepository->createQueryBuilder('t')
            ->leftJoin('t.cours', 'c')->addSelect('c')
            ->leftJoin('t.chapitre', 'ch')->addSelect('ch');

        if ($search) {
            $qb
                ->andWhere('t.titre LIKE :search OR t.description LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        if ($coursFilter) {
            $qb
                ->andWhere('c.id = :coursId')
                ->setParameter('coursId', $coursFilter);
        }

        if ($chapitreFilter) {
            $qb
                ->andWhere('ch.id = :chapitreId')
                ->setParameter('chapitreId', $chapitreFilter);

            $selectedChapitre = $chapitreRepository->find($chapitreFilter);
            $backCourseId = $selectedChapitre?->getCours()?->getId();
        }

        $allowedSort = [
            'titre' => 't.titre',
            'niveau' => 't.niveau',
            'dateCreation' => 't.dateCreation',
        ];
        $sortField = $allowedSort[$sortBy] ?? 't.titre';
        $direction = strtolower((string) $sortOrder) === 'desc' ? 'DESC' : 'ASC';

        if ($sortBy === 'niveau') {
            $qb
                ->orderBy('t.niveau', $direction)
                ->addOrderBy('t.dateCreation', $direction)
                ->addOrderBy('t.id', 'DESC');
        } elseif ($sortBy === 'dateCreation') {
            $qb
                ->orderBy('t.dateCreation', $direction)
                ->addOrderBy('t.niveau', 'ASC')
                ->addOrderBy('t.id', 'DESC');
        } else {
            $qb
                ->orderBy($sortField, $direction)
                ->addOrderBy('t.id', 'DESC');
        }

        $tds = $qb->getQuery()->getResult();

        return $this->render('td/index.html.twig', [
            'tds' => $tds,
            'search' => $search,
            'coursFilter' => $coursFilter,
            'chapitreFilter' => $chapitreFilter,
            'courses' => $coursRepository->findAll(),
            'chapters' => $chapitreRepository->findAll(),
            'sort' => $sortBy,
            'order' => $sortOrder,
            'backCourseId' => $backCourseId,
        ]);
    }

    #[Route('/new', name: 'app_td_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        ChapitreRepository $chapitreRepository,
        GoogleDriveCourseSyncService $driveSyncService
    ): Response {
        $td = new TD();
        $chapitreId = $request->query->get('chapitre');
        $lockChapitre = false;
        $selectedChapitre = null;
        $selectedCours = null;
        if ($chapitreId) {
            $chapitre = $chapitreRepository->find($chapitreId);
            if ($chapitre) {
                $td->setChapitre($chapitre);
                $td->setCours($chapitre->getCours());
                $td->setNiveau($chapitre->getCours()?->getNiveau());
                $lockChapitre = true;
                $selectedChapitre = $chapitre;
                $selectedCours = $chapitre->getCours();
            }
        }

        // If no chapter is provided, prefill with an existing one.
        if (!$td->getChapitre()) {
            $defaultChapitre = $chapitreRepository->findOneBy([], ['id' => 'ASC']);
            if ($defaultChapitre) {
                $td->setChapitre($defaultChapitre);
                $td->setCours($defaultChapitre->getCours());
                $td->setNiveau($defaultChapitre->getCours()?->getNiveau());
            }
        }

        $form = $this->createForm(TDType::class, $td, [
            'lock_chapitre' => $lockChapitre,
            'lock_cours' => $lockChapitre,
            'locked_chapitre' => $selectedChapitre,
            'locked_cours' => $selectedCours,
        ]);
        if ($lockChapitre && $selectedChapitre && $selectedCours) {
            $form->get('chapitre')->setData($selectedChapitre);
            $form->get('cours')->setData($selectedCours);
        }
        $form->handleRequest($request);

        if ($td->getChapitre() && $td->getChapitre()->getCours()) {
            $td->setCours($td->getChapitre()->getCours());
        }
        if ($td->getCours()) {
            $td->setNiveau($td->getCours()->getNiveau());
        }

        if ($form->isSubmitted()) {
            $uploadedFile = $form->get('fichier')->getData();
            if (!$uploadedFile instanceof UploadedFile) {
                $form->get('fichier')->addError(new FormError('Le fichier est requis.'));
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $uploadedFile = $form->get('fichier')->getData();
            if ($uploadedFile instanceof UploadedFile) {
                if (!$this->handleFileUpload($uploadedFile, $td)) {
                    return $this->render('td/new.html.twig', [
                        'td' => $td,
                        'form' => $form->createView(),
                    ]);
                }
            }

            $entityManager->persist($td);
            $entityManager->flush();

            $chapitre = $td->getChapitre();
            if ($chapitre) {
                $sync = $driveSyncService->syncChapter($chapitre);
                $this->addDriveSyncFlash($sync);
            }

            $this->addFlash('success', 'TD ajoute avec succes !');

            $linkedChapitreId = $td->getChapitre()?->getId();
            if ($linkedChapitreId) {
                return $this->redirectToRoute('app_td_index', ['chapitre' => $linkedChapitreId], Response::HTTP_SEE_OTHER);
            }

            return $this->redirectToRoute('app_td_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('td/new.html.twig', [
            'td' => $td,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/chapter/{id}/download-all', name: 'app_td_download_all', methods: ['GET'])]
    public function downloadAllByChapter(\App\Entity\Chapitre $chapitre, TDRepository $tdRepository): Response
    {
        $tds = $tdRepository->findBy(['chapitre' => $chapitre], ['dateCreation' => 'ASC']);
        if ($tds === []) {
            $this->addFlash('warning', 'Aucun fichier TD disponible pour ce chapitre.');
            return $this->redirectToRoute('app_td_index', ['chapitre' => $chapitre->getId()]);
        }

        if (!class_exists(\ZipArchive::class)) {
            $this->addFlash('error', 'Extension ZIP non disponible sur le serveur.');
            return $this->redirectToRoute('app_td_index', ['chapitre' => $chapitre->getId()]);
        }

        $tmpDir = $this->getParameter('kernel.project_dir') . '/var/tmp';
        if (!is_dir($tmpDir)) {
            mkdir($tmpDir, 0775, true);
        }

        $zipName = sprintf(
            'TD-Chapitre-%s-%s.zip',
            (string) $chapitre->getId(),
            (new \DateTimeImmutable())->format('YmdHis')
        );
        $zipPath = $tmpDir . '/' . $zipName;

        $zip = new \ZipArchive();
        $openResult = $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        if ($openResult !== true) {
            $this->addFlash('error', 'Impossible de generer l archive ZIP.');
            return $this->redirectToRoute('app_td_index', ['chapitre' => $chapitre->getId()]);
        }

        $added = 0;
        foreach ($tds as $td) {
            $fileName = (string) ($td->getFichier() ?? '');
            if ($fileName === '') {
                continue;
            }

            $sourcePath = $this->getParameter('kernel.project_dir') . '/public/uploads/td/' . $fileName;
            if (!is_file($sourcePath)) {
                continue;
            }

            $ext = strtolower((string) pathinfo($fileName, PATHINFO_EXTENSION));
            $safeTitle = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $td->getTitre()) ?: 'TD';
            $entryName = sprintf('TD_%s_%s.%s', (string) $td->getId(), $safeTitle, $ext ?: 'bin');
            $zip->addFile($sourcePath, $entryName);
            $added++;
        }

        $zip->close();

        if ($added === 0) {
            @unlink($zipPath);
            $this->addFlash('warning', 'Aucun fichier TD telechargeable trouve pour ce chapitre.');
            return $this->redirectToRoute('app_td_index', ['chapitre' => $chapitre->getId()]);
        }

        $response = new BinaryFileResponse($zipPath);
        $response->headers->set('Content-Type', 'application/zip');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $zipName);
        $response->deleteFileAfterSend(true);

        return $response;
    }

    #[Route('/{id}/drive/resync', name: 'app_td_drive_resync', methods: ['POST'])]
    public function driveResync(TD $td, Request $request, GoogleDriveCourseSyncService $driveSyncService): Response
    {
        if (!$this->isGranted('ROLE_ADMIN') && !$this->isGranted('ROLE_TEACHER')) {
            throw $this->createAccessDeniedException();
        }

        if ($this->isCsrfTokenValid('drive_resync_td_' . $td->getId(), (string) $request->request->get('_token'))) {
            $fileName = (string) ($td->getFichier() ?? '');
            if ($fileName === '') {
                $this->addFlash('warning', 'Aucun fichier TD a synchroniser.');
            } else {
                $localPath = $this->getParameter('kernel.project_dir') . '/public/uploads/td/' . $fileName;
                if (!is_file($localPath)) {
                    $this->addFlash('warning', 'Fichier TD introuvable sur le serveur.');
                } else {
                    $sync = $driveSyncService->syncTdFile($td, $localPath);
                    $this->addDriveSyncFlash($sync, 'success');
                }
            }
        }

        $chapitreId = $td->getChapitre()?->getId();
        if ($chapitreId) {
            return $this->redirectToRoute('app_td_index', ['chapitre' => $chapitreId], Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('app_td_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}', name: 'app_td_show', methods: ['GET'])]
    public function show(TD $td): Response
    {
        $extractedFiles = [];
        $filename = (string) ($td->getFichier() ?? '');
        if ($filename !== '' && $this->isZipFileName($filename)) {
            $extractDir = $this->ensureTdZipExtracted($filename);
            if ($extractDir !== null) {
                $extractedFiles = $this->buildExtractedFileList($extractDir);
            }
        }

        return $this->render('td/show.html.twig', [
            'td' => $td,
            'extracted_files' => $extractedFiles,
        ]);
    }

    #[Route('/{id}/download', name: 'app_td_download', methods: ['GET'])]
    public function download(TD $td): Response
    {
        $filename = (string) ($td->getFichier() ?? '');
        if ($filename === '') {
            $this->addFlash('warning', 'Aucun fichier associe a ce TD.');
            return $this->redirectToRoute('app_td_show', ['id' => $td->getId()]);
        }

        $path = $this->getParameter('kernel.project_dir') . '/public/uploads/td/' . $filename;
        if (!is_file($path)) {
            $this->addFlash('warning', 'Fichier introuvable sur le serveur.');
            return $this->redirectToRoute('app_td_show', ['id' => $td->getId()]);
        }

        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', $this->guessMimeTypeByExtension($filename));
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $filename);
        return $response;
    }

    #[Route('/{id}/edit', name: 'app_td_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        TD $td,
        EntityManagerInterface $entityManager
        ,
        GoogleDriveCourseSyncService $driveSyncService
    ): Response {
        $form = $this->createForm(TDType::class, $td);
        $form->handleRequest($request);

        if ($td->getChapitre() && $td->getChapitre()->getCours()) {
            $td->setCours($td->getChapitre()->getCours());
        }
        if ($td->getCours()) {
            $td->setNiveau($td->getCours()->getNiveau());
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $uploadedFile = $form->get('fichier')->getData();
            if ($uploadedFile instanceof UploadedFile) {
                if (!$this->handleFileUpload($uploadedFile, $td)) {
                    return $this->render('td/edit.html.twig', [
                        'td' => $td,
                        'form' => $form->createView(),
                    ]);
                }
            }

            $entityManager->flush();

            $chapitre = $td->getChapitre();
            if ($chapitre) {
                $sync = $driveSyncService->syncChapter($chapitre);
                $this->addDriveSyncFlash($sync);
            }

            $this->addFlash('success', 'TD modifie avec succes !');

            return $this->redirectToRoute('app_td_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('td/edit.html.twig', [
            'td' => $td,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}', name: 'app_td_delete', methods: ['POST'])]
    public function delete(Request $request, TD $td, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete' . $td->getId(), $request->request->get('_token'))) {
            $entityManager->remove($td);
            $entityManager->flush();
            $this->addFlash('success', 'TD supprime avec succes !');
        }

        return $this->redirectToRoute('app_td_index', [], Response::HTTP_SEE_OTHER);
    }

    private function handleFileUpload(UploadedFile $uploadedFile, TD $td): bool
    {
        $originalFilename = pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME);
        $extension = strtolower((string) $uploadedFile->getClientOriginalExtension());

        if ($extension === 'zip') {
            if (!class_exists(\ZipArchive::class)) {
                $this->addFlash('error', 'Extension ZIP non disponible sur le serveur.');
                return false;
            }

            if (!$this->isZipArchiveValid($uploadedFile->getPathname())) {
                $this->addFlash('error', 'Le fichier ZIP est invalide ou corrompu.');
                return false;
            }
        }

        $newFilename = $originalFilename . '-' . uniqid() . '.' . $extension;
        $targetDir = $this->getParameter('kernel.project_dir') . '/public/uploads/td';

        try {
            if (!is_dir($targetDir)) {
                mkdir($targetDir, 0775, true);
            }
            $uploadedFile->move($targetDir, $newFilename);
            $td->setFichier($newFilename);
            if ($extension === 'zip') {
                $this->ensureTdZipExtracted($newFilename);
            }

            return true;
        } catch (\Throwable $e) {
            $this->addFlash('error', 'Erreur lors du telechargement du fichier.');
            return false;
        }
    }

    private function isZipFileName(string $filename): bool
    {
        return strtolower((string) pathinfo($filename, PATHINFO_EXTENSION)) === 'zip';
    }

    private function isZipArchiveValid(string $zipPath): bool
    {
        $zip = new \ZipArchive();
        $result = $zip->open($zipPath, \ZipArchive::CHECKCONS);
        if ($result !== true || $zip->numFiles < 1) {
            if ($result === true) {
                $zip->close();
            }
            return false;
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = (string) $zip->getNameIndex($i);
            if ($entryName === '' || str_ends_with(str_replace('\\', '/', $entryName), '/')) {
                continue;
            }

            $stream = $zip->getStream($entryName);
            if (!is_resource($stream)) {
                $zip->close();
                return false;
            }

            while (!feof($stream)) {
                $chunk = fread($stream, 8192);
                if ($chunk === false) {
                    fclose($stream);
                    $zip->close();
                    return false;
                }
            }

            fclose($stream);
        }

        $zip->close();
        return true;
    }

    private function ensureTdZipExtracted(string $filename): ?string
    {
        $zipPath = $this->getParameter('kernel.project_dir') . '/public/uploads/td/' . $filename;
        if (!is_file($zipPath) || !class_exists(\ZipArchive::class)) {
            return null;
        }

        $extractDir = $this->getParameter('kernel.project_dir') . '/public/uploads/td/extracted/' . pathinfo($filename, PATHINFO_FILENAME);
        if (!is_dir($extractDir)) {
            mkdir($extractDir, 0775, true);
        }

        $hasContent = (bool) glob($extractDir . '/*');
        if ($hasContent) {
            return $extractDir;
        }

        $zip = new \ZipArchive();
        $openResult = $zip->open($zipPath);
        if ($openResult !== true) {
            return null;
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = (string) $zip->getNameIndex($i);
            if ($entryName === '' || str_contains($entryName, "\0")) {
                continue;
            }

            $entryName = str_replace('\\', '/', $entryName);
            if (str_starts_with($entryName, '/') || str_contains($entryName, '../')) {
                continue;
            }

            $targetPath = $extractDir . '/' . $entryName;
            $targetDir = dirname($targetPath);
            if (!is_dir($targetDir)) {
                mkdir($targetDir, 0775, true);
            }

            if (str_ends_with($entryName, '/')) {
                if (!is_dir($targetPath)) {
                    mkdir($targetPath, 0775, true);
                }
                continue;
            }

            $stream = $zip->getStream($entryName);
            if (!is_resource($stream)) {
                continue;
            }

            $out = fopen($targetPath, 'wb');
            if (!is_resource($out)) {
                fclose($stream);
                continue;
            }

            while (!feof($stream)) {
                $chunk = fread($stream, 8192);
                if ($chunk === false) {
                    break;
                }
                fwrite($out, $chunk);
            }

            fclose($stream);
            fclose($out);
        }

        $zip->close();

        return $extractDir;
    }

    /**
     * @return array<int, array{label:string,path:string}>
     */
    private function buildExtractedFileList(string $extractDir): array
    {
        $files = [];
        if (!is_dir($extractDir)) {
            return $files;
        }

        $basePublicDir = $this->getParameter('kernel.project_dir') . '/public/';
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($extractDir, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }

            $absolutePath = $fileInfo->getPathname();
            if (!str_starts_with($absolutePath, $basePublicDir)) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($absolutePath, strlen($basePublicDir)));
            $files[] = [
                'label' => str_replace('\\', '/', substr($absolutePath, strlen($extractDir) + 1)),
                'path' => $relative,
            ];
        }

        usort($files, static fn (array $a, array $b): int => $a['label'] <=> $b['label']);

        return $files;
    }

    private function guessMimeTypeByExtension(string $filename): string
    {
        $extension = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));

        return match ($extension) {
            'pdf' => 'application/pdf',
            'zip' => 'application/zip',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'txt' => 'text/plain',
            'csv' => 'text/csv',
            'json' => 'application/json',
            'xml' => 'application/xml',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'mp4' => 'video/mp4',
            default => 'application/octet-stream',
        };
    }

    /**
     * @param array{ok:bool,message:string} $sync
     */
    private function addDriveSyncFlash(array $sync, string $successType = 'info'): void
    {
        $message = (string) ($sync['message'] ?? '');
        $isNotConfigured = str_contains(mb_strtolower($message), 'non connecte');
        $type = ($sync['ok'] ?? false) ? $successType : ($isNotConfigured ? 'info' : 'warning');
        $this->addFlash($type, 'Google Drive: ' . $message);
    }
}
