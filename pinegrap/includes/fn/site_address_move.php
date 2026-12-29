<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A site moved to a new address: a new Hostname in Site Settings > General,
 * or a backup restored on another address. The addresses the site itself
 * wrote into e-mail campaigns waiting to be sent follow it; what else holds
 * the old address is counted, for the screen to say.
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
 * Whether the site's address changed. A site that had no address yet, and
 * one whose Hostname was cleared, moved nowhere. Pure.
 *
 * @param string $old_host
 * @param string $new_host
 * @param string $old_path
 * @param string $new_path
 * @return bool
 */
function pg_address_move_moved($old_host, $new_host, $old_path = '/', $new_path = '/')
{
    if (((string) $old_host === '') || ((string) $new_host === '')) {
        return false;
    }

    return (strtolower($old_host) !== strtolower($new_host))
        || (pg_address_move_path($old_path) !== pg_address_move_path($new_path));
}

/**
 * A stored folder with a slash at both ends; none stored is the root. Pure.
 *
 * @param string $path
 * @return string
 */
function pg_address_move_path($path)
{
    $path = trim((string) $path, '/');

    return ($path === '') ? '/' : '/' . $path . '/';
}

/**
 * A text with every address of the old site turned into the new one: http,
 * https and scheme-less addresses, and addresses inside another address's
 * query (percent-encoded). Another host that only begins or ends like the old
 * one, and the old one on another port, stay. Pure.
 *
 * @param string $text
 * @param string $old_host  with its port, when it has one
 * @param string $old_path  the folder the site is in
 * @param string $new_site  scheme and host, no slash at the end
 * @param string $new_path
 * @return string
 */
function pg_address_move_text($text, $old_host, $old_path, $new_site, $new_path)
{
    if ((string) $old_host === '') {
        return $text;
    }

    $old_path = pg_address_move_path($old_path);
    $new_path = pg_address_move_path($new_path);

    foreach (array(false, true) as $encoded) {
        $slash = $encoded ? '%2F' : '/';
        $colon = $encoded ? '%3A' : ':';
        $host = $encoded ? rawurlencode($old_host) : $old_host;
        $from = $encoded ? rawurlencode($old_path) : $old_path;
        $to = $encoded ? rawurlencode($new_path) : $new_path;
        $site = $encoded ? rawurlencode($new_site) : (string) $new_site;

        // The host ends where nothing a host or a port is made of follows; a
        // full stop ends it only when no further label comes after it.
        $pattern = '~(?<![A-Za-z0-9:%/])(https?' . $colon . ')?' . $slash . $slash . preg_quote($host, '~')
            . '(?![A-Za-z0-9-]|' . $colon . '[0-9]|\.[A-Za-z0-9])'
            . '(' . preg_quote($from, '~') . ')?~i';

        // In a query the address follows "=", which the look-behind allows;
        // an encoded address may also follow another encoded character.
        if ($encoded) {
            $pattern = str_replace('(?<![A-Za-z0-9:%/])', '', $pattern);
        }

        $changed = preg_replace_callback($pattern, function ($match) use ($site, $colon, $to) {
            $base = ($match[1] === '') ? substr($site, strpos($site, $colon) + strlen($colon)) : $site;

            return $base . (empty($match[2]) ? '' : $to);
        }, $text);

        // A text PCRE gives up on stays as it was.
        if ($changed !== null) {
            $text = $changed;
        }
    }

    return $text;
}

/**
 * Turns the addresses in the campaigns not sent yet into the new ones. A
 * campaign's body is stored ready to send, its base address, pictures, "view
 * on our site" and unsubscribe links written out in full when it is created,
 * so one waiting while the site moves would mail the old address. A sent
 * campaign is the record of what was mailed and stays.
 *
 * @param string $old_host
 * @param string $old_path
 * @param string $new_site  scheme and host
 * @param string $new_path
 * @return int the campaigns changed
 */
