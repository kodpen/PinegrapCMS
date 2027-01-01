<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the quick setup of a flow: a flow built by choices instead of
 * boxes on the canvas. The person picks what starts it among the areas of
 * the site, may narrow the start ("Only when"), then picks the steps one
 * after the other, from a ready recipe or one by one, and the choices are
 * turned into a normal draft through the store (ws_flow_save()), with the
 * same graph check and problems as a flow drawn on the canvas. Nothing at
 * run time knows a flow came from here; it is edited on the canvas after.
 *
 * Everything offered is a box or a start event that exists: an area groups
 * the event start's catalogue (ws_events_catalog()) and the start boxes of
 * their own, a step group lists kinds of ws_flow_kinds(), and a kind or an
 * event the site does not have is not offered. A recipe is data: steps in
 * the shape the dialog sends, never code (flow_recipes.php).
 *
 * The choices the dialog sends:
 *   start      the key of a start of the catalogue: event:<event> or the
 *              kind of a start box (schedule, manual, join, row, mention,
 *              no_order, web)
 *   config     the start box's settings (an event start keeps its event)
 *   only_when  up to WS_FLOW_QUICK_ONLY_WHEN_MAX conditions, each field (a
 *              key of the start's fields: trigger.<key> or record.<key>),
 *              op and value as a condition box's value rule keeps them
 *   steps      the steps in order, each kind, config, an optional id and,
 *              for a condition or a For each box, steps of its own
 *   name       the flow's name ('' takes the start's)
 *   channel_id the home channel
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most boxes a quick setup places, its own boxes included. */
define('WS_FLOW_QUICK_BOXES_MAX', 60);

/** The most "Only when" conditions on a start. */
define('WS_FLOW_QUICK_ONLY_WHEN_MAX', 5);

/** How deep steps may hold steps: a step in a condition in a loop is 3. */
define('WS_FLOW_QUICK_DEPTH_MAX', 3);

/**
 * The areas of the site the dialog's rail lists, in order, each with the
 * starts it holds: event:<event> for an event of the event start's
 * catalogue, else the kind of a start box. Every start sits in one area of
 * the site's part; Often used repeats the most common ones. part says where
 * the rail draws its line: top, site, other. Pure.
 *
 * @return array key => label, icon, part, starts
 */
function ws_flow_quick_areas()
{
    $area = function ($label, $icon, $part, $starts) {
        return array('label' => $label, 'icon' => $icon, 'part' => $part, 'starts' => $starts);
    };

    return array(
        'popular'       => $area(lang('Often used'), 'bi-star', 'top', array('event:order.created', 'event:form.submitted', 'event:customer.created',
            'event:booking.created', 'schedule', 'manual')),
        'orders'        => $area(lang('Orders'), 'bi-bag', 'site', array('event:order.created', 'event:order.status_changed', 'event:order.shipped',
            'event:order.delivered', 'event:order.cancelled', 'event:order.packed', 'event:order.pack_short', 'event:order.return.requested', 'event:order.return.approved', 'event:order.return.received',
            'event:order.return.refunded', 'event:order.withdrawal.received', 'event:order.withdrawal.handled', 'event:order.withdrawal.refused',
            'event:order.proof.sent', 'event:order.proof.approved', 'event:order.proof.changes_requested', 'event:order.product_ordered', 'event:marketplace.order.imported', 'event:shipment.problem', 'event:shipment.problem_resolved', 'no_order')),
        'carts'         => $area(lang('Cart and quotes'), 'bi-cart3', 'site', array('event:order.abandoned', 'event:cart_quote.created', 'event:cart_quote.ordered',
            'event:erp.quote.accepted', 'event:erp.quote.rejected', 'event:erp.quote.change_requested')),
        'forms'         => $area(lang('Forms'), 'bi-ui-checks', 'site', array('event:form.submitted', 'event:form.paid',
            'event:application.scored', 'event:application.decided')),
        'customers'     => $area(lang('Customers'), 'bi-people', 'site', array('event:customer.created', 'event:customer.updated',
            'event:contact_group.joined', 'event:customer.consent_changed', 'event:user.created', 'event:credit.issued', 'event:credit.expired', 'event:credit.expiring', 'event:access.ending', 'event:referral.rewarded',
            'event:course.completed', 'event:customer.rhythm_stage_changed', 'event:customer.reorder_due', 'event:customer.hot', 'event:customer.returned',
            'event:affiliate.applied', 'event:affiliate.approved')),
        'bookings'      => $area(lang('Reservations'), 'bi-calendar-event', 'site', array('event:booking.created', 'event:booking.confirmed',
            'event:booking.rescheduled', 'event:booking.cancelled', 'event:booking.completed', 'event:calendar_event.reserved', 'event:calendar_event.reservation_moved', 'event:calendar_event.reservation_reduced', 'event:calendar_day.closed', 'event:ticket.checked_in',
            'event:queue.joined', 'event:queue.called', 'event:queue.served', 'event:queue.no_show')),
        'volunteers'    => $area(lang('Volunteers'), 'bi-person-raised-hand', 'site', array('event:volunteer.applied', 'event:volunteer.approved',
            'event:shift.signed_up', 'event:shift.unfilled', 'event:volunteer.checked_in', 'event:volunteer.hours_approved')),
        'products'      => $area(lang('Products and stock'), 'bi-box-seam', 'site', array('event:stock.low', 'event:inventory.changed')),
        'reviews'       => $area(lang('Reviews'), 'bi-star-half', 'site', array('event:order.review_due', 'event:product.review.created', 'event:feedback.received', 'event:feedback.detractor')),
        'subscriptions' => $area(lang('Subscriptions'), 'bi-arrow-repeat', 'site', array('event:subscription.renewed', 'event:subscription.failed',
            'event:subscription.cancelled', 'event:subscription.skipped', 'event:subscription.price_changed', 'event:subscription.updated')),
        'invoices'      => $area(lang('Invoices'), 'bi-receipt', 'site', array('event:erp.invoice.created', 'event:erp.invoice.paid',
            'event:erp.invoice.overdue', 'event:erp.invoice.edoc_changed', 'event:erp.receipt.created', 'event:erp.edoc.received')),
        'content'       => $area(lang('Content and campaigns'), 'bi-megaphone', 'site', array('event:page.created', 'event:page.updated', 'event:content.review_due',
            'event:prototype.commented', 'event:prototype.approved', 'event:prototype.changes_requested',
            'event:campaign.sent', 'event:mail.bounced', 'event:whatsapp.received')),
        'workspace'     => $area(lang('Workspace'), 'bi-chat-square-text', 'site', array('event:workspace.task.completed',
            'event:workspace.task.status_changed', 'event:workspace.task.overdue', 'event:workspace.approval.decided', 'event:workspace.guest.message',
            'event:workspace.mail.received', 'event:workspace.flow.run.failed', 'join', 'mention', 'row',
            'event:workspace.task.subtasks_completed', 'event:workspace.task.column_changed')),
        'time'          => $area(lang('By time'), 'bi-clock', 'other', array('schedule')),
        'hand'          => $area(lang('By hand'), 'bi-hand-index', 'other', array('manual', 'web')),
    );
}

/**
 * The groups of steps the dialog lists, in order, each with its kinds of
 * box in the order shown. A new kind of step box gets its place here
 * (tests/workspace_flow_quick_test.php fails until it has one or is in
 * ws_flow_quick_kinds_left_out()). Pure.
 *
 * @return array key => label, kinds
 */
