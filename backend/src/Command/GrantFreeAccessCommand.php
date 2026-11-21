<?php

namespace App\Command;

use App\Entity\Enum\SubscriptionStatus;
use App\Entity\Subscription;
use App\Entity\User;
use App\Repository\PlanRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Accès gratuit à l'app (21/11/2026, sur demande) — pour les créateurs de
 * contenu : un compte NORMAL (ROLE_USER uniquement, jamais ROLE_ADMIN) avec
 * un abonnement actif offert (formule Pro, analyses illimitées), sans paiement Whop.
 *
 * L'abonnement offert est un Subscription ACTIVE sans whopMembershipId : il
 * n'est donc jamais touché par les webhooks Whop et ne se termine que si on
 * le révoque (--revoke) ou à la date --until.
 *
 *   app:grant-free-access createurs@tennly.fr                 (mot de passe généré)
 *   app:grant-free-access createurs@tennly.fr "MonMotDePasse" --plan=vip
 *   app:grant-free-access createurs@tennly.fr --revoke        (retire l'accès)
 *   app:grant-free-access createurs@tennly.fr --new-password  (change le mot de passe)
 */
#[AsCommand(
    name: 'app:grant-free-access',
    description: "Crée (ou met à jour) un compte utilisateur avec un accès gratuit, sans droits admin.",
)]
final class GrantFreeAccessCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PlanRepository $planRepository,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Adresse mail du compte')
            ->addArgument('password', InputArgument::OPTIONAL, 'Mot de passe (généré si absent, seulement à la création)')
            ->addOption('plan', null, InputOption::VALUE_REQUIRED, 'Formule offerte (code du plan)', 'pro')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Prénom affiché', 'Créateur')
            ->addOption('until', null, InputOption::VALUE_REQUIRED, "Date de fin de l'accès (AAAA-MM-JJ), sinon illimité")
            ->addOption('revoke', null, InputOption::VALUE_NONE, "Retire l'accès gratuit de ce compte")
            ->addOption('new-password', null, InputOption::VALUE_NONE, 'Génère un nouveau mot de passe pour ce compte');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = mb_strtolower(trim((string) $input->getArgument('email')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $io->error('Adresse mail invalide.');

            return Command::FAILURE;
        }

        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);

        // ---- Retrait de l'accès ----
        if ($input->getOption('revoke')) {
            if (null === $user) {
                $io->warning('Aucun compte avec cette adresse.');

                return Command::SUCCESS;
            }
            $n = 0;
            foreach ($this->freeSubscriptions($user) as $sub) {
                $sub->setStatus(SubscriptionStatus::CANCELED);
                $sub->setCanceledAt(new \DateTimeImmutable());
                ++$n;
            }
            $this->em->flush();
            $io->success(sprintf('Accès gratuit retiré (%d abonnement(s) offert(s) arrêté(s)).', $n));

            return Command::SUCCESS;
        }

        $plan = $this->planRepository->findOneByCode((string) $input->getOption('plan'));
        if (null === $plan) {
            $io->error(sprintf('Formule "%s" introuvable.', $input->getOption('plan')));

            return Command::FAILURE;
        }

        $until = null;
        if ($input->getOption('until')) {
            $until = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $input->getOption('until'));
            if (false === $until) {
                $io->error('Date --until invalide (format AAAA-MM-JJ).');

                return Command::FAILURE;
            }
        }

        // ---- Compte : création ou réutilisation ----
        $shownPassword = null;
        if (null === $user) {
            $shownPassword = $input->getArgument('password') ?: self::generatePassword();
            $user = new User();
            $user->setEmail($email);
            $user->setFirstName((string) $input->getOption('name'));
            $user->setLastName('');
            $user->setRoles([]); // ROLE_USER seulement — jamais admin
            $user->setPassword($this->passwordHasher->hashPassword($user, $shownPassword));
            $this->em->persist($user);
            $io->text('Compte créé.');
        } else {
            if (in_array('ROLE_ADMIN', $user->getRoles(), true)) {
                $io->warning('Ce compte est ADMIN : utilise une autre adresse pour un accès créateur.');

                return Command::FAILURE;
            }
            if ($input->getOption('new-password') || $input->getArgument('password')) {
                $shownPassword = $input->getArgument('password') ?: self::generatePassword();
                $user->setPassword($this->passwordHasher->hashPassword($user, $shownPassword));
                $io->text('Mot de passe changé.');
            }
            $io->text('Compte existant réutilisé.');
        }

        // ---- Abonnement offert (un seul à la fois) ----
        $existing = null;
        foreach ($this->freeSubscriptions($user) as $sub) {
            $existing = $sub;
        }
        $sub = $existing ?? new Subscription();
        $sub->setUser($user);
        $sub->setPlan($plan);
        $sub->setStatus(SubscriptionStatus::ACTIVE);
        $sub->setWhopMembershipId(null);
        $sub->setCurrentPeriodEnd($until);
        $sub->setCanceledAt(null);
        $sub->setCancelAtPeriodEnd(false);
        if (null === $existing) {
            $this->em->persist($sub);
        }
        $this->em->flush();

        $io->success('Accès gratuit actif.');
        $io->table(['Adresse mail', 'Mot de passe', 'Formule', "Jusqu'au"], [[
            $email,
            $shownPassword ?? '(inchangé)',
            $plan->getName(),
            $until ? $until->format('d/m/Y') : 'illimité',
        ]]);

        return Command::SUCCESS;
    }

    /** Abonnements offerts (sans membership Whop) encore actifs. */
    private function freeSubscriptions(User $user): iterable
    {
        $subs = $this->em->getRepository(Subscription::class)->findBy(['user' => $user]);
        foreach ($subs as $sub) {
            if (null === $sub->getWhopMembershipId() && $sub->isActive()) {
                yield $sub;
            }
        }
    }

    private static function generatePassword(): string
    {
        // 14 caractères faciles à recopier (pas de 0/O, 1/l/I).
        $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < 14; ++$i) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $out;
    }
}