function pg_address_move_campaigns($old_host, $old_path, $new_site, $new_path)
{
    $changed = 0;
    $ids = db_q("SELECT id FROM email_campaigns WHERE (status <> 'complete') AND (body LIKE ?)",
        array('%' . addcslashes((string) $old_host, '\\%_') . '%'));

    // One body at a time: a long list of campaigns is not held in memory.
    while ($ids && ($row = mysqli_fetch_assoc($ids))) {
        $found = db_q("SELECT body FROM email_campaigns WHERE id = ?", array((int) $row['id']));
        $campaign = $found ? mysqli_fetch_assoc($found) : null;

        if (!is_array($campaign)) {
            continue;
        }

        $body = pg_address_move_text($campaign['body'], $old_host, $old_path, $new_site, $new_path);

        if (($body !== $campaign['body'])
            && db_q("UPDATE email_campaigns SET body = ? WHERE id = ?", array($body, (int) $row['id']))) {
            $changed++;
        }
    }

    return $changed;
}

/**
 * The properties of a queued e-mail with the addresses in its words turned
 * into the new ones, or null when it names none. What decides whom it goes to
 * and how it is sent stays. Pure.
 *
 * @param array  $properties a mail_outbox row's
 * @param string $old_host
 * @param string $old_path
 * @param string $new_site  scheme and host
 * @param string $new_path
 * @return array|null
 */
function pg_address_move_mail($properties, $old_host, $old_path, $new_site, $new_path)
{
    $moved = $properties;

    foreach (array('subject', 'body') as $name) {
        if (isset($moved[$name]) && is_string($moved[$name])) {
            $moved[$name] = pg_address_move_text($moved[$name], $old_host, $old_path, $new_site, $new_path);
        }
    }

    return ($moved === $properties) ? null : $moved;
}

/**
 * Turns the addresses in the e-mails and text messages that wait to be sent,
 * and in those given up that can be sent again, into the new ones: the
 * software wrote its links into them when it queued them.
 *
 * @param string $old_host
 * @param string $old_path
 * @param string $new_site  scheme and host
 * @param string $new_path
 * @return int the messages changed
 */
function pg_address_move_queued($old_host, $old_path, $new_site, $new_path)
{
    $changed = 0;
    $like = '%' . addcslashes((string) $old_host, '\\%_') . '%';

    foreach (array('mail_outbox' => 'properties', 'sms_outbox' => 'body') as $table => $column) {
        $ids = db_q('SELECT id FROM ' . $table . " WHERE (status IN ('queued', 'failed')) AND (" . $column . ' LIKE ?)', array($like));

        // One message at a time: a row carries its attachments.
        while ($ids && ($row = mysqli_fetch_assoc($ids))) {
            $found = db_q('SELECT ' . $column . ' FROM ' . $table . ' WHERE id = ?', array((int) $row['id']));
            $stored = $found ? (string) (mysqli_fetch_row($found)[0] ?? '') : '';

            if ($table === 'mail_outbox') {
                $properties = json_decode($stored, true);
                $properties = is_array($properties) ? pg_address_move_mail($properties, $old_host, $old_path, $new_site, $new_path) : null;
                $new = is_array($properties) ? pg_mail_properties_encode($properties) : false;
            } else {
                $new = pg_address_move_text($stored, $old_host, $old_path, $new_site, $new_path);
            }

            if (($new !== false) && ($new !== $stored)
                && db_q('UPDATE ' . $table . ' SET ' . $column . " = ? WHERE (id = ?) AND (status IN ('queued', 'failed'))", array($new, (int) $row['id']))) {
                $changed++;
            }
        }
    }

    return $changed;
}

/**
 * A note's text with the addresses of the site's own files turned into the
 * new ones. A picture or a file put into a Workspace note is stored with its
 * full address, so after a move the note asked the old server for it. Only
 * an address right behind the host that names a file of this site changes; a
 * link somebody typed stays (pg_address_move_places()). Pure.
 *
 * @param string   $body
 * @param string   $old_host
 * @param string   $old_path
 * @param string   $new_site scheme and host
 * @param string   $new_path
 * @param callable $is_file  function (string $name): bool
 * @return string
 */
function pg_address_move_note($body, $old_host, $old_path, $new_site, $new_path, $is_file)
{
    if ((string) $old_host === '') {
        return $body;
    }

    $changed = preg_replace_callback(
        '~(?<=\]\()https?://' . preg_quote($old_host . pg_address_move_path($old_path), '~') . '([^\s/()?#]+)(?=\))~i',
        function ($match) use ($new_site, $new_path, $is_file) {
            return $is_file(rawurldecode($match[1])) ? $new_site . pg_address_move_path($new_path) . $match[1] : $match[0];
        },
        (string) $body
    );

    return ($changed === null) ? $body : $changed;
}

