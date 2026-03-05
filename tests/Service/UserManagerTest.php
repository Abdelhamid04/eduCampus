<?php

namespace App\Tests\Service;

use App\Entity\User;
use App\Service\UserManager;
use PHPUnit\Framework\TestCase;

class UserManagerTest extends TestCase
{
    private UserManager $manager;

    protected function setUp(): void
    {
        $this->manager = new UserManager();
    }

    public function testValidUser(): void
    {
        $user = new User();
        $user->setName('John Doe');
        $user->setEmail('john.doe@gmail.com');
        $user->setRoles(['ROLE_STUDENT']);

        $this->assertTrue($this->manager->validate($user));
    }

    public function testUserWithEmptyName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $user = new User();
        $user->setEmail('john.doe@gmail.com');
        $user->setRoles(['ROLE_STUDENT']);

        $this->manager->validate($user);
    }

    public function testUserWithEmptyEmail(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $user = new User();
        $user->setName('John Doe');
        $user->setRoles(['ROLE_STUDENT']);

        $this->manager->validate($user);
    }

    public function testUserWithInvalidEmail(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $user = new User();
        $user->setName('John Doe');
        $user->setEmail('invalid_email');
        $user->setRoles(['ROLE_STUDENT']);

        $this->manager->validate($user);
    }

    public function testUserWithNoRoles(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $user = new User();
        $user->setName('John Doe');
        $user->setEmail('john.doe@gmail.com');
        // $user->setRoles(['ROLE_STUDENT']);
        $user->setRoles(['']);


        $this->manager->validate($user);
    }

    public function testUserWithInvalidRole(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $user = new User();
        $user->setName('John Doe');
        $user->setEmail('john.doe@gmail.com');
        $user->setRoles(['ROLE_SUPER_ADMIN']); // Not allowed

        $this->manager->validate($user);
    }
}
