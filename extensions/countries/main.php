<?php
/*
 * Country blocking extension, loaded while the extension is enabled.
 * (Moved from inc/ into extensions/, like the other drop-in extensions.)
 */
if (!defined('SCHAN_BOARD')) {
	die('');
}

// blocked countries

// posters from a blocked country (GeoIP db, or the Cloudflare header if enabled) can't post
// stored in the 'boardflags' setting under "blocked:countries" as ISO codes
function blockedCountries() {
	$cfg = flagsConfig();
	$list = (isset($cfg['blocked:countries']) && is_array($cfg['blocked:countries'])) ? $cfg['blocked:countries'] : array();
	$out = array();
	foreach ($list as $c) {
		$c = strtoupper(trim((string)$c));
		if (preg_match('/^[A-Z]{2}$/', $c)) {
			$out[$c] = $c;
		}
	}
	ksort($out);
	return array_values($out);
}

function blockedCountriesSet($codes) {
	$clean = array();
	foreach ($codes as $c) {
		$c = strtoupper(trim((string)$c));
		if (preg_match('/^[A-Z]{2}$/', $c)) {
			$clean[$c] = $c;
		}
	}
	ksort($clean);
	$cfg = flagsConfig();
	if (empty($clean)) {
		unset($cfg['blocked:countries']);
	} else {
		$cfg['blocked:countries'] = array_values($clean);
	}
	return flagsConfigSave($cfg);
}

// english name of a country code (needs PHP's intl extension; falls back to the code)
function countryNameFor($code) {
	$code = strtoupper($code);
	if (class_exists('Locale')) {
		$n = @Locale::getDisplayRegion('-' . $code, 'en');
		if (is_string($n) && $n !== '' && $n !== $code && stripos($n, 'unknown') === false) {
			return $n;
		}
	}
	return $code;
}

// stops the request when the poster's country is blocked
function countryBlockCheck() {
	$list = blockedCountries();
	if (empty($list)) {
		return;
	}
	$code = strtoupper(flagCountryCode());
	if ($code !== '' && in_array($code, $list, true)) {
		fancyDie(sprintf(__('Posting from your country (%s) has been disabled.'), htmlentities($code)));
	}
}

