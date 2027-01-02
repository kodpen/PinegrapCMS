<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Page design: the pages of the Visual Page Editor, as an assistant reads them,
// and the changes it proposes for them.
//
// Only the editor's pages are here. Their layout is a tree of nodes, so a
// change can name the element it is about and the page keeps everything the
// change does not touch; a page made with a custom style is HTML in a text
// field, and is answered with 422. The pages endpoints keep describing what
// every page tells search engines and still leave its text out.
//
// No layout is written here. A proposal is checked against the page - every
// operation must find what it names and the result must be a valid page - and
// then waits until a person applies it in the editor or from the workspace
// answer it was made under, with their own rights (includes/designer_ai.php).
// That is why design:write is a designer's decision to delegate: it lets an
// application put a change in front of the people who build the site, not
// make one. A new page is always a draft: it is in the editor with the
// design's other pages and on the site only once it is published.
//
// Three writes go through the design save itself, in the name of the owner of
// the application, each refused while somebody has the page open in the
// editor (their next save would put their tab back over it): a new page, the
// times a page goes on the site and comes off it (includes/fn/page_schedule.php),
// and a published revision put back (includes/fn/page_revisions.php). A
// restore is a new publish of a layout a person published before, recorded
// with the source 'restore'; the page keeps its settings and its times.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

// The pages, the tree view and the proposals.
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

// Who reads a proposal.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_calls.php');

// What pg_design_ai_proposals_open() reads of a design_proposals row.
define('API_DESIGN_PROPOSAL_PLACE', 'id, request_id, requested_by, agent, app_id, channel_id, message_id');

// A clean 503 on a site that has not taken the upgrade, instead of a failed
// query.
function api_design_ready() {

	if (!pg_design_ai_ready()) {

		api_fail(503, 'service_unavailable', lang('This site has not been upgraded to the version that carries page design proposals.'));

	}

}

// A page of a visual design, or the right refusal: 404 for no page, 422 for a
// page the editor did not make.
function api_design_page_or_fail($id) {

	$page = pg_design_ai_page($id);

	if ($page) {

		return $page;

	}

	if (pg_design_ai_page_problem($id) === 'not_visual') {

		api_fail_validation(pg_design_ai_page_problem_text('not_visual'), 'id');

	}

	api_fail_not_found(lang('Page'));

}

// The request a call names, when it may: Claude's own application and a request
// about this page, or for the whole site, that is still open.
function api_design_request_for($request_id, $page) {

	if ((int)$request_id <= 0) {

		return null;

	}

	if (!function_exists('ws_api_is_claude') || !ws_api_is_claude()) {

		api_fail(403, 'forbidden', lang('Only the application Claude works through may answer a workspace request.'));

	}

	$row = pg_design_ai_request($request_id);

	if (!$row || ($row['agent'] !== 'claude')) {

		api_fail_not_found(lang('Request'));

	}

	if (!in_array($row['status'], array('queued', 'sent', 'running'), true)) {

		api_fail(409, 'closed', lang('This request is already closed.'));

	}

	// Read with the access the person who asked has now.
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/request_place.php');
	ws_api_request_place_stop($row);

	// A request for the whole site is answered on any page: its proposals
	// are its set (pg_design_ai_set()).
	if (pg_design_ai_is_design_request($row) && !pg_design_ai_is_site_request($row) && ((int)$row['page_id'] !== (int)$page['page_id'])) {

		api_fail_validation(lang('The request is about another page.'), 'request_id');

	}

	return $row;

}

// Off the site in the drafts folder, waiting for a person to publish it.
function api_design_page_is_draft($folder_id) {

	return pg_page_draft_ready() && pg_page_is_draft((int)$folder_id);

}

function api_design_page_present($row) {

	$base = URL_SCHEME . HOSTNAME_SETTING . PATH;

	return array(
		'id'                => (int)$row['page_id'],
		'name'              => (string)$row['page_name'],
		'url'               => $base . encode_url_path($row['page_name']),
		'title'             => (string)$row['page_title'],
		'folder_id'         => (int)$row['page_folder'],
		'design_id'         => (int)$row['page_style'],
		'design_name'       => (string)$row['style_name'],
		'framework'         => function_exists('pg_design_framework_key') ? pg_design_framework_key(isset($row['style_framework']) ? $row['style_framework'] : '') : 'bootstrap5',
		'pending_proposals' => (int)$row['pending_proposals'],
		'draft'             => api_design_page_is_draft($row['page_folder']),
		'publish_at'        => api_time(isset($row['publish_at']) ? $row['publish_at'] : 0),
		'unpublish_at'      => api_time(isset($row['unpublish_at']) ? $row['unpublish_at'] : 0),
		'updated_at'        => api_time($row['page_timestamp']),
		'updated_at_unix'   => (int)$row['page_timestamp']
	);

}

function api_design_page_schema() {

	return array(
		'id'                => 'integer',
		'name'              => 'string',
		'url'               => 'string',
		'title'             => 'string',
		'folder_id'         => 'integer',
		'design_id'         => 'integer',
		'design_name'       => 'string',
		'framework'         => 'string',
		'pending_proposals' => 'integer',
		'draft'             => 'boolean',
		'publish_at'        => 'datetime?',
		'unpublish_at'      => 'datetime?',
		'updated_at'        => 'datetime?',
		'updated_at_unix'   => 'integer'
	);

}

// The two schedule columns (2026.11.0, 11.0.17), or zeros where the upgrade
// has not run, so the select never names a column that is not there.
function api_design_schedule_columns() {

	return pg_page_schedule_ready()
		? 'page.publish_at, page.unpublish_at,'
		: '0 AS publish_at, 0 AS unpublish_at,';

}

// What api_design_page_present() reads, for the list and for a page just made;
// pending_proposals is added by api_design_pages_pending().
function api_design_page_select() {

	$framework = (function_exists('waf_table_has_column') && waf_table_has_column('style', 'style_framework')) ? 'style.style_framework' : "'bootstrap5' AS style_framework";

	return "SELECT page.page_id, page.page_name, page.page_title, page.page_folder, page.page_style,
			page.page_timestamp, " . api_design_schedule_columns() . " style.style_name, " . $framework . "
		FROM page
		INNER JOIN style ON page.page_style = style.style_id";

}

