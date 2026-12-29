<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The example bodies of the OpenAPI document (includes/api/openapi.php):
 * one for every route that takes a body, built from its declaration, so an
 * example cannot name a field the route lost. A reader copies an example and
 * sends it: it has to be accepted, and it must do no harm.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

/**
 * One value a client would send for a parameter, read only from its
 * declaration. The document's example bodies and
 * tests/helpers/api_route_examples_run.php (which sends every one through the
 * router's validator) both use it.
 *
 * An example is copied and sent, so it changes little: a number is a small
 * one inside its bounds and never the bound itself (0 as a price gives the
 * goods away), and a switch that does harm is off (api_openapi_example_off()).
 *
 * @param array $param a route parameter
 * @return mixed
 */
function api_openapi_example_value($param)
{
    $type = isset($param['type']) ? $param['type'] : 'string';

    $name = isset($param['name']) ? (string)$param['name'] : '';

    switch ($type) {

        case 'int':

            // An id that takes 0 takes it for none: the record with the id 1
            // need not be there. A place in a list starts at 0 as well.
            if (isset($param['min']) && ((int)$param['min'] === 0) && preg_match('/(_id|^item)$/', $name)) {

                return 0;

            }

            return (int)api_openapi_example_within($param, 1);

        case 'money':

            return (int)api_openapi_example_within($param, 1999);

        case 'decimal':

            return api_openapi_example_within($param, 1);

        case 'bool':

            return !in_array($name, api_openapi_example_off(), true);

        case 'enum':

            // An account made or changed by a copied example gets the
            // smallest role there is.
            if (($name === 'role') && isset($param['values']) && in_array('user', $param['values'], true)) {

                return 'user';

            }

            return isset($param['values'][0]) ? $param['values'][0] : '';

        case 'datetime':

            $text = api_openapi_example_text($name);

            return (strpos($text, '20') === 0) ? $text : '2026-11-07';

        case 'object':

            return array('key' => 'value');

        case 'list':

            return array(api_openapi_example_of(isset($param['of']) ? $param['of'] : 'object', $name));

        default:

            return api_openapi_example_text($name, isset($param['max_length']) ? (int)$param['max_length'] : 0);

    }
}

/**
 * A number moved inside the bounds a parameter declares. Pure.
 *
 * @param array     $param  min and max, where it has them
 * @param int|float $number
 * @return int|float
 */
function api_openapi_example_within($param, $number)
{
    if (isset($param['max']) && ($number > $param['max'])) {

        $number = $param['max'];

    }

    if (isset($param['min']) && ($number < $param['min'])) {

        $number = $param['min'];

    }

    return $number;
}

/**
 * The switches an example leaves off: on, each deletes for good, writes over
 * what is there, reaches every record at once, goes past a check, shuts
 * somebody out or writes to people.
 *
 * @return string[]
 */
function api_openapi_example_off()
{
    return array(
        'permanent', 'force', 'overwrite', 'all', 'send_anyway', 'confirm_no_collection', 'confirm_zero_price', 'remove_picture',
        'disabled', 'archived', 'notify', 'notify_reserved', 'send_notifications'
    );
}

/**
 * An example of one item of a list, from the words of its 'of' declaration
 * (api_openapi_type_spec() reads the same ones): an object has every field
 * its map names. Pure.
 *
 * @param mixed  $of   'integer', 'string', 'number[]', a field map, or a list holding one
 * @param string $name the field it stands under
 * @return mixed
 */
function api_openapi_example_of($of, $name = '')
{
    if (is_array($of)) {

        if (isset($of[0])) {

            return array(api_openapi_example_of($of[0], $name));

        }

        $item = array();

        foreach ($of as $field => $spec) {

            $item[$field] = api_openapi_example_of($spec, (string)$field);

        }

        return $item;

    }

    $word = rtrim(trim((string)$of), '?');

    if (substr($word, -2) === '[]') {

        return array(api_openapi_example_of(substr($word, 0, -2), $name));

    }

    switch ($word) {

        case 'integer':
        case 'number':

            return 1;

        case 'boolean':

            return !in_array($name, api_openapi_example_off(), true);

        case 'object':

            return array('key' => 'value');

        default:

            return api_openapi_example_text($name);

    }
}

