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
    );
}
