<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the ready setups of Flows quick setup listed under the area
 * "Orders" (ws_flow_quick_areas()). How one is written: flow_recipes.php.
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
function ws_flow_recipes_orders($make)
{
    return array(
        $make->recipe('thank_order', lang('Thank for the order'), 'bi-envelope-heart', array('event:order.created'), array(
            $make->mail(lang('Thank you for your order'), array(lang('Hello {{customer}},'),
                lang('Thank you for your order {{trigger.order_number}}. We will let you know when it is on its way.'))),
        ), lang('Goes out as soon as the order is placed.')),
        // Asking for a review is commercial mail: it goes only to a customer
        // who agreed to it (ws_flow_mail_marketing_refusal()), and once an
        // order (ws_flow_mail_delivery_refusal()).
        $make->recipe('ask_review', lang('Ask for a review'), 'bi-star', array('event:order.delivered'), array(
            $make->wait(7),
            $make->mail(lang('How was your order?'), array(lang('Hello {{customer}},'),
                lang('We hope you are happy with your order {{trigger.order_number}}. We would be glad if you told others about it in a review.')), 'marketing'),
        ), lang('Waits until the order is marked as delivered, then seven days. An order nobody marks as delivered, such as a download or a ticket, is not asked about.')),
        // How big is big is asked first (only_when). The approval needs a
        // channel to be asked in and the change the order's new status; the
        // Summary marks both until the steps' own settings give them. The
        // change box changes the order that started the run.
        $make->recipe('approve_order', lang('Ask for approval on a big order'), 'bi-person-check', array('event:order.created'), array(
            array('kind' => 'approval', 'config' => array('channel_id' => 0, 'title' => lang('Go ahead with {{record_title}}?'), 'text' => '{{record}}',
                'approvers' => array($make->me), 'rule' => 'any', 'closes_in' => 48)),
            array('kind' => 'change', 'config' => array('record' => 'order', 'action' => 'update', 'id' => '{{trigger.record_id}}',
                'fields' => array('status' => ''))),
            $make->mail(lang('Your order is approved'), array(lang('Hello {{customer}},'),
                lang('We have checked your order {{trigger.order_number}} and are preparing it now.'))),
        ), lang('Only for an order whose total is at least the amount you give.'),
            array('only_when' => array(array('field' => 'record.total', 'op' => 'gte', 'value' => '')))),
        $make->recipe('win_back', lang('Ask the customer back'), 'bi-person-heart', array('no_order'), array(
            $make->mail(lang('We miss you'), array(lang('Hello {{trigger.name}},'),
                lang('It has been a while since your last order. Have a look at what is new with us.')), 'marketing'),
            $make->tell(lang('{{trigger.name}} was asked back after {{trigger.days_since}} days without an order.')),
        )),
    );
}
