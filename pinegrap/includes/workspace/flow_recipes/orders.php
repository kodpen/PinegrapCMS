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
        // A shipment without a tracking number starts it too, and a part of
        // the order that is still to come is said.
        $make->recipe('order_shipped_mail', lang('Tell the customer the order is shipped'), 'bi-truck', array('event:order.shipped'), array(
            $make->mail(lang(array('string' => 'Your order {var:1} has been shipped', 'vars' => array('^^order_number^^'))), array($make->greeting(),
                lang(array('string' => 'Your order {var:1} has been shipped.', 'vars' => array('^^order_number^^')))
                    . $make->when_filled(lang(array('string' => 'For: {var:1}', 'vars' => array('^^recipient_names^^'))), "\n")
                    . $make->when_filled(lang(array('string' => 'Tracking number: {var:1}', 'vars' => array('^^tracking_numbers^^'))))
                    . $make->when_filled(lang(array('string' => 'Track your parcel: {var:1}', 'vars' => array('^^tracking_url^^'))), "\n")
                    . $make->when_filled(lang(array('string' => 'This is a part of your order. Still to come: {var:1}', 'vars' => array('^^still_to_come^^')))),
                lang('Thank you for shopping with us.'))),
        ), lang('Goes out as soon as an order is marked as shipped.')),
        // Without a product named, an order of ten products would write ten
        // e-mails.
        $make->recipe('product_ordered', lang('Write about a product after it is ordered'), 'bi-box-seam', array('event:order.product_ordered'), array(
            $make->wait(1),
            $make->mail(lang('About your order: {{trigger.product_name}}'), array($make->greeting(),
                lang('Thank you for ordering {{trigger.product_name}}. Your order number is {{trigger.order_number}}.'),
                lang('If you have a question about it, write to us and we will help.')), 'marketing'),
        ), lang('You say which product, by a word of its name. Goes out a day after the order, only to a customer who agreed to marketing e-mail. Add what is good to know about the product.'),
            array('only_when' => array(array('field' => 'trigger.product_name', 'op' => 'contains', 'value' => '')))),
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
        // The e-mail leaves only for a customer who agreed to marketing; one
        // it did not reach was not asked back, so nobody is told of it.
        $make->recipe('win_back', lang('Ask the customer back'), 'bi-person-heart', array('no_order'), array(
            $make->mail(lang('We miss you'), array(lang('Hello {{trigger.name}},'),
                lang('It has been a while since your last order. Have a look at what is new with us.')), 'marketing'),
            array('kind' => 'condition', 'config' => array('rule' => array('type' => 'value', 'ref' => '{{node.step1.sent}}', 'op' => 'eq', 'value' => '1')), 'steps' => array(
                $make->tell(lang('{{trigger.name}} was asked back after {{trigger.days_since}} days without an order.')),
            )),
        ), lang('Only a customer who agreed to marketing e-mail is written to.')),
        // A delay is said of a parcel still on its way: one that came back
        // to the shop is a return, not a late delivery.
        $make->recipe('shipment_delay', lang('Tell the customer about a delay'), 'bi-truck', array('event:shipment.problem'), array(
            $make->mail(lang('Your order is taking longer than expected'), array(lang('Hello {{customer}},'),
                lang('The delivery of your order {{trigger.order_number}} is taking longer than usual. We are looking into it with the carrier. If you have a question, write to us.'))),
            $make->task(lang('Look into the late parcel of {{record_title}}'), 1, 'high'),
            $make->tell(lang('Delivery problem: {{record}}, parcel {{trigger.number}}')),
        ), lang('Goes out when a delivery problem is found on a parcel, but not for one that came back.'),
            array('only_when' => array(array('field' => 'trigger.kind', 'op' => 'neq', 'value' => 'returned')))),
        $make->recipe('pack_short', lang('Packed short: look for the missing units'), 'bi-box', array('event:order.pack_short'), array(
            $make->task(lang('Find the missing units of {{record_title}}'), 1, 'high'),
            $make->tell(lang('Packed short: {{record}}, {{trigger.scanned}} of {{trigger.units}} units are in the box.')),
        )),
        $make->recipe('marketplace_order', lang('A marketplace order: let me know, open a task'), 'bi-shop', array('event:marketplace.order.imported'), array(
            $make->tell(lang('New order from {{trigger.provider_text}}: {{record}}')),
            $make->task(lang('Prepare {{record_title}}'), 1),
        )),
        $make->recipe('big_order', lang('Tell me about a big order'), 'bi-graph-up-arrow', array('event:order.created'), array(
            $make->tell(lang('Big order: {{record}}, {{amount}}')),
        ), lang('You say from which total on an order is a big one.'),
            array('only_when' => array(array('field' => 'record.total', 'op' => 'gt', 'value' => '')))),
        // A reminder to buy is commercial mail, as win_back is.
        $make->recipe('order_again', lang('Remind the customer to order again'), 'bi-arrow-repeat', array('event:customer.reorder_due'), array(
            $make->mail(lang('Time to order again?'), array(lang('Hello {{customer}},'),
                lang('What you bought from us may be running out: {{trigger.products_text}}'),
                lang('This link puts it into your cart: {{trigger.reorder_url}}')), 'marketing'),
            $make->tell(lang('{{customer}} may need to order again: {{trigger.products_text}}')),
        ), lang('Goes out when the products a customer buys again are due.')),
        $make->recipe('after_delivery', lang('Two days after the delivery, offer help'), 'bi-lightbulb', array('event:order.delivered'), array(
            $make->wait(2),
            $make->mail(lang('Getting started with your order'), array(lang('Hello {{customer}},'),
                lang('We hope your order {{trigger.order_number}} arrived well. If you have a question about using or caring for what you bought, write to us and we will help.'))),
        ), lang('Add how your products are used and cared for to the e-mail.')),
        $make->recipe('return_arrived', lang('A return arrives: check it, tell the customer'), 'bi-arrow-return-left', array('event:order.return.received'), array(
            $make->task(lang('Check the goods returned from {{record_title}}'), 1),
            $make->mail(lang('Your return has arrived'), array(lang('Hello {{customer}},'),
                lang('The goods you sent back from your order {{trigger.order_number}} have arrived. We will check them and write to you about the next step.'))),
        ), lang('Goes out as soon as the goods are marked as received.')),
        // The shop mails the buyer's answer to its own address by itself
        // (pg_order_proof_mail_answer()), so this only opens the task.
        $make->recipe('proof_changes', lang('Changes asked for in a proof: open a task'), 'bi-pencil-square', array('event:order.proof.changes_requested'), array(
            $make->task(lang('Correct the proof of {{record_title}}'), 1, 'high'),
        )),
    );
}
