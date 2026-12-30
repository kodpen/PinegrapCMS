<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the fields a record's page, link previews, pictures and comments
 * take by their RSS element: those the page's visitors may read
 * (pg_form_list_view_search_fields()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// The code of a function, or of a whole file, without its line breaks.
function _record_texts_source($file, $function = '')
{
	$source = ($function === '')
		? (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file)
		: pg_test_function_source($function);
	return preg_replace('/\s+/', ' ', $source);
}

function test_record_share_image_reads_open_fields()
{
	$fields = array(
		array('id' => '11', 'type' => 'file upload', 'rss_field' => 'media', 'office_use_only' => '1'),
		array('id' => '12', 'type' => 'file upload', 'rss_field' => '', 'office_use_only' => '1'),
		array('id' => '13', 'type' => 'text box', 'rss_field' => 'media', 'office_use_only' => '0'),
	);
	$media = array(array('id' => 13, 'file_only' => false));

	pg_assert_same($media, pg_record_share_image_sources(0, $fields));
	pg_assert_same($media, pg_record_share_image_sources(11, $fields), 'the chosen media field is for office use only');
	pg_assert_same($media, pg_record_share_image_sources(12, $fields), 'the chosen file field is for office use only');
	pg_assert_true(pg_record_share_image_uses_default(12, array_slice($fields, 0, 2)));
}

function test_record_post_values_read_open_fields()
{
	$row = function ($rss, $data, $office) {
		return array('field_name' => $rss . $office, 'field_type' => 'text box', 'field_rss' => $rss, 'data' => $data, 'file_name' => '', 'field_office_use' => $office);
	};
	$rows = array(
		$row('title', 'Office title', '1'), $row('description', 'Office summary', '1'), $row('media', 'https://example.com/office.jpg', '1'),
		$row('title', 'Jane', '0'), $row('description', 'A summary', '0'), $row('media', 'https://example.com/jane.jpg', '0'),
	);

	pg_assert_same(array('post_title' => 'Jane', 'post_summary' => 'A summary', 'post_image' => 'https://example.com/jane.jpg'), pg_sw_entity_post_values($rows, array()));
	pg_assert_same(array('post_title' => '', 'post_summary' => '', 'post_image' => ''), pg_sw_entity_post_values(array_slice($rows, 0, 3), array()));
}

function test_record_comment_title_reads_open_fields()
{
	pg_assert_contains('form_fields.office_use_only', pg_comments_recent_titles_sql(array(5), array('subject')));

	$rows = array(
		array('name' => 'subject', 'rss_field' => '', 'office_use_only' => '1', 'data' => 'Office subject', 'type' => 'text box'),
		array('name' => 'office', 'rss_field' => 'title', 'office_use_only' => '1', 'data' => 'Office title', 'type' => 'text box'),
		array('name' => 'title', 'rss_field' => 'title', 'office_use_only' => '0', 'data' => 'Jane', 'type' => 'text box'),
	);
	pg_assert_same('Jane', pg_comments_recent_title(array('title_field' => 'subject'), $rows, '', 'People', ''));
	pg_assert_same('People', pg_comments_recent_title(array(), array_slice($rows, 0, 2), '', 'People', ''));
}

function test_record_draft_description_reads_open_fields()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_edit.php');

	$fields = array(
		array('rss_field' => 'description', 'office_use_only' => '1', 'value' => 'Office summary'),
		array('rss_field' => 'description', 'office_use_only' => '0', 'value' => 'A summary'),
	);
	pg_assert_same('A summary', pg_rec_edit_rss_text($fields, 'description'));
	pg_assert_same(null, pg_rec_edit_rss_text(array_slice($fields, 0, 1), 'description'));
}

