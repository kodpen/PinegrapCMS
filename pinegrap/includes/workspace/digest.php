<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the daily digest's setting: whether an assistant writes a
 * few lines on the site each day, which one (Claude or Pinegrap AI, only
 * one that is ready), at which hour, in which channel and on which topics.
 * One JSON row of config_text (ws_daily_digest); the first read copies
 * Claude's daily summary hour and channel from config into it. Drawn as
 * the row "Daily digest" of Site Settings > Assistants and agents.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The config_text row that holds the setting. */
define('WS_DIGEST_SETTING', 'ws_daily_digest');

/** The hour a digest is written at when none was chosen. */
define('WS_DIGEST_DEFAULT_HOUR', 8);

/**
 * The topics a digest may cover, in the order they are offered, each with
 * the Pinegrap AI tool it reads them with: a topic whose tool has not landed
 * is not offered. The keys are stored and never renamed: "figures" reads
 * "What changed" on the card.
 *
 * @return array key => array(label, tool, help: a line under the box, '' for none)
 */
function ws_digest_topics()
{
    return array(
        'mail'      => array('label' => lang('E-mail'), 'tool' => 'list_mail', 'help' => ''),
        'orders'    => array('label' => lang('Orders'), 'tool' => 'read_record', 'help' => ''),
        'approvals' => array('label' => lang('Waiting for approval'), 'tool' => 'list_waiting', 'help' => ''),
        'flows'     => array('label' => lang('Flows that failed'), 'tool' => 'read_flow_runs', 'help' => ''),
        'tasks'     => array('label' => lang('Tasks and deadlines'), 'tool' => 'read_task', 'help' => ''),
        'stock'     => array('label' => lang('Stock and campaigns'), 'tool' => 'read_record', 'help' => ''),
        'figures'   => array('label' => lang('What changed'), 'tool' => 'read_report', 'help' => lang('Only what differs from a usual day.')),
    );
}

/**
 * The topics a row stored before the key "known" knew: a topic added since
 * is ticked on such a row, so a site that had the digest on gets it without
 * a visit to the settings.
 *
 * @return string[]
 */
function ws_digest_topics_first()
{
    return array('mail', 'orders', 'approvals', 'flows', 'figures');
}

/**
 * The topics offered: those whose tool is among the assistant's tools. Pure
 * but for lang().
 *
 * @param string[] $tool_names ws_ai_tool_names()
 * @return string[] topic keys
 */
function ws_digest_topics_offered($tool_names)
{
    $out = array();

    foreach (ws_digest_topics() as $key => $topic) {
        if (in_array($topic['tool'], (array) $tool_names, true)) {
            $out[] = $key;
        }
    }

    return $out;
}

/**
 * The setting with every key in place and every value in its range. Pure
 * but for lang().
 *
 * @param mixed $value the decoded JSON row, or anything else for the defaults
 * @return array on, writer (claude|ai|model:<id>, '' while nobody chose one), hour
 *               (0-23), channel_id, topics, known (the topics the row
 *               was stored with, ticked or not: every one), by (the administrator who
 *               switched it on, 0 when not known), quiet (the last day
 *               whose sheet had nothing, Y-m-d, '' for none)
 */
