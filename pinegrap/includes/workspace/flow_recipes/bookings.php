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
        $make->recipe('booking_tell', lang('Confirm to the guest, let me know'), 'bi-calendar-check', array('event:booking.created', 'event:booking.confirmed'), array(
            $make->mail(lang('Your booking'), array(lang('Hello,'), lang('Thank you for your booking {{record_title}}. We look forward to seeing you.'))),
            $make->tell(lang('New booking: {{record}}')),
        )),
    );
}
