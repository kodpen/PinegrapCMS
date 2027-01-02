<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule of design proposals (includes/designer_ai.php): markup
 * that comes in with one is never run as code, and what a designer wrote on
 * the page stays as it is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_place.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/component_overrides.php');

function proposal_markup_tree($children = array())
{
	return pg_design_ai_tree(array('type' => 'root', '_id' => 'sd_1', 'props' => array(), 'children' => array_merge(array(
		array('type' => 'content', '_id' => 'sd_2', 'props' => array('contentType' => 'paragraph', 'text' => 'Hello world', 'cssClass' => ''), 'children' => array()),
		array('type' => 'semantic', '_id' => 'sd_3', 'props' => array('tag' => 'div', 'text' => 'Plain', 'cssClass' => ''), 'children' => array()),
	), $children)));
}

// The page a list of operations gives, drawn.
function proposal_markup_drawn($ops, $children = array())
{
	$result = pg_design_ai_apply_ops(proposal_markup_tree($children), $ops);
	pg_assert_same('', $result['error'], 'the proposal applies');

	return generate_style_code_from_tree($result['tree'], 'x', '');
}

// What the page render acts on, in the body of a drawn page.
function proposal_markup_acts($html)
{
	$at = stripos($html, '<body');
	preg_match_all('~<\?|<!--/?pg-[a-z-]+|<menu\s*>|<(?:pregion|system|cregion|dregion|menu_sequence|login|ad|cart|tcloud|mobile_switch|pdf|if|else|stylesheet|rss)(?=[\s>])~i', substr($html, (int) $at), $found);

	return $found[0];
}

function proposal_markup_samples()
{
	return array(
		'php'         => '<?php echo "WO" . "RD"; ?>',
		'short php'   => '<?= "WO" . "RD" ?>',
		'php marker'  => '<!--pg-custom-php:' . base64_encode('echo "WO" . "RD";') . '-->',
		'upper case'  => '<!--PG-Custom-PHP:' . base64_encode('echo "WO" . "RD";') . '-->',
		'white space' => "<!--pg-custom-php:\n " . base64_encode('echo "WO" . "RD";') . " \n-->",
		'nested'      => '<b><i><!--pg-custom-php:' . base64_encode('echo "WO" . "RD";') . '--></i></b>',
		'upper php'   => '<?PHP echo "WO" . "RD"; ?>',
		'upper tag'   => '<SYSTEM >name</SYSTEM>',
		'widget'      => '<!--pg-system-widget:1-->',
		'component'   => '<!--pg-shared-ref:1-->',
		'condition'   => '<!--pg-pf:x-->',
		'comments'    => '<!--pg-comments-block-->',
		'dynamic'     => '<dregion "x">name</dregion>',
		'common'      => '<cregion>name</cregion>',
		'page'        => '<pregion></pregion>',
		'system'      => '<system>name</system>',
		'menu'        => '<menu>name</menu>',
		'if'          => '<if view-access folder-id="1">a</if>',
		'split php'   => '<<if></if>?php echo "WO" . "RD"; ?>',
		'split mark'  => '<!--<if></if>pg-system-widget:1-->',
		'tag in php'  => '<? <system></system> ?>',
	);
}

