<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the message pinned to the top of a channel. A channel has one
 * at most, shown under the channel's greeting until the reader closes it;
 * closed, it stays closed for that reader until a message is pinned again.
 * Whoever may write in the channel may pin, or take the pin off, and the
 * channel says who did.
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
 * Has the database the pinned messages (2026.4.5, 5.86)?
 *
 * @return bool
 */
function ws_pins_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column')
            && waf_table_has_column('ws_channels', 'pinned_message_id')
            && waf_table_has_column('ws_channel_members', 'pin_hidden');
    }

    return $ready;
}

/**
 * May this person pin a message in the channel, or take the pin off?
 *
 * @param array $viewer
 * @param array $channel
 * @return bool
 */
function ws_can_pin($viewer, $channel)
{
    return ws_pins_ready() && is_array($channel) && ((int) $channel['archived_at'] === 0) && ((string) $channel['kind'] !== 'thread') && ws_can_post_channel($viewer, $channel);
}

/**
 * Does a pin or a take-off change what is pinned: pinning the message pinned
 * already does not, nor taking off a pin other than the one the person saw
 * (a newer pin their screen had not drawn yet). Pure.
 *
 * @param int $pinned_id  the message pinned now (ws_channel_pinned_message()), 0 for none
 * @param int $message_id the message to pin, 0 to take the pin off
 * @param int $shown_id   with a take-off, the pin the person saw; 0 takes off any
 * @return bool
 */
function ws_pin_change_due($pinned_id, $message_id, $shown_id)
{
    $pinned_id = (int) $pinned_id;

    if ((int) $message_id > 0) {
        return $pinned_id !== (int) $message_id;
    }

    return ($pinned_id > 0) && (((int) $shown_id <= 0) || ((int) $shown_id === $pinned_id));
}

/**
 * Does closing the pin the person saw close the one pinned now: a newer pin
 * is not closed unseen. Pure.
 *
 * @param int $pinned_id the message pinned now, 0 for none
 * @param int $shown_id  the pin the person closed; 0 closes the one there
 * @return bool
 */
function ws_pin_close_due($pinned_id, $shown_id)
{
    return ((int) $shown_id <= 0) || ((int) $shown_id === (int) $pinned_id);
}

/**
 * Pins a message to the top of its channel, in place of the one before; 0
 * takes the pin off. Asking for what already is changes nothing and writes
 * no line (ws_pin_change_due()).
 *
 * @param array  $viewer
 * @param array  $channel
 * @param int    $message_id
 * @param int    $shown_id with a take-off, the pin the person saw; 0 for any
 * @param string $by       an assistant or an application doing it (its name), '' for the person
 * @param bool   $asked    whether $by does it because $viewer asked
 * @return array ok, error
 */
