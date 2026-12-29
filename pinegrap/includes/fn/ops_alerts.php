<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Operations alerts: the failures that otherwise surface only when somebody
 * opens System Status or the logs - a failed or missing backup, a scheduled
 * task that stopped, software files that no longer match the release, a burst
 * of PHP errors, a disk running full, mail or webhooks that stopped going out,
 * a certificate about to run out - told to the people who run the site on the
 * panel bell, by e-mail and on the devices they subscribed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: operations alerts - the catalogue, the one
// sender, the once-a-day rule, and the checks the general job runs.
//
// One alert is one row in notifications (action 'ops'): order_total carries
// the code and title the detail, the way the ERP notices carry their counts.
// That row is the bell entry, the source of the device banner, the record the
// once-a-day rule reads and what System Status lists as the last alert per
// code - so there is no table of its own. A small state file next to it
// (data/temp/ops_alerts_state.json) remembers the same send times and when the
// checks last ran; it is a cache and may be swept by Cleanup at any time.
//
// Nothing here runs before the 2026.11.0 columns exist: OPS_ALERTS reads 0
// until then (init.php), and every entry point asks pg_ops_alerts_enabled().
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The most characters of an alert's detail (pg_ops_alert_clean_detail()).
define('PG_OPS_ALERT_DETAIL_MAX', 250);

/** Seconds without a write to the software's files before a step may close the site: a slow copy pauses between two files, and the alerts look every ten minutes. */
define('PG_OPS_EMERGENCY_REST', 600);

/** Seconds a step waits for the files or for GitHub before a person is asked instead. */
define('PG_OPS_EMERGENCY_WAIT_MAX', 7200);

/**
 * Every alert this software raises, keyed by the code stored with it.
 *
 * - label  What the alert is, as the bell, the e-mail subject and the System
 *          Status list say it.
 * - type   The notification type: 'error' for something that has stopped,
 *          'warning' for something that will.
 * - url    The panel screen that deals with it, relative to the software
 *          directory.
 * - direct Optional. The e-mail is sent at once instead of being queued.
 * - group  Optional. 'sales' for the sales watch's alerts
 *          (includes/fn/sales_watch.php), which are about the shop's orders
 *          rather than the software; 'shipping' for the delivery tower's
 *          (includes/fn/delivery_tower_tell.php), about its parcels.
 * - holds  Optional. The fact of the System Status reading that tells
 *          whether the alert's problem still holds (pg_ops_alert_holds()):
 *          'backup_age', 'cron', 'storage' or 'security'. A code without one
 *          is listed on the card as sent, neither open nor resolved.
 *
 * @return array<string,array>
 */
function pg_ops_alert_codes()
{
    return array(
        'backup_failed' => array(
            'label' => lang('The automatic backup failed'),
            'type'  => 'error',
            'url'   => 'backups.php',
        ),
        'backup_remote_failed' => array(
            'label' => lang('The remote backup copy failed'),
            'type'  => 'warning',
            'url'   => 'settings_maintenance.php#pgset-backup',
        ),
        'backup_stale' => array(
            'label' => lang('No recent backup'),
            'type'  => 'warning',
            'url'   => 'backups.php',
            'holds' => 'backup_age',
        ),
        'cron_stalled' => array(
            'label' => lang('A scheduled task stopped running'),
            'type'  => 'error',
            'url'   => 'settings_maintenance.php#pgset-cron',
            'holds' => 'cron',
        ),
        'integrity' => array(
            'label' => lang('Software files were changed'),
            'type'  => 'error',
            // Repair Software is refused on a hosted site.
            'url'   => pg_hosted() ? 'welcome.php' : 'software_repair.php',
            'holds' => 'integrity',
        ),
        'error_spike' => array(
            'label' => lang('Many PHP errors'),
            'type'  => 'warning',
            'url'   => 'view_log.php',
        ),
        'disk_low' => array(
            'label' => lang('Disk space is running out'),
            'type'  => 'error',
            'url'   => 'welcome.php',
        ),
        'mail_failures' => array(
            'label' => lang('E-mails are not being sent'),
            'type'  => 'error',
            // The month a failed message is kept (pg_mail_queue_sweep()); the
            // list opens on its last 7 days otherwise.
            'url'   => 'messages_sends.php?channel=email&period=30',
            'direct' => true,
        ),
        'mail_reputation' => array(
            'label' => lang('Too many e-mails bounce or are marked as spam'),
            'type'  => 'warning',
            'url'   => 'settings_mail_sending.php#pgset-mail-domain',
        ),
        'webhook_failing' => array(
            'label' => lang('An event address stopped answering'),
            'type'  => 'warning',
            'url'   => 'api_settings.php#events',
        ),
        // A critical or high finding of the Security Scan is open
        // (pg_ops_alerts_check_security()); told once, when it is new.
        'security_finding' => array(
            'label' => lang('The security scan found a serious problem'),
            'type'  => 'error',
            'url'   => 'settings_maintenance_scan.php#pgset-scan',
            'holds' => 'security',
        ),
        // A scheduled maintenance scan ended with problems not told yet
        // (pg_maintenance_scan_report()); sent by the scan's job, not by
        // the ops pass.
        // A daily scan is due half an hour before its day is over
        // (PG_MAINTENANCE_SCAN_DUE_EARLY) and runs on the hourly tick, so
        // two runs come a little under a day apart: the window is 23 hours,
        // still one alert a run and never two within a day.
        'maintenance_scan' => array(
            'label'  => lang('The maintenance scan found new problems'),
            'type'   => 'warning',
            'url'    => 'settings_maintenance_scan.php#pgset-scan',
            'window' => 82800,
        ),
        // Told once, by the update that wrote the key
        // (pg_encryption_key_first_run()).
        'encryption_key_set' => array(
            'label' => lang('The site was given its own encryption key'),
            'type'  => 'info',
            'url'   => 'settings_security.php#pgset-encryption',
        ),
        // Told once, where the update had to leave the key to the
        // administrator (pg_encryption_key_first_tell()).
        'encryption_key_wanted' => array(
            'label' => lang('This site needs its own encryption key'),
            'type'  => 'error',
            'url'   => 'settings_security.php#pgset-encryption',
        ),
        // Told once, by a restore on another server at the site's own address
        // (pg_site_copy_note_same()).
        'old_server' => array(
            'label' => lang('The old server may still be running'),
            'type'  => 'warning',
            'url'   => 'settings_general.php#pgset-server',
        ),
        'payment_notice' => array(
            'label' => lang('A payment service reported a payment to check'),
            'type'  => 'warning',
            'url'   => 'view_log.php',
        ),
        // Due renewals whose stored card this site's key does not open
        // (pg_subscription_renewals_run()). The job runs daily: the window
        // is a week, so it is not told at each run.
        'renewals_waiting' => array(
            'label'  => lang('Subscription renewals are waiting'),
            'type'   => 'warning',
            'url'    => 'view_subscriptions.php',
            'window' => 604800,
        ),
        // Orders paid while the event tickets' key does not open
        // (pg_event_tickets_wait()).
        'tickets_wait' => array(
            'label' => lang('Paid orders wait for their tickets'),
            'type'  => 'error',
            'url'   => 'settings_features.php#pgset-features',
        ),
        // An order came in from a marketplace while the shop is switched off
        // (mp_order_shop_off_tell()); the record is the order. In no group: a
        // group of the shop's is not shown while the shop is off.
        'marketplace_shop_off' => array(
            'label' => lang('A marketplace sold while Commerce is off'),
            'type'  => 'warning',
            'url'   => 'marketplace_settings.php',
        ),
        'storage_unreachable' => array(
            'label' => lang('The object storage cannot be reached'),
            'type'  => 'error',
            'url'   => 'settings_maintenance.php#pgset-storage',
            'holds' => 'storage',
        ),
        'cert_expiring' => array(
            'label' => lang('The SSL certificate is about to expire'),
            'type'  => 'error',
            'url'   => 'welcome.php',
        ),
        // A certificate authority of the site's chain has a key on P-256
        // (pg_ops_alerts_check_certificate()); told once a certificate, its
        // subject being the leaf's fingerprint.
        'cert_chain_p256' => array(
            'label'  => lang('A certificate authority in this site\'s chain uses a P-256 key'),
            'type'   => 'warning',
            'url'    => 'welcome.php',
            'window' => 315360000,
        ),
        // An ad service refused every event of a day
        // (includes/fn/ad_conversions_log.php); the detail names the service.
        'ad_events_refused' => array(
            'label' => lang('An ad service refused every event of a day'),
            'type'  => 'warning',
            'url'   => 'connections.php',
        ),
        // The accounting service's sends all failed on a day
        // (includes/fn/accounting_sync_log.php); the detail names the service.
        'accounting_sync_failed' => array(
            'label' => lang('Sales could not be sent to the accounting service'),
            'type'  => 'warning',
            // The service's own page: pg_ops_alert_code_url().
            'url'   => 'connections.php',
        ),
        // A due wake of the Site keeper's duties never ran
        // (includes/workspace/site_keeper_silence.php); the detail names them.
        // To administrators alone: pg_ops_alert_visible().
        'site_keeper_silent' => array(
            'label' => lang('The Site keeper does not wake'),
            'type'  => 'warning',
            'url'   => 'site_keeper.php',
        ),
        // One of the site's connected accounts lost its permission
        // (includes/fn/connect_stopped.php); the detail names the provider
        // and the account. Told once a stop: its subject is the account, and
        // the send is forgotten when the account is connected again.
        'connection_stopped' => array(
            'label' => lang('A connected account has to be connected again'),
            'type'  => 'warning',
            // The account's own place: pg_ops_alert_code_url().
            'url'   => 'connections.php',
        ),
        'orders_stopped' => array(
            'label' => lang('Orders stopped coming in'),
            'type'  => 'error',
            'url'   => 'view_orders.php',
            'group' => 'sales',
        ),
        'payment_broken' => array(
            'label' => lang('Carts reach payment but orders are not completed'),
            'type'  => 'error',
            'url'   => 'settings_commerce.php#pgset-payments',
            'group' => 'sales',
        ),
        // The bell row links the product it names first
        // (pg_sales_watch_price_check()); the e-mail and the chat targets the
        // products list.
        // A supplier feed stopped by a brake (includes/fn/supplier_feed_sync.php):
        // nothing was written and the feed is paused. Once per feed a day.
        'supplier_feed' => array(
            'label' => lang('A supplier feed was paused'),
            'type'  => 'warning',
            'url'   => 'view_supplier_feeds.php',
        ),
        'price_error' => array(
            'label' => lang('A product sells at a wrong price'),
            'type'  => 'error',
            'url'   => 'view_products.php',
            'group' => 'sales',
        ),
        // The move to another base currency has not converted the prices, so
        // the shop takes no order (pg_base_move_sale_tell()); told once a
        // move, its subject being the move's moment.
        'base_move_stuck' => array(
            'label'  => lang('The shop takes no order until its prices are converted'),
            'type'   => 'error',
            'url'    => pg_base_move_sale_url(),
            'group'  => 'shop',
            'holds'  => 'base_move',
            'window' => 315360000,
        ),
        'return_spike' => array(
            'label' => lang('Returns of a product rose'),
            'type'  => 'warning',
            'url'   => 'view_returns.php?status=all',
            'group' => 'sales',
        ),
        // The marketplace repricer (includes/fn/marketplace_repricer.php),
        // told once a day per account.
        'repricer_losing' => array(
            'label' => lang('Most products set to Win lost the buybox'),
            'type'  => 'warning',
            'url'   => 'marketplace_products.php',
        ),
        'buybox_failing' => array(
            'label' => lang('The buybox of a marketplace could not be read'),
            'type'  => 'warning',
            'url'   => 'marketplace_settings.php',
        ),
        // Contacts whose interest score reached the site's threshold in the
        // last day (pg_lead_alert_send()), told once a day.
        'contacts_hot' => array(
            'label' => lang('Contacts became hot'),
            'type'  => 'warning',
            'url'   => 'view_contacts.php?filter=hot_contacts&advanced_filters=false&contact_group=&query=',
        ),
        // New delivery problems found by the hourly pass, one row a walk
        // (pg_delivery_tower_alerts_send()).
        'parcel_stuck' => array(
            'label' => lang('Parcels are in transit longer than usual'),
            'type'  => 'warning',
            'url'   => 'view_orders.php',
            'group' => 'shipping',
        ),
        'parcel_not_handed_over' => array(
            'label' => lang('Parcels were not handed over to the carrier'),
            'type'  => 'warning',
            'url'   => 'view_orders.php',
            'group' => 'shipping',
        ),
        'parcel_problem' => array(
            'label' => lang('Parcels have a delivery problem'),
            'type'  => 'warning',
            'url'   => 'view_orders.php',
            'group' => 'shipping',
        ),
        // A parcel closed short on the Pack screen (pg_pack_after_short());
        // the detail names the order. Once a day.
        'pack_short' => array(
            'label' => lang('A parcel was closed with units missing'),
            'type'  => 'warning',
            'url'   => 'view_pick_waves.php',
            'group' => 'shipping',
        ),
    );
}

/**
 * The thresholds of the checks, from the settings or their defaults.
 *
 * 0 switches that one check off. The defaults are those of the 2026.11.0
 * step, so a site whose columns are older than this code still checks.
 *
 * @return array error_rate (errors an hour), disk_percent (free %),
 *               mail_failures (a day), cert_days (days before the end)
 */
