<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the daily digest written by Pinegrap AI. Once a day after the
 * digest's hour, ws_ai_tick() queues one ws_ai_requests row in the digest's
 * channel, carrying the daily summary mark and asked in the name of the
 * administrator who switched the digest on, so every tool answers only what
 * that person may read. The run is a reading one: at most eight lines from
 * the chosen topics, text only, mentioning nobody and proposing nothing.
 * The setting is the ws_daily_digest row of config_text (digest.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most lines a digest posts. */
define('WS_DIGEST_AI_LINES', 8);

/**
 * Is today's digest due for Pinegrap AI? On, written by Pinegrap AI, a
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
        && (($digest['writer'] ?? '') === 'ai')
        && ((int) ($digest['channel_id'] ?? 0) > 0)
        && !empty($digest['topics'])
        && ($hour >= 0) && ($hour <= 23)
        && ((int) $now_hour >= $hour)
        && !$asked;
}

/**
 * Is a ws_ai_requests row Pinegrap AI's daily digest? Claude's summary
 * request without the agent column. Pure.
 *
 * @param array $row
 * @return bool
 */
function ws_digest_ai_is_request($row)
{
    return is_array($row)
        && (($row['agent'] ?? '') === 'ai')
        && ws_claude_is_summary_request($row);
}

/**
 * In whose name the digest is asked: the administrator who switched it on,
 * or for a digest switched on before that was kept, the owner of Pinegrap
 * AI's application. Pure.
 *
 * @param array $digest   ws_digest_config()
 * @param int   $owner_id the owner of Pinegrap AI's application
 * @return int 0 for nobody
 */
function ws_digest_ai_asker_id($digest, $owner_id)
{
    $by = (int) ($digest['by'] ?? 0);

    return ($by > 0) ? $by : max(0, (int) $owner_id);
}

/**
 * The tools a digest may call: reading ones, and answer and fail. A topic's
 * tool is among them only when the topic was chosen; records are read for
 * every topic, as the lines carry their tags. Pure.
 *
 * @param string[] $topics ws_digest_config()['topics']
 * @return string[]
 */
function ws_digest_ai_tool_names($topics)
{
    $names = array('answer', 'fail', 'search_records', 'read_record', 'read_task');
    $topics = (array) $topics;

    foreach (ws_digest_topics() as $key => $topic) {
        if (in_array($key, $topics, true) && !in_array($topic['tool'], $names, true)) {
            $names[] = $topic['tool'];
        }
    }

    // A flow's runs are read by its id, found with read_flow.
    if (in_array('flows', $topics, true)) {
        $names[] = 'read_flow';
    }

    return $names;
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
                    'text' => array('type' => 'string', 'description' => 'At most ' . WS_DIGEST_AI_LINES . ' lines, one fact each, with its record\'s tag such as <#order:1045>. No mentions of people, no proposals.'),
                ),
                'required'   => array('text'),
            );
        }

        $out[] = $tool;
    }

    return $out;
}

/**
 * What Pinegrap AI is asked, built from the chosen topics. Pure.
 *
 * @param string[] $topics   ws_digest_config()['topics']
 * @param string   $language ws_ai_language_name()
 * @return string
 */
