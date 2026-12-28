<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The warning on a site set up from a backup of a site at another address:
 * the work this copy sends out as the other site does, each with the screen
 * that switches it off. The installer's result shows it, and Site Settings >
 * General until "Got it" is pressed. Nothing is switched off or held here;
 * the work that waits by itself is includes/fn/site_outside.php. A backup set
 * up at its own address on another server gets the same list, as the old
 * server may still run.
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
 * The work that is on, what costs money first: name, what goes out, and
 * where it is switched off, a settings pane with its card or a screen. Pure.
 *
 * @param array $facts pg_site_copy_facts(), with pg_site_copy_shared_facts()
 *                     at the same address: sender => whether it is on and can
 *                     run here
 * @return array[] key, icon, name, line, pane, section, screen
 */
function pg_site_copy_list(array $facts)
{
    $senders = array(
        'subscriptions' => array('arrow-repeat', lang('Recurring payments'), lang('Cards are charged when a payment falls due.'), '', 'view_subscriptions.php'),
        'labels'        => array('box-seam', lang('Shipping labels'), lang('A label is made when an order is paid.'), 'commerce', 'pgset-shipping'),
        'mail'          => array('envelope', lang('E-mail'), lang('Queued and new messages are sent.'), 'email', 'pgset-mail-system'),
        'sms'           => array('phone', lang('SMS'), lang('Messages go to people\'s phones.'), 'contact', 'pgset-sms'),
        'whatsapp'      => array('whatsapp', lang('WhatsApp'), lang('Messages go to people\'s phones.'), 'contact', 'pgset-whatsapp'),
        'staff_push'    => array('bell', lang('Notifications to the team\'s devices'), lang('The devices on record get this copy\'s notifications too.'), '', 'view_sessions.php'),
        'site_push'     => array('bell', lang('Visitor notifications'), lang('The browsers on record get this copy\'s notifications too.'), 'features', 'pgset-site-push'),
        'webhooks'      => array('broadcast', lang('Webhooks'), lang('What happens here is sent to the connected systems.'), '', 'api_settings.php'),
        'chat'          => array('chat-dots', lang('Chat notifications'), lang('What happens here is written to the connected channels.'), 'maintenance', 'pgset-chat-notify'),
        'marketplaces'  => array('shop', lang('Marketplaces'), lang('This copy\'s stock and prices are sent, and orders are fetched.'), '', 'marketplace_settings.php'),
        'iys'           => array('patch-check', lang('İYS'), lang('Permissions are reported and fetched.'), 'contact', 'pgset-iys'),
        'mailboxes'     => array('inbox', lang('Mailboxes'), lang('Messages are moved in the mailbox once they are read.'), 'email', 'pgset-ws-mail'),
        'mailchimp'     => array('people', lang('MailChimp'), lang('Products and orders are sent.'), '', 'connections.php?service=mailchimp'),
        'fediverse'     => array('globe', lang('Fediverse account'), lang('What is published here is sent to the followers.'), 'fediverse', 'pgset-fediverse'),
        'search'        => array('search', lang('Search engines'), lang('They may list this copy too.'), 'seo', 'pgset-seo'),
        'indexnow'      => array('lightning', lang('IndexNow'), lang('Changed pages are reported to search engines.'), '', 'connections.php?service=indexnow'),
        'backup_copies' => array('hdd-stack', lang('Remote backup copies'), lang('Both write to the same place, and each deletes the other\'s older ones.'), 'maintenance', 'pgset-backup'),
        'file_store'    => array('cloud', lang('File storage'), lang('Files are stored and deleted in the same place.'), 'maintenance', 'pgset-storage'),
        'assistants'    => array('cpu', lang('AI assistants'), lang('Both servers give them the scheduled work, and it is paid twice.'), '', 'workspace_flows.php'),
        'calendars'     => array('calendar3', lang('Calendars'), lang('Tasks are written into people\'s own calendars.'), '', 'workspace_my_calendar.php'),
    );

    $list = array();

    foreach ($senders as $key => $sender) {
        if (empty($facts[$key])) {
            continue;
        }

        $list[] = array(
            'key'     => $key,
            'icon'    => 'bi-' . $sender[0],
            'name'    => $sender[1],
            'line'    => $sender[2],
            'pane'    => $sender[3],
            'section' => ($sender[3] !== '') ? $sender[4] : '',
            'screen'  => ($sender[3] !== '') ? '' : $sender[4],
        );
    }

    return $list;
}

