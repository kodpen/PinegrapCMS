<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - flow templates: ready-made flows the canvas offers in its
 * gallery, a starting point a person places on the canvas and finishes.
 * They are the ready templates the scheduled actions' form offered, drawn
 * as boxes: the "when" a start box, each condition a condition box, the
 * step and its follow-ups step boxes on the arrows of their outcomes. Their titles and texts are the same sentences,
 * so a language that has them has these.
 *
 * A template is:
 *   key       the scheduled template's key
 *   category  ws_flow_template_categories()
 *   title     the scheduled template's name
 *   help      one line on what it does
 *   icon      the gallery's sign for it
 *   start     the kind of its start box
 *   graph     a draft graph (ws_flow_graph_normalize())
 *   boxes     how many boxes it has
 *   threads   how many values its boxes read from earlier boxes
 *             ({{node.<id>.<key>}})
 *   settings  what the person is asked before it runs, each a type
 *             (ws_flow_template_setting_types()) and the box settings it
 *             fills, [node id, key]
 *   motion    when each box, arrow and thread appears as the template is
 *             placed (ws_flow_template_motion())
 *
 * Beside them, templates a scheduled action has no form for: tasks that
 * wait for each other, a wait between boxes, approvals and their outcomes.
 *
 * Templates whose counts or events the person may not read are not offered.
 * A template whose box needs what this site does not have (the Workspace,
 * the online store, the ERP module, Pinegrap AI, a list page and a contact
 * group, an event or count not installed yet, a start it never raises) stays in the list with usable
 * false and one sentence on what to turn on (ws_flow_template_usable());
 * Use and the API refuse it with that sentence.
 * A flow counts new forms and orders since its last run
 * (ws_flow_count_window()), so those templates tell each once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The templates with the box "Complete with an assistant".
require_once(__DIR__ . '/flow_templates_assist.php');

/**
 * The groups the gallery shows templates in; saved holds the templates
 * saved on the site (flow_templates_saved.php), whatever their own group.
 *
 * @return array key => label
 */
function ws_flow_template_categories()
{
    return array(
        'team'  => lang('Team'),
        'site'  => lang('Site'),
        'sales' => lang('Sales'),
        'assist' => lang('Ready flows with an assistant'),
        'saved' => lang('Saved on this site'),
    );
}

/**
 * The kinds of value a template asks for: a channel id, people (a list of
 * ids), a time of day (HH:MM), a web address, e-mail addresses, the id of a
 * workflow table (a saved template's row boxes), a message's words, the id
 * of a list page a records box reads, the id of a contact group an e-mail
 * box sends to, an e-mail's subject, a day of the week (1 Monday - 7
 * Sunday) a weekly start runs on, the form (its page's id) whose
 * submissions start the flow and are read, which answer of that form goes
 * into which column of the table (column id => field id), which column of
 * the table is which (roles: role => column id, or the key of a choice of a
 * status column; ws_flow_template_roles_check()), the place a post box
 * writes in (ws_flow_template_places()).
 *
 * @return string[]
 */
function ws_flow_template_setting_types()
{
    return array('channel', 'person', 'time', 'url', 'address', 'table', 'text', 'page', 'group', 'subject', 'day', 'form', 'cells', 'roles', 'place');
}

/**
 * The flow templates offered to a person. Pure: what it knows of the person
 * and the site comes in $fill.
 *
 * @param array $fill me (the person's id), channel (the channel open, 0 for
 *                    none), site (the site's address), email (the person's),
 *                    today (YYYY-MM-DD), metrics (keys of the counts the
 *                    person may read), recap_ai (Pinegrap AI is set up:
 *                    it may sum up what was missed and sort forms), join
 *                    (a flow may start when somebody joins a channel),
 *                    events (keys of the events the person may wait for),
 *                    records_mail (the person may send a list's records
 *                    to a contact group: the digest of new posts),
 *                    form_rows (the person has a form and a table its
 *                    answers can go into: ws_flow_template_form_rows_ready()),
 *                    tables (ws_flow_row_tables(): which of them have the
 *                    columns a template asks), posts_why (why Pinegrap AI
 *                    has no place to write a post in, '' while it has one),
 *                    places (where the person may write one:
 *                    ws_flow_template_places()),
 *                    assist (the templates with the assistant box:
 *                    ws_flow_templates_assist()), ways (what
 *                    ws_flow_templates_ways() needs); what the site has, read
 *                    by ws_flow_template_usable(): site_events,
 *                    site_metrics, starts_off, modules, workspace
 * @return array[] see the file's docblock, each marked usable or not
 *                 (ws_flow_templates_marked())
 */
function ws_flow_templates($fill)
{
    require_once(__DIR__ . '/flow_site_words.php');

    // What they write to somebody outside the shop is in the site's own
    // language; site_language of $fill names it, else pg_tr_source_language().
    $specs = ws_flow_site_worded(function () use ($fill) {
        return ws_flow_templates_specs($fill);
    }, (string) ($fill['site_language'] ?? ''));

    return ws_flow_templates_marked(array_map(function ($spec) use ($fill) {
        return ws_flow_template_places(ws_flow_template_build($spec), (array) ($fill['places'] ?? array()));
    }, $specs), $fill);
}

/**
 * A built template with the places its setting "place" chooses from. With
 * one place, or none, nothing is asked: a post box that names none writes in
 * the only one (ws_step_post_box_home()). Pure.
 *
 * @param array   $template ws_flow_template_build()
 * @param array[] $places   ws_step_post_box_form()'s posts: id, name, note
 * @return array
 */
function ws_flow_template_places($template, $places)
{
    foreach ($template['settings'] as $n => $setting) {
        if ($setting['type'] !== 'place') {
            continue;
        }

        if (count($places) < 2) {
            unset($template['settings'][$n]);
        } else {
            $template['settings'][$n]['places'] = array_map(function ($place) {
                return array('id' => (int) $place['id'], 'name' => (string) $place['name']);
            }, array_values($places));
        }
    }

    $template['settings'] = array_values($template['settings']);

    return $template;
}

/**
 * The templates before they are laid out (ws_flow_template_build()), every
 * text in the language the request speaks. Pure.
 *
 * @param array $fill ws_flow_templates()'s
 * @return array[] what ws_flow_template_build() takes
 */
