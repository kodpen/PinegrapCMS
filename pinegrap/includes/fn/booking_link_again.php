<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Send the link again" on a booking's page: the confirmation e-mail once
 * more, with a manage link that opens. The link is stored under the site's
 * present key first, so it also mends a booking whose link was made with
 * another one. The mail goes to the booking's own address, in the guest's
 * language, and the trail gets a line; no event is announced and no text
 * message is sent.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_present_text.php');

/**
 * Whether a booking's link can be sent again (pure): it is confirmed, has not
 * begun and has an address. A request gets its link with the confirmation it
 * still waits for.
 *
 * @param array  $row a bookings row
 * @param string $key pg_booking_key()
 * @param int    $now
 * @return bool
 */
function pg_booking_link_again_open($row, $key, $now)
{
    return ((string) $key !== '')
        && ((string) ($row['status'] ?? '') === 'confirmed')
        && ((int) ($row['start_at'] ?? 0) > (int) $now)
        && (trim(pg_privacy_shown_address($row['email'] ?? '')) !== '');
}

/**
 * The language of a booking's guest among what the site knows: the one the
 * deposit was paid in, else that of the last mail about the booking.
 *
 * Pure but for the callables.
 *
 * @param int      $order_id    the deposit's order, 0 for none
 * @param callable $of_order    (order id) => code or ''
 * @param callable $of_last_mail () => code or ''
 * @return string '' for the site's source language
 */
function pg_booking_guest_language_of($order_id, callable $of_order, callable $of_last_mail)
{
    $code = ((int) $order_id > 0) ? (string) $of_order((int) $order_id) : '';

    return ($code !== '') ? $code : (string) $of_last_mail();
}

/**
 * pg_booking_guest_language_of() for a stored booking; a language the site no
 * longer serves counts as none.
 *
 * @param array $row a bookings row
 * @return string
 */
function pg_booking_guest_language($row)
{
    return pg_booking_guest_language_of((int) ($row['order_id'] ?? 0), 'pg_auto_campaign_order_language', function () use ($row) {
        $mail = db_item(
            "SELECT order_id, format, subject, body, action, action_item_id
            FROM email_campaigns
            WHERE action IN ('" . implode("', '", pg_booking_mail_actions()) . "') AND action_item_id = '" . (int) ($row['id'] ?? 0) . "'
            ORDER BY id DESC
            LIMIT 1");

        return is_array($mail) ? pg_campaign_present_language($mail) : '';
    });
}

/**
 * Sends a booking's confirmation e-mail again.
 *
 * @param int $id
 * @param int $now
 * @return string 'sent', 'closed' the booking has no link to send, 'no_mail'
 *                no e-mail profile made one, 'failed'
 */
function pg_booking_link_again_send($id, $now)
{
    $id = (int) $id;
    $row = pg_booking_message_row($id);
    $key = pg_booking_key();

    if (!$row || !pg_booking_link_again_open($row, $key, $now)) {
        return 'closed';
    }

    // The link the customer has goes on working; only a booking without one is
    // given one here (made while the site had no key).
    if (strlen((string) $row['manage_token']) !== 64) {
        if (pg_booking_manage_give($id) === '') {
            return 'failed';
        }

        $row = pg_booking_message_row($id);
    }

    $last = function () use ($id) {
        return (int) db_value("SELECT MAX(id) FROM email_campaigns WHERE action = 'booking_confirmed' AND action_item_id = '" . $id . "'");
    };
    $before = $last();
    $language = pg_booking_guest_language($row);

    // Everything the mail says, its dates and its link too, is worded inside.
    $build = function () use ($row) {
        $context = pg_booking_message_context($row);
        $values = pg_booking_message_values($row, $context);
        $values['service'] = pg_tr_data_text($values['service']);

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');

        create_auto_email_campaigns(array(
            'action'              => 'booking_confirmed',
            'campaign_item_id'    => (int) $row['id'],
            'contact_id'          => pg_contact_of_person($row['email'], $row['name'] ?? '', (int) ($row['user_id'] ?? 0)),
            'email_address'       => trim((string) $row['email']),
            'email_address_first' => true,
            'words'               => function ($profile) {
                return pg_booking_mail_words_read('booking_confirmed', $profile);
            },
            'body'                => function ($body) use ($context) {
                return pg_booking_mail_body($body, $context['closed'], $context['contact']);
            },
            'fields'              => pg_booking_mail_fields($values),
            'data'                => array('booking' => $row),
        ));
    };

    if ($language !== '') {
        pg_auto_campaign_renderer_language();
        pg_tr_hold_language($language, $build);
    } else {
        pg_site_lang($build);
    }

    if ($last() <= $before) {
        return 'no_mail';
    }

    // The address stays out of the trail, as in every line about a booking.
    pg_audit('booking_link', 'booking', $id, array(), array('language' => ($language !== '') ? $language : pg_tr_source_language()), '#' . $id);
    log_activity(pg_log_lang(array('string' => 'the link of booking #{var:1} was sent again', 'vars' => array($id))));

    return 'sent';
}

/**
 * What staff read after "Send the link again". Pure but for lang().
 *
 * @param string $answer pg_booking_link_again_send()
 * @param string $email  the booking's address
 * @return string
 */
function pg_booking_link_again_text($answer, $email = '')
{
    if ($answer === 'sent') {
        return lang(array('string' => 'The link was sent again to {var:1}.', 'vars' => array($email)));
    }

    if ($answer === 'closed') {
        return lang('This booking has no link to send: only a confirmed booking that has not begun and has an e-mail address does.');
    }

    if ($answer === 'no_mail') {
        return lang('No e-mail was sent: switch on an e-mail campaign profile for confirmed bookings first.');
    }

    return lang('The link could not be sent.');
}
