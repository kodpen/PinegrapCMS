<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Read-only census of the shipped design templates against the system
 * widget map (docs/memory/designer/design-template-widget-map.md): for each
 * feature area (catalogue, product, cart, tickets, courses, booking,
 * calendar, form, blog, search, comments, ratings, map, reviews,
 * favourites, push, workspace) which templates place the system widget or
 * block that carries it, on which pages; which draw a stand-in by hand
 * outside any widget (catalog products drawn as cards, an event list or a
 * calendar grid drawn as plain blocks, form fields outside a form widget);
 * and which claim the feature (`features`, `booking`, `events`, a page's
 * `comments`) without placing it.
 *
 * Usage:  php tools/template_widget_census.php [--template=<id>] [--area=<area>] [--json]
 *         Without options: one block per area, the templates in each state.
 *         --template=<id>  every area of one template (e.g. pinegrap-cafe).
 *         --area=<area>    one area only.
 *         --json           the whole census as JSON (the TG3 test's input).
 * Exit:   0; 1 when a template or area named does not exist.
 *
 * Nothing is written: the template files are only included, as the unit
 * tests include them (no database).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit('Forbidden');
}

error_reporting(E_ALL & ~E_DEPRECATED);

require_once(dirname(__DIR__) . '/pinegrap/functions.php');

// Area => the widget kinds that carry it (pg_sw_widget_kind()), a kind
// that counts only with a catalog product flag ('<kind>?<flag>'), or a block
// marker ('block:<attribute>'); the switches or keys that claim it; and the
// page keys it is looked for on, when only some count. An area without a
// carrier has no widget yet (workspace); a 'claimed_only' area counts only
// on a template that claims it (an event page gives tickets only there).
function twc_areas()
{
	return array(
		'catalogue' => array('carriers' => array('catalog_listing'), 'claims' => array('feature:commerce', 'key:catalog')),
		'product'   => array('carriers' => array('catalog_item_view'), 'claims' => array('feature:commerce', 'key:catalog')),
		'cart'      => array('carriers' => array('shopping_cart', 'express_order', 'order_view'), 'claims' => array('feature:commerce', 'key:catalog')),
		'tickets'   => array('carriers' => array('catalog_listing?gives_tickets', 'calendar_event_view'), 'claims' => array('feature:tickets'), 'claimed_only' => true),
		'courses'   => array('carriers' => array('block:data-pg-course', 'catalog_listing?private_folder'), 'claims' => array('feature:courses')),
		'booking'   => array('carriers' => array('booking'), 'claims' => array('key:booking')),
		'calendar'  => array('carriers' => array('calendar_view', 'calendar_event_view'), 'claims' => array('feature:calendars', 'key:events')),
		'form'      => array('carriers' => array('custom_form'), 'claims' => array('feature:forms')),
		'blog'      => array('carriers' => array('form_list_view', 'form_item_view'), 'claims' => array(), 'pages' => array('blog', 'blog_post')),
		'search'    => array('carriers' => array('search_results'), 'claims' => array(), 'pages' => array('search')),
		'comments'  => array('carriers' => array('comments', 'comments_recent'), 'claims' => array('page:comments')),
		'ratings'   => array('carriers' => array('comments'), 'claims' => array('page:rating')),
		'map'       => array('carriers' => array('block:data-pg-map'), 'claims' => array('feature:maps')),
		'reviews'   => array('carriers' => array('google_reviews'), 'claims' => array()),
		'favourites' => array('carriers' => array('wishlist'), 'claims' => array()),
		'push'      => array('carriers' => array('block:data-pg-push-ask'), 'claims' => array('feature:site_push')),
		'workspace' => array('carriers' => array(), 'claims' => array('feature:workspace')),
	);
}

