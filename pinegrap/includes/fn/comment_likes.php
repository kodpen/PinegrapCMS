<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A signed-in member's like of a comment: who may like which comment, the
 * switch a comments widget stores, the like itself with the comment's count,
 * and the likes removed with a comment or an account.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: comment_likes.
//
// A like is a comment_likes row (comment_id, user_id, created_timestamp; one
// a member and comment). comments.like_count is the number shown, kept
// beside the rows so a thread's draw counts nothing: the like, the unlike and
// an account's deletion change it together with the rows, and the request
// never names it. Only an account likes: nothing is stored of a visitor who
// is not signed in. comment_like.php is the door; the comments widget asks
// the same rule for each row it draws.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Likes a member may send in PG_COMMENT_LIKE_WINDOW seconds, likes and
// unlikes together.
const PG_COMMENT_LIKE_LIMIT = 30;
const PG_COMMENT_LIKE_WINDOW = 60;

/**
 * Whether the table and the count column are there: the files of a release
 * land before its upgrade runs.
 *
 * @return bool
 */
function pg_comment_likes_ready()
{
    return function_exists('pg_schema_has')
        && pg_schema_has('comment_likes')
        && pg_schema_has('comments', 'like_count');
}

/**
 * Why a member may not like (or take back a like of) a comment, or '' when
 * they may. Pure. The checks run in this order, so a comment the member may
 * not read answers as a missing one, whatever its state:
 *
 * - sign_in: no account (user_id is not an int above 0).
 * - not_found: no comment, a comment on no page (a panel reply to a
 *   submission), or a page or thread the member may not read.
 * - off: the page's comments widget does not take likes (its switch is off,
 *   comments are off, or the classic comments block draws the thread).
 * - not_published: waiting for approval or scheduled.
 * - own: the member wrote it.
 *
 * @param mixed $facts user_id (int), comment (row: id, page_id, published,
 *                     created_user_id; null for none), likes_on (bool),
 *                     may_read (bool)
 * @return string
 */
function pg_comment_like_refusal($facts)
{
    if (!is_array($facts)) {
        return 'not_found';
    }

    $user_id = (isset($facts['user_id']) && is_int($facts['user_id'])) ? $facts['user_id'] : 0;

    if ($user_id <= 0) {
        return 'sign_in';
    }

    $comment = (isset($facts['comment']) && is_array($facts['comment'])) ? $facts['comment'] : null;
    $number = function ($key) use ($comment) {
        return (isset($comment[$key]) && is_scalar($comment[$key]) && !is_bool($comment[$key])) ? (int) $comment[$key] : 0;
    };

    if (($comment === null) || ($number('id') <= 0) || ($number('page_id') <= 0)) {
        return 'not_found';
    }

    if (!isset($facts['may_read']) || ($facts['may_read'] !== true)) {
        return 'not_found';
    }

    if (!isset($facts['likes_on']) || ($facts['likes_on'] !== true)) {
        return 'off';
    }

    if ($number('published') !== 1) {
        return 'not_published';
    }

    if ($number('created_user_id') === $user_id) {
        return 'own';
    }

    return '';
}

/**
 * Whether a comments widget's stored options turn likes on. Pure. A widget
 * stored before the switch existed has no 'likes' key and takes none.
 *
 * @param mixed $cfg the widget's system_region_config
 * @return bool
 */
function pg_comment_likes_switch($cfg)
{
    if (!is_array($cfg) || !isset($cfg['likes'])) {
        return false;
    }

    return ($cfg['likes'] === true) || ($cfg['likes'] === '1') || ($cfg['likes'] === 1);
}

/**
 * Whether a page takes likes. Pure. Every comments widget it reaches that
 * draws a thread must have the switch on, and at least one must be there; a
 * classic comments block on the page, or a page type the classic block draws
 * (pg_comments_widget_classic_thread()), takes none. A list of recent
 * comments and a widget that shows a product's questions draw no thread.
 *
 * @param mixed  $widgets   the system_region_config of each comments widget
 *                          the page reaches
 * @param mixed  $blocks    the classic comments blocks it draws
 *                          (pg_comments_page_facts()'s 'blocks')
 * @param mixed  $page_type the page row's page_type
 * @param string $switch    the widget's switch asked: likes
 *                          (pg_comment_likes_switch()) or the writer's own
 *                          edit (pg_comment_own_switch())
 * @return bool
 */
