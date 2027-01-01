<?php
/**
 * Activity Log — media observer (bridge)
 *
 * The core fires no hook when an uploaded file or folder is deleted
 * (admin/deletefile.php calls delete_upload()/rmdir() and redirects), and the
 * bundled SimplePress plugin fires no hook at all for its media manager
 * (plugins/simplepress/includes/media.php: wp_simple_async_upload,
 * wp_simple_media_delete, wp_simple_media_rename, wp_simple_media_rename_folder).
 *
 * Until core/SimplePress hooks exist (see the upstream patch), this bridge
 * records those operations by looking at the request at plugin-load time —
 * which is before every `common` callback, so it always runs before
 * SimplePress' own handler can exit — and verifying the result at shutdown by
 * looking at the filesystem.
 *
 * Rules it obeys:
 *   - only for an authenticated admin request (cookie_check),
 *   - only when the request carries a valid nonce (same check the target does),
 *   - never trusts a path from the request (no '..', must stay under uploads),
 *   - never writes when an official hook already logged in this request,
 *   - failures are swallowed: an audit trail must never break the action.
 */

if (!defined('IN_GS')) { die('You cannot load this page directly.'); }

/** Root of the uploads folder, with a trailing slash. */
function al_observe_base() {
	if (defined('GSDATAUPLOADPATH')) return rtrim((string)GSDATAUPLOADPATH, '/\\') . '/';
	return '';
}

/**
 * Normalises a relative directory taken from the request.
 * Returns '' for the uploads root, 'sub/' for a sub folder, or null if the
 * value is unusable (traversal, control characters, absolute path).
 */
function al_observe_rel($path) {
	$path = (string)$path;
	if ($path === '') return '';
	$path = str_replace('\\', '/', $path);
	if (strpos($path, "\0") !== false) return null;
	$path = trim($path, '/');
	if ($path === '') return '';
	$parts = array();
	foreach (explode('/', $path) as $part) {
		if ($part === '' || $part === '.') continue;
		if ($part === '..') return null;
		if (preg_match('/[\x00-\x1f]/', $part)) return null;
		$parts[] = $part;
	}
	return count($parts) ? implode('/', $parts) . '/' : '';
}

/**
 * Normalises a relative file path. Returns 'sub/name' or null.
 */
function al_observe_rel_file($path) {
	$rel = al_observe_rel($path);
	if ($rel === null || $rel === '') return null;
	return rtrim($rel, '/');
}

/** Directory listing (bounded), names only. */
function al_observe_list($dir) {
	$out = array();
	if ($dir === '' || !is_dir($dir)) return $out;
	$h = @opendir($dir);
	if (!$h) return $out;
	$n = 0;
	while (($e = readdir($h)) !== false && $n < 4000) {
		if ($e === '.' || $e === '..') continue;
		$out[] = (string)$e;
		$n++;
	}
	closedir($h);
	return $out;
}

/** Original names from a $_FILES['file'] entry (single or multiple). */
function al_observe_originals($files) {
	$out = array();
	if (!is_array($files) || !isset($files['name'])) return $out;
	foreach ((array)$files['name'] as $name) {
		if (is_string($name) && $name !== '') $out[] = $name;
	}
	return $out;
}

function al_observe_meta($path) {
	$path = rtrim((string)$path, '/');
	return $path === '' ? array() : array('path' => $path);
}

/** True when SimplePress is loaded and can verify its own nonce. */
function al_observe_sp_ready() {
	return function_exists('sp_verify_nonce');
}

/**
 * Called from the plugin bootstrap, i.e. while plugins are being included and
 * before `exec_action('common')`. Cheap: returns immediately unless the request
 * is one of the media operations we care about.
 */