// The rows of api_design_page_select() with pending_proposals: the waiting
// proposals of each page the caller reads, as GET /design/pages/{id}/proposals
// lists them.
function api_design_pages_pending($rows) {

	$counts = array();

	$ids = array_map('intval', array_column($rows, 'page_id'));

	if ($ids) {

		foreach (pg_design_ai_proposals_open(api_design_reader(), api_rows("SELECT page_id, " . API_DESIGN_PROPOSAL_PLACE . " FROM design_proposals
			WHERE page_id IN (" . implode(',', $ids) . ") AND status = 'pending' AND " . PG_DESIGN_AI_ROWS)) as $row) {

			$counts[(int)$row['page_id']] = (isset($counts[(int)$row['page_id']]) ? $counts[(int)$row['page_id']] : 0) + 1;

		}

	}

	foreach ($rows as $i => $row) {

		$rows[$i]['pending_proposals'] = isset($counts[(int)$row['page_id']]) ? $counts[(int)$row['page_id']] : 0;

	}

	return $rows;

}

function api_design_pages_list($params) {

	api_design_ready();

	$where = array(
		"page.page_style > 0",
		"(style.style_layout = 'visual_designer' OR (page.page_tree_json IS NOT NULL AND page.page_tree_json <> ''))",
		"page.page_tree_json IS NOT NULL",
		"page.page_tree_json <> ''"
	);

	if (isset($params['design_id'])) {

		$where[] = "page.page_style = '" . (int)$params['design_id'] . "'";

	}

	if (isset($params['q']) && $params['q'] !== '') {

		$q = escape(escape_like($params['q']));

		$where[] = "(page.page_name LIKE '%" . $q . "%' OR page.page_title LIKE '%" . $q . "%')";

	}

	if (isset($params['updated_since'])) {

		$where[] = "page.page_timestamp >= '" . (int)$params['updated_since'] . "'";

	}

	$limit = (int)$params['limit'];

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$where[] = "page.page_id > '" . (int)$cursor['i'] . "'";

	}

	$rows = api_rows(api_design_page_select() . "
		WHERE " . implode(' AND ', $where) . pg_designer_not_binned_sql() . "
		ORDER BY page.page_id ASC
		LIMIT " . ($limit + 1));

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_cursor_encode((int)$last['page_id'], (int)$last['page_id']);

	}

	$out = array();

	foreach (api_design_pages_pending($rows) as $row) {

		$out[] = api_design_page_present($row);

	}

	api_ok_list($out, $limit, $next);

}

// The designs a page can be added to: the editor's own, and the older ones
// with a page outside the Recycle Bin that carries a layout tree
// (pg_designer_listed_style_sql(), as pg_designer_list_designs()).
function api_design_present($row, $counts) {

	$c = isset($counts[(int)$row['style_id']]) ? $counts[(int)$row['style_id']] : array('pages' => 0, 'drafts' => 0, 'home' => 0);

	$state = pg_designer_design_state($c);

	$values = api_design_values((string)$row['style_framework'], isset($row['style_look']) ? $row['style_look'] : '', isset($row['style_palette']) ? $row['style_palette'] : '');

	return array(
		'id'              => (int)$row['style_id'],
		'name'            => (string)$row['style_name'],
		'framework'       => function_exists('pg_design_framework_key') ? pg_design_framework_key($row['style_framework']) : 'bootstrap5',
		'template'        => ((string)$row['style_template'] !== '') ? (string)$row['style_template'] : null,
		'pages'           => (int)$c['pages'],
		'drafts'          => (int)$c['drafts'],
		'home'            => ((int)$c['home'] > 0),
		'state'           => $state['state'],
		'colors'          => $values['colors'],
		'fonts'           => $values['fonts'],
		'updated_at'      => api_time($row['style_timestamp']),
		'updated_at_unix' => (int)$row['style_timestamp']
	);

}

// A design's colours and font families, read from its colour palette and its
// look (includes/fn/design_themes.php): array('colors' => primary,
// secondary, 'fonts' => body, heading). Both null for a design without
// Bootstrap, which wears neither; fonts null without a look, as Bootstrap's
// own system fonts then apply.
function api_design_values($framework, $look, $palette) {

	if (!function_exists('pg_design_palette_colors') || !pg_design_framework_has($framework, 'bootstrap')) {

		return array('colors' => null, 'fonts' => null);

	}

	$look = pg_design_look_key($look);

	$css = '';

	$file_id = pg_design_theme_file_id($look);

	if ($file_id > 0) {

		$files = pg_design_theme_files('look');

		$css = isset($files[$file_id]) ? (string)@file_get_contents(FILE_DIRECTORY_PATH . '/' . $files[$file_id]['file']) : '';

	} else if ($look !== '') {

		$css = (string)@file_get_contents(pg_design_theme_dir() . '/looks/' . $look . '.css');

	}

	return array(
		'colors' => pg_design_palette_colors($palette),
		'fonts'  => api_design_fonts_of_css($css)
	);

}

// The font families a look's stylesheet sets: array('body', 'heading') from
// --pg-font-body and --pg-font-heading, a heading that points at the body
// font given as the body's; null when the stylesheet sets no body font.
// Pure.
function api_design_fonts_of_css($css) {

	$tokens = array();

	if (preg_match_all('/(--pg-font-(?:body|heading))\s*:\s*([^;]+);/i', (string)$css, $found, PREG_SET_ORDER)) {

		foreach ($found as $hit) {

			$tokens[strtolower($hit[1])] = trim($hit[2]);

		}

	}

	if (!isset($tokens['--pg-font-body']) || ($tokens['--pg-font-body'] === '')) {

		return null;

	}

	$heading = isset($tokens['--pg-font-heading']) ? $tokens['--pg-font-heading'] : '';

	if (($heading === '') || (stripos($heading, 'var(--pg-font-body') === 0)) {

		$heading = $tokens['--pg-font-body'];

	}

	return array('body' => $tokens['--pg-font-body'], 'heading' => $heading);

}

function api_design_schema() {

	return array(
		'id'              => 'integer',
		'name'            => 'string',
		'framework'       => 'string',
		'template'        => 'string?',
		'pages'           => 'integer',
		'drafts'          => 'integer',
		'home'            => 'boolean',
		'state'           => 'string',
		'colors'          => 'object?',
		'fonts'           => 'object?',
		'updated_at'      => 'datetime?',
		'updated_at_unix' => 'integer'
	);

}

function api_design_designs_list($params) {

	api_design_ready();

	$has = function ($column) {

		return function_exists('waf_table_has_column') && waf_table_has_column('style', $column);

	};

	// The styles the Page Design Studio home lists: a classic style only while
	// one of its tree pages is outside the Recycle Bin.
	$where = array(pg_designer_listed_style_sql());

	if (isset($params['q']) && $params['q'] !== '') {

		$where[] = "style.style_name LIKE '%" . escape(escape_like($params['q'])) . "%'";

	}

	$limit = (int)$params['limit'];

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$where[] = "style.style_id > '" . (int)$cursor['i'] . "'";

	}

	$rows = api_rows("SELECT style.style_id, style.style_name, style.style_timestamp,
			" . ($has('style_framework') ? 'style.style_framework' : "'' AS style_framework") . ",
			" . ($has('style_template') ? 'style.style_template' : "'' AS style_template") . ",
			" . ($has('style_look') ? 'style.style_look' : "'' AS style_look") . ",
			" . ($has('style_palette') ? 'style.style_palette' : "'' AS style_palette") . "
		FROM style
		WHERE " . implode(' AND ', $where) . "
		ORDER BY style.style_id ASC
		LIMIT " . ($limit + 1));

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_cursor_encode((int)$last['style_id'], (int)$last['style_id']);

	}

	$counts = pg_designer_design_draft_counts(array_map(function ($row) { return (int)$row['style_id']; }, $rows));

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_design_present($row, $counts);

	}

	api_ok_list($out, $limit, $next);

}

// A page's name is its address: a space or an ampersand becomes an underscore
// as on the Pages screen, a slash at either end is dropped, and what would
// end or break the address is refused.
function api_design_page_name_in($name) {

	$name = trim(str_replace(array(' ', '&'), '_', trim((string)$name)), '/');

	if ($name === '') {

		api_fail_validation(lang('Page name is required.'), 'name');

	}

	if (preg_match('/[?#\\\\<>"%\x00-\x1f\x7f]/', $name)) {

		api_fail_validation(lang('A page name cannot contain ? # % \\ < > " or control characters.'), 'name');

	}

	if ((int)api_value("SELECT COUNT(*) FROM page WHERE page_name = '" . escape($name) . "'") > 0 || pg_designer_page_name_taken_elsewhere($name)) {

		api_fail(409, 'name_taken', lang(array('string' => 'The page name "{var:1}" is already in use.', 'vars' => $name)), 'name');

	}

	if (pg_tr_is_reserved_name($name)) {

		api_fail_validation(lang(array('string' => 'The page name "{var:1}" is reserved for a site language.', 'vars' => $name)), 'name');

	}

	return $name;

}

// The owner of the application, when they may change pages of a design. The
// design scope is only granted to designers; this holds when the owner's role
// has changed since.
function api_design_designer_or_fail($message) {

	require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');

	$app = api_current_app();

	if (!pg_designer_is_full($app['owner'])) {

		api_fail(403, 'forbidden', $message);

	}

	return $app;

}

// A saved page written from here would be put back by the next save of an
// editor tab that has it open, so the write waits until nobody has it open.
function api_design_page_free_or_fail($page) {

	require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');

	if (!pg_collab_may_edit_page('', $page['page_id'])) {

		api_fail(409, 'page_open_in_editor', lang('Somebody has this page open in the Page Design Studio. Try again when they are done, or make the change there.'));

	}

}

// The owner of the application as the design save takes a person.
function api_design_user_of($owner) {

	return array('id' => (int)$owner['id'], 'role' => (int)$owner['role'], 'username' => (string)$owner['username']);

}

// The design save, in the name of the owner of the application: it writes its
// log lines in the name of the signed-in person.
function api_design_save_as_owner($design_id, $fields, $owner) {

	$user = api_design_user_of($owner);

	$had_name = isset($_SESSION) && array_key_exists('sessionusername', $_SESSION);

	$old_name = $had_name ? $_SESSION['sessionusername'] : null;

	$_SESSION['sessionusername'] = (string)$owner['username'];

	$saved = pg_designer_save_page($design_id, $fields, $user, false);

	if ($had_name) {

		$_SESSION['sessionusername'] = $old_name;

	} else {

		unset($_SESSION['sessionusername']);

	}

	return $saved;

}

// What the save answered to a rehearsal of pg_page_rewrite(), or the right
// refusal.
function api_design_rewrite_or_fail($done, $field = null) {

	if ($done['code'] === 'open') {

		api_fail(409, 'page_open_in_editor', $done['error']);

	}

	if ($done['code'] === 'unread') {

		api_fail_server($done['error']);

	}

	if (!$done['ok']) {

		api_fail_validation($done['error'], $field);

	}

	return $done['saved'];

}

// The publish time and the time to come off the site as sent, read as unix
// times: only the ones in the request, 0 for a clear (null or "").
function api_design_times_in($params) {

	$sent = array();

	foreach (array('publish_at', 'unpublish_at') as $field) {

		if (!array_key_exists($field, $params)) {

			continue;

		}

		$parsed = pg_page_schedule_parse_absolute($params[$field]);

		if ($parsed['error'] === 'offset') {

			api_fail_validation(lang(array('string' => '{var:1} needs its offset from UTC, as in 2026-10-21T09:30:00+03:00, or Z: the site\'s time zone is not assumed. A unix time is accepted as well.', 'vars' => $field)), $field);

		}

		if (!$parsed['ok']) {

			api_fail_validation(lang(array('string' => '{var:1} is not a date and time. Send ISO 8601 with an offset or Z, or a unix time.', 'vars' => $field)), $field);

		}

		$sent[$field] = $parsed['time'];

	}

	if ($sent && (!pg_page_schedule_ready() || !pg_page_draft_ready())) {

		api_fail(503, 'service_unavailable', lang('This site has not been upgraded to the version that schedules pages.'));

	}

	return $sent;

}

