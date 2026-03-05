<?php

namespace App\Security;

use App\Service\PlacementService;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractLoginFormAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Symfony\Component\Security\Http\Util\TargetPathTrait;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
class LoginAuthenticator extends AbstractLoginFormAuthenticator
{
    use TargetPathTrait;

    public const LOGIN_ROUTE = 'app_login';

    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        private AuthorizationCheckerInterface $authorizationChecker,
        private PlacementService $placementService,
        private HttpClientInterface $httpClient,
        #[Autowire('%env(RECAPTCHA_SECRET_KEY)%')]
        private string $recaptchaSecretKey
    ) {
    }

    public function authenticate(Request $request): Passport
    {
        $payload = $request->getPayload();

        $email = $payload->getString('email');
        $password = $payload->getString('password');
        $csrfToken = $payload->getString('_csrf_token');

        // 🔐 1️⃣ Get captcha response
        $recaptchaResponse = $payload->getString('g-recaptcha-response');

        if (!$recaptchaResponse) {
            throw new CustomUserMessageAuthenticationException('Please complete the CAPTCHA.');
        }

        // 🔐 2️⃣ Verify with Google
        $response = $this->httpClient->request(
            'POST',
            'https://www.google.com/recaptcha/api/siteverify',
            [
                'body' => [
                    'secret' => $this->recaptchaSecretKey,
                    'response' => $recaptchaResponse,
                    'remoteip' => $request->getClientIp(),
                ]
            ]
        );

        $result = $response->toArray();

        if (!$result['success']) {
            throw new CustomUserMessageAuthenticationException('Invalid CAPTCHA. Please try again.');
        }

        // ✅ Save last username
        $request->getSession()->set(
            SecurityRequestAttributes::LAST_USERNAME,
            $email
        );

        // ✅ Continue normal authentication
        return new Passport(
            new UserBadge($email),
            new PasswordCredentials($password),
            [
                new CsrfTokenBadge('authenticate', $csrfToken),
                new RememberMeBadge(),
            ]
        );
    }
    public function onAuthenticationSuccess(
        Request $request,
        TokenInterface $token,
        string $firewallName
    ): ?Response {
        if ($targetPath = $this->getTargetPath($request->getSession(), $firewallName)) {
            return new RedirectResponse($targetPath);
        }

        if ($this->authorizationChecker->isGranted('ROLE_ADMIN')) {
            return new RedirectResponse(
                $this->urlGenerator->generate('admin_dashboard')
            );
        }

        if ($this->authorizationChecker->isGranted('ROLE_TEACHER')) {
            return new RedirectResponse(
                $this->urlGenerator->generate('app_dashboard')
            );
        }

        if ($this->authorizationChecker->isGranted('ROLE_STUDENT')) {
            $user = $token->getUser();

            if ($user && method_exists($user, 'getUserIdentifier')) {
                $email = $user->getUserIdentifier();

                if (!$this->placementService->hasTaken($email)) {
                    return new RedirectResponse(
                        $this->urlGenerator->generate('placement_test')
                    );
                }
            }

            return new RedirectResponse(
                $this->urlGenerator->generate('home')
            );
        }

        return new RedirectResponse(
            $this->urlGenerator->generate('home')
        );
    }

    protected function getLoginUrl(Request $request): string
    {
        return $this->urlGenerator->generate(self::LOGIN_ROUTE);
    }
}
