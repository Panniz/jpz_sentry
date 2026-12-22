<?php

declare(strict_types=1);

namespace Jpz\Sentry;

use Configuration;
use Sentry\Dsn;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\ExceptionDataBag;
use Sentry\Integration\ExceptionListenerIntegration;
use Sentry\Integration\FatalErrorListenerIntegration;
use Sentry\Integration\FrameContextifierIntegration;
use Sentry\Integration\IntegrationInterface;
use Sentry\SentrySdk;
use Sentry\Severity;
use Throwable;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Accende l'SDK di Sentry e manda gli errori che bloccano una pagina.
 *
 * Regola di fondo: qualunque cosa vada storta qui dentro (DSN sbagliato, server
 * irraggiungibile, libreria mancante) non deve mai rompere il negozio.
 */
final class ErrorReporter
{
    public const CONFIG_DSN = 'JPZ_SENTRY_CODE';

    /** Solo gli errori che fermano la pagina: niente warning e deprecation. */
    private const ERROR_TYPES = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR;

    private const INTEGRATIONS = [
        ExceptionListenerIntegration::class,
        FatalErrorListenerIntegration::class,
        FrameContextifierIntegration::class,
    ];

    private static ?bool $started = null;

    private static bool $reported = false;

    public static function start(): bool
    {
        if (self::$started !== null) {
            return self::$started;
        }
        self::$started = false;

        try {
            $dsn = (string) Configuration::get(self::CONFIG_DSN);
            if (!self::isValidDsn($dsn)) {
                return false;
            }

            \Sentry\init([
                'dsn' => $dsn,
                'environment' => _PS_MODE_DEV_ ? 'dev' : 'prod',
                'release' => 'prestashop@' . _PS_VERSION_,
                'server_name' => 'negozio',
                'prefixes' => [_PS_ROOT_DIR_],
                'error_types' => self::ERROR_TYPES,
                'send_default_pii' => false,
                'max_request_body_size' => 'none',
                'max_breadcrumbs' => 0,
                'http_connect_timeout' => 1,
                'http_timeout' => 2,
                'integrations' => static fn (array $integrations): array => array_values(array_filter(
                    $integrations,
                    static fn (IntegrationInterface $integration): bool => in_array($integration::class, self::INTEGRATIONS, true)
                )),
                'before_send' => static function (Event $event): ?Event {
                    self::$reported = true;

                    return EventScrubber::scrub($event);
                },
            ]);
            self::$started = true;

            // PrestaShop cattura le proprie eccezioni nel front office e le scrive
            // solo nel suo log: le recuperiamo da lì a fine richiesta.
            $log = new ExceptionLog();
            register_shutdown_function(static fn () => self::reportLoggedException($log));
        } catch (Throwable) {
            // Il negozio viene prima del monitoraggio.
        }

        return self::$started;
    }

    public static function isValidDsn(string $dsn): bool
    {
        try {
            Dsn::createFromString($dsn);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public static function capture(Throwable $exception): void
    {
        if (!self::start()) {
            return;
        }

        try {
            \Sentry\captureException($exception);
        } catch (Throwable) {
        }
    }

    /**
     * Manda un errore finto; true se il server lo ha accettato.
     */
    public static function sendTest(): bool
    {
        if (!self::start()) {
            return false;
        }

        try {
            return \Sentry\captureMessage('Prova da jpz_sentry: il collegamento funziona.', Severity::info()) !== null;
        } catch (Throwable) {
            return false;
        }
    }

    private static function reportLoggedException(ExceptionLog $log): void
    {
        if (self::$reported || (int) http_response_code() < 500) {
            return;
        }

        try {
            $entry = $log->readNew();
            if ($entry === null) {
                return;
            }

            $event = Event::createEvent();
            $event->setLevel(Severity::error());
            $exception = new ExceptionDataBag(new \RuntimeException($entry));
            $exception->setType('PrestaShopException');
            $event->setExceptions([$exception]);
            SentrySdk::getCurrentHub()->captureEvent($event, new EventHint());
        } catch (Throwable) {
        }
    }
}