function ws_flow_templates_specs($fill)
{
    $me = (int) ($fill['me'] ?? 0);
    $channel = (int) ($fill['channel'] ?? 0);
    $site = (string) ($fill['site'] ?? '');
    $email = (string) ($fill['email'] ?? '');
    $metrics = (array) ($fill['metrics'] ?? array());
    $has = function ($key) use ($metrics) {
        return in_array($key, $metrics, true);
    };

    // The scheduler reads a start date as a day of the site's calendar, so
    // the days are counted on the date alone, in UTC: in PHP's default
    // timezone "next monday" is a local midnight, which east of UTC is
    // still the Sunday before in UTC.
    $utc = new DateTimeZone('UTC');
    $today = (string) ($fill['today'] ?? '');
    $day = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $today) === 1) ? date_create_immutable($today . ' 12:00:00', $utc) : false;

    if (!$day) {
        $day = date_create_immutable(date('Y-m-d') . ' 12:00:00', $utc);
    }

    $tomorrow = $day->modify('+1 day')->format('Y-m-d');
    $monday = $day->modify('next monday')->format('Y-m-d');
    $first_of_month = $day->modify('first day of next month')->format('Y-m-d');
    $today = $day->format('Y-m-d');

    // A box's sentence: a follow-up's {{result}} is what the box it follows
    // said, which a flow reads from that box.
    $result_of = function ($text, $node) {
        return str_replace('{{result}}', '{{node.' . $node . '.text}}', $text);
    };

    // Where a text goes: the channel open, else the person.
    $tell = function ($text) use ($channel, $me) {
        return $channel
            ? array('kind' => 'post', 'config' => array('channel_id' => $channel, 'body' => $text), 'setting' => array('channel', 'channel_id'))
            : array('kind' => 'notify', 'config' => array('user_ids' => array($me), 'text' => $text), 'setting' => array('person', 'user_ids'));
    };

    $start = function ($date, $time, $repeat, $every = 1, $days = array()) {
        return array('kind' => 'schedule', 'config' => array('date' => $date, 'time' => $time, 'repeat' => $repeat, 'every' => $every, 'days' => $days, 'until' => ''));
    };

    $count = function ($metric, $param = 0) {
        return array('kind' => 'condition', 'config' => array('rule' => array('type' => 'metric', 'metric' => $metric, 'param' => $param, 'op' => 'gt', 'value' => '0')));
    };

    $out = array();

    // A message of the person's posted in a channel at a set time, every
    // working day until its start box says otherwise; the setup asks the
    // time, the channel and the words.
    $out[] = array('key' => 'channel_message', 'category' => 'team', 'icon' => 'bi-alarm',
        'title' => lang('Message to a channel at a time'),
        'help' => lang('Posts your message in a channel at the time you set, once or on a repeat: a reminder, a call to a meeting, a weekly question.'),
        'boxes' => array(
            'start' => $start($tomorrow, '09:00', 'workdays') + array('setting' => array('time', 'time')),
            'post'  => array('kind' => 'post', 'config' => array('channel_id' => $channel, 'body' => ''), 'settings' => array(array('channel', 'channel_id'), array('text', 'body'))),
        ),
        'edges' => array(array('start', 'post', 'next')));

    // Every Monday, each person the open tasks they are on.
    $out[] = array('key' => 'task_mail', 'category' => 'team', 'icon' => 'bi-envelope-check',
        'title' => lang('Tasks by e-mail every Monday'),
        'help' => lang('Every Monday morning each person gets the open tasks they are on, by e-mail.'),
        'boxes' => array(
            'start' => $start($monday, '09:00', 'weekly', 1, array(1)) + array('setting' => array('time', 'time')),
            'mail'  => array('kind' => 'task_digest', 'config' => array('mode' => $channel ? 'channel' : 'mine', 'channel_id' => $channel, 'user_ids' => array(),
                'only' => 'open', 'subject' => lang('Your open tasks this week'), 'intro' => '')),
        ),
        'edges' => array(array('start', 'mail', 'next')));

    // Every working morning, what the person missed and their tasks due
    // this week.
    $out[] = array('key' => 'morning', 'category' => 'team', 'icon' => 'bi-sunrise',
        'title' => lang('Morning summary by e-mail'),
        'help' => lang('Every working morning: what you missed in the channels and your tasks due this week.'),
        'boxes' => array(
            'start' => $start($tomorrow, '08:30', 'workdays') + array('setting' => array('time', 'time')),
            'mail'  => array('kind' => 'task_digest', 'config' => array('mode' => 'mine', 'channel_id' => 0, 'user_ids' => array($me), 'only' => 'week',
                'subject' => lang('Good morning: what you missed'), 'intro' => '', 'missed' => true, 'ai' => !empty($fill['recap_ai'])),
                'setting' => array('person', 'user_ids')),
        ),
        'edges' => array(array('start', 'mail', 'next')));

    $digest = array();

    foreach (array('tasks_open', 'tasks_overdue', 'tasks_due_today', 'orders_today', 'sales_today', 'forms_new', 'comments_pending', 'visitors_yesterday') as $key) {
        if ($has($key)) {
            $digest[] = array('key' => $key, 'param' => 0);
        }
    }

    if (!empty($digest)) {
        $out[] = array('key' => 'digest', 'category' => 'site', 'icon' => 'bi-clipboard-data',
            'title' => lang('Summary every working morning'),
            'help' => lang('Every working morning the site\'s counts in one summary: tasks, orders, sales, forms, visitors.'),
            'boxes' => array(
                'start'  => $start($tomorrow, '09:00', 'workdays') + array('setting' => array('time', 'time')),
                'report' => array('kind' => 'report', 'config' => array('title' => lang('Good morning: where we stand'), 'metrics' => $digest,
                    'channel_id' => $channel, 'to' => $channel ? '' : $email),
                    'setting' => $channel ? array('channel', 'channel_id') : array('address', 'to')),
            ),
            'edges' => array(array('start', 'report', 'next')));
    }

    // The site checked every 15 minutes; the person told, and e-mailed when
    // there is an address, when it does not answer.
    $down = lang('The site does not answer: {{result}}');
    $uptime = array(
        'start' => $start($today, '00:00', 'minutes', 15),
        'check' => array('kind' => 'web_check', 'config' => array('url' => ($site !== '') ? $site : 'https://', 'mode' => 'status', 'redirect' => true,
            'contains' => '', 'max_ms' => 5000), 'setting' => array('url', 'url')),
        'tell'  => array('kind' => 'notify', 'config' => array('user_ids' => array($me), 'text' => $result_of($down, 'check')), 'setting' => array('person', 'user_ids')),
    );
    $uptime_edges = array(array('check', 'tell', 'failed'));

    if ($email !== '') {
        $uptime['mail'] = array('kind' => 'email', 'config' => array('to' => $email, 'subject' => $result_of($down, 'check'),
            'body' => '{{node.check.text}}' . "\n" . '{{date}} {{time}}'), 'setting' => array('address', 'to'));
        $uptime_edges[] = array('check', 'mail', 'failed');
    }

    $out[] = array('key' => 'uptime', 'category' => 'site', 'icon' => 'bi-activity',
        'title' => lang('Is the site up? Every 15 minutes'),
        'help' => lang('Opens the site every 15 minutes and tells you when it does not answer.'),
        'boxes' => $uptime,
        'edges' => array_merge(array(array('start', 'check', 'next')), $uptime_edges));

    // The certificate looked at every Monday, three weeks before it runs out.
    $out[] = array('key' => 'ssl', 'category' => 'site', 'icon' => 'bi-shield-lock',
        'title' => lang('Certificate check every Monday'),
        'help' => lang('Every Monday tells you when the site\'s certificate runs out within three weeks.'),
        'boxes' => array(
            'start' => $start($monday, '09:00', 'weekly', 1, array(1)) + array('setting' => array('time', 'time')),
            'check' => array('kind' => 'web_check', 'config' => array('url' => ($site !== '') ? $site : 'https://', 'mode' => 'ssl', 'days' => 21),
                'setting' => array('url', 'url')),
            'tell'  => $tell($result_of(lang('The site\'s certificate needs renewing: {{result}}'), 'check')),
        ),
        'edges' => array(array('start', 'check', 'next'), array('check', 'tell', 'failed')));

    $out[] = array('key' => 'overdue', 'category' => 'team', 'icon' => 'bi-exclamation-diamond',
        'title' => lang('Overdue tasks every working day'),
        'help' => lang('Every working morning says how many tasks have gone past their due date, when there are any.'),
        'boxes' => array(
            'start' => $start($tomorrow, '10:00', 'workdays') + array('setting' => array('time', 'time')),
            'any'   => $count('tasks_overdue'),
            'tell'  => $tell(lang('{{count:tasks_overdue}} tasks have gone past their due date. The list is under My Tasks.')),
        ),
        'edges' => array(array('start', 'any', 'next'), array('any', 'tell', 'yes')));

    $out[] = array('key' => 'stock', 'category' => 'sales', 'icon' => 'bi-box-seam',
        'title' => lang('Stock warning every morning'),
        'help' => lang('Every morning tells you how many products have 5 or fewer left in stock, when there are any.'),
        'boxes' => array(
            'start' => $start($tomorrow, '08:30', 'daily') + array('setting' => array('time', 'time')),
            'any'   => $count('stock_low', 5),
            'tell'  => array('kind' => 'notify', 'config' => array('user_ids' => array($me), 'text' => lang('{{count:stock_low:5}} products have 5 or fewer left in stock.')),
                'setting' => array('person', 'user_ids')),
        ),
        'edges' => array(array('start', 'any', 'next'), array('any', 'tell', 'yes')));

    $out[] = array('key' => 'invoices', 'category' => 'sales', 'icon' => 'bi-receipt',
        'title' => lang('Overdue invoices every Monday'),
        'help' => lang('Every Monday says how many sales invoices are overdue and their total, when there are any.'),
        'boxes' => array(
            'start' => $start($monday, '09:30', 'weekly', 1, array(1)) + array('setting' => array('time', 'time')),
            'any'   => $count('invoices_overdue'),
            'tell'  => $tell(lang('{{count:invoices_overdue}} sales invoices are overdue, {{count:invoices_overdue_amount}} in all.')),
        ),
        'edges' => array(array('start', 'any', 'next'), array('any', 'tell', 'yes')));

    // Once a day, counted since the run before.
    $out[] = array('key' => 'forms', 'category' => 'site', 'icon' => 'bi-ui-checks',
        'title' => lang('New form submissions every day'),
        'help' => lang('Every morning says how many forms visitors and customers sent since its last run, when there are any.'),
        'boxes' => array(
            'start' => $start($tomorrow, '09:00', 'daily') + array('setting' => array('time', 'time')),
            'any'   => $count('forms_new'),
            'tell'  => $tell(lang('{{count:forms_new}} new form submissions since the last run.')),
        ),
        'edges' => array(array('start', 'any', 'next'), array('any', 'tell', 'yes')));

    // In the evening, so the day's sales are the day's.
    $out[] = array('key' => 'orders', 'category' => 'sales', 'icon' => 'bi-bag-check',
        'title' => lang('New orders to a chat service'),
        'help' => lang('Every evening sends the orders since its last run and the day\'s sales to a chat service, when there are any.'),
        'boxes' => array(
            'start' => $start($today, '18:00', 'daily') + array('setting' => array('time', 'time')),
            'any'   => $count('orders_new'),
            'tell'  => array('kind' => 'webhook', 'config' => array('url' => '', 'format' => 'text',
                'text' => lang('{{count:orders_new}} new orders since the last run. Sales today: {{count:sales_today}}.')), 'setting' => array('url', 'url')),
        ),
        'edges' => array(array('start', 'any', 'next'), array('any', 'tell', 'yes')));

    // On the first of every month, a task to write the monthly report.
    $out[] = array('key' => 'monthly', 'category' => 'team', 'icon' => 'bi-calendar-month',
        'title' => lang('Monthly report task'),
        'help' => lang('On the first of every month opens a task to write the monthly report, due in five days.'),
        'boxes' => array(
            'start' => $start($first_of_month, '09:00', 'monthly') + array('setting' => array('time', 'time')),
            'task'  => array('kind' => 'task_open', 'config' => array('title' => lang('Monthly report for {{date}}'), 'description' => '', 'assignees' => array($me),
                'channel_id' => $channel, 'due_in' => 5, 'priority' => 'high'), 'setting' => array('person', 'assignees')),
        ),
        'edges' => array(array('start', 'task', 'next')));

    // A step of a chain: started by a "Start a flow" box of another flow,
    // whose name and last sentence it is handed ({{source}},
    // {{source_result}}).
    $out[] = array('key' => 'chain', 'category' => 'team', 'icon' => 'bi-diagram-3',
        'title' => lang('A step of a chain'),
        'help' => lang('Started by a “Start a flow” box of another flow; says which flow finished and what it did.'),
        'boxes' => array(
            'start' => array('kind' => 'manual', 'config' => array('subject' => '')),
            'tell'  => $tell(lang('{{source}} finished: {{source_result}}')),
        ),
        'edges' => array(array('start', 'tell', 'next')));

    // A channel greets the people who join it and asks who they are: any
    // public channel, the greeting posted in the one joined.
    $out[] = array('key' => 'welcome', 'category' => 'team', 'icon' => 'bi-person-plus',
        'title' => lang('Welcome message'),
        'help' => lang('Greets the people who join a channel and asks them to say a few words about themselves.'),
        'boxes' => array(
            'start' => array('kind' => 'join', 'config' => array('channel_id' => 0)),
            'greet' => array('kind' => 'post', 'config' => array('channel_id' => -1,
                'body' => lang('Welcome to {{channel}}, {{newcomer}}! 👋 Could you tell us a little about yourself: who you are and what you work on?'))),
        ),
        'edges' => array(array('start', 'greet', 'next')));

    // Started by something happening on the site: a template whose event
    // the person may not wait for is left out, one whose event the site
    // does not have is listed as not usable (ws_flow_templates_marked()).
    $on = function ($event, $filter = array()) {
        return array('kind' => 'event', 'config' => $filter + array('event' => $event, 'page_id' => 0, 'status' => '', 'channel_id' => 0));
    };
    $task = function ($title, $priority) use ($channel, $me) {
        return array('kind' => 'task_open', 'config' => array('title' => $title, 'description' => '{{record}}' . "\n" . '{{record_link}}',
            'assignees' => array($me), 'channel_id' => $channel, 'due_in' => 2, 'priority' => $priority), 'setting' => array('person', 'assignees'));
    };

    // The tag alone: each reader sees of the order what their rights show.
    $out[] = array('key' => 'order_event', 'category' => 'sales', 'icon' => 'bi-bag-plus',
        'title' => lang('New order to the channel'),
        'help' => lang('Every new order is written in the channel as it comes in.'),
        'boxes' => array('start' => $on('order.created'), 'tell' => $tell(lang('New order {{record}}'))),
        'edges' => array(array('start', 'tell', 'next')));

    // The fields are drawn by the form's card for the readers who may open
    // the submission; the text only tags it.
    $out[] = array('key' => 'form_event', 'category' => 'site', 'icon' => 'bi-ui-checks',
        'title' => lang('Web form to the channel'),
        'help' => lang('Every submitted form is written in the channel with its fields; “Make a task of it” on the message makes it a task.'),
        'boxes' => array('start' => $on('form.submitted'), 'tell' => $tell('{{record}}')),
        'edges' => array(array('start', 'tell', 'next')));

    // Each submission of one form a row of a table, a column an answer. The
    // form is set on the start and on the box that reads the submission, so
    // the answers are values of their own; the row keeps the submission's
    // link by itself (ws_flow_form_answers_put()). An answer its column does
    // not take fails the run, which its owner is told.
    $out[] = array('key' => 'form_rows', 'category' => 'site', 'icon' => 'bi-table',
        'title' => lang('Form answers into a Data table'),
        'help' => lang('Each submission of a form becomes a new row of a Data table. You choose the form, the table and which answer goes into which column.'),
        'boxes' => array(
            'start' => $on('form.submitted') + array('setting' => array('form', 'page_id')),
            'read'  => array('kind' => 'record_get', 'config' => array('record' => 'form', 'id' => '{{trigger.record_id}}', 'page_id' => 0), 'setting' => array('form', 'page_id')),
            'row'   => array('kind' => 'row_add', 'config' => array('table_id' => 0, 'cells' => ''),
                'settings' => array(array('table', 'table_id'), array('cells', 'cells'))),
        ),
        'edges' => array(array('start', 'read', 'next'), array('read', 'row', 'done')));

    $out[] = array('key' => 'stock_event', 'category' => 'sales', 'icon' => 'bi-box-seam',
        'title' => lang('Task when stock runs low'),
        'help' => lang('A product that falls to its minimum, or to the shop\'s low-stock threshold, becomes a task to restock it.'),
        'boxes' => array('start' => $on('stock.low'), 'task' => $task(lang('Restock {{record_title}}'), 'high')),
        'edges' => array(array('start', 'task', 'next')));

    // A line for each task that goes past its due date.
    $out[] = array('key' => 'overdue_event', 'category' => 'team', 'icon' => 'bi-alarm',
        'title' => lang('Overdue tasks to the channel'),
        'help' => lang('A line in the channel for each of its tasks that goes past its due date.'),
        'boxes' => array('start' => $on('workspace.task.overdue', array('channel_id' => $channel)), 'tell' => $tell(lang('Overdue: {{record}}'))),
        'edges' => array(array('start', 'tell', 'next')));

    // An approval request approved: the next step as a task.
    $out[] = array('key' => 'approval_event', 'category' => 'team', 'icon' => 'bi-patch-check',
        'title' => lang('Next task when approved'),
        'help' => lang('When an approval request of the channel is approved, a task for the next step is opened for you.'),
        'boxes' => array('start' => $on('workspace.approval.decided', array('status' => 'approved', 'channel_id' => $channel)),
            'task' => $task(lang('Next step: {{record_title}}'), 'normal')),
        'edges' => array(array('start', 'task', 'next')));

    // A week after delivery the customer has used what came: a task to ask
    // how it went and for a review (the delay box waits at most 90 days).
    $out[] = array('key' => 'review_request', 'category' => 'sales', 'icon' => 'bi-star',
        'title' => lang('Ask for a review after delivery'),
        'help' => lang('A week after an order is delivered, a task to ask the customer how it went and for a review.'),
        'boxes' => array(
            'start' => $on('order.delivered'),
            'wait'  => array('kind' => 'delay', 'config' => array('amount' => 7, 'unit' => 'days')),
            'ask'   => $task(lang('Ask the customer for a review of {{record_title}}'), 'normal'),
        ),
        'edges' => array(array('start', 'wait', 'next'), array('wait', 'ask', 'done')));

    // Restocking asked first: an order to the supplier spends money, so
    // somebody approves it before the task to place it opens.
    $out[] = array('key' => 'restock_approval', 'category' => 'sales', 'icon' => 'bi-cart-check',
        'title' => lang('Restock after approval'),
        'help' => lang('When a product runs low, asks in a channel whether to order more; approved, a task to order it opens.'),
        'boxes' => array(
            'start' => $on('stock.low'),
            'ask'   => array('kind' => 'approval', 'config' => array('channel_id' => $channel, 'title' => lang('Order more of {{record_title}}?'),
                'text' => lang('{{record_title}} is running low. Approve to order more, or reject to leave it as it is.'),
                'approvers' => array($me), 'rule' => 'any', 'closes_in' => 48),
                'settings' => array(array('channel', 'channel_id'), array('person', 'approvers'))),
            'order' => $task(lang('Order more of {{record_title}}'), 'high'),
            'left'  => array('kind' => 'notify', 'config' => array('user_ids' => array($me),
                'text' => lang('Not ordering more of {{record_title}} for now.')), 'setting' => array('person', 'user_ids')),
            'late'  => array('kind' => 'notify', 'config' => array('user_ids' => array($me),
                'text' => lang('Nobody decided in time whether to order more of {{record_title}}.')), 'setting' => array('person', 'user_ids')),
        ),
        'edges' => array(array('start', 'ask', 'next'), array('ask', 'order', 'approved'), array('ask', 'left', 'rejected'),
            array('ask', 'late', 'expired')));

    // A return to handle within two days, said in the channel; the person
    // is told when the task is still open by then.
    $out[] = array('key' => 'return_task', 'category' => 'sales', 'icon' => 'bi-arrow-return-left',
        'title' => lang('Handle a return'),
        'help' => lang('A requested return becomes a task due in two days and a line in the channel; you are told if it is still open then.'),
        'boxes' => array(
            'start'  => $on('order.return.requested'),
            'handle' => array('kind' => 'task', 'config' => array('title' => lang('Handle the return of {{record_title}}'),
                'description' => '{{record}}' . "\n" . '{{record_link}}', 'assignees' => array($me), 'due_in' => 2, 'priority' => 'high', 'timeout' => 48),
                'setting' => array('person', 'assignees')),
            'tell'   => $tell(lang('A return was requested: {{record}}')),
            'late'   => array('kind' => 'notify', 'config' => array('user_ids' => array($me),
                'text' => lang('The return of {{record_title}} is still not handled after two days.')), 'setting' => array('person', 'user_ids')),
        ),
        'edges' => array(array('start', 'handle', 'next'), array('start', 'tell', 'next'), array('handle', 'late', 'timeout')));

    // A cancelled booking leaves a free slot and a guest who may still
    // come: a line in the channel and a task to offer another time.
    $out[] = array('key' => 'booking_cancelled', 'category' => 'sales', 'icon' => 'bi-calendar-x',
        'title' => lang('Rebook a cancelled booking'),
        'help' => lang('When a booking is cancelled, a line in the channel and a task to offer the guest another time.'),
        'boxes' => array(
            'start' => $on('booking.cancelled'),
            'tell'  => $tell(lang('A booking was cancelled: {{record}}')),
            'offer' => $task(lang('Offer another time for {{record_title}}'), 'normal'),
        ),
        'edges' => array(array('start', 'tell', 'next'), array('start', 'offer', 'next')));

    // A cancelled order, by the customer or the shop: a line in the
    // channel and a task to find out why and win the customer back.
    $out[] = array('key' => 'order_cancelled', 'category' => 'sales', 'icon' => 'bi-bag-x',
        'title' => lang('Follow up a cancelled order'),
        'help' => lang('When an order is cancelled, a line in the channel and a task to find out why and help the customer.'),
        'boxes' => array(
            'start' => $on('order.cancelled'),
            'tell'  => $tell(lang('An order was cancelled: {{record}}')),
            'ask'   => $task(lang('Follow up the cancellation of {{record_title}}'), 'normal'),
        ),
        'edges' => array(array('start', 'tell', 'next'), array('start', 'ask', 'next')));

    // A day before a confirmed booking the host is told and the guest gets
    // a reminder. The booking is read again after the wait: one cancelled
    // or no longer confirmed meanwhile is not reminded, and the texts give
    // the start it has then. They say "tomorrow", so they go only when the
    // booking is on the next day: a run whose wait ended while the scheduled
    // task stood still goes on days later, and a booking made for today does
    // not wait at all. The box eve holds the booking's start less a day. The
    // wait moves with a booking moved meanwhile, earlier or later
    // (fn/booking_flow_wait.php). A move it could not follow is seen by same,
    // whose arrow leads back to the first read, to wait again.
    $read = function () {
        return array('kind' => 'record_get', 'config' => array('record' => 'booking', 'id' => '{{trigger.record_id}}'));
    };
    $out[] = array('key' => 'booking_reminder', 'category' => 'sales', 'icon' => 'bi-calendar-check',
        'title' => lang('Booking reminder'),
        'help' => lang('A day before a confirmed booking, the person who hosts it is told and the guest gets a reminder e-mail.'),
        'boxes' => array(
            'start' => $on('booking.confirmed'),
            'read'  => $read(),
            'wait'  => array('kind' => 'delay', 'config' => array('mode' => 'until', 'at' => '{{node.read.start}}', 'amount' => 1, 'unit' => 'days')),
            'again' => $read(),
            'still' => array('kind' => 'condition', 'config' => array('rule' => array('type' => 'value', 'ref' => '{{node.again.status}}', 'op' => 'eq', 'value' => 'confirmed'))),
            'same'  => array('kind' => 'condition', 'config' => array('rule' => array('type' => 'value', 'ref' => '{{node.kept.value}}', 'op' => 'eq', 'value' => '1'))),
            'kept'  => array('kind' => 'value', 'config' => array('rule' => 'compare', 'a' => '{{node.again.start}}', 'op' => 'eq', 'b' => '{{node.read.start}}')),
            'ahead' => array('kind' => 'condition', 'config' => array('rule' => array('type' => 'value', 'ref' => '{{node.today.value}}', 'op' => 'eq', 'value' => '1'))),
            'eve'   => array('kind' => 'value', 'config' => array('rule' => 'add_days', 'a' => '{{node.again.start}}', 'b' => '-1')),
            'today' => array('kind' => 'value', 'config' => array('rule' => 'compare', 'a' => '{{node.eve.value}}', 'op' => 'contains', 'b' => '{{date}}')),
            'host'  => array('kind' => 'notify', 'config' => array('user_ids' => array($me),
                'text' => lang('Tomorrow at {{node.again.start}}: {{record}}')), 'setting' => array('person', 'user_ids')),
            'guest' => array('kind' => 'email', 'config' => array('to' => '', 'recipient' => 'record_person', 'purpose' => 'info', 'page_id' => 0,
                'subject' => lang('A reminder of your booking tomorrow'),
                'body' => lang('Hello {{node.again.name}},') . "\n\n" . lang('This is a reminder of your booking for {{node.again.service}} on {{node.again.start}}. We look forward to seeing you.'))),
        ),
        'edges' => array(array('start', 'read', 'next'), array('read', 'wait', 'done'), array('wait', 'again', 'done'), array('again', 'still', 'done'),
            array('still', 'same', 'yes'), array('same', 'read', 'no', 10), array('same', 'ahead', 'yes'), array('ahead', 'host', 'yes'), array('ahead', 'guest', 'yes')));

    // A failed run of a flow of the team's channel, said in that channel
    // with the flow, the box and what went wrong. The start is narrowed to
    // the channel the line goes to, so a private channel's run is never
    // told in another.
    $out[] = array('key' => 'failed_runs', 'category' => 'team', 'icon' => 'bi-exclamation-octagon',
        'title' => lang('Failed runs to the team'),
        'help' => lang('When a run of one of the channel\'s flows fails, a line in the channel names the flow, the box and what went wrong.'),
        'boxes' => array(
            'start' => $on('workspace.flow.run.failed', array('channel_id' => $channel)) + array('setting' => array('channel', 'channel_id')),
            'tell'  => array('kind' => 'post', 'config' => array('channel_id' => $channel,
                'body' => lang('A run failed: {{record_title}} (run {{trigger.run_id}}). {{message}}')), 'setting' => array('channel', 'channel_id')),
        ),
        'edges' => array(array('start', 'tell', 'next')));

    // An invoice past its due date: a task to collect it that waits seven
    // days; still open by then, the person is told. No box reads an
    // invoice, so the task is the payment's mark: done once it is paid.
    $out[] = array('key' => 'invoice_overdue_follow_up', 'category' => 'sales', 'icon' => 'bi-receipt',
        'title' => lang('Follow up an overdue invoice'),
        'help' => lang('When an invoice becomes overdue, a task to collect it; you are told if it is still not collected seven days later.'),
        'boxes' => array(
            'start'   => $on('erp.invoice.overdue'),
            'collect' => array('kind' => 'task', 'config' => array('title' => lang('Overdue, collect it: {{record_title}}'),
                'description' => '{{record}}' . "\n" . lang('Due on {{trigger.due_date}}, {{trigger.days_overdue}} days overdue.') . "\n" . '{{record_link}}',
                'assignees' => array($me), 'due_in' => 7, 'priority' => 'high', 'timeout' => 168), 'setting' => array('person', 'assignees')),
            'late'    => array('kind' => 'notify', 'config' => array('user_ids' => array($me),
                'text' => lang('Overdue and still not collected after seven days: {{record_title}}')), 'setting' => array('person', 'user_ids')),
        ),
        'edges' => array(array('start', 'collect', 'next'), array('collect', 'late', 'timeout')));

    // A review of two stars or fewer: a task to answer it and a line in the
    // channel. A review without stars has no rating, which is never "2 or
    // less" (ws_flow_condition_value_holds()).
    $out[] = array('key' => 'low_review', 'category' => 'sales', 'icon' => 'bi-star-half',
        'title' => lang('Answer a low review'),
        'help' => lang('When a product gets a review of two stars or fewer, a task to answer it and a line in the channel.'),
        'boxes' => array(
            'start'  => $on('product.review.created'),
            'low'    => array('kind' => 'condition', 'config' => array('rule' => array('type' => 'value', 'ref' => '{{trigger.rating}}', 'op' => 'lte', 'value' => '2'))),
            'answer' => $task(lang('Answer the low review of {{record_title}}'), 'high'),
            'tell'   => $tell(lang('A review of {{trigger.rating}} stars was written: {{record}}')),
        ),
        'edges' => array(array('start', 'low', 'next'), array('low', 'answer', 'yes'), array('low', 'tell', 'yes')));

    // A subscription whose renewal payment failed: the person is told and a
    // task to contact the customer opens (the record is the contact).
    $out[] = array('key' => 'subscription_failed', 'category' => 'sales', 'icon' => 'bi-credit-card-2-back',
        'title' => lang('Failed subscription payment'),
        'help' => lang('When a subscription renewal payment fails, you are told and a task to contact the customer opens.'),
        'boxes' => array(
            'start'   => $on('subscription.failed'),
            'told'    => array('kind' => 'notify', 'config' => array('user_ids' => array($me),
                'text' => lang('A subscription renewal payment failed: {{record}}')), 'setting' => array('person', 'user_ids')),
            'contact' => $task(lang('Get in touch about the failed subscription payment: {{record_title}}'), 'high'),
        ),
        'edges' => array(array('start', 'told', 'next'), array('start', 'contact', 'next')));

    // A cart quote not ordered two days after it was made: a task to call
    // the customer. The quote is read after the wait, so one ordered,
    // cancelled or past its last day meanwhile opens no task.
    $out[] = array('key' => 'cart_quote_follow_up', 'category' => 'sales', 'icon' => 'bi-cart3',
        'title' => lang('Follow up a cart quote'),
        'help' => lang('Two days after a cart quote is made, a task to call the customer when it is still open and not ordered.'),
        'boxes' => array(
            'start' => $on('cart_quote.created'),
            'wait'  => array('kind' => 'delay', 'config' => array('amount' => 2, 'unit' => 'days')),
            'read'  => array('kind' => 'record_get', 'config' => array('record' => 'cart_quote', 'id' => '{{trigger.record_id}}')),
            'open'  => array('kind' => 'condition', 'config' => array('rule' => array('type' => 'value', 'ref' => '{{node.read.status}}', 'op' => 'eq', 'value' => 'open'))),
            'call'  => $task(lang('Call the customer about {{record_title}}'), 'normal'),
        ),
        'edges' => array(array('start', 'wait', 'next'), array('wait', 'read', 'done'), array('read', 'open', 'done'), array('open', 'call', 'yes')));

    // A page or collection record past its review date: a task for the
    // item's person, the one the event names; the person asked in the setup
    // gets it when the item has nobody on the team.
    $out[] = array('key' => 'content_review_due', 'category' => 'site', 'icon' => 'bi-calendar-check',
        'title' => lang('A page is due for review'),
        'help' => lang('When a page or collection record passes its review date, a task to read it again opens for its person.'),
        'boxes' => array(
            'start'  => $on('content.review_due'),
            'review' => array('kind' => 'task', 'config' => array('title' => lang('Review {{trigger.name}}'),
                'description' => lang('Read it again and mark it reviewed on the Content review screen. Its review date was {{trigger.review_on}}.') . "\n" . '{{record_link}}',
                'assign' => 'event_person', 'fallback' => array($me), 'due_in' => 7, 'priority' => 'normal'),
                'setting' => array('person', 'fallback')),
        ),
        'edges' => array(array('start', 'review', 'next')));

    // Incoming forms sorted by Pinegrap AI from their answers: a task for a
    // sales question, another for a support request, spam ends, and a form
    // it cannot place is told to the person so none is lost. The AI box
    // refuses to publish while Pinegrap AI is not set up, so until it is
    // the template is listed as not usable.
    $out[] = array('key' => 'form_sort', 'category' => 'site', 'icon' => 'bi-funnel',
        'title' => lang('Sort incoming forms'),
        'help' => lang('Pinegrap AI reads each submitted form and opens a task for sales or for support; spam ends there.'),
        'boxes' => array(
            'start'   => $on('form.submitted'),
            'read'    => array('kind' => 'record_get', 'config' => array('record' => 'form', 'id' => '{{trigger.record_id}}')),
            'sort'    => array('kind' => 'ai', 'config' => array('mode' => 'classify',
                'prompt' => lang('Sort this submitted web form. Sales: a question about buying, prices or an offer. Support: help with something already bought or in use. Spam: advertising, nonsense or anything not meant for us.'),
                'text' => '{{node.read.answers}}', 'classes' => array(lang('Sales'), lang('Support'), lang('Spam')), 'closes_in' => 24)),
            'sales'   => $task(lang('Answer the sales question: {{record_title}}'), 'high'),
            'support' => $task(lang('Answer the support request: {{record_title}}'), 'normal'),
            'spam'    => array('kind' => 'end', 'config' => array()),
            'unsure'  => array('kind' => 'notify', 'config' => array('user_ids' => array($me),
                'text' => lang('Pinegrap AI could not sort a submitted form: {{record}}')), 'setting' => array('person', 'user_ids')),
        ),
        'edges' => array(array('start', 'read', 'next'), array('read', 'sort', 'done'), array('sort', 'sales', 'class_1'),
            array('sort', 'support', 'class_2'), array('sort', 'spam', 'class_3'), array('sort', 'unsure', 'other')));

    // Submitted forms sorted by Pinegrap AI, each on its own path, and none
    // forgotten: every path opens a task that waits two days, and one still
    // open then reminds its person and tells the manager. The manager is
    // whoever uses the template; the setup asks who does the tasks. A
    // complaint nobody decided on in time, or whose approval could not be
    // asked, opens its task all the same, and a sale whose sender is no
    // contact yet keeps its task without a channel. The sender reads the
    // mail, so its words are in the site's language, never the panel's.
    $follow = function ($title, $priority) use ($me) {
        return array('kind' => 'task', 'config' => array('title' => $title, 'description' => '{{record}}' . "\n" . '{{record_link}}',
            'assignees' => array($me), 'due_in' => 2, 'priority' => $priority, 'timeout' => 48), 'setting' => array('person', 'assignees'));
    };
    $out[] = array('key' => 'form_triage', 'category' => 'site', 'icon' => 'bi-signpost-split',
        'title' => lang('Message triage with a follow-up'),
        'help' => lang('Pinegrap AI sorts each submitted form into a sale, a request for help or a complaint. Each becomes a task, you approve the complaints first, and you are told what is still open after two days.'),
        'boxes' => array(
            'start'     => $on('form.submitted'),
            'read'      => array('kind' => 'record_get', 'config' => array('record' => 'form', 'id' => '{{trigger.record_id}}')),
            'sort'      => array('kind' => 'ai', 'config' => array('mode' => 'classify',
                'prompt' => lang('Sort this submitted web form. Sale: a question about buying, prices or an offer. Help: a question about something already bought or in use. Complaint: somebody unhappy with a product, a service or a person.'),
                'text' => '{{node.read.answers}}', 'classes' => array(lang('Sale'), lang('Help'), lang('Complaint')), 'closes_in' => 24)),
            'lead'      => array('kind' => 'lead', 'config' => array('private' => false, 'user_ids' => array())),
            'sale'      => $follow(lang('Answer the sales question: {{record_title}}'), 'high'),
            'mail'      => array('kind' => 'email', 'config' => array('to' => '', 'recipient' => 'record_person', 'purpose' => 'info', 'page_id' => 0,
                'subject' => lang('We received your message'),
                'body' => lang('Hello,') . "\n\n" . lang('Thank you for writing to us. We received your message and will answer soon.'))),
            'help'      => $follow(lang('Answer the support request: {{record_title}}'), 'normal'),
            'ask'       => array('kind' => 'approval', 'config' => array('channel_id' => $channel, 'title' => lang('Take up the complaint? {{record_title}}'),
                'text' => '{{record}}' . "\n" . lang('Approve it to open a task for it.'), 'approvers' => array($me), 'rule' => 'any', 'closes_in' => 48),
                'setting' => array('channel', 'channel_id')),
            'unsure'    => array('kind' => 'notify', 'config' => array('user_ids' => array($me),
                'text' => lang('Pinegrap AI could not sort a submitted form: {{record}}')), 'setting' => array('person', 'user_ids')),
            'complaint' => $follow(lang('Settle the complaint: {{record_title}}'), 'high'),
            'closed'    => array('kind' => 'end', 'config' => array()),
            'remind'    => array('kind' => 'notify', 'config' => array('user_ids' => array($me),
                'text' => lang('Your task for {{record}} is still open after two days.')), 'setting' => array('person', 'user_ids')),
            'manager'   => array('kind' => 'notify', 'config' => array('user_ids' => array($me),
                'text' => lang('Nobody has finished the task for {{record}} in two days.'))),
        ),
        'edges' => array(array('start', 'read', 'next'), array('read', 'sort', 'done'),
            array('sort', 'lead', 'class_1'), array('sort', 'sale', 'class_1'),
            array('sort', 'mail', 'class_2'), array('sort', 'help', 'class_2'),
            array('sort', 'ask', 'class_3'), array('sort', 'unsure', 'other'), array('lead', 'closed', 'failed'),
            array('ask', 'complaint', 'approved'), array('ask', 'complaint', 'expired'), array('ask', 'complaint', 'failed'),
            array('ask', 'closed', 'rejected'),
            array('sale', 'remind', 'timeout'), array('help', 'remind', 'timeout'), array('complaint', 'remind', 'timeout'),
            array('sale', 'manager', 'timeout'), array('help', 'manager', 'timeout'), array('complaint', 'manager', 'timeout')));

    // The rows of a Data table planned as posts, once a week: each is
    // drafted by Pinegrap AI, marked and linked in its row, and asked about
    // in the channel. An approved one is marked and its link told; any other
    // end opens a task. A row waits for the one before it, its approval
    // included: five rows of at most six hours to write and a day to answer
    // each end before the next Monday reads the planned rows again. The post
    // is read by visitors, so what the model is told stands in the site's
    // language.
    $brief = pg_site_lang(function () {
        return lang('Write a post for the site about this topic of the content calendar:');
    });
    $out[] = array('key' => 'content_calendar', 'category' => 'site', 'icon' => 'bi-calendar2-week',
        'title' => lang('Content calendar from a table'),
        'help' => lang('Each Monday Pinegrap AI drafts a post for up to five planned rows of a Data table. The row keeps the link, you approve the draft in the channel, and a draft that is not approved becomes a task.'),
        'roles' => array(
            'topic'    => array('label' => lang('Topic'), 'types' => array('text')),
            'link'     => array('label' => lang('Link of the draft'), 'types' => array('text')),
            'status'   => array('label' => lang('Status'), 'types' => array('status')),
            'planned'  => array('label' => lang('Planned'), 'of' => 'status'),
            'drafted'  => array('label' => lang('Drafted'), 'of' => 'status'),
            'approved' => array('label' => lang('Approved'), 'of' => 'status'),
        ),
        'boxes' => array(
            'start'    => $start($monday, '08:00', 'weekly', 1, array(1)),
            'read'     => array('kind' => 'rows_get', 'config' => array('table_id' => 0, 'where' => '', 'limit' => 5),
                'settings' => array(array('table', 'table_id'), array('roles', 'where',
                    '[{"column":{{role.status}},"op":"eq","value":"{{role.planned}}"},{"column":{{role.topic}},"op":"not_empty","value":""}]'))),
            'each'     => array('kind' => 'for_each', 'config' => array('mode' => 'list', 'list' => '{{node.read.rows}}', 'path' => '', 'fields' => array('row_id')),
                'setting' => array('roles', 'fields', array('row_id', 'cell_{{role.topic}}'))),
            'write'    => array('kind' => 'write_post', 'config' => array('home' => 0, 'prompt' => $brief, 'publish' => false, 'closes_in' => 6),
                'settings' => array(array('roles', 'prompt', $brief . "\n" . '{{node.each.cell_{{role.topic}}}}'), array('place', 'home'))),
            'drafted'  => array('kind' => 'row_set', 'config' => array('table_id' => 0, 'by' => 'id', 'row' => '{{node.each.row_id}}', 'cells' => ''),
                'settings' => array(array('table', 'table_id'), array('roles', 'cells', '{"{{role.status}}":"{{role.drafted}}","{{role.link}}":"{{node.write.link}}"}'))),
            'ask'      => array('kind' => 'approval', 'config' => array('channel_id' => $channel, 'title' => lang('Approve the draft “{{node.write.title}}”'),
                'text' => lang('Pinegrap AI drafted it from the content calendar. Read it here:') . ' {{node.write.link}}',
                'approvers' => array($me), 'rule' => 'any', 'closes_in' => 24), 'settings' => array(array('channel', 'channel_id'), array('person', 'approvers'))),
            'approved' => array('kind' => 'row_set', 'config' => array('table_id' => 0, 'by' => 'id', 'row' => '{{node.each.row_id}}', 'cells' => ''),
                'settings' => array(array('table', 'table_id'), array('roles', 'cells', '{"{{role.status}}":"{{role.approved}}"}'))),
            'rework'   => array('kind' => 'task_open', 'config' => array('title' => lang('Work on the draft “{{node.write.title}}”'),
                'description' => lang('It was not approved. A reason, when one was given, stands with the request in the channel.') . "\n" . '{{node.write.link}}',
                'assignees' => array($me), 'channel_id' => 0, 'due_in' => 2, 'priority' => 'normal'), 'setting' => array('person', 'assignees')),
            'tell'     => array('kind' => 'post', 'config' => array('channel_id' => $channel, 'body' => lang('Approved for the content calendar: {{node.write.title}}') . "\n" . '{{node.write.link}}'),
                'setting' => array('channel', 'channel_id')),
            'done'     => array('kind' => 'for_each_end', 'config' => array('for_each' => 'each', 'collect' => '')),
            'check'    => array('kind' => 'condition', 'config' => array('rule' => array('type' => 'value', 'ref' => '{{node.done.failed}}', 'op' => 'neq', 'value' => '0'))),
            'missed'   => array('kind' => 'notify', 'config' => array('user_ids' => array($me),
                'text' => lang('{{node.done.failed}} rows of the content calendar could not be finished. The run says why.')), 'setting' => array('person', 'user_ids')),
        ),
        'edges' => array(array('start', 'read', 'next'), array('read', 'each', 'done'), array('each', 'write', 'each'), array('write', 'drafted', 'done'),
            array('drafted', 'ask', 'done'), array('ask', 'approved', 'approved'), array('approved', 'tell', 'done'),
            array('ask', 'rework', 'rejected'), array('ask', 'rework', 'expired'), array('ask', 'rework', 'withdrawn'), array('ask', 'rework', 'failed'),
            array('tell', 'done', 'done'), array('tell', 'done', 'failed'), array('rework', 'done', 'done'), array('done', 'check', 'done'), array('check', 'missed', 'yes')));

    // The templates a scheduled action has no form for: tasks that wait for
    // each other, a wait between them, approvals and their outcomes.

    // A new customer welcomed, then asked three days later how it is going;
    // the person is told when that follow-up is not done within two days.
    $out[] = array('key' => 'new_customer', 'category' => 'sales', 'icon' => 'bi-person-plus',
        'title' => lang('New customer'),
        'help' => lang('A welcome task, a follow-up three days after it is done, and a word to you when the follow-up waits over two days.'),
        'boxes' => array(
            'start'   => array('kind' => 'manual', 'config' => array('subject' => '')),
            'welcome' => array('kind' => 'task', 'config' => array('title' => lang('Welcome the new customer'),
                'description' => lang('Call or write to say welcome, and note what they need.'), 'assignees' => array($me), 'due_in' => 1, 'priority' => 'high'),
                'setting' => array('person', 'assignees')),
            'wait'    => array('kind' => 'delay', 'config' => array('amount' => 3, 'unit' => 'days')),
            'follow'  => array('kind' => 'task', 'config' => array('title' => lang('Ask the customer how it is going'), 'description' => '',
                'assignees' => array($me), 'due_in' => 2, 'timeout' => 48), 'setting' => array('person', 'assignees')),
            'late'    => array('kind' => 'notify', 'config' => array('user_ids' => array($me),
                'text' => lang('Nobody has asked the new customer how it is going yet.')), 'setting' => array('person', 'user_ids')),
        ),
        'edges' => array(array('start', 'welcome', 'next'), array('welcome', 'wait', 'done'), array('wait', 'follow', 'done'),
            array('follow', 'late', 'timeout')));

    // A quote approved in a channel, with a next step for each way the
    // request ends; a withdrawn request ends the flow.
    $out[] = array('key' => 'quote_approval', 'category' => 'sales', 'icon' => 'bi-file-earmark-check',
        'title' => lang('Quote approval'),
        'help' => lang('Asks for a quote to be approved within two days, then opens the next task: send it, or rework it.'),
        'boxes' => array(
            'start'  => array('kind' => 'manual', 'config' => array('subject' => '')),
            'ask'    => array('kind' => 'approval', 'config' => array('channel_id' => $channel, 'title' => lang('Approve this quote'),
                'text' => lang('Please look at the quote and approve or reject it.'), 'approvers' => array($me), 'rule' => 'any', 'closes_in' => 48),
                'settings' => array(array('channel', 'channel_id'), array('person', 'approvers'))),
            'send'   => array('kind' => 'task_open', 'config' => array('title' => lang('Send the approved quote to the customer'), 'description' => '',
                'assignees' => array($me), 'channel_id' => 0, 'due_in' => 1, 'priority' => 'high'), 'setting' => array('person', 'assignees')),
            'rework' => array('kind' => 'task_open', 'config' => array('title' => lang('Rework the quote'), 'description' => '',
                'assignees' => array($me), 'channel_id' => 0, 'due_in' => 2, 'priority' => 'normal'), 'setting' => array('person', 'assignees')),
            'late'   => array('kind' => 'notify', 'config' => array('user_ids' => array($me), 'text' => lang('Nobody decided on the quote in time.')),
                'setting' => array('person', 'user_ids')),
            'gone'   => array('kind' => 'end', 'config' => array()),
        ),
        'edges' => array(array('start', 'ask', 'next'), array('ask', 'send', 'approved'), array('ask', 'rework', 'rejected'),
            array('ask', 'late', 'expired'), array('ask', 'gone', 'withdrawn')));

    // A text written, approved once the writing task is done, then
    // published; the writer is told when it is rejected.
    $out[] = array('key' => 'text_review', 'category' => 'team', 'icon' => 'bi-pencil-square',
        'title' => lang('Text review before publishing'),
        'help' => lang('A writing task, an approval once it is done, then a task to publish it; you are told when the text is rejected.'),
        'boxes' => array(
            'start'   => array('kind' => 'manual', 'config' => array('subject' => '')),
            'write'   => array('kind' => 'task', 'config' => array('title' => lang('Write the text'), 'description' => '',
                'assignees' => array($me), 'due_in' => 5, 'priority' => 'normal'), 'setting' => array('person', 'assignees')),
            'review'  => array('kind' => 'approval', 'config' => array('channel_id' => $channel, 'title' => lang('Approve the text for publishing'),
                'text' => lang('The writing task #{{node.write.task_id}} is done. Please read the text and approve or reject it.'),
                'approvers' => array($me), 'rule' => 'any', 'closes_in' => 72),
                'settings' => array(array('channel', 'channel_id'), array('person', 'approvers'))),
            'publish' => array('kind' => 'task_open', 'config' => array('title' => lang('Publish the approved text'), 'description' => '',
                'assignees' => array($me), 'channel_id' => 0, 'due_in' => 1, 'priority' => 'normal'), 'setting' => array('person', 'assignees')),
            'told'    => array('kind' => 'notify', 'config' => array('user_ids' => array($me), 'text' => lang('The text was not approved.')),
                'setting' => array('person', 'user_ids')),
        ),
        'edges' => array(array('start', 'write', 'next'), array('write', 'review', 'done'), array('review', 'publish', 'approved'),
            array('review', 'told', 'rejected')));

    // Goods received, started by hand when a delivery is due: the people
    // asked approve with how many arrived (the approval box's number
    // answer), and the count is told; a delivery not there is told too.
    // The number can then go into a stock table with a row box, whose table
    // and column only the person knows.
    $out[] = array('key' => 'goods_received', 'category' => 'sales', 'icon' => 'bi-truck',
        'title' => lang('Goods received'),
        'help' => lang('Asks whether a delivery arrived and how many came; the count is told, and so is a delivery that has not arrived.'),
        'boxes' => array(
            'start' => array('kind' => 'manual', 'config' => array('subject' => '')),
            'ask'   => array('kind' => 'approval', 'config' => array('channel_id' => $channel, 'title' => lang('Did the delivery arrive?'),
                'text' => lang('Approve with how many arrived, or reject when the delivery has not arrived.'),
                'approvers' => array($me), 'rule' => 'any', 'closes_in' => 24, 'answer' => 'number', 'answer_label' => lang('How many arrived?')),
                'settings' => array(array('channel', 'channel_id'), array('person', 'approvers'))),
            'got'   => $tell(lang('The delivery arrived: {{node.ask.answer_number}} received.')),
            'none'  => array('kind' => 'notify', 'config' => array('user_ids' => array($me), 'text' => lang('The delivery has not arrived.')),
                'setting' => array('person', 'user_ids')),
        ),
        'edges' => array(array('start', 'ask', 'next'), array('ask', 'got', 'approved'), array('ask', 'none', 'rejected')));

    // The cash in the till counted each evening: the count comes as the
    // approval's number answer, Calculate takes the expected amount (a
    // constants box the person sets) from it, and the manager is told when
    // the difference is not zero, or when nobody counted.
    if (function_exists('ws_flow_constants_normalize')) {
        $out[] = array('key' => 'cash_count', 'category' => 'sales', 'icon' => 'bi-cash-coin',
            'title' => lang('Daily cash count'),
            'help' => lang('Each evening asks for the counted cash; you are told when it differs from the expected amount, set in the Constants box.'),
            'boxes' => array(
                'start'    => $start($today, '19:00', 'daily') + array('setting' => array('time', 'time')),
                'ask'      => array('kind' => 'approval', 'config' => array('channel_id' => $channel, 'title' => lang('Today\'s cash count'),
                    'text' => lang('Count the cash in the till and approve with the amount.'),
                    'approvers' => array($me), 'rule' => 'any', 'closes_in' => 4, 'answer' => 'number', 'answer_label' => lang('Counted amount')),
                    'settings' => array(array('channel', 'channel_id'), array('person', 'approvers'))),
                'expected' => array('kind' => 'constants', 'config' => array('rows' => array(array('key' => 'expected', 'type' => 'number', 'value' => '0')))),
                'diff'     => array('kind' => 'value', 'config' => array('rule' => 'calculate', 'a' => '{{node.ask.answer_number}} - {{node.expected.expected}}', 'places' => 2)),
                'check'    => array('kind' => 'condition', 'config' => array('rule' => array('type' => 'value', 'ref' => '{{node.diff.value}}', 'op' => 'neq', 'value' => '0'))),
                'off'      => array('kind' => 'notify', 'config' => array('user_ids' => array($me),
                    'text' => lang('The cash count is off by {{node.diff.value}}: {{node.ask.answer_number}} counted, {{node.expected.expected}} expected.')),
                    'setting' => array('person', 'user_ids')),
                'late'     => array('kind' => 'notify', 'config' => array('user_ids' => array($me), 'text' => lang('Nobody counted the cash today.')),
                    'setting' => array('person', 'user_ids')),
            ),
            'edges' => array(array('start', 'ask', 'next'), array('ask', 'check', 'approved'), array('check', 'off', 'yes'), array('ask', 'late', 'expired')));
    }

    // Once a week the records a list page shows that are new since the last
    // run, sent to a contact group as one e-mail campaign; a week with no
    // new record ends before the e-mail box, so nothing is sent. Usable
    // while the person may send to a group and the site has a list page
    // open to everyone and a contact group (records_mail).
    $out[] = array('key' => 'post_digest', 'category' => 'site', 'icon' => 'bi-newspaper',
        'title' => lang('Digest of new posts'),
        'help' => lang('Once a week the new posts of a list go to a contact group in one e-mail; a week with none sends nothing.'),
        'boxes' => array(
            'start' => $start($tomorrow, '09:00', 'weekly', 1, array(1)) + array('settings' => array(array('day', 'days'), array('time', 'time'))),
            'read'  => array('kind' => 'list_records', 'config' => array('page_id' => 0, 'only_new' => 1), 'setting' => array('page', 'page_id')),
            'none'  => array('kind' => 'condition', 'config' => array('rule' => array('type' => 'value', 'ref' => '{{node.read.count}}', 'op' => 'eq', 'value' => '0'))),
            'stop'  => array('kind' => 'end', 'config' => array()),
            'mail'  => array('kind' => 'email', 'config' => array('to' => '', 'subject' => lang('New on our site this week'),
                'body' => lang('Here is what is new on our site this week.'), 'page_id' => 0, 'recipient' => 'group', 'purpose' => 'marketing',
                'group_id' => 0, 'records' => 'read'),
                'settings' => array(array('group', 'group_id'), array('subject', 'subject'))),
        ),
        'edges' => array(array('start', 'read', 'next'), array('read', 'none', 'done'), array('none', 'stop', 'yes'), array('none', 'mail', 'no')));

    // The ready flows with an assistant, in a group of their own.
    require_once(__DIR__ . '/flow_templates_ways.php');

    return array_merge($out, ws_flow_templates_ways($fill, array('today' => $today, 'tomorrow' => $tomorrow, 'monday' => $monday)), ws_flow_templates_assist($fill, array('today' => $today, 'tomorrow' => $tomorrow, 'monday' => $monday, 'month' => $first_of_month)));
}