// The reads: each asks for office_use_only and takes the open fields.
function test_record_text_reads_take_open_fields()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_push_panel.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_edit.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');

	foreach (array(
		array('includes/fn/core.php', 'get_submitted_form_title', 'pg_form_list_view_search_fields('),
		array('includes/fn/seo.php', 'pg_resolve_submitted_form_og_image', 'form_fields'),
		array('includes/fn/seo.php', 'pg_record_forms_sharing_default_image', 'form_fields'),
		array('includes/fn/seo.php', 'pg_record_schema_sections', 'pg_form_list_view_rss_fields('),
		array('includes/fn/activitypub_outbox.php', 'pg_ap_record_fields', 'pg_form_list_view_rss_fields('),
		array('includes/workspace/flow_records.php', 'ws_flow_records_items', 'pg_form_list_view_rss_fields('),
		array('includes/fn/site_push_panel.php', 'pg_site_push_pick_records', 'form_fields'),
		array('includes/fn/record_edit.php', 'pg_rec_edit_fields', 'form_fields'),
		array('includes/record_files.php', 'pg_record_file_anonymous_access', 'form_fields'),
		array('includes/fn/file_open.php', 'pg_file_open_attachment_shown', 'form_fields'),
	) as $read) {
		$source = _record_texts_source($read[0], $read[1]);
		pg_assert_contains('office_use_only', $source, $read[1]);
		pg_assert_contains($read[2], $source, $read[1]);
	}

	// Two reads of an Article: its description and its media.
	pg_assert_same(2, substr_count(_record_texts_source('includes/fn/activitypub_outbox.php', 'pg_ap_record_fields'), 'pg_form_list_view_rss_fields('));

	// The head of a record page.
	$head = _record_texts_source('get_page_content.php');
	pg_assert_contains("\$pg_record_text = pg_sw_submitted_form_rss_text(\$submitted_form['id']);", $head);
	pg_assert_false(strpos($head, "(form_fields.rss_field = 'title')") !== false);
	pg_assert_false(strpos($head, "(form_fields.rss_field = 'description')") !== false);
}

// The panel's own list of records names them as the panel does.
function test_record_title_for_the_panel()
{
	$source = _record_texts_source('includes/fn/designer_preview_render.php', 'pg_preview_as_record_search');
	pg_assert_contains('get_submitted_form_title($id, true)', $source);
}

// The media field's file opens with every view of the record only while
// visitors may read the field.
function test_record_media_file_opens_for_an_open_field()
{
	pg_assert_true(pg_record_file_media_open('media', '0'));
	pg_assert_false(pg_record_file_media_open('media', '1'));
	pg_assert_false(pg_record_file_media_open('', '0'));
	pg_assert_false(pg_record_file_media_open(null, null));
}

// The file of a publicly shown record, on a designed page and in a classic
// layout: the media field opens with the record; one for office use only
// opens only where the page prints it by name.
function test_record_media_file_for_office_use_opens_where_printed()
{
	$prints = array('type' => 'root', 'children' => array(array('type' => 'image', 'props' => array('_bindings' => array('src' => 'cover')))));
	$plain  = array('type' => 'root', 'children' => array());
	$cases = array(
		array('1', $plain, '<p>^^title^^</p>', false, 'office use only, not printed'),
		array('1', $prints, '<img src="^^cover^^">', true, 'office use only, printed by name'),
		array('0', $plain, '<p>^^title^^</p>', true, 'any other media field'),
	);

	foreach ($cases as $case) {
		$media = pg_record_file_media_open('media', $case[0]);
		pg_assert_same($case[3], pg_record_file_view_grants(array(
			'cfg'            => array('regionType' => 'form_item_view', 'custom_form_page_id' => 12, 'access_control' => 'public'),
			'tree'           => $case[1],
			'form_page_id'   => 12,
			'form_page_name' => 'articles',
			'identifiers'    => pg_record_file_field_identifiers('cover', 'Cover photo'),
			'listed'         => ($case[0] === '0'),
			'media'          => $media,
			'pages'          => array(array('binned' => false, 'draft' => false, 'viewable' => true)),
			'filters'        => 'pass',
		)), $case[4] . ', designed');
		pg_assert_same($case[3], pg_record_file_layout_prints($case[2], 'cover', $media), $case[4] . ', classic');
	}
}

// A record is filed in the search under the page of the classic list that
// shows it unless that list is open to visitors, as a designed list's is.
function test_classic_list_records_are_filed_by_the_list()
{
	$source = _record_texts_source('update_search_index.php');
	pg_assert_same(2, substr_count($source, '= pg_sw_search_index_folder('));
	pg_assert_false(strpos($source, "folder_id = '\$form_item_view_folder_id'") !== false);
}

// A record's address is made from a Title field visitors may read, or from
// the field made for addresses.
function test_record_address_reads_open_title_fields()
{
	$office = array('id' => 7, 'data' => 'Office title', 'kind' => '', 'rss' => 'title', 'office_use_only' => '1');
	$open   = array('id' => 8, 'data' => 'Jane', 'kind' => '', 'rss' => 'title', 'office_use_only' => '0');
	$slug   = array('id' => 9, 'data' => 'my-own', 'kind' => 'slug', 'rss' => '', 'office_use_only' => '1');

	pg_assert_same(array('id' => 8, 'data' => 'Jane'), pg_coll_address_field(array($office, $open)), 'the next Title field');
	pg_assert_same(null, pg_coll_address_field(array($office)), 'the record opens by its reference code');
	pg_assert_same('', pg_coll_address_source(array($office)));
	pg_assert_same('my-own', pg_coll_address_source(array($office, $open, $slug)), 'a slug field is picked for the address');

	pg_assert_true(pg_coll_address_stays('office-title', array($office, $open)), 'an address made earlier stays');
	pg_assert_true(pg_coll_address_stays('office-title', array($office)));
	pg_assert_false(pg_coll_address_stays('', array($office, $open)), 'a new record has none');
	pg_assert_false(pg_coll_address_stays('jane', array($open, $office)), 'the open Title field came first before too');
	pg_assert_false(pg_coll_address_stays('jane', array($open)));
	pg_assert_false(pg_coll_address_stays('old', array($office, $slug)), 'the slug field decides');
	pg_assert_false(pg_coll_address_stays('old', array()));
}

