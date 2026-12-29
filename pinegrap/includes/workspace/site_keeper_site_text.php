<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what of the site's own posts is no reading from outside for the
 * Site keeper: a published record whose text only staff or the keeper wrote.
 * What a visitor can write and what an application changed stay outside
 * (outside_words.php). Nothing says of a record who wrote each word, so it is
 * proved from what stands beside it, and a record that cannot be proved is
 * outside.
 *
 * A clean run of a duty that may write by itself is given the list of what the
 * site says (read_site site_content) with those records only, by their title
 * and description: the search index keeps a page as it was drawn, a visitor's
 * comment under it included.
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

// Told with a narrowed list, so that a post missing in it is not taken for one that is not there.
define('WS_KEEPER_SITE_LISTED', 'Only the pages and posts written by the site\'s own people are listed. The site may have others.');

/**
 * Did only staff or this keeper write a record's text? Pure.
 *
 * @param array $facts record (the forms row), staff (user id => true), entries (the journal's rows
 *                     of the record, the newest first: status, requested_by, decided_at, snapshot,
 *                     clean: its job knew no words from outside), foreign (rows that name another
 *                     hand: given to an account, saved through the API), rows (what it holds now,
 *                     ws_keeper_own_rows()), apps (spans in which an application was there: from, to),
 *                     since (when this keeper was made)
 * @return bool
 */
function ws_keeper_site_text_holds($facts)
{
    $record = $facts['record'];
    $ours = function ($user_id) use ($facts) {
        return pg_user_id_is_keeper($user_id) || isset($facts['staff'][(int) $user_id]);
    };

    if (!is_array($record) || ((int) $record['complete'] !== 1) || !$ours($record['user_id']) || !$ours($record['last_modified_user_id'])
        || (((int) $record['form_editor_user_id'] > 0) && !$ours($record['form_editor_user_id'])) || ((int) $facts['foreign'] > 0)) {
        return false;
    }

    // The keeper's name proves nothing without a change of its own.
    if (!$facts['entries'] && array_filter(array($record['user_id'], $record['last_modified_user_id'], $record['form_editor_user_id']), 'pg_user_id_is_keeper')) {
        return false;
    }

    // What only a form sent from the site leaves.
    foreach (array('ip_address', 'contact_id', 'order_id', 'made_by_order_item_id') as $column) {
        if ((int) $record[$column] !== 0) {
            return false;
        }
    }

    if (((string) $record['http_referer'] !== '') || ((string) $record['tracking_code'] !== '')) {
        return false;
    }

    $stands = false;

    foreach (array_values((array) $facts['entries']) as $at => $entry) {
        // An assistant's words count as this keeper's alone, from a run that read none from outside.
        if (!pg_user_id_is_keeper($entry['requested_by']) || ((int) $entry['decided_at'] < (int) $facts['since']) || empty($entry['clean'])) {
            return false;
        }

        if (($at === 0) && ((string) $entry['status'] === 'applied')) {
            $wrote = ((array) json_decode((string) $entry['snapshot'], true))['keeper']['wrote']['rows'] ?? null;
            $stands = ($wrote !== null) && ($wrote === ($facts['rows']['rows'] ?? null));
        }
    }

    // It holds what the keeper stored last, so nobody else's hand is in it.
    if ($stands) {
        return true;
    }

    // An application writes in its owner's name; before its saves left a line, nothing told them apart.
    foreach ((array) $facts['apps'] as $span) {
        if (($span[0] <= (int) $record['last_modified_timestamp']) && ($span[1] >= (int) $record['submitted_timestamp'])) {
            return false;
        }
    }

    return true;
}

/**
 * The times in which an application or an assistant could have written to the
 * site and left no line of it: from the first day of any until every such
 * save leaves one (pg_form_app_saves_since()). Those deleted since are read
 * from the audit trail.
 *
 * @param int $now
 * @return array[] from, to
 */
function ws_keeper_app_spans($now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_app_saves.php');
    $days = array_merge(
        (array) db_values("SELECT created_timestamp FROM api_apps"),
        pg_schema_has('api_devices', 'created_timestamp') ? (array) db_values("SELECT created_timestamp FROM api_devices") : array(),
        array_map(function ($line) {
            return ((array) json_decode((string) $line, true))['created_timestamp'] ?? 0;
        }, pg_audit_ready() ? (array) db_values("SELECT before_json FROM audit_log WHERE entity_type IN ('api_app', 'api_device', 'oauth_client') AND action IN ('delete', 'revoke')") : array())
    );

    return $days ? array(array(min(array_map('intval', $days)), pg_form_app_saves_since($now))) : array();
}

