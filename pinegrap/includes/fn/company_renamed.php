<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A company that changes its name, address or e-mail address in Site Settings
 * > General. What the software itself wrote with the old ones and has yet to
 * use follows; the old details are kept for the documents issued with them;
 * where people wrote the old name is counted, for the screen to say.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_address_move.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_recipients.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

/**
 * The fields of the Organization card a document's seller is printed from.
 * Pure.
 *
 * @return string[]
 */
function pg_company_seller_fields()
{
    return array('organization_name', 'organization_address_1', 'organization_address_2', 'organization_city', 'organization_state',
        'organization_zip_code', 'organization_country', 'organization_phone', 'organization_logo', 'erp_seller_vkn', 'erp_seller_tax_office');
}

/**
 * The company's details as they are stored now. Read from the database, not
 * from the constants: one request may change them twice.
 *
 * @return array field => value; '' for a column the site does not have yet
 */
function pg_company_identity()
{
    $row = db_item('SELECT * FROM config LIMIT 1');
    $identity = array();

    foreach (array_merge(pg_company_seller_fields(), array('email_address')) as $field) {
        $identity[$field] = is_array($row) ? (string) ($row[$field] ?? '') : '';
    }

    // The one detail that is no column of config.
    $identity['organization_phone'] = pg_organization_phone(true);

    return $identity;
}

/**
 * An identity shaped as the mail footers read it (pg_mail_organization()).
 * Pure.
 *
 * @param array $identity
 * @return array
 */
function pg_company_mail_organization($identity)
{
    $organization = array();

    foreach (array('name', 'address_1', 'address_2', 'city', 'state', 'zip_code', 'country') as $part) {
        $organization[$part] = (string) ($identity['organization_' . $part] ?? '');
    }

    return $organization;
}

/**
 * A campaign's stored body with the organization's line in its footer turned
 * into the new one: the line of the fixed footer, and the address element of
 * an e-mail design. Only a line that is exactly the old one changes, in the
 * order of the company's country or in the software's own, which every footer
 * had before; what people wrote stays. Pure.
 *
 * @param string $body
 * @param array  $old  pg_company_identity()
 * @param array  $new
 * @return string
 */
function pg_company_renamed_body($body, $old, $new)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_designs.php');

    $old = pg_company_mail_organization($old);
    $new = pg_company_mail_organization($new);
    $plain = function ($text) {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode((string) $text, ENT_QUOTES, 'UTF-8')));
    };
    $old_lines = array($plain(h(implode(' ', $old))), $plain(pg_mail_organization_html($old)));
    $old_addresses = array($plain(h(pg_mail_footer_address($old))), $plain(h(pg_mail_footer_address($old, false))));

    if ($old_lines[0] === '') {
        return $body;
    }

    $new_line = pg_mail_organization_html($new);

    // The fixed footer holds no other div.
    $changed = preg_replace_callback('#(<div class="software_email_footer"[^>]*>)(.*?)(</div>)#is', function ($footer) use ($plain, $old_lines, $new_line) {
        $inside = preg_replace_callback('#(^|>)([^<]+)(?=<|$)#', function ($text) use ($plain, $old_lines, $new_line) {
            return in_array($plain($text[2]), $old_lines, true) ? $text[1] . "\n" . $new_line : $text[0];
        }, $footer[2]);

        return ($inside === null) ? $footer[0] : $footer[1] . $inside . $footer[3];
    }, (string) $body);

    // A text PCRE gives up on stays as it was.
    $body = ($changed === null) ? (string) $body : $changed;

    $changed = preg_replace_callback('#(<[a-z][^>]*\sdata-pg-mail-address\b[^>]*>)([^<]+)(?=<)#i', function ($element) use ($plain, $old_addresses, $new) {
        return in_array($plain($element[2]), $old_addresses, true) ? $element[1] . h(pg_mail_footer_address($new)) : $element[0];
    }, $body);

    return ($changed === null) ? $body : $changed;
}

/**
 * Carries the new details into what the software stored to use later: the
 * sender name and the footer of the campaigns not sent yet, the sender
 * address of a gift card's e-mail, which the software fills in itself, the
 * sender name of the campaign profiles and the product feeds' seller name,
 * which the forms offer filled in. A sent campaign is the record of what was
 * mailed and stays.
 *
 * @param array $old  pg_company_identity()
 * @param array $new
 * @return array campaigns, profiles (rows changed), feeds (bool)
 */
