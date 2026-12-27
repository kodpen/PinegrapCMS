<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks Pinegrap AI for twelve 3D drawings, one run each, the way a person
 * asks for them on an open canvas, and writes a page with the pictures side
 * by side and a table: drawn, or not and why, model calls, drafts, tokens,
 * seconds.
 *
 * It SPENDS the licence's day: at most 36 drafts, 12 full sizes and the
 * model's tokens of twelve requests. It reads the day's numbers first and
 * does not start when they do not hold what is left to draw. It stops, and
 * says so, when the drawing address or the model is away or used up; run
 * again with the same folder it goes on with the requests not done yet.
 *
 * Every request has a talk of its own, which is deleted after it with its
 * lines, its files and its drawings; the names of what could not be deleted
 * are printed. The day's counters and the Site Log keep what they counted.
 *
 * Usage:  php tools/drawing_3d_trial.php --folder=<folder> [--user=<username>]
 *             [--site=<path of the pinegrap folder>]
 *         php tools/drawing_3d_trial.php --list
 *
 *   --folder  where the page, the pictures and the state are written; made
 *             when missing, never inside the site
 *   --user    in whose name it asks (without it the first user of the site)
 *   --list    prints the requests to paste by hand, and does nothing else
 *   --site    another site's pinegrap folder, where this file is not in tools/
 *
 * It ends with 0 when all twelve have ended, 2 when it stopped before that,
 * 1 when it could not start.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

/** The most the whole trial draws, and one request's drafts. */
define('DRAWING_3D_TRIAL_DRAFTS', 36);
define('DRAWING_3D_TRIAL_FINALS', 12);
define('DRAWING_3D_TRIAL_DRAFTS_ONE', 6);

/** The seconds one request may take, and the longest rest of the model waited out. */
define('DRAWING_3D_TRIAL_SECONDS', 1800);
define('DRAWING_3D_TRIAL_REST', 120);

// ── What is asked, and the limits (pure) ─────────────────────────────────────

/**
 * The twelve requests, in the words of a site's person. They stand in
 * drawing_3d_trial_requests.json alone; the list to paste from is made of it.
 *
 * @return array number => title, size (width, height of the empty canvas),
 *               tr and en (the request), shows (what a good answer shows)
 */
function drawing_3d_trial_requests()
{
	static $requests = null;

	if ($requests === null) {
		$list = json_decode((string) file_get_contents(__DIR__ . '/drawing_3d_trial_requests.json'), true);
		$requests = array_combine(range(1, count($list)), $list);
	}

	return $requests;
}

/**
 * The list a person pastes the requests from, one by one, in the Artifact
 * Canvas: tools/drawing_3d_trial_list.md is this text.
 *
 * @return string Markdown
 */
function drawing_3d_trial_list()
{
	$presets = array('1200x630' => 'Share image', '1080x1080' => 'Square post', '1080x1920' => 'Story');
	$list = '# The twelve trial requests of the 3D drawings

Made by `php tools/drawing_3d_trial.php --list` from `drawing_3d_trial_requests.json`; change the words there.

## Before starting

- The day\'s numbers: System tools › Connections › 3D drawings › "Today". Press "Check again" first; the state has to be "On". "Drafts" and "Drawings" (the full sizes) each show used and most, and "This site\'s share" under them. The smaller rest counts.
- The trial takes at most ' . DRAWING_3D_TRIAL_DRAFTS . ' drafts and ' . DRAWING_3D_TRIAL_FINALS . ' full sizes. Start only when "Today" has that many left, and write both numbers down.
- Nothing stops you at ' . DRAWING_3D_TRIAL_DRAFTS . ': one answer may draw up to ' . DRAWING_3D_TRIAL_DRAFTS_ONE . ' drafts. Look at "Today" after each request, and stop when fewer than ' . DRAWING_3D_TRIAL_DRAFTS_ONE . ' of the ' . DRAWING_3D_TRIAL_DRAFTS . ' are left. The rest can go on another day.

## Each request

1. File Manager › New › New Image › Create, then the canvas size named below (the background "White", for the cut-out bag "Transparent") › Create.
2. Open the tab "Assistant" with "Pinegrap AI" chosen. Send `/clear` first: the talk keeps the request before, and it can leak into the next drawing.
3. Paste the request in one language and send it. Ask each request once.
4. A good answer lays a draft on the canvas first; then the full size takes its place by itself, one a request. Leave the canvas open until it is sharp. An answer without a drawing has to say why in a sentence.
5. Fill in `drawing_3d_trial_results.md`. Take a picture of the screen. Close the canvas without saving: then no file is left on the site.

Moving, turning or changing a drawing by hand orders further ones: look, do not touch.
';

	foreach (drawing_3d_trial_requests() as $number => $request) {
		$size = $request['size'][0] . 'x' . $request['size'][1];
		$list .= "\n## " . $number . '. ' . $request['title'] . "\n\n"
			. '- Canvas: ' . (isset($presets[$size]) ? '"' . $presets[$size] . '"' : '"Custom size"') . ', ' . $request['size'][0] . ' × ' . $request['size'][1] . "\n"
			. '- A good answer shows: ' . $request['shows'] . "\n\n"
			. "Turkish:\n\n```text\n" . $request['tr'] . "\n```\n\nEnglish:\n\n```text\n" . $request['en'] . "\n```\n";
	}

	return $list;
}

