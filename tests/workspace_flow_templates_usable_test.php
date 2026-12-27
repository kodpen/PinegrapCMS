<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for flow templates this site cannot run (flow_templates.php): what a
 * template's boxes need, read from its graph; a template whose need the
 * site lacks stays listed with usable false and one sentence on what to
 * turn on, one whose need the person may not read is left out; Use over the
 * API refuses an unusable one with that sentence and the list gives it.
 * Also the template answers' e-mail check, which takes a domain with
 * non-ASCII letters where a mail rule takes it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_conditions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_anchors.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calc.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_rules.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_start_gone.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_shares.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');

// A staff member who reads every count and waits for every event, on a site
// that has them all; $overrides changes what the site or person has.
function ws_flow_templates_usable_test_fill($overrides = array())
{
	$events = array('order.created', 'form.submitted', 'stock.low', 'workspace.task.overdue', 'workspace.approval.decided',
		'order.delivered', 'order.return.requested', 'booking.cancelled', 'order.cancelled', 'booking.confirmed', 'workspace.flow.run.failed',
		'erp.invoice.overdue', 'product.review.created', 'subscription.failed', 'cart_quote.created', 'content.review_due', 'application.scored', 'shipment.problem',
			'shift.unfilled', 'calendar_event.reserved', 'credit.issued', 'course.completed', 'erp.quote.change_requested');
	$metrics = array('tasks_open', 'tasks_overdue', 'tasks_due_today', 'orders_today', 'sales_today', 'forms_new',
		'comments_pending', 'visitors_yesterday', 'stock_low', 'invoices_overdue', 'invoices_overdue_amount', 'orders_new');

	return $overrides + array(
		'me' => 5, 'channel' => 0, 'site' => 'https://example.com/', 'email' => 'owner@example.com', 'today' => '2026-10-27',
		'metrics' => $metrics, 'site_metrics' => $metrics, 'events' => $events, 'site_events' => $events,
		'recap_ai' => true, 'join' => true, 'records_mail' => true, 'form_rows' => true,
		'posts_why' => '', 'tables' => array(array('id' => 6, 'name' => 'Calendar', 'edit' => true, 'columns' => array(
			array('id' => 31, 'name' => 'Topic', 'type' => 'text', 'options' => (object) array()),
			array('id' => 32, 'name' => 'Link', 'type' => 'text', 'options' => (object) array()),
			array('id' => 33, 'name' => 'Status', 'type' => 'status', 'options' => (object) array('choices' => array(
				array('key' => 'plan', 'label' => 'Planned'), array('key' => 'draft', 'label' => 'Drafted'), array('key' => 'ok', 'label' => 'Approved')))),
		))),
		'modules' => array('store' => true, 'erp' => true), 'workspace' => true,
		'ways' => array('no_order' => true, 'hand_groups' => true, 'sms' => true, 'products' => true, 'round' => true, 'assist' => array('lack' => '', 'assistant' => 'ai')),
	);
}

function ws_flow_templates_usable_test_by_key($fill)
{
	return array_column(ws_flow_templates($fill), null, 'key');
}

function ws_flow_templates_usable_test_graph($nodes)
{
	return array('nodes' => $nodes, 'edges' => array());
}

// What the boxes need comes from the graph: the start's event, a count a
// condition reads, a join start, an AI box, a records box.
function test_workspace_flow_template_needs_read_from_the_graph()
{
	pg_assert_same(array('workspace', 'event:order.created', 'metric:stock_low', 'ai'), ws_flow_template_needs(ws_flow_templates_usable_test_graph(array(
		array('id' => 'start', 'kind' => 'event', 'config' => array('event' => 'order.created')),
		array('id' => 'any', 'kind' => 'condition', 'config' => array('rule' => array('type' => 'metric', 'metric' => 'stock_low'))),
		array('id' => 'sort', 'kind' => 'ai', 'config' => array()),
		array('id' => 'sort2', 'kind' => 'ai', 'config' => array()),
	))), 'event, count and AI (an AI box answers in a channel), each once');

	pg_assert_same(array('workspace', 'join', 'records'), ws_flow_template_needs(ws_flow_templates_usable_test_graph(array(
		array('id' => 'start', 'kind' => 'join', 'config' => array()),
		array('id' => 'read', 'kind' => 'list_records', 'config' => array()),
		array('id' => 'mail', 'kind' => 'email', 'config' => array('recipient' => 'group')),
	))), 'a join start (a channel: the Workspace) and the records boxes');

	pg_assert_same(array(), ws_flow_template_needs(ws_flow_templates_usable_test_graph(array(
		array('id' => 'start', 'kind' => 'manual', 'config' => array()),
		array('id' => 'mail', 'kind' => 'email', 'config' => array('to' => 'a@example.com')),
	))), 'a plain e-mail needs nothing');

	// A count a text writes is read with the owner's rights, as a
	// condition's is: the template needs it too.
	pg_assert_same(array('metric:orders_new', 'metric:sales_today', 'metric:stock_low'), ws_flow_template_needs(ws_flow_templates_usable_test_graph(array(
		array('id' => 'start', 'kind' => 'manual', 'config' => array()),
		array('id' => 'any', 'kind' => 'condition', 'config' => array('rule' => array('type' => 'metric', 'metric' => 'orders_new'))),
		array('id' => 'tell', 'kind' => 'webhook', 'config' => array('url' => '', 'text' => '{{count:orders_new}} orders, {{count:sales_today}} in sales, {{count:stock_low:5}} low')),
	))), 'the counts of a text, each once');
}

