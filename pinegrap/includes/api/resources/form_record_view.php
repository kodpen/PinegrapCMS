<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The frame a form's records are drawn in (GET /forms/{id}/record-view): the
// page a record is read on, its design, the bound parts of the designed
// record view in the order they are drawn, when a record counts as live, and
// the pages that list the records. Read from what the site stores - the
// record view widget's tree and filters (shared_components.tree_json and
// system_region_config), the lists' filters - never rendered and never
// guessed: a fact the design does not state is null.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {

	exit;

}

require_once(dirname(__FILE__) . '/forms.php');

// The widget types a form list is stored under: the list and its older
// names, as pg_sw_page_form_feed_widget() reads them.
function api_form_list_widget_types() {

	return array('form_list_view', 'submitted_forms_list', 'form_list', 'blog_list');

}

// The words a stored filter operator is given as `is` in live_when.
function api_form_live_operators() {

	return array(
		'is equal to'                 => 'equal',
		'is not equal to'             => 'not_equal',
		'contains'                    => 'contains',
		'does not contain'            => 'not_contains',
		'is less than'                => 'less_than',
		'is less than or equal to'    => 'at_most',
		'is greater than'             => 'greater_than',
		'is greater than or equal to' => 'at_least'
	);

}

// The dynamic values a stored filter row may name, as
// pg_sw_form_list_filter_sql() knows them.
function api_form_dynamic_values() {

	return array('current date', 'current date and time', 'current time', 'days ago', 'viewer', 'viewers email address', 'url parameter', 'shown record', 'shown record rows');

}

// The conditions a record needs to show, from a view's (or the lists')
// filters, as data and in words: {field, is, value, days, text}. A filter
// against now (current date, date and time, or time, with "is less than
// (or equal to)") is `not_in_future`; "days ago" gives `days`. A filter whose
// value depends on the visitor or the address (viewer, url parameter, shown
// record) is no fact of the record and is left out; so is a blank row or an
// operator outside the list. Pure.
function api_form_live_when($filters) {

	$operators = api_form_live_operators();

	$now = array('current date', 'current date and time', 'current time');

	$out = array();

	foreach ((array)$filters as $filter) {

		if (!is_array($filter) || !isset($filter['field']) || !is_scalar($filter['field']) || ((string)$filter['field'] === '')) {

			continue;

		}

		$field    = (string)$filter['field'];
		$operator = isset($filter['operator']) ? (string)$filter['operator'] : '';
		$value    = isset($filter['value']) && is_scalar($filter['value']) ? (string)$filter['value'] : '';
		$dynamic  = isset($filter['dynamic_value']) && is_scalar($filter['dynamic_value']) ? (string)$filter['dynamic_value'] : '';

		// As pg_sw_form_list_filter_sql() reads a row: a fixed value wins
		// over every dynamic value, and a dynamic value it does not know is
		// none, so the row compares the fixed value.
		if (($value !== '') || !in_array($dynamic, api_form_dynamic_values(), true)) {

			$dynamic = '';

		}

		if (!isset($operators[$operator])) {

			continue;

		}

		$is = $operators[$operator];

		$days = null;

		if ($dynamic !== '') {

			if (in_array($dynamic, $now, true) && in_array($is, array('less_than', 'at_most'), true)) {

				$is = 'not_in_future';

			} elseif (($dynamic === 'days ago') && in_array($is, array('greater_than', 'at_least'), true)) {

				$days = isset($filter['dynamic_value_attribute']) ? (int)$filter['dynamic_value_attribute'] : 0;

				if ($days <= 0) {

					continue;

				}

				$is = 'within_days';

			} else {

				continue;

			}

			$value = null;

		}

		$out[] = array(
			'field' => $field,
			'is'    => $is,
			'value' => $value,
			'days'  => $days,
			'text'  => api_form_live_text($field, $is, $value, $days)
		);

	}

	return $out;

}

