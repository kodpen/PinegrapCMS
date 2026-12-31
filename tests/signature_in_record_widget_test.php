<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a signature field bound in a widget that shows a form's records
 * (pg_sw_index_form_data() and pg_sw_apply_tokens() of
 * includes/fn/widgets.php): the picture in text, the file's address in an
 * attribute and in a condition, nothing for a record without a signature.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A stored answer as the widgets' queries read it. The file names hold no
// record's ids, so the typed name's note is not looked up in a database.
function _test_sirw_row($field, $type, $file_name = null, $label = '', $data = '')
{
	return array(
		'form_id'       => 7,
		'data'          => $data,
		'data_name'     => $field,
		'field_name'    => $field,
		'field_label'   => $label,
		'field_type'    => $type,
		'field_wysiwyg' => 0,
		'file_name'     => $file_name,
	);
}

function _test_sirw_custom($rows)
{
	$index = pg_sw_index_form_data($rows);
	return $index[7];
}

function _test_sirw_url($name)
{
	return (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . $name;
}

function _test_sirw_picture($name)
{
	return prepare_form_data_for_output($name, 'signature');
}

function test_signature_in_record_widget_prints_the_written_layouts_picture()
{
	$custom = _test_sirw_custom(array(_test_sirw_row('sign', 'signature', 'sig-a.png', 'Your signature')));
	$picture = _test_sirw_picture('sig-a.png');

	pg_assert_contains('<img src="' . _test_sirw_url('sig-a.png') . '"', $picture, 'the written layout prints a picture');
	pg_assert_same('<p>' . $picture . '</p>', pg_sw_apply_tokens('<p>^^sign^^</p>', array(), $custom), 'by the name');
	pg_assert_same($picture, pg_sw_apply_tokens('^^your_signature^^', array(), $custom), 'by the label');
	pg_assert_same($picture, pg_sw_apply_tokens('^^sign^^%%upper%%', array(), $custom), 'a text filter leaves it as it is');
}

function test_signature_in_record_widget_gives_an_attribute_the_address()
{
	$custom = _test_sirw_custom(array(_test_sirw_row('sign', 'signature', 'sig-a.png')));
	$url = _test_sirw_url('sig-a.png');

	pg_assert_same('<img src="' . $url . '" class="w-100">', pg_sw_apply_tokens('<img src="^^sign^^" class="w-100">', array(), $custom), 'a picture element');
	pg_assert_same('<img src="' . $url . '">', pg_sw_apply_tokens('<img src="^^sign^^%%upper%%">', array(), $custom), 'a filter does not break the address');
	pg_assert_same(
		'<a href="' . $url . '" data-pg-bind="href:sign;text:sign">' . _test_sirw_picture('sig-a.png') . '</a>',
		pg_sw_apply_tokens('<a href="^^sign^^" data-pg-bind="href:sign;text:sign">^^sign^^</a>', array(), $custom),
		'a link bound for both shows the picture and opens it'
	);
	pg_assert_same('<textarea rows="2">' . $url . '</textarea>', pg_sw_apply_tokens('<textarea rows="2">^^sign^^</textarea>', array(), $custom), 'where markup would show as text');
	pg_assert_false(isset($custom['sign__file_name']), 'a drawn file has no name to print');
}

function test_signature_in_record_widget_counts_as_filled_in_a_condition()
{
	$carrier = '<!--pg-cv:0a1b:3-->^^sign^^<!--/pg-cv:0a1b:3-->';
	$read = function ($rows) use ($carrier) {
		return pg_sw_cond_text(pg_sw_apply_tokens($carrier, array(), _test_sirw_custom($rows)));
	};

	pg_assert_true(pg_sw_cond_eval('not_empty', $read(array(_test_sirw_row('sign', 'signature', 'sig-a.png'))), ''), 'signed');
	pg_assert_true(pg_sw_cond_eval('empty', $read(array(_test_sirw_row('sign', 'signature'))), ''), 'not signed');
	// A stored signature's own name: the note of a typed one is not asked for.
	$name = 'signature_7_1_0123456789abcdef.png';
	pg_assert_same(_test_sirw_url($name), $read(array(_test_sirw_row('sign', 'signature', $name))), 'drawn or typed, the address');
}

// One field in text and in attributes of the same record, in either order.
function test_signature_in_record_widget_same_token_in_text_and_attribute()
{
	$custom = _test_sirw_custom(array(_test_sirw_row('sign', 'signature', 'sig-a.png')));
	$url = _test_sirw_url('sig-a.png');
	$picture = _test_sirw_picture('sig-a.png');

	pg_assert_same(
		'<p>' . $picture . '</p><img src="' . $url . '"><a href="' . $url . '">' . $picture . '</a>',
		pg_sw_apply_tokens('<p>^^sign^^</p><img src="^^sign^^"><a href="^^sign^^">^^sign^^</a>', array(), $custom),
		'text first'
	);
	pg_assert_same(
		'<img src="' . $url . '"><p>' . $picture . '</p>',
		pg_sw_apply_tokens('<img src="^^sign^^"><p>^^sign^^</p>', array(), $custom),
		'attribute first'
	);
}

function test_signature_in_record_widget_leaves_other_fields_as_they_were()
{
	$custom = _test_sirw_custom(array(
		_test_sirw_row('day', 'date', null, '', '2026-03-05'),
		_test_sirw_row('cv', 'file upload', 'cv.pdf'),
	));
	$url = _test_sirw_url('cv.pdf');

	pg_assert_same(
		'<p>05.03.2026</p><img alt="05.03.2026"><!--pg-cv:0a1b:3-->05.03.2026<!--/pg-cv:0a1b:3-->',
		pg_sw_apply_tokens('<p>^^day^^%%d.m.Y%%</p><img alt="^^day^^%%d.m.Y%%"><!--pg-cv:0a1b:3-->^^day^^%%d.m.Y%%<!--/pg-cv:0a1b:3-->', array(), $custom),
		'a date'
	);
	pg_assert_same(
		'<p>' . $url . '</p><img src="' . $url . '"><!--pg-cv:0a1b:3-->' . $url . '<!--/pg-cv:0a1b:3-->',
		pg_sw_apply_tokens('<p>^^cv^^</p><img src="^^cv^^"><!--pg-cv:0a1b:3-->^^cv^^<!--/pg-cv:0a1b:3-->', array(), $custom),
		'an upload'
	);
	pg_assert_same('cv.pdf', pg_sw_apply_tokens('^^cv__file_name^^', array(), $custom), 'and its name');
}

// Not signed, or signed with the file since deleted: files answers no row.
function test_signature_in_record_widget_prints_nothing_without_a_file()
{
	foreach (array(null, '') as $file) {
		$custom = _test_sirw_custom(array(_test_sirw_row('sign', 'signature', $file, '', 'left-over')));
		pg_assert_same('<p></p>', pg_sw_apply_tokens('<p>^^sign^^</p>', array(), $custom), 'no broken picture');
		pg_assert_same('', pg_sw_hide_empty_fields('<p class="pg-hide-if-empty">' . pg_sw_apply_tokens('^^sign^^', array(), $custom) . '</p>'), 'its box goes');
	}
	$custom = _test_sirw_custom(array(_test_sirw_row('sign', 'signature', 'sig-a.png')));
	pg_assert_contains('<img', pg_sw_hide_empty_fields('<p class="pg-hide-if-empty">' . pg_sw_apply_tokens('^^sign^^', array(), $custom) . '</p>'), 'a signature keeps it');
}

function test_signature_in_record_widget_two_fields_in_one_form()
{
	$a = _test_sirw_row('buyer', 'signature', 'sig-a.png', 'Signature');
	$b = _test_sirw_row('seller', 'signature', 'sig-b.png', 'Signature');
	$custom = _test_sirw_custom(array($a, $b));

	pg_assert_same(_test_sirw_picture('sig-a.png') . '|' . _test_sirw_picture('sig-b.png'), pg_sw_apply_tokens('^^buyer^^|^^seller^^', array(), $custom), 'each its own');
	pg_assert_same(_test_sirw_picture('sig-a.png') . ' ' . _test_sirw_picture('sig-b.png'), pg_sw_apply_tokens('^^signature^^', array(), $custom), 'both under the label they share');
	pg_assert_same('<img src="' . _test_sirw_url('sig-a.png') . '">', pg_sw_apply_tokens('<img src="^^signature^^">', array(), $custom), 'one address in an attribute');

	$custom = _test_sirw_custom(array($a, _test_sirw_row('seller', 'signature', null, 'Signature')));
	pg_assert_same(_test_sirw_picture('sig-a.png'), pg_sw_apply_tokens('^^signature^^', array(), $custom), 'the one that was given');

	$text = _test_sirw_row('who', 'text box', null, 'Signature', 'Ada');
	pg_assert_same('Ada', pg_sw_apply_tokens('^^signature^^', array(), _test_sirw_custom(array($text, $a))), 'a file name is never joined to words');
	pg_assert_same(_test_sirw_picture('sig-a.png'), pg_sw_apply_tokens('^^signature^^', array(), _test_sirw_custom(array($a, $text))), 'nor words to a file name');
}

function test_signature_in_record_widget_stays_out_of_title_and_translation()
{
	$row = _test_sirw_row('sign', 'signature', 'sig-a.png');
	$custom = _test_sirw_custom(array($row));
	pg_assert_false(pg_tr_record_field_translatable($custom['sign']), 'a file name is not translated');

	foreach (array('title' => 'post_title', 'description' => 'post_summary') as $role => $key) {
		$values = pg_sw_entity_post_values(array(array('field_rss' => $role) + $row), $custom);
		pg_assert_same('', $values[$key], "no file name in the record's $role");
	}
}

// A designed page sent as an e-mail: a mail program asks for the picture
// with no session, so it never loads.
function test_signature_in_record_widget_is_said_in_words_in_an_email()
{
	$custom = _test_sirw_custom(array(_test_sirw_row('sign', 'signature', 'sig-a.png')));
	$before = pg_sw_render_context(array('email' => true));
	$mail = pg_sw_apply_tokens('<p>^^sign^^</p><a href="^^sign^^">x</a>', array(), $custom);
	$none = pg_sw_apply_tokens('<p>^^sign^^</p>', array(), _test_sirw_custom(array(_test_sirw_row('sign', 'signature'))));
	pg_sw_render_context($before);

	pg_assert_same('<p>' . h(lang('Signed')) . '</p><a href="' . _test_sirw_url('sig-a.png') . '">x</a>', $mail, 'the word, and the address for a link');
	pg_assert_same('<p></p>', $none, 'nothing for one that is not signed');
	pg_assert_contains('<img src="', pg_sw_apply_tokens('<p>^^sign^^</p>', array(), $custom), 'the page shows the picture');
}
