<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Files.
//
// An upload is the one thing an outside system can leave on this server, so
// this endpoint is deliberately the narrowest one in the API:
//
//   - it writes into one folder, the one the operator chose, and the request
//     cannot name another;
//   - it accepts images, PDFs, office files without macros and plain text, and
//     it looks inside the file rather than trusting the name it was given;
//   - it lists only what the site already serves to anyone, so a private folder
//     is not a directory an application can read;
//   - deleting moves the file to the recycle bin. The file stays on disk and
//     its address keeps working, because a page or a product refers to a file
//     by name and an application removing the wrong one should not take part
//     of the site down with it.
//
// A file's description can be written afterwards; its name and its folder
// cannot, for the same reasons.
//
// The name rules, the collision suffix and the blocked extension list are the
// panel's own (includes/fn/files.php), reused rather than restated.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(dirname(__FILE__)) . '/outbound/http.php');
require_once(dirname(dirname(__FILE__)) . '/outbound/webhooks.php');
require_once(dirname(dirname(__FILE__)) . '/list_order.php');

// What may be uploaded. SVG is not here on purpose: it is markup, it can carry
// script, and the site serves it inline. Nor are the office types that carry
// macros (docm, xlsm, pptm) and the old binary ones (doc, xls, ppt), whose
// macros cannot be told from the outside.
function api_files_allowed_types() {

	return array('jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'docx', 'xlsx', 'pptx', 'txt', 'csv');

}

// What a picture for a form's posts may be (POST /files with form_id): the
// image types, as an <img> in a rich text answer shows them.
function api_files_picture_types() {

	return array('jpg', 'jpeg', 'png', 'gif', 'webp');

}

// What a file for a form's upload field may be (POST /files with form_id and
// field): a collection's image field takes the picture types, as the screen's
// image check does (pg_coll_check_field()); any other upload field pictures
// and PDFs. Its own list, not api_files_allowed_types(): a type added for
// pages does not open the upload fields of forms to it. Pure.
function api_files_form_field_types($is_image) {

	return $is_image ? api_files_picture_types() : array_merge(api_files_picture_types(), array('pdf'));

}

// The image dimension columns arrive with an upgrade, so they are named only
// when they are there.
function api_files_dimensions_ready() {

	return pg_schema_has('files', 'image_width');

}

// The folder an application's uploads are filed in. With none chosen, or one
// that was deleted or lies in the Recycle Bin, the shared helper falls back as
// it does for the chat and product upload settings.
function api_files_upload_folder() {

	return (int)pg_default_upload_folder('api_upload_folder_id');

}

function api_file_select() {

	$dimensions = api_files_dimensions_ready()
		? "files.image_width, files.image_height,"
		: "NULL AS image_width, NULL AS image_height,";

	return "SELECT files.id, files.name, files.folder, files.type, files.size,
			files.description, files.design, files.user, files.timestamp,
			" . $dimensions . "
			folder.folder_access_control_type
		FROM files
		LEFT JOIN folder ON folder.folder_id = files.folder";

}

//
// $shrunk is known only while a file is uploaded: whether the picture was made
// smaller on the way in. It is kept nowhere, so every other answer says null.
function api_file_present($row, $shrunk = null) {

	// A list reads the kinds of its page at once (api_files_present_rows()).
	if (!array_key_exists('artifact_kind', $row)) {

		$row = api_files_with_artifacts(array($row))[0];

	}

	return array(
		'id'          => (int)$row['id'],
		'name'        => $row['name'],
		// Files are served from the site root by name; there is no directory in
		// the address because there is none on disk either.
		'url'         => URL_SCHEME . HOSTNAME_SETTING . PATH . encode_url_path($row['name']),
		'folder_id'   => (int)$row['folder'],
		'type'        => $row['type'],
		'size'        => (int)$row['size'],
		'description' => $row['description'],
		'width'       => ($row['image_width'] === null) ? null : (int)$row['image_width'],
		'height'      => ($row['image_height'] === null) ? null : (int)$row['image_height'],
		'shrunk'      => ($shrunk === null) ? null : (bool)$shrunk,
		// A design file belongs to the theme rather than to the content, and
		// only a designer or an administrator may remove one.
		'design'      => ((int)$row['design'] === 1),
		'uploaded_at'      => api_time($row['timestamp']),
		'uploaded_at_unix' => (int)$row['timestamp'],
		// Made in the Artifact Canvas: its kind, and the panel's address that
		// opens it there, where the panel asks the reader's own rights.
		'artifact'      => ($row['artifact_kind'] !== null),
		'artifact_kind' => $row['artifact_kind'],
		'canvas_url'    => ($row['artifact_kind'] === null) ? null
			: URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/view_folders.php?file=' . (int)$row['id'] . '&canvas=1'
	);

}

// The rows with artifact_kind on each: the kind, or null for a file that is
// no artifact. One query for all of them.
function api_files_with_artifacts($rows) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/explorer_artifacts.php');

	$kinds = pg_artifact_kinds_of(array_column($rows, 'id'));

	foreach ($rows as $index => $row) {

		$rows[$index]['artifact_kind'] = isset($kinds[(int)$row['id']]) ? $kinds[(int)$row['id']] : null;

	}

	return $rows;

}

