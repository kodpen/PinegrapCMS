<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the accounting, translation, calendar, booking, form,
 * campaign and volunteer records Pinegrap AI reads beside its tags, and the
 * team's plan and memory, as the tool read_module of ws_ai_step() (ai.php).
 *
 * A module kind is a list or one record of the Site API's own GET routes
 * (accounts, invoices, receipts, stock, a translation's progress, calendar
 * events, bookings and the rest), run in this request
 * through the route's handler (ws_report_ai_route_run()), so Pinegrap AI
 * reads what Claude reads through the same route. The Workspace routes
 * read their caller from the calling application (ws_api_viewer()), which
 * a panel request does not have, so the plan's items and the memory are
 * read through the functions those routes call, with the person who asked
 * as the viewer and the same answer the routes give. A route that narrows
 * its rows by the calling application's owner (forms, campaigns,
 * volunteers, quote templates) has a row function, its handler's name with
 * _for, that takes the owner: the route passes its application's, this
 * read passes the person who asked (ws_report_ai_route_for()). The day,
 * time, the plan board, departments, commands and the meeting link are
 * Workspace routes whose row functions take the viewer the same way; the
 * meeting link is the asker's own, as their booking page publishes it.
 *
 * Each read checks the application's scope first: a scope Pinegrap AI's
 * application lacks is answered with the permission to grant and where,
 * the insufficient_scope hint Claude gets (pg_agent_guide_hint()). Then
 * the scope narrowed to what the person who asked may delegate
 * (api_effective_scopes()). A request asked in a channel closed to
 * Pinegrap AI reads none. Nothing is written.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The most rows one read lists, and the rows read when none is asked.
define('WS_AI_MODULE_READS_LIMIT_MAX', 50);
define('WS_AI_MODULE_READS_LIMIT', 20);

// The days of the plan read when no end is asked, and the most.
define('WS_AI_MODULE_READS_PLAN_DAYS', 14);
define('WS_AI_MODULE_READS_PLAN_DAYS_MAX', 62);

/**
 * The kinds read_module reads: key => area (erp, erp_cash, translations,
 * calendars, bookings, volunteers, forms, campaigns, workspace, plans), list (the list route's id, ''
 * when there is none), get (the one-record route's id, '' when there is
 * none), scope (both routes' scope), query (the tool's argument => the
 * list route's query parameter it fills; of fills the path's {id} when
 * the list route has one) and about (for the model). A workspace kind has
 * no route of its own here: its reader runs the routes' functions. A plans
 * kind is a Workspace route whose row function takes the viewer.
 * Pure.
 *
 * @return array[]
 */
