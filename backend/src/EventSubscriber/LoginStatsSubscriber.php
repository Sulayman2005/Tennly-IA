<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\User;
use App\Service\AnalyticsRecorder;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Compte chaque connexion par e-mail et mot de passe (pare-feu « login »,
 * /api/login_check) pour le tableau de bord admin (28/11/2026). Les
 * rafraîchissements de session (pare-feu « refresh ») ne sont pas comptés.
 * Les connexions Google / Apple sont comptées dans SocialLoginController.
 */
final class LoginStatsSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly AnalyticsRecorder $recorder)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [LoginSuccessEvent::class => 'onLoginSuccess'];
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        if ('login' !== $event->getFirewallName()) {
            return;
        }
        $user = $event->getUser();
        if ($user instanceof User) {
            $this->recorder->recordLogin($user, 'email');
        }
    }
}
