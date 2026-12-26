<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the contact importer (import_contacts.php and its cell reader
 * pg_import_contact_value() in includes/fn/ecommerce.php): yes/no, dates,
 * lengths, the export's formula guard undone, repeated headings and
 * Turkish headings.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('DATE_FORMAT')) {
	define('DATE_FORMAT', 'day_month');
}

// import_contacts.php is a screen, so its convert_column_name() is read out
// of the source and loaded under another name.
function contact_import_test_convert($heading, $screen = 'import_contacts.php')
{
	$name = 'contact_import_test_convert_' . basename($screen, '.php');

	if (!function_exists($name)) {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php');
		require_once(PG_FUNCTIONS_DIR . '/includes/user_permissions.php');
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen);
		preg_match('/^function convert_column_name\(.*?^\}/ms', $source, $match);
		eval(str_replace('function convert_column_name(', 'function ' . $name . '(', $match[0]));
	}

	return $name($heading);
}

function test_contact_import_yes_no()
{
	foreach (array('1', 'Evet', 'EVET', 'yes', 'True', 'E', 'y') as $yes) {
		$read = pg_import_contact_value('opt_in', $yes);
		pg_assert_same('1', $read['value'], $yes);
		pg_assert_same('', $read['problem'], $yes . ' has no problem');
	}

	foreach (array('0', 'Hayır', 'HAYIR', 'no', 'false', 'h') as $no) {
		pg_assert_same('0', pg_import_contact_value('affiliate_approved', $no)['value'], $no);
	}

	$read = pg_import_contact_value('opt_in', '', 0, 'Opt In');
	pg_assert_same(array('value' => '0', 'problem' => ''), $read, 'empty is no, without a problem');

	$read = pg_import_contact_value('opt_in', 'belki', 0, 'Opt In');
	pg_assert_same('0', $read['value'], 'unknown is no');
	pg_assert_contains('belki', $read['problem'], 'unknown is named');
	pg_assert_contains('Opt In', $read['problem'], 'with its heading');
}

// The languages the software ships and what a spreadsheet writes for TRUE and
// FALSE in them, in any case, with and without the accent.
function test_contact_import_yes_no_in_the_shipped_languages()
{
	foreach (array('evet', 'ja', 'JA', 'sí', 'SÍ', 'Si', 'SI', 'Sİ', "si\u{301}", 'Oui', 'OUI', 'WAHR', 'VRAI', 'VERDADERO', 'DOĞRU') as $yes) {
		pg_assert_same(array('value' => '1', 'problem' => ''), pg_import_contact_value('opt_in', $yes), $yes);
	}

	foreach (array('hayır', 'HAYIR', 'hayir', 'HAYİR', 'nein', 'NEIN', 'No', 'NON', 'FALSCH', 'FAUX', 'FALSO', 'YANLIŞ', 'yanlis') as $no) {
		pg_assert_same(array('value' => '0', 'problem' => ''), pg_import_contact_value('opt_in', $no), $no);
	}

	foreach (array('jamais', 'nej', 'tak') as $word) {
		pg_assert_same(null, pg_import_yes_no($word), $word . ' is neither');
	}
}

// Every word the reader knows, by language: one that is a yes in one language
// and a no in another could only be read by a guess.
function test_contact_import_yes_no_words_do_not_clash()
{
	$languages = array(
		'signs' => array(array('1', 'x'), array('0', '-')),
		'en' => array(array('yes', 'y', 'true', 'on'), array('no', 'n', 'false', 'off')),
		'tr' => array(array('evet', 'e', 'doğru'), array('hayır', 'h', 'yanlış')),
		'de' => array(array('ja', 'wahr'), array('nein', 'falsch')),
		'es' => array(array('sí', 'verdadero'), array('no', 'falso')),
		'fr' => array(array('oui', 'vrai'), array('non', 'faux')),
	);
	$seen = array();

	foreach (pg_software_language_catalog() as $code => $language) {
		pg_assert_true(isset($languages[$code]), $code . ' has its words here');
	}

	foreach ($languages as $code => $sides) {
		foreach (array(1, 0) as $side => $answer) {
			foreach ($sides[$side] as $word) {
				$bare = pg_list_search_bare(pg_list_search_fold($word));

				pg_assert_same($answer, pg_import_yes_no($word), $code . ' ' . $word);
				pg_assert_same($answer, pg_import_yes_no($bare), $code . ' ' . $bare);
				pg_assert_same($answer, $seen[$bare] ?? $answer, $code . ' ' . $bare . ' says the same in every language');
				$seen[$bare] = $answer;
			}
		}
	}

	foreach (array_keys(pg_yes_no_words()) as $word) {
		pg_assert_true(isset($seen[pg_list_search_bare(pg_list_search_fold($word))]), $word . ' of the shared list is listed here');
	}
}

