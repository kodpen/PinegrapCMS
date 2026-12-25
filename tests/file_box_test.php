<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The file box of a site form says beside it which types and what size it
 * takes (includes/fn/file_box.php), from the functions the server's check
 * reads, and assets/js/pg_file_box.js refuses a file at the box before
 * anything is sent.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_box.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');

function _file_box_limits($file_mb = 128, $post_mb = 256)
{
	return array('file_max' => $file_mb * 1048576, 'post_max' => $post_mb * 1048576, 'request_max' => $post_mb * 1048576 - 65536);
}

function _file_box_input($name, $id, $more = array())
{
	return array('type' => 'semantic', 'props' => array('tag' => 'input', 'cssClass' => 'form-control', 'id' => $id,
		'_attrs' => array_merge(array(array('name' => 'type', 'value' => 'file'), array('name' => 'name', 'value' => $name)), $more)), 'children' => array());
}

function _file_box_el($tag, $class, $children = array(), $attrs = array())
{
	return array('type' => 'semantic', 'props' => array('tag' => $tag, 'cssClass' => $class, '_attrs' => $attrs), 'children' => $children);
}

function _file_box_own_line($class = 'form-text', $text = 'Sample')
{
	$line = _file_box_el('p', $class, array(), array(array('name' => 'data-pg-file-line', 'value' => '')));
	$line['props']['text'] = $text;

	return $line;
}

function test_file_box_line_says_types_and_size()
{
	$rule = array('upload' => array('images' => false, 'pdf' => true, 'extensions' => array('jpg', 'jpeg', 'png'), 'max_mb' => 10));
	pg_assert_same('PDF, JPG or PNG, up to 10 MB', pg_file_box_line(pg_file_box_for_rule($rule, _file_box_limits())));
	pg_assert_same('Up to 128 MB', pg_file_box_line(pg_file_box_for_rule(null, _file_box_limits())), 'a box that takes any file says the size alone');
	pg_assert_same('PDF, up to 2 MB', pg_file_box_line(pg_file_box_for_rule(array('pdf' => true, 'max_mb' => 10), _file_box_limits(2))), 'the server takes less than the field');
	pg_assert_same('JPG, PNG, GIF or WebP, up to 128 MB', pg_file_box_line(pg_file_box_for_kind('image', _file_box_limits())), 'an image field of a form');
	pg_assert_same('Up to 128 MB', pg_file_box_line(pg_file_box_for_kind('', _file_box_limits())));
	pg_assert_same('PDF', pg_file_box_line(array('extensions' => array('pdf'), 'max' => 0, 'total' => 0)), 'no limit known');
	pg_assert_same('', pg_file_box_line(array('extensions' => array(), 'max' => 0, 'total' => 0)));
}

function test_file_box_long_list_is_cut()
{
	$takes = pg_file_box_takes(array('pdf', 'doc', 'docx', 'odt', 'txt', 'jpg', 'jpeg', 'png', 'ai', 'psd'), 10485760, _file_box_limits());
	pg_assert_same('PDF, Word, ODT, TXT, JPG and 3 more types, up to 10 MB', pg_file_box_line($takes));
	$says = json_decode(pg_file_box_data($takes), true)['says'];
	pg_assert_contains('PDF, Word, ODT, TXT, JPG, PNG, AI or PSD', $says['type'], 'the refusal names them all');
}

function test_file_box_reads_the_limits_of_the_check()
{
	$rule = pg_pfu_rule_clean(array('images' => true, 'pdf' => true, 'extensions' => array('ai'), 'max_mb' => 5));
	$takes = pg_file_box_for_rule($rule, _file_box_limits(2));
	pg_assert_same(pg_pfu_rule_extensions($rule), $takes['extensions']);
	pg_assert_same(pg_pfu_size_cap($rule, 2097152), $takes['max']);
	pg_assert_same(array_keys(pg_coll_image_types()), pg_file_box_for_kind('image', _file_box_limits())['extensions']);

	$refused = pg_pfu_file_refusal(array('name' => 'a.pdf', 'error' => 0, 'size' => $takes['max'] + 1, 'tmp_name' => ''), $rule, 2097152);
	pg_assert_true($refused !== '', 'one byte more is refused by the server');
	pg_assert_same('', pg_pfu_file_refusal(array('name' => 'a.pdf', 'error' => 0, 'size' => $takes['max'], 'tmp_name' => ''), $rule, 2097152));

	// The request carries the file: 8 MB files do not fit in 8 MB requests.
	$takes = pg_file_box_for_rule(null, _file_box_limits(8, 8));
	pg_assert_same(8 * 1048576 - 65536, $takes['max']);
	pg_assert_same('Up to 7.9 MB', pg_file_box_line($takes));
}

