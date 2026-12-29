<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - flow templates that take more than one way: a ladder of
 * messages a customer steps off by ordering, a product launch, a new
 * colleague's first week, an assistant's daily job somebody approves, the
 * shop's weekly round, and the smaller ones on an event of the shop, the
 * quotes, the applications, the volunteers, the calendar and the courses.
 * ws_flow_templates_specs() joins them to its own; each is laid out, worded
 * and checked as they are.
 *
 * What a customer reads is in functions of its own, so that every shipped
 * language pack is held to it (tests/customer_mails_every_pack_test.php).
 * An e-mail or an SMS that sells carries the marketing purpose: the box
 * asks the person's consent as it runs and sends nothing without it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Days before a date within which its box may wait for it in one go: under the 90 of a delay box. */
define('WS_FLOW_WAYS_NEAR_DAYS', 85);

/** Days a run rests before it looks again at a date further ahead. */
define('WS_FLOW_WAYS_REST_DAYS', 30);

/** Records of each kind the weekly round lists: as many as boxes in loops may open tasks in one run. */
define('WS_FLOW_WAYS_ROUND_MAX', 20);

/**
 * What these templates need to know of the person and the site.
 *
 * @param array $viewer
 * @param array $lists  no_order, groups, reads, sms, assist: what the canvas
 *                      already read (ws_flow_js_config()), so nothing is
 *                      read twice
 * @return array no_order (may start on customers who stopped ordering),
 *               hand_groups (a contact group they may add people to), sms
 *               (a marketing SMS can leave), products (may read products),
 *               round (may read all the weekly round gathers), assist (null while the person may not build the box, else
 *               lack, assistant)
 */
function ws_flow_templates_ways_fill($viewer, $lists = array())
{
    $no_order = $lists['no_order'] ?? (function_exists('ws_flow_no_order_refusal') && (ws_flow_no_order_refusal($viewer) === ''));
    $groups = $lists['groups'] ?? (function_exists('ws_step_contact_group_choices') ? ws_step_contact_group_choices($viewer) : array());
    $reads = array_column($lists['reads'] ?? (function_exists('ws_flow_record_get_kinds') ? ws_flow_record_get_kinds($viewer) : array()), 'kind');

    return array(
        'no_order'    => !empty($no_order),
        'hand_groups' => !empty($groups),
        'sms'         => ($lists['sms'] ?? (function_exists('pg_sms_ready') && pg_sms_ready())) && pg_sms_marketing_identity_filled(pg_sms_marketing_settings()),
        'products'    => in_array('product', $reads, true),
        'round'       => !array_diff(array('erp_invoice', 'product', 'form'), $reads),
        'assist'      => ws_flow_templates_ways_assist_fill($viewer, $lists['assist'] ?? null),
    );
}

/**
 * Whether the person may be offered the assistant's daily job, and what the
 * site still lacks for it.
 *
 * @param array            $viewer
 * @param array|false|null $form ws_step_assist_form() of the person, when at hand
 * @return array|null null while they may not build the box; else lack (''
 *                    or a code of ws_flow_template_unusable_reason()),
 *                    assistant (its key)
 */
function ws_flow_templates_ways_assist_fill($viewer, $form = null)
{
    if (!function_exists('ws_step_assist_normalize') || !function_exists('ws_assist_ready') || !ws_assist_site_builder($viewer)) {
        return null;
    }

    if (!ws_assist_ready()) {
        return array('lack' => 'update', 'assistant' => '');
    }

    $site = ws_assist_site_settings();
    $assistant = '';

    foreach ((is_array($form) ? $form['assistants'] : ws_step_assist_assistants($viewer)) as $item) {
        if (((string) $item['off'] === '') && (($assistant === '') || ($item['key'] === 'ai'))) {
            $assistant = (string) $item['key'];
        }
    }

    $lack = empty($site['on']) ? 'assist' : (($assistant === '') ? 'ai' : (((string) $site['ceiling'] === 'read') ? 'assist_level' : ''));

    return array('lack' => $lack, 'assistant' => $assistant);
}

/**
 * The e-mails and the SMS of the win-back ladder. Each {{…}} is filled for
 * the customer as the box runs.
 *
 * @return array first_subject, first, sms, second_subject, second
 */
function ws_flow_ways_winback_words()
{
    return array(
        'first_subject'  => lang('We have not seen you for a while'),
        'first'          => lang('Hello,') . "\n\n" . lang('It has been a while since your last order. We would be glad to see you again. If something was not right last time, just answer this e-mail and tell us.'),
        'sms'            => lang('Hello, it has been a while since your last order with us. We would be glad to see you again.'),
        'second_subject' => lang('Can we help you find something?'),
        'second'         => lang('Hello,') . "\n\n" . lang('We wrote to you last week. If you are looking for something and could not find it, answer this e-mail and we will help you.'),
    );
}

/**
 * The e-mails about a requested return, holding what the person who decided
 * wrote.
 *
 * @return array yes_subject, yes, no_subject, no
 */