/**
 * A trial nobody has begun.
 *
 * @return array requests (number => what came of it), open (number => what
 *               its run made on the site), stopped, left
 */
function drawing_3d_trial_new()
{
	$requests = array();

	foreach (array_keys(drawing_3d_trial_requests()) as $number) {
		// spent: drafts of runs that did not end; full: '' until a full size
		// is wanted, then waits, done or failed.
		$requests[$number] = array('result' => '', 'drafts' => 0, 'spent' => 0, 'finals' => 0, 'full' => '');
	}

	return array('requests' => $requests, 'open' => array(), 'stopped' => '', 'left' => array());
}

/**
 * What the trial has drawn and what is still to do.
 *
 * @param array $state
 * @return array drafts, finals (drawn); todo (numbers not asked or not
 *               ended), asks (how many of them the model is still asked for)
 */
function drawing_3d_trial_count(array $state)
{
	$count = array('drafts' => 0, 'finals' => 0, 'todo' => array(), 'asks' => 0);

	foreach ($state['requests'] as $number => $request) {
		$count['drafts'] += $request['drafts'] + $request['spent'];
		$count['finals'] += $request['finals'];

		if (($request['result'] === '') || ($request['full'] === 'waits')) {
			$count['todo'][] = (int) $number;
			$count['asks'] += ($request['result'] === '') ? 1 : 0;
		}
	}

	return $count;
}

/**
 * The drafts the next request may draw: two are kept for each one after it.
 *
 * @param int $drawn drafts drawn so far
 * @param int $after requests still to be asked after this one
 * @return int 0 when the trial has drawn all its drafts
 */
function drawing_3d_trial_share($drawn, $after)
{
	$left = max(0, DRAWING_3D_TRIAL_DRAFTS - (int) $drawn);

	return min(DRAWING_3D_TRIAL_DRAFTS_ONE, $left, max(1, $left - 2 * max(0, (int) $after)));
}

/**
 * The drawings of a kind the day still has for this site.
 *
 * @param array  $drawing pg_drawing_3d_state()
 * @param string $group   draft or final
 * @return int -1 when the address did not say
 */
function drawing_3d_trial_day(array $drawing, $group)
{
	$day = $drawing['daily'][$group] ?? array();

	if (!isset($day['used'], $day['most'])) {
		return -1;
	}

	$left = $day['most'] - $day['used'];

	return max(0, isset($day['site_used'], $day['site_most']) ? min($left, $day['site_most'] - $day['site_used']) : $left);
}

/**
 * Why the day does not hold what the trial has left.
 *
 * @param array $drawing pg_drawing_3d_state()
 * @param array $count   drawing_3d_trial_count()
 * @return string '' when it does
 */
function drawing_3d_trial_room(array $drawing, array $count)
{
	$needs = array(
		'draft' => ($count['asks'] > 0) ? min(DRAWING_3D_TRIAL_DRAFTS - $count['drafts'], $count['asks'] * DRAWING_3D_TRIAL_DRAFTS_ONE) : 0,
		'final' => min(DRAWING_3D_TRIAL_FINALS - $count['finals'], count($count['todo'])),
	);

	foreach (array('draft' => 'drafts', 'final' => 'full sizes') as $group => $name) {
		$left = drawing_3d_trial_day($drawing, $group);

		if (($needs[$group] > 0) && ($left < $needs[$group])) {
			return ($left < 0) ? 'The drawing address did not say how many ' . $name . ' the day has.'
				: 'The day has ' . $left . ' ' . $name . ' left for this site and the trial needs up to ' . $needs[$group] . '. Run it again when the day has begun anew.';
		}
	}

	return '';
}

/**
 * The placed drawing that is the request's picture: the one over the whole
 * board, else the first.
 *
 * @param array[] $operations the canvas operations of the answer
 * @return array|null the operation
 */
function drawing_3d_trial_placed(array $operations)
{
	$placed = array_values(array_filter($operations, function ($one) {
		return (($one['type'] ?? '') === 'drawing3d') && is_string($one['drawing3d']['scene'] ?? null);
	}));

	foreach ($placed as $one) {
		if (!empty($one['cover'])) {
			return $one;
		}
	}

	return $placed[0] ?? null;
}

/**
 * The words the answer laid over its drawing. They are layers of the canvas,
 * so no picture shows them.
 *
 * @param array[] $operations
 * @return string[]
 */
