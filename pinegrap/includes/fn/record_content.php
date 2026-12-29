<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Page Design Studio's Pages window, tab "Content": the records of
 * every collection whose record page is a page of the open design, one
 * group per collection with its count and its latest records, and the
 * rest of one group or a search on titles and addresses.
 *
 * A collection is listed only for who may edit its records on their own
 * screen (pg_rec_edit_may(), the rule of Edit Submitted Form), and only
 * when a page of the design shows one record of it (a form item view);
 * the others are counted for the line under the groups. A record is live
 * when its record page would show it to a visitor: complete, with a
 * reference code, and passing the record view's filters.
 *
 * The read is built from small readers (pg_rec_content_io()) so the rules
 * can be run without a database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Rows a group shows before its "N more" row.
const PG_REC_CONTENT_FIRST = 8;

// Rows one "N more" or one search adds to a group.
const PG_REC_CONTENT_PAGE = 50;

// The longest search text taken.
const PG_REC_CONTENT_QUERY_MAX = 100;

/**
 * The search text as the read uses it: trimmed, inner spaces made one,
 * cut to PG_REC_CONTENT_QUERY_MAX characters. Pure.
 *
 * @param mixed $q
 * @return string
 */
function pg_rec_content_query($q)
{
    if (!is_scalar($q)) {
        return '';
    }

    $q = trim(preg_replace('/\s+/u', ' ', (string) $q) ?? '');

    return function_exists('mb_substr') ? mb_substr($q, 0, PG_REC_CONTENT_QUERY_MAX, 'UTF-8') : substr($q, 0, PG_REC_CONTENT_QUERY_MAX);
}

/**
 * The search text as a LIKE pattern: %, _ and the backslash taken as
 * themselves, '' for no search. The caller escapes it for SQL. Pure.
 *
 * @param string $q pg_rec_content_query()
 * @return string
 */
function pg_rec_content_like($q)
{
    $q = (string) $q;

    if ($q === '') {
        return '';
    }

    return '%' . addcslashes($q, '\\%_') . '%';
}

/**
 * A text folded for ordering and matching: lower case, Turkish dotted and
 * dotless i alike, ş ğ ç ö ü â î û as their plain letters. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_rec_content_fold($text)
{
    $text = strtr((string) $text, array(
        'ı' => 'i', 'İ' => 'i', 'I' => 'i', 'ş' => 's', 'Ş' => 's', 'ğ' => 'g', 'Ğ' => 'g',
        'ç' => 'c', 'Ç' => 'c', 'ö' => 'o', 'Ö' => 'o', 'ü' => 'u', 'Ü' => 'u',
        'â' => 'a', 'Â' => 'a', 'î' => 'i', 'Î' => 'i', 'û' => 'u', 'Û' => 'u',
    ));

    return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
}

/**
 * The collections the tab lists, in the forms' name order, and how many
 * collections the person may edit have no record page in the design.
 * Pure.
 *
 * @param array    $forms        array of form_page_id, form_name, folder_id
 * @param array    $record_pages form_page_id => array(page_id, sid, cfg)
 * @param callable $may          function (array $form): bool, the record's own screen's right
 * @return array groups (form rows with page_id, sid, cfg), without
 */
function pg_rec_content_groups($forms, $record_pages, $may)
{
    $groups = array();
    $without = 0;

    foreach ((array) $forms as $form) {
        $id = (int) ($form['form_page_id'] ?? 0);

        if (($id <= 0) || !$may($form)) {
            continue;
        }

        if (!isset($record_pages[$id])) {
            $without++;
            continue;
        }

        $groups[] = array(
            'form_page_id' => $id,
            'form_name' => (string) ($form['form_name'] ?? ''),
            'page_id' => (int) $record_pages[$id]['page_id'],
            'sid' => (int) $record_pages[$id]['sid'],
            'cfg' => $record_pages[$id]['cfg'] ?? array(),
        );
    }

    usort($groups, function ($a, $b) {
        $c = strcmp(pg_rec_content_fold($a['form_name']), pg_rec_content_fold($b['form_name']));

        return $c !== 0 ? $c : ($a['form_page_id'] - $b['form_page_id']);
    });

    return array('groups' => $groups, 'without' => $without);
}

/**
 * The record page of each form among the design's pages: the first page,
 * in page order, that shows one record of it. Pure.
 *
 * @param array $pages array of page_id, widgets (array of id, cfg as pg_sw_page_widgets())
 * @return array form_page_id => array(page_id, sid, cfg)
 */
