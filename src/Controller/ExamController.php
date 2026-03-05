<?php

namespace App\Controller;

use App\Repository\CoursRepository;
use App\Service\ExamService;
use App\Repository\ExamRepository;
use App\Repository\QuestionRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Doctrine\ORM\EntityManagerInterface;
use App\Form\QuestionType;
use App\Entity\Question;
use App\Entity\Reponse;
use App\Entity\Exam;
use App\Service\ExamImportService;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use App\Form\ExamType;
class ExamController extends AbstractController
{
    public function __construct(private ExamService $examService)
    {
    }

    #[Route('/exam/import', name: 'exam_import', methods: ['POST'])]
    public function import(Request $request, EntityManagerInterface $em, CoursRepository $coursRepository, ExamImportService $examImportService): Response
    {
        $courId = $request->request->get('cour');
        $file = $request->files->get('file');

        if (!$courId) {
            $this->addFlash('danger', 'Veuillez selectionner un cours.');
            return $this->redirectToRoute('exam_index');
        }
        $cour = $coursRepository->find($courId);
        if (!$cour) {
            $this->addFlash('danger', 'Cours introuvable.');
            return $this->redirectToRoute('exam_index');
        }

        if (!$file instanceof UploadedFile) {
            $this->addFlash('danger', 'Fichier manquant ou invalide.');
            return $this->redirectToRoute('exam_index');
        }

        try {
            $exam = new Exam();
            $exam->setCours($cour);
            $exam->setTitre('Import - ' . ($cour->getTitre() ?? 'Cours'));
            $exam->setDescription('Examen importe depuis fichier');
            $exam->setDateCreation(new \DateTime());

            $result = $examImportService->importSpreadsheet($file, $exam, $em);

            if (!empty($result['errors'])) {
                foreach ($result['errors'] as $err) {
                    $this->addFlash('warning', $err);
                }
            }
            $this->addFlash('success', sprintf('Import termine: %d questions ajoutees.', $result['added']));
        } catch (\Exception $e) {
            $this->addFlash('danger', 'Erreur durant l\'import: ' . $e->getMessage());
        }

        return $this->redirectToRoute('exam_index');
    }

    #[Route('/exam/list/{courId}', name: 'exam_list')]
    public function list(ExamRepository $examRepository, string $courId,CoursRepository $coursRepository): Response
    {
        $cour = $coursRepository->find($courId);
        // Fetch all exams ordered by creation date descending
        $exams = $examRepository->findByCours($courId);

        // Render Twig template and pass exams
        return $this->render('exam/list.html.twig', [
            'exams' => $exams,
            'cour' => $cour,
        ]);
    }

    #[Route('/exam', name: 'exam_index', methods: ['GET'])]
    public function index(Request $request, ExamRepository $examRepository, CoursRepository $coursRepository): Response
    {
        $search = trim((string) $request->query->get('q', ''));
        $exams = $search !== ''
            ? $examRepository->searchAvailable($search)
            : $examRepository->findAvailable();
        $courses = $coursRepository->findAll();

        return $this->render('exam/index.html.twig', [
            'exams' => $exams,
            'courses' => $courses,
            'search' => $search,
        ]);
    }

    #[Route('/exam/take/{examId}', name: 'exam_take')]
    public function take(Request $request, string $examId, ExamRepository $examRepo, QuestionRepository $questionRepo, ValidatorInterface $validator): Response
    {
        $user = $this->getUser();
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }

        $email = $user->getUserIdentifier();

        $exam = $examRepo->findById($examId);
        if (!$exam) {
            throw $this->createNotFoundException('No exam found with this ID.');
        }

        $subjectKey = 'exam_' . $exam->getId();
        $remaining = $this->examService->remainingAttempts($email, $subjectKey);
        $alreadyPassed = $this->examService->hasPassed($email, $subjectKey);

        $questions = $questionRepo->findByExam($exam->getId());
        foreach ($questions as $question) {
            $question->responses = $question->getReponses();
        }

        $durationSeconds = $this->computeExamDurationSeconds($questions);
        $timerSessionKey = $this->buildExamTimerSessionKey((int) $exam->getId(), $email);
        $timer = $request->getSession()->get($timerSessionKey);
        $nowTs = time();

        $startRequested = $request->query->getBoolean('start', false) || $request->isMethod('POST');
        $timerValid = \is_array($timer)
            && isset($timer['started_at'], $timer['expires_at'], $timer['duration_seconds'])
            && (int) $timer['duration_seconds'] === $durationSeconds;