function drawing_3d_trial_words(array $operations)
{
	$words = array();

	foreach ($operations as $one) {
		if ((($one['type'] ?? '') === 'text') && is_string($one['text'] ?? null) && (trim($one['text']) !== '')) {
			$words[] = trim($one['text']) . (is_string($one['on']['item'] ?? null) ? ' (on ' . $one['on']['item'] . ')' : '');
		}
	}

	return $words;
}

/**
 * The page.
 *
 * @param array $state
 * @return string HTML
 */
function drawing_3d_trial_page(array $state)
{
	$text = function ($value) {
		return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
	};
	$count = drawing_3d_trial_count($state);
	$pictures = '';
	$rows = '';
	$good = 0;

	foreach (drawing_3d_trial_requests() as $number => $asked) {
		$request = $state['requests'][$number];
		$drawn = ($request['result'] === 'drawn');
		$good += ($drawn && ($request['calls'] <= 8)) ? 1 : 0;
		$said = array('' => 'not asked yet', 'drawn' => 'drawn', 'refused' => 'not drawn', 'failed' => 'failed')[$request['result']];
		$why = (string) ($request['reason'] ?? '');

		if ($request['full'] === 'waits') {
			$why = 'The full size is still to be drawn; the picture is the draft.';
		} elseif ($request['full'] === 'failed') {
			$why = 'The full size was not drawn, the picture is the draft: ' . $why;
		}

		$words = implode(' · ', $request['words'] ?? array());
		$picture = (string) ($request['picture'] ?? '');
		$pictures .= '<figure>' . (($picture !== '') ? '<a href="' . $text($picture) . '"><img src="' . $text($picture) . '" alt="' . $text($asked['title']) . '"></a>' : '<div class="none">' . $text($said) . '</div>')
			. '<figcaption><b>' . $number . '. ' . $text($asked['title']) . '</b><br>' . $text($asked['tr'])
			. (($words !== '') ? '<br><i>Text layers:</i> ' . $text($words) : '') . "</figcaption></figure>\n";
		$rows .= '<tr><td>' . $number . '</td><td>' . $text($asked['title']) . '</td><td>' . $text($said) . '</td><td>' . $text($why) . '</td>';

		foreach (array('calls', 'drafts', 'refusals', 'tokens_in', 'tokens_out', 'seconds') as $key) {
			$rows .= '<td class="n">' . (($request['result'] === '') ? '' : number_format((int) ($request[$key] ?? 0))) . '</td>';
		}

		$rows .= "</tr>\n";
	}

	return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>3D drawings by Pinegrap AI</title><style>'
		. 'body{font:15px/1.45 system-ui,sans-serif;margin:24px;color:#222;background:#fff}'
		. '.pictures{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:20px}'
		. 'figure{margin:0}img,.none{display:block;width:100%;height:240px;object-fit:contain;background:repeating-conic-gradient(#eee 0 25%,#fff 0 50%) 0 0/20px 20px}'
		. '.none{line-height:240px;text-align:center;background:#f2f2f2;color:#777}figcaption{margin-top:6px}'
		. '.wide{overflow-x:auto}table{border-collapse:collapse;margin-top:28px}td,th{border-bottom:1px solid #ddd;padding:6px 10px;text-align:left;vertical-align:top}.n{text-align:right}'
		. '</style></head><body><h1>3D drawings by Pinegrap AI</h1><p>' . $good . ' of ' . count($state['requests']) . ' drawn within eight model calls. '
		. $count['drafts'] . ' drafts and ' . $count['finals'] . ' full sizes were drawn.' . (($state['stopped'] !== '') ? ' <b>Stopped:</b> ' . $text($state['stopped']) : '') . "</p>\n"
		. '<div class="pictures">' . $pictures . "</div>\n"
		. '<div class="wide"><table><tr><th>#</th><th>Request</th><th>Result</th><th>Why</th><th class="n">Model calls</th><th class="n">Drafts</th><th class="n">Refused recipes</th><th class="n">Tokens read</th><th class="n">Tokens written</th><th class="n">Seconds</th></tr>' . "\n"
		. $rows . "</table></div></body></html>\n";
}

// ── The folder ───────────────────────────────────────────────────────────────

/**
 * The trial as its folder keeps it.
 *
 * @param string $folder
 * @return array|null null for a file that cannot be read
 */
function drawing_3d_trial_read($folder)
{
	if (!is_file($folder . '/state.json')) {
		return drawing_3d_trial_new();
	}

	$state = json_decode((string) file_get_contents($folder . '/state.json'), true);

	return (is_array($state) && isset($state['requests'][12], $state['open'], $state['stopped'], $state['left'])) ? $state : null;
}

/**
 * Keeps the trial, whole or not at all.
 *
 * @param string $folder
 * @param array  $state
 * @return void
 */
function drawing_3d_trial_write($folder, array $state)
{
	$json = (string) json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR);

	// Without the file a later run would not know what this one drew or left.
	if ((@file_put_contents($folder . '/state.json.new', $json) !== strlen($json)) || !@rename($folder . '/state.json.new', $folder . '/state.json')) {
		fwrite(STDERR, "The trial's state could not be written into $folder.\n");
		exit(1);
	}
}