function ws_flow_quick_groups()
{
    return array(
        'message' => array('label' => lang('Message'), 'kinds' => array('email', 'sms', 'whatsapp', 'notify', 'post', 'report')),
        'people'  => array('label' => lang('People'), 'kinds' => array('task_open', 'task', 'approval', 'lead', 'checkin', 'task_digest')),
        'records' => array('label' => lang('Records'), 'kinds' => array('change', 'contact_group', 'record_get', 'records_find', 'list_records', 'row_add', 'row_set', 'row_get', 'rows_get')),
        'logic'   => array('label' => lang('Logic'), 'kinds' => array('delay', 'condition', 'split', 'for_each')),
        'system'  => array('label' => lang('System'), 'kinds' => array('ai', 'write_post', 'agent', 'webhook', 'web_check', 'start_flow', 'mcp')),
    );
}

/**
 * The kinds of box that are never a step of their own here: the End for
 * each box, placed after a loop's steps; End, since a chain ends where its
 * steps end; the value boxes, which no arrow reaches; an assistant's job,
 * which only a ready setup brings, with its preset (flow_quick_assist.php);
 * Set a variable, whose variables are declared on the canvas. Pure.
 *
 * @return string[]
 */
function ws_flow_quick_kinds_left_out()
{
    return array('for_each_end', 'end', 'constants', 'value', 'assist', 'set_variable');
}

/**
 * The record a start's run is about and how the box that reads it is set:
 * an event's record (ws_events_catalog()) read by its id, a customer who
 * stopped ordering by theirs; null when Read a record does not read it.
 * Pure.
 *
 * @param string $kind   the start box's kind
 * @param string $record the event's record kind
 * @return array|null record, id
 */
function ws_flow_quick_read($kind, $record)
{
    $readable = function_exists('ws_flow_record_get_fields') ? ws_flow_record_get_fields() : array();

    if ($kind === 'no_order') {
        return isset($readable['contact']) ? array('record' => 'contact', 'id' => '{{trigger.contact_id}}') : null;
    }

    return (($kind === 'event') && isset($readable[$record])) ? array('record' => $record, 'id' => '{{trigger.record_id}}') : null;
}

/**
 * One start as the dialog shows it: key, kind, event, label (the event's
 * "when" sentence or the start box's label), name (the event's short
 * label), record (the event's record kind, '' for none), read
 * (ws_flow_quick_read()) and the values "Only when" may look at, each key
 * trigger.<key> or record.<key>, type, label, an amount in the shop's own
 * currency marked money. A row or web start's values come from the table or the fields set on it, so it offers none here.
 * Pure.
 *
 * @param string $key    event:<event> or a start box's kind
 * @param array  $events event => label, when, record: those the person may wait for
 * @param array  $kinds  ws_flow_kinds()
 * @return array|null null when the start is not there for the person
 */
function ws_flow_quick_start($key, $events, $kinds)
{
    $event = (strpos($key, 'event:') === 0) ? substr($key, 6) : '';
    $kind = ($event !== '') ? 'event' : $key;

    if (empty($kinds[$kind]['trigger']) || (($event !== '') && !is_array($events[$event] ?? null)) || ($kind === 'event' && $event === '')) {
        return null;
    }

    $info = ($event !== '') ? $events[$event] : array('label' => $kinds[$kind]['label'], 'when' => $kinds[$kind]['label'], 'record' => '');
    $record = (string) ($info['record'] ?? '');
    $read = ws_flow_quick_read($kind, $record);
    $fields = array();
    $outputs = (in_array($kind, array('row', 'web'), true) || !function_exists('ws_flow_trigger_outputs')) ? array() : ws_flow_trigger_outputs($kind, array('event' => $event));

    foreach ($outputs as $output) {
        if ($output['key'] !== 'event') {
            $fields[] = array('key' => 'trigger.' . $output['key'], 'type' => $output['type'], 'label' => $output['label'])
                + (isset($output['values']) ? array('values' => $output['values']) : array());
        }
    }

    foreach (($read && function_exists('ws_flow_record_get_outputs')) ? ws_flow_record_get_outputs($read['record']) : array() as $output) {
        $fields[] = array('key' => 'record.' . $output['key'], 'type' => $output['type'], 'label' => $output['label'])
            + (empty($output['money']) ? array() : array('money' => true));
    }

    return array(
        'key'    => $key,
        'kind'   => $kind,
        'event'  => $event,
        'label'  => (string) ($info['when'] ?? $info['label']),
        'name'   => ws_flow_quick_line_repeats((string) ($info['when'] ?? $info['label']), (string) $info['label']) ? '' : (string) $info['label'],
        'record' => $record,
        'read'   => $read,
        'fields' => $fields,
    );
}

/**
 * Does a start card's second line say what its title says? It does when
 * every word of three letters or more in the line opens like a word of the
 * title: its first four letters, or the whole word when shorter, folded as
 * the dialog's search folds them ("A new order is placed" under "When a new
 * order is placed", "Görev tamamlandı" under "Bir görev tamamlandığında").
 * Pure.
 *
 * @param string $title the card's title
 * @param string $line  the line under it
 * @return bool
 */
