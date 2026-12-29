<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's figures: the eleven a greeting tile may show, the
 * counts the "since your last sign-in" chips show, and the shortcut pool.
 * Each figure is one function behind its gate, shared by tiles, goals and
 * chips; the gates are the old dashboard's rules for the widget that shows
 * the same rows, so the two dashboards never disagree on who sees what.
 *
 * pg_dashboard_v2_figure_shape() and the other pure helpers carry no
 * database call; the readers (pg_dashboard_v2_figure_raw(),
 * pg_dashboard_v2_chip_count()) do.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/blog_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards.php');

/**
 * The gates a figure, chip or shortcut may name: every card gate and the
 * figures' and shortcuts' own.
 *
 * @return string[]
 */
function pg_dashboard_v2_figure_gates()
{
    return array_merge(pg_dashboard_v2_gates(), array('forms', 'waf', 'flow_runs', 'manager_area', 'backups', 'blog_form'));
}

/**
 * May the person see what is behind this gate?
 *
 * forms:        Forms switched on and a staff role, as the brief counts them
 *               (a User sees only their own folders' forms on the list).
 * waf:          a staff role and the firewall not off.
 * flow_runs:    a staff role who may open the Flows screen (the figure counts
 *               every run of the site); the card gate flows is that screen's
 *               own gate alone.
 * manager_area: the screens validate_area_access($user, 'manager') lets in.
 * backups:      the Backup Manager's reach, the Designer and the
 *               Administrator (pg_backup_role_allowed()).
 * blog_form:    the site has a blog form and the person may open it on the
 *               Add Submitted Form screen (pg_blog_form_allowed()).
 *
 * @param string $gate
 * @param array  $user
 * @return bool
 */
function pg_dashboard_v2_figure_gate($gate, $user)
{
    $role = (int) $user['role'];

    switch ((string) $gate) {
        case 'forms':
            return defined('FORMS') && (FORMS === true) && ($role < 3);
        case 'waf':
            return ($role < 3) && function_exists('waf_mode') && (waf_mode() !== 'off');
        case 'flow_runs':
            return ($role < 3) && pg_dashboard_v2_gate('flows', $user);
        case 'manager_area':
            return $role < 3;
        case 'backups':
            return pg_backup_role_allowed($role);
        case 'blog_form':
            return pg_blog_form_allowed($user);
    }

    return pg_dashboard_v2_gate($gate, $user);
}

/**
 * The eleven figures a tile may show, in the tile select's order.
 *
 * @return array key => array(label, gate, url)
 */
function pg_dashboard_v2_figures()
{
    return array(
        'visits'      => array('label' => lang('Visits today'), 'gate' => 'visitors', 'url' => pg_ready_report_url('visitors_over_time', 1)),
        'online'      => array('label' => lang('Online now'), 'gate' => 'visitors', 'url' => pg_ready_report_url('visitors_by_page', 1)),
        'forms'       => array('label' => lang('Pending forms'), 'gate' => 'forms', 'url' => 'view_submitted_forms.php'),
        'orders'      => array('label' => lang('Orders today'), 'gate' => 'shop', 'url' => 'view_orders.php'),
        'seo'         => array('label' => lang('Average SEO score'), 'gate' => 'staff', 'url' => 'view_pages.php'),
        'a11y'        => array('label' => lang('Accessibility issues'), 'gate' => 'staff', 'url' => 'view_accessibility.php'),
        'tasks'       => array('label' => lang('Open tasks'), 'gate' => 'workspace', 'url' => 'workspace_tasks.php'),
        'inbox'       => array('label' => lang('Inbox'), 'gate' => 'workspace', 'url' => 'workspace.php'),
        'blocks'      => array('label' => lang('Blocked requests (24 h)'), 'gate' => 'waf', 'url' => 'view_waf_log.php'),
        'subscribers' => array('label' => lang('New subscribers (week)'), 'gate' => 'staff', 'url' => 'view_contacts.php?filter=my_subscribers'),
        'flows'       => array('label' => lang('Flow runs (today)'), 'gate' => 'flow_runs', 'url' => 'workspace_flows.php'),
    );
}

