<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the ready setups of Flows quick setup listed under the area
 * "Subscriptions" (ws_flow_quick_areas()). How one is written: flow_recipes.php.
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
 * Neither holds a condition or a wait: only a flow that writes at every run
 * counts as telling the customer (pg_subscription_told_by_mail()).
 *
 * @param WsFlowRecipeParts $make
 * @return array[] WsFlowRecipeParts::recipe()
 */
function ws_flow_recipes_subscriptions($make)
{
    $reason = $make->when_filled('^^subscription_change_reason^^');

    return array(
        $make->recipe('subscription_price', lang('Tell about a new subscription price'), 'bi-tag', array('event:subscription.price_changed'), array(
            $make->mail(lang('The price of your subscription changes'), array($make->greeting(),
                lang(array('string' => 'Your subscription to {var:1} costs {var:2} from {var:3} on.', 'vars' => array('^^subscription_product^^', '^^subscription_new_amount^^', '^^subscription_new_date^^')))
                    . $make->when_filled(lang(array('string' => 'Until then you pay {var:1}.', 'vars' => array('^^subscription_amount^^'))), ' ') . $reason,
                lang('If you have a question, write to us.'))),
        ), lang('Goes out before the first charge of the new amount.')),
        $make->recipe('subscription_changed', lang('Tell about a changed subscription'), 'bi-arrow-repeat', array('event:subscription.updated'), array(
            $make->mail(lang('Your subscription has changed'), array($make->greeting(),
                lang(array('string' => 'Your subscription to {var:1} has changed. This is how it stands now:', 'vars' => array('^^subscription_product^^')))
                    . $make->when_filled(lang(array('string' => 'Quantity: {var:1}', 'vars' => array('^^subscription_quantity^^'))))
                    . $make->when_filled(lang(array('string' => 'Amount of each charge: {var:1}', 'vars' => array('^^subscription_amount^^'))), "\n")
                    . $make->when_filled(lang(array('string' => 'Next charge: {var:1}', 'vars' => array('^^subscription_next_date^^'))), "\n") . $reason,
                lang('If you have a question, write to us.'))),
        ), lang('Goes out as soon as the subscription\'s product, quantity, amount or next charge is changed.')),
    );
}
