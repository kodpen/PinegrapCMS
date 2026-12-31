<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The feature pages a new design gets whatever its start: when the first save
 * of a design leaves the site without a page for sign-in, registration, the
 * account, the password pages or the search results (and, with the shop, the
 * cart, the checkout and the order page), those pages are written from the
 * hello-pinegrap template into the new design.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php. The census of the new site's starts found that
// only a template start gives a site its account, search and shop pages;
// every other start (Blank, Describe it, Figma, Canva, From a document, ZIP
// file, Pasted markup) left the person with the software's plain screens and
// my_account.php answering 404. The template the pages come from is
// hello-pinegrap, read as it ships: its pages are cut out, framed in the new
// design's header and footer, and written through the template writer
// (pg_design_template_prepare_from(), pg_designer_save_page()).
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The template the missing pages are written from.
function pg_feature_pages_template_id()
{
    return 'hello-pinegrap';
}

/**
 * The page types every site needs a page for, in the order they are written.
 * Pure.
 *
 * @param bool $shop the shop is switched on
 * @return array classic page type names (pg_sw_page_type_widgets() keys)
 */
function pg_feature_page_types($shop)
{
    $types = array('login', 'registration entrance', 'forgot password', 'set password', 'logout',
        'my account', 'my account profile', 'change password', 'email preferences', 'search results');
    if ($shop) {
        $types = array_merge($types, array('shopping cart', 'express order', 'view order', 'update address book'));
    }
    return $types;
}

/**
 * The feature page types a start's own pages carry. Pure.
 *
 * A template carries the types of its widgets (a widget the site leaves out,
 * the shop's without the shop, is counted by pg_feature_pages_left(), which
 * only asks for the shop's with the shop). Blank, Describe it, Figma, Canva,
 * From a document, ZIP file and Pasted markup write no such page.
 *
 * @param string     $start a key of pg_designer_start_kinds()
 * @param array|null $tpl   the template a template start opens
 * @return array page type names
 */
function pg_feature_pages_start_types($start, $tpl)
{
    if ((string)$start !== 'template' || !is_array($tpl)) return array();
    $by_kind = array_flip(pg_sw_page_type_widgets());
    $types = array();
    foreach ((isset($tpl['widgets']) && is_array($tpl['widgets'])) ? $tpl['widgets'] : array() as $w) {
        $kind = (is_array($w) && isset($w['config']['regionType'])) ? (string)$w['config']['regionType'] : '';
        if ($kind !== '' && isset($by_kind[$kind])) $types[$by_kind[$kind]] = true;
    }
    return array_keys($types);
}

/**
 * The feature page types left without a page: those the site has no page
 * for and the start does not write. Pure.
 *
 * @param array $site_types  types the site already has a page for
 * @param array $start_types types the start's pages carry
 * @param bool  $shop        the shop is switched on
 * @return array page type names, in pg_feature_page_types() order
 */
function pg_feature_pages_left($site_types, $start_types, $shop)
{
    $have = array();
    foreach (array_merge((array)$site_types, (array)$start_types) as $type) $have[(string)$type] = true;
    $left = array();
    foreach (pg_feature_page_types($shop) as $type) {
        if (!isset($have[$type])) $left[] = $type;
    }
    return $left;
}

// The hello-pinegrap page keys that stand in for the feature page types, in
// the order they are written.
function _pg_feature_pages_key_map()
{
    return array(
        'login'                 => 'login',
        'registration entrance' => 'register',
        'forgot password'       => 'forgot_password',
        'set password'          => 'set_password',
        'logout'                => 'logout',
        'my account'            => 'my_account',
        'my account profile'    => 'profile',
        'change password'       => 'change_password',
        'email preferences'     => 'email_preferences',
        'update address book'   => 'address_book',
        'search results'        => 'search',
        'shopping cart'         => 'cart',
        'express order'         => 'checkout',
        'view order'            => 'order',
    );
}

// The hello-pinegrap page key for one type, or ''. Pure.
function pg_feature_pages_template_key($type)
{
    $map = _pg_feature_pages_key_map();
    return isset($map[(string)$type]) ? $map[(string)$type] : '';
}

