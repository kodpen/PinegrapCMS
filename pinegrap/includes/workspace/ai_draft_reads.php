<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: an assistant reads what is not on the site or not sent yet, for
 * the person who asked and inside their own rights:
 *
 * - "drafts" on read_posts, read_site and read_module: the drafted,
 *   scheduled and unsent records, each with a mark;
 * - the content changes that wait for approval, for the editor who made one
 *   and for whoever decides them, beside the pages and never as a page's
 *   content;
 * - the Studio's proposals of a talk, by their handle s<id> (ai_cards.php).
 *
 * The right is the one the record's panel screen asks, and it is asked at
 * each read with the asker's account. A record that is not there and one the
 * asker may not open are answered with the same words. Only the person's own
 * windows are given the word; a channel reads what it read without it.
 *
 * Loaded by the readers when they need it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** What a read says when it has no draft to give, whatever the reason. */
define('WS_AI_DRAFT_READS_NONE', 'There is no draft here that the person who asked may open.');

/** What a read says to the word "drafts" outside the person's own windows. */
define('WS_AI_DRAFT_READS_ELSEWHERE', 'Drafts are read only in the person\'s own talk with you; this is the read without them.');

/** The drafts told beside a list, at most. */
define('WS_AI_DRAFT_READS_MAX', 10);

/** A waiting change's value is cut to this many characters. */
define('WS_AI_DRAFT_READS_VALUE_MAX', 300);

/* ---------------------------------------------------------------------------
   Where the word "drafts" is there
   ------------------------------------------------------------------------ */

/**
 * Whether a window is the asker's own: their talk, a canvas of it or the
 * Studio. Pure.
 *
 * @param string     $kind    ws_assistant_window_of()
 * @param array      $row     ws_ai_requests row
 * @param array|null $channel ws_channel()
 * @return bool
 */
function ws_ai_draft_reads_window_of($kind, $row, $channel)
{
    $person = (int) ($row['requested_by'] ?? 0);

    return in_array($kind, array('talk', 'canvas', 'studio'), true) && ($person > 0)
        && is_array($channel) && ((int) ($channel['created_by'] ?? 0) === $person);
}

/**
 * ws_ai_draft_reads_window_of() of a stored request.
 *
 * @param array $row
 * @return bool
 */
function ws_ai_draft_reads_window($row)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_windows.php');

    return ws_ai_draft_reads_window_of(ws_assistant_window_of($row), $row, ws_channel((int) ($row['channel_id'] ?? 0)));
}

/**
 * Whether a tool call asks for drafts too, in a window that gives them.
 *
 * @param array $row
 * @param array $args
 * @return bool
 */
function ws_ai_draft_reads_asked($row, $args)
{
    return !empty($args['drafts']) && ($args['drafts'] !== 'false') && ws_ai_draft_reads_window($row);
}

/**
 * The reading tools with the word "drafts" added. Pure.
 *
 * @param array[] $tools in the chat API's function format
 * @return array[]
 */
function ws_ai_draft_reads_added($tools)
{
    foreach ($tools as $i => $tool) {
        if (in_array($tool['function']['name'] ?? '', array('read_posts', 'read_site', 'read_module'), true)) {
            $tools[$i]['function']['parameters']['properties'] = (object) ((array) $tool['function']['parameters']['properties'] + array(
                'drafts' => array('type' => 'boolean', 'description' => 'True: also what is drafted, scheduled, unsent or waiting for approval and the person may open, each with a mark. Never tell it as live.'),
            ));
        }
    }

    return $tools;
}

/**
 * ws_ai_tools()'s list for a request: with the word in the asker's own
 * windows, as it is elsewhere.
 *
 * @param array[] $tools
 * @param array   $row
 * @return array[]
 */
function ws_ai_draft_reads_told($tools, $row)
{
    return ws_ai_draft_reads_window($row) ? ws_ai_draft_reads_added($tools) : $tools;
}

/* ---------------------------------------------------------------------------
   The mark of a row
   ------------------------------------------------------------------------ */

/**
 * A record's mark: Draft, Scheduled, Not sent, Waiting for approval, or ''
 * for one that is live, sent or closed. Pure.
 *
 * @param string $key the kind read_site or read_module reads it by
 * @param array  $row as its route gives it
 * @param int    $now
 * @return string
 */