/**
 * @param string $key
 * @param array  $user
 * @return bool
 */
function pg_dashboard_v2_figure_allowed($key, $user)
{
    $figures = pg_dashboard_v2_figures();

    return isset($figures[$key]) && pg_dashboard_v2_figure_gate($figures[$key]['gate'], $user);
}

/**
 * The figure keys the person may see, in select order.
 *
 * @param array $user
 * @return string[]
 */
function pg_dashboard_v2_figures_allowed($user)
{
    $keys = array();

    foreach (array_keys(pg_dashboard_v2_figures()) as $key) {
        if (pg_dashboard_v2_figure_allowed($key, $user)) {
            $keys[] = $key;
        }
    }

    return $keys;
}

/**
 * A figure for a tile, a goal or a chip: null when the person may not see
 * it, else its label, number, note, tone and list address.
 *
 * @param string $key
 * @param array  $user
 * @return array|null label, value, note, tone, url
 */
function pg_dashboard_v2_figure($key, $user)
{
    if (!pg_dashboard_v2_figure_allowed($key, $user)) {
        return null;
    }

    $shape = pg_dashboard_v2_figure_shape($key, pg_dashboard_v2_figure_raw($key, $user));
    $figures = pg_dashboard_v2_figures();
    $now = time();

    return array(
        'key'   => $key,
        'label' => $figures[$key]['label'],
        'value' => $shape['value'],
        'note'  => $shape['note'],
        'tone'  => $shape['tone'],
        'url'   => isset($shape['url']) ? $shape['url'] : pg_dashboard_v2_figure_url($key, $figures[$key]['url'], strtotime(date('Y-m-d', $now)), $now),
    );
}

/**
 * A tile's number as drawn: "–" for a figure with nothing to count yet
 * (the Average SEO score before any page is scored), as the SEO health card
 * draws it. Pure.
 *
 * @param int|null $value pg_dashboard_v2_figure()'s value
 * @return string
 */
function pg_dashboard_v2_tile_value($value)
{
    return ($value === null) ? '–' : pg_format_number((int) $value, 0);
}

/**
 * A figure's list address: the Orders today tile opens the orders of today
 * (pg_dashboard_v2_counted_list_url()), the Pending forms tile what visitors
 * sent in the last 24 hours (pg_form_visitor_list_url()), New subscribers the
 * week it counts; the other figures
 * keep the address of their list. Pure.
 *
 * @param string $key
 * @param string $url      the figure's list from pg_dashboard_v2_figures()
 * @param int    $midnight today's midnight
 * @param int    $now
 * @return string
 */
function pg_dashboard_v2_figure_url($key, $url, $midnight, $now)
{
    if ((string) $key === 'orders') {
        return pg_dashboard_v2_counted_list_url($url, $midnight, $now);
    }

    if ((string) $key === 'forms') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_visitor.php');
        return pg_form_visitor_list_url((int) $now - 86400, $now, true);
    }

    // The week the figure counts: today and the six days before it.
    if ((string) $key === 'subscribers') {
        require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');
        return pg_dashboard_v2_counted_list_url($url, pg_dashboard_days_back($midnight, 6), $now);
    }

    return (string) $url;
}

/**
 * A list opened on the rows a count read from a time on: the period as the
 * list's date range and every other filter of the list reset, since the
 * orders and forms lists keep their filters in the session and one left by
 * an earlier visit (the Next up card's Ship or Reply row, a form or type
 * chosen by hand) would hide counted rows. Orders: every type and
 * every status but the carts, as the figures count. Forms: what visitors sent on every form
 * (pg_form_visitor_list_url()). Contacts: the subscribers of every group,
 * with no search. Other lists are returned as they are. Pure.
 *
 * @param string $url   view_orders.php, view_submitted_forms.php, the subscribers or another
 * @param int    $start unix time the count starts at
 * @param int    $now
 * @return string
 */