// The hello-pinegrap page keys for the types, in the order they are written;
// a type no page stands in for is dropped. Pure.
function pg_feature_pages_template_keys($types)
{
    $want = array();
    foreach ((array)$types as $type) $want[(string)$type] = true;
    $keys = array();
    foreach (_pg_feature_pages_key_map() as $type => $key) {
        if (isset($want[$type])) $keys[] = $key;
    }
    return $keys;
}

/**
 * A template tree without its links to template pages that are not written.
 * Pure.
 *
 * A node whose href is {{page:<key>}} or {{tab:<key>}} for a key not in
 * $keys goes with what it holds: hello-pinegrap's link cards are the link
 * itself, so the account's Inbox and Staff Directory cards go and leave no
 * hole. The staff area's card goes with the staff pages (__staff_url).
 *
 * @param array $node a tree node
 * @param array $keys the page keys written
 * @return array|null the node, or null when it goes
 */
function pg_feature_pages_prune($node, $keys)
{
    if (!is_array($node)) return $node;
    $written = array();
    foreach ((array)$keys as $k) $written[(string)$k] = true;
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
    $href = isset($props['href']) && is_string($props['href']) ? $props['href'] : '';
    if ($href !== '' && preg_match('/^\{\{(?:page|tab):([a-z0-9_-]+)\}\}$/', $href, $m) && !isset($written[$m[1]])) {
        return null;
    }
    if (isset($props['_bindings']['href']) && $props['_bindings']['href'] === '__staff_url' && !isset($written['staff'])) {
        return null;
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        $children = array();
        foreach ($node['children'] as $child) {
            $kept = pg_feature_pages_prune($child, $keys);
            if ($kept !== null) $children[] = $kept;
        }
        $node['children'] = $children;
    }
    return $node;
}

// A copy of a node without editor ids, a shared component's placeholder
// without children (its row draws it).
function _pg_feature_pages_copy($node)
{
    if (!is_array($node)) return $node;
    unset($node['_id']);
    if (isset($node['type']) && $node['type'] === 'shared_ref') {
        $node['children'] = array();
        return $node;
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $i => $child) $node['children'][$i] = _pg_feature_pages_copy($child);
    }
    return $node;
}

/**
 * The new design's frame, read from one of its page trees. Pure.
 *
 * The root's own props, the run of top parts before the content that are a
 * shared component, a header or a navigation, and the run after it that are
 * a shared component or a footer. A design without them frames nothing.
 *
 * @param array|null $tree a page tree of the design
 * @return array('props' => array, 'before' => nodes, 'after' => nodes)
 */
function pg_feature_pages_frame($tree)
{
    $frame = array('props' => array(), 'before' => array(), 'after' => array());
    if (!is_array($tree) || !isset($tree['type']) || $tree['type'] !== 'root') return $frame;
    if (isset($tree['props']) && is_array($tree['props'])) {
        $frame['props'] = isset($tree['props']['cssClass']) ? array('cssClass' => (string)$tree['props']['cssClass']) : array();
    }
    $children = (isset($tree['children']) && is_array($tree['children'])) ? array_values($tree['children']) : array();
    $is = function ($node, $tags) {
        if (!is_array($node) || !isset($node['type'])) return false;
        if ($node['type'] === 'shared_ref') return true;
        return $node['type'] === 'semantic' && isset($node['props']['tag']) && in_array($node['props']['tag'], $tags, true);
    };
    $n = count($children);
    $start = 0;
    while ($start < $n && $is($children[$start], array('header', 'nav'))) {
        $frame['before'][] = _pg_feature_pages_copy($children[$start]);
        $start++;
    }
    $end = $n - 1;
    $after = array();
    while ($end >= $start && $is($children[$end], array('footer'))) {
        array_unshift($after, _pg_feature_pages_copy($children[$end]));
        $end--;
    }
    $frame['after'] = $after;
    return $frame;
}