function ws_digest_normalize($value)
{
    $value = is_array($value) ? $value : array();
    $hour = $value['hour'] ?? WS_DIGEST_DEFAULT_HOUR;
    $hour = (is_numeric($hour) && ((int) $hour >= 0) && ((int) $hour <= 23)) ? (int) $hour : WS_DIGEST_DEFAULT_HOUR;
    $topics = array_keys(ws_digest_topics());

    if (isset($value['topics']) && is_array($value['topics'])) {
        // A topic the row did not know when it was stored is ticked; one it
        // knew is ticked only when stored so.
        $known = (isset($value['known']) && is_array($value['known'])) ? array_map('strval', $value['known']) : ws_digest_topics_first();
        $chosen = array_merge(array_map('strval', $value['topics']), array_diff($topics, $known));
        $topics = array_values(array_intersect($topics, $chosen));
    }

    return array(
        'on'         => !empty($value['on']),
        'writer'     => (is_string($value['writer'] ?? null) && ws_talk_assistant_known($value['writer'])) ? $value['writer'] : '',
        'hour'       => $hour,
        'channel_id' => max(0, (int) ($value['channel_id'] ?? 0)),
        'topics'     => $topics,
        'known'      => array_keys(ws_digest_topics()),
        'by'         => max(0, (int) ($value['by'] ?? 0)),
        'quiet'      => (is_string($value['quiet'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value['quiet'])) ? $value['quiet'] : '',
    );
}

/**
 * Who writes the digest. A row that is on, or one an administrator saved
 * (by set, or a writer other than Claude), names its writer. Nobody chose
 * one when there is no writer, or the row is off, has by 0 and names
 * Claude (what the first read stored before the default became Pinegrap
 * AI): then Pinegrap AI when it is ready, else Claude when it is ready,
 * else Pinegrap AI. Pure.
 *
 * @param array $digest       ws_digest_normalize()
 * @param bool  $ai_ready     ws_ai_ready()
 * @param bool  $claude_ready ws_claude_ready()
 * @return string claude, ai or model:<id>
 */
function ws_digest_writer($digest, $ai_ready, $claude_ready)
{
    $writer = (string) ($digest['writer'] ?? '');

    if (!empty($digest['on'])) {
        // A row on with no writer predates the key: it was read as Claude.
        return (($writer === 'ai') || (ws_talk_model_id($writer) > 0)) ? $writer : 'claude';
    }

    $chosen = ($writer === 'ai') || (ws_talk_model_id($writer) > 0) || (($writer === 'claude') && ((int) ($digest['by'] ?? 0) > 0));

    if ($chosen) {
        return $writer;
    }

    return ($ai_ready || !$claude_ready) ? 'ai' : 'claude';
}

/**
 * The setting copied from Claude's daily summary in config: on when it had
 * an hour and a channel, written by Claude, every topic; off, the writer
 * is left open (ws_digest_writer()). Pure but for lang().
 *
 * @param int $hour       config.ws_claude_summary_hour (255 when off)
 * @param int $channel_id config.ws_claude_summary_channel_id
 * @return array ws_digest_normalize()
 */
function ws_digest_seed($hour, $channel_id)
{
    $hour = (int) $hour;
    $on = ($hour >= 0) && ($hour <= 23) && ((int) $channel_id > 0);

    return ws_digest_normalize(array(
        'on'         => $on,
        'writer'     => $on ? 'claude' : '',
        'hour'       => (($hour >= 0) && ($hour <= 23)) ? $hour : WS_DIGEST_DEFAULT_HOUR,
        'channel_id' => (int) $channel_id,
    ));
}

/**
 * The setting as stored, its writer read by ws_digest_writer(), so every
 * reader (the card, the row's line, Claude's summary, the dashboard) sees
 * one value. The first read on a site writes the row from Claude's daily
 * summary columns of config, which are not read after that.
 *
 * @param bool $fresh read the row again (after a save)
 * @return array ws_digest_normalize(), writer claude, ai or model:<id>
 */
function ws_digest_config($fresh = false)
{
    static $config = null;

    if (($config !== null) && !$fresh) {
        return $config;
    }

    if (!pg_schema_has('config_text')) {
        $config = ws_digest_with_writer(ws_digest_normalize(null));

        return $config;
    }

    // Read past pg_config_text()'s cache: a save in this request changes it.
    $stored = (string) db_value("SELECT value FROM config_text WHERE name = '" . e(WS_DIGEST_SETTING) . "'");

    if ($stored === '') {
        $row = (function_exists('ws_claude_summary_ready') && ws_claude_summary_ready())
            ? (array) db_item("SELECT ws_claude_summary_hour, ws_claude_summary_channel_id FROM config LIMIT 1")
            : array();
        $seed = ws_digest_seed($row['ws_claude_summary_hour'] ?? 255, $row['ws_claude_summary_channel_id'] ?? 0);

        // Only the first of two requests that both found no row writes it.
        pg_config_text_claim(WS_DIGEST_SETTING, '', json_encode($seed));
        $config = ws_digest_with_writer($seed);

        return $config;
    }

    $config = ws_digest_with_writer(ws_digest_normalize(json_decode($stored, true)));

    return $config;
}

/**
 * The setting with its writer read by ws_digest_writer() from the writers
 * that are ready now. Only the two the product brings are asked about: a
 * model assistant writes only where it was chosen.
 *
 * @param array $digest ws_digest_normalize()
 * @return array
 */
function ws_digest_with_writer($digest)
{
    $digest['writer'] = ws_digest_writer($digest, ws_digest_writer_ready('ai'), ws_digest_writer_ready('claude'));

    return $digest;
}

/**
 * Stores the setting.
 *
 * @param array $digest ws_digest_normalize()
 * @return bool
 */
function ws_digest_save($digest)
{
    // A save from the settings carries no quiet mark: today's stays.
    if ((string) ($digest['quiet'] ?? '') === '') {
        $digest['quiet'] = ws_digest_config()['quiet'] ?? '';
    }

    $ok = pg_config_text_save(WS_DIGEST_SETTING, json_encode(ws_digest_normalize($digest)));
    ws_digest_config(true);

    return $ok;
}

/**
 * Can this assistant write a digest now: switched on, with nothing it still
 * lacks? A model assistant only while a person can talk with it
 * (ws_talk_assistant_on()).
 *
 * @param string $writer ai | claude | model:<id>
 * @return bool
 */
function ws_digest_writer_ready($writer)
{
    if ($writer === 'claude') {
        return function_exists('ws_claude_ready') && ws_claude_schema_ready() && ws_claude_ready();
    }

    if (!function_exists('ws_ai_ready') || !function_exists('ws_ai_schema_ready') || !ws_ai_schema_ready()) {
        return false;
    }

    if ($writer === 'ai') {
        return ws_ai_ready();
    }

    $agent = ((ws_talk_model_id($writer) > 0) && ws_talk_assistant_on($writer)) ? ws_model_agent_row(ws_talk_model_id($writer)) : null;

    return $agent && (ws_model_agent_missing($agent) === '');
}

/**
 * The writers that are ready, by key, in the order the talks' assistants
 * have (ws_talk_assistants()).
 *
 * @return array key => name
 */
function ws_digest_writers()
{
    $out = array();

    foreach (ws_talk_assistants() as $key) {
        if (ws_digest_writer_ready($key)) {
            $out[$key] = ws_digest_writer_name($key);
        }
    }

    return $out;
}

/**
 * A writer's name, ready or not.
 *
 * @param string $writer claude, ai or model:<id>
 * @return string
 */
function ws_digest_writer_name($writer)
{
    $name = ws_talk_assistant_name($writer);

    return ($name !== '') ? $name : lang('Claude');
}

/**
 * May a writer be asked in a channel?
 *
 * @param string $writer
 * @param array  $channel ws_channel()
 * @return bool
 */
function ws_digest_channel_allowed($writer, $channel)
{
    if ($writer === 'ai') {
        return function_exists('ws_ai_channel_allowed') && ws_ai_channel_allowed($channel);
    }

    if (ws_talk_model_id($writer) > 0) {
        return ws_model_channel_allowed(array('id' => ws_talk_model_id($writer)), $channel);
    }

    return function_exists('ws_claude_channel_allowed') && ws_claude_channel_allowed($channel);
}

/**
 * The channels a digest may be written in, for each writer: open, not
 * archived, and the writer may be asked there.
 *
 * @param string[] $writers writer keys
 * @return array writer => array(id => name)
 */
function ws_digest_channels($writers)
{
    $out = array_fill_keys((array) $writers, array());

    if (!$out) {
        return $out;
    }

    // The channels each model assistant was let into, in one query.
    $let = array();
    $ids = array_values(array_filter(array_map('ws_talk_model_id', array_keys($out))));

    foreach ($ids ? (array) db_items("SELECT * FROM ws_channel_agents WHERE agent_id IN (" . implode(',', $ids) . ")") : array() as $row) {
        $let[(int) $row['agent_id']][(int) $row['channel_id']] = $row;
    }

    foreach ((array) db_values("SELECT id FROM ws_channels WHERE kind IN ('public', 'private') AND archived_at = 0 ORDER BY name LIMIT 200") as $id) {
        $channel = ws_channel($id);

        if (!$channel) {
            continue;
        }

        foreach (array_keys($out) as $writer) {
            $model = ws_talk_model_id($writer);

            if (($model > 0) ? ws_model_channel_verdict($channel, $let[$model][(int) $channel['id']] ?? null) : ws_digest_channel_allowed($writer, $channel)) {
                $out[$writer][(int) $channel['id']] = (string) $channel['name'];
            }
        }
    }

    return $out;
}

/**
 * The card's fields as posted.
 *
 * @param array $source $_POST
 * @return array on, writer, hour, channel_id, topics
 */
function ws_digest_input($source)
{
    $read = function ($name) use ($source) {
        $value = $source['ws_digest_' . $name] ?? null;

        return is_scalar($value) ? trim((string) $value) : '';
    };

    $topics = array();

    foreach ((array) ($source['ws_digest_topic'] ?? array()) as $topic) {
        if (is_scalar($topic)) {
            $topics[] = (string) $topic;
        }
    }

    return array(
        'on'         => ($read('on') !== '') && ($read('on') !== '0'),
        'writer'     => $read('writer'),
        'hour'       => $read('hour'),
        'channel_id' => (int) $read('channel'),
        'topics'     => $topics,
    );
}

/**
 * Checks the posted setting. On, it needs a writer that is ready, a channel
 * that writer may be asked in (unless both are posted as stored, on), an
 * hour and one topic offered. A topic not offered keeps what is stored, as
 * its box is not drawn. Off, the values are kept as far as they are valid.
 * Pure but for lang().
 *
 * @param array    $input    ws_digest_input()
 * @param array    $stored   ws_digest_config()
 * @param array    $writers  ws_digest_writers()
 * @param array    $channels ws_digest_channels()
 * @param string[] $offered  ws_digest_topics_offered()
 * @return array refused (field => sentence), digest (ws_digest_normalize())
 */
function ws_digest_check($input, $stored, $writers, $channels, $offered)
{
    $refused = array();
    $writer = (string) $input['writer'];
    $hour = (string) $input['hour'];
    $hour_ok = preg_match('/^[0-9]{1,2}$/', $hour) && ((int) $hour <= 23);
    $topics = array_values(array_intersect((array) $input['topics'], (array) $offered));
    $kept = array_values(array_diff((array) $stored['topics'], (array) $offered));

    // On as stored, with the same writer and channel: the row's line already
    // says what is missing, and refusing would refuse every other card of
    // the pane's one Save, Pinegrap AI's own switch among them. A channel
    // since archived or deleted is not listed, so its select posts 0: that
    // keeps the stored one, as the digest below does.
    $kept_on = !empty($stored['on']) && ($writer === (string) $stored['writer'])
        && in_array((int) $input['channel_id'], array(0, (int) $stored['channel_id']), true);

    if ($input['on']) {
        if (!$kept_on && !isset($writers[$writer])) {
            $refused['writer'] = lang('Choose who writes the digest: an assistant that is ready.');
        } elseif (!$kept_on && !isset($channels[$writer][(int) $input['channel_id']])) {
            $refused['channel'] = lang('Choose a channel the writer may be asked in.');
        }

        if (!$hour_ok) {
            $refused['hour'] = lang('Choose the hour the digest is written at.');
        }

        if (!$topics) {
            $refused['topic'] = lang('Choose at least one topic.');
        }
    }

    return array(
        'refused' => $refused,
        'digest'  => ws_digest_normalize(array(
            'on'         => $input['on'],
            'writer'     => ws_talk_assistant_known($writer) ? $writer : $stored['writer'],
            'hour'       => $hour_ok ? (int) $hour : $stored['hour'],
            'channel_id' => ((int) $input['channel_id'] > 0) ? (int) $input['channel_id'] : $stored['channel_id'],
            'topics'     => array_merge($topics, $kept),
            // Every box was drawn or kept: one left unticked stays so.
            'known'      => array_keys(ws_digest_topics()),
            'by'         => (int) ($stored['by'] ?? 0),
        )),
    );
}

/**
 * Who the digest is written for: the administrator who switches it on is
 * kept until it is switched off and on again, so a Save by another
 * administrator does not change whose rights it reads with. Off with
 * nobody's writer yet, a Save that picks another writer than the one shown
 * is the administrator's choice (ws_digest_writer()). Pure.
 *
 * @param array $digest  the checked digest
 * @param array $stored  ws_digest_config()
 * @param int   $user_id the administrator saving
 * @return int
 */
function ws_digest_by($digest, $stored, $user_id)
{
    if (empty($digest['on'])) {
        $by = (int) ($stored['by'] ?? 0);

        return (($by <= 0) && ((string) ($digest['writer'] ?? '') !== (string) ($stored['writer'] ?? ''))) ? max(0, (int) $user_id) : $by;
    }

    return (empty($stored['on']) || ((int) ($stored['by'] ?? 0) <= 0)) ? max(0, (int) $user_id) : (int) $stored['by'];
}

/**
 * Does the posted setting differ from the stored one? Pure.
 *
 * @param array $digest the checked digest
 * @param array $stored ws_digest_config()
 * @return bool
 */
function ws_digest_changed($digest, $stored)
{
    $a = ws_digest_normalize($digest);
    $b = ws_digest_normalize($stored);
    // The quiet day is the sheet's mark, never a change of the setting.
    unset($a['quiet'], $b['quiet']);
    sort($a['topics']);
    sort($b['topics']);

    return $a !== $b;
}

/**
 * The row's line of state: "Off", or "Every day at 08:00 · Pinegrap AI ·
 * #channel"; on with a writer that is not ready, no channel, a channel the
 * writer may not be asked in or a person to ask for who has left, what is
 * missing, with attention. Pure but for lang().
 *
 * @param array  $digest       ws_digest_config()
 * @param bool   $writer_ready
 * @param string $channel_name '' when the channel is gone
 * @param string $problem      ws_digest_problem()
 * @return array line, pill, attention
 */
function ws_digest_fold($digest, $writer_ready, $channel_name, $problem = '', $keeper = null)
{
    if (empty($digest['on'])) {
        return array('line' => lang('Off'), 'pill' => array(lang('Off'), 'pg-tone-gray'), 'attention' => false);
    }

    // The Site keeper's duty writes it; the writer below stands in.
    if ($keeper && ($channel_name !== '')) {
        return array(
            'line'      => (($keeper['when'] !== '') ? lang(array('string' => 'Every day at {var:1}', 'vars' => $keeper['when'])) . ' · ' : '') . lang('Written by the Site keeper') . ' · #' . $channel_name,
            'pill'      => array(lang('On'), 'pg-tone-teal'),
            'attention' => false,
        );
    }

    $writer = ws_digest_writer_name($digest['writer']);

    if (!$writer_ready) {
        return array('line' => lang(array('string' => '{var:1} is not ready, so no digest is written.', 'vars' => $writer)), 'pill' => array(lang('Not ready'), 'pg-tone-amber'), 'attention' => true);
    }

    if ($channel_name === '') {
        return array('line' => lang('Choose the channel the digest is written in.'), 'pill' => array(lang('Not ready'), 'pg-tone-amber'), 'attention' => true);
    }

    // No request is queued (Claude) or every one fails (Pinegrap AI): the
    // row says why, as the card on the dashboard does.
    if ($problem === 'channel') {
        return array('line' => lang(array('string' => '{var:1} may not be asked in #{var:2}, so no digest is written.', 'vars' => array($writer, $channel_name))), 'pill' => array(lang('Not ready'), 'pg-tone-amber'), 'attention' => true);
    }

    if ($problem === 'asker') {
        return array('line' => lang('The person who switched the digest on is no longer a member: switch it off and on again.'), 'pill' => array(lang('Not ready'), 'pg-tone-amber'), 'attention' => true);
    }

    return array(
        'line'      => lang(array('string' => 'Every day at {var:1}', 'vars' => pg_form_output_time(sprintf('%02d:00', (int) $digest['hour'])))) . ' · ' . $writer . ' · #' . $channel_name,
        'pill'      => array(lang('On'), 'pg-tone-teal'),
        'attention' => false,
    );
}

/**
 * What keeps a digest that is on, ready and in a channel from being
 * written: 'channel' when its writer may not be asked there (a channel made
 * private, or closed to the writer), 'asker' when Pinegrap AI or a model
 * assistant writes it and the person it is asked for is no longer a member
 * (ws_ai_start() fails every request); '' otherwise. Pure.
 *
 * @param array      $digest       ws_digest_config()
 * @param array|null $channel      ws_channel() of the digest's channel
 * @param bool       $asker_member ws_ai_viewer() of ws_digest_ai_asker_id() is not null
 * @return string
 */
function ws_digest_problem($digest, $channel, $asker_member)
{
    if (empty($digest['on']) || !is_array($channel)) {
        return '';
    }

    if (!ws_digest_channel_allowed((string) $digest['writer'], $channel)) {
        return 'channel';
    }

    return ((string) $digest['writer'] !== 'claude') && !$asker_member ? 'asker' : '';
}

/**
 * The name of the digest's channel, '' when it is gone or archived.
 *
 * @param array $digest
 * @return string
 */
function ws_digest_channel_name($digest)
{
    $channel = ((int) $digest['channel_id'] > 0) ? ws_channel((int) $digest['channel_id']) : null;

    return ($channel && ((int) ($channel['archived_at'] ?? 0) === 0)) ? (string) $channel['name'] : '';
}

/**
 * The row's facts, read once a request while the setting stays the same:
 * Claude's row and the digest's own both draw from them.
 *
 * @return array digest, writers, channels, channel_name, offered, fold
 */
function ws_digest_settings_values()
{
    static $values = array();

    $digest = ws_digest_config();
    $key = json_encode($digest);

    if (isset($values[$key])) {
        return $values[$key];
    }

    $writers = ws_digest_writers();
    $channels = ws_digest_channels(array_keys($writers));
    $offered = ws_digest_topics_offered(function_exists('ws_ai_tool_names') ? ws_ai_tool_names() : array());

    $channel_name = ws_digest_channel_name($digest);
    $problem = '';
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_digest.php');
    $keeper = ws_keeper_digest_setting($digest, time());

    if ($digest['on'] && ($channel_name !== '') && isset($writers[$digest['writer']])) {
        $app = ($digest['writer'] !== 'claude') ? ws_talk_assistant_app($digest['writer']) : null;
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/digest_ai.php');
        $asker = (($digest['writer'] !== 'claude') && function_exists('ws_digest_ai_asker_id'))
            ? ws_digest_ai_asker_id($digest, $app ? (int) $app['owner_user_id'] : 0) : 0;
        $problem = ws_digest_problem($digest, ws_channel((int) $digest['channel_id']), ($asker > 0) && (bool) ws_ai_viewer($asker));
    }

    return $values[$key] = array(
        'digest'       => $digest,
        'writers'      => $writers,
        'channels'     => $channels,
        'channel_name' => $channel_name,
        'offered'      => $offered,
        'fold'         => ws_digest_fold($digest, isset($writers[$digest['writer']]), $channel_name, $problem, $keeper),
        'keeper'       => $keeper,
    );
}

/**
 * The card of the row "Daily digest", one column: the switch, Written by,
 * Hour, Channel and What it covers. An administrator's; for anybody else
 * the fields are drawn disabled and not posted. Pure but for lang().
 *
 * @param array $v     ws_digest_settings_values()
 * @param bool  $admin
 * @return string HTML
 */
function ws_digest_settings_card_html($v, $admin)
{
    $digest = $v['digest'];
    $disabled = $admin ? '' : ' disabled';

    $select = function ($name, $id, $options, $help_id = '') use ($disabled) {
        return '<select class="pg-input pg-input-sm" name="' . h($name) . '" id="' . h($id) . '"'
            . (($help_id !== '') ? ' aria-describedby="' . h($help_id) . '"' : '') . $disabled . '>' . $options . '</select>';
    };

    // Written by: the writers that are ready; a stored one that is not stays
    // listed, so a Save does not change it unasked.
    $writers = (array) $v['writers'];
    $options = '';

    if (!$writers && !$digest['on']) {
        $options .= '<option value="">' . h(lang('Nobody is ready yet')) . '</option>';
    }

    foreach (array_unique(array_merge(ws_talk_assistants_own(), array_keys($writers), array((string) $digest['writer']))) as $key) {
        if (isset($writers[$key])) {
            $options .= '<option value="' . h($key) . '"' . (($digest['writer'] === $key) ? ' selected' : '') . '>' . h($writers[$key]) . '</option>';
        } elseif ($digest['on'] && ($digest['writer'] === $key)) {
            $options .= '<option value="' . h($key) . '" selected>' . h(ws_digest_writer_name($key)) . ' (' . h(lang('not ready')) . ')</option>';
        }
    }

    $writer_help = $writers ? '' : '<div class="pg-field-help" id="ws_digest_writer-help">' . h(lang('Connect Claude or Pinegrap AI above first.')) . '</div>';

    $hours = '';

    for ($hour = 0; $hour <= 23; $hour++) {
        $hours .= '<option value="' . $hour . '"' . (((int) $digest['hour'] === $hour) ? ' selected' : '') . '>' . pg_form_output_time(sprintf('%02d:00', $hour)) . '</option>';
    }

    // Channel: where any ready writer may be asked; the save checks it
    // against the writer chosen.
    $names = array();

    foreach ((array) $v['channels'] as $list) {
        $names += (array) $list;
    }

    // A stored channel the writers may not be asked in now stays listed, so a
    // Save does not change it unasked; the save checks it when on.
    if (((int) $digest['channel_id'] > 0) && !isset($names[(int) $digest['channel_id']]) && ((string) ($v['channel_name'] ?? '') !== '')) {
        $names[(int) $digest['channel_id']] = (string) $v['channel_name'];
    }

    uasort($names, function ($a, $b) {
        return pg_geo_label_compare($a, $b, true);
    });
    $channels = '<option value="0">' . h(lang('Choose a channel')) . '</option>';

    foreach ($names as $id => $name) {
        $channels .= '<option value="' . (int) $id . '"' . (((int) $digest['channel_id'] === (int) $id) ? ' selected' : '') . '>#' . h($name) . '</option>';
    }

    $topics = '';

    foreach ((array) $v['offered'] as $key) {
        $topic = ws_digest_topics()[$key];
        $help = (string) $topic['help'];
        $topics .= '<span class="d-inline-flex align-items-start gap-2"><input type="checkbox" class="pg-checkbox" name="ws_digest_topic[]" value="' . h($key) . '" id="ws_digest_topic_' . h($key) . '"'
            . (($help !== '') ? ' aria-describedby="ws_digest_topic_' . h($key) . '-help"' : '')
            . (in_array($key, (array) $digest['topics'], true) ? ' checked' : '') . $disabled . '><span><label class="pg-text-2" for="ws_digest_topic_' . h($key) . '">' . h($topic['label']) . '</label>'
            . (($help !== '') ? '<span class="pg-field-help d-block m-0" id="ws_digest_topic_' . h($key) . '-help">' . h($help) . '</span>' : '') . '</span></span>';
    }

    return '
    <div id="pgset-ws-digest" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">' . h(lang('Daily digest')) . '</div>
            <div class="card-body">
                ' . ($admin ? '<input type="hidden" name="ws_digest_card" value="1">' : '') . '
                <div class="d-flex flex-column gap-5">
                    <div class="d-flex align-items-start gap-3">
                        <input class="pg-switch" type="checkbox" name="ws_digest_on" value="1" id="ws_digest_on" aria-describedby="ws_digest_on-help"' . ($digest['on'] ? ' checked' : '') . $disabled . '>
                        <div><label class="pg-text-2" for="ws_digest_on">' . h(lang('Write a daily digest')) . '</label>
                        <div class="pg-field-help m-0" id="ws_digest_on-help">' . h(lang('A few lines on what waits today, written into a channel and shown on the dashboard.')) . '</div></div>
                    </div>'
                    . (!empty($v['keeper']) ? '
                    <div class="pg-field-help m-0" id="ws_digest_keeper">' . h(lang('The Site keeper writes it, as its duty "Daily digest". The writer and the hour below are used on a day it does not.')) . '</div>' : '') . '
                    <div class="row g-4">
                        <div class="md:col-6">
                            <label class="pg-field-label" for="ws_digest_writer">' . h(lang('Written by')) . '</label>
                            ' . $select('ws_digest_writer', 'ws_digest_writer', $options, $writers ? '' : 'ws_digest_writer-help') . $writer_help . '
                        </div>
                        <div class="md:col-6">
                            <label class="pg-field-label" for="ws_digest_hour">' . h(lang('Hour')) . '</label>
                            ' . $select('ws_digest_hour', 'ws_digest_hour', $hours) . '
                        </div>
                        <div class="md:col-6">
                            <label class="pg-field-label" for="ws_digest_channel">' . h(lang('Channel')) . '</label>
                            ' . $select('ws_digest_channel', 'ws_digest_channel', $channels, 'ws_digest_channel-help') . '
                            <div class="pg-field-help" id="ws_digest_channel-help">' . h(lang('Everybody who reads the channel sees the digest.')) . '</div>
                        </div>
                    </div>'
                    . (($topics !== '') ? '
                    <fieldset id="ws_digest_topic">
                        <legend class="pg-field-label">' . h(lang('What it covers')) . '</legend>
                        <div class="d-flex flex-wrap gap-4">' . $topics . '</div>
                    </fieldset>' : '') . '
                </div>
                ' . ($admin ? '' : '<div class="pg-field-help">' . h(lang('Only an administrator can change this.')) . '</div>') . '
            </div>
        </div>
    </div>';
}

/**
 * The digest's line on Claude's row, where its hour and channel were: what
 * the digest does now, and a link to its row.
 *
 * @param array $fold ws_digest_fold()
 * @return string HTML
 */
function ws_digest_claude_line_html($fold)
{
    return '<div class="pg-field-help m-0">' . h((string) $fold['line']) . ' · <a href="#settings/workspace_assistants/pgset-ws-digest">' . h(lang('Set in Daily digest')) . '</a></div>';
}
