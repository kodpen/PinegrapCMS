<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the Shipping Address and Arrival system widget (kind
 * 'shipping_address_and_arrival'): the first step of the classic multi-step
 * checkout, drawn by the designer. One recipient of the order (?ship_to_id=,
 * as the cart sends the visitor here) gets its address, the requested
 * arrival date and, on a page with one, the custom shipping form's fields.
 *
 * The widget posts to shipping_address_and_arrival.php with the classic
 * page's field names, so the handler, its checks and its redirects stay
 * what they were: back here with the errors on the 'shipping_address_and_
 * arrival' liveform, or on to the page's next page. The page's settings are
 * its shipping_address_and_arrival_pages row: a page of the classic type
 * keeps its own, any other page gets one, written from the widget's
 * settings (as the express order widget does for express_order_pages).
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
 * The address controls the widget fills, by name: the classic page's field
 * names, which shipping_address_and_arrival.php reads.
 *
 * @return array
 */
function pg_sa_address_fields()
{
    return array('salutation', 'first_name', 'last_name', 'company', 'address_1', 'address_2',
        'city', 'district', 'state', 'zip_code', 'country', 'address_type', 'phone_number');
}

/**
 * The district field a layout designed before the box gets after City: the
 * starter's shape (_swAcctField() in style_designer.src.js).
 *
 * @param string $id id of the control, unique on the page
 * @return array a designer tree node
 */
function pg_sa_district_node($id)
{
    return array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'col-sm-6 mb-3', 'customName' => lang('District')), 'children' => array(
        array('type' => 'semantic', 'props' => array('tag' => 'label', 'cssClass' => 'form-label', 'text' => lang('District'),
            '_attrs' => array(array('name' => 'for', 'value' => (string)$id))), 'children' => array()),
        array('type' => 'semantic', 'props' => array('tag' => 'input', 'cssClass' => 'form-control', 'id' => (string)$id,
            '_attrs' => array(
                array('name' => 'type', 'value' => 'text'),
                array('name' => 'name', 'value' => 'district'),
                array('name' => 'autocomplete', 'value' => 'address-level3'),
                array('name' => 'maxlength', 'value' => '50'),
            )), 'children' => array()),
    ));
}

/**
 * Gives the city, state and zip labels of a member widget's address form the
 * country's words, İlçe and İl for Turkey (pg_address_labels_tree_stamp()),
 * found by the controls' names. Runs before the state control is split into
 * its text box and pick list (_pg_sa_state_controls()). The form's boxes also
 * get the length their columns hold (pg_address_lengths_tree_stamp()).
 *
 * @param array  $tree
 * @param string $prefix  the controls' name prefix ('billing_', 'business_' or '')
 * @param string $country the country the form holds now
 * @return void
 */
function pg_sa_address_labels(&$tree, $prefix, $country, $widths = array())
{
    $named = function ($name) {
        return function ($node) use ($name) { return _pg_member_control_name($node) === $name; };
    };
    pg_address_labels_tree_stamp($tree, $named($prefix . 'city'), $named($prefix . 'state'), $prefix . 'country',
        (string)$country, pg_ship_to_district_tr_codes(), pg_address_label_words(), $named($prefix . 'zip_code'));
    pg_address_lengths_tree_stamp($tree, $widths);
}

/**
 * Why the recipient cannot be edited here, as the classic page refuses it,
 * or '' when it can.
 *
 * @param array|null $recipient ship_tos.order_id with orders.status AS order_status, null when not found
 * @param mixed      $session_order_id the visitor's order ($_SESSION['ecommerce']['order_id'])
 * @return string '' | 'not_found' | 'complete' | 'no_order' | 'other_order'
 */
function pg_sa_recipient_problem($recipient, $session_order_id)
{
    if (!is_array($recipient)) return 'not_found';
    $status = isset($recipient['order_status']) ? (string)$recipient['order_status'] : '';
    if ($status === 'complete' || $status === 'exported') return 'complete';
    if (!$session_order_id) return 'no_order';
    if ((string)$recipient['order_id'] !== (string)$session_order_id) return 'other_order';
    return '';
}

/**
 * The classic page's words for a refused recipient.
 *
 * @param string $problem a pg_sa_recipient_problem() code
 * @return string
 */
function pg_sa_recipient_problem_message($problem)
{
    switch ($problem) {
        case 'not_found':
            return lang('Sorry, that recipient could not be found.  This might happen if you used the back button to go back to a recipient that no longer exists in the order.');
        case 'complete':
            return lang('Sorry, the order for that recipient has already been completed, so that recipient may not be updated.  This might happen if you already completed your order and then used the back button to go back to a recipient.  Since your order is complete, there is nothing further you need to do.');
        case 'no_order':
            return lang('Sorry, we could not find your order, so we can\'t allow you to update that recipient.  This might happen if you were inactive for a while and your session expired.  You might try starting a new order or retrieving a past order.');
        case 'other_order':
            return lang('Sorry, that recipient belongs to a different order, so we can\'t allow you to update that recipient.  This might happen if your session expired and you started a new order, and then you used the back button to go back to a recipient for an old order.');
    }
    return '';
}

/**
 * Whether the "my billing address is the same" box is offered, as the
 * classic page decides it: not once the order has billing details, and in
 * the multi-recipient mode not for a recipient other than "myself" when the
 * order has a "myself" recipient (by the word of any language).
 *
 * @param bool   $multi_recipient ECOMMERCE_RECIPIENT_MODE is 'multi-recipient'
 * @param array  $recipient_names ship_to_name of every recipient of the order
 * @param string $ship_to_name    this recipient's
 * @param bool   $has_billing     the order already holds a billing detail
 * @return bool
 */
function pg_sa_offers_same_as_billing($multi_recipient, $recipient_names, $ship_to_name, $has_billing)
{
    if ($has_billing) return false;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_own_recipient.php');
    if ($multi_recipient && !pg_own_recipient_is($ship_to_name) && array_filter((array)$recipient_names, 'pg_own_recipient_is')) {
        return false;
    }
    return true;
}

/**
 * The columns of the page's shipping_address_and_arrival_pages row the
 * widget's settings change: only the settings the widget has, so a page of
 * the classic type keeps what its own screen stored until the panel sets
 * one. A next page of 0 means "not chosen" and changes nothing.
 *
 * @param array|null $row the stored row, null when there is none
 * @param array      $cfg the widget's settings
 * @return array column => value, empty when nothing changes
 */
function pg_sa_page_row_changes($row, $cfg)
{
    $want = array();
    if (isset($cfg['next_page_id']) && (int)$cfg['next_page_id'] > 0) {
        $want['next_page_id'] = (int)$cfg['next_page_id'];
    }
    if (array_key_exists('address_type', $cfg)) {
        $want['address_type'] = empty($cfg['address_type']) ? 0 : 1;
    }
    if (array_key_exists('address_type_page_id', $cfg)) {
        $want['address_type_page_id'] = max(0, (int)$cfg['address_type_page_id']);
    }
    if (!is_array($row)) return $want;
    $changes = array();
    foreach ($want as $col => $value) {
        if (!isset($row[$col]) || (int)$row[$col] !== $value) $changes[$col] = $value;
    }
    return $changes;
}

/**
 * The value an <input type="date"> takes for a stored or typed date: ISO
 * (YYYY-MM-DD), '' for none. A date typed in the site's format before a
 * refused post is read as the handler reads it.
 *
 * @param string $value
 * @return string
 */
function pg_sa_date_input_value($value)
{
    $value = trim((string)$value);
    if ($value === '' || $value === '0000-00-00') return '';
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return $value;
    if (!preg_match('/^\d{1,4}[-\/,]\d{1,2}[-\/,]\d{1,4}$/', $value) || !defined('DATE_FORMAT')) return '';
    $iso = (string)prepare_form_data_for_input($value, 'date');
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $iso) ? $iso : '';
}

