<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Next up card: what the open modules are waiting for, one row per
 * kind of work with a module tag, a toned note and an action opening the
 * list or record where it is done. A row goes away by itself once the work
 * is done, because every row is a count read when the card is drawn.
 *
 * Sources: form submissions of the last 24 hours not answered, comments waiting for
 * moderation, pages with a critical SEO score, accessibility issues, the
 * person's overdue Workspace tasks and the approvals waiting on them; the
 * shop's refunds, unshipped orders and products out of stock or running low,
 * as the Operations Desk counts them; overdue sales invoices, as the ERP
 * dashboard counts them; and draft pages ready to publish. Each is read as
 * the tile figure or the old dashboard's widget reads the same rows, behind
 * the same gate. Under the rows a quiet line names the orders and the
 * submissions that wait from before those windows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/figures.php');

/**
 * At most this many rows: the card is a short list, not a report.
 */
if (!defined('PG_DASHBOARD_V2_QUEUE_ROWS')) {
    define('PG_DASHBOARD_V2_QUEUE_ROWS', 6);
}

/**
 * The note under "running low": what the products are low by. Pure but for
 * lang().
 *
 * @param int  $threshold the shop's threshold, 0 for none
 * @param bool $minimums  whether products have a minimum of their own
 * @return string
 */
function pg_dashboard_v2_queue_low_note($threshold, $minimums)
{
    $left = pg_format_number((int) $threshold, 0);

    if (!$minimums) {
        return lang(array('string' => '{var:1} or fewer left', 'vars' => $left));
    }

    return ((int) $threshold > 0)
        ? lang(array('string' => 'At or under their minimum, or {var:1} or fewer left', 'vars' => $left))
        : lang('At or under their minimum');
}

/**
 * The rows from the counts, most urgent first. Pure.
 *
 * @param array $counts source => array of its numbers and url, or null when
 *                      the person may not see the source; sources: forms
 *                      (count, oldest, url), comments (count), seo (critical,
 *                      average), a11y (issues, pages), overdue (count, open),
 *                      approvals (count, url), refunds (count, owed, late,
 *                      url), unshipped (count, packages, late, url), stock
 *                      (out, low, threshold), invoices (count, owed, days),
 *                      drafts (count, title, url); owed is money as text
 * @param int   $limit
 * @return array rows: module, tag, text, note, tone, action, url
 */