// The attribute names a node carries in its _attrs list.
function twc_attr_names($props)
{
	$names = array();
	if (isset($props['_attrs']) && is_array($props['_attrs'])) {
		foreach ($props['_attrs'] as $a) {
			if (is_array($a) && isset($a['name']) && is_string($a['name'])) {
				$names[$a['name']] = isset($a['value']) && is_scalar($a['value']) ? (string) $a['value'] : '';
			}
		}
	}
	return $names;
}

function twc_text($props)
{
	return (isset($props['text']) && is_string($props['text'])) ? trim(html_entity_decode(strip_tags($props['text']), ENT_QUOTES, 'UTF-8')) : '';
}

// A date in running text: "12 March", "Mar 12", "Saturday 4".
function twc_is_date($text)
{
	$m = '(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Sept|Oct|Nov|Dec)[a-z]*\.?';
	return (bool) preg_match('/\b(\d{1,2}(st|nd|rd|th)?\s+' . $m . '|' . $m . '\s+\d{1,2}(st|nd|rd|th)?)\b|\b(Mon|Tue|Wed|Thu|Fri|Sat|Sun)[a-z]*\s+\d{1,2}\b/', $text);
}

function twc_is_price($text)
{
	return (bool) preg_match('/^(from\s+)?[\$€£₺]\s?\d|^\d+([.,]\d+)?\s?(€|₺|TL)\b/iu', $text);
}

/**
 * Walk one tree. Widget kinds and block markers are collected through
 * widget and shared references; stand-in signals only outside widget trees.
 */
function twc_walk($node, $tpl, $kinds, &$out, $in_widget, $depth = 0)
{
	if (!is_array($node) || $depth > 8) {
		return;
	}
	$props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
	if (isset($props['templateWidget']) && is_string($props['templateWidget'])) {
		$key  = $props['templateWidget'];
		$kind = isset($kinds[$key]) ? $kinds[$key] : '?';
		$out['kinds'][$kind] = true;
		if (isset($tpl['widgets'][$key]['tree']) && is_array($tpl['widgets'][$key]['tree'])) {
			twc_walk($tpl['widgets'][$key]['tree'], $tpl, $kinds, $out, true, $depth + 1);
		}
		return;
	}
	if (isset($props['templateShared']) && is_string($props['templateShared'])) {
		$key = $props['templateShared'];
		if (isset($tpl['shared'][$key]['tree']) && is_array($tpl['shared'][$key]['tree'])) {
			twc_walk($tpl['shared'][$key]['tree'], $tpl, $kinds, $out, $in_widget, $depth + 1);
		}
		return;
	}
	$attrs = twc_attr_names($props);
	foreach (array('data-pg-map', 'data-pg-push-ask', 'data-pg-course') as $marker) {
		if (isset($attrs[$marker])) {
			$out['kinds']['block:' . $marker] = true;
		}
	}
	if (!$in_widget) {
		$text = twc_text($props);
		$tag  = isset($props['tag']) && is_string($props['tag']) ? $props['tag'] : '';
		if ($text !== '') {
			$low = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
			if (isset($out['product_titles'][$low])) {
				$out['signals']['product_cards'][$text] = true;
			}
			if (isset($out['event_names'][$low])) {
				$out['signals']['event_list'][$text] = true;
			}
			if (twc_is_price($text)) {
				$out['prices']++;
			}
		}
		// Form fields that post outside a form widget. A GET search form
		// (role=search) going to the search or catalog page, a radio or
		// checkbox that only toggles the page, and the map's own search box
		// are not stand-ins.
		if (in_array($tag, array('input', 'select', 'textarea'), true)) {
			$type = isset($attrs['type']) ? $attrs['type'] : '';
			if (!$out['in_search_form'] && !in_array($type, array('radio', 'checkbox', 'search'), true) && !isset($attrs['data-pg-map-search'])) {
				$out['signals']['form_fields'][$tag . ($type !== '' ? '[' . $type . ']' : '')] = true;
			}
		}
		if ($tag === 'form' && !(isset($attrs['role']) && $attrs['role'] === 'search')) {
			$out['signals']['form_fields']['form'] = true;
		}
		// A section about events, without a widget, that lists three dates
		// or times or more: an event list drawn as plain blocks.
		if ($tag === 'section' && isset($props['_label']) && is_string($props['_label'])
			&& preg_match('/event|what.s on|programme|calendar|upcoming|line-?up|gigs|tour dates|schedule|timetable|fixtures|performances/i', $props['_label'])
			&& !twc_has_widget($node) && twc_count_dates($node) >= 3) {
			$out['signals']['event_list']['§ ' . $props['_label']] = true;
		}
		// A table headed with five weekdays or more: a calendar grid. An
		// opening hours table is no calendar.
		$table_label = isset($props['_label']) ? (string) $props['_label'] : '';
		if ($tag === 'table' && !preg_match('/hours/i', $table_label) && twc_count_weekdays($node) >= 5) {
			$out['signals']['calendar_grid'][$table_label !== '' ? $table_label : 'table'] = true;
		}
	}
	$search_form = (isset($props['tag']) && $props['tag'] === 'form' && isset($attrs['role']) && $attrs['role'] === 'search');
	if ($search_form) {
		$out['in_search_form'] = true;
	}
	if (isset($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) {
			twc_walk($child, $tpl, $kinds, $out, $in_widget, $depth);
		}
	}
	if ($search_form) {
		$out['in_search_form'] = false;
	}
}