/**
 * The bounds of a custom arrival day box: today as its first day and the
 * arrival date's latest allowed day as its last, when each is a real date.
 * The handler refuses a day outside them; the box keeps the visitor from
 * picking one.
 *
 * @param string $max   arrival_dates.custom_maximum_arrival_date ('0000-00-00' for none)
 * @param string $today Y-m-d in the site's time zone
 * @return array 'min' and 'max' => Y-m-d, each only when real
 */
function pg_sa_custom_day_bounds($max, $today)
{
    $bounds = array();
    $today = pg_shipment_date((string)$today);
    $max = pg_shipment_date((string)$max);
    if ($today !== '') $bounds['min'] = $today;
    if ($max !== '') $bounds['max'] = $max;
    return $bounds;
}

/**
 * The step's refusal of a requested arrival day before a pre-order of the
 * recipient's lines ships, translated, or '' when the day can be used
 * (pg_preorder_arrival_problem(), the rule get_shipping_methods() keeps).
 *
 * @param string $arrival_date the requested day, Y-m-d ('0000-00-00' for At once)
 * @param string $earliest     pg_preorder_order_earliest_arrival(), '' for none
 * @return string
 */
function pg_sa_preorder_arrival_message($arrival_date, $earliest)
{
    $problem = pg_preorder_arrival_problem((string)$arrival_date, (string)$earliest);
    if ($problem === '') return '';
    return lang(array('string' => $problem, 'vars' => array(h(pg_preorder_date_text((string)$earliest)))));
}

/**
 * The widget's visibility flags.
 *
 * @param bool $has_recipient    a recipient of the visitor's order is being edited
 * @param bool $multi_recipient  the shop ships to several recipients per order
 * @param bool $has_arrival_dates at least one arrival date can be requested
 * @param bool $has_custom_form  the page has a custom shipping form
 * @param bool $has_verified     the site has verified shipping addresses to pick from
 * @param bool $address_type     the page asks for the address type
 * @param bool $same_as_billing  the "billing address is the same" box is offered
 * @return array
 */
function pg_sa_flags($has_recipient, $multi_recipient, $has_arrival_dates, $has_custom_form, $has_verified = false, $address_type = false, $same_as_billing = false)
{
    $sa_flags = array(
        'has_recipient'      => (bool)$has_recipient,
        'no_recipient'       => !$has_recipient,
        'is_multi_recipient' => (bool)$multi_recipient,
        'has_arrival_dates'  => $has_recipient && $has_arrival_dates,
        'has_custom_form'    => $has_recipient && $has_custom_form,
        'has_verified_addresses' => $has_recipient && $has_verified,
        // A classic layout's words around the address type radios and the
        // billing box.
        'has_address_type'       => $has_recipient && $address_type,
        'offers_same_as_billing' => $has_recipient && $same_as_billing,
    );
    return $sa_flags;
}

/**
 * The script that switches the state control with the country, as the
 * classic page's software.init_country() does: the pick list named `state`
 * for a country with states, the text box for any other, and the zip code
 * required for a country that requires one. Both controls carry
 * data-pg-sa-state and data-pg-sa-for (the state's name), so a form with
 * several addresses (the checkout: each recipient and the billing address)
 * switches each pair on its own; the label moves to the one shown.
 *
 * A browser or a password manager fills the state and the country together:
 * a state that arrived within a second before the country, or while no
 * country was picked, is kept and chosen in the new pick list by its code or
 * its name, and one written into the text box after the pick list took over
 * is chosen there. A state of the country left behind is still emptied.
 *
 * @param string $form_id
 * @param array  $states   country code => list of [code, name]
 * @param array  $zip      country codes that require a zip code
 * @param string $prefix   the controls' name prefix ('billing_' on the billing step)
 * @return string
 */
function pg_sa_state_script($form_id, $states, $zip, $prefix = '')
{
    $data = encode_json(array('states' => (object)$states, 'zip' => array_values($zip), 'name' => $prefix . 'state'));
    $data = str_replace('</', '<\/', $data);
    return '<script>(function(){'
        . 'var f=document.getElementById(' . encode_json((string)$form_id) . ');if(!f)return;'
        . 'var d=' . $data . ';'
        . 'var c=f.querySelector("select[name=' . $prefix . 'country]"),'
        .   't=f.querySelector("[data-pg-sa-state=text][data-pg-sa-for=\""+d.name+"\"]"),'
        .   'l=f.querySelector("[data-pg-sa-state=list][data-pg-sa-for=\""+d.name+"\"]"),z=f.querySelector("input[name=' . $prefix . 'zip_code]");'
        . 'if(!c)return;'
        // A classic layout's pair: each control has its own label, and both
        // are shown and hidden by the inline style (_pg_sa_pair_show()).
        . 'var p=!!l&&l.hasAttribute("data-pg-sa-pair");'
        . 'function see(o,on){if(!p||!o)return;o.style.display=on?"":"none";if(o.id)f.querySelectorAll("label[for=\""+o.id+"\"]").forEach(function(x){x.style.display=on?"":"none";});}'
        . 'function lab(from,to){see(from,false);see(to,true);if(p||!from||!to||!from.id||!to.id)return;'
        .   'f.querySelectorAll("label[for=\""+from.id+"\"]").forEach(function(x){x.htmlFor=to.id;});}'
        . 'function star(o,on){if(!o||!o.id)return;f.querySelectorAll("label[for=\""+o.id+"\"]").forEach(function(x){'
        .   'x.querySelectorAll("span").forEach(function(y){if(y.textContent.trim()==="*")y.hidden=!on;});});}'
        . 'var cur=c.value,at=0;'
        . 'function fold(v){return String(v||"").replace(/[\u0130I\u0131]/g,"i").normalize("NFD").replace(/[\u0300-\u036f]/g,"").toLowerCase().trim();}'
        // A state named in two scripts is found by either: pg_state_name_is().
        . 'function named(n,v){var m=/^([^A-Za-z]+) \\((.+)\\)$/.exec(n);return fold(n)===fold(v)||(!!m&&(fold(m[1])===fold(v)||fold(m[2])===fold(v)));}'
        . 'function pick(v){var i,o=l.options;for(i=0;i<o.length;i++)if(o[i].value===v)return v;'
        .   'for(i=0;i<o.length;i++)if(v&&(named(o[i].text,v)||fold(o[i].value)===fold(v)))return o[i].value;return "";}'
        . 'function sync(first){var s=d.states[c.value],on=l&&l.name?l:t,v=on?on.value:"",'
        .   'keep=first?((l&&l.value)||(t?t.value:"")):(c.value===cur||(on===t&&(cur===""||Date.now()-at<1000))?v:"");cur=c.value;'
        .   'if(l&&s){l.innerHTML="";l.appendChild(new Option("",""));'
        .     's.forEach(function(r){l.appendChild(new Option(r[1],r[0]));});l.value=pick(keep);'
        .     'l.name=d.name;l.hidden=false;l.required=c.required;'
        .     'if(t){t.name="";t.hidden=true;t.required=false;lab(t,l);}}'
        .   'else if(t){if(!first)t.value=keep;t.name=d.name;t.hidden=false;'
        .     'if(l){l.name="";l.hidden=true;l.required=false;l.removeAttribute("data-pg-eo-req");lab(l,t);}'
        .     'if(!s){t.required=false;t.removeAttribute("data-pg-eo-req");}}'
        .   'star(l&&l.name?l:t,!!s);'
        // The zip code's star follows the country too, as the state's does.
        .   'if(z){var q=d.zip.indexOf(c.value)!==-1;z.required=c.required&&q;star(z,q);if(!q)z.removeAttribute("data-pg-eo-req");}}'
        . 'if(t)["input","change"].forEach(function(y){t.addEventListener(y,function(){if(y==="input")at=Date.now();'
        .   'if(!l||!l.name||!t.value)return;var k=pick(t.value);if(k!==""&&k!==l.value){l.value=k;l.dispatchEvent(new Event("change",{bubbles:true}));}});});'
        . 'c.addEventListener("change",function(){sync(false);});sync(true);'
        . 'f.addEventListener("change",function(e){var m=e.target&&e.target.name&&/^custom_arrival_date_(\d+)$/.exec(e.target.name);'
        .   'if(!m||!e.target.value)return;var r=f.querySelector("input[name=arrival_date][value=\""+m[1]+"\"]");if(r)r.checked=true;});'
        . '})();</script>';
}