function pg_comment_likes_page_decision($widgets, $blocks, $page_type, $switch = 'pg_comment_likes_switch')
{
    pg_widget_load('comments');

    if ((is_scalar($blocks) && ((int) $blocks > 0)) || pg_comments_widget_classic_thread($page_type, false)) {
        return false;
    }

    $threads = 0;

    foreach ((is_array($widgets) ? $widgets : array()) as $cfg) {
        if ((pg_sw_widget_kind($cfg) !== 'comments') || (pg_product_question_widget_shows($cfg) === 'questions')) {
            continue;
        }

        if (!call_user_func($switch, $cfg)) {
            return false;
        }

        $threads++;
    }

    return $threads > 0;
}

/**
 * The action a post names. Pure.
 *
 * @param mixed $value
 * @return string 'like', 'unlike' or ''
 */
function pg_comment_like_action($value)
{
    return (is_string($value) && in_array($value, array('like', 'unlike'), true)) ? $value : '';
}

/**
 * A posted comment id. Pure.
 *
 * @param mixed $value
 * @return int 0 for anything but an int above 0 or its digits
 */
function pg_comment_like_comment_id($value)
{
    if (is_int($value)) {
        return max(0, $value);
    }

    if (is_string($value) && ($value !== '') && (strlen($value) <= 10) && ctype_digit($value)) {
        return (int) $value;
    }

    return 0;
}

/**
 * A count as the door answers it: digits, never below 0. Pure.
 *
 * @param mixed $count
 * @return string
 */
function pg_comment_like_count_text($count)
{
    return (string) ((is_scalar($count) && !is_bool($count)) ? max(0, (int) $count) : 0);
}

/**
 * The system_region_config of every comments widget a page reaches: those it
 * places and those placed in the shared components it reaches, each read
 * once, at most 8 levels and 500 components down, as
 * pg_comments_component_census() reads them.
 *
 * @param int $page_id
 * @return array
 */
function pg_comment_likes_page_widgets($page_id)
{
    pg_widget_load('comments');
    $census = pg_comments_tree_census(json_decode((string) pg_page_tree_json($page_id), true));
    $level = array_map('intval', array_keys($census['refs']));
    $asked = array();
    $widgets = array();
    $read = 0;

    for ($depth = 0; ($depth < 8) && $level && ($read < 500); $depth++) {
        $now = array();

        foreach ($level as $id) {
            if (($id > 0) && !isset($asked[$id])) {
                $asked[$id] = true;
                $now[] = $id;
            }
        }

        if (!$now) {
            break;
        }

        $result = db_q("SELECT id, tree_json, system_region_config FROM shared_components WHERE id IN (" . implode(',', $now) . ")");
        $next = array();

        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $cfg = json_decode((string) $row['system_region_config'], true);

            if (is_array($cfg) && (pg_sw_widget_kind($cfg) === 'comments')) {
                $widgets[] = $cfg;
            }

            foreach (array_keys(pg_comments_tree_census(json_decode((string) $row['tree_json'], true))['refs']) as $child) {
                if (!isset($asked[(int) $child])) {
                    $next[(int) $child] = true;
                }
            }

            if (++$read >= 500) {
                break;
            }
        }

        $level = array_keys($next);
    }

    return $widgets;
}

/**
 * What pg_comment_like_refusal() is asked for a comment and the member
 * signed in now: the comment's row, whether its page's comments widget takes
 * likes (comments on, pg_comment_likes_page_decision()), and whether the
 * member may read the thread (the page's view access, and the thread check a
 * new comment on it gets: a record's access setting and record filters, an
 * item the page shows).
 *
 * @param int $comment_id
 * @return array the facts, plus 'liked' (bool) and 'like_count' (int)
 */