function pg_dashboard_v2_counted_list_url($url, $start, $now)
{
    if ($url === 'view_submitted_forms.php') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_visitor.php');

        return pg_form_visitor_list_url($start, $now);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');

    if ($url === 'view_contacts.php?filter=my_subscribers') {
        // An empty group is every group (pg_contact_list_clean_groups()).
        return pg_dashboard_list_url('view_contacts.php', array('filter' => 'my_subscribers', 'advanced_filters' => 'false', 'contact_group' => '', 'query' => ''), (int) $start, (int) $now);
    }

    if ($url !== 'view_orders.php') {
        return (string) $url;
    }

    return pg_dashboard_list_url($url, array('reset' => 'true', 'status' => 'placed', 'type' => 'any'), (int) $start, (int) $now);
}

/**
 * A day against the day before: the note "▲ yesterday 2" in a tone.
 *
 * @param int $today
 * @param int $yesterday
 * @return array note, tone
 */
function pg_dashboard_v2_figure_compare($today, $yesterday)
{
    if (($today === 0) && ($yesterday === 0)) {
        return array('note' => '', 'tone' => 'plain');
    }

    $text = lang(array('string' => 'yesterday {var:1}', 'vars' => pg_format_number($yesterday, 0)));

    if ($today > $yesterday) {
        return array('note' => '▲ ' . $text, 'tone' => 'good');
    }

    if ($today < $yesterday) {
        return array('note' => '▼ ' . $text, 'tone' => 'warn');
    }

    return array('note' => $text, 'tone' => 'plain');
}

/**
 * Raw counts to number, note and tone. Pure: the counts come from
 * pg_dashboard_v2_figure_raw().
 *
 * @param string $key
 * @param array  $raw
 * @return array|null value (null: nothing to count yet), note, tone, and url
 *                    when the note's own rows are the list to open; null
 *                    for an unknown key
 */
function pg_dashboard_v2_figure_shape($key, $raw)
{
    $n = function ($name) use ($raw) {
        return (int) ($raw[$name] ?? 0);
    };
    $out = function ($value, $note, $tone) {
        return array('value' => (int) $value, 'note' => (string) $note, 'tone' => $tone);
    };

    switch ((string) $key) {
        case 'visits':
        case 'orders':
            $compare = pg_dashboard_v2_figure_compare($n('today'), $n('yesterday'));
            return $out($n('today'), $compare['note'], $compare['tone']);

        case 'online':
            $note = ($n('staff') > 0)
                ? lang(array('string' => '{var:1} colleague{suffix:1} signed in', 'vars' => pg_format_number($n('staff'), 0), 'suffix' => array(($n('staff') === 1) ? '' : 's')))
                : '';
            return $out($n('visitors'), $note, ($n('visitors') > 0) ? 'good' : 'plain');

        case 'forms':
            if ($n('pending') === 0) {
                return $out(0, '', 'plain');
            }
            $oldest = $n('oldest');
            $note = ($oldest > 0)
                ? lang(array('string' => 'oldest {var:1}', 'vars' => get_relative_time(array('timestamp' => $oldest, 'format' => 'plain_text'))))
                : '';
            return $out($n('pending'), $note, 'warn');

        case 'seo':
            // No page or record scored yet: no figure, the SEO health card's
            // wording instead of an average of 0.
            if (!isset($raw['average'])) {
                return array('value' => null, 'note' => lang('No page is scored yet'), 'tone' => 'plain');
            }
            $critical = $n('critical');
            $note = ($critical > 0)
                ? lang(array('string' => '{var:1} page{suffix:1} critical', 'vars' => pg_format_number($critical, 0), 'suffix' => array(($critical === 1) ? '' : 's')))
                : '';
            if (($critical > 0) || ($n('average') < 50)) {
                $tone = 'warn';
            } else {
                $tone = ($n('average') >= 80) ? 'good' : 'plain';
            }
            // The critical pages the note counts are the list the tile opens.
            return $out($n('average'), $note, $tone) + (($critical > 0) ? array('url' => 'view_pages.php?filter=seo_critical') : array());

        case 'a11y':
            if ($n('issues') === 0) {
                return $out(0, '', 'good');
            }
            return $out($n('issues'), lang(array('string' => 'on {var:1} page{suffix:1}', 'vars' => pg_format_number($n('pages'), 0), 'suffix' => array(($n('pages') === 1) ? '' : 's'))), 'warn');

        case 'tasks':
            if ($n('overdue') > 0) {
                return $out($n('open'), lang(array('string' => '{var:1} overdue', 'vars' => pg_format_number($n('overdue'), 0))), 'bad');
            }
            return $out($n('open'), '', 'plain');

        case 'inbox':
            $note = ($n('mentions') > 0)
                ? lang(array('string' => '{var:1} mention{suffix:1}', 'vars' => pg_format_number($n('mentions'), 0), 'suffix' => array(($n('mentions') === 1) ? '' : 's')))
                : '';
            return $out($n('unread'), $note, ($n('unread') > 0) ? 'warn' : 'plain');

        case 'blocks':
            return $out($n('count'), '', 'plain');

        case 'subscribers':
            return $out($n('count'), '', ($n('count') > 0) ? 'good' : 'plain');

        case 'flows':
            if ($n('failed') > 0) {
                return $out($n('runs'), lang(array('string' => '{var:1} failed', 'vars' => pg_format_number($n('failed'), 0))), 'bad');
            }
            return $out($n('runs'), ($n('runs') > 0) ? lang('no failures') : '', ($n('runs') > 0) ? 'good' : 'plain');
    }

    return null;
}

