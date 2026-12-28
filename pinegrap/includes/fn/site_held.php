<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a design already has of the pages a "Describe it" run adds: the
 * site kit's pages and the capabilities, told by the template widgets its
 * pages place. "Build the site from a description" of the Studio's
 * Assistant tab runs in a design that may hold them: such a page is not
 * made again, and the links and settings of the pages made lead to it.
 *
 * Memory: docs/memory/designer/site-run-held-pages.md
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Open tabs one request may name.
define('PG_SITE_HELD_TABS', 300);

/**
 * The kit page a widget makes of its page by its kind, where no template
 * tells it: those only one kit page places. Pure.
 *
 * @return array widget kind => kit page key
 */
function pg_site_held_kinds()
{
    return array(
        'login_form'        => 'login',
        'registration'      => 'register',
        'forgot_password'   => 'forgot_password',
        'set_password'      => 'set_password',
        'logout'            => 'logout',
        'my_account'        => 'my_account',
        'account_profile'   => 'profile',
        'change_password'   => 'change_password',
        'email_preferences' => 'email_preferences',
        'address_book'      => 'address_book',
        'wishlist'          => 'favourites',
        'search_results'    => 'search',
        'error_page'        => 'error',
        'catalog_item_view' => 'product',
        'shopping_cart'     => 'cart',
        'express_order'     => 'checkout',
    );
}

/**
 * The kit pages and the capabilities the design's tabs already are, each
 * by the first tab that is it. A widget names the template and the widget
 * it was made from (its origin, '<template>/<widget>'), and that template
 * names the page it stands on. A page of another template counts where its
 * own widget makes it what it is (the account, the shop, search, the error
 * page); the inbox, the staff area and the blog share their forms, so
 * theirs count only from the kit's template. A widget whose template tells
 * no such page (made from a design of the site, or deleted) counts by its
 * kind. Pure apart from $read.
 *
 * @param array    $tabs list of tab, id (0 for an unsaved tab), name, title,
 *                       key (the template page an unsaved tab opened from),
 *                       widgets (list of kind, origin), named (kit page key
 *                       => page id, from the widgets' settings)
 * @param callable $read function (string $id): array|null, a template
 * @return array pages (kit key => tab, id, name, title), caps (key => the same)
 */
function pg_site_held($tabs, $read)
{
    $source = pg_site_kit_source_id();
    $kinds = pg_site_held_kinds();
    $caps = pg_site_capability_items();
    $parts = array_keys(pg_site_kit_parts());
    $all = array_flip(pg_site_kit_page_keys($parts));
    $any = array_flip(array_diff(pg_site_kit_page_keys(array('account', 'shop', 'search', 'error')), pg_site_kit_email_pages()));
    $templates = array();
    $pages = array();
    $open = array();
    $named = array();
    $by_id = array();

    $page_of = function ($origin) use (&$templates, $read) {
        $at = strpos($origin, '/');
        $id = ($at === false) ? '' : substr($origin, 0, $at);
        if ($id === '') {
            return array('', '');
        }
        if (!array_key_exists($id, $templates)) {
            $templates[$id] = call_user_func($read, $id);
        }
        $key = substr($origin, $at + 1);
        $page = isset($templates[$id]['widgets'][$key]['page']) ? (string) $templates[$id]['widgets'][$key]['page'] : '';

        return array($id, $page);
    };

    foreach (is_array($tabs) ? $tabs : array() as $t) {
        $row = array('tab' => (string) $t['tab'], 'id' => (int) $t['id'], 'name' => (string) $t['name'], 'title' => (string) $t['title']);
        $from = array();
        $keys = array();
        if ($row['id'] > 0) {
            $by_id[$row['id']] = $row;
        }

        foreach ($t['widgets'] as $w) {
            if ($w['origin'] === '') {
                if (isset($kinds[$w['kind']])) {
                    $keys[$kinds[$w['kind']]] = true;
                }
                continue;
            }
            list($id, $page) = $page_of($w['origin']);
            $from[$id] = true;
            if ($page !== '' && ($id === $source ? isset($all[$page]) : isset($any[$page]))) {
                $keys[$page] = true;
            } elseif (isset($kinds[$w['kind']])) {
                // A template of the site's own names its pages by their
                // names, and one deleted since names none.
                $keys[$kinds[$w['kind']]] = true;
            }
            foreach ($caps as $cap => $item) {
                if ($item['template'] === $id && in_array($page, $item['pages'], true)) {
                    $open[$cap][$page] = isset($open[$cap][$page]) ? $open[$cap][$page] : $row;
                }
            }
        }
        // An unsaved tab still says which template page it opened from: the
        // staff area places no widget.
        $key = isset($t['key']) ? (string) $t['key'] : '';
        if ($key !== '' && ((!$from || isset($from[$source])) ? isset($all[$key]) : isset($any[$key]))) {
            $keys[$key] = true;
        }

        foreach (array_keys($keys) as $key) {
            if (!isset($pages[$key])) {
                $pages[$key] = $row;
            }
        }
        $named += isset($t['named']) ? $t['named'] : array();
    }

    // A saved page of no widget is known by the settings that name it.
    foreach ($named as $key => $id) {
        if (isset($all[$key], $by_id[$id]) && !isset($pages[$key])) {
            $pages[$key] = $by_id[$id];
        }
    }

    // A capability is led to by its first page, else by the first it has.
    $held = array();
    foreach ($caps as $cap => $item) {
        foreach ($item['pages'] as $key) {
            if (isset($open[$cap][$key])) {
                $held[$cap] = $open[$cap][$key];
                break;
            }
        }
    }

    return array('pages' => $pages, 'caps' => $held);
}

