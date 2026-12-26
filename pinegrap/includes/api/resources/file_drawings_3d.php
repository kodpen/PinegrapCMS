<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Files - 3D drawings over the API: the guide a recipe is written with, a
 * draft drawn from one (or from an earlier draft and a change), how far it is
 * with the places of its things, and its look. A draft lies under the words
 * of a picture with POST /files/drawings (drawing). What is checked, waited
 * for and told is what the assistants' tools use
 * (includes/workspace/canvas_ai_drawing3d.php), loaded by the call that
 * needs it.
 *
 * The drawing service names a drawing by its recipe, so two applications
 * that send the same one share it. The id an application is given is that
 * name signed for the application and its owner: nobody else's is read,
 * changed or used, and a wrong one is told as an unknown one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

function api_file_drawings_3d_load() {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_drawing_3d.php');

	// The status and code of each refusal.
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude_drawing3d.php');

}

/* ----- Whose a draft is --------------------------------------------------- */

// An application as a draft is held to it: its row and its owner, since the
// people who sign in to one application share its row. Pure.
function api_file_drawing_3d_who($app) {

	return (int)($app['id'] ?? 0) . '-' . (int)($app['owner']['id'] ?? 0);

}

// The id an application is given for a drawing: the drawing service's 32
// letters, then as many that sign them for this application. Pure.
function api_file_drawing_3d_id($drawing, $app, $secret) {

	return $drawing . substr(hash_hmac('sha256', 'file-drawing-3d:' . api_file_drawing_3d_who($app) . ':' . $drawing, (string)$secret), 0, 32);

}

// The drawing an id names for this application, or ''. Pure.
function api_file_drawing_3d_named($id, $app, $secret) {

	if (!is_string($id) || (preg_match('/\A[0-9a-f]{64}\z/', $id) !== 1) || ((string)$secret === '')) {

		return '';

	}

	$drawing = substr($id, 0, 32);

	return hash_equals(api_file_drawing_3d_id($drawing, $app, $secret), $id) ? $drawing : '';

}

// What the ids are signed with; tests hand in their own.
function api_file_drawing_3d_secret($context) {

	return (string)($context['secret'] ?? (defined('ENCRYPTION_KEY') ? ENCRYPTION_KEY : ''));

}

/* ----- What every route asks first ---------------------------------------- */

// The refusal of a call while the site makes no 3D drawings; with $draws also
// while the day's drafts are used up. Null when it may go on.
function api_file_drawing_3d_shut($draws, $context = array()) {

	$shut = ws_canvas_ai_drawing_shut($context);

	return (($shut !== null) && ($draws || ($shut['code'] === 'off'))) ? $shut : null;

}

// The refusal of the day's number as the API tells it: whose number it is, how
// many it holds and when it starts again, as a moment with its zone, since the
// caller's clock is not the site's. more is what stands beside the sentence;
// limit is left out where the drawing service never told it. Any other refusal
// stays as it is.
function api_file_drawing_3d_used_told($told, $context = array()) {

	if (($told['code'] ?? '') !== 'used') {

		return $told;

	}

	$now = (int)($context['now'] ?? time());

	$state = pg_drawing_3d_state($context);

	$by = pg_drawing_3d_used_by($state, 'draft', $now);

	$until = max($state['used_until']['draft'], $state['resets_at']);

	$at = (string)api_time(($until > $now) ? $until : ($now + (int)($told['wait'] ?? 0)));

	$limit = (int)($state['daily']['draft'][($by === 'site') ? 'site_most' : 'most'] ?? 0);

	$told['error'] = pg_drawing_3d_used_text($by, $at)
		. (($limit > 0) ? ' ' . lang(array('string' => 'The day\'s limit for drafts: {var:1}.', 'vars' => array($limit))) : '');

	$told['more'] = (($limit > 0) ? array('limit' => $limit) : array()) + array('resets_at' => $at);

	return $told;

}

// Ends the call with a refusal of the functions the assistants' tools use.
function api_file_drawing_3d_fail($told) {

	$told = api_file_drawing_3d_used_told($told);

	$refusal = ws_api_claude_drawing_refusal($told);

	if ($refusal['wait'] > 0) {

		api_extra_headers('Retry-After', (string)$refusal['wait']);

	}

	api_fail($refusal['status'], $refusal['code'], $told['error'], $refusal['field'], null, null, $told['more'] ?? array());

}