function ws_channel_pin_message($viewer, $channel, $message_id, $shown_id = 0, $by = '', $asked = true)
{
    if (!ws_can_pin($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('You cannot post in that channel.'));
    }

    $message_id = (int) $message_id;
    $actor = '<@user:' . (int) $viewer['id'] . '>';
    $by = (string) $by;

    // An application that acts by itself is named alone.
    if (($by !== '') && !$asked) {
        $actor = $by;
        $by = '';
    }

    $current = ws_channel_pinned_message($channel);
    $pinned_id = $current ? (int) $current['id'] : 0;

    if ($message_id <= 0) {
        if (!ws_pin_change_due($pinned_id, 0, $shown_id)) {
            return array('ok' => true, 'error' => '');
        }

        db("UPDATE ws_channels SET pinned_message_id = 0, pinned_by = '" . (int) $viewer['id'] . "', pinned_at = '" . time() . "' WHERE id = '" . (int) $channel['id'] . "'");
        ws_message_system($channel['id'], ($by !== '')
            ? lang(array('string' => '{var:1} took the pinned message off the top of the channel, asked by {var:2}.', 'vars' => array($by, $actor)))
            : lang(array('string' => '{var:1} took the pinned message off the top of the channel.', 'vars' => $actor)));

        return array('ok' => true, 'error' => '');
    }

    $message = ws_message($message_id);

    // A file of a group pins its group, which its head carries.
    if ($message && ws_file_group_is_member($message)) {
        $message_id = ws_file_group_target_id($message);
        $message = ws_message($message_id);
    }

    if (!$message || ((int) $message['channel_id'] !== (int) $channel['id']) || ((int) $message['deleted_at'] > 0)
        || !in_array($message['kind'], array('message', 'note', 'decision', 'task'), true)
        || (function_exists('ws_message_in_past') && ws_message_in_past($message))) {
        return array('ok' => false, 'error' => lang('That message could not be found.'));
    }

    if (!ws_pin_change_due($pinned_id, $message_id, 0)) {
        return array('ok' => true, 'error' => '');
    }

    db("UPDATE ws_channels SET pinned_message_id = '" . $message_id . "', pinned_by = '" . (int) $viewer['id'] . "', pinned_at = '" . time() . "' WHERE id = '" . (int) $channel['id'] . "'");

    // A reader's closed pin is kept as its message id: the same message
    // pinned anew (after another one, or after the pin was taken off) is a
    // new pin, shown again to whoever closed it before.
    db("UPDATE ws_channel_members SET pin_hidden = 0 WHERE channel_id = '" . (int) $channel['id'] . "' AND pin_hidden = '" . $message_id . "'");
    ws_channel_membership_forget();
    ws_message_system($channel['id'], ($by !== '')
        ? lang(array('string' => '{var:1} pinned a message to the top of the channel, asked by {var:2}.', 'vars' => array($by, $actor)))
        : lang(array('string' => '{var:1} pinned a message to the top of the channel.', 'vars' => $actor)));

    return array('ok' => true, 'error' => '');
}

/**
 * Closes the pinned message for this reader: it stays closed until another
 * one is pinned. Kept in the reader's membership; somebody reading a public
 * channel they are not in closes it on their browser only.
 *
 * @param array $viewer
 * @param array $channel
 * @param int   $shown_id the pin the reader closed: a newer one stays open; 0 closes the one there
 * @return array ok, error
 */