function test_proposal_markup_is_never_code()
{
	$elements = array(
		'video'   => '<video title="%s"></video>',
		'audio'   => '<audio title="%s"></audio>',
		'canvas'  => '<canvas title="%s">x</canvas>',
		'map'     => '<map name="m"><area alt="%s"></map>',
		'math'    => '<math title="%s"><mi>x</mi></math>',
		'source'  => '<video><source src="/a.mp4" title="%s"></video>',
		'inside'  => '<video>%s</video>',
		'svg'     => '<svg viewBox="0 0 1 1"><title>%s</title><path d="M0 0" aria-label="%s"/></svg>',
		'svg css' => '<svg viewBox="0 0 1 1"><style>%s</style></svg>',
		'p'       => '<p title="%s">%s <b title="%s">x</b></p>',
		'heading' => '<h2>%s</h2>',
		'link'    => '<a href="/a?%s" title="%s">%s</a>',
		'image'   => '<img src="/a.jpg?%s" alt="%s" data-x="%s">',
		'div'     => '<div class="%s" id="%s" style="%s" data-x="%s">%s<p>y</p></div>',
		'icon'    => '<i class="bi bi-star" title="%s"></i>',
		'text'    => '<textarea placeholder="%s">%s</textarea>',
	);

	foreach (proposal_markup_samples() as $what => $code) {
		foreach (array('escaped' => htmlspecialchars($code, ENT_QUOTES, 'UTF-8'), 'bare' => $code) as $way => $written) {
			foreach ($elements as $element => $html) {
				$html = str_replace('%s', $written, $html);
				$label = $what . ', ' . $way . ', ' . $element;
				pg_assert_same(array(), proposal_markup_acts(proposal_markup_drawn(array(
					array('op' => 'insert', 'parent' => 'sd_1', 'html' => '<p>first</p>' . $html),
				))), 'insert: ' . $label);
				pg_assert_same(array(), proposal_markup_acts(proposal_markup_drawn(array(
					array('op' => 'replace', 'node' => 'sd_3', 'html' => '<section data-pg="sd_3"><p>first</p>' . $html . '</section>'),
				))), 'replace: ' . $label);
			}
		}
	}
}

function test_proposal_markup_in_a_changed_element_is_never_code()
{
	foreach (proposal_markup_samples() as $what => $code) {
		foreach (array($code, htmlspecialchars($code, ENT_QUOTES, 'UTF-8')) as $written) {
			$sets = array(
				array('op' => 'update', 'node' => 'sd_2', 'text' => 'a ' . $written . ' b'),
				array('op' => 'update', 'node' => 'sd_3', 'text' => 'a ' . $written . ' b'),
				array('op' => 'update', 'node' => 'sd_2', 'attrs' => array('title' => $written, 'data-x' => $written), 'name' => $written),
				array('op' => 'update', 'node' => 'sd_3', 'classes' => $written, 'attrs' => array('id' => $written)),
				array('op' => 'replace_text', 'find' => 'world', 'replace' => $written),
				array('op' => 'replace_text', 'find' => 'Plain', 'replace' => $written),
				array('op' => 'css_add', 'css' => '.a::after { content: "' . $written . '"; }'),
				array('op' => 'page', 'html' => '<body class="a"><p data-pg="sd_2" title="' . htmlspecialchars($written, ENT_QUOTES, 'UTF-8') . '">' . $written . '</p></body>'),
			);

			foreach ($sets as $op) {
				pg_assert_same(array(), proposal_markup_acts(proposal_markup_drawn(array($op))), $op['op'] . ' ' . ($op['node'] ?? '') . ': ' . $what);
			}
		}
	}
}

function test_proposal_element_named_as_a_region_is_no_region()
{
	foreach (array('system', 'cregion', 'dregion', 'login', 'ad', 'pdf', 'cart', 'menu', 'tcloud', 'pregion', 'if', 'stylesheet') as $tag) {
		foreach (array('<' . $tag . '><b data-pg="sd_2">x</b></' . $tag . '>', '<' . $tag . '>name</' . $tag . '>', '<div><' . $tag . '></' . $tag . '><p>x</p></div>') as $html) {
			pg_assert_same(array(), proposal_markup_acts(proposal_markup_drawn(array(array('op' => 'page', 'html' => $html)))), $html);
		}

		pg_assert_same(array(), proposal_markup_acts(proposal_markup_drawn(array(
			array('op' => 'replace', 'node' => 'sd_3', 'html' => '<' . $tag . ' data-pg="sd_3">name</' . $tag . '>'),
		))), $tag . ' in place of a stored element');
	}

	$told = pg_design_ai_apply_ops(proposal_markup_tree(), array(array('op' => 'page', 'html' => '<system>name</system>')));
	pg_assert_true(in_array('code', $told['dropped'], true), 'the proposal says so');
	pg_assert_true(strpos(proposal_markup_drawn(array(array('op' => 'page', 'html' => '<system>name</system>'))), '>name</bdi>') !== false, 'the words are seen');
}

