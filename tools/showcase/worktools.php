<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Showcase seed (tools/showcase/seed.php): the Workspace's tools around the
 * conversation: data tables, automation flows, direct messages, approvals,
 * read confirmations, time on tasks, status posts, scheduled messages,
 * saved replies, note groups, personal plans and people's statuses. Each
 * part is skipped when the installed version does not have it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Answers whether a module call went through; prints why when it did not.
function sc_ok($label, $result)
{
    if (is_array($result) && !empty($result['ok'])) {
        return true;
    }

    sc_say('  ! ' . $label . ' refused: ' . ((is_array($result) && isset($result['error'])) ? $result['error'] : 'no answer'));

    return false;
}

function sc_section_worktools()
{
    $people = sc_ws_people();
    $ws = sc_state_get('ws', array());

    if (!$people || empty($ws['channels'])) {
        sc_say('  run the workspace section first');
        return false;
    }

    $GLOBALS['sc_ws_started'] = time();
    $GLOBALS['sc_ws_placed'] = array();

    $me = $people['me'];
    $admin = $people['admin'];
    $p = $people['p'];
    $v = $people['v'];
    $tasks = $ws['tasks'];
    $first_message = sc_ws_last_message_id();
    $first_channel = (int) db_value("SELECT MAX(id) FROM ws_channels");
    $first_task = (int) db_value("SELECT MAX(id) FROM ws_tasks");
    $c_launch = ws_channel((int) $ws['channels']['launch']);
    $c_orders = ws_channel((int) $ws['channels']['orders']);
    $c_site = ws_channel((int) $ws['channels']['site']);
    $c_lumen = ws_channel((int) $ws['channels']['lumen']);
    $c_general = ws_channel((int) $ws['channels']['general']);
    $made = array();

    // Data tables from the starters.
    if (function_exists('ws_wtable_starter_create')) {
        if (sc_ok('table', ws_wtable_starter_create($admin, 'contacts', 'Suppliers', 'Who we buy from, and who to call', true))) {
            $made[] = 'Suppliers table';
        }

        if (sc_ok('table', ws_wtable_starter_create($v['lucas'], 'checklist', 'Launch day checklist', 'Everything that has to be true before the shop opens the collection', true))) {
            $made[] = 'checklist table';
        }
    }

    // Direct messages.
    if (function_exists('ws_direct_open') && ws_direct_on()) {
        $talks = array(
            'maya' => array(
                array('maya', 1, '16:42', "Do you have ten minutes tomorrow for the Lumen offer? I want to agree the discount before I send it."),
                array('me', 1, '16:50', "Yes, after the planning meeting. Bring last spring's numbers."),
                array('maya', 0, '09:02', "Numbers are in the note I shared. Their order was up 18% on the year before."),
            ),
            'daniel' => array(
                array('me', 2, '11:15', "The lamp photos: can we get one with the shade lit? The dark one looks flat on the phone."),
                array('daniel', 2, '11:31', "Already shot both. I will put the lit one first."),
                array('daniel', 0, '08:20', "Lit version is up. Have a look when you can."),
            ),
            'sofia' => array(
                array('sofia', 0, '09:44', "Small thing: the contact form sends me two copies of each message since Monday. Not urgent."),
            ),
        );

        foreach ($talks as $key => $lines) {
            $opened = ws_direct_open($admin, $p[$key]);

            if (!sc_ok('direct message', $opened)) {
                continue;
            }

            $channel = ws_channel((int) $opened['channel_id']);

            foreach ($lines as $line) {
                sc_ws_post(($line[0] === 'me') ? $admin : $v[$line[0]], $channel, $line[3], sc_at($line[1], $line[2]));
            }
        }

        $made[] = 'direct messages';
    }

    // Approvals: one answered, one waiting for the administrator.
    if (function_exists('ws_approval_create')) {
        $since = sc_ws_last_message_id();
        $asked = ws_approval_create($v['maya'], $c_launch, array('title' => 'Packaging order: 500 boxes, $480', 'text' => "Fieldnote Press, recycled card with a one-colour print. Delivery in three weeks, price includes delivery.", 'approvers' => array($me, $p['lucas']), 'rule' => 'all', 'closes_at' => 0, 'task_id' => 0));

        if (sc_ok('approval', $asked)) {
            $approval = function_exists('ws_approval') ? ws_approval((int) $asked['approval_id']) : null;

            if ($approval) {
                sc_ok('approval answer', ws_approval_decide($v['lucas'], $approval, 'approve', 'Fits the shelf space.'));
                sc_ok('approval answer', ws_approval_decide($admin, ws_approval((int) $asked['approval_id']), 'approve', ''));
            }

            sc_ws_settle($since, sc_at(0, '11:10'));
            sc_sql("UPDATE ws_messages SET created_at = " . sc_at(0, '10:30') . " WHERE id = " . (int) $asked['message_id']);
            $made[] = 'approvals';
        }

        $since = sc_ws_last_message_id();
        $asked = ws_approval_create($v['priya'], $c_site, array('title' => 'Launch offer: 10% on the collection for the first week', 'text' => "Code SPRING10, one per customer, shown in the newsletter and on the hero.", 'approvers' => array($me), 'rule' => 'any', 'closes_at' => 0, 'task_id' => 0));

        if (sc_ok('approval', $asked)) {
            sc_ws_settle($since, sc_at(0, '10:45'));
        }
    }

    // A message that asks to be confirmed as read.
    if (function_exists('ws_ack_request')) {
        $id = sc_ws_post($v['lucas'], $c_general, "From Monday the back room is locked after 18:00. If you need samples later than that, take them before you leave or ask me for the key.", sc_at(0, '10:50'));
        $message = $id ? ws_message($id) : null;

        if ($message && sc_ok('read confirmation', ws_ack_request($v['lucas'], $message, true))) {
            foreach (array('maya', 'daniel', 'sofia') as $key) {
                ws_ack_set($v[$key], ws_message($id));
            }

            $made[] = 'read confirmation';
        }
    }

    // Time worked on tasks, and one task waiting for another.
    if (function_exists('ws_task_time_add')) {
        $entries = array(
            array('photos', 'daniel', 180, -2, 'Throws and the pour-over set'),
            array('photos', 'daniel', 240, -1, 'Colour pass, crops for the shop'),
            array('photos', 'daniel', 90, 0, 'Lamp, lit version'),
            array('texts', 'priya', 120, -3, 'First three'),
            array('texts', 'priya', 95, -1, 'Three more, tone pass'),
            array('cutoff', 'sofia', 40, -1, ''),
            array('quotes', 'sofia', 75, 0, 'Two answered'),
            array('coupon', 'me', 50, -2, 'Found where the message is built'),
        );

        foreach ($entries as $entry) {
            $task = !empty($tasks[$entry[0]]) ? ws_task((int) $tasks[$entry[0]]) : null;

            if ($task) {
                $viewer = ($entry[1] === 'me') ? $admin : $v[$entry[1]];

                ws_task_time_add($viewer, $task, array('minutes' => $entry[2], 'worked_on' => sc_day($entry[3]), 'note' => $entry[4], 'billable' => 0, 'user_id' => (int) $viewer['id']));
            }
        }

        $made[] = 'time on tasks';
    }

    if (function_exists('ws_task_link_add')) {
        foreach (array(array('hero', 'photos'), array('receive', 'count'), array('offer', 'logo')) as $link) {
            $task = !empty($tasks[$link[0]]) ? ws_task((int) $tasks[$link[0]]) : null;

            if ($task && !empty($tasks[$link[1]])) {
                ws_task_link_add($admin, $task, (int) $tasks[$link[1]]);
            }
        }
    }

    // Project health and a weekly check-in.
    if (function_exists('ws_status_post')) {
        $since = sc_ws_last_message_id();
        sc_ok('status', ws_status_post($admin, $c_launch, 'on_track', "Photo shoot done, six of twelve descriptions written. Packaging is ordered. Nothing blocks the launch date."));
        sc_ws_settle($since, sc_at(0, '11:30'));
        $since = sc_ws_last_message_id();
        sc_ok('status', ws_status_post($admin, $c_site, 'at_risk', "The hero depends on the edited photos; one day of slack left. The shop page is ready."));
        sc_ws_settle($since, sc_at(0, '11:40'));
        $made[] = 'status posts';
    }

    if (function_exists('ws_checkin_start')) {
        $since = sc_ws_last_message_id();
        $started = ws_checkin_start($admin, $c_launch, 'What is the one thing that could delay the launch?');

        if (is_array($started) && !empty($started['ok'])) {
            sc_ws_settle($since, sc_at(0, '11:45'));
            $made[] = 'check-in';
        }
    }

    // Messages waiting to be sent.
    if (function_exists('ws_scheduled_message_save')) {
        sc_ok('scheduled message', ws_scheduled_message_save($admin, array('id' => 0, 'channel_id' => (int) $c_general['id'], 'body' => "Reminder: weekly planning at 10:00. Bring one thing you finished and one thing in your way.", 'date' => sc_workday(1), 'time' => '09:30')));
        sc_ok('scheduled message', ws_scheduled_message_save($admin, array('id' => 0, 'channel_id' => (int) $c_lumen['id'], 'body' => "Design says yes to the logo on the planner cover: one colour, bottom right. I will send a proof on Monday.", 'date' => sc_workday(2), 'time' => '10:00')));
        $made[] = 'scheduled messages';
    }

    // Saved replies.
    if (function_exists('ws_saved_reply_save')) {
        $replies = array(
            array('thanks', 'Thank you for your order', "Thank you for your order! It is being packed and leaves with today's collection. You will get the tracking number by e-mail as soon as the courier has it."),
            array('delay', 'A delivery is late', "I am sorry your parcel is late. I have asked the courier where it is and will write to you again today, with a new delivery date or a replacement on its way."),
            array('quote', 'Quote for a company order', "Thank you for asking. For company orders of 25 pieces and more we prepare a quote within one working day; could you tell me the quantities and the delivery city?"),
        );

        foreach ($replies as $reply) {
            ws_saved_reply_save($v['sofia'], array('shortcut' => $reply[0], 'title' => $reply[1], 'body' => $reply[2]), null, 'team');
            ws_saved_reply_save($admin, array('shortcut' => $reply[0], 'title' => $reply[1], 'body' => $reply[2]), null, 'me');
        }

        $made[] = 'saved replies';
    }

    // Note groups for the administrator's notes.
    if (function_exists('ws_note_group_save') && !empty($ws['notes'])) {
        $group = ws_note_group_save($admin, array('name' => 'Spring launch', 'color' => 5));
        $other = ws_note_group_save($admin, array('name' => 'Company', 'color' => 2));

        if (!empty($group['ok']) && !empty($ws['notes']['budget'])) {
            ws_note_place($admin, ws_note((int) $ws['notes']['budget']), (int) $group['group_id']);
        }

        if (!empty($other['ok']) && !empty($ws['notes']['review'])) {
            ws_note_place($admin, ws_note((int) $ws['notes']['review']), (int) $other['group_id']);
        }

        $made[] = 'note groups';
    }

    // The administrator's own plans, and where people are today.
    if (function_exists('ws_personal_plan_save')) {
        ws_personal_plan_save($admin, array('title' => 'Call the accountant', 'note' => 'November pack, the new invoice numbering', 'start' => sc_workday(1), 'end' => sc_workday(1), 'all_day' => 0, 'start_time' => '14:00', 'end_time' => '14:30', 'remind' => 15));
        ws_personal_plan_save($admin, array('title' => 'Write the year-end letter', 'note' => '', 'start' => sc_workday(3), 'end' => sc_workday(3), 'all_day' => 0, 'start_time' => '16:00', 'end_time' => '17:30', 'remind' => 0));
        ws_personal_plan_save($admin, array('title' => 'Trade fair, Frankfurt', 'note' => 'Stand B14', 'start' => sc_workday(10), 'end' => sc_day(12), 'all_day' => 1, 'start_time' => '', 'end_time' => '', 'remind' => 0));
        $made[] = 'personal plans';
    }

    if (function_exists('ws_person_status_save')) {
        ws_person_status_save($v['maya'], array('kind' => 'meeting', 'note' => 'With Lumen Books until 16:30', 'end' => '', 'until' => ''));
        ws_person_status_save($v['daniel'], array('kind' => 'busy', 'note' => 'Editing photos, answers after 15:00', 'end' => '', 'until' => ''));
        ws_person_status_save($v['lucas'], array('kind' => 'available', 'note' => 'In the stock room', 'end' => '', 'until' => ''));
        $made[] = 'statuses';
    }

    // Automation flows from the templates.
    if (function_exists('ws_flow_save') && function_exists('ws_flow_template_setup')) {
        $flows = array(
            array('Collection time reminder', 'channel_message', array('time' => '13:30', 'channel' => (int) $c_orders['id'], 'text' => 'The courier collects at 15:00. Orders confirmed after 14:00 leave tomorrow.')),
            array('Overdue tasks, every working morning', 'overdue', array('time' => '08:45', 'person' => array($me))),
            array('Low stock warning for operations', 'stock', array('time' => '08:30', 'person' => array($p['lucas']))),
            array('Monthly report task', 'monthly', array('time' => '09:00', 'person' => array($p['maya']))),
        );
        $count = 0;

        $graphs = array();

        foreach (ws_flow_templates_for($admin) as $template) {
            $graphs[$template['key']] = $template['graph'];
        }

        foreach ($flows as $spec) {
            if (!isset($graphs[$spec[1]])) {
                continue;
            }

            // The draft gets the template's boxes; the setup fills them in
            // and publishes.
            $saved = ws_flow_save($admin, array('name' => $spec[0], 'graph' => $graphs[$spec[1]]));

            if (!sc_ok('flow', $saved)) {
                continue;
            }

            $flow = ws_flow_for($admin, (int) $saved['flow_id'], 'edit');
            $setup = $flow ? ws_flow_template_setup($admin, $flow, array('key' => $spec[1], 'answers' => $spec[2], 'draft_rev' => (int) $saved['draft_rev'], 'publish' => 1)) : null;

            if (sc_ok('flow template ' . $spec[1], $setup)) {
                if (empty($setup['published'])) {
                    sc_say('  ! flow ' . $spec[1] . ' stays a draft: ' . $setup['publish_error']);
                }

                $count++;
            }
        }

        if ($count) {
            $made[] = $count . ' flows';
        }
    }

    if (function_exists('ws_channel_membership_forget')) {
        ws_channel_membership_forget();
    }

    sc_ws_in_order($first_message);
    sc_ws_backdate($first_message, $first_channel, $first_task);

    sc_say('  ' . implode(', ', $made));

    return true;
}