// ── On the site ──────────────────────────────────────────────────────────────

/**
 * Whether the drawing address draws nothing more for now.
 *
 * @param bool $drafts whether drafts are still wanted, or full sizes alone
 * @return string '' when it does
 */
function drawing_3d_trial_shut($drafts = true)
{
	$drawing = pg_drawing_3d_state();
	$now = time();

	if (!pg_drawing_3d_offered()) {
		return 'The site has no 3D drawings: they are not in its licence, or are switched off.';
	}

	foreach (($drafts ? array('draft' => 'drafts') : array()) + array('final' => 'full sizes') as $group => $name) {
		if (pg_drawing_3d_used_by($drawing, $group, $now) !== '') {
			return 'The day\'s ' . $name . ' are used up.';
		}
	}

	if (!$drawing['available'] || (max($drawing['away_until'], $drawing['draw_until'], $drawing['busy_until']) > $now)) {
		return 'The drawing address answers that it is away.';
	}

	return '';
}

/**
 * Asks the drawing address how it is, a short rest of it waited out.
 *
 * @param bool $drafts drawing_3d_trial_shut()'s
 * @return string drawing_3d_trial_shut()'s
 */
function drawing_3d_trial_asked($drafts)
{
	$drawing = pg_drawing_3d_status(0);
	$rest = max($drawing['away_until'], $drawing['draw_until'], $drawing['busy_until']) - time();

	if ($drawing['available'] && ($rest > 0) && ($rest <= DRAWING_3D_TRIAL_REST)) {
		sleep($rest + 1);
		pg_drawing_3d_status(0);
	}

	return drawing_3d_trial_shut($drafts);
}

/**
 * Whether the model rests longer than is waited out.
 *
 * @return string '' when it does not
 */
function drawing_3d_trial_rests()
{
	$config = ws_ai_config(true);

	if (($config['hold_until'] - time()) > DRAWING_3D_TRIAL_REST) {
		return 'The model rests: ' . $config['error'];
	}

	return ws_talk_ai_spent() ? 'The model\'s tokens of the day are used up.' : '';
}

/**
 * Deletes what a request's run made on the site.
 *
 * @param array $made channel, message, request, drawings
 * @return string[] what could not be deleted
 */
function drawing_3d_trial_clean(array $made)
{
	$left = array();
	$channel = (int) $made['channel'];
	$talk = ($channel > 0) ? db_item("SELECT id, created_by FROM ws_channels WHERE id = '" . $channel . "' AND kind = 'assistant'") : null;

	if (is_array($talk)) {
		// A person without a talk of their own is shown this one: what they
		// wrote in it is theirs.
		$others = (int) db_value("SELECT COUNT(*) FROM ws_messages WHERE channel_id = '" . $channel . "' AND sender_kind = 'user' AND id <> '" . (int) $made['message'] . "'");

		if ($others > 0) {
			return array('the talk ' . $channel . ', in which somebody wrote meanwhile');
		}

		$messages = "SELECT id FROM ws_messages WHERE channel_id = '" . $channel . "'";

		foreach (array('ws_reactions', 'ws_message_hides', 'ws_message_quotes') as $table) {
			db("DELETE FROM " . $table . " WHERE message_id IN (" . $messages . ")");
		}

		ws_inbox_delete("channel_id = '" . $channel . "'");

		foreach (array('ws_refs', 'ws_blocks', 'ws_ai_drafts', 'ws_ai_changes', 'ws_ai_requests', 'ws_messages', 'ws_channel_members') as $table) {
			db("DELETE FROM " . $table . " WHERE channel_id = '" . $channel . "'");
		}

		db("DELETE FROM ws_channels WHERE id = '" . $channel . "' AND kind = 'assistant'");

		if ((int) db_value("SELECT COUNT(*) FROM ws_channels WHERE id = '" . $channel . "'") > 0) {
			$left[] = 'the talk ' . $channel;
		}
	}

	$files = array_filter(array(
		ws_talk_work_path((int) $made['request']),
		ws_talk_canvas_picture_path((int) $made['message']),
		ws_talk_canvas_line_path('notes', (int) $made['message']),
		ws_talk_canvas_line_path('canvas', (int) $made['message']),
	));

	foreach ($files as $file) {
		if (is_file($file) && !@unlink($file)) {
			$left[] = 'the file ' . basename($file) . ' in data/assistant_talk';
		}
	}

	foreach (array_unique($made['drawings']) as $id) {
		$gone = pg_drawing_3d_stop($id);

		if (!in_array($gone['result'], array('ok', 'missing', 'stopped', 'done'), true)) {
			$left[] = 'the drawing ' . $id . ' at the drawing address, which deletes it by itself';
		}
	}

	return $left;
}

/**
 * Deletes what a run cut off in the middle left behind, its drafts counted
 * as drawn.
 *
 * @param string $folder
 * @param array  $state changed
 * @return void
 */
