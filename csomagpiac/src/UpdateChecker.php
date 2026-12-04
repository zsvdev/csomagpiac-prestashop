<?php
/**
 * Új modulverzió keresése a GitHub kiadások között (zsvdev/csomagpiac-prestashop).
 *
 * Legfeljebb 12 óránként kérdez rá a legutóbbi kiadásra (hiba után 3 óra múlva újra), az eredményt az
 * állapottárban tartja. Ha van újabb verzió, az admin a beállításoknál, a küldeménylistán és a Vezérlőpulton
 * jelzi letöltési linkkel.
 *
 * @package Csomagpiac\PrestaShop
 */
namespace Csomagpiac\PrestaShop;

class UpdateChecker {
	public const REPOSITORY = 'zsvdev/csomagpiac-prestashop';

	public const API_URL = 'https://api.github.com/repos/' . self::REPOSITORY . '/releases/latest';

	public const RELEASES_URL = 'https://github.com/' . self::REPOSITORY . '/releases';

	/**
	 * A kiadás telepítőcsomagja: csomagpiac-X.Y.Z.zip (a tools/build.php ilyet készít) vagy csomagpiac.zip.
	 */
	public const PACKAGE_PATTERN = '/^csomagpiac(-\d+\.\d+\.\d+)?\.zip$/';

	public const STATE_KEY = 'update_info';

	public const CHECK_INTERVAL = 43200;

	public const RETRY_INTERVAL = 10800;

	private const TIMEOUT = 5;

	/**
	 * @var callable|null fn(string $url, int $timeout): array{0: int, 1: string} – tesztekhez
	 */
	private $fetcher;

	public function __construct(private Csomagpiac $csp, ?callable $fetcher = null) {
		$this->fetcher = $fetcher;
	}

	public function isEnabled(): bool {
		return $this->csp->settings()->bool('update_check');
	}

	/**
	 * A legutóbbi ellenőrzés eredménye.
	 *
	 * @return array{checked_at: int, ok: bool, latest: ?array, error: string}|null
	 */
	public function info(): ?array {
		$info = $this->csp->state()->get(self::STATE_KEY);

		return is_array($info) ? $info : null;
	}

	public function isDue(): bool {
		return self::due($this->info(), time());
	}

	/**
	 * Esedékes-e az újabb ellenőrzés (sikeres után 12, sikertelen után 3 óra múlva).
	 */
	public static function due(?array $info, int $now): bool {
		if (!$info || empty($info['checked_at'])) {
			return true;
		}

		$interval = !empty($info['ok']) ? self::CHECK_INTERVAL : self::RETRY_INTERVAL;

		return $now - (int)$info['checked_at'] >= $interval;
	}

	/**
	 * Ellenőrzés, ha be van kapcsolva és esedékes; a hibát csak naplózza.
	 */
	public function maybeCheck(): void {
		try {
			if (!$this->isEnabled() || !$this->csp->schema()->isInstalled() || !$this->isDue() || !$this->csp->state()->lock('update_check', 60)) {
				return;
			}
		} catch (\Throwable $e) {
			return;
		}

		try {
			$this->check();
		} catch (\Throwable $e) {
			$this->csp->logger()->exception($e, 'Update check');
		} finally {
			$this->csp->state()->unlock('update_check');
		}
	}

	/**
	 * A legutóbbi kiadás lekérése a GitHubról és elmentése.
	 *
	 * @return array{checked_at: int, ok: bool, latest: ?array, error: string}
	 */
	public function check(): array {
		$info = ['checked_at' => time(), 'ok' => false, 'latest' => null, 'error' => ''];

		try {
			[$status, $body] = $this->fetch(self::API_URL);
			$decoded = json_decode($body, true);

			if ($status === 404) {
				$info['ok'] = true;
			} elseif ($status !== 200 || !is_array($decoded)) {
				$message = is_array($decoded) && !empty($decoded['message']) ? (string)$decoded['message'] : '';
				$info['error'] = trim(sprintf('HTTP %d %s', $status, $message));
			} elseif (($latest = self::parseRelease($decoded)) === null) {
				$info['error'] = 'Unexpected release data';
			} else {
				$info['ok'] = true;
				$info['latest'] = $latest;
			}
		} catch (\Throwable $e) {
			$info['error'] = $e->getMessage();
		}

		if ($info['ok']) {
			$latest = (string)($info['latest']['version'] ?? '');
			$previous = (string)($this->info()['latest']['version'] ?? '');

			$this->csp->logger()->debug(sprintf('Update check: latest release %s (installed %s)', $latest !== '' ? $latest : '-', Csomagpiac::VERSION));

			// Új verzióról egyszer írunk a naplóba (amikor először látjuk).
			if (self::isNewer($latest, Csomagpiac::VERSION) && $latest !== $previous) {
				$this->csp->logger()->info(sprintf('New version available: %s (installed %s)', $latest, Csomagpiac::VERSION));
			}
		} else {
			$this->csp->logger()->warning('Update check failed: ' . $info['error']);
		}

		$this->csp->state()->set(self::STATE_KEY, $info);

		return $info;
	}