function test_file_box_size_never_says_more_than_the_limit()
{
	pg_assert_same('127 MB', pg_file_box_size(128 * 1048576 - 65536));
	pg_assert_same('1.5 MB', pg_file_box_size(1572864));
	pg_assert_same('2 GB', pg_file_box_size(2147483648));
	pg_assert_same('512 KB', pg_file_box_size(524288));
	pg_assert_same("\u{2068}JPG\u{2069}", pg_file_box_apart('JPG', true), 'set apart in a right-to-left sentence');
	pg_assert_same('JPG', pg_file_box_apart('JPG', false));
}

function test_file_box_turkish_words()
{
	foreach (array('Up to {var:1}', '{var:1}, up to {var:2}', '{var:1} and {var:2} more types', 'Remove the file',
		'The files chosen in this form are too large to send together: at most {var:1} in all.') as $key) {
		pg_assert_true(lang(array('string' => $key, 'language' => 'tr', 'if_known' => true)) !== null, $key);
	}
}

function test_file_box_classic_field_is_described_by_its_line()
{
	$takes = pg_file_box_for_rule(array('pdf' => true, 'max_mb' => 1), _file_box_limits());
	$attributes = pg_file_box_attributes($takes, 'a[1]');
	pg_assert_same('a-1--takes', $attributes['aria-describedby']);
	pg_assert_same('.pdf', $attributes['accept']);
	pg_assert_same('<div id="a-1--takes" class="form-text pg-file-box-line">PDF, up to 1 MB</div>', pg_file_box_line_html($takes, 'a[1]'));

	$form = new liveform('file_box_test');
	$html = $form->output_field(array('type' => 'file', 'name' => 'x') + pg_file_box_attributes($takes, 'x'));
	pg_assert_contains(' aria-describedby="x-takes"', $html);
	pg_assert_contains(' data-pg-file-box="' . h(pg_file_box_data($takes)) . '"', $html);
	pg_assert_contains(' accept=".pdf"', $html);

	foreach (array('includes/fn/content.php', 'get_form_item_view.php', 'application_fix.php') as $file) {
		$source = pg_test_read_source('pinegrap/' . $file);
		pg_assert_contains('pg_file_box_attributes', $source, $file);
		pg_assert_contains('pg_file_box_line_html(', $source, $file);
	}
}

function test_file_box_designed_form_gets_the_line()
{
	$map = array('cv' => array('id' => 12, 'type' => 'file upload', 'collection_kind' => ''), 'photo' => array('id' => 13, 'type' => 'file upload', 'collection_kind' => 'image'));
	$tree = _file_box_el('div', '', array(
		_file_box_el('div', 'mb-3', array(_file_box_el('label', 'form-label'), _file_box_input('12', 'f_cv', array(array('name' => 'aria-describedby', 'value' => 'own'))))),
		_file_box_el('div', 'mb-3', array(_file_box_el('div', 'input-group', array(_file_box_input('13', 'f_photo'), _file_box_el('button', 'btn'))), _file_box_el('p', 'after'))),
	));
	pg_file_box_draw_form($tree, $map);

	$cv = $tree['children'][0]['children'];
	pg_assert_same('f_cv-takes', $cv[2]['props']['id']);
	pg_assert_same(pg_file_box_line(pg_file_box_for_kind('')), $cv[2]['props']['text']);
	pg_assert_same('own f_cv-takes', _pg_cf_node_attrs($cv[1])['aria-describedby'], 'the design\'s own hint stays');

	$photo = $tree['children'][1]['children'];
	pg_assert_same(2, count($photo[0]['children']), 'nothing is put into the input group');
	pg_assert_same('f_photo-takes', $photo[1]['props']['id'], 'the line follows the group');
	pg_assert_same('after', $photo[2]['props']['cssClass']);
	pg_assert_contains('"types":["jpg"', _pg_cf_node_attrs($photo[0]['children'][0])['data-pg-file-box']);
}

