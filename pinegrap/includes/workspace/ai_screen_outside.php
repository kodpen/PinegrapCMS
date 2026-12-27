<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: a person's own connection (Claude over MCP) looks at the panel
 * screen the person has open and offers values for its fields, from outside
 * the talk (api_screen.php, GET /workspace/screen and POST
 * /workspace/screen/fill). ai_screen.php and ai_screen_fill.php do the same
 * inside a talk and decide everything both share: whether the screen can be
 * reached, which screens and fields are closed, which values pass.
 *
 * Nobody asked in the column here, so a fill writes nothing by itself: it
 * waits there as a card, "Claude has 12 fields for this screen", until the
 * person presses "Fill" or "Dismiss" (pgAssistantFill.outside() in
 * assets/js/pg_assistant_fill.js).
 *
 * The column hears of a look and of a waiting fill with the bell's look
 * (pg_panel_check_unread_notifications()), which it asks every 10 s while
 * "Watch my screen" is on, the column is open and its tab is the one in
 * front. The same call keeps both stamps fresh, so an idle column can be
 * reached.
 *
 * The column also says who looked last: "Claude looked at this screen,
 * 14:32", on the screen that was looked at (ws_ai_outside_looked()).
 *
 * Files only, in data/temp: assistant_outside_<user> holds the looks that
 * wait for an answer, the look whose fill waits and the last look; one file
 * a look holds its fields and its fill. No table or column.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_screen.php');

// The looks of one person that may wait at once and how long a look's file is
// kept, seconds; how long a fill waits for the person is
// WS_AI_OUTSIDE_FILL_TTL (ai_list.php).
if (!defined('WS_AI_OUTSIDE_LOOKS')) {
    define('WS_AI_OUTSIDE_LOOKS', 5);
}

if (!defined('WS_AI_OUTSIDE_KEEP')) {
    define('WS_AI_OUTSIDE_KEEP', 3600);
}

/**
 * The person a look belongs to, by its id (s<user>-<24 hex digits>); 0 for
 * anything else, a talk's request id too. Pure.
 *
 * @param mixed $id
 * @return int
 */
function ws_ai_outside_user($id)
{
    return (is_string($id) && preg_match('/^s([1-9][0-9]{0,9})-[0-9a-f]{24}$/D', $id, $match)) ? (int) $match[1] : 0;
}

/**
 * The file of a look, or of the person's waiting looks and fill. Pure.
 *
 * @param int|string $of a look's id, or the person's
 * @return string '' for neither
 */
function ws_ai_outside_path($of)
{
    if (ws_ai_outside_user($of) > 0) {
        return PG_FUNCTIONS_DIR . '/data/temp/assistant_outside_' . str_replace('-', '_', substr($of, 1));
    }

    return (is_int($of) && ($of > 0)) ? PG_FUNCTIONS_DIR . '/data/temp/assistant_outside_' . $of : '';
}

/**
 * What such a file holds; empty for none.
 *
 * @param int|string $of ws_ai_outside_path()
 * @return array
 */
function ws_ai_outside_file($of)
{
    $path = ws_ai_outside_path($of);

    if ($path === '') {
        return array();
    }

    clearstatcache(true, $path);
    $data = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;

    return is_array($data) ? $data : array();
}

/**
 * Changes such a file through $change (file in, file out; null leaves it)
 * under one lock. A look's file is never made here, so an answer that comes
 * after its look was given up leaves nothing. Where both files are changed,
 * the person's is taken first.
 *
 * @param int|string $of
 * @param callable   $change
 * @param bool       $make   make the file where it is missing
 * @return bool written
 */