/**
 * An example of a text field, by its name where the name says what it holds.
 * Addresses are on example.com and the phone number is one kept for
 * examples, so nothing sent there reaches anybody. Pure.
 *
 * @param string $name
 * @param int    $max_length 0 when the field declares none
 * @return string
 */
function api_openapi_example_text($name, $max_length = 0)
{
    $texts = array(
        // Days that have to be ahead when the example is sent.
        '/^(valid_until|preorder_date|closes_at|expires_at|end_date|schedule_time|publish_at|unpublish_at|send_at|repeat_until)$/' => '2030-06-17',
        '/(^|_)emails?$|email_address$|^(reply_to|to|cc|bcc|email_bcc)$/' => 'name@example.com',
        '/(^|_)url$/'                                           => 'https://example.com/page',
        '/(^|_)phone$/'                                         => '+12025550123',
        '/(^|_)currency$/'                                      => 'USD',
        '/(^|_)country(_codes?)?$/'                             => 'US',
        '/(^|_)language$/'                                      => 'en',
        '/_date$|^(date|day|last_day|review_on|worked_on)$/'    => '2026-11-07',
        '/_time$/'                                              => '10:00',
        '/^(handling_on|transit_on)$/'                          => 'mon',
        '/^content_base64$/'                                    => 'SGVsbG8=',
        // A picture of one pixel: a receipt is a picture or a PDF.
        '/^receipt_base64$/'                                    => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
        '/_exact$/'                                             => '19.99',
        '/^content_unit$/'                                      => 'g',
        '/^salutation$/'                                        => 'Ms.',
        '/^timezone$/'                                          => 'Europe/London',
        '/^svg$/'                                               => '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>',
        '/^html$/'                                              => '<p>Hello</p>',
        '/^(background|color)$/'                                => '#ffffff',
        '/^zip(_code)?$/'                                       => '10001',
        '/^state$/'                                             => 'CA',
        '/_at$/'                                                => '2026-11-07T10:00:00Z',
        '/^emoji$/'                                             => "\u{1F44D}",
        '/^password$/'                                          => 'Example-Password-1',
        '/^hs_code$/'                                           => '6109.10',
        // Ten digits: a store in any country takes it.
        '/^carrier_tax_number$/'                                => '1234567890'
    );

    foreach ($texts as $pattern => $text) {

        if (preg_match($pattern, (string)$name) && (($max_length === 0) || (strlen($text) <= $max_length))) {

            return $text;

        }

    }

    return 'a';
}

/**
 * The fields of a route's example that the declaration cannot tell: two that
 * exclude each other, a word from a list only the endpoint knows, a value
 * that would do harm when copied. A null leaves the field out. Every other
 * field comes from its declaration, so only what is refused or harmful
 * stands here.
 *
 * @return array route id => array(field => value, null to leave it out)
 */