function ws_flow_quick_line_repeats($title, $line)
{
    $words = function ($text) {
        $text = function_exists('mb_strtolower') ? mb_strtolower(str_replace(array('I', 'İ'), array('ı', 'i'), (string) $text), 'UTF-8') : strtolower((string) $text);
        $text = strtr($text, array('ı' => 'i', 'ş' => 's', 'ğ' => 'g', 'ü' => 'u', 'ö' => 'o', 'ç' => 'c', 'â' => 'a', 'î' => 'i', 'û' => 'u', "\u{307}" => ''));

        return preg_split('~[^\p{L}\p{N}]+~u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: array();
    };
    $stem = function ($word) {
        return function_exists('mb_substr') ? mb_substr($word, 0, 4, 'UTF-8') : substr($word, 0, 4);
    };
    $length = function ($word) {
        return function_exists('mb_strlen') ? mb_strlen($word, 'UTF-8') : strlen($word);
    };

    $heads = array();

    foreach ($words($title) as $word) {
        $heads[] = $word;
    }

    $said = array_filter($words($line), function ($word) use ($length) {
        return $length($word) >= 3;
    });

    if (!$said) {
        return trim((string) $line) === '';
    }

    foreach ($said as $word) {
        $head = $stem($word);
        $found = false;

        foreach ($heads as $other) {
            if (strpos($other, $head) === 0) {
                $found = true;
                break;
            }
        }

        if (!$found) {
            return false;
        }
    }

    return true;
}

/**
 * The ready setups (recipes): steps that fit a start, in the shape the
 * dialog sends them, which the person changes like steps chosen one by one.
 * They stand one file an area in flow_recipes/ (flow_recipes.php says how
 * one is written) and come in the areas' order, each with the area it is
 * listed under. What a setup writes to somebody outside the shop is in the
 * site's own language (ws_flow_site_worded()). Pure.
 *
 * @param array $fill me (the person's id: the recipes' tasks and notices
 *                    are theirs until changed), today (YYYY-MM-DD),
 *                    site_language ('' for pg_tr_source_language()),
 *                    assist (ws_flow_quick_assist_fill()), cart_page
 *                    (ws_flow_quick_cart_page())
 * @return array[] key, title, help (when it writes, '' for none), icon,
 *                 fits, steps, lacks (why its assistant's job cannot be
 *                 done), config, only_when, area
 */
function ws_flow_quick_recipes($fill)
{
    require_once(__DIR__ . '/flow_recipes.php');
    require_once(__DIR__ . '/flow_site_words.php');

    return ws_flow_site_worded(function () use ($fill) {
        $make = new WsFlowRecipeParts($fill);
        $out = array();

        foreach (array_keys(ws_flow_quick_areas()) as $area) {
            $file = __DIR__ . '/flow_recipes/' . $area . '.php';

            if (!is_file($file)) {
                continue;
            }

            require_once($file);

            foreach (call_user_func('ws_flow_recipes_' . $area, $make) as $recipe) {
                $out[] = $recipe + array('area' => $area);
            }
        }

        return $out;
    }, (string) ($fill['site_language'] ?? ''));
}

/**
 * The recipes "Ready setups" lists first, the most used ones, in order;
 * one the site cannot run is left to its area there. Pure.
 *
 * @return string[] recipe keys
 */
function ws_flow_quick_recipes_first()
{
    return array('thank_order', 'form_reply', 'booking_tell', 'welcome_contact', 'ask_review', 'restock');
}

/**
 * Whether a recipe can be used here, read as a gallery template is
 * (ws_flow_template_usable()): ok with the start it opens on ('' for one
 * that fits any start about a record); hidden when a box or every start it
 * fits is one the person may not have; off when the site lacks what it
 * needs, with the code and the one sentence on what to turn on. Beside what
 * the templates' reader knows, a way for e-mail to leave, SMS, WhatsApp and,
 * for a post, Pinegrap AI. Pure.
 *
 * @param array $recipe ws_flow_quick_recipes() entry
 * @param array $starts the catalogue's starts, by key
 * @param array $fill   ws_flow_quick_catalogue()'s
 * @return array state (ok | hidden | off), start, code, reason
 */
function ws_flow_quick_recipe_usable($recipe, $starts, $fill)
{
    $hidden = array('state' => 'hidden', 'start' => '', 'code' => '', 'reason' => '');
    $theirs = array_key_exists('person_kinds', $fill) ? $fill['person_kinds'] : ($fill['kinds'] ?? null);
    $offered = array();
    $nodes = array();

    foreach (ws_flow_quick_groups() as $group) {
        $offered = array_merge($offered, array_diff($group['kinds'], ws_flow_kinds_not_offered()));
    }

    // Not a step of its own, but a setup may bring it with its preset.
    $offered[] = 'assist';
    $offered = is_array($theirs) ? array_intersect($offered, $theirs) : $offered;
    $lay = function ($steps) use (&$lay, &$nodes) {
        foreach ($steps as $step) {
            $nodes[] = array('id' => 'step' . (count($nodes) + 1), 'kind' => $step['kind'], 'config' => $step['config'] ?? array());
            $lay($step['steps'] ?? array());
        }
    };
    $lay($recipe['steps']);

    $kinds = array_column($nodes, 'kind');

    $lacks = (string) ($recipe['lacks'] ?? '');

    if (array_diff($kinds, $offered) || ($lacks === 'hidden')) {
        return $hidden;
    }

    $events = array_keys((array) ($fill['events'] ?? array()));
    $site = (array) ($fill['site'] ?? array()) + array('events' => $events, 'join' => true, 'recap_ai' => true, 'mail' => true, 'sms' => true, 'whatsapp' => true)
        // Which list, group, form or table such a box takes is asked in the
        // step's own setting.
        + array('records_mail' => true, 'form_rows' => true, 'posts' => true);
    // The templates' reader asks why there is no place for a post.
    $site += array('posts_why' => !empty($site['posts']) ? '' : ws_flow_quick_unusable_reason('posts'));
    $extra = $lacks;

    foreach (array('email' => 'mail', 'sms' => 'sms', 'whatsapp' => 'whatsapp', 'write_post' => 'recap_ai') as $kind => $need) {
        if (($extra === '') && in_array($kind, $kinds, true) && empty($site[$need])) {
            $extra = ($need === 'recap_ai') ? 'ai' : $need;
        }
    }

    $first_off = null;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

    foreach ($recipe['fits'] as $fit) {
        $any = ($fit === 'record');
        $event = (strpos($fit, 'event:') === 0) ? substr($fit, 6) : '';
        $start = $any ? array() : array(array('id' => 'start', 'kind' => ($event !== '') ? 'event' : $fit, 'config' => array('event' => $event)));
        $read = ws_flow_template_usable(array('graph' => array('nodes' => array_merge($start, $nodes), 'edges' => array())), $site);
        $there = $any ? (bool) array_filter(array_column($starts, 'record'), 'strlen') : isset($starts[$fit]);
        $code = ($read['state'] === 'off') ? $read['code'] : '';

        // The start on a customer who stopped ordering is the store's.
        if (($code === '') && ($fit === 'no_order') && array_key_exists('store', (array) ($site['modules'] ?? array())) && empty($site['modules']['store'])) {
            $code = 'store';
        }

        if (($read['state'] === 'hidden') || (($code === '') && !$there)) {
            continue;
        }

        $code = ($code !== '') ? $code : $extra;

        if ($code === '') {
            return array('state' => 'ok', 'start' => $any ? '' : $fit, 'code' => '', 'reason' => '');
        }

        if ($first_off === null) {
            $first_off = array('state' => 'off', 'start' => '', 'code' => $code,
                'reason' => ($code === $read['code']) ? $read['reason'] : ws_flow_quick_unusable_reason($code));
        }
    }

    return ($first_off !== null) ? $first_off : $hidden;
}

/**
 * The one sentence a recipe that cannot be used on this site shows: its own
 * for the ways a message leaves, else the templates'
 * (ws_flow_template_unusable_reason()).
 *
 * @param string $code mail | sms | whatsapp | posts | assist |
 *                     assist_level | a code of the templates' reader
 * @return string
 */
function ws_flow_quick_unusable_reason($code)
{
    switch ((string) $code) {
        case 'mail':
            return lang('Set up how e-mail leaves the site to use this template.');
        case 'sms':
            return lang('Set up SMS to use this template.');
        case 'whatsapp':
            return lang('Set up WhatsApp to use this template.');
        case 'posts':
            return lang('Make a place for posts, such as a blog, to use this template.');
    }

    require_once(__DIR__ . '/flow_quick_assist.php');
    $reason = ws_flow_quick_assist_reason($code);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

    return ($reason !== '') ? $reason : ws_flow_template_unusable_reason($code);
}

/**
 * The e-mails a flow started by one event (or start box) writes to the record's person,
 * each with what leads into it (pure).
 *
 * @param array  $graph a normalized graph
 * @param string $event the event, or the kind of a start box of its own (no_order)
 * @return array[] purpose, first (right after the start), days (waited in
 *                 whole days just before it, 0 for none), after (the box
 *                 before that Wait box is such an e-mail right after the
 *                 start)
 */
function ws_flow_quick_person_mails($graph, $event)
{
    $nodes = array();
    $into = array();
    $start = '';

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $nodes[(string) $node['id']] = $node;

        if (((string) $node['kind'] === (string) $event) || (((string) $node['kind'] === 'event') && ((string) ($node['config']['event'] ?? '') === (string) $event))) {
            $start = (string) $node['id'];
        }
    }

    if ($start === '') {
        return array();
    }

    foreach ((array) ($graph['edges'] ?? array()) as $edge) {
        $into[(string) $edge['to']][] = (string) $edge['from'];
    }

    $mails = function ($id) use ($nodes) {
        return isset($nodes[$id]) && ($nodes[$id]['kind'] === 'email') && (($nodes[$id]['config']['recipient'] ?? '') === 'record_person');
    };
    $out = array();

    foreach ($nodes as $id => $node) {
        if (!$mails($id)) {
            continue;
        }

        $mail = array('purpose' => (string) ($node['config']['purpose'] ?? 'info'), 'first' => in_array($start, $into[$id] ?? array(), true), 'days' => 0, 'after' => false);

        foreach ($into[$id] ?? array() as $before) {
            $config = $nodes[$before]['config'] ?? array();

            if ((($nodes[$before]['kind'] ?? '') === 'delay') && (($config['mode'] ?? 'for') === 'for') && (($config['unit'] ?? '') === 'days')) {
                $mail['days'] = (int) ($config['amount'] ?? 0);

                foreach ($into[$before] ?? array() as $first) {
                    $mail['after'] = $mail['after'] || ($mails($first) && in_array($start, $into[$first] ?? array(), true));
                }
            }
        }

        $out[] = $mail;
    }

    return $out;
}

