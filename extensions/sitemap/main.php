<?php
/*
 * Sitemap extension, loaded while the extension is enabled (and by sitemap.php).
 *
 * Output layout
 *   sitemap.xml                    sitemap index
 *   sitemap-main.xml               home page, boards, catalogs, static pages, stats
 *   sitemap-board-<slug>.xml       every thread of one board (extra files sitemap-board-<slug>.2.xml ... past 40000 threads)
 *
 * Everything is generated in one pass, cached under extensions/sitemap/cache and reused for SCHAN_SITEMAP_TTL seconds.
 */
if (!defined('SCHAN_BOARD')) {
	die('');
}

if (!defined('SITEMAP_MAX_URLS')) {
	define('SITEMAP_MAX_URLS', 40000); // the protocol allows 50000 per file, stay below it
}

function sitemapTTL() {
	$ttl = defined('SCHAN_SITEMAP_TTL') ? (int)SCHAN_SITEMAP_TTL : 900;
	return max(0, $ttl);
}

function sitemapCacheDir() {
	return __DIR__ . '/cache';
}

// public address of the install without a trailing slash, '' when it cannot be worked out
function sitemapBaseURL() {
	if (defined('SCHAN_SITEMAP_URL') && trim((string)SCHAN_SITEMAP_URL) !== '') {
		return rtrim(trim((string)SCHAN_SITEMAP_URL), '/');
	}

	$host = isset($_SERVER['HTTP_HOST']) ? strtolower((string)$_SERVER['HTTP_HOST']) : '';
	// the Host header is client controlled: accept plain host names, IPv4 and an optional port only
	if (!preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:[0-9]{1,5})?$/', $host)) {
		return '';
	}

	$https = false;
	if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
		$https = true;
	} else if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower(trim(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_PROTO'])[0])) === 'https') {
		$https = true;
	} else if (isset($_SERVER['HTTP_CF_VISITOR']) && strpos((string)$_SERVER['HTTP_CF_VISITOR'], '"https"') !== false) {
		$https = true;
	} else if (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
		$https = true;
	}

	return ($https ? 'https://' : 'http://') . $host . installRootURL();
}

