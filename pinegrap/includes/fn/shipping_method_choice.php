<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which shipping method a checkout page ticks for a recipient, and what the
 * page says when the method the buyer chose is not offered any more for the
 * arrival date or the address. Loaded by its callers.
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
 * The method a page ticks. A method the buyer chose is never replaced: when it
 * is not offered any more nothing is ticked and the page asks again, unless a
 * single method is left and it sends the goods. A pickup, which the buyer has
 * to go to, is never ticked by itself.
 *
 * @param array      $method_ids the offered methods' ids, the cheapest first
 * @param array      $pickup_ids those of them that are pickups
 * @param string|int $own        the method the buyer chose, '' or 0 for none
 * @return array chosen (string id, '' for none), default (string id: the one a
 *               page that starts with a choice made ticks while the buyer has
 *               none, '' for none) and state ('' | 'gone' | 'left')
 */
function pg_shipping_method_choice($method_ids, $pickup_ids, $own)
{
    $ids = array_map('strval', array_values((array) $method_ids));
    $sending = array_values(array_diff($ids, array_map('strval', (array) $pickup_ids)));
    $own = (is_scalar($own) && ((int) $own > 0)) ? (string) (int) $own : '';
    $single = ((count($ids) === 1) && $sending) ? $sending[0] : '';

    if ($own === '') {
        return array('chosen' => $single, 'default' => $sending ? $sending[0] : '', 'state' => '');
    }

    if (in_array($own, $ids, true)) {
        return array('chosen' => $own, 'default' => '', 'state' => '');
    }

    return array('chosen' => $single, 'default' => '', 'state' => ($single !== '') ? 'left' : 'gone');
}

/**
 * What the buyer is told about a chosen method that is not offered any more.
 *
 * @param string $code 'arrival_date', 'address' or '' when neither is known to be the reason
 * @param bool   $left whether the single method left was selected instead
 * @param bool   $none whether no method is left to choose: the page says so where the methods stand
 * @return string plain text
 */
function pg_shipping_method_gone_text($code, $left = false, $none = false)
{
    if ($code === 'arrival_date') {
        $text = lang('The shipping method you chose is not offered for this arrival date.');
    } elseif ($code === 'address') {
        $text = lang('The shipping method you chose is not offered for this address.');
    } else {
        $text = lang('The shipping method you chose is not offered any more.');
    }

    if ($none) {
        return $text;
    }

    return $text . ' ' . ($left ? lang('The only one left has been selected.') : lang('Please choose another one.'));
}

/**
 * pg_shipping_method_choice() for a recipient, with the sentence the page shows.
 *
 * @param array      $method_ids the offered methods' ids, the cheapest first
 * @param string|int $own        the method the buyer chose, '' or 0 for none
 * @param array      $recipient  ship_to_id, address_1, state, zip_code, country and arrival_date
 *                               as check_shipping_method() takes them
 * @return array pg_shipping_method_choice() and notice (plain text, '' for none)
 */
function pg_shipping_method_choice_for($method_ids, $own, $recipient)
{
    $choice = pg_shipping_method_choice($method_ids, array_keys(pg_stock_pickup_method_locations((array) $method_ids)), $own);
    $choice['notice'] = '';

    if ($choice['state'] !== '') {
        // The submit's own check names the reason: its sentence is the page's.
        $check = check_shipping_method(array('shipping_method_id' => (int) $own) + $recipient);
        $code = (string) ($check['code'] ?? '');
        $choice['notice'] = (($choice['state'] === 'gone') && ($code === '') && ($check['status'] !== 'success'))
            ? (string) $check['message']
            : pg_shipping_method_gone_text($code, $choice['state'] === 'left');
    }

    return $choice;
}

/**
 * What the error of a refused order says about the method it was sent with. The
 * page drawn after it lists the methods again and ticks the only one left, so
 * the error says what that list says.
 *
 * @param array $check the refusal of check_shipping_method()
 * @param array $offer the answer of get_shipping_methods() for the same recipient, the
 *                     refused method sent as chosen_method_id
 * @return string plain text
 */
function pg_shipping_method_refused_text($check, $offer)
{
    if ((($offer['status'] ?? '') !== 'success') || empty($offer['shipping_methods'])) {
        return pg_shipping_method_gone_text((string) ($check['code'] ?? ''), false, true);
    }

    $notice = (string) ($offer['choice']['notice'] ?? '');

    return ($notice !== '') ? $notice : (string) ($check['message'] ?? '');
}

/**
 * Sets the method field of the Shipping Method step: the one posted before a
 * refused post, else the one stored on the recipient, by the rule above. The
 * sentence is put on the form, for the page to show.
 *
 * @param liveform $form
 * @param array    $method_ids the offered methods' ids, the cheapest first
 * @param string   $stored     ship_tos.shipping_method_id
 * @param array    $recipient  see pg_shipping_method_choice_for()
 * @return string the ticked method's id, '' for none
 */
function pg_shipping_method_step_choice($form, $method_ids, $stored, $recipient)
{
    $own = $form->field_in_session('shipping_method') ? (string) $form->get_field_value('shipping_method') : '';
    $choice = pg_shipping_method_choice_for($method_ids, ((int) $own > 0) ? $own : $stored, $recipient);

    if ($choice['state'] === 'gone') {
        $form->mark_error('shipping_method', h($choice['notice']));
    } elseif ($choice['state'] === 'left') {
        // The refused post asked for another choice; the page made it.
        $form->unmark_errors();
        $form->add_notice(h($choice['notice']));
    }

    $form->assign_field_value('shipping_method', $choice['chosen']);

    return $choice['chosen'];
}
