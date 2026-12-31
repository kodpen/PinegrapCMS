<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ^^fields^^ an e-mail box builds in a run bought access started that
 * ends soon (access.ending): the ones the "Access Ends Soon" profile fills
 * (pg_access_ending_content()), read from the access as it is when the mail
 * goes, a Wait box after the start included.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/access_ending_mails.php');

/**
 * Who a mail about ending access goes to: the account that holds it, at its
 * address as it is now, in the language of the order that gave the access.
 *
 * @param array  $payload    the event's data
 * @param string $email      the address on the order
 * @param int    $contact_id the contact on the order
 * @return array email, contact_id, language ('' for the site's own)
 */
function ws_flow_mail_access_person($payload, $email, $contact_id)
{
    $account = db_item("SELECT user_email, user_contact FROM user WHERE user_id = '" . (int) ($payload['user_id'] ?? 0) . "'");
    $address = is_array($account) ? (string) ($account['user_email'] ?? '') : '';

    return array(
        'email'      => ($address !== '') ? $address : (string) $email,
        'contact_id' => ($address !== '') ? (int) $account['user_contact'] : (int) $contact_id,
        'language'   => pg_auto_campaign_order_language((int) ($payload['order_id'] ?? 0)),
    );
}

/**
 * Why the customer needs no word about the end of an access any more, by the
 * checks the pass asks before it tells of one (pg_access_ending_told_sale()).
 * A day moved to an earlier one, or gone by meanwhile, stops nothing: the
 * mail says the day as it is.
 *
 * @param array      $payload  the event's data
 * @param string     $last_day the access's last day now, '' when it is gone
 * @param array|null $sale     pg_access_ending_sale()
 * @return string '' when the mail is still due
 */
function ws_flow_mail_access_over($payload, $last_day, $sale)
{
    if (($last_day === '') || (($last_day !== '0000-00-00') && ($sale === null))) {
        return lang('The access or the order that gave it is no longer there, so nothing was sent.');
    }

    if (pg_access_ending_moment($last_day, 0, 'days', '') === 0) {
        return lang('The access no longer has a last day, so nothing was sent.');
    }

    if ($last_day > (string) ($payload['last_day'] ?? '')) {
        return lang('The access was bought again and now ends later, so nothing was sent.');
    }

    if (pg_access_ending_held_longer((int) $payload['user_id'], (int) $payload['folder_id'], $last_day)) {
        return lang('The customer keeps the access by another right, so nothing was sent.');
    }

    return pg_access_ending_renewed_by_subscription((int) $payload['user_id'], (int) $payload['folder_id'])
        ? lang('A subscription goes on renewing the access, so nothing was sent.') : '';
}

/**
 * The fields of one mail, or why none is sent. Only the customer's own mail
 * stops: a notice to anybody else goes, its fields there and empty.
 *
 * @param string $event
 * @param array  $payload the event's data
 * @param array  $owner   the flow's owner, whose right to the order is asked
 *                        as it is now
 * @param array  $to      person, copied (ws_flow_mail_family())
 * @param int    $now
 * @return array ws_flow_mail_family()
 */
function ws_flow_mail_access_build($event, $payload, $owner, $to, $now)
{
    $user_id = (int) ($payload['user_id'] ?? 0);
    $folder_id = (int) ($payload['folder_id'] ?? 0);
    $over = '';
    $content = null;

    if (!ws_step_record_get_read($owner, 'order', (int) ($payload['order_id'] ?? 0))) {
        $over = lang('The flow\'s owner may not read the record the run is about, so no e-mail was sent.');
    } else {
        $last_day = pg_access_ending_last_day($user_id, $folder_id);
        $sale = ($last_day !== '') ? pg_access_ending_sale($user_id, $folder_id) : null;
        $over = ws_flow_mail_access_over($payload, $last_day, $sale);
        $content = ($over === '') ? pg_access_ending_content($user_id, $folder_id, $last_day, $sale) : null;

        if (($over === '') && ($content === null)) {
            $over = lang('The access or the order that gave it is no longer there, so nothing was sent.');
        }
    }

    if ($over !== '') {
        return !empty($to['person']) ? array('not_due' => $over) : array('fields' => ws_flow_mail_access_fields(pg_access_ending_fields(array()), $to));
    }

    return array('fields' => ws_flow_mail_access_fields($content['fields'], $to));
}

/**
 * The fields with the link marked, and empty unless the mail goes to the
 * customer alone: with the product off sale it opens the customer's own
 * order. Pure.
 *
 * @param array $fields pg_access_ending_fields()
 * @param array $to     person, copied
 * @return array
 */
function ws_flow_mail_access_fields($fields, $to)
{
    return array_map(function ($field) use ($to) {
        if ($field['name'] !== 'access_buy_url') {
            return $field;
        }

        return array('data' => (!empty($to['person']) && empty($to['copied'])) ? $field['data'] : '', 'link' => true) + $field;
    }, $fields);
}

/**
 * The fields "Add value" offers, with the profile form's words.
 *
 * @param string $event
 * @return array of array key, label, word
 */
function ws_flow_mail_access_words($event)
{
    $labels = array(
        'access_product'  => lang('Product'),
        'access_last_day' => lang('Last day'),
        'access_buy_url'  => lang('Link to buy again'),
        'access_name'     => lang('Customer name'),
    );
    $words = array();

    foreach (pg_access_ending_field_meanings() as $key => $meaning) {
        $words[] = array('key' => $key, 'label' => $labels[$key], 'word' => $meaning);
    }

    return $words;
}
