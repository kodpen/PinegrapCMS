<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Showcase seed (tools/showcase/seed.php): the Workspace of a team at work
 * for two weeks. Everything is written through the module's own functions
 * (ws_channel_create(), ws_message_send(), ws_task_create(), …), so inbox
 * entries, references and unread counts come out as in daily use; only the
 * timestamps are moved back afterwards.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// A timestamp $days_ago days back at H:M by the site's clock. Today's
// stay at their time of day when the seed runs before it: a conversation
// reads as a working day's whatever the hour of the run.
function sc_at($days_ago, $clock)
{
    list($hour, $minute) = explode(':', $clock);

    return mktime((int) $hour, (int) $minute, 0, (int) date('n'), (int) date('j') - (int) $days_ago, (int) date('Y'));
}

// Y-m-d of the day $offset days from today.
function sc_day($offset)
{
    return date('Y-m-d', mktime(12, 0, 0, (int) date('n'), (int) date('j') + (int) $offset, (int) date('Y')));
}

// The next working day at or after $offset days from today.
function sc_workday($offset)
{
    while ((int) date('N', strtotime(sc_day($offset))) >= 6) {
        $offset++;
    }

    return sc_day($offset);
}

function sc_user_tag($id)
{
    return '<@user:' . (int) $id . '>';
}

function sc_record_tag($type, $id)
{
    return '<#' . $type . ':' . (int) $id . '>';
}

function sc_ws_last_message_id()
{
    return (int) db_value("SELECT MAX(id) FROM ws_messages");
}

/**
 * Sends a message as somebody and moves it back in time.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param string $body
 * @param int    $when
 * @param array  $options ws_message_send()'s
 * @return int the message id; 0 when it was refused
 */
function sc_ws_post($viewer, $channel, $body, $when, $options = array())
{
    $result = ws_message_send($viewer, $channel, $body, $options);

    if (empty($result['ok'])) {
        sc_say('  ! message refused: ' . $result['error'] . ' (' . mb_substr($body, 0, 50) . ')');
        return 0;
    }

    $id = (int) $result['message_id'];
    $GLOBALS['sc_ws_placed'][] = $id;
    $marked = in_array(isset($options['kind']) ? $options['kind'] : 'message', array('note', 'decision'), true);

    sc_sql("UPDATE ws_messages SET created_at = " . (int) $when . ($marked ? ", marked_at = " . (int) $when : '') . " WHERE id = " . $id);
    sc_sql("UPDATE ws_channels SET last_message_at = " . (int) $when . " WHERE (id = " . (int) $channel['id'] . ") AND (last_message_at < " . (int) $when . ")");
    sc_sql("UPDATE ws_inbox SET created_at = " . (int) $when . " WHERE message_id = " . $id);

    return $id;
}

