<?php

namespace App\Service;

use GuzzleHttp\Client as GuzzleClient;
use Google\Client;
use Psr\Log\LoggerInterface;
use Google\Http\MediaFileUpload;
use Google\Service\Drive;
use Google\Service\Drive\DriveFile;
use Google\Service\Drive\Permission;

final class GoogleDriveService
{
    private ?Client $client = null;
    private ?Drive $drive = null;

    public function __construct(
        private readonly string $credentialsPath,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function isAuthenticated(): bool
    {
        // If credentials file is not present, treat as not authenticated
        try {
            $credentialsPath = $this->resolveCredentialsPath($this->credentialsPath);
            if ($credentialsPath === '' || !is_file($credentialsPath)) {
                return false;
            }

            $client = $this->getClient();
            // Service accounts are authenticated server-to-server via JWT assertion.
            return (bool) $client->getAccessToken();
        } catch (\Throwable $e) {
            // Do not throw during an authentication check — caller should handle unauthenticated state.
            return false;
        }
    }

    /**
     * Upload a file to Google Drive.
     *
     * @return string Created file ID
     */
    public function uploadFile(
        string $localPath,
        string $remoteName,
        ?string $mimeType = null,
        ?string $folderId = null,
    ): string {
        if (!is_file($localPath)) {
            throw new \RuntimeException(sprintf('Local file not found: "%s".', $localPath));
        }

        $metadata = new DriveFile(['name' => $remoteName]);
        if ($folderId) {
            $metadata->setParents([$folderId]);
        }

        $resolvedMimeType = $mimeType ?? $this->detectMimeTypeFromPath($localPath);
        $fileSize = filesize($localPath);
        if ($fileSize === false || $fileSize < 0) {
            throw new \RuntimeException(sprintf('Unable to get local file size before upload: "%s".', $localPath));
        }

        $client = $this->getClient();
        $drive = $this->getDrive();
        $sharedDriveId = $this->readEnv('GOOGLE_SHARED_DRIVE_ID');
        $useSharedDrive = $this->isSharedDriveEnabled() && $sharedDriveId;
        if ($useSharedDrive && $this->logger) {
            $this->logger->debug('GoogleDriveService: uploadFile using shared drive', ['driveId' => $sharedDriveId]);
        }
        $chunkSize = 256 * 1024; // 256 KB

        $client->setDefer(true);
        try {
            $createOptions = ['fields' => 'id'];
            if ($useSharedDrive) {
                $createOptions['supportsAllDrives'] = true;
                $createOptions['driveId'] = $sharedDriveId;
            }
            $request = $drive->files->create($metadata, $createOptions);
            $media = new MediaFileUpload(
                $client,
                $request,
                $resolvedMimeType,
                null,
                true,
                $chunkSize
            );
            $media->setFileSize($fileSize);

            $handle = fopen($localPath, 'rb');
            if (!is_resource($handle)) {
                throw new \RuntimeException(sprintf('Unable to open local file for upload: "%s".', $localPath));
            }

            $status = null;
            while (!feof($handle)) {
                $chunk = fread($handle, $chunkSize);
                if ($chunk === false) {
                    fclose($handle);
                    throw new \RuntimeException(sprintf('Error while reading local file for upload: "%s".', $localPath));
                }
                if ($chunk === '') {
                    continue;
                }
                $status = $media->nextChunk($chunk);
            }
            fclose($handle);

            if (!is_object($status) || !isset($status->id)) {
                throw new \RuntimeException(sprintf('Upload failed for file: "%s".', $remoteName));
            }

            return (string) $status->id;
        } finally {
            $client->setDefer(false);
        }
    }

    /**
     * Upload raw content to Google Drive as a file.
     *
     * @return string Created file ID
     */
    public function uploadContent(
        string $content,
        string $remoteName,
        string $mimeType = 'text/plain',
        ?string $folderId = null,
    ): string {
        $metadata = new DriveFile(['name' => $remoteName]);
        if ($folderId) {
            $metadata->setParents([$folderId]);
        }

        $createOptions = [
            'data' => $content,
            'mimeType' => $mimeType,
            'uploadType' => 'multipart',
            'fields' => 'id',
        ];
        $sharedDriveId = $this->readEnv('GOOGLE_SHARED_DRIVE_ID');
        $useSharedDrive = $this->isSharedDriveEnabled() && $sharedDriveId;
        if ($useSharedDrive && $this->logger) {
            $this->logger->debug('GoogleDriveService: uploadContent using shared drive', ['driveId' => $sharedDriveId]);
        }
        if ($useSharedDrive) {
            $createOptions['supportsAllDrives'] = true;
            $createOptions['driveId'] = $sharedDriveId;
        }

        $file = $this->getDrive()->files->create($metadata, $createOptions);

        return (string) $file->id;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listFiles(int $pageSize = 20, ?string $query = null): array
    {
        $params = [
            'pageSize' => $pageSize,
            'fields' => 'files(id,name,mimeType,webViewLink,createdTime)',
            'orderBy' => 'createdTime desc',
        ];

        if ($query) {
            $params['q'] = $query;
        }

        $sharedDriveId = $this->readEnv('GOOGLE_SHARED_DRIVE_ID');
        $useSharedDrive = $this->isSharedDriveEnabled() && $sharedDriveId;
        if ($useSharedDrive && $this->logger) {
            $this->logger->debug('GoogleDriveService: listFiles using shared drive', ['driveId' => $sharedDriveId]);
        }
        if ($useSharedDrive) {
            $params['supportsAllDrives'] = true;
            $params['includeItemsFromAllDrives'] = true;
            $params['driveId'] = $sharedDriveId;
            $params['corpora'] = 'drive';
        }

        $result = $this->getDrive()->files->listFiles($params);
        $files = $result->getFiles() ?? [];

        return array_map(static function (DriveFile $file): array {
            return [
                'id' => $file->getId(),
                'name' => $file->getName(),
                'mimeType' => $file->getMimeType(),
                'webViewLink' => $file->getWebViewLink(),
                'createdTime' => $file->getCreatedTime(),
            ];
        }, $files);
    }

    public function deleteFile(string $fileId): void
    {
        $this->getDrive()->files->delete($fileId);
    }

    /**
     * Create folder if needed and return folder ID.
     */
    public function createFolderIfNotExists(string $folderName, ?string $parentId = null): string
    {
        $queryParts = [
            "mimeType = 'application/vnd.google-apps.folder'",
            "name = '" . $this->escapeQueryValue($folderName) . "'",
            'trashed = false',
        ];

        if ($parentId) {
            $queryParts[] = "'" . $this->escapeQueryValue($parentId) . "' in parents";
        }

        $listParams = [
            'q' => implode(' and ', $queryParts),
            'pageSize' => 1,
            'fields' => 'files(id,name)',
        ];
        $sharedDriveId = $this->readEnv('GOOGLE_SHARED_DRIVE_ID');
        $useSharedDrive = $this->isSharedDriveEnabled() && $sharedDriveId;
        if ($useSharedDrive && $this->logger) {
            $this->logger->debug('GoogleDriveService: createFolderIfNotExists searching/creating in shared drive', ['driveId' => $sharedDriveId]);
        }
        if ($useSharedDrive) {
            $listParams['supportsAllDrives'] = true;
            $listParams['includeItemsFromAllDrives'] = true;
            $listParams['driveId'] = $sharedDriveId;
            $listParams['corpora'] = 'drive';
        }

        $result = $this->getDrive()->files->listFiles($listParams);

        $existing = $result->getFiles();
        if (is_array($existing) && isset($existing[0])) {
            return (string) $existing[0]->getId();
        }

        $folder = new DriveFile([
            'name' => $folderName,
            'mimeType' => 'application/vnd.google-apps.folder',
        ]);


        if ($parentId) {
            $folder->setParents([$parentId]);
        }

        $createParams = ['fields' => 'id'];
        if ($useSharedDrive && $this->logger) {
            $this->logger->debug('GoogleDriveService: creating folder in shared drive', ['driveId' => $sharedDriveId]);
        }
        if ($useSharedDrive) {
            $createParams['supportsAllDrives'] = true;
            $createParams['driveId'] = $sharedDriveId;
        }

        $created = $this->getDrive()->files->create($folder, $createParams);

        return (string) $created->getId();
    }

    public function findFolderByName(string $folderName, ?string $parentId = null): ?string
    {
        $queryParts = [
            "mimeType = 'application/vnd.google-apps.folder'",
            "name = '" . $this->escapeQueryValue($folderName) . "'",
            'trashed = false',
        ];


        if ($parentId) {
            $queryParts[] = "'" . $this->escapeQueryValue($parentId) . "' in parents";
        }

        $listParams = [
            'q' => implode(' and ', $queryParts),
            'pageSize' => 1,
            'fields' => 'files(id)',
        ];
        $sharedDriveId = $this->readEnv('GOOGLE_SHARED_DRIVE_ID');
        $useSharedDrive = $this->isSharedDriveEnabled() && $sharedDriveId;
        if ($useSharedDrive && $this->logger) {
            $this->logger->debug('GoogleDriveService: findFolderByName searching in shared drive', ['driveId' => $sharedDriveId]);
        }
        if ($useSharedDrive) {
            $listParams['supportsAllDrives'] = true;
            $listParams['includeItemsFromAllDrives'] = true;
            $listParams['driveId'] = $sharedDriveId;
            $listParams['corpora'] = 'drive';
        }

        $result = $this->getDrive()->files->listFiles($listParams);

        $files = $result->getFiles();
        if (!is_array($files) || !isset($files[0])) {
            return null;
        }

        return (string) $files[0]->getId();
    }

    public function getFileWebViewLink(string $fileId): ?string
    {
        $file = $this->getDrive()->files->get($fileId, ['fields' => 'webViewLink']);

        return $file->getWebViewLink();
    }

    public function makeFilePublicRead(string $fileId): void
    {
        $permission = new Permission([
            'type' => 'anyone',
            'role' => 'reader',
        ]);

        $this->getDrive()->permissions->create($fileId, $permission, [
            'fields' => 'id',
        ]);
    }

    public function removeAnyoneReadAccess(string $fileId): void
    {
        $permissions = $this->getDrive()->permissions->listPermissions($fileId, [
            'fields' => 'permissions(id,type,role)',
        ]);

        $items = $permissions->getPermissions() ?? [];
        foreach ($items as $permission) {
            if ($permission->getType() !== 'anyone') {
                continue;
            }

            $permissionId = $permission->getId();
            if (!$permissionId) {
                continue;
            }

            $this->getDrive()->permissions->delete($fileId, $permissionId);
        }
    }

    public function findFileIdByName(string $fileName, ?string $parentId = null): ?string
    {
        $queryParts = [
            "name = '" . $this->escapeQueryValue($fileName) . "'",
            'trashed = false',
        ];

        if ($parentId) {
            $queryParts[] = "'" . $this->escapeQueryValue($parentId) . "' in parents";
        }


        $listParams = [
            'q' => implode(' and ', $queryParts),
            'pageSize' => 1,
            'fields' => 'files(id)',
        ];
        $sharedDriveId = $this->readEnv('GOOGLE_SHARED_DRIVE_ID');
        $useSharedDrive = $this->isSharedDriveEnabled() && $sharedDriveId;
        if ($useSharedDrive && $this->logger) {
            $this->logger->debug('GoogleDriveService: findFileIdByName searching in shared drive', ['driveId' => $sharedDriveId]);
        }
        if ($useSharedDrive) {
            $listParams['supportsAllDrives'] = true;
            $listParams['includeItemsFromAllDrives'] = true;
            $listParams['driveId'] = $sharedDriveId;
            $listParams['corpora'] = 'drive';
        }

        $result = $this->getDrive()->files->listFiles($listParams);

        $files = $result->getFiles();
        if (!is_array($files) || !isset($files[0])) {
            return null;
        }

        return (string) $files[0]->getId();
    }

    private function getDrive(): Drive
    {
        if ($this->drive instanceof Drive) {
            return $this->drive;
        }

        $this->drive = new Drive($this->getClient());

        return $this->drive;
    }

    private function getClient(): Client
    {
        if ($this->client instanceof Client) {
            return $this->client;
        }

        $this->configureTlsOptions();

        $credentialsPath = $this->resolveCredentialsPath($this->credentialsPath);
        if (!is_file($credentialsPath)) {
            throw new \RuntimeException(sprintf('Google credentials file not found: "%s".', $this->credentialsPath));
        }

        $client = new Client();
        if ($this->isTlsVerificationDisabled()) {
            $client->setHttpClient(new GuzzleClient(['verify' => false]));
        }
        $client->setAuthConfig($credentialsPath);
        $client->setScopes([Drive::DRIVE]);
        $client->setHttpClient(new GuzzleClient([
            'connect_timeout' => 5.0,
            'timeout' => 10.0,
        ]));
        $token = $client->fetchAccessTokenWithAssertion();
        if (is_array($token) && !isset($token['error'])) {
            $client->setAccessToken($token);
        }

        $this->client = $client;

        return $this->client;
    }

    private function configureTlsOptions(): void
    {
        $caPath = trim((string) ($this->readEnv('GOOGLE_CA_FILE') ?? $this->readEnv('OPENAI_CA_FILE') ?? ''));
        if ($caPath === '') {
            return;
        }

        $resolved = $this->resolveCredentialsPath($caPath);
        if (!is_file($resolved)) {
            return;
        }

        @ini_set('curl.cainfo', $resolved);
        @ini_set('openssl.cafile', $resolved);
        putenv('SSL_CERT_FILE=' . $resolved);
    }

    private function detectMimeTypeFromPath(string $path): string
    {
        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));

        return match ($extension) {
            'pdf' => 'application/pdf',
            'zip' => 'application/zip',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'ppt' => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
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

    private function escapeQueryValue(string $value): string
    {
        return str_replace("'", "\\'", $value);
    }

    private function resolveCredentialsPath(string $path): string
    {
        if ($path === '') {
            return $path;
        }

        $isWindowsAbsolute = preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) === 1;
        $isUnixAbsolute = str_starts_with($path, '/');
        if ($isWindowsAbsolute || $isUnixAbsolute) {
            return $path;
        }

        $projectDir = dirname(__DIR__, 2);
        return $projectDir . DIRECTORY_SEPARATOR . ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
    }

    private function readEnv(string $name): ?string
    {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);
        if ($value === false || $value === null) {
            return null;
        }

        return (string) $value;
    }

    private function isTlsVerificationDisabled(): bool
    {
        $value = strtolower(trim((string) ($this->readEnv('GOOGLE_INSECURE') ?? $this->readEnv('OPENAI_INSECURE') ?? '0')));
        return in_array($value, ['1', 'true', 'yes', 'on'], true);
    }

    private function isSharedDriveEnabled(): bool
    {
        $value = strtolower(trim((string) ($this->readEnv('GOOGLE_SHARED_DRIVE_ENABLED') ?? '')));
        return in_array($value, ['1', 'true', 'yes', 'on'], true);
    }

    // Removed developer helper listDrives() — service uses only service account Drive by default.
}