function pg_dashboard_v2_queue_rows($counts, $limit = PG_DASHBOARD_V2_QUEUE_ROWS)
{
    $tags = array(
        'form'    => lang('Form'),
        'content' => lang('Content'),
        'team'    => lang('Team'),
        'shop'    => lang('Shop'),
        'erp'     => lang('Accounting'),
    );

    $n = function ($source, $name) use ($counts) {
        return isset($counts[$source]) && is_array($counts[$source]) ? (int) ($counts[$source][$name] ?? 0) : 0;
    };
    $text = function ($source, $name) use ($counts) {
        return isset($counts[$source]) && is_array($counts[$source]) ? (string) ($counts[$source][$name] ?? '') : '';
    };
    $url = function ($source, $default) use ($counts) {
        $value = isset($counts[$source]['url']) ? (string) $counts[$source]['url'] : '';
        return ($value !== '') ? $value : $default;
    };
    $number = function ($value) {
        return pg_format_number((int) $value, 0);
    };
    $suffix = function ($value) {
        return array(((int) $value === 1) ? '' : 's');
    };
    $row = function ($module, $text, $note, $tone, $action, $link) use ($tags) {
        return array(
            'module' => $module,
            'tag'    => $tags[$module],
            'text'   => $text,
            'note'   => $note,
            'tone'   => $tone,
            'action' => $action,
            'url'    => $link,
        );
    };

    $rows = array();

    if ($n('overdue', 'count') > 0) {
        $count = $n('overdue', 'count');
        $rows[] = $row('team',
            lang(array('string' => '{var:1} overdue task{suffix:1}', 'vars' => $number($count), 'suffix' => $suffix($count))),
            lang(array('string' => '{var:1} open in all', 'vars' => $number(max($count, $n('overdue', 'open'))))),
            'bad', lang('Open it'), 'workspace_tasks.php');
    }

    if ($n('seo', 'critical') > 0) {
        $count = $n('seo', 'critical');
        $rows[] = $row('content',
            lang(array('string' => '{var:1} page{suffix:1} with a critical SEO score', 'vars' => $number($count), 'suffix' => $suffix($count))),
            lang(array('string' => 'Average score {var:1}', 'vars' => $number($n('seo', 'average')))),
            'bad', lang('Show'), 'view_pages.php?filter=seo_critical');
    }

    if ($n('approvals', 'count') > 0) {
        $count = $n('approvals', 'count');
        $rows[] = $row('team',
            lang(array('string' => '{var:1} approval{suffix:1} waiting on you', 'vars' => $number($count), 'suffix' => $suffix($count))),
            lang('Workspace'),
            'warn', lang('Approve'), $url('approvals', 'workspace.php'));
    }

    if ($n('forms', 'count') > 0) {
        $count = $n('forms', 'count');
        $oldest = $n('forms', 'oldest');
        $rows[] = $row('form',
            lang(array('string' => '{var:1} form submission{suffix:1} not answered in the last 24 hours', 'vars' => $number($count), 'suffix' => $suffix($count))),
            ($oldest > 0) ? lang(array('string' => 'oldest {var:1}', 'vars' => get_relative_time(array('timestamp' => $oldest, 'format' => 'plain_text')))) : '',
            'warn', lang('Reply'), $url('forms', 'view_submitted_forms.php'));
    }

    if ($n('comments', 'count') > 0) {
        $count = $n('comments', 'count');
        $rows[] = $row('content',
            lang(array('string' => '{var:1} comment{suffix:1} waiting for moderation', 'vars' => $number($count), 'suffix' => $suffix($count))),
            lang('Not shown on the site until approved'),
            'warn', lang('Moderate'), 'view_comments.php?verified=&questions=');
    }

    if ($n('a11y', 'issues') > 0) {
        $count = $n('a11y', 'issues');
        $pages = $n('a11y', 'pages');
        $rows[] = $row('content',
            lang(array('string' => '{var:1} accessibility issue{suffix:1}', 'vars' => $number($count), 'suffix' => $suffix($count))),
            lang(array('string' => 'on {var:1} page{suffix:1}', 'vars' => $number($pages), 'suffix' => $suffix($pages))),
            'plain', lang('Show'), 'view_accessibility.php');
    }

    if ($n('refunds', 'count') > 0) {
        $count = $n('refunds', 'count');
        $rows[] = $row('shop',
            lang(array('string' => '{var:1} refund{suffix:1} waiting', 'vars' => $number($count), 'suffix' => $suffix($count))),
            lang(array('string' => '{var:1} to pay back', 'vars' => $text('refunds', 'owed'))),
            $n('refunds', 'late') ? 'bad' : 'warn', lang('Pay back'), $url('refunds', 'view_orders.php'));
    }

    if ($n('unshipped', 'count') > 0) {
        $count = $n('unshipped', 'count');
        $packages = $n('unshipped', 'packages');
        $rows[] = $row('shop',
            lang(array('string' => '{var:1} order{suffix:1} not shipped', 'vars' => $number($count), 'suffix' => $suffix($count))),
            $n('unshipped', 'late')
                ? lang('Waiting for more than two days')
                : lang(array('string' => '{var:1} package{suffix:1}', 'vars' => $number($packages), 'suffix' => $suffix($packages))),
            $n('unshipped', 'late') ? 'bad' : 'warn', lang('Ship'), $url('unshipped', 'view_orders.php'));
    }

    if ($n('stock', 'out') > 0) {
        $count = $n('stock', 'out');
        $rows[] = $row('shop',
            lang(array('string' => '{var:1} product{suffix:1} out of stock', 'vars' => $number($count), 'suffix' => $suffix($count))),
            lang('Not selling'),
            'bad', lang('Add stock'), 'view_products.php?filter=out_of_stock_products&quick=1');
    }

    if ($n('stock', 'low') > 0) {
        $count = $n('stock', 'low');
        $rows[] = $row('shop',
            lang(array('string' => '{var:1} product{suffix:1} running low', 'vars' => $number($count), 'suffix' => $suffix($count))),
            pg_dashboard_v2_queue_low_note($n('stock', 'threshold'), $n('stock', 'minimums') > 0),
            'warn', lang('Add stock'), 'view_products.php?filter=low_stock_products&quick=1');
    }

    if ($n('invoices', 'count') > 0) {
        $count = $n('invoices', 'count');
        $days = $n('invoices', 'days');
        // An open line of an opening balance is no invoice: the row then says
        // documents and leads to the aging report. No reminder goes out for a
        // line before the software update has run.
        $lines = $n('invoices', 'lines') > 0;
        $rows[] = $row('erp',
            $lines
                ? lang(array('string' => '{var:1} document(s) past due', 'vars' => $number($count)))
                : lang(array('string' => '{var:1} overdue invoice{suffix:1}', 'vars' => $number($count), 'suffix' => $suffix($count))),
            lang(array('string' => '{var:1} past due, the oldest by {var:2} day{suffix:1}', 'vars' => array($text('invoices', 'owed'), $number($days)), 'suffix' => $suffix($days))),
            'bad', ($lines && !$n('invoices', 'reminded')) ? lang('Show') : lang('Remind'), $lines ? 'erp_aging.php?direction=sales' : 'erp_invoices.php?filter=overdue&direction=sales');
    }

    if ($n('drafts', 'count') > 0) {
        $count = $n('drafts', 'count');
        $title = $text('drafts', 'title');
        $rows[] = $row('content',
            (($count === 1) && ($title !== ''))
                ? lang(array('string' => '“{var:1}” is ready to publish', 'vars' => $title))
                : lang(array('string' => '{var:1} draft page{suffix:1} ready to publish', 'vars' => $number($count), 'suffix' => $suffix($count))),
            lang('Draft · Page Design Studio'),
            'plain', lang('Publish'), $url('drafts', 'view_system_styles.php'));
    }

    // Most urgent first, each tone in the order the sources were added
    // (usort() keeps equal rows in order only from PHP 8.0).
    $weight = array('bad' => 0, 'warn' => 1, 'plain' => 2);
    $keys = array_keys($rows);
    usort($keys, function ($a, $b) use ($rows, $weight) {
        $order = $weight[$rows[$a]['tone']] - $weight[$rows[$b]['tone']];
        return ($order !== 0) ? $order : ($a - $b);
    });

    $sorted = array();
    foreach ($keys as $key) {
        $sorted[] = $rows[$key];
    }

    return array_slice($sorted, 0, max(1, (int) $limit));
}