/**
 * How many days after an order is placed a flow writes to the customer
 * again, 0 when it does not: an e-mail as the order comes, a wait and a
 * marketing e-mail, which goes out whether or not the order was delivered
 * by then. Pure.
 *
 * @param array $graph a normalized graph
 * @return int
 */
function ws_flow_quick_after_order_days($graph)
{
    foreach (ws_flow_quick_person_mails($graph, 'order.created') as $mail) {
        if ($mail['after'] && ($mail['purpose'] === 'marketing') && ($mail['days'] > 0)) {
            return $mail['days'];
        }
    }

    return 0;
}

/**
 * The recipes with a note on each that would write to the customer beside a
 * live flow that does so already (pure). What a flow's e-mail says is its
 * owner's text, so the note tells when it goes out and leaves the choice.
 *
 * @param array[] $recipes the catalogue's recipes
 * @param array[] $flows   ws_flows rows (id, name, status)
 * @param array   $graphs  flow id => graph (ws_flows_start_graphs())
 * @return array[] the recipes, each with note ('' for none)
 */
function ws_flow_quick_overlaps($recipes, $flows, $graphs)
{
    $notes = array('thank_order' => '', 'ask_review' => '', 'win_back' => '');
    // The recipes of the shop's automatic e-mails, by the start of each. Two
    // flows on "A product is ordered" are for two products, so it has none.
    $same = array('cart_left' => 'order.abandoned', 'review_due' => 'order.review_due', 'ask_review' => 'order.review_due', 'credit_ending_mail' => 'credit.expiring',
        'access_ending' => 'access.ending', 'subscription_price' => 'subscription.price_changed', 'subscription_changed' => 'subscription.updated', 'order_shipped_mail' => 'order.shipped');

    foreach ((array) $flows as $flow) {
        $graph = $graphs[(int) $flow['id']] ?? null;

        if (((string) $flow['status'] !== 'live') || !is_array($graph)) {
            continue;
        }

        $days = ws_flow_quick_after_order_days($graph);

        foreach (ws_flow_quick_person_mails($graph, 'order.created') as $mail) {
            if ($mail['first'] && ($notes['thank_order'] === '')) {
                $notes['thank_order'] = lang(array('string' => 'Your flow “{var:1}” already writes to the customer when an order is placed. With this one the customer gets two e-mails.', 'vars' => array($flow['name'])));
            }
        }

        if (($days > 0) && ($notes['ask_review'] === '')) {
            $notes['ask_review'] = lang(array('string' => 'Your flow “{var:1}” already writes to the customer again {var:2} day{suffix:2} after the order. If that e-mail asks for a review, pause the flow first, or the customer is asked twice.', 'vars' => array($flow['name'], $days), 'suffix' => array('', ((int) $days === 1) ? '' : 's')));
        }

        foreach (ws_flow_quick_person_mails($graph, 'no_order') as $mail) {
            if (($mail['purpose'] === 'marketing') && ($notes['win_back'] === '')) {
                $notes['win_back'] = lang(array('string' => 'Your flow “{var:1}” already writes to customers who stopped ordering. With this one the customer gets both e-mails.', 'vars' => array($flow['name'])));
            }
        }

        foreach (ws_flow_quick_person_mails($graph, 'order.delivered') as $mail) {
            if ($mail['purpose'] !== 'marketing') {
                continue;
            }

            foreach (array('ask_review', 'review_due') as $key) {
                if (($notes[$key] ?? '') === '') {
                    $notes[$key] = lang(array('string' => 'Your flow “{var:1}” already writes to the customer after a delivery. If that e-mail asks for a review, the customer is asked twice.', 'vars' => array($flow['name'])));
                }
            }
        }

        foreach ($same as $key => $event) {
            if ((($notes[$key] ?? '') === '') && ws_flow_quick_person_mails($graph, $event)) {
                $notes[$key] = lang(array('string' => 'Your flow “{var:1}” already sends the customer an e-mail for this. With this one the customer gets both.', 'vars' => array($flow['name'])));
            }
        }
    }

    foreach ((array) $recipes as $index => $recipe) {
        $recipes[$index]['note'] = $notes[(string) $recipe['key']] ?? '';
    }

    return $recipes;
}

/**
 * What the quick setup offers a person (pure): the areas with the starts
 * they may use, each start (ws_flow_quick_start()), the step groups with
 * the kinds they may add, the recipes made only of kinds open to them, one
 * the site cannot run marked with its sentence
 * (ws_flow_quick_recipe_usable()), and the limits. The dialog also leaves
 * out what the canvas palette leaves out (a box with nothing to work on,
 * such as an MCP box with no server).
 *
 * @param array $fill me, events (event => label, when, record: those the
 *                    person may wait for), starts (the kinds of start box
 *                    offered beside the event start), kinds (the kinds of
 *                    box the person may add here, null for every kind),
 *                    person_kinds (the same without what the site lacks;
 *                    kinds when not given), site (what the site has:
 *                    ws_flow_quick_site_fill(); all of it when not given),
 *                    today, site_language (ws_flow_quick_recipes()),
 *                    currency (the code of the shop's own, '' without one)
 * @return array areas, starts, groups, recipes (each also start, usable,
 *               unusable_code, unusable_reason), first (the recipes listed
 *               first), recipe_areas (key, label), currency (shown beside
 *               a value marked money), limits
 */
