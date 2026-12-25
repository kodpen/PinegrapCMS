<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The other ways in an account keeps when the Workspace gives it another
 * e-mail address: the line on the change's card, before Apply and after it,
 * and the sentence of its answer, of a decision and of a scheduled run. It
 * removes nothing and asks nothing. The sentence is user_ways_in.php's.
 *
 * Only an administrator may change an account, while every member of a
 * channel reads its decisions: the ways in of an account are said to whoever
 * may change it, and in a decision only in the person's own talk.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_ways_in.php');

/**
 * Whether a change gives an account an e-mail address. Pure.
 *
 * @param string $type
 * @param string $action
 * @param array  $values field => the value it writes
 * @return bool
 */
function ws_ways_in_changes($type, $action, $values)
{
    return ((string) $type === 'user') && ((string) $action === 'update') && is_array($values) && array_key_exists('email', $values);
}

/**
 * The sentence after such a change was written, '' when there is nothing to
 * say.
 *
 * @param array      $viewer the person the change was written as
 * @param string     $type
 * @param string     $action
 * @param array|null $record the account as it was before the write
 * @param array      $values
 * @return string plain text
 */
function ws_ways_in_after($viewer, $type, $action, $record, $values)
{
    if (!ws_ways_in_changes($type, $action, $values) || !is_array($record)) {
        return '';
    }

    return pg_user_ways_in_text((int) $record['id'], (int) $viewer['id'], (string) ($record['user_email'] ?? ''), (string) $values['email']);
}

/**
 * Whether the decision in this channel may say it: only where the person who
 * applied the change is the one reader. Pure.
 *
 * @param array      $viewer
 * @param array|null $channel
 * @return bool
 */
function ws_ways_in_decision($viewer, $channel)
{
    return ws_ai_pk_own_talk($channel, (int) $viewer['id']);
}

/**
 * The line of a change's card, for a reader who may change the account: what
 * it will keep while the change waits, and what it keeps once it is applied,
 * as long as the account has the address the change gave it. The link leads
 * to the account's screen, where the ways in are removed.
 *
 * @param array  $viewer the reader
 * @param array  $row    ws_ai_changes
 * @param string $action
 * @param array  $fields the change's fields: name, from, to
 * @return array|null pieces, as a product's line has (product_off_sale_line.php)
 */
function ws_ways_in_line_change($viewer, $row, $action, $fields)
{
    $type = (string) $row['record_type'];
    $status = (string) $row['status'];
    $user_id = (int) $row['record_id'];

    if (!in_array($status, array('pending', 'applied'), true) || !ws_ways_in_changes($type, $action, array_column((array) $fields, 'to', 'name')) || !ws_change_allowed($viewer, $type, $user_id)) {
        return null;
    }

    $pending = ($status === 'pending');
    $was = (string) (array_column((array) $fields, 'from', 'name')['email'] ?? '');
    $new = (string) array_column((array) $fields, 'to', 'name')['email'];

    if (!$pending && pg_email_given((string) db_value("SELECT user_email FROM user WHERE user_id = '" . $user_id . "'"), $new)) {
        return null;
    }

    $text = pg_user_ways_in_text($user_id, $pending ? (int) $viewer['id'] : (int) $row['decided_by'], $was, $new, $pending);

    return ($text === '') ? null : array('pieces' => array(
        array('text' => $text, 'url' => '', 'list' => false),
        array('text' => lang('Sign-in and Sessions'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_user.php?id=' . $user_id, 'list' => true),
    ));
}
