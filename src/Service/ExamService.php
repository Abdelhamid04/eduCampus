<?php

namespace App\Service;

use App\Entity\ExamResult;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class ExamService
{
    private string $examsDir;
    private string $certDir;
    private Filesystem $fs;

    public function __construct(
        #[Autowire('%kernel.project_dir%')] string $projectDir,
        private EntityManagerInterface $em
    ) {
        $this->examsDir = $projectDir . '/data/exams';
        $this->certDir = $projectDir . '/public/uploads/certificates';
        $this->fs = new Filesystem();

        if (!$this->fs->exists($this->certDir)) {
            $this->fs->mkdir($this->certDir, 0775);
        }
    }

    public function getQuestions(string $subject): array
    {
        $path = $this->examsDir . '/' . $subject . '.csv';
        if (!file_exists($path)) {
            return [];
        }
        $rows = array_map('str_getcsv', file($path));
        $header = array_shift($rows);
        $questions = [];
        foreach ($rows as $row) {
            $questions[] = array_combine($header, $row);
        }
        return $questions;
    }

    public function grade(string $subject, array $answers): array
    {
        $questions = $this->getQuestions($subject);
        $total = count($questions);
        $correct = 0;
        foreach ($questions as $q) {
            $qid = $q['id'] ?? null;
            if ($qid !== null && isset($answers[$qid]) && trim($answers[$qid]) == trim($q['correct'])) {
                $correct++;
            }
        }
        $scorePercent = $total > 0 ? (int) round(($correct / $total) * 100) : 0;
        return ['correct' => $correct, 'total' => $total, 'percent' => $scorePercent];
    }

    public function recordResult(string $email, string $subject, int $scorePercent): array
    {
        $attempt = 1 + (int) $this->em->createQueryBuilder()
            ->select('COUNT(r.id)')
            ->from(ExamResult::class, 'r')
            ->andWhere('LOWER(r.email) = :email')
            ->andWhere('r.subject = :subject')
            ->setParameter('email', mb_strtolower($email))
            ->setParameter('subject', $subject)
            ->getQuery()
            ->getSingleScalarResult();

        $certificatePath = null;
        $passed = $scorePercent >= 50;
        if ($passed) {
            $certificatePath = $this->generateCertificate($email, $subject, $scorePercent);
        }

        $result = (new ExamResult())
            ->setEmail($email)
            ->setSubject($subject)
            ->setScore($scorePercent)
            ->setAttempt($attempt)
            ->setTakenAt(new \DateTimeImmutable())
            ->setCertificatePath($certificatePath);

        $this->em->persist($result);
        $this->em->flush();

        return ['attempt' => $attempt, 'passed' => $passed, 'certificate' => $certificatePath];
    }

    private function generateCertificate(string $email, string $subject, int $scorePercent): string
    {
        $filename = sprintf('%s_%s_%s.txt', preg_replace('/[^a-z0-9\-_]/i', '_', $email), $subject, (new \DateTimeImmutable())->format('YmdHis'));
        $path = $this->certDir . '/' . $filename;
        $content = sprintf("Certificate of Completion\n\nStudent: %s\nSubject: %s\nScore: %d%%\nDate: %s\n", $email, $subject, $scorePercent, (new \DateTimeImmutable())->format('Y-m-d H:i:s'));
        file_put_contents($path, $content);
        // return web-accessible path
        return '/uploads/certificates/' . $filename;
    }

    public function remainingAttempts(string $email, string $subject): int
    {
        $attempts = (int) $this->em->createQueryBuilder()
            ->select('COUNT(r.id)')
            ->from(ExamResult::class, 'r')
            ->andWhere('LOWER(r.email) = :email')
            ->andWhere('r.subject = :subject')
            ->setParameter('email', mb_strtolower($email))
            ->setParameter('subject', $subject)
            ->getQuery()
            ->getSingleScalarResult();

        return max(0, 2 - $attempts);
    }

    /**
     * Return the last recorded attempt for a student and subject, or null.
     * Returned array keys: email, subject, score (percent), attempt, taken_at, certificate_path
     */
    public function getLastRecord(string $email, string $subject): ?array
    {
        $last = $this->em->createQueryBuilder()
            ->select('r')
            ->from(ExamResult::class, 'r')
            ->andWhere('LOWER(r.email) = :email')
            ->andWhere('r.subject = :subject')
            ->setParameter('email', mb_strtolower($email))
            ->setParameter('subject', $subject)
            ->orderBy('r.attempt', 'DESC')
            ->addOrderBy('r.takenAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        if (!$last instanceof ExamResult) {
            return null;
        }

        return [
            'email' => $last->getEmail(),
            'subject' => $last->getSubject(),
            'score' => (string) $last->getScore(),
            'attempt' => (string) $last->getAttempt(),
            'taken_at' => $last->getTakenAt()?->format('c'),
            'certificate_path' => $last->getCertificatePath() ?? '',
        ];
    }

    public function hasPassed(string $email, string $subject): bool
    {
        $count = (int) $this->em->createQueryBuilder()
            ->select('COUNT(r.id)')
            ->from(ExamResult::class, 'r')
            ->andWhere('LOWER(r.email) = :email')
            ->andWhere('r.subject = :subject')
            ->andWhere('r.score >= 50')
            ->setParameter('email', mb_strtolower($email))
            ->setParameter('subject', $subject)
            ->getQuery()
            ->getSingleScalarResult();

        return $count > 0;
    }
}
