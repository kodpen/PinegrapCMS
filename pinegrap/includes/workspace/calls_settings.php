<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Calls settings: the switch (off until someone turns it on,
 * so an upgraded site gets no call buttons by surprise), the STUN addresses
 * the browsers ask for their public route, and an optional TURN relay.
 *
 * Kept in config_text, no schema of its own: `ws_calls` holds the plain
 * settings as JSON (on, stun, turn_url, turn_user) and `ws_calls_turn_secret`
 * the relay's shared secret, sealed with encrypt_string_with_iv() and listed
 * in pg_reseal_registry(). The secret is never drawn back, never in an API
 * or MCP answer and never logged; a call's members get time-limited
 * credentials made from it (the TURN REST scheme: username
 * "<expiry>:<user>", password base64(HMAC-SHA1(secret, username))).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The STUN address used while the card names none: a third party the browsers reach. */
define('WS_CALL_DEFAULT_STUN', 'stun:stun.l.google.com:19302');

/** Seconds a member's TURN credentials stay valid. */
define('WS_CALL_TURN_LIFE', 21600);

/** Seconds before their expiry a live member's TURN credentials are renewed. */
define('WS_CALL_TURN_RENEW', 3600);

/** The most STUN or TURN addresses the card keeps. */
define('WS_CALL_ICE_MAX', 5);

/** The longest relay user kept, as the card's box allows. */
define('WS_CALL_TURN_USER_MAX', 64);

/**
 * The plain settings read from their stored JSON. Unknown keys, a secret
 * among them, are dropped. Missing or broken JSON reads as off. Pure.
 *
 * @param string $json
 * @return array on (bool), stun (string[]), turn_url (string[]), turn_user (string), background (bool)
 */
function ws_calls_settings_parse($json)
{
    $data = json_decode((string) $json, true);
    $data = is_array($data) ? $data : array();
    $list = function ($value) {
        return array_values(array_filter(array_map('strval', is_array($value) ? $value : array()), 'strlen'));
    };

    return array(
        'on'        => !empty($data['on']),
        'stun'      => $list($data['stun'] ?? null),
        'turn_url'  => $list($data['turn_url'] ?? null),
        'turn_user' => (string) ($data['turn_user'] ?? ''),
        'background' => !empty($data['background']),
    );
}

/**
 * The site's call settings, with whether a TURN secret is stored (never the
 * secret itself).
 *
 * @return array ws_calls_settings_parse() + secret_set (bool)
 */
function ws_calls_settings()
{
    $settings = ws_calls_settings_parse(pg_config_text('ws_calls'));
    $settings['secret_set'] = (pg_config_text('ws_calls_turn_secret') !== '');

    return $settings;
}

/**
 * Are calls on: the tables are there and the card's switch is on.
 *
 * @return bool
 */
function ws_calls_on()
{
    if (!ws_calls_ready()) {
        return false;
    }

    $settings = ws_calls_settings();

    return $settings['on'];
}

/**
 * May this person change the Calls card: a team member with the Workspace
 * settings right.
 *
 * @param array $viewer ws_viewer()
 * @return bool
 */
function ws_calls_settings_allowed($viewer)
{
    return !empty($viewer['member']) && !empty($viewer['settings']);
}

/**
 * May this person change the relay (TURN) part and ask for a test with its
 * credentials: an administrator, as with the other services' keys.
 *
 * @param array $viewer ws_viewer()
 * @return bool
 */
function ws_calls_turn_allowed($viewer)
{
    return ws_calls_settings_allowed($viewer) && isset($viewer['role']) && ((int) $viewer['role'] === 0);
}

/**
 * A STUN row without its query part: a STUN URI has none (RFC 7064, the
 * ?transport= parameter belongs to TURN) and Chromium refuses to build an
 * RTCPeerConnection with one. The row keeps its host and port, so a site's
 * own server stays in use. Any other row is returned as given. Pure.
 *
 * @param string $line
 * @return string
 */
function ws_call_stun_line_trim($line)
{
    $line = (string) $line;

    if (!preg_match('/^stuns?:/i', $line) || (strpos($line, '?') === false)) {
        return $line;
    }

    return substr($line, 0, strpos($line, '?'));
}