// The times checked against the page as the write will leave it; refused
// with the time it is about (pg_page_schedule_request_plan()).
function api_design_times_plan_or_fail($sent, $stored, $draft, $home, $name, $creating) {

	$check = pg_page_schedule_request_plan($sent, $stored, $draft, $home, time(), $creating);

	if ($check['error'] === 'home') {

		api_fail_validation(lang('The home page stays on the site, so it takes no publish time and no time to come off it.'), $check['field']);

	}

	if (($check['error'] === 'passed') && ($check['field'] === 'unpublish_at')) {

		api_fail_validation(lang('unpublish_at has passed. A new page starts as a draft, off the site, so its time to come off it has to be ahead.'), $check['field']);

	}

	if ($check['error'] === 'passed') {

		api_fail_validation(lang('publish_at has passed. A new page starts as a draft, so its publish time has to be ahead.'), $check['field']);

	}

	if ($check['error'] !== '') {

		api_fail_validation(pg_page_schedule_message($check['error'], $name), $check['field']);

	}

	return $check['plan'];

}

// A new page of a design, always as a draft: the editor's "new page" (an empty
// canvas) or its "duplicate page" (copy_from). The folder is the one the page
// is published to when a person puts it on the site.
function api_design_pages_create($params) {

	api_design_ready();

	if (!pg_page_draft_ready()) {

		api_fail(503, 'service_unavailable', lang('This site has not been upgraded to the version that keeps pages as drafts.'));

	}

	require_once(dirname(__FILE__) . '/folders.php');

	$app = api_design_designer_or_fail(lang('Only designers can add pages to a design.'));

	$owner = $app['owner'];

	$design_id = (int)$params['design_id'];

	$design = api_row("SELECT style_id, style_name FROM style WHERE style_id = '" . $design_id . "' LIMIT 1");

	if ($design === null) {

		api_fail_validation(lang('There is no design with that id.'), 'design_id');

	}

	// Only a design GET /design/designs lists: a classic style whose tree
	// pages are all in the Recycle Bin is not one.
	if ((int)api_value("SELECT COUNT(*) FROM style WHERE style.style_id = '" . $design_id . "' AND " . pg_designer_listed_style_sql()) === 0) {

		api_fail_validation(lang('The design was not made in the Page Design Studio.'), 'design_id');

	}

	$name = api_design_page_name_in($params['name']);

	$folder_id = isset($params['folder_id']) ? (int)$params['folder_id'] : api_folder_root_id();

	api_folder_destination_or_fail($folder_id, 'folder_id');

	// The layout of another page of the same design. Its form is not copied:
	// a form's fields and records belong to its page, and the editor makes
	// them when it saves the copy.
	$tree_json = '';

	$copy_from = isset($params['copy_from']) ? (int)$params['copy_from'] : 0;

	if ($copy_from > 0) {

		$source = pg_design_ai_page($copy_from);

		if (!$source) {

			api_fail_validation(lang('There is no design page with that id.'), 'copy_from');

		}

		if ((int)$source['style_id'] !== $design_id) {

			api_fail_validation(lang('The page to copy belongs to another design.'), 'copy_from');

		}

		if (function_exists('_pg_cf_page_direct_forms') && _pg_cf_page_direct_forms($copy_from)) {

			api_fail(409, 'page_has_form', lang('The page to copy has a form of its own. Duplicate it in the Page Design Studio, which makes the copy\'s form.'), 'copy_from');

		}

		$tree_json = (string)$source['tree_json'];

	}

	// The design's own header and footer round an empty main. A design whose
	// pages share none gives a blank page; a dry run says which.
	$framed = false;

	if (!empty($params['frame'])) {

		if ($copy_from > 0) {

			api_fail_validation(lang('A copied page brings its own header and footer. Send copy_from or frame, not both.'), 'frame');

		}

		$frame_tree = pg_design_frame_tree(pg_design_frame($design_id));

		if ($frame_tree !== null) {

			$tree_json = json_encode($frame_tree);

			$framed = true;

		}

	}

	// When the draft goes on the site and comes off it again. A new page has
	// no stored times and is not the home page.
	$times = api_design_times_in($params);

	$plan = $times ? api_design_times_plan_or_fail($times, array(), true, false, $name, true) : null;

	$fields = array(
		'page_id'               => 0,
		'page_name'             => $name,
		'tree_json'             => $tree_json,
		'page_folder'           => $folder_id,
		'page_title'            => isset($params['title']) ? (string)$params['title'] : '',
		'page_meta_description' => isset($params['meta_description']) ? (string)$params['meta_description'] : '',
		'page_search'           => 1,
		'page_search_keywords'  => '',
		'page_sitemap'          => 1,
		'page_home'             => 0,
		'page_noindex'          => 0,
		'page_nofollow'         => 0,
		'page_draft'            => 1,
		'pg_comments'           => 0,
		'pg_comments_label'     => '',
		'pg_comments_allow_new' => 1,
		'pg_comments_rating'    => 0
	);

	foreach ($times as $field => $time) {

		$fields['page_' . $field] = $time;

	}

	$user = api_design_user_of($owner);

	$check = pg_designer_save_page($design_id, $fields, $user, true);

	if (!$check['ok']) {

		api_fail_validation(implode(' ', $check['errors']), ($copy_from > 0) ? 'copy_from' : null);

	}

	$base = URL_SCHEME . HOSTNAME_SETTING . PATH;

	api_dry_run_stop('created', 'design_page', array(
		'design_id'    => $design_id,
		'name'         => $name,
		'url'          => $base . encode_url_path($name),
		'folder_id'    => $folder_id,
		'draft'        => true,
		'publish_at'   => api_time($plan ? $plan['publish_at'] : 0),
		'unpublish_at' => api_time($plan ? $plan['unpublish_at'] : 0),
		'copy_from'    => ($copy_from > 0) ? $copy_from : null,
		'frame'        => $framed
	));

	$saved = api_design_save_as_owner($design_id, $fields, $owner);

	if (!$saved['ok'] || (int)$saved['page_id'] <= 0) {

		api_fail_server(implode(' ', $saved['errors']));

	}

	$page_id = (int)$saved['page_id'];

	// A form inside a component of the copied page, or of the design's header
	// or footer, is shown here too.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_widget_settle.php');

	pg_form_page_settle($page_id, (int)$owner['id']);

	pg_audit_record('create', 'page', $page_id);

	pg_audit_copied('page', $page_id, $copy_from);

	log_activity(lang(array(
		'string' => 'Page ({var:1}) was added to the design {var:2} as a draft through the API by the application {var:3} (key {var:4}).',
		'vars'   => array($name, $design['style_name'], $app['name'], $app['api_key'])
	)), $owner['username']);

	pg_announce('page.created', array('id' => $page_id, 'name' => $name));

	$row = api_row(api_design_page_select() . " WHERE page.page_id = '" . $page_id . "' LIMIT 1");

	api_ok(api_design_page_present(api_design_pages_pending(array($row))[0]), 201);

}

// A page as an assistant reads it. See pg_design_ai_view() for the shape of
// the HTML: data-pg on every element, <pg-keep> for what the page runs rather
// than shows.
function api_design_view_present($page, $tree, $view, $format) {

	$out = array(
		'page_id'      => (int)$page['page_id'],
		'page_name'    => (string)$page['page_name'],
		'design_id'    => (int)$page['style_id'],
		'framework'    => (string)$page['framework'],
		'draft'        => api_design_page_is_draft($page['page_folder']),
		'publish_at'   => api_time(isset($page['publish_at']) ? $page['publish_at'] : 0),
		'unpublish_at' => api_time(isset($page['unpublish_at']) ? $page['unpublish_at'] : 0),
		'node_id'      => (string)$view['node_id'],
		'root_id'      => (string)$view['root_id'],
		'hash'         => pg_design_ai_hash($tree),
		'css'          => (string)$view['css'],
		'css_hash'     => (string)$view['css_hash'],
		'islands'      => (int)$view['islands'],
		'cut'          => (bool)$view['cut'],
		'html'         => ($format === 'outline') ? '' : (string)$view['html'],
		'outline'      => array(),
		'operations'   => pg_design_ai_op_names()
	);

	if ($format !== 'html') {

		foreach ($view['outline'] as $item) {

			$out['outline'][] = api_design_outline_item_present($item);

		}

	}

	return $out;

}

// One element of the outline: where it stands and what it is.
function api_design_outline_item_present($item) {

	return array(
		'id'     => (string)$item['id'],
		'parent' => (string)$item['parent'],
		'depth'  => (int)$item['depth'],
		'type'   => (string)$item['type'],
		'tag'    => (string)$item['tag'],
		'name'   => (string)$item['name'],
		'class'  => (string)$item['class'],
		'text'   => (string)$item['text'],
		'island' => (string)$item['island']
	);

}

function api_design_outline_item_schema() {

	return array(
		'id'     => 'string',
		'parent' => 'string',
		'depth'  => 'integer',
		'type'   => 'string',
		'tag'    => 'string',
		'name'   => 'string',
		'class'  => 'string',
		'text'   => 'string',
		'island' => 'string'
	);

}

function api_design_view_schema() {

	return array(
		'page_id'      => 'integer',
		'page_name'    => 'string',
		'design_id'    => 'integer',
		'framework'    => 'string',
		'draft'        => 'boolean',
		'publish_at'   => 'datetime?',
		'unpublish_at' => 'datetime?',
		'node_id'      => 'string',
		'root_id'      => 'string',
		'hash'         => 'string',
		'css'          => 'string',
		'css_hash'     => 'string',
		'islands'      => 'integer',
		'cut'          => 'boolean',
		'html'         => 'string',
		'outline'      => 'DesignOutlineItem[]',
		'operations'   => 'string[]'
	);

}

