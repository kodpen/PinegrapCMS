<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - which API scope reads each kind of record a proposed change
 * (changes.php) can name. A change is made on one kind of record, and its
 * values may name others: the customer of a visit, the page of a menu item.
 * An application reads the name of a record, in its proposal's answer, on
 * the card, in the decision and in the undo, only with the scope that reads
 * that kind of record; without it, it reads the kind and the number. The
 * proposal itself is taken either way. The same list names the records
 * tagged in any text an application is given: its reader carries its scopes
 * (ws_viewer_scoped()), which ws_refs_resolve() goes by.
 *
 * What a person reads is not decided here (change_names.php).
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
 * Every kind of record a change can name: the scope the API reads it with
 * and the word it goes by. A kind with a tag has the scope of its tag
 * (ws_ai_type_scope()); a user account, which that map leaves to the
 * Workspace, and the kinds without a tag have theirs here. A kind that is
 * missing is named to no application.
 *
 * @return array kind => scope, label
 */
function ws_change_named_kinds()
{
    static $kinds = null;

    if ($kinds !== null) {
        return $kinds;
    }

    $tags = array(
        'order'          => lang('Order'),
        'product'        => lang('Product'),
        'product_group'  => lang('Product Group'),
        'offer'          => lang('Offer'),
        'cart_quote'     => lang('Cart quote'),
        'contact'        => lang('Contact'),
        'erp_account'    => lang('Current account'),
        'invoice'        => lang('Invoice'),
        'waybill'        => lang('Delivery Note'),
        'label'          => lang('Shipping Label'),
        'receipt'        => lang('Cash receipt'),
        'edoc'           => lang('Incoming e-invoice'),
        'erp_quote'      => lang('Sales quote'),
        'form'           => lang('Form'),
        'calendar_event' => lang('Calendar Event'),
        'booking'        => lang('Booking'),
        'file'           => lang('File'),
        'page'           => lang('Page'),
        'task'           => lang('Task'),
        'channel'        => lang('Channel'),
        'message'        => lang('Message'),
        'plan'           => lang('Plan item'),
    );

    $kinds = array();

    foreach ($tags as $kind => $label) {
        $kinds[$kind] = array('scope' => ws_ai_type_scope($kind), 'label' => $label);
    }

    return $kinds += array(
        'user_account'      => array('scope' => 'users:read', 'label' => lang('User')),
        // The team, its places and what stands in them: every reader of the
        // Workspace's own routes is given these names.
        'person'            => array('scope' => 'workspace:read', 'label' => lang('Person')),
        'department'        => array('scope' => 'workspace:read', 'label' => lang('Department')),
        'label'             => array('scope' => 'workspace:read', 'label' => lang('Label')),
        'board_column'      => array('scope' => 'workspace:read', 'label' => lang('Column')),
        'note'              => array('scope' => 'workspace:read', 'label' => lang('Note')),
        'note_group'        => array('scope' => 'workspace:read', 'label' => lang('Group')),
        'table'             => array('scope' => 'workspace:read', 'label' => lang('Table')),
        'mail_conversation' => array('scope' => 'workspace:read', 'label' => lang('Conversation')),
        'canvas'            => array('scope' => 'workspace:read', 'label' => lang('Canvas')),
        // The site.
        'form_page'         => array('scope' => 'forms:read', 'label' => lang('Form')),
        'form_field'        => array('scope' => 'forms:read', 'label' => lang('Field')),
        'comment'           => array('scope' => 'comments:read', 'label' => lang('Comment')),
        'folder'            => array('scope' => 'pages:read', 'label' => lang('Folder')),
        'menu'              => array('scope' => 'pages:read', 'label' => lang('Menu')),
        'menu_item'         => array('scope' => 'pages:read', 'label' => lang('Menu item')),
        'style'             => array('scope' => 'design:read', 'label' => lang('Page Style')),
        'component'         => array('scope' => 'design:read', 'label' => lang('Shared component')),
        'ad_region'         => array('scope' => 'design:read', 'label' => lang('Ad Region')),
        'calendar'          => array('scope' => 'calendars:read', 'label' => lang('Calendar')),
        'booking_staff'     => array('scope' => 'bookings:read', 'label' => lang('Staff member')),
        'booking_service'   => array('scope' => 'bookings:read', 'label' => (lang(array('string' => 'Service (booked)', 'if_known' => true)) ?? lang('Service'))),
        'booking_room'      => array('scope' => 'bookings:read', 'label' => lang('Room or device')),
        'contact_group'     => array('scope' => 'contact_groups:read', 'label' => lang('Contact Group')),
        // The shop.
        'product_attribute' => array('scope' => 'products:read', 'label' => lang('Product Attribute')),
        'stock_location'    => array('scope' => 'products:read', 'label' => lang('Stock location')),
        'market'            => array('scope' => 'orders:read', 'label' => lang('Market')),
        'shipping_zone'     => array('scope' => 'orders:read', 'label' => lang('Shipping Zone')),
        'shipping_method'   => array('scope' => 'orders:read', 'label' => lang('Shipping Method')),
        'country'           => array('scope' => 'orders:read', 'label' => lang('Country')),
        'state'             => array('scope' => 'orders:read', 'label' => lang('State')),
        'order_address'     => array('scope' => 'orders:read', 'label' => lang('Address')),
    );
}

