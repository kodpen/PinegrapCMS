<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
$user = validate_user();
// Administrators only, like the settings menu entry that leads here.
validate_area_access($user, 'administrator');

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cloudflare_tools.php');

$liveform = new liveform('cloudflare');

// Use constants if they are defined; otherwise, show error and redirect
if (defined('CLOUDFLARE_API_TOKEN') && defined('CLOUDFLARE_ZONE_ID')) {
    $CF_API_TOKEN = CLOUDFLARE_API_TOKEN;
    $CF_ZONE_ID   = CLOUDFLARE_ZONE_ID;

    if (empty($CF_API_TOKEN) || empty($CF_ZONE_ID)) {
        $liveform->remove_form();
        $liveformsettings = new liveform('settings');

        $liveformsettings->mark_error('', lang('Cloudflare API Token or Zone ID is empty.'));
        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/' . pg_settings_return_url());
        exit();
    }
} else {
    $liveform->remove_form();
    $liveformsettings = new liveform('settings');

    $liveformsettings->mark_error('', lang('Cloudflare API Token or Zone ID is not defined.'));
    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/' . pg_settings_return_url());
    exit();
}



// ========= CONFIG HELPERS =========
$CF_API_BASE   = 'https://api.cloudflare.com/client/v4/';
// cf_request: REST helper. pg_curl_run() identifies this installation
// (sent with no User-Agent, a request looks like an anonymous client to the
// receiving server's firewall and gets rejected), verifies the certificate
// with pg_curl_tls() and goes through PROXY_ADDRESS when one is set.
// Once Cloudflare has refused the token itself (cf_token_refusal()), the
// later calls of the request are not sent: each would be refused the same
// way, and a dozen refused calls per page view run the site into
// Cloudflare's rate limit.
function cf_request($method, $path, $body = null, $apiBase = '', $token = '') {
    $refusal = cf_token_refusal();
    if ($refusal !== null) {
        return $refusal;
    }
    $url = rtrim($apiBase, '/') . '/' . ltrim($path, '/');
    $answer = pg_curl_run($method, $url, [
        'body'    => ($body !== null) ? json_encode($body) : null,
        'headers' => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json'
        ],
        'timeout' => 20,
        'connect_timeout' => 20
    ]);
    return cf_token_refusal([
        'status' => $answer['status'],
        'json'   => json_decode($answer['body'], true)
    ]);
}

// cf_graphql: GraphQL helper, sent like cf_request().
function cf_graphql($body, $token) {
    $refusal = cf_token_refusal();
    if ($refusal !== null) {
        return $refusal;
    }
    $answer = pg_curl_run('POST', 'https://api.cloudflare.com/client/v4/graphql', [
        'body'    => json_encode($body),
        'headers' => [
            'Authorization: Bearer '.$token,
            'Content-Type: application/json'
        ],
        'timeout' => 20,
        'connect_timeout' => 20
    ]);
    return cf_token_refusal([
        'status' => $answer['status'],
        'json'   => json_decode($answer['body'], true)
    ]);
}

// cf_token_refusal: called with an answer, keeps the first one in which
// Cloudflare refused the token (pg_cloudflare_token_rejected()) and gives the
// answer back; called without, returns the kept refusal or null.
function cf_token_refusal($answer = null) {
    static $refusal = null;
    if ($answer === null) {
        return $refusal;
    }
    if (($refusal === null) && pg_cloudflare_token_rejected($answer)) {
        $refusal = $answer;
    }
    return $answer;
}

// cf_record_label: a DNS record as the Site Log names it, its type and name,
// or its id when neither is known.
function cf_record_label($type, $name, $id) {
    $label = trim((is_string($type) ? $type : '') . ' ' . (is_string($name) ? $name : ''));
    return ($label !== '') ? $label : (string) $id;
}

