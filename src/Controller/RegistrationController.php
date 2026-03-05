<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\RegistrationFormType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\UserAuthenticatorInterface;

class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register')]
    public function register(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $entityManager
    ): Response {
        // If user is already logged in, redirect to home
        if ($this->getUser()) {
            return $this->redirectToRoute('home');
        }

        // Handle POST request
        if ($request->isMethod('POST')) {
            $name = trim($request->request->get('name', ''));
            $parts = $name !== '' ? preg_split('/\s+/', $name) : [];

            $firstName = $parts[0] ?? '';
            $lastName = count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : '';
            $email = $request->request->get('email');
            $passwordFirst = $request->request->get('password1');
            $passwordSecond = $request->request->get('password2');
            $termsAccepted = $request->request->get('terms'); // checkbox (optional)

            $errors = [];


            // Basic validation
            // First name validation
            if (empty($firstName)) {
                $errors[] = 'First name is required.';
            } elseif (strlen($firstName) < 2) {
                $errors[] = 'First name must be at least 2 characters.';
            } elseif (!preg_match('/^[a-zA-ZÀ-ÿ\- ]+$/', $firstName)) {
                $errors[] = 'First name contains invalid characters.';
            }

            // Last name validation
            if (empty($lastName)) {
                $errors[] = 'Last name is required.';
            } elseif (strlen($lastName) < 2) {
                $errors[] = 'Last name must be at least 2 characters.';
            } elseif (!preg_match('/^[a-zA-ZÀ-ÿ\- ]+$/', $lastName)) {
                $errors[] = 'Last name contains invalid characters.';
            }


            if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Please enter a valid email.';
            }

            if (!$passwordFirst || strlen($passwordFirst) < 6) {
                $errors[] = 'Password must be at least 6 characters.';
            }

            if ($passwordFirst !== $passwordSecond) {
                $errors[] = 'Passwords do not match.';
            }

            if (!$termsAccepted) {
                $errors[] = 'You must accept the terms of service.';
            }

            // Check if email already exists
            $existingUser = $entityManager->getRepository(User::class)->findOneBy(['email' => $email]);
            if ($existingUser) {
                $errors[] = 'This email is already registered.';
            }

            if (empty($errors)) {
                // Create new User
                $user = new User();
                $user->setName($firstName);
                $user->setLastName($lastName);
                $user->setEmail($email);
                $user->setPassword(
                    $passwordHasher->hashPassword($user, $passwordFirst)
                );
                // Set default role (e.g., ROLE_STUDENT)
                $user->setRoles(['ROLE_STUDENT']);

                $entityManager->persist($user);
                $entityManager->flush();

                $this->addFlash('success', 'Registration successful! You can now log in.');

                return $this->redirectToRoute('app_login');
            }

            // If errors exist, display them
            foreach ($errors as $error) {
                $this->addFlash('error', $error);
            }
        }

        // Render the new HTML form
        return $this->render('registration/register.html.twig');
    }

}
