<?php
/**
 * A pontválasztó (views/js/picker.js) beállításai és a pontok nyilvános (böngészőnek küldhető) alakja.
 *
 * @package Csomagpiac\PrestaShop
 */
namespace Csomagpiac\PrestaShop\Checkout;

use Csomagpiac\PrestaShop\Carriers\Registry as CarrierRegistry;
use Csomagpiac\PrestaShop\Csomagpiac;
use Csomagpiac\PrestaShop\Lang;

class Picker {
	private const KEYS = [
		'title'             => 'text_picker_title',
		'fieldLabel'        => 'text_pickup_point',
		'chooseCta'         => 'text_choose_cta',
		'change'            => 'text_change',
		'required'          => 'error_point_required',
		'searchPlaceholder' => 'text_search',
		'searchLabel'       => 'text_search_label',
		'locate'            => 'text_locate',
		'locateError'       => 'text_locate_error',
		'close'             => 'text_close',
		'loading'           => 'text_loading',
		'loadError'         => 'text_load_error',
		'empty'             => 'text_empty',
		'noResults'         => 'text_no_results',
		'noneInView'        => 'text_none_in_view',
		'resultsCount'      => 'text_results',
		'inViewCount'       => 'text_in_view',
		'firstShown'        => 'text_first_shown',
		'choose'            => 'text_choose',
		'chooseNamed'       => 'text_choose_named',
		'chooseThis'        => 'text_choose_this',
		'showOnMap'         => 'text_show_on_map',
		'selected'          => 'text_selected',
		'saving'            => 'text_saving',
		'saveError'         => 'text_save_error',
		'openingHours'      => 'text_opening_hours',
		'closed'            => 'text_closed',
	];

	/**
	 * @return array<string, mixed>
	 */
	public static function config(Csomagpiac $csp, string $asset_base): array {
		$lang = Lang::section('front');
		$i18n = [];

		foreach (self::KEYS as $js => $key) {
			$i18n[$js] = $lang[$key] ?? '';
		}

		$i18n['days'] = [];

		foreach (['hetfo', 'kedd', 'szerda', 'csutortok', 'pentek', 'szombat', 'vasarnap'] as $day) {
			$i18n['days'][$day] = $lang['text_day_' . $day] ?? $day;
		}

		$settings = $csp->settings();

		return [
			'assetBase'   => $asset_base,
			'tileUrl'     => $settings->tileUrl(),
			'attribution' => strip_tags($settings->tileAttribution(), '<a>'),
			'i18n'        => $i18n,
		];
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function publicPoint(?array $point): ?array {
		if (!$point) {
			return null;
		}

		$types = CarrierRegistry::pointTypeLabels();

		return [
			'id'       => (string)$point['id'],
			'typeId'   => (int)($point['type_id'] ?? 0),
			'typeName' => (string)(($point['type_name'] ?? '') !== '' ? $point['type_name'] : ($types[(int)($point['type_id'] ?? 0)] ?? '')),
			'name'     => (string)($point['name'] ?? ''),
			'zip'      => (string)($point['zip'] ?? ''),
			'city'     => (string)($point['city'] ?? ''),
			'address'  => (string)($point['address'] ?? ''),
		];
	}

	public static function json(mixed $value): string {
		return (string)json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	}
}
