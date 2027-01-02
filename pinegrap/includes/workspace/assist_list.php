<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the list a job of the "Complete with an assistant" flow box
 * walks (kind assist, mode list; jobs in assist_jobs.php). The records come
 * from a source of a registry (ws_assist_sources()): each source says its
 * label, the kind of change its records take, how its ids are listed with
 * the filters, after a cursor and up to a limit, and how a record's title
 * and readable fields are read. Filters are rows of their own
 * (ws_assist_filters()), each an SQL condition on a source's id.
 *
 * A run takes the records after the cursor of the box's last finished job
 * in the order of their ids, at most the box's number for one run; what
 * is over that number waits for the next run (left_over), and a run that
 * finds nothing after the cursor begins again at the start. Each record
 * taken is an item, written before the first request; an item whose
 * readable fields hash as they did at the box's last look, when that look
 * ended with nothing to do or with its proposals decided, is skipped with
 * no call to the assistant. The others are handed over one at a time, one
 * request each (ws_assist_job_advance()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

/** Records the editor's Preview names. */
define('WS_ASSIST_PREVIEW_TITLES', 5);

/** Days of "Not looked at for N days": by default, and at most. */
define('WS_ASSIST_LOOK_DAYS_DEFAULT', 30);
define('WS_ASSIST_LOOK_DAYS_MAX', 365);

/** The states of an item that count as a look at its record. */
function ws_assist_look_states()
{
    return array('nothing', 'proposed', 'applied', 'rejected', 'question');
}

/**
 * What "New since the flow was published" reads for a form's records: the
 * flow's first publication (a flow not published yet has no new record) and,
 * where the form has a record page open to everyone, that page's filters and
 * the date field they hold a record back with.
 *
 * @param int $form_page_id
 * @param int $flow_id
 * @param int $now
 * @return array since, join, where, field
 */
function ws_assist_new_facts($form_page_id, $flow_id, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_live_time.php');

    // The first publication, not the last: publishing an edit must not
    // leave out a post that no run reached yet.
    $since = (int) db_value("SELECT MIN(published_at) FROM ws_flow_versions WHERE flow_id = '" . (int) $flow_id . "' AND published_at > 0");
    $page = pg_ap_record_page((int) $form_page_id);
    $filters = $page ? pg_sw_record_view_filters($page['cfg']) : array();
    $clause = pg_sw_record_filter_clause((int) $form_page_id, $filters, 0, true);

    return array(
        'since' => ($since > 0) ? $since : (int) $now,
        'join'  => (string) $clause['join'],
        'where' => (string) $clause['where'],
        'field' => (int) pg_record_published_field_id((int) $form_page_id, $filters),
    );
}

/**
 * The condition that a form's record is on the site and went on it after a
 * moment: sent after it, or held back by its date field until after it.
 * `forms` keeps no moment a record was set live, so one sent before and set
 * live later by its status is not found. Pure.
 *
 * @param array $source form, id
 * @param array $facts  ws_assist_new_facts()
 * @return string
 */
function ws_assist_new_sql($source, $facts)
{
    $since = (int) $facts['since'];
    $fresh = "forms.submitted_timestamp > '" . $since . "'";

    if ((int) $facts['field'] > 0) {
        $fresh .= " OR EXISTS (SELECT 1 FROM form_data WHERE form_data.form_id = forms.id AND form_data.form_field_id = '" . (int) $facts['field'] . "' AND form_data.data > '" . date('Y-m-d H:i:s', $since) . "')";
    }

    return $source['id'] . ' IN (SELECT forms.id FROM forms ' . $facts['join'] . "
        WHERE forms.page_id = '" . (int) $source['form'] . "' AND forms.complete = 1" . $facts['where'] . ' AND (' . $fresh . '))';
}

/**
 * The filters a list may hold, each by its kind: its label, whether it takes
 * a number of days, which sources it fits (fits($source)) and its SQL
 * condition on the source's id (sql($source, $filter, $context), context:
 * flow_id, node_id, now, today, scope). Pure but for the labels.
 *
 * @return array kind => label, days, fits, sql
 */
function ws_assist_filters()
{
    // A look of this box at the record: same flow, box and record.
    $looked = function ($source, $context, $since) {
        return "EXISTS (SELECT 1 FROM ws_assist_items ai WHERE ai.flow_id = '" . (int) $context['flow_id'] . "' AND ai.node_id = '" . e((string) $context['node_id']) . "'
            AND ai.record_type = '" . e((string) $source['type']) . "' AND ai.record_id = " . $source['id'] . "
            AND ai.status IN ('" . implode("', '", ws_assist_look_states()) . "') AND ai.started_at >= " . $since . ")";
    };

    return array(
        // The record's review date (content_review) is today or past.
        'review_due' => array(
            'label' => lang('Review date has come'),
            'days'  => false,
            'fits'  => function ($source) {
                return (string) ($source['review'] ?? '') !== '';
            },
            'sql'   => function ($source, $filter, $context) {
                return "EXISTS (SELECT 1 FROM content_review cr WHERE cr.item_kind = '" . e((string) $source['review']) . "' AND cr.item_id = " . $source['id'] . "
                    AND cr.review_on IS NOT NULL AND cr.review_on <= '" . e((string) $context['today']) . "')";
            },
        ),
        // No look of this box at the record in the last N days.
        'not_looked' => array(
            'label' => lang('Not looked at for N days'),
            'days'  => true,
            'fits'  => function ($source) {
                return true;
            },
            'sql'   => function ($source, $filter, $context) use ($looked) {
                return 'NOT ' . $looked($source, $context, "'" . ((int) $context['now'] - (int) $filter['days'] * 86400) . "'");
            },
        ),
        // The record was written after the box's last look at it, or was
        // never looked at: no look started at or after its last change.
        'changed' => array(
            'label' => lang('Changed since the last look'),
            'days'  => false,
            'fits'  => function ($source) {
                return (string) ($source['changed'] ?? '') !== '';
            },
            'sql'   => function ($source, $filter, $context) use ($looked) {
                return 'NOT ' . $looked($source, $context, 'COALESCE(' . $source['changed'] . ', 0)');
            },
        ),
        // The record went on the site after the flow was published, and the
        // box never looked at it: neither the archive nor an edited record.
        'new' => array(
            'label' => lang('New since the flow was published'),
            'days'  => false,
            'fits'  => function ($source) {
                return (int) ($source['form'] ?? 0) > 0;
            },
            'sql'   => function ($source, $filter, $context) use ($looked) {
                return 'NOT ' . $looked($source, $context, '0') . ' AND '
                    . ws_assist_new_sql($source, ws_assist_new_facts((int) $source['form'], (int) $context['flow_id'], (int) $context['now']));
            },
        ),
        // Some text of the record has no translation in one of the chosen
        // languages (every target language when none is chosen), of those
        // the box's narrowing lets the job write.
        'translation_missing' => array(
            'label'     => lang('Translation missing'),
            'days'      => false,
            'languages' => true,
            'fits'      => function ($source) {
                return (string) ($source['translation'] ?? '') !== '';
            },
            'sql'       => function ($source, $filter, $context) {
                $codes = ws_assist_tr_filter_codes(ws_assist_tr_languages(), (array) ($filter['languages'] ?? array()), (array) ($context['scope'] ?? array()));

                return ws_assist_tr_missing_sql($source, $codes);
            },
        ),
        // "Unanswered", "Waiting for approval", "Asked for at least N
        // times" of the site upkeep sources (assist_upkeep.php).
    ) + ws_assist_up_filters();
}