function test_file_box_designed_line_stays_as_drawn()
{
	$map = array('cv' => array('id' => 12, 'type' => 'file upload', 'collection_kind' => 'image'), 'b' => array('id' => 14, 'type' => 'file upload', 'collection_kind' => ''));
	$tree = _file_box_el('div', '', array(
		_file_box_el('div', 'mb-3', array(_file_box_input('14', 'f_b'))),
		_file_box_el('div', 'mb-3', array(_file_box_own_line('d-none text-danger'), _file_box_el('div', '', array(_file_box_input('12', 'f_cv'))))),
	));
	pg_file_box_draw_form($tree, $map);

	$field = $tree['children'][1]['children'];
	pg_assert_same(2, count($field), 'no second line');
	pg_assert_same('p', $field[0]['props']['tag']);
	pg_assert_same('d-none text-danger', $field[0]['props']['cssClass'], 'hidden stays hidden');
	pg_assert_same('f_cv-takes', $field[0]['props']['id']);
	pg_assert_contains('WebP', $field[0]['props']['text']);
	pg_assert_same('f_b-takes', $tree['children'][0]['children'][1]['props']['id'], 'the other box gets its own');

	$tree = _file_box_el('div', '', array(_file_box_own_line()));
	pg_file_box_draw_form($tree, array());
	pg_assert_same('', $tree['children'][0]['props']['text'], 'the designer\'s sample is never shown to a visitor');
}

function test_file_box_cart_part_draws_the_line_once()
{
	$loop = array('type' => 'loop_area', 'props' => array('source' => 'cart.item_form_fields'), 'children' => array(
		_file_box_el('div', 'mb-3', array(pg_sw_part_cart_form_control('file'), _file_box_el('p', 'after')))));
	pg_sw_cart_form_restore($loop);
	$field = $loop['children'][0]['children'];
	pg_assert_same('__field_file_takes', $field[1]['props']['_bindings']['text'], 'a cart drawn before the line was');
	pg_assert_same('^^__field_id^^-takes', $field[1]['props']['id']);
	pg_assert_same('after', $field[2]['props']['cssClass']);

	$count = json_encode($loop);
	pg_sw_cart_form_restore($loop);
	pg_assert_same($count, json_encode($loop), 'not added again');

	$node = pg_sw_part_cart_form_control('file');
	pg_sw_cart_form_control($node, 'cart');
	pg_assert_same('{{__field_file_box}}', pg_sw_form_attr($node, 'data-pg-file-box'));
	pg_assert_same('^^__field_id^^-takes', pg_sw_form_attr($node, 'aria-describedby'));
	pg_assert_contains('"__field_file_takes"', json_encode(pg_sw_part_cart_item_form()), 'a new cart has it');

	$grouped = array('type' => 'loop_area', 'props' => array(), 'children' => array(
		_file_box_el('div', 'mb-3', array(_file_box_el('div', 'input-group', array(pg_sw_part_cart_form_control('file')))))));
	pg_sw_cart_form_add_takes($grouped);
	pg_assert_same('__field_file_takes', $grouped['children'][0]['children'][1]['props']['_bindings']['text']);
}

function test_file_box_cart_blocks_carry_the_rule()
{
	$fields = array(array('id' => 7, 'label' => 'Artwork', 'type' => 'file upload', 'required' => 1, 'default_value' => '', 'rows_' => 0, 'cols_' => 0,
		'size' => 0, 'maxlength' => 0, 'multiple' => 0, 'information' => '', 'wysiwyg' => 0, 'contact_field' => '', 'rules' => '{"upload":{"pdf":true,"max_mb":1}}'));
	$blocks = _pg_cart_item_form_blocks(3, $fields, array(), array(), 1, 'One Form per Product', 'Form');
	pg_assert_same('PDF, up to 1 MB', $blocks[0]['fields'][0]['file_takes']);
	$html = _pg_render_cart_item_form_html(3, $blocks, 'cart');
	pg_assert_contains('aria-describedby="pgCif_3_q1_f7-takes"', $html);
	pg_assert_contains('<div id="pgCif_3_q1_f7-takes" class="form-text pg-file-box-line">PDF, up to 1 MB</div>', $html);
	$rows = pg_sw_list_cart_form_rows(array(array('item_id' => 3, 'form' => $blocks)));
	$row = reset($rows['cart.item_form_fields'])[0];
	pg_assert_same('PDF, up to 1 MB', $row['__field_file_takes']);
	pg_assert_same(1048576, json_decode($row['__field_file_box'], true)['max']);
}