/**
 * The fields of a change that name a record of another kind, beside the
 * lists of ids, which say their kind themselves, and the ones
 * ws_change_points_to() knows. Pure.
 *
 * @return array kind of change => field => a kind of ws_change_named_kinds()
 */
function ws_change_named_fields()
{
    $product = array(
        'options'                        => 'product_attribute',
        'market_prices'                  => 'market',
        'zone_ids'                       => 'shipping_zone',
        'shelf'                          => 'stock_location',
        'stock_by_location'              => 'stock_location',
        'bundle_items'                   => 'product',
        'required_product_id'            => 'product',
        'gift_card_email_page_id'        => 'page',
        'email_page_id'                  => 'page',
        'add_comment_page_id'            => 'page',
        'submit_form_custom_form_page_id' => 'form_page',
        'submit_form_create_fields'      => 'form_field',
        'submit_form_update_fields'      => 'form_field',
        'submit_form_update_where_field' => 'form_field',
        'contact_group_id'               => 'contact_group',
    );

    return array(
        'product'              => $product,
        'product_new'          => $product,
        'variant_set'          => array('axes' => 'product_attribute', 'price_rules' => 'product_attribute', 'variants' => 'product_attribute'),
        'order'                => array('address_id' => 'order_address'),
        'return'               => array('goods' => 'product', 'lines' => 'product'),
        'cart_quote'           => array('lines' => 'product', 'contact_id' => 'contact'),
        'subscription'         => array('product_id' => 'product'),
        'shipping_method'      => array('zone_ids' => 'shipping_zone'),
        'state'                => array('country_id' => 'country'),
        'ship_date_adjustment' => array('shipping_method_id' => 'shipping_method'),
        'verified_address'     => array('state_id' => 'state'),
        'page'                 => array('folder_id' => 'folder', 'style' => 'style', 'mobile_style' => 'style', 'share_image' => 'file'),
        'page_new'             => array('folder' => 'folder', 'template' => 'page', 'form' => 'form_page'),
        'file'                 => array('folder_id' => 'folder', 'canvas' => 'canvas'),
        'booking_needs'        => array('needs' => 'booking_room'),
        'folder'               => array('parent_id' => 'folder'),
        'form'                 => array('form_id' => 'form_page', 'files' => 'file'),
        'record_new'           => array('form' => 'form_page', 'files' => 'file'),
        'redirect'             => array('page' => 'page'),
        'menu_item'            => array('page_id' => 'page', 'parent_id' => 'menu_item', 'menu_id' => 'menu'),
        'short_link'           => array('page_id' => 'page', 'product_group_id' => 'product_group', 'product_id' => 'product', 'file_id' => 'file'),
        'ad'                   => array('ad_region_id' => 'ad_region'),
        'auto_dialog'          => array('component_id' => 'component'),
        'booking'              => array('staff_id' => 'booking_staff', 'service_id' => 'booking_service'),
        'task'                 => array('column' => 'board_column', 'department_id' => 'department', 'cover' => 'file', 'fields' => 'person'),
        'plan_item'            => array('department_id' => 'department'),
        'erp_make'             => array('used' => 'product', 'made' => 'product'),
        'table_row'            => array('table_id' => 'table'),
        'mail_reply'           => array('conversation_id' => 'mail_conversation'),
        'mail_state'           => array('holder' => 'person'),
        'channel_file'         => array('parent_id' => 'message'),
        'channel_message'      => array('message_id' => 'message'),
        'board_column'         => array('heir' => 'board_column'),
        'board_import'         => array('message_id' => 'message', 'members' => 'person'),
    );
}

/**
 * The kind of record a field of a change names, '' for a field that names
 * none.
 *
 * @param string     $type
 * @param string     $name
 * @param array|null $field ws_change_field(), null to look it up
 * @return string a kind of ws_change_named_kinds()
 */
function ws_change_names_kind($type, $name, $field = null)
{
    if ($field === null) {
        $types = ws_change_types();
        $field = isset($types[(string) $type]) ? ws_change_field($types[(string) $type], (string) $name) : null;
    }

    if (is_array($field) && ($field[0] === 'ids')) {
        return (string) $field[1];
    }

    $kind = (string) (ws_change_named_fields()[(string) $type][(string) $name] ?? '');

    return ($kind !== '') ? $kind : ws_change_points_to($type, $name);
}

/**
 * The kind of record the filter of a start event offers to choose from
 * (ws_events_catalog()), '' for one that offers fixed words. Pure.
 *
 * @param string $filter
 * @return string a kind of ws_change_named_kinds()
 */
function ws_change_event_filter_kind($filter)
{
    return array('page' => 'form_page', 'group' => 'contact_group')[(string) $filter] ?? '';
}

/**
 * The scope the record a change is made on is read with: what the kind says
 * itself, else the scope of its tag. A proposal without it is refused
 * (ws_proposal_scopes()), and a change read later without it is shown with
 * its kind and number alone.
 *
 * @param array $kind an entry of ws_change_types()
 * @return string
 */
function ws_change_own_scope($kind)
{
    if (isset($kind['scope'])) {
        return (string) $kind['scope'];
    }

    $tag = (string) ($kind['tag'] ?? '');

    return ($tag === 'user_account') ? ws_change_named_kinds()[$tag]['scope'] : ws_ai_type_scope($tag);
}

