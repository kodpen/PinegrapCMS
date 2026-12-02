<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the help and error texts that send people to a Site Settings
 * place: they name it the way the settings dialog shows it (Two-Step
 * Verification, the accessibility report's nightly check, the Paraşüt
 * messages), in English and in Turkish; every "Site Settings › <category> ›
 * <part>" text names a part the registry gives that category.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/helpers/language_map.php';

// The source of a product file, relative to pinegrap/.
function settings_place_names_test_source($path)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
}

// The Turkish text of an English key; a missing key fails with its name.
function settings_place_names_test_tr($key)
{
	$map = pg_test_language_map('tr');

	pg_assert_true(isset($map[$key]), 'the Turkish shards hold: ' . $key);

	return isset($map[$key]) ? (string) $map[$key] : '';
}

// Two-Step Verification without a key: the switch that makes one is on the
// Encryption Key card of Accounts and sign-in, which the hint links.
function test_settings_place_names_two_step_verification_key_hint()
{
	$key = 'Two-step verification needs an encryption key in config.php. Make one under Encryption key: switch on Reset the encryption key and save.';

	pg_assert_contains("lang('" . $key . "')", settings_place_names_test_source('includes/settings/security.php'));
	pg_assert_contains('Şifreleme anahtarı altında', settings_place_names_test_tr($key));
	pg_assert_contains('Şifreleme anahtarını sıfırla', settings_place_names_test_tr($key));
}

// The nightly accessibility check: its switch is in Updates and maintenance ›
// Scheduled jobs and shows only while Run the jobs with the general job is on.
function test_settings_place_names_accessibility_cron_hint()
{
	$key = 'The nightly check is off: in Site Settings › Updates and maintenance › Scheduled jobs, with Run the jobs with the general job on, switch on "Accessibility report", or check the pages now.';

	pg_assert_contains("h(lang('" . $key . "'))", settings_place_names_test_source('view_accessibility.php'));
	pg_assert_contains('Site Ayarları › Güncellemeler ve Bakım › Zamanlanmış görevler', settings_place_names_test_tr($key));
	pg_assert_contains('İşleri genel işle birlikte çalıştır', settings_place_names_test_tr($key));
}

// Every Paraşüt message names the E-Invoice card of Ecommerce and the
// section the Paraşüt fields sit in; no "Paraşüt card" is left.
function test_settings_place_names_parasut_messages()
{
	$keys = array(
		'includes/fn/parasut.php' => array(
			'The buyer\'s VKN/TCKN is read from the order\'s "{var:1}" field, chosen on the E-Invoice card of the Ecommerce settings (Enable Parasut Configuration), and that field is empty on this order.',
			'Paraşüt no longer holds the default product/service {var:1} entered on the E-Invoice card of the Ecommerce settings (Enable Parasut Configuration), which invoice lines without a product card of their own go on. Enter there the id of a product or service Paraşüt holds; the document was not written.',
		),
		'includes/erp/edoc/parasut.php' => array(
			'Line "{var:1}" has no Paraşüt product to go on. Enter the id of a generic service opened in Paraşüt as the default product/service on the E-Invoice card of the Ecommerce settings (Enable Parasut Configuration).',
		),
	);

	foreach ($keys as $path => $list) {
		$source = settings_place_names_test_source($path);

		pg_assert_false(strpos($source, 'Paraşüt card of the commerce settings') !== false, $path . ': no Paraşüt card is named');
		pg_assert_false(strpos($source, 'E-commerce, Invoicing') !== false, $path . ': no Invoicing card is named');

		foreach ($list as $key) {
			pg_assert_contains(str_replace('\'', '\\\'', $key), $source, $path);

			$tr = settings_place_names_test_tr($key);

			pg_assert_true(strpos($tr, 'E-Ticaret ayarlarının E-Fatura kart') !== false, 'Turkish names the E-Invoice card: ' . $tr);
			pg_assert_contains('(Paraşüt Yapılandırmasını Etkinleştir)', $tr);
		}
	}
}

