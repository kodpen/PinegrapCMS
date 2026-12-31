<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a new installation writes for its first day: the classic sample
 * site's starter folder, whether it starts from the baseline, the installer's "Site
 * name" field (how the posted value is cleaned, when it is refused, and the
 * site's title and organization name written from it), the last screen's
 * sign-in grant, the marker that starts the site's people on the new
 * dashboard, the enabled "Order Shipped" e-mail and the owner of the sample
 * records. Loaded by install/index.php and includes/install_design_template.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The starter folder of the classic sample site, whatever the language chosen
// on the installer's first step: english_default. $available is the starter
// folders on the server; when english_default is missing the first one there
// is taken, and '' when none is.
function pg_install_classic_starter($available)
{
    if (!is_array($available) || (count($available) === 0)) {
        return '';
    }

    return in_array('english_default', $available, true) ? 'english_default' : (string) reset($available);
}

// Whether a new installation starts from the baseline
// (includes/install/baseline.sql) with its words and region written in the
// chosen language: a new site ($starter_language is the posted starter
// folder's, '' for a backup) with a design template or "later". The classic
// sample site ('standard') and a post without the Design step's answer (the
// command line without PG_INSTALL_DESIGN) load their starter folder. Pure.
function pg_install_from_baseline($starter_language, $design, $baseline_exists)
{
    if (((string) $starter_language === '') || !$baseline_exists) {
        return false;
    }

    return !in_array((string) $design, array('', 'standard'), true);
}

// Whether the installer writes a new site's run state over the loaded rows:
// the site's sender and recipient e-mail addresses set to the administrator's,
// and the created, modified and submitted times of every row set to the
// installation's. A starter folder or the baseline ships placeholders there
// ($new_site_language is its language); a restored backup ('') holds the
// site's own addresses and dates, the submitted forms' among them. Pure.
function pg_install_writes_new_site_state($new_site_language)
{
    return is_string($new_site_language) && ($new_site_language !== '');
}

// The query that gives a new site's sample records (posts, team members,
// tickets) to the administrator the installation made, or '' when nothing is to
// be given: a restored backup's records ('' as $new_site_language) are its
// visitors' and stay theirs. The starter's dump holds no accounts, so its
// samples name one that does not exist and would count as sent by visitors
// (pg_form_visitor_sql()). The contact goes too: the dump does not hold it,
// and a staff account's record with the contact of somebody else counts as
// that person's. Pure.
function pg_install_samples_owner_sql($new_site_language, $user_id)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || (pg_install_writes_new_site_state($new_site_language) == false)) {
        return '';
    }

    return "UPDATE forms SET user_id = '" . $user_id . "', contact_id = '0', last_modified_user_id = '" . $user_id . "'";
}

// The encryption key the installation writes into data/config.php. A
// restored backup ($new_site_language '') holds values sealed with the key
// of the site it was taken from (the backup destination's secrets, mail and
// payment keys): restored over that site, the key data/config.php has
// ($existing) is kept, as a new one would leave each of them unreadable. A
// new site, or a server with no key of its own yet, takes $generated.
// $shipped is the sha256 of the shipped value, for a test. Pure.
function pg_install_encryption_key($new_site_language, $existing, $generated, $shipped = PG_ENCRYPTION_KEY_SHIPPED)
{
    if (!pg_install_writes_new_site_state($new_site_language) && pg_encryption_key_is_own($existing, $shipped)) {
        return $existing;
    }

    return (string) $generated;
}

