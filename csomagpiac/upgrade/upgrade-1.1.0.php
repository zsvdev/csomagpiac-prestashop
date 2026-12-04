<?php
/**
 * 1.1.0: frissítésjelzés – a Vezérlőpult sávjához a displayDashboardTop hook.
 *
 * @author    Csomagpiac
 * @copyright 2026 ZSVDEV
 * @license   MIT (lásd a LICENSE fájlt)
 */
if (!defined('_PS_VERSION_')) {
	exit;
}

/**
 * @param Csomagpiac $module
 */
function upgrade_module_1_1_0($module): bool {
	return (bool)$module->registerHook('displayDashboardTop');
}
