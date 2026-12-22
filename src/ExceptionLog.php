<?php

declare(strict_types=1);

namespace Jpz\Sentry;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Le righe aggiunte durante questa richiesta al log delle eccezioni di
 * PrestaShop (var/logs/AAAAMMGG_exception.log, vedi PrestaShopException::logError()).
 */
final class ExceptionLog
{
    private const MAX_BYTES = 8192;

    private readonly string $path;

    private readonly int $initialSize;

    public function __construct(?string $path = null)
    {
        $this->path = $path ?? _PS_ROOT_DIR_ . '/var/logs/' . date('Ymd') . '_exception.log';
        $this->initialSize = $this->size();
    }

    /**
     * Ultima eccezione scritta dopo la creazione dell'oggetto, senza il
     * prefisso con livello, versione e data; null se non ce ne sono.
     */
    public function readNew(): ?string
    {
        $size = $this->size();
        if ($size <= $this->initialSize) {
            return null;
        }

        $offset = max($this->initialSize, $size - self::MAX_BYTES);
        $text = trim((string) file_get_contents($this->path, false, null, $offset));
        $entries = preg_split('/^\*[A-Z]+\*\s.*?\d{2}:\d{2}:\d{2}: /m', $text) ?: [];
        $last = trim((string) end($entries));

        return $last === '' ? null : html_entity_decode($last, ENT_QUOTES);
    }

    private function size(): int
    {
        clearstatcache(true, $this->path);

        return is_file($this->path) ? (int) filesize($this->path) : 0;
    }
}
