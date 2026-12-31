<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: Pinegrap AI says how much of the day's AI tokens is left. The
 * figure is the licence's daily count the site keeps
 * (includes/fn/ai_quota.php), the one the account menu's licence card
 * shows; the gateway is asked again only when the kept figure is due
 * (ws_ai_quota_refresh()).
 *
 * The tool read_ai_allowance is offered in the asker's own talk and in a
 * channel, to the people the licence card is shown to: members of the
 * panel, on a site with a subscription key. Never on a task or a note, in
 * the Studio, to a flow's job, an MCP server's alias or a model assistant,
 * whose tokens are not the licence's.
 *
 * While the day's count is spent, the licence is asked again every few
 * minutes, and an allowance raised meanwhile ends the hold
 * (ws_ai_allowance_ask()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * How often, in seconds, the site asks the licence for the day's count while
 * it is spent (ws_ai_allowance_ask()).
 */
if (!defined('WS_AI_ALLOWANCE_ASK_EVERY')) {
    define('WS_AI_ALLOWANCE_ASK_EVERY', 300);
}

/**
 * The tools of this file. Pure.
 *
 * @return string[]
 */
function ws_ai_allowance_tool_names()
{
    return array('read_ai_allowance');
}

/**
 * The tool's group (ws_ai_tool_groups()): the words that ask for it. Pure.
 *
 * @return array tools, about, words
 */
function ws_ai_allowance_group()
{
    return array(
        'tools' => ws_ai_allowance_tool_names(),
        'about' => 'how much of today\'s Pinegrap AI tokens is left',
        'words' => array('hak', 'kota', 'limit', 'token', 'jeton', 'kredi', 'kalan', 'allowance', 'quota', 'credit', 'left'),
    );
}

/**
 * The rule of the tool. Pure.
 *
 * @param array      $row   ws_ai_requests
 * @param array|null $asker ws_ai_viewer()
 * @param string     $key   the site's subscription key
 * @return bool
 */
function ws_ai_allowance_allowed($row, $asker, $key)
{
    foreach (array('note_id', 'task_id', 'page_id', 'assist_job_id', 'mcp_server_id') as $column) {
        if ((int) ($row[$column] ?? 0) > 0) {
            return false;
        }
    }

    return is_array($asker) && !empty($asker['member']) && ((int) ($row['channel_id'] ?? 0) > 0)
        && ((string) ($row['agent'] ?? 'ai') === 'ai') && (trim((string) $key) !== '');
}

/**
 * ws_ai_allowance_allowed() on this site.
 *
 * @param array      $row
 * @param array|null $asker
 * @return bool
 */
function ws_ai_allowance_offered($row, $asker)
{
    return ws_ai_allowance_allowed($row, $asker, defined('SUBSCRIPTION_KEY') ? (string) SUBSCRIPTION_KEY : '');
}

/**
 * The tool, where it is offered.
 *
 * @param callable   $tool ws_ai_tools()'s builder
 * @param array      $row
 * @param array|null $asker
 * @return array[]
 */
function ws_ai_allowance_tools($tool, $row, $asker)
{
    if (!ws_ai_allowance_offered($row, $asker)) {
        return array();
    }

    return array($tool('read_ai_allowance', 'Read how much of today\'s Pinegrap AI tokens the site\'s licence has left, when the person asks about their AI allowance, quota, limit or tokens. Never answer that from memory or from an earlier answer.', array(), array()));
}

/**
 * The day's allowance in figures. A new day whose figure was not read yet is
 * not known: other sites of the licence may have used its tokens. Pure.
 *
 * @param array|null $quota pg_ai_quota()
 * @param int        $now
 * @return array|null used, limit (0 = no daily limit), left and percent_left
 *                    (null with no limit), resets_at (0 when not known),
 *                    checked (when it was read); null while not known
 */
function ws_ai_allowance_figures($quota, $now)
{
    $view = pg_ai_quota_view($quota, $now);

    if (!is_array($view) || (((int) $quota['resets_at'] > 0) && ($now >= (int) $quota['resets_at']))) {
        return null;
    }

    $limited = ((int) $view['limit'] > 0);

    return array(
        'used'         => (int) $view['used'],
        'limit'        => (int) $view['limit'],
        'left'         => $limited ? max(0, (int) $view['limit'] - (int) $view['used']) : null,
        'percent_left' => $limited ? (100 - (int) $view['percent']) : null,
        'resets_at'    => (int) $view['resets_at'],
        'checked'      => (int) $quota['checked'],
    );
}

/**
 * What the model is told of the allowance: a figure, no daily limit, or not
 * known. Counts and times are written as the site writes them. Pure but for
 * the site's number and clock settings.
 *
 * @param array|null $quota pg_ai_quota()
 * @param int        $now
 * @return array
 */
function ws_ai_allowance_told($quota, $now)
{
    $figures = ws_ai_allowance_figures($quota, $now);

    if ($figures === null) {
        return array(
            'known' => false,
            'note'  => 'The site has not read today\'s figure yet. Say so and that it can be asked again in a moment; never guess one.',
        );
    }

    $told = array('known' => true);

    if ($figures['limit'] > 0) {
        $told['left_percent'] = $figures['percent_left'];
        $told['left_tokens'] = pg_ai_quota_number($figures['left']);
        $told['daily_limit_tokens'] = pg_ai_quota_number($figures['limit']);
        $note = 'Say the share left first (left_percent), then the tokens left of the daily limit and when it renews.';
    } else {
        $told['daily_limit'] = 'none';
        $note = 'Say that the licence has no daily limit, then the tokens used today.';
    }

    $told['used_tokens'] = pg_ai_quota_number($figures['used']);

    if ($figures['resets_at'] > 0) {
        $told['renews_at'] = pg_short_time_text($figures['resets_at'], 'time');
    }

    // Still due after the gateway was asked: it did not answer.
    if (pg_ai_quota_due($quota, $now)) {
        $note .= ' The newest count could not be read: say that this is the last one known, from ' . pg_short_time_text($figures['checked']) . '.';
    }

    $told['note'] = $note . ' Every site of the licence shares this allowance, and the answer you are writing is not counted yet: say both briefly. No money, and no guess of how many questions are left.';

    return $told;
}

/**
 * Runs the tool: the kept figure, asked again first when it is due.
 *
 * @param array      $row
 * @param array|null $asker
 * @return array what the model is told
 */
function ws_ai_allowance_tool_run($row, $asker)
{
    if (!ws_ai_allowance_offered($row, $asker)) {
        return array('error' => 'The allowance cannot be read here. The person sees it in the account menu, on the licence card.');
    }

    ws_ai_quota_refresh();

    return ws_ai_allowance_told(pg_ai_quota(), time());
}

/**
 * How many tokens of the day are left, by a kept count. Pure.
 *
 * @param array|null $quota pg_ai_quota()
 * @param int        $now
 * @return int|null PHP_INT_MAX with no daily limit; null while not known or
 *                  while AI is not part of the licence
 */
function ws_ai_allowance_room($quota, $now)
{
    $view = pg_ai_quota_view($quota, $now);

    if (!is_array($view)) {
        return null;
    }

    return ((int) $view['limit'] > 0) ? max(0, (int) $view['limit'] - (int) $view['used']) : PHP_INT_MAX;
}

/**
 * What is kept of the day's hold (config_text row ws_ai_allowance_hold). Pure.
 *
 * @param string $text
 * @return array until (config.ws_ai_hold_until as the refusal wrote it, 0 for
 *               none), room (the tokens left at the refusal), asked (when the
 *               licence was last asked), extra (left of the Site keeper's extra
 *               allowance when a call of its own was refused), wait (until when
 *               the keeper waits after a failed call of its own)
 */
function ws_ai_allowance_hold_read($text)
{
    $data = json_decode((string) $text, true);
    $data = is_array($data) ? $data : array();

    return array(
        'until' => max(0, (int) ($data['until'] ?? 0)),
        'room'  => max(0, (int) ($data['room'] ?? 0)),
        'asked' => max(0, (int) ($data['asked'] ?? 0)),
        'extra' => max(0, (int) ($data['extra'] ?? 0)),
        'wait'  => max(0, (int) ($data['wait'] ?? 0)),
    );
}

/**
 * The row of the day's hold as it stands now: pg_config_text() reads a row
 * once a request, and a refusal in this request may have written it since.
 *
 * @return string
 */
function ws_ai_allowance_hold_text()
{
    if (function_exists('pg_config_texts_kept')) {
        $kept = &pg_config_texts_kept();
        unset($kept['ws_ai_allowance_hold']);
    }

    return pg_config_text('ws_ai_allowance_hold');
}

/**
 * After the day's tokens were refused: which hold is the day's, and how much
 * was left then. A call that does not fit is refused with tokens still left,
 * so only more than that is room. The count is read again as a call is refused
 * (ws_ai_quota_refresh()); when that got no answer, the older count tells
 * nothing of what was left, and whatever is left at the next asking is room.
 *
 * @param int $until config.ws_ai_hold_until
 * @param int $now
 * @param int $extra left of the Site keeper's extra allowance when the call was its own
 */
function ws_ai_allowance_hold_keep($until, $now, $extra = 0)
{
    $quota = pg_ai_quota();
    $read = is_array($quota) && (((int) $now - (int) $quota['checked']) <= 30);
    $room = $read ? (int) ws_ai_allowance_room($quota, $now) : 0;

    pg_config_text_save('ws_ai_allowance_hold', json_encode(array(
        'until' => (int) $until,
        // "No limit" is an old count: the refusal says there is one.
        'room'  => ($room === PHP_INT_MAX) ? 0 : $room,
        'asked' => (int) $now,
    ) + (((int) $extra > 0) ? array('extra' => (int) $extra) : array())));
}

/**
 * May the licence be asked now? Not within WS_AI_ALLOWANCE_ASK_EVERY of the
 * refusal or of the last asking, answered or not. Pure.
 *
 * @param array $kept ws_ai_allowance_hold_read()
 * @param int   $now
 * @return bool
 */
function ws_ai_allowance_ask_due($kept, $now)
{
    return ((int) $now - (int) $kept['asked']) >= WS_AI_ALLOWANCE_ASK_EVERY;
}

/**
 * Does an answer end the day's hold? Only one read now, and only with more
 * left than when the call was refused. Pure.
 *
 * @param array      $kept  ws_ai_allowance_hold_read()
 * @param int        $hold  config.ws_ai_hold_until
 * @param array|null $quota pg_ai_quota() after the asking
 * @param int        $now   when it was asked
 * @return bool
 */
function ws_ai_allowance_hold_ends($kept, $hold, $quota, $now)
{
    return ((int) $hold > (int) $now) && ((int) $kept['until'] === (int) $hold)
        && is_array($quota) && ((int) $quota['checked'] >= (int) $now)
        && ((int) ws_ai_allowance_room($quota, $now) > (int) $kept['room']);
}

/**
 * Asks the licence for the day's count again while it is spent, once in
 * WS_AI_ALLOWANCE_ASK_EVERY for the whole site, and lifts the day's hold when
 * the allowance was raised. A hold for any other reason stays as it is.
 *
 * @return bool the hold was lifted
 */
function ws_ai_allowance_ask()
{
    $now = time();
    $text = ws_ai_allowance_hold_text();
    $kept = ws_ai_allowance_hold_read($text);

    if (!ws_ai_allowance_ask_due($kept, $now)
        // Of two screens that wait, one asks.
        || !pg_config_text_claim('ws_ai_allowance_hold', $text, json_encode(array('asked' => $now) + $kept))) {
        return false;
    }

    ws_ai_quota_refresh(true);
    $hold = ws_ai_config(true)['hold_until'];

    if (!ws_ai_allowance_hold_ends($kept, $hold, pg_ai_quota(), $now)) {
        return false;
    }

    db("UPDATE config SET ws_ai_error = '', ws_ai_hold_until = 0 WHERE ws_ai_hold_until = '" . (int) $hold . "'");
    ws_ai_config(true);

    // The lines that said when it is tried next are drawn again.
    foreach ((array) db_values("SELECT message_id FROM ws_ai_requests WHERE agent = 'ai' AND status IN ('queued', 'running')") as $message_id) {
        ws_message_touch($message_id);
    }

    return true;
}

/**
 * Is the hold that stands the day's allowance's own?
 *
 * @param int $hold config.ws_ai_hold_until
 * @return bool
 */
function ws_ai_allowance_holds($hold)
{
    return ((int) $hold > 0) && (ws_ai_allowance_hold_read(ws_ai_allowance_hold_text())['until'] === (int) $hold);
}

/**
 * Pinegrap AI's last error as the settings say it: the day's allowance is not
 * used up any more once its hold is over, and a failed call is told until one
 * is answered.
 *
 * @param array $config ws_ai_config()
 * @param int   $now
 * @return string '' for none
 */
function ws_ai_error_now($config, $now)
{
    return (((int) $config['hold_until'] <= (int) $now) && ws_ai_allowance_holds($config['hold_until'])) ? '' : (string) $config['error'];
}
