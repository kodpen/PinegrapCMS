<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's personal parts of a layout: the goals, the pins and
 * the notes. The edit mode never changes them (pg_dashboard_v2_layout_clean()
 * keeps the stored ones); their own cards save goals and pins one part at a
 * time through api.php's dashboard_personal_save action. This file cleans
 * what a card sends, writes it into the person's stored layout and turns a
 * goal into progress. The notes card writes into My Notes instead; the text
 * an older notes card kept in the layout is moved there once
 * (pg_dashboard_v2_notes_move_stored()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

/**
 * At most this many goals, pins and note characters.
 */
if (!defined('PG_DASHBOARD_V2_MAX_GOALS')) {
    define('PG_DASHBOARD_V2_MAX_GOALS', 12);
}

// The highest target of a goal, in whole units: a year's sales pass a billion
// in lira. target.max in pg_dash_cards_personal.js and PG_BASE_MOVE_GOAL_MAX
// (includes/fn/base_move_settings.php) hold the same figure.
if (!defined('PG_DASHBOARD_V2_GOAL_MAX')) {
    define('PG_DASHBOARD_V2_GOAL_MAX', 1000000000000);
}

if (!defined('PG_DASHBOARD_V2_MAX_PINS')) {
    define('PG_DASHBOARD_V2_MAX_PINS', 8);
}

if (!defined('PG_DASHBOARD_V2_MAX_NOTES')) {
    define('PG_DASHBOARD_V2_MAX_NOTES', 2000);
}

/**
 * The spans a goal may run over, shortest first. A goal stored with any
 * other span runs over a month.
 *
 * @return string[]
 */
function pg_dashboard_v2_goal_spans()
{
    return array('day', 'week', 'month', 'quarter', 'year');
}

/**
 * What a goal may count over its span: the "since your last sign-in"
 * chips' counts (pg_dashboard_v2_chip_count()) that make sense as a goal,
 * new accounts of the User role, and from the shop the revenue of
 * completed orders, new customers, the average order value and return
 * requests. The list is the goal form's order.
 *
 * @return array key => array(label, gate) — gate a figure gate
 */
function pg_dashboard_v2_goal_metrics()
{
    return array(
        'visits'      => array('label' => lang('Visits'), 'gate' => 'visitors'),
        'forms'       => array('label' => lang('Form entries'), 'gate' => 'forms'),
        'comments'    => array('label' => lang('Comments'), 'gate' => 'staff'),
        'subscribers' => array('label' => lang('New subscribers'), 'gate' => 'staff'),
        'members'     => array('label' => lang('New members'), 'gate' => 'staff'),
        'files'       => array('label' => lang('Files uploaded'), 'gate' => 'files'),
        'tasks_done'  => array('label' => lang('Tasks done'), 'gate' => 'workspace'),
        'orders'      => array('label' => lang('Orders'), 'gate' => 'shop'),
        'customers'   => array('label' => lang('New customers'), 'gate' => 'shop_summary'),
        'revenue'     => array('label' => lang('Revenue'), 'gate' => 'shop_summary'),
        'aov'         => array('label' => lang('Average order value'), 'gate' => 'shop_summary'),
        'returns'     => array('label' => lang('Returns'), 'gate' => 'shop'),
    );
}

/**
 * The metrics a goal may narrow to one record ("Only for"), and the kind of
 * record: a form for form entries, a product group for the shop's orders,
 * revenue and average order value, a page for visits (the page's views)
 * and comments. The kinds are the panel search's result types. Pure.
 *
 * @return array metric => kind (form, product_group, page)
 */
function pg_dashboard_v2_goal_narrowing()
{
    return array(
        'forms'    => 'form',
        'orders'   => 'product_group',
        'revenue'  => 'product_group',
        'aov'      => 'product_group',
        'visits'   => 'page',
        'comments' => 'page',
    );
}

/**
 * Whether the record a goal narrows to is there: a form page, a page or a
 * product group not in the Recycle Bin.
 *
 * @param string $kind a value of pg_dashboard_v2_goal_narrowing()
 * @param int    $id
 * @return bool
 */
function pg_dashboard_v2_goal_only_known($kind, $id)
{
    $id = (int) $id;

    switch ((string) $kind) {
        case 'form':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
            return (int) db_value("SELECT COUNT(*) FROM page WHERE page_id = '" . $id . "' AND " . pg_form_page_sql('page') . pg_designer_not_binned_sql('page_folder')) > 0;
        case 'page':
            return (int) db_value("SELECT COUNT(*) FROM page WHERE page_id = '" . $id . "'" . pg_designer_not_binned_sql('page_folder')) > 0;
        case 'product_group':
            return (int) db_value("SELECT COUNT(*) FROM product_groups WHERE id = '" . $id . "' AND recycled = 0") > 0;
    }

    return false;
}

/**
 * The goal metrics the person may count.
 *
 * @param array $user
 * @return string[]
 */
function pg_dashboard_v2_goal_metrics_allowed($user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/figures.php');

    $out = array();

    foreach (pg_dashboard_v2_goal_metrics() as $key => $metric) {
        if (pg_dashboard_v2_figure_gate($metric['gate'], $user)) {
            $out[] = $key;
        }
    }

    return $out;
}

/**
 * A line of text a person typed, cleaned: control characters out, spaces
 * squeezed, cut to a length. Pure.
 *
 * @param mixed $text
 * @param int   $most characters
 * @return string
 */
function pg_dashboard_v2_line_clean($text, $most)
{
    if (!is_string($text)) {
        return '';
    }

    $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text);
    $text = trim(preg_replace('/\s+/u', ' ', (string) $text));

    return mb_substr($text, 0, $most);
}