function drawing_3d_trial_tidy($folder, array &$state)
{
	foreach ($state['open'] as $number => $made) {
		$drafts = array_column((array) (ws_talk_work_file((int) $made['request'])['drawings3d'] ?? array()), 'id');
		$made['drawings'] = array_merge($made['drawings'], $drafts);

		if ($state['requests'][$number]['result'] === '') {
			$state['requests'][$number]['spent'] += count($drafts);
		}

		$state['left'] = array_merge($state['left'], drawing_3d_trial_clean($made));
		unset($state['open'][$number]);
		drawing_3d_trial_write($folder, $state);
	}
}

/**
 * Whether the trial can begin or go on.
 *
 * @param string $folder
 * @param array  $state changed: stopped
 * @return void
 */
function drawing_3d_trial_check($folder, array &$state)
{
	drawing_3d_trial_tidy($folder, $state);
	$count = drawing_3d_trial_count($state);
	$state['stopped'] = '';

	if (!$count['todo']) {
		return;
	}

	$state['stopped'] = drawing_3d_trial_asked($count['asks'] > 0);

	if ($state['stopped'] === '') {
		$state['stopped'] = drawing_3d_trial_room(pg_drawing_3d_state(), $count);
	}

	if (($state['stopped'] === '') && ($count['asks'] > 0)) {
		$missing = ws_ai_missing();
		$state['stopped'] = $missing ? 'Pinegrap AI cannot be asked: ' . implode(' ', $missing) : drawing_3d_trial_rests();
	}
}

/**
 * Sends a request as a line of a talk of its own, with the empty canvas.
 *
 * @param string $folder
 * @param array  $state   changed: open
 * @param int    $number
 * @param array  $viewer
 * @return string '' when it was asked, else why not
 */
