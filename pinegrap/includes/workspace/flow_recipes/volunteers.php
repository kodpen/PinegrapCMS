<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the ready setups of Flows quick setup listed under the area
 * "Volunteers" (ws_flow_quick_areas()). How one is written: flow_recipes.php.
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
function ws_flow_recipes_volunteers($make)
{
    return array(
        $make->recipe('volunteer_applied', lang('Look at the application, thank the volunteer'), 'bi-person-raised-hand', array('event:volunteer.applied'), array(
            $make->task(lang('Look at the volunteer application of {{record_title}}'), 2),
            $make->mail(lang('Thank you for wanting to help'), array(lang('Hello {{customer}},'),
                lang('We have received your application for {{trigger.programme}}. Thank you. We will look at it and write to you soon.'))),
        )),
        $make->recipe('shift_short', lang('Find people for an open shift'), 'bi-person-exclamation', array('event:shift.unfilled'), array(
            $make->tell(lang('A shift of {{trigger.programme}} still needs {{trigger.needed}} more: {{trigger.start_text}}, {{trigger.place|no place set yet}}')),
            $make->task(lang('Find {{trigger.needed}} more volunteers for {{trigger.programme}}, {{trigger.start_text}}'), 1, 'high'),
        ), lang('Starts when the site first calls volunteers for the shift.')),
        // Who moves up from the waitlist or takes an offered place has the
        // site's own e-mail (volunteer_signup.php).
        $make->recipe('shift_taken', lang('Confirm the shift to the volunteer'), 'bi-calendar2-check', array('event:shift.signed_up'), array(
            $make->mail(lang('Your shift: {{trigger.programme}}'), array(lang('Hello {{customer}},'),
                lang('Thank you for taking a shift. Here is where and when we meet:'),
                lang('Place: {{trigger.place|not set yet}}') . "\n" . lang('Start: {{trigger.start_text}}') . "\n" . lang('End: {{trigger.end_text}}'))),
        ), lang('For a volunteer who signs up. One who moves up from the waitlist or takes an offered place already gets the site\'s own e-mail.'),
            array('only_when' => array(array('field' => 'trigger.how', 'op' => 'eq', 'value' => 'sign_up')))),
    );
}