/**
 * The counts behind the rows, each source behind its gate; null for a
 * source the person may not see.
 *
 * @param array $user
 * @return array
 */
function pg_dashboard_v2_queue_counts($user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');

    $now = time();
    $counts = array_fill_keys(array('forms', 'comments', 'seo', 'a11y', 'overdue', 'approvals',
        'refunds', 'unshipped', 'stock', 'invoices', 'drafts', 'older_forms', 'older_orders'), null);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/older_waiting.php');

    // Submitted Forms' gate (role < 3 or the forms right), as the Form
    // submissions card: the count keeps to the folders a user may edit.
    if (pg_dashboard_v2_gate('submitted_forms', $user)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
        $waiting = pg_submitted_form_list_waiting($user, $now);
        $counts['forms'] = array(
            'count'  => $waiting['count'],
            'oldest' => $waiting['oldest'],
            // The list opened on the set that was counted: every form, Not
            // answered and the last 24 hours (pg_submitted_form_list_filter()),
            // the date range by submission around them, no other filter.
            'url'    => pg_dashboard_list_url('view_submitted_forms.php', array(
                'advanced_filters' => 'false',
                'custom_form'      => '[All]',
                'query'            => '',
                'date_type'        => 'submitted',
                'unread'           => '0',
                'payment'          => 'any',
                'answered'         => 'no',
                'recent'           => '1',
                'sender'           => 'any'), $now - 86400, $now),
        );
        $counts['older_forms'] = pg_older_forms_line($user, $now);
    }

    if (pg_dashboard_v2_figure_gate('staff', $user)) {
        // As the Comment Moderation widget counts them for a staff role:
        // comments on pages in the Recycle Bin are not waiting for anyone.
        $counts['comments'] = array('count' => (int) db_value(
            "SELECT COUNT(*) FROM comments LEFT JOIN page ON comments.page_id = page.page_id
            WHERE comments.published = '0'" . pg_comment_live_page_sql(pg_recycle_bin_folder_ids())));

        $seo = pg_dashboard_v2_figure_raw('seo', $user);
        $counts['seo'] = array('critical' => (int) $seo['critical'], 'average' => (int) $seo['average']);

        $a11y = pg_dashboard_v2_figure_raw('a11y', $user);
        $counts['a11y'] = array('issues' => (int) $a11y['issues'], 'pages' => (int) $a11y['pages']);
    }

    if (pg_dashboard_v2_gate('workspace', $user)) {
        $signals = pg_dashboard_v2_ws_signals($user);
        $counts['overdue'] = array('count' => (int) ($signals['overdue'] ?? 0), 'open' => (int) ($signals['open'] ?? 0));
        $counts['approvals'] = array('count' => (int) ($signals['approvals'] ?? 0), 'url' => (string) ($signals['approval_url'] ?? ''));
    }

    // The Operations Desk's own counts, behind its gate (widget 9).
    if (pg_dashboard_v2_gate('shop', $user)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_9.php');

        // Refunds: every type of order, from the oldest one waiting, as the
        // lane's "more waiting" link opens the list.
        if (pg_schema_has('orders', 'refund_status')) {
            $refunds = pg_dashboard_ops_refund_summary();
            $counts['refunds'] = array(
                'count' => $refunds['count'],
                'owed'  => pg_dashboard_v2_money($refunds['owed']),
                // Waiting from the cancellation, not the order date.
                'late'  => (int) pg_dashboard_ops_refund_late($refunds['waiting_since'], $now),
                'url'   => pg_dashboard_list_url('view_orders.php', array(
                    'reset'  => 'true',
                    'status' => 'refund_pending',
                    'type'   => 'any'), ($refunds['oldest'] > 0) ? $refunds['oldest'] : $now, $now),
            );
        }

        if (defined('ECOMMERCE_SHIPPING') && (ECOMMERCE_SHIPPING === true)) {
            $shipping = pg_dashboard_ops_shipping_summary();
            $counts['unshipped'] = array(
                'count'    => $shipping['orders'],
                'packages' => $shipping['packages'],
                'late'     => (int) $shipping['late'],
                'url'      => pg_dashboard_ops_shipping_list_url($shipping['window_days'], $now),
            );
            $counts['older_orders'] = pg_older_orders_line(pg_dashboard_ops_shipping_scope()['since']);
        }

        $stock = pg_dashboard_ops_stock_counts();
        $counts['stock'] = array(
            'out'       => $stock['out'],
            'low'       => $stock['low'],
            'threshold' => pg_product_stock_threshold(),
            'minimums'  => pg_product_stock_minimums_used(),
        );
    }

    // Overdue sales invoices and open lines of opening balances, read as the
    // ERP dashboard's card reads them, for whoever may open the ERP.
    if (defined('ERP_ENABLED') && ERP_ENABLED && (((int) $user['role'] < 3) || !empty($user['manage_erp']))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

        $overdue = pg_dashboard_v2_queue_overdue(date('Y-m-d', $now));
        $counts['invoices'] = array(
            'lines' => count(array_filter(array_column($overdue, 'opening_txn_id'))),
            'reminded' => erp_overdue_lines_ready() ? 1 : 0,
            'count' => count($overdue),
            'owed'  => erp_money_out(array_sum(array_column($overdue, 'open_base'))),
            'days'  => empty($overdue) ? 0 : max(array_map('intval', array_column($overdue, 'days'))),
        );
    }

    // Drafts: only a designer can publish one. A draft with a time of its
    // own goes on the site by itself, so it is not waiting for anyone.
    if (pg_dashboard_v2_gate('designer', $user) && pg_page_draft_ready() && (pg_page_draft_folder_id(false) > 0)) {
        $scheduled = pg_schema_has('page', 'publish_at');
        $where = "page.page_folder = '" . (int) pg_page_draft_folder_id(false) . "'"
            . ($scheduled ? " AND (COALESCE(page.publish_at, 0) <= " . (int) $now . ")" : '');

        $count = (int) db_value("SELECT COUNT(*) FROM page WHERE " . $where);
        $counts['drafts'] = array('count' => $count, 'title' => '', 'url' => '');

        if ($count === 1) {
            $page = db_item("SELECT page.page_id, page.page_name, page.page_title FROM page WHERE " . $where);
            if ($page) {
                $title = trim((string) $page['page_title']);
                $counts['drafts']['title'] = ($title !== '') ? $title : (string) $page['page_name'];
                $counts['drafts']['url'] = pg_page_edit_url_by_id((int) $page['page_id']);
            }
        }
    }

    return $counts;
}

/**
 * What customers are late to pay: the overdue sales invoices and the overdue
 * open lines of the accounts' opening balances.
 *
 * @param string $today Y-m-d
 * @return array erp_opening_lines_joined() rows
 */
function pg_dashboard_v2_queue_overdue($today)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');

    return array_values(array_filter(erp_opening_lines_joined(erp_aging_invoices('sales', $today, array('overdue' => true)), $today), function ($row) {
        return ((string) $row['direction'] === 'sales') && ((int) $row['days'] > 0);
    }));
}

/**
 * What the card draws from the counts: the rows, the quiet lines under them
 * for what waits from before the rows' windows, and the line said when there
 * is neither. With older work alone the card does not say that nothing
 * waits. Pure.
 *
 * @param array $counts pg_dashboard_v2_queue_counts()
 * @return array sub, rows, older (text, url each), quiet (said over the older
 *               lines when there is no row), empty
 */
function pg_dashboard_v2_queue_data($counts)
{
    $rows = pg_dashboard_v2_queue_rows($counts);
    $older = array();

    foreach (array('older_orders', 'older_forms') as $source) {
        if (isset($counts[$source]) && is_array($counts[$source])) {
            $older[] = array('text' => (string) $counts[$source]['text'], 'url' => (string) $counts[$source]['url']);
        }
    }

    return array(
        'sub'   => lang('From the open modules; a row goes when its work is done'),
        'rows'  => $rows,
        'older' => $older,
        'quiet' => (empty($rows) && $older) ? lang('Nothing new is waiting for you.') : '',
        'empty' => (empty($rows) && !$older) ? lang('Nothing is waiting for you.') : '',
    );
}

function pg_dashboard_v2_card_queue($user, $period, $compare)
{
    if (!pg_dashboard_v2_gate('all', $user)) {
        return array('status' => 'denied');
    }

    return array('status' => 'success', 'data' => pg_dashboard_v2_queue_data(pg_dashboard_v2_queue_counts($user)));
}
