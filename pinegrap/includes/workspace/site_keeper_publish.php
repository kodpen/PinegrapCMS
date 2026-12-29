<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a duty of the Site keeper puts on the site by itself: how
 * many a day, that none goes in the site's quiet hours, and what follows when one
 * is taken back. The day's number is the duty's own figure in the permission
 * (publish_day), a person's to change.
 *
 * Asked as the run calls, so that nothing is left behind and the next run
 * finds its draft again, and once more right before the write
 * (ws_keeper_held_more()).
 *
 * A caller loads this file itself, after bootstrap.php.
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
 * May a duty put a post or a page on the site by itself? Pure.
 *
 * @param array $duty ws_keeper_duty()
 * @return bool
 */
function ws_keeper_duty_publishes($duty)
{
    return !empty($duty['can']) && (!empty($duty['publish']) || !empty($duty['after_web']) || ((($duty['areas']['records'] ?? '') === 'apply') && in_array('form.update.complete', (array) ($duty['tier3'] ?? array()), true)));
}

/**
 * Does a change put a post or a page on the site? Pure.
 *
 * @param string $type
 * @param string $action
 * @param array  $values field => value
 * @return bool
 */
function ws_keeper_publication($type, $action, $values)
{
    if ((string) $type === 'page_publish') {
        return true;
    }

    return in_array($type . '.' . $action, array('form.update', 'record_new.create'), true) && !in_array($values['complete'] ?? false, array(false, 0, '0', '', 'false'), true);
}

/**
 * ws_keeper_publication() of a kept change. Pure.
 *
 * @param array $change ws_ai_changes row
 * @return bool
 */
function ws_keeper_change_publishes($change)
{
    $fields = json_decode((string) ($change['fields'] ?? ''), true);

    return ws_keeper_publication((string) $change['record_type'], (string) $change['action'], array_column(is_array($fields) ? $fields : array(), 'to', 'name'));
}

/**
 * Does completing a record send nothing? A record the keeper made and puts on
 * the site itself is its publication and nobody's submission: none of the
 * form's own e-mails and no automatic campaign.
 *
 * @param int $user_id who completes it
 * @param int $id      forms.id
 * @return bool
 */
