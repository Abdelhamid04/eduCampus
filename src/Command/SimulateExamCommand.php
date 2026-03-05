<?php

namespace App\Command;

use App\Service\ExamService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:simulate-exam')]
class SimulateExamCommand extends Command
{
    public function __construct(private ExamService $examService)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Student email')
            ->addArgument('subject', InputArgument::REQUIRED, 'Exam subject (filename without .csv)')
            ->addArgument('mode', InputArgument::OPTIONAL, 'Mode: pass|fail|random', 'pass');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $email = $input->getArgument('email');
        $subject = $input->getArgument('subject');
        $mode = $input->getArgument('mode');

        $questions = $this->examService->getQuestions($subject);
        if (empty($questions)) {
            $output->writeln('<error>No questions found for subject '.$subject.'</error>');
            return Command::FAILURE;
        }

        $answers = [];
        foreach ($questions as $q) {
            $id = $q['id'] ?? null;
            if (!$id) continue;
            if ($mode === 'pass') {
                $answers[$id] = $q['correct'];
            } elseif ($mode === 'fail') {
                // pick an incorrect option if available
                $opts = [$q['option_1'], $q['option_2'], $q['option_3'], $q['option_4']];
                foreach ($opts as $opt) {
                    if (trim($opt) !== trim($q['correct'])) { $answers[$id] = $opt; break; }
                }
            } else {
                // random
                $opts = [$q['option_1'], $q['option_2'], $q['option_3'], $q['option_4']];
                $answers[$id] = $opts[array_rand($opts)];
            }
        }

        $grade = $this->examService->grade($subject, $answers);
        $record = $this->examService->recordResult($email, $subject, $grade['percent']);

        $output->writeln(sprintf('Email: %s', $email));
        $output->writeln(sprintf('Subject: %s', $subject));
        $output->writeln(sprintf('Score: %d%% (%d/%d)', $grade['percent'], $grade['correct'], $grade['total']));
        $output->writeln(sprintf('Attempt: %d', $record['attempt']));
        $output->writeln(sprintf('Passed: %s', $record['passed'] ? 'yes' : 'no'));
        if ($record['passed']) {
            $output->writeln(sprintf('Certificate: %s', $record['certificate']));
        } else {
            $remaining = $this->examService->remainingAttempts($email, $subject);
            $output->writeln(sprintf('Remaining attempts: %d', $remaining));
        }

        return Command::SUCCESS;
    }
}