/**
 * Where a row leads: inside the settings dialog a pane is opened in place,
 * elsewhere ($base, the panel's address with its slash) at its page. Pure.
 *
 * @param array  $row  of pg_site_copy_list()
 * @param string $base '' in the settings dialog
 * @return string
 */
function pg_site_copy_href(array $row, $base = '')
{
    if ($row['pane'] === '') {
        return $base . $row['screen'];
    }

    return ($base === '')
        ? '#settings/' . $row['pane'] . '/' . $row['section']
        : $base . 'settings_' . $row['pane'] . '.php#' . $row['section'];
}

/**
 * Which senders are on and can run in this copy: one whose stored secret
 * does not open with this site's key sends nothing. Nothing is asked of a
 * service. The settings are read from the database, as the installer has no
 * init.php constants.
 *
 * @return array sender => bool
 */
function pg_site_copy_facts()
{
    $config = db_item("SELECT * FROM config LIMIT 1");
    $config = is_array($config) ? $config : array();
    $setting = function ($name) use ($config) {
        return isset($config[$name]) ? trim((string) $config[$name]) : '';
    };
    $rows = function ($table, $where) {
        return pg_schema_has($table) && ((int) db_value("SELECT COUNT(*) FROM " . $table . " WHERE " . $where) > 0);
    };

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_settings.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/iys/client.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/push.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_labels.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_label_auto.php');

    $iys = pg_iys_app();
    $fediverse = pg_ap_settings_read(pg_config_text('ap_settings'));
    $ecommerce = ($setting('ecommerce') === '1');

    return array(
        'mail'          => pg_mail_settings_ready() || function_exists('mail'),
        'sms'           => pg_sms_ready(),
        'whatsapp'      => pg_whatsapp_ready(),
        'staff_push'    => pg_push_available() && $rows('push_subscriptions', '1 = 1') && (pg_push_private_key() !== false),
        'site_push'     => pg_push_available() && pg_site_push_ready() && pg_site_push_switch_on() && $rows('site_push_subscription', '1 = 1') && (pg_push_private_key() !== false),
        'webhooks'      => pg_schema_has('api_apps') && $rows('api_webhooks', "status IN ('active', 'failing') AND app_id IN (SELECT id FROM api_apps WHERE status = 'active' AND (expires_at <= 0 OR expires_at >= UNIX_TIMESTAMP()))"),
        'chat'          => (count(pg_notify_targets()) > 0),
        'marketplaces'  => pg_site_copy_opens('marketplace_accounts', 'credentials', "status = 'active'"),
        'subscriptions' => pg_subscriptions_ready() && pg_site_copy_opens('subscriptions', 'card_ref', "status IN ('active', 'past_due') AND next_charge_at > 0", 'pg_subscription_card_ref_open'),
        'labels'        => $ecommerce && (count(pg_shipment_label_auto_drivers()) > 0),
        'iys'           => pg_iys_app_complete($iys) && $iys['live'],
        'mailboxes'     => pg_site_copy_mailbox_moves(),
        'mailchimp'     => $ecommerce && ($setting('mailchimp') === '1') && ($setting('mailchimp_key') !== ''),
        'fediverse'     => $fediverse['enabled'] && pg_ap_handle_valid($fediverse['handle']) && $rows('ap_followers', '1 = 1'),
        'search'        => !pg_robots_catch_all_closed($setting('additional_robots_content')),
        'indexnow'      => ($setting('indexnow_key') !== ''),
    );
}

/**
 * What two servers at one address share besides: at another address this
 * work waits by itself (pg_outside_waits()), at the same one it does not.
 *
 * @return array sender => bool
 */