function drawing_3d_trial_send($folder, array &$state, $number, array $viewer)
{
	$asked = drawing_3d_trial_requests()[$number];
	$me = (int) $viewer['id'];
	$on = ws_talk_assistant_on('ai');
	$refused = ws_talk_open_refusal(ws_talk_ready() && ($me > 0), 'ai', !empty($viewer['member']), ws_user_may_use_assistants($me), $on, $on ? '' : ws_talk_closed_reason('ai'));

	if ($refused !== '') {
		return $refused;
	}

	$checked = ws_talk_canvas_check(array('name' => '', 'size' => array('w' => $asked['size'][0], 'h' => $asked['size'][1]), 'scope' => 'canvas', 'layers' => array(), 'photo' => false));

	if (!$checked['ok']) {
		return $checked['error'];
	}

	// Made here: ws_talk_open() gives the talk the person has already.
	$now = time();
	db("INSERT INTO ws_channels (name, kind, topic, owner_user_id, contact_id, department_id, created_by, created_at, last_message_at, assistant)
		VALUES ('', 'assistant', '', 0, 0, 0, '" . $me . "', '" . $now . "', '" . $now . "', 'ai')");
	$channel_id = (int) mysqli_insert_id(db::$con);

	if ($channel_id <= 0) {
		return 'The talk could not be made.';
	}

	$state['open'][$number] = array('channel' => $channel_id, 'message' => 0, 'request' => 0, 'drawings' => array());
	drawing_3d_trial_write($folder, $state);
	db("INSERT INTO ws_channel_members (channel_id, user_id, role, last_read_id, notify, joined_at)
		VALUES ('" . $channel_id . "', '" . $me . "', 'member', 0, 'none', '" . $now . "')");
	ws_channel_membership_forget();

	$channel = ws_channel($channel_id);
	$sent = ws_message_send($viewer, $channel, $asked['tr'], array('asked_place' => ws_talk_place_for($viewer, array('place' => 'canvas'))));

	if (!$sent['ok']) {
		return $sent['error'];
	}

	$state['open'][$number]['message'] = (int) $sent['message_id'];
	$told = ws_message_ask_assistants($viewer, $channel, (int) $sent['message_id'], $asked['tr']);

	if (empty($told['ai'])) {
		drawing_3d_trial_write($folder, $state);

		return (string) db_value("SELECT body FROM ws_messages WHERE channel_id = '" . $channel_id . "' ORDER BY id DESC LIMIT 1");
	}

	ws_talk_canvas_keep((int) $sent['message_id'], $me, $checked['outline']);
	$state['open'][$number]['request'] = (int) db_value("SELECT id FROM ws_ai_requests WHERE message_id = '" . (int) $sent['message_id'] . "' AND agent = 'ai' ORDER BY id DESC LIMIT 1");
	drawing_3d_trial_write($folder, $state);

	return '';
}

/**
 * Has the site answer the request, short rests of the model waited out.
 *
 * @param int $request_id
 * @param int $user_id
 * @return string '' once it is closed, else why it was given up
 */
function drawing_3d_trial_run($request_id, $user_id)
{
	$until = time() + DRAWING_3D_TRIAL_SECONDS;

	do {
		// Read here: the bell of the person stays silent.
		pg_assistant_panel_mark($user_id, true);
		$kicked = ws_ai_kick(DRAWING_3D_TRIAL_SECONDS);
		$status = (string) db_value("SELECT status FROM ws_ai_requests WHERE id = '" . (int) $request_id . "'");

		if (!in_array($status, array('queued', 'sent', 'running'), true)) {
			return '';
		}

		$rest = ws_ai_config(true)['hold_until'] - time();
		$long = ($rest > DRAWING_3D_TRIAL_REST) ? drawing_3d_trial_rests() : '';

		if ($long !== '') {
			return $long;
		}

		if (!ws_ai_ready(true)) {
			return 'Pinegrap AI cannot be asked: ' . implode(' ', ws_ai_missing());
		}

		sleep(($rest > 0) ? $rest + 1 : (($kicked['status'] === 'busy') ? 2 : 1));
	} while (time() < $until);

	return 'The request was not answered in ' . (int) (DRAWING_3D_TRIAL_SECONDS / 60) . ' minutes.';
}

/**
 * A finished drawing's picture, written into the folder.
 *
 * @param string $folder
 * @param int    $number
 * @param string $id
 * @return string its file name, '' without one
 */
function drawing_3d_trial_picture($folder, $number, $id)
{
	$picture = pg_drawing_3d_picture($id);
	$ending = array('image/png' => 'png', 'image/webp' => 'webp', 'image/jpeg' => 'jpg')[$picture['type']] ?? '';

	if (($picture['result'] !== 'ok') || ($ending === '')) {
		return '';
	}

	$name = sprintf('%02d.%s', $number, $ending);

	return (@file_put_contents($folder . '/' . $name, $picture['bytes']) === strlen($picture['bytes'])) ? $name : '';
}

/**
 * Orders the full size of a placed drawing, as the canvas does, and waits
 * for it.
 *
 * @param string $folder
 * @param array  $state  changed
 * @param int    $number
 * @return void
 */
function drawing_3d_trial_full($folder, array &$state, $number)
{
	$request = &$state['requests'][$number];
	$made = $state['open'][$number] ?? array('channel' => 0, 'message' => 0, 'request' => 0, 'drawings' => array());

	if (drawing_3d_trial_count($state)['finals'] >= DRAWING_3D_TRIAL_FINALS) {
		$request['full'] = 'failed';
		$request['reason'] = 'The trial has drawn its full sizes.';

		return;
	}

	$read = pg_drawing_3d_order('final', $request['scene'], array(), 10);
	$until = time() + 300;

	$counted = in_array($read['result'], array('running', 'done'), true);

	if ($counted) {
		$request['finals']++;
		$made['drawings'][] = $read['id'];
		$state['open'][$number] = $made;
		drawing_3d_trial_write($folder, $state);
	}

	while (($read['result'] === 'running') && (time() < $until)) {
		$read = pg_drawing_3d_read($read['id'], 10);
	}

	$told = pg_drawing_3d_told($read);

	if (in_array($told['state'], array('used', 'away', 'busy', 'off'), true)) {
		$shut = drawing_3d_trial_shut();
		$state['stopped'] = ($shut !== '') ? $shut : 'The drawing address answers that it is away.';

		return;
	}

	if ($told['state'] === 'running') {
		$state['stopped'] = 'A full size was not finished in five minutes.';

		return;
	}

	// One that failed or was refused is given back to the day.
	$request['finals'] -= ($counted && ($told['state'] !== 'done')) ? 1 : 0;
	$picture = ($told['state'] === 'done') ? drawing_3d_trial_picture($folder, $number, $told['id']) : '';
	$request['full'] = ($picture !== '') ? 'done' : 'failed';

	if ($picture === '') {
		$request['reason'] = trim($told['message'] . ' ' . $told['details']);

		return;
	}

	if (($request['picture'] !== '') && ($request['picture'] !== $picture)) {
		@unlink($folder . '/' . $request['picture']);
	}

	$request['picture'] = $picture;
	unset($request['scene']);
}

/**
 * What came of a closed request.
 *
 * @param string $folder
 * @param array  $state  changed
 * @param int    $number
 * @return void
 */
function drawing_3d_trial_ended($folder, array &$state, $number)
{
	$made = $state['open'][$number];
	$row = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) $made['request'] . "'");
	$file = ws_talk_work_file((int) $made['request']);
	$drafts = array_column((array) ($file['drawings3d'] ?? array()), 'id');
	$placed = drawing_3d_trial_placed(ws_talk_canvas_line_ops($file));
	$failed = !is_array($row) || ($row['status'] !== 'answered');
	$drawn = !$failed && ($placed !== null);
	$request = &$state['requests'][$number];

	// Ended without a drawing because somebody was away: not an answer to the
	// request, which is asked again by the next run.
	if (!$drawn) {
		$model = $failed ? trim(ws_ai_config(true)['error']) : '';
		$state['stopped'] = ($model !== '') ? 'The model did not answer: ' . $model : drawing_3d_trial_shut();

		if ($state['stopped'] !== '') {
			return;
		}
	}

	$request['result'] = $drawn ? 'drawn' : ($failed ? 'failed' : 'refused');
	$request['drafts'] = count($drafts);
	$request['refusals'] = count(array_filter((array) $file['lines'], function ($line) {
		return (($line['tool'] ?? '') === 'draw_3d') && empty($line['ok']);
	}));
	// The turn that wrote the answer is not in the row's count.
	$request['calls'] = (int) ($row['ai_steps'] ?? 0) + 1;
	$request['tokens_in'] = (int) ($row['tokens_in'] ?? 0);
	$request['tokens_out'] = (int) ($row['tokens_out'] ?? 0);
	$request['seconds'] = max(0, (int) ($row['answered_at'] ?? 0) - (int) ($row['created_at'] ?? 0));

	if (!$drawn) {
		$reason = $failed ? (string) ($row['error'] ?? '') : (string) db_value("SELECT body FROM ws_messages WHERE id = '" . (int) $row['reply_message_id'] . "'");
		$request['reason'] = drawing_3d_trial_nameless((int) ($row['requested_by'] ?? 0), $reason);

		return;
	}

	$request['words'] = drawing_3d_trial_words(ws_talk_canvas_line_ops($file));
	$request['scene'] = $placed['drawing3d']['scene'];
	$request['full'] = 'waits';
	$request['picture'] = drawing_3d_trial_picture($folder, $number, (string) $placed['drawing3d']['id']);
}