// The text of data/config.php a restore writes over the site's own file
// ($existing). A backup carries no config.php, so what the file holds besides
// the database and the key (the mail server, the campaign job and its limits,
// a mail domain's signature) is kept: only the lines $fresh
// (pg_config_install_content()) has for the form's fields go over it. The
// key and the switches a new file starts with stay the site's own. $fresh is
// returned as it is for a new site, on a server without a key of its own, and
// when the file names the database in a way that cannot be rewritten and is
// not the one of the form ($defined: the constants it defines). Pure.
function pg_install_config_content($new_site_language, $existing, $fresh, array $defined, $shipped = PG_ENCRYPTION_KEY_SHIPPED)
{
    $existing = (string) $existing;
    $key = isset($defined['ENCRYPTION_KEY']) ? $defined['ENCRYPTION_KEY'] : '';

    if (pg_install_writes_new_site_state($new_site_language) || !pg_encryption_key_is_own($key, $shipped) || (strpos(ltrim($existing), '<?php') !== 0) || (strpos($existing, 'ENCRYPTION_KEY') === false)) {
        return $fresh;
    }

    $value = '(' . pg_config_define_value_pattern() . '|true|false)';
    preg_match_all("/^define\\('([A-Z_]+)', " . $value . '\\);/m', $fresh, $lines, PREG_SET_ORDER);

    foreach ($lines as $line) {
        list($define, $name, $literal) = $line;

        if (in_array($name, array('ENCRYPTION_KEY', 'DYNAMIC_REGIONS', 'PHP_REGIONS'), true)) {
            continue;
        }

        $own = "/^([ \t]*)define\s*\(\s*'" . $name . "'\s*,\s*" . $value . '\s*\)\s*;/mi';

        if (preg_match($own, $existing)) {
            $existing = preg_replace($own, '${1}' . addcslashes($define, '\\$'), $existing);
        } elseif (!preg_match('/^[^\/#*\r\n]*define\s*\(\s*[\'"]' . $name . '[\'"]/mi', $existing)) {
            $existing = pg_config_insert_line($existing, $define);
        } elseif ((strpos($name, 'DB_') === 0) && (!isset($defined[$name]) || (pg_config_php_string($defined[$name]) !== $literal))) {
            return $fresh;
        }
    }

    return $existing;
}

// The scheme the site's addresses start with (config.url_scheme), written
// beside the host name: what the loaded site stores when it is one of the
// two, else "http://", as the classic sample site ships. The baseline leaves
// the column NULL, and a NULL scheme makes every redirect a relative address.
// Secure Mode on the Firewall screen switches it to "https://". $plain: a
// backup set up on a new server that was opened over plain http, where every
// address of a Secure Mode site, the panel's too, would lead to an https
// address nobody answers yet; the site starts on http there. Pure.
function pg_install_url_scheme($stored, $plain = false)
{
    if ($plain) {
        return 'http://';
    }

    return in_array($stored, array('http://', 'https://'), true) ? $stored : 'http://';
}

// What the Language step's "An unfinished restore" alert tells to do: a
// backup is continued by choosing it again; a new site from the baseline
// ($baseline) by installing a new site again with a design template or
// with the design chosen later, the two that load the baseline. $swapped: the
// loaded tables are the site's already, and what follows them is missing.
// Pure but for lang().
function pg_install_unfinished_restore_hint($baseline, $swapped = false, $closed = false)
{
    if ($swapped) {
        return $baseline
            ? lang('The database is the new site\'s already, but its installation did not finish. Install a new site again, with a design template or with the design chosen later, to continue where it stopped.')
            : lang('The database is the backup\'s already, but the restore did not finish. Choose the same backup and start the installation to finish it.')
                . ($closed ? '' : ' ' . lang('Discarding only forgets this restore and leaves the site as it is now.'));
    }

    return $baseline
        ? lang('The site still runs on its own tables. Install a new site again, with a design template or with the design chosen later, to continue where it stopped, or discard what was loaded.')
        : lang('The site still runs on its own tables. Choose the same backup and start the installation to continue where it stopped, or discard what was loaded.');
}

// Whether a restored site starts on http (pg_install_url_scheme()): the
// request did not arrive over https, and this is not the server the backup
// was taken on, seen by another address or by a server without a key of its
// own. A restore in place keeps Secure Mode however the screen was opened.
// Pure.
function pg_install_restore_plain($secure, $moved, $new_server)
{
    return !$secure && ($moved || $new_server);
}

// What the result says when that switched Secure Mode off. Pure but for lang().
function pg_install_restore_plain_line()
{
    return lang('The backup is of a site in Secure Mode (HTTPS), but this server was opened over http, so Secure Mode is off here: with it on, the control panel could not be opened. Once the address answers over https, sign in there and turn on Secure Mode in Site Settings > Firewall and HTTPS.');
}

// What a backup cannot bring to another server: the line of the server's own
// scheduler. Without it nothing planned runs, and the old one's last runs, read
// from the backup, look as if it did. Pure but for lang().
function pg_install_restore_scheduler_line()
{
    return lang('The scheduled task does not move with a backup: until you add it on this server, nothing planned runs here, such as queued e-mail, subscription payments, flows and backups. Site Settings › Updates and maintenance › Scheduled jobs shows the command to copy.');
}

