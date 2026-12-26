<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for where a changed value of a page's own CSS is written
 * (includes/fn/designer_ai_css.php): only what differs is written, a rule
 * that cannot win on the same element in the same state moves nothing, and
 * a value never goes behind the @media rule of its own selector.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_css.php');

// What stands, what is sent, what stands then, and the rules said to be
// written elsewhere.
function _designer_ai_css_cascade_cases()
{
	$phone = "\n@media (max-width:600px){.k{padding:.75rem}}";

	return array(
		'the whole rule sent again, a :hover behind it' => array(
			".k{padding:1.5rem;border-radius:12px;box-shadow:0 0 1px #000}\n.k:hover{box-shadow:0 0 9px #000}" . $phone,
			'.k{padding:1.5rem;border-radius:24px;box-shadow:0 0 1px #000}',
			".k{padding:1.5rem;box-shadow:0 0 1px #000;border-radius:24px}\n.k:hover{box-shadow:0 0 9px #000}" . $phone, array()),
		'the value :hover sets' => array(
			".k{color:red}\n.k:hover{color:blue}", '.k{color:green}', ".k{color:green}\n.k:hover{color:blue}", array()),
		':focus-visible' => array(
			".k:hover{color:red}\n.k:focus-visible{color:blue}", '.k:hover{color:green}', ".k:hover{color:green}\n.k:focus-visible{color:blue}", array()),
		'a pseudo-element is another box' => array(
			".k p{color:red}\n.k::before{color:blue}", '.k p{color:green}', ".k p{color:green}\n.k::before{color:blue}", array()),
		'a more specific rule wins from anywhere' => array(
			".k{color:red}\n.k.wide{color:blue}", '.k{color:green}', ".k{color:green}\n.k.wide{color:blue}", array()),
		'a less specific one never' => array(
			".x .k{color:red}\n.k{color:blue}", '.x .k{color:green}', ".x .k{color:green}\n.k{color:blue}", array()),
		'a second class of the same weight' => array(
			".k{margin:0;color:red}\n.b{color:blue}", '.k{margin:0;color:green}', ".k{margin:0;}\n.b{color:blue}\n.k{color:green}", array('.k')),
		'a variant of the class is left to win' => array(
			".card{color:red}\n.card-dark{color:blue}\n.card__title{color:#111}", '.card{color:green}', ".card{color:green}\n.card-dark{color:blue}\n.card__title{color:#111}", array()),
		'another tag is another element' => array(
			"h1{color:red}\np{color:blue}", 'h1{color:green}', "h1{color:green}\np{color:blue}", array()),
		'outweighed, in front of its own @media' => array(
			".k{padding:1.5rem;color:red}\n.b{padding:1rem}" . $phone, '.k{padding:2rem;color:red}',
			".k{color:red}\n.b{padding:1rem}\n.k{padding:2rem;}" . $phone, array('.k')),
		'what outweighs it stands behind its @media: not moved' => array(
			".k{padding:1.5rem}" . $phone . "\n.b{padding:1rem}", '.k{padding:2rem}', ".k{padding:2rem}" . $phone . "\n.b{padding:1rem}", array()),
		'no plain rule yet, only one in @media' => array(
			".a{color:red}" . $phone, '.k{padding:2rem;color:blue}', ".a{color:red}\n.k{padding:2rem;color:blue}" . $phone, array()),
		'the @media first in the CSS' => array(
			'@media (max-width:600px){.k{padding:.75rem}}', '.k{padding:2rem}', ".k{padding:2rem}\n@media (max-width:600px){.k{padding:.75rem}}", array()),
		'a comment stays with its @media' => array(
			".a{color:red}\n/* phone */\n@media (max-width:600px){.k{padding:0}}", '.k{padding:2rem}', ".a{color:red}\n.k{padding:2rem}\n/* phone */\n@media (max-width:600px){.k{padding:0}}", array()),
		'@supports and @container alike' => array(
			".b{color:red}\n@supports (color:lch(0 0 0)){.k{color:lch(1 1 1)}}\n@container (min-width:1px){.k{margin:0}}", '.k{color:red;margin:1px}',
			".b{color:red}\n.k{color:red;margin:1px}\n@supports (color:lch(0 0 0)){.k{color:lch(1 1 1)}}\n@container (min-width:1px){.k{margin:0}}", array()),
		'two @media: the one asked for' => array(
			".k{padding:3rem}\n@media (max-width:900px){.k{padding:2rem}}" . $phone, '@media (max-width:900px){.k{padding:1rem}}',
			".k{padding:3rem}\n@media (max-width:900px){.k{padding:1rem}}" . $phone, array()),
		'two @media, the whole CSS sent again' => array(
			".k{padding:3rem}\n@media (max-width:900px){.k{padding:2rem}}" . $phone, ".k{padding:3rem}\n@media (max-width:900px){.k{padding:2rem}}\n@media (max-width:600px){.k{padding:.5rem}}",
			".k{padding:3rem}\n@media (max-width:900px){.k{padding:2rem}}\n@media (max-width:600px){.k{padding:.5rem}}", array()),
		'an @media rule a plain one of the selector covers' => array(
			"@media (max-width:600px){.k{padding:.75rem;color:red}}\n.k{padding:1.5rem}", '@media (max-width:600px){.k{padding:.5rem;color:red}}',
			"@media (max-width:600px){.k{color:red}}\n.k{padding:1.5rem}\n@media (max-width:600px){.k{padding:.5rem;}}", array('.k (@media (max-width: 600px))')),
		'!important wins from anywhere' => array(
			".k{color:red}\n.b{color:blue !important}", '.k{color:green}', ".k{color:green}\n.b{color:blue !important}", array()),
		'and is not outweighed by a plain value' => array(
			".k{color:red !important}\n.b{color:blue}", '.k{color:green!important}', ".k{color:green !important}\n.b{color:blue}", array()),
		'two !important' => array(
			".k{color:red !important}\n.b{color:blue !important}", '.k{color:green !important}', ".b{color:blue !important}\n.k{color:green !important}", array('.k')),
		'a longhand keeps standing behind its shorthand' => array(
			'.k{padding:1rem;padding-left:2rem;color:red}', '.k{padding:1rem;padding-left:2rem;color:blue}', '.k{padding:1rem;padding-left:2rem;color:blue}', array()),
		'and goes with it' => array(
			'.k{padding:1rem;padding-left:2rem}', '.k{padding:3rem;padding-left:2rem}', '.k{padding:3rem;padding-left:2rem}', array()),
		'a shorthand alone sets every side' => array(
			'.k{padding:1rem;padding-left:2rem}', '.k{padding:1rem}', '.k{padding-left:2rem;padding:1rem}', array()),
		'a longhand in @media holds its shorthand' => array(
			".b{padding:0}\n@media (max-width:600px){.k{padding-left:0}}", '.k{padding:2rem}', ".b{padding:0}\n.k{padding:2rem}\n@media (max-width:600px){.k{padding-left:0}}", array()),
		'border and border-radius are two things' => array(
			".k{border-radius:12px}\n.b{border:0}", '.k{border-radius:24px}', ".k{border-radius:24px}\n.b{border:0}", array()),
		'a rule split in two places' => array(
			".k{padding:1rem;margin:0}" . $phone . "\n.k{color:red}", '.k{padding:2rem;margin:0;color:blue}', ".k{margin:0;padding:2rem}" . $phone . "\n.k{color:blue}", array()),
		'a list of selectors' => array(
			".a, .k{color:red;margin:0}\n.k:hover{color:blue}", '.a,.k{color:green;margin:0}', ".a, .k{margin:0;color:green}\n.k:hover{color:blue}", array()),
		'one of a list: only what differs' => array(
			".a, .k{color:red;margin:0}", '.k{color:green;margin:0}', ".a, .k{color:red;margin:0}\n.k{color:green;}", array('.k')),
		'a list behind the @media covers it already' => array(
			ltrim($phone) . "\n.a, .k{padding:1rem}", '.k{padding:2rem}', ltrim($phone) . "\n.a, .k{padding:1rem}\n.k{padding:2rem}", array('.k')),
		'a selector the cascade is not read of' => array(
			".k{color:red}\n:is(.k, .b){color:blue}", '.k{color:green}', ".k{color:green}\n:is(.k, .b){color:blue}", array()),
		'a rule that holds rules' => array(
			".k{color:red;&:hover{color:blue}}" . $phone, '.k{padding:2rem}', ".k{color:red;&:hover{color:blue}}\n.k{padding:2rem}" . $phone, array('.k')),
		'an animation and a font stay' => array(
			"@font-face{font-family:A;src:url(a.woff2)}\n.k{color:red}\n@keyframes g{to{color:blue}}", '@font-face{font-family:A;src:url(a.woff2)} .k{color:green} @keyframes g{to{color:blue}}',
			"@font-face{font-family:A;src:url(a.woff2)}\n.k{color:green}\n@keyframes g{to{color:blue}}", array()),
		'@layer: order decides nothing' => array(
			"@layer a{.k{color:red}}\n.b{color:blue}", '@layer a{.k{color:green}}', "@layer a{.k{color:green}}\n.b{color:blue}", array()),
	);
}

