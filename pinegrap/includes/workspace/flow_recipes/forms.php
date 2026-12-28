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
        // The sender's copy and the order's receipt go out at the payment by
        // themselves (pg_cf_form_mails_send_for_record()).
        $make->recipe('form_paid', lang('A form is paid: open a task, let me know'), 'bi-credit-card', array('event:form.paid'), array(
            $make->task(lang('The fee is paid, handle it: {{record_title}}'), 1),
            $make->tell(lang('Paid: {{record}}')),
        )),
        // The applicant reads the decision in the programme's own decision
        // e-mail, sent from its Decisions tab.
        $make->recipe('application', lang('An application is accepted: open a task'), 'bi-award', array('event:application.decided'), array(
            $make->task(lang('Next step for the accepted application: {{record_title}} ({{trigger.program_name}})'), 2),
        ), lang('The decision e-mail goes out from the Decisions tab of the programme.'),
            array('only_when' => array(array('field' => 'trigger.decision', 'op' => 'eq', 'value' => 'accepted')))),
        // The dialog gives a recipe's steps step1, step2 … in order, so the
        // condition reads the contact by the first step's id.
        $make->recipe('form_join_list', lang('Put who agreed to marketing on a list'), 'bi-person-check', array('event:form.submitted'), array(
            array('kind' => 'record_get', 'config' => array('record' => 'contact', 'id' => '{{node.read.contact_id}}')),
            array('kind' => 'condition', 'config' => array('rule' => array('type' => 'value', 'ref' => '{{node.step1.opt_in}}', 'op' => 'eq', 'value' => '1')), 'steps' => array(
                array('kind' => 'contact_group', 'config' => array('group_id' => 0, 'way' => 'add', 'contact' => '')),
                $make->mail(lang('You are on our list'), array(lang('Hello,'),
                    lang('Thank you for agreeing to hear from us. From now on we will write to you about what is new.')), 'marketing'),
            )),
        ), lang('Only when the contact of the form has agreed to marketing e-mail.')),
    );
}