// The installation screen asks the administrator's e-mail address and
// password once (with show/hide); the server's checks compare each with its
// confirm field. A post without a confirm field takes the value it confirms,
// so the checks hold; one that sends both (the command line) is unchanged.
function pg_install_fill_confirm_fields($post)
{
    if (!is_array($post)) {
        return array();
    }

    $pairs = array(
        'admin_confirm_email_address' => 'admin_email_address',
        'admin_confirm_password' => 'admin_password',
    );

    foreach ($pairs as $confirm => $field) {
        if (!array_key_exists($confirm, $post) && array_key_exists($field, $post)) {
            $post[$confirm] = $post[$field];
        }
    }

    return $post;
}

// The longest administrator username and e-mail address, in characters:
// user.user_username and user.user_email are varchar(100). The installer's
// connection runs without strict mode, so a longer value would be cut
// without an error and the administrator could not sign in with what was
// typed.
function pg_install_admin_max_length()
{
    return 100;
}

// What the server refuses in the Administrator step's username and e-mail
// address, field => message: a value longer than its column, an e-mail
// address that is not one. The screen checks the address too, but a post
// that skips the screen (the command line) does not. An empty value is left
// to the required checks. Pure but for lang().
function pg_install_admin_problems($username, $email)
{
    $problems = array();
    $max = pg_install_admin_max_length();

    if (is_string($username) && (mb_strlen($username, 'UTF-8') > $max)) {
        $problems['admin_username'] = lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array(lang('Username'), $max)));
    }

    if (is_string($email) && ($email !== '')) {
        if (mb_strlen($email, 'UTF-8') > $max) {
            $problems['admin_email_address'] = lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array(lang('E-mail Address'), $max)));
        } elseif (function_exists('validate_email_address') && !validate_email_address($email)) {
            $problems['admin_email_address'] = lang('Please enter a valid e-mail address.');
        }
    }

    return $problems;
}

// Whether an installation post came from the installation screen, which runs
// it in a hidden frame and names its progress file with a progress id; a post
// without one (the command line) is answered without the screen. Pure.
function pg_install_posted_from_screen($post)
{
    return is_array($post) && isset($post['progress_id']) && is_string($post['progress_id'])
        && (preg_match('/^[a-f0-9]{8,32}$/', $post['progress_id']) === 1);
}

// The longest site name, in characters: config.organization_name is
// varchar(100), the narrower of the two columns the name is written to.
function pg_install_site_name_max_length()
{
    return 100;
}

// The posted site name as it is stored: anything but a string is empty,
// control characters (a pasted tab or line break) become spaces, runs of
// white space become one, and the ends are trimmed.
function pg_install_site_name_clean($value)
{
    if (!is_string($value)) {
        return '';
    }

    $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);

    // Not valid UTF-8: preg_replace() returned null.
    if (!is_string($value)) {
        return '';
    }

    return trim((string) preg_replace('/\s+/u', ' ', $value));
}

// Why the site name cannot be taken, or '' when it can. $posted is false
// for a request without the field (a scripted installation, or a backup
// restore whose screen hides it): such a request is never refused here and
// keeps the starter's names.
function pg_install_site_name_refusal($value, $posted)
{
    if ($posted == false) {
        return '';
    }

    $name = pg_install_site_name_clean($value);

    if ($name === '') {
        return lang('Site name is required.');
    }

    if (mb_strlen($name, 'UTF-8') > pg_install_site_name_max_length()) {
        return lang(array('string' => 'The site name can be at most {var:1} characters long.', 'vars' => array(pg_install_site_name_max_length())));
    }

    return '';
}

// The config columns a new installation writes from the site name, after
// the starter site is loaded: column => value. Empty when there is no name,
// so the starter's title and organization name stay.
function pg_install_site_name_values($value)
{
    $name = pg_install_site_name_clean($value);

    if ($name === '') {
        return array();
    }

    $name = mb_substr($name, 0, pg_install_site_name_max_length(), 'UTF-8');

    return array(
        'title' => $name,
        'organization_name' => $name,
    );
}

// How long the last screen's "Set up your site" can still sign the
// installing administrator in, in seconds.
function pg_install_first_sign_in_seconds()
{
    return 3600;
}

