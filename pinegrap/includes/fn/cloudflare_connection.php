<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Cloudflare: the site's API token and zone, typed on its page of
 * Connections (connections.php?service=cloudflare) and kept in the
 * connect_apps row of provider "cloudflare": the token sealed in its secret
 * and never shown back, the zone's id and name, its account's id and the
 * saving date in its options. Cloudflare Tools (cloudflare.php), its entry
 * in System tools and the Connections row read it through
 * pg_cloudflare_connection(). A hosted or demonstration site has none: its
 * hosting platform runs the CDN.
 *
 * The pure parts (a typed token's form, the zones of an answer, what a
 * tokens/verify answer says, the zone chosen for the site's host, the row's
 * state) are tested in tests/cloudflare_connection_test.php.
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
 * The connect_apps provider key the connection is kept under.
 *
 * @return string
 */
function pg_cloudflare_provider()
{
    return 'cloudflare';
}

/**
 * Cloudflare's API address, every path below it.
 *
 * @return string
 */
function pg_cloudflare_api_base()
{
    return 'https://api.cloudflare.com/client/v4/';
}

/**
 * How long a checked token waits on the page for its zone to be chosen.
 *
 * @return int seconds
 */
function pg_cloudflare_check_ttl()
{
    return 1800;
}

/**
 * Whether the site can have no Cloudflare connection: a hosted or
 * demonstration site, whose hosting platform runs its CDN.
 *
 * @return bool
 */
function pg_cloudflare_closed()
{
    return function_exists('pg_hosted') && pg_hosted();
}

/**
 * A typed API token as it is used, or '' when it cannot be one: spaces
 * around it are dropped; Cloudflare's tokens are letters, digits, "-" and
 * "_". Pure.
 *
 * @param mixed $typed
 * @return string
 */
function pg_cloudflare_token_clean($typed)
{
    if (!is_string($typed)) {
        return '';
    }

    $typed = trim($typed);

    return preg_match('~^[A-Za-z0-9_-]{20,200}$~D', $typed) ? $typed : '';
}

/**
 * A zone or account id as Cloudflare writes it (32 hexadecimal characters,
 * lower case), or ''. Pure.
 *
 * @param mixed $id
 * @return string
 */
function pg_cloudflare_id_clean($id)
{
    if (!is_string($id)) {
        return '';
    }

    $id = strtolower(trim($id));

    return preg_match('~^[0-9a-f]{32}$~D', $id) ? $id : '';
}

/**
 * The zones of a zones answer of Cloudflare's API, each with its id, name
 * and account id; a zone whose id or name cannot be read is left out. Pure.
 *
 * @param mixed $json the decoded answer
 * @return array list of array('id', 'name', 'account_id')
 */
function pg_cloudflare_zones_from_answer($json)
{
    $zones = array();

    if (!is_array($json) || empty($json['success'])) {
        return $zones;
    }

    $list = isset($json['result']) && is_array($json['result']) ? $json['result'] : array();

    // One zone's answer (zones/{id}) has the zone itself as its result.
    if (isset($list['id'])) {
        $list = array($list);
    }

    foreach ($list as $zone) {

        if (!is_array($zone)) {
            continue;
        }

        $id = pg_cloudflare_id_clean(isset($zone['id']) ? $zone['id'] : '');
        $name = (isset($zone['name']) && is_string($zone['name'])) ? strtolower(trim($zone['name'])) : '';

        if (($id === '') || !preg_match('~^[a-z0-9.-]{1,253}$~D', $name)) {
            continue;
        }

        $zones[] = array(
            'id'         => $id,
            'name'       => $name,
            'account_id' => pg_cloudflare_id_clean(isset($zone['account']['id']) ? $zone['account']['id'] : ''),
        );

    }

    return $zones;
}

/**
 * The zone chosen already for the site's host: the one whose name is the
 * host or ends it after a dot, the longest when several do
 * (shop.example.com is in "shop.example.com" before "example.com"); '' when
 * none does. Pure.
 *
 * @param array  $zones list of array('id', 'name')
 * @param string $host  the site's host name, a port allowed
 * @return string the zone's id
 */
