<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the consent columns of Import Contacts and Import Users
 * (includes/fn/contact_import_consent.php): an imported contact is opted in
 * only by a clear yes, and the consent column is read in every language the
 * import knows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php');

// A screen's own heading reader, loaded under another name.
function contact_import_consent_field($screen)
{
	$name = 'contact_import_consent_field_' . $screen;

	if (!function_exists($name)) {
		preg_match('/^function convert_column_name\(.*?^\}/ms', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen . '.php'), $match);
		eval(str_replace('function convert_column_name(', 'function ' . $name . '(', $match[0]));
	}

	return $name;
}

// A file as both screens read it: whether the switch is asked, what each row
// is stored as, the headings left out.
function contact_import_consent_file($screen, array $headings, array $rows, $agreed)
{
	$field = contact_import_consent_field($screen);
	$names = pg_contact_import_columns($headings, $field);
	$consent = pg_contact_import_consent_columns($headings, $names);
	$read = array('asks' => pg_contact_import_asks_opt_in(array($headings), $field), 'rows' => array(), 'unknown' => array(), 'problems' => array());

	foreach ($names as $key => $name) {
		if (($name === false) && !in_array($key, $consent['refuses'], true)) {
			$read['unknown'][] = $headings[$key];
		}
	}

	foreach ($rows as $row) {
		$opt_in = pg_contact_import_row_opt_in(pg_contact_import_consent_values(array(), $row, $consent), $agreed);
		$read['rows'][] = $opt_in['values']['opt_in'] . ($opt_in['refused'] ? ' refused' : '') . ($opt_in['silent'] ? ' silent' : '');
		$read['problems'][] = pg_contact_import_consent_problems($row, $consent, $headings);
	}

	return $read;
}

// Headings by language: a yes under them is a consent.
function contact_import_consent_asks()
{
	return array(
		'en' => array('Newsletter', 'Newsletters', 'E-mail permission', 'Email Permission', 'Marketing consent', 'Email Marketing Consent', 'Opt-in', 'OPT_IN', 'Opted in', 'Email opt-in', 'Newsletter opt in', 'Opt in to email marketing', 'Subscribed', 'Subscribed to newsletter', 'Newsletter subscription', 'Accepts Marketing', 'Accepts Email Marketing', 'accepts e-mail marketing', 'Wants to receive newsletters', 'Agreed to receive marketing emails', 'Marketing Permissions', 'Consent to receive emails', 'On mailing list', 'Email subscriber', 'Newsletter (Yes/No)', 'Newsletter Y/N', 'Consent'),
		'tr' => array('İleti İzni', 'Ticari Elektronik İleti İzni', 'Ticari ileti onayı', 'E-posta izni', 'E-POSTA İZNİ', 'E-Bülten', 'Bülten', 'Bülten aboneliği', 'E-bülten üyeliği', 'Pazarlama izni', 'Reklam izni', 'Kampanya onayı', 'Bülten almak istiyor', 'Abone', 'Bülten (Evet/Hayır)', 'E-posta pazarlama izni'),
		'de' => array('Newsletter-Einwilligung', 'Einwilligung E-Mail-Marketing', 'E-Mail-Einwilligung', 'Werbeeinwilligung', 'Werbeerlaubnis', 'Zustimmung zum Newsletter', 'Einwilligung in Werbung', 'Newsletter abonniert', 'Newsletter-Anmeldung', 'Möchte Newsletter', 'Empfängt Newsletter', 'Werbung', 'Werbung erlaubt', 'Marketing-Zustimmung', 'Abonniert', 'Newsletter (ja/nein)', 'Newsletter erwünscht', 'Rundbrief', 'Einwilligung'),
		'fr' => array('Infolettre', "Lettre d'information", 'Inscrit à la newsletter', 'Abonné à la newsletter', 'Abonnement newsletter', 'Accepte les e-mails', "Accepte l'e-mailing", 'Accepte de recevoir la newsletter', 'Consentement marketing', 'Consentement e-mail', 'Autorisation e-mail', 'Accepte la publicité', 'Accepte la prospection commerciale', 'Consentement', 'Newsletter (oui/non)', 'Abonné'),
		'es' => array('Boletín', 'Boletín informativo', 'Suscrito al boletín', 'Suscripción al boletín', 'Acepta publicidad', 'Acepta marketing', 'Acepta recibir correos', 'Acepta comunicaciones comerciales', 'Consentimiento de marketing', 'Consentimiento para correo electrónico', 'Permiso de correo electrónico', 'Suscrito', 'Newsletter (sí/no)', 'Consentimiento'),
		'it' => array('Iscritto alla newsletter', 'Iscrizione newsletter', 'Consenso marketing', 'Consenso e-mail', 'Consenso al marketing', 'Accetta marketing', "Consenso all'e-mail marketing", 'Accetta la newsletter', 'Comunicazioni commerciali', 'Consenso', 'Newsletter (sì/no)'),
		'pt' => array('Boletim informativo', 'Inscrito na newsletter', 'Inscrição na newsletter', 'Aceita marketing', 'Aceita receber e-mails', 'Consentimento de marketing', 'Permissão de e-mail', 'Aceita receber comunicações comerciais', 'Assinante da newsletter', 'Consentimento', 'Newsletter (sim/não)'),
		'nl' => array('Nieuwsbrief', 'Aangemeld voor nieuwsbrief', 'Nieuwsbrief ontvangen', 'Toestemming e-mail', 'Toestemming voor marketing', 'E-mailtoestemming', 'Marketingtoestemming', 'Akkoord met nieuwsbrief', 'Wil nieuwsbrief', 'Geabonneerd op de nieuwsbrief', 'Toestemming', 'Reclamemail', 'Nieuwsbrief (ja/nee)'),
	);
}

