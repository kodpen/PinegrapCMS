<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A signed-in member's like of a record (a submitted form shown on its record
 * page): who may like which record, the switch a record view stores, the like
 * itself and its number, and the likes removed with a record or an account.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: record_likes.
//
// A like is a record_likes row (form_id, user_id, created_timestamp; one a
// member and record). It belongs to the record, not to the page it was given
// on, so every page that shows the record gives one number. The number is
// counted from the rows; no column keeps it. Only an account likes: nothing
// is stored of a visitor who is not signed in. record_like.php is the door.
// Likes from the Fediverse (ap_reactions) are a number of their own.
//
// On the record page a Form Item View draws the like with these bindings,
// while its Likes switch is on:
//   action record_like (a link or a button)  likes or takes the like back;
//                                            asks a visitor to sign in
//   text   record_like_count                 how many members like it
//   shown when record_has_likes, record_liked_by_me
// After the widget's last day (likes_until) nobody likes or takes a like
// back: the control's place says that the voting has ended, the number stays.
// assets/js/pg_record_like.js sends the like in place; a button works
// without it. A Form List View prints record_like_count on its cards and
// orders by it (pg_sw_counter_order_sql()).
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Whether the table is there: the files of a release land before its upgrade
 * runs.
 *
 * @return bool
 */
function pg_record_likes_ready()
{
    return function_exists('pg_schema_has') && pg_schema_has('record_likes');
}

/**
 * Why a member may not like (or take back a like of) a record, or '' when
 * they may. Pure. The checks run in this order, so a record the member may
 * not see answers as a missing one, whatever the page's switch:
 *
 * - sign_in: no account (user_id is not an int above 0).
 * - not_found: no record, or a page or record the member may not see.
 * - off: the page's record view does not take likes.
 * - ended: the last day of the page's record view is over.
 * - own: the member sent the record.
 *
 * @param mixed $facts user_id (int), record (row: id, user_id; null for
 *                     none), likes_on (bool), likes_ended (bool),
 *                     may_read (bool)
 * @return string
 */
function pg_record_like_refusal($facts)
{
    if (!is_array($facts)) {
        return 'not_found';
    }

    $user_id = (isset($facts['user_id']) && is_int($facts['user_id'])) ? $facts['user_id'] : 0;

    if ($user_id <= 0) {
        return 'sign_in';
    }

    $record = (isset($facts['record']) && is_array($facts['record'])) ? $facts['record'] : array();

    if (!isset($record['id']) || ((int) $record['id'] <= 0) || !isset($facts['may_read']) || ($facts['may_read'] !== true)) {
        return 'not_found';
    }

    if (!isset($facts['likes_on']) || ($facts['likes_on'] !== true)) {
        return 'off';
    }

    if (!empty($facts['likes_ended'])) {
        return 'ended';
    }

    if (isset($record['user_id']) && ((int) $record['user_id'] === $user_id)) {
        return 'own';
    }

    return '';
}

/**
 * Whether a record view's stored options turn likes on: the key a comments
 * widget keeps its own switch under. Pure. A widget stored before the switch
 * existed has no 'likes' key and takes none.
 *
 * @param mixed $cfg the form_item_view widget's system_region_config
 * @return bool
 */
function pg_record_likes_switch($cfg)
{
    return pg_comment_likes_switch($cfg);
}

/**
 * Whether the last day a record view takes likes on is over: its option
 * likes_until (YYYY-MM-DD), a day in the site's time zone, holds through the
 * end of that day. Empty, or no day of the calendar, sets no end.
 *
 * @param mixed    $cfg the form_item_view widget's system_region_config
 * @param int|null $now the moment asked for, null for this one
 * @return bool
 */
function pg_record_likes_ended($cfg, $now = null)
{
    $until = (is_array($cfg) && isset($cfg['likes_until']) && is_string($cfg['likes_until'])) ? $cfg['likes_until'] : '';

    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $until, $day) || !checkdate((int) $day[2], (int) $day[3], (int) $day[1])) {
        return false;
    }

    return date('Y-m-d', ($now === null) ? time() : (int) $now) > $until;
}

/**
 * What pg_record_like_refusal() is asked for a record on a page and the
 * member signed in now: whether the page's record view shows them the record
 * (the page's view access, the widget's access setting and record filters)
 * and takes likes, and until when. A record staff see only as a preview of one that is not
 * live is not shown.
 *
 * @param int $page_id   the page the like is given on
 * @param int $record_id forms.id
 * @return array the facts
 */