function ws_flow_quick_catalogue($fill)
{
    $kinds = ws_flow_kinds();
    $allowed = is_array($fill['kinds'] ?? null) ? $fill['kinds'] : null;
    $may = function ($kind) use ($kinds, $allowed) {
        return isset($kinds[$kind]) && !in_array($kind, ws_flow_kinds_not_offered(), true) && (($allowed === null) || in_array($kind, $allowed, true));
    };
    $start_kinds = array_merge(array('event'), (array) ($fill['starts'] ?? array()));
    $events = (array) ($fill['events'] ?? array());
    $areas = array();
    $starts = array();

    foreach (ws_flow_quick_areas() as $key => $area) {
        $keys = array();

        foreach ($area['starts'] as $start_key) {
            $kind = (strpos($start_key, 'event:') === 0) ? 'event' : $start_key;

            if (!isset($starts[$start_key]) && $may($kind) && in_array($kind, $start_kinds, true)) {
                $start = ws_flow_quick_start($start_key, $events, $kinds);

                if ($start !== null) {
                    $starts[$start_key] = $start;
                }
            }

            if (isset($starts[$start_key])) {
                $keys[] = $start_key;
            }
        }

        if (!empty($keys)) {
            $areas[] = array('key' => $key, 'label' => $area['label'], 'icon' => $area['icon'], 'part' => $area['part'], 'starts' => $keys);
        }
    }

    $groups = array();
    $steps = array();

    foreach (ws_flow_quick_groups() as $key => $group) {
        $list = array_values(array_filter($group['kinds'], $may));

        if (!empty($list)) {
            $groups[] = array('key' => $key, 'label' => $group['label'], 'kinds' => $list);
            $steps = array_merge($steps, $list);
        }
    }

    $recipes = array();

    foreach (ws_flow_quick_recipes($fill) as $recipe) {
        $usable = ws_flow_quick_recipe_usable($recipe, $starts, $fill);

        if ($usable['state'] !== 'hidden') {
            $recipes[] = $recipe + array('start' => $usable['start'], 'usable' => ($usable['state'] === 'ok'),
                'unusable_code' => $usable['code'], 'unusable_reason' => $usable['reason']);
        }
    }

    // The areas the recipes are listed under, those among them whose starts
    // the site has none of included.
    $listed = array();

    foreach (ws_flow_quick_areas() as $key => $area) {
        if (in_array($key, array_column($recipes, 'area'), true)) {
            $listed[] = array('key' => $key, 'label' => $area['label']);
        }
    }

    return array(
        'areas'   => $areas,
        'starts'  => $starts,
        'groups'  => $groups,
        'recipes' => $recipes,
        'first'   => ws_flow_quick_recipes_first(),
        'recipe_areas' => $listed,
        'currency' => (string) ($fill['currency'] ?? ''),
        'limits'  => array('boxes' => WS_FLOW_QUICK_BOXES_MAX, 'only_when' => WS_FLOW_QUICK_ONLY_WHEN_MAX, 'depth' => WS_FLOW_QUICK_DEPTH_MAX),
    );
}

/**
 * The recipes that fit a start of the catalogue and can be used here: those
 * that name it, and those for any start about a record when its run is
 * about one. Pure.
 *
 * @param array  $catalogue ws_flow_quick_catalogue()
 * @param string $key       the start's key
 * @return array[]
 */
function ws_flow_quick_recipes_for($catalogue, $key)
{
    $start = $catalogue['starts'][(string) $key] ?? null;

    if (!is_array($start)) {
        return array();
    }

    return array_values(array_filter($catalogue['recipes'], function ($recipe) use ($start) {
        return $recipe['usable'] && (in_array($start['key'], $recipe['fits'], true) || (in_array('record', $recipe['fits'], true) && ($start['record'] !== '')));
    }));
}

/**
 * The steps the dialog sent, checked and in order (pure): each a kind of
 * the catalogue's groups, its settings, its id (the one sent when it is a
 * box id nothing else holds, else '' for one to be given), its title (the
 * box's label, '' for none) and the steps it holds, which only a condition (on yes) or a For each box (its loop) may.
 *
 * @param mixed    $steps
 * @param string[] $kinds the kinds the catalogue offers as steps
 * @param int      $depth how deep these steps are, 1 at the top
 * @param bool     $loop  inside a For each box
 * @param array    $seen  ids taken so far, id => true
 * @param int      $count boxes placed so far
 * @return array ok, error, steps (id, kind, label, config, steps)
 */
function ws_flow_quick_steps_read($steps, $kinds, $depth, $loop, &$seen, &$count)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'steps' => array());
    };

    if (!is_array($steps)) {
        return $fail(lang('The steps could not be read.'));
    }

    // A condition at the deepest level that holds nothing is no deeper.
    if (($depth > WS_FLOW_QUICK_DEPTH_MAX) && !empty($steps)) {
        return $fail(lang(array('string' => 'Steps may be held at most {var:1} deep.', 'vars' => WS_FLOW_QUICK_DEPTH_MAX)));
    }

    $out = array();

    foreach (array_values($steps) as $step) {
        $kind = is_array($step) && is_string($step['kind'] ?? null) ? $step['kind'] : '';

        if (!in_array($kind, $kinds, true)) {
            return $fail(lang('That step is not offered to you.'));
        }

        $inner = $step['steps'] ?? array();
        $holds = in_array($kind, array('condition', 'for_each'), true);

        if (!$holds && !empty($inner)) {
            return $fail(lang('Only a condition or a loop holds steps of its own.'));
        }

        if (($kind === 'for_each') && $loop) {
            return $fail(lang('A loop cannot hold another loop.'));
        }

        // A loop's End for each box is a box too.
        $count += ($kind === 'for_each') ? 2 : 1;

        if ($count > WS_FLOW_QUICK_BOXES_MAX) {
            return $fail(lang(array('string' => 'A quick setup places at most {var:1} boxes; add more on the canvas.', 'vars' => WS_FLOW_QUICK_BOXES_MAX)));
        }

        $id = is_string($step['id'] ?? null) ? $step['id'] : '';
        // The setup's own boxes take only_when<n> and loop_end<n>, by which
        // the Summary lays their problems under the start and the n-th loop.
        $id = (ws_flow_node_id_valid($id) && !isset($seen[$id]) && !preg_match('/^(only_when|loop_end)[0-9]+$/', $id)) ? $id : '';

        if ($id !== '') {
            $seen[$id] = true;
        }

        $read = array('ok' => true, 'steps' => array());

        if ($holds) {
            $read = ws_flow_quick_steps_read($inner, $kinds, $depth + 1, $loop || ($kind === 'for_each'), $seen, $count);

            if (!$read['ok']) {
                return $read;
            }

            if (($kind === 'for_each') && empty($read['steps'])) {
                return $fail(lang('A loop needs at least one step inside it.'));
            }
        }

        // The box's title, as the step's setting names it (the box's label).
        $label = is_string($step['label'] ?? null) ? ws_flow_line($step['label'], 160) : '';

        $out[] = array('id' => $id, 'kind' => $kind, 'label' => $label, 'config' => is_array($step['config'] ?? null) ? $step['config'] : array(), 'steps' => $read['steps']);
    }

    return array('ok' => true, 'error' => '', 'steps' => $out);
}

/**
 * The comparisons "Only when" takes on a value of a type, as the dialog
 * offers them (OPS in workspace_flow_quick.js) and the canvas's condition
 * box (VALUE_OPS in workspace_flow.js). Pure.
 *
 * @param string $type number or text (anything else is text)
 * @return string[]
 */
