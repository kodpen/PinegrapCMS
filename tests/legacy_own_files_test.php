<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the own files of a classic style (includes/fn/legacy_own_files.php):
 * the cache helper's calls resolved, the addresses kept by the move, and the
 * files a design would not load, named by the dry run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_region_import.php');

// A classic head loading three stylesheets and two scripts through the cache
// helper, each written another way.
function _lof_style($more = '')
{
	return '<html><head><title>Sample</title><stylesheet></stylesheet>' . "\n"
		. '<link rel="stylesheet" href="/<?=smart_cache(\'sample-grid.css\')?>">' . "\n"
		. '<link href="/<?php echo smart_cache("sample-look.css"); ?>" rel="stylesheet">' . "\n"
		. "<link rel='stylesheet' href='{path}<?= smart_cache( 'sample-late.css' ) ; ?>'>\n"
		. '<script src="/<?=smart_cache("sample-menu.js")?>"></script>' . "\n"
		. '<script src="<?php print(smart_cache(\'sample-start.js\')) ?>"></script>' . "\n"
		. $more . '</head><body><pregion></pregion></body></html>';
}

function _lof_contents($rows)
{
	return array_column($rows, 'content');
}

function test_lof_helper_calls_in_an_address_become_the_plain_file()
{
	$cases = array(
		'<link href="/<?=smart_cache(\'a.css\')?>">'                    => '<link href="/a.css">',
		'<link href="/<?php echo smart_cache("a.css"); ?>">'            => '<link href="/a.css">',
		'<link href=\'/<?= smart_cache( \'a.css\' ) ; ?>\'>'            => '<link href=\'/a.css\'>',
		"<link href = \"{path}<?PHP\n echo ( smart_cache('a.css') );\n?>\">" => '<link href = "{path}a.css">',
		'<script src=/<?=\smart_cache(\'a.js\')?>></script>'            => '<script src=/a.js></script>',
		'<img src="/<?=smart_cache(\'a b.png\')?>" alt="">'             => '<img src="/a b.png" alt="">',
	);
	foreach ($cases as $code => $want) pg_assert_same($want, pg_legacy_own_files_code($code), $code);
}

function test_lof_other_php_is_left_as_it_is()
{
	$same = array(
		'<link href="/<?=smart_cache($file)?>">',
		'<link href="/<?=smart_cache("$file.css")?>">',
		'<link href="/<?=smart_cache(\'a\' . \'.css\')?>">',
		'<link href="/<?=smart_cache(\'a.css\')?>&amp;x=1">',
		'<link href="/<?php if ($x) echo smart_cache(\'a.css\'); ?>">',
		'<link data-href="/<?=smart_cache(\'a.css\')?>">',
		'<style>body{background:url(/<?=smart_cache(\'a.png\')?>)}</style>',
		'<p><?=smart_cache(\'a.css\')?></p>',
		'<p>plain</p>',
		'',
	);
	foreach ($same as $code) pg_assert_same($code, pg_legacy_own_files_code($code), $code);
	// A part's kind can be asked for: an image keeps its call there.
	pg_assert_same('<img src="/<?=smart_cache(\'a.png\')?>"><script src="/a.js"></script>',
		pg_legacy_own_files_code('<img src="/<?=smart_cache(\'a.png\')?>"><script src="/<?=smart_cache(\'a.js\')?>"></script>', true));
}

function test_lof_addresses_the_design_can_print()
{
	$cases = array('/a.css' => '/a.css', '/pinegrap/pinegrap.min.css' => '/pinegrap/pinegrap.min.css', '{path}a.css' => '{path}a.css',
		'https://cdn.example.test/a.css' => 'https://cdn.example.test/a.css', '//cdn.example.test/a.css' => '//cdn.example.test/a.css',
		'a.css' => '{path}a.css', './a.css?x=1' => '{path}a.css?x=1', 'css/a.css' => '{path}css/a.css',
		'../a.css' => null, '?a' => null, '#a' => null, '' => null, '/<?=$x?>.css' => null, '{path}<?=$x?>' => null);
	foreach ($cases as $address => $want) pg_assert_same($want, pg_legacy_own_files_address($address), $address);
}

