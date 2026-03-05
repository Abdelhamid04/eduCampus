<?php

namespace App\Tests\Service;

use App\Entity\Cours;
use App\Entity\Exam;
use App\Entity\Question;
use App\Entity\Reponse;
use App\Service\ExamManager;
use PHPUnit\Framework\TestCase;

class ExamManagerTest extends TestCase
{
    public function testValidateValidExam(): void
    {
        $manager = new ExamManager();
        $exam = $this->createValidExam();

        $this->assertTrue($manager->validate($exam));
    }

    public function testValidateThrowsWhenTitreIsMissing(): void
    {
        $manager = new ExamManager();
        $exam = $this->createValidExam();
        $exam->setTitre('   ');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Le titre est obligatoire.');
        $manager->validate($exam);
    }

    public function testValidateThrowsWhenDescriptionIsMissing(): void
    {
        $manager = new ExamManager();
        $exam = $this->createValidExam();
        $exam->setDescription(' ');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('La description est obligatoire.');
        $manager->validate($exam);
    }

    public function testValidateThrowsWhenDateCreationIsMissing(): void
    {
        $manager = new ExamManager();
        $exam = new Exam();
        $exam->setTitre('Quiz Symfony');
        $exam->setDescription('Description valide');
        $exam->setCours(new Cours());

        $question = new Question();
        $question->setTexte('Question valide');
        $question->setDuree(10);

        $reponseA = new Reponse();
        $reponseA->setTexte('Option A');
        $reponseA->setCorrecte(true);

        $reponseB = new Reponse();
        $reponseB->setTexte('Option B');
        $reponseB->setCorrecte(false);

        $reponseC = new Reponse();
        $reponseC->setTexte('Option C');
        $reponseC->setCorrecte(false);

        $reponseD = new Reponse();
        $reponseD->setTexte('Option D');
        $reponseD->setCorrecte(false);

        $question->addReponse($reponseA);
        $question->addReponse($reponseB);
        $question->addReponse($reponseC);
        $question->addReponse($reponseD);
        $exam->addQuestion($question);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('La date de creation est obligatoire.');
        $manager->validate($exam);
    }

    public function testValidateThrowsWhenDateCreationIsInFuture(): void
    {
        $manager = new ExamManager();
        $exam = $this->createValidExam();
        $exam->setDateCreation(new \DateTime('+1 day'));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('La date de creation ne peut pas etre dans le futur.');
        $manager->validate($exam);
    }

    public function testValidateThrowsWhenCoursIsMissing(): void
    {
        $manager = new ExamManager();
        $exam = $this->createValidExam();
        $exam->setCours(null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Le cours est obligatoire.');
        $manager->validate($exam);
    }

    public function testValidateThrowsWhenNoQuestions(): void
    {
        $manager = new ExamManager();
        $exam = new Exam();
        $exam->setTitre('Quiz PHP');
        $exam->setDescription('Description valide');
        $exam->setDateCreation(new \DateTime('now'));
        $exam->setCours(new Cours());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('L\'examen doit contenir au moins une question.');
        $manager->validate($exam);
    }

    public function testValidateThrowsWhenQuestionTextTooShort(): void
    {
        $manager = new ExamManager();
        $exam = $this->createValidExam();
        $question = $exam->getQuestions()->first();
        $question->setTexte('ab');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Le texte de la question 1 doit contenir au moins 3 caracteres.');
        $manager->validate($exam);
    }

    public function testValidateThrowsWhenQuestionDurationIsInvalid(): void
    {
        $manager = new ExamManager();
        $exam = $this->createValidExam();
        $question = $exam->getQuestions()->first();
        $question->setDuree(0);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('La duree de la question 1 doit etre superieure ou egale a 1.');
        $manager->validate($exam);
    }

    public function testValidateThrowsWhenQuestionDoesNotHaveFourAnswers(): void
    {
        $manager = new ExamManager();
        $exam = $this->createValidExam();
        $question = $exam->getQuestions()->first();
        $question->removeReponse($question->getReponses()->last());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('La question 1 doit contenir exactement 4 reponses.');
        $manager->validate($exam);
    }

    public function testValidateThrowsWhenAnswerTextIsMissing(): void
    {
        $manager = new ExamManager();
        $exam = $this->createValidExam();
        $first = $exam->getQuestions()->first()->getReponses()->first();
        $first->setTexte(' ');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Le texte de la reponse 1 de la question 1 est obligatoire.');
        $manager->validate($exam);
    }

    public function testValidateThrowsWhenAnswersAreDuplicated(): void
    {
        $manager = new ExamManager();
        $exam = $this->createValidExam();
        $responses = $exam->getQuestions()->first()->getReponses();
        $responses->get(1)->setTexte('option a');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Les reponses de la question 1 ne doivent pas etre dupliquees.');
        $manager->validate($exam);
    }

    public function testValidateThrowsWhenCorrectAnswerCountIsInvalid(): void
    {
        $manager = new ExamManager();
        $exam = $this->createValidExam();
        foreach ($exam->getQuestions()->first()->getReponses() as $reponse) {
            $reponse->setCorrecte(false);
        }

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('La question 1 doit avoir une seule reponse correcte.');
        $manager->validate($exam);
    }

    private function createValidExam(): Exam
    {
        $exam = new Exam();
        $exam->setTitre('Quiz Symfony');
        $exam->setDescription('Un examen valide pour les tests unitaires');
        $exam->setDateCreation(new \DateTime('now'));
        $exam->setCours(new Cours());

        $question = new Question();
        $question->setTexte('Quelle est la bonne reponse ?');
        $question->setDuree(10);

        $reponseA = new Reponse();
        $reponseA->setTexte('Option A');
        $reponseA->setCorrecte(true);

        $reponseB = new Reponse();
        $reponseB->setTexte('Option B');
        $reponseB->setCorrecte(false);

        $reponseC = new Reponse();
        $reponseC->setTexte('Option C');
        $reponseC->setCorrecte(false);

        $reponseD = new Reponse();
        $reponseD->setTexte('Option D');
        $reponseD->setCorrecte(false);

        $question->addReponse($reponseA);
        $question->addReponse($reponseB);
        $question->addReponse($reponseC);
        $question->addReponse($reponseD);

        $exam->addQuestion($question);

        return $exam;
    }
}