/**
 * The addresses of one box, one a line (commas and spaces split too),
 * checked against the scheme(s) allowed: host[:port], and for turn:/turns:
 * an optional ?transport=udp|tcp. A STUN row's query part is dropped
 * (ws_call_stun_line_trim()), on the save and on the read alike. Pure.
 *
 * @param string   $text
 * @param string[] $schemes e.g. array('stun', 'stuns')
 * @return array list (string[], the valid ones, WS_CALL_ICE_MAX at most), bad (string[], the
 *               refused ones), over (string[], valid ones past the limit)
 */
function ws_call_ice_lines($text, $schemes)
{
    $list = array();
    $bad = array();
    $over = array();
    $pattern = '/^(' . implode('|', array_map('preg_quote', $schemes)) . '):(\[[0-9a-f:.]+\]|[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?)(:[0-9]{1,5})?(\?transport=(udp|tcp))?$/i';

    foreach (preg_split('/[\s,]+/', trim((string) $text)) as $line) {
        if ($line === '') {
            continue;
        }

        // Scheme, host and transport are case-insensitive: one case, so the
        // same address in another case is no second entry.
        $line = ws_call_stun_line_trim(strtolower($line));

        $port = preg_match('/:([0-9]{1,5})(\?|$)/', $line, $match) ? (int) $match[1] : 1;

        $query_ok = (strpos($line, '?') === false) || (stripos($line, 'turn') === 0);

        if (preg_match($pattern, $line) && $query_ok && ($port >= 1) && ($port <= 65535)) {
            if (!in_array($line, $list, true)) {
                $list[] = $line;
            }
        } else {
            $bad[] = $line;
        }
    }

    if (count($list) > WS_CALL_ICE_MAX) {
        $over = array_slice($list, WS_CALL_ICE_MAX);
        $list = array_slice($list, 0, WS_CALL_ICE_MAX);
    }

    return array('list' => $list, 'bad' => $bad, 'over' => $over);
}

/**
 * The sentence refusing a box's addresses: the first bad line, else the
 * limit; '' when the box is fine. Pure.
 *
 * @param array $lines ws_call_ice_lines()
 * @param bool  $relay the relay's box
 * @return string
 */
function ws_call_ice_lines_error($lines, $relay)
{
    if (!empty($lines['bad'])) {
        return lang(array('string' => $relay ? 'Not a relay address: {var:1}' : 'Not a STUN address: {var:1}', 'vars' => $lines['bad'][0]));
    }

    if (!empty($lines['over'])) {
        return lang(array('string' => 'At most {var:1} addresses can be entered here.', 'vars' => WS_CALL_ICE_MAX));
    }

    return '';
}

/**
 * Time-limited TURN credentials made from the shared secret (the TURN REST
 * scheme coturn's use-auth-secret and most relay services take). Pure.
 *
 * @param string $secret
 * @param string $user  the label after the expiry ('' gives "pinegrap")
 * @param int    $now
 * @param int    $life  seconds
 * @return array username, credential
 */
function ws_call_turn_credentials($secret, $user, $now, $life = WS_CALL_TURN_LIFE)
{
    $user = substr(preg_replace('/[^A-Za-z0-9_.@-]/', '', (string) $user), 0, WS_CALL_TURN_USER_MAX);
    $username = ((int) $now + (int) $life) . ':' . (($user !== '') ? $user : 'pinegrap');

    return array(
        'username'   => $username,
        'credential' => base64_encode(hash_hmac('sha1', $username, (string) $secret, true)),
    );
}

/**
 * The RTCIceServer list for given settings: the STUN addresses (the default
 * when none), then the TURN addresses with credentials when a secret is
 * given. Without a secret no TURN entry is made. The stored lines are checked
 * again, so one saved before a check existed is left out instead of making
 * the browser refuse the whole list. Pure.
 *
 * @param array  $settings ws_calls_settings_parse()
 * @param string $secret   the opened TURN secret, '' for none
 * @param int    $now
 * @return array[]
 */
function ws_call_ice_servers_from($settings, $secret, $now)
{
    $stun = ws_call_ice_lines(implode("\n", (array) ($settings['stun'] ?? array())), array('stun', 'stuns'))['list'];
    $turn = ws_call_ice_lines(implode("\n", (array) ($settings['turn_url'] ?? array())), array('turn', 'turns'))['list'];
    $servers = array(array('urls' => $stun ? $stun : array(WS_CALL_DEFAULT_STUN)));

    if (((string) $secret !== '') && $turn) {
        $servers[] = array('urls' => $turn) + ws_call_turn_credentials($secret, $settings['turn_user'] ?? '', $now);
    }

    return $servers;
}

