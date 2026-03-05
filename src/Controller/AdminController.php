<?php

// src/Controller/AdminController.php
namespace App\Controller;

use App\Entity\User;
use App\Form\UserType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
#[Route('/admin')]
class AdminController extends AbstractController
{
    #[Route('/', name: 'admin_dashboard')]
    public function dashboard(UserRepository $userRepository): Response
    {
        $users = $userRepository->findAll();
        $teachers = array_filter($users, fn($u) => in_array('ROLE_TEACHER', $u->getRoles()));
        $totalUsers = count($users);
        $totalAdmins = count(array_filter($users, fn($u) => in_array('ROLE_ADMIN', $u->getRoles())));
        $totalStudents = count(array_filter($users, fn($u) => in_array('ROLE_STUDENT', $u->getRoles())));
        $totalTeachers = count(array_filter($users, fn($u) => in_array('ROLE_TEACHER', $u->getRoles())));

        return $this->render('admin/dashboard.html.twig', [
            'users' => $users,
            'teachers' => $teachers,
            'totalUsers' => $totalUsers,
            'totalAdmins' => $totalAdmins,
            'totalStudents' => $totalStudents,
            'totalTeachers' => $totalTeachers,
        ]);
    }


    #[Route('/teacherList', name: 'admin_teacher_list')]
    public function teacherList(
        Request $request,
        UserRepository $userRepository
    ): Response {

        $search = $request->query->get('search', '');
        $page = max(1, $request->query->getInt('page', 1));
        $limit = 10;
        $offset = ($page - 1) * $limit;

        // Custom repository method (we'll create it below)
        $teachers = $userRepository->findTeachersWithSearch($search, $limit, $offset);
        $totalTeachers = $userRepository->countTeachersWithSearch($search);

        $totalPages = ceil($totalTeachers / $limit);

        return $this->render('admin/teacher-list.html.twig', [
            'teachers' => $teachers,
            'totalTeachers' => $totalTeachers,
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'search' => $search
        ]);
    }

    #[Route('/studentList', name: 'admin_student_list')]
    public function studentList(
        Request $request,
        UserRepository $userRepository
    ): Response {

        $search = $request->query->get('search', '');
        $page = max(1, $request->query->getInt('page', 1));
        $limit = 10;
        $offset = ($page - 1) * $limit;

        $students = $userRepository->findStudentsWithSearch($search, $limit, $offset);
        $totalStudents = $userRepository->countStudentsWithSearch($search);

        $totalPages = ceil($totalStudents / $limit);

        return $this->render('admin/student-list.html.twig', [
            'students' => $students,
            'totalStudents' => $totalStudents,
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'search' => $search
        ]);
    }



    #[Route('/user/new', name: 'admin_user_new')]
    public function new(Request $request, EntityManagerInterface $em, UserPasswordHasherInterface $passwordHasher): Response
    {
        $user = new User();
        $form = $this->createForm(UserType::class, $user);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $hashedPassword = $passwordHasher->hashPassword($user, $user->getPassword());
            $user->setPassword($hashedPassword);

            $em->persist($user);
            $em->flush();

            $this->addFlash('success', 'User created successfully!');
            return $this->redirectToRoute('admin_dashboard');
        }

        return $this->render('admin/user_form.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/user/edit/{id}', name: 'admin_user_edit')]
    public function edit(
        User $user,
        Request $request,
        EntityManagerInterface $em,
        UserPasswordHasherInterface $passwordHasher
    ): Response {
        // Keep the current hashed password
        $currentPassword = $user->getPassword() ?? '';

        $form = $this->createForm(UserType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            // If a new password is provided
            if ($user->getPassword()) {
                $hashedPassword = $passwordHasher->hashPassword(
                    $user,
                    $user->getPassword()
                );
                $user->setPassword($hashedPassword);
            } else {
                // Restore old password
                $user->setPassword($currentPassword);
            }

            $em->flush();
            $this->addFlash('success', 'User updated successfully!');
            return $this->redirectToRoute('admin_dashboard');
        }

        return $this->render('admin/user_form.html.twig', [
            'form' => $form->createView(),
        ]);
    }


    #[Route('/user/delete/{id}', name: 'admin_user_delete', methods: ['POST'])]
    public function delete(User $user, EntityManagerInterface $em): Response
    {
        $em->remove($user);
        $em->flush();
        $this->addFlash('success', 'User deleted successfully!');
        return $this->redirectToRoute('admin_dashboard');
    }
}
