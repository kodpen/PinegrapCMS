<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the Calls card of the Workspace settings
 * (includes/workspace/calls_settings.php): the address checks, the typed
 * relay secret and the relay user.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function test_workspace_calls_settings_hunt_stun_takes_no_transport()
{
	// A STUN URI has no query part (RFC 7064); Chromium refuses to build an
	// RTCPeerConnection with one, so every call of the site failed.
	$stun = ws_call_ice_lines('stun:stun.example.com:3478?transport=udp stuns:a.example.org?transport=tcp', array('stun', 'stuns'));
	pg_assert_same(array(), $stun['list'], 'a STUN line with a transport is not kept');
	pg_assert_same(array('stun:stun.example.com:3478?transport=udp', 'stuns:a.example.org?transport=tcp'), $stun['bad'], 'it is refused');

	$turn = ws_call_ice_lines('turn:relay.example.com:3478?transport=udp', array('turn', 'turns'));
	pg_assert_same(array('turn:relay.example.com:3478?transport=udp'), $turn['list'], 'a relay keeps its transport');

	// A line saved before the check must not break the calls: it is left out.
	$settings = array('on' => true, 'stun' => array('stun:old.example.com?transport=udp', 'stun:good.example.com'), 'turn_url' => array('turn:relay.example.com', 'http://x'), 'turn_user' => '');
	$ice = ws_call_ice_servers_from($settings, 'secret', 1000);
	pg_assert_same(array('stun:good.example.com'), $ice[0]['urls'], 'a stored STUN line with a transport is left out');
	pg_assert_same(array('turn:relay.example.com'), $ice[1]['urls'], 'a stored line that is no relay address is left out');

	$only_bad = array('on' => true, 'stun' => array('stun:old.example.com?transport=udp'), 'turn_url' => array('http://x'), 'turn_user' => '');
	pg_assert_same(array(array('urls' => array(WS_CALL_DEFAULT_STUN))), ws_call_ice_servers_from($only_bad, 'secret', 1000), 'nothing valid stored: the default STUN, no relay');
}