function pg_site_copy_shared_facts()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_storage.php');

    $remote = false;

    // Read here: pg_backup_settings() keeps what it read before a restore.
    if (pg_schema_has('config', 'backup_remote_type')) {
        $row = db_item("SELECT backup_remote_type, backup_remote_settings FROM config");
        $type = is_array($row) ? pg_backup_remote_type($row['backup_remote_type']) : '';

        // Settings that do not open read as none were made.
        $remote = ($type !== '') && (pg_backup_remote_decode((string) $row['backup_remote_settings'])[$type] !== pg_backup_remote_normalize($type, array()));
    }

    return array(
        'backup_copies' => $remote,
        'file_store'    => pg_file_storage_running('to'),
        'assistants'    => pg_site_copy_assistants(),
        'calendars'     => pg_site_copy_opens('connect_accounts', 'secret', "provider = 'service' AND external_id LIKE 'ws\\_calsync:%'"),
    );
}

/**
 * Whether a flow that starts at a time gives work to an assistant that can
 * answer here: Pinegrap AI, or one whose key opens. A flow an event starts
 * runs on the server the event came to.
 *
 * @return bool
 */
function pg_site_copy_assistants()
{
    if (!pg_schema_has('ws_flows') || !pg_schema_has('ws_scheduled_actions', 'flow_id') || !pg_schema_has('ws_agents', 'key_sealed') || !pg_schema_has('config', 'ws_ai_enabled')
        || !db_value("SELECT s.id FROM ws_scheduled_actions s INNER JOIN ws_flows f ON f.id = s.flow_id AND f.status = 'live'
            INNER JOIN ws_flow_versions v ON v.id = f.version_id
            WHERE s.status = 'active' AND s.next_run_at > 0 AND v.graph LIKE '%\"kind\":\"assist\"%' LIMIT 1")) {
        return false;
    }

    if (db_value("SELECT ws_ai_enabled FROM config")) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_connections.php');

    foreach ((array) db_items("SELECT provider, key_sealed FROM ws_agents WHERE kind = 'model' AND status = 'active'") as $agent) {
        $sealed = explode(':', (string) $agent['key_sealed'], 2);

        if (((count($sealed) === 2) && ((string) decode_ssl_keys($sealed[0], $sealed[1]) !== '')) || (pg_ai_connection_key($agent['provider']) !== '')) {
            return true;
        }
    }

    return false;
}

/**
 * Whether one of the rows a sender works from holds a secret that opens
 * with this site's key. All rows of a site are sealed with one key; a few
 * are tried because a value of the older form may open to garbage or be
 * damaged.
 *
 * @param string   $table
 * @param string   $column
 * @param string   $where  of trusted parts only
 * @param callable $open   null for a JSON value sealed as pg_connect_seal() does
 * @return bool
 */
function pg_site_copy_opens($table, $column, $where, $open = null)
{
    if (!pg_schema_has($table, $column)) {
        return false;
    }

    foreach ((array) db_values("SELECT " . $column . " FROM " . $table . " WHERE " . $where . " AND " . $column . " <> '' ORDER BY id LIMIT 5") as $stored) {
        $opened = ($open === null) ? pg_connect_unseal($stored) : call_user_func($open, $stored);

        if (!empty($opened)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a mailbox set to move what it has read can be signed in to: its
 * password, or the connected account's secret, opens here.
 *
 * @return bool
 */
function pg_site_copy_mailbox_moves()
{
    if (!pg_schema_has('ws_mail_boxes')) {
        return false;
    }

    foreach ((array) db_values("SELECT settings FROM ws_mail_boxes WHERE enabled = 1 AND transport = 'imap' AND after_fetch = 'move' ORDER BY id") as $stored) {
        $settings = json_decode((string) $stored, true);
        $settings = is_array($settings) ? $settings : array();
        $connection = isset($settings['connection_id']) ? (int) $settings['connection_id'] : 0;

        if ($connection > 0) {
            if (pg_site_copy_opens('connect_accounts', 'secret', "status = 'active' AND id = '" . $connection . "'")) {
                return true;
            }
        } elseif (count(pg_connect_unseal(isset($settings['secret']) ? (string) $settings['secret'] : '')) > 0) {
            return true;
        }
    }

    return false;
}

/**
 * The address the backup of this copy was taken at, while the warning
 * stands: until "Got it", and not at that address itself.
 *
 * @return string '' without a warning
 */
function pg_site_copy_from()
{
    $from = pg_config_text('site_copy_from');

    return pg_outside_differs($from, pg_outside_here()) ? $from : '';
}

/**
 * A backup was set up at another address than its own.
 *
 * @param string $old_host
 * @param string $old_path
 * @return void
 */
function pg_site_copy_note($old_host, $old_path)
{
    pg_config_text_save('site_copy_from', pg_outside_address($old_host, $old_path));
    pg_config_text_save('site_copy_same', '');
}

/**
 * A backup was set up on another server at its own address: the old server
 * may still run. The bell names the work both do, as long as its row holds.
 *
 * @return void
 */
function pg_site_copy_note_same()
{
    // The warning of an earlier restore may have come with the backup: the latest one stands.
    pg_site_copy_seen();
    pg_config_text_save('site_copy_same', '1');

    create_notification(array(
        'action'      => 'ops',
        'type'        => 'warning',
        'title'       => pg_site_copy_same_bell(array_column(pg_site_copy_list(pg_site_copy_facts() + pg_site_copy_shared_facts()), 'name')),
        'order_total' => 'old_server',
        'user'        => 'system',
    ));
}

/**
 * Whether the warning of an old server at this address stands: until "Got it".
 *
 * @return bool
 */
function pg_site_copy_same()
{
    return pg_config_text('site_copy_same') === '1';
}

/**
 * The bell's sentence, inside the title column's 256 characters: names at
 * the end give way. Pure but for lang().
 *
 * @param string[] $names of pg_site_copy_list()
 * @return string
 */
function pg_site_copy_same_bell(array $names)
{
    for ($count = count($names); $count > 0; $count--) {
        $text = lang(array('string' => 'Turn off the old server or its scheduled task. While it runs, both servers do this work: {var:1}.', 'vars' => array(implode(', ', array_slice($names, 0, $count)) . (($count < count($names)) ? ' …' : ''))));

        if (mb_strlen($text) <= 256) {
            return $text;
        }
    }

    return pg_site_copy_same_sentence(true);
}

/**
 * The sentence over the list at the same address. Pure but for lang().
 *
 * @param bool $empty nothing is on the list
 * @return string
 */
function pg_site_copy_same_sentence($empty)
{
    return $empty
        ? lang('This site was set up on another server from its backup. If the old server is still running, turn it off or remove its scheduled task.')
        : lang('This site was set up on another server from its backup. If the old server is still running, turn it off or remove its scheduled task: until then both do the work below.');
}

/**
 * "Got it", or the site itself moved here: the warning is over.
 *
 * @return void
 */
function pg_site_copy_seen()
{
    pg_config_text_save('site_copy_from', '');
    pg_config_text_save('site_copy_same', '');
}

/**
 * The sentence over the list. Pure.
 *
 * @param string $from  the other site's address
 * @param bool   $empty nothing is on the list
 * @return string
 */
function pg_site_copy_sentence($from, $empty)
{
    return $empty
        ? lang(array('string' => 'This site was set up from a backup of {var:1}. None of its work that sends something out is switched on here.', 'vars' => array($from)))
        : lang(array('string' => 'This site was set up from a backup of {var:1}. If that site is still in use, both do the work below; switch off here what this copy should not do.', 'vars' => array($from)));
}

/**
 * The list as value rows, each with the button to its screen.
 *
 * @param array  $list pg_site_copy_list()
 * @param string $base pg_site_copy_href()'s $base; with one the screens open in a new tab
 * @return string '' for an empty list
 */
function pg_site_copy_rows_html(array $list, $base = '')
{
    $html = '';

    foreach ($list as $row) {
        $html .= '
                            <div class="pg-value-row">
                                <span class="pg-icon-tile pg-tone-gray" aria-hidden="true"><i class="bi ' . h($row['icon']) . '"></i></span>
                                <span class="pg-value-row-text"><span class="pg-value-row-name">' . h($row['name']) . '</span><span class="pg-value-row-line">' . h($row['line']) . '</span></span>
                                <a class="pg-button pg-button-quiet pg-button-sm" href="' . h(pg_site_copy_href($row, $base)) . '"' . (($base !== '') ? ' target="_blank"' : '') . ' aria-label="' . h(lang('Open the setting') . ': ' . $row['name']) . '">' . h(lang('Open the setting')) . '</a>
                            </div>';
    }

    return ($html === '') ? '' : '
                        <div class="pg-card-inner">' . $html . '
                        </div>';
}
