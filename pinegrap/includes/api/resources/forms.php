<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Forms, and what people filled in.
//
// The tables are named from the inside and read backwards from the outside, so
// it is worth saying once, here, rather than being worked out again at every
// query below:
//
//   form_fields   the form itself - one row per field, hanging off a PAGE.
//                 A form is therefore a page, and the id of a form is a page id.
//   forms         one SUBMISSION. The name is historical.
//   form_data     the values - one row per field per submission, carrying a
//                 copy of the field's name as it was at the time, so a
//                 submission keeps its meaning after the field is renamed or
//                 deleted.
//
// The forms themselves are read-only. A form is a thing an operator draws in
// the page designer, with its own validation, upload folders, quiz answers and
// contact mapping; writing one through this API would mean reproducing that
// screen. What an integration needs is the other half - what came in - and
// that is what this offers, with the one write the submission screen makes
// that a CRM or a help desk also needs: marking a submission complete, and
// filling in its text answers, the office-use fields among them.
//
// Uploaded files are reported as an id and nothing else. The URL would hand a
// file to an application that holds forms:read and not files:read, and the file
// behind a submission is often the most private thing on the site.
//
// An account with the forms right but the user role reaches only the forms on
// pages in folders it may edit, as on the submitted-form screens; a form
// outside them, and every submission made on it, is answered 404.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {

	exit;

}

require_once(dirname(dirname(__FILE__)) . '/list_order.php');
require_once(dirname(__FILE__) . '/form_record_view.php');
require_once(dirname(__FILE__) . '/form_reply.php');
require_once(dirname(dirname(dirname(__FILE__))) . '/fn/order_made_forms.php');
require_once(dirname(dirname(dirname(__FILE__))) . '/fn/order_made_state.php');

// The condition that keeps a query to the forms an owner may open, on the
// column that holds the form's page id; empty from the manager role up, which
// opens every form. Below that the submitted-form screens open a form only
// where check_edit_access() passes for its page's folder: a folder the account
// holds edit rights on, or one below it - the set
// get_folders_that_user_has_access_to() returns.
function api_form_owner_filter($owner, $page_id_column) {

	if ((int)$owner['role'] < 3) {

		return '';

	}

	return api_form_folder_filter(get_folders_that_user_has_access_to($owner['id']), $page_id_column);

}

// The same condition for a given set of folders: the form's page is filed in
// one of them, a draft in the folder it will be published to, and no row
// passes when there is none.
function api_form_folder_filter($folder_ids, $page_id_column) {

	$ids = array();

	foreach ((array)$folder_ids as $folder_id) {

		if ((int)$folder_id > 0) {

			$ids[(int)$folder_id] = (int)$folder_id;

		}

	}

	if (empty($ids)) {

		return '0';

	}

	sort($ids);

	return $page_id_column . " IN (SELECT page.page_id FROM page WHERE " . pg_page_judged_folder_sql($ids) . ")";

}

// A stored value, as something outside the site can use.
//
// A rich text field keeps its links and images with the site's own {path}
// token, which the page expands when it renders. Handed over unexpanded it is
// a broken link in somebody else's system, so it is expanded here the same way
// - to an absolute address, because the reader is not on this site.
function api_form_value_out($data) {

	$data = (string)$data;

	if (strpos($data, '{path}') === false) {

		return $data;

	}

	return str_replace('{path}', URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH, $data);

}

// A form: the page, with how much has been filled in on it.
function api_form_present($row, $fields = null, $facts = null) {

	$form = array(
		'id'      => (int)$row['page_id'],
		'name'    => $row['page_name'],
		'url'     => URL_SCHEME . HOSTNAME_SETTING . PATH . encode_url_path($row['page_name']),
		'title'   => isset($row['page_title']) ? (string)$row['page_title'] : '',
		'field_count'      => (int)$row['field_count'],
		'takes_submissions' => !empty($row['takes_submissions']),
		'submission_count' => isset($row['submission_count']) ? (int)$row['submission_count'] : 0,
		'last_submission_at' => (isset($row['last_submission']) && (int)$row['last_submission'] > 0)
			? api_time($row['last_submission'])
			: null,
		// The form name and the page forms that share it (a form widget
		// standing on several pages), with their submissions together.
		'form_name'             => isset($row['form_name']) ? (string)$row['form_name'] : '',
		'form_page_ids'         => isset($row['form_page_ids']) ? array_map('intval', $row['form_page_ids']) : array((int)$row['page_id']),
		'form_submission_count' => isset($row['form_submission_count'])
			? (int)$row['form_submission_count']
			: (isset($row['submission_count']) ? (int)$row['submission_count'] : 0)
	);

	if ($fields !== null) {

		$form['fields'] = $fields;

	}

	// What a client needs before it writes a record, carried by the
	// single-form endpoint only (api_form_facts()).
	if ($facts !== null) {

		$form['framework']          = $facts['framework'];
		$form['is_collection']      = $facts['is_collection'];
		$form['record_url_pattern'] = $facts['record_url_pattern'];

	}

	return $form;

}

// The facts GET /forms/{id} adds about a form's page:
//
//   framework           the framework of the form page's design
//                       (pg_design_frameworks(): bootstrap5, custom or
//                       legacy, a classic style moved into the editor). A page
//                       without a design of its own takes its folder's, as the
//                       page itself does. Rich text cannot carry classes: the
//                       visitor profile removes them (html_allowed).
//   is_collection       the form is marked as a collection
//                       (custom_form_pages.collection, pg_coll_ready()).
//   record_url_pattern  where a record of the form is read on the site, from
//                       the first public page with a designed record view of
//                       the form (pg_ap_record_page()), else the first public
//                       classic form item view page (its records are named
//                       under the list that opens it); null when no public page
//                       shows them.
function api_form_facts($page_id, $page_folder, $page_style) {

	$page_id = (int)$page_id;

	$style_id = (int)$page_style;

	if (($style_id <= 0) && function_exists('get_style')) {

		$style_id = (int)get_style((int)$page_folder);

	}

	$framework = '';

	if (($style_id > 0) && function_exists('pg_style_framework_ready') && pg_style_framework_ready()) {

		$style = api_row("SELECT style_framework FROM style WHERE style_id = '" . $style_id . "'");

		$framework = ($style !== null) ? (string)$style['style_framework'] : '';

	}

	$is_collection = false;

	if (function_exists('pg_coll_ready') && pg_coll_ready()) {

		$custom = api_row("SELECT collection FROM custom_form_pages WHERE page_id = '" . $page_id . "'");

		$is_collection = ($custom !== null) && ((int)$custom['collection'] === 1);

	}

	$pattern = null;

	$record_page = api_form_record_page($page_id);

	if ($record_page !== null) {

		$pattern = api_form_record_url_pattern(URL_SCHEME . HOSTNAME_SETTING . PATH, $record_page[$record_page['pretty'] ? 'named_page' : 'page_name'], $record_page['pretty']);

	}

	return array(
		'framework'          => function_exists('pg_design_framework_key') ? pg_design_framework_key($framework) : 'bootstrap5',
		'is_collection'      => $is_collection,
		'record_url_pattern' => $pattern
	);

}

// The page a form's records are read on (page_id, page_name) and whether it
// answers for them by their names (pretty): the first public page with a
// designed record view of the form (pg_ap_record_page()), else the first
// public classic form item view page. Null when no public page shows them.
// named_page is the page the names stand under: a designed record page
// answers for them itself, a classic one by the code alone, its names under
// the classic list that opens it (api_form_classic_list_page()). With no such
// list the records have no named address.
// Asked once per form per request.
function api_form_record_page($form_page_id) {

	static $pages = array();

	$form_page_id = (int)$form_page_id;

	if (!array_key_exists($form_page_id, $pages)) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');

		$page = pg_ap_record_page($form_page_id);

		if ($page === null) {

			$page = api_form_classic_record_page($form_page_id);

		}

		$named = ($page === null) ? null : (string)($page['named_page'] ?? $page['page_name']);

		$pages[$form_page_id] = ($page === null) ? null : array(
			'page_id'    => (int)$page['page_id'],
			'page_name'  => (string)$page['page_name'],
			'named_page' => $named,
			'pretty'     => ($named !== '') && pg_sw_record_named_on_page((int)$page['page_id'], $form_page_id)
		);

	}

	return $pages[$form_page_id];

}

// The address a record is read at on the site, null when no public page shows
// the form's records or the record is not complete (only complete records
// are shown). $row: forms row with page_id, complete, reference_code,
// address_name.
function api_form_submission_url($row) {

	if (((int)$row['complete'] !== 1) || ((string)$row['reference_code'] === '')) {

		return null;

	}

	$page = api_form_record_page($row['page_id']);

	if ($page === null) {

		return null;

	}

	$address_name = isset($row['address_name']) ? trim((string)$row['address_name']) : '';

	$named = $page['pretty'] && ($address_name !== '');

	return pg_sw_record_url($page[$named ? 'named_page' : 'page_name'], $row['reference_code'], $address_name, $named, URL_SCHEME . HOSTNAME_SETTING . PATH);

}

// The first of these pages every visitor may open: not a draft, in a public
// folder. $pages: rows with page_id, page_name and page_folder. Null when none.
function api_form_first_public_page($pages) {

	foreach ($pages as $page) {

		$folder = (int)$page['page_folder'];

		if ((function_exists('pg_page_is_draft') && pg_page_is_draft($folder)) || (get_access_control_type($folder) !== 'public')) {

			continue;

		}

		return array('page_id' => (int)$page['page_id'], 'page_name' => (string)$page['page_name']);

	}

	return null;

}

