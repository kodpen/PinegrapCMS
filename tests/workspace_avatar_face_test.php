<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source tests for the faces the Workspace scripts draw with avatar(): a
 * screen adds its own class beside Bootstrap's .avatar and never writes
 * className over it, since .avatar is what holds a photo to the face's size
 * (.avatar > .avatar-img). Without it a person's photo was drawn at its own
 * size, a 1080 px picture covering the messages under a check-in answer.
 * And a face or a channel's sign beside a long name keeps its box: the name
 * is cut, the circle is never squeezed into an oval.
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

// Each place in a workspace script where a face made by avatar() has its
// className written over: "file: variable". Pure.
function workspace_avatar_face_test_overwrites($file, $source)
{
	$found = array();

	preg_match_all('/\bvar\s+([A-Za-z_$][\w$]*)\s*=\s*(?:[A-Za-z_$][\w$]*\.)?avatar\(/', $source, $faces);

	foreach (array_unique($faces[1]) as $name) {
		if (preg_match('/(?<![\w$.])' . preg_quote($name, '/') . '\.className\s*=(?!=)/', $source)) {
			$found[] = $file . ': ' . $name;
		}
	}

	return $found;
}

function test_workspace_avatar_face_finder_reads_an_overwrite()
{
	pg_assert_same(array('x.js: face'), workspace_avatar_face_test_overwrites('x.js', "var face = h.avatar(answer);\nface.className = 'ws-checkin-face';"), 'a className written over is found');
	pg_assert_same(array(), workspace_avatar_face_test_overwrites('x.js', "var face = h.avatar(answer);\nface.classList.add('ws-checkin-face');"), 'a class added beside is fine');
	pg_assert_same(array(), workspace_avatar_face_test_overwrites('x.js', "var face = avatar(a);\nif (face.className === 'avatar') {}"), 'a comparison is no write');
}

function test_workspace_avatar_faces_keep_the_avatar_class()
{
	$files = glob(PG_FUNCTIONS_DIR . '/assets/js/workspace*.js');
	$found = array();

	pg_assert_true(count($files) > 5, 'the workspace scripts are found');

	foreach ($files as $path) {
		if (substr($path, -7) === '.min.js') {
			continue;
		}

		$found = array_merge($found, workspace_avatar_face_test_overwrites(basename($path), (string) pg_test_read_source($path)));
	}

	pg_assert_same(array(), $found, 'no avatar() face loses .avatar to a className write');
}

function test_workspace_checkin_face_sized_by_the_avatar_variable()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_true((bool) preg_match('/\.ws-checkin-face \{[^}]*--bs-avatar-size:/', $css), 'the check-in answer face is sized through --bs-avatar-size');
}

// The declarations of the one block whose selector is exactly $selector.
function workspace_avatar_face_test_block($css, $selector)
{
	return preg_match('/\n' . preg_quote($selector, '/') . ' \{([^}]*)\}/', $css, $match) ? $match[1] : '';
}

// A width alone does not hold in a flex row: beside a long name an item
// shrinks to its letters (12 of 32 px in a direct message's head on a phone).
function test_workspace_signs_keep_their_box_beside_a_long_name()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_contains('flex: none;', workspace_avatar_face_test_block($css, '.avatar'), 'every face of the panel keeps its width');
	pg_assert_contains('flex: none;', workspace_avatar_face_test_block($css, '.ws-head-icon'), 'and the sign of a channel in its head');

	// No later rule lets a face shrink again.
	preg_match_all('/([^{}]*(?:\.avatar(?![\w-])|\.ws-head-icon)[^{},]*)\{([^{}]*)\}/', (string) preg_replace('/\/\*.*?\*\//s', '', $css), $rules, PREG_SET_ORDER);
	pg_assert_true(count($rules) > 20, 'the rules of the faces are found');

	foreach ($rules as $rule) {
		pg_assert_same(0, preg_match('/(?:^|[\s;])flex(?:-shrink)?:\s*+(?!none|0(?:;|\s+0\s))/', $rule[2]), trim($rule[1]) . ' does not let a face shrink');
	}

	// What gives way instead is the name, cut with an ellipsis.
	foreach (array('.ws-head-name', '.ws-thread-source-line > b') as $name) {
		$block = workspace_avatar_face_test_block($css, $name);

		pg_assert_contains('min-width: 0;', $block, $name);
		pg_assert_contains('text-overflow: ellipsis;', $block, $name);
	}
}