function ws_ai_draft_reads_mark($key, $row, $now)
{
    $status = is_scalar($row['status'] ?? null) ? (string) $row['status'] : '';

    switch ($key) {
        case 'pages':
            return empty($row['draft']) ? '' : (empty($row['publish_at']) ? 'Draft' : 'Scheduled');

        case 'comments':
            return ($status === 'pending') ? 'Waiting for approval' : (($status === 'scheduled') ? 'Scheduled' : '');

        case 'offers':
            return (!empty($row['enabled']) && (substr((string) ($row['start_date'] ?? ''), 0, 10) > date('Y-m-d', $now))) ? 'Scheduled' : '';

        case 'calendar_events':
            return (array_key_exists('published', $row) && !$row['published']) ? 'Draft' : '';

        case 'form_submissions':
            return (array_key_exists('complete', $row) && !$row['complete']) ? 'Draft' : '';

        case 'campaigns':
        case 'sms_campaigns':
            if ($status === 'draft') {
                return 'Draft';
            }

            if (!in_array($status, array('ready', 'paused'), true)) {
                return '';
            }

            $at = empty($row['send_at']) ? 0 : (int) strtotime((string) $row['send_at']);

            return ($at > $now) ? 'Scheduled' : (($status === 'paused') ? 'Not sent' : '');

        case 'quotes':
        case 'purchase_orders':
        case 'invoices':
            return ($status === 'draft') ? 'Draft' : '';
    }

    return '';
}

/**
 * An answer's rows, or its one record, with their marks first. Pure.
 *
 * @param string $key
 * @param array  $body
 * @param int    $now
 * @return array
 */
function ws_ai_draft_reads_marked($key, $body, $now)
{
    $one = function ($row) use ($key, $now) {
        $mark = is_array($row) ? ws_ai_draft_reads_mark($key, $row, $now) : '';

        return ($mark === '') ? $row : array('mark' => $mark) + $row;
    };

    if (isset($body['data']) && is_array($body['data'])) {
        $body['data'] = array_map($one, $body['data']);

        return $body;
    }

    return $one($body);
}

/* ---------------------------------------------------------------------------
   The drafts a list leaves out
   ------------------------------------------------------------------------ */

/**
 * Whether the asker may open the unsent submissions of a form: as
 * edit_submitted_form.php lets them, from the manager role up, else with
 * the forms right and edit access to the folder of the form's page.
 *
 * @param array|null $asker ws_ai_viewer()
 * @param int        $form  the form's page id
 * @return bool
 */
function ws_ai_draft_reads_form_open($asker, $form)
{
    if (!is_array($asker) || ((int) ($asker['id'] ?? 0) <= 0)) {
        return false;
    }

    $role = (int) ($asker['role'] ?? 3);

    if ($role < 3) {
        return true;
    }

    if (empty($asker['forms'])) {
        return false;
    }

    $folder = (int) db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $form . "'");

    return ($folder > 0) && pg_page_person_edit_access($form, $folder, (int) $asker['id'], $role);
}

/**
 * Whether the asker may work on a draft invoice: the ERP right without its
 * read-only form (ws_viewer()).
 *
 * @param array|null $asker
 * @return bool
 */
function ws_ai_draft_reads_invoice_open($asker)
{
    return is_array($asker) && !empty($asker['erp']) && empty($asker['erp_readonly']);
}

/**
 * Rows cut to a part of a tool's answer: the newest that fit, at least one.
 * Pure.
 *
 * @param array[] $rows
 * @return array[]
 */
function ws_ai_draft_reads_fit($rows)
{
    $length = 0;
    $held = array();

    foreach (array_slice(array_values($rows), 0, WS_AI_DRAFT_READS_MAX) as $row) {
        $length += ws_ai_answer_length($row) + 1;

        if ($held && ($length > WS_AI_ANSWER_MAX / 2)) {
            break;
        }

        $held[] = $row;
    }

    return $held;
}

/**
 * The drafts a list leaves out without being asked, as they stand beside
 * it: a form's submissions saved for later and the draft invoices. Told
 * with the first page alone, and not beside a list asked by status.
 *
 * @param string     $key
 * @param array      $args  the tool's: of_id, status
 * @param array|null $asker ws_ai_viewer()
 * @param callable   $run   function (array $query): array status, body
 * @param array      $query the list's own query
 * @return array|null drafts, with drafts_note or drafts_more; null for a kind that leaves none out
 */