/**
 * Turns the file addresses in every note, and in the earlier versions a note
 * can be taken back to, into the new ones.
 *
 * @param string $old_host
 * @param string $old_path
 * @param string $new_site  scheme and host
 * @param string $new_path
 * @return int the notes changed
 */
function pg_address_move_notes($old_host, $old_path, $new_site, $new_path)
{
    $changed = 0;
    $known = array();
    $is_file = function ($name) use (&$known) {
        if (!isset($known[$name])) {
            $known[$name] = pg_address_move_count('SELECT COUNT(*) FROM files WHERE name = ?', array($name)) > 0;
        }

        return $known[$name];
    };

    foreach (array('ws_notes', 'ws_note_versions') as $table) {
        $ids = db_q('SELECT id FROM ' . $table . ' WHERE body LIKE ?',
            array('%](http%://' . addcslashes((string) $old_host, '\\%_') . '/%'));

        // One body at a time, as with the campaigns.
        while ($ids && ($row = mysqli_fetch_assoc($ids))) {
            $found = db_q('SELECT body FROM ' . $table . ' WHERE id = ?', array((int) $row['id']));
            $note = $found ? mysqli_fetch_assoc($found) : null;

            if (!is_array($note)) {
                continue;
            }

            $body = pg_address_move_note($note['body'], $old_host, $old_path, $new_site, $new_path, $is_file);

            if (($body !== $note['body'])
                && db_q('UPDATE ' . $table . ' SET body = ? WHERE id = ?', array($body, (int) $row['id']))
                && ($table === 'ws_notes')) {
                $changed++;
            }
        }
    }

    return $changed;
}

/**
 * Where people write addresses, and the label each place has in the panel.
 * 'replace' are places Find & Replace changes, read with its conditions, so
 * that both count the same rows; the others are opened one by one: it changes
 * a design's words, not the addresses of its links. What is in the Recycle
 * Bin is left out.
 *
 * @return array of array(tables, condition, columns, label, group)
 */
