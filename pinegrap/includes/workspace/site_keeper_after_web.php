<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's right "Publishes after reading the web". A
 * run that read the web puts one new article or page on the site by itself,
 * with its pictures and its languages, in the collection or folder the
 * permission names, and does nothing else that visitors meet. It holds only
 * where the sources the permission lists were read by a call without tools;
 * words from elsewhere (a comment, an order, a search) leave every change to a
 * person.
 *
 * What is published is what the same run made, or a page's draft that an
 * earlier run of the duty left untouched. The draft is written first, then
 * its publication as a change of its own, each through the guard of
 * site_keeper_apply.php.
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

/** Whether the right can be given and used at all; one line, held by a test. */
if (!defined('WS_KEEPER_AFTER_WEB_OPEN')) {
    define('WS_KEEPER_AFTER_WEB_OPEN', false);
}

/**
 * Does this duty read its listed sources by the call without tools, so that
 * its run sees facts with their quotes and never a source's own words? Only
 * then can the right be given and used; without that reader's file on the
 * site no duty does.
 *
 * @param array|null $duty ready
 * @return bool
 */
function ws_keeper_after_web_apart($duty)
{
    $file = PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news_read.php';
    $asks = 'ws_keeper_duty_reads_apart';

    if (!WS_KEEPER_AFTER_WEB_OPEN || !is_array($duty) || !is_file($file)) {
        return false;
    }

    require_once($file);

    return function_exists($asks) && $asks($duty);
}

/**
 * The kinds that make the one thing, and the change that publishes each.
 * Pure.
 *
 * @return array kind => type, tag, field, area, place
 */
function ws_keeper_after_web_kinds()
{
    return array(
        'record_new' => array('type' => 'form', 'tag' => 'form', 'field' => 'complete', 'area' => 'records', 'place' => 'forms'),
        'page_new'   => array('type' => 'page_publish', 'tag' => 'page', 'field' => 'published', 'area' => 'page_new', 'place' => 'folder'),
    );
}

/**
 * The areas of a duty the right has a place in: they apply and are narrowed
 * to a collection or a folder. Pure.
 *
 * @param array $duty areas, scope
 * @return string[]
 */
function ws_keeper_after_web_areas($duty)
{
    $out = array();

    foreach (ws_keeper_after_web_kinds() as $kind) {
        if ((($duty['areas'][$kind['area']] ?? '') === 'apply') && !empty($duty['scope'][$kind['area']][$kind['place']])) {
            $out[] = $kind['area'];
        }
    }

    return $out;
}

/**
 * Did the job read nothing from outside but sources of its duty, each by the
 * call without tools? Pure.
 *
 * @param array $config the job's config as it is kept now
 * @return bool
 */
function ws_keeper_after_web_listed($config)
{
    return empty($config['web_search']) && empty($config['read_whole']) && empty($config['outside_else']) && (empty($config['outside_words']) || !empty($config['read_apart']));
}

/**
 * Does a call read a listed source by the call without tools, and nothing
 * else from outside?
 *
 * @param array  $job
 * @param string $name
 * @param array  $args
 * @return bool
 */
function ws_keeper_after_web_reads($job, $name, $args)
{
    if (((string) $name !== 'read_outside_source') || (($args['source'] ?? '') !== 'web') || !pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

    return ws_keeper_after_web_apart(ws_keeper_job_duty($job));
}

/**
 * Do the links of a text lead to the site or to an address the run read?
 * One that writes a mail or calls a number does not. Pure but for the site's
 * own address.
 *
 * @param string   $text
 * @param string[] $read
 * @return bool
 */
function ws_keeper_after_web_links($text, $read)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_proof.php');
    $read = array_map('ws_keeper_link_key', array_filter((array) $read, 'is_string'));
    $site = pg_link_resolve_env();
    $site['host'] = defined('HOSTNAME_SETTING') ? (string) HOSTNAME_SETTING : $site['host'];

    foreach (ws_keeper_links_in($text) as $link) {
        $result = pg_link_parse($link, $site)['result'];

        if (($result === null) || in_array($result['class'], array('anchor', 'self'), true)) {
            continue;
        }

        if (!in_array(ws_keeper_link_key($link), $read, true)) {
            return false;
        }
    }

    return true;
}