/**
 * The widgets the given components are or hold, as pg_site_held() takes
 * them, and the kit pages their settings name.
 *
 * @param int[]      $ids  shared component ids
 * @param array      $rows id => system_region_config, tree_json
 * @param array|null $src  the kit's template
 * @return array widgets, named
 */
function pg_site_held_widgets($ids, $rows, $src)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_site.php');

    $out = array('widgets' => array(), 'named' => array());
    $seen = array();

    for ($depth = 0; $ids && $depth < 8; $depth++) {
        $next = array();
        foreach ($ids as $id) {
            if (isset($seen[$id]) || !isset($rows[$id])) {
                continue;
            }
            $seen[$id] = true;
            $cfg = json_decode((string) $rows[$id]['system_region_config'], true);
            $next = array_merge($next, array_keys(_pg_tpl_used_shared_ids(array($rows[$id]['tree_json']), array())));
            if (!is_array($cfg)) {
                continue;
            }
            $origin = (isset($cfg['template_origin']) && is_string($cfg['template_origin'])) ? $cfg['template_origin'] : '';
            // A sign-in window in a shared header is on every page: by its
            // kind alone a widget counts only on the page itself.
            $out['widgets'][] = array('kind' => ($depth === 0) ? pg_sw_widget_kind($cfg) : '', 'origin' => $origin);

            $prefix = pg_site_kit_source_id() . '/';
            $wkey = (strpos($origin, $prefix) === 0) ? substr($origin, strlen($prefix)) : '';
            if ($wkey !== '' && isset($src['widgets'][$wkey]['config'])) {
                $out['named'] += pg_design_ai_site_named_pages($src['widgets'][$wkey]['config'], $cfg);
            }
        }
        $ids = $next;
    }

    return $out;
}

/**
 * Saved pages as pg_site_held() takes them: those of a design, or those
 * named by id. A page in the Recycle Bin is not the design's.
 *
 * @param int   $style_id the design, 0 to go by $page_ids
 * @param int[] $page_ids
 * @return array[]
 */
