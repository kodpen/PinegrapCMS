<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The site kit: the parts every whole site needs to work, as one builder.
 * The account pages, the inbox with the contact form, the staff area, the
 * blog, the shop, the support center search, the error page and the e-mail
 * pages they send, with their folders, widgets, forms and comments, in the
 * design template format (pg_design_template_prepare_from(),
 * pg_design_template_publish()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php. Every design template writes these pages again
// in its own file; a site made another way (Describe it) made none of them.
// The kit is cut out of hello-pinegrap as it ships, so it holds what a
// template site holds: the same page keys, folders, settings keys, forms,
// comments and e-mail pages. A page tree is the page's content alone, for
// the caller to frame in the site's own header and footer; a widget whose
// layout is a plain look gets the editor's starter of its kind, so the
// site's theme gives the look.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The template the kit is cut from.
function pg_site_kit_source_id()
{
    return 'hello-pinegrap';
}

/**
 * The kit's parts: the template pages each one is made of, the widgets the
 * site's header places for it, and the parts it cannot work without. Pure.
 *
 * @return array part => array('pages' => keys, 'header' => widget keys, 'needs' => parts)
 */
function pg_site_kit_parts()
{
    return array(
        'account' => array(
            'pages'  => array('login', 'register', 'forgot_password', 'set_password', 'logout', 'my_account', 'profile',
                              'change_password', 'email_preferences', 'email_account_welcome', 'email_password_reset'),
            'header' => array('login_region'),
            'needs'  => array(),
        ),
        // The contact form opens a conversation the member follows in the inbox.
        'inbox' => array(
            'pages'  => array('contact', 'inbox', 'conversation', 'email_new_message', 'email_message_received', 'email_reply'),
            'header' => array(),
            'needs'  => array('account'),
        ),
        'staff' => array(
            'pages'  => array('staff', 'staff_entry', 'staff_directory'),
            'header' => array(),
            'needs'  => array('account'),
        ),
        // The e-mail of a comment on a page open to everybody: the blog's
        // posts and the forum capability's topics send the same one.
        'comment' => array(
            'pages'  => array('email_comment'),
            'header' => array(),
            'needs'  => array(),
        ),
        // The posts are written on a staff page (blog_new, private folder).
        'blog' => array(
            'pages'  => array('blog', 'blog_post', 'blog_new', 'blog_category_new'),
            'header' => array(),
            'needs'  => array('staff', 'comment'),
        ),
        'shop' => array(
            'pages'  => array('shop', 'product', 'cart', 'checkout', 'order', 'address_book', 'favourites', 'email_order'),
            'header' => array('cart_link'),
            'needs'  => array('account'),
        ),
        'search' => array('pages' => array('search'), 'header' => array(), 'needs' => array()),
        'error'  => array('pages' => array('error'), 'header' => array(), 'needs' => array()),
    );
}

/**
 * The parts asked for with the parts they need, in pg_site_kit_parts()
 * order; an unknown name is dropped. Pure.
 *
 * @param array $parts part names
 * @return array part names
 */
function pg_site_kit_resolve_parts($parts)
{
    $all = pg_site_kit_parts();
    $want = array();
    $add = function ($part) use (&$add, &$want, $all) {
        $part = (string)$part;
        if (!isset($all[$part]) || isset($want[$part])) return;
        $want[$part] = true;
        foreach ($all[$part]['needs'] as $need) $add($need);
    };
    foreach ((array)$parts as $part) $add($part);
    $out = array();
    foreach ($all as $part => $def) {
        if (isset($want[$part])) $out[] = $part;
    }
    return $out;
}

// The template page keys of the parts (resolved), each once. Pure.
function pg_site_kit_page_keys($parts)
{
    $all = pg_site_kit_parts();
    $keys = array();
    foreach (pg_site_kit_resolve_parts($parts) as $part) {
        foreach ($all[$part]['pages'] as $key) $keys[$key] = true;
    }
    return array_keys($keys);
}

// The widget kinds whose template layout the kit keeps: a form's fields,
// views and comments bound to the kit's own forms and words, the account
// e-mails' open body, and the account menu and page whose links lead to
// the kit's inbox and staff pages. Every other widget opens with the
// editor's starter of its kind (StyleDesigner.starterTree()). Pure.
function pg_site_kit_own_tree_kinds()
{
    return array('custom_form', 'form_list_view', 'form_item_view', 'comments', 'comments_recent',
        'account_email', 'my_account', 'login_region');
}

// The e-mail pages: sent as a mail body, their tree is the mail frame,
// kept whole with its inline styles. Pure.
function pg_site_kit_email_pages()
{
    return array('email_account_welcome', 'email_password_reset', 'email_new_message', 'email_message_received',
        'email_reply', 'email_comment', 'email_order');
}

// The pages whose template content beside the widget is about the
// template's other pages (the support center's topics and questions, the
// contact page's sample address): the page header and the widgets stay.
function _pg_site_kit_bare_pages()
{
    return array('contact', 'search');
}

// The search page's name: the noun ("Arama"), which the address key holds.
// The key 'Search' is the word on a search button, a verb in most languages.
function pg_site_kit_search_title()
{
    $word = (string)lang('search');
    return mb_strtoupper(mb_substr($word, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($word, 1, null, 'UTF-8');
}

// The pages the kit names itself, by what they hold there: hello's Support
// Center is a search page once its topics and questions are left out
// (_pg_site_kit_bare_pages()).
function _pg_site_kit_named_pages()
{
    return array(
        'search' => array('name' => lang('search'), 'title' => pg_site_kit_search_title(), 'meta_description' => lang('Search the whole site')),
    );
}

// The template widgets a tree places, in order.
function _pg_site_kit_widget_refs($node, &$refs)
{
    if (!is_array($node)) return;
    if (isset($node['type']) && $node['type'] === 'shared_ref' && isset($node['props']['templateWidget'])) {
        $refs[] = (string)$node['props']['templateWidget'];
    }
    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
        _pg_site_kit_widget_refs($child, $refs);
    }
}

// A bare page's content: its page header, then its widgets. One that keeps
// hello's layout ($own: widget keys) stood in hello's section, so it gets a
// section; the editor's starters bring a container themselves.
function _pg_site_kit_bare_content($main, $own)
{
    $content = array();
    if (isset($main[0]['props']['tag']) && $main[0]['props']['tag'] === 'header') $content[] = $main[0];
    $refs = array();
    foreach ($main as $node) _pg_site_kit_widget_refs($node, $refs);
    foreach ($refs as $ref) {
        $placed = array('type' => 'shared_ref', 'props' => array('templateWidget' => $ref), 'children' => array());
        $content[] = !isset($own[$ref]) ? $placed : array('type' => 'semantic', 'props' => array('tag' => 'section', 'cssClass' => 'py-5', 'customName' => lang('Content')), 'children' => array(
            array('type' => 'container', 'props' => array('fluid' => false, 'cssClass' => ''), 'children' => array($placed)),
        ));
    }
    return $content;
}

// The pages that hold a widget whose starter prints no h1, with the line
// under their title. The other widgets' starters bring an h1 themselves.
function _pg_site_kit_headed_pages()
{
    return array(
        'cart'              => lang('Check your products before you order.'),
        'checkout'          => lang('Your details, delivery and payment.'),
        'order'             => lang('The details of your order.'),
        'profile'           => lang('Your name, phone and address.'),
        'email_preferences' => lang('The mailing lists you receive.'),
        'address_book'      => lang('Where your orders are sent.'),
    );
}

// The page header of the template's inner pages, the contact page's, with
// another title as its h1 and another line under it; null without one. Pure.
function _pg_site_kit_page_header($tpl, $title, $lead)
{
    $header = null;
    foreach ((isset($tpl['pages']) && is_array($tpl['pages'])) ? $tpl['pages'] : array() as $p) {
        if (!isset($p['key'], $p['tree']) || $p['key'] !== 'contact') continue;
        $main = _pg_feature_pages_main_children($p['tree']);
        if (isset($main[0]['props']['tag']) && $main[0]['props']['tag'] === 'header') $header = $main[0];
    }
    if ($header === null) return null;
    $fill = function ($node) use (&$fill, $title, $lead) {
        $type = isset($node['props']['contentType']) ? $node['props']['contentType'] : '';
        if ($type === 'heading') $node['props']['text'] = $title;
        if ($type === 'paragraph') $node['props']['text'] = $lead;
        if (!empty($node['children'])) $node['children'] = array_map($fill, $node['children']);
        return $node;
    };
    return $fill($header);
}

// A tree whose h1 with the page's old title shows the new one. Titles are
// plain text and a heading prints its text as markup. Pure.
function _pg_site_kit_retitle($node, $old, $new)
{
    if (!is_array($node)) return $node;
    if (isset($node['props']['tag'], $node['props']['text']) && $node['props']['tag'] === 'h1'
        && ($node['props']['text'] === $old || $node['props']['text'] === htmlspecialchars($old, ENT_NOQUOTES, 'UTF-8'))) {
        $node['props']['text'] = htmlspecialchars($new, ENT_NOQUOTES, 'UTF-8');
    }
    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $i => $child) {
        $node['children'][$i] = _pg_site_kit_retitle($child, $old, $new);
    }
    return $node;
}

/**
 * Widget settings without their links to pages the kit does not make. Pure.
 *
 * A value that is a whole {{tab:<key>}} for a key not in $keys becomes '':
 * the widget then falls back as it does on a site without that page.
 *
 * @param mixed $cfg  the widget's config
 * @param array $keys the kit's page keys
 * @return mixed
 */
function pg_site_kit_config($cfg, $keys)
{
    if (!is_array($cfg)) return $cfg;
    $made = array_flip(array_map('strval', (array)$keys));
    foreach ($cfg as $name => $value) {
        if (is_string($value) && preg_match('/^\{\{tab:([a-z0-9_-]+)\}\}$/', $value, $m) && !isset($made[$m[1]])) {
            $cfg[$name] = '';
        }
    }
    return $cfg;
}

/**
 * The kit cut out of the template: the pages of $parts (and the parts they
 * need), their widgets and the header's, in the template format. Pure.
 *
 * Each page keeps its key, name, folder, title, flags, comments and form
 * settings, the search page but for its names (_pg_site_kit_named_pages());
 * a form's sample records are left out (the site starts empty).
 * Its tree is its content in a main element with no header or footer
 * around it, under a page header where neither the page nor its widget has
 * an h1 (_pg_site_kit_headed_pages()); links to pages outside the kit go
 * (pg_feature_pages_prune()). E-mail pages keep their mail frame and the
 * e-mail header and footer they share. The header's widgets ('page' => '')
 * are listed under 'header_widgets' for the site's header to place.
 *
 * @param array $tpl   the source template (pg_design_template())
 * @param array $parts part names (pg_site_kit_parts())
 * @return array a template array; 'kit_parts' names the parts it holds
 */
function pg_site_kit_template($tpl, $parts)
{
    $all = pg_site_kit_parts();
    $parts = pg_site_kit_resolve_parts($parts);
    $keys = pg_site_kit_page_keys($parts);
    $header = array();
    foreach ($parts as $part) {
        foreach ($all[$part]['header'] as $wkey) $header[$wkey] = true;
    }
    $cut = pg_site_kit_cut($tpl, $keys, $keys, $header, pg_site_kit_email_pages(), _pg_site_kit_bare_pages());
    $headed = _pg_site_kit_headed_pages();
    $named = _pg_site_kit_named_pages();
    foreach ($cut['pages'] as $i => $p) {
        if (isset($named[$p['key']])) {
            $p['tree'] = _pg_site_kit_retitle($p['tree'], (string)$p['title'], $named[$p['key']]['title']);
            $p = array_merge($p, $named[$p['key']]);
            $cut['pages'][$i] = $p;
        }
        if (!isset($headed[$p['key']])) continue;
        $top = _pg_site_kit_page_header($tpl, (string)$p['title'], $headed[$p['key']]);
        if ($top === null) continue;
        $main = array_merge(array($top), _pg_feature_pages_main_children($p['tree']));
        $cut['pages'][$i]['tree'] = pg_feature_pages_framed_tree(array('props' => array(), 'before' => array(), 'after' => array()), $main);
    }

    return $cut + array(
        'header_widgets' => array_keys(array_intersect_key($header, $cut['widgets'])),
        'kit_parts'      => $parts,
    );
}

/**
 * Some pages of a template with their widgets, in the template format, for
 * the site's own frame and theme (pg_site_kit_template(),
 * pg_site_capability_template()). Pure.
 *
 * @param array $tpl    the source template
 * @param array $pages  the page keys cut
 * @param array $keys   the page keys a link or a setting may lead to
 * @param array $loose  widget key => true: the widgets of no one page carried
 * @param array $emails the e-mail pages' keys: their mail frame is kept
 * @param array $bare   the pages kept as their page header and widgets alone
 * @return array name, version, framework, folders, pages, widgets, shared
 */
function pg_site_kit_cut($tpl, $pages, $keys, $loose, $emails, $bare = array())
{
    $want = array_flip($pages);
    $bare = array_flip($bare);
    $emails = array_flip($emails);
    $empty_frame = array('props' => array(), 'before' => array(), 'after' => array());
    $own = array_flip(pg_site_kit_own_tree_kinds());
    $own_widgets = array_filter((isset($tpl['widgets']) && is_array($tpl['widgets'])) ? $tpl['widgets'] : array(), function ($w) use ($own) {
        return isset($own[pg_sw_widget_kind(isset($w['config']) ? $w['config'] : array())]);
    });

    $out = array();
    $mail = false;
    foreach ((isset($tpl['pages']) && is_array($tpl['pages'])) ? $tpl['pages'] : array() as $p) {
        $key = isset($p['key']) ? (string)$p['key'] : '';
        if (!isset($want[$key]) || !isset($p['tree'])) continue;
        if (isset($emails[$key])) {
            $mail = true;
            $p['tree'] = pg_feature_pages_prune($p['tree'], $keys);
        } else {
            $main = _pg_feature_pages_main_children($p['tree']);
            if (isset($bare[$key])) $main = _pg_site_kit_bare_content($main, $own_widgets);
            $kept = array();
            foreach ($main as $node) {
                $node = pg_feature_pages_prune($node, $keys);
                if ($node !== null) $kept[] = $node;
            }
            $p['tree'] = pg_feature_pages_framed_tree($empty_frame, $kept);
        }
        if (isset($p['form']) && is_array($p['form'])) {
            unset($p['form']['sample_records']);
            $p['form'] = pg_site_kit_config($p['form'], $keys);
        }
        $out[] = $p;
    }

    $widgets = array();
    foreach ((isset($tpl['widgets']) && is_array($tpl['widgets'])) ? $tpl['widgets'] : array() as $wkey => $w) {
        $wpage = isset($w['page']) ? (string)$w['page'] : '';
        if ($wpage === '' ? !isset($loose[$wkey]) : !isset($want[$wpage])) continue;
        $w['config'] = pg_site_kit_config(isset($w['config']) ? $w['config'] : array(), $keys);
        $kind = pg_sw_widget_kind($w['config']);
        if (isset($w['tree']) && is_array($w['tree'])) {
            $w['tree'] = (isset($own[$kind]) || isset($emails[$wpage]))
                ? pg_feature_pages_prune($w['tree'], $keys) : 'starter';
        }
        $widgets[$wkey] = $w;
    }

    $shared = array();
    if ($mail) {
        foreach (array('email_header', 'email_footer') as $skey) {
            if (isset($tpl['shared'][$skey])) $shared[$skey] = $tpl['shared'][$skey];
        }
    }
    $folders = (isset($tpl['folders']) && is_array($tpl['folders'])) ? $tpl['folders'] : array();
    if (isset($folders['root'])) $folders['root']['name'] = 'site';

    return array(
        'name'      => isset($tpl['name']) ? $tpl['name'] : '',
        'version'   => isset($tpl['version']) ? $tpl['version'] : '',
        'framework' => isset($tpl['framework']) ? $tpl['framework'] : 'bootstrap5',
        'folders'   => $folders,
        'pages'     => $out,
        'widgets'   => $widgets,
        'shared'    => $shared,
    );
}

// The kit of $parts cut from the template as it ships, or null when the
// template is not there.
function pg_site_kit($parts)
{
    $tpl = pg_design_template(pg_site_kit_source_id());
    if (!is_array($tpl) || empty($tpl['builtin'])) return null;
    return pg_site_kit_template($tpl, $parts);
}

/**
 * What a page shows below its title: its bands for a plan page that
 * stands for it and has a title and an intro of its own. The page header
 * gives only its lists and buttons. Pure.
 *
 * @param array $page a page of the kit or of a capability
 * @return array[] the bands; empty when the page places no widget (the
 *                 courses list is the plan page's own cards)
 */
function pg_site_kit_list($page)
{
    $refs = array();
    _pg_site_kit_widget_refs($page['tree'], $refs);
    if (!$refs) return array();

    $rest = function ($node) use (&$rest) {
        $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
        $type = isset($props['contentType']) ? $props['contentType'] : '';
        if ($type === 'heading' || $type === 'paragraph' || (isset($props['tag']) && $props['tag'] === 'nav')) return null;
        if (!empty($node['children'])) {
            $node['children'] = array_values(array_filter(array_map($rest, $node['children'])));
            if (!$node['children']) return null;
        }
        return $node;
    };

    $bands = array();
    foreach (_pg_feature_pages_main_children($page['tree']) as $band) {
        if (isset($band['props']['tag']) && $band['props']['tag'] === 'header') {
            $band = $rest($band);
            if ($band === null) continue;
            $band['props']['tag'] = 'section';
        }
        $bands[] = $band;
    }
    return $bands;
}

/**
 * The lists made for the plan pages that stand for a page, as the run
 * places them. Pure.
 *
 * @param array $shared pg_design_template_prepare_from()'s shared components
 * @param array $tabs   page key => the plan page's editor tab
 * @return array[] key, tab, widget (id, name)
 */
function pg_site_kit_stood_lists($shared, $tabs)
{
    $out = array();
    foreach ($shared as $row) {
        $key = (strpos($row['key'], 'stood_') === 0) ? substr($row['key'], 6) : '';
        if ($key !== '' && isset($tabs[$key])) {
            $out[] = array('key' => $key, 'tab' => $tabs[$key], 'widget' => array('id' => $row['id'], 'name' => $row['name']));
        }
    }
    return $out;
}

/**
 * The kit, or a capability (pg_site_capability_template()), as an approved
 * "Describe it" plan names it. Pure.
 *
 * Each kit page the plan lists takes the row's address as its page name
 * and the row's name as its title and heading. A kit page a plan page stands for
 * (stands: kit key => index in the plan's pages) is not made: the plan's
 * page is it, so its widgets go too and the links to it take the plan
 * page's address ('page_links', read by pg_design_template_prepare_from()).
 * What it lists (the shop's catalog, the blog's posts, a forum's topics)
 * becomes one shared component, 'stood_<key>', for the run to place on the
 * plan page (pg_site_kit_list()); a page with a form gives its form.
 * A page the plan does not list keeps the template's name.
 *
 * @param array $kit        pg_site_kit_template()
 * @param array $plan_kit   the plan's kit: pages (key, name, address), stands
 * @param array $plan_pages the plan's pages (name, address)
 * @return array the kit, ready for pg_design_template_prepare_from()
 */
function pg_site_kit_for_plan($kit, $plan_kit, $plan_pages)
{
    $max = function_exists('pg_site_plan_limits') ? pg_site_plan_limits()['address'] : 60;
    $address = function ($v) use ($max) {
        $v = function_exists('pg_site_plan_fold') ? pg_site_plan_fold($v) : '';
        return mb_substr($v, 0, $max);
    };
    $rows = array();
    foreach ((is_array($plan_kit) && isset($plan_kit['pages']) && is_array($plan_kit['pages'])) ? $plan_kit['pages'] : array() as $r) {
        if (!is_array($r) || !isset($r['key']) || !is_scalar($r['key'])) continue;
        $rows[(string)$r['key']] = array(
            'name'    => isset($r['name']) && is_scalar($r['name']) ? trim(mb_substr((string)$r['name'], 0, 255)) : '',
            'address' => isset($r['address']) ? $address($r['address']) : '',
        );
    }
    $plan_pages = is_array($plan_pages) ? array_values($plan_pages) : array();
    $stands = array();
    $tabs = array();
    foreach ((is_array($plan_kit) && isset($plan_kit['stands']) && is_array($plan_kit['stands'])) ? $plan_kit['stands'] : array() as $key => $i) {
        $i = is_numeric($i) ? (int)$i : -1;
        $to = ($i >= 0 && isset($plan_pages[$i]['address'])) ? $address($plan_pages[$i]['address']) : '';
        if ($to === '') continue;
        $stands[(string)$key] = $to;
        // The editor's tab of the plan page, which a setting names until
        // Publish gives the page its id.
        $tab = isset($plan_pages[$i]['tab']) && is_string($plan_pages[$i]['tab']) ? $plan_pages[$i]['tab'] : '';
        if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $tab)) $tabs[(string)$key] = $tab;
    }

    $pages = array();
    $links = array();
    $forms = array();
    $lists = array();
    foreach ((isset($kit['pages']) && is_array($kit['pages'])) ? $kit['pages'] : array() as $p) {
        $key = isset($p['key']) ? (string)$p['key'] : '';
        if (isset($stands[$key])) {
            $links[$key] = $stands[$key];
            if (isset($p['form']) && is_array($p['form'])) {
                $forms[$key] = $p['form'];
            } elseif ($bands = pg_site_kit_list($p)) {
                $lists[$key] = true;
                $kit['shared']['stood_' . $key] = array(
                    'name'  => (string)(isset($p['title']) ? $p['title'] : $key),
                    'tree'  => array('type' => 'root', 'props' => array(), 'children' => $bands),
                    'stood' => $key,
                );
            }
            continue;
        }
        if (isset($rows[$key])) {
            if ($rows[$key]['address'] !== '') $p['name'] = $rows[$key]['address'];
            if ($rows[$key]['name'] !== '') {
                if (isset($p['title'], $p['tree'])) $p['tree'] = _pg_site_kit_retitle($p['tree'], (string)$p['title'], $rows[$key]['name']);
                $p['title'] = $rows[$key]['name'];
            }
        }
        $pages[] = $p;
    }
    $widgets = array();
    foreach ((isset($kit['widgets']) && is_array($kit['widgets'])) ? $kit['widgets'] : array() as $wkey => $w) {
        $wpage = isset($w['page']) ? (string)$w['page'] : '';
        if ($wpage !== '' && isset($lists[$wpage])) {
            $w['page'] = '';
        } elseif ($wpage !== '' && isset($stands[$wpage])) {
            // A stood-for page's form goes on the plan page: its widget is
            // made on no page and marked with the page it stood on.
            $kind = function_exists('pg_sw_widget_kind') ? pg_sw_widget_kind(isset($w['config']) ? $w['config'] : array())
                : (isset($w['config']['regionType']) ? (string)$w['config']['regionType'] : '');
            if (!isset($forms[$wpage]) || $kind !== 'custom_form') continue;
            $w['page'] = '';
            $w['stood'] = $wpage;
        }
        $widgets[$wkey] = $w;
    }
    $kit['pages'] = $pages;
    $kit['widgets'] = $widgets;
    $kit['page_links'] = $links;
    $kit['tab_links'] = $tabs;
    $kit['stood_forms'] = $forms;
    return $kit;
}