/**
 * The person's workspace signals, read once per request: tasks and inbox
 * share them.
 *
 * @param array $user
 * @return array ws_dashboard_signals()
 */
function pg_dashboard_v2_ws_signals($user)
{
    static $signals = array();

    $id = (int) $user['id'];

    if (!isset($signals[$id])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/briefing.php');

        $rights = pg_dashboard_v2_gate('workspace', $user) ? pg_dashboard_workspace_rights($user, 'dashboard') : null;
        if ($rights !== null) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        }

        $signals[$id] = ($rights !== null) ? ws_dashboard_signals($rights) : array();
    }

    return $signals[$id];
}

/**
 * Sum one rollup column from the hour a time falls in onwards. Pure.
 *
 * @param array  $stats  pg_visitor_stats_range(): date => hour => columns
 * @param int    $since  unix time
 * @param string $column
 * @return int
 */
function pg_dashboard_v2_hours_since($stats, $since, $column)
{
    $from_date = date('Y-m-d', (int) $since);
    $from_hour = (int) date('G', (int) $since);
    $sum = 0;

    foreach ($stats as $date => $hours) {
        foreach ($hours as $hour => $values) {
            if (((string) $date > $from_date) || (((string) $date === $from_date) && ((int) $hour >= $from_hour))) {
                $sum += (int) ($values[$column] ?? 0);
            }
        }
    }

    return $sum;
}

/**
 * Yesterday's midnight, stepped by calendar: across a clock change the day
 * is 23 or 25 hours long, so today's midnight less 86400 seconds is an
 * hour off it. Pure.
 *
 * @param int $midnight today's midnight
 * @return int
 */
function pg_dashboard_v2_yesterday($midnight)
{
    return (int) strtotime('-1 day', (int) $midnight);
}

/**
 * The raw counts behind a figure, each read the way the old dashboard's
 * widget or brief reads the same rows. The caller checks the gate.
 *
 * @param string $key
 * @param array  $user
 * @return array
 */