/**
 * The controls a picked verified address fills, by name: the widget's own
 * address controls (pg_sa_address_fields()), as the classic page's "Use This
 * Address" button fills them. The country goes before the state, so the
 * state control the country uses is the one named `state` when it is set.
 *
 * @return array
 */
function pg_sa_verified_fill_fields()
{
    return array('company', 'address_1', 'address_2', 'city', 'zip_code', 'country', 'state');
}

/**
 * The verified shipping address help box, drawn into the widget's
 * `verified_addresses` section: a country, a state and an address pick list,
 * a message, the picked address and the "Use This Address" button. The pick
 * lists carry no name, so the form posts none of them; the script
 * (pg_sa_verified_script()) finds the parts by data-pg-sa-v.
 *
 * @param string $box_id    id of the box, unique on the page
 * @param array  $countries list of [code, label] (the first may be the empty choice)
 * @param string $default   country code chosen at first, the site's default
 * @return string
 */
function pg_sa_verified_box_html($box_id, $countries, $default)
{
    $id = h((string)$box_id);
    $options = '<option value=""></option>';
    foreach ((array)$countries as $c) {
        if ((string)$c[0] === '') continue;
        $selected = ((string)$c[0] === (string)$default) ? ' selected' : '';
        $options .= '<option value="' . h((string)$c[0]) . '"' . $selected . '>' . h((string)$c[1]) . '</option>';
    }
    return '<div id="' . $id . '" class="pg-sa-verified">'
        . '<div class="mb-3" data-pg-sa-v="country-wrap">'
        .   '<label class="form-label" for="' . $id . '-country">' . h(lang('Select a Country:')) . '</label>'
        .   '<select class="form-select" id="' . $id . '-country" data-pg-sa-v="country">' . $options . '</select></div>'
        . '<div class="mb-3" data-pg-sa-v="state-wrap" hidden>'
        .   '<label class="form-label" for="' . $id . '-state">' . h(lang('Select a State:')) . '</label>'
        .   '<select class="form-select" id="' . $id . '-state" data-pg-sa-v="state"></select></div>'
        . '<div class="mb-3" data-pg-sa-v="address-wrap" hidden>'
        .   '<label class="form-label" for="' . $id . '-address">' . h(lang('Select a Verified Address:')) . '</label>'
        .   '<select class="form-select" id="' . $id . '-address" data-pg-sa-v="address"></select></div>'
        . '<div class="mb-2" data-pg-sa-v="message" role="status" hidden></div>'
        . '<div class="mb-3 fw-bold" data-pg-sa-v="summary" hidden></div>'
        . '<div class="mb-3" data-pg-sa-v="button-wrap" hidden>'
        .   '<button type="button" class="btn btn-primary" data-pg-sa-v="use">' . h(lang('Use This Address')) . '</button></div>'
        . '</div>';
}

/**
 * The elements that take the section verified_addresses' place when a
 * designer opens it; the designer's twin is _sdShippingAddressPart(). Each
 * piece the script reads carries its data-pg-sa-v, by which
 * pg_sa_verified_open() finds it too. The words of the message, the picked
 * address and the options stand for what the site fills in, and are seen on
 * the canvas alone. Empty for any other section.
 *
 * @param string $section
 * @return array tree nodes
 */
function pg_sa_part($section)
{
    if ($section !== 'verified_addresses') return array();
    $hook = function ($name, $attrs = array()) {
        return array('_attrs' => array_merge(array(array('name' => 'data-pg-sa-v', 'value' => $name)), $attrs));
    };
    $list = function ($part, $label, $name) use ($hook) {
        return pg_sw_part_el('div', 'mb-3', $name, $hook($part . '-wrap'), array(
            pg_sw_part_el('label', 'form-label', lang('Label'), array('text' => $label)),
            pg_sw_part_el('select', 'form-select', lang('Pick list'), $hook($part), array(
                pg_sw_part_el('option', '', lang('Option'), array('text' => lang('Filled by the server'),
                    '_attrs' => array(array('name' => 'value', 'value' => '')))),
            )),
        ));
    };
    return array(pg_sw_part_el('div', 'pg-sa-verified', lang('Verified Addresses'),
        array('_bindings' => array('eo_visible_if' => 'has_verified_addresses')), array(
            $list('country', lang('Select a Country:'), lang('Country')),
            $list('state', lang('Select a State:'), lang('State')),
            $list('address', lang('Select a Verified Address:'), lang('Address')),
            pg_sw_part_el('div', 'mb-2', lang('Message'), array('text' => lang('The message for the visitor'))
                + $hook('message', array(array('name' => 'role', 'value' => 'status')))),
            pg_sw_part_el('div', 'mb-3 fw-bold', lang('Chosen address'), array('text' => lang('The chosen address')) + $hook('summary')),
            pg_sw_part_el('div', 'mb-3', lang('Button'), $hook('button-wrap'), array(
                pg_sw_part_el('button', 'btn btn-primary', lang('Use This Address'), array('text' => lang('Use This Address'))
                    + $hook('use', array(array('name' => 'type', 'value' => 'button')))),
            )),
        )));
}

/**
 * Prepare the opened help box (pg_sa_part()) in a widget's tree for the
 * page: the pick lists get an id and their options, what waits for a choice
 * is hidden, and the canvas's sample words go. The three pick lists work
 * together: with one of them missing, or with no address to offer, every
 * marked piece is dropped, so no visitor meets a list that does nothing. A
 * second copy of a piece is dropped too, the script reads the first.
 *
 * @param array  $tree      the widget's tree
 * @param string $box_id    prefix of the ids, unique on the page
 * @param array  $countries as pg_sa_verified_box_html()
 * @param string $default   country code chosen at first
 * @param bool   $offered   whether the site has a verified address
 * @return bool whether the box stands in the tree and its script is needed
 */
function pg_sa_verified_open(&$tree, $box_id, $countries, $default, $offered)
{
    $part_of = function ($node) {
        $attrs = _pg_cf_node_attrs($node);
        return isset($attrs['data-pg-sa-v']) ? (string)$attrs['data-pg-sa-v'] : '';
    };
    $lists = array('country', 'state', 'address');
    $found = array();
    $look = function ($node) use (&$look, &$found, $part_of, $lists) {
        if (!is_array($node)) return;
        $part = $part_of($node);
        if (in_array($part, $lists, true) && isset($node['props']['tag']) && strtolower((string)$node['props']['tag']) === 'select') $found[$part] = true;
        foreach (isset($node['children']) ? (array)$node['children'] : array() as $child) $look($child);
    };
    $look($tree);
    $open = $offered && count($found) === count($lists);

    $seen = array();
    $fit = function (&$node) use (&$fit, &$seen, $part_of, $lists, $open, $box_id, $countries, $default) {
        if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) return;
        $kept = array();
        foreach ($node['children'] as $child) {
            $part = $part_of($child);
            if ($part !== '') {
                if (!$open || isset($seen[$part])) continue;
                $seen[$part] = true;
                if (in_array($part, $lists, true)) {
                    $attrs = _pg_cf_node_attrs($child);
                    $child['props']['id'] = !empty($attrs['id']) ? (string)$attrs['id'] : $box_id . '-' . $part;
                    $child['children'] = ($part === 'country') ? _pg_sa_verified_country_nodes($countries, $default) : array();
                } elseif ($part === 'message' || $part === 'summary') {
                    $child['props']['text'] = '';
                    $child['children'] = array();
                }
                if (in_array($part, array('state-wrap', 'address-wrap', 'message', 'summary', 'button-wrap'), true)) {
                    _pg_member_set_attr($child, 'hidden', '');
                }
            }
            $fit($child);
            $kept[] = $child;
        }
        $node['children'] = $kept;
    };
    $fit($tree);

    return $open;
}