/**
 * The stored TURN secret, opened. Only for a call's member's credentials
 * and the card's test; never printed.
 *
 * @return string '' when none is stored or it does not open
 */
function ws_calls_turn_secret()
{
    $stored = pg_config_text('ws_calls_turn_secret');

    if (($stored === '') || (strpos($stored, ':') === false) || !function_exists('decode_ssl_keys') || !defined('ENCRYPTION_KEY')) {
        return '';
    }

    list($cipher, $iv) = explode(':', $stored, 2);

    return trim((string) decode_ssl_keys($cipher, $iv));
}

/**
 * Are a live member's TURN credentials due for renewal? The browser holds
 * them for the whole call, so a call longer than WS_CALL_TURN_LIFE would
 * reach the relay with expired ones; the read of the live call renews them
 * in their last WS_CALL_TURN_RENEW seconds. Pure.
 *
 * @param int $held_until the expiry of the credentials the browser holds, 0 when it holds none
 * @param int $now
 * @return bool
 */
function ws_call_ice_renew_due($held_until, $now)
{
    $held_until = (int) $held_until;

    return ($held_until > 0) && (($held_until - (int) $now) <= WS_CALL_TURN_RENEW);
}

/**
 * Whether a secret is stored that does not open (a site restored without its
 * encryption key): calls then go without the relay.
 *
 * @param array $settings ws_calls_settings()
 * @return bool
 */
function ws_calls_turn_secret_lost($settings)
{
    return !empty($settings['secret_set']) && (ws_calls_turn_secret() === '');
}

/**
 * The ICE servers of a call's member: STUN and, with a relay, fresh TURN
 * credentials. Called only after a start or join was granted (the panel's
 * ws_call_start / ws_call_join, the guest page's call_join), or for a live
 * member whose credentials are due (ws_call_ice_renew_due()) in the read of
 * the call (ws_call_sync, the guest page's call_sync).
 *
 * @return array[]
 */
function ws_call_member_ice()
{
    return ws_call_ice_servers_from(ws_calls_settings(), ws_calls_turn_secret(), time());
}

/**
 * The card on Site Settings › Channels. Off, STUN, the relay (an
 * administrator's) and the browser's test.
 *
 * @param array $viewer ws_viewer()
 * @return string HTML, '' when the person may not change it or calls are not in the database
 */
