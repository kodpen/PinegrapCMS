<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the ready setups of Flows quick setup listed under the area
 * "Products and stock" (ws_flow_quick_areas()). How one is written: flow_recipes.php.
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
function ws_flow_recipes_products($make)
{
    return array(
        $make->recipe('restock', lang('Restock, let me know'), 'bi-box-seam', array('event:stock.low'), array(
            $make->task(lang('Restock {{record_title}}'), 2, 'high'),
            $make->tell(lang('Running low: {{record}}')),
        )),
        $make->recipe('assist_product_texts', lang('Have product texts completed'), 'bi-bag', array('schedule'), array(
            $make->assist(lang('Find the products that have no description, at most 20 of them. For each, propose a description of two or three sentences from its name, its details and its group. Invent no feature it does not have.'),
                array('proposes' => array('products'), 'record' => 'product', 'closes_in' => 72)),
            $make->tell(lang('Product texts: {{node.step1.proposed}} proposed, {{node.step1.count}} applied. {{node.step1.summary}}') . "\n" . '{{node.step1.error}}'),
        ), lang('Looks on Tuesdays for products without a description.'), array('config' => $make->weekly('09:00', 2))),
    );
}