function pg_address_move_places()
{
    $page_live = '1' . pg_pages_bin_sql(pg_recycle_bin_folder_ids(), false);
    $catalog = array('short_description', 'full_description', 'details');
    $receipt = array('order_receipt_email_header', 'order_receipt_email_footer');

    return array(
        array('pregion INNER JOIN page ON pregion.pregion_page = page.page_id', $page_live . ' AND ' . pg_page_region_read_sql(), array('pregion_content'), lang('Page Regions'), 'replace'),
        array('cregion', pg_common_region_not_converted_sql(), array('cregion_content'), lang('Common Regions'), 'replace'),
        array('dregion', '1', array('dregion_code'), lang('Dynamic Regions'), 'replace'),
        array('products', '1' . pg_catalog_bin_live_sql('products'), $catalog, lang('Products'), 'replace'),
        array('product_groups', '1' . pg_catalog_bin_live_sql('product_groups'), $catalog, lang('Product Groups'), 'replace'),
        array('ads', '1', array('content', 'caption'), lang('Ads'), 'replace'),
        // Blog posts and collection records are submitted forms too.
        array('form_data', '1', array('data'), lang('Submitted Forms'), 'replace'),
        array('page', $page_live, array('page_tree_json', 'canonical_url', 'page_meta_tags', 'custom_jsonld', 'page_custom_css', 'page_custom_js'), lang('Pages'), 'open'),
        array('style', pg_tree_search_design_where(pg_pages_bin_sql(pg_recycle_bin_folder_ids(), false)), array('style_tree_json', 'style_head', 'style_meta_tags', 'style_custom_css', 'style_custom_js'), lang('Visual Designs'), 'open'),
        array('shared_components', '1', array('tree_json'), lang('Shared Components'), 'open'),
        array('menu_items', '1', array('link_url'), lang('Menu Items'), 'open'),
        array('short_links', "recycled = '0'", array('url'), lang('Short Links'), 'open'),
        array('auto_dialogs', '1', array('url', 'content'), lang('Auto Dialogs'), 'open'),
        array('email_campaign_profiles', '1', array('body'), lang('Campaign Profiles'), 'open'),
        array('calendar_events', '1', array('short_description', 'full_description', 'no_remaining_spots_message'), lang('Calendar Events'), 'open'),
        array('custom_form_pages INNER JOIN page ON custom_form_pages.page_id = page.page_id', $page_live, array('confirmation_message', 'return_message', 'submitter_email_body', 'administrator_email_body'), lang('Custom Forms'), 'open'),
        // A product's own form has no page.
        array('form_fields LEFT JOIN page ON form_fields.page_id = page.page_id', '(page.page_id IS NULL) OR (' . $page_live . ')', array('form_fields.information'), lang('Form Fields'), 'open'),
        array('form_list_view_pages INNER JOIN page ON form_list_view_pages.page_id = page.page_id', $page_live, array('form_list_view_pages.layout', 'form_list_view_pages.header', 'form_list_view_pages.footer', 'form_list_view_pages.search_advanced_layout'), lang('Form List View'), 'open'),
        array('form_item_view_pages INNER JOIN page ON form_item_view_pages.page_id = page.page_id', $page_live, array('form_item_view_pages.layout'), lang('Form Item View'), 'open'),
        array('order_preview_pages INNER JOIN page ON order_preview_pages.page_id = page.page_id', $page_live, $receipt, lang('Order Preview'), 'open'),
        array('express_order_pages INNER JOIN page ON express_order_pages.page_id = page.page_id', $page_live, $receipt, lang('Express Order'), 'open'),
        array('products', '1' . pg_catalog_bin_live_sql('products'), array('order_receipt_message', 'out_of_stock_message', 'gift_card_email_body', 'code'), lang('Products'), 'open'),
        array('product_groups', '1' . pg_catalog_bin_live_sql('product_groups'), array('code'), lang('Product Groups'), 'open'),
        array('offers', "status = 'enabled'", array('upsell_message'), lang('Offers'), 'open'),
        array('login_regions', '1', array('not_logged_in_header', 'not_logged_in_footer', 'logged_in_header', 'logged_in_footer'), lang('Login Regions'), 'open'),
        // A visual design's code is drawn from its tree, which is counted above.
        array('style', "((style.style_tree_json IS NULL) OR (style.style_tree_json = ''))", array('style_code'), lang('Page Styles'), 'open'),
        array('sms_campaigns', "status = 'ready'", array('body'), lang('SMS campaigns'), 'open'),
        array('connect_apps', "provider = 'sms_templates'", array('options'), lang('Text messages'), 'open'),
        // A button's address in an approved template is kept at Meta.
        array('whatsapp_templates', '1', array('components'), lang('WhatsApp messages'), 'open'),
        array('config_text', "name IN ('booking_texts', 'booking_mail_profiles', 'booking_contact')", array('value'), lang('Bookings'), 'open'),
        array('feedback_surveys', 'archived_at = 0', array('texts'), lang('Feedback'), 'open'),
        array('volunteer_programmes', '1', array('texts'), lang('Volunteering'), 'open'),
        array('application_programs', '1', array('texts'), lang('Application programmes'), 'open'),
        array('ws_saved_replies', '1', array('body'), lang('Saved replies'), 'open'),
        array('ws_mail_boxes', '1', array('auto_reply_text', 'settings'), lang('Mailboxes'), 'open'),
        array('ws_profiles', '1', array('mail_signature'), lang('Workspace') . ' (' . lang('My signature') . ')', 'open'),
        array('ws_flows LEFT JOIN ws_flow_versions ON ws_flow_versions.id = ws_flows.version_id', "ws_flows.status <> 'binned'", array('ws_flows.draft', 'ws_flow_versions.graph'), lang('Flows'), 'open'),
        array('config', '1', array('additional_sitemap_content', 'additional_robots_content', 'custom_jsonld', 'additional_llms_content'), lang('SEO settings'), 'open'),
        array('config', '1', array('plain_text_email_campaign_footer', 'ecommerce_no_shipping_methods_message', 'ecommerce_product_restriction_message', 'chat_welcome_message'), lang('Site Settings'), 'open'),
        array('config_text', "name = 'ecommerce_kvkk_consent_text'", array('value'), lang('Site Settings'), 'open'),
        array('config', '1', array('cookie_consent_policy_url'), lang('Cookie Policy Address'), 'open'),
        array('config', '1', array('product_feeds'), lang('Product feeds'), 'open'),
        // Printed on sales documents; written with or without its scheme.
        array('config', '1', array("CONCAT('//', erp_web_address)"), lang('Address the sale was made at'), 'open'),
    );
}