        if (!$timerValid && $startRequested) {
            $timer = [
                'started_at' => $nowTs,
                'expires_at' => $nowTs + $durationSeconds,
                'duration_seconds' => $durationSeconds,
            ];
            $request->getSession()->set($timerSessionKey, $timer);
            $timerValid = true;
        }

        $examStarted = $timerValid;
        $remainingSeconds = $timerValid
            ? max(0, (int) $timer['expires_at'] - $nowTs)
            : $durationSeconds;
        $isExpired = $timerValid && $remainingSeconds <= 0;

        if ($request->isMethod('POST')) {
            if ($alreadyPassed) {
                $request->getSession()->remove($timerSessionKey);
                $last = $this->examService->getLastRecord($email, $subjectKey);
                $this->addFlash('info', 'You already passed this exam and received your certificate.');

                $payload = [
                    'examId' => $examId,
                    'subject' => $exam->getCours()->getTitre(),
                    'result' => [
                        'percent' => (float) ($last['score'] ?? 0),
                        'correct' => 0,
                        'total' => count($questions),
                    ],
                    'record' => [
                        'attempt' => (int) ($last['attempt'] ?? 0),
                        'passed' => true,
                        'certificate' => $last['certificate_path'] ?? null,
                    ],
                    'remaining' => 0,
                    'alreadyPassed' => true,
                ];
                $request->getSession()->set('exam_result_payload', $payload);
                return $this->redirectToRoute('exam_result', ['examId' => $examId]);
            }
            if ($remaining <= 0) {
                $request->getSession()->remove($timerSessionKey);
                $this->addFlash('danger', 'No attempts remaining for this exam.');
                return $this->redirectToRoute('exam_list', ['courId' => $exam->getCours()->getId()]);
            }
            if (!$examStarted || $isExpired) {
                $request->getSession()->remove($timerSessionKey);
                $record = $this->examService->recordResult($email, $subjectKey, 0);
                $remainingAfter = $this->examService->remainingAttempts($email, $subjectKey);
                $this->addFlash('danger', 'Temps ecoule. Votre tentative a ete terminee automatiquement.');

                $payload = [
                    'examId' => $examId,
                    'subject' => $exam->getCours()->getTitre(),
                    'result' => ['percent' => 0, 'correct' => 0, 'total' => count($questions)],
                    'record' => $record,
                    'remaining' => $remainingAfter,
                    'timedOut' => true,
                ];
                $request->getSession()->set('exam_result_payload', $payload);
                return $this->redirectToRoute('exam_result', ['examId' => $examId]);
            }

            $post = $request->request->all();
            $answers = $post['answers'] ?? [];
            if (!\is_array($answers)) {
                $answers = [];
            }

            $correctCount = 0;
            $hasValidationError = false;
            $isStaff = $this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_TEACHER');
            $hasMissingAnswer = false;
            $hasInvalidAnswer = false;
            foreach ($questions as $index => $question) {
                $qid = $question->getId();
                $selected = isset($answers[$qid]) ? trim((string) $answers[$qid]) : '';
                $questionNumber = $index + 1;
                $allowedChoices = [];
                foreach ($question->getReponses() as $reponse) {
                    $allowedChoices[] = trim((string) $reponse->getTexte());
                }

                $blankViolations = $validator->validate($selected, [
                    new Assert\NotBlank(
                        message: sprintf('Question %d: reponse obligatoire.', $questionNumber)
                    ),
                ]);

                if (count($blankViolations) > 0) {
                    $hasValidationError = true;
                    $hasMissingAnswer = true;
                    if ($isStaff) {
                        foreach ($blankViolations as $violation) {
                            $this->addFlash('warning', $violation->getMessage());
                        }
                    }
                    continue;
                }

                $choiceViolations = $validator->validate($selected, [
                    new Assert\Choice(
                        choices: $allowedChoices,
                        message: sprintf('Question %d: reponse invalide.', $questionNumber)
                    ),
                ]);

                if (count($choiceViolations) > 0) {
                    $hasValidationError = true;
                    $hasInvalidAnswer = true;
                    if ($isStaff) {
                        foreach ($choiceViolations as $violation) {
                            $this->addFlash('warning', $violation->getMessage());
                        }
                    }
                    continue;
                }

                foreach ($question->getReponses() as $reponse) {
                    if ($selected === trim((string) $reponse->getTexte()) && $reponse->isCorrecte()) {
                        $correctCount++;
                        break;
                    }
                }
            }

            if ($hasValidationError) {
                if (!$isStaff) {
                    if ($hasMissingAnswer) {
                        $this->addFlash('warning', 'Veuillez repondre a toutes les questions avant soumission.');
                    } elseif ($hasInvalidAnswer) {
                        $this->addFlash('warning', 'Reponse invalide detectee. Veuillez ressayer.');
                    }
                }
                return $this->redirectToRoute('exam_take', ['examId' => $examId, 'start' => 1]);
            }

            $total = count($questions);
            $percent = $total > 0 ? round($correctCount / $total * 100, 2) : 0;

            $record = $this->examService->recordResult($email, $subjectKey, (int) round($percent));
            $remainingAfter = $this->examService->remainingAttempts($email, $subjectKey);
            $request->getSession()->remove($timerSessionKey);

            $payload = [
                'examId' => $examId,
                'subject' => $exam->getCours()->getTitre(),
                'result' => ['percent' => $percent, 'correct' => $correctCount, 'total' => $total],
                'record' => $record,
                'remaining' => $remainingAfter,
            ];
            $request->getSession()->set('exam_result_payload', $payload);
            return $this->redirectToRoute('exam_result', ['examId' => $examId]);
        }