function api_file_drawing_3d_open($draws = false) {

	api_file_drawings_3d_load();

	$shut = api_file_drawing_3d_shut($draws);

	if ($shut !== null) {

		api_file_drawing_3d_fail($shut);

	}

}

/* ----- The day's number --------------------------------------------------- */

// How many drafts are left today: the smaller rest of the licence's number and
// the site's share, as the drawing service last told them, less the drafts
// this site drew since. Null where it told none, or told them of a day that
// has ended. It asks nobody.
function api_file_drawing_3d_left($context = array()) {

	$now = (int)($context['now'] ?? time());

	$state = pg_drawing_3d_state($context);

	if ($state['used_until']['draft'] > $now) {

		return 0;

	}

	$count = ($state['resets_at'] > $now) ? ($state['daily']['draft'] ?? array()) : array();

	$rests = array();

	foreach (array('used' => 'most', 'site_used' => 'site_most') as $used => $most) {

		if (($count[$most] ?? 0) > 0) {

			$rests[] = $count[$most] - $count[$used];

		}

	}

	return $rests ? max(0, min($rests) - api_file_drawing_3d_drawn_since($state['asked'], $context)) : null;

}

// The drafts finished on this site since a time, whoever asked for them: each
// drawing is kept as one file, written anew when it ends.
function api_file_drawing_3d_drawn_since($time, $context) {

	$drawn = 0;

	foreach ((array)glob(pg_drawing_3d_folder($context) . '/*.json') as $path) {

		if ((int)@filemtime($path) <= $time) {

			continue;

		}

		$kept = pg_drawing_3d_kept(basename($path, '.json'), $context);

		if (($kept !== null) && ($kept->kind === 'draft') && (($kept->answer->result ?? null) instanceof stdClass)) {

			$drawn++;

		}

	}

	return $drawn;

}

// Whether an order would be drawn anew, so that it counts in the day: not one
// the drawing service still has, finished or being drawn, which it keeps for a
// day.
function api_file_drawing_3d_is_new($drawing, $context) {

	$now = (int)($context['now'] ?? time());

	if ((int)(pg_drawing_3d_kept_json($drawing . '.logged', $context)->at ?? 0) > ($now - 86400)) {

		return false;

	}

	$kept = pg_drawing_3d_kept($drawing, $context);

	return !(($kept->answer->result ?? null) instanceof stdClass)
		|| ((int)@filemtime(pg_drawing_3d_folder($context) . '/' . $drawing . '.json') <= ($now - 86400));

}

// The Site Log line of a new draft, once for each: the mark beside the drawing
// goes with it.
function api_file_drawing_3d_log($drawing, $app, $context) {

	pg_drawing_3d_keep($drawing . '.logged', (string)json_encode(array('at' => (int)($context['now'] ?? time()))), $context);

	call_user_func($context['site_log'] ?? 'log_activity', lang(array(
		'string' => 'A 3D draft was drawn through the API by the application {var:1} (key {var:2}).',
		'vars'   => array($app['name'], $app['api_key'])
	)), $app['owner']['username']);

}

/* ----- A draft ------------------------------------------------------------ */