// Every place that reads the field an address is made from hands the rule
// what it needs.
function test_record_address_readers_carry_office_use()
{
	$writer = _record_texts_source('includes/fn/core.php', 'update_submitted_form_address_name');
	pg_assert_contains('form_fields.office_use_only', $writer);
	pg_assert_true(strpos($writer, 'pg_coll_address_stays($stored_name, $rows)') < strpos($writer, 'UPDATE forms SET address_name'), 'an earlier address stays');

	pg_assert_contains("'office_use_only' => \$row['office_use_only']", _record_texts_source('custom_form.php'));
	$screen = _record_texts_source('includes/forms/submitted_form_form.php');
	pg_assert_contains("'office_use_only' => \$row['office_use_only']", $screen);
	pg_assert_contains('!pg_coll_address_stays(', $screen);
}

function test_new_post_window_address_reads_open_title()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_new.php');

	$fields = array(
		array('id' => 7, 'rss_field' => 'title', 'control' => 'text', 'office_use_only' => '1'),
		array('id' => 8, 'rss_field' => 'title', 'control' => 'text', 'office_use_only' => '0'),
	);
	pg_assert_same('Jane', pg_rec_new_address_title($fields, array(7 => 'Office title', 8 => 'Jane')));
	pg_assert_same('', pg_rec_new_address_title($fields, array(7 => 'Office title')));
	pg_assert_same('Jane', pg_rec_new_address_title(array($fields[1]), array(8 => 'Jane')));
}

// The functions of a product file, name => source without comments; the code
// outside a function is under ''. A closure belongs to its function.
function _record_texts_parts($file)
{
	$parts = array();
	$name = '';
	$depth = $start = 0;
	$tokens = token_get_all((string)file_get_contents($file));

	foreach ($tokens as $i => $token) {
		$text = is_array($token) ? $token[1] : $token;

		if (is_array($token) && in_array($token[0], array(T_COMMENT, T_DOC_COMMENT), true)) {
			continue;
		}

		if (($name === '') && is_array($token) && ($token[0] === T_FUNCTION)) {
			$next = $tokens[$i + 2] ?? '';

			if (is_array($next) && ($next[0] === T_STRING)) {
				$name = $next[1];
				$start = $depth;
			}
		}

		$parts[$name] = ($parts[$name] ?? '') . $text;

		if (($text === '{') || ($text === '${')) {
			$depth++;
		} elseif ($text === '}') {
			$depth--;

			if (($name !== '') && ($depth === $start)) {
				$name = '';
			}
		}
	}

	return $parts;
}

// How often a source takes a field by its role without asking who may read
// it: neither the rule of the form list nor office_use_only beside the role.
function _record_texts_role_reads($source)
{
	if (preg_match('/pg_form_list_view_(search|rss)_fields\(/', $source)) {
		return 0;
	}

	$role = 'rss_field\b(?:\\\\?[\'"\])]|\s|\?\?\s*\'\')*';
	$found = 0;

	preg_match_all('/' . $role . '(?:[!=]==?|=|<>|\bIN\s*\()\s*\(?\s*(?:\\\\?[\'"][a-z]|\$)'
		. '|(?:in_array|switch)\s*\((?:\([a-z]+\))?\s*\$[^,;{]*?rss_field'
		. '|\[\s*(?:\([a-z]+\))?\s*\$\w+\[\'rss_field\'\]\s*\]/i', $source, $reads, PREG_OFFSET_CAPTURE);

	foreach ($reads[0] as $read) {
		if (strpos(substr($source, max(0, $read[1] - 900), 1800), 'office_use_only') === false) {
			$found++;
		}
	}

	return $found;
}