// The options of the opened box's country list: the empty choice, then the
// countries, the default one selected.
function _pg_sa_verified_country_nodes($countries, $default)
{
    $nodes = array();
    foreach (array_merge(array(array('', '')), (array)$countries) as $i => $c) {
        if ($i > 0 && (string)$c[0] === '') continue;
        $attrs = array(array('name' => 'value', 'value' => (string)$c[0]));
        if ($i > 0 && (string)$c[0] === (string)$default) $attrs[] = array('name' => 'selected', 'value' => '');
        $nodes[] = array('type' => 'semantic', 'props' => array('tag' => 'option', 'text' => (string)$c[1], '_attrs' => $attrs), 'children' => array());
    }
    return $nodes;
}

/**
 * The script of the help box, as the classic page's software_change_verified_*
 * and software_use_verified_address() work: the country lists its states,
 * the state its verified addresses, a picked address is shown, and the
 * button copies it into the widget's controls by name
 * (pg_sa_verified_fill_fields()), the country first with a change event so
 * the state script (pg_sa_state_script()) switches the state control.
 *
 * @param string $form_id   id of the widget's form
 * @param string $box_id    id of the help box, '' for the opened one
 *                          (pg_sa_part()): its pieces are looked for in the
 *                          whole form, and hidden inline as well, since a
 *                          layout class such as d-flex beats `hidden`
 * @param array  $states    list of [id, name, country code]
 * @param array  $addresses rows of _pg_sa_verified_addresses() with a `label`
 * @return string
 */
function pg_sa_verified_script($form_id, $box_id, $states, $addresses)
{
    $list = array();
    foreach ((array)$addresses as $a) {
        $row = array('id' => (string)$a['id'], 'label' => (string)$a['label'], 'state_id' => (string)$a['state_id']);
        foreach (array('company', 'address_1', 'address_2', 'city', 'state_code', 'zip_code', 'country_code', 'country_name') as $k) {
            $row[$k] = isset($a[$k]) ? (string)$a[$k] : '';
        }
        $list[] = $row;
    }
    $data = encode_json(array(
        'states'    => array_values((array)$states),
        'addresses' => $list,
        'fields'    => pg_sa_verified_fill_fields(),
        'words'     => array(
            'country' => lang('Sorry, we don\'t have any verified addresses for that Country.'),
            'state'   => lang('Sorry, we don\'t have any verified addresses for that State.'),
            'used'    => lang('The shipping address fields have been updated with') . ':',
        ),
    ));
    $data = str_replace('</', '<\/', $data);
    $open = ((string)$box_id === '');
    $show = $open
        ? 'var own={};function show(n,on){var e=q(n);if(!e)return;var y=e.style;if(!own[n])own[n]=[y.getPropertyValue("display"),y.getPropertyPriority("display")];'
            . 'e.hidden=!on;if(!on)y.setProperty("display","none","important");else if(own[n][0]!=="")y.setProperty("display",own[n][0],own[n][1]);else y.removeProperty("display");}'
        : 'function show(n,on){var e=q(n);if(e)e.hidden=!on;}';
    $said = $open ? 'show("message",true);' : 'msg.hidden=false;';
    return '<script>(function(){'
        . 'var f=document.getElementById(' . encode_json((string)$form_id) . '),b=' . ($open ? 'f' : 'document.getElementById(' . encode_json((string)$box_id) . ')') . ';'
        . 'if(!f||!b)return;var d=' . $data . ';'
        . 'function q(n){return b.querySelector("[data-pg-sa-v="+n+"]");}'
        . 'var cs=q("country"),ss=q("state"),as=q("address"),msg=q("message"),sum=q("summary");'
        . 'if(!cs||!ss||!as)return;'
        . $show
        . 'function say(t,bad){if(!msg)return;msg.textContent=t;msg.classList.toggle("text-danger",bad);' . $said . '}'
        . 'function fill(s,rows){s.innerHTML="";s.appendChild(new Option("",""));rows.forEach(function(r){s.appendChild(new Option(r[1],r[0]));});return rows.length>0;}'
        . 'function picked(){var v=as.value,hit=null;d.addresses.forEach(function(a){if(a.id===v)hit=a;});return hit;}'
        . 'function country(){["state-wrap","address-wrap","message","summary","button-wrap"].forEach(function(n){show(n,false);});'
        .   'if(cs.value==="")return;'
        .   'if(fill(ss,d.states.filter(function(s){return s[2]===cs.value;})))show("state-wrap",true);else say(d.words.country,true);}'
        . 'function state(){["address-wrap","message","summary","button-wrap"].forEach(function(n){show(n,false);});'
        .   'if(ss.value==="")return;var rows=[];'
        .   'd.addresses.forEach(function(a){if(a.state_id===ss.value)rows.push([a.id,a.label]);});'
        .   'if(fill(as,rows))show("address-wrap",true);else say(d.words.state,true);}'
        . 'function address(){["message","summary","button-wrap"].forEach(function(n){show(n,false);});'
        .   'var a=picked();if(!a||!sum)return;sum.textContent="";'
        .   'var lines=[];if(a.company!=="")lines.push(a.company);lines.push(a.address_1);if(a.address_2!=="")lines.push(a.address_2);'
        .   'lines.push(a.city+", "+a.state_code+" "+a.zip_code);lines.push(a.country_name);'
        .   'lines.forEach(function(t,i){if(i)sum.appendChild(document.createElement("br"));sum.appendChild(document.createTextNode(t));});'
        .   'show("summary",true);show("button-wrap",true);}'
        . 'function take(){var a=picked();if(!a)return;'
        .   'd.fields.forEach(function(n){var e=f.querySelector("[name=\""+n+"\"]");if(!e)return;'
        .     'e.value=n==="country"?a.country_code:(n==="state"?a.state_code:a[n]);'
        .     'if(n==="country")e.dispatchEvent(new Event("change",{bubbles:true}));});'
        .   'show("button-wrap",false);as.value="";say(d.words.used,false);}'
        . 'cs.addEventListener("change",country);ss.addEventListener("change",state);as.addEventListener("change",address);'
        . 'var u=q("use");if(u)u.addEventListener("click",take);country();'
        . '})();</script>';
}

// The verified shipping addresses, read as the classic page reads them
// (get_shipping_address_and_arrival.php): the state's code and its country,
// ordered by company, then address line 1. Each row gets the pick list's
// label: the company, else address line 1, then the city.
function _pg_sa_verified_addresses()
{
    $rows = (array)db_items(
        "SELECT
            verified_shipping_addresses.id,
            verified_shipping_addresses.company,
            verified_shipping_addresses.address_1,
            verified_shipping_addresses.address_2,
            verified_shipping_addresses.city,
            verified_shipping_addresses.state_id,
            states.code as state_code,
            verified_shipping_addresses.zip_code,
            countries.code as country_code,
            countries.name as country_name
        FROM verified_shipping_addresses
        LEFT JOIN states ON verified_shipping_addresses.state_id = states.id
        LEFT JOIN countries ON states.country_id = countries.id
        ORDER BY
            verified_shipping_addresses.company,
            verified_shipping_addresses.address_1");
    foreach ($rows as &$r) {
        $r['label'] = ((string)$r['company'] !== '' ? (string)$r['company'] : (string)$r['address_1']) . ', ' . (string)$r['city'];
        $r['country_name'] = pg_geo_country_label((string)$r['country_name'], (string)$r['country_code']);
    }
    unset($r);
    return $rows;
}

// The page's shipping_address_and_arrival_pages row, made when missing and
// brought in line with the widget's settings. Without $write nothing is
// written: the widget's settings are drawn over the stored row.
function _pg_sa_page_settings($page_id, $cfg, $write)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0) return array();
    $row = db_item("SELECT * FROM shipping_address_and_arrival_pages WHERE page_id = '" . $page_id . "'");
    if (!$write) return array_merge(is_array($row) ? $row : array(), pg_sa_page_row_changes(null, $cfg));
    if (!is_array($row)) {
        db("INSERT IGNORE INTO shipping_address_and_arrival_pages (page_id) VALUES ('" . $page_id . "')");
        $row = db_item("SELECT * FROM shipping_address_and_arrival_pages WHERE page_id = '" . $page_id . "'");
        if (!is_array($row)) return array();
        $changes = pg_sa_page_row_changes(null, $cfg);
    } else {
        $changes = pg_sa_page_row_changes($row, $cfg);
    }
    if ($changes) {
        $set = array();
        foreach ($changes as $col => $value) $set[] = $col . " = '" . (int)$value . "'";
        db("UPDATE shipping_address_and_arrival_pages SET " . implode(', ', $set) . " WHERE page_id = '" . $page_id . "'");
        $row = array_merge($row, $changes);
    }
    return $row;
}