/**
 * Are the pictures and files a change puts on its record the job's own, or
 * ones every visitor opens already?
 *
 * @param mixed $value field => file id, m1 (made) or p1 (photo)
 * @return bool
 */
function ws_keeper_after_web_files($value)
{
    $ids = array();

    foreach (is_array($value) ? $value : array($value) as $one) {
        $one = is_array($one) ? ($one['file'] ?? ($one['id'] ?? null)) : $one;

        if (is_string($one) && preg_match('/^[mp][1-9]\d*$/D', $one)) {
            continue;
        }

        if (!is_numeric($one)) {
            return false;
        }

        if ((int) $one > 0) {
            $ids[(int) $one] = (int) $one;
        }
    }

    return !$ids || ((int) db_value("SELECT COUNT(*) FROM files WHERE files.id IN (" . implode(',', $ids) . ") AND " . pg_files_public_sql()) === count($ids));
}

/**
 * The new things a job made or put on the site, one being written now
 * included: "tag:id" => whether the job made it.
 *
 * @param int $job_id
 * @param int $but    a change that does not count
 * @return array
 */
function ws_keeper_after_web_done($job_id, $but = 0)
{
    $out = array();
    $kinds = ws_keeper_after_web_kinds();

    foreach (((int) $job_id <= 0) ? array() : (array) db_items("SELECT id, record_type, record_id FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job_id . "' AND id <> '" . (int) $but . "' AND status IN ('applying', 'applied', 'undone')
        AND ((record_type IN ('" . implode("','", array_keys($kinds)) . "') AND action = 'create') OR (record_type = 'page_publish') OR (record_type = 'form' AND fields LIKE '%\"complete\"%')) ORDER BY id") as $row) {
        $made = isset($kinds[(string) $row['record_type']]);
        $tag = $made ? $kinds[(string) $row['record_type']]['tag'] : (((string) $row['record_type'] === 'form') ? 'form' : 'page');
        $key = $tag . ':' . (((int) $row['record_id'] > 0) ? (int) $row['record_id'] : 'new' . (int) $row['id']);
        $out[$key] = $made || !empty($out[$key]);
    }

    return $out;
}

/**
 * A page as the keeper leaves it, less what the site counts and measures on
 * it by itself and the folder, which publishing changes.
 *
 * @param int $id
 * @return string a mark
 */
function ws_keeper_page_rows($id)
{
    $row = (array) db_item("SELECT * FROM page WHERE page_id = '" . (int) $id . "'");

    foreach (array_keys($row) as $name) {
        if (preg_match('/^(?:seo_|page_(?:timestamp|user|folder|notes_at)$)/', (string) $name)) {
            unset($row[$name]);
        }
    }

    return substr(md5((string) json_encode($row, JSON_PARTIAL_OUTPUT_ON_ERROR)), 0, 12);
}

/**
 * Is a page a draft an earlier run of this duty made and nobody touched
 * since? Told by the journal: one entry made it, by the keeper itself and
 * under this duty, and the page is as the keeper's last change of it left it.
 *
 * @param array $job
 * @param int   $id
 * @return bool
 */
function ws_keeper_after_web_draft($job, $id)
{
    $page = ws_change_record('page_publish', (int) $id);
    $rows = (array) db_items("SELECT action, record_type, requested_by, snapshot FROM ws_ai_changes WHERE record_type IN ('page_new', 'page', 'page_text', 'page_publish') AND record_id = '" . (int) $id . "' AND status = 'applied' ORDER BY decided_at DESC, id DESC");
    $made = array_values(array_filter($rows, function ($row) {
        return (string) $row['action'] === 'create';
    }));
    $mark = function ($row) {
        return ((array) json_decode((string) ($row['snapshot'] ?? ''), true))['keeper'] ?? array();
    };

    return is_array($page) && empty($page['__pn_live']) && empty($page['__pn_binned']) && (count($made) === 1) && pg_user_id_is_keeper($made[0]['requested_by'])
        && (($mark($made[0])['duty'] ?? '') === (string) $job['node_id']) && (($mark($rows[0])['wrote']['rows'] ?? '') === ws_keeper_page_rows($id));
}

/**
 * Is a record the one new thing of this run, in a place the right names: it
 * made it, or it is a page's draft of an earlier run of the duty?
 *
 * @param array  $duty
 * @param array  $job
 * @param string $tag form | page
 * @param int    $id
 * @param bool   $earlier an earlier run's draft counts too: for its
 *                        publication alone, never for a change of it
 * @return bool
 */
function ws_keeper_after_web_own($duty, $job, $tag, $id, $earlier = false)
{
    $done = ws_keeper_after_web_done((int) ($job['id'] ?? 0));
    $key = $tag . ':' . (int) $id;
    $kind = array_column(ws_keeper_after_web_kinds(), null, 'tag')[(string) $tag] ?? null;

    if (!$kind || ((int) $id <= 0) || array_diff_key($done, array($key => 1)) || !in_array($kind['area'], ws_keeper_after_web_areas($duty), true)
        || (empty($done[$key]) && (!$earlier || ($tag !== 'page') || !ws_keeper_after_web_draft($job, $id)))) {
        return false;
    }

    if ($tag === 'form') {
        return in_array((int) db_value("SELECT page_id FROM forms WHERE id = '" . (int) $id . "'"), array_map('intval', $duty['scope']['records']['forms']), true);
    }

    return ws_keeper_after_web_inside($duty, $id);
}

/**
 * Will a page stand in the folder a duty makes pages in? A draft's folder is
 * the one Publish puts it in, never the drafts' own.
 *
 * @param array $duty scope
 * @param int   $id
 * @return bool
 */
function ws_keeper_after_web_inside($duty, $id)
{
    $folder = (int) ($duty['scope']['page_new']['folder'] ?? 0);
    $page = ((int) $id > 0) ? db_item("SELECT * FROM page WHERE page_id = '" . (int) $id . "'") : null;

    return is_array($page) && (($folder <= 0) || in_array((int) ws_page_reach_record($page)['__page_folder'], array_map('intval', ws_assist_folder_tree($folder)), true));
}

/**
 * Does the right publish this record of a job, asked by the names of a
 * change's fields as the gate knows them?
 *
 * @param array|null $duty   ws_keeper_duty_of()
 * @param array      $job
 * @param string     $type
 * @param string     $action
 * @param int        $id
 * @param string[]   $fields
 * @return bool
 */
function ws_keeper_after_web_publishes($duty, $job, $type, $action, $id, $fields)
{
    if (empty($duty['after_web']) || !ws_keeper_after_web_apart($duty) || ((string) $action !== 'update')) {
        return false;
    }

    foreach (ws_keeper_after_web_kinds() as $kind) {
        if (($kind['type'] === (string) $type) && (array_values((array) $fields) === array($kind['field']))) {
            return ws_keeper_after_web_listed(json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) ($job['id'] ?? 0) . "'"), true) ?: array('web_search' => 1))
                && ws_keeper_after_web_own($duty, $job, $kind['tag'], $id, true);
        }
    }

    return false;
}

