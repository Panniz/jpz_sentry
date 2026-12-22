<?php

declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
} else {
    // Senza librerie (zip di GitHub al posto di quello di release) il modulo
    // resta spento, invece di bloccare tutto il sito: ErrorReporter lo gestisce.
    spl_autoload_register(static function (string $class): void {
        $file = __DIR__ . '/src/' . str_replace(['Jpz\\Sentry\\', '\\'], ['', '/'], $class) . '.php';
        if (str_starts_with($class, 'Jpz\\Sentry\\') && file_exists($file)) {
            require_once $file;
        }
    });
}

use Jpz\Sentry\ErrorReporter;
use Jpz\Sentry\KernelExceptionListener;

/**
 * Manda gli errori che bloccano le pagine a un server compatibile con Sentry
 * (sentry.io o GlitchTip): il server si sceglie con il DSN.
 */
class Jpz_Sentry extends Module
{
    public function __construct()
    {
        $this->name = 'jpz_sentry';
        $this->tab = 'administration';
        $this->version = '1.1.0';
        $this->author = 'Jacopo Zane';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->trans('JPZ Sentry', [], 'Modules.Jpzsentry.Admin');
        $this->description = $this->trans('Invia gli errori del sito a Sentry o GlitchTip, senza dati dei clienti.', [], 'Modules.Jpzsentry.Admin');
        $this->ps_versions_compliancy = ['min' => '9.0.0', 'max' => _PS_VERSION_];
    }

    public function isUsingNewTranslationSystem(): bool
    {
        return true;
    }

    public function install(): bool
    {
        return parent::install() && $this->registerHook('actionDispatcherBefore');
    }

    public function uninstall(): bool
    {
        return Configuration::deleteByName(ErrorReporter::CONFIG_DSN) && parent::uninstall();
    }

    public function hookActionDispatcherBefore(array $params): void
    {
        if (ErrorReporter::start()) {
            KernelExceptionListener::register();
        }
    }

    public function getContent(): string
    {
        $output = '';
        if (Tools::isSubmit('submitJpzSentryModule')) {
            $output = $this->saveDsn(trim((string) Tools::getValue('sentry_code')));
        } elseif (Tools::isSubmit('submitJpzSentryTest')) {
            $output = ErrorReporter::sendTest()
                ? $this->displayConfirmation($this->trans('Errore di prova inviato: controlla che sia arrivato nella dashboard.', [], 'Modules.Jpzsentry.Admin'))
                : $this->displayError($this->trans('Invio non riuscito: controlla il DSN e che il server sia raggiungibile.', [], 'Modules.Jpzsentry.Admin'));
        }

        return $output . $this->renderForm();
    }

    private function saveDsn(string $dsn): string
    {
        if ($dsn !== '' && !ErrorReporter::isValidDsn($dsn)) {
            return $this->displayError($this->trans('Il DSN non è valido. Ha la forma https://chiave@server/numero.', [], 'Modules.Jpzsentry.Admin'));
        }
        Configuration::updateValue(ErrorReporter::CONFIG_DSN, $dsn);

        return $this->displayConfirmation($dsn === ''
            ? $this->trans('Invio degli errori spento.', [], 'Modules.Jpzsentry.Admin')
            : $this->trans('Impostazioni salvate.', [], 'Modules.Jpzsentry.Admin'));
    }

    private function renderForm(): string
    {
        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->table = $this->table;
        $helper->module = $this;
        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submitJpzSentryModule';
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false, [], ['configure' => $this->name]);
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->tpl_vars = [
            'fields_value' => ['sentry_code' => Configuration::get(ErrorReporter::CONFIG_DSN)],
        ];

        return $helper->generateForm([[
            'form' => [
                'legend' => [
                    'title' => $this->trans('Invio degli errori', [], 'Modules.Jpzsentry.Admin'),
                    'icon' => 'icon-cogs',
                ],
                'input' => [
                    [
                        'type' => 'text',
                        'label' => $this->trans('DSN', [], 'Modules.Jpzsentry.Admin'),
                        'name' => 'sentry_code',
                        'desc' => $this->trans('Indirizzo del progetto su sentry.io o sul tuo server GlitchTip. Vuoto = nessun invio.', [], 'Modules.Jpzsentry.Admin'),
                    ],
                ],
                'submit' => [
                    'title' => $this->trans('Save', [], 'Admin.Actions'),
                ],
                'buttons' => [
                    [
                        'type' => 'submit',
                        'name' => 'submitJpzSentryTest',
                        'title' => $this->trans('Invia un errore di prova', [], 'Modules.Jpzsentry.Admin'),
                        'class' => 'btn btn-default pull-right',
                        'icon' => 'process-icon-refresh',
                    ],
                ],
            ],
        ]]);
    }
}