function pg_comment_like_facts($comment_id)
{
    $user_id = (defined('USER_ID') && is_scalar(USER_ID)) ? (int) USER_ID : 0;
    $signed_in = defined('USER_LOGGED_IN') && (USER_LOGGED_IN == true) && ($user_id > 0);
    $facts = array(
        'user_id' => $signed_in ? $user_id : 0,
        'comment' => null,
        'likes_on' => false,
        'may_read' => false,
        'liked' => false,
        'like_count' => 0,
    );

    if (!$signed_in || ($comment_id <= 0)) {
        return $facts;
    }

    $result = db_q(
        "SELECT id, page_id, item_type, item_id, published, created_user_id, like_count
        FROM comments
        WHERE id = ?",
        array((string) (int) $comment_id));
    $comment = $result ? mysqli_fetch_assoc($result) : null;

    if (!is_array($comment) || ((int) $comment['page_id'] <= 0)) {
        return $facts;
    }

    $facts['comment'] = $comment;
    $facts['like_count'] = (int) $comment['like_count'];

    $result = db_q("SELECT page_folder, page_type, comments FROM page WHERE page_id = ?", array((string) (int) $comment['page_id']));
    $page = $result ? mysqli_fetch_assoc($result) : null;

    if (!is_array($page)) {
        return $facts;
    }

    if (pg_page_view_access($comment['page_id'], $page['page_folder'])) {
        $thread = pg_comment_thread_verify((int) $comment['page_id'], $page['page_type'], $comment['item_type'], $comment['item_id']);
        $facts['may_read'] = !empty($thread['accept'])
            && ((string) $thread['item_type'] === (string) $comment['item_type'])
            && ((int) $thread['item_id'] === (int) $comment['item_id']);
    }

    // A comment on a page its record left is read, and liked, on the page
    // that shows the record now.
    $read_on = $facts['may_read'] ? (int) $comment['page_id'] : pg_comment_read_elsewhere_with($comment);

    if (!$facts['may_read'] && ($read_on > 0)) {
        $facts['may_read'] = true;
        $page = db_item("SELECT page_folder, page_type, comments FROM page WHERE page_id = '" . $read_on . "'");
    }

    if ($facts['may_read'] && ((string) $page['comments'] === '1')) {
        pg_widget_load('comments');
        $facts['likes_on'] = pg_comment_likes_page_decision(
            pg_comment_likes_page_widgets($read_on),
            pg_comments_page_facts($read_on)['blocks'],
            $page['page_type']);
    }

    $result = db_q("SELECT 1 FROM comment_likes WHERE comment_id = ? AND user_id = ?", array((string) (int) $comment['id'], (string) $user_id));
    $facts['liked'] = $result && (mysqli_num_rows($result) > 0);

    return $facts;
}

/**
 * Likes or unlikes a comment for a member and keeps the comment's count with
 * it, in one transaction: a like that is already there, or an unlike of
 * none, changes nothing. The caller has asked pg_comment_like_refusal().
 *
 * @param int  $comment_id
 * @param int  $user_id
 * @param bool $like
 * @return int|null the comment's count afterwards, null when a statement
 *                  failed (nothing is kept then)
 */
function pg_comment_like_set($comment_id, $user_id, $like)
{
    $comment = (string) (int) $comment_id;
    $user = (string) (int) $user_id;

    if (!db_q("START TRANSACTION")) {
        return null;
    }

    if ($like) {
        $done = db_q("INSERT IGNORE INTO comment_likes (comment_id, user_id, created_timestamp) VALUES (?, ?, ?)", array($comment, $user, (string) time()));
        $changed = $done ? mysqli_affected_rows(db::$con) : 0;
        $count = "like_count + 1";
    } else {
        $done = db_q("DELETE FROM comment_likes WHERE comment_id = ? AND user_id = ?", array($comment, $user));
        $changed = $done ? mysqli_affected_rows(db::$con) : 0;
        $count = "IF(like_count > 0, like_count - 1, 0)";
    }

    if ($done && ($changed > 0)) {
        $done = db_q("UPDATE comments SET like_count = " . $count . " WHERE id = ?", array($comment));
    }

    $result = $done ? db_q("SELECT like_count FROM comments WHERE id = ?", array($comment)) : false;
    $row = $result ? mysqli_fetch_row($result) : null;

    if (!$done || !is_array($row)) {
        db_q("ROLLBACK");
        return null;
    }

    if (!db_q("COMMIT")) {
        db_q("ROLLBACK");
        return null;
    }

    return max(0, (int) $row[0]);
}