// When a page goes on the site and comes off it, as stored (0 for none).
function api_design_page_times($page_id) {

	$row = pg_page_schedule_ready()
		? api_row("SELECT publish_at, unpublish_at FROM page WHERE page_id = '" . (int)$page_id . "' LIMIT 1")
		: null;

	return array(
		'publish_at'   => $row ? (int)$row['publish_at'] : 0,
		'unpublish_at' => $row ? (int)$row['unpublish_at'] : 0
	);

}

function api_design_pages_get($params) {

	api_design_ready();

	$page = api_design_page_or_fail($params['id']);

	$request = api_design_request_for(isset($params['request']) ? $params['request'] : 0, $page);

	$tree = pg_design_ai_base_tree($request, $page);

	if (!$tree) {

		api_fail_server(lang('The page could not be read.'));

	}

	$node = isset($params['node']) ? (string)$params['node'] : '';

	$view = pg_design_ai_view($tree, $node, array('max_html' => isset($params['max_length']) ? (int)$params['max_length'] : 0));

	if (!$view['found']) {

		api_fail_not_found(lang('Element'));

	}

	$page = array_merge($page, api_design_page_times($page['page_id']));

	api_ok(api_design_view_present($page, $tree, $view, isset($params['format']) ? (string)$params['format'] : 'both'));

}

// Who asks for a proposal, as the Studio's gate takes it
// (includes/fn/designer_ai_calls.php): the application's owner, beside them the
// application itself. A device session and an OAuth connection share one
// application row between all the people signed in through it, so each of them
// is that person alone.
function api_design_reader() {

	$app = api_current_app();

	return api_design_user_of($app['owner']) + array('app_id' => (api_current_device() === null) ? (int)$app['id'] : 0);

}

// A proposal the caller reads, or the answer of an id that is not there.
function api_design_proposal_or_fail($id) {

	$row = pg_design_ai_proposal($id);

	if (!$row || !pg_design_ai_proposal_open(api_design_reader(), $row)) {

		api_fail_not_found(lang('Proposal'));

	}

	return $row;

}

// The words of the request behind it (summary, the message it stands under)
// are left out for who does not read them (pg_design_ai_words_open()).
function api_design_proposal_out($row) {

	$out = pg_design_ai_proposal_present($row, true);

	if (!pg_design_ai_words_open(api_design_reader(), $row, pg_design_ai_request((int)$row['request_id']))) {

		$out['summary'] = '';

		$row['message_id'] = 0;

	}

	$compare = pg_design_ai_compare_path($row, $out);

	return array(
		'id'         => $out['id'],
		'request_id' => ($out['request_id'] > 0) ? $out['request_id'] : null,
		'agent'      => $out['agent'],
		'page_id'    => $out['page_id'],
		'page_name'  => $out['page_name'],
		'design_id'  => $out['style_id'],
		'node_id'    => $out['node_id'],
		'summary'    => $out['summary'],
		'status'     => $out['status'],
		'applied_to' => $out['applied_to'],
		'whole_page' => $out['whole_page'],
		'ops'        => $out['ops'],
		'steps'      => $out['steps'],
		'dropped'    => $out['dropped'],
		'removed'    => $out['removed'],
		'check'      => $out['check'],
		// The Studio's browser check (designer_ai_browser.php): what was
		// pressed, the Console's rows, the failed loads; null until a
		// Studio has checked it.
		'browser'    => $out['browser_result'],
		'message_id' => ((int)$row['message_id'] > 0) ? (int)$row['message_id'] : null,
		'compare_url' => ($compare !== '') ? URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/' . $compare : null,
		'created_at' => api_time($out['created_at']),
		'decided_at' => ($out['decided_at'] > 0) ? api_time($out['decided_at']) : null
	);

}

function api_design_proposal_schema() {

	return array(
		'id'         => 'integer',
		'request_id' => 'integer?',
		'agent'      => 'string',
		'page_id'    => 'integer',
		'page_name'  => 'string',
		'design_id'  => 'integer',
		'node_id'    => 'string',
		'summary'    => 'string',
		'status'     => 'string',
		'applied_to' => 'string',
		'whole_page' => 'boolean',
		'ops'        => 'object[]',
		'steps'      => 'string[]',
		'dropped'    => 'string[]',
		'removed'    => 'string[]',
		'check'      => 'object?',
		'browser'    => 'object?',
		'message_id' => 'integer?',
		'compare_url' => 'string?',
		'created_at' => 'datetime?',
		'decided_at' => 'datetime?'
	);

}

function api_design_proposals_create($params) {

	api_design_ready();

	$page = api_design_page_or_fail($params['id']);

	$named = api_design_set_request_id(isset($params['request_id']) ? (int)$params['request_id'] : 0, isset($params['set']) ? (int)$params['set'] : 0);

	if ($named['error'] !== '') {

		api_fail_validation($named['error'], 'set');

	}

	$request = api_design_request_for($named['id'], $page);

	// Asked on a task or in a note: its proposal needs the asker's talk.
	if ($request) {

		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
		ws_ai_cards_load();
		$refused = ws_ai_page_propose_refusal($request);

		if ($refused !== '') {

			api_fail(403, 'forbidden', $refused);

		}

	}

	// set names a set, which only a request for the whole site has.
	if ($request && (isset($params['set']) && ((int)$params['set'] > 0)) && !pg_design_ai_is_site_request($request)) {

		api_fail_validation(lang('set names a request for the whole site; a request about one page is sent as request_id.'), 'set');

	}

	// A set holds at most PG_DESIGN_AI_SITE_PAGES pages, as Pinegrap AI's.
	if ($request && pg_design_ai_is_site_request($request)
		&& !api_design_set_has_room(pg_design_ai_set_rows((int)$request['id']), (int)$page['page_id'])) {

		api_fail_validation(lang(array('string' => 'A request for the whole site changes at most {var:1} pages.', 'vars' => PG_DESIGN_AI_SITE_PAGES)), 'set');

	}

	$app = api_current_app();

	$owner_id = isset($app['owner']['id']) ? (int)$app['owner']['id'] : 0;

	$replaces = isset($params['replaces']) ? (int)$params['replaces'] : 0;

	if (($replaces > 0) && !api_design_proposal_replaceable(pg_design_ai_proposal($replaces), $request, (int)$page['page_id'])) {

		api_fail_validation(lang('replaces names a proposal of the same request and page that still waits.'), 'replaces');

	}

	// The page as the caller read it: operations written against an older
	// page would land on other elements than the ones it meant.
	if (isset($params['hash']) && ((string)$params['hash'] !== '')) {

		$base = pg_design_ai_base_tree($request, $page);

		if ($base && !hash_equals(pg_design_ai_hash($base), (string)$params['hash'])) {

			api_fail(409, 'design_page_changed', lang('The page has changed since it was read. Read it again and repeat the change.'), 'hash');

		}

		// Who sends the hash of the page as it is now read its CSS with it.
		if ($base) {

			require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_css.php');
			$params['ops'] = pg_design_ai_css_ops_read($params['ops'], $base);

		}

	}

	// Checked in full before anything is kept: every operation has to find
	// what it names, and the page it makes has to be a valid page. The index
	// of the operation that failed is in the field name.
	$check = pg_design_ai_proposal_create(array(
		'page_id' => (int)$page['page_id'],
		'ops'     => $params['ops'],
		'request' => $request,
		'dry_run' => true
	));

	if (!$check['ok']) {

		api_design_proposal_fail($check, ($check['op'] >= 0) ? 'ops[' . $check['op'] . ']' : 'ops');

	}

	api_dry_run_stop('created', 'design_proposal', array(
		'page_id' => (int)$page['page_id'],
		'steps'   => $check['result']['lines'],
		'dropped' => $check['result']['dropped'],
		'removed' => $check['result']['removed']
	));

	$created = pg_design_ai_proposal_create(array(
		'page_id'      => (int)$page['page_id'],
		'ops'          => $params['ops'],
		'summary'      => isset($params['summary']) ? (string)$params['summary'] : '',
		'node_id'      => isset($params['node']) ? (string)$params['node'] : ($request ? (string)$request['node_id'] : ''),
		'request'      => $request,
		'agent'        => $request ? 'claude' : 'app',
		'app_id'       => isset($app['id']) ? (int)$app['id'] : 0,
		'requested_by' => $request ? (int)$request['requested_by'] : $owner_id,
		'channel_id'   => $request ? (int)$request['channel_id'] : 0
	));

	if (!$created['ok']) {

		api_design_proposal_fail($created, 'ops');

	}

	if (function_exists('log_activity')) {

		log_activity(lang(array('string' => 'a change of the page {var:1} was proposed', 'vars' => $page['page_name'])) . ' (' . lang('API') . ': ' . (isset($app['name']) ? (string)$app['name'] : '') . ')', isset($app['owner']['username']) ? (string)$app['owner']['username'] : '');

	}

	if ($replaces > 0) {

		// Applied or set aside in the meantime, it stays as it was decided.
		db_q("UPDATE design_proposals SET status = 'dismissed', error = ?, decided_at = ? WHERE id = ? AND status = 'pending'", array(lang('Replaced'), time(), $replaces));

	}

	$look = null;

	// A workspace request's proposal is looked at, in the rounds of looking
	// and mending the request has.
	if ($request) {

		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/design_look.php');
		$look = ws_design_look_claude($request, (int)$created['id'], (int)$page['page_id'], (array)$params['ops']);

	}

	api_ok(array_merge(api_design_proposal_out(pg_design_ai_proposal($created['id'])), array(
		'look'     => $look ? $look['look'] : '',
		'warnings' => $look ? $look['warnings'] : array()
	)), 201);

}