/**
 * Is there an address that hears at once of what this right puts on the site?
 *
 * @return bool
 */
function ws_keeper_after_web_told()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');

    return (bool) ws_keeper_report_to(ws_site_keeper());
}

/**
 * Does a change wait only because nobody would hear of it: the right would
 * make it, no address is left, and it needs the right, as the run knows words
 * from outside or the duty has no plain right to publish?
 *
 * @param array|null $duty    ws_keeper_duty_of()
 * @param array      $job     ws_assist_jobs row
 * @param array      $change  ws_ai_changes row
 * @param bool       $outside ws_outside_words_read()
 * @return bool
 */
function ws_keeper_after_web_unheard($duty, $job, $change, $outside)
{
    if (empty($duty['after_web']) || ws_keeper_after_web_told()) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');

    return ($outside || (empty($duty['publish']) && ws_keeper_change_publishes($change))) && ws_keeper_after_web_lists($duty, $job, $change);
}

/**
 * Does the right let a run make a change: one of its list, with somebody to
 * be told of it?
 *
 * @param array|null $duty   ws_keeper_duty_of()
 * @param array      $job    ws_assist_jobs row
 * @param array      $change ws_ai_changes row; id 0 for one not stored yet
 * @return bool
 */
function ws_keeper_after_web_holds($duty, $job, $change)
{
    return ws_keeper_after_web_lists($duty, $job, $change) && ws_keeper_after_web_told();
}