function pg_ops_alert_thresholds()
{
    return array(
        'error_rate'    => defined('OPS_ALERT_ERROR_RATE') ? max(0, (int) OPS_ALERT_ERROR_RATE) : 50,
        'disk_percent'  => defined('OPS_ALERT_DISK_PERCENT') ? max(0, min(50, (int) OPS_ALERT_DISK_PERCENT)) : 10,
        'mail_failures' => defined('OPS_ALERT_MAIL_FAILURES') ? max(0, (int) OPS_ALERT_MAIL_FAILURES) : 10,
        'cert_days'     => defined('OPS_ALERT_CERT_DAYS') ? max(0, min(60, (int) OPS_ALERT_CERT_DAYS)) : 14,
    );
}

/**
 * Whether alerts are switched on, and the schema is there to switch them on.
 *
 * @return bool
 */
function pg_ops_alerts_enabled()
{
    return (defined('OPS_ALERTS') && OPS_ALERTS);
}

/**
 * The addresses an alert e-mail goes to.
 *
 * The list the operator typed, commas, semicolons or spaces between the
 * addresses; with nothing typed, the first valid fallback (the site's own
 * address), so switching alerts on is the only step. Invalid entries and
 * repeats are dropped; the settings screen refuses to save them in the first
 * place (pg_ops_alert_recipients_invalid()).
 *
 * @param string $configured
 * @param array  $fallbacks  addresses tried in order when nothing is typed
 * @return array valid, unique addresses; may be empty
 */
function pg_ops_alert_recipients($configured, array $fallbacks)
{
    $configured = trim((string) $configured);
    $typed = ($configured !== '');

    $candidates = $typed ? preg_split('/[\s,;]+/', $configured) : $fallbacks;

    $recipients = array();

    foreach ((array) $candidates as $address) {

        $address = trim((string) $address);

        if (($address === '') || !filter_var($address, FILTER_VALIDATE_EMAIL)) {
            continue;
        }

        if (!in_array(strtolower($address), array_map('strtolower', $recipients), true)) {
            $recipients[] = $address;
        }

        // With nothing typed the fallbacks are alternatives, not a list.
        if (!$typed) {
            break;
        }
    }

    return $recipients;
}

/**
 * Whether an e-mail address belongs to an account the backup rule allows
 * (pg_backup_role_allowed()): one of the accounts with that address has an
 * allowed role. An address without an account is not allowed. Pure.
 *
 * @param string $address
 * @param array  $roles   lower-case address => list of the roles of its accounts
 * @return bool
 */
function pg_ops_alert_address_backup_allowed($address, array $roles)
{
    $key = strtolower(trim((string) $address));

    foreach ((array) ($roles[$key] ?? array()) as $role) {
        if (pg_backup_role_allowed($role)) {
            return true;
        }
    }

    return false;
}

/**
 * The e-mails one alert goes out as. A code that links to the Backup Manager
 * (pg_ops_alert_links_backups()) carries the link only to the addresses the
 * backup rule allows (pg_ops_alert_address_backup_allowed()); every other
 * address gets the same alert without the link. Any other code is one e-mail
 * with its link. A batch with nobody in it is left out. Pure.
 *
 * @param array  $recipients   pg_ops_alert_recipients()
 * @param string $url          the absolute address of the alert's screen
 * @param bool   $backup_link  pg_ops_alert_links_backups()
 * @param array  $roles        lower-case address => list of account roles
 * @return array list of array('to' => array, 'url' => string), '' for no link
 */
function pg_ops_alert_email_batches(array $recipients, $url, $backup_link, array $roles)
{
    $recipients = array_values($recipients);

    if (!$recipients) {
        return array();
    }

    if (!$backup_link) {
        return array(array('to' => $recipients, 'url' => (string) $url));
    }

    $allowed = array();
    $others = array();

    foreach ($recipients as $address) {
        if (pg_ops_alert_address_backup_allowed($address, $roles)) {
            $allowed[] = $address;
        } else {
            $others[] = $address;
        }
    }

    $batches = array();

    if ($allowed) {
        $batches[] = array('to' => $allowed, 'url' => (string) $url);
    }

    if ($others) {
        $batches[] = array('to' => $others, 'url' => '');
    }

    return $batches;
}

/**
 * The roles of the accounts that have one of these e-mail addresses.
 *
 * @param array $addresses
 * @return array lower-case address => list of roles
 */
function pg_ops_alert_recipient_roles(array $addresses)
{
    $roles = array();

    foreach ($addresses as $address) {

        // A disabled account cannot open the Backup Manager, so its role
        // does not earn the link.
        $rows = db_q("SELECT user_role FROM user WHERE " . pg_email_address_sql('user_email', $address) . pg_user_enabled_sql());

        if (!($rows instanceof \mysqli_result)) {
            continue;
        }

        while ($row = mysqli_fetch_assoc($rows)) {
            $roles[strtolower(trim((string) $address))][] = $row['user_role'];
        }
    }

    return $roles;
}

/**
 * The entries of a typed recipient list that are not e-mail addresses.
 *
 * @param string $configured
 * @return array
 */
function pg_ops_alert_recipients_invalid($configured)
{
    $invalid = array();

    foreach ((array) preg_split('/[\s,;]+/', trim((string) $configured)) as $address) {

        $address = trim((string) $address);

        if (($address !== '') && !filter_var($address, FILTER_VALIDATE_EMAIL)) {
            $invalid[] = $address;
        }
    }

    return $invalid;
}

/**
 * Whether an alert last sent at $last_sent may be sent again at $now.
 *
 * Once per code per window: a problem that lasts a week is one alert a day,
 * not one every ten minutes. A send time in the future (the clock was set
 * back) holds the alert only as long as the window would have.
 *
 * @param int $last_sent unix time, 0 for never
 * @param int $now
 * @param int $window    seconds
 * @return bool
 */
function pg_ops_alert_due($last_sent, $now, $window = 86400)
{
    $last_sent = (int) $last_sent;

    if ($last_sent < 1) {
        return true;
    }

    return (abs((int) $now - $last_sent) >= (int) $window);
}

/**
 * The window of a code's once-a-day rule: a day, or the code's own 'window'
 * in pg_ops_alert_codes() for an alert its sender raises on a schedule of its
 * own.
 *
 * @param string $code
 * @return int seconds
 */
function pg_ops_alert_window($code)
{
    $codes = pg_ops_alert_codes();

    return (isset($codes[$code]['window']) && ((int) $codes[$code]['window'] > 0)) ? (int) $codes[$code]['window'] : 86400;
}

/**
 * A webhook address as an alert shows it: scheme and host (and port) only.
 *
 * Slack, Discord and Zapier carry the secret in the path, and an alert text
 * goes to the bell, the mail, device banners and System Status, so the path,
 * query, fragment and any user:password part are cut; '/…' marks that there
 * was more. The full address stays on the webhook's own edit screen. Pure.
 *
 * @param string $url
 * @return string 'https://hooks.example.com/…', or '…' for no absolute address
 */
function pg_ops_alert_mask_url($url)
{
    $parts = @parse_url(trim((string) $url));

    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return '…';
    }

    $masked = strtolower($parts['scheme']) . '://' . strtolower($parts['host'])
        . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');

    $path = isset($parts['path']) ? $parts['path'] : '';

    if ((($path !== '') && ($path !== '/')) || isset($parts['query']) || isset($parts['fragment'])) {
        $masked .= '/…';
    }

    return $masked;
}

/**
 * The folders an alert's detail names relative to: the software directory and
 * the folder that holds it, as configured and as resolved, longest first.
 *
 * @return string[]
 */
function pg_ops_alert_detail_roots()
{
    $roots = array();

    foreach (array(PG_FUNCTIONS_DIR, (string) @realpath(PG_FUNCTIONS_DIR)) as $dir) {

        $dir = rtrim((string) $dir, '/\\');

        if ($dir === '') {
            continue;
        }

        $roots[] = $dir;

        $parent = rtrim(dirname($dir), '/\\');

        // The filesystem root itself is not cut.
        if (($parent !== '') && ($parent !== '.') && (strlen($parent) > 3)) {
            $roots[] = $parent;
        }
    }

    $roots = array_values(array_unique($roots));

    usort($roots, function ($a, $b) {
        return strlen($b) - strlen($a);
    });

    return $roots;
}

/**
 * An alert text without what must not leave the server: a path under one of
 * $roots is named relative to it, and an address keeps only its scheme and
 * host (pg_ops_alert_mask_url()) - a PHP error, an exception from a backup or
 * a remote copy can carry the install's full path, a password before the
 * host or a token in the query, and the text goes to the bell, the mail,
 * device banners, chat targets and System Status. Pure.
 *
 * @param string   $text
 * @param string[] $roots folders without a trailing separator, longest first
 * @return string
 */
function pg_ops_alert_scrub($text, array $roots)
{
    // Any scheme. The user info runs to the last '@' before the host and may
    // hold '(', ')', "'" or '@' (RFC 3986 sub-delims, or a careless password);
    // it never holds a space, '/', '?' or '#'. No /u flag: a text that is not
    // valid UTF-8 would make the match fail and the whole detail vanish.
    $text = (string) preg_replace_callback(
        '~\b([a-z][a-z0-9+.\-]*)://([^\s/?#]*@)?(\[[0-9a-f:.]*\]|[a-z0-9._\~%\x80-\xff\-]*)(:[0-9]*)?([/?#][^\s"<>]*)?~i',
        function ($match) {
            $userinfo = isset($match[2]) ? $match[2] : '';
            $host = isset($match[3]) ? $match[3] : '';
            $port = isset($match[4]) ? $match[4] : '';
            $rest = isset($match[5]) ? $match[5] : '';

            // A scheme alone ('https://') is a word, not an address.
            if (($userinfo === '') && ($host === '')) {
                return $match[0];
            }

            // What ends the sentence or closes a bracket opened before the
            // address is not part of it.
            $tail = '';

            while ($rest !== '') {

                $last = substr($rest, -1);

                $closes = (($last === ')') && (substr_count($rest, ')') > substr_count($rest, '(')))
                    || (($last === ']') && (substr_count($rest, ']') > substr_count($rest, '[')));

                if (!$closes && (strpos('.,;:!?\'"', $last) === false)) {
                    break;
                }

                $tail = $last . $tail;
                $rest = substr($rest, 0, -1);
            }

            // A colon with no port after the host ends a sentence part.
            if (($port === ':') && ($rest === '')) {
                $port = '';
                $tail = ':' . $tail;
            }

            // A user info with no host after it: nothing of it goes out.
            if ($host === '') {
                return strtolower($match[1]) . '://…' . $tail;
            }

            return pg_ops_alert_mask_url(
                $match[1] . '://' . $host . $port . ((($rest !== '') && ($rest !== '/')) ? '/…' : '')
            ) . $tail;
        },
        (string) $text
    );

    foreach ($roots as $root) {

        $root = rtrim((string) $root, '/\\');

        if ($root === '') {
            continue;
        }

        // The root where a path starts (not inside '/srv/home/…'), followed
        // by a separator: the path below it stays.
        $text = (string) preg_replace(
            '~(?<![\w.\~\-])(?<![\w.\~\-][/\\\\])' . preg_quote($root, '~') . '[/\\\\]~',
            '',
            $text
        );
    }

    return $text;
}

/**
 * An alert's detail as it is stored and shown: plain text on one line, short
 * enough for the notification row (title is VARCHAR(256)), without a server
 * path or a full address (pg_ops_alert_scrub()).
 *
 * @param string $detail
 * @return string
 */
function pg_ops_alert_clean_detail($detail)
{
    $detail = html_entity_decode(strip_tags((string) $detail), ENT_QUOTES, 'UTF-8');
    $detail = pg_ops_alert_scrub($detail, pg_ops_alert_detail_roots());
    $detail = trim((string) preg_replace('/\s+/u', ' ', $detail));

    if (mb_strlen($detail, 'UTF-8') > PG_OPS_ALERT_DETAIL_MAX) {
        $detail = rtrim(mb_substr($detail, 0, PG_OPS_ALERT_DETAIL_MAX - 1, 'UTF-8')) . '…';
    }

    return $detail;
}

/**
 * Whether Repair Software (software_repair.php) opens for this reader: an
 * administrator, on a site that is not hosted. A caller with no role, such as
 * the external API, is not an administrator.
 *
 * @param int|string|null $role
 * @param bool            $hosted pg_hosted()
 * @return bool
 */
function pg_software_repair_open_to($role, $hosted)
{
    return (($role !== null) && ((string) $role !== '') && ((int) $role === 0) && !$hosted);
}

/**
 * Whether an alert's screen is the Backup Manager (backups.php), which only
 * the roles of the backup rule open (pg_backup_role_allowed()). Pure but for
 * the catalogue.
 *
 * @param string $code
 * @return bool
 */
function pg_ops_alert_links_backups($code)
{
    $codes = pg_ops_alert_codes();

    return isset($codes[(string) $code]) && (($codes[(string) $code]['url'] ?? '') === 'backups.php');
}

/**
 * The panel address an alert points at for one reader: the catalogue's, but
 * the dashboard instead of a screen that would refuse them.
 *
 * @param string          $code
 * @param int|string|null $role   the reader's role; null when unknown
 * @param bool|null       $hosted pg_hosted() when null
 * @return string
 */
function pg_ops_alert_reader_url($code, $role, $hosted = null)
{
    $codes = pg_ops_alert_codes();

    if (!isset($codes[$code])) {
        return 'welcome.php';
    }

    if ($hosted === null) {
        $hosted = pg_hosted();
    }

    if (($code === 'integrity') && !pg_software_repair_open_to($role, $hosted)) {
        return 'welcome.php';
    }

    if (pg_ops_alert_links_backups($code) && !pg_backup_role_allowed($role)) {
        return 'welcome.php';
    }

    return pg_ops_alert_code_url($code, $codes);
}

