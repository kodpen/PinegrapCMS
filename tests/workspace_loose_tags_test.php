<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A record's tag an assistant wrote with &lt; and &gt;, or without its
 * brackets, is read as the tag it is, and goes where the record's name
 * stands beside it (includes/workspace/kind_tags.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/function_text.php');

function workspace_loose_tags_test_read($text, $all = false)
{
	$read = function ($text) use ($all) {
		return ws_loose_tags_read($text, function () {
			return array('product:203' => array('pg-test Kırmızı kupa'), 'product:204' => array('pg-test Yetişkin Bileti'), 'product:205' => array('pg-test Aile Bileti'), 'user:7' => array('@Test Person', 'Test Person'));
		}, $all);
	};
	$once = $read($text);
	pg_assert_same($once, $read($once), 'a second pass changes nothing: ' . $text);

	return $once;
}

function test_workspace_loose_tags_become_tags()
{
	foreach (array(
		'Read &lt;#product:203&gt; today.'         => 'Read <#product:203> today.',
		'Read &amp;lt;#product:203&amp;gt; today.' => 'Read <#product:203> today.',
		'Read &lt;#product:203> today.'            => 'Read <#product:203> today.',
		'Read #product:203.'                       => 'Read <#product:203>.',
		'The mug (#product:203, 5 left)'           => 'The mug (<#product:203>, 5 left)',
		'The mug (#product:203) is out.'           => 'The mug (<#product:203>) is out.',
		"#product_group:4'e bakıldı"               => "<#product_group:4>'e bakıldı",
		'Ask @user:7 about it.'                    => 'Ask <@user:7> about it.',
	) as $text => $expected) {
		pg_assert_same($expected, workspace_loose_tags_test_read($text), $text);
	}

	pg_assert_same('pg-test Aile Bileti (<#product:205>)', ws_loose_tags_read('pg-test Aile Bileti (#product:205)'), 'nobody is asked for a name');
}

function test_workspace_loose_tags_go_beside_their_name()
{
	pg_assert_same('pg-test Yetişkin Bileti ve pg-test Aile Bileti hazır.', workspace_loose_tags_test_read('pg-test Yetişkin Bileti (#product:204) ve pg-test Aile Bileti (#product:205) hazır.'));

	foreach (array(
		'&lt;#product:203&gt; "pg-test Kırmızı kupa" bitti.'   => '"pg-test Kırmızı kupa" bitti.',
		'Read #product:203 pg-test Kırmızı kupa.'              => 'Read pg-test Kırmızı kupa.',
		'**pg-test Aile Bileti** (&lt;#product:205&gt;), five' => '**pg-test Aile Bileti**, five',
		"pg-test Aile Bileti'ni [#product:205] okudum."        => "pg-test Aile Bileti'ni okudum.",
		"- pg-test Aile Bileti #product:205\n- next"           => "- pg-test Aile Bileti\n- next",
		'my-pg-test Aile Biletix (#product:205)'               => 'my-pg-test Aile Biletix (<#product:205>)',
		'pg-test Aile Bileti (#product:204)'                   => 'pg-test Aile Bileti (<#product:204>)',
		'Test Person (@user:7) knows.'                         => 'Test Person knows.',
	) as $text => $expected) {
		pg_assert_same($expected, workspace_loose_tags_test_read($text), $text);
	}

	$right = 'pg-test Aile Bileti (<#product:205>) is on sale.';
	pg_assert_same($right, workspace_loose_tags_test_read($right), 'a tag written right stays a link in an answer');
	pg_assert_same('pg-test Aile Bileti is on sale.', workspace_loose_tags_test_read($right, true), 'and goes where it would read as the name again');
}

function test_workspace_loose_tags_leave_everything_else()
{
	foreach (array(
		'The colour #fff000 and #sale, #product, #5.',
		'&lt;b&gt;bold&lt;/b&gt; and a &lt;div id="x"&gt; tag',
		'https://example.com/list#product:5 and https://example.com/?a=#product:5',
		'/shop#product:5 or page.html#product:5',
		'[the mug](#product:5)',
		'`#product:5` and `&lt;#product:5&gt;`',
		"```\n(#product:5)\n```",
		'#nothing:5, &lt;#nothing:5&gt;, #product:, #product:x, #product:5x, #product:5.5',
		'mail@product:5 x@user:7',
		'@product:5 and #user:7',
		'#product:0',
		'<#product:203>',
	) as $text) {
		pg_assert_same($text, workspace_loose_tags_test_read($text), $text);
	}
}

// Every answer passes it, with the asker's names.
function test_workspace_loose_tags_stand_on_the_answers_path()
{
	pg_assert_contains('ws_loose_tags_read($text, ', pg_test_function_source('ws_answer_tags_said'));
	pg_assert_contains("empty(\$ref['known'])", pg_test_function_source('ws_loose_tag_labels'), 'a record they may not open has no name');
	pg_assert_same(array(), ws_loose_tag_names(0, array(array('sigil' => '#', 'type' => 'product', 'id' => 5))), 'nobody is asked');
	pg_assert_same('Read <#product:5>.', ws_answer_tags_said('Read &lt;#product:5&gt;.'));
}
