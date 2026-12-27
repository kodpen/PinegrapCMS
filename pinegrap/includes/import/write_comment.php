<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The comment writer of a content import (includes/fn/importers.php): a
 * comment of an export joins the thread of the record or page its post
 * became.
 *
 * - On a record it is written on the form's record page (its first form
 *   item view page), as the comments widget and add_comment.php write a
 *   record's comments; on a page, on the page itself.
 * - parent names the comment it answers by source key, so threads are kept
 *   once comments.parent_id is there; a parent not imported reads as none.
 * - A held comment is written unpublished, for the moderation screen.
 * - The commenter's name is kept, the address is not: comments carry no
 *   address column, and a commenter is never tied to a member account.
 *
 * The item's data: post (the post's source key), post_kind, parent, name,
 * email, message, published, time.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/import/write_record.php');

/**
 * A comment's text as the comments table keeps it: plain text, paragraphs
 * as blank lines. Pure.
 *
 * @param string $html
 * @return string
 */
function pg_import_comment_text($html)
{
    return pg_import_record_plain_text($html);
}

/**
 * Why a comment cannot be written on what its post became, null when it
 * can. Pure.
 *
 * @param array $data      the item's data
 * @param int   $target_id the record or page the post became, 0 when none
 * @return array|null a writer answer
 */
function pg_import_comment_target_problem($data, $target_id)
{
    if (!in_array((string) ($data['post_kind'] ?? ''), array('record', 'page'), true)) {
        return array('result' => 'skipped', 'id' => 0, 'reason' => lang('Only comments on posts and pages are imported.'));
    }

    if ((int) $target_id <= 0) {
        return array('result' => 'skipped', 'id' => 0, 'reason' => lang('The post of this comment was not imported.'));
    }

    return null;
}

/**
 * Whether any form has a page that shows its records. The form is chosen
 * after the check, so of a post that is not made yet the check knows only
 * that no choice will do.
 *
 * @return bool
 */