/**
 * The scopes the reader of an API answer holds when it is an application: a
 * key or an OAuth connection. null for a person, who reads by their own
 * rights: in the panel, on their own team device, and through their own
 * assistant, which runs a route inside the person's request.
 *
 * @return string[]|null
 */
function ws_change_reader_scopes()
{
    if (!function_exists('api_current_app') || (api_current_app() === null)) {
        return null;
    }

    $device = function_exists('api_current_device') ? api_current_device() : null;

    return (is_array($device) && ((int) ($device['oauth_client_id'] ?? 0) <= 0)) ? null : (array) api_current_scopes();
}

/**
 * Whether these scopes read a kind of record. Pure, but for the labels.
 *
 * @param string        $kind   a kind of ws_change_named_kinds()
 * @param string[]|null $scopes ws_change_reader_scopes()
 * @return bool
 */
function ws_change_kind_read($kind, $scopes)
{
    $named = ws_change_named_kinds()[(string) $kind] ?? null;

    return ($scopes === null) || (($named !== null) && in_array($named['scope'], $scopes, true));
}

/**
 * Whether these scopes read every kind a change can name.
 *
 * @param string[]|null $scopes
 * @return bool
 */
function ws_change_kinds_all_read($scopes)
{
    return ($scopes === null) || !array_diff(array_column(ws_change_named_kinds(), 'scope'), $scopes);
}

/**
 * A reader whose texts name a record only with the scope that reads it: the
 * tags ws_refs_resolve() gives them, and the decision of a change
 * (ws_rows_as_read()). What they may open stays their own right.
 *
 * @param array|null    $viewer
 * @param string[]|null $scopes null for a person, who reads by their rights
 * @return array|null
 */
function ws_viewer_scoped($viewer, $scopes)
{
    if (!is_array($viewer)) {
        return $viewer;
    }

    unset($viewer['record_scopes']);

    return ws_change_kinds_all_read($scopes) ? $viewer : array('record_scopes' => array_values($scopes)) + $viewer;
}

/**
 * The reader behind an application a text is sent to (a webhook), by the
 * scopes it was granted.
 *
 * @param array|null $viewer its owner
 * @param array      $app    api_apps row with its scopes
 * @return array|null
 */
function ws_viewer_of_app($viewer, $app)
{
    pg_api_panel_require('scopes');
    $granted = json_decode((string) ($app['scopes'] ?? ''), true);

    return ws_viewer_scoped($viewer, api_scopes_expand(is_array($granted) ? $granted : array()));
}

/**
 * A record by its kind and number.
 *
 * @param string $kind
 * @param int    $id
 * @return string
 */
function ws_change_kind_numbered($kind, $id)
{
    return (ws_change_named_kinds()[(string) $kind]['label'] ?? lang('Record')) . ' #' . (int) $id;
}

/**
 * The numbers a field's value holds, each with what stands beside it.
 *
 * @param string $name
 * @param array  $field ws_change_field()
 * @param mixed  $value
 * @return array[] id, beside
 */