function ws_flow_quick_operators($type)
{
    return ($type === 'number') ? array('eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'empty', 'not_empty') : array('eq', 'neq', 'contains', 'empty', 'not_empty');
}

/**
 * The arrow a box leaves on to the step after it in a chain: its first
 * outcome (a task done, an approval approved, a wait over), or any
 * outcome for a Pinegrap AI box that sorts or a Split box, none of whose
 * classes or arms is the one to go on from, and for an assistant's job,
 * whose end is told however it ended. Pure.
 *
 * @param array $kinds ws_flow_kinds()
 * @param array $node  id, kind, config
 * @return string
 */
function ws_flow_quick_on($kinds, $node)
{
    $outcomes = ws_flow_node_arrow_outcomes($kinds[$node['kind']], array('kind' => $node['kind'], 'config' => ws_flow_config_normalize($node['kind'], $node['config'])));
    $first = (string) ($outcomes[0] ?? 'always');

    return (($node['kind'] === 'assist') || (strpos($first, 'class_') === 0) || (strpos($first, 'arm_') === 0)) ? 'always' : $first;
}

/**
 * Lays a chain of steps on the graph (pure): each step a box in the next
 * column, a held step a row lower per depth; every arrow of $into leads
 * into the first step and each step into the next. A condition's steps
 * follow it on yes and what comes after it follows its steps or its no; a
 * condition with no steps lets what comes after it follow on yes only. A
 * For each box's steps follow it on each and end in its End for each box.
 *
 * @param array    $steps ws_flow_quick_steps_read() steps, ids given
 * @param array[]  $into  arrows waiting for the first step: [from, on]
 * @param int      $depth
 * @param array    $build nodes, edges, column, fresh (callable giving a free id)
 * @param array    $kinds ws_flow_kinds()
 * @return array[] the arrows waiting for what comes after the chain
 */
function ws_flow_quick_chain($steps, $into, $depth, &$build, $kinds)
{
    foreach ($steps as $step) {
        $build['nodes'][] = array('id' => $step['id'], 'kind' => $step['kind'], 'label' => (string) ($step['label'] ?? ''), 'x' => $build['column'] * 256, 'y' => ($depth - 1) * 112, 'config' => $step['config']);
        $build['column']++;

        foreach ($into as $arrow) {
            $build['edges'][] = array('from' => $arrow[0], 'to' => $step['id'], 'on' => $arrow[1]);
        }

        if ($step['kind'] === 'condition') {
            $into = empty($step['steps'])
                ? array(array($step['id'], 'yes'))
                : array_merge(ws_flow_quick_chain($step['steps'], array(array($step['id'], 'yes')), $depth + 1, $build, $kinds), array(array($step['id'], 'no')));
        } elseif ($step['kind'] === 'for_each') {
            $inside = ws_flow_quick_chain($step['steps'], array(array($step['id'], 'each')), $depth + 1, $build, $kinds);
            $end = call_user_func($build['fresh'], 'loop_end');
            $build['nodes'][] = array('id' => $end, 'kind' => 'for_each_end', 'label' => '', 'x' => $build['column'] * 256, 'y' => ($depth - 1) * 112,
                'config' => array('for_each' => $step['id'], 'collect' => ''));
            $build['column']++;

            foreach ($inside as $arrow) {
                $build['edges'][] = array('from' => $arrow[0], 'to' => $end, 'on' => $arrow[1]);
            }

            $into = array(array($end, 'done'));
        } else {
            $into = array(array($step['id'], ws_flow_quick_on($kinds, $step)));
        }
    }

    return $into;
}

/**
 * Gives every step without an id a free one, step1, step2 and on, in
 * order, held steps after their box. Pure.
 *
 * @param array    $steps ws_flow_quick_steps_read() steps
 * @param callable $fresh gives a free id for a stem
 * @return array
 */
function ws_flow_quick_ids($steps, $fresh)
{
    foreach ($steps as $n => $step) {
        $steps[$n]['id'] = ($step['id'] !== '') ? $step['id'] : call_user_func($fresh, 'step');
        $steps[$n]['steps'] = ws_flow_quick_ids($step['steps'], $fresh);
    }

    return $steps;
}

/**
 * The choices as a draft graph (pure): the start box, a Read a record box
 * when a condition or a step reads the start's record ({{node.read.…}}),
 * one condition box per "Only when" condition on yes, then the steps
 * (ws_flow_quick_chain()). What is wrong with a choice is refused here;
 * what a box still lacks is a problem of the draft, as on the canvas.
 *
 * @param array $catalogue ws_flow_quick_catalogue()
 * @param array $choices   see the file's docblock
 * @return array ok, error, field, name, graph
 */
function ws_flow_quick_graph($catalogue, $choices)
{
    $choices = is_array($choices) ? $choices : array();
    $fail = function ($error, $field) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'name' => '', 'graph' => null);
    };
    $start = $catalogue['starts'][is_string($choices['start'] ?? null) ? $choices['start'] : ''] ?? null;

    if (!is_array($start)) {
        return $fail(lang('Choose what starts the flow.'), 'start');
    }

    $kinds = ws_flow_kinds();
    $offered = array();

    foreach ($catalogue['groups'] as $group) {
        $offered = array_merge($offered, $group['kinds']);
    }

    // An assistant's job only as a ready setup brought it.
    require_once(__DIR__ . '/flow_quick_assist.php');
    $assist = ws_flow_quick_assist_steps($choices['steps'] ?? null, $catalogue['recipes'] ?? array());

    if (!$assist['ok']) {
        return $fail(lang('That step is not offered to you.'), 'steps');
    }

    $choices['steps'] = $assist['steps'];
    $offered = $assist['used'] ? array_merge($offered, array('assist')) : $offered;

    $seen = array('start' => true, 'read' => true);
    $count = 1;
    $steps = ws_flow_quick_steps_read($choices['steps'] ?? null, $offered, 1, false, $seen, $count);

    if (!$steps['ok']) {
        return $fail($steps['error'], 'steps');
    }

    if (empty($steps['steps'])) {
        return $fail(lang('Choose at least one step.'), 'steps');
    }

    $fields = array();

    foreach ($start['fields'] as $field) {
        $fields[$field['key']] = $field;
    }

    $when = is_array($choices['only_when'] ?? null) ? array_values($choices['only_when']) : array();
    $rules = array();
    $read = (strpos((string) json_encode($choices['steps']), '{{node.read.') !== false);

    if (count($when) > WS_FLOW_QUICK_ONLY_WHEN_MAX) {
        return $fail(lang(array('string' => 'A start may be narrowed by at most {var:1} conditions.', 'vars' => WS_FLOW_QUICK_ONLY_WHEN_MAX)), 'only_when');
    }

    foreach ($when as $row) {
        $key = is_array($row) && is_string($row['field'] ?? null) ? $row['field'] : '';

        if (!isset($fields[$key])) {
            return $fail(lang('Choose a value of the start for each condition.'), 'only_when');
        }

        // The comparisons of the value's type, as the dialog offers them; one
        // it does not know is refused, never kept as another.
        $op = is_string($row['op'] ?? null) ? $row['op'] : '';

        if (!in_array($op, ws_flow_quick_operators($fields[$key]['type']), true)) {
            return $fail(lang('Choose a comparison of the value\'s type for each condition.'), 'only_when');
        }

        // Empty and not empty compare with nothing; the others with a value.
        $bare = in_array($op, array('empty', 'not_empty'), true);
        $value = (!$bare && is_scalar($row['value'] ?? null)) ? ws_flow_line($row['value'], 500) : '';

        if (!$bare && ($value === '')) {
            return $fail(lang('Give each condition a value to compare with.'), 'only_when');
        }

        list($source, $name) = explode('.', $key, 2);
        $read = $read || ($source === 'record');
        $rules[] = array('type' => 'value', 'ref' => ($source === 'record') ? '{{node.read.' . $name . '}}' : '{{trigger.' . $name . '}}',
            'op' => $op, 'value' => $value);
    }

    if ($read && !is_array($start['read'])) {
        return $fail(lang('The start is not about a record a flow can read.'), 'only_when');
    }

    if ($count + count($rules) + ($read ? 1 : 0) > WS_FLOW_QUICK_BOXES_MAX) {
        return $fail(lang(array('string' => 'A quick setup places at most {var:1} boxes; add more on the canvas.', 'vars' => WS_FLOW_QUICK_BOXES_MAX)), 'steps');
    }

    $fresh = function ($stem) use (&$seen) {
        for ($n = 1; isset($seen[$stem . $n]); $n++) {
        }

        $seen[$stem . $n] = true;

        return $stem . $n;
    };

    $config = is_array($choices['config'] ?? null) ? $choices['config'] : array();

    if ($start['kind'] === 'event') {
        $config['event'] = $start['event'];

        // A flow made now hears a shipment without a tracking number too, as
        // a start box newly drawn on the canvas does.
        if (ws_flow_event_takes_untracked($start['event'])) {
            $config += array('untracked' => true);
        }

        if (ws_flow_event_takes_days($start['event'])) {
            $config += array('days_before' => PG_EVENT_DAYS_BEFORE);
        }
    }

    $build = array('nodes' => array(array('id' => 'start', 'kind' => $start['kind'], 'label' => '', 'x' => 0, 'y' => 0, 'config' => $config)),
        'edges' => array(), 'column' => 1, 'fresh' => $fresh);
    $into = array(array('start', 'next'));
    $before = array();

    if ($read) {
        // A start narrowed to one form reads that form's answers one by one.
        $form = ($start['read']['record'] === 'form') ? (int) ($config['page_id'] ?? 0) : 0;
        $before[] = array('id' => 'read', 'kind' => 'record_get', 'config' => $start['read'] + (($form > 0) ? array('page_id' => $form) : array()), 'steps' => array());
    }

    foreach ($rules as $rule) {
        $before[] = array('id' => $fresh('only_when'), 'kind' => 'condition', 'config' => array('rule' => $rule), 'steps' => array());
    }

    $into = ws_flow_quick_chain($before, $into, 1, $build, $kinds);
    ws_flow_quick_chain(ws_flow_quick_ids($steps['steps'], $fresh), $into, 1, $build, $kinds);

    $name = ws_flow_line($choices['name'] ?? '', 160);

    return array(
        'ok'    => true,
        'error' => '',
        'field' => '',
        'name'  => ($name !== '') ? $name : ws_flow_line($start['label'], 160),
        'graph' => ws_flow_graph_normalize(array('v' => 1, 'nodes' => $build['nodes'], 'edges' => $build['edges'], 'notes' => array())),
    );
}