// One page of the list, as it is answered.
function api_files_present_rows($rows) {

	$out = array();

	foreach (api_files_with_artifacts($rows) as $row) {

		$out[] = api_file_present($row);

	}

	return $out;

}

// The conditions of the artifact and artifact_kind filters, as the File
// Manager's Artifacts view reads them (includes/fn/explorer_artifacts.php).
function api_files_artifact_where($params) {

	$where = array();

	if (!isset($params['artifact']) && !isset($params['artifact_kind'])) {

		return $where;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/explorer_artifacts.php');

	if (isset($params['artifact'])) {

		$artifacts = pg_artifacts_where_sql('files.id');

		$where[] = $params['artifact'] ? $artifacts : 'NOT (' . $artifacts . ')';

	}

	if (isset($params['artifact_kind'])) {

		$where[] = pg_artifacts_where_sql('files.id', $params['artifact_kind']);

	}

	return $where;

}

// Only what the site hands to any visitor.
//
// A folder can be guest, private, registration or membership, and the panel
// decides those per user through the access control list. An application is not
// a user and has no list of its own, so the honest line is the public one: it
// reads what the site is already publishing.
//
// A file uploaded with a submitted form or a comment (attachment = 1) is filed
// in the field's upload folder, which may be a public one, yet get_file.php
// serves it only to people who may see its record; the editor's file and image
// lists leave it out for the same reason, so the API does too.
//
// The folder's access is the resolved one (pg_files_public_sql()): a folder
// that inherits public access counts, a public folder in the Recycle Bin does
// not.
function api_files_public_clause() {

	return pg_files_public_sql();

}

function api_files_list($params) {

	$where = array(api_files_public_clause());

	if (isset($params['updated_since'])) {

		$where[] = "files.timestamp >= '" . (int)$params['updated_since'] . "'";

	}

	if (isset($params['folder_id'])) {

		$where[] = "files.folder = '" . (int)$params['folder_id'] . "'";

	}

	if (isset($params['type']) && $params['type'] !== '') {

		$where[] = "files.type = '" . escape(ltrim(strtolower($params['type']), '.')) . "'";

	}

	if (isset($params['q']) && $params['q'] !== '') {

		$term = escape(escape_like($params['q']));

		$where[] = "(files.name LIKE '%" . $term . "%' OR files.description LIKE '%" . $term . "%')";

	}

	$where = array_merge($where, api_files_artifact_where($params));

	$cursor_clause = '';

	// sort=newest walks the upload time and id the other way (list_order.php).
	$descending = api_list_descending($params);

	$cursor = api_list_cursor($params, $descending);

	if ($cursor !== null) {

		$cursor_clause = api_list_keyset_sql('files.timestamp', 'files.id', $cursor, $descending);

	}

	$paged_where = $where;

	if ($cursor_clause !== '') {

		$paged_where[] = $cursor_clause;

	}

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	$rows = api_rows(api_file_select() . " WHERE " . implode(' AND ', $paged_where) . "
		ORDER BY " . api_list_order_sql('files.timestamp', 'files.id', $descending) . "
		LIMIT " . ($limit + 1));

	$has_more = (count($rows) > $limit);

	if ($has_more) {

		array_pop($rows);

	}

	$next_cursor = null;

	if ($has_more && !empty($rows)) {

		$last = $rows[count($rows) - 1];

		$next_cursor = api_list_cursor_encode((int)$last['timestamp'], (int)$last['id'], $descending);

	}

	$total = null;

	if (!empty($params['include_count'])) {

		$total = (int)api_value("SELECT COUNT(*) FROM files
			LEFT JOIN folder ON folder.folder_id = files.folder
			WHERE " . implode(' AND ', $where));

	}

	api_ok_list(api_files_present_rows($rows), $limit, $next_cursor, $total);

}

function api_files_get($params) {

	$row = api_row(api_file_select() . " WHERE files.id = '" . (int)$params['id'] . "'
		AND " . api_files_public_clause() . "
		LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('File'));

	}

	api_ok(api_file_present($row));

}

// The largest upload this endpoint accepts, in bytes.
//
// PHP's own ceilings decide it: a body larger than post_max_size never reaches
// this code at all, and base64 costs a third on top of the bytes it carries.
function api_files_size_limit() {

	$limits = function_exists('pg_upload_limits') ? pg_upload_limits() : array();

	$candidates = array();

	foreach (array('file_max', 'json_max') as $key) {

		if (!empty($limits[$key])) {

			$candidates[] = (int)$limits[$key];

		}

	}

	// A ceiling of its own as well, because these two can be enormous on a host
	// that raised them for something else, and an API that accepts a 500 MB
	// body has a memory problem rather than a feature.
	$candidates[] = 33554432;

	return min($candidates);

}

// Whether the bytes are what the extension says they are.
//
// The panel's checks are about the name: the blocked list, the neutralised
// double extension, the collision suffix. None of them look inside the file,
// which is fine for an operator uploading from their own desktop and not fine
// for an address on the internet.
//
// $why is the sentence of a refusal that says more than a mismatch, else ''.
function api_files_content_matches($extension, $path, &$why = '') {

	$why = '';

	$images = array(
		'jpg'  => array(IMAGETYPE_JPEG),
		'jpeg' => array(IMAGETYPE_JPEG),
		'png'  => array(IMAGETYPE_PNG),
		'gif'  => array(IMAGETYPE_GIF)
	);

	if (defined('IMAGETYPE_WEBP')) {

		$images['webp'] = array(IMAGETYPE_WEBP);

	}

	if (isset($images[$extension])) {

		$info = @getimagesize($path);

		if (!is_array($info) || !isset($info[2]) || !in_array($info[2], $images[$extension], true)) {

			return false;

		}

		// The size is read from the first bytes, so a picture that lost its
		// rest on the way passes as whole.
		if (pg_image_bytes_cut((string)@file_get_contents($path))) {

			$why = pg_image_cut_refusal();

			return false;

		}

		return true;

	}

	if ($extension === 'webp') {

		// A build without IMAGETYPE_WEBP cannot be asked what this is, so the
		// container is read directly: RIFF....WEBP.
		$handle = @fopen($path, 'rb');

		if (!$handle) {

			return false;

		}

		$head = (string)fread($handle, 12);

		fclose($handle);

		return (substr($head, 0, 4) === 'RIFF') && (substr($head, 8, 4) === 'WEBP');

	}

	if ($extension === 'pdf') {

		$handle = @fopen($path, 'rb');

		if (!$handle) {

			return false;

		}

		$head = (string)fread($handle, 5);

		fclose($handle);

		return ($head === '%PDF-');

	}

	if (in_array($extension, array('docx', 'xlsx', 'pptx'), true)) {

		return (api_files_office_type($path, $why) === $extension);

	}

	if (in_array($extension, array('txt', 'csv'), true)) {

		return api_files_is_text($path);

	}

	return false;

}

// Which office file the bytes are: docx, xlsx or pptx, or '' for anything
// else, for a package with a macro in it and for one that cannot be read.
//
// An office file is a ZIP: _rels/.rels names its main part and
// [Content_Types].xml says what each part is. Only these two are unpacked,
// each only when it declares no more than 1 MB, so what the other parts would
// unpack to does not matter here. A file with a password is no ZIP and is
// refused, as its parts cannot be seen.
function api_files_office_type($path, &$why = '') {

	$why = '';

	$head = (string)@file_get_contents($path, false, null, 0, 4);

	if ($head !== "PK\x03\x04") {

		return '';

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/office.php');

	if (!pg_office_ready()) {

		$why = lang('This server cannot check office files (the PHP zip or xml extension is missing), so it does not take them.');

		return '';

	}

	$zip = new ZipArchive();

	if ($zip->open($path) !== true) {

		return '';

	}

	$names = array();

	for ($index = 0; $index < $zip->numFiles; $index++) {

		$names[] = (string)$zip->getNameIndex($index);

	}

	$parts = array();

	foreach (array('[Content_Types].xml', '_rels/.rels') as $name) {

		$stat = $zip->statName($name);

		$parts[] = (($stat !== false) && ($stat['size'] <= 1048576)) ? pg_office_xml($zip, $name) : null;

	}

	$zip->close();

	if (($parts[0] === null) || ($parts[1] === null)) {

		return '';

	}

	$types = array('default' => array(), 'override' => array());

	foreach ($parts[0]->getElementsByTagNameNS('*', '*') as $node) {

		$type = strtolower(trim($node->getAttribute('ContentType')));

		if ($node->localName === 'Default') {

			$types['default'][strtolower($node->getAttribute('Extension'))] = $type;

		} elseif ($node->localName === 'Override') {

			$types['override'][strtolower(ltrim($node->getAttribute('PartName'), '/'))] = $type;

		}

	}

	if (api_files_office_has_macro($names, array_merge(array_values($types['default']), array_values($types['override'])))) {

		$why = lang('Office files with macros are not accepted.');

		return '';

	}

	$main = '';

	foreach ($parts[1]->getElementsByTagNameNS('*', 'Relationship') as $node) {

		if (substr($node->getAttribute('Type'), -15) === '/officeDocument') {

			$main = strtolower(ltrim(preg_replace('#^\./#', '', $node->getAttribute('Target')), '/'));

			break;

		}

	}

	if (($main === '') || !in_array($main, array_map('strtolower', $names), true)) {

		return '';

	}

	$extension = strtolower((string)pathinfo($main, PATHINFO_EXTENSION));

	$type = isset($types['override'][$main])
		? $types['override'][$main]
		: (isset($types['default'][$extension]) ? $types['default'][$extension] : '');

	$kinds = array(
		'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml'   => 'docx',
		'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml'         => 'xlsx',
		'application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml' => 'pptx'
	);

	return isset($kinds[$type]) ? $kinds[$type] : '';

}

// Whether a package's part names or content types (lower case) tell of a
// macro: a VBA project, a macro-enabled main part or an Excel 4 macro sheet.
// Pure.
function api_files_office_has_macro($names, $types) {

	foreach ($types as $type) {

		if (preg_match('/macroenabled|vbaproject|vbadata|macrosheet/', $type)) {

			return true;

		}

	}

	foreach ($names as $name) {

		if (preg_match('#(^|[/\\\\])(vbaproject[^/\\\\]*\.bin|vbadata\.xml|macrosheets[/\\\\].+)$#i', $name)) {

			return true;

		}

	}

	return false;

}

// Whether a file reads as text: no control byte but tab, line feed, form feed
// and carriage return. UTF-8 and the older sets a spreadsheet saves a .csv in
// (Windows-125x, ISO-8859, Shift JIS, GBK) have none; an archive, a picture or
// a program does, and so does UTF-16, which is refused with them. A PDF can be
// written without one, so its mark is asked too.
//
// What the text says is not judged: markup under .txt or .csv is sent as plain
// text or as a download, never as a page.
function api_files_is_text($path) {

	$handle = @fopen($path, 'rb');

	if (!$handle) {

		return false;

	}

	$controls = implode('', array_map('chr', array_merge(range(0, 8), array(11), range(14, 31), array(127))));

	$text = true;

	$first = true;

	while ($text && !feof($handle)) {

		$piece = (string)fread($handle, 1048576);

		$text = (strcspn($piece, $controls) === strlen($piece))
			&& !($first && (strncmp($piece, '%PDF-', 5) === 0));

		$first = false;

	}

	fclose($handle);

	return $text;

}

// The extension the bytes ask for, when a name came without one. Whatever is
// appended here is later held to api_files_content_matches() like a typed
// extension. Returns '' when the type is unknown, not accepted, or finfo is
// missing. finfo takes an office file for a plain archive in some versions, so
// a ZIP is asked what it is; text is .txt, or .csv where finfo knows a table.
function api_files_extension_from_bytes($bytes) {

	if (!function_exists('finfo_open')) {

		return '';

	}

	$map = array(
		'image/jpeg'      => 'jpg',
		'image/png'       => 'png',
		'image/gif'       => 'gif',
		'image/webp'      => 'webp',
		'application/pdf' => 'pdf',
		'text/plain'      => 'txt',
		'text/csv'        => 'csv',
		'application/csv' => 'csv'
	);

	if (strncmp($bytes, "PK\x03\x04", 4) === 0) {

		$package = tempnam(sys_get_temp_dir(), 'pgapi');

		$type = (($package !== false) && (@file_put_contents($package, $bytes) !== false))
			? api_files_office_type($package)
			: '';

		if ($package !== false) {
			@unlink($package);
		}

		return $type;

	}

	$finfo = @finfo_open(FILEINFO_MIME_TYPE);

	if (!$finfo) {

		return '';

	}

	$mime = @finfo_buffer($finfo, $bytes);

	unset($finfo);

	$mime = strtolower(trim((string)$mime));

	return isset($map[$mime]) ? $map[$mime] : '';

}

function api_files_create($params) {

	require_once(dirname(__FILE__) . '/forms.php');

	$app = api_current_app();

	$has_content = (isset($params['content_base64']) && $params['content_base64'] !== '');

	$has_url = (isset($params['source_url']) && $params['source_url'] !== '');

	if ($has_content === $has_url) {

		api_fail_validation(lang('Send either content_base64 or source_url, not both and not neither.'));

	}

	// A picture for a form's posts: filed where the form's pictures go
	// (api_form_picture_folder()), for a form the caller may read.
	$form_id = isset($params['form_id']) ? (int)$params['form_id'] : 0;

	if ($form_id > 0) {

		api_require_scope('forms:read');

		$reach = api_form_owner_filter($app['owner'], 'form_fields.page_id');

		if (api_row("SELECT form_fields.page_id FROM form_fields
			WHERE form_fields.page_id = '" . $form_id . "'" . (($reach !== '') ? " AND " . $reach : '') . "
			LIMIT 1") === null) {

			api_fail_not_found(lang('Form'));

		}

	}

	// A file for one upload field of the form: filed in that field's upload
	// folder as an attachment, as the screen files its uploads, and held to
	// the field's types; it is then sent as {name, file_id} in a submission.
	$upload_field = null;

	$field_name = isset($params['field']) ? trim((string)$params['field']) : '';

	if ($field_name !== '') {

		if ($form_id <= 0) {

			api_fail_validation(lang('field needs form_id, the form the field is on.'), 'field');

		}

		$upload_field = api_row("SELECT id, name, upload_folder_id FROM form_fields
			WHERE page_id = '" . $form_id . "' AND name = '" . escape($field_name) . "' AND type = 'file upload'
			ORDER BY sort_order ASC, id ASC LIMIT 1");

		if ($upload_field === null) {

			api_fail_validation(lang(array('string' => 'This form has no file upload field called {var:1}.', 'vars' => mb_substr($field_name, 0, 60))), 'field');

		}

		// What is filed in the Recycle Bin is deleted for good with it.
		if (pg_folder_binned((int)$upload_field['upload_folder_id'])) {

			api_fail_validation(lang('A folder in the Recycle Bin cannot be used here.'), 'field');

		}

	}

	$limit = api_files_size_limit();

	$bytes = '';

	if ($has_content) {

		$bytes = base64_decode((string)$params['content_base64'], true);

		if ($bytes === false) {

			api_fail_validation(lang('content_base64 is not valid base64.'), 'content_base64');

		}

	} else {

		// Fetched through the outbound client, which resolves the name once,
		// pins the address it checked and refuses anything on this network.
		$outcome = api_http_request('GET', (string)$params['source_url'], array(
			'timeout'  => 20,
			'max_body' => $limit + 1,
			'agent'    => 'file-upload'
		));

		if (!$outcome['ok']) {

			api_fail_validation(lang(array(
				'string' => 'The address could not be read: {var:1}',
				'vars'   => ($outcome['error'] !== '') ? $outcome['error'] : ('HTTP ' . $outcome['status'])
			)), 'source_url');

		}

		$bytes = $outcome['body'];

	}

	if (strlen($bytes) === 0) {

		api_fail_validation(lang('The file is empty.'));

	}

	if (strlen($bytes) > $limit) {

		api_fail(413, 'file_too_large', lang(array(
			'string' => 'The file is larger than the {var:1} bytes this site accepts.',
			'vars'   => $limit
		)));

	}

	// The name decides the extension, and the extension decides what the file
	// is allowed to be. A name that was not sent is taken from the address, and
	// a name sent without an extension is completed from the address first and
	// from the bytes themselves second, so a caller may say "piksums" and get
	// piksums.png. The completed extension is still checked against the content
	// below, like any extension the caller typed.
	$name = isset($params['name']) ? trim((string)$params['name']) : '';

	$url_basename = '';

	if ($has_url) {

		$path_part = (string)@parse_url((string)$params['source_url'], PHP_URL_PATH);

		$url_basename = trim(pg_basename($path_part));

	}

	if (($name === '') && $has_url) {

		$name = $url_basename;

	}

	if ($name === '') {

		api_fail_validation(lang('name is required.'), 'name');

	}

	$extension = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));

	if ($extension === '') {

		$guessed = '';

		if ($url_basename !== '') {

			$guessed = strtolower((string)pathinfo($url_basename, PATHINFO_EXTENSION));

		}

		if ($guessed === '') {

			$guessed = api_files_extension_from_bytes($bytes);

		}

		// Only a type this endpoint accepts is appended; anything else falls
		// through to the same refusal a wrong extension gets.
		if (($guessed !== '') && in_array($guessed, api_files_allowed_types(), true)) {

			$name .= '.' . $guessed;

			$extension = $guessed;

		}

	}

	if (!in_array($extension, api_files_allowed_types(), true)) {

		api_fail_validation(lang(array(
			'string' => 'Only these file types are accepted: {var:1}',
			'vars'   => implode(', ', api_files_allowed_types())
		)), 'name');

	}

	if ($upload_field !== null) {

		$kinds = function_exists('pg_coll_field_kinds') ? pg_coll_field_kinds($form_id) : array();

		$is_image = isset($kinds[(int)$upload_field['id']]) && ($kinds[(int)$upload_field['id']]['kind'] === 'image');

		$field_types = api_files_form_field_types($is_image);

		if (!in_array($extension, $field_types, true)) {

			api_fail_validation(lang(array(
				'string' => 'The field {var:1} takes only these file types: {var:2}',
				'vars'   => array((string)$upload_field['name'], implode(', ', $field_types))
			)), 'name');

		}

	} elseif (($form_id > 0) && !in_array($extension, api_files_picture_types(), true)) {

		api_fail_validation(lang(array(
			'string' => 'A picture for a form takes only these file types: {var:1}',
			'vars'   => implode(', ', api_files_picture_types())
		)), 'name');

	}

	// The panel's own refusal list, which is also what stops a dotfile and a
	// double extension.
	if (function_exists('pg_upload_name_blocked') && pg_upload_name_blocked($name)) {

		api_fail_validation(function_exists('pg_upload_blocked_message')
			? pg_upload_blocked_message()
			: lang('This file name is not accepted.'), 'name');

	}

	$temporary = tempnam(sys_get_temp_dir(), 'pgapi');

	if (($temporary === false) || (@file_put_contents($temporary, $bytes) === false)) {

		if ($temporary !== false) {
			@unlink($temporary);
		}

		api_fail_server(lang('The upload could not be written.'));

	}

	if (!api_files_content_matches($extension, $temporary, $why)) {

		@unlink($temporary);

		api_fail_validation(($why !== '') ? $why : lang('The contents of the file do not match the type its name claims.'), 'name');

	}

	// Above: the bytes arrived, they are within the size this site accepts, and
	// their content matches the type the name claims - which is every refusal
	// this endpoint can produce without putting a file in the site's directory.
	if (api_dry_run_requested()) {

		@unlink($temporary);

	}

	api_dry_run_stop('created', 'file', array(
		'name'  => $name,
		'type'  => $extension,
		'bytes' => strlen($bytes)
	));

	// Found before the file is in the directory: a query that fails here ends
	// the request.
	$attachment = 0;

	if ($upload_field !== null) {

		$folder = (int)$upload_field['upload_folder_id'];

		// Served by get_file.php only to people who may see the record, as
		// every upload a submitted form names (pg_submitted_form_store_upload()).
		$attachment = 1;

	} else {

		$folder = ($form_id > 0) ? api_form_picture_folder($form_id) : 0;

		if ($folder <= 0) {

			$folder = api_files_upload_folder();

		}

	}

	$dimensions = api_files_dimensions_ready();

	// Same name rules as an upload through the panel: the reserved names, the
	// neutralised extension, the ASCII fold, and a [1] suffix when the name is
	// already taken by a file or a page.
	$file_name = function_exists('prepare_file_name') ? prepare_file_name($name) : $name;

	// A file on the disk with no record holds its name too.
	$file_name = function_exists('pg_file_name_free') ? pg_file_name_free($file_name) : $file_name;

	$destination = FILE_DIRECTORY_PATH . '/' . $file_name;

	if (($file_name === '') || !pg_photo_copy_new($temporary, $destination)) {

		@unlink($temporary);

		api_fail_server(lang('The upload could not be written.'));

	}

	@unlink($temporary);

	$width = null;

	$height = null;

	$optimized = 0;

	// Whether the stored picture is smaller than the one sent, by either rule.
	$shrunk = false;

	// The product profile is the one the shop screens use: scaled to the
	// operator's dimension and re-encoded at their quality.
	if (isset($params['image_profile']) && ($params['image_profile'] === 'product')
		&& function_exists('pg_process_image_file') && function_exists('pg_image_settings')) {

		$settings = pg_image_settings();

		if (!empty($settings['product_optimize'])) {

			$report = pg_process_image_file($destination, array(
				'max_dimension' => $settings['product_max_dimension'],
				'min_dimension' => $settings['product_min_dimension'],
				'quality'       => $settings['resize_quality']
			));

			if (isset($report['status']) && ($report['status'] === 'success')) {

				$width  = isset($report['width']) ? (int)$report['width'] : null;

				$height = isset($report['height']) ? (int)$report['height'] : null;

				$optimized = 1;

				$shrunk = !empty($report['resized']);

			}

		}

	}

	// Anything else is shrunk only when its longest edge is above the site's
	// upload cap, in its own format, the same as an upload through the panel.
	elseif (function_exists('pg_image_upload_cap_apply') && function_exists('pg_image_settings')) {

		$settings = pg_image_settings();

		$report = pg_image_upload_cap_apply($destination, $settings['upload_max_dimension'], $settings['resize_quality']);

		if ($report && ($report['status'] === 'success') && $report['resized']) {

			$width  = (int)$report['width'];

			$height = (int)$report['height'];

			$shrunk = true;

		}

	}

	// A PDF or a document has none, which is why this is allowed to find nothing. As
	// shown, EXIF orientation applied (pg_image_display_size()).
	if ($width === null) {

		list($shown_width, $shown_height) = pg_image_display_size($destination);

		if ($shown_width > 0) {

			$width  = $shown_width;

			$height = $shown_height;

		}

	}

	@clearstatcache(true, $destination);

	// The database may have closed the connection while the picture was worked
	// on. When it stays away, the record below is refused and the file goes.
	pg_db_guard_wait_back(20);

	$values = array(
		'folder'      => $folder,
		'description' => isset($params['description']) ? (string)$params['description'] : '',
		'size'        => (int)filesize($destination),
		'user'        => (int)$app['owner']['id'],
		'attachment'  => $attachment
	);

	if ($dimensions && ($width !== null)) {

		$values += array(
			'optimized'            => (string)$optimized,
			'image_width'          => $width,
			'image_height'         => (int)$height,
			'optimization_percent' => 0
		);

	}

	$id = pg_file_record_new($destination, $file_name, $extension, $values);

	if (!$id) {

		if (function_exists('api_fault_query_record')) {

			api_fault_query_record(mysqli_error(db::$con));

		}

		api_fail_server(pg_file_not_recorded_message($file_name));

	}

	pg_audit_record('create', 'files', (int)$id);

	log_activity(lang(array(
		'string' => 'File ({var:1}) was uploaded through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($file_name, $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	pg_announce('file.created', array('id' => $id, 'name' => $file_name), array('listeners' => false));

	$row = api_row(api_file_select() . " WHERE files.id = '" . $id . "' LIMIT 1");

	api_ok(api_file_present($row, $shrunk), 201);

}

// Changing what a file is described as.
//
// The description is the text the site uses for an image's alternative text
// and the file manager shows beside its name, and it is what an SEO tool or a
// DAM that keeps the descriptions elsewhere wants to write back. Only that:
// the name is the file's address, which pages refer to, and the folder is the
// operator's filing, which the upload already keeps out of an application's
// hands.
function api_files_update($params) {

	$app = api_current_app();

	$id = (int)$params['id'];

	// The same files the read endpoints show: an application cannot change a
	// file it is not allowed to see.
	$file = api_row(api_file_select() . " WHERE files.id = '" . $id . "'
		AND " . api_files_public_clause() . "
		LIMIT 1");

	if ($file === null) {

		api_fail_not_found(lang('File'));

	}

	if (!pg_folder_edit_access($file['folder'], $app['owner']['id'], $app['owner']['role'])) {

		api_fail(403, 'forbidden', lang('The account that owns this application cannot edit this folder.'));

	}

	if (!array_key_exists('description', $params)) {

		api_fail_validation(lang('No writable field was sent.'));

	}

	api_dry_run_stop('updated', 'file', array('id' => $id, 'name' => $file['name']));

	$audit_before = pg_audit_fetch('files', $id);

	api_exec("UPDATE files SET
			description = '" . escape($params['description']) . "',
			user = '" . (int)$app['owner']['id'] . "',
			timestamp = UNIX_TIMESTAMP()
		WHERE id = '" . $id . "'
		LIMIT 1");

	pg_audit_record('update', 'files', $id, $audit_before);

	pg_tr_owner_auto_saved('gallery_photo', $id, (int)$app['owner']['id']);

	log_activity(lang(array(
		'string' => 'File ({var:1}) was changed through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($file['name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_ok(api_file_present(api_row(api_file_select() . " WHERE files.id = '" . $id . "' LIMIT 1")));

}

function api_files_delete($params) {

	$app = api_current_app();

	$id = (int)$params['id'];

	$file = api_row("SELECT id, name, folder, attachment, design, activated_desktop_theme, activated_mobile_theme FROM files WHERE id = '" . $id . "' LIMIT 1");

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_open.php');

	// A file the application's owner may not open is answered as one that is
	// not there.
	if (($file === null) || !pg_file_open($file, array('id' => (int)$app['owner']['id']))['open']) {

		api_fail_not_found(lang('File'));

	}

	// A document the ERP keeps (an issued invoice's PDF, an expense's receipt)
	// is a file with no folder, which the folder right below lets staff edit.
	// It is read-only wherever a file is named by id.
	if (pg_files_include_erp_document(array($id))) {

		api_fail(403, 'forbidden', lang('ERP documents are read-only in the file manager.'));

	}

	// A design file is part of the theme. The file manager only lets a designer
	// or an administrator remove one, and an application never does more than
	// the account that owns it.
	if (((int)$file['design'] === 1) && ((int)$app['owner']['role'] > 1)) {

		api_fail(403, 'forbidden', lang('A design file can only be removed by a designer or an administrator.'));

	}

	if (!pg_folder_edit_access($file['folder'], $app['owner']['id'], $app['owner']['role'])) {

		api_fail(403, 'forbidden', lang('The account that owns this application cannot edit this folder.'));

	}

	$directory = defined('PG_FUNCTIONS_DIR') ? PG_FUNCTIONS_DIR : dirname(dirname(dirname(__FILE__)));

	require_once($directory . '/view_folder_and_files_f.php');

	// There is no outright delete here on purpose: the file stays on disk, its
	// address keeps answering, and an operator can put it back. A page that
	// refers to it by name is not broken by an application's mistake.
	if (!pg_recycle_ready()) {

		api_fail(409, 'recycle_bin_unavailable', lang('This site has no Recycle Bin, so a file cannot be removed through the API.'));

	}

	// The bin folder is made on the first real delete, below the stop: a
	// rehearsal writes nothing, so it reports folder_id null while no bin
	// exists yet.
	$bin_id = (int)pg_recycle_folder_id(false);

	if (pg_recycle_is_inside($file['folder'])) {

		api_fail(409, 'already_recycled', lang('This file is already in the Recycle Bin.'));

	}

	// The theme the site is drawn with: parked in the bin under another name it
	// would leave every page without its stylesheet.
	$live_theme_refusal = pg_recycle_live_theme_refusal($file);

	if ($live_theme_refusal !== '') {

		api_fail(409, 'live_theme', $live_theme_refusal);

	}

	api_dry_run_stop('recycled', 'file', array('id' => $id, 'name' => $file['name'], 'folder_id' => ($bin_id > 0) ? $bin_id : null));

	if ($bin_id <= 0) {

		$bin_id = (int)pg_recycle_folder_id(true, array('id' => (int)$app['owner']['id'], 'username' => (string)$app['owner']['username']));

	}

	if ($bin_id <= 0) {

		api_fail(409, 'recycle_bin_unavailable', lang('This site has no Recycle Bin, so a file cannot be removed through the API.'));

	}

	$original_folder = (int)$file['folder'];

	$audit_before = pg_audit_fetch('files', $id);

	pg_cloudflare_note_files(array($id));

	api_exec("UPDATE files SET folder = '" . $bin_id . "' WHERE id = '" . $id . "' LIMIT 1");

	// The name goes out of circulation with the row, so the same file can be
	// uploaded again without coming back as "photo[1].jpg" while the old one
	// waits in the bin.
	pg_recycle_park_name('file', $id, array('id' => (int)$app['owner']['id']));

	api_exec("DELETE FROM recycle_bin WHERE (item_type = 'file') AND (item_id = '" . $id . "')");

	api_exec("INSERT INTO recycle_bin (item_type, item_id, original_parent_id, deleted_at, deleted_by)
		VALUES ('file', '" . $id . "', '" . $original_folder . "', UNIX_TIMESTAMP(), '" . (int)$app['owner']['id'] . "')");

	pg_audit_record('recycle', 'files', $id, $audit_before);

	log_activity(lang(array(
		'string' => 'File ({var:1}) was moved to the Recycle Bin through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($file['name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_ok(array(
		'id'        => $id,
		'recycled'  => true,
		'folder_id' => $bin_id
	));

}

// What api_file_present() returns, declared for the OpenAPI document.
//
// name and type are DEFAULT NULL columns that every create path writes, so
// neither is nullable (api_openapi_type_spec() says when a field is).
function api_file_schema() {

	return array(
		'id'          => 'integer',
		'name'        => 'string',
		'url'         => 'string',
		'folder_id'   => 'integer',
		'type'        => 'string',
		'size'        => 'integer',
		'description' => 'string',
		'width'       => 'integer?',
		'height'      => 'integer?',
		'shrunk'      => 'boolean?',
		'design'      => 'boolean',
		'uploaded_at'      => 'datetime?',
		'uploaded_at_unix' => 'integer',
		'artifact'      => 'boolean',
		'artifact_kind' => 'string?',
		'canvas_url'    => 'string?'
	);

}
