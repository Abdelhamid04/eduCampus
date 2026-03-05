<?php

namespace App\Controller;

use App\Service\GoogleDriveService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class GoogleDriveController extends AbstractController
{
    #[Route('/google/drive/files', name: 'app_google_files', methods: ['GET'])]
    public function files(GoogleDriveService $googleDriveService): JsonResponse
    {
        if (!$googleDriveService->isAuthenticated()) {
            return new JsonResponse([
                'status' => 'unauthenticated',
                'message' => 'Google service account authentication failed. Check credentials JSON and sharing permissions.',
            ], JsonResponse::HTTP_UNAUTHORIZED);
        }

        try {
            return new JsonResponse([
                'status' => 'ok',
                'files' => $googleDriveService->listFiles(),
            ]);
        } catch (\Throwable $e) {
            return new JsonResponse([
                'status' => 'error',
                'message' => 'Unable to fetch Google Drive files.',
                'details' => $e->getMessage(),
            ], JsonResponse::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
