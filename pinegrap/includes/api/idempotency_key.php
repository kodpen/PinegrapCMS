<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Idempotency-Key as api_idempotency keeps it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The column compares without case and accents (utf8mb4_unicode_ci), so two
// keys a client chose as different, such as SaleAbC and SaleaBc, were one key
// there: the second order was answered 201 with the first one's record and
// never written.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

// A key of lower-case ASCII letters, digits, - and _ is kept as it is: no two
// of those are equal to the column. Any other key is kept as its SHA-256,
// which is such a text and fits the column, so it equals no key but itself.
// Pure.
function api_idempotency_column_key($key) {

	$key = (string)$key;

	if (($key === '') || preg_match('/^[a-z0-9_-]{1,64}$/D', $key)) {

		return $key;

	}

	return hash('sha256', 'key:' . $key);

}
