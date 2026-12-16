<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the post-quantum key exchange line of System Status
 * (includes/fn/ops_alerts.php): curl's answer to the probe becomes one of
 * three outcomes, and each outcome its line: a pass, a quiet note, or not
 * tested with the TLS library named.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// curl's answer: a completed handshake is offered, a failed handshake is
// refused, anything else cannot be told from this server.
function test_ops_pq_key_exchange_outcome()
{
	pg_assert_same('offered', pg_ops_pq_key_exchange_outcome(true, 0));
	pg_assert_same('refused', pg_ops_pq_key_exchange_outcome(true, 35));

	// CURLE_SSL_CIPHER: OpenSSL before 3.5 does not know the group.
	pg_assert_same('untested', pg_ops_pq_key_exchange_outcome(true, 59));

	// Could not resolve, could not connect, timed out.
	pg_assert_same('untested', pg_ops_pq_key_exchange_outcome(true, 6));
	pg_assert_same('untested', pg_ops_pq_key_exchange_outcome(true, 7));
	pg_assert_same('untested', pg_ops_pq_key_exchange_outcome(true, 28));

	// No CURLOPT_SSL_EC_CURVES (PHP before 8.2): nothing was tried.
	pg_assert_same('untested', pg_ops_pq_key_exchange_outcome(false, 0));
}

// Offered is a pass with the colour's own word.
function test_ops_pq_key_exchange_line_offered()
{
	$line = pg_ops_pq_key_exchange_line(array('outcome' => 'offered', 'tls' => 'OpenSSL/3.5.9'));

	pg_assert_same('fg-success', $line['color']);
	pg_assert_same('This site\'s HTTPS offers post-quantum key exchange.', $line['content']);
	pg_assert_same('', $line['value']);
}

// Refused is a quiet note that names who sets it, never a warning.
function test_ops_pq_key_exchange_line_refused()
{
	$line = pg_ops_pq_key_exchange_line(array('outcome' => 'refused', 'tls' => 'OpenSSL/3.5.9'));

	pg_assert_same('fg-secondary', $line['color']);
	pg_assert_same('This site\'s HTTPS does not offer post-quantum key exchange yet. It is set on the web server or the service in front of it: ask your host.', $line['content']);
	pg_assert_same('Not offered', $line['value']);
}

// Untested names the TLS library; an unknown outcome or a reading without
// one is untested too.
function test_ops_pq_key_exchange_line_untested()
{
	$line = pg_ops_pq_key_exchange_line(array('outcome' => 'untested', 'tls' => 'OpenSSL/3.0.13'));

	pg_assert_same('fg-secondary', $line['color']);
	pg_assert_same(array('string' => 'Cannot be tested from this server ({var:1}).', 'vars' => array('OpenSSL/3.0.13')), $line['content']);
	pg_assert_same('Not tested', $line['value']);

	pg_assert_same(array('?'), pg_ops_pq_key_exchange_line(array('outcome' => 'untested', 'tls' => ''))['content']['vars']);
	pg_assert_same('Not tested', pg_ops_pq_key_exchange_line(array())['value']);
	pg_assert_same('fg-secondary', pg_ops_pq_key_exchange_line(array('outcome' => 'other'))['color']);
}