// One condition of live_when in words.
function api_form_live_text($field, $is, $value, $days) {

	$words = array(
		'equal'         => lang('{field} is {value}'),
		'not_equal'     => lang('{field} is not {value}'),
		'contains'      => lang('{field} contains {value}'),
		'not_contains'  => lang('{field} does not contain {value}'),
		'less_than'     => lang('{field} is less than {value}'),
		'at_most'       => lang('{field} is at most {value}'),
		'greater_than'  => lang('{field} is greater than {value}'),
		'at_least'      => lang('{field} is at least {value}'),
		'not_in_future' => lang('{field} is not in the future'),
		'within_days'   => lang('{field} is within the last {value} days')
	);

	return str_replace(array('{field}', '{value}'), array($field, ($is === 'within_days') ? (string)$days : (string)$value), $words[$is]);

}

// The filter rows every list carries alike, in the first list's order: what a
// record needs to show in all of them, when no record view says it. Rows are
// compared on field, operator, value, dynamic value and its attribute. Pure:
// $lists holds each list's filters.
function api_form_common_filters($lists) {

	$lists = array_values((array)$lists);

	if (empty($lists)) {

		return array();

	}

	$key = function ($filter) {

		$parts = array();

		foreach (array('field', 'operator', 'value', 'dynamic_value', 'dynamic_value_attribute') as $name) {

			$parts[] = (isset($filter[$name]) && is_scalar($filter[$name])) ? (string)$filter[$name] : '';

		}

		return implode("\x1f", $parts);

	};

	$common = array();

	foreach ((array)$lists[0] as $filter) {

		if (!is_array($filter)) {

			continue;

		}

		$k = $key($filter);

		$everywhere = true;

		for ($i = 1; $i < count($lists); $i++) {

			$found = false;

			foreach ((array)$lists[$i] as $other) {

				if (is_array($other) && ($key($other) === $k)) {

					$found = true;
					break;

				}

			}

			if (!$found) {

				$everywhere = false;
				break;

			}

		}

		if ($everywhere && !isset($common[$k])) {

			$common[$k] = $filter;

		}

	}

	return array_values($common);

}

// A stored length prop as whole pixels: a bare number or "<n>px"
// (pg_designer_css_length() writes a bare number as px); null for another
// unit, a percentage or nothing. Pure.
function api_form_px($value) {

	if (!is_scalar($value) || is_bool($value)) {

		return null;

	}

	$value = trim((string)$value);

	if (!preg_match('/^([0-9]+(?:\.[0-9]+)?)(px)?$/i', $value, $m) || !((float)$m[1] > 0)) {

		return null;

	}

	return (int)round((float)$m[1]);

}

// The width a node states in pixels: its width, capped by its max-width,
// else its max-width; null when neither is in pixels. Pure.
function api_form_node_px_width($props) {

	if (!is_array($props)) {

		return null;

	}

	$width = isset($props['width']) ? api_form_px($props['width']) : null;

	$max = isset($props['maxWidth']) ? api_form_px($props['maxWidth']) : null;

	if (($width !== null) && ($max !== null)) {

		return min($width, $max);

	}

	return ($width !== null) ? $width : $max;

}

// The ratio a picture states: the Aspect Ratio prop (aspect, "16 / 9"), else
// the Image's own ratio box (aspectRatio "16x9"), else its width and height
// both in pixels. Null when it states none. Pure.
function api_form_node_ratio($props) {

	if (!is_array($props)) {

		return null;

	}

	$aspect = isset($props['aspect']) && is_scalar($props['aspect']) ? trim((string)$props['aspect']) : '';

	if (($aspect !== '') && ($aspect !== 'auto') && function_exists('pg_designer_css_ratio') && (pg_designer_css_ratio($aspect) !== '')) {

		return pg_designer_css_ratio($aspect);

	}

	$box = isset($props['aspectRatio']) && is_scalar($props['aspectRatio']) ? trim((string)$props['aspectRatio']) : '';

	if (preg_match('/^([0-9]+)x([0-9]+)$/', $box, $m) && ((int)$m[1] > 0) && ((int)$m[2] > 0)) {

		return $m[1] . ' / ' . $m[2];

	}

	$width  = isset($props['width']) ? api_form_px($props['width']) : null;
	$height = isset($props['height']) ? api_form_px($props['height']) : null;

	return (($width !== null) && ($height !== null)) ? $width . ' / ' . $height : null;

}

