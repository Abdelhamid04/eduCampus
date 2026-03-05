<?php

namespace App\Service;

use App\Entity\Chapitre;
use App\Entity\Cours;
use App\Entity\TD;
use App\Entity\VideoExplicative;
use App\Repository\TDRepository;
use App\Repository\VideoExplicativeRepository;

final class GoogleDriveCourseSyncService
{
    public function __construct(
        private readonly GoogleDriveService $googleDriveService,
        private readonly TDRepository $tdRepository,
        private readonly VideoExplicativeRepository $videoRepository,
        private readonly ?string $rootFolderId = null,
    ) {
    }

    /**
     * @return array{ok:bool,message:string}
     */
    public function ensureCourseStructure(Cours $cours): array
    {
        if (!$this->googleDriveService->isAuthenticated()) {
            return [
                'ok' => false,
                'message' => 'Google Drive non connecte. Lance /connect/google pour activer la synchronisation.',
            ];
        }

        try {
            $courseFolderId = $this->getCourseFolderId($cours);
            foreach ($cours->getChapitres() as $chapitre) {
                $this->getChapterFolderId($chapitre);
            }

            return ['ok' => true, 'message' => 'Structure Google Drive du cours initialisee.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Erreur Google Drive: ' . $e->getMessage()];
        }
    }

    /**
     * @return array{ok:bool,message:string,link:?string}
     */
    public function syncFullCourse(Cours $cours): array
    {
        if (!$this->googleDriveService->isAuthenticated()) {
            return [
                'ok' => false,
                'message' => 'Google Drive non connecte.',
                'link' => null,
            ];
        }

        try {
            $courseFolderId = $this->getCourseFolderId($cours);

            $chapSync = 0;
            foreach ($cours->getChapitres() as $chapitre) {
                $this->getChapterFolderId($chapitre);

                $fileName = $chapitre->getFichierC();
                if (!$fileName) {
                    continue;
                }
                $localPath = dirname(__DIR__, 2) . '/public/uploads/chapitres/' . $fileName;
                if (!is_file($localPath)) {
                    continue;
                }
                $result = $this->syncChapitreFile($chapitre, $localPath);
                if ($result['ok']) {
                    $chapSync++;
                }
            }

            $tdSync = 0;
            $videoSync = 0;
            foreach ($cours->getChapitres() as $chapitre) {
                foreach ($this->tdRepository->findBy(['chapitre' => $chapitre]) as $td) {
                    $fileName = $td->getFichier();
                    if (!$fileName) {
                        continue;
                    }
                    $localPath = dirname(__DIR__, 2) . '/public/uploads/td/' . $fileName;
                    if (!is_file($localPath)) {
                        continue;
                    }
                    $result = $this->syncTdFile($td, $localPath);
                    if ($result['ok']) {
                        $tdSync++;
                    }
                }

                foreach ($this->videoRepository->findBy(['chapitre' => $chapitre]) as $video) {
                    $videoFile = $video->getVideoFile();
                    if ($videoFile) {
                        $videoPath = dirname(__DIR__, 2) . '/public/uploads/videos/' . $videoFile;
                        if (is_file($videoPath)) {
                            $result = $this->syncVideoFile($video, $videoPath);
                            if ($result['ok']) {
                                $videoSync++;
                            }
                            continue;
                        }
                    }

                    $result = $this->syncVideoMetadata($video);
                    if ($result['ok']) {
                        $videoSync++;
                    }
                }
            }

            $link = 'https://drive.google.com/drive/folders/' . $courseFolderId;
            $message = sprintf(
                'Sync Drive terminee. Chapitres: %d, TD: %d, Videos: %d.',
                $chapSync,
                $tdSync,
                $videoSync
            );

            return ['ok' => true, 'message' => $message, 'link' => $link];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Erreur sync cours: ' . $e->getMessage(), 'link' => null];
        }
    }

    public function getCourseDriveLink(Cours $cours): ?string
    {
        if (!$this->googleDriveService->isAuthenticated()) {
            return null;
        }

        try {
            return 'https://drive.google.com/drive/folders/' . $this->getCourseFolderId($cours);
        } catch (\Throwable) {
            return null;
        }
    }