/**
 * The address an alert's bell row opens for one reader: the product a sales
 * watch row names while that product is there, the code's own screen
 * otherwise - a deleted product's screen only says "Page not found".
 *
 * @param string          $code
 * @param int|string|null $role
 * @param int             $product_id     the row's product, or the account
 *                                        of connection_stopped, or the
 *                                        subscription of renewals_waiting, or
 *                                        the order of marketplace_shop_off; 0
 *                                        for none
 * @param bool            $product_exists whether that product's row is there
 * @param bool|null       $hosted         pg_hosted() when null
 * @return string
 */
function pg_ops_alert_bell_url($code, $role, $product_id, $product_exists, $hosted = null)
{
    $codes = pg_ops_alert_codes();

    if (((int) $product_id > 0) && $product_exists && (($codes[$code]['group'] ?? '') === 'sales')) {
        return 'edit_product.php?id=' . (int) $product_id;
    }

    if (in_array($code, array('connection_stopped', 'renewals_waiting', 'marketplace_shop_off'), true)) {
        return pg_ops_alert_code_url($code, $codes, $product_id);
    }

    return pg_ops_alert_reader_url($code, $role, $hosted);
}

/**
 * Whether an alert's bell row reaches a reader: manager and above, and for
 * an alert about the shop (the sales watch, the delivery tower, a pack closed
 * short) only while commerce is switched on - the screens they open refuse
 * then, as the order and stock lines of the bell are hidden. The row stays in
 * the table and on System Status. Pure but for the catalogue.
 *
 * @param string     $code
 * @param int|string $role
 * @param bool       $commerce_on ECOMMERCE
 * @return bool
 */
function pg_ops_alert_visible($code, $role, $commerce_on)
{
    // The Site keeper is the administrators' to read and to change.
    if ((int) $role >= (($code === 'site_keeper_silent') ? 1 : 3)) {
        return false;
    }

    return $commerce_on || !pg_ops_alert_about_shop($code);
}

/**
 * Whether an alert is about the shop's orders and parcels (the catalogue's
 * sales, shipping and shop groups) rather than the software. Pure but for the
 * catalogue.
 *
 * @param string $code
 * @return bool
 */
function pg_ops_alert_about_shop($code)
{
    $codes = pg_ops_alert_codes();
    $group = $codes[(string) $code]['group'] ?? '';

    return in_array($group, array('sales', 'shipping', 'shop'), true);
}

/**
 * A code's screen. The accounting alert opens the page of the service the
 * site books into, Xero's or QuickBooks'; the alert of a stopped connected
 * account that account's place; every other code its catalogue address.
 *
 * @param string $code   a code of the catalogue
 * @param array  $codes  pg_ops_alert_codes()
 * @param int    $record the connected account of connection_stopped, or the
 *                       subscription of renewals_waiting, or the order of
 *                       marketplace_shop_off, 0 for the list
 * @return string
 */
function pg_ops_alert_code_url($code, array $codes, $record = 0)
{
    if ($code === 'accounting_sync_failed') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_log.php');

        return pg_accounting_sync_page_url(pg_accounting_sync_target());
    }

    if (($code === 'connection_stopped') && ((int) $record > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/connect_stopped.php');

        $place = pg_connect_stopped_url((int) $record);

        if ($place !== '') {
            return $place;
        }
    }

    if (($code === 'renewals_waiting') && ((int) $record > 0)) {
        return 'view_subscriptions.php?id=' . (int) $record;
    }

    if (($code === 'marketplace_shop_off') && ((int) $record > 0)) {
        return 'view_order.php?id=' . (int) $record;
    }

    return $codes[$code]['url'];
}

/**
 * The panel address an alert points at.
 *
 * @param string $code
 * @param bool   $absolute for the e-mail; the bell uses the relative form
 * @param int    $record   pg_ops_alert_code_url()
 * @return string
 */
function pg_ops_alert_url($code, $absolute = false, $record = 0)
{
    $codes = pg_ops_alert_codes();

    $url = isset($codes[$code]) ? pg_ops_alert_code_url($code, $codes, $record) : 'welcome.php';

    if (!$absolute) {
        return $url;
    }

    return URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/' . $url;
}

// ----------------------------------------------------------------------------
// The state file
// ----------------------------------------------------------------------------

/**
 * Where the state file is.
 *
 * @return string
 */
function pg_ops_alert_state_path()
{
    return PG_FUNCTIONS_DIR . '/data/temp/ops_alerts_state.json';
}

/**
 * The key the once-a-day rule keeps a send under: the code, or the code and
 * its subject (a sales channel) for an alert told once a day per subject.
 *
 * @param string $code
 * @param string $subject
 * @return string
 */
function pg_ops_alert_key($code, $subject = '')
{
    $subject = substr((string) preg_replace('/[^a-z0-9_]+/', '', strtolower((string) $subject)), 0, 64);

    return ($subject === '') ? (string) $code : $code . ':' . $subject;
}

/**
 * A state as read from the file, with every key present and typed.
 *
 * - sent  key (pg_ops_alert_key()) => unix time the alert was last sent
 * - pass  unix time the checks last ran
 * - emergency  code => unix time an alert was raised whose emergency step waits
 *
 * @param mixed $state
 * @return array
 */
function pg_ops_alert_state_normalize($state)
{
    $state = is_array($state) ? $state : array();

    $sent = array();

    if (isset($state['sent']) && is_array($state['sent'])) {
        foreach ($state['sent'] as $code => $stamp) {
            if (is_string($code) && (preg_match('/^[a-z0-9_]{1,64}(:[a-z0-9_]{1,64})?$/', $code) === 1)) {
                $sent[$code] = (int) $stamp;
            }
        }
    }

    $normalized = $state;
    $normalized['sent'] = $sent;
    $normalized['pass'] = isset($state['pass']) ? (int) $state['pass'] : 0;

    return $normalized;
}

/**
 * Read the state file, or change it under an exclusive lock.
 *
 * Two processes can raise the same alert at once - the general job and a
 * backup running on its own schedule - so a change is a read-modify-write
 * under flock() on the file itself.
 *
 * @param callable|null $change receives the normalized state, returns the new one
 * @return array|null the state (after the change), null when the file could not
 *                    be opened or locked
 */
function pg_ops_alert_state($change = null)
{
    $path = pg_ops_alert_state_path();

    if (!is_dir(dirname($path))) {
        @mkdir(dirname($path), 0755, true);
    }

    $handle = @fopen($path, 'c+');

    if ($handle === false) {
        return null;
    }

    if (!@flock($handle, ($change === null) ? LOCK_SH : LOCK_EX)) {
        fclose($handle);
        return null;
    }

    $state = pg_ops_alert_state_normalize(json_decode((string) stream_get_contents($handle), true));

    if ($change !== null) {

        $state = pg_ops_alert_state_normalize(call_user_func($change, $state));

        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, (string) json_encode($state));
        fflush($handle);
    }

    flock($handle, LOCK_UN);
    fclose($handle);

    return $state;
}

// ----------------------------------------------------------------------------
// Sending
// ----------------------------------------------------------------------------

/**
 * When an alert was last sent: the later of its newest bell row and the state
 * file. The bell row survives a Cleanup of data/temp; the file survives a
 * notification deleted from the bell, and covers a send whose row could not be
 * written.
 *
 * An alert with a subject has its send time in the state file only: the bell
 * row carries no subject, so a lost file may repeat such an alert once
 * (pg_ops_alert_reads_bell()).
 *
 * @param string $code
 * @param string $subject
 * @return int unix time, 0 for never
 */