function sitemapEsc($text) {
	return htmlspecialchars((string)$text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function sitemapDate($ts) {
	$ts = (int)$ts;
	return $ts > 0 ? gmdate('Y-m-d\TH:i:s\Z', $ts) : '';
}

function sitemapUrlEntry($loc, $lastmod = 0, $changefreq = '', $priority = '') {
	$x = "\t<url>\n\t\t<loc>" . sitemapEsc($loc) . "</loc>\n";
	$d = sitemapDate($lastmod);
	if ($d !== '') {
		$x .= "\t\t<lastmod>" . $d . "</lastmod>\n";
	}
	if ($changefreq !== '') {
		$x .= "\t\t<changefreq>" . $changefreq . "</changefreq>\n";
	}
	if ($priority !== '') {
		$x .= "\t\t<priority>" . $priority . "</priority>\n";
	}
	return $x . "\t</url>\n";
}

function sitemapWrapUrlset($entries) {
	return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
		. '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"
		. $entries
		. "</urlset>\n";
}

// boards the public can see: not hidden, not the overboard (unless asked for)
function sitemapPublicBoards() {
	$hidden = function_exists('storeJsonGet') ? storeJsonGet('boardhidden', array()) : array();
	$out = array();
	foreach (allBoards() as $b) {
		$slug = isset($b['slug']) ? (string)$b['slug'] : '';
		if (!preg_match('/^[a-z0-9_-]{1,64}$/', $slug)) {
			continue;
		}
		if (isset($hidden[$slug])) {
			continue;
		}
		if (defined('SCHAN_OVERBOARD') && $slug === SCHAN_OVERBOARD && !(defined('SCHAN_SITEMAP_OVERBOARD') && SCHAN_SITEMAP_OVERBOARD)) {
			continue;
		}
		$out[] = $b;
	}
	return $out;
}

// newest modification time of a file, 0 when it does not exist
function sitemapFileTime($rel) {
	$path = SCHAN_ROOT_DIR . '/' . $rel;
	return is_file($path) ? (int)filemtime($path) : 0;
}

// builds every sitemap file in one pass, returns array(file name => xml)
function sitemapBuildAll($base) {
	@set_time_limit(0);

	$files = array();
	$children = array(); // name => lastmod
	$main = '';
	$main_last = 0;

	// home page
	$home_ts = max(sitemapFileTime('index.html'), sitemapFileTime('index.php'));
	$main .= sitemapUrlEntry($base . '/', $home_ts, 'daily', '1.0');
	$main_last = max($main_last, $home_ts);

	$boards = sitemapPublicBoards();
	$previous_forced = isset($GLOBALS['schan_forced_board']) ? $GLOBALS['schan_forced_board'] : null;

	foreach ($boards as $b) {
		$slug = $b['slug'];
		$GLOBALS['schan_forced_board'] = $slug;

		$threads = array();
		foreach (allThreads() as $t) { // only approved threads
			$threads[] = array((int)$t['id'], max((int)(isset($t['bumped']) ? $t['bumped'] : 0), (int)(isset($t['timestamp']) ? $t['timestamp'] : 0)));
		}
		usort($threads, function ($a, $c) {
			return $a[0] <=> $c[0];
		});

		$board_last = 0;
		foreach ($threads as $t) {
			$board_last = max($board_last, $t[1]);
		}

		// board index and catalog go in the main file
		$main .= sitemapUrlEntry($base . '/' . $slug . '/', $board_last, 'hourly', '0.8');
		if (!defined('SCHAN_CATALOG') || SCHAN_CATALOG) {
			$main .= sitemapUrlEntry($base . '/' . $slug . '/catalog.html', $board_last, 'hourly', '0.5');
		}
		$main_last = max($main_last, $board_last);

		// threads, split in files of SITEMAP_MAX_URLS
		if (!empty($threads)) {
			$chunks = array_chunk($threads, SITEMAP_MAX_URLS);
			foreach ($chunks as $i => $chunk) {
				$entries = '';
				$chunk_last = 0;
				foreach ($chunk as $t) {
					$entries .= sitemapUrlEntry($base . '/' . $slug . '/res/' . $t[0] . '.html', $t[1], 'weekly', '0.6');
					$chunk_last = max($chunk_last, $t[1]);
				}
				$name = 'sitemap-board-' . $slug . ($i > 0 ? '.' . ($i + 1) : '') . '.xml';
				$files[$name] = sitemapWrapUrlset($entries);
				$children[$name] = $chunk_last;
			}
		}
	}
	$GLOBALS['schan_forced_board'] = $previous_forced;

	// static pages (Manage > Pages)
	if (function_exists('pagesLoad')) {
		foreach (pagesLoad() as $slug => $page) {
			$slug = (string)$slug;
			if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/', $slug)) {
				continue;
			}
			$ts = max((int)(isset($page['updated']) ? $page['updated'] : 0), (int)(isset($page['created']) ? $page['created'] : 0));
			$main .= sitemapUrlEntry($base . '/' . $slug . '.html', $ts, 'monthly', '0.4');
			$main_last = max($main_last, $ts);
		}
	}

	// stats page, only when that extension is on and the page was generated
	if (function_exists('extensionEnabled') && extensionEnabled('stats') && is_file(SCHAN_ROOT_DIR . '/stats.html')) {
		$ts = sitemapFileTime('stats.html');
		$main .= sitemapUrlEntry($base . '/stats.html', $ts, 'hourly', '0.3');
		$main_last = max($main_last, $ts);
	}

	$files['sitemap-main.xml'] = sitemapWrapUrlset($main);
	$children = array('sitemap-main.xml' => $main_last) + $children;

	// the index
	$idx = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
		. '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
	foreach ($children as $name => $last) {
		$idx .= "\t<sitemap>\n\t\t<loc>" . sitemapEsc($base . '/' . $name) . "</loc>\n";
		$d = sitemapDate($last);
		if ($d !== '') {
			$idx .= "\t\t<lastmod>" . $d . "</lastmod>\n";
		}
		$idx .= "\t</sitemap>\n";
	}
	$idx .= "</sitemapindex>\n";
	$files['sitemap.xml'] = $idx;

	return $files;
}

// reads the cached files if they are fresh and were made for this base address, else null
function sitemapCacheRead($base, $allow_stale = false) {
	$dir = sitemapCacheDir();
	$meta_file = $dir . '/meta.json';
	if (!is_file($meta_file)) {
		return null;
	}
	$meta = json_decode((string)@file_get_contents($meta_file), true);
	if (!is_array($meta) || !isset($meta['base'], $meta['time'], $meta['files']) || $meta['base'] !== $base || !is_array($meta['files'])) {
		return null;
	}
	if (!$allow_stale && (int)$meta['time'] < time() - sitemapTTL()) {
		return null;
	}
	$out = array();
	foreach ($meta['files'] as $name) {
		if (!is_string($name) || !preg_match('/^sitemap[a-z0-9._-]*\.xml$/', $name)) {
			return null;
		}
		$data = @file_get_contents($dir . '/' . $name);
		if ($data === false) {
			return null;
		}
		$out[$name] = $data;
	}
	return array('files' => $out, 'time' => (int)$meta['time']);
}

function sitemapCacheWrite($base, $files) {
	$dir = sitemapCacheDir();
	if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
		return false;
	}
	if (!is_writable($dir)) {
		return false;
	}
	// remove the files of the previous run (boards or chunks that no longer exist)
	foreach ((array)glob($dir . '/sitemap*.xml') as $old) {
		@unlink($old);
	}
	foreach ($files as $name => $xml) {
		$tmp = @tempnam($dir, 'tmp');
		if ($tmp === false || @file_put_contents($tmp, $xml) === false) {
			return false;
		}
		@chmod($tmp, 0644);
		if (!@rename($tmp, $dir . '/' . $name)) {
			@unlink($tmp);
			return false;
		}
	}
	// meta last, a reader never sees a half written set
	$meta = json_encode(array('base' => $base, 'time' => time(), 'files' => array_keys($files)));
	$tmp = @tempnam($dir, 'tmp');
	if ($tmp === false || @file_put_contents($tmp, $meta) === false) {
		return false;
	}
	@chmod($tmp, 0644);
	return @rename($tmp, $dir . '/meta.json');
}

