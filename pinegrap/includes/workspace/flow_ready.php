<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what is ready to start a flow from, in one list: the ready
 * setups of the quick setup (flow_quick.php) and the gallery's templates
 * (flow_templates.php), as GET /workspace/flow-templates and Pinegrap AI's
 * read_flow name them when a person asks for a flow.
 *
 * It holds no list and no test of its own: the entries, who is offered them,
 * whether this site can run one and the sentence that says what is missing
 * come from the readers the Flows screen draws from (ws_flow_quick_for(),
 * ws_flow_templates_for()). Loaded by the call that lists, never by
 * bootstrap.php.
 *
 * An entry is:
 *   kind      setup | template
 *   key       unique among both kinds
 *   area      a key of ws_flow_quick_areas(): the one a setup is listed
 *             under, the one a template's start belongs to
 *   title, help
 *   usable, unusable_code, unusable_reason ('' while usable)
 *   asks      what is left to give, a line each; none while not usable
 *   amount_in the code of the currency an amount asked is in, '' when none
 *             is asked; a setup's
 *   records   the kinds of record it works with (ws_flow_ready_records())
 *   note      a setup's word on a live flow that does the same, '' for none
 *   row       the screen's own entry
 *   graph     a setup's boxes and arrows, null while something has to be
 *             chosen before they can be laid; a template's stand in row
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(__DIR__ . '/assistant_talk_screens.php');

/** The entries Pinegrap AI is told at once. */
define('WS_FLOW_READY_AI_MAX', 20);

/**
 * The start of a graph as the quick setup names it: event:<event> or the
 * kind of its start box, '' without one. Pure.
 *
 * @param array|null $graph
 * @return string
 */
function ws_flow_ready_start($graph)
{
    $kinds = ws_flow_kinds();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        if (!empty($kinds[$node['kind']]['trigger'])) {
            return ($node['kind'] === 'event') ? 'event:' . (string) ($node['config']['event'] ?? '') : (string) $node['kind'];
        }
    }

    return '';
}

/**
 * The area of the quick setup a start stands in; Workspace for a flow
 * without a start of its own. Pure.
 *
 * @param string $start ws_flow_ready_start()
 * @return string a key of ws_flow_quick_areas()
 */
function ws_flow_ready_area($start)
{
    static $of = null;

    if ($of === null) {
        $of = array();

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_quick.php');

        foreach (ws_flow_quick_areas() as $key => $area) {
            $of += ($area['part'] !== 'top') ? array_fill_keys($area['starts'], $key) : array();
        }
    }

    return $of[(string) $start] ?? 'workspace';
}

/**
 * How many boxes a setup's steps place, those they hold included. Pure.
 *
 * @param array[] $steps
 * @return int
 */
function ws_flow_ready_steps($steps)
{
    $count = 0;

    foreach ((array) $steps as $step) {
        $count += 1 + ws_flow_ready_steps($step['steps'] ?? array());
    }

    return $count;
}

/**
 * The kind of record an area of the site is about, for what does not name
 * its own; '' for an area about none. Pure.
 *
 * @param string $area a key of ws_flow_quick_areas()
 * @return string
 */
function ws_flow_ready_area_record($area)
{
    $kinds = array('orders' => 'order', 'carts' => 'cart_quote', 'forms' => 'form', 'customers' => 'contact', 'bookings' => 'booking', 'products' => 'product',
        'reviews' => 'product', 'subscriptions' => 'order', 'invoices' => 'invoice', 'content' => 'page');

    return $kinds[(string) $area] ?? '';
}

/**
 * The kinds of record a flow is about: its start's, what its boxes read,
 * and the shop's or the ERP's where it counts them. An event this site does
 * not have is told by its module or its area. Pure.
 *
 * @param string  $start  ws_flow_ready_start()
 * @param array[] $nodes  boxes, or a setup's steps (each may hold steps)
 * @param array   $events ws_events_catalog()
 * @param string  $area   a setup's, whose assistant's job works there
 * @return string[]
 */