// May this proposal's place be taken by another one of the request: its own,
// for the same page, and nobody has decided on it. Pure.
function api_design_proposal_replaceable($row, $request, $page_id) {

	return is_array($row) && is_array($request)
		&& ((int)$row['request_id'] === (int)$request['id'])
		&& ((int)$row['page_id'] === (int)$page_id)
		&& ((string)$row['status'] === 'pending');

}

// What POST /design/pages/{id}/proposals answers: the proposal, and the look
// taken at it for a workspace request.
function api_design_proposal_made_schema() {

	return api_design_proposal_schema() + array('look' => 'string', 'warnings' => 'string[]');

}

// The request a proposal names: request_id, or set (the id of a request
// for the whole site, whose set it joins). Both may be sent only alike.
function api_design_set_request_id($request_id, $set) {

	$request_id = max(0, (int)$request_id);
	$set = max(0, (int)$set);

	if (($request_id > 0) && ($set > 0) && ($request_id !== $set)) {

		return array('id' => 0, 'error' => lang('set and request_id name two requests; send one of them.'));

	}

	return array('id' => ($set > 0) ? $set : $request_id, 'error' => '');

}

// Whether a set may take a proposal for this page: one it already
// proposes, or a new one while it has fewer than the limit's pages.
function api_design_set_has_room($rows, $page_id, $limit = PG_DESIGN_AI_SITE_PAGES) {

	$places = array();

	foreach ((array)$rows as $row) {

		$places[pg_design_ai_place_key((int)$row['page_id'], pg_design_ai_proposal_component_id($row))] = true;

	}

	return isset($places[pg_design_ai_place_key((int)$page_id)]) || (count($places) < (int)$limit);

}

// GET /design/search: find_text of the designer's Assistant
// (pg_design_ai_site_find()) for an agent working through the API.
function api_design_search($params) {

	api_design_ready();

	$request = null;

	if (isset($params['request']) && ((int)$params['request'] > 0)) {

		// Read through the page the request was asked on, so the editor
		// tab's words are searched there.
		$asked = pg_design_ai_request((int)$params['request']);
		$page = $asked ? pg_design_ai_page((int)$asked['page_id']) : null;

		$request = api_design_request_for((int)$params['request'], $page ? $page : array('page_id' => 0));

		if (!pg_design_ai_is_site_request($request)) {

			api_fail_validation(lang('request names a request for the whole site.'), 'request');

		}

	}

	$found = pg_design_ai_site_find($request, array('words' => isset($params['q']) ? (string)$params['q'] : ''));

	if (isset($found['error'])) {

		api_fail_validation(lang('Give words of at least two characters.'), 'q');

	}

	api_ok(api_design_search_out($found));

}

// find_text's answer as the API gives it: a page's place and a shared
// component's place carry the same fields, the other one's null.
function api_design_search_out($found) {

	$places = array();

	foreach ((array)(isset($found['places']) ? $found['places'] : array()) as $place) {

		$component = isset($place['component_id']);

		$places[] = array(
			'page_id'        => $component ? null : (int)$place['page_id'],
			'page_name'      => $component ? null : (string)$place['page'],
			'component_id'   => $component ? (int)$place['component_id'] : null,
			'component_name' => $component ? (string)$place['component'] : null,
			'node_id'        => (string)$place['node'],
			'text'           => (string)$place['text'],
			'designs'        => isset($place['designs']) ? $place['designs'] : (isset($place['design']) ? array((string)$place['design']) : array()),
			'open_design'    => isset($place['open_design']) ? (bool)$place['open_design'] : null
		);

	}

	return array(
		'q'      => isset($found['words']) ? (string)$found['words'] : '',
		'count'  => count($places),
		'more'   => isset($found['limit']),
		'places' => $places
	);

}

function api_design_search_schema() {

	return array(
		'q'      => 'string',
		'count'  => 'integer',
		'more'   => 'boolean',
		'places' => 'DesignSearchPlace[]'
	);

}

function api_design_search_place_schema() {

	return array(
		'page_id'        => 'integer?',
		'page_name'      => 'string?',
		'component_id'   => 'integer?',
		'component_name' => 'string?',
		'node_id'        => 'string',
		'text'           => 'string',
		'designs'        => 'string[]',
		'open_design'    => 'boolean?'
	);

}

// A refused proposal answers 422 with the designer's own code where the
// check names one (pg_design_ai_apply_ops()), so each case carries its hint.
// Each code is written out, so tools/check_api_schema.php finds it answered.
function api_design_proposal_fail($check, $field) {

	$message = (string)$check['error'];

	switch (api_design_proposal_code(isset($check['code']) ? (string)$check['code'] : '')) {

		case 'design_node_unknown':
			api_fail(422, 'design_node_unknown', $message, $field);
			break;

		case 'design_keep_inside':
			api_fail(422, 'design_keep_inside', $message, $field);
			break;

		case 'design_text_not_found':
			api_fail(422, 'design_text_not_found', $message, $field);
			break;

		// The page's CSS is not the one the css operation was written for.
		case 'design_page_changed':
			api_fail(409, 'design_page_changed', $message, $field);
			break;

		case 'design_op_invalid':
			api_fail(422, 'design_op_invalid', $message, $field);
			break;

		case 'design_page_invalid':
			api_fail(422, 'design_page_invalid', $message, $field);
			break;

		default:
			api_fail_validation($message, $field);

	}

}

// The error code of a refused proposal: one of the designer's, or
// validation_failed for any other.
function api_design_proposal_code($code) {

	return in_array($code, array('design_node_unknown', 'design_keep_inside', 'design_text_not_found', 'design_op_invalid', 'design_page_invalid', 'design_page_changed'), true) ? $code : 'validation_failed';

}

function api_design_proposals_list($params) {

	api_design_ready();

	$page = api_design_page_or_fail($params['id']);

	$where = "page_id = '" . (int)$page['page_id'] . "' AND " . PG_DESIGN_AI_ROWS;

	if (isset($params['status']) && $params['status'] !== '' && $params['status'] !== 'all') {

		$where .= " AND status = '" . escape($params['status']) . "'";

	}

	$out = array();

	$reader = api_design_reader();

	$ids = array();

	require_once(PG_FUNCTIONS_DIR . '/includes/api/list_order.php');

	$cursor = api_list_cursor($params, true);

	$below = $cursor ? max(1, $cursor['i']) : 0;

	// The 50 are counted among the ones the caller reads, so older rows are
	// looked at until they are full and one more is found.
	do {

		$rows = api_rows("SELECT " . API_DESIGN_PROPOSAL_PLACE . " FROM design_proposals WHERE " . $where . (($below > 0) ? " AND id < '" . $below . "'" : '') . " ORDER BY id DESC LIMIT 200");

		foreach (pg_design_ai_proposals_open($reader, $rows) as $row) {

			$ids[] = (int)$row['id'];

		}

		$below = $rows ? (int)$rows[count($rows) - 1]['id'] : 0;

	} while ((count($ids) <= 50) && (count($rows) === 200));

	foreach ($ids ? api_rows("SELECT * FROM design_proposals WHERE id IN (" . implode(',', array_slice($ids, 0, 50)) . ") ORDER BY id DESC") : array() as $row) {

		$out[] = api_design_proposal_out($row);

	}

	api_ok_list($out, 50, (count($ids) > 50) ? api_list_cursor_encode(0, $ids[49], true) : null);

}

function api_design_proposals_get($params) {

	api_design_ready();

	$row = api_design_proposal_or_fail($params['id']);

	api_ok(api_design_proposal_out($row));

}