function ws_ai_module_reads_catalogue()
{
    $kind = function ($area, $list, $get, $scope, $query, $about) {
        return array('area' => $area, 'list' => $list, 'get' => $get, 'scope' => $scope, 'query' => $query, 'about' => $about);
    };
    $dated = function ($of, $from, $to, $more = array()) {
        return array_filter(array('of' => $of, 'from' => $from, 'to' => $to) + $more, 'strlen');
    };

    return array(
        // ── Accounting ──
        'accounts'              => $kind('erp', 'erp.accounts.list', 'erp.accounts.get', 'erp:read', array('search' => 'search', 'status' => 'status'), 'current accounts, customers and suppliers, with balances'),
        'account_transactions'  => $kind('erp', 'erp.accounts.transactions', '', 'erp:read', $dated('{id}', 'from', 'to'), 'an account\'s statement (of_id: the account)'),
        'invoices'              => $kind('erp', 'erp.invoices.list', 'erp.invoices.get', 'erp:read', $dated('account_id', 'issued_from', 'issued_to', array('search' => 'number', 'status' => 'status')), 'invoices (search: a number; of_id: an account)'),
        'invoice_recurrences'   => $kind('erp', 'erp.invoice_recurrences.list', '', 'erp:read', array('of' => 'account_id', 'status' => 'status'), 'recurring invoices (of_id: an account)'),
        'waybills'              => $kind('erp', 'erp.waybills.list', 'erp.waybills.get', 'erp:read', $dated('account_id', 'shipped_from', 'shipped_to', array('status' => 'status')), 'delivery notes (of_id: an account)'),
        'quotes'                => $kind('erp', 'erp.quotes.list', 'erp.quotes.get', 'erp:read', $dated('account_id', 'issued_from', 'issued_to', array('search' => 'number', 'status' => 'status')), 'sales quotes (search: a number; of_id: an account)'),
        'purchase_orders'       => $kind('erp', 'erp.purchase_orders.list', 'erp.purchase_orders.get', 'erp:read', $dated('account_id', 'issued_from', 'issued_to', array('search' => 'number', 'status' => 'status')), 'purchase orders (search: a number; of_id: a supplier\'s account)'),
        'expenses'              => $kind('erp', 'erp.expenses.list', 'erp.expenses.get', 'erp:read', $dated('category_id', 'from', 'to', array('search' => 'search', 'status' => 'status')), 'expenses (of_id: a category)'),
        'expense_categories'    => $kind('erp', 'erp.expense_categories.list', '', 'erp:read', array(), 'expense categories'),
        'stock_levels'          => $kind('erp', 'erp.stock.levels', '', 'erp:read', array('search' => 'search'), 'stock on hand and its value'),
        'stock_moves'           => $kind('erp', 'erp.stock.moves', '', 'erp:read', $dated('product_id', 'from', 'to'), 'the stock ledger (of_id: a product)'),
        'stock_plan'            => $kind('erp', 'erp.stock_plan.list', '', 'erp:read', array('of' => 'product_id', 'status' => 'state'), 'what to reorder (of_id: a product)'),
        'makes'                 => $kind('erp', 'erp.makes.list', 'erp.makes.get', 'erp:read', $dated('product_id', 'from', 'to', array('status' => 'status')), 'makes: goods used up and goods made from them (of_id: a product)'),
        'stock_counts'          => $kind('erp', 'erp.stock_counts.list', 'erp.stock_counts.get', 'erp:read', array('status' => 'status'), 'stock counts'),
        'order_profit'          => $kind('erp', '', 'erp.orders.profit', 'erp:read', array(), 'one order\'s profit (id: the order)'),
        'quote_templates'       => $kind('erp', 'erp.quote_templates.list', 'erp.quote_templates.get', 'erp:read', array(), 'the quote templates of the person who asked'),
        'profitability'         => $kind('erp', 'erp.profitability', '', 'erp:read', $dated('product_id', 'from', 'to'), 'the orders\' own profit by channel and product, the period\'s expenses left out (of_id: a product); a month\'s or year\'s profit is read_report profit'),
        'receipts'              => $kind('erp_cash', 'erp.receipts.list', 'erp.receipts.get', 'erp_cash:read', $dated('account_id', 'from', 'to'), 'cash receipts and payments (of_id: an account)'),
        'cash_accounts'         => $kind('erp_cash', 'erp.cash_accounts.list', '', 'erp_cash:read', array(), 'tills and bank accounts, with balances'),
        'cheques'               => $kind('erp_cash', 'erp.cheques.list', 'erp.cheques.get', 'erp_cash:read', $dated('account_id', 'due_from', 'due_to', array('status' => 'status')), 'cheques and notes (of_id: an account; from/to: the due date)'),

        // ── Translations ──
        'languages'             => $kind('translations', 'translations.languages.list', '', 'translations:read', array(), 'the site\'s languages and how far each is translated'),
        'translation_progress'  => $kind('translations', '', 'translations.pages.get', 'translations:read', array(), 'one page\'s translation progress in each language (id: the page)'),
        'translation_strings'   => $kind('translations', 'translations.strings.list', '', 'translations:read', array('language' => 'language', 'search' => 'search', 'status' => 'status', 'of' => 'page_id'), 'translated strings of a language (language needed; of_id: a page)'),
        'glossary'              => $kind('translations', 'translations.glossary.list', '', 'translations:read', array('language' => 'language'), 'the translation glossary'),
        'translation_updates'   => $kind('translations', 'translations.updates.list', 'translations.updates.get', 'translations:read', array('language' => 'language', 'status' => 'status'), 'a language\'s translation jobs, waiting, running, done or failed, with their counts (language needed for a list)'),

        // ── Calendars and bookings ──
        'calendars'             => $kind('calendars', 'calendars.list', '', 'calendars:read', array(), 'the site\'s calendars'),
        'calendar_events'       => $kind('calendars', 'calendars.events', 'calendars.event_get', 'calendars:read', $dated('calendar_id', 'from', 'to', array('search' => 'search')), 'calendar events (of_id: a calendar; from/to: those on in these days, repeats included)'),
        'calendar_locations'    => $kind('calendars', 'calendars.locations', 'calendars.location_get', 'calendars:read', array(), 'event locations'),
        'event_reservations'    => $kind('calendars', 'calendars.event_reservations', '', 'calendars:read', array('of' => '{id}'), 'an event\'s reservations (of_id: the event)'),
        'bookings'              => $kind('bookings', 'bookings.list', 'bookings.get', 'bookings:read', array('of' => 'resource_id', 'status' => 'status', 'from' => 'from', 'to' => 'to'), 'appointments booked, each with the rooms and devices it took (of_id: a room or device; a name with customer_sees false is not for the customer)'),
        'booking_times'         => $kind('bookings', 'bookings.slots', '', 'bookings:read', array('of' => 'booking', 'search' => 'service', 'from' => 'day'), 'the free times of one day, by staff member, in the site\'s time zone (from: the day, needed; of_id: a booking, for the times it may move to and whom it may go to; else search: a service\'s id, for a new one)'),
        'booking_rooms'         => $kind('bookings', 'bookings.resources.list', 'bookings.resources.get', 'bookings:read', array(), 'the rooms and devices bookings take, with their days out of use (open_hours: the only hours of such a day it can be booked in; none, closed all day)'),
        'booking_room_day'      => $kind('bookings', 'bookings.resources.day', '', 'bookings:read', array('of' => '{id}', 'from' => 'day'), 'when a room or device is taken on one day, in the site\'s time zone (of_id: the room or device; from: the day, needed)'),
        'booking_services'      => $kind('bookings', 'bookings.services.list', '', 'bookings:read', array(), 'the services booked, each with the rooms and devices it needs'),
        'volunteer_programmes'  => $kind('volunteers', 'volunteer.programmes', '', 'customers:read', array('status' => 'state'), 'volunteer programmes and their roles'),
        'volunteer_shifts'      => $kind('volunteers', 'volunteer.shifts', '', 'customers:read', $dated('programme_id', 'from', 'to', array('search' => 'place')), 'volunteer shifts and who is signed up (of_id: a programme; search: a place)'),
        'volunteer_hours'       => $kind('volunteers', 'volunteer.hours', '', 'customers:read', $dated('programme_id', 'from', 'to', array('status' => 'status')), 'volunteer hours logged (of_id: a programme)'),

        // ── Forms ──
        'forms'                 => $kind('forms', 'forms.list', 'forms.get', 'forms:read', array(), 'the site\'s forms; one by id with its fields'),
        'form_fields'           => $kind('forms', 'forms.fields', '', 'forms:read', array('of' => '{id}'), 'a form\'s fields (of_id: the form)'),
        'form_submissions'      => $kind('forms', 'forms.submissions', 'forms.submission_get', 'forms:read', array('of' => '{id}', 'search' => 'reference_code', 'status' => 'ticket_state'), 'what came in on a form (of_id: the form; search: a reference code; status: standing for the attendees alone, without cancelled orders and given back tickets, or order_cancelled, given_back, partly_given_back; ticket_state in a row says it; id: one submission with its answers)'),
        'submission_replies'    => $kind('forms', 'forms.submission_replies', '', 'forms:read', array('of' => '{id}'), 'the replies sent to a submission (of_id: the form; id: the submission)'),
        'submission_revisions'  => $kind('forms', 'forms.submission_revisions', '', 'forms:read', array('of' => '{id}'), 'a submission\'s earlier versions (of_id: the form; id: the submission)'),
        'form_record_view'      => $kind('forms', 'forms.record_view', '', 'forms:read', array('of' => '{id}'), 'how a form\'s records are shown on the site (of_id: the form)'),
        'application_programmes' => $kind('forms', 'forms.application_programs', '', 'forms:read', array('of' => 'form_id', 'status' => 'status'), 'application programmes run on forms (of_id: a form)'),
        'application_entries'   => $kind('forms', 'forms.application_entries', '', 'forms:read', array('of' => '{id}'), 'a programme\'s applications, rounds and decisions (of_id: the programme)'),

        // ── Campaigns ──
        'campaigns'             => $kind('campaigns', 'campaigns.list', 'campaigns.get', 'campaigns:read', array('status' => 'status', 'search' => 'q'), 'e-mail campaigns (search: words of the subject)'),
        'campaign_recipients'   => $kind('campaigns', 'campaigns.recipients', '', 'campaigns:read', array('of' => '{id}', 'status' => 'status'), 'the addresses a campaign goes to (of_id: the campaign)'),
        'sms_campaigns'         => $kind('campaigns', 'campaigns.sms.list', '', 'campaigns:read', array('status' => 'status'), 'SMS campaigns'),
        'campaign_profiles'     => $kind('campaigns', 'campaigns.profiles.list', 'campaigns.profiles.get', 'campaigns:read', array('search' => 'q'), 'campaign profiles, the e-mails sent on an action'),

        // ── Workspace ──
        'plan_items'            => $kind('workspace', '', '', 'tasks:read', array(), 'the team\'s plan: meetings, leave, visits (from/to: days, ' . WS_AI_MODULE_READS_PLAN_DAYS . ' days from today when left out)'),
        'task_parts'            => $kind('workspace', '', '', 'tasks:read', array(), 'one task\'s notes and time entries with their ids, its checklist items by number, its repeat and the assistant it is with (id: the task)'),
        'task_bin'              => $kind('workspace', '', '', 'tasks:read', array(), 'the deleted tasks the person who asked may bring back (of_id: a channel)'),
        'board_parts'           => $kind('workspace', '', '', 'workspace:read', array(), 'a channel\'s board: its columns and its task fields with their ids, and whether the person who asked may change them (id: the channel, this one when left out)'),
        'board_file'            => $kind('workspace', '', '', 'workspace:read', array(), 'what a Trello board\'s JSON export would bring in as a new channel (id: the message that carries the file; of_id: a file of the file manager)'),
        'memory'                => $kind('workspace', '', '', 'workspace:read', array('search' => 'search'), 'the channel\'s memory (of_id: another channel; search: words; id: one entry with its text)'),

        // ── The day and the plan board, read through the routes' row
        // functions with the person who asked as the viewer ──
        'my_day'                => $kind('plans', 'workspace.my_day.get', '', 'workspace:read', array(), 'the day of the person who asked: tasks due by their own day (tasks_date), the timer, today\'s plan items, approvals and read receipts waiting, what was written to them'),
        'time_entries'          => $kind('plans', 'workspace.time.list', '', 'tasks:read', array('from' => 'from', 'to' => 'to'), 'the time the person who asked wrote on tasks (from/to: days, this week when left out)'),
        'decisions'             => $kind('plans', 'workspace.decisions.list', '', 'workspace:read', array('search' => 'search', 'from' => 'from', 'to' => 'to', 'of' => 'channel_id'), 'what was decided in the channels the person who asked reads, newest first, each with its channel, its message (id, cited as <#message:ID>) and the tasks already made from it (of_id: a channel; search: words; from/to: days)'),
        'plan_board'            => $kind('plans', 'workspace.plan.get', '', 'tasks:read', array('from' => 'from', 'of' => 'department_id'), 'the planning board: each person\'s load per day for a week (from: the first day; of_id: a department)'),
        'departments'           => $kind('plans', 'workspace.departments.list', '', 'workspace:read', array(), 'the departments with their members and leads'),
        'commands'              => $kind('plans', 'workspace.commands.list', '', 'workspace:read', array(), 'the / commands the person who asked may type in a channel'),
        'meeting_link'          => $kind('plans', 'workspace.meeting_link.get', '', 'workspace:read', array(), 'the meeting link of the person who asked, as their booking page shows it'),
    );
}

