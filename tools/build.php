<?php
/**
 * Telepítőcsomag készítése: dist/csomagpiac-{verzió}.zip (Modulok > Modulkezelő > Modul feltöltése).
 *
 * A zipben a fájlok a csomagpiac/ mappában vannak, ahogy a PrestaShop elvárja.
 *
 * Használat: php tools/build.php
 */
$root = dirname(__DIR__);
$src = $root . '/csomagpiac';
$dist = $root . '/dist';

if (!class_exists('ZipArchive')) {
	fwrite(STDERR, "The zip PHP extension is required.\n");
	exit(1);
}

$module = (string)file_get_contents($src . '/csomagpiac.php');
$library = (string)file_get_contents($src . '/src/Csomagpiac.php');

if (!preg_match("/this->version = '([^']+)'/", $module, $a) || !preg_match("/VERSION = '([^']+)'/", $library, $b) || $a[1] !== $b[1]) {
	fwrite(STDERR, "Version mismatch between csomagpiac.php and src/Csomagpiac.php.\n");
	exit(1);
}

$version = $a[1];
$target = $dist . '/csomagpiac-' . $version . '.zip';

if (!is_dir($dist)) {
	mkdir($dist, 0755, true);
}

if (is_file($target)) {
	unlink($target);
}

$zip = new ZipArchive();

if ($zip->open($target, ZipArchive::CREATE) !== true) {
	fwrite(STDERR, "Cannot create $target\n");
	exit(1);
}

$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS));
$count = 0;

foreach ($files as $file) {
	$path = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($src) + 1));

	// A PrestaShop által generált és a rendszerfájlok kimaradnak.
	if (preg_match('#(^|/)(\.DS_Store|Thumbs\.db)$#', $path) || preg_match('#^config(_[a-z]{2})?\.xml$#', $path)) {
		continue;
	}

	$zip->addFile($file->getPathname(), 'csomagpiac/' . $path);
	$count++;
}

$zip->close();

printf("%s: %d files, %s KB (version %s)\n", $target, $count, number_format(filesize($target) / 1024, 1), $version);
