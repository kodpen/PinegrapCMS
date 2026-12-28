<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the ready setups of Flows quick setup listed under the area
 * "Reservations" (ws_flow_quick_areas()). How one is written: flow_recipes.php.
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
function ws_flow_recipes_bookings($make)
{
    return array(
        // booking.created also comes for a request nobody has confirmed yet;
        // booking.confirmed comes for a booking confirmed as it is made too.
        $make->recipe('booking_tell', lang('Confirm to the guest, let me know'), 'bi-calendar-check', array('event:booking.confirmed'), array(
            $make->mail(lang('Your booking'), array(lang('Hello,'),
                lang('Your booking for {{trigger.service_name}} is confirmed.') . "\n" . lang('Start: {{trigger.start_text}}'),
                lang('We look forward to seeing you.'))),
            $make->tell(lang('New booking: {{record}}')),
        ), lang('A booking that waits for your approval gets the e-mail once you confirm it.') . ' ' . lang('If the site sends its own e-mail for a confirmed booking, the guest gets two.')),
        $make->recipe('booking_moved', lang('Tell me when a booking moves'), 'bi-calendar2-week', array('event:booking.rescheduled'), array(
            $make->tell(lang('The booking of {{node.read.name}} for {{node.read.service}} was moved. It now starts at {{node.read.start}}.')),
        ), lang('The customer already gets the site\'s own e-mail with the new time.')),
        $make->recipe('after_visit', lang('Ask how the visit was'), 'bi-chat-heart', array('event:booking.completed'), array(
            $make->wait(1),
            $make->mail(lang('How was your visit?'), array(lang('Hello {{node.read.name}},'),
                lang('Thank you for coming to us for {{node.read.service}}. How was it? If something was not as you hoped, just answer this e-mail.'))),
        ), lang('A day after your team marks the booking as done. If a satisfaction survey is on for bookings, the customer is asked twice.')),
        $make->recipe('queue_missed', lang('Follow up a missed queue number'), 'bi-person-slash', array('event:queue.no_show'), array(
            $make->task(lang('Number {{trigger.number}} was not here when called: get in touch'), 1, 'normal',
                lang('Name: {{trigger.name|–}}') . "\n" . lang('Phone: {{trigger.phone|–}}') . "\n" . lang('E-mail: {{trigger.email|–}}') . "\n" . lang('Place: {{trigger.place_name|–}}')),
            $make->mail(lang('We called your number'), array(lang('Hello,'),
                lang('We called your number {{trigger.number}} at {{trigger.place_name}}, but you were not there. If you still need us, please take a new number or answer this e-mail and we will find another time.'))),
        ), lang('The e-mail goes to a person who is among your contacts.')),
        $make->recipe('seat_reserved', lang('Confirm a reserved seat, let me know'), 'bi-ticket-perforated', array('event:calendar_event.reserved'), array(
            $make->mail(lang('Your place at {{record_title}}'), array(lang('Hello,'),
                lang('Your place at {{record_title}} is reserved.'),
                lang('Start: {{trigger.start_text}}') . "\n" . lang('Places: {{trigger.quantity}}'),
                lang('We look forward to seeing you.'))),
            $make->tell(lang('{{trigger.quantity}} places reserved at {{record}}, {{trigger.start_text}}.')),
        ), lang('Goes out beside the e-mail of the order that reserved the seat.')),
        $make->recipe('big_group', lang('Prepare for a big group'), 'bi-people-fill', array('event:calendar_event.reserved'), array(
            $make->task(lang('Prepare for a group of {{trigger.quantity}} at {{record_title}}'), 1, 'high'),
            $make->tell(lang('A group of {{trigger.quantity}} reserved {{record}}, {{trigger.start_text}}.')),
        ), lang('You say from how many places a group is big.'),
            array('only_when' => array(array('field' => 'trigger.quantity', 'op' => 'gte', 'value' => '')))),
    );
}