/**
 * What a template's boxes need of the site and the person, read from its
 * graph: the event its start waits for (event:<key>), each count a
 * condition reads or a text writes as {{count:<key>}} (metric:<key>; a
 * text's count is read with its flow owner's rights like a condition's),
 * a start on somebody joining a channel
 * (join), a Pinegrap AI box (ai), a box that reads a list page's records
 * or sends to a contact group (records), a box that adds a row to a table
 * still to be chosen (form_rows), a box that writes a post (ai and posts), a
 * box that needs the Workspace (workspace). Pure.
 *
 * @param array $graph ws_flow_graph_normalize()
 * @return string[] in the graph's order, each once
 */
function ws_flow_template_needs($graph)
{
    $out = array();

    if (function_exists('ws_flow_graph_needs_workspace') && ws_flow_graph_needs_workspace($graph)) {
        $out[] = 'workspace';
    }

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $config = (array) ($node['config'] ?? array());
        $kind = (string) ($node['kind'] ?? '');

        if (($kind === 'event') && ((string) ($config['event'] ?? '') !== '')) {
            $out[] = 'event:' . $config['event'];
        } elseif ($kind === 'join') {
            $out[] = 'join';
        } elseif ($kind === 'ai') {
            $out[] = 'ai';
        } elseif ($kind === 'write_post') {
            array_push($out, 'ai', 'posts');
        } elseif (($kind === 'list_records') || (($kind === 'email') && ((string) ($config['recipient'] ?? '') === 'group'))) {
            $out[] = 'records';
        } elseif (($kind === 'row_add') && ((int) ($config['table_id'] ?? 0) <= 0)) {
            $out[] = 'form_rows';
        } elseif (($kind === 'condition') && ((string) ($config['rule']['type'] ?? '') === 'metric')) {
            $out[] = 'metric:' . (string) ($config['rule']['metric'] ?? '');
        }

        // The counts its texts write, in the form ws_scheduled_fill() reads.
        array_walk_recursive($config, function ($value) use (&$out) {
            if (is_string($value) && preg_match_all('/\{\{count:([a-z_]+)(?::\d+)?\}\}/', $value, $counts)) {
                foreach ($counts[1] as $key) {
                    $out[] = 'metric:' . $key;
                }
            }
        });
    }

    return array_values(array_unique($out));
}