function ws_flow_ready_records($start, $nodes, $events, $area = '')
{
    $modules = array('store' => 'order', 'erp' => 'invoice');
    $out = array();
    $event = (strpos((string) $start, 'event:') === 0) ? substr($start, 6) : '';

    if (isset($events[$event])) {
        $out[] = (string) $events[$event]['record'];
    } elseif ($event !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

        $out[] = $modules[ws_flow_template_need_module($start)] ?? ws_flow_ready_area_record(ws_flow_ready_area($start));
    } elseif ($start === 'no_order') {
        $out[] = 'contact';
    }

    foreach ((array) $nodes as $node) {
        $config = (array) ($node['config'] ?? array());

        if (in_array($node['kind'], array('record_get', 'records_find'), true)) {
            $out[] = (string) ($config['record'] ?? '');
        } elseif ($node['kind'] === 'manual') {
            $out[] = (string) ($config['subject'] ?? '');
        } elseif ($node['kind'] === 'assist') {
            $out[] = ws_flow_ready_area_record($area);
        } elseif ($node['kind'] === 'report') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

            foreach ((array) ($config['metrics'] ?? array()) as $metric) {
                $out[] = $modules[ws_flow_template_need_module('metric:' . (string) ($metric['key'] ?? ''))] ?? '';
            }
        }

        $out = array_merge($out, ws_flow_ready_records('', $node['steps'] ?? array(), $events, $area));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

    foreach (ws_flow_template_needs(array('nodes' => $nodes)) as $need) {
        if (strpos($need, 'metric:') === 0) {
            $out[] = $modules[ws_flow_template_need_module($need)] ?? '';
        }
    }

    return array_values(array_unique(array_filter($out, 'strlen')));
}

/**
 * Whether these scopes read every kind of record an entry works with, so
 * that an application is not offered what it could not follow. Pure but for
 * the labels.
 *
 * A module that is off takes its scopes from every application, so an entry
 * dimmed for that is judged by what the application was granted: it still
 * reads what to turn on.
 *
 * @param array         $entry
 * @param string[]|null $scopes  ws_change_reader_scopes(), null for a person
 * @param string[]      $granted the application's own, owner and modules aside
 * @return bool
 */
function ws_flow_ready_readable($entry, $scopes, $granted = array())
{
    if ($scopes === null) {
        return true;
    }

    if (in_array($entry['unusable_code'], array('store', 'erp'), true)) {
        $scopes = array_merge($scopes, $granted);
    }

    $named = ws_change_named_kinds();

    foreach ($entry['records'] as $kind) {
        if (!in_array($named[$kind]['scope'] ?? ws_ai_type_scope($kind), $scopes, true)) {
            return false;
        }
    }

    return true;
}

/**
 * What a template's setup asks, by the words its panel writes
 * (ws_flow_js_strings()). Pure.
 *
 * @param string $type ws_flow_template_setting_types()
 * @return string
 */
function ws_flow_ready_setting_label($type)
{
    $labels = array(
        'channel' => lang('Channel'),
        'person'  => lang('Who'),
        'time'    => lang('Time'),
        'url'     => lang('Web address'),
        'address' => lang('E-mail addresses'),
        'table'   => lang('Table'),
        'text'    => lang('Message'),
        'page'    => lang('List page'),
        'group'   => lang('Contact group'),
        'subject' => lang('Subject'),
        'day'     => lang('Day of the week'),
        'form'    => lang('Form'),
        'cells'   => lang('Which answer goes into which column'),
        'roles'   => lang('Which column is which'),
        'place'   => lang('Where the post goes'),
    );

    return $labels[(string) $type] ?? (string) $type;
}

/**
 * What a template's setup asks, a line each; nothing while the site cannot
 * run it. Pure.
 *
 * @param array $template ws_flow_templates_for() row
 * @return string[]
 */
function ws_flow_ready_template_asks($template)
{
    return (isset($template['usable']) && !$template['usable']) ? array()
        : array_values(array_unique(array_map('ws_flow_ready_setting_label', array_column((array) $template['settings'], 'type'))));
}

/**
 * A usable ready setup laid as the quick setup lays it, and what is left to
 * give: the start where it fits any, a value its condition waits for, then
 * what the graph's own check finds missing, the sentences the Summary shows.
 * Pure.
 *
 * @param array $recipe    ws_flow_quick_catalogue()'s
 * @param array $catalogue ws_flow_quick_catalogue()
 * @return array asks (string[]), graph (null while a start or a value has to
 *               be chosen first), amount_in (the code of the currency an
 *               amount asked is in, '' when none is asked)
 */