/**
 * What ws_flow_quick_catalogue() is filled with for a person: the events
 * they may wait for, the start boxes open to them and, for a role-3
 * member, the kinds of box their own flows hold (ws_flow_member_kinds()).
 * null for whoever does not build flows.
 *
 * @param array      $viewer
 * @param array|null $scheduled ws_scheduled_js_config($viewer, true), read when null
 * @param array|null $lists     tables (a row start has a table to start on), no_order (the start is open to them); read when null. Beside them assist (ws_step_assist_form()) and posts (there is a place for a post), when at hand
 * @return array|null
 */
function ws_flow_quick_fill($viewer, $scheduled = null, $lists = null)
{
    if (!ws_flows_ready() || !ws_flow_builder($viewer)) {
        return null;
    }

    if ($scheduled === null) {
        $scheduled = function_exists('ws_scheduled_js_config') ? ws_scheduled_js_config($viewer, true) : null;
    }

    if (!is_array($scheduled)) {
        return null;
    }

    if ($lists === null) {
        $lists = array(
            'tables'   => function_exists('ws_flow_row_tables') && !empty(ws_flow_row_tables($viewer)),
            'no_order' => function_exists('ws_flow_no_order_refusal') && (ws_flow_no_order_refusal($viewer) === ''),
        );
    }

    $catalog = function_exists('ws_events_catalog') ? ws_events_catalog() : array();
    $events = array();

    foreach (array_keys((array) ($scheduled['events']['list'] ?? array())) as $event) {
        if (isset($catalog[$event])) {
            $events[$event] = array('label' => (string) $catalog[$event]['label'], 'when' => (string) $catalog[$event]['when'], 'record' => (string) $catalog[$event]['record']);
        }
    }

    $starts = array('manual', 'schedule', 'mention', 'web');

    if (!empty($scheduled['join'])) {
        $starts[] = 'join';
    }

    if (!empty($lists['tables'])) {
        $starts[] = 'row';
    }

    if (!empty($lists['no_order'])) {
        $starts[] = 'no_order';
    }

    $member = (ws_flow_builder_kind($viewer) === 'member');
    $kinds = $member ? ws_flow_member_kinds() : null;
    $person_kinds = $kinds;

    // With the Workspace off the boxes and starts that need it are left out.
    if (!ws_enabled()) {
        $kinds = array_values(array_diff(($kinds === null) ? array_keys(ws_flow_kinds()) : $kinds, ws_flow_kinds_workspace()));
    }

    require_once(__DIR__ . '/flow_quick_assist.php');

    // The SMS box only where the site can send SMS (ws_step_sms_check()).
    $sms = function_exists('pg_sms_ready') && pg_sms_ready();
    $whatsapp = ws_step_whatsapp_ready();

    if (!$sms) {
        $kinds = array_values(array_diff(($kinds === null) ? array_keys(ws_flow_kinds()) : $kinds, array('sms')));
    }

    // The WhatsApp box only where WhatsApp is set up (ws_step_whatsapp_check()).
    if (!$whatsapp) {
        $kinds = array_values(array_diff(($kinds === null) ? array_keys(ws_flow_kinds()) : $kinds, array('whatsapp')));
    }

    return array(
        'me'     => (int) $viewer['id'],
        'currency' => pg_shop_currency_code(),
        'events' => $events,
        'starts' => $starts,
        'kinds'  => $kinds,
        'person_kinds' => $person_kinds,
        'assist' => ws_flow_quick_assist_fill($viewer, $lists['assist'] ?? null),
        'cart_page' => isset($events['order.abandoned']) ? ws_flow_quick_cart_page() : '',
        'site'   => array('posts' => $lists['posts'] ?? true) + ws_flow_quick_site_fill($scheduled, array_keys($catalog)) + array('sms' => $sms, 'whatsapp' => $whatsapp),
    );
}

/**
 * The address of the page that opens a left cart by its code (?r=): the
 * cart's, else the page that holds cart and checkout in one, on a page any
 * customer can open, whoever sets the flow up.
 *
 * @return string '' when the shop has no such page
 */
function ws_flow_quick_cart_page()
{
    $open = function ($folder_id) {
        return !pg_page_is_draft($folder_id) && in_array(get_access_control_type($folder_id), array('public', 'guest', 'registration'), true);
    };
    $widgets = pg_sw_page_type_widgets();

    foreach (array('shopping cart', 'express order') as $type) {
        $page = pg_page_type_live_row($type, 'page_name, page_folder');

        if (!$page || !$open((int) $page['page_folder'])) {
            $page = pg_sw_first_viewable_page(pg_sw_widget_pages($widgets[$type]), $open, array(pg_sw_home_style_id()));
        }

        if ($page) {
            return URL_SCHEME . HOSTNAME_SETTING . PATH . encode_url_path((string) $page['page_name']);
        }
    }

    return '';
}