/**
 * The module a site event or count belongs to, '' for one every site has
 * once it is up to date. Pure.
 *
 * @param string $need event:<key> | metric:<key>
 * @return string store | erp | ''
 */
function ws_flow_template_need_module($need)
{
    $key = (string) substr((string) $need, strpos((string) $need, ':') + 1);

    if (strpos($need, 'metric:') === 0) {
        return in_array($key, array('orders_new', 'orders_today', 'sales_today', 'stock_low'), true) ? 'store'
            : ((strpos($key, 'invoices_') === 0) ? 'erp' : '');
    }

    foreach (array('order.' => 'store', 'stock.' => 'store', 'inventory.' => 'store', 'marketplace.' => 'store', 'product.review.' => 'store',
        'cart_quote.' => 'store', 'subscription.' => 'store', 'shipment.' => 'store', 'credit.' => 'store', 'erp.' => 'erp') as $prefix => $module) {
        if (strpos($key, $prefix) === 0) {
            return $module;
        }
    }

    return '';
}

/**
 * Whether an event of another area's record (a calendar, a form, a contact)
 * is there only while the online store is on, as ws_events_catalog() lists
 * them. ws_flow_template_need_module() names the module whose own record an
 * event is about; these are not about an order. Pure.
 *
 * @param string $event
 * @return bool
 */