// What the installation request keeps in the installing browser's session
// for the last screen's "Set up your site": the administrator it created,
// the hash of the key printed into that screen's form, and when it lapses.
// The installation streams its output, so it cannot sign anyone in itself
// (a sign-in renews the session id, which needs headers); the button's own
// request does (includes/install_first_sign_in.php). Empty when there is
// no administrator or no usable key.
function pg_install_first_sign_in_grant($user_id, $key, $now)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || !is_string($key) || (strlen($key) < 32)) {
        return array();
    }

    return array(
        'user_id' => $user_id,
        'key' => hash('sha256', $key),
        'until' => (int) $now + pg_install_first_sign_in_seconds(),
    );
}

// The administrator a grant from the session signs in for the posted key,
// or 0: no grant (another browser, or one already used), a lapsed one, or
// a key that is not the one the screen was given.
function pg_install_first_sign_in_user($grant, $key, $now)
{
    if (!is_array($grant) || !isset($grant['user_id'], $grant['key'], $grant['until'])) {
        return 0;
    }

    if (!is_string($key) || ($key === '') || ((int) $grant['until'] < (int) $now)) {
        return 0;
    }

    if (!hash_equals((string) $grant['key'], hash('sha256', $key))) {
        return 0;
    }

    return max(0, (int) $grant['user_id']);
}

// The id of the form "Set up your site" posts. The streamed result is copied
// into the wizard inside the installer's own <form>, where an HTML parser drops
// a nested <form>: the form is printed outside it and the key and the button
// name it with their form attribute.
function pg_install_first_sign_in_form_id()
{
    return 'pg_install_first_sign_in';
}

// The empty form the buttons post. $action is the escaped address of the
// first sign-in request.
function pg_install_first_sign_in_form($action)
{
    return '<form id="' . pg_install_first_sign_in_form_id() . '" method="post" action="' . $action . '" class="d-none"></form>';
}


// The secure settings a new installation starts with, config column =>
// value: a strong password required, no password hint, and the firewall with
// its unknown-bot filter in monitor mode, which records and refuses nobody
// until the site's owner switches to blocking. The columns' defaults stay as
// they are for running sites and restored backups. Pure.
function pg_install_secure_settings()
{
    return array(
        'strong_password' => 1,
        'password_hint' => 0,
        'waf_enabled' => 1,
        'waf_mode' => 'monitor',
        'block_unknown_bots' => 1,
    );
}

// The robots.txt text a new site starts with: the rule that Block All Search
// Engines writes, pg_robots_catch_all_closed() reads and "Go live" takes away.
// Pure.
function pg_install_search_closed_text()
{
    return "User-agent: *\nDisallow: /";
}

// Close a new site to search engines until "Go live". A site that went live
// before this step ran, or has a robots.txt text of its own, is left as it is.
// Returns the result line or null when nothing was written.
function pg_install_search_closed_write()
{
    if (!install_column_exists('config', 'additional_robots_content') || (pg_launch_journey_stored()['live_at'] > 0)
        || ((string) db_value("SELECT additional_robots_content FROM config") !== '')) {
        return null;
    }

    if (!db_q("UPDATE config SET additional_robots_content = ? WHERE additional_robots_content = ''", array(pg_install_search_closed_text()))) {
        return array(lang('The site could not be closed to search engines. Check it in Site Settings.'), lang('Site Settings › SEO › Search engines'), 'warning');
    }

    return array(lang('Closed to search engines until "Go live"'), lang('Site Settings › SEO › Search engines'), 'ok');
}

// Whether a new site in this country (ISO code) starts in kilograms and
// centimetres: every country but the United States and Liberia, where goods
// are weighed in pounds. Pure.
function pg_install_metric_country($country)
{
    return !in_array((string) $country, array('US', 'LR'), true);
}

// The refusal of the password typed for the administrator the installer
// creates, '' when it is accepted: the strong password rule and its message,
// for a new site and for a restored backup alike, whatever the backup's own
// setting asks of its other accounts.
function pg_install_admin_password_refusal($password)
{
    return pg_password_refusal($password, true, lang('The password you entered does not meet the requirements. Please enter a different password.'));
}

// Mark the site as made by a new installation (the config_text row
// pg_session_new_installation() reads): its people start on the new
// dashboard. Written once; a restored backup is never marked. The value is
// the time of the installation.
function pg_install_mark_new_site($now)
{
    return pg_config_text_claim(pg_session_new_installation_name(), '', (string) (int) $now);
}

// Known video players wait for the visitor's answer to the cookie notice on
// a new site (includes/fn/consent_players.php). A running site and a restored
// backup keep what they have.
function pg_install_players_wait_write()
{
    return pg_config_text_claim(pg_consent_players_setting_name(), '', '1');
}