function ws_digest_ai_instruction($topics, $language)
{
    $about = array(
        'mail'      => 'E-mail: with list_mail, how many conversations came in today in each mailbox, one line per mailbox with its name and the count. Never a customer\'s address or name, never a subject or the words of a mail.',
        'orders'    => 'Orders: with search_records and read_record, today\'s new orders and the orders waiting for payment, shipping or a refund, each with its tag such as <#order:ID>.',
        'approvals' => 'Waiting for approval: with list_waiting, the approvals and agent questions still waiting, each with its record\'s tag.',
        'flows'     => 'Flows that failed: with read_flow and read_flow_runs, the flows whose runs failed since yesterday, each with its tag and the box that failed.',
        'figures'   => 'Figures: with read_report, yesterday\'s and this month\'s main figures (visitors, sales), as numbers.',
    );

    $lines = array(
        'Write today\'s daily digest of this site for everybody who reads this channel.',
        'Cover only these topics, in this order:',
    );

    foreach (array_keys(ws_digest_topics()) as $key) {
        if (in_array($key, (array) $topics, true)) {
            $lines[] = '- ' . $about[$key];
        }
    }

    $lines[] = 'Rules:';
    $lines[] = '- At most ' . WS_DIGEST_AI_LINES . ' lines in all, the ones most worth knowing first. Each line is one fact, short, with its record\'s tag where it has one. Use only ids you have read.';
    $lines[] = '- A topic with nothing to tell gets no line. With nothing at all to tell, write one line saying so.';
    $lines[] = '- Text only: no greeting, no heading, no table. Mention nobody: no <@user:ID>, no @everyone.';
    $lines[] = '- Propose nothing and ask for nothing: no tasks, no changes, no advice.';
    $lines[] = '- Write in ' . $language . '.';

    return implode("\n", $lines);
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
    if (!ws_ai_schema_ready() || !ws_ai_config()['enabled']) {
        return false;
    }

    $digest = ws_digest_config();

    // Checked before anything else is asked: off, or written by Claude, on
    // every screen that opens.
    if (!ws_digest_ai_due($digest, 23, false) || !ws_ai_ready()) {
        return false;
    }

    $midnight = strtotime(date('Y-m-d', (int) $now));
    $asked = (int) db_value("SELECT COUNT(*) FROM ws_ai_requests
        WHERE message_id = 0 AND note_text = '" . e(WS_CLAUDE_SUMMARY_MARK) . "' AND created_at >= '" . (int) $midnight . "'" . ws_ai_agent_where('ai')) > 0;

    if (!ws_digest_ai_due($digest, (int) date('G', (int) $now), $asked)) {
        return false;
    }

    $app = ws_ai_app();
    $asker_id = ws_digest_ai_asker_id($digest, $app ? (int) $app['owner_user_id'] : 0);

    if (($asker_id <= 0) || !ws_channel($digest['channel_id'])) {
        return false;
    }

    list($pv_column, $pv_value) = pg_ai_prompt_version_insert();

    db("INSERT INTO ws_ai_requests (channel_id, message_id, note_text, requested_by, status, agent, created_at" . $pv_column . ")
        VALUES ('" . (int) $digest['channel_id'] . "', '0', '" . e(WS_CLAUDE_SUMMARY_MARK) . "', '" . $asker_id . "', 'queued', 'ai', '" . (int) $now . "'" . $pv_value . ")");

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
    if (empty($digest['on']) || (($digest['writer'] ?? '') !== 'ai')) {
        return lang('The daily digest was switched off or given to another writer after it was asked for.');
    }

    if ((int) ($digest['channel_id'] ?? 0) !== (int) ($row['channel_id'] ?? 0)) {
        return lang('The daily digest was moved to another channel after it was asked for.');
    }

    if (!$can_post || ((int) ($channel['archived_at'] ?? 0) > 0)) {
        return lang('The digest cannot be posted in its channel: Pinegrap AI may not write there any more.');
    }

    return '';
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

    // Only the topics whose tool the person may use: a topic Pinegrap AI
    // cannot read for them is left out, not guessed at.
    $offered = array();

    foreach (ws_ai_tools($row) as $tool) {
        $offered[] = (string) ($tool['function']['name'] ?? '');
    }

    $topics = array_values(array_intersect((array) ws_digest_config()['topics'], ws_digest_topics_offered($offered)));

    if (!$topics) {
        return array('ok' => false, 'error' => lang('None of the digest\'s topics can be read for the person who switched it on.'), 'state' => null);
    }

    $readable = ws_ai_readable_types($asker);
    $instruction = ws_digest_ai_instruction($topics, ws_ai_language_name());

    $state = array(
        'messages'  => array(
            array('role' => 'system', 'content' => ws_digest_ai_system_prompt($asker, $readable)),
            array('role' => 'user', 'content' => $instruction),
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

    $channel = ws_channel($row['channel_id']);
    $app = ws_ai_app();
    $writer = ($channel && $app && ws_ai_loop_channel_allowed($channel))
        ? ws_assistant_writer(ws_ai_owner(), ws_ai_viewer((int) $row['requested_by']), $channel)
        : null;

    if (!$writer) {
        ws_ai_finish_fail($row, lang('The digest cannot be posted in its channel: Pinegrap AI may not write there any more.'));

        return array('ok' => true, 'error' => '');
    }

    $sent = ws_message_send($writer, $channel, $text, array('app_id' => (int) $app['id']));

    if (!$sent['ok']) {
        return array('ok' => false, 'error' => 'text: ' . $sent['error']);
    }

    db("UPDATE ws_ai_requests SET status = 'answered', reply_message_id = '" . (int) $sent['message_id'] . "',
            answered_at = '" . time() . "', error = '', ai_state = NULL
        WHERE id = '" . (int) $row['id'] . "'");

    ws_ai_log(lang(array('string' => 'Pinegrap AI wrote the daily digest in #{var:1}', 'vars' => $channel['name'])));

    return array('ok' => true, 'error' => '');
}
