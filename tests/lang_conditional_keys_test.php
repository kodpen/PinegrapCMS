<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_lang_conditional_keys() (includes/fn/lang_files.php), with
 * which tools/check_lang.php finds the texts that stand behind a condition in
 * lang(): they were asked of no language file, so a card's line stood in
 * English in a Turkish talk.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The keys found in a line of PHP.
function lang_conditional_keys_test_of($line)
{
	return array_column(pg_lang_conditional_keys("<?php\n" . $line), 0);
}

// Both sides, a condition within a condition, and the short forms.
function test_lang_conditional_keys_finds_every_branch()
{
	pg_assert_same(array('Makes a record.', 'Makes {var:1} records.'), lang_conditional_keys_test_of('lang(array(\'string\' => ($n === 1) ? \'Makes a record.\' : \'Makes {var:1} records.\', \'vars\' => $n));'));
	pg_assert_same(array('A b', 'C d', 'E f'), lang_conditional_keys_test_of('lang(["string" => 1, \'string\' => !empty($b[\'x\']) ? \'A b\' : (!empty($b[\'y\']) ? \'C d\' : \'E f\'), \'vars\' => 2]);'));
	pg_assert_same(array('On', 'Off'), lang_conditional_keys_test_of('echo lang($on ? \'On\' : \'Off\');'));
	pg_assert_same(array('Something else'), lang_conditional_keys_test_of('lang(array(\'string\' => $texts[$code] ?? \'Something else\', \'vars\' => array(1)));'));
	pg_assert_same(array("It's \"it\""), lang_conditional_keys_test_of('lang($a ? \'It\\\'s "it"\' : $b);'));
	pg_assert_same(array(array('B', 3)), pg_lang_conditional_keys("<?php\n\nlang(\$a ?: 'B');"), 'with its line');
}

// A text that is no key: compared with, handed to a call, joined, a value.
function test_lang_conditional_keys_leaves_what_is_no_key()
{
	pg_assert_same(array(), lang_conditional_keys_test_of('lang(\'Plain\');'), 'read by the check already');
	pg_assert_same(array('One', 'Two'), lang_conditional_keys_test_of('lang($a === \'edit\' ? \'One\' : \'Two\');'));
	pg_assert_same(array('One', 'Two'), lang_conditional_keys_test_of('lang(array(\'string\' => $a ? \'One\' : \'Two\', \'vars\' => array($b ? \'x y\' : \'z\')));'));
	pg_assert_same(array(), lang_conditional_keys_test_of('lang(array(\'string\' => text_of($a ? \'x\' : \'y\'), \'vars\' => $b ? \'q\' : \'r\'));'));
	pg_assert_same(array(), lang_conditional_keys_test_of('lang($a ? \'x \' . $b : \'\');'));
	pg_assert_same(array(), lang_conditional_keys_test_of('function lang($a = 1) { return $a ? \'x\' : \'y\'; } $this->lang($a ? \'x\' : \'y\');'));
}

// Every text behind a condition in the files that build an assistant's cards
// has its Turkish.
function test_lang_conditional_keys_of_the_cards_are_translated()
{
	$known = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/tr/*.json') as $file) {
		$known += (array) json_decode((string) file_get_contents($file), true);
	}

	$folder = PG_FUNCTIONS_DIR . '/includes/workspace/';
	$seen = 0;

	foreach (array('assist*.php', 'ai*.php', 'bulk*.php', 'change*.php', 'record_ai*.php') as $pattern) {
		foreach (glob($folder . $pattern) as $file) {
			foreach (pg_lang_conditional_keys((string) file_get_contents($file)) as $found) {
				$seen++;
				pg_assert_true(isset($known[$found[0]]) && ($known[$found[0]] !== $found[0]), basename($file) . ':' . $found[1] . ' ' . $found[0]);
			}
		}
	}

	pg_assert_true($seen > 0, 'some were read');
}