function ws_ai_draft_reads_extra($key, $args, $asker, $run, $query)
{
    $wanted = array('form_submissions' => array('complete' => 'false', 'sort' => 'newest'), 'invoices' => array('status' => 'draft'))[$key] ?? null;

    if (($wanted === null) || !empty($query['cursor']) || !empty($query['status'])) {
        return null;
    }

    $open = ($key === 'invoices') ? ws_ai_draft_reads_invoice_open($asker) : ws_ai_draft_reads_form_open($asker, is_scalar($args['of_id'] ?? null) ? (int) $args['of_id'] : 0);
    $done = $open ? call_user_func($run, array('limit' => (string) WS_AI_DRAFT_READS_MAX) + $wanted + $query) : array('status' => 0, 'body' => null);
    $rows = (((int) $done['status'] === 200) && is_array($done['body']['data'] ?? null)) ? ws_ai_draft_reads_marked($key, $done['body'], time())['data'] : array();

    if (!$rows) {
        return array('drafts' => array(), 'drafts_note' => WS_AI_DRAFT_READS_NONE);
    }

    $held = ws_ai_draft_reads_fit($rows);
    $out = array('drafts' => $held);

    if ((count($held) < count($rows)) || !empty($done['body']['page']['has_more'])) {
        $out['drafts_more'] = 'There are more drafts than these: say so.';
    }

    return $out;
}

/**
 * A list's runner that marks its rows and puts beside them what "drafts"
 * adds, inside the answer ws_ai_reads_run_fit() measures, so that its cursor
 * goes on after the last row told.
 *
 * @param callable   $run   function (array $query): array status, body
 * @param string     $key
 * @param array      $args
 * @param array|null $asker
 * @return callable
 */
function ws_ai_draft_reads_run($run, $key, $args, $asker)
{
    $beside = null;

    return function ($query) use ($run, $key, $args, $asker, &$beside) {
        $done = call_user_func($run, $query);

        if (((int) $done['status'] !== 200) || !is_array($done['body'])) {
            return $done;
        }

        $done['body'] = ws_ai_draft_reads_marked($key, $done['body'], time());

        // Read once: the list may be read again with fewer rows.
        if ($beside === null) {
            $beside = (array) ws_ai_draft_reads_extra($key, $args, $asker, $run, $query);

            if (($key === 'pages') && empty($query['cursor'])) {
                $beside['waiting_changes'] = ws_ai_draft_reads_fit(ws_ai_draft_reads_changes($asker, is_scalar($args['id'] ?? null) ? (int) $args['id'] : 0));
            }
        }

        $done['body'] = $beside + $done['body'];

        return $done;
    };
}

/* ---------------------------------------------------------------------------
   The drafts of a home of posts
   ------------------------------------------------------------------------ */

/**
 * The posts of a home that are not on the site: of a form the submissions
 * saved for later and the sent ones that do not show, of a folder of article
 * pages the draft pages that go to it.
 *
 * @param array|null $asker  ws_ai_viewer()
 * @param array|null $caller ws_ai_posts_caller(), unused for article pages
 * @param array      $home   ws_ai_posts_all_homes() home
 * @param int        $count
 * @return array[] ws_ai_posts_post_present() with mark
 */
