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
    // (includes/erp/quote_answers.php), so these only open the task; the customer of a
    // sales quote is its current account, which an e-mail box does not reach.
    $answered = function ($title, $due_in, $priority = 'normal') use ($make) {
        $task = $make->task($title, $due_in, $priority);
        $task['config']['description'] = '{{trigger.note}}' . "\n" . $task['config']['description'];

        return $task;
    };

    return array(
        $make->recipe('quote_accepted', lang('A quote is accepted: prepare the order'), 'bi-check2-circle', array('event:erp.quote.accepted'), array(
            $make->task(lang('Prepare the order of {{record_title}}'), 1),
        )),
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