function test_lof_the_move_keeps_the_files_in_order()
{
	$f = pg_classic_style_frame(_lof_style('<link rel="stylesheet" href="/pinegrap/pinegrap.min.css">'));
	pg_assert_same(array('/sample-grid.css', '/sample-look.css', '{path}sample-late.css', '/pinegrap/pinegrap.min.css'), _lof_contents($f['css']));
	pg_assert_same(array('/sample-menu.js', '{path}sample-start.js'), _lof_contents($f['js']));
	pg_assert_same(array(), $f['warnings']);
}

function test_lof_a_file_only_php_prints_is_not_loaded_on_every_page()
{
	$f = pg_classic_style_frame(_lof_style('<?php if (false) { echo \'<script src="/sometimes.js"></script>\'; } ?>'));
	pg_assert_same(array('/sample-menu.js', '{path}sample-start.js'), _lof_contents($f['js']));
}

function test_lof_an_archive_import_still_leaves_such_addresses_out()
{
	$ctx = (object)array('user_id' => 0, 'files' => array(), 'folders' => array(), 'warnings' => array(), 'root_id' => 0, 'project' => 'p');
	$r = pg_designer_import_html('<head><link rel="stylesheet" href="/a.css"></head><body></body>', 'index.html', $ctx);
	pg_assert_same(array(), $r['css']);
	pg_assert_same(1, count($r['warnings']));
}

function test_lof_set_refs_and_the_php_mark()
{
	$refs = pg_ltd_style_refs(_lof_style(), '/', 'pinegrap');
	pg_assert_same(array('css' => array('/sample-grid.css', '/sample-look.css', '/sample-late.css'), 'js' => array('/sample-menu.js', '/sample-start.js')), $refs);
	pg_assert_same(false, pg_ltd_style_tags(_lof_style())['php']);
	pg_assert_same(true, pg_ltd_style_tags(_lof_style('<?=$x?>'))['php']);
	pg_assert_same(true, pg_legacy_style_css_after_theme(_lof_style()));
	// The closing mark of other PHP does not end the tag it stands in.
	$other = pg_ltd_style_refs('<link href="/<?=$t?>.css" rel="stylesheet"><script src="/<?=$t?>.js" defer></script>', '/', 'pinegrap');
	pg_assert_same(array('css' => array('/<?=$t?>.css'), 'js' => array('/<?=$t?>.js')), $other);
}

function test_lof_set_rows_of_one_file_written_two_ways_are_one()
{
	$row = function ($content) { return pg_di_asset_entry('external-css', 'x.css', $content, false); };
	$a = pg_ltd_set_assets(array(
		array('id' => 1, 'name' => 'a', 'pages' => array(1), 'css' => array($row('/x.css')), 'js' => array()),
		array('id' => 2, 'name' => 'b', 'pages' => array(2), 'css' => array($row('{path}x.css')), 'js' => array()),
	), '/', 'pinegrap');
	pg_assert_same(array('/x.css'), _lof_contents($a['css']));
}

// What the design of a style moved alone loads against its own code.
function _lof_lost($code)
{
	$f = pg_classic_style_frame($code);
	return pg_legacy_own_files_lost($code, array('css' => $f['css'], 'js' => $f['js']), '/', 'pinegrap');
}

function test_lof_nothing_is_lost_when_every_file_moves()
{
	$none = array('files' => array(), 'when' => array(), 'php' => array());
	pg_assert_same($none, _lof_lost(_lof_style()));
	// Left out on purpose, or loaded another way: not lost.
	pg_assert_same($none, _lof_lost(_lof_style('<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;700">'
		. '<!-- <link rel="stylesheet" href="../old.css"> -->'
		. '<link rel="preload" as="style" href="/late.css" onload="this.rel=\'stylesheet\'"><noscript><link rel="stylesheet" href="/late.css"></noscript>')));
}

function test_lof_every_other_form_is_named()
{
	$lost = _lof_lost(_lof_style('<link rel="stylesheet" href="/<?=$theme?>.css"><script src="<?php echo $cdn; ?>/a.js"></script>'
		. '<link rel="stylesheet" href="../up.css"><link rel="preload" as="style" href="/late.css" onload="this.rel=\'stylesheet\'">'));
	pg_assert_same(array('/<?=$theme?>.css', '../up.css', '/late.css', '<?php echo $cdn; ?>/a.js'), $lost['files']);
	pg_assert_same(array(), $lost['php'], 'the PHP stands in the named addresses');
	// A script held back for cookie consent runs on the classic page once agreed.
	pg_assert_same(array('/tracker.js'), _lof_lost(_lof_style('<script type="text/plain" src="/tracker.js"></script>'))['files']);
}

