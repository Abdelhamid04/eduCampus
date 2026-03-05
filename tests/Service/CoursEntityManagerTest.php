<?php

namespace App\Tests\Service;

use App\Entity\Cours;
use App\Service\CoursEntityManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CoursEntityManagerTest extends TestCase
{
    public function testValidateRequiredFieldsWithValidCours(): void
    {
        $cours = $this->createValidCours();
        $manager = new CoursEntityManager();

        $this->assertTrue($manager->validateRequiredFields($cours));
    }

    #[DataProvider('missingRequiredFieldsProvider')]
    public function testValidateRequiredFieldsThrowsForMissingField(callable $mutator, string $expectedMessage): void
    {
        $cours = $this->createValidCours();
        $mutator($cours);

        $manager = new CoursEntityManager();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);
        $manager->validateRequiredFields($cours);
    }

    public static function missingRequiredFieldsProvider(): array
    {
        return [
            'titre missing' => [
                static fn (Cours $cours) => $cours->setTitre(''),
                'titre is required',
            ],
            'description missing' => [
                static fn (Cours $cours) => $cours->setDescription(''),
                'description is required',
            ],
            'niveau missing' => [
                static fn (Cours $cours) => $cours->setNiveau(''),
                'niveau is required',
            ],
            'domaine missing' => [
                static fn (Cours $cours) => $cours->setDomaine(''),
                'domaine is required',
            ],
        ];
    }

    private function createValidCours(): Cours
    {
        return (new Cours())
            ->setTitre('Cours test')
            ->setDescription('Description de cours valide.')
            ->setNiveau('Beginner')
            ->setDomaine('Informatique');
    }
}
