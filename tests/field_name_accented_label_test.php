<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name made from an accented label: "Prénom" is prenom, the
 * same in the browser (style_designer.src.js) and on the server, while a
 * design that names a field by the earlier spelling (pr_nom) still finds it
 * (includes/fn/widgets.php, includes/fn/form_option_answers.php), and two
 * labels that meet in one name keep their own values.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_option_answers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_lists_tree_reach.php');

// label => the new name and the earlier spelling, which still answers.
function _test_fnal_labels()
{
	return array(
		// Turkish: letter for letter as before.
		'Açıklama Alanı' => array('aciklama_alani', 'aciklama_alani'),
		'Şehir' => array('sehir', 'sehir'),
		'Doğum Günü' => array('dogum_gunu', 'dogum_gunu'),
		'ÇALIŞMA SAATİ' => array('calisma_saati', null),
		'İl / İlçe' => array('il_ilce', null),
		'Işık Ölçüsü' => array('isik_olcusu', 'isik_olcusu'),
		'Kâğıt' => array('kagit', 'kagit'),
		// French.
		'Prénom' => array('prenom', 'pr_nom'),
		'Téléphone' => array('telephone', 't_l_phone'),
		'Où êtes-vous ?' => array('ou_etes_vous', 'o_tes_vous'),
		'Œuvre à Noël' => array('oeuvre_a_noel', 'uvre_no_l'),
		'PRÉNOM' => array('prenom', 'pr_nom'),
		// Spanish.
		'Año' => array('ano', 'a_o'),
		'¿Número de teléfono?' => array('numero_de_telefono', 'n_mero_de_tel_fono'),
		// German: ü and ö were plain already.
		'Größe' => array('grosse', 'gro_e'),
		'Straße' => array('strasse', 'stra_e'),
		'Übergabe' => array('ubergabe', 'ubergabe'),
		'Länge' => array('lange', 'l_nge'),
		// The capitals the table lacks leave a hole on both sides.
		'STRAẞE' => array('stra_e', 'stra_e'),
		'HAŸ 2' => array('ha_2', 'ha_2'),
		'Order Number' => array('order_number', 'order_number'),
		'***' => array('', ''),
	);
}

// The widget functions with the form's fields given in place of the database.
function _test_fnal_run($fields, $code)
{
	$source = "define('OUTPUT_PATH', '/');\n"
		. '$GLOBALS["fields"] = ' . var_export($fields, true) . ";\n"
		. "function db_items(\$sql) { \$GLOBALS['asked'][] = \$sql; return \$GLOBALS['fields']; }\n"
		. "function pg_coll_ready() { return false; }\nfunction pg_schema_has(\$table, \$column) { return false; }\n"
		. "function pg_duration_unit(\$kind) { return ''; }\nfunction pg_coll_field_kind(\$kind, \$type) { return ''; }\n";
	foreach (array('pg_sw_form_field_wins', 'pg_sw_form_field_identifiers', 'pg_sw_slugify', 'pg_sw_filter_form_fields', 'pg_sw_index_form_data',
		'pg_sw_file_name_suffix', 'pg_transliterate_to_ascii', 'pg_transliterate_ascii_table', 'pg_cf_option_tokens') as $name) {
		$source .= pg_test_function_source($name) . "\n";
	}
	$source .= "function pg_sw_player_suffix() { return '__player'; }\n"
		. "function pg_cf_option_earlier(\$field) { return \$field['rules'] ? array('was' => \$field['rules']) : array(); }\n"
		. "function row(\$name, \$label, \$data, \$more = array()) { return \$more + array('form_id' => 7, 'data' => \$data, 'data_name' => \$name, 'field_name' => \$name, 'field_label' => \$label, 'field_type' => 'text box', 'field_page_id' => 3, 'file_name' => null); }\n"
		. "function shown(\$rows) { return array_map(function (\$value) { return \$value['data']; }, pg_sw_index_form_data(\$rows)[7]); }\n";
	$file = tempnam(sys_get_temp_dir(), 'fnal');
	file_put_contents($file, "<?php\n" . $source . 'echo json_encode(' . $code . ');');
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);
	$read = json_decode($out, true);
	pg_assert_true(is_array($read), 'the run answers: ' . substr($out, 0, 300));
	return (array) $read;
}

function _test_fnal_field($id, $name, $label, $rules = '')
{
	return array('id' => (string) $id, 'name' => $name, 'label' => $label, 'type' => 'text box', 'multiple' => '0', 'office_use_only' => '0', 'collection_kind' => '', 'reference_page_id' => '0', 'rules' => $rules);
}

function test_field_name_accented_label_server_spellings()
{
	foreach (_test_fnal_labels() as $label => $names) {
		pg_assert_same($names[0], pg_sw_slugify(pg_transliterate_to_ascii($label)), $label);
		pg_assert_same(str_replace('_', '-', $names[0]), pg_ltd_slug($label), $label . ' in a widget name');
		if ($names[1] !== null) {
			pg_assert_same($names[1], pg_sw_slugify($label), $label . ', the earlier spelling');
		}
	}
	pg_assert_same('modele-d-e-mail', pg_email_design_page_name("Modèle d'e-mail", array()));
	pg_assert_same('e-posta-tasarimi', pg_email_design_page_name('E-posta tasarımı', array()));
}