function pg_record_like_facts($page_id, $record_id)
{
    $user_id = (defined('USER_ID') && is_scalar(USER_ID)) ? (int) USER_ID : 0;
    $signed_in = defined('USER_LOGGED_IN') && (USER_LOGGED_IN == true) && ($user_id > 0);
    $facts = array(
        'user_id' => $signed_in ? $user_id : 0,
        'record' => null,
        'likes_on' => false,
        'likes_ended' => false,
        'may_read' => false,
    );

    if (!$signed_in || ($page_id <= 0) || ($record_id <= 0)) {
        return $facts;
    }

    $result = db_q("SELECT page_folder FROM page WHERE page_id = ?", array((string) (int) $page_id));
    $page = $result ? mysqli_fetch_assoc($result) : null;

    if (!is_array($page) || !pg_page_view_access($page_id, $page['page_folder'])) {
        return $facts;
    }

    $context = pg_sw_record_comment_context($page_id, $record_id);

    if (!is_array($context) || !is_array($context['form'])) {
        return $facts;
    }

    $widget = pg_sw_page_widget($page_id, 'form_item_view');
    $facts['record'] = $context['form'];
    $facts['may_read'] = ($context['visible'] === true);
    $facts['likes_on'] = is_array($widget) && pg_record_likes_switch($widget['cfg']);
    $facts['likes_ended'] = is_array($widget) && pg_record_likes_ended($widget['cfg']);

    return $facts;
}

/**
 * How many members like a record.
 *
 * @param int $record_id forms.id
 * @return int|null null when the query failed
 */
function pg_record_like_count($record_id)
{
    if (!pg_record_likes_ready()) {
        return 0;
    }

    $result = db_q("SELECT COUNT(*) FROM record_likes WHERE form_id = ?", array((string) (int) $record_id));
    $row = $result ? mysqli_fetch_row($result) : null;

    return is_array($row) ? (int) $row[0] : null;
}

/**
 * Likes or unlikes a record for a member: a like that is already there, or
 * an unlike of none, changes nothing. The row is written from the record's
 * own, so a record deleted meanwhile gets none. The caller has asked
 * pg_record_like_refusal().
 *
 * @param int  $record_id
 * @param int  $user_id
 * @param bool $like
 * @return int|null the record's likes afterwards, null when a statement
 *                  failed
 */
function pg_record_like_set($record_id, $user_id, $like)
{
    $record = (string) (int) $record_id;
    $user = (string) (int) $user_id;

    if ($like) {
        $done = db_q(
            "INSERT IGNORE INTO record_likes (form_id, user_id, created_timestamp)
            SELECT id, ?, ? FROM forms WHERE id = ?",
            array($user, (string) time(), $record));
    } else {
        $done = db_q("DELETE FROM record_likes WHERE form_id = ? AND user_id = ?", array($record, $user));
    }

    return $done ? pg_record_like_count($record_id) : null;
}

/**
 * Whether the member has used up their likes of records for the window, by
 * the limit of likes of comments (pg_like_throttled()).
 *
 * @param int $user_id
 * @return bool
 */
function pg_record_like_throttled($user_id)
{
    return pg_like_throttled($user_id, 'record');
}

/**
 * Removes the likes of records, when the records are deleted, so a record id
 * the database hands out again starts with none.
 *
 * @param mixed $record_ids forms.id
 * @return bool false when the statement failed
 */
function pg_record_likes_forget_records($record_ids)
{
    $ids = array();

    foreach ((array) $record_ids as $id) {
        if (is_scalar($id) && !is_bool($id) && ((int) $id > 0)) {
            $ids[(int) $id] = true;
        }
    }

    if (!$ids || !pg_record_likes_ready()) {
        return true;
    }

    return db_q("DELETE FROM record_likes WHERE form_id IN (" . implode(',', array_keys($ids)) . ")") !== false;
}

/**
 * Removes the like a record's own member gave it before it was theirs: a
 * record is given to an account later than it was sent, and nobody likes
 * their own. Without this the like would count for good, as its member is
 * refused both ways. Every place that gives a record an account calls it.
 *
 * @param mixed $record_id forms.id, its user_id already written
 * @return bool false when the statement failed
 */
function pg_record_likes_forget_own($record_id)
{
    $record_id = (is_scalar($record_id) && !is_bool($record_id)) ? (int) $record_id : 0;

    if (($record_id <= 0) || !pg_record_likes_ready()) {
        return true;
    }

    return db_q("DELETE FROM record_likes WHERE (form_id = ?) AND (user_id = (SELECT user_id FROM forms WHERE id = ?))", array((string) $record_id, (string) $record_id)) !== false;
}