// -------------------- ACTION HANDLERS --------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Every action below changes DNS or zone settings, so reject forged requests first.
    validate_token_field();
    $action = isset($_POST['action']) ? $_POST['action'] : '';
    $type   = isset($_POST['type']) ? $_POST['type'] : '';

    // Build the record payload from the posted fields.
    $payload = [
        'type' => $type,
        'name' => isset($_POST['name']) ? $_POST['name'] : '',
        'ttl'  => isset($_POST['ttl']) ? (int)$_POST['ttl'] : 1,
    ];

    switch ($type) {
        case 'A':
        case 'AAAA':
        case 'CNAME':
            $payload['content'] = isset($_POST['content']) ? $_POST['content'] : '';
            $payload['proxied'] = isset($_POST['proxied']);
            break;

        case 'TXT':
            $payload['content'] = isset($_POST['content']) ? $_POST['content'] : '';
            break;

        case 'MX':
            $payload['content']  = isset($_POST['content']) ? $_POST['content'] : '';
            $payload['priority'] = isset($_POST['priority']) ? (int)$_POST['priority'] : 0;
            break;

        case 'NS':
            $payload['content'] = isset($_POST['content']) ? $_POST['content'] : '';
            break;

        case 'SRV':
            $payload['data'] = [
                'service'  => isset($_POST['service']) ? $_POST['service'] : '',
                'proto'    => isset($_POST['proto']) ? $_POST['proto'] : '',
                'name'     => isset($_POST['name']) ? $_POST['name'] : '',
                'priority' => isset($_POST['priority']) ? (int)$_POST['priority'] : 0,
                'weight'   => isset($_POST['weight']) ? (int)$_POST['weight'] : 0,
                'port'     => isset($_POST['port']) ? (int)$_POST['port'] : 0,
                'target'   => isset($_POST['target']) ? $_POST['target'] : ''
            ];
            break;

        case 'CAA':
            $payload['data'] = [
                'flags' => isset($_POST['flags']) ? (int)$_POST['flags'] : 0,
                'tag'   => isset($_POST['tag']) ? $_POST['tag'] : '',
                'value' => isset($_POST['value']) ? $_POST['value'] : ''
            ];
            break;
    }


    // A record is saved with the TTL it was sent with. A form that sent none
    // (no option of the list selected) would turn the record's TTL into Auto.
    if ((($action === 'add_record') || ($action === 'edit_record')) && !isset($_POST['ttl'])) {
        $liveform->mark_error('error', lang(array('string' => '{var:1} is required.', 'vars' => lang('TTL'))));
        $action = '';
    }

    // Run the requested action.
    if ($action === 'add_record') {
        $resp = cf_request('POST', "zones/{$CF_ZONE_ID}/dns_records", $payload, $CF_API_BASE, $CF_API_TOKEN);
        if ($resp['status'] !== 200 || empty($resp['json']['success'])) {
            $msg = lang('Add record failed');
            $msg .= ': ' . h(pg_cloudflare_answer_reason($resp));
            $liveform->mark_error('error', $msg);
        } else {
            $liveform->add_notice(lang('Record added successfully.'));
            log_activity(lang(array('string' => 'Cloudflare DNS record added: {var:1}.', 'vars' => array(cf_record_label($payload['type'], $payload['name'], '')))), $_SESSION['sessionusername']);
        }
    }

    // A DNS record id is a 32-character hex string. Anything else is refused
    // before it can become part of the API path.
    $record_id = isset($_POST['id']) ? (string)$_POST['id'] : '';
    if (($action === 'edit_record' || $action === 'delete_record') && (preg_match('/^[a-f0-9]{32}$/', $record_id) !== 1)) {
        $liveform->mark_error('error', lang('The DNS record ID is not valid.'));
        $action = '';
    }

    if ($action === 'edit_record') {
        // Cloudflare's PUT overwrites the whole record: the record is read
        // first so its comment, tags and settings, which the dialog does not
        // show, are sent back instead of cleared.
        $existing = cf_request('GET', "zones/{$CF_ZONE_ID}/dns_records/" . $record_id, null, $CF_API_BASE, $CF_API_TOKEN);
        if (pg_cloudflare_answer_failed($existing)) {
            $resp = $existing;
        } else {
            $existing_record = is_array($existing['json']['result'] ?? null) ? $existing['json']['result'] : null;
            $resp = cf_request('PUT', "zones/{$CF_ZONE_ID}/dns_records/" . $record_id, pg_cloudflare_record_kept_fields($payload, $existing_record), $CF_API_BASE, $CF_API_TOKEN);
        }
        if ($resp['status'] !== 200 || empty($resp['json']['success'])) {
            $msg = lang('Edit record failed');
            $msg .= ': ' . h(pg_cloudflare_answer_reason($resp));
            $liveform->mark_error('error', $msg);
        } else {
            $liveform->add_notice(lang('Record updated successfully.'));
            log_activity(lang(array('string' => 'Cloudflare DNS record updated: {var:1}.', 'vars' => array(cf_record_label($payload['type'], $payload['name'], $record_id)))), $_SESSION['sessionusername']);
        }
    }

    if ($action === 'delete_record') {
        // Read the record first so the Site Log names it by type and name;
        // the id stands in when the read fails.
        $existing = cf_request('GET', "zones/{$CF_ZONE_ID}/dns_records/" . $record_id, null, $CF_API_BASE, $CF_API_TOKEN);
        $existing_record = (!empty($existing['json']['success']) && is_array($existing['json']['result'] ?? null)) ? $existing['json']['result'] : array();
        $resp = cf_request('DELETE', "zones/{$CF_ZONE_ID}/dns_records/" . $record_id, null, $CF_API_BASE, $CF_API_TOKEN);
        if ($resp['status'] !== 200 || empty($resp['json']['success'])) {
            $liveform->mark_error('error', lang('Delete record failed') . ': ' . h(pg_cloudflare_answer_reason($resp)));
        } else {
            $liveform->add_notice(lang('Record deleted successfully.'));
            log_activity(lang(array('string' => 'Cloudflare DNS record deleted: {var:1}.', 'vars' => array(cf_record_label($existing_record['type'] ?? '', $existing_record['name'] ?? '', $record_id)))), $_SESSION['sessionusername']);
        }
    }


    // Development Mode toggle
    if ($action === 'toggle_dev') {
        $value = isset($_POST['value']) ? $_POST['value'] : 'off';
        $resp = cf_request('PATCH', "zones/{$CF_ZONE_ID}/settings/development_mode", ['value' => $value], $CF_API_BASE, $CF_API_TOKEN);
        if ($resp['status'] !== 200 || empty($resp['json']['success'])) {
            $liveform->mark_error('error', lang('Development Mode toggle failed') . ': ' . h(pg_cloudflare_answer_reason($resp)));
        } else {
            $liveform->add_notice(lang(array('string' => 'Development Mode updated to {var:1}.', 'vars' => pg_cloudflare_setting_value_label($value))));
            log_activity(lang(array('string' => 'Cloudflare {var:1} updated to {var:2}.', 'vars' => array(lang('Development Mode'), pg_cloudflare_setting_value_label($value)))), $_SESSION['sessionusername']);
        }
    }
    
    // Under Attack Mode toggle
    if ($action === 'toggle_uam') {
        $value = isset($_POST['value']) ? $_POST['value'] : 'medium';
        $resp = cf_request('PATCH', "zones/{$CF_ZONE_ID}/settings/security_level", ['value' => $value], $CF_API_BASE, $CF_API_TOKEN);
        if ($resp['status'] !== 200 || empty($resp['json']['success'])) {
            $liveform->mark_error('error', lang('Under Attack Mode toggle failed') . ': ' . h(pg_cloudflare_answer_reason($resp)));
        } else {
            $liveform->add_notice(lang(array('string' => 'Under Attack Mode updated to {var:1}.', 'vars' => pg_cloudflare_setting_value_label($value))));
            log_activity(lang(array('string' => 'Cloudflare {var:1} updated to {var:2}.', 'vars' => array(lang('Under Attack Mode'), pg_cloudflare_setting_value_label($value)))), $_SESSION['sessionusername']);
        }
    }
    
    // Always Use HTTPS toggle
    if ($action === 'toggle_always_https') {
        $value = isset($_POST['value']) ? $_POST['value'] : 'off';
        $resp = cf_request('PATCH', "zones/{$CF_ZONE_ID}/settings/always_use_https", ['value' => $value], $CF_API_BASE, $CF_API_TOKEN);
        if ($resp['status'] !== 200 || empty($resp['json']['success'])) {
            $liveform->mark_error('error', lang('Always Use HTTPS toggle failed') . ': ' . h(pg_cloudflare_answer_reason($resp)));
        } else {
            $liveform->add_notice(lang(array('string' => 'Always Use HTTPS updated to {var:1}.', 'vars' => pg_cloudflare_setting_value_label($value))));
            log_activity(lang(array('string' => 'Cloudflare {var:1} updated to {var:2}.', 'vars' => array(lang('Always Use HTTPS'), pg_cloudflare_setting_value_label($value)))), $_SESSION['sessionusername']);
        }
    }
    
    // Brotli toggle
    if ($action === 'toggle_brotli') {
        $value = isset($_POST['value']) ? $_POST['value'] : 'off';
        $resp = cf_request('PATCH', "zones/{$CF_ZONE_ID}/settings/brotli", ['value' => $value], $CF_API_BASE, $CF_API_TOKEN);
        if ($resp['status'] !== 200 || empty($resp['json']['success'])) {
            $liveform->mark_error('error', lang('Brotli toggle failed') . ': ' . h(pg_cloudflare_answer_reason($resp)));
        } else {
            $liveform->add_notice(lang(array('string' => 'Brotli updated to {var:1}.', 'vars' => pg_cloudflare_setting_value_label($value))));
            log_activity(lang(array('string' => 'Cloudflare {var:1} updated to {var:2}.', 'vars' => array(lang('Brotli'), pg_cloudflare_setting_value_label($value)))), $_SESSION['sessionusername']);
        }
    }
    
    // Rocket Loader toggle
    if ($action === 'toggle_rocket') {
        $value = isset($_POST['value']) ? $_POST['value'] : 'off';
        $resp = cf_request('PATCH', "zones/{$CF_ZONE_ID}/settings/rocket_loader", ['value' => $value], $CF_API_BASE, $CF_API_TOKEN);
        if ($resp['status'] !== 200 || empty($resp['json']['success'])) {
            $msg = lang('Rocket Loader toggle failed (feature may be deprecated)');
            $msg .= ': ' . h(pg_cloudflare_answer_reason($resp));
            $liveform->mark_error('error', $msg);
        } else {
            $liveform->add_notice(lang(array('string' => 'Rocket Loader updated to {var:1}.', 'vars' => pg_cloudflare_setting_value_label($value))));
            log_activity(lang(array('string' => 'Cloudflare {var:1} updated to {var:2}.', 'vars' => array(lang('Rocket Loader'), pg_cloudflare_setting_value_label($value)))), $_SESSION['sessionusername']);
        }
    }
    
    // Clear Cache
    if ($action === 'clear_cache') {
        $resp = cf_request('POST', "zones/{$CF_ZONE_ID}/purge_cache", ['purge_everything' => true], $CF_API_BASE, $CF_API_TOKEN);
        if ($resp['status'] !== 200 || empty($resp['json']['success'])) {
            $liveform->mark_error('error', lang('Cache purge failed') . ': ' . h(pg_cloudflare_answer_reason($resp)));
        } else {
            $liveform->add_notice(lang('Cache successfully purged.'));
            log_activity(lang('Cloudflare cache purged.'), $_SESSION['sessionusername']);
        }
    }

    // WebP at a picture's own address: the Cache Rule that keeps a copy per
    // format. It is added beside the zone's other cache rules, or put right
    // when it was changed by hand; a token that may not read or write cache
    // rules gets Cloudflare's reason and the steps on the card.
    if ($action === 'image_vary_rule') {
        $cache_rules_path = "zones/{$CF_ZONE_ID}/rulesets/phases/http_request_cache_settings/entrypoint";
        $resp_rules = cf_request('GET', $cache_rules_path, null, $CF_API_BASE, $CF_API_TOKEN);
        $vary_plan = pg_cloudflare_image_vary_plan($resp_rules);
        $vary_rule = pg_cloudflare_image_vary_rule();
        $resp = null;

        if ($vary_plan['do'] === 'create') {
            $resp = cf_request('PUT', $cache_rules_path, ['rules' => [$vary_rule]], $CF_API_BASE, $CF_API_TOKEN);
        } elseif ($vary_plan['do'] === 'add') {
            $resp = cf_request('POST', "zones/{$CF_ZONE_ID}/rulesets/" . $vary_plan['ruleset_id'] . '/rules', $vary_rule, $CF_API_BASE, $CF_API_TOKEN);
        } elseif ($vary_plan['do'] === 'update') {
            $resp = cf_request('PATCH', "zones/{$CF_ZONE_ID}/rulesets/" . $vary_plan['ruleset_id'] . '/rules/' . $vary_plan['rule_id'], $vary_rule, $CF_API_BASE, $CF_API_TOKEN);
        }

        if ($vary_plan['do'] === 'none') {
            $liveform->add_notice(lang('The cache rule is already in place.'));
        } elseif ($vary_plan['do'] === 'failed') {
            $liveform->mark_error('error', lang('The cache rules could not be read') . ': ' . h(pg_cloudflare_answer_reason($resp_rules)));
        } elseif (pg_cloudflare_answer_failed($resp)) {
            $liveform->mark_error('error', lang('The cache rule could not be written') . ': ' . h(pg_cloudflare_answer_reason($resp)));
        } else {
            $liveform->add_notice(lang('The cache rule was written. Check it through Cloudflare in a minute.'));
            log_activity(lang('Cloudflare cache rule for WebP at the picture\'s own address written.'), $_SESSION['sessionusername']);
        }
    }

    // The edge check (includes/fn/image_vary_check.php, the test the general
    // job runs too): sets the confirmation (bit 8 of
    // config.image_derivative_formats) only when each browser got its own
    // copy out of the edge's cache, and takes it back when the edge gave one
    // copy to both or was not seen keeping either.
    if (($action === 'image_vary_check') && pg_image_delivery_ready()) {
        $same_address = pg_image_delivery()['same_address'];

        if (empty($same_address['on'])) {
            $liveform->mark_error('error', lang('Switch on "Send WebP at the picture\'s own address" in Site Settings › Features › Images first.'));
        } else {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_vary_check.php');

            $vary_check = pg_image_vary_test_run($_SESSION['sessionusername']);
            $vary_file = h($vary_check['file']);

            switch ($vary_check['verdict']) {
                case 'ok':
                    $liveform->add_notice(lang(array('string' => 'Cloudflare kept a copy of {var:1} per format. The confirmation is set: browsers that read WebP now get it through Cloudflare.', 'vars' => $vary_file)));
                    break;

                case 'shared':
                    if ($vary_check['mode'] === 'original') {
                        $liveform->mark_error('error', lang(array('string' => 'Cloudflare gave the same copy of {var:1} to a browser that reads WebP and to one that does not, and keeps pictures marked private too. Visitors get the original through Cloudflare until a check passes.', 'vars' => $vary_file)));
                    } else {
                        $liveform->mark_error('error', lang(array('string' => 'Cloudflare gave the same copy of {var:1} to a browser that reads WebP and to one that does not: the cache rule is missing or not in effect yet. Visitors get WebP through Cloudflare, but the edge keeps no copy of pictures until a check passes.', 'vars' => $vary_file)));
                    }
                    break;

                case 'not_cached':
                    $liveform->mark_error('error', lang(array('string' => 'Cloudflare sent {var:1} in the right format each time, but the repeated requests were not answered from its cache, so it was not seen keeping a copy per format. Pictures go out through Cloudflare marked private until a check sees the cache rule at work.', 'vars' => $vary_file)));
                    break;

                case 'no_webp':
                    $liveform->mark_error('error', lang(array('string' => '{var:1} came back without WebP through the site\'s address. Check that this server writes WebP and that the address reaches this site.', 'vars' => $vary_file)));
                    break;

                case 'not_proxied':
                    $liveform->add_notice(lang('The picture did not come through Cloudflare: the site\'s address is not proxied, so nothing in between keeps a copy and no confirmation is needed.'));
                    break;

                case 'unreachable':
                    $liveform->mark_error('error', lang(array('string' => '{var:1} could not be fetched through the site\'s address: {var:2}', 'vars' => array($vary_file, h($vary_check['reason'])))));
                    break;

                default:
                    $liveform->mark_error('error', lang('No public JPEG or PNG with a lighter WebP copy was found to check with.'));
            }
        }
    }

    // PRG pattern: redirect after POST so a refresh does not repeat the action.
    // A toggled switch gets focus back on the new page, and a custom period
    // keeps its dates.
    $redirect_query = [];
    $switch_ids = ['toggle_dev' => 'cf_dev', 'toggle_uam' => 'cf_uam', 'toggle_always_https' => 'cf_https', 'toggle_brotli' => 'cf_brotli', 'toggle_rocket' => 'cf_rocket'];
    if (isset($switch_ids[$action])) {
        $redirect_query['focus'] = $switch_ids[$action];
    }
    foreach (['start_date', 'end_date'] as $date_key) {
        if (isset($_POST[$date_key]) && is_string($_POST[$date_key]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST[$date_key])) {
            $redirect_query[$date_key] = $_POST[$date_key];
        }
    }
    header("Location: ".$_SERVER['PHP_SELF'].($redirect_query ? '?'.http_build_query($redirect_query) : ''));
    exit;
}

