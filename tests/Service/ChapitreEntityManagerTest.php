<?php

namespace App\Tests\Service;

use App\Entity\Chapitre;
use App\Entity\Cours;
use App\Service\ChapitreEntityManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ChapitreEntityManagerTest extends TestCase
{
    public function testValidateRequiredFieldsWithValidChapitre(): void
    {
        $chapitre = $this->createValidChapitre();
        $manager = new ChapitreEntityManager();

        $this->assertTrue($manager->validateRequiredFields($chapitre));
    }

    #[DataProvider('missingRequiredFieldsProvider')]
    public function testValidateRequiredFieldsThrowsForMissingField(callable $mutator, string $expectedMessage): void
    {
        $chapitre = $this->createValidChapitre();
        $mutator($chapitre);

        $manager = new ChapitreEntityManager();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);
        $manager->validateRequiredFields($chapitre);
    }

    public static function missingRequiredFieldsProvider(): array
    {
        return [
            'titre missing' => [
                static fn (Chapitre $chapitre) => $chapitre->setTitre(''),
                'titre is required',
            ],
            'ordre missing' => [
                static fn (Chapitre $chapitre) => $chapitre->setOrdre(null),
                'ordre is required',
            ],
            'description missing' => [
                static fn (Chapitre $chapitre) => $chapitre->setDescription(''),
                'description is required',
            ],
            'cours missing' => [
                static fn (Chapitre $chapitre) => $chapitre->setCours(null),
                'cours is required',
            ],
        ];
    }

    private function createValidChapitre(): Chapitre
    {
        $cours = (new Cours())
            ->setTitre('Cours parent')
            ->setDescription('Description valide du cours parent.')
            ->setNiveau('Beginner')
            ->setDomaine('Informatique');

        return (new Chapitre())
            ->setTitre('Chapitre test')
            ->setOrdre(1)
            ->setDescription('Description de chapitre valide.')
            ->setCours($cours);
    }
}