// Everything there: every template is usable, none carries a reason.
function test_workspace_flow_templates_all_usable_with_everything_on()
{
	foreach (ws_flow_templates(ws_flow_templates_usable_test_fill()) as $template) {
		pg_assert_true($template['usable'], $template['key'] . ' usable');
		pg_assert_same('', $template['unusable_code'], $template['key'] . ' no code');
		pg_assert_same('', $template['unusable_reason'], $template['key'] . ' no reason');
	}
}

// The store off: its templates stay listed, not usable, with one sentence.
function test_workspace_flow_templates_store_off_listed_dimmed()
{
	$site_events = array('form.submitted', 'workspace.task.overdue', 'workspace.approval.decided', 'workspace.flow.run.failed', 'content.review_due');
	$site_metrics = array('tasks_open', 'tasks_overdue', 'tasks_due_today', 'forms_new', 'comments_pending', 'visitors_yesterday');
	$fill = ws_flow_templates_usable_test_fill(array('site_events' => $site_events, 'events' => $site_events,
		'site_metrics' => $site_metrics, 'metrics' => $site_metrics, 'modules' => array('store' => false, 'erp' => false)));
	$list = ws_flow_templates_usable_test_by_key($fill);

	foreach (array('order_event', 'stock', 'orders', 'order_cancelled', 'cart_quote_follow_up') as $key) {
		pg_assert_true(isset($list[$key]), $key . ' listed');
		pg_assert_false($list[$key]['usable'], $key . ' not usable');
		pg_assert_same('store', $list[$key]['unusable_code'], $key . ' code');
		pg_assert_same('Turn on the online store to use this template.', $list[$key]['unusable_reason'], $key . ' reason');
	}

	pg_assert_same('erp', $list['invoices']['unusable_code'], 'the overdue invoices count needs the ERP module');
	pg_assert_same('erp', $list['invoice_overdue_follow_up']['unusable_code'], 'its event too');
	pg_assert_same('update', $list['booking_cancelled']['unusable_code'], 'a booking event not installed: update');
	pg_assert_true($list['forms']['usable'], 'a template the site has stays usable');
}

// The start on low stock with nothing set that can raise it: listed, not
// usable, with the sentence naming what to set; read from the site's fact
// alone, so a clock-started stock template stays usable.
function test_workspace_flow_templates_low_stock_never_raised()
{
	$list = ws_flow_templates_usable_test_by_key(ws_flow_templates_usable_test_fill(array('starts_off' => array('stock.low' => 'stock_line'))));

	foreach (array('stock_event', 'restock_approval') as $key) {
		pg_assert_false($list[$key]['usable'], $key . ' not usable');
		pg_assert_same('stock_line', $list[$key]['unusable_code'], $key . ' code');
		pg_assert_contains('Low in stock at', $list[$key]['unusable_reason'], $key . ' names the box');
	}

	$saved = array('key' => 'saved_3', 'category' => 'saved', 'saved' => array('category' => 'sales'), 'graph' => ws_flow_templates_usable_test_graph(array(
		array('id' => 'start', 'kind' => 'event', 'config' => array('event' => 'stock.low')),
	)));
	$off = ws_flow_template_usable($saved, array('events' => array(), 'site_events' => array('stock.low'), 'starts_off' => array('stock.low' => 'stock_line')));
	pg_assert_same('stock_line', $off['code'], 'a saved one, whoever looks');

	pg_assert_true($list['stock']['usable'], 'the morning count carries its own limit');

	// One rule: nothing set is off, a threshold or a minimum is on.
	pg_assert_same(array('stock.low' => 'stock_line'), ws_flow_starts_off(true, 0, false));
	pg_assert_same(array(), ws_flow_starts_off(true, 5, false));
	pg_assert_same(array(), ws_flow_starts_off(true, 0, true));
	pg_assert_same(array(), ws_flow_starts_off(false, 0, false), 'without the store its own sentence says so');

	pg_assert_contains('ERP', ws_flow_start_off_text('stock_line', true), 'a minimum counts while the ERP is on');
	pg_assert_false(strpos(ws_flow_start_off_text('stock_line', false), 'ERP') !== false, 'and is not named without it');
}