/**
 * The switches of Site Settings > Features the kit's pages need, in the
 * order of pg_design_template_feature_names(): forms for a page with a
 * form (the contact form, the blog's), commerce for the shop. Pure.
 *
 * @param array $kit pg_site_kit_template()
 * @return string[]
 */
function pg_site_kit_features($kit)
{
    if (!is_array($kit)) return array();
    $need = array();
    if (isset($kit['kit_parts']) && is_array($kit['kit_parts']) && in_array('shop', $kit['kit_parts'], true)) $need['commerce'] = true;
    foreach ((isset($kit['pages']) && is_array($kit['pages'])) ? $kit['pages'] : array() as $p) {
        if (isset($p['form']) && is_array($p['form'])) $need['forms'] = true;
    }
    return array_values(array_filter(array('commerce', 'forms'), function ($n) use ($need) { return isset($need[$n]); }));
}

/**
 * What the Publish sheet sets up for a design that holds a run's kit
 * (designer/template_setup with `kit`): a template of no list, named for
 * the activity log, whose `features` are the kit's switches. Pure but for
 * lang().
 *
 * @param array $kit pg_site_kit_template()
 * @return array a template for pg_design_template_publish_preview() / _run()
 */
function pg_site_kit_setup_template($kit)
{
    return array(
        'name'     => lang('The pages the site needs to work'),
        'features' => pg_site_kit_features($kit),
        'pages'    => array(),
    );
}

