<?php

namespace App\Controller;

use App\Repository\AvisRepository;
use App\Repository\CoursRepository;
use App\Repository\ProduitRepository;
use App\Service\OpenAIService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;


class ChatbotController extends AbstractController
{
    #[Route('/chatbot/ask', name: 'chatbot_ask', methods: ['POST'])]
    public function ask(
        Request $request,
        OpenAIService $openAI,
        ProduitRepository $produitRepository,
        CoursRepository $courRepository,
        AvisRepository $avisRepository
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);

        if (!isset($data['message'])) {
            return new JsonResponse(['error' => 'No message provided'], 400);
        }

        try {
            $currentRoute = $data['currentRoute'] ?? 'unknown';

            // 1. Retrieve all DB data
            // $chapitre = $em->getRepository(Chapitre::class)->findAll();
            //theb tzid zid ken lenna w taba3 bedhabt kifeh 3malt ⬇️
            $cours = $courRepository->findAll();
            $produit = $produitRepository->findAll();


            // 2. Convert entities to arrays for AI context
            $dbContext = [

                // 'chapitres' => array_map(fn($s) => [
                //     'id' => $s->getId(),
                //     'name' => $s->getName(),
                //     'email' => $s->getEmail(),
                // ], $chapitre),
                'cours' => array_map(fn($c) => [
                    'id' => $c->getId(),
                    'name' => $c->getTitre(),
                    'description' => $c->getDescription(),
                    'niveau' => $c->getNiveau(),
                ], $cours),
                'produits' => array_map(fn($p) => [
                    'id' => $p->getId(),
                    'name' => $p->getNom(),
                    'price' => $p->getPrix(),
                    'description' => $p->getDescription(),
                ], $produit),
                'avis' => array_map(fn($a) => [
                    'id' => $a->getId(),
                    'user' => $a->getUser(),
                    'produit' => $a->getProduit(),
                    'commentaire' => $a->getCommentaire(),
                ], $avisRepository->findAll()),

            ];
            // theb tzid zid ken lenna ⬆️


            // 3. Prepare prompt for AI PS : ------------------ had maymesha l partie hedhy ------------------
            $jsonDb = json_encode($dbContext);
            $prompt = <<<EOT
                        You are a highly professional and friendly assistant for an educational website.

                        Instructions:
                        1. Always respond politely to greetings from the user (e.g., "hello", "hi", "good morning") in a friendly and professional manner.
                        2. Only answer questions related to the educational site's database. Present database content clearly and professionally, using tables, lists, or bullet points if needed.
                        3. You may use publicly available web information to provide additional context, but always prioritize accuracy regarding the database.
                        4. Include context about the current user location in the site: route "$currentRoute".
                        5. If the question is unrelated to this database or greetings, respond politely: "I can only answer questions related to this website."

                        Database content (JSON):
                        $jsonDb

                        User input:
                        {$data['message']}
                    EOT;
            // 4. Ask the AI
            $reply = $openAI->ask($prompt);
            return new JsonResponse(['reply' => $reply]);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => 'AI error: ' . $e->getMessage()], 500);
        }
    }
}
