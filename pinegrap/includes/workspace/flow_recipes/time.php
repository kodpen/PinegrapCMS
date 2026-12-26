<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the ready setups of Flows quick setup listed under the area
 * "By time" (ws_flow_quick_areas()). How one is written: flow_recipes.php.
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
function ws_flow_recipes_time($make)
{
    return array(
        // The counts every site has: one of the store or the ERP would dim the
        // setup elsewhere. The step's setting offers the rest.
        $make->recipe('weekly_report', lang('Weekly report to a channel'), 'bi-clipboard-data', array('schedule'), array(
            array('kind' => 'report', 'config' => array('title' => lang('Our week in numbers'), 'metrics' => array(
                array('key' => 'tasks_open', 'param' => 0), array('key' => 'tasks_overdue', 'param' => 0), array('key' => 'forms_new', 'param' => 0)),
                'channel_id' => 0, 'to' => '')),
        ), lang('Every Monday morning. You choose the channel and which counts it lists.'), array('config' => $make->weekly('09:00', 1))),
        $make->recipe('monthly_task', lang('A task that comes back every month'), 'bi-calendar-month', array('schedule'), array(
            $make->task('', 3),
            $make->tell(lang('This month\'s task is open:') . ' <#task:{{node.step1.task_id}}>'),
        ), lang('On the first of every month. You write what is to be done.'), array('config' => $make->monthly('09:00'))),
        $make->recipe('daily_checkin', lang('Ask the team what is up today'), 'bi-chat-square-dots', array('schedule'), array(
            array('kind' => 'checkin', 'config' => array('channel_id' => 0, 'question' => lang('What are you working on today, and is anything in your way?'))),
        ), lang('Every morning. You choose the channel; the start says on which days.'), array('config' => $make->daily('09:00'))),
    );
}