function twc_has_widget($node)
{
	if (!is_array($node)) {
		return false;
	}
	if (isset($node['props']['templateWidget'])) {
		return true;
	}
	if (isset($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $c) {
			if (twc_has_widget($c)) {
				return true;
			}
		}
	}
	return false;
}

function twc_count_dates($node)
{
	if (!is_array($node) || isset($node['props']['templateWidget'])) {
		return 0;
	}
	$props = isset($node['props']) && is_array($node['props']) ? $node['props'] : array();
	$n = ((isset($props['tag']) && $props['tag'] === 'time') || twc_is_date(twc_text($props))) ? 1 : 0;
	if (isset($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $c) {
			$n += twc_count_dates($c);
		}
	}
	return $n;
}

function twc_count_weekdays($node)
{
	if (!is_array($node)) {
		return 0;
	}
	$props = isset($node['props']) && is_array($node['props']) ? $node['props'] : array();
	$n = preg_match('/^(Mon|Tue|Wed|Thu|Fri|Sat|Sun)[a-z]*\.?$/', twc_text($props)) ? 1 : 0;
	if (isset($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $c) {
			$n += twc_count_weekdays($c);
		}
	}
	return $n;
}

function twc_lower($s)
{
	return function_exists('mb_strtolower') ? mb_strtolower(trim($s), 'UTF-8') : strtolower(trim($s));
}

/**
 * The census of one template: per page the kinds placed and the stand-in
 * signals, and what the template claims.
 */