// A page tree: the frame's parts around a main element holding $content.
// Pure.
function pg_feature_pages_framed_tree($frame, $content)
{
    $main = array('type' => 'semantic', 'props' => array('tag' => 'main', 'cssClass' => '', 'customName' => lang('Main Content')),
        'children' => array_values((array)$content));
    $props = (isset($frame['props']) && is_array($frame['props'])) ? $frame['props'] : array();
    if (!isset($props['cssClass'])) $props['cssClass'] = '';
    return array('type' => 'root', 'props' => $props, 'children' => array_merge(
        isset($frame['before']) ? array_values((array)$frame['before']) : array(),
        array($main),
        isset($frame['after']) ? array_values((array)$frame['after']) : array()));
}

// The children of a template page's main element, or the whole tree's when
// it has none.
function _pg_feature_pages_main_children($tree)
{
    if (!is_array($tree)) return array();
    foreach ((isset($tree['children']) && is_array($tree['children'])) ? $tree['children'] : array() as $child) {
        if (is_array($child) && isset($child['type']) && $child['type'] === 'semantic'
            && isset($child['props']['tag']) && $child['props']['tag'] === 'main') {
            return isset($child['children']) && is_array($child['children']) ? $child['children'] : array();
        }
    }
    return isset($tree['children']) && is_array($tree['children']) ? $tree['children'] : array();
}

/**
 * hello-pinegrap cut down to the pages for $keys, framed in the new design.
 * Pure.
 *
 * Each page keeps its words, settings and widgets; its tree is its main
 * content in $frame. The search page keeps its page header and the search
 * widget: its topics and questions are about the template's other pages.
 * Widgets go with their page. No shared part, catalog or contact group is
 * made, and the pages go into two folders of their own: feature-pages
 * (public) and members (registration) under it.
 *
 * @param array $tpl   hello-pinegrap (pg_design_template())
 * @param array $keys  page keys (pg_feature_pages_template_keys())
 * @param array $frame pg_feature_pages_frame()
 * @return array a template array pg_design_template_prepare_from() takes
 */
function pg_feature_pages_template($tpl, $keys, $frame)
{
    $want = array();
    foreach ((array)$keys as $k) $want[(string)$k] = true;
    $pages = array();
    foreach ((isset($tpl['pages']) && is_array($tpl['pages'])) ? $tpl['pages'] : array() as $p) {
        $key = isset($p['key']) ? (string)$p['key'] : '';
        if (!isset($want[$key]) || !isset($p['tree'])) continue;
        $main = _pg_feature_pages_main_children($p['tree']);
        if ($key === 'search') {
            $content = array();
            if (isset($main[0]['props']['tag']) && $main[0]['props']['tag'] === 'header') $content[] = $main[0];
            $content[] = array('type' => 'semantic', 'props' => array('tag' => 'section', 'cssClass' => 'py-5', 'customName' => lang('Content')), 'children' => array(
                array('type' => 'container', 'props' => array('fluid' => false, 'cssClass' => ''), 'children' => array(
                    array('type' => 'shared_ref', 'props' => array('templateWidget' => 'site_search'), 'children' => array()),
                )),
            ));
            $main = $content;
        }
        $kept = array();
        foreach ($main as $node) {
            $node = pg_feature_pages_prune($node, array_keys($want));
            if ($node !== null) $kept[] = $node;
        }
        $p['tree'] = pg_feature_pages_framed_tree($frame, $kept);
        $p['folder'] = (isset($p['folder']) && $p['folder'] === 'registration') ? 'registration' : 'public';
        unset($p['form'], $p['comments']);
        $pages[] = $p;
    }
    $widgets = array();
    foreach ((isset($tpl['widgets']) && is_array($tpl['widgets'])) ? $tpl['widgets'] : array() as $wkey => $w) {
        if (!isset($w['page']) || !isset($want[(string)$w['page']])) continue;
        if (isset($w['tree']) && is_array($w['tree'])) $w['tree'] = pg_feature_pages_prune($w['tree'], array_keys($want));
        $widgets[$wkey] = $w;
    }
    $out = $tpl;
    unset($out['catalog'], $out['contact_groups'], $out['ad_regions'], $out['queue_places'], $out['assets']);
    $out['pages']   = $pages;
    $out['widgets'] = $widgets;
    $out['shared']  = array();
    $out['folders'] = array(
        'public'       => array('name' => 'feature-pages', 'access' => 'public'),
        'registration' => array('name' => 'members', 'parent' => 'public', 'access' => 'registration'),
    );
    return $out;
}