function ws_flow_ready_setup_laid($recipe, $catalogue)
{
    $asks = array();
    $start = (string) $recipe['start'];

    if ($start === '') {
        $asks[] = lang('Choose what starts the flow.');

        foreach ($catalogue['starts'] as $key => $offered) {
            if ($offered['record'] !== '') {
                $start = (string) $key;
                break;
            }
        }
    }

    $fields = array_column((array) ($catalogue['starts'][$start]['fields'] ?? array()), null, 'key');
    $when = (array) $recipe['only_when'];
    $amount_in = '';

    foreach ($when as $n => $row) {
        if ((string) $row['value'] === '') {
            $field = $fields[$row['field']] ?? array();
            $label = (string) ($field['label'] ?? $row['field']);
            $code = empty($field['money']) ? '' : (string) ($catalogue['currency'] ?? '');
            $amount_in = ($code !== '') ? $code : $amount_in;
            $asks[] = ($code !== '')
                ? lang(array('string' => 'Give the amount “{var:1}” is compared with, in {var:2}.', 'vars' => array($label, $code)))
                : lang(array('string' => 'Give the value “{var:1}” is compared with.', 'vars' => $label));
            $when[$n]['value'] = '1';
        }
    }

    $whole = empty($asks);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_quick.php');

    $laid = ws_flow_quick_graph($catalogue, array('start' => $start, 'config' => $recipe['config'], 'only_when' => $when, 'steps' => $recipe['steps'], 'name' => $recipe['title']));

    if (!$laid['ok']) {
        return array('asks' => $asks, 'graph' => null, 'amount_in' => $amount_in);
    }

    foreach (ws_flow_problems($laid['graph']) as $problem) {
        if (empty($problem['warning'])) {
            $asks[] = (string) $problem['text'];
        }
    }

    return array('asks' => array_values(array_unique($asks)), 'graph' => $whole ? $laid['graph'] : null, 'amount_in' => $amount_in);
}

/**
 * The one list, setups before templates within an area, the areas in the
 * rail's order. Pure.
 *
 * @param array|null $quick     ws_flow_quick_for(), null for whoever builds
 *                              no flows
 * @param array[]    $templates ws_flow_templates_for()
 * @param array      $events    ws_events_catalog()
 * @return array[] see the file's docblock
 */
function ws_flow_ready_entries($quick, $templates, $events)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_quick.php');

    $areas = array_fill_keys(array_keys(ws_flow_quick_areas()), array());

    foreach ((array) ($quick['recipes'] ?? array()) as $recipe) {
        $laid = $recipe['usable'] ? ws_flow_ready_setup_laid($recipe, $quick) : array('asks' => array(), 'graph' => null, 'amount_in' => '');
        $start = (string) (($recipe['start'] !== '') ? $recipe['start'] : (($recipe['fits'][0] === 'record') ? '' : $recipe['fits'][0]));

        $areas[$recipe['area']][] = array('kind' => 'setup', 'start' => $start, 'area' => (string) $recipe['area'], 'asks' => $laid['asks'],
            'records' => ws_flow_ready_records($start, $recipe['steps'], $events, $recipe['area']), 'note' => (string) ($recipe['note'] ?? ''), 'row' => $recipe, 'graph' => $laid['graph'], 'amount_in' => $laid['amount_in']);
    }

    foreach ((array) $templates as $template) {
        $start = ws_flow_ready_start($template['graph']);
        $area = ws_flow_ready_area($start);

        $areas[$area][] = array('kind' => 'template', 'start' => $start, 'area' => $area,
            'asks' => ws_flow_ready_template_asks($template),
            'records' => ws_flow_ready_records($start, $template['graph']['nodes'] ?? array(), $events), 'note' => '', 'row' => $template, 'graph' => null, 'amount_in' => '');
    }

    $out = array();

    foreach ($areas as $entries) {
        foreach ($entries as $entry) {
            $row = $entry['row'];
            $usable = !isset($row['usable']) || $row['usable'];

            $out[] = $entry + array('key' => (string) $row['key'], 'title' => (string) $row['title'], 'help' => (string) $row['help'], 'usable' => $usable,
                'unusable_code' => $usable ? '' : (string) $row['unusable_code'], 'unusable_reason' => $usable ? '' : (string) $row['unusable_reason']);
        }
    }

    return $out;
}

/**
 * The entries offered to a person, read as the Flows screen reads them
 * (ws_flow_js_config()): templates to staff who build flows, setups to a
 * role-3 member too, as far as their own boxes go. An application's key or
 * connection reads those its scopes reach.
 *
 * @param array         $viewer
 * @param string        $kind   setup, template or '' for both
 * @param string[]|null $scopes ws_change_reader_scopes(), null for a person
 * @param string[]      $granted see ws_flow_ready_readable()
 * @return array[]
 */