/**
 * Removes a deleted account's likes of records (pg_user_delete()).
 *
 * @param mixed $user_id
 * @return bool false when the statement failed
 */
function pg_record_likes_forget_user($user_id)
{
    $user_id = (is_scalar($user_id) && !is_bool($user_id)) ? (int) $user_id : 0;

    if (($user_id <= 0) || !pg_record_likes_ready()) {
        return true;
    }

    return db_q("DELETE FROM record_likes WHERE user_id = ?", array((string) $user_id)) !== false;
}

/**
 * How a Form Item View draws its like: 'press' for a member signed in,
 * 'sign_in' for a visitor, 'ended' for everybody once its last day is over,
 * '' when it draws none (the switch is off, an
 * e-mail, the search index, a widget the door would not ask because the
 * page's first record view is another one, no table yet).
 *
 * @param mixed $cfg       the widget's system_region_config
 * @param int   $widget_id
 * @param int   $page_id
 * @param bool  $email
 * @return string
 */
function pg_record_like_mode($cfg, $widget_id, $page_id, $email)
{
    if (!pg_record_likes_switch($cfg) || $email || ((int) $page_id <= 0)
        || (defined('UPDATE_SEARCH_INDEX') && (UPDATE_SEARCH_INDEX === true)) || !pg_record_likes_ready()) {
        return '';
    }

    $first = pg_sw_page_widget($page_id, 'form_item_view');

    if (!is_array($first) || ((int) $first['id'] !== (int) $widget_id)) {
        return '';
    }

    // A stored copy of the page ends with the site's day (pg_page_cache_ends()),
    // so none shows the control after it.
    if (pg_record_likes_ended($cfg)) {
        return 'ended';
    }

    return (defined('USER_LOGGED_IN') && (USER_LOGGED_IN == true) && defined('USER_ID') && ((int) USER_ID > 0)) ? 'press' : 'sign_in';
}

/**
 * Wires the like of a record in a Form Item View's tree (see the top of
 * this file for its bindings). With $mode '' the controls go, and the two
 * conditions are left to the widget, which shows nothing for a flag it does
 * not set. Otherwise a control is wired by _pg_like_control() and drawn
 * under the internal flag pg_record_like_ok; an element shown by one of the
 * two conditions stands between a pair of marks that
 * pg_record_like_finish() reads; an element bound to the count is marked
 * for the script and is not cut out while there is no like yet. A control
 * inside another form or inside a list of the record's has no place and
 * goes. With 'ended' the first control's place says that the voting has
 * ended, whatever condition the control had, and the others go.
 *
 * @param array  $node
 * @param string $mode    pg_record_like_mode()
 * @param int    $page_id
 * @param bool   $placed  false below a form or a list
 * @param bool   $said    the end of the voting stands in the tree already
 * @param bool   $own_count the form has a field named record_like_count,
 *                          which keeps the name
 */
