<?php

namespace App\Service;
use App\Entity\User;


final class UserManager
{
    private const ALLOWED_ROLES = [
        'ROLE_STUDENT',
        'ROLE_ADMIN',
        'ROLE_TEACHER',
        'ROLE_USER'
    ];
    public function validate(User $user): bool
    {
        // Name validation
        if (empty($user->getName())) {
            throw new \InvalidArgumentException("Name can't be empty");
        }

        // Email validation
        $email = $user->getEmail();

        if (empty($email)) {
            throw new \InvalidArgumentException("Email can't be empty");
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException("Email must be valid");
        }

        // Roles validation
        $roles = $user->getRoles();

        if (empty($roles)) {
            throw new \InvalidArgumentException("User must have at least one role");
        }

        foreach ($roles as $role) {
            if (!in_array($role, self::ALLOWED_ROLES)) {
                throw new \InvalidArgumentException(
                    "Invalid role: $role. Allowed roles are STUDENT, ADMIN or TEACHER."
                );
            }
        }

        return true;
    }




}