// A purpose posted by the Design step's chips: one of the launch journey's
// purposes, '' for none or anything else. Pure.
function pg_install_site_purpose($value)
{
    return (is_string($value) && in_array($value, pg_launch_journey_purposes(), true)) ? $value : '';
}

// What the Design step answered for the first day, kept with the owed last
// steps: the purpose ('' for none) and whether the design is chosen later
// ($design: the posted design_template, 'template' for a template taken).
// Pure.
function pg_install_first_day_answers($purpose, $design)
{
    return array(
        'purpose' => pg_install_site_purpose($purpose),
        'design_later' => ((string) $design === 'later'),
    );
}

// Keep the purpose the Design step's chips gave in the launch journey's row:
// the purpose dialog of the first day then stays shut and the set-up card
// follows it. Returns the result line, array(label, detail, state), or null.
function pg_install_site_purpose_write($purpose)
{
    $purpose = pg_install_site_purpose($purpose);

    if (($purpose === '') || !pg_launch_journey_store(array('purpose' => $purpose))) {
        return null;
    }

    $cards = pg_launch_journey_purpose_cards();

    return array(lang('Kept what the site is for'), $cards[$purpose]['name'], 'ok');
}

// Mark the site as installed with its design chosen later in the panel, once
// (pg_install_design_later_name()), and close it to visitors with maintenance
// mode, no end time: the "being set up" page until its first design is on the
// site (includes/fn/design_later.php). Returns the result line or null.
function pg_install_design_later_write($now)
{
    if (!pg_config_text_claim(pg_install_design_later_name(), '', (string) (int) $now)) {
        return null;
    }

    if (pg_schema_has('config', 'maintenance_mode')) {
        db_q("UPDATE config SET maintenance_mode = '1', maintenance_until = '0'");
    }

    return array(lang('The design is chosen later in the panel'), lang('Visitors see a "being set up" page until the first design is on the site'), 'ok');
}

// What a new installation does for the "Order Shipped" e-mail, from the
// site's order_shipped profiles (id, enabled, action_item_id, format,
// page_name: null when the page row is gone): 'keep' when one already sends,
// 'enable' with the id of the first that would send once enabled (sent for
// every order, plain text or a page still there), else 'add'. Pure.
function pg_install_order_shipped_choice($profiles)
{
    $enable = 0;

    foreach ((array) $profiles as $profile) {
        $profile = (array) $profile;

        if (pg_order_shipped_mail_profile_sends($profile)) {
            return array('do' => 'keep', 'id' => (int) ($profile['id'] ?? 0));
        }

        if (($enable === 0) && pg_order_shipped_mail_profile_sends(array('enabled' => '1') + $profile)) {
            $enable = (int) ($profile['id'] ?? 0);
        }
    }

    return ($enable > 0) ? array('do' => 'enable', 'id' => $enable) : array('do' => 'add', 'id' => 0);
}

// The plain-text "Order Shipped" profile a new installation adds, in the
// installation's language: column => value for
// pg_email_campaign_profile_save(). Sent as soon as an order is marked
// shipped, for every order, from the site's name and e-mail address (as the
// installer addresses the starter's profiles), with no blind copy. The
// tracking lines drop out when the shipment has none, the recipients' line
// when the order goes to one address, the last one when all of the order has
// left. Pure but for lang().
function pg_install_order_shipped_profile($language, $from_name, $email_address)
{
    $language = pg_software_language_offered($language) ? $language : 'en';

    $t = function ($string, $vars = array()) use ($language) {
        return lang(array('string' => $string, 'vars' => $vars, 'language' => $language));
    };

    $body = $t('Hello,') . "\n\n"
        . $t('Your order {var:1} has been shipped.', array('^^order_number^^'))
        . '[[' . "\n" . $t('For: {var:1}', array('^^recipient_names^^')) . '||]]'
        . '[[' . "\n\n" . $t('Tracking number: {var:1}', array('^^tracking_numbers^^')) . '||]]'
        . '[[' . "\n" . $t('Track your parcel: {var:1}', array('^^tracking_url^^')) . '||]]'
        . '[[' . "\n\n" . $t('This is a part of your order. Still to come: {var:1}', array('^^still_to_come^^')) . '||]]'
        . "\n\n" . $t('Thank you for shopping with us.');

    $email_address = trim((string) $email_address);

    return array(
        'name' => $t('Order Shipped'),
        'enabled' => '1',
        'action' => 'order_shipped',
        'action_item_id' => '0',
        'subject' => $t('Your order {var:1} has been shipped', array('^^order_number^^')),
        'format' => 'plain_text',
        'body' => $body,
        'page_id' => '0',
        'from_name' => mb_substr(trim((string) $from_name), 0, 100, 'UTF-8'),
        'from_email_address' => $email_address,
        'reply_email_address' => $email_address,
        'bcc_email_address' => '',
        'schedule_time' => '00:00:00',
        'schedule_length' => '0',
        'schedule_unit' => 'hours',
        'schedule_period' => 'after',
        'schedule_base' => 'action',
        'purpose' => 'transactional',
    );
}