/**
 * The condition that finds an address of the old host in a column: the host
 * right after a slash, which a design's JSON writes as "\/\/host". Pure.
 *
 * @param string[] $columns
 * @param string   $old_host
 * @return array the condition, its values
 */
function pg_address_move_where($columns, $old_host)
{
    $like = '%/' . addcslashes((string) $old_host, '\\%_') . '%';
    // The same end of the host as pg_address_move_text() reads.
    $regexp = '/' . str_replace('.', '[.]', strtolower((string) $old_host)) . '($|[^a-z0-9:.-]|[.]($|[^a-z0-9]))';
    $parts = array();
    $values = array();

    foreach ($columns as $column) {
        $parts[] = '((' . $column . ' LIKE ?) AND (LOWER(' . $column . ') REGEXP ?))';
        $values[] = $like;
        $values[] = $regexp;
    }

    return array(implode(' OR ', $parts), $values);
}

/**
 * A count, 0 when the table or a column is not there.
 *
 * @param string $sql
 * @param array  $values
 * @return int
 */
function pg_address_move_count($sql, $values = array())
{
    $result = db_q($sql, $values);
    $row = $result ? mysqli_fetch_row($result) : null;

    return is_array($row) ? (int) $row[0] : 0;
}

/**
 * Whether a Search Console property reports on a host: a domain property on
 * the domain and every name under it, an address property on its own host. No
 * property linked has nothing to change. Pure.
 *
 * @param string $property
 * @param string $host
 * @return bool
 */
function pg_address_move_property_covers($property, $host)
{
    $property = strtolower((string) $property);
    $host = preg_replace('/:[0-9]+$/', '', strtolower((string) $host));

    if ($property === '') {
        return true;
    }

    if (strpos($property, 'sc-domain:') === 0) {
        $domain = substr($property, 10);

        return ($host === $domain) || (substr($host, -strlen($domain) - 1) === '.' . $domain);
    }

    return (string) parse_url($property, PHP_URL_HOST) === $host;
}

/**
 * What the record of a move holds: the host name the site had, "www." and
 * port as they were, and when it left it. Pure.
 *
 * @param string $host
 * @param int    $time
 * @return string
 */
function pg_address_move_record($host, $time)
{
    return strtolower((string) $host) . '|' . (int) $time;
}

/**
 * When the site left the address it now comes back to: a site set up on a new
 * server under a passing address takes its own again once the domain points
 * there. What was made at that address before works again then. 0 for any
 * other address. Pure.
 *
 * @param string $record pg_address_move_record() of the move before this one
 * @param string $host   the host name moved to
 * @return int
 */
function pg_address_move_home_since($record, $host)
{
    $parts = explode('|', (string) $record);

    return ((count($parts) === 2) && ($parts[0] !== '') && ($parts[0] === strtolower((string) $host))) ? (int) $parts[1] : 0;
}

/**
 * Keeps the host name the site leaves.
 *
 * @param string $old_host
 * @return void
 */
function pg_address_move_keep($old_host)
{
    pg_config_text_save('site_address_before', pg_address_move_record($old_host, time()));
}

/**
 * What still holds the old address after a move. Passkeys, subscribers and
 * services belong to the address they were made at: on the way back to an
 * address only those made since the site left it are counted.
 *
 * @param string $old_host
 * @param string $new_host
 * @param int    $since pg_address_move_home_since()
 * @return array replace, open (label => rows), passkeys, push, followers,
 *               services, captcha, apps, calendars, product_feeds (rows),
 *               search_console (bool)
 */