	/**
	 * Az elérhető újabb verzió adatai, ha van.
	 *
	 * @return array{version: string, tag: string, url: string, download_url: string, published_at: string}|null
	 */
	public function available(): ?array {
		$latest = $this->info()['latest'] ?? null;

		return is_array($latest) && self::isNewer((string)($latest['version'] ?? ''), Csomagpiac::VERSION) ? $latest : null;
	}

	/**
	 * A sáv adatai (beállítások, küldeménylista, Vezérlőpult).
	 *
	 * @return array<string, string>|null
	 */
	public function banner(): ?array {
		try {
			$update = $this->isEnabled() ? $this->available() : null;
		} catch (\Throwable $e) {
			return null;
		}

		if (!$update) {
			return null;
		}

		return [
			'version'      => $update['version'],
			'title'        => I18n::t('Csomagpiac for PrestaShop %1$s is available (installed: %2$s).', $update['version'], Csomagpiac::VERSION),
			'how'          => I18n::t('To update, upload the downloaded zip in Modules > Module Manager > Upload a module, then clear the cache in Advanced Parameters > Performance. Do not uninstall the module first.'),
			'download_url' => $update['download_url'],
			'download'     => I18n::t('Download'),
			'url'          => $update['url'],
			'changes'      => I18n::t('What\'s new?'),
		];
	}

	/**
	 * A sáv HTML-je (minden érték escape-elve).
	 */
	public static function bannerHtml(?array $banner): string {
		if (!$banner) {
			return '';
		}

		$e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

		return '<div class="alert alert-info csp-update-banner">'
			. '<p><strong>' . $e($banner['title']) . '</strong></p>'
			. '<p>' . $e($banner['how']) . '</p>'
			. '<p><a class="btn btn-primary btn-sm" href="' . $e($banner['download_url']) . '" target="_blank" rel="noopener"><i class="icon-download"></i> ' . $e($banner['download']) . '</a> '
			. '<a class="btn btn-default btn-sm" href="' . $e($banner['url']) . '" target="_blank" rel="noopener">' . $e($banner['changes']) . '</a></p>'
			. '</div>';
	}

	/**
	 * A GitHub „latest release” válaszából a szükséges adatok. Piszkozat, előzetes vagy nem verziószámos kiadás: null.
	 *
	 * @return array{version: string, tag: string, url: string, download_url: string, published_at: string}|null
	 */
	public static function parseRelease(array $release): ?array {
		$tag = (string)($release['tag_name'] ?? '');

		if (!empty($release['draft']) || !empty($release['prerelease']) || !preg_match('/^v?(\d+\.\d+\.\d+)$/', $tag, $match)) {
			return null;
		}

		$url = (string)($release['html_url'] ?? '');

		if (!str_starts_with($url, 'https://github.com/')) {
			$url = self::RELEASES_URL . '/tag/' . rawurlencode($tag);
		}

		$download = '';

		foreach ((array)($release['assets'] ?? []) as $asset) {
			$asset_url = (string)($asset['browser_download_url'] ?? '');

			if (preg_match(self::PACKAGE_PATTERN, (string)($asset['name'] ?? '')) && str_starts_with($asset_url, 'https://github.com/')) {
				$download = $asset_url;
			}
		}

		return [
			'version'      => $match[1],
			'tag'          => $tag,
			'url'          => $url,
			'download_url' => $download !== '' ? $download : $url,
			'published_at' => (string)($release['published_at'] ?? ''),
		];
	}

	public static function isNewer(string $latest, string $current): bool {
		return $latest !== '' && preg_match('/^\d+\.\d+\.\d+$/', $latest) && version_compare($latest, $current, '>');
	}

	/**
	 * @return array{0: int, 1: string}
	 */
	private function fetch(string $url): array {
		if ($this->fetcher) {
			return ($this->fetcher)($url, self::TIMEOUT);
		}

		$curl = curl_init($url);

		curl_setopt_array($curl, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => self::TIMEOUT,
			CURLOPT_CONNECTTIMEOUT => 3,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_USERAGENT      => 'CsomagpiacPrestaShop/' . Csomagpiac::VERSION,
			CURLOPT_HTTPHEADER     => ['Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28'],
		]);

		$body = curl_exec($curl);
		$status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
		$error = curl_error($curl);

		curl_close($curl);

		if ($body === false) {
			throw new \RuntimeException('Connection failed: ' . $error);
		}

		return [$status, (string)$body];
	}
}
