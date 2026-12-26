<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the ready setups of Flows quick setup listed under the area
 * "Forms" (ws_flow_quick_areas()). How one is written: flow_recipes.php.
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
function ws_flow_recipes_forms($make)
{
    return array(
        // The draft goes to nobody outside: a person sends it.
        $make->recipe('draft_answer', lang('Draft an answer to a message'), 'bi-chat-left-text', array('event:form.submitted'), array(
            array('kind' => 'ai', 'config' => array('mode' => 'write', 'classes' => array(), 'closes_in' => 24, 'text' => '{{node.read.answers}}',
                'prompt' => lang('Write a short, polite reply to this message, in the language it is written in. Promise nothing you cannot know, and say so where somebody has to look into it.'))),
            array('kind' => 'task_open', 'config' => array('title' => lang('Answer {{record_title}}'),
                'description' => lang('Draft of the answer. Check it, then send it yourself:') . "\n\n" . '{{node.step1.answer}}' . "\n\n" . '{{record_link}}',
                'assignees' => array($make->me), 'due_in' => 1, 'priority' => 'normal')),
        ), lang('Nothing is sent: the draft waits in a task.')),
        $make->recipe('form_reply', lang('Confirm to the sender, open a task'), 'bi-ui-checks', array('event:form.submitted'), array(
            $make->mail(lang('We received your message'), array(lang('Hello,'),
                lang('Thank you for writing to us. We received your message and will answer soon.'))),
            $make->task(lang('Answer {{record_title}}'), 1),
        )),
    );
}