/**
 * Which of the asker's rights an area needs (ws_viewer() keys), '' for
 * none beyond membership: the scope the route checks decides the rest.
 * Pure.
 *
 * @param string $area
 * @return string
 */
function ws_ai_module_reads_area_right($area)
{
    $rights = array('erp' => 'erp', 'erp_cash' => 'erp_cash', 'calendars' => 'calendars');

    return $rights[$area] ?? '';
}

/**
 * The kinds offered to a request: none to an MCP server's alias, a flow's
 * assistant job or a Studio request (their own tools); an area's kinds
 * only to a person who holds its right. Pure.
 *
 * @param array      $row    ws_ai_requests row
 * @param array|null $asker  ws_ai_viewer()
 * @param bool       $studio the request is the Studio's own
 * @return string[] keys of ws_ai_module_reads_catalogue()
 */
function ws_ai_module_reads_offered_for($row, $asker, $studio)
{
    if (!$asker || $studio || ((int) ($row['mcp_server_id'] ?? 0) > 0) || ((int) ($row['assist_job_id'] ?? 0) > 0)) {
        return array();
    }

    $out = array();

    foreach (ws_ai_module_reads_catalogue() as $key => $kind) {
        $right = ws_ai_module_reads_area_right($kind['area']);

        if (($right === '') || !empty($asker[$right])) {
            $out[] = $key;
        }
    }

    return $out;
}