function pg_company_renamed_stored($old, $new)
{
    $done = array('campaigns' => 0, 'profiles' => 0, 'feeds' => false);
    $renamed = ($old['organization_name'] !== '') && ($new['organization_name'] !== '') && ($old['organization_name'] !== $new['organization_name']);
    $address = ($old['email_address'] !== '') && ($new['email_address'] !== '') && ($old['email_address'] !== $new['email_address']);
    // from_name holds 100 characters: a longer name was stored cut.
    $old_name = mb_substr($old['organization_name'], 0, 100);
    $new_name = mb_substr($new['organization_name'], 0, 100);
    $ids = db_q("SELECT id FROM email_campaigns WHERE status <> 'complete'");

    // One body at a time: a long list of campaigns is not held in memory.
    while ($ids && ($row = mysqli_fetch_assoc($ids))) {
        $found = db_q('SELECT from_name, from_email_address, action, format, body FROM email_campaigns WHERE id = ?', array((int) $row['id']));
        $campaign = $found ? mysqli_fetch_assoc($found) : null;

        if (!is_array($campaign)) {
            continue;
        }

        $name = ($renamed && ($campaign['from_name'] === $old_name)) ? $new_name : $campaign['from_name'];
        $from = ($address && ($campaign['action'] === 'gift_card_ordered') && ($campaign['from_email_address'] === $old['email_address']))
            ? $new['email_address'] : $campaign['from_email_address'];
        $body = ($campaign['format'] === 'html') ? pg_company_renamed_body($campaign['body'], $old, $new) : $campaign['body'];

        if ((($name !== $campaign['from_name']) || ($from !== $campaign['from_email_address']) || ($body !== $campaign['body']))
            && db_q("UPDATE email_campaigns SET from_name = ?, from_email_address = ?, body = ? WHERE (id = ?) AND (status <> 'complete')",
                array($name, $from, $body, (int) $row['id']))) {
            $done['campaigns']++;
        }
    }

    if ($renamed) {
        if (db_q('UPDATE email_campaign_profiles SET from_name = ? WHERE BINARY from_name = ?', array($new_name, $old_name))) {
            $done['profiles'] = max(0, (int) mysqli_affected_rows(db::$con));
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_feeds.php');
        $feeds = pg_product_feed_settings_parse((string) db_value('SELECT product_feeds FROM config'));

        if ($feeds['seller_name'] === trim($old['organization_name'])) {
            $feeds['seller_name'] = $new['organization_name'];
            $done['feeds'] = pg_product_feed_settings_save($feeds);
        }
    }

    return $done;
}

/**
 * The kept details with one more set, the one in force until a moment. The
 * oldest go when the row would not hold them all. Pure.
 *
 * @param string $json   what is kept
 * @param array  $old    pg_company_identity()
 * @param int    $until  when the details changed
 * @return string
 */
function pg_company_history_add($json, $old, $until)
{
    $history = json_decode((string) $json, true);
    $history = is_array($history) ? array_values($history) : array();
    $entry = array('until' => (int) $until);

    foreach (pg_company_seller_fields() as $field) {
        $entry[$field] = (string) ($old[$field] ?? '');
    }

    $history[] = $entry;

    do {
        $text = (string) json_encode($history, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } while ((strlen($text) > 65535) && (array_shift($history) !== null));

    return $text;
}

/**
 * The details in force at a moment. Pure.
 *
 * @param string $json  what is kept
 * @param int    $time
 * @return array|null  null when they are today's, or the moment is not known
 */
function pg_company_history_at($json, $time)
{
    $history = ((int) $time > 0) ? json_decode((string) $json, true) : null;

    foreach (is_array($history) ? $history : array() as $entry) {
        if (is_array($entry) && ((int) $time < (int) ($entry['until'] ?? 0))) {
            return $entry + array_fill_keys(pg_company_seller_fields(), '');
        }
    }

    return null;
}

/**
 * The company's name in force at a moment, for a paper drawn again that has a
 * day of its own. Pure.
 *
 * @param string $json   what is kept
 * @param int    $time
 * @param string $today  the name of today, also given when the older one is not known
 * @return string
 */
function pg_company_name_then($json, $time, $today)
{
    $company = pg_company_history_at($json, $time);
    $name = ($company === null) ? '' : trim((string) $company['organization_name']);

    return ($name !== '') ? $name : (string) $today;
}

/**
 * The last second of a day by the site's clock. A paper that names only its
 * day carries the company's details as they stood when that day ended.
 *
 * @param string $day  YYYY-MM-DD
 * @return int  0 for no day
 */
function pg_company_day_end($day)
{
    return preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) $day) ? (int) strtotime($day . ' 23:59:59') : 0;
}