/**
 * What the site has, for the recipes it cannot run
 * (ws_flow_quick_recipe_usable()): what the templates' reader is filled
 * with (ws_flow_templates_for()) and whether e-mail leaves; the caller adds
 * sms and whatsapp, which it has asked already.
 *
 * @param array    $scheduled ws_scheduled_js_config($viewer, true)
 * @param string[] $catalog   the keys of ws_events_catalog(), which the
 *                            caller has read
 * @return array
 */
function ws_flow_quick_site_fill($scheduled, $catalog)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_settings.php');

    return array(
        'events'       => array_keys((array) ($scheduled['events']['list'] ?? array())),
        // None while the site's events are not set up.
        'site_events'  => is_array($scheduled['events'] ?? null) ? $catalog : array(),
        'metrics'      => array_keys((array) ($scheduled['metrics'] ?? array())),
        'site_metrics' => function_exists('ws_scheduled_metrics') ? array_keys(ws_scheduled_metrics()) : array(),
        // The starts the site offers and never raises, where it knows them.
        'starts_off'   => function_exists('ws_flow_starts_off_here') ? ws_flow_starts_off_here() : array(),
        'join'         => !empty($scheduled['join']),
        'recap_ai'     => !empty($scheduled['recap_ai']),
        'modules'      => array(
            'store' => defined('ECOMMERCE') && (ECOMMERCE === true),
            'erp'   => defined('ERP_ENABLED') && ERP_ENABLED,
        ),
        'workspace'    => ws_enabled(),
        // Without a server, account or service e-mail leaves by PHP's mail().
        'mail'         => pg_mail_settings_ready() || function_exists('mail'),
    );
}

/**
 * A flow made from the choices: the catalogue filled for the person, the
 * choices made a graph (ws_flow_quick_graph()), saved as a new draft
 * through the store with its home and, with publish, published through
 * Publish's own checks. A refused publish keeps the draft and comes back
 * as publish_error, as a template's setup does.
 *
 * @param array $viewer
 * @param array $data   the choices, channel_id (home) and publish (bool)
 * @return array ok, error, status, field, flow_id, draft_rev, problems,
 *               published, publish_error
 */
function ws_flow_quick_setup($viewer, $data)
{
    $none = array('flow_id' => 0, 'draft_rev' => 0, 'problems' => array(), 'published' => false, 'publish_error' => '');
    $fill = ws_flow_quick_fill($viewer);

    if ($fill === null) {
        return ws_flow_refusal(lang('Only people in the team can build flows.'), 403) + $none;
    }

    $built = ws_flow_quick_graph(ws_flow_quick_catalogue($fill), $data);

    if (!$built['ok']) {
        return ws_flow_refusal($built['error'], 422, $built['field']) + $none;
    }

    $saved = ws_flow_save($viewer, array('name' => $built['name'], 'channel_id' => max(0, (int) ($data['channel_id'] ?? 0)), 'graph' => $built['graph']));

    if (!$saved['ok']) {
        return $saved + $none;
    }

    $out = array('ok' => true, 'error' => '', 'status' => 201, 'field' => '', 'flow_id' => (int) $saved['flow_id'], 'draft_rev' => (int) $saved['draft_rev'],
        'problems' => $saved['problems'], 'published' => false, 'publish_error' => '');

    if (empty($data['publish'])) {
        return $out;
    }

    $flow = ws_flow_for($viewer, (int) $saved['flow_id'], 'edit');
    $published = $flow ? ws_flow_publish($viewer, $flow, array('draft_rev' => (int) $saved['draft_rev'])) : ws_flow_refusal(lang('The flow could not be published.'));

    $out['published'] = !empty($published['ok']);
    $out['publish_error'] = $out['published'] ? '' : (string) $published['error'];

    return $out;
}

/**
 * What keeps the choices from starting, before anything is saved: the graph
 * ws_flow_quick_setup() would make (ws_flow_quick_graph()), asked of the
 * publish check itself (ws_flow_publish_check()) as a flow of the person's
 * with no id yet. The Summary marks the steps by the answer, so it says
 * ready only where publishing says yes. A refusal of the whole flow, such as
 * its home channel's, is a problem of no box.
 *
 * @param array $viewer
 * @param array $catalogue ws_flow_quick_catalogue()
 * @param array $choices   see the file's docblock, and channel_id (home)
 * @return array ok, error, status, field, problems (node, code, text)
 */
function ws_flow_quick_problems($viewer, $catalogue, $choices)
{
    $built = ws_flow_quick_graph($catalogue, $choices);

    if (!$built['ok']) {
        return ws_flow_refusal($built['error'], 422, $built['field']) + array('problems' => array());
    }

    $check = ws_flow_publish_check($viewer, array('id' => 0, 'owner_id' => (int) $viewer['id'], 'channel_id' => max(0, (int) ($choices['channel_id'] ?? 0)),
        'name' => $built['name'], 'status' => 'draft', 'draft' => json_encode($built['graph'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'draft_rev' => 1, 'version_id' => 0));
    $found = (array) ($check['problems'] ?? array());

    if (!$check['ok'] && empty($found)) {
        $found[] = ws_flow_problem('refused', null, null, (string) $check['error']);
    }

    $problems = array();

    foreach ($found as $problem) {
        $problems[] = array('node' => (string) ($problem['node'] ?? ''), 'code' => (string) ($problem['code'] ?? ''), 'text' => (string) ($problem['text'] ?? ''));
    }

    return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '', 'problems' => $problems);
}

/**
 * The quick setup's dry check for a person: what publishing would refuse of
 * the same choices, nothing saved.
 *
 * @param array $viewer
 * @param array $data   the choices and channel_id (home)
 * @return array ok, error, status, field, problems
 */
function ws_flow_quick_check($viewer, $data)
{
    $fill = ws_flow_quick_fill($viewer);

    if ($fill === null) {
        return ws_flow_refusal(lang('Only people in the team can build flows.'), 403) + array('problems' => array());
    }

    return ws_flow_quick_problems($viewer, ws_flow_quick_catalogue($fill), $data);
}

/**
 * The catalogue the quick setup dialog reads, filled for the person, a
 * recipe beside a live flow that already writes to the customer with its
 * note (ws_flow_quick_overlaps()); null for whoever does not build flows.
 *
 * @param array      $viewer
 * @param array|null $scheduled see ws_flow_quick_fill()
 * @param array|null $lists     see ws_flow_quick_fill()
 * @return array|null
 */
function ws_flow_quick_for($viewer, $scheduled = null, $lists = null)
{
    $fill = ws_flow_quick_fill($viewer, $scheduled, $lists);

    if ($fill === null) {
        return null;
    }

    $catalogue = ws_flow_quick_catalogue($fill);

    // Only live flows write to anybody; a person without the e-mail box has
    // none of these recipes to be warned about.
    if (array_intersect(array('thank_order', 'ask_review', 'win_back'), array_column(array_filter($catalogue['recipes'], function ($recipe) {
        return $recipe['usable'];
    }), 'key'))) {
        $flows = array_values(array_filter(ws_flows_with_converted($viewer, ws_flows_list($viewer)), function ($flow) {
            return (string) $flow['status'] === 'live';
        }));
        $catalogue['recipes'] = ws_flow_quick_overlaps($catalogue['recipes'], $flows, empty($flows) ? array() : ws_flows_start_graphs($flows));
    }

    return $catalogue;
}
