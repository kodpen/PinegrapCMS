<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for GET /forms/{id}/record-view (includes/api/resources/
 * form_record_view.php): the bound parts of a designed record view in drawn
 * order, their roles and widths, live_when from a Status and a date filter,
 * a form without a designed or public page, a submission's visible, and the
 * route as an MCP tool.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');

// A blog post's record view as the editor stores it: a kicker, the title as
// the page's h1, a summary, a cover in a 720 px column with a 16:9 ratio, the
// rich text body in a 680 px reading column, a "more posts" list and a
// placed component that must not count.
function api_form_record_view_test_tree()
{
	$content = function ($kind, $tag, $bindings, $extra = array()) {
		return array('type' => 'content', 'props' => array_merge(array('contentType' => $kind, 'tag' => $tag, '_bindings' => $bindings), $extra), 'children' => array());
	};

	return array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'p', '_bindings' => array('eo_visible_if' => 'record_not_found')), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'article'), 'children' => array(
			array('type' => 'semantic', 'props' => array('tag' => 'span', '_bindings' => array('text' => 'section')), 'children' => array()),
			$content('heading', 'h1', array('text' => 'title')),
			$content('paragraph', '', array('text' => 'summary')),
			$content('text', '', array('text' => 'publish_date')),
			array('type' => 'semantic', 'props' => array('tag' => 'figure', 'maxWidth' => '720'), 'children' => array(
				$content('image', '', array('src' => 'cover_image', 'alt' => 'title'), array('aspect' => '16:9')),
			)),
			array('type' => 'semantic', 'props' => array('tag' => 'div', 'maxWidth' => '680px'), 'children' => array(
				array('type' => 'semantic', 'props' => array('tag' => 'div', '_bindings' => array('text' => 'body')), 'children' => array()),
			)),
			array('type' => 'loop_area', 'props' => array('source' => 'form_record.files'), 'children' => array(
				$content('link', '', array('text' => 'title')),
			)),
			array('type' => 'shared_ref', 'props' => array('sharedId' => 4), 'children' => array()),
			$content('link', '', array('href' => '__edit_url')),
		)),
	));
}

function api_form_record_view_test_fields()
{
	$out = array();
	foreach (array('section', 'title', 'summary', 'publish_date', 'cover_image', 'body', 'status') as $name) {
		$out[$name] = $name;
	}
	return $out;
}

// The blog's live filters: Status is Published, a publication time is set
// and it has come.
function api_form_record_view_test_filters()
{
	return array(
		array('field' => 'status', 'operator' => 'is equal to', 'value' => 'Published', 'dynamic_value' => ''),
		array('field' => 'publish_date', 'operator' => 'is greater than or equal to', 'value' => '2000-01-01 00:00:00', 'dynamic_value' => ''),
		array('field' => 'publish_date', 'operator' => 'is less than or equal to', 'value' => '', 'dynamic_value' => 'current date and time'),
	);
}

// The parts come in drawn order, with the tag each is drawn as; what draws
// other records (a list with a source, a placed component) and standard
// tokens are left out.
function test_api_form_record_view_parts_in_drawn_order()
{
	$parts = api_form_view_parts(api_form_record_view_test_tree(), api_form_record_view_test_fields());

	pg_assert_same(array('section', 'title', 'summary', 'publish_date', 'cover_image', 'body'), array_map(function ($p) { return $p['field']; }, $parts), 'drawn order');
	pg_assert_same('h1', $parts[1]['element'], 'the title is the page\'s h1');
	pg_assert_same(1, $parts[1]['heading_level'], 'its level');
	pg_assert_same('p', $parts[2]['element'], 'a paragraph');
	pg_assert_same(null, $parts[2]['heading_level'], 'no level');
	pg_assert_same('img', $parts[4]['element'], 'the cover');
	pg_assert_same(array('width' => 720, 'ratio' => '16 / 9'), $parts[4]['picture'], 'the cover\'s column and ratio');
	pg_assert_same(null, $parts[1]['picture'], 'no picture on a heading');
	pg_assert_same(680, $parts[5]['px_width'], 'the body column');
}

