<?php

declare(strict_types=1);

namespace Jpz\Sentry;

use Sentry\Event;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Toglie dagli errori i dati dei clienti e i segreti prima dell'invio.
 *
 * Della richiesta restano metodo, percorso e pochi parametri tecnici: niente
 * cookie, intestazioni, corpo, IP o altri parametri dell'indirizzo.
 */
final class EventScrubber
{
    /** Parametri che dicono quale pagina si è rotta, senza dati personali. */
    private const SAFE_QUERY = ['controller', 'fc', 'module', 'configure', 'action'];

    private const PATTERNS = [
        // Valori tra apici nelle query SQL (nomi, indirizzi, email...).
        '/\b(?:SELECT|INSERT|UPDATE|DELETE|REPLACE)\b.*/is' => null,
        "/Duplicate entry '.*?' for key/i" => "Duplicate entry '[…]' for key",
        '/[\w.+%-]+@[\w-]+(?:\.[\w-]+)+/u' => '[email]',
        '/\b\d{1,3}(?:\.\d{1,3}){3}\b/' => '[ip]',
        '/\b(?:[0-9a-f]{1,4}:){3,7}[0-9a-f]{0,4}\b/i' => '[ip]',
        '/\b((?:access_|_)?token|passwd|password|secure_key|secret|api_?key|key)(["\']?\s*[=:]\s*["\']?)[^\s&"\']+/i' => '$1$2[…]',
        '/\b[0-9a-f]{32,}\b/i' => '[hash]',
        '/(?<![\d.])\+?\d[\d ]{7,}\d(?![\d.])/' => '[numero]',
    ];

    public static function scrub(Event $event): Event
    {
        foreach ($event->getExceptions() as $exception) {
            $exception->setValue(self::scrubText($exception->getValue()));
            foreach ($exception->getStacktrace()?->getFrames() ?? [] as $frame) {
                // Gli argomenti delle funzioni possono contenere qualunque cosa.
                $frame->setVars([]);
            }
        }

        $event->setUser(null);
        $event->setExtra([]);
        $event->setRequest(self::describeRequest($_SERVER, $_GET));

        return $event;
    }

    public static function scrubText(string $text): string
    {
        foreach (self::PATTERNS as $pattern => $replacement) {
            $result = $replacement === null
                ? preg_replace_callback($pattern, static fn (array $m): string => (string) preg_replace('/([\'"])(?:\\\\.|(?!\1).)*\1/s', "'?'", $m[0]), $text)
                : preg_replace($pattern, $replacement, $text);
            // Se il testo non si riesce a ripulire, meglio non mandarlo.
            if ($result === null) {
                return '[testo omesso]';
            }
            $text = $result;
        }

        return $text;
    }

    /**
     * @param array<string, mixed> $server
     * @param array<string, mixed> $query
     *
     * @return array<string, string>
     */
    public static function describeRequest(array $server, array $query): array
    {
        if (empty($server['REQUEST_URI'])) {
            return [];
        }

        $request = [
            'method' => (string) ($server['REQUEST_METHOD'] ?? 'GET'),
            'url' => self::scrubText((string) strtok((string) $server['REQUEST_URI'], '?')),
        ];
        $safe = [];
        foreach (self::SAFE_QUERY as $name) {
            if (isset($query[$name]) && is_string($query[$name]) && preg_match('/^\w{1,64}$/', $query[$name])) {
                $safe[$name] = $query[$name];
            }
        }
        if ($safe) {
            $request['query_string'] = http_build_query($safe);
        }

        return $request;
    }
}