function pg_cloudflare_zone_for_host($zones, $host)
{
    $host = strtolower(trim((string) $host));
    $host = rtrim(preg_replace('~:\d+$~', '', $host), '.');

    $chosen = '';
    $length = 0;

    if ($host === '') {
        return $chosen;
    }

    foreach ((array) $zones as $zone) {

        $name = isset($zone['name']) ? strtolower((string) $zone['name']) : '';

        if (($name === '') || (strlen($name) <= $length)) {
            continue;
        }

        if (($host === $name) || (substr($host, -(strlen($name) + 1)) === '.' . $name)) {
            $chosen = (string) $zone['id'];
            $length = strlen($name);
        }

    }

    return $chosen;
}

/**
 * The state of the Connections row: 'closed' on a hosted or demonstration
 * site (one muted line, no pill and no page), 'connected' with a token and a
 * zone stored, else 'not_connected'. Pure.
 *
 * @param bool       $closed     pg_cloudflare_closed()
 * @param array|null $connection pg_cloudflare_connection()
 * @return string
 */
function pg_cloudflare_row_state($closed, $connection)
{
    if ($closed) {
        return 'closed';
    }

    return (is_array($connection) && !empty($connection['token']) && !empty($connection['zone_id'])) ? 'connected' : 'not_connected';
}

/**
 * The site's Cloudflare connection: token, zone_id, zone_name, account_id
 * and saved (a Unix time); null when none is stored, the row is switched
 * off, its token cannot be opened (no encryption key, or a changed one) or
 * the site is hosted. Read once per request.
 *
 * @param bool $fresh read the row again (after a save or a removal)
 * @return array|null
 */
function pg_cloudflare_connection($fresh = false)
{
    static $connection = false;

    if (($connection !== false) && !$fresh) {
        return $connection;
    }

    $connection = null;

    if (pg_cloudflare_closed() || !function_exists('pg_connect_schema_ready') || !pg_connect_schema_ready()) {
        return $connection;
    }

    $app = pg_connect_app(pg_cloudflare_provider());

    if (!is_array($app) || !$app['enabled']) {
        return $connection;
    }

    $token = pg_cloudflare_token_clean($app['client_secret']);
    $zone_id = pg_cloudflare_id_clean(isset($app['options']['zone_id']) ? $app['options']['zone_id'] : '');

    if (($token === '') || ($zone_id === '')) {
        return $connection;
    }

    $connection = array(
        'token'      => $token,
        'zone_id'    => $zone_id,
        'zone_name'  => isset($app['options']['zone_name']) ? (string) $app['options']['zone_name'] : '',
        'account_id' => pg_cloudflare_id_clean(isset($app['options']['account_id']) ? $app['options']['account_id'] : ''),
        'saved'      => isset($app['options']['saved']) ? (int) $app['options']['saved'] : 0,
        'purge_together' => pg_cloudflare_purge_together($app['options']),
    );

    return $connection;
}

/**
 * Whether the site has a Cloudflare connection: the Connections row's state
 * reader and the gate of Cloudflare Tools and its System tools entry.
 *
 * @return bool
 */
function pg_cloudflare_connected()
{
    return pg_cloudflare_row_state(pg_cloudflare_closed(), pg_cloudflare_connection()) === 'connected';
}

/**
 * Why the page takes no token on this site, '' when it does: a hosted or
 * demonstration site, a database not upgraded yet, or no encryption key to
 * seal the token with.
 *
 * @return string
 */
function pg_cloudflare_settings_refusal()
{
    if (pg_cloudflare_closed()) {
        return lang('Not available on this site: the hosting platform runs its CDN.');
    }

    if (!pg_connect_schema_ready()) {
        return lang('The database has not been upgraded yet. Run the software update first.');
    }

    if (!pg_connect_can_seal()) {
        return lang('This site has no encryption key, so the token cannot be kept. Reset the encryption key first.');
    }

    return '';
}

/**
 * One call to Cloudflare's API with a token, as cloudflare.php's
 * cf_request() answers: array('status' => int, 'json' => mixed).
 *
 * @param string $token
 * @param string $path below pg_cloudflare_api_base()
 * @return array
 */