/**
 * ws_ai_module_reads_offered_for() for a request as it is stored.
 *
 * @param array      $row
 * @param array|null $asker
 * @return string[]
 */
function ws_ai_module_reads_offered($row, $asker)
{
    $studio = ((int) ($row['page_id'] ?? 0) > 0) && ws_design_ai() && pg_design_ai_is_design_request($row);

    return ws_ai_module_reads_offered_for($row, $asker, $studio);
}

/**
 * The tool, in the chat API's function format, with flat arguments.
 *
 * @param callable $tool ws_ai_tools()'s maker
 * @param string[] $keys the kinds offered
 * @return array[]
 */
function ws_ai_module_reads_tools($tool, $keys)
{
    if (empty($keys)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_money.php');
    $catalogue = ws_ai_module_reads_catalogue();
    $about = array();

    foreach ($keys as $key) {
        $about[] = $key . ' (' . $catalogue[$key]['about'] . ')';
    }

    return array(
        $tool('read_module', 'List the records of the accounting, translations, calendars and bookings, volunteers, forms and their submissions, campaigns, the team\'s plan and planning board, departments, the asker\'s day, time, / commands and meeting link, and the channel\'s memory, or read one by id, as the Site API answers Claude, within Pinegrap AI\'s permissions and what the person who asked may open: ' . implode('; ', $about) . '. ' . WS_AI_MONEY_TOLD . '. Nothing is changed.', array(
            'kind'     => array('type' => 'string', 'enum' => array_values($keys)),
            'id'       => array('type' => 'integer', 'description' => 'Optional: one record\'s id; the list is read when left out.'),
            'of_id'    => array('type' => 'integer', 'description' => 'Optional, or needed where the kind says so: the record it belongs to.'),
            'search'   => array('type' => 'string', 'description' => 'Optional, for a list: a word, a name or a number, where the kind says so.'),
            'status'   => array('type' => 'string', 'description' => 'Optional, for a list of a kind that has states.'),
            'from'     => array('type' => 'string', 'description' => 'Optional, for a dated list: the first day, YYYY-MM-DD.'),
            'to'       => array('type' => 'string', 'description' => 'Optional, for a dated list: the last day, YYYY-MM-DD.'),
            'language' => array('type' => 'string', 'description' => 'For translations: the language code.'),
            'limit'    => array('type' => 'integer', 'description' => 'Optional: rows to list, 1 to ' . WS_AI_MODULE_READS_LIMIT_MAX . ', ' . WS_AI_MODULE_READS_LIMIT . ' when left out.'),
            'cursor'   => array('type' => 'string', 'description' => 'Optional: next_cursor of the last answer, for the next rows.'),
        ), array('kind')),
    );
}

/**
 * A day of the tool's arguments as YYYY-MM-DD, '' when it is none. Pure.
 *
 * @param mixed $value
 * @return string
 */
function ws_ai_module_reads_day($value)
{
    $value = is_scalar($value) ? trim((string) $value) : '';

    if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $value, $match) || !checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
        return '';
    }

    return $value;
}

/**
 * The query a list route is sent for the tool's arguments: only the
 * parameters the kind maps, and limit and cursor only where the route
 * takes them. Pure.
 *
 * @param array    $kind   a kind of ws_ai_module_reads_catalogue()
 * @param array    $args   the tool's arguments
 * @param string[] $params the names of the list route's query parameters
 * @return array
 */