function pg_record_like_bindings(&$node, $mode, $page_id, $placed = true, &$said = false, $own_count = false)
{
    static $marks = 0;

    if ($mode !== '') {
        pg_widget_load('comments');
    }

    if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) {
        return;
    }

    $html = function ($markup) {
        return array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => $markup), 'children' => array());
    };
    $kept = array();

    foreach ($node['children'] as $child) {
        if (!is_array($child)) {
            $kept[] = $child;
            continue;
        }

        $bindings = (isset($child['props']['_bindings']) && is_array($child['props']['_bindings'])) ? $child['props']['_bindings'] : array();
        $condition = isset($bindings['eo_visible_if']) ? $bindings['eo_visible_if'] : '';
        $form = isset($child['type'], $child['props']['tag']) && ($child['type'] === 'semantic') && (strtolower((string) $child['props']['tag']) === 'form');
        pg_record_like_bindings($child, $mode, $page_id, $placed && !$form && !pg_sw_list_is_sourced($child), $said, $own_count);

        // "Show only when the number of likes is not empty" is the condition
        // "has likes", so the script can follow it too.
        if (($mode !== '') && !$own_count && ($condition === '') && pg_record_like_count_not_empty($child)) {
            $condition = 'record_has_likes';
            unset($child['props']['_bindings']['show_if'], $child['props']['_bindParams']['show_if']);
        }

        $conditional = ($mode !== '') && in_array($condition, array('record_has_likes', 'record_liked_by_me'), true);

        if ($conditional) {
            unset($child['props']['_bindings']['eo_visible_if']);
        }

        // The number, also as the words of a control itself.
        if (($mode !== '') && !$own_count && isset($bindings['text']) && ($bindings['text'] === 'record_like_count')) {
            _pg_comments_set_attrs($child, array('data-pg-record-like-count' => 1), array('data-pg-record-like-count' => '^^submitted_form_id^^'));

            if (isset($child['props']['cssClass'])) {
                $child['props']['cssClass'] = trim(preg_replace('/(^|\s)pg-hide-if-empty(?=\s|$)/', '', (string) $child['props']['cssClass']));
            }
        }

        if (isset($bindings['action']) && ($bindings['action'] === 'record_like')) {
            if ($mode === 'ended') {
                if ($said || !$placed || (pg_record_like_control($child, 'press', $page_id) === null)) {
                    continue;
                }

                $said = true;
                $conditional = false;
                $child = $html('<span class="pg-record-likes-ended small text-body-secondary">' . h(lang('Voting has ended.')) . '</span>'); /* @pg-site-output */
            } else {
                $child = (($mode !== '') && $placed) ? pg_record_like_control($child, $mode, $page_id) : null;
            }

            if ($child === null) {
                continue;
            }

            $child = array('type' => 'root', 'props' => array('_bindings' => array('eo_visible_if' => 'pg_record_like_ok')), 'children' => array($child));
        }

        if ($conditional) {
            $mark = ++$marks;
            $kept[] = $html('<!--pg-like:' . (($condition === 'record_has_likes') ? 'has' : 'mine') . ':' . $mark . '-->');
            $kept[] = $child;
            $kept[] = $html('<!--/pg-like:' . $mark . '-->');
            continue;
        }

        $kept[] = $child;
    }

    $node['children'] = $kept;
}

/**
 * Whether a node's one value condition is that the number of likes is not
 * empty. Pure.
 *
 * @param array $node
 * @return bool
 */
function pg_record_like_count_not_empty($node)
{
    $props = isset($node['props']) ? $node['props'] : null;
    $spec = pg_sw_cond_present($props) ? pg_sw_cond_specs($props) : null;

    return is_array($spec) && (count($spec['conds']) === 1)
        && ($spec['conds'][0]['token'] === 'record_like_count') && ($spec['conds'][0]['op'] === 'not_empty');
}

/**
 * One record's like control, wired for the way the visitor likes, or null
 * when it cannot be (_pg_like_control()).
 *
 * @param array  $node
 * @param string $mode    'press' or 'sign_in'
 * @param int    $page_id
 * @return array|null
 */
function pg_record_like_control($node, $mode, $page_id)
{
    pg_widget_load('comments');

    $here = pg_url_without_send_to(explode('#', (string) get_request_uri())[0]);
    $sign_in = array('data' => array('data-pg-record-like-sign-in' => ''), 'href' => '', 'action' => '', 'hidden' => '');

    if ($mode === 'sign_in') {
        $url = (string) pg_comments_widget_login_url($page_id, $here);
        $sign_in['href'] = str_replace('^', '%5E', $url);
        $sign_in['action'] = explode('?', $url)[0];
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        foreach ($query as $name => $value) {
            if (is_string($value)) {
                $sign_in['hidden'] .= '<input type="hidden" name="' . pg_sw_filter_value_html($name) . '" value="' . pg_sw_filter_value_html($value) . '">';
            }
        }
    }

    return _pg_like_control($node, $mode, array(
        'data' => array('data-pg-record-like' => '^^submitted_form_id^^', 'aria-pressed' => '^^pg_record_like_pressed^^'),
        'href' => '^^form_item_view^^',
        'action' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/record_like.php',
        'form' => array('data-pg-record-like-form' => '^^submitted_form_id^^'),
        'hidden' => ($mode !== 'press') ? '' : get_token_field()
            . '<input type="hidden" name="page_id" value="' . (int) $page_id . '">'
            . '<input type="hidden" name="record_id" value="^^submitted_form_id^^">'
            . '<input type="hidden" name="action" value="^^pg_record_like_action^^">'
            . '<input type="hidden" name="send_to" value="' . pg_sw_filter_value_html($here) . '">',
    ), $sign_in);
}

/**
 * Whether a drawn template shows anything of the record's likes, so a
 * record view without them asks the database nothing.
 *
 * @param string $template
 * @return bool
 */
