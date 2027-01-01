<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the ready setups of Flows quick setup listed under the area
 * "Reviews" (ws_flow_quick_areas()). How one is written: flow_recipes.php.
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
function ws_flow_recipes_reviews($make)
{
    return array(
        // The start comes with the shipment, so the wait is the parcel's way
        // and some days of use. ask_review (orders.php) counts from the
        // delivery and names no product.
        $make->recipe('review_due', lang('Ask for a review of each product'), 'bi-star-half', array('event:order.review_due'), array(
            $make->wait(7),
            $make->mail(lang('How was your order?'), array($make->greeting(),
                lang('We hope you are happy with your order {{trigger.order_number}}. We would be glad if you told others about it in a review.'),
                lang('Write a review:') . "\n" . '^^review_links^^'), 'marketing'),
        ), lang('Goes out seven days after the order is shipped, with a link for each product, only to a customer who agreed to marketing e-mail. If another flow or campaign asks for a review, the customer is asked twice.')),
    );
}
