<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the ready setups of Flows quick setup listed under the area
 * "Cart and quotes" (ws_flow_quick_areas()). How one is written: flow_recipes.php.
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
 * @param WsFlowRecipeParts $make
 * @return array[] WsFlowRecipeParts::recipe()
 */
function ws_flow_recipes_carts($make)
{
    // What the customer wrote with their answer goes into the task. The shop
    // tells the staff of an answer given on the quote's page by itself
    // (includes/erp/quote_answers.php), so these only open the task.
    $answered = function ($title, $due_in, $priority = 'normal') use ($make) {
        $task = $make->task($title, $due_in, $priority);
        $task['config']['description'] = '{{trigger.note}}' . "\n" . $task['config']['description'];

        return $task;
    };

    // The link opens the customer's own cart by its code, which the e-mail box
    // reads as the mail goes (flow_mail_fields_cart.php).
    $back = lang('Visit us again to complete your order.');

    if ($make->cart_page !== '') {
        $back = '[[' . lang(array('string' => 'This link opens your cart again: {var:1}', 'vars' => array($make->cart_page . '?r=^^order_reference_code^^'))) . '||' . $back . ']]';
    }

    return array(
        $make->recipe('cart_left', lang('Remind the customer of a cart left behind'), 'bi-cart-x', array('event:order.abandoned'), array(
            $make->wait(1),
            $make->mail(lang('You left something in your cart'), array($make->greeting(),
                lang('The products you chose are still in your cart.'), $back), 'marketing'),
        ), lang('Goes out a day after a cart is found left, unless it was ordered meanwhile. Only a customer who agreed to marketing e-mail is written to.')),
        $make->recipe('quote_accepted', lang('A quote is accepted: prepare the order'), 'bi-check2-circle', array('event:erp.quote.accepted'), array(
            $make->task(lang('Prepare the order of {{record_title}}'), 1),
        )),
        // To the address the quote's own e-mail goes to (ws_flow_quote_person()).
        // The record's title is in the staff's language, so the number is named.
        $make->recipe('quote_thanks', lang('A quote is accepted: mail of thanks'), 'bi-envelope-heart', array('event:erp.quote.accepted'), array(
            $make->mail(lang('Thank you for accepting our quote'), array(lang('Hello,'),
                lang('Thank you for accepting our quote {{trigger.number}}. We will write to you about the next step.'))),
        ), lang('Goes to the address the quote is e-mailed to.')),
        $make->recipe('quote_rejected', lang('A quote is rejected: call the customer'), 'bi-telephone', array('event:erp.quote.rejected'), array(
            $answered(lang('Call the customer about {{record_title}}'), 2),
        )),
        $make->recipe('quote_change', lang('A change of a quote is asked for: open a task'), 'bi-pencil-square', array('event:erp.quote.change_requested'), array(
            $answered(lang('Change {{record_title}} as the customer asks'), 1, 'high'),
        )),
        $make->recipe('cart_quote', lang('Follow up a cart quote'), 'bi-cart-check', array('event:cart_quote.created'), array(
            $make->tell(lang('A cart quote was made: {{record}}')),
            $make->task(lang('Ask the customer about {{record_title}}'), 1),
        )),
    );
}