// The tag a node is drawn as, and its heading level (1-6, null for any other
// tag). A content item draws its kind's tag: a heading its own h1-h6, a
// paragraph p, a link a, an image img; a semantic node its tag. Pure.
function api_form_node_element($node) {

	$props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();

	$tag = isset($props['tag']) && is_scalar($props['tag']) ? strtolower(trim((string)$props['tag'])) : '';

	if (isset($node['type']) && ($node['type'] === 'content')) {

		$kinds = array('paragraph' => 'p', 'link' => 'a', 'image' => 'img', 'text' => 'span', 'span' => 'span');

		$kind = isset($props['contentType']) ? (string)$props['contentType'] : '';

		if (($kind !== 'heading') && isset($kinds[$kind])) {

			$tag = $kinds[$kind];

		} elseif (($kind === 'heading') && !preg_match('/^h[1-6]$/', $tag)) {

			$tag = 'h2';

		}

	}

	if (!preg_match('/^[a-z][a-z0-9-]*$/', $tag)) {

		$tag = null;

	}

	return array(
		'element'       => $tag,
		'heading_level' => (($tag !== null) && preg_match('/^h([1-6])$/', $tag, $m)) ? (int)$m[1] : null
	);

}

// The bound parts of a record view's tree, in the order they are drawn
// (depth first, children in order): {field, binding, element, heading_level,
// px_width, picture}. A part is a node whose text, html, src or href binding
// names a field of the form ($fields: lower-cased name => field name). What
// draws other records is left out: a list inside the view (a loop_area with a
// source) and a placed shared component. px_width is the nearest pixel width
// the node or a parent states; picture {width, ratio} on an image. Pure.
function api_form_view_parts($tree, $fields) {

	$parts = array();

	$walk = function ($node, $width) use (&$walk, &$parts, $fields) {

		if (!is_array($node)) {

			return;

		}

		$type = isset($node['type']) ? (string)$node['type'] : '';

		$props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();

		if ($type === 'shared_ref') {

			return;

		}

		if (($type === 'loop_area') && isset($props['source']) && is_string($props['source']) && ($props['source'] !== '')) {

			return;

		}

		$own = api_form_node_px_width($props);

		if ($own !== null) {

			$width = $own;

		}

		$bindings = (isset($props['_bindings']) && is_array($props['_bindings'])) ? $props['_bindings'] : array();

		foreach (array('text', 'html', 'src', 'href') as $binding) {

			if (!isset($bindings[$binding]) || !is_scalar($bindings[$binding])) {

				continue;

			}

			$key = mb_strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string)$bindings[$binding]), 'UTF-8');

			if (($key === '') || !isset($fields[$key])) {

				continue;

			}

			$element = api_form_node_element($node);

			$image = ($element['element'] === 'img') || ($binding === 'src');

			$parts[] = array(
				'field'         => $fields[$key],
				'binding'       => $binding,
				'element'       => $element['element'],
				'heading_level' => $element['heading_level'],
				'px_width'      => $width,
				'picture'       => $image ? array('width' => $width, 'ratio' => api_form_node_ratio($props)) : null
			);

			break;

		}

		if (!empty($node['children']) && is_array($node['children'])) {

			foreach ($node['children'] as $child) {

				$walk($child, $width);

			}

		}

	};

	$walk($tree, null);

	return $parts;

}

// The frame's parts with their roles, and the body's pixel width. $roles is
// field name => role (the form's own, api_form_field_roles()); $rich names
// the form's rich text fields. The body is the one rich text field the view
// binds with text or html, when it binds exactly one: the post's text the
// design itself sets apart. publish_date is the field live_when keeps from the
// future. Pure.
function api_form_frame_parts($parts, $roles, $rich, $live_when) {

	$bound_rich = array();

	foreach ($parts as $part) {

		if (isset($rich[$part['field']]) && in_array($part['binding'], array('text', 'html'), true)) {

			$bound_rich[$part['field']] = true;

		}

	}

	$body = (count($bound_rich) === 1) ? key($bound_rich) : null;

	$publish = null;

	foreach ((array)$live_when as $condition) {

		if ($condition['is'] === 'not_in_future') {

			$publish = $condition['field'];
			break;

		}

	}

	$out = array();

	$body_width = null;

	foreach ($parts as $part) {

		$role = isset($roles[$part['field']]) ? $roles[$part['field']] : null;

		if ($role === null) {

			if (($body !== null) && ($part['field'] === $body)) {

				$role = 'body';

			} elseif (($publish !== null) && ($part['field'] === $publish)) {

				$role = 'publish_date';

			}

		}

		// The body field's own part gives the width, whatever role the
		// form gives that field.
		if (($body !== null) && ($part['field'] === $body) && ($body_width === null)) {

			$body_width = $part['px_width'];

		}

		$out[] = array(
			'field'         => $part['field'],
			'role'          => $role,
			'element'       => $part['element'],
			'heading_level' => $part['heading_level'],
			'picture'       => $part['picture']
		);

	}

	return array('parts' => $out, 'body' => ($body === null) ? null : array('field' => $body, 'width' => $body_width));

}