function ws_ai_outside_change($of, $change, $make = false)
{
    $path = ws_ai_outside_path($of);

    if (($path === '') || !is_dir(dirname($path)) || (!$make && !is_file($path))) {
        return false;
    }

    $handle = @fopen($path, $make ? 'c+' : 'r+');

    if (!$handle) {
        return false;
    }

    flock($handle, LOCK_EX);
    $data = json_decode((string) stream_get_contents($handle), true);
    $data = $change(is_array($data) ? $data : array());
    $written = false;

    if (is_array($data)) {
        ftruncate($handle, 0);
        rewind($handle);
        $written = (fwrite($handle, (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) !== false);
        fflush($handle);
    }

    flock($handle, LOCK_UN);
    fclose($handle);

    return $written;
}

/**
 * Takes away what was read and offered for a person: their switch was
 * turned off.
 *
 * @param int $user_id
 * @return void
 */
function ws_ai_outside_forget($user_id)
{
    $path = ws_ai_outside_path((int) $user_id);

    if ($path === '') {
        return;
    }

    foreach (array_merge(array($path), (array) glob($path . '_*')) as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
}

/**
 * Takes away every look older than WS_AI_OUTSIDE_KEEP, whoever's it is.
 *
 * @return void
 */
function ws_ai_outside_sweep()
{
    foreach ((array) glob(PG_FUNCTIONS_DIR . '/data/temp/assistant_outside_*_*') as $file) {
        if (is_file($file) && ((time() - (int) @filemtime($file)) > WS_AI_OUTSIDE_KEEP)) {
            @unlink($file);
        }
    }
}

/**
 * Why a person's screen cannot be reached from outside the talk:
 * ws_ai_screen_reach(), and 'away' where a stamp was not taken away but has
 * gone stale: the switch was on, and no such panel tab is in front now.
 *
 * @param int $user_id
 * @return string off | shut | away | ''
 */
function ws_ai_outside_reach($user_id)
{
    $why = ws_ai_screen_reach($user_id);
    $stamp = ($why === 'off') ? ws_ai_screen_path($user_id, 'watch') : (($why === 'shut') ? pg_assistant_panel_store($user_id) : '');

    return (($stamp !== '') && is_file($stamp)) ? 'away' : $why;
}

/**
 * What the caller is told of a screen that cannot be reached. Pure but for
 * lang().
 *
 * @param string $why off | shut | away | late
 * @return string
 */
function ws_ai_outside_refusal($why)
{
    switch ($why) {
        case 'shut':
            return lang('The person\'s Assistant column is shut in the panel. It is reached only while they have it open.');

        case 'away':
            return lang('No panel screen of the person is in front now: they left the panel, or its tab is behind another one.');

        case 'late':
            return lang('The person\'s screen did not answer in time.');
    }

    return lang('The person has not turned on "Watch my screen" in the Assistant column of the panel. Only they turn it on.');
}

/**
 * Is a fill still waiting for the person? Pure.
 *
 * @param array $file a look's file
 * @param int   $now
 * @return bool
 */
function ws_ai_outside_waiting($file, $now)
{
    return (($file['state'] ?? '') === 'waiting') && !empty($file['screen_fill']['fields']) && (((int) $now - (int) ($file['sent'] ?? 0)) <= WS_AI_OUTSIDE_FILL_TTL);
}

/**
 * How a fill stands, for the connection that sent it: waiting, filled,
 * undone, dismissed, left (the screen was gone when the person pressed),
 * replaced (by a later fill), expired; '' for none.
 * Pure.
 *
 * @param array $file
 * @param int   $now
 * @return string
 */
function ws_ai_outside_state($file, $now)
{
    $state = (string) ($file['state'] ?? '');

    if ($state === 'waiting') {
        return ws_ai_outside_waiting($file, $now) ? 'waiting' : 'expired';
    }

    return $state;
}

/**
 * The looks that still want an answer. Pure.
 *
 * @param array $person the person's file
 * @param int   $now
 * @return string[] look ids
 */
function ws_ai_outside_pending($person, $now)
{
    $out = array();

    foreach ((array) ($person['looks'] ?? array()) as $id => $asked) {
        if ((ws_ai_outside_user($id) > 0) && ((int) $asked <= (int) $now + 5) && (((int) $now - (int) $asked) <= WS_AI_SCREEN_ASK_TTL)) {
            $out[] = $id;
        }
    }

    return array_slice($out, -WS_AI_OUTSIDE_LOOKS);
}

/**
 * A look at the person's screen: the ask is left for the column and its
 * answer waited for.
 *
 * @param int    $user_id
 * @param int    $device_id the connection
 * @param string $app       its name, for the card
 * @param int    $wait      seconds
 * @return array seen, why; id, title, screen, text once seen
 */
function ws_ai_outside_look($user_id, $device_id, $app, $wait = WS_AI_SCREEN_WAIT)
{
    $user_id = (int) $user_id;
    $why = ws_ai_outside_reach($user_id);

    if ($why !== '') {
        return array('seen' => false, 'why' => $why);
    }

    ws_ai_outside_sweep();
    $id = 's' . $user_id . '-' . bin2hex(random_bytes(12));
    $now = time();
    $made = ws_ai_outside_change($id, function () use ($user_id, $device_id, $app, $now) {
        return array('user' => $user_id, 'device' => (int) $device_id, 'app' => ws_ai_fill_words($app, 60), 'asked' => $now);
    }, true);

    if (!$made || !ws_ai_outside_change($user_id, function ($person) use ($id, $now) {
        $looks = array();

        foreach (ws_ai_outside_pending($person, $now) as $one) {
            $looks[$one] = (int) $person['looks'][$one];
        }

        $looks[$id] = $now;
        $person['looks'] = $looks;

        return $person;
    }, true)) {
        return array('seen' => false, 'why' => 'late');
    }

    $until = microtime(true) + max(0, (int) $wait);

    do {
        $file = ws_ai_outside_file($id);

        if (!empty($file['answered'])) {
            ws_ai_outside_looked_keep($user_id, $id, $file);

            // The text is read once and not kept.
            ws_ai_outside_change($id, function ($data) {
                unset($data['text']);

                return $data;
            });

            return array('seen' => true, 'why' => '', 'id' => $id, 'title' => (string) ($file['title'] ?? ''), 'screen' => (string) ($file['screen'] ?? ''), 'text' => (string) ($file['text'] ?? ''));
        }

        // Turned off while the look waited: its file went with the switch.
        if (!$file) {
            return array('seen' => false, 'why' => 'off');
        }

        if (microtime(true) >= $until) {
            break;
        }

        usleep(250000);
    } while (true);

    @unlink(ws_ai_outside_path($id));
    $why = ws_ai_outside_reach($user_id);

    return array('seen' => false, 'why' => ($why !== '') ? $why : 'late');
}

/**
 * The fields of a look that travel outside the talk: all but the table of a
 * product's variants, which is filled from the talk alone. Pure.
 *
 * @param array|null $look ws_ai_fill_look_clean()
 * @return array|null null when no field is left
 */
function ws_ai_outside_form($look)
{
    if (!$look) {
        return null;
    }

    $look['fields'] = array_filter($look['fields'], function ($field) {
        return $field['type'] !== 'variants';
    });

    return $look['fields'] ? $look : null;
}

/**
 * The column's answer to every look that waits: the screen's text and the
 * fields that may be filled, cleaned as a talk's look is.
 *
 * @param int   $user_id
 * @param array $request text, form, title, screen, where
 * @return int the looks answered
 */
function ws_ai_outside_answer($user_id, $request)
{
    $now = time();
    $pending = array();

    ws_ai_outside_change((int) $user_id, function ($person) use ($now, &$pending) {
        $pending = ws_ai_outside_pending($person, $now);
        $person['looks'] = array();

        return $person;
    });

    if (!$pending) {
        return 0;
    }

    $text = ws_talk_screen_view_clean($request['text'] ?? '');
    $form = ws_ai_outside_form(ws_ai_fill_look_clean($request['form'] ?? null));
    $screen = is_string($request['screen'] ?? null) ? $request['screen'] : '';
    $where = ws_ai_outside_where($request['where'] ?? '');
    $answered = 0;

    foreach ($pending as $id) {
        $answered += ws_ai_outside_change($id, function ($file) use ($text, $form, $screen, $where, $request, $now) {
            $file['answered'] = $now;
            $file['where'] = $where;
            $file['session'] = ws_ai_outside_session();
            $file['text'] = ($text !== '') ? $text : 'Nothing on the screen could be read.';
            $file['title'] = ws_ai_fill_words($request['title'] ?? '', 160);
            $file['screen'] = preg_match('/^[a-z0-9_]{1,80}\.php$/D', $screen) ? $screen : '';

            if ($form) {
                $file['screen_form'] = $form;
            }

            return $file;
        }) ? 1 : 0;
    }

    return $answered;
}

/**
 * The screen the browser says it shows (its file, and its record or its
 * address), as the last look keeps it: compared, never read back. Pure.
 *
 * @param mixed $said
 * @return string '' when it named none
 */
function ws_ai_outside_where($said)
{
    return (is_string($said) && ($said !== '')) ? sha1($said) : '';
}

/**
 * This session, as the last look keeps it: the line about it goes with the
 * session the screen was looked at in.
 *
 * @return string
 */
function ws_ai_outside_session()
{
    return sha1('assistant_outside|' . (string) session_id());
}

/**
 * Keeps the last look: a connection was just handed what this person's
 * screen shows. Any earlier look, of whichever connection, is given up. A
 * file taken away with the switch is not made again.
 *
 * @param int    $user_id
 * @param string $id   the look
 * @param array  $file its file: device, where, session
 * @return bool kept
 */
function ws_ai_outside_looked_keep($user_id, $id, $file)
{
    return ws_ai_outside_change((int) $user_id, function ($person) use ($id, $file) {
        $person['looked'] = array(
            'id'      => (string) $id,
            'device'  => (int) ($file['device'] ?? 0),
            'where'   => (string) ($file['where'] ?? ''),
            'session' => (string) ($file['session'] ?? ''),
            'at'      => time(),
        );

        return $person;
    });
}

/**
 * Is the last look one of this very screen, in this session? Pure.
 *
 * @param mixed  $looked  the person's file: looked
 * @param string $where   ws_ai_outside_where()
 * @param string $session ws_ai_outside_session()
 * @return bool
 */
function ws_ai_outside_looked_here($looked, $where, $session)
{
    return is_array($looked) && ($where !== '') && (($looked['where'] ?? '') === $where) && (($looked['session'] ?? '') === $session) && (ws_ai_outside_user($looked['id'] ?? '') > 0) && ((int) ($looked['at'] ?? 0) > 0);
}

/**
 * The name of a person's connection that may look at their screen now; null
 * once it was ended or turned off, or the permission was taken from it.
 * Read as the Connected applications screen reads it.
 *
 * @param array $user      validate_user(): the owner whose rights bound it
 * @param int   $device_id
 * @return string|null '' for one without a name
 */
function ws_ai_outside_connection($user, $device_id)
{
    // Only these parts of the API open to a panel request; another one ends
    // it with an empty answer.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_gate.php');
    pg_api_panel_require('scopes');
    pg_api_panel_require('devices');
    require_once(PG_FUNCTIONS_DIR . '/includes/oauth/server.php');

    if (((int) $device_id <= 0) || empty($user['id']) || !api_devices_ready()) {
        return null;
    }

    $row = db_item("SELECT * FROM api_devices WHERE id = '" . (int) $device_id . "' AND user_id = '" . (int) $user['id'] . "' LIMIT 1");

    if (!is_array($row) || !$row) {
        return null;
    }

    if ((int) ($row['oauth_client_id'] ?? 0) > 0) {
        $app = pg_oauth_app();
        $client = db_item("SELECT status FROM oauth_clients WHERE id = '" . (int) $row['oauth_client_id'] . "' LIMIT 1");
        $scopes = pg_oauth_connection_turned_off($app, $client) ? array() : pg_oauth_connection_scopes($app, $user, $row);
    } else {
        $app = db_item("SELECT scopes FROM api_apps WHERE id = '" . (int) $row['app_id'] . "' AND kind = 'device' AND " . api_device_app_usable_where(time()) . " LIMIT 1");
        $scopes = (is_array($app) && $app) ? api_device_scopes($app, $user) : array();
    }

    return api_has_scope($scopes, 'workspace:screen') ? (string) $row['name'] : null;
}

/**
 * When the last look was, in the person's own time zone and the site's
 * clock: "14:32", and with its day once it is not today ("Yesterday 23:50").
 *
 * @param int $at
 * @param int $now
 * @return string
 */
function ws_ai_outside_looked_time($at, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    $zone = pg_time_uses_user_zone(array()) ? USER_TIMEZONE : '';
    $time = get_absolute_time(array('timestamp' => (int) $at, 'type' => 'time', 'format' => 'plain_text'));

    if (pg_notification_day($at, $now, $zone) === 'today') {
        return $time;
    }

    return pg_notification_short_time($at, $now, $zone, defined('DATE_FORMAT') ? DATE_FORMAT : 'day_month') . ' ' . $time;
}

/**
 * The line about the last look, plain text for the column's script: whole
 * for the title and the reader of a screen, and in three parts, so that a
 * long name is cut and never the time. Pure but for lang().
 *
 * @param string $id   the look, spoken once
 * @param string $name the connection's
 * @param string $time
 * @return array id, said, before, name, after
 */
function ws_ai_outside_looked_line($id, $name, $time)
{
    $name = ws_ai_fill_words($name, 200);
    $name = ($name !== '') ? $name : lang('An application');
    $parts = explode("\x01", lang(array('string' => '{var:1} looked at this screen, {var:2}', 'vars' => array("\x01", $time))), 2);

    return array(
        'id'     => (string) $id,
        'said'   => implode($name, $parts),
        'before' => (string) $parts[0],
        'name'   => $name,
        'after'  => (string) ($parts[1] ?? ''),
    );
}

/**
 * The line about the last look for the screen that asks; null for none.
 *
 * @param array $user   validate_user()
 * @param mixed $looked the person's file: looked
 * @param mixed $said   the request's where
 * @return array|null ws_ai_outside_looked_line()
 */
function ws_ai_outside_looked($user, $looked, $said)
{
    // The connection is asked for only once there is a line to draw.
    if (!ws_ai_outside_looked_here($looked, ws_ai_outside_where($said), ws_ai_outside_session())) {
        return null;
    }

    $name = ws_ai_outside_connection($user, $looked['device'] ?? 0);

    return ($name === null) ? null : ws_ai_outside_looked_line($looked['id'], $name, ws_ai_outside_looked_time((int) $looked['at'], time()));
}

/**
 * The page load a look's fields belong to: the first part of the look's
 * name in the browser. Pure.
 *
 * @param array $file
 * @return string
 */
function ws_ai_outside_page($file)
{
    return (string) strstr((string) ($file['screen_form']['look'] ?? ''), '-', true);
}

/**
 * The column's part of the bell's look: both stamps refreshed, whether a
 * look wants the screen or a fill waits for this very page, and who looked
 * at this screen last. Null unless this session has the switch on and the
 * column open.
 *
 * @param int   $user_id
 * @param mixed $said the request's assistant_screen: page (the page load's
 *                    name in the browser), where (the screen it shows)
 * @return array|null look (bool), fill (id and rev, null for none), looked
 *                    (ws_ai_outside_looked())
 */
function ws_ai_outside_poll($user_id, $said)
{
    // validate_user()'s row, as the panel's handlers keep it.
    global $user;

    // The bell's look loads this file alone, not the Workspace.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');

    $user_id = (int) $user_id;
    $page = is_array($said) && is_string($said['page'] ?? null) ? $said['page'] : '';

    if (($user_id <= 0) || !preg_match('/^[a-z0-9]{6,40}$/D', $page) || !pg_assistant_panel_watching() || !pg_assistant_panel_is_open()) {
        return null;
    }

    ws_ai_screen_watch_mark($user_id, true);
    pg_assistant_panel_mark($user_id, true);

    $person = ws_ai_outside_file($user_id);
    $out = array('look' => count(ws_ai_outside_pending($person, time())) > 0, 'fill' => null, 'looked' => ws_ai_outside_looked((is_array($user) && ((int) ($user['id'] ?? 0) === $user_id)) ? $user : array(), $person['looked'] ?? null, $said['where'] ?? ''));
    $id = $person['fill'] ?? '';
    $file = (ws_ai_outside_user($id) === $user_id) ? ws_ai_outside_file($id) : array();

    if (ws_ai_outside_waiting($file, time())) {
        if (ws_ai_outside_page($file) === $page) {
            $out['fill'] = array('id' => $id, 'rev' => (int) ($file['rev'] ?? 0));

            if (!empty($file['elsewhere'])) {
                ws_ai_outside_change($id, function ($data) {
                    unset($data['elsewhere']);

                    return $data;
                });
            }
        } elseif (empty($file['elsewhere'])) {
            // Another screen is in front: the sender is told so.
            ws_ai_outside_change($id, function ($data) {
                $data['elsewhere'] = time();

                return $data;
            });
        }
    }

    return $out;
}

/**
 * Does another connection's fill wait for the person: theirs to decide
 * before a second one is drawn. One whose screen is no longer in front holds
 * nobody up, since the person does not see it.
 *
 * @param array  $person    the person's file
 * @param string $id        the look the new fill is for
 * @param int    $device_id the connection that sends it
 * @return bool
 */
function ws_ai_outside_busy($person, $id, $device_id)
{
    $other = $person['fill'] ?? '';

    if (($other === $id) || (ws_ai_outside_user($other) <= 0)) {
        return false;
    }

    $file = ws_ai_outside_file($other);

    return ws_ai_outside_waiting($file, time()) && empty($file['elsewhere']) && ((int) ($file['device'] ?? 0) !== (int) $device_id);
}

/**
 * A fill checked and, unless rehearsed, left for the person as a card.
 * The same values sent again are the same fill: no second card, and the
 * answer says how the first one stands. Other values for a look whose fill
 * still waits are laid over it and the card is drawn again.
 *
 * @param int    $user_id
 * @param int    $device_id
 * @param string $id        the look
 * @param mixed  $fields    a list of key and value
 * @param bool   $rehearse  check only
 * @return array code ('' when it stands; off | shut | away | unknown |
 *               refused | busy), error, state, repeated, told
 *               (ws_claude_fill_present())
 */
function ws_ai_outside_fill($user_id, $device_id, $id, $fields, $rehearse = false)
{
    $user_id = (int) $user_id;
    $out = array('code' => '', 'error' => '', 'state' => '', 'repeated' => false, 'told' => ws_claude_fill_present(null));
    $why = ws_ai_outside_reach($user_id);

    if ($why !== '') {
        return array_merge($out, array('code' => $why, 'error' => ws_ai_outside_refusal($why)));
    }

    // Another person's look, another connection's and one that is gone read
    // the same.
    $file = (ws_ai_outside_user($id) === $user_id) ? ws_ai_outside_file($id) : array();

    if (empty($file['answered']) || ((int) $file['user'] !== $user_id) || ((int) $file['device'] !== (int) $device_id)) {
        return array_merge($out, array('code' => 'unknown', 'error' => lang('There is no such look at the screen, or it is too old. Look at the screen again.')));
    }

    $error = ws_claude_fill_shape($fields, 'fields', 'Nothing was sent.');

    if ($error !== '') {
        return array_merge($out, array('code' => 'refused', 'error' => $error));
    }

    $checked = ws_ai_fill_check(ws_ai_fill_look_of($id), $fields);

    if ($checked['error'] !== '') {
        return array_merge($out, array('code' => 'refused', 'error' => $checked['error']));
    }

    $out['told'] = ws_claude_fill_present(array('fields' => count($checked['fields']), 'written' => ($checked['error'] === '') ? ws_ai_fill_written(ws_ai_fill_look_of($id), $checked['fields']) : array(), 'not_written' => $checked['refused'], 'unsure' => $checked['unsure']));

    $busy = lang('Another application\'s values already wait for the person in the Assistant column. Try again once they have decided.');

    if (ws_ai_outside_busy(ws_ai_outside_file($user_id), $id, $device_id)) {
        return array_merge($out, array('code' => 'busy', 'error' => $busy));
    }

    if ($rehearse) {
        return $out;
    }

    $hash = sha1((string) json_encode($checked['fields']));

    // One at a time a person: two calls at once are one card.
    ws_ai_outside_change($user_id, function ($person) use ($user_id, $device_id, $id, $fields, $hash, $busy, &$out) {
        $now = time();
        $file = ws_ai_outside_file($id);
        $state = ws_ai_outside_state($file, $now);

        if ((($file['hash'] ?? '') === $hash) && !in_array($state, array('', 'expired', 'replaced'), true)) {
            $out['state'] = $state;
            $out['repeated'] = true;

            return null;
        }

        $other = $person['fill'] ?? '';

        if (($other !== $id) && (ws_ai_outside_user($other) === $user_id)) {
            // One may have come since it was asked above.
            if (ws_ai_outside_busy($person, $id, $device_id)) {
                $out['code'] = 'busy';
                $out['error'] = $busy;

                return null;
            }

            ws_ai_outside_change($other, function ($data) use ($now) {
                if (!ws_ai_outside_waiting($data, $now)) {
                    return null;
                }

                $data['state'] = 'replaced';
                unset($data['screen_fill']);

                return $data;
            });
        }

        if ($state !== 'waiting') {
            ws_ai_outside_change($id, function ($data) {
                unset($data['screen_fill'], $data['result']);

                return $data;
            });
        }

        $told = ws_ai_fill_run(array('id' => $id), $fields);

        if (isset($told['error'])) {
            $out['code'] = 'refused';
            $out['error'] = $told['error'];

            return null;
        }

        ws_ai_outside_change($id, function ($data) use ($hash, $now) {
            $data['state'] = 'waiting';
            $data['sent'] = $now;
            $data['hash'] = $hash;
            $data['rev'] = (int) ($data['rev'] ?? 0) + 1;
            unset($data['shown'], $data['elsewhere']);

            return $data;
        });

        $person['fill'] = $id;
        $out['state'] = 'waiting';

        return $person;
    }, true);

    if (($out['code'] === '') && ($out['state'] === '')) {
        $out['code'] = 'refused';
        $out['error'] = 'The values could not be kept. Nothing was sent.';
    }

    return $out;
}

/**
 * Waits until the column has drawn the card of a fill.
 *
 * @param string $id
 * @param int    $wait seconds
 * @return string shown, elsewhere (another screen is in front), or the
 *                state the fill has come to
 */
function ws_ai_outside_seen($id, $wait = WS_AI_SCREEN_WAIT)
{
    $until = microtime(true) + max(0, (int) $wait);

    do {
        $file = ws_ai_outside_file($id);
        $state = ws_ai_outside_state($file, time());

        if ($state !== 'waiting') {
            return ($state !== '') ? $state : 'expired';
        }

        if (!empty($file['shown'])) {
            return 'shown';
        }

        if (microtime(true) >= $until) {
            break;
        }

        usleep(250000);
    } while (true);

    return !empty($file['elsewhere']) ? 'elsewhere' : 'waiting';
}

/**
 * A value as the card shows it before it is written. Pure but for lang().
 *
 * @param array $field the look's field
 * @param mixed $value ws_ai_fill_value()'s
 * @return string
 */
function ws_ai_outside_said($field, $value)
{
    $type = (string) ($field['type'] ?? '');

    if ($type === 'checkbox') {
        return ($value === 'on') ? lang('On') : lang('Off');
    }

    $said = array();

    foreach ((array) $value as $one) {
        $one = (string) $one;

        foreach ((array) ($field['choices'] ?? array()) as $choice) {
            if (($choice[0] === $one) && ($choice[1] !== '')) {
                $one = $choice[1];
                break;
            }
        }

        $said[] = ($type === 'rich') ? html_entity_decode(strip_tags(str_replace('<', ' <', $one)), ENT_QUOTES, 'UTF-8') : $one;
    }

    $text = ws_ai_fill_words(implode(', ', $said), 200);

    return ($text !== '') ? $text : lang('Empty');
}

/**
 * The card of a waiting fill. Pure but for lang().
 *
 * @param string $id
 * @param array  $file
 * @return array id, rev, title, rows (label, said), words
 */
function ws_ai_outside_card($id, $file)
{
    $rows = array();
    $fields = (array) ($file['screen_fill']['fields'] ?? array());

    foreach ($fields as $row) {
        $rows[] = array(
            'label' => (string) (($row['label'] !== '') ? $row['label'] : $row['key']),
            'said'  => ws_ai_outside_said((array) ($file['screen_form']['fields'][$row['key']] ?? $row), $row['value']),
        );
    }

    $app = (string) ($file['app'] ?? '');
    $app = ($app !== '') ? $app : lang('An application');

    return array(
        'id'    => $id,
        'rev'   => (int) ($file['rev'] ?? 0),
        'title' => (count($rows) === 1)
            ? lang(array('string' => '{var:1} has 1 field for this screen', 'vars' => $app))
            : lang(array('string' => '{var:1} has {var:2} fields for this screen', 'vars' => array($app, count($rows)))),
        'rows'  => $rows,
        'words' => array(
            'fill'    => lang('Fill'),
            'dismiss' => lang('Dismiss'),
            'close'   => lang('Close'),
            'unsaved' => lang('Nothing is written until you press Fill, and nothing is saved until you save the screen.'),
            'gone'    => lang('These values no longer wait: they were taken back, decided in another tab or waited too long.'),
            'failed'  => lang('That could not be sent. Please try again.'),
            'all'     => lang(array('string' => 'Show all {var:1}', 'vars' => '{n}')),
            'fewer'   => lang('Show fewer'),
        ),
    );
}

/**
 * assistant_screen: the column's part of a look and of a waiting fill.
 *
 *   look     the screen's text and fields, for the looks that wait
 *   card     the card of the waiting fill, drawn now
 *   take     "Fill": the values, handed out once and only as the card showed
 *            them; a card that changed since is answered in their place
 *   dismiss  "Dismiss"; with left, the screen was gone when "Fill" was
 *            pressed
 *
 * Only the person's own, while their session has the switch on and the
 * column open.
 *
 * @param array $viewer  ws_viewer()
 * @param array $request do; id, rev; text, form, title, screen, where
 * @return array a respond() answer
 */
function ws_ai_outside_act($viewer, $request)
{
    $user_id = (int) ($viewer['id'] ?? 0);
    $do = is_string($request['do'] ?? null) ? $request['do'] : '';
    $gone = array('status' => 'success', 'data' => array('gone' => true));

    if (($user_id <= 0) || !pg_assistant_panel_watching() || !pg_assistant_panel_is_open()) {
        return $gone;
    }

    if ($do === 'look') {
        return array('status' => 'success', 'data' => array('answered' => ws_ai_outside_answer($user_id, $request)));
    }

    $id = is_string($request['id'] ?? null) ? $request['id'] : '';
    $rev = is_scalar($request['rev'] ?? null) ? (int) $request['rev'] : 0;

    if ((ws_ai_outside_user($id) !== $user_id) || !in_array($do, array('card', 'take', 'dismiss'), true)) {
        return $gone;
    }

    $data = array('gone' => true);

    ws_ai_outside_change($id, function ($file) use ($id, $do, $rev, $request, &$data) {
        $waits = ws_ai_outside_waiting($file, time());

        if ($do === 'dismiss') {
            if (!$waits && !((($file['state'] ?? '') === 'taken') && !empty($request['left']))) {
                return null;
            }

            $file['state'] = !empty($request['left']) ? 'left' : 'dismissed';
            unset($file['screen_fill']);

            return $file;
        }

        // Asked again at the press: a screen may have been closed since.
        if (!$waits || ws_ai_fill_screen_closed($file['screen_fill']['screen'] ?? '')) {
            return null;
        }

        if (($do === 'card') || ($rev !== (int) ($file['rev'] ?? 0))) {
            $file['shown'] = time();
            $data = array('card' => ws_ai_outside_card($id, $file));

            return $file;
        }

        $data = array('fill' => ws_ai_fill_line($id, $file));
        $file['state'] = 'taken';

        return $file;
    });

    return array('status' => 'success', 'data' => $data);
}

/**
 * What the column wrote of a taken fill, kept for the connection's next
 * look: how many fields and which were not. The values and what stood in
 * the fields before are not kept.
 *
 * @param array  $viewer ws_viewer()
 * @param string $id
 * @param mixed  $raw    the report (JSON)
 * @return bool kept
 */
function ws_ai_outside_report($viewer, $id, $raw)
{
    if (ws_ai_outside_user($id) !== (int) ($viewer['id'] ?? 0)) {
        return false;
    }

    $kept = false;

    ws_ai_outside_change($id, function ($file) use ($raw, &$kept) {
        $report = in_array($file['state'] ?? '', array('taken', 'filled'), true) ? ws_ai_fill_report_clean((array) ($file['screen_fill'] ?? array()), $raw) : null;

        if (!$report) {
            return null;
        }

        foreach ($file['screen_fill']['fields'] as $index => $row) {
            $file['screen_fill']['fields'][$index]['value'] = '';
        }

        $kept = true;
        $file['state'] = ($report['state'] === 'undone') ? 'undone' : 'filled';
        $file['result'] = array('fields' => count($report['rows']), 'left' => $report['left']);

        return $file;
    });

    return $kept;
}

/**
 * How the last fill of a connection stands, told with its next look.
 *
 * @param int $user_id
 * @param int $device_id
 * @return array|null look, state, fields (written), not_written
 */
function ws_ai_outside_last($user_id, $device_id)
{
    $id = ws_ai_outside_file((int) $user_id)['fill'] ?? '';
    $file = (ws_ai_outside_user($id) === (int) $user_id) ? ws_ai_outside_file($id) : array();
    $state = ws_ai_outside_state($file, time());

    if (($state === '') || ((int) ($file['device'] ?? 0) !== (int) $device_id)) {
        return null;
    }

    $words = ws_ai_fill_card_words()['why'];
    $left = array();

    foreach ((array) ($file['result']['left'] ?? array()) as $row) {
        $left[] = array('key' => (string) $row['key'], 'why' => (string) ($words[$row['why']] ?? $words['failed']));
    }

    return array('look' => $id, 'state' => $state, 'fields' => (int) ($file['result']['fields'] ?? 0), 'not_written' => $left);
}