function test_contact_import_dates()
{
	pg_assert_same('2026-12-31', pg_import_contact_value('expiration_date', '31.12.2026')['value'], 'dotted');
	pg_assert_same('2026-12-31', pg_import_contact_value('expiration_date', '31/12/2026')['value'], 'site order');
	pg_assert_same('2026-12-31', pg_import_contact_value('expiration_date', '2026-12-31')['value'], 'ISO as exported');
	pg_assert_same(array('value' => '0000-00-00', 'problem' => ''), pg_import_contact_value('expiration_date', '0000-00-00'), 'no end as exported');
	pg_assert_same(array('value' => '0000-00-00', 'problem' => ''), pg_import_contact_value('expiration_date', ''), 'empty');

	$read = pg_import_contact_value('expiration_date', '31/12/27', 0, 'Expiration Date');
	pg_assert_same('0000-00-00', $read['value'], 'a two-digit year is no date');
	pg_assert_contains('31/12/27', $read['problem']);
}

function test_contact_import_lengths_and_guard()
{
	$read = pg_import_contact_value('business_zip_code', '34710-12345', 10, 'Business Zip Code');
	pg_assert_same('34710-1234', $read['value'], 'cut to the column');
	pg_assert_contains('10', $read['problem']);

	$read = pg_import_contact_value('company', str_repeat('Ş', 50), 50);
	pg_assert_same(array('value' => str_repeat('Ş', 50), 'problem' => ''), $read, 'characters, not bytes');

	pg_assert_same('=HYPERLINK("x")', pg_import_contact_value('company', "'=HYPERLINK(\"x\")")['value'], 'the export guard is undone');
	pg_assert_same('+90 532', pg_import_contact_value('mobile_phone', "'+90 532")['value'], 'a guarded phone');
	pg_assert_same("'quoted", pg_import_contact_value('company', "'quoted")['value'], 'an apostrophe before text stays');
	pg_assert_same('12.50', pg_import_contact_cell('affiliate_commission_rate', '12,5'), 'the rate cell as before');

	pg_assert_same(array('company' => 50, 'business_zip_code' => 10), pg_import_column_lengths(array(
		array('Field' => 'id', 'Type' => 'int(10) unsigned'),
		array('Field' => 'company', 'Type' => 'varchar(50)'),
		array('Field' => 'business_zip_code', 'Type' => 'VARCHAR(10)'),
		array('Field' => 'expiration_date', 'Type' => 'date'),
	)));
}

// Outlook writes Title and Job Title, Location and Office Location: the
// second of each is left out instead of naming the column twice.
function test_contact_import_repeated_headings()
{
	$names = array('first_name', 'title', 'title', false, 'office_location', 'office_location', 'email_address');
	$unique = pg_import_unique_columns($names);

	pg_assert_same(array(0 => 'first_name', 1 => 'title', 4 => 'office_location', 6 => 'email_address'), $unique['columns']);
	pg_assert_same(array(2, 5), $unique['repeated']);

	pg_assert_same('title', contact_import_test_convert('Title'));
	pg_assert_same('title', contact_import_test_convert('Job Title'));
}