// An application applies its own change of a page's words. Anything else a
// proposal changes waits for a designer; the write is the one a designer's
// Apply makes (pg_design_ai_apply_to_page()), in the owner's name, so it is
// taken back the same way.
function api_design_proposals_apply($params) {

	api_design_ready();

	$row = api_design_proposal_or_fail($params['id']);

	$app = api_design_designer_or_fail(lang('Only designers can apply a page change.'));

	$owner = $app['owner'];

	switch (pg_design_ai_app_apply_refusal($row, isset($app['id']) ? (int)$app['id'] : 0, (int)$owner['id'])) {

		case 'proposal_not_yours':
			api_fail(409, 'proposal_not_yours', lang('Only the application that made this proposal can apply it here; a designer applies the others.'));
			break;

		case 'proposal_closed':
			api_fail(409, 'proposal_closed', lang('This proposal is closed.'));
			break;

		case 'proposal_not_words':
			api_fail(409, 'proposal_not_words', lang('This proposal changes more than words, so a designer applies it in the Page Design Studio.'));
			break;

	}

	$page = api_design_page_or_fail($row['page_id']);

	api_design_page_free_or_fail($page);

	// Checked against the page as it is now, as the apply does.
	$tree = pg_design_ai_tree($page['tree_json']);

	// Words written with a link, a class or a style of their own change the
	// layout, which a designer applies.
	if ($tree && !pg_design_ai_ops_keep_markup($tree, $row['ops'])) {

		api_fail(409, 'proposal_not_words', lang('This proposal changes more than words, so a designer applies it in the Page Design Studio.'));

	}

	// The plan a designer's Apply and its preview read, so the dry run
	// answers what the real call writes.
	$check = pg_design_ai_apply_plan(api_design_user_of($owner), $row, pg_design_ai_apply_target_page($row));

	if (!$check['ok'] && ($check['code'] === 'held')) {

		api_design_page_free_or_fail($page);

	}

	if (!$check['ok']) {

		// The real call keeps the verdict, as a designer's Apply does.
		if (!api_dry_run_requested()) {

			pg_design_ai_mark_stale($row['id'], ($check['stale'] !== '') ? $check['stale'] : 'page changed');
			pg_design_ai_job_told((array)pg_design_ai_proposal($row['id']));

		}

		api_fail(409, 'proposal_stale', lang('The proposal no longer fits the page as it is now; ask again.'));

	}

	api_dry_run_stop('applied', 'design_proposal', array(
		'id'      => (int)$row['id'],
		'page_id' => (int)$page['page_id'],
		'steps'   => $check['steps']
	));

	// The design save writes its log lines in the name of the signed-in
	// person.
	$had_name = isset($_SESSION) && array_key_exists('sessionusername', $_SESSION);

	$old_name = $had_name ? $_SESSION['sessionusername'] : null;

	$_SESSION['sessionusername'] = (string)$owner['username'];

	$applied = pg_design_ai_apply_to_page(api_design_user_of($owner), (int)$row['id']);

	if ($had_name) {

		$_SESSION['sessionusername'] = $old_name;

	} else {

		unset($_SESSION['sessionusername']);

	}

	if (!$applied['ok']) {

		$now = pg_design_ai_proposal($row['id']);

		if ($now && ($now['status'] === 'stale')) {

			api_fail(409, 'proposal_stale', lang('The proposal no longer fits the page as it is now; ask again.'));

		}

		api_design_page_free_or_fail($page);

		api_fail_server($applied['error']);

	}

	api_design_words_audited($page);

	log_activity(lang(array(
		'string' => 'Page ({var:1}) had its words changed through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($page['page_name'], isset($app['name']) ? (string)$app['name'] : '', isset($app['api_key']) ? (string)$app['api_key'] : '')
	)), (string)$owner['username']);

	pg_announce('page.updated', array('id' => (int)$page['page_id'], 'name' => (string)$page['page_name']));

	api_ok(api_design_proposal_out(pg_design_ai_proposal($row['id'])));

}

// The trail's line of a page whose text an application wrote. The text itself
// stands in the page's versions; the line says whose hand wrote it.
function api_design_words_audited($page) {

	return pg_audit('update', 'page', (int)$page['page_id'], array(), array('page_text' => 'changed'), (string)$page['page_name']);

}

// When a page goes on the site and comes off it again. The times go through
// the design save like the editor's Page Settings › Schedule: a publish time
// ahead keeps the page a draft until then (and takes a page on the site off it
// now), a time that has come is carried out by this save, the general job
// carries out the rest (pg_page_schedule_run()).
function api_design_pages_update($params) {

	api_design_ready();

	$page = api_design_page_or_fail($params['id']);

	$app = api_design_designer_or_fail(lang('Only designers can set when a page goes on the site.'));

	$times = api_design_times_in($params);

	if (!$times) {

		api_fail_validation(lang('Send publish_at, unpublish_at or both.'));

	}

	$stored = api_row("SELECT page_home, publish_at, unpublish_at FROM page WHERE page_id = '" . (int)$page['page_id'] . "' LIMIT 1");

	$plan = api_design_times_plan_or_fail($times, $stored, api_design_page_is_draft($page['page_folder']),
		((string)$stored['page_home'] === 'yes'), $page['page_name'], false);

	$changes = array();

	foreach ($times as $field => $time) {

		$changes['page_' . $field] = $time;

	}

	$owner = $app['owner'];

	$user = api_design_user_of($owner);

	// The folder of a draft whose own is gone is a person's to choose first.
	if (!empty($times['publish_at']) && api_design_page_is_draft($page['page_folder'])) {

		$said = pg_page_draft_folder_said($page['page_id'], $page['page_name']);

		if ($said['refusal'] !== '') {

			api_fail_validation($said['refusal'], 'publish_at');

		}

	}

	$check = api_design_rewrite_or_fail(pg_page_rewrite($page, $changes, $user, true));

	api_dry_run_stop('updated', 'design_page', array(
		'id'           => (int)$page['page_id'],
		'draft'        => (bool)$check['draft'],
		'publish_at'   => api_time($plan['publish_at']),
		'unpublish_at' => api_time($plan['unpublish_at']),
		'warnings'     => array_values($check['warnings'])
	));

	$saved = pg_page_rewrite($page, $changes, $user, false);

	if (!$saved['ok']) {

		api_fail_server($saved['error']);

	}

	$now = api_row("SELECT publish_at, unpublish_at FROM page WHERE page_id = '" . (int)$page['page_id'] . "' LIMIT 1");

	pg_audit('update', 'page', (int)$page['page_id'], array('publish_at' => $stored['publish_at'], 'unpublish_at' => $stored['unpublish_at']), (array)$now, (string)$page['page_name']);

	log_activity(lang(array(
		'string' => 'The publish times of the page ({var:1}) were set through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($page['page_name'], $app['name'], $app['api_key'])
	)), $owner['username']);

	pg_announce('page.updated', array('id' => (int)$page['page_id'], 'name' => (string)$page['page_name']));

	$row = api_row(api_design_page_select() . " WHERE page.page_id = '" . (int)$page['page_id'] . "' LIMIT 1");

	api_ok(api_design_page_present(api_design_pages_pending(array($row))[0]));

}

// A clean 503 where the revisions table is not there yet.
function api_design_revisions_ready() {

	if (!pg_page_revisions_ready()) {

		api_fail(503, 'service_unavailable', lang('This site has not been upgraded to the version that keeps page revisions.'));

	}

}

// One published revision of a page, without its layout. name and title are the
// page's as they were when it was published.
function api_design_revision_present($row) {

	$settings = isset($row['settings']) && is_array($row['settings']) ? $row['settings'] : array();

	return array(
		'revision_no'     => (int)$row['revision_no'],
		'source'          => (string)$row['source'],
		'name'            => isset($settings['page_name']) ? (string)$settings['page_name'] : null,
		'title'           => isset($settings['page_title']) ? (string)$settings['page_title'] : null,
		'user_id'         => ((int)$row['user_id'] > 0) ? (int)$row['user_id'] : null,
		'user'            => ((string)$row['user_username'] !== '') ? (string)$row['user_username'] : null,
		'size'            => (int)$row['size'],
		'created_at'      => api_time($row['created_at']),
		'created_at_unix' => (int)$row['created_at']
	);

}

function api_design_revision_schema() {

	return array(
		'revision_no'     => 'integer',
		'source'          => 'string',
		'name'            => 'string?',
		'title'           => 'string?',
		'user_id'         => 'integer?',
		'user'            => 'string?',
		'size'            => 'integer',
		'created_at'      => 'datetime?',
		'created_at_unix' => 'integer'
	);

}

function api_design_revisions_list($params) {

	api_design_ready();

	api_design_revisions_ready();

	$page = api_design_page_or_fail($params['id']);

	$limit = (int)$params['limit'];

	$before = 0;

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$before = (int)$cursor['i'];

	}

	$rows = pg_page_revisions_list($page['page_id'], $limit + 1, $before);

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_cursor_encode((int)$last['revision_no'], (int)$last['revision_no']);

	}

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_design_revision_present($row);

	}

	api_ok_list($out, $limit, $next);

}

// What a restore answers with: the page as it is now (api_design_page_present()),
// the revision it was put back to and the revision the restore itself was
// recorded as.
function api_design_restore_present($page, $restored_from, $revision_no, $changed, $warnings) {

	return array(
		'page'          => $page,
		'restored_from' => (int)$restored_from,
		'revision_no'   => ((int)$revision_no > 0) ? (int)$revision_no : null,
		'changed'       => (bool)$changed,
		'warnings'      => array_values((array)$warnings)
	);

}

function api_design_restore_schema() {

	return array(
		'page'          => 'DesignPage',
		'restored_from' => 'integer',
		'revision_no'   => 'integer?',
		'changed'       => 'boolean',
		'warnings'      => 'string[]'
	);

}

