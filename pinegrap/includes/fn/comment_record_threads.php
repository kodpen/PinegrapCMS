<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The comments of a record that moved to another page (#19424). A form whose
 * records are shown by several record pages, each held to a filter (a free
 * article and one for subscribers), moves a record from one page to the
 * other when the field changes, while its comments, watchers and views are
 * kept per page and record.
 *
 * The rule: a record's page shows, beside its own thread, the threads written
 * on pages of the form that no longer show the record and that this visitor
 * may open. A page that still shows the record keeps its thread to itself, so
 * a story and the editors' desk that show it at once stay apart. Every
 * comment stays on the page it was written on: moving back or on loses none.
 *
 * "No longer shows" is the page's rule about the record
 * (pg_comment_record_refuses()): the record views' filters without those that
 * compare a field with the person reading. Whether this visitor may read the
 * page's thread is asked apart (pg_comment_record_opens()).
 *
 * Loaded only when a record has comments or watchers on another page. The
 * comments widget, the classic comments block, add_comment.php, the
 * watchers' door and e-mail and the like and edit doors all ask here; a
 * comment's file asks the twin in includes/record_files.php, which runs
 * without functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module loaded by its callers: comment_record_threads.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * A record view's filters in two parts: those about the record alone, and
 * those that compare a field with the person reading. Pure.
 *
 * @param array $filters pg_sw_record_view_filters()
 * @return array record, viewer: lists of filters
 */
function pg_comment_record_filter_parts(array $filters)
{
    $parts = array('record' => array(), 'viewer' => array());

    foreach ($filters as $filter) {
        $parts[pg_sw_filters_compare_viewer(array($filter)) ? 'viewer' : 'record'][] = $filter;
    }

    return $parts;
}

/**
 * The page's rule about one record, whoever asks: 'pass' (it shows it),
 * 'rows' (its filters keep the record out, for everybody), or another state
 * of pg_sw_record_filter_state() (a filter that cannot be read, a failed
 * query); 'none' when the page's record view is not one of the form.
 *
 * A page with several views of the form shows the record while one of them
 * does. A view whose other filters pass and that also compares the person
 * reading may show it to somebody, so it counts as showing it.
 *
 * @param int $page_id
 * @param int $form_page_id the records' form
 * @param int $form_id      the record
 * @return string
 */
function pg_comment_record_state($page_id, $form_page_id, $form_id)
{
    // The comments of a page are its first record view's.
    $first = pg_sw_page_widget($page_id, 'form_item_view');

    if (!$first || (pg_sw_record_view_form_page_id($first['cfg']) !== (int) $form_page_id)) {
        return 'none';
    }

    $answer = 'rows';

    foreach (pg_sw_page_widgets($page_id) as $widget) {
        if ((($widget['cfg']['regionType'] ?? '') !== 'form_item_view') || (pg_sw_record_view_form_page_id($widget['cfg']) !== (int) $form_page_id)) {
            continue;
        }

        $parts = pg_comment_record_filter_parts(pg_sw_record_view_filters($widget['cfg']));
        $state = pg_sw_record_filter_state($form_page_id, $parts['record'], $form_id, $page_id, pg_sw_record_view_complete_only($widget['cfg']));

        if ($state === 'pass') {
            return 'pass';
        }

        if ($state !== 'rows') {
            $answer = $state;
        }
    }

    return $answer;
}

/**
 * Whether a page no longer shows a record: its rule keeps the record out for
 * everybody. A page whose filters cannot be read has not said so.
 *
 * @return bool
 */
function pg_comment_record_refuses($page_id, $form_page_id, $form_id)
{
    return pg_comment_record_state($page_id, $form_page_id, $form_id) === 'rows';
}

/**
 * Whether a page takes the threads of pages the record left. One with a
 * filter of its own about the record does: the record moves in and out of it.
 * One that shows every record (a desk) was there all along and keeps its
 * thread to itself, unless it is the only live page that shows the record:
 * a site that gave up its filtered pages for one loses no comment.
 *
 * @param int $page_id
 * @param int $form_page_id
 * @param int $form_id
 * @return bool
 */
function pg_comment_record_takes($page_id, $form_page_id, $form_id)
{
    foreach (pg_sw_page_widgets($page_id) as $widget) {
        if ((($widget['cfg']['regionType'] ?? '') === 'form_item_view') && (pg_sw_record_view_form_page_id($widget['cfg']) === (int) $form_page_id)
            && array_filter(array_column(pg_comment_record_filter_parts(pg_sw_record_view_filters($widget['cfg']))['record'], 'field'), 'strlen')) {
            return true;
        }
    }

    return array_keys(pg_comment_record_shown_on($form_page_id, $form_id)) === array((int) $page_id);
}

/**
 * What decides who may read the threads of these pages. A page that is not on
 * the site (archived, in the Recycle Bin, a draft, past its end) or has its
 * comments switched off is left out. Read once a page and request.
 *
 * @param array $page_ids
 * @return array page id => page_id, folder, access (the folder's access
 *               type), record_access (the record view's access setting),
 *               viewer (its filters on the person reading), form_page_id,
 *               ends (unix, 0 for never)
 */
function pg_comment_record_page_facts(array $page_ids)
{
    static $known = array();

    $page_ids = array_unique(array_filter(array_map('intval', $page_ids)));
    $asked = array_diff($page_ids, array_keys($known));

    if ($asked) {
        $known += array_fill_keys($asked, null);
        $schedule = pg_page_schedule_ready();
        $rows = db_items(
            "SELECT page.page_id, page.page_folder" . ($schedule ? ', page.unpublish_at' : '') . "
             FROM page
             INNER JOIN folder ON page.page_folder = folder.folder_id
             WHERE page.page_id IN (" . implode(',', $asked) . ") AND page.comments = '1'
                AND folder.folder_archived = '0'" . pg_designer_not_binned_sql('page.page_folder'));

        foreach ((array) $rows as $row) {
            $id = (int) $row['page_id'];
            $ends = $schedule ? (int) $row['unpublish_at'] : 0;
            $view = pg_sw_page_widget($id, 'form_item_view');

            if (!$view || pg_page_is_draft((int) $row['page_folder']) || (($ends > 0) && ($ends <= time()))) {
                continue;
            }

            $known[$id] = array(
                'page_id' => $id,
                'folder' => (int) $row['page_folder'],
                'access' => (string) get_access_control_type((int) $row['page_folder']),
                'record_access' => (string) pg_comment_record_view_access($id),
                'viewer' => pg_comment_record_filter_parts(pg_sw_record_view_filters($view['cfg']))['viewer'],
                'form_page_id' => pg_sw_record_view_form_page_id($view['cfg']),
                'ends' => $ends,
            );
        }
    }

    return array_filter(array_intersect_key($known, array_flip($page_ids)));
}

/**
 * Whether everybody reads a page's threads, with no sign-in. Pure.
 *
 * @param array $page pg_comment_record_page_facts()
 * @return bool
 */
function pg_comment_record_open_to_all(array $page)
{
    return ($page['access'] === 'public') && ($page['record_access'] === 'public') && !$page['viewer'];
}

/**
 * Whether the thread of a page may be read by this request's visitor, or,
 * without a session of the visitor's own (the search index, a background
 * render, an e-mail drawn for nobody), by everybody: the folder, the record
 * view's access setting and its filters on the person reading, as they would
 * decide while the page showed the record.
 *
 * @param array $page    pg_comment_record_page_facts()
 * @param array $form    the record's row as pg_sw_record_comment_context() reads it
 * @param bool  $session whether the visitor's own session counts
 * @return bool
 */
function pg_comment_record_opens(array $page, array $form, $session)
{
    if (!$session) {
        return pg_comment_record_open_to_all($page);
    }

    return check_view_access($page['folder'])
        && pg_sw_submitted_form_visible($form, $page['record_access'], $page['page_id'])
        && (!$page['viewer']
            || (pg_sw_record_filter_state($page['form_page_id'], $page['viewer'], $form['id'], $page['page_id']) === 'pass'));
}

/**
 * Of other pages with comments on a record, those whose thread a record's
 * page shows beside its own to this visitor.
 *
 * A page drawn with the thread of a closed page is drawn for this person, so
 * the page cache keeps no copy; one with the thread of a page that leaves the
 * site at a set time is kept no longer than that.
 *
 * @param int   $page_id  the record's page; 0 asks for no page in particular
 * @param array $form     the record's row (id, page_id, reference_code,
 *                        user_id, form_editor_user_id)
 * @param array $page_ids
 * @param bool  $session  see pg_comment_record_opens()
 * @return array page id => staff (bool: the visitor may edit that page)
 */
function pg_comment_record_left_pages($page_id, array $form, array $page_ids, $session)
{
    $left = array();

    foreach (pg_comment_record_page_facts(array_diff(array_map('intval', $page_ids), array((int) $page_id))) as $id => $page) {
        if (($page['form_page_id'] !== (int) $form['page_id'])
            || !pg_comment_record_refuses($id, $form['page_id'], $form['id'])
            || !pg_comment_record_opens($page, $form, $session)) {
            continue;
        }

        $left[$id] = $page;
    }

    if (!$left || (((int) $page_id > 0) && !pg_comment_record_takes($page_id, $form['page_id'], $form['id']))) {
        return array();
    }

    foreach ($left as $id => $page) {
        $left[$id] = array('staff' => $session && (check_edit_access($page['folder']) == true));

        if (!pg_comment_record_open_to_all($page)) {
            pg_page_cache_personal('record_thread');
        }

        pg_page_cache_ends_by($page['ends']);
    }

    return $left;
}

/**
 * The comments of several pages' threads of one record, each once. A page
 * made as a copy of another came with copies of its comments: of two alike
 * (writer, name, words and second) the drawn page's own stays, and a reply to
 * the other answers it instead. Pure.
 *
 * @param array $rows    comment rows with page_id
 * @param int   $page_id the drawn page
 * @return array
 */
function pg_comment_record_rows_once(array $rows, $page_id)
{
    $kept = array();
    $twin = array();

    foreach ($rows as $at => $row) {
        $key = implode('|', array((int) $row['created_timestamp'], (int) $row['user_id'], sha1($row['name'] . "\0" . $row['message'])));

        if (!isset($kept[$key])) {
            $kept[$key] = $at;
        } elseif (((int) $rows[$kept[$key]]['page_id'] !== (int) $row['page_id'])) {
            $gone = ((int) $row['page_id'] === (int) $page_id) ? $kept[$key] : $at;
            $kept[$key] = ($gone === $at) ? $kept[$key] : $at;
            $twin[(int) $rows[$gone]['id']] = (int) $rows[$kept[$key]]['id'];
            unset($rows[$gone]);
        }
    }

    foreach ($rows as $at => $row) {
        if (isset($row['parent_id'], $twin[(int) $row['parent_id']])) {
            $rows[$at]['parent_id'] = (string) $twin[(int) $row['parent_id']];
        }
    }

    return array_values($rows);
}

/**
 * The published comments of a record on these pages, counted as
 * pg_comment_record_rows_once() tells them apart.
 *
 * @param int   $form_id
 * @param array $page_ids
 * @return int
 */
function pg_comment_record_count($form_id, array $page_ids)
{
    return (int) db_value(
        "SELECT COUNT(DISTINCT created_timestamp, created_user_id, SHA1(CONCAT(name, '\\0', message)))
         FROM comments
         WHERE page_id IN (" . implode(',', array_map('intval', $page_ids)) . ")
            AND item_type = 'submitted_form' AND item_id = '" . (int) $form_id . "' AND published = '1'");
}

/**
 * Puts the number of comments this visitor sees in place of the page's stored
 * one, on the records with comments on another page.
 *
 * @param array $rows         record rows with id, number_of_comments and
 *                            pg_elsewhere (pg_comment_elsewhere_sql())
 * @param int   $page_id      the records' page
 * @param int   $form_page_id
 * @param bool  $session      see pg_comment_record_opens()
 * @return array the rows
 */
function pg_comment_record_counts(array $rows, $page_id, $form_page_id, $session)
{
    $asked = array();

    foreach ($rows as $at => $row) {
        if ((string) ($row['pg_elsewhere'] ?? '') !== '') {
            $asked[(int) $row['id']] = $at;
        }
    }

    if (!$asked) {
        return $rows;
    }

    foreach ((array) db_items(
        "SELECT id, page_id, reference_code, user_id, form_editor_user_id FROM forms
         WHERE id IN (" . implode(',', array_keys($asked)) . ") AND page_id = '" . (int) $form_page_id . "'") as $form) {
        $at = $asked[(int) $form['id']];
        $left = pg_comment_record_left_pages($page_id, $form, explode(',', $rows[$at]['pg_elsewhere']), $session);

        // A page that keeps the record out itself has no thread to add to.
        if ($left && (pg_comment_record_state($page_id, $form_page_id, $form['id']) === 'pass')) {
            $rows[$at]['number_of_comments'] = (string) pg_comment_record_count($form['id'], array_merge(array($page_id), array_keys($left)));
        }
    }

    return $rows;
}

/**
 * The live pages of a form that show one record today, whoever asks.
 *
 * @param int $form_page_id
 * @param int $form_id
 * @return array pg_comment_record_page_facts() of each
 */
function pg_comment_record_shown_on($form_page_id, $form_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_moved_address.php');

    $ids = array_column(pg_record_moved_live_pages(pg_ap_record_view_ids($form_page_id)), 'page_id');

    return array_filter(pg_comment_record_page_facts($ids), function ($page) use ($form_page_id, $form_id) {
        return pg_comment_record_state($page['page_id'], $form_page_id, $form_id) === 'pass';
    });
}

/**
 * The pages a comment is read on by this visitor when the page it was written
 * on no longer shows its record: the like and edit doors ask what those pages
 * allow. A page open to all comes first, then one with filters of its own
 * (a story page before a desk that shows every record), then the lowest id.
 *
 * @param array $comment page_id, item_type, item_id
 * @return int[] none when the visitor reads it nowhere
 */
function pg_comment_record_read_pages(array $comment)
{
    static $known = array();

    $from = (int) $comment['page_id'];
    $form_id = pg_comment_record_id($comment['item_type'], $comment['item_id']);
    $key = $from . '|' . $form_id;

    if (isset($known[$key])) {
        return $known[$key];
    }

    $known[$key] = array();
    $form = ($form_id > 0) ? db_item("SELECT id, page_id, reference_code, user_id, form_editor_user_id FROM forms WHERE id = '" . $form_id . "'") : null;

    if (!is_array($form) || !$form || !pg_comment_record_left_pages(0, $form, array($from), true)) {
        return array();
    }

    $ranks = array();

    foreach (pg_comment_record_shown_on($form['page_id'], $form_id) as $id => $page) {
        if (check_view_access($page['folder']) && pg_comment_record_takes($id, $form['page_id'], $form_id) && !empty(pg_sw_record_comment_context($id, $form_id)['visible'])) {
            $filters = pg_sw_record_view_filters(pg_sw_page_widget($id, 'form_item_view')['cfg']);
            $ranks[$id] = array(pg_comment_record_open_to_all($page) ? 0 : 1, $filters ? 0 : 1, $id);
        }
    }

    asort($ranks);

    return $known[$key] = array_keys($ranks);
}

// Watchers. A watcher of a page that no longer shows the record keeps
// watching the record: they hear of a comment on any page of its thread that
// they may open, once, and stop on all of them at once.

/**
 * The pages whose watchers follow a record's thread on a page: the page and,
 * when it takes their threads, those of $page_ids that no longer show the
 * record.
 *
 * @param int   $page_id
 * @param array $form     id, page_id
 * @param array $page_ids pages with watchers of the record; null reads them
 * @return int[]
 */
function pg_comment_record_watch_pages($page_id, array $form, $page_ids = null)
{
    if ($page_ids === null) {
        $page_ids = (array) db_values("SELECT DISTINCT page_id FROM watchers WHERE item_id = '" . (int) $form['id'] . "' AND item_type = 'submitted_form'");
    }

    $pages = array((int) $page_id);

    foreach (array_unique(array_map('intval', $page_ids)) as $id) {
        if (($id !== (int) $page_id) && pg_comment_record_refuses($id, $form['page_id'], $form['id'])) {
            $pages[] = $id;
        }
    }

    return ((count($pages) > 1) && !pg_comment_record_takes($page_id, $form['page_id'], $form['id'])) ? array((int) $page_id) : $pages;
}

/**
 * Of these pages, the page itself and those this visitor may open: what the
 * number and the list of watchers are read from.
 *
 * @return int[]
 */
function pg_comment_record_watch_pages_open($page_id, array $form, array $page_ids, $session = true)
{
    $open = pg_comment_record_left_pages($page_id, $form, $page_ids, $session);

    return array_merge(array((int) $page_id), array_keys($open));
}

/**
 * The watchers of a record on these pages, each person once, oldest first.
 *
 * A record's author is made a watcher on every page with public threads of
 * the form (pg_comment_author_follow_sync()). One who stopped on the thread's
 * page is not brought back by the row of another page.
 *
 * @param int   $page_id  the thread's page
 * @param array $form     id, user_id
 * @param int[] $page_ids
 * @return array rows with id, page_id, user_id, email_address,
 *               watcher_email_address (the same), username, user_email_address
 */
function pg_comment_record_watchers($page_id, array $form, array $page_ids)
{
    $rows = (array) db_items(
        "SELECT watchers.id, watchers.page_id, watchers.user_id, watchers.email_address, watchers.email_address AS watcher_email_address,
                user.user_username AS username, user.user_email AS user_email_address
         FROM watchers
         LEFT JOIN user ON watchers.user_id = user.user_id
         WHERE watchers.page_id IN (" . implode(',', array_map('intval', $page_ids)) . ")
            AND watchers.item_id = '" . (int) $form['id'] . "' AND watchers.item_type = 'submitted_form'
         ORDER BY watchers.id ASC");
    $author = (int) ($form['user_id'] ?? 0);
    $own = array_filter($rows, function ($row) use ($page_id, $author) {
        return ((int) $row['page_id'] === (int) $page_id) && ((int) $row['user_id'] === $author);
    });
    $stopped = (count($page_ids) > 1) && ($author > 0) && !$own
        && ((pg_comment_author_follow_marks()[(int) $page_id] ?? 0) >= (int) $form['id']);

    return pg_comment_record_watchers_once($rows, $stopped ? $author : 0);
}

/**
 * Pure part of pg_comment_record_watchers(): each account or address once,
 * the first row kept, and nobody of the account $without.
 *
 * @param array $rows
 * @param int   $without a user id, 0 for none
 * @return array
 */
function pg_comment_record_watchers_once(array $rows, $without = 0)
{
    $kept = array();

    foreach ($rows as $row) {
        $user_id = (int) $row['user_id'];
        $key = ($user_id > 0) ? $user_id : mb_strtolower(trim((string) $row['email_address']));

        if (($key !== '') && !isset($kept[$key]) && (($without <= 0) || ($user_id !== $without))) {
            $kept[$key] = $row;
        }
    }

    return array_values($kept);
}

/**
 * Whether somebody watches a record's thread, on its page or on one that no
 * longer shows the record.
 *
 * @param int    $page_id
 * @param array  $form
 * @param string $who     the condition on `watchers` that names the person
 * @return bool
 */
function pg_comment_record_watches($page_id, array $form, $who)
{
    $pages = array_map('intval', (array) db_values("SELECT DISTINCT page_id FROM watchers WHERE (" . $who . ") AND (item_id = '" . (int) $form['id'] . "') AND (item_type = 'submitted_form')"));

    return in_array((int) $page_id, $pages, true) || (count(pg_comment_record_watch_pages($page_id, $form, $pages)) > 1);
}

/**
 * The rows of watchers a record has on each page, read once a request: for a
 * page being drawn, which shows the number and, to who manages them, the list.
 *
 * @param int $form_id
 * @return array page id => number
 */
function pg_comment_record_watcher_numbers($form_id)
{
    static $known = array();

    if (!isset($known[$form_id])) {
        $known[$form_id] = array_column((array) db_items(
            "SELECT page_id, COUNT(*) AS number FROM watchers
             WHERE (item_id = '" . (int) $form_id . "') AND (item_type = 'submitted_form')
             GROUP BY page_id"), 'number', 'page_id');
    }

    return $known[$form_id];
}

/**
 * The watchers the page being drawn lists for who manages them, those of the
 * pages this visitor may open.
 *
 * @return array pg_comment_record_watchers()
 */
function pg_comment_record_watchers_listed($page_id, array $form)
{
    return pg_comment_record_watchers($page_id, $form,
        pg_comment_record_watch_pages_open($page_id, $form, array_keys(pg_comment_record_watcher_numbers($form['id']))));
}

/**
 * How many people watch a record's thread, of the pages this visitor may
 * open.
 *
 * @return int
 */
function pg_comment_record_watcher_count($page_id, array $form, $session = true)
{
    $numbers = pg_comment_record_watcher_numbers($form['id']);
    $pages = pg_comment_record_watch_pages_open($page_id, $form, array_keys($numbers), $session);

    return (count($pages) === 1)
        ? (int) ($numbers[(int) $page_id] ?? 0)
        : count(pg_comment_record_watchers($page_id, $form, $pages));
}

/**
 * Who the watcher e-mail about a comment on a record goes to, and by which
 * pages: a comment on a page that shows the record goes to the watchers of
 * that page and of the pages that no longer do; one on a page that no longer
 * shows it (written there before the record moved, published since) to the
 * watchers of the pages that take its thread as well.
 *
 * @param int    $page_id the page the comment was written on
 * @param int    $form_id
 * @param string $state   pg_comment_record_view_state() of that page
 * @return array state ('pass' when the record is shown to its readers
 *               somewhere), pages (whose watchers), home (the pages that take
 *               the thread, pg_comment_record_page_facts(); empty when the
 *               comment's own page does)
 */
function pg_comment_record_mail($page_id, $form_id, $state)
{
    $page_id = (int) $page_id;
    $answer = array('state' => $state, 'pages' => array($page_id), 'home' => array(), 'form' => array('id' => (int) $form_id, 'page_id' => 0, 'user_id' => 0));

    if (!in_array($state, array('pass', 'rows'), true)) {
        return $answer;
    }

    $form = db_item("SELECT id, page_id, user_id FROM forms WHERE id = '" . (int) $form_id . "'");

    if (!is_array($form) || !$form) {
        return $answer;
    }

    $answer['form'] = $form;

    if ($state === 'rows') {
        $page = pg_comment_record_page_facts(array($page_id))[$page_id] ?? null;

        // A page of the reader's own records is judged for nobody else.
        if (($page === null) || $page['viewer'] || ($page['record_access'] === 'submitter_only') || !pg_comment_record_refuses($page_id, $form['page_id'], $form_id)) {
            return $answer;
        }

        $answer['home'] = array_filter(pg_comment_record_shown_on($form['page_id'], $form_id), function ($shown) use ($form, $form_id) {
            return pg_comment_record_takes($shown['page_id'], $form['page_id'], $form_id) && !$shown['viewer'] && ($shown['record_access'] !== 'submitter_only');
        });

        if (!$answer['home']) {
            return $answer;
        }

        $answer['state'] = 'pass';
    }

    $answer['pages'] = array_values(array_unique(array_merge(pg_comment_record_watch_pages($page_id, $form), array_keys($answer['home']))));

    return $answer;
}

/**
 * Whether the watcher e-mail may go to one person, or with null to
 * everybody, by the pages that show the record: one of them opens to them.
 * True when the comment's own page shows it, which is asked by itself.
 *
 * @param array    $home    pg_comment_record_mail()'s
 * @param int|null $user_id
 * @return bool
 */
function pg_comment_record_mail_opens(array $home, $user_id = null)
{
    if (!$home) {
        return true;
    }

    foreach ($home as $page) {
        if (pg_comment_watcher_page_public($page['access'], $page['record_access'])
            || (($user_id !== null) && pg_comment_watcher_can_view($page['folder'], $user_id))) {
            return true;
        }
    }

    return false;
}
