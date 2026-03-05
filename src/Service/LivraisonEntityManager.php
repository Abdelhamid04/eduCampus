<?php

namespace App\Service;
use App\Entity\Livraison;


final class LivraisonEntityManager
{
    public function validate(Livraison $livraison): bool
    {
        if (empty($livraison->getAdresse())) {
            throw new \Exception("address must not be empty");
        }
        if ($livraison->getPhoneNumber() < 0) {
            throw new \Exception("phone number must be valid");
        }

        return true;
    }




}