// every sitemap file for $base, from the cache when possible. array('files' => ..., 'time' => ...)
function sitemapGet($base) {
	$cached = sitemapCacheRead($base);
	if ($cached !== null) {
		return $cached;
	}

	// one request regenerates, the others keep serving the old copy
	$dir = sitemapCacheDir();
	if (!is_dir($dir)) {
		@mkdir($dir, 0755, true);
	}
	$lock = is_dir($dir) && is_writable($dir) ? @fopen($dir . '/.lock', 'c') : false;
	$have_lock = false;
	if ($lock) {
		$have_lock = @flock($lock, LOCK_EX | LOCK_NB);
		if (!$have_lock) {
			$stale = sitemapCacheRead($base, true);
			if ($stale !== null) {
				fclose($lock);
				return $stale;
			}
			// nothing to serve yet, wait for the other request to finish
			@flock($lock, LOCK_EX);
			$have_lock = true;
			$cached = sitemapCacheRead($base);
			if ($cached !== null) {
				@flock($lock, LOCK_UN);
				fclose($lock);
				return $cached;
			}
		}
	}

	$files = sitemapBuildAll($base);
	sitemapCacheWrite($base, $files);

	if ($lock) {
		if ($have_lock) {
			@flock($lock, LOCK_UN);
		}
		fclose($lock);
	}
	return array('files' => $files, 'time' => time());
}

function sitemapRobotsTxt($base) {
	$txt = "User-agent: *\n"
		. "Disallow: /mod.php\n"
		. "Disallow: /imgboard.php\n"
		. "Disallow: /search.php\n"
		. "Disallow: /inc/\n"
		. "Disallow: /extensions/\n"
		. "\n"
		. 'Sitemap: ' . $base . "/sitemap.xml\n";
	// when installed in a sub folder the Disallow paths need that prefix
	$root = installRootURL();
	if ($root !== '') {
		$txt = str_replace(array("Disallow: /"), array("Disallow: " . $root . "/"), $txt);
	}
	return $txt;
}

// answers one request for $file (e.g. 'sitemap.xml', 'sitemap-board-b.xml', 'robots.txt') and exits
function sitemapServe($file) {
	$file = (string)$file;

	$base = sitemapBaseURL();
	if ($base === '') {
		http_response_code(400);
		header('Content-Type: text/plain; charset=UTF-8');
		echo "Cannot work out the site address. Define SCHAN_SITEMAP_URL in inc/instance_config.php.\n";
		exit;
	}

	if ($file === 'robots.txt') {
		if (defined('SCHAN_SITEMAP_ROBOTS') && !SCHAN_SITEMAP_ROBOTS) {
			http_response_code(404);
			exit;
		}
		// a real robots.txt is served by Apache before this point, so here there is none
		header('Content-Type: text/plain; charset=UTF-8');
		header('Cache-Control: public, max-age=3600');
		echo sitemapRobotsTxt($base);
		exit;
	}

	if (!preg_match('/^sitemap(-[a-z0-9._-]{1,100})?\.xml$/', $file)) {
		http_response_code(404);
		exit;
	}

	$set = sitemapGet($base);
	if (!isset($set['files'][$file])) {
		http_response_code(404);
		header('Content-Type: text/plain; charset=UTF-8');
		echo "Not found\n";
		exit;
	}

	$last = (int)$set['time'];
	$etag = '"' . md5($set['files'][$file]) . '"';
	header('Content-Type: application/xml; charset=UTF-8');
	header('Cache-Control: public, max-age=300');
	header('ETag: ' . $etag);
	header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $last) . ' GMT');
	header('X-Robots-Tag: noindex'); // the sitemap itself should not show up in search results
	if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string)$_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
		http_response_code(304);
		exit;
	}
	echo $set['files'][$file];
	exit;
}

// called when the extension is uninstalled
function sitemap_ExtensionWipe() {
	$dir = sitemapCacheDir();
	$ok = true;
	foreach ((array)glob($dir . '/{,.}*', GLOB_BRACE) as $f) {
		$base = basename($f);
		if ($base === '.' || $base === '..') {
			continue;
		}
		if (is_file($f) && !@unlink($f)) {
			$ok = false;
		}
	}
	@rmdir($dir);
	return $ok && !is_dir($dir);
}
