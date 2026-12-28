<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the daily digest written by Pinegrap AI, or by a model
 * assistant a person can talk with (ws_talk_assistants()), which runs the
 * same way with its own application and provider. Once a day after the
 * digest's hour, ws_ai_tick() queues one ws_ai_requests row in the digest's
 * channel, carrying the daily summary mark and asked in the name of the
 * administrator who switched the digest on, so every tool answers only what
 * that person may read. The site gathers the sheet first (digest_sheet.php);
 * a sheet with nothing on it asks nothing. The run reads the sheet and
 * writes at most five lines of what needs somebody and why, text only,
 * mentioning nobody and proposing nothing. The setting is the
 * ws_daily_digest row of config_text (digest.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/digest_sheet.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/digest_claude.php');

/** The most lines a digest posts. */
define('WS_DIGEST_AI_LINES', 5);

/**
 * In whose name the digest is asked: the administrator who switched it on,
 * or for a digest switched on before that was kept, the owner of its
 * writer's application. Pure.
 *
 * @param array $digest   ws_digest_config()
 * @param int   $owner_id the owner of the writer's application
 * @return int 0 for nobody
 */
function ws_digest_ai_asker_id($digest, $owner_id)
{
    $by = (int) ($digest['by'] ?? 0);

    return ($by > 0) ? $by : max(0, (int) $owner_id);
}

/**
 * The tools a digest may call: answer and fail, and the reading ones that
 * open a row's record for the reason. The sheet holds what was counted, so
 * list_mail and read_report are not among them. Pure.
 *
 * @param string[] $topics ws_digest_config()['topics'], kept for the callers
 * @return string[]
 */
function ws_digest_ai_tool_names($topics = array())
{
    return array('answer', 'fail', 'search_records', 'read_record', 'read_task', 'read_flow', 'read_flow_runs', 'read_memory');
}

/**
 * The tools ws_ai_tools() offers, narrowed to the digest's, with the answer
 * tool asking for the digest's lines. Pure.
 *
 * @param array[]  $tools  ws_ai_tools()
 * @param string[] $topics ws_digest_config()['topics']
 * @return array[]
 */
function ws_digest_ai_tools($tools, $topics)
{
    $names = ws_digest_ai_tool_names($topics);
    $out = array();

    foreach ((array) $tools as $tool) {
        $name = (string) ($tool['function']['name'] ?? '');

        if (!in_array($name, $names, true)) {
            continue;
        }

        if ($name === 'answer') {
            $tool['function']['description'] = 'Write the daily digest. Call it once, at the end.';
            $tool['function']['parameters'] = array(
                'type'       => 'object',
                'properties' => (object) array(
                    'text' => array('type' => 'string', 'description' => 'At most ' . WS_DIGEST_AI_LINES . ' lines, each saying what needs somebody and why, ending with what to do, with its record\'s tag such as <#order:1045>. No mentions of people, no proposals.'),
                ),
                'required'   => array('text'),
            );
        }

        $out[] = $tool;
    }

    return $out;
}

/**
 * What a digest's writer is asked for and what the sheet is, the lines
 * before the sheet; Pinegrap AI and Claude are told the same. Pure.
 *
 * @return string[]
 */
function ws_digest_ai_ask_lines()
{
    return array(
        'Write today\'s daily digest of this site for everybody who reads this channel: what needs somebody and why.',
        'The site gathered the sheet below. Each row is one of four kinds: waiting (something waits, and for how long), changed (something differs from a usual day), ahead (something comes), broke (something failed). Its facts are counted already; do not count again.',
    );
}

/**
 * The rules of a digest's lines; Pinegrap AI and Claude are told the same.
 * Pure.
 *
 * @param string $language ws_ai_language_name()
 * @return string[]
 */
function ws_digest_ai_rule_lines($language)
{
    return array(
        'Rules:',
        '- At most ' . WS_DIGEST_AI_LINES . ' lines, the ones that matter most. Rows that are one event become one line.',
        '- A line tells what waits and how long, what changed and the likely reason, what comes, or what broke and why, and ends with what to do, in words.',
        '- Never a line that only counts, never a zero, never "nothing new". A number only inside a sentence that says what it means against the usual.',
        '- Keep a row\'s record tag such as <#order:1045> in its line. Use only tags the sheet or your tools gave you. You may open a row\'s record with your tools to find the reason.',
        '- Text only: no greeting, no heading, no table. Mention nobody: no <@user:ID>, no @everyone.',
        '- Propose nothing: no tasks, no changes, no proposal cards. Never a customer\'s name or address, a mail\'s subject or its words.',
        '- Write in ' . $language . '.',
    );
}

/**
 * What Pinegrap AI is asked: the sheet as a data block and the rules of a
 * line. Pure.
 *
 * @param array[] $rows     ws_digest_sheet()
 * @param string  $language ws_ai_language_name()
 * @return string
 */
function ws_digest_ai_instruction($rows, $language)
{
    return implode("\n", array_merge(
        ws_digest_ai_ask_lines(),
        array('', pg_ai_data_block('digest sheet', ws_digest_sheet_text($rows)), ''),
        ws_digest_ai_rule_lines($language)
    ));
}

/**
 * The digest's words as posted: mentions taken out (a person's, a
 * department's, an application's, @everyone), empty lines dropped, at most
 * WS_DIGEST_AI_LINES lines. ws_message_send() turns a typed @name into a
 * person's or an agent's tag after this, so the @ of a typed word becomes
 * the full-width ＠ (as ws_approval_note_unmentioned() does): the word still
 * reads and nobody is mentioned; an e-mail address keeps its @. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_digest_ai_text($text)
{
    $text = preg_replace('/<@[a-z_]+:[^>]*>/i', '', (string) $text);
    $text = preg_replace('/(^|[^\w@.-])@(herkes|everyone)(?![\w-])/iu', '$1', (string) $text);
    // The boundary of ws_mentions_typed(): not after a letter, a digit, @, ., < or -.
    $text = preg_replace('/(?<![\p{L}\p{N}@.<-])@(?=[\p{L}\p{N}_])/u', '＠', (string) $text);
    $out = array();

    foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
        $line = trim(preg_replace('/[ \t]{2,}/', ' ', $line));

        if ($line !== '') {
            $out[] = $line;
        }

        if (count($out) >= WS_DIGEST_AI_LINES) {
            break;
        }
    }

    return implode("\n", $out);
}

/**
 * Runs the queueing of a digest one request at a time: two screens opened
 * at the hour would both find none asked for, and the channel would get the
 * day's digest twice. A screen that finds the lock taken leaves it to the
 * other. GET_LOCK names belong to the whole database server, so the
 * database is part of the name.
 *
 * @param callable      $queue   looks again whether one is due, and queues it
 * @param callable|null $lock    takes the lock (tests)
 * @param callable|null $release gives it back (tests)
 * @return bool what $queue answers, false when the lock is taken
 */
function ws_digest_queue_once($queue, $lock = null, $release = null)
{
    $name = "CONCAT('pg_ws_digest_', MD5(DATABASE()))";
    $lock = $lock ?: function () use ($name) {
        return (int) db_value("SELECT GET_LOCK(" . $name . ", 0)") === 1;
    };
    $release = $release ?: function () use ($name) {
        db_value("SELECT RELEASE_LOCK(" . $name . ")");
    };

    if (!$lock()) {
        return false;
    }

    try {
        return (bool) $queue();
    } finally {
        $release();
    }
}

/**
 * Queues today's digest when it is due: one request in the digest's
 * channel, asked in the name of the administrator who switched it on,
 * answered by the next run like any other, so the hold and the licence's
 * daily token limit apply.
 *
 * @param int $now
 * @return bool a request was queued
 */
function ws_digest_ai_queue($now)
{
    if (!ws_ai_schema_ready()) {
        return false;
    }

    // Checked before anything else is asked: off, or written by Claude, on
    // every screen that opens.
    if (!ws_digest_ai_due(ws_digest_config(), 23, false) || !ws_digest_writer_ready(ws_digest_config()['writer']) || !ws_digest_ai_wanted(ws_digest_config(), $now)) {
        return false;
    }

    return ws_digest_queue_once(function () use ($now) {
        return ws_digest_ai_queue_write($now);
    });
}

/**
 * Is a digest still to be asked for today: its hour come, none asked for,
 * and the day not marked quiet?
 *
 * @param array $digest ws_digest_config()
 * @param int   $now
 * @return bool
 */
function ws_digest_ai_wanted($digest, $now)
{
    $midnight = strtotime(date('Y-m-d', (int) $now));
    $asked = (int) db_value("SELECT COUNT(*) FROM ws_ai_requests
        WHERE message_id = 0 AND note_text = '" . e(WS_CLAUDE_SUMMARY_MARK) . "' AND created_at >= '" . (int) $midnight . "'" . ws_ai_agent_where((string) ($digest['writer'] ?? 'ai'))) > 0;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_digest.php');

    // A quiet day: the sheet was gathered and had nothing. Nor while the
    // Site keeper's duty writes today's.
    return ws_digest_ai_due($digest, (int) date('G', (int) $now), $asked) && !ws_digest_sheet_quiet($digest, $now) && !ws_keeper_digest_holds($now);
}

/**
 * Gathers the sheet and queues the request, under the lock of
 * ws_digest_queue_once(): asked again first, as another screen may have
 * done it since.
 *
 * @param int $now
 * @return bool a request was queued
 */
function ws_digest_ai_queue_write($now)
{
    $digest = ws_digest_config(true);

    if (!ws_digest_ai_wanted($digest, $now)) {
        return false;
    }

    // A model assistant's sheet is gathered with what its own application
    // may read.
    $model = ws_talk_model_id($digest['writer']);

    return ($model > 0)
        ? ws_model_run_as(ws_model_agent_row($model), function () use ($digest, $now) {
            return ws_digest_ai_queue_for($digest, $now);
        })
        : ws_digest_ai_queue_for($digest, $now);
}

/**
 * The request of ws_digest_ai_queue_write(), made for the digest's writer.
 *
 * @param array $digest ws_digest_config()
 * @param int   $now
 * @return bool
 */
function ws_digest_ai_queue_for($digest, $now)
{
    $writer = (string) $digest['writer'];
    $app = ws_ai_app();
    $asker_id = ws_digest_ai_asker_id($digest, $app ? (int) $app['owner_user_id'] : 0);

    if (($asker_id <= 0) || !ws_channel($digest['channel_id'])) {
        return false;
    }

    // The sheet, gathered without the assistant: nothing on it asks
    // nothing and spends no token, and the day is marked so it is gathered
    // once (ws_digest_sheet_asks()).
    $shape = array('channel_id' => (int) $digest['channel_id'], 'message_id' => 0, 'agent' => $writer, 'mcp_server_id' => 0, 'assist_job_id' => 0, 'requested_by' => $asker_id);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');
    $asker = ws_ai_asker($shape);
    $topics = ws_digest_sheet_topics($shape, $asker, $digest['topics']);

    if (!ws_digest_sheet_asks($topics, $topics ? ws_digest_sheet($asker, $topics, (int) $now) : array())) {
        ws_digest_sheet_mark_quiet((int) $now);

        return false;
    }

    list($pv_column, $pv_value) = pg_ai_prompt_version_insert();

    db("INSERT INTO ws_ai_requests (channel_id, message_id, note_text, requested_by, status, agent, created_at" . $pv_column . ")
        VALUES ('" . (int) $digest['channel_id'] . "', '0', '" . e(WS_CLAUDE_SUMMARY_MARK) . "', '" . $asker_id . "', 'queued', '" . e($writer) . "', '" . (int) $now . "'" . $pv_value . ")");

    return true;
}

/**
 * The system prompt of a digest run: who it is and the rules of a reading
 * run.
 *
 * @param array $asker    ws_ai_viewer()
 * @param array $readable ws_ai_readable_types()
 * @return string
 */
function ws_digest_ai_system_prompt($asker, $readable)
{
    $system = array_merge(ws_ai_briefing_head($asker, 'ai'), array(
        '',
        'How to work:',
        '- You write the site\'s daily digest. You read with your tools only what ' . ws_person_name($asker['id']) . ' may read; you change nothing and propose nothing.',
        '- Records of these kinds can be looked up with search_records and read with read_record: ' . (empty($readable) ? 'none' : implode(', ', array_keys($readable))) . '.',
        '- Records are named with tags such as <#order:ID>. A tag is shown with its name, so do not write the name again next to it.',
        '- Finish with one call of answer, or of fail when nothing can be read.',
        '',
        'Rules:',
    ), pg_ai_prompt_rules('assistant'));

    return implode("\n", $system);
}

/**
 * Why a queued digest is not run, '' when it is: the request waits while
 * the licence's daily tokens are held, and the setting may have changed
 * since (switched off, given to Claude, moved to another channel), or
 * nobody may write in the channel any more (archived, closed to the owner
 * and to the asker), which ws_digest_ai_deliver() would find only after the
 * run had spent its tokens. Pure but for lang().
 *
 * @param array $row      ws_ai_requests row
 * @param array $digest   ws_digest_config()
 * @param array $channel  ws_channel() of the request's channel
 * @param bool  $can_post ws_assistant_writer() found somebody to post as
 * @return string
 */
function ws_digest_ai_start_refusal($row, $digest, $channel, $can_post)
{
    $agent = (string) ($row['agent'] ?? 'ai');

    if (empty($digest['on']) || ((string) ($digest['writer'] ?? '') !== $agent)) {
        return lang('The daily digest was switched off or given to another writer after it was asked for.');
    }

    if ((int) ($digest['channel_id'] ?? 0) !== (int) ($row['channel_id'] ?? 0)) {
        return lang('The daily digest was moved to another channel after it was asked for.');
    }

    if (!$can_post || ((int) ($channel['archived_at'] ?? 0) > 0)) {
        return ws_digest_ai_unposted($agent);
    }

    return '';
}

/**
 * The sentence of a digest whose writer may not write in its channel any
 * more.
 *
 * @param string $agent ws_ai_requests.agent
 * @return string
 */
function ws_digest_ai_unposted($agent)
{
    return (ws_talk_model_id($agent) > 0)
        ? lang(array('string' => 'The digest cannot be posted in its channel: {var:1} may not write there any more.', 'vars' => ws_talk_assistant_name($agent)))
        : lang('The digest cannot be posted in its channel: Pinegrap AI may not write there any more.');
}

/**
 * The conversation a digest run starts with: who it is and the rules of a
 * reading run, then the instruction built from the topics. No channel's
 * words go with it.
 *
 * @param array $row   ws_ai_requests row
 * @param array $asker ws_ai_viewer()
 * @return array ok, error, state
 */
function ws_digest_ai_start($row, $asker)
{
    $channel = ws_channel($row['channel_id']);

    if (!$channel) {
        return array('ok' => false, 'error' => lang('The channel could not be found.'), 'state' => null);
    }

    if (!ws_ai_loop_channel_allowed($channel)) {
        return array('ok' => false, 'error' => ws_ai_loop_sentence('channel'), 'state' => null);
    }

    $refusal = ws_digest_ai_start_refusal($row, ws_digest_config(), $channel, (bool) ws_assistant_writer(ws_ai_owner(), $asker, $channel));

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'state' => null);
    }

    // Only the topics the person may read: a topic the sheet cannot read
    // for them is left out, not guessed at.
    $topics = ws_digest_sheet_topics($row, $asker, ws_digest_config()['topics']);

    if (!$topics) {
        return array('ok' => false, 'error' => lang('None of the digest\'s topics can be read for the person who switched it on.'), 'state' => null);
    }

    // Gathered again as the run starts, the request may have waited on the
    // licence's hold: what was settled since is not told. Nothing left asks
    // nothing, and the day reads quiet.
    $sheet = ws_digest_sheet($asker, $topics, time());

    if (!$sheet) {
        ws_digest_sheet_mark_quiet(time());

        return array('ok' => false, 'error' => lang('Nothing needs you today.'), 'state' => null);
    }

    $readable = ws_ai_readable_types($asker);
    $instruction = ws_digest_ai_instruction($sheet, ws_ai_language_name());
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_memory.php');
    ws_channel_share_open(null, true);

    $state = array(
        'messages'  => array(
            array('role' => 'system', 'content' => ws_digest_ai_system_prompt($asker, $readable)),
            array('role' => 'user', 'content' => implode("\n", array_merge(ws_assistant_memory_told($row, $asker), array($instruction)))),
        ),
        'proposals' => array('tasks' => array(), 'changes' => array()),
        'seen'      => array(),
        'request'   => $instruction,
        'digest'    => 1,
    );

    return array('ok' => true, 'error' => '', 'state' => $state);
}

/**
 * Posts the digest in its channel: as the application's owner, or the
 * person it was asked for where the owner may not write, with no mention
 * and nothing proposed under it.
 *
 * @param array  $row  ws_ai_requests row
 * @param string $text the answer's words
 * @return array ok, error
 */
function ws_digest_ai_deliver($row, $text)
{
    $text = ws_digest_ai_text($text);

    if ($text === '') {
        return array('ok' => false, 'error' => 'text is empty: write the digest in text.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_digest.php');
    $text = ws_keeper_digest_missed_said($text, time());

    $channel = ws_channel($row['channel_id']);
    $app = ws_ai_app();
    $writer = ($channel && $app && ws_ai_loop_channel_allowed($channel))
        ? ws_assistant_writer(ws_ai_owner(), ws_ai_viewer((int) $row['requested_by']), $channel)
        : null;

    if (!$writer) {
        ws_ai_finish_fail($row, ws_digest_ai_unposted((string) ($row['agent'] ?? 'ai')));

        return array('ok' => true, 'error' => '');
    }

    $sent = ws_message_send($writer, $channel, $text, array('app_id' => (int) $app['id']));

    if (!$sent['ok']) {
        return array('ok' => false, 'error' => 'text: ' . $sent['error']);
    }

    db("UPDATE ws_ai_requests SET status = 'answered', reply_message_id = '" . (int) $sent['message_id'] . "',
            answered_at = '" . time() . "', error = '', ai_state = NULL
        WHERE id = '" . (int) $row['id'] . "'");

    ws_ai_log((ws_talk_model_id((string) ($row['agent'] ?? 'ai')) > 0)
        ? lang(array('string' => '{var:1} wrote the daily digest in #{var:2}', 'vars' => array(ws_talk_assistant_name($row['agent']), $channel['name'])))
        : lang(array('string' => 'Pinegrap AI wrote the daily digest in #{var:1}', 'vars' => $channel['name'])));

    return array('ok' => true, 'error' => '');
}