// The feature page types the site has a page for: a page of the classic
// type, or a page carrying the widget that stands in for it, anywhere but
// the recycle bin (a draft counts: it is a design's page waiting for
// Publish).
function pg_feature_pages_site_types($shop)
{
    $map = pg_sw_page_type_widgets();
    $designed = function_exists('pg_multi_page_design_ready') && pg_multi_page_design_ready();
    $have = array();
    foreach (pg_feature_page_types($shop) as $type) {
        if (pg_page_type_live_row($type) !== null
            || ($designed && isset($map[$type]) && pg_sw_widget_pages($map[$type]))) {
            $have[] = $type;
        }
    }
    return $have;
}

// The shop is switched on.
function _pg_feature_pages_shop()
{
    return defined('ECOMMERCE') && ECOMMERCE;
}

// hello-pinegrap cut down to the pages this site is missing now, framed in
// $frame, or null when nothing is missing (or the template is not there).
function _pg_feature_pages_missing_template($frame)
{
    $shop = _pg_feature_pages_shop();
    $keys = pg_feature_pages_template_keys(pg_feature_pages_left(pg_feature_pages_site_types($shop), array(), $shop));
    if (!$keys) return null;
    $tpl = pg_design_template(pg_feature_pages_template_id());
    if (!is_array($tpl) || empty($tpl['builtin'])) return null;
    return pg_feature_pages_template($tpl, $keys, $frame);
}

// The editor's hidden field for a new design that is not opened from a
// template: the widget kinds whose layouts the editor builds
// (StyleDesigner.starterTree()) for the pages this site is missing; the
// editor fills it on save. '' when nothing is missing.
function pg_feature_pages_editor_field()
{
    if (!function_exists('pg_multi_page_design_ready') || !pg_multi_page_design_ready()) return '';
    $sub = _pg_feature_pages_missing_template(pg_feature_pages_frame(null));
    if ($sub === null || !$sub['pages']) return '';
    return '<input type="hidden" id="sd-feature-starters" name="feature_starters" value="" data-kinds="'
        . h(implode(',', pg_design_template_starter_kinds($sub))) . '">';
}

/**
 * Write the feature pages the site is missing into a design that was just
 * saved for the first time.
 *
 * The frame is the design's home page (else its first page); the pages are
 * drafts when it is one, so they go live with the design's Publish. A write
 * that fails takes back what it wrote.
 *
 * @param int   $style_id the new design
 * @param array $user     the saving user (id, role, username)
 * @param array $starters widget kind => layout the editor built
 * @return array('titles' => page titles written, 'error' => text or '')
 */