// The arrival dates a visitor may request now, in the classic page's order:
// the window the handler accepts a posted id in.
function _pg_sa_arrival_dates()
{
    return (array)db_items(
        "SELECT id, name, description, default_selected, custom, custom_maximum_arrival_date
        FROM arrival_dates
        WHERE " . pg_arrival_dates_offered_sql(ECOMMERCE_END_OF_DAY_TIME) . "
        ORDER BY sort_order, arrival_date");
}

// The address the form starts with: what the visitor typed before a refused
// post, else the address book entry of the same name (a signed-in member,
// not a ghost; pg_checkout_saved_address()), else the recipient's stored
// address, an empty name filled from the account's contact
// (pg_checkout_account_name_read()); the default country when none. Also the arrival date chosen before, else the default one.
function _pg_sa_start_values($lf, $recipient, $ship_to_id, $arrival_dates)
{
    pg_widget_load('account');
    $values = array();
    if ($lf->field_in_session('first_name')) {
        foreach (pg_sa_address_fields() as $f) $values[$f] = (string)$lf->get_field_value($f);
        $values['arrival_date'] = (string)$lf->get_field_value('arrival_date');
        $values['custom_arrival_date'] = (string)$lf->get_field_value('custom_arrival_date_' . $values['arrival_date']);
        $values['shipping_same_as_billing'] = (string)$lf->get_field_value('shipping_same_as_billing');
        return $values;
    }
    $row = null;
    $ghost = !empty($_SESSION['software']['ghost']);
    $viewer = pg_preview_as_viewer();
    if ($viewer['signed_in'] && !$ghost && $recipient) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_sign_in.php');
        // The sample account of a Preview: its own saved recipients.
        $row = $viewer['sample'] ? pg_preview_as_sample_recipient($recipient['ship_to_name'])
            : pg_checkout_saved_address((int)$ship_to_id, (string)$recipient['ship_to_name'], (int)$viewer['id']);
    }
    if (!is_array($row)) $row = is_array($recipient) ? $recipient : array();
    if ($viewer['signed_in'] && !$ghost && $recipient) {
        $row = pg_checkout_account_name_read($row, (int)$ship_to_id, (string)$recipient['ship_to_name'], (int)$viewer['contact_id']);
    }
    foreach (pg_sa_address_fields() as $f) $values[$f] = isset($row[$f]) ? (string)$row[$f] : '';
    // The district is kept on the recipient only: the address book has none.
    if ($values['district'] === '' && is_array($recipient) && isset($recipient['district'])) $values['district'] = (string)$recipient['district'];
    if ($values['country'] === '') $values['country'] = _pg_acct_default_country();
    $values['arrival_date'] = '';
    $values['custom_arrival_date'] = '';
    $values['shipping_same_as_billing'] = '';
    if ($ship_to_id > 0) {
        $chosen = db_item(
            "SELECT arrival_dates.id, arrival_dates.custom, ship_tos.arrival_date
            FROM ship_tos
            LEFT JOIN arrival_dates ON arrival_dates.id = ship_tos.arrival_date_id
            WHERE ship_tos.id = '" . (int)$ship_to_id . "'");
        if (is_array($chosen) && $chosen['id']) {
            $values['arrival_date'] = (string)$chosen['id'];
            if ($chosen['custom']) $values['custom_arrival_date'] = (string)$chosen['arrival_date'];
        }
    }
    $chosen_id = $values['arrival_date'];
    $values['arrival_date'] = pg_sa_start_arrival_choice($chosen_id, $arrival_dates);
    if ($values['arrival_date'] !== $chosen_id) $values['custom_arrival_date'] = '';
    return $values;
}

/**
 * The arrival choice the form starts with: the recipient's stored one while
 * the list still offers it, else the list's default, else none. A stored
 * choice that has ended or been switched off has no radio to check.
 *
 * @param string $chosen_id     ship_tos.arrival_date_id, '' for none
 * @param array  $arrival_dates rows of _pg_sa_arrival_dates() (id, default_selected)
 * @return string
 */
function pg_sa_start_arrival_choice($chosen_id, $arrival_dates)
{
    $chosen_id = (string)$chosen_id;
    $default = '';
    foreach ((array)$arrival_dates as $d) {
        if ($chosen_id !== '' && (string)$d['id'] === $chosen_id) return $chosen_id;
        if ($default === '' && !empty($d['default_selected'])) $default = (string)$d['id'];
    }
    return $default;
}

// Put the stored answers of a custom shipping or billing form into the
// liveform, as the classic page does when it opens: one value, or the list
// of a field that holds several. $where picks this recipient's or this
// order's form_data rows.
function _pg_sa_prefill_custom_form($lf, $where)
{
    $by_field = array();
    foreach ((array)db_items(
        "SELECT form_data.form_field_id, form_data.data, form_fields.type
        FROM form_data
        LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
        WHERE " . $where . "
        ORDER BY form_data.id") as $r) {
        $by_field[(int)$r['form_field_id']]['type'] = (string)$r['type'];
        $by_field[(int)$r['form_field_id']]['data'][] = $r['data'];
    }
    foreach ($by_field as $field_id => $f) {
        $data = count($f['data']) > 1 ? $f['data'] : $f['data'][0];
        $lf->assign_field_value('field_' . $field_id, prepare_form_data_for_output($data, $f['type'], false));
    }
}

// Give an arrival date row's own controls their names: the custom date box
// (`custom_arrival_date`) becomes custom_arrival_date_<id>, the radio takes
// the date's id as its value.
function _pg_sa_name_arrival_row(&$tree, $date_id)
{
    if (!is_array($tree)) return;
    $own = _pg_member_control_name($tree);
    if ($own === 'custom_arrival_date') {
        _pg_member_set_attr($tree, 'name', 'custom_arrival_date_' . (int)$date_id);
    } elseif ($own === 'arrival_date') {
        _pg_member_set_attr($tree, 'value', (string)(int)$date_id);
    }
    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as &$c) _pg_sa_name_arrival_row($c, $date_id);
        unset($c);
    }
}

