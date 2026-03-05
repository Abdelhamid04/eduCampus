<?php

namespace App\Tests;

use App\Entity\Livraison;
use App\Entity\Produit;
use App\Service\LivraisonEntityManager;
use PHPUnit\Framework\TestCase;

class LivraisonManagerTest extends TestCase
{
    public function testValidLivraison(): void
    {
        $livraison = new Livraison();
        $livraison->setAdresse("123 Test Street");
        $livraison->setPhoneNumber(1234567890);

        $manager = new LivraisonEntityManager();
        $this->assertTrue($manager->validate($livraison));
    }

    public function testInvalidLivraison(): void
    {
        $livraison = new Livraison();
        $livraison->setAdresse("");
        $livraison->setPhoneNumber(-1);

        $manager = new LivraisonEntityManager();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage("address must not be empty");
        $manager->validate($livraison);
    }
}