function ws_flow_ways_return_words()
{
    return array(
        'yes_subject' => lang('Your return is accepted'),
        'yes'         => lang('Hello,') . "\n\n" . lang('We accept the return you asked for from your order {{trigger.order_number}}. What to do next:') . "\n\n" . '{{node.ask.answer}}',
        'no_subject'  => lang('About the return you asked for'),
        'no'          => lang('Hello,') . "\n\n" . lang('We cannot accept the return you asked for from your order {{trigger.order_number}}.') . "\n\n"
            . lang('{{node.ask.answer|If you would like to know why, answer this e-mail.}}'),
    );
}

/**
 * The e-mail to a customer whose wish to change a quote is refused, holding
 * what the person who decided wrote.
 *
 * @return array subject, body
 */
function ws_flow_ways_quote_words()
{
    return array(
        'subject' => lang('About our quote {{trigger.number}}'),
        'body'    => lang('Hello,') . "\n\n" . lang('Thank you for writing to us about our quote {{trigger.number}}. We cannot make the change you asked for; the quote stays as we sent it.') . "\n\n"
            . lang('{{node.ask.answer|If you would like to know why, answer this e-mail.}}'),
    );
}

/**
 * The value boxes that make a list of names, as an End box gathers it
 * (["A","B"]), readable in a sentence: A, B. An empty list gives nothing,
 * so the text reading it writes its fallback. Pure.
 *
 * @param string $id   what the boxes' ids start with; the last is $id
 * @param string $from the End box
 * @param bool $titles whether a name may hold a quotation mark (24" screen),
 *                     which the list keeps behind a backslash
 * @return array[] boxes by id
 */
function ws_flow_ways_named($id, $from, $titles = false)
{
    $value = function ($config) {
        return array('kind' => 'value', 'config' => $config);
    };

    $list = $titles ? $id . '_marks.value' : $from . '.list';

    return ($titles ? array($id . '_marks' => $value(array('rule' => 'replace', 'a' => '{{node.' . $from . '.list}}', 'b' => '\\"', 'c' => '”'))) : array()) + array(
        $id . '_open'  => $value(array('rule' => 'split', 'a' => '{{node.' . $list . '}}', 'b' => '["', 'c' => '2')),
        $id . '_close' => $value(array('rule' => 'split', 'a' => '{{node.' . $id . '_open.value}}', 'b' => '"]', 'c' => '1')),
        // A space at an end of a setting is trimmed: it goes in between the
        // quotes, which the last box takes out.
        $id . '_apart' => $value(array('rule' => 'replace', 'a' => '{{node.' . $id . '_close.value}}', 'b' => '","', 'c' => '", "')),
        $id            => $value(array('rule' => 'replace', 'a' => '{{node.' . $id . '_apart.value}}', 'b' => '"', 'c' => '')),
    );
}

/**
 * The e-mail to somebody whose application scored under the bar. It decides
 * nothing: the decision is the programme's own.
 *
 * @return array subject, body
 */
function ws_flow_ways_application_words()
{
    return array(
        'subject' => lang('Thank you for your application'),
        'body'    => lang('Hello,') . "\n\n" . lang('Thank you for applying to {{trigger.program_name}}. We have read your application ({{trigger.reference_code}}) with care and will write to you when the results are decided.'),
    );
}

/**
 * The e-mail the day before a reserved event.
 *
 * @return array subject, body
 */
function ws_flow_ways_event_words()
{
    return array(
        'subject' => lang('Tomorrow: {{record_title}}'),
        'body'    => lang('Hello,') . "\n\n" . lang('This is a reminder of {{record_title}}. It starts on {{trigger.start_at}}. Your reservation is in your order {{trigger.order_number}}; please have it with you. We look forward to seeing you.'),
    );
}

/**
 * The e-mail a week before store credit ends. The credit may be spent by
 * then, or its end moved, so it names neither amount nor date.
 *
 * @return array subject, body
 */
function ws_flow_ways_credit_words()
{
    return array(
        'subject' => lang('Your store credit ends soon'),
        'body'    => lang('Hello,') . "\n\n" . lang('The store credit we gave you ends in a week. If you still have some left, use it before then: it comes off your next order.'),
    );
}

/**
 * The two e-mails after a course. The second one speaks of another course,
 * so it goes only to those who agreed to such e-mails.
 *
 * @return array done_subject, done, next_subject, next
 */
function ws_flow_ways_course_words()
{
    return array(
        'done_subject' => lang('You finished {{trigger.name}}'),
        'done'         => lang('Hello,') . "\n\n" . lang('Congratulations, you finished {{trigger.name}}. If a question is left, answer this e-mail.'),
        'next_subject' => lang('Your next course'),
        'next'         => lang('Hello,') . "\n\n" . lang('You finished {{trigger.name}} a week ago. We have other courses that follow on from it. Would you like to go on?'),
    );
}

/**
 * The boxes and arrows that bring a run from $from to a delay box waiting
 * until some days before the date in $at, however far ahead it is: a delay
 * box waits at most 90 days and fails on a date further away, so the run
 * rests a month at a time and looks again. $at is a UTC moment as an event
 * writes it. The arrow back leaves from the box that looks, so that the way
 * out does too. Pure.
 *
 * @param string $from the box before, and the outcome it leaves on, as "id:on"
 * @param string $at   a {{trigger.*}} value
 * @param int    $days how many days before the date
 * @return array boxes, edges; the delay box is "until"
 */