function ws_ai_draft_reads_posts($asker, $caller, $home, $count)
{
    if (!is_array($asker)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php');

    if ($home['kind'] === 'page') {
        return ws_ai_draft_reads_post_pages($asker, $home, $count);
    }

    if (!$caller || !ws_ai_draft_reads_form_open($asker, (int) $home['home'])) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_post_dates.php');

    $done = ws_ai_posts_route_run('forms.submissions', array('id' => (int) $home['home']), array('complete' => 'false', 'sort' => 'newest', 'limit' => (string) max(1, (int) $count)), $caller);
    $drafts = array();
    $sent = array();

    foreach (((int) $done['status'] === 200) ? (array) ($done['body']['data'] ?? array()) : array() as $post) {
        $drafts[] = array('mark' => 'Draft') + ws_ai_posts_post_present($post, $home['__fields']);
    }

    foreach ((array) (ws_ai_pd_read($caller, $home, $count, false)['posts'] ?? array()) as $post) {
        $sent[] = array('mark' => ws_ai_draft_reads_sent_mark((array) ($post['values'] ?? array()), $home['__fields'], time())) + ws_ai_posts_post_present($post, $home['__fields']);
    }

    return ws_ai_draft_reads_shared($drafts, $sent, $count);
}

/**
 * What a sent record that is not on the site is: Scheduled when one of its
 * dates is still to come, unless its Status says it is not published; a
 * Draft otherwise. Pure.
 *
 * @param array[] $values FormSubmission values: name, value
 * @param array[] $fields api_form_fields_present()
 * @param int     $now
 * @return string
 */
function ws_ai_draft_reads_sent_mark($values, $fields, $now)
{
    $by_name = array_column((array) $fields, null, 'name');
    $mark = 'Draft';

    foreach ((array) $values as $value) {
        $field = $by_name[(string) ($value['name'] ?? '')] ?? array();
        $text = (string) ($value['value'] ?? '');

        if (($field['role'] ?? '') === 'status') {
            foreach ((array) ($field['options'] ?? array()) as $option) {
                if (((string) $option['value'] === $text) && (($option['publishes'] ?? null) === false)) {
                    return 'Draft';
                }
            }
        }

        if (in_array((string) ($field['type'] ?? ''), array('date', 'date and time'), true) && ((int) strtotime($text) > (int) $now)) {
            $mark = 'Scheduled';
        }
    }

    return $mark;
}

/**
 * The first rows of two lists, so that many of one never hide the other:
 * each has half the room, and what one leaves is the other's. Pure.
 *
 * @param array[] $one
 * @param array[] $other
 * @param int     $count
 * @return array[]
 */
function ws_ai_draft_reads_shared($one, $other, $count)
{
    $count = max(1, (int) $count);
    $held = array_slice($one, 0, max((int) ceil($count / 2), $count - count($other)));

    return array_merge($held, array_slice($other, 0, $count - count($held)));
}

/**
 * The draft pages that go to an article folder when they are published,
 * made with its articles' design, for someone who may edit them where they
 * stand (edit_page.php asks the Drafts folder).
 *
 * @param array $asker
 * @param array $home  ws_ai_post_pages_homes() entry
 * @param int   $count
 * @return array[]
 */
function ws_ai_draft_reads_post_pages($asker, $home, $count)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php');

    $folder = pg_page_draft_folder_id(false);

    if (($folder <= 0) || !ws_design_ai() || !pg_folder_edit_access($folder, (int) $asker['id'], (int) $asker['role']) || !pg_folder_edit_access((int) $home['folder'], (int) $asker['id'], (int) $asker['role'])) {
        return array();
    }

    $times = pg_schema_has('page', 'publish_at') ? 'page.publish_at' : '0 AS publish_at';
    $style = (int) ($home['__read'][(int) $home['template']]['page']['style_id'] ?? 0);
    $rows = ($style > 0) ? (array) db_items("SELECT page.page_id, " . $times . " FROM page
        JOIN page_drafts ON page_drafts.page_id = page.page_id
        WHERE page.page_folder = '" . $folder . "' AND page_drafts.folder_id = '" . (int) $home['folder'] . "' AND page.page_style = '" . $style . "'
        ORDER BY page.page_timestamp DESC, page.page_id DESC
        LIMIT " . (int) $count) : array();
    $posts = array();

    foreach ($rows as $row) {
        $page = pg_design_ai_page((int) $row['page_id']);

        if (is_array($page)) {
            $one = array((int) $row['page_id'] => array('page' => $page, 'places' => ws_assist_pn_places(pg_design_ai_tree($page['tree_json']))));

            foreach (ws_ai_post_pages_read(array('ids' => array_keys($one), '__read' => $one) + $home, 1) as $post) {
                $posts[] = array('mark' => ((int) $row['publish_at'] > 0) ? 'Scheduled' : 'Draft') + $post;
            }
        }
    }

    return $posts;
}

/* ---------------------------------------------------------------------------
   Content changes that wait for approval
   ------------------------------------------------------------------------ */

/**
 * Whether the application the assistant works through may read pages:
 * Claude's by the scopes on its reader (ws_api_reader()), else Pinegrap AI's.
 *
 * @param array $asker
 * @return bool
 */
function ws_ai_draft_reads_pages_scope($asker)
{
    return ws_change_kind_read('page', (array) ($asker['record_scopes'] ?? (ws_ai_app()['scopes'] ?? array())));
}

/**
 * What a change does, a line for each of its operations: what it changes,
 * the words on the page and the words proposed, as Compare shows them.
 *
 * @param mixed $ops the decoded operations
 * @return array[] what, now, proposed
 */
function ws_ai_draft_reads_change_lines($ops)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals_compare.php');

    $lines = array();
    $add = function ($what, $now, $proposed) use (&$lines) {
        $cut = function ($value) {
            $text = pg_content_proposals_compare_words($value);

            return (mb_strlen($text) > WS_AI_DRAFT_READS_VALUE_MAX) ? mb_substr($text, 0, WS_AI_DRAFT_READS_VALUE_MAX) . '…' : $text;
        };

        $lines[] = array('what' => $what, 'now' => $cut($now), 'proposed' => $cut($proposed));
    };
    $plain = array('text' => array('Text', 'text'), 'src' => array('Picture', 'src'), 'note' => array('Note', 'note'));

    foreach (is_array($ops) ? $ops : array() as $op) {
        $name = is_array($op) ? (string) ($op['op'] ?? '') : '';

        if (isset($plain[$name])) {
            $add($plain[$name][0], $op['was'] ?? '', $op[$plain[$name][1]] ?? '');
        } elseif ($name === 'place') {
            $add('This place of a shared component', pg_content_proposals_place_text($op['was'] ?? array()), pg_content_proposals_place_text($op['place'] ?? array()));
        } elseif (($name === 'area') || ($name === 'tree')) {
            $add(($name === 'area') ? 'Editable area' : 'Page', 'As on the site', 'Rewritten by the editor');
        } elseif ($name === 'fields') {
            foreach ((array) ($op['fields'] ?? array()) as $field => $value) {
                $add(pg_content_proposals_compare_field_label($field), pg_content_proposals_compare_field_shown($field, $op['was'][$field] ?? null), pg_content_proposals_compare_field_shown($field, $value));
            }
        }
    }

    return $lines;
}