/**
 * An answer without the names of the person it was written to.
 *
 * @param int    $user_id
 * @param string $text
 * @return string
 */
function drawing_3d_trial_nameless($user_id, $text)
{
	$row = (array) db_item("SELECT user_username, user_email FROM user WHERE user_id = '" . (int) $user_id . "'");
	$names = array_merge(array_values($row), array(ws_person_name((int) $user_id)), explode(' ', ws_person_name((int) $user_id)));
	$names = array_filter(array_unique(array_map('strval', $names)), function ($name) {
		return mb_strlen($name) > 2;
	});
	usort($names, function ($a, $b) {
		return strlen($b) - strlen($a);
	});

	foreach ($names as $name) {
		$text = (string) preg_replace('/(?<!\pL)' . preg_quote($name, '/') . '(?!\pL)/iu', '…', $text);
	}

	return $text;
}

/**
 * One request: asked, its full size drawn, what it made deleted.
 *
 * @param string $folder
 * @param array  $state    changed
 * @param int    $number
 * @param string $username
 * @return void
 */
function drawing_3d_trial_one($folder, array &$state, $number, $username)
{
	$state['stopped'] = drawing_3d_trial_asked($state['requests'][$number]['result'] === '');

	if ($state['stopped'] !== '') {
		return;
	}

	if ($state['requests'][$number]['result'] === '') {
		$user_id = (int) db_value(($username !== '') ? "SELECT user_id FROM user WHERE user_username = '" . e($username) . "'" : "SELECT user_id FROM user ORDER BY user_id LIMIT 1");
		$refused = ($user_id > 0) ? drawing_3d_trial_send($folder, $state, $number, ws_rights_for_id($user_id)) : 'There is no such user.';
		$refused = ($refused !== '') ? 'The request could not be sent: ' . $refused : drawing_3d_trial_run($state['open'][$number]['request'], $user_id);
		$state['stopped'] = $refused;

		if ($refused === '') {
			drawing_3d_trial_ended($folder, $state, $number);
			drawing_3d_trial_write($folder, $state);
		}
	}

	if ($state['requests'][$number]['full'] === 'waits') {
		drawing_3d_trial_full($folder, $state, $number);
	}

	drawing_3d_trial_tidy($folder, $state);
}

// ── The command ──────────────────────────────────────────────────────────────

/**
 * Runs a step in a process of its own: how many drafts an answer may draw is
 * a constant of the site's tools, set before they load.
 *
 * @param string   $folder
 * @param string[] $options
 * @return array the state it left
 */
function drawing_3d_trial_step($folder, array $options)
{
	$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg('--folder=' . $folder);

	foreach ($options as $name => $value) {
		$command .= ' ' . escapeshellarg('--' . $name . '=' . $value);
	}

	passthru($command, $code);
	$state = drawing_3d_trial_read($folder);

	if (($code !== 0) || ($state === null)) {
		fwrite(STDERR, "A step of the trial ended with an error; run the same command again to go on.\n");
		exit(1);
	}

	return $state;
}

/**
 * The folder as a whole path, made when missing.
 *
 * @param string $given
 * @param string $site the site's root, which is served
 * @return string '' when it cannot be used
 */
function drawing_3d_trial_folder($given, $site)
{
	$above = ($given !== '') ? realpath(dirname($given)) : false;
	$folder = ($above !== false) ? rtrim($above, '/') . '/' . basename($given) : '';
	// realpath('') is the folder the command was started in.
	$folder = (($folder !== '') && (realpath($folder) !== false)) ? realpath($folder) : $folder;

	if (($folder === '') || in_array(basename($given), array('', '.', '..'), true) || (strpos($folder . '/', rtrim($site, '/') . '/') === 0)
		|| (!is_dir($folder) && !@mkdir($folder, 0700)) || !is_writable($folder)) {
		return '';
	}

	return $folder;
}

