<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The launch journey on this site: its stored row (config_text
 * launch_journey: the purpose, the go-live time, the hidden steps, whether
 * the set-up card was closed) and the facts its steps are judged on, each
 * read from the function that already decides it, at view time. The rules
 * that judge them are the pure catalogue in includes/fn/launch_journey.php.
 *
 * Nothing here matches a System Status check by its title, and no step is
 * ever ticked by hand: hiding one ("Not for this site") only takes it off
 * the card.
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
 * The stored row, made whole (pg_launch_journey_stored_read()).
 *
 * @return array purpose, suggested, live_at, hidden, closed
 */
function pg_launch_journey_stored()
{
    return pg_launch_journey_stored_read(pg_config_text(PG_LAUNCH_JOURNEY_ROW));
}

/**
 * Write changes to the stored row (pg_launch_journey_stored_change()). The
 * read is fresh, not the request's cached copy, so two changes in one
 * request both land.
 *
 * @param array $changes
 * @return bool false when the row could not be written
 */
function pg_launch_journey_store($changes)
{
    return pg_launch_journey_row_change(function ($current) use ($changes) {
        return pg_launch_journey_stored_change($current, $changes);
    });
}

/**
 * Change the journey's row from its fresh value: the set-up card, "Go live"
 * and the agency summary's link all keep their part of the one row, so a
 * write only lands while the row still holds what was read
 * (pg_config_text_claim()), and is made again on the newer row otherwise.
 *
 * @param callable $change the row's JSON => the JSON to keep
 * @return bool false when the row could not be written
 */
function pg_launch_journey_row_change($change)
{
    if (!pg_schema_has('config_text')) {
        return false;
    }

    $read = function () {
        return (string) db_value("SELECT value FROM config_text WHERE name = '" . e(PG_LAUNCH_JOURNEY_ROW) . "'");
    };
    $claim = function ($expected, $value) {
        return pg_config_text_claim(PG_LAUNCH_JOURNEY_ROW, $expected, $value);
    };

    return pg_launch_journey_row_write($change, $read, $claim);
}

/**
 * The read, change and claim loop of pg_launch_journey_row_change(), its
 * reads and writes given. A change that leaves the row as it is writes
 * nothing.
 *
 * @param callable $change JSON => JSON
 * @param callable $read   () => the row's value now
 * @param callable $claim  (expected, value) => whether the write landed
 * @param int      $tries
 * @return bool
 */
function pg_launch_journey_row_write($change, $read, $claim, $tries = 5)
{
    for ($try = 0; $try < $tries; $try++) {
        $current = (string) $read();
        $value = (string) $change($current);

        if (($value === $current) || ($value === '')) {
            return $value === $current;
        }

        if ($claim($current, $value)) {
            return true;
        }
    }

    return false;
}

/**
 * Note what an installed or published design template tells the journey:
 * the purpose it suggests, while no purpose was chosen (the purpose dialog
 * then opens with it picked), and, read from the template itself, whether
 * it places the booking widget (the card then asks for booking hours).
 *
 * @param string $template the template's key
 * @return void
 */
function pg_launch_journey_template_noted($template)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_booking.php');
    $purpose = pg_launch_journey_template_purpose($template);
    $stored = pg_launch_journey_stored();
    $changes = array();

    if (($purpose !== '') && ($stored['purpose'] === '')) {
        $changes['suggested'] = $purpose;
    }

    if (!$stored['booking'] && pg_design_template_places_booking(pg_design_template($template))) {
        $changes['booking'] = true;
    }

    if ($changes) {
        pg_launch_journey_store($changes);
    }
}

/**
 * The payment ways switched on that take money online, each with its driver
 * key and the settings it runs on, or the classic way's name with the
 * setting that says its mode (pg_launch_journey_payment_classic()). The
 * offline payment takes no money online.
 *
 * @return array list of array(driver, settings)
 */