function ws_flow_ready_for($viewer, $kind = '', $scopes = null, $granted = array())
{
    if (!ws_flows_ready() || !ws_flow_builder($viewer)) {
        return array();
    }

    $scheduled = ws_scheduled_js_config($viewer, true);

    if (!is_array($scheduled)) {
        return array();
    }

    $posts = ws_step_post_box_form($viewer);
    $tables = ws_flow_row_tables($viewer);
    $templates = array();
    $quick = null;

    if ($kind !== 'setup' && ws_can_schedule($viewer)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');

        $templates = ws_flow_templates_for($viewer, $scheduled, array('tables' => $tables, 'posts' => $posts['posts'], 'posts_why' => (string) ($posts['why']['text'] ?? '')));
    }

    if ($kind !== 'template') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_quick.php');

        $quick = ws_flow_quick_for($viewer, $scheduled, array('tables' => !empty($tables), 'no_order' => (ws_flow_no_order_refusal($viewer) === ''), 'posts' => !empty($posts['posts'])));
    }

    return array_values(array_filter(ws_flow_ready_entries($quick, $templates, ws_events_catalog()), function ($entry) use ($scopes, $granted) {
        return ws_flow_ready_readable($entry, $scopes, $granted);
    }));
}

/**
 * How many of the words asked an entry's title, help line and area hold,
 * Turkish letters as their plain ones. Pure.
 *
 * @param array  $entry
 * @param string $area  the area's label
 * @param string $search
 * @return int[] the words found, the words asked
 */
function ws_flow_ready_score($entry, $area, $search)
{
    $words = preg_split('/[\s,.;:!?()"\']+/u', ws_talk_screens_fold($search), -1, PREG_SPLIT_NO_EMPTY);
    $hay = ws_talk_screens_fold($entry['title'] . ' ' . $entry['help'] . ' ' . $area);

    return array(count(array_filter($words, function ($word) use ($hay) {
        return strpos($hay, $word) !== false;
    })), count($words));
}

/**
 * The entries of an area whose words hold every word of a search. Pure.
 *
 * @param array[] $entries
 * @param string  $area    '' for every area
 * @param string  $search  '' for all
 * @return array[]
 */
function ws_flow_ready_only($entries, $area, $search)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_quick.php');

    $areas = ws_flow_quick_areas();

    return array_values(array_filter($entries, function ($entry) use ($area, $search, $areas) {
        $score = ws_flow_ready_score($entry, (string) ($areas[$entry['area']]['label'] ?? ''), $search);

        return (($area === '') || ($entry['area'] === $area)) && ($score[0] === $score[1]);
    }));
}

/**
 * The address a ready setup opens at on the Flows screen, where the person
 * fills in what it asks and makes the flow; '' for a template.
 *
 * @param array $entry
 * @return string
 */
function ws_flow_ready_url($entry)
{
    return ($entry['kind'] === 'setup') ? ws_talk_screens_base() . 'workspace_flows.php?quick=' . rawurlencode($entry['key']) : '';
}

/**
 * read_flow with ready, as Pinegrap AI calls it: the areas with how many
 * entries each has, the entries that fit in a line each, or one entry whole.
 * A search no entry holds every word of gives those that hold the most.
 *
 * @param array[] $entries ws_flow_ready_for() of the person who asked
 * @param array   $args    query, area, key
 * @return array what the model is told
 */