// The Paraşüt connection is set on its page of Connections, and the messages
// about it lead there.
function test_settings_place_names_parasut_connection_messages()
{
	$keys = array(
		'includes/fn/parasut.php' => array(
			'Parasut credentials are not set. Enter them on Paraşüt\'s page of Connections.',
			'Pinegrap is not connected to Paraşüt. On Paraşüt\'s page of Connections, authorize it with the code Paraşüt shows (Connect), or enter the Paraşüt user name and password.',
			'The Paraşüt connection has expired ({var:1}). Authorize Pinegrap once more on Paraşüt\'s page of Connections.',
		),
		'includes/erp/edoc/parasut.php' => array(
			'The Paraşüt company id is empty. Connect on Paraşüt\'s page of Connections, or enter it there.',
		),
	);

	foreach ($keys as $path => $list) {
		$source = settings_place_names_test_source($path);

		foreach ($list as $key) {
			pg_assert_contains(str_replace('\'', '\\\'', $key), $source, $path);
			pg_assert_contains('Bağlantılar\'daki Paraşüt sayfasında', settings_place_names_test_tr($key), 'Turkish names the page: ' . $key);
		}
	}
}

/**
 * The categories' English labels => their parts' English labels, read from
 * the registry's source (lang() literals; SEO's label is a plain string).
 *
 * @return array
 */
function settings_place_names_texts_registry()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
	$places = array();

	// Each category: its label, then its sections up to the keywords.
	preg_match_all("/'label' => (?:lang\\()?'([^']+)'\\)?,.*?'sections' => array\\((.*?)\\),\\s*'keywords'/s", $src, $found, PREG_SET_ORDER);

	foreach ($found as $category) {
		preg_match_all("/=> lang\\('([^']+)'\\)/", $category[2], $parts);
		$places[$category[1]] = $parts[1];
	}

	return $places;
}

/**
 * The places named in lang() literals of the panel's PHP, as
 * file => list of array(category, part). Migrations are history and are not
 * read.
 *
 * @return array
 */
function settings_place_names_texts_named()
{
	$named = array();
	$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($iterator as $file) {
		$path = str_replace('\\', '/', $file->getPathname());

		if ((substr($path, -4) !== '.php') || preg_match('~/(data|local|migrations|vendor|lib)/~', $path) || (substr($path, -18) === '/look_examples.php')) {
			continue;
		}

		$src = (string) file_get_contents($path);

		if (strpos($src, 'Site Settings › ') === false) {
			continue;
		}

		preg_match_all("/lang\\('((?:[^'\\\\]|\\\\.)*Site Settings › (?:[^'\\\\]|\\\\.)*)'/", $src, $texts);

		foreach ($texts[1] as $text) {
			if (preg_match('/Site Settings › ([^›]+?) › ([^›.:;,]+)/u', $text, $place)) {
				$named[substr($path, strlen(PG_FUNCTIONS_DIR) + 1)][] = array(trim($place[1]), trim($place[2]), $text);
			}
		}
	}

	return $named;
}

function test_settings_place_names_texts_name_a_part_of_their_category()
{
	$places = settings_place_names_texts_registry();

	pg_assert_true(isset($places['SEO'], $places['Accounts and sign-in'], $places['Updates and maintenance']), 'the registry\'s categories are read');
	pg_assert_true(in_array('Search engines', $places['SEO'], true), 'and their parts');

	$named = settings_place_names_texts_named();

	pg_assert_true(count($named) > 3, 'texts naming a place are found');

	foreach ($named as $file => $list) {
		foreach ($list as $place) {
			list($category, $part, $text) = $place;

			// A Workspace category names its rows by their folded name
			// (includes/workspace/assistants_fold.php), not read here.
			if (!isset($places[$category]) || in_array($category, array('Team and working hours', 'Assistants and agents', 'Channels'), true)) {
				continue;
			}

			$match = false;

			foreach ($places[$category] as $label) {
				if (stripos($part, $label) === 0) {
					$match = true;
				}
			}

			pg_assert_true($match, $file . ': "' . $text . '" names ' . $category . ' › ' . $part . ', which is not a part of ' . $category);
		}
	}
}

function test_settings_place_names_membership_job_names_its_card()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_cron_list.php');

	$notes = pg_maintenance_cron_notes('membership_job');

	pg_assert_contains('Accounts and sign-in › Registration and membership', $notes[0]['text'], 'the expiry warnings are switched on in Registration and membership');
}
