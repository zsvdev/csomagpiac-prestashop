<?php
/**
 * Függőség nélküli egységtesztek a tiszta logikára (díjszámítás, csomagpont leírás, szállítónév, Packeta szabályok).
 *
 * Használat: php tests/run.php
 */
if (PHP_VERSION_ID < 80100) {
	fwrite(STDERR, "PHP 8.1+ required\n");
	exit(1);
}

define('_PS_VERSION_', 'test');

spl_autoload_register(static function (string $class): void {
	$prefix = 'Csomagpiac\\PrestaShop\\';

	if (str_starts_with($class, $prefix)) {
		$file = dirname(__DIR__) . '/csomagpiac/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

		if (is_file($file)) {
			require $file;
		}
	}
});

use Csomagpiac\PrestaShop\Api\ApiException;
use Csomagpiac\PrestaShop\Api\Client;
use Csomagpiac\PrestaShop\Csomagpiac;
use Csomagpiac\PrestaShop\Carriers\Packeta;
use Csomagpiac\PrestaShop\Carriers\PsCarriers;
use Csomagpiac\PrestaShop\Checkout\CheckoutState;
use Csomagpiac\PrestaShop\Checkout\Picker;
use Csomagpiac\PrestaShop\I18n;
use Csomagpiac\PrestaShop\Shipping\CostCalculator as Calc;
use Csomagpiac\PrestaShop\UpdateChecker;

$failed = 0;
$count = 0;

function check(string $name, mixed $expected, mixed $actual): void {
	global $failed, $count;
	$count++;

	if ($expected !== $actual) {
		$failed++;
		echo "FAIL  $name\n      expected: " . var_export($expected, true) . "\n      actual:   " . var_export($actual, true) . "\n";
	}
}

$tiers = [['limit' => '0', 'price' => '1490'], ['limit' => '2', 'price' => '1990'], ['limit' => '10', 'price' => '2990']];

// Alapár
check('flat cost', 1290.0, Calc::calculate(['cost' => '1290'], 3.0, 10000.0));
check('flat cost with comma and space', 1290.5, Calc::calculate(['cost' => '1 290,5'], 3.0, 10000.0));

// Súlysávok: „e fölött” értelmezés
$weight = ['cost' => '5000', 'cost_by' => Calc::BY_WEIGHT, 'weight_rules' => $tiers];
check('weight 1 kg', 1490.0, Calc::calculate($weight, 1.0, 0.0));
check('weight exactly 2 kg stays in lower tier', 1490.0, Calc::calculate($weight, 2.0, 0.0));
check('weight 2.2 kg', 1990.0, Calc::calculate($weight, 2.2, 0.0));
check('weight 45 kg', 2990.0, Calc::calculate($weight, 45.0, 0.0));
check('weight 0 kg falls back to base cost', 5000.0, Calc::calculate($weight, 0.0, 0.0));
check('rules as JSON string', 1990.0, Calc::calculate(['cost_by' => Calc::BY_WEIGHT, 'weight_rules' => json_encode($tiers)], 3.0, 0.0));
check('unsorted rules', 1990.0, Calc::calculate(['cost_by' => Calc::BY_WEIGHT, 'weight_rules' => array_reverse($tiers)], 3.0, 0.0));

// Kosárérték sávok és a kettő kombinációja
$total = [['limit' => '0', 'price' => '1990'], ['limit' => '15000', 'price' => '990']];
$both = ['cost' => '3000', 'weight_rules' => $tiers, 'total_rules' => $total];
check('order total tier', 990.0, Calc::calculate(['cost_by' => Calc::BY_TOTAL, 'total_rules' => $total], 1.0, 20000.0));
check('smaller wins', 990.0, Calc::calculate($both + ['cost_by' => Calc::BY_SMALLER], 3.0, 20000.0));
check('bigger wins', 1990.0, Calc::calculate($both + ['cost_by' => Calc::BY_BIGGER], 3.0, 20000.0));