function test_lof_php_that_can_print_between_tags_is_named_by_its_text()
{
	$php = function ($more) { return _lof_lost(_lof_style($more))['php']; };
	pg_assert_same(array('<?php include("head.php"); ?>'), $php('<?php include("head.php"); ?>'));
	pg_assert_same(array('<?=$tags?>'), $php('<?=$tags?>'));
	// Its first line that says something, cut when long.
	pg_assert_same(array("echo '<link href=\"/x.css\" rel=\"stylesheet\">';"), $php("<?php\n  \$a = 1;\n  echo '<link href=\"/x.css\" rel=\"stylesheet\">';\n?>"));
	pg_assert_true(mb_strlen($php('<?php echo "' . str_repeat('a', 300) . '"; ?>')[0]) <= 121);
	// What only branches or sets a value, stands inside a tag, a script, a
	// style or a comment, or names an output in a text alone: no line.
	pg_assert_same(array(), $php('<?php $a = 1; ?><?php if ($a): ?><i></i><?php endif ?><?php $b = "echo"; // print it' . "\n" . '?>'
		. '<div class="<?=$a?>"></div><style>p{color:<?=$c?>}</style><!-- <?=$c?> -->'));
	pg_assert_same(true, pg_ltd_style_tags(_lof_style('<?php $a = 1; ?>'))['php'], 'it still needs a review');
}

function test_lof_a_tag_under_a_condition_is_told()
{
	$when = function ($more) { return _lof_lost(_lof_style($more))['when']; };
	pg_assert_same(array('/a.css'), $when('<?php if ($x) { ?><link rel="stylesheet" href="/a.css"><?php } ?><link rel="stylesheet" href="/b.css">'));
	pg_assert_same(array('/a.css', '/b.js', '/c.js'), $when('<?php if ($x): ?><link rel="stylesheet" href="/a.css"><?php elseif ($y): ?><script src="/b.js"></script>'
		. '<?php else: ?><script src="/c.js"></script><?php endif; ?><script src="/d.js"></script>'));
	pg_assert_same(array('/b.css'), $when('<?php if ($x) { echo "}"; } else { ?><link rel="stylesheet" href="/b.css"><?php } ?><link rel="stylesheet" href="/c.css">'));
	// A block inside a comment runs too.
	pg_assert_same(array('/a.css'), $when('<!-- <?php if ($x) { ?> --><link rel="stylesheet" href="/a.css"><!-- <?php } ?> --><link rel="stylesheet" href="/b.css">'));
	$lost = _lof_lost(_lof_style('<?php if ($x) { ?><link rel="stylesheet" href="/<?=$t?>.css"><?php } ?>'));
	pg_assert_same(array(array('/<?=$t?>.css'), array()), array($lost['files'], $lost['when']), 'a lost file is told once');
}

function test_lof_the_band_stands_at_the_head_of_the_set()
{
	$style = function ($name, $files, $php, $when = array()) {
		return array('id' => 1, 'name' => $name, 'state' => 'ready', 'facts' => array('pages' => array(array('page_id' => 1, 'page_name' => 'p', 'source' => 'own', 'has_tree' => false, 'holder' => '')),
			'lost' => array('files' => $files, 'when' => $when, 'php' => $php)));
	};
	$set = array('key' => 'k', 'name' => 'n', 'styles' => array($style('one', array('/<?=$a?>.css'), array()), $style('two', array('/<?=$a?>.css', '../b.js'), array('<?=$b?>'), array('/w.css'))));
	$p = pg_ltd_plan_set($set);
	pg_assert_same(array('files' => array('/<?=$a?>.css' => array('one', 'two'), '../b.js' => array('two')), 'when' => array('/w.css' => array('two')), 'php' => array('<?=$b?>' => array('two'))), $p['lost']);
	$html = pg_ltd_plan_html($p);
	pg_assert_contains(h('/<?=$a?>.css'), $html);
	pg_assert_contains(h('<?=$b?>'), $html);
	pg_assert_contains('/w.css', $html);
	pg_assert_false(strpos($html, '<?='));
	pg_assert_true(strpos($html, 'alert theme-warning') < strpos($html, '<details'), 'above the folded lines');

	$set['styles'] = array($style('one', array(), array()));
	pg_assert_false(strpos(pg_ltd_plan_html(pg_ltd_plan_set($set)), 'alert theme-warning'));
	$set['styles'][0]['facts']['lost']['files'] = array('../b.js');
	$set['styles'][0]['facts']['refusal'] = 'no';
	pg_assert_same(array('files' => array(), 'when' => array(), 'php' => array()), pg_ltd_plan_set($set)['lost'], 'a style that does not move loses nothing');
}