// The body is the one rich text field the view binds; publish_date is the
// field live_when keeps from the future; the rest keep the form's roles.
function test_api_form_record_view_roles_and_body()
{
	$parts = api_form_view_parts(api_form_record_view_test_tree(), api_form_record_view_test_fields());
	$live  = api_form_live_when(api_form_record_view_test_filters());

	$frame = api_form_frame_parts($parts, array('title' => 'title', 'summary' => 'summary', 'cover_image' => 'cover'), array('body' => true), $live);

	$roles = array();
	foreach ($frame['parts'] as $part) {
		$roles[$part['field']] = $part['role'];
	}

	pg_assert_same(array('section' => null, 'title' => 'title', 'summary' => 'summary', 'publish_date' => 'publish_date', 'cover_image' => 'cover', 'body' => 'body'), $roles, 'roles');
	pg_assert_same(array('field' => 'body', 'width' => 680), $frame['body'], 'the body and its column');
	pg_assert_same(array('field', 'role', 'element', 'heading_level', 'picture'), array_keys($frame['parts'][0]), 'a part\'s keys');

	// Two rich text fields bound: the design does not say which is the body.
	$two = api_form_frame_parts($parts, array(), array('body' => true, 'summary' => true), array());
	pg_assert_same(null, $two['body'], 'no body when two rich fields are bound');
}

// A width only where the design states pixels.
function test_api_form_record_view_widths_only_in_pixels()
{
	pg_assert_same(720, api_form_px('720'), 'bare number');
	pg_assert_same(720, api_form_px('720px'), 'px');
	pg_assert_same(null, api_form_px('60%'), 'percent');
	pg_assert_same(null, api_form_px('40rem'), 'rem');
	pg_assert_same(null, api_form_px(''), 'nothing');
	pg_assert_same(null, api_form_node_px_width(array('cssClass' => 'col-lg-8')), 'a column class is no width');
	pg_assert_same('3 / 2', api_form_node_ratio(array('aspectRatio' => '3x2')), 'the image\'s ratio box');
	pg_assert_same('400 / 300', api_form_node_ratio(array('width' => '400', 'height' => '300px')), 'width and height');
	pg_assert_same(null, api_form_node_ratio(array('width' => '400')), 'no ratio');
}

// live_when for a Status and a date filter, as data and in words; a filter
// on the visitor or the address is left out.
function test_api_form_record_view_live_when()
{
	$filters = api_form_record_view_test_filters();
	$filters[] = array('field' => 'byline', 'operator' => 'is equal to', 'value' => '', 'dynamic_value' => 'url parameter', 'dynamic_value_attribute' => 'author');
	$filters[] = array('field' => 'submitter', 'operator' => 'is equal to', 'value' => '', 'dynamic_value' => 'viewer');
	$filters[] = array('field' => 'publish_date', 'operator' => 'is greater than or equal to', 'value' => '', 'dynamic_value' => 'days ago', 'dynamic_value_attribute' => '30');
	$filters[] = array('field' => 'status', 'operator' => 'eşittir', 'value' => 'x', 'dynamic_value' => '');

	$live = api_form_live_when($filters);

	pg_assert_same(array(
		array('status', 'equal', 'Published', null),
		array('publish_date', 'at_least', '2000-01-01 00:00:00', null),
		array('publish_date', 'not_in_future', null, null),
		array('publish_date', 'within_days', null, 30),
	), array_map(function ($c) { return array($c['field'], $c['is'], $c['value'], $c['days']); }, $live), 'conditions');

	pg_assert_same('status is Published', $live[0]['text'], 'in words');
	pg_assert_same('publish_date is not in the future', $live[2]['text'], 'the date');
	pg_assert_same('publish_date is within the last 30 days', $live[3]['text'], 'days');

	pg_assert_same(4, count(api_form_live_filters($filters, array(), true)), 'the rows checked: the record facts, not the visitor, the address or an unknown operator');
}

// Without a designed record view, what every public list shares.
function test_api_form_record_view_live_when_from_the_lists()
{
	$status = array('field' => 'status', 'operator' => 'is equal to', 'value' => 'Published', 'dynamic_value' => '');
	$news   = array('field' => 'section', 'operator' => 'is equal to', 'value' => 'News', 'dynamic_value' => '');

	$lists = array(
		array('filters' => array($news, $status)),
		array('filters' => array($status)),
	);

	pg_assert_same(array($status), api_form_live_filters(array(), $lists, false), 'only the shared row');
	pg_assert_same(array(), api_form_live_filters(array(), array(), false), 'no list, nothing');
	pg_assert_same(array(), api_form_live_filters(array(), $lists, true), 'a view without filters shows every record');
}