/**
 * Which records of forms are inside, everything read anew.
 *
 * @param int[] $ids    forms.id
 * @param bool  $titles for titles alone: what this keeper made counts too where
 *                      it is a draft or was written after a reading from outside
 * @return array id => true
 */
function ws_keeper_site_texts($ids, $titles = false)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
    $keeper = ws_site_keeper();

    if (!$ids || !$keeper) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_own_draft.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_apply.php');
    $in = implode(',', $ids);
    $records = (array) db_items("SELECT id, page_id, complete, user_id, last_modified_user_id, form_editor_user_id, ip_address, contact_id, order_id, made_by_order_item_id,
        http_referer, tracking_code, submitted_timestamp, last_modified_timestamp FROM forms WHERE id IN (" . $in . ")");
    $people = array_unique(array_map('intval', array_merge(array_column($records, 'user_id'), array_column($records, 'last_modified_user_id'), array_column($records, 'form_editor_user_id'))));
    $staff = $people ? array_fill_keys(array_map('intval', (array) db_values("SELECT user_id FROM user WHERE user_role < 3 AND user_id IN (" . implode(',', $people) . ")")), true) : array();
    $entries = array();
    $clean = array();
    $made = array();

    foreach ((array) db_items("SELECT record_id, record_type, status, requested_by, decided_at, snapshot, assist_job_id FROM ws_ai_changes
        WHERE record_type IN ('record_new', 'form') AND record_id IN (" . $in . ") AND status IN ('applied', 'applying', 'undone') ORDER BY id DESC") as $entry) {
        $job_id = (int) $entry['assist_job_id'];

        if (!isset($clean[$job_id])) {
            $job = ($job_id > 0) ? ws_assist_job($job_id) : null;
            $clean[$job_id] = $job && ws_keeper_job_is($job) && empty($job['trial']) && ($titles || !ws_outside_words_read($job));
        }

        if ($titles && $clean[$job_id] && ((string) $entry['record_type'] === 'record_new')) {
            $made[(int) $entry['record_id']] = true;
        }

        $entries[(int) $entry['record_id']][] = array('clean' => $clean[$job_id]) + $entry;
    }

    $foreign = array();
    $asked = pg_schema_has('record_revisions', 'source') ? (array) db_values("SELECT form_id FROM record_revisions WHERE form_id IN (" . $in . ")
            AND user_id <> '" . PG_SITE_KEEPER_ID . "' AND user_id NOT IN (SELECT user_id FROM user WHERE user_role < 3)") : array();

    foreach (array_merge($asked, ws_keeper_texts_marked($ids)) as $id) {
        $foreign[(int) $id] = 1;
    }

    $apps = ws_keeper_app_spans(time());
    $lists = pg_form_import_spans(array_column($records, 'page_id'));
    $out = array();

    foreach ($records as $record) {
        $id = (int) $record['id'];
        $record['complete'] = isset($made[$id]) ? 1 : $record['complete'];

        if (ws_keeper_site_text_holds(array('record' => $record, 'staff' => $staff, 'entries' => $entries[$id] ?? array(), 'foreign' => $foreign[$id] ?? 0,
            'rows' => isset($entries[$id]) ? ws_keeper_own_rows($id) : array(), 'apps' => array_merge($apps, $lists[(int) $record['page_id']] ?? array()), 'since' => $keeper['created_at']))) {
            $out[$id] = true;
        }
    }

    return $out;
}

/**
 * The pages among some that an application changed, as the audit trail has it.
 *
 * @param int[] $ids page.page_id
 * @return array id => true
 */
function ws_keeper_pages_by_apps($ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));

    return ($ids && pg_audit_ready()) ? array_fill_keys(array_map('intval', (array) db_values("SELECT entity_id FROM audit_log
        WHERE entity_type = 'page' AND entity_id IN (" . implode(',', $ids) . ") AND source = 'api'")), true) : array();
}

/**
 * Rows of the site's content list (pg_site_content_open()) as a clean run is
 * told them: those that are inside, without the words a page was drawn with.
 *
 * @param array[] $rows
 * @return array[]
 */
function ws_keeper_site_rows($rows)
{
    $records = ws_keeper_site_texts(array_column($rows, 'form'));
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_whose_words.php');
    $pages = array_column($rows, 'page_id');
    $pages = ws_keeper_pages_by_apps($pages) + array_fill_keys(ws_keeper_words_foreign('page', $pages), true);
    $out = array();

    foreach ($rows as $row) {
        if (($row['kind'] === 'record') ? isset($records[(int) $row['form']]) : !isset($pages[(int) $row['page_id']])) {
            $out[] = array('content' => '', 'keywords' => '') + $row;
        }
    }

    return $out;
}

/**
 * ws_keeper_site_rows() without the descriptions.
 *
 * @param array[] $rows
 * @return array[]
 */
function ws_keeper_site_titles($rows)
{
    return array_map(function ($row) {
        return array('description' => '') + $row;
    }, ws_keeper_site_rows($rows));
}

/**
 * Is a run one whose clean reading is worth keeping: a duty of the keeper that
 * may write something by itself, no words from outside yet, and no person's
 * switch that lets it write after them?
 *
 * @param array $job ws_assist_jobs row
 * @return bool
 */
function ws_keeper_run_clean($job)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');

    if (!ws_keeper_job_is($job)) {
        return false;
    }

    $settings = ws_assist_job_settings($job);

    return in_array('apply', (array) ($settings['areas'] ?? array()), true) && empty($settings['outside_texts']) && !ws_outside_words_read($job);
}

/**
 * Is a call the reading of a home's posts, in a run whose clean reading is
 * worth keeping? Which posts it gives is known only once they are read, so
 * ws_keeper_posts_given() looks at them then, before the assistant has them.
 *
 * @param array  $job  ws_assist_jobs row
 * @param string $name
 * @return bool
 */
function ws_keeper_posts_judged($job, $name)
{
    return ($name === 'read_posts') && ws_keeper_run_clean($job);
}

/**
 * Of some records of forms, those known to be of another hand: given to an
 * account, saved by an application, brought by the importer or a list, sent by a visitor
 * or by somebody with no right to edit them, or written by an assistant that
 * knew words from outside with no person's yes. A record of which nothing is
 * known is the site's own; a later edit by staff does not make one theirs.
 *
 * @param int[] $ids forms.id
 * @return int[]
 */
function ws_keeper_texts_foreign($ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_last_hand.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_app_saves.php');
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $in = implode(',', $ids);
    $out = ws_keeper_texts_marked($ids);
    $records = array_column($ids ? (array) db_items("SELECT f.id, f.page_id, f.submitted_timestamp, f.user_id, f.last_modified_user_id, f.form_editor_user_id, f.ip_address, f.contact_id, f.order_id, f.made_by_order_item_id, f.http_referer, f.tracking_code, p.page_folder
        FROM forms f LEFT JOIN page p ON p.page_id = f.page_id WHERE f.id IN (" . $in . ")") : array(), null, 'id');
    $lists = pg_form_import_spans(array_column($records, 'page_id'));
    // The keeper's own is known by its journal.
    $hand = function ($id, $user) use ($records) {
        return ((int) $user <= 0) || pg_user_id_is_keeper($user) || ws_keeper_words_hand('form', (int) ($records[$id]['page_folder'] ?? 0), array('source' => 'panel', 'user_id' => $user));
    };

    foreach ($records as $id => $record) {
        // Of a visitor who did not sign in, what a form of the site leaves.
        $sent = array_filter(array($record['ip_address'], $record['contact_id'], $record['order_id'], $record['made_by_order_item_id'], $record['http_referer'], $record['tracking_code']));

        if (($sent && ((int) $record['user_id'] <= 0)) || !$hand($id, $record['user_id']) || !$hand($id, $record['last_modified_user_id']) || !$hand($id, $record['form_editor_user_id'])) {
            $out[] = $id;
        }

        // Made while a list was read into the form: the hour after it, which
        // the strict proof adds, is not known to be the list's.
        foreach ($lists[(int) $record['page_id']] ?? array() as $span) {
            if (((int) $record['submitted_timestamp'] >= $span[0]) && ((int) $record['submitted_timestamp'] <= $span[1] - PG_FORM_APP_SAVES_MARGIN)) {
                $out[] = $id;
            }
        }
    }

    foreach (($ids && pg_schema_has('record_revisions', 'source')) ? (array) db_items("SELECT DISTINCT form_id, user_id FROM record_revisions WHERE form_id IN (" . $in . ")") : array() as $saved) {
        if (!$hand((int) $saved['form_id'], $saved['user_id'])) {
            $out[] = $saved['form_id'];
        }
    }

    return array_values(array_unique(array_map('intval', array_merge($out, array_column(ws_keeper_words_unasked(array('record_new', 'form'), $ids), 'record_id')))));
}

/**
 * Of some records of forms, those with a line that names another hand: given
 * to an account, saved by an application, brought by the importer.
 *
 * @param int[] $ids
 * @return array forms.id, one more than once
 */
function ws_keeper_texts_marked($ids)
{
    $in = implode(',', array_map('intval', $ids));

    return ($in === '') ? array() : array_merge(
        pg_audit_ready() ? (array) db_values("SELECT entity_id FROM audit_log WHERE entity_type = 'submitted_form' AND entity_id IN (" . $in . ") AND (action IN ('given', 'saved_by_app') OR source = 'api')") : array(),
        pg_schema_has('record_revisions', 'source') ? (array) db_values("SELECT form_id FROM record_revisions WHERE form_id IN (" . $in . ") AND source = 'api'") : array(),
        pg_schema_has('import_items', 'kind') ? (array) db_values("SELECT item_id FROM import_items WHERE kind = 'record' AND item_id IN (" . $in . ")") : array()
    );
}

/**
 * The posts of a home as a run that may still write by itself is given them:
 * one known to be of another hand by its number, dates and shape, without its
 * title, its fields' words and its address. A second article on its subject is
 * refused as it is written (ws_keeper_twin_refused()).
 *
 * @param array      $answer read_posts
 * @param array|null $read   kind, ids (ws_ai_posts_tool_run())
 * @return array|null null where it is not told which posts they are
 */
function ws_keeper_posts_given($answer, $read)
{
    if (!is_array($read) || !is_array($read['ids'] ?? null)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_whose_words.php');

    return ws_keeper_posts_bare($answer, (($read['kind'] ?? '') === 'page') ? ws_keeper_words_foreign('page', $read['ids']) : ws_keeper_texts_foreign($read['ids']));
}

/**
 * An answer of read_posts with these posts told by their number, dates and
 * shape. Pure.
 *
 * @param array $answer
 * @param int[] $foreign
 * @return array the answer; where any was left out, with a line of it and the numbers (without_words)
 */
function ws_keeper_posts_bare($answer, $foreign)
{
    $left = array();

    foreach (array('posts', 'drafts') as $list) {
        foreach ((array) ($answer[$list] ?? array()) as $at => $post) {
            if (!in_array((int) ($post['id'] ?? 0), $foreign, true)) {
                continue;
            }

            $left[] = (int) $post['id'];
            $post['values'] = array_filter(array_map(function ($value) {
                return is_array($value) ? array_filter(array_intersect_key($value, array_flip(array('characters', 'words', 'paragraphs', 'pictures', 'links', 'lists'))), 'is_int') : array();
            }, (array) ($post['values'] ?? array())));
            $answer[$list][$at] = array_intersect_key($post, array_flip(array('mark', 'kind', 'tag', 'change', 'date', 'id', 'written', 'values')));
        }
    }

    return $left ? array('words_left_out' => WS_KEEPER_WORDS_LEFT_OUT, 'without_words' => array_values(array_unique($left))) + $answer : $answer;
}

/**
 * Is a tool call, by itself a reading from outside, one of the site's own
 * words? A published post is opened; the list of what the site says comes
 * narrowed (ws_keeper_site_rows()); the homes of its posts come without the
 * titles of the posts beside a subject, and a free photo as its number.
 *
 * @param array  $job  ws_assist_jobs row
 * @param string $name
 * @param array  $args by reference
 * @return bool
 */
function ws_keeper_site_read($job, $name, &$args)
{
    $word = function ($key) use ($args) {
        return is_scalar($args[$key] ?? null) ? strtolower(trim((string) $args[$key])) : '';
    };

    if (($name === 'read_record') && ($word('type') === 'form')) {
        $id = (int) $word('id');

        return ws_keeper_run_clean($job) && isset(ws_keeper_site_texts(array($id))[$id]);
    }

    // The keeper is told a photo's number, size and licence (site_keeper_photo.php).
    if ($name === 'find_photos') {
        return pg_user_id_is_keeper($job['actor_id'] ?? 0);
    }

    if (($name !== 'find_post_homes') && (($name !== 'read_site') || ($word('kind') !== 'site_content'))) {
        return false;
    }

    $clean = ws_keeper_run_clean($job);

    if (!$clean) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_after_web.php');
    }

    if (!$clean && (!in_array($name, ws_keeper_after_web_named(), true) || !ws_keeper_after_web_open($job))) {
        return false;
    }

    if ($name === 'find_post_homes') {
        // A second article on a subject is refused as it is written.
        unset($args['about']);

        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_content.php');
    // After a listed source, titles and addresses alone.
    pg_site_content_narrow($clean ? 'ws_keeper_site_rows' : 'ws_keeper_site_titles');

    return true;
}
