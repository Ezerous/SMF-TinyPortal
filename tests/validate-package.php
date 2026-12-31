<?php

function fail_test($message)
{
	fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
	exit(1);
}

function load_xml($path, $context)
{
	if (!is_file($path))
		fail_test($context . ' does not exist');

	$document = new DOMDocument();
	if (!$document->load($path, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR))
		fail_test('could not load ' . $context);

	return $document;
}

$root = dirname(dirname(__FILE__));
$package_namespace = 'http://www.simplemachines.org/xml/package-info';

$release_version_path = $root . '/release-version.txt';
$release_version = is_file($release_version_path) ? trim(file_get_contents($release_version_path)) : '';
if (!preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/', $release_version))
	fail_test('release-version.txt must contain a semantic version such as 0.1.0');

$package = load_xml($root . '/package-info.xml', 'package-info.xml');
$package_versions = $package->getElementsByTagNameNS($package_namespace, 'version');
if ($package_versions->length !== 1)
	fail_test('package-info.xml must contain exactly one package version');
$version = trim($package_versions->item(0)->textContent);

if (!preg_match('/^[0-9]+(\.[0-9]+)+$/', $version))
	fail_test('package version "' . $version . '" is not a numeric dotted version');

$smf1_mod_path = $root . '/SMF1/tinyportal1090.mod';
$smf1_mod = file_get_contents($smf1_mod_path);
if ($smf1_mod === false)
	fail_test('could not read SMF1/tinyportal1090.mod');
if (!preg_match('/<version>\s*([^<]+?)\s*<\/version>/i', $smf1_mod, $smf1_version))
	fail_test('SMF1/tinyportal1090.mod has no version');
if (trim($smf1_version[1]) !== $version)
	fail_test('package-info.xml and SMF1/tinyportal1090.mod versions do not match');

// Keep the package restricted to SMF 1.1.x (legacy advisory upgrades excepted).
foreach (array('install', 'uninstall', 'upgrade') as $tag_name)
{
	$actions = $package->getElementsByTagNameNS($package_namespace, $tag_name);
	for ($i = 0; $i < $actions->length; $i++)
	{
		$action = $actions->item($i);
		$target = trim($action->getAttribute('for'));
		if ($target === '1.1, 1.1.1-1.1.99')
			continue;
		if ($tag_name === 'upgrade' && ($target === '' || $target === '1.0.5-1.0.99') && $action->getElementsByTagNameNS($package_namespace, 'readme')->length === 1 && $action->getElementsByTagName('*')->length === 1)
			continue;
		fail_test('unexpected SMF target for ' . $tag_name . ': ' . $target);
	}
}

$required_directories = $package->getElementsByTagNameNS($package_namespace, 'require-dir');
for ($i = 0; $i < $required_directories->length; $i++)
{
	$name = trim($required_directories->item($i)->getAttribute('name'));
	if ($name === '' || !is_dir($root . '/' . $name))
		fail_test('required directory is missing: ' . $name);
}

foreach (array('modification', 'database', 'code') as $tag_name)
{
	$references = $package->getElementsByTagNameNS($package_namespace, $tag_name);
	for ($i = 0; $i < $references->length; $i++)
	{
		$path = trim($references->item($i)->textContent);
		if ($path !== '' && !is_file($root . '/' . $path))
			fail_test('package reference is missing: ' . $path);
	}
}

$language_removals = $package->getElementsByTagNameNS($package_namespace, 'remove-file');
for ($i = 0; $i < $language_removals->length; $i++)
{
	$removal = $language_removals->item($i);
	$name = trim($removal->getAttribute('name'));
	if (strpos($name, '$languagedir/') !== 0)
		continue;

	$language_file = substr($name, strlen('$languagedir/'));
	if (!is_file($root . '/common/Themes/default/languages/' . $language_file))
		fail_test('language uninstall path does not match a packaged file: ' . $name);
}

$smf1_install = file_get_contents($root . '/SMF1/tp_install.php');
if ($smf1_install === false)
	fail_test('could not read SMF1/tp_install.php');
if (strpos($smf1_install, 'pub_start`INT') !== false || strpos($smf1_install, 'pub_end` default 0 INT') !== false)
	fail_test('SMF1 article migration contains malformed pub_start/pub_end ALTER syntax');

foreach (array(
	$root . '/SMF1/Sources/TPdlmanager.php',
	$root . '/SMF1/tp-files/tp-blockcodes/minicalendar.blockcode',
) as $compatibility_path)
{
	$compatibility_code = file_get_contents($compatibility_path);
	if ($compatibility_code === false)
		fail_test('could not read compatibility file: ' . $compatibility_path);
	if (strpos($compatibility_code, 'create_function(') !== false || preg_match('/\beach\s*\(/', $compatibility_code) || preg_match('/\bmktime\s*\(\s*\)/', $compatibility_code))
		fail_test('removed PHP runtime API remains in ' . $compatibility_path);
}

echo 'PASS: package XML, version consistency, required paths, language uninstall paths, SMF1 migration and runtime API checks' . PHP_EOL;

?>