function pg_address_move_left($old_host, $new_host, $since = 0)
{
    $left = array('replace' => array(), 'open' => array());

    foreach (pg_address_move_places() as list($tables, $live, $columns, $label, $group)) {
        list($where, $values) = pg_address_move_where($columns, $old_host);
        $count = pg_address_move_count('SELECT COUNT(*) FROM ' . $tables . ' WHERE (' . $live . ') AND (' . $where . ')', $values);

        if ($count > 0) {
            $left[$group][$label] = ($left[$group][$label] ?? 0) + $count;
        }
    }

    $result = db_q('SELECT search_console FROM config');
    $row = $result ? mysqli_fetch_row($result) : null;
    $console = is_array($row) ? json_decode((string) $row[0], true) : null;

    $left['search_console'] = is_array($console) && isset($console['property'])
        && !pg_address_move_property_covers($console['property'], $new_host);
    $made = function ($table, $column, $where = '1') use ($since) {
        return pg_address_move_count('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $where
            . (($since > 0) ? ' AND (' . $column . ' >= ' . (int) $since . ')' : ''));
    };

    $left['passkeys'] = $made('user_passkeys', 'created_at');
    $left['push'] = $made('site_push_subscription', 'created_at') + $made('push_subscriptions', 'created_timestamp');
    $left['followers'] = $made('ap_followers', 'followed_at');
    // Keys of a CAPTCHA service call nothing back, but are refused on a domain
    // they were not made for; the text messages kept there are no service.
    $left['captcha'] = $made('connect_apps', 'updated_timestamp', "(provider LIKE 'captcha\\_%') AND (enabled = 1)");
    $left['services'] = $made('connect_apps', 'updated_timestamp', "(provider NOT LIKE 'captcha\\_%') AND (provider <> 'sms_templates')") + $made('connect_accounts', 'created_timestamp')
        + $made('marketplace_accounts', 'created_timestamp');
    $left['apps'] = $made('api_apps', 'created_timestamp', "status = 'active'");
    $left['calendars'] = $made('ws_calendar_feeds', 'updated_at');
    $left['product_feeds'] = ($since > 0) ? 0 : pg_address_move_product_feeds();
    $left['flows'] = ($since > 0) ? 0 : pg_address_move_count("SELECT COUNT(*) FROM config_text WHERE name LIKE 'ws\\_flow\\_web\\_%' AND value LIKE '%:%'");

    return $left;
}

/**
 * The product feeds switched on: platforms fetch each by its address.
 *
 * @return int
 */
function pg_address_move_product_feeds()
{
    $row = db_q('SELECT product_feeds FROM config');
    $row = $row ? mysqli_fetch_row($row) : null;

    if (!is_array($row) || ((string) $row[0] === '')) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_feeds.php');

    return count(array_filter(pg_product_feed_settings_parse($row[0])['formats'], function ($format) {
        return !empty($format['enabled']);
    }));
}

/**
 * The places and their counts as one line: "Page Regions (3), Ads (1)". Pure.
 *
 * @param array $places label => rows
 * @return string
 */
function pg_address_move_list($places)
{
    $parts = array();

    foreach ($places as $label => $count) {
        $parts[] = $label . ' (' . pg_format_number($count, 0) . ')';
    }

    return implode(', ', $parts);
}

/**
 * What the screen says after a move, one plain sentence or two each. Pure but
 * for lang().
 *
 * @param string $old_host
 * @param array  $left      pg_address_move_left()
 * @return string[]
 */
function pg_address_move_lines($old_host, $left)
{
    $lines = array();

    if ($left['replace']) {
        $lines[] = lang(array('string' => 'The old address {var:1} is still written in: {var:2}. Find & Replace changes it in all of them.', 'vars' => array($old_host, pg_address_move_list($left['replace']))));
    }

    if ($left['open']) {
        $lines[] = lang(array('string' => 'The old address {var:1} is also written in: {var:2}. Open each and change its links.', 'vars' => array($old_host, pg_address_move_list($left['open']))));
    }

    if ($left['passkeys'] > 0) {
        $lines[] = lang(array('string' => 'Passkeys work only on the address they were made on: {var:1} passkey(s) no longer sign in. Their owners sign in another way and add a new one.', 'vars' => array(pg_format_number($left['passkeys'], 0))));
    }

    if ($left['push'] > 0) {
        $lines[] = lang(array('string' => 'Browser notifications are tied to the old address: {var:1} subscriber(s) have to turn them on again on the new one.', 'vars' => array(pg_format_number($left['push'], 0))));
    }

    if ($left['followers'] > 0) {
        $lines[] = lang(array('string' => 'The site\'s Fediverse address changed with the Hostname: {var:1} follower(s) still follow the old one.', 'vars' => array(pg_format_number($left['followers'], 0))));
    }

    if ($left['search_console']) {
        $lines[] = lang('Search Console still reads the figures of the old address. Link the site again.');
    }

    if ($left['services'] > 0) {
        $lines[] = lang('Connected services keep calling the old address: give them the new webhook and return addresses shown on Connections and on the marketplace accounts.');
    }

    if (!empty($left['captcha'])) {
        $lines[] = lang('The CAPTCHA keys were made for the old address: add the new one to them on the page of the CAPTCHA service, or visitors cannot send a form.');
    }

    if ($left['apps'] > 0) {
        $lines[] = lang(array('string' => '{var:1} application(s) with an API key or a sign-in of this site, such as a stock program, the phone app or Claude, still call the old address: enter the new one in each.', 'vars' => array(pg_format_number($left['apps'], 0))));
    }

    if ($left['calendars'] > 0) {
        $lines[] = lang(array('string' => '{var:1} person(s) read their Workspace calendar in another calendar app from the old address: each adds the new subscription address there.', 'vars' => array(pg_format_number($left['calendars'], 0))));
    }

    if ($left['product_feeds'] > 0) {
        $lines[] = lang(array('string' => '{var:1} product feed(s) are read from the old address: give the platforms the new addresses shown on Product feeds.', 'vars' => array(pg_format_number($left['product_feeds'], 0))));
    }

    if ($left['flows'] > 0) {
        $lines[] = lang(array('string' => '{var:1} flow(s) start when an outside program calls their web address, and that program still calls the old one: copy the new address from each flow into that program.', 'vars' => array(pg_format_number($left['flows'], 0))));
    }

    return $lines;
}

