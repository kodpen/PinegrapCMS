<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A picture replaced from the Artifact Canvas loses the version (?v=) a
 * region's stored content holds in its address
 * (pg_image_editor_without_version() in includes/fn/image_editor.php), so
 * the output adds a fresh one and nobody keeps seeing the old picture.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_replaced_picture_version_taken_out()
{
	// array(file name, stored content, content after the replace, what it is)
	$cases = array(
		array('a.jpg', '<p>x</p><img alt="$5" src="{path}a.jpg?v=1766390400" width="3" />', '<p>x</p><img alt="$5" src="{path}a.jpg" width="3" />', 'the picture'),
		array('a.jpg', "<img src='/a.jpg?v=1766390400'>", "<img src='/a.jpg'>", 'a root address in single quotes'),
		array('a.jpg', '<img src="/site/a.jpg?v=1766390400">', '<img src="/site/a.jpg">', 'under the install path'),
		array('a.jpg', '<img src="a.jpg?v=1766390400">', '<img src="a.jpg">', 'the bare name'),
		array('a.jpg', '<a href="{path}a.jpg?v=1766390400#x"><img src="{path}a.jpg?v=1766390401"></a>', '<a href="{path}a.jpg#x"><img src="{path}a.jpg"></a>', 'its link, the fragment kept'),
		array('my ışık.jpg', '<img src="{path}my%20%C4%B1%C5%9F%C4%B1k.jpg?v=1766390400"><img src="{path}my ışık.jpg?v=1766390400">', '<img src="{path}my%20%C4%B1%C5%9F%C4%B1k.jpg"><img src="{path}my ışık.jpg">', 'encoded and as written'),
		array('a&b.jpg', '<img src="{path}a&amp;b.jpg?v=1766390400"><img src="{path}a%26b.jpg?v=1766390400">', '<img src="{path}a&amp;b.jpg"><img src="{path}a%26b.jpg">', 'an ampersand in the name'),
		array('a.jpg', '<img src="/a.jpg?v=1766390400" srcset="/a.jpg?w=480&amp;v=1766390400 480w, /a.jpg?w=960&amp;f=webp&amp;v=1766390400 960w, /b.jpg?v=1766390400 1x, /a.jpg?v=1766390400 1200w">', '<img src="/a.jpg" srcset="/a.jpg?w=480 480w, /a.jpg?w=960&amp;f=webp 960w, /b.jpg?v=1766390400 1x, /a.jpg 1200w">', 'a srcset'),
	);

	foreach ($cases as $case) {
		pg_assert_same($case[2], pg_image_editor_without_version($case[1], $case[0], '/site/'), $case[3]);
	}
}

function test_replaced_picture_version_nothing_else_changed()
{
	foreach (array(
		'<img src="{path}b.jpg?v=1766390400">'                       => 'another picture',
		'<img src="{path}xa.jpg?v=1766390400">'                      => 'a name that ends the same',
		'<img src="{path}axjpg?v=1766390400">'                       => 'the dot is a dot',
		'<img src="{path}sub/a.jpg?v=1766390400">'                   => 'a file of another folder',
		'<img src="https://images.example.org/a.jpg?v=1766390400">'  => 'another host',
		'<img src="//images.example.org/a.jpg?v=1766390400">'        => 'another host with no scheme',
		'<img src="{path}a.jpg?v=2">'                                => 'a version written by hand',
		'<img src="{path}a.jpg?w=300&amp;v=1766390400">'             => 'its own parameters',
		'<img src="{path}a.jpg?v=1766390400&amp;x=1">'               => 'more after the version',
		'<p> src="/a.jpg?v=1766390400" </p>'                         => 'text, not an attribute',
		'<img alt=\' src="/a.jpg?v=1766390400"\' src="{path}b.jpg">' => 'the text of another attribute',
		'<img data-src="/a.jpg?v=1766390400">'                       => 'another attribute',
		''                                                           => 'nothing stored',
	) as $content => $what) {
		pg_assert_same($content, pg_image_editor_without_version($content, 'a.jpg', '/'), $what);
	}

	pg_assert_same('<img src="/a.jpg?v=1766390400">', pg_image_editor_without_version('<img src="/a.jpg?v=1766390400">', '', '/'), 'no file name');
}

// A picture pasted into the content as data does not stop the rewrite.
function test_replaced_picture_version_beside_a_large_picture()
{
	$large = '<img src="data:image/png;base64,' . str_repeat('QUJD', 500000) . '">';

	pg_assert_true(pg_image_editor_without_version($large . '<img src="/a.jpg?v=1766390400">', 'a.jpg', '/') === $large . '<img src="/a.jpg">', 'rewritten');
}

// Every save over a file ends in pg_image_editor_record().
function test_replaced_picture_version_runs_on_a_replace()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/image_editor.php'));

	pg_assert_same(1, preg_match('/\nfunction pg_image_editor_record\(.*?if \(\$mode === \'replace\'\) \{(.*?)\n    \} else \{/s', $source, $match), 'the replace part');
	pg_assert_contains('pg_image_editor_versions_drop($name);', isset($match[1]) ? $match[1] : '', 'the stored versions are dropped');
}
