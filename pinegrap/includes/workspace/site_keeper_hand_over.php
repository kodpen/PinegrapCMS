<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the Site keeper cannot solve becomes a task for a person:
 * the tool hand_over of its runs. One open task a matter: a later run adds
 * its note to that task. Which task a matter has is kept with the job that
 * made it (`handed` of its config), so a second one comes only once the
 * first is closed or gone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_written.php');

/** The calls of hand_over one run may make. */
define('WS_KEEPER_HANDED_PER_RUN', 3);

/** The characters of what it saw and of what it tried. */
define('WS_KEEPER_HANDED_TEXT_MAX', 1000);

/**
 * The tool. Pure.
 *
 * @return array
 */
function ws_keeper_hand_over_tool()
{
    return array('type' => 'function', 'function' => array(
        'name'        => 'hand_over',
        'description' => 'Give a matter you cannot solve to a person as a task, then go on with the rest. The site picks the person. The same matter handed over again adds a note to its open task, so do it only when there is something new. '
            . 'Name customers by the record\'s number, never by name or contact.',
        'parameters'  => array('type' => 'object', 'properties' => (object) array(
            'about'   => array('type' => 'string', 'description' => 'The matter in a few words, the same words each time.'),
            'saw'     => array('type' => 'string', 'description' => 'What you saw, up to ' . WS_KEEPER_HANDED_TEXT_MAX . ' characters.'),
            'tried'   => array('type' => 'string', 'description' => 'What you tried and why it did not do, or why it is a person\'s decision.'),
            'records' => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'The records it is about as kind:id (order:1042), ones you opened in this run; the first is the matter\'s own.'),
        ), 'required' => array('about', 'saw')),
    ));
}

/**
 * Whom a duty names: the team's members whose tag or full name stands in its
 * own words. A name two members share names neither. Pure.
 *
 * @param string  $text   the duty's text
 * @param array[] $people ws_team_members(): id, name
 * @return int[]
 */
function ws_keeper_hand_to($text, $people)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_memory_write.php');
    $words = ' ' . ws_memory_record_fold($text) . ' ';
    $names = array();
    $out = array();

    foreach ((array) $people as $person) {
        $names[ws_memory_record_fold(trim((string) $person['name']))][] = (int) $person['id'];
    }

    foreach ((array) $people as $person) {
        $name = ws_memory_record_fold(trim((string) $person['name']));
        // One word alone may be any word of a sentence.
        $said = (strpos($name, ' ') !== false) && (count($names[$name]) === 1) && preg_match('/(?<![\p{L}\p{N}])' . preg_quote($name, '/') . '(?![\p{L}\p{N}])/u', $words);

        if ($said || (strpos((string) $text, '<@user:' . (int) $person['id'] . '>') !== false)) {
            $out[] = (int) $person['id'];
        }
    }

    return array_values(array_unique($out));
}

/**
 * What marks a matter: its duty with its record, or with its words. Pure.
 *
 * @param string $duty its key
 * @param string $about
 * @param string $record kind:id, '' for none
 * @return string
 */
function ws_keeper_matter($duty, $about, $record)
{
    return substr(md5($duty . '|' . (($record !== '') ? $record : mb_strtolower($about))), 0, 16);
}

/**
 * The open task of a matter, null for none: one a person closed or binned
 * (ws_task()) is no open one.
 *
 * @param array  $job    ws_assist_jobs
 * @param string $matter ws_keeper_matter()
 * @return array|null ws_tasks
 */