/**
 * The sentence for a site whose old address goes on opening its pages, or ''.
 * Nothing is said while pages asked for there are sent to the new address, or
 * could not be. Pure but for lang().
 *
 * @param string $old_host
 * @param string $new_host
 * @param bool   $redirects the "Redirect other host names" setting
 * @return string
 */
function pg_address_move_answers_line($old_host, $new_host, $redirects)
{
    if ($redirects || (pg_main_host_redirect_url(true, 'GET', $old_host, $new_host, '/', 'https://') === '')) {
        return '';
    }

    return lang(array('string' => 'As long as {var:1} points to this server, the pages open there too and visitors stay on it. To send them to the new address, switch on "{var:2}" in Site Settings › SEO.', 'vars' => array($old_host, lang('Redirect other host names to the site address'))));
}

/**
 * Makes the job that writes the product feeds due: their files hold the full
 * address of every product and picture, and were otherwise served with the
 * old one until the next daily run.
 */
function pg_address_move_feeds_due()
{
    if (pg_address_move_product_feeds() < 1) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cron.php');
    $jobs = pg_cron_jobs();
    db_q("UPDATE cron_runs SET last_run_at = LEAST(last_run_at, UNIX_TIMESTAMP() - ?) WHERE job_name = 'product_feed_job'",
        array((int) ($jobs['product_feed_job']['interval'] ?? 86400)));
}

/**
 * Said when the new address leads nowhere yet: mails, feeds and the canonical
 * name it from this save on, and with the redirect every visitor is sent to
 * it. Empty for an address by number or a name of a local copy.
 *
 * @param string        $new_host  as saved, a port included
 * @param bool          $redirects the "Redirect other host names" setting
 * @param callable|null $known     says whether a name has an address; DNS when null
 * @return string
 */
function pg_address_move_unknown_line($new_host, $redirects, $known = null)
{
    $name = strtolower(preg_replace('/:\d+$/', '', trim((string) $new_host)));

    if ((strpos($name, '.') === false) || filter_var(trim($name, '[]'), FILTER_VALIDATE_IP)) {
        return '';
    }

    if ($known === null) {
        $known = function ($name) {
            // Some hosts switch these functions off: nothing is said there.
            if (!function_exists('gethostbyname') || !function_exists('dns_get_record')) {
                return true;
            }

            // The dot at the end keeps the server's own search domain out of it.
            return (gethostbyname($name) !== $name) || (@dns_get_record($name . '.', DNS_AAAA) !== array());
        };
    }

    if ($known($name)) {
        return '';
    }

    return $redirects
        ? lang(array('string' => '{var:1} does not lead to any server yet, and visitors are already being sent to it. Point it to this server at your domain provider, or correct the Hostname.', 'vars' => array($name)))
        : lang(array('string' => '{var:1} does not lead to any server yet, and links in e-mails and feeds already use it. Point it to this server at your domain provider, or correct the Hostname.', 'vars' => array($name)));
}