// -------------------- FETCH DATA --------------------

// DNS records, 100 a page: every page is read, so a zone with more records
// lists (and can edit) them all, not only the first 100.
$resp_dns = cf_request('GET', "zones/{$CF_ZONE_ID}/dns_records?per_page=100", null, $CF_API_BASE, $CF_API_TOKEN);
$dns_more_records = array();
$dns_page_error = '';
$resp_dns_page = $resp_dns;
while (($dns_next_page = pg_cloudflare_dns_next_page($resp_dns_page)) > 0) {
    $resp_dns_page = cf_request('GET', "zones/{$CF_ZONE_ID}/dns_records?per_page=100&page=" . $dns_next_page, null, $CF_API_BASE, $CF_API_TOKEN);
    if (pg_cloudflare_answer_failed($resp_dns_page)) {
        $dns_page_error = pg_cloudflare_answer_reason($resp_dns_page);
        break;
    }
    if (is_array($resp_dns_page['json']['result'] ?? null)) {
        $dns_more_records = array_merge($dns_more_records, $resp_dns_page['json']['result']);
    }
}

$permission_errors = array();

if (!($resp_dns['status'] === 200 && !empty($resp_dns['json']['success']))) {
    $err = isset($resp_dns['json']['errors'][0]['message']) ? $resp_dns['json']['errors'][0]['message'] : lang('Unknown error');
    if ($resp_dns['status'] === 403 && (stripos($err, 'Authentication') !== false || stripos($err, 'permission') !== false)) {
        $permission_errors[] = lang('This token does not have the required permission for DNS Management (Zone.DNS.Edit).');
    } else {
        $permission_errors[] = lang(array('string' => 'DNS records request failed: {var:1}', 'vars' => h(pg_cloudflare_answer_reason($resp_dns))));
    }
} elseif ($dns_page_error !== '') {
    // A later page failed: the records read so far are listed, and the
    // reason says the list is not complete.
    $permission_errors[] = lang(array('string' => 'DNS records request failed: {var:1}', 'vars' => h($dns_page_error)));
}

// Zone settings. A read that fails (a token without Zone Settings Read, a
// timeout) is reported with the other errors and its switch is drawn
// disabled, instead of showing Off for a setting that may be on.
$zone_settings = array(
    'development_mode' => array('cf_dev', lang('Development Mode'), 'off'),
    'security_level'   => array('cf_uam', lang('Under Attack Mode'), 'medium'),
    'always_use_https' => array('cf_https', lang('Always Use HTTPS'), 'off'),
    'brotli'           => array('cf_brotli', lang('Brotli'), 'off'),
    'rocket_loader'    => array('cf_rocket', lang('Rocket Loader'), 'off'),
);
$setting_values = array();
$unread_switches = array();
foreach ($zone_settings as $setting => $setting_info) {
    $resp_setting = cf_request('GET', "zones/{$CF_ZONE_ID}/settings/" . $setting, null, $CF_API_BASE, $CF_API_TOKEN);
    if (pg_cloudflare_answer_failed($resp_setting)) {
        $setting_values[$setting] = $setting_info[2];
        $unread_switches[$setting_info[0]] = true;
        $permission_errors[] = lang(array('string' => '{var:1} could not be read: {var:2}', 'vars' => array($setting_info[1], h(pg_cloudflare_answer_reason($resp_setting)))));
    } else {
        $setting_value = $resp_setting['json']['result']['value'] ?? null;
        $setting_values[$setting] = is_string($setting_value) ? $setting_value : $setting_info[2];
    }
}
$dev_mode     = $setting_values['development_mode'];
$uam_mode     = $setting_values['security_level'];
$always_https = $setting_values['always_use_https'];
$brotli       = $setting_values['brotli'];
$rocket       = $setting_values['rocket_loader'];

// A refused token is one reason, not one per read: the reads after the
// first refusal were not sent (cf_request()).
if (cf_token_refusal() !== null) {
    $permission_errors = array(h(pg_cloudflare_answer_reason(cf_token_refusal()))
        . ' <a href="https://dash.cloudflare.com/profile/api-tokens" target="_blank" rel="noopener noreferrer">' . lang('Open API Tokens on Cloudflare') . '</a>');
}

// Without this a token lacking the DNS permission produced an empty record
// table and no explanation; the reasons are shown with the other form errors.
// The zone-setting reads above add theirs the same way.
foreach ($permission_errors as $index => $permission_error) {
    $liveform->mark_error('permission_' . $index, $permission_error);
}

$records = ($resp_dns['status'] === 200 && !empty($resp_dns['json']['success']))
    ? array_merge(is_array($resp_dns['json']['result'] ?? null) ? $resp_dns['json']['result'] : array(), $dns_more_records)
    : array();

// -------------------- AUDIT LOGS FETCH --------------------
$audit_logs = array();
$audit_error = '';

// Read the account ID from config, or fall back to the zone lookup below.
if (defined('CLOUDFLARE_ACCOUNT_ID') && !empty(CLOUDFLARE_ACCOUNT_ID)) {
    $CF_ACCOUNT_ID = CLOUDFLARE_ACCOUNT_ID;
} else {
    // Not in config: fetch the account ID from the zone via the API.
    $resp_zone = cf_request('GET', "zones/{$CF_ZONE_ID}", null, $CF_API_BASE, $CF_API_TOKEN);
    if ($resp_zone['status'] === 200 && !empty($resp_zone['json']['success'])) {
        $CF_ACCOUNT_ID = isset($resp_zone['json']['result']['account']['id']) 
            ? $resp_zone['json']['result']['account']['id'] 
            : '';
    }
    if (cf_token_refusal() !== null) {
        $audit_error = h(pg_cloudflare_answer_reason(cf_token_refusal()));
    } elseif (empty($CF_ACCOUNT_ID)) {
        $audit_error = lang('CLOUDFLARE_ACCOUNT_ID could not be determined. Define it in your config or ensure token has Zone:Read permission.');
    }
}

if (!empty($CF_ACCOUNT_ID)) {
    $audit_since  = date('Y-m-d', strtotime('-7 days'));
    $audit_before = date('Y-m-d');

    if (isset($_REQUEST['log_start'], $_REQUEST['log_end']) && is_string($_REQUEST['log_start']) && is_string($_REQUEST['log_end'])) {
        $log_start = trim($_REQUEST['log_start']);
        $log_end   = trim($_REQUEST['log_end']);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $log_start) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $log_end)) {
            $audit_since  = $log_start;
            $audit_before = $log_end;
        }
    }

    $audit_url = "accounts/{$CF_ACCOUNT_ID}/logs/audit?since={$audit_since}&before=" . pg_cloudflare_audit_before($audit_before) . "&per_page=50";
    $resp_audit = cf_request('GET', $audit_url, null, $CF_API_BASE, $CF_API_TOKEN);

    if ($resp_audit['status'] === 200 && !empty($resp_audit['json']['success'])) {
        $audit_logs = isset($resp_audit['json']['result']) ? $resp_audit['json']['result'] : array();
    } else {
        $audit_error = lang(array('string' => 'Audit Logs API error (HTTP {var:1})', 'vars' => $resp_audit['status']));
        $audit_error .= ': ' . h(pg_cloudflare_answer_reason($resp_audit));
    }
}

// -------------------- FIREWALL EVENTS FETCH (GraphQL) --------------------
$fw_start = date('Y-m-d', strtotime('-7 days'));
$fw_end   = date('Y-m-d');

if (isset($_REQUEST['log_start'], $_REQUEST['log_end']) && is_string($_REQUEST['log_start']) && is_string($_REQUEST['log_end'])) {
    $log_start = trim($_REQUEST['log_start']);
    $log_end   = trim($_REQUEST['log_end']);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $log_start) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $log_end)) {
        $fw_start = $log_start;
        $fw_end   = $log_end;
    }
}

