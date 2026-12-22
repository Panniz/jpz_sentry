<?php

declare(strict_types=1);

namespace Jpz\Sentry;

use PrestaShop\PrestaShop\Adapter\SymfonyContainer;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Throwable;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Nel back office è Symfony a catturare le eccezioni, quindi l'SDK da solo non
 * le vedrebbe. I 4xx (pagina non trovata, accesso negato) non sono guasti.
 *
 * Si aggancia dall'hook e non da config/services.yml: un servizio che non si
 * carica blocca tutto il back office, compresa la pagina per spegnere il modulo.
 */
final class KernelExceptionListener
{
    private static bool $registered = false;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }

        try {
            $dispatcher = SymfonyContainer::getInstance()?->get('event_dispatcher');
            if ($dispatcher !== null) {
                $dispatcher->addListener(KernelEvents::EXCEPTION, [new self(), 'onException'], 200);
                self::$registered = true;
            }
        } catch (Throwable) {
        }
    }

    public function onException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        if ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() < 500) {
            return;
        }

        ErrorReporter::capture($exception);
    }
}