/**
 * Is a change one the right lets a run make that read the web? A closed list:
 * the one new article or page, that same record's own words and pictures, its
 * languages, and its publication. Everything else is a person's.
 *
 * @param array|null $duty   ws_keeper_duty_of()
 * @param array      $job    ws_assist_jobs row
 * @param array      $change ws_ai_changes row; id 0 for one not stored yet
 * @return bool
 */
function ws_keeper_after_web_lists($duty, $job, $change)
{
    $fields = json_decode((string) ($change['fields'] ?? ''), true);

    if (empty($duty['after_web']) || !ws_keeper_after_web_apart($duty) || !is_array($fields) || !$fields) {
        return false;
    }

    $config = json_decode((string) db_value("SELECT config FROM ws_assist_jobs WHERE id = '" . (int) ($job['id'] ?? 0) . "'"), true);

    if (!is_array($config) || !ws_keeper_after_web_listed($config)) {
        return false;
    }

    $type = (string) $change['record_type'];
    $action = (string) $change['action'];
    $id = (int) $change['record_id'];
    $to = array_column($fields, 'to', 'name');
    $text = '';
    array_walk_recursive($to, function ($value) use (&$text) {
        $text .= is_string($value) ? $value . "\n" : '';
    });

    if ((count($to) !== count($fields)) || !ws_keeper_after_web_links($text, $config['read_addresses'] ?? array()) || !ws_keeper_after_web_files(array_merge((array) ($to['files'] ?? array()), (array) ($to['share_image'] ?? array()), (array) ($to['pictures'] ?? array())))) {
        return false;
    }

    if ($action === 'create') {
        if (!in_array(ws_keeper_after_web_kinds()[$type]['area'] ?? '', ws_keeper_after_web_areas($duty), true) || ws_keeper_after_web_done((int) $job['id'], (int) ($change['id'] ?? 0))) {
            return false;
        }

        return ($type === 'record_new') ? in_array((int) ($to['form'] ?? 0), array_map('intval', $duty['scope']['records']['forms']), true)
            : (((int) ($to['form'] ?? 0) <= 0) && in_array((int) ($to['folder'] ?? 0), array_map('intval', ws_assist_folder_tree((int) $duty['scope']['page_new']['folder'])), true));
    }

    $may = array(
        'form'               => array('form', array('answers', 'files')),
        'page'               => array('page', array('title', 'meta_description', 'meta_keywords', 'search_keywords', 'share_image')),
        'page_text'          => array('page', array('words')),
        'translation'        => array('page', null),
        'record_translation' => array('form', null),
    );

    if ($action !== 'update') {
        return false;
    }

    if (ws_keeper_after_web_publishes($duty, $job, $type, $action, $id, array_keys($to))) {
        return (reset($to) === true) && (($type !== 'form') || ws_keeper_after_web_quiet_form($id));
    }

    return isset($may[$type]) && (($may[$type][1] === null) || !array_diff(array_keys($to), $may[$type][1])) && ws_keeper_after_web_own($duty, $job, $may[$type][0], $id);
}

/**
 * Is a record one whose completion writes to nobody: a record of a
 * collection, with no mail, no staff notice and no campaign?
 *
 * @param int $id
 * @return bool
 */
function ws_keeper_after_web_quiet_form($id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');
    $form = db_item("SELECT forms.page_id, forms.contact_id, custom_form_pages.collection FROM forms INNER JOIN custom_form_pages ON custom_form_pages.page_id = forms.page_id WHERE forms.id = '" . (int) $id . "'");

    return is_array($form) && ((int) $form['collection'] === 1) && !array_filter(pg_submitted_form_completing_sends((int) $form['page_id'], (int) $id, (int) $form['contact_id']));
}

/**
 * ws_keeper_after_web_lists() of a change of any job, for the places that
 * know the job alone.
 *
 * @param array|null $job
 * @param array      $change
 * @return bool
 */