// The design a page is drawn with: its own, else its folder's (get_style()),
// as {framework, name}; null when neither has one.
function api_form_page_design($page_id) {

	$page = api_row("SELECT page_style, page_folder FROM page WHERE page_id = '" . (int)$page_id . "'");

	if ($page === null) {

		return null;

	}

	$style_id = (int)$page['page_style'];

	if (($style_id <= 0) && function_exists('get_style')) {

		$style_id = (int)get_style((int)$page['page_folder']);

	}

	if ($style_id <= 0) {

		return null;

	}

	$framework_ready = function_exists('pg_style_framework_ready') && pg_style_framework_ready();

	$style = api_row("SELECT style_name" . ($framework_ready ? ", style_framework" : '') . " FROM style WHERE style_id = '" . $style_id . "'");

	if ($style === null) {

		return null;

	}

	return array(
		'framework' => function_exists('pg_design_framework_key') ? pg_design_framework_key($framework_ready ? $style['style_framework'] : '') : 'bootstrap5',
		'name'      => (string)$style['style_name']
	);

}

// The public pages that list a form's records: a list widget of the form
// that shows every visitor the same records (pg_sw_form_widget_public()), on
// a page in a public folder that is not archived, a draft or in the bin. Each
// {page_id, name, url, filters}, by page id.
function api_form_record_lists($form_page_id) {

	$form_page_id = (int)$form_page_id;

	if (!function_exists('pg_sw_widget_pages')) {

		return array();

	}

	$test = function ($cfg) use ($form_page_id) {

		return (pg_sw_form_widget_form_page_id($cfg) === $form_page_id) && pg_sw_form_widget_public($cfg);

	};

	$found = array();

	foreach (api_form_list_widget_types() as $type) {

		foreach (pg_sw_widget_pages($type, $test) as $page) {

			$page_id = (int)$page['page_id'];

			if (isset($found[$page_id])) {

				continue;

			}

			$widget = pg_sw_page_widget($page_id, $type, $test);

			if ($widget === null) {

				continue;

			}

			$found[$page_id] = array('page_id' => $page_id, 'page_name' => (string)$page['page_name'], 'filters' => (isset($widget['cfg']['filters']) && is_array($widget['cfg']['filters'])) ? array_values($widget['cfg']['filters']) : array());

		}

	}

	if (empty($found)) {

		return array();

	}

	ksort($found);

	$folders = array();

	foreach (api_rows("SELECT page.page_id, page.page_folder FROM page
		INNER JOIN folder ON folder.folder_id = page.page_folder
		WHERE page.page_id IN (" . implode(',', array_keys($found)) . ") AND folder.folder_archived = '0'") as $row) {

		$folders[(int)$row['page_id']] = (int)$row['page_folder'];

	}

	$out = array();

	foreach ($found as $page_id => $list) {

		if (!isset($folders[$page_id])) {

			continue;

		}

		$folder = $folders[$page_id];

		if ((function_exists('pg_page_is_draft') && pg_page_is_draft($folder)) || (get_access_control_type($folder) !== 'public')) {

			continue;

		}

		$list['url'] = URL_SCHEME . HOSTNAME_SETTING . PATH . encode_url_path($list['page_name']);

		$out[] = $list;

	}

	return $out;

}

// The filters a record goes through to count as live: the designed record
// view's own (what its page shows, as pg_ap_published_records() reads a
// published record), else - with no designed view - the rows every public
// list carries alike. Rows whose value depends on the visitor or the address
// are left out (api_form_live_when()). Pure.
function api_form_live_filters($view_filters, $lists, $has_view) {

	if ($has_view) {

		$filters = (array)$view_filters;

	} else {

		$filters = api_form_common_filters(array_map(function ($list) { return $list['filters']; }, (array)$lists));

	}

	$kept = array();

	// The rows live_when describes, and no other: what a client reads is
	// what visible checks.
	foreach ($filters as $filter) {

		if (api_form_live_when(array($filter))) {

			$kept[] = $filter;

		}

	}

	return $kept;

}

// The frame of one form, kept for the request: everything GET
// /forms/{id}/record-view answers, plus the filters a record must pass
// (live_filters), the designed view's own filters (view_filters) and whether
// any public page shows the records (shown).
function api_form_frame($form_page_id) {

	static $frames = array();

	$form_page_id = (int)$form_page_id;

	if (isset($frames[$form_page_id])) {

		return $frames[$form_page_id];

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');

	$record_page = api_form_record_page($form_page_id);

	$view = pg_ap_record_page($form_page_id);

	$lists = api_form_record_lists($form_page_id);

	$frame = array(
		'page'      => null,
		'design'    => null,
		'parts'     => array(),
		'body'      => null,
		'live_when' => array(),
		'lists'     => array_map(function ($list) { return array('name' => $list['page_name'], 'url' => $list['url']); }, $lists),
		'live_filters' => array(),
		'view_filters' => array(),
		'shown'     => ($record_page !== null) || !empty($lists)
	);

	if ($record_page !== null) {

		$frame['page'] = array(
			'id'          => $record_page['page_id'],
			'name'        => $record_page['page_name'],
			'url_pattern' => api_form_record_url_pattern(URL_SCHEME . HOSTNAME_SETTING . PATH, $record_page[$record_page['pretty'] ? 'named_page' : 'page_name'], $record_page['pretty'])
		);

		$frame['design'] = api_form_page_design($record_page['page_id']);

	}

	$view_filters = ($view !== null) ? pg_sw_record_view_filters($view['cfg']) : array();

	$frame['view_filters'] = $view_filters;

	$frame['live_filters'] = api_form_live_filters($view_filters, $lists, $view !== null);

	$frame['live_when'] = api_form_live_when($frame['live_filters']);

	if ($view !== null) {

		$widget = pg_sw_page_widget((int)$view['page_id'], 'form_item_view', function ($cfg) use ($form_page_id) {

			return pg_sw_form_widget_form_page_id($cfg) === $form_page_id;

		});

		$tree = ($widget !== null) ? json_decode((string)db_value("SELECT tree_json FROM shared_components WHERE id = '" . (int)$widget['id'] . "' LIMIT 1"), true) : null;

		$field_rows = api_rows("SELECT id, name, label, type, wysiwyg, rss_field FROM form_fields WHERE page_id = '" . $form_page_id . "' AND name != '' ORDER BY sort_order ASC, id ASC");

		$names = array();

		$rich = array();

		foreach ($field_rows as $row) {

			$names[mb_strtolower((string)$row['name'], 'UTF-8')] = (string)$row['name'];

			$names[mb_strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string)$row['name']), 'UTF-8')] = (string)$row['name'];

			if (api_form_field_is_rich_text($row)) {

				$rich[(string)$row['name']] = true;

			}

		}

		$roles = array();

		$collection = api_form_collection_settings($form_page_id);

		if ($collection !== null) {

			$kinds = function_exists('pg_coll_field_kinds') ? pg_coll_field_kinds($form_page_id) : array();

			foreach ($field_rows as $i => $row) {

				$field_rows[$i]['kind'] = isset($kinds[(int)$row['id']]) ? $kinds[(int)$row['id']]['kind'] : '';

			}

			foreach (api_form_field_roles($field_rows, $collection['share_image_field_id'], $collection['filters']) as $id => $role) {

				foreach ($field_rows as $row) {

					if ((int)$row['id'] === (int)$id) {

						$roles[(string)$row['name']] = $role;

					}

				}

			}

		}

		if (is_array($tree)) {

			$drawn = api_form_frame_parts(api_form_view_parts($tree, $names), $roles, $rich, $frame['live_when']);

			$frame['parts'] = $drawn['parts'];

			$frame['body'] = $drawn['body'];

		}

	}

	return $frames[$form_page_id] = $frame;

}