function test_field_name_accented_label_browser_gives_the_same()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$code = '';
	foreach (array('/    var _SD_ASCII_LETTERS = \{.*?\n    \};\n/s', '/    function _sdPlainLower\(s\) \{.*?\n    \}\n/s', '/    function _cfSlugName\(s\) \{.*?\n    \}\n/s', '/    function _swSlug\(s\) \{.*?\n    \}\n/s') as $pattern) {
		if (!pg_assert_true(preg_match($pattern, $js, $match) === 1, $pattern)) {
			return;
		}
		$code .= $match[0];
	}

	$labels = array_keys(_test_fnal_labels());
	foreach (array_keys(pg_transliterate_ascii_table()) as $letter) {
		$labels[] = 'x' . $letter . 'x';
	}
	// From a file: escapeshellarg() drops the letters of the table where the locale is C.
	$file = (string) tempnam(sys_get_temp_dir(), 'fnal');
	file_put_contents($file, $code . 'console.log(JSON.stringify(' . json_encode($labels) . '.map(function (l) { return [_cfSlugName(l), _swSlug(l)]; })))');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);
	$names = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($names), implode("\n", $out));
	foreach ($labels as $i => $label) {
		pg_assert_same(pg_sw_slugify(pg_transliterate_to_ascii($label)), $names[$i][0] ?? null, $label);
		pg_assert_same(pg_ltd_slug($label), $names[$i][1] ?? null, $label . ' in a widget name');
	}
}

function test_field_name_accented_label_both_spellings_find_the_value()
{
	$shown = _test_fnal_run(
		array(_test_fnal_field(1, 'field1', 'Prénom'), _test_fnal_field(2, 'pr_nom_2', 'Pièce jointe')),
		"shown(array(row('field1', 'Prénom', 'Zoé'), row('pr_nom_2', 'Pièce jointe', '', array('field_type' => 'file upload', 'file_name' => 'cv.pdf'))))"
	);
	pg_assert_same('Zoé', $shown['prenom'] ?? null, 'the new name');
	pg_assert_same('Zoé', $shown['pr_nom'] ?? null, 'the earlier spelling');
	pg_assert_same('Zoé', $shown['field1'] ?? null);
	pg_assert_same('/cv.pdf', $shown['piece_jointe'] ?? null);
	pg_assert_same('cv.pdf', $shown['piece_jointe__file_name'] ?? null, 'a file\'s name too');
}

function test_field_name_accented_label_meeting_names_keep_their_values()
{
	$fields = array(_test_fnal_field(1, 'a', 'Pré'), _test_fnal_field(2, 'b', 'Pre'), _test_fnal_field(3, 'c', 'Côte'), _test_fnal_field(4, 'd', 'Coté'),
		_test_fnal_field(5, 'e', 'Té'), _test_fnal_field(6, 'te', 'Autre'), _test_fnal_field(7, 'g', 'Páid'));
	$rows = "row('a', 'Pré', 'A'), row('c', 'Côte', 'C'), row('d', 'Coté', 'D'), row('e', 'Té', 'E'), row('g', 'Páid', 'G')";
	$runs = _test_fnal_run($fields, "array(shown(array($rows, row('b', 'Pre', 'B'), row('te', 'Autre', 'F'))), shown(array($rows)), count(\$GLOBALS['asked']))");

	pg_assert_same('B', $runs[0]['pre'] ?? null, 'the label written so');
	pg_assert_same('A', $runs[0]['pr'] ?? null, 'the earlier spelling');
	pg_assert_same('F', $runs[0]['te'] ?? null, 'the field named so');
	pg_assert_same('C', $runs[0]['cote'] ?? null, 'the first of two equal spellings, not both');
	pg_assert_same('D', $runs[0]['cot'] ?? null);
	pg_assert_same(false, isset($runs[1]['pre']), 'a record without an answer in Pre does not show that of Pré');
	pg_assert_same(false, isset($runs[1]['te']));
	pg_assert_same(false, isset($runs[0]['paid']), 'a standard name that yields to a field does not yield to a spelling');
	pg_assert_same(1, $runs[2], 'the form is read once');
}

function test_field_name_accented_label_plain_labels_ask_nothing()
{
	$runs = _test_fnal_run(array(), "array(shown(array(row('city', 'City', 'Paris'))), count(\$GLOBALS['asked'] ?? array()))");
	pg_assert_same('Paris', $runs[0]['city'] ?? null);
	pg_assert_same(0, $runs[1]);
}

function test_field_name_accented_label_renamed_options_by_both_spellings()
{
	$tokens = _test_fnal_run(
		array(_test_fnal_field(1, 'a', 'Pré', 'one'), _test_fnal_field(2, 'b', 'Pre'), _test_fnal_field(3, 'c', 'Âge', 'two'), _test_fnal_field(4, 'd', 'État', 'three')),
		"pg_cf_option_tokens(array_filter(pg_sw_filter_form_fields(3), function (\$field) { return !empty(\$field['rules']); }))"
	);
	pg_assert_same(array('was' => 'three'), $tokens['etat'] ?? null);
	pg_assert_same(array('was' => 'three'), $tokens['tat'] ?? null);
	pg_assert_same(array('was' => 'two'), $tokens['age'] ?? null);
	pg_assert_same(array('was' => 'one'), $tokens['pr'] ?? null);
	pg_assert_same(false, isset($tokens['pre']), 'the field labelled so has no renamed option');
}

function test_field_name_accented_label_record_queries_say_the_form()
{
	foreach (array('_render_system_widget_form_list', 'pg_coll_ref_load', '_pg_sw_tree_reach_values') as $name) {
		pg_assert_contains('form_fields.page_id AS field_page_id', pg_test_function_source($name), $name);
	}
	pg_assert_same(2, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php'), 'form_fields.page_id AS field_page_id'), 'the list and the record view');
}
