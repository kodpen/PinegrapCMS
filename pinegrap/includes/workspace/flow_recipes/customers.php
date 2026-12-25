<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the ready setups of Flows quick setup listed under the area
 * "Customers" (ws_flow_quick_areas()). How one is written: flow_recipes.php.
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
function ws_flow_recipes_customers($make)
{
    return array(
        $make->recipe('welcome_contact', lang('Welcome, then get in touch'), 'bi-person-plus', array('event:customer.created'), array(
            $make->mail(lang('Welcome'), array(lang('Hello {{customer}},'), lang('Thank you for your interest. We are glad to have you with us.'))),
            $make->wait(3),
            $make->task(lang('Get in touch with {{record_title}}'), 2),
        )),
    );
}