/**
 * The content changes that wait for approval and the asker may read: every
 * one for who decides them, else their own on a page they may still edit.
 * None of a page that is gone or in the Recycle Bin.
 *
 * @param array|null $asker ws_ai_viewer()
 * @param int        $page_id only this page's, 0 for every page's
 * @return array[] mark, id, page_id, page_name, editor, changes; newest first
 */
function ws_ai_draft_reads_changes($asker, $page_id = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals_compare.php');

    if (!is_array($asker) || ((int) ($asker['id'] ?? 0) <= 0) || !pg_content_proposals_ready() || !ws_ai_draft_reads_pages_scope($asker)) {
        return array();
    }

    $decides = pg_content_proposals_may_decide($asker);
    $rows = (array) db_items("SELECT p.id, p.page_id, p.ops, page.page_name, page.page_folder, user.user_username AS editor
        FROM design_proposals p
        JOIN page ON page.page_id = p.page_id
        LEFT JOIN user ON user.user_id = p.requested_by
        WHERE p.agent = '" . PG_CONTENT_PROPOSALS_AGENT . "' AND p.status = 'pending'"
        . ($decides ? '' : " AND p.requested_by = '" . (int) $asker['id'] . "'")
        . (((int) $page_id > 0) ? " AND p.page_id = '" . (int) $page_id . "'" : '') . "
        ORDER BY p.id DESC
        LIMIT 50");
    $binned = pg_recycle_bin_folder_ids();
    $out = array();

    foreach ($rows as $row) {
        $folder = (int) $row['page_folder'];

        if (in_array($folder, $binned, true) || (!$decides && !pg_page_person_edit_access($row['page_id'], $folder, (int) $asker['id'], (int) $asker['role']))) {
            continue;
        }

        $lines = ws_ai_draft_reads_change_lines(json_decode((string) $row['ops'], true));
        $out[] = array(
            'mark'      => 'Waiting for approval',
            'id'        => (int) $row['id'],
            'page_id'   => (int) $row['page_id'],
            'page_name' => (string) $row['page_name'],
            'editor'    => (string) $row['editor'],
            'changes'   => array_slice($lines, 0, WS_AI_DRAFT_READS_MAX),
        ) + ((count($lines) > WS_AI_DRAFT_READS_MAX) ? array('more_changes' => count($lines) - WS_AI_DRAFT_READS_MAX) : array());
    }

    return $out;
}

/* ---------------------------------------------------------------------------
   The Studio's proposals of a talk
   ------------------------------------------------------------------------ */

/**
 * Whether the asker may see the Studio's proposals now: who may have an
 * assistant change pages.
 *
 * @param array|null $asker
 * @return bool
 */
function ws_ai_draft_reads_studio_open($asker)
{
    // The role first: the Studio's file is not loaded for who cannot use it.
    return is_array($asker) && ((int) ($asker['role'] ?? 3) <= 1) && ws_ai_draft_reads_pages_scope($asker)
        && ws_design_ai() && pg_design_ai_user_may($asker);
}

/**
 * A proposal as a card's title and rows.
 *
 * @param array $row  design_proposals
 * @param array $page its entry of pg_design_ai_talk_pages()
 * @return array title, state, rows
 */
function ws_ai_draft_reads_proposal_card($row, $page)
{
    ws_design_ai();
    $present = pg_design_ai_proposal_present($row, false, $page);
    $rows = array();

    foreach (array('steps', 'words', 'details', 'places') as $part) {
        foreach ((array) $present[$part] as $line) {
            $rows[] = is_scalar($line) ? (string) $line : (string) json_encode($line, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
    }

    return array(
        'title' => trim('page change: ' . (string) $present['summary'] . (((string) $present['page_name'] !== '') ? ' (' . $present['page_name'] . ')' : '')),
        'state' => (string) $present['status'],
        'rows'  => $rows,
    );
}

/**
 * The Studio's proposals under a talk's answers, as a turn tells its cards.
 *
 * @param array|null $asker
 * @param int[]      $answers  the answers' message ids
 * @param array      $requests request id => the answer it closed
 * @return array answer id => array[] in the shape of ws_talk_card()
 */
function ws_ai_draft_reads_proposals_told($asker, $answers, $requests)
{
    $ids = array_filter(array_map('intval', (array) $answers));
    $out = array();

    if (!$ids || !is_array($asker)) {
        return $out;
    }

    $under = "(message_id IN (" . implode(',', $ids) . ")" . ($requests ? ' OR request_id IN (' . implode(',', array_map('intval', array_keys($requests))) . ')' : '') . ")";

    // Asked first: a talk without a proposal does not load the Studio's file.
    if (!db_value("SELECT id FROM design_proposals WHERE " . $under . " LIMIT 1") || !ws_ai_draft_reads_studio_open($asker)) {
        return $out;
    }

    $rows = (array) db_items("SELECT * FROM design_proposals WHERE " . $under . " AND " . PG_DESIGN_AI_ROWS . " ORDER BY id");
    $pages = $rows ? pg_design_ai_talk_pages($rows) : array();

    foreach ($rows as $row) {
        $answer = in_array((int) $row['message_id'], $ids, true) ? (int) $row['message_id'] : (int) ($requests[(int) $row['request_id']] ?? 0);
        $card = ws_ai_draft_reads_proposal_card($row, $pages[(int) $row['page_id']] ?? array());
        $card['rows'] = array_slice($card['rows'], 0, 3);
        $out[$answer][] = $card + array('handle' => ws_ai_card_handle('s', (int) $row['id']));
    }

    return $out;
}

/**
 * A proposal of the Studio read back whole by its handle: of the asker's own
 * talk, since its last New conversation.
 *
 * @param array|null $asker
 * @param array      $channel the talk
 * @param int        $floor   ws_channel_floor() of the talk
 * @param int        $id
 * @return array|null ws_ai_card_view(); null when there is none or it is not the asker's to see
 */
function ws_ai_draft_reads_proposal_read($asker, $channel, $floor, $id)
{
    if (!ws_ai_draft_reads_studio_open($asker)) {
        return null;
    }

    // The request's own line places it: a proposal made for a page's request
    // stands under no message.
    $row = db_item("SELECT p.*, r.channel_id AS asked_channel, r.message_id AS asked_message, r.requested_by AS asked_by
        FROM design_proposals p JOIN ws_ai_requests r ON r.id = p.request_id
        WHERE p.id = '" . (int) $id . "' AND " . str_replace('agent', 'p.agent', PG_DESIGN_AI_ROWS));

    if (!is_array($row) || !ws_ai_card_in_talk(array('channel_id' => $row['asked_channel'], 'message_id' => $row['asked_message'], 'requested_by' => $row['asked_by']), $channel, $floor)) {
        return null;
    }

    $card = ws_ai_draft_reads_proposal_card($row, pg_design_ai_talk_pages(array($row))[(int) $row['page_id']] ?? array());

    return ws_ai_card_view(ws_ai_card_handle('s', (int) $row['id']), 'page change', $card['title'], $card['state'], '', $card['rows']);
}
