<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\AnalyticsRecorder;
use App\Service\SocialLoginException;
use App\Service\SocialLoginService;
use Gesdinet\JWTRefreshTokenBundle\Generator\RefreshTokenGeneratorInterface;
use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * POST /api/auth/google  { "credential": "<ID token Google>" }
 * POST /api/auth/apple   { "idToken": "<ID token Apple>", "firstName": "…", "lastName": "…" }
 *
 * Connexion avec Google / Apple (19/11/2026). Répond exactement comme
 * /api/login_check ({ token, refresh_token }) pour que le frontend stocke la
 * session de la même façon (voir api.loginWithGoogle / loginWithApple dans
 * frontend/src/api/client.js). 503 tant que le fournisseur n'est pas
 * configuré (.env), 401 si le jeton ne passe pas les vérifications.
 */
final class SocialLoginController extends AbstractController
{
    public function __construct(
        private readonly SocialLoginService $socialLogin,
        private readonly JWTTokenManagerInterface $jwtManager,
        private readonly RefreshTokenGeneratorInterface $refreshTokenGenerator,
        private readonly RefreshTokenManagerInterface $refreshTokenManager,
        private readonly AnalyticsRecorder $analytics,
        #[Autowire('%gesdinet_jwt_refresh_token.ttl%')]
        private readonly int $refreshTtl = 2592000,
    ) {
    }

    #[Route('/api/auth/google', name: 'auth_google', methods: ['POST'])]
    public function google(Request $request): JsonResponse
    {
        if (!$this->socialLogin->isEnabled('google')) {
            return $this->json(['detail' => 'La connexion avec Google arrive très bientôt.'], Response::HTTP_SERVICE_UNAVAILABLE);
        }
        $payload = json_decode($request->getContent(), true);
        $credential = \is_array($payload) && \is_string($payload['credential'] ?? null) ? $payload['credential'] : '';
        if ('' === $credential) {
            return $this->json(['detail' => 'Jeton Google manquant.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $identity = $this->socialLogin->verifyGoogle($credential);
        } catch (SocialLoginException $e) {
            return $this->json(['detail' => $e->getMessage()], Response::HTTP_UNAUTHORIZED);
        }

        return $this->issueTokens($identity, 'google');
    }

    #[Route('/api/auth/apple', name: 'auth_apple', methods: ['POST'])]
    public function apple(Request $request): JsonResponse
    {
        if (!$this->socialLogin->isEnabled('apple')) {
            return $this->json(['detail' => 'La connexion avec Apple arrive très bientôt.'], Response::HTTP_SERVICE_UNAVAILABLE);
        }
        $payload = json_decode($request->getContent(), true);
        $idToken = \is_array($payload) && \is_string($payload['idToken'] ?? null) ? $payload['idToken'] : '';
        if ('' === $idToken) {
            return $this->json(['detail' => 'Jeton Apple manquant.'], Response::HTTP_BAD_REQUEST);
        }
        $firstName = \is_string($payload['firstName'] ?? null) ? $payload['firstName'] : null;
        $lastName = \is_string($payload['lastName'] ?? null) ? $payload['lastName'] : null;

        try {
            $identity = $this->socialLogin->verifyApple($idToken, $firstName, $lastName);
        } catch (SocialLoginException $e) {
            return $this->json(['detail' => $e->getMessage()], Response::HTTP_UNAUTHORIZED);
        }

        return $this->issueTokens($identity, 'apple');
    }

    /**
     * @param array{email: string, firstName: ?string, lastName: ?string} $identity
     * @param 'google'|'apple' $method
     */
    private function issueTokens(array $identity, string $method): JsonResponse
    {
        $user = $this->socialLogin->findOrCreateUser($identity['email'], $identity['firstName'], $identity['lastName']);
        $this->analytics->recordLogin($user, $method);

        $refreshToken = $this->refreshTokenGenerator->createForUserWithTtl($user, $this->refreshTtl);
        $this->refreshTokenManager->save($refreshToken);

        return $this->json([
            'token' => $this->jwtManager->create($user),
            'refresh_token' => $refreshToken->getRefreshToken(),
        ]);
    }
}