function ws_flow_template_store_event($event)
{
    return preg_match('/^(?:form\.paid|application\..+|calendar_event\..+|calendar_day\.closed|ticket\.checked_in|customer\.(?:rhythm_stage_changed|reorder_due)|referral\.rewarded)$/', (string) $event) === 1;
}

/**
 * The one sentence a template that cannot be used on this site shows: what
 * must be turned on, set up or made to use it.
 *
 * @param string $code   workspace | store | erp | ai | posts | records |
 *                       form_rows | roles | update, or one of ws_flow_starts_off()
 * @param string $detail for posts why there is no place (ws_step_post_box_empty()),
 *                       for roles the columns asked (ws_flow_template_roles_names())
 * @return string
 */
function ws_flow_template_unusable_reason($code, $detail = '')
{
    // A start the site offers and never raises says what to set.
    if (ws_flow_start_off_text($code) !== '') {
        return ws_flow_start_off_text($code);
    }

    switch ((string) $code) {
        case 'workspace':
            return lang('Turn on the Workspace to use this template.');
        case 'store':
            return lang('Turn on the online store to use this template.');
        case 'erp':
            return lang('Turn on the ERP module to use this template.');
        case 'ai':
            return lang('Set up Pinegrap AI to use this template.');
        case 'posts':
            return ((string) $detail !== '') ? (string) $detail : lang('Give Pinegrap AI a place to write posts in to use this template.');
        case 'roles':
            return lang(array('string' => 'Make a Data table with a column for each of these to use this template: {var:1}.', 'vars' => (string) $detail));
        case 'records':
            return lang('Make a list page open to everyone and a contact group to use this template.');
        case 'form_rows':
            return lang('Make a form, and a Data table with a record link column that takes submitted forms, to use this template.');
        case 'hand_group':
            return lang('Make a contact group filled by hand to use this template.');
        case 'assist':
            return lang('Turn on “Assistant jobs in flows” in Site Settings to use this template.');
        case 'assist_level':
            return lang('Set the “Highest level” of “Assistant jobs in flows” in Site Settings to “Proposes” to use this template.');
    }

    return lang('Update the site to use this template: what it needs is not installed yet.');
}

/**
 * Whether a template can be used here: ok; hidden when it needs an event or
 * a count the site has but the person may not read (a built-in template is
 * left out then, as before; a saved one is kept, publish decides); off when
 * the site lacks what one of its boxes needs, or never raises its start,
 * with the code of the first
 * such need and its sentence. A fill without site_events or site_metrics
 * counts a missing event or count as the person's (hidden). Pure.
 *
 * @param array $template ws_flow_template_build() entry
 * @param array $fill     events, metrics (the person's), site_events,
 *                        site_metrics (the site's, optional), starts_off
 *                        (ws_flow_starts_off(), none when not given), join,
 *                        recap_ai, posts_why (no place when not given),
 *                        records_mail, form_rows, tables, modules (store, erp: bool
 *                        each, on when not given), workspace (on when not
 *                        given)
 * @return array state (ok | hidden | off), code, reason
 */
function ws_flow_template_usable($template, $fill)
{
    $saved = ((string) ($template['category'] ?? '') === 'saved') || isset($template['saved']);
    $modules = (array) ($fill['modules'] ?? array());
    $off = '';

    foreach (ws_flow_template_needs($template['graph'] ?? array()) as $need) {
        $code = '';

        if ($need === 'workspace') {
            $code = (!array_key_exists('workspace', $fill) || !empty($fill['workspace'])) ? '' : 'workspace';
        } elseif ($need === 'join') {
            $code = !empty($fill['join']) ? '' : 'update';
        } elseif ($need === 'ai') {
            $code = !empty($fill['recap_ai']) ? '' : 'ai';
        } elseif ($need === 'records') {
            $code = !empty($fill['records_mail']) ? '' : 'records';
        } elseif ($need === 'form_rows') {
            $code = !empty($fill['form_rows']) ? '' : 'form_rows';
        } elseif ($need === 'posts') {
            $code = ((string) ($fill['posts_why'] ?? '-') === '') ? '' : 'posts';
        } else {
            $list = (strpos($need, 'event:') === 0) ? 'events' : 'metrics';
            $key = (string) substr($need, strpos($need, ':') + 1);

            if (in_array($key, (array) ($fill[$list] ?? array()), true)) {
                $code = ($list === 'events') ? (string) ($fill['starts_off'][$key] ?? '') : '';
                $off = ($off === '') ? $code : $off;
                continue;
            }

            if (!isset($fill['site_' . $list]) || in_array($key, (array) $fill['site_' . $list], true)) {
                if (!$saved) {
                    return array('state' => 'hidden', 'code' => '', 'reason' => '');
                }

                $code = ($list === 'events') ? (string) ($fill['starts_off'][$key] ?? '') : '';
                $off = ($off === '') ? $code : $off;
                continue;
            }

            $module = ws_flow_template_need_module($need);
            $module = (($module === '') && ws_flow_template_store_event($key)) ? 'store' : $module;
            $code = (($module !== '') && array_key_exists($module, $modules) && empty($modules[$module])) ? $module : 'update';
        }

        if (($code !== '') && ($off === '')) {
            $off = $code;
        }
    }

    // What a template says of itself that its boxes do not (`lack`), before
    // anything they do: the store that is off, not the group to make in it.
    $off = ((string) ($template['lack'] ?? '') !== '') ? (string) $template['lack'] : $off;
    $roles = ws_flow_template_roles_of($template);

    if (($off === '') && $roles && !ws_flow_template_roles_tables($template, $fill['tables'] ?? array())) {
        $off = 'roles';
    }

    $detail = ($off === 'roles') ? ws_flow_template_roles_names($roles) : (($off === 'posts') ? (string) ($fill['posts_why'] ?? '') : '');

    return ($off === '') ? array('state' => 'ok', 'code' => '', 'reason' => '')
        : array('state' => 'off', 'code' => $off, 'reason' => ws_flow_template_unusable_reason($off, $detail));
}

/**
 * The templates as the gallery and the API list them: those hidden from the
 * person left out (ws_flow_template_usable()), each other one with usable,
 * unusable_code and unusable_reason ('' while usable); one that asks which
 * column is which with the ids of the person's tables that have them
 * (tables), the only ones its setup offers. Pure.
 *
 * @param array[] $templates ws_flow_template_build() entries
 * @param array   $fill      see ws_flow_template_usable()
 * @return array[]
 */