function ws_ai_module_reads_query($kind, $args, $params)
{
    $query = array();

    foreach ((array) $kind['query'] as $arg => $field) {
        $value = '';

        if ($arg === 'of') {
            $of = is_scalar($args['of_id'] ?? null) ? (int) $args['of_id'] : 0;
            $value = ($of > 0) ? (string) $of : '';
        } elseif (($arg === 'from') || ($arg === 'to')) {
            $value = ws_ai_module_reads_day($args[$arg] ?? '');

            // "to" is the last day, counted whole; this bound is not in it.
            if (($value !== '') && (substr($field, -7) === '_before')) {
                $value = date('Y-m-d', strtotime($value . ' +1 day'));
            }
        } elseif (is_scalar($args[$arg] ?? null)) {
            $value = trim(mb_substr((string) $args[$arg], 0, 100));
        }

        // The path's {id} is filled by ws_ai_module_reads_path().
        if (($value !== '') && ($field !== '{id}')) {
            $query[$field] = $value;
        }
    }

    if (in_array('limit', (array) $params, true)) {
        $limit = is_scalar($args['limit'] ?? null) ? (int) $args['limit'] : 0;
        $query['limit'] = (string) (($limit > 0) ? min($limit, WS_AI_MODULE_READS_LIMIT_MAX) : WS_AI_MODULE_READS_LIMIT);
    }

    $cursor = is_scalar($args['cursor'] ?? null) ? trim(mb_substr((string) $args['cursor'], 0, 200)) : '';

    if (($cursor !== '') && in_array('cursor', (array) $params, true)) {
        $query['cursor'] = $cursor;
    }

    return $query;
}

/**
 * A route's path with its ids in place: a list route's {id} is the record
 * it belongs to (of_id), a one-record route's {id} the record. A path with
 * two ids (a form's submission, its replies) takes of_id first and id
 * second. Null when an id the path needs is missing. Pure.
 *
 * @param string $path the route's path
 * @param bool   $one  the one-record route
 * @param int    $id
 * @param int    $of
 * @return array|null path, values (placeholder => value)
 */
function ws_ai_module_reads_path($path, $one, $id, $of)
{
    preg_match_all('/\{([a-z_]+)\}/', (string) $path, $match);
    $names = $match[1];
    $values = array();

    if (count($names) > 2) {
        return null;
    }

    $ids = (count($names) === 2) ? array($of, $id) : array($one ? $id : $of);

    foreach ($names as $index => $name) {
        if ((int) $ids[$index] <= 0) {
            return null;
        }

        $values[$name] = (string) (int) $ids[$index];
        $path = str_replace('{' . $name . '}', $values[$name], $path);
    }

    return array('path' => $path, 'values' => $values);
}

/**
 * The refusal for a scope Pinegrap AI's application lacks: the permission
 * to grant and where, with the hint Claude gets on insufficient_scope.
 * Pure but for the hint's text.
 *
 * @param string $scope
 * @return string
 */
function ws_ai_module_reads_scope_refusal($scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_hints.php');
    $hint = pg_agent_guide_hint('insufficient_scope');

    return 'Pinegrap AI\'s application lacks the permission ' . $scope . ', so this is not read. '
        . (is_array($hint) ? $hint['hint'] . ' ' : '')
        . 'Tell the person: an administrator grants ' . $scope . ' on the application\'s row under Site Settings > Assistants and agents > Pinegrap AI. Do not guess what it holds.';
}

/**
 * Which check refuses a read before it runs: the application's scope
 * first, then what the person who asked may delegate. Pure.
 *
 * @param string   $scope     the kind's scope
 * @param string[] $app       the application's scopes, expanded (api_scopes_expand())
 * @param string[] $effective api_effective_scopes() for the person who asked
 * @return string '' when it may run, app or person
 */
function ws_ai_module_reads_refused_by($scope, $app, $effective)
{
    if (!in_array($scope, (array) $app, true)) {
        return 'app';
    }

    return in_array($scope, (array) $effective, true) ? '' : 'person';
}

/**
 * A route's answer as the model reads it: the page cursor as has_more and
 * next_cursor, before the rows, where a long answer's cut does not reach
 * them. Pure.
 *
 * @param array $body the route's answer
 * @return array
 */
function ws_ai_module_reads_answer($body)
{
    $body = (array) $body;

    $first = array();

    if (isset($body['page']) && is_array($body['page'])) {
        $first['has_more'] = !empty($body['page']['has_more']);

        if (!empty($body['page']['next_cursor'])) {
            $first['next_cursor'] = (string) $body['page']['next_cursor'];
        }

        unset($body['page']);
    }

    return $first + $body;
}

/**
 * Calendar events as the model reads them: the dates in the days asked for
 * as the one sentence search_records gives (on_range), in place of the list
 * of them, which would leave no room for the other events. Pure.
 *
 * @param array $body the route's answer
 * @return array
 */
function ws_ai_module_reads_on_range($body)
{
    foreach ((array) ($body['data'] ?? array()) as $index => $event) {
        if (!is_array($event) || !isset($event['in_window'])) {
            continue;
        }

        $said = (string) ($event['in_window']['summary'] ?? '');
        unset($event['in_window']);
        $body['data'][$index] = $event + (($said !== '') ? array('on_range' => $said) : array());
    }

    return $body;
}

/**
 * The days of the plan a read covers: from (today when none) and to (from
 * plus WS_AI_MODULE_READS_PLAN_DAYS when none), at most
 * WS_AI_MODULE_READS_PLAN_DAYS_MAX days. Pure.
 *
 * @param array  $args  the tool's arguments
 * @param string $today YYYY-MM-DD
 * @return array from, to
 */
