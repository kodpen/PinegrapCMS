<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Applications and Decisions tabs of an application programme, one page at a
 * time: which entries of a ranked category a page holds, the address of a
 * page, the search, the counts over all entries and the pager. Loaded with
 * require_once by the programme's screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_decisions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');

// Entries on one page. A Decisions row posts up to three values, so a page
// stays well under PHP's usual limit of 1,000 posted values.
define('PG_APPLICATION_LIST_ROWS', 100);

/**
 * The part of a list a page shows; a page past the end is the last one. Pure.
 *
 * @param int   $total entries in the list
 * @param mixed $page  the page asked for, from 1
 * @return array 'page', 'pages', 'total', 'offset', 'first' and 'last' (from 1; 0 in an empty list)
 */
function pg_application_list_range($total, $page)
{
    $total = max(0, (int) $total);
    $page = pg_list_page_clamp(pg_list_page_number($page), $total, PG_APPLICATION_LIST_ROWS);
    $offset = ($page - 1) * PG_APPLICATION_LIST_ROWS;

    return array(
        'page' => $page,
        'pages' => max(1, (int) ceil($total / PG_APPLICATION_LIST_ROWS)),
        'total' => $total,
        'offset' => $offset,
        'first' => min($total, $offset + 1),
        'last' => min($total, $offset + PG_APPLICATION_LIST_ROWS),
    );
}

/**
 * The end of the address that opens a view of a tab. Pure.
 *
 * @param array $view 'category' or 'filter', and 'query'; null is left out
 * @param int   $page
 * @return string '' or '&name=value…'
 */
function pg_application_list_address(array $view, $page = 1)
{
    $values = array_filter(array('category' => $view['category'] ?? null, 'filter' => $view['filter'] ?? null), 'is_string');

    if ((string) ($view['query'] ?? '') !== '') {
        $values['query'] = (string) $view['query'];
    }

    if ((int) $page > 1) {
        $values['page'] = (int) $page;
    }

    return $values ? '&' . http_build_query($values, '', '&') : '';
}

/**
 * The SQL condition of a search over entries: every word is in the entry's
 * code, or is its number (123 or #123).
 *
 * @param array $terms pg_list_search_terms()
 * @return array array('sql', 'params'); reads application_entries and forms
 */
function pg_application_list_search_where(array $terms)
{
    $parts = array();
    $params = array();

    foreach ($terms as $term) {
        $code = pg_list_search_where(array($term), array('forms.reference_code'));
        $part = $code['sql'];
        $params = array_merge($params, $code['params']);

        if (preg_match('/^#?([0-9]{1,10})$/', (string) $term, $number)) {
            $part .= ' OR application_entries.form_id = ?';
            $params[] = (int) $number[1];
        }

        $parts[] = '(' . $part . ')';
    }

    return array('sql' => implode(' AND ', $parts), 'params' => $params);
}

/**
 * One page of a ranked category: its entries with their ranks, and where the
 * cut-off row stands among them. The ranks and the cut are the category's; a
 * search narrows the rows and draws no cut-off row, as the entries around
 * it are not all there. Pure.
 *
 * @param array      $ranked entry ids in rank order
 * @param array      $rest   entry ids with no rank
 * @param int        $cut    how many of the ranked are in the cut; -1 for no cut
 * @param mixed      $page
 * @param array|null $found  entry id => anything, the entries a search found
 * @return array pg_application_list_range() and 'rows' (entry id => rank, 0
 *               for none), 'cut_at' (the row the cut-off stands before, the
 *               number of rows for after the last, -1 for not on this page),
 *               'cut_page' (0 for no cut-off row)
 */
