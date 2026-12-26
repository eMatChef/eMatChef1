<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Service\Auth\SecurityNotificationService;
use App\Service\UserEmailAliasService;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

/**
 * Passwort-Login: zählt Fehlversuche je E-Mail-Adresse (eine Stunde) und meldet dem Konto per Sicherheitsmail,
 * wenn die Login-Drosselung (security.yaml, login_throttling) greift. Höchstens eine Mail pro Stunde.
 */
final class LoginThrottleNotificationSubscriber implements EventSubscriberInterface
{
    private const WINDOW_SECONDS = 3600;

    public function __construct(
        private readonly CacheItemPoolInterface $cache,
        private readonly UserEmailAliasService $emailAliases,
        private readonly SecurityNotificationService $notifications,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [LoginFailureEvent::class => 'onLoginFailure'];
    }

    public function onLoginFailure(LoginFailureEvent $event): void
    {
        if ($event->getFirewallName() !== 'login') {
            return;
        }
        $badge = $event->getPassport()?->getBadge(UserBadge::class);
        $email = $badge instanceof UserBadge ? strtolower(trim($badge->getUserIdentifier())) : '';
        if ($email === '' || !str_contains($email, '@')) {
            return;
        }

        try {
            $item = $this->cache->getItem('login_failures|' . hash('sha256', $email));
            // Zähler mit festem Fenster ab dem ersten Fehlversuch (Ablauf bei jedem Speichern neu setzen).
            $value = $item->isHit() ? $item->get() : null;
            $until = \is_array($value) && is_int($value['until'] ?? null) && $value['until'] > time() ? $value['until'] : time() + self::WINDOW_SECONDS;
            $count = (\is_array($value) && ($value['until'] ?? 0) === $until ? (int) ($value['count'] ?? 0) : 0) + 1;
            $item->set(['count' => $count, 'until' => $until]);
            $item->expiresAt((new \DateTimeImmutable())->setTimestamp($until));
            $this->cache->save($item);

            if (!$event->getException() instanceof TooManyLoginAttemptsAuthenticationException) {
                return;
            }
            $user = $this->emailAliases->findLoginUserByEmail($email);
            if ($user !== null) {
                $this->notifications->notifyLoginThrottled($user, $count, $event->getRequest()->headers->get('User-Agent'));
            }
        } catch (\Throwable $e) {
            // Login-Antwort nie wegen der Benachrichtigung verändern.
            $this->logger->warning('Benachrichtigung zur Login-Drosselung fehlgeschlagen', ['error' => $e->getMessage()]);
        }
    }
}