/**
 * Goals sent by the card, cleaned: at most twelve, in the order sent, each
 * with a name, a metric the person may count, a whole target above zero and
 * a span of pg_dashboard_v2_goal_spans() (an unknown one is a month). A
 * goal missing any of them is dropped. A goal on a metric of
 * pg_dashboard_v2_goal_narrowing() may carry `only`, the id of the one
 * record it counts; with $known given, a goal whose record is not known is
 * dropped, and `only` on any other metric is left out. Pure but for $known.
 *
 * @param mixed         $goals
 * @param string[]      $metrics the metric keys the person may count
 * @param callable|null $known   (string $kind, int $id) => bool
 * @return array list of name, metric, target, span and, narrowed, only
 */
function pg_dashboard_v2_goals_clean($goals, $metrics, $known = null)
{
    $narrowing = pg_dashboard_v2_goal_narrowing();
    $out = array();

    foreach (is_array($goals) ? $goals : array() as $goal) {
        if (!is_array($goal)) {
            continue;
        }

        $name = pg_dashboard_v2_line_clean($goal['name'] ?? '', 60);
        $metric = $goal['metric'] ?? '';
        $target = $goal['target'] ?? 0;
        $target = (is_int($target) || (is_string($target) && ctype_digit($target)) || (is_float($target) && (floor($target) === $target))) ? (int) $target : 0;

        if (($name === '') || !is_string($metric) || !in_array($metric, $metrics, true) || ($target < 1) || ($target > PG_DASHBOARD_V2_GOAL_MAX)) {
            continue;
        }

        $clean = array(
            'name'   => $name,
            'metric' => $metric,
            'target' => $target,
            'span'   => in_array($goal['span'] ?? '', pg_dashboard_v2_goal_spans(), true) ? $goal['span'] : 'month',
        );

        $only = $goal['only'] ?? 0;
        $only = (is_int($only) || (is_string($only) && ctype_digit($only))) ? (int) $only : 0;

        if (($only > 0) && isset($narrowing[$metric])) {
            if (($known !== null) && !$known($narrowing[$metric], $only)) {
                continue;
            }

            $clean['only'] = $only;
        }

        // The start of the span whose reaching the bell already told
        // (pg_dashboard_v2_goal_told_due()). Read from the stored layout; a
        // save never takes it from the card (pg_dashboard_v2_goals_keep_told()).
        $told = $goal['told'] ?? 0;

        if ((is_int($told) || (is_string($told) && ctype_digit($told))) && ((int) $told > 0)) {
            $clean['told'] = (int) $told;
        }

        $out[] = $clean;

        if (count($out) >= PG_DASHBOARD_V2_MAX_GOALS) {
            break;
        }
    }

    return $out;
}