function ws_change_named_numbers($name, $field, $value)
{
    $out = array();

    if ($name === 'lines') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

        foreach (ws_ai_store_cart_quote_sums($value) as $line) {
            $out[] = array((int) $line['product_id'], ' × ' . (int) $line['quantity']);
        }

        return $out;
    }

    if (in_array($name, array('used', 'made'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

        foreach (ws_erp_make_lines($value) as $line) {
            $out[] = array($line['product_id'], ' × ' . $line['quantity']);
        }

        return $out;
    }

    // A page's share picture: its tags name no record, the file does.
    if ($field[0] === 'page_picture') {
        $value = array((int) ($value['file'] ?? 0));
    }

    foreach ((array) $value as $key => $item) {
        switch ($field[0]) {
            case 'record_files':
                $out[] = array((int) ($item['id'] ?? 0), '');
                break;

            case 'market_prices':
                $out[] = array((int) $key, ($item === null) ? '' : ': ' . sprintf('%.2F', (int) $item / 100));
                break;

            case 'sale_values':
                $out[] = array((int) ($item['form_field_id'] ?? 0), ': ' . ((string) ($item['value'] ?? '')));
                break;

            default:
                // A choice kept as a word, such as a standard field, is no record.
                if (is_scalar($item) && ctype_digit((string) $item)) {
                    $out[] = array((int) $item, '');
                }
        }
    }

    return array_values(array_filter($out, function ($one) {
        return $one[0] > 0;
    }));
}

/**
 * A field's value for an application without the scope of the record it
 * names: kind and number, whether the record is there, is gone or is not
 * open to the person, so the words tell nothing about it. null where the
 * application reads the words everybody does.
 *
 * @param string        $type
 * @param string        $name
 * @param array         $field  ws_change_field()
 * @param mixed         $value
 * @param string[]|null $scopes ws_change_reader_scopes()
 * @return string|null
 */
function ws_change_scoped_show($type, $name, $field, $value, $scopes)
{
    $kind = ws_change_names_kind($type, $name, $field);

    if (($kind === '') || ws_change_kind_read($kind, $scopes) || in_array($value, array(null, '', 0, '0', array()), true)) {
        return null;
    }

    // A return's goods are lines of the order, by their own numbers.
    if (((string) $type === 'return') && in_array((string) $name, array('goods', 'lines'), true)) {
        return implode(', ', array_map('strval', array_filter((array) $value, 'is_scalar')));
    }

    $numbers = ws_change_named_numbers((string) $name, $field, $value);

    if (empty($numbers)) {
        return is_scalar($value) ? null : (string) (ws_change_named_kinds()[$kind]['label'] ?? lang('Record'));
    }

    $text = implode(', ', array_map(function ($one) use ($kind) {
        return ws_change_kind_numbered($kind, $one[0]) . $one[1];
    }, $numbers));

    return (mb_strlen($text) > 300) ? rtrim(mb_substr($text, 0, 299)) . '…' : $text;
}

/**
 * A field as the API gives it (ws_api_change_field_present()), its names
 * kept to what the application's scopes read.
 *
 * @param string        $type
 * @param array         $field  ws_change_field()
 * @param array         $item   the stored {name, from, to, new}
 * @param array         $shown  name, label, from_shown, to_shown
 * @param string[]|null $scopes ws_change_reader_scopes()
 * @return array $shown
 */
function ws_change_scoped_field($type, $field, $item, $shown, $scopes)
{
    if ($scopes === null) {
        return $shown;
    }

    $name = (string) $shown['name'];
    $kind = ws_change_names_kind($type, $name, $field);

    foreach (array('from', 'to') as $side) {
        $words = ($shown[$side . '_shown'] === null) ? null : ws_change_scoped_show($type, $name, $field, $item[$side] ?? null, $scopes);
        $shown[$side . '_shown'] = $words ?? $shown[$side . '_shown'];
    }

    // New records it names that are not made yet have no number.
    if (!empty($item['new']) && ($kind !== '') && !ws_change_kind_read($kind, $scopes)) {
        $label = (string) (ws_change_named_kinds()[$kind]['label'] ?? lang('Record'));
        $there = ws_change_scoped_show($type, $name, $field, $item['to'] ?? null, $scopes);
        $shown['to_shown'] = lang(array('string' => 'New: {var:1}', 'vars' => implode(', ', array_fill(0, count((array) $item['new']), $label))))
            . (($there !== null) ? ', ' . $there : '');
    }

    return $shown;
}

/**
 * Resolved tags with the ones of a kind the application does not read by
 * their kind and number.
 *
 * @param array         $refs   ws_refs_resolve()
 * @param string[]|null $scopes
 * @return array
 */
function ws_change_scoped_refs($refs, $scopes)
{
    foreach ((array) $refs as $key => $ref) {
        $kind = (string) ($ref['type'] ?? '');

        // A person, a team or an application is mentioned, not a record.
        if (!isset(ws_change_named_kinds()[$kind]) || ws_change_kind_read($kind, $scopes)) {
            continue;
        }

        $words = ws_change_kind_numbered($kind, (int) $ref['id']);
        // Its detail, its state and its address may tell of it as well.
        $refs[$key] = array_diff_key(array('label' => $words, 'plain' => $words, 'url' => '', 'meta' => '', 'status' => '') + $ref, array('end' => 1, 'tone' => 1));
    }

    return $refs;
}

/**
 * Whether a change names a record these scopes do not read: the one it is
 * made on, or one of its values.
 *
 * @param array    $types  ws_change_types()
 * @param array    $row    ws_ai_changes
 * @param string[] $scopes
 * @return bool
 */
function ws_change_scopes_lack($types, $row, $scopes)
{
    $type = (string) $row['record_type'];
    $fields = json_decode((string) $row['fields'], true);
    $fields = is_array($fields) ? $fields : array();

    if (!isset($types[$type])) {
        return false;
    }

    if (!in_array(ws_change_own_scope($types[$type]), $scopes, true)) {
        return true;
    }

    // Many records at once: the fields it sets and the group it is kept to.
    if ((string) ($row['action'] ?? '') === 'bulk') {
        if (((string) ($fields['scope'] ?? '') === 'group') && !ws_change_kind_read('product_group', $scopes)) {
            return true;
        }

        foreach (array_filter(array_merge(array($fields['field'] ?? ''), (array) ($fields['fields'] ?? array())), 'is_string') as $name) {
            $kind = ws_change_names_kind($type, $name);

            if (($kind !== '') && !ws_change_kind_read($kind, $scopes)) {
                return true;
            }
        }

        return false;
    }

    foreach ($fields as $item) {
        $name = is_array($item) ? (string) ($item['name'] ?? '') : '';
        $field = ($name !== '') ? ws_change_field($types[$type], $name) : null;

        if ($field === null) {
            continue;
        }

        $kind = ws_change_names_kind($type, $name, $field);
        $empty = array(null, '', 0, '0', array());

        if (($kind !== '') && !ws_change_kind_read($kind, $scopes)
            && (!empty($item['new']) || !in_array($item['to'] ?? null, $empty, true) || !in_array($item['from'] ?? null, $empty, true))) {
            return true;
        }
    }

    return false;
}

/**
 * A change's card (ws_changes_map()) as an application reads it over the
 * API. A change on a kind of record it holds no scope for is hidden, as it
 * is from a person without the kind's right. Its values are kept to its
 * scopes one by one (ws_change_scoped_field()), by the scopes left here in
 * 'scopes'.
 *
 * @param array         $viewer
 * @param array         $row    ws_ai_changes
 * @param array         $entry
 * @param string[]|null $scopes ws_change_reader_scopes()
 * @return array
 */
function ws_change_scoped_entry($viewer, $row, $entry, $scopes)
{
    $entry['scopes'] = $scopes;

    if (ws_change_kinds_all_read($scopes)) {
        return $entry;
    }

    $types = ws_change_types();
    $type = (string) $row['record_type'];
    $reason = (string) $row['reason'];

    // The steps of an action drafted before drafts became flows name records
    // of any kind; a flow's start names a form or a contact group.
    if ($type === 'scheduled') {
        return array('hidden' => true, 'fields' => array(), 'reason' => '') + $entry;
    }

    if ($type === 'flow') {
        $entry['fields'] = ws_change_scoped_flow($row, (array) $entry['fields'], $scopes);

        return $entry;
    }

    if (!isset($types[$type])) {
        return $entry;
    }

    // A reason may tag a record.
    if (((string) $entry['reason'] !== '') && (strpos($reason, '<#') !== false)) {
        $entry['reason'] = ws_plain_text($viewer, $reason, ws_change_scoped_refs(ws_refs_resolve($viewer, ws_tokens($reason)), $scopes));
    }

    // What a written row of many orders made (change_said.php).
    if (($type === 'order') && ((string) $entry['action'] === 'bulk')) {
        $went = (array) (json_decode((string) $row['snapshot'], true)['rows'] ?? array());

        foreach ((array) $entry['fields'] as $at => $item) {
            if (!ws_change_said_row($viewer, (array) ($went[(int) ($item['row'] ?? 0)] ?? array()), false, $scopes)) {
                $entry['fields'][$at]['why'] = '';
            }
        }
    }

    if (!ws_change_scopes_lack($types, $row, $scopes)) {
        return $entry;
    }

    // Why it could not be applied may name a record too.
    if ((string) $row['error'] !== '') {
        $entry['error'] = lang('It could not be applied.');
    }

    if (!in_array(ws_change_own_scope($types[$type]), $scopes, true)) {
        return array('hidden' => true, 'fields' => array(), 'record_label' => '', 'reason' => '') + $entry;
    }

    $spec = ((string) $entry['action'] === 'bulk') ? (array) json_decode((string) $row['fields'], true) : array();

    if ($spec && ((string) ($spec['action'] ?? '') !== 'create')) {
        $entry['record_label'] = ws_bulk_summary_unnamed($spec, (int) $entry['count']);
    }

    return $entry;
}

/**
 * The lines of a proposed flow, the form or the contact group its start
 * waits for by kind and number.
 *
 * @param array    $row    ws_ai_changes
 * @param array[]  $items  the card's lines
 * @param string[] $scopes
 * @return array[]
 */
function ws_change_scoped_flow($row, $items, $scopes)
{
    $draft = json_decode((string) $row['snapshot'], true);
    $trigger = ws_flow_trigger_node(ws_flow_graph_normalize($draft['data']['graph'] ?? array()));
    $config = (array) ($trigger['config'] ?? array());
    $event = ws_events_catalog()[(string) ($config['event'] ?? '')] ?? null;

    if ($event === null) {
        return $items;
    }

    $kind = ((int) ($config['page_id'] ?? 0) > 0) ? 'form_page' : ws_change_event_filter_kind($event['filter'] ?? '');
    $id = (int) (($kind === 'form_page') ? $config['page_id'] : ($config['status'] ?? 0));

    if (($kind === '') || ($id <= 0) || ws_change_kind_read($kind, $scopes)) {
        return $items;
    }

    foreach ($items as $index => $item) {
        if ((string) ($item['name'] ?? '') === 'start') {
            $items[$index]['to'] = $event['when'] . ': ' . ws_change_kind_numbered($kind, $id);
        }
    }

    return $items;
}

/**
 * The decision itself where the message is the copy a discussion's decision
 * has in its channel.
 *
 * @param array $message ws_messages
 * @return array
 */
function ws_change_told_source($message)
{
    if (((int) $message['parent_id'] !== 0) || !ws_threads_ready()) {
        return $message;
    }

    $source = (int) db_value("SELECT thread_message_id FROM ws_thread_copies WHERE channel_message_id = '" . (int) $message['id'] . "'");
    $source = ($source > 0) ? ws_message($source) : null;

    return is_array($source) ? $source : $message;
}

/**
 * The change a locked decision tells of, and whether it tells of its undo;
 * null for any other message. The copy a discussion's decision has in its
 * channel tells of the same change.
 *
 * @param array $message ws_messages
 * @return array|null change, undone
 */
function ws_change_told_by($message)
{
    if (((string) ($message['kind'] ?? '') !== 'decision') || empty($message['locked']) || !ws_changes_ready()) {
        return null;
    }

    $message = ws_change_told_source($message);
    $change = db_item("SELECT * FROM ws_ai_changes WHERE decision_message_id = '" . (int) $message['id'] . "' LIMIT 1");

    if (is_array($change) && $change) {
        return array('change' => $change, 'undone' => false);
    }

    if (((int) $message['parent_id'] <= 0) || !pg_schema_has('ws_ai_changes', 'undone_at')) {
        return null;
    }

    // An undo is told under the same answer, as it is made.
    $change = db_item("SELECT * FROM ws_ai_changes WHERE message_id = '" . (int) $message['parent_id'] . "' AND undone_at > 0
        ORDER BY ABS(CAST(undone_at AS SIGNED) - " . (int) $message['created_at'] . "), id LIMIT 1");

    return (is_array($change) && $change) ? array('change' => $change, 'undone' => true) : null;
}

/**
 * The changes a locked decision tells of that no proposal is linked to, as
 * rows of ws_ai_changes: a record a person saved or made in the record
 * drawer (quick_edit.php), found by who wrote it, where and when, and the
 * change of a scheduled action, found by its run. null for a decision that
 * tells of none: an approval's, a call of an MCP server's tool, or one the
 * person wrote.
 *
 * @param array $message ws_messages, a discussion's own rather than its copy
 * @return array|null rows (empty where the change can no longer be found),
 *                    scheduled (the action's name, null for the drawer)
 */
function ws_change_told_beside($message)
{
    if (((string) $message['kind'] !== 'decision') || empty($message['locked'])
        || (function_exists('ws_approvals_ready') && ws_approvals_ready()
            && ((int) db_value("SELECT COUNT(*) FROM ws_approvals WHERE result_message_id = '" . (int) $message['id'] . "'") > 0))) {
        return null;
    }

    $at = (int) $message['created_at'];
    $types = ws_change_types();

    $run = (function_exists('ws_scheduled_ready') && ws_scheduled_ready())
        ? db_item("SELECT a.name, a.action, a.then_action, a.follow, a.updated_at FROM ws_scheduled_runs r
            INNER JOIN ws_scheduled_actions a ON a.id = r.action_id
            WHERE r.message_id = '" . (int) $message['id'] . "' LIMIT 1") : null;

    $run = (is_array($run) && $run) ? $run : null;
    $moment = null;

    // The drawer starts its sentence with the record's tag, and keeps every
    // kind it saved at one moment.
    if (!$run && preg_match('/^<#([a-z_]+):(\d+)>/', (string) $message['body'], $tag)) {
        $rows = array_values(array_filter((array) db_items("SELECT * FROM ws_ai_changes
            WHERE request_id = 0 AND message_id = 0 AND channel_id = '" . (int) $message['channel_id'] . "'
                AND requested_by = '" . (int) $message['sender_id'] . "' AND record_id = '" . (int) $tag[2] . "' AND decision_message_id = 0
                AND decided_at BETWEEN '" . ($at - 60) . "' AND '" . $at . "'
            ORDER BY decided_at DESC, id DESC LIMIT 20"), function ($row) use ($types, $tag, &$moment) {
            $moment = $moment ?? (int) $row['decided_at'];

            return ((int) $row['decided_at'] === $moment) && (string) ($types[(string) $row['record_type']]['tag'] ?? '') === $tag[1];
        }));

        if ($rows) {
            return array('rows' => $rows, 'scheduled' => null);
        }
    }

    // A sentence of tags and counts alone, such as the hours put on a draft,
    // holds no name; a name or a value stands in quotation marks.
    if (!$run) {
        return preg_match('/[“\\n]/u', (string) $message['body']) ? array('rows' => array(), 'scheduled' => null) : null;
    }

    $run = ws_scheduled_decode($run);
    $rows = array();

    // An action changed since is no word on what the run wrote.
    foreach (((int) $run['updated_at'] <= $at) ? array_merge(array($run['action']), array_column($run['follow'], 'do')) : array() as $action) {
        if (is_array($action) && isset($types[(string) ($action['record'] ?? '')])) {
            $fields = array();

            foreach ((array) ($action['fields'] ?? array()) as $name => $value) {
                $fields[] = array('name' => (string) $name, 'from' => null, 'to' => $value);
            }

            $rows[] = array('record_type' => (string) $action['record'], 'action' => (string) ($action['action'] ?? 'update'),
                'record_id' => (int) ($action['id'] ?? 0), 'fields' => json_encode($fields));
        }
    }

    return array('rows' => (count($rows) === 1) ? $rows : array(), 'scheduled' => (string) $run['name']);
}

/**
 * What a decision found by ws_change_told_beside() says without a name or a
 * value, in the words it was written with.
 *
 * @param array $types  ws_change_types()
 * @param array $beside ws_change_told_beside()
 * @return string
 */
function ws_change_beside_unnamed_text($types, $beside)
{
    $labels = array();

    foreach ($beside['rows'] as $row) {
        $fields = (array) json_decode((string) $row['fields'], true);
        $labels = array_merge($labels, ws_change_decision_changed($types[(string) $row['record_type']], (string) $row['record_type'], $fields));
    }

    $row = $beside['rows'][0] ?? null;

    if ($row === null) {
        return lang('A record was changed.');
    }

    $type = (string) $row['record_type'];

    if ($beside['scheduled'] !== null) {
        return ws_scheduled_change_said($types, $type, (string) $row['action'], (array) json_decode((string) $row['fields'], true), array(), null,
            (int) $row['record_id'], array(), $beside['scheduled'], '', false)['body'];
    }

    $tag = ws_change_decision_name($types[$type], $type, '', (int) $row['record_id']);

    return ((string) $row['action'] === 'create')
        ? lang(array('string' => '{var:1} was added.', 'vars' => array($tag)))
        : trim(lang(array('string' => '{var:1} was changed. {var:2}', 'vars' => array($tag, implode(' · ', array_unique($labels))))));
}

/**
 * The message as an application is given it: a decision that names a record
 * or a value it holds no scope for says it by kind and number. The stored
 * text is never touched. The titles in it are read before
 * (ws_rows_as_read()).
 *
 * @param array $viewer ws_viewer_scoped()
 * @param array $row    a ws_messages row, or a part of one with its id
 * @return array
 */
function ws_change_scoped_row($viewer, $row)
{
    $scopes = $viewer['record_scopes'] ?? null;

    if (isset($row['kind']) && ((string) $row['kind'] !== 'decision')) {
        return $row;
    }

    $message = isset($row['kind'], $row['locked'], $row['channel_id'], $row['parent_id'], $row['sender_id'], $row['created_at']) ? $row : ws_message((int) $row['id']);
    $told = is_array($message) ? ws_change_scoped_message($viewer, $message, array(), $scopes) : null;

    return ($told === null) ? $row : array('body' => $told['body']) + $row;
}

/**
 * Whether a message found by its stored words is found by the ones the
 * reader is given too: a search tells nothing its answer leaves out.
 *
 * @param array  $viewer
 * @param array  $row    ws_messages
 * @param array  $read   the same row of ws_rows_as_read()
 * @param string $query
 * @return bool
 */
function ws_change_scoped_found($viewer, $row, $read, $query)
{
    if (((string) $read['body'] === (string) $row['body']) || (trim((string) $query) === '')) {
        return true;
    }

    return ws_search_holds(ws_plain_text($viewer, (string) $read['body']) . "\n" . (string) ($row['file_name'] ?? ''), $query);
}

/**
 * The line of a scheduled action's run as this reader is given it, and the
 * decision or the undo of a change as an application without all of its
 * scopes reads it: the record by kind and number, the fields it changed
 * without their values. null where it reads the message as everybody does.
 *
 * @param array         $viewer
 * @param array         $message ws_messages
 * @param array         $refs    ws_refs_resolve() with its tags
 * @param string[]|null $scopes  ws_change_reader_scopes()
 * @return array|null text, body
 */
function ws_change_scoped_message($viewer, $message, $refs, $scopes)
{
    // What the steps of a scheduled action said, by who reads it and with
    // which scopes; a list was read before.
    if (((string) ($message['kind'] ?? '') === 'system') && empty($message['lines_read'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled_lines.php');
        $line = (string) ws_scheduled_lines_as_read($viewer, array($message), $scopes)[0]['body'];

        if ($line !== (string) $message['body']) {
            return array('text' => ws_plain_text($viewer, $line, ws_change_scoped_refs($refs, $scopes)), 'body' => $line);
        }
    }

    if (ws_change_kinds_all_read($scopes)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/app_titles.php');

    // Whether the reader may see the record is asked once for the whole
    // answer (api_send()), or was by ws_rows_as_read().
    $body = ws_app_text_as_read($message['body'] ?? '', $scopes, false);

    if ($body !== (string) ($message['body'] ?? '')) {
        return array('text' => ws_plain_text($viewer, $body, ws_change_scoped_refs($refs + ws_refs_resolve($viewer, ws_tokens($body)), $scopes)), 'body' => $body);
    }

    if ((string) ($message['kind'] ?? '') !== 'decision') {
        return null;
    }

    // A talk with an assistant is read by the assistant for its person.
    if (empty($message['locked']) || ws_channel_is_assistant_talk(ws_channel((int) $message['channel_id']))) {
        return null;
    }

    $told = ws_change_told_by($message);
    $beside = ($told === null) ? ws_change_told_beside(ws_change_told_source($message)) : null;

    if (($told === null) && ($beside === null)) {
        return null;
    }

    $types = ws_change_types();
    $body = (string) $message['body'];
    $lack = false;

    foreach ($told ? array($told['change']) : $beside['rows'] as $change) {
        $lack = $lack || ws_change_scopes_lack($types, $change, $scopes);
    }

    // A change that cannot be found any more is told by none of its words.
    if ($lack || (($told === null) && empty($beside['rows']))) {
        $body = $told ? ws_change_unnamed_text($types, $told['change'], $told['undone'], $body) : ws_change_beside_unnamed_text($types, $beside);
        $refs = array();
    }

    $refs += ws_refs_resolve($viewer, ws_tokens($body));

    return array('text' => ws_plain_text($viewer, $body, ws_change_scoped_refs($refs, $scopes)), 'body' => $body);
}

/**
 * What the decision or the undo of a change says without a name or a value.
 *
 * @param array  $types  ws_change_types()
 * @param array  $change ws_ai_changes
 * @param bool   $undone
 * @param string $told   the message as it stands
 * @return string
 */
function ws_change_unnamed_text($types, $change, $undone, $told = '')
{
    $type = (string) $change['record_type'];
    $action = (string) ($change['action'] ?? 'update');
    $record_id = (int) $change['record_id'];
    $fields = json_decode((string) $change['fields'], true);
    $fields = is_array($fields) ? $fields : array();

    if ($action === 'bulk') {
        $state = json_decode((string) $change['snapshot'], true);
        $count = (int) ($state['total'] ?? ($state['matched'] ?? 0));
        $text = ((string) ($fields['action'] ?? '') === 'create')
            ? lang('New records in bulk') . ': ' . $types[$type]['label'] . ' (' . $count . ')'
            : ws_bulk_summary_unnamed($fields, $count);

        return $undone ? lang('Undone') . ': ' . $text : $text;
    }

    // The line of a scheduled action or a flow's box (change_said_line.php).
    $scheduled = json_decode((string) ($change['snapshot'] ?? ''), true)['scheduled'] ?? null;

    if (is_string($scheduled)) {
        return ws_scheduled_change_said($types, $type, $action, $fields, array(), null, $record_id, array(), $scheduled, '', false)['body'];
    }

    $values = array_column($fields, 'to', 'name');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_way_back.php');

    // A sales quote's decision tags the draft it became.
    $invoice_id = preg_match('/<#invoice:(\d+)>/', $told, $match) ? (int) $match[1] : 0;

    if (!$undone) {
        return ws_ai_voice(ws_change_decision_text($types, $type, $action, $fields, $values, null, $record_id,
            array('binned' => ($action === 'delete') && (ws_change_bin_of($type) === 'site'), 'invoice_id' => $invoice_id), '', false)['body'], $change);
    }

    $way = ($action === 'create') ? 'delete' : 'update';
    $vars = array(ws_change_undo_name($types[$type], $type, $way, $values, null, $record_id, '', false), ws_change_maker($change));

    return ($way === 'delete')
        ? lang(array('string' => 'Undone: {var:1}, which {var:2} added, was taken away.', 'vars' => $vars))
        : lang(array('string' => 'Undone: {var:1} is back as it was before {var:2} changed it.', 'vars' => $vars));
}

/**
 * The boxes of a run as its reader reads them: a box says what it read of a
 * record, or passed on of one, only to a person who may see the record, and
 * to an application only with the scopes that read it as well
 * (flow_scopes.php).
 *
 * @param array         $viewer
 * @param array[]       $steps  ws_flow_run_steps rows of one run
 * @param array         $graph  the version the run follows
 * @param string[]|null $scopes ws_change_reader_scopes()
 * @param array|null    $run    ws_flow_runs row
 * @param array[]|null  $reader ws_flow_reader() of a list of runs, null to ask for this one
 * @return array[]
 */
function ws_flow_steps_as_read($viewer, $steps, $graph, $scopes, $run = null, $reader = null)
{
    if (empty($steps)) {
        return $steps;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_scopes.php');
    $reader = $reader ?? ws_flow_reader($viewer, $scopes, array(array('graph' => $graph, 'run' => $run, 'steps' => $steps)));

    return ws_flow_steps_channels(ws_flow_steps_scoped((array) $steps, $graph, ws_flow_reader_misses($graph, $reader, $run, $steps)), $graph, $reader[0]['channels']);
}

/**
 * What trying boxes says they would do, read as the boxes of a run are.
 *
 * @param array         $viewer
 * @param array[]       $tried  ws_flow_box_try() answers, or the steps of ws_flow_trial()
 * @param array         $graph
 * @param string[]|null $scopes ws_change_reader_scopes()
 * @param array|null    $run    ws_flow_runs row their values are read from
 * @param array[]|null  $reader ws_flow_reader(), null to ask for these
 * @return array[]
 */
function ws_flow_tried_as_read($viewer, $tried, $graph, $scopes, $run = null, $reader = null)
{
    if (empty($tried)) {
        return $tried;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_scopes.php');
    $steps = array_merge(((int) ($run['id'] ?? 0) > 0) ? (array) ws_flow_run_steps($run['id']) : array(), ws_flow_tried_steps($tried));
    $texts = array_merge(...array_values(array_map(function ($box) {
        return array_merge(array_values((array) ($box['texts'] ?? array())), array(array('text' => (string) ($box['said'] ?? '')), array('text' => (string) ($box['refusal'] ?? ''))));
    }, $tried)));
    $reader = $reader ?? ws_flow_reader($viewer, $scopes, array(array('graph' => $graph, 'run' => $run, 'steps' => $steps, 'tried' => $texts)));
    $unread = ws_flow_reader_misses($graph, $reader, $run, $steps);

    return array_map(function ($box) use ($graph, $unread, $reader) {
        return ws_flow_tried_channels(ws_flow_tried_scoped($box, $graph, $unread, $reader), $graph, $reader[0]['channels']);
    }, $tried);
}

/**
 * The run a trial about a customer stands in for (ws_flow_trial_record()).
 *
 * @param array|null $run        the run chosen
 * @param int        $contact_id the customer chosen
 * @return array|null
 */
function ws_flow_trial_about($run, $contact_id)
{
    if ($run || ((int) $contact_id <= 0)) {
        return $run ?: null;
    }

    return array('id' => 0, 'subject_type' => 'contact', 'subject_id' => (int) $contact_id, 'context' => '{"trigger":"manual"}');
}
