<?php

namespace App\Service;

use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\Exam;
use App\Entity\Question;
use App\Entity\Reponse;

class ExamImportService
{
    /**
     * Import spreadsheet into given Exam entity and persist.
     * Expected columns per row: Question | OptA | OptB | OptC | OptD | Correct (A/B/C/D or 1-4)
     *
     * @return array ['added' => int, 'errors' => array]
     */
    public function importSpreadsheet(UploadedFile $file, Exam $exam, EntityManagerInterface $em): array
    {
        $errors = [];
        $added = 0;

        $path = $file->getPathname();

        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();

        $rows = $sheet->toArray(null, true, true, true);

        foreach ($rows as $idx => $row) {
            // Skip header row
            if ($idx === 1 && preg_match('/question/i', (string)($row['A'] ?? ''))) {
                continue;
            }

            $questionText = trim((string)($row['A'] ?? ''));
            if ($questionText === '') {
                continue;
            }

            $options = [
                trim((string)($row['B'] ?? '')),
                trim((string)($row['C'] ?? '')),
                trim((string)($row['D'] ?? '')),
                trim((string)($row['E'] ?? '')),
            ];

            $correctCell = strtoupper(trim((string)($row['F'] ?? '')));
            $correctIndex = null;
            if (in_array($correctCell, ['A','B','C','D'], true)) {
                $map = ['A'=>0,'B'=>1,'C'=>2,'D'=>3];
                $correctIndex = $map[$correctCell];
            } elseif (is_numeric($correctCell)) {
                $n = (int)$correctCell;
                if ($n >= 1 && $n <= 4) $correctIndex = $n - 1;
            }

            $validOptions = array_filter($options, fn($v) => $v !== '');
            if (count($validOptions) < 2) {
                $errors[] = sprintf('Row %d: moins de 2 options valides', $idx);
                continue;
            }
            if ($correctIndex === null || !isset($options[$correctIndex]) || $options[$correctIndex] === '') {
                $errors[] = sprintf('Row %d: option correcte manquante ou invalide', $idx);
                continue;
            }

            $question = new Question();
            $question->setTexte($questionText);
            $question->setDuree(0);
            $question->setDateCreation(new \DateTime());
            $question->setExam($exam);

            foreach ($options as $i => $optText) {
                if ($optText === '') continue;
                $rep = new Reponse();
                $rep->setTexte($optText);
                $rep->setCorrecte($i === $correctIndex);
                $rep->setDateCreation(new \DateTime());
                $question->addReponse($rep);
                $em->persist($rep);
            }

            $exam->addQuestion($question);
            $em->persist($question);
            $added++;
        }

        $em->persist($exam);
        $em->flush();

        return ['added' => $added, 'errors' => $errors];
    }
}
