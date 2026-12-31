<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a flow's e-mail box fills in a run store credit started
 * (credit.issued, credit.expiring, credit.expired): the fields a store credit
 * profile fills, from the card as it stands when the mail goes
 * (pg_credit_mail_content()), and why a notice that credit ends is no longer
 * due.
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
 * Who a mail about store credit goes to: the address of the account the card
 * is bound to, else the record's.
 *
 * @param array  $payload the event's data (id is the card)
 * @param string $email   the address on the record the run is about
 * @return array email, language ('' for the site's own)
 */
function ws_flow_mail_credit_person($payload, $email)
{
    $account = pg_credit_ready() ? (string) db_value("SELECT user.user_email
        FROM gift_cards
        INNER JOIN user ON user.user_id = gift_cards.user_id
        WHERE gift_cards.id = '" . (int) ($payload['id'] ?? 0) . "' AND gift_cards.user_id > 0") : '';

    return array('email' => ($account !== '') ? $account : (string) $email, 'language' => '');
}

/**
 * The fields of one mail, or why none is sent. The card of an account with
 * no contact is read with the right to orders alone, as its event is.
 *
 * @param string $event
 * @param array  $payload the event's data
 * @param array  $owner   the flow's owner, whose right to the customer is
 *                        asked as it is now
 * @param array  $to      person, copied (ws_flow_mail_family())
 * @param int    $now
 * @return array ws_flow_mail_family()
 */
function ws_flow_mail_credit_build($event, $payload, $owner, $to, $now)
{
    $content = pg_credit_ready() ? pg_credit_mail_content((int) ($payload['id'] ?? 0)) : null;
    $contact_id = (int) ($content['card']['user_contact'] ?? 0);
    $readable = $content && (($contact_id > 0) ? ws_step_record_get_read($owner, 'contact', $contact_id) : !empty($owner['ecommerce']));

    $why = ($event === 'credit.expiring') ? ws_flow_mail_credit_not_due($content, $now) : '';
    $why = (($why === '') && $content && !$readable) ? lang('The flow\'s owner may not read the record the run is about, so no e-mail was sent.') : $why;

    // Only the customer's own mail stops: a notice to anybody else goes
    // whatever became of the card, its fields empty.
    if (($why !== '') && !empty($to['person'])) {
        return array('not_due' => $why);
    }

    return array('fields' => ws_flow_mail_credit_fields((($why === '') && $readable) ? $content['fields'] : pg_credit_mail_fields(array()), $to));
}

/**
 * Why nobody is told any more that a card ends: it is spent, taken back or
 * over, or its customer cannot sign in to spend it.
 *
 * @param array|null $content pg_credit_mail_content()
 * @param int        $now
 * @return string '' while the notice is due
 */
function ws_flow_mail_credit_not_due($content, $now)
{
    if (!$content || !pg_credit_card_open($content['card'], $now)) {
        return lang('The store credit was spent or has ended, so nothing was sent.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_send.php');

    return pg_email_campaign_account_disabled('credit_expiring', (string) $content['card']['user_email'])
        ? lang('The customer\'s account is disabled, so nothing was sent.') : '';
}

/**
 * The fields, every one always there, the link to the customer's account in
 * a mail to the customer alone. Pure.
 *
 * @param array $fields pg_credit_mail_fields()
 * @param array $to     person, copied
 * @return array replace_variables() fields, `link` on the account's address
 */
function ws_flow_mail_credit_fields($fields, $to)
{
    $alone = !empty($to['person']) && empty($to['copied']);

    return array_map(function ($field) use ($alone) {
        if ($field['name'] !== 'credit_account_url') {
            return $field;
        }

        return array('data' => $alone ? $field['data'] : '', 'link' => true) + $field;
    }, $fields);
}

/**
 * The fields "Add value" offers, with the profile form's words for what each
 * holds.
 *
 * @param string $event
 * @return array of array key, label, word
 */
function ws_flow_mail_credit_words($event)
{
    $labels = array(
        'credit_amount'      => lang('Amount'),
        'credit_left'        => lang('Left on the card'),
        'credit_balance'     => lang('Whole balance'),
        'credit_source'      => lang('Source'),
        'credit_reason'      => lang('Reason'),
        'credit_last_day'    => lang('Last day'),
        'credit_name'        => lang('Customer name'),
        'credit_account_url' => lang('Account page link'),
    );
    $words = array();

    foreach (pg_credit_mail_field_meanings() as $key => $meaning) {
        $words[] = array('key' => $key, 'label' => $labels[$key], 'word' => $meaning);
    }

    return $words;
}