/**
 * The stored goals the card draws, in their order and numbered from 0 as
 * the card's script numbers them: a goal on a metric the person can no
 * longer count stays stored but is not drawn, so it takes no number. Pure.
 *
 * @param array    $goals   cleaned goals, as stored
 * @param string[] $allowed the metric keys the person may count
 * @return array list of goals
 */
function pg_dashboard_v2_goals_drawn($goals, $allowed)
{
    $out = array();

    foreach ($goals as $goal) {
        if (in_array($goal['metric'] ?? '', $allowed, true)) {
            $out[] = $goal;
        }
    }

    return $out;
}

/**
 * The records a pin may open, as the panel's search names them: the screen
 * that edits one and its icon.
 *
 * @return array type => array(script, icon)
 */
function pg_dashboard_v2_pin_types()
{
    return array(
        'page'           => array('edit_page.php', 'bi-file-earmark-text'),
        'form'           => array('edit_page.php', 'bi-ui-checks'),
        'product'        => array('edit_product.php', 'bi-box-seam'),
        'product_group'  => array('edit_product_group.php', 'bi-boxes'),
        'offer'          => array('edit_offer.php', 'bi-percent'),
        'menu'           => array('edit_menu.php', 'bi-menu-button'),
        'calendar'       => array('edit_calendar.php', 'bi-calendar3'),
        'email_campaign' => array('edit_email_campaign_profile.php', 'bi-megaphone'),
        'user'           => array('edit_user.php', 'bi-person-circle'),
        'contact'        => array('edit_contact.php', 'bi-person-vcard'),
        'common_region'  => array('edit_common_region.php', 'bi-columns-gap'),
        'design_region'  => array('edit_designer_region.php', 'bi-code-square'),
        'login_region'   => array('edit_login_region.php', 'bi-shield-lock'),
        'short_link'     => array('edit_short_link.php', 'bi-link-45deg'),
        'order'          => array('view_order.php', 'bi-receipt'),
    );
}

/**
 * Pins sent by the card, cleaned. A pin is a record ({t, id, l}: a type of
 * pg_dashboard_v2_pin_types(), its id and the name the search showed) or a
 * panel screen ({t: "screen", u, l, i}: a script of the panel with an
 * optional query, never a path, scheme or host). At most eight, each once.
 * Pure.
 *
 * @param mixed $pins
 * @return array list of pins
 */
function pg_dashboard_v2_pins_clean($pins)
{
    $types = pg_dashboard_v2_pin_types();
    $out = array();
    $seen = array();

    foreach (is_array($pins) ? $pins : array() as $pin) {
        if (!is_array($pin) || !isset($pin['t']) || !is_string($pin['t'])) {
            continue;
        }

        $label = pg_dashboard_v2_line_clean($pin['l'] ?? '', 80);

        if ($label === '') {
            continue;
        }

        if ($pin['t'] === 'screen') {
            $url = $pin['u'] ?? '';
            $icon = $pin['i'] ?? '';

            if (!is_string($url) || !preg_match('/^[a-z0-9_]+\.php(\?[A-Za-z0-9_=&%.,:+-]*)?$/', $url)) {
                continue;
            }

            $clean = array('t' => 'screen', 'u' => $url, 'l' => $label, 'i' => (is_string($icon) && preg_match('/^bi-[a-z0-9-]{1,40}$/', $icon)) ? $icon : 'bi-window');
            $key = 'screen:' . $url;
        } else {
            $id = $pin['id'] ?? 0;
            $id = (is_int($id) || (is_string($id) && ctype_digit($id))) ? (int) $id : 0;

            if (!isset($types[$pin['t']]) || ($id < 1)) {
                continue;
            }

            $clean = array('t' => $pin['t'], 'id' => $id, 'l' => $label);
            $key = $pin['t'] . ':' . $id;
        }

        if (isset($seen[$key])) {
            continue;
        }

        $seen[$key] = true;
        $out[] = $clean;

        if (count($out) >= PG_DASHBOARD_V2_MAX_PINS) {
            break;
        }
    }

    return $out;
}