function contact_import_consent_answers()
{
	return array(
		'en' => array('Yes', 'No'),
		'tr' => array('Evet', 'Hayır'),
		'de' => array('Ja', 'Nein'),
		'fr' => array('Oui', 'Non'),
		'es' => array('Sí', 'No'),
		'it' => array('Sì', 'No'),
		'pt' => array('Sim', 'Não'),
		'nl' => array('Ja', 'Nee'),
	);
}

// Yes, no, nothing and an unclear word in every language, on both screens,
// with the switch on and off.
function test_contact_import_consent_only_a_clear_yes_opts_in()
{
	foreach (contact_import_consent_asks() as $language => $headings) {
		list($yes, $no) = contact_import_consent_answers()[$language];

		foreach ($headings as $heading) {
			foreach (array('import_contacts', 'import_users') as $screen) {
				foreach (array('1', '') as $agreed) {
					$read = contact_import_consent_file($screen, array('Email', $heading), array(array('a@example.com', $yes), array('b@example.com', mb_strtoupper($no)), array('c@example.com', ''), array('d@example.com', '???')), $agreed);
					pg_assert_same(array('1', '0 refused', '0 silent', '0 silent'), $read['rows'], $language . ' ' . $heading . ', ' . $screen . ', switch "' . $agreed . '"');
					pg_assert_same(array(false, array()), array($read['asks'], $read['unknown']), $language . ' ' . $heading . ' is known, so the switch is not asked');
				}
			}
		}
	}
}

// Typed without the accent, and by a server without the intl extension.
function test_contact_import_consent_words_without_accents()
{
	foreach (array('si' => true, 'SÌ' => true, 'sim' => true, 'vero' => true, 'verdadeiro' => true, 'waar' => true, 'nao' => false, 'NÃO' => false, 'nee' => false, 'onwaar' => false, 'Descadastrado' => false, 'uitgeschreven' => false, 'disiscritta' => false) as $word => $answer) {
		pg_assert_same($answer, pg_opt_in_answer($word), $word);
	}

	foreach (array('nao', 'nee', 'sim') as $word) {
		pg_assert_false(isset(pg_yes_no_words()[$word]), $word . ' is no word of the other importers');
	}
}

// Another consent, or something about the consent, is not the consent.
function test_contact_import_consent_leaves_other_headings_unknown()
{
	$others = array(
		'SMS opt-in', 'Accepts SMS Marketing', 'SMS Consent', 'SMS izni', 'Arama izni', 'SMS-Einwilligung', 'Consentement SMS', 'Consentimiento SMS', 'Consenso SMS', 'Toestemming sms', 'Phone consent', 'WhatsApp opt-in',
		'GDPR consent', 'KVKK onayı', 'Datenschutz-Einwilligung', 'Privacy',
		'Consent date', 'Opt-in time', 'OPTIN_TIME', 'Opt-in IP', 'Opt-in source', 'Newsletter source', 'Newsletter date', 'Subscribed at', 'Unsubscribed at', 'Unsubscribe date', 'Unsubscribe reason', 'Email marketing status', 'Subscription status', 'Marketing contact status',
		'İzin tarihi', 'Bülten kayıt tarihi', 'Einwilligungsdatum', 'Newsletter-Anmeldedatum', 'Abgemeldet am', "Date d'inscription", 'Date de consentement', 'Fecha de consentimiento', 'Data consenso', 'Data de inscrição', 'Datum toestemming', 'Quelle der Einwilligung',
		'Marketing', 'Subscription', 'Abonnement', 'Permission', 'Status', 'E-Mail-Anmeldung', 'E-mail accepted', 'Email valid', 'Nota de crédito',
	);

	foreach ($others as $heading) {
		pg_assert_same('', pg_contact_import_consent_heading($heading), $heading);
	}

	$read = contact_import_consent_file('import_contacts', array('Email', 'SMS Consent'), array(array('a@example.com', 'no'), array('b@example.com', 'yes')), '');
	pg_assert_same(array(true, array('SMS Consent'), array('0', '0')), array($read['asks'], $read['unknown'], $read['rows']), 'named, and the switch decides');
	pg_assert_same(array('1', '1'), contact_import_consent_file('import_users', array('Email', 'SMS Consent'), array(array('a@example.com', 'no'), array('b@example.com', 'yes')), '1')['rows'], 'switch on');
}