function pg_ops_alert_last_sent($code, $subject = '')
{
    $state = pg_ops_alert_state();
    $key = pg_ops_alert_key($code, $subject);

    $from_file = (is_array($state) && isset($state['sent'][$key])) ? (int) $state['sent'][$key] : 0;

    if (!pg_ops_alert_reads_bell(is_array($state), $key !== $code)) {
        return $from_file;
    }

    $from_bell = (int) db_value(
        "SELECT MAX(timestamp)
        FROM notifications
        WHERE
            (action = 'ops')
            AND (order_total = '" . escape($code) . "')");

    return max($from_file, $from_bell);
}

/**
 * Whether an alert's last send is read from its bell rows as well as the
 * state file. An alert with a subject is read from the file alone, as the
 * row carries no subject; but when the file cannot be opened the code's
 * newest row holds every subject of it, so it is told once a day per code
 * instead of on every pass. Pure.
 *
 * @param bool $state_read whether the state file was opened
 * @param bool $subject    whether the alert has a subject
 * @return bool
 */
function pg_ops_alert_reads_bell($state_read, $subject)
{
    return !$subject || !$state_read;
}

/**
 * Takes the right to tell a matter now: true once per code and subject in
 * the code's window, false for everybody else. Who gets true tells it. The
 * Site keeper's mails ask here too, so there is one rule for once a day.
 *
 * @param string $code
 * @param string $subject what it is about; the state file alone keeps it
 * @param int    $now
 * @return bool
 */
function pg_ops_alert_claim($code, $subject, $now)
{
    $window = pg_ops_alert_window($code);

    if (!pg_ops_alert_due(pg_ops_alert_last_sent($code, $subject), $now, $window)) {
        return false;
    }

    $key = pg_ops_alert_key($code, $subject);
    $claimed = true;

    $state = pg_ops_alert_state(function ($state) use ($key, $now, $window, &$claimed) {

        if (!pg_ops_alert_due(isset($state['sent'][$key]) ? $state['sent'][$key] : 0, $now, $window)) {
            $claimed = false;
            return $state;
        }

        $state['sent'][$key] = $now;

        return $state;
    });

    // Not claimed: another process claimed it between the two reads. No
    // state: the file cannot be kept, and a matter told again is better than
    // one never told.
    return ($state === null) || $claimed;
}

/**
 * Gives a claim back whose message could not be handed over: the matter is
 * due again after $wait seconds, not at the next tick and not a day later.
 * Only the claim taken at $now is given back.
 *
 * @param string $code
 * @param string $subject
 * @param int    $now  the moment the claim was taken with
 * @param int    $wait
 */
function pg_ops_alert_claim_back($code, $subject, $now, $wait = 3600)
{
    $key = pg_ops_alert_key($code, $subject);
    $stamp = (int) $now - pg_ops_alert_window($code) + (int) $wait;

    pg_ops_alert_state(function ($state) use ($key, $now, $stamp) {
        if ((int) ($state['sent'][$key] ?? 0) === (int) $now) {
            $state['sent'][$key] = $stamp;
        }

        return $state;
    });
}

/**
 * Raise an alert: the bell row, the device banners and the e-mail, at most
 * once per code per day - or once per code and subject per day, when a
 * subject is given (a sales channel: the site, a marketplace account, the
 * store).
 *
 * The send is claimed in the state file before anything goes out, so two
 * processes that find the same problem in the same minute send it once. When
 * the file cannot be written at all the bell row is the only record, which is
 * still once a day for every run that comes after it.
 *
 * The e-mail is queued like the rest of the site's mail (the general job sends
 * it within a minute), except for a code marked 'direct': an alert about the
 * mail itself must not wait in the queue that is failing.
 *
 * @param string $code   a key of pg_ops_alert_codes()
 * @param string $detail  what happened, in a sentence; plain text
 * @param string $subject what the alert is about, for the once-a-day rule
 * @param int    $product_id the product the bell row opens, or the connected
 *                           account of connection_stopped, or the
 *                           subscription of renewals_waiting, or the order
 *                           of marketplace_shop_off; 0 for the
 *                           code's own screen
 * @return array array('sent' => bool, 'notification_id' => int, 'email' => bool)
 */
function pg_ops_alert($code, $detail = '', $subject = '', $product_id = 0)
{
    $result = array('sent' => false, 'notification_id' => 0, 'email' => false);

    if (!pg_ops_alerts_enabled()) {
        return $result;
    }

    $codes = pg_ops_alert_codes();

    if (!isset($codes[$code])) {
        return $result;
    }

    if (!pg_ops_alert_claim($code, $subject, time())) {
        return $result;
    }

    $detail = pg_ops_alert_clean_detail($detail);
    $label = $codes[$code]['label'];

    $result['sent'] = true;

    $result['notification_id'] = (int) create_notification(array(
        'action'      => 'ops',
        'type'        => $codes[$code]['type'],
        // The detail is the row's text; a row needs a title, so an alert with
        // nothing to add carries its own code there, which the bell reads as
        // "no detail" (pg_notification_display()).
        'title'       => ($detail !== '') ? $detail : $code,
        'order_total' => $code,
        'product_id'  => ((int) $product_id > 0) ? (int) $product_id : '',
        'user'        => 'system',
    ));

    // create_notification() queues device banners for three kinds only; this
    // one asks for its own, and only when the operator wants them.
    if (($result['notification_id'] > 0) && defined('OPS_ALERT_PUSH') && OPS_ALERT_PUSH) {

        include_once(PG_FUNCTIONS_DIR . '/includes/push.php');

        if (function_exists('pg_push_enqueue_notification')) {
            // The code is what pg_ops_alert_visible() decides on.
            pg_push_enqueue_notification(array(
                'id'          => $result['notification_id'],
                'action'      => 'ops',
                'order_total' => $code,
            ));
        }
    }

    if (defined('OPS_ALERT_EMAIL') && OPS_ALERT_EMAIL) {

        $recipients = pg_ops_alert_recipients(
            defined('OPS_ALERT_RECIPIENTS') ? OPS_ALERT_RECIPIENTS : '',
            array(defined('EMAIL_ADDRESS') ? EMAIL_ADDRESS : '')
        );

        if ($recipients) {

            $site = (defined('ORGANIZATION_NAME') && (trim((string) ORGANIZATION_NAME) !== ''))
                ? (string) ORGANIZATION_NAME
                : (string) HOSTNAME_SETTING;

            // The Backup Manager's link goes only to addresses whose account
            // the backup rule allows; the rest get the alert without it.
            $backup_link = pg_ops_alert_links_backups($code);
            $batches = pg_ops_alert_email_batches(
                $recipients,
                pg_ops_alert_url($code, true, $product_id),
                $backup_link,
                $backup_link ? pg_ops_alert_recipient_roles($recipients) : array()
            );

            foreach ($batches as $batch) {
                try {
                    $sent = (bool) email(array(
                        'to'                 => $batch['to'],
                        'from_name'          => $site,
                        'from_email_address' => EMAIL_ADDRESS,
                        'subject'            => lang(array('string' => '{var:1}: {var:2}', 'vars' => array($site, $label))),
                        'format'             => 'html',
                        'body'               => pg_ops_alert_email_html($label, $detail, $batch['url']),
                        'type'               => 'system',
                        'queue'              => empty($codes[$code]['direct']),
                    ));
                } catch (\Throwable $e) {
                    $sent = false;
                }

                $result['email'] = $result['email'] || $sent;
            }
        }
    }

    // Slack, Teams and Telegram targets that carry this code, through the
    // outbound queue.
    if (function_exists('pg_notify_ops_alert')) {
        try {
            pg_notify_ops_alert($code, $detail, $product_id);
        } catch (\Throwable $e) {
            // A chat target must not stop the alert's own record.
        }
    }

    log_activity(lang(array(
        'string' => 'Operations alert: {var:1}. {var:2}',
        'vars'   => array($label, $detail),
    )), 'SYSTEM');

    return $result;
}

/**
 * The HTML body of an alert e-mail. Inline styles only: mail clients drop
 * stylesheets. email() adds the text alternative itself.
 *
 * @param string $label
 * @param string $detail plain text
 * @param string $url    absolute panel address; '' for an e-mail without
 *                       the link
 * @return string
 */
function pg_ops_alert_email_html($label, $detail, $url)
{
    $paragraph = 'font-size: 14px; margin: 0 0 12px 0;';

    return '
        <p style="font-size: 16px; font-weight: bold; margin: 0 0 12px 0;">' . h($label) . '</p>' . (($detail !== '') ? '
        <p style="' . $paragraph . '">' . h($detail) . '</p>' : '') . (((string) $url !== '') ? '
        <p style="' . $paragraph . '"><a href="' . h($url) . '">' . h(lang('Open it in the panel')) . '</a></p>' : '') . '
        <p style="font-size: 12px; color: #666666; margin: 18px 0 0 0;">' . h(lang('The same alert is sent at most once a day while the problem lasts. Alerts are set under Site Settings › Updates and maintenance › Operations alerts.')) . '</p>';
}

/**
 * The last alert of every code within the last $days days, newest first.
 *
 * @param int $days
 * @return array code => array('id' => int, 'timestamp' => int, 'detail' => string, 'label' => string, 'url' => string)
 */
function pg_ops_alert_recent($days = 7)
{
    $codes = pg_ops_alert_codes();
    $since = time() - (max(1, (int) $days) * 86400);

    $rows = db_items(
        "SELECT id, order_total AS code, title, timestamp
        FROM notifications
        WHERE
            (action = 'ops')
            AND (timestamp >= '" . (int) $since . "')
        ORDER BY timestamp DESC
        LIMIT 200");

    $recent = array();

    foreach ((array) $rows as $row) {

        $code = (string) $row['code'];

        if (isset($recent[$code]) || !isset($codes[$code])) {
            continue;
        }

        $recent[$code] = array(
            'id'        => (int) $row['id'],
            'timestamp' => (int) $row['timestamp'],
            'detail'    => ((string) $row['title'] !== $code) ? (string) $row['title'] : '',
            'label'     => $codes[$code]['label'],
            'url'       => pg_ops_alert_code_url($code, $codes),
        );
    }

    return $recent;
}

/**
 * The facts pg_ops_alert_holds() reads for alerts already sent: those the
 * caller has read, with the storage's and the security findings' own readings.
 *
 * @param array $recent pg_ops_alert_recent()
 * @param array $known  backup_age, cron, base_move: bool, or null when unknown
 * @return array fact => bool or null
 */
function pg_ops_alert_facts(array $recent, array $known)
{
    $facts = $known + array('backup_age' => null, 'cron' => null, 'storage' => null, 'security' => null, 'integrity' => null, 'base_move' => null);

    try {
        if (isset($recent['storage_unreachable']) && function_exists('pg_os_health_recent') && pg_os_ready(pg_os_settings())) {
            $storage = pg_os_health_recent(time());
            $facts['storage'] = ($storage['count'] >= pg_os_health_threshold());
        }

        if (isset($recent['security_finding']) && function_exists('pg_security_open_counts') && pg_security_finding_ready()) {
            $facts['security'] = (pg_security_alert_text(pg_security_open_counts()) !== '');
        }

        if (isset($recent['integrity'])) {
            $facts['integrity'] = pg_ops_alert_integrity_fact(json_decode((string) @file_get_contents(PG_FUNCTIONS_DIR . '/data/temp/hash_reference_state.json'), true));
        }
    } catch (\Throwable $e) {
        // A fact that cannot be read leaves its alert saying only Sent.
    }

    return $facts;
}

/**
 * Whether files still differ, by the file integrity check's last answer; null
 * while it could not compare them. Pure.
 *
 * @param mixed $state decoded hash_reference_state.json
 * @return bool|null
 */
function pg_ops_alert_integrity_fact($state)
{
    $facts = array('success' => false, 'missing_or_tampered_files' => true);
    $result = is_array($state) ? ($state['last_local_result'] ?? '') : '';

    return is_string($result) ? ($facts[$result] ?? null) : null;
}

/**
 * Whether an alert's problem still holds, from the facts of the System Status
 * reading: the code's catalogue entry 'holds' names the fact. null when the
 * code names none or the reading lacks it - the card then says only that the
 * alert was sent. Pure but for the catalogue.
 *
 * @param string $code
 * @param array  $facts fact => bool (holds) or null (cannot be told)
 * @return bool|null
 */
function pg_ops_alert_holds($code, array $facts)
{
    $codes = pg_ops_alert_codes();
    $fact = isset($codes[(string) $code]['holds']) ? (string) $codes[(string) $code]['holds'] : '';

    if (($fact === '') || !array_key_exists($fact, $facts) || ($facts[$fact] === null)) {
        return null;
    }

    return (bool) $facts[$fact];
}

/**
 * A row's state on the Alerts chip: 'open' while the problem holds,
 * 'resolved' once it is gone, 'sent' when the site cannot tell. Pure.
 *
 * @param bool|null $holds pg_ops_alert_holds()
 * @return string
 */
function pg_ops_alert_row_state($holds)
{
    if ($holds === null) {
        return 'sent';
    }

    return $holds ? 'open' : 'resolved';
}

/**
 * The state a detail row draws its dot with (pg_system_status_detail_row()):
 * the alert's tone while open, success once resolved, neutral ('') for a row
 * that only says it was sent. Pure.
 *
 * @param string $type  the catalogue's 'error' or 'warning'
 * @param string $state pg_ops_alert_row_state()
 * @return string 'fail', 'warn', 'ok' or ''
 */
function pg_ops_alert_row_dot($type, $state)
{
    if ($state === 'open') {
        return ($type === 'error') ? 'fail' : 'warn';
    }

    return ($state === 'resolved') ? 'ok' : '';
}

/**
 * The Alerts chip's colour: a warning only while one of its rows is still
 * open, calm otherwise - a record of what was sent is not a problem of now,
 * and a calm chip does not count among the card's warnings. Pure.
 *
 * @param string[] $states pg_ops_alert_row_state() of every row
 * @return string
 */
function pg_ops_alert_chip_color(array $states)
{
    return in_array('open', $states, true) ? 'fg-warning' : 'fg-secondary';
}

/**
 * Where a row of the Alerts chip links for one reader, relative to the
 * software directory: as the bell (pg_ops_alert_visible(),
 * pg_ops_alert_bell_url()), '' when the reader may not see the alert. Asked
 * when the chip is drawn, never cached with the checks, which every reader
 * shares. Pure but for the catalogue.
 *
 * @param string     $code
 * @param int|string $role
 * @param bool       $commerce_on ECOMMERCE
 * @param bool|null  $hosted      pg_hosted() when null
 * @return string
 */
function pg_ops_alert_row_href($code, $role, $commerce_on, $hosted = null)
{
    $codes = pg_ops_alert_codes();

    if (!isset($codes[(string) $code]) || !pg_ops_alert_visible($code, $role, $commerce_on)) {
        return '';
    }

    return pg_ops_alert_bell_url((string) $code, $role, 0, false, $hosted);
}

// ----------------------------------------------------------------------------
// The checks
// ----------------------------------------------------------------------------

/**
 * Whether the newest backup is old enough to be told about.
 *
 * The age is judged by pg_backup_age_state(), as on the System Status tile:
 * more than a month old. A weekly schedule that missed a run or two is not
 * worth an e-mail. A site that has never been backed up is not told so every
 * day - System Status says it - because that is a setting nobody made, not
 * something that broke.
 *
 * @param int $newest unix time of the newest backup, 0 for none
 * @param int $now
 * @return bool
 */
function pg_ops_backup_stale($newest, $now)
{
    return (pg_backup_age_state($newest, $now) === 'warn');
}

/**
 * Since when the site has been without a recent whole backup: the last one's
 * time once it is stale (pg_ops_backup_stale()). A site that never had one
 * counts from its first try, when a try was made and never finished. Pure.
 *
 * @param int $newest unix time of the newest whole backup, 0 for none
 * @param int $tried  when the unfinished backup was first tried, 0 for none
 * @param int $now
 * @return int 0 when there is nothing to tell
 */
function pg_ops_backup_gap($newest, $tried, $now)
{
    $since = ((int) $newest > 0) ? (int) $newest : (int) $tried;

    return pg_ops_backup_stale($since, $now) ? $since : 0;
}

/**
 * The scheduled jobs that stopped running, by key.
 *
 * Reads the catalogue's stale_after exactly as System Status does, with three
 * differences that keep an e-mail from repeating something nobody can act on:
 *
 * - The general job comes first. When it has stopped it is the only answer:
 *   the jobs it runs stopped because it did.
 * - A job counts only while somebody still expects it to run: an inline job
 *   when it is switched on (the mail pass always is), a dispatched job when
 *   it is selected for the general job - or, while dispatching is off, when it
 *   must have a schedule of its own.
 * - A job silent for more than a week past its limit has been retired, not
 *   broken; the tile keeps saying so, the alert stops after that week.
 * - A job whose own setting stops it (pg_cron_job_active()) is never
 *   started by the dispatcher and ends at once from its own crontab line, so
 *   it never records a run: switched off, not stopped.
 *
 * A job that has never recorded a run is not a failure, as on the tile.
 *
 * @param array $jobs             pg_cron_jobs()
 * @param array $runs             pg_cron_health_last_runs(): key => unix time
 * @param int   $now
 * @param array $dispatched       pg_cron_dispatch_list()
 * @param bool  $dispatch_enabled JOB_DISPATCH_ENABLED
 * @param array $inactive         pg_cron_inactive_jobs()
 * @return array keys of the stopped jobs, in catalogue order
 */
function pg_ops_cron_stalled(array $jobs, array $runs, $now, array $dispatched, $dispatch_enabled, array $inactive = array())
{
    $retired_after = 604800;

    $silent = function ($key) use ($jobs, $runs, $now, $retired_after) {

        $last = isset($runs[$key]) ? (int) $runs[$key] : 0;
        $limit = isset($jobs[$key]['stale_after']) ? (int) $jobs[$key]['stale_after'] : 0;

        if (($last < 1) || ($limit < 1)) {
            return false;
        }

        $age = (int) $now - $last;

        return ($age > $limit) && ($age <= ($limit + $retired_after));
    };

    if (isset($jobs['job']) && $silent('job')) {
        return array('job');
    }

    $stalled = array();

    foreach ($jobs as $key => $job) {

        if (($key === 'job') || !$silent($key) || !pg_ops_cron_expected($key, $job, $dispatched, $dispatch_enabled, $inactive)) {
            continue;
        }

        $stalled[] = $key;
    }

    return $stalled;
}

/**
 * Whether somebody still expects a job of the catalogue to run: an inline
 * job when it is switched on (the mail pass always is), a dispatched job when
 * it is selected for the general job - or, while dispatching is off, when it
 * must have a schedule of its own - and never a job whose own setting stops
 * it (pg_cron_job_active()). Pure.
 *
 * @param string $key
 * @param array  $job              its pg_cron_jobs() entry
 * @param array  $dispatched       pg_cron_dispatch_list()
 * @param bool   $dispatch_enabled JOB_DISPATCH_ENABLED
 * @param array  $inactive         pg_cron_inactive_jobs()
 * @return bool
 */
function pg_ops_cron_expected($key, array $job, array $dispatched, $dispatch_enabled, array $inactive = array())
{
    if (in_array($key, $inactive, true)) {
        return false;
    }

    if (!empty($job['inline'])) {

        // The mail queue and mailbox passes have no switch: job.php runs
        // them on every tick.
        return empty($job['dispatch']) || in_array($key, $dispatched, true);
    }

    if (!empty($job['dispatch']) && $dispatch_enabled) {
        return in_array($key, $dispatched, true);
    }

    return true;
}

/**
 * What stopped scheduled jobs cost the System Status figure beyond the
 * Scheduled Tasks check's own weight, which the check charges once while
 * any job on it has stopped.
 *
 * The general job runs every other job, the backups and the operations
 * checks; when it stops, the site loses all of them at once. Charged as one
 * failed check among the others, it moved the figure by two points, and a
 * site whose jobs had all been silent for a week read 98. So:
 *
 * - A stopped general job is a failure of its own, at $general_weight.
 * - Every stopped job behind it, past the first that the check's own weight
 *   already covers, weighs as a failed check does: $weight each.
 *
 * Each extra weight is a check that ran and failed, so it is added to the
 * weight that ran as well as to the penalty; with every job fresh nothing is
 * added and the figure is as it was.
 *
 * Stopped means what the alert reads (pg_ops_cron_stalled()): a recorded
 * finish older than the job's stale_after, for a job somebody still expects
 * (pg_ops_cron_expected()). Two differences: the jobs behind a stopped
 * general job are counted, as they stopped with it, and a job silent for
 * more than a week past its limit still counts, as the tile keeps saying so.
 * Never run is no failure, as on the tile. Pure.
 *
 * @param array $jobs             pg_cron_jobs()
 * @param array $runs             pg_cron_health_last_runs(): key => unix time
 * @param int   $now
 * @param array $dispatched       pg_cron_dispatch_list()
 * @param bool  $dispatch_enabled JOB_DISPATCH_ENABLED
 * @param array $inactive         pg_cron_inactive_jobs()
 * @param int   $weight           the Scheduled Tasks check's weight
 * @param int   $general_weight   the general job's own weight
 * @return array 'general' => bool, 'behind' => keys of the other stopped
 *               jobs in catalogue order, 'extra' => int weight to add to the
 *               penalty and to the weight that ran
 */
function pg_ops_cron_score_charge(array $jobs, array $runs, $now, array $dispatched, $dispatch_enabled, array $inactive, $weight, $general_weight)
{
    $stopped = function ($key) use ($jobs, $runs, $now) {

        $last = isset($runs[$key]) ? (int) $runs[$key] : 0;
        $limit = isset($jobs[$key]['stale_after']) ? (int) $jobs[$key]['stale_after'] : 0;

        return ($last > 0) && ($limit > 0) && (((int) $now - $last) > $limit);
    };

    $general = isset($jobs['job']) && $stopped('job');
    $behind = array();

    foreach ($jobs as $key => $job) {

        if (($key !== 'job') && $stopped($key) && pg_ops_cron_expected($key, $job, $dispatched, $dispatch_enabled, $inactive)) {
            $behind[] = $key;
        }
    }

    $extra = ($general ? (int) $general_weight : 0)
        + (max(0, count($behind) - 1) * (int) $weight);

    return array('general' => $general, 'behind' => $behind, 'extra' => $extra);
}

/**
 * A moment as an alert's detail names it. The detail is stored once and read
 * for months, by every reader, so it carries the day and hour in the site's
 * zone, never a time counted from the day of the alert.
 *
 * @param int $timestamp
 * @return string plain text
 */
function pg_ops_alert_moment($timestamp)
{
    return get_absolute_time(array('timestamp' => (int) $timestamp, 'format' => 'plain_text', 'timezone_type' => 'site'));
}

/**
 * The detail of backup_stale.
 *
 * @param int $newest unix time of the newest backup
 * @return string
 */
function pg_ops_backup_stale_text($newest)
{
    return lang(array(
        'string' => 'The most recent backup was written {var:1}.',
        'vars'   => array(pg_ops_alert_moment($newest)),
    ));
}

/**
 * The detail of cron_stalled: the stopped jobs, each with when it last
 * finished.
 *
 * @param array $stalled job keys, pg_ops_cron_stalled()
 * @param array $jobs    pg_cron_jobs()
 * @param array $runs    key => unix time of the last finished run
 * @return string
 */
function pg_ops_cron_stalled_text(array $stalled, array $jobs, array $runs)
{
    $names = array();

    foreach ($stalled as $key) {
        $names[] = lang(array(
            'string' => '{var:1} (last finished {var:2})',
            'vars'   => array($jobs[$key]['label'], pg_ops_alert_moment($runs[$key])),
        ));
    }

    return lang(array(
        'string' => 'Stopped: {var:1}.',
        'vars'   => array(implode(', ', $names)),
    ));
}

/**
 * Backups: a newest backup more than a month old, told once until a whole
 * backup ends the gap.
 *
 * A failed run and a failed remote copy are told by the backup itself, at the
 * moment they happen (auto_backup.php, pg_backup_remote_record()).
 *
 * @param int $now
 * @return string the code of the problem found, '' for none
 */
function pg_ops_alerts_check_backup($now)
{
    // Parts of a backup nothing goes on with, also once the job is off.
    pg_backup_parts_sweep($now);

    // Switched off in config.php: a decision, not a fault.
    if (defined('SOFTWARE_AUTO_BACKUP') && (SOFTWARE_AUTO_BACKUP == false)) {
        return '';
    }

    // Taken out of the general job's list, with no schedule of its own that
    // still runs it: switched off as well.
    $jobs = pg_cron_jobs();
    $runs = pg_cron_health_last_runs();
    $last = isset($runs['auto_backup']) ? (int) $runs['auto_backup'] : 0;

    if (!pg_ops_cron_expected('auto_backup', $jobs['auto_backup'], pg_cron_dispatch_list(), defined('JOB_DISPATCH_ENABLED') && JOB_DISPATCH_ENABLED, pg_cron_inactive_jobs())
        && (($now - $last) > PG_BACKUP_WARN_AGE)) {
        return '';
    }

    $found = pg_backup_newest();
    $unfinished = pg_backup_unfinished();
    $since = pg_ops_backup_gap($found['newest'], ($unfinished !== null) ? $unfinished['since'] : 0, $now);

    if ($since === 0) {
        return '';
    }

    // Told once for a gap: again only after a whole backup has ended it.
    if (pg_ops_alert_last_sent('backup_stale') <= $since) {
        pg_ops_alert('backup_stale', trim((($found['newest'] > 0) ? pg_ops_backup_stale_text($found['newest']) : lang('No backup has been finished yet.'))
            . ' ' . pg_backup_unfinished_text($unfinished)));
    }

    return 'backup_stale';
}

/**
 * Scheduled tasks: the jobs that used to finish and no longer do.
 *
 * Cheap enough for any request - one read of cron_runs - which is why System
 * Status calls it too: the general job cannot report its own death.
 *
 * @param int $now
 * @return string the code of the problem found, '' for none; pg_ops_alert()
 *                decides whether it is told again
 */
function pg_ops_alerts_check_cron($now)
{
    // Completion markers in place of the dispatcher's per-tick stamps.
    $runs = pg_cron_health_last_runs();

    if ($runs === null) {
        return '';
    }

    $jobs = pg_cron_jobs();

    $stalled = pg_ops_cron_stalled(
        $jobs,
        $runs,
        $now,
        pg_cron_dispatch_list(),
        (defined('JOB_DISPATCH_ENABLED') && JOB_DISPATCH_ENABLED),
        pg_cron_inactive_jobs()
    );

    if (!$stalled) {
        return '';
    }

    $detail = pg_ops_cron_stalled_text($stalled, $jobs, $runs);

    // The general job names the part its last tick ended in, when one did
    // (includes/fn/job_parts.php).
    $stop = ($stalled === array('job')) ? pg_job_stop_now() : null;

    if ($stop !== null) {
        $detail .= ' ' . pg_job_stop_text($stop);
    }

    pg_ops_alert('cron_stalled', $detail);

    return 'cron_stalled';
}

/**
 * Whether the integrity check finds files that differ from the release.
 *
 * check_directory_file_integrity() reads its paths relative to the working
 * directory, which is the software directory for a panel request and anything
 * at all for a crontab entry, so the check runs from there and the directory
 * is put back. It keeps its own answer for an hour, so asking from every pass
 * hashes the files at most once an hour, as the dashboard already does.
 *
 * @return bool false also while it cannot tell: in development mode, between
 *              an update's files and its database, and while files are written
 */
function pg_ops_integrity_differs()
{
    // The working tree of a development copy differs from every release.
    if (pg_ops_alert_silenced('integrity', pg_development_mode()) || !function_exists('check_directory_file_integrity')) {
        return false;
    }

    // Between an update's file replacement and its database upgrade the new
    // files sit under the old version's number, and the check would compare
    // them with the old release: a false alert that would also use up the
    // day's slot a real one needs.
    if (function_exists('pg_schema_upgrade_pending') && pg_schema_upgrade_pending()) {
        return false;
    }

    // The same while an update, a repair or a rollback writes the files,
    // before the build file names the new build: half the files are the new
    // build's and the check would report hundreds as missing or tampered.
    if (function_exists('pg_update_replacing_active') && pg_update_replacing_active()) {
        return false;
    }

    $previous = getcwd();

    if (!@chdir(PG_FUNCTIONS_DIR)) {
        return false;
    }

    try {
        $answer = check_directory_file_integrity();
    } finally {
        if ($previous !== false) {
            @chdir($previous);
        }
    }

    return $answer === 'missing_or_tampered_files';
}

/**
 * Software files: the check found files that differ from the release. The
 * Site keeper's emergency step, where a person allowed it, is bound to this
 * alert and is taken once the files are at rest.
 *
 * @param int $now
 * @return string the code of the problem found, '' for none; pg_ops_alert()
 *                decides whether it is told again
 */
function pg_ops_alerts_check_integrity($now)
{
    // An emergency step that waited at an earlier pass is looked at again,
    // whatever this pass finds.
    pg_ops_alert_emergency('integrity', $now);

    if (!pg_ops_integrity_differs()) {
        return '';
    }

    $state = json_decode((string) @file_get_contents(PG_FUNCTIONS_DIR . '/data/temp/hash_reference_state.json'), true);

    $told = pg_ops_alert('integrity', lang('Files that do not match the released version of the software were found. The list is in the activity log; Repair Software puts the released files back.')
        . (!empty($state['older_list']) ? ' ' . pg_integrity_older_list_text() : ''));

    if ($told['sent']) {
        pg_ops_alert_emergency('integrity', $now, true);
    }

    return 'integrity';
}

/**
 * Hands a raised alert to the Site keeper's emergency step, its module loaded
 * only on a site whose keeper is at work. The step may have to wait, while
 * files are still being written; it is then tried again at each pass until
 * it was taken, is no longer needed or cannot be taken.
 *
 * @param string $code
 * @param int    $now
 * @param bool   $raised the alert was raised just now; false tries only a
 *                       step that waits
 */
function pg_ops_alert_emergency($code, $now, $raised = false)
{
    $state = pg_ops_alert_state();
    $since = (int) ($state['emergency'][$code] ?? 0);

    if (!$raised && ($since <= 0)) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');
    $since = $raised ? (int) $now : $since;
    $wait = false;

    if (pg_site_keeper_works()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_emergency.php');

        $wait = ws_keeper_emergency($code, function () use ($now, $since) {
            return pg_ops_integrity_sure($now, $since);
        }, $now)['why'] === 'wait';
    }

    if ($wait || isset($state['emergency'][$code])) {
        pg_ops_alert_state(function ($state) use ($code, $since, $wait) {
            unset($state['emergency'][$code]);

            return $wait ? array('emergency' => array($code => $since) + (array) ($state['emergency'] ?? array())) + $state : $state;
        });
    }
}

/**
 * How sure the integrity alert is, for a step that closes the site. The files
 * are read again, as the hour's kept answer may be older than a repair, but
 * not while somebody still writes them: half a copy matches no build.
 *
 * @param int $now
 * @param int $since when the alert was raised
 * @return string '' it is over | so | wait | unsure (it waited long enough
 *                and a person has to look)
 */
function pg_ops_integrity_sure($now, $since)
{
    $late = ($now - $since) >= PG_OPS_EMERGENCY_WAIT_MAX;
    $writing = (function_exists('pg_schema_upgrade_pending') && pg_schema_upgrade_pending())
        || (function_exists('pg_update_replacing_active') && pg_update_replacing_active())
        || (($now - pg_integrity_last_written($now)) < PG_OPS_EMERGENCY_REST);

    if ($writing && !$late) {
        return 'wait';
    }

    pg_integrity_look_again();

    if (!pg_ops_integrity_differs()) {
        return '';
    }

    $state = json_decode((string) @file_get_contents(PG_FUNCTIONS_DIR . '/data/temp/hash_reference_state.json'), true);

    // Compared with a list that may be of an older build.
    if (!$writing && empty($state['older_list'])) {
        return 'so';
    }

    return $late ? 'unsure' : 'wait';
}

/**
 * The last $bytes of a file, from the first whole line on.
 *
 * @param string $path
 * @param int    $bytes
 * @return string '' when the file cannot be read
 */
function pg_ops_read_tail($path, $bytes)
{
    $size = @filesize($path);

    if (($size === false) || ($size < 1)) {
        return '';
    }

    $handle = @fopen($path, 'rb');

    if ($handle === false) {
        return '';
    }

    $offset = max(0, (int) $size - (int) $bytes);

    fseek($handle, $offset);

    $text = (string) stream_get_contents($handle);

    fclose($handle);

    // The first line of a tail is cut somewhere in its middle.
    if ($offset > 0) {
        $break = strpos($text, "\n");
        $text = ($break === false) ? '' : (string) substr($text, $break + 1);
    }

    return $text;
}

/**
 * How many entries of the PHP error log were written since $since, and the
 * message written most often among them.
 *
 * One entry a line, "[Y-m-d H:i:s] {json}" (pg_error_format_line()), the time
 * in the site's zone - the zone this request runs in as well. A line that does
 * not start that way is not an entry and is skipped.
 *
 * @param string $text
 * @param int    $since unix time
 * @return array array('count' => int, 'top' => string, 'top_count' => int)
 */
function pg_ops_error_lines_since($text, $since)
{
    $found = array('count' => 0, 'top' => '', 'top_count' => 0);
    $messages = array();

    foreach (preg_split('/\r?\n/', (string) $text) as $line) {

        if (preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] (.*)$/', $line, $parts) !== 1) {
            continue;
        }

        $stamp = strtotime($parts[1]);

        if (($stamp === false) || ($stamp < (int) $since)) {
            continue;
        }

        $found['count']++;

        $entry = json_decode($parts[2], true);
        $message = (is_array($entry) && isset($entry['message'])) ? trim((string) $entry['message']) : '';

        if ($message === '') {
            continue;
        }

        $key = mb_substr($message, 0, 200, 'UTF-8');
        $messages[$key] = isset($messages[$key]) ? ($messages[$key] + 1) : 1;

        // The first message to reach the highest count wins a tie.
        if ($messages[$key] > $found['top_count']) {
            $found['top'] = $key;
            $found['top_count'] = $messages[$key];
        }
    }

    return $found;
}

/**
 * What the error alert says: how many errors, and the most frequent of them.
 *
 * @param array $found  'count', 'top' and 'top_count' of
 *                      pg_ops_error_lines_since()
 * @return string
 */
function pg_ops_error_spike_text($found)
{
    if ($found['top'] === '') {
        return lang(array('string' => 'PHP errors recorded in the last hour: {var:1}.', 'vars' => (int) $found['count']));
    }

    return lang(array(
        'string' => 'PHP errors recorded in the last hour: {var:1}. The most frequent ({var:2} time{suffix:2}): {var:3}',
        'vars'   => array((int) $found['count'], (int) $found['top_count'], $found['top']),
        'suffix' => array('', ((int) $found['top_count'] === 1) ? '' : 's'),
    ));
}

/**
 * Errors: more PHP errors in the last hour than the setting allows.
 *
 * The last megabyte of the log, and of its previous file when that was
 * written to within the hour (the log rotates at 5 MB). An hour that wrote
 * more than a megabyte of errors is past any threshold anyway.
 *
 * @param int $now
 * @return string the code of the problem found, '' for none; pg_ops_alert()
 *                decides whether it is told again
 */
function pg_ops_alerts_check_errors($now)
{
    $limit = pg_ops_alert_thresholds()['error_rate'];

    if (($limit < 1) || !function_exists('pg_error_log_path')) {
        return '';
    }

    $since = (int) $now - 3600;
    $path = pg_error_log_path();
    $text = '';

    foreach (array($path . '.1', $path) as $file) {
        if (is_file($file) && ((int) @filemtime($file) >= $since)) {
            $text .= pg_ops_read_tail($file, 1048576) . "\n";
        }
    }

    $found = pg_ops_error_lines_since($text, $since);

    if ($found['count'] < $limit) {
        return '';
    }

    pg_ops_alert('error_spike', pg_ops_error_spike_text($found));

    return 'error_spike';
}

/**
 * Whether the free space on a disk is too low: under the floor (1 GB) or
 * under the given share of the disk.
 *
 * @param float|int|false $free    bytes, false when unknown
 * @param float|int|false $total   bytes, false when unknown
 * @param int             $percent 0 switches the check off
 * @param float|int       $floor   bytes
 * @return bool
 */
function pg_ops_disk_low($free, $total, $percent, $floor = 1073741824)
{
    if (((int) $percent < 1) || !is_numeric($free) || ((float) $free < 0)) {
        return false;
    }

    if ((float) $free < (float) $floor) {
        return true;
    }

    return is_numeric($total) && ((float) $total > 0) && (((float) $free * 100) < ((float) $total * (int) $percent));
}

/**
 * Disk: the disk that holds data/ (backups, uploads, the database dump of a
 * backup run, the error log) is running out.
 *
 * disk_free_space() is among the functions shared hosts switch off; then
 * there is nothing to read and nothing is said.
 *
 * @param int $now
 * @return string the code of the problem found, '' for none; pg_ops_alert()
 *                decides whether it is told again
 */
function pg_ops_alerts_check_disk($now)
{
    $percent = pg_ops_alert_thresholds()['disk_percent'];

    if (($percent < 1) || !function_exists('disk_free_space') || !function_exists('disk_total_space')) {
        return '';
    }

    $free = @disk_free_space(PG_FUNCTIONS_DIR . '/data');
    $total = @disk_total_space(PG_FUNCTIONS_DIR . '/data');

    if (!pg_ops_disk_low($free, $total, $percent)) {
        return '';
    }

    pg_ops_alert('disk_low', lang(array(
        'string' => '{var:1} free of {var:2} on the disk that holds the site\'s data.',
        'vars'   => array(convert_bytes_to_string((float) $free, 1), is_numeric($total) ? convert_bytes_to_string((float) $total, 1) : '?'),
    )));

    return 'disk_low';
}

/**
 * Mail: messages of the last day that the queue could not send - given up,
 * failed at least once and waiting to be tried again, or refused where they
 * were sent at once and kept (pg_mail_keep_refused()).
 *
 * @param int $now
 * @return string the code of the problem found, '' for none; pg_ops_alert()
 *                decides whether it is told again
 */
function pg_ops_alerts_check_mail($now)
{
    $limit = pg_ops_alert_thresholds()['mail_failures'];

    if (($limit < 1) || !function_exists('pg_mail_queue_ready') || !pg_mail_queue_ready()) {
        return '';
    }

    // Those a stopped connected account refused have the alert of that stop.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/connect_stopped.php');

    $row = db_item(
        "SELECT COUNT(*) AS total, MAX(id) AS last_id
        FROM mail_outbox
        WHERE
            ((status = 'failed') OR ((status = 'queued') AND (attempts > 0)))
            AND (created_at >= '" . ((int) $now - 86400) . "')" . pg_connect_stopped_mail_sql());

    $total = is_array($row) ? (int) $row['total'] : 0;

    if ($total < $limit) {
        return '';
    }

    $error = (string) db_value("SELECT last_error FROM mail_outbox WHERE id = '" . (int) $row['last_id'] . "'");

    pg_ops_alert('mail_failures', lang(array(
        'string' => '{var:1} e-mail(s) of the last day could not be sent. The last error: {var:2}',
        'vars'   => array($total, ($error !== '') ? $error : '-'),
    )));

    return 'mail_failures';
}

/**
 * Mail reputation: the bounce or complaint rate of the last 7 days over the
 * limits mailbox providers throttle at (5 % bounces, 0.3 % complaints), once
 * at least PG_MAIL_REPUTATION_MIN_SENDS were sent. Before the bounce table
 * exists nothing is counted, so nothing is told.
 *
 * @param int $now
 * @return string the code of the problem found, '' for none; pg_ops_alert()
 *                decides whether it is told again
 */
function pg_ops_alerts_check_mail_reputation($now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_domain_health.php');

    if (!function_exists('pg_mail_bounces_ready') || !pg_mail_bounces_ready()) {
        return '';
    }

    $counts = pg_mail_reputation_counts($now);
    $rates = pg_mail_reputation_rates($counts['sent'], $counts['bounces'], $counts['complaints']);

    if (!$rates['over']) {
        return '';
    }

    pg_ops_alert('mail_reputation', lang(array(
        'string' => 'Last 7 days, {var:1} e-mail(s) sent: {var:2}. Mailbox providers may send the site\'s mail to spam.',
        'vars'   => array($rates['sent'], implode(', ', pg_mail_reputation_alert_parts($rates))),
    )));

    return 'mail_reputation';
}

/**
 * Webhooks: an event address that stopped answering and is no longer tried.
 *
 * The dispatcher marks a subscription failing after six failures in a row and
 * stops sending to it; from outside that looks like a quiet week.
 *
 * @param int $now
 * @return string the code of the problem found, '' for none; pg_ops_alert()
 *                decides whether it is told again
 */
function pg_ops_alerts_check_webhooks($now)
{
    if (!pg_schema_has('api_webhooks')) {
        return '';
    }

    $total = (int) db_value("SELECT COUNT(*) FROM api_webhooks WHERE status = 'failing'");

    if ($total < 1) {
        return '';
    }

    $urls = db_values("SELECT url FROM api_webhooks WHERE status = 'failing' ORDER BY id ASC LIMIT 3");

    pg_ops_alert('webhook_failing', lang(array(
        'string' => '{var:1} event address(es) stopped answering and are no longer sent to: {var:2}',
        'vars'   => array($total, implode(', ', array_map('pg_ops_alert_mask_url', (array) $urls))),
    )));

    return 'webhook_failing';
}

/**
 * The config_text row that holds the fingerprints the last sent
 * security_finding alert covered.
 */
const PG_SECURITY_ALERT_TOLD = 'security_alert_told';

/**
 * Security Scan: an open finding of critical or high severity
 * (includes/fn/security_scan_section.php) that has not been told yet. A
 * finding is told once: after an alert is really sent the row
 * PG_SECURITY_ALERT_TOLD holds the fingerprints of every open high or
 * critical finding of that moment, and a pass sends only when one open
 * finding is not in it (pg_security_alert_new()). A pass held back by the
 * once-a-day rule leaves the told set as it is, so the new finding goes out
 * with the next pass that may send. A told finding that is no longer open
 * leaves the set at every pass, so one that comes back is new again.
 *
 * @param int $now
 * @return string the code when a new finding was found, '' for none;
 *                pg_ops_alert() decides whether it is sent now
 */
function pg_ops_alerts_check_security($now)
{
    // A development copy differs from the release, so the scan's file rules
    // find it every day; the findings stay on the scan's own screen. Nothing
    // is written either, so they are told once when the mode is turned off.
    if (pg_ops_alert_silenced('security_finding', pg_development_mode())) {
        return '';
    }

    if (!function_exists('pg_security_open_counts') || !pg_security_finding_ready()) {
        return '';
    }

    $rows = db_items(
        "SELECT fingerprint, first_seen FROM security_finding
        WHERE (state = '" . PG_SECURITY_STATE_OPEN . "') AND (severity >= '" . PG_SECURITY_SEVERITY_HIGH . "') AND " . pg_security_problem_kinds_sql() . "
        ORDER BY id"
    );

    $open = array();

    foreach ((array) $rows as $row) {
        $open[(string) $row['fingerprint']] = (int) $row['first_seen'];
    }

    $told = pg_security_alert_told_parse(pg_config_text(PG_SECURITY_ALERT_TOLD));

    if ($told === null) {
        // The first pass after the update: what the alert before it covered
        // counts as told, so the same findings are not sent again.
        $told = array_values(array_diff(array_keys($open), pg_security_alert_new($open, null, pg_ops_alert_last_sent('security_finding'))));
        pg_config_text_save(PG_SECURITY_ALERT_TOLD, pg_security_alert_told_value($told));
    } else {
        $kept = pg_security_alert_told_open($told, $open);

        if ($kept !== $told) {
            pg_config_text_save(PG_SECURITY_ALERT_TOLD, pg_security_alert_told_value($kept));
            $told = $kept;
        }
    }

    $new = pg_security_alert_new($open, $told, 0);

    if (empty($new)) {
        return '';
    }

    $sent = pg_ops_alert('security_finding', pg_security_alert_text(pg_security_open_counts(), count($new)));

    if (!empty($sent['sent'])) {
        pg_config_text_save(PG_SECURITY_ALERT_TOLD, pg_security_alert_told_value(array_keys($open)));
    }

    return 'security_finding';
}

/**
 * The open high or critical findings not told yet, in the order given. With
 * no told row yet (the first pass after the update) a finding first seen no
 * later than the code's last alert counts as told; with no earlier alert
 * every open one is new. Pure.
 *
 * @param array      $open      fingerprint => first_seen of the open high or
 *                              critical findings
 * @param array|null $told      the told fingerprints, null when no row is stored
 * @param int        $last_sent pg_ops_alert_last_sent('security_finding'), 0 for never
 * @return string[]
 */
function pg_security_alert_new(array $open, $told, $last_sent)
{
    $new = array();
    $told_keys = is_array($told) ? array_flip($told) : array();

    foreach ($open as $fingerprint => $first_seen) {
        $fingerprint = (string) $fingerprint;

        if ($told === null) {
            if (((int) $last_sent > 0) && ((int) $first_seen <= (int) $last_sent)) {
                continue;
            }
        } elseif (isset($told_keys[$fingerprint])) {
            continue;
        }

        $new[] = $fingerprint;
    }

    return $new;
}

/**
 * The told fingerprints that are still open: one gone, quarantined, ignored
 * or below high leaves the set, so it is new when it is open again. Pure.
 *
 * @param string[] $told
 * @param array    $open fingerprint => first_seen
 * @return string[]
 */
function pg_security_alert_told_open(array $told, array $open)
{
    $kept = array();

    foreach ($told as $fingerprint) {
        if (isset($open[$fingerprint])) {
            $kept[] = $fingerprint;
        }
    }

    return $kept;
}

/**
 * The told set read from its row: null for no row, an empty set for a row
 * that cannot be read; only 40-hex fingerprints are kept. Pure.
 *
 * @param string $value
 * @return string[]|null
 */
function pg_security_alert_told_parse($value)
{
    if ((string) $value === '') {
        return null;
    }

    $list = json_decode((string) $value, true);
    $told = array();

    foreach (is_array($list) ? $list : array() as $fingerprint) {
        if (is_string($fingerprint) && preg_match('/^[0-9a-f]{40}$/', $fingerprint)) {
            $told[$fingerprint] = true;
        }
    }

    return array_keys($told);
}

/**
 * The told set as its row's value: a JSON list, never '' (an empty set is
 * '[]', so the first-pass rule runs once), cut to what the TEXT column takes
 * (1,500 fingerprints; one past the cut may be told again). Pure.
 *
 * @param string[] $told
 * @return string
 */
function pg_security_alert_told_value(array $told)
{
    return json_encode(array_slice(array_values(array_unique(array_map('strval', $told))), 0, 1500));
}

/**
 * Whether an alert is kept quiet: in development mode the file integrity
 * check, the Security Scan and the maintenance scan raise none, as a
 * checkout under development differs from the release every day. Every other alert stays. Pure.
 *
 * @param string $code        an alert code
 * @param bool   $development pg_development_mode()
 * @return bool
 */
function pg_ops_alert_silenced($code, $development)
{
    return $development && in_array($code, array('integrity', 'security_finding', 'maintenance_scan'), true);
}

/**
 * Object storage: calls of the last hour that could not reach the store
 * (pg_os_health_recent()), counted while a store is set up and switched on.
 *
 * @param int $now
 * @return string the code of the problem found, '' for none; pg_ops_alert()
 *                decides whether it is told again
 */
function pg_ops_alerts_check_storage($now)
{
    if (!function_exists('pg_os_health_recent') || !pg_os_ready(pg_os_settings())) {
        return '';
    }

    $recent = pg_os_health_recent($now);

    if ($recent['count'] < pg_os_health_threshold()) {
        return '';
    }

    pg_ops_alert('storage_unreachable', lang(array(
        'string' => '{var:1} call(s) to the object storage failed in the last hour. The last one: {var:2}',
        'vars'   => array($recent['count'], $recent['message']),
    )));

    return 'storage_unreachable';
}

/**
 * The host whose certificate is checked: the site's host name without its
 * port, lower case. '' for a name that has no public certificate to check -
 * an IP address, localhost, a name without a dot.
 *
 * @param string $hostname HOSTNAME_SETTING
 * @return string
 */
function pg_ops_certificate_host($hostname)
{
    $host = strtolower(trim((string) $hostname));

    if (($host === '') || (strpos($host, '[') === 0)) {
        return '';
    }

    $colon = strrpos($host, ':');

    if ($colon !== false) {
        $host = substr($host, 0, $colon);
    }

    if ((filter_var($host, FILTER_VALIDATE_IP) !== false) || (strpos($host, '.') === false) || (substr($host, -10) === '.localhost')) {
        return '';
    }

    return (preg_match('/^[a-z0-9.-]+$/', $host) === 1) ? $host : '';
}

/**
 * What a certificate's end date means at $now: 'ok', 'expiring' (within
 * $days), 'expired', or 'unknown' when it could not be read.
 *
 * @param int $ends unix time, 0 for unknown
 * @param int $now
 * @param int $days
 * @return string
 */
function pg_ops_certificate_state($ends, $now, $days)
{
    $ends = (int) $ends;

    if ($ends < 1) {
        return 'unknown';
    }

    if ($ends <= (int) $now) {
        return 'expired';
    }

    return (($ends - (int) $now) < ((int) $days * 86400)) ? 'expiring' : 'ok';
}

/**
 * The public key a certificate carries: its type, its curve for an EC key,
 * its size in bits.
 *
 * @param mixed $certificate an X.509 certificate as openssl_x509_read()
 *                           accepts it (PEM text or the captured object)
 * @return array array('type' => 'ec'|'rsa'|'other'|'', 'curve' => string,
 *               'bits' => int); type '' when the key could not be read
 */
function pg_ops_certificate_key($certificate)
{
    $key = array('type' => '', 'curve' => '', 'bits' => 0);

    if (!function_exists('openssl_pkey_get_public') || !function_exists('openssl_pkey_get_details')) {
        return $key;
    }

    $public = @openssl_pkey_get_public($certificate);
    $details = $public ? @openssl_pkey_get_details($public) : false;

    if (!is_array($details) || !isset($details['type'])) {
        return $key;
    }

    $key['bits'] = isset($details['bits']) ? (int) $details['bits'] : 0;

    if (defined('OPENSSL_KEYTYPE_EC') && ((int) $details['type'] === OPENSSL_KEYTYPE_EC)) {
        $key['type'] = 'ec';
        $key['curve'] = isset($details['ec']['curve_name']) ? (string) $details['ec']['curve_name'] : '';
    } elseif ((int) $details['type'] === OPENSSL_KEYTYPE_RSA) {
        $key['type'] = 'rsa';
    } else {
        $key['type'] = 'other';
    }

    return $key;
}

/**
 * Whether a key (pg_ops_certificate_key()) is on the P-256 curve, by either
 * of the names OpenSSL gives it. Pure.
 *
 * @param array $key
 * @return bool
 */
function pg_ops_certificate_key_p256(array $key)
{
    return isset($key['type'], $key['curve'])
        && ($key['type'] === 'ec')
        && in_array(strtolower((string) $key['curve']), array('prime256v1', 'secp256r1', 'p-256'), true);
}

/**
 * A key identifier as upper-case hex without separators: the subject key
 * identifier as OpenSSL prints it ("AB:CD:…"), or the authority key
 * identifier, which OpenSSL 1.1 prints as "keyid:AB:CD:…" with more lines
 * after it. Pure.
 *
 * @param string $text
 * @return string '' for none
 */
function pg_ops_certificate_key_id($text)
{
    $text = (string) $text;

    if (preg_match('/keyid:([0-9A-Fa-f:]+)/', $text, $match)) {
        $text = $match[1];
    } else {
        $text = (string) strtok($text, "\r\n");
    }

    return strtoupper((string) preg_replace('/[^0-9A-Fa-f]/', '', $text));
}

/**
 * Whether $parent, as openssl_x509_parse() gives it, is the certificate
 * that issued $child: its subject is the child's issuer and, when both carry
 * the identifiers, its subject key is the child's authority key - which
 * tells apart two roots of the same name. Pure.
 *
 * @param array $child
 * @param array $parent
 * @return bool
 */
function pg_ops_certificate_issued_by(array $child, array $parent)
{
    if (!isset($child['issuer'], $parent['subject']) || !is_array($child['issuer']) || ($child['issuer'] != $parent['subject'])) {
        return false;
    }

    $authority = isset($child['extensions']['authorityKeyIdentifier']) ? pg_ops_certificate_key_id($child['extensions']['authorityKeyIdentifier']) : '';
    $subject = isset($parent['extensions']['subjectKeyIdentifier']) ? pg_ops_certificate_key_id($parent['extensions']['subjectKeyIdentifier']) : '';

    return ($authority === '') || ($subject === '') || ($authority === $subject);
}

/**
 * The root that issued a certificate, looked up in a CA store's PEM text.
 *
 * @param array  $child as openssl_x509_parse() gives it
 * @param string $pem   the store's file, every certificate in it
 * @return string the root's PEM block, '' when the store has none that fits
 */
function pg_ops_certificate_store_root(array $child, $pem)
{
    if (!preg_match_all('/-----BEGIN CERTIFICATE-----[A-Za-z0-9+\/=\s]+-----END CERTIFICATE-----/', (string) $pem, $blocks)) {
        return '';
    }

    foreach ($blocks[0] as $block) {
        $parsed = @openssl_x509_parse($block);

        if (is_array($parsed) && pg_ops_certificate_issued_by($child, $parsed)) {
            return $block;
        }
    }

    return '';
}

/**
 * The verdict on a certificate chain's keys. Pure.
 *
 * Only a certificate authority's key counts: a browser that refuses a CA on
 * P-256 refuses the chain, while the site's own key on P-256 is a quiet fact
 * the site's provider changes at the next renewal anyway.
 *
 * - 'ca_p256'     a certificate authority of the chain, the root included
 *                 when it was read, has a key on P-256
 * - 'root_unread' none of the authorities read does, but the root was not
 *                 read: the server did not send it and the CA store did not
 *                 hold it, or outbound TLS uses the server's own store
 * - 'clear'       every authority up to the root was read, none on P-256
 *
 * @param array $leaf        the site's own key (pg_ops_certificate_key())
 * @param array $authorities the certificate authorities, leaf side first:
 *                           each array('name' => string, 'key' => array)
 * @param bool  $root_read   whether the root is among $authorities
 * @return array array('verdict' => string, 'authorities' => string[] the
 *               names of the authorities on P-256, 'leaf_p256' => bool)
 */
function pg_ops_certificate_chain_verdict(array $leaf, array $authorities, $root_read)
{
    $p256 = array();

    foreach ($authorities as $authority) {
        if (is_array($authority) && isset($authority['key']) && is_array($authority['key']) && pg_ops_certificate_key_p256($authority['key'])) {
            $p256[] = isset($authority['name']) ? (string) $authority['name'] : '';
        }
    }

    if ($p256) {
        $verdict = 'ca_p256';
    } elseif (!$root_read) {
        $verdict = 'root_unread';
    } else {
        $verdict = 'clear';
    }

    return array(
        'verdict'     => $verdict,
        'authorities' => $p256,
        'leaf_p256'   => pg_ops_certificate_key_p256($leaf),
    );
}

/**
 * A certificate's name as the chain verdict shows it: its common name, else
 * its organisation, else its one-line subject.
 *
 * @param array $parsed as openssl_x509_parse() gives it
 * @return string
 */
function pg_ops_certificate_name(array $parsed)
{
    foreach (array('CN', 'O') as $field) {
        if (!empty($parsed['subject'][$field])) {
            $value = $parsed['subject'][$field];
            return is_array($value) ? (string) end($value) : (string) $value;
        }
    }

    return isset($parsed['name']) ? (string) $parsed['name'] : '';
}

/**
 * Read the chain a server sent and judge its keys.
 *
 * The server sends the leaf and its intermediates, seldom the root: a chain
 * whose last certificate is not self-signed has its root looked up in the
 * CA store outbound TLS verifies against (pg_ca_bundle_effective()). With
 * the server's own store in use there is no file to read it from, and the
 * root is told as not read.
 *
 * @param array  $chain   the captured certificates, leaf first
 * @param string $ca_file the CA store's file, '' for the server's own store
 * @return array the verdict (pg_ops_certificate_chain_verdict()) and
 *               'leaf' => the leaf's SHA-256 fingerprint; array() when the
 *               chain holds no readable leaf
 */
function pg_ops_certificate_chain_read(array $chain, $ca_file)
{
    $chain = array_values($chain);

    $parsed = array();

    foreach ($chain as $certificate) {
        $read = @openssl_x509_parse($certificate);

        if (!is_array($read)) {
            break;
        }

        $parsed[] = $read;
    }

    if (!$parsed) {
        return array();
    }

    $authorities = array();

    for ($i = 1; $i < count($parsed); $i++) {
        $authorities[] = array('name' => pg_ops_certificate_name($parsed[$i]), 'key' => pg_ops_certificate_key($chain[$i]));
    }

    $last = $parsed[count($parsed) - 1];
    $root_read = (count($parsed) > 1) && pg_ops_certificate_issued_by($last, $last);

    if (!$root_read && ((string) $ca_file !== '') && is_readable($ca_file)) {

        $root = pg_ops_certificate_store_root($last, (string) @file_get_contents($ca_file));

        if ($root !== '') {
            $root_parsed = @openssl_x509_parse($root);
            $authorities[] = array('name' => is_array($root_parsed) ? pg_ops_certificate_name($root_parsed) : '', 'key' => pg_ops_certificate_key($root));
            $root_read = true;
        }
    }

    $verdict = pg_ops_certificate_chain_verdict(pg_ops_certificate_key($chain[0]), $authorities, $root_read);

    $fingerprint = function_exists('openssl_x509_fingerprint') ? @openssl_x509_fingerprint($chain[0], 'sha256') : false;
    $verdict['leaf'] = is_string($fingerprint) ? strtolower($fingerprint) : '';

    return $verdict;
}

/**
 * When the certificate the site's host name answers with runs out.
 *
 * The host is checked the way every outgoing call is (no private or reserved
 * address) and the connection goes to the address that was checked. The
 * certificate is read, not trusted: one that ran out is reported as such
 * rather than as a failed connection. The same reading as the Workspace's
 * web check (ws_scheduled_ssl_check()), which needs the Workspace loaded.
 *
 * The chain is captured on the same connection and judged by
 * pg_ops_certificate_chain_read().
 *
 * @param string $host
 * @return array array('ok' => bool, 'ends' => int, 'error' => string,
 *               'chain' => the chain's verdict, array() when not read,
 *               'pq' => the post-quantum key exchange reading,
 *               pg_ops_pq_key_exchange_read(), array() when not taken)
 */
function pg_ops_certificate_end($host)
{
    $result = array('ok' => false, 'ends' => 0, 'error' => '', 'chain' => array(), 'pq' => array());

    if (!function_exists('stream_socket_client') || !function_exists('openssl_x509_parse')) {
        $result['error'] = 'openssl';
        return $result;
    }

    if (!function_exists('api_http_check_url')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');
    }

    $check = api_http_check_url('https://' . $host . '/');

    // Taken before the certificate is read, so a site whose certificate
    // cannot be read still says whether its key exchange was tested.
    $result['pq'] = pg_ops_pq_key_exchange_read($host, $check['ok'] ? (string) $check['ip'] : '');

    if (!$check['ok']) {
        $result['error'] = (string) $check['error'];
        return $result;
    }

    $context = stream_context_create(array('ssl' => array(
        'capture_peer_cert' => true,
        'capture_peer_cert_chain' => true,
        'verify_peer'       => false,
        'verify_peer_name'  => false,
        'SNI_enabled'       => true,
        'peer_name'         => $host,
    )));

    $errno = 0;
    $errstr = '';
    $address = (filter_var($check['ip'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) ? '[' . $check['ip'] . ']' : $check['ip'];

    $socket = @stream_socket_client('ssl://' . $address . ':443', $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $context);

    if (!$socket) {
        $result['error'] = ($errstr !== '') ? $errstr : (string) $errno;
        return $result;
    }

    $params = stream_context_get_params($socket);
    fclose($socket);

    $certificate = isset($params['options']['ssl']['peer_certificate']) ? $params['options']['ssl']['peer_certificate'] : null;
    $parsed = $certificate ? @openssl_x509_parse($certificate) : false;

    if (!is_array($parsed) || empty($parsed['validTo_time_t'])) {
        $result['error'] = 'no certificate';
        return $result;
    }

    $result['ok'] = true;
    $result['ends'] = (int) $parsed['validTo_time_t'];

    $chain = isset($params['options']['ssl']['peer_certificate_chain']) && is_array($params['options']['ssl']['peer_certificate_chain'])
        ? $params['options']['ssl']['peer_certificate_chain']
        : array($certificate);

    $result['chain'] = pg_ops_certificate_chain_read($chain, function_exists('pg_ca_bundle_effective') ? (string) pg_ca_bundle_effective() : '');

    return $result;
}

/**
 * What the post-quantum key exchange probe found, from curl's answer. Pure.
 *
 * - 'offered'  the handshake completed with the hybrid group alone offered
 * - 'refused'  the server answered and the handshake failed: it agrees on
 *              no group the client offered
 * - 'untested' this server's curl or OpenSSL cannot offer the group alone
 *              (no CURLOPT_SSL_EC_CURVES before PHP 8.2, CURLE_SSL_CIPHER
 *              for a group name OpenSSL before 3.5 does not know), or the
 *              site could not be reached
 *
 * @param bool $can_offer whether curl and CURLOPT_SSL_EC_CURVES are there
 * @param int  $errno     curl_errno() of the probe
 * @return string
 */
function pg_ops_pq_key_exchange_outcome($can_offer, $errno)
{
    if (!$can_offer) {
        return 'untested';
    }

    $errno = (int) $errno;

    if ($errno === 0) {
        return 'offered';
    }

    // CURLE_SSL_CONNECT_ERROR: the TLS handshake itself failed.
    return ($errno === 35) ? 'refused' : 'untested';
}

/**
 * Whether the site's own HTTPS takes the hybrid post-quantum key exchange.
 *
 * The site connects to its own address offering X25519MLKEM768 and nothing
 * else, and stops once the handshake is done: no request is sent. The
 * certificate is not judged here (pg_ops_certificate_end() reads it), and
 * no proxy is used, so the answer is the site's and not a proxy's.
 *
 * @param string $host the site's host name
 * @param string $ip   the address api_http_check_url() checked, '' when the
 *                     host did not pass it
 * @return array array('outcome' => pg_ops_pq_key_exchange_outcome(),
 *               'tls' => the TLS library curl uses, as curl names it)
 */
function pg_ops_pq_key_exchange_read($host, $ip)
{
    $version = function_exists('curl_version') ? curl_version() : array();
    $tls = (is_array($version) && !empty($version['ssl_version']))
        ? (string) $version['ssl_version']
        : (defined('OPENSSL_VERSION_TEXT') ? (string) OPENSSL_VERSION_TEXT : '');

    $can_offer = function_exists('curl_init') && defined('CURLOPT_SSL_EC_CURVES');

    if (!$can_offer || ((string) $ip === '')) {
        return array('outcome' => 'untested', 'tls' => $tls);
    }

    $address = (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) ? '[' . $ip . ']' : $ip;

    $handle = curl_init('https://' . $host . '/');

    curl_setopt_array($handle, array(
        // The address that was checked is the address that is called.
        CURLOPT_RESOLVE        => array($host . ':443:' . $address),
        CURLOPT_NOPROXY        => '*',
        CURLOPT_CONNECT_ONLY   => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
        // phpcs:ignore PHPCompatibility.Constants.NewConstants.curlopt_ssl_ec_curvesFound -- guarded by defined() above
        CURLOPT_SSL_EC_CURVES  => 'X25519MLKEM768',
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 10,
    ));

    @curl_exec($handle);
    $errno = curl_errno($handle);

    // PHP 8.5 deprecates curl_close(); the handle is freed with its last
    // reference.
    unset($handle);

    return array('outcome' => pg_ops_pq_key_exchange_outcome(true, $errno), 'tls' => $tls);
}

/**
 * The System Status line for a post-quantum key exchange reading. Pure.
 *
 * Offered is a pass; refused is a quiet note, never a warning: the web
 * server or the service in front of it chooses the key exchange, not the
 * operator of this software. Untested names the TLS library, the usual
 * reason.
 *
 * @param array $reading pg_ops_pq_key_exchange_read()
 * @return array array('color' => string, 'content' => the untranslated
 *               message for lang(), 'value' => the untranslated chip text,
 *               '' for the colour's own word)
 */
function pg_ops_pq_key_exchange_line(array $reading)
{
    $outcome = isset($reading['outcome']) ? (string) $reading['outcome'] : '';

    if ($outcome === 'offered') {
        return array(
            'color'   => 'fg-success',
            'content' => 'This site\'s HTTPS offers post-quantum key exchange.',
            'value'   => '',
        );
    }

    if ($outcome === 'refused') {
        return array(
            'color'   => 'fg-secondary',
            'content' => 'This site\'s HTTPS does not offer post-quantum key exchange yet. It is set on the web server or the service in front of it: ask your host.',
            'value'   => 'Not offered',
        );
    }

    $tls = (isset($reading['tls']) && ((string) $reading['tls'] !== '')) ? (string) $reading['tls'] : '?';

    return array(
        'color'   => 'fg-secondary',
        'content' => array('string' => 'Cannot be tested from this server ({var:1}).', 'vars' => array($tls)),
        'value'   => 'Not tested',
    );
}

/**
 * What the certificate alert says while the certificate still runs.
 *
 * @param string $host
 * @param int    $days  whole days left
 * @param string $date  the day it ends, as text
 * @return string
 */
function pg_ops_certificate_ending_text($host, $days, $date)
{
    return lang(array(
        'string' => 'The certificate of {var:1} ends in {var:2} day{suffix:2} ({var:3})',
        'vars'   => array($host, (int) $days, $date),
        'suffix' => array('', ((int) $days === 1) ? '' : 's'),
    ));
}

/**
 * Certificate: the site is served over https and its certificate runs out
 * within the days the setting gives, or already has.
 *
 * The certificate is read once a day (and again when the host name changes);
 * the passes in between judge the end date kept in the state file. A reading
 * that fails says nothing: a firewall that blocks the server from calling its
 * own address is not an expiring certificate.
 *
 * A certificate authority of the chain on P-256 is told once a certificate:
 * the alert's subject is the leaf's fingerprint, so a renewed certificate
 * whose chain still has one is told again, and nothing else is.
 *
 * @param int $now
 * @return string|string[] the codes of the problems found, '' or array() for
 *                none; pg_ops_alert() decides whether each is told again
 */
function pg_ops_alerts_check_certificate($now)
{
    $days = pg_ops_alert_thresholds()['cert_days'];

    if (($days < 1) || !defined('URL_SCHEME') || (URL_SCHEME !== 'https://')) {
        return '';
    }

    $host = pg_ops_certificate_host(defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '');

    if ($host === '') {
        return '';
    }

    $state = pg_ops_alert_state();
    $known = (is_array($state) && isset($state['cert']) && is_array($state['cert'])) ? $state['cert'] : array();

    // A reading kept before the chain or the key exchange was read has no
    // 'chain' or 'pq' and is read again.
    $fresh = isset($known['host'], $known['checked_at'], $known['ends'], $known['chain'], $known['pq'])
        && ((string) $known['host'] === $host)
        && !pg_ops_alert_due((int) $known['checked_at'], $now);

    if (!$fresh) {

        $read = pg_ops_certificate_end($host);

        $known = array(
            'host'       => $host,
            'checked_at' => (int) $now,
            'ends'       => $read['ok'] ? $read['ends'] : 0,
            'chain'      => $read['ok'] ? $read['chain'] : array(),
            'pq'         => is_array($read['pq']) ? $read['pq'] : array(),
        );

        pg_ops_alert_state(function ($state) use ($known) {
            $state['cert'] = $known;
            return $state;
        });
    }

    $found = array();

    $chain = is_array($known['chain']) ? $known['chain'] : array();

    if (isset($chain['verdict'], $chain['leaf']) && ($chain['verdict'] === 'ca_p256') && ($chain['leaf'] !== '')) {

        pg_ops_alert('cert_chain_p256', lang(array(
            'string' => 'A certificate authority in the chain of {var:1} uses a P-256 key ({var:2}). Ask the certificate\'s provider for a chain whose certificate authorities use P-384 or RSA keys of 3072 bits or more.',
            'vars'   => array($host, implode(', ', isset($chain['authorities']) ? (array) $chain['authorities'] : array())),
        )), (string) $chain['leaf']);

        $found[] = 'cert_chain_p256';
    }

    $verdict = pg_ops_certificate_state($known['ends'], $now, $days);

    if (($verdict !== 'expiring') && ($verdict !== 'expired')) {
        return $found;
    }

    $date = pg_short_time_text((int) $known['ends'], 'date');

    pg_ops_alert('cert_expiring', ($verdict === 'expired')
        ? lang(array('string' => 'The certificate of {var:1} ran out on {var:2}', 'vars' => array($host, $date)))
        : pg_ops_certificate_ending_text($host, (int) floor(((int) $known['ends'] - (int) $now) / 86400), $date));

    $found[] = 'cert_expiring';

    return $found;
}

/**
 * The checks the general job runs, in order.
 *
 * @return array name => callable taking the current time, returning the code
 *               found, or a list of codes
 */
function pg_ops_alert_sources()
{
    return array(
        'backup'      => 'pg_ops_alerts_check_backup',
        'cron'        => 'pg_ops_alerts_check_cron',
        'integrity'   => 'pg_ops_alerts_check_integrity',
        'errors'      => 'pg_ops_alerts_check_errors',
        'disk'        => 'pg_ops_alerts_check_disk',
        'mail'        => 'pg_ops_alerts_check_mail',
        'mail_reputation' => 'pg_ops_alerts_check_mail_reputation',
        'webhooks'    => 'pg_ops_alerts_check_webhooks',
        'storage'     => 'pg_ops_alerts_check_storage',
        'security'    => 'pg_ops_alerts_check_security',
        // An ad service that refused every event of yesterday, once a day
        // (includes/fn/ad_conversions_log.php).
        'ad_conversions' => 'pg_ad_conversion_check_refused',
        // The accounting service's sends that all failed yesterday, once a
        // day (includes/fn/accounting_sync_log.php).
        'accounting_sync' => 'pg_ops_alerts_check_accounting_sync',
        // The Site keeper's due wakes that never ran.
        'site_keeper' => 'pg_ops_alerts_check_site_keeper',
        // Orders stopped and payment broken (includes/fn/sales_watch.php).
        'sales'       => 'pg_sales_watch_check',
        // A move to another base currency that holds new sales
        // (includes/fn/base_move_sale.php).
        'base_move'   => 'pg_base_move_sale_tell',
        // A price error that sells (includes/fn/sales_watch.php).
        'sales_price' => 'pg_sales_watch_price_check',
        // The return spike, once a night (includes/fn/sales_watch_returns.php).
        'returns'     => 'pg_sales_watch_check_returns',
        // Last: the only one that may wait on the network, for up to ten
        // seconds once a day.
        'certificate' => 'pg_ops_alerts_check_certificate',
    );
}

/**
 * The accounting sync's source, its module loaded only when the check runs.
 *
 * @param int $now
 * @return string[] the codes told
 */
function pg_ops_alerts_check_accounting_sync($now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_log.php');

    return pg_accounting_sync_ready() ? pg_accounting_sync_check_failed($now) : array();
}

/**
 * The Site keeper's source, its module loaded only on a site that has one at
 * work: a paused keeper is not asked.
 *
 * @param int $now
 * @return string[] the codes told
 */
function pg_ops_alerts_check_site_keeper($now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

    if (!pg_site_keeper_works()) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_silence.php');

    $text = ws_site_keeper_silence_text(ws_site_keeper_silent($now));

    if ($text === '') {
        return array();
    }

    pg_ops_alert('site_keeper_silent', $text);

    return array('site_keeper_silent');
}

/**
 * Run every check, at most once every ten minutes and never twice at once.
 *
 * Called by the general job on every tick; with alerts off, or within the ten
 * minutes, it is one constant read and one small file read. A check that
 * throws is logged and skipped, so one broken source cannot silence the
 * others or end the general job's tick.
 *
 * @param bool $force run now, whatever the last pass
 * @return array array('ran' => bool, 'found' => array of codes, told or not)
 */
function pg_ops_alerts_run($force = false)
{
    $result = array('ran' => false, 'found' => array());

    if (!pg_ops_alerts_enabled()) {
        return $result;
    }

    $now = time();

    $state = pg_ops_alert_state();

    if (!$force && is_array($state) && ($state['pass'] > 0) && ($state['pass'] <= $now) && (($now - $state['pass']) < 600)) {
        return $result;
    }

    // A tick that overlaps a slow one (the integrity check hashing every file)
    // skips the pass rather than queueing behind it.
    $lock_path = PG_FUNCTIONS_DIR . '/data/temp/ops_alerts.lock';
    $lock = @fopen($lock_path, 'c');

    if (($lock === false) || !@flock($lock, LOCK_EX | LOCK_NB)) {
        if ($lock !== false) {
            fclose($lock);
        }
        return $result;
    }

    pg_ops_alert_state(function ($state) use ($now) {
        $state['pass'] = $now;
        return $state;
    });

    $result['ran'] = true;

    foreach (pg_ops_alert_sources() as $name => $check) {

        try {
            $found = call_user_func($check, $now);
        } catch (\Throwable $e) {
            log_activity(lang(array(
                'string' => 'The operations alert check {var:1} failed: {var:2}',
                'vars'   => array($name, $e->getMessage()),
            )), 'SYSTEM');
            continue;
        }

        foreach ((array) $found as $code) {
            if ((string) $code !== '') {
                $result['found'][] = (string) $code;
            }
        }
    }

    flock($lock, LOCK_UN);
    fclose($lock);

    return $result;
}