/**
 * Where a cleaned pin goes, and its icon. Pure.
 *
 * @param array $pin
 * @return array url, icon
 */
function pg_dashboard_v2_pin_target($pin)
{
    if ($pin['t'] === 'screen') {
        return array('url' => $pin['u'], 'icon' => $pin['i']);
    }

    $types = pg_dashboard_v2_pin_types();

    return array('url' => $types[$pin['t']][0] . '?id=' . (int) $pin['id'], 'icon' => $types[$pin['t']][1]);
}

/**
 * The notes sent by the card, cleaned: plain text, line ends as "\n",
 * control characters but tabs and line ends out, at most 2,000 characters.
 * Pure.
 *
 * @param mixed $text
 * @return string
 */
function pg_dashboard_v2_notes_clean($text)
{
    if (!is_string($text)) {
        return '';
    }

    $text = str_replace(array("\r\n", "\r"), "\n", $text);
    $text = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $text);

    return mb_substr((string) $text, 0, PG_DASHBOARD_V2_MAX_NOTES);
}

/**
 * The text an older notes card kept in a stored layout, cleaned. Pure.
 *
 * @param string $json the stored layout
 * @return string '' when there is none
 */
function pg_dashboard_v2_notes_stored($json)
{
    $layout = json_decode((string) $json, true);

    return (is_array($layout) && isset($layout['notes'])) ? pg_dashboard_v2_notes_clean($layout['notes']) : '';
}

/**
 * A stored layout with the old card's text taken out and every other part
 * left as it was. Pure.
 *
 * @param string $json
 * @return string|null null when the layout cannot be read
 */
function pg_dashboard_v2_notes_cleared($json)
{
    $layout = json_decode((string) $json, true);

    if (!is_array($layout)) {
        return null;
    }

    $layout['notes'] = '';
    $out = json_encode($layout, JSON_UNESCAPED_UNICODE);

    return ($out === false) ? null : $out;
}

/**
 * Moves the old card's text into My Notes: it becomes one note, and only
 * once that note is written is the text taken out of the layout. An empty
 * text makes no note, and a text of blanks is cleared without one; a note
 * that could not be written leaves the text for the next visit. Once
 * cleared there is nothing left to move, so a second run writes nothing.
 * Pure but for the three callables.
 *
 * @param callable $read  () => string, the text as stored now
 * @param callable $save  (string $body) => int, the new note's id, 0 on failure
 * @param callable $clear () => bool, takes the text out of the layout
 * @return int the new note's id, 0 when nothing was moved
 */
function pg_dashboard_v2_notes_move($read, $save, $clear)
{
    $text = (string) $read();

    if ($text === '') {
        return 0;
    }

    if (trim($text) === '') {
        $clear();
        return 0;
    }

    $note_id = (int) $save($text);

    if ($note_id <= 0) {
        return 0;
    }

    $clear();

    return $note_id;
}

/**
 * The move of pg_dashboard_v2_notes_move() on the person's stored layout,
 * through the notes' own save (ws_note_save(), with its rights and limits).
 * A named lock holds it to one request at a time, and the text is read
 * again inside it, so two cards drawn at once never write two notes; a
 * request that finds the lock taken leaves the move to the one holding it.
 *
 * @param array $user
 * @param array $viewer ws_viewer() of the person
 * @return int the new note's id, 0 when nothing was moved
 */