function twc_template($tpl)
{
	$kinds = array();
	foreach ((isset($tpl['widgets']) && is_array($tpl['widgets'])) ? $tpl['widgets'] : array() as $key => $w) {
		$kinds[$key] = pg_sw_widget_kind(isset($w['config']) ? $w['config'] : null);
	}
	$titles = array();
	$product_flags = array();
	if (!empty($tpl['catalog']['groups']) && is_array($tpl['catalog']['groups'])) {
		foreach ($tpl['catalog']['groups'] as $g) {
			foreach ((isset($g['products']) && is_array($g['products'])) ? $g['products'] : array() as $p) {
				if (isset($p['title']) && is_string($p['title'])) {
					$titles[twc_lower($p['title'])] = true;
				}
				foreach (array('gives_tickets', 'private_folder') as $flag) {
					if (!empty($p[$flag])) {
						$product_flags[$flag] = true;
					}
				}
			}
		}
	}
	$events = array();
	if (!empty($tpl['events']['items']) && is_array($tpl['events']['items'])) {
		foreach ($tpl['events']['items'] as $e) {
			if (isset($e['name']) && is_string($e['name'])) {
				$events[twc_lower($e['name'])] = true;
			}
		}
	}
	$pages = array();
	$page_comments = array();
	$rating = false;
	foreach ((isset($tpl['pages']) && is_array($tpl['pages'])) ? $tpl['pages'] : array() as $i => $page) {
		$key = isset($page['key']) ? (string) $page['key'] : (string) $i;
		$out = array('kinds' => array(), 'signals' => array(), 'prices' => 0, 'in_search_form' => false,
			'product_titles' => $titles, 'event_names' => $events);
		if (isset($page['tree']) && is_array($page['tree'])) {
			twc_walk($page['tree'], $tpl, $kinds, $out, false);
		}
		if (!empty($page['comments'])) {
			$page_comments[] = $key;
			if (!empty($page['comments']['rating'])) {
				$rating = true;
			}
		}
		$signals = array();
		foreach ($out['signals'] as $name => $items) {
			$signals[$name] = array_keys($items);
		}
		// One product named in a heading is a mention (a lesson naming its
		// course); two or more, or one with a price drawn, are cards.
		if (isset($signals['product_cards'])) {
			if (count($signals['product_cards']) < 2 && $out['prices'] === 0) {
				unset($signals['product_cards']);
			} elseif ($out['prices'] > 0) {
				$signals['product_cards'][] = '(' . $out['prices'] . ' prices drawn)';
			}
		}
		$pages[$key] = array('kinds' => array_keys($out['kinds']), 'signals' => $signals,
			'requires' => isset($page['requires']) ? (string) $page['requires'] : '',
			'rating' => !empty($page['comments']['rating']));
	}
	$features = (isset($tpl['features']) && is_array($tpl['features'])) ? $tpl['features'] : array();
	$claims = array();
	foreach ($features as $f) {
		$claims['feature:' . $f] = true;
	}
	foreach (array('booking', 'events') as $k) {
		if (!empty($tpl[$k])) {
			$claims['key:' . $k] = true;
		}
	}
	// A catalog of fee products only (a form's payment) is no shop.
	if ($titles) {
		$claims['key:catalog'] = true;
	}
	if ($page_comments) {
		$claims['page:comments'] = true;
	}
	if ($rating) {
		$claims['page:rating'] = true;
	}
	return array('features' => $features, 'claims' => array_keys($claims), 'product_flags' => array_keys($product_flags), 'pages' => $pages);
}

/**
 * One area of one template: state 'widget' (the carrier is placed),
 * 'stand-in' (no carrier but a hand-drawn signal), 'missing' (claimed but
 * not placed), 'no-widget' (claimed, and no widget exists for it), or
 * 'none'; with the pages and the evidence. Stand-in signals are listed on
 * a template that also places the widget elsewhere.
 */
function twc_area_state($area, $def, $census)
{
	$signal_names = array(
		'catalogue' => array('product_cards'), 'product' => array(), 'cart' => array(), 'tickets' => array(), 'courses' => array(),
		'booking' => array(), 'calendar' => array('event_list', 'calendar_grid'), 'form' => array('form_fields'),
	);
	$on = array();
	$standins = array();
	foreach ($census['pages'] as $key => $p) {
		if (isset($def['pages']) && !in_array($key, $def['pages'], true)) {
			continue;
		}
		if ($area === 'ratings' && !$p['rating']) {
			continue;
		}
		foreach ($def['carriers'] as $carrier) {
			$flag = '';
			if (strpos($carrier, '?') !== false) {
				list($carrier, $flag) = explode('?', $carrier, 2);
			}
			if (in_array($carrier, $p['kinds'], true) && ($flag === '' || in_array($flag, $census['product_flags'], true))) {
				$on[] = $key;
				break;
			}
		}
		foreach (isset($signal_names[$area]) ? $signal_names[$area] : array() as $s) {
			if (!empty($p['signals'][$s])) {
				$standins[$key] = $s . ': ' . implode(' | ', array_slice($p['signals'][$s], 0, 4));
			}
		}
	}
	$claimed = (bool) array_intersect($def['claims'], $census['claims']);
	if (!empty($def['claimed_only']) && !$claimed) {
		$state = 'none';
	} elseif (!$def['carriers']) {
		$state = $claimed ? 'no-widget' : 'none';
	} else {
		$state = $on ? 'widget' : ($standins ? 'stand-in' : ($claimed ? 'missing' : 'none'));
	}
	return array('state' => $state, 'claimed' => $claimed, 'pages' => $on, 'stand_ins' => $standins);
}