// The call of a draft checked, nothing asked of the drawing service.
//
// Answers read (a drawing asked for again), or scene (an object), more and
// field; or a refusal: error, code, field.
function api_file_drawing_3d_order_of($params, $app, $context = array()) {

	$given = array();

	foreach (array('scene', 'from', 'change') as $name) {

		$given[$name] = isset($params[$name]) && ($params[$name] !== '');

	}

	if ($given['scene'] === $given['from']) {

		return array('error' => lang('Send either scene or from, not both and not neither.'), 'code' => 'invalid', 'field' => $given['from'] ? 'from' : 'scene');

	}

	if ($given['scene'] && $given['change']) {

		return array('error' => lang('change goes with from: it says what is new in that draft.'), 'code' => 'invalid', 'field' => 'change');

	}

	$change = $given['change'] ? ws_canvas_ai_drawing_json($params['change']) : new stdClass();

	if ($change === null) {

		return ws_canvas_ai_drawing_unread('change');

	}

	if ($given['scene']) {

		$scene = ws_canvas_ai_drawing_json($params['scene']);

		return ($scene === null) ? ws_canvas_ai_drawing_unread('scene') : array('scene' => $scene, 'more' => array(), 'field' => 'scene');

	}

	$drawing = api_file_drawing_3d_named($params['from'], $app, api_file_drawing_3d_secret($context));

	$kept = pg_drawing_3d_kept($drawing, $context);

	if ($kept === null) {

		return array('error' => api_file_drawing_3d_unknown(), 'code' => 'missing', 'field' => 'from');

	}

	if (!get_object_vars($change)) {

		return array('read' => $drawing);

	}

	$scene = $kept->answer->result->scene ?? null;

	if (!($scene instanceof stdClass)) {

		return array('error' => api_file_drawing_3d_unfinished(), 'code' => 'missing', 'field' => 'from');

	}

	return array('scene' => $scene, 'more' => array('change' => $change), 'field' => 'change');

}

function api_file_drawing_3d_unknown() {

	return lang('This application has no such 3D draft, or it is no longer kept: a draft is kept for two days.');

}

function api_file_drawing_3d_unfinished() {

	return lang('This 3D draft is not finished. Read its state with GET /files/drawings/3d-drafts/{id}.');

}

// Draws what api_file_drawing_3d_order_of() answered. Its answer, or a
// refusal: error, code, wait, field.
function api_file_drawing_3d_draw($order, $app, $context = array()) {

	$new = !isset($order['read']) && api_file_drawing_3d_is_new(pg_drawing_3d_id(pg_drawing_3d_body('draft', $order['scene'], $order['more'])), $context);

	$made = isset($order['read'])
		? ws_canvas_ai_drawing_waited(pg_drawing_3d_read($order['read'], 10, $context), 'from', $context)
		: ws_canvas_ai_drawing_order($order['scene'], $order['more'], 'app' . api_file_drawing_3d_who($app), $order['field'], $context);

	if (isset($made['error'])) {

		return $made;

	}

	if ($new) {

		api_file_drawing_3d_log($made['told']['id'], $app, $context);

	}

	return api_file_drawing_3d_present($made['told']['id'], $made['told']['state'], $made['result'], $app, $context);

}

// A draft as the API answers it. Its look is fetched here, so that the
// picture's address answers at once.
function api_file_drawing_3d_present($drawing, $state, $result, $app, $context) {

	$id = api_file_drawing_3d_id($drawing, $app, api_file_drawing_3d_secret($context));

	$address = '/files/drawings/3d-drafts/' . $id;

	$done = ($state === 'done');

	$board = $done ? ws_canvas_design3d_board($result) : null;

	$clear = (($result->scene->stage->transparent ?? null) === true);

	$shown = $done && (ws_canvas_ai_drawing_look_kept($drawing, $context) !== '');

	return array(
		'id'    => $id,
		'state' => $state,
		'size'  => $done ? array((int)($result->width ?? 0), (int)($result->height ?? 0)) : array()
	) + ws_api_claude_drawing_places($done ? ws_canvas_ai_drawing_places($result) : array()) + array(
		'room'    => ($done && !$clear) ? ws_canvas_ai_drawing_room($result, $board) : null,
		'board'   => $done ? array($board['w'], $board['h']) : array(),
		'notes'   => ($done && is_array($result->notes ?? null)) ? array_values($result->notes) : array(),
		'picture' => $shown ? $address . '/picture' : '',
		'left_today' => api_file_drawing_3d_left($context),
		'note'    => ($state === 'running')
			? 'It is still being drawn: ask for it again with GET ' . $address . '.'
			: ($shown ? 'Look at its picture before you use it.' : '')
	);

}