function test_file_box_script_comes_with_a_box_alone()
{
	pg_assert_same('<body>x</body>', pg_file_box_inject('<body>x</body>'));
	$page = pg_file_box_inject('<body><input data-pg-file-box="{}"></body>');
	pg_assert_contains('/assets/js/pg_file_box.js', $page);
	pg_assert_true(strpos($page, 'pg_file_box.js') < strpos($page, '</body>'));
	pg_assert_same($page, pg_file_box_inject($page), 'once a page');
	pg_assert_contains('pg_file_box_inject($content)', pg_test_read_source('pinegrap/get_page_content.php'));
}

function test_file_box_script_refuses_at_the_box()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		// CI has node; a machine without it reads the rest of the file.
		return;
	}

	$takes = pg_file_box_takes(array('pdf', 'jpg'), 1000, array('request_max' => 1500));
	$run = <<<'JS'
const heard = {};
const byId = {};
class El {
    constructor(tag) { this.tagName = tag.toUpperCase(); this.attrs = {}; this.set = new Set(); this.kids = []; this.on = {}; this.parentElement = null; this.textContent = ''; const s = this.set; this.classList = { add: c => s.add(c), remove: c => s.delete(c), contains: c => s.has(c) }; }
    set id(v) { this._id = v; byId[v] = this; } get id() { return this._id || ''; }
    set className(v) { v.split(' ').forEach(c => this.set.add(c)); }
    get parentNode() { return this.parentElement; }
    get nextElementSibling() { const k = this.parentElement ? this.parentElement.kids : []; return k[k.indexOf(this) + 1] || null; }
    getAttribute(n) { return n in this.attrs ? this.attrs[n] : null; }
    setAttribute(n, v) { this.attrs[n] = String(v); } removeAttribute(n) { delete this.attrs[n]; } hasAttribute(n) { return n in this.attrs; }
    matches() { return this.isBox === true; }
    addEventListener(n, f) { this.on[n] = f; } dispatchEvent() { heard.change({ target: this }); } focus() { focused = this; }
    setCustomValidity(t) { this.validity = t; }
    append(el) { el.parentElement = this; this.kids.push(el); return el; }
    removeChild(el) { this.kids.splice(this.kids.indexOf(el), 1); delete byId[el.id]; el.parentElement = null; }
    insertAdjacentElement(where, el) { el.parentElement = this.parentElement; this.parentElement.kids.splice(this.parentElement.kids.indexOf(this) + 1, 0, el); }
}
let focused = null;
global.Event = class {};
global.window = { addEventListener() {} };
global.document = { addEventListener: (n, f) => { heard[n] = f; }, getElementById: id => byId[id] || null, createElement: t => new El(t), querySelectorAll: () => [] };
require(process.argv[2]);
const form = new El('form'); form.elements = [];
const box = id => {
    const cell = form.append(new El('div')), wrap = cell.append(new El('span')), b = wrap.append(new El('input'));
    b.isBox = true; b.id = id; b.name = id; b.files = []; b.form = form; b.attrs['data-pg-file-box'] = process.argv[3]; b.attrs['aria-describedby'] = id + '-takes';
    const line = cell.append(new El('div')); line.id = id + '-takes'; form.elements.push(b); b.cell = cell; return b;
};
const a = box('a'), z = box('z');
const put = (b, name, size) => { b.files = name ? [{ name, size }] : []; heard.change({ target: b }); };
const said = b => { const f = byId[b.id + '-feedback']; return f ? f.textContent : ''; };
const send = () => { let held = false; heard.submit({ target: form, submitter: { hasAttribute: n => n === 'formnovalidate' }, preventDefault() { held = true; }, stopImmediatePropagation() {} }); return held; };
const r = {};
put(a, 'work.psd', 10); r.type = said(a); r.role = byId['a-feedback'].getAttribute('role'); r.order = a.cell.kids.map(k => k.id || 'wrap').join(); r.names = a.getAttribute('aria-describedby'); r.held = send(); r.focus = focused === a;
put(a, 'IMG.HEIC', 10); r.heic = said(a);
put(a, 'big.PDF', 1001); r.size = said(a);
put(a, 'ok.pdf', 1000); r.ok = said(a); r.clean = a.getAttribute('aria-describedby'); r.free = send();
put(z, 'two.jpg', 900); r.total = said(z); r.first = said(a);
put(a, '', 0); r.fits = said(z); r.sent = send();
console.log(JSON.stringify(r));
JS;
	$file = tempnam(sys_get_temp_dir(), 'pgfilebox');
	file_put_contents($file, $run);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR . '/assets/js/pg_file_box.js') . ' ' . escapeshellarg(pg_file_box_data($takes)) . ' 2>&1', $out, $code);
	@unlink($file);
	$r = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($r), implode("\n", $out));

	pg_assert_same('work.psd cannot be uploaded here. Accepted types: PDF or JPG.', $r['type']);
	pg_assert_same('alert', $r['role'], 'a screen reader says it');
	pg_assert_same('wrap,a-feedback,a-remove,a-takes', $r['order'], 'outside the wrapper a theme puts round the box');
	pg_assert_same('a-takes a-feedback', $r['names']);
	pg_assert_true($r['held'] && $r['focus'], 'the form waits at the box, for the cart\'s formnovalidate buttons too');
	pg_assert_contains('IMG.HEIC is a HEIC photo', $r['heic']);
	pg_assert_contains('big.PDF is larger than', $r['size']);
	pg_assert_same('', $r['ok'], 'the limit itself is taken');
	pg_assert_same('a-takes', $r['clean']);
	pg_assert_true(!$r['free'], 'and the form goes');
	pg_assert_contains('too large to send together', $r['total']);
	pg_assert_same('', $r['first'], 'said once, at the box chosen last');
	pg_assert_same('', $r['fits']);
	pg_assert_true(!$r['sent']);
}