function pg_record_like_drawn($template)
{
    return (strpos($template, 'record_like') !== false) || (strpos($template, '<!--pg-like:') !== false);
}

/**
 * What a record's page shows of its likes.
 *
 * @param array $record forms row: id, user_id
 * @return array count (int), liked (bool: the member signed in likes it),
 *               ok (bool: the visitor may like it, or be asked to sign in;
 *               not the member who sent the record)
 */
function pg_record_like_state($record)
{
    $user_id = (defined('USER_LOGGED_IN') && (USER_LOGGED_IN == true) && defined('USER_ID')) ? (int) USER_ID : 0;
    $result = db_q("SELECT COUNT(*), SUM(user_id = ?) FROM record_likes WHERE form_id = ?", array((string) $user_id, (string) (int) $record['id']));
    $row = $result ? mysqli_fetch_row($result) : null;

    return array(
        'count' => is_array($row) ? (int) $row[0] : 0,
        'liked' => is_array($row) && ($user_id > 0) && ((int) $row[1] > 0),
        'ok' => ($user_id === 0) || ((int) $record['user_id'] !== $user_id),
    );
}

/**
 * The number of likes as a page shows it, '' at none.
 *
 * @param int $count
 * @return string
 */
function pg_record_like_count_shown($count)
{
    return ($count > 0) ? pg_format_number($count, 0) : '';
}

/**
 * Finishes the drawn record: an element that stands between the marks of
 * pg_record_like_bindings() is shown or not, and a pressed control gets the
 * classes pg-record-liked, for a design's own rules, and active, which
 * Bootstrap draws as a pressed button. For a member who may press, both
 * kinds keep their marks, and one not shown waits in a <template>, so the
 * script can change them with the like; for anybody else the marks go. Pure.
 *
 * @param mixed $html
 * @param bool  $has   members like the record
 * @param bool  $mine  the member signed in does
 * @param bool  $press the page has a control the member may press
 * @return mixed
 */
function pg_record_like_finish($html, $has, $mine, $press)
{
    if (!is_string($html)) {
        return $html;
    }

    $marks = '/<!--pg-like:(has|mine):(\d+)-->(.*?)<!--\/pg-like:\2-->/s';

    if (strpos($html, '<!--pg-like:') !== false) {
        $html = preg_replace_callback($marks, function ($m) use ($has, $mine, $press) {
            $shown = ($m[1] === 'has') ? $has : $mine;

            if (!$press) {
                return $shown ? pg_record_like_finish($m[3], $has, $mine, false) : '';
            }

            $inner = pg_record_like_finish($m[3], $has, $mine, true);

            return '<!--pg-like:' . $m[1] . ':' . $m[2] . '-->' . ($shown ? $inner : '<template>' . $inner . '</template>') . '<!--/pg-like:' . $m[2] . '-->';
        }, $html);
    }

    if (strpos($html, 'data-pg-record-like=') === false) {
        return $html;
    }

    pg_widget_load('comments');

    return pg_comments_like_pressed_class($html, 'data-pg-record-like', 'pg-record-liked active');
}

/**
 * The like's script, for a page whose HTML holds a control a member may
 * press (get_page_content.php, once everything is drawn in).
 *
 * @param string $content page HTML
 * @return string
 */
function pg_record_like_inject($content)
{
    if ((strpos($content, 'data-pg-record-like-form=') === false) || (strpos($content, '/assets/js/pg_record_like.js') !== false)) {
        return $content;
    }

    $file = '<script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_record_like.js?v='
        . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_record_like.js') . '" defer></script>' . "\n";

    // The last </body>: an earlier one can belong to markup the page shows
    // as text or carries in an attribute.
    $body = strripos($content, '</body>');

    return ($body !== false) ? substr_replace($content, $file, $body, 0) : $content . $file;
}

/**
 * How many members like each of the records, in one query: record id =>
 * number, 0 for one nobody likes and for all of them without the table.
 *
 * @param array $ids forms.id
 * @return array
 */
function pg_record_like_counts($ids)
{
    $counts = array_fill_keys(array_filter(array_map('intval', (array) $ids)), 0);

    if (!$counts || !pg_record_likes_ready()) {
        return $counts;
    }

    $rows = db_items("SELECT form_id, COUNT(*) AS number FROM record_likes WHERE form_id IN (" . implode(',', array_keys($counts)) . ") GROUP BY form_id");

    foreach (is_array($rows) ? $rows : array() as $row) {
        $counts[(int) $row['form_id']] = (int) $row['number'];
    }

    return $counts;
}
