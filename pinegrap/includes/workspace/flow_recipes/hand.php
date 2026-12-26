<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the ready setups of Flows quick setup listed under the area
 * "By hand" (ws_flow_quick_areas()). How one is written: flow_recipes.php.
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
function ws_flow_recipes_hand($make)
{
    return array(
        $make->recipe('hand_task', lang('Hand over a job, hear when it is done'), 'bi-send-check', array('manual'), array(
            array('kind' => 'task', 'config' => array('title' => '', 'description' => '', 'assignees' => array($make->me), 'due_in' => 2, 'priority' => 'normal')),
            $make->tell(lang('The job you handed over is done:') . ' <#task:{{node.step1.task_id}}>'),
        ), lang('You press Start when you need it. It waits until the task is done, then tells you.')),
    );
}