function pg_launch_journey_payment_facts()
{
    $payments = array();
    $settings = function ($key) {
        return pg_launch_journey_payment_driver_settings(pg_payment_settings($key), pg_payment_fields($key));
    };
    $legacy = array(
        'paypal_mode' => defined('ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_MODE') ? (string) ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_MODE : '',
        'stripe_key'  => defined('ECOMMERCE_STRIPE_API_KEY') ? (string) ECOMMERCE_STRIPE_API_KEY : '',
    );
    $gateway = defined('ECOMMERCE_PAYMENT_GATEWAY') ? (string) ECOMMERCE_PAYMENT_GATEWAY : '';

    foreach (pg_payment_builtin_switches() as $method => $on) {
        if (!$on || ($method === 'Offline Payment')) {
            continue;
        }

        $key = pg_payment_order_driver($method);

        if ($key === '') {
            $payments[] = pg_launch_journey_payment_classic($method, $gateway, $legacy);
            continue;
        }

        $payments[] = array('driver' => $key, 'settings' => $settings($key));
    }

    foreach (pg_payment_driver_methods(true) as $key) {
        $payments[] = array('driver' => $key, 'settings' => $settings($key));
    }

    return $payments;
}

/**
 * What the shop lacks of a tax zone, a shipping zone and a shipping method
 * (pg_launch_journey_taxes_shipping_missing()), asked of the tables as Site
 * Settings › Ecommerce asks them. Empty when the products cannot be read.
 *
 * @return array
 */
function pg_launch_journey_taxes_shipping_facts()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/commerce_settings_fold.php');

    $sale = db_item("SELECT COUNT(*) AS on_sale, SUM(taxable <> 0) AS taxable, SUM(shippable <> 0) AS shippable FROM products WHERE enabled = 1");

    if (!is_array($sale) || !$sale) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
    $no_zone = pg_product_no_zone_on_sale();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/zone_without_method.php');
    $unserved = pg_zone_unserved_on_sale();
    $method_set = (bool) db_value(pg_shipping_method_reaches_sql());

    return pg_launch_journey_taxes_shipping_missing(array(
        'tax_on'      => defined('ECOMMERCE_TAX') && ECOMMERCE_TAX,
        'tax_set'     => pg_tax_by_country_on() || (bool) db_value(pg_tax_zone_covers_sql()),
        'shipping_on' => defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING,
        'method_set'  => $method_set,
        'method_protected' => !$method_set && pg_shipping_method_protected_reaches(),
        'zone_set'    => !empty($no_zone['has_zone']),
        'zone_any'    => !empty($no_zone['any_zone']),
        'no_zone'     => (int) ($no_zone['products'] ?? 0),
        'zones_unserved' => (array) ($unserved['zones'] ?? array()),
        'on_sale'     => (int) $sale['on_sale'],
        'taxable'     => (int) $sale['taxable'],
        'shippable'   => (int) $sale['shippable'],
    ));
}

/**
 * The scheduled tasks' health as the operations alert judges it: stalled
 * when a job that ran has gone silent, never when nothing has run, ok
 * otherwise; null before the run table exists.
 *
 * @param int $now
 * @return string|null
 */
function pg_launch_journey_cron_fact($now)
{
    $runs = pg_cron_health_last_runs();

    if ($runs === null) {
        return null;
    }

    if (!$runs) {
        return 'never';
    }

    $stalled = pg_ops_cron_stalled(pg_cron_jobs(), $runs, $now, pg_cron_dispatch_list(), (defined('JOB_DISPATCH_ENABLED') && JOB_DISPATCH_ENABLED), pg_cron_inactive_jobs());

    return $stalled ? 'stalled' : 'ok';
}

/**
 * The shipped design template whose catalog keeps its pictures in the folder
 * of this name ('folder' of the template's catalog), '' for any other. Pure.
 *
 * @param string $folder
 * @return string
 */
function pg_launch_journey_sample_template($folder)
{
    return preg_match('/^pinegrap_([a-z0-9]+)_catalog$/', (string) $folder, $found) ? 'pinegrap-' . $found[1] : '';
}

/**
 * What a template's sample products cost as it makes them (_pg_tpl_catalog()):
 * SKU => price in minor units of $currency, the USD figure for a currency not
 * listed. Empty for a template that could not be read. Pure.
 *
 * @param array|null $catalog  the template's 'catalog'
 * @param string     $currency
 * @return array<string,int>
 */
function pg_launch_journey_sample_prices($catalog, $currency)
{
    $prices = array();
    $groups = (isset($catalog['groups']) && is_array($catalog['groups'])) ? $catalog['groups'] : array();

    foreach ($groups as $group) {
        foreach ((isset($group['products']) && is_array($group['products'])) ? $group['products'] : array() as $product) {
            $sku = isset($product['sku']) ? trim((string) $product['sku']) : '';
            if ($sku === '') {
                continue;
            }

            $price = (isset($product['price']) && is_array($product['price'])) ? $product['price'] : array();
            $price = isset($price[$currency]) ? $price[$currency] : (isset($price['USD']) ? $price['USD'] : 0);
            $prices[$sku] = (int) round((float) $price * 100);
        }
    }

    return $prices;
}

