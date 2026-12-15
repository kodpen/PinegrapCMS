<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pages of the sandbox designs the Page Design Studio's Prototype view
 * is measured on (tools/prototype_speed/fill.php, measure.js). Pure: names
 * and layout trees, no query, the same on every run so two runs compare.
 *
 * A page is built like a page of a design template: a header with links,
 * a hero with a picture and two buttons, three cards, a long text and a
 * footer, about 2,400 px tall at 1,280 px wide, so its picture is cut at
 * 1,600 px as a real page's is. Every page links to the next one (so the
 * view reaches them all) and to seven others spread over the design.
 * Links are kept by address, the way a typed link is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

/**
 * The design sizes measured: pages a design.
 *
 * @return int[]
 */
function pg_proto_speed_sizes()
{
	return array(20, 50, 100);
}

/**
 * The name of the design of $size pages.
 *
 * @param int $size
 * @return string
 */
function pg_proto_speed_design_name($size)
{
	return 'Prototype speed ' . (int) $size;
}

/**
 * The page names of the design of $size pages: proto-speed-<size>-<nnn>.
 *
 * @param int $size
 * @return string[]
 */
function pg_proto_speed_page_names($size)
{
	$size = max(1, (int) $size);
	$out = array();
	for ($i = 1; $i <= $size; $i++) {
		$out[] = sprintf('proto-speed-%d-%03d', $size, $i);
	}
	return $out;
}

/**
 * The pages page $i links to: the next, then seven others at fixed
 * strides, never itself, each once.
 *
 * @param int $i
 * @param int $size
 * @return int[] page indexes
 */
function pg_proto_speed_targets($i, $size)
{
	$out = array();
	foreach (array(1, 2, 3, 5, 8, 13, 21, 34) as $step) {
		$to = ($i + $step) % $size;
		if ($to !== $i && !in_array($to, $out, true)) {
			$out[] = $to;
		}
	}
	// A small design has fewer distinct strides: fill with the pages after.
	for ($step = 1; count($out) < min(8, $size - 1); $step++) {
		$to = ($i + $step) % $size;
		if ($to !== $i && !in_array($to, $out, true)) {
			$out[] = $to;
		}
	}
	return $out;
}

/**
 * The layout tree of page $i of a design whose pages are $names.
 *
 * @param int      $i      index into $names
 * @param string[] $names  every page name of the design
 * @param string[] $images picture addresses to use ('' none): one for the
 *                         hero, three for the cards, taken in turn
 * @return array
 */