        if ($alreadyPassed) {
            $request->getSession()->remove($timerSessionKey);
            $last = $this->examService->getLastRecord($email, $subjectKey);
            $this->addFlash('success', 'You already passed this exam.');

            return $this->render('exam/result.html.twig', [
                'exam' => $exam,
                'subject' => $exam->getCours()->getTitre(),
                'result' => [
                    'percent' => (float) ($last['score'] ?? 0),
                    'correct' => 0,
                    'total' => count($questions),
                ],
                'record' => [
                    'attempt' => (int) ($last['attempt'] ?? 0),
                    'passed' => true,
                    'certificate' => $last['certificate_path'] ?? null,
                ],
                'remaining' => 0,
                'alreadyPassed' => true,
            ]);
        }
        if ($remaining <= 0) {
            $request->getSession()->remove($timerSessionKey);
            $this->addFlash('danger', 'You have used all attempts for this exam.');
            return $this->redirectToRoute('exam_list', ['courId' => $exam->getCours()->getId()]);
        }
        if ($isExpired) {
            $request->getSession()->remove($timerSessionKey);
            $record = $this->examService->recordResult($email, $subjectKey, 0);
            $remainingAfter = $this->examService->remainingAttempts($email, $subjectKey);
            $this->addFlash('danger', 'Temps ecoule. Votre tentative a ete terminee automatiquement.');

            return $this->render('exam/result.html.twig', [
                'exam' => $exam,
                'subject' => $exam->getCours()->getTitre(),
                'result' => ['percent' => 0, 'correct' => 0, 'total' => count($questions)],
                'record' => $record,
                'remaining' => $remainingAfter,
                'timedOut' => true,
            ]);
        }

        return $this->render('exam/take.html.twig', [
            'subject' => $exam->getCours()->getTitre(),
            'exam' => $exam,
            'questions' => $questions,
            'remaining' => $remaining,
            'remainingSeconds' => $remainingSeconds,
            'durationSeconds' => $durationSeconds,
            'expiresAtTs' => $timerValid ? (int) $timer['expires_at'] : 0,
            'examStarted' => $examStarted,
        ]);
    }

    #[Route('/exam/result/{examId}', name: 'exam_result')]
    public function result(Request $request, string $examId, ExamRepository $examRepo): Response
    {
        $session = $request->getSession();
        $payload = $session->get('exam_result_payload');
        if (!
            is_array($payload)
            || !isset($payload['examId'])
            || (string)$payload['examId'] !== (string)$examId
        ) {
            return $this->redirectToRoute('exam_take', ['examId' => $examId]);
        }

        // remove the payload after reading it
        $session->remove('exam_result_payload');

        $exam = $examRepo->findById($examId);
        if (!$exam) {
            throw $this->createNotFoundException('No exam found with this ID.');
        }

        return $this->render('exam/result.html.twig', array_merge($payload, ['exam' => $exam]));
    }