/**
 * Whether one of the products on sale is still a template's sample: its SKU,
 * its price and its picture, or having none, are all the template's. Pure.
 *
 * @param array<string,int> $prices pg_launch_journey_sample_prices()
 * @param array             $rows   products on sale: 'name' (the SKU), 'price'
 *                                  and 'picture': 'none', 'template' or 'own'
 * @return bool
 */
function pg_launch_journey_sample_sold($prices, $rows)
{
    foreach ($rows as $row) {
        $sku = (string) $row['name'];
        if (isset($prices[$sku]) && ((int) $row['price'] === $prices[$sku]) && ($row['picture'] !== 'own')) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a sample product of a design template opened on this site is on
 * sale. A template with a catalog made its pictures' folder when it was
 * opened; only the files of those templates are read, and one that cannot be
 * read is passed over.
 *
 * @return bool
 */
function pg_launch_journey_sample_fact()
{
    $folders = db_items("SELECT folder_id, folder_name FROM folder WHERE folder_name LIKE 'pinegrap\\_%\\_catalog'");
    $currency = defined('BASE_CURRENCY_CODE') ? strtoupper((string) BASE_CURRENCY_CODE) : 'USD';

    foreach (is_array($folders) ? $folders : array() as $folder) {
        $id = pg_launch_journey_sample_template($folder['folder_name']);

        try {
            $tpl = ($id !== '') ? pg_design_template($id) : null;
        } catch (\Throwable $e) {
            $tpl = null;
        }

        $prices = pg_launch_journey_sample_prices(isset($tpl['catalog']) ? $tpl['catalog'] : null, $currency);
        if (!$prices) {
            continue;
        }

        $rows = db_items("SELECT name, price,
                IF(image_name = '', 'none', IF(EXISTS (SELECT 1 FROM files
                    WHERE files.name = products.image_name AND files.folder = '" . (int) $folder['folder_id'] . "'), 'template', 'own')) AS picture
            FROM products
            WHERE enabled = 1 AND name IN ('" . implode("','", array_map('e', array_map('strval', array_keys($prices)))) . "')"
            . pg_catalog_bin_live_sql('products'));

        if (pg_launch_journey_sample_sold($prices, is_array($rows) ? $rows : array())) {
            return true;
        }
    }

    return false;
}

/**
 * The facts the steps are judged on (see includes/fn/launch_journey.php),
 * read now. A source that cannot be read leaves its key out, and its step
 * says it could not be checked.
 *
 * @param array  $user    the reader, whose own sign-in does not count as
 *                        the team's
 * @param string $purpose
 * @return array
 */
function pg_launch_journey_facts($user, $purpose)
{
    $now = time();
    $shop = defined('ECOMMERCE') && (ECOMMERCE === true);
    $facts = array();

    // Domain and SSL: Secure Mode's own answer; the certificate's end date
    // as the general job last read it, never a call from this request.
    $facts['https'] = (check_ssl_status() === 'success');
    $alerts = pg_ops_alert_state();
    if (is_array($alerts) && !empty($alerts['cert']['ends'])) {
        $facts['certificate'] = pg_ops_certificate_state((int) $alerts['cert']['ends'], $now, pg_ops_alert_thresholds()['cert_days']);
    }

    // Mail: a way to send is set, and the three records of the sending
    // domain as the mail settings card judges them.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_settings.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_domain_health.php');
    $facts['mail_ready'] = pg_mail_settings_ready();
    if ($facts['mail_ready']) {
        $facts += pg_launch_journey_mail_facts(pg_mail_domain_health());

        // A shop's shipping e-mail leaves as a campaign does, and campaigns
        // do not follow the way chosen for system e-mail by themselves.
        if ($shop) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_sending_rows.php');
            $facts['mail_automatic_php'] = (pg_mail_way_read('campaign')['way'] === 'mail');
        }
    }

    // Legal texts: the personal-data notice, cookie consent, and a shop's
    // checkout documents; a form or the shop collects personal data.
    $facts['kvkk_text'] = (pg_legal_kvkk_settings()['url'] !== '');
    $facts['consent_enabled'] = pg_consent_enabled();
    $facts['legal_documents'] = pg_legal_documents_enabled();
    $address = pg_organization_address();
    if ($address !== null) {
        $facts['seller_address'] = pg_organization_address_state($address);
    }
    // The legal pages a "Describe it" plan left for later, while the site
    // still lacks them (site-plan-legal-run.md).
    $later = json_decode((string) pg_config_text(PG_LAUNCH_JOURNEY_ROW), true);
    if (is_array($later) && !empty($later['legal_later']) && is_array($later['legal_later'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_plan.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_legal.php');
        $facts['legal_later'] = pg_site_legal_later_left($later['legal_later'],
            pg_site_legal_rows(array('data' => true, 'shop' => true), pg_site_legal_site()));
    }
    $facts['collects_data'] = $shop
        || (defined('FORMS') && (FORMS === true) && (bool) db_value("SELECT 1 FROM page WHERE page_type = 'custom form' LIMIT 1"));

    // Search engines: the operator's robots.txt text and the home page.
    $facts['robots_text'] = (string) db_value("SELECT additional_robots_content FROM config");
    $facts['live_at'] = pg_launch_journey_stored()['live_at'];
    if (pg_page_noindex_ready()) {
        $facts['home_noindex'] = (bool) db_value("SELECT noindex FROM page WHERE page_home = 'yes' ORDER BY page_id LIMIT 1");
    }

    // Search Console and Analytics as the Connections screen reads them.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');
    $registry = pg_connections_registry();
    $connections = pg_connections_screen_facts();
    foreach (array('search_console', 'google_analytics') as $id) {
        if (isset($registry[$id])) {
            $facts[$id] = pg_connections_screen_state($registry[$id], $connections);
        }
    }

    // Payment: a shop is asked, and a site of any purpose with a product on
    // sale; the shop switched off takes none.
    $facts['shop'] = $shop;
    $facts['shop_sells'] = $shop && (bool) db_value("SELECT 1 FROM products WHERE enabled = 1 LIMIT 1");
    if ((pg_launch_journey_purpose($purpose) === 'shop') || $facts['shop_sells']) {
        $facts['payments'] = $shop ? pg_launch_journey_payment_facts() : array();
        $facts['gateway_mode'] = defined('ECOMMERCE_PAYMENT_GATEWAY_MODE') ? (string) ECOMMERCE_PAYMENT_GATEWAY_MODE : '';
    }

    // Taxes and shipping: asked where payments are, of a shop that is on.
    if ($shop && ((pg_launch_journey_purpose($purpose) === 'shop') || $facts['shop_sells'])) {
        $facts += pg_launch_journey_taxes_shipping_facts();
    }

    // The design template's sample products still on sale.
    if ($shop) {
        $facts['sample_products'] = $facts['shop_sells'] && pg_launch_journey_sample_fact();
    }

    // Bookings: a bookable service, and someone bookable with weekly hours,
    // asked of a clinic and of a site whose template places the booking
    // widget. Before the booking tables exist nothing can be read.
    $facts['booking_template'] = pg_launch_journey_stored()['booking'];
    if (((pg_launch_journey_purpose($purpose) === 'clinic') || $facts['booking_template']) && pg_booking_ready()) {
        $services = db_items("SELECT * FROM booking_services");
        $facts['booking_setup'] = (bool) $services;
        $facts['booking_hours'] = false;
        foreach (array_merge(db_values("SELECT hours FROM booking_staff"), array_column($services, 'own_hours')) as $hours) {
            if (pg_booking_hours_clean($hours)) {
                $facts['booking_hours'] = true;
                break;
            }
        }
    }

    // Backups: the newest one in the folders, judged as System Status does.
    $facts['backup'] = pg_backup_age_state(pg_backup_newest()['newest'], $now);

    $cron = pg_launch_journey_cron_fact($now);
    if ($cron !== null) {
        $facts['cron'] = $cron;
    }

    // Team: another person who can still sign in did so at least once (every
    // sign-in stamps the person's dashboard row). An account deleted or
    // switched off since is no team: its row stays.
    if (pg_schema_has('dashboard_layout')) {
        $facts['team_signed_in'] = (bool) db_value("SELECT 1 FROM dashboard_layout
            INNER JOIN user ON user.user_id = dashboard_layout.user_id
            WHERE dashboard_layout.user_id <> '" . (int) $user['id'] . "' AND dashboard_layout.signed_in_at > 0" . pg_user_enabled_sql('user') . " LIMIT 1");
    }

    $facts['maintenance'] = pg_maintenance_holds(pg_maintenance_settings()['on'], pg_maintenance_settings()['until'], $now);

    // A new site installed with its design chosen later: waiting for its
    // first design, or opened now that it has one (includes/fn/design_later.php).
    $later = pg_design_later_settle($facts['maintenance']);
    if ($later === 'open') {
        $facts['maintenance'] = false;
    }
    $facts['design_later'] = in_array($later, array('closed', 'waiting'), true);

    // Broken internal links as the SEO check last stored them; this request
    // crawls nothing. No page ever analyzed means the check never ran.
    if (pg_schema_has('seo_issue') && pg_schema_has('page', 'seo_struct_checked_at')) {
        $seo = db_item("SELECT
            (SELECT COUNT(*) FROM seo_issue WHERE code = 'link_broken_internal') AS broken,
            (SELECT MAX(seo_struct_checked_at) FROM page) AS checked");
        if (is_array($seo)) {
            $facts['broken_links'] = ((int) $seo['checked'] > 0) ? (int) $seo['broken'] : 'never';
        }
    }

    return $facts;
}

/**
 * "Go live": turns maintenance mode off and removes the robots.txt rule that
 * closes the whole site, each written to the Site Log, then keeps the
 * go-live time (the first one stays, so the first week counts from it). A
 * payment mode is never changed. The check is read again here, never taken
 * from the request; with a blocker left the request must carry "I know, go
 * live anyway", and the blockers it went live with are named in the log.
 *
 * @param array $user
 * @param array $request anyway
 * @return string '' when the site went live, else the reason in words
 */
function pg_launch_journey_go_live($user, $request)
{
    $stored = pg_launch_journey_stored();
    $purpose = ($stored['purpose'] !== '') ? $stored['purpose'] : 'other';
    $facts = pg_launch_journey_facts($user, $purpose);
    $check = pg_launch_journey_golive_check($purpose, $facts, $stored['hidden']);
    $left = pg_launch_journey_golive_left($check);

    if (!pg_launch_journey_golive_allowed($left, $request)) {
        return lang('Some things must still be fixed. Confirm to go live anyway.');
    }

    $changes = pg_launch_journey_golive_changes($facts);
    if (!pg_schema_has('config', 'maintenance_mode')) {
        $changes = array_values(array_diff($changes, array('maintenance')));
    }
    $robots = isset($facts['robots_text']) ? (string) $facts['robots_text'] : '';
    $applied = array();

    // Both changes in one statement, guarded by what was read: a second
    // press arriving after the first changes no row.
    $query = pg_launch_journey_golive_query($changes, $robots, in_array('robots', $changes, true) ? pg_launch_journey_robots_opened($robots) : '', $user['id']);
    if ($query !== null) {
        if (db_q($query[0], $query[1]) === false) {
            return lang('The change could not be saved.');
        }

        if (mysqli_affected_rows(db::$con) > 0) {
            $applied = $changes;
        } else {
            // Nothing changed: another press did it, or the settings moved
            // since they were read and the site is still closed.
            $now = db_item("SELECT maintenance_mode, additional_robots_content FROM config LIMIT 1");
            if (!is_array($now) || (in_array('maintenance', $changes, true) && ((string) $now['maintenance_mode'] !== '0'))
                || pg_robots_catch_all_closed((string) $now['additional_robots_content'])) {
                return lang('The change could not be saved.');
            }
        }
    }

    $first = false;
    $kept = pg_launch_journey_row_change(function ($current) use (&$first) {
        $first = (pg_launch_journey_stored_read($current)['live_at'] < 1);
        return $first ? pg_launch_journey_stored_change($current, array('live_at' => time())) : $current;
    });
    if (!$kept) {
        return lang('The change could not be saved.');
    }

    $names = array();
    foreach ($left as $row) {
        $names[] = pg_launch_journey_step_face($row['key'])['name'] . ' (' . pg_launch_journey_step_line($row, $facts) . ')';
    }
    foreach (pg_launch_journey_golive_log($applied, $first, $names) as $line) {
        log_activity($line);
    }

    // System Status reads maintenance mode, robots.txt and the go-live time
    // (Payment Mode): told at once rather than after its ten-minute cache.
    if (($applied || $first) && function_exists('pg_system_status_forget')) {
        pg_system_status_forget();
    }

    return '';
}
