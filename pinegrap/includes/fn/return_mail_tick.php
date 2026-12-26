<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The tick "Tell the customer by e-mail" on one return (view_return.php),
 * beside the buttons whose press writes to the buyer: what a press asked for,
 * the tick itself, and the line that says so when the goods had gone to
 * somebody else. Beside it on a refund by hand, "The money did not go to the
 * buyer": whether the e-mail names the amount. Loaded by its callers.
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
 * Whether a press asked for the e-mail. A form drawn without the tick (the
 * order has no address, or the page was opened before the tick existed) posts
 * no notify_asked and is answered as if it were on. Pure.
 *
 * @param array $post
 * @return bool
 */
function pg_return_mail_asked(array $post)
{
    return empty($post['notify_asked']) || !empty($post['notify']);
}

/**
 * Whom the goods of a return went to, when that is not the buyer. The delivery's own name comes first; without
 * one the name given in the cart stands for it, but for the shopper's own word
 * ("myself").
 *
 * @param array|null $state pg_return_delivery_state()
 * @param string     $buyer pg_return_customer_name(): the billing name, the
 *                          company after it
 * @return string the name, '' for the buyer's own order
 */
function pg_return_present_for($state, $buyer)
{
    $sent_to = trim((string) ($state['ship_to']['name'] ?? ''));

    if ($sent_to === '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_own_recipient.php');
        $sent_to = trim((string) ($state['ship_to']['ship_to_name'] ?? ''));

        if (($sent_to === '') || pg_own_recipient_is($sent_to)) {
            return '';
        }
    }

    // Nobody to compare with: a name alone does not make somebody else.
    if (trim((string) $buyer) === '') {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');

    foreach (explode(' · ', (string) $buyer) as $name) {
        if (pg_person_name_same($sent_to, $name)) {
            return '';
        }
    }

    return $sent_to;
}

/**
 * Whether the money of a refund went to the buyer, so that the e-mail names
 * the amount. Through the payment service and as store credit it always did.
 * Of one recorded by hand the caller says; left unsaid, it did unless the
 * goods had gone to somebody else.
 *
 * @param string    $method driver, manual or credit
 * @param bool|null $said   what the caller said, null when nothing
 * @param array     $return pg_return_load()
 * @return bool
 */
function pg_return_refund_to_buyer($method, $said, array $return)
{
    if ($method !== 'manual') {
        return true;
    }

    if ($said !== null) {
        return (bool) $said;
    }

    $order = db_item("SELECT billing_first_name, billing_last_name, billing_company, billing_country FROM orders WHERE id = '" . (int) $return['order_id'] . "'");

    return pg_return_present_for(pg_return_delivery_state($return['order_id'], $return['ship_to_id']), pg_return_customer_name($order)) === '';
}

/**
 * What the refund form said of whom the money went to. A form drawn without
 * the tick says nothing. Pure.
 *
 * @param array $post
 * @return bool|null for pg_return_refund_to_buyer()
 */
function pg_return_money_to_buyer_posted(array $post)
{
    return empty($post['not_to_buyer_asked']) ? null : empty($post['not_to_buyer']);
}

/**
 * The tick "The money did not go to the buyer" of the refund form, shown for
 * a refund recorded by hand whose e-mail is on.
 *
 * @param bool $can_mail pg_return_mail_context() found an address
 * @param bool $on       whether it stands ticked
 * @return string HTML
 */
function pg_return_not_to_buyer_html($can_mail, $on)
{
    if (!$can_mail) {
        return '';
    }

    return '
                        <div id="not_to_buyer_field" class="mt-5">
                            <input type="hidden" name="not_to_buyer_asked" value="1">
                            <div class="form-field">
                                <input class="check" type="checkbox" name="not_to_buyer" id="not_to_buyer" value="1"' . ($on ? ' checked' : '') . ' aria-describedby="not_to_buyer_help" autocomplete="off">
                                <label class="" for="not_to_buyer">' . h(lang('The money did not go to the buyer')) . '</label>
                            </div>
                            <div id="not_to_buyer_help" class="form-text">' . h(lang('When ticked, the e-mail only says that the return is settled. Otherwise it names the amount and the refund reference.')) . '</div>
                        </div>
                        <script>
                            (function () {
                                var field = document.getElementById("not_to_buyer_field");
                                var form = field.closest("form");
                                var tell = document.getElementById("notify");

                                // Only the e-mail of a refund by hand asks it.
                                var show = function () {
                                    var way = form.querySelector("[name=refund_method]:checked, [name=refund_method][type=hidden]");
                                    field.hidden = !tell.checked || !way || (way.value !== "manual");
                                };

                                form.addEventListener("change", show);
                                show();
                            })();
                        </script>';
}

/**
 * The tick, on unless a refused post had it off, and under it the line for
 * goods that went to somebody else; without anybody to write to, the sentence
 * that says so.
 *
 * @param bool   $can_mail    pg_return_mail_context() found an address
 * @param bool   $on          whether it stands ticked
 * @param string $present_for pg_return_present_for()
 * @return string HTML
 */
function pg_return_mail_tick_html($can_mail, $on, $present_for)
{
    if (!$can_mail) {
        return '
                        <p class="small fg-secondary mt-5 mb-0">' . h(lang('The customer cannot be told by e-mail: the order has no e-mail address, or the site has no sender address.')) . '</p>';
    }

    $present = ((string) $present_for !== '')
        ? '
                        <div id="notify_help" class="form-text text-break">' . h(lang(array('string' => 'The goods went to {var:1}; the e-mail goes to the buyer, who paid.', 'vars' => array((string) $present_for)))) . '</div>'
        : '';

    return '
                        <input type="hidden" name="notify_asked" value="1">
                        <div class="form-field mt-5">
                            <input class="check" type="checkbox" name="notify" id="notify" value="1"' . ($on ? ' checked' : '') . (($present !== '') ? ' aria-describedby="notify_help"' : '') . ' autocomplete="off">
                            <label class="" for="notify">' . h(lang('Tell the customer by e-mail')) . '</label>
                        </div>' . $present;
}

/**
 * The notice after a press: what was done and what became of the e-mail.
 *
 * @param array  $done   mailed (null when it was not asked for), mail_error
 * @param string $plain  the sentence without a word on the e-mail
 * @param string $sent   the one that says it was sent
 * @param string $failed the one that says it could not be
 * @return string plain text
 */
function pg_return_mail_notice(array $done, $plain, $sent, $failed)
{
    if ($done['mailed'] === null) {
        return $plain . ' ' . lang('No e-mail was sent to the customer.');
    }

    return $done['mailed'] ? $sent : pg_return_mail_failure_text($failed, (string) ($done['mail_error'] ?? ''));
}
