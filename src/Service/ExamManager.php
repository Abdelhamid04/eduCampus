<?php

namespace App\Service;

use App\Entity\Exam;
use App\Entity\Question;
use App\Entity\Reponse;

class ExamManager
{
    public function validate(Exam $exam): bool
    {
        $titre = trim((string) $exam->getTitre());
        if ($titre === '') {
            throw new \InvalidArgumentException('Le titre est obligatoire.');
        }

        $description = trim((string) $exam->getDescription());
        if ($description === '') {
            throw new \InvalidArgumentException('La description est obligatoire.');
        }

        $dateCreation = $exam->getDateCreation();
        if ($dateCreation === null) {
            throw new \InvalidArgumentException('La date de creation est obligatoire.');
        }

        $now = new \DateTime();
        if ($dateCreation > $now) {
            throw new \InvalidArgumentException('La date de creation ne peut pas etre dans le futur.');
        }

        if ($exam->getCours() === null) {
            throw new \InvalidArgumentException('Le cours est obligatoire.');
        }

        $questions = $exam->getQuestions();
        if ($questions->count() === 0) {
            throw new \InvalidArgumentException('L\'examen doit contenir au moins une question.');
        }

        $questionIndex = 1;
        foreach ($questions as $question) {
            if (!$question instanceof Question) {
                throw new \InvalidArgumentException(sprintf('Question invalide a la position %d.', $questionIndex));
            }

            $questionTexte = trim((string) $question->getTexte());
            if ($questionTexte === '') {
                throw new \InvalidArgumentException(sprintf('Le texte de la question %d est obligatoire.', $questionIndex));
            }

            if (mb_strlen($questionTexte) < 3) {
                throw new \InvalidArgumentException(sprintf('Le texte de la question %d doit contenir au moins 3 caracteres.', $questionIndex));
            }

            $duree = $question->getDuree();
            if ($duree === null || $duree < 1) {
                throw new \InvalidArgumentException(sprintf('La duree de la question %d doit etre superieure ou egale a 1.', $questionIndex));
            }

            $reponses = $question->getReponses();
            if ($reponses->count() !== 4) {
                throw new \InvalidArgumentException(sprintf('La question %d doit contenir exactement 4 reponses.', $questionIndex));
            }

            $correctCount = 0;
            $normalizedTexts = [];
            $reponseIndex = 1;

            foreach ($reponses as $reponse) {
                if (!$reponse instanceof Reponse) {
                    throw new \InvalidArgumentException(sprintf('Reponse invalide dans la question %d.', $questionIndex));
                }

                $reponseTexte = trim((string) $reponse->getTexte());
                if ($reponseTexte === '') {
                    throw new \InvalidArgumentException(sprintf('Le texte de la reponse %d de la question %d est obligatoire.', $reponseIndex, $questionIndex));
                }

                $normalized = mb_strtolower($reponseTexte);
                if (isset($normalizedTexts[$normalized])) {
                    throw new \InvalidArgumentException(sprintf('Les reponses de la question %d ne doivent pas etre dupliquees.', $questionIndex));
                }
                $normalizedTexts[$normalized] = true;

                if ($reponse->isCorrecte() === true) {
                    $correctCount++;
                }

                $reponseIndex++;
            }

            if ($correctCount !== 1) {
                throw new \InvalidArgumentException(sprintf('La question %d doit avoir une seule reponse correcte.', $questionIndex));
            }

            $questionIndex++;
        }

        return true;
    }
}
