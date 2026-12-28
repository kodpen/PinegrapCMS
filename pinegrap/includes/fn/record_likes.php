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
 * - own: the member sent the record.
 *
 * @param mixed $facts user_id (int), record (row: id, user_id; null for
 *                     none), likes_on (bool), may_read (bool)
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
 * What pg_record_like_refusal() is asked for a record on a page and the
 * member signed in now: whether the page's record view shows them the record
 * (the page's view access, the widget's access setting and record filters)
 * and takes likes. A record staff see only as a preview of one that is not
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