// Ingyenes határ, súlykorlát
check('free shipping above limit', 0.0, Calc::calculate(['cost' => '1190', 'free_min' => '20000'], 1.0, 20000.0));
check('below free limit', 1190.0, Calc::calculate(['cost' => '1190', 'free_min' => '20000'], 1.0, 19999.0));
check('over max weight hides the method', null, Calc::calculate(['cost' => '1190', 'max_weight' => '20'], 20.5, 0.0));
check('max weight boundary', 1190.0, Calc::calculate(['cost' => '1190', 'max_weight' => '20'], 20.0, 0.0));

// Csomagpont leírás (e-mail, rendelés részletei)
check('describe point', 'Foxpost Allee (1117 Budapest, Október 23. utca 8.)', CheckoutState::describe(['name' => 'Foxpost Allee', 'zip' => '1117', 'city' => 'Budapest', 'address' => 'Október 23. utca 8.']));
check('describe point without address', 'Z-BOX', CheckoutState::describe(['name' => 'Z-BOX']));

// A pontválasztónak átadott (nyilvános) pontadatok
I18n::setLanguage('hu');
check('public point falls back to type label', 'Foxpost csomagautomata', Picker::publicPoint(['id' => 'hu1', 'type_id' => 10, 'name' => 'A'])['typeName'] ?? null);
check('public point keeps API type name', 'FOXPOST Automata', Picker::publicPoint(['id' => 'hu1', 'type_id' => 10, 'type_name' => 'FOXPOST Automata'])['typeName'] ?? null);
check('public point hides coordinates', false, array_key_exists('lat', (array)Picker::publicPoint(['id' => 'x', 'lat' => 47.5])));
check('public point of null', null, Picker::publicPoint(null));
check('json is safe in script tags', '{"a":"\\u003C/script\\u003E"}', Picker::json(['a' => '</script>']));

// PrestaShop szállítónév
check('carrier name strips forbidden characters', 'Foxpost automata', PsCarriers::carrierName('Foxpost <automata>'));
check('carrier name falls back', 'Csomagpiac', PsCarriers::carrierName(' ;; '));
check('carrier name max 64 chars', 64, mb_strlen(PsCarriers::carrierName(str_repeat('á', 80))));

// Packeta szabályok
check('packeta own point', Packeta::MODE_POINT, Packeta::pointMode('12345'));
check('packeta partner point', Packeta::MODE_PARTNER_POINT, Packeta::pointMode('3060:ABC'));
check('packeta size required for partner 3060', true, Packeta::requiresSize('3060:ABC'));
check('packeta size not required for own point', false, Packeta::requiresSize('12345'));
check('packeta COD rounding', 1405, Packeta::roundCod(1404));
check('packeta COD rounding of zero', 0, Packeta::roundCod(0));

// API hibaüzenet: a fő üzenetben már szereplő mezőhiba nem ismétlődik
$x = "A Packeta feladási adataid még nincsenek beállítva.";
check('api error not duplicated', "Packeta: $x", (new ApiException("Packeta: $x", 422, ['packeta' => [$x]]))->fullMessage());
check('api error field messages kept', 'Hibás adatok (phone: Érvénytelen; zip: Hiányzik)', (new ApiException('Hibás adatok', 422, ['phone' => ['Érvénytelen'], 'zip' => 'Hiányzik']))->fullMessage());
check('api error without field errors', 'Hiba', (new ApiException('Hiba', 500))->fullMessage());

// Forrásazonosító: PrestaShop (10); ha a Csomagpiac még nem ismeri, a közös webshop forrással (3) próbáljuk újra
check('source id is prestashop', 10, Csomagpiac::SOURCE_ID);
$unknown = new ApiException('The given data was invalid.', 422, ['sourceId' => ['Forrás azonosító nem létezik']]);
check('rejected source is retried', true, Client::isRejectedSource($unknown, ['sourceId' => 10]));
check('rejected source (large shipment field)', true, Client::isRejectedSource(new ApiException('x', 422, ['source_id' => ['x']]), ['sourceId' => 10]));
check('legacy source is not retried again', false, Client::isRejectedSource($unknown, ['sourceId' => 3]));
check('other field errors are not retried', false, Client::isRejectedSource(new ApiException('x', 422, ['recipientZip' => ['x']]), ['sourceId' => 10]));
check('server errors are not retried', false, Client::isRejectedSource(new ApiException('x', 500, ['sourceId' => ['x']]), ['sourceId' => 10]));