#[Route('/exam/create/{courId}', name: 'exam_create')]
public function create(Request $request, EntityManagerInterface $em, CoursRepository $coursRepository, string $courId): Response
{
    $cour = $coursRepository->find($courId);
    if (!$cour) {
        throw $this->createNotFoundException('Course not found.');
    }

    $exam = new Exam();
    $exam->setCours($cour);
    if (!$request->isMethod('POST')) {
        $question = new Question();
        for ($i = 0; $i < 4; $i++) {
            $question->addReponse(new Reponse());
        }
        $exam->addQuestion($question);
    }

    $form = $this->createForm(ExamType::class, $exam);
    $form->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {
        if (!$exam->getTitre()) {
            $exam->setTitre('Quiz - ' . ($cour->getTitre() ?? 'Cours'));
        }
        if (!$exam->getDescription()) {
            $exam->setDescription('Quiz auto-genere');
        }

        $hasErrors = false;
        if (count($exam->getQuestions()) === 0) {
            $form->get('questions')->addError(new FormError('Ajoute au moins une question.'));
            $hasErrors = true;
        }

        // Validate each question has exactly 4 responses and exactly one correct
        $qIndex = 0;
        foreach ($exam->getQuestions() as $question) {
            $questionForm = $form->get('questions')->get((string) $qIndex);
            $questionText = trim((string) $question->getTexte());
            if ($questionText === '') {
                $questionForm->get('texte')->addError(new FormError('Question obligatoire.'));
                $hasErrors = true;
            } elseif (mb_strlen($questionText) < 3) {
                $questionForm->get('texte')->addError(new FormError('Minimum 3 caracteres.'));
                $hasErrors = true;
            } else {
                $question->setTexte($questionText);
            }

            $responses = $question->getReponses();
            if (count($responses) !== 4) {
                $questionForm->addError(new FormError('Cette question doit avoir exactement 4 options.'));
                $hasErrors = true;
                $qIndex++;
                continue;
            }

            $correctCount = 0;
            $normalizedOptions = [];
            $rIndex = 0;
            foreach ($responses as $r) {
                $responseForm = $questionForm->get('reponses')->get((string) $rIndex);
                $optionText = trim((string) $r->getTexte());
                if ($optionText === '') {
                    $responseForm->get('texte')->addError(new FormError('Option obligatoire.'));
                    $hasErrors = true;
                } else {
                    $key = mb_strtolower($optionText);
                    if (isset($normalizedOptions[$key])) {
                        $responseForm->get('texte')->addError(new FormError('Option dupliquee.'));
                        $hasErrors = true;
                    }
                    $normalizedOptions[$key] = true;
                    $r->setTexte($optionText);
                }
                if ($r->isCorrecte()) {
                    $correctCount++;
                }
                $rIndex++;
            }

            if ($correctCount === 0) {
                $questionForm->addError(new FormError('Option correcte obligatoire: il faut selectionner une seule option correcte.'));
                $hasErrors = true;
            } elseif ($correctCount > 1) {
                $questionForm->addError(new FormError('Option correcte invalide: il faut selectionner une seule option correcte.'));
                $hasErrors = true;
            }
            $qIndex++;
        }

        if ($hasErrors) {
            return $this->render('exam/create.html.twig', [
                'form' => $form->createView(),
                'cour' => $cour,
            ]);
        }

        $exam->setDateCreation(new \DateTime());

        // Set dates for questions and responses and link ownership
        foreach ($exam->getQuestions() as $question) {
            $question->setExam($exam);
            $question->setDuree($question->getDuree() ?: 1);
            $question->setDateCreation(new \DateTime());

            foreach ($question->getReponses() as $reponse) {
                $reponse->setQuestion($question);
                $reponse->setDateCreation(new \DateTime());
            }
        }

        $em->persist($exam);
        $em->flush();

        $this->addFlash('success', 'Exam and questions created successfully!');

        return $this->redirectToRoute('exam_index');
    }

    return $this->render('exam/create.html.twig', [
        'form' => $form->createView(),
        'cour' => $cour,
    ]);
}


    #[Route('/exam/{id}/edit', name: 'exam_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Exam $exam, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(ExamType::class, $exam);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (!$exam->getTitre()) {
                $exam->setTitre('Quiz - ' . ($exam->getCours()?->getTitre() ?? 'Cours'));
            }
            if (!$exam->getDescription()) {
                $exam->setDescription('Quiz auto-genere');
            }

            $hasErrors = false;
            if (count($exam->getQuestions()) === 0) {
                $form->get('questions')->addError(new FormError('Ajoute au moins une question.'));
                $hasErrors = true;
            }

            // Validate questions responses
            $qIndex = 0;
            foreach ($exam->getQuestions() as $question) {
                $questionForm = $form->get('questions')->get((string) $qIndex);
                $questionText = trim((string) $question->getTexte());
                if ($questionText === '') {
                    $questionForm->get('texte')->addError(new FormError('Question obligatoire.'));
                    $hasErrors = true;
                } elseif (mb_strlen($questionText) < 3) {
                    $questionForm->get('texte')->addError(new FormError('Minimum 3 caracteres.'));
                    $hasErrors = true;
                } else {
                    $question->setTexte($questionText);
                }

                $responses = $question->getReponses();
                if (count($responses) !== 4) {
                    $questionForm->addError(new FormError('Cette question doit avoir exactement 4 options.'));
                    $hasErrors = true;
                    $qIndex++;
                    continue;
                }

                $correctCount = 0;
                $normalizedOptions = [];
                $rIndex = 0;
                foreach ($responses as $r) {
                    $responseForm = $questionForm->get('reponses')->get((string) $rIndex);
                    $optionText = trim((string) $r->getTexte());
                    if ($optionText === '') {
                        $responseForm->get('texte')->addError(new FormError('Option obligatoire.'));
                        $hasErrors = true;
                    } else {
                        $key = mb_strtolower($optionText);
                        if (isset($normalizedOptions[$key])) {
                            $responseForm->get('texte')->addError(new FormError('Option dupliquee.'));
                            $hasErrors = true;
                        }
                        $normalizedOptions[$key] = true;
                        $r->setTexte($optionText);
                    }
                    if ($r->isCorrecte()) {
                        $correctCount++;
                    }
                    $rIndex++;
                }

                if ($correctCount === 0) {
                    $questionForm->addError(new FormError('Option correcte obligatoire: il faut selectionner une seule option correcte.'));
                    $hasErrors = true;
                } elseif ($correctCount > 1) {
                    $questionForm->addError(new FormError('Option correcte invalide: il faut selectionner une seule option correcte.'));
                    $hasErrors = true;
                }
                $qIndex++;
            }

            if ($hasErrors) {
                return $this->render('exam/edit.html.twig', [
                    'form' => $form->createView(),
                    'exam' => $exam,
                ]);
            }

            foreach ($exam->getQuestions() as $question) {
                $question->setExam($exam);
                $question->setDuree($question->getDuree() ?: 1);
                if (!$question->getDateCreation()) {
                    $question->setDateCreation(new \DateTime());
                }

                foreach ($question->getReponses() as $reponse) {
                    $reponse->setQuestion($question);
                    if (!$reponse->getDateCreation()) {
                        $reponse->setDateCreation(new \DateTime());
                    }
                }
            }

            $em->flush();
            $this->addFlash('success', 'Exam updated successfully.');

            return $this->redirectToRoute('exam_list', ['courId' => $exam->getCours()->getId()]);
        }

        return $this->render('exam/edit.html.twig', [
            'form' => $form->createView(),
            'exam' => $exam,
        ]);
    }

    #[Route('/exam/{id}/delete', name: 'exam_delete', methods: ['POST'])]
    public function delete(Request $request, Exam $exam, EntityManagerInterface $em): Response
    {
        if ($this->isCsrfTokenValid('delete'.$exam->getId(), $request->request->get('_token'))) {
            $em->remove($exam);
            $em->flush();
            $this->addFlash('success', 'Exam deleted.');
        }

        return $this->redirectToRoute('exam_index');
    }

    #[Route('/exam/{id}/confirm-delete', name: 'exam_confirm_delete', methods: ['GET'])]
    public function confirmDelete(Exam $exam): Response
    {
        return $this->render('exam/confirm_delete.html.twig', [
            'exam' => $exam,
        ]);
    }

    /**
     * @param array<int, \App\Entity\Question> $questions
     */
    private function computeExamDurationSeconds(array $questions): int
    {
        $minutes = 0;
        foreach ($questions as $question) {
            $minutes += max(1, (int) ($question->getDuree() ?? 1));
        }

        if ($minutes <= 0) {
            $minutes = max(1, count($questions));
        }

        return $minutes * 60;
    }

    private function buildExamTimerSessionKey(int $examId, string $email): string
    {
        return sprintf('exam_timer_%d_%s', $examId, sha1(mb_strtolower(trim($email))));
    }



}
