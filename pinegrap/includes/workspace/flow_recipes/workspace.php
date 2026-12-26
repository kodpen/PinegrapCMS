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
        // What it does is the person's to type.
        $make->recipe('assist_daily', lang('Give the assistant a daily job'), 'bi-stars', array('schedule'), array(
            $make->assist(''),
            $make->tell(lang('The assistant\'s daily job: {{node.step1.proposed}} proposed, {{node.step1.count}} applied. {{node.step1.summary}}') . "\n" . '{{node.step1.error}}'),
        ), lang('You write the job. It runs every morning and only proposes; you decide.'), array('config' => $make->daily('09:00'))),
    );
}