function pg_application_entries_page(array $ranked, array $rest, $cut, $page, $found = null)
{
    $ranks = array();

    foreach ($ranked as $index => $id) {
        if (($found === null) || isset($found[$id])) {
            $ranks[$id] = $index + 1;
        }
    }

    foreach ($rest as $id) {
        if (($found === null) || isset($found[$id])) {
            $ranks[$id] = 0;
        }
    }

    $range = pg_application_list_range(count($ranks), $page);
    $cut_at = -1;
    $cut_page = 0;

    if (($found === null) && ($cut >= 0) && $ranks) {
        // After the last entry the row belongs to the last page.
        $cut_page = pg_application_list_range($range['total'], intdiv($cut, PG_APPLICATION_LIST_ROWS) + 1)['page'];
        $cut_at = ($cut_page === $range['page']) ? $cut - $range['offset'] : -1;
    }

    return $range + array(
        'rows' => array_slice($ranks, $range['offset'], PG_APPLICATION_LIST_ROWS, true),
        'cut_at' => $cut_at,
        'cut_page' => $cut_page,
    );
}

/**
 * The entries of the programme's current round that a search finds.
 *
 * @param array $program decoded
 * @param array $terms   pg_list_search_terms()
 * @return array|null entry id => entry id; null for no search
 */
function pg_application_entries_found(array $program, array $terms)
{
    $where = pg_application_list_search_where($terms);

    if ($where['sql'] === '') {
        return null;
    }

    $ids = array_map('intval', array_column(_pg_application_rows("SELECT application_entries.id
        FROM application_entries LEFT JOIN forms ON forms.id = application_entries.form_id
        WHERE application_entries.program_id = ? AND application_entries.round = ? AND " . $where['sql'],
        array_merge(array((int) $program['id'], max(1, (int) $program['round'])), $where['params'])), 'id'));

    return array_combine($ids, $ids);
}

/**
 * The codes of some entries.
 *
 * @param array $entry_ids
 * @return array entry id => reference code
 */