// The canvas tells it as a warning on the start box: the flow may be
// published and starts once the line is set.
function test_workspace_flow_start_never_raised_on_the_canvas()
{
	$graph = array('nodes' => array(array('id' => 'start', 'kind' => 'event', 'config' => array('event' => 'stock.low')),
		array('id' => 'tell', 'kind' => 'notify', 'config' => array('users' => array(5), 'text' => 'Low'))), 'edges' => array());
	$warnings = ws_flow_start_off_warnings($graph, array('stock.low' => 'stock_line'));

	pg_assert_same(1, count($warnings));
	pg_assert_same('start_off', $warnings[0]['code']);
	pg_assert_same('start', $warnings[0]['node']);
	pg_assert_true($warnings[0]['warning']);
	pg_assert_contains(ws_flow_start_off_text('stock_line'), $warnings[0]['text']);
	pg_assert_same(array(), ws_flow_start_off_warnings($graph, array()));
	pg_assert_same(array(), ws_flow_start_off_warnings(array('nodes' => array(array('id' => 'start', 'kind' => 'event', 'config' => array('event' => 'order.created')))), array('stock.low' => 'stock_line')));
	pg_assert_contains('ws_flow_start_off_warnings(', pg_test_function_source('ws_flow_warnings'));
}

// A need the site has but the person may not read leaves a built-in
// template out, as before.
function test_workspace_flow_templates_person_rights_still_hide()
{
	$list = ws_flow_templates_usable_test_by_key(ws_flow_templates_usable_test_fill(array('events' => array(), 'metrics' => array('tasks_open'))));

	pg_assert_false(isset($list['order_event']), 'event the person may not wait for');
	pg_assert_false(isset($list['stock']), 'count the person may not read');
	pg_assert_true(isset($list['monthly']), 'a template with no need stays');

	$legacy = ws_flow_templates_usable_test_by_key(array_diff_key(ws_flow_templates_usable_test_fill(array('events' => array())), array('site_events' => true)));

	pg_assert_false(isset($legacy['order_event']), 'without the site list a missing event counts as the person\'s');
}

// Pinegrap AI, the join start, the list page and group, the Workspace.
function test_workspace_flow_templates_site_settings_off()
{
	$list = ws_flow_templates_usable_test_by_key(ws_flow_templates_usable_test_fill(array('recap_ai' => false, 'join' => false, 'records_mail' => false)));

	pg_assert_same('ai', $list['form_sort']['unusable_code'], 'sort incoming forms needs Pinegrap AI');
	pg_assert_same('Set up Pinegrap AI to use this template.', $list['form_sort']['unusable_reason'], 'its sentence');
	pg_assert_same('update', $list['welcome']['unusable_code'], 'the join start not installed');
	pg_assert_same('records', $list['post_digest']['unusable_code'], 'the digest needs a list page and a group');

	$template = array('key' => 'x', 'category' => 'team', 'graph' => ws_flow_templates_usable_test_graph(array(
		array('id' => 'start', 'kind' => 'manual', 'config' => array()),
		array('id' => 'post', 'kind' => 'post', 'config' => array('channel_id' => 3, 'body' => 'Hi')),
	)));
	$usable = ws_flow_template_usable($template, array('workspace' => false));

	pg_assert_same('off', $usable['state'], 'a post box with the Workspace off');
	pg_assert_same('workspace', $usable['code'], 'its code');
	pg_assert_same('ok', ws_flow_template_usable($template, array())['state'], 'the Workspace counts as on when not said');
}