function pg_dashboard_v2_notes_move_stored($user, $viewer)
{
    $user_id = (int) $user['id'];
    $row = pg_dashboard_v2_row($user_id);

    // Nothing stored: no lock taken on most visits.
    if (($user_id <= 0) || !function_exists('ws_note_save') || (pg_dashboard_v2_notes_stored($row['layout'] ?? '') === '')) {
        return 0;
    }

    // GET_LOCK names belong to the whole server, so the database is part
    // of the name.
    $lock = "CONCAT('pg_dash_notes.', MD5(CONCAT(DATABASE(), '." . $user_id . "')))";

    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", 0)") !== 1) {
        return 0;
    }

    $note_id = pg_dashboard_v2_notes_move(
        function () use ($user_id) {
            $row = pg_dashboard_v2_row($user_id);
            return pg_dashboard_v2_notes_stored($row['layout'] ?? '');
        },
        function ($body) use ($viewer) {
            $saved = ws_note_save($viewer, array('note_id' => 0, 'title' => '', 'body' => $body));
            return !empty($saved['ok']) ? (int) $saved['note_id'] : 0;
        },
        function () use ($user_id) {
            $row = pg_dashboard_v2_row($user_id);
            $json = pg_dashboard_v2_notes_cleared($row['layout'] ?? '');
            return ($json !== null) && pg_dashboard_v2_layout_write($user_id, $json);
        }
    );

    db_value("SELECT RELEASE_LOCK(" . $lock . ")");

    return $note_id;
}

/**
 * When a goal's span began and ends, in the site's time: today from 00:00,
 * the week from Monday 00:00, the month, the quarter (January, April, July,
 * October) or the year from its first day; each to the start of the next.
 * Pure.
 *
 * @param string $span a key of pg_dashboard_v2_goal_spans()
 * @param int    $now  unix time
 * @return array start, end (unix times)
 */
function pg_dashboard_v2_goal_span($span, $now)
{
    $year = (int) date('Y', $now);
    $month = (int) date('n', $now);

    switch ($span) {
        case 'day':
            $start = mktime(0, 0, 0, $month, (int) date('j', $now), $year);
            return array('start' => $start, 'end' => mktime(0, 0, 0, $month, (int) date('j', $now) + 1, $year));
        case 'week':
            $start = strtotime('monday this week', $now);
            return array('start' => $start, 'end' => strtotime('+1 week', $start));
        case 'quarter':
            $first = (int) (floor(($month - 1) / 3) * 3) + 1;
            return array('start' => mktime(0, 0, 0, $first, 1, $year), 'end' => mktime(0, 0, 0, $first + 3, 1, $year));
        case 'year':
            return array('start' => mktime(0, 0, 0, 1, 1, $year), 'end' => mktime(0, 0, 0, 1, 1, $year + 1));
    }

    return array('start' => mktime(0, 0, 0, $month, 1, $year), 'end' => mktime(0, 0, 0, $month + 1, 1, $year));
}

/**
 * The spans a goal ran over up to now, oldest first, the running one last:
 * each starts where the one before it ended. Pure.
 *
 * @param string $span  a key of pg_dashboard_v2_goal_spans()
 * @param int    $now   unix time
 * @param int    $count how many spans
 * @return array[] start, end (unix times)
 */
function pg_dashboard_v2_goal_spans_back($span, $now, $count)
{
    $spans = array();
    $at = (int) $now;

    for ($i = 0; $i < max(1, (int) $count); $i++) {
        $one = pg_dashboard_v2_goal_span($span, $at);
        array_unshift($spans, $one);
        $at = $one['start'] - 1;
    }

    return $spans;
}

/**
 * Whether the bell should tell the person their goal was reached: the goal
 * is reached and the bell has not told it in this span yet. Pure.
 *
 * @param array  $goal  a cleaned goal; told is the span start last told
 * @param string $state pg_dashboard_v2_goal_progress()'s state
 * @param int    $start the running span's start
 * @return bool
 */
function pg_dashboard_v2_goal_told_due($goal, $state, $start)
{
    return ($state === 'done') && ((int) ($goal['told'] ?? 0) !== (int) $start);
}

