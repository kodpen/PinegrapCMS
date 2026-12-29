<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for names with French and Spanish letters (é è ê ë à ï œ ñ á ó ú):
 * the names of downloaded files, a bank line that names an ERP account, the
 * headings of an accounts import, the Workspace's searches and the order of
 * its people, and the order and search of the Studio's Content tab.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// The files a site downloads keep every letter of their names.
function test_accented_letters_download_names()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/accountant.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen.php');
	require_once(PG_FUNCTIONS_DIR . '/export_products_f.php');

	pg_assert_same('Comptabilite', erp_accountant_file_part('Comptabilité'), 'the accountant pack');
	pg_assert_same('Depenses', erp_accountant_file_part('Dépenses'), 'the expenses workbook');
	pg_assert_same('Compania_Munoz', erp_accountant_file_part('Compañía Muñoz'), 'a business with ñ and í');
	pg_assert_same('Gelir_gider', erp_accountant_file_part('Gelir gider'), 'plain letters stay');
	pg_assert_same('document', erp_accountant_file_part('—'), 'nothing left');

	pg_assert_same('Eleves_ete.xlsx', ws_wtable_export_file_name('Élèves été', 5), 'a Data table');
	pg_assert_same('table-5.csv', ws_wtable_export_file_name('—', 5, 'csv'), 'a Data table without a letter');

	pg_assert_contains('filename="Creme_brulee.csv"', pg_products_export_disposition('Crème brûlée.csv'), 'a product group');
	pg_assert_contains("filename*=UTF-8''Cr%C3%A8me%20br%C3%BBl%C3%A9e.csv", pg_products_export_disposition('Crème brûlée.csv'), 'its name as typed');
}

// A bank writes capitals without their accents.
function test_accented_letters_bank_line_names_the_account()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/bank_import.php');

	$names = function ($line, $title) {
		return erp_bank_line_names(erp_bank_name_fold($line), erp_bank_name_fold($title));
	};

	pg_assert_true($names('VIR SEPA SOCIETE GENERALE DE TRAVAUX FACT 12', 'Société Générale de Travaux'), 'French');
	pg_assert_true($names('TRANSFERENCIA DE PENA MUNOZ SL', 'Peña Muñoz, S.L.') || $names('TRANSFERENCIA DE PENA MUNOZ', 'Peña Muñoz'), 'Spanish');
	pg_assert_true($names('VIR ÉLÉONORE LEFÈVRE', 'Eleonore Lefevre'), 'the accents on the line alone');
	pg_assert_true(!$names('VIR SOCIETE GENERALEMENT', 'Société Générale'), 'still whole words only');
}

// The headings of an accounts import, with and without their accents.
function test_accented_letters_account_import_headings()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/import.php');

	$expected = array(
		'Numéro de téléphone' => 'phone', 'Numero de telephone' => 'phone', 'TÉLÉPHONE' => 'phone', 'Teléfono' => 'phone',
		'Raison sociale' => 'title', 'Société' => 'title', 'Razón social' => 'title', 'Empresa' => 'title',
		'N° TVA' => 'tax_number', 'NIF' => 'tax_number', 'Direccion' => 'address', 'Codigo postal' => 'postcode',
		'Población' => 'city', 'Pais' => 'country_code', 'Courriel' => 'email', 'Correo electrónico' => 'email',
		'Remarques' => 'notes', 'Observaciones' => 'notes', 'Ünvan' => 'title', 'UNVAN' => 'title', 'Name' => 'title',
	);

	// The lookup erp_import_guess_field() builds, without the current label
	// of the tax number, which it reads from the settings.
	$lookup = array();
	foreach (erp_import_field_synonyms() as $field => $synonyms) {
		foreach ($synonyms as $synonym) {
			$lookup += array(erp_import_normalize_header($synonym) => $field);
		}
	}

	foreach ($expected as $heading => $field) {
		$key = erp_import_normalize_header($heading);
		pg_assert_same($field, isset($lookup[$key]) ? $lookup[$key] : '', $heading);
	}

	pg_assert_same(0, erp_import_parse_is_person('Société'), 'a company');
}

// What the Workspace compares on the server.
function test_accented_letters_workspace_folds()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_screens.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/palette.php');

	pg_assert_same('reunion elise', ws_command_fold('RÉUNION Élise'), 'a typed command');
	pg_assert_same('gorev isik', ws_command_fold('Görev IŞIK'), 'Turkish as before');
	pg_assert_same('parametres espana', ws_talk_screens_fold('Paramètres ESPAÑA'), 'the screens an assistant finds');

	$people = array();

	foreach (array('Zoé', 'Émile', 'Emma', 'Ñuria', 'Élise', 'Edith', 'Oscar', 'Nadia', 'Çağla', 'Cem', 'Dora') as $i => $name) {
		$people[] = array('id' => $i + 1, 'name' => $name);
	}

	pg_assert_same(array('Cem', 'Çağla', 'Dora', 'Edith', 'Élise', 'Émile', 'Emma', 'Nadia', 'Ñuria', 'Oscar', 'Zoé'),
		array_column(ws_palette_people_order($people, array()), 'name'), 'the people of an @ search');
}

