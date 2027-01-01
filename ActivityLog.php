<?php
/**
 * Plugin Name: Activity Log
 * Plugin ID: ActivityLog
 * Description: Read-only audit trail of logins, logouts and admin activity, with retention management.
 * Version: 0.3.0
 * Author: Fahad4x4
 * Author URI: https://github.com/fahad4x4
 */

if (!defined('IN_GS')) { die('You cannot load this page directly.'); }

$al_id = basename(__FILE__, '.php');

# language file for this plugin (en_US is merged automatically as fallback)
i18n_merge($al_id) || i18n_merge($al_id, 'en_US');

require_once(GSPLUGINPATH . 'ActivityLog/inc/store.php');
require_once(GSPLUGINPATH . 'ActivityLog/inc/observe.php');

# Media observer (see inc/observe.php). It must run while plugins are being
# included — before exec_action('common'), otherwise SimplePress' own AJAX
# handler exits the request before we can see anything.
al_observe_request();

register_plugin(
	$al_id,
	i18n_r($al_id . '/al_lang_Title'),
	'0.3.0',
	'Fahad4x4',
	'https://github.com/fahad4x4',
	i18n_r($al_id . '/al_lang_Description'),
	'activitylog',
	'al_router'
);

# top-level tab. tabname must match the registered page_type.
add_action('nav-tab', 'createNavTab', array('activitylog', $al_id,
	'<span title="' . i18n_r($al_id . '/al_lang_Title') . '"><svg xmlns="http://www.w3.org/2000/svg" style="vertical-align:middle;" width="22" height="22" viewBox="0 0 24 24"><rect width="24" height="24" fill="none"/><path fill="currentColor" d="M5 3.75A2.75 2.75 0 0 1 7.75 1h8.5A2.75 2.75 0 0 1 19 3.75v16.5A2.75 2.75 0 0 1 16.25 23h-8.5A2.75 2.75 0 0 1 5 20.25zm2.75-1.25c-.69 0-1.25.56-1.25 1.25v16.5c0 .69.56 1.25 1.25 1.25h8.5c.69 0 1.25-.56 1.25-1.25V3.75c0-.69-.56-1.25-1.25-1.25zM8 6h8v1.5H8zm0 3.5h8V11H8zm0 3.5h5v1.5H8z"/></svg> ' . i18n_r($al_id . '/al_lang_Title') . '</span>'
));

# activity hooks (all verified against the core sources)
add_action('successful-login-end', 'al_hook_login_success');
add_action('logout', 'al_hook_logout');
add_action('changedata-aftersave', 'al_hook_page_save');
add_action('page-delete', 'al_hook_page_delete');
add_action('file-uploaded', 'al_hook_file_upload');
add_action('archive-backup', 'al_hook_backup');

# File/folder deletion and SimplePress media. The core and SimplePress hooks
# below exist only after the upstream patch (see ActivityLog/docs/upstream-hooks.md); until
# then al_observe_request() covers the same operations from the request.
add_action('file-deleted', 'al_hook_file_deleted');
add_action('folder-deleted', 'al_hook_folder_deleted');
add_action('simplepress-media-uploaded', 'al_hook_sp_media', array('upload'));
add_action('simplepress-media-deleted', 'al_hook_sp_media', array('delete'));
add_action('simplepress-media-renamed', 'al_hook_sp_media', array('rename'));

# Retention / delete actions must run before any page output, because load.php
# renders the admin header before calling our page function. They are gated by
# a valid session cookie plus a CSRF nonce.
if (isset($_GET['id'], $_POST['al_action']) && $_GET['id'] === $al_id && cookie_check()) {
	require_once(GSPLUGINPATH . 'ActivityLog/inc/page.php');
	al_handle_post();
}

# -------------------------------------------------------
# Page router (called by load.php through load_data)
# -------------------------------------------------------
function al_router() {
	require_once(GSPLUGINPATH . 'ActivityLog/inc/page.php');
	al_render_page();
}

# -------------------------------------------------------
# Hook handlers
# -------------------------------------------------------
function al_hook_login_success() {
	global $USR;
	# The core lowercases the canonical name into $USR before this hook fires
	# (login_functions.php:43,72); the raw POST value only differs in case, which
	# used to split one user into two identities in the log.
	$user = (isset($USR) && $USR !== '') ? (string)$USR : '';
	if ($user === '' && isset($_POST['userid'])) $user = trim((string)$_POST['userid']);
	al_log_append('login_success', '', array(), $user);
}

function al_hook_logout() {
	global $USR;
	al_log_append('logout', '', array(), $USR);
}