/**
 * The trial from its beginning, or from where it stopped.
 *
 * @param string $folder
 * @param array  $pass   site and user, handed to every step
 * @return int the exit code
 */
function drawing_3d_trial(string $folder, array $pass)
{
	$lock = fopen($folder . '/lock', 'c');

	if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
		fwrite(STDERR, "Another run works in this folder.\n");

		return 1;
	}

	if (drawing_3d_trial_read($folder) === null) {
		fwrite(STDERR, "state.json in this folder cannot be read: name another folder, or delete it to begin anew.\n");

		return 1;
	}

	$state = drawing_3d_trial_step($folder, array('step' => 'check') + $pass);
	$count = drawing_3d_trial_count($state);
	$begun = false;

	while (($state['stopped'] === '') && $count['todo']) {
		$number = $count['todo'][0];
		$share = drawing_3d_trial_share($count['drafts'], $count['asks'] - 1);

		if (($state['requests'][$number]['result'] === '') && ($share === 0)) {
			$state['stopped'] = 'The trial has drawn its ' . DRAWING_3D_TRIAL_DRAFTS . ' drafts.';
			drawing_3d_trial_write($folder, $state);
			break;
		}

		$begun = true;
		echo $number . '. ' . drawing_3d_trial_requests()[$number]['title'] . ' … ';
		$state = drawing_3d_trial_step($folder, array('step' => 'one', 'request' => $number, 'drafts' => max(1, $share)) + $pass);
		$request = $state['requests'][$number];
		echo (($request['result'] === '') ? 'not done' : $request['result'] . ', ' . $request['calls'] . ' model calls, ' . $request['drafts'] . ' drafts, ' . $request['seconds'] . ' s') . "\n";
		$count = drawing_3d_trial_count($state);
	}

	file_put_contents($folder . '/index.html', drawing_3d_trial_page($state));

	if ($state['stopped'] !== '') {
		echo ($begun ? 'Stopped: ' : 'Not started: ') . $state['stopped'] . "\n";
	}

	if (array_sum(array_column($state['requests'], 'refusals')) > 0) {
		$state['left'][] = 'the notes of the refused recipes in data/cache/drawing_3d, which the site deletes after two days';
	}

	foreach (array_unique($state['left']) as $left) {
		echo 'Left behind: ' . $left . "\n";
	}

	echo (count($state['requests']) - count($count['todo'])) . ' of ' . count($state['requests']) . ' requests have ended; drawn so far: ' . $count['drafts'] . ' drafts, ' . $count['finals'] . " full sizes.\n"
		. 'The page: ' . $folder . "/index.html\n" . ($count['todo'] ? "Run the same command again to go on.\n" : '');

	return $count['todo'] ? ($begun ? 2 : 1) : 0;
}

if (isset($argv[0]) && (realpath($argv[0]) === __FILE__)) {
	if (array_slice($argv, 1) === array('--list')) {
		echo drawing_3d_trial_list();
		exit(0);
	}

	$given = array_filter(getopt('', array('folder:', 'user:', 'site:', 'step:', 'request:', 'drafts:')), 'is_string');
	$site = realpath($given['site'] ?? (dirname(__DIR__) . '/pinegrap'));

	if (($site === false) || !is_file($site . '/init.php')) {
		fwrite(STDERR, "There is no site there: name its pinegrap folder with --site.\n");
		exit(1);
	}

	$folder = drawing_3d_trial_folder($given['folder'] ?? '', dirname($site));

	if ($folder === '') {
		fwrite(STDERR, "Name a folder outside the site that can be written: php tools/drawing_3d_trial.php --folder=<folder> [--user=<username>] [--site=<pinegrap folder>]\n");
		exit(1);
	}

	if (!isset($given['step'])) {
		exit(drawing_3d_trial($folder, array('site' => $site) + array_intersect_key($given, array('user' => 1))));
	}

	define('WS_CANVAS_AI_DRAFTS', max(1, min(DRAWING_3D_TRIAL_DRAFTS_ONE, (int) ($given['drafts'] ?? 1))));
	chdir($site);
	$_SERVER['REQUEST_URI'] = '/';
	$_SERVER['HTTP_HOST'] = '127.0.0.1';
	require './init.php';
	require_once PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php';
	require_once PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_drawing3d.php';
	require_once PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php';

	$state = drawing_3d_trial_read($folder);

	if ($given['step'] === 'one') {
		drawing_3d_trial_one($folder, $state, max(1, min(12, (int) ($given['request'] ?? 0))), $given['user'] ?? '');
	} else {
		drawing_3d_trial_check($folder, $state);
	}

	drawing_3d_trial_write($folder, $state);
}