function al_observe_request() {
	if (empty($_SERVER['SCRIPT_NAME'])) return;
	if (!function_exists('cookie_check') || !cookie_check()) return;

	$script = basename(str_replace('\\', '/', (string)$_SERVER['SCRIPT_NAME']));
	$base = al_observe_base();
	if ($base === '') return;

	$pending = array();

	if ($script === 'deletefile.php') {
		# same gate as admin/deletefile.php
		$nonce = isset($_GET['nonce']) ? (string)$_GET['nonce'] : '';
		if (!function_exists('check_nonce') || !check_nonce($nonce, 'delete', 'deletefile.php')) return;

		if (isset($_GET['file'])) {
			$path = al_observe_rel(isset($_GET['path']) ? $_GET['path'] : '');
			$file = basename((string)$_GET['file']);
			if ($path === null || $file === '') return;
			$full = $base . $path . $file;
			if (!is_file($full)) return; # nothing to remove: the core reports the error itself
			$pending[] = array('kind' => 'core_file', 'file' => $file, 'path' => $path, 'full' => $full);
		} elseif (isset($_GET['folder'])) {
			$path = al_observe_rel(isset($_GET['path']) ? $_GET['path'] : '');
			$folder = basename((string)$_GET['folder']);
			if ($path === null || $folder === '') return;
			$full = $base . $path . $folder;
			if (!is_dir($full)) return;
			$pending[] = array('kind' => 'core_folder', 'folder' => $folder, 'path' => $path, 'full' => $full);
		}
	} elseif ($script === 'upload.php' && isset($_GET['action']) && strpos((string)$_GET['action'], 'wp_simple_') === 0) {
		if (strtoupper(isset($_SERVER['REQUEST_METHOD']) ? (string)$_SERVER['REQUEST_METHOD'] : '') !== 'POST') return;
		if (!al_observe_sp_ready()) return;
		$nonce = isset($_POST['sp_nonce']) ? (string)$_POST['sp_nonce'] : '';
		if (!sp_verify_nonce('media_upload', $nonce)) return;

		$action = (string)$_GET['action'];

		if ($action === 'wp_simple_async_upload') {
			$sub = al_observe_rel(isset($_POST['path']) ? $_POST['path'] : '');
			if ($sub === null) return;
			$dir = $base . $sub;
			$pending[] = array(
				'kind'      => 'sp_upload',
				'dir'       => $dir,
				'path'      => $sub,
				'before'    => al_observe_list($dir),
				'originals' => al_observe_originals(isset($_FILES['file']) ? $_FILES['file'] : null),
			);
		} elseif ($action === 'wp_simple_media_delete') {
			$paths = isset($_POST['paths']) ? $_POST['paths'] : array();
			if (is_string($paths)) {
				$decoded = json_decode($paths, true);
				$paths = is_array($decoded) ? $decoded : array();
			}
			if (!is_array($paths)) return;
			$items = array();
			foreach (array_slice($paths, 0, 100) as $raw) {
				if (!is_string($raw)) continue;
				$rel = al_observe_rel_file($raw);
				if ($rel === null) continue;
				$full = $base . $rel;
				if (!is_file($full)) continue;
				$items[] = array('rel' => $rel, 'full' => $full);
			}
			if ($items) $pending[] = array('kind' => 'sp_delete', 'items' => $items);
		} elseif ($action === 'wp_simple_media_rename') {
			$rel = al_observe_rel_file(isset($_POST['path']) ? $_POST['path'] : '');
			if ($rel === null) return;
			$full = $base . $rel;
			if (!is_file($full)) return;
			$pending[] = array(
				'kind'   => 'sp_rename',
				'base'   => $base,
				'oldRel' => $rel,
				'dir'    => dirname($full),
				'before' => al_observe_list(dirname($full)),
			);
		} elseif ($action === 'wp_simple_media_rename_folder') {
			$rel = al_observe_rel_file(isset($_POST['path']) ? $_POST['path'] : '');
			if ($rel === null) return;
			$full = $base . $rel;
			if (!is_dir($full)) return;
			$pending[] = array(
				'kind'   => 'sp_rename_folder',
				'base'   => $base,
				'oldRel' => $rel,
				'dir'    => dirname($full),
				'before' => al_observe_list(dirname($full)),
			);
		}
	}

	if (empty($pending)) return;
	$GLOBALS['al_observe_pending'] = $pending;
	register_shutdown_function('al_observe_finish');
}

/**
 * Runs after the request finished (including after a redirect or an AJAX exit).
 * Verifies what actually changed on disk and writes one row per item.
 */
function al_observe_finish() {
	if (!empty($GLOBALS['al_official_logged'])) return; # an official hook already wrote it
	if (empty($GLOBALS['al_observe_pending'])) return;
	$pending = $GLOBALS['al_observe_pending'];
	$GLOBALS['al_observe_pending'] = array();

	try {
		foreach ($pending as $p) {
			switch ($p['kind']) {
				case 'core_file':
					$ok = !is_file($p['full']);
					al_log_append('file_delete', $p['file'], al_observe_meta($p['path']), null, $ok ? 'ok' : 'error');
					break;

				case 'core_folder':
					$meta = al_observe_meta($p['path']);
					$meta['type'] = 'folder';
					$ok = !is_dir($p['full']);
					al_log_append('file_delete', $p['folder'], $meta, null, $ok ? 'ok' : 'error');
					break;

				case 'sp_upload':
					$now = al_observe_list($p['dir']);
					$new = array_values(array_diff($now, $p['before']));
					foreach ($new as $name) {
						$meta = al_observe_meta($p['path']);
						$meta['by'] = 'simplepress';
						$orig = al_observe_pick_original($name, $p['originals']);
						if ($orig !== '') $meta['original'] = $orig;
						al_log_append('file_upload', $name, $meta, null, 'ok');
					}
					break;

				case 'sp_delete':
					foreach ($p['items'] as $it) {
						$dir = dirname($it['rel']);
						$meta = al_observe_meta($dir === '.' ? '' : $dir);
						$meta['by'] = 'simplepress';
						$ok = !is_file($it['full']);
						al_log_append('file_delete', basename($it['rel']), $meta, null, $ok ? 'ok' : 'error');
					}
					break;

				case 'sp_rename':
				case 'sp_rename_folder':
					$isFolder = ($p['kind'] === 'sp_rename_folder');
					$gone = $isFolder ? !is_dir($p['base'] . $p['oldRel']) : !is_file($p['base'] . $p['oldRel']);
					$now = al_observe_list($p['dir']);
					$new = array_values(array_diff($now, $p['before']));
					$to = count($new) === 1 ? $new[0] : '';
					$dir = dirname($p['oldRel']);
					$meta = al_observe_meta($dir === '.' ? '' : $dir);
					$meta['from'] = basename($p['oldRel']);
					$meta['by'] = 'simplepress';
					if ($isFolder) $meta['type'] = 'folder';
					if ($to !== '') $meta['to'] = $to;
					$target = $to !== '' ? $to : basename($p['oldRel']);
					al_log_append('file_rename', $target, $meta, null, ($gone && $to !== '') ? 'ok' : 'error');
					break;
			}
		}
	} catch (Exception $e) {
		# never let the audit trail break the request
	} catch (Error $e) {
	}
}

/**
 * Best-effort mapping between a stored filename and the original upload name.
 * SimplePress sanitises names, so the extension is the stable link.
 */
function al_observe_pick_original($stored, $originals) {
	if (empty($originals)) return '';
	if (count($originals) === 1) return (string)$originals[0];
	$ext = strtolower((string)pathinfo((string)$stored, PATHINFO_EXTENSION));
	foreach ($originals as $orig) {
		if (strtolower((string)pathinfo((string)$orig, PATHINFO_EXTENSION)) === $ext) return (string)$orig;
	}
	return '';
}
