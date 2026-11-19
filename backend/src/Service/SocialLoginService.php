<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Connexion avec Google / Apple (19/11/2026).
 *
 * Le navigateur obtient un "ID token" (JWT signé par Google ou Apple) via le
 * bouton officiel de chaque fournisseur, puis l'envoie ici. On ne fait JAMAIS
 * confiance à son contenu sans l'avoir vérifié :
 *  - Google : vérification par l'endpoint officiel tokeninfo de Google
 *    (signature, expiration), puis audience = notre GOOGLE_CLIENT_ID et
 *    email vérifié.
 *  - Apple : signature RS256 vérifiée avec les clés publiques d'Apple
 *    (https://appleid.apple.com/auth/keys, mises en cache 12 h), puis
 *    émetteur, audience = notre APPLE_CLIENT_ID (Services ID) et expiration.
 *
 * Le compte Tennly est ensuite retrouvé par email, ou créé (mot de passe
 * aléatoire inutilisable : la personne peut toujours en définir un via
 * "mot de passe oublié").
 *
 * Tant que GOOGLE_CLIENT_ID / APPLE_CLIENT_ID sont vides (.env), le
 * fournisseur correspondant est considéré comme désactivé.
 */
final class SocialLoginService
{
    private const APPLE_ISSUER = 'https://appleid.apple.com';
    private const APPLE_KEYS_URL = 'https://appleid.apple.com/auth/keys';
    private const GOOGLE_TOKENINFO_URL = 'https://oauth2.googleapis.com/tokeninfo';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CacheInterface $cache,
        private readonly UserRepository $userRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        #[Autowire('%env(default::GOOGLE_CLIENT_ID)%')]
        private readonly ?string $googleClientId = null,
        #[Autowire('%env(default::APPLE_CLIENT_ID)%')]
        private readonly ?string $appleClientId = null,
    ) {
    }

    public function isEnabled(string $provider): bool
    {
        return match ($provider) {
            'google' => '' !== trim((string) $this->googleClientId),
            'apple' => '' !== trim((string) $this->appleClientId),
            default => false,
        };
    }

    /**
     * @return array{email: string, firstName: ?string, lastName: ?string}
     *
     * @throws SocialLoginException
     */
    public function verifyGoogle(string $idToken): array
    {
        try {
            $response = $this->httpClient->request('GET', self::GOOGLE_TOKENINFO_URL, [
                'query' => ['id_token' => $idToken],
                'timeout' => 8,
            ]);
            if (200 !== $response->getStatusCode()) {
                throw new SocialLoginException('Jeton Google invalide.');
            }
            $claims = $response->toArray();
        } catch (SocialLoginException $e) {
            throw $e;
        } catch (\Throwable) {
            throw new SocialLoginException('Impossible de vérifier la connexion Google pour le moment.');
        }

        if (($claims['aud'] ?? null) !== trim((string) $this->googleClientId)) {
            throw new SocialLoginException('Jeton Google destiné à une autre application.');
        }
        if (!\in_array($claims['iss'] ?? null, ['accounts.google.com', 'https://accounts.google.com'], true)) {
            throw new SocialLoginException('Jeton Google invalide.');
        }
        if ((int) ($claims['exp'] ?? 0) < time()) {
            throw new SocialLoginException('Connexion Google expirée, réessaie.');
        }
        $email = $claims['email'] ?? null;
        $verified = $claims['email_verified'] ?? null;
        if (!\is_string($email) || !\in_array($verified, [true, 'true'], true)) {
            throw new SocialLoginException('Ton adresse Google doit être vérifiée.');
        }

        return [
            'email' => $email,
            'firstName' => isset($claims['given_name']) ? (string) $claims['given_name'] : null,
            'lastName' => isset($claims['family_name']) ? (string) $claims['family_name'] : null,
        ];
    }

    /**
     * @return array{email: string, firstName: ?string, lastName: ?string}
     *
     * @throws SocialLoginException
     */
    public function verifyApple(string $idToken, ?string $firstName = null, ?string $lastName = null): array
    {
        $parts = explode('.', $idToken);
        if (3 !== \count($parts)) {
            throw new SocialLoginException('Jeton Apple invalide.');
        }
        [$h64, $p64, $s64] = $parts;
        $header = json_decode(self::b64urlDecode($h64), true);
        $claims = json_decode(self::b64urlDecode($p64), true);
        $signature = self::b64urlDecode($s64);
        if (!\is_array($header) || !\is_array($claims) || 'RS256' !== ($header['alg'] ?? null) || !isset($header['kid'])) {
            throw new SocialLoginException('Jeton Apple invalide.');
        }

        $pem = $this->applePublicKeyPem((string) $header['kid']);
        if (null === $pem || 1 !== openssl_verify($h64.'.'.$p64, $signature, $pem, \OPENSSL_ALGO_SHA256)) {
            throw new SocialLoginException('Signature Apple invalide.');
        }
        if (self::APPLE_ISSUER !== ($claims['iss'] ?? null)) {
            throw new SocialLoginException('Jeton Apple invalide.');
        }
        $aud = $claims['aud'] ?? null;
        $expected = trim((string) $this->appleClientId);
        if (!($aud === $expected || (\is_array($aud) && \in_array($expected, $aud, true)))) {
            throw new SocialLoginException('Jeton Apple destiné à une autre application.');
        }
        if ((int) ($claims['exp'] ?? 0) < time()) {
            throw new SocialLoginException('Connexion Apple expirée, réessaie.');
        }
        $email = $claims['email'] ?? null;
        if (!\is_string($email) || '' === $email) {
            throw new SocialLoginException('Apple n’a pas transmis d’adresse email.');
        }

        // Apple n'envoie le nom qu'à la toute première connexion, côté
        // navigateur (jamais dans le jeton) : on le reçoit à part.
        return ['email' => $email, 'firstName' => $firstName, 'lastName' => $lastName];
    }

    /**
     * Retrouve le compte par email (insensible à la casse), sinon le crée.
     */
    public function findOrCreateUser(string $email, ?string $firstName, ?string $lastName): User
    {
        $email = mb_strtolower(trim($email));
        $user = $this->userRepository->createQueryBuilder('u')
            ->where('LOWER(u.email) = :email')
            ->setParameter('email', $email)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
        if ($user instanceof User) {
            return $user;
        }

        $local = explode('@', $email)[0];
        $user = new User();
        $user->setEmail($email);
        $user->setFirstName(self::cleanName($firstName) ?? ucfirst(mb_substr($local, 0, 100)));
        $user->setLastName(self::cleanName($lastName) ?? '');
        $user->setPassword($this->passwordHasher->hashPassword($user, bin2hex(random_bytes(32))));

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function applePublicKeyPem(string $kid): ?string
    {
        $keys = $this->cache->get('apple_signin_jwks', function (ItemInterface $item): array {
            $item->expiresAfter(43200);
            try {
                return $this->httpClient->request('GET', self::APPLE_KEYS_URL, ['timeout' => 8])->toArray()['keys'] ?? [];
            } catch (\Throwable) {
                $item->expiresAfter(60);

                return [];
            }
        });
        foreach ($keys as $jwk) {
            if (($jwk['kid'] ?? null) === $kid && 'RSA' === ($jwk['kty'] ?? null)) {
                return self::rsaJwkToPem((string) $jwk['n'], (string) $jwk['e']);
            }
        }

        return null;
    }

    /** Convertit une clé publique RSA au format JWK (n, e) en PEM. */
    private static function rsaJwkToPem(string $n, string $e): string
    {
        $modulus = self::b64urlDecode($n);
        $exponent = self::b64urlDecode($e);
        if (\ord($modulus[0]) > 0x7F) {
            $modulus = "\x00".$modulus;
        }
        if (\ord($exponent[0]) > 0x7F) {
            $exponent = "\x00".$exponent;
        }
        $rsaKey = self::der(0x30, self::der(0x02, $modulus).self::der(0x02, $exponent));
        $algo = self::der(0x30, self::der(0x06, "\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01").self::der(0x05, ''));
        $spki = self::der(0x30, $algo.self::der(0x03, "\x00".$rsaKey));

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    private static function der(int $tag, string $value): string
    {
        $len = \strlen($value);
        if ($len < 0x80) {
            $lenBytes = \chr($len);
        } else {
            $bytes = ltrim(pack('N', $len), "\x00");
            $lenBytes = \chr(0x80 | \strlen($bytes)).$bytes;
        }

        return \chr($tag).$lenBytes.$value;
    }

    private static function b64urlDecode(string $data): string
    {
        $data = strtr($data, '-_', '+/');
        $pad = \strlen($data) % 4;
        if ($pad) {
            $data .= str_repeat('=', 4 - $pad);
        }

        return (string) base64_decode($data, true);
    }

    private static function cleanName(?string $name): ?string
    {
        $name = trim((string) $name);

        return '' === $name ? null : mb_substr($name, 0, 100);
    }
}