function pg_dashboard_v2_figure_raw($key, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');

    $now = time();
    $midnight = strtotime(date('Y-m-d', $now));
    $yesterday = pg_dashboard_v2_yesterday($midnight);

    switch ((string) $key) {
        case 'visits':
            // The hourly rollup, as the Visitor Summaries widget reads it.
            $stats = pg_visitor_stats_range(date('Y-m-d', $yesterday), date('Y-m-d', $midnight));
            return array(
                'today'     => pg_dashboard_v2_hours_since($stats, $midnight, 'visitors'),
                'yesterday' => array_sum(array_column($stats[date('Y-m-d', $yesterday)] ?? array(), 'visitors')),
            );

        case 'online':
            // 20 minutes, the span the Online Engagement widget counts.
            return array(
                'visitors' => (int) db_value("SELECT COUNT(*) FROM visitors WHERE stop_timestamp >= " . (int) ($now - 1200)),
                'staff'    => (int) db_value("SELECT COUNT(*) FROM user WHERE user_online_timestamp >= " . (int) ($now - 1200) . " AND user_role < 3 AND user_id != '" . (int) $user['id'] . "'"),
            );

        case 'forms':
            // What visitors sent, as the greeting beside it counts them.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_visitor.php');
            $forms = pg_form_visitor_count($now - 86400);
            return array('pending' => $forms['count'], 'oldest' => $forms['oldest']);

        case 'orders':
            // status != 'incomplete': a basket somebody left is not an order.
            $row = db_item(
                "SELECT
                    SUM(CASE WHEN order_date >= " . (int) $midnight . " THEN 1 ELSE 0 END) AS today,
                    SUM(CASE WHEN order_date < " . (int) $midnight . " THEN 1 ELSE 0 END) AS yesterday
                 FROM orders
                 WHERE status != 'incomplete' AND order_date >= " . (int) $yesterday);
            return array('today' => (int) ($row['today'] ?? 0), 'yesterday' => (int) ($row['yesterday'] ?? 0));

        case 'seo':
            // The SEO health card's pages and records, so tile and card
            // agree; average is null while nothing is scored. Critical counts
            // the pages alone: it is said as pages and opens the Pages list.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_record.php');
            $site = pg_seo_site_score();
            return array('average' => $site['score']['average'], 'critical' => pg_seo_pages_average($site['pages'])['critical']);

        case 'a11y':
            // The pages the report covers now, as the report counts.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/a11y.php');
            $row = db_item(pg_a11y_figure_sql(pg_a11y_covered_page_ids()));
            return array('issues' => (int) ($row['issues'] ?? 0), 'pages' => (int) ($row['pages'] ?? 0));

        case 'tasks':
            $signals = pg_dashboard_v2_ws_signals($user);
            return array('open' => (int) ($signals['open'] ?? 0), 'overdue' => (int) ($signals['overdue'] ?? 0));

        case 'inbox':
            $signals = pg_dashboard_v2_ws_signals($user);
            return array('unread' => (int) ($signals['inbox'] ?? 0), 'mentions' => (int) ($signals['mentions'] ?? 0));

        case 'blocks':
            return array('count' => pg_dashboard_v2_chip_count('blocks', $user, $now - 86400));

        case 'subscribers':
            return array('count' => pg_dashboard_v2_chip_count('subscribers', $user, pg_dashboard_days_back($midnight, 6)));

        case 'flows':
            $row = db_item("SELECT COUNT(*) AS runs, SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed FROM ws_flow_runs WHERE started_at >= " . (int) $midnight);
            return array('runs' => (int) ($row['runs'] ?? 0), 'failed' => (int) ($row['failed'] ?? 0));
    }

    return array();
}

/**
 * The counts a "since your last sign-in" chip may show.
 *
 * @return array key => array(gate, tone, url)
 */
function pg_dashboard_v2_chip_list()
{
    return array(
        // The span since the last sign-in varies: the chip's link puts it in
        // place of the preset (pg_dashboard_v2_chip_url()), a row per day.
        'visits'      => array('gate' => 'visitors', 'tone' => 'good', 'url' => pg_ready_report_url('visitors_over_time')),
        'orders'      => array('gate' => 'shop', 'tone' => 'good', 'url' => 'view_orders.php'),
        'forms'       => array('gate' => 'forms', 'tone' => 'warn', 'url' => 'view_submitted_forms.php'),
        'comments'    => array('gate' => 'staff', 'tone' => 'plain', 'url' => 'view_comments.php?verified=&questions='),
        'subscribers' => array('gate' => 'staff', 'tone' => 'good', 'url' => 'view_contacts.php?filter=my_subscribers'),
        'files'       => array('gate' => 'files', 'tone' => 'plain', 'url' => 'view_folders.php?view=files'),
        'blocks'      => array('gate' => 'waf', 'tone' => 'plain', 'url' => 'view_waf_log.php'),
        'tasks_done'  => array('gate' => 'workspace', 'tone' => 'good', 'url' => 'workspace_tasks.php?status=closed'),
    );
}

/**
 * The chip's text for a count.
 *
 * @param string $key
 * @param int    $count
 * @return string
 */
function pg_dashboard_v2_chip_text($key, $count)
{
    $number = pg_format_number($count, 0);
    $suffix = array(($count === 1) ? '' : 's');

    switch ((string) $key) {
        case 'visits':
            return lang(array('string' => '+{var:1} visit{suffix:1}', 'vars' => $number, 'suffix' => $suffix));
        case 'orders':
            return lang(array('string' => '{var:1} new order{suffix:1}', 'vars' => $number, 'suffix' => $suffix));
        case 'forms':
            return lang(array('string' => '{var:1} new form{suffix:1}', 'vars' => $number, 'suffix' => $suffix));
        case 'comments':
            return lang(array('string' => '{var:1} comment{suffix:1}', 'vars' => $number, 'suffix' => $suffix));
        case 'subscribers':
            return lang(array('string' => '{var:1} new subscriber{suffix:1}', 'vars' => $number, 'suffix' => $suffix));
        case 'files':
            return lang(array('string' => '{var:1} file{suffix:1} uploaded', 'vars' => $number, 'suffix' => $suffix));
        case 'blocks':
            return lang(array('string' => '{var:1} block{suffix:1}', 'vars' => $number, 'suffix' => $suffix));
        case 'tasks_done':
            return lang(array('string' => '{var:1} task{suffix:1} done', 'vars' => $number, 'suffix' => $suffix));
    }

    return $number;
}

/**
 * Counts to chips, in the given order: unknown keys and zero counts are
 * dropped. Pure.
 *
 * @param array $counts key => int
 * @return array list of array(key, text, tone, url)
 */
function pg_dashboard_v2_chips_shape($counts)
{
    $list = pg_dashboard_v2_chip_list();
    $chips = array();

    foreach ($counts as $key => $count) {
        if (!isset($list[$key]) || ((int) $count <= 0)) {
            continue;
        }

        $chips[] = array(
            'key'  => $key,
            'text' => pg_dashboard_v2_chip_text($key, (int) $count),
            'tone' => $list[$key]['tone'],
            'url'  => $list[$key]['url'],
        );
    }

    return $chips;
}

/**
 * What happened after a time for one chip. The caller checks the gate.
 *
 * @param string $key
 * @param array  $user
 * @param int    $since unix time
 * @return int
 */
function pg_dashboard_v2_chip_count($key, $user, $since)
{
    $since = (int) $since;

    switch ((string) $key) {
        case 'visits':
            return pg_dashboard_v2_hours_since(pg_visitor_stats_range(date('Y-m-d', $since), date('Y-m-d')), $since, 'visitors');
        case 'orders':
            return (int) db_value("SELECT COUNT(*) FROM orders WHERE status != 'incomplete' AND order_date >= " . $since);
        case 'forms':
            // What visitors sent, as the greeting counts them.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_visitor.php');
            return pg_form_visitor_count($since)['count'];
        case 'comments':
            // A reply to a form submission is not a comment of the site.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');
            return (int) db_value("SELECT COUNT(*) FROM comments LEFT JOIN page ON comments.page_id = page.page_id WHERE comments.created_timestamp >= " . $since . " AND " . pg_form_reply_out_sql() . pg_comment_live_page_sql(pg_recycle_bin_folder_ids()));
        case 'subscribers':
            return (int) db_value("SELECT COUNT(*) FROM contacts WHERE opt_in = '1' AND email_address != '' AND timestamp >= " . $since);
        case 'files':
            // The files the person's Files card and file list show them.
            require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_18.php');
            $sql = pg_dashboard_v2_files_count_sql(pg_dashboard_files_where($user), $since);
            return ($sql === null) ? 0 : (int) db_value($sql);
        case 'blocks':
            // SUM(hit_count): one row is a whole window of repeats.
            return (int) db_value("SELECT COALESCE(SUM(hit_count), 0) FROM waf_log WHERE action IN ('block', 'rate', 'ban') AND log_timestamp >= " . $since);
        case 'tasks_done':
            return (int) db_value(
                "SELECT COUNT(*) FROM ws_tasks t
                 INNER JOIN ws_task_assignees a ON a.task_id = t.id AND a.user_id = '" . (int) $user['id'] . "'
                 WHERE t.status = 'done' AND t.completed_at >= " . $since . " AND " . ws_task_live_sql('t'));
    }

    return 0;
}

/**
 * The query counting files uploaded since a time under a files condition
 * (pg_dashboard_files_where(): archived folders, design files and a
 * contributor's folders left out). Pure.
 *
 * @param string|null $where SQL condition on files and folder; null when
 *                           nothing is granted
 * @param int         $since unix time
 * @return string|null SQL; null when nothing is granted
 */
function pg_dashboard_v2_files_count_sql($where, $since)
{
    if ($where === null) {
        return null;
    }

    return "SELECT COUNT(*) FROM files LEFT JOIN folder ON files.folder = folder.folder_id WHERE (" . $where . ") AND files.timestamp >= " . (int) $since;
}

/**
 * The chips for the person since their previous sign-in, in the preset's
 * order; none when there was no previous sign-in.
 *
 * @param string[] $keys  the preset's chip keys
 * @param array    $user
 * @param int      $since signed_in_before, 0 when unknown
 * @return array pg_dashboard_v2_chips_shape()
 */
function pg_dashboard_v2_chips($keys, $user, $since)
{
    if ((int) $since <= 0) {
        return array();
    }

    $list = pg_dashboard_v2_chip_list();
    $counts = array();

    foreach ($keys as $key) {
        if (isset($list[$key]) && pg_dashboard_v2_figure_gate($list[$key]['gate'], $user)) {
            $counts[$key] = pg_dashboard_v2_chip_count($key, $user, $since);
        }
    }

    return pg_dashboard_v2_chips_shape($counts);
}

/**
 * Stored tiles to the ones drawn: a figure the person may not see turns into
 * the next allowed one not already shown; four, none twice, fewer only when
 * fewer figures are allowed. Pure.
 *
 * @param string[] $stored
 * @param string[] $allowed in select order
 * @return string[]
 */
function pg_dashboard_v2_tiles_resolve($stored, $allowed)
{
    $tiles = array();
    foreach ($stored as $key) {
        if (in_array($key, $allowed, true) && !in_array($key, $tiles, true)) {
            $tiles[] = $key;
        } else {
            $tiles[] = null;
        }
    }

    $spare = array_values(array_diff($allowed, array_filter($tiles, 'is_string')));

    foreach ($tiles as $i => $key) {
        if ($key === null) {
            $tiles[$i] = array_shift($spare);
        }
    }

    $tiles = array_values(array_filter($tiles, 'is_string'));

    // The card always has four tiles when four figures are allowed.
    while ((count($tiles) < 4) && !empty($spare)) {
        $tiles[] = array_shift($spare);
    }

    return array_slice($tiles, 0, 4);
}

/**
 * The shortcut pool: every preset's shortcuts and the nine "+ Add shortcut"
 * offers. count names what is shown after the label ("Forms · 4").
 *
 * @return array key => array(label, icon, url, gate, count)
 */
function pg_dashboard_v2_shortcuts()
{
    $s = function ($label, $icon, $url, $gate, $count = '') {
        return array('label' => $label, 'icon' => $icon, 'url' => $url, 'gate' => $gate, 'count' => $count);
    };

    // "Write a post" opens the blog's form already chosen; with no blog form
    // its gate is shut and the shortcut is left out.
    $blog_form_page_id = pg_blog_form_page_id();

    return array(
        'new_page'        => $s(lang('New page'), 'bi-file-earmark-plus', 'add_page.php', 'files'),
        'upload_file'     => $s(lang('Upload file'), 'bi-upload', 'view_folders.php?view=files&upload=1', 'files'),
        'add_user'        => $s(lang('Add user'), 'bi-person-plus', 'add_user.php', 'manager_area'),
        'start_flow'      => $s(lang('Start flow'), 'bi-diagram-3', 'workspace_flows.php', 'flows'),
        'get_report'      => $s(lang('Get report'), 'bi-file-earmark-bar-graph', 'view_visitor_reports.php', 'visitors'),
        'back_up'         => $s(lang('Back up'), 'bi-cloud-arrow-up', 'backups.php', 'backups'),
        'visual_editor'   => $s(lang('Page Design Studio'), 'bi-palette', 'view_system_styles.php', 'designer'),
        'forms'           => $s(lang('Forms'), 'bi-ui-checks', 'view_submitted_forms.php', 'forms', 'forms'),
        'orders'          => $s(lang('Orders'), 'bi-cart4', 'view_orders.php', 'shop', 'orders'),
        'edit_page'       => $s(lang('Edit page'), 'bi-pencil-square', 'view_pages.php', 'files'),
        'team_task'       => $s(lang('Task for the team'), 'bi-person-check', 'workspace_tasks.php', 'workspace'),
        'announcement'    => $s(lang('Publish announcement'), 'bi-megaphone', 'workspace.php', 'workspace'),
        'write_post'      => $s(lang('Write a post'), 'bi-pencil', 'add_submitted_form.php?page_id=' . $blog_form_page_id, 'blog_form'),
        'comments'        => $s(lang('Comments'), 'bi-chat-square-quote', 'view_comments.php?verified=&questions=', 'staff', 'comments'),
        'newsletter'      => $s(lang('Send newsletter'), 'bi-envelope-paper', 'add_email_campaign.php', 'staff'),
        'products'        => $s(lang('Products'), 'bi-box-seam', 'view_products.php', 'shop'),
        'campaign'        => $s(lang('Campaign'), 'bi-tag', 'view_offers.php', 'shop'),
        'designs'         => $s(lang('Designs'), 'bi-vector-pen', 'view_design_files.php', 'designer'),
        'share_prototype' => $s(lang('Share prototype'), 'bi-share', 'prototype.php', 'manager_area'),
        'client_tasks'    => $s(lang('Client tasks'), 'bi-briefcase', 'workspace_tasks.php', 'workspace'),
    );
}

/**
 * What "+ Add shortcut" offers, in order: the next unused allowed one is
 * taken.
 *
 * @return string[]
 */
function pg_dashboard_v2_shortcut_offer()
{
    return array('new_page', 'upload_file', 'add_user', 'start_flow', 'get_report', 'back_up', 'visual_editor', 'forms', 'orders');
}

/**
 * Stored shortcuts to the ones drawn: known and allowed, none twice, six at
 * most. Pure.
 *
 * @param string[] $stored
 * @param string[] $allowed
 * @return string[]
 */
function pg_dashboard_v2_shortcuts_pick($stored, $allowed)
{
    $pick = array();

    foreach ($stored as $key) {
        if (in_array($key, $allowed, true) && !in_array($key, $pick, true)) {
            $pick[] = $key;
        }
    }

    return array_slice($pick, 0, 6);
}

/**
 * The shortcut keys the person may open.
 *
 * @param array $user
 * @return string[]
 */
function pg_dashboard_v2_shortcuts_allowed($user)
{
    $keys = array();

    foreach (pg_dashboard_v2_shortcuts() as $key => $shortcut) {
        if (pg_dashboard_v2_figure_gate($shortcut['gate'], $user)) {
            $keys[] = $key;
        }
    }

    return $keys;
}

/**
 * The count after a shortcut's label, 0 for none.
 *
 * @param string $count the shortcut's count key
 * @param array  $user
 * @return int
 */
function pg_dashboard_v2_shortcut_count($count, $user)
{
    if ($count === 'comments') {
        return (int) db_value("SELECT COUNT(*) FROM comments LEFT JOIN page ON comments.page_id = page.page_id WHERE comments.published = '0'" . pg_comment_live_page_sql(pg_recycle_bin_folder_ids()));
    }

    if ($count !== '') {
        $figure = pg_dashboard_v2_figure($count, $user);
        return ($figure !== null) ? (int) $figure['value'] : 0;
    }

    return 0;
}