function ws_flow_ready_ai($entries, $args)
{
    $text = function ($name) use ($args) {
        return trim(is_scalar($args[$name] ?? null) ? (string) $args[$name] : '');
    };
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_quick.php');

    $areas = ws_flow_quick_areas();

    if ($text('key') !== '') {
        foreach ($entries as $entry) {
            if ($entry['key'] === $text('key')) {
                return ws_flow_ready_ai_entry($entry, (string) ($areas[$entry['area']]['label'] ?? ''));
            }
        }

        return array('error' => 'Nothing ready has that key for the person who asked. Look again with ready and a query.');
    }

    $area = isset($areas[$text('area')]) ? $text('area') : '';
    $found = ws_flow_ready_only($entries, $area, $text('query'));
    $close = false;

    if (empty($found) && ($text('query') !== '')) {
        $scored = array();

        foreach (ws_flow_ready_only($entries, $area, '') as $n => $entry) {
            $score = ws_flow_ready_score($entry, (string) ($areas[$entry['area']]['label'] ?? ''), $text('query'))[0];

            if ($score > 0) {
                $scored[] = array($score, $n, $entry);
            }
        }

        usort($scored, function ($a, $b) {
            return ($a[0] === $b[0]) ? ($a[1] - $b[1]) : ($b[0] - $a[0]);
        });
        $found = array_column($scored, 2);
        $close = !empty($found);
    }

    $counts = array();

    foreach ($entries as $entry) {
        $counts[$entry['area']] = ($counts[$entry['area']] ?? 0) + 1;
    }

    $said = array();

    foreach ($counts as $key => $count) {
        $said[] = array('area' => $key, 'label' => (string) ($areas[$key]['label'] ?? $key), 'entries' => $count);
    }

    return array(
        'ready' => array_map(function ($entry) {
            return array('key' => $entry['key'], 'kind' => $entry['kind'], 'area' => $entry['area'], 'title' => $entry['title'], 'does' => $entry['help'])
                + ($entry['usable'] ? array() : array('cannot_run' => $entry['unusable_reason']));
        }, array_slice($found, 0, WS_FLOW_READY_AI_MAX)),
        'more'  => max(0, count($found) - WS_FLOW_READY_AI_MAX),
        'areas' => $said,
        'note'  => empty($entries) ? 'Nothing ready is offered to the person who asked.'
            : (empty($found) ? 'Nothing ready matches. Try one shorter word or an area, else draft the flow with propose_flow.'
                : ($close ? 'None holds every word; these are the closest. ' : '') . 'When one does the job, read it with read_flow, ready and its key, then name it instead of drawing a flow. One with cannot_run says what to turn on first.'),
    );
}

/**
 * What Pinegrap AI is told of a setup that asks for an amount: the currency
 * and the unit it is typed in, the shop's rates, and that a sum named in
 * another currency is converted before the person is told it. Pure.
 *
 * @param string $code       the shop's own currency
 * @param array  $currencies ws_change_currencies()
 * @return string
 */
function ws_flow_ready_amount_told($code, $currencies)
{
    $places = pg_currency_written_decimals($code);
    $rates = array();

    foreach ($currencies as $other => $currency) {
        if (((string) $other !== $code) && ($currency['rate'] !== '')) {
            $rates[] = $other . ' ' . $currency['rate'];
        }
    }

    $told = 'The amount is typed in ' . $code . ', in whole units (' . (($places > 0) ? number_format(1250.5, $places, '.', '') : '1250') . '), never in its smallest unit. ';

    return $told . ($rates
        ? 'A sum the person names in another currency is converted first (1 ' . $code . ' = ' . implode(', ', array_slice($rates, 0, WS_CHANGE_CURRENCIES_TOLD)) . '): tell them the ' . $code
            . ' figure to type, with both amounts and the rate. A currency not listed here: ask them for the amount in ' . $code . '.'
        : 'A sum the person names in another currency is never told as ' . $code . ': no rate is known here, ask them for the amount in ' . $code . '.');
}

/**
 * One entry whole, as Pinegrap AI reads it. Pure but for the address.
 *
 * @param array  $entry
 * @param string $area  the area's label
 * @return array
 */
function ws_flow_ready_ai_entry($entry, $area)
{
    $kinds = ws_flow_kinds();
    $named = function ($nodes) use (&$named, $kinds) {
        $out = array();

        foreach ((array) $nodes as $node) {
            $out[] = (string) ($kinds[$node['kind']]['label'] ?? $node['kind']);
            $out = array_merge($out, $named($node['steps'] ?? array()));
        }

        return $out;
    };
    $setup = ($entry['kind'] === 'setup');
    $out = array('key' => $entry['key'], 'kind' => $entry['kind'], 'area' => $area, 'title' => $entry['title'], 'does' => $entry['help'],
        'boxes' => $named($setup ? $entry['row']['steps'] : ($entry['row']['graph']['nodes'] ?? array())));

    if (!$entry['usable']) {
        return $out + array('cannot_run' => $entry['unusable_reason'], 'note' => 'This site cannot run it yet. Say so with that sentence; do not send the person to it.');
    }

    $out['asks'] = $entry['asks'];

    if ($entry['amount_in'] !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');
        $out['amount'] = ws_flow_ready_amount_told($entry['amount_in'], ws_change_currencies());
    }

    if ($entry['note'] !== '') {
        $out['beside'] = $entry['note'];
    }

    return $out + ($setup
        ? array('address' => ws_flow_ready_url($entry), 'note' => 'Name it by its title as a link, [title](address), and say what it asks. The person opens it, fills that in and makes the flow; nothing is made until then. Never write that it is set up or running.')
        : array('note' => 'Name it by its title and say what it asks. To hand it over, call propose_flow with template set to its key: it waits under your answer as a draft the person opens and publishes.'));
}