$fw_query = [
    'query' => 'query {
        viewer {
            zones(filter: { zoneTag: "'.$CF_ZONE_ID.'" }) {
                firewallEventsAdaptiveGroups(
                    limit: 50,
                    filter: { date_geq: "'.$fw_start.'", date_leq: "'.$fw_end.'" }
                ) {
                    dimensions {
                        action
                        clientIP
                        rayName
                    }
                    sum {
                        requests
                    }
                    max {
                        occurred_at
                    }
                }
            }
        }
    }'
];

$resp_fw = cf_graphql($fw_query, $CF_API_TOKEN);
$firewall_events = array();
$firewall_error = '';
if (pg_cloudflare_answer_failed($resp_fw, true)) {
    // A refused read (no Analytics permission, a range the plan does not
    // cover) is shown in the table instead of "No firewall events".
    $firewall_error = lang(array('string' => 'Firewall events request failed: {var:1}', 'vars' => h(pg_cloudflare_answer_reason($resp_fw))));
} elseif (!empty($resp_fw['json']['data']['viewer']['zones'][0]['firewallEventsAdaptiveGroups'])) {
    $firewall_events = $resp_fw['json']['data']['viewer']['zones'][0]['firewallEventsAdaptiveGroups'];
}

// -------------------- BUILD LOG TABLES --------------------
// Audit Logs table
$audit_rows = '';
if (!empty($audit_logs)) {
    foreach ($audit_logs as $log) {
        // Action: V2 = object, V1 = string
        if (is_array($log['action'])) {
            $action_type   = isset($log['action']['type']) ? (string)$log['action']['type'] : '-';
            $action_result = isset($log['action']['result']) ? (string)$log['action']['result'] : '';
            $action = $action_type . ($action_result ? ' (' . $action_result . ')' : '');
        } else {
            $action = isset($log['action']) ? (string)$log['action'] : '-';
        }

        // Actor
        $actor = '-';
        if (isset($log['actor']['email'])) {
            $actor = (string)$log['actor']['email'];
        } elseif (isset($log['actor']['ip'])) {
            $actor = (string)$log['actor']['ip'];
        } elseif (isset($log['actor']['id'])) {
            $actor = (string)$log['actor']['id'];
        }

        // Resource (V2: resource.product)
        $resource = '-';
        if (isset($log['resource']['product']) && is_string($log['resource']['product'])) {
            $resource = (string)$log['resource']['product'];
        } elseif (isset($log['resource']['type']) && is_string($log['resource']['type'])) {
            $resource = (string)$log['resource']['type'];
        }

        // Zone (V2: zone.name)
        $zone_name = '-';
        if (isset($log['zone']['name']) && is_string($log['zone']['name'])) {
            $zone_name = (string)$log['zone']['name'];
        }

        $timestamp = isset($log['timestamp']) ? (string)$log['timestamp'] : '-';

        $badge_class = '';
        if (stripos($action, 'delete') !== false) $badge_class = 'pg-tone-rose';
        elseif (stripos($action, 'create') !== false) $badge_class = 'pg-tone-teal';
        elseif (stripos($action, 'update') !== false || stripos($action, 'change') !== false) $badge_class = 'pg-tone-amber';
        elseif (stripos($action, 'login') !== false) $badge_class = 'pg-tone-blue';

        $audit_rows .= '<tr>
            <td><small>'.htmlspecialchars($timestamp, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401).'</small></td>
            <td><span class="pg-pill '.$badge_class.'">'.htmlspecialchars($action, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401).'</span></td>
            <td>'.htmlspecialchars($actor, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401).'</td>
            <td><small>'.htmlspecialchars($resource, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401).'</small></td>
            <td><small>'.htmlspecialchars($zone_name, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401).'</small></td>
        </tr>';
    }
} else {
    $audit_error_msg = !empty($audit_error) 
        ? $audit_error 
        : lang('No audit logs found for this period.');
    $audit_rows = '<tr><td colspan="5" class="text-center fg-danger">'.$audit_error_msg.'</td></tr>';
}



// Firewall Events table
$fw_rows = '';
if (!empty($firewall_events)) {
    foreach ($firewall_events as $event) {
        $fw_action = isset($event['dimensions']['action']) ? htmlspecialchars((string)$event['dimensions']['action'], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401) : '-';
        $fw_ip     = isset($event['dimensions']['clientIP']) ? htmlspecialchars((string)$event['dimensions']['clientIP'], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401) : '-';
        $fw_ray    = isset($event['dimensions']['rayName']) ? htmlspecialchars((string)$event['dimensions']['rayName'], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401) : '-';
        $fw_count  = isset($event['sum']['requests']) ? (int)$event['sum']['requests'] : 0;
        $fw_time   = isset($event['max']['occurred_at']) ? htmlspecialchars((string)$event['max']['occurred_at'], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401) : '-';

        $fw_badge = '';
        if ($fw_action === 'block') $fw_badge = 'pg-tone-rose';
        elseif ($fw_action === 'challenge') $fw_badge = 'pg-tone-amber';
        elseif ($fw_action === 'jschallenge') $fw_badge = 'pg-tone-amber';
        elseif ($fw_action === 'managed_challenge') $fw_badge = 'pg-tone-blue';
        elseif ($fw_action === 'allow') $fw_badge = 'pg-tone-teal';

        $fw_rows .= '<tr>
            <td><small>'.$fw_time.'</small></td>
            <td><span class="pg-pill '.$fw_badge.'">'.$fw_action.'</span></td>
            <td>'.$fw_ip.'</td>
            <td>'.$fw_count.'</td>
            <td><small>'.$fw_ray.'</small></td>
        </tr>';
    }
} else {
    $fw_rows = ($firewall_error !== '')
        ? '<tr><td colspan="5" class="text-center fg-danger">' . $firewall_error . '</td></tr>'
        : '<tr><td colspan="5" class="text-center fg-secondary">' . lang('No firewall events found for this period.') . '</td></tr>';
}


// Log date range values for form
$log_start_val = (isset($_REQUEST['log_start']) && is_string($_REQUEST['log_start'])) ? h($_REQUEST['log_start']) : date('Y-m-d', strtotime('-7 days'));
$log_end_val   = (isset($_REQUEST['log_end']) && is_string($_REQUEST['log_end']))     ? h($_REQUEST['log_end'])   : date('Y-m-d');


// -------------------- ANALYTICS --------------------
// cf_read_analytics: the three GraphQL reads behind the analytics cards, sent
// once per page; pg_cloudflare_analytics_totals() sums them and keeps the
// reason of a failed read.
function cf_read_analytics($CF_API_TOKEN, $CF_ZONE_ID, $days, $start_date = null, $end_date = null) {

    // Every date of the range is asked for: "-N days" … today is N + 1
    // dates, and a limit of N left one out.
    $range = pg_cloudflare_analytics_range($days, $start_date, $end_date, time());
    $start = $range['start'];
    $end   = $range['end'];
    $limit = $range['limit'];

    // ---- Requests, Bandwidth, Cached ----
    $graphql_query = [
      'query' => 'query {
        viewer {
          zones(filter: { zoneTag: "'.$CF_ZONE_ID.'" }) {
            httpRequests1dGroups(limit: '.$limit.', filter: {
              date_geq: "'.$start.'",
              date_leq: "'.$end.'"
            }) {
              sum {
                requests
                bytes
                cachedRequests
                cachedBytes
              }
            }
          }
        }
      }'
    ];

    $resp = cf_graphql($graphql_query, $CF_API_TOKEN);

    // ---- Unique Visitors ----
    $graphql_uniques = [
      'query' => 'query {
        viewer {
          zones(filter: { zoneTag: "'.$CF_ZONE_ID.'" }) {
            httpRequestsAdaptiveGroups(
              limit: 1000,
              filter: { date_geq: "'.$start.'", date_leq: "'.$end.'" }
            ) {
              sum { visits }
            }
          }
        }
      }'
    ];

    $resp_uniques = cf_graphql($graphql_uniques, $CF_API_TOKEN);
    $resp_uniques2 = null;

    // No visits counted (or the read refused): ask the daily uniques instead.
    $first = pg_cloudflare_analytics_totals($resp, $resp_uniques, null);
    if ($first['uniques'] === 0) {
        $graphql_uniques2 = [
            'query' => 'query {
                viewer {
                  zones(filter: { zoneTag: "'.$CF_ZONE_ID.'" }) {
                    httpRequests1dGroups(
                      limit: '.$limit.',
                      filter: { date_geq: "'.$start.'", date_leq: "'.$end.'" }
                    ) {
                      uniq { uniques }
                    }
                  }
                }
            }'
        ];
        $resp_uniques2 = cf_graphql($graphql_uniques2, $CF_API_TOKEN);
    }

    return pg_cloudflare_analytics_totals($resp, $resp_uniques, $resp_uniques2);
}


// -------------------- PERIOD + CUSTOM RANGE + REFRESH --------------------
if (!isset($_SESSION['software']['cloudflare']['analytics']['period'])) {
    $_SESSION['software']['cloudflare']['analytics']['period'] = '30d';
}
if (isset($_REQUEST['period'])) {
    $_SESSION['software']['cloudflare']['analytics']['period'] = is_string($_REQUEST['period']) ? $_REQUEST['period'] : '30d';
}
$period = ($_SESSION['software']['cloudflare']['analytics']['period'] ?? '');

$start_date = null;
$end_date   = null;