/**
 * The template's widget rows by their key, read from the template_origin
 * of their settings (pg_design_template_prepare_from()'s widgets). Pure.
 *
 * @param array  $rows   id, name, system_region_config (JSON)
 * @param string $tpl_id the template the rows were made from
 * @return array key => array('id' => int, 'name' => string)
 */
function pg_site_kit_rows_by_key($rows, $tpl_id)
{
    $out = array();
    $prefix = (string)$tpl_id . '/';
    foreach (is_array($rows) ? $rows : array() as $r) {
        $cfg = isset($r['system_region_config']) && is_string($r['system_region_config']) ? json_decode($r['system_region_config'], true) : null;
        $origin = is_array($cfg) && isset($cfg['template_origin']) ? (string)$cfg['template_origin'] : '';
        if (strpos($origin, $prefix) !== 0) continue;
        $out[substr($origin, strlen($prefix))] = array('id' => (int)$r['id'], 'name' => isset($r['name']) ? (string)$r['name'] : '');
    }
    return $out;
}

/**
 * The kit of an approved "Describe it" plan, opened the way a design
 * template opens (pg_design_template_prepare_from()): folders made or
 * found again, a row a widget, the pages as the editor's tabs with their
 * form and comment settings. The kit is never the home page.
 *
 * The plan's legal answers (pg_site_plan.legal) add the legal pages it
 * makes (pg_site_legal_kit()); the answer names the rows left for later.
 * The plan's capabilities come after the kit in the same answer
 * (pg_site_capability_join()).
 *
 * @param array $plan_kit   the plan's kit (parts, pages, stands) and its
 *                          'capabilities' (keys, pages, stands)
 * @param array $plan_pages the plan's pages
 * @param array $user       the user opening it
 * @param array $legal      the plan's legal rows
 * @return array pg_design_template_prepare_from()'s answer, with 'header_widgets', 'legal_later',
 *               'legal_set', 'legal_later_keys'
 */