// Any place that takes a record's field by its role (title, description,
// media, category, content) asks who may read the field. A new reader calls
// pg_form_list_view_rss_fields(); one for the panel is named here with why.
function test_every_reader_of_a_field_by_role_asks_who_may_read_it()
{
	$root = PG_FUNCTIONS_DIR . '/';
	$panel = 'read by staff';
	$setup = 'reads how the form is set up, never a value';
	$check = 'hands the values to pg_coll_address_field()';
	$allowed = array(
		'edit_field.php '                                                => array(2, $setup),
		'includes/api/resources/forms.php api_form_picture_folder_pick'  => array(2, $setup),
		'includes/api/resources/forms.php api_form_update_address_refusal' => array(2, $check),
		'includes/api/resources/forms.php api_form_update_address_values' => array(1, $check),
		'includes/fn/comment_list_edit.php pg_comment_subject_sql'       => array(1, $panel),
		'includes/fn/core.php check_if_pretty_urls_are_enabled'          => array(1, $setup),
		'includes/fn/custom_form.php pg_cf_address_sources'              => array(1, $setup),
		'includes/fn/custom_form.php pg_cf_with_role'                    => array(1, $setup),
		'includes/fn/not_found_log.php pg_not_found_log_item_named'      => array(1, $setup),
		'includes/fn/privacy_kept_threads.php pg_privacy_kept_answers'   => array(3, 'empties the values'),
		'includes/fn/record_content.php pg_rec_content_rows'             => array(1, $panel),
		'includes/fn/record_edit.php pg_rec_edit_title'                  => array(1, $panel),
		'includes/fn/record_import.php pg_record_import_check'           => array(1, $check),
		'includes/fn/record_new.php pg_rec_new_asked'                    => array(1, $panel),
		'includes/fn/record_site_link.php pg_rec_site_open_record_read'  => array(1, $panel),
		'includes/fn/seo.php pg_record_list_page_marks'                  => array(1, 'the field a list is filtered by, picked by its author'),
		'includes/fn/seo.php pg_record_media_field_ids'                  => array(1, 'its callers hand it the fields visitors may read'),
		'includes/fn/seo.php pg_visitor_label_content_rows'              => array(1, $setup),
		'includes/fn/visitor_records.php pg_visitor_records_read'        => array(1, $panel),
		'includes/panel/designer_clicks.php pg_designer_clicks_search'   => array(1, $panel),
		'includes/forms/submitted_form_form.php pg_submitted_form_check_field' => array(1, $check),
		'includes/visitors/content.php pg_visitors_content_search'       => array(1, 'searches the titles pg_visitor_records_read() shows, among the records the reader is told by name'),
	);
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $path) {
		$name = str_replace('\\', '/', substr($path->getPathname(), strlen($root)));

		if ((substr($name, -4) !== '.php') || preg_match('#^(vendor|data)/|/migrations/#', $name)
			|| (strpos((string)file_get_contents($path->getPathname()), 'rss_field') === false)
		) {
			continue;
		}

		foreach (_record_texts_parts($path->getPathname()) as $function => $source) {
			$count = _record_texts_role_reads($source);

			if ($count > 0) {
				$found[$name . ' ' . $function] = $count;
			}
		}
	}

	$known = array_map(function ($entry) {
		return $entry[0];
	}, $allowed);
	ksort($found);
	ksort($known);
	pg_assert_same($known, $found, 'a reader of a field by its role calls pg_form_list_view_rss_fields()');
}

// The guard sees each way a role is read, and is quiet once the rule is asked.
function test_role_reader_guard_sees_every_way()
{
	foreach (array(
		"\$sql = \"AND form_fields.rss_field = 'title'\";",
		"\$sql = 'AND rss_field = \\'media\\'';",
		"\$sql = \"rss_field IN ('title', 'media')\";",
		"if (\$field['rss_field'] === 'title') {}",
		"if ((string)(\$field['rss_field'] ?? '') == \$role) {}",
		"if (in_array(\$field['rss_field'], \$roles, true)) {}",
		"switch (\$field['rss_field']) {}",
		"\$by[\$field['rss_field']] = \$field;",
	) as $source) {
		pg_assert_same(1, _record_texts_role_reads($source), $source);
	}

	pg_assert_same(0, _record_texts_role_reads("AND (rss_field = 'title') AND (office_use_only = 0)"));
	pg_assert_same(0, _record_texts_role_reads("pg_form_list_view_rss_fields(\$rows, 'title')"));
	pg_assert_same(0, _record_texts_role_reads("SELECT name, rss_field FROM form_fields"));
}

// The cart and the express order take a record's title from the function, and
// its label from the field visitors may read; so does get_form_info().
function test_record_title_and_label_in_the_cart()
{
	foreach (array('get_shopping_cart.php', 'get_express_order.php') as $file) {
		pg_assert_contains('get_submitted_form_title(', _record_texts_source($file));
	}

	foreach (array('get_shopping_cart.php', 'get_express_order.php', 'includes/fn/content.php') as $file) {
		pg_assert_same(1, preg_match("/\\(rss_field = 'title'\\)\\s+AND \\(?office_use_only = 0/", _record_texts_source($file)), $file);
	}
}
