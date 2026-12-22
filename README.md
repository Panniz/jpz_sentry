# jpz_sentry

Manda gli errori che bloccano le pagine del negozio (500) a un server compatibile con Sentry: sentry.io oppure un GlitchTip proprio. Il server si sceglie con il DSN, nella configurazione del modulo; con il DSN vuoto non parte nulla.

## Cosa viene inviato

- tipo di errore, messaggio, file e riga, stack trace senza argomenti;
- metodo e percorso della pagina, più i parametri tecnici `controller`, `fc`, `module`, `configure`, `action`;
- versioni di PrestaShop, PHP e librerie.

Non vengono inviati cookie, intestazioni, corpo delle richieste, IP o utente. Email, IP, token, numeri lunghi e valori nelle query SQL dentro i messaggi vengono sostituiti (`src/EventScrubber.php`).

## Cosa viene catturato

| Errore | Come |
| --- | --- |
| Fatal error ed eccezioni non gestite | SDK di Sentry |
| Eccezioni PrestaShop nel front office | lette a fine richiesta da `var/logs/AAAAMMGG_exception.log` (`src/ExceptionLog.php`) |
| Eccezioni nel back office | `src/KernelExceptionListener.php` |

Restano fuori warning e deprecation, e i guasti che avvengono prima che parta la pagina (per esempio database irraggiungibile o back office che non si avvia).

## Librerie

`vendor/` non è nel repo: senza, il modulo resta spento. Installare sempre lo zip fatto con `command/make-module-release.sh`, non quello di GitHub.

`psr/http-message` è bloccato alla 1.x, la stessa di PrestaShop, e l'autoloader va in coda (`prepend-autoloader: false`). Con la 2.x in testa si rompevano i moduli che usano `guzzlehttp/psr7` 1.x: "Declaration of … must be compatible", errore 500.