function al_hook_page_save() {
	global $url, $title, $existingurl, $status;

	# changedata.php only writes to GSAUTOSAVEPATH when $autoSaveDraft is true,
	# and that flag is hard-coded to false in this core version (changedata.php:18).
	# Autosave requests therefore save the real page and must be recorded.
	$meta = array(
		'title' => isset($title) ? (string)$title : '',
		'kind'  => (isset($existingurl) && $existingurl !== null && $existingurl !== '') ? 'update' : 'create',
	);
	if (isset($_POST['autosave']) && $_POST['autosave'] === 'true') {
		$meta['autosave'] = true;
	}

	# XMLsave() sets $status (bool/int) before changedata-aftersave fires.
	$result = (isset($status) && $status) ? 'ok' : 'error';
	al_log_append('page_save', isset($url) ? (string)$url : '', $meta, null, $result);
}

function al_hook_page_delete() {
	global $status;
	# delete_file() returns the string 'success' or 'error'.
	$result = (isset($status) && $status === 'success') ? 'ok' : 'error';
	al_log_append('page_delete', isset($_GET['id']) ? (string)$_GET['id'] : '', array(), null, $result);
}

function al_hook_file_upload() {
	global $file_loc, $file;
	$final = isset($file_loc) && $file_loc ? basename($file_loc) : '';
	# upload.php does not check move_uploaded_file(); verify the file exists.
	$result = ($final !== '' && is_file($file_loc)) ? 'ok' : 'error';
	al_log_append('file_upload', $final, array(
		'original' => isset($file) ? (string)$file : '',
	), null, $result);
}

/**
 * Core hook the upstream patch adds in admin/deletefile.php after
 * delete_upload(): $file, $path and $status are script globals there, exactly
 * like $status in the page-delete handler above.
 */
function al_hook_file_deleted() {
	global $file, $path, $status;
	$name = isset($file) ? basename((string)$file) : '';
	if ($name === '') return;
	$GLOBALS['al_official_logged'] = true;
	$meta = al_observe_meta(isset($path) ? (string)$path : '');
	$ok = isset($status) ? ($status === 'success') : true;
	al_log_append('file_delete', $name, $meta, null, $ok ? 'ok' : 'error');
}

/** Upstream patch in admin/deletefile.php after rmdir() for folders. */
function al_hook_folder_deleted() {
	global $folder, $path, $status;
	$name = isset($folder) ? basename((string)$folder) : '';
	if ($name === '') return;
	$GLOBALS['al_official_logged'] = true;
	$meta = al_observe_meta(isset($path) ? (string)$path : '');
	$meta['type'] = 'folder';
	$ok = isset($status) ? ($status === 'success') : true;
	al_log_append('file_delete', $name, $meta, null, $ok ? 'ok' : 'error');
}

/**
 * Upstream hooks added to SimplePress' media handlers. They publish
 * $GLOBALS['sp_media_event'] (see ActivityLog/docs/upstream-hooks.md); when the payload is
 * missing the handler stays silent and the request observer handles the case.
 */
function al_hook_sp_media($action) {
	$e = isset($GLOBALS['sp_media_event']) && is_array($GLOBALS['sp_media_event']) ? $GLOBALS['sp_media_event'] : array();
	if (empty($e)) return;
	$GLOBALS['al_official_logged'] = true;

	if ($action === 'upload') {
		$files = isset($e['files']) && is_array($e['files']) ? $e['files'] : array();
		foreach ($files as $f) {
			$name = isset($f['name']) ? basename((string)$f['name']) : '';
			if ($name === '') continue;
			$meta = al_observe_meta(isset($f['path']) ? (string)$f['path'] : '');
			$meta['by'] = 'simplepress';
			if (!empty($f['original'])) $meta['original'] = (string)$f['original'];
			al_log_append('file_upload', $name, $meta, null, 'ok');
		}
	} elseif ($action === 'delete') {
		$paths = isset($e['paths']) && is_array($e['paths']) ? $e['paths'] : array();
		$failed = isset($e['errors']) && is_array($e['errors']) ? $e['errors'] : array();
		foreach ($paths as $rel) {
			$rel = (string)$rel;
			if ($rel === '') continue;
			$dir = dirname($rel);
			$meta = al_observe_meta($dir === '.' ? '' : $dir);
			$meta['by'] = 'simplepress';
			if (in_array($rel, $failed, true)) $meta['error'] = 'not_deleted';
			$ok = !in_array($rel, $failed, true);
			al_log_append('file_delete', basename($rel), $meta, null, $ok ? 'ok' : 'error');
		}
	} elseif ($action === 'rename') {
		$from = isset($e['from']) ? (string)$e['from'] : '';
		$to = isset($e['to']) ? (string)$e['to'] : '';
		if ($from === '' && $to === '') return;
		$dir = dirname($from);
		$meta = al_observe_meta($dir === '.' || $dir === '' ? '' : $dir);
		$meta['from'] = basename($from);
		$meta['by'] = 'simplepress';
		if (isset($e['type']) && $e['type'] === 'folder') $meta['type'] = 'folder';
		al_log_append('file_rename', basename($to), $meta, null, 'ok');
	}
}

function al_hook_backup() {
	# archive-backup fires when the backup is requested, before zip.php creates
	# the archive (zip.php has no hook), so this is recorded as a request only.
	al_log_append('backup_request', '', array('note' => 'requested'));
}