function ws_keeper_publishes_silently($user_id, $id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

    if (!pg_user_id_is_keeper($user_id)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_own_draft.php');

    return ws_keeper_own_mark(ws_keeper_own_entries($id)) !== null;
}

/**
 * How many a duty has put on the site by itself since the site's day began;
 * one taken back since still counts.
 *
 * @param string $node_id the duty's box, d_<key>
 * @param int    $now
 * @param int    $but     a change that is being written, not counted
 * @return int
 */
function ws_keeper_published_today($node_id, $now, $but = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
    $day = (new DateTime('@' . (int) $now))->setTimezone(new DateTimeZone(ws_keeper_zone()))->setTime(0, 0)->getTimestamp();

    return count(array_filter((array) db_items("SELECT c.record_type, c.action, c.fields FROM ws_ai_changes c INNER JOIN ws_assist_jobs j ON j.id = c.assist_job_id
        WHERE j.actor_id = '" . PG_SITE_KEEPER_ID . "' AND j.node_id = '" . e((string) $node_id) . "' AND c.applied_by_kind = 'assist' AND c.status IN ('applying', 'applied', 'undone')
        AND c.decided_at >= '" . $day . "' AND c.id <> '" . (int) $but . "' AND c.record_type IN ('form', 'record_new', 'page_publish')"), 'ws_keeper_change_publishes'));
}

/**
 * Why a duty publishes nothing by itself now. Pure.
 *
 * @param array $duty        ws_keeper_duty()
 * @param int   $today       ws_keeper_published_today()
 * @param int   $quiet_until the end of the quiet hours that run now, 0 for none
 * @return string '' | quiet | day
 */
function ws_keeper_publish_why($duty, $today, $quiet_until)
{
    if (((int) $quiet_until > 0) && empty($duty['at_night'])) {
        return 'quiet';
    }

    return ((int) $today >= (int) $duty['publish_day']) ? 'day' : '';
}

/**
 * ws_keeper_publish_why(), everything read anew.
 *
 * @param string $node_id
 * @param array  $duty
 * @param int    $now
 * @param int    $but a change that is being written
 * @return string '' | quiet | day
 */
function ws_keeper_publish_held($node_id, $duty, $now, $but = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');

    return ws_keeper_publish_why($duty, ws_keeper_published_today($node_id, $now, $but), ws_keeper_held_until('publish', $now));
}

/**
 * The refusal of a call that would publish by itself while the duty may not,
 * with its line in the run's log. No proposal is kept, so the next run is told
 * of the draft again (ws_keeper_posts_brief()). What a person decides anyway
 * is not held.
 *
 * @param array  $job
 * @param string $name
 * @param array  $args
 * @param int    $now
 * @return string '' or what the assistant is told
 */
function ws_keeper_publish_refused($job, $name, $args, $now)
{
    if (((string) $name !== 'propose_change') || !is_scalar($args['type'] ?? null)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_fields.php');
    $type = strtolower(trim((string) $args['type']));
    $action = is_scalar($args['action'] ?? null) ? strtolower(trim((string) $args['action'])) : 'update';
    $id = is_scalar($args['id'] ?? null) ? (int) $args['id'] : 0;
    $values = (array) ws_ai_fields_sent($args);
    $duty = ws_keeper_publication($type, $action, $values) ? ws_keeper_job_duty($job) : null;

    if (!$duty || (ws_assist_gate($job, $type, $action, $id, array_map('strval', array_keys($values))) !== 'apply')
        || (ws_keeper_permission(ws_site_keeper())['trial_until'] > (int) $now)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');

    // No later run could take this draft for its own, so its card stays.
    if (ws_outside_words_read($job)) {
        return '';
    }

    $why = ws_keeper_publish_held((string) $job['node_id'], $duty, $now);

    // In the quiet hours it is kept and written when they end (ws_keeper_hold()).
    if ($why !== 'day') {
        return '';
    }

    ws_assist_log((int) $job['id'], 'refused', array('tool' => (string) $name, 'record_type' => $type, 'action' => $action, 'record_id' => $id, 'why' => 'keeper_' . $why));

    return 'Not published: this duty has published as many today as it may. The draft stays as it is and a later run publishes it. Do not call this again in this run; say in your answer that it waits.';
}

/**
 * A publication of the keeper's was taken back: its duty pauses until a person
 * lets it go on. Called after the change was undone, by whoever did it.
 *
 * @param array $change ws_ai_changes row
 * @param int   $now
 * @return bool whether the duty was paused by this
 */
function ws_keeper_publication_undone($change, $now)
{
    $job = ((int) ($change['assist_job_id'] ?? 0) > 0) ? ws_assist_job((int) $change['assist_job_id']) : null;


    if (!$job || !ws_keeper_change_publishes($change)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_lesson.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
    $keeper = ws_site_keeper();
    $key = ws_keeper_lesson_duty($keeper, $job);

    if ($key === '') {
        return false;
    }

    $marks = ws_keeper_stops_change($keeper['id'], function ($stops) use ($key, $change, $now) {
        if (!isset($stops['paused'][$key])) {
            $stops['paused'][$key] = (int) $now;
            $stops['undone'][$key] = (int) $change['id'];
        }

        return $stops;
    });

    if (!$marks || isset($marks['before']['paused'][$key])) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_duties.php');
    ws_site_keeper_duties_sync($now);

    return true;
}

/**
 * Do the fields of a change publish a post and nothing else? The Status and
 * the date the site filled at the publication, so that the page shows the post
 * ("filled" of the answers), belong to it; a word the run wrote does not. Pure.
 *
 * @param array $fields the change's fields
 * @return bool
 */
function ws_keeper_publication_alone($fields)
{
    $names = array_column($fields, 'name');

    if ($names === array('complete')) {
        return true;
    }

    $answers = $fields[1] ?? null;

    if (($names !== array('complete', 'answers')) || !is_array($answers['from'] ?? null) || !is_array($answers['to'] ?? null) || empty($answers['filled']) || !is_array($answers['filled'])) {
        return false;
    }

    $changed = array();

    foreach ($answers['from'] + $answers['to'] as $name => $ignored) {
        if (!array_key_exists($name, $answers['from']) || !array_key_exists($name, $answers['to']) || ($answers['from'][$name] !== $answers['to'][$name])) {
            $changed[] = (string) $name;
        }
    }

    $filled = array_map('strval', array_values($answers['filled']));
    sort($changed);
    sort($filled);

    return $changed === $filled;
}

/**
 * Is a change the publication of a post by a run of the keeper's alone, which a
 * person may take back? Completing any other record has no Undo, as it writes
 * to people. Pure.
 *
 * @param array $change ws_ai_changes row
 * @return bool
 */
function ws_keeper_publication_own($change)
{
    $fields = json_decode((string) ($change['fields'] ?? ''), true);

    return ((string) ($change['record_type'] ?? '') === 'form') && ((string) ($change['action'] ?? '') === 'update') && ((string) ($change['applied_by_kind'] ?? '') === 'assist')
        && pg_user_id_is_keeper($change['requested_by'] ?? 0) && ((int) ($change['assist_job_id'] ?? 0) > 0)
        && is_array($fields) && ws_keeper_publication_alone($fields) && ws_keeper_change_publishes($change);
}

/**
 * The card of a change of the keeper's that puts a post on the site or takes it
 * off, in the words of a post: "Draft → Published", not a submission's status.
 * One that stands has the post's address, empty while no visitor finds it.
 *
 * @param array $row   ws_ai_changes row
 * @param array $entry a change's entry of ws_changes_map()
 * @return array
 */
function ws_keeper_publication_entry($row, $entry)
{
    $fields = (array) json_decode((string) $row['fields'], true);
    $complete = ws_change_field(ws_change_types()['form'], 'complete');
    $words = ws_change_bool_words('form', 'complete');
    $post = array($words[0] => lang('Published on the site'), $words[1] => lang('Draft'));

    if (!in_array('complete', array_column($fields, 'name'), true) || !$complete) {
        return $entry;
    }

    foreach ((array) $entry['fields'] as $at => $item) {
        if ((string) ($item['label'] ?? '') === (string) $complete[2]) {
            $entry['fields'][$at]['from'] = $post[(string) $item['from']] ?? $item['from'];
            $entry['fields'][$at]['to'] = $post[(string) $item['to']] ?? $item['to'];
        }
    }

    if (((string) $row['status'] === 'applied') && ws_keeper_publication_own($row)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');
        $entry['published'] = array('url' => (string) ws_keeper_look_address($row, 'post')['url']);
    }

    return $entry;
}

/**
 * Tells of a publication by mail once it was looked at as a visitor: of a run
 * that knew words from outside always, whatever its duty's report says, as
 * nobody read them before; of any other where its duty tells at once.
 *
 * @param array  $job    ws_assist_jobs row
 * @param array  $change ws_ai_changes row
 * @param string $state  live | back (taken back, it was broken) | left (broken, and it stays)
 * @param int    $now
 * @return array ws_keeper_tell_now(); why "summary" where the duty's summary tells it
 */
function ws_keeper_publication_told($job, $change, $state, $now)
{
    $type = ((string) $change['record_type'] === 'page_publish') ? 'page' : 'post';

    return ws_keeper_own_told($job, array('saw' => array(array('code' => 'article_' . $state, 'type' => $type, 'id' => (int) $change['record_id']))), $now);
}

/**
 * Is what a run did by itself told at once? After words from outside always.
 *
 * @param array $job ws_assist_jobs row
 * @return bool
 */
function ws_keeper_own_at_once($job)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_tell.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');

    return ws_outside_words_read($job) || ws_keeper_tells(ws_keeper_job_duty($job));
}

/**
 * Mails what the keeper put on the site by itself, by the rule of
 * ws_keeper_publication_told(): the one place that decides whether it goes at
 * once or with the summary.
 *
 * @param array $job    ws_assist_jobs row
 * @param array $matter ws_keeper_tell_now()
 * @param int   $now
 * @return array ws_keeper_tell_now(); why "summary" where the duty's summary tells it
 */
function ws_keeper_own_told($job, $matter, $now)
{
    if (!ws_keeper_own_at_once($job)) {
        return array('sent' => false, 'why' => 'summary');
    }

    return ws_keeper_tell_duty(preg_replace('/^d_/', '', (string) $job['node_id']), $matter, $now);
}