function pg_cloudflare_api_get($token, $path)
{
    $answer = pg_curl_run('GET', pg_cloudflare_api_base() . ltrim($path, '/'), array(
        'headers'         => array('Authorization: Bearer ' . $token, 'Content-Type: application/json'),
        'timeout'         => 20,
        'connect_timeout' => 20,
    ));

    return array('status' => (int) $answer['status'], 'json' => json_decode((string) $answer['body'], true));
}

/**
 * What a tokens/verify answer says of the token: 'active', 'inactive' (known
 * but disabled or expired), 'unknown' (refused as a token Cloudflare does
 * not know: HTTP 401 or a token-unknown code) or 'failed' (any other
 * refusal, a missing permission or no answer, whose reason is shown). Pure.
 *
 * user/tokens/verify knows user tokens only: it refuses an account-owned
 * token as unknown (code 1000, HTTP 401), which is then verified at
 * accounts/{account_id}/tokens/verify.
 *
 * @param array $answer as pg_cloudflare_api_get()
 * @return string
 */
function pg_cloudflare_token_verdict($answer)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cloudflare_tools.php');

    if (pg_cloudflare_answer_failed($answer)) {
        return pg_cloudflare_token_rejected($answer) ? 'unknown' : 'failed';
    }

    if (isset($answer['json']['result']['status']) && ($answer['json']['result']['status'] !== 'active')) {
        return 'inactive';
    }

    return 'active';
}

/**
 * The account whose tokens/verify is asked for a token the user endpoint
 * does not know: the one account all its zones belong to, '' when no zone
 * names one or they name two (an account-owned token reads one account's
 * zones). Pure.
 *
 * @param array $zones as pg_cloudflare_zones_from_answer()
 * @return string
 */
function pg_cloudflare_token_account($zones)
{
    $account = '';

    foreach ((array) $zones as $zone) {

        $id = isset($zone['account_id']) ? (string) $zone['account_id'] : '';

        if ($id === '') {
            continue;
        }

        if (($account !== '') && ($account !== $id)) {
            return '';
        }

        $account = $id;

    }

    return $account;
}

/**
 * Asks Cloudflare about a token before anything is saved: is it one it knows
 * and active, then which zones it reads. A user token is verified at
 * user/tokens/verify; one that endpoint does not know may be account-owned:
 * its zones are read with it and their account's tokens/verify is asked.
 *
 * @param string $token a token pg_cloudflare_token_clean() accepted
 * @return array ok (bool), reason (string, not escaped), zones (as
 *               pg_cloudflare_zones_from_answer())
 */
function pg_cloudflare_check_token($token)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cloudflare_tools.php');

    $result = array('ok' => false, 'reason' => '', 'zones' => array());

    // A token Cloudflare does not know is said so here, where it was typed;
    // the general sentence sends the reader to this very page.
    $unknown = lang('Cloudflare does not know this token.');
    $inactive = lang('Cloudflare knows this token, but it is not active.');

    $verify = pg_cloudflare_api_get($token, 'user/tokens/verify');
    $verdict = pg_cloudflare_token_verdict($verify);

    if ($verdict === 'failed') {
        $result['reason'] = pg_cloudflare_answer_reason($verify);
        return $result;
    }

    if ($verdict === 'inactive') {
        $result['reason'] = $inactive;
        return $result;
    }

    $account_owned = ($verdict === 'unknown');

    // Up to 250 zones, five pages of 50: more than a site's token reads.
    for ($page = 1; $page <= 5; $page++) {

        $answer = pg_cloudflare_api_get($token, 'zones?per_page=50&page=' . $page);

        if (pg_cloudflare_answer_failed($answer)) {
            $result['reason'] = ($account_owned && pg_cloudflare_token_rejected($answer)) ? $unknown : pg_cloudflare_answer_reason($answer);
            return $result;
        }

        $result['zones'] = array_merge($result['zones'], pg_cloudflare_zones_from_answer($answer['json']));

        $pages = isset($answer['json']['result_info']['total_pages']) ? (int) $answer['json']['result_info']['total_pages'] : 1;

        if ($page >= $pages) {
            break;
        }

    }

    if (!$result['zones']) {
        $result['reason'] = lang('Cloudflare knows this token, but it reads no zone. Give it Zone › Zone › Read on the site\'s zone.');
        return $result;
    }

    if ($account_owned) {

        $account = pg_cloudflare_token_account($result['zones']);

        if ($account === '') {
            $result['reason'] = $unknown;
            return $result;
        }

        $verify = pg_cloudflare_api_get($token, 'accounts/' . rawurlencode($account) . '/tokens/verify');
        $verdict = pg_cloudflare_token_verdict($verify);

        if ($verdict !== 'active') {
            $result['reason'] = ($verdict === 'unknown') ? $unknown : (($verdict === 'inactive') ? $inactive : pg_cloudflare_answer_reason($verify));
            return $result;
        }

    }

    $result['ok'] = true;

    return $result;
}