// Mark the two state controls (the text box and the pick list, both named
// $name: `state`, `billing_state` on the billing step) for the script, fill the pick list with the country's states and
// leave unnamed and hidden the one the country does not use, so the form
// posts the right one before the script runs. data-pg-sa-for keeps the
// name, which the unused control loses, so the script finds its own pair.
function _pg_sa_state_controls(&$tree, $value, $country_states, $name = 'state')
{
    $use_list = !empty($country_states);
    $chosen = pg_sa_state_pick((string)$value, (array)$country_states);
    $ids = array();
    $pair = false;
    $shown = array();
    _pg_member_edit_control($tree, $name, function (&$node) use ($value, $country_states, $use_list, $chosen, $name, &$ids, &$pair, &$shown) {
        $ids[] = _pg_sa_control_id($node);
        $is_list = strtolower((string)$node['props']['tag']) === 'select';
        _pg_member_set_attr($node, 'data-pg-sa-state', $is_list ? 'list' : 'text');
        _pg_member_set_attr($node, 'data-pg-sa-for', (string)$name);
        if ($is_list) {
            $kids = array(array('type' => 'semantic', 'props' => array('tag' => 'option', 'text' => '',
                '_attrs' => array(array('name' => 'value', 'value' => ''))), 'children' => array()));
            foreach ((array)$country_states as $s) {
                $attrs = array(array('name' => 'value', 'value' => (string)$s[0]));
                if ((string)$s[0] === $chosen) $attrs[] = array('name' => 'selected', 'value' => '');
                $kids[] = array('type' => 'semantic', 'props' => array('tag' => 'option', 'text' => (string)$s[1], '_attrs' => $attrs), 'children' => array());
            }
            $node['children'] = $kids;
        } elseif ((string)$value !== '') {
            _pg_member_set_attr($node, 'value', (string)$value);
        }
        if ($is_list && _pg_sa_style_hides($node)) {
            _pg_member_set_attr($node, 'data-pg-sa-pair', '');
            $pair = true;
        }
        $shown[_pg_sa_control_id($node)] = $is_list === $use_list;
        if ($is_list !== $use_list) {
            _pg_member_set_attr($node, 'name', '');
            _pg_member_set_attr($node, 'hidden', '');
            _pg_member_set_attr($node, 'required', null);
        } else {
            _pg_member_set_attr($node, 'hidden', null);
            // The handlers ask for a state only where the country has some.
            if (!$is_list) _pg_member_set_attr($node, 'required', null);
        }
    });
    if ($pair) _pg_sa_pair_show($tree, $shown);
    _pg_sa_label_star($tree, $ids, $use_list);
}

// Whether a node's inline style is the `display: none` a classic layout
// writes on the state pick list and its label.
function _pg_sa_style_hides($node)
{
    $attrs = _pg_cf_node_attrs($node);
    return preg_match('~^\s*display\s*:\s*none\s*;?\s*$~i', (string)($attrs['style'] ?? '')) === 1;
}

/**
 * Shows the state control in use with its label and hides the other, by the
 * inline style as the classic page's script does: a classic layout gives
 * each control a label of its own, and a theme's `display: block` shows a
 * box that is only marked hidden. pg_sa_state_script() goes on with it where
 * the list carries data-pg-sa-pair. Pure.
 *
 * @param array $tree
 * @param array $shown control id => whether it is the one in use
 */
function _pg_sa_pair_show(&$tree, array $shown)
{
    if (!is_array($tree)) return;
    $tag = strtolower((string)($tree['props']['tag'] ?? ''));
    $id = '';
    if ($tag === 'label') {
        $attrs = _pg_cf_node_attrs($tree);
        $id = (string)($attrs['for'] ?? '');
    } elseif ($tag === 'input' || $tag === 'select') {
        $id = (string)_pg_sa_control_id($tree);
    }
    if ($id !== '' && isset($shown[$id])) _pg_member_set_attr($tree, 'style', $shown[$id] ? null : 'display: none');
    if (empty($tree['children']) || !is_array($tree['children'])) return;
    foreach ($tree['children'] as &$c) _pg_sa_pair_show($c, $shown);
    unset($c);
}

/**
 * The zip code box as the address's country asks for it: where the country
 * asks for none ("Zip Code Required" off) the box is not required and its
 * label's star is hidden, so the page is right before pg_sa_state_script()
 * runs, and without it. Pure.
 *
 * @param array  $tree
 * @param bool   $asked whether the country the form starts with asks for one
 * @param string $name  the box's name ('zip_code', 'billing_zip_code')
 * @return bool whether the tree holds the box
 */
function _pg_sa_zip_control(&$tree, $asked, $name = 'zip_code')
{
    $ids = array();
    _pg_member_edit_control($tree, $name, function (&$node) use ($asked, &$ids) {
        $ids[] = _pg_sa_control_id($node);
        if (!$asked) _pg_member_set_attr($node, 'required', null);
    });
    if (!$ids) return false;
    _pg_sa_label_star($tree, $ids, $asked);
    return true;
}

/**
 * Mark the boxes of a designed address form its handler refuses when they are
 * empty (pg_member_mark_required()) and fit the state and the zip code to the
 * country the form starts with: their stars are drawn too, hidden where that
 * country asks for neither, so pg_sa_state_script() shows them when another
 * one is picked. Without a country box the handlers ask for neither.
 *
 * @param array    $tree
 * @param string   $prefix the controls' name prefix ('billing_' or '')
 * @param array    $values control name => value; the country and the state are read
 * @param array    $states country code => list of [code, name]
 * @param array    $zip    country codes that require a zip code
 * @param string[] $more   the form's other controls refused empty, full names
 * @param array    $labels token => text of the labels bound to one
 * @return void
 */
function pg_sa_mark_required(&$tree, $prefix, $values, $states, $zip, array $more = array(), array $labels = array())
{
    $country = (string)$values[$prefix . 'country'];
    $names = array('first_name', 'last_name', 'address_1', 'city', 'country');
    if (in_array($prefix . 'country', array_column(_pg_member_controls($tree), 'name'), true)) {
        $names[] = 'state';
        $names[] = 'zip_code';
    }
    foreach ($names as $name) $more[] = $prefix . $name;
    pg_member_mark_required($tree, $more, $labels);
    _pg_sa_state_controls($tree, $values[$prefix . 'state'], isset($states[$country]) ? $states[$country] : array(), $prefix . 'state');
    _pg_sa_zip_control($tree, in_array($country, $zip, true), $prefix . 'zip_code');
}

// The id a control is drawn with, '' without one.
function _pg_sa_control_id($node)
{
    if (!empty($node['props']['id'])) return (string)$node['props']['id'];
    $attrs = _pg_cf_node_attrs($node);
    return isset($attrs['id']) ? (string)$attrs['id'] : '';
}

// Show or hide the star of the labels that point at a control of $ids, as
// pg_sa_state_script()'s star() does: a <span> in the label that holds the
// star alone. A star written into the label's own words is left as it is.
function _pg_sa_label_star(&$tree, array $ids, $on, $in_label = false)
{
    if (!is_array($tree)) return;
    $tag = strtolower((string)($tree['props']['tag'] ?? ''));
    if ($tag === 'label') {
        $attrs = _pg_cf_node_attrs($tree);
        $in_label = isset($attrs['for']) && (string)$attrs['for'] !== '' && in_array((string)$attrs['for'], $ids, true);
    } elseif ($in_label && $tag === 'span' && empty($tree['children']) && trim((string)($tree['props']['text'] ?? '')) === '*') {
        _pg_member_set_attr($tree, 'hidden', $on ? null : '');
    }
    if (empty($tree['children']) || !is_array($tree['children'])) return;
    foreach ($tree['children'] as &$c) _pg_sa_label_star($c, $ids, $on, $in_label);
    unset($c);
}

/**
 * The state code the pick list chooses for a stored value: the code itself,
 * else the code of a state whose name matches (case and outer spacing
 * ignored; either name of a state named in two scripts), so a state typed into the text box before the form had a list
 * ("İstanbul") is still chosen; '' when none matches.
 *
 * @param string $value          the stored or posted state
 * @param array  $country_states list of [code, name]
 * @return string
 */
function pg_sa_state_pick($value, $country_states)
{
    $value = trim((string)$value);
    if ($value === '') return '';
    foreach ((array)$country_states as $s) {
        if ((string)$s[0] === $value) return (string)$s[0];
    }
    foreach ((array)$country_states as $s) {
        if (pg_state_name_is($s[1], $value)) return (string)$s[0];
    }
    return '';
}