/**
 * The company's name in force at a moment, from what this site keeps.
 *
 * @param int $time
 * @return string
 */
function pg_company_name_at($time)
{
    return pg_company_name_then(pg_config_text('company_history'), $time, defined('ORGANIZATION_NAME') ? (string) ORGANIZATION_NAME : '');
}

/**
 * A company's details as a paper draws them. The address goes by the keys of
 * pg_organization_address(), so what draws that one draws this one. Pure.
 *
 * @param array $company  pg_company_seller_fields() => value
 * @return array name, address_1, address_2, city, state, zip_code, country,
 *               phone, tax_number, tax_office, logo; '' for what it does not have
 */
function pg_company_paper($company)
{
    $paper = array();

    foreach (array('name' => 'organization_name', 'address_1' => 'organization_address_1', 'address_2' => 'organization_address_2', 'city' => 'organization_city',
        'state' => 'organization_state', 'zip_code' => 'organization_zip_code', 'country' => 'organization_country', 'phone' => 'organization_phone', 'tax_number' => 'erp_seller_vkn',
        'tax_office' => 'erp_seller_tax_office', 'logo' => 'organization_logo') as $key => $field) {
        $paper[$key] = trim((string) ($company[$field] ?? ''));
    }

    return $paper;
}

/**
 * The company in force at a moment, when its details changed since. A field
 * it did not have then is empty, never today's.
 *
 * @param int $time
 * @return array|null  pg_company_paper(); null when it is today's
 */
function pg_company_kept_at($time)
{
    $company = pg_company_history_at(pg_config_text('company_history'), $time);

    return ($company === null) ? null : pg_company_paper($company);
}

/**
 * The company in force at a moment: what a paper of that day names when it is
 * printed again.
 *
 * @param int $time  0 for today's
 * @return array  pg_company_paper()
 */
function pg_company_at($time)
{
    $kept = pg_company_kept_at($time);

    if ($kept !== null) {
        return $kept;
    }

    $today = array();

    foreach (pg_company_seller_fields() as $field) {
        $today[$field] = defined(strtoupper($field)) ? constant(strtoupper($field)) : '';
    }

    $today['organization_phone'] = pg_organization_phone();

    return pg_company_paper($today);
}

/**
 * The moment whose company the paper of a sent parcel names: the end of the
 * day the goods of its address left. Asked for only where a change is kept.
 *
 * @param int $order_id
 * @param int $ship_to_id
 * @return int  0 when nothing is kept or no day is known
 */
