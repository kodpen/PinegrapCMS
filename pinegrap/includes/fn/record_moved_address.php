<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The old address of a record that moved to another page (#19424): a form
 * whose records are shown by several record pages, each held to a filter (a
 * free article and one for subscribers), moves a record from one page to
 * the other when the field changes. A link sent before still names the page
 * it left, whose filters keep the record out: that page sends the visitor on
 * to the live page that shows the record, instead of answering 404.
 *
 * Which pages count, and for whom, is pg_record_moved_pick(). A page the
 * visitor may not open is named only while a list open to everyone links
 * this very record there: the redirect then tells nothing the site does not
 * show already, and the page itself asks for its sign-in. A record that is
 * only on such a page without a public list (an editors' desk) answers 404,
 * as an unknown one.
 *
 * Loaded by get_page.php and pg_sw_route_record_address() for a record page
 * alone, with the visual editor's widgets already there.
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
 * The page a moved record's old address leads to, of the live pages whose
 * record view shows it. Pure.
 *
 * - A page in a public folder counts for everyone, and so does one in a
 *   guest or registration folder, where anyone gets in by signing up.
 * - A page in a private or membership folder counts while a list open to
 *   everyone links the record there, or when the visitor may open it. Staff
 *   may open every page, so for them that alone does not count: the record
 *   is drawn on the page asked for, marked not live.
 * - A page whose view has no filter of its own shows every record of the
 *   form, a hidden one too (an e-mail's page, a desk): it counts only while
 *   a public list links the record there.
 * - The first in this order: open before sign-up before closed, then a page
 *   a public list links the record to (the address lists, feeds and the
 *   sitemap name), then the lowest page id (pg_ap_record_page()'s order).
 *
 * @param array $pages rows with page_id, access (the folder's access type),
 *                     filtered (bool: its view has filters), listed (bool),
 *                     opens (bool: this visitor may open it)
 * @param bool  $staff the person may edit the form's records
 * @return array|null the row, null for none
 */
function pg_record_moved_pick(array $pages, $staff)
{
    $best = null;
    $best_rank = null;

    foreach ($pages as $page) {
        $access = (string) ($page['access'] ?? '');
        $listed = !empty($page['listed']);

        if (!$listed && empty($page['filtered'])) {
            continue;
        }

        if ($access === 'public') {
            $door = 0;
        } elseif (($access === 'guest') || ($access === 'registration')) {
            $door = 1;
        } elseif ($listed || (!$staff && !empty($page['opens']))) {
            $door = 2;
        } else {
            continue;
        }

        $rank = array($door, $listed ? 0 : 1, (int) $page['page_id']);

        if (($best === null) || ($rank < $best_rank)) {
            $best = $page;
            $best_rank = $rank;
        }
    }

    return $best;
}

/**
 * Whether a record view may send a record it keeps out to another page, or
 * take one in: it shows the same records to every visitor. Pure.
 *
 * @param mixed $cfg the Form Item View widget's settings
 * @return bool
 */
function pg_record_moved_view_counts($cfg)
{
    return is_array($cfg) && pg_sw_form_widget_public($cfg) && !pg_sw_filters_compare_viewer(pg_sw_record_view_filters($cfg));
}

/**
 * Of a record view's filters, the ones that hold a date to today: a record
 * planned for later, or whose day is over, is kept out by one of them. Pure.
 *
 * @param array $filters pg_sw_record_view_filters()
 * @return array
 */
function pg_record_moved_date_filters(array $filters)
{
    return array_values(array_filter($filters, function ($filter) {
        return ((string) ($filter['value'] ?? '') === '')
            && in_array((string) ($filter['dynamic_value'] ?? ''), array('current date', 'current date and time', 'current time', 'days ago'), true);
    }));
}

/**
 * The live standard pages whose layout names one of the components: not in
 * an archived folder, the Recycle Bin or the drafts, and not past the time
 * they leave the site at. In page id order.
 *
 * @param array $component_ids shared_components.id
 * @return array rows with page_id, page_name, page_folder
 */
function pg_record_moved_live_pages(array $component_ids)
{
    if (!$component_ids) {
        return array();
    }

    $ended = pg_page_schedule_ready() ? " AND ((page.unpublish_at = 0) OR (page.unpublish_at > '" . time() . "'))" : '';
    $rows = db_items(
        "SELECT page.page_id, page.page_name, page.page_folder
         FROM page
         INNER JOIN folder ON page.page_folder = folder.folder_id
         INNER JOIN style ON page.page_style = style.style_id
         WHERE page.page_type = 'standard' AND folder.folder_archived = '0'" . pg_designer_not_binned_sql('page.page_folder') . $ended . "
            AND " . pg_ap_tree_names_sql(pg_page_tree_sql_expr(), $component_ids) . "
         ORDER BY page.page_id");
    $live = array();

    foreach ((array) $rows as $row) {
        if (is_array($row) && !pg_page_is_draft((int) $row['page_folder'])) {
            $live[] = $row;
        }
    }

    return $live;
}

/**
 * The detail pages the lists open to everyone link one record to: a public
 * list of the form, on a live page of a public folder, whose own filters and
 * its detail page's let the record through.
 *
 * @param int $form_page_id
 * @param int $form_id
 * @param array $views detail page id => its record view's settings
 * @return array detail page id => true
 */
function pg_record_moved_listed($form_page_id, $form_id, array $views)
{
    $lists = array();

    foreach ((array) db_items(
        "SELECT id, system_region_config FROM shared_components
         WHERE system_region_config LIKE '%\"detail_page_id\"%'") as $row) {
        $cfg = json_decode((string) $row['system_region_config'], true);

        if (is_array($cfg) && in_array($cfg['regionType'] ?? '', pg_sw_form_list_types(), true)
            && isset($views[(int) ($cfg['detail_page_id'] ?? 0)])
            && pg_sw_form_widget_public($cfg) && !pg_sw_filters_compare_viewer(pg_sw_record_view_filters($cfg))
            && (pg_sw_form_widget_form_page_id($cfg) === $form_page_id)
        ) {
            $lists[(int) $row['id']] = $cfg;
        }
    }

    $listed = array();

    foreach (pg_record_moved_live_pages(array_keys($lists)) as $page) {
        if (get_access_control_type((int) $page['page_folder']) !== 'public') {
            continue;
        }

        // The tree is asked again: the query's pattern also matches a
        // longer component id.
        foreach (pg_sw_page_widgets((int) $page['page_id']) as $widget) {
            $cfg = $lists[(int) $widget['id']] ?? null;
            $detail = (int) ($cfg['detail_page_id'] ?? 0);

            if (($cfg === null) || isset($listed[$detail])) {
                continue;
            }

            $clause = pg_sw_list_record_filter_clause($form_page_id, $cfg, $views[$detail], $detail);

            if ((int) db_value(
                "SELECT COUNT(*) FROM forms " . $clause['join'] . "
                 WHERE forms.id = '" . (int) $form_id . "' AND forms.page_id = '" . (int) $form_page_id . "'
                   AND forms.complete = 1 " . $clause['where']) > 0) {
                $listed[$detail] = true;
            }
        }
    }

    return $listed;
}

/**
 * The live pages whose first record view, the one their addresses name, shows
 * a form's records and may take a moved one in, with what holds for every
 * record of the form. Read once per form and request.
 *
 * Finding them is nearly all the time a moved record's answer takes, so an
 * address that names no record asks for them too, before its 404: how long
 * the answer takes does not tell a record kept out from none at all. An
 * address whose record the page shows never asks.
 *
 * @param int $form_page_id
 * @return array page id => array(page: a row for pg_record_moved_pick() and
 *               page_name, cfg: the record view's settings)
 */
function pg_record_moved_pages($form_page_id)
{
    static $cache = array();

    $form_page_id = (int) $form_page_id;

    if (isset($cache[$form_page_id])) {
        return $cache[$form_page_id];
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');

    $pages = array();

    foreach (pg_record_moved_live_pages(pg_ap_record_view_ids($form_page_id)) as $row) {
        $id = (int) $row['page_id'];
        $view = pg_sw_page_widget($id, 'form_item_view');

        if (!$view || (pg_sw_form_widget_form_page_id($view['cfg']) !== $form_page_id) || !pg_record_moved_view_counts($view['cfg'])) {
            continue;
        }

        $pages[$id] = array(
            'page' => array(
                'page_id' => $id,
                'page_name' => (string) $row['page_name'],
                'access' => (string) get_access_control_type((int) $row['page_folder']),
                'filtered' => (bool) pg_sw_record_view_filters($view['cfg']),
                'listed' => false,
                'opens' => (bool) check_view_access((int) $row['page_folder']),
            ),
            'cfg' => $view['cfg'],
        );
    }

    return $cache[$form_page_id] = $pages;
}

/**
 * Where a record that a page's record view keeps out is shown now, for this
 * visitor: the page (pg_record_moved_pick()) and the record's address on it.
 * null when the page shows the record after all, when its view is closed for
 * another reason (a missing field, a failed query, a view of the visitor's
 * own records), when the record waits for its date or its day is over, when
 * the form is switched off, and when no other page counts.
 *
 * The page answered with passes the record itself, so it never sends the
 * visitor on: two pages cannot send a visitor back and forth.
 *
 * @param int $page_id      the page asked for
 * @param int $form_page_id the custom form's page
 * @param int $form_id      the record
 * @return array|null address (from the site's root, under the visitor's
 *                    language), opens (bool: this visitor may open the page)
 */
function pg_record_moved_target($page_id, $form_page_id, $form_id)
{
    static $cache = array();

    $page_id = (int) $page_id;
    $form_page_id = (int) $form_page_id;
    $form_id = (int) $form_id;
    $key = $page_id . '|' . $form_page_id . '|' . $form_id;

    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    $cache[$key] = null;

    if (($page_id <= 0) || ($form_page_id <= 0) || ($form_id <= 0)) {
        return null;
    }

    $shows_form = function ($cfg) use ($form_page_id) {
        return pg_sw_form_widget_form_page_id($cfg) === $form_page_id;
    };
    $state = function ($cfg, $on_page_id) use ($form_page_id, $form_id) {
        return pg_sw_record_filter_state($form_page_id, pg_sw_record_view_filters($cfg), $form_id, $on_page_id, pg_sw_record_view_complete_only($cfg));
    };
    $kept_out = false;

    foreach (pg_sw_page_widgets($page_id) as $widget) {
        if ((($widget['cfg']['regionType'] ?? '') !== 'form_item_view') || !$shows_form($widget['cfg'])) {
            continue;
        }

        if (!pg_record_moved_view_counts($widget['cfg']) || ($state($widget['cfg'], $page_id) !== 'rows')) {
            return null;
        }

        // Before what the record itself says (pg_record_moved_pages()).
        $candidates = pg_record_moved_pages($form_page_id);
        // Not moved but not on the site at this time: no other page is asked
        // for it.
        $dates = pg_record_moved_date_filters(pg_sw_record_view_filters($widget['cfg']));

        if ($dates && (pg_sw_record_filter_state($form_page_id, $dates, $form_id, $page_id) !== 'pass')) {
            return null;
        }

        $kept_out = true;
    }

    if (!$kept_out) {
        return null;
    }

    $record = db_item(
        "SELECT forms.id, forms.reference_code, forms.address_name
         FROM forms
         INNER JOIN custom_form_pages ON custom_form_pages.page_id = forms.page_id
         WHERE forms.id = '" . $form_id . "' AND forms.page_id = '" . $form_page_id . "'
           AND forms.complete = 1 AND forms.reference_code != '' AND custom_form_pages.enabled = 1");

    if (!is_array($record) || empty($record['id'])) {
        return null;
    }

    $pages = array();
    $views = array();

    foreach ($candidates as $id => $candidate) {
        if (($id !== $page_id) && ($state($candidate['cfg'], $id) === 'pass')) {
            $views[$id] = $candidate['cfg'];
            $pages[$id] = $candidate['page'];
        }
    }

    if (!$pages) {
        return null;
    }

    $only = reset($pages);

    // One open page with filters needs no look at the lists: it is the answer.
    if ((count($pages) > 1) || ($only['access'] !== 'public') || !$only['filtered']) {
        foreach (array_keys(pg_record_moved_listed($form_page_id, $form_id, $views)) as $id) {
            $pages[$id]['listed'] = true;
        }
    }

    $page = pg_record_moved_pick($pages, pg_sw_can_edit_submitted_forms($form_page_id));

    if ($page === null) {
        return null;
    }

    // A name two records hold opens the older one: the code names this one.
    $pretty = pg_sw_record_named_on_page($page['page_id'], $form_page_id);

    if ($pretty && ((string) $record['address_name'] !== '')) {
        $named = pg_sw_record_by_address($form_page_id, $record['address_name']);
        $pretty = $named && ((int) $named['id'] === $form_id);
    }

    return $cache[$key] = array(
        'address' => pg_sw_record_url($page['page_name'], $record['reference_code'], $record['address_name'], $pretty,
            defined('LANGUAGE_PATH') ? LANGUAGE_PATH : null),
        'opens' => $page['opens'],
    );
}

/**
 * The record a record page's address names, today or by a name it had before
 * (form_old_address), when it is shown on another page now; null otherwise,
 * and the name answers as an unknown one.
 *
 * @param int    $page_id
 * @param int    $form_page_id
 * @param string $segment the name asked for
 * @return array|null id, reference_code, address_name
 */
function pg_record_moved_by_name($page_id, $form_page_id, $segment)
{
    // As long an answer for a name nobody has (pg_record_moved_pages()).
    pg_record_moved_pages($form_page_id);

    $record = pg_sw_record_by_address($form_page_id, $segment);

    if (!$record && function_exists('pg_record_old_address_record')) {
        $record = pg_record_old_address_record($form_page_id, $segment);
    }

    return ($record && (pg_record_moved_target($page_id, $form_page_id, $record['id']) !== null)) ? $record : null;
}

/**
 * The header lines of the redirect. 302 and kept by nobody: the record may
 * move back, and who is sent on depends on the visitor. Pure.
 *
 * @param string $location the full address
 * @return array
 */
function pg_record_moved_headers($location)
{
    return array('Cache-Control: private, no-store', 'Location: ' . $location);
}

/**
 * get_page.php, before the page's folder is asked: a record page asked for a
 * record (?r=, or the name the router put there) that its filters keep out
 * and another live page shows sends the visitor there, the visitor's query
 * kept. Before the folder, so that an article that left the subscribers'
 * page opens for everyone; the target page asks its own.
 *
 * @param int $page_id
 */
function pg_record_moved_redirect($page_id)
{
    $code = (isset($_GET['r']) && is_string($_GET['r'])) ? trim($_GET['r']) : '';

    if (($code === '') || (strlen($code) > 100) || headers_sent() || pg_preview_as_current()
        || !in_array($_SERVER['REQUEST_METHOD'] ?? '', array('GET', 'HEAD'), true)) {
        return;
    }

    $view = pg_sw_page_widget($page_id, 'form_item_view');
    $form_page_id = $view ? (int) pg_sw_form_widget_form_page_id($view['cfg']) : 0;

    if ($form_page_id <= 0) {
        return;
    }

    $form_id = (int) db_value("SELECT id FROM forms WHERE page_id = '" . $form_page_id . "' AND reference_code = '" . e($code) . "' LIMIT 1");

    // As long an answer for a code nobody has.
    if ($form_id <= 0) {
        pg_record_moved_pages($form_page_id);
        return;
    }

    $target = pg_record_moved_target($page_id, $form_page_id, $form_id);

    if ($target === null) {
        return;
    }

    // A short link that led here counts its visit where its destination lets
    // the visitor in: here, when the page that shows the record does.
    if ($target['opens'] && function_exists('pg_short_link_answer_open')) {
        pg_short_link_answer_open();
    }

    $get = $_GET;
    unset($get['r']);

    foreach (pg_record_moved_headers(URL_SCHEME . HOSTNAME . pg_record_address_redirect_location($target['address'], $get)) as $line) {
        header($line, true, 302);
    }

    exit();
}