/**
 * Gives a saved tree whose state is only a text box (account profile and
 * address book designed before they had the pick list) the pick list the
 * starters now draw: a hidden <select> of the same name right after the
 * text box, its id the box's with `_list`, so _pg_sa_state_controls() and
 * the state script (pg_sa_state_script()) can switch between them. A tree
 * that already has a pick list of that name, or no text box, is left as it is.
 *
 * @param array  $tree
 * @param string $name the state control's name (`state`, `business_state`)
 * @return bool whether the pick list was added
 */
function pg_sa_state_list_fit(&$tree, $name)
{
    $has_list = false;
    $has_text = false;
    $scan = function ($node) use (&$scan, $name, &$has_list, &$has_text) {
        if (!is_array($node)) return;
        if (_pg_member_control_name($node) === $name) {
            $tag = strtolower((string)$node['props']['tag']);
            if ($tag === 'select') $has_list = true;
            elseif ($tag === 'input') $has_text = true;
        }
        if (!empty($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $c) $scan($c);
        }
    };
    $scan($tree);
    if ($has_list || !$has_text) return false;
    return _pg_sa_state_list_insert($tree, $name);
}

// Insert the pick list after the first text box named $name (pg_sa_state_list_fit()).
function _pg_sa_state_list_insert(&$node, $name)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) return false;
    foreach ($node['children'] as $i => $child) {
        if (_pg_member_control_name($child) === $name && strtolower((string)$child['props']['tag']) === 'input') {
            $props = array('tag' => 'select', 'cssClass' => 'form-select',
                '_attrs' => array(array('name' => 'name', 'value' => $name), array('name' => 'hidden', 'value' => '')));
            if (!empty($child['props']['id'])) $props['id'] = (string)$child['props']['id'] . '_list';
            $list = array('type' => 'semantic', 'props' => $props, 'children' => array());
            array_splice($node['children'], $i + 1, 0, array($list));
            return true;
        }
    }
    foreach ($node['children'] as &$c) {
        if (_pg_sa_state_list_insert($c, $name)) return true;
    }
    unset($c);
    return false;
}

// ============================================================================
// shipping_address_and_arrival
// ============================================================================

