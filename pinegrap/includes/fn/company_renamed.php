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

/**
 * The fields of the Organization card a document's seller is printed from.
 * Pure.
 *
 * @return string[]
 */
function pg_company_seller_fields()
{
    return array('organization_name', 'organization_address_1', 'organization_address_2', 'organization_city', 'organization_state',
        'organization_zip_code', 'organization_country', 'organization_logo', 'erp_seller_vkn', 'erp_seller_tax_office');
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
 * an e-mail design. Only a line that is exactly the old one changes; what
 * people wrote stays. Pure.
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
    $old_line = $plain(h(implode(' ', $old)));
    $old_address = $plain(h(pg_mail_footer_address($old)));

    if ($old_line === '') {
        return $body;
    }

    $new_line = h($new['name']) . "\n" . h($new['address_1']) . "\n" . h($new['address_2']) . "\n"
        . h($new['city']) . ' ' . h($new['state']) . ' ' . h($new['zip_code']) . ' ' . h($new['country']);

    // The fixed footer holds no other div.
    $changed = preg_replace_callback('#(<div class="software_email_footer"[^>]*>)(.*?)(</div>)#is', function ($footer) use ($plain, $old_line, $new_line) {
        $inside = preg_replace_callback('#(^|>)([^<]+)(?=<|$)#', function ($text) use ($plain, $old_line, $new_line) {
            return ($plain($text[2]) === $old_line) ? $text[1] . "\n" . $new_line : $text[0];
        }, $footer[2]);

        return ($inside === null) ? $footer[0] : $footer[1] . $inside . $footer[3];
    }, (string) $body);

    // A text PCRE gives up on stays as it was.
    $body = ($changed === null) ? (string) $body : $changed;

    $changed = preg_replace_callback('#(<[a-z][^>]*\sdata-pg-mail-address\b[^>]*>)([^<]+)(?=<)#i', function ($element) use ($plain, $old_address, $new) {
        return ($plain($element[2]) === $old_address) ? $element[1] . h(pg_mail_footer_address($new)) : $element[0];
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
        $said['notices'][] = lang(array('string' => '{var:1} e-mail campaign(s) waiting to be sent took the new organization details.', 'vars' => array(number_format($done['campaigns']))));
    }

    if ($done['profiles'] > 0) {
        $said['notices'][] = lang(array('string' => '{var:1} campaign profile(s) now send under the new organization name.', 'vars' => array(number_format($done['profiles']))));
    }

    if ($done['feeds']) {
        $said['notices'][] = lang('The product feeds now name the new organization as the seller.');
    }

    return $said;
}