// A form no public page shows, and a classic form, answer page and nulls;
// the answer carries no working key.
function test_api_form_record_view_without_a_designed_page()
{
	$frame = array('page' => null, 'design' => null, 'parts' => array(), 'body' => null, 'live_when' => array(), 'lists' => array(), 'live_filters' => array(), 'shown' => false);

	pg_assert_same(array('page' => null, 'design' => null, 'parts' => array(), 'body' => null, 'live_when' => array(), 'lists' => array()), api_form_record_view_present($frame), 'nulls');

	$schema = api_form_record_view_schema();
	pg_assert_same(array_keys(api_form_record_view_present($frame)), array_keys($schema), 'the schema names every key');
	pg_assert_same('FormRecordViewPage?', $schema['page'], 'page may be null');

	$source = api_forms_record_view_test_source('api_form_frame');
	pg_assert_contains("'page'      => null", $source, 'starts with no page');
	pg_assert_contains('if ($view !== null)', $source, 'parts only from a designed view');
	pg_assert_contains('api_form_record_page(', $source, 'the page facts use the record page rule');
}

// visible: the record meets live_when now, read with the record view's
// strict rule for complete records on a form a public page shows.
function test_api_form_record_view_visible_on_a_submission()
{
	$row = array(
		'id' => 5, 'page_id' => 3, 'reference_code' => 'R', 'complete' => 1, 'contact_id' => 0,
		'quiz_score' => 0, 'submitted_timestamp' => 0, 'last_modified_timestamp' => 0,
	);

	pg_assert_same(false, api_form_submission_present($row, array())['visible'], 'a draft');
	$row['record_visible'] = true;
	pg_assert_same(true, api_form_submission_present($row, array())['visible'], 'a live record');
	pg_assert_same('boolean', api_form_submission_schema()['visible'], 'declared');

	$source = api_forms_record_view_test_source('api_form_visible_clause');
	pg_assert_contains("\$frame['live_filters'], ", $source, 'the live filters');
	pg_assert_contains(', true);', $source, 'strict');
	pg_assert_contains('forms.complete = 1', api_forms_record_view_test_source('api_form_visible_ids'), 'complete records only');
	pg_assert_contains("if (!\$frame['shown'])", $source, 'no public page, not visible');
	pg_assert_contains('api_form_visible_ids(', api_forms_record_view_test_source('api_form_submission_owned'), 'one submission');
	pg_assert_contains('api_form_visible_ids(', api_forms_record_view_test_source('api_form_submissions_for'), 'a page of submissions, one read');
}

// preview_url is always given: the public record page for a live record
// with one, the panel's record screen (sign-in) otherwise; preview_kind says
// which.
function test_api_form_record_view_preview_url()
{
	$panel = 'https://www.example.com/pinegrap/';

	pg_assert_same(array('url' => 'https://www.example.com/post/hello', 'kind' => 'page'), api_form_submission_preview('https://www.example.com/post/hello', true, 5, $panel), 'live with a record page');
	pg_assert_same(array('url' => 'https://www.example.com/pinegrap/edit_submitted_form.php?id=5', 'kind' => 'panel'), api_form_submission_preview('https://www.example.com/post/hello', false, 5, $panel), 'a draft or a future-dated record');
	pg_assert_same(array('url' => 'https://www.example.com/pinegrap/edit_submitted_form.php?id=7', 'kind' => 'panel'), api_form_submission_preview(null, true, 7, $panel), 'no public record page');
	pg_assert_same(array('url' => 'https://www.example.com/pinegrap/edit_submitted_form.php?id=7', 'kind' => 'panel'), api_form_submission_preview(null, false, 7, $panel), 'neither');

	$row = array(
		'id' => 5, 'page_id' => 3, 'reference_code' => 'R', 'complete' => 1, 'contact_id' => 0,
		'quiz_score' => 0, 'submitted_timestamp' => 0, 'last_modified_timestamp' => 0,
		'record_url' => 'https://www.example.com/post/hello', 'record_visible' => true,
	);
	$live = api_form_submission_present($row, array());
	pg_assert_same('https://www.example.com/post/hello', $live['preview_url'], 'the public address');
	pg_assert_same('page', $live['preview_kind'], 'page');

	$row['record_visible'] = false;
	$draft = api_form_submission_present($row, array());
	pg_assert_same('panel', $draft['preview_kind'], 'not live: panel');
	pg_assert_contains('edit_submitted_form.php?id=5', $draft['preview_url'], 'the panel record screen');
	pg_assert_contains("URL_SCHEME : 'https://') . (defined('HOSTNAME_SETTING')", api_forms_record_view_test_source('api_form_submission_preview'), 'the panel address is absolute');

	$schema = api_form_submission_schema();
	pg_assert_same('string', $schema['preview_url'], 'declared, never null');
	pg_assert_same('string', $schema['preview_kind'], 'declared');
	pg_assert_same(array_keys(api_form_submission_present($row, array())), array_keys($schema), 'the schema names every key in order');

	$tool = null;
	foreach (api_schema() as $route) {
		if ($route['id'] === 'forms.submission_get') {
			$tool = pg_mcp_tool_from_route($route);
		}
	}
	pg_assert_contains('preview_kind', $tool['description'], 'the MCP tool says what the link opens');
	pg_assert_same(array(), pg_mcp_tool_over_budget($tool), 'within the tool budget');
}