// Render a 'shipping_address_and_arrival' system widget.
//
// Controls by name (the classic page's): salutation and country are <select>s
// the server fills; state is a text box and a pick list (both named state:
// the country decides which posts); address_type radios (residential /
// business), dropped unless the page asks for the address type, then
// required; shipping_same_as_billing, dropped when it is not offered.
// loop_area: one row per arrival date that can be requested: a radio named
// arrival_date (its value set per row) and, for a date with a custom day, a
// date box named custom_arrival_date (renamed per row; dropped otherwise).
// Row tokens: ^^__arrival_date_id^^, ^^__arrival_date_name^^,
// ^^__arrival_date_description^^ (the operator's HTML). Row flags:
// arrival_is_custom, arrival_is_standard (its opposite).
// Tokens: ^^__recipient_name^^ (ship-to name), ^^__address_type_url^^ (the
// address type help page; a link bound to it drops when there is none),
// ^^__custom_form_title^^, ^^__cart_url^^.
// Sections: custom_shipping_form (the page's custom shipping form fields),
// verified_addresses (the verified shipping address help box, with its
// script; shown by has_verified_addresses). Opened into elements
// (pg_sa_part()), the box is prepared by pg_sa_verified_open().
// Flags: pg_sa_flags(). Errors: liveform 'shipping_address_and_arrival'.
// cfg: next_page_id, address_type (bool), address_type_page_id.
function _render_system_widget_shipping_address_and_arrival($tree_json, $widget_id, $cfg = array(), $mode = 'preview')
{
    pg_widget_load('account');
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();
    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return '';
    if (!defined('ECOMMERCE') || ECOMMERCE !== true) return '';
    // The form is the visitor's own order.
    if (function_exists('pg_page_cache_personal')) pg_page_cache_personal('checkout');

    $page_id  = _pg_sa_page_id();
    $settings = _pg_sa_page_settings($page_id, $cfg, pg_preview_as_page_row_write($mode));
    if ($page_id > 0 && $mode !== 'background') {
        // The billing step comes back here when the visitor goes back.
        $_SESSION['ecommerce']['shipping_address_and_arrival_page_id'] = $page_id;
    }

    // The recipient, refused as the classic page refuses it. A refusal in
    // the editor or a background render draws the widget's own state.
    $ship_to_id = (isset($_GET['ship_to_id']) && is_scalar($_GET['ship_to_id']) && ctype_digit((string)$_GET['ship_to_id']))
        ? (int)$_GET['ship_to_id'] : 0;
    if (($_GET['from'] ?? '') === 'control_panel') $ship_to_id = 0;
    $recipient = null;
    if ($ship_to_id > 0) {
        $recipient = db_item(
            "SELECT ship_tos.*, orders.status AS order_status
            FROM ship_tos
            LEFT JOIN orders ON ship_tos.order_id = orders.id
            WHERE ship_tos.id = '" . $ship_to_id . "'");
        $problem = pg_sa_recipient_problem(is_array($recipient) ? $recipient : null, $_SESSION['ecommerce']['order_id'] ?? '');
        if ($problem !== '') {
            if ($mode !== 'edit' && $mode !== 'background') output_error(pg_sa_recipient_problem_message($problem));
            $recipient = null;
        }
    } else {
        // A page converted from the classic step says what that step said.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/converted_page.php');
        $converted_answer = pg_converted_shipping_answer('shipping_address_and_arrival', $mode);
        if ($converted_answer !== null) return $converted_answer;
    }
    // The editor's Preview draws the empty form, so its layout can be seen.
    $has_recipient = is_array($recipient) || $mode === 'edit';
    $multi = defined('ECOMMERCE_RECIPIENT_MODE') && ECOMMERCE_RECIPIENT_MODE === 'multi-recipient';

    $arrival_dates = $has_recipient ? _pg_sa_arrival_dates() : array();
    $verified = $has_recipient ? _pg_sa_verified_addresses() : array();
    $custom_form = $has_recipient && !empty($settings['form']);
    $type_on = !empty($settings['address_type']);

    $lf = new liveform('shipping_address_and_arrival');
    // The Preview's case "Error": as after a submission with a required
    // field left empty.
    pg_preview_as_form_error($lf, 'shipping_address_and_arrival');
    // Staff are told when the handler will find no shipping method page.
    if ($mode !== 'background') {
        $next_warning = pg_checkout_next_page_staff_warning(pg_checkout_next_page_id('shipping_address_and_arrival', $page_id, isset($settings['next_page_id']) ? (int)$settings['next_page_id'] : 0));
        if ($next_warning !== '') $lf->add_warning($next_warning);
    }
    if ($custom_form && $ship_to_id > 0 && !$lf->field_in_session('first_name')) {
        _pg_sa_prefill_custom_form($lf, "form_data.ship_to_id = '" . $ship_to_id . "'");
    }
    $values = $has_recipient ? _pg_sa_start_values($lf, $recipient, $ship_to_id, $arrival_dates) : array();

    // The billing box, offered as the classic page offers it.
    $same_as_billing = false;
    if (is_array($recipient)) {
        $order_id = (int)$recipient['order_id'];
        $names = array();
        foreach ((array)db_items("SELECT ship_to_name FROM ship_tos WHERE order_id = '" . $order_id . "'") as $r) $names[] = (string)$r['ship_to_name'];
        $has_billing = (bool)db_value(
            "SELECT id FROM orders WHERE id = '" . $order_id . "' AND (billing_salutation != '' OR billing_first_name != ''
                OR billing_last_name != '' OR billing_company != '' OR billing_address_1 != '' OR billing_address_2 != ''
                OR billing_city != '' OR billing_state != '' OR billing_zip_code != '' OR billing_country != ''
                OR billing_phone_number != '')");
        $same_as_billing = pg_sa_offers_same_as_billing($multi, $names, (string)$recipient['ship_to_name'], $has_billing);
    } elseif ($mode === 'edit') {
        $same_as_billing = true;
    }

    // Links first, so a wrapper whose controls and link both go is left
    // empty and goes with them.
    $type_url = '';
    if ($type_on && !empty($settings['address_type_page_id'])) $type_url = _pg_member_page_url($settings['address_type_page_id']);
    $cart_url = pg_sw_cart_url();
    _pg_member_drop_empty_links($tree, array('__address_type_url' => $type_url, '__cart_url' => $cart_url));

    // An arrival date row's own flag is decided per row, below.
    $sa_flags = pg_sa_flags($has_recipient, $multi, count($arrival_dates) > 0, $custom_form, count($verified) > 0, $type_on, $same_as_billing);
    _eo_apply_visibility_bindings($tree, $sa_flags + array('arrival_is_custom' => true, 'arrival_is_standard' => true));

    // The optional district box: a layout designed before it gets one after
    // City, none while ship_tos.district is missing.
    $district_ready = pg_ship_to_district_ready();
    $named = function ($name) {
        return function ($node) use ($name) { return _pg_member_control_name($node) === $name; };
    };
    pg_ship_to_district_tree_fit($tree, $named('city'), $named('district'), pg_sa_district_node('pg-sa-district-w' . $widget_id), $district_ready);

    $states = array();
    $verified_states = array();
    $zip = array();
    $countries = array();
    if ($has_recipient) {
        foreach (pg_state_rows() as $s) {
            $states[(string)$s['country_code']][] = array((string)$s['code'], (string)$s['name']);
            $verified_states[] = array((string)$s['id'], (string)$s['name'], (string)$s['country_code']);
        }
        $countries = _pg_acct_country_options();
        foreach ((array)db_items("SELECT code FROM countries WHERE zip_code_required = 1") as $c) $zip[] = (string)$c['code'];

        pg_sa_address_labels($tree, '', $values['country']);
        pg_address_phone_errors_tree_mark($tree, $lf);
        $fill = $values;
        foreach (array('state', 'address_type', 'arrival_date', 'custom_arrival_date', 'shipping_same_as_billing') as $k) unset($fill[$k]);
        _pg_acct_fill_values($tree, $fill, array(
            'salutation' => _pg_acct_pairs(get_salutation_options()),
            'country'    => $countries,
        ));
        if ($district_ready) {
            $district_asks = pg_ship_to_district_method_asks(is_array($recipient) ? (int)$recipient['shipping_method_id'] : 0);
            pg_ship_to_district_tree_mark($tree, $named('district'), 'country', pg_ship_to_district_tr_codes(), $district_asks);
        }
        if ($type_on) {
            _pg_acct_check_value($tree, 'address_type', $values['address_type']);
            _pg_member_edit_control($tree, 'address_type', function (&$node) { _pg_member_set_attr($node, 'required', ''); });
        } else {
            _pg_member_drop_control($tree, 'address_type');
        }
        if ($same_as_billing) _pg_member_fill_control($tree, 'shipping_same_as_billing', '1', $values['shipping_same_as_billing'] === '1');
        else                  _pg_member_drop_control($tree, 'shipping_same_as_billing');
    }

    // The custom shipping form: the classic page's rows, its own markup.
    $scripts = '';
    $sections = array('custom_shipping_form' => '', 'verified_addresses' => '');
    $verified_id = 'pg-sa-verified-w' . $widget_id;
    $verified_open = pg_sa_verified_open($tree, $verified_id, $countries, _pg_acct_default_country(), count($verified) > 0);
    if ($verified && !$verified_open) $sections['verified_addresses'] = pg_sa_verified_box_html($verified_id, $countries, _pg_acct_default_country());
    if ($custom_form) {
        $info = get_form_info($page_id, 0, 0, 0, (string)$settings['form_label_column_width'], false, $lf, 'frontend', false, 'desktop', 0);
        if (trim((string)$info['content']) !== '') {
            $sections['custom_shipping_form'] = '<table class="custom_shipping_form">' . $info['content'] . '</table>';
        }
        if (!empty($info['wysiwyg_fields'])) $scripts .= get_wysiwyg_editor_code($info['wysiwyg_fields']);
    }
    pg_cf_apply_section_bindings($tree, $sections);
    pg_cf_link_labels($tree);
    // What shipping_address_and_arrival.php refuses empty.
    if ($has_recipient) pg_sa_mark_required($tree, '', $values, $states, $zip);
    _pg_inject_messages_node($tree, 'shipping_address_and_arrival');

    $split = _split_widget_tree($tree);
    $rows = '';
    if ($split['loop_children'] !== null && $arrival_dates) {
        $row_tree = array('type' => 'root', 'props' => array(), 'children' => $split['loop_children']);
        foreach ($arrival_dates as $d) {
            $did = (int)$d['id'];
            $t = $row_tree;
            _eo_apply_visibility_bindings($t, array('arrival_is_custom' => (bool)$d['custom'], 'arrival_is_standard' => !$d['custom']));
            _pg_sa_name_arrival_row($t, $did);
            _pg_acct_check_value($t, 'arrival_date', $values['arrival_date']);
            if ($d['custom']) {
                $day = ($values['arrival_date'] === (string)$did) ? pg_sa_date_input_value($values['custom_arrival_date']) : '';
                $bounds = pg_sa_custom_day_bounds((string)$d['custom_maximum_arrival_date'], date('Y-m-d'));
                // A day that has passed is not filled back: below the box's
                // first day it would stop the form's submit with no choice of
                // its own picked.
                if ($day !== '' && isset($bounds['min']) && $day < $bounds['min']) $day = '';
                _pg_member_fill_control($t, 'custom_arrival_date_' . $did, $day);
                _pg_member_edit_control($t, 'custom_arrival_date_' . $did, function (&$node) use ($bounds) {
                    foreach ($bounds as $attr => $v) _pg_member_set_attr($node, $attr, $v);
                });
            } else {
                _pg_member_drop_control($t, 'custom_arrival_date_' . $did);
            }
            $html = '';
            foreach ($t['children'] as $child) $html .= _render_tree_node($child, 0, 0);
            $html = _pg_sw_fill_tokens($html, array(
                '__arrival_date_id'          => (string)$did,
                '__arrival_date_name'        => h((string)$d['name']),
                '__arrival_date_description' => (string)$d['description'],
            ));
            $rows .= pg_sw_uniquify_row_ids(pg_sw_sweep_tokens($html), $widget_id, $did);
        }
    }
    $rendered = str_replace('<!--pg-loop-slot-->', $rows, trim(_render_tree_node($split['static_tree'], 0, 0)));
    $lf->remove();

    $tokens = array(
        '__recipient_name'    => h(is_array($recipient) ? (string)$recipient['ship_to_name'] : ''),
        '__address_type_url'  => h($type_url),
        '__custom_form_title' => h(isset($settings['form_name']) ? (string)$settings['form_name'] : ''),
        '__cart_url'          => h($cart_url),
    );
    if (!$has_recipient) return _pg_member_apply_tokens($rendered, $tokens);

    $form_id = 'pg-sa-form-w' . $widget_id;
    $folder_id = $page_id > 0 ? (int)db_value("SELECT page_folder FROM page WHERE page_id = '" . (int)$page_id . "'") : 0;
    $scripts .= pg_sa_state_script($form_id, $states, $zip);
    $scripts .= pg_ship_to_district_script();
    if ($verified) $scripts .= pg_sa_verified_script($form_id, $verified_open ? '' : $verified_id, $verified_states, $verified);
    $rendered = _pg_member_form_wrap($rendered . $scripts, _pg_acct_software_path() . '/shipping_address_and_arrival.php', array(
        'page_id'    => $page_id,
        'ship_to_id' => $ship_to_id,
        'folder_id'  => $folder_id,
    ), 'pg-shipping-address-form');
    $rendered = preg_replace('/^<form /', '<form id="' . h($form_id) . '" ', $rendered, 1);

    return _pg_member_apply_tokens($rendered, $tokens);
}