// How far a draft is, with its recipe; null for one this application does
// not have. A finished one is read from what the site keeps. A refusal
// (error, code, wait) when the drawing service cannot be asked.
function api_file_drawing_3d_state($id, $app, $context = array()) {

	$drawing = api_file_drawing_3d_named($id, $app, api_file_drawing_3d_secret($context));

	$kept = pg_drawing_3d_kept($drawing, $context);

	if ($kept === null) {

		return null;

	}

	$result = $kept->answer->result ?? null;

	$state = 'done';

	$reason = '';

	if (!($result instanceof stdClass)) {

		$made = ws_canvas_ai_drawing_waited(pg_drawing_3d_read($drawing, 10, $context), 'scene', $context);

		if (isset($made['error']) && !in_array($made['code'], array('refused', 'failed'), true)) {

			return $made;

		}

		$state = isset($made['error']) ? $made['code'] : $made['told']['state'];

		$reason = (string)($made['error'] ?? '');

		$result = $made['result'] ?? null;

	}

	$scene = $result->scene ?? null;

	return api_file_drawing_3d_present($drawing, $state, $result, $app, $context) + array(
		'reason' => $reason,
		'scene'  => ($scene instanceof stdClass) ? (string)json_encode($scene, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : ''
	);

}

// The draft POST /files/drawings lays under its words, as
// pg_picture_drawing_3d_op() gives it; or why not. It asks nobody.
function api_file_drawing_3d_ground($id, $app, $context = array()) {

	$drawing = api_file_drawing_3d_named($id, $app, api_file_drawing_3d_secret($context));

	$kept = pg_drawing_3d_kept($drawing, $context);

	if ($kept === null) {

		return api_file_drawing_3d_unknown();

	}

	$result = $kept->answer->result ?? null;

	// The catalogue only as it is kept: it gives the drawing its name.
	$field = ($result instanceof stdClass) ? pg_drawing_3d_field($drawing, 'draft', $result, pg_drawing_3d_kept_json('catalogue.json', $context)->body ?? null) : null;

	if ($field === null) {

		return api_file_drawing_3d_unfinished();

	}

	return pg_picture_drawing_3d_op($id, array($id => array('id' => $drawing, 'field' => $field, 'result' => $result)));

}

/* ----- The routes --------------------------------------------------------- */

function api_file_drawing_3d_guide($params) {

	api_file_drawing_3d_open();

	$file = array();

	$told = ws_canvas_ai_drawing_guide(array(), $file, isset($params['for']) ? (string)$params['for'] : '', array());

	if (is_array($told)) {

		api_file_drawing_3d_fail(array('error' => lang('The guide to 3D drawings cannot be read for now. Try again later.')) + $told);

	}

	api_ok(array(
		'text' => $told,
		'note' => 'Send the recipe as scene to POST /files/drawings/3d-drafts, look at the draft\'s picture and mend it with from and a small change. Then POST /files/drawings with drawing lays it under your texts. Words, prices and numbers are texts there, never asked of the drawing.'
	));

}

function api_file_drawing_3d_draft($params) {

	api_file_drawing_3d_open(true);

	$app = api_current_app();

	$order = api_file_drawing_3d_order_of($params, $app);

	if (isset($order['error'])) {

		api_file_drawing_3d_fail($order);

	}

	api_dry_run_stop('drawn', 'file_drawing_3d_draft');

	$told = api_file_drawing_3d_draw($order, $app);

	if (isset($told['error'])) {

		api_file_drawing_3d_fail($told);

	}

	api_ok($told);

}

function api_file_drawing_3d_get($params) {

	api_file_drawing_3d_open();

	$told = api_file_drawing_3d_state($params['id'], api_current_app());

	if ($told === null) {

		api_fail(404, 'not_found', api_file_drawing_3d_unknown());

	}

	if (isset($told['error'])) {

		api_file_drawing_3d_fail($told);

	}

	api_ok($told);

}

function api_file_drawing_3d_picture($params) {

	api_file_drawing_3d_open();

	$drawing = api_file_drawing_3d_named($params['id'], api_current_app(), api_file_drawing_3d_secret(array()));

	$path = ($drawing !== '') ? ws_canvas_ai_drawing_look_kept($drawing) : '';

	if ($path === '') {

		api_fail(404, 'not_found', lang('This application has no such 3D draft, or it is not finished or no longer kept.'));

	}

	api_send_file($path, 'image/jpeg', 'draft-' . substr($drawing, 0, 8) . '.jpg', true);

}
