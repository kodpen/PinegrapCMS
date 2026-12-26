<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the upgrade screen says of each version ("Added since ...") and the
 * time zone its times are written in. The screen runs without init.php and
 * before the database is upgraded, so a column it asks for may not exist
 * yet. Loaded by install/index.php.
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
 * What is new in each version that added something. changelog.txt is English
 * only, so the screen never prints its lines;
 * tests/install_version_news_test.php fails for a version with a [NEW] line
 * that is missing here. A heading of several versions is kept under its first.
 *
 * @return array version => sentence
 */
function pg_install_version_news_texts()
{
    return array(
        '2026.11.0' => lang('Page revisions, maintenance mode, a backup before every update, passkeys, product reviews and returns, marketing SMS and more.'),
        '2026.4.10' => lang('AI apps connect to the site, customer approvals, purchase orders, connected Google and Microsoft accounts and compact visitor records.'),
        '2026.4.9' => lang('Links inside paragraphs and headings are edited in the visual page editor, and every admin screen opens its documentation.'),
        '2026.4.8' => lang('Two-step sign-in, a cookie consent banner, new design templates, weekly backup archives and a mail queue.'),
        '2026.4.7' => lang('Pages are saved as drafts and published later, and form records can be translated.'),
        '2026.4.6' => lang('Multilingual sites, the Translations screen, the Online Store design template and variant price rules.'),
        '2026.4.5' => lang('Pinegrap AI, Workspace guest rooms and scheduled actions, and design templates with looks and color palettes.'),
        '2026.4.4' => lang('The Workspace, the ERP module, a new File Manager, marketplace sync and sign-in with Google.'),
        '2026.4.2' => lang('An SEO score for pages and products, Live Chat and new dashboard cards.'),
        '2026.4.1' => lang('Single and variant products are created on one page with a live preview.'),
        '2026.4' => lang('The product form of variant products is defined once on the group.'),
        '2026.3.3' => lang('A site setting turns performance logging on and off.'),
        '2026.2.6' => lang('Firewall log entries are grouped, and the log has a row limit.'),
        '2026.2.4' => lang('A web application firewall with Off, Monitor and Block modes.'),
        '2026.1.28' => lang('A customer note field on the order form.'),
        '2026.1.27' => lang('Orders are cancelled from the admin panel, one by one or in bulk, with an email to the customer.'),
        '2026.1.26' => lang('Customers can cancel their own orders when the settings allow it.'),
        '2026.1.24' => lang('Custom CSS, JavaScript and fonts for each Visual Designer page.'),
        '2026.1.23' => lang('A performance monitor with a report of slow pages.'),
        '2026.1.21' => lang('The first Visual Designer, with shared components.'),
        '2026.1.18' => lang('The Paraşüt integration matches products, so invoice lines no longer create the product again.'),
        '2026.1.16' => lang('Several barcodes for each product and a label designer.'),
        '2026.1.13' => lang('The "Pay with Iyzico" quick checkout button.'),
        '2026.1.11' => lang('Menu items can have a custom CSS class.'),
        '2026.1.4' => lang('Online and in-store orders are tracked separately.'),
        '2026.1.1' => lang('Bot filter settings: a list of allowed bots and an option to block unknown ones.'),
        '2026.1' => lang('Short links can point to files.'),
    );
}

/**
 * The upgrade screen's line for one heading of the changelog.
 *
 * @param string $heading '2026.4.9' or '2026.1.21 / 2026.1.22'
 * @return string plain text
 */
function pg_install_version_news($heading)
{
    $texts = pg_install_version_news_texts();

    foreach (explode('/', (string) $heading) as $version) {
        $version = trim($version);

        if (isset($texts[$version])) {
            return $texts[$version];
        }
    }

    return lang('Miscellaneous bug fixes and improvements.');
}

/**
 * The zone the installer writes its times in: the person's own, else the
 * site's, else '' for the server's. A name this PHP does not know counts as
 * none, as in init.php and auth.php. Pure.
 *
 * @param mixed $person user.timezone
 * @param mixed $site   config.timezone
 * @return string
 */
function pg_install_zone_pick($person, $site)
{
    foreach (array($person, $site) as $zone) {
        $zone = (is_string($zone) && ($zone !== '')) ? pg_timezone_canonical($zone) : '';

        if ($zone !== '') {
            return $zone;
        }
    }

    return '';
}

/**
 * One value read quietly: false for a table or a column the database does
 * not have yet, and with no connection. db() would end the request.
 *
 * @param string $query
 * @return string|false
 */
function pg_install_quiet_value($query)
{
    if (!class_exists('db', false) || !(db::$con instanceof mysqli)) {
        return false;
    }

    try {
        $result = @mysqli_query(db::$con, $query);
        $row = ($result instanceof mysqli_result) ? mysqli_fetch_row($result) : null;
    } catch (Throwable $e) {
        return false;
    }

    return is_array($row) ? (string) $row[0] : false;
}

/**
 * pg_install_zone_pick() for the person this screen is open for: the one
 * signed in to the panel, or the administrator who unlocked it.
 *
 * @return string
 */
function pg_install_zone()
{
    static $zones = array();

    if (!class_exists('db', false) || !(db::$con instanceof mysqli)) {
        return '';
    }

    $name = function_exists('get_install_log_username') ? (string) get_install_log_username() : '';

    if (!isset($zones[$name])) {
        $person = '';

        if ($name !== '') {
            // The lock screen takes the user name or the e-mail address.
            $person = pg_install_quiet_value("SELECT timezone FROM user WHERE (" . pg_email_address_sql('user_username', $name) . ") OR (" . pg_email_address_sql('user_email', $name) . ") ORDER BY (" . pg_email_address_sql('user_username', $name) . ") DESC LIMIT 1");
        }

        $zones[$name] = pg_install_zone_pick($person, pg_install_quiet_value("SELECT timezone FROM config LIMIT 1"));
    }

    return $zones[$name];
}