switch ($period) {
    case '24h':   $days = 1;   break;
    case '7d':    $days = 7;   break;
    case '30d':   $days = 30;  break;
    case 'all':   $days = 500; break;
    case 'custom':
        if (isset($_REQUEST['start_date'], $_REQUEST['end_date']) &&
            is_string($_REQUEST['start_date']) && is_string($_REQUEST['end_date']) &&
            preg_match('/^\d{4}-\d{2}-\d{2}$/', $_REQUEST['start_date']) &&
            preg_match('/^\d{4}-\d{2}-\d{2}$/', $_REQUEST['end_date'])) {
            $start_date = $_REQUEST['start_date'];
            $end_date   = $_REQUEST['end_date'];
            $days = pg_cloudflare_analytics_range(0, $start_date, $end_date, time())['limit'];
        } else {
            $days = 30;
        }
        break;
    default:      $days = 30;  break;
}

// The switches and Clear Cache post their own form: a custom period sends its
// dates along so the redirect keeps them, and the switch toggled last gets
// focus back after the redirect.
$period_fields = ($start_date !== null)
    ? '<input type="hidden" name="start_date" value="' . h($start_date) . '"><input type="hidden" name="end_date" value="' . h($end_date) . '">'
    : '';
$focus_switch = (isset($_GET['focus']) && is_string($_GET['focus'])) ? $_GET['focus'] : '';
$switch_focus = function ($id) use ($focus_switch) {
    return ($id === $focus_switch) ? ' autofocus' : '';
};
// A switch whose setting could not be read is disabled and says so, rather
// than showing Off.
$switch_unread = function ($id) use ($unread_switches) {
    return isset($unread_switches[$id]) ? ' disabled aria-describedby="' . $id . '_unread"' : '';
};
$switch_unread_note = function ($id) use ($unread_switches) {
    return isset($unread_switches[$id]) ? '<div id="' . $id . '_unread" class="form-text fg-danger">' . lang('Could not be read from Cloudflare.') . '</div>' : '';
};


// WebP at a picture's own address: whether the Cache Rule that keeps a copy
// per format is in place, and the confirmation the edge check sets. Shown
// once the image delivery columns exist (2026.11.0).
$image_vary_card = '';
if (pg_image_delivery_ready()) {
    $resp_cache_rules = cf_request('GET', "zones/{$CF_ZONE_ID}/rulesets/phases/http_request_cache_settings/entrypoint", null, $CF_API_BASE, $CF_API_TOKEN);
    $image_vary_plan = pg_cloudflare_image_vary_plan($resp_cache_rules);
    $image_same_address = pg_image_delivery()['same_address'];

    if ($image_vary_plan['do'] === 'none') {
        $image_vary_state = '<span class="pg-pill pg-tone-teal">' . lang('In place') . '</span>';
    } elseif ($image_vary_plan['do'] === 'update') {
        $image_vary_state = '<span class="pg-pill pg-tone-amber">' . lang('Changed on Cloudflare') . '</span>';
    } elseif ($image_vary_plan['do'] === 'failed') {
        $image_vary_state = '<span class="pg-pill">' . lang('Could not be read') . '</span> <span class="pg-text-meta fg-danger">' . h(pg_cloudflare_answer_reason($resp_cache_rules)) . '</span>';
    } else {
        $image_vary_state = '<span class="pg-pill pg-tone-amber">' . lang('Not written') . '</span>';
    }

    $image_vary_steps_open = ($image_vary_plan['do'] === 'failed') ? ' open' : '';
    $image_vary_rule = pg_cloudflare_image_vary_rule();

    $image_vary_card = '
    <!-- WebP at the picture\'s own address -->
    <div class="card my-7">
      <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('WebP at the picture\'s own address') . '</h2>
      <div class="card-body">
        <p class="pg-text-2">' . lang('A browser that reads WebP and one that does not are sent different files at the same address. Cloudflare keeps one copy per address unless a cache rule tells it to keep a copy per format; until a check here sees it do so, pictures go out through Cloudflare marked private, so it keeps no copy of them.') . '</p>
        <dl class="row small">
          <dt class="md:col-4">' . lang('Cache rule') . '</dt>
          <dd class="md:col-8">' . $image_vary_state . '</dd>
          <dt class="md:col-4">' . lang('Send WebP at the picture\'s own address') . '</dt>
          <dd class="md:col-8">' . (!empty($image_same_address['on']) ? '<span class="pg-pill pg-tone-teal">' . lang('On') . '</span>' : '<span class="pg-pill">' . lang('Off') . '</span>') . '</dd>
          <dt class="md:col-4">' . lang('The CDN keeps a copy per format') . '</dt>
          <dd class="md:col-8">' . (!empty($image_same_address['cdn']) ? '<span class="pg-pill pg-tone-teal">' . lang('Confirmed') . '</span>' : '<span class="pg-pill">' . lang('Not confirmed') . '</span>') . '</dd>
        </dl>
        <div class="d-flex flex-wrap gap-3">
          ' . (($image_vary_plan['do'] !== 'none') ? '<form method="post" class="disable_shortcut">' . get_token_field() . $period_fields . '
            <input type="hidden" name="action" value="image_vary_rule">
            <button type="submit" class="pg-button pg-button-quiet"><i class="bi bi-cloud-upload" aria-hidden="true"></i>' . lang('Write the cache rule') . '</button>
          </form>' : '') . '
          <form method="post" class="disable_shortcut">' . get_token_field() . $period_fields . '
            <input type="hidden" name="action" value="image_vary_check">
            <button type="submit" class="pg-button pg-button-quiet"' . (empty($image_same_address['on']) ? ' disabled aria-describedby="image_vary_check_off"' : '') . '><i class="bi bi-check2-circle" aria-hidden="true"></i>' . lang('Check through Cloudflare') . '</button>
          </form>
        </div>
        ' . (empty($image_same_address['on']) ? '<div id="image_vary_check_off" class="form-text">' . lang('Switch on "Send WebP at the picture\'s own address" in Site Settings › Features › Images first.') . '</div>' : '') . '
        <details class="mt-5"' . $image_vary_steps_open . '>
          <summary>' . lang('Add the rule by hand') . '</summary>
          <ol class="small mt-3">
            <li>' . lang('Writing the rule from here needs the API token permission Zone › Cache Rules › Edit. Without it, open your domain in the Cloudflare dashboard, then Caching › Cache Rules › Create rule.') . '</li>
            <li>' . lang('Name it, choose Edit expression and enter:') . ' <code>' . h($image_vary_rule['expression']) . '</code></li>
            <li>' . lang('Cache eligibility: Eligible for cache. Vary: for Accept choose Normalize with the media type image/webp; for other headers, Pass through.') . '</li>
            <li>' . lang('Deploy the rule, wait a minute, then press Check through Cloudflare here.') . '</li>
          </ol>
        </details>
      </div>
    </div>';
}

$analytics = cf_read_analytics($CF_API_TOKEN, $CF_ZONE_ID, $days, $start_date, $end_date);
$analytics_reasons = array_unique(array_filter(array($analytics['error'], $analytics['uniques_error'])));
// A refused token is already said above the cards.
$analytics_note = ($analytics_reasons && (cf_token_refusal() === null))
    ? '<p class="fg-danger small">' . h(lang(array('string' => 'Analytics could not be read: {var:1}', 'vars' => implode(' ', $analytics_reasons)))) . '</p>'
    : '';


// -------------------- DNS TABLE --------------------
// Every record is printed: the list table driver sorts and searches them in
// the browser (browser mode) and keeps a heading's sort. A row's Delete asks,
// then posts the one form below the list (no form inside a row).
$dns_columns = array(
    'name' => array('heading' => lang('Name')),
    'type' => array('heading' => lang('Type'), 'kind' => 'badge'),
    'content' => array('heading' => lang('Content')),
    'ttl' => array('heading' => lang('TTL'), 'kind' => 'number'),
    'proxied' => array('heading' => lang('Proxied'), 'kind' => 'badge'),
    'actions' => array('heading' => lang('Actions'), 'kind' => 'actions'),
);
$dns_sort_columns = array();

foreach ($dns_columns as $key => $spec) {
    if ($key !== 'actions') {
        $dns_sort_columns[$key] = $spec['heading'];
    }
}

$dns_state = pg_list_state('cloudflare_dns', $dns_sort_columns, array('sort' => 'type', 'order' => 'asc'));
$dns_rows = array();

