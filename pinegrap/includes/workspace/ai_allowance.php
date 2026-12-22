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
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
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
 * The day's allowance in figures. Pure.
 *
 * @param array|null $quota pg_ai_quota()
 * @param int        $now
 * @return array|null used, limit (0 = no daily limit), left and percent_left
 *                    (null with no limit), resets_at (0 when not known);
 *                    null while nothing is known
 */
function ws_ai_allowance_figures($quota, $now)
{
    $view = pg_ai_quota_view($quota, $now);

    if (!is_array($view)) {
        return null;
    }

    $limited = ((int) $view['limit'] > 0);

    return array(
        'used'         => (int) $view['used'],
        'limit'        => (int) $view['limit'],
        'left'         => $limited ? max(0, (int) $view['limit'] - (int) $view['used']) : null,
        'percent_left' => $limited ? (100 - (int) $view['percent']) : null,
        'resets_at'    => (int) $view['resets_at'],
    );
}

/**
 * What the model is told of the allowance: a figure, no daily limit, or not
 * known (nothing read yet, or a new day's figure not read yet). Counts and times are written as the site writes them. Pure but for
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
            'note'  => 'The site does not know today\'s figure yet. Say so; never guess one.',
        );
    }

    // Still due after the gateway was asked: it did not answer.
    $old = pg_ai_quota_due($quota, $now);

    // Other sites of the licence may have used the new day's tokens.
    if ($old && ((int) $quota['resets_at'] > 0) && ($now >= (int) $quota['resets_at'])) {
        return array(
            'known' => false,
            'note'  => 'A new day has begun and its figure could not be read yet. Say so and that it can be asked again in a moment; never guess one.',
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

    if ($old) {
        $note .= ' The newest count could not be read: say that this is the last one known, from ' . pg_short_time_text((int) $quota['checked']) . '.';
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
