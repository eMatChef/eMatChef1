<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Service\Monitoring\ApiMetricsStore;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** Zählt jede beantwortete Anfrage für das Monitoring, erst nachdem die Antwort gesendet ist. */
final class ApiMetricsSubscriber implements EventSubscriberInterface
{
    /** Prüfabfragen von Docker und externer Überwachung würden Dauer und Fehleranteil verfälschen. */
    private const IGNORED_ROUTES = ['api_health_check'];

    public function __construct(
        private readonly ApiMetricsStore $metrics,
    ) {}

    public static function getSubscribedEvents(): array
    {
        // Vor anderen Terminate-Listenern, damit deren Arbeit nicht in die Dauer einfliesst.
        return [
            KernelEvents::TERMINATE => ['onKernelTerminate', 1024],
        ];
    }

    public function onKernelTerminate(TerminateEvent $event): void
    {
        $request = $event->getRequest();
        $route = $request->attributes->get('_route');
        $route = \is_string($route) ? $route : null;
        if ($request->getMethod() === 'OPTIONS' || \in_array($route, self::IGNORED_ROUTES, true)) {
            return;
        }

        $start = (float) $request->server->get('REQUEST_TIME_FLOAT', microtime(true));
        $this->metrics->record($route, $request->getMethod(), $event->getResponse()->getStatusCode(), microtime(true) - $start);
    }
}
