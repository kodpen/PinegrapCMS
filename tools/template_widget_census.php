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
 * `comments`) without placing it. The trees are read by
 * includes/fn/design_template_widget_map.php, which the widget map test
 * (tests/design_template_widget_map_test.php) uses too.
 *
 * Usage:  php tools/template_widget_census.php [--template=<id>] [--area=<area>] [--json]
 *         Without options: one block per area, the templates in each state.
 *         --template=<id>  every area of one template (e.g. pinegrap-cafe).
 *         --area=<area>    one area only.
 *         --json           the whole census as JSON.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_widget_map.php');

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

/**
 * The census of one template: per page the kinds placed and the stand-in
 * signs (pg_design_template_widget_map_scan()), and what the template
 * claims.
 */
function twc_template($tpl)
{
	$catalog = pg_design_template_widget_map_catalog($tpl);
	$pages = array();
	$page_comments = array();
	$rating = false;
	foreach (pg_design_template_widget_map_scan($tpl) as $key => $page) {
		$signals = array();
		foreach ($page['signs'] as $s) {
			$signals[$s['sign']][] = $s['what'];
		}
		$page['signals'] = $signals;
		unset($page['signs']);
		$pages[$key] = $page;
	}
	foreach ((isset($tpl['pages']) && is_array($tpl['pages'])) ? $tpl['pages'] : array() as $i => $page) {
		if (!empty($page['comments'])) {
			$page_comments[] = isset($page['key']) ? (string) $page['key'] : (string) $i;
			if (!empty($page['comments']['rating'])) {
				$rating = true;
			}
		}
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
	if ($catalog['titles']) {
		$claims['key:catalog'] = true;
	}
	if ($page_comments) {
		$claims['page:comments'] = true;
	}
	if ($rating) {
		$claims['page:rating'] = true;
	}
	return array('features' => $features, 'claims' => array_keys($claims), 'product_flags' => $catalog['flags'], 'pages' => $pages);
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
		'catalogue' => array('product_cards', 'product_price'), 'product' => array(), 'cart' => array(), 'tickets' => array(), 'courses' => array(),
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
				$standins[$key] = (isset($standins[$key]) ? $standins[$key] . '; ' : '') . $s . ': ' . implode(' | ', array_slice($p['signals'][$s], 0, 4));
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