    public function getChapterDriveLink(Chapitre $chapitre): ?string
    {
        if (!$this->googleDriveService->isAuthenticated()) {
            return null;
        }

        try {
            return 'https://drive.google.com/drive/folders/' . $this->getChapterFolderId($chapitre);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{ok:bool,message:string,link:?string}
     */
    public function syncChapter(Chapitre $chapitre): array
    {
        if (!$this->googleDriveService->isAuthenticated()) {
            return [
                'ok' => false,
                'message' => 'Google Drive non connecte.',
                'link' => null,
            ];
        }

        try {
            $chapterFolderId = $this->getChapterFolderId($chapitre);
            $this->getChapterTdFolderId($chapitre);
            $this->getChapterVideoFolderId($chapitre);
            $chapterLink = 'https://drive.google.com/drive/folders/' . $chapterFolderId;

            $chapSync = 0;
            $tdSync = 0;
            $videoSync = 0;

            $chapFile = $chapitre->getFichierC();
            if ($chapFile) {
                $chapPath = dirname(__DIR__, 2) . '/public/uploads/chapitres/' . $chapFile;
                if (is_file($chapPath)) {
                    $res = $this->syncChapitreFile($chapitre, $chapPath);
                    if ($res['ok']) {
                        $chapSync++;
                    }
                }
            }

            foreach ($this->tdRepository->findBy(['chapitre' => $chapitre]) as $td) {
                $tdFile = $td->getFichier();
                if (!$tdFile) {
                    continue;
                }

                $tdPath = dirname(__DIR__, 2) . '/public/uploads/td/' . $tdFile;
                if (!is_file($tdPath)) {
                    continue;
                }

                $res = $this->syncTdFile($td, $tdPath);
                if ($res['ok']) {
                    $tdSync++;
                }
            }

            foreach ($this->videoRepository->findBy(['chapitre' => $chapitre]) as $video) {
                $videoFile = $video->getVideoFile();
                if ($videoFile) {
                    $videoPath = dirname(__DIR__, 2) . '/public/uploads/videos/' . $videoFile;
                    if (is_file($videoPath)) {
                        $res = $this->syncVideoFile($video, $videoPath);
                        if ($res['ok']) {
                            $videoSync++;
                        }
                        continue;
                    }
                }

                $res = $this->syncVideoMetadata($video);
                if ($res['ok']) {
                    $videoSync++;
                }
            }

            return [
                'ok' => true,
                'message' => sprintf(
                    'Sync chapitre terminee. Chapitre: %d, TD: %d, Videos: %d.',
                    $chapSync,
                    $tdSync,
                    $videoSync
                ),
                'link' => $chapterLink,
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Erreur sync chapitre: ' . $e->getMessage(), 'link' => null];
        }
    }

    /**
     * @return array{ok:bool,message:string,link:?string}
     */
    public function grantStudentAccess(Cours $cours): array
    {
        if (!$this->googleDriveService->isAuthenticated()) {
            return [
                'ok' => false,
                'message' => 'Google Drive non connecte.',
                'link' => null,
            ];
        }

        try {
            $courseFolderId = $this->getCourseFolderId($cours);
            $this->googleDriveService->makeFilePublicRead($courseFolderId);
            $link = 'https://drive.google.com/drive/folders/' . $courseFolderId;

            return [
                'ok' => true,
                'message' => 'Acces Google Drive accorde aux etudiants.',
                'link' => $link,
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Erreur partage Drive: ' . $e->getMessage(), 'link' => null];
        }
    }

    /**
     * @return array{ok:bool,message:string,link:?string}
     */
    public function revokeStudentAccess(Cours $cours): array
    {
        if (!$this->googleDriveService->isAuthenticated()) {
            return [
                'ok' => false,
                'message' => 'Google Drive non connecte.',
                'link' => null,
            ];
        }

        try {
            $courseFolderId = $this->getCourseFolderId($cours);
            $this->googleDriveService->removeAnyoneReadAccess($courseFolderId);
            $link = 'https://drive.google.com/drive/folders/' . $courseFolderId;

            return [
                'ok' => true,
                'message' => 'Acces Google Drive etudiants refuse.',
                'link' => $link,
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Erreur retrait acces Drive: ' . $e->getMessage(), 'link' => null];
        }
    }

    /**
     * @return array{ok:bool,message:string,link:?string}
     */
    public function syncChapitreFile(Chapitre $chapitre, string $localPath): array
    {
        if (!$this->googleDriveService->isAuthenticated()) {
            return [
                'ok' => false,
                'message' => 'Google Drive non connecte. Fichier local conserve uniquement.',
                'link' => null,
            ];
        }

        if (!is_file($localPath)) {
            return [
                'ok' => false,
                'message' => sprintf('Fichier chapitre introuvable: %s', $localPath),
                'link' => null,
            ];
        }

        if ($this->isZipPath($localPath) && !$this->isValidZipPath($localPath)) {
            return [
                'ok' => false,
                'message' => sprintf('Fichier ZIP chapitre invalide: %s', basename($localPath)),
                'link' => null,
            ];
        }

        try {
            $chapterFolderId = $this->getChapterFolderId($chapitre);

            $fileName = sprintf(
                'Chapitre_%s_%s.%s',
                (string) ($chapitre->getId() ?? 'new'),
                $this->sanitizeName((string) $chapitre->getTitre()),
                pathinfo($localPath, PATHINFO_EXTENSION) ?: 'bin'
            );

            $existingId = $this->googleDriveService->findFileIdByName($fileName, $chapterFolderId);
            if ($existingId) {
                $this->googleDriveService->deleteFile($existingId);
            }

            $fileId = $this->googleDriveService->uploadFile($localPath, $fileName, null, $chapterFolderId);
            $this->googleDriveService->makeFilePublicRead($fileId);
            $link = $this->googleDriveService->getFileWebViewLink($fileId);

            $extractedCount = 0;
            if ($this->isZipPath($localPath)) {
                $extractedCount = $this->syncZipExtractedContentToDrive(
                    $localPath,
                    $chapterFolderId,
                    sprintf('Extracted_Chapitre_%s', (string) ($chapitre->getId() ?? 'new'))
                );
            }

            $message = $extractedCount > 0
                ? sprintf('Chapitre synchronise sur Google Drive (%d fichiers extraits).', $extractedCount)
                : 'Chapitre synchronise sur Google Drive.';

            return ['ok' => true, 'message' => $message, 'link' => $link];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Erreur sync chapitre: ' . $e->getMessage(), 'link' => null];
        }
    }

    /**
     * @return array{ok:bool,message:string,link:?string}
     */
    public function syncTdFile(TD $td, string $localPath): array
    {
        if (!$this->googleDriveService->isAuthenticated()) {
            return [
                'ok' => false,
                'message' => 'Google Drive non connecte. Fichier local conserve uniquement.',
                'link' => null,
            ];
        }

        if (!is_file($localPath)) {
            return [
                'ok' => false,
                'message' => sprintf('Fichier TD introuvable: %s', $localPath),
                'link' => null,
            ];
        }

        if ($this->isZipPath($localPath) && !$this->isValidZipPath($localPath)) {
            return [
                'ok' => false,
                'message' => sprintf('Fichier ZIP TD invalide: %s', basename($localPath)),
                'link' => null,
            ];
        }

        try {
            $tdFolderId = $this->getChapterTdFolderId($td->getChapitre());

            $fileName = sprintf(
                'TD_%s_%s.%s',
                (string) ($td->getId() ?? 'new'),
                $this->sanitizeName((string) $td->getTitre()),
                pathinfo($localPath, PATHINFO_EXTENSION) ?: 'bin'
            );

            $existingId = $this->googleDriveService->findFileIdByName($fileName, $tdFolderId);
            if ($existingId) {
                $this->googleDriveService->deleteFile($existingId);
            }

            $fileId = $this->googleDriveService->uploadFile($localPath, $fileName, null, $tdFolderId);
            $this->googleDriveService->makeFilePublicRead($fileId);
            $link = $this->googleDriveService->getFileWebViewLink($fileId);

            $extractedCount = 0;
            if ($this->isZipPath($localPath)) {
                $extractedCount = $this->syncZipExtractedContentToDrive(
                    $localPath,
                    $tdFolderId,
                    sprintf('Extracted_TD_%s', (string) ($td->getId() ?? 'new'))
                );
            }

            $message = $extractedCount > 0
                ? sprintf('TD synchronise sur Google Drive (%d fichiers extraits).', $extractedCount)
                : 'TD synchronise sur Google Drive.';

            return ['ok' => true, 'message' => $message, 'link' => $link];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Erreur sync TD: ' . $e->getMessage(), 'link' => null];
        }
    }

    /**
     * @return array{ok:bool,message:string,link:?string}
     */
    public function syncVideoMetadata(VideoExplicative $video): array
    {
        if (!$this->googleDriveService->isAuthenticated()) {
            return [
                'ok' => false,
                'message' => 'Google Drive non connecte. Video en base locale uniquement.',
                'link' => null,
            ];
        }

        try {
            $videoFolderId = $this->getChapterVideoFolderId($video->getChapitre());

            $content = sprintf(
                "Titre: %s\nCours: %s\nChapitre: %s\nURL: %s\nDescription: %s\nDate: %s\n",
                (string) $video->getTitre(),
                (string) ($video->getCours()?->getTitre() ?? ''),
                (string) ($video->getChapitre()?->getTitre() ?? ''),
                (string) ($video->getUrlVideo() ?? ''),
                (string) ($video->getDescription() ?? ''),
                (new \DateTimeImmutable())->format(DATE_ATOM)
            );

            $fileName = sprintf(
                'Video_%s_%s.txt',
                (string) ($video->getId() ?? 'new'),
                $this->sanitizeName((string) $video->getTitre())
            );

            $existingId = $this->googleDriveService->findFileIdByName($fileName, $videoFolderId);
            if ($existingId) {
                $this->googleDriveService->deleteFile($existingId);
            }

            $fileId = $this->googleDriveService->uploadContent($content, $fileName, 'text/plain', $videoFolderId);
            $this->googleDriveService->makeFilePublicRead($fileId);
            $link = $this->googleDriveService->getFileWebViewLink($fileId);

            return ['ok' => true, 'message' => 'Reference video synchronisee sur Google Drive.', 'link' => $link];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Erreur sync video: ' . $e->getMessage(), 'link' => null];
        }
    }

    /**
     * @return array{ok:bool,message:string,link:?string}
     */
    public function syncVideoFile(VideoExplicative $video, string $localPath): array
    {
        if (!$this->googleDriveService->isAuthenticated()) {
            return [
                'ok' => false,
                'message' => 'Google Drive non connecte. Video locale uniquement.',
                'link' => null,
            ];
        }

        if (!is_file($localPath)) {
            return [
                'ok' => false,
                'message' => sprintf('Fichier video introuvable: %s', $localPath),
                'link' => null,
            ];
        }

        try {
            $videoFolderId = $this->getChapterVideoFolderId($video->getChapitre());

            $fileName = sprintf(
                'Video_%s_%s.%s',
                (string) ($video->getId() ?? 'new'),
                $this->sanitizeName((string) $video->getTitre()),
                pathinfo($localPath, PATHINFO_EXTENSION) ?: 'bin'
            );

            $existingId = $this->googleDriveService->findFileIdByName($fileName, $videoFolderId);
            if ($existingId) {
                $this->googleDriveService->deleteFile($existingId);
            }

            $fileId = $this->googleDriveService->uploadFile($localPath, $fileName, null, $videoFolderId);
            $this->googleDriveService->makeFilePublicRead($fileId);
            $link = $this->googleDriveService->getFileWebViewLink($fileId);

            return ['ok' => true, 'message' => 'Video synchronisee sur Google Drive.', 'link' => $link];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Erreur sync video fichier: ' . $e->getMessage(), 'link' => null];
        }
    }

    private function getCourseFolderId(?Cours $cours): string
    {
        if (!$cours) {
            throw new \RuntimeException('Cours manquant pour la synchronisation Google Drive.');
        }

        $rootId = trim((string) ($this->rootFolderId ?? ''));
        if ($rootId === '') {
            $rootId = $this->googleDriveService->createFolderIfNotExists('EduCompus');
        }

        $courseFolderName = sprintf(
            'Cours_%s_%s',
            (string) ($cours->getId() ?? 'new'),
            $this->sanitizeName((string) $cours->getTitre())
        );

        return $this->googleDriveService->createFolderIfNotExists($courseFolderName, $rootId);
    }

    private function getChapterFolderId(?Chapitre $chapitre): string
    {
        if (!$chapitre) {
            throw new \RuntimeException('Chapitre manquant pour la synchronisation Google Drive.');
        }

        $courseFolderId = $this->getCourseFolderId($chapitre->getCours());

        $chapterFolderName = sprintf(
            'Chapitre_%s_%s',
            (string) ($chapitre->getId() ?? 'new'),
            $this->sanitizeName((string) $chapitre->getTitre())
        );

        return $this->googleDriveService->createFolderIfNotExists($chapterFolderName, $courseFolderId);
    }

    private function getChapterTdFolderId(?Chapitre $chapitre): string
    {
        $chapterFolderId = $this->getChapterFolderId($chapitre);

        return $this->googleDriveService->createFolderIfNotExists('TD', $chapterFolderId);
    }

    private function getChapterVideoFolderId(?Chapitre $chapitre): string
    {
        $chapterFolderId = $this->getChapterFolderId($chapitre);

        return $this->googleDriveService->createFolderIfNotExists('Videos', $chapterFolderId);
    }

    private function sanitizeName(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return 'SansNom';
        }

        $sanitized = preg_replace('/[^A-Za-z0-9_-]+/', '_', $value);

        return $sanitized !== null && $sanitized !== '' ? $sanitized : 'SansNom';
    }

    private function isZipPath(string $path): bool
    {
        return strtolower((string) pathinfo($path, PATHINFO_EXTENSION)) === 'zip';
    }

    private function isValidZipPath(string $path): bool
    {
        if (!class_exists(\ZipArchive::class) || !is_file($path)) {
            return false;
        }

        $zip = new \ZipArchive();
        $openResult = $zip->open($path, \ZipArchive::CHECKCONS);
        if ($openResult !== true || $zip->numFiles < 1) {
            if ($openResult === true) {
                $zip->close();
            }
            return false;
        }

        $isValid = true;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = (string) $zip->getNameIndex($i);
            if ($entryName === '' || str_ends_with(str_replace('\\', '/', $entryName), '/')) {
                continue;
            }

            $stream = $zip->getStream($entryName);
            if (!is_resource($stream)) {
                $isValid = false;
                break;
            }

            while (!feof($stream)) {
                $chunk = fread($stream, 8192);
                if ($chunk === false) {
                    $isValid = false;
                    break 2;
                }
            }

            fclose($stream);
        }

        $zip->close();

        return $isValid;
    }

    private function sanitizeDriveFileName(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return 'Fichier';
        }

        $sanitized = preg_replace('/[^A-Za-z0-9._-]+/', '_', $value);

        return $sanitized !== null && $sanitized !== '' ? $sanitized : 'Fichier';
    }

    private function syncZipExtractedContentToDrive(string $zipPath, string $parentFolderId, string $extractedFolderName): int
    {
        if (!class_exists(\ZipArchive::class) || !is_file($zipPath)) {
            return 0;
        }

        $zip = new \ZipArchive();
        $openResult = $zip->open($zipPath);
        if ($openResult !== true) {
            return 0;
        }

        $rootExtractedFolderId = $this->googleDriveService->createFolderIfNotExists(
            $this->sanitizeName($extractedFolderName),
            $parentFolderId
        );

        $uploadedCount = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = (string) $zip->getNameIndex($i);
            if ($entryName === '' || str_contains($entryName, "\0")) {
                continue;
            }

            $entryName = str_replace('\\', '/', $entryName);
            if (str_starts_with($entryName, '/') || str_contains($entryName, '../') || str_ends_with($entryName, '/')) {
                continue;
            }

            $parts = array_values(array_filter(explode('/', $entryName), static fn (string $part): bool => $part !== ''));
            if ($parts === []) {
                continue;
            }

            $fileName = $this->sanitizeDriveFileName((string) array_pop($parts));
            if ($fileName === '') {
                continue;
            }

            $currentFolderId = $rootExtractedFolderId;
            foreach ($parts as $folderPart) {
                $currentFolderId = $this->googleDriveService->createFolderIfNotExists(
                    $this->sanitizeName($folderPart),
                    $currentFolderId
                );
            }

            $stream = $zip->getStream($entryName);
            if (!is_resource($stream)) {
                continue;
            }

            $tmpPath = tempnam(sys_get_temp_dir(), 'edu_zip_');
            if ($tmpPath === false) {
                fclose($stream);
                continue;
            }

            $tmpHandle = fopen($tmpPath, 'wb');
            if (!is_resource($tmpHandle)) {
                fclose($stream);
                @unlink($tmpPath);
                continue;
            }

            while (!feof($stream)) {
                $chunk = fread($stream, 8192);
                if ($chunk === false) {
                    break;
                }
                fwrite($tmpHandle, $chunk);
            }

            fclose($tmpHandle);
            fclose($stream);

            try {
                $existingId = $this->googleDriveService->findFileIdByName($fileName, $currentFolderId);
                if ($existingId) {
                    $this->googleDriveService->deleteFile($existingId);
                }

                $uploadedId = $this->googleDriveService->uploadFile($tmpPath, $fileName, null, $currentFolderId);
                $this->googleDriveService->makeFilePublicRead($uploadedId);
                $uploadedCount++;
            } catch (\Throwable) {
                // Ignore one file failure and continue with other entries.
            } finally {
                @unlink($tmpPath);
            }
        }

        $zip->close();

        return $uploadedCount;
    }
}