function pg_site_kit_prepare($plan_kit, $plan_pages, $user, $legal = array())
{
    $parts = (is_array($plan_kit) && isset($plan_kit['parts']) && is_array($plan_kit['parts'])) ? $plan_kit['parts'] : array();
    $parts = pg_site_kit_resolve_parts(array_filter($parts, 'is_string'));
    if (!$parts) return array('ok' => false, 'error' => lang('The plan names no pages the site needs.'));
    if (in_array('shop', $parts, true) && !(defined('ECOMMERCE') && ECOMMERCE)) {
        $parts = array_values(array_diff($parts, array('shop')));
    }
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_plan.php');
    $kit = pg_site_kit($parts);
    if (!is_array($kit)) return array('ok' => false, 'error' => lang('The template could not be found.'));
    $kit['id'] = pg_site_kit_source_id();
    $kit = pg_site_kit_for_plan($kit, $plan_kit, $plan_pages);
    $kit = pg_site_kit_held($kit, $plan_kit);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_legal.php');
    if (!function_exists('pg_legal_document_seller') && is_file(PG_FUNCTIONS_DIR . '/includes/fn/legal_documents.php')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/legal_documents.php');
    }
    $legal_rows = pg_site_legal_plan($legal);
    $kit = pg_site_legal_kit($kit, $legal_rows);
    $tp = pg_design_template_prepare_from($kit, $user);
    if (empty($tp['ok'])) return $tp;
    $tp['home_key'] = '';
    $tp['email_pages'] = pg_site_kit_email_pages();
    $tp['kit_parts'] = $kit['kit_parts'];
    $tp['legal_later'] = $kit['legal_later'];
    // The header's widgets as rows, for the run's header to place.
    $rows = pg_site_kit_rows_by_key($tp['widgets'], $kit['id']);
    $tp['header_widgets'] = array();
    foreach ($kit['header_widgets'] as $wkey) {
        if (isset($rows[$wkey])) $tp['header_widgets'][] = $rows[$wkey] + array('key' => $wkey);
    }
    // A stood-for page's form for the plan page's tab: its widget row and
    // the page's form settings, filled as the kit's pages were.
    $tp['stood'] = array();
    $tabs = array();
    foreach ($tp['pages'] as $p) $tabs[(string)$p['key']] = (string)$p['tab_key'];
    // The KVKK page and the checkout's Terms Page the plan points at, and
    // the rows left for later: the editor posts them after the save that
    // gives the made pages their ids (designer/site_legal_setup).
    $tp['legal_set'] = pg_site_legal_set_rows($legal_rows, $tabs);
    $tp['legal_later_keys'] = pg_site_legal_later_keys($legal_rows);
    $vars = array(
        'tabs'       => $tabs + $kit['tab_links'],
        'pages'      => array(),
        'page_names' => array(),
        'site_name'  => (defined('ORGANIZATION_NAME') && trim((string)ORGANIZATION_NAME) !== '') ? (string)ORGANIZATION_NAME : lang('My Site'),
        'site_email' => defined('EMAIL_ADDRESS') ? (string)EMAIL_ADDRESS : '',
        'year'       => date('Y'),
    );
    foreach ($kit['widgets'] as $wkey => $w) {
        $key = isset($w['stood']) ? (string)$w['stood'] : '';
        if ($key === '' || !isset($rows[$wkey]) || !isset($kit['tab_links'][$key]) || !isset($kit['stood_forms'][$key])) continue;
        $tp['stood'][] = array(
            'key'          => $key,
            'tab'          => $kit['tab_links'][$key],
            'widget'       => $rows[$wkey],
            'formSettings' => _pg_tpl_fill($kit['stood_forms'][$key], $vars),
        );
    }
    $tp['stood'] = array_merge($tp['stood'], pg_site_kit_stood_lists($tp['shared'], $kit['tab_links']));
    if (isset($plan_kit['capabilities']) && is_array($plan_kit['capabilities'])) {
        $names = array();
        foreach ($tp['pages'] as $p) $names[(string)$p['key']] = (string)$p['page_name'];
        $tp = pg_site_capability_join($tp, $plan_kit['capabilities'], $plan_pages, $vars['tabs'], $names + $kit['page_links'], $user);
    }
    return $tp;
}