function test_proposal_ordinary_markup_is_as_written()
{
	$video = '<video src="/a.mp4" controls poster="/a.jpg" title="Is 1 < 2 & so?"><source src="/a.webm" type="video/webm">Words</video>';
	$html = proposal_markup_drawn(array(array('op' => 'insert', 'parent' => 'sd_1', 'html' => $video . '<menu class="list"><li>One</li></menu>')));

	pg_assert_true((strpos($html, 'src="/a.mp4"') !== false) && (strpos($html, '<source src="/a.webm" type="video/webm">') !== false), 'the video');
	pg_assert_true((bool) preg_match('~title="Is 1 (?:<|&lt;) 2 &amp; so\?"~', $html), 'its title');
	pg_assert_true(strpos($html, '<menu class="list">') !== false, 'a list');
}

function test_proposal_leaves_the_designers_own_code()
{
	$own = array(
		array('type' => 'content', '_id' => 'sd_8', 'props' => array('contentType' => 'custom_php', 'code' => 'echo 1;'), 'children' => array()),
		array('type' => 'content', '_id' => 'sd_9', 'props' => array('contentType' => 'custom_html', 'html' => '<i><?php echo 2; ?></i><cregion>x</cregion><!--pg-shared-ref:5-->'), 'children' => array()),
		array('type' => 'content', '_id' => 'sd_10', 'props' => array('contentType' => 'paragraph', 'text' => 'Year <?php echo $a->year . " old"; ?> here', 'cssClass' => ''), 'children' => array()),
	);
	$ops = array(
		array('op' => 'update', 'node' => 'sd_2', 'text' => 'New'),
		array('op' => 'move', 'node' => 'sd_9', 'before' => 'sd_2'),
		array('op' => 'update', 'node' => 'sd_10', 'classes' => 'lead'),
		array('op' => 'replace_text', 'node' => 'sd_10', 'find' => 'here', 'replace' => 'there'),
	);
	$tree = pg_design_ai_apply_ops(proposal_markup_tree($own), $ops)['tree'];

	pg_assert_same($own[0]['props'], pg_design_ai_node($tree, 'sd_8')['props'], 'a Custom PHP element');
	pg_assert_same($own[1]['props'], pg_design_ai_node($tree, 'sd_9')['props'], 'a Custom HTML element');
	pg_assert_same('Year <?php echo $a->year . " old"; ?> there', pg_design_ai_node($tree, 'sd_10')['props']['text'], 'the words around the code');

	$tree = pg_design_ai_apply_ops(proposal_markup_tree($own), array(array('op' => 'replace_text', 'node' => 'sd_10', 'find' => 'old', 'replace' => 'new')))['tree'];
	pg_assert_same($own[2]['props']['text'], pg_design_ai_node($tree, 'sd_10')['props']['text'], 'the code itself is not written by a proposal');
}

function test_proposal_value_of_a_component_is_never_code()
{
	$component = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'content', '_id' => 'sd_5', 'props' => array('contentType' => 'heading', 'text' => 'A', '_open' => array(array('id' => 'of_abcd1234', 'kind' => 'text', 'label' => 'Title'))), 'children' => array()),
	));

	foreach (proposal_markup_samples() as $what => $code) {
		$out = pg_design_ai_place_fields($component, array('Title' => 'a ' . $code . ' <b>b</b>'));
		pg_assert_same('', $out['error'], $what);
		pg_assert_same(array(), proposal_markup_acts(implode('', $out['values'])), $what);
		pg_assert_same('<b>b</b>', substr(implode('', $out['values']), -8), $what . ': the rest is as written');
	}
}