function ws_flow_ways_until($from, $at, $days)
{
    list($before, $on) = explode(':', $from);
    $value = function ($config) {
        return array('kind' => 'value', 'config' => $config);
    };
    // Dates as numbers, 20270131, which a comparison can tell apart.
    $far = array('kind' => 'condition', 'config' => array('rule' => array('type' => 'value', 'ref' => '{{node.further.value}}', 'op' => 'eq', 'value' => '1')));

    return array(
        'boxes' => array(
            'far'     => $far,
            'day'     => $value(array('rule' => 'cut', 'a' => $at, 'b' => '10')),
            'date'    => $value(array('rule' => 'replace', 'a' => '{{node.day.value}}', 'b' => '-', 'c' => '')),
            'edge'    => $value(array('rule' => 'add_days', 'a' => '{{date}}', 'b' => (string) WS_FLOW_WAYS_NEAR_DAYS)),
            'limit'   => $value(array('rule' => 'replace', 'a' => '{{node.edge.value}}', 'b' => '-', 'c' => '')),
            'further' => $value(array('rule' => 'compare', 'a' => '{{node.date.value}}', 'op' => 'gt', 'b' => '{{node.limit.value}}')),
            'rest'    => array('kind' => 'delay', 'config' => array('amount' => WS_FLOW_WAYS_REST_DAYS, 'unit' => 'days')),
            'again'   => $far,
            'until'   => array('kind' => 'delay', 'config' => array('mode' => 'until', 'at' => $at, 'amount' => (int) $days, 'unit' => 'days', 'passed' => 'end')),
        ),
        'edges' => array(array($before, 'far', $on), array('far', 'rest', 'yes'), array('rest', 'again', 'done'), array('again', 'rest', 'yes', WS_FLOW_BACK_MAX),
            array('far', 'until', 'no'), array('again', 'until', 'no')),
    );
}

/**
 * The templates, as ws_flow_template_build() takes them. One that the site
 * cannot run carries `lack`, the code of what is missing; one the person has
 * no right for is left out. Pure but for the words.
 *
 * @param array $fill ws_flow_templates()'s; ways: ws_flow_templates_ways_fill()
 * @param array $days today, tomorrow, monday (YYYY-MM-DD)
 * @return array[]
 */