// The Studio's Content tab: collections by name, and its search.
function test_accented_letters_content_tab()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_content.php');

	pg_assert_same('evenements', pg_rec_content_fold('Événements'), 'French');
	pg_assert_same('anos', pg_rec_content_fold('AÑOS'), 'Spanish');
	pg_assert_same('isik', pg_rec_content_fold('IŞIK'), 'Turkish as before');
}

// The browser's folds: the Workspace's own, its copy for the saved replies
// and the one of the flows' dialog give the same.
function test_accented_letters_browser_folds()
{
	$code = 1;
	$out = array();
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$words = array('Élise', 'E' . "\u{301}" . 'LISE', 'Forêt à Noël', 'ESPAÑA', 'Œuvre', 'Łódź', 'IŞIK', 'İade', 'Çağrı', 'Kâğıt');
	$expected = array('elise', 'elise', 'foret a noel', 'espana', 'oeuvre', 'lodz', 'isik', 'iade', 'cagri', 'kagit');

	foreach (array('workspace.js' => 'foldText', 'workspace_replies.js' => 'foldText', 'workspace_flow_quick.js' => 'fold') as $name => $function) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $name);
		pg_assert_true(preg_match('/^    function ' . $function . '\(value\) \{.*?^    \}$/ms', $source, $match) === 1, $name . ' has ' . $function . '()');

		$file = tempnam(sys_get_temp_dir(), 'pgfold');
		file_put_contents($file, "var window = {};\n" . $match[0] . "\nconsole.log(JSON.stringify(" . json_encode($words) . '.map(' . $function . ')));');
		$out = array();
		@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
		unlink($file);

		pg_assert_same($expected, json_decode(implode("\n", $out), true), $name);
	}
}

// The letters a search found are marked where they stand in the text as it
// was written, though œ folds to two letters and a loose accent to none.
function test_accented_letters_marks_stand_on_their_letters()
{
	$code = 1;
	$out = array();
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$cut = '';

	foreach (array('foldText', 'hashMarked') as $function) {
		pg_assert_true(preg_match('/^    function ' . $function . '\([^)]*\) \{.*?^    \}$/ms', $source, $match) === 1, $function . '()');
		$cut .= $match[0] . "\n";
	}

	$file = tempnam(sys_get_temp_dir(), 'pgfold');
	file_put_contents($file, <<<'JS'
var document = {
    createDocumentFragment: function () { return { text: '', appendChild: function (node) { this.text += node; } }; },
    createTextNode: function (text) { return text; }
};
function el(tag, look, text) { return '[' + text + ']'; }
JS
		. "\n" . $cut . "console.log(JSON.stringify([hashMarked('Bœuf, œuvres d\\u2019Élise', ['oeuvres', 'elise']).text, hashMarked('E\\u0301lise', 'e').text, hashMarked('Œuvre', 'uv').text, hashMarked('Emma', 'x').text]));");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(array("Bœuf, [œuvres] d\u{2019}[Élise]", "[E\u{301}]lis[e]", 'Œ[uv]re', 'Emma'), json_decode(implode("\n", $out), true));
}

// œ and æ are typed as two letters on a keyboard that lacks them, and LIKE
// compares letter by letter.
function test_accented_letters_ligatures_are_found_typed_apart()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');

	pg_assert_same(array('coeur', 'cœur'), pg_list_search_spellings('coeur'));
	pg_assert_same(array('CŒUR', 'CoeUR'), pg_list_search_spellings('CŒUR'));
	pg_assert_same(array('vitæ', 'vitae'), pg_list_search_spellings('vitæ'));
	pg_assert_same(array('Élise'), pg_list_search_spellings('Élise'), 'a word without them is asked once');
	pg_assert_same(array('%boeuf%', '%bœuf%'), pg_list_search_where(array('boeuf'), array('name'), array(), '')['params'], 'the condition of a list');
}

function test_accented_letters_ligatures_in_a_filter_box()
{
	$code = 1;
	$out = array();
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	pg_assert_true(preg_match('/^window\.pgFoldTR = function \(s\) \{.*?^\};$/ms', $source, $match) === 1, 'pgFoldTR()');

	$file = tempnam(sys_get_temp_dir(), 'pgfold');
	file_put_contents($file, "var window = {};\n" . $match[0] . "\nconsole.log(JSON.stringify(" . json_encode(array('Œuvre', 'Bœuf', 'Curriculum vitæ', 'Łódź', 'Weißgerber')) . '.map(window.pgFoldTR)));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(array('oeuvre', 'boeuf', 'curriculum vitae', 'lodz', 'weissgerber'), json_decode(implode("\n", $out), true));
}