foreach ($records as $r) {
    $data_content = isset($r['content']) ? $r['content'] : (isset($r['data']['target']) ? $r['data']['target'] : '');
        $attrs = 'data-id="'.htmlspecialchars((string)$r['id'], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401).'" 
              data-type="'.htmlspecialchars((string)$r['type'], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401).'" 
              data-name="'.htmlspecialchars((string)$r['name'], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401).'" 
              data-content="'.htmlspecialchars((string)$data_content, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401).'" 
              data-ttl="'.(int)$r['ttl'].'" 
              data-proxied="'.(!empty($r['proxied']) ? '1' : '0').'"';


    // Cloudflare returns an MX priority at the top level of the record; an
    // SRV one sits in data, with the top-level value as the fallback.
    if ($r['type'] === 'MX' && isset($r['priority'])) {
        $attrs .= ' data-priority="'.(int)$r['priority'].'"';
    }

    if ($r['type'] === 'SRV' && !empty($r['data'])) {
        foreach ($r['data'] as $k => $v) {
            $v = is_array($v) ? json_encode($v) : (string)$v;
            $attrs .= ' data-'.htmlspecialchars((string)$k, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401).'="'.htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401).'"';

        }
        if (!isset($r['data']['priority']) && isset($r['priority'])) {
            $attrs .= ' data-priority="'.(int)$r['priority'].'"';
        }
    }

    if ($r['type'] === 'CAA' && !empty($r['data'])) {
        foreach ($r['data'] as $k => $v) {
            $v = is_array($v) ? json_encode($v) : (string)$v;
            $attrs .= ' data-' . htmlspecialchars((string)$k, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401) . '="' . htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401) . '"';

        }
    }


    $dns_rows[] = array(
        'id' => (string) $r['id'],
        'cells' => array(
            'name' => pg_list_cell(h(truncate($r['name'], 50)), 'align-middle', array('data-pg-sort-value' => (string) $r['name'])),
            'type' => pg_list_cell('<span class="pg-pill pg-tone-blue">' . h((string) $r['type']) . '</span>', 'align-middle', array('data-pg-sort-value' => (string) $r['type'])),
            'content' => pg_list_cell(h(truncate($data_content, 50)), 'align-middle', array('data-pg-sort-value' => (string) $data_content)),
            'ttl' => pg_list_cell(($r['ttl'] == 1) ? lang('Auto') : (string) (int) $r['ttl'], 'align-middle', array('data-pg-sort-value' => (int) $r['ttl'])),
            'proxied' => pg_list_cell(!empty($r['proxied']) ? '<span class="pg-pill pg-tone-teal">' . lang('Yes') . '</span>' : '<span class="pg-pill">' . lang('No') . '</span>', 'align-middle', array('data-pg-sort-value' => !empty($r['proxied']) ? 1 : 0)),
            'actions' => pg_list_cell('<button type="button" class="pg-icon-button pg-icon-button-sm" data-bs-toggle="dialog" data-bs-target="#editModal" aria-label="' . h(lang('Edit')) . '" ' . $attrs . '><i class="bi bi-pencil-square" aria-hidden="true"></i></button>'
                . ' <button type="button" class="pg-icon-button pg-icon-button-sm pg-cf-delete" data-id="' . h((string) $r['id']) . '" aria-label="' . h(lang('Delete')) . '"><i class="bi bi-trash" aria-hidden="true"></i></button>', 'align-middle text-nowrap'),
        ),
    );
}

$dns_list = pg_list_table_printed(array(
    'list' => 'cloudflare_dns',
    'columns' => $dns_columns,
    'levels' => $dns_state['sorts'],
    'rows' => $dns_rows,
));

// -------------------- TABS ACTIVE --------------------
$active_24h = ($period === '24h') ? 'is-active" aria-current="page' : '';
$active_7d  = ($period === '7d')  ? 'is-active" aria-current="page' : '';
$active_30d = ($period === '30d') ? 'is-active" aria-current="page' : '';
$active_all = ($period === 'all') ? 'is-active" aria-current="page' : '';
$active_cus = ($period === 'custom') ? 'is-active" aria-current="page' : '';


// -------------------- PRINT --------------------
// Form column: period, analytics, the WebP rule, DNS records and logs. Status
// column: the zone switches and Clear Cache. Each switch and button posts on
// its own, so the screen has no save bar.
print pg_page_shell([
    'title'   => lang('Cloudflare Tools'),
    'extra classes' => 'setting',
    'icon'    => 'setting',
    'heading' => lang('Cloudflare Tools'),
    'cancel'  => ['enable'=>true,'title'=>lang('Cancel')]
]) . '
<main id="content" class="container-fluid">

  <div class="row">
  <div class="col-12">
    '.$liveform->output_errors().$liveform->get_warnings().$liveform->output_notices().'
  </div>
  <div class="col-12 lg:col-8 2xl:col-9 order-1">

    <!-- Period -->
    <nav class="pg-seg pg-list-seg mb-5">
      <a class="pg-seg-item '.$active_24h.'" href="?period=24h">' . lang('24 Hours') . '</a>
      <a class="pg-seg-item '.$active_7d.'" href="?period=7d">' . lang('7 Days') . '</a>
      <a class="pg-seg-item '.$active_30d.'" href="?period=30d">' . lang('30 Days') . '</a>
      <a class="pg-seg-item '.$active_all.'" href="?period=all">' . lang('All Time') . '</a>
      <a class="pg-seg-item '.$active_cus.'" href="?period=custom">' . lang('Custom') . '</a>
    </nav>

    '.(($period === 'custom') ? '
    <!-- Custom Date Range -->
    <form method="get" class="card mb-5">
      <div class="card-body">
        <input type="hidden" name="period" value="custom">
        <input type="hidden" name="log_start" value="'.$log_start_val.'">
        <input type="hidden" name="log_end" value="'.$log_end_val.'">
        <div class="row g-5 align-items-end">
          <div class="col-12 md:col-5">
            <div class="form-field">
              <label for="cf_start_date" class="form-label">' . lang('Start Date') . '</label>
              <input type="date" data-pg-date id="cf_start_date" name="start_date" value="' . h((isset($_REQUEST['start_date']) && is_string($_REQUEST['start_date'])) ? $_REQUEST['start_date'] : '') . '" class="form-control" required>
            </div>
          </div>
          <div class="col-12 md:col-5">
            <div class="form-field">
              <label for="cf_end_date" class="form-label">' . lang('End Date') . '</label>
              <input type="date" data-pg-date id="cf_end_date" name="end_date" value="' . h((isset($_REQUEST['end_date']) && is_string($_REQUEST['end_date'])) ? $_REQUEST['end_date'] : '') . '" class="form-control" required>
            </div>
          </div>
          <div class="col-12 md:col-2">
            <button type="submit" class="pg-button pg-button-quiet w-100">' . lang('Apply') . '</button>
          </div>
        </div>
      </div>
    </form>
    ' : '').'

    <!-- Analytics -->
    <div class="pg-figures mb-5" style="--pg-figures: 5;">
      <div class="pg-card pg-figure">
        <div class="pg-figure-label">' . lang('Requests') . '</div>
        <div class="pg-figure-value">'.pg_cloudflare_analytics_card($analytics, 'requests').'</div>
      </div>
      <div class="pg-card pg-figure">
        <div class="pg-figure-label">' . lang('Unique Visitors') . '</div>
        <div class="pg-figure-value">'.pg_cloudflare_analytics_card($analytics, 'uniques').'</div>
      </div>
      <div class="pg-card pg-figure">
        <div class="pg-figure-label">' . lang('Bandwidth') . '</div>
        <div class="pg-figure-value">'.pg_cloudflare_analytics_card($analytics, 'bandwidth').'</div>
      </div>
      <div class="pg-card pg-figure">
        <div class="pg-figure-label">' . lang('Percent Cached') . '</div>
        <div class="pg-figure-value">'.pg_cloudflare_analytics_card($analytics, 'percent_cached').'</div>
      </div>
      <div class="pg-card pg-figure">
        <div class="pg-figure-label">' . lang('Cached Data') . '</div>
        <div class="pg-figure-value">'.pg_cloudflare_analytics_card($analytics, 'cached_bytes').'</div>
      </div>
    </div>
    '.$analytics_note.'

    '.$image_vary_card.'

    <!-- DNS Records -->
    <section class="card my-7" aria-labelledby="cf_dns_title">
      <div class="card-header bg-reset border-0 d-flex flex-wrap gap-3 justify-content-between align-items-center">
        <h2 id="cf_dns_title" class="pg-title-section mb-0">' . lang('DNS Records') . '</h2>
        <div class="ms-auto d-flex flex-wrap justify-content-end gap-3 align-items-center">
          ' . pg_list_table_search_box('cloudflare_dns') . '
          <button type="button" class="pg-button pg-button-fill" data-bs-toggle="dialog" data-bs-target="#addModal"><i class="bi bi-plus-circle" aria-hidden="true"></i> <span class="pg-btn-label">' . lang('Add Record') . '</span></button>
        </div>
      </div>
      <div class="card-body p-0">
        ' . pg_list_table_html($dns_list['source'], $dns_list['page'], lang('DNS Records')) . '
      </div>
    </section>
    <form method="post" id="pg-cf-delete-form" class="d-none">
      ' . get_token_field() . '
      <input type="hidden" name="action" value="delete_record">
      <input type="hidden" name="id" value="">
    </form>

    <!-- Zone Logs: the date range filters this card; it keeps a custom
         analytics period, whose dates are not kept in the session. -->
    <section class="card my-7" aria-labelledby="cf_logs_title">
      <div class="card-header bg-reset border-0">
        <h2 id="cf_logs_title" class="pg-title-section mb-0">' . lang('Zone Logs') . '</h2>
      </div>
      <div class="card-body">

        <form method="get" class="mb-7">'.$period_fields.'
          <div class="row g-5 align-items-end">
            <div class="col-12 md:col-5">
              <div class="form-field">
                <label for="cf_log_start" class="form-label">' . lang('Start Date') . '</label>
                <input type="date" data-pg-date id="cf_log_start" name="log_start" value="'.$log_start_val.'" class="form-control" required>
              </div>
            </div>
            <div class="col-12 md:col-5">
              <div class="form-field">
                <label for="cf_log_end" class="form-label">' . lang('End Date') . '</label>
                <input type="date" data-pg-date id="cf_log_end" name="log_end" value="'.$log_end_val.'" class="form-control" required>
              </div>
            </div>
            <div class="col-12 md:col-2">
              <button type="submit" class="pg-button pg-button-quiet w-100"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Refresh Logs') . '</span></button>
            </div>
          </div>
        </form>

        <h3 class="pg-group-label mb-5">' . lang('Audit Logs') . ' <small class="pg-text-meta">(' . lang('Account Activity') . ')</small></h3>
        <div class="table-responsive mb-7">
          <table class="table table-hover mb-0 pg-embedded-table">
            <thead><tr><th scope="col">' . lang('Timestamp') . '</th><th scope="col">' . lang('Action') . '</th><th scope="col">' . lang('Actor') . '</th><th scope="col">' . lang('Resource') . '</th><th scope="col">' . lang('Zone') . '</th></tr></thead>
            <tbody>'.$audit_rows.'</tbody>
          </table>
        </div>

        <h3 class="pg-group-label mb-5">' . lang('Firewall Events') . ' <small class="pg-text-meta">(' . lang('Security Events') . ')</small></h3>
        <div class="table-responsive">
          <table class="table table-hover mb-0 pg-embedded-table">
            <thead><tr><th scope="col">' . lang('Time') . '</th><th scope="col">' . lang('Action') . '</th><th scope="col">' . lang('Client IP') . '</th><th scope="col">' . lang('Requests') . '</th><th scope="col">' . lang('Ray ID') . '</th></tr></thead>
            <tbody>'.$fw_rows.'</tbody>
          </table>
        </div>

      </div>
    </section>

  </div>
  <div class="col-12 lg:col-4 2xl:col-3 order-2">
    <div class="position-sticky my-7" style="top:3.3rem;">
      <!-- Settings -->
      <div class="card">
      <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Settings') . '</h2>
        <div class="card-body">
          <!-- Development Mode -->
          <form method="post" class="disable_shortcut mb-5">'.get_token_field().$period_fields.'
            <input type="hidden" name="action" value="toggle_dev">
            <input type="hidden" name="value" value="'.($dev_mode==="on"?"off":"on").'">
            <div class="form-field">
              <div class="switch"><input class="" type="checkbox" id="cf_dev" onchange="this.form.submit()"'.$switch_focus('cf_dev').' '.($dev_mode==="on"?"checked":"").$switch_unread('cf_dev').'></div>
              <label class="" for="cf_dev">' . lang('Development Mode') . '</label>
              '.$switch_unread_note('cf_dev').'
            </div>
          </form>
          <!-- Under Attack Mode -->
          <form method="post" class="disable_shortcut mb-5">'.get_token_field().$period_fields.'
            <input type="hidden" name="action" value="toggle_uam">
            <input type="hidden" name="value" value="'.($uam_mode==="under_attack"?"medium":"under_attack").'">
            <div class="form-field">
              <div class="switch"><input class="" type="checkbox" id="cf_uam" onchange="this.form.submit()"'.$switch_focus('cf_uam').' '.($uam_mode==="under_attack"?"checked":"").$switch_unread('cf_uam').'></div>
              <label class="" for="cf_uam">' . lang('Under Attack Mode') . '</label>
              '.$switch_unread_note('cf_uam').'
            </div>
          </form>
          <!-- Always Use HTTPS -->
          <form method="post" class="disable_shortcut mb-5">'.get_token_field().$period_fields.'
            <input type="hidden" name="action" value="toggle_always_https">
            <input type="hidden" name="value" value="'.($always_https==="on"?"off":"on").'">
            <div class="form-field">
              <div class="switch"><input class="" type="checkbox" id="cf_https" onchange="this.form.submit()"'.$switch_focus('cf_https').' '.($always_https==="on"?"checked":"").$switch_unread('cf_https').'></div>
              <label class="" for="cf_https">' . lang('Always Use HTTPS') . '</label>
              '.$switch_unread_note('cf_https').'
            </div>
          </form>
          <!-- Brotli -->
          <form method="post" class="disable_shortcut mb-5">'.get_token_field().$period_fields.'
            <input type="hidden" name="action" value="toggle_brotli">
            <input type="hidden" name="value" value="'.($brotli==="on"?"off":"on").'">
            <div class="form-field">
              <div class="switch"><input class="" type="checkbox" id="cf_brotli" onchange="this.form.submit()"'.$switch_focus('cf_brotli').' '.($brotli==="on"?"checked":"").$switch_unread('cf_brotli').'></div>
              <label class="" for="cf_brotli">' . lang('Brotli') . '</label>
              '.$switch_unread_note('cf_brotli').'
            </div>
          </form>
          <!-- Rocket Loader -->
          <form method="post" class="disable_shortcut mb-5">'.get_token_field().$period_fields.'
            <input type="hidden" name="action" value="toggle_rocket">
            <input type="hidden" name="value" value="'.($rocket==="on"?"off":"on").'">
            <div class="form-field">
              <div class="switch"><input class="" type="checkbox" id="cf_rocket" onchange="this.form.submit()"'.$switch_focus('cf_rocket').' '.($rocket==="on"?"checked":"").$switch_unread('cf_rocket').'></div>
              <label class="" for="cf_rocket">' . lang('Rocket Loader') . '</label>
              '.$switch_unread_note('cf_rocket').'
            </div>
          </form>
          <!-- Clear Cache -->
          <form method="post" class="disable_shortcut">'.get_token_field().$period_fields.'
            <input type="hidden" name="action" value="clear_cache">
            <button type="submit" class="pg-button pg-button-danger w-100"><i class="bi bi-trash" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Clear Cache') . '</span></button>
          </form>
        </div>
      </div>
    </div>
  </div>
  </div>