function ws_flow_templates_ways($fill, $days)
{
    $me = (int) ($fill['me'] ?? 0);
    $channel = (int) ($fill['channel'] ?? 0);
    $ways = (array) ($fill['ways'] ?? array());
    $store = !array_key_exists('store', (array) ($fill['modules'] ?? array())) || !empty($fill['modules']['store']);
    $out = array();

    $on = function ($event) {
        return array('kind' => 'event', 'config' => array('event' => $event, 'page_id' => 0, 'status' => '', 'channel_id' => 0));
    };
    $wait = function ($amount) {
        return array('kind' => 'delay', 'config' => array('amount' => $amount, 'unit' => 'days'));
    };
    $is = function ($ref, $op, $value) {
        return array('kind' => 'condition', 'config' => array('rule' => array('type' => 'value', 'ref' => $ref, 'op' => $op, 'value' => $value)));
    };
    // An e-mail to the person of the run's record.
    $mail = function ($subject, $body, $purpose = 'info') {
        return array('kind' => 'email', 'config' => array('to' => '', 'recipient' => 'record_person', 'purpose' => $purpose, 'page_id' => 0, 'subject' => $subject, 'body' => $body));
    };
    $record = '{{record}}' . "\n" . '{{record_link}}';
    // A task nobody waits for, and one the run waits for, $hours at most.
    $task = function ($title, $text, $due, $priority = 'normal') use ($me) {
        return array('kind' => 'task_open', 'config' => array('title' => $title, 'description' => $text, 'assignees' => array($me), 'channel_id' => 0, 'due_in' => $due, 'priority' => $priority),
            'setting' => array('person', 'assignees'));
    };
    $watched = function ($title, $text, $hours, $priority = 'normal') use ($me) {
        return array('kind' => 'task', 'config' => array('title' => $title, 'description' => $text, 'assignees' => array($me), 'due_in' => 2, 'priority' => $priority, 'timeout' => $hours),
            'setting' => array('person', 'assignees'));
    };
    // The one who presses "Use" leads the flow: told here, never asked for.
    $lead = function ($text) use ($me) {
        return array('kind' => 'notify', 'config' => array('user_ids' => array($me), 'text' => $text));
    };
    $post = function ($body) use ($channel) {
        return array('kind' => 'post', 'config' => array('channel_id' => $channel, 'body' => $body), 'setting' => array('channel', 'channel_id'));
    };
    $ask = function ($title, $text, $hours, $answer = '') use ($channel, $me) {
        return array('kind' => 'approval', 'config' => array('channel_id' => $channel, 'title' => $title, 'text' => $text, 'approvers' => array($me), 'rule' => 'any', 'closes_in' => $hours)
            + (($answer !== '') ? array('answer' => 'text', 'answer_label' => $answer) : array()),
            'settings' => array(array('channel', 'channel_id'), array('person', 'approvers')));
    };
    $end = array('kind' => 'end', 'config' => array());

    // Two messages a week apart, then a call. A customer who orders steps
    // off at once, wherever the run stands: the flow leaves on the order. An
    // order from a marketplace is announced by its own event alone.
    // Both messages ask consent as they go; one that may not be written to
    // still reaches the call. The SMS is there only where one can leave.
    if (!empty($ways['no_order']) || !$store) {
        $words = ws_flow_ways_winback_words();
        $sms = !empty($ways['sms']);
        $second = array('second' => $mail($words['second_subject'], $words['second'], 'marketing'));
        $spec = array('key' => 'win_back_steps', 'category' => 'sales', 'icon' => 'bi-arrow-counterclockwise',
            'title' => lang('Win back a quiet customer'),
            'help' => lang('A customer without an order for 30 days gets an e-mail, a week later a second message, and a week after that a task to call them. An order ends it at once. Only those who agreed to marketing are written to.'),
            'leave' => array(array('event' => 'order.created'), array('event' => 'marketplace.order.imported')),
            'boxes' => array(
                'start'  => array('kind' => 'no_order', 'config' => array('days' => 30)),
                'first'  => $mail($words['first_subject'], $words['first'], 'marketing'),
                'week'   => $wait(7),
            ) + ($sms ? array(
                'sms'    => array('kind' => 'sms', 'config' => array('to' => '', 'recipient' => 'record_person', 'purpose' => 'marketing', 'text' => $words['sms'])),
                'went'   => $is('{{node.sms.sent}}', 'eq', '1'),
            ) : array()) + $second + array(
                'again'  => $wait(7),
                'call'   => $task(lang('Call {{trigger.name}}: no order for a while'),
                    lang('Last order: {{trigger.last_order_number}} on {{trigger.last_order_date}}. Still no order two weeks later.') . "\n" . '{{trigger.email}}', 2),
                'group'  => array('kind' => 'contact_group', 'config' => array('group_id' => 0, 'way' => 'add', 'contact' => ''), 'setting' => array('group', 'group_id')),
            ),
            'edges' => array_merge(array(array('start', 'first', 'next'), array('first', 'week', 'done'), array('first', 'week', 'failed')),
                $sms ? array(array('week', 'sms', 'done'), array('sms', 'went', 'done'), array('sms', 'second', 'failed'), array('went', 'second', 'no'), array('went', 'again', 'yes'))
                    : array(array('week', 'second', 'done')),
                array(array('second', 'again', 'done'), array('second', 'again', 'failed'), array('again', 'call', 'done'), array('again', 'group', 'done'))));
        $spec['lack'] = !$store ? 'store' : (empty($ways['hand_groups']) ? 'hand_group' : '');
        $out[] = $spec;
    }

    // By hand: a run started by hand has no product, so its name is asked
    // first; the product found by that name gives the facts, looked for in
    // its code (name) and in its title (short_description). The post is
    // read by visitors, so what the model is told stands in the site's
    // language.
    $products = !empty($ways['products']);
    $facts = '{{node.which.answer}}' . ($products ? "\n" . '{{node.find.list}}' : '');
    $brief = pg_site_lang(function () {
        return lang('Write a post for the site that introduces this new product. Use only the facts given here and invent none:');
    });
    $out[] = array('key' => 'product_launch', 'category' => 'site', 'icon' => 'bi-rocket-takeoff',
        'title' => lang('Launch a product'),
        'help' => lang('You name the product. Pinegrap AI drafts a post and a short announcement; approved, the announcement is posted in the channel and a task to send the campaign opens. Not approved, a task keeps the reason.'),
        'boxes' => array(
            'start' => array('kind' => 'manual', 'config' => array('subject' => '')),
            'which' => $ask(lang('Which product is being launched?'), lang('Write the product\'s name and approve. Pinegrap AI writes about it.'), 48, lang('The product\'s name')),
        ) + ($products ? array(
            'find'  => array('kind' => 'records_find', 'config' => array('record' => 'product', 'page_id' => 0, 'match' => 'any',
                'where' => '[{"column":"name","op":"contains","value":"{{node.which.answer}}"},{"column":"short_description","op":"contains","value":"{{node.which.answer}}"}]', 'dir' => 'desc', 'limit' => 1, 'sum' => '')),
        ) : array()) + array(
            'write' => array('kind' => 'write_post', 'config' => array('home' => 0, 'prompt' => $brief . "\n" . $facts, 'publish' => false, 'closes_in' => 6),
                'setting' => array('place', 'home')),
            'short' => array('kind' => 'ai', 'config' => array('mode' => 'write',
                'prompt' => lang('Write an announcement of two or three sentences about this new product for our own team. Use only the facts given here and invent none:') . "\n" . $facts, 'text' => '', 'classes' => array(), 'closes_in' => 6)),
            'ask'   => $ask(lang('Launch {{node.which.answer}}?'), '{{node.short.answer}}' . "\n\n" . lang('The draft of the post:') . ' {{node.write.link}}', 48, lang('A note, or the reason when you refuse')),
            'tell'  => $post('{{node.short.answer}}'),
            'send'  => $task(lang('Publish the post and send the campaign for {{node.which.answer}}'), lang('The launch was approved. Note: {{node.ask.answer}}') . "\n" . '{{node.write.link}}', 1, 'high'),
            'redo'  => $task(lang('Work on the launch of {{node.which.answer}}'), lang('It was not approved. Reason: {{node.ask.answer|none was written}}') . "\n" . '{{node.write.link}}', 2),
            'late'  => $task(lang('Work on the launch of {{node.which.answer}}'), lang('Nobody decided on the launch in time. The draft of the post waits here:') . "\n" . '{{node.write.link}}', 2),
            'stuck' => $task(lang('Write the launch of {{node.which.answer}} by hand'), lang('Pinegrap AI could not finish the post or the announcement. The run says why.'), 2),
            'gone'  => $end,
        ),
        'edges' => array_merge(array(array('start', 'which', 'next')),
            $products ? array(array('which', 'find', 'approved'), array('find', 'write', 'done'), array('find', 'write', 'failed')) : array(array('which', 'write', 'approved')),
            array(array('write', 'short', 'done'), array('write', 'stuck', 'failed'), array('short', 'ask', 'done'), array('short', 'stuck', 'failed'),
                array('ask', 'tell', 'approved'), array('ask', 'send', 'approved'), array('ask', 'redo', 'rejected'), array('ask', 'late', 'expired'), array('ask', 'redo', 'withdrawn'),
                array('which', 'gone', 'expired'), array('which', 'gone', 'withdrawn'))));

    // The channel is chosen, so that a colleague joining a second one does
    // not start again; the welcome and the question go where they joined.
    $joined = function ($body) {
        return array('kind' => 'post', 'config' => array('channel_id' => -1, 'body' => $body));
    };
    $about = lang('For {{trigger.newcomer_name}}, who joined {{trigger.channel_name}}.');
    $out[] = array('key' => 'first_week', 'category' => 'team', 'icon' => 'bi-person-walking',
        'title' => lang('A new colleague\'s first week'),
        'help' => lang('Somebody who joins the channel is welcomed, and the person you choose gets three tasks for the week. After seven days the newcomer is asked how it went; when nobody has talked with them in two days, you are told.'),
        'boxes' => array(
            'start' => array('kind' => 'join', 'config' => array('channel_id' => $channel), 'setting' => array('channel', 'channel_id')),
            'hello' => $joined(lang('Welcome {{newcomer}}! Good to have you here.')),
            'one'   => $task(lang('Set up {{trigger.newcomer_name}}\'s accounts and tools'), $about, 1, 'high'),
            'two'   => $task(lang('Introduce {{trigger.newcomer_name}} to the team'), $about, 3),
            'three' => $task(lang('Give {{trigger.newcomer_name}} a first small job'), $about, 7),
            'wait'  => $wait(7),
            'how'   => $joined(lang('{{newcomer}}, your first week is over. How did it go? What is missing?')),
            'talk'  => $watched(lang('Talk with {{trigger.newcomer_name}} about the first week'), lang('Read the answer in {{trigger.channel_name}}, or ask in person, and finish this task.'), 48),
            'tell'  => $lead(lang('Nobody has talked with {{trigger.newcomer_name}} about the first week yet.')),
        ),
        'edges' => array(array('start', 'hello', 'next'), array('start', 'one', 'next'), array('start', 'two', 'next'), array('start', 'three', 'next'), array('start', 'wait', 'next'),
            array('wait', 'how', 'done'), array('how', 'talk', 'done'), array('how', 'talk', 'failed'), array('talk', 'tell', 'timeout')));

    // An assistant looks over the site each morning. Every area it may write
    // in stands at "Proposes", the rest at "Reads": nothing of it applies by
    // itself. A job that stopped early may have no line to report, so the
    // post starts with the words that were approved.
    if (is_array($ways['assist'] ?? null) && function_exists('ws_step_assist_normalize')) {
        $areas = array();

        foreach (ws_assist_area_rows() as $key => $row) {
            $areas[$key] = (!empty($row['ready']) && in_array($key, array('page_info', 'records', 'comments', 'redirects'), true)) ? 'propose' : 'read';
        }

        $out[] = array('key' => 'assistant_daily', 'category' => 'assist', 'icon' => 'bi-robot',
            'title' => lang('An assistant\'s daily job'),
            'help' => lang('Each morning an assistant looks over the site and proposes what it would correct. You decide on each proposal in the channel, then on its report: approved, the report is posted. With nothing to propose, nothing is asked.'),
            'lack' => (string) $ways['assist']['lack'],
            'boxes' => array(
                'start' => array('kind' => 'schedule', 'config' => array('date' => $days['tomorrow'], 'time' => '08:30', 'repeat' => 'daily', 'every' => 1, 'days' => array(), 'until' => ''),
                    'setting' => array('time', 'time')),
                'job'   => array('kind' => 'assist', 'config' => ws_step_assist_normalize(array('assistant' => (string) $ways['assist']['assistant'], 'mode' => 'single',
                    'instruction' => lang('Look over what is new on the site since yesterday: pages, posts, comments and addresses not found. Propose the corrections you are sure of, and write a short report of what you found. When nothing needs a correction, propose nothing.'),
                    'channel_id' => $channel, 'areas' => $areas, 'quiet_nothing' => true)), 'setting' => array('channel', 'channel_id')),
                'none'  => $end,
                'ask'   => $ask(lang('Post the assistant\'s report?'), '{{node.job.summary}}' . "\n" . '{{node.job.questions}}', 12),
                'tell'  => $post('{{node.job.summary}}' . "\n" . '{{node.job.report}}'),
                'stuck' => $lead(lang('The assistant could not finish its daily job. The run says why.')),
            ),
            'edges' => array(array('start', 'job', 'next'), array('job', 'none', 'nothing'), array('job', 'ask', 'changed'), array('job', 'ask', 'partial'),
                array('job', 'ask', 'question'), array('job', 'ask', 'rejected'), array('job', 'stuck', 'failed'), array('ask', 'tell', 'approved'), array('ask', 'none', 'expired'), array('ask', 'none', 'withdrawn')));
    }

    // What the person who decides writes goes to the customer word for word;
    // the request says so.
    $words = ws_flow_ways_return_words();
    $out[] = array('key' => 'return_two_ways', 'category' => 'sales', 'icon' => 'bi-signpost-2',
        'title' => lang('A return, accepted or refused'),
        'help' => lang('A requested return is asked about in the channel. Accepted, the customer gets your instructions by e-mail and a task to receive it opens; refused, they get your reason.'),
        'boxes' => array(
            'start' => $on('order.return.requested'),
            'ask'   => $ask(lang('Accept the return from {{record_title}}?'), $record . "\n" . lang('What you write here is e-mailed to the customer: what to do when you accept, why when you refuse.'), 48,
                lang('What the customer reads')),
            'yes'   => $mail($words['yes_subject'], $words['yes']),
            'take'  => $task(lang('Receive the return from {{record_title}}'), $record . "\n" . lang('It was accepted in the channel. Record the decision on the order, and its refund once the goods are back.'), 2),
            'no'    => $mail($words['no_subject'], $words['no']),
            'close' => $task(lang('Record the refused return on {{record_title}}'), $record, 2),
            'late'  => array('kind' => 'notify', 'config' => array('user_ids' => array($me), 'text' => lang('Nobody decided on the return in time: {{record}}')), 'setting' => array('person', 'user_ids')),
            'gone'  => $end,
        ),
        'edges' => array(array('start', 'ask', 'next'), array('ask', 'yes', 'approved'), array('ask', 'take', 'approved'), array('ask', 'no', 'rejected'), array('ask', 'close', 'rejected'),
            array('ask', 'late', 'expired'), array('ask', 'gone', 'withdrawn')));

    // The customer is written to only when the change is refused. A quote
    // whose customer has no address, or an e-mail that failed, is a task.
    $words = ws_flow_ways_quote_words();
    $wish = lang('What the customer asks for: {{trigger.note}}');
    $out[] = array('key' => 'quote_two_ways', 'category' => 'sales', 'icon' => 'bi-pencil-square',
        'title' => lang('A quote asks for a change'),
        'help' => lang('When a customer asks for a change of a sales quote, you are asked in the channel. Accepted, a task to rework the quote opens; refused, the customer gets your answer by e-mail.'),
        'boxes' => array(
            'start' => $on('erp.quote.change_requested'),
            'ask'   => $ask(lang('Rework the quote {{trigger.number}}?'), $wish . "\n" . $record . "\n" . lang('What you write here goes into the task when you accept, and to the customer by e-mail when you refuse.'), 48,
                lang('A note for the task, or what the customer reads')),
            'work'  => $task(lang('Rework the quote {{trigger.number}}'), $wish . "\n" . lang('Note: {{node.ask.answer}}') . "\n" . $record, 1, 'high'),
            'no'    => $mail($words['subject'], $words['body']),
            'went'  => $is('{{node.no.sent}}', 'eq', '1'),
            'call'  => $task(lang('Tell the customer that the quote {{trigger.number}} stays as it is'), lang('No e-mail could be sent. The run says why.') . "\n" . $record, 1),
            'late'  => array('kind' => 'notify', 'config' => array('user_ids' => array($me), 'text' => lang('Nobody decided in time on the change of the quote {{trigger.number}}: {{record}}')), 'setting' => array('person', 'user_ids')),
            'gone'  => $end,
        ),
        'edges' => array(array('start', 'ask', 'next'), array('ask', 'work', 'approved'), array('ask', 'no', 'rejected'), array('no', 'went', 'done'), array('no', 'call', 'failed'),
            array('went', 'call', 'no'), array('ask', 'late', 'expired'), array('ask', 'gone', 'withdrawn')));

    // Three lists one after the other, so that the report, which reads all
    // of them, never comes before one; a list that cannot be read fails the
    // run, which says so. A message is between two and nine days old in one
    // weekly round only, so none becomes a task twice.
    $lack = !$store ? 'store' : ((array_key_exists('erp', (array) ($fill['modules'] ?? array())) && empty($fill['modules']['erp'])) ? 'erp' : '');

    if (!empty($ways['round']) || ($lack !== '')) {
        $find = function ($record, $where, $dir, $sum = '') {
            return array('kind' => 'records_find', 'config' => array('record' => $record, 'page_id' => 0, 'match' => 'all',
                'where' => (string) json_encode($where), 'dir' => $dir, 'limit' => WS_FLOW_WAYS_ROUND_MAX, 'sum' => $sum));
        };
        $rule = function ($column, $op, $value) {
            return array('column' => $column, 'op' => $op, 'value' => $value);
        };
        $each = function ($from, $fields = array()) {
            return array('kind' => 'for_each', 'config' => array('mode' => 'list', 'list' => '{{node.' . $from . '.list}}', 'path' => '', 'fields' => array_merge(array('record_id'), $fields)));
        };
        $read = function ($record, $from) {
            return array('kind' => 'record_get', 'config' => array('record' => $record, 'id' => '{{node.' . $from . '.record_id}}'));
        };
        $until = function ($from, $collect = '') {
            return array('kind' => 'for_each_end', 'config' => array('for_each' => $from, 'collect' => $collect));
        };
        $report = lang('Overdue invoices: {{node.due.count}}. Open in total: {{node.due.sum|0}}.') . "\n" . '{{node.invoices.value|–}}' . "\n\n"
            . lang('Products running low: {{node.low.count}}.') . "\n" . '{{node.products.value|–}}' . "\n\n"
            . lang('Form messages two to eight days old: {{node.old.count}}. Tasks opened: {{node.old_end.done}}.');

        $out[] = array('key' => 'weekly_round', 'category' => 'sales', 'icon' => 'bi-clipboard2-check',
            'title' => lang('The shop\'s weekly round'),
            'help' => lang('Each Monday the overdue invoices are summed, the products running low are listed, and each message of a form left for two days becomes a task, up to 20 of each. One report goes to the channel and by e-mail: everybody in the channel reads the invoice figures.'),
            'lack' => $lack,
            'boxes' => array(
                'start'    => array('kind' => 'schedule', 'config' => array('date' => $days['monday'], 'time' => '08:30', 'repeat' => 'weekly', 'every' => 1, 'days' => array(1), 'until' => ''),
                    'setting' => array('time', 'time')),
                'due'      => $find('erp_invoice', array($rule('direction', 'eq', 'sales'), $rule('overdue', 'eq', '1')), 'asc', 'open_amount'),
                'due_each' => $each('due'),
                'due_read' => $read('erp_invoice', 'due_each'),
                'due_end'  => $until('due_each', '{{node.due_read.number}}'),
                'low'      => $find('product', array($rule('low_stock', 'eq', '1')), 'asc'),
                'low_each' => $each('low'),
                'low_read' => $read('product', 'low_each'),
                'low_end'  => $until('low_each', '{{node.low_read.short_description}}'),
                'old'      => $find('form', array($rule('complete', 'eq', '1'), $rule('submitted_age', 'gte', '2'), $rule('submitted_age', 'lt', '9')), 'asc') + array('setting' => array('form', 'page_id')),
                'old_each' => $each('old', array('reference_code', 'submitted', 'answers')),
                'old_task' => $task(lang('Answer the form message {{node.old_each.reference_code}}'), lang('Sent on {{node.old_each.submitted}}. If it is answered already, finish this task.') . "\n\n" . '{{node.old_each.answers}}', 1),
                'old_end'  => $until('old_each'),
            ) + ws_flow_ways_named('invoices', 'due_end') + ws_flow_ways_named('products', 'low_end', true) + array(
                'post'     => $post(lang('The shop\'s weekly round') . "\n\n" . $report),
                'mail'     => array('kind' => 'email', 'config' => array('to' => (string) ($fill['email'] ?? ''), 'subject' => lang('The shop\'s weekly round'), 'body' => $report), 'setting' => array('address', 'to')),
            ),
            'edges' => array(array('start', 'due', 'next'), array('due', 'due_each', 'done'), array('due_each', 'due_read', 'each'), array('due_read', 'due_end', 'done'),
                array('due_end', 'low', 'done'), array('low', 'low_each', 'done'), array('low_each', 'low_read', 'each'), array('low_read', 'low_end', 'done'),
                array('low_end', 'old', 'done'), array('old', 'old_each', 'done'), array('old_each', 'old_task', 'each'), array('old_task', 'old_end', 'done'),
                array('old_end', 'post', 'done'), array('post', 'mail', 'done'), array('post', 'mail', 'failed')));
    }

    // The event comes with every review sent, so the run looks at the mean
    // only on the last one of the round.
    $words = ws_flow_ways_application_words();
    $out[] = array('key' => 'application_scored', 'category' => 'site', 'icon' => 'bi-clipboard-data',
        'title' => lang('An application is scored'),
        'help' => lang('When the second review of an application is sent, a mean of 7 or more opens a task to invite the applicant; under it they get an e-mail of thanks. Set both numbers in the two conditions.'),
        'boxes' => array(
            'start'  => $on('application.scored'),
            'last'   => $is('{{trigger.reviews_sent}}', 'eq', '2'),
            'high'   => $is('{{trigger.score_raw}}', 'gte', '7'),
            'invite' => $task(lang('Invite the applicant {{trigger.reference_code}}'), lang('{{trigger.program_name}}: the reviews gave a mean of {{trigger.score_raw}}.') . "\n" . $record, 2, 'high'),
            'thank'  => $mail($words['subject'], $words['body']),
        ),
        'edges' => array(array('start', 'last', 'next'), array('last', 'high', 'yes'), array('high', 'invite', 'yes'), array('high', 'thank', 'no')));

    $out[] = array('key' => 'shipment_problem', 'category' => 'sales', 'icon' => 'bi-truck',
        'title' => lang('A shipment problem that stays'),
        'help' => lang('A parcel with a problem becomes a task. When it is not finished in two days, you are told.'),
        'boxes' => array(
            'start' => $on('shipment.problem'),
            'solve' => $watched(lang('Solve the shipment problem of order {{trigger.order_number}}'), lang('Problem: {{trigger.kind_text}}. Carrier: {{trigger.carrier_text|–}}. Tracking number: {{trigger.number|–}}. Days on its way: {{trigger.days_in_transit|–}}.') . "\n" . $record, 48, 'high'),
            'tell'  => $lead(lang('The shipment problem of order {{trigger.order_number}} is still open after two days.')),
        ),
        'edges' => array(array('start', 'solve', 'next'), array('solve', 'tell', 'timeout')));

    // No event says a shift was filled, so the channel is asked: a request
    // approved within the day says somebody took it.
    $out[] = array('key' => 'shift_open', 'category' => 'team', 'icon' => 'bi-calendar-x',
        'title' => lang('A shift still open'),
        'help' => lang('A volunteer shift nobody took is asked about in the channel. Approve the request once somebody takes it; without that in a day, a task to fill it opens.'),
        'boxes' => array(
            'start' => $on('shift.unfilled'),
            'ask'   => $ask(lang('Who takes the shift {{trigger.programme}}?'), lang('{{trigger.start_at}}, {{trigger.place|no place set yet}}. Places still free: {{trigger.needed}}. Approve this once somebody has taken it.'), 24),
            'taken' => $end,
            'fill'  => $task(lang('Fill the shift {{trigger.programme}}'), lang('Nobody took it in a day.') . "\n" . lang('{{trigger.start_at}}, {{trigger.place|no place set yet}}. Places still free: {{trigger.needed}}.'), 1, 'high'),
        ),
        'edges' => array(array('start', 'ask', 'next'), array('ask', 'taken', 'approved'), array('ask', 'fill', 'rejected'), array('ask', 'fill', 'expired'), array('ask', 'taken', 'withdrawn')));

    // An event whose date moves takes a waiting run with it: the delay box
    // counts from the reserved start itself.
    $words = ws_flow_ways_event_words();
    $until = ws_flow_ways_until('dated:yes', '{{trigger.start_at}}', 1);
    $out[] = array('key' => 'before_event', 'category' => 'sales', 'icon' => 'bi-ticket-perforated',
        'title' => lang('The day before an event'),
        'help' => lang('Whoever reserves an event gets an e-mail with its details the day before. A reservation made later than that gets none.'),
        'boxes' => array('start' => $on('calendar_event.reserved'), 'dated' => $is('{{trigger.start_at}}', 'not_empty', '')) + $until['boxes'] + array('mail' => $mail($words['subject'], $words['body'])),
        'edges' => array_merge(array(array('start', 'dated', 'next')), $until['edges'], array(array('until', 'mail', 'done'))));

    $words = ws_flow_ways_credit_words();
    $until = ws_flow_ways_until('ends:yes', '{{trigger.expires_at}}', 7);
    $out[] = array('key' => 'credit_ending', 'category' => 'sales', 'icon' => 'bi-hourglass-split',
        'title' => lang('Store credit about to end'),
        'help' => lang('A week before the store credit you gave ends, the customer is reminded by e-mail. Credit without an end date is left alone. If a “Store Credit Expiring” campaign is on, the customer gets both.'),
        'boxes' => array('start' => $on('credit.issued'), 'ends' => $is('{{trigger.expires_at}}', 'not_empty', '')) + $until['boxes'] + array('mail' => $mail($words['subject'], $words['body'])),
        'edges' => array_merge(array(array('start', 'ends', 'next')), $until['edges'], array(array('until', 'mail', 'done'))));

    $words = ws_flow_ways_course_words();
    $out[] = array('key' => 'after_course', 'category' => 'sales', 'icon' => 'bi-mortarboard',
        'title' => lang('After a course'),
        'help' => lang('Whoever finishes a course is congratulated by e-mail, and a week later gets your words about the next one. The second goes only to those who agreed to marketing.'),
        'boxes' => array(
            'start' => $on('course.completed'),
            'done'  => $mail($words['done_subject'], $words['done']),
            'wait'  => $wait(7),
            'next'  => $mail($words['next_subject'], $words['next'], 'marketing') + array('settings' => array(array('subject', 'subject'), array('text', 'body'))),
        ),
        'edges' => array(array('start', 'done', 'next'), array('done', 'wait', 'done'), array('done', 'wait', 'failed'), array('wait', 'next', 'done')));

    return $out;
}