function pg_feature_pages_write($style_id, $user, $starters)
{
    $out = array('titles' => array(), 'error' => '');
    $style_id = (int)$style_id;
    if ($style_id <= 0 || !function_exists('pg_multi_page_design_ready') || !pg_multi_page_design_ready()) return $out;

    $frame_row = db_item("SELECT page_id, page_folder FROM page
        WHERE page_style = '$style_id' AND " . pg_page_visual_design_sql() . pg_designer_not_binned_sql('page_folder') . "
        ORDER BY (page_home = 'yes') DESC, page_id LIMIT 1");
    $frame_tree = is_array($frame_row) ? json_decode(pg_page_tree_json((int)$frame_row['page_id']), true) : null;
    $sub = _pg_feature_pages_missing_template(pg_feature_pages_frame($frame_tree));
    if ($sub === null || !$sub['pages']) return $out;
    $draft_folder = function_exists('pg_page_draft_folder_id') ? (int)pg_page_draft_folder_id(false) : 0;
    $draft = is_array($frame_row) && $draft_folder > 0 && (int)$frame_row['page_folder'] === $draft_folder;

    $missing_error = lang('The sign-in, account and search pages could not be added to the design. Add their widgets to pages of the design.');
    $starters = is_array($starters) ? $starters : array();
    foreach (pg_design_template_starter_kinds($sub) as $kind) {
        if (!isset($starters[$kind]) || !is_array($starters[$kind])) {
            $out['error'] = $missing_error;
            return $out;
        }
    }

    $tp = pg_design_template_prepare_from($sub, $user);
    if (empty($tp['ok'])) {
        $out['error'] = $missing_error;
        return $out;
    }
    $row_ids = array();
    foreach (array_merge($tp['widgets'], $tp['shared']) as $r) $row_ids[] = (int)$r['id'];
    $written = array();
    $undo = function () use (&$written, $row_ids, $tp) {
        foreach ($written as $pid) db("DELETE FROM page WHERE page_id = '" . (int)$pid . "' LIMIT 1");
        pg_design_template_discard($row_ids);
        foreach (array_reverse($tp['folders']) as $f) {
            $fid = (int)$f['folder_id'];
            if ($fid <= 0) continue;
            if ((int)db_value("SELECT COUNT(*) FROM folder WHERE folder_parent = '$fid'") > 0) continue;
            if ((int)db_value("SELECT COUNT(*) FROM page WHERE page_folder = '$fid'") > 0) continue;
            if ((int)db_value("SELECT COUNT(*) FROM files WHERE folder = '$fid'") > 0) continue;
            db("DELETE FROM folder WHERE folder_id = '$fid' LIMIT 1");
        }
    };

    // The layouts the editor built, written to the rows prepare made with a
    // placeholder.
    foreach ($tp['widgets'] as $w) {
        if (empty($w['starter'])) continue;
        $kind = pg_sw_widget_kind(json_decode((string)$w['system_region_config'], true));
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');
        $tree = isset($starters[$kind]) ? _pg_tpl_clean_starter(pg_design_template_starter_add($starters[$kind], isset($w['starter_add']) ? $w['starter_add'] : null), 'tpl_' . substr(md5(uniqid('', true)), 0, 6) . '_') : null;
        $json = is_array($tree) ? pg_designer_tree_encode($tree) : '';
        if ($json === '') {
            $undo();
            $out['error'] = $missing_error;
            return $out;
        }
        db("UPDATE shared_components SET tree_json = '" . e($json) . "', updated_at = '" . time() . "' WHERE id = '" . (int)$w['id'] . "' LIMIT 1");
    }

    $pages = array();
    foreach ($tp['pages'] as $p) {
        $tree = $p['tree'];
        $n = 0;
        _pg_tpl_assign_ids($tree, 'sd_', $n);
        $pages[] = array(
            'key'                   => (string)$p['tab_key'],
            'template_key'          => (string)$p['key'],
            'page_id'               => 0,
            'page_name'             => (string)$p['page_name'],
            'page_folder'           => (int)$p['page_folder'],
            'page_title'            => (string)$p['page_title'],
            'page_meta_description' => (string)$p['page_meta_description'],
            'page_search'           => (int)$p['page_search'],
            'page_search_keywords'  => '',
            'page_sitemap'          => (int)$p['page_sitemap'],
            'page_noindex'          => (int)$p['page_noindex'],
            'page_nofollow'         => 0,
            'page_home'             => 0,
            'page_draft'            => $draft ? 1 : 0,
            'pg_comments'           => 0,
            'tree_json'             => pg_designer_tree_encode($tree),
        );
    }
    foreach ($pages as $p) {
        $r = pg_designer_save_page(0, $p, $user, true);
        if (!empty($r['errors'])) {
            $undo();
            $out['error'] = $missing_error;
            return $out;
        }
    }
    $tab_ids = array();
    $tab_id_map = array();
    foreach ($pages as $p) {
        $p['revision_source'] = 'import';
        $r = pg_designer_save_page($style_id, $p, $user, false);
        if (empty($r['ok']) || (int)$r['page_id'] <= 0) {
            $undo();
            $out['error'] = $missing_error;
            return $out;
        }
        $written[] = (int)$r['page_id'];
        $tab_ids[$p['key']] = (int)$r['page_id'];
        $tab_id_map[] = array('key' => (string)$p['key'], 'page_id' => (int)$r['page_id']);
        $out['titles'][] = (string)$p['page_title'];
    }

    // Widget settings that named a page before it had an id (the sign-in's
    // registration link, the cart's checkout).
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
    pg_designer_resolve_tab_refs($pages, $tab_ids);
    pg_designer_resolve_page_tab_refs($pages, $tab_id_map, $tab_ids);
    // The new design's own header or footer may hold a form.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_widget_settle.php');
    foreach ($tab_ids as $page_id) pg_form_page_settle($page_id, (int)$user['id']);
    if (function_exists('pg_search_index_refresh_soon')) pg_search_index_refresh_soon();
    return $out;
}

/**
 * What my_account.php answers. Pure.
 *
 * The site's account page when it has one; without it a signed-out visitor
 * goes to the sign-in, which brings them back, and a signed-in member gets
 * the built-in account screen. Before, the missing page sent everybody to
 * the site root, which answered 404 on a site without a home page.
 *
 * @param string|false $page_url  get_page_type_url('my account')
 * @param bool         $signed_in the visitor is signed in
 * @param string       $login_url where a signed-out visitor signs in
 * @return array('go' => address) or array('screen' => true)
 */
function pg_my_account_answer($page_url, $signed_in, $login_url)
{
    if (is_string($page_url) && $page_url !== '') return array('go' => $page_url);
    if (!$signed_in && (string)$login_url !== '') return array('go' => (string)$login_url);
    return array('screen' => true);
}

/**
 * Where a member's account screens send them back to My Account: the site's
 * account page, else the built-in account screen (my_account.php). Pure.
 *
 * Without the page, get_page_type_url() answers false: a save went to the
 * site root (a 404 on a site without a home page) and a Cancel button
 * reloaded the form it stood on.
 *
 * @param string|false $page_url      get_page_type_url('my account')
 * @param string       $software_path PATH . SOFTWARE_DIRECTORY
 * @return string
 */
function pg_my_account_url($page_url, $software_path)
{
    if (is_string($page_url) && $page_url !== '') return $page_url;
    return rtrim((string)$software_path, '/') . '/my_account.php';
}

// The built-in account screen of a site without a my account page: who is
// signed in and the account's own screens.
function pg_my_account_screen()
{
    $user = isset($_SESSION['sessionuserid']) ? pg_load_user_row((int)$_SESSION['sessionuserid']) : null;
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY;
    $links = array(
        array('bi-person-vcard', lang('My Profile'), $base . '/my_account_profile.php'),
        array('bi-envelope-paper', lang('Email Preferences'), $base . '/email_preferences.php'),
    );
    $change = get_page_type_url('change password');
    if ($change) $links[] = array('bi-shield-lock', lang('Change Password'), $change);
    $links[] = array('bi-box-arrow-right', lang('Logout'), $base . '/logout.php?token=' . urlencode((string)($_SESSION['software']['token'] ?? '')));
    $list = '';
    foreach ($links as $l) {
        $list .= '<a class="list-group-item list-group-item-action" href="' . h($l[2]) . '"><i class="bi ' . h($l[0]) . ' me-3" aria-hidden="true"></i>' . h($l[1]) . '</a>';
    }
    $who = is_array($user) ? (string)(!empty($user['email_address']) ? $user['email_address'] : (isset($user['username']) ? $user['username'] : '')) : '';
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/confirm_address.php');
    $form = new liveform('my_account');
    $messages = $form->get_messages();
    $form->remove();
    $body = $messages . ($who !== '' ? '<p class="fg-secondary mb-5">' . h(lang(array('string' => 'Signed in as {var:1}', 'vars' => array($who)))) . '</p>' : '')
        . (is_array($user) ? pg_confirm_address_block((int)$user['id'], 'address', '', 'panel')
            . pg_membership_account_note((int)$user['id'], 'theme-warning') : '')
        . '<div class="list-group">' . $list . '</div>';
    return output_header_secure(array('title' => lang('My Account'), 'icon' => 'account'))
        . pg_secure_card('bi-person-circle', lang('My Account'), $body)
        . output_footer_secure();
}