// The query parts of a form's records that show now, beside "complete, with a
// reference code": join and where, for a form some public page shows, through
// its live filters (the record view's strict rule, pg_sw_record_filter_clause()).
// Null when none shows.
function api_form_visible_clause($form_page_id) {

	$frame = api_form_frame($form_page_id);

	if (!$frame['shown']) {

		return null;

	}

	$detail_page_id = ($frame['page'] !== null) ? (int)$frame['page']['id'] : 0;

	// The designed view's own filters, every row, with its strict rule: one
	// that closes the view (an operator outside the list, a value from the
	// address, a field the form lacks) shows no record on the page.
	if (!empty($frame['view_filters']) && pg_sw_record_filter_clause((int)$form_page_id, $frame['view_filters'], $detail_page_id, true)['closed']) {

		return null;

	}

	$clause = pg_sw_record_filter_clause((int)$form_page_id, $frame['live_filters'], $detail_page_id, true);

	return $clause['closed'] ? null : $clause;

}

// The ids among $ids of a form's records that show now: complete, with a
// reference code, by api_form_visible_clause(). One read for the whole set.
function api_form_visible_ids($form_page_id, $ids) {

	$ids = array_values(array_filter(array_map('intval', (array)$ids)));

	if (empty($ids)) {

		return array();

	}

	$clause = api_form_visible_clause($form_page_id);

	if ($clause === null) {

		return array();

	}

	$visible = array();

	foreach (api_rows("SELECT forms.id FROM forms
		" . $clause['join'] . "
		WHERE forms.page_id = '" . (int)$form_page_id . "'
			AND forms.id IN (" . implode(',', $ids) . ")
			AND forms.complete = 1
			AND forms.reference_code != ''
			" . $clause['where']) as $row) {

		$visible[(int)$row['id']] = true;

	}

	return $visible;

}

// GET /forms/{id}/record-view.
function api_form_record_view($params) {

	api_form_record_view_for(api_current_app()['owner'], $params);

}

// api_form_record_view() for one owner: the calling application's, or the person
// Pinegrap AI reads for, who has no application.
function api_form_record_view_for($owner, $params) {

	$id = (int)$params['id'];

	$reach = api_form_owner_filter($owner, 'form_fields.page_id');

	$exists = api_row("SELECT form_fields.page_id FROM form_fields
		WHERE form_fields.page_id = '" . $id . "'" . (($reach !== '') ? " AND " . $reach : '') . "
		LIMIT 1");

	if ($exists === null) {

		api_fail_not_found(lang('Form'));

	}

	api_ok(api_form_record_view_present(api_form_frame($id)));

}

// What GET /forms/{id}/record-view answers: the frame without its working
// keys.
function api_form_record_view_present($frame) {

	return array(
		'page'      => $frame['page'],
		'design'    => $frame['design'],
		'parts'     => $frame['parts'],
		'body'      => $frame['body'],
		'live_when' => $frame['live_when'],
		'lists'     => $frame['lists']
	);

}

// What api_form_record_view_present() returns.
function api_form_record_view_schema() {

	return array(
		'page'      => 'FormRecordViewPage?',
		'design'    => 'FormRecordViewDesign?',
		'parts'     => array(array(
			'field'         => 'string',
			'role'          => 'string?',
			'element'       => 'string?',
			'heading_level' => 'integer?',
			'picture'       => 'FormRecordViewPicture?'
		)),
		'body'      => 'FormRecordViewBody?',
		'live_when' => array(array(
			'field' => 'string',
			'is'    => 'string',
			'value' => 'string?',
			'days'  => 'integer?',
			'text'  => 'string'
		)),
		'lists'     => array(array(
			'name' => 'string',
			'url'  => 'string'
		))
	);

}

// The record page of api_form_record_view_present().
function api_form_record_view_page_schema() {

	return array(
		'id'          => 'integer',
		'name'        => 'string',
		'url_pattern' => 'string'
	);

}

// The record page's design.
function api_form_record_view_design_schema() {

	return array(
		'framework' => 'string',
		'name'      => 'string'
	);

}

// A bound picture's drawn width in pixels and its ratio, where stated.
function api_form_record_view_picture_schema() {

	return array(
		'width' => 'integer?',
		'ratio' => 'string?'
	);

}

// The body part: its field and its column width in pixels, where stated.
function api_form_record_view_body_schema() {

	return array(
		'field' => 'string',
		'width' => 'integer?'
	);

}