function ws_flow_templates_marked($templates, $fill)
{
    $out = array();

    foreach ((array) $templates as $template) {
        $usable = ws_flow_template_usable($template, $fill);

        if ($usable['state'] === 'hidden') {
            continue;
        }

        unset($template['lack']);
        $out[] = array_merge($template, array(
            'usable'          => ($usable['state'] === 'ok'),
            'unusable_code'   => $usable['code'],
            'unusable_reason' => $usable['reason'],
        ), ws_flow_template_roles_of($template) ? array('tables' => ws_flow_template_roles_tables($template, $fill['tables'] ?? array())) : array());
    }

    return $out;
}

/**
 * One template from its boxes in order and its arrows: the boxes placed
 * left to right in columns of 256 canvas units (a 208 box and its gap),
 * the boxes that share a column (the follow-ups of one outcome) stacked
 * 112 apart. A box no arrow reaches (a value) stands under the box listed
 * before it. Pure.
 *
 * @param array $spec key, category, icon, title, help, boxes (id => kind,
 *                    config, setting [type, key] or settings, a list of
 *                    them; a roles setting has a third part, the box's
 *                    setting with {{role.<role>}} where the answer goes),
 *                    roles (role => label, and types, the column types it
 *                    takes, or of, the status role it is a choice of),
 *                    edges ([from, to, on])
 * @return array
 */
function ws_flow_template_build($spec)
{
    $depth = array();
    $rows = array();
    $nodes = array();
    $edges = array();
    $settings = array();
    $column = 0;

    // A fourth part makes it an arrow back, with the most times it is
    // taken; the box it leads to keeps its own place.
    foreach ($spec['edges'] as $edge) {
        if (!isset($edge[3])) {
            $depth[$edge[1]] = ($depth[$edge[0]] ?? 0) + 1;
        }

        $edges[] = array('from' => $edge[0], 'to' => $edge[1], 'on' => $edge[2]) + (isset($edge[3]) ? array('back' => (int) $edge[3]) : array());
    }

    foreach ($spec['boxes'] as $id => $box) {
        $column = $depth[$id] ?? $column;
        $row = $rows[$column] ?? 0;
        $rows[$column] = $row + 1;
        $nodes[] = array('id' => $id, 'kind' => $box['kind'], 'label' => '', 'x' => $column * 256, 'y' => $row * 112, 'config' => $box['config']);

        foreach (!empty($box['setting']) ? array($box['setting']) : (array) ($box['settings'] ?? array()) as $setting) {
            list($type, $key) = $setting;
            $settings[$type] = $settings[$type] ?? array('type' => $type, 'targets' => array());
            $settings[$type]['targets'][] = isset($setting[2]) ? array($id, $key, $setting[2]) : array($id, $key);
        }
    }

    if (isset($settings['roles'])) {
        foreach ($spec['roles'] as $role => $asked) {
            $settings['roles']['roles'][] = array('key' => $role) + $asked;
        }
    }

    $graph = ws_flow_graph_normalize(array('v' => 1, 'nodes' => $nodes, 'edges' => $edges, 'notes' => array())
        + (isset($spec['leave']) ? array('leave' => $spec['leave']) : array()));

    return array(
        'key'      => $spec['key'],
        'category' => $spec['category'],
        'title'    => $spec['title'],
        'help'     => $spec['help'],
        'icon'     => $spec['icon'],
        'start'    => $graph['nodes'][0]['kind'],
        'graph'    => $graph,
        'boxes'    => count($graph['nodes']),
        'threads'  => count(ws_flow_template_threads($graph)),
        'settings' => array_values($settings),
        'motion'   => ws_flow_template_motion($graph),
    ) + (isset($spec['lack']) ? array('lack' => $spec['lack']) : array());
}

/**
 * The values a template's boxes read from earlier boxes: one thread for
 * each {{node.<id>.<field>}} of a box's setting, from the box it names to
 * the box and setting that read it, in the graph's order. Pure.
 *
 * @param array $graph ws_flow_graph_normalize()
 * @return array[] from, to, key
 */
function ws_flow_template_threads($graph)
{
    $ids = array_column($graph['nodes'], 'id');
    $out = array();

    foreach ($graph['nodes'] as $node) {
        foreach ($node['config'] as $key => $value) {
            $texts = array();

            if (is_array($value)) {
                array_walk_recursive($value, function ($item) use (&$texts) {
                    $texts[] = $item;
                });
            } else {
                $texts[] = $value;
            }

            foreach ($texts as $text) {
                if (!is_string($text) || !preg_match_all(WS_STEP_VALUE_PATTERN, $text, $matches)) {
                    continue;
                }

                foreach (array_filter($matches[1], 'strlen') as $from) {
                    $thread = array('from' => $from, 'to' => $node['id'], 'key' => (string) $key);

                    if (in_array($from, $ids, true) && !in_array($thread, $out, true)) {
                        $out[] = $thread;
                    }
                }
            }
        }
    }

    return $out;
}

/**
 * When the parts of a template appear as it is placed, in milliseconds from
 * the start: the boxes one after another, 150 apart, each in 420; an arrow
 * grows in 200 once both its boxes are in; the threads draw after the last
 * arrow, 200 apart, each in 650; then the setup panel. Pure.
 *
 * @param array $graph ws_flow_graph_normalize()
 * @return array boxes [id, at, ms], arrows [edge (its index), at, ms],
 *               threads [from, to, key, at, ms], panel
 */
function ws_flow_template_motion($graph)
{
    $box_ms = 420;
    $box_gap = 150;
    $arrow_ms = 200;
    $thread_ms = 650;
    $thread_gap = 200;

    $boxes = array();
    $in = array();
    $end = 0;

    foreach ($graph['nodes'] as $n => $node) {
        $boxes[] = array('id' => $node['id'], 'at' => $n * $box_gap, 'ms' => $box_ms);
        $in[$node['id']] = $n * $box_gap + $box_ms;
        $end = max($end, $in[$node['id']]);
    }

    $arrows = array();

    foreach ($graph['edges'] as $index => $edge) {
        $at = max($in[$edge['from']] ?? 0, $in[$edge['to']] ?? 0);
        $arrows[] = array('edge' => $index, 'at' => $at, 'ms' => $arrow_ms);
        $end = max($end, $at + $arrow_ms);
    }

    $threads = array();
    $first = $end;

    foreach (ws_flow_template_threads($graph) as $n => $thread) {
        $at = $first + $n * $thread_gap;
        $threads[] = $thread + array('at' => $at, 'ms' => $thread_ms);
        $end = max($end, $at + $thread_ms);
    }

    return array('boxes' => $boxes, 'arrows' => $arrows, 'threads' => $threads, 'panel' => $end);
}

/**
 * The setup panel's answers checked, one for each setting of the template,
 * and given back as the boxes keep them: a channel id, people ids (at most
 * 20, each once), a time HH:MM, a web address, e-mail addresses joined by
 * ", ", a table id (its reach is checked by ws_flow_template_setup()), a
 * list page id, a contact group id, a subject of at most 250 characters,
 * a day of the week as a list of one (1-7), a form's page id, the answers
 * chosen for the columns as the cells of the row box
 * (ws_flow_template_cells_text()), a column or a choice for each role
 * (ws_flow_template_roles_check()). Answers to settings the
 * template does not have are dropped; an address whose domain has
 * non-ASCII letters is taken where a mail rule takes it
 * (ws_scheduled_address_ok()). Pure but for the address check.
 *
 * @param array $template ws_flow_templates() entry
 * @param array $answers  setting type => value
 * @return array ok, error, field (the setting refused), values (type => value)
 */
function ws_flow_template_answers_check($template, $answers)
{
    $answers = is_array($answers) ? $answers : array();
    $values = array();

    foreach ((array) ($template['settings'] ?? array()) as $setting) {
        $type = (string) $setting['type'];
        $given = $answers[$type] ?? null;
        $error = '';
        $value = null;

        switch ($type) {
            case 'channel':
                $value = is_scalar($given) ? (int) $given : 0;
                $error = ($value > 0) ? '' : lang('Choose the channel it writes in.');
                break;

            case 'person':
                $value = array();

                foreach ((is_array($given) ? $given : array()) as $id) {
                    $id = is_scalar($id) ? (int) $id : 0;

                    if ($id > 0 && !in_array($id, $value, true)) {
                        $value[] = $id;
                    }
                }

                if (empty($value)) {
                    $error = lang('Choose at least one person.');
                } elseif (count($value) > 20) {
                    $error = lang(array('string' => 'Choose at most {var:1} people.', 'vars' => 20));
                }
                break;

            case 'time':
                $error = lang('Give a time of day, such as 09:00.');

                if (is_string($given) && preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($given), $match)) {
                    $value = sprintf('%02d:%02d', (int) $match[1], (int) $match[2]);
                    $error = '';
                }
                break;

            case 'url':
                $value = is_string($given) ? trim($given) : '';
                $error = ((strlen($value) <= 2000) && preg_match('#^https?://[^\s/?\#]+#i', $value) && (filter_var($value, FILTER_VALIDATE_URL) !== false))
                    ? '' : lang('Give a web address that starts with http:// or https://.');
                break;

            case 'address':
                $addresses = ws_scheduled_addresses(is_string($given) ? $given : '');
                $value = implode(', ', $addresses['to']);
                $error = $addresses['error'];
                break;

            case 'table':
                $value = is_scalar($given) ? (int) $given : 0;
                $error = ($value > 0) ? '' : lang('Choose a table');
                break;

            // As long as a post box keeps its text (ws_flow_step_normalize()).
            case 'text':
                $value = is_string($given) ? trim($given) : '';
                $error = ($value === '') ? lang('Write the message to post.')
                    : ((mb_strlen($value) > 4000) ? lang(array('string' => 'The message is longer than {var:1} characters.', 'vars' => 4000)) : '');
                break;

            // Whether the page is open to everyone, and the group one the
            // person may send to, is checked when the flow is published.
            case 'page':
                $value = is_scalar($given) ? (int) $given : 0;
                $error = ($value > 0) ? '' : lang('Choose the list page whose records it sends.');
                break;

            case 'group':
                $value = is_scalar($given) ? (int) $given : 0;
                $error = ($value > 0) ? '' : lang('Choose a contact group');
                break;

            // As long as an e-mail box keeps its subject
            // (ws_step_config_normalize()).
            case 'subject':
                $value = is_string($given) ? trim(preg_replace('/\s+/u', ' ', $given)) : '';
                $error = ($value === '') ? lang('Write the subject of the e-mail.')
                    : ((mb_strlen($value) > 250) ? lang(array('string' => 'The subject is longer than {var:1} characters.', 'vars' => 250)) : '');
                break;

            // Kept as a weekly start keeps its days: a list.
            case 'day':
                $day = is_array($given) ? reset($given) : $given;
                $day = (is_scalar($day) && preg_match('/^[1-7]$/', trim((string) $day))) ? (int) $day : 0;
                $value = array($day);
                $error = ($day > 0) ? '' : lang('Choose the day of the week it runs on.');
                break;

            // Whether the person reads the form and it has the fields, and
            // the table the columns: ws_flow_template_form_refusal().
            case 'form':
                $value = is_scalar($given) ? (int) $given : 0;
                $error = ($value > 0) ? '' : lang('Choose the form.');
                break;

            case 'cells':
                $value = ws_flow_template_cells_text($template, $given);
                $error = ($value !== '') ? '' : lang('Choose an answer for at least one column.');
                break;

            // Whether the table has them: ws_flow_template_roles_refusal().
            case 'roles':
                $roles = ws_flow_template_roles_check((array) ($setting['roles'] ?? array()), $given);
                $value = $roles['value'];
                $error = $roles['error'];
                break;

            // One of the places offered: the person may write in each.
            case 'place':
                $value = is_scalar($given) ? (int) $given : 0;
                $error = in_array($value, array_column((array) ($setting['places'] ?? array()), 'id'), true) ? '' : lang('Choose where the post goes');
                break;

            default:
                continue 2;
        }

        if ($error !== '') {
            return array('ok' => false, 'error' => $error, 'field' => $type, 'values' => array());
        }

        $values[$type] = $value;
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'values' => $values);
}

/**
 * The answers chosen for a table's columns as the cells a row box keeps
 * them: each column the value of one answer the template's Read a record
 * box gives ({{node.<box>.form_answer_<field id>}}). A column with no
 * answer chosen is left out; '' when none is left, or one is no id. Pure.
 *
 * @param array $template ws_flow_templates() entry
 * @param mixed $given    column id => field id
 * @return string a JSON object, '' for none
 */
function ws_flow_template_cells_text($template, $given)
{
    $kinds = array_column((array) ($template['graph']['nodes'] ?? array()), 'kind', 'id');
    $box = '';
    $cells = array();

    foreach ((array) ($template['settings'] ?? array()) as $setting) {
        foreach (((string) $setting['type'] === 'form') ? $setting['targets'] : array() as $target) {
            $box = (($kinds[$target[0]] ?? '') === 'record_get') ? (string) $target[0] : $box;
        }
    }

    foreach (is_array($given) ? $given : array() as $column => $field) {
        if (in_array($field, array(null, '', 0, '0'), true)) {
            continue;
        }

        if (!is_scalar($field) || !preg_match('/^[1-9]\d{0,9}$/', (string) $field) || !preg_match('/^[1-9]\d{0,9}$/', (string) $column)) {
            return '';
        }

        $cells[(string) $column] = '{{node.' . $box . '.form_answer_' . (int) $field . '}}';
    }

    return ($cells && ($box !== '')) ? (string) json_encode((object) $cells, JSON_UNESCAPED_SLASHES) : '';
}

/**
 * The column types an answer may be chosen for in a template's setup: those
 * an answer is read for (ws_flow_form_answer_cell()). A person and a row
 * link are named by an id no visitor writes, and the record link column
 * keeps the submission. Pure.
 *
 * @return string[]
 */
function ws_flow_template_cell_types()
{
    return array('text', 'number', 'money', 'date', 'status', 'checkbox', 'list');
}

