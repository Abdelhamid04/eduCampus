<?php

namespace App\Controller;

use App\Service\PlacementService;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class PlacementController extends AbstractController
{
    public function __construct(private PlacementService $placementService)
    {
    }

    #[Route('/placement-results', name: 'placement_results')]
    public function history(ManagerRegistry $doctrine): Response
    {
        $user = $this->getUser();
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }

        $repo = $doctrine->getRepository(\App\Entity\PlacementResult::class);
        $results = $repo->findBy(['user' => $user], ['takenAt' => 'DESC']);

        return $this->render('placement/history.html.twig', [
            'results' => $results,
        ]);
    }

    #[Route('/placement-test', name: 'placement_test')]
    public function test(Request $request): Response
    {
        $user = $this->getUser();
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }

        $email = $user->getUserIdentifier();
        if ($this->placementService->hasTaken($email)) {
            return $this->redirectToRoute('home');
        }

        $session = $request->getSession();
        $questions = $session->get('placement_questions', []);
        if (!\is_array($questions)) {
            $questions = [];
        }

        if (!$request->isMethod('POST')) {
            return $this->render('placement/test.html.twig', [
                'questions' => $session->get('placement_questions', []),
            ]);
        }

        $post = $request->request->all();
        $generateTest = ($post['generate_test'] ?? '') === '1';

        if ($generateTest) {
            $questions = $this->placementService->getQuestions();

            if (empty($questions)) {
                $reason = $this->placementService->getLastGenerationError() ?? 'Erreur inconnue';
                $this->addFlash('error', 'Echec de generation du test IA: ' . $reason);
                $session->remove('placement_questions');

                return $this->render('placement/test.html.twig', [
                    'questions' => [],
                ]);
            }

            $session->set('placement_questions', $questions);

            return $this->redirectToRoute('placement_test');
        }


        $answers = $post['answers'] ?? [];
        if (!is_array($answers)) {
            $answers = [];
        }


        $questions = [];

        // Try from hidden JSON payload
        $questionsPayload = $post['questions_payload'] ?? '';
        if (!empty($questionsPayload)) {
            $decoded = json_decode($questionsPayload, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $questions = $decoded;
            }
        }

        // Fallback to session
        if (empty($questions)) {
            $questions = $session->get('placement_questions', []);
        }

        if (empty($questions)) {
            $this->addFlash('error', 'Veuillez d abord generer le test IA.');
            return $this->redirectToRoute('placement_test');
        }

        $missing = [];

        foreach ($questions as $q) {
            $id = (string) ($q['id'] ?? '');

            if ($id === '') {
                continue;
            }

            if (
                !array_key_exists($id, $answers) ||
                $answers[$id] === '' ||
                $answers[$id] === null
            ) {
                $missing[] = $id;
            }
        }

        if (!empty($missing)) {
            $this->addFlash('error', 'Veuillez repondre a toutes les questions avant de soumettre le test.');

            return $this->render('placement/test.html.twig', [
                'questions' => $questions,
                'answers' => $answers,
            ]);
        }

        try {
            $result = $this->placementService->gradeAndSave(
                $email,
                $answers,
                $questions
            );
        } catch (\Throwable $e) {
            $this->addFlash('error', 'Erreur lors de la correction du test.');
            return $this->redirectToRoute('placement_test');
        }

        $session->remove('placement_questions');


        $session->set('placement_results', $result);

        return $this->redirectToRoute('placement_results');
    }
}