function pg_application_entry_codes(array $entry_ids)
{
    if (!$entry_ids) {
        return array();
    }

    return array_column(_pg_application_rows("SELECT application_entries.id, forms.reference_code
        FROM application_entries INNER JOIN forms ON forms.id = application_entries.form_id
        WHERE application_entries.id IN (" . implode(',', array_map('intval', $entry_ids)) . ")"), 'reference_code', 'id');
}

/**
 * The query of pg_application_decision_counts(); its values are the current
 * round twice and the programme.
 *
 * @return string
 */
function pg_application_decision_counts_sql()
{
    return "SELECT COUNT(*) AS all_rounds,
            COALESCE(SUM(CASE WHEN application_entries.round = ? THEN 1 ELSE 0 END), 0) AS this_round,
            COALESCE(SUM(CASE WHEN application_entries.round = ? AND (application_entries.shortlisted = 1 OR application_entries.decision > 0) THEN 1 ELSE 0 END), 0) AS shortlist,
            COALESCE(SUM(CASE WHEN application_entries.decision = 1 THEN 1 ELSE 0 END), 0) AS accepted,
            COALESCE(SUM(CASE WHEN application_entries.decision = 2 THEN 1 ELSE 0 END), 0) AS rejected,
            COALESCE(SUM(CASE WHEN application_entries.decision = 3 THEN 1 ELSE 0 END), 0) AS waitlisted,
            COALESCE(SUM(CASE WHEN application_entries.decision = 4 THEN 1 ELSE 0 END), 0) AS declined
        FROM application_entries
        WHERE application_entries.program_id = ? AND " . pg_application_entry_counts_sql();
}

/**
 * How many entries each filter of the Decisions tab holds and how many have
 * each decision, over the whole programme.
 *
 * @param array $program decoded
 * @return array 'filters' ('shortlist', 'round', 'all' => number) and
 *               'decisions' (decision code 1-4 => number)
 */
function pg_application_decision_counts(array $program)
{
    $round = max(1, (int) $program['round']);
    $rows = _pg_application_rows(pg_application_decision_counts_sql(), array($round, $round, (int) $program['id']));
    $row = $rows ? array_map('intval', $rows[0]) : array();

    return array(
        'filters' => array('shortlist' => $row['shortlist'] ?? 0, 'round' => $row['this_round'] ?? 0, 'all' => $row['all_rounds'] ?? 0),
        'decisions' => array(1 => $row['accepted'] ?? 0, 2 => $row['rejected'] ?? 0, 3 => $row['waitlisted'] ?? 0, 4 => $row['declined'] ?? 0),
    );
}

/**
 * The categories in which somebody is on the waitlist, whatever the round.
 *
 * @param array $program decoded
 * @return array category => category
 */
function pg_application_waitlist_categories(array $program)
{
    return array_column(_pg_application_rows("SELECT DISTINCT category FROM application_entries WHERE program_id = ? AND decision = 3", array((int) $program['id'])), 'category', 'category');
}

/**
 * Which of some declined entries have had their place given to the next on
 * the waitlist: pg_application_waitlist_called() for a page at once.
 *
 * @param array $entry_ids
 * @return array entry id => entry id
 */
function pg_application_waitlist_called_among(array $entry_ids)
{
    if (!$entry_ids) {
        return array();
    }

    return array_column(_pg_application_rows("SELECT DISTINCT entity_id FROM audit_log
        WHERE entity_type = 'application_entry' AND action = 'waitlist_call' AND entity_id IN (" . implode(',', array_map('intval', $entry_ids)) . ")"), 'entity_id', 'entity_id');
}

/**
 * "1–100 of 20,000" with Previous and Next under a tab's table; '' when the
 * list is one page and nothing is searched.
 *
 * @param string $url   the tab's address, ending in the view's name
 * @param array  $view  as pg_application_list_address() takes it
 * @param array  $range pg_application_list_range()
 * @return string
 */
function pg_application_list_pager_html($url, array $view, array $range)
{
    if (($range['total'] === 0) || (($range['pages'] < 2) && ((string) ($view['query'] ?? '') === ''))) {
        return '';
    }

    $link = function ($page, $label, $icon) use ($url, $view, $range) {
        if (($page < 1) || ($page > $range['pages'])) {
            return '<span class="pg-icon-button pg-icon-button-sm disabled" aria-hidden="true"><i class="bi ' . $icon . '"></i></span>';
        }

        return '<a class="pg-icon-button pg-icon-button-sm" href="' . h($url . pg_application_list_address($view, $page)) . '" aria-label="' . h($label) . '" title="' . h($label) . '" data-pg-ap-leave><i class="bi ' . $icon . '" aria-hidden="true"></i></a>';
    };

    return '<nav class="d-flex align-items-center justify-content-end gap-2 mb-5" aria-label="' . h(lang('Pages')) . '">'
        . '<span class="pg-text-meta me-1">' . h(lang(array('string' => '{var:1}–{var:2} of {var:3}', 'vars' => array(pg_format_number($range['first'], 0), pg_format_number($range['last'], 0), pg_format_number($range['total'], 0))))) . '</span>'
        . (($range['pages'] > 1) ? $link($range['page'] - 1, lang('Previous page'), 'bi-chevron-left') . $link($range['page'] + 1, lang('Next page'), 'bi-chevron-right') : '')
        . '</nav>';
}

/**
 * The search box over a tab's table: a GET form that opens the first page of
 * what is found within the category or filter shown.
 *
 * @param int    $program_id
 * @param string $tab  'entries' or 'decisions'
 * @param array  $view as pg_application_list_address() takes it
 * @return string
 */
function pg_application_list_search_html($program_id, $tab, array $view)
{
    $hidden = '';

    foreach (array('id' => (int) $program_id, 'view' => $tab, 'category' => $view['category'] ?? null, 'filter' => $view['filter'] ?? null) as $name => $value) {
        $hidden .= ($value !== null) ? '<input type="hidden" name="' . $name . '" value="' . h($value) . '">' : '';
    }

    return '<form method="get" action="edit_application_program.php" role="search" class="pg-fn-search" data-pg-ap-leave>' . $hidden
        . '<label class="pg-input pg-input-sm w-100"><i class="bi bi-search" aria-hidden="true"></i><input type="search" name="query" value="' . h($view['query'] ?? '') . '" maxlength="200" placeholder="' . h(lang('Find an application by its code')) . '" aria-label="' . h(lang('Find an application by its code')) . '" autocomplete="off"></label></form>';
}