/**
 * Why a table does not take the answers of the form chosen, '' when it
 * does: a column answered is not the table's or takes no answer, the form
 * has no such field, or no record link column is there to keep the
 * submission (ws_flow_form_answer_link_check()). Pure but for lang().
 *
 * @param array  $columns column id => column, ws_wtable_columns()
 * @param array  $fields  field id => field, ws_flow_form_answer_fields()
 * @param string $cells   ws_flow_template_cells_text()
 * @return array error, field (the setting refused)
 */
function ws_flow_template_cells_refusal($columns, $fields, $cells)
{
    $cells = (array) json_decode((string) $cells, true);
    $link = ws_flow_form_answer_link_check($columns, $cells);

    if ($link['error'] !== '') {
        return array('error' => $link['error'], 'field' => 'table');
    }

    foreach ($cells as $id => $value) {
        $column = $columns[(string) $id] ?? null;

        if (!$column) {
            return array('error' => lang(array('string' => 'The table has no column {var:1}.', 'vars' => (string) $id)), 'field' => 'cells');
        }

        if (!in_array((string) $column['type'], ws_flow_template_cell_types(), true)) {
            return array('error' => lang(array('string' => 'The column “{var:1}” does not take an answer of a form.', 'vars' => (string) $column['name'])), 'field' => 'cells');
        }

        if (!preg_match('/\.form_answer_(\d+)\}\}$/', (string) $value, $match) || !isset($fields[(int) $match[1]])) {
            return array('error' => lang('An answer chosen is not one of the form.'), 'field' => 'cells');
        }
    }

    return array('error' => '', 'field' => '');
}

/**
 * Why the person may not set a template up with this form, table and
 * answers: a form whose submissions they may not read, or what
 * ws_flow_template_cells_refusal() finds. Nothing for a template that asks
 * no form. The table's reach is asked before (ws_flow_template_table_refusal()).
 *
 * @param array $viewer
 * @param array $values ws_flow_template_answers_check() values
 * @return array error, status, field
 */
function ws_flow_template_form_refusal($viewer, $values)
{
    if (!isset($values['form'])) {
        return array('error' => '', 'status' => 200, 'field' => '');
    }

    if (!ws_step_record_get_kind_allowed($viewer, 'form') || !ws_flow_form_answer_forms($viewer, (int) $values['form'])) {
        return array('error' => lang('Choose a form whose submissions you may read.'), 'status' => 403, 'field' => 'form');
    }

    $refusal = isset($values['table'], $values['cells'])
        ? ws_flow_template_cells_refusal(ws_wtable_columns((int) $values['table']), ws_flow_form_answer_fields((int) $values['form']), $values['cells'])
        : array('error' => '', 'field' => '');

    return array('error' => $refusal['error'], 'status' => 422, 'field' => $refusal['field']);
}

/**
 * What a template asks of its table's columns: each role with its label and
 * the column types it takes, or the status role it is a choice of; none for
 * a template that names no column. Pure.
 *
 * @param array $template ws_flow_template_build() entry
 * @return array[] key, label, types or of, in the template's order
 */
function ws_flow_template_roles_of($template)
{
    return (array) (array_column((array) ($template['settings'] ?? array()), 'roles', 'type')['roles'] ?? array());
}

/**
 * The roles as a sentence names them: the columns, and after a status column
 * its choices in brackets. Pure.
 *
 * @param array[] $roles ws_flow_template_roles_of()
 * @return string
 */
function ws_flow_template_roles_names($roles)
{
    $out = array();

    foreach ((array) $roles as $role) {
        if (isset($role['of'])) {
            continue;
        }

        $choices = array();

        foreach ($roles as $choice) {
            if (($choice['of'] ?? '') === $role['key']) {
                $choices[] = $choice['label'];
            }
        }

        $out[] = $role['label'] . ($choices ? ' (' . implode(', ', $choices) . ')' : '');
    }

    return implode(', ', $out);
}

/**
 * The column or choice chosen for each role: every role has one, and none
 * is chosen twice. A choice is taken by its key, in the characters a status
 * column gives its keys (ws_wtable_column_options_check()), so it may stand
 * in a box's JSON. Pure but for lang().
 *
 * @param array[] $roles ws_flow_template_roles_of()
 * @param mixed   $given role => column id or choice key
 * @return array error, value (role => column id or choice key)
 */
function ws_flow_template_roles_check($roles, $given)
{
    $given = is_array($given) ? $given : array();
    $value = array();
    $taken = array();

    foreach ($roles as $role) {
        $answer = is_scalar($given[$role['key']] ?? null) ? (string) $given[$role['key']] : '';
        $choice = isset($role['of']);

        if (preg_match($choice ? '/^[a-z0-9_-]{1,32}\z/' : '/^[1-9]\d{0,9}\z/', $answer) !== 1) {
            return array('value' => array(), 'error' => $choice
                ? lang(array('string' => 'Choose the status that means “{var:1}”.', 'vars' => $role['label']))
                : lang(array('string' => 'Choose the column for “{var:1}”.', 'vars' => $role['label'])));
        }

        $place = ($choice ? $role['of'] : '') . ':' . $answer;

        if (isset($taken[$place])) {
            return array('value' => array(), 'error' => $choice
                ? lang(array('string' => '“{var:1}” and “{var:2}” cannot be the same status.', 'vars' => array($taken[$place], $role['label'])))
                : lang(array('string' => '“{var:1}” and “{var:2}” cannot be the same column.', 'vars' => array($taken[$place], $role['label']))));
        }

        $taken[$place] = $role['label'];
        $value[$role['key']] = $choice ? $answer : (int) $answer;
    }

    return array('value' => $value, 'error' => '');
}

/**
 * Why the table chosen does not have the columns and choices given for the
 * roles, '' when it does or the template asks none: no column of a type
 * asked, a column of another table or type, a choice the status column does
 * not have. Pure once $columns is given.
 *
 * @param array      $template ws_flow_templates() entry
 * @param array      $values   ws_flow_template_answers_check() values
 * @param array|null $columns  column id => column (ws_wtable_columns()), read
 *                             when not given
 * @return array error, status, field
 */
function ws_flow_template_roles_refusal($template, $values, $columns = null)
{
    $refused = function ($error, $field = 'roles') {
        return array('error' => $error, 'status' => 422, 'field' => $field);
    };

    if (!isset($values['roles'], $values['table'])) {
        return array('error' => '', 'status' => 200, 'field' => '');
    }

    $columns = ($columns === null) ? ws_wtable_columns((int) $values['table']) : $columns;
    $roles = ws_flow_template_roles_of($template);
    $types = ws_wtable_column_types();

    foreach ($roles as $role) {
        if (!isset($role['of']) && !array_intersect(array_column($columns, 'type'), $role['types'])) {
            return $refused(lang(array('string' => 'The table has no column for “{var:1}”: add one of the type {var:2}, or choose another table.',
                'vars' => array($role['label'], implode(', ', array_intersect_key($types, array_flip($role['types'])))))), 'table');
        }
    }

    foreach ($roles as $role) {
        $column = $columns[(string) $values['roles'][$role['of'] ?? $role['key']]] ?? null;

        if (!$column) {
            return $refused(lang(array('string' => 'The column chosen for “{var:1}” is not in this table.', 'vars' => $role['label'])));
        }

        if (!isset($role['of'])) {
            if (!in_array((string) $column['type'], $role['types'], true)) {
                return $refused(lang(array('string' => 'The column “{var:1}” is of another type than “{var:2}” needs.', 'vars' => array((string) $column['name'], $role['label']))));
            }
        } elseif (!in_array((string) $values['roles'][$role['key']], array_map('strval', array_column((array) ($column['options']['choices'] ?? array()), 'key')), true)) {
            return $refused(lang(array('string' => 'The status chosen for “{var:1}” is not in the column “{var:2}”.', 'vars' => array($role['label'], (string) $column['name']))));
        }
    }

    return array('error' => '', 'status' => 200, 'field' => '');
}

/**
 * The person's tables that have a column for each role of a template, and
 * in the status columns a choice for each: those its setup offers. A table
 * its boxes change is one the person may change. Pure.
 *
 * @param array   $template ws_flow_template_build() entry
 * @param array[] $tables   ws_flow_row_tables()
 * @return int[] table ids
 */
function ws_flow_template_roles_tables($template, $tables)
{
    $roles = ws_flow_template_roles_of($template);
    $edit = ws_flow_template_table_need($template) === 'edit';
    $asked = array_count_values(array_column($roles, 'of'));
    $out = array();

    foreach ((array) $tables as $table) {
        $free = ($edit && empty($table['edit'])) ? array() : (array) $table['columns'];
        $fits = !empty($free);

        foreach ($roles as $role) {
            if (isset($role['of'])) {
                continue;
            }

            $found = false;

            foreach ($free as $n => $column) {
                if (in_array((string) $column['type'], $role['types'], true)
                    && (count((array) (((array) $column['options'])['choices'] ?? array())) >= ($asked[$role['key']] ?? 0))) {
                    unset($free[$n]);
                    $found = true;
                    break;
                }
            }

            $fits = $fits && $found;
        }

        if ($fits) {
            $out[] = (int) $table['id'];
        }
    }

    return $out;
}

/**
 * A box's setting with the columns and choices of the roles written in where
 * its text has {{role.<role>}}. Pure.
 *
 * @param string|string[] $text   a target's third part
 * @param array           $values role => column id or choice key
 * @return string|string[]
 */
function ws_flow_template_roles_text($text, $values)
{
    $marks = array();

    foreach ((array) $values as $role => $value) {
        $marks['{{role.' . $role . '}}'] = (string) $value;
    }

    return is_array($text) ? array_map(function ($item) use ($marks) {
        return strtr($item, $marks);
    }, $text) : strtr($text, $marks);
}

/**
 * Has the person what the ready flow "Form answers into a Data table" asks:
 * a form that gives answers, and a table they may change that takes one and
 * can keep the submission's link? Pure.
 *
 * @param array[] $reads  ws_flow_record_get_kinds()
 * @param array[] $tables ws_flow_row_tables()
 * @return bool
 */
function ws_flow_template_form_rows_ready($reads, $tables)
{
    $forms = array_column((array) $reads, 'forms', 'kind')['form'] ?? array();

    if (!array_filter(array_column((array) $forms, 'outputs'))) {
        return false;
    }

    foreach ((array) $tables as $table) {
        $columns = array();

        foreach (!empty($table['edit']) ? (array) $table['columns'] : array() as $column) {
            $columns[(string) $column['id']] = array('type' => (string) $column['type'], 'options' => (array) $column['options']);
        }

        if (array_intersect(array_column($columns, 'type'), ws_flow_template_cell_types()) && ws_flow_form_answer_link_columns($columns, array())) {
            return true;
        }
    }

    return false;
}

/**
 * A flow's graph with the setup panel's values written into the box
 * settings the template names. Only a box that is still the template's (the
 * same id and kind) is written; anything changed meanwhile on the canvas
 * stays as it is. A row box given another table loses what named the old
 * table's columns and rows, as the canvas form clears them: the column a
 * row start waits on, the cells, a row change's row given by its number
 * (a row read from a box before stays), and the roles, which the template
 * asks after the table, name the new one's. Pure.
 *
 * @param array $template ws_flow_templates() entry
 * @param array $graph    the flow's draft (ws_flow_graph_normalize())
 * @param array $values   ws_flow_template_answers_check() values
 * @return array the graph, normalized
 */
function ws_flow_template_apply($template, $graph, $values)
{
    $kinds = array_column($template['graph']['nodes'], 'kind', 'id');

    foreach ((array) ($template['settings'] ?? array()) as $setting) {
        if (!array_key_exists($setting['type'], $values)) {
            continue;
        }

        foreach ($setting['targets'] as $target) {
            foreach ($graph['nodes'] as $n => $node) {
                if (($node['id'] !== $target[0]) || (($kinds[$node['id']] ?? '') !== $node['kind'])) {
                    continue;
                }

                if (($target[1] === 'table_id') && ((int) ($node['config']['table_id'] ?? 0) !== (int) $values[$setting['type']])) {
                    $graph['nodes'][$n]['config'] = ws_flow_template_table_cleared($node['kind'], $graph['nodes'][$n]['config']);
                }

                $graph['nodes'][$n]['config'][$target[1]] = isset($target[2]) ? ws_flow_template_roles_text($target[2], $values[$setting['type']]) : $values[$setting['type']];
            }
        }
    }

    return ws_flow_graph_normalize($graph);
}

/**
 * A row box's settings without those that belong to its table: the column
 * a row start waits on, the cells a box writes (column ids), the row a box
 * changes or reads given by its id, the conditions and the sort column of
 * a box that reads. A row's number in the table fits any table and stays.
 * Pure.
 *
 * @param string $kind   row | row_add | row_set | row_get | rows_get
 * @param array  $config the box's settings
 * @return array
 */
function ws_flow_template_table_cleared($kind, $config)
{
    if ($kind === 'row') {
        $config['column_id'] = 0;
    }

    if (in_array($kind, array('row_add', 'row_set'), true)) {
        $config['cells'] = '';
    }

    if (in_array($kind, array('row_set', 'row_get'), true) && (ws_step_row_way($config)['by'] === 'id') && preg_match('/^\s*\d+\s*$/', (string) ($config['row'] ?? ''))) {
        $config['row'] = '';
    }

    if (in_array($kind, array('row_get', 'rows_get'), true) && array_key_exists('where', $config)) {
        $config['where'] = '';
    }

    if ($kind === 'rows_get') {
        $config['sort'] = 0;
    }

    return $config;
}

/**
 * How far the person must reach the table a template asks: change (edit)
 * once one of its boxes adds or changes rows (ws_step_row_check()), read
 * (view) for a row start or a box that reads a row alone
 * (ws_flow_row_check(), ws_step_row_get_check()); '' when it asks no
 * table. Pure.
 *
 * @param array $template ws_flow_templates() entry
 * @return string '' | view | edit
 */