function pg_company_shipped_moment($order_id, $ship_to_id)
{
    if (pg_config_text('company_history') === '') {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    return max(0, pg_company_day_end(erp_order_shipment_read((int) $order_id, (int) $ship_to_id)['shipment_date']));
}

/**
 * The old texts worth looking for after a change: the name, the first address
 * line, the tax number and the e-mail address, each only when it changed and
 * is long enough not to be found in every word. The tax office is left out:
 * it is often the name of a district, found in every address there. Pure.
 *
 * @param array $old
 * @param array $new
 * @return string[]
 */
function pg_company_renamed_values($old, $new)
{
    $values = array();

    foreach (array('organization_name', 'organization_address_1', 'erp_seller_vkn', 'email_address') as $field) {
        $value = trim((string) ($old[$field] ?? ''));

        if (($value !== trim((string) ($new[$field] ?? ''))) && (mb_strlen($value) >= 3)) {
            $values[] = $value;
        }
    }

    return $values;
}

/**
 * The condition that finds an old text in a column, as typed, as HTML writes
 * it, as a design's JSON writes it and as a JSON that keeps other letters as
 * codes does. When the new text holds the old one
 * ("Acme" to "Acme Group"), a place already changed does not count. Pure.
 *
 * @param string[] $columns
 * @param string   $old
 * @param string   $new  '' when there is none
 * @return array the condition, its values
 */
function pg_company_renamed_where($columns, $old, $new)
{
    $forms = function ($text) {
        return array_values(array_unique(array($text, h($text), str_replace("'", '&#39;', htmlspecialchars($text, ENT_COMPAT, 'UTF-8')),
            htmlspecialchars($text, ENT_COMPAT, 'UTF-8'), substr((string) json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, -1),
            substr((string) json_encode($text), 1, -1))));
    };
    $longer = ($new !== '') && (strpos($new, $old) !== false);
    $parts = array();
    $values = array();

    foreach ($columns as $column) {
        $read = $column;
        $taken = array();

        foreach ($longer ? $forms($new) : array() as $form) {
            $read = 'REPLACE(' . $read . ', ?, \'\')';
            $taken[] = $form;
        }

        foreach ($forms($old) as $form) {
            $parts[] = '(' . $read . ' LIKE BINARY ?)';
            $values = array_merge($values, $taken, array('%' . addcslashes($form, '\\%_') . '%'));
        }
    }

    return array(implode(' OR ', $parts), $values);
}

/**
 * Where people write the company's name and address, and the label each place
 * has in the panel: Find & Replace's own places as pg_address_move_places()
 * reads them, then those opened one by one. What is in the Recycle Bin is
 * left out.
 *
 * @return array of array(tables, condition, columns, label, group)
 */
function pg_company_renamed_places()
{
    $page_live = '1' . pg_pages_bin_sql(pg_recycle_bin_folder_ids(), false);
    $receipt = array('offline_payment_label', 'order_receipt_email_subject', 'order_receipt_email_header', 'order_receipt_email_footer');
    $places = array();

    foreach (pg_address_move_places() as $place) {
        if ($place[4] === 'replace') {
            $places[] = $place;
        }
    }

    // The recipients no other place below holds: a product's hidden copies
    // and the address a choice of a form field sends to.
    foreach (pg_mail_recipient_places() as list($tables, $live, $columns, $label, $listed)) {
        if (!$listed) {
            $places[] = array($tables, $live, $columns, $label, 'open');
        }
    }

    return array_merge($places, array(
        array('page', $page_live, array('page_tree_json', 'page_title', 'page_meta_description', 'page_meta_tags', 'custom_jsonld', 'comments_label', 'comments_message',
            'comments_disallow_new_comment_message', 'comments_administrator_email_subject', 'comments_submitter_email_subject', 'comments_watcher_email_subject', 'comments_administrator_email_to_email_address'), lang('Pages'), 'open'),
        array('style', pg_tree_search_design_where(pg_pages_bin_sql(pg_recycle_bin_folder_ids(), false)), array('style_tree_json'), lang('Visual Designs'), 'open'),
        array('shared_components', '1', array('tree_json'), lang('Shared Components'), 'open'),
        array('auto_dialogs', '1', array('content'), lang('Auto Dialogs'), 'open'),
        array('custom_form_pages INNER JOIN page ON custom_form_pages.page_id = page.page_id', $page_live, array('submitter_email_from_email_address', 'submitter_email_subject', 'submitter_email_body',
            'administrator_email_to_email_address', 'administrator_email_bcc_email_address', 'administrator_email_subject', 'administrator_email_body', 'confirmation_message', 'return_message'), lang('Custom Forms'), 'open'),
        array('form_fields INNER JOIN page ON form_fields.page_id = page.page_id', $page_live, array('form_fields.label', 'form_fields.information'), lang('Form Fields'), 'open'),
        array('form_field_options INNER JOIN page ON form_field_options.page_id = page.page_id', $page_live, array('form_field_options.label'), lang('Form Fields'), 'open'),
        array('order_preview_pages INNER JOIN page ON order_preview_pages.page_id = page.page_id', $page_live, $receipt, lang('Order Preview'), 'open'),
        array('express_order_pages INNER JOIN page ON express_order_pages.page_id = page.page_id', $page_live, $receipt, lang('Express Order'), 'open'),
        array('form_list_view_pages INNER JOIN page ON form_list_view_pages.page_id = page.page_id', $page_live, array('form_list_view_pages.header', 'form_list_view_pages.footer'), lang('Form List View'), 'open'),
        array('products', '1' . pg_catalog_bin_live_sql('products'), array('title', 'meta_description', 'order_receipt_message', 'out_of_stock_message', 'gift_card_email_subject', 'gift_card_email_body'),
            lang('Products') . ' (' . lang('Web Browser Title') . ', ' . lang('Web Browser Description') . ', ' . lang('Order Receipt Page Message') . ', ' . lang('Out of Stock Message') . ', ' . lang('Gift Card') . ')', 'open'),
        array('product_groups', '1' . pg_catalog_bin_live_sql('product_groups'), array('title', 'meta_description'),
            lang('Product Groups') . ' (' . lang('Web Browser Title') . ', ' . lang('Web Browser Description') . ')', 'open'),
        array('menu_items', '1', array('name'), lang('Menus'), 'open'),
        array('offers', "status = 'enabled'", array('description', 'upsell_message'), lang('Offers'), 'open'),
        array('stock_locations', 'enabled = 1', array('name', 'address'), lang('Stock locations'), 'open'),
        array('booking_services', 'enabled = 1', array('name', 'description', 'place'), lang('Bookings'), 'open'),
        array('waiting_places', '1', array('name', 'address'), lang('Queue'), 'open'),
        array('volunteer_shifts', 'end_time > NOW()', array('place', 'note'), lang('Volunteering'), 'open'),
        array('calendar_event_locations', '1', array('name'), lang('Event Locations'), 'open'),
        array('ws_profiles', '1', array('mail_signature'), lang('Workspace') . ' (' . lang('My signature') . ')', 'open'),
        // A label service that is sent the sender's address with each parcel
        // prints it on the label from its own settings.
        array('connect_apps', "provider LIKE 'label\\_%' AND enabled = 1", array('options'), lang('Connections') . ' (' . lang('Sender Company') . ')', 'open'),
        array('shipping_methods', '1', array('name', 'description'), lang('Shipping Methods'), 'open'),
        array('login_regions', '1', array('not_logged_in_header', 'not_logged_in_footer', 'logged_in_header', 'logged_in_footer'), lang('Login Regions'), 'open'),
        array('calendar_events', '1', array('name', 'short_description', 'full_description', 'location', 'no_remaining_spots_message'), lang('Calendar Events'), 'open'),
        array('erp_quote_templates', '1', array('form_data'), lang('Quote templates'), 'open'),
        array('erp_invoice_recurrences', "status = 'active'", array('form_data'), lang('Repeating invoices'), 'open'),
        array('ws_saved_replies', '1', array('body'), lang('Saved replies'), 'open'),
        array('ws_mail_boxes', '1', array('auto_reply_text', 'settings'), lang('Mailboxes'), 'open'),
        array('ws_flows LEFT JOIN ws_flow_versions ON ws_flow_versions.id = ws_flows.version_id', "ws_flows.status <> 'binned'", array('ws_flows.draft', 'ws_flow_versions.graph'), lang('Flows'), 'open'),
        array('sms_campaigns', "status IN ('draft', 'ready')", array('body'), lang('SMS campaigns'), 'open'),
        array('connect_apps', "provider = 'sms_templates'", array('options'), lang('Text messages'), 'open'),
        array('whatsapp_templates', '1', array('components'), lang('WhatsApp messages'), 'open'),
        array('feedback_surveys', 'archived_at = 0', array('texts'), lang('Feedback'), 'open'),
        array('volunteer_programmes', '1', array('texts'), lang('Volunteering'), 'open'),
        array('application_programs', '1', array('texts'), lang('Application programmes'), 'open'),
        array('email_campaign_profiles', '1', array('from_name', 'from_email_address', 'reply_email_address', 'bcc_email_address', 'subject', 'body'), lang('Campaign Profiles'), 'open'),
        array('email_campaigns', "status <> 'complete'", array('from_name', 'from_email_address', 'reply_email_address', 'bcc_email_address', 'subject', 'body'), lang('Campaigns'), 'open'),
    ));
}

/**
 * The settings that may hold the company's name, address or e-mail address a
 * second time, with the label of their field.
 *
 * @return array config column => label
 */
function pg_company_renamed_settings()
{
    return array(
        'title'                            => lang('Web Browser Title'),
        'meta_description'                 => lang('Web Browser Description'),
        'custom_jsonld'                    => lang('Site-Wide JSON-LD'),
        'additional_llms_content'          => lang('Additional llms.txt Content'),
        'chat_widget_title'                => lang('Bubble label'),
        'chat_welcome_message'             => lang('Welcome message'),
        'plain_text_email_campaign_footer' => lang('Plain Text Footer'),
        'product_feeds'                    => lang('Product Feeds'),
        'erp_invoice_template'             => lang('Invoice Template'),
        'erp_waybill_template'             => lang('Delivery Note Template'),
        'erp_reconciliation_template'      => lang('Reconciliation Letter Template'),
        'ecommerce_preinfo_template'       => lang('Pre-Information Form'),
        'ecommerce_contract_template'      => lang('Distance Sales Contract'),
        'erp_invoice_mail_message'         => lang('Invoice e-mail message'),
        'opt_in_label'                     => lang('Opt-In Label'),
        'ecommerce_tax_exempt_label'       => lang('Tax-exempt label'),
        'ecommerce_product_restriction_message'      => lang('Product restriction message'),
        'ecommerce_no_shipping_methods_message'      => lang('No shipping methods message'),
        'ecommerce_reward_program_email_subject'     => lang('Reward program') . ' (' . lang('Subject') . ')',
        'membership_expiration_warning_email_subject' => lang('Send an expiration warning to members') . ' (' . lang('Subject') . ')',
    ) + pg_mail_recipient_settings();
}

/**
 * The settings kept in config_text that hold texts people write, with the
 * label of their field or card.
 *
 * @return array config_text name => label
 */
function pg_company_renamed_texts()
{
    return array(
        'ecommerce_kvkk_consent_text' => lang('Explicit Consent Sentence'),
        'booking_texts'               => lang('Bookings'),
        'booking_contact'             => lang('Contact for bookings'),
        'a11y_statement'              => lang('Accessibility Statement'),
        'ap_settings'                 => lang('Fediverse account'),
    );
}

/**
 * What still holds an old text.
 *
 * @param string|string[] $value  the text, or the ways one text is written
 * @param string $new_value  what took its place
 * @return array replace, open (label => rows), settings (labels)
 */
function pg_company_renamed_left($value, $new_value)
{
    $left = array('replace' => array(), 'open' => array(), 'settings' => array());
    $find = function ($columns) use ($value, $new_value) {
        $parts = array();
        $values = array();

        foreach ((array) $value as $written) {
            list($part, $taken) = pg_company_renamed_where($columns, $written, $new_value);
            $parts[] = $part;
            $values = array_merge($values, $taken);
        }

        return array(implode(' OR ', $parts), $values);
    };

    foreach (pg_company_renamed_places() as list($tables, $live, $columns, $label, $group)) {
        list($where, $values) = $find($columns);
        $count = pg_address_move_count('SELECT COUNT(*) FROM ' . $tables . ' WHERE (' . $live . ') AND (' . $where . ')', $values);

        if ($count > 0) {
            $left[$group][$label] = ($left[$group][$label] ?? 0) + $count;
        }
    }

    foreach (pg_company_renamed_settings() as $column => $label) {
        list($where, $values) = $find(array($column));

        if (pg_schema_has('config', $column) && (pg_address_move_count('SELECT COUNT(*) FROM config WHERE ' . $where, $values) > 0)) {
            $left['settings'][] = $label;
        }
    }

    list($where, $values) = $find(array('value'));

    foreach (pg_schema_has('config_text') ? pg_company_renamed_texts() : array() as $name => $label) {
        if (pg_address_move_count('SELECT COUNT(*) FROM config_text WHERE (name = ?) AND (' . $where . ')', array_merge(array($name), $values)) > 0) {
            $left['settings'][] = $label;
        }
    }

    return $left;
}

/**
 * What the screen says about one old text. Pure but for lang().
 *
 * @param string $value
 * @param array  $left  pg_company_renamed_left()
 * @return string[]
 */
function pg_company_renamed_lines($value, $left)
{
    $lines = array();

    if ($left['settings']) {
        $lines[] = lang(array('string' => 'These settings still say "{var:1}": {var:2}.', 'vars' => array($value, implode(', ', $left['settings']))));
    }

    if ($left['replace']) {
        $lines[] = lang(array('string' => '"{var:1}" is still written in: {var:2}. Find & Replace changes it in all of them.', 'vars' => array($value, pg_address_move_list($left['replace']))));
    }

    if ($left['open']) {
        $lines[] = lang(array('string' => '"{var:1}" is also written in: {var:2}. Open each and change it.', 'vars' => array($value, pg_address_move_list($left['open']))));
    }

    return $lines;
}

/**
 * The ways people write the number of a bank account: an IBAN in one piece and
 * in groups of four, an account number in one piece and as it was entered.
 * Pure.
 *
 * @param string $iban
 * @return string[]  none for one too short to be looked for
 */
function pg_company_iban_written($iban)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bank_number.php');

    if (pg_bank_number_kind($iban) === 'account') {
        $written = trim((string) $iban);
        $piece = (string) preg_replace('/[^A-Za-z0-9]+/', '', $written);

        // Fewer digits would be found in dates, prices and phone numbers.
        return (strlen($piece) < 7) ? array() : array($piece, $written);
    }

    $iban = strtoupper((string) preg_replace('/\s+/', '', (string) $iban));

    return (strlen($iban) < 15) ? array() : array($iban, implode(' ', str_split($iban, 4)));
}