function ws_calls_settings_card($viewer)
{
    if (!ws_calls_ready() || !ws_calls_settings_allowed($viewer)) {
        return '';
    }

    $settings = ws_calls_settings();
    $settings['background_ready'] = $settings['background'] && ws_call_background_ready();
    $settings['secret_lost'] = ws_calls_turn_secret_lost($settings);

    return ws_calls_settings_card_html($settings, ws_calls_turn_allowed($viewer), OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/api.php');
}

/**
 * The card's markup for given settings. The secret is never an input's
 * value: the box is drawn empty and says whether one is stored.
 *
 * @param array  $settings ws_calls_settings() + background_ready, secret_lost (bool)
 * @param bool   $admin    may change the relay
 * @param string $api_url
 * @return string
 */
function ws_calls_settings_card_html($settings, $admin, $api_url)
{
    $disabled = $admin ? '' : ' disabled';
    $state = $settings['on']
        ? '<span class="pg-pill pg-pill-success">' . h(lang('On')) . '</span>'
        : '<span class="pg-pill">' . h(lang('Off')) . '</span>';
    $secret_help = $settings['secret_set']
        ? lang('A secret is stored. Type a new one to replace it.')
        : lang('The shared secret of the relay (static-auth-secret).');
    $background_help = lang('The site fetches the segmentation model once (about 15 MB) and serves it itself.')
        . ((!empty($settings['background']) && empty($settings['background_ready'])) ? ' ' . lang('The files are not there for this version: Save fetches them again.') : '');

    // The fields under the switch are shown while it is on and posted
    // either way, so turning calls off keeps what they hold.
    return '
    <div id="pgset-ws-calls" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 d-flex flex-wrap align-items-center gap-3">
                <span class="pg-title-section ws-grow">' . h(lang('Calls')) . '</span>
                ' . $state . '
            </div>
            <div class="card-body" data-ws-calls-card data-api="' . h($api_url) . '">
                <input type="hidden" name="ws_calls_card" value="1">
                <div class="pg-set-switch-row px-0">
                    <span class="pg-set-fold-text"><label class="pg-field-label mb-0" for="ws_calls_on">' . h(lang('Voice and video calls in the channels')) . '</label>
                        <span class="pg-set-fold-line" id="ws_calls_on-help">' . h(lang('From browser to browser; nothing is recorded. Off, no call can be started.')) . '</span></span>
                    <input type="checkbox" class="pg-switch" name="ws_calls_on" value="1" id="ws_calls_on" aria-describedby="ws_calls_on-help" data-ws-calls-switch' . ($settings['on'] ? ' checked' : '') . '>
                </div>
                <div data-ws-calls-more' . ($settings['on'] ? '' : ' hidden') . '>
                    <h3 class="pg-group-label mt-5 mb-3">' . h(lang('Background effects')) . '</h3>
                    <div class="pg-set-switch-row px-0 pt-0">
                        <span class="pg-set-fold-text" id="ws_calls_background_text"><label class="pg-field-label mb-0" for="ws_calls_background">' . h(lang('Blur and remove the background of one\'s own camera')) . '</label>
                            <span class="pg-set-fold-line" id="ws_calls_background-help">' . h($background_help) . '</span></span>
                        <input type="checkbox" class="pg-switch" name="ws_calls_background" value="1" id="ws_calls_background" aria-describedby="ws_calls_background-help"' . (!empty($settings['background']) ? ' checked' : '') . ' data-pg-feedback-in="ws_calls_background_text">
                    </div>
                    <h3 class="pg-group-label mt-5 mb-3">' . h(lang('Connection (STUN)')) . '</h3>
                    <div class="mb-5">
                        <label class="pg-field-label" for="ws_calls_stun">' . h(lang('STUN addresses')) . '</label>
                        <textarea class="pg-input pg-input-sm font-monospace" name="ws_calls_stun" id="ws_calls_stun" rows="2" placeholder="' . h(WS_CALL_DEFAULT_STUN) . '" aria-describedby="ws_calls_stun-help">' . h(implode("\n", $settings['stun'])) . '</textarea>
                        <div class="pg-field-help" id="ws_calls_stun-help">' . h(lang(array(
                            'string' => 'One a line. Left empty, {var:1} is used.',
                            'vars'   => WS_CALL_DEFAULT_STUN,
                        ))) . '</div>
                    </div>
                    <h3 class="pg-group-label mt-5 mb-3">' . h(lang('Relay server (TURN)')) . '</h3>
                    <div class="mb-5">
                        <label class="pg-field-label" for="ws_calls_turn_url">' . h(lang('Relay addresses')) . '</label>
                        <textarea class="pg-input pg-input-sm font-monospace" name="ws_calls_turn_url" id="ws_calls_turn_url" rows="2" placeholder="turn:turn.example.com:3478" autocomplete="off" aria-describedby="ws_calls_turn_url-help"' . $disabled . '>' . h(implode("\n", $settings['turn_url'])) . '</textarea>
                        <div class="pg-field-help" id="ws_calls_turn_url-help">' . h(lang('Optional: for the one person in ten who cannot connect directly.')) . '</div>
                    </div>
                    <div class="row g-5 mb-5">
                        <div class="sm:col-6">
                            <label class="pg-field-label" for="ws_calls_turn_user">' . h(lang('User')) . '</label>
                            <input class="pg-input pg-input-sm font-monospace" type="text" name="ws_calls_turn_user" id="ws_calls_turn_user" value="' . h($settings['turn_user']) . '" maxlength="' . WS_CALL_TURN_USER_MAX . '" placeholder="pinegrap" autocomplete="off"' . $disabled . '>
                        </div>
                        <div class="sm:col-6">
                            <label class="pg-field-label" for="ws_calls_turn_secret">' . h(lang('Secret')) . '</label>
                            <input data-pg-secret class="pg-input pg-input-sm font-monospace" type="password" name="ws_calls_turn_secret" id="ws_calls_turn_secret" value="" autocomplete="new-password" aria-describedby="ws_calls_turn_secret-help"' . $disabled . '>
                            <div class="pg-field-help" id="ws_calls_turn_secret-help">' . (empty($settings['secret_lost']) ? h($secret_help) : '<span class="fg-danger">' . h(lang('The stored value cannot be read with this site\'s encryption key. Enter it again.')) . '</span>') . '</div>
                            ' . (($admin && $settings['secret_set']) ? '<label class="pg-text-2" for="ws_calls_turn_secret_clear"><input class="pg-checkbox" type="checkbox" name="ws_calls_turn_secret_clear" value="1" id="ws_calls_turn_secret_clear"> <span>' . h(lang('Remove the stored secret')) . '</span></label>' : '') . '
                        </div>
                    </div>
                    <div class="pg-field-help mb-5" data-ws-calls-no-relay' . (empty($settings['turn_url']) ? '' : ' hidden') . '>' . h(lang('No relay is entered. About one pair of people in ten cannot connect directly, as one of the two networks blocks it: their calls need a relay.')) . '</div>
                    ' . ($admin ? '' : '<div class="pg-field-help mb-5">' . h(lang('Only an administrator can change the relay.')) . '</div>') . '
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-calls-test>' . h(lang('Test the connection')) . '</button>
                        <span class="pg-text-2" data-ws-calls-result role="status" aria-live="polite"></span>
                    </div>
                </div>
            </div>
        </div>
    </div>' . ws_calls_settings_script();
}