/**
 * Reads the chosen zone with the token at saving, so only a zone the token
 * reads is stored, with its name and account.
 *
 * @param string $token
 * @param string $zone_id
 * @return array ok (bool), reason (string, not escaped), zone (array('id',
 *               'name', 'account_id') when ok)
 */
function pg_cloudflare_zone_read($token, $zone_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cloudflare_tools.php');

    $answer = pg_cloudflare_api_get($token, 'zones/' . rawurlencode($zone_id));

    if (pg_cloudflare_answer_failed($answer)) {
        return array('ok' => false, 'reason' => pg_cloudflare_answer_reason($answer), 'zone' => null);
    }

    $zones = pg_cloudflare_zones_from_answer($answer['json']);

    if (!$zones || ($zones[0]['id'] !== $zone_id)) {
        return array('ok' => false, 'reason' => lang('Cloudflare did not answer.'), 'zone' => null);
    }

    return array('ok' => true, 'reason' => '', 'zone' => $zones[0]);
}

/**
 * A checked token sealed for the form's next step, with the time of the
 * check; '' when the site cannot seal.
 *
 * @param string $token
 * @param int    $now
 * @return string
 */
function pg_cloudflare_check_seal($token, $now)
{
    return pg_connect_seal(array('token' => (string) $token, 'checked' => (int) $now));
}

/**
 * The token a sealed check carries, '' when it cannot be opened, is no
 * token or is older than pg_cloudflare_check_ttl().
 *
 * @param mixed $sealed
 * @param int   $now
 * @return string
 */
function pg_cloudflare_check_open($sealed, $now)
{
    if (!is_string($sealed) || ($sealed === '')) {
        return '';
    }

    $data = pg_connect_unseal($sealed);
    $checked = isset($data['checked']) ? (int) $data['checked'] : 0;

    if (($checked > $now) || (($now - $checked) > pg_cloudflare_check_ttl())) {
        return '';
    }

    return pg_cloudflare_token_clean(isset($data['token']) ? $data['token'] : '');
}

/**
 * Stores the token, sealed, with the zone it reads, switched on.
 *
 * @param string $token   a checked token
 * @param array  $zone    array('id', 'name', 'account_id')
 * @param int    $user_id
 * @return bool false when the site cannot seal or the table is missing
 */
function pg_cloudflare_connection_save($token, $zone, $user_id)
{
    $token = pg_cloudflare_token_clean($token);
    $zone_id = pg_cloudflare_id_clean(isset($zone['id']) ? $zone['id'] : '');

    if (($token === '') || ($zone_id === '') || !pg_connect_schema_ready()) {
        return false;
    }

    $options = array(
        'zone_id'    => $zone_id,
        'zone_name'  => isset($zone['name']) ? (string) $zone['name'] : '',
        'account_id' => pg_cloudflare_id_clean(isset($zone['account_id']) ? $zone['account_id'] : ''),
        'saved'      => time(),
    );

    // A new token or zone keeps the switch of Cloudflare Tools as it was set.
    $existing = pg_connect_app(pg_cloudflare_provider());

    if (is_array($existing) && isset($existing['options']['purge_together'])) {
        $options['purge_together'] = pg_cloudflare_purge_together($existing['options']) ? 1 : 0;
    }

    $done = pg_connect_app_save(pg_cloudflare_provider(), '', $token, $options, true, (int) $user_id);

    pg_cloudflare_connection(true);

    return $done;
}