function ws_ai_module_reads_plan_days($args, $today)
{
    $from = ws_ai_module_reads_day($args['from'] ?? '');
    $from = ($from !== '') ? $from : $today;
    $to = ws_ai_module_reads_day($args['to'] ?? '');
    $last = date('Y-m-d', strtotime($from . ' +' . (WS_AI_MODULE_READS_PLAN_DAYS_MAX - 1) . ' days'));

    if (($to === '') || ($to < $from)) {
        $to = date('Y-m-d', strtotime($from . ' +' . (WS_AI_MODULE_READS_PLAN_DAYS - 1) . ' days'));
    }

    return array('from' => $from, 'to' => min($to, $last));
}

/**
 * plan_items: the team's plan, as GET /workspace/plan-items answers it.
 * Every member sees every item, as on the calendar; a visit's customer is
 * named only under customers:read and where the person may open them.
 *
 * @param array    $asker
 * @param array    $args
 * @param string[] $scopes the effective scopes
 * @return array
 */
function ws_ai_module_reads_plan($asker, $args, $scopes)
{
    $id = is_scalar($args['id'] ?? null) ? (int) $args['id'] : 0;
    $days = array('from' => '', 'to' => '');

    if ($id > 0) {
        $event = db_item("SELECT * FROM ws_events WHERE id = '" . $id . "'");

        if (!is_array($event)) {
            return array('error' => 'There is no plan item ' . $id . '.');
        }

        $event['people'] = array_map('intval', (array) db_values("SELECT user_id FROM ws_event_people WHERE event_id = '" . $id . "'"));
        $events = array($event);
    } else {
        $days = ws_ai_module_reads_plan_days($args, date('Y-m-d'));
        $events = ws_events_between($days['from'], $days['to']);
    }

    $ids = array();

    foreach ($events as $event) {
        if ((($event['kind'] ?? '') === 'visit') && ((int) ($event['contact_id'] ?? 0) > 0)) {
            $ids[(int) $event['contact_id']] = (int) $event['contact_id'];
        }
    }

    // Of the API the scopes and the times its rows are told with.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
    ws_report_ai_api_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_day.php');
    $contacts = array();

    if ($ids && ws_event_contacts_ready()) {
        $rows = (array) db_items("SELECT id, first_name, last_name, company, email_address, business_country FROM contacts WHERE id IN ('" . implode("','", $ids) . "')");
        $contacts = ws_api_plan_item_contact_names($rows, ws_viewer_contacts_open($asker, array_values($ids)), $scopes);
    }

    $out = array();

    foreach ($events as $event) {
        $out[] = ws_api_plan_item_present($asker, $event, $contacts);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_times.php');
    $out = ws_ai_days_module('plan_items', $out);

    return ($id > 0) ? $out[0] : ws_ai_reads_rows_fit(array('data' => $out, 'from' => $days['from'], 'to' => $days['to']));
}

/**
 * memory: a channel's memory, as GET /workspace/channels/{id}/memory and
 * GET /workspace/memory/{id} answer it: the request's channel, or of_id's,
 * read only where the person who asked may read it and Pinegrap AI is let
 * in; an index without texts, or with search the entries holding every
 * word; one entry by id with its text (ws_assistant_memory_run()).
 *
 * @param array $row   ws_ai_requests row
 * @param array $asker
 * @param array $args
 * @return array
 */
function ws_ai_module_reads_memory($row, $asker, $args)
{
    if (!ws_memory_ready()) {
        return array('error' => 'The memory is not ready on this site.');
    }

    $id = is_scalar($args['id'] ?? null) ? (int) $args['id'] : 0;
    $here = ws_report_ai_request_channel($row);
    $place = ws_assistant_memory_place($row, $asker);

    // One record is read as read_memory reads it.
    if ($id > 0) {
        return ws_assistant_memory_run($asker, $place, array('id' => $id));
    }

    $of = is_scalar($args['of_id'] ?? null) ? (int) $args['of_id'] : 0;
    $channel_id = ($of > 0) ? $of : (int) ($here['id'] ?? 0);
    $channel = ($channel_id > 0) ? ws_channel($channel_id) : null;

    if (!$channel || !ws_can_read_channel($asker, $channel) || !ws_ai_loop_channel_told($channel, $asker)
        || (($channel_id !== (int) ($here['id'] ?? 0)) && !ws_assistant_memory_elsewhere($place))) {
        return array('error' => 'Name a channel the person who asked may read, with of_id.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_memory.php');

    $terms = ws_memory_search_terms(is_scalar($args['search'] ?? null) ? (string) $args['search'] : '');
    $out = array();

    if ($terms) {
        $page = ws_memory_search_page((int) $channel['id'], $terms, array('limit' => WS_AI_MODULE_READS_LIMIT_MAX));

        foreach ($page['rows'] as $found) {
            $out[] = ws_api_memory_present($found, false) + array('snippet' => ws_memory_search_snippet((string) $found['text'], $terms));
        }

        return ws_ai_reads_rows_fit(array('channel_id' => (int) $channel['id'], 'has_more' => !empty($page['more']), 'data' => $out));
    }

    foreach (ws_memory_index_rows((int) $channel['id']) as $found) {
        $out[] = ws_api_memory_present($found, false);
    }

    return ws_ai_reads_rows_fit(array('channel_id' => (int) $channel['id'], 'data' => $out));
}

/**
 * read_module: a list or one record for the person who asked.
 *
 * @param array $row   ws_ai_requests row
 * @param array $asker ws_ai_viewer()
 * @param array $args  kind, id, of_id, search, status, from, to, language, limit, cursor, drafts
 * @return array
 */
function ws_ai_module_reads_read($row, $asker, $args)
{
    $key = is_scalar($args['kind'] ?? null) ? (string) $args['kind'] : '';

    if (!in_array($key, ws_ai_module_reads_offered($row, $asker), true)) {
        return array('error' => 'That kind of record cannot be read here.');
    }

    if (!ws_report_ai_channel_passes(ws_report_ai_request_channel($row))) {
        return array('error' => 'Records are not read for a channel closed to the assistant.');
    }

    $kind = ws_ai_module_reads_catalogue()[$key];
    $id = is_scalar($args['id'] ?? null) ? (int) $args['id'] : 0;
    $of = is_scalar($args['of_id'] ?? null) ? (int) $args['of_id'] : 0;

    ws_report_ai_api_load();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
    $owner = ws_ai_asker_owner($asker);

    if ($owner === null) {
        return array('error' => 'The person who asked is no longer an active user.');
    }

    $app = ws_ai_app();
    $granted = (array) ($app['scopes'] ?? array());
    $effective = api_effective_scopes($granted, $owner);
    $refused = ws_ai_module_reads_refused_by($kind['scope'], api_scopes_expand($granted), $effective);

    if ($refused === 'app') {
        return array('error' => ws_ai_module_reads_scope_refusal($kind['scope']));
    }

    if ($refused === 'person') {
        return array('error' => 'The person who asked may not open ' . $key . ' in the panel, so it is not read for them. Say so; do not guess.');
    }

    if (($key === 'time_entries') && ws_viewer_answers_others($asker)) {
        return array('error' => 'The time a person wrote is read in their own talk with you only, as others read the answer here.');
    }

    if (($kind['area'] === 'workspace') || ($kind['area'] === 'plans')) {
        // The routes' own presenters and row functions (api_day.php,
        // api_memory.php, api_commands.php, api_meeting_link.php).
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
    }

    if ($kind['area'] === 'workspace') {
        if (in_array($key, array('task_parts', 'task_bin'), true)) {
            $read = ws_ai_tk_read($asker, $key, (array) $args);
        } elseif (in_array($key, array('board_parts', 'board_file'), true)) {
            $read = ws_ai_bk_read($row, $asker, $key, (array) $args);
        } else {
            $read = ($key === 'plan_items') ? ws_ai_module_reads_plan($asker, (array) $args, $effective) : ws_ai_module_reads_memory($row, $asker, (array) $args);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_times.php');

        return isset($read['error']) ? $read : array('kind' => $key, 'read' => ws_ai_times_tell($read));
    }

    $one = (($id > 0) && ($kind['get'] !== '')) || ($kind['list'] === '');

    // Finding the route loads its module's handlers too (api_schema()).
    $route = ws_report_ai_route($one ? $kind['get'] : $kind['list']);

    if (!$route) {
        return array('error' => 'The ' . $key . ' records cannot be read on this site.');
    }

    // A list whose path takes two ids (a submission's replies) reads id
    // there; any other list is not read by id.
    if (!$one && ($id > 0) && (substr_count((string) $route['path'], '{') < 2)) {
        return array('error' => 'A ' . $key . ' row is not read by id: list them, with of_id where the kind has one.');
    }

    $path = ws_ai_module_reads_path((string) $route['path'], $one, $id, $of);

    if ($path === null) {
        return array('error' => 'A ' . $key . ' read needs ' . ((substr_count((string) $route['path'], '{') === 2) ? 'of_id and id' : ($one ? 'id' : 'of_id')) . '.');
    }

    $route = ws_report_ai_route_for($route, $owner, $asker);

    $params = array();

    foreach ((array) ($route['params'] ?? array()) as $param) {
        if (($param['in'] ?? '') === 'query') {
            $params[] = (string) $param['name'];
        }
    }

    $route['path'] = $path['path'];
    $route['path_values'] = $path['values'];
    // The amounts and the tags are written before the answer is measured and
    // fitted.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_money.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_tags.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_numbers.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_times.php');
    $readable = ws_ai_readable_types($asker);
    $sums = !empty($row['whole_rows']);
    $orders = isset($readable['order']) && ws_change_allowed($asker, 'order');
    $run = function ($query) use ($route, $effective, $key, $readable, $sums, $orders) {
        $done = ws_ai_money_run(ws_report_ai_route_run($route, $query, $effective), $key, $sums);
        $done['body'] = ws_ai_record_numbered($done['body'], $readable);

        // The dates of a repeating event in the days asked for, in words.
        if (($key === 'calendar_events') && ((int) $done['status'] === 200) && is_array($done['body'])) {
            $done['body'] = ws_ai_module_reads_on_range($done['body']);
        }

        // The day of the week beside each date, before the rows are measured.
        if (((int) $done['status'] === 200) && is_array($done['body'])) {
            $done['body'] = ws_ai_days_module($key, $done['body']);
        }

        // Whose payment an invoice's is, where the reader may act on it.
        if (($key === 'invoices') && !$sums && ((int) $done['status'] === 200) && is_array($done['body'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');
            $done['body'] = ws_erp_payment_orders_told($done['body'], $orders);
        }

        return $done;
    };
    // The plan board's kinds say themselves what each of their rows is.
    $run = ($kind['area'] === 'plans') ? $run : ws_ai_rt_run($run, $key);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_draft_reads.php');
    $drafts = ws_ai_draft_reads_asked($row, $args);
    $run = $drafts ? ws_ai_draft_reads_run($run, $key, (array) $args, $asker) : $run;
    $query = $one ? array() : ws_ai_module_reads_query($kind, (array) $args, $params);
    if (!empty($row['whole_rows'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_side_read_list.php');
    }

    $done = empty($row['whole_rows']) ? ws_ai_reads_run_fit($run, $query) : ws_side_read_whole($run, $query, $one ? array() : (array) ($route['params'] ?? array()));

    // A read of no record (the asker's meeting link) says the route's own
    // reason, such as not being booking staff.
    if (($done['status'] === 404) && (($one ? $id : $of) > 0)) {
        return array('error' => 'There is no ' . $key . ' record ' . ($one ? $id : $of) . '.');
    }

    if ($done['status'] !== 200) {
        $message = is_array($done['body']) ? (string) ($done['body']['error']['message'] ?? '') : '';

        return array('error' => in_array($done['status'], array(401, 403), true)
            ? 'The person who asked may not open ' . $key . ' in the panel, so it is not read for them. Say so; do not guess.'
            : 'The ' . $key . ' records could not be read' . (($message !== '') ? ': ' . $message : '.'));
    }

    $body = in_array($key, array('booking_times', 'booking_room_day'), true) ? ws_booking_move_times_told((array) $done['body']) : (array) $done['body'];

    return array('kind' => $key, 'read' => ws_ai_module_reads_answer($body))
        + ws_ai_module_reads_note($key)
        + (isset($done['total']) ? array('total' => $done['total']) : array())
        + (($drafts || empty($args['drafts'])) ? array() : array('drafts_note' => WS_AI_DRAFT_READS_ELSEWHERE));
}

/**
 * What the answer of a kind says beside its figures: an order's profit knows
 * the order's own costs, so a cost of 0 there says nothing of the books. Pure.
 *
 * @param string $key a key of ws_ai_module_reads_catalogue()
 * @return array note, or empty
 */
function ws_ai_module_reads_note($key)
{
    if (!in_array((string) $key, array('profitability', 'order_profit'), true)) {
        return array();
    }

    return array('note' => 'This is the profit of the orders alone: the expenses were not read, and a cost of 0 here does not mean that there are none. Never say that no expenses are recorded. '
        . 'For what the business earned or lost in a period call read_report profit (with load_tools first where it is not offered) and answer from that. If you do answer from these figures, say that they are the orders\' own profit, before the expenses.');
}

/**
 * The tool group read_module is loaded with (ws_ai_tool_groups()). Pure.
 *
 * @return array tools, about, words
 */
function ws_ai_module_reads_group()
{
    return array(
        'tools' => array('read_module'),
        'about' => 'list and read accounting records (accounts, invoices, receipts, cheques, stock, expenses, quotes and their templates), translations and their progress, calendar events, bookings, volunteers, forms and their submissions, e-mail and SMS campaigns, the team\'s plan, the planning board, departments, the day, time written, a task\'s notes, checklist, repeat and time entries, the deleted tasks, the / commands, the meeting link, the decisions taken in the channels and the channel\'s memory',
        'words' => array('karar', 'kararlaş', 'decision', 'decid', 'agreed', 'tekrar', 'repeat', 'sayaç', 'sayac', 'timer', 'kontrol listesi', 'checklist', 'görev not', 'gorev not', 'task note', 'silinen görev', 'deleted task', 'çöp kutusu', 'recycle bin', 'cari', 'hesap', 'account', 'fatura', 'invoice', 'irsaliye', 'waybill', 'makbuz', 'tahsilat', 'receipt', 'çek', 'cek', 'cheque', 'senet', 'kasa', 'banka', 'cash', 'gider', 'masraf', 'expense', 'stok', 'stock', 'karlılık', 'karlilik', 'kâr', 'profit', 'muhasebe', 'accounting', 'satın alma', 'purchase', 'çeviri', 'ceviri', 'tercüme', 'translat', 'dil', 'language', 'sözlük', 'glossary', 'takvim', 'calendar', 'etkinlik', 'event', 'randevu', 'booking', 'appointment', 'oda', 'cihaz', 'room', 'device', 'izin', 'toplantı', 'toplanti', 'meeting', 'ziyaret', 'visit', 'plan', 'hafıza', 'hafiza', 'bellek', 'belleğ', 'memory', 'hatırla', 'hatirla', 'remember', 'form', 'başvuru', 'basvuru', 'submission', 'kampanya', 'campaign', 'bülten', 'bulten', 'newsletter', 'gönüllü', 'gonullu', 'volunteer', 'vardiya', 'shift', 'şablon', 'sablon', 'template', 'günüm', 'gunum', 'my day', 'mesai', 'timesheet', 'time entries', 'departman', 'department', 'komut', 'command', 'toplantı linki', 'meeting link', 'planlama', 'pano'),
    );
}