function test_lof_a_region_link_stays_and_needs_no_php()
{
	$lookup = function () { return null; };
	$t = pg_di_designer_region_tree('<link rel="stylesheet" href="/<?=smart_cache(\'sample-grid.css\')?>"><p>Text</p>', $lookup, array('php' => true));
	pg_assert_same('none', $t['php']);
	pg_assert_contains('/sample-grid.css', json_encode($t['tree'], JSON_UNESCAPED_SLASHES));
	pg_assert_contains('Text', json_encode($t['tree']));
	// PHP that does not run on this site is text and stays as written.
	$off = pg_di_designer_region_tree('<script src="/<?=smart_cache(\'a.js\')?>"></script>', $lookup, array());
	pg_assert_same('text', $off['php']);
	pg_assert_contains('smart_cache', json_encode($off['tree']));
}

function test_lof_a_style_moved_alone_gets_its_rows()
{
	$run = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');
	$from = strpos($run, 'function pg_ltd_run_design(');
	$body = substr($run, $from, strpos($run, "\n}\n", $from) - $from);
	pg_assert_contains('style_custom_css', $body);
	pg_assert_true(strpos($body, 'style_custom_css') < strpos($body, 'pg_classic_style_mark_design('), 'the rows are there when the design is');
}

function test_lof_a_set_gets_its_rows_in_order()
{
	$styles = array();
	foreach (array('one', 'two') as $i => $name) {
		$f = pg_classic_style_frame(_lof_style());
		$styles[] = array('id' => $i + 1, 'name' => $name, 'pages' => array($i + 1), 'css' => $f['css'], 'js' => $f['js']);
	}
	$rows = pg_ltd_set_assets($styles, '/', 'pinegrap');
	pg_assert_same(array('/sample-grid.css', '/sample-look.css', '{path}sample-late.css'), _lof_contents($rows['css']));
	pg_assert_same(array('/sample-menu.js', '{path}sample-start.js'), _lof_contents($rows['js']));
}

function test_lof_every_link_and_script_tag_is_accounted_for()
{
	$lost = function ($tag) {
		$code = '<html><head>' . $tag . '</head><body><p>x</p></body></html>';
		$l = pg_legacy_own_files_lost($code, pg_classic_style_frame($code), '/', 'pinegrap');
		return array($l['files'], $l['when']);
	};
	pg_assert_same(array(array('/f.ico'), array()), $lost('<link rel="shortcut icon" href="/f.ico">'));
	pg_assert_same(array(array('/m.json'), array()), $lost('<link rel="manifest" href="/m.json">'));
	pg_assert_same(array(array('<script type="application/ld+json">'), array()), $lost('<script type="application/ld+json">{"a":1}</script>'));
	pg_assert_same(array(array(), array('/print.css')), $lost('<link rel="stylesheet" media="print" href="/print.css">'));
	pg_assert_same(array(array(), array('/alt.css')), $lost('<link rel="alternate stylesheet" href="/alt.css">'));
	pg_assert_same(array(array(), array()), $lost('<link rel="stylesheet" media="screen" href="/a.css">'));
	pg_assert_same(array(array(), array()), $lost('<link rel="preconnect" href="https://cdn.example.com"><link rel="preload" as="style" href="/p.css">'));
	pg_assert_same(array(array(), array()), $lost('<script>var a = 1;</script><script src="//cdn.example.com/a.js"></script>'));
	pg_assert_same(array(array(), array()), $lost('<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter">'));
}
