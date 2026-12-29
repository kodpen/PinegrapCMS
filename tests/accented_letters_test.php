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
