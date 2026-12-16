<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Keeps the census of sealed values whole: every product file that calls a
 * function sealing or opening a value with the site's key is named in
 * docs/memory/core/sealed-values-places.md.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The functions that seal a value, or open one, with a key.
 *
 * @return array lower-case names
 */
function sealed_census_functions()
{
	return array(
		'encrypt_string_with_iv', 'pg_connect_seal', 'encrypt_credit_card_number', 'openssl_encrypt', 'pg_sealed_value_seal',
		'decode_ssl_keys', 'pg_ssl_keys_open', 'pg_connect_unseal', 'decrypt_credit_card_number', 'openssl_decrypt', 'pg_sealed_value_open',
	);
}

/**
 * Whether PHP source calls one of $names: a function call, never a
 * definition, a method of the same name or a mention in a comment.
 *
 * @param string $source
 * @param array  $names lower-case
 * @return bool
 */
function sealed_census_source_calls($source, array $names)
{
	$tokens = array_values(array_filter(token_get_all((string) $source), function ($token) {
		return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
	}));

	foreach ($tokens as $index => $token) {
		if (!is_array($token) || ($token[0] !== T_STRING) || !in_array(strtolower($token[1]), $names, true)) {
			continue;
		}

		if (!isset($tokens[$index + 1]) || ($tokens[$index + 1] !== '(')) {
			continue;
		}

		$before = ($index > 0) ? $tokens[$index - 1] : null;

		if (is_array($before) && in_array($before[0], array(T_FUNCTION, T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW), true)) {
			continue;
		}

		return true;
	}

	return false;
}

/**
 * The product files that seal or open, relative to pinegrap/. Bundled
 * libraries and the migration steps (one-off readers of earlier shapes)
 * are left out.
 *
 * @return array sorted paths
 */
function sealed_census_files()
{
	$root = dirname(__DIR__) . '/pinegrap';
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

		if ((substr($path, -4) !== '.php') || preg_match('#^includes/(iyzipay-php|migrations)/#', $path)) {
			continue;
		}

		if (sealed_census_source_calls(file_get_contents($file->getPathname()), sealed_census_functions())) {
			$found[] = $path;
		}
	}

	sort($found);

	return $found;
}

function test_sealed_census_source_calls_reads_calls_only()
{
	$names = array('pg_connect_seal');

	pg_assert_true(sealed_census_source_calls("<?php \$a = pg_connect_seal(array());", $names), 'a call');
	pg_assert_true(sealed_census_source_calls("<?php \$a = PG_Connect_Seal (\$x);", $names), 'case and a space before the bracket');
	pg_assert_false(sealed_census_source_calls("<?php function pg_connect_seal(\$data) {}", $names), 'a definition');
	pg_assert_false(sealed_census_source_calls("<?php // pg_connect_seal() seals it\n/** pg_connect_seal() */", $names), 'comments');
	pg_assert_false(sealed_census_source_calls("<?php \$o->pg_connect_seal(1); X::pg_connect_seal(2);", $names), 'methods');
	pg_assert_false(sealed_census_source_calls("<?php \$s = 'pg_connect_seal(';", $names), 'a string');
}

function test_sealed_census_names_every_file_that_seals_or_opens()
{
	$census = (string) @file_get_contents(dirname(__DIR__) . '/docs/memory/core/sealed-values-places.md');
	$missing = array();

	foreach (sealed_census_files() as $path) {
		if (strpos($census, '`' . $path . '`') === false) {
			$missing[] = $path;
		}
	}

	pg_assert_same(array(), $missing, 'files that seal or open a value, not named in docs/memory/core/sealed-values-places.md');
}

function test_sealed_census_finds_the_known_sealers()
{
	$files = sealed_census_files();

	foreach (array('includes/fn/auth.php', 'includes/fn/connect.php', 'includes/fn/ecommerce.php', 'includes/workspace/personal_ical.php', 'includes/authentication.php') as $path) {
		pg_assert_true(in_array($path, $files, true), $path . ' is found');
	}

	pg_assert_false(in_array('includes/iyzipay-php/src/Iyzipay/Model/C2CSubMerchantSmsVerificationCodeEncrypter.php', $files, true), 'a bundled library is left out');
}
