<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the module asks of the assistant's kinds and tools in
 * requests that run neither: which kinds are a person's own, which only a
 * person applies, whether a request is the digest's, and the limits the Site
 * API's descriptions name. The files behind them are loaded by what uses
 * them: ai_kind_files.php, ai_tool_files.php, canvas_files.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The most fields one answer fills on a screen (ai_screen_fill.php).
if (!defined('WS_AI_FILL_MOST')) {
    define('WS_AI_FILL_MOST', 100);
}

// How long a look at the screen waits for the column's fresh text, and a fill
// from outside a talk for the person, seconds (ai_screen.php,
// ai_screen_outside.php).
if (!defined('WS_AI_SCREEN_WAIT')) {
    define('WS_AI_SCREEN_WAIT', 15);
}

if (!defined('WS_AI_OUTSIDE_FILL_TTL')) {
    define('WS_AI_OUTSIDE_FILL_TTL', 600);
}

/**
 * The kinds that write what is the asker's own, never another person's. Pure.
 *
 * @return string[]
 */
function ws_ai_pk_own_kinds()
{
    return array('own_status', 'own_quiet_hours', 'own_plan');
}

/**
 * Whether a channel is this person's own talk with an assistant. Pure.
 *
 * @param array|null $channel
 * @param int        $user_id
 * @return bool
 */
function ws_ai_pk_own_talk($channel, $user_id)
{
    return ((int) $user_id > 0) && ws_channel_is_assistant_talk($channel) && ((int) ($channel['created_by'] ?? 0) === (int) $user_id);
}

/**
 * Whether only a person's own press applies a kind: no leave given for a
 * job, no agent's tier, no flow and no scheduled change. Pure but for the
 * catalogue.
 *
 * @param string     $type
 * @param array|null $types ws_change_types()
 * @return bool
 */
function ws_change_person_only($type, $types = null)
{
    $types = ($types === null) ? ws_change_types() : $types;

    return !empty($types[(string) $type]['person_only']);
}

/**
 * The kinds a flow's boxes may offer, from a list keyed by kind: the ones
 * only a person applies are left out. Pure but for the catalogue.
 *
 * @param array $kinds
 * @return array
 */
function ws_change_flow_kinds($kinds)
{
    return array_filter((array) $kinds, function ($type) {
        return !ws_change_person_only($type);
    }, ARRAY_FILTER_USE_KEY);
}

/**
 * Whether a bulk change is of this kind. Pure.
 *
 * @param mixed $spec
 * @return bool
 */
function ws_ai_mk_is($spec)
{
    return is_array($spec) && ((string) ($spec['type'] ?? '') === 'mail_state');
}

/**
 * Is a ws_ai_requests row a daily digest the loop writes: Pinegrap AI's or a
 * model assistant's? Claude's summary request, with another agent. Pure.
 *
 * @param array $row
 * @return bool
 */
function ws_digest_ai_is_request($row)
{
    return is_array($row)
        && ((($row['agent'] ?? '') === 'ai') || (ws_talk_model_id((string) ($row['agent'] ?? '')) > 0))
        && ws_claude_is_summary_request($row);
}

/**
 * The types of field that may be filled, each with what its value looks
 * like, for the model. A type that is not here (a file, a password, a
 * hidden or code field) is never filled. Pure.
 *
 * @return array type => words
 */
function ws_ai_fill_types()
{
    return array(
        'text'     => 'one line of text',
        'textarea' => 'text',
        'rich'     => 'simple HTML (p, h2, h3, ul, ol, li, strong, em, a)',
        'number'   => 'a plain number, such as 12.5',
        'money'    => 'a plain number with a dot, such as 1234.56',
        'date'     => 'YYYY-MM-DD',
        'datetime' => 'YYYY-MM-DD HH:MM',
        'time'     => 'HH:MM, 24-hour',
        'checkbox' => 'on or off',
        'radio'    => 'one of its choices',
        'select'   => 'one of its choices',
        'multi'    => 'a list of its choices',
        'chips'    => 'a list of words',
        'picker'   => 'the id or the exact name of the record',
        'email'    => 'an e-mail address',
        'url'      => 'a web address',
        'tel'      => 'a phone number',
        'color'    => '#rrggbb',
        'pictures' => 'the whole list, the cover first: a file id, or the exact name of a picture already there',
        'variants' => 'JSON, as its line in screen_fields says',
    );
}

/**
 * How a value is written, by its field's type. Pure.
 *
 * @param string[] $but types left out
 * @return string
 */
function ws_claude_fill_types_text($but = array())
{
    $kinds = array();

    foreach (array_diff_key(ws_ai_fill_types(), array_flip($but)) as $type => $words) {
        $kinds[] = $type . ': ' . $words;
    }

    return implode('; ', $kinds);
}

/**
 * Is today's digest due? On, written by Pinegrap AI or a model assistant, a
 * channel, its hour reached in the site's zone, and none asked for yet
 * today. Pure.
 *
 * @param array $digest   ws_digest_config()
 * @param int   $now_hour the hour now, 0-23
 * @param bool  $asked    a digest request was made today
 * @return bool
 */
function ws_digest_ai_due($digest, $now_hour, $asked)
{
    $hour = (int) ($digest['hour'] ?? -1);

    return !empty($digest['on'])
        && ((($digest['writer'] ?? '') === 'ai') || (ws_talk_model_id((string) ($digest['writer'] ?? '')) > 0))
        && ((int) ($digest['channel_id'] ?? 0) > 0)
        && !empty($digest['topics'])
        && ($hour >= 0) && ($hour <= 23)
        && ((int) $now_hour >= $hour)
        && !$asked;
}

/**
 * The marks of the board imports a press began: asked by every tick and every
 * job, which load what goes on with one (ai_board_kinds.php,
 * ws_ai_bk_import_continue()) only while there is one.
 *
 * @return string[] paths
 */
function ws_ai_bk_import_waiting()
{
    $directory = ws_note_import_temp_dir();

    return ($directory === '') ? array() : (array) glob($directory . '/ws_board_import_*/change.txt');
}