// Puts a published revision's layout back on the page, as the editor's
// History panel does when the loaded revision is published again: a new
// publish, recorded with the source 'restore'. The page's settings, its
// draft state and its times stay as they are now.
function api_design_revisions_restore($params) {

	api_design_ready();

	api_design_revisions_ready();

	$page = api_design_page_or_fail($params['id']);

	$app = api_design_designer_or_fail(lang('Only designers can restore a revision of a page.'));

	$revision = pg_page_revision_get($page['page_id'], $params['no']);

	if (!$revision) {

		api_fail_not_found(lang('Revision'));

	}

	$owner = $app['owner'];

	$user = api_design_user_of($owner);

	// The page already has this layout: nothing to put back, and nothing is
	// written or recorded.
	$plan = pg_page_revision_restore($page, $revision, $user, true);

	$check = api_design_rewrite_or_fail($plan, 'no');

	$changed = $plan['changed'];

	api_dry_run_stop('restored', 'design_page', array(
		'id'            => (int)$page['page_id'],
		'restored_from' => (int)$revision['revision_no'],
		'changed'       => $changed,
		'draft'         => (bool)$check['draft'],
		'warnings'      => array_values($check['warnings'])
	));

	$warnings = array();

	$revision_no = 0;

	if ($changed) {

		$done = pg_page_revision_restore($page, $revision, $user, false);

		if (!$done['ok']) {

			api_fail_server($done['error']);

		}

		$saved = $done['saved'];

		$warnings = $saved['warnings'];

		$revision_no = isset($saved['revision_no']) ? (int)$saved['revision_no'] : 0;

		api_design_words_audited($page);

		log_activity(lang(array(
			'string' => 'Page ({var:1}) was restored to revision {var:2} through the API by the application {var:3} (key {var:4}).',
			'vars'   => array($page['page_name'], (int)$revision['revision_no'], $app['name'], $app['api_key'])
		)), $owner['username']);

		pg_announce('page.updated', array('id' => (int)$page['page_id'], 'name' => (string)$page['page_name']));

	}

	$row = api_row(api_design_page_select() . " WHERE page.page_id = '" . (int)$page['page_id'] . "' LIMIT 1");

	api_ok(api_design_restore_present(api_design_page_present(api_design_pages_pending(array($row))[0]), $revision['revision_no'], $revision_no, $changed, $warnings));

}

// Share links of a design's prototype (includes/fn/prototype_links.php):
// listed, made and revoked by an application whose owner is an administrator
// or a designer, as in the editor's Share prototype dialog. None of the three
// routes is an MCP tool ('mcp' => false): no AI app mints a public link to
// pages that are not on the site. The address of a link is answered when it
// is made, and to a retry of that request; the editor can show it again to a
// designer.
function api_design_prototype_links_ready() {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_links.php');

	if (!pg_proto_links_ready()) {

		api_fail(503, 'service_unavailable', lang('This site has not been upgraded to the version that shares prototypes.'));

	}

}

// The design a link belongs to, or 404.
function api_design_prototype_design_or_fail($id) {

	$name = pg_proto_link_design_name($id);

	if ($name === null) {

		api_fail_not_found(lang('Design'));

	}

	return $name;

}

// One link, with nothing that opens it (pg_proto_link_summary()).
function api_design_prototype_link_present($row, $now) {

	$link = pg_proto_link_summary($row, $now);

	return array(
		'id'              => $link['id'],
		'design_id'       => $link['style_id'],
		'audience'        => $link['audience'],
		'start_page_id'   => ($link['start_page_id'] > 0) ? $link['start_page_id'] : null,
		'hint'            => $link['hint'],
		'password'        => $link['password'],
		'password_locked' => $link['locked'],
		'allow_comments'  => $link['comments'],
		'approval'        => $link['approval'],
		'publish_rule'    => $link['publish_rule'],
		'approver_name'   => ($link['approver_name'] !== '') ? $link['approver_name'] : null,
		'answer_by'       => ($link['answer_by'] !== '') ? $link['answer_by'] : null,
		'state'           => $link['state'],
		'expires_at'      => api_time($link['expires_at']),
		'uses'            => $link['uses'],
		'last_used_at'    => api_time($link['last_used_at']),
		'created_by'      => ($link['created_by'] > 0) ? $link['created_by'] : null,
		'created_at'      => api_time($link['created_at']),
		'revoked_at'      => api_time($link['revoked_at'])
	);

}

// What api_design_prototype_link_present() returns.
function api_design_prototype_link_schema() {

	return array(
		'id'              => 'integer',
		'design_id'       => 'integer',
		'audience'        => 'string',
		'start_page_id'   => 'integer?',
		'hint'            => 'string',
		'password'        => 'boolean',
		'password_locked' => 'boolean',
		'allow_comments'  => 'boolean',
		'approval'        => 'boolean',
		'publish_rule'    => 'boolean',
		'approver_name'   => 'string?',
		'answer_by'       => 'date?',
		'state'           => 'string',
		'expires_at'      => 'datetime?',
		'uses'            => 'integer',
		'last_used_at'    => 'datetime?',
		'created_by'      => 'integer?',
		'created_at'      => 'datetime?',
		'revoked_at'      => 'datetime?'
	);

}

// What a new link answers with: its address (null on a retry answered from
// its Idempotency-Key record when the site's key cannot read the token back,
// api_design_prototype_link_restore()), and the link.
function api_design_prototype_link_created_schema() {

	return array(
		'url'  => 'string?',
		'link' => 'DesignPrototypeLink'
	);

}

// A create answer read from its Idempotency-Key record, which keeps url null
// ('idempotency_redact'), with the address filled in again: $row is the link
// the record names and $url its address read back ('' when it cannot be).
// Only for that link, still of the design the record names.
function api_design_prototype_link_replayed($stored, $row, $url) {

	if (!is_array($stored) || !array_key_exists('url', $stored) || ($stored['url'] !== null) || !isset($stored['link']['id'], $stored['link']['design_id'])) {

		return $stored;

	}

	if (!is_array($row) || ((int)$row['id'] !== (int)$stored['link']['id']) || ((int)$row['style_id'] !== (int)$stored['link']['design_id']) || ((string)$url === '')) {

		return $stored;

	}

	$stored['url'] = (string)$url;

	return $stored;

}

// The create route's 'idempotency_restore' function: a retry answered from
// its record gets the address the first answer carried, read back from the
// link's row, where the token is sealed with the site key
// (pg_proto_link_token()), so the record never holds it. The replay runs
// before the handler, so the owner check is made again here; url stays null
// for an owner who is no longer an administrator or a designer, and when the
// token cannot be read back (no key, or a key changed since).
function api_design_prototype_link_restore($stored) {

	if (!is_array($stored) || !isset($stored['link']['id'])) {

		return $stored;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_links.php');

	$app = api_current_app();

	if (!pg_proto_links_ready() || !pg_designer_is_full($app['owner'])) {

		return $stored;

	}

	$row = pg_proto_link_get($stored['link']['id']);

	$token = is_array($row) ? pg_proto_link_token($row) : '';

	return api_design_prototype_link_replayed($stored, $row, ($token !== '') ? pg_proto_link_url($token) : '');

}

// The password of a new link as the plan is handed it, from the body as sent:
// the router trims a string, which would make one of spaces alone no password
// at all and drop the spaces around another, while the editor and the
// password form take it as typed. Not sent or null is no password; a number
// is read as its digits, as the router reads one for a text field; anything
// else (a list, an object, true or false) goes on as it came, and the plan
// refuses it instead of the link being made with no password.
function api_design_prototype_link_password($input) {

	if (!is_array($input) || !array_key_exists('password', $input) || ($input['password'] === null)) {

		return '';

	}

	$value = $input['password'];

	return (is_int($value) || is_float($value)) ? (string)$value : $value;

}

// The line the Site Log adds after a link's own words: the application.
function api_design_prototype_via($app) {

	return ' ' . lang(array('string' => '(through the API by the application {var:1})', 'vars' => array(isset($app['name']) ? (string)$app['name'] : '')));

}

function api_design_prototype_links_list($params) {

	api_design_prototype_links_ready();

	api_design_designer_or_fail(lang('Only administrators and designers can share a prototype.'));

	$design_id = (int)$params['id'];

	api_design_prototype_design_or_fail($design_id);

	$where = array("style_id = '" . $design_id . "'");

	if (empty($params['revoked'])) {

		$where[] = "revoked_at = 0";

	}

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$where[] = "id < '" . (int)$cursor['i'] . "'";

	}

	$limit = (int)$params['limit'];

	$rows = api_rows("SELECT * FROM prototype_links WHERE " . implode(' AND ', $where) . " ORDER BY id DESC LIMIT " . ($limit + 1));

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_cursor_encode((int)$last['id'], (int)$last['id']);

	}

	$now = time();

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_design_prototype_link_present($row, $now);

	}

	api_ok_list($out, $limit, $next);

}