// A column the import knew keeps its meaning.
function test_contact_import_consent_takes_no_other_column()
{
	foreach (array('Email' => 'email_address', 'E-Mail-Adresse' => 'email_address', 'Courriel' => 'email_address', 'Correo electrónico' => 'email_address', 'Notas' => 'description', 'Firma' => 'company', 'Nombre' => 'first_name') as $heading => $column) {
		foreach (array('import_contacts', 'import_users') as $screen) {
			$field = contact_import_consent_field($screen);
			pg_assert_same($column, $field($heading), $heading . ', ' . $screen);
		}

		pg_assert_same('', pg_contact_import_consent_heading($heading), $heading);
	}
}

// A heading that asks the opposite: a yes is a no, and a no is not a yes.
function test_contact_import_consent_opposite_headings_never_opt_in()
{
	$opposite = array(
		'en' => array('Unsubscribed', 'Do not e-mail', 'Do Not Email', 'No newsletter', 'No marketing emails', 'Email Opt Out', 'Opted out', 'Opted out of email', 'Has opted out of email', 'Unsubscribed from all email', 'Not subscribed', 'Do not contact', 'Not opted in'),
		'tr' => array('Bülten istemiyor', 'E-posta istemiyor', 'Abonelikten çıktı', 'İleti reddi'),
		'de' => array('Keine Werbung', 'Kein Newsletter', 'Abgemeldet', 'Newsletter abbestellt', 'Werbewiderspruch', 'Keine E-Mails', 'Vom Newsletter abgemeldet' => false),
		'fr' => array('Désabonné', 'Pas de newsletter', 'Désinscrit de la newsletter', 'Refuse la newsletter', "N'accepte pas" => false, 'Ne plus recevoir la newsletter'),
		'es' => array('Dado de baja', 'No acepta publicidad', 'No enviar correos', 'Sin publicidad', 'Baja del boletín'),
		'it' => array('Disiscritto', 'Nessuna newsletter', 'Non accetta marketing', 'Rifiuta la newsletter'),
		'pt' => array('Descadastrado', 'Não aceita marketing', 'Sem newsletter', 'Não receber e-mails'),
		'nl' => array('Uitgeschreven', 'Geen nieuwsbrief', 'Niet mailen', 'Afgemeld voor nieuwsbrief'),
	);

	foreach ($opposite as $language => $headings) {
		list($yes, $no) = contact_import_consent_answers()[$language];

		foreach ($headings as $heading => $known) {
			if ($known === false) {
				pg_assert_true(pg_contact_import_consent_heading($heading) !== 'asks', $heading . ' is no consent');
				continue;
			}

			$rows = array(array('a@example.com', $yes), array('b@example.com', $no), array('c@example.com', ''), array('d@example.com', '2026-03-01'), array('e@example.com', $known));

			foreach (array('import_contacts', 'import_users') as $screen) {
				$off = contact_import_consent_file($screen, array('Email', $known), $rows, '');
				$on = contact_import_consent_file($screen, array('Email', $known), $rows, '1');
				pg_assert_same(array('0 refused', '0', '0', '0 silent', '0 refused'), $off['rows'], $language . ' ' . $known . ', ' . $screen . ', switch off');
				pg_assert_same(array('0 refused', '1', '1', '0 silent', '0 refused'), $on['rows'], $language . ' ' . $known . ', ' . $screen . ', switch on');
				pg_assert_same(array(true, array()), array($on['asks'], $on['unknown']), $known . ' leaves the question to the switch');
				pg_assert_same(array(0, 0, 0, 1, 0), array_map('count', $on['problems']), 'the unclear cell is named');
				pg_assert_contains($known, $on['problems'][3][0] ?? '', 'with its heading');
			}
		}
	}
}