function pg_import_comment_any_item_page()
{
    return (int) db_value("SELECT COUNT(*) FROM form_item_view_pages
        JOIN custom_form_pages ON custom_form_pages.page_id = form_item_view_pages.custom_form_page_id
        WHERE form_item_view_pages.collection = 'a'") > 0;
}

/**
 * Where a comment goes and its text, or why it is not written: the writer
 * and the check both ask it. In the check a post of the same file stands for
 * the row the run will have made before the comment (its ids are 0 here).
 *
 * @param array $item
 * @param array $import pg_import_get()
 * @return array{reason:string,page_id:int,item_type:string,item_id:int,message:string}
 */
function pg_import_comment_place($item, $import)
{
    $data = (array) ($item['data'] ?? array());
    $post_kind = (string) ($data['post_kind'] ?? '');
    $post_key = (string) ($data['post'] ?? '');
    $place = array('reason' => '', 'page_id' => 0, 'item_type' => '', 'item_id' => 0, 'message' => '');
    $in_file = isset($import['check']['posts'][pg_import_check_post($post_kind, $post_key)]);
    $target_id = (!$in_file && in_array($post_kind, array('record', 'page'), true)) ? pg_import_item_id(pg_import_related_ids($import), $post_kind, $post_key) : 0;
    $problem = pg_import_comment_target_problem($data, $in_file ? 1 : $target_id);

    if ($problem !== null) {
        return array('reason' => $problem['reason']) + $place;
    }

    // The import made it, and somebody deleted it since; one in the Recycle
    // Bin is still there.
    if (!$in_file && !pg_import_item_there($post_kind, $target_id)) {
        return array('reason' => lang('The post of this comment was deleted on this site since.')) + $place;
    }

    if ($post_kind === 'record') {
        $form_page_id = $in_file ? 0 : (int) db_value("SELECT page_id FROM forms WHERE id = '" . $target_id . "'");
        $place['page_id'] = ($form_page_id > 0) ? (int) db_value("SELECT page_id FROM form_item_view_pages
            WHERE custom_form_page_id = '" . $form_page_id . "' AND collection = 'a'
            ORDER BY page_id LIMIT 1") : 0;
        $place['item_type'] = 'submitted_form';
        $place['item_id'] = $target_id;

        if ($in_file ? empty($import['check']['item_page']) : ($place['page_id'] <= 0)) {
            return array('reason' => lang('The form has no page that shows its records, so its comments have nowhere to go.')) + $place;
        }
    } else {
        $place['page_id'] = $target_id;
    }

    $place['message'] = pg_import_comment_text((string) ($data['message'] ?? ''));

    if ($place['message'] === '') {
        $place['reason'] = lang('The comment is empty.');
    }

    return $place;
}

/**
 * The check's question for one comment (pg_import_refusal()).
 *
 * @param array $item
 * @param array $import pg_import_get()
 * @return string
 */
function pg_import_precheck_comment($item, $import = array())
{
    return pg_import_comment_place($item, $import)['reason'];
}

/**
 * @param array $item
 * @param array $import pg_import_get()
 * @return array{result:string,id:int,reason:string}
 */
function pg_import_write_comment($item, $import)
{
    $data = (array) ($item['data'] ?? array());
    $related = pg_import_related_ids($import);
    $place = pg_import_comment_place($item, $import);

    if ($place['reason'] !== '') {
        return array('result' => 'skipped', 'id' => 0, 'reason' => $place['reason']);
    }

    $page_id = $place['page_id'];
    $item_type = $place['item_type'];
    $item_id = $place['item_id'];
    $message = $place['message'];
    $published = !empty($data['published']) ? '1' : '0';
    $time = (int) ($data['time'] ?? 0);
    $time = ($time > 0) ? $time : time();
    $editor_id = (int) ($import['user_id'] ?? 0);
    $columns = 'page_id, item_id, item_type, name, message, published, created_user_id, created_timestamp, last_modified_user_id';
    $values = array((string) $page_id, (string) $item_id, $item_type, mb_substr(trim((string) ($data['name'] ?? '')), 0, 100), $message, $published, '0', (string) $time, (string) $editor_id);

    if (pg_comment_replies_ready()) {
        $parent_key = (string) ($data['parent'] ?? '');
        $columns .= ', parent_id';
        $values[] = (string) (($parent_key !== '') ? pg_import_item_id($related, 'comment', $parent_key) : 0);
    }

    // An imported comment was read where it came from: showing it again after
    // hiding it announces nothing.
    if (pg_comment_announce_ready()) {
        $columns .= ', announced_timestamp';
        $values[] = (string) pg_comment_announce_stamp($published, $time);
    }

    $placeholders = implode(', ', array_fill(0, count($values), '?'));
    $saved = db_q("INSERT INTO comments (" . $columns . ", last_modified_timestamp) VALUES (" . $placeholders . ", UNIX_TIMESTAMP())", $values);
    $comment_id = $saved ? (int) mysqli_insert_id(db::$con) : 0;

    if ($comment_id <= 0) {
        return array('result' => 'failed', 'id' => 0, 'reason' => lang('The comment could not be saved.'));
    }

    if ($published === '1') {
        pg_comment_refresh_record_info($page_id, $item_type, $item_id);
    }

    if (function_exists('pg_page_cache_mark_dirty')) {
        pg_page_cache_mark_dirty();
    }

    return array('result' => 'made', 'id' => $comment_id, 'reason' => '');
}

/**
 * Removes an imported comment as the comment screen's delete does: the row,
 * its notifications and the record's comment counters. Replies are removed
 * before it (undo runs newest first); one written since by a visitor reads
 * as top-level, as after any delete.
 *
 * @param int $comment_id
 * @return true
 */
function pg_import_unwrite_comment($comment_id)
{
    $comment_id = (int) $comment_id;
    $row = db_item("SELECT page_id, item_type, item_id FROM comments WHERE id = '" . $comment_id . "'");

    if (!is_array($row)) {
        return true;
    }

    db_q("DELETE FROM comments WHERE id = ?", array((string) $comment_id));
    pg_comment_likes_forget_ids(array($comment_id));
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
    pg_notification_delete_for_record('comment_id', $comment_id);
    pg_comment_refresh_record_info($row['page_id'], $row['item_type'], $row['item_id']);

    if (function_exists('pg_page_cache_mark_dirty')) {
        pg_page_cache_mark_dirty();
    }

    return true;
}