function api_design_prototype_links_create($params) {

	api_design_prototype_links_ready();

	$app = api_design_designer_or_fail(lang('Only administrators and designers can share a prototype.'));

	$design_id = (int)$params['id'];

	api_design_prototype_design_or_fail($design_id);

	$draft_ids = array();

	foreach (pg_proto_design_pages($design_id) as $page) {

		$draft_ids[] = (int)$page['id'];

	}

	$now = time();

	// The password as sent, not as the router trimmed it.
	$password = api_design_prototype_link_password(api_request_input());

	$plan = pg_proto_link_plan(array(
		'audience'      => isset($params['audience']) ? $params['audience'] : '',
		'start_page_id' => isset($params['start_page_id']) ? (int)$params['start_page_id'] : 0,
		'duration'      => isset($params['duration']) ? (int)$params['duration'] : 0,
		'password'      => $password,
		'allow_comments' => !empty($params['allow_comments'])
	), $draft_ids, array_keys(pg_proto_link_durations()), $now);

	$asks = !empty($params['approval']);

	// A site whose schema keeps no verdicts refuses the switch rather than
	// making a link that asks nothing.
	if ($plan['ok'] && $asks && !(pg_proto_comments_ready() && pg_proto_approval_ready())) {

		api_fail_validation(pg_proto_link_error_message('approval_ready'), 'approval');

	}

	$plan = pg_proto_link_plan_approval($plan, array(
		'approval'       => $asks,
		'approver_name'  => isset($params['approver_name']) ? $params['approver_name'] : '',
		'approver_email' => isset($params['approver_email']) ? $params['approver_email'] : '',
		'answer_by'      => isset($params['answer_by']) ? $params['answer_by'] : '',
		'publish_rule'   => !empty($params['publish_rule'])
	), $now);

	if (!$plan['ok']) {

		api_fail_validation(pg_proto_link_error_message($plan['error']), ($plan['error'] === 'no_drafts') ? 'id' : $plan['field']);

	}

	// A site whose schema has no comments yet refuses the switch rather than
	// making a link without it.
	if (($plan['link']['allow_comments'] === 1) && !pg_proto_comments_ready()) {

		api_fail_validation(lang('This site has not been upgraded to the version that takes prototype comments.'), 'allow_comments');

	}

	api_dry_run_stop('created', 'design_prototype_link', array(
		'design_id'     => $design_id,
		'audience'      => $plan['link']['audience'],
		'start_page_id' => ($plan['link']['start_page_id'] > 0) ? $plan['link']['start_page_id'] : null,
		'expires_at'    => api_time($plan['link']['expires_at']),
		'password'      => ($plan['link']['password'] !== ''),
		'allow_comments' => ($plan['link']['allow_comments'] === 1),
		'approval'       => ($plan['link']['approval'] === 1),
		'publish_rule'   => ($plan['link']['publish_rule'] === 1),
		'approver_name'  => $plan['link']['approver_name'],
		'answer_by'      => ($plan['link']['answer_by'] !== '') ? $plan['link']['answer_by'] : null
	));

	$owner = $app['owner'];

	$made = pg_proto_link_issue($design_id, $plan['link'], (int)$owner['id'], (string)$owner['username'], api_design_prototype_via($app));

	if ($made === null) {

		api_fail_server(lang('The link could not be made.'));

	}

	api_ok(array('url' => pg_proto_link_url($made['token']), 'link' => api_design_prototype_link_present($made['row'], $now)), 201);

}

function api_design_prototype_links_revoke($params) {

	api_design_prototype_links_ready();

	$app = api_design_designer_or_fail(lang('Only administrators and designers can share a prototype.'));

	$design_id = (int)$params['id'];

	api_design_prototype_design_or_fail($design_id);

	$row = pg_proto_link_get($params['link_id']);

	if (($row === null) || ((int)$row['style_id'] !== $design_id)) {

		api_fail_not_found(lang('Link'));

	}

	$now = time();

	api_dry_run_stop('revoked', 'design_prototype_link', array(
		'id'      => (int)$row['id'],
		'changed' => ((int)$row['revoked_at'] === 0)
	));

	$owner = $app['owner'];

	pg_proto_link_revoke($row, (int)$owner['id'], (string)$owner['username'], api_design_prototype_via($app));

	api_ok(api_design_prototype_link_present(pg_proto_link_get($row['id']), $now));

}

// A design's prototype review, read only (includes/fn/prototype_verdicts.php,
// prototype_comments.php): what guests answered and commented on its share
// links, for an application whose owner is an administrator or a designer.
// Both routes are MCP tools; a guest's words come with no tag or markup
// (pg_proto_event_words()), as the events carry them. A site not upgraded to
// keep them answers an empty list.

// One verdict: $fingerprints holds the drafts' fingerprints now (page id =>
// sha1), $current the ids of the verdicts that stand (id => true).
function api_design_prototype_verdict_present($row, $fingerprints, $current) {

	$page_id = (int)$row['page_id'];

	$state = pg_proto_verdict_state($row, isset($fingerprints[$page_id]) ? (string)$fingerprints[$page_id] : '');

	return array(
		'id'         => (int)$row['id'],
		'design_id'  => (int)$row['style_id'],
		'page_id'    => $page_id,
		'link_id'    => (int)$row['link_id'],
		'verdict'    => $state['state'],
		'current'    => !empty($current[(int)$row['id']]),
		'older'      => $state['older'],
		'name'       => pg_proto_event_words($row['author_name'], false),
		'note'       => pg_proto_event_words($row['note'], true),
		'created_at' => api_time($row['created_at'])
	);

}

// What api_design_prototype_verdict_present() returns.
function api_design_prototype_verdict_schema() {

	return array(
		'id'         => 'integer',
		'design_id'  => 'integer',
		'page_id'    => 'integer',
		'link_id'    => 'integer',
		'verdict'    => 'string',
		'current'    => 'boolean',
		'older'      => 'boolean',
		'name'       => 'string',
		'note'       => 'string',
		'created_at' => 'datetime?'
	);

}

// One comment: a guest's name and words as data, the team's as written.
function api_design_prototype_comment_present($row) {

	$outside = ((int)$row['user_id'] === 0);

	return array(
		'id'          => (int)$row['id'],
		'design_id'   => (int)$row['style_id'],
		'page_id'     => (int)$row['page_id'],
		'link_id'     => (int)$row['link_id'],
		'parent_id'   => ((int)$row['parent_id'] > 0) ? (int)$row['parent_id'] : null,
		'node'        => (string)$row['node_id'],
		'x'           => ((int)$row['pos_x']) / 100,
		'y'           => ((int)$row['pos_y']) / 100,
		'outside'     => $outside,
		'name'        => $outside ? pg_proto_event_words($row['author_name'], false) : (string)$row['author_name'],
		'text'        => $outside ? pg_proto_event_words($row['body'], true) : (string)$row['body'],
		'created_at'  => api_time($row['created_at']),
		'resolved_at' => api_time($row['resolved_at'])
	);

}

// What api_design_prototype_comment_present() returns.
function api_design_prototype_comment_schema() {

	return array(
		'id'          => 'integer',
		'design_id'   => 'integer',
		'page_id'     => 'integer',
		'link_id'     => 'integer',
		'parent_id'   => 'integer?',
		'node'        => 'string',
		'x'           => 'number',
		'y'           => 'number',
		'outside'     => 'boolean',
		'name'        => 'string',
		'text'        => 'string',
		'created_at'  => 'datetime?',
		'resolved_at' => 'datetime?'
	);

}

// The checks both reads share: $owner, the person they are read for, and the
// design; then the rows of $table for it, filtered and cursor paged by id, newest first ($ready false
// gives none).
function api_design_prototype_review_rows($owner, $params, $table, $ready, $where = array()) {

	require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');

	api_design_prototype_links_ready();

	if (!pg_designer_is_full($owner)) {

		api_fail(403, 'forbidden', lang('Only administrators and designers can share a prototype.'));

	}

	$design_id = (int)$params['id'];

	api_design_prototype_design_or_fail($design_id);

	$limit = (int)$params['limit'];

	if (isset($params['cursor']) && $params['cursor'] !== '') {

		$cursor = api_cursor_decode($params['cursor']);

		if ($cursor === null) {

			api_fail(400, 'invalid_cursor', lang('The cursor is not readable. Start the listing again without one.'), 'cursor');

		}

		$where[] = "id < '" . (int)$cursor['i'] . "'";

	}

	if (!$ready) {

		return array('rows' => array(), 'limit' => $limit, 'next' => null);

	}

	$where[] = "style_id = '" . $design_id . "'";

	foreach (array('page_id', 'link_id') as $key) {

		if (!empty($params[$key])) {

			$where[] = $key . " = '" . (int)$params[$key] . "'";

		}

	}

	$rows = api_rows("SELECT * FROM " . $table . " WHERE " . implode(' AND ', $where) . " ORDER BY id DESC LIMIT " . ($limit + 1));

	$next = null;

	if (count($rows) > $limit) {

		array_pop($rows);

		$last = end($rows);

		$next = api_cursor_encode((int)$last['id'], (int)$last['id']);

	}

	return array('rows' => $rows, 'limit' => $limit, 'next' => $next);

}

// The answers on a design's prototype as $owner may read them, with the page
// of the list: rows, limit, next.
function api_design_prototype_verdicts_read($owner, $params) {

	$read = api_design_prototype_review_rows($owner, $params, 'prototype_verdicts', pg_proto_approval_ready());

	$page_ids = array();
	$pairs = array();

	foreach ($read['rows'] as $row) {

		$page_ids[(int)$row['page_id']] = (int)$row['page_id'];
		$pairs[] = "(link_id = '" . (int)$row['link_id'] . "' AND page_id = '" . (int)$row['page_id'] . "')";

	}

	// The verdict that stands on each link and page is its newest.
	$current = array();

	if ($pairs) {

		foreach (api_rows("SELECT MAX(id) AS id FROM prototype_verdicts WHERE " . implode(' OR ', array_unique($pairs)) . " GROUP BY link_id, page_id") as $newest) {

			$current[(int)$newest['id']] = true;

		}

	}

	$fingerprints = pg_proto_draft_fingerprints($page_ids);

	$out = array();

	foreach ($read['rows'] as $row) {

		$out[] = api_design_prototype_verdict_present($row, $fingerprints, $current);

	}

	return array('rows' => $out) + $read;

}

function api_design_prototype_verdicts_list($params) {

	$read = api_design_prototype_verdicts_read(api_current_app()['owner'], $params);

	api_ok_list($read['rows'], $read['limit'], $read['next']);

}

function api_design_prototype_comments_list($params) {

	$read = api_design_prototype_review_rows(api_current_app()['owner'], $params, 'prototype_comments', pg_proto_comments_ready(), empty($params['resolved']) ? array("resolved_at = 0") : array());

	$out = array();

	foreach ($read['rows'] as $row) {

		$out[] = api_design_prototype_comment_present($row);

	}

	api_ok_list($out, $read['limit'], $read['next']);

}