/**
 * The card's test: asks the server for the ICE servers of what the boxes
 * hold, gathers candidates in this browser for a few seconds and says what
 * it found (a public address through STUN, a relay through TURN).
 *
 * @return string
 */
function ws_calls_settings_script()
{
    $words = array(
        'running'   => lang('Testing…'),
        'none'      => lang('Nothing answered: the browser found no public address. Check the STUN addresses, or a firewall that blocks UDP.'),
        'stun'      => lang('STUN works: the browser found its public address.'),
        'no_stun'   => lang('STUN did not answer.'),
        'turn'      => lang('The relay works: the browser got a relayed address.'),
        'no_turn'   => lang('The relay did not answer: check its address, the user and the secret.'),
        'no_browser' => lang('This browser cannot test calls.'),
        'failed'    => lang('Something went wrong. Please try again.'),
    );

    return '
        <script>
        (function () {
            if (window.pgWsCallsTestBound) {
                return;
            }

            window.pgWsCallsTestBound = true;
            var words = ' . json_encode($words, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';

            function gather(servers) {
                return new Promise(function (resolve) {
                    var found = { srflx: false, relay: false };
                    var pc = new RTCPeerConnection({ iceServers: servers });
                    var done = function () {
                        try { pc.close(); } catch (e) {}
                        resolve(found);
                    };

                    pc.onicecandidate = function (event) {
                        if (!event.candidate) {
                            done();
                            return;
                        }

                        var type = event.candidate.type || ((/ typ (\w+)/.exec(event.candidate.candidate || \'\') || [])[1]);

                        if (type === \'srflx\' || type === \'relay\') {
                            found[type] = true;
                        }
                    };
                    pc.createDataChannel(\'test\');
                    pc.createOffer().then(function (offer) { return pc.setLocalDescription(offer); }).catch(done);
                    setTimeout(done, 8000);
                });
            }

            // The fields under the switch follow it; hidden ones still post.
            document.addEventListener(\'change\', function (event) {
                var box = event.target;

                if (!box.matches || !box.matches(\'[data-ws-calls-switch]\')) {
                    return;
                }

                var card = box.closest(\'[data-ws-calls-card]\');
                var more = card ? card.querySelector(\'[data-ws-calls-more]\') : null;

                if (more) {
                    more.hidden = !box.checked;
                }
            });

            // The line that no relay is entered goes once one is typed.
            document.addEventListener(\'input\', function (event) {
                var box = event.target;
                var card = (box.name === \'ws_calls_turn_url\') ? box.closest(\'[data-ws-calls-card]\') : null;
                var line = card ? card.querySelector(\'[data-ws-calls-no-relay]\') : null;

                if (line) {
                    line.hidden = box.value.trim() !== \'\';
                }
            });

            document.addEventListener(\'click\', function (event) {
                var button = event.target.closest ? event.target.closest(\'[data-ws-calls-test]\') : null;
                var card = button ? button.closest(\'[data-ws-calls-card]\') : null;

                if (!card) {
                    return;
                }

                var result = card.querySelector(\'[data-ws-calls-result]\');
                var value = function (name) {
                    var field = card.querySelector(\'[name="\' + name + \'"]\');
                    return field ? field.value : \'\';
                };

                if (!window.RTCPeerConnection) {
                    result.textContent = words.no_browser;
                    return;
                }

                button.disabled = true;
                result.textContent = words.running;
                window.pgTokenFetch({
                    action: \'ws_calls_test_ice\',
                    stun: value(\'ws_calls_stun\'),
                    turn_url: value(\'ws_calls_turn_url\'),
                    turn_user: value(\'ws_calls_turn_user\'),
                    turn_secret: value(\'ws_calls_turn_secret\')
                }).then(function (json) {
                    if (!json || json.status !== \'success\') {
                        var refused = new Error((json && json.message) || words.failed);

                        refused.said = true;
                        throw refused;
                    }

                    var data = json.data || {};

                    return gather(data.ice || []).then(function (found) {
                        var lines = [found.srflx ? words.stun : (found.relay ? words.no_stun : words.none)];

                        if (data.turn) {
                            lines.push(found.relay ? words.turn : words.no_turn);
                        }

                        result.textContent = lines.join(\' \');
                    });
                }).catch(function (error) {
                    // Only a refusal of the server is shown as it came: a
                    // lost request or an answer that is not JSON carries
                    // the text of the browser itself.
                    result.textContent = (error && error.said && error.message) || words.failed;
                }).then(function () {
                    button.disabled = false;
                });
            });
        })();
        </script>';
}

/**
 * The ICE servers the card's test gathers against, from the boxes as typed:
 * a typed secret, else the stored one. The relay part only for an
 * administrator. The credentials go to the person testing, nowhere else.
 *
 * @param array $viewer  ws_viewer()
 * @param array $request stun, turn_url, turn_user, turn_secret
 * @return array ok, error, ice, turn (bool: a relay is being tested)
 */
function ws_calls_test_ice($viewer, $request)
{
    if (!ws_calls_settings_allowed($viewer)) {
        return array('ok' => false, 'error' => lang('Access denied.'));
    }

    $stun = ws_call_ice_lines((string) ($request['stun'] ?? ''), array('stun', 'stuns'));

    if (ws_call_ice_lines_error($stun, false) !== '') {
        return array('ok' => false, 'error' => ws_call_ice_lines_error($stun, false));
    }

    $settings = array('stun' => $stun['list'], 'turn_url' => array(), 'turn_user' => '');
    $secret = '';

    if (ws_calls_turn_allowed($viewer)) {
        $turn = ws_call_ice_lines((string) ($request['turn_url'] ?? ''), array('turn', 'turns'));

        if (ws_call_ice_lines_error($turn, true) !== '') {
            return array('ok' => false, 'error' => ws_call_ice_lines_error($turn, true));
        }

        $settings['turn_url'] = $turn['list'];
        $settings['turn_user'] = trim((string) ($request['turn_user'] ?? ''));
        // Trimmed as the save trims it, so the test makes the credentials
        // the calls will get.
        $secret = trim((string) ($request['turn_secret'] ?? ''));
        $secret = ($secret !== '') ? $secret : ws_calls_turn_secret();
    }

    $ice = ws_call_ice_servers_from($settings, $secret, time());

    return array('ok' => true, 'error' => '', 'ice' => $ice, 'turn' => count($ice) > 1);
}

/**
 * What a save of the card writes, from the posted fields and what is
 * stored: the JSON row and the secret's fate. Pure.
 *
 * @param array $stored ws_calls_settings()
 * @param array $post
 * @param bool  $admin  may change the relay
 * @return array ok, field, error, settings (to store), secret ('keep', 'clear' or the new secret), changed (bool)
 */
function ws_calls_settings_from_post($stored, $post, $admin)
{
    $stun = ws_call_ice_lines((string) ($post['ws_calls_stun'] ?? ''), array('stun', 'stuns'));

    if (ws_call_ice_lines_error($stun, false) !== '') {
        return array('ok' => false, 'field' => 'ws_calls_stun', 'error' => ws_call_ice_lines_error($stun, false));
    }

    $settings = array(
        'on'        => !empty($post['ws_calls_on']),
        'stun'      => $stun['list'],
        'turn_url'  => $stored['turn_url'],
        'turn_user' => $stored['turn_user'],
        'background' => !empty($post['ws_calls_background']),
    );
    $secret = 'keep';

    if ($admin) {
        $turn = ws_call_ice_lines((string) ($post['ws_calls_turn_url'] ?? ''), array('turn', 'turns'));

        if (ws_call_ice_lines_error($turn, true) !== '') {
            return array('ok' => false, 'field' => 'ws_calls_turn_url', 'error' => ws_call_ice_lines_error($turn, true));
        }

        $settings['turn_url'] = $turn['list'];
        $settings['turn_user'] = substr(preg_replace('/[^A-Za-z0-9_.@-]/', '', trim((string) ($post['ws_calls_turn_user'] ?? ''))), 0, WS_CALL_TURN_USER_MAX);
        // Trimmed: the stored secret is read back trimmed
        // (ws_calls_turn_secret()), so spaces kept here would sign the
        // credentials with another secret than the relay's.
        $typed = trim((string) ($post['ws_calls_turn_secret'] ?? ''));

        if ($typed !== '') {
            $secret = $typed;
        } elseif (!empty($post['ws_calls_turn_secret_clear'])) {
            $secret = 'clear';
        }

        if (!empty($settings['turn_url']) && ($secret === 'clear' || (($secret === 'keep') && empty($stored['secret_set'])))) {
            return array('ok' => false, 'field' => 'ws_calls_turn_secret', 'error' => lang('A relay needs its secret.'));
        }
    }

    $before = array('on' => $stored['on'], 'stun' => $stored['stun'], 'turn_url' => $stored['turn_url'], 'turn_user' => $stored['turn_user'], 'background' => !empty($stored['background']));
    $changed = ($settings !== $before) || ($secret !== 'keep');

    return array('ok' => true, 'field' => '', 'error' => '', 'settings' => $settings, 'secret' => $secret, 'changed' => $changed);
}

/**
 * The card's save, with the pane's Save: nothing when the card was not in
 * the form or the person may not change it. A refused box is marked and
 * nothing of the card is written. The Site Log line and the audit row name
 * what changed, never the secret.
 *
 * @param array    $viewer ws_viewer()
 * @param array    $post
 * @param callable $refuse function ($field, $sentence)
 * @return bool whether it was written
 */
function ws_calls_settings_save($viewer, $post, $refuse)
{
    if (empty($post['ws_calls_card']) || !ws_calls_ready() || !ws_calls_settings_allowed($viewer)) {
        return false;
    }

    $stored = ws_calls_settings();
    $result = ws_calls_settings_from_post($stored, $post, ws_calls_turn_allowed($viewer));

    if (!$result['ok']) {
        $refuse($result['field'], $result['error']);

        return false;
    }

    // Background effects on: the pinned files are fetched now (at once
    // when they are already there for these pins); a refused fetch keeps
    // the card unwritten. Off: the files are deleted.
    if ($result['settings']['background']) {
        $fetched = ws_call_background_fetch();

        if (!$fetched['ok']) {
            $refuse('ws_calls_background', $fetched['error']);

            return false;
        }
    } else {
        ws_call_background_remove();
    }

    if (!$result['changed']) {
        return false;
    }

    if ($result['secret'] === 'clear') {
        pg_config_text_save('ws_calls_turn_secret', '');
    } elseif ($result['secret'] !== 'keep') {
        list($cipher, $iv) = encrypt_string_with_iv($result['secret']);
        pg_config_text_save('ws_calls_turn_secret', $cipher . ':' . $iv);
    }

    pg_config_text_save('ws_calls', json_encode($result['settings'], JSON_UNESCAPED_SLASHES));

    $after = $result['settings'];
    $after['turn_secret'] = ($result['secret'] === 'keep') ? 'kept' : (($result['secret'] === 'clear') ? 'removed' : 'replaced');
    log_activity('Workspace call settings were changed (calls ' . ($after['on'] ? 'on' : 'off') . ').');

    if (function_exists('pg_audit')) {
        pg_audit('update', 'settings', 0, array('on' => $stored['on'], 'stun' => $stored['stun'], 'turn_url' => $stored['turn_url'], 'turn_user' => $stored['turn_user'], 'background' => !empty($stored['background'])), $after, 'workspace_calls');
    }

    return true;
}