function test_contact_import_turkish_headings()
{
	$expected = array(
		'Ad' => 'first_name', 'Adı' => 'first_name', 'Soyad' => 'last_name', 'SOYADI' => 'last_name',
		'E-posta' => 'email_address', 'E-Posta Adresi' => 'email_address', 'Şirket' => 'company',
		'Unvan' => 'title', 'Cep Telefonu' => 'mobile_phone', 'İş Telefonu' => 'business_phone',
		'Adres' => 'business_address_1', 'Şehir' => 'business_city', 'İl' => 'business_state', 'IL' => 'business_state',
		'Posta Kodu' => 'business_zip_code', 'Ülke' => 'business_country', 'Açıklama' => 'description',
		'AÇIKLAMA' => 'description', 'Not' => 'description', 'İleti İzni' => 'opt_in', 'Üye Kimliği' => 'member_id',
		'Bitiş Tarihi' => 'expiration_date', 'Hitap' => 'salutation',
	);

	foreach ($expected as $heading => $column) {
		pg_assert_same($column, contact_import_test_convert($heading), $heading);
	}

	// The export's own headings and the English ones still match.
	pg_assert_same('member_id', contact_import_test_convert('Member ID'), 'an English I stays i');
	pg_assert_same('email_address', contact_import_test_convert('email_address'));
	pg_assert_same('business_city', contact_import_test_convert('City'));
	pg_assert_same(false, contact_import_test_convert('Doğum Günü'), 'an unknown heading');
}

function test_contact_import_headings_in_the_shipped_languages()
{
	$expected = array(
		// A lead scanner's or a mail program's English.
		'Given Name' => 'first_name', 'Forename' => 'first_name', 'Surname' => 'last_name', 'Family name' => 'last_name',
		'Company Name' => 'company', 'Telephone' => 'business_phone', 'Mobile number' => 'mobile_phone',
		'Postcode' => 'business_zip_code', 'ZIP / Postal code' => 'business_zip_code', 'Town' => 'business_city',
		'Remarks' => 'description', 'E-mail address *' => 'email_address',
		// German.
		'Vorname' => 'first_name', 'Nachname' => 'last_name', 'FIRMA' => 'company', 'Unternehmen' => 'company',
		'Funktion' => 'title', 'E-Mail-Adresse' => 'email_address', 'Telefon' => 'business_phone', 'Mobil' => 'mobile_phone',
		'Straße' => 'business_address_1', 'Strasse' => 'business_address_1', 'PLZ' => 'business_zip_code',
		'Ort' => 'business_city', 'Bundesland' => 'business_state', 'Land' => 'business_country', 'Notiz' => 'description',
		// French.
		'Prénom' => 'first_name', 'PRÉNOM' => 'first_name', 'Nom' => 'last_name', 'Société' => 'company',
		'Fonction' => 'title', 'Courriel' => 'email_address', 'Tél.' => 'business_phone', 'Téléphone mobile' => 'mobile_phone',
		'Code postal' => 'business_zip_code', 'Ville' => 'business_city', 'Pays' => 'business_country', 'Remarques' => 'description',
		// Spanish.
		'Nombre' => 'first_name', 'Apellidos' => 'last_name', 'Empresa' => 'company', 'Cargo' => 'title',
		'Correo electrónico' => 'email_address', 'Teléfono' => 'business_phone', 'Móvil' => 'mobile_phone',
		'Código postal' => 'business_zip_code', 'Ciudad' => 'business_city', 'País' => 'business_country',
		'Dirección' => 'business_address_1', 'Observaciones' => 'description',
	);

	foreach ($expected as $heading => $column) {
		pg_assert_same($column, contact_import_test_convert($heading), $heading);
		pg_assert_same($column, contact_import_test_convert($heading, 'import_users.php'), $heading . ' in Import Users');
	}

	pg_assert_same(false, contact_import_test_convert('Scanned at'), 'an unknown heading');
	pg_assert_same(false, contact_import_test_convert('Service'), 'a word with another meaning in English');
}

