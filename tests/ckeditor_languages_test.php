<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The rich text editor speaks every language the panel offers (#17667): a
 * language file for each code of the panel's catalogue, named in the bundle
 * and in the build config, complete, and with no English text left in it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A CKEditor language file as "a.b.c" => text, or null when it cannot be read.
function ckeditor_languages_test_read($language)
{
	$js = (string) @file_get_contents(PG_FUNCTIONS_DIR . '/assets/lib/ckeditor_4_20/lang/' . $language . '.js');
	$marker = "CKEDITOR.lang['" . $language . "']=";
	$start = strpos($js, $marker);
	$texts = ($start === false) ? null : json_decode(rtrim(rtrim(substr($js, $start + strlen($marker))), ';'), true);

	if (!is_array($texts)) {
		return null;
	}

	$flat = array();
	$walk = function ($node, $prefix) use (&$walk, &$flat) {
		foreach ($node as $key => $value) {
			if (is_array($value)) {
				$walk($value, $prefix . $key . '.');
			} else {
				$flat[$prefix . $key] = (string) $value;
			}
		}
	};
	$walk($texts, '');

	return $flat;
}

// The codes a list of the form {de:1,"pt-br":1} or {'de' : 1} names.
function ckeditor_languages_test_codes($list)
{
	preg_match_all('/([a-z][a-z-]*)[\'"]?\s*:\s*1/', $list, $found);

	return $found[1];
}

function test_ckeditor_speaks_every_panel_language()
{
	$base = PG_FUNCTIONS_DIR . '/assets/lib/ckeditor_4_20/';
	$shipped = array_map(function ($file) {
		return basename($file, '.js');
	}, glob($base . 'lang/*.js'));

	pg_assert_same(array(), array_values(array_diff(array_keys(pg_software_language_catalog()), $shipped)), 'panel languages without an editor file');

	// The bundle asks only for a language it names; the build config is
	// what the next build ships.
	preg_match('/languages\s*:\s*\{([^}]*)\}/', (string) file_get_contents($base . 'build-config.js'), $config);
	pg_assert_same($shipped, ckeditor_languages_test_codes($config[1]), 'build-config.js');

	$bundle = (string) file_get_contents($base . 'ckeditor.js');
	pg_assert_true(preg_match('/CKEDITOR\.lang\.languages=\{([^}]*)\}|\.languages=\{([^}]*)\}/', $bundle, $named) === 1, 'the bundle names its languages');
	pg_assert_same($shipped, ckeditor_languages_test_codes(end($named)), 'ckeditor.js');

	foreach ($shipped as $language) {
		foreach (array('a11yhelp', 'specialchar') as $plugin) {
			pg_assert_true(is_file($base . 'plugins/' . $plugin . '/dialogs/lang/' . $language . '.js'), $plugin . ' in ' . $language);
		}
	}
}

function test_ckeditor_languages_are_complete_and_translated()
{
	$en = ckeditor_languages_test_read('en');

	// Texts a language writes as English does.
	$same = array(
		'de' => array('common.name', 'common.styles', 'fakeobjects.iframe', 'format.label', 'format.tag_div', 'format.tag_p', 'iframe.toolbar', 'image.linkTab', 'link.name', 'link.styles', 'link.title', 'liststyle.start', 'toolbar.toolbarGroups.links'),
		'es' => array('common.generalTab', 'fakeobjects.iframe', 'format.tag_div', 'format.tag_p', 'iframe.toolbar', 'liststyle.decimal'),
		'fr' => array('common.cssStyle', 'common.image', 'common.options', 'common.styles', 'format.label', 'format.tag_p', 'link.styles', 'link.toEmail', 'liststyle.type', 'sourcearea.toolbar', 'sourcedialog.title', 'sourcedialog.toolbar', 'stylescombo.label', 'table.widthPx', 'toolbar.toolbarGroups.document', 'toolbar.toolbarGroups.styles'),
	);

	foreach ($same as $language => $allowed) {
		$texts = ckeditor_languages_test_read($language);

		pg_assert_true(is_array($texts), $language . '.js reads as one object');
		pg_assert_same(array(), array_keys(array_diff_key($en, $texts)), $language . ': missing texts');

		$left = array();
		$broken = array();

		foreach ($en as $key => $text) {
			$own = isset($texts[$key]) ? $texts[$key] : '';

			// A colour's name and a unit may be the same word; URL and the
			// keys of the keyboard are in every language.
			if (($own === $text) && (preg_match('/[a-z]{3}/i', $text) === 1) && ($text !== 'URL') && !in_array($key, $allowed, true) && !preg_match('/^(colorbutton\.colors|common\.keyboard)\./', $key)) {
				$left[] = $key;
			}

			// %1, {current} and ${formats} are filled in by the editor.
			preg_match_all('/%(?:1|2|current|latest|link)|\$?\{\w+\}/', $text, $wanted);
			preg_match_all('/%(?:1|2|current|latest|link)|\$?\{\w+\}/', $own, $found);
			sort($wanted[0]);
			sort($found[0]);

			if ($wanted[0] !== $found[0]) {
				$broken[] = $key;
			}
		}

		pg_assert_same(array(), $left, 'English texts left in ' . $language . '.js');
		pg_assert_same(array(), $broken, $language . ': placeholders');
		pg_assert_true($texts['colorbutton.colors.2ECC71'] !== 'Emerald', $language . ': the palette is translated');

		foreach (array('Qik', 'Hulu', 'Viddler', 'MyOpera') as $closed) {
			pg_assert_false(strpos($texts['oembed.pasteUrl'], $closed) !== false, $language . ': ' . $closed . ' is not offered');
		}
	}
}
