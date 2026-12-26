<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the ready setups of Flows quick setup listed under the area
 * "Workspace" (ws_flow_quick_areas()). How one is written: flow_recipes.php.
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
function ws_flow_recipes_workspace($make)
{
    return array(
        // For any start about a record: the dialog asks which.
        $make->recipe('task_and_tell', lang('Open a task, let me know'), 'bi-check2-square', array('record'), array(
            $make->task(lang('Handle {{record_title}}'), 1),
            $make->tell('{{event}}: {{record}}'),
        )),
    );
}
