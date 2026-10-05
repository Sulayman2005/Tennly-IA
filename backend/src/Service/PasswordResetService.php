<?php

namespace App\Service;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Mot de passe oublié (ForgotPasswordController / ResetPasswordController).
 *
 * Le token à usage unique voyage en clair dans l'email (c'est le principe
 * même du lien de réinitialisation), mais n'est JAMAIS stocké en clair en
 * base — seule son empreinte SHA-256 l'est (voir User::$resetPasswordTokenHash).
 * Ainsi, même une fuite de la base ne permettrait pas à quelqu'un de
 * réinitialiser un compte à partir des tokens stockés : il faudrait déjà
 * avoir intercepté l'email lui-même.
 */
class PasswordResetService
{
    private const TOKEN_TTL_MINUTES = 60;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MailerInterface $mailer,
        private readonly string $frontendBaseUrl,
        private readonly string $mailerFromAddress,
    ) {
    }

    public function requestReset(User $user): void
    {
        $rawToken = bin2hex(random_bytes(32));
        $hash = hash('sha256', $rawToken);
        $expiresAt = (new \DateTimeImmutable())->modify(sprintf('+%d minutes', self::TOKEN_TTL_MINUTES));

        $user->setResetPasswordToken($hash, $expiresAt);
        $this->entityManager->flush();

        $resetUrl = rtrim($this->frontendBaseUrl, '/').'/reinitialiser-mot-de-passe?token='.$rawToken;

        $email = (new TemplatedEmail())
            ->from(new Address($this->mailerFromAddress, 'Tennly'))
            ->to($user->getEmail())
            ->subject('Réinitialise ton mot de passe Tennly')
            ->htmlTemplate('emails/password_reset.html.twig')
            ->context([
                'firstName' => $user->getFirstName(),
                'resetUrl' => $resetUrl,
                'ttlMinutes' => self::TOKEN_TTL_MINUTES,
            ]);

        $this->mailer->send($email);
    }
}