/**
 * The goals with the spans the bell has now told marked on them. A mark is
 * kept only where the goal at its place is still the one told about, so a
 * list changed in between is never marked on the wrong goal. Pure.
 *
 * @param array $goals cleaned goals, as stored
 * @param array $marks index => array(goal, start)
 * @return array|null the goals marked; null when none changed
 */
function pg_dashboard_v2_goals_told($goals, $marks)
{
    $changed = false;

    foreach ($marks as $index => $mark) {
        $goal = $goals[$index] ?? null;

        if (!is_array($goal)) {
            continue;
        }

        $was = $goal;
        unset($was['told']);
        $told = $mark[0];
        unset($told['told']);

        if ($was !== $told) {
            continue;
        }

        $goals[$index]['told'] = (int) $mark[1];
        $changed = true;
    }

    return $changed ? $goals : null;
}

/**
 * The goals a save writes, with the bell's marks taken from the stored
 * goals and never from what the card sent: a dashboard opened before a
 * goal was reached would otherwise save its list without the mark, and the
 * bell would tell the same span again. A sent goal keeps the mark of a
 * stored goal with the same metric, target, span and "Only for", the one
 * with the same name first; each stored mark is given once. Pure.
 *
 * @param array $sent   cleaned goals, as the card sent them
 * @param array $stored cleaned goals, as stored before the save
 * @return array
 */
function pg_dashboard_v2_goals_keep_told($sent, $stored)
{
    $key = function ($goal) {
        return $goal['metric'] . '|' . (int) $goal['target'] . '|' . $goal['span'] . '|' . (int) ($goal['only'] ?? 0);
    };
    $marks = array();

    foreach ($stored as $goal) {
        if ((int) ($goal['told'] ?? 0) > 0) {
            $marks[] = array('key' => $key($goal), 'name' => $goal['name'], 'told' => (int) $goal['told']);
        }
    }

    foreach ($sent as $i => $goal) {
        unset($sent[$i]['told']);
    }

    // Same name first, so two goals alike but for their name keep their own.
    foreach (array(true, false) as $by_name) {
        foreach ($sent as $i => $goal) {
            if (isset($sent[$i]['told'])) {
                continue;
            }

            foreach ($marks as $m => $mark) {
                if (($mark['key'] === $key($goal)) && (!$by_name || ($mark['name'] === $goal['name']))) {
                    $sent[$i]['told'] = $mark['told'];
                    unset($marks[$m]);
                    break;
                }
            }
        }
    }

    return $sent;
}

/**
 * The stored goals as the card is sent them: with the spans the bell told
 * on this read marked, once the marks were written. The card saves its list
 * back on a move, a delete or an edit, so a list sent without the mark
 * would drop it and the bell would tell the same span again. Pure.
 *
 * @param array $goals   cleaned goals, as stored before the read
 * @param array $marks   index => array(goal, start)
 * @param bool  $written whether pg_dashboard_v2_goals_told_write() wrote them
 * @return array
 */
function pg_dashboard_v2_goals_sent($goals, $marks, $written)
{
    if (!$marks || !$written) {
        return $goals;
    }

    $marked = pg_dashboard_v2_goals_told($goals, $marks);

    return ($marked === null) ? $goals : $marked;
}

/**
 * A goal's progress: the share reached and a tone measured against the
 * share of the span gone by, so 40% on the third day of a month is ahead
 * and 40% on its last day is behind. Pure.
 *
 * @param int|float $value  counted so far
 * @param int       $target
 * @param float     $gone   share of the span gone by, 0-1
 * @return array pct (whole, may pass 100), ring (0-1), state (done, ahead, behind)
 */
function pg_dashboard_v2_goal_progress($value, $target, $gone)
{
    $target = max(1, (int) $target);
    $share = max(0, (float) $value) / $target;
    $gone = min(1, max(0, (float) $gone));

    if ($share >= 1) {
        $state = 'done';
    } elseif ($share >= $gone) {
        $state = 'ahead';
    } else {
        $state = 'behind';
    }

    return array(
        'pct'   => (int) floor($share * 100),
        'ring'  => min(1, $share),
        'state' => $state,
    );
}