function ws_flow_template_table_need($template)
{
    $kinds = array_column((array) ($template['graph']['nodes'] ?? array()), 'kind', 'id');
    $need = '';

    foreach ((array) ($template['settings'] ?? array()) as $setting) {
        if ((string) $setting['type'] !== 'table') {
            continue;
        }

        foreach ($setting['targets'] as $target) {
            $kind = $kinds[$target[0]] ?? '';
            $need = in_array($kind, array('row_add', 'row_set'), true) ? 'edit' : (($need === '') ? 'view' : $need);
        }
    }

    return $need;
}

/**
 * Why the person may not give the template this table, '' when they may:
 * their reach of it (ws_wtable_access()) is below what its boxes need. Pure.
 *
 * @param array  $template ws_flow_templates() entry
 * @param string $access   owner | edit | view | ''
 * @return string
 */
function ws_flow_template_table_refusal($template, $access)
{
    $need = ws_flow_template_table_need($template);
    $ranks = array('' => 0, 'view' => 1, 'edit' => 2, 'owner' => 3);

    if (($need === '') || (($ranks[(string) $access] ?? 0) >= $ranks[$need])) {
        return '';
    }

    return ($need === 'edit') ? lang('Choose a table you may change.') : lang('Choose a table you may read.');
}

/**
 * The templates offered to the person, filled for them as the gallery fills
 * them: their texts go to them, no channel open; then the ones saved on the
 * site (ws_flow_templates_saved()), so Use of either passes the same checks.
 *
 * @param array      $viewer
 * @param array|null $scheduled ws_scheduled_js_config() of the person, when at hand
 * @param array      $lists     reads (ws_flow_record_get_kinds()), tables
 *                              (ws_flow_row_tables()), posts and posts_why
 *                              (the places for posts and why there is
 *                              none, '' for one) of the person, when at
 *                              hand
 * @return array[]
 */
function ws_flow_templates_for($viewer, $scheduled = null, $lists = array())
{
    if ($scheduled === null && function_exists('ws_scheduled_js_config')) {
        $scheduled = ws_scheduled_js_config($viewer);
    }

    if (!is_array($scheduled)) {
        return array();
    }

    require_once(__DIR__ . '/flow_templates_ways.php');

    $tables = $lists['tables'] ?? (function_exists('ws_flow_row_tables') ? ws_flow_row_tables($viewer) : array());

    $places = isset($lists['posts'], $lists['posts_why']) ? array('posts' => $lists['posts'], 'why' => array('text' => $lists['posts_why'])) : ws_step_post_box_form($viewer);

    $fill = array(
        'me'       => (int) $viewer['id'],
        'channel'  => 0,
        'site'     => (string) $scheduled['site'],
        'email'    => (string) $scheduled['email'],
        'today'    => date('Y-m-d'),
        'metrics'  => array_keys((array) $scheduled['metrics']),
        'recap_ai' => !empty($scheduled['recap_ai']),
        'join'     => !empty($scheduled['join']),
        'events'   => array_keys((array) ($scheduled['events']['list'] ?? array())),
        // The digest of new posts: a contact group the person may send to
        // (role below 3) and a list page open to everyone.
        'records_mail' => function_exists('ws_flow_mail_groups') && function_exists('ws_flow_records_pages')
            && !empty(ws_flow_mail_groups($viewer)) && !empty(ws_flow_records_pages()),
        'form_rows' => function_exists('ws_flow_record_get_kinds')
            && ws_flow_template_form_rows_ready($lists['reads'] ?? ws_flow_record_get_kinds($viewer), $tables),
        'tables'    => $tables,
        'posts_why' => (string) ($places['why']['text'] ?? ''),
        'places'    => $places['posts'],
        'assist'   => ws_flow_templates_assist_fill($viewer),
        'ways'     => ws_flow_templates_ways_fill($viewer, $lists),
        // What the site has, whoever asks: an event or count it lacks lists
        // a template as not usable, one the person may not read leaves it
        // out (ws_flow_template_usable()).
        'site_events'  => ws_flow_templates_site_events(),
        'site_metrics' => function_exists('ws_scheduled_metrics') ? array_keys(ws_scheduled_metrics()) : array(),
        'starts_off'   => ws_flow_starts_off_here(),
        'modules'  => array(
            'store' => defined('ECOMMERCE') && (ECOMMERCE === true),
            'erp'   => defined('ERP_ENABLED') && ERP_ENABLED,
        ),
        // With the Workspace off a template holding a box that needs it
        // (ws_flow_graph_needs_workspace()) is listed as not usable.
        'workspace' => ws_enabled(),
    );

    $templates = ws_flow_templates($fill);

    return function_exists('ws_flow_templates_saved') ? array_merge($templates, ws_flow_templates_marked(ws_flow_templates_saved($viewer), $fill)) : $templates;
}

/**
 * The keys of the events this site can start a flow on, whoever asks
 * (ws_events_catalog()); none while its events are not set up.
 *
 * @return string[]
 */
function ws_flow_templates_site_events()
{
    if (!function_exists('ws_events_ready') || !ws_events_ready() || !function_exists('ws_scheduled_join_ready') || !ws_scheduled_join_ready()) {
        return array();
    }

    return array_keys(ws_events_catalog());
}

/**
 * The setup panel's answers for a template placed on a flow: checked here,
 * whatever the screen checked, written into the flow's draft (a save, with
 * its draft_rev), and with publish the draft published, through the same
 * checks Publish makes (rights on each box's channel, people, addresses).
 * The draft keeps the answers when the publish is refused.
 *
 * @param array $viewer
 * @param array $flow    ws_flow_for() at edit
 * @param array $data    key (the template's), answers (type => value),
 *                       draft_rev, publish (bool)
 * @return array ok, error, status, field, draft_rev, problems, published,
 *               publish_error
 */
function ws_flow_template_setup($viewer, $flow, $data)
{
    $none = array('draft_rev' => 0, 'problems' => array(), 'published' => false, 'publish_error' => '');
    $template = null;

    foreach (ws_flow_templates_for($viewer) as $item) {
        if ($item['key'] === (string) ($data['key'] ?? '')) {
            $template = $item;
        }
    }

    if ($template === null) {
        return ws_flow_refusal(lang('That template is not offered to you.'), 404, 'key') + $none;
    }

    // A template this site cannot run is listed, not used.
    if (isset($template['usable']) && !$template['usable']) {
        return ws_flow_refusal((string) $template['unusable_reason'], 422, 'key') + $none;
    }

    $check = ws_flow_template_answers_check($template, $data['answers'] ?? array());

    if (!$check['ok']) {
        return ws_flow_refusal($check['error'], 422, $check['field']) + $none;
    }

    // A table the person does not reach as far as its boxes need is refused
    // whatever the picker offered.
    if (isset($check['values']['table'])) {
        $table = function_exists('ws_wtable') ? ws_wtable($check['values']['table']) : null;
        $refused = ws_flow_template_table_refusal($template, $table ? ws_wtable_access($viewer, $table) : '');

        if ($refused !== '') {
            return ws_flow_refusal($refused, 403, 'table') + $none;
        }
    }

    $refused = ws_flow_template_form_refusal($viewer, $check['values']);

    if ($refused['error'] !== '') {
        return ws_flow_refusal($refused['error'], $refused['status'], $refused['field']) + $none;
    }

    $refused = ws_flow_template_roles_refusal($template, $check['values']);

    if ($refused['error'] !== '') {
        return ws_flow_refusal($refused['error'], $refused['status'], $refused['field']) + $none;
    }

    $graph = ws_flow_template_apply($template, ws_flow_graph_of($flow), $check['values']);
    $saved = ws_flow_save($viewer, array('graph' => $graph, 'draft_rev' => (int) ($data['draft_rev'] ?? 0)), $flow);

    if (!$saved['ok']) {
        return $saved + $none;
    }

    $out = array('ok' => true, 'error' => '', 'status' => 200, 'field' => '', 'draft_rev' => $saved['draft_rev'], 'problems' => $saved['problems'],
        'published' => false, 'publish_error' => '');

    if (empty($data['publish'])) {
        return $out;
    }

    $fresh = ws_flow_for($viewer, (int) $flow['id'], 'edit');
    $published = $fresh ? ws_flow_publish($viewer, $fresh, array('draft_rev' => $saved['draft_rev'])) : ws_flow_refusal(lang('The flow could not be published.'));

    $out['published'] = !empty($published['ok']);
    $out['publish_error'] = $out['published'] ? '' : (string) $published['error'];

    return $out;
}

/**
 * A scheduled action as a flow graph its boxes run the same way (pure): the
 * "when" as the start box (at → schedule, event, join, trigger → started by
 * hand), each condition a condition box on the yes arrow, the step its step
 * box (task → task_open, trigger → start_action), each follow-up a box on
 * the arrow of its outcome (skipped: the no arrow of every condition). A
 * follow-up on failed that starts the action itself again ($self_id) is the
 * step box's own retry, as many times as the chain's depth allows. A
 * follow-up's {{result}} reads the step box's sentence, on skipped the
 * sentence of the condition that did not hold (a box on each no arrow when
 * it reads it). What a flow keeps
 * otherwise is told in left, in sentences: a follow-up on skipped without a
 * condition, and the follow-ups of an approval on done, which a flow runs
 * once the request is approved rather than once it is asked. Boxes are laid
 * out as the templates are (ws_flow_template_build()).
 *
 * @param array    $data    name, rules, action, follow as the form reads them
 *                          (ws_scheduled_form_data(), a draft's data)
 * @param string[] $money   the counts in money (ws_scheduled_money_metrics()):
 *                          their condition is kept in minor units, the box
 *                          takes the number as written
 * @param int      $self_id the action's own id, 0 for a draft
 * @return array name, graph (ws_flow_graph_normalize()), left (sentences)
 */
function ws_flow_graph_from_scheduled($data, $money = array(), $self_id = 0)
{
    $data = is_array($data) ? $data : array();
    $rules = array_values(array_filter((array) ($data['rules'] ?? array()), 'is_array'));
    $rules = function_exists('ws_scheduled_rules_as_sent') ? ws_scheduled_rules_as_sent($rules, $money) : $rules;
    $boxes = array();
    $edges = array();
    $left = array();
    $start = array('kind' => 'manual', 'config' => array('subject' => ''));
    $conditions = array();

    foreach ($rules as $rule) {
        $type = (string) ($rule['type'] ?? '');
        unset($rule['type'], $rule['label']);

        if (($type === 'at') && ($start['kind'] === 'manual')) {
            $start = array('kind' => 'schedule', 'config' => $rule);
        } elseif (in_array($type, array('event', 'join'), true) && ($start['kind'] === 'manual')) {
            $start = array('kind' => $type, 'config' => $rule);
        } elseif (in_array($type, ws_flow_condition_types(), true)) {
            $conditions[] = array('kind' => 'condition', 'config' => array('rule' => array('type' => $type) + $rule));
        }
    }

    // A box's settings as the action keeps them: its type gives the box,
    // addresses kept as a list become the one text the box takes.
    $box = function ($action) {
        $action = is_array($action) ? $action : array();
        $type = (string) ($action['type'] ?? '');
        $kinds = array('task' => 'task_open', 'trigger' => 'start_action');
        unset($action['type'], $action['label'], $action['page_label']);

        if (isset($action['to']) && is_array($action['to'])) {
            $action['to'] = implode(', ', $action['to']);
        }

        return array('kind' => $kinds[$type] ?? $type, 'config' => $action);
    };

    $boxes['start'] = $start;
    $from = array('start', 'next');

    foreach ($conditions as $i => $condition) {
        $id = 'if' . ($i + 1);
        $boxes[$id] = $condition;
        $edges[] = array($from[0], $id, $from[1]);
        $from = array($id, 'yes');
    }

    $step = $box($data['action'] ?? array());
    $boxes['step'] = $step;
    $edges[] = array($from[0], 'step', $from[1]);
    $n = 0;

    foreach ((array) ($data['follow'] ?? array()) as $item) {
        $on = (string) ($item['on'] ?? '');
        $do = is_array($item['do'] ?? null) ? $item['do'] : array();

        if (($on === 'failed') && ($self_id > 0) && (($do['type'] ?? '') === 'trigger') && ((int) ($do['target_id'] ?? 0) === (int) $self_id)) {
            $boxes['step']['config']['retry'] = WS_FLOW_RETRY_MAX;
            $boxes['step']['config']['retry_after'] = max(1, (int) ($do['delay'] ?? 1));
            continue;
        }

        if (($on === 'skipped') && empty($conditions)) {
            $left[] = lang('A follow-up on skipped was left out: the action has no condition that could skip it.');
            continue;
        }

        $made = $box($do);

        // On skipped the step box never ran: what the action said is the
        // sentence of the condition that did not hold, so a follow-up that
        // reads it gets a box on each condition's no arrow.
        if ($on === 'skipped') {
            $reads = false;

            foreach ($made['config'] as $value) {
                $reads = $reads || (is_string($value) && (strpos($value, '{{result}}') !== false));
            }

            $id = 'then' . (++$n);

            foreach (array_keys($conditions) as $i) {
                if ($reads && ($i > 0)) {
                    $id = 'then' . (++$n);
                }

                $boxes[$id] = $made;

                foreach ($made['config'] as $key => $value) {
                    if (is_string($value)) {
                        $boxes[$id]['config'][$key] = str_replace('{{result}}', '{{node.if' . ($i + 1) . '.text}}', $value);
                    }
                }

                $edges[] = array('if' . ($i + 1), $id, 'no');
            }

            continue;
        }

        $id = 'then' . (++$n);
        $boxes[$id] = $made;

        foreach ($boxes[$id]['config'] as $key => $value) {
            if (is_string($value)) {
                $boxes[$id]['config'][$key] = str_replace('{{result}}', '{{node.step.text}}', $value);
            }
        }

        if (($on === 'done') && ($step['kind'] === 'approval')) {
            $left[] = lang('A follow-up of the approval now runs once the request is approved, not once it is asked.');
            $on = 'approved';
        }

        $edges[] = array('step', $id, in_array($on, array('done', 'failed', 'always', 'approved'), true) ? $on : 'always');
    }

    $built = ws_flow_template_build(array('key' => '', 'category' => '', 'title' => '', 'help' => '', 'icon' => '', 'boxes' => $boxes, 'edges' => $edges));

    return array('name' => (string) ($data['name'] ?? ''), 'graph' => $built['graph'], 'left' => $left);
}
