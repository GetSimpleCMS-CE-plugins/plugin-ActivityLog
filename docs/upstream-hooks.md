# Upstream hooks for file operations

Activity Log can record a file deletion or a SimplePress media action only if
something tells it that the action happened. Today nothing does:

- `admin/deletefile.php` deletes uploads (`delete_upload()`), folders (`rmdir()`)
  and pages, then redirects — only the page branch fires a hook
  (`page-delete`).
- `plugins/simplepress/includes/media.php` handles upload, delete and rename
  through `$_GET['action'] = wp_simple_…` AJAX handlers and never calls
  `exec_action()` / `do_action()` / `apply_filters()` anywhere in the plugin.

This document is the contract the plugin expects, and the patch that provides
it (opened as GetSimpleCMS-CE/GetSimpleCMS-CE#98). Until the patch is merged, `inc/observe.php` covers the same operations
from the request; it turns itself off automatically as soon as a hook fires.

## Contract

Actions receive no arguments in GetSimple (`exec_action($a)` calls the hook
with the arguments registered at `add_action()` time), so the payload travels
in script globals, exactly like `$status` for `page-delete`, `$file_loc`/`$file`
for `file-uploaded`, and `$url`/`$title` for `changedata-aftersave`.

| Hook | Globals read by the plugin | Meaning |
|---|---|---|
| `file-deleted` | `$file`, `$path`, `$status` | an upload was deleted; `$status` is `'success'` or `'error'` |
| `folder-deleted` | `$folder`, `$path`, `$status` | an upload folder was deleted |
| `simplepress-media-uploaded` | `$GLOBALS['sp_media_event']` | one or more files stored |
| `simplepress-media-deleted` | `$GLOBALS['sp_media_event']` | files removed (possibly with errors) |
| `simplepress-media-renamed` | `$GLOBALS['sp_media_event']` | a file or folder renamed |

`$GLOBALS['sp_media_event']` shape (all keys optional, the plugin skips what is
missing and never assumes more than it is given):

```php
// upload
array('files' => array(
    array('name' => 'final-name.jpg', 'path' => 'sub/dir/', 'original' => 'My Photo.JPG'),
))
// delete
array('paths' => array('a.jpg', 'sub/b.png'), 'errors' => array('sub/b.png'))
// rename
array('from' => 'old/name.jpg', 'to' => 'old/new-name.jpg', 'type' => 'file') // or 'folder'
```

The plugin ignores the hook when `$GLOBALS['sp_media_event']` is empty, so an
implementation that publishes a different shape cannot break anything — it just
leaves the observer in charge.

## Patch 1 — `admin/deletefile.php`

```php
// uploads
if (isset($_GET['file'])) {
	$path = (isset($_GET['path'])) ? $_GET['path'] : "";
	$file = $_GET['file'];
	$status = delete_upload($file, $path);
	exec_action('file-deleted');                       // ← added

	redirect("upload.php?upd=del-".$status."&id=". $file . "&path=" . $path);
}

// folders
if (isset($_GET['folder'])) {
	$path = (isset($_GET['path'])) ? $_GET['path'] : "";
	$folder = $_GET['folder'];
	$target = GSDATAUPLOADPATH . $path . $folder;
	if (path_is_safe($target,GSDATAUPLOADPATH) && file_exists($target)) {
		rmdir($target);
		rmdir(GSTHUMBNAILPATH . $path . $folder);
		$status = 'success';                            // ← added
		exec_action('folder-deleted');                  // ← added
		redirect("upload.php?upd=del-success&id=". $folder . "&path=".$path);
	}
}
```

`$file`, `$folder`, `$path` and `$status` are already script globals there, so
no other change is needed.

## Patch 2 — `plugins/simplepress/includes/media.php`

In `wp_simple_async_upload`: initialise `$event_files = [];` next to
`$saved`/`$errors`, append to it inside the loop right after `$saved[] = [...]`:

```php
$event_files[] = [
	'name'     => $final_name,
	'path'     => $sub_dir,
	'original' => isset($file['name']) ? (string) $file['name'] : '',
];
```

then, before the success `sp_json([...])`:

```php
$GLOBALS['sp_media_event'] = ['files' => $event_files];
exec_action('simplepress-media-uploaded');
```

In `wp_simple_media_delete`, after the `foreach ($paths as $rawPath)` loop and
before `sp_json(...)`:

```php
$GLOBALS['sp_media_event'] = array('paths' => $paths, 'errors' => $errors);
exec_action('simplepress-media-deleted');
```

In `wp_simple_media_rename`, before the success `sp_json(...)`:

```php
$GLOBALS['sp_media_event'] = array('from' => $path, 'to' => $newRel, 'type' => 'file');
exec_action('simplepress-media-renamed');
```

In `wp_simple_media_rename_folder`, before its success `sp_json(...)`:

```php
$GLOBALS['sp_media_event'] = array('from' => $path, 'to' => $newRel, 'type' => 'folder');
exec_action('simplepress-media-renamed');
```

## What the plugin does with them

- `al_hook_file_deleted()` / `al_hook_folder_deleted()` — one `file_delete` row.
- `al_hook_sp_media($action)` — one row per file for upload/delete, one row for
  a rename.
- Any of these sets `$GLOBALS['al_official_logged']`, which silences the request
  observer for that request, so a single operation can never produce two rows.