/**
 * The layout a personal part is written into. The person's own layout when
 * it holds a cards list; else the one the page draws for them (their role's
 * default, pg_dashboard_v2_row_for()), with the default's goals, pins and
 * notes replaced by the person's own; else the fallback (the first preset).
 * Pure.
 *
 * @param string $own       the person's stored layout JSON
 * @param string $effective the layout JSON the page draws
 * @param array  $fallback  the layout used when neither has cards
 * @return array
 */
function pg_dashboard_v2_personal_base($own, $effective, $fallback)
{
    $mine = json_decode((string) $own, true);

    if (is_array($mine) && isset($mine['cards']) && is_array($mine['cards'])) {
        return $mine;
    }

    $drawn = json_decode((string) $effective, true);
    $base = (is_array($drawn) && isset($drawn['cards']) && is_array($drawn['cards'])) ? $drawn : $fallback;

    foreach (array('goals' => array(), 'pins' => array(), 'notes' => '') as $part => $empty) {
        $base[$part] = (is_array($mine) && isset($mine[$part])) ? $mine[$part] : $empty;
    }

    return $base;
}

/**
 * Write one personal part into the person's stored layout. With nothing
 * stored yet the layout starts as the page draws it (the role default, else
 * the first preset), so saving a pin never changes or empties the grid.
 *
 * @param array  $user
 * @param string $part  goals or pins
 * @param mixed  $value what the card sent
 * @return array|null the cleaned part, null when it could not be written
 */
function pg_dashboard_v2_personal_save($user, $part, $value)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/presets.php');

    switch ((string) $part) {
        case 'goals':
            // A goal narrowed to a record that is gone (deleted, binned)
            // leaves with the save, as one on a metric no longer counted.
            $clean = pg_dashboard_v2_goals_clean($value, pg_dashboard_v2_goal_metrics_allowed($user), 'pg_dashboard_v2_goal_only_known');
            break;
        case 'pins':
            $clean = pg_dashboard_v2_pins_clean($value);
            break;
        // The notes card writes into My Notes; the layout's old text is
        // only ever cleared (pg_dashboard_v2_notes_move_stored()).
        default:
            return null;
    }

    $row = pg_dashboard_v2_row($user['id']);
    $own = (string) ($row['layout'] ?? '');
    $mine = json_decode($own, true);
    $effective = '';

    if (!is_array($mine) || !isset($mine['cards']) || !is_array($mine['cards'])) {
        $drawn = pg_dashboard_v2_row_for($user);
        $effective = (string) ($drawn['layout'] ?? '');
    }

    $layout = pg_dashboard_v2_personal_base($own, $effective, pg_dashboard_v2_preset_layout('', defined('ECOMMERCE') && (ECOMMERCE === true)));

    if ($part === 'goals') {
        $clean = pg_dashboard_v2_goals_keep_told($clean, pg_dashboard_v2_goals_clean(is_array($mine) ? ($mine['goals'] ?? array()) : array(), array_keys(pg_dashboard_v2_goal_metrics())));
    }

    $layout[$part] = $clean;
    $json = json_encode($layout, JSON_UNESCAPED_UNICODE);

    if (($json === false) || (strlen($json) > PG_DASHBOARD_V2_MAX_LAYOUT) || !pg_dashboard_v2_layout_write($user['id'], $json)) {
        return null;
    }

    return array('value' => $clean);
}

/**
 * One personal part of the person's stored layout, as stored.
 *
 * @param array  $user
 * @param string $part goals, pins or notes
 * @return mixed array for goals and pins, string for notes
 */
function pg_dashboard_v2_personal($user, $part)
{
    $row = pg_dashboard_v2_row($user['id']);
    $layout = json_decode((string) ($row['layout'] ?? ''), true);
    $value = is_array($layout) ? ($layout[$part] ?? null) : null;

    if ($part === 'notes') {
        return is_string($value) ? $value : '';
    }

    return is_array($value) ? $value : array();
}