function pg_rec_content_record_pages($pages)
{
    $out = array();

    foreach ((array) $pages as $page) {
        foreach ((array) ($page['widgets'] ?? array()) as $w) {
            $cfg = $w['cfg'] ?? null;

            if (!is_array($cfg) || (($cfg['regionType'] ?? '') !== 'form_item_view')) {
                continue;
            }

            $form = !empty($cfg['custom_form_page_id']) ? (int) $cfg['custom_form_page_id'] : (int) ($cfg['form_page_id'] ?? 0);

            if (($form > 0) && !isset($out[$form])) {
                $out[$form] = array('page_id' => (int) $page['page_id'], 'sid' => (int) $w['id'], 'cfg' => $cfg);
            }
        }
    }

    return $out;
}

/**
 * A record as a row of the tab. Pure.
 *
 * @param array $row id, title, reference_code, address_name, live, stamp
 * @return array id, title, address, live, changed
 */
function pg_rec_content_row_out($row)
{
    $title = trim(strip_tags((string) ($row['title'] ?? '')));
    $address = (string) ($row['address_name'] ?? '');

    return array(
        'id' => (int) $row['id'],
        'title' => ($title !== '') ? $title : (string) ($row['reference_code'] ?? ''),
        'address' => ($address !== '') ? $address : (string) ($row['reference_code'] ?? ''),
        'live' => !empty($row['live']),
        'changed' => (int) ($row['stamp'] ?? 0),
    );
}

/**
 * The tab's read: every group with its count and its first rows, or, with
 * `form`, the rows of that group from `offset`. A search keeps only the
 * records whose title or address holds the text and the groups that have
 * one; a group then lists up to PG_REC_CONTENT_PAGE rows.
 *
 * @param array $user validate_user()
 * @param array $req  form, q, offset
 * @param array $io   pg_rec_content_io(): forms, pages, folder_edit, rows
 * @return array status, groups (form_page_id, name, blog, count, page_id, sid, rows, more), without, q
 */
function pg_rec_content_read($user, $req, $io)
{
    $q = pg_rec_content_query($req['q'] ?? '');
    $only = (int) ($req['form'] ?? 0);
    $offset = max(0, (int) ($req['offset'] ?? 0));
    $may = function ($form) use ($user, $io) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_edit.php');

        $role = (int) ($user['role'] ?? 3);

        return pg_rec_edit_may($user, ($role <= 2) || (!empty($user['manage_forms']) && $io['folder_edit']((int) $form['folder_id'], (int) $form['form_page_id'])));
    };
    $set = pg_rec_content_groups($io['forms'](), pg_rec_content_record_pages($io['pages']()), $may);
    $blog = (int) $io['blog']();
    $out = array();

    foreach ($set['groups'] as $g) {
        if (($only > 0) && ($g['form_page_id'] !== $only)) {
            continue;
        }

        $limit = (($only > 0) || ($q !== '')) ? PG_REC_CONTENT_PAGE : PG_REC_CONTENT_FIRST;
        $got = $io['rows']($g, $q, ($only > 0) ? $offset : 0, $limit);

        if (($q !== '') && ((int) $got['count'] === 0)) {
            continue;
        }

        $rows = array_map('pg_rec_content_row_out', (array) $got['rows']);
        $from = ($only > 0) ? $offset : 0;
        $out[] = array(
            'form_page_id' => $g['form_page_id'],
            'name' => $g['form_name'],
            'blog' => $g['form_page_id'] === $blog,
            'count' => (int) $got['count'],
            'page_id' => $g['page_id'],
            'sid' => $g['sid'],
            'rows' => $rows,
            'more' => max(0, (int) $got['count'] - $from - count($rows)),
        );
    }

    return array('status' => 'ok', 'groups' => $out, 'without' => $set['without'], 'q' => $q);
}

/**
 * The readers pg_rec_content_read() runs on, from the database: the
 * collection forms, the design's pages the person may see with their
 * widgets, the edit right on a folder, the blog form and a group's rows.
 *
 * @param array $user
 * @param int   $style_id the open design
 * @return array
 */