// The route is a forms:read route and an MCP tool.
function test_api_form_record_view_is_a_tool()
{
	$found = null;
	foreach (api_schema() as $route) {
		if ($route['id'] === 'forms.record_view') {
			$found = $route;
		}
	}

	pg_assert_true($found !== null, 'declared');
	pg_assert_same('/forms/{id}/record-view', $found['path'], 'path');
	pg_assert_same('forms:read', $found['scope'], 'scope');
	pg_assert_same('FormRecordView', $found['returns'], 'returns');
	pg_assert_true(empty($found['mcp']) || ($found['mcp'] !== false), 'offered to MCP');
	pg_assert_same('forms_record_view', pg_mcp_tool_name($found['id']), 'tool name');
}

function api_forms_record_view_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

// A fixed value wins over a dynamic value, as the record view's SQL reads it
// (pg_sw_form_list_filter_sql()): a row with both, or with a dynamic value
// the SQL does not know, compares the fixed value and is a fact of the
// record; live_when describes it and visible checks it.
function test_api_form_record_view_fixed_value_wins()
{
	$filters = array(
		array('field' => 'status', 'operator' => 'is equal to', 'value' => 'Published', 'dynamic_value' => 'viewer'),
		array('field' => 'section', 'operator' => 'is equal to', 'value' => 'News', 'dynamic_value' => 'url parameter', 'dynamic_value_attribute' => 'section'),
		array('field' => 'publish_date', 'operator' => 'is less than or equal to', 'value' => '2030-01-01', 'dynamic_value' => 'current date'),
		array('field' => 'kind', 'operator' => 'is not equal to', 'value' => 'Page', 'dynamic_value' => 'no such value'),
	);

	$live = api_form_live_when($filters);

	pg_assert_same(array(
		array('status', 'equal', 'Published', null),
		array('section', 'equal', 'News', null),
		array('publish_date', 'at_most', '2030-01-01', null),
		array('kind', 'not_equal', 'Page', null),
	), array_map(function ($c) { return array($c['field'], $c['is'], $c['value'], $c['days']); }, $live), 'the fixed values');

	pg_assert_same(4, count(api_form_live_filters($filters, array(), true)), 'every row is checked');
}

// The body keeps its column width when its field has a role of its own (a
// rich text body that is also the feed's description, role summary).
function test_api_form_record_view_body_width_with_its_own_role()
{
	$parts = api_form_view_parts(api_form_record_view_test_tree(), api_form_record_view_test_fields());

	$frame = api_form_frame_parts($parts, array('body' => 'summary'), array('body' => true), array());

	pg_assert_same(array('field' => 'body', 'width' => 680), $frame['body'], 'the body and its column');
}

// A node with a pixel width and a smaller pixel max-width is drawn at the
// max-width.
function test_api_form_record_view_max_width_caps_width()
{
	pg_assert_same(680, api_form_node_px_width(array('width' => '1200px', 'maxWidth' => '680px')), 'capped');
	pg_assert_same(600, api_form_node_px_width(array('width' => '600', 'maxWidth' => '680')), 'within the cap');
	pg_assert_same(680, api_form_node_px_width(array('width' => '100%', 'maxWidth' => '680')), 'only the cap in pixels');
}

// A record view whose own filters close it (an operator outside the list, a
// value from the address, a field the form lacks) shows no record on its
// page: visible answers false for every record, though live_when describes
// only the rows it can.
function test_api_form_record_view_closed_view_shows_nothing()
{
	$source = api_forms_record_view_test_source('api_form_visible_clause');
	pg_assert_contains("pg_sw_record_filter_clause((int)\$form_page_id, \$frame['view_filters'], ", $source, 'the view\'s own filters, every row');

	pg_assert_contains("'view_filters' => array()", api_forms_record_view_test_source('api_form_frame'), 'the frame keeps them');
	pg_assert_contains("\$frame['view_filters'] = \$view_filters;", api_forms_record_view_test_source('api_form_frame'), 'from the designed view');
}