function test_contact_import_german_name_beside_vorname()
{
	$columns = function ($headings) {
		return pg_contact_import_columns($headings, 'contact_import_test_convert');
	};

	pg_assert_same(array('last_name', 'first_name', 'email_address'), $columns(array('Name', 'Vorname', 'E-Mail')), 'Name is the surname beside Vorname');
	pg_assert_same(array('first_name', 'email_address'), $columns(array('Name', 'E-Mail')), 'Name alone stays the first name');
	pg_assert_same(array('first_name', 'first_name', 'last_name'), $columns(array('Name', 'Vorname', 'Nachname')), 'with a Nachname it is a repeated heading');

	foreach (array('import_contacts.php', 'import_users.php') as $screen) {
		pg_assert_contains("\$column_names = pg_contact_import_columns(\$columns, 'convert_column_name');", file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen), $screen);
	}
}

function test_contact_import_screen()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/import_contacts.php');

	pg_assert_contains('accept=".csv,.txt,text/csv,\' . PG_SHEET_IMPORT_ACCEPT . \'"', $source, 'the file box suggests CSV and the workbooks');
	pg_assert_contains('A file exported from the contacts list can be imported as it is.', $source, 'the screen names the export');
	pg_assert_contains('pg_import_unique_columns($column_names)', $source, 'repeated headings are left out');
	pg_assert_same(1, substr_count($source, '$contact_values($row, $line, $row_opt_in[\'values\'])'), 'the one insert reads the cells with their problems');
	pg_assert_same(2, substr_count($source, '$add_contact($row, $line, $row_opt_in);'), 'both import modes use it');
}

function test_contact_import_affiliate_code_taken()
{
	$taken = function ($code) {
		return (mb_strtolower($code) === 'abc123');
	};

	$read = pg_import_affiliate_code('ABC123', 'Affiliate Code', $taken);
	pg_assert_same('', $read['value'], 'a code another contact holds is left empty');
	pg_assert_true($read['problem'] !== '', 'the row names the code it left out');

	pg_assert_same(array('value' => 'NEW1', 'problem' => ''), pg_import_affiliate_code('NEW1', 'Affiliate Code', $taken), 'a free code is kept');

	$asked = false;
	$spy = function ($code) use (&$asked) {
		$asked = true;
		return true;
	};
	pg_assert_same(array('value' => '', 'problem' => ''), pg_import_affiliate_code('', 'Affiliate Code', $spy), 'an empty cell stays empty');
	pg_assert_same(false, $asked, 'an empty code is not looked up');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/import_contacts.php');
	pg_assert_contains('pg_import_affiliate_code(', $source, 'the contact importer checks the code');
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/import_users.php');
	pg_assert_contains('pg_user_import_contact_row(', $source, 'the user importer checks the code (pg_user_import_contact_row() calls pg_import_affiliate_code())');
}

// An imported row whose address left a mailing list keeps that refusal in
// each list it is imported into; a list nobody with the address left, or a
// left list it is not imported into, writes nothing.
function test_contact_import_list_opt_outs_kept()
{
	pg_assert_same(array(8), pg_contact_import_list_opt_outs(array(8, 21), array(8, 9)), 'left list 8 imported into');
	pg_assert_same(array(), pg_contact_import_list_opt_outs(array(21), array(8)), 'left list not imported into');
	pg_assert_same(array(), pg_contact_import_list_opt_outs(array(8), array()), 'no list left');
	pg_assert_same(array(8), pg_contact_import_list_opt_outs(array('8'), array('8', '8')), 'ids as strings, once');
}

// Import Users makes a new contact for each account and puts it into the
// groups ticked for the contact: a mailing list its address left stays left,
// as on Import Contacts, or the new contact (no opt_in row, read as
// subscribed) got the list's mail again.
function test_user_import_list_opt_outs_kept()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_users.php');
	$join = strpos($source, '$contact_groups_for_contact, $made_contact > 0) as $contact_group)');
	$keep = strpos($source, 'pg_contact_import_keep_list_opt_outs(');
	pg_assert_true($join !== false, 'the user importer puts the contact into its groups');
	pg_assert_true(($keep !== false) && ($keep > $join), 'the user importer keeps the lists the address left, after the joins');

	$contacts = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/contacts.php');
	pg_assert_contains('pg_contact_import_list_opt_outs(', $contacts, 'the shared writer picks the left lists with the pure rule');
}
