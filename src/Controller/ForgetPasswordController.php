<?php


namespace App\Controller;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;


final class ForgetPasswordController extends AbstractController
{
    #[Route('/forget/password', name: 'app_forget_password')]
    public function index(Request $request, MailerInterface $mailer, EntityManagerInterface $em): Response
    {
        if ($request->isMethod('POST')) {
            $email = $request->request->get('email');
            $user = $em->getRepository(User::class)->findOneBy(['email' => $email]);

            if ($user) {
                // Generate a secure token
                $resetToken = Uuid::v4()->toRfc4122();
                $user->setResetToken($resetToken);
                $user->setResetTokenExpiresAt(new \DateTime('+1 hour'));
                $em->flush();
                $transport = Transport::fromDsn($_ENV['MAILER_DSN']);
                $mailerDirect = new Mailer($transport);
                // Send test email with Gmail SMTP
                $emailMessage = (new Email())
                    ->from('abdlahmid.ellab@gmail.com')
                    ->to($user->getEmail())
                    ->subject('Test Password Reset')
                    ->html(
                        '
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <title>Password Reset</title>
            <style>
                /* Simple inline Bootstrap-like styles for email */
                body { font-family: "Helvetica Neue", Helvetica, Arial, sans-serif; background-color: #f8f9fa; margin: 0; padding: 0; }
                .container { max-width: 600px; margin: 40px auto; background-color: #ffffff; padding: 30px; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
                h2 { color: #0d6efd; }
                p { color: #495057; font-size: 16px; line-height: 1.5; }
                .btn { display: inline-block; padding: 12px 20px; font-size: 16px; color: #fff; background-color: #0d6efd; text-decoration: none; border-radius: 6px; margin-top: 20px; }
                .footer { font-size: 12px; color: #6c757d; margin-top: 30px; }
            </style>
        </head>
        <body>
            <div class="container">
                <h2>Password Reset Request</h2>
                <p>Hello <strong>' . $user->getEmail() . '</strong>,</p>
                <p>We received a request to reset your password. Click the button below to reset it (valid for 1 hour):</p>
                <a href="http://127.0.0.1:8000/reset/password/' . $resetToken . '" class="btn">Reset Password</a>
                <p>If you did not request a password reset, please ignore this email.</p>
                <div class="footer">
                    &copy; ' . date('Y') . ' Your Company. All rights reserved.
                </div>
            </div>
        </body>
        </html>
    '
                    );


                // $mailer->send($emailMessage);
                $mailerDirect->send($emailMessage);
            }

            $this->addFlash('success', 'mail have been sent to this email address : ' . $email . ' (if it exists in our system). Please check your inbox.');
            return $this->redirectToRoute('app_forget_password');
        }

        return $this->render('forget_password/index.html.twig');
    }

    #[Route('/reset/password/{token}', name: 'app_reset_password')]
    public function reset(
        string $token,
        Request $request,
        EntityManagerInterface $em,
        UserPasswordHasherInterface $passwordHasher
    ): Response {
        $user = $em->getRepository(User::class)->findOneBy(['resetToken' => $token]);

        // Check if token exists and is not expired
        if (!$user || $user->getResetTokenExpiresAt() < new \DateTime()) {
            $this->addFlash('danger', 'This password reset link is invalid or has expired.');

            if ($this->getUser()) {
                // User is logged in → redirect to home
                return $this->redirectToRoute('app_home'); // replace 'app_home' with your homepage route
            } else {
                // User is not logged in → redirect to login
                return $this->redirectToRoute('app_forget_password');
            }
        }

        // Handle POST request with new password
        if ($request->isMethod('POST')) {
            $newPassword = $request->request->get('password');
            $confirmPassword = $request->request->get('confirm_password');

            if ($newPassword !== $confirmPassword) {
                $this->addFlash('danger', 'Passwords do not match.');
            } elseif (strlen($newPassword) < 6) {
                $this->addFlash('danger', 'Password must be at least 6 characters.');
            } else {
                // Hash the password
                $hashedPassword = $passwordHasher->hashPassword($user, $newPassword);
                $user->setPassword($hashedPassword);

                // Remove token and expiry
                $user->setResetToken(null);
                $user->setResetTokenExpiresAt(null);

                $em->flush();

                $this->addFlash('success', 'Your password has been successfully reset. You can now log in.');
                return $this->redirectToRoute('app_login');
            }
        }

        return $this->render('forget_password/reset.html.twig', [
            'token' => $token
        ]);
    }

}
