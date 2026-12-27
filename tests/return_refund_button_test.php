<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The button of a return's Payment Refund card and the question it asks
 * (pg_return_refund_button_html() and pg_return_refund_words() in
 * pinegrap/includes/fn/returns.php): they say what the picked way does, and
 * the second question of View Return takes the same words.
 *
 * Run: php tools/test.php return_refund_button
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function return_refund_button_test_expected()
{
	return array(
		'driver' => array(
			'button'   => lang('Refund the Money'),
			'question' => lang('The refund will be made and the return marked as refunded.'),
			'again'    => lang('Refund it all the same?'),
		),
		'manual' => array(
			'button'   => lang('Record the refund'),
			'question' => lang('This only records that you processed the refund; it does not move any money.'),
			'again'    => lang('Record the refund all the same?'),
		),
		'credit' => array(
			'button'   => lang('Refund as store credit'),
			'question' => lang('The store credit will be given now and the return marked as refunded. The customer can spend it at once.'),
			'again'    => lang('Refund as store credit all the same?'),
		),
	);
}

function test_return_refund_button_words_of_each_way()
{
	$expected = return_refund_button_test_expected();

	foreach ($expected as $method => $words) {
		pg_assert_same($words, pg_return_refund_words($method), $method);
	}

	pg_assert_same($expected['manual'], pg_return_refund_words('unknown'), 'an unknown way promises no money');
}

// One way: its own words are in the HTML, and nothing has to change them.
function test_return_refund_button_with_one_way()
{
	foreach (return_refund_button_test_expected() as $method => $words) {
		$html = pg_return_refund_button_html(array($method), $method);

		pg_assert_contains('<span>' . h($words['button']) . '</span></button>', $html, $method);
		pg_assert_contains('data-confirm-content="' . h($words['question']) . '"', $html, $method);
		pg_assert_false(strpos($html, '<script') !== false, $method);
	}
}

// Several ways: the drawn label is true of each, for a page without JavaScript.
function test_return_refund_button_with_several_ways_names_none()
{
	$html = pg_return_refund_button_html(array('driver', 'manual', 'credit'), 'manual');
	$drawn = preg_replace('#<script>.*?</script>#s', '', $html);

	pg_assert_contains('<span>' . h(lang('Payment Refund')) . '</span></button>', $drawn);

	foreach (return_refund_button_test_expected() as $method => $words) {
		pg_assert_false(strpos($drawn, h($words['button'])) !== false, $method);
	}
}

// The card's own script, on the parts it asks for.
function test_return_refund_button_follows_the_picked_way()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$html = pg_return_refund_button_html(array('driver', 'manual', 'credit'), 'driver');
	pg_assert_same(1, preg_match('#<script>(.*?)</script>#s', $html, $script));

	$file = tempnam(sys_get_temp_dir(), 'pgbtn');
	file_put_contents($file, '
		var picked = {value: "driver"}, label = {}, asked = {}, changed = [];
		var form = {
			querySelector: function (what) { return (what === "[name=refund_method]:checked") ? picked : null; },
			addEventListener: function (type, run) { if (type === "change") { changed.push(run); } }
		};
		var button = {
			form: form,
			querySelector: function (what) { return (what === "span") ? label : null; },
			setAttribute: function (name, value) { asked[name] = value; }
		};
		var document = {getElementById: function (id) { return (id === "refund_button") ? button : null; }};
		' . $script[1] . '
		var seen = [];
		function look() { seen.push([label.textContent, asked["data-confirm-content"]]); }
		look();
		["manual", "credit", "driver"].forEach(function (way) {
			picked.value = way;
			changed.forEach(function (run) { run({type: "change"}); });
			look();
		});
		console.log(JSON.stringify(seen));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	$expected = array();

	foreach (array('driver', 'manual', 'credit', 'driver') as $method) {
		$words = pg_return_refund_words($method);
		$expected[] = array($words['button'], $words['question']);
	}

	pg_assert_same($expected, json_decode(implode("\n", $out), true), implode("\n", $out));
}

// The screen draws this button, and its second question takes the way's words.
function test_return_refund_button_is_the_screens()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_return.php');

	pg_assert_contains('pg_return_refund_button_html(', $source);
	pg_assert_contains("'title'  => \$refund_words['again']", $source);
	pg_assert_contains("'button' => \$refund_words['button']", $source);
	pg_assert_same(3, preg_match_all('/name="refund_method" id="refund_method_[a-z]+" value="[a-z]+" autocomplete="off"/', $source), 'a reload keeps the pick and the words together');
}