// A review takes a photo, any other thread any file, as add_comment.php does.
function test_file_box_comment_attachment()
{
	pg_assert_same(pg_review_photo_extensions(), pg_file_box_for_comment(true, _file_box_limits(8, 16))['extensions']);
	pg_assert_same('JPG, PNG, GIF or WebP, up to 8 MB', pg_file_box_line(pg_file_box_for_comment(true, _file_box_limits(8, 16))));
	pg_assert_same('Up to 8 MB', pg_file_box_line(pg_file_box_for_comment(false, _file_box_limits(8, 16))));

	$classic = pg_test_read_source('pinegrap/get_page_content.php');
	pg_assert_same(2, substr_count($classic, "+ \$file_attributes) . pg_file_box_line_html(\$file_takes, 'comment_file')"), 'both classic looks');

	$widget = pg_test_read_source('pinegrap/includes/fn/widgets_comments.php');
	pg_assert_contains("'file_takes' => \$settings['attachments'] ? pg_file_box_for_comment(!empty(\$read['review'])) : null", $widget);
	pg_assert_contains("pg_file_box_draw(\$tree, isset(\$form['file_takes']) ? array('file' => \$form['file_takes']) : array());", $widget);
}

function test_file_box_comment_widget_gets_the_line()
{
	$tree = _file_box_el('form', '', array(_file_box_el('div', 'mb-3', array(_file_box_input('file', 'comment_file')))));
	pg_file_box_draw($tree, array('file' => pg_file_box_for_comment(true, _file_box_limits(8, 16))));
	$field = $tree['children'][0]['children'];
	pg_assert_same('comment_file-takes', $field[1]['props']['id']);
	pg_assert_same('JPG, PNG, GIF or WebP, up to 8 MB', $field[1]['props']['text']);
	pg_assert_contains('"types":["jpg"', _pg_cf_node_attrs($field[0])['data-pg-file-box']);

	$html = _render_tree_node($tree, 0, 0);
	pg_assert_contains('data-pg-file-box="{&quot;types&quot;', $html, 'drawn as an attribute');

	$tree = _file_box_el('div', '', array(_file_box_own_line()));
	pg_file_box_draw($tree, array());
	pg_assert_same('', $tree['children'][0]['props']['text'], 'no box, no words');
}