/**
 * A filter's words on its chip: its label, the days filled in. Pure but for
 * lang().
 *
 * @param array $filter kind, days
 * @return string
 */
function ws_assist_filter_label($filter)
{
    if ((string) $filter['kind'] === 'not_looked') {
        return lang(array('string' => 'Not looked at for {var:1} day{suffix:1}', 'vars' => (int) $filter['days'], 'suffix' => ((int) $filter['days'] === 1) ? '' : 's'));
    }

    if ((string) $filter['kind'] === 'asked') {
        return lang(array('string' => 'Asked for at least {var:1} times', 'vars' => ws_assist_up_times($filter['times'] ?? null)));
    }

    if (((string) $filter['kind'] === 'translation_missing') && !empty($filter['languages'])) {
        return lang('Translation missing') . ' · ' . strtoupper(implode(', ', (array) $filter['languages']));
    }

    $filters = ws_assist_filters();

    return isset($filters[$filter['kind']]) ? (string) $filters[$filter['kind']]['label'] : (string) $filter['kind'];
}

/**
 * The filters as a box keeps them: each kind once, a known kind only, the
 * days of "Not looked at" between 1 and WS_ASSIST_LOOK_DAYS_MAX. An item of
 * another shape is left out. Pure.
 *
 * @param mixed $filters
 * @return array[] kind, days
 */