function twc_run($argv)
{
	$opts = array('template' => '', 'area' => '', 'json' => false);
	foreach (array_slice($argv, 1) as $arg) {
		if ($arg === '--json') {
			$opts['json'] = true;
		} elseif (preg_match('/^--(template|area)=(.+)$/', $arg, $m)) {
			$opts[$m[1]] = $m[2];
		}
	}
	$areas = twc_areas();
	if ($opts['area'] !== '' && !isset($areas[$opts['area']])) {
		fwrite(STDERR, 'No area ' . $opts['area'] . '; areas: ' . implode(', ', array_keys($areas)) . "\n");
		return 1;
	}
	$all = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') ?: array() as $file) {
		$id = basename($file, '.php');
		if ($opts['template'] !== '' && $opts['template'] !== $id) {
			continue;
		}
		$tpl = _pg_tpl_include($file);
		if (!is_array($tpl) || empty($tpl['pages'])) {
			continue;
		}
		$census = twc_template($tpl);
		$row = array('features' => $census['features'], 'claims' => $census['claims'], 'areas' => array());
		foreach ($areas as $area => $def) {
			if ($opts['area'] === '' || $opts['area'] === $area) {
				$row['areas'][$area] = twc_area_state($area, $def, $census);
			}
		}
		$all[$id] = $row;
	}
	if (!$all) {
		fwrite(STDERR, "No template found.\n");
		return 1;
	}
	if ($opts['json']) {
		echo json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
		return 0;
	}
	if ($opts['template'] !== '') {
		foreach ($all as $id => $row) {
			echo $id, '  features: ', implode(', ', $row['features']), '  claims: ', implode(', ', $row['claims']), "\n";
			foreach ($row['areas'] as $area => $a) {
				echo sprintf('  %-10s %-8s', $area, $a['state']), $a['pages'] ? ' on ' . implode(', ', $a['pages']) : '', "\n";
				foreach ($a['stand_ins'] as $page => $what) {
					echo '             stand-in on ', $page, ': ', $what, "\n";
				}
			}
		}
		return 0;
	}
	foreach (array_keys($areas) as $area) {
		if ($opts['area'] !== '' && $opts['area'] !== $area) {
			continue;
		}
		$by = array('widget' => array(), 'stand-in' => array(), 'missing' => array(), 'no-widget' => array(), 'none' => array());
		foreach ($all as $id => $row) {
			$by[$row['areas'][$area]['state']][] = preg_replace('/^pinegrap-/', '', $id);
		}
		echo '== ', $area, "\n";
		foreach ($by as $state => $ids) {
			if ($ids && !($state === 'none' && $opts['area'] === '')) {
				echo sprintf('  %-8s %2d: ', $state, count($ids)), implode(', ', $ids), "\n";
			} elseif ($ids) {
				echo sprintf('  %-8s %2d', $state, count($ids)), "\n";
			}
		}
		foreach ($all as $id => $row) {
			foreach ($row['areas'][$area]['stand_ins'] as $page => $what) {
				echo '    ', preg_replace('/^pinegrap-/', '', $id), ' ', $page, ': ', $what, "\n";
			}
		}
	}
	return 0;
}

exit(twc_run($argv));