function ws_channel_pin_hide($viewer, $channel, $shown_id = 0)
{
    if (!ws_pins_ready()) {
        return array('ok' => false, 'error' => lang('The workspace is not installed yet: the database has to be updated first.'));
    }

    if (!ws_pin_close_due((int) ($channel['pinned_message_id'] ?? 0), $shown_id)) {
        return array('ok' => true, 'error' => '');
    }

    db("UPDATE ws_channel_members SET pin_hidden = '" . (int) ($channel['pinned_message_id'] ?? 0) . "'
        WHERE channel_id = '" . (int) $channel['id'] . "' AND user_id = '" . (int) $viewer['id'] . "'");
    ws_channel_membership_forget();

    return array('ok' => true, 'error' => '');
}

/**
 * The message pinned to the top of a channel, or null: none pinned, or the
 * one pinned was deleted since. The panel's screen (ws_channel_pin_present())
 * and an app's sync (ws_api_sync_channel_state()) both read it here.
 *
 * @param array $channel
 * @return array|null ws_messages row
 */
function ws_channel_pinned_message($channel)
{
    if (!ws_pins_ready() || ((int) ($channel['pinned_message_id'] ?? 0) <= 0)) {
        return null;
    }

    $message = ws_message((int) $channel['pinned_message_id']);

    if (!$message || ((int) $message['deleted_at'] > 0) || ((int) $message['channel_id'] !== (int) $channel['id'])) {
        return null;
    }

    return $message;
}

/**
 * Has this reader closed the pinned message (ws_channel_pin_hide())?
 *
 * @param array|null $membership
 * @param array      $message the pinned message
 * @return bool
 */
function ws_channel_pin_hidden($membership, $message)
{
    return is_array($membership) && ((int) ($membership['pin_hidden'] ?? 0) === (int) $message['id']);
}

/**
 * The pinned message of a channel as its screen shows it, or null.
 *
 * @param array      $viewer
 * @param array      $channel
 * @param array|null $membership
 * @return array|null id, sender, text, thumb (a group's first picture), time, pinned_by, hidden, ack, ack_can_request
 */
function ws_channel_pin_present($viewer, $channel, $membership)
{
    $message = ws_channel_pinned_message($channel);

    if (!$message) {
        return null;
    }

    list($people, $mail) = ws_message_rows_senders(array($message));
    $sender = ws_message_row_sender($message, $people, $mail);

    $text = ws_plain_excerpt($viewer, (string) ws_rows_as_read($viewer, array($message))[0]['body'], 280);
    $words = $text;

    if (($text === '') && ((string) $message['file_name'] !== '')) {
        $text = (string) $message['file_name'];
    }

    // Files sent together: the words, else their count; the first
    // picture's thumb on the line (ws_file_groups.php).
    $thumb = '';

    if (((int) ($message['file_group'] ?? 0) === (int) $message['id']) && ws_file_group_ready()) {
        $face = ws_file_group_face((array) db_items("SELECT file_id, file_name FROM ws_messages
            WHERE file_group = '" . (int) $message['id'] . "' AND deleted_at = 0
            ORDER BY id ASC"), function ($name) {
                return ws_file_kind($name) === 'image';
            });

        if (($face['files'] > 1) && (trim($words) === '')) {
            $text = lang(array('string' => '{var:1} files', 'vars' => $face['files']));
        } elseif ($text === '') {
            // The head gave up its file: the one left names the line.
            $text = (string) $face['name'];
        }

        $stored = ($face['picture'] > 0) ? (string) db_value("SELECT name FROM files WHERE id = '" . (int) $face['picture'] . "'") : '';
        $thumb = ($stored !== '') ? ws_file_thumb_url(pg_file_page_address($stored)) : '';
    }

    return array(
        'id'        => (int) $message['id'],
        'sender'    => $sender,
        'text'      => $text,
        'thumb'     => $thumb,
        'time'      => ws_time_label($message['created_at']),
        'pinned_by' => ws_person_name($channel['pinned_by'] ?? 0),
        'hidden'    => ws_channel_pin_hidden($membership, $message),
        // Its read receipt, and whether the reader may ask for one (acks.php).
        'ack'       => function_exists('ws_acks_map') ? (ws_acks_map(array($message), $viewer)[(int) $message['id']] ?? null) : null,
        'ack_can_request' => function_exists('ws_ack_can_request') && ws_ack_can_request($viewer, $message),
    );
}

/**
 * The words the screen needs for pinned messages and the channel bar.
 *
 * @return array
 */
function ws_pins_js_strings()
{
    return array(
        'pin_message'   => lang('Pin to the top'),
        'unpin_message' => lang('Take the pin off'),
        'pin_replace'   => lang('Pin this message to the top of the channel? It takes the place of the one pinned now.'),
        'pin_title'     => lang('Pinned to the top'),
        'pin_card'      => lang('Pinned message'),
        'pin_go'        => lang('Go to the message'),
        'pin_hide'      => lang('Hide for me'),
        'pin_by'        => ws_js_template('pinned by {var:1}', 1),
        // The channel bar the pin stands in: its chips and their panel
        // (barChips(), drawBar() in workspace.js).
        'bar_shared'    => lang('Shared outside'),
        'bar_new'       => lang('new'),
        'bar_wait_one'  => lang('waits for you'),
        'bar_wait'      => lang('wait for you'),
        'bar_open_one'  => lang('an open item'),
        'bar_open'      => ws_js_template('{var:1} open items', 1),
        'bar_mine_one'  => lang('one waits for you'),
        'bar_mine'      => ws_js_template('{var:1} wait for you', 1),
        'bar_done'      => lang('Done'),
        // The news pill over the conversation (drawNews()): in full, and the
        // short words of a narrow one.
        'news_count_one' => lang('1 new message'),
        'news_count'     => ws_js_template('{var:1} new message{suffix:1}', 1),
        'news_new'       => ws_js_template('{var:1} new', 1),
        'news_by'        => ws_js_template('{var:1} mentioned you', 1),
        'news_you'       => lang('you were mentioned'),
        'news_recap'     => lang('Summarize'),
    );
}