function test_designer_ai_css_cascade_cases()
{
	foreach (_designer_ai_css_cascade_cases() as $name => $case) {
		$added = pg_design_ai_css_add($case[0], $case[1]);

		pg_assert_same($case[2], $added['css'], $name);
		pg_assert_same($case[3], $added['moved'] ?? null, $name . ': written elsewhere');
		pg_assert_same($case[2], pg_design_ai_css_add($added['css'], $case[1])['css'], $name . ', applied again');
	}
}

// A change, its way back and other changes on top leave one rule each.
function test_designer_ai_css_cascade_leaves_no_doubled_rule()
{
	$css = ".k{padding:1.5rem;color:red}\n.b{padding:1rem;color:#111}\n@media (max-width:600px){.k{padding:.75rem}}";
	$sizes = array();

	for ($i = 0; $i < 6; $i++) {
		$css = pg_design_ai_css_add($css, ($i % 2) ? '.k{padding:1.5rem;color:red}' : '.k{padding:2.5rem;color:tan}')['css'];
		$sizes[] = strlen($css);
	}

	pg_assert_same(1, count(array_unique($sizes)), implode(', ', $sizes) . "\n" . $css);
	pg_assert_same(".b{padding:1rem;color:#111}\n.k{padding:1.5rem;color:red}\n@media (max-width:600px){.k{padding:.75rem}}", $css);

	$nested = pg_design_ai_css_add('.a{color:red}', '.k{color:red;&:hover{ color:blue}}')['css'];
	pg_assert_same($nested, pg_design_ai_css_add($nested, ".k{color:red;&:hover{\n\tcolor:blue}}")['css'], 'a rule that holds rules, sent again');
}

