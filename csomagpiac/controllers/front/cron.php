<?php
/**
 * Ütemezett feladatok (óránként): küldemény-státuszok szinkronja és a csomagpontok napi frissítése.
 *
 * Hívás: https://bolt.hu/module/csomagpiac/cron?token=... (a token a modul beállításaiban látható).
 *
 * @package Csomagpiac\PrestaShop
 */
if (!defined('_PS_VERSION_')) {
	exit;
}

class CsomagpiacCronModuleFrontController extends ModuleFrontController {
	/** @var Csomagpiac */
	public $module;

	public $ajax = true;

	public function initContent(): void {
		parent::initContent();

		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store');

		$token = (string)Tools::getValue('token');

		if ($token === '' || !hash_equals($this->module->csp()->settings()->cronToken(), $token)) {
			http_response_code(403);
			echo json_encode(['status' => 'forbidden']);
			exit;
		}

		echo json_encode($this->module->runCron(), JSON_UNESCAPED_UNICODE);
		exit;
	}
}