<!-- Add Record dialog -->
<dialog class="dialog" id="addModal" aria-labelledby="addModal_title">
    <form method="post" class="d-contents">
      '.get_token_field().'
      <input type="hidden" name="action" value="add_record">
      <div class="dialog-header"><h5 class="dialog-title" id="addModal_title">' . lang('Add DNS Record') . '</h5><button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button></div>
      <div class="dialog-body">
        <div class="row g-5">
          <div class="col-12 md:col-6">
            <div class="form-field">
              <label for="add_type" class="form-label">' . lang('Type') . '</label>
              <select name="type" id="add_type" class="form-control" required><option value="A">A</option><option value="AAAA">AAAA</option><option value="CNAME">CNAME</option><option value="TXT">TXT</option><option value="MX">MX</option><option value="NS">NS</option><option value="SRV">SRV</option><option value="CAA">CAA</option></select>
            </div>
          </div>
          <div class="col-12 md:col-6">
            <div class="form-field">
              <label for="add_ttl" class="form-label">' . lang('TTL') . '</label>
              <select name="ttl" id="add_ttl" class="form-control"><option value="1">' . lang('Auto') . '</option><option value="60">' . lang('1 min') . '</option><option value="300">' . lang('5 min') . '</option><option value="3600" selected>' . lang('1 hour') . '</option><option value="86400">' . lang('1 day') . '</option></select>
            </div>
          </div>
          <div class="col-12">
            <div class="form-field">
              <label for="add_name" class="form-label">' . lang('Name') . '</label>
              <input type="text" name="name" id="add_name" class="form-control" required>
            </div>
          </div>
          <div class="col-12 common-content">
            <div class="form-field">
              <label for="add_content" class="form-label">' . lang('Content') . '</label>
              <input type="text" name="content" id="add_content" class="form-control">
            </div>
          </div>
          <div class="col-12 proxied-only">
            <div class="form-field"><input class="check" type="checkbox" name="proxied" id="add_proxied"><label for="add_proxied">' . lang('Proxied') . '</label></div>
          </div>
          <!-- MX -->
          <div class="col-12 type-extra type-mx d-none">
            <div class="form-field">
              <label for="add_priority" class="form-label">' . lang('Priority') . '</label>
              <input type="number" name="priority" id="add_priority" class="form-control" min="0" max="65535">
            </div>
          </div>
          <!-- SRV -->
          <div class="col-12 type-extra type-srv d-none">
            <div class="row g-5">
              <div class="col-12 md:col-6">
                <div class="form-field">
                  <label for="add_service" class="form-label">' . lang('Service') . '</label>
                  <input type="text" name="service" id="add_service" class="form-control">
                </div>
              </div>
              <div class="col-12 md:col-6">
                <div class="form-field">
                  <label for="add_proto" class="form-label">' . lang('Protocol') . '</label>
                  <input type="text" name="proto" id="add_proto" class="form-control">
                </div>
              </div>
              <div class="col-12 md:col-4">
                <div class="form-field">
                  <label for="add_priority2" class="form-label">' . lang('Priority') . '</label>
                  <input type="number" name="priority" id="add_priority2" class="form-control" min="0" max="65535">
                </div>
              </div>
              <div class="col-12 md:col-4">
                <div class="form-field">
                  <label for="add_weight" class="form-label">' . lang('Weight') . '</label>
                  <input type="number" name="weight" id="add_weight" class="form-control" min="0" max="65535">
                </div>
              </div>
              <div class="col-12 md:col-4">
                <div class="form-field">
                  <label for="add_port" class="form-label">' . lang('Port') . '</label>
                  <input type="number" name="port" id="add_port" class="form-control" min="0" max="65535">
                </div>
              </div>
              <div class="col-12">
                <div class="form-field">
                  <label for="add_target" class="form-label">' . lang('Target') . '</label>
                  <input type="text" name="target" id="add_target" class="form-control">
                </div>
              </div>
            </div>
          </div>
          <!-- CAA -->
          <div class="col-12 type-extra type-caa d-none">
            <div class="row g-5">
              <div class="col-12 md:col-4">
                <div class="form-field">
                  <label for="add_flags" class="form-label">' . lang('Flags') . '</label>
                  <input type="number" name="flags" id="add_flags" class="form-control" min="0" max="255">
                </div>
              </div>
              <div class="col-12 md:col-8">
                <div class="form-field">
                  <label for="add_tag" class="form-label">' . lang('Tag') . '</label>
                  <select name="tag" id="add_tag" class="form-control"><option value="issue">issue</option><option value="issuewild">issuewild</option><option value="iodef">iodef</option></select>
                </div>
              </div>
              <div class="col-12">
                <div class="form-field">
                  <label for="add_value" class="form-label">' . lang('Value') . '</label>
                  <input type="text" name="value" id="add_value" class="form-control">
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="dialog-footer"><button type="submit" class="pg-button pg-button-fill">' . lang('Add') . '</button></div>
    </form>
</dialog>