// The name of the first public classic list that opens a form's records on
// this classic record page: /<list>/<record's name> is the address get_page.php
// answers. '' when there is none.
function api_form_classic_list_page($record_page_id, $form_page_id) {

	$binned = function_exists('pg_designer_not_binned_sql') ? pg_designer_not_binned_sql('page.page_folder') : '';

	$page = api_form_first_public_page(api_rows("SELECT page.page_id, page.page_name, page.page_folder
		FROM form_list_view_pages
		INNER JOIN page ON page.page_id = form_list_view_pages.page_id
		INNER JOIN folder ON page.page_folder = folder.folder_id
		WHERE form_list_view_pages.form_item_view_page_id = '" . (int)$record_page_id . "'
			AND form_list_view_pages.custom_form_page_id = '" . (int)$form_page_id . "'
			AND form_list_view_pages.collection = 'a'
			AND page.page_type = 'form list view'
			AND folder.folder_archived = '0'" . $binned . "
		ORDER BY page.page_id ASC"));

	return ($page === null) ? '' : $page['page_name'];

}

// The first classic form item view page that shows a form's records to
// everyone: in a public folder (not archived, not the drafts, not in the
// bin) and not limited to the record's own submitter. The same rule
// pg_ap_record_page() applies to a designed record view. named_page: the list
// its records' names stand under, '' for none. Null when no page fits.
function api_form_classic_record_page($form_page_id) {

	$binned = function_exists('pg_designer_not_binned_sql') ? pg_designer_not_binned_sql('page.page_folder') : '';

	$page = api_form_first_public_page(api_rows("SELECT DISTINCT page.page_id, page.page_name, page.page_folder
		FROM form_item_view_pages
		INNER JOIN page ON page.page_id = form_item_view_pages.page_id
		INNER JOIN folder ON page.page_folder = folder.folder_id
		WHERE form_item_view_pages.custom_form_page_id = '" . (int)$form_page_id . "'
			AND form_item_view_pages.submitter_security = '0'
			AND page.page_type = 'form item view'
			AND folder.folder_archived = '0'" . $binned . "
		ORDER BY page.page_id ASC"));

	return ($page === null) ? null : $page + array('named_page' => api_form_classic_list_page($page['page_id'], $form_page_id));

}

// The folder a picture for a form's posts is filed in (POST /files with
// form_id): the upload folder of the form's own file upload field, the one
// that feeds the record's media (rss_field media) first, then in form order,
// and only a folder every visitor may open - a picture inside a published
// post must load for its readers. 0 when the form has none; the caller then
// uses the applications' folder. Pure: $fields are form_fields rows
// (upload_folder_id, rss_field) in form order, $public says whether a folder
// id is public.
function api_form_picture_folder_pick($fields, $public) {

	$ordered = array();

	foreach ((array)$fields as $field) {

		if ((string)$field['rss_field'] === 'media') {

			$ordered[] = $field;

		}

	}

	foreach ((array)$fields as $field) {

		if ((string)$field['rss_field'] !== 'media') {

			$ordered[] = $field;

		}

	}

	foreach ($ordered as $field) {

		$folder_id = (int)$field['upload_folder_id'];

		if (($folder_id > 0) && call_user_func($public, $folder_id)) {

			return $folder_id;

		}

	}

	return 0;

}

// api_form_picture_folder_pick() on a form's file upload fields, with folders
// that still exist, outside the bin.
function api_form_picture_folder($form_page_id) {

	$binned = function_exists('pg_designer_not_binned_sql') ? pg_designer_not_binned_sql('folder.folder_id') : '';

	$fields = api_rows("SELECT form_fields.upload_folder_id, form_fields.rss_field
		FROM form_fields
		INNER JOIN folder ON folder.folder_id = form_fields.upload_folder_id
		WHERE form_fields.page_id = '" . (int)$form_page_id . "'
			AND form_fields.type = 'file upload'
			AND folder.folder_archived = '0'" . $binned . "
		ORDER BY form_fields.sort_order ASC, form_fields.id ASC");

	return api_form_picture_folder_pick($fields, function ($folder_id) {

		return get_access_control_type($folder_id) === 'public';

	});

}

// A record's address on the page that shows it, with the record's part as a
// placeholder: {address_name} when the form names its records in their
// addresses, {reference_code} otherwise. The same shape pg_sw_record_url()
// builds; a record with no address name is read at ?r={reference_code} even
// on a form with pretty addresses. Pure.
function api_form_record_url_pattern($base, $page_name, $pretty) {

	$url = $base . encode_url_path((string)$page_name);

	return $pretty ? $url . '/{address_name}' : $url . '?r={reference_code}';

}

// One field of a form's definition.
function api_form_field_present($row, $options = array()) {

	$field = array(
		'id'            => (int)$row['id'],
		'name'          => $row['name'],
		'label'         => $row['label'],
		'type'          => $row['type'],
		'required'      => ((int)$row['required'] === 1),
		'sort_order'    => (int)$row['sort_order'],
		// Whether the field takes several answers: a check box group, or a
		// pick list that lets more than one choice be picked.
		'multiple'      => api_form_field_takes_many($row),
		// A field the visitor never sees: the operator fills it in afterwards on
		// the submission screen. An integration reading its own site's records
		// is entitled to it, but it is told which kind it is looking at.
		'office_use_only' => ((int)$row['office_use_only'] === 1),
		// Where the value lands on the contact record, when the form feeds the
		// address book. Empty when it feeds nothing.
		'contact_field' => (string)$row['contact_field'],
		'default_value' => (string)$row['default_value'],
		'options'       => $options
	);

	// A text area drawn with the rich-text editor: its answer is HTML (stored
	// with the form data type html), reduced on the way in to what
	// pg_sanitize_rich_text() keeps. The other fields carry null.
	$rich = api_form_field_is_rich_text($row);

	$field['rich_text']    = $rich;
	$field['html_allowed'] = $rich ? api_form_html_allowed(defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '') : null;
	$field['max_length']   = $rich ? api_form_html_max_length() : null;

	// A collection field's kind (pg_coll_kinds(): number, image, reference,
	// product, page, slug, rows, duration), null on a plain field; a rows
	// field names the collection its rows are records of, a duration its unit.
	$kind = isset($row['kind']) ? (string)$row['kind'] : '';
	$unit = pg_duration_unit($kind);

	if ($unit !== '') { $kind = 'duration'; }

	$field['kind']          = ($kind !== '') ? $kind : null;
	$field['duration_unit'] = ($unit !== '') ? $unit : null;
	$field['child_form_id'] = (($kind === 'rows') && !empty($row['child_form_id'])) ? (int)$row['child_form_id'] : null;

	// What an answer looks like and where it goes: the text format the
	// write checks, what a reference, product or page answer names, the
	// files an upload field takes, the field's information text, what the
	// collection does with it and whether the API writes it.
	$field['format']      = api_form_field_format($row);
	$field['kind_target'] = api_form_field_kind_target($kind, isset($row['child_form_id']) ? $row['child_form_id'] : 0, isset($row['target_name']) ? $row['target_name'] : null);
	$field['upload']      = api_form_field_upload($row);
	$field['help']        = api_form_field_help($row);
	$field['role']        = (isset($row['role']) && ((string)$row['role'] !== '')) ? (string)$row['role'] : null;
	$field['writable']    = api_form_field_writable($row);

	// "Not before this field": the date field a visitor's answer may not
	// come before, set by api_form_fields_present(). Staff and the API are
	// not held to it.
	$field['not_before']  = isset($row['not_before']) ? $row['not_before'] : null;

	// false for a question taken off the page while its answers were kept: no
	// visitor is asked it any more, earlier submissions still answer it.
	$field['asked']       = empty($row['retired']);

	return $field;

}

// The text format a field's answer is checked against, as
// api_form_answer_format_refusal() checks it, or as a collection's number
// field stores it (pg_coll_number_value(): a plain decimal with a point, no
// thousands separator) or its duration field (pg_duration_read(): the last
// part may be left out at zero). null for a field that takes any text. Pure.
function api_form_field_format($row) {

	switch ((string)$row['type']) {

		case 'email address':  return 'email';
		case 'date':           return 'YYYY-MM-DD';
		case 'time':           return 'HH:MM';
		case 'date and time':  return 'YYYY-MM-DD HH:MM';

	}

	$formats = array('minutes' => 'HH:MM:SS', 'seconds' => 'HH:MM:SS', 'milliseconds' => 'HH:MM:SS.mmm');

	$kind = isset($row['kind']) ? (string)$row['kind'] : '';

	return ($kind === 'number') ? 'decimal' : ($formats[pg_duration_unit($kind)] ?? null);

}

// What an answer to a reference, product or page field names
// (pg_coll_kind_options()): a record's reference code of the form the
// reference points at, a product id, a page id. null for any other kind; a
// rows field names its collection in child_form_id. Pure.
//
// $form_id  form_fields.reference_page_id
// $name     that form's page name, null when it is gone
function api_form_field_kind_target($kind, $form_id, $name) {

	$answers = array('reference' => 'reference_code', 'product' => 'product_id', 'page' => 'page_id');

	if (!isset($answers[(string)$kind])) {

		return null;

	}

	$is_reference = ($kind === 'reference') && ((int)$form_id > 0);

	return array(
		'form_id' => $is_reference ? (int)$form_id : null,
		'name'    => ($is_reference && ($name !== null)) ? (string)$name : null,
		'answer'  => $answers[$kind]
	);

}

// An API call holds a form's files as POST /files does; the panel's reader of a
// form (get_form) runs without that file's rules.
function api_forms_files_load() {

	if (defined('PG_API_ENTRY')) {

		require_once(dirname(__FILE__) . '/files.php');

	}

}

// The files an upload field takes, as POST /files with form_id and field
// holds them: the picture types for a collection's image field, else what
// that route takes (api_files_form_field_types()), up to
// api_files_size_limit() bytes. null for any other field.
function api_form_field_upload($row) {

	api_forms_files_load();

	if (((string)$row['type'] !== 'file upload') || !function_exists('api_files_form_field_types')) {

		return null;

	}

	$image_only = ((isset($row['kind']) ? (string)$row['kind'] : '') === 'image');

	return array(
		'types'      => array_values(api_files_form_field_types($image_only)),
		'max_bytes'  => (int)api_files_size_limit(),
		'image_only' => $image_only
	);

}

// A field's information text with its tags stripped (form_fields.information,
// written for an information field), null when it has none. Pure.
function api_form_field_help($row) {

	$text = isset($row['information']) ? trim(html_entity_decode(strip_tags((string)$row['information']), ENT_QUOTES, 'UTF-8')) : '';

	return ($text !== '') ? preg_replace('/\s+/u', ' ', $text) : null;

}

// Whether the create and the update take an answer to a field: never to an
// information field (pg_submitted_form_fields() leaves it out) or a
// signature, which a person draws. An office use only field is written: the
// forms scope's holders are the people the screen shows it to. Pure.
function api_form_field_writable($row) {

	$writable = !in_array((string)$row['type'], array('information', 'signature'), true);

	return array('create' => $writable, 'update' => $writable);

}

// What a collection does with its fields, field id => role, read from its
// own settings, never from a label: the RSS roles (title; description is the
// summary; category; media is the cover unless the share picture names
// another file field, custom_form_pages.share_image_field_id), the address
// name field (kind slug), and the status: the first choice field the record
// page's view keeps to one fixed value ("is equal to", no dynamic value).
// One role per field and one field per role. Pure.
//
// $fields          rows: id, name, type, rss_field, kind
// $share_image_id  custom_form_pages.share_image_field_id, 0 for none
// $filters         the record view's filters (pg_sw_record_view_filters())
function api_form_field_roles($fields, $share_image_id, $filters) {

	$rss = array('title' => 'title', 'description' => 'summary', 'category' => 'category', 'media' => 'cover');

	$share_image_id = (int)$share_image_id;

	$roles = array();

	$taken = array();

	$give = function ($id, $role) use (&$roles, &$taken) {

		if (!isset($roles[$id]) && !isset($taken[$role])) {

			$roles[$id] = $role;
			$taken[$role] = true;

		}

	};

	foreach ($fields as $field) {

		if (((int)$field['id'] === $share_image_id) && ((string)$field['type'] === 'file upload')) {

			$give((int)$field['id'], 'cover');

		}

	}

	foreach ($fields as $field) {

		$role = isset($field['rss_field']) ? (string)$field['rss_field'] : '';

		if (isset($rss[$role])) {

			$give((int)$field['id'], $rss[$role]);

		}

		if ((isset($field['kind']) ? (string)$field['kind'] : '') === 'slug') {

			$give((int)$field['id'], 'slug');

		}

	}

	foreach ($fields as $field) {

		if (pg_cf_type_has_options((string)$field['type']) && (api_form_live_value($field['name'], $filters) !== null)) {

			$give((int)$field['id'], 'status');

		}

	}

	return $roles;

}

// The one value a record view keeps a field to: the value of an "is equal
// to" filter on the field with no dynamic value, null when none. Pure.
function api_form_live_value($name, $filters) {

	foreach ((array)$filters as $filter) {

		if (!is_array($filter) || !isset($filter['field']) || ((string)$filter['field'] !== (string)$name)) {

			continue;

		}

		$operator = isset($filter['operator']) ? (string)$filter['operator'] : '';
		$value    = isset($filter['value']) ? (string)$filter['value'] : '';
		$dynamic  = isset($filter['dynamic_value']) ? (string)$filter['dynamic_value'] : '';

		if (($operator === 'is equal to') && ($value !== '') && ($dynamic === '')) {

			return $value;

		}

	}

	return null;

}

// Whether a field row is a rich text area: a text area with the editor on.
function api_form_field_is_rich_text($row) {

	return ((string)$row['type'] === 'text area') && !empty($row['wysiwyg']);

}

// The longest HTML answer a rich text field takes, in characters. The column
// (form_data.data) is a longtext; this is the ceiling the API holds a long
// text body to elsewhere (a message, a campaign body).
function api_form_html_max_length() {

	return 200000;

}

// The HTML a rich text answer keeps, from the lists the sanitiser reads
// (pg_rich_text_allow_list()), under the visitor profile the site prints with:
// class is removed, style keeps the listed properties, an image must be on
// one of image_hosts or relative, and a link's rel is set by the site.
// Anything outside is removed (dropped_tags with their content) or unwrapped.
// Pure: $host is the site's host name.
function api_form_html_allowed($host) {

	$rules = pg_rich_text_allow_list();

	$attributes = $rules['attributes'];

	unset($attributes['class']);

	// rel is not listed: the site writes its own on every link.
	$tag_attributes = array_map(function ($tag, $names) {

		unset($names['rel']);

		return array('tag' => (string)$tag, 'attributes' => array_map('strval', array_keys($names)));

	}, array_keys($rules['tag_attributes']), array_values($rules['tag_attributes']));

	return array(
		'tags'             => array_map('strval', array_keys($rules['tags'])),
		'attributes'       => array_map('strval', array_keys($attributes)),
		'tag_attributes'   => $tag_attributes,
		'style_properties' => array_map('strval', array_keys($rules['visitor_style_properties'])),
		'url_schemes'      => array_map('strval', array_keys($rules['url_schemes'])),
		'image_hosts'      => ((string)$host !== '') ? array((string)$host) : array(),
		'dropped_tags'     => array_map('strval', array_keys($rules['dropped_tags']))
	);

}

// One submission, with its values.
function api_form_submission_present($row, $values) {

	$state = pg_form_payment_state($row);

	$preview = api_form_submission_preview(isset($row['record_url']) ? $row['record_url'] : null, !empty($row['record_visible']), $row['id']);

	$made_by = pg_order_made_forms_api_record($row, api_current_scopes());

	return array(
		'id'                => (int)$row['id'],
		'form_id'           => (int)$row['page_id'],
		'reference_code'    => (string)$row['reference_code'],
		// A saved-but-not-sent submission is 0. The form can be set up to let a
		// visitor come back and finish it, so an integration that treats every
		// row as a completed enquiry would answer half-written ones.
		'complete'          => ((int)$row['complete'] === 1),
		'contact_id'        => ((int)$row['contact_id'] > 0) ? (int)$row['contact_id'] : null,
		// Null for a form that is no quiz and for one saved for later, which
		// is scored when it is completed; 0 is a score.
		'quiz_score'        => (((int)$row['quiz_score'] > 0) || (!empty($row['quiz']) && ((int)$row['complete'] === 1))) ? (int)$row['quiz_score'] : null,
		'submitted_at'      => api_time($row['submitted_timestamp']),
		'submitted_at_unix' => (int)$row['submitted_timestamp'],
		// Last changed, by the visitor finishing it or by staff editing it in
		// the panel - what updated_since filters on.
		'updated_at'        => api_time(isset($row['last_modified_timestamp']) ? $row['last_modified_timestamp'] : 0),
		// The fee of a designed form (includes/fn/form_payments.php): null
		// for a record without one; the number once the order is completed.
		'order_number'      => api_form_submission_order_number($row),
		// False again once the whole amount went back or the order was
		// cancelled; fee_ended tells that from a fee still waited for.
		'paid'              => ($state === 'none') ? null : ($state === 'paid'),
		'fee_ended'         => in_array($state, array('refunded', 'cancelled'), true) ? $state : null,
		// The order whose line made the record when it completed, not the one
		// that pays the form's fee (order_number).
		'made_by_order_id'      => $made_by['made_by_order_id'],
		'made_by_order_number'  => $made_by['made_by_order_number'],
		'made_by_order_item_id' => $made_by['made_by_order_item_id'],
		// Its order cancelled or its ticket given back (pg_order_made_states()),
		// set by the handler beside the row; null for one that stands and for
		// one no order made. The units are the order line's.
		'ticket_state'          => isset($row['ticket']) ? (string)$row['ticket']['state'] : null,
		'ticket_units_back'     => isset($row['ticket']) && ($row['ticket']['back'] > 0) ? (int)$row['ticket']['back'] : null,
		'ticket_units'          => isset($row['ticket']) ? (int)$row['ticket']['quantity'] : null,
		// Where the record is read on the site (api_form_submission_url()),
		// set by the handler beside the row; null when no page shows it.
		'url'               => isset($row['record_url']) ? (string)$row['record_url'] : null,
		// Whether the record shows on the site now: it meets the form's
		// live_when (api_form_visible_ids()), set by the handler beside the
		// row.
		'visible'           => !empty($row['record_visible']),
		// Always an address: the record page when the record is live, the
		// panel's record screen otherwise (api_form_submission_preview()).
		'preview_url'       => $preview['url'],
		'preview_kind'      => $preview['kind'],
		// The staff had the last word with the person who sent it: a reply
		// from the panel or the API, or a comment in its conversation on the
		// site, with nothing from that person after it
		// (pg_form_answered_sql(), the Submitted Forms screen's "Answered").
		'answered'          => !empty($row['answered']),
		// A public record's own SEO score (includes/fn/seo_record.php), set
		// by the handler beside the row; null when it has none.
		'seo_score'         => isset($row['seo_score']) ? (int)$row['seo_score'] : null,
		// How many members like the record (pg_record_like_counts()), set by
		// the handler beside the row.
		'like_count'        => isset($row['like_count']) ? (int)$row['like_count'] : 0,
		'values'            => $values
	);

}

// Where a person can look at a record now, and what that link opens: the
// public record page ('page') when the record is live and a page shows it,
// else the panel's record screen ('panel'), which asks for a sign-in and lets
// only staff who may read the form's records past its own checks. Nothing
// here opens a hidden record without signing in. $panel_base is the panel
// folder's absolute address with its trailing slash; null reads the site's.
function api_form_submission_preview($record_url, $visible, $id, $panel_base = null) {

	if ($visible && ($record_url !== null) && ((string)$record_url !== '')) {

		return array('url' => (string)$record_url, 'kind' => 'page');

	}

	if ($panel_base === null) {

		$panel_base = (defined('URL_SCHEME') ? URL_SCHEME : 'https://') . (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '') . (defined('PATH') ? PATH : '/') . (defined('SOFTWARE_DIRECTORY') ? SOFTWARE_DIRECTORY : '') . '/';

	}

	// edit_submitted_form.php is the panel's one record screen: it reads and
	// edits a record, a saved-but-not-sent one too.
	return array('url' => $panel_base . 'edit_submitted_form.php?id=' . (int)$id, 'kind' => 'panel');

}

// The pages that carry a form.
function api_forms_list($params) {

	api_forms_list_for(api_current_app()['owner'], $params);

}

// api_forms_list() for one owner: the calling application's, or the person
// Pinegrap AI reads for, who has no application.
function api_forms_list_for($owner, $params) {

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	$where = array();

	$reach = api_form_owner_filter($owner, 'form_fields.page_id');

	if ($reach !== '') {

		$where[] = $reach;

	}

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$where[] = "page.page_id > '" . $cursor['i'] . "'";

	}

	$where_sql = empty($where) ? '' : ' AND ' . implode(' AND ', $where);

	// One row per page that has fields. The counts come from the two tables that
	// hang off it, and a page with a form nobody has filled in yet still belongs
	// in the list - it is a form, it is just empty.
	$rows = api_rows("SELECT page.page_id, page.page_name, page.page_title,
			COUNT(form_fields.id) AS field_count
		FROM form_fields
		INNER JOIN page ON page.page_id = form_fields.page_id
		WHERE (form_fields.page_id > 0)" . $where_sql . "
		GROUP BY page.page_id, page.page_name, page.page_title
		ORDER BY page.page_id ASC
		LIMIT " . ($limit + 1));

	$has_more = (count($rows) > $limit);

	if ($has_more) {

		array_pop($rows);

	}

	if (empty($rows)) {

		api_ok_list(array(), $limit, null);

	}

	$ids = array();

	foreach ($rows as $row) {

		$ids[] = (int)$row['page_id'];

	}

	$counts = array();

	foreach (api_rows("SELECT page_id, COUNT(*) AS submission_count,
			MAX(submitted_timestamp) AS last_submission
		FROM forms
		WHERE page_id IN (" . implode(',', $ids) . ")
		GROUP BY page_id") as $count_row) {

		$counts[(int)$count_row['page_id']] = $count_row;

	}

	foreach ($rows as $index => $row) {

		$key = (int)$row['page_id'];

		if (isset($counts[$key])) {

			$rows[$index]['submission_count'] = $counts[$key]['submission_count'];
			$rows[$index]['last_submission']  = $counts[$key]['last_submission'];

		}

	}

	$out = array();

	foreach (api_form_rows_taking(api_form_rows_with_names($rows, $owner)) as $row) {

		$out[] = api_form_present($row);

	}

	$next_cursor = null;

	if ($has_more) {

		$last = $rows[count($rows) - 1];

		$next_cursor = api_cursor_encode((int)$last['page_id'], (int)$last['page_id']);

	}

	api_ok_list($out, $limit, $next_cursor);

}

// The page forms of one form name, keyed by the name as the form widget
// matches it (trimmed, without case). A page without a form name is left out:
// it is a form of its own. Pure.
//
// $rows: page_id, form_name, submission_count
// Returns key => array('page_ids' => sorted ids, 'submission_count' => total)
function api_form_name_groups($rows) {

	$groups = array();

	foreach ((array)$rows as $row) {

		$name = trim((string)$row['form_name']);

		if ($name === '') {

			continue;

		}

		$key = mb_strtolower($name, 'UTF-8');

		if (!isset($groups[$key])) {

			$groups[$key] = array('page_ids' => array(), 'submission_count' => 0);

		}

		$groups[$key]['page_ids'][] = (int)$row['page_id'];
		$groups[$key]['submission_count'] += isset($row['submission_count']) ? (int)$row['submission_count'] : 0;

	}

	foreach ($groups as $key => $group) {

		sort($groups[$key]['page_ids']);

	}

	return $groups;

}

// Gives each form row its form name, the page forms within the caller's reach
// that share it, and their submissions together (api_form_name_groups()).
function api_form_rows_with_names($rows, $owner) {

	if (empty($rows)) {

		return $rows;

	}

	$ids = array();

	foreach ($rows as $row) {

		$ids[] = (int)$row['page_id'];

	}

	$names = array();

	foreach (api_rows("SELECT page_id, form_name FROM custom_form_pages
		WHERE page_id IN (" . implode(',', $ids) . ")") as $name_row) {

		$names[(int)$name_row['page_id']] = trim((string)$name_row['form_name']);

	}

	$wanted = array();

	foreach ($names as $name) {

		if ($name !== '') {

			$wanted[mb_strtolower($name, 'UTF-8')] = "'" . e($name) . "'";

		}

	}

	$groups = array();

	if (!empty($wanted)) {

		$reach = api_form_owner_filter($owner, 'custom_form_pages.page_id');

		$members = api_rows("SELECT custom_form_pages.page_id, custom_form_pages.form_name,
				(SELECT COUNT(*) FROM forms WHERE forms.page_id = custom_form_pages.page_id) AS submission_count
			FROM custom_form_pages
			WHERE custom_form_pages.form_name IN (" . implode(',', $wanted) . ")
				AND EXISTS (SELECT 1 FROM form_fields WHERE form_fields.page_id = custom_form_pages.page_id)"
				. (($reach !== '') ? " AND " . $reach : ''));

		$groups = api_form_name_groups($members);

	}

	foreach ($rows as $index => $row) {

		$name = $names[(int)$row['page_id']] ?? '';
		$key = mb_strtolower($name, 'UTF-8');

		$rows[$index]['form_name'] = $name;

		if (($name !== '') && isset($groups[$key]) && in_array((int)$row['page_id'], $groups[$key]['page_ids'], true)) {

			$rows[$index]['form_page_ids'] = $groups[$key]['page_ids'];
			$rows[$index]['form_submission_count'] = $groups[$key]['submission_count'];

		}

	}

	return $rows;

}

// Marks the listed pages POST /forms/{id}/submissions takes: fields may stand
// on a page that is no form (any more), whose type was changed.
function api_form_rows_taking($rows) {

	$ids = implode(',', array_map('intval', array_column($rows, 'page_id')));

	$taking = array_column(api_rows("SELECT page.page_id FROM page
		WHERE page.page_id IN (" . $ids . ") AND " . pg_form_page_sql('page')), 'page_id', 'page_id');

	foreach ($rows as $index => $row) {

		$rows[$index]['takes_submissions'] = isset($taking[(int)$row['page_id']]);

	}

	return $rows;

}

// One form, with its fields.
function api_forms_get($params) {

	api_forms_get_for(api_current_app()['owner'], $params);

}

// api_forms_get() for one owner: the calling application's, or the person
// Pinegrap AI reads for, who has no application.
function api_forms_get_for($owner, $params) {

	$id = (int)$params['id'];

	$reach = api_form_owner_filter($owner, 'form_fields.page_id');

	$row = api_row("SELECT page.page_id, page.page_name, page.page_title, page.page_folder, page.page_style,
			COUNT(form_fields.id) AS field_count
		FROM form_fields
		INNER JOIN page ON page.page_id = form_fields.page_id
		WHERE form_fields.page_id = '" . $id . "'" . (($reach !== '') ? " AND " . $reach : '') . "
		GROUP BY page.page_id, page.page_name, page.page_title, page.page_folder, page.page_style");

	if (($row === null) || ((int)$row['field_count'] === 0)) {

		api_fail_not_found(lang('Form'));

	}

	$counts = api_row("SELECT COUNT(*) AS submission_count, MAX(submitted_timestamp) AS last_submission
		FROM forms WHERE page_id = '" . $id . "'");

	if ($counts !== null) {

		$row['submission_count'] = $counts['submission_count'];
		$row['last_submission']  = $counts['last_submission'];

	}

	$row = api_form_rows_taking(api_form_rows_with_names(array($row), $owner))[0];

	$fields = api_form_fields_present($id);

	api_ok(api_form_present($row, $fields, api_form_facts($id, $row['page_folder'], $row['page_style'])));

}

// The fields of one form as api_form_field_present() gives them, in form
// order, with the choices of the three types that have them.
function api_form_fields_present($id) {

	$id = (int)$id;

	$field_rows = api_rows("SELECT id, name, label, type, required, sort_order, multiple,
			office_use_only, contact_field, default_value, wysiwyg, information, rss_field" . (pg_schema_has('form_fields', 'rules') ? ', rules' : '') . "
		FROM form_fields
		WHERE page_id = '" . $id . "'
		ORDER BY sort_order ASC, id ASC");

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_answers.php');

	$field_rows = pg_form_answers_flagged($field_rows, $id);

	// The values a choice had before its present one: a submission keeps the
	// value of its day.
	$earlier = array();

	foreach ($field_rows as $field_row) {

		foreach (pg_cf_option_earlier($field_row) as $was => $is) { $earlier[(int)$field_row['id']][$is][] = (string)$was; }

	}

	// The choices, for the three types that have them, in one read rather than
	// one per field.
	$options = array();

	foreach (api_rows("SELECT form_field_id, id, label, value, default_selected, sort_order
		FROM form_field_options
		WHERE page_id = '" . $id . "'
		ORDER BY form_field_id ASC, sort_order ASC, id ASC") as $option) {

		$key = (int)$option['form_field_id'];

		if (!isset($options[$key])) { $options[$key] = array(); }

		$options[$key][] = array(
			'id'       => (int)$option['id'],
			'label'    => (string)$option['label'],
			'value'    => (string)$option['value'],
			'selected' => ((int)$option['default_selected'] === 1),
			'earlier_values' => isset($earlier[$key][$option['value']]) ? $earlier[$key][$option['value']] : array()
		);

	}

	$kinds = function_exists('pg_coll_field_kinds') ? pg_coll_field_kinds($id) : array();

	$targets = array();

	foreach ($field_rows as $i => $field_row) {

		$key = (int)$field_row['id'];

		if (isset($kinds[$key])) {

			$field_rows[$i]['kind']          = $kinds[$key]['kind'];
			$field_rows[$i]['child_form_id'] = $kinds[$key]['reference_page_id'];

			if (($kinds[$key]['kind'] === 'reference') && ((int)$kinds[$key]['reference_page_id'] > 0)) {

				$targets[(int)$kinds[$key]['reference_page_id']] = null;

			}

		}

	}

	if ($targets) {

		foreach (api_rows("SELECT page_id, page_name FROM page WHERE page_id IN (" . implode(',', array_keys($targets)) . ")") as $page) {

			$targets[(int)$page['page_id']] = (string)$page['page_name'];

		}

	}

	$collection = api_form_collection_settings($id);

	$roles = $collection ? api_form_field_roles($field_rows, $collection['share_image_field_id'], $collection['filters']) : array();

	$fields = array();

	foreach ($field_rows as $field_row) {

		$key = (int)$field_row['id'];

		$field_row['role'] = isset($roles[$key]) ? $roles[$key] : null;

		$before = pg_cf_not_before_of($field_row, $field_rows);

		$field_row['not_before'] = ($before === null) ? null : array(
			'field'    => (string)$before['name'],
			'same_day' => pg_cf_rules_clean($field_row['rules'], (string)$field_row['type'])['not_before']['same_day']
		);

		if (isset($field_row['kind']) && ($field_row['kind'] === 'reference') && array_key_exists((int)$field_row['child_form_id'], $targets)) {

			$field_row['target_name'] = $targets[(int)$field_row['child_form_id']];

		}

		// A Status field's options say which value the record view keeps
		// to; another field's options say nothing about it.
		$live = ($field_row['role'] === 'status') ? api_form_live_value($field_row['name'], $collection['filters']) : null;

		$field_options = isset($options[$key]) ? $options[$key] : array();

		foreach ($field_options as $o => $option) {

			$field_options[$o]['publishes'] = ($live === null) ? null : ($option['value'] === $live);

		}

		$fields[] = api_form_field_present($field_row, $field_options);

	}

	return $fields;

}

// The settings a collection reads its fields' roles from: the share
// picture's field (custom_form_pages.share_image_field_id) and the filters
// of the view on its record page (api_form_record_page(), a designed view
// only). null for a form that is no collection.
function api_form_collection_settings($form_page_id) {

	if (!function_exists('pg_coll_ready') || !pg_coll_ready()) {

		return null;

	}

	$has_share = function_exists('pg_schema_has') && pg_schema_has('custom_form_pages', 'share_image_field_id');

	$custom = api_row("SELECT collection" . ($has_share ? ", share_image_field_id" : '') . " FROM custom_form_pages WHERE page_id = '" . (int)$form_page_id . "'");

	if (($custom === null) || ((int)$custom['collection'] !== 1)) {

		return null;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');

	$view = pg_ap_record_page((int)$form_page_id);

	$filters = ($view !== null) ? pg_sw_record_view_filters($view['cfg']) : array();

	return array(
		'share_image_field_id' => $has_share ? (int)$custom['share_image_field_id'] : 0,
		'filters'              => $filters
	);

}

// The values of a set of submissions, keyed by submission id, in one read.
function api_form_submission_values($ids) {

	$ids = array_values(array_unique(array_map('intval', $ids)));

	// The values for the whole page of submissions in one read. The label and
	// the name come from the field when it is still there: form_data keeps the
	// name it had when it was answered, so a renamed field came under two names
	// and the old one was refused when it was sent back. A value whose field was
	// deleted still says by that name what it was answering.
	$values = array();

	if (empty($ids)) {

		return $values;

	}

	foreach (api_rows("SELECT form_data.form_id, form_data.form_field_id,
			IF(COALESCE(form_fields.name, '') = '', form_data.name, form_fields.name) AS name,
			form_data.data, form_data.file_id,
			form_fields.label, form_fields.type, files.name AS file_name
		FROM form_data
		LEFT JOIN form_fields ON form_fields.id = form_data.form_field_id
		LEFT JOIN files ON files.id = form_data.file_id AND form_data.file_id > 0
		WHERE form_data.form_id IN (" . implode(',', $ids) . ")
		ORDER BY form_data.form_id ASC, form_fields.sort_order ASC, form_data.id ASC") as $value) {

		$key = (int)$value['form_id'];

		if (!isset($values[$key])) { $values[$key] = array(); }

		$values[$key][] = array(
			'field_id' => (int)$value['form_field_id'],
			'name'     => (string)$value['name'],
			'label'    => ($value['label'] === null) ? null : (string)$value['label'],
			'type'     => ($value['type'] === null) ? null : (string)$value['type'],
			'value'    => api_form_value_out($value['data']),
			// The file itself is fetched from /files/{id} with files:read.
			'file_id'  => ((int)$value['file_id'] > 0) ? (int)$value['file_id'] : null,
			'url'      => (((int)$value['file_id'] > 0) && ($value['file_name'] !== null)) ? api_form_value_file_url($value['file_name']) : null
		);

	}

	return $values;

}

// The values of one record with what a rows field keeps (pure): every item
// gets codes, the reference codes of a rows field's rows in order (null on
// any other field), and rows, the rows themselves as api_form_row_present()
// gives them where $rows (field id => rows) carries the field, else an empty
// list. A list read gives the codes; a single record's read the rows too.
// seconds is the length a duration field's value says, null on any other
// field and for a text that is no length.
//
// $kinds  pg_coll_field_kinds() of the record's form
function api_form_values_rows($values, $kinds, $rows = null) {

	foreach ($values as $i => $value) {

		$field_id = (int)$value['field_id'];

		$is_rows = pg_coll_is_rows_field($field_id, $kinds);

		$values[$i]['seconds'] = api_form_value_seconds($value['value'], isset($kinds[$field_id]['kind']) ? $kinds[$field_id]['kind'] : '');

		$values[$i]['codes'] = $is_rows ? pg_coll_rows_codes($value['value']) : null;

		$values[$i]['rows'] = ($is_rows && is_array($rows) && isset($rows[$field_id])) ? array_values($rows[$field_id]) : array();

	}

	return $values;

}

// The seconds of a stored value whose field is of kind $kind, null when it is
// no duration (pg_duration_seconds()). Pure.
function api_form_value_seconds($value, $kind) {

	$unit = pg_duration_unit($kind);

	$seconds = ($unit === '') ? null : pg_duration_seconds($value, $unit);

	return ($seconds === null) ? null : $seconds + 0;

}

// One row of a rows field (pure): its record id, reference code and values
// in the child form's field order, one item a value as a record's values
// are read (a check box group gives one per choice). A file or a signature
// is read on the row's own record (GET /forms/{child}/submissions/{id}).
//
// $row           pg_coll_rows_of(): id, reference_code, values (field id => value or list)
// $child_fields  pg_coll_rows_child()'s fields: id, name, label, type
function api_form_row_present($row, $child_fields) {

	$values = array();

	foreach ((array)$child_fields as $field) {

		$field_id = (int)$field['id'];

		if (!array_key_exists($field_id, $row['values']) || in_array((string)$field['type'], api_form_unsendable_field_types(), true)) {

			continue;

		}

		foreach ((array)$row['values'][$field_id] as $one) {

			$values[] = array(
				'field_id' => $field_id,
				'name'     => (string)$field['name'],
				'label'    => (string)$field['label'],
				'type'     => (string)$field['type'],
				'value'    => api_form_value_out($one),
				'seconds'  => api_form_value_seconds($one, isset($field['collection_kind']) ? $field['collection_kind'] : '')
			);

		}

	}

	return array(
		'id'             => (int)$row['id'],
		'reference_code' => (string)$row['reference_code'],
		'values'         => $values
	);

}

// Whether the owner may open the child form of a rows field: $reach is
// api_form_owner_filter() on page.page_id, '' from the manager role up and
// '0' for an owner with no folder (neither reads the database).
function api_form_child_in_reach($child_page_id, $reach) {

	$child_page_id = (int)$child_page_id;

	if ($child_page_id <= 0 || $reach === '0') {

		return false;

	}

	if ($reach === '') {

		return true;

	}

	return api_row("SELECT page.page_id FROM page WHERE page.page_id = '" . $child_page_id . "' AND " . $reach . " LIMIT 1") !== null;

}

// A record's values as the API gives them: with the codes of its rows
// fields, and on a single record's read ($single) their rows in order. A
// rows field whose child form is outside the owner's folders keeps its codes
// and gives no rows, as a direct read of those records is answered 404.
function api_form_submission_values_out($row, $values, $single, $owner) {

	$kinds = function_exists('pg_coll_field_kinds') ? pg_coll_field_kinds((int)$row['page_id']) : array();

	$reach = api_form_owner_filter($owner, 'page.page_id');

	$rows = array();

	foreach ($kinds as $field_id => $kind) {

		if (!$single || ($kind['kind'] !== 'rows') || !api_form_child_in_reach($kind['reference_page_id'], $reach)) {

			continue;

		}

		$child = pg_coll_rows_child($kind['reference_page_id']);

		$rows[$field_id] = array();

		foreach (pg_coll_rows_of((int)$row['id'], $field_id, $kind['reference_page_id']) as $one) {

			$rows[$field_id][] = api_form_row_present($one, is_array($child) ? $child['fields'] : array());

		}

	}

	return api_form_values_rows($values, $kinds, $rows);

}

// Why a written value of a rows field cannot be kept, '' when every one can
// (pg_coll_rows_outside_refusal()): only codes of the child collection's
// records that stand in no other record's list.
//
// $answers  field id => the value to write
// $names    field id => the field's name
// $form_id  the record written, 0 for a new one
// $owner    the key's owner: a rows field whose child form is outside its
//           folders is refused before any code is looked up, so the answer
//           says nothing about the records of a form it cannot open
function api_form_rows_refusal($answers, $names, $page_id, $form_id, $owner) {

	$kinds = function_exists('pg_coll_field_kinds') ? pg_coll_field_kinds((int)$page_id) : array();

	$reach = api_form_owner_filter($owner, 'page.page_id');

	foreach ($answers as $field_id => $value) {

		if (!pg_coll_is_rows_field($field_id, $kinds)) {

			continue;

		}

		$name = isset($names[$field_id]) ? $names[$field_id] : '';

		if (!api_form_child_in_reach($kinds[(int)$field_id]['reference_page_id'], $reach)) {

			return lang(array('string' => 'The field {var:1} keeps rows of a form you cannot open, so it cannot be changed through the API.', 'vars' => (string)$name));

		}

		$refusal = pg_coll_rows_outside_refusal($value, $kinds[(int)$field_id]['reference_page_id'], $form_id, $field_id, $name);

		if ($refusal !== '') {

			return $refusal;

		}

	}

	return '';

}

// What came in on one form.
function api_form_submissions($params) {

	api_form_submissions_for(api_current_app()['owner'], $params);

}

// api_form_submissions() for one owner: the calling application's, or the person
// Pinegrap AI reads for, who has no application.
function api_form_submissions_for($owner, $params) {

	$id = (int)$params['id'];

	$reach = api_form_owner_filter($owner, 'form_fields.page_id');

	$exists = api_row("SELECT form_fields.page_id FROM form_fields
		WHERE form_fields.page_id = '" . $id . "'" . (($reach !== '') ? " AND " . $reach : '') . "
		LIMIT 1");

	if ($exists === null) {

		api_fail_not_found(lang('Form'));

	}

	$where = array("forms.page_id = '" . $id . "'");

	// Saved-but-not-sent rows are out of the way by default: an integration
	// asking for "the enquiries" means the ones that were sent.
	if (isset($params['complete'])) {

		$where[] = "forms.complete = '" . ((int)$params['complete'] === 1 ? '1' : '0') . "'";

	} else {

		$where[] = "forms.complete = '1'";

	}

	if (isset($params['submitted_since'])) {

		$where[] = "forms.submitted_timestamp >= '" . (int)$params['submitted_since'] . "'";

	}

	if (isset($params['updated_since'])) {

		$where[] = "forms.last_modified_timestamp >= '" . (int)$params['updated_since'] . "'";

	}

	if (isset($params['reference_code']) && $params['reference_code'] !== '') {

		$where[] = "forms.reference_code = '" . escape($params['reference_code']) . "'";

	}

	// How the ticket behind the submission stands; every one by default.
	if (isset($params['ticket_state']) && ($params['ticket_state'] !== '')) {

		$ticket_sql = pg_order_made_state_sql($params['ticket_state'], array($id));

		if ($ticket_sql !== '') {

			$where[] = $ticket_sql;

		}

	}

	// Oldest first by the submission's id; sort=newest walks it the other way.
	$descending = api_list_descending($params);

	$cursor = api_list_cursor($params, $descending);

	if ($cursor !== null) {

		$where[] = api_list_keyset_sql('', 'forms.id', $cursor, $descending);

	}

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	$rows = api_rows(api_form_submission_select() . "
		WHERE " . implode(' AND ', $where) . "
		ORDER BY " . api_list_order_sql('', 'forms.id', $descending) . "
		LIMIT " . ($limit + 1));

	$has_more = (count($rows) > $limit);

	if ($has_more) {

		array_pop($rows);

	}

	if (empty($rows)) {

		api_ok_list(array(), $limit, null);

	}

	$ids = array();

	foreach ($rows as $row) {

		$ids[] = (int)$row['id'];

	}

	$values = api_form_submission_values($ids);

	$out = array();

	$visible = api_form_visible_ids($id, $ids);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_record.php');

	$seo_scores = pg_seo_record_scores($ids, true);

	$tickets = pg_order_made_states($ids);

	$likes = pg_record_like_counts($ids);

	foreach ($rows as $row) {

		$key = (int)$row['id'];

		$row['record_url'] = api_form_submission_url($row);

		$row['record_visible'] = isset($visible[$key]);

		$row['ticket'] = isset($tickets[$key]) ? $tickets[$key] : null;

		$row['seo_score'] = isset($seo_scores[$key]) ? $seo_scores[$key] : null;

		$row['like_count'] = isset($likes[$key]) ? $likes[$key] : 0;

		$out[] = api_form_submission_present($row, api_form_submission_values_out($row, isset($values[$key]) ? $values[$key] : array(), false, $owner));

	}

	$next_cursor = null;

	if ($has_more) {

		$last = $rows[count($rows) - 1];

		$next_cursor = api_list_cursor_encode((int)$last['id'], (int)$last['id'], $descending);

	}

	api_ok_list($out, $limit, $next_cursor);

}

// The fee order's number, null without a fee order or before the order is
// completed (an incomplete order's number is 0).
function api_form_submission_order_number($row) {

	if (pg_form_payment_state($row) === 'none') {

		return null;

	}

	$number = isset($row['order_number']) ? (string)$row['order_number'] : '';

	return (($number !== '') && ($number !== '0')) ? $number : null;

}

// Whether the submission's form is a quiz, as a column of its select.
function api_form_submission_quiz_sql() {

	return "(SELECT custom_form_pages.quiz FROM custom_form_pages WHERE custom_form_pages.page_id = forms.page_id LIMIT 1)";

}

// The submission columns every reader of one submission selects; the fee
// columns only once the upgrade added them.
function api_form_submission_select() {

	if (pg_form_payment_ready()) {

		return "SELECT forms.id, forms.page_id, forms.reference_code, forms.address_name, forms.complete,
				forms.contact_id, forms.quiz_score, forms.submitted_timestamp, forms.last_modified_timestamp,
				" . api_form_submission_quiz_sql() . " AS quiz,
				forms.order_id, forms.paid_at, orders.order_number,
				" . pg_form_payment_ended_sql('forms') . " AS fee_ended,
				" . pg_form_answered_sql('forms') . " AS answered" . pg_order_made_forms_api_select() . "
			FROM forms
			LEFT JOIN orders ON orders.id = forms.order_id";

	}

	return "SELECT forms.id, forms.page_id, forms.reference_code, forms.address_name, forms.complete,
			forms.contact_id, forms.quiz_score, forms.submitted_timestamp, forms.last_modified_timestamp,
			" . api_form_submission_quiz_sql() . " AS quiz,
			" . pg_form_answered_sql('forms') . " AS answered" . pg_order_made_forms_api_select() . "
		FROM forms";

}

// One submission of one form, or a 404. The form is part of the address so a
// submission id cannot be read through a form it was not made on, and a form
// the owner may not open hides its submissions the same way.
function api_form_submission_owned($form_id, $submission_id, $owner) {

	$reach = api_form_owner_filter($owner, 'forms.page_id');

	$row = api_row(api_form_submission_select() . "
		WHERE forms.id = '" . (int)$submission_id . "' AND forms.page_id = '" . (int)$form_id . "'" . (($reach !== '') ? " AND " . $reach : '') . "
		LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Form submission'));

	}

	$row['record_url'] = api_form_submission_url($row);

	$visible = api_form_visible_ids($row['page_id'], array($row['id']));

	$row['record_visible'] = isset($visible[(int)$row['id']]);

	$tickets = pg_order_made_states(array((int)$row['id']));

	$row['ticket'] = isset($tickets[(int)$row['id']]) ? $tickets[(int)$row['id']] : null;

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_record.php');

	$seo_scores = pg_seo_record_scores(array((int)$row['id']), true);

	$row['seo_score'] = isset($seo_scores[(int)$row['id']]) ? $seo_scores[(int)$row['id']] : null;

	$likes = pg_record_like_counts(array((int)$row['id']));

	$row['like_count'] = isset($likes[(int)$row['id']]) ? $likes[(int)$row['id']] : 0;

	return $row;

}

function api_form_submission_get($params) {

	api_form_submission_get_for(api_current_app()['owner'], $params);

}

// api_form_submission_get() for one owner: the calling application's, or the person
// Pinegrap AI reads for, who has no application.
function api_form_submission_get_for($owner, $params) {

	$row = api_form_submission_owned($params['id'], $params['submission_id'], $owner);

	$values = api_form_submission_values(array($row['id']));

	api_ok(api_form_submission_present($row, api_form_submission_values_out($row, isset($values[(int)$row['id']]) ? $values[(int)$row['id']] : array(), true, $owner)));

}

// Marking a submission complete, or changing its answers.
//
// The write the Edit Submitted Form screen makes, for the system that handles
// the enquiry outside the panel (a help desk closing it, a CRM writing the
// outcome into the office-use fields the visitor never sees) and for an
// assistant correcting a post. Answers are addressed by the field's name, as
// they are read, and checked by the create's own check
// (api_form_submission_answers()), so the update takes every field the create
// takes. Each field sent has its rows replaced, as the screen's save replaces
// them: a field that takes several gets the choices sent, an empty value
// clears it.
//
// values_was, the values as they were read before the change, lets the answer
// name in 'replaced' each field somebody else changed in between
// (api_form_replaced_items()). Nothing is refused for it.
function api_form_submission_update($params) {

	$app = api_current_app();

	$row = api_form_submission_owned($params['id'], $params['submission_id'], $app['owner']);

	$id = (int)$row['id'];

	// Typed answers: field id => a string, or a list for a field that takes
	// several. Upload fields answered: field id => file id, null to empty it.
	$answers = array();

	$uploads = array();

	$removed = array();

	$fields = array();

	if (array_key_exists('values', $params)) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

		$fields = pg_submitted_form_fields((int)$row['page_id']);

		$choices = api_form_answer_choices((int)$row['page_id'], $fields, $params['values']);

		$answers = api_form_submission_answers($params['values'], $fields, $choices, null, $uploads, $removed);

		if (!is_array($answers)) {

			api_fail_validation($answers, 'values');

		}

		// A null file_id empties the field, which the screen allows only on
		// an optional one.
		foreach ($fields as $field) {

			if (array_key_exists((int)$field['id'], $uploads) && ($uploads[(int)$field['id']] === null) && !empty($field['required'])) {

				api_fail_validation(lang(array('string' => 'The field {var:1} is required, so its file can be replaced but not removed.', 'vars' => (string)$field['name'])), 'values');

			}

		}

	}

	if (empty($answers) && empty($uploads) && !array_key_exists('complete', $params) && !array_key_exists('give_to_user_id', $params)) {

		api_fail_validation(lang('No writable field was sent.'));

	}

	// A record complete after the update keeps its required fields filled;
	// one being completed needs the ones it stores too.
	$complete_after = array_key_exists('complete', $params) ? (bool)$params['complete'] : ((int)$row['complete'] === 1);

	$filled = null;

	if ($complete_after && ((int)$row['complete'] !== 1)) {

		if (!$fields) {

			require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

			$fields = pg_submitted_form_fields((int)$row['page_id']);

		}

		$filled = array();

		foreach (api_rows("SELECT DISTINCT form_field_id FROM form_data WHERE form_id = '" . $id . "' AND (data != '' OR file_id > 0)") as $stored) {

			$filled[(int)$stored['form_field_id']] = true;

		}

	}

	// A question the form's own rules hide for the record's answers is not
	// asked, so none of them is missing.
	if ($complete_after && $fields) {

		require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

		$rule_hidden = pg_submitted_form_rule_hidden((int)$row['page_id'], $id, $answers);

		foreach ($fields as $i => $field) {

			if (isset($rule_hidden[(string)$field['id']])) {

				$fields[$i]['required'] = 0;

			}

		}

	}

	$refusal = api_form_update_required_refusal($fields, $answers, $uploads, $complete_after, $filled);

	if ($refusal !== '') {

		api_fail_validation($refusal, 'values');

	}

	// A collection's number, reference, product and page answers, as the
	// screen checks them; a number is stored the screen's way.
	if ($answers) {

		$answers = api_form_kind_answers($answers, $fields, function_exists('pg_coll_field_kinds') ? pg_coll_field_kinds((int)$row['page_id']) : array(), 'pg_coll_choices_asked');

		if (!is_array($answers)) {

			api_fail_validation($answers, 'values');

		}

	}

	// A retyped Title whose address another record of the form uses.
	if ($answers) {

		$refusal = api_form_update_address_refusal($row, $fields, $answers);

		if ($refusal !== '') {

			api_fail_validation($refusal, 'values');

		}

	}

	// A rows field takes only codes of its child collection's records that
	// stand in no other record's list (its own list may stay).
	$field_names = array();

	foreach ($fields as $field) {

		$field_names[(int)$field['id']] = (string)$field['name'];

	}

	$refusal = api_form_rows_refusal($answers, $field_names, (int)$row['page_id'], $id, $app['owner']);

	if ($refusal !== '') {

		api_fail_validation($refusal, 'values');

	}

	foreach (isset($params['values_was']) ? (array)$params['values_was'] : array() as $item) {

		if (!api_form_value_item_ok($item)) {

			api_fail_validation(lang('Each value must be an object of {name, value}, or {name, file_id} for a file upload field.'), 'values_was');

		}

	}

	$given = api_form_upload_files_check($uploads, $fields, $app['owner'], $id, function_exists('pg_coll_field_kinds') ? pg_coll_field_kinds((int)$row['page_id']) : array());

	// The account that sent the record stops seeing it: only with the change
	// of the record's e-mail address, as Edit Submitted Form asks it.
	$sender = null;

	if (!empty($params['remove_sender'])) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_sender.php');

		if (!pg_record_sender_address_changes(pg_record_sender_addresses($id), $answers)) {

			api_fail_validation(lang('remove_sender goes with a new answer to the form\'s e-mail address field that says who sent the record.'), 'remove_sender');

		}

		$sender = pg_record_sender($id);

	}

	// A record without an account given to one, as the screen's Account card.
	$gives = array_key_exists('give_to_user_id', $params);

	if ($gives) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_sender_give.php');

		api_form_give_fail(pg_record_give_refused($id, $params['give_to_user_id'], $app['owner']));

	}

	// What the account's leave takes with it, a line a part.
	$leaves = $gives ? array('sender' => array(array('part' => 'sender', 'text' => pg_record_give_sentence()))) : array();

	if (($sender !== null) && api_dry_run_requested()) {

		$leaves['sender'] = array();
		$lines = pg_record_sender_lines(pg_record_sender_effects($sender), pg_record_sender_target($sender, $answers), (bool)$complete_after,
			array('orders' => api_has_scope(api_current_scopes(), 'orders:read')));

		foreach ($lines as $part => $line) {

			$leaves['sender'][] = array('part' => $part, 'text' => $line['text']);

		}

	}

	api_dry_run_stop('updated', 'form_submission', array('id' => $id, 'values' => count($answers) + count($uploads), 'removed' => $removed) + $leaves);

	// Before the other writes: refused, the call has changed nothing.
	if ($gives) {

		api_form_give_fail(pg_record_give($id, $params['give_to_user_id'], $app['owner'], $app['owner']['username'])['state']);

	}

	// The item as it was, for its revision (collection items only;
	// includes/fn/record_revisions.php).
	$revision_before = pg_record_revision_before($id);

	$replaced = empty($params['values_was']) ? array() : api_form_replaced_items($fields, $params['values_was'], $answers, $uploads,
		api_rows("SELECT form_field_id, data, file_id FROM form_data WHERE form_id = '" . $id . "' ORDER BY id"));

	foreach ($fields as $field) {

		$field_id = (int)$field['id'];

		if (!array_key_exists($field_id, $answers)) {

			continue;

		}

		api_exec("DELETE FROM form_data WHERE form_id = '" . $id . "' AND form_field_id = '" . $field_id . "'");

		foreach (api_form_answer_rows($field, $answers[$field_id]) as $data) {

			api_exec("INSERT INTO form_data (form_id, form_field_id, data, name, type)
				VALUES ('" . $id . "', '" . $field_id . "', '" . escape($data['data']) . "', '" . escape($data['name']) . "', '" . escape($data['type']) . "')");

		}

	}

	// A replaced or emptied file goes as the Edit Submitted Form screen lets
	// it go: its files row and the file on the disk are deleted.
	if ($uploads) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

		foreach ($fields as $field) {

			$field_id = (int)$field['id'];

			if (!array_key_exists($field_id, $uploads)) {

				continue;

			}

			// The name of the file the field named before, '' for none; the
			// filter's list in $removed stays the answer's.
			$deleted_file = pg_submitted_form_set_upload($id, $field, isset($given[$field_id]) ? $given[$field_id]['file_id'] : 0);

			if ($deleted_file !== '') {

				log_activity(lang(array(
					'string' => 'The file {var:1} of the submitted form ({var:2}) was deleted through the API by the application {var:3} (key {var:4}).',
					'vars'   => array($deleted_file, (string)$row['reference_code'], $app['name'], $app['api_key'])
				)), $app['owner']['username']);

			}

		}

	}

	$set = array();

	if (array_key_exists('complete', $params)) {

		$set[] = "complete = '" . ($params['complete'] ? '1' : '0') . "'";

	}

	$set[] = "last_modified_user_id = '" . (int)$app['owner']['id'] . "'";

	$set[] = "last_modified_timestamp = UNIX_TIMESTAMP()";

	api_exec("UPDATE forms SET " . implode(', ', $set) . " WHERE id = '" . $id . "' LIMIT 1");

	// A quiz saved for later gets its score when it is completed.
	if ($complete_after && ((int)$row['complete'] !== 1)) {

		pg_cf_quiz_rescore($id);

	}

	// A form with pretty URLs on names its records after their Title field;
	// a retyped title renames the record, as the submission screen does.
	if ($answers && check_if_pretty_urls_are_enabled($row['page_id'])) {

		update_submitted_form_address_name($id);

	}

	pg_record_revision_after($id, $revision_before, 'api', (int)$app['owner']['id']);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php');
	pg_form_status_keep($id, (string)$row['reference_code'], $row['complete'], $complete_after);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_app_saves.php');
	pg_form_app_saved($id, (string)$row['reference_code'], $app['name']);

	log_activity(lang(array(
		'string' => 'The submitted form ({var:1}) was changed through the API by the application {var:2} (key {var:3}).',
		'vars'   => array((string)$row['reference_code'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	$sender_left = ($sender !== null)
		? pg_record_sender_leave($id, (int)$sender['user_id'], $app['owner']['username'], (int)$app['owner']['id'])
		: null;

	$row = api_form_submission_owned($params['id'], $id, $app['owner']);

	// A key with forms:write over this form: the record's texts go to the
	// languages that translate on save.
	if (($answers || $uploads || array_key_exists('complete', $params)) && !empty($row['complete'])) {

		pg_tr_records_saved($row['page_id'], (int)$app['owner']['id']);

	}

	$values = api_form_submission_values(array($id));

	$out = api_form_submission_present($row, api_form_submission_values_out($row, isset($values[$id]) ? $values[$id] : array(), true, $app['owner']));

	// What the rich text filter took out of the answers sent.
	$out['removed'] = $removed;

	$out['replaced'] = array();

	foreach ($replaced as $item) {

		// Read after the save: the first change of an item records the state
		// before it then.
		$out['replaced'][] = api_form_replaced_present($item, pg_submitted_form_replaced_found($id, $item));

	}

	$out += api_form_sender_left_present($sender_left, api_has_scope(api_current_scopes(), 'orders:read'));

	$out['sender_given'] = $gives;

	api_ok($out);

}

// Ends an update whose record was not given to the account it named; returns
// for '' and 'given'.
function api_form_give_fail($state) {

	if (($state === '') || ($state === 'given')) {

		return;

	}

	if ($state === 'account') {

		api_fail_validation(pg_record_give_refusal($state), 'give_to_user_id');

	}

	if (($state === 'failed') || ($state === 'gone')) {

		api_fail(($state === 'gone') ? 404 : 500, ($state === 'gone') ? 'not_found' : 'record_not_given', pg_record_give_refusal($state));

	}

	api_fail(409, ($state === 'waits') ? 'gift_waits' : 'record_has_account', pg_record_give_refusal($state), 'give_to_user_id');

}

// The fields of an update that somebody else changed after the caller read
// them: values_was holds something else than what is stored, and the update
// does not store the same. A field values_was does not name is left out.
// Pure.
//
// $was      values_was: {name, value} or {name, file_id}, a name once a choice
// $answers  api_form_submission_answers()'s typed answers
// $uploads  field id => file id, null to empty the field
// $rows     the record's form_data rows before the write: form_field_id, data, file_id
function api_form_replaced_items($fields, $was, $answers, $uploads, $rows) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_meanwhile.php');

	$read = array();

	foreach ((array)$was as $item) {

		$read[trim((string)$item['name'])][] = (string)(isset($item['file_id']) ? $item['file_id'] : (isset($item['value']) ? $item['value'] : ''));

	}

	$stored = array();

	foreach ($rows as $row) {

		$stored[(int)$row['form_field_id']][] = $row;

	}

	$items = array();

	foreach ($fields as $field) {

		$id = (int)$field['id'];

		$name = (string)$field['name'];

		$is_file = array_key_exists($id, $uploads);

		if (!isset($read[$name]) || (!$is_file && !array_key_exists($id, $answers))) {

			continue;

		}

		$now = array();

		$kept = array();

		foreach (isset($stored[$id]) ? $stored[$id] : array() as $row) {

			$file_id = (int)$row['file_id'];

			$now[] = $is_file ? (($file_id > 0) ? (string)$file_id : '') : api_form_value_out($row['data']);

			$kept[] = $is_file ? (($file_id > 0) ? array('file_id' => $file_id) : '') : (string)$row['data'];

		}

		$new = $is_file ? array((string)$uploads[$id]) : array_map('api_form_value_out', array_column(api_form_answer_rows($field, $answers[$id]), 'data'));

		$now = pg_submitted_form_plain_values($now);

		if (($now === pg_submitted_form_plain_values($read[$name])) || ($now === pg_submitted_form_plain_values($new))) {

			continue;

		}

		$items[] = pg_submitted_form_replaced_item($field, $kept, $is_file ? 'file' : 'text') + array('name' => $name);

	}

	return $items;

}

// One entry of an update's 'replaced': the field, what it held, who gave it
// and the revision that holds it, null for what the History does not tell.
// Pure.
function api_form_replaced_present($item, $found) {

	$values = array();

	$file_id = null;

	foreach ($item['values'] as $value) {

		if (is_array($value)) {

			$file_id = (int)$value['file_id'];

		} else {

			$values[] = api_form_value_out($value);

		}

	}

	return array(
		'field'       => $item['name'],
		'values'      => $values,
		'file_id'     => $file_id,
		'user_id'     => ($found['user_id'] > 0) ? $found['user_id'] : null,
		'user'        => ($found['name'] !== '') ? $found['name'] : null,
		'revision_no' => ($found['revision_no'] > 0) ? $found['revision_no'] : null
	);

}

// The revisions of a collection item exist only once the database update
// created their table, and only for a record of a collection form: the edit
// screen shows its History section on the same condition.
function api_form_revisions_ready($row) {

	if (!pg_record_revisions_ready()) {

		api_fail(503, 'service_unavailable', lang('The database has not been upgraded yet. Run the software update first.'));

	}

	if (!pg_record_revision_history_enabled($row['page_id'])) {

		api_fail(409, 'not_a_collection', lang('Only the records of a collection keep revisions.'));

	}

}

// One revision of a record (pg_record_revisions_list() or
// pg_record_revision_get() with its user name): who saved it, how, and
// whether it is what the record holds now. Pure.
function api_form_revision_present($row, $current_hash) {

	$record = json_decode(isset($row['record_json']) ? (string)$row['record_json'] : '', true);

	if (!is_array($record)) {

		$record = array();

	}

	$username = isset($row['user_username']) ? (string)$row['user_username'] : '';

	$address = isset($record['address_name']) ? (string)$record['address_name'] : '';

	return array(
		'revision_no'     => (int)$row['revision_no'],
		'source'          => pg_record_revision_source(isset($row['source']) ? (string)$row['source'] : ''),
		'user_id'         => ((int)$row['user_id'] > 0) ? (int)$row['user_id'] : null,
		'user'            => ($username !== '') ? $username : null,
		'address_name'    => ($address !== '') ? $address : null,
		'complete'        => !empty($record['complete']),
		'current'         => isset($row['values_hash']) && ($current_hash !== null) && ((string)$row['values_hash'] === (string)$current_hash),
		'created_at'      => api_time($row['created_at']),
		'created_at_unix' => (int)$row['created_at']
	);

}

// What api_form_revision_present() returns.
function api_form_revision_schema() {

	return array(
		'revision_no'     => 'integer',
		'source'          => 'string',
		'user_id'         => 'integer?',
		'user'            => 'string?',
		'address_name'    => 'string?',
		'complete'        => 'boolean',
		'current'         => 'boolean',
		'created_at'      => 'datetime?',
		'created_at_unix' => 'integer'
	);

}

// A revision's values beside the record's current ones, field by field in
// form order, with what a restore would do to each: value (the revision's
// answer is written back), file (its file is pointed at again), gone (its
// file has been deleted since, the current one stays), kept (a signature,
// or a revision without a file: the current value stays) or unchanged.
// Pure.
function api_form_revision_values_present($fields, $revision, $current, $file_ids) {

	$plan = pg_record_revision_restore_plan($fields, $revision, $current, $file_ids);

	$texts = function ($list) {

		$out = array();

		foreach ((array)$list as $value) {

			if (!is_array($value)) {

				$out[] = (string)$value;

			}

		}

		return $out;

	};

	$out = array();

	foreach (pg_record_revision_compare($fields, $revision, $current) as $row) {

		$status = isset($plan[$row['field_id']]) ? $plan[$row['field_id']] : 'unchanged';

		if (!$row['changed']) {

			$status = 'unchanged';

		}

		$old_file = pg_record_revision_file_id($row['revision']);

		$new_file = pg_record_revision_file_id($row['current']);

		$name = '';

		foreach ((array)$fields as $field) {

			if ((string)(int)$field['id'] === $row['field_id']) {

				$name = isset($field['name']) ? (string)$field['name'] : '';

				break;

			}

		}

		$out[] = array(
			'field_id'        => (int)$row['field_id'],
			'name'            => $name,
			'label'           => $row['label'],
			'type'            => $row['type'],
			'values'          => $texts($row['revision']),
			'file_id'         => ($old_file > 0) ? $old_file : null,
			'current_values'  => $texts($row['current']),
			'current_file_id' => ($new_file > 0) ? $new_file : null,
			'changed'         => (bool)$row['changed'],
			'restore'         => $status
		);

	}

	return $out;

}

// What GET /forms/{id}/submissions/{submission_id}/revisions/{no} returns.
function api_form_revision_detail_schema() {

	return api_form_revision_schema() + array(
		'values' => array(array(
			'field_id'        => 'integer',
			'name'            => 'string',
			'label'           => 'string',
			'type'            => 'string',
			'values'          => 'string[]',
			'file_id'         => 'integer?',
			'current_values'  => 'string[]',
			'current_file_id' => 'integer?',
			'changed'         => 'boolean',
			'restore'         => 'string'
		))
	);

}

// The hash of the record as it is stored now, null when it keeps no
// revisions.
function api_form_revision_current_hash($id) {

	$snapshot = pg_record_revision_snapshot($id);

	return $snapshot ? $snapshot['hash'] : null;

}

// One revision of the record in the address, with its user name, or a 404.
function api_form_revision_or_fail($row, $no) {

	$revision = pg_record_revision_get($row['id'], $no);

	if (!$revision) {

		api_fail_not_found(lang('Revision'));

	}

	$revision['values_hash'] = (string)api_value("SELECT values_hash FROM record_revisions
		WHERE form_id = '" . (int)$row['id'] . "' AND revision_no = '" . (int)$revision['revision_no'] . "' LIMIT 1");

	$revision['user_username'] = ((int)$revision['user_id'] > 0)
		? (string)api_value("SELECT user_username FROM user WHERE user_id = '" . (int)$revision['user_id'] . "' LIMIT 1")
		: '';

	return $revision;

}

// The History section of a collection item, newest first.
function api_form_submission_revisions($params) {

	api_form_submission_revisions_for(api_current_app()['owner'], $params);

}

// api_form_submission_revisions() for one owner: the calling application's, or the person
// Pinegrap AI reads for, who has no application.
function api_form_submission_revisions_for($owner, $params) {

	$row = api_form_submission_owned($params['id'], $params['submission_id'], $owner);

	api_form_revisions_ready($row);

	$limit = (int)$params['limit'];

	$before = 0;

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$before = (int)$cursor['i'];

	}

	$rows = pg_record_revisions_list($row['id'], $limit + 1, $before);

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_cursor_encode((int)$last['revision_no'], (int)$last['revision_no']);

	}

	$hash = api_form_revision_current_hash($row['id']);

	$out = array();

	foreach ($rows as $revision) {

		$out[] = api_form_revision_present($revision, $hash);

	}

	api_ok_list($out, $limit, $next);

}

// One revision compared with the record, as the History section's Compare
// shows it.
function api_form_submission_revision_get($params) {

	api_form_submission_revision_get_for(api_current_app()['owner'], $params);

}

// api_form_submission_revision_get() for one owner: the calling application's, or the person
// Pinegrap AI reads for, who has no application.
function api_form_submission_revision_get_for($owner, $params) {

	$row = api_form_submission_owned($params['id'], $params['submission_id'], $owner);

	api_form_revisions_ready($row);

	$revision = api_form_revision_or_fail($row, $params['no']);

	$values = pg_record_revision_decode($revision['values_json']);

	$names = pg_record_revision_file_names(array($values));

	$out = api_form_revision_present($revision, api_form_revision_current_hash($row['id']));

	$out['values'] = api_form_revision_values_present(
		pg_record_revision_form_fields($row['page_id']),
		$values,
		pg_record_revision_current_values($row['id']),
		array_keys($names));

	api_ok($out);

}

// What a restore answers with: the record as it is now, the revision it was
// put back to, the revision the restore was recorded as, and what happened
// to each field that differed.
function api_form_revision_restore_schema() {

	return array(
		'submission'    => 'FormSubmission',
		'restored_from' => 'integer',
		'revision_no'   => 'integer?',
		'changed'       => 'boolean',
		'fields'        => array(array(
			'field_id' => 'integer',
			'name'     => 'string',
			'restore'  => 'string'
		))
	);

}

// Puts a revision of a collection item back, as loading it from the History
// section and saving does: the revision's answers and its files that still
// exist are written, a signature and a deleted file stay as they are, the
// address name follows the restored title, and the save is recorded as a
// revision with the source restore. Whether the record is complete stays.
function api_form_submission_revision_restore($params) {

	$app = api_current_app();

	$row = api_form_submission_owned($params['id'], $params['submission_id'], $app['owner']);

	api_form_revisions_ready($row);

	$revision = api_form_revision_or_fail($row, $params['no']);

	$id = (int)$row['id'];

	$values = pg_record_revision_decode($revision['values_json']);

	$names = pg_record_revision_file_names(array($values));

	$fields = array();

	foreach (api_form_revision_values_present(pg_record_revision_form_fields($row['page_id']), $values, pg_record_revision_current_values($id), array_keys($names)) as $field) {

		if ($field['restore'] !== 'unchanged') {

			$fields[] = array('field_id' => $field['field_id'], 'name' => $field['name'], 'restore' => $field['restore']);

		}

	}

	// The record already holds this revision: nothing is written or recorded.
	$changed = ((string)$revision['values_hash'] !== (string)api_form_revision_current_hash($id));

	api_dry_run_stop('restored', 'form_submission', array(
		'id'            => $id,
		'restored_from' => (int)$revision['revision_no'],
		'changed'       => $changed,
		'fields'        => $fields
	));

	$revision_no = 0;

	if ($changed) {

		$revision_before = pg_record_revision_before($id);

		pg_record_revision_restore_values($id, $row['page_id'], $revision);

		api_exec("UPDATE forms SET last_modified_user_id = '" . (int)$app['owner']['id'] . "', last_modified_timestamp = UNIX_TIMESTAMP() WHERE id = '" . $id . "' LIMIT 1");

		if (check_if_pretty_urls_are_enabled($row['page_id'])) {

			update_submitted_form_address_name($id);

		}

		$revision_no = pg_record_revision_after($id, $revision_before, 'restore', (int)$app['owner']['id']);

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_app_saves.php');
		pg_form_app_saved($id, (string)$row['reference_code'], $app['name']);

		log_activity(lang(array(
			'string' => 'Revision {var:1} of the submitted form ({var:2}) was restored through the API by the application {var:3} (key {var:4}).',
			'vars'   => array((int)$revision['revision_no'], (string)$row['reference_code'], $app['name'], $app['api_key'])
		)), $app['owner']['username']);

	}

	$row = api_form_submission_owned($params['id'], $id, $app['owner']);

	// The record's texts changed, as by an update: they go to the languages
	// that translate on save.
	if ($changed && !empty($row['complete'])) {

		pg_tr_records_saved($row['page_id'], (int)$app['owner']['id']);

	}

	$current = api_form_submission_values(array($id));

	api_ok(array(
		'submission'    => api_form_submission_present($row, api_form_submission_values_out($row, isset($current[$id]) ? $current[$id] : array(), true, $app['owner'])),
		'restored_from' => (int)$revision['revision_no'],
		'revision_no'   => ($revision_no > 0) ? (int)$revision_no : null,
		'changed'       => $changed,
		'fields'        => $fields
	));

}

// The fields of one form, on their own: what a client reads before it sends
// a submission. The same field objects GET /forms/{id} carries, one page.
function api_form_fields($params) {

	api_form_fields_for(api_current_app()['owner'], $params);

}

// api_form_fields() for one owner: the calling application's, or the person
// Pinegrap AI reads for, who has no application.
function api_form_fields_for($owner, $params) {

	$id = (int)$params['id'];

	$reach = api_form_owner_filter($owner, 'form_fields.page_id');

	$exists = api_row("SELECT form_fields.page_id FROM form_fields
		WHERE form_fields.page_id = '" . $id . "'" . (($reach !== '') ? " AND " . $reach : '') . "
		LIMIT 1");

	if ($exists === null) {

		api_fail_not_found(lang('Form'));

	}

	$fields = api_form_fields_present($id);

	api_ok_list($fields, max(1, count($fields)), null);

}

// The field types an answer cannot be sent for: a file is uploaded and a
// signature is drawn, neither is a string an integration can make up.
function api_form_unsendable_field_types() {

	return array('file upload', 'signature');

}

// The option values each choice field of a form takes, field id => list:
// the options drawn for it (form_field_options), except a collection's
// reference, product or page field, which offers the records, products or
// pages of its kind instead (api_form_kind_choices()): the newest, and an
// older one $items, the {name, value} objects sent, name.
function api_form_answer_choices($page_id, $fields, $items = array()) {

	$choices = array();

	foreach (api_rows("SELECT form_field_id, value FROM form_field_options WHERE page_id = '" . (int)$page_id . "' ORDER BY sort_order ASC, id ASC") as $option) {

		$choices[(int)$option['form_field_id']][] = (string)$option['value'];

	}

	$kinds = function_exists('pg_coll_field_kinds') ? pg_coll_field_kinds((int)$page_id) : array();

	return api_form_kind_choices($choices, $fields, $kinds, 'pg_coll_choices_asked', api_form_sent_values($items, $fields));

}

// The values sent for each field, field id => list, as they came: what is no
// {name, value} object is refused later (api_form_submission_answers()). Pure.
function api_form_sent_values($items, $fields) {

	$sent = array();

	foreach ((array)$items as $item) {

		if (!api_form_value_item_ok($item) || !isset($item['value'])) {

			continue;

		}

		foreach ($fields as $field) {

			if ((string)$field['name'] === trim((string)$item['name'])) {

				$sent[(int)$field['id']][] = (string)$item['value'];

			}

		}

	}

	return $sent;

}

// $choices with the choice fields that have a reference, product or page kind
// offering what their kind offers, as the site form and the submission
// screens draw them (pg_cf_reference_choices_for()): the keys of
// $options_of($kind, the field's values in $sent) as strings (a record's
// reference code, a product id, a page id). A kind whose list is null (a
// reference whose form is gone) keeps the drawn options. Pure: $kinds is
// pg_coll_field_kinds(), $options_of pg_coll_choices_asked(), $sent
// api_form_sent_values().
function api_form_kind_choices($choices, $fields, $kinds, $options_of, $sent = array()) {

	foreach ($fields as $field) {

		$key = (int)$field['id'];

		if (!isset($kinds[$key]) || !pg_cf_type_has_options((string)$field['type']) || !in_array($kinds[$key]['kind'], array('reference', 'product', 'page'), true)) {

			continue;

		}

		$options = call_user_func($options_of, $kinds[$key], isset($sent[$key]) ? $sent[$key] : array());

		if (is_array($options)) {

			$choices[$key] = array_map('strval', array_keys($options));

		}

	}

	return $choices;

}

// The answers of an update held to what a collection field's kind takes, as
// the Edit Submitted Form screen holds them (pg_coll_check_field()): a
// number is stored as pg_coll_number_value() writes it, a duration as
// pg_duration_read() does, a reference, product or page names one of what its kind offers ($options_of($kind, the answer),
// null when its form is gone: not checked), in a text box too. An empty answer passes.
// Returns the answers, or the refusal as a string. The create holds them in
// the same check through its live form. Pure: $kinds is pg_coll_field_kinds(),
// $options_of pg_coll_choices_asked().
function api_form_kind_answers($answers, $fields, $kinds, $options_of) {

	foreach ($fields as $field) {

		$key = (int)$field['id'];

		if (!array_key_exists($key, $answers) || !isset($kinds[$key])) {

			continue;

		}

		$kind = $kinds[$key]['kind'];

		$label = ((string)$field['label'] !== '') ? (string)$field['label'] : (string)$field['name'];

		if ($kind === 'number') {

			$number = pg_coll_number_value(is_array($answers[$key]) ? '' : (string)$answers[$key]);

			if ($number === null) {

				return lang(array('string' => 'Please enter a number for {var:1}', 'vars' => $label));

			}

			$answers[$key] = $number;

		} elseif (pg_duration_unit($kind) !== '') {

			$refusal = pg_duration_answer_refusal($kinds, $key, $answers[$key], $label);

			if ($refusal !== '') {

				return $refusal;

			}

			$answers[$key] = pg_duration_answer($kinds, $key, $answers[$key]);

		} elseif (in_array($kind, array('reference', 'product', 'page'), true)) {

			$options = call_user_func($options_of, $kinds[$key], $answers[$key]);

			if (is_array($options) && !pg_coll_reference_ok($answers[$key], $options)) {

				return lang(array('string' => 'Please choose one of the listed items for {var:1}', 'vars' => $label));

			}

		}

	}

	return $answers;

}

// Why an update cannot leave a record as it asks, '' when it can: a record
// complete after the update keeps every required field filled, as the Edit
// Submitted Form screen's save does. A required answer sent empty (a text
// left blank, every choice taken off) is refused; and when the update
// completes a record saved for later ($filled given), a required field
// neither sent nor stored is refused too, as the screen's Complete button
// refuses it. Pure.
//
// $fields    field rows (id, name, label, type, required)
// $answers   api_form_submission_answers()'s typed answers
// $uploads   field id => file id (null empties it) for each upload answered
// $complete  the record is complete after the update
// $filled    field id => true for each field the record stores a value or a
//            file for, null when the record was complete already
function api_form_update_required_refusal($fields, $answers, $uploads, $complete, $filled) {

	if (!$complete) {

		return '';

	}

	foreach ($fields as $field) {

		if (empty($field['required'])) {

			continue;

		}

		$key = (int)$field['id'];

		if (array_key_exists($key, $answers)) {

			$given = is_array($answers[$key]) ? (count($answers[$key]) > 0) : ((string)$answers[$key] !== '');

		} elseif (array_key_exists($key, $uploads)) {

			$given = ($uploads[$key] !== null);

		} else {

			$given = ($filled === null) || isset($filled[$key]);

		}

		if (!$given) {

			return lang(array('string' => '{var:1} is required.', 'vars' => ((string)$field['label'] !== '') ? (string)$field['label'] : (string)$field['name']));

		}

	}

	return '';

}

// The values the address name of a record comes from after an update, field
// id => text: each Title field (rss_field title) and slug field (kind slug)
// as sent in $answers, else as $stored keeps it ('' for none); null when the
// update sends none of them, so its address does not change. Pure.
//
// $kinds   pg_coll_field_kinds() of the form
// $stored  field id => the record's stored value of that field
function api_form_update_address_values($fields, $kinds, $answers, $stored) {

	$values = array();

	$sent = false;

	foreach ($fields as $field) {

		$key = (int)$field['id'];

		$is_slug = isset($kinds[$key]['kind']) && ($kinds[$key]['kind'] === 'slug');

		if (((string)$field['rss_field'] !== 'title') && !$is_slug) {

			continue;

		}

		if (array_key_exists($key, $answers)) {

			$sent = true;

			$values[$key] = is_array($answers[$key]) ? '' : (string)$answers[$key];

		} else {

			$values[$key] = isset($stored[$key]) ? (string)$stored[$key] : '';

		}

	}

	return $sent ? $values : null;

}

// Why an update cannot rename the record as its answers ask, '' when it can:
// on a form with pretty URLs, a Title whose address name another record of
// the form uses is refused, with the check the Edit Submitted Form screen
// and the create make (pg_submitted_form_check_field()); without it the
// record took a numbered address in silence.
//
// $row      the record (id, page_id)
// $fields   pg_submitted_form_fields() of its form
// $answers  the update's typed answers, field id => value
function api_form_update_address_refusal($row, $fields, $answers) {

	require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

	$page_id = (int)$row['page_id'];

	$kinds = function_exists('pg_coll_field_kinds') ? pg_coll_field_kinds($page_id) : array();

	$stored = array();

	foreach ($fields as $field) {

		$key = (int)$field['id'];

		if (((string)$field['rss_field'] === 'title') || (isset($kinds[$key]['kind']) && ($kinds[$key]['kind'] === 'slug'))) {

			$values = pg_submitted_form_stored_values((int)$row['id'], $key);

			$stored[$key] = $values ? $values[0] : '';

		}

	}

	$values = api_form_update_address_values($fields, $kinds, $answers, $stored);

	if (($values === null) || !check_if_pretty_urls_are_enabled($page_id)) {

		return '';

	}

	include_once(PG_FUNCTIONS_DIR . '/liveform.class.php');

	$liveform = new liveform('api_form_submission_update', $page_id);

	$liveform->remove_form();

	foreach ($values as $field_id => $value) {

		$liveform->assign_field_value($field_id, $value);

	}

	foreach ($fields as $field) {

		if ((string)$field['rss_field'] === 'title') {

			pg_submitted_form_check_field($liveform, $field, $page_id, true, (int)$row['id']);

		}

	}

	$errors = $liveform->field_error_texts();

	$liveform->remove_form();

	return $errors ? (string)current($errors) : '';

}

// Whether a field takes several answers: a check box group, or a pick list
// that lets more than one choice be picked.
function api_form_field_takes_many($field) {

	return ($field['type'] === 'check box')
		|| (($field['type'] === 'pick list') && ((int)$field['multiple'] === 1));

}

// The longest answer a field takes, in characters: a rich text answer is HTML
// and takes api_form_html_max_length(), any other 10000.
function api_form_answer_max_length($field) {

	return api_form_field_is_rich_text($field) ? api_form_html_max_length() : 10000;

}

// The site's own addresses, which a rich text answer folds back to {path}:
// the absolute address of the site path under the configured scheme and the
// other one, and the site path itself.
function api_form_site() {

	$host = defined('HOSTNAME_SETTING') ? (string)HOSTNAME_SETTING : '';

	$path = defined('PATH') ? (string)PATH : '/';

	$bases = array();

	if ($host !== '') {

		$bases[] = (defined('URL_SCHEME') ? URL_SCHEME : 'https://') . $host . $path;
		$bases[] = 'https://' . $host . $path;
		$bases[] = 'http://' . $host . $path;

	}

	return array('bases' => array_values(array_unique($bases)), 'path' => $path);

}

// A rich text answer as the site stores it: reduced by the sanitiser a
// visitor's answer goes through (the visitor profile, as custom_form.php
// does), then every link and image on the site's own address written with the
// {path} placeholder, so the record keeps working when the site moves. Pure:
// $site is api_form_site(). $removed is filled with what the sanitiser took
// out (pg_sanitize_rich_text()).
function api_form_html_answer_in($html, $site, &$removed = null) {

	$html = pg_sanitize_rich_text((string)$html, 'visitor', $removed);

	foreach ($site['bases'] as $base) {

		$html = str_replace(array('href="' . $base, 'src="' . $base), array('href="{path}', 'src="{path}'), $html);

	}

	return prepare_rich_text_editor_content_for_input($html, $site['path']);

}

// One answer to one field, checked and made ready to store: array('value' =>
// the string to store), or the refusal as a string. The length of the sent
// text (api_form_answer_max_length()), a choice field's option values, an
// e-mail address, a date, a time or a date and time by the checks of the
// Add Submitted Form screen (validate_email_address(), validate_date(),
// validate_time(), validate_date_and_time()), and a rich text answer through
// api_form_html_answer_in(). Pure apart from reading the site's addresses
// when $site is null.
//
// $removed  set to what the rich text filter took out of the answer
//           (pg_sanitize_rich_text()), null for any other field
function api_form_answer_check($field, $value, $choices, $site = null, &$removed = null) {

	$removed = null;

	$name = (string)$field['name'];

	$value = trim(str_replace("\r\n", "\n", (string)$value));

	if ($field['type'] === 'email address') {

		$value = pg_email_one_spelling($value);

	}

	$max = api_form_answer_max_length($field);

	if (mb_strlen($value) > $max) {

		return lang(array('string' => 'The answer to {var:1} is longer than the {var:2} characters accepted.', 'vars' => array($name, $max)));

	}

	if (($value !== '') && pg_cf_type_has_options($field['type']) && !in_array($value, (array)$choices, true)) {

		return lang(array('string' => 'The answer to {var:1} is not one of the choices the field offers.', 'vars' => $name));

	}

	$refusal = ($value === '') ? '' : api_form_answer_format_refusal($field, $value);

	if ($refusal !== '') {

		return $refusal;

	}

	if (($value !== '') && api_form_field_is_rich_text($field)) {

		$value = trim(api_form_html_answer_in($value, ($site === null) ? api_form_site() : $site, $removed));

	}

	return array('value' => $value);

}

// The refusal of a filled answer that is not what its field's type takes:
// an e-mail address, a date, a time, a date and time, the video of a video
// field; '' when it is, or when the type takes any text. Reads the rules of
// a text box whose row does not carry them.
function api_form_answer_format_refusal($field, $value) {

	$name = (string)$field['name'];

	switch ($field['type']) {

		case 'email address':

			return validate_email_address($value) ? '' : lang(array('string' => 'The answer to {var:1} is not an e-mail address.', 'vars' => $name));

		case 'date':

			return validate_date($value) ? '' : lang(array('string' => 'The answer to {var:1} is not a date: send it as YYYY-MM-DD.', 'vars' => $name));

		case 'time':

			return validate_time($value) ? '' : lang(array('string' => 'The answer to {var:1} is not a time: send it as HH:MM.', 'vars' => $name));

		case 'date and time':

			return validate_date_and_time($value) ? '' : lang(array('string' => 'The answer to {var:1} is not a date and time: send it as YYYY-MM-DD HH:MM.', 'vars' => $name));

		case 'text box':

			return pg_cf_video_refused($field, $value) ? lang(array('string' => 'The answer to {var:1} is not the address of a video of these services: {var:2}.', 'vars' => array($name, implode(', ', array_keys(pg_video_services()))))) : '';

	}

	return '';

}

// The answers sent to a new submission or to an update, keyed by field id,
// from the {name, value} objects sent: a string per field, a list for a field
// that takes several (its name sent once per choice; a list with nothing in
// it when only an empty value was sent). Returns the refusal as a string
// instead when one is not acceptable. The create and the update both check
// through it, so the two take the same answers. Pure: the fields and their
// choices are given.
//
// $fields   field rows (id, name, type, multiple, wysiwyg), in form order
// $choices  field id => the option values the field offers
// $site     the site's addresses for a rich text answer (api_form_site());
//           read from the site when not given
//
// $uploads  filled with field id => file id for each upload field answered
//           with file_id (api_form_upload_answer()); the typed answers leave
//           them out
// $removed  filled with what the rich text filter took out, one entry per
//           field it took something from (api_form_removed_entry())
function api_form_submission_answers($items, $fields, $choices, $site = null, &$uploads = null, &$removed = null) {

	$uploads = array();

	$removed = array();

	$by_name = array();

	foreach ($fields as $field) {

		$name = (string)$field['name'];

		if (($name !== '') && !isset($by_name[$name])) {

			$by_name[$name] = $field;

		}

	}

	$answers = array();

	foreach ((array)$items as $item) {

		if (!api_form_value_item_ok($item)) {

			return lang('Each value must be an object of {name, value}, or {name, file_id} for a file upload field.');

		}

		$name = trim((string)$item['name']);

		if (!isset($by_name[$name])) {

			return lang(array('string' => 'This form has no field called {var:1}.', 'vars' => mb_substr($name, 0, 60)));

		}

		$field = $by_name[$name];

		$key = (int)$field['id'];

		if (api_form_item_is_upload($field, $item)) {

			$upload = api_form_upload_answer($field, $item);

			if (is_string($upload)) {

				return $upload;

			}

			if (array_key_exists($key, $uploads)) {

				return lang(array('string' => 'The field {var:1} takes one answer and was sent more than once.', 'vars' => $name));

			}

			$uploads[$key] = $upload['file_id'];

			continue;

		}

		$value = api_form_answer_check($field, isset($item['value']) ? (string)$item['value'] : '', isset($choices[$key]) ? $choices[$key] : array(), $site, $report);

		if (is_string($value)) {

			return $value;

		}

		$value = $value['value'];

		$entry = api_form_removed_entry($name, $report);

		if ($entry !== null) {

			$removed[] = $entry;

		}

		if (api_form_field_takes_many($field)) {

			if (!isset($answers[$key])) { $answers[$key] = array(); }

			if ($value !== '') { $answers[$key][] = $value; }

			continue;

		}

		if (isset($answers[$key])) {

			return lang(array('string' => 'The field {var:1} takes one answer and was sent more than once.', 'vars' => $name));

		}

		$answers[$key] = $value;

	}

	return $answers;

}

// One entry of a write's removed list: what the rich text filter took out of
// a field's answer, as {field, tags, attributes, images} with each tag and
// attribute named once with its count, never the removed text; null when it
// took nothing. Pure: $report is pg_sanitize_rich_text()'s.
function api_form_removed_entry($name, $report) {

	if (!is_array($report)) {

		return null;

	}

	$entry = array('field' => (string)$name, 'tags' => array(), 'attributes' => array(), 'images' => isset($report['images']) ? (int)$report['images'] : 0);

	foreach (array('tags', 'attributes') as $kind) {

		foreach ((isset($report[$kind]) ? (array)$report[$kind] : array()) as $item => $count) {

			$entry[$kind][] = array('name' => (string)$item, 'count' => (int)$count);

		}

	}

	return ($entry['tags'] || $entry['attributes'] || ($entry['images'] > 0)) ? $entry : null;

}

// The form_data rows an answer is stored as, as the submission screens'
// save writes them (pg_submitted_form_save_value()): one row per choice of a
// field that takes several, one empty row for an emptied field; a date, a
// date and time or a time keeps its type and is stored the way the screen
// stores it (prepare_form_data_for_input()), a rich text area is typed html.
// Pure apart from the site's date order for a date not sent as YYYY-MM-DD.
//
// $answer  api_form_submission_answers()'s answer to the field: a string, or
//          a list for a field that takes several
function api_form_answer_rows($field, $answer) {

	$type = 'standard';

	if (in_array($field['type'], array('date', 'date and time', 'time'), true)) {

		$type = (string)$field['type'];

	} elseif (api_form_field_is_rich_text($field)) {

		$type = 'html';

	}

	$values = is_array($answer) ? array_values($answer) : array((string)$answer);

	if (!$values) {

		$values = array('');

	}

	$rows = array();

	foreach ($values as $value) {

		$rows[] = array('data' => (string)prepare_form_data_for_input((string)$value, $field['type']), 'name' => (string)$field['name'], 'type' => $type);

	}

	return $rows;

}

// Whether one sent value is an object of {name, value} or {name, file_id}:
// a name, a value that is one value or null, a file_id that is one value or
// null. Pure.
function api_form_value_item_ok($item) {

	if (!is_array($item) || !isset($item['name']) || !is_scalar($item['name'])) {

		return false;

	}

	foreach (array('value', 'file_id') as $key) {

		if (array_key_exists($key, $item) && !is_scalar($item[$key]) && ($item[$key] !== null)) {

			return false;

		}

	}

	return true;

}

// Whether a sent value goes through api_form_upload_answer(): any value of
// an upload or signature field, and a file_id sent to any field. Pure.
function api_form_item_is_upload($field, $item) {

	return in_array($field['type'], api_form_unsendable_field_types(), true)
		|| (array_key_exists('file_id', $item) && ($item['file_id'] !== null));

}

// One answer to a file upload field (pure): array('file_id' => the id of a
// file POST /files filed for the field, or null for no file), or the
// refusal: a value in place of the id, an id that is none, a file sent to a
// field that takes no file, and any answer to a signature field, which is
// drawn by a person.
function api_form_upload_answer($field, $item) {

	$name = (string)$field['name'];

	if ($field['type'] === 'signature') {

		return lang(array('string' => 'The field {var:1} takes a signature drawn by a person, which cannot be sent through the API.', 'vars' => $name));

	}

	if ($field['type'] !== 'file upload') {

		return lang(array('string' => 'The field {var:1} takes no file: send its answer as value.', 'vars' => $name));

	}

	if (isset($item['value']) && (trim((string)$item['value']) !== '')) {

		return lang(array('string' => 'The field {var:1} takes a file: send file_id, the id POST /files gave with form_id and field, in place of value.', 'vars' => $name));

	}

	if (!array_key_exists('file_id', $item) || ($item['file_id'] === null)) {

		return array('file_id' => null);

	}

	$file_id = $item['file_id'];

	if ((!is_int($file_id) && !(is_string($file_id) && ctype_digit($file_id))) || ((int)$file_id <= 0)) {

		return lang(array('string' => 'The file_id of {var:1} must be the id of a file.', 'vars' => $name));

	}

	return array('file_id' => (int)$file_id);

}

// The file a file_id names, with the records that name it: id, name,
// folder, attachment, user, records (form_id, form_field_id); null when
// there is no such file.
function api_form_upload_file($file_id) {

	$file = api_row("SELECT id, name, folder, attachment, user FROM files WHERE id = '" . (int)$file_id . "' LIMIT 1");

	if ($file === null) {

		return null;

	}

	$file['records'] = api_rows("SELECT form_id, form_field_id FROM form_data WHERE file_id = '" . (int)$file_id . "'");

	return $file;

}

// Why a file cannot answer an upload field, '' when it can (pure): it must
// be one POST /files filed for that field (in the field's upload folder,
// kept as an attachment as the screen's uploads are), named by no other
// record or field, and below the manager role the owner's own upload.
//
// $file     api_form_upload_file(), null when there is none
// $field    the upload field: id, name, upload_folder_id, kind (its
//           collection kind, 'image' for a picture field)
// $owner    the key's owner (id, role)
// $form_id  the record written, 0 for a new one
function api_form_upload_file_refusal($file, $field, $owner, $form_id) {

	$name = (string)$field['name'];

	if (!is_array($file) || ((int)$file['folder'] !== (int)$field['upload_folder_id']) || ((int)$file['attachment'] !== 1)) {

		return lang(array('string' => 'The file sent for {var:1} is not one uploaded for that field: upload it with POST /files with form_id and field first.', 'vars' => $name));

	}

	// Two upload fields may share a folder, so a file filed for one could
	// answer the other: a picture field still takes only a picture, as
	// POST /files holds a file filed for it.
	$is_image = (isset($field['kind']) ? (string)$field['kind'] : '') === 'image';

	api_forms_files_load();

	if ($is_image && function_exists('api_files_form_field_types')) {

		$types = api_files_form_field_types(true);

		if (!in_array(strtolower((string)pathinfo((string)$file['name'], PATHINFO_EXTENSION)), $types, true)) {

			return lang(array(
				'string' => 'The field {var:1} takes only these file types: {var:2}',
				'vars'   => array($name, implode(', ', $types))
			));

		}

	}

	if (((int)$owner['role'] > 2) && ((int)$file['user'] !== (int)$owner['id'])) {

		return lang(array('string' => 'The file sent for {var:1} was uploaded by someone else.', 'vars' => $name));

	}

	foreach ((array)$file['records'] as $record) {

		if (((int)$form_id <= 0) || ((int)$record['form_id'] !== (int)$form_id) || ((int)$record['form_field_id'] !== (int)$field['id'])) {

			return lang(array('string' => 'The file sent for {var:1} already belongs to another answer.', 'vars' => $name));

		}

	}

	return '';

}

// Checks every file sent (field id => file id) against its field and hands
// back what the screen's write takes in place of $_FILES: field id =>
// array(name, file_id). The first refusal is a 422 on values.
//
// $fields   the form's field rows (id, name, type, upload_folder_id)
// $kinds    pg_coll_field_kinds() of the form
function api_form_upload_files_check($uploads, $fields, $owner, $form_id, $kinds) {

	$given = array();

	foreach ($fields as $field) {

		$key = (int)$field['id'];

		if (!isset($uploads[$key]) || ($uploads[$key] === null)) {

			continue;

		}

		// A picture field takes only a picture (api_form_upload_file_refusal()).
		$field['kind'] = isset($kinds[$key]['kind']) ? (string)$kinds[$key]['kind'] : '';

		$file = api_form_upload_file($uploads[$key]);

		$refusal = api_form_upload_file_refusal($file, $field, $owner, $form_id);

		if ($refusal !== '') {

			api_fail_validation($refusal, 'values');

		}

		foreach ($given as $other) {

			if ($other['file_id'] === (int)$file['id']) {

				api_fail_validation(lang(array('string' => 'The file sent for {var:1} already belongs to another answer.', 'vars' => (string)$field['name'])), 'values');

			}

		}

		$given[$key] = array('name' => (string)$file['name'], 'file_id' => (int)$file['id']);

	}

	return $given;

}

// The address of a record's uploaded file, null for none: the site serves
// it by name, to the people who may see the record (get_file.php). $base is
// the site's address, read from the site when not given.
function api_form_value_file_url($file_name, $base = null) {

	if ((string)$file_name === '') {

		return null;

	}

	return (($base === null) ? URL_SCHEME . HOSTNAME_SETTING . PATH : (string)$base) . encode_url_path((string)$file_name);

}

// Whether a user row (user_id, user_role, user_manage_forms; null when there
// is no enabled user) may be named as a record's author: a member of staff
// who may work with forms, the rule the forms scope itself follows - a role
// below the user role, or the forms right. Pure.
function api_form_author_is_staff($user) {

	if (!is_array($user) || ((int)$user['user_id'] <= 0)) {

		return false;

	}

	// user_manage_forms is enum('no','yes'); '1' and 'true' are read as yes too,
	// as api_load_owner() reads the right, because some releases wrote them.
	return ((int)$user['user_role'] < 3)
		|| in_array(strtolower(trim((string)$user['user_manage_forms'])), array('yes', '1', 'true'), true);

}

// A new submission, as a member of staff makes one on the Add Submitted Form
// screen: through the same checks and the same write
// (includes/fn/submitted_form_writes.php), with the owner as the submitter.
// The answers are held in a live form for the length of the call, because the
// screen's checks and its value writer read them from one.
function api_form_submission_create($params) {

	$app = api_current_app();

	$id = (int)$params['id'];

	$reach = api_form_owner_filter($app['owner'], 'page.page_id');

	$form = api_row("SELECT page.page_id, page.page_name, custom_form_pages.form_name
		FROM page
		LEFT JOIN custom_form_pages ON custom_form_pages.page_id = page.page_id
		WHERE page.page_id = '" . $id . "' AND " . pg_form_page_sql('page') . (($reach !== '') ? " AND " . $reach : '') . "
		LIMIT 1");

	if ($form === null) {

		api_fail_not_found(lang('Form'));

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');
	include_once(PG_FUNCTIONS_DIR . '/liveform.class.php');

	$fields = pg_submitted_form_fields($id);

	$choices = api_form_answer_choices($id, $fields, isset($params['values']) ? $params['values'] : array());

	$uploads = array();

	$removed = array();

	$answers = api_form_submission_answers(isset($params['values']) ? $params['values'] : array(), $fields, $choices, null, $uploads, $removed);

	if (!is_array($answers)) {

		api_fail_validation($answers, 'values');

	}

	// A file answer is a file POST /files filed for that field; it reaches
	// the screen's write where the screen hands over $_FILES, by its id.
	$uploads = array_filter($uploads);

	$given = api_form_upload_files_check($uploads, $fields, $app['owner'], 0, function_exists('pg_coll_field_kinds') ? pg_coll_field_kinds($id) : array());

	// A rows field takes only codes of its child collection's records that
	// stand in no record's list: a new record takes over no record's rows.
	$field_names = array();

	foreach ($fields as $field) {

		$field_names[(int)$field['id']] = (string)$field['name'];

	}

	$refusal = api_form_rows_refusal($answers, $field_names, $id, 0, $app['owner']);

	if ($refusal !== '') {

		api_fail_validation($refusal, 'values');

	}

	$complete = array_key_exists('complete', $params) ? (bool)$params['complete'] : true;

	// The record's author: the owner of the key, or a member of staff named
	// by author_user_id (a byline shows forms.user_id as the submitter).
	$author_id = (int)$app['owner']['id'];

	if (isset($params['author_user_id']) && ((int)$params['author_user_id'] !== $author_id)) {

		$author = api_row("SELECT user_id, user_role, user_manage_forms FROM user
			WHERE user_id = '" . (int)$params['author_user_id'] . "'" . pg_user_enabled_sql() . "
			LIMIT 1");

		if (!api_form_author_is_staff($author)) {

			api_fail_validation(lang('The author must be an enabled member of staff who may work with forms.'), 'author_user_id');

		}

		$author_id = (int)$author['user_id'];

	}

	// The customer the record is made for: a contact the box "For the customer"
	// of Add a submission would offer the owner of the key. An owner without
	// the contacts right is answered as if the contact were not there; a key
	// that may not read customers asks nothing about one.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/submission_customer.php');

	$customer = null;

	if (isset($params['contact_id'])) {

		if (validate_contacts_access($app['owner'], true)) {

			api_require_scope('customers:read');

		}

		$named = pg_submission_customer_named($app['owner'], (int)$params['contact_id'], $fields, $answers);

		if ($named['error'] !== '') {

			api_fail_validation($named['error'], 'contact_id');

		}

		$customer = $named['customer'];

	}

	$pretty_urls = check_if_pretty_urls_are_enabled($id);

	// The forms scope is held by roles below the user role and by a user with
	// the forms right, and the row rule above has checked the folder: the
	// people the screen shows the office use only fields to.
	$office_use_only_access = true;

	$liveform = new liveform('api_form_submission', $id);

	$liveform->remove_form();

	foreach ($answers as $field_id => $value) {

		$liveform->assign_field_value($field_id, $value);

	}

	// A number of the API has the point as its decimal mark on every site.
	foreach ($fields as $i => $field) {

		$fields[$i]['number_read'] = true;

	}

	pg_submitted_form_create_check($liveform, $fields, $id, $complete, $office_use_only_access, $pretty_urls, $given);

	$errors = $liveform->field_error_texts();

	if ($errors) {

		$liveform->remove_form();

		$field_id = key($errors);

		$message = (string)current($errors);

		foreach ($fields as $field) {

			if (((string)$field['id'] === (string)$field_id) && ($message === '')) {

				$message = lang(array('string' => '{var:1} is required.', 'vars' => (string)$field['name']));

			}

		}

		api_fail_validation($message, 'values');

	}

	api_dry_run_stop('created', 'form_submission', array('form_id' => $id, 'values' => count($answers) + count($given), 'complete' => $complete, 'removed' => $removed)
		+ (($customer !== null) ? array('contact_id' => $customer['contact_id']) : array()));

	$created = pg_submitted_form_create($liveform, $fields, $id, $complete, $author_id, $office_use_only_access, $pretty_urls, $given, !empty($params['send_notifications']), $customer);

	$liveform->remove_form();

	if ($created === false) {

		api_fail(500, 'server_error', lang('The submission could not be saved.'));

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_app_saves.php');
	pg_form_app_saved((int)$created['id'], (string)$created['reference_code'], $app['name']);

	if ($complete) {

		pg_cf_quiz_rescore($created['id']);

	}

	// The author is the submitter; the change is the key owner's.
	if ($author_id !== (int)$app['owner']['id']) {

		api_exec("UPDATE forms SET last_modified_user_id = '" . (int)$app['owner']['id'] . "' WHERE id = '" . (int)$created['id'] . "' LIMIT 1");

	}

	$form_name = ((string)$form['form_name'] !== '') ? (string)$form['form_name'] : (string)$form['page_name'];

	log_activity(lang(array(
		'string' => 'The submitted form ({var:1}) was created through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($created['reference_code'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	// A completed record tells whoever listens, as a visitor's submission
	// does; a record saved for later is not an enquiry yet.
	if ($complete) {

		pg_announce('form.submitted', array(
			'id'             => (int)$created['id'],
			'form_id'        => $id,
			'form_name'      => $form_name,
			'reference_code' => $created['reference_code'],
			'contact_id'     => ($created['contact_id'] > 0) ? $created['contact_id'] : null,
			'source'         => 'api'
		), pg_submission_customer_announce_options($created['contact_id']));

		// A key with forms:write over this form: the record's texts go to
		// the languages that translate on save.
		pg_tr_records_saved($id, (int)$app['owner']['id']);

	}

	$row = api_form_submission_owned($id, $created['id'], $app['owner']);

	$values = api_form_submission_values(array($created['id']));

	$out = api_form_submission_present($row, api_form_submission_values_out($row, isset($values[(int)$created['id']]) ? $values[(int)$created['id']] : array(), true, $app['owner']));

	// What the rich text filter took out of the answers sent.
	$out['removed'] = $removed;

	// Only an update replaces an answer or takes a sender off.
	$out['replaced'] = array();

	$out += api_form_sender_left_present(null, false);

	$out['sender_given'] = false;

	api_ok($out, 201);

}

// Whether the account that sent a record left it with this write, the part it
// failed at (nothing was moved then) and what became of its fee order. Pure.
function api_form_sender_left_present($left, $may_id) {

	return array(
		'sender_removed' => ($left !== null) && ($left['state'] === 'moved'),
		'sender_failed'  => (($left !== null) && ($left['failed'] !== '')) ? $left['failed'] : null,
		'fee_order'      => (($left !== null) && ($left['fee'] !== null)) ? pg_form_fee_delete_api($left['fee'], $may_id) : null
	);

}

// Deleting a submission through the delete the submitted form screens share,
// with its files, signatures, views and comment thread.
function api_form_submission_delete($params) {

	$app = api_current_app();

	$row = api_form_submission_owned($params['id'], $params['submission_id'], $app['owner']);

	$id = (int)$row['id'];

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_fee_delete.php');

	// The order's id is for a key that may read orders.
	$may_id = api_has_scope(api_current_scopes(), 'orders:read');

	if (api_dry_run_requested()) {

		$fees = pg_form_fee_delete_read(array($id));

		api_dry_run_stop('deleted', 'form_submission', array('id' => $id, 'form_id' => (int)$row['page_id'], 'fee_order' => pg_form_fee_delete_api(isset($fees[$id]) ? $fees[$id] : null, $may_id)));

	}

	$order_id = pg_form_payment_ready() ? (int)db_value("SELECT order_id FROM forms WHERE id = '" . $id . "'") : 0;

	if (pg_submitted_form_delete($id, array('service' => true, 'mail' => !empty($params['notify_customer']), 'user_id' => (int)$app['owner']['id'])) === false) {

		api_fail(500, 'server_error', lang('The submission could not be deleted.'));

	}

	log_activity(lang(array(
		'string' => 'The submitted form ({var:1}) was deleted through the API by the application {var:2} (key {var:3}).',
		'vars'   => array((string)$row['reference_code'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	// The record's own order; a row deleted with it may have ended one too.
	$fee_order = null;

	foreach (pg_form_fee_delete_results() as $result) {

		if (($order_id > 0) && ((int)$result['order_id'] === $order_id)) {

			$fee_order = pg_form_fee_delete_api($result, $may_id);

		}

	}

	api_ok(array('id' => $id, 'deleted' => true, 'fee_order' => $fee_order));

}

// What api_form_present() returns, declared for the OpenAPI document. fields,
// framework, is_collection and record_url_pattern are carried by the
// single-form endpoint only. name is the page's name, a DEFAULT
// NULL column that every create path writes, so not nullable
// (api_openapi_type_spec() says when a field is).
function api_form_schema() {

	return array(
		'id'                 => 'integer',
		'name'               => 'string',
		'url'                => 'string',
		'title'              => 'string',
		'field_count'        => 'integer',
		'takes_submissions'  => 'boolean',
		'submission_count'   => 'integer',
		'last_submission_at' => 'datetime?',
		'form_name'          => 'string',
		'form_page_ids'      => 'integer[]',
		'form_submission_count' => 'integer',
		'fields'             => 'FormField[]',
		'framework'          => 'string',
		'is_collection'      => 'boolean',
		'record_url_pattern' => 'string?'
	);

}

// What api_form_field_present() returns.
function api_form_field_schema() {

	return array(
		'id'              => 'integer',
		'name'            => 'string',
		'label'           => 'string',
		'type'            => 'string',
		'required'        => 'boolean',
		'sort_order'      => 'integer',
		'multiple'        => 'boolean',
		'office_use_only' => 'boolean',
		'contact_field'   => 'string',
		'default_value'   => 'string',
		'options'         => array(array(
			'id'       => 'integer',
			'label'    => 'string',
			'value'    => 'string',
			'selected' => 'boolean',
			'earlier_values' => 'string[]',
			'publishes' => 'boolean?'
		)),
		'rich_text'       => 'boolean',
		'html_allowed'    => 'FormHtmlAllowed?',
		'max_length'      => 'integer?',
		'kind'            => 'string?',
		'duration_unit'   => 'string?',
		'child_form_id'   => 'integer?',
		'format'          => 'string?',
		'kind_target'     => 'FormFieldKindTarget?',
		'upload'          => 'FormFieldUpload?',
		'help'            => 'string?',
		'role'            => 'string?',
		'writable'        => array(
			'create' => 'boolean',
			'update' => 'boolean'
		),
		'not_before'      => 'FormFieldNotBefore?',
		'asked'           => 'boolean'
	);

}

// The rule "Not before this field" of a date field.
function api_form_field_not_before_schema() {

	return array(
		'field'    => 'string',
		'same_day' => 'boolean'
	);

}

// What api_form_field_kind_target() returns.
function api_form_field_kind_target_schema() {

	return array(
		'form_id' => 'integer?',
		'name'    => 'string?',
		'answer'  => 'string'
	);

}

// What api_form_field_upload() returns.
function api_form_field_upload_schema() {

	return array(
		'types'      => 'string[]',
		'max_bytes'  => 'integer',
		'image_only' => 'boolean'
	);

}

// What api_form_html_allowed() returns.
function api_form_html_allowed_schema() {

	return array(
		'tags'             => 'string[]',
		'attributes'       => 'string[]',
		'tag_attributes'   => array(array(
			'tag'        => 'string',
			'attributes' => 'string[]'
		)),
		'style_properties' => 'string[]',
		'url_schemes'      => 'string[]',
		'image_hosts'      => 'string[]',
		'dropped_tags'     => 'string[]'
	);

}

// What api_form_submission_present() returns.
function api_form_submission_schema() {

	return array(
		'id'                => 'integer',
		'form_id'           => 'integer',
		'reference_code'    => 'string',
		'complete'          => 'boolean',
		'contact_id'        => 'integer?',
		'quiz_score'        => 'integer?',
		'submitted_at'      => 'datetime?',
		'submitted_at_unix' => 'integer',
		'updated_at'        => 'datetime?',
		'order_number'      => 'string?',
		'paid'              => 'boolean?',
		'fee_ended'         => 'string?',
		'made_by_order_id'      => 'integer?',
		'made_by_order_number'  => 'string?',
		'made_by_order_item_id' => 'integer?',
		'ticket_state'          => 'string?',
		'ticket_units_back'     => 'integer?',
		'ticket_units'          => 'integer?',
		'url'               => 'string?',
		'visible'           => 'boolean',
		'preview_url'       => 'string',
		'preview_kind'      => 'string',
		'answered'          => 'boolean',
		'seo_score'         => 'integer?',
		'like_count'        => 'integer',
		'values'            => array(array(
			'field_id' => 'integer',
			'name'     => 'string',
			'label'    => 'string?',
			'type'     => 'string?',
			'value'    => 'string',
			'file_id'  => 'integer?',
			'url'      => 'string?',
			'seconds'  => 'number?',
			'codes'    => 'string[]?',
			'rows'     => array(array(
				'id'             => 'integer',
				'reference_code' => 'string',
				'values'         => array(array(
					'field_id' => 'integer',
					'name'     => 'string',
					'label'    => 'string',
					'type'     => 'string',
					'value'    => 'string',
					'seconds'  => 'number?'
				))
			))
		))
	);

}

// The FormSubmission a create or an update answers with: the record, and
// what the rich text filter took out of the answers sent, one entry per field
// (api_form_removed_entry()), empty when nothing was; and the answers of
// somebody else an update replaced (api_form_replaced_present()), empty for a
// create; whether the update took the account that sent the record off it, the
// part that failed at, and what became of the account's fee order.
function api_form_submission_written_schema() {

	return api_form_submission_schema() + array(
		'removed' => array(array(
			'field'      => 'string',
			'tags'       => array(array('name' => 'string', 'count' => 'integer')),
			'attributes' => array(array('name' => 'string', 'count' => 'integer')),
			'images'     => 'integer'
		)),
		'replaced' => array(array(
			'field'       => 'string',
			'values'      => array('string'),
			'file_id'     => 'integer?',
			'user_id'     => 'integer?',
			'user'        => 'string?',
			'revision_no' => 'integer?'
		)),
		'sender_removed' => 'boolean',
		'sender_failed'  => 'string?',
		'fee_order'      => 'object?',
		'sender_given'   => 'boolean'
	);

}