function test_designer_ai_css_cascade_which_properties_meet()
{
	foreach (array('padding padding-left', 'border border-color', 'border-left border-color', 'border-left-color border-inline', 'border border-image', 'border-radius border-top-left-radius', 'font line-height',
		'inset top', 'inset-inline left', 'gap row-gap', 'grid-area grid-row-start', 'place-items align-items', 'flex flex-grow', 'width inline-size', 'background background-color',
		'-webkit-transform transform', 'all color', 'margin-inline-start margin-left') as $pair) {
		list($a, $b) = explode(' ', $pair);
		pg_assert_true(_pg_dai_css_meet($a, $b) && _pg_dai_css_meet($b, $a), $pair);
		pg_assert_true((_pg_dai_css_family($a) === _pg_dai_css_family($b)) || ($a === 'all'), $pair . ' are of one family');
	}

	foreach (array('border border-radius', 'padding-left padding-right', 'border-left-color border-left-width', 'border-top border-left-color', 'flex flex-direction', 'grid grid-area', 'width min-width', 'top left', '--a --b',
		'all --a', 'margin-block margin-left', 'margin-inline-start margin-inline-end', 'transform transform-origin', 'outline outline-offset', 'color color-scheme', 'padding margin') as $pair) {
		list($a, $b) = explode(' ', $pair);
		pg_assert_false(_pg_dai_css_meet($a, $b) || _pg_dai_css_meet($b, $a), $pair);
	}
}

// What a proposal keeps, tells the model and shows on its card.
function test_designer_ai_css_cascade_the_card_says_it()
{
	$tree = pg_design_ai_tree(array('type' => 'root', '_id' => 'sd_1', 'props' => array(), 'children' => array()));
	$first = pg_design_ai_apply_ops($tree, array(array('op' => 'css_add', 'css' => ".k{color:red}\n.b{color:blue}")));
	$ops = array(array('op' => 'css_add', 'css' => '.k{color:green}'), array('op' => 'css_add', 'css' => '.k{color:tan}'));
	$second = pg_design_ai_apply_ops($first['tree'], $ops);

	pg_assert_same(array(), $first['css_moved']);
	pg_assert_same(array('.k'), $second['css_moved'], $second['error']);
	pg_assert_contains('.k', $second['lines'][0]);

	$steps = pg_design_ai_css_steps(".k{color:red}\n.b{color:blue}", ".b{color:blue}\n.k{color:tan}", $second['css_moved']);
	$lines = pg_design_ai_css_present($steps);
	pg_assert_same(array('changed', 'moved'), array_column($lines, 'kind'));
	pg_assert_same(array('.k'), $lines[1]['rules']);

	pg_assert_same(array('changed'), array_column(pg_design_ai_css_present(pg_design_ai_css_steps('.k{color:red}', '.k{color:tan}')), 'kind'), 'nothing written elsewhere, nothing said');

	$ops[] = array('op' => 'css', 'css' => '.k{color:tan}', 'css_hash' => pg_design_ai_css_hash(".k{color:red}\n.b{color:blue}"));
	pg_assert_same(array(), pg_design_ai_apply_ops($first['tree'], $ops)['css_moved'], 'a whole replacement writes them where it says');
}
