<?php

declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 1.1.0: librerie compatibili con gli altri moduli, errori del back office e
 * delle eccezioni PrestaShop, niente dati dei clienti. L'hook resta lo stesso.
 */
function upgrade_module_1_1_0(Jpz_Sentry $module): bool
{
    return $module->registerHook('actionDispatcherBefore');
}