function api_openapi_example_said()
{
    $line = array(array('product_id' => 1, 'description' => 'Installation', 'quantity' => 1, 'unit_price' => 1999, 'unit_price_exact' => '19.99', 'tax_rate' => 20));

    // What a product takes only where the shop has set it up, and its places
    // among records the shop may not have.
    $unset = array('custom_field_1' => null, 'custom_field_2' => null, 'custom_field_3' => null, 'custom_field_4' => null, 'vat_exemption_code' => null, 'images' => null, 'barcode' => null, 'group_ids' => null, 'zone_ids' => null, 'attributes' => null, 'withdrawal_exempt' => null);

    $states = array(array('country_code' => 'US', 'code' => 'CA'));

    $change = array(array('type' => 'product', 'action' => 'update', 'id' => 1, 'fields' => array('price' => 1999), 'reason' => 'New price list'));

    $certificate = array(array('country' => 'US', 'state' => 'TX', 'certificate_number' => 'TX-12-3456', 'valid_until' => '2027-12-31'));

    $taxes = array(array('name' => 'GST', 'rate' => 5), array('name' => 'QST', 'rate' => 9.975));
    // A box that starts the flow by hand.
    $boxes = array(array('id' => 'start', 'kind' => 'manual', 'label' => 'Start'));

    // Two weeks of a room out of use, and an afternoon it is closed.
    $closed = array(
        'days_out_of_use' => array(array('day' => '2030-06-17', 'last_day' => '2030-06-30')),
        'closed_hours'    => array(array('day' => '2030-07-01', 'last_day' => '2030-07-01', 'hours' => array(array('from' => '13:00', 'until' => '17:00'))))
    );

    // One of its destinations, sent on for good.
    $link = array('product_group_id' => null, 'product_id' => null, 'url' => null, 'file_id' => null, 'redirect_code' => 301);

    $rules = array('match' => 'all', 'conditions' => array(array('key' => 'country', 'op' => 'eq', 'value' => 'US')));

    return array(
        'batch'                         => array('requests' => array(array('id' => 'site', 'path' => '/meta'))),
        // Named by one code, with a change of one: the smallest quantity
        // accepted would empty the product.
        'inventory.write'               => array('op' => 'adjust', 'quantity' => 1, 'location' => null),
        'inventory.bulk'                => array('items' => array(array('id' => 1, 'op' => 'adjust', 'quantity' => 1))),
        'products.prices'               => array('items' => array(array('id' => 1, 'price' => 1999))),
        'products.shelf'                => array('location' => null),
        'products.image_details'        => array('image_details' => array(array('url' => 'desk-lamp.jpg', 'alt' => 'A brass desk lamp, switched on'))),
        // A color to choose by: the use, the mark and what goes with a view
        // are left out, since not every one of them goes with every other.
        'product_attributes.create'     => array('role' => null, 'several' => null, 'kind' => 'color', 'unit' => null, 'meaning' => 'color', 'view_list' => null, 'view_product' => null, 'options' => array(array('label' => 'Red', 'color' => 'D32F2F'))),
        'product_attributes.update'     => array('role' => null, 'several' => null, 'kind' => 'color', 'unit' => null, 'meaning' => 'color', 'view_list' => null, 'view_product' => null, 'options' => array(array('id' => null, 'label' => 'Red', 'color' => 'D32F2F')), 'remove_option_ids' => null),
        'orders.create'                 => array('account_id' => null, 'tax_exempt' => null, 'payment_method' => 'cash', 'received' => null, 'payment_parts' => null),
        // What only a refund through the payment service takes.
        'orders.refund.record'          => array('lines' => null, 'refunded_was' => null, 'notify' => null, 'message' => null, 'cancel_booking' => null, 'put_stock_back' => null),
        'orders.send_again'             => array('last_order_id' => null),
        'products.sale_settings_update' => array('submit_form_create_fields' => null, 'submit_form_update_fields' => null, 'submit_form_update_where_field' => null, 'submit_form_update_where_value' => null),
        'bookings.resources.create'     => $closed,
        'bookings.resources.update'     => $closed,
        'short_links.create'            => $link,
        'short_links.update'            => $link + array('renew' => null),
        'customers.credit.issue'        => array('last_day' => '2030-06-17'),
        'erp.accounts.create'           => array('language' => null),
        'erp.accounts.update'           => array('language' => null),
        'erp.cash_transfers.create'     => array('to_cash_account_id' => 2, 'amount_received' => null, 'exchange_rate' => null),
        'erp.accounts.prices.set'       => array('prices' => array(array('product_id' => 1, 'price' => 1999, 'price_exact' => '19.99'))),
        'erp.cheques.step'              => array('account_id' => null, 'reason' => null),
        'erp.receipts.create'           => array('held_deposit' => null),
        'erp.expenses.receipt_put'      => array('content_base64' => api_openapi_example_text('receipt_base64')),
        'campaigns.sms.create'          => array('excluded_contact_group_ids' => array(2)),
        'campaigns.sms.update'          => array('excluded_contact_group_ids' => array(2)),
        'campaigns.update'              => array('status' => 'paused', 'bcc' => null),
        'campaigns.profiles.create'     => array('schedule_period' => 'after'),
        'campaigns.profiles.update'     => array('schedule_period' => 'after'),
        'contact_groups.create'         => array('rules' => $rules),
        'contact_groups.update'         => array('rules' => $rules),
        'contact_groups.members_update' => array('remove' => null),
        'customers.create'              => array('lead_source' => null, 'tax_exemptions' => $certificate),
        'customers.update'              => array('lead_source' => null, 'tax_exemptions' => $certificate),
        'files.create'                  => array('name' => 'dot.png', 'content_base64' => api_openapi_example_text('receipt_base64'), 'source_url' => null, 'image_profile' => null, 'form_id' => null, 'field' => null),
        'files.drawings.create'         => array('layers' => null, 'file' => null),
        'offers.create'                 => array('conditions' => array(array('type' => 'subtotal', 'amount' => 1999)), 'actions' => array(array('type' => 'discount_order', 'percentage' => 10))),
        'store.arrival_dates.create'    => array('shipping_cutoffs' => array(array('shipping_method_id' => 1, 'date_and_time' => '2026-11-07T10:00'))),
        'store.arrival_dates.update'    => array('shipping_cutoffs' => array(array('shipping_method_id' => 1, 'date_and_time' => '2026-11-07T10:00'))),
        'store.currencies.create'       => array('code' => 'EUR', 'base' => null, 'base_change' => null),
        'store.currencies.update'       => array('code' => 'EUR', 'keep_rate' => null, 'base' => null, 'base_change' => null),
        'store.ship_date_adjustments.create' => array('zip_code_prefix' => '100'),
        'store.ship_date_adjustments.update' => array('zip_code_prefix' => '100'),
        'store.shipping_methods.create' => array('base_rates' => array(array('from_subtotal' => 0, 'rate' => 1999)), 'offered_on' => array(array('day' => 'mon', 'until' => '17:00')), 'label_driver' => null, 'label_service' => null, 'realtime_service' => null, 'realtime_rate' => null, 'excluded_transit_dates' => array('2026-12-25'), 'end_of_day' => '17:00'),
        'store.shipping_methods.update' => array('base_rates' => array(array('from_subtotal' => 0, 'rate' => 1999)), 'offered_on' => array(array('day' => 'mon', 'until' => '17:00')), 'label_driver' => null, 'label_service' => null, 'realtime_service' => null, 'realtime_rate' => null, 'excluded_transit_dates' => array('2026-12-25'), 'end_of_day' => '17:00'),
        'store.tax_zones.create'        => array('rate' => 14.975, 'taxes' => $taxes, 'states' => $states),
        'store.tax_zones.update'        => array('rate' => 14.975, 'taxes' => $taxes, 'states' => $states),
        'store.zones.create'            => array('states' => $states),
        'store.zones.update'            => array('states' => $states),
        'users.create'                  => array('start_page_id' => null),
        'users.update'                  => array('start_page_id' => null),
        'webhooks.create'               => array('events' => array('order.created'), 'channel_group_id' => null),
        'webhooks.update'               => array('events' => array('order.created'), 'channel_group_id' => null),
        'webhooks.update_post'          => array('events' => array('order.created'), 'channel_group_id' => null),
        'erp.invoices.create'           => array('supplier_invoice_no' => null, 'supplier_invoice_date' => null, 'lines' => $line),
        'erp.invoices.update'           => array('supplier_invoice_no' => null, 'supplier_invoice_date' => null, 'lines' => $line),
        'erp.quotes.create'             => array('lines' => $line),
        'erp.quotes.update'             => array('lines' => $line),
        'erp.quote_templates.save'      => array('lines' => $line),
        'erp.purchase_orders.create'    => array('lines' => $line),
        'erp.purchase_orders.update'    => array('lines' => $line),
        'erp.waybills.create'           => array('invoice_id' => null, 'account_id' => null, 'ship_to_id' => null),
        'erp.stock_counts.items'        => array('items' => array(array('product_id' => 1, 'quantity' => 1, 'mode' => 'add'))),
        'erp.makes.create'              => array('used' => array(array('product_id' => 1, 'quantity' => 2)), 'made' => array(array('product_id' => 2, 'quantity' => 1))),
        'workspace.approvals.create'    => array('agents' => null),
        'workspace.changes.propose'     => array('changes' => $change),
        'workspace.tasks.changes.propose' => array('changes' => $change),
        'workspace.assist_jobs.changes.propose' => array('changes' => $change),
        'workspace.commands.register'   => array('name' => 'report', 'args' => array(array('name' => 'day', 'kind' => 'date', 'label' => 'Day'))),
        'workspace.mcp_servers.create'  => array('alias' => 'example'),
        'workspace.messages.voice'      => array('thread_id' => null),
        'workspace.polls.create'        => array('options' => array(array('label' => 'Monday'), array('label' => 'Tuesday')), 'content_base64' => null),
        'workspace.polls.update'        => array('options' => array(array('label' => 'Monday'), array('label' => 'Tuesday')), 'content_base64' => null),
        'workspace.polls.again'         => array('options' => array(array('label' => 'Monday'), array('label' => 'Tuesday')), 'content_base64' => null),
        'workspace.tables.import'       => array('note_id' => null, 'note_table' => null, 'table_id' => null),
        'workspace.tasks.files.create'  => array('cover' => null, 'file_id' => null),
        'workspace.tasks.update'        => array('blocked_by' => null, 'refs' => array(array('type' => 'order', 'id' => 1))),
        'product_groups.products'       => array('remove' => null),
        'product_groups.create'         => array('parent_id' => null, 'images' => null),
        'product_groups.update'         => array('images' => null),
        'product_groups.variant_sets_create' => array('parent_id' => null, 'images' => null),
        'products.create'               => $unset,
        'products.update'               => $unset + array('bundle' => null, 'bundle_pricing' => null, 'bundle_discount_bp' => null, 'bundle_items' => null),
        'menus.items.create'            => array('after' => null, 'page_id' => null),
        'menus.items.update'            => array('after' => null, 'page_id' => null),
        'orders.returns.create'         => array('ship_to_id' => null),
        'webhooks.test'                 => array('event' => 'order.created'),
        'erp.invoices.return'           => array('issue_date' => null),
        'workspace.messages.create'     => array('parent_id' => null),
        'workspace.files.create'        => array('parent_id' => null),
        'design.proposals.create'       => array('ops' => array(array('op' => 'replace_text', 'find' => 'Welcome', 'replace' => 'Hello'))),
        'workspace.flows.create'        => array('template' => null, 'nodes' => $boxes, 'edges' => null, 'notes' => null, 'frames' => null),
        'workspace.flows.update'        => array('nodes' => $boxes, 'edges' => null, 'notes' => null, 'frames' => null, 'leave' => null, 'variables' => array(array('name' => 'total', 'kind' => 'number', 'start' => 0))),
        'workspace.flows.patch'         => array('changes' => array(array('op' => 'set', 'id' => 'start', 'label' => 'Begin'))),
        'workspace.flow_runs.retry_failed' => array('from' => '2026-11-01', 'to' => '2026-11-07'),
        'workspace.mcp_servers.tools'   => array('tools' => array(array('name' => 'search', 'rule' => 'approve'))),
        'workspace.quiet_hours.set'     => array('start' => '22:00', 'end' => '08:00'),
        'workspace.tasks.create'        => array('column' => null, 'blocked_by' => null, 'refs' => null, 'labels' => null),
        'workspace.tasks.column.set'    => array('column' => 'doing'),
        'workspace.tasks.delegate'      => array('agent' => 'claude'),
        'workspace.agent_report.set'    => array('windows' => array(array('name' => 'daily', 'percent' => 40, 'resets_at' => '2026-11-07T10:00:00Z')), 'context' => array('used' => 20000)),
        'workspace.messages.canvas.edit'   => array('operations' => array(array('op' => 'text', 'layer' => 'Title', 'text' => 'Opening day'))),
        'workspace.messages.canvas.motion' => array('operations' => array(array('op' => 'key', 'layer' => 'Title', 't' => 0, 'opacity' => 0))),
        'workspace.messages.file.office.edit'    => array('cells' => array(array('sheet' => 'Sheet1', 'cell' => 'B2', 'value' => '12')), 'paragraphs' => null),
        'workspace.messages.file.office.replace' => array('cells' => array(array('sheet' => 'Sheet1', 'cell' => 'B2', 'value' => '12')), 'paragraphs' => null),
        'workspace.channels.canvases.create' => array('template' => null, 'layout' => null, 'theme' => null, 'text' => null, 'design' => null, 'pages' => null, 'parent_id' => null),
        'workspace.claude.requests.canvas'  => array('action' => 'draw', 'message_id' => null, 'version' => null, 'operations' => null, 'text' => null),
        'workspace.claude.requests.page'    => array('action' => 'make', 'message_id' => null, 'version' => null, 'replacements' => null, 'from' => null, 'text' => null, 'libraries' => null),
        'workspace.claude.requests.canvas_steps' => array('operations' => array(array('op' => 'add', 'type' => 'text', 'text' => 'Opening day', 'x' => 40, 'y' => 40))),
        'workspace.claude.requests.picture' => array('layers' => array(array('type' => 'text', 'text' => 'Opening day', 'preset' => 'heading'))),
        'workspace.claude.requests.work'    => array('steps' => array(array('kind' => 'read', 'ok' => true, 'report' => 'Read the page'))),
        'workspace.claude.requests.questions' => array('questions' => array(array('question' => 'Which products go in the campaign?', 'choices' => array(array('label' => 'Summer', 'description' => 'The summer folder', 'recommended' => true), array('label' => 'All products', 'description' => 'Every product on sale', 'recommended' => false)), 'multiple' => false, 'picture' => 0))),
        'workspace.claude.requests.answer'  => array('changes' => $change),
        'forms.submission_create'       => array('values' => array(array('name' => 'message', 'value' => 'Hello'))),
        'forms.submission_update'       => array('values' => array(array('name' => 'message', 'value' => 'Hello'))),
        'translations.refresh'          => array('group' => null)
    );
}

/**
 * An example body for a route: every body field with the value
 * api_openapi_example_value() gives it, but for the fields
 * api_openapi_example_said() names and a plain object nobody has to send.
 * Null when the route takes no body.
 *
 * @param array $route
 * @return array|null
 */
function api_openapi_example_body($route)
{
    $body = array();

    $all = api_openapi_example_said();

    $said = (isset($route['id']) && isset($all[$route['id']])) ? $all[$route['id']] : array();

    foreach ($route['params'] as $param) {

        if ((isset($param['in']) ? $param['in'] : 'query') === 'body') {

            if (array_key_exists($param['name'], $said)) {

                if ($said[$param['name']] !== null) {

                    $body[$param['name']] = $said[$param['name']];

                }

                continue;

            }

            // What a plain object holds is written in its description alone.
            if ((isset($param['type']) ? $param['type'] : 'string') === 'object' && empty($param['required'])) {

                continue;

            }

            $body[$param['name']] = api_openapi_example_value($param);

        }

    }

    return empty($body) ? null : $body;
}