/**
 * Deletes the token and the zone: Cloudflare Tools closes. The token stays
 * valid at Cloudflare until it is deleted there.
 *
 * @return void
 */
function pg_cloudflare_connection_remove()
{
    if (pg_connect_schema_ready()) {
        pg_connect_app_remove(pg_cloudflare_provider());
    }

    pg_cloudflare_connection(true);
}

/**
 * Whether the switch "Clear it together with Pinegrap's cache" of Cloudflare
 * Tools is on, from the connection row's options (purge_together). On until
 * it is switched off, so a row saved before the switch existed clears too.
 *
 * @param mixed $options the row's options
 * @return bool
 */
function pg_cloudflare_purge_together($options)
{
    if (!is_array($options) || !array_key_exists('purge_together', $options)) {
        return true;
    }

    return !empty($options['purge_together']);
}

/**
 * Whether Purge cache in the panel and the end of an upgrade ask Cloudflare
 * to purge everything: a connection with a token and a zone, and the switch
 * on.
 *
 * @param array|null $connection pg_cloudflare_connection()
 * @return bool
 */
function pg_cloudflare_purge_due($connection)
{
    return is_array($connection)
        && !empty($connection['token'])
        && !empty($connection['zone_id'])
        && !empty($connection['purge_together']);
}

/**
 * Turns the switch "Clear it together with Pinegrap's cache" on or off. Only
 * the row's options change; the sealed token is not touched.
 *
 * @param bool $on
 * @return bool false when there is no row or the write failed
 */
function pg_cloudflare_purge_together_save($on)
{
    if (!pg_connect_schema_ready()) {
        return false;
    }

    $app = pg_connect_app(pg_cloudflare_provider());

    if (!is_array($app) || (($app['source'] ?? '') !== 'connect')) {
        return false;
    }

    $options = $app['options'];
    $options['purge_together'] = $on ? 1 : 0;

    $done = db("UPDATE connect_apps
        SET options = '" . e(json_encode($options)) . "', updated_timestamp = UNIX_TIMESTAMP()
        WHERE provider = '" . e(pg_cloudflare_provider()) . "'") !== false;

    pg_cloudflare_connection(true);

    return $done;
}

/**
 * Asks Cloudflare to purge everything it keeps for the zone, after Purge
 * cache in the panel or at the end of an upgrade, when pg_cloudflare_purge_due()
 * says so. A Cloudflare that does not answer stops nothing else.
 *
 * @return array|null null when not due; else ok (bool) and reason (string,
 *                    not escaped, '' when ok)
 */
function pg_cloudflare_purge_with_pinegrap()
{
    $connection = pg_cloudflare_connection();

    if (!pg_cloudflare_purge_due($connection) || !function_exists('pg_curl_run')) {
        return null;
    }

    return pg_cloudflare_purge_send($connection, array('purge_everything' => true));
}

/**
 * One purge request to the zone. The time limit is short: somebody waits on
 * the screen that asked.
 *
 * @param array $connection pg_cloudflare_connection()
 * @param array $what       the request's body: purge_everything, or prefixes
 * @return array ok (bool) and reason (string, not escaped, '' when ok)
 */
function pg_cloudflare_purge_send($connection, $what)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cloudflare_tools.php');

    $answer = pg_curl_run('POST', pg_cloudflare_api_base() . 'zones/' . rawurlencode($connection['zone_id']) . '/purge_cache', array(
        'body'            => json_encode($what),
        'headers'         => array('Authorization: Bearer ' . $connection['token'], 'Content-Type: application/json'),
        'timeout'         => 8,
        'connect_timeout' => 4,
    ));

    $answer = array('status' => (int) $answer['status'], 'json' => json_decode((string) $answer['body'], true));

    if (pg_cloudflare_answer_failed($answer)) {
        return array('ok' => false, 'reason' => pg_cloudflare_answer_reason($answer));
    }

    return array('ok' => true, 'reason' => '');
}
