<?php

namespace App\Controller;

use App\Repository\CoursRepository;
use App\Repository\ChapitreRepository;
use App\Repository\TDRepository;
use App\Repository\VideoExplicativeRepository;
use App\Repository\QuestionRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admindashboard')]
final class DashboardController extends AbstractController
{
    #[Route(name: 'app_dashboard', methods: ['GET'])]
    public function index(
        CoursRepository $coursRepo,
        ChapitreRepository $chapitreRepo,
        TDRepository $tdRepo,
        QuestionRepository $questionRepo,
        VideoExplicativeRepository $videoRepo
    ): Response {
        return $this->render('home/index.html.twig', [

        ]);
        /*return $this->render('dashboard/index.html.twig', [
            'cours' => $coursRepo->findAll(),
            'chapitres' => $chapitreRepo->findAll(),
            'tds' => $tdRepo->findAll(),
            'videos' => $videoRepo->findAll(),
            'questions' => $questionRepo->findAll(),
            'stats' => [
                'cours_count' => count($coursRepo->findAll()),
                'chapitres_count' => count($chapitreRepo->findAll()),
                'tds_count' => count($tdRepo->findAll()),
                'videos_count' => count($videoRepo->findAll()),
                'questions_count' => count($questionRepo->findAll()),
            ]
            ,
            'latest_commandes' => $commandeRepo->findBy([], ['id' => 'DESC'], 5),
            'latest_produits' => $produitRepo->findBy([], ['id' => 'DESC'], 5),
        ]);*/
    }
}