function ws_keeper_after_web_lets($job, $change)
{
    if (!$job || !pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

    return ws_keeper_after_web_lists(ws_keeper_job_duty($job), $job, $change);
}

/**
 * Why a draft was not put on the site, as a person reads it: the refusal
 * without the name of the call's part it stands for. Pure but for lang().
 *
 * @param string $error of ws_changes_input()
 * @return string
 */
function ws_keeper_after_web_stays_said($error)
{
    $error = trim(preg_replace('/^changes\[\d+\]:\s*/', '', (string) $error));

    return ($error === '') ? lang('It stays a draft and is not on the site.') : lang(array('string' => 'It stays a draft and is not on the site: {var:1}', 'vars' => $error));
}

/**
 * Keeps why the run's new record stayed a draft, on the row of its card and
 * in the job's record: the draft itself was written, so nothing else shows
 * that its publication was refused.
 *
 * @param array  $job
 * @param array  $change the new record's, applied
 * @param int    $id     the record
 * @param string $error  of ws_changes_input()
 * @param int    $item
 */
function ws_keeper_after_web_stays($job, $change, $id, $error, $item)
{
    $said = mb_substr(ws_keeper_after_web_stays_said($error), 0, 250);

    db_q("UPDATE ws_ai_changes SET error = ? WHERE id = ? AND status = 'applied'", array($said, (int) $change['id']));
    ws_message_touch((int) $change['message_id']);
    ws_assist_log((int) $job['id'], 'not_applied', array('change' => (int) $change['id'], 'record_type' => 'form', 'record_id' => (int) $id, 'error' => $said, 'why' => 'draft'), $item);
}

/**
 * Publishes what a run just made: the publication is stored as a change of
 * its own under the same request and goes through the same guard. A page's
 * is stored by its writer where the run asked for it
 * (ws_assist_pn_publish_after()); an article's here, by this right alone.
 *
 * @param array $job
 * @param array $actor
 * @param array $change the ws_ai_changes row that was just written
 * @param int   $item
 */
function ws_keeper_after_web_follow($job, $actor, $change, $item)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_held.php');
    $kind = ((string) $change['action'] === 'create') ? (ws_keeper_after_web_kinds()[(string) $change['record_type']] ?? null) : null;
    $id = $kind ? (int) db_value("SELECT record_id FROM ws_ai_changes WHERE id = '" . (int) $change['id'] . "'") : 0;

    if ($id <= 0) {
        return;
    }

    $waiting = "SELECT * FROM ws_ai_changes WHERE request_id = '" . (int) $change['request_id'] . "' AND record_type = '" . e($kind['type']) . "' AND record_id = '" . $id . "' AND status = 'pending' ORDER BY id DESC LIMIT 1";
    $row = db_item($waiting);

    if (!is_array($row) && ($kind['tag'] === 'form') && ws_keeper_after_web_publishes(ws_keeper_job_duty($job), $job, 'form', 'update', $id, array('complete'))) {
        $request = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) $change['request_id'] . "' LIMIT 1");
        $checked = is_array($request) ? ws_changes_input(array(array('type' => 'form', 'action' => 'update', 'id' => $id, 'fields' => array('complete' => true),
            'reason' => lang('The draft made just before is put on the site.'))), (int) $request['requested_by'], (int) $request['channel_id']) : array();

        if (!empty($checked['ok']) && !empty($checked['rows'])) {
            ws_changes_store($request, (int) $change['message_id'], $checked['rows']);
            $row = db_item($waiting);
        } elseif (empty($checked['ok']) && empty($checked['same'])) {
            ws_keeper_after_web_stays($job, $change, $id, (string) ($checked['error'] ?? ''), $item);
        }
    }

    if (is_array($row)) {
        // The run knows it as it wrote it a moment ago, and the second check
        // read what is published here as it let the draft through.
        ws_keeper_read_keep((int) $job['id'], array($kind['tag'] . ':' . $id));
        ws_assist_config_change((int) $job['id'], function ($config) use ($change, $row) {
            if (!empty($config['second_seen'][(int) $change['id']]['ok'])) {
                $config['second_seen'][(int) $row['id']] = $config['second_seen'][(int) $change['id']];
            }

            return $config;
        });

        // A draft the quiet hours held is written by a tick, whose job waits.
        $held = ws_keeper_held_now();
        ws_keeper_held_now(($held === (int) $change['id']) ? (int) $row['id'] : $held);

        try {
            ws_assist_apply_at_once(ws_assist_job((int) $job['id']) ?: $job, $actor, $row, $item);
        } finally {
            ws_keeper_held_now($held);
        }
    }
}