// Give a new installation one enabled "Order Shipped" e-mail, once the
// starter site and any design template chosen at setup are in place (the
// template takes away the starter's pages, and with them the page of its
// own shipping e-mail), and mark it to become a flow at the general job's
// first tick (includes/fn/campaign_profile_switch.php), as the profiles of an
// upgraded site do. Asked again once the flow is made, it leaves all as it is: the profile turned on
// again would mail beside its flow. Returns what was done: 'keep', 'enable',
// 'add', or '' when a query failed.
function pg_install_order_shipped_mail($language, $user_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');

    $converted = array_map('intval', array_keys(pg_profile_flow_converted()));

    if ($converted && (db_value("SELECT id FROM email_campaign_profiles WHERE action = 'order_shipped' AND id IN (" . implode(', ', $converted) . ") LIMIT 1") > 0)) {
        return 'keep';
    }

    $done = pg_install_order_shipped_write($language, $user_id);

    if ($done !== '') {
        pg_profile_flow_switch_mark_new_site(time());
    }

    return $done;
}

// The profile pg_install_order_shipped_mail() writes or enables; returns the
// same.
function pg_install_order_shipped_write($language, $user_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');

    $profiles = db_items(
        "SELECT
            email_campaign_profiles.id,
            email_campaign_profiles.enabled,
            email_campaign_profiles.action_item_id,
            email_campaign_profiles.format,
            page.page_name
        FROM email_campaign_profiles
        LEFT JOIN page ON email_campaign_profiles.page_id = page.page_id
        WHERE email_campaign_profiles.action = 'order_shipped'
        ORDER BY email_campaign_profiles.id");

    if (!is_array($profiles)) {
        return '';
    }

    $choice = pg_install_order_shipped_choice($profiles);

    if ($choice['do'] === 'enable') {
        $done = db_q(
            "UPDATE email_campaign_profiles SET enabled = 1, last_modified_user_id = ?, last_modified_timestamp = UNIX_TIMESTAMP() WHERE id = ?",
            array((string) (int) $user_id, (string) $choice['id']));

        if (!$done) {
            return '';
        }

        pg_email_campaign_profile_texts_read($choice['id'], $user_id);

        return 'enable';
    }

    if ($choice['do'] === 'add') {
        $config = db_item("SELECT organization_name, email_address FROM config LIMIT 1");
        $config = is_array($config) ? $config : array();

        $values = pg_install_order_shipped_profile($language, $config['organization_name'] ?? '', $config['email_address'] ?? '');

        return (pg_email_campaign_profile_save(0, $values, $user_id) > 0) ? 'add' : '';
    }

    return 'keep';
}

// The tables of another program that a new installation would replace: they have
// a name the software uses ($system, get_tables()), and the database holds no
// site ($live names neither config nor page nor user), which has a question of
// its own. Pure.
function pg_install_replaced_tables(array $live, array $system)
{
    if (count(array_intersect(array('config', 'page', 'user'), $live)) > 0) {
        return array();
    }

    $tables = array_values(array_intersect($live, $system));
    sort($tables);

    return $tables;
}

// Their names for a sentence, the first eight and the number of the rest. Pure.
function pg_install_table_names_text(array $tables)
{
    $more = count($tables) - 8;

    return implode(', ', array_slice($tables, 0, 8)) . (($more > 0) ? ' (+' . $more . ')' : '');
}

// What is said of them where the Summary's question cannot be shown. Plain text.
function pg_install_replaced_tables_text(array $tables)
{
    return lang('This database holds tables of another program') . ': ' . pg_install_table_names_text($tables) . '. '
        . lang('Pinegrap uses the same names, so the installation would delete them. Use an empty database.');
}