function ws_keeper_matter_task($job, $matter)
{
    foreach ((array) db_values("SELECT config FROM ws_assist_jobs WHERE actor_id = '" . PG_SITE_KEEPER_ID . "' AND node_id = '" . e((string) $job['node_id']) . "'
        AND config LIKE '%\"" . e($matter) . "\":%' ORDER BY id DESC LIMIT 20") as $config) {
        $task_id = (int) (json_decode((string) $config, true)['handed'][$matter] ?? 0);
        $task = ($task_id > 0) ? ws_task($task_id) : null;

        if (is_array($task) && !in_array((string) $task['status'], array('done', 'cancelled'), true)) {
            return $task;
        }
    }

    return null;
}

/**
 * The assistant's words as a task holds them: no tag in them calls anybody.
 * Pure.
 *
 * @param mixed $text
 * @param int   $max
 * @param bool  $read ws_keeper_reading(); what was not read keeps its tags
 * @return string
 */
function ws_keeper_handed_words($text, $max, &$read = null)
{
    $text = is_scalar($text) ? (string) $text : '';
    $done = true;
    $plain = ws_keeper_reading('replace', '/<[@#!][^<>]*>|[<>]/u', $text, $done, ' ');
    $read = (($read === null) || $read) && $done;

    return ws_keeper_one_line($done ? $plain : $text, $max, $read);
}

/**
 * What a task or its note says. Pure but for lang().
 *
 * @param string   $saw
 * @param string   $tried
 * @param string[] $records kind:id
 * @param bool     $outside the run knew words from outside the team
 * @return string
 */
function ws_keeper_handed_text($saw, $tried, $records, $outside)
{
    $lines = array(lang('What it saw') . ': ' . $saw);

    if ($tried !== '') {
        $lines[] = lang('What it tried') . ': ' . $tried;
    }

    if ($records) {
        $lines[] = lang('Records') . ': <#' . implode('> <#', $records) . '>';
    }

    if ($outside) {
        $lines[] = lang('The Site keeper had read words from outside the team before it wrote this. Look at the records themselves.');
    }

    return implode("\n", $lines);
}

/**
 * A task's title, which more people read than its text: after words from
 * outside it is the site's own words alone. Pure but for lang().
 *
 * @param string $duty its name
 * @param string $about
 * @param bool   $outside
 * @return string
 */
function ws_keeper_handed_title($duty, $about, $outside)
{
    return (($duty !== '') ? $duty . ': ' : '') . ($outside ? lang('A matter for a person') : $about);
}

/**
 * The tool hand_over of a run (from ws_assist_tool_run()).
 *
 * @param array $job  ws_assist_jobs
 * @param array $args about, saw, tried, records
 * @param int   $now
 * @return array what the assistant is told
 */
function ws_keeper_hand_over_run($job, $args, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
    $duty = ws_keeper_job_is($job) ? ws_keeper_job_duty($job) : null;
    $viewer = $duty ? ws_site_keeper_viewer() : null;

    if (!$viewer) {
        return array('error' => 'This job hands nothing over. Go on without it.');
    }

    // Nothing is done by itself: the report says what would have been.
    if (!ws_keeper_acts_alone(ws_site_keeper()) || (ws_keeper_permission(ws_site_keeper())['trial_until'] > (int) $now)) {
        return array('error' => 'The keeper makes no task yet. Say the matter in your answer and go on.');
    }

    if (count(array_keys(array_column(ws_assist_log_lines((string) $job['log']), 'kind'), 'handed', true)) >= WS_KEEPER_HANDED_PER_RUN) {
        return array('error' => 'This run has handed over ' . WS_KEEPER_HANDED_PER_RUN . ' times already. Say the rest in your answer.');
    }

    $about = ws_keeper_handed_words($args['about'] ?? '', 80, $read);
    $saw = ws_keeper_handed_words($args['saw'] ?? '', WS_KEEPER_HANDED_TEXT_MAX, $read);
    $tried = ws_keeper_handed_words($args['tried'] ?? '', WS_KEEPER_HANDED_TEXT_MAX, $read);

    if (($about === '') || ($saw === '')) {
        return array('error' => 'Say what it is about and what you saw.');
    }

    $opened = (array) ws_keeper_run_kept((int) $job['id'])['opened'];
    $records = array_values(array_unique(array_map('strval', array_filter((array) ($args['records'] ?? array()), 'is_scalar'))));

    if (array_diff($records, $opened)) {
        return array('error' => 'Refused: name only records opened in this run, as kind:id.');
    }

    $refused = ws_keeper_line_refusal(array('about' => $about, 'text' => $saw . ' ' . $tried), '', ws_keeper_opened_names($opened), $read);

    if ($refused !== '') {
        return array('error' => 'Refused: ' . $refused);
    }

    $matter = ws_keeper_matter($duty['key'], $about, $records[0] ?? '');
    $outside = ws_outside_words_read($job);
    $text = ws_keeper_handed_text($saw, $tried, array_slice($records, 0, 20), $outside);
    $task = ws_keeper_matter_task($job, $matter);

    if ($task) {
        $done = ws_task_note_add($viewer, $task, $text, 0, false);
        $task_id = (int) $task['id'];
    } else {
        $done = ws_task_create($viewer, array(
            'title'       => ws_keeper_handed_title($duty['name'], $about, $outside),
            'description' => ($outside ? $about . "\n" : '') . $text,
            'assignees'   => ws_keeper_hand_to((string) $duty['text'], ws_team_members()) ?: ws_site_keeper_administrators(),
        ));
        $task_id = (int) $done['task_id'];
    }

    if (!$done['ok']) {
        return array('error' => 'The task could not be made. Say the matter in your answer.');
    }

    ws_assist_config_change((int) $job['id'], function ($config) use ($matter, $task_id) {
        $config['handed'] = array($matter => $task_id) + (array) ($config['handed'] ?? array());

        return $config;
    });
    ws_assist_log((int) $job['id'], 'handed', array('task' => $task_id, 'again' => (bool) $task));

    return array('ok' => true, 'note' => $task ? 'A note was added to the open task of this matter.' : 'A task was made. Leave this matter to its person and go on.');
}
