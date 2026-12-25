<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the wording a new shop meets first in German, Spanish and French
 * (includes/local/): the installer's run row, the texts its Design step shows
 * of each design template, the checkout's sentences joined from pieces, and
 * the sample shipping methods of the region files.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A language's whole wording, key => text.
function first_screens_wording_test_pack($language)
{
	static $packs = array();

	if (!isset($packs[$language])) {
		$packs[$language] = array();

		foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/' . $language . '/*.json') as $file) {
			$packs[$language] += (array) json_decode((string) file_get_contents($file), true);
		}
	}

	return $packs[$language];
}

// The lang() texts under the given keys of the array a template file returns,
// key => list of texts. Read from the source: building the 57 templates takes
// some 250 MB.
function first_screens_wording_test_template_texts($source, array $keys)
{
	$tokens = token_get_all($source);
	$count = count($tokens);
	$depth = 0;
	$start = $count;

	foreach ($tokens as $i => $token) {
		$text = is_array($token) ? $token[1] : $token;

		if (in_array($text, array('(', '[', '{', '${'), true)) {
			$depth++;
		} elseif (in_array($text, array(')', ']', '}'), true)) {
			$depth--;
		} elseif (($depth === 0) && is_array($token) && ($token[0] === T_RETURN)) {
			$start = $i;
		}
	}

	$texts = array_fill_keys($keys, array());
	$key = '';
	$depth = 0;

	for ($i = $start; $i < $count; $i++) {
		$text = is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];

		if (in_array($text, array('(', '['), true)) {
			$depth++;
		} elseif (in_array($text, array(')', ']'), true)) {
			$depth--;
		} elseif (is_array($tokens[$i]) && ($tokens[$i][0] === T_CONSTANT_ENCAPSED_STRING)) {
			if ($depth === 1) {
				$key = substr($text, 1, -1);
			} elseif (isset($texts[$key]) && ($tokens[$i - 1] === '(') && is_array($tokens[$i - 2]) && ($tokens[$i - 2][1] === 'lang')) {
				$texts[$key][] = strtr(substr($text, 1, -1), array("\\'" => "'", '\\\\' => '\\'));
			}
		}
	}

	return $texts;
}

// The run screen counts SQL statements, not bank statements.
function test_first_screens_wording_german_run_row_counts_statements()
{
	pg_assert_contains("'{var:1} statements'", file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/runner.php'), 'the row uses the key');

	$german = first_screens_wording_test_pack('de');

	pg_assert_same('623 Anweisungen', str_replace('{var:1}', '623', $german['{var:1} statements']));
}

// The installer's Design step shows the name, the description and the
// highlights of every template.
function test_first_screens_wording_every_template_is_translated()
{
	$files = glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php');
	pg_assert_true(count($files) > 50, 'the shipped templates are found');

	$missing = array();

	foreach ($files as $file) {
		$texts = first_screens_wording_test_template_texts(file_get_contents($file), array('name', 'description', 'highlights'));
		$id = basename($file, '.php');

		pg_assert_same(1, count($texts['name']), $id . ' has a name');
		pg_assert_same(1, count($texts['description']), $id . ' has a description');

		foreach ($texts as $key => $list) {
			foreach ($list as $text) {
				foreach (array('de', 'es', 'fr') as $language) {
					$wording = first_screens_wording_test_pack($language);

					if (!isset($wording[$text]) || (($key !== 'name') && ($wording[$text] === $text))) {
						$missing[] = $language . ' ' . $id . ' ' . $key . ': ' . substr($text, 0, 60);
					}
				}
			}
		}
	}

	pg_assert_same(array(), $missing, 'texts without a wording');

	$german = first_screens_wording_test_pack('de');
	pg_assert_same('Entwickler mobiler Apps', $german['Mobile App Developer']);
}

// The line above the order button names two documents and is read as one
// sentence; its three pieces are separate keys.
function test_first_screens_wording_consent_line_reads_as_one_sentence()
{
	$expected = array(
		'de' => 'Mit dem Abschluss meiner Bestellung akzeptiere ich den Kaufvertrag und die Nutzungsbedingungen und bestätige, dass ich sie gelesen habe.',
		'es' => 'Al completar mi pedido acepto el contrato de venta y las condiciones de uso y confirmo que los he leído.',
		'fr' => 'En validant ma commande, j’accepte le contrat de vente et les conditions d’utilisation et confirme les avoir lus.',
	);

	foreach ($expected as $language => $sentence) {
		$wording = first_screens_wording_test_pack($language);

		pg_assert_same($sentence, implode(' ', array(
			$wording['By completing my order I accept'],
			$wording['the sales agreement and the terms of use'],
			$wording['and confirm I have read them.'],
		)), $language);
	}
}

// The document boxes and the notice line put one document into a sentence.
function test_first_screens_wording_document_lines_fit_their_document()
{
	$german = first_screens_wording_test_pack('de');

	$lines = array(
		array('I have read and approve {var:1}', 'the Pre-Information Form', 'Ich habe das Vorabinformationsformular gelesen und stimme zu'),
		array('I have read and accept {var:1}', 'the Distance Sales Contract', 'Ich habe den Fernabsatzvertrag gelesen und bin damit einverstanden'),
		array('How your personal data is processed is explained in {var:1}', 'the Personal Data Notice', 'Wie Ihre personenbezogenen Daten verarbeitet werden, wird in den Datenschutzhinweisen erklärt'),
	);

	foreach ($lines as $line) {
		pg_assert_same($line[2], str_replace('{var:1}', $german[$line[1]], $german[$line[0]]), $line[1]);
		pg_assert_same($german[$line[0]] . '.', $german[$line[0] . '.'], 'the same sentence with its period');
	}
}

// A new site's sample shipping methods speak of the order, not of gifts, and
// are worded in every language.
function test_first_screens_wording_sample_shipping_speaks_of_the_order()
{
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/install/regions/*.php') as $file) {
		$source = file_get_contents($file);

		pg_assert_false(strpos(strtolower($source), 'your gifts'), basename($file));

		preg_match_all("/'description' => array\('string' => '([^']+)'\)/", $source, $matches);
		// Canada and India start without a shipping method, so without a text.
		pg_assert_same(!in_array(basename($file), array('ca.php', 'in.php'), true), count($matches[1]) > 0, basename($file) . ' has descriptions');

		foreach ($matches[1] as $text) {
			foreach (array('tr', 'de', 'es', 'fr') as $language) {
				pg_assert_true(isset(first_screens_wording_test_pack($language)[$text]), $language . ': ' . $text);
			}
		}
	}
}

// The products list, Create Product and Edit Product, with the product list's
// saved filter, the address warning, the placeholder picture and the notices.
function test_first_screens_wording_product_screens_are_translated()
{
	$keys = array(
		'A new name breaks the old address of this product: links to it in search engines, advertisements and sent e-mails give a 404. To keep an old address working, create a short link with that address as its name and a 301 redirect to this product.',
		'A new name breaks the old address of this product group: links to it in search engines, advertisements and sent e-mails give a 404. To keep an old address working, create a short link with that address as its name and a 301 redirect to this product group.',
		'The barcode (GTIN) was left empty, because a barcode names one product only.',
		'The shop is moving to another base currency; the feeds are built when its prices are converted.',
		'On Sale Without a Picture',
		'Products on sale that have no picture of their own, or only a placeholder.',
		'This product is on sale without a picture of its own.',
		'Add a picture',
		'Show them in the products list',
		'Drawing is paused on this server for a while, so no placeholder picture can be made now.',
		'This server cannot draw pictures, so no placeholder picture can be made.',
		'The placeholder picture could not be made.',
		'Press and hold a row to select more than one',
	);

	foreach (array('de', 'es', 'fr') as $language) {
		$pack = first_screens_wording_test_pack($language);
		foreach ($keys as $key) {
			pg_assert_true(isset($pack[$key]) && $pack[$key] !== $key, $language . ': ' . $key);
		}
	}
}