function pg_rec_content_io($user, $style_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');

    $style_id = (int) $style_id;

    return array(
        'forms' => function () {
            if (!pg_coll_ready()) {
                return array();
            }

            return (array) db_items(
                "SELECT custom_form_pages.page_id AS form_page_id, custom_form_pages.form_name, page.page_folder AS folder_id
                FROM custom_form_pages
                INNER JOIN page ON page.page_id = custom_form_pages.page_id
                WHERE custom_form_pages.collection = '1'" . pg_designer_not_binned_sql('page.page_folder') . "
                ORDER BY custom_form_pages.page_id");
        },
        'pages' => function () use ($user, $style_id) {
            if ($style_id <= 0) {
                return array();
            }

            $out = array();

            foreach ((array) db_items(
                "SELECT page_id, page_folder FROM page
                WHERE page_style = '" . $style_id . "' AND " . pg_page_visual_design_sql() . pg_designer_not_binned_sql('page.page_folder') . "
                ORDER BY page_id") as $page
            ) {
                if (pg_designer_page_access($page, $user) === 'hidden') {
                    continue;
                }

                $out[] = array('page_id' => (int) $page['page_id'], 'widgets' => pg_sw_page_widgets((int) $page['page_id']));
            }

            return $out;
        },
        'folder_edit' => function ($folder_id, $page_id) {
            return pg_page_edit_access((int) $page_id, (int) $folder_id) === true;
        },
        'blog' => function () {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/blog_form.php');

            return pg_blog_form_page_id();
        },
        'rows' => 'pg_rec_content_rows',
    );
}

/**
 * One group's records, latest change first: the count, and `limit` rows
 * from `offset` with their title (the first Title field), address and
 * whether the record page shows them to a visitor.
 *
 * @param array  $group  pg_rec_content_groups() row
 * @param string $q      pg_rec_content_query()
 * @param int    $offset
 * @param int    $limit
 * @return array count, rows (id, title, reference_code, address_name, live, stamp)
 */
function pg_rec_content_rows($group, $q, $offset, $limit)
{
    $form = (int) $group['form_page_id'];
    $title_field = (int) db_value(
        "SELECT id FROM form_fields
        WHERE page_id = '" . $form . "' AND rss_field = 'title'
        ORDER BY sort_order ASC, id ASC
        LIMIT 1");
    $title_join = ($title_field > 0)
        ? "LEFT JOIN form_data AS title_data ON title_data.id = (
            SELECT MIN(fd.id) FROM form_data AS fd WHERE fd.form_id = forms.id AND fd.form_field_id = '" . $title_field . "')"
        : '';
    $title = ($title_field > 0) ? 'title_data.data' : "''";
    // A record saved for later (the "New post" window makes one) is listed
    // as not live.
    $where = "forms.page_id = '" . $form . "'";
    $like = pg_rec_content_like($q);

    if ($like !== '') {
        $where .= " AND (forms.address_name LIKE '" . e($like) . "'" . (($title_field > 0) ? " OR title_data.data LIKE '" . e($like) . "'" : '') . ')';
    }

    $count = (int) db_value("SELECT COUNT(*) FROM forms $title_join WHERE $where");
    $rows = (array) db_items(
        "SELECT forms.id, forms.reference_code, forms.address_name, forms.complete, $title AS title,
            GREATEST(forms.submitted_timestamp, forms.last_modified_timestamp) AS stamp
        FROM forms
        $title_join
        WHERE $where
        ORDER BY stamp DESC, forms.id DESC
        LIMIT " . max(0, (int) $offset) . ', ' . max(1, (int) $limit));

    $live = pg_rec_content_live($form, $group, $rows);

    foreach ($rows as $i => $row) {
        $rows[$i]['live'] = isset($live[(int) $row['id']]);
    }

    return array('count' => $count, 'rows' => $rows);
}

/**
 * Which of the rows the record page shows to a visitor: a reference code
 * and the record view's filters passed.
 *
 * @param int   $form
 * @param array $group pg_rec_content_groups() row (page_id, cfg)
 * @param array $rows
 * @return array record id => true
 */
function pg_rec_content_live($form, $group, $rows)
{
    $ids = array();

    foreach ((array) $rows as $row) {
        if (((string) $row['reference_code'] !== '') && !empty($row['complete'])) {
            $ids[] = (int) $row['id'];
        }
    }

    if (!$ids) {
        return array();
    }

    $clause = pg_sw_record_filter_clause($form, pg_sw_record_view_filters($group['cfg']), (int) $group['page_id'], true);

    if ($clause['closed']) {
        return array();
    }

    if ($clause['where'] === '') {
        return array_fill_keys($ids, true);
    }

    return array_fill_keys(array_map('intval', (array) db_values(
        "SELECT forms.id FROM forms
        " . $clause['join'] . "
        WHERE forms.page_id = '" . (int) $form . "' AND forms.id IN (" . implode(',', $ids) . ')' . $clause['where'])), true);
}