// A saved template is never left out for the person's rights (publish
// decides), but is marked when the site lacks what it needs.
function test_workspace_flow_templates_saved_marked_not_hidden()
{
	$saved = array('key' => 'saved_3', 'category' => 'saved', 'saved' => array('category' => 'sales'), 'graph' => ws_flow_templates_usable_test_graph(array(
		array('id' => 'start', 'kind' => 'event', 'config' => array('event' => 'order.created')),
	)));

	$kept = ws_flow_templates_marked(array($saved), array('events' => array(), 'site_events' => array('order.created')));
	pg_assert_same(1, count($kept), 'kept although the person may not wait for it');
	pg_assert_true($kept[0]['usable'], 'and usable');

	$off = ws_flow_templates_marked(array($saved), array('events' => array(), 'site_events' => array(), 'modules' => array('store' => false)));
	pg_assert_false($off[0]['usable'], 'store off');
	pg_assert_same('store', $off[0]['unusable_code'], 'its code');
}

// The API lists the flag and the sentence, and refuses the template as
// POST /workspace/flows takes it.
function test_workspace_flow_templates_unusable_over_the_api()
{
	$list = ws_flow_templates(ws_flow_templates_usable_test_fill(array('recap_ai' => false)));
	$sort = array_column($list, null, 'key')['form_sort'];
	$shown = ws_api_flow_template_present($sort);

	pg_assert_false($shown['usable'], 'usable false');
	pg_assert_same('ai', $shown['unusable_code'], 'code');
	pg_assert_same('Set up Pinegrap AI to use this template.', $shown['unusable_reason'], 'reason');

	$fine = ws_api_flow_template_present(array_column($list, null, 'key')['monthly']);
	pg_assert_true($fine['usable'], 'a usable one');
	pg_assert_same(null, $fine['unusable_code'], 'no code');

	foreach (array('usable', 'unusable_code', 'unusable_reason') as $field) {
		pg_assert_true(array_key_exists($field, ws_api_flow_template_schema()), $field . ' in the schema');
	}

	$made = ws_api_flow_from_template($list, array('template' => 'form_sort'), array());
	pg_assert_false($made['ok'], 'refused');
	pg_assert_same(422, $made['status'], '422');
	pg_assert_same('template', $made['field'], 'on template');
	pg_assert_same('Set up Pinegrap AI to use this template.', $made['error'], 'with the same sentence');

	pg_assert_true(ws_api_flow_from_template($list, array('template' => 'monthly'), array())['ok'], 'a usable one is made');
}

// An address whose domain has non-ASCII letters is taken where a mail rule
// takes the domain; the local part stays as strict as before.
function test_workspace_flow_template_answers_take_an_idn_address()
{
	pg_assert_true(ws_scheduled_address_ok('ali@örnek.com.tr'), 'IDN domain');
	pg_assert_true(ws_scheduled_address_ok('team@example.org'), 'ASCII as before');
	pg_assert_false(ws_scheduled_address_ok('ali@örnek'), 'one label');
	pg_assert_false(ws_scheduled_address_ok('a li@örnek.com.tr'), 'a space in the local part');
	pg_assert_false(ws_scheduled_address_ok('ali@ör nek.com.tr'), 'a space in the domain');
	pg_assert_false(ws_scheduled_address_ok('ali@örnek..tr'), 'an empty label');
	pg_assert_false(ws_scheduled_address_ok('alİ@example'), 'not an address');

	$template = array('settings' => array(array('type' => 'address', 'targets' => array(array('mail', 'to')))));
	$check = ws_flow_template_answers_check($template, array('address' => 'Ali@Örnek.com.tr, team@example.org'));

	pg_assert_true($check['ok'], 'the answer is taken');
	pg_assert_same(pg_email_idn_ready() ? 'ali@xn--rnek-4qa.com.tr, team@example.org' : 'ali@örnek.com.tr, team@example.org', $check['values']['address'], 'kept in lower case and in its one spelling');
}

// The gallery draws one it cannot use dimmed, with the sentence in place of
// Use; a saved one keeps its edit and delete.
function test_workspace_flow_templates_gallery_draws_unusable_dimmed()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$start = strpos($js, 'function offerCard(');
	$card = substr($js, $start, strpos($js, 'function savedMark(') - $start);

	pg_assert_contains("if (offer.usable === false) {", $card, 'the card reads usable');
	pg_assert_contains("card.classList.add('is-off');", $card, 'dimmed');
	pg_assert_contains("card.setAttribute('aria-disabled', 'true');", $card, 'told to assistive technology');
	pg_assert_contains('offer.unusable_reason', $card, 'the sentence shown');
	pg_assert_contains('var use = null;', $card, 'no Use');
	pg_assert_contains('savedTools(template)', $card, 'a saved one keeps its tools');

	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	pg_assert_contains('.wsf-tpl-card.is-off > .wsf-tpl-name', $css, 'the dimmed look');
	pg_assert_contains('.wsf-tpl-off {', $css, 'the sentence\'s look');
}