function pg_proto_speed_page_tree($i, $names, $images)
{
	$size = count($names);
	$images = array_values($images);
	$picture = function ($k) use ($images, $i) {
		return $images ? $images[($i * 4 + $k) % count($images)] : '';
	};
	$title = function ($n) {
		return 'Page ' . ((int) $n + 1);
	};
	$href = function ($n) use ($names) {
		return '/' . $names[$n];
	};

	$el = function ($tag, $class, $children = array(), $extra = array()) {
		return array('type' => 'semantic', 'props' => array_merge(array('tag' => $tag, 'cssClass' => $class), $extra), 'children' => $children);
	};
	$content = function ($type, $props) {
		return array('type' => 'content', 'props' => array_merge(array('contentType' => $type), $props), 'children' => array());
	};
	$link = function ($text, $to, $class) use ($content) {
		return $content('link', array('text' => $text, 'href' => $to, 'cssClass' => $class));
	};
	$para = function ($text, $class = '') use ($content) {
		return $content('paragraph', array('text' => $text, 'cssClass' => $class));
	};
	$image = function ($src, $class) use ($content) {
		return $content('image', array('src' => $src, 'alt' => '', 'fluid' => true, 'rounded' => false, 'cssClass' => $class));
	};
	$container = function ($children) {
		return array('type' => 'container', 'props' => array('fluid' => false, 'cssClass' => ''), 'children' => $children);
	};
	$row = function ($children) {
		return array('type' => 'row', 'props' => array('gutter' => '4', 'justify' => '', 'align' => '', 'cssClass' => ''), 'children' => $children);
	};
	$col = function ($children, $md) {
		return array('type' => 'col', 'props' => array('xs' => '12', 'sm' => '', 'md' => $md, 'lg' => '', 'xl' => '', 'xxl' => '',
			'offsetXs' => '', 'offsetMd' => '', 'order' => '', 'cssClass' => ''), 'children' => $children);
	};

	$targets = pg_proto_speed_targets($i, $size);
	$at = function ($k) use ($targets) {
		return $targets[$k % count($targets)];
	};

	// The header: the next four pages.
	$nav = array();
	for ($k = 0; $k < 4; $k++) {
		$nav[] = $link($title($at($k)), $href($at($k)), 'nav-link');
	}
	$header = $el('header', 'border-bottom py-3', array($container(array(
		$el('nav', 'd-flex flex-wrap gap-3 align-items-center', array_merge(
			array($el('span', 'fw-bold me-auto', array(), array('text' => 'Prototype speed'))),
			$nav
		)),
	))));

	$hero_text = array(
		$content('heading', array('tag' => 'h1', 'text' => $title($i), 'cssClass' => 'display-4 fw-bold')),
		$para('A page of the design the Prototype view is measured on. Its links lead to other pages of the same design.', 'lead'),
		$el('div', 'd-flex gap-2', array(
			$link('Next page', $href($at(0)), 'btn btn-primary btn-lg'),
			$link('Another page', $href($at(4)), 'btn btn-outline-secondary btn-lg'),
		)),
	);
	$hero_cols = array($col($hero_text, $images ? '6' : '12'));
	if ($images) {
		$hero_cols[] = $col(array($image($picture(0), 'rounded-3 shadow')), '6');
	}
	$hero = $el('section', 'py-5 bg-body-tertiary', array($container(array($row($hero_cols)))));

	$cards = array();
	for ($k = 0; $k < 3; $k++) {
		$body = array();
		if ($images) {
			$body[] = $image($picture($k + 1), 'card-img-top');
		}
		$body[] = $el('div', 'card-body', array(
			$content('heading', array('tag' => 'h3', 'text' => 'Card ' . ($k + 1), 'cssClass' => 'h5 card-title')),
			$para('Three short lines about this part of the page, as a card of a design template holds.', 'card-text'),
			$link('Read more', $href($at($k + 5)), 'btn btn-sm btn-primary'),
		));
		$cards[] = $col(array($el('div', 'card h-100', $body)), '4');
	}
	$features = $el('section', 'py-5', array($container(array($row($cards)))));

	$long = array($content('heading', array('tag' => 'h2', 'text' => 'More about ' . $title($i), 'cssClass' => 'mb-4')));
	for ($k = 0; $k < 12; $k++) {
		$long[] = $para('Paragraph ' . ($k + 1) . ' of the long part. A real page carries text well below the first screen, so its picture is cut at 1,600 pixels and its foot counts the links under the cut. This line is long enough to wrap twice at the width the picture is drawn at.');
	}
	$long[] = $link('Back to the first page', $href($at(7)), 'link-primary');
	$text = $el('section', 'py-5', array($container(array($row(array($col($long, '8')))))));

	$foot_links = array();
	for ($k = 1; $k < 4; $k++) {
		$foot_links[] = $link($title($at($k + 3)), $href($at($k + 3)), 'link-secondary');
	}
	$footer = $el('footer', 'border-top py-4 mt-auto', array($container(array(
		$el('div', 'd-flex flex-wrap gap-3 small', $foot_links),
	))));

	return array('type' => 'root', 'props' => array('cssClass' => 'd-flex flex-column min-vh-100'), 'children' => array($header, $hero, $features, $text, $footer));
}
