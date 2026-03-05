<?php

namespace App\Service;
use App\Entity\Produit;


final class ProductManager
{
    public function validate(Produit $product): bool
    {
        if ($product->getPrix() < 0) {
            throw new \Exception("price must be > 0");
        }
        if ($product->getStock() < 0) {
            throw new \Exception("quantity must be > 0");
        }
        if (empty($product->getNom())) {
            throw new \Exception("product name must not be empty");
        }

        return true;
    }




}
