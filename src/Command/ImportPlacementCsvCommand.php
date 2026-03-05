<?php

namespace App\Command;

use App\Entity\PlacementQuestion;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:import-placement-csv')]
class ImportPlacementCsvCommand extends Command
{
    public function __construct(private ManagerRegistry $doctrine)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('path', InputArgument::REQUIRED, 'CSV file path');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $path = $input->getArgument('path');
        if (!file_exists($path)) {
            $output->writeln('<error>File not found: '.$path.'</error>');
            return Command::FAILURE;
        }

        $rows = array_map('str_getcsv', file($path));
        $header = array_shift($rows);
        $em = $this->doctrine->getManager();
        $count = 0;
        foreach ($rows as $row) {
            $data = array_combine($header, $row);
            $q = new PlacementQuestion();
            $q->setLanguage($data['language'] ?? ($data['lang'] ?? 'english'));
            $q->setLevel($data['level'] ?? ($data['difficulty'] ?? 'A1'));
            $q->setQuestion($data['question'] ?? '');
            $q->setOption1($data['option_1'] ?? null);
            $q->setOption2($data['option_2'] ?? null);
            $q->setOption3($data['option_3'] ?? null);
            $q->setOption4($data['option_4'] ?? null);
            $q->setCorrect($data['correct'] ?? '');
            $em->persist($q);
            $count++;
            if ($count % 50 === 0) $em->flush();
        }
        $em->flush();
        $output->writeln(sprintf('<info>Imported %d questions</info>', $count));
        return Command::SUCCESS;
    }
}