/**
 * Whether the member has used up their likes for the window
 * (PG_COMMENT_LIKE_LIMIT in PG_COMMENT_LIKE_WINDOW seconds). Counted per
 * account in the firewall's rate buckets, which work with the firewall off;
 * a refusal is written to the firewall log and data/firewall.log. No offence
 * is counted toward a ban: the account is limited, not the address.
 *
 * @param int $user_id
 * @return bool
 */
function pg_comment_like_throttled($user_id)
{
    return pg_like_throttled($user_id, 'comment');
}

/**
 * pg_comment_like_throttled() for one kind of like: likes of comments and
 * likes of records (pg_record_like_throttled()) are counted apart.
 *
 * @param int    $user_id
 * @param string $what 'comment' or 'record'
 * @return bool
 */
function pg_like_throttled($user_id, $what)
{
    if (!function_exists('waf_rate_exceeded')) {
        return false;
    }

    $exceeded = waf_rate_exceeded($what . '_like|' . (int) $user_id, $what . '_like', PG_COMMENT_LIKE_LIMIT, PG_COMMENT_LIKE_WINDOW);

    // The firewall's sweep runs only while the firewall is on; this counter
    // works without it, so it brings its own, as the form limits do.
    if (function_exists('waf_rate_sweep') && (mt_rand(1, 50) === 1)) {
        waf_rate_sweep();
    }

    if (!$exceeded) {
        return false;
    }

    if (function_exists('waf_log_event') && isset(db::$con) && db::$con) {
        waf_log_event('rate', 'rate-' . $what . '-like', 'rate', 5, $what . '_like.php', PG_COMMENT_LIKE_LIMIT . '/' . (int) round(PG_COMMENT_LIKE_WINDOW / 60) . 'min');
    }

    if (function_exists('waf_text_log') && function_exists('waf_client_ip')) {
        waf_text_log('DENY', (string) waf_client_ip(), array('status' => 429, 'rule' => 'rate-' . $what . '-like'));
    }

    return true;
}

/**
 * Removes the likes of the comments a WHERE clause on the comments table
 * picks; called right before those comments are deleted. Nothing before the
 * table exists.
 *
 * @param string $where  a condition on comments' columns, with ? placeholders
 * @param array  $params its values
 * @return bool false when the statement failed
 */
function pg_comment_likes_forget_comments($where, array $params = array())
{
    if (!pg_comment_likes_ready()) {
        return true;
    }

    // The derived table lets MySQL read comments while the likes go.
    return db_q(
        "DELETE FROM comment_likes
        WHERE comment_id IN (SELECT id FROM (SELECT id FROM comments WHERE " . $where . ") AS liked_comments)",
        $params) !== false;
}

/**
 * Removes the likes of comments by their ids, right before or after the
 * comments are deleted.
 *
 * @param mixed $ids
 * @return bool false when the statement failed
 */
function pg_comment_likes_forget_ids($ids)
{
    $list = array();

    foreach ((is_array($ids) ? $ids : array($ids)) as $id) {
        if (is_scalar($id) && !is_bool($id) && ((int) $id > 0)) {
            $list[(int) $id] = true;
        }
    }

    if (!$list || !pg_comment_likes_ready()) {
        return true;
    }

    return db_q("DELETE FROM comment_likes WHERE comment_id IN (" . implode(',', array_keys($list)) . ")") !== false;
}

/**
 * Removes a deleted account's likes and lowers each liked comment's count
 * (pg_user_delete(), a member's erasure). The counts go first, while the
 * rows still say which comments to lower.
 *
 * @param mixed $user_id
 * @return bool false when a statement failed
 */
function pg_comment_likes_forget_user($user_id)
{
    $user_id = (is_scalar($user_id) && !is_bool($user_id)) ? (int) $user_id : 0;

    if (($user_id <= 0) || !pg_comment_likes_ready()) {
        return true;
    }

    $user = array((string) $user_id);

    return (db_q(
        "UPDATE comments
        INNER JOIN comment_likes ON comment_likes.comment_id = comments.id
        SET comments.like_count = IF(comments.like_count > 0, comments.like_count - 1, 0)
        WHERE comment_likes.user_id = ?",
        $user) !== false)
        && (db_q("DELETE FROM comment_likes WHERE user_id = ?", $user) !== false);
}
