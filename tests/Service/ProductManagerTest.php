<?php

namespace App\Tests;

use App\Entity\Produit;
use App\Service\ProductManager;
use PHPUnit\Framework\TestCase;

class ProductManagerTest extends TestCase
{
    public function testValidProduct(): void
    {
        $product = new Produit();
        $product->setNom("Test Product");
        $product->setPrix(10.0);
        $product->setStock(5);

        $manager = new ProductManager();
        $this->assertTrue($manager->validate($product));
    }

    public function testInvalidProduct(): void
    {
        $product = new Produit();
        $product->setNom("");
        $product->setPrix(-5.0);
        $product->setStock(-1);

        $manager = new ProductManager();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage("price must be > 0");
        $manager->validate($product);
    }
}
