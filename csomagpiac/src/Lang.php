<?php
/**
 * A modul felületi szövegei (lang/{hu,en}/{settings,orders,front}.php).
 *
 * A szövegek nyelvét a PrestaShop aktuális nyelve adja: magyarul hu, minden más nyelven en.
 *
 * @package Csomagpiac\PrestaShop
 */
namespace Csomagpiac\PrestaShop;

class Lang {
	/**
	 * @var array<string, array<string, string>>
	 */
	private static array $cache = [];

	public static function iso(?string $iso = null): string {
		$iso ??= (string)(\Context::getContext()->language->iso_code ?? 'en');

		return strtolower($iso) === 'hu' ? 'hu' : 'en';
	}

	/**
	 * @return array<string, string>
	 */
	public static function section(string $section, ?string $iso = null): array {
		$iso = self::iso($iso);
		$key = $iso . '/' . $section;

		if (!isset(self::$cache[$key])) {
			$strings = self::load('en', $section);

			if ($iso !== 'en') {
				$strings = array_replace($strings, self::load($iso, $section));
			}

			self::$cache[$key] = $strings;
		}

		return self::$cache[$key];
	}

	public static function get(string $section, string $key, ?string $iso = null): string {
		return self::section($section, $iso)[$key] ?? $key;
	}

	/**
	 * @return array<string, string>
	 */
	private static function load(string $iso, string $section): array {
		$file = dirname(__DIR__) . '/lang/' . $iso . '/' . basename($section) . '.php';

		if (!is_file($file)) {
			return [];
		}

		$_ = [];
		include $file;

		return array_map('strval', $_);
	}
}