function pg_site_held_saved($style_id, $page_ids = array())
{
    $page_ids = array_filter(array_map('intval', $page_ids));

    if ($style_id > 0) {
        $where = "page_style = '" . (int) $style_id . "'";
    } elseif ($page_ids) {
        $where = 'page_id IN (' . implode(',', $page_ids) . ')';
    } else {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_site.php');

    // A page saved before pages kept their own layout has it on its design.
    $pages = db_items("SELECT page_id, page_name, page_title, " . pg_page_tree_sql_expr() . " AS page_tree_json FROM page
        LEFT JOIN style ON page.page_style = style.style_id
        WHERE " . $where . pg_designer_not_binned_sql('page_folder') . " ORDER BY page_id");
    $rows = array();
    $ask = array_keys(_pg_tpl_used_shared_ids(array_column($pages, 'page_tree_json'), array()));

    // The components on the pages, then those inside them.
    for ($depth = 0; $ask && $depth < 8; $depth++) {
        $found = db_items("SELECT id, system_region_config, tree_json FROM shared_components WHERE id IN (" . implode(',', array_map('intval', $ask)) . ")");
        foreach ($found as $row) {
            $rows[(int) $row['id']] = $row;
        }
        $ask = array_diff(array_keys(_pg_tpl_used_shared_ids(array_column($found, 'tree_json'), array())), array_keys($rows));
    }

    $src = pg_design_template(pg_site_kit_source_id());
    $out = array();

    foreach ($pages as $p) {
        $out[] = array(
            'tab'   => 'p' . (int) $p['page_id'],
            'id'    => (int) $p['page_id'],
            'name'  => (string) $p['page_name'],
            'title' => (string) $p['page_title'],
            'key'   => '',
        ) + pg_site_held_widgets(array_keys(_pg_tpl_used_shared_ids(array($p['page_tree_json']), array())), $rows, $src);
    }

    return $out;
}

/**
 * The tabs of a kit request (tabRows(), style_designer_siterun.js) checked:
 * a saved page is read here by its id, an unsaved one is what the editor
 * says of it.
 *
 * @param mixed $tabs list of tab, id, name, title, key, from (origins)
 * @return array[] as pg_site_held() takes them
 */
function pg_site_held_tabs($tabs)
{
    $ids = array();
    $out = array();

    foreach (array_slice(is_array($tabs) ? $tabs : array(), 0, PG_SITE_HELD_TABS) as $t) {
        $tab = (is_array($t) && isset($t['tab']) && is_string($t['tab'])) ? $t['tab'] : '';
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $tab)) {
            continue;
        }
        if (isset($t['id']) && (int) $t['id'] > 0) {
            $ids[] = (int) $t['id'];
            continue;
        }
        $name = (isset($t['name']) && is_string($t['name'])) ? trim(mb_substr($t['name'], 0, 255)) : '';
        if ($name === '') {
            continue;
        }
        $widgets = array();
        foreach ((isset($t['from']) && is_array($t['from'])) ? $t['from'] : array() as $w) {
            if (is_array($w)) {
                $widgets[] = array(
                    'kind'   => (isset($w['kind']) && is_string($w['kind'])) ? $w['kind'] : '',
                    // The origin names a template file: only a name's letters.
                    'origin' => (isset($w['origin']) && is_string($w['origin']) && preg_match('~^[A-Za-z0-9_-]+/[A-Za-z0-9_-]+$~', $w['origin'])) ? $w['origin'] : '',
                );
            }
        }
        $out[] = array(
            'tab'     => $tab,
            'id'      => 0,
            'name'    => $name,
            'title'   => (isset($t['title']) && is_string($t['title'])) ? mb_substr($t['title'], 0, 255) : '',
            'key'     => (isset($t['key']) && is_string($t['key'])) ? $t['key'] : '',
            'widgets' => $widgets,
        );
    }

    return array_merge(pg_site_held_saved(0, $ids), $out);
}

/**
 * The kit without the pages the design has, its links and settings leading
 * to them. A kit page a plan page stands for is that plan page's already.
 * The parts of an unsaved tab stay in the kit's, so Publish still switches
 * on what it needs. Pure.
 *
 * @param array $kit  pg_site_kit_for_plan()
 * @param array $held pg_site_held()
 * @return array the kit
 */
function pg_site_held_cut($kit, $held)
{
    $has = $held['pages'];

    $kit['pages'] = array_values(array_filter($kit['pages'], function ($p) use ($has) {
        return !isset($has[(string) $p['key']]);
    }));
    $kit['widgets'] = array_filter($kit['widgets'], function ($w) use ($has) {
        return !isset($w['page']) || !isset($has[(string) $w['page']]);
    });

    $more = array();
    foreach ($has as $key => $row) {
        $kit['page_links'] += array($key => $row['name']);
        $kit['tab_links'] += array($key => $row['tab']);
        if ($row['id'] === 0) {
            foreach (pg_site_kit_parts() as $part => $def) {
                if (in_array($key, $def['pages'], true)) {
                    $more[] = $part;
                }
            }
        }
    }
    foreach ($held['caps'] as $cap => $row) {
        if ($row['id'] === 0) {
            $more[] = 'capability:' . $cap;
        }
    }
    $kit['kit_parts'] = array_values(array_unique(array_merge($kit['kit_parts'], $more)));

    return $kit;
}

/**
 * The kit of a run beside a design's own pages (pg_site_kit_prepare()):
 * cut by the tabs the plan's kit names; as it came when it names none (the
 * New design window's run).
 *
 * @param array $kit      pg_site_kit_for_plan()
 * @param array $plan_kit the plan's kit, 'tabs' the design's
 * @return array the kit
 */
function pg_site_kit_held($kit, $plan_kit)
{
    $tabs = pg_site_held_tabs(isset($plan_kit['tabs']) ? $plan_kit['tabs'] : null);

    return $tabs ? pg_site_held_cut($kit, pg_site_held($tabs, 'pg_design_template')) : $kit;
}