// Every consent column of the file counts, not only the first.
function test_contact_import_consent_reads_all_its_columns()
{
	$headings = array('Email', 'Newsletter', 'Accepts Email Marketing', 'Unsubscribed');
	$rows = array(
		'0 refused' => array('a@example.com', 'yes', 'no', ''),
		'1' => array('b@example.com', 'yes', '', 'no'),
		'0 silent' => array('c@example.com', '', '', 'no'),
	);

	foreach ($rows as $stored => $row) {
		pg_assert_same(array((string) $stored), contact_import_consent_file('import_contacts', $headings, array($row), '1')['rows'], implode(', ', $row));
	}

	pg_assert_same(array('0 refused'), contact_import_consent_file('import_users', $headings, array(array('d@example.com', 'yes', 'yes', 'x')), '1')['rows'], 'a refusal goes before a yes');
	pg_assert_same(array('0 silent'), contact_import_consent_file('import_users', $headings, array(array('e@example.com', 'yes', '', '01.03.2026')), '1')['rows'], 'an unclear refusal is no clear yes');

	$read = contact_import_consent_file('import_contacts', $headings, array(array('f@example.com', 'maybe', 'perhaps', '')), '1');
	pg_assert_same(1, count($read['problems'][0]), 'the first column is named by its own reader');
	pg_assert_contains('perhaps', $read['problems'][0][0], 'the second here');

	pg_assert_same(array('first_name' => 'Ada', 'opt_in' => '0'), pg_contact_import_consent_values(array('first_name' => 'Ada', 'opt_in' => '1'), array('yes', 'no'), array('asks' => array(0, 1), 'refuses' => array())), 'the other cells stay');
}

// A heading cannot ask for the consent in one language and against it in
// another, and no list holds a word that its key would never match.
function test_contact_import_consent_words_do_not_clash()
{
	foreach (pg_contact_import_consent_words() as $language => $lists) {
		foreach ($lists as $name => $words) {
			foreach ($words as $word) {
				pg_assert_same(pg_contact_import_consent_key($word), $word, $language . ' ' . $name . ' ' . $word);

				if (($name === 'topics') || ($name === 'alone')) {
					pg_assert_same('asks', pg_contact_import_consent_heading($word), $language . ' ' . $word);
				} elseif ($name === 'no_alone') {
					pg_assert_same('refuses', pg_contact_import_consent_heading($word), $language . ' ' . $word);
				} elseif ($name === 'channels') {
					pg_assert_same('', pg_contact_import_consent_heading($word), $language . ' ' . $word . ' alone says nothing');
				}
			}
		}
	}
}

// A CSV file and a workbook give the same headings and the same question.
function test_contact_import_consent_question_in_a_csv_and_a_workbook()
{
	foreach (contact_import_consent_asks() as $language => $headings) {
		$path = tempnam(sys_get_temp_dir(), 'pgtest');
		file_put_contents($path, "\xEF\xBB\xBFEmail;\"" . $headings[1] . "\"\n");
		$csv = pg_contact_import_headings($path, 'contacts.csv');
		unlink($path);

		$xlsx = contact_import_consent_workbook(array('Email', $headings[1]));

		foreach (array('import_contacts', 'import_users') as $screen) {
			$field = contact_import_consent_field($screen);
			pg_assert_false(pg_contact_import_asks_opt_in($csv, $field), $language . ' CSV, ' . $screen);

			if ($xlsx) {
				pg_assert_false(pg_contact_import_asks_opt_in($xlsx, $field), $language . ' workbook, ' . $screen);
			}
		}
	}
}

// The heading rows of a small workbook, array() without the zip extension.
function contact_import_consent_workbook(array $headings)
{
	if (!class_exists('ZipArchive')) {
		return array();
	}

	$cells = '';

	foreach ($headings as $heading) {
		$cells .= '<c t="inlineStr"><is><t>' . htmlspecialchars($heading, ENT_QUOTES) . '</t></is></c>';
	}

	$path = tempnam(sys_get_temp_dir(), 'pgtest');
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::OVERWRITE);
	$main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
	$office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
	$package = 'http://schemas.openxmlformats.org/package/2006/';
	$zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="' . $package . 'content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
	$zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="' . $package . 'relationships"><Relationship Id="rId1" Type="' . $office . '/officeDocument" Target="xl/workbook.xml"/></Relationships>');
	$zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="' . $main . '" xmlns:r="' . $office . '"><sheets><sheet name="A" sheetId="1" r:id="rId1"/></sheets></workbook>');
	$zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="' . $package . 'relationships"><Relationship Id="rId1" Type="' . $office . '/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
	$zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="' . $main . '"><sheetData><row r="1">' . $cells . '</row></sheetData></worksheet>');
	$zip->close();
	$read = pg_contact_import_headings($path, 'contacts.xlsx');
	unlink($path);
	pg_assert_same(array($headings), array_values($read), 'the workbook is read');

	return $read;
}

function test_contact_import_consent_both_screens_use_it()
{
	foreach (array('import_contacts.php', 'import_users.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		foreach (array('pg_contact_import_consent_columns($columns, $column_names)', 'pg_contact_import_row_opt_in(pg_contact_import_consent_values(', 'pg_contact_import_consent_problems(', "!in_array(\$key, \$consent_columns['refuses'], true)", "!in_array(\$key, \$consent_columns['asks'], true)") as $code) {
			pg_assert_contains($code, $source, $file);
		}
	}
}