/**
 * What the screen says after a bank account got another number or was taken
 * off: where customers still read the old one.
 *
 * @param string $old
 * @param string $new  the number it has now; '' when it is not to be paid to
 * @return string[]
 */
function pg_company_iban_changed_lines($old, $new)
{
    $written = pg_company_iban_written($old);

    if (!$written || ($written[0] === (pg_company_iban_written($new)[0] ?? ''))) {
        return array();
    }

    return pg_company_renamed_lines($written[1], pg_company_renamed_left($written, ''));
}

/**
 * Follows a change of the company's details, once they are saved: keeps the
 * old ones for the documents issued with them and carries the new ones into
 * what waits to be used.
 *
 * @param array $old  pg_company_identity(), read before the save
 * @return array notices, warnings (plain text)
 */
function pg_company_renamed($old)
{
    $new = pg_company_identity();
    $said = array('notices' => array(), 'warnings' => array());

    if ($new === $old) {
        return $said;
    }

    $seller = array_flip(pg_company_seller_fields());

    if ((array_intersect_key($old, $seller) !== array_intersect_key($new, $seller)) && ($old['organization_name'] !== '')) {
        pg_config_text_save('company_history', pg_company_history_add((string) db_value("SELECT value FROM config_text WHERE name = 'company_history'"), $old, time()));
    }

    $done = pg_company_renamed_stored($old, $new);

    if ($done['campaigns'] > 0) {
        $said['notices'][] = lang(array('string' => '{var:1} e-mail campaign(s) waiting to be sent took the new organization details.', 'vars' => array(pg_format_number($done['campaigns'], 0))));
    }

    if ($done['profiles'] > 0) {
        $said['notices'][] = lang(array('string' => '{var:1} campaign profile(s) now send under the new organization name.', 'vars' => array(pg_format_number($done['profiles'], 0))));
    }

    if ($done['feeds']) {
        $said['notices'][] = lang('The product feeds now name the new organization as the seller.');
    }

    $new_values = array($old['organization_name'] => $new['organization_name'], $old['organization_address_1'] => $new['organization_address_1'], $old['erp_seller_vkn'] => $new['erp_seller_vkn'], $old['email_address'] => $new['email_address']);

    foreach (pg_company_renamed_values($old, $new) as $value) {
        foreach (pg_company_renamed_lines($value, pg_company_renamed_left($value, (string) ($new_values[$value] ?? ''))) as $line) {
            $said['warnings'][] = $line;
        }
    }

    return $said;
}