// Moves the lines the module wrote by itself after message $since (joins,
// pins, poll results, completions) back to $when. A message already given
// its time (sc_ws_placed) keeps it.
function sc_ws_settle($since, $when)
{
    sc_sql("UPDATE ws_messages SET created_at = " . (int) $when . ", marked_at = IF(marked_at > 0, " . (int) $when . ", 0)
        WHERE (id > " . (int) $since . ") AND (created_at BETWEEN " . (int) $GLOBALS['sc_ws_started'] . " AND " . (time() + 5) . ")
            AND (id NOT IN (" . implode(', ', array_merge(array(0), $GLOBALS['sc_ws_placed'])) . "))");
}

function sc_ws_react($viewer, $message_id, $emoji)
{
    $message = $message_id ? ws_message($message_id) : null;

    if ($message) {
        ws_reaction_set($viewer, $message, $emoji, 0, true);
    }
}

function sc_ws_task($viewer, $data, $created)
{
    $result = ws_task_create($viewer, $data);

    if (empty($result['ok'])) {
        sc_say('  ! task refused: ' . $result['error'] . ' (' . $data['title'] . ')');
        return 0;
    }

    $id = (int) $result['task_id'];

    sc_sql("UPDATE ws_tasks SET created_at = " . (int) $created . ", updated_at = " . (int) $created . " WHERE id = " . $id);
    sc_sql("UPDATE ws_messages SET created_at = " . (int) $created . " WHERE (task_id = " . $id . ") AND (kind = 'task')");

    foreach ((array) db_values("SELECT id FROM ws_messages WHERE (task_id = " . $id . ") AND (kind = 'task')") as $message_id) {
        $GLOBALS['sc_ws_placed'][] = (int) $message_id;
    }

    return $id;
}

function sc_ws_task_finish($viewer, $task_id, $status, $when)
{
    $task = $task_id ? ws_task($task_id) : null;

    if (!$task) {
        return;
    }

    $since = sc_ws_last_message_id();
    $result = ws_task_set_status($viewer, $task, $status);

    if (empty($result['ok'])) {
        sc_say('  ! status refused: ' . $result['error']);
        return;
    }

    sc_ws_settle($since, $when);
    sc_sql("UPDATE ws_tasks SET updated_at = " . (int) $when . (($status === 'done') ? ", completed_at = " . (int) $when : '') . " WHERE id = " . (int) $task_id);
}

function sc_ws_plan($viewer, $data)
{
    $result = ws_event_save($viewer, $data);

    if (empty($result['ok'])) {
        sc_say('  ! plan item refused: ' . $result['error'] . ' (' . $data['title'] . ')');
    }
}

function sc_ws_channel($viewer, $data, $created)
{
    $result = ws_channel_create($viewer, $data);

    if (empty($result['ok'])) {
        sc_say('  ! channel refused: ' . $result['error'] . ' (' . $data['name'] . ')');
        return null;
    }

    $id = (int) $result['channel_id'];

    sc_sql("UPDATE ws_channels SET created_at = " . (int) $created . ", last_message_at = " . (int) $created . " WHERE id = " . $id);
    sc_sql("UPDATE ws_messages SET created_at = " . (int) $created . " WHERE channel_id = " . $id);

    return ws_channel($id);
}

/**
 * A poll with its votes, moved back to $when.
 *
 * @param array  $viewer
 * @param array  $channel
 * @param string $question
 * @param array  $options
 * @param array  $votes   array(viewer, option index) pairs
 * @param int    $when
 * @param bool   $close
 * @return void
 */
function sc_ws_poll($viewer, $channel, $question, $options, $votes, $when, $close = false)
{
    if (!function_exists('ws_poll_create')) {
        return;
    }

    $result = ws_poll_create($viewer, $channel, array('question' => $question, 'options' => $options, 'multiple' => 0, 'anonymous' => 0, 'closes_at' => 0));

    if (empty($result['ok'])) {
        sc_say('  ! poll refused: ' . $result['error']);
        return;
    }

    sc_sql("UPDATE ws_messages SET created_at = " . (int) $when . " WHERE id = " . (int) $result['message_id']);
    $GLOBALS['sc_ws_placed'][] = (int) $result['message_id'];

    $ids = array_map('intval', (array) db_values("SELECT id FROM ws_poll_options WHERE poll_id = '" . (int) $result['poll_id'] . "' ORDER BY id"));

    foreach ($votes as $vote) {
        if (isset($ids[$vote[1]])) {
            ws_poll_vote($vote[0], ws_poll((int) $result['poll_id']), array($ids[$vote[1]]));
        }
    }

    if ($close) {
        $since = sc_ws_last_message_id();
        ws_poll_close($viewer, ws_poll((int) $result['poll_id']));
        sc_ws_settle($since, $when + 16000);
    }
}

/**
 * The people the Workspace sections write as: the administrator and the
 * five seeded members, with their viewers.
 *
 * @return array|null me, admin, p (key => user id), v (key => viewer)
 */
function sc_ws_people()
{
    $me = sc_admin_id();
    $team = sc_state_get('team', array());

    if (count($team) < 5) {
        return null;
    }

    $viewers = array();

    foreach ($team as $key => $id) {
        $viewers[$key] = ws_viewer((array) pg_load_user_row((int) $id));
    }

    return array('me' => $me, 'admin' => ws_viewer((array) pg_load_user_row($me)), 'p' => array_map('intval', $team), 'v' => $viewers);
}

function sc_section_workspace()
{
    if (!function_exists('ws_ready') || !ws_ready()) {
        sc_say('  the Workspace is not switched on (Site Settings > Features > Enable Workspace)');
        return false;
    }

    $people = sc_ws_people();

    if (!$people) {
        sc_say('  no seeded team: run the team section first');
        return false;
    }

    if (ws_channel_name_taken('spring-launch')) {
        sc_say('  the channel spring-launch is already there');
        return true;
    }

    mb_internal_encoding('UTF-8');

    $GLOBALS['sc_ws_started'] = time();
    $GLOBALS['sc_ws_placed'] = array();

    $me = $people['me'];
    $admin = $people['admin'];
    $p = $people['p'];
    $v = $people['v'];
    $first_message = sc_ws_last_message_id();
    $first_channel = (int) db_value("SELECT MAX(id) FROM ws_channels");
    $first_task = (int) db_value("SELECT MAX(id) FROM ws_tasks");

    // Titles; support works six-hour days.
    $titles = array($me => 'Founder');

    foreach (sc_data_team() as $key => $person) {
        $titles[$p[$key]] = $person[2];
    }

    foreach ($titles as $user_id => $title) {
        sc_sql("INSERT INTO ws_profiles (user_id, title, day_minutes, workdays, excluded, updated_at)
            VALUES (" . (int) $user_id . ", '" . e($title) . "', " . (($user_id === $p['sofia']) ? 360 : 0) . ", 0, 0, " . time() . ")
            ON DUPLICATE KEY UPDATE title = VALUES(title), day_minutes = VALUES(day_minutes), excluded = 0");
    }

    // Departments: name => colour, members, leads.
    $departments = array(
        'Sales'      => array('#0d6efd', array($p['maya'], $p['sofia']), array($p['maya'])),
        'Design'     => array('#d63384', array($p['daniel'], $me), array($p['daniel'])),
        'Operations' => array('#198754', array($p['lucas']), array($p['lucas'])),
        'Marketing'  => array('#fd7e14', array($p['priya']), array($p['priya'])),
    );
    $dept = array();
    $sort = (int) db_value("SELECT MAX(sort) FROM ws_departments");

    foreach ($departments as $name => $spec) {
        $existing = (int) db_value("SELECT id FROM ws_departments WHERE (name = '" . e($name) . "') AND (archived = 0)");

        if ($existing > 0) {
            $dept[$name] = $existing;
            continue;
        }

        $dept[$name] = sc_insert('ws_departments', array('name' => $name, 'color' => $spec[0], 'sort' => ++$sort, 'created_at' => time()));

        foreach (array_unique($spec[1]) as $user_id) {
            $primary = ((int) db_value("SELECT COUNT(*) FROM ws_department_members WHERE (user_id = " . (int) $user_id . ") AND (is_primary = 1)") === 0) ? 1 : 0;

            sc_sql("INSERT IGNORE INTO ws_department_members (department_id, user_id, is_lead, is_primary)
                VALUES (" . $dept[$name] . ", " . (int) $user_id . ", " . (in_array($user_id, $spec[2], true) ? 1 : 0) . ", " . $primary . ")");
        }
    }

    // Records to talk about: the newest seeded orders and four products.
    $orders = array_map('intval', (array) db_values("SELECT id FROM orders WHERE (custom_field_1 = '" . SC_TAG . "') AND (status = 'complete') ORDER BY order_date DESC LIMIT 4"));
    $products = array();

    foreach (array('Oak Desk Lamp', 'Linen Throw Blanket', 'Weekly Planner 2027', 'Canvas Tote Bag') as $name) {
        $products[] = (int) db_value("SELECT id FROM products WHERE (short_description = '" . e($name) . "') AND (custom_field_1 = '" . SC_TAG . "') LIMIT 1");
    }

    $o = function ($i) use ($orders) {
        return !empty($orders[$i]) ? sc_record_tag('order', $orders[$i]) : 'order **' . (2041 + $i) . '**';
    };
    $names = array('the oak desk lamp', 'the linen throw', 'the weekly planner', 'the canvas tote');
    $pr = function ($i) use ($products, $names) {
        return !empty($products[$i]) ? sc_record_tag('product', $products[$i]) : $names[$i];
    };

    // The customer of the private channel: a contact of its own.
    $customer = (int) db_value("SELECT id FROM contacts WHERE company = 'Lumen Books' LIMIT 1");

    if ($customer <= 0) {
        $customer = sc_insert('contacts', array('first_name' => 'Nora', 'last_name' => 'Whitfield', 'company' => 'Lumen Books', 'title' => 'Purchasing',
            'business_city' => 'Bristol', 'business_country' => 'GB', 'email_address' => 'nora@lumenbooks.example.com', 'description' => '', 'user' => $me, 'timestamp' => time()));
    }

    $g_customers = 0;
    $g_projects = 0;

    if (function_exists('ws_groups_ready') && ws_groups_ready()) {
        $made = ws_group_save($admin, array('id' => 0, 'name' => 'Customers', 'color' => 2, 'parent_id' => 0));
        $g_customers = isset($made['id']) ? (int) $made['id'] : 0;
        $made = ws_group_save($admin, array('id' => 0, 'name' => 'Projects', 'color' => 5, 'parent_id' => 0));
        $g_projects = isset($made['id']) ? (int) $made['id'] : 0;
    }

    $everyone = array_values(array_unique(array_merge(array($me), array_values($p))));
    $launch_day = date('j F', strtotime(sc_workday(18)));
    $hero_day = date('j F', strtotime(sc_workday(12)));
    $shoot_day = date('l j F', strtotime(sc_workday(-7)));

    $c_launch = sc_ws_channel($admin, array('name' => 'spring-launch', 'topic' => 'Spring collection: photos, texts, prices, launch', 'department_id' => $dept['Design'], 'members' => $everyone, 'color' => 5, 'group_id' => $g_projects), sc_at(13, '09:12'));
    $c_orders = sc_ws_channel($v['maya'], array('name' => 'orders-desk', 'topic' => 'Orders that need a person: delays, changes, courtesy calls', 'department_id' => $dept['Sales'], 'members' => array($me, $p['maya'], $p['sofia'], $p['lucas']), 'color' => 1), sc_at(12, '10:40'));
    $c_site = sc_ws_channel($admin, array('name' => 'website-refresh', 'topic' => 'Homepage and shop pages for the new season', 'department_id' => $dept['Design'], 'members' => array($me, $p['daniel'], $p['priya']), 'color' => 7, 'group_id' => $g_projects), sc_at(11, '14:05'));
    $c_lumen = sc_ws_channel($admin, array('name' => 'lumen-books', 'kind' => 'private', 'topic' => 'Lumen Books: stationery for six shops, monthly invoicing', 'department_id' => $dept['Sales'], 'members' => array($me, $p['maya'], $p['lucas']), 'color' => 3, 'group_id' => $g_customers, 'customer_type' => 'contact', 'customer_id' => $customer), sc_at(9, '11:20'));

    if (!$c_launch || !$c_orders || !$c_site || !$c_lumen) {
        return false;
    }

    $general_id = (int) db_value("SELECT id FROM ws_channels WHERE (name IN ('general', 'genel')) AND (archived_at = 0) ORDER BY id LIMIT 1");

    if ($general_id) {
        $c_general = ws_channel($general_id);
        $since = sc_ws_last_message_id();
        ws_channel_add_members($admin, $c_general, $everyone, false);
        sc_ws_settle($since, sc_at(14, '09:02'));
    } else {
        $c_general = sc_ws_channel($admin, array('name' => 'general', 'topic' => 'The whole team', 'members' => $everyone), sc_at(14, '09:00'));
    }

    ws_channel_pin($admin, $c_launch, true);
    ws_channel_pin($admin, $c_orders, true);

    ws_channel_set_summary($admin, $c_launch,
        "**Spring collection** — twelve new products, launch on " . $launch_day . ".\n\n"
        . "Who does what: photos " . sc_user_tag($p['daniel']) . ", texts " . sc_user_tag($p['priya']) . ", prices and stock " . sc_user_tag($p['maya']) . " with " . sc_user_tag($p['lucas']) . ".\n\n"
        . "- [x] Product list agreed\n- [x] Packaging decided (recycled card)\n- [x] Photo shoot\n- [ ] Descriptions and prices\n- [ ] Newsletter and homepage\n\n"
        . "Rule of the channel: a decision goes in with /decision, so it ends up on the timeline.");

    // general
    $m = sc_ws_post($admin, $c_general, "Welcome to the Workspace. Customer talk goes in the customer's channel, project talk in the project's, and everything that is a decision is marked as one. Nobody should have to scroll back two weeks to find out what we agreed.", sc_at(14, '09:05'));
    sc_ws_react($v['maya'], $m, '👍');
    sc_ws_react($v['daniel'], $m, '👍');
    sc_ws_react($v['lucas'], $m, '🎉');
    sc_ws_post($admin, $c_general, "The Friday stand-up moves to 09:30 so operations can join after the morning dispatch.", sc_at(11, '09:31'), array('kind' => 'decision'));
    sc_ws_post($v['priya'], $c_general, "Open rate of the November letter: **41%**, the best so far. The teaser did it — " . sc_user_tag($p['daniel']) . " the visual worked.", sc_at(6, '16:10'));
    $m = sc_ws_post($v['lucas'], $c_general, "The courier collects at 15:00 from this week, not 16:30. Orders confirmed after 14:00 go out the next working day.", sc_at(5, '08:45'));
    sc_ws_react($v['maya'], $m, '👀');
    sc_ws_react($admin, $m, '👍');
    sc_ws_poll($v['priya'], $c_general, 'Team lunch on Friday: where?', array('The noodle bar', 'Fish by the harbour', 'Order in and eat on the terrace'),
        array(array($v['maya'], 1), array($v['daniel'], 1), array($v['lucas'], 0), array($admin, 2)), sc_at(1, '11:20'));
    sc_ws_post($v['sofia'], $c_general, sc_user_tag($me) . " the form submissions from the weekend are answered. One of them wants a quote for 40 planners, I moved it to " . sc_record_tag('channel', $c_orders['id']) . ".", sc_at(0, '09:14'));

    // spring-launch
    $tasks = array();

    sc_ws_post($admin, $c_launch, "Kick-off. Twelve products, launch on **" . $launch_day . "**. " . sc_user_tag($p['daniel']) . " photos, " . sc_user_tag($p['priya']) . " texts, " . sc_user_tag($p['maya']) . " prices. The product list is on the summary tab.", sc_at(13, '09:20'));
    sc_ws_post($v['maya'], $c_launch, "Prices: I will base them on last spring plus 6%. Two of last year's items stay where they are — " . $pr(0) . " and " . $pr(1) . " — the demand was fine.", sc_at(13, '10:02'));
    $m = sc_ws_post($v['daniel'], $c_launch, "The studio is free on Thursday and Friday. I need the samples there by Wednesday evening — " . sc_user_tag($p['lucas']) . " can you bring them?", sc_at(12, '15:40'));
    $reply = sc_ws_post($v['lucas'], $c_launch, "Yes, Wednesday 16:00. Two boxes, I will add the packaging samples too.", sc_at(12, '15:52'), array('parent_id' => $m));
    sc_ws_react($v['daniel'], $reply, '🙏');
    $supplier = sc_ws_task($v['daniel'], array('title' => 'Choose the packaging supplier', 'status' => 'todo', 'priority' => 'high', 'due_date' => sc_day(-7), 'estimate_minutes' => 90, 'department_id' => $dept['Design'], 'channel_id' => $c_launch['id'], 'assignees' => array($p['daniel'], $p['lucas'])), sc_at(12, '16:00'));
    sc_ws_post($v['maya'], $c_launch, "Packaging will be recycled card, not white board. It costs less and it suits the season.", sc_at(9, '11:05'), array('kind' => 'decision'));
    sc_ws_task_finish($v['daniel'], $supplier, 'done', sc_at(9, '12:00'));
    sc_ws_poll($v['daniel'], $c_launch, 'Which day for the photo shoot?', array('Wednesday', 'Thursday', 'Friday'),
        array(array($admin, 1), array($v['maya'], 1), array($v['lucas'], 1), array($v['priya'], 2)), sc_at(8, '09:30'), true);
    sc_ws_post($admin, $c_launch, "Photo shoot on " . $shoot_day . ", in the studio, from 09:00. " . sc_user_tag($p['daniel']) . " leads, " . sc_user_tag($p['lucas']) . " brings the samples the day before.", sc_at(8, '14:15'), array('kind' => 'decision'));
    $tasks['photos'] = sc_ws_task($admin, array('title' => 'Edit the spring collection photos', 'description' => "Colour and crop; the lamp and the throws first. The schedule is pinned in " . sc_record_tag('channel', $c_launch['id']) . ".", 'status' => 'doing', 'priority' => 'high', 'start_date' => sc_day(-2), 'due_date' => sc_workday(2), 'estimate_minutes' => 900, 'department_id' => $dept['Design'], 'channel_id' => $c_launch['id'], 'assignees' => array($p['daniel']), 'refs' => array($pr(0), $pr(1))), sc_at(8, '14:20'));
    $tasks['texts'] = sc_ws_task($admin, array('title' => 'Write descriptions for the twelve new products', 'description' => "Tone: warm, short, no superlatives. Six are drafted in the shared note.", 'status' => 'doing', 'priority' => 'normal', 'start_date' => sc_day(-4), 'due_date' => sc_workday(6), 'estimate_minutes' => 360, 'department_id' => $dept['Marketing'], 'channel_id' => $c_launch['id'], 'assignees' => array($p['priya'])), sc_at(8, '14:22'));
    $schedule = sc_ws_post($v['daniel'], $c_launch,
        "::: Photo shoot schedule\n"
        . "| Time | Product | Set | Who |\n|---|---|---|---|\n"
        . "| 09:00 | Linen throws (3 colours) | Sofa, daylight | " . sc_user_tag($p['daniel']) . " |\n"
        . "| 10:30 | Ceramic pour-over set | Table, top view | " . sc_user_tag($p['daniel']) . " |\n"
        . "| 12:00 | Recycled packaging | White table | " . sc_user_tag($p['lucas']) . " |\n"
        . "| 14:00 | Oak desk lamp | Desk, warm light | " . sc_user_tag($p['daniel']) . " |\n"
        . "| 15:30 | Candle trio | Shelf, dusk | " . sc_user_tag($p['daniel']) . " |",
        sc_at(7, '10:10'));
    sc_ws_react($admin, $schedule, '👍');
    sc_ws_react($v['maya'], $schedule, '👍');
    sc_ws_react($v['priya'], $schedule, '🎉');

    if (function_exists('ws_channel_pin_message') && $schedule) {
        $since = sc_ws_last_message_id();
        ws_channel_pin_message($admin, $c_launch, $schedule);
        sc_ws_settle($since, sc_at(7, '10:14'));
    }

    sc_ws_post($v['priya'], $c_launch,
        "::: Price sheet (draft)\n"
        . "| Product | Cost | Margin | Price |\n|---|---|---|---|\n"
        . "| Linen throw | 32 | 50% | =ROUND(B2/(1-C2);0) |\n"
        . "| Pour-over set | 21 | 55% | =ROUND(B3/(1-C3);0) |\n"
        . "| Oak desk lamp | 40 | 55% | =ROUND(B4/(1-C4);0) |\n"
        . "| Candle trio | 12 | 60% | =ROUND(B5/(1-C5);0) |\n"
        . "| **Total** | =SUM(B2:B5) | | =SUM(D2:D5) |\n\n"
        . "The formulas do the rounding; change a margin and the price follows. " . sc_user_tag($p['maya']) . " have a look before I put them in the shop.",
        sc_at(4, '11:45'));
    sc_ws_post($v['maya'], $c_launch, "Looks right. The candle trio can go to 60%: it is a gift, nobody compares it.", sc_at(4, '13:20'));
    sc_ws_post($admin, $c_launch, "Launch checklist, tick as you go:\n- [x] Product list agreed\n- [x] Packaging decided\n- [x] Photo shoot\n- [ ] Photos edited and uploaded\n- [ ] Descriptions written\n- [ ] Prices in the shop\n- [ ] Newsletter draft\n- [ ] Homepage hero", sc_at(4, '16:30'));
    $tasks['quote'] = sc_ws_task($v['maya'], array('title' => 'Confirm the packaging quote with Fieldnote Press', 'description' => "The guest room with Theo Marsh is open; he sends the final price.", 'status' => 'todo', 'priority' => 'high', 'due_date' => sc_workday(2), 'estimate_minutes' => 45, 'department_id' => $dept['Sales'], 'channel_id' => $c_launch['id'], 'assignees' => array($p['maya'])), sc_at(2, '12:00'));
    sc_ws_post($v['daniel'], $c_launch, "The first batch of edited photos is on the channel's Files tab, folder *spring*. Throws and the pour-over set are done; the lamp tomorrow.", sc_at(1, '17:48'));
    $tasks['ask'] = sc_ws_post($v['priya'], $c_launch, sc_user_tag($me) . " the descriptions for the first six are in my notes, shared with you. Could you check the tone before I paste them into the products?", sc_at(0, '08:52'));

    // orders-desk
    sc_ws_post($v['maya'], $c_orders, "This channel is for orders that need a person: a delay, a change of address, a customer who called. Tag the order, so the conversation shows on the order screen too.", sc_at(12, '10:45'));
    sc_ws_post($v['maya'], $c_orders, "Orders over $400 get a courtesy call before they ship. Sales makes the call, operations waits for the OK.", sc_at(8, '10:50'), array('kind' => 'decision'));
    sc_ws_post($v['sofia'], $c_orders, "The customer of " . $o(0) . " wrote: she wants the second tote in olive instead of sand. Stock says three left. " . sc_user_tag($p['lucas']) . " can you swap before it is packed?", sc_at(2, '10:05'));
    $m = sc_ws_post($v['lucas'], $c_orders, "Swapped and repacked. The label is reprinted, it goes out with today's collection.", sc_at(2, '11:30'));
    sc_ws_react($v['sofia'], $m, '✅');
    $tasks['call'] = sc_ws_task($v['maya'], array('title' => 'Courtesy call for the large order', 'description' => "Over $400: call before it ships. " . $o(1), 'status' => 'todo', 'priority' => 'urgent', 'due_date' => sc_day(-1), 'estimate_minutes' => 30, 'department_id' => $dept['Sales'], 'channel_id' => $c_orders['id'], 'assignees' => array($p['maya']), 'refs' => array($o(1))), sc_at(2, '15:15'));
    sc_ws_post($v['maya'], $c_orders, $o(1) . " is over $400: the courtesy call is on my list for tomorrow morning. " . $o(2) . " asked for an invoice in a company name, I am sending it to accounting.", sc_at(1, '15:12'));
    $tasks['refund_ask'] = sc_ws_post($v['sofia'], $c_orders, sc_user_tag($me) . " " . $o(3) . " was paid twice by mistake. Refund from the order screen, or do you want to keep it as store credit?", sc_at(0, '09:40'));

    // website-refresh
    sc_ws_post($admin, $c_site, "Two things for the season: a new homepage hero with the spring visual, and a shop page that shows the collection on one screen. Both in the visual page editor, on the design we have.", sc_at(11, '14:10'));
    sc_ws_post($admin, $c_site, "The homepage hero switches to the spring visual on " . $hero_day . ", before the launch, so the newsletter can link to it.", sc_at(7, '09:20'), array('kind' => 'decision'));
    $tasks['brief'] = sc_ws_task($admin, array('title' => 'Prepare the launch campaign brief', 'description' => "A newsletter series and two offers. Draft in " . sc_record_tag('channel', $c_site['id']) . ".", 'status' => 'todo', 'priority' => 'normal', 'start_date' => sc_workday(5), 'due_date' => sc_workday(9), 'estimate_minutes' => 600, 'department_id' => $dept['Marketing'], 'channel_id' => $c_site['id'], 'assignees' => array($p['priya'])), sc_at(3, '11:00'));
    sc_ws_post($v['daniel'], $c_site, "The hero draft is on the design's *spring* page. I used the catalogue widget bound to the new product group, so the cards fill themselves when the products are published.", sc_at(3, '16:05'));
    $tasks['hero'] = sc_ws_task($admin, array('title' => 'Homepage hero: spring visual and copy', 'description' => "Visual from the shoot, copy from " . sc_user_tag($p['priya']) . ". Publish on " . $hero_day . ".", 'status' => 'todo', 'priority' => 'normal', 'start_date' => sc_workday(6), 'due_date' => sc_workday(9), 'estimate_minutes' => 180, 'department_id' => $dept['Design'], 'channel_id' => $c_site['id'], 'assignees' => array($p['daniel'], $me)), sc_at(3, '16:10'));
    $m = sc_ws_post($v['priya'], $c_site, "Copy for the hero: **Lighter days ahead.** Subtitle: *Linen, oak and clay for the rooms you live in.* Short enough for the phone.", sc_at(1, '10:15'));
    sc_ws_react($admin, $m, '👍');
    sc_ws_react($v['daniel'], $m, '🔥');

    // lumen-books, the customer's channel
    sc_ws_post($v['maya'], $c_lumen, "Lumen Books: six shops, they buy notebooks and planners twice a year. The contact is Nora in purchasing; accounts is a different person.", sc_at(9, '11:25'));
    sc_ws_post($v['maya'], $c_lumen, "Accounts contact at Lumen: Callum, extension 204. Invoices go to the accounts mailbox, never to the shops.", sc_at(9, '11:27'), array('kind' => 'note'));
    sc_ws_post($v['maya'], $c_lumen, "Lumen is invoiced monthly, on the 1st, one invoice for all deliveries of the month. Payment term 30 days.", sc_at(6, '15:40'), array('kind' => 'decision'));
    sc_ws_post($v['lucas'], $c_lumen, "The December delivery went out today: 240 notebooks, 120 planners. The delivery note is linked to their account.", sc_at(1, '14:22'));
    sc_ws_post($v['maya'], $c_lumen, sc_user_tag($me) . " they asked whether we can print their logo on the planner cover for the next batch. I said we would answer by Friday. Can design do it?", sc_at(0, '10:03'));

    // Tasks outside a channel
    $tasks['restock'] = sc_ws_task($v['lucas'], array('title' => 'Restock packaging (minimum 500 boxes)', 'description' => "Supplier: Fieldnote Press. The last batch took four days.", 'status' => 'todo', 'priority' => 'high', 'due_date' => sc_workday(2), 'estimate_minutes' => 60, 'department_id' => $dept['Operations'], 'channel_id' => 0, 'assignees' => array($p['lucas'])), sc_at(5, '09:10'));
    $tasks['cutoff'] = sc_ws_task($v['sofia'], array('title' => 'Update the collection time on the shipping page', 'description' => "15:00 from this week.", 'status' => 'doing', 'priority' => 'normal', 'due_date' => sc_workday(1), 'estimate_minutes' => 120, 'department_id' => $dept['Sales'], 'channel_id' => 0, 'assignees' => array($p['sofia'])), sc_at(5, '09:00'));
    $tasks['coupon'] = sc_ws_task($admin, array('title' => 'Fix the coupon message at checkout', 'description' => "It says 'invalid' for a valid code when the cart is under the minimum. It should name the minimum.", 'status' => 'waiting', 'priority' => 'high', 'due_date' => sc_workday(1), 'estimate_minutes' => 90, 'department_id' => $dept['Design'], 'channel_id' => 0, 'assignees' => array($me)), sc_at(6, '17:30'));
    $tasks['accounts'] = sc_ws_task($v['maya'], array('title' => 'Send the accountant pack for November', 'description' => "Lock the period after sending.", 'status' => 'todo', 'priority' => 'normal', 'due_date' => sc_workday(5), 'estimate_minutes' => 60, 'department_id' => $dept['Sales'], 'channel_id' => 0, 'assignees' => array($p['maya'])), sc_at(1, '09:05'));
    $tasks['count'] = sc_ws_task($v['lucas'], array('title' => 'Stock count before the launch stock arrives', 'description' => "A full count of the back room.", 'status' => 'todo', 'priority' => 'high', 'start_date' => sc_workday(5), 'due_date' => sc_workday(7), 'estimate_minutes' => 1200, 'department_id' => $dept['Operations'], 'channel_id' => 0, 'assignees' => array($p['lucas'])), sc_at(1, '09:30'));
    $tasks['logo'] = sc_ws_task($admin, array('title' => 'Logo on the planner cover for Lumen: is it feasible?', 'description' => "Answer by Friday. " . sc_record_tag('channel', $c_lumen['id']), 'status' => 'todo', 'priority' => 'normal', 'due_date' => sc_workday(2), 'estimate_minutes' => 60, 'department_id' => $dept['Design'], 'channel_id' => 0, 'assignees' => array($me, $p['daniel'])), sc_at(0, '10:10'));
    $tasks['quotes'] = sc_ws_task($v['sofia'], array('title' => 'Answer the three quote requests from the weekend', 'description' => "Two want 40 planners, one asks about company gifts.", 'status' => 'doing', 'priority' => 'high', 'due_date' => sc_day(0), 'estimate_minutes' => 180, 'department_id' => $dept['Sales'], 'channel_id' => 0, 'assignees' => array($p['sofia'])), sc_at(0, '08:40'));
    $tasks['offer'] = sc_ws_task($v['maya'], array('title' => "Prepare Lumen Books' spring offer", 'description' => "Notebooks and planners, with the logo cover if design says yes.", 'status' => 'todo', 'priority' => 'normal', 'due_date' => sc_workday(3), 'estimate_minutes' => 240, 'department_id' => $dept['Sales'], 'channel_id' => 0, 'assignees' => array($p['maya'])), sc_at(1, '16:00'));
    $tasks['receive'] = sc_ws_task($v['lucas'], array('title' => 'Receive the launch stock (two pallets)', 'description' => "Count, shelve, update the stock.", 'status' => 'todo', 'priority' => 'normal', 'due_date' => sc_workday(8), 'estimate_minutes' => 360, 'department_id' => $dept['Operations'], 'channel_id' => 0, 'assignees' => array($p['lucas'])), sc_at(1, '11:00'));
    $tasks['review'] = sc_ws_task($v['daniel'], array('title' => 'Review the checkout on a phone', 'description' => "Three steps, one thumb. Note what gets in the way.", 'status' => 'todo', 'priority' => 'normal', 'due_date' => sc_day(0), 'estimate_minutes' => 90, 'department_id' => $dept['Design'], 'channel_id' => 0, 'assignees' => array($me)), sc_at(1, '09:40'));
    $tasks['letter'] = sc_ws_task($v['priya'], array('title' => 'Approve the December letter', 'description' => "The draft is in the campaign screen; it goes out on Tuesday morning.", 'status' => 'todo', 'priority' => 'high', 'due_date' => sc_workday(1), 'estimate_minutes' => 30, 'department_id' => $dept['Marketing'], 'channel_id' => 0, 'assignees' => array($me)), sc_at(0, '09:20'));

    // Finished ones
    $done = sc_ws_task($v['sofia'], array('title' => 'Reply to the open form submissions', 'status' => 'todo', 'priority' => 'normal', 'due_date' => sc_day(-4), 'estimate_minutes' => 60, 'department_id' => $dept['Sales'], 'channel_id' => 0, 'assignees' => array($p['sofia'])), sc_at(6, '09:00'));
    sc_ws_task_finish($v['sofia'], $done, 'done', sc_at(4, '11:10'));
    $done = sc_ws_task($admin, array('title' => 'Set up the abandoned-cart e-mail', 'status' => 'todo', 'priority' => 'normal', 'due_date' => sc_day(-5), 'estimate_minutes' => 120, 'department_id' => $dept['Marketing'], 'channel_id' => 0, 'assignees' => array($me)), sc_at(9, '10:00'));
    sc_ws_task_finish($admin, $done, 'done', sc_at(5, '16:45'));
    $done = sc_ws_task($v['lucas'], array('title' => 'Print the new return labels', 'status' => 'todo', 'priority' => 'low', 'due_date' => sc_day(-2), 'estimate_minutes' => 45, 'department_id' => $dept['Operations'], 'channel_id' => 0, 'assignees' => array($p['lucas'])), sc_at(4, '10:00'));
    sc_ws_task_finish($v['lucas'], $done, 'done', sc_at(2, '15:20'));

    // Plan items
    sc_ws_plan($admin, array('id' => 0, 'kind' => 'leave', 'scope' => 'people', 'people' => array($p['priya']), 'title' => 'Leave', 'start' => sc_workday(4), 'end' => sc_day(5), 'all_day' => 1));
    sc_ws_plan($admin, array('id' => 0, 'kind' => 'meeting', 'scope' => 'company', 'title' => 'Weekly planning', 'start' => sc_workday(1), 'end' => sc_workday(1), 'start_time' => '10:00', 'end_time' => '11:00', 'all_day' => 0));
    sc_ws_plan($v['maya'], array('id' => 0, 'kind' => 'visit', 'scope' => 'people', 'people' => array($p['maya']), 'title' => 'Lumen Books: showroom visit', 'start' => sc_workday(2), 'end' => sc_workday(2), 'start_time' => '14:00', 'end_time' => '16:30', 'all_day' => 0));
    sc_ws_plan($admin, array('id' => 0, 'kind' => 'meeting', 'scope' => 'department', 'department_id' => $dept['Design'], 'title' => 'Launch review', 'start' => sc_workday(6), 'end' => sc_workday(6), 'start_time' => '15:00', 'end_time' => '16:00', 'all_day' => 0));
    sc_ws_plan($admin, array('id' => 0, 'kind' => 'holiday', 'scope' => 'company', 'title' => 'New Year\'s Day', 'start' => (date('Y') + 1) . '-01-01', 'end' => (date('Y') + 1) . '-01-01', 'all_day' => 1));

    // Notes
    $note_ids = array();

    if (function_exists('ws_notes_ready') && ws_notes_ready()) {
        $made = ws_note_save($v['priya'], array('note_id' => 0, 'title' => 'Spring descriptions: the first six', 'pinned' => 0, 'body' =>
            "Tone: warm, short, no superlatives.\n\n"
            . "**Linen throw** — Stonewashed linen, 130 × 180. Softer with every wash; the colour stays.\n\n"
            . "**Pour-over set** — A dripper, a carafe and two cups, thrown by hand. No two rims alike.\n\n"
            . "**Oak desk lamp** — Solid oak, a linen shade, a dimmer on the cord.\n\n"
            . "**Candle trio** — Three soy candles: fig, cedar, black tea. Forty hours each.\n\n"
            . "- [x] Throw\n- [x] Pour-over set\n- [x] Lamp\n- [ ] Candles: check the burn time with the supplier\n- [ ] Two more"));

        if (!empty($made['ok'])) {
            ws_note_share_people($v['priya'], ws_note((int) $made['note_id']), array($me), true);
            sc_sql("UPDATE ws_notes SET created_at = " . sc_at(1, '17:00') . ", updated_at = " . sc_at(0, '08:50') . " WHERE id = " . (int) $made['note_id']);
            $note_ids['texts'] = (int) $made['note_id'];
        }

        $made = ws_note_save($admin, array('note_id' => 0, 'title' => 'Launch budget', 'pinned' => 1, 'body' =>
            "What the spring launch costs, before the newsletter goes out.\n\n"
            . "```calc\nPhotos = 1800\nPackaging = 12 * 140\nNewsletter = 350\nAds = 2400\nTotal = Photos + Packaging + Newsletter + Ads\nPer product = ROUND(Total / 12; 0)\n```\n\n"
            . "Ads can move a month if the organic reach holds."));

        if (!empty($made['ok'])) {
            sc_sql("UPDATE ws_notes SET created_at = " . sc_at(6, '18:10') . ", updated_at = " . sc_at(2, '09:30') . " WHERE id = " . (int) $made['note_id']);
            $note_ids['budget'] = (int) $made['note_id'];
        }

        $made = ws_note_save($admin, array('note_id' => 0, 'title' => 'Questions for the year-end review', 'pinned' => 0, 'body' =>
            "- What sold that we did not expect?\n- Which country grew fastest, and did shipping keep up?\n- One thing to stop doing next year\n\n"
            . "> The best month was the one where we shipped the least new things."));

        if (!empty($made['ok'])) {
            sc_sql("UPDATE ws_notes SET created_at = " . sc_at(3, '19:20') . ", updated_at = " . sc_at(1, '21:05') . " WHERE id = " . (int) $made['note_id']);
            $note_ids['review'] = (int) $made['note_id'];
        }
    }

    // A guest room with a supplier
    if (function_exists('ws_guests_ready') && ws_guests_ready()) {
        $made = ws_guest_start($admin, array('guest_name' => 'Theo Marsh', 'topic' => 'Packaging quote', 'mode' => 'timed', 'duration' => 604800, 'members' => array($p['maya'])));

        if (!empty($made['ok'])) {
            $room = ws_channel((int) $made['channel_id']);
            $guest = ws_guest_for_channel($room['id']);

            sc_sql("UPDATE ws_channels SET created_at = " . sc_at(3, '10:30') . " WHERE id = " . (int) $room['id']);
            sc_sql("UPDATE ws_messages SET created_at = " . sc_at(3, '10:30') . " WHERE channel_id = " . (int) $room['id']);
            sc_ws_post($admin, $room, "Hello Theo, thanks for joining. We need 500 boxes in recycled card, 22 × 16 × 8 cm, one-colour print on the lid. Delivery in three weeks: is that possible?", sc_at(3, '10:32'));

            if ($guest) {
                $lines = array(
                    array(sc_at(3, '11:15'), "Hello! Yes, 500 pieces in three weeks is fine. One-colour print: $0.84 a box, the plate costs $60 once. Do you want a sample first?"),
                    array(sc_at(1, '09:05'), "The sample went out yesterday with the courier. Final price for 500 pieces with print: **$480** plus tax, delivery included."),
                );

                foreach ($lines as $line) {
                    $id = sc_insert('ws_messages', array('channel_id' => (int) $room['id'], 'parent_id' => 0, 'sender_kind' => 'guest', 'sender_id' => (int) $guest['id'], 'kind' => 'message', 'body' => $line[1], 'created_at' => $line[0]));

                    sc_sql("UPDATE ws_channels SET last_message_id = " . $id . ", last_message_at = " . $line[0] . " WHERE id = " . (int) $room['id']);
                }

                sc_sql("UPDATE ws_guests SET last_seen_at = " . sc_at(1, '09:05') . " WHERE id = " . (int) $guest['id']);
            }

            sc_ws_post($v['maya'], $room, "Thank you Theo, the sample arrived this morning and it looks good. We will confirm the order by Friday.", sc_at(0, '10:20'));
        } else {
            sc_say('  ! guest room refused: ' . $made['error']);
        }
    }

    if (function_exists('ws_channel_membership_forget')) {
        ws_channel_membership_forget();
    }

    // What is left at the minute the seed ran follows its message or task,
    // so no screen shows that minute. Only rows made in this run are moved.
    sc_ws_settle($first_message, sc_at(0, '08:30'));
    sc_ws_in_order($first_message);
    sc_ws_backdate($first_message, $first_channel, $first_task);

    sc_state_set('ws', array(
        'channels' => array('general' => (int) $c_general['id'], 'launch' => (int) $c_launch['id'], 'orders' => (int) $c_orders['id'], 'site' => (int) $c_site['id'], 'lumen' => (int) $c_lumen['id']),
        'tasks'    => $tasks,
        'dept'     => $dept,
        'notes'    => $note_ids,
    ));

    sc_say('  5 channels, ' . count($tasks) . ' open tasks, plan items, ' . count($note_ids) . ' notes, a guest room');

    return true;
}

/**
 * A channel reads in the order its messages were written: a message dated
 * before the one above it is moved to a few minutes after it, in every
 * channel that got a message after $message_id.
 *
 * @param int $message_id
 * @return void
 */
function sc_ws_in_order($message_id)
{
    $channels = (array) db_values("SELECT DISTINCT channel_id FROM ws_messages WHERE id > " . (int) $message_id);

    foreach ($channels as $channel_id) {
        $last = 0;

        foreach ((array) db_items("SELECT id, created_at FROM ws_messages WHERE channel_id = " . (int) $channel_id . " ORDER BY id") as $row) {
            $time = (int) $row['created_at'];

            if (((int) $row['id'] > (int) $message_id) && ($time < $last)) {
                $time = $last + sc_rand(180, 900);
                sc_sql("UPDATE ws_messages SET created_at = " . $time . ", marked_at = IF(marked_at > 0, " . $time . ", 0) WHERE id = " . (int) $row['id']);
            }

            $last = max($last, $time);
        }
    }
}

/**
 * Moves the side records of the messages, channels and tasks made after
 * the given ids back to the time of the row they belong to.
 *
 * @param int $message_id
 * @param int $channel_id
 * @param int $task_id
 * @return void
 */
function sc_ws_backdate($message_id, $channel_id, $task_id)
{
    $m = " (m.id > " . (int) $message_id . ")";

    sc_sql("UPDATE ws_channels c SET c.last_message_at = (SELECT COALESCE(MAX(x.created_at), c.created_at) FROM ws_messages x WHERE x.channel_id = c.id) WHERE c.id IN (SELECT DISTINCT channel_id FROM (SELECT channel_id FROM ws_messages WHERE id > " . (int) $message_id . ") seeded)");
    sc_sql("UPDATE ws_channel_members cm JOIN ws_channels c ON c.id = cm.channel_id SET cm.joined_at = c.created_at + 60 WHERE c.id > " . (int) $channel_id);
    sc_sql("UPDATE ws_polls p JOIN ws_messages m ON m.id = p.message_id SET p.created_at = m.created_at, p.closed_at = IF(p.closed_at > 0, m.created_at + 16080, 0) WHERE" . $m);
    sc_sql("UPDATE ws_poll_votes pv JOIN ws_polls p ON p.id = pv.poll_id JOIN ws_messages m ON m.id = p.message_id SET pv.created_at = p.created_at + 900 WHERE" . $m);
    sc_sql("UPDATE ws_reactions r JOIN ws_messages m ON m.id = r.message_id SET r.created_at = m.created_at + 300 WHERE" . $m);
    sc_sql("UPDATE ws_refs r JOIN ws_messages m ON (m.id = r.source_id) AND (r.source_type = 'message') SET r.created_at = m.created_at WHERE" . $m);
    sc_sql("UPDATE ws_refs r JOIN ws_tasks t ON (t.id = r.source_id) AND (r.source_type = 'task') SET r.created_at = t.created_at WHERE t.id > " . (int) $task_id);
    sc_sql("UPDATE ws_task_assignees a JOIN ws_tasks t ON t.id = a.task_id SET a.assigned_at = t.created_at WHERE t.id > " . (int) $task_id);
    sc_sql("UPDATE ws_guests g JOIN ws_channels c ON c.id = g.channel_id SET g.created_at = c.created_at WHERE c.id > " . (int) $channel_id);
    sc_sql("UPDATE ws_inbox i JOIN ws_messages m ON m.id = i.message_id SET i.created_at = m.created_at WHERE (i.message_id > 0) AND" . $m);
    sc_sql("UPDATE ws_inbox i JOIN ws_tasks t ON t.id = i.task_id SET i.created_at = t.created_at WHERE (i.task_id > 0) AND (i.message_id = 0) AND (t.id > " . (int) $task_id . ")");
}