function ws_assist_filters_normalize($filters)
{
    $kinds = array('review_due', 'not_looked', 'changed', 'new', 'translation_missing', 'unanswered', 'awaiting', 'asked');
    $out = array();

    foreach ((is_array($filters) ? $filters : array()) as $filter) {
        $kind = is_array($filter) && is_string($filter['kind'] ?? null) ? $filter['kind'] : '';

        if (!in_array($kind, $kinds, true) || in_array($kind, array_column($out, 'kind'), true)) {
            continue;
        }

        $days = $filter['days'] ?? null;
        $days = ($kind !== 'not_looked') ? 0
            : ((is_bool($days) || !is_numeric($days)) ? WS_ASSIST_LOOK_DAYS_DEFAULT : max(1, min(WS_ASSIST_LOOK_DAYS_MAX, (int) $days)));
        $item = array('kind' => $kind, 'days' => $days);

        // "Asked for at least N times" keeps its N.
        if ($kind === 'asked') {
            $item['times'] = ws_assist_up_times($filter['times'] ?? null);
        }

        // "Translation missing" keeps its languages, codes in lower case.
        if ($kind === 'translation_missing') {
            $item['languages'] = array();

            foreach ((is_array($filter['languages'] ?? null) ? $filter['languages'] : array()) as $code) {
                $code = (is_string($code) && preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/i', $code)) ? strtolower($code) : '';

                if (($code !== '') && !in_array($code, $item['languages'], true) && (count($item['languages']) < WS_ASSIST_SCOPE_LANGUAGES_MAX)) {
                    $item['languages'][] = $code;
                }
            }
        }

        $out[] = $item;
    }

    return $out;
}

/**
 * A source's key as a box keeps it: a word, with a number for a source of
 * many (form:12); '' for anything else. Pure.
 *
 * @param mixed $key
 * @return string
 */
function ws_assist_source_key($key)
{
    $key = is_string($key) ? trim($key) : '';

    return preg_match('/^[a-z][a-z_]{0,30}(:[1-9][0-9]{0,9})?$/', $key) ? $key : '';
}

/**
 * A source of records listed by SQL: the row of the registry with its ways
 * to list, count, title and read its records. Later sources (products,
 * comments) are made the same way.
 *
 * @param array $row key, label, kind (its words beside the label), type (a
 *                   kind of ws_change_types()), review (content_review's
 *                   item_kind, '' none), table, id (qualified id column),
 *                   where (SQL), changed (its last write's time column, ''
 *                   none)
 * @return array the row with ids($conditions, $after, $limit),
 *               count($conditions, $after), title($actor, $id),
 *               fields($actor, $id)
 */
function ws_assist_source_sql($row)
{
    $where = function ($conditions, $after) use ($row) {
        return '(' . $row['where'] . ') AND ' . $row['id'] . " > '" . (int) $after . "'" . (empty($conditions) ? '' : ' AND ' . implode(' AND ', $conditions));
    };

    $row['ids'] = function ($conditions, $after, $limit) use ($row, $where) {
        return array_map('intval', (array) db_values("SELECT " . $row['id'] . " FROM " . $row['table'] . " WHERE " . $where($conditions, $after)
            . " ORDER BY " . $row['id'] . " LIMIT " . max(1, (int) $limit)));
    };
    $row['count'] = function ($conditions, $after) use ($row, $where) {
        return (int) db_value("SELECT COUNT(*) FROM " . $row['table'] . " WHERE " . $where($conditions, $after));
    };
    $row['title'] = function ($actor, $id) use ($row) {
        $ref = ws_assist_record_ref($actor, (string) $row['type'], (int) $id);

        return $ref ? (string) $ref['label'] : '#' . (int) $id;
    };
    $row['fields'] = function ($actor, $id) use ($row) {
        $present = ws_ai_record_present($actor, (string) $row['type'], (int) $id);

        return empty($present['error']) ? (array) ($present['fields'] ?? array()) : null;
    };

    return $row;
}

/**
 * The sources a person may walk: each custom form whose records they read
 * (a blog is one), its records kept as submitted forms, and the pages in
 * the folders they may edit, the Recycle Bin left out.
 *
 * @param array $actor
 * @return array key => ws_assist_source_sql() row
 */
function ws_assist_sources($actor)
{
    $readable = $actor ? ws_ref_types($actor) : array();
    $bin = function_exists('pg_recycle_bin_folder_ids') ? array_map('intval', pg_recycle_bin_folder_ids()) : array();
    $review = function_exists('pg_content_review_ready') && pg_content_review_ready();
    $translates = (ws_assist_tr_languages() !== array());
    $out = array();

    if (isset($readable['form'])) {
        $collection = pg_schema_has('custom_form_pages', 'collection');
        $forms = (array) db_items("SELECT c.page_id, c.form_name, p.page_name, p.page_folder" . ($collection ? ', c.collection' : '') . "
            FROM custom_form_pages c JOIN page p ON p.page_id = c.page_id ORDER BY c.form_name, c.page_id");
        $judged = pg_page_draft_judged_folders();

        foreach ($forms as $form) {
            if (in_array((int) $form['page_folder'], $bin, true) || !ws_viewer_folder_open($actor, $judged[(int) $form['page_id']] ?? $form['page_folder'])) {
                continue;
            }

            $is_collection = !empty($form['collection']);
            $key = 'form:' . (int) $form['page_id'];
            $out[$key] = ws_assist_source_sql(array(
                'key'     => $key,
                'label'   => ((string) $form['form_name'] !== '') ? (string) $form['form_name'] : (string) $form['page_name'],
                'kind'    => $is_collection ? lang('collection') : lang('form'),
                'type'    => 'form',
                'form'    => (int) $form['page_id'],
                'collection' => $is_collection,
                // Content review dates are kept for the records of a collection.
                'review'  => ($review && $is_collection) ? 'record' : '',
                'table'   => 'forms',
                'id'      => 'forms.id',
                'where'   => "forms.page_id = '" . (int) $form['page_id'] . "'",
                'changed' => 'forms.last_modified_timestamp',
                // Its records' texts in the translation store.
                'translation' => $translates ? 'record' : '',
            ));
        }
    }

    $folders = array();

    if (isset($readable['page'])) {
        foreach ((array) db_values('SELECT folder_id FROM folder') as $folder) {
            if (!in_array((int) $folder, $bin, true) && ws_viewer_folder_open($actor, $folder)) {
                $folders[] = (int) $folder;
            }
        }

        $out['page'] = ws_assist_source_sql(array(
            'key'     => 'page',
            'label'   => lang('Pages'),
            'kind'    => lang('page'),
            'type'    => 'page',
            'review'  => $review ? 'page' : '',
            'table'   => 'page',
            'id'      => 'page.page_id',
            'where'   => pg_page_judged_folder_sql($folders),
            'changed' => 'page.page_timestamp',
            'translation' => $translates ? 'page' : '',
        ));

        // Comments, pages with SEO problems and addresses not found, under
        // "Site upkeep" (assist_upkeep.php).
        $out += ws_assist_up_sources($actor, $folders);
    }

    return $out;
}

/**
 * What the canvas offers for the list of a box: the sources and the
 * filters, each source with the filters that fit it, a source of a group
 * with its count. Pure but for the labels and the counts.
 *
 * @param array $sources ws_assist_sources()
 * @return array sources (key, label, kind, filters, group, count, help), filters (kind, label, days, languages)
 */
function ws_assist_list_offer($sources)
{
    $filters = ws_assist_filters();
    $out = array('sources' => array(), 'filters' => array());

    foreach ($sources as $source) {
        $fit = array();

        foreach ($filters as $kind => $filter) {
            if ($filter['fits']($source)) {
                $fit[] = $kind;
            }
        }

        $row = array('key' => (string) $source['key'], 'label' => (string) $source['label'], 'kind' => (string) $source['kind'], 'filters' => $fit);

        // A source of a group ("Site upkeep") is drawn under it with its count.
        if ((string) ($source['group'] ?? '') !== '') {
            $row['group'] = (string) $source['group'];
            $row['count'] = (int) $source['count'](array(), 0);
            $row['help'] = (string) ($source['help'] ?? '');
        }

        $out['sources'][] = $row;
    }

    foreach ($filters as $kind => $filter) {
        // "Translation missing" carries the languages its chips offer.
        $out['filters'][] = array('kind' => $kind, 'label' => (string) $filter['label'], 'days' => (bool) $filter['days'], 'languages' => !empty($filter['languages']) ? ws_assist_tr_languages_offered() : array());
    }

    return $out;
}

/**
 * Why a list cannot be walked with these settings, '' when it can: no
 * source, a source that is gone or the person may not read, a filter that
 * does not fit the source. Pure but for lang().
 *
 * @param array $config  ws_step_assist_normalize()
 * @param array $sources ws_assist_sources() of the person
 * @return string
 */
function ws_assist_list_refusal($config, $sources)
{
    if ((string) $config['mode'] !== 'list') {
        return '';
    }

    if ((string) $config['source'] === '') {
        return lang('Choose the records the box goes through.');
    }

    $source = $sources[$config['source']] ?? null;

    if (!$source) {
        return lang('The records the box goes through are gone, or you may not read them.');
    }

    $filters = ws_assist_filters();

    foreach ($config['filters'] as $filter) {
        if (!isset($filters[$filter['kind']]) || !$filters[$filter['kind']]['fits']($source)) {
            return lang(array('string' => 'The filter "{var:1}" does not fit {var:2}.', 'vars' => array(ws_assist_filter_label($filter), (string) $source['label'])));
        }
    }

    return '';
}

/**
 * The SQL conditions of a list's filters on its source. Pure.
 *
 * @param array   $source
 * @param array[] $filters ws_assist_filters_normalize()
 * @param array   $context flow_id, node_id, now, today, scope
 * @return string[]
 */
function ws_assist_filter_conditions($source, $filters, $context)
{
    $known = ws_assist_filters();
    $out = array();

    foreach ((array) $filters as $filter) {
        if (isset($known[$filter['kind']]) && $known[$filter['kind']]['fits']($source)) {
            $out[] = $known[$filter['kind']]['sql']($source, $filter, $context);
        }
    }

    return $out;
}

/**
 * The records a run takes: the first $per_run after the cursor, by id, and
 * how many more wait after them; with none after the cursor, from the start
 * again. Pure but for the source's own calls.
 *
 * @param array    $source     ids() and count() of ws_assist_source_sql()
 * @param string[] $conditions
 * @param int      $after      the cursor, 0 for the start
 * @param int      $per_run
 * @return array ids, after (the cursor used), left_over, again (began at the start again)
 */
function ws_assist_list_pick($source, $conditions, $after, $per_run)
{
    $after = max(0, (int) $after);
    $count = (int) $source['count']($conditions, $after);
    $again = false;

    if (($count === 0) && ($after > 0)) {
        $after = 0;
        $again = true;
        $count = (int) $source['count']($conditions, 0);
    }

    $ids = ($count > 0) ? array_slice(array_values((array) $source['ids']($conditions, $after, $per_run)), 0, max(1, (int) $per_run)) : array();

    return array('ids' => $ids, 'after' => $after, 'left_over' => max(0, $count - count($ids)), 'again' => $again);
}

/**
 * Where the next run starts: after the last record of the job before it
 * reached, so records it did not reach are taken again. Its cursor, when it
 * kept one, else the start. Pure.
 *
 * @param bool       $resume "Continue where it left off"
 * @param array|null $last   the box's last finished job (cursor_to)
 * @return int
 */
function ws_assist_list_after($resume, $last)
{
    return ($resume && is_array($last)) ? max(0, (int) $last['cursor_to']) : 0;
}

/**
 * The cursor a job ends with: the record of the last item, in order, that
 * was finished before the first one left or not reached; the cursor it
 * started after when the first was not reached. Pure.
 *
 * @param int     $after the cursor the job started after
 * @param array[] $items position order: record_id, status
 * @return int
 */
function ws_assist_list_cursor_end($after, $items)
{
    $cursor = (int) $after;

    foreach ((array) $items as $item) {
        if (in_array((string) $item['status'], array('queued', 'running', 'left'), true)) {
            break;
        }

        $cursor = (int) $item['record_id'];
    }

    return $cursor;
}

/**
 * A record's readable fields as text, a line each, the way the assistant
 * reads them and its hash is taken. A yes/no field reads true or false, as a
 * change of it is written: a false cast to text would be an empty value. Pure.
 *
 * @param array $fields name => value
 * @return string
 */
function ws_assist_fields_text($fields)
{
    $lines = array();

    foreach ((array) $fields as $name => $value) {
        $value = is_bool($value) ? ($value ? 'true' : 'false') : $value;
        $value = is_scalar($value) || ($value === null) ? (string) $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $lines[] = $name . ': ' . str_replace(array("\r\n", "\r"), "\n", $value);
    }

    return implode("\n", $lines);
}

/**
 * The hash of a record's readable fields. Pure.
 *
 * @param array $fields
 * @return string 40 hex characters
 */
function ws_assist_content_hash($fields)
{
    return sha1(ws_assist_fields_text($fields));
}

/**
 * Whether an item is skipped with no call to the assistant: "Skip a record
 * that has not changed" is on, the box looked at the record before and that
 * look ended with nothing to do, applied or rejected, and the fields hash
 * as they did then. Pure.
 *
 * @param bool       $skip_same
 * @param string     $hash
 * @param array|null $last the box's last look at the record (status, content_hash)
 * @return bool
 */
function ws_assist_skip_verdict($skip_same, $hash, $last)
{
    return $skip_same && is_array($last) && ((string) $last['content_hash'] !== '') && hash_equals((string) $last['content_hash'], (string) $hash)
        && in_array((string) $last['status'], array('nothing', 'applied', 'rejected'), true);
}

/**
 * What a list job does next. Pure.
 *
 * @param int  $queued      items not yet handed over
 * @param bool $stopped     a person, a limit or the tokens stopped it
 * @param int  $elapsed     seconds since the job started, or it was worked on
 * @param int  $time        seconds it may work
 * @param int  $proposed    changes it proposed so far
 * @param int  $changes_max the box's "Most changes", less what the site's
 *                          day has left
 * @param int  $spent       tokens the job has spent
 * @param int  $budget      its token budget, 0 for none
 * @return string next | end | time | changes | budget
 */
function ws_assist_advance_verdict($queued, $stopped, $elapsed, $time, $proposed, $changes_max, $spent = 0, $budget = 0)
{
    if (((int) $queued <= 0) || $stopped) {
        return 'end';
    }

    if ((int) $elapsed >= (int) $time) {
        return 'time';
    }

    if ((int) $proposed >= (int) $changes_max) {
        return 'changes';
    }

    return (((int) $budget > 0) && ((int) $spent >= (int) $budget)) ? 'budget' : 'next';
}

/**
 * Whether a list job failed: it handed records over and every one of them
 * failed. Skipped records and those left for the next run are not counted.
 * Pure.
 *
 * @param array[] $items status
 * @return bool
 */
function ws_assist_list_failed($items)
{
    $reached = 0;
    $failed = 0;

    foreach ((array) $items as $item) {
        if (!in_array((string) $item['status'], array('skipped', 'left', 'queued'), true)) {
            $reached++;
            $failed += ((string) $item['status'] === 'failed') ? 1 : 0;
        }
    }

    return ($reached > 0) && ($failed === $reached);
}

/**
 * The record of one turn of a list job, as the assistant reads it: which
 * record, then its fields as data. Pure but for the data block.
 *
 * @param array  $item   record_type, record_id, title
 * @param string $fields ws_assist_fields_text()
 * @return string
 */
function ws_assist_record_brief($item, $fields)
{
    return implode("\n", array(
        'This turn is about one record of the list: <#' . $item['record_type'] . ':' . (int) $item['record_id'] . '> "' . str_replace('"', '\'', (string) $item['title']) . '". Its fields as they are now:',
        pg_ai_data_block('record', $fields),
    ));
}

/**
 * The box's last finished job, for its cursor.
 *
 * @param int    $flow_id
 * @param string $node_id
 * @param int    $before  this job, left out
 * @return array|null
 */
function ws_assist_list_last_job($flow_id, $node_id, $before)
{
    $row = db_item("SELECT id, cursor_to FROM ws_assist_jobs WHERE flow_id = '" . (int) $flow_id . "' AND node_id = '" . e((string) $node_id) . "'
        AND mode = 'list' AND status IN ('done', 'stopped', 'failed') AND id < '" . (int) $before . "' ORDER BY id DESC LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * The box's last look at a record: its item's state and hash.
 *
 * @param int    $flow_id
 * @param string $node_id
 * @param string $type
 * @param int    $record_id
 * @param int    $before   this job, left out
 * @return array|null status, content_hash
 */
function ws_assist_last_look($flow_id, $node_id, $type, $record_id, $before)
{
    $row = db_item("SELECT status, content_hash FROM ws_assist_items WHERE flow_id = '" . (int) $flow_id . "' AND node_id = '" . e((string) $node_id) . "'
        AND record_type = '" . e((string) $type) . "' AND record_id = '" . (int) $record_id . "' AND job_id < '" . (int) $before . "'
        AND status IN ('" . implode("', '", ws_assist_look_states()) . "') ORDER BY id DESC LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * The records a box's list would take now, for the editor's Preview and
 * for a run: the source, the filters' conditions and the pick.
 *
 * @param array  $actor
 * @param array  $config  ws_step_assist_normalize()
 * @param int    $flow_id
 * @param string $node_id
 * @param int    $job_id  the job starting, 0 for a preview
 * @param int    $limit   records to take
 * @return array ok, error, source, conditions, pick
 */
function ws_assist_list_take($actor, $config, $flow_id, $node_id, $job_id, $limit)
{
    $sources = ws_assist_sources($actor);
    $refusal = ws_assist_list_refusal($config, $sources);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'source' => null, 'conditions' => array(), 'pick' => null);
    }

    $source = $sources[$config['source']];
    $context = array(
        'flow_id' => (int) $flow_id,
        'node_id' => (string) $node_id,
        'now'     => time(),
        'today'   => function_exists('pg_content_review_today') ? pg_content_review_today() : date('Y-m-d'),
        // The narrowing of the box's areas (translations: its languages).
        'scope'   => (array) ($config['scope'] ?? array()),
    );
    // A box tried again takes the records of its failed job (list_after).
    $after = isset($config['list_after']) ? (int) $config['list_after'] : ws_assist_list_after($config['resume'], ws_assist_list_last_job($flow_id, $node_id, ($job_id > 0) ? $job_id : PHP_INT_MAX));
    $conditions = ws_assist_filter_conditions($source, $config['filters'], $context);
    $pick = ws_assist_list_pick($source, $conditions, $after, $limit);

    return array('ok' => true, 'error' => '', 'source' => $source, 'conditions' => $conditions, 'pick' => $pick);
}

/**
 * The editor's Preview: how many records the list holds now, from the
 * start, and the titles of the first five a run would take. No assistant
 * is asked.
 *
 * @param array  $viewer
 * @param int    $flow_id
 * @param string $node_id
 * @param array  $config
 * @return array ok, error, count, titles
 */
function ws_assist_list_preview($viewer, $flow_id, $node_id, $config)
{
    $config = ws_step_assist_normalize(array('mode' => 'list') + (array) $config);
    $take = ws_assist_list_take($viewer, $config, $flow_id, $node_id, 0, min(WS_ASSIST_PREVIEW_TITLES, (int) $config['per_run']));

    if (!$take['ok']) {
        return array('ok' => false, 'error' => $take['error'], 'count' => 0, 'titles' => array());
    }

    $titles = array();

    foreach ($take['pick']['ids'] as $id) {
        $titles[] = $take['source']['title']($viewer, $id);
    }

    // The whole list from the start, whatever the cursor.
    $count = (int) $take['source']['count']($take['conditions'], 0);

    return array('ok' => true, 'error' => '', 'count' => max(0, $count), 'titles' => $titles);
}

/**
 * Writes a list job's items: each record taken is an item, queued, or
 * skipped when it has not changed since the box's last look; the job's
 * started line names the source and what it took. ws_assist_job_advance()
 * then hands the first over. An empty list ends the job on nothing to do
 * with no call to the assistant.
 *
 * @param array $job  ws_assist_jobs, running
 * @param array $actor
 * @param array $config
 * @return string empty (settled now) | failed (with the reason in error) | started
 */
function ws_assist_list_start($job, $actor, $config)
{
    $listed = ws_assist_sources($actor)[$config['source']] ?? null;

    if ($listed) {
        ws_assist_tr_collect($listed, $config['filters']);
    }

    $take = ws_assist_list_take($actor, $config, (int) $job['flow_id'], (string) $job['node_id'], (int) $job['id'], (int) $config['per_run']);

    if (!$take['ok']) {
        db_q("UPDATE ws_assist_jobs SET status = 'failed', outcome = 'failed', error = ?, finished_at = ?, updated_at = ? WHERE id = ?",
            array(mb_substr($take['error'], 0, 255), time(), time(), (int) $job['id']));
        ws_assist_log((int) $job['id'], 'failed', array('error' => mb_substr($take['error'], 0, 255)));

        return 'failed';
    }

    $source = $take['source'];
    $pick = $take['pick'];
    $now = time();
    $position = 0;

    ws_assist_log((int) $job['id'], 'started', array('assistant' => (string) $config['assistant'], 'mode' => 'list', 'source' => (string) $source['key'],
        'taken' => count($pick['ids']), 'left_over' => (int) $pick['left_over'], 'again' => $pick['again'],
        'preset' => ws_assist_preset_of(ws_assist_job_settings($job)['areas'], (string) ws_assist_site_settings()['ceiling'])));

    foreach ($pick['ids'] as $id) {
        $fields = $source['fields']($actor, $id);

        // A record gone or out of reach since it was listed is not taken.
        if ($fields === null) {
            continue;
        }

        $hash = ws_assist_content_hash($fields);
        $skip = ws_assist_skip_verdict($config['skip_same'], $hash, ws_assist_last_look((int) $job['flow_id'], (string) $job['node_id'], (string) $source['type'], $id, (int) $job['id']));
        $title = $source['title']($actor, $id);

        db_q("INSERT INTO ws_assist_items (job_id, flow_id, node_id, position, record_type, record_id, title, status, content_hash, started_at, finished_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            array((int) $job['id'], (int) $job['flow_id'], (string) $job['node_id'], ++$position, (string) $source['type'], (int) $id,
                mb_substr((string) $title, 0, 255), $skip ? 'skipped' : 'queued', $hash, $now, $skip ? $now : 0));

        if ($skip) {
            ws_assist_log((int) $job['id'], 'skipped', array('record_type' => (string) $source['type'], 'record_id' => (int) $id, 'title' => (string) $title), (int) mysqli_insert_id(db::$con));
        }
    }

    db_q("UPDATE ws_assist_jobs SET cursor_from = ?, cursor_to = ?, left_over = ?, updated_at = ? WHERE id = ?",
        array(empty($pick['ids']) ? (int) $pick['after'] : (int) $pick['ids'][0], (int) $pick['after'], min(65535, (int) $pick['left_over']), $now, (int) $job['id']));

    if ($position === 0) {
        db_q("UPDATE ws_assist_jobs SET status = 'done', outcome = 'nothing', finished_at = ?, updated_at = ? WHERE id = ?", array($now, $now, (int) $job['id']));
        ws_assist_log((int) $job['id'], 'ended', array('outcome' => 'nothing', 'empty' => true));

        return 'empty';
    }

    return 'started';
}

/**
 * Moves a list job on once its request has ended: the next record, or a
 * limit stops it (the time since it started, the changes it may propose),
 * or the end of the list settles it.
 *
 * @param int $job_id
 * @return bool whether the box settled now
 */
function ws_assist_job_advance($job_id)
{
    $job = ws_assist_job($job_id);

    if (!$job || ((string) $job['status'] !== 'running')) {
        return false;
    }

    if (ws_assist_job_at_work($job['id'])) {
        return false;
    }

    $config = json_decode((string) $job['config'], true);
    $config = is_array($config) ? $config : array();
    $queued = (int) db_value("SELECT COUNT(*) FROM ws_assist_items WHERE job_id = '" . (int) $job['id'] . "' AND status = 'queued'");
    $stopped = in_array('stopped', array_column(ws_assist_log_lines((string) $job['log']), 'kind'), true);
    $proposed = ws_assist_proposed_count((int) $job['id']);
    // Of an assistant whose calls the site makes the time at work counts, not
    // the wait between two ticks of the general job.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_carry.php');
    $elapsed = ws_assist_time_used($job, $config, time());
    $verdict = ws_assist_advance_verdict($queued, $stopped, $elapsed, (int) ($config['time'] ?? WS_ASSIST_TIME),
        $proposed, ws_assist_changes_cap((int) ($config['changes_max'] ?? WS_ASSIST_CHANGES_DEFAULT), $proposed),
        (int) $job['tokens_in'] + (int) $job['tokens_out'], (int) ($config['token_budget'] ?? 0));

    // Pinegrap AI's jobs stop between records once the flows used the
    // site's share of its day.
    if (($verdict === 'next') && ((string) $job['assistant'] === 'ai') && !pg_user_id_is_keeper($job['actor_id']) && ws_assist_site_ai_spent()) {
        $verdict = 'tokens';
    }

    if (in_array($verdict, array('time', 'changes', 'budget', 'tokens'), true)) {
        ws_assist_job_stop($job, $verdict);
        return ws_assist_job_settle((int) $job['id']);
    }

    if ($verdict === 'end') {
        // Stopped with records still queued (the time ran out on a request):
        // they wait for the next run.
        if ($queued > 0) {
            db("UPDATE ws_assist_items SET status = 'left' WHERE job_id = '" . (int) $job['id'] . "' AND status = 'queued'");
        }

        return ws_assist_job_settle((int) $job['id']);
    }

    $item = db_item("SELECT * FROM ws_assist_items WHERE job_id = '" . (int) $job['id'] . "' AND status = 'queued' ORDER BY position LIMIT 1");

    // The item is claimed before its request is written: a decision and
    // the assistant's answer moving the job at the same moment would else
    // both hand the same record over. In the finish of an answer the claim
    // and the request stand together, so a cut one is not handed over twice.
    $together = is_array($item) && ws_assist_finishing();

    if ($together) {
        db("START TRANSACTION");
    }

    if (is_array($item)) {
        db("UPDATE ws_assist_items SET status = 'running', started_at = '" . time() . "' WHERE id = '" . (int) $item['id'] . "' AND status = 'queued'");

        if ((int) mysqli_affected_rows(db::$con) !== 1) {
            if ($together) {
                db("ROLLBACK");
            }

            return false;
        }
    }

    $request_id = is_array($item) ? ws_assist_request_add($job, $config) : 0;

    if ($request_id <= 0) {
        if (is_array($item)) {
            db("UPDATE ws_assist_items SET status = 'failed', note = '" . e(lang('The job could not be started.')) . "', finished_at = '" . time() . "' WHERE id = '" . (int) $item['id'] . "'");
        }

        if ($together) {
            db("COMMIT");
        }

        return ws_assist_job_settle((int) $job['id']);
    }

    db("UPDATE ws_assist_items SET request_id = '" . $request_id . "' WHERE id = '" . (int) $item['id'] . "'");

    if ($together) {
        db("COMMIT");
    }

    ws_assist_card_touch((int) $job['id'], true);
    ws_assist_kick_later();

    return false;
}

/**
 * Stops a job with records left: the items not yet handed over are left
 * for the next run and the job ends once the record in hand is done, what
 * was done kept. A person's Stop, the time, the change limit or the token
 * counter calls it.
 *
 * @param array  $job
 * @param string $why person | time | changes | budget | tokens
 * @param int    $by  the person who stopped it, 0 for none
 * @return int the items left
 */
function ws_assist_job_stop($job, $why, $by = 0)
{
    if (!in_array((string) $job['status'], array('queued', 'running'), true)) {
        return 0;
    }

    db("UPDATE ws_assist_items SET status = 'left' WHERE job_id = '" . (int) $job['id'] . "' AND status = 'queued'");
    $left = (int) mysqli_affected_rows(db::$con);

    // A request still waiting for the assistant is nothing in hand: it is
    // cancelled, so a Stop ends the job now rather than after the queue.
    $left += ws_assist_requests_cancel((int) $job['id']);
    ws_assist_log((int) $job['id'], 'stopped', array('why' => (string) $why, 'left' => $left) + (((int) $by > 0) ? array('by' => (int) $by) : array()));

    return $left;
}

/**
 * The item a request of a list job hands over, null for one job.
 *
 * @param array $row ws_ai_requests
 * @return array|null
 */
function ws_assist_request_item($row)
{
    $item = db_item("SELECT * FROM ws_assist_items WHERE job_id = '" . (int) $row['assist_job_id'] . "' AND request_id = '" . (int) $row['id'] . "' LIMIT 1");

    return is_array($item) ? $item : null;
}

/**
 * An item's request ended: its state (a question stays), its note.
 *
 * @param array  $item
 * @param string $status nothing | failed | left
 * @param string $note
 */
function ws_assist_item_done($item, $status, $note)
{
    db_q("UPDATE ws_assist_items SET status = IF(status IN ('question', 'proposed'), status, ?), note = ?, finished_at = ? WHERE id = ?",
        array((string) $status, mb_substr((string) $note, 0, 500), time(), (int) $item['id']));
}