<!-- Edit Record dialog -->
<dialog class="dialog" id="editModal" aria-labelledby="editModal_title">
    <form method="post" class="d-contents">
      '.get_token_field().'
      <input type="hidden" name="action" value="edit_record">
      <input type="hidden" name="id" id="edit_id">
      <div class="dialog-header"><h5 class="dialog-title" id="editModal_title">' . lang('Edit DNS Record') . '</h5><button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button></div>
      <div class="dialog-body">
        <div class="row g-5">
          <div class="col-12 md:col-6">
            <div class="form-field">
              <label for="edit_type" class="form-label">' . lang('Type') . '</label>
              <select name="type" id="edit_type" class="form-control" required><option value="A">A</option><option value="AAAA">AAAA</option><option value="CNAME">CNAME</option><option value="TXT">TXT</option><option value="MX">MX</option><option value="NS">NS</option><option value="SRV">SRV</option><option value="CAA">CAA</option></select>
            </div>
          </div>
          <div class="col-12 md:col-6">
            <div class="form-field">
              <label for="edit_ttl" class="form-label">' . lang('TTL') . '</label>
              <select name="ttl" id="edit_ttl" class="form-control"><option value="1">' . lang('Auto') . '</option><option value="60">' . lang('1 min') . '</option><option value="300">' . lang('5 min') . '</option><option value="3600">' . lang('1 hour') . '</option><option value="86400">' . lang('1 day') . '</option></select>
            </div>
          </div>
          <div class="col-12">
            <div class="form-field">
              <label for="edit_name" class="form-label">' . lang('Name') . '</label>
              <input type="text" name="name" id="edit_name" class="form-control" required>
            </div>
          </div>
          <div class="col-12 common-content">
            <div class="form-field">
              <label for="edit_content" class="form-label">' . lang('Content') . '</label>
              <input type="text" name="content" id="edit_content" class="form-control">
            </div>
          </div>
          <div class="col-12 proxied-only">
            <div class="form-field"><input class="check" type="checkbox" name="proxied" id="edit_proxied"><label for="edit_proxied">' . lang('Proxied') . '</label></div>
          </div>
          <!-- MX -->
          <div class="col-12 type-extra type-mx d-none">
            <div class="form-field">
              <label for="edit_priority" class="form-label">' . lang('Priority') . '</label>
              <input type="number" name="priority" id="edit_priority" class="form-control" min="0" max="65535">
            </div>
          </div>
          <!-- SRV -->
          <div class="col-12 type-extra type-srv d-none">
            <div class="row g-5">
              <div class="col-12 md:col-6">
                <div class="form-field">
                  <label for="edit_service" class="form-label">' . lang('Service') . '</label>
                  <input type="text" name="service" id="edit_service" class="form-control">
                </div>
              </div>
              <div class="col-12 md:col-6">
                <div class="form-field">
                  <label for="edit_proto" class="form-label">' . lang('Protocol') . '</label>
                  <input type="text" name="proto" id="edit_proto" class="form-control">
                </div>
              </div>
              <div class="col-12 md:col-4">
                <div class="form-field">
                  <label for="edit_priority2" class="form-label">' . lang('Priority') . '</label>
                  <input type="number" name="priority" id="edit_priority2" class="form-control" min="0" max="65535">
                </div>
              </div>
              <div class="col-12 md:col-4">
                <div class="form-field">
                  <label for="edit_weight" class="form-label">' . lang('Weight') . '</label>
                  <input type="number" name="weight" id="edit_weight" class="form-control" min="0" max="65535">
                </div>
              </div>
              <div class="col-12 md:col-4">
                <div class="form-field">
                  <label for="edit_port" class="form-label">' . lang('Port') . '</label>
                  <input type="number" name="port" id="edit_port" class="form-control" min="0" max="65535">
                </div>
              </div>
              <div class="col-12">
                <div class="form-field">
                  <label for="edit_target" class="form-label">' . lang('Target') . '</label>
                  <input type="text" name="target" id="edit_target" class="form-control">
                </div>
              </div>
            </div>
          </div>
          <!-- CAA -->
          <div class="col-12 type-extra type-caa d-none">
            <div class="row g-5">
              <div class="col-12 md:col-4">
                <div class="form-field">
                  <label for="edit_flags" class="form-label">' . lang('Flags') . '</label>
                  <input type="number" name="flags" id="edit_flags" class="form-control" min="0" max="255">
                </div>
              </div>
              <div class="col-12 md:col-8">
                <div class="form-field">
                  <label for="edit_tag" class="form-label">' . lang('Tag') . '</label>
                  <select name="tag" id="edit_tag" class="form-control"><option value="issue">issue</option><option value="issuewild">issuewild</option><option value="iodef">iodef</option></select>
                </div>
              </div>
              <div class="col-12">
                <div class="form-field">
                  <label for="edit_value" class="form-label">' . lang('Value') . '</label>
                  <input type="text" name="value" id="edit_value" class="form-control">
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="dialog-footer"><button type="submit" class="pg-button pg-button-fill">' . lang('Save') . '</button></div>
    </form>
</dialog>

<script>
function toggleExtraFields(selectEl, modalPrefix) {
  const modal = document.getElementById(modalPrefix+"Modal");
  const type = selectEl.value.toLowerCase();
  const hideProxied = ["txt","mx","ns"].includes(type);
  const hideContent = ["srv","caa"].includes(type);

  // A hidden group is disabled as well, so its fields are not posted: the
  // MX and SRV priority boxes share one name and the last one would win.
  const show = function (el, visible) {
    el.classList.toggle("d-none", !visible);
    el.querySelectorAll("input, select").forEach(field => { field.disabled = !visible; });
  };
  modal.querySelectorAll(".type-extra").forEach(el => show(el, el.classList.contains("type-"+type)));
  modal.querySelectorAll(".common-content").forEach(el => show(el, !hideContent));
  modal.querySelectorAll(".proxied-only").forEach(el => show(el, !hideProxied));

  // Every type that shows Content (A, AAAA, CNAME, TXT, MX, NS) needs it.
  modal.querySelectorAll(".common-content input").forEach(field => { field.required = !hideContent; });
}

document.addEventListener("DOMContentLoaded", function() {
  const addType = document.querySelector("#add_type");
  if (addType) {
    addType.addEventListener("change", () => toggleExtraFields(addType, "add"));
    toggleExtraFields(addType, "add");
  }
  const editType = document.querySelector("#edit_type");
  if (editType) {
    editType.addEventListener("change", () => toggleExtraFields(editType, "edit"));
    toggleExtraFields(editType, "edit");
  }

  // Delete of a record: confirmed, then the one form below the list is
  // posted. Delegated, since the list table driver draws its rows again.
  document.addEventListener("click", function (event) {
    var button = event.target && event.target.closest ? event.target.closest(".pg-cf-delete") : null;
    if (!button) return;
    event.preventDefault();
    pgConfirm({title: ' . json_encode(lang('Delete')) . ', message: ' . json_encode(lang('Are you sure you want to delete this record?')) . ', confirmText: ' . json_encode(lang('Delete')) . ', cancelText: ' . json_encode(lang('Cancel')) . ', variant: "danger"}).then(function (ok) {
      if (!ok) return;
      var form = document.getElementById("pg-cf-delete-form");
      form.elements["id"].value = button.getAttribute("data-id") || "";
      form.submit();
    });
  });

  var editModal = document.getElementById("editModal");
  pgUI.dialog.on(editModal, "show", function (event) {
    var button = event.relatedTarget;
    document.getElementById("edit_id").value      = button.getAttribute("data-id");
    document.getElementById("edit_type").value    = button.getAttribute("data-type");
    document.getElementById("edit_name").value    = button.getAttribute("data-name");
    document.getElementById("edit_content").value = button.getAttribute("data-content") || "";
    // A TTL the list does not offer (1800, 120) gets its own option, so the
    // record is sent back with the TTL it has instead of none.
    var editTtl = document.getElementById("edit_ttl");
    var ttl = button.getAttribute("data-ttl") || "1";
    editTtl.value = ttl;
    if (editTtl.value !== ttl) {
      var ttlOption = document.createElement("option");
      ttlOption.value = ttl;
      ttlOption.textContent = ttl;
      editTtl.appendChild(ttlOption);
      editTtl.value = ttl;
    }
    document.getElementById("edit_proxied").checked = (button.getAttribute("data-proxied") === "1");

    if (button.getAttribute("data-type")==="MX") {
      document.getElementById("edit_priority").value = button.getAttribute("data-priority") || "";
    }

    // SRV populate
    if (button.getAttribute("data-type")==="SRV") {
      document.getElementById("edit_service").value   = button.getAttribute("data-service") || "";
      document.getElementById("edit_proto").value     = button.getAttribute("data-proto") || "";
      document.getElementById("edit_priority2").value = button.getAttribute("data-priority") || "";
      document.getElementById("edit_weight").value    = button.getAttribute("data-weight") || "";
      document.getElementById("edit_port").value      = button.getAttribute("data-port") || "";
      document.getElementById("edit_target").value    = button.getAttribute("data-target") || "";
    }

    // CAA populate
    if (button.getAttribute("data-type")==="CAA") {
      document.getElementById("edit_flags").value = button.getAttribute("data-flags") || "";
      document.getElementById("edit_tag").value   = button.getAttribute("data-tag") || "";
      document.getElementById("edit_value").value = button.getAttribute("data-value") || "";
    }

    // show the fields that match the selected type
    toggleExtraFields(document.getElementById("edit_type"), "edit");
  });
});
</script>

</main>
' . get_date_picker_format() . pg_fields_script() . pg_js_bundle_tags('assets/js/pg_list_table.min.js') . output_footer();

$liveform->remove_form();
?>
