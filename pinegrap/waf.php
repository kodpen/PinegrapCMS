<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Web Application Firewall
 *
 * Self-contained request firewall. Deliberately has NO dependency on
 * functions.php: it is included from two different bootstraps that do not
 * share the same set of loaded libraries.
 *
 *   router.php  -> every routed address (pages, files, robots.txt, sitemap.xml)
 *                  before it is dispatched; get_file.php never reaches init.php.
 *   init.php    -> every script that includes it: the directly requested ones
 *                  (api.php, custom_form.php, cart_action.php ...) and the routed
 *                  page scripts after the router pass.
 *
 * Both call waf_run(). Each check latches in waf_run()'s static $done array,
 * so the pass that reaches a check first decides and the second pass repeats
 * nothing.
 *
 * DESIGN RULE - FAIL OPEN.
 * Every entry point is wrapped so that an error inside the firewall can never
 * take the site down. If the schema is missing, a regex errors, or the rate
 * table is unavailable, the request is allowed through. A firewall that breaks
 * a live storefront is worse than no firewall.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Guard: this file is included from two bootstraps.
if (defined('WAF_LOADED')) {
    return;
}
define('WAF_LOADED', true);

// Anomaly score at which a request is considered an attack, per sensitivity.
// Scoring (rather than "first rule wins") is what keeps the false positive
// rate survivable: a single weak signal never blocks on its own.
define('WAF_THRESHOLD_LOW', 15);
define('WAF_THRESHOLD_MEDIUM', 10);
define('WAF_THRESHOLD_HIGH', 6);

// Hard caps so a malicious payload cannot make the scanner itself the DoS.
define('WAF_MAX_VALUE_BYTES', 8192);
define('WAF_MAX_VALUES', 250);
define('WAF_MIN_VALUE_BYTES', 3);

// Honest mentions one request may have read past (waf_read_past()).
define('WAF_MAX_MENTIONS', 30);

// Deliveries a single address may make to the ActivityPub inbox in a
// minute; see waf_handle_rate_ap_inbox().
if (!defined('WAF_AP_INBOX_RATE_LIMIT')) {
    define('WAF_AP_INBOX_RATE_LIMIT', 300);
}

// Requests a single address may send to the site's own beacon scripts in a
// minute; see waf_handle_rate_beacon().
if (!defined('WAF_BEACON_RATE_LIMIT')) {
    define('WAF_BEACON_RATE_LIMIT', 240);
}

// Status reads of walk-in queue numbers a single address may send in a
// minute; see waf_handle_rate_queue_status().
if (!defined('WAF_QUEUE_STATUS_RATE_LIMIT')) {
    define('WAF_QUEUE_STATUS_RATE_LIMIT', 240);
}

// Calls for the values of a kept page's forms a single address may send in a
// minute; see waf_handle_rate_form_values().
if (!defined('WAF_FORM_VALUES_RATE_LIMIT')) {
    define('WAF_FORM_VALUES_RATE_LIMIT', 240);
}

// Firewall log aggregation bucket, in seconds. Identical events inside one
// bucket become a single row with a hit counter rather than N rows. Five
// minutes keeps enough resolution to read an attack's shape while collapsing
// a flood by three or four orders of magnitude.
define('WAF_LOG_WINDOW', 300);

// Visitor location: the country a request comes from, for the country
// restriction below and the language redirect. Standalone like this file, and
// loaded with it so both bootstraps have it.
require_once(dirname(__FILE__) . '/includes/geo.php');


/* ─────────────────────────────────────────────────────────────────────────
   CONFIGURATION
   ───────────────────────────────────────────────────────────────────────── */

/**
 * Hand the WAF the config row a caller has already fetched.
 *
 * init.php reads the whole config table anyway; without this it would be
 * read a second time on every request just to answer "is the firewall on".
 */
function waf_prime_config($row)
{
    if (is_array($row)) {
        waf_config($row);
    }
}

/**
 * The config row the firewall already holds, or null when it has none yet.
 *
 * router.php reads the row and primes the firewall with it; init.php takes it
 * from here instead of reading the table again on every page view. Never
 * reads the table itself.
 */
function waf_config_row()
{
    $row = waf_config(null, true);

    return is_array($row) ? $row : null;
}

/**
 * Read WAF settings from the config table.
 *
 * Returns false when the schema has not been upgraded yet. Every caller
 * treats false as "firewall disabled", so a legacy install that never ran
 * the upgrade behaves exactly as it did before this file existed.
 */
function waf_config($preloaded = null, $peek = false, $reload = false)
{
    static $config = null;

    if ($peek) {
        return $config;
    }

    // A save that has just written the row asks for it again, so what the
    // rest of its request derives (the ban mirror's mode, proxies and log
    // switch) is the saved state rather than the one the request began with.
    if ($reload) {
        $config = null;
        waf_config_reloaded(true);
    }

    if ($preloaded !== null && $config === null) {
        $config = $preloaded;
        return $config;
    }

    if ($config !== null) {
        return $config;
    }

    $config = false;

    if (!isset(db::$con) || !db::$con) {
        return $config;
    }

    // SELECT * rather than naming the columns: on an install that has not
    // run the upgrade yet, naming waf_enabled would be a fatal query error,
    // and this code runs on every single request. Presence is checked on the
    // returned row instead, which costs one query rather than a probe plus
    // a select.
    $result = @mysqli_query(db::$con, "SELECT * FROM config LIMIT 1");

    if (!$result) {
        return $config;
    }

    $row = @mysqli_fetch_assoc($result);

    if (!$row) {
        return $config;
    }

    $config = $row;

    return $config;
}

/**
 * Has waf_config() been read again in this request since init.php defined
 * WAF_ENABLED from the row? Then the constant may be older than the row.
 *
 * @param bool|null $set true to record a reload
 * @return bool
 */
function waf_config_reloaded($set = null)
{
    static $reloaded = false;

    if ($set !== null) {
        $reloaded = (bool) $set;
    }

    return $reloaded;
}

/**
 * Has the 2026.2.4 upgrade run?
 *
 * Kept separate from waf_config() because the config row is still needed on a
 * pre-upgrade install: block_unknown_bots lives there and predates this file.
 * Folding the two together is what would silently switch off an operator's
 * existing bot filter the moment they took this update without upgrading the
 * database.
 */
function waf_schema_ready()
{
    $config = waf_config();

    return (is_array($config) && isset($config['waf_enabled']));
}

/**
 * Effective mode: 'off', 'monitor' or 'block'.
 *
 * 'monitor' is the shipped default. It records exactly what 'block' would
 * have stopped without stopping anything, so an operator can read the log,
 * confirm there are no false positives on their own traffic, and only then
 * switch to 'block'.
 */
function waf_mode()
{
    // The constant wins when it exists: init.php defines it from the config
    // row, so every caller in the request gets the same answer without a
    // second read and without any chance of drift.
    if (defined('WAF_ENABLED') && !WAF_ENABLED && !waf_config_reloaded()) {
        return 'off';
    }

    if (!waf_schema_ready()) {
        return 'off';
    }

    $config = waf_config();

    if (empty($config['waf_enabled'])) {
        return 'off';
    }

    return ($config['waf_mode'] === 'block') ? 'block' : 'monitor';
}

function waf_setting($key, $default = '')
{
    $config = waf_config();

    if (!$config || !isset($config[$key])) {
        return $default;
    }

    return $config[$key];
}

function waf_threshold()
{
    $sensitivity = waf_setting('waf_sensitivity', 'medium');

    if ($sensitivity === 'low') {
        return WAF_THRESHOLD_LOW;
    }

    if ($sensitivity === 'high') {
        return WAF_THRESHOLD_HIGH;
    }

    return WAF_THRESHOLD_MEDIUM;
}


/* ─────────────────────────────────────────────────────────────────────────
   CLIENT IP RESOLUTION
   ───────────────────────────────────────────────────────────────────────── */

/**
 * Cloudflare edge ranges, used to decide whether CF-Connecting-IP can be
 * trusted. Source: https://www.cloudflare.com/ips/ (updated infrequently).
 *
 * These are only ever used to VALIDATE the peer address. An attacker who
 * sends a forged CF-Connecting-IP header from some other network is ignored,
 * because their REMOTE_ADDR is not in this list.
 */
function waf_cloudflare_ranges()
{
    return array(
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22',
        '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
        '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22',
        '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32',
        '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29',
        '2c0f:f248::/32',
    );
}

/**
 * Resolve the real visitor IP.
 *
 * Behind a reverse proxy or CDN, REMOTE_ADDR is the proxy, not the visitor.
 * That single fact breaks IP banning (you ban the CDN, i.e. everyone or
 * no one), visitor statistics and order fraud records alike.
 *
 * Proxy headers are only honoured when the peer is a KNOWN proxy, because
 * these headers are trivially forged by the client. Trusting them blindly
 * would let any attacker walk straight past an IP ban.
 */
function waf_client_ip()
{
    static $ip = null;

    // In one written form (waf_ip_normalize()): the visitor behind a
    // dual-stack socket is 1.2.3.4, not ::ffff:1.2.3.4, for the counters, the
    // bans placed on it and the log alike.
    if ($ip === null) {
        $ip = waf_ip_normalize(waf_client_ip_resolve());
    }

    return $ip;
}

/**
 * The visitor's address as the request states it, before normalisation. See
 * waf_client_ip().
 */
function waf_client_ip_resolve()
{
    static $ip = null;

    if ($ip === null) {
        $ip = waf_client_ip_resolve_with($_SERVER, waf_setting('waf_trusted_proxies', ''));
    }

    return $ip;
}

/**
 * The visitor's address a request states under a given Trusted Proxies list,
 * before normalisation. waf_client_ip_resolve() asks it with the stored list;
 * the Settings › Firewall save asks it with the list it is about to store, so
 * its own-address guard judges the address the next request will come from.
 *
 * @param array  $server  the request's server variables ($_SERVER)
 * @param string $proxies the Trusted Proxies list as stored
 * @return string
 */
function waf_client_ip_resolve_with(array $server, $proxies)
{
    $remote = isset($server['REMOTE_ADDR']) ? (string) $server['REMOTE_ADDR'] : '';
    $ip = $remote;

    if ($remote === '') {
        return $ip;
    }

    // Cloudflare (and other CDNs that copy its header) - only when the peer
    // really is a Cloudflare edge address.
    if (!empty($server['HTTP_CF_CONNECTING_IP'])
        && waf_ip_in_any($remote, waf_cloudflare_ranges())
    ) {
        $candidate = trim($server['HTTP_CF_CONNECTING_IP']);

        if (waf_is_ip($candidate)) {
            return $candidate;
        }
    }

    // Operator-declared trusted proxies (load balancer, Varnish, nginx,
    // Sucuri, a hosting edge...). Empty by default: no header is trusted
    // unless the operator explicitly says which peer may set it.
    $proxies = (string) $proxies;
    $trusted = waf_proxy_ranges($proxies);

    if (!$trusted || !waf_ip_in_any($remote, $trusted)) {
        return $ip;
    }

    // A vendor's single-value header is unambiguous, but only from the proxy
    // that sets it: most proxies add X-Forwarded-For alone and pass the
    // client's own True-Client-IP or X-Real-IP through untouched, so reading
    // every vendor header from every trusted peer let a visitor name any
    // address. Each entry says which one its proxy sets
    // (waf_proxy_client_headers()); an entry saved before that choice existed
    // keeps reading all of them, CF-Connecting-IP first.
    //
    // CF-Connecting-IP matters for Cloudflare Tunnel. With a tunnel there is
    // no inbound connection from a Cloudflare edge address at all -
    // cloudflared runs beside the origin and connects outward, so the peer is
    // 127.0.0.1 and the edge-range check above never fires. The header is
    // still authoritative once the operator lists the tunnel's own address
    // with it, and it is preferred over X-Forwarded-For because cloudflared
    // passes a bogus XFF through when the visitor supplies one (cloudflared
    // issue #1426).
    foreach (waf_proxy_client_headers($proxies, $remote) as $header) {
        if (!empty($server[$header])) {
            $candidate = trim($server[$header]);

            if (waf_is_ip($candidate)) {
                return $candidate;
            }
        }
    }

    if (!empty($server['HTTP_X_FORWARDED_FOR'])) {
        $candidate = waf_forwarded_for_client((string) $server['HTTP_X_FORWARDED_FOR'], $trusted);

        if ($candidate !== '') {
            $ip = $candidate;
        }
    }

    return $ip;
}

/**
 * The visitor an X-Forwarded-For chain names, or '' when it names none that
 * can be believed.
 *
 * The chain is client, proxy1, proxy2. It is walked from the right, past our
 * own trusted proxies, to the first entry that is not one: that entry was
 * appended by a proxy we trust, anything further left was supplied by the
 * client. An entry written with a port (1.2.3.4:5678, [2001:db8::1]:443, as
 * Azure Application Gateway and IIS ARR append it) is read without the port.
 * An entry that is still no address ("unknown", a malformed one) ends the
 * walk: skipping it took the next entry to the left, the client's own, so a
 * proxy that appends the visitor with a port let any visitor name any
 * address, past a ban or into the allow list.
 *
 * @param string $header the X-Forwarded-For value
 * @param array $trusted the trusted proxy ranges (waf_proxy_ranges())
 * @return string
 */
function waf_forwarded_for_client($header, $trusted)
{
    $chain = explode(',', (string) $header);

    for ($i = count($chain) - 1; $i >= 0; $i--) {
        $candidate = trim($chain[$i]);

        if (!waf_is_ip($candidate)) {
            if ((preg_match('/^\[([0-9A-Fa-f:.]+)\](?::(\d{1,5}))?$/', $candidate, $m)
                    || preg_match('/^(\d{1,3}(?:\.\d{1,3}){3}):(\d{1,5})$/', $candidate, $m))
                && (!isset($m[2]) || ((int) $m[2] <= 65535))
            ) {
                $candidate = $m[1];
            }

            if (!waf_is_ip($candidate)) {
                return '';
            }
        }

        if ($trusted && waf_ip_in_any($candidate, $trusted)) {
            continue;
        }

        return $candidate;
    }

    return '';
}

/**
 * The vendor headers a trusted-proxy entry may name, by the name the operator
 * types, mapped to their $_SERVER key, in the order an entry saved without a
 * header reads them.
 *
 * @return array
 */
function waf_proxy_headers()
{
    return array(
        'cf-connecting-ip' => 'HTTP_CF_CONNECTING_IP',
        'x-sucuri-clientip' => 'HTTP_X_SUCURI_CLIENTIP',
        'true-client-ip' => 'HTTP_TRUE_CLIENT_IP',
        'fastly-client-ip' => 'HTTP_FASTLY_CLIENT_IP',
        'incap-client-ip' => 'HTTP_INCAP_CLIENT_IP',
        'x-real-ip' => 'HTTP_X_REAL_IP',
    );
}

/**
 * One Trusted Proxies entry: the address or range, then optionally the header
 * its proxy names the visitor with. An empty header is an entry saved before
 * the choice existed; a name the firewall does not know reads as
 * x-forwarded-for, the one header every proxy appends to.
 *
 * @param string $entry e.g. "10.0.0.1 true-client-ip"
 * @return array range, header
 */
function waf_proxy_entry($entry)
{
    $parts = preg_split('/\s+/', trim((string) $entry), 2);
    $header = isset($parts[1]) ? strtolower(trim($parts[1])) : '';

    if (($header !== '') && !isset(waf_proxy_headers()[$header])) {
        $header = 'x-forwarded-for';
    }

    return array('range' => $parts[0], 'header' => $header);
}

/**
 * The addresses and ranges of a stored Trusted Proxies list, without the
 * header each entry names.
 *
 * @param string $raw
 * @return array
 */
function waf_proxy_ranges($raw)
{
    $ranges = array();

    foreach (waf_parse_list($raw) as $entry) {
        $entry = waf_proxy_entry($entry);
        $ranges[] = $entry['range'];
    }

    return $ranges;
}

/**
 * The single-value headers the peer may name the visitor with, as $_SERVER
 * keys in reading order: the first entry that covers the peer decides. An
 * entry without a header reads every vendor header, as before the choice
 * existed; an x-forwarded-for entry reads none, leaving the chain walk.
 *
 * @param string $raw the stored Trusted Proxies list
 * @param string $remote the peer's address
 * @return array
 */
function waf_proxy_client_headers($raw, $remote)
{
    foreach (waf_parse_list($raw) as $entry) {
        $entry = waf_proxy_entry($entry);

        if (!waf_ip_matches($remote, $entry['range'])) {
            continue;
        }

        if ($entry['header'] === '') {
            return array_values(waf_proxy_headers());
        }

        $headers = waf_proxy_headers();

        return isset($headers[$entry['header']]) ? array($headers[$entry['header']]) : array();
    }

    return array();
}

/**
 * The Trusted Proxies list as saved. An entry already stored without a
 * header keeps that reading; a new or edited entry without one, or with a
 * name the firewall does not know, is stored as x-forwarded-for, so a proxy
 * added from now on cannot be spoken for through a header it never sets.
 *
 * @param string $posted the list as typed
 * @param string $stored the list as stored before this save
 * @return string comma-separated entries
 */
function waf_proxy_list_on_save($posted, $stored)
{
    $kept = array();

    foreach (waf_parse_list($stored) as $entry) {
        $entry = waf_proxy_entry($entry);

        if ($entry['header'] === '') {
            $kept[$entry['range']] = true;
        }
    }

    $out = array();

    foreach (waf_parse_list($posted) as $entry) {
        $entry = waf_proxy_entry($entry);

        if (($entry['header'] === '') && !isset($kept[$entry['range']])) {
            $entry['header'] = 'x-forwarded-for';
        }

        $out[] = $entry['range'] . (($entry['header'] !== '') ? ' ' . $entry['header'] : '');
    }

    return implode(',', $out);
}

/**
 * A proxy line of the ban shield mirror: the range, then the $_SERVER keys
 * the shield may read the visitor from, comma-separated, or "-" for none
 * (an x-forwarded-for proxy: the shield does not walk the chain).
 *
 * @param string $entry one Trusted Proxies entry
 * @return string the line with its newline, or '' for an empty entry
 */
function waf_ban_shield_proxy_line($entry)
{
    $parsed = waf_proxy_entry($entry);

    if ($parsed['range'] === '') {
        return '';
    }

    $headers = waf_proxy_headers();

    if ($parsed['header'] === '') {
        $keys = array_values($headers);
    } elseif (isset($headers[$parsed['header']])) {
        $keys = array($headers[$parsed['header']]);
    } else {
        $keys = array();
    }

    return 'P ' . $parsed['range'] . ' ' . ($keys ? implode(',', $keys) : '-') . "\n";
}

function waf_is_ip($value)
{
    return (bool) filter_var($value, FILTER_VALIDATE_IP);
}

/**
 * Is this address one no visitor on the internet has: private (10/8,
 * 172.16/12, 192.168/16, fc00::/7), link-local, loopback, unspecified or
 * otherwise reserved?
 *
 * @param string $ip a valid address (waf_is_ip())
 * @return bool
 */
function waf_ip_is_private_or_reserved($ip)
{
    return (filter_var((string) $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false);
}

/**
 * The unit a per-address counter counts.
 *
 * An IPv4 visitor is one address. An IPv6 visitor is one /64: that is the
 * smallest allocation a subscriber receives, and every address inside it is
 * theirs for free. A counter keyed on the full IPv6 address therefore counts
 * nothing - each request can arrive from a new address in the same /64 and no
 * bucket ever passes 1 - and a ban on the address used last costs nothing.
 * Keying on the /64 makes an IPv6 household or server the same size as an
 * IPv4 one behind NAT, which is the size the limits were tuned for.
 *
 * Returns the address unchanged for IPv4, for IPv4-mapped IPv6 (an IPv4
 * visitor on a dual-stack socket) and for anything that will not parse, so a
 * caller never receives an empty subject. For IPv6 it returns the /64 in
 * CIDR form, on purpose: that string is also a valid block-list pattern, so
 * an automatic ban can be placed on exactly the subject that was counted.
 */
function waf_ip_subject($ip)
{
    if (strpos($ip, ':') === false || !function_exists('inet_pton') || !function_exists('inet_ntop')) {
        return $ip;
    }

    $bin = @inet_pton($ip);

    if ($bin === false || strlen($bin) !== 16) {
        return $ip;
    }

    if (substr($bin, 0, 12) === "\0\0\0\0\0\0\0\0\0\0\xff\xff") {
        return $ip;
    }

    $prefix = @inet_ntop(substr($bin, 0, 8) . str_repeat("\0", 8));

    return ($prefix === false) ? $ip : $prefix . '/64';
}

/**
 * Is this address infrastructure rather than a visitor?
 *
 * True for loopback, and for anything the operator declared as a trusted
 * proxy. Both mean the same thing: IP resolution did not produce a visitor.
 *
 * This guard exists because the failure it prevents is total. Put the site
 * behind a Cloudflare Tunnel without listing the tunnel under Trusted
 * Proxies, and every visitor resolves to 127.0.0.1 — one address. The global
 * rate limit is then reached within seconds, the automatic ban fires, and
 * 127.0.0.1 goes on the block list. That bans the entire internet.
 *
 * So when the resolved address is infrastructure, per-address enforcement is
 * skipped entirely. Signature scanning still runs: it judges the request, not
 * the sender.
 */
function waf_ip_is_infrastructure($ip)
{
    if (!waf_is_ip($ip)) {
        return true;
    }

    if (waf_ip_in_any($ip, array('127.0.0.0/8', '::1/128'))) {
        return true;
    }

    $trusted = waf_proxy_ranges(waf_setting('waf_trusted_proxies', ''));

    return ($trusted && waf_ip_in_any($ip, $trusted));
}

/**
 * Whether per-address enforcement applies to this address: the rate limits,
 * the ceiling on open requests and the offence count.
 *
 * Not to infrastructure (above), and not to a private or reserved address:
 * that is the peer of a reverse proxy, a load balancer or a container
 * network not listed under Trusted Proxies, or a local network, and is shared
 * by every visitor behind it. Counted, it held the whole site to one
 * visitor's allowance, and six refusals banned everybody. The form limits
 * make the same call (pg_cf_visitor_address_counted()). The IP lists still
 * apply to it, being the operator's own data, and so does the signature
 * scan, which judges the request; the maintenance card keeps asking
 * waf_ip_is_infrastructure(), since on a local network such an address is a
 * person's own. A public address joins them while a staff request has found
 * it to be a proxy that is not listed (waf_ip_is_unlisted_proxy()).
 *
 * @param string $ip the visitor's address (waf_client_ip())
 * @return bool
 */
function waf_ip_is_counted($ip)
{
    return (!waf_ip_is_infrastructure($ip) && !waf_ip_is_private_or_reserved($ip) && !waf_ip_is_unlisted_proxy($ip));
}


/* ─────────────────────────────────────────────────────────────────────────
   UNLISTED PUBLIC PROXY
   ───────────────────────────────────────────────────────────────────────── */

/**
 * The finding "this request came through a proxy on a public address that
 * is not listed under Trusted Proxies", read from a request's server array.
 *
 * A reverse proxy or load balancer on a public address that the operator has
 * not listed is the peer of every request: the firewall cannot read the
 * visitor behind it, so the whole site is counted as one visitor and the
 * first ban shuts everybody out. A private peer is already left uncounted;
 * a public one cannot be, unless it is known to be a proxy.
 *
 * Found when the peer is a valid public address, not a listed proxy and not
 * a Cloudflare edge, and the request names a client through X-Forwarded-For
 * (its last entry) or, without it, a vendor header (waf_proxy_headers()),
 * and that client is another public address. A private client (an office's
 * own forward proxy naming the desk behind it) is not a reverse proxy in
 * front of the site, and finds nothing. Nor does a peer that a vendor
 * header names (the web server already restored the visitor into
 * REMOTE_ADDR), or a client inside the Cloudflare edge ranges: there the
 * peer is the visitor and the header ends with the edge.
 *
 * Any client can send these headers, so the finding is believed only from a
 * request the operator makes: the settings screen reads it for the request
 * that opens it, and waf_unlisted_proxy_record() keeps it from a signed-in
 * staff request.
 *
 * Pure: reads only what it is given.
 *
 * @param array $server $_SERVER, or an array shaped like it
 * @param array $trusted the listed proxy ranges (waf_proxy_ranges())
 * @param array $edges the Cloudflare edge ranges (waf_cloudflare_ranges())
 * @return array|null peer, header (the entry's header name), client
 */
function waf_unlisted_proxy_finding($server, $trusted, $edges)
{
    $peer = waf_ip_normalize(trim(isset($server['REMOTE_ADDR']) ? (string) $server['REMOTE_ADDR'] : ''));

    if (!waf_is_ip($peer) || waf_ip_is_private_or_reserved($peer)
        || ($trusted && waf_ip_in_any($peer, $trusted))
        || ($edges && waf_ip_in_any($peer, $edges))) {
        return null;
    }

    // A web server that already restored the visitor into REMOTE_ADDR leaves
    // the vendor header naming the peer itself: the peer is the visitor, and
    // X-Forwarded-For ends with the proxy's own address.
    foreach (waf_proxy_headers() as $key) {
        if (isset($server[$key]) && (waf_ip_normalize(trim((string) $server[$key])) === $peer)) {
            return null;
        }
    }

    $header = '';
    $client = '';

    if (isset($server['HTTP_X_FORWARDED_FOR']) && (trim((string) $server['HTTP_X_FORWARDED_FOR']) !== '')) {
        $header = 'x-forwarded-for';
        $client = waf_forwarded_for_client((string) $server['HTTP_X_FORWARDED_FOR'], array());
    } else {
        foreach (waf_proxy_headers() as $name => $key) {
            if (isset($server[$key]) && (trim((string) $server[$key]) !== '')) {
                $header = $name;
                $client = trim((string) $server[$key]);
                break;
            }
        }
    }

    if (($header === '') || !waf_is_ip($client)) {
        return null;
    }

    $client = waf_ip_normalize($client);

    // A client inside the Cloudflare edge ranges is the edge, not a visitor:
    // the roles are swapped and the peer is the visitor himself.
    if (($client === $peer) || waf_ip_is_private_or_reserved($client)
        || ($edges && waf_ip_in_any($client, $edges))) {
        return null;
    }

    return array('peer' => $peer, 'header' => $header, 'client' => $client);
}

/**
 * The Trusted Proxies entry that lists a found proxy: its address, then the
 * header it names the visitor with.
 *
 * @param array $finding waf_unlisted_proxy_finding(), or a recorded peer
 * @return string
 */
function waf_unlisted_proxy_entry($finding)
{
    $header = isset($finding['header']) ? (string) $finding['header'] : '';

    if (!isset(waf_proxy_headers()[$header])) {
        $header = 'x-forwarded-for';
    }

    return $finding['peer'] . ' ' . $header;
}

/**
 * The Trusted Proxies entries the settings screen offers: this request's own
 * finding first, then the proxies recorded from staff requests, one entry
 * per peer. Computed on the server for the screen and again for the save,
 * so a posted address is never listed.
 *
 * Pure: reads only what it is given.
 *
 * @param array|null $finding waf_unlisted_proxy_finding() for this request
 * @param array $standing waf_unlisted_proxies()
 * @return array peer => entry (waf_unlisted_proxy_entry())
 */
function waf_unlisted_proxy_offer($finding, $standing)
{
    $offer = array();

    if ($finding !== null) {
        $offer[$finding['peer']] = waf_unlisted_proxy_entry($finding);
    }

    foreach ((array) $standing as $peer => $row) {
        if (!isset($offer[$peer])) {
            $offer[$peer] = waf_unlisted_proxy_entry(array('peer' => $peer, 'header' => $row['header']));
        }
    }

    return $offer;
}

/**
 * How long a recorded proxy stands without a staff request seeing it again.
 *
 * @return int seconds
 */
function waf_unlisted_proxy_ttl()
{
    return 30 * 86400;
}

/**
 * The state file that keeps the proxies found from staff requests.
 *
 * @return string
 */
function waf_unlisted_proxy_path()
{
    return dirname(__FILE__) . '/data/temp/waf_unlisted_proxy.json';
}

/**
 * The recorded proxies that still stand: seen within the TTL and not listed
 * under Trusted Proxies since.
 *
 * Pure: reads only what it is given.
 *
 * @param array $state peer => array(header, first, last)
 * @param array $trusted the listed proxy ranges (waf_proxy_ranges())
 * @param int $now
 * @return array the same shape, the stale and listed peers left out
 */
function waf_unlisted_proxy_standing($state, $trusted, $now)
{
    $out = array();

    if (!is_array($state)) {
        return $out;
    }

    foreach ($state as $peer => $row) {
        $peer = (string) $peer;

        if (!is_array($row) || !waf_is_ip($peer) || !isset($row['last'])
            || (((int) $now - (int) $row['last']) > waf_unlisted_proxy_ttl())
            || ($trusted && waf_ip_in_any($peer, $trusted))) {
            continue;
        }

        $out[$peer] = array(
            'header' => isset($row['header']) ? (string) $row['header'] : 'x-forwarded-for',
            'first'  => isset($row['first']) ? (int) $row['first'] : (int) $row['last'],
            'last'   => (int) $row['last'],
        );
    }

    return $out;
}

/**
 * The state after one signed-in staff request.
 *
 * A finding records its peer, or refreshes it once an hour (a staff session
 * makes a request every few seconds, and the file is written only when the
 * answer changes). A staff request from a recorded peer WITHOUT a finding
 * means that address is a person, not a proxy (every request through a
 * proxy carries its header), and the peer is forgotten. At most eight peers
 * are kept, the most recently seen.
 *
 * Pure: reads only what it is given.
 *
 * @param array $state waf_unlisted_proxy_standing()
 * @param string $peer this request's peer (REMOTE_ADDR, normalised)
 * @param array|null $finding waf_unlisted_proxy_finding() for this request
 * @param int $now
 * @return array|null the state to write, or null when nothing changes
 */
function waf_unlisted_proxy_next($state, $peer, $finding, $now)
{
    if ($finding === null) {
        if (!isset($state[$peer])) {
            return null;
        }

        unset($state[$peer]);

        return $state;
    }

    $peer = $finding['peer'];

    if (isset($state[$peer]) && ($state[$peer]['header'] === $finding['header'])
        && (((int) $now - (int) $state[$peer]['last']) < 3600)) {
        return null;
    }

    $state[$peer] = array(
        'header' => $finding['header'],
        'first'  => isset($state[$peer]['first']) ? (int) $state[$peer]['first'] : (int) $now,
        'last'   => (int) $now,
    );

    uasort($state, function ($a, $b) {
        return $b['last'] - $a['last'];
    });

    return array_slice($state, 0, 8, true);
}

/**
 * The proxies recorded from staff requests that still stand, read once per
 * request. See waf_unlisted_proxy_standing().
 *
 * @param bool $fresh read the file again (after this request wrote it)
 * @return array peer => array(header, first, last)
 */
function waf_unlisted_proxies($fresh = false)
{
    static $standing = null;

    if (($standing !== null) && !$fresh) {
        return $standing;
    }

    $standing = array();
    $file = waf_unlisted_proxy_path();

    if (!is_file($file)) {
        return $standing;
    }

    $state = json_decode((string) @file_get_contents($file), true);
    $standing = waf_unlisted_proxy_standing($state, waf_proxy_ranges(waf_setting('waf_trusted_proxies', '')), time());

    return $standing;
}

/**
 * Whether this address is a proxy recorded from a staff request: not counted
 * or auto-banned while the finding stands (waf_ip_is_counted()).
 *
 * @param string $ip
 * @return bool
 */
function waf_ip_is_unlisted_proxy($ip)
{
    $standing = waf_unlisted_proxies();

    return $standing && isset($standing[waf_ip_normalize((string) $ip)]);
}

/**
 * Keep or forget this request's finding, for a signed-in staff request only:
 * a visitor can send any forwarding header, and a finding taken from one
 * would let anybody exempt their own address from the limits.
 *
 * Asks for staff only when there is something to change, so an ordinary
 * request costs a header check and, at most, one small file read.
 *
 * @return void
 */
function waf_unlisted_proxy_record()
{
    $finding = waf_unlisted_proxy_finding($_SERVER, waf_proxy_ranges(waf_setting('waf_trusted_proxies', '')), waf_cloudflare_ranges());
    $peer = waf_ip_normalize(isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '');
    $state = ($finding !== null || is_file(waf_unlisted_proxy_path())) ? waf_unlisted_proxies() : array();
    $next = waf_unlisted_proxy_next($state, $peer, $finding, time());

    if (($next === null) || !waf_user_is_staff()) {
        return;
    }

    $file = waf_unlisted_proxy_path();

    if ($next) {
        @file_put_contents($file, json_encode($next), LOCK_EX);
    } else {
        @unlink($file);
    }

    // The dashboard's System Status card reads this file through a cache of
    // its own (get_system_status_checks()); the tile follows at once.
    @unlink(dirname(__FILE__) . '/data/temp/system_status_cache.json');

    waf_unlisted_proxies(true);
}


/* ─────────────────────────────────────────────────────────────────────────
   EXTERNAL WAF / CDN DETECTION
   ───────────────────────────────────────────────────────────────────────── */

/**
 * Detect whether the request already passed through a third-party WAF or CDN.
 *
 * Shown next to the setting so an operator understands their actual posture:
 * with Cloudflare in front, edge rules run first and this firewall is the
 * second layer (it still sees anything Cloudflare lets through, including
 * traffic that reaches the origin IP directly, which is the usual bypass).
 *
 * Returns array('key' => ..., 'name' => ...) or false.
 */
function waf_detect_external()
{
    static $detected = null;

    if ($detected !== null) {
        return $detected;
    }

    $detected = false;

    // Ordered: the most specific fingerprint wins.
    $providers = array(
        array('key' => 'cloudflare', 'name' => 'Cloudflare',
              'headers' => array('HTTP_CF_RAY', 'HTTP_CF_CONNECTING_IP', 'HTTP_CF_IPCOUNTRY')),
        array('key' => 'sucuri', 'name' => 'Sucuri',
              'headers' => array('HTTP_X_SUCURI_ID', 'HTTP_X_SUCURI_CLIENTIP')),
        array('key' => 'incapsula', 'name' => 'Imperva (Incapsula)',
              'headers' => array('HTTP_INCAP_CLIENT_IP', 'HTTP_X_IINFO', 'HTTP_X_CDN')),
        array('key' => 'akamai', 'name' => 'Akamai',
              'headers' => array('HTTP_AKAMAI_ORIGIN_HOP', 'HTTP_X_AKAMAI_CONFIG_LOG_DETAIL')),
        array('key' => 'cloudfront', 'name' => 'AWS CloudFront',
              'headers' => array('HTTP_X_AMZ_CF_ID', 'HTTP_CLOUDFRONT_VIEWER_COUNTRY')),
        array('key' => 'fastly', 'name' => 'Fastly',
              'headers' => array('HTTP_FASTLY_CLIENT_IP', 'HTTP_X_SERVED_BY')),
        array('key' => 'stackpath', 'name' => 'StackPath',
              'headers' => array('HTTP_X_SP_EDGE', 'HTTP_X_HW')),
        array('key' => 'azure', 'name' => 'Azure Front Door',
              'headers' => array('HTTP_X_AZURE_REF', 'HTTP_X_AZURE_FDID')),
    );

    foreach ($providers as $provider) {
        foreach ($provider['headers'] as $header) {
            if (!empty($_SERVER[$header])) {
                $detected = array('key' => $provider['key'], 'name' => $provider['name']);
                return $detected;
            }
        }
    }

    return $detected;
}

/**
 * Remember the detected provider so the settings screen can report it even
 * when the admin panel is reached over a path that bypasses the CDN.
 *
 * Writes only when the value actually changes, or once a day, so this costs
 * nothing on the request path.
 */
function waf_record_external($external)
{
    $config = waf_config();

    if (!$config) {
        return;
    }

    $key = $external ? $external['key'] : '';
    $stored = isset($config['waf_external_provider']) ? $config['waf_external_provider'] : '';
    $seen = isset($config['waf_external_seen']) ? (int) $config['waf_external_seen'] : 0;

    // Nothing detected and nothing stored: no work to do.
    if ($key === '' && $stored === '') {
        return;
    }

    if ($key === $stored && $seen > (time() - 86400)) {
        return;
    }

    // Only refresh the timestamp when a provider is actually present. A single
    // direct-to-origin request must not erase a real Cloudflare detection.
    if ($key === '') {
        return;
    }

    @mysqli_query(
        db::$con,
        "UPDATE config SET
            waf_external_provider = '" . waf_escape($key) . "',
            waf_external_seen = " . time()
    );
}


/* ─────────────────────────────────────────────────────────────────────────
   IP MATCHING - exact, wildcard, CIDR, IPv4 and IPv6
   ───────────────────────────────────────────────────────────────────────── */

/**
 * Split a textarea / comma list into trimmed, non-empty entries.
 * Accepts newline, comma or semicolon separators so operators can paste
 * lists from anywhere without them silently failing.
 */
function waf_parse_list($raw)
{
    if (!is_string($raw) || $raw === '') {
        return array();
    }

    $parts = preg_split('/[\r\n,;]+/', $raw);
    $out = array();

    foreach ($parts as $part) {
        $part = trim($part);

        if ($part !== '') {
            $out[] = $part;
        }
    }

    return $out;
}

/**
 * Normalise a stored list into the comma-separated form the tag input wants.
 *
 * These settings used to be newline-separated textareas. waf_parse_list()
 * accepts either, so the stored value of an existing install is read back
 * correctly and simply re-saved in the new shape the first time the operator
 * touches the screen.
 */
function waf_list_to_string($raw)
{
    return implode(',', waf_parse_list($raw));
}

/**
 * The packed form of an address (inet_pton()), with an IPv4-mapped IPv6
 * address (::ffff:a.b.c.d) packed as the four bytes of its IPv4 address; false
 * when it is not an address.
 *
 * Addresses are compared in this form, never as text. The same address has
 * many spellings - 2001:DB8::1, 2001:0db8::1 and 2001:db8:0:0::1 are one
 * address - and a dual-stack socket hands an IPv4 visitor over as
 * ::ffff:1.2.3.4. Compared as text, a ban on 2001:db8::1 or 1.2.3.0/24 matched
 * none of those, and neither did the Cloudflare ranges or 127.0.0.0/8.
 */
function waf_ip_packed($ip)
{
    $bin = @inet_pton(trim((string) $ip));

    if ($bin === false) {
        return false;
    }

    return waf_ip_unmap($bin);
}

/**
 * A packed IPv4-mapped IPv6 address as the four bytes of its IPv4 address;
 * any other packed address unchanged.
 */
function waf_ip_unmap($bin)
{
    if ((strlen($bin) === 16) && (substr($bin, 0, 12) === "\0\0\0\0\0\0\0\0\0\0\xff\xff")) {
        return substr($bin, 12);
    }

    return $bin;
}

/**
 * An address in its one written form: IPv6 lower-case and compressed, an
 * IPv4-mapped address as plain IPv4. Anything that is not an address comes
 * back as it was given.
 */
function waf_ip_normalize($ip)
{
    $bin = waf_ip_packed($ip);

    if ($bin === false) {
        return $ip;
    }

    $text = @inet_ntop($bin);

    return ($text === false) ? $ip : $text;
}

function waf_ip_in_any($ip, $ranges)
{
    foreach ($ranges as $range) {
        if (waf_ip_matches($ip, $range)) {
            return true;
        }
    }

    return false;
}

/**
 * Match an IP against a pattern.
 *
 * Supported: 1.2.3.4  |  1.2.3.*  |  1.2.3.0/24  |  2001:db8::1  |  2001:db8::/32
 *
 * The legacy banned_ip_addresses format was IPv4-with-asterisks only, so the
 * wildcard branch is kept verbatim in behaviour for existing rows.
 */
function waf_ip_matches($ip, $pattern)
{
    $ip = trim($ip);
    $pattern = trim($pattern);

    if ($ip === '' || $pattern === '') {
        return false;
    }

    if ($ip === $pattern) {
        return true;
    }

    // CIDR
    if (strpos($pattern, '/') !== false) {
        return waf_ip_in_cidr($ip, $pattern);
    }

    // Legacy IPv4 wildcard (1.2.3.* / *.*.*.*). An IPv4 visitor handed over
    // as ::ffff:1.2.3.4 is matched as 1.2.3.4.
    if (strpos($pattern, '*') !== false) {
        $ip = waf_ip_normalize($ip);

        if (strpos($ip, ':') !== false) {
            // An all-wildcard pattern is understood as "everything", which
            // has to include IPv6 or a blanket ban would quietly leak.
            return (bool) preg_match('/^\*(\.\*){0,3}$/', $pattern);
        }

        $ip_parts = explode('.', $ip);
        $pattern_parts = explode('.', $pattern);

        if (count($ip_parts) !== 4 || count($pattern_parts) !== 4) {
            return false;
        }

        for ($i = 0; $i < 4; $i++) {
            if ($pattern_parts[$i] === '*') {
                continue;
            }

            if ($pattern_parts[$i] !== $ip_parts[$i]) {
                return false;
            }
        }

        return true;
    }

    // The same address written another way. See waf_ip_packed().
    $ip_bin = waf_ip_packed($ip);

    return ($ip_bin !== false) && ($ip_bin === waf_ip_packed($pattern));
}

function waf_ip_in_cidr($ip, $cidr)
{
    $parts = explode('/', $cidr, 2);
    $subnet = trim($parts[0]);
    $prefix = isset($parts[1]) ? trim($parts[1]) : '';

    // A prefix that is not a plain number makes the whole pattern meaningless,
    // and the pattern has to be REJECTED rather than interpreted.
    //
    // "1.2.3.4/" and "1.2.3.4/abc" both used to reach (int) as 0, and 0 is a
    // valid prefix length meaning "compare no bits at all" - so the function
    // returned true for every address on earth. The ban list is a free-text
    // field an operator types into, where a trailing slash is one keystroke,
    // and a single bad line took the entire audience off the site.
    // preg_match rather than ctype_digit: see waf_valid_ip_pattern().
    if ($prefix === '' || !preg_match('/^\d+$/', $prefix)) {
        return false;
    }

    $bits = (int) $prefix;

    $ip_raw = @inet_pton(trim($ip));
    $subnet_bin = @inet_pton($subnet);

    if ($ip_raw === false || $subnet_bin === false) {
        return false;
    }

    // An IPv4 visitor handed over as ::ffff:a.b.c.d is matched against IPv4
    // ranges as a.b.c.d. A range written in the mapped form itself
    // (::ffff:1.2.3.0/120) is the IPv4 range it covers; any other IPv6 range
    // (::/0) is compared with the address as it came.
    $ip_bin = waf_ip_unmap($ip_raw);

    if (strlen($subnet_bin) === 16) {
        if ((waf_ip_unmap($subnet_bin) !== $subnet_bin) && ($bits >= 96)) {
            $subnet_bin = substr($subnet_bin, 12);
            $bits -= 96;
        } else {
            $ip_bin = $ip_raw;
        }
    }

    // Never compare an IPv4 address against an IPv6 subnet or vice versa:
    // inet_pton returns 4 bytes vs 16 and the prefix maths would be nonsense.
    if (strlen($ip_bin) !== strlen($subnet_bin)) {
        return false;
    }

    $max_bits = strlen($ip_bin) * 8;

    if ($bits < 0 || $bits > $max_bits) {
        $bits = $max_bits;
    }

    $whole_bytes = (int) ($bits / 8);
    $remaining_bits = $bits % 8;

    if ($whole_bytes > 0
        && strncmp($ip_bin, $subnet_bin, $whole_bytes) !== 0
    ) {
        return false;
    }

    if ($remaining_bits === 0) {
        return true;
    }

    $mask = chr(0xFF << (8 - $remaining_bits) & 0xFF);

    return ($ip_bin[$whole_bytes] & $mask) === ($subnet_bin[$whole_bytes] & $mask);
}

/**
 * Validate a pattern an operator typed into the allow / block list.
 * Used by settings.php so bad entries are rejected with a notice instead of
 * being silently stored and never matching anything.
 */
function waf_valid_ip_pattern($pattern)
{
    $pattern = trim($pattern);

    if ($pattern === '') {
        return false;
    }

    if (waf_is_ip($pattern)) {
        return true;
    }

    if (strpos($pattern, '/') !== false) {
        $parts = explode('/', $pattern, 2);

        if (!waf_is_ip(trim($parts[0]))) {
            return false;
        }

        $bits = trim($parts[1]);

        // preg_match rather than ctype_digit: nothing else in the codebase
        // relies on the ctype extension, and this file must not be the one
        // thing that breaks on a stripped-down PHP build.
        if ($bits === '' || !preg_match('/^\d+$/', $bits)) {
            return false;
        }

        $max = (strpos($parts[0], ':') !== false) ? 128 : 32;

        return ((int) $bits >= 0 && (int) $bits <= $max);
    }

    // IPv4 wildcard form: four parts, each "*" or a number from 0 to 255.
    // waf_ip_matches() compares a numeric part with the address's part as
    // text, so a part past 255 or written with a leading zero ("010") would
    // be stored and never match anything; both are refused here.
    $parts = explode('.', $pattern);

    if (count($parts) !== 4) {
        return false;
    }

    foreach ($parts as $part) {
        if ($part === '*') {
            continue;
        }

        if (!preg_match('/^(?:0|[1-9]\d{0,2})$/', $part) || (int) $part > 255) {
            return false;
        }
    }

    return true;
}


/* ─────────────────────────────────────────────────────────────────────────
   IP ALLOW / BLOCK LISTS
   ───────────────────────────────────────────────────────────────────────── */

/**
 * Load the IP lists from banned_ip_addresses.
 *
 * The table predates this firewall and originally held only permanent IPv4
 * block entries. The extra columns are probed rather than assumed so an
 * install that has not run the upgrade still gets its old blocks enforced.
 */
function waf_ip_lists($recheck = false)
{
    static $lists = null;

    if ($lists !== null && !$recheck) {
        return $lists;
    }

    $lists = waf_ip_lists_from_rows(array());

    if (!isset(db::$con) || !db::$con) {
        return $lists;
    }

    $has_columns = waf_table_has_column('banned_ip_addresses', 'list_type');

    if ($has_columns) {
        $query = "SELECT ip_address, list_type"
               . (waf_table_has_column('banned_ip_addresses', 'source') ? ", source" : "") . "
                  FROM banned_ip_addresses
                  WHERE (expires_at = 0 OR expires_at > " . time() . ")";
    } else {
        $query = "SELECT ip_address, 'block' AS list_type FROM banned_ip_addresses";
    }

    $result = @mysqli_query(db::$con, $query);

    if (!$result) {
        return $lists;
    }

    $rows = array();

    while ($row = @mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }

    $lists = waf_ip_lists_from_rows($rows);

    return $lists;
}

/**
 * The IP lists from banned_ip_addresses rows: 'allow', 'block' (every block
 * entry) and 'block_manual' (the block entries the operator wrote, without
 * the firewall's automatic bans). A row without a source column predates
 * automatic bans and is hand-written.
 *
 * @param array $rows rows with ip_address, list_type and optionally source
 * @return array
 */
function waf_ip_lists_from_rows($rows)
{
    $lists = array('allow' => array(), 'block' => array(), 'block_manual' => array());

    foreach ($rows as $row) {
        if (isset($row['list_type']) && $row['list_type'] === 'allow') {
            $lists['allow'][] = $row['ip_address'];
            continue;
        }

        $lists['block'][] = $row['ip_address'];

        if (!isset($row['source']) || $row['source'] !== 'auto') {
            $lists['block_manual'][] = $row['ip_address'];
        }
    }

    return $lists;
}

/**
 * The block entries a firewall mode enforces.
 *
 * Monitor mode enforces the hand-written entries only (owner, 2026-11-13):
 * an operator who switches to Monitor to find out what refused them must not
 * stay shut out by the firewall's own automatic ban until it ends. The ban's
 * row stays and applies again in Block mode. Block mode, and the callers
 * that ask with the firewall off, get every entry.
 *
 * @param array  $lists waf_ip_lists()
 * @param string $mode  waf_mode(): block, monitor or off
 * @return string[]
 */
function waf_ip_block_entries($lists, $mode)
{
    if ($mode === 'monitor') {
        return isset($lists['block_manual']) ? $lists['block_manual'] : $lists['block'];
    }

    return $lists['block'];
}

/**
 * Cheap cached "does this table have this column" probe.
 * Used everywhere instead of assuming the upgrade has run.
 *
 * Once functions.php is loaded and connected, pg_schema_has() answers: it
 * keeps the answer in a file under data/temp, so a request asks nothing of
 * the database. Before that (the router phase) a SHOW COLUMNS query answers,
 * kept for the request only; a name that is not a plain name goes that way
 * as well.
 */
function waf_table_has_column($table, $column)
{
    static $cache = array();

    if (function_exists('pg_schema_has') && class_exists('db', false) && !empty(db::$con)
        && (preg_match('/^[a-z0-9_]+$/', (string) $table) === 1)
        && (preg_match('/^[a-z0-9_]+$/', (string) $column) === 1)) {
        return pg_schema_has($table, $column);
    }

    $key = $table . '.' . $column;

    if (isset($cache[$key])) {
        return $cache[$key];
    }

    $cache[$key] = false;

    if (!class_exists('db', false) || !isset(db::$con) || !db::$con) {
        return false;
    }

    $result = @mysqli_query(
        db::$con,
        "SHOW COLUMNS FROM `" . str_replace('`', '', $table) . "`
         LIKE '" . waf_escape($column) . "'"
    );

    if ($result && @mysqli_num_rows($result)) {
        $cache[$key] = true;
    }

    return $cache[$key];
}

function waf_ip_is_allowed($ip)
{
    $lists = waf_ip_lists();

    return waf_ip_in_any($ip, $lists['allow']);
}

function waf_ip_is_blocked($ip)
{
    return waf_ip_in_any($ip, waf_ip_block_entries(waf_ip_lists(), waf_mode()));
}

/**
 * Does an allow-list entry fall inside this range?
 *
 * Asked before an automatic ban is placed on a whole /64. The pre-database
 * mirror carries block lines only, so a range ban that covers an allowed
 * address would turn that address away before the allow list is consulted.
 *
 * Only each entry's base address is tested. An allow entry that is itself a
 * range and merely overlaps the subject is rare enough that a full
 * intersection is not worth carrying here; the single address - an
 * operator's own office or server - is the case that matters, and it is
 * exact.
 */
function waf_subject_contains_allowed($subject)
{
    $lists = waf_ip_lists();

    foreach ($lists['allow'] as $entry) {
        $base  = trim((string) $entry);
        $slash = strpos($base, '/');

        if ($slash !== false) {
            $base = substr($base, 0, $slash);
        }

        if (waf_is_ip($base) && waf_ip_in_cidr($base, $subject)) {
            return true;
        }
    }

    return false;
}

/**
 * Add a temporary automatic ban, or lengthen one that is being repeated.
 *
 * Auto bans always expire. A permanent ban placed by an automated rule is
 * how a firewall ends up locking out a customer's whole office for good with
 * nobody knowing why.
 *
 * They do get longer. Each time a subject offends again AFTER its previous
 * ban has run out, the new ban is four times the last: with the default hour
 * that is 1h, 4h, 16h, 64h, then the ceiling of seven days. hit_count is the
 * rung on that ladder - the number of separate bans, not of offences. A burst
 * that crosses the threshold several times inside one ban does not climb: the
 * later calls find the ban still running and only make sure it lasts at least
 * the base period from now.
 *
 * A ban brought by rate refusals ($climb false, see waf_auto_ban_climbs())
 * is always the base period and leaves the rung where it is: a legitimate
 * address busy on two campaign days would otherwise sit out four hours on
 * the second.
 *
 * The ladder has memory only because waf_sweep() keeps expired automatic rows
 * for as long as the firewall log is kept instead of deleting them on expiry.
 * waf_ip_lists() already ignores an expired row, so keeping it changes
 * nothing about who is blocked.
 *
 * The subject is a single address or a CIDR range (an IPv6 /64 from
 * waf_ip_subject()). Returns the length of the ban now in force, in minutes,
 * or 0 when nothing could be written.
 */
function waf_auto_ban($subject, $minutes, $note, $climb = true)
{
    if (!waf_table_has_column('banned_ip_addresses', 'list_type')) {
        return 0;
    }

    if (!waf_valid_ip_pattern($subject)) {
        return 0;
    }

    $now  = time();
    $base = max(60, (int) $minutes * 60);

    $ceiling = (int) waf_setting('waf_auto_ban_max_minutes', 10080) * 60;

    if ($ceiling < $base) {
        $ceiling = $base;
    }

    $written = @mysqli_query(db::$con, waf_auto_ban_sql(waf_escape($subject), waf_escape(mb_substr($note, 0, 250)), $now, $base, $ceiling, $climb));

    // Push the new ban into the pre-database mirror now rather than waiting
    // for the sampled sweep. An address is auto-banned during an attack, which
    // is precisely the run-up to the connection pool filling - the mirror is
    // worth least if it learns about the attacker afterwards.
    //
    // The static cache inside waf_ip_lists() was filled before this INSERT, so
    // it is cleared first or the mirror would be written without the very
    // entry that triggered it.
    waf_ip_lists(true);
    waf_ban_shield_refresh(true);

    if (!$written) {
        return 0;
    }

    // Read back what the statement decided. A SELECT after the write is fine
    // here: it feeds the log line, not the decision.
    $result = @mysqli_query(
        db::$con,
        "SELECT expires_at FROM banned_ip_addresses
         WHERE ip_address = '" . waf_escape($subject) . "'
           AND list_type = 'block' AND source = 'auto'
         LIMIT 1"
    );

    if ($result && ($row = @mysqli_fetch_assoc($result))) {
        return (int) ceil(max(0, (int) $row['expires_at'] - $now) / 60);
    }

    return (int) ($base / 60);
}

/**
 * The statement waf_auto_ban() writes a ban with.
 *
 * @param string $subject the address or range banned, escaped
 * @param string $note    the reason, kept from the first ban, escaped
 * @param int    $now     the time of the ban
 * @param int    $base    the base length, in seconds
 * @param int    $ceiling the longest ban, in seconds
 * @param bool   $climb   whether a repeat after expiry climbs the x4 ladder
 * @return string
 */
function waf_auto_ban_sql($subject, $note, $now, $base, $ceiling, $climb)
{
    // Single atomic statement against the (ip_address, list_type, source)
    // unique key added in 2026.2.7.
    //
    // The previous SELECT-then-INSERT was wrong twice over. It raced - two
    // simultaneous requests from the same attacker could both see "no
    // existing row" and both insert - and it silently failed outright while
    // ip_address was too narrow to hold an IPv6 address, because the lookup
    // used the full address and the stored value was a truncated stub. That
    // produced a fresh ban row on every single offence.
    //
    // Insert-or-update through the key cannot do either. The note is not
    // rewritten on repeats: the first reason is the useful one.
    //
    // Assignment order matters, and MySQL evaluates the list left to right:
    // the hit_count assignment sees the OLD expires_at, and the expires_at
    // assignment sees the NEW hit_count. An engine that handed it the old
    // hit_count instead would land the ban one rung lower - shorter, never
    // longer - so the reliance fails in the safe direction.
    //
    // Without the climb the rung stays and an expired ban comes back at the
    // base length: GREATEST() of an expired end and now + base is the latter.
    $now = (int) $now;
    $base = (int) $base;

    if ($climb) {
        $update = "hit_count = IF(expires_at < " . $now . ", hit_count + 1, hit_count),
            expires_at = IF(expires_at < " . $now . ",
                " . $now . " + CAST(LEAST(FLOOR(" . $base . " * POW(4, LEAST(GREATEST(hit_count, 1) - 1, 8))), " . (int) $ceiling . ") AS UNSIGNED),
                GREATEST(expires_at, " . ($now + $base) . "))";
    } else {
        $update = "hit_count = hit_count,
            expires_at = GREATEST(expires_at, " . ($now + $base) . ")";
    }

    return "INSERT INTO banned_ip_addresses
            (ip_address, list_type, source, note, expires_at, created_at, hit_count)
         VALUES
            ('" . $subject . "', 'block', 'auto', '" . $note . "',
             " . ($now + $base) . ", " . $now . ", 1)
         ON DUPLICATE KEY UPDATE
            " . $update;
}

/**
 * Whether a ban climbs the x4 ladder, by the category of the offence that
 * brought it: a rate refusal is a busy visitor as often as a script, so a
 * rate ban is always the base length; everything else climbs.
 *
 * @param string $category waf_last_category() when the ban is placed
 * @return bool
 */
function waf_auto_ban_climbs($category)
{
    return (string) $category !== 'rate';
}


/* ─────────────────────────────────────────────────────────────────────────
   BOT CLASSIFICATION
   ───────────────────────────────────────────────────────────────────────── */

/**
 * Search engines, social preview fetchers and uptime monitors.
 *
 * The old filter matched the bare substring "bot", which blocked Twitterbot,
 * LinkedInBot, Applebot and AdsBot-Google (killing link previews and Google
 * Ads landing page checks) while also blocking real customers on CUBOT
 * phones, whose Android user agent contains the letters c-u-b-o-t.
 * Matching is now against explicit product tokens instead.
 *
 * 'verify' names the reverse DNS suffixes that prove the claim. An empty
 * verify list means "cannot be verified by rDNS", which is fine - it just
 * means the entry is trusted on its user agent alone, exactly as before.
 */
function waf_good_bots()
{
    static $bots = null;

    if ($bots !== null) {
        return $bots;
    }

    $bots = array(
        // Search engines - all rDNS verifiable.
        'googlebot'            => array('name' => 'Googlebot',        'verify' => array('.googlebot.com', '.google.com')),
        'adsbot-google'        => array('name' => 'AdsBot-Google',    'verify' => array('.googlebot.com', '.google.com')),
        'mediapartners-google' => array('name' => 'Mediapartners',    'verify' => array('.googlebot.com', '.google.com')),
        'googleother'          => array('name' => 'GoogleOther',      'verify' => array('.googlebot.com', '.google.com')),
        'google-inspectiontool'=> array('name' => 'Google Inspection','verify' => array('.googlebot.com', '.google.com')),
        'storebot-google'      => array('name' => 'StoreBot-Google',  'verify' => array('.googlebot.com', '.google.com')),
        'bingbot'              => array('name' => 'Bingbot',          'verify' => array('.search.msn.com')),
        'adidxbot'             => array('name' => 'AdIdxBot',         'verify' => array('.search.msn.com')),
        'msnbot'               => array('name' => 'MSNBot',           'verify' => array('.search.msn.com')),
        'bingpreview'          => array('name' => 'BingPreview',      'verify' => array('.search.msn.com')),
        'yandexbot'            => array('name' => 'YandexBot',        'verify' => array('.yandex.ru', '.yandex.net', '.yandex.com')),
        'yandeximages'         => array('name' => 'YandexImages',     'verify' => array('.yandex.ru', '.yandex.net', '.yandex.com')),
        'baiduspider'          => array('name' => 'Baiduspider',      'verify' => array('.baidu.com', '.baidu.jp')),
        'duckduckbot'          => array('name' => 'DuckDuckBot',      'verify' => array()),
        'applebot'             => array('name' => 'Applebot',         'verify' => array('.applebot.apple.com')),
        'slurp'                => array('name' => 'Yahoo! Slurp',     'verify' => array('.crawl.yahoo.net')),
        'sogou'                => array('name' => 'Sogou',            'verify' => array()),
        'exabot'               => array('name' => 'Exabot',           'verify' => array()),
        'seznambot'            => array('name' => 'SeznamBot',        'verify' => array('.seznam.cz')),
        // Naver's crawler is Yeti; a bare 'naver' matched the Naver app's
        // own browser, "NAVER(inapp; ...)", a person reading a link.
        'yeti/'                => array('name' => 'Naver',            'verify' => array()),
        'naverbot'             => array('name' => 'Naver',            'verify' => array()),
        'qwantbot'             => array('name' => 'Qwant',            'verify' => array()),

        // Social preview fetchers. Blocking these silently breaks every link
        // shared to that network - the page renders with no title or image.
        'facebookexternalhit'  => array('name' => 'Facebook',   'verify' => array()),
        'facebookcatalog'      => array('name' => 'Facebook Catalog', 'verify' => array()),
        'facebot'              => array('name' => 'Facebook',   'verify' => array()),
        'twitterbot'           => array('name' => 'Twitterbot', 'verify' => array()),
        'linkedinbot'          => array('name' => 'LinkedInBot','verify' => array()),
        'whatsapp'             => array('name' => 'WhatsApp',   'verify' => array()),
        'telegrambot'          => array('name' => 'TelegramBot','verify' => array()),
        'slackbot'             => array('name' => 'Slackbot',   'verify' => array()),
        'discordbot'           => array('name' => 'Discordbot', 'verify' => array()),
        // The crawler and the link preview fetcher; the Pinterest app's own
        // browser ends in "[Pinterest/iOS]" or "[Pinterest/Android]".
        'pinterestbot'         => array('name' => 'Pinterest',  'verify' => array()),
        'pinterest/0.'         => array('name' => 'Pinterest',  'verify' => array()),
        'redditbot'            => array('name' => 'Redditbot',  'verify' => array()),
        'embedly'              => array('name' => 'Embedly',    'verify' => array()),

        // Feed readers. Each request here stands for a real person who
        // subscribed; blocking them silently empties the feed for readers who
        // asked for it, and nobody reports a feed that simply stopped.
        'feedly'               => array('name' => 'Feedly',     'verify' => array()),
        'inoreader'            => array('name' => 'Inoreader',  'verify' => array()),
        'feedbin'              => array('name' => 'Feedbin',    'verify' => array()),
        'newsblur'             => array('name' => 'NewsBlur',   'verify' => array()),
        'theoldreader'         => array('name' => 'The Old Reader', 'verify' => array()),
        'feedfetcher'          => array('name' => 'FeedFetcher','verify' => array()),
        'netvibes'             => array('name' => 'Netvibes',   'verify' => array()),
        'tiny tiny rss'        => array('name' => 'Tiny Tiny RSS', 'verify' => array()),
        'miniflux'             => array('name' => 'Miniflux',   'verify' => array()),
        'skypeuripreview'      => array('name' => 'Skype',      'verify' => array()),
        'vkshare'              => array('name' => 'VK',         'verify' => array()),

        // Uptime and performance monitoring. Blocking these makes the site
        // look permanently down on the operator's own dashboard.
        'uptimerobot'          => array('name' => 'UptimeRobot',  'verify' => array()),
        'pingdom'              => array('name' => 'Pingdom',      'verify' => array()),
        'statuscake'           => array('name' => 'StatusCake',   'verify' => array()),
        'site24x7'             => array('name' => 'Site24x7',     'verify' => array()),
        // "Better Uptime Bot Mozilla/5.0 ..."; without this entry the
        // residual "bot" signal classed it as a bad bot.
        'better uptime bot'    => array('name' => 'Better Uptime','verify' => array()),
        'newrelicpinger'       => array('name' => 'New Relic',    'verify' => array()),
        'gtmetrix'             => array('name' => 'GTmetrix',     'verify' => array()),
        'chrome-lighthouse'    => array('name' => 'Lighthouse',   'verify' => array()),
        'google page speed'    => array('name' => 'PageSpeed',    'verify' => array()),

        // Payment gateways and platform callbacks. These must never be
        // blocked: a 403 on a webhook loses an order.
        'iyzico'               => array('name' => 'iyzico',   'verify' => array()),
        'stripe'               => array('name' => 'Stripe',   'verify' => array()),
        'paypal'               => array('name' => 'PayPal',   'verify' => array()),
        'garanti'              => array('name' => 'Garanti',  'verify' => array()),
        'letsencrypt'          => array('name' => "Let's Encrypt", 'verify' => array()),
    );

    // AI user fetchers and AI search indexers, gated twice: the config column
    // must exist (2026.4.4 schema) and the operator's switch must be on.
    //
    // The gate is column presence on the already-loaded config row rather than
    // a SHOW TABLES probe, because this merge runs on every request and the
    // row is in hand either way. The column and the waf_bot_ranges table are
    // created by the same upgrade, so one implies the other.
    //
    // These are NOT the AI training crawlers. GPTBot, ClaudeBot, CCBot and
    // PerplexityBot crawl in bulk and stay in waf_bad_bots() whatever these
    // switches say; SEO's "Allow AI training" alone takes the training ones
    // off that match (waf_ai_training_allowed()). The entries added here fetch a single page because a
    // human just asked the assistant about it (chatgpt-user, claude-user,
    // perplexity-user) or index for AI search results (oai-searchbot,
    // claude-searchbot). Blocking them keeps the site out of AI answers.
    $config = waf_config();

    if (is_array($config) && array_key_exists('waf_allow_ai_fetchers', $config)) {
        foreach (waf_ai_bots() as $token => $meta) {
            if (!empty($config[$meta['setting']])) {
                $bots[$token] = array(
                    'name'   => $meta['name'],
                    'verify' => array(),
                    'ranges' => $meta['ranges'],
                );
            }
        }
    }

    return $bots;
}

/**
 * AI bots whose operators publish their egress IP ranges as JSON.
 *
 * Kept separate from waf_good_bots() because waf_verify_bot() consults this
 * table UNCONDITIONALLY - even when the visibility switches are off. The user
 * agent text is trivially forgeable (a scraper claiming "ChatGPT-User" from an
 * IBM address block is what motivated this), so an operator who hand-types one
 * of these tokens into the Allowed Bots setting must not end up trusting the
 * text alone: the claim is still tested against the published ranges.
 *
 * 'ranges' names the waf_bot_ranges row holding the operator's published
 * prefixes. Anthropic publishes one combined list for all three of its bots,
 * so claude-user and claude-searchbot share a row; the intent split between
 * them still comes from the UA token, the IP only proves origin.
 */
function waf_ai_bots()
{
    return array(
        'chatgpt-user'     => array('name' => 'ChatGPT-User',     'ranges' => 'openai-chatgpt-user', 'setting' => 'waf_allow_ai_fetchers'),
        'claude-user'      => array('name' => 'Claude-User',      'ranges' => 'anthropic-bots',      'setting' => 'waf_allow_ai_fetchers'),
        'perplexity-user'  => array('name' => 'Perplexity-User',  'ranges' => 'perplexity-user',     'setting' => 'waf_allow_ai_fetchers'),
        'oai-searchbot'    => array('name' => 'OAI-SearchBot',    'ranges' => 'openai-searchbot',    'setting' => 'waf_allow_ai_search'),
        'claude-searchbot' => array('name' => 'Claude-SearchBot', 'ranges' => 'anthropic-bots',      'setting' => 'waf_allow_ai_search'),
    );
}

/**
 * Load one operator's published ranges from waf_bot_ranges.
 *
 * Cached per request per provider. Every failure path returns false, which
 * every caller treats as "cannot verify" - the pre-2026.4.4 behaviour.
 */
function waf_ai_ranges_row($provider)
{
    static $cache = array();

    if (array_key_exists($provider, $cache)) {
        return $cache[$provider];
    }

    $cache[$provider] = false;

    if (!isset(db::$con) || !db::$con) {
        return false;
    }

    $result = @mysqli_query(
        db::$con,
        "SELECT fetched_at, prefixes FROM waf_bot_ranges
         WHERE provider = '" . waf_escape($provider) . "'
         LIMIT 1"
    );

    if ($result && @mysqli_num_rows($result)) {
        $row = @mysqli_fetch_assoc($result);
        $prefixes = json_decode((string) $row['prefixes'], true);

        if (is_array($prefixes) && $prefixes) {
            $cache[$provider] = array(
                'fetched_at' => (int) $row['fetched_at'],
                'prefixes'   => $prefixes,
            );
        }
    }

    return $cache[$provider];
}

/**
 * Verify a range-published bot claim against the stored prefix list and
 * the token's fixed ranges (waf_ai_fixed_ranges()).
 *
 * Differs from the rDNS path in what absence of proof means. A missing PTR
 * record proves nothing, so rDNS fails open on it. A published range list is
 * complete by the operator's own declaration - every address their bot egresses
 * from is in it - so an IP outside the list IS positive proof of forgery...
 * as long as our copy is recent. A stale copy may simply predate a new range,
 * so after 30 days without a refresh a miss stops counting as proof and the
 * verdict degrades to 'unknown' (fail open). A positive match in a stale list
 * is still a match: operators grow their lists far more than they shrink them.
 *
 * No reputation caching here, deliberately. The rDNS path caches because DNS
 * costs real wall time; this is string comparison against an in-memory array,
 * and skipping the cache means a refresh takes effect on the very next
 * request instead of up to seven days later.
 */
function waf_verify_bot_ranges($ip, $provider, $token = '')
{
    return waf_ranges_verdict($ip, waf_ai_ranges_row($provider), waf_ai_fixed_ranges($token), time());
}

/**
 * The verdict of waf_verify_bot_ranges() from its inputs.
 *
 * The fixed prefixes are documented by the operator rather than fetched, so
 * a match there proves the address with or without a stored list, and they
 * never age; a miss is judged by the stored list alone.
 *
 * @param string     $ip    visitor address
 * @param array|bool $data  waf_ai_ranges_row() answer: fetched_at, prefixes; false when none
 * @param array      $fixed waf_ai_fixed_ranges() prefixes
 * @param int        $now   current Unix time
 * @return string 'verified', 'spoofed' or 'unknown'
 */
function waf_ranges_verdict($ip, $data, $fixed, $now)
{
    if (!waf_is_ip($ip)) {
        return 'unknown';
    }

    foreach ($fixed as $cidr) {
        if (waf_ip_in_cidr($ip, (string) $cidr)) {
            return 'verified';
        }
    }

    if (!is_array($data) || empty($data['prefixes'])) {
        return 'unknown';
    }

    foreach ($data['prefixes'] as $cidr) {
        if (waf_ip_in_cidr($ip, (string) $cidr)) {
            return 'verified';
        }
    }

    if ((int) $data['fetched_at'] < $now - 2592000) {
        return 'unknown';
    }

    return 'spoofed';
}

/**
 * Egress ranges an AI operator documents but does not publish as JSON,
 * checked in addition to the token's waf_bot_ranges list.
 *
 * Claude-User is also sent by the fetch tool of claude.ai, of Claude Code in
 * the cloud and of the API, which leave from Anthropic's API egress
 * (https://platform.claude.com/docs/en/api/ip-addresses), not from the
 * crawler addresses of claude.com/crawling/bots.json. The crawlers
 * (Claude-SearchBot) never use these ranges, so only Claude-User gets them.
 *
 * @param string $token waf_ai_bots() token
 * @return array CIDR prefixes
 */
function waf_ai_fixed_ranges($token)
{
    if ($token === 'claude-user') {
        return array('160.79.104.0/21', '153.61.208.0/20');
    }

    return array();
}

/**
 * Aggressive commercial crawlers and AI scrapers. Not attackers - they are
 * simply expensive, and most storefront operators want them gone.
 *
 * Crawler tokens only, never a company's name: 'bytedance' matched TikTok's
 * in-app browser ("BytedanceWebview/..."), so every visitor who opened a
 * shared link inside TikTok was refused; ByteDance's crawler is Bytespider.
 */
function waf_bad_bots()
{
    return array(
        'ahrefsbot', 'semrushbot', 'mj12bot', 'dotbot', 'blexbot',
        'petalbot', 'bytespider', 'dataforseobot', 'serpstatbot',
        'zoominfobot', 'barkrowler', 'seekport', 'megaindex',
        'linkdexbot', 'spbot', 'sistrix', 'seokicks', 'magpie-crawler',
        'domaincrawler', 'netestate', 'trendictionbot', 'ltx71',
        'gptbot', 'ccbot', 'claudebot', 'anthropic-ai', 'claude-web',
        'perplexitybot', 'youbot', 'imagesiftbot', 'omgili', 'diffbot',
        'amazonbot', 'meta-externalagent', 'timpibot',
    );
}

/**
 * The AI training crawlers among waf_bad_bots(), token => name as robots.txt
 * names them: the crawling ones of pg_ai_crawler_catalog()['train'], which
 * this file cannot load (no functions.php here).
 * tests/waf_ai_training_test.php holds the two lists together.
 *
 * @return array
 */
function waf_ai_training_bots()
{
    return array(
        'gptbot'             => 'GPTBot',
        'claudebot'          => 'ClaudeBot',
        'ccbot'              => 'CCBot',
        'meta-externalagent' => 'meta-externalagent',
        'amazonbot'          => 'Amazonbot',
        'bytespider'         => 'Bytespider',
    );
}

/**
 * Whether SEO › AI Crawlers' "Allow AI training" is on
 * (config.robots_ai_training). Then the training crawlers are taken off the
 * built-in bad-bot match, and only that: they get no good-bot privilege, and
 * the rate limits, bans, IP lists and attack rules treat them as any visitor.
 * Off, or before the column exists, they are refused as bad bots.
 *
 * @return bool
 */
function waf_ai_training_allowed()
{
    return (bool) waf_setting('robots_ai_training', 0);
}

/**
 * Penetration testing and exploitation tooling.
 *
 * The old filter missed every one of these: none of them contain the words
 * "bot", "crawler" or "spider", so sqlmap, Nikto and masscan were classified
 * as ordinary human visitors.
 */
function waf_attack_tools()
{
    return array(
        'sqlmap', 'nikto', 'nmap', 'masscan', 'zgrab', 'nuclei',
        'wpscan', 'acunetix', 'netsparker', 'dirbuster', 'gobuster',
        'feroxbuster', 'havij', 'arachni', 'w3af', 'metasploit',
        'xsser', 'commix', 'hydra', 'openvas', 'zaproxy', 'burpsuite',
        'wfuzz', 'ffuf', 'sqlninja', 'nessus', 'whatweb', 'joomscan',
        'droopescan', 'skipfish', 'grabber', 'brutus', 'crackmapexec',
        'dirsearch', 'xray', 'jaeles', 'httprobe', 'sqlpowerinjector',
    );
}

/**
 * Generic HTTP clients. Ambiguous by nature: the same curl that scrapes a
 * catalogue is also how the operator's own integration calls the REST API,
 * which is why API endpoints are exempt from this class.
 */
function waf_generic_clients()
{
    // Tokens here must be specific enough that they cannot appear in the user
    // agent of a real person's device.
    //
    // A bare 'httpclient' was removed after it blocked a customer on a Galaxy
    // A51: Android's own stack identifies as "AndroidHttpClient ... Cronet/..."
    // and in-app browsers send exactly that. Only the server-side Java client
    // is matched now. 'got ' went for the same reason — too short to be safe
    // and worth nothing.
    return array(
        'curl/', 'wget', 'python-requests', 'python-urllib', 'aiohttp',
        'go-http-client', 'libwww-perl', 'java/', 'axios',
        'node-fetch', 'guzzlehttp', 'scrapy', 'apache-httpclient',
        'postmanruntime', 'insomnia', 'restsharp', 'lwp::simple',
        'mechanize', 'phantomjs', 'headlesschrome', 'puppeteer', 'playwright',
        'selenium', 'reqwest', 'urlgrabber',
    );
}

/**
 * Classify the user agent.
 *
 * Returns array(
 *   'class' => 'human' | 'good' | 'bad' | 'attack' | 'generic' | 'empty'
 *              | 'training' (an AI training crawler while "Allow AI training"
 *              is on: neither good nor bad, a visitor to the firewall),
 *   'name'  => matched product name,
 *   'token' => matched token,
 * )
 */
function waf_classify_bot($user_agent)
{
    $ua = trim($user_agent);

    if ($ua === '') {
        return array('class' => 'empty', 'name' => '', 'token' => '');
    }

    $lower = strtolower($ua);

    // Attack tooling first: a scanner that also claims to be Googlebot is
    // still a scanner. The old filter got this backwards - it checked the
    // allow list first, so appending "googlebot" to any user agent was a
    // complete bypass of the block.
    foreach (waf_attack_tools() as $token) {
        if (strpos($lower, $token) !== false) {
            return array('class' => 'attack', 'name' => $token, 'token' => $token);
        }
    }

    // Operator's own allow list (the "Allowed Bots" setting). Checked after
    // attack tooling but before everything else, so an operator can permit a
    // crawler this file would otherwise class as bad or generic — while still
    // never being able to whitelist sqlmap.
    //
    // Without this the setting would be dead: the classifier ships with its
    // own built-in list of search engines and social fetchers, and an operator
    // who had added a niche crawler here would silently lose it.
    foreach (waf_parse_list(waf_setting('allowed_bots', '')) as $token) {
        $token = strtolower(trim($token));

        if ($token !== '' && strpos($lower, $token) !== false) {
            return array('class' => 'good', 'name' => $token, 'token' => $token);
        }
    }

    // Known-bad crawlers are also judged before the allow list, for the same
    // reason: a user agent that names both AhrefsBot and Googlebot is lying
    // about one of them, and it is not lying about being AhrefsBot. The real
    // Googlebot never mentions a competitor's crawler in its user agent, so
    // this ordering cannot misclassify a genuine one.
    //
    // With "Allow AI training" on, a training crawler is skipped here and
    // nowhere else: the match goes on, so a second bad name in the same user
    // agent is still refused, and the class it gets below is neither good nor
    // bad.
    $training = waf_ai_training_allowed() ? waf_ai_training_bots() : array();
    $training_token = '';

    foreach (waf_bad_bots() as $token) {
        if (strpos($lower, $token) !== false) {
            if (isset($training[$token])) {
                if ($training_token === '') {
                    $training_token = $token;
                }

                continue;
            }

            return array('class' => 'bad', 'name' => $token, 'token' => $token);
        }
    }

    foreach (waf_good_bots() as $token => $meta) {
        if (strpos($lower, $token) !== false) {
            return array('class' => 'good', 'name' => $meta['name'], 'token' => $token);
        }
    }

    foreach (waf_generic_clients() as $token) {
        if (strpos($lower, $token) !== false) {
            return array('class' => 'generic', 'name' => trim($token), 'token' => $token);
        }
    }

    // Operator-supplied extra keywords, matched last so a site-specific rule
    // can never override a payment gateway or a search engine.
    foreach (waf_parse_list(waf_setting('waf_blocked_agents', '')) as $token) {
        $token = strtolower($token);

        if ($token !== '' && strpos($lower, $token) !== false) {
            return array('class' => 'bad', 'name' => $token, 'token' => $token);
        }
    }

    // A training crawler let in by "Allow AI training", after the operator's
    // Blocked Bots (which still refuse it) and before the residual signal
    // (meta-externalagent's user agent ends on "/crawler)").
    if ($training_token !== '') {
        return array('class' => 'training', 'name' => $training[$training_token], 'token' => $training_token);
    }

    // Residual crawler signals. Deliberately last and deliberately anchored
    // to a token boundary so "cubot" and "abbott" are not caught.
    if (preg_match('/(?:^|[^a-z0-9])(?:bot|crawler|spider|scraper|fetcher)(?:[^a-z0-9]|$)/i', $lower)) {
        return array('class' => 'bad', 'name' => 'unknown bot', 'token' => 'generic');
    }

    return array('class' => 'human', 'name' => '', 'token' => '');
}

/**
 * Confirm a good-bot claim by reverse DNS, then forward-confirm the hostname.
 *
 * This is the only defence against the trivial spoof: anyone can put
 * "Googlebot" in a user agent and inherit crawler privileges.
 *
 * Verdicts:
 *   'verified' - rDNS and forward lookup agree with the claimed operator
 *   'spoofed'  - rDNS resolved to something else entirely
 *   'unknown'  - no rDNS, lookup failed, or the bot is not verifiable
 *
 * Only 'spoofed' is ever acted on. A DNS outage must not start 403ing
 * Googlebot, so anything short of positive proof of forgery fails open.
 * Results are cached in the database because rDNS costs real wall time.
 */
function waf_verify_bot($ip, $token)
{
    // Range-published operators first, and INDEPENDENT of the visibility
    // switches. This branch must also catch the token when it arrived via the
    // operator's hand-typed Allowed Bots list: with the switch off the token
    // is absent from waf_good_bots(), and without this lookup the hand-typed
    // entry would be trusted on UA text alone - the exact hole a scraper
    // claiming "ChatGPT-User" from an IBM address block demonstrated.
    $ai = waf_ai_bots();

    if (isset($ai[$token])) {
        return waf_verify_bot_ranges($ip, $ai[$token]['ranges'], $token);
    }

    $bots = waf_good_bots();

    if (!isset($bots[$token]) || !$bots[$token]['verify']) {
        return 'unknown';
    }

    if (!waf_is_ip($ip)) {
        return 'unknown';
    }

    // Cached verdict, valid for 7 days.
    $cached = @mysqli_query(
        db::$con,
        "SELECT verdict FROM waf_ip_reputation
         WHERE ip_address = '" . waf_escape($ip) . "'
           AND bot_token = '" . waf_escape($token) . "'
           AND checked_at > " . (time() - 604800) . "
         LIMIT 1"
    );

    if ($cached && @mysqli_num_rows($cached)) {
        $row = @mysqli_fetch_assoc($cached);
        return $row['verdict'];
    }

    $host = function_exists('gethostbyaddr') ? @gethostbyaddr($ip) : '';

    // gethostbyaddr returns the input unchanged when there is no PTR record.
    if (!$host || $host === $ip) {
        waf_store_reputation($ip, $token, 'unknown', '');
        return 'unknown';
    }

    $host_lower = strtolower($host);
    $suffix_ok = false;

    foreach ($bots[$token]['verify'] as $suffix) {
        $len = strlen($suffix);

        if (strlen($host_lower) > $len
            && substr($host_lower, -$len) === $suffix
        ) {
            $suffix_ok = true;
            break;
        }
    }

    if (!$suffix_ok) {
        waf_store_reputation($ip, $token, 'spoofed', $host);
        return 'spoofed';
    }

    // Forward-confirm: the PTR record itself is controlled by whoever owns
    // the IP block, so it has to resolve back to the same address. Both A
    // and AAAA records: a crawler over IPv6 is confirmed by an AAAA record.
    // gethostbynamel() knows A records only, so without dns_get_record() an
    // IPv6 address cannot be confirmed and must not be called spoofed.
    if (function_exists('dns_get_record')) {
        $forward = @dns_get_record($host, DNS_A | DNS_AAAA);
    } elseif (strpos($ip, ':') === false) {
        $forward = array();

        foreach ((array) (function_exists('gethostbynamel') ? @gethostbynamel($host) : array()) as $address) {
            $forward[] = array('type' => 'A', 'ip' => $address);
        }
    } else {
        $forward = array();
    }

    if (!$forward) {
        waf_store_reputation($ip, $token, 'unknown', $host);
        return 'unknown';
    }

    $verdict = waf_forward_confirm_match($ip, $forward) ? 'verified' : 'spoofed';
    waf_store_reputation($ip, $token, $verdict, $host);

    return $verdict;
}

/**
 * Is the address among the A and AAAA records of a crawler's host name?
 * Compared packed, so one IPv6 address written two ways still matches.
 *
 * @param string      $ip      the visitor's address
 * @param array|false $records dns_get_record($host, DNS_A | DNS_AAAA)
 * @return bool
 */
function waf_forward_confirm_match($ip, $records)
{
    $packed = waf_ip_packed($ip);

    if ($packed === false || !is_array($records)) {
        return false;
    }

    foreach ($records as $record) {
        if (!is_array($record)) {
            continue;
        }

        $address = isset($record['ipv6']) ? $record['ipv6'] : (isset($record['ip']) ? $record['ip'] : '');

        if ($address !== '' && waf_ip_packed($address) === $packed) {
            return true;
        }
    }

    return false;
}

function waf_store_reputation($ip, $token, $verdict, $host)
{
    @mysqli_query(
        db::$con,
        "INSERT INTO waf_ip_reputation
            (ip_address, bot_token, verdict, host_name, checked_at)
         VALUES
            ('" . waf_escape($ip) . "', '" . waf_escape($token) . "',
             '" . waf_escape($verdict) . "', '" . waf_escape(mb_substr($host, 0, 250)) . "',
             " . time() . ")
         ON DUPLICATE KEY UPDATE
            verdict = VALUES(verdict),
            host_name = VALUES(host_name),
            checked_at = VALUES(checked_at)"
    );
}


/* ─────────────────────────────────────────────────────────────────────────
   SIGNATURE ENGINE
   ───────────────────────────────────────────────────────────────────────── */

/**
 * The event attributes a browser runs script from, as one pattern for the
 * 'xss-handler' rule: onclick, onpointerdown, ontimeupdate and the rest, those
 * of older browsers included.
 *
 * Families whose names no word begins with are open (every onmouse...,
 * onwebkit...), so an event a browser adds to one is known already. The
 * others are named one by one: "on" and any letters would also read
 * "online =", "only =" or the Turkish "onay =" as a handler.
 *
 * @return string a pattern without delimiters, lower case
 */
function waf_event_attributes()
{
    $families = 'after|animation|before|drag|fullscreen|gamepad|gesture|key|mouse|moz|msgesture|mspointer|overscroll|pointer|scroll|touch|transition|webkit';

    $events = 'abort|activate|appinstalled|autofill|auxclick'
        . '|begin|blur|bounce'
        . '|cancel|canplay|canplaythrough|cellchange|change|click|close|command|complete|contentvisibilityautostatechange|contextlost|contextmenu|contextrestored|controlselect|copy|cuechange|cut'
        . '|dataavailable|datasetchanged|datasetcomplete|dblclick|deactivate|devicelight|devicemotion|deviceorientation|deviceorientationabsolute|deviceproximity|drop|durationchange'
        . '|elementgeometryupdate|emptied|encrypted|end|ended|enterpictureinpicture|error|errorupdate'
        . '|filterchange|finish|focus|focusin|focusout|focusreset|formdata|freeze'
        . '|gotpointercapture'
        . '|hashchange|help'
        . '|input|installresult|invalid'
        . '|languagechange|layoutcomplete|leavepictureinpicture|load|loadeddata|loadedmetadata|loadend|loadstart|location|losecapture|lostpointercapture'
        . '|mediacomplete|mediaerror|message|messageerror|move|moveend|movestart'
        . '|offline|online|orientationchange|outofsync'
        . '|pagehide|pagereveal|pageshow|pageswap|paint|paste|pause|play|playing|popstate|prerenderingchange|progress|promptaction|promptdismiss|propertychange'
        . '|ratechange|readystatechange|rejectionhandled|repeat|reset|resize|resizeend|resizestart|resume|reverse|rowenter|rowexit|rowsdelete|rowsinserted'
        . '|search|securitypolicyviolation|seek|seeked|seeking|select|selectionchange|selectstart|show|slotchange|stalled|start|stop|storage|stream|submit|suspend|syncrestored'
        . '|timeerror|timeupdate|timezonechange|toggle|track|trackchange'
        . '|unhandledrejection|unload|urlflip|userproximity'
        . '|validationstatuschange|visibilitychange|volumechange'
        . '|waiting|waitingforkey|wheel'
        . '|zoom';

    return 'on(?:(?:' . $families . ')[a-z]*|' . $events . ')';
}

/**
 * Rule set.
 *
 * Each rule: id, category, score, regex.
 *
 * Scores are an anomaly budget, not a verdict. Weak-but-legitimate-looking
 * signals (a quote followed by a dash, a long hex string) score low on
 * purpose so that ordinary content - a surname like O'Brien, a Turkish
 * address, a product description containing "<" - cannot reach the
 * threshold on its own. Only unambiguous exploitation patterns score 9-10
 * and therefore block by themselves.
 */
function waf_rules()
{
    static $rules = null;

    if ($rules !== null) {
        return $rules;
    }

    $event = waf_event_attributes();

    $rules = array(
        // ── SQL injection ────────────────────────────────────────────────
        // UNION and SELECT with nothing between them but what MySQL skips:
        // spacing (no-break space included), block, # and -- comments,
        // brackets, ALL / DISTINCT. "the union will select" is prose.
        array('id' => 'sqli-union',   'cat' => 'sqli', 'score' => 10,
              're'  => '/\bunion\b(?:\s|\xC2\xA0|\xA0|\+|\(|\/\*[\s\S]{0,60}?\*\/|\/\*!?\d*|(?:#|--)[^\n]{0,60}\n|\ball\b|\bdistinct(?:row)?\b)*select\b/i'),
        // A quote closed, then OR/AND comparing two literals: quoted values,
        // numbers, one name with itself (x=x), a comparison ended by a
        // comment, or LIKE with a wildcard. "great" and I like it, or
        // "n" and Roll = hayat, compares nothing.
        array('id' => 'sqli-tauto',   'cat' => 'sqli', 'score' => 10,
              're'  => '/[\'"]\s*(?:or|and)\s+(?:([\'"])[^\'"]{0,12}\1\s*(?:=|like)\s*[\'"]|\d+\s*(?:=|like)\s*[\'"]?\d|(\w{1,12})\s*(?:=|like)\s*\2\b|\w{1,12}\s*=\s*\w{1,12}\s*(?:--|#|\/\*)|\w{1,12}\s+like\s*[\'"]?%)/i'),
        // The comparison ends the injection: the value, a comment, a quote,
        // a bracket or the next SQL word follows. "and 2 = 2 adet" goes on
        // as a sentence.
        array('id' => 'sqli-numeq',   'cat' => 'sqli', 'score' => 10,
              're'  => '/\b(?:or|and)\b\s+\d+\s*=\s*\d+\s*(?:$|--|#|\/\*|[\'"\);(]|\b(?:and|or|xor|limit|order|group|union|having|select|into|procedure)\b)/i'),
        // The call takes a number, a string, a nested call, a variable, a
        // comment or a subquery: "sleep (badly)" takes a word, and so does a
        // number the bracket goes on from in words ("sleep (8 hours)",
        // "Baby Sleep (0-3 months)").
        array('id' => 'sqli-timing',  'cat' => 'sqli', 'score' => 10,
              're'  => '/\b(?:sleep|benchmark|pg_sleep)\s*\(\s*(?:\d(?![\d.\-]*\s+(?!(?:and|or|xor|div|mod|in|is|not|like|between|regexp|rlike|sounds|collate)\b)[a-z\x80-\xff]{2,}(?!\w|\s*\())|\(|@|-|[\'"]|\/\*|select\b|[a-z_]\w*\s*\()|\bdbms_pipe\.receive_message\s*\(|\bwaitfor\s+delay\b/i'),
        array('id' => 'sqli-schema',  'cat' => 'sqli', 'score' => 10,
              're'  => '/\b(?:information_schema|sysobjects|syscolumns|pg_catalog|mysql\s*\.\s*user)\b/i'),
        // The statement goes on as SQL. FROM, INTO and USER are also words of
        // a sentence, which goes on with a second word instead: "; delete
        // from your mailing list", "; insert into slot B", "; create user
        // account for me".
        array('id' => 'sqli-stacked', 'cat' => 'sqli', 'score' => 10,
              're'  => '/;\s*(?:'
                     . '(?:drop|truncate|alter|create|grant)\s+(?:table|database|schema)\b'
                     . '|(?:drop|truncate|alter|create)\s+user\b(?!\s+(?!if\b)[a-z\x80-\xff]+\s+(?!(?:identified|with|default|require|account\s+(?:lock|unlock)|rename|cascade)\b)[a-z\x80-\xff])'
                     . '|delete\s+from\b(?!\s+[a-z\x80-\xff]+\s+(?!(?:as|where|limit|order|using|partition|force)\b|\w+\s+where\b)[a-z\x80-\xff])'
                     . '|delete\s+user\s+(?:from|where)\b'
                     . '|insert\s+into\b(?!\s+[a-z\x80-\xff]+(?:\s+(?!(?:values?|select|set|partition|as|with|table)\b)[a-z\x80-\xff]|\s*[.!?,](?:\s|$)|\s*$))'
                     . '|insert\s+user\s*(?:\(|(?:values?|select|set)\b)'
                     . '|update\s[^;]{1,200}?\bset\b[^;=]{1,80}='
                     . ')/i'),
        array('id' => 'sqli-outfile', 'cat' => 'sqli', 'score' => 10,
              're'  => '/\b(?:load_file\s*\(|into\s+(?:out|dump)file\b|extractvalue\s*\(|updatexml\s*\(|group_concat\s*\()/i'),
        // Weak on purpose: a surname like O'Brien followed by a dash, or a
        // long hex string, must never block on its own.
        array('id' => 'sqli-comment', 'cat' => 'sqli', 'score' => 4,
              're'  => '/[\'"]\s*(?:--\s|--$|#|\/\*)/'),
        array('id' => 'sqli-hex',     'cat' => 'sqli', 'score' => 4,
              're'  => '/0x[0-9a-f]{20,}/i'),

        // ── Cross-site scripting ─────────────────────────────────────────
        array('id' => 'xss-script',   'cat' => 'xss', 'score' => 10,
              're'  => '/<\s*\/?\s*script\b/i'),
        // Inside a tag a handler counts whatever its value. Outside one
        // (an attribute broken out of) it is given code: a call, an
        // assignment, an index, an operator, a template literal, a
        // javascript: address or an entity. "Onload = sayfa acilinca" is a
        // question about the word. The events are waf_event_attributes()'s:
        // "online =" or "onay =" after a "<" is text.
        array('id' => 'xss-handler',  'cat' => 'xss', 'score' => 10,
              're'  => '/<[a-z!\/][^>]{0,500}?[\s\/\'"`]' . $event . '\s*=|\b' . $event . '\s*=\s*[\'"`]?\s*(?:[a-z_$][\w$.]*\s*[\(`=\[&]|(?:new|throw|void|typeof|delete|await|import)\b|[\(\[\-+!~`]|javascript\s*:|&#|\\\\u)/i'),
        // Tags that act alone count bare. META, BASE, LINK and FORM act only
        // through an attribute or the markup that follows, and only with the
        // name straight after "<": "< base rate" and a bare "<form>" in a
        // support message are text.
        array('id' => 'xss-tag',      'cat' => 'xss', 'score' => 10,
              're'  => '/<\s*(?:iframe|object|embed|applet|svg|math|isindex|marquee|frameset)\b|<(?:meta|base|link|form)\b(?:[^>]{0,200}?[\s\/][a-z:\-]+\s*=|[^>]{0,200}>\s*<[a-z!\/])/i'),
        // Scoped away from BODY: prose legitimately contains the word
        // "javascript:" (a product review, a support message about code),
        // whereas a redirect parameter carrying it is always an attack. A
        // space and nothing but words to the end of the value is a title
        // someone searches for ("JavaScript: The Good Parts"): it calls and
        // assigns nothing.
        array('id' => 'xss-jsuri',    'cat' => 'xss', 'score' => 10,
              'targets' => array('ARGS', 'COOKIE', 'REQUEST_URI', 'REFERER', 'USER_AGENT'),
              're'  => '/(?:javascript|vbscript|livescript)\s*:(?!(?:\s|\+|%20)+[a-z\x80-\xff][\w\x80-\xff\',.\-+% ]*(?:$|&[\w\[\]%.\-]+=|#))/i'),
        array('id' => 'xss-datauri',  'cat' => 'xss', 'score' => 10,
              'targets' => array('ARGS', 'COOKIE', 'REQUEST_URI', 'REFERER'),
              're'  => '/data\s*:\s*(?:text\/html|image\/svg\+xml)/i'),
        array('id' => 'xss-sink',     'cat' => 'xss', 'score' => 6,
              're'  => '/\b(?:document\s*\.\s*(?:cookie|write|domain)|window\s*\.\s*location|localStorage|sessionStorage|String\s*\.\s*fromCharCode|eval\s*\(|atob\s*\()/i'),
        array('id' => 'xss-css',      'cat' => 'xss', 'score' => 6,
              're'  => '/(?:expression|behaviou?r|@import|-moz-binding)\s*[:\(]/i'),

        // ── Path traversal / local file inclusion ────────────────────────
        // A value that is one web address (scheme://, no spaces) is passed
        // by: "../" inside it is resolved by the browser against that
        // address, not by this server's file system.
        array('id' => 'lfi-traverse', 'cat' => 'lfi', 'score' => 10,
              'unless' => '/^(?:https?|ftp):\/\/[^\s]*$/i',
              're'  => '/(?:\.\.[\/\\\\]){2,}|(?:%2e%2e(?:%2f|%5c|\/|\\\\)){1,}|\.\.%c0%af/i'),
        array('id' => 'lfi-unix',     'cat' => 'lfi', 'score' => 10,
              're'  => '/(?:\/etc\/(?:passwd|shadow|group|hosts|my\.cnf)|\/proc\/self\/(?:environ|cmdline)|\/var\/log\/)/i'),
        // The file names ending at a word boundary (edwin.iniesta@ is an
        // address), and cmd.exe in a path, with a switch, alone or before a
        // separator ("cmd.exe acilmiyor" is a sentence).
        array('id' => 'lfi-windows',  'cat' => 'lfi', 'score' => 10,
              're'  => '/(?:boot\.ini\b|win\.ini\b|windows[\/\\\\]system32|[\/\\\\]cmd\.exe\b|cmd\.exe\s+\/[ck]\b|\bcmd\.exe\s*(?:$|[&|;"\'?%]))/i'),
        // file:// only to this machine (file:///, a drive, ./, localhost,
        // 127.0.0.1): a share on another host (file://sunucu/...) is a link
        // someone pasted.
        array('id' => 'lfi-wrapper',  'cat' => 'lfi', 'score' => 10,
              're'  => '/\b(?:(?:php|phar|zip|expect|glob|data)\s*:\s*\/\/|file\s*:\s*\/\/(?:[\/\\\\.]|[a-z]:|localhost\b|127\.0\.0\.1\b))/i'),
        array('id' => 'lfi-secrets',  'cat' => 'lfi', 'score' => 10,
              'targets' => array('ARGS', 'REQUEST_URI'),
              're'  => '/(?:^|[\/\\\\])(?:\.env|\.git[\/\\\\]config|wp-config\.php|config\.php\.bak|id_rsa|\.htpasswd)(?:$|[?&])/i'),

        // ── Remote code execution ────────────────────────────────────────
        // A command in lower case after a separator: a shell has no CAT, ID
        // or CP ("; CP 28013" is a postcode). Some commands are also words,
        // and after a semicolon or a bar, which prose uses too, they need
        // what only a shell gives them:
        // - cat, ping: an option, a path, a file name, a variable, a quote, a
        //   redirection, an address, an IP or a file the probes read ("; ping
        //   atarsaniz" and "| cat ve kopek" go on in words);
        // - python, perl, ruby, bash, curl, dig: an option, a path, a script or
        //   host name, a variable or a redirection ("PHP | python | ruby" is a
        //   list of skills, "elmas; ruby; safir" of stones); reading what a
        //   download or an echo hands them counts by itself;
        // - id: the end of the command, an option or an account ("; id 99812"
        //   is an order number);
        // - rm, cp: anything but a number ("; cp 28013 madrid", "; rm 204").
        // - the semicolon that ends an HTML entity is no separator
        //   (waf_entity_copies()).
        array('id' => 'rce-shell',    'cat' => 'rce', 'score' => 10, 'entities' => true,
              're'  => '/(?:&&|\$\(|`|%0[aA])\s*(?:ls|id|pwd|whoami|uname|wget|curl|nc|netcat|bash|sh|python|perl|ruby|chmod|chown|rm|mv|cp|nslookup|dig)[\d.]*(?:\s|$|[;|&`)])'
                     . '|(?:;|\|)\s*(?:'
                     . '(?:ls|pwd|whoami|uname|wget|nc|netcat|sh|chmod|chown|mv|nslookup)(?:\s|$|[;|&`)])'
                     . '|id(?:\s*(?:$|[;|&`)<>])|[ \t]*[\r\n]|\s+(?:\d?[<>]|#(?!\s?\d)|-[a-zA-Z]|\$|(?:root|www-data|apache|nginx|nobody|mysql)\b))'
                     . '|(?:rm|cp)(?:\s++(?!\d+(?:[\s.,]|$))|$|[;|&`)])'
                     . '|(?:python|perl|ruby|bash|curl|dig)[\d.]*\s+(?:--?[a-zA-Z]|[\'"]?(?:[a-z]+:\/\/|~?\/[\w.]|\.{1,2}\/|\d+\.\d+\.\d|[a-z_][\w\-\/]*\.[a-z][\w.\-\/]*|localhost\b)|\$[\w({]|<{2,}|[<>+@]\s*[\w\/(&])'
                     . ')'
                     . '|(?:;|\||&&|\$\(|`|%0[aA])\s*(?:cat|ping)\s+(?:[\-+\/~.$\'"<>|&`*]|\d+\.\d+|[a-z]+:\/\/|[\w\-]*[.\/][\w\-.\/]*|(?:passwd|shadow|hosts|group|flag\w*|index\w*|config\w*|id_rsa|\*)\b)'
                     . '|\b(?:curl|wget|fetch|echo|printf|cat|base64)\s[^|;]{1,300}\|\s*(?:python|perl|ruby|bash)[\d.]*(?:\s|$|[;|&`)])/'),
        // Split by certainty: these names are never ordinary prose when
        // called with code: a quote, a variable, a backtick, a cast, another
        // call, or a bare name straight after the bracket (system(id)).
        // "System (5.1)" and "system (installed 2019)" are product names.
        array('id' => 'rce-php',      'cat' => 'rce', 'score' => 10,
              're'  => '/\b(?:(?:system|shell_exec|passthru|popen|proc_open|pcntl_exec|create_function)\s*\(\s*(?:[\'"`$@(<]|[a-z_]\w*\s*\()|(?:system|shell_exec|passthru|popen|proc_open|pcntl_exec)\(\w{2,}\)|preg_replace\s*\(\s*[\'"][^\'"]*\/[a-z]*e[a-z]*[\'"])/i'),
        // Softer: "exec(" and "base64_decode(" do turn up in support
        // messages and code snippets, so they corroborate rather than convict.
        array('id' => 'rce-php-soft', 'cat' => 'rce', 'score' => 5,
              're'  => '/\b(?:exec|assert|call_user_func(?:_array)?|file_put_contents|base64_decode|gzinflate|str_rot13)\s*\(/i'),
        array('id' => 'rce-shellshock','cat' => 'rce', 'score' => 10,
              're'  => '/\(\s*\)\s*\{[^}]{0,40}\}\s*;/'),
        array('id' => 'rce-log4j',    'cat' => 'rce', 'score' => 10,
              're'  => '/\$\{\s*(?:jndi|ldap|rmi|dns|env|sys|lower|upper|date)\s*:/i'),
        array('id' => 'rce-deser',    'cat' => 'rce', 'score' => 10,
              're'  => '/(?:^|[;&=])\s*(?:O:\d+:"|a:\d+:\{[isd]:|rO0AB)/'),
        array('id' => 'rce-ssti',     'cat' => 'rce', 'score' => 7,
              're'  => '/\{\{\s*(?:\d+\s*[\*\+\-]\s*\d+|config\b|self\b|request\b|__class__)/i'),
        array('id' => 'rce-xxe',      'cat' => 'rce', 'score' => 10,
              're'  => '/<!(?:DOCTYPE|ENTITY)\b[^>]{0,200}\bSYSTEM\b/i'),

        // ── Protocol abuse ───────────────────────────────────────────────
        array('id' => 'proto-null',   'cat' => 'protocol', 'score' => 10,
              're'  => '/\x00|%00/'),
        array('id' => 'proto-crlf',   'cat' => 'protocol', 'score' => 10,
              're'  => '/(?:(?:%0d%0a|%0a)\s*(?:set-cookie|location|content-length|content-type)|\r\n\s*(?:set-cookie|content-length|content-type))\s*:/i'),
        // Scoped away from BODY: a text area sends its line breaks as CR LF,
        // and "Location: Ankara" on a line of its own is what a visitor
        // writes about an event.
        array('id' => 'proto-crlf-location', 'cat' => 'protocol', 'score' => 10,
              'targets' => array('ARGS', 'COOKIE', 'REQUEST_URI', 'REFERER', 'USER_AGENT'),
              're'  => '/\r\n\s*location\s*:/i'),
    );

    return $rules;
}

/**
 * The honest shapes a rule reads past in a form post.
 *
 * A message to a shop, a support desk or a forum names a path, a tag or a
 * command that is an attack where it stands alone. Each entry is keyed by the
 * rule it belongs to and describes one such mention by what surrounds it:
 *
 * - sign: the mention, met on one line of the value;
 * - words: the line must be a sentence with at least this many words beside
 *   the mention (waf_line_is_sentence()); 0 where the sign is exact enough;
 * - check: a function given the match, or
 * - when: a function given the whole value, which must return true;
 * - check_line: a function given the line without its mentions;
 * - alone: what the rest of the value must not hold;
 * - path: true when a command's name straight before the mention makes it an
 *   argument ("please cat /etc/hosts");
 * - encoded: true when the value may carry percent-encoding.
 *
 * A mention stands free: a space, a bracket, the line's end or a full stop,
 * comma, colon, question or exclamation mark beside it, never a quote, a
 * comment mark, a semicolon or an operator.
 *
 * waf_read_past() takes the mentions out and the rule reads what is left, so
 * an attack beside an honest mention is still met. Texts that are the same as
 * an attack (UNION SELECT, a script tag, a handler, a stylesheet link) have
 * no entry on purpose.
 *
 * @return array rule id => array of entries
 */
function waf_honest_mentions()
{
    static $mentions = null;

    if ($mentions !== null) {
        return $mentions;
    }

    // A word an SQL expression or a statement goes on from. After any other
    // word neither a number nor a call can stand in SQL.
    $sql = '(?:and|or|x?or|not|in|is(?=\s+not)|like|rlike|regexp|between|div|mod|binary|where|having|on|when|then|else|case|if|while'
         . '|select|distinct|distinctrow|all|by|limit|offset|values?|set|interval|escape|as|do|call|return|exists|any|some|from|union'
         . '|echo|print|exec|eval)';
    $letters = '[a-z\x80-\xff]';
    $before = '(?:^|(?<=[\s(]))';
    $after = '(?=[\s,.!?:)]|$)';

    $attribute = '(?:\s+(?:(?:width|height|frameborder|marginwidth|marginheight|scrolling)="[\w%.]{0,10}"|style="border:\s?0;?"'
               . '|allowfullscreen(?:="(?:true|allowfullscreen)?")?|loading="(?:lazy|eager)"|referrerpolicy="[a-z\-]{0,40}"'
               . '|title="[^"<>&]{0,150}"|allow="[a-z0-9\-; ]{0,200}"))*+';

    $mentions = array(
        // "Is 2 and 2 = 4": a sum after a word. An injection appended to a
        // name ("Room 1 and 1=2") is written without the spaces.
        'sqli-numeq' => array(
            array('sign' => '/(?:^|(?<=[\s(]))(?!' . $sql . '\s)' . $letters . '{2,}\s+\K(\d{1,6})\s+and\s+(\d{1,6})\s+=\s+(\d{1,7})' . $after . '/i',
                  'words' => 1, 'check' => 'waf_mention_is_sum'),
        ),
        // in "Red" or "red" = "dark red": every quote opens and closes
        // around words, and the two sides differ.
        'sqli-tauto' => array(
            array('sign' => '/(?<=\s)"(?!' . $sql . '\b)[a-z\x80-\xff][\w \x80-\xff]{0,30}"\s+(?:or|and)\s+"([a-z\x80-\xff][\w \x80-\xff]{0,11})"\s*=\s*"(?!\1")[a-z\x80-\xff][\w \x80-\xff]{0,30}"' . $after . '/i',
                  'words' => 3),
        ),
        // "can sleep(8) hours": a word on both sides.
        'sqli-timing' => array(
            array('sign' => '/(?:^|(?<=\s))(?!' . $sql . '\s)' . $letters . '{2,}\s+\Ksleep\s?\(\d{1,2}(?:[.,]\d)?\)(?=\s+(?!' . $sql . '\b)' . $letters . '{3,})/i',
                  'words' => 3),
        ),
        // A map or a video as the service hands it out to be pasted, and a
        // bare tag name in a sentence. Any other markup beside it ends that.
        'xss-tag' => array(
            array('sign' => '/' . $before . '<iframe' . $attribute . '\s+src="https:\/\/(?:www\.google\.com\/maps\/embed(?:\/v1\/[a-z]+)?\?[^"<>]{1,4000}|www\.youtube(?:-nocookie)?\.com\/embed\/[\w\-]{1,40}(?:\?[\w=&;%.\-]{0,200})?)"' . $attribute . '\s*>\s*<\/iframe>' . $after . '/i',
                  'words' => 0, 'alone' => '/<\s*[a-z!\/?]/i', 'encoded' => true),
            array('sign' => '/' . $before . '<(?:svg|iframe|object|embed|math|marquee|applet|frameset)>' . $after . '/i',
                  'words' => 3, 'alone' => '/<\s*[a-z!\/?]/i'),
        ),
        // A path inside a sentence. As a file name the sentence leads
        // nowhere; the account files are never read past.
        'lfi-unix' => array(
            array('sign' => '/' . $before . '(`?)\/(?:etc\/(?:hosts|my\.cnf)|var\/log(?:\/(?!\.)[\w.\-]+)*+\/?)(?<!-)\1' . $after . '/',
                  'words' => 3, 'path' => true),
        ),
        'lfi-windows' => array(
            array('sign' => '/' . $before . '[a-z]:\\\\windows\\\\system32(?![\w.\-\\\\]*\.(?:exe|com|bat|cmd|ps1|vbs|msc)\b)(?:\\\\(?!config\b)(?!\.)[\w.\-]+)*+\\\\?(?<!-)' . $after . '/i',
                  'words' => 3, 'path' => true),
            array('sign' => '/' . $before . 'cmd\.exe' . $after . '/i',
                  'words' => 3, 'path' => true),
        ),
        // A picture, style or script file of a page, and words after it.
        'lfi-traverse' => array(
            array('sign' => '/' . $before . '(?:\.\.\/){2,5}[\w\-]+(?:[\/.][\w\-]+)*\.(?:png|jpe?g|gif|webp|svg|ico|css|js|woff2?|ttf)' . $after . '/i',
                  'words' => 3, 'path' => true),
        ),
        // `id` or `python3` as a name: letters and digits alone between the
        // backticks, in a sentence that names no address and no other command.
        'rce-shell' => array(
            array('sign' => '/' . $before . '`(?:ls|id|pwd|wget|curl|bash|sh|python|perl|ruby|chmod|chown|rm|mv|cp|nslookup|dig)\d*`' . $after . '/',
                  'words' => 3, 'check_line' => 'waf_line_names_no_target'),
        ),
        // A JavaScript function whose body is empty or begins with a call:
        // a shell cannot parse either.
        'rce-shellshock' => array(
            array('sign' => '/' . $before . 'function(?:\s+\w+)?\s*\(\s*\)\s*\{\s*(?:(?:return\s+)?[a-z_][\w.]*\([^(){}|&`\/$]{0,40}\)\s*(?:;[^{}|&`\/$]{0,40})?)?\}\s*;' . $after . '/i',
                  'words' => 0),
        ),
        // The Content-Type line of a mail pasted with its headers.
        'proto-crlf' => array(
            array('sign' => '/^content-type:[ \t]*[a-z]+\/[\w.+\-]+(?:[ \t]*;[ \t]*[a-z\-]+="?[\w.+=\/:\-]+"?)*+(?<!-)[ \t]*$/i',
                  'words' => 0, 'when' => 'waf_value_is_pasted_mail'),
        ),
    );

    return $mentions;
}

/**
 * Whether a matched "a and b = c" adds up.
 *
 * @param array $match the three numbers at 1, 2 and 3
 * @return bool
 */
function waf_mention_is_sum(array $match)
{
    return ((int) $match[1] + (int) $match[2]) === (int) $match[3];
}

/**
 * Whether a line around a command's name is without an IP address and a
 * command that prints or runs what follows.
 *
 * @param string $line
 * @return bool
 */
function waf_line_names_no_target($line)
{
    return preg_match('/\d+\.\d+\.\d+\.\d+|(?<![\w\x80-\xff])(?:echo|printf|print|eval|exec|xargs|sudo|ping|cat)(?![\w\x80-\xff])/i', $line) === 0;
}

/**
 * Whether the value holds the header lines a delivered mail has: From,
 * Subject and one that only the delivery adds. Lines pushed into a mail
 * through an address or a subject field follow that field's own short text
 * and name a Bcc instead.
 *
 * @param string $value
 * @return bool
 */
function waf_value_is_pasted_mail($value)
{
    foreach (array('from', 'subject', '(?:date|received|message-id)') as $header) {
        if (preg_match('/^' . $header . ':[ \t]*\S/mi', $value) !== 1) {
            return false;
        }
    }

    if (preg_match('/^\s*bcc\s*:/mi', $value) !== 0) {
        return false;
    }

    // The first line is a header itself or a person's words, not an address.
    $first = (string) strtok(ltrim($value), "\r\n");

    return (preg_match('/^(?:from|to|cc|subject|date|received|return-path|delivered-to|message-id|mime-version|reply-to):/i', $first) === 1)
        || ((strpos($first, '@') === false) && waf_line_is_sentence($first, 3));
}

/**
 * Whether a line, its mentions taken out, is a sentence: enough words, no
 * sign that SQL, a shell or markup needs, and no command as its first word (a
 * line break ends a shell command, so "head notes list /etc/hosts" on a line of
 * its own runs).
 *
 * @param string $line
 * @param int    $words the least number of words
 * @return bool
 */
function waf_line_is_sentence($line, $words)
{
    $signs = '/[;|&<>{}\[\]\\\\=`"*^~\x00]|\$(?!\d)|#(?!\d)|--|\/\*|\.\.[\/\\\\]|%[0-9a-f]{2}'
           . '|[\w)]\(|(?<![a-z\x80-\xff])\'|\'(?![a-z\x80-\xff])|(?:^|\s)(?:\.?\/\w|-[a-z])/i';

    if (preg_match($signs, $line) !== 0) {
        return false;
    }

    // The second half are ordinary words with a capital letter.
    $commands = '/^[^a-z\x80-\xff]*(?:(?i:cat|tac|tail|nl|sed|awk|gawk|grep|egrep|fgrep|zcat|xxd|od|hexdump|strings|cp|mv|rm|ln|ls|dir|vi|vim|nano|ed'
              . '|sudo|su|doas|env|nohup|busybox|xargs|exec|eval|source|echo|printf|php|perl|python\d*|ruby|node|bash|sh|zsh|dash|ksh|curl|wget|nc|scp|rsync'
              . '|tar|zip|gzip|base64|base32|chmod|chown|tee|dd|diff|cmp|wc|uniq|powershell|cmd|type|copy|move|del|start|xcopy|robocopy|certutil|findstr|include|require)'
              . '|more|less|head|sort|cut|paste|find|file|time|timeout|command|call|open|install|touch|stat|join|split|fold|look|rev|pr|column|date|watch|nice|set)(?![\w\x80-\xff\'])/';

    if (preg_match($commands, $line) !== 0) {
        return false;
    }

    return preg_match_all('/[a-z\x80-\xff]{2,}/i', $line) >= $words;
}

/**
 * Whether a command that reads, writes or fetches a file stands straight
 * before a mention. Command names that sentences put there as words ("the
 * file /etc/hosts", "I cannot open /etc/hosts") are not among them.
 *
 * @param string $line the line, each mention replaced by "\x02"
 * @return bool
 */
function waf_command_before_mention($line)
{
    return preg_match('/(?<![\w\x80-\xff])(?:cat|tac|more|less|head|tail|nl|sed|awk|gawk|[efz]?grep|zcat|bat|batcat|xxd|od|hexdump|strings|sort|uniq|cut|paste|rev|fold|pr|wc'
        . '|vi|vim|view|nano|pico|emacs|ed|ex|notepad|type|copy|xcopy|robocopy|move|del|erase|cp|mv|rm|ln|ls|dir|dd|tee|touch|stat|chmod|chown|shred|truncate'
        . '|curl|wget|fetch|nc|scp|rsync|ftp|certutil|findstr|diff|cmp|base32|base64|tar|zip|unzip|gzip|gunzip|xargs|echo|printf|source|exec|eval|sudo|doas|start|cmd|powershell'
        . '|bash|sh|zsh|dash|ksh|php|perl|python|ruby|node|include|include_once|require|require_once|readfile|infile)[\d.]*[\s(`]*\x02/i', $line) !== 0;
}

/**
 * A form value without the honest mentions a rule reads past
 * (waf_honest_mentions()), or the value itself when it holds none. A pattern
 * that fails leaves the value as it is, so the rule's own answer stands. So
 * does a used-up allowance: the reading costs more than the rule itself, and
 * no message holds that many mentions.
 *
 * @param string $rule_id
 * @param string $value
 * @param bool   $encoded whether the value carried percent-encoding
 * @param int    $left    how many mentions the request may still have; each
 *                        call and each mention met takes one
 * @return string
 */
function waf_read_past($rule_id, $value, $encoded, &$left = WAF_MAX_MENTIONS)
{
    $mentions = waf_honest_mentions();

    if (!isset($mentions[$rule_id]) || (--$left < 0)) {
        return $value;
    }

    $whole = $value;

    foreach ($mentions[$rule_id] as $mention) {
        if ($encoded && empty($mention['encoded'])) {
            continue;
        }

        if (isset($mention['when']) && !$mention['when']($value)) {
            continue;
        }

        $parts = preg_split('/(\r\n|\r|\n)/', $value, -1, PREG_SPLIT_DELIM_CAPTURE);

        // Two entries a line; a message has not that many lines.
        if (($parts === false) || (count($parts) > 1000)) {
            continue;
        }

        foreach ($parts as $index => $line) {
            $rest = @preg_replace_callback($mention['sign'], function ($match) use ($mention, &$left) {
                $left--;

                return (isset($mention['check']) && !$mention['check']($match)) ? $match[0] : "\x02";
            }, $line);

            if ($left < 0) {
                return $whole;
            }

            if (!is_string($rest) || ($rest === $line)
                || (!empty($mention['path']) && waf_command_before_mention($rest))
                || (isset($mention['check_line']) && !$mention['check_line']($rest))) {
                continue;
            }

            $rest = str_replace("\x02", ' ', $rest);

            if (($mention['words'] === 0) || waf_line_is_sentence($rest, $mention['words'])) {
                $parts[$index] = $rest;
            }
        }

        $read = implode('', $parts);

        if (!isset($mention['alone']) || (preg_match($mention['alone'], $read) === 0)) {
            $value = $read;
        }
    }

    return $value;
}

/**
 * The addresses another service posts a person's words to as a form, each
 * with the file and the function that say whether the post carries that
 * service's proof: its signature, or the key of the flow it starts. A
 * webhook that sends JSON is not here: its raw body is no form field, so the
 * scan never sees it.
 *
 * @return array script name => array(file under the software directory, function)
 */
function waf_signed_form_scripts()
{
    return array(
        'sms_webhook.php' => array('includes/fn/sms_inbox.php', 'pg_sms_webhook_signed'),
        'flow_start.php'  => array('includes/workspace/flow_web_keyed.php', 'ws_flow_web_form_keyed'),
    );
}

/**
 * Whether the form of this request is signed by the service that posts to
 * $script, so its fields are left out of the signature scan: they are what
 * the service's customer wrote, and a refusal counted against the service's
 * own address and banned it.
 *
 * Only a proof that verifies opens this; the script's name, the sender's
 * address or the presence of a header does not. The query string, the
 * cookies and the headers are scanned all the same: the signature says
 * nothing about them. Asked at the init stage alone, where functions.php is
 * loaded; without it, or when the check fails, the form is scanned.
 *
 * @param string $script waf_script_name()
 * @return bool
 */
function waf_form_is_signed($script)
{
    $scripts = waf_signed_form_scripts();

    if (empty($_POST) || !isset($scripts[$script]) || !defined('PG_FUNCTIONS_DIR')) {
        return false;
    }

    list($file, $check) = $scripts[$script];

    try {
        require_once(PG_FUNCTIONS_DIR . '/' . $file);

        return $check() === true;
    } catch (Exception $e) {
        return false;
    } catch (Error $e) {
        return false;
    }
}

/**
 * The save of one common region, one ad or one new ad, when that is what this request is,
 * with the fields that hold its markup.
 *
 * Pure: the script and the form come from the caller.
 *
 * @param string $script waf_script_name()
 * @param array  $post   the posted form
 * @return array|null array(kind: 'common_region', 'ad' or 'ad_region', id of
 *                    the region or the ad, field names), null for any other
 *                    request
 */
function waf_region_save($script, $post)
{
    if (!is_array($post)) {
        return null;
    }

    if ($script === 'save_region_content.php') {
        $kind = (isset($post['region_type']) && ($post['region_type'] === 'cregion')) ? 'common_region' : '';
        $id = isset($post['region_id']) ? $post['region_id'] : null;
        $fields = array('region_content');
    } elseif ($script === 'edit_ad.php') {
        $kind = 'ad';
        $id = isset($post['id']) ? $post['id'] : null;
        $fields = array('content', 'caption');
    } elseif ($script === 'add_ad.php') {
        // No ad yet: the region it is created in is the one that is posted.
        $kind = 'ad_region';
        $id = isset($post['ad_region_id']) ? $post['ad_region_id'] : null;
        $fields = array('content', 'caption');
    } else {
        return null;
    }

    if (($kind === '') || !is_string($id) || !preg_match('/^[1-9]\d{0,9}$/D', $id)) {
        return null;
    }

    return array($kind, (int) $id, $fields);
}

/**
 * Whether the signed-in account holds the grant for the region a save is
 * about: the common region itself, the ad region the ad is in now, or the one
 * a new ad is created in. The same rows the scripts check (get_items_user_can_edit()).
 *
 * Fails closed: no session, no connection or a failed query is no grant.
 *
 * @param string $kind 'common_region', 'ad' or 'ad_region'
 * @param int    $id
 * @return bool
 */
function waf_region_save_granted($kind, $id)
{
    $user_id = isset($_SESSION['sessionuserid']) ? (int) $_SESSION['sessionuserid'] : 0;

    if (($user_id <= 0) || !isset(db::$con) || !db::$con) {
        return false;
    }

    if ($kind === 'common_region') {
        $query = "SELECT user_id FROM users_common_regions_xref WHERE user_id = '" . $user_id . "' AND common_region_id = '" . (int) $id . "' LIMIT 1";
    } elseif ($kind === 'ad') {
        $query = "SELECT users_ad_regions_xref.user_id FROM users_ad_regions_xref INNER JOIN ads ON ads.ad_region_id = users_ad_regions_xref.ad_region_id WHERE users_ad_regions_xref.user_id = '" . $user_id . "' AND ads.id = '" . (int) $id . "' LIMIT 1";
    } elseif ($kind === 'ad_region') {
        $query = "SELECT user_id FROM users_ad_regions_xref WHERE user_id = '" . $user_id . "' AND ad_region_id = '" . (int) $id . "' LIMIT 1";
    } else {
        return false;
    }

    $result = @mysqli_query(db::$con, $query);

    return ($result && (@mysqli_num_rows($result) > 0));
}

/**
 * The posted form as the signature scan reads it.
 *
 * Someone given one common region or one ad region to edit, and nothing else,
 * is not staff (waf_panel_access_from_row()), but the markup of that region
 * is their work as a page is a designer's: an icon, a map or a video embed.
 * On the save of that very region its markup is left out. The form's other
 * fields, the address, the cookies and the headers are scanned as ever.
 *
 * @param string        $script  waf_script_name()
 * @param array         $post    the posted form
 * @param callable|null $granted ($kind, $id) => bool, waf_region_save_granted()
 *                               when null; a test passes its own
 * @return array
 */
function waf_form_scanned($script, $post, $granted = null)
{
    $save = waf_region_save($script, $post);

    if ($save === null) {
        return $post;
    }

    list($kind, $id, $fields) = $save;

    if (($granted === null) ? !waf_region_save_granted($kind, $id) : !call_user_func($granted, $kind, $id)) {
        return $post;
    }

    return array_diff_key($post, array_flip($fields));
}

/**
 * Collect every value worth inspecting, keyed by a human-readable target
 * name so the log entry says WHERE the hit was, not just that there was one.
 */
function waf_collect_targets()
{
    $targets = array();

    $sources = array(
        'ARGS'   => isset($_GET) ? $_GET : array(),
        'BODY'   => (isset($_POST) && !waf_form_is_signed(waf_script_name())) ? waf_form_scanned(waf_script_name(), $_POST) : array(),
        'COOKIE' => isset($_COOKIE) ? $_COOKIE : array(),
    );

    // Each source has its own WAF_MAX_VALUES: under one shared cap, a query
    // string padded with junk parameters used it up and the body and the
    // cookies, where the payload was, were never scanned.
    foreach ($sources as $label => $source) {
        $count = 0;
        waf_flatten($source, $label, $targets, $count);
    }

    // The request line, the user agent and the referrer are scanned whatever
    // the parameter count: they are three values, and leaving them to the cap
    // let a request padded with 250 cookies carry its payload in the path.
    if (!empty($_SERVER['REQUEST_URI'])) {
        $targets['REQUEST_URI'] = (string) $_SERVER['REQUEST_URI'];
    }

    // On IIS the router serves X-Rewrite-URL's address when REQUEST_URI is
    // the running script itself (the ISAPI_Rewrite shape), so the header is
    // scanned as a REQUEST_URI target too. The test mirrors
    // pg_request_uri_rewrite_header_counts() (includes/fn/request_scheme.php),
    // repeated here because waf.php loads no functions.php code.
    $rewrite = isset($_SERVER['HTTP_X_REWRITE_URL']) ? (string) $_SERVER['HTTP_X_REWRITE_URL'] : '';
    $script = isset($_SERVER['SCRIPT_NAME']) ? (string) $_SERVER['SCRIPT_NAME'] : '';

    if (($rewrite !== '') && ($script !== '') && !empty($_SERVER['REQUEST_URI'])
        && (stripos(isset($_SERVER['SERVER_SOFTWARE']) ? (string) $_SERVER['SERVER_SOFTWARE'] : '', 'IIS') !== false)) {
        $path = (string) $_SERVER['REQUEST_URI'];
        $query = strpos($path, '?');

        if ($query !== false) {
            $path = substr($path, 0, $query);
        }

        if (strcasecmp($path, $script) === 0) {
            $targets['REQUEST_URI:X-Rewrite-URL'] = $rewrite;
        }
    }

    if (!empty($_SERVER['HTTP_USER_AGENT'])) {
        $targets['USER_AGENT'] = waf_user_agent_scanned((string) $_SERVER['HTTP_USER_AGENT']);
    }

    if (!empty($_SERVER['HTTP_REFERER'])) {
        $targets['REFERER'] = (string) $_SERVER['HTTP_REFERER'];
    }

    return $targets;
}

/**
 * A user agent as the signature scan reads it: without the language field of
 * its platform comment when that is also a command's name.
 *
 * "(Linux; U; Android 9; id; CPH1923)" is an Indonesian phone and "rm" is
 * Romansh, but between two semicolons they read as a shell command, so every
 * page was refused to that browser. Only a field that is the bare language,
 * inside the parentheses, is left out.
 *
 * @param string $agent
 * @return string
 */
function waf_user_agent_scanned($agent)
{
    $scanned = preg_replace('/(\([^()]*;)\s*(?:id|rm)(?=\s*[;)])/', '$1', (string) $agent);

    return is_string($scanned) ? $scanned : (string) $agent;
}

/**
 * Flatten nested arrays (form[address][city]) into scannable scalars.
 * Depth-limited: a deliberately deep payload must not blow the stack.
 */
function waf_flatten($value, $prefix, &$targets, &$count, $depth = 0)
{
    if ($count >= WAF_MAX_VALUES || $depth > 6) {
        return;
    }

    if (is_array($value)) {
        foreach ($value as $key => $item) {
            if ($count >= WAF_MAX_VALUES) {
                return;
            }

            // Keys are attacker-controlled too, and are a classic blind spot.
            if (is_string($key) && strlen($key) >= WAF_MIN_VALUE_BYTES) {
                $targets[$prefix . ':' . $key . ' (key)'] = $key;
                $count++;
            }

            waf_flatten($item, $prefix . ':' . $key, $targets, $count, $depth + 1);
        }

        return;
    }

    if (is_object($value) || $value === null || is_bool($value)) {
        return;
    }

    $value = (string) $value;

    if (strlen($value) < WAF_MIN_VALUE_BYTES) {
        return;
    }

    $targets[$prefix] = substr($value, 0, WAF_MAX_VALUE_BYTES);
    $count++;
}

/**
 * Run the rule set over the request.
 *
 * Returns array('score' => int, 'hits' => array of hit descriptors).
 *
 * Each value is tested both raw and URL-decoded once, because a payload that
 * arrives percent-encoded in the path is still the same payload. Decoding is
 * capped at one pass: chasing arbitrary nesting is a well-known way to burn
 * CPU on request.
 */
function waf_scan_request()
{
    $result = array('score' => 0, 'hits' => array());

    foreach (waf_collect_targets() as $name => $value) {
        waf_scan_value($name, $value, $result);
    }

    return $result;
}

/**
 * The forms of a value a rule with the key 'entities' reads. A rich text
 * editor writes an ampersand as &amp; and may write a letter as an entity;
 * the semicolon that ends it is no character of the text.
 *
 * A value holding a well-formed entity is replaced by two copies, each entity
 * decoded once:
 * - every entity stands as its character;
 * - only a separator does (an ampersand, a semicolon, a bar, a backtick, a
 *   dollar sign); any other entity keeps its ampersand and name and loses the
 *   closing semicolon alone, so whatever else the value holds is read as it
 *   was sent.
 *
 * An entity for a line feed, one that is not well formed and one that names
 * no character keep their semicolon in both.
 *
 * @param array $values
 * @return array
 */
function waf_entity_copies(array $values)
{
    $copies = array();

    foreach ($values as $value) {
        if (strpos($value, '&') === false) {
            $copies[] = $value;
            continue;
        }

        foreach (array(true, false) as $every) {
            $copy = @preg_replace_callback('/&(?:#[xX][0-9a-fA-F]{1,6}|#[0-9]{1,7}|[a-zA-Z][a-zA-Z0-9]{1,31});/', function ($match) use ($every) {
                $character = html_entity_decode($match[0], ENT_QUOTES | ENT_HTML5, 'UTF-8');

                if (($character === $match[0]) || (strpbrk($character, "\r\n") !== false)) {
                    return $match[0];
                }

                if ($every || (strpbrk($character, '&;|`$') !== false)) {
                    return $character;
                }

                return substr($match[0], 0, -1) . "\x01";
            }, $value);

            $copies[] = is_string($copy) ? $copy : $value;
        }
    }

    return array_values(array_unique($copies));
}

/**
 * Run the rule set over one value and add its hits to $result.
 *
 * $name is the target as waf_collect_targets() names it (BODY:message,
 * ARGS:q, REQUEST_URI); its prefix decides which scoped rules apply. A rule's
 * 'unless' pattern, when it matches the whole value, lets that rule pass the
 * value by; its 'entities' key has it read waf_entity_copies() of the value. In a form field a rule reads past the honest mentions of
 * waf_honest_mentions(), but only while nothing else in the value is refused
 * or suspected: beside another sign each mention counts in full.
 *
 * @param string $name   target name
 * @param string $value  the value
 * @param array  $result array('score' => int, 'hits' => array), added to
 */
function waf_scan_value($name, $value, array &$result)
{
    $value = (string) $value;
    $variants = array($value);
    $decoded = rawurldecode($value);

    if ($decoded !== $value) {
        $variants[] = $decoded;
    }

    // Target prefix (ARGS / BODY / COOKIE / REQUEST_URI / ...) so rules
    // can be scoped to where their pattern is unambiguous.
    $prefix = (string) $name;
    $colon = strpos($prefix, ':');

    if ($colon !== false) {
        $prefix = substr($prefix, 0, $colon);
    }

    // A field's name is no message.
    $form_text = ($prefix === 'BODY') && (substr((string) $name, -6) !== ' (key)');
    $hits = array();
    $honest = true;

    if (!isset($result['mentions_left'])) {
        $result['mentions_left'] = WAF_MAX_MENTIONS;
    }

    foreach (waf_rules() as $rule) {
        if (isset($rule['targets'])
            && !in_array($prefix, $rule['targets'], true)
        ) {
            continue;
        }

        if (!empty($rule['entities'])) {
            $entity_variants = isset($entity_variants) ? $entity_variants : waf_entity_copies($variants);
            $read_variants = $entity_variants;
        } else {
            $read_variants = $variants;
        }

        foreach ($read_variants as $variant) {
            if (isset($rule['unless']) && (@preg_match($rule['unless'], $variant) === 1)) {
                continue;
            }

            $matched = @preg_match($rule['re'], $variant, $m);

            // A PCRE failure (backtrack limit, bad UTF-8) returns false.
            // Treat it as "no match": a firewall that 403s because its
            // own regex engine gave up is a firewall that takes the site
            // down under load.
            if ($matched !== 1) {
                continue;
            }

            // Every form of the value has to read as honest, not only the
            // one that matched first.
            foreach ($honest ? $read_variants : array() as $read) {
                $left = $form_text ? waf_read_past($rule['id'], $read, $decoded !== $value, $result['mentions_left']) : $read;

                if (@preg_match($rule['re'], $left) !== 0) {
                    $honest = false;
                    break;
                }
            }

            $hits[] = array(
                'id'      => $rule['id'],
                'cat'     => $rule['cat'],
                'score'   => $rule['score'],
                'target'  => $name,
                'matched' => isset($m[0]) ? substr($m[0], 0, 200) : '',
            );

            // One hit per rule per value: a repeated pattern in a long
            // string should not inflate the score.
            break;
        }
    }

    if ($honest) {
        return;
    }

    foreach ($hits as $hit) {
        // An ambiguous rule corroborates another one, never itself: its
        // score counts once a request. A search word is read again in the
        // request line and the referrer, and a site's cookies repeat
        // their format, so one weak signal added up to a refusal.
        if (($hit['score'] > WAF_THRESHOLD_HIGH) || !in_array($hit['id'], array_column($result['hits'], 'id'), true)) {
            $result['score'] += $hit['score'];
        }

        $result['hits'][] = $hit;
    }
}


/* ─────────────────────────────────────────────────────────────────────────
   RATE LIMITING
   ───────────────────────────────────────────────────────────────────────── */

/**
 * Scripts where automated abuse is expensive: credential stuffing, card
 * testing, form spam, coupon brute-forcing, cart, sales quote and public
 * invoice link guessing, privacy request spam, privacy download link
 * guessing, reorder link guessing, survey answer link guessing, queue
 * number spam and number link guessing, and the guessing of an application
 * programme's juror and correction links, of a Workspace share or approval
 * link, of an accounting pack's download link and of the signed links that
 * confirm an address, renew a subscription's card, open an order's proof or its
 * withdrawal, or bring a shopper back from a payment.
 */
function waf_sensitive_scripts()
{
    return array(
        'index.php', 'membership_entrance.php', 'registration_entrance.php',
        'affiliate_entrance.php', 'custom_form.php', 'submit_form.php',
        'cart_action.php', 'add_to_cart.php', 'submit_order.php',
        'get_express_order.php', 'forgot_password.php', 'reset_password.php',
        'email_a_friend.php', 'add_comment.php', 'api.php',
        'cancel_order.php', 'retrieve_order.php', 'order_history_retrieve_order.php',
        'cart_quote.php', 'erp_quote.php', 'erp_invoice.php',
        'privacy_request.php', 'privacy_download.php', 'reorder.php',
        'feedback.php', 'queue.php', 'application_juror.php', 'application_fix.php',
        'volunteer.php', 'volunteer_check_in.php', 'volunteer_certificate.php',
        'workspace_share.php', 'launch_summary.php', 'support_request.php',
        'workspace_approval.php', 'erp_accountant_download.php',
        'subscription_card.php', 'confirm_subscription.php', 'confirm_email_address.php', 'confirm_membership.php',
        'confirm_sign_up.php', 'confirm_account_address.php',
        'proof.php', 'withdraw.php', 'payment_return.php',
        'open_paid_form.php',
    );
}

/**
 * The screens a protected page or file sends a visitor to sign in on, and
 * back from (get_file.php, get_page.php: ?send_to=). A GET of one of them
 * draws a form and does nothing else; what the form sends is a POST.
 */
function waf_sign_in_screens()
{
    return array('index.php', 'registration_entrance.php', 'membership_entrance.php');
}

/**
 * Is this a browser fetching one of a page's sub-resources - an image, a
 * style sheet, a script, a font, a media file - rather than opening a
 * document?
 *
 * Read from Sec-Fetch-Dest, which a browser sends with each request to an
 * https (or localhost) origin and keeps across a redirect: it names what the
 * page asked for, and only the browser writes it. Without the header (a site
 * served over plain http, Safari before 16.4) the first media type of Accept
 * stands in: an image, style, font or media fetch asks for its own kind
 * first, a page opening asks for text/html. A wildcard Accept alone (a script
 * tag, a font or a media element in Chrome and Safari, a command-line client)
 * is not taken for a sub-resource: this is asked in order to spare a visitor
 * a redirect or a count, so in doubt the request is treated as the visitor's
 * own.
 *
 * A frame, embed or object is not a sub-resource here: it draws a document,
 * so a sign-in screen in its place is something the visitor can use. Neither
 * is a fetch() or XMLHttpRequest ('empty'): the page's script reads the
 * answer and may act on it.
 *
 * @param string $method the request method
 * @param string $dest   the Sec-Fetch-Dest header, '' when absent
 * @param string $accept the Accept header, '' when absent
 * @return bool
 */
function waf_fetch_is_subresource($method, $dest, $accept)
{
    $method = strtoupper(trim((string) $method));

    // A browser never posts an image: a POST is always the visitor's own.
    if ($method !== 'GET' && $method !== 'HEAD') {
        return false;
    }

    $dest = strtolower(trim((string) $dest));

    if ($dest !== '') {
        return in_array($dest, array(
            'image', 'style', 'script', 'font', 'audio', 'video', 'track',
            'manifest', 'audioworklet', 'paintworklet', 'serviceworker',
            'sharedworker', 'worker', 'xslt',
        ), true);
    }

    $accept = strtolower(trim((string) $accept));

    if ($accept === '') {
        return false;
    }

    // The first media range, without its parameters.
    $ranges = preg_split('/[,;]/', $accept, 2);
    $first = trim($ranges[0]);

    foreach (array('image/', 'text/css', 'video/', 'audio/', 'font/', 'application/font-') as $kind) {
        if (strpos($first, $kind) === 0) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a request is counted on the sign-in, forms and checkout allowance
 * (waf_handle_rate_sensitive()) and held to the ceiling on open requests
 * (waf_handle_inflight()).
 *
 * Every POST is; so is a GET of a sensitive script - a sign-in form being
 * drawn, a password reset link, a cart action - except a page's sub-resource
 * fetch landing on a sign-in screen. That is where a protected file sends a
 * visitor who is not signed in, and an <img> or <link> follows the redirect
 * like anything else: the browser is handed a sign-in form where it expected
 * pixels, drops it, and this counter has one more call on the visitor's
 * address. A page with forty such images spent the whole allowance in one
 * second, and the refusals that followed banned the visitor who opened it.
 * get_file.php no longer sends a sub-resource fetch there; this keeps the
 * count honest for any other redirect that does. Leaving these out gives an
 * attacker nothing: a GET of a sign-in screen draws a form and does nothing
 * else, what the form sends is a POST and always counts, and the global
 * limit still applies.
 *
 * @param string $method the request method
 * @param string $script the running script's file name (waf_script_name())
 * @param string $dest   the Sec-Fetch-Dest header, '' when absent
 * @param string $accept the Accept header, '' when absent
 * @param array  $query  the query string's values ($_GET)
 * @return bool
 */
function waf_sensitive_request_counts($method, $script, $dest, $accept, array $query = array())
{
    // The site's own beacons are counted on a bucket of their own
    // (waf_handle_rate_beacon()), and so is a queue number's status read
    // (waf_handle_rate_queue_status()).
    if (in_array($script, waf_beacon_scripts(), true) || waf_queue_status_read($method, $script, $query)) {
        return false;
    }

    // So are the calls for the values of a kept page's forms
    // (waf_handle_rate_form_values()): one at the first touch of a form.
    if ($script === 'form_values.php') {
        return false;
    }

    // The address suggestions an address form asks for while the shopper types
    // have a limit of their own (pg_addr_throttled(), 60 a minute) behind the
    // session's form token. On this allowance they spent the 30 a minute the
    // order is then sent with.
    if ($script === 'address_suggest.php') {
        return false;
    }

    if (strtoupper((string) $method) === 'POST') {
        return true;
    }

    if (!in_array($script, waf_sensitive_scripts(), true)) {
        return false;
    }

    if (in_array($script, waf_sign_in_screens(), true)
        && waf_fetch_is_subresource($method, $dest, $accept)
    ) {
        return false;
    }

    return true;
}

/**
 * The scripts a site page posts to without the visitor asking for anything:
 * page_view.php (the view of a page served from the page cache, the page
 * speed figures, site search and experiment clicks) and consent_answer.php
 * (the cookie notice's answer, sent as a beacon).
 *
 * Every page sends one or two of these, so on the sensitive allowance (30 a
 * minute) and the cap on open requests a shared address spent both by
 * reading pages, and was then refused the sign-in it came for. They answer
 * with nothing worth guessing at: page_view.php counts only what the site
 * signed, consent_answer.php has its own hourly write limit. They are held
 * to waf_handle_rate_beacon() instead; the global limit still counts them.
 *
 * @return string[] script file names, as waf_script_name() gives them
 */
function waf_beacon_scripts()
{
    return array('page_view.php', 'consent_answer.php');
}

/**
 * What the beacon bucket does with a request, given the count this request
 * brought the subject's minute to.
 *
 * 'pass' within the limit (and when the counter is unavailable: fail open),
 * 'log' for the first request over it, 'drop' for the rest of the minute: one
 * log row a minute per address, however many beacons a page keeps sending.
 *
 * @param int $hits  the window's count including this request, 0 when unknown
 * @param int $limit requests allowed in the window, 0 for no limit
 * @return string pass, log or drop
 */
function waf_beacon_bucket_answer($hits, $limit)
{
    $hits = (int) $hits;
    $limit = (int) $limit;

    if ($limit <= 0 || $hits <= $limit) {
        return 'pass';
    }

    return ($hits === $limit + 1) ? 'log' : 'drop';
}

/**
 * Is this the walk-in queue's status read: the GET that only reads where a
 * number stands, queue.php?n=<id>&t=<token>&read=1?
 *
 * The person's page sends it every 15 seconds while it is shown, so people
 * waiting on one shared address (venue Wi-Fi, carrier NAT) spent the 30 a
 * minute sensitive allowance together: about eight open pages and the rest
 * were refused. The read finds one row by its primary key and compares the
 * token's hash, writes nothing and starts no session (queue.php), so it is
 * held to waf_handle_rate_queue_status() instead. Opening the page, taking
 * a number and every POST ("Leave the queue") stay sensitive. The lobby
 * screen's read, queue_lobby.php?place=<id>&k=<token>&read=1, is the same
 * kind of read (one place's calls, every few seconds) and shares the bucket.
 *
 * @param string $method the request method
 * @param string $script the running script's file name (waf_script_name())
 * @param array  $query  the query string's values ($_GET)
 * @return bool
 */
function waf_queue_status_read($method, $script, array $query)
{
    $names = array('queue.php' => 'n', 'queue_lobby.php' => 'place');

    if (!isset($names[$script]) || !in_array(strtoupper((string) $method), array('GET', 'HEAD'), true)) {
        return false;
    }

    $id = $names[$script];

    return isset($query[$id], $query['read']) && is_scalar($query[$id]) && is_scalar($query['read'])
        && ((string) $query['read'] !== '') && ((string) $query['read'] !== '0');
}

function waf_is_sensitive_request()
{
    return waf_sensitive_request_counts(
        isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '',
        waf_script_name(),
        isset($_SERVER['HTTP_SEC_FETCH_DEST']) ? $_SERVER['HTTP_SEC_FETCH_DEST'] : '',
        isset($_SERVER['HTTP_ACCEPT']) ? $_SERVER['HTTP_ACCEPT'] : '',
        $_GET
    );
}

function waf_script_name()
{
    static $script = null;

    if ($script !== null) {
        return $script;
    }

    $script = '';

    if (!empty($_SERVER['SCRIPT_NAME'])) {
        $script = waf_script_name_from(
            $_SERVER['SCRIPT_NAME'],
            isset($_SERVER['SCRIPT_FILENAME']) ? $_SERVER['SCRIPT_FILENAME'] : '',
            dirname(__FILE__)
        );
    }

    return $script;
}

/**
 * The file name of the script a request runs, for the checks that go by it
 * (waf_sensitive_scripts(), waf_sign_in_screens(), waf_is_health_request()).
 *
 * The web root's index.php is not the panel's: it holds one line, a require
 * of router.php, and runs when the server's directory index answers "/",
 * which the rewrite rules leave alone because the root is a directory. By
 * its name alone it was the panel sign-in, so every home page view counted
 * on the sign-in, forms and checkout allowance and the ceiling on open
 * requests. An index.php outside the software directory answers as
 * router.php, which is what it runs.
 *
 * @param string $script_name     SCRIPT_NAME
 * @param string $script_filename SCRIPT_FILENAME, '' when unknown
 * @param string $software_dir    the directory waf.php sits in
 * @return string
 */
function waf_script_name_from($script_name, $script_filename, $software_dir)
{
    // Lower case: a server whose file system ignores case (IIS, macOS) runs
    // reset_password.php for /Reset_Password.php, and the lists this name is
    // matched against are lower case, so a request spelt in another case
    // skipped the sensitive allowance and the ceiling on open requests.
    $script = strtolower(basename((string) $script_name));

    if ($script !== 'index.php' || (string) $script_filename === '') {
        return $script;
    }

    // Separators first: dirname() knows only the running system's.
    $dir  = waf_script_dir(dirname(str_replace('\\', '/', (string) $script_filename)));
    $home = waf_script_dir((string) $software_dir);

    if ($dir === '' || $home === '') {
        return $script;
    }

    // Windows paths compare without case.
    $windows = (DIRECTORY_SEPARATOR === '\\') || preg_match('/^[A-Za-z]:\//', $dir);
    $same = $windows ? (strcasecmp($dir, $home) === 0) : ($dir === $home);

    return $same ? $script : 'router.php';
}

/**
 * A directory path in one spelling: resolved when it exists, forward
 * slashes, no trailing slash.
 *
 * @param string $path
 * @return string
 */
function waf_script_dir($path)
{
    $path = (string) $path;

    if ($path === '') {
        return '';
    }

    $real = @realpath($path);

    if (is_string($real) && $real !== '') {
        $path = $real;
    }

    $path = rtrim(str_replace('\\', '/', $path), '/');

    // The file system root is a directory too (a chroot whose web root is /).
    return ($path === '') ? '/' : $path;
}

/**
 * Bucket key for the fixed-window counters.
 *
 * The subject is whatever is being counted: an address for the request
 * limits, an account name for the sign-in limit. Hashing it keeps the key
 * inside the column's 64 characters whatever the subject's length or
 * character set, and keeps the account name itself out of the table.
 */
function waf_rate_key($subject, $scope)
{
    return substr(sha1($subject . '|' . $scope), 0, 40) . '|' . $scope;
}

/**
 * Current hit count for the window in progress, without counting this call.
 *
 * Returns 0 when the row is missing, belongs to an earlier window, or the
 * table is unavailable, so a caller that gates on it fails open.
 */
function waf_rate_hits($subject, $scope, $window_seconds)
{
    $state = waf_rate_state($subject, $scope, $window_seconds);

    return $state['hits'];
}

/**
 * The counter's row for the window in progress: how many hits, and when the
 * window it belongs to started.
 *
 * The window start is what tells a caller when the count clears, which is the
 * one thing a screen showing a lockout has to be able to say. Returns zeros
 * when the row is missing, belongs to an earlier window, or the table is
 * unavailable, so a caller that gates on it fails open.
 */
function waf_rate_state($subject, $scope, $window_seconds)
{
    $empty = array('hits' => 0, 'window_start' => 0);

    if ($window_seconds <= 0) {
        return $empty;
    }

    $now          = time();
    $window_start = $now - ($now % $window_seconds);

    $result = @mysqli_query(
        db::$con,
        "SELECT hits, window_start FROM waf_rate
         WHERE bucket_key = '" . waf_escape(waf_rate_key($subject, $scope)) . "'
           AND window_start >= " . $window_start . "
         LIMIT 1"
    );

    if (!$result || !@mysqli_num_rows($result)) {
        return $empty;
    }

    $row = @mysqli_fetch_assoc($result);

    return array(
        'hits'         => (int) $row['hits'],
        'window_start' => (int) $row['window_start']);
}

/**
 * Count one event and return the new total for the window in progress.
 *
 * Implemented as a single INSERT ... ON DUPLICATE KEY UPDATE so it is atomic
 * without a transaction or a table lock - two concurrent requests with the
 * same subject cannot both read "1" and both write "2".
 */
function waf_rate_record($subject, $scope, $window_seconds)
{
    if ($window_seconds <= 0) {
        return 0;
    }

    $now          = time();
    $window_start = $now - ($now % $window_seconds);
    $key          = waf_escape(waf_rate_key($subject, $scope));

    // LAST_INSERT_ID(expr) hands the value the update wrote back to this
    // connection, so the count returned is this statement's own. A second
    // SELECT read the row as it stood a moment later: with two refusals of
    // one subject arriving together both read 2, and a caller asking "was
    // this the first of the minute" (waf_register_offence()) saw neither as
    // the first.
    $query = "INSERT INTO waf_rate (bucket_key, hits, window_start)
              VALUES ('" . $key . "', 1, " . $window_start . ")
              ON DUPLICATE KEY UPDATE
                  hits = LAST_INSERT_ID(IF(window_start < " . $window_start . ", 1, hits + 1)),
                  window_start = " . $window_start;

    if (!@mysqli_query(db::$con, $query)) {
        // Table missing or unavailable - fail open.
        return 0;
    }

    // The update path carries its value here; the table has no auto-increment
    // column, so nothing else sets it. The plain insert wrote 1 and touched
    // one row; two rows is the update, read above.
    $written = (int) @mysqli_insert_id(db::$con);

    if ($written > 0) {
        return $written;
    }

    if (@mysqli_affected_rows(db::$con) === 1) {
        return 1;
    }

    return waf_rate_hits($subject, $scope, $window_seconds);
}

/**
 * Forget a subject's counter.
 *
 * Used when a sign-in succeeds, so that a few mistyped passwords do not
 * follow the account around for the rest of the window.
 */
function waf_rate_clear($subject, $scope)
{
    @mysqli_query(
        db::$con,
        "DELETE FROM waf_rate WHERE bucket_key = '" . waf_escape(waf_rate_key($subject, $scope)) . "'"
    );
}

/**
 * Start a hold on a subject now: a lockout that lasts its full length from
 * this moment.
 *
 * A counter window starts on the clock (now - now % length), so a lockout
 * kept as one ended at the next boundary: an hour's lock opened at 10:59
 * ended at 11:00. The hold's row records the moment it opened instead; a
 * later hold on the same subject starts it again.
 */
function waf_rate_hold($subject, $scope)
{
    $now = time();

    @mysqli_query(
        db::$con,
        "INSERT INTO waf_rate (bucket_key, hits, window_start)
         VALUES ('" . waf_escape(waf_rate_key($subject, $scope)) . "', 1, " . $now . ")
         ON DUPLICATE KEY UPDATE hits = 1, window_start = " . $now
    );
}

/**
 * Whether a hold opened at $start still holds at $now for $seconds. Pure.
 *
 * @param int $start   the hold's window_start (0 when there is none)
 * @param int $now
 * @param int $seconds the hold's length
 * @return bool
 */
function waf_rate_hold_active($start, $now, $seconds)
{
    $start   = (int) $start;
    $seconds = (int) $seconds;

    return ($start > 0) && ($seconds > 0) && ($start + $seconds > (int) $now);
}

/**
 * A hold's row while it holds: hits 1 and the moment it opened, or zeros.
 * A row written as a clock-aligned window by an earlier version reads from
 * its window start, so it ends no later than it did. Fails open.
 */
function waf_rate_hold_state($subject, $scope, $seconds)
{
    $empty = array('hits' => 0, 'window_start' => 0);

    $result = @mysqli_query(
        db::$con,
        "SELECT hits, window_start FROM waf_rate
         WHERE bucket_key = '" . waf_escape(waf_rate_key($subject, $scope)) . "'
         LIMIT 1"
    );

    if (!$result || !@mysqli_num_rows($result)) {
        return $empty;
    }

    $row = @mysqli_fetch_assoc($result);

    if (!$row || ((int) $row['hits'] < 1) || !waf_rate_hold_active($row['window_start'], time(), $seconds)) {
        return $empty;
    }

    return array('hits' => (int) $row['hits'], 'window_start' => (int) $row['window_start']);
}

/**
 * Fixed-window counter, one row per subject per scope.
 *
 * Counting and testing happen together here: every call is an event. Callers
 * that need to test without counting use waf_rate_hits().
 *
 * Returns true when the caller is over the limit.
 */
function waf_rate_exceeded($ip, $scope, $limit, $window_seconds)
{
    if ($limit <= 0) {
        return false;
    }

    return (waf_rate_record($ip, $scope, $window_seconds) > $limit);
}

/**
 * How long a rate bucket is kept.
 *
 * The buckets are shared: the firewall counts requests in them by the minute,
 * and the sign-in throttle keeps its failure counts there, over a window of up
 * to a day, and its lockouts, which an operator may set as high as a month.
 * Deleting everything on the firewall's own hour would quietly release those
 * lockouts early and never let a day-long window fill, so retention is
 * whichever is longest. The settings are read here rather than through
 * includes/fn/auth.php, which the router stage - the one that usually sweeps -
 * has not loaded; on a database without the columns waf_setting() gives the
 * defaults.
 */
function waf_rate_retention()
{
    return waf_rate_retention_seconds(
        waf_setting('login_throttle_lockout', 60),
        waf_setting('login_throttle_minutes', 15)
    );
}

/**
 * The shared retention in seconds for the sign-in throttle's lockout and
 * failure window in minutes, clamped as pg_login_throttle_limits() clamps
 * them: at least the firewall's hour.
 *
 * @param int $lockout_minutes login_throttle_lockout
 * @param int $window_minutes  login_throttle_minutes
 * @return int
 */
function waf_rate_retention_seconds($lockout_minutes, $window_minutes)
{
    return max(
        3600,
        max(1, min(43200, (int) $lockout_minutes)) * 60,
        max(1, min(1440, (int) $window_minutes)) * 60
    );
}

/**
 * Drop rate buckets whose window has long passed.
 *
 * Separate from waf_sweep() because it has a second caller. waf_sweep() runs
 * only while the firewall is switched on, and the sign-in throttle writes to
 * this table whether it is or not - so with the firewall off and the throttle
 * on, this was the one table with a writer and no cleaner.
 */
function waf_rate_sweep()
{
    foreach (waf_rate_sweep_queries(time(), waf_rate_retention()) as $query) {
        @mysqli_query(db::$con, $query);
    }
}

/**
 * Scopes whose window is longer than the shared retention, with that window
 * in seconds. A bucket's row records when its window started, so a day-long
 * window swept on the firewall's hour would be forgotten 23 hours early and
 * the limit would never be reached. 'cfr' is the custom form's per-address
 * limit (pg_cf_throttle_subjects()); 'eaf' is E-mail a Friend's daily limit
 * per visitor address (email_a_friend.php); 'epo' and 'epn' are the daily
 * limits of the e-mail preferences page's address confirmation mail, per old
 * and per new address (pg_eap_mail_allowed()); 'shipmail' is the guest
 * parcel lookup's daily failed-lookup count per e-mail address
 * (pg_shipment_lookup_email_failed()); 'dts' is a Data table token spent
 * on a row whose elapsed time it measured (pg_data_rows_token_spend());
 * 'memlink' is the membership link form's daily count per account
 * (pg_membership_link()); 'mactmail' is the daily count of activation e-mails
 * per contact (pg_membership_activation_send()).
 *
 * @return array scope => seconds
 */
function waf_rate_long_scopes()
{
    return array('cfr' => 86400, 'eaf' => 86400, 'epo' => 86400, 'epn' => 86400, 'shipmail' => 86400, 'dts' => 86400, 'memlink' => 86400, 'mactmail' => 86400);
}

/**
 * The DELETE statements waf_rate_sweep() runs: one for every bucket on the
 * shared retention, and one per long scope that outlives it. Pure, so the
 * scope rule can be tested without a database.
 *
 * @param int $now
 * @param int $retention Seconds, from waf_rate_retention()
 * @return string[]
 */
function waf_rate_sweep_queries($now, $retention)
{
    $now       = (int) $now;
    $retention = (int) $retention;
    $kept      = array();
    $queries   = array();

    foreach (waf_rate_long_scopes() as $scope => $seconds) {
        if ((int) $seconds > $retention) {
            $kept[$scope] = (int) $seconds;
        }
    }

    $short = "DELETE FROM waf_rate WHERE window_start < " . ($now - $retention);

    // The key ends in '|' and its scope (waf_rate_key()); scopes are fixed
    // words of this code, so nothing in them needs escaping for LIKE.
    foreach ($kept as $scope => $seconds) {
        $short .= " AND bucket_key NOT LIKE '%|" . $scope . "'";
    }

    $queries[] = $short . " LIMIT 5000";

    foreach ($kept as $scope => $seconds) {
        $queries[] = "DELETE FROM waf_rate WHERE window_start < " . ($now - $seconds)
            . " AND bucket_key LIKE '%|" . $scope . "' LIMIT 5000";
    }

    return $queries;
}


/* ─────────────────────────────────────────────────────────────────────────
   CONCURRENCY CEILING
   ───────────────────────────────────────────────────────────────────────── */

/**
 * How many requests one subject may have open at once on a sensitive script.
 *
 * The rate limits count requests per minute and are tuned for cheap ones. The
 * scarce resource on a sensitive script is not requests but connection
 * seconds: a sign-in or a password reset holds its database connection while
 * it waits on SMTP or a payment gateway, and twenty such requests a minute
 * that each take thirty seconds are ten connections held open - inside every
 * per-minute allowance, and enough to fill a small max_user_connections. This
 * ceiling is on what is open now, not on what arrived this minute.
 *
 * 0 switches it off.
 */
function waf_inflight_limit()
{
    return max(0, (int) waf_setting('waf_inflight_limit', 3));
}

/**
 * How long an open slot is believed, in seconds.
 *
 * A request that was killed hard - an out-of-memory abort, a worker recycled
 * by the server - never runs its shutdown function and never gives its slot
 * back. Rather than lock its sender out until an operator notices, a slot
 * older than this is treated as dead. Sized past the longest a sensitive
 * request should legitimately take while holding a connection.
 */
function waf_inflight_ttl()
{
    return 120;
}

function waf_inflight_file($subject)
{
    return dirname(__FILE__) . '/data/temp/waf_inflight_' . sha1($subject) . '.txt';
}

/**
 * Take a slot for this request, or report that none is free.
 *
 * The slot file holds one line per open request: a token and the second it
 * started. The file stays locked for the whole read-decide-write, so two
 * simultaneous requests cannot both see the last free slot and both take it.
 * A token rather than the process id names the slot: process ids repeat, and
 * getmypid() is on some hosts' disable_functions list.
 *
 * With $observe the slot is taken even when none is free. That is Monitor
 * mode: the request goes through anyway, and counting it is what lets the log
 * show what blocking would have refused rather than only the first refusal.
 *
 * Returns true when the request may proceed. Every failure of the mechanism
 * itself - no temp directory, no lock, a full disk - also returns true: a
 * limiter that can turn visitors away because of its own bookkeeping would be
 * worse than none.
 */
function waf_inflight_acquire($subject, $limit, $observe = false)
{
    $file = waf_inflight_file($subject);
    $dir  = dirname($file);

    if (!@is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return true;
    }

    $handle = @fopen($file, 'c+');

    if (!$handle) {
        return true;
    }

    if (!@flock($handle, LOCK_EX)) {
        @fclose($handle);
        return true;
    }

    $now  = time();
    $live = array();

    foreach (explode("\n", (string) @stream_get_contents($handle)) as $line) {
        $parts = explode(' ', trim($line));

        if (count($parts) === 2 && ((int) $parts[1] + waf_inflight_ttl()) > $now) {
            $live[] = $parts[0] . ' ' . (int) $parts[1];
        }
    }

    $granted = (count($live) < $limit);

    if ($granted || $observe) {
        $token  = str_replace('.', '', uniqid('', true)) . mt_rand(1000, 9999);
        $live[] = $token . ' ' . $now;

        register_shutdown_function('waf_inflight_release', $subject, $token);
    }

    // Rewritten even when refused: the dead slots dropped above are then gone
    // for good instead of being re-read on every request until the sweep.
    @ftruncate($handle, 0);
    @rewind($handle);
    @fwrite($handle, $live ? (implode("\n", $live) . "\n") : '');
    @fflush($handle);
    @flock($handle, LOCK_UN);
    @fclose($handle);

    return $granted;
}

/**
 * Give the slot back.
 *
 * Runs at shutdown, after the response has gone out, and also after a fatal
 * error or an exit() from waf_deny(): PHP still runs shutdown functions then,
 * which is what makes a leaked slot the exception rather than the rule.
 */
function waf_inflight_release($subject, $token)
{
    $handle = @fopen(waf_inflight_file($subject), 'c+');

    if (!$handle) {
        return;
    }

    if (!@flock($handle, LOCK_EX)) {
        @fclose($handle);
        return;
    }

    $keep = array();

    foreach (explode("\n", (string) @stream_get_contents($handle)) as $line) {
        $line = trim($line);

        if ($line !== '' && strpos($line, $token . ' ') !== 0) {
            $keep[] = $line;
        }
    }

    @ftruncate($handle, 0);
    @rewind($handle);
    @fwrite($handle, $keep ? (implode("\n", $keep) . "\n") : '');
    @fflush($handle);
    @flock($handle, LOCK_UN);
    @fclose($handle);
}

/**
 * Remove slot files nobody has written to for a while.
 *
 * Every acquire and release rewrites its file, so a file untouched for ten
 * minutes holds no live slot: whatever is still in it is long past the TTL.
 * Sampled from waf_sweep(), like the other housekeeping.
 */
function waf_inflight_sweep()
{
    if (!function_exists('glob')) {
        return;
    }

    $files = @glob(dirname(__FILE__) . '/data/temp/waf_inflight_*.txt');

    if (!$files) {
        return;
    }

    $cutoff = time() - 600;

    foreach ($files as $file) {
        $mtime = @filemtime($file);

        if ($mtime && $mtime < $cutoff) {
            @unlink($file);
        }
    }
}


/* ─────────────────────────────────────────────────────────────────────────
   PLAIN-TEXT BLOCK LOG
   ───────────────────────────────────────────────────────────────────────── */

/**
 * One line per refusal, in a file fail2ban can follow.
 *
 * The firewall's own log lives in the database, which is the right place for
 * a screen and the wrong place for a host-level tool: fail2ban reads files,
 * and what it can do with one - put the address into iptables - is the one
 * thing this firewall cannot do for itself. A refused request still costs a
 * PHP worker; a packet the kernel drops costs nothing. On a VPS this file is
 * the bridge between the two.
 *
 * One event per line, local time, so fail2ban's default date parser reads it
 * without configuration:
 *
 *   2026-09-16 12:34:56 pinegrap-firewall DENY ip=203.0.113.9 status=429 rule=rate-sensitive ref=9BB256844399
 *   2026-09-16 12:35:10 pinegrap-firewall BAN ip=203.0.113.9 minutes=240 subject=203.0.113.9 rule=auto-ban
 *
 * ip= is always the visitor's own address, never a range, because that is
 * what a jail's <HOST> can match; a range ban names its range in subject=.
 * The pre-database shield writes DENY lines of the same shape from
 * includes/db_guard.php, which cannot call this function.
 *
 * Rotated once past five megabytes, one previous copy kept. A log that can
 * grow without bound is the disk-quota outage that the firewall log's own
 * row cap exists to prevent.
 */
function waf_text_log_file()
{
    return dirname(__FILE__) . '/data/firewall.log';
}

function waf_text_log_enabled()
{
    return ((int) waf_setting('waf_text_log', 1) === 1);
}

function waf_text_log($event, $ip, $fields)
{
    if (!waf_text_log_enabled()) {
        return;
    }

    $file = waf_text_log_file();
    $size = @filesize($file);

    if ($size !== false && $size > 5242880) {
        @unlink($file . '.1');
        @rename($file, $file . '.1');
    }

    $line = date('Y-m-d H:i:s') . ' pinegrap-firewall ' . $event . ' ip=' . $ip;

    foreach ($fields as $key => $value) {
        // Each value is one token and the line stays one line.
        $line .= ' ' . $key . '=' . preg_replace('/\s+/', '_', (string) $value);
    }

    // Every line names the path it refused or banned on: a rule name alone
    // cannot tell a probe for /wp-login.php from a page full of images.
    $line .= ' ' . 'path=' . waf_text_log_path();

    @file_put_contents($file, $line . "\n", FILE_APPEND | LOCK_EX);
}

/**
 * The path= value of a firewall.log line: the request path without its
 * query (which may carry a token), as one token; '-' outside a request.
 * includes/db_guard.php writes the same value for the shield's line
 * (pg_ban_shield_text_log_path()).
 *
 * @return string
 */
function waf_text_log_path()
{
    $path = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';

    $question = strpos($path, '?');

    if ($question !== false) {
        $path = substr($path, 0, $question);
    }

    $path = preg_replace('/\s+/', '_', substr($path, 0, 200));

    return ($path === '') ? '-' : $path;
}

/**
 * The query parameters whose values are credentials, as lower-case whole
 * names: the ones every script reads as a secret, plus the short names a
 * given script reads as one (a token, a signature, an OAuth code) that are
 * plain input elsewhere, such as the tracking code t on a site page.
 *
 * @param string $script the running script's file name (waf_script_name())
 * @return array
 */
function waf_credential_params($script)
{
    $names = array('key', 'token', 'secret', 'signature', 'sig', 'password', 'access_token', 'refresh_token', 'id_token', 'api_key', 'client_secret');

    $by_script = array(
        'router.php'                => array('k'),
        'get_set_password.php'      => array('k'),
        'subscription_card.php'     => array('k'),
        'confirm_subscription.php'  => array('s'),
        'confirm_email_address.php' => array('s'),
        'open_paid_form.php'        => array('s'),
        'privacy_request.php'       => array('s'),
        'privacy_download.php'      => array('s', 'n'),
        'reorder.php'               => array('s'),
        'feed.php'                  => array('f'),
        'queue_kiosk.php'           => array('k'),
        'queue_lobby.php'           => array('k'),
        'connect.php'               => array('code', 'state'),
        'get_oauth_token.php'       => array('code', 'state'),
        'certificate.php'           => array('code'),
        'volunteer_certificate.php' => array('code'),
        'application_fix.php'       => array('t'),
        'application_juror.php'     => array('t'),
        'booking_manage.php'        => array('t'),
        'cart_quote.php'            => array('t'),
        'confirm_membership.php'    => array('t'),
        'confirm_sign_up.php'       => array('t'),
        'confirm_account_address.php' => array('t'),
        'erp_accountant_download.php' => array('t'),
        'erp_invoice.php'           => array('t'),
        'erp_quote.php'             => array('t'),
        'feedback.php'              => array('t'),
        'launch_summary.php'        => array('t'),
        'mail_webhook.php'          => array('t'),
        'queue.php'                 => array('t'),
        'support_request.php'       => array('t'),
        'tickets.php'               => array('t'),
        'volunteer.php'             => array('t'),
        'workspace_approval.php'    => array('t'),
        'workspace_share.php'       => array('t'),
    );

    $script = strtolower((string) $script);

    return isset($by_script[$script]) ? array_merge($names, $by_script[$script]) : $names;
}

/**
 * A request address as the firewall log stores and shows it: the path and
 * every parameter name stay, the value of a credential parameter
 * (waf_credential_params()) becomes '*'. Names are compared as PHP reads
 * them: decoded, case-insensitive, a dot or a space as '_', an array
 * suffix ignored. Every other value is the refusal's evidence and stays as
 * sent.
 *
 * @param string      $url    the request address (REQUEST_URI)
 * @param string|null $script the script that ran it; null reads it from the
 *                            address (a .php file name, else router.php)
 * @return string
 */
function waf_mask_request_url($url, $script = null)
{
    $url = (string) $url;
    $question = strpos($url, '?');

    if ($question === false) {
        return $url;
    }

    $path = substr($url, 0, $question);

    if ($script === null) {
        $last = strtolower(basename(rawurldecode($path)));
        $script = (substr($last, -4) === '.php') ? $last : 'router.php';
    }

    $names = waf_credential_params($script);
    $parts = explode('&', substr($url, $question + 1));

    foreach ($parts as $i => $part) {
        $equals = strpos($part, '=');

        if (($equals === false) || ($equals === strlen($part) - 1)) {
            continue;
        }

        $name = urldecode(substr($part, 0, $equals));
        $bracket = strpos($name, '[');

        if ($bracket !== false) {
            $name = substr($name, 0, $bracket);
        }

        $name = strtolower(strtr(ltrim($name, ' '), ' .', '__'));

        if (in_array($name, $names, true)) {
            $parts[$i] = substr($part, 0, $equals) . '=*';
        }
    }

    return $path . '?' . implode('&', $parts);
}

/**
 * The rule id of the last event this request logged.
 *
 * waf_deny() is handed a status and a reference, not the rule that decided
 * them; the text log line wants the rule, and every caller logs the event
 * immediately before denying, so remembering the last one is enough.
 */
function waf_last_rule($rule_id = null)
{
    static $last = '';

    if ($rule_id !== null) {
        $last = (string) $rule_id;
    }

    return $last;
}

/**
 * The category of the last logged event, kept beside waf_last_rule(): it
 * tells waf_register_offence() whether the offence that brought a ban was a
 * rate refusal.
 *
 * @param string|null $category the category to remember, or null to read
 * @return string
 */
function waf_last_category($category = null)
{
    static $last = '';

    if ($category !== null) {
        $last = (string) $category;
    }

    return $last;
}


/* ─────────────────────────────────────────────────────────────────────────
   RESPONSE HEADERS
   ───────────────────────────────────────────────────────────────────────── */

/**
 * The Content-Security-Policy this site sends, report endpoint included.
 *
 * The built-in policy is written to LEARN, not to lock down. Inline script
 * and style stay allowed because a CMS page is full of both, and the hosts
 * the software itself loads from (jsDelivr, jQuery,
 * Google Fonts, the Cloudflare beacons a proxied site gets injected, the
 * Artifact Canvas's free photo search on api.openverse.org) are
 * listed, so that what remains - analytics, maps, a payment gateway, a chat
 * widget the SITE added - is a violation. In Report-Only mode that yields
 * exactly the list an operator needs to write the policy they will
 * eventually enforce, and nothing else. Images, fonts and media may come
 * from anywhere over https: they are the noise, not the risk. data: is kept
 * out of the script sources on purpose, so a data: script shows up as what
 * it is.
 *
 * frame-ancestors follows the clickjacking switch, because it is the same
 * decision in newer syntax; X-Frame-Options stays alongside for browsers
 * that only know the old one.
 *
 * An operator's own policy replaces the built-in one entirely. The report
 * endpoint is appended unless the policy names its own
 * (waf_csp_policy_finish()).
 */
function waf_csp_policy()
{
    $custom = trim((string) waf_setting('security_csp_policy', ''));

    if ($custom !== '') {
        $policy = $custom;
    } else {
        // *.search.ai.cloudflare.com: the panel loads nothing from it; a site's
        // own pages may carry that vendor's search.
        $policy = "default-src 'self' blob:; "
                . "script-src 'self' 'unsafe-inline' 'unsafe-eval' blob: https://cdn.jsdelivr.net https://code.jquery.com https://codemirror.net https://static.cloudflareinsights.com https://*.search.ai.cloudflare.com; "
                . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://code.jquery.com https://fonts.googleapis.com https://codemirror.net; "
                . "img-src 'self' data: blob: https:; "
                . "font-src 'self' data: https:; "
                . "media-src 'self' data: blob: https:; "
                . "connect-src 'self' https://cdn.jsdelivr.net https://cloudflareinsights.com https://api.openverse.org; "
                . "object-src 'none'; "
                . "base-uri 'self'";

        if ((int) waf_setting('security_frame_protection', 1) === 1) {
            $policy .= "; frame-ancestors 'self'";
        }

        $policy = waf_csp_add_payment_sources(
            $policy,
            (string) waf_setting('ecommerce_payment_gateway', ''),
            ((int) waf_setting('ecommerce', 0) === 1) && ((int) waf_setting('ecommerce_credit_debit_card', 0) === 1),
            ((int) waf_setting('ecommerce', 0) === 1));

        // The CAPTCHA provider of the Security settings (Turnstile, hCaptcha)
        // is loaded by the software itself on every form, so its hosts are
        // listed like the payment service's. config.captcha rather than the
        // CAPTCHA constant: this header is sent before init.php defines it.
        if (((int) waf_setting('captcha', 0) === 1) && function_exists('pg_captcha_provider') && function_exists('pg_captcha_csp_sources')) {
            $policy = waf_csp_add_sources($policy, pg_captcha_csp_sources(pg_captcha_provider()));
        }
    }

    return waf_csp_policy_finish(
        $policy,
        (defined('PATH') && defined('SOFTWARE_DIRECTORY')) ? PATH . SOFTWARE_DIRECTORY . '/csp_report.php' : ''
    );
}

/**
 * The policy as a header line: every control character folded to a space
 * (a header is one line; a newline would end it early and PHP drops a header
 * that carries a NUL byte), and the report endpoint appended unless the
 * policy has a report-uri or report-to directive of its own. Only a
 * directive name counts, at the start or after a semicolon: a source such as
 * https://report-uri.com in connect-src is not one.
 *
 * @param string $policy
 * @param string $report_uri the endpoint to add, '' for none
 * @return string
 */
function waf_csp_policy_finish($policy, $report_uri)
{
    $policy = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $policy));

    if ($report_uri !== '' && !preg_match('/(^|;)\s*report-(uri|to)(\s|;|$)/i', $policy)) {
        $policy = rtrim($policy, '; ') . '; report-uri ' . $report_uri;
    }

    return $policy;
}

/**
 * The built-in policy with the sources of the payment services the store
 * loads (pg_payment_csp_sources()): the card service's script, the frames
 * its card fields are drawn in and the address they talk to, and the payment
 * page a redirect service is framed in (PayTR). Those services are loaded by
 * the software itself once the operator chooses them, so they are listed
 * like the software's other hosts rather than reported as something the site
 * added. frame-src is written out only then, with what default-src already
 * allows frames from.
 *
 * @param string $policy
 * @param string $gateway  config.ecommerce_payment_gateway
 * @param bool   $card_on  the store is on and takes the Credit/Debit Card method
 * @param bool   $store_on the store is on
 * @return string
 */
function waf_csp_add_payment_sources($policy, $gateway, $card_on, $store_on = false)
{
    return waf_csp_add_sources($policy, function_exists('pg_payment_csp_sources') ? pg_payment_csp_sources($gateway, $card_on, $store_on) : array());
}

/**
 * The policy with more sources: each one is added to the end of its
 * directive, and a directive the policy lacks is added after it. A new
 * frame-src starts with what default-src already allows frames from, so
 * adding a frame host does not shut out the site's own frames.
 *
 * @param string $policy
 * @param array  $sources directive => list of sources
 * @return string
 */
function waf_csp_add_sources($policy, $sources)
{
    foreach ($sources as $directive => $hosts) {
        $hosts = implode(' ', $hosts);

        if ($hosts === '') {
            continue;
        }

        if (preg_match('/(^|;\s*)' . preg_quote($directive, '/') . '\s[^;]*/', $policy, $match, PREG_OFFSET_CAPTURE) === 1) {
            $end = $match[0][1] + strlen($match[0][0]);
            $policy = substr($policy, 0, $end) . ' ' . $hosts . substr($policy, $end);
        } elseif ($directive === 'frame-src') {
            $policy .= "; frame-src 'self' blob: " . $hosts;
        } else {
            $policy .= '; ' . $directive . ' ' . $hosts;
        }
    }

    return $policy;
}

/**
 * Send the security response headers. Once per request, before any output,
 * from both bootstraps.
 *
 * Independent of the firewall's own switch on purpose: these are properties
 * of the site's responses, not decisions about a request, and an operator
 * switching the firewall off to chase a false positive must not lose the
 * site's headers in the same movement.
 *
 * The policy header and HSTS are separate (waf_send_csp_header) because the
 * router stage serves files and feeds, where a policy is dead weight on
 * every image; only the init stage, which renders documents, sends them.
 */
function waf_send_security_headers()
{
    static $done = false;

    if ($done) {
        return;
    }

    $done = true;

    if (headers_sent() || PHP_SAPI === 'cli') {
        return;
    }

    waf_send_server_cache_header();

    if ((int) waf_setting('security_headers', 1) !== 1) {
        return;
    }

    waf_send_nosniff();

    if (!waf_server_adds_header('Referrer-Policy')) {
        header('Referrer-Policy: strict-origin-when-cross-origin');
    }

    // (self) rather than (): first-party use stays possible and only a
    // third-party frame is refused. A store locator or a barcode scanner on
    // the site's own pages keeps working.
    header('Permissions-Policy: camera=(self), microphone=(self), geolocation=(self)');

    if ((int) waf_setting('security_frame_protection', 1) === 1) {
        header('X-Frame-Options: SAMEORIGIN');
    }
}

/**
 * What tells LiteSpeed's own cache (LSCache) to keep no answer of the
 * software; '' under another server. A host may switch that cache on for all
 * its sites, and only the page cache (includes/fn/page_cache.php) knows which
 * answers are the same for everybody. LiteSpeed reads this header before
 * Cache-Control. Pure.
 *
 * @param array $server $_SERVER
 * @return string
 */
function waf_server_cache_header(array $server)
{
    $software = isset($server['SERVER_SOFTWARE']) ? (string) $server['SERVER_SOFTWARE'] : '';

    return ((stripos($software, 'litespeed') !== false) || isset($server['LSWS_EDITION'])) ? 'X-LiteSpeed-Cache-Control: no-cache' : '';
}

function waf_send_server_cache_header()
{
    $header = waf_server_cache_header($_SERVER);

    if (($header !== '') && !headers_sent()) {
        header($header);
    }
}

/**
 * Whether the web server adds this response header to every answer itself,
 * so that sending it from PHP as well delivers it twice.
 *
 * IIS reads the site's web.config, and the rules the software gives it
 * (includes/server_config.php) add X-Content-Type-Options in
 * <customHeaders>. IIS appends that to whatever PHP sent - its <remove> only
 * reaches headers IIS itself added - so every PHP response arrived with
 * "nosniff, nosniff". The server rule stays, because it is what covers the
 * static files PHP never serves. Referrer-Policy is no longer among those
 * rules (a server copy overrode the no-referrer some pages send), but a
 * web.config written earlier may still add it, and then PHP leaves it to IIS.
 *
 * Apache's "Header always set" replaces PHP's copy, so it never doubles.
 * nginx's configuration cannot be read from here, so it is not detected.
 *
 * @param string $name header name, as written in the <add name="..."> rule
 * @return bool
 */
function waf_server_adds_header($name)
{
    static $config = null;

    if ($config === null) {
        $config = '';

        $software = isset($_SERVER['SERVER_SOFTWARE']) ? (string) $_SERVER['SERVER_SOFTWARE'] : '';

        if (stripos($software, 'Microsoft-IIS') !== false) {
            $config = waf_iis_custom_headers((string) @file_get_contents(dirname(dirname(__FILE__)) . '/web.config'));
        }
    }

    return in_array(strtolower((string) $name), $config === '' ? array() : explode("\n", $config), true);
}

/**
 * The header names a web.config adds in <customHeaders>, lower-cased, one per
 * line. Commented-out rules are left out.
 *
 * @param string $xml the file's contents
 * @return string
 */
function waf_iis_custom_headers($xml)
{
    $xml = preg_replace('/<!--.*?-->/s', '', (string) $xml);
    $names = array();

    if (preg_match_all('#<customHeaders\b[^>]*>(.*?)</customHeaders>#is', (string) $xml, $sections)) {
        foreach ($sections[1] as $section) {
            if (preg_match_all('#<add\s[^>]*\bname\s*=\s*["\']([^"\']+)["\']#i', $section, $adds)) {
                foreach ($adds[1] as $added) {
                    $names[] = strtolower(trim($added));
                }
            }
        }
    }

    return implode("\n", array_unique($names));
}

/**
 * X-Content-Type-Options: nosniff, from PHP only when the web server does not
 * add it itself (waf_server_adds_header()). Every response that asks the
 * browser not to sniff its type sends it through here.
 */
function waf_send_nosniff()
{
    if (!headers_sent() && !waf_server_adds_header('X-Content-Type-Options')) {
        header('X-Content-Type-Options: nosniff');
    }
}

function waf_send_csp_header()
{
    static $done = false;

    if ($done) {
        return;
    }

    $done = true;

    if (headers_sent() || PHP_SAPI === 'cli') {
        return;
    }

    if ((int) waf_setting('security_headers', 1) !== 1) {
        return;
    }

    // HSTS rides with the document headers rather than the base set, for one
    // reason: the decision "was this request HTTPS" must be the SAME decision
    // Secure Mode makes, and that function (check_if_request_is_secure, with
    // its peer trust check and its test page) exists only once
    // functions.php is loaded - which is this stage. Two notions of "secure"
    // in one product would be one too many. A browser applies HSTS per host
    // from any response, so documents alone are enough. Never without Secure
    // Mode: the header is a one-year promise that the site is HTTPS-only.
    if ((int) waf_setting('security_hsts', 0) === 1
        && (string) waf_setting('url_scheme', 'http://') === 'https://'
        && function_exists('check_if_request_is_secure')
        && check_if_request_is_secure()
    ) {
        header('Strict-Transport-Security: max-age=31536000');
    }

    $mode = (string) waf_setting('security_csp_mode', 'report');

    if ($mode !== 'report' && $mode !== 'enforce') {
        return;
    }

    $policy = waf_csp_policy();

    if ($policy === '') {
        return;
    }

    header(($mode === 'enforce' ? 'Content-Security-Policy: ' : 'Content-Security-Policy-Report-Only: ') . $policy);
}


/* ─────────────────────────────────────────────────────────────────────────
   CSP VIOLATION REPORTS
   ───────────────────────────────────────────────────────────────────────── */

function waf_csp_report_file()
{
    return dirname(__FILE__) . '/data/temp/csp_reports.json';
}

/**
 * The violations in one report body, as (directive, blocked source, page
 * path) records, at most twenty.
 *
 * Two shapes arrive. A report-uri endpoint gets application/csp-report: one
 * object with the violation under "csp-report", hyphenated keys. A report-to
 * endpoint gets the Reporting API's application/reports+json: a list of
 * reports whose "csp-violation" ones carry the violation under "body" in
 * camelCase. A blocked URL is cut to its origin: a policy allows hosts, not
 * paths, and a query string would make every report unique.
 *
 * @param string $raw the request body
 * @return array list of array('d' => directive, 'b' => blocked, 'p' => path)
 */
function waf_csp_report_parse($raw)
{
    if (!is_string($raw) || $raw === '' || strlen($raw) > 16384) {
        return array();
    }

    $data = json_decode($raw, true);

    if (!is_array($data)) {
        return array();
    }

    $reports = array();

    if (isset($data['csp-report']) && is_array($data['csp-report'])) {
        $reports[] = $data['csp-report'];
    } elseif (array_key_exists(0, $data)) {
        foreach ($data as $item) {
            if (is_array($item) && isset($item['type'], $item['body']) && $item['type'] === 'csp-violation' && is_array($item['body'])) {
                $body = $item['body'];
                $reports[] = array(
                    'effective-directive' => isset($body['effectiveDirective']) ? $body['effectiveDirective'] : '',
                    'blocked-uri'         => isset($body['blockedURL']) ? $body['blockedURL'] : '',
                    'document-uri'        => isset($body['documentURL']) ? $body['documentURL'] : '',
                );
            }

            if (count($reports) >= 20) {
                break;
            }
        }
    } else {
        $reports[] = $data;
    }

    $records = array();

    foreach ($reports as $report) {
        $record = waf_csp_report_record($report);

        if ($record !== null) {
            $records[] = $record;
        }
    }

    return $records;
}

/**
 * One violation, in report-uri's hyphenated keys, as a stored record; null
 * when it names no directive or no blocked source.
 *
 * @param array $report
 * @return array|null
 */
function waf_csp_report_record($report)
{
    $directive = '';

    foreach (array('effective-directive', 'violated-directive') as $name) {
        if (!empty($report[$name]) && is_string($report[$name])) {
            $directive = strtolower(trim(strtok($report[$name], ' ')));
            break;
        }
    }

    $blocked  = (isset($report['blocked-uri']) && is_string($report['blocked-uri'])) ? trim($report['blocked-uri']) : '';
    $document = (isset($report['document-uri']) && is_string($report['document-uri'])) ? $report['document-uri'] : '';

    if ($directive === '' || $blocked === '') {
        return null;
    }

    // Origin only for URLs; the keywords (inline, eval, data, blob, self) stay
    // as they are.
    if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $blocked)) {
        $parts = @parse_url($blocked);

        if (empty($parts['host'])) {
            return null;
        }

        $blocked = strtolower($parts['scheme'] . '://' . $parts['host']) . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
    } else {
        $blocked = strtolower(preg_replace('/[^a-z0-9:_-]/i', '', $blocked));

        if ($blocked === '') {
            return null;
        }
    }

    $path = '/';

    if ($document !== '') {
        $document_path = @parse_url($document, PHP_URL_PATH);

        if (is_string($document_path) && $document_path !== '') {
            $path = $document_path;
        }
    }

    $directive = substr(preg_replace('/[^a-z-]/', '', $directive), 0, 32);

    if ($directive === '') {
        return null;
    }

    return array('d' => $directive, 'b' => waf_csp_report_cut($blocked, 120), 'p' => waf_csp_report_cut($path, 160));
}

/**
 * A field cut to a byte length without splitting a UTF-8 character: a
 * broken sequence makes json_encode() fail, and the store would be written
 * empty.
 *
 * @param string $text
 * @param int    $bytes
 * @return string
 */
function waf_csp_report_cut($text, $bytes)
{
    $text = substr((string) $text, 0, $bytes);

    for ($i = 0; $i < 4 && $text !== '' && !preg_match('//u', $text); $i++) {
        $text = substr($text, 0, -1);
    }

    return preg_match('//u', $text) ? $text : '';
}

/**
 * Record one browser request's reports. csp_report.php hands this the raw
 * body.
 *
 * Aggregated at write time by (directive, blocked source, page path) - the
 * three things an operator needs to decide whether a source belongs in the
 * policy - never stored per report or per visitor. Five hundred entries and
 * fourteen days at most; past that the least seen go first. A report is
 * telemetry, and telemetry that can fill a disk is a liability.
 *
 * No database and no session: a busy site's browsers post here constantly,
 * and the endpoint has to cost about what a static file costs.
 */
function waf_csp_report_store($raw)
{
    $records = waf_csp_report_parse($raw);

    if (!$records) {
        return false;
    }

    $file = waf_csp_report_file();
    $dir  = dirname($file);

    if (!@is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return false;
    }

    $handle = @fopen($file, 'c+');

    if (!$handle) {
        return false;
    }

    if (!@flock($handle, LOCK_EX)) {
        @fclose($handle);
        return false;
    }

    $store = json_decode((string) @stream_get_contents($handle), true);

    if (!is_array($store) || !isset($store['entries']) || !is_array($store['entries'])) {
        $store = array('entries' => array());
    }

    $now = time();

    foreach ($records as $record) {
        $key = sha1($record['d'] . '|' . $record['b'] . '|' . $record['p']);

        if (isset($store['entries'][$key]) && is_array($store['entries'][$key])) {
            $store['entries'][$key]['n'] = (isset($store['entries'][$key]['n']) ? (int) $store['entries'][$key]['n'] : 0) + 1;
            $store['entries'][$key]['l'] = $now;
        } else {
            $store['entries'][$key] = $record + array('n' => 1, 'f' => $now, 'l' => $now);
        }
    }

    $cutoff = $now - (14 * 86400);

    foreach ($store['entries'] as $entry_key => $entry) {
        if (!is_array($entry) || !isset($entry['l'], $entry['d'], $entry['b'], $entry['p']) || (int) $entry['l'] < $cutoff) {
            unset($store['entries'][$entry_key]);
        }
    }

    if (count($store['entries']) > 500) {
        uasort($store['entries'], 'waf_csp_report_compare');
        $store['entries'] = array_slice($store['entries'], 0, 500, true);
    }

    $json = json_encode($store);

    // Never truncate the kept reports for a body that could not be encoded.
    if (!is_string($json)) {
        @flock($handle, LOCK_UN);
        @fclose($handle);
        return false;
    }

    @ftruncate($handle, 0);
    @rewind($handle);
    @fwrite($handle, $json);
    @fflush($handle);
    @flock($handle, LOCK_UN);
    @fclose($handle);

    return true;
}

/**
 * Most reported first; at an equal count the most recently seen first, so
 * the cap and the screen's list cut the oldest groups, not the newest
 * violations.
 */
function waf_csp_report_compare($a, $b)
{
    $order = (int) $b['n'] - (int) $a['n'];

    return ($order !== 0) ? $order : (int) (isset($b['l']) ? $b['l'] : 0) - (int) (isset($a['l']) ? $a['l'] : 0);
}

/**
 * The aggregated reports, most seen first, the newest first among equals.
 */
function waf_csp_report_read()
{
    // A shared lock, so the screen never reads the file in the moment a
    // report is rewriting it and lists nothing.
    $raw = '';
    $handle = @fopen(waf_csp_report_file(), 'r');

    if ($handle) {
        if (@flock($handle, LOCK_SH)) {
            $raw = (string) @stream_get_contents($handle);
            @flock($handle, LOCK_UN);
        }

        @fclose($handle);
    }

    $store = json_decode($raw, true);

    if (!is_array($store) || empty($store['entries']) || !is_array($store['entries'])) {
        return array();
    }

    $entries = array();

    foreach ($store['entries'] as $entry) {
        if (is_array($entry) && isset($entry['d'], $entry['b'], $entry['p'], $entry['n'], $entry['l'])) {
            $entries[] = $entry;
        }
    }

    usort($entries, 'waf_csp_report_compare');

    return $entries;
}

function waf_csp_report_clear()
{
    @unlink(waf_csp_report_file());
}

/**
 * Mirror the block list to a file the pre-database guard can read.
 *
 * This function is the only writer, and it exists because of what the mirror
 * is for: includes/db_guard.php has to turn a banned address away BEFORE a
 * connection is opened, which is exactly when this firewall cannot run. See
 * that file's header for the incident.
 *
 * The proxy lines matter as much as the block lines. Behind a CDN,
 * REMOTE_ADDR is the edge, not the visitor, so a mirror the guard cannot
 * resolve against would silently match nothing. Rather than duplicate
 * waf_client_ip()'s logic - and let two copies of one security decision drift
 * apart - the guard consumes the resolved list this function writes, and
 * waf.php stays the single authority for what a trusted proxy is.
 *
 * Rewritten at most once every five minutes. That is also the longest an
 * expired ban can linger in the mirror: the database drops it on expiry, and
 * the next refresh removes it here.
 */
function waf_ban_shield_refresh($force = false)
{
    if (!isset(db::$con) || !db::$con) {
        return;
    }

    $file = dirname(__FILE__) . '/data/temp/ban_shield.txt';

    // The file's own mtime is the throttle. It is already being stat()ed by
    // the guard on every request, so this costs nothing extra.
    if (!$force && @is_file($file) && ((int) @filemtime($file) + 300) > time()) {
        return;
    }

    $lists = waf_ip_lists();

    // Written even when empty. An empty file is a statement - "nobody is
    // banned right now" - while a missing one is indistinguishable from a
    // mirror that was never built, and the guard would go on consulting a
    // stale copy.
    // The shield writes its refusals to the same text log as waf_deny(), and
    // this line is how it learns whether that log is switched on: it has no
    // database to ask.
    $out = 'L ' . (waf_text_log_enabled() ? '1' : '0') . "\n";

    foreach (waf_cloudflare_ranges() as $range) {
        $out .= 'P ' . $range . " HTTP_CF_CONNECTING_IP\n";
    }

    // Allow lines, so the guard applies the same precedence waf_run() does:
    // the allow list wins over everything. Without them an operator who bans
    // a range and allows their own address inside it is turned away at the
    // door - by the one layer that has no screen to explain itself.
    foreach ($lists['allow'] as $entry) {
        $entry = trim($entry);

        if ($entry !== '') {
            $out .= 'A ' . $entry . "\n";
        }
    }

    foreach (waf_parse_list(waf_setting('waf_trusted_proxies', '')) as $proxy) {
        $out .= waf_ban_shield_proxy_line($proxy);
    }

    // Block lines are written only while the firewall is on. Monitor mode
    // still writes the hand-written ones - the list is the operator's data
    // and outlives the firewall's own judgement, see the IP list branch of
    // waf_run() - but not the automatic bans, which Monitor mode does not
    // enforce (waf_ip_block_entries()). The off switch has to reach this file
    // as well, or disabling the firewall would leave the guard rejecting
    // people from a mirror for another six hours with no screen anywhere
    // saying why.
    $mode = waf_mode();

    if ($mode !== 'off') {

        $expiries = waf_ip_block_expiries($mode === 'monitor');

        foreach (waf_ip_block_entries($lists, $mode) as $entry) {
            $entry = trim($entry);

            if ($entry !== '') {
                $out .= waf_ban_shield_block_line($entry, isset($expiries[$entry]) ? $expiries[$entry] : 0);
            }
        }
    }

    $dir = dirname($file);

    if (!@is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    waf_ban_shield_write($file, $out);
}

/**
 * Put the mirror's text in place.
 *
 * Temp file plus rename: a reader must never see half a list. A partial read
 * here is not a cosmetic glitch - it is an address list with entries missing,
 * used to decide who gets in. On a full disk the old mirror stays and the
 * temp file goes, so a refresh tried again and again leaves nothing behind.
 */
function waf_ban_shield_write($file, $out)
{
    $tmp = $file . '.' . (function_exists('getmypid') ? getmypid() : uniqid()) . '.tmp'; // disable_functions on some hosts

    if ((@file_put_contents($tmp, $out, LOCK_EX) === false) || !@rename($tmp, $file)) {
        @unlink($tmp);
    }
}

/**
 * One block line of the mirror: the entry and the ban's end, so the guard
 * stops enforcing a ban the moment it ends (pg_ban_shield_block_entry()).
 * Before the end was written, a mirror nobody refreshed kept an ended ban for
 * up to the six hours it is read for: on a quiet site the banned operator
 * was the only visitor, and the only request that refreshes it is one that
 * is not banned (#1989).
 *
 * @param string $entry   the address or range
 * @param int    $expires the ban's end as a Unix time, 0 for none
 * @return string
 */
function waf_ban_shield_block_line($entry, $expires)
{
    return 'B ' . $entry . ' ' . max(0, (int) $expires) . "\n";
}

/**
 * The end of each block entry in force, keyed by the stored entry: the latest
 * end across its rows, 0 when one of them has none (a manual ban). Empty
 * before the list columns exist, which writes every line without an end.
 *
 * @param bool $manual_only the hand-written rows only (Monitor mode)
 * @return array
 */
function waf_ip_block_expiries($manual_only = false)
{
    $expiries = array();

    if (!isset(db::$con) || !db::$con || !waf_table_has_column('banned_ip_addresses', 'list_type')) {
        return $expiries;
    }

    // In Monitor mode an entry's end is that of its hand-written rows: an
    // automatic ban on the same entry is not enforced and must not lengthen it.
    $manual = ($manual_only && waf_table_has_column('banned_ip_addresses', 'source'))
        ? " AND source <> 'auto'"
        : '';

    $result = @mysqli_query(
        db::$con,
        "SELECT ip_address, expires_at
         FROM banned_ip_addresses
         WHERE list_type = 'block'" . $manual . " AND (expires_at = 0 OR expires_at > " . time() . ")"
    );

    if (!$result) {
        return $expiries;
    }

    while ($row = @mysqli_fetch_assoc($result)) {
        $entry = trim((string) $row['ip_address']);
        $expires = (int) $row['expires_at'];

        if (!isset($expiries[$entry])) {
            $expiries[$entry] = $expires;
        } elseif ($expiries[$entry] !== 0) {
            $expiries[$entry] = ($expires === 0) ? 0 : max($expiries[$entry], $expires);
        }
    }

    return $expiries;
}

/**
 * Read one line of data/temp/shield_pending.log (pg_ban_shield_record()):
 * time, address, path and the reference the shield's page showed. A line
 * written before the reference was added has three fields and drains with
 * none.
 *
 * @param string $line
 * @return array|null array('when', 'ip', 'path', 'reference'), or null for a
 *                    line that cannot be read
 */
function waf_shield_pending_line($line)
{
    $parts = explode("\t", trim((string) $line));

    if (count($parts) !== 3 && count($parts) !== 4) {
        return null;
    }

    $when = (int) $parts[0];

    if ($when <= 0 || !waf_is_ip($parts[1])) {
        return null;
    }

    $reference = isset($parts[3]) ? substr(preg_replace('/[^0-9A-Za-z]/', '', $parts[3]), 0, 16) : '';

    return array('when' => $when, 'ip' => $parts[1], 'path' => $parts[2], 'reference' => $reference);
}

/**
 * Write the events the pre-database guard recorded into the firewall log.
 *
 * The guard turns a banned address away before a database connection exists,
 * so it cannot log what it did; it appends a line to a small file instead
 * (pg_ban_shield_record). This drains that file on the next request that does
 * have a database. Without it the firewall log would show nothing at all for
 * the one rule that is enforced unconditionally - and a block nobody can see
 * is the failure the 2026-08-31 incident was actually made of.
 *
 * The whole file is taken under the lock and truncated in the same breath, so
 * a second request cannot drain the same lines again. Identical (address,
 * path) pairs inside one bucket collapse into a single row with a counter,
 * the same shape waf_log_event() writes, because a flood from one banned
 * address is exactly what this path sees most.
 */
function waf_shield_drain()
{
    if (!isset(db::$con) || !db::$con || !waf_schema_ready()) {
        return;
    }

    $file = dirname(__FILE__) . '/data/temp/shield_pending.log';

    if (!@is_file($file) || !@filesize($file)) {
        return;
    }

    $handle = @fopen($file, 'c+');

    if (!$handle) {
        return;
    }

    if (!@flock($handle, LOCK_EX)) {
        @fclose($handle);
        return;
    }

    $raw = (string) @stream_get_contents($handle);
    @ftruncate($handle, 0);
    @fflush($handle);
    @flock($handle, LOCK_UN);
    @fclose($handle);

    $groups = array();

    foreach (explode("\n", $raw) as $line) {
        $pending = waf_shield_pending_line($line);

        if ($pending === null) {
            continue;
        }

        $when = $pending['when'];
        $ip   = $pending['ip'];
        $path = $pending['path'];

        $bucket = $when - ($when % WAF_LOG_WINDOW);
        $key    = $bucket . '|' . $ip . '|' . $path;

        if (!isset($groups[$key])) {
            // A bounded number of rows per drain. A burst wide enough to pass
            // this is already one row per address on the screen; the rest are
            // dropped rather than turned into a write storm of their own.
            if (count($groups) >= 200) {
                continue;
            }

            $groups[$key] = array('bucket' => $bucket, 'ip' => $ip, 'path' => $path, 'n' => 0, 'first' => $when, 'last' => $when, 'reference' => '');
        }

        // A row holds one reference; the latest refusal's is the one a reader
        // who writes in is most likely to quote.
        if ($pending['reference'] !== '' && $when >= $groups[$key]['last']) {
            $groups[$key]['reference'] = $pending['reference'];
        }

        $groups[$key]['n']++;
        $groups[$key]['first'] = min($groups[$key]['first'], $when);
        $groups[$key]['last']  = max($groups[$key]['last'], $when);
    }

    foreach ($groups as $group) {

        // Same aggregation identity as waf_log_event(), so a drained event and
        // a live one for the same address and path share a row.
        $event_key = sha1($group['ip'] . '|ip-list-shield|block|iplist|' . $group['path']);

        if (waf_log_repeat($event_key, $group['bucket'], $group['n'], $group['last'], 10, $group['reference'])) {
            continue;
        }

        @mysqli_query(
            db::$con,
            "INSERT INTO waf_log
                (event_key, window_start, hit_count, ip_address, action, rule_id,
                 category, score, method, request_url, target, matched,
                 user_agent, user_id, reference, log_timestamp, last_seen)
             VALUES
                ('" . waf_escape($event_key) . "',
                 " . (int) $group['bucket'] . ",
                 " . (int) $group['n'] . ",
                 '" . waf_escape($group['ip']) . "',
                 'block',
                 'ip-list-shield',
                 'iplist',
                 10,
                 '',
                 '" . waf_escape(waf_log_text($group['path'], 500)) . "',
                 'REMOTE_ADDR',
                 '" . waf_escape($group['ip']) . "',
                 '',
                 0,
                 '" . waf_escape($group['reference']) . "',
                 " . (int) $group['first'] . ",
                 " . (int) $group['last'] . ")
             ON DUPLICATE KEY UPDATE
                hit_count = hit_count + " . (int) $group['n'] . ",
                last_seen = GREATEST(last_seen, " . (int) $group['last'] . ")" . waf_log_reference_set($group['reference'])
        );
    }
}

/**
 * Probabilistic cleanup, same approach the performance log uses: roughly one
 * request in two hundred pays for the sweep instead of adding a cron job.
 */
function waf_sweep()
{
    // The mirror is refreshed at the top of waf_run() rather than here: it
    // has to be written even on the request that finds the firewall switched
    // off, which never reaches this function.

    // The row cap runs far more often than the rest of the sweep. Time-based
    // retention is the slow, tidy job; the cap is the safety valve, and a
    // safety valve checked once every two hundred requests is not a safety
    // valve during a flood. A cap far above the default is checked less
    // often: the walk to its cut-off is as long as the cap, and one check
    // removes more rows than the requests between two can write.
    if (mt_rand(1, max(20, (int) ((int) waf_setting('waf_log_max_rows', 20000) / 1000))) === 1) {
        waf_enforce_log_cap();
    }

    if (mt_rand(1, 200) !== 1) {
        return;
    }

    waf_rate_sweep();
    waf_inflight_sweep();

    waf_upkeep();
}

/**
 * What the firewall keeps for a period, brought down to it: the log by its
 * age and its row cap, expired automatic bans, the reputation rows, and the
 * text log by its age.
 *
 * Two callers: waf_sweep(), one slice of each on a request, and the general
 * job (job.php), slice after slice until nothing is left or its share of time
 * is spent. The periods hold whether or not the firewall is switched on, and
 * waf_sweep() runs only while it is.
 *
 * @param float $seconds 0: one slice of each
 * @return int rows removed
 */
function waf_upkeep($seconds = 0)
{
    if (!isset(db::$con) || !db::$con) {
        return 0;
    }

    $stop    = microtime(true) + max(0, (float) $seconds);
    $slice   = 5000;
    $removed = 0;
    $queries = waf_upkeep_queries(
        time(),
        (int) waf_setting('waf_log_retention_days', 14),
        waf_log_cap_cut_off(),
        waf_table_has_column('banned_ip_addresses', 'expires_at'),
        $slice
    );

    foreach ($queries as $query) {
        do {
            $rows     = @mysqli_query(db::$con, $query) ? max(0, (int) mysqli_affected_rows(db::$con)) : 0;
            $removed += $rows;
        } while (($rows >= $slice) && (microtime(true) < $stop));
    }

    waf_text_log_upkeep(waf_text_log_file(), time(), (int) waf_setting('waf_log_retention_days', 14));

    return $removed;
}

/**
 * The text log (data/firewall.log) held to the log's period, whether or not
 * it is still being written.
 *
 * The file in use is never rewritten. An outside reader (fail2ban) keeps its
 * place in it and starts from the top when the file changes under it, which
 * would count the last minutes' refusals twice. Once its first line is past
 * the period it is rotated as waf_text_log() rotates it, which that reader
 * follows; the copy this replaces holds older lines only.
 *
 * The copy then loses the lines past the period, at most once a day: it must
 * not have been written to for a day, so no request still holds it open.
 * A line is therefore gone at most a day after its period.
 *
 * @param string $file
 * @param int    $now
 * @param int    $days the log's period; 0 keeps the lines
 */
function waf_text_log_upkeep($file, $now, $days)
{
    if ((int) $days <= 0) {
        return;
    }

    $oldest = date('Y-m-d H:i:s', (int) $now - ((int) $days * 86400));
    $copy   = $file . '.1';

    clearstatcache();

    if (is_file($file) && ($handle = @fopen($file, 'rb'))) {
        $past = @flock($handle, LOCK_EX | LOCK_NB)
            && waf_text_log_line_past(fgets($handle), $oldest, true)
            && waf_text_log_same_file($handle, $file);
        fclose($handle);

        if ($past) {
            @unlink($copy);
            @rename($file, $copy);
            clearstatcache();
        }
    }

    if (!is_file($copy) || ((int) @filemtime($copy) > ((int) $now - 86400)) || !($handle = @fopen($copy, 'rb'))) {
        return;
    }

    if (!@flock($handle, LOCK_EX | LOCK_NB) || !waf_text_log_line_past(fgets($handle), $oldest, true)) {
        fclose($handle);
        return;
    }

    rewind($handle);

    $new     = $copy . '.new';
    $target  = @fopen($new, 'wb');
    $written = ($target !== false);
    $past    = true;
    $kept    = 0;

    while ($written && (($line = fgets($handle)) !== false)) {
        $past = waf_text_log_line_past($line, $oldest, $past);

        if (!$past) {
            $written = (@fwrite($target, $line) === strlen($line));
            $kept++;
        }
    }

    if ($target !== false) {
        $written = fclose($target) && $written;
    }

    // A request may have rotated the file in use onto the copy meanwhile.
    $written = $written && waf_text_log_same_file($handle, $copy);
    fclose($handle);

    if ($written && ($kept > 0)) {
        @rename($new, $copy);
        return;
    }

    @unlink($new);

    if ($written) {
        @unlink($copy);
    }
}

/**
 * Whether a text log line is older than the period. A line without a time
 * goes with the line before it.
 *
 * @param string|false $line
 * @param string       $oldest the oldest time kept, as the lines write it
 * @param bool         $before the answer for the line before
 * @return bool
 */
function waf_text_log_line_past($line, $oldest, $before)
{
    if ($line === false) {
        return false;
    }

    if (!preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d /', $line)) {
        return $before;
    }

    return strcmp(substr($line, 0, 19), $oldest) < 0;
}

/**
 * Whether an open file is still the one its path names.
 *
 * @param resource $handle
 * @param string   $file
 * @return bool
 */
function waf_text_log_same_file($handle, $file)
{
    clearstatcache();

    $open = fstat($handle);
    $path = @stat($file);

    return $open && $path && ($open['ino'] === $path['ino']);
}

/**
 * The DELETE statements of waf_upkeep(), each one slice long. Pure, so the
 * periods can be tested without a database.
 *
 * Expired automatic bans are kept for as long as the log is kept (thirty
 * days when retention is off). They block nothing - waf_ip_lists() skips an
 * expired row - but waf_auto_ban() reads hit_count from them to make a repeat
 * ban longer than the last, and a row deleted on expiry would reset that
 * ladder every time.
 *
 * @param int  $now
 * @param int  $days    the log's period; 0 keeps it by age for good
 * @param int  $cut_off the newest id over the row cap, 0 for none
 * @param bool $expires whether the bans carry an end
 * @param int  $slice
 * @return string[]
 */
function waf_upkeep_queries($now, $days, $cut_off, $expires, $slice)
{
    $now     = (int) $now;
    $days    = max(0, (int) $days);
    $limit   = " LIMIT " . max(1, (int) $slice);
    $queries = array();

    if ($days > 0) {
        $queries[] = "DELETE FROM waf_log WHERE log_timestamp < " . ($now - ($days * 86400)) . $limit;
    }

    if ((int) $cut_off > 0) {
        $queries[] = "DELETE FROM waf_log WHERE id <= " . (int) $cut_off . $limit;
    }

    if ($expires) {
        $queries[] = "DELETE FROM banned_ip_addresses WHERE source = 'auto' AND expires_at > 0 AND expires_at < "
            . ($now - ((($days > 0) ? $days : 30) * 86400)) . $limit;
    }

    $queries[] = "DELETE FROM waf_ip_reputation WHERE checked_at < " . ($now - 2592000) . $limit;

    return $queries;
}


/* ─────────────────────────────────────────────────────────────────────────
   LOGGING AND RESPONSE
   ───────────────────────────────────────────────────────────────────────── */

/**
 * Trim the log back to its configured maximum number of rows.
 *
 * Deliberately does NOT use COUNT(*): on InnoDB that is a full index scan,
 * and this runs on live requests. See waf_log_cap_cut_off().
 *
 * Retention by age cannot do this job on its own. Fourteen days of a quiet
 * site is a few hundred rows; fourteen days containing one determined
 * attacker is however many rows that attacker felt like writing. The cap is
 * what makes the table's worst case knowable.
 */
function waf_enforce_log_cap()
{
    $cut_off = waf_log_cap_cut_off();

    if ($cut_off <= 0) {
        return;
    }

    // LIMIT keeps a single sweep short. Repeated calls converge on the cap
    // rather than one call stalling the request that happened to trigger it.
    @mysqli_query(db::$con, "DELETE FROM waf_log WHERE id <= " . $cut_off . " LIMIT 10000");
}

/**
 * The newest id over the log's row cap, or 0 when nothing is over it.
 *
 * The distance between the first and the last id is read from the index in
 * constant time, and a log whose ids span no more than the cap cannot hold
 * more rows than it. A wider span proves nothing, as ids have gaps: the row
 * the cap falls on is then looked up, a walk no longer than the cap.
 *
 * @return int
 */
function waf_log_cap_cut_off()
{
    $max_rows = (int) waf_setting('waf_log_max_rows', 20000);

    if ($max_rows <= 0) {
        return 0;
    }

    $result = @mysqli_query(db::$con, "SELECT MIN(id) AS min_id, MAX(id) AS max_id FROM waf_log");
    $row = $result ? @mysqli_fetch_assoc($result) : null;

    if (!$row || (((int) $row['max_id'] - (int) $row['min_id']) < $max_rows)) {
        return 0;
    }

    $result = @mysqli_query(db::$con, "SELECT id FROM waf_log ORDER BY id DESC LIMIT 1 OFFSET " . $max_rows);
    $row = $result ? @mysqli_fetch_assoc($result) : null;

    return $row ? (int) $row['id'] : 0;
}

function waf_escape($value)
{
    if (isset(db::$con) && db::$con) {
        return mysqli_real_escape_string(db::$con, (string) $value);
    }

    return addslashes((string) $value);
}

/**
 * A request value as the firewall log stores it: at most $bytes bytes, cut on
 * a character boundary, every byte that is not part of a valid UTF-8
 * character written as '?'.
 *
 * waf_log is utf8mb4, and under a strict sql_mode (the MySQL and MariaDB
 * default) one invalid byte refuses the whole INSERT, so the event was lost:
 * a parameter PHP had already decoded (%bf%27, a classic SQL injection
 * probe), a raw high byte in the path, or a non-ASCII user agent cut in the
 * middle of a character by substr().
 *
 * @param mixed $value
 * @param int   $bytes
 * @return string
 */
function waf_log_text($value, $bytes)
{
    $value = substr((string) $value, 0, max(0, (int) $bytes));

    if (($value === '') || ($value === false) || preg_match('//u', $value)) {
        return (string) $value;
    }

    // A character the cut split at the end is dropped, not replaced: the
    // last lead byte among the final three goes with its tail when the
    // character it starts is longer than what is left of it.
    $length = strlen($value);

    for ($back = 1; ($back <= 3) && ($back <= $length); $back++) {
        $byte = ord($value[$length - $back]);

        if (($byte & 0xC0) === 0x80) {
            continue;
        }

        $need = ($byte >= 0xF0) ? 4 : (($byte >= 0xE0) ? 3 : (($byte >= 0xC0) ? 2 : 1));

        if ($need > $back) {
            $value = substr($value, 0, $length - $back);
        }

        break;
    }

    $clean = preg_replace_callback(
        '/((?:[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})+)|./s',
        function ($match) {
            return (isset($match[1]) && ($match[1] !== '')) ? $match[1] : '?';
        },
        (string) $value
    );

    return is_string($clean) ? $clean : '';
}

/**
 * Record an event.
 *
 * 'action' says what the firewall DID, which is not the same as what it
 * detected: in monitor mode a request that scored past the threshold is
 * logged as 'would-block' so the operator can read the log and see exactly
 * what enabling blocking would have cost them.
 */
function waf_log_event($action, $rule_id, $category, $score, $target, $matched)
{
    waf_last_rule($rule_id);
    waf_last_category($category);

    // What refused the request, kept apart from a ban event logged after it
    // (waf_register_offence()), for the block page's wording.
    if ($category !== 'ban') {
        waf_refusal_category($category);
    }

    // Pre-upgrade installs still run the legacy bot filter, but have no
    // waf_log table to write to. Skip rather than fire a failing query on
    // every blocked request.
    if (!waf_schema_ready()) {
        return;
    }

    $url = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
    $method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';
    $agent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
    $ip = waf_client_ip();
    $user_id = 0;

    if (isset($_SESSION['sessionuserid'])) {
        $user_id = (int) $_SESSION['sessionuserid'];
    }

    // Aggregation identity. The query string is deliberately excluded: it
    // carries the attack payload, which varies on every request of a fuzzing
    // run, so including it would defeat aggregation exactly when aggregation
    // matters most. The payload is still kept as a sample in `matched`.
    $path = $url;
    $question = strpos($path, '?');

    if ($question !== false) {
        $path = substr($path, 0, $question);
    }

    $event_key = sha1($ip . '|' . $rule_id . '|' . $action . '|' . $category . '|' . $path);

    $now = time();
    $window_start = $now - ($now % WAF_LOG_WINDOW);

    // A repeat updates its one row through the unique key and ends here, so
    // under a flood the table does not grow at all: the log must not become
    // a write amplifier.
    //
    // The sample columns are NOT overwritten on repeats. The first occurrence
    // is the useful one to keep, and rewriting five string columns on every
    // blocked request would put the cost straight back. Only the reference
    // follows a refusal: the newest is the one its reader quotes.
    $reference = in_array($action, array('block', 'rate'), true) ? waf_reference() : '';

    if (waf_log_repeat($event_key, $window_start, 1, $now, (int) $score, $reference)) {
        return;
    }

    // The first occurrence. The same event may have been written by another
    // request since the line above, hence the duplicate branch.
    @mysqli_query(
        db::$con,
        "INSERT INTO waf_log
            (event_key, window_start, hit_count, ip_address, action, rule_id,
             category, score, method, request_url, target, matched,
             user_agent, user_id, reference, log_timestamp, last_seen)
         VALUES
            ('" . waf_escape($event_key) . "',
             " . $window_start . ",
             1,
             '" . waf_escape($ip) . "',
             '" . waf_escape($action) . "',
             '" . waf_escape(substr($rule_id, 0, 40)) . "',
             '" . waf_escape(substr($category, 0, 32)) . "',
             " . (int) $score . ",
             '" . waf_escape(waf_log_text($method, 8)) . "',
             '" . waf_escape(waf_log_text(waf_mask_request_url($url, waf_script_name()), 500)) . "',
             '" . waf_escape(waf_log_text($target, 64)) . "',
             '" . waf_escape(waf_log_text($matched, 250)) . "',
             '" . waf_escape(waf_log_text($agent, 250)) . "',
             " . $user_id . ",
             '" . waf_escape(waf_reference()) . "',
             " . $now . ",
             " . $now . ")
         ON DUPLICATE KEY UPDATE
            hit_count = hit_count + 1,
            last_seen = GREATEST(last_seen, " . $now . "),
            score = GREATEST(score, " . (int) $score . ")" . waf_log_reference_set($reference)
    );
}

/**
 * Count a repeated event on the row it already has.
 *
 * Asked before the INSERT, not left to its duplicate branch: InnoDB takes a
 * new id for every INSERT, the ones that end as an update too, so a flood
 * of one event would leave a gap in the ids as long as the flood.
 *
 * @param string $event_key
 * @param int    $window_start
 * @param int    $hits      occurrences to add
 * @param int    $last_seen
 * @param int    $score
 * @param string $reference the newest refusal's reference, '' keeps the row's
 * @return bool false when the event has no row yet
 */
function waf_log_repeat($event_key, $window_start, $hits, $last_seen, $score, $reference)
{
    $updated = @mysqli_query(
        db::$con,
        "UPDATE waf_log SET
            hit_count = hit_count + " . (int) $hits . ",
            last_seen = GREATEST(last_seen, " . (int) $last_seen . "),
            score = GREATEST(score, " . (int) $score . ")" . waf_log_reference_set($reference) . "
         WHERE event_key = '" . waf_escape($event_key) . "' AND window_start = " . (int) $window_start
    );

    return $updated && (mysqli_affected_rows(db::$con) > 0);
}

/**
 * The part of an update of a log row that stores a newer reference.
 *
 * @param string $reference '' keeps the row's own
 * @return string
 */
function waf_log_reference_set($reference)
{
    return ((string) $reference === '') ? '' : ", reference = '" . waf_escape($reference) . "'";
}

/**
 * Terminate the request.
 *
 * Deliberately terse: an attacker learns nothing about which rule fired, and
 * a legitimate visitor caught by a false positive gets something they can
 * quote to support. Sends 429 for rate limiting so well-behaved clients back
 * off instead of retrying immediately.
 *
 * $always is for a refusal that is not the firewall's decision to begin with:
 * the operator's own block list. See the IP list branch of waf_run().
 */
function waf_deny($status, $reference, $always = false)
{
    // Last line of defence for Monitor mode.
    //
    // Every caller already checks $blocking before reaching here, but "every
    // caller" is exactly the kind of invariant that breaks the moment a new
    // branch is added. Monitor mode promises the operator that nothing that
    // the FIREWALL decided will be rejected; that promise is enforced in one
    // place, here, rather than trusted to a dozen call sites.
    if (!$always && waf_mode() !== 'block') {
        return;
    }

    waf_text_log('DENY', waf_client_ip(), array('status' => $status, 'rule' => waf_last_rule(), 'ref' => $reference));

    // A refused request is no AI fetch.
    waf_ai_fetch_state('cancel');

    // The Site API, the MCP server and a script's call read JSON, not a page.
    $answer = function_exists('pg_db_guard_answer_kind') ? pg_db_guard_answer_kind(PHP_SAPI, $_SERVER) : 'html';
    $json = in_array($answer, array('api', 'json'), true);
    $request_id = ($answer === 'api') ? pg_db_guard_request_id() : '';

    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: ' . ($json ? 'application/json' : 'text/html') . '; charset=utf-8');

        if ($answer === 'api') {
            header('X-Request-Id: ' . $request_id);
        }

        header('Cache-Control: no-store, no-cache, must-revalidate');
        waf_send_nosniff();

        if ($status === 429) {
            header('Retry-After: 60');
        }
    }

    // The page says which kind of refusal this was, never the rule or the
    // text it matched: the visitor learns what to do, an attacker nothing
    // about the rule set. A ban names its end.
    $kind = waf_deny_kind($status, waf_last_rule(), waf_last_category());

    // The offence that refused this request placed a ban, or was spared one
    // (a staff address): a placed ban is named, otherwise what refused it.
    if (($kind === 'other') && (waf_last_category() === 'ban')) {
        $kind = waf_ip_in_any(waf_client_ip(), waf_ip_block_entries(waf_ip_lists(true), waf_mode()))
            ? 'ban'
            : waf_deny_kind($status, '', waf_refusal_category());
    }

    $end = ($kind === 'ban') ? waf_ban_end_for(waf_client_ip(), waf_ip_block_expiries(waf_mode() === 'monitor')) : 0;

    list($title, $body) = waf_deny_texts($kind, $end);
    $reference_label = waf_text('Reference');

    if ($json) {
        echo pg_firewall_refusal_json($answer, $status, $body . ' ' . $reference_label . ': ' . $reference, $reference, $request_id);
        exit();
    }

    $body .= waf_deny_form_hint($kind, isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '');

    $page_language = function_exists('lang') ? lang(array('info' => true)) : 'en';

    echo '<!DOCTYPE html><html lang="' . htmlspecialchars($page_language, ENT_QUOTES, 'UTF-8') . '"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<meta name="robots" content="noindex, nofollow">'
       . '<title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title>'
       . '<style>body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;'
       . 'background:#f6f7f9;color:#212529;margin:0;display:flex;min-height:100vh;'
       . 'align-items:center;justify-content:center;padding:1.5rem}'
       . '.b{background:#fff;border:1px solid #dee2e6;border-radius:.75rem;padding:2rem;'
       . 'max-width:34rem;box-shadow:0 .5rem 1rem rgba(0,0,0,.05)}'
       . 'h1{font-size:1.25rem;margin:0 0 .75rem}p{margin:0 0 1rem;line-height:1.6;color:#495057}'
       . 'code{background:#f1f3f5;padding:.2rem .45rem;border-radius:.25rem;font-size:.875rem}'
       . '.l{color:#868e96;font-size:.8125rem;text-transform:uppercase;letter-spacing:.03em}'
       . '</style></head><body><div class="b"><h1>'
       . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1><p>'
       . htmlspecialchars($body, ENT_QUOTES, 'UTF-8') . '</p><p>'
       . '<span class="l">' . htmlspecialchars($reference_label, ENT_QUOTES, 'UTF-8') . '</span> <code>'
       . htmlspecialchars($reference, ENT_QUOTES, 'UTF-8')
       . '</code></p></div></body></html>';

    exit();
}

/**
 * The category of the last logged event other than a ban event: what refused
 * the request when the offence it earned placed a ban (or was spared one)
 * and logged that after it.
 *
 * @param string|null $category the category to remember, or null to read
 * @return string
 */
function waf_refusal_category($category = null)
{
    static $last = '';

    if ($category !== null) {
        $last = (string) $category;
    }

    return $last;
}

/**
 * Which kind of refusal the block page names: 'ban' (the IP list), 'rate'
 * (too many requests), 'country', 'content' (the signature scan), 'bot' (an
 * automated client or attack tool) or 'other' (a wrong key: today's general text)
 * or 'other-429' (the open-at-once cap: today's 429 text).
 *
 * @param int    $status   the HTTP status waf_deny() sends
 * @param string $rule     waf_last_rule()
 * @param string $category waf_last_category()
 * @return string
 */
function waf_deny_kind($status, $rule, $category)
{
    $rule = (string) $rule;
    $category = (string) $category;

    if ($rule === 'concurrent') {
        return 'other-429';
    }

    if ((int) $status === 429) {
        return 'rate';
    }

    if (($rule === 'ip-list') || ($category === 'iplist')) {
        return 'ban';
    }

    if ($category === 'country') {
        return 'country';
    }

    if (in_array($category, array('sqli', 'xss', 'lfi', 'rce', 'protocol'), true)) {
        return 'content';
    }

    if (in_array($category, array('bot', 'tool'), true)) {
        return 'bot';
    }

    return 'other';
}

/**
 * The end of the ban covering this address, as a Unix time; 0 when an entry
 * covering it has no end, or none is found.
 *
 * @param string $ip       the visitor's address
 * @param array  $expiries waf_ip_block_expiries(): entry => end, 0 for none
 * @return int
 */
function waf_ban_end_for($ip, array $expiries)
{
    $end = null;

    foreach ($expiries as $entry => $expires) {
        if (!waf_ip_in_any((string) $ip, array((string) $entry))) {
            continue;
        }

        if ((int) $expires === 0) {
            return 0;
        }

        $end = max((int) $end, (int) $expires);
    }

    return (int) $end;
}

/**
 * The block page's title and sentence for a kind of refusal
 * (waf_deny_kind()). A ban with an end names it in the site's clock time,
 * as the ban shield's page does.
 *
 * @param string $kind waf_deny_kind()
 * @param int    $end  a ban's end as a Unix time, 0 for none
 * @return array array(title, sentence)
 */
function waf_deny_texts($kind, $end = 0)
{
    switch ($kind) {
        case 'ban':
            return array(
                waf_text('Access Paused'),
                ((int) $end > 0)
                    ? waf_text_vars('Your address has been blocked by the site firewall until {var:1}. If you believe this is a mistake, please contact the site owner and quote the reference below.', array(date('Y-m-d H:i T', (int) $end)))
                    : waf_text('Your address has been blocked by the site firewall. If you believe this is a mistake, please contact the site owner and quote the reference below.'),
            );

        case 'rate':
            return array(
                waf_text('Too Many Requests'),
                waf_text('Too many requests came from your address in a short time. Please wait a minute and try again.'),
            );

        case 'country':
            return array(
                waf_text('Not Available in Your Region'),
                waf_text('This site does not accept requests from your country or region. If you believe this is a mistake, please contact the site owner and quote the reference below.'),
            );

        case 'content':
            return array(
                waf_text('Request Blocked'),
                waf_text('Part of what you sent looked like an attack to the site firewall, so it was not accepted. Please reword it and try again, or contact the site owner and quote the reference below.'),
            );

        case 'bot':
            return array(
                waf_text('Automated Access Blocked'),
                waf_text('This request looks like it came from an automated program, which this site does not accept. If you are using an ordinary browser, please contact the site owner and quote the reference below.'),
            );
    }

    // The open-at-once cap keeps its own wording; a wrong key and the rest
    // keep the general one. lang() lives in functions.php, which the router
    // bootstrap does not load; waf_text() falls back to English then.
    if ($kind === 'other-429') {
        return array(
            waf_text('Too Many Requests'),
            waf_text('Too many requests from your address. Please wait a moment and try again.'),
        );
    }

    return array(
        waf_text('Request Blocked'),
        waf_text('This request was blocked by the site firewall. If you believe this is a mistake, please contact the site owner and quote the reference below.'),
    );
}

/**
 * What a person whose form was refused for its content can do about it. The
 * same words whatever was matched, so they tell nothing about the rules.
 *
 * @param string $kind   waf_deny_kind()
 * @param string $method the request's method
 * @return string a sentence with its leading space, or ''
 */
function waf_deny_form_hint($kind, $method)
{
    if (($kind !== 'content') || (strtoupper((string) $method) !== 'POST')) {
        return '';
    }

    return ' ' . waf_text('What you typed is usually still in the form when you go back in your browser. If it contains code, send the code as a picture or a file instead.');
}

/**
 * Translate a string if the language layer is loaded, otherwise return it
 * unchanged.
 *
 * This file is included from router.php, which never loads functions.php, so
 * lang() cannot simply be called. Every user-visible string in the firewall
 * goes through here so the block page is Turkish for a Turkish visitor when
 * the request came through init.php, and still renders (in English) when it
 * did not.
 */
/**
 * User agent for requests this installation makes to other servers.
 *
 * Pinegrap sent no User-Agent header at all on its licence checks, update
 * checks and gateway calls. Any Pinegrap site whose own firewall was armed
 * therefore classified those requests as "no user agent" and rejected them —
 * the software was blocking itself, and the symptom was a licence server
 * that appeared to be unreachable.
 *
 * Deliberately contains no "bot", "crawler" or client-library token, so it
 * classifies as an ordinary visitor: identified, but claiming no privilege
 * and still subject to rate limiting like anything else.
 */
function pinegrap_user_agent()
{
    $version = defined('VERSION') ? VERSION : '';
    $host = defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '';

    return 'Pinegrap' . ($version !== '' ? '/' . $version : '')
        . ($host !== '' ? ' (+' . $host . ')' : '');
}

/**
 * Paths that are served to everyone, whatever the bot policy says.
 *
 * robots.txt is the file that tells a crawler what it may not crawl. Refusing
 * to hand it over is self-defeating: the crawler cannot learn the rule it was
 * about to break, so it carries on guessing. The log for one site showed
 * exactly this — AhrefsBot, SemrushBot and DotBot being turned away from
 * /robots.txt over and over, each time losing the chance to be told to leave.
 *
 * .well-known/ carries ACME certificate renewal. Blocking it does not fail
 * loudly; it fails in ninety days, when the certificate expires and the whole
 * site goes down with it.
 *
 * Rate limiting and the IP block list still apply. This exempts a path from
 * BOT POLICY, not from abuse protection.
 */
function waf_path_is_always_served()
{
    return waf_path_is_always_served_for(
        waf_script_name(),
        isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : ''
    );
}

/**
 * The rule of waf_path_is_always_served() for a given request.
 *
 * Only router.php answers robots.txt and .well-known/ (a file on disk there
 * never reaches PHP). Any other script is asked by its own name: PATH_INFO
 * is the caller's to write, and /custom_form.php/.well-known/x ran the form
 * with the bot policy and the country restriction skipped.
 *
 * @param string $script      the running script's file name (waf_script_name())
 * @param string $request_uri the request's REQUEST_URI
 * @return bool
 */
function waf_path_is_always_served_for($script, $request_uri)
{
    if ($script !== 'router.php') {
        return false;
    }

    $url = strtolower((string) $request_uri);

    if ($url === '') {
        return false;
    }

    $question = strpos($url, '?');

    if ($question !== false) {
        $url = substr($url, 0, $question);
    }

    if (substr($url, -11) === '/robots.txt' || $url === 'robots.txt') {
        return true;
    }

    return (strpos($url, '/.well-known/') !== false);
}

/**
 * Is this a call to health.php, the address uptime monitors poll?
 *
 * A monitor is a generic HTTP client - curl, a language's HTTP library, a
 * hosting panel's checker, often with no user agent at all - and runs from
 * wherever its provider does. With "block unknown bots" on, or a country
 * restriction that leaves the monitor's country out, every check was refused
 * with 403 and a site that was up was reported down. The answer carries
 * nothing a page of the site does not show already (up, in maintenance, or
 * the general job stalled), so the bot policy and the country restriction
 * leave it alone, as they leave robots.txt. The IP block list, the attack
 * tool check and the rate limits still apply.
 *
 * Asked of the script that runs, not of the path. health.php is a file in the
 * software directory and monitors call it by that address, so the server
 * always runs it by name; a path that only mentions it
 * (/x/health.php/y, which IIS hands to router.php) is not a call to it and
 * must not carry the exemption to whatever router.php serves.
 *
 * @param string|null $script the running script's file name; null reads it
 *                            from the request (waf_script_name())
 * @return bool
 */
function waf_is_health_request($script = null)
{
    if ($script === null) {
        $script = waf_script_name();
    }

    return ($script === 'health.php');
}

/**
 * Is this request a service's sign-in server reading the site's OAuth client
 * metadata (connect_client.php, the client ID document an MCP server's
 * sign-in fetches)? Asked of the running script, never the path, like
 * waf_is_health_request(). The document is public and the same for
 * everybody; the fetcher's name is whatever its HTTP library sends, from
 * wherever the service runs, so the bot policy and the country restriction
 * would refuse it. The IP list and the rate limits still apply.
 *
 * @param string|null $script the running script (null: this request's)
 * @return bool
 */
function waf_is_client_metadata_request($script = null)
{
    if ($script === null) {
        $script = waf_script_name();
    }

    return ($script === 'connect_client.php');
}

/**
 * Is this request another Pinegrap installation calling in?
 *
 * Used for visitor tracking, NOT for access control. The distinction matters:
 *
 *   - It is automated traffic, so counting it as a visitor is simply wrong.
 *     A licence server called by fifty sites every few hours would otherwise
 *     report thousands of daily "visitors" that are all itself.
 *
 *   - It is not privileged. A user agent is a claim anyone can type, so this
 *     never skips rate limiting or any rule. Only a crawler whose address
 *     proves its name skips the rate limits (waf_bot_rate_exempt()), and a
 *     Pinegrap installation has no such proof.
 */
function waf_is_pinegrap_client()
{
    if (empty($_SERVER['HTTP_USER_AGENT'])) {
        return false;
    }

    return (stripos($_SERVER['HTTP_USER_AGENT'], 'Pinegrap/') !== false);
}

function waf_text($string)
{
    if (function_exists('lang')) {
        return lang($string);
    }

    return $string;
}

/**
 * waf_text() with {var:N} placeholders, filled after translation.
 *
 * @param string $string the English text
 * @param array  $vars   the values, {var:1} first
 * @return string
 */
function waf_text_vars($string, array $vars)
{
    if (function_exists('lang')) {
        return lang(array('string' => $string, 'vars' => $vars));
    }

    foreach (array_values($vars) as $n => $value) {
        $string = str_replace('{var:' . ($n + 1) . '}', (string) $value, $string);
    }

    return $string;
}

/**
 * Stable reference for this request.
 *
 * Generated once and reused, so the code printed on the block page is the
 * same one stored on the log row. It used to be computed fresh at deny time
 * and never written anywhere, which meant the visitor was handed a code the
 * operator had no way to look up — the one piece of information the page
 * exists to convey was useless to both of them.
 */
function waf_reference()
{
    static $reference = null;

    if ($reference === null) {
        $reference = strtoupper(substr(
            sha1(waf_client_ip() . '|' . microtime(true) . '|' . mt_rand()),
            0,
            12
        ));
    }

    return $reference;
}


/* ─────────────────────────────────────────────────────────────────────────
   EXEMPTIONS
   ───────────────────────────────────────────────────────────────────────── */

/**
 * Whether a user row has work in the control panel: an administrator,
 * designer or manager (role below 3), or a role-3 user given a panel area
 * (contacts, visitors, ecommerce, forms, calendars, campaigns, ecommerce
 * reports, the ERP or the workspace) or edit rights on a folder.
 *
 * Pure: the row and the folder answer come from the caller, so the rule has
 * one copy that the firewall, the CAPTCHA and the login region all ask.
 *
 * @param array $user_row        A row of the user table
 * @param bool  $has_edit_folder Whether the user may edit at least one folder
 * @return bool
 */
function waf_panel_access_from_row($user_row, $has_edit_folder)
{
    if (!is_array($user_row) || !isset($user_row['user_role'])) {
        return false;
    }

    if ((int) $user_row['user_role'] < 3) {
        return true;
    }

    foreach (array('user_manage_contacts', 'user_manage_visitors', 'user_manage_ecommerce',
                   'user_manage_forms', 'user_manage_calendars', 'user_manage_emails') as $key) {
        if (isset($user_row[$key]) && ((string) $user_row[$key] === 'yes')) {
            return true;
        }
    }

    foreach (array('manage_ecommerce_reports', 'manage_erp', 'manage_workspace') as $key) {
        if (!empty($user_row[$key])) {
            return true;
        }
    }

    return (bool) $has_edit_folder;
}

/**
 * Whether the signed-in session belongs to staff: someone with work in the
 * control panel (waf_panel_access_from_row()). The site's own members are
 * not staff, whatever their account holds.
 *
 * Staff are exempt from the signature scan, the rate limits, the concurrency
 * ceiling, the CAPTCHA and the form submission limits; a member signed in
 * through a form's auto-registration is not, or signing in would be the way
 * around every one of them.
 *
 * For the scan this is a correctness requirement: region saves
 * (save_region_content.php), dynamic regions, custom styles and hook code are
 * literally HTML, JavaScript and SQL, written by people whose work it is.
 *
 * One user query and, for role 3, one folder query per account and request.
 * Fails closed: no session, no connection or no row is not staff.
 *
 * @return bool
 */
function waf_user_is_staff()
{
    $user_id = isset($_SESSION['sessionuserid']) ? (int) $_SESSION['sessionuserid'] : 0;

    if ($user_id <= 0) {
        return false;
    }

    return waf_user_id_is_staff($user_id);
}

/**
 * Whether an account has work in the control panel (waf_panel_access_from_row()).
 *
 * One user query and, for role 3, one folder query per account and request.
 * Without a connection, or when the query fails, nothing is known yet: the
 * answer is "no" for now but is not kept, so a later call can still find
 * staff.
 *
 * @param int $user_id
 * @return bool
 */
function waf_user_id_is_staff($user_id)
{
    static $cache = array();

    $user_id = (int) $user_id;

    if ($user_id <= 0) {
        return false;
    }

    // Keyed by account: a form's auto-registration signs a visitor in partway
    // through a request.
    if (isset($cache[$user_id])) {
        return $cache[$user_id];
    }

    if (!isset(db::$con) || !db::$con) {
        return false;
    }

    $result = @mysqli_query(db::$con, "SELECT * FROM user WHERE user_id = '" . $user_id . "' LIMIT 1");

    if (!$result) {
        return false;
    }

    $row = @mysqli_fetch_assoc($result);

    if (!is_array($row)) {
        $cache[$user_id] = false;

        return false;
    }

    $has_edit_folder = false;

    if (!waf_panel_access_from_row($row, false)) {
        $acl = @mysqli_query(db::$con, "SELECT aclfolder_user FROM aclfolder WHERE aclfolder_user = '" . $user_id . "' AND aclfolder_rights = '2' LIMIT 1");
        $has_edit_folder = ($acl && (@mysqli_num_rows($acl) > 0));
    }

    $cache[$user_id] = waf_panel_access_from_row($row, $has_edit_folder);

    return $cache[$user_id];
}

/**
 * How long a staff sign-in keeps its address out of the automatic ban, in
 * seconds: a day. Long enough to cover a working day on one address, short
 * enough that an address a staff member once used on a journey does not stay
 * unbannable for a month: a token's address follows its activity (the
 * last-used stamp writes the request's address), so a day after the device
 * left an address the address is nobody's.
 *
 * @return int
 */
function waf_staff_address_window()
{
    return 86400;
}

/**
 * Has a member of staff signed in from this address, or used a session from
 * it, within the last day?
 *
 * The session answers for the browser that holds it; this answers for the
 * address when the session is not there to ask: the operator's other
 * browser, a tab on the other host name, a page view the session cookie did
 * not reach. The operator's own anonymous page view banned the address they
 * were working from, and no exemption could see them. auth_tokens keeps a
 * row per sign-in with the address the firewall resolved, refreshed with
 * every activity stamp, so the question is one query, asked once per
 * ten-minute slot when a ban is otherwise due; the table has no index on the
 * address, which is affordable at that rate.
 *
 * For IPv6 the ban names the /64, so every address of the block is asked
 * about (the stored text of an address has more than one spelling, so the
 * block is told in PHP). Staff with a panel role are read first, so no
 * number of member sign-ins from the same address can push them past the
 * cap; a role-3 user made staff by a panel area or folder rights is found
 * among the rest (waf_user_id_is_staff()), and a member spares nothing.
 * Only a website session counts (kind, 11.0.352): a token an application holds
 * for a staff member comes from the application's own address. Before that
 * step the column is not there, the database says so (1054) and the question
 * is asked again without it: this file has no schema cache to ask first.
 * Fails closed: no table, no row or a query error is "no".
 *
 * @param string $ip the visitor's address (waf_client_ip())
 * @return bool
 */
function waf_address_has_staff_sign_in($ip)
{
    if (!isset(db::$con) || !db::$con || !waf_is_ip($ip)) {
        return false;
    }

    $subject = waf_ip_subject($ip);
    $since   = time() - waf_staff_address_window();

    $where = ($subject === $ip)
        ? "t.ip_address = '" . waf_escape($ip) . "'"
        : "t.ip_address LIKE '%:%'";

    $sql = "SELECT DISTINCT t.user_id, t.ip_address, u.user_role
         FROM auth_tokens t
         INNER JOIN user u ON u.user_id = t.user_id
         WHERE " . $where . "
           AND (t.created_at > " . $since . " OR t.last_used_at > " . $since . ")";
    $tail = " ORDER BY u.user_role ASC LIMIT 500";

    $result = @mysqli_query(db::$con, $sql . " AND t.kind = 'web'" . $tail);

    if (!$result && (mysqli_errno(db::$con) === 1054)) {
        $result = @mysqli_query(db::$con, $sql . $tail);
    }

    if (!$result) {
        return false;
    }

    $seen = array();

    while ($row = @mysqli_fetch_assoc($result)) {
        if ($subject !== $ip && waf_ip_subject((string) $row['ip_address']) !== $subject) {
            continue;
        }

        $user_id = (int) $row['user_id'];

        if ($user_id <= 0 || isset($seen[$user_id])) {
            continue;
        }

        $seen[$user_id] = true;

        if (waf_user_id_is_staff($user_id)) {
            return true;
        }
    }

    return false;
}

/**
 * REST API endpoints. Their whole purpose is to be called by scripts, so the
 * generic-HTTP-client bot class must not apply to them. They authenticate
 * with their own key/secret and are still rate limited. The MCP server and the
 * OAuth server are called the same way - by an AI application's backend,
 * often from addresses it shares with every other site it connects to - and
 * count their callers the same way: per application, per token, and per
 * address for registrations (includes/mcp/, includes/oauth/). The workspace
 * calendar address (workspace_ical.php) is read by a calendar service's
 * servers - Google's, Microsoft's, Apple's - with the token in the address
 * as its credential, under whatever user agent that service sends, from
 * whichever country it runs in. A product feed (feed.php) is read the same
 * way by a shopping platform's fetcher, with its token in the address. A
 * marketplace's servers post order packages to marketplace_webhook.php with
 * the key they were given in a header, under no browser's user agent, and a
 * payment service's servers post its events to payment_callback.php signed
 * with the endpoint's secret; a carrier label service's servers post parcel
 * statuses to carrier_webhook.php with a secret key in the address, and a
 * mail sending service's servers post bounce and complaint reports to
 * mail_webhook.php the same way; GitHub's servers post a linked
 * repository's events to github_webhook.php signed with the link's secret,
 * and Meta's servers verify and post a WhatsApp account's events to
 * whatsapp_webhook.php signed with its app secret; Twilio's servers post a
 * customer's SMS to sms_webhook.php signed with the account's auth token;
 * eBay's servers prove and post account deletion notices to
 * ebay_account_deletion.php signed with eBay's own key.
 * Fediverse servers post signed activities
 * to ap_inbox.php from wherever they run, under their own software's name,
 * counted on the inbox's own allowance (waf_handle_rate_ap_inbox()). The
 * ShipWorks client posts to shipworks.php with a password the sign-in
 * throttle counts, one call per order it downloads or ships, from a
 * warehouse's address; a guest room's page posts to workspace_guest.php
 * every few seconds with the room's token, which the endpoint's own limits
 * and its wrong-token offence guard. Both were counted on the allowance
 * sized for a sign-in screen and banned from it.
 */
/**
 * Is this a call to the REST API?
 *
 * Asked of the request, not of the file that ended up running it. The two are
 * not the same here: web.config rewrites anything that does not resolve to a
 * file on disk to router.php, and IIS treats /integration.php/products/138 as
 * one of those - one extra path segment (/integration.php/meta) resolves to the
 * file, two do not. So the endpoint's own URLs arrive with SCRIPT_NAME set to
 * router.php, and every check that asked what script was running got the wrong
 * answer for exactly the shape the API uses most: reading and writing one
 * product. Those calls were then blocked as unknown bots, because a client that
 * sends no user agent, or sends "python-requests", is what an integration looks
 * like, and the exemption that exists for it was never reached.
 *
 * So the script the server resolved answers first, and the request path is
 * consulted only when that script is router.php - the rewrite above. The path
 * is read without the query string, decoded once the way the server decodes
 * it, refused when it holds a dot segment, and read as its first segment that
 * names a PHP file. That is what makes it safe to trust: /index.php/
 * integration.php/x and /index.ph%70/integration.php/x run index.php and
 * answer index.php here as well, so an exemption cannot be claimed by
 * appending the endpoint's name to some other request. See waf_is_excluded()
 * for the same rule and the bypass that taught it.
 */
function waf_is_api_request()
{
    static $answer = null;

    if ($answer === null) {
        $names = array('integration.php', 'api.php', 'mcp.php', 'mcp_compact.php', 'oauth.php', 'workspace_ical.php', 'feed.php', 'marketplace_webhook.php', 'workspace_guest.php', 'payment_callback.php', 'carrier_webhook.php', 'mail_webhook.php', 'ap_inbox.php', 'flow_start.php', 'github_webhook.php', 'whatsapp_webhook.php', 'sms_webhook.php', 'ebay_account_deletion.php');

        // ShipWorks is spared the counters sized for a sign-in screen only
        // while the sign-in throttle counts its password; with the throttle
        // off, those counters are what bounds a password guess against it.
        if (waf_schema_ready() && ((int) waf_setting('login_throttle', 1) === 1)) {
            $names[] = 'shipworks.php';
        }

        $answer = waf_request_names_script($names);
    }

    return $answer;
}

/**
 * Is this a call to api.php?
 *
 * The endpoint the site's own pages talk to: the store's product, cart,
 * shipping and instalment calls, the live chat's polling, and the control
 * panel's own XHR. It has its own per address allowance - see
 * waf_handle_rate_api() - rather than the one sized for sign-in screens.
 */
function waf_is_site_api_request()
{
    static $answer = null;

    if ($answer === null) {
        $answer = waf_request_names_script(array('api.php'));
    }

    return $answer;
}

/**
 * Does this request name one of these scripts?
 *
 * The resolved script first, then the path, for the rewrite described above.
 */
function waf_request_names_script($names)
{
    return waf_names_script_in(
        isset($_SERVER['SCRIPT_NAME']) ? (string) $_SERVER['SCRIPT_NAME'] : '',
        isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '',
        $names);
}

/**
 * Does a request for this script and this address name one of these scripts?
 *
 * The script the server resolved answers. Only when that is router.php - the
 * IIS rewrite of an address with more than one segment after the endpoint -
 * is the request path read (waf_request_path_decoded()), and then its first
 * segment that names a PHP file answers. Anything else in the path is the
 * caller's PATH_INFO and names nothing.
 *
 * @param string   $script_name SCRIPT_NAME
 * @param string   $request_uri REQUEST_URI
 * @param string[] $names       script file names, lower case
 * @return bool
 */
function waf_names_script_in($script_name, $request_uri, $names)
{
    // Without case, for the reason waf_script_name_from() gives: /API.php
    // runs api.php on IIS, and was spared the api.php allowance.
    $script = strtolower(basename((string) $script_name));

    if (in_array($script, $names, true)) {
        return true;
    }

    if ($script !== 'router.php') {
        return false;
    }

    foreach (explode('/', strtolower(waf_request_path_decoded($request_uri))) as $segment) {

        if (substr($segment, -4) === '.php') {
            return in_array($segment, $names, true);
        }
    }

    return false;
}

/**
 * The path of a request address the way the server reads it before choosing a
 * script: without the query string, percent-decoded once (index.ph%70 is
 * index.php, %2F is a slash) and with backslashes as slashes, as IIS reads
 * them. A path with a "." or ".." segment returns '': the server resolves
 * those before it chooses the script, so the written path is not the one
 * that runs, and it is not matched at all.
 *
 * @param string $request_uri REQUEST_URI
 * @return string
 */
function waf_request_path_decoded($request_uri)
{
    $path = (string) $request_uri;
    $question = strpos($path, '?');

    if ($question !== false) {
        $path = substr($path, 0, $question);
    }

    $path = str_replace('\\', '/', rawurldecode($path));

    foreach (explode('/', $path) as $segment) {

        if ($segment === '.' || $segment === '..') {
            return '';
        }
    }

    return $path;
}

/**
 * The path an operator's excluded path is matched against: the script the
 * request runs, never what the caller wrote after it.
 *
 * For any script but router.php that is SCRIPT_NAME. The server has already
 * decoded it, resolved its dot segments and split PATH_INFO off, so neither
 * /index.ph%70/iyzico_callback nor /iyzico_callback/../index.php can put an
 * excluded name into it. It is still cut at its first PHP segment, for a
 * server set up to leave PATH_INFO in it. Only router.php - an address the
 * router serves, or the IIS rewrite - is matched by the request path, read
 * the way the server reads it (waf_request_path_decoded()) and cut at its
 * first PHP segment; with a dot segment it is '' and matches nothing.
 *
 * @param string $script_name SCRIPT_NAME
 * @param string $request_uri REQUEST_URI
 * @return string
 */
function waf_exclusion_path($script_name, $request_uri)
{
    $script_name = (string) $script_name;
    $base = basename($script_name);

    if ($base !== '' && $base !== 'router.php') {
        return waf_path_to_script($script_name);
    }

    return waf_path_to_script(waf_request_path_decoded($request_uri));
}

/**
 * A request path cut after the first segment that names a PHP file - the
 * script the server runs - so that PATH_INFO behind it is not part of it.
 * A path with no such segment (an address the router serves) is returned
 * whole. Case-insensitive, for IIS.
 *
 * @param string $path decoded, without the query string
 * @return string
 */
function waf_path_to_script($path)
{
    $kept = array();

    foreach (explode('/', (string) $path) as $segment) {
        $kept[] = $segment;

        if (strtolower(substr($segment, -4)) === '.php') {
            break;
        }
    }

    return implode('/', $kept);
}

/**
 * Does this entry of the operator's excluded paths cover the request?
 *
 * The path of the script the server resolved is matched anywhere in it: the
 * caller does not choose it. An address router.php serves is the caller's
 * own text, so there an entry that begins with "/" has to stand at the start
 * of the path, counted from the site's root: on a site in a subfolder the
 * folder is taken off the address first, and off an entry typed with the
 * whole folder. Everything that begins with the entry is covered ("/shop"
 * covers "/shopping", "/shop/" does not). An entry without a leading slash
 * is matched anywhere in the address. Letter case never counts.
 *
 * @param string $script_name SCRIPT_NAME
 * @param string $request_uri REQUEST_URI
 * @param string $folder      the site's folder with its slashes (PATH), '/' at the root
 * @param string $pattern     one entry
 * @return bool
 */
function waf_excluded_path_covers($script_name, $request_uri, $folder, $pattern)
{
    $path = waf_exclusion_path($script_name, $request_uri);
    $pattern = (string) $pattern;

    if ($path === '' || $pattern === '') {
        return false;
    }

    $base = basename((string) $script_name);

    if ($pattern[0] !== '/' || ($base !== '' && $base !== 'router.php')) {
        return stripos($path, $pattern) !== false;
    }

    return stripos(waf_path_without_folder($path, $folder), waf_path_without_folder($pattern, $folder)) === 0;
}

/**
 * A path counted from the site's root: without the folder the site is
 * installed in, and with its leading slash. A path that does not begin with
 * the whole folder, closing slash included, is returned as it is.
 *
 * @param string $path
 * @param string $folder the site's folder with its slashes, '/' at the root
 * @return string
 */
function waf_path_without_folder($path, $folder)
{
    $folder = rtrim((string) $folder, '/');

    if ($folder === '' || stripos($path, $folder . '/') !== 0) {
        return $path;
    }

    return (string) substr($path, strlen($folder));
}

/**
 * Operator-defined path exclusions.
 *
 * The realistic need is payment gateway callbacks: a 3-D Secure return posts
 * a large opaque blob that can trip a signature by coincidence, and losing
 * that request loses a paid order.
 */
function waf_is_excluded()
{
    $patterns = waf_parse_list(waf_setting('waf_exclusions', ''));

    if (!$patterns) {
        return false;
    }

    // Match against the PATH only, never the query string.
    //
    // Matching the whole request URI was a bypass of the entire firewall:
    // the pattern can be put in a query parameter by anyone. With "api2"
    // excluded, a request for
    //
    //     /hesabim?x=1&foo=api2&q=' OR 1=1--
    //
    // matched the exclusion and skipped every check — signature scanning,
    // rate limiting, the IP block list, all of it. An exclusion has to name
    // something the caller cannot append at will, and the path is that.
    //
    // A consequence worth knowing: a feed cannot be excluded by its query
    // parameter (?rss=true), because that is exactly the string an attacker
    // would append. Excluding a feed means excluding its path.
    //
    // The path matched is the script the server resolved, not the address
    // as written. What follows the script is PATH_INFO, which the caller
    // writes as freely as a query string: with "iyzico_callback" excluded,
    // /index.php/iyzico_callback ran index.php with no firewall at all - the
    // sign-in screen, a banned address, any payload. Cutting the written
    // address at its first ".php" segment was not enough either, because the
    // server decodes it and resolves its dot segments before it chooses the
    // script: /index.ph%70/iyzico_callback, /index.php%2Fiyzico_callback and
    // /iyzico_callback/../index.php all run index.php. The request path
    // counts only for an address router.php serves, decoded the same way
    // (waf_exclusion_path()).
    //
    // On such an address an entry that begins with "/" counts from the
    // site's root only (waf_excluded_path_covers()).
    $script_name = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '';
    $request_uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
    $folder = defined('PATH') ? PATH : '/';

    $script = waf_script_name();

    foreach ($patterns as $pattern) {
        if ($pattern === '') {
            continue;
        }

        if ($script !== '' && strcasecmp($script, $pattern) === 0) {
            return true;
        }

        if (waf_excluded_path_covers($script_name, $request_uri, $folder, $pattern)) {
            return true;
        }
    }

    return false;
}


/* ─────────────────────────────────────────────────────────────────────────
   MAIN ENTRY POINT
   ───────────────────────────────────────────────────────────────────────── */

/**
 * Was this run reached over the web? Not on the command line, and with a
 * remote address, which a scheduled task invoked by any SAPI does not have.
 *
 * @param array  $server $_SERVER
 * @param string $sapi   PHP_SAPI
 * @return bool
 */
function waf_is_web_request(array $server, $sapi)
{
    return ($sapi !== 'cli' && !empty($server['REMOTE_ADDR']));
}

/**
 * Which list answers this request before any inspection.
 *
 * The order is the rule: the allow list ('allow', served), the operator's
 * block list ('block', refused), then the excluded paths ('exclude', served
 * without the bot policy, the country restriction, the rate limits or the
 * signature scan). A blocked address is refused on an excluded path too;
 * a caller the block list would cover goes on the allow list. Each argument
 * is a callable asked only when the ones before it said no.
 *
 * @return string 'allow', 'block', 'exclude' or 'inspect'
 */
function waf_list_gate($allowed, $blocked, $excluded)
{
    if (call_user_func($allowed)) {
        return 'allow';
    }

    if (call_user_func($blocked)) {
        return 'block';
    }

    if (call_user_func($excluded)) {
        return 'exclude';
    }

    return 'inspect';
}

/**
 * Run the firewall.
 *
 * Called twice per request from two different bootstraps:
 *
 *   'router' - router.php, before the request is dispatched. The session has
 *              not started yet, so only checks that do not depend on who the
 *              visitor is run here.
 *   'init'   - init.php, after session_start(). Content inspection happens
 *              here because only now can an authenticated designer be told
 *              apart from an anonymous attacker.
 *
 * Every stage is individually latched, so the second call repeats nothing.
 */
function waf_run($stage = 'init')
{
    static $done = array();

    // The whole body is wrapped: a firewall must never be the reason a page
    // 500s. Any unexpected condition means the request proceeds unfiltered.
    try {
        if (!isset(db::$con) || !db::$con) {
            return;
        }

        // ── Not an HTTP request at all ───────────────────────────────────
        //
        // Scheduled tasks run the same scripts from the command line, where
        // there is no remote address, no URL and no user agent. The firewall
        // has nothing to judge and no one to judge it against, so every cron
        // run was being recorded as an anonymous client with no user agent —
        // a run every five minutes producing a steady drip of "would block"
        // entries that looked like an attack and buried the real ones.
        //
        // The Host header plays no part: an HTTP/1.0 request may leave it
        // out and the web server still answers it from its default site.
        if (!waf_is_web_request($_SERVER, PHP_SAPI)) {
            return;
        }

        // Never interfere with the installer or an unconfigured site.
        if (defined('INSTALLING') || waf_script_name() === 'install') {
            return;
        }

        // First request back after a database outage: record it before the
        // mode check, because an outage is a fact about the installation
        // rather than a security decision, and the operator needs it in the
        // log whatever the firewall's mode. See includes/db_guard.php.
        if (function_exists('pg_db_guard_log_recovery')) {
            pg_db_guard_log_recovery();
        }

        $mode = waf_mode();

        // Before the off switch, not after: the mirror has to learn that the
        // firewall was turned off, and only a request that still runs can
        // teach it. Refreshed with no block lines in that case, so the
        // pre-database guard stops rejecting within one request rather than
        // when the mirror expires six hours later. Cheap - throttled by the
        // mirror's own mtime.
        waf_ban_shield_refresh();

        // Events the pre-database guard recorded while it had no database.
        // Written before the mode check for the same reason the outage record
        // is: they are facts about what happened, not decisions to be made.
        waf_shield_drain();

        // A proxy in front of the site that is not listed, seen by a signed-in
        // staff request: kept for the settings screen and the dashboard, and
        // not counted while it stands. Before the off switch, because the
        // finding is a fact about the installation, and only at init, where
        // the session tells staff apart.
        if ($stage === 'init' && empty($done['unlisted_proxy'])) {
            $done['unlisted_proxy'] = true;
            waf_unlisted_proxy_record();
        }

        // The Enable Firewall checkbox is an absolute off switch. Nothing
        // below this line runs when it is unticked — no bot filtering, no
        // signature scanning, no rate limiting, no logging.
        //
        // An earlier version kept the bot filter alive here on the grounds
        // that "Block Unknown Bots" predates the firewall and has its own
        // switch. That was wrong, and it cost a production outage: turning
        // the firewall off did not stop it blocking, so an operator
        // debugging a false positive had no way to make the blocking stop.
        // A switch that does not switch anything off is worse than no switch.
        if ($mode === 'off') {
            return;
        }

        $blocking = ($mode === 'block');
        $ip = waf_client_ip();

        if (empty($done['external'])) {
            $done['external'] = true;
            waf_record_external(waf_detect_external());
        }

        // ── Allow list, block list, then the excluded paths ──────────────
        // The allow list wins over everything: an operator who has
        // allow-listed their office must not be able to lock themselves out
        // by tuning a rule badly. The block list comes next and holds on
        // every path, an excluded one included, as the pre-database shield
        // already does; an exclusion only skips the inspections below.
        //
        // The hand-written entries are enforced in Monitor mode too, and this
        // is the one rule here that is. Monitor mode means "do not let the
        // firewall start rejecting people on its own judgement while I
        // watch"; it does not mean "release the addresses I banned". The
        // entries the operator typed are their data, and an address that
        // earned a place on it does not become acceptable because the
        // operator switched the mode to look at something else: banning an
        // address by hand WHILE observing depends on it.
        //
        // The firewall's own automatic bans are its judgement, so Monitor
        // mode does not enforce them (waf_ip_is_blocked() through
        // waf_ip_block_entries()): an operator who switched to Monitor to
        // find out what refused them stayed shut out until the ban ended.
        // Their rows stay and apply again in Block mode.
        //
        // The off switch still switches it off: with the firewall disabled
        // this function returns above, and waf_ban_shield_refresh() writes a
        // mirror with no block lines, so the pre-database guard stops too.
        //
        // check_banned_ip_addresses() has always worked this way, outside the
        // firewall entirely. This makes the main path agree with it.
        //
        // Latched once per request: a later stage asks only the allow list
        // and the exclusion again.
        $check_block = empty($done['iplist']);
        $done['iplist'] = true;

        $gate = waf_list_gate(
            function () use ($ip) {
                return waf_ip_is_allowed($ip);
            },
            function () use ($ip, $check_block) {
                return $check_block && waf_ip_is_blocked($ip);
            },
            'waf_is_excluded'
        );

        if ($gate === 'block') {
            waf_log_event('block', 'ip-list', 'iplist', 10, 'REMOTE_ADDR', $ip);
            waf_deny(403, waf_reference(), true);
        }

        if ($gate !== 'inspect') {
            return;
        }

        // ── Bot classification ───────────────────────────────────────────
        if (empty($done['bot'])) {
            $done['bot'] = true;
            waf_handle_bot($ip, $blocking);
        }

        // ── Country restriction ──────────────────────────────────────────
        // After the bot classification, which is what proves a search engine
        // crawler is one. Off unless the operator chose countries.
        if (empty($done['country'])) {
            $done['country'] = true;
            waf_handle_country($blocking);
        }

        // ── Rate limiting ────────────────────────────────────────────────
        // The limits are latched separately on purpose.
        //
        // The global limit is generous, so it runs at the router stage and
        // covers get_file.php, which never reaches init.php. The price: a
        // routed page or file is counted before the session starts, and the
        // latch keeps the init stage from asking again, so the staff
        // exemption in waf_handle_rate_global() reaches only directly
        // requested scripts (api.php, save_region_content.php, the panel). A
        // signed-in designer hard-reloading a media-heavy page can meet the
        // wall: 429 until the clock minute ends, no offence, no ban. Kept so:
        // sparing sub-resource fetches would drop the only per-address cap on
        // file fetches (get_file.php is counted nowhere else) for any client
        // claiming Sec-Fetch-Dest: image, and the backstop that keeps such a
        // fetch of a sign-in screen counted at all; a staff-address exemption
        // would uncap a whole office address for a day.
        //
        // The sensitive limit is much tighter and exempts signed-in staff,
        // which only the session can tell, and the session exists only at the
        // init stage. A directly requested script (save_region_content.php,
        // custom_form.php) gets the init pass alone anyway; latched at the
        // router stage, the check would count a routed POST, a form posted to
        // a page address, as anonymous whoever sent it.
        //
        // The api.php limit is the sensitive one's counterpart for the endpoint
        // the site's own pages talk to, and exempts staff for the same reason,
        // so it belongs at the same stage. Exactly one of the two ever counts a
        // given request: the sensitive counter steps aside for api.php.
        if (waf_setting('waf_rate_limit', 1)) {
            if (empty($done['rate_global'])) {
                $done['rate_global'] = true;
                waf_handle_rate_global($ip, $blocking);
            }

            if ($stage === 'init' && empty($done['rate_sensitive'])) {
                $done['rate_sensitive'] = true;
                waf_handle_rate_sensitive($ip, $blocking);
            }

            if ($stage === 'init' && empty($done['rate_api'])) {
                $done['rate_api'] = true;
                waf_handle_rate_api($ip, $blocking);
            }

            if ($stage === 'init' && empty($done['rate_beacon'])) {
                $done['rate_beacon'] = true;
                waf_handle_rate_beacon($ip, $blocking);
            }

            if ($stage === 'init' && empty($done['rate_queue_status'])) {
                $done['rate_queue_status'] = true;
                waf_handle_rate_queue_status($ip, $blocking);
            }

            if ($stage === 'init' && empty($done['rate_form_values'])) {
                $done['rate_form_values'] = true;
                waf_handle_rate_form_values($ip, $blocking);
            }

            if ($stage === 'init' && empty($done['rate_ap_inbox'])) {
                $done['rate_ap_inbox'] = true;
                waf_handle_rate_ap_inbox($ip, $blocking);
            }

            // The ceiling on open requests belongs with the sensitive limit:
            // same stage, same exemptions, same switch.
            if ($stage === 'init' && empty($done['inflight'])) {
                $done['inflight'] = true;
                waf_handle_inflight($ip, $blocking);
            }
        }

        // ── Signature inspection ─────────────────────────────────────────
        // Init stage only: the session is what distinguishes a designer
        // saving markup from an attacker sending the same bytes. Staff alone
        // are spared; a signed-in member is read like any visitor.
        if ($stage === 'init'
            && empty($done['scan'])
            && waf_setting('waf_signature_scan', 1)
        ) {
            $done['scan'] = true;

            if (!waf_user_is_staff()) {
                waf_handle_scan($ip, $blocking);
            }
        }

        if (empty($done['sweep'])) {
            $done['sweep'] = true;
            waf_sweep();
        }

    } catch (Exception $e) {
        return;
    } catch (Error $e) {
        // PHP 7+ throwables. Harmless on PHP 5 because the block is simply
        // never reached - "Error" is just an unmatched class name there.
        return;
    }
}

/**
 * Bot policy.
 *
 * Order matters and is the main fix over the previous implementation:
 * tooling is judged before the allow list, so appending "googlebot" to a
 * scanner's user agent no longer grants it a free pass.
 */
function waf_handle_bot($ip, $blocking, $legacy_only = false)
{
    $agent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
    $bot = waf_classify_bot($agent);
    $signed = isset($_SERVER['HTTP_SIGNATURE_AGENT']);

    if ($bot['class'] === 'human' && !$signed) {
        return;
    }

    // An AI training crawler with "Allow AI training" on passes the bot
    // policy as a visitor would: unverified, so it gets no rate or country
    // exemption, and the IP lists, bans, limits and signature scan still
    // apply. IS_BOT keeps it out of the visitor counts.
    if ($bot['class'] === 'training') {
        if (!defined('IS_BOT')) {
            define('IS_BOT', true);
        }

        return;
    }

    // Attack tooling: always hostile, independent of the bot settings.
    // Skipped when the firewall is off, because this is a new capability and
    // turning the product on should not start rejecting traffic nobody asked
    // it to reject.
    if ($bot['class'] === 'attack') {
        if (!$legacy_only && waf_setting('waf_block_attack_tools', 1)) {
            waf_log_event($blocking ? 'block' : 'would-block', 'ua-' . $bot['token'], 'tool', 10, 'USER_AGENT', substr($agent, 0, 200));
            waf_register_offence($ip, 10, $blocking);

            if ($blocking) {
                waf_deny(403, waf_reference());
            }
        }

        return;
    }

    // The external API, the MCP server, the OAuth endpoints and the workspace
    // calendar address admit a caller by the credential it presents, never by
    // its user agent, so a crawler name decides nothing there. An AI assistant working through the MCP
    // server sends its fetcher's name (Claude-User) from its operator's API
    // egress, which is not in the crawler ranges that operator publishes;
    // judged as a crawler it read as a forged one and was refused - and
    // counted towards a ban - right after it had been given a token.
    //
    // Returning before the good-bot branch also leaves the crawler unverified,
    // so a crawler name buys no relief from the rate limits on these endpoints.
    // api.php is not among them: it answers the site's own pages without a
    // credential, and the bot policy below still guards it.
    if (waf_is_api_request() && !waf_is_site_api_request()) {
        return;
    }

    // An AI agent that signs its requests is known by the signature, whatever
    // address and user agent it comes with (ChatGPT's browser sends Chrome's).
    if ($signed && !$legacy_only && waf_handle_bot_signature($bot, $agent)) {
        return;
    }

    if ($bot['class'] === 'human') {
        return;
    }

    if ($bot['class'] === 'good') {
        // Mark the request so visitor tracking can skip it.
        if (!defined('IS_BOT')) {
            define('IS_BOT', true);
        }

        if ($legacy_only || !waf_setting('waf_verify_bots', 1)) {
            // Nothing proven: an AI name counts as unverified.
            waf_ai_fetch_state('bot', waf_ai_fetch_bot($bot['class'], $bot['token'], ''));

            return;
        }

        // Claude Code on a person's own computer names itself Claude-User
        // but fetches from that person's address, which no published range
        // holds: testing it against the ranges would call every developer
        // reading the site a forger and ban them. The claim is neither
        // verified nor forged. With the AI assistants allowed it passes as
        // a visitor would, without the verified crawler's rate and country
        // exemptions; otherwise (the name hand-typed into Allowed Bots) it
        // falls to the unknown-bot policy, which registers no offence.
        if (waf_bot_claim_unverifiable($bot['token'], $agent)) {
            waf_ai_fetch_state('bot', waf_ai_fetch_bot($bot['class'], $bot['token'], ''));

            $good = waf_good_bots();

            if (isset($good[$bot['token']])) {
                return;
            }

            $bot['class'] = 'unverified';
        } else {
            $verdict = waf_verify_bot($ip, $bot['token']);

            // Counted when the request ends; waf_deny() cancels it for a refused
            // request, the forged claim below included.
            waf_ai_fetch_state('bot', waf_ai_fetch_bot($bot['class'], $bot['token'], $verdict));

            // Only a proven crawler is let past the country restriction: an
            // unverifiable name is a claim anyone can type.
            if ($verdict === 'verified') {
                waf_bot_verified(true);
            }

            // Only a positive rDNS mismatch is acted on. No PTR record, a DNS
            // timeout or an unverifiable operator all fail open, so a resolver
            // outage cannot start returning 403 to Googlebot.
            // robots.txt, ACME challenges, health.php and the OAuth client
            // metadata skip the bot policy (see below), a forged name
            // included: refusing robots.txt to a crawler achieves nothing.
            if ($verdict === 'spoofed' && waf_request_skips_bot_policy()) {
                return;
            }

            if ($verdict === 'spoofed') {
                waf_log_event($blocking ? 'block' : 'would-block', 'bot-spoof', 'bot', 10, 'USER_AGENT', $bot['name'] . ' (forged)');
                waf_register_offence($ip, 10, $blocking);

                if ($blocking) {
                    waf_deny(403, waf_reference());
                }

                return;
            }

            // Range-verified operators are trusted only on a positive match.
            // For every other good bot 'unknown' fails open, because an absent
            // PTR record proves nothing. For these five the published list is
            // the sole basis for trusting the name at all - so while no list is
            // stored yet (fresh upgrade, fetch failing) the entry must not hand
            // out crawler privileges on UA text alone. The request falls through
            // to the unknown-bot policy below, which is exactly where this user
            // agent landed before 2026.4.4.
            $ai = waf_ai_bots();

            if ($verdict !== 'verified' && isset($ai[$bot['token']])) {
                $bot['class'] = 'unverified';
            } else {
                return;
            }
        }
    }

    // robots.txt and ACME challenges are served to anyone. See
    // waf_path_is_always_served() — turning a crawler away from the file that
    // would have told it to go away achieves nothing. health.php likewise:
    // an uptime monitor refused here reports a working site as down
    // (waf_is_health_request()). The site's OAuth client metadata too: a
    // sign-in server refused here cannot register the site
    // (waf_is_client_metadata_request()).
    if (waf_request_skips_bot_policy()) {
        return;
    }

    // Everything below is only enforced when the operator asked for it.
    if (!waf_setting('block_unknown_bots', 0)) {
        if (!defined('IS_BOT')) {
            define('IS_BOT', true);
        }

        return;
    }

    // Generic HTTP clients are how the REST API is legitimately consumed.
    if ($bot['class'] === 'generic' && waf_is_api_request()) {
        return;
    }

    // An empty user agent is suspicious but not proof of anything, and some
    // corporate proxies strip it. Never a standalone block on the API.
    if ($bot['class'] === 'empty' && waf_is_api_request()) {
        return;
    }

    if (!defined('IS_BOT')) {
        define('IS_BOT', true);
    }

    $label = ($bot['class'] === 'empty') ? '(no user agent)' : $bot['name'];

    waf_log_event($blocking ? 'block' : 'would-block', 'bot-' . $bot['class'], 'bot', 6, 'USER_AGENT', $label);

    if ($blocking) {
        waf_deny(403, waf_reference());
    }
}

/**
 * Whether the request is one the bot policy never refuses: robots.txt and
 * .well-known/ (waf_path_is_always_served()), health.php and the site's
 * OAuth client metadata.
 *
 * @return bool
 */
function waf_request_skips_bot_policy()
{
    return waf_path_is_always_served() || waf_is_health_request() || waf_is_client_metadata_request();
}

/**
 * Whether a good-bot claim cannot be tested against its operator's addresses
 * and so is never verified nor read as forged.
 *
 * Claude Code running on a person's own computer sends
 * "Claude-User (claude-code/<version>; ...)" from that person's address;
 * Anthropic's published ranges cannot hold it.
 *
 * @param string $token waf_classify_bot() token
 * @param string $agent the request's user agent
 * @return bool
 */
function waf_bot_claim_unverifiable($token, $agent)
{
    return $token === 'claude-user'
        && strpos(strtolower((string) $agent), 'claude-code/') !== false;
}

/**
 * Whether the bot classification proved this request's crawler to be the one
 * its name claims (waf_verify_bot() answered 'verified'), or its signature a
 * listed AI agent (waf_handle_bot_signature()). Set once by waf_handle_bot(),
 * read by the country restriction and the rate limits.
 *
 * @param bool|null $set true to record the proof
 * @return bool
 */
function waf_bot_verified($set = null)
{
    static $verified = false;

    if ($set === true) {
        $verified = true;
    }

    return $verified;
}


/**
 * Whether a request skips the rate limits and the in-flight cap as a bot.
 *
 * Only a crawler proven to be the one its name claims (waf_bot_verified())
 * is exempt. IS_BOT is not enough: it also marks curl, an empty user agent,
 * any "bot" token and a good-bot name that could not be verified, all of
 * which anyone can send. With bot verification off nothing is proven, so no
 * bot is exempt.
 *
 * @param mixed $verified the answer of waf_bot_verified()
 * @return bool
 */
function waf_bot_rate_exempt($verified)
{
    return $verified === true;
}

/* ─────────────────────────────────────────────────────────────────────────
   WEB BOT AUTH (signed AI agents)
   ───────────────────────────────────────────────────────────────────────── */

/**
 * The AI agents whose request signatures are read (Web Bot Auth: RFC 9421
 * with draft-ietf-webbotauth-httpsig-protocol-01), id => url (what the agent
 * sends in Signature-Agent), name, token (the waf_ai_bots() name it may also
 * go by, '' for none) and setting (the switch that lets it in).
 *
 * Both act for a person who asked, so both stand under the fetchers' switch:
 * - OpenAI, the cloud browser of ChatGPT, which sends a plain Chrome user
 *   agent: https://developers.openai.com/commerce/agent-access
 * - Google-Agent, which signs a part of its requests and calls it
 *   experimental: https://developers.google.com/crawling/docs/crawlers-fetchers/web-bot-auth
 *
 * A platform that signs whatever its customers' programs ask for does not
 * belong here: its signature names the platform, not a known agent.
 *
 * @return array
 */
function waf_signature_agents()
{
    return array(
        'chatgpt'      => array('url' => 'https://chatgpt.com',    'name' => 'ChatGPT',      'token' => 'chatgpt-user', 'setting' => 'waf_allow_ai_fetchers'),
        'google-agent' => array('url' => 'https://agent.bot.goog', 'name' => 'Google-Agent', 'token' => '',             'setting' => 'waf_allow_ai_fetchers'),
    );
}

/**
 * The waf_bot_ranges row an agent's keys are kept in. The prefix keeps it
 * apart from the address lists, whose readers all ask for a row by its name.
 *
 * @param string $id waf_signature_agents() key
 * @return string
 */
function waf_signature_provider($id)
{
    return 'signature-' . $id;
}

/**
 * Whether this server can check an Ed25519 signature: the sodium extension,
 * part of PHP since 7.2 and often missing on 7.1.
 *
 * @return bool
 */
function waf_signature_supported()
{
    return function_exists('sodium_crypto_sign_verify_detached');
}

/**
 * The stored keys of one agent, written by pg_waf_refresh_ai_ranges().
 *
 * @param string $id waf_signature_agents() key
 * @return array|bool fetched_at and keys (pg_waf_signature_keys()), false when none
 */
function waf_signature_directory($id)
{
    if (!isset(db::$con) || !db::$con) {
        return false;
    }

    $result = @mysqli_query(
        db::$con,
        "SELECT fetched_at, prefixes FROM waf_bot_ranges
         WHERE provider = '" . waf_escape(waf_signature_provider($id)) . "'
         LIMIT 1"
    );

    $row = $result ? @mysqli_fetch_assoc($result) : null;

    if (!$row) {
        return false;
    }

    $keys = json_decode((string) $row['prefixes'], true);

    return is_array($keys) ? array('fetched_at' => (int) $row['fetched_at'], 'keys' => $keys) : false;
}

/**
 * One bare item of a structured field (RFC 9651) at $at, which moves past it.
 *
 * @param string $text
 * @param int    $at
 * @return array|bool type ('text', a String of the RFC, 'bytes', 'integer', 'boolean', 'token'), value and raw; false when malformed
 */
function waf_sf_bare_item($text, &$at)
{
    $forms = array(
        'text'    => '/\G"((?:[\x20\x21\x23-\x5b\x5d-\x7e]|\\\\["\\\\])*+)"/',
        'bytes'   => '/\G:([A-Za-z0-9+\/=]*+):/',
        'integer' => '/\G(-?[0-9]{1,15})(?![0-9.])/',
        'boolean' => '/\G\?([01])/',
        'token'   => '/\G([A-Za-z*][A-Za-z0-9:\/!#$%&\'*+.^_`|~-]*+)/',
    );

    foreach ($forms as $type => $pattern) {
        if (!preg_match($pattern, $text, $match, 0, $at)) {
            continue;
        }

        $at += strlen($match[0]);
        $value = $match[1];

        if ($type === 'text') {
            $value = stripslashes($value);
        } elseif ($type === 'integer') {
            $value = (int) $value;
        } elseif ($type === 'boolean') {
            $value = ($value === '1');
        } elseif ($type === 'bytes') {
            $value = base64_decode($value, true);

            if ($value === false) {
                return false;
            }
        }

        return array('type' => $type, 'value' => $value, 'raw' => $match[0]);
    }

    return false;
}

/**
 * The parameters after an item at $at, which moves past them.
 *
 * @param string $text
 * @param int    $at
 * @return array|bool params (name => bare item) and raw (serialized without optional spaces); false when malformed
 */
function waf_sf_params($text, &$at)
{
    $params = array();
    $raw = '';

    while (preg_match('/\G; *([a-z*][a-z0-9_.*-]*+)(=?)/', $text, $match, 0, $at)) {
        $at += strlen($match[0]);
        $item = array('type' => 'boolean', 'value' => true, 'raw' => '?1');

        if ($match[2] === '=') {
            $item = waf_sf_bare_item($text, $at);
        }

        if (!$item || isset($params[$match[1]])) {
            return false;
        }

        $params[$match[1]] = $item;
        $raw .= ';' . $match[1] . (($item['raw'] === '?1') ? '' : '=' . $item['raw']);
    }

    return array('params' => $params, 'raw' => $raw);
}

/**
 * A structured field dictionary, as Signature, Signature-Input and
 * Signature-Agent are written. Stricter than RFC 9651 in one place: a name
 * given twice is malformed, so nobody can hide one signature behind another.
 *
 * @param string $text
 * @return array|bool name => type ('list' or a bare item's), value (a list's: its items), params and raw
 *                    (the member as RFC 9421 serializes it into the signature base); false when malformed
 */
function waf_sf_dictionary($text)
{
    $text = trim((string) $text, " \t");
    $length = strlen($text);
    $members = array();
    $at = 0;

    while (preg_match('/\G([a-z*][a-z0-9_.*-]*+)=/', $text, $match, 0, $at)) {
        $at += strlen($match[0]);

        if (isset($members[$match[1]])) {
            return false;
        }

        if (substr($text, $at, 1) === '(') {
            $at++;
            $items = array();
            $raws = array();

            while (true) {
                $at += strspn($text, ' ', $at);

                if (substr($text, $at, 1) === ')') {
                    $at++;
                    break;
                }

                $item = waf_sf_bare_item($text, $at);
                $params = $item ? waf_sf_params($text, $at) : false;

                // Items stand apart by at least one space.
                if (!$params || !in_array(substr($text, $at, 1), array(' ', ')'), true)) {
                    return false;
                }

                $raws[] = $item['raw'] . $params['raw'];
                $items[] = array('raw' => $item['raw'] . $params['raw'], 'params' => $params['params']) + $item;
            }

            $member = array('type' => 'list', 'value' => $items, 'raw' => '(' . implode(' ', $raws) . ')');
        } else {
            $member = waf_sf_bare_item($text, $at);
        }

        $params = $member ? waf_sf_params($text, $at) : false;

        if (!$params) {
            return false;
        }

        $member['params'] = $params['params'];
        $member['raw'] .= $params['raw'];
        $members[$match[1]] = $member;

        if ($at === $length) {
            return $members;
        }

        if (!preg_match('/\G[ \t]*,[ \t]*/', $text, $match, 0, $at)) {
            return false;
        }

        $at += strlen($match[0]);
    }

    return false;
}

/**
 * The signature base of RFC 9421, section 2.5.
 *
 * @param array $input  the Signature-Input member (waf_sf_dictionary())
 * @param array $values component as serialized ('"@authority"') => its value
 * @return string|bool false when a covered component has no value here or is covered twice
 */
function waf_signature_base($input, $values)
{
    $lines = array();

    foreach ($input['value'] as $component) {
        $name = $component['raw'];

        if (!isset($values[$name]) || isset($lines[$name])) {
            return false;
        }

        $lines[$name] = $name . ': ' . $values[$name];
    }

    $lines[] = '"@signature-params": ' . $input['raw'];

    return implode("\n", $lines);
}

/**
 * Whether an Ed25519 signature fits.
 *
 * @param string $signature 64 bytes
 * @param string $base      waf_signature_base()
 * @param string $public    32 bytes
 * @return bool
 */
function waf_signature_fits($signature, $base, $public)
{
    if (strlen($signature) !== 64 || strlen($public) !== 32 || !function_exists('sodium_crypto_sign_verify_detached')) {
        return false;
    }

    // phpcs:ignore PHPCompatibility.FunctionUse.NewFunctions.sodium_crypto_sign_verify_detachedFound -- function_exists() above
    return sodium_crypto_sign_verify_detached($signature, $base, $public);
}

/**
 * The agent a Signature-Agent value names, compared with the list and never
 * fetched. The operators send the bare origin; the draft asks for the address
 * of the directory itself, so both are read.
 *
 * @param string $url
 * @param array  $agents waf_signature_agents()
 * @return string the agent's id, '' when it is not in the list
 */
function waf_signature_agent_id($url, $agents)
{
    foreach ($agents as $id => $agent) {
        if (in_array($url, array($agent['url'], $agent['url'] . '/', $agent['url'] . '/.well-known/http-message-signatures-directory'), true)) {
            return (string) $id;
        }
    }

    return '';
}

/**
 * A host as @authority writes it: lower case, without the default port.
 *
 * @param string $host
 * @return string
 */
function waf_signature_authority($host)
{
    return preg_replace('/:(?:80|443)$/', '', strtolower(trim((string) $host)));
}

/**
 * What a request's signature proves. Pure but for the check itself; $directory
 * is asked for the keys only when everything else about the signature holds.
 *
 * 'none'     - no Signature-Agent header, the request is as any other
 * 'verified' - a listed agent's key, valid now, fits a signature made for this
 *              site and still in time
 * 'unfit'    - the listed agent's key named by the signature does not fit it: a
 *              forgery or a proxy that changed the request, which cannot be
 *              told apart
 * 'unknown'  - anything else: neither trust nor an offence
 *
 * A signature that was already used inside its time window is not noticed:
 * that takes a record of every nonce, written on every signed request.
 *
 * @param array     $request   signature_agent, signature_input, signature (the headers), method, authority, path,
 *                             own_host (the site's own name)
 * @param array     $agents    the waf_signature_agents() that may speak for this request
 * @param callable  $directory id => waf_signature_directory() answer
 * @param int       $now       current Unix time
 * @param bool|null $supported waf_signature_supported(), asked when null
 * @return array verdict and agent (an id of $agents, '' unless verified or unfit)
 */
function waf_signature_verdict($request, $agents, $directory, $now, $supported = null)
{
    $unknown = array('verdict' => 'unknown', 'agent' => '');
    $agent_header = trim((string) $request['signature_agent'], " \t");

    if ($agent_header === '') {
        return array('verdict' => 'none', 'agent' => '');
    }

    if (!(($supported === null) ? waf_signature_supported() : $supported)) {
        return $unknown;
    }

    foreach (array('signature_agent', 'signature_input', 'signature') as $header) {
        if (strlen($request[$header]) > 4096) {
            return $unknown;
        }
    }

    // The signature must be made for this site: a host the site does not go
    // by says nothing about who sent the request.
    $authority = waf_signature_authority($request['authority']);
    $own = waf_signature_authority($request['own_host']);

    if ($own === '' || preg_replace('/^www\./', '', $authority) !== preg_replace('/^www\./', '', $own)) {
        return $unknown;
    }

    // Earlier drafts wrote Signature-Agent as one bare string, and OpenAI
    // still does; it belongs to the signature that covers it.
    $bare = ($agent_header[0] === '"');
    $named = waf_sf_dictionary($bare ? 'agent=' . $agent_header : $agent_header);
    $inputs = waf_sf_dictionary($request['signature_input']);
    $signatures = waf_sf_dictionary($request['signature']);

    if (!$named || !$inputs || !$signatures) {
        return $unknown;
    }

    $values = array(
        '"@authority"' => $authority,
        '"@method"'    => (string) $request['method'],
        '"@path"'      => (string) $request['path'],
    );

    // IIS decodes the path before PHP sees it, and what was signed cannot be
    // told from that: such a path has no value rather than a wrong one.
    if (preg_match('/[^\x21-\x7e]/', $values['"@path"'])) {
        unset($values['"@path"']);
    }

    foreach ($named as $label => $member) {
        // The draft has a member with parameters ignored.
        if ($member['type'] === 'text' && !$member['params']) {
            $values[$bare ? '"signature-agent"' : '"signature-agent";key="' . $label . '"'] = $member['raw'];
        }
    }

    foreach ($inputs as $label => $input) {
        if ($input['type'] !== 'list' || !isset($signatures[$label])) {
            continue;
        }

        $covered = array();

        foreach ($input['value'] as $component) {
            $covered[] = $component['raw'];
        }

        $agent_component = $bare ? '"signature-agent"' : '"signature-agent";key="' . $label . '"';

        if (!in_array('"@authority"', $covered, true) || !in_array($agent_component, $covered, true) || !isset($values[$agent_component])) {
            continue;
        }

        $id = waf_signature_agent_id($named[$bare ? 'agent' : $label]['value'], $agents);

        if ($id === '') {
            continue;
        }

        // The first signature of a listed agent decides.
        $params = array();

        foreach (array('created' => 'integer', 'expires' => 'integer', 'keyid' => 'text', 'tag' => 'text', 'alg' => 'text') as $name => $type) {
            $params[$name] = (isset($input['params'][$name]) && $input['params'][$name]['type'] === $type) ? $input['params'][$name]['value'] : null;
        }

        if ($params['tag'] !== 'web-bot-auth' || (string) $params['keyid'] === '' || (isset($input['params']['alg']) && $params['alg'] !== 'ed25519')) {
            return $unknown;
        }

        // The draft's longest window is 24 hours; a minute for two clocks.
        if ($params['created'] === null || $params['expires'] === null
            || $params['expires'] <= $params['created'] || $params['expires'] - $params['created'] > 86400
            || $params['created'] > $now + 60 || $params['expires'] < $now - 60
        ) {
            return $unknown;
        }

        $signature = $signatures[$label];
        $bases = array();

        // A proxy may hand the request on under the site's other name (www),
        // so the stored host name is tried beside the one the server saw.
        foreach (array_unique(array($authority, $own)) as $host) {
            $bases[] = waf_signature_base($input, array('"@authority"' => $host) + $values);
        }

        if ($bases[0] === false || $signature['type'] !== 'bytes' || strlen($signature['value']) !== 64) {
            return $unknown;
        }

        // Keys change every few days, so an old copy proves nothing.
        $stored = $directory($id);

        if (!is_array($stored) || $stored['fetched_at'] < $now - 2592000) {
            return $unknown;
        }

        $verdict = 'unknown';

        foreach ($stored['keys'] as $key) {
            // The draft wants the thumbprint; Google names its keys freely.
            if (($params['keyid'] !== $key['thumb'] && $params['keyid'] !== $key['kid'])
                || $key['nbf'] > $now || ($key['exp'] > 0 && $key['exp'] < $now)
            ) {
                continue;
            }

            $verdict = 'unfit';

            foreach ($bases as $base) {
                if (waf_signature_fits($signature['value'], $base, (string) base64_decode(strtr($key['x'], '-_', '+/')))) {
                    return array('verdict' => 'verified', 'agent' => $id);
                }
            }
        }

        return ($verdict === 'unfit') ? array('verdict' => 'unfit', 'agent' => $id) : $unknown;
    }

    return $unknown;
}

/**
 * Whether an agent's signature may speak for a request of this class.
 *
 * It stands where the agent's address would: under the same switch, or under
 * the agent's own name typed into Allowed Bots. It never speaks for an attack
 * tool, a bad bot, a training crawler, another bot's name or a name the
 * operator blocked.
 *
 * @param array  $bot    waf_classify_bot() answer
 * @param string $ua     the request's user agent
 * @param array  $agent  one of waf_signature_agents()
 * @param array  $config the config row
 * @return bool
 */
function waf_signature_applies($bot, $ua, $agent, $config)
{
    if (isset($config['waf_verify_bots']) && !$config['waf_verify_bots']) {
        return false;
    }

    if ($bot['class'] === 'good') {
        return $agent['token'] !== '' && $bot['token'] === $agent['token'];
    }

    if (!in_array($bot['class'], array('human', 'generic', 'empty'), true) || empty($config[$agent['setting']])) {
        return false;
    }

    // Blocked Bots is matched after the generic clients, so a generic
    // client's class does not tell whether the operator blocked its name.
    foreach (waf_parse_list(isset($config['waf_blocked_agents']) ? $config['waf_blocked_agents'] : '') as $token) {
        if ($token !== '' && stripos($ua, $token) !== false) {
            return false;
        }
    }

    return true;
}

/**
 * The bot policy for a request with a Signature-Agent header.
 *
 * A verified agent is treated as an AI fetcher whose address is in its
 * operator's list. A signature that does not fit is recorded for the operator
 * and nothing more: a proxy may have changed the request, and a wrong
 * signature brings its sender nothing. The verdict is the request's: it is not
 * kept for the address, which others may share.
 *
 * @param array  $bot   waf_classify_bot() answer
 * @param string $agent the request's user agent
 * @return bool false when the signature proves nothing and the request is judged as without it
 */
function waf_handle_bot_signature($bot, $agent)
{
    $config = waf_config();
    $agents = array();

    foreach (waf_signature_agents() as $id => $meta) {
        if (is_array($config) && waf_signature_applies($bot, $agent, $meta, $config)) {
            $agents[$id] = $meta;
        }
    }

    if (!$agents) {
        return false;
    }

    $path = explode('?', isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '', 2);

    $answer = waf_signature_verdict(array(
        'signature_agent' => (string) $_SERVER['HTTP_SIGNATURE_AGENT'],
        'signature_input' => isset($_SERVER['HTTP_SIGNATURE_INPUT']) ? (string) $_SERVER['HTTP_SIGNATURE_INPUT'] : '',
        'signature'       => isset($_SERVER['HTTP_SIGNATURE']) ? (string) $_SERVER['HTTP_SIGNATURE'] : '',
        'method'          => isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : '',
        'authority'       => isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '',
        'path'            => ($path[0] === '') ? '/' : $path[0],
        'own_host'        => (string) waf_setting('hostname', ''),
    ), $agents, 'waf_signature_directory', time());

    if ($answer['verdict'] !== 'verified') {
        if ($answer['verdict'] === 'unfit') {
            waf_signature_unfit_log($agents[$answer['agent']]['name']);
        }

        return false;
    }

    $signer = $agents[$answer['agent']];

    if (!defined('IS_BOT')) {
        define('IS_BOT', true);
    }

    // Counted under the name the AI visibility figures know; an agent
    // without one is not counted.
    waf_ai_fetch_state('bot', waf_ai_fetch_bot('good', $signer['token'], 'verified'));
    waf_bot_verified(true);
    waf_signed_agent($signer['name']);

    return true;
}

/**
 * Record that an agent's signature did not fit, once an hour for each agent:
 * a row without points, so the operator learns of a proxy that changes the
 * requests. The log screens say it in the panel's language
 * (pg_waf_log_matched_text()).
 *
 * @param string $name the agent's name in waf_signature_agents()
 */
function waf_signature_unfit_log($name)
{
    if (!waf_schema_ready()) {
        return;
    }

    $recent = @mysqli_query(
        db::$con,
        "SELECT 1 FROM waf_log
         WHERE action = 'log' AND log_timestamp > " . (time() - 3600) . "
           AND rule_id = 'bot-signature' AND target = '" . waf_escape($name) . "'
         LIMIT 1"
    );

    if (!$recent || @mysqli_num_rows($recent)) {
        return;
    }

    $rule = waf_last_rule();
    $category = waf_last_category();
    $refusal = waf_refusal_category();

    waf_log_event('log', 'bot-signature', 'system', 0, $name, 'The signature of ' . $name . ' did not fit. If a proxy stands before the site, it may be changing the host name, the method or the path.');

    // Nothing was refused: what reads these would take the request for one
    // the firewall turned away.
    waf_last_rule($rule);
    waf_last_category($category);
    waf_refusal_category($refusal);
}

/**
 * The AI agent this request's signature proved, '' for none. Set once by
 * waf_handle_bot_signature(); waf_bot_verified() answers true beside it.
 *
 * @param string|null $set
 * @return string
 */
function waf_signed_agent($set = null)
{
    static $name = '';

    if ($set !== null) {
        $name = (string) $set;
    }

    return $name;
}

/* ─────────────────────────────────────────────────────────────────────────
   AI FETCH COUNTER
   ───────────────────────────────────────────────────────────────────────── */

/**
 * The bot name an AI fetch is counted under, or '' when the request is not
 * counted. Only the user fetchers and search indexers of waf_ai_bots() are
 * counted, never a training crawler or any other bot: their catalogue name
 * when the published ranges proved the address ('verified'), otherwise
 * 'unverified' (a forged or unprovable claim, or verification switched off).
 *
 * @param string $class   waf_classify_bot() class
 * @param string $token   waf_classify_bot() token
 * @param string $verdict waf_verify_bot() answer, '' when it was not asked
 * @return string
 */
function waf_ai_fetch_bot($class, $token, $verdict)
{
    if ($class !== 'good') {
        return '';
    }

    $ai = waf_ai_bots();

    if (!isset($ai[(string) $token])) {
        return '';
    }

    return ($verdict === 'verified') ? $ai[(string) $token]['name'] : 'unverified';
}

/**
 * The page a counted fetch is filed under: the page the request drew, 0 for
 * anything else (a file, a feed, robots.txt). An unverified claim is a count
 * only and never names a page, so a forged user agent writes no page list.
 *
 * get_page.php names the page before it checks the folder, so a page the
 * bot was refused (410 for an archived page, a redirect to the sign-in
 * screen, a 404) is filed under page 0 by the answer's status: the bot read
 * none of it. A 304 is the page the bot already holds.
 *
 * @param string    $bot     waf_ai_fetch_bot() answer
 * @param mixed     $page_id
 * @param int|false $status  http_response_code() at the end, false outside a web request
 * @return int
 */
function waf_ai_fetch_page_for($bot, $page_id, $status = 200)
{
    if (($bot === '') || ($bot === 'unverified')) {
        return 0;
    }

    if (($status !== false) && ((int) $status !== 304) && (((int) $status < 200) || ((int) $status > 299))) {
        return 0;
    }

    return max(0, (int) $page_id);
}

/**
 * The bucket key of ai_fetch_daily: one row per day, bot and page.
 *
 * @param string $day Y-m-d
 * @param string $bot
 * @param int    $page_id
 * @return string
 */
function waf_ai_fetch_key($day, $bot, $page_id)
{
    return sha1((string) $day . '|' . (string) $bot . '|' . (int) $page_id);
}

/**
 * The request's AI fetch, kept until the request ends so the page it drew is
 * known: 'bot' set by waf_handle_bot(), 'page' by get_page.php or the page
 * cache, 'cancel' by waf_deny() (a refused request writes no row).
 *
 * @param string $action 'bot', 'page', 'cancel' or '' to read
 * @param mixed  $value
 * @return array bot, page
 */
function waf_ai_fetch_state($action = '', $value = null)
{
    static $state = array('bot' => '', 'page' => 0, 'registered' => false);

    if ($action === 'bot') {
        $state['bot'] = (string) $value;

        if (($state['bot'] !== '') && !$state['registered']) {
            $state['registered'] = true;
            register_shutdown_function('waf_ai_fetch_flush');
        }
    } elseif ($action === 'page') {
        if ((int) $state['page'] === 0) {
            $state['page'] = max(0, (int) $value);
        }
    } elseif ($action === 'cancel') {
        $state['bot'] = '';
    }

    return array('bot' => $state['bot'], 'page' => (int) $state['page']);
}

/**
 * Names the page this request drew, for the AI fetch counter. The first page
 * named wins, as pg_rendered_page() does.
 *
 * @param int $page_id
 * @return void
 */
function waf_ai_fetch_page($page_id)
{
    waf_ai_fetch_state('page', $page_id);
}

/**
 * At the end of the request: one upsert into ai_fetch_daily for a counted AI
 * fetch. Before the upgrade step the table is missing and the failed query
 * is ignored.
 *
 * @return void
 */
function waf_ai_fetch_flush()
{
    $state = waf_ai_fetch_state();

    if (($state['bot'] === '') || !isset(db::$con) || !db::$con) {
        return;
    }

    $page_id = waf_ai_fetch_page_for($state['bot'], $state['page'], http_response_code());
    $day = date('Y-m-d');

    try {
        @mysqli_query(
            db::$con,
            "INSERT INTO ai_fetch_daily (id, day, bot, page_id, fetches)
             VALUES ('" . waf_ai_fetch_key($day, $state['bot'], $page_id) . "',
                     '" . $day . "',
                     '" . waf_escape(substr($state['bot'], 0, 40)) . "',
                     " . $page_id . ",
                     1)
             ON DUPLICATE KEY UPDATE fetches = fetches + 1"
        );
    } catch (Throwable $e) {
        // A counter never breaks the request it counts.
    }
}

/* ─────────────────────────────────────────────────────────────────────────
   COUNTRY RESTRICTION
   ───────────────────────────────────────────────────────────────────────── */

/**
 * The country codes of a stored or typed list: two letters each, upper-cased,
 * in the order written, each once. T1 is the Tor network as Cloudflare names
 * it. Anything else is left out.
 *
 * @param string $raw codes separated by commas, spaces or line breaks
 * @return array
 */
function waf_country_codes($raw)
{
    $codes = array();

    foreach (preg_split('/[\s,;]+/', strtoupper((string) $raw)) as $code) {
        if (preg_match('/^(?:[A-Z]{2}|T1)$/', $code) && !in_array($code, $codes, true)) {
            $codes[] = $code;
        }
    }

    return $codes;
}

/**
 * Whether the restriction refuses a request from this country.
 *
 * A request no source could place is let through unless the operator asked
 * otherwise: a site with no location database and no edge header would
 * otherwise turn every visitor away.
 *
 * @param string $code           two letters, T1, or '' when unknown
 * @param string $mode           allow (only the listed countries) | block
 *                               (every country but the listed ones)
 * @param array  $list           from waf_country_codes()
 * @param bool   $refuse_unknown
 * @return bool
 */
function waf_country_refused($code, $mode, $list, $refuse_unknown)
{
    if (($mode !== 'allow') && ($mode !== 'block')) {
        return false;
    }

    if ($code === '') {
        return (bool) $refuse_unknown;
    }

    $listed = in_array($code, $list, true);

    return ($mode === 'allow') ? !$listed : $listed;
}

/**
 * Whether the request is for the control panel: an address under the software
 * directory, by signed-in staff or for one of the panel's sign-in screens
 * (waf_country_panel_exempt()). get_file.php is not counted, because it
 * serves the site's own files, which the restriction covers. The visitor
 * scripts there - comments, forms, registration, checkout, and api.php, which
 * the store, the cart and the live chat of the site's pages call - follow
 * the restriction like the site's pages unless staff are signed in.
 */
function waf_country_is_panel_request()
{
    if (!defined('PATH') || !defined('SOFTWARE_DIRECTORY')) {
        return false;
    }

    $url = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
    $question = strpos($url, '?');

    if ($question !== false) {
        $url = substr($url, 0, $question);
    }

    $panel = strtolower(PATH . SOFTWARE_DIRECTORY . '/');

    if (strpos(strtolower(rawurldecode($url)), $panel) !== 0) {
        return false;
    }

    // The rewrite rules run router.php, from the software directory, for
    // every address of the site; only a script of the panel itself counts.
    if ((waf_script_name() === 'router.php') || waf_request_names_script(array('get_file.php'))) {
        return false;
    }

    $script = waf_script_name();

    if (waf_country_panel_exempt($script, false)) {
        return true;
    }

    return waf_country_panel_exempt($script, waf_country_staff_signed_in());
}

/**
 * The panel's sign-in screens: the sign-in form, provider sign-in, the second
 * step (code, passkey, text message), forgotten and new password, sign-out.
 * They stay open from every country, so staff abroad can still sign in;
 * waf_country_keeps_to_panel() sends staff from a refused country to them.
 *
 * @return array script file names
 */
function waf_country_panel_sign_in_scripts()
{
    return array(
        'index.php', 'signin.php', 'mfa.php', 'passkey.php', 'sms_code.php',
        'forgot_password.php', 'set_password.php', 'logout.php',
    );
}

/**
 * Whether a script under the software directory is exempt from the country
 * restriction as the panel: a sign-in screen for anyone, any other script
 * only for signed-in staff.
 *
 * @param string $script the running script's file name (waf_script_name())
 * @param bool   $staff  whether staff are signed in
 * @return bool
 */
function waf_country_panel_exempt($script, $staff)
{
    return $staff || in_array((string) $script, waf_country_panel_sign_in_scripts(), true);
}

/**
 * Whether the session belongs to staff: an administrator, designer or manager
 * (role below 3). The site's own member accounts are not staff. False without
 * a session.
 */
function waf_country_staff_signed_in()
{
    if (empty($_SESSION['sessionuserid'])) {
        return false;
    }

    $result = @mysqli_query(db::$con, "SELECT user_role FROM user WHERE user_id = '" . (int) $_SESSION['sessionuserid'] . "' LIMIT 1");
    $row = $result ? @mysqli_fetch_assoc($result) : null;

    return (is_array($row) && ((int) $row['user_role'] < 3));
}

/**
 * Requests the restriction leaves alone:
 *
 *   - robots.txt and .well-known/ (waf_path_is_always_served()): certificate
 *     renewal is checked from several countries, and a refused challenge
 *     takes the site's certificate down months later;
 *   - health.php (waf_is_health_request()): uptime monitors check from
 *     wherever their provider runs, and a refused check reports the site
 *     down;
 *   - connect_client.php (waf_is_client_metadata_request()): a service's
 *     sign-in server reads the site's OAuth client from wherever it runs,
 *     and a refused read stops the site registering with it;
 *   - the external API, the MCP server, the OAuth endpoints and the
 *     workspace calendar address, when the operator keeps them open: their
 *     callers present a credential, and an integration, an AI application or
 *     a calendar service runs wherever its provider does;
 *   - the control panel, when the operator keeps it open, so staff abroad can
 *     still sign in;
 *   - a search engine crawler whose address proved its name, when the
 *     operator lets them in.
 *
 * The allow list of addresses never reaches here: waf_run() returns for it
 * before any rule.
 */
/**
 * The endpoints the API exemption of the country restriction covers: called
 * by a service's servers, which run wherever their provider does. Not every
 * credential endpoint (waf_is_api_request()): the ShipWorks client and a
 * guest room's page are a warehouse's or a person's own requests, held to
 * the country rule like the panel's screens.
 */
function waf_country_api_scripts()
{
    return array('integration.php', 'mcp.php', 'mcp_compact.php', 'oauth.php', 'workspace_ical.php', 'feed.php', 'marketplace_webhook.php', 'payment_callback.php', 'carrier_webhook.php', 'mail_webhook.php', 'ap_inbox.php', 'flow_start.php', 'github_webhook.php', 'whatsapp_webhook.php', 'sms_webhook.php', 'ebay_account_deletion.php');
}

function waf_country_request_exempt()
{
    if (waf_path_is_always_served() || waf_is_health_request() || waf_is_client_metadata_request()) {
        return true;
    }

    if ((int) waf_setting('waf_country_exempt_api', 1) && waf_request_names_script(waf_country_api_scripts())) {
        return true;
    }

    if ((int) waf_setting('waf_country_exempt_panel', 1) && waf_country_is_panel_request()) {
        return true;
    }

    // Crawlers proven by their address; a signature lifts no country rule.
    if ((int) waf_setting('waf_country_exempt_bots', 1) && waf_bot_verified() && (waf_signed_agent() === '')) {
        return true;
    }

    return false;
}

/**
 * The country restriction: refuses a request from a country the operator
 * blocked, or from any country but the ones they allowed. Recorded in the
 * firewall log either way; refused only in Block mode, like every rule the
 * firewall applies. Not an offence: a visitor from a refused country has not
 * attacked anything, and counting them towards a ban would ban them twice.
 *
 * @param bool $blocking
 */
function waf_handle_country($blocking)
{
    $mode = (string) waf_setting('waf_country_mode', 'off');

    if (($mode !== 'allow') && ($mode !== 'block')) {
        return;
    }

    if (waf_country_request_exempt()) {
        return;
    }

    $country = pg_geo_country();
    $list = waf_country_codes(waf_setting('waf_country_list', ''));

    if (!waf_country_refused($country['code'], $mode, $list, waf_country_unknown_refused((int) waf_setting('waf_country_unknown', 0) === 1, waf_client_ip()))) {
        return;
    }

    $label = ($country['code'] !== '') ? $country['code'] . ' (' . $country['source'] . ')' : 'unknown';

    waf_log_event($blocking ? 'block' : 'would-block', 'geo-country', 'country', 10, 'COUNTRY', $label);

    if ($blocking) {
        waf_deny(403, waf_reference());
    }
}

/**
 * Whether this visitor reaches the control panel but not the site's pages:
 * the firewall blocks, the country restriction refuses their country, the
 * panel is exempt from it, and their address is not on the allow list.
 *
 * The panel's sign-in screens ask this before handing a visitor to the
 * site's own sign-in pages - a page built in the visual editor that carries
 * the login, forgot password or set password widget, or a legacy page of
 * that type. Those are pages of the site, which the restriction covers, so
 * staff abroad were sent from the panel straight to a refusal. For such a
 * visitor the screens keep to the panel's built-in forms, which load nothing
 * from the site's files.
 *
 * False whenever it cannot tell: the panel then behaves as it always has.
 */
function waf_country_keeps_to_panel()
{
    static $answer = null;

    if ($answer !== null) {
        return $answer;
    }

    $answer = false;

    try {
        if (!isset(db::$con) || !db::$con) {
            return $answer;
        }

        $mode = waf_mode();

        // Read in this order so that an operator who has not turned the
        // restriction on pays for no country lookup.
        if (($mode !== 'block') || !in_array((string) waf_setting('waf_country_mode', 'off'), array('allow', 'block'), true)) {
            return $answer;
        }

        $country = pg_geo_country();

        $answer = waf_country_keeps_to_panel_decision(
            $mode,
            waf_config(),
            $country['code'],
            waf_ip_is_allowed(waf_client_ip()),
            waf_client_ip());
    } catch (Exception $e) {
        $answer = false;
    } catch (Error $e) {
        $answer = false;
    }

    return $answer;
}

/**
 * The decision behind waf_country_keeps_to_panel(), from what it read.
 *
 * @param string $waf_mode from waf_mode()
 * @param array  $config   the firewall's settings (waf_config())
 * @param string $code     the visitor's country, '' when unknown
 * @param bool   $allowed  whether the address is on the allow list
 * @param string|null $ip the visitor's address (waf_country_unknown_refused())
 * @return bool
 */
function waf_country_keeps_to_panel_decision($waf_mode, $config, $code, $allowed, $ip = null)
{
    // Monitor mode refuses nobody, and an allowed address is never refused.
    if (($waf_mode !== 'block') || $allowed) {
        return false;
    }

    $config = is_array($config) ? $config : array();

    // Without the exemption the panel's screens are refused too, so there is
    // nothing to keep the visitor to.
    if (!(int) (isset($config['waf_country_exempt_panel']) ? $config['waf_country_exempt_panel'] : 1)) {
        return false;
    }

    return waf_country_refused(
        (string) $code,
        isset($config['waf_country_mode']) ? (string) $config['waf_country_mode'] : 'off',
        waf_country_codes(isset($config['waf_country_list']) ? $config['waf_country_list'] : ''),
        waf_country_unknown_refused(isset($config['waf_country_unknown']) && ((int) $config['waf_country_unknown'] === 1), $ip));
}

/**
 * Whether "Also refuse a request whose country is not known" refuses this
 * address. Only an internet address no source can place is refused: a
 * loopback, private or reserved address is on no internet and has no country
 * to know (pg_geo_db_lookup() never asks about one). Refusing it shut out the
 * server's own requests and a LAN, and behind a proxy missing from Trusted
 * Proxies, where every visitor resolves to the proxy's private address, the
 * whole site - the failure waf_ip_is_infrastructure() spares the rate limits.
 *
 * @param bool        $refuse_unknown the switch
 * @param string|null $ip the resolved visitor address; null or '' when not
 *                        known, which is judged as a public one
 * @return bool
 */
function waf_country_unknown_refused($refuse_unknown, $ip)
{
    if (!$refuse_unknown) {
        return false;
    }

    // A link-local peer may carry its interface (fe80::1%eth0), which no
    // address check accepts.
    $ip = preg_replace('/%[^%]*$/', '', trim((string) $ip));

    return !(waf_is_ip($ip) && waf_ip_is_private_or_reserved($ip));
}

function waf_handle_rate_global($ip, $blocking)
{
    // A crawler whose address proved its name is doing its job crawling fast.
    if (waf_bot_rate_exempt(waf_bot_verified())) {
        return;
    }

    // Counting requests against an unresolved or a shared address would
    // count the whole internet as one visitor. See waf_ip_is_counted().
    if (!waf_ip_is_counted($ip)) {
        return;
    }

    // Signed-in staff are exempt. The test is only ever true on a directly
    // requested script: a routed page or file is counted at the router
    // stage, before the session starts, and latched (see waf_run()).
    if (waf_user_is_staff()) {
        return;
    }

    if (waf_counted_alone(waf_script_name())) {
        return;
    }

    $limit = (int) waf_setting('waf_rate_limit_requests', 300);

    if (!waf_rate_exceeded(waf_ip_subject($ip), 'g', $limit, 60)) {
        return;
    }

    waf_log_event($blocking ? 'rate' : 'would-rate', 'rate-global', 'rate', 5, 'REMOTE_ADDR', $limit . '/min');

    if ($blocking) {
        waf_deny(429, waf_reference());
    }
}

function waf_handle_rate_sensitive($ip, $blocking)
{
    if (waf_bot_rate_exempt(waf_bot_verified())) {
        return;
    }

    // Counting requests against an unresolved or a shared address would
    // count the whole internet as one visitor. See waf_ip_is_counted().
    if (!waf_ip_is_counted($ip)) {
        return;
    }

    // Signed-in staff are exempt. This check is the reason the sensitive limit
    // runs at the init stage rather than the router stage. A signed-in member
    // is counted like any visitor: a form's auto-registration signs anyone in
    // who types an address, so a session alone proves nothing.
    if (waf_user_is_staff()) {
        return;
    }

    // Both endpoints count on an allowance of their own rather than this one.
    // This number is sized for a screen a visitor submits a few times an hour -
    // a sign-in, a checkout, a comment. An endpoint that a page talks to while
    // the visitor sits still is a different animal: an open chat window asks
    // api.php something every two seconds, which is this whole allowance by
    // itself, and a marketplace synchronising its catalogue at the rate the
    // software itself hands out would be refused here and then banned, from an
    // address doing exactly what it was authorised to do.
    //
    // integration.php is counted per application (includes/api/ratelimit.php),
    // against a key the caller had to be given; api.php per address on
    // waf_rate_limit_api, in waf_handle_rate_api() below. Neither is
    // uncounted, and what this counter was looking for on them is caught
    // where it belongs: a failed key registers an offence
    // (includes/api/auth.php), and a failed password is counted by the
    // sign-in throttle (pg_login_record_failure), which closes the account
    // rather than the address.
    if (waf_is_api_request()) {
        return;
    }

    if (!waf_is_sensitive_request()) {
        return;
    }

    $limit = (int) waf_setting('waf_rate_limit_sensitive', 30);

    if (!waf_rate_exceeded(waf_ip_subject($ip), 's', $limit, 60)) {
        return;
    }

    waf_log_event($blocking ? 'rate' : 'would-rate', 'rate-sensitive', 'rate', 7, waf_script_name(), $limit . '/min');
    waf_register_offence($ip, 5, $blocking, true);

    if ($blocking) {
        waf_deny(429, waf_reference());
    }
}

/**
 * The allowance for api.php.
 *
 * Separate from the sensitive limit because the traffic is a different shape.
 * A visitor sitting on a page with the chat open sends about thirty requests a
 * minute without touching anything, and a shopper moving through the express
 * order screen adds a call per address, shipping method and instalment table
 * on top. The default is sized for that with room for a couple of tabs, and is
 * an operator setting because an office or a mobile carrier puts many visitors
 * behind one address.
 *
 * What this does NOT have to carry: password guessing against the endpoint's
 * migration login, which the sign-in throttle counts per account
 * (pg_login_throttle_guard, called from initialize_user), and the chat's own
 * application limits - a captcha before the first anonymous message, a send
 * ceiling of twenty per two minutes, an attachment ceiling per conversation.
 * Those stop a robot from achieving anything. This stops it from costing
 * anything, which is the part they cannot do: site_chat_bootstrap and the
 * captcha issue both answer without a session, so they are the cheapest thing
 * on the site to ask for in a loop.
 */
function waf_handle_rate_api($ip, $blocking)
{
    if (!waf_is_site_api_request()) {
        return;
    }

    if (waf_bot_rate_exempt(waf_bot_verified())) {
        return;
    }

    // Counting requests against an unresolved or a shared address would
    // count the whole internet as one visitor. See waf_ip_is_counted().
    if (!waf_ip_is_counted($ip)) {
        return;
    }

    // Signed-in staff are exempt, which is what keeps a control panel screen
    // that loads a dozen widgets one request at a time out of this counter.
    // Staff, not any session: a form's auto-registration signs anyone in who
    // types an address, and a member with the chat open is a visitor with
    // the chat open, counted on the allowance sized for that.
    if (waf_user_is_staff()) {
        return;
    }

    $limit = (int) waf_setting('waf_rate_limit_api', 180);

    if ($limit <= 0) {
        $limit = 180;
    }

    if (!waf_rate_exceeded(waf_ip_subject($ip), 'api', $limit, 60)) {
        return;
    }

    waf_log_event($blocking ? 'rate' : 'would-rate', 'rate-api', 'rate', 7, waf_script_name(), $limit . '/min');
    waf_register_offence($ip, 5, $blocking, true);

    if ($blocking) {
        waf_deny(429, waf_reference());
    }
}

/**
 * The allowance for the site's own beacons (waf_beacon_scripts()).
 *
 * They left the sensitive allowance because every page sends them; this
 * keeps a loop posting to them bounded. Over the limit the request gets what
 * the script itself answers a beacon, an empty 204, without running it: the
 * page's script never reads the answer, so a visitor behind a busy shared
 * address loses a view count, never a page. No offence and no line in
 * data/firewall.log - nothing was refused that a person sees, and a fail2ban
 * filter reading DENY lines would ban the readers this bucket spares - and
 * one waf_log row a minute (waf_beacon_bucket_answer()). Monitor mode logs
 * the same row as would-rate and runs the script.
 */
function waf_handle_rate_beacon($ip, $blocking)
{
    if (!in_array(waf_script_name(), waf_beacon_scripts(), true)) {
        return;
    }

    if (waf_bot_rate_exempt(waf_bot_verified())) {
        return;
    }

    // Counting requests against an unresolved or a shared address would
    // count the whole internet as one visitor. See waf_ip_is_counted().
    if (!waf_ip_is_counted($ip)) {
        return;
    }

    $limit = WAF_BEACON_RATE_LIMIT;
    $answer = waf_beacon_bucket_answer(waf_rate_record(waf_ip_subject($ip), 'beacon', 60), $limit);

    if ($answer === 'pass') {
        return;
    }

    if ($answer === 'log') {
        waf_log_event($blocking ? 'rate' : 'would-rate', 'rate-beacon', 'rate', 3, waf_script_name(), $limit . '/min');
    }

    // The same promise waf_deny() keeps: Monitor mode stops nothing.
    if (!$blocking || waf_mode() !== 'block') {
        return;
    }

    if (!headers_sent()) {
        http_response_code(204);
        header('Cache-Control: no-store');
    }

    exit();
}

/**
 * The allowance for the walk-in queue's status read (waf_queue_status_read()).
 *
 * It left the sensitive allowance because every open number page sends it
 * every 15 seconds; this keeps a loop reading it bounded: 240 a minute per
 * address, about 60 people on one address. Over the limit the read gets a
 * 429 without running the script; the page keeps what it shows and reads
 * again at its next tick. As with the beacons (waf_handle_rate_beacon()): no
 * offence, no line in data/firewall.log, one waf_log row a minute
 * (waf_beacon_bucket_answer()), and Monitor mode logs would-rate and runs
 * the script.
 */
function waf_handle_rate_queue_status($ip, $blocking)
{
    if (waf_queue_status_read(isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '', waf_script_name(), $_GET)) {
        waf_rate_small_bucket($ip, $blocking, 'queue_status', WAF_QUEUE_STATUS_RATE_LIMIT, 15);
    }
}

/**
 * The allowance for the values of a kept page's forms (form_values.php),
 * which the page asks for at the first touch of a form. On the sensitive
 * allowance a school or an office behind one address would spend the 30 a
 * minute its sign-ins and orders are then sent with. Over the limit the call
 * gets a 429 without running the script, and the form goes the way of a
 * browser without scripts, so nobody is kept from sending it. The general
 * allowance leaves the call out (waf_counted_alone()).
 */
function waf_handle_rate_form_values($ip, $blocking)
{
    if (waf_script_name() === 'form_values.php') {
        waf_rate_small_bucket($ip, $blocking, 'form_values', WAF_FORM_VALUES_RATE_LIMIT, 60);
    }
}

/**
 * Whether a script's requests are held to an allowance of their own and not
 * to the general one as well: form_values.php, which half the people behind a
 * school's or an office's address could else not ask for, because the pages
 * they had opened spent the same allowance. Pure.
 *
 * @param string $script waf_script_name()
 * @return bool
 */
function waf_counted_alone($script)
{
    return $script === 'form_values.php';
}

/**
 * Counts a request on a bucket of its own and answers it with an empty 429
 * over the limit: no offence, no line in data/firewall.log, one waf_log row a
 * minute (waf_beacon_bucket_answer()); Monitor mode logs would-rate and lets
 * it run.
 *
 * @param string $ip
 * @param bool   $blocking
 * @param string $scope    the counter's name; the rule logged is rate-<scope>
 * @param int    $limit    requests allowed in a minute
 * @param int    $retry    seconds, for Retry-After
 */
function waf_rate_small_bucket($ip, $blocking, $scope, $limit, $retry)
{
    if (waf_bot_rate_exempt(waf_bot_verified())) {
        return;
    }

    // Counting requests against an unresolved or a shared address would
    // count the whole internet as one visitor. See waf_ip_is_counted().
    if (!waf_ip_is_counted($ip)) {
        return;
    }

    $answer = waf_beacon_bucket_answer(waf_rate_record(waf_ip_subject($ip), $scope, 60), $limit);

    if ($answer === 'pass') {
        return;
    }

    if ($answer === 'log') {
        waf_log_event($blocking ? 'rate' : 'would-rate', 'rate-' . str_replace('_', '-', $scope), 'rate', 3, waf_script_name(), $limit . '/min');
    }

    // The same promise waf_deny() keeps: Monitor mode stops nothing.
    if (!$blocking || waf_mode() !== 'block') {
        return;
    }

    if (!headers_sent()) {
        http_response_code(429);
        header('Retry-After: ' . (int) $retry);
        header('Cache-Control: no-store');
    }

    exit();
}

/**
 * The allowance for the ActivityPub inbox (ap_inbox.php).
 *
 * A Fediverse server delivers from a few addresses: one post of a followed
 * account, its boosts and its replies reach the inbox one request each, and
 * a busy server sends them in bursts. The inbox is a credential endpoint
 * (waf_is_api_request()), so the sensitive allowance and the bot policy are
 * not its own; this bucket is, sized for those bursts. Each request costs a
 * signature check and, for an unknown key, a fetch, which is what the limit
 * bounds.
 */
function waf_handle_rate_ap_inbox($ip, $blocking)
{
    if (!waf_request_names_script(array('ap_inbox.php'))) {
        return;
    }

    if (!waf_ip_is_counted($ip)) {
        return;
    }

    $limit = WAF_AP_INBOX_RATE_LIMIT;

    if (!waf_rate_exceeded(waf_ip_subject($ip), 'ap_inbox', $limit, 60)) {
        return;
    }

    waf_log_event($blocking ? 'rate' : 'would-rate', 'rate-ap-inbox', 'rate', 7, waf_script_name(), $limit . '/min');
    waf_register_offence($ip, 5, $blocking, true);

    if ($blocking) {
        waf_deny(429, waf_reference());
    }
}

/**
 * The concurrency ceiling on sensitive scripts. See waf_inflight_limit().
 *
 * Same exemptions as the sensitive rate limit, for the same reasons, and
 * api.php is likewise left to its own allowance. A refusal is a 429 like a
 * rate limit, so a well-behaved client backs off rather than retrying at
 * once - which for a ceiling on open requests is the one response that
 * actually helps.
 */
function waf_handle_inflight($ip, $blocking)
{
    $limit = waf_inflight_limit();

    if ($limit <= 0) {
        return;
    }

    if (waf_bot_rate_exempt(waf_bot_verified())) {
        return;
    }

    // Counting requests against an unresolved or a shared address would
    // count the whole internet as one visitor. See waf_ip_is_counted().
    if (!waf_ip_is_counted($ip)) {
        return;
    }

    // Staff only, as for the sensitive limit.
    if (waf_user_is_staff()) {
        return;
    }

    if (waf_is_api_request() || !waf_is_sensitive_request()) {
        return;
    }

    if (waf_inflight_acquire(waf_ip_subject($ip), $limit, !$blocking)) {
        return;
    }

    // Refused, but no offence: the open requests are not a rate, and an
    // office behind one address sends four forms at once without trying.
    waf_log_event($blocking ? 'rate' : 'would-rate', 'concurrent', 'rate', 7, waf_script_name(), $limit . ' open');

    if ($blocking) {
        waf_deny(429, waf_reference());
    }
}

function waf_handle_scan($ip, $blocking)
{
    $scan = waf_scan_request();

    if (!$scan['hits']) {
        return;
    }

    $threshold = waf_threshold();
    $over = ($scan['score'] >= $threshold);

    // Below the threshold the individual hits are still recorded, at a
    // lower severity. That log is what lets an operator tune sensitivity on
    // evidence from their own traffic instead of guessing.
    $action = $over
        ? ($blocking ? 'block' : 'would-block')
        : 'log';

    $first = $scan['hits'][0];

    waf_log_event(
        $action,
        $first['id'],
        $first['cat'],
        $scan['score'],
        $first['target'],
        $first['matched']
    );

    if (!$over) {
        return;
    }

    waf_register_offence($ip, $scan['score'], $blocking);

    if ($blocking) {
        waf_deny(403, waf_reference());
    }
}

/**
 * Count repeat offences and escalate to a temporary ban.
 *
 * Rationale: a single blocked request costs an attacker nothing, they simply
 * try the next payload. Banning after a handful of hits turns a long probing
 * session into one short one. Bans always expire, and only ever happen in
 * blocking mode - in monitor mode the firewall observes and never acts.
 *
 * $burst marks a rate refusal, and the refusals of one clock minute from one
 * subject are then one offence, not one each. A limit refuses the request
 * after its allowance and every one that follows in the minute, and a page
 * that asks for forty things at once, or an office whose members sign in
 * together at nine, is past it in a second: counted one by one, five
 * refusals banned the address before the minute was out. Folded, a ban needs
 * refusals in six separate minutes of a ten-minute slot, which is what a
 * script does and a person does not; the refusals themselves still answer
 * 429. A signature hit, an attack tool, a spoofed crawler or a wrong key is
 * counted as before: each is its own act.
 *
 * An address staff use is never banned here: a staff session, or a staff
 * sign-in or session activity from the address within the last day
 * (waf_address_has_staff_sign_in()), turns the ban into a would-ban row. The limits still refuse such an
 * address; what they cannot do is lock the operator out of the panel that
 * would lift the ban. Someone sharing the operator's office address is
 * therefore rate-limited but not banned, and the operator bans by hand.
 *
 * @param string $ip       the visitor's address
 * @param int    $score    the weight of the event, for the log line
 * @param bool   $blocking whether the firewall is in block mode
 * @param bool   $burst    whether this is a rate refusal (one offence per
 *                         subject per minute)
 */
function waf_register_offence($ip, $score, $blocking, $burst = false)
{
    if (!$blocking || !waf_setting('waf_auto_ban', 1)) {
        return;
    }

    if (!waf_is_ip($ip) || waf_ip_is_allowed($ip)) {
        return;
    }

    // Banning loopback, the tunnel's own address or the one address an
    // unlisted proxy gives every visitor takes the site off the air.
    if (!waf_ip_is_counted($ip)) {
        return;
    }

    $threshold = (int) waf_setting('waf_auto_ban_threshold', 5);

    if ($threshold <= 0) {
        return;
    }

    // Counted and banned per subject rather than per address: an IPv6 sender
    // rotating through its /64 would otherwise never reach the threshold, and
    // a ban on the one address it used last would cost it nothing.
    $subject = waf_ip_subject($ip);

    // The second and later refusals of a minute are the same event.
    if ($burst && waf_offence_is_repeat($burst, waf_rate_record($subject, 'of', 60))) {
        return;
    }

    // Reuse the rate bucket machinery: a 10 minute window of offences.
    if (waf_rate_record($subject, 'o', 600) <= $threshold) {
        return;
    }

    // Past the threshold. Whether the address is staff's is asked once per
    // slot: a spared address is marked in the 'ob' bucket and its later
    // offences of the slot return here, because unlike a banned address,
    // which is stopped at the door, it goes on sending refused requests, and
    // the sign-in query is a table scan.
    if (waf_rate_hits($subject, 'ob', 600) > 0) {
        return;
    }

    // The rule of the refusal that brought the subject past the threshold,
    // read before the log rows below overwrite it.
    $rule = waf_last_rule();
    $climb = waf_auto_ban_climbs(waf_last_category());

    if ($rule === '') {
        $rule = 'auto-ban';
    }

    if (waf_user_is_staff() || waf_address_has_staff_sign_in($ip)) {
        waf_rate_record($subject, 'ob', 600);
        waf_log_event('would-ban', 'auto-ban', 'ban', $score, 'REMOTE_ADDR', $subject . ' staff address');

        return;
    }

    // A /64 with an allow-listed address inside it is not banned as a whole;
    // see waf_subject_contains_allowed(). The offending address alone is.
    if ($subject !== $ip && waf_subject_contains_allowed($subject)) {
        $subject = $ip;
    }

    $minutes = (int) waf_setting('waf_auto_ban_minutes', 60);

    if ($minutes <= 0) {
        $minutes = 60;
    }

    $applied = waf_auto_ban($subject, $minutes, waf_ban_note($rule, $threshold), $climb);

    // The line names what was banned, for how long it actually is (after a
    // repeat longer than the configured base period) and the rule that
    // brought it, which the Active Automatic Bans table could not say.
    waf_log_event('ban', 'auto-ban', 'ban', $score, 'REMOTE_ADDR', $subject . ' ' . ($applied > 0 ? $applied : $minutes) . ' min' . ($rule === 'auto-ban' ? '' : ' ' . $rule));
    waf_text_log('BAN', $ip, array('minutes' => ($applied > 0 ? $applied : $minutes), 'subject' => $subject, 'rule' => $rule));

    // Nothing else tells the operator: no screen they are on shows a ban as
    // it happens, and a banned operator cannot open the panel to look.
    if ($applied > 0) {
        waf_ban_notice_queue($ip, $subject, $rule, $applied);
    }
}

/**
 * The note an automatic ban is written with: the rule of the refusal that
 * brought the address past the threshold, and the threshold.
 *
 * @param string $rule      waf_last_rule() at the time of the ban; '' or
 *                          'auto-ban' when no refusal rule is known
 * @param int    $threshold the offences a ban takes
 * @return string
 */
function waf_ban_note($rule, $threshold)
{
    $rule = (string) $rule;
    $events = (int) $threshold . '+ firewall events';

    if ($rule === '' || $rule === 'auto-ban') {
        return 'Automatic: ' . $events;
    }

    return 'Automatic: ' . $rule . ', ' . $events;
}

/**
 * Queue the operator's notice of an automatic ban.
 *
 * This file runs before the database and functions.php, so it cannot send
 * mail: it appends one line to data/temp/waf_ban_notice.log, and the next
 * request with functions.php loaded, or the general job, sends it through
 * the site's mail queue (pg_waf_ban_notice_send() in
 * includes/fn/waf_notice.php). The file is capped: a flood of bans past the
 * cap is still in the firewall log, and the burst notice already names it.
 *
 * @param string $ip      the visitor address that was refused
 * @param string $subject what was banned (the address, or its IPv6 /64)
 * @param string $rule    the rule that brought the ban
 * @param int    $minutes the length of the ban in force
 * @return void
 */
function waf_ban_notice_queue($ip, $subject, $rule, $minutes)
{
    $file = dirname(__FILE__) . '/data/temp/waf_ban_notice.log';

    if (@filesize($file) > 65536) {
        return;
    }

    @file_put_contents($file, waf_ban_notice_line(time(), $ip, $subject, $rule, $minutes), FILE_APPEND | LOCK_EX);
}

/**
 * One line of data/temp/waf_ban_notice.log: time, address, banned subject,
 * rule and minutes, tab-separated.
 *
 * @param int    $when
 * @param string $ip
 * @param string $subject
 * @param string $rule
 * @param int    $minutes
 * @return string
 */
function waf_ban_notice_line($when, $ip, $subject, $rule, $minutes)
{
    $rule = substr(preg_replace('/[^A-Za-z0-9._:-]/', '', (string) $rule), 0, 40);

    return (int) $when
        . "\t" . preg_replace('/\s+/', '', (string) $ip)
        . "\t" . preg_replace('/\s+/', '', (string) $subject)
        . "\t" . (($rule === '') ? 'auto-ban' : $rule)
        . "\t" . max(0, (int) $minutes) . "\n";
}

/**
 * Read one line of data/temp/waf_ban_notice.log (waf_ban_notice_line()).
 *
 * @param string $line
 * @return array|null array('when', 'ip', 'subject', 'rule', 'minutes'), or
 *                    null for a line that cannot be read
 */
function waf_ban_notice_parse($line)
{
    $parts = explode("\t", trim((string) $line));

    if (count($parts) !== 5) {
        return null;
    }

    $when = (int) $parts[0];

    if ($when <= 0 || !waf_is_ip($parts[1])) {
        return null;
    }

    // The subject is the address or a range of it, never free text: it is
    // printed into a mail and a link.
    $slash = strpos($parts[2], '/');
    $address = ($slash === false) ? $parts[2] : substr($parts[2], 0, $slash);

    if (!waf_is_ip($address) || ($slash !== false && !ctype_digit(substr($parts[2], $slash + 1)))) {
        return null;
    }

    $rule = preg_replace('/[^A-Za-z0-9._:-]/', '', $parts[3]);

    return array(
        'when'    => $when,
        'ip'      => $parts[1],
        'subject' => $parts[2],
        'rule'    => ($rule === '') ? 'auto-ban' : $rule,
        'minutes' => max(0, (int) $parts[4]),
    );
}

/**
 * Whether a rate refusal repeats one already counted this minute.
 *
 * @param bool $burst       whether the offence is a rate refusal
 * @param int  $minute_hits the subject's refusals in the current clock
 *                          minute, this one included (waf_rate_record());
 *                          0 when the bucket could not be written, which
 *                          counts the refusal rather than losing it
 * @return bool
 */
function waf_offence_is_repeat($burst, $minute_hits)
{
    return ($burst && ((int) $minute_hits > 1));
}

/**
 * Forget the offences counted against an address or a range, when its ban
 * is released or the address is allowed.
 *
 * The buckets are keyed on the subject (the address, or the /64 a ban names)
 * and keep their count until the ten-minute slot rolls over. Released
 * without this, the next refusal put the ban straight back and the Release
 * button looked as if it had done nothing.
 *
 * @param string $stored the address or range as the ban row holds it
 */
function waf_offence_clear($stored)
{
    $keys = array((string) $stored);

    if (waf_is_ip($stored)) {
        $keys[] = waf_ip_subject($stored);
    }

    foreach (array_unique($keys) as $key) {
        waf_rate_clear($key, 'o');
        waf_rate_clear($key, 'of');
        waf_rate_clear($key, 'ob');
    }
}