// Frissítésjelzés: GitHub kiadás feldolgozása, verzió-összehasonlítás, ellenőrzési időköz, sáv
$release = [
	'tag_name'     => 'v1.2.0',
	'html_url'     => 'https://github.com/zsvdev/csomagpiac-prestashop/releases/tag/v1.2.0',
	'published_at' => '2026-12-10T10:00:00Z',
	'assets'       => [
		['name' => 'Csomagpiac-for-PrestaShop-1.2-telepitesi-utmutato.pdf', 'browser_download_url' => 'https://github.com/zsvdev/csomagpiac-prestashop/releases/download/v1.2.0/guide.pdf'],
		['name' => 'csomagpiac-1.2.0.zip', 'browser_download_url' => 'https://github.com/zsvdev/csomagpiac-prestashop/releases/download/v1.2.0/csomagpiac-1.2.0.zip'],
	],
];
$parsed = UpdateChecker::parseRelease($release);
check('release version', '1.2.0', $parsed['version'] ?? null);
check('release zip asset', 'https://github.com/zsvdev/csomagpiac-prestashop/releases/download/v1.2.0/csomagpiac-1.2.0.zip', $parsed['download_url'] ?? null);
check('release without zip falls back to page', $release['html_url'], UpdateChecker::parseRelease(['assets' => []] + $release)['download_url'] ?? null);
check('release with foreign urls', UpdateChecker::RELEASES_URL . '/tag/v1.2.0', UpdateChecker::parseRelease(['html_url' => 'https://evil.example/x', 'assets' => [['name' => 'csomagpiac.zip', 'browser_download_url' => 'https://evil.example/c.zip']]] + $release)['download_url'] ?? null);
check('draft release ignored', null, UpdateChecker::parseRelease(['draft' => true] + $release));
check('prerelease ignored', null, UpdateChecker::parseRelease(['prerelease' => true] + $release));
check('non-semver tag ignored', null, UpdateChecker::parseRelease(['tag_name' => 'v1.2.0-beta'] + $release));
check('newer patch', true, UpdateChecker::isNewer('1.1.1', '1.1.0'));
check('newer minor beats higher patch', true, UpdateChecker::isNewer('1.10.0', '1.9.9'));
check('same version is not newer', false, UpdateChecker::isNewer('1.1.0', '1.1.0'));
check('older version is not newer', false, UpdateChecker::isNewer('1.0.1', '1.1.0'));
check('empty version is not newer', false, UpdateChecker::isNewer('', '1.1.0'));
check('first check is due', true, UpdateChecker::due(null, 1000000));
check('successful check waits 12 h', false, UpdateChecker::due(['checked_at' => 1000000, 'ok' => true], 1000000 + 43199));
check('successful check due after 12 h', true, UpdateChecker::due(['checked_at' => 1000000, 'ok' => true], 1000000 + 43200));
check('failed check retried after 3 h', true, UpdateChecker::due(['checked_at' => 1000000, 'ok' => false], 1000000 + 10800));
check('no banner without update', '', UpdateChecker::bannerHtml(null));
$banner = UpdateChecker::bannerHtml(['title' => 'A <b>', 'how' => 'x & y', 'download_url' => 'https://github.com/a?b=1&c="2"', 'download' => 'Letöltés', 'url' => 'https://github.com/r', 'changes' => 'Mi változott?']);
check('banner escapes text', true, str_contains($banner, 'A &lt;b&gt;') && str_contains($banner, 'x &amp; y'));
check('banner escapes urls', true, str_contains($banner, 'href="https://github.com/a?b=1&amp;c=&quot;2&quot;"'));

echo $failed ? "\n$failed of $count checks failed\n" : "$count checks passed\n";
exit($failed ? 1 : 0);
