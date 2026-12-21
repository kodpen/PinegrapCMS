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
        // The posts are written on a staff page (blog_new, private folder).
        'blog' => array(
            'pages'  => array('blog', 'blog_post', 'blog_new', 'blog_category_new', 'email_reply'),
            'header' => array(),
            'needs'  => array('staff'),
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
        'email_reply', 'email_order');
}

function _pg_site_kit_is_email_page($key)
{
    return in_array((string)$key, pg_site_kit_email_pages(), true);
}

// The pages whose template content beside the widget is about the
// template's other pages (the support center's topics and questions, the
// contact page's sample address): the page header and the widgets stay.
function _pg_site_kit_bare_pages()
{
    return array('contact', 'search');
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

// A bare page's content: its page header, then its widgets in a section.
function _pg_site_kit_bare_content($main)
{
    $content = array();
    if (isset($main[0]['props']['tag']) && $main[0]['props']['tag'] === 'header') $content[] = $main[0];
    $refs = array();
    foreach ($main as $node) _pg_site_kit_widget_refs($node, $refs);
    $placed = array();
    foreach ($refs as $ref) {
        $placed[] = array('type' => 'shared_ref', 'props' => array('templateWidget' => $ref), 'children' => array());
    }
    $content[] = array('type' => 'semantic', 'props' => array('tag' => 'section', 'cssClass' => 'py-5', 'customName' => lang('Content')), 'children' => array(
        array('type' => 'container', 'props' => array('fluid' => false, 'cssClass' => ''), 'children' => $placed),
    ));
    return $content;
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
 * settings; a form's sample records are left out (the site starts empty).
 * Its tree is its content in a main element with no header or footer
 * around it; links to pages outside the kit go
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
    $want = array_flip($keys);
    $bare = array_flip(_pg_site_kit_bare_pages());
    $empty_frame = array('props' => array(), 'before' => array(), 'after' => array());

    $pages = array();
    $mail = false;
    foreach ((isset($tpl['pages']) && is_array($tpl['pages'])) ? $tpl['pages'] : array() as $p) {
        $key = isset($p['key']) ? (string)$p['key'] : '';
        if (!isset($want[$key]) || !isset($p['tree'])) continue;
        if (_pg_site_kit_is_email_page($key)) {
            $mail = true;
            $p['tree'] = pg_feature_pages_prune($p['tree'], $keys);
        } else {
            $main = _pg_feature_pages_main_children($p['tree']);
            if (isset($bare[$key])) $main = _pg_site_kit_bare_content($main);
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
        $pages[] = $p;
    }

    $header = array();
    foreach ($parts as $part) {
        foreach ($all[$part]['header'] as $wkey) $header[$wkey] = true;
    }
    $own = array_flip(pg_site_kit_own_tree_kinds());
    $widgets = array();
    foreach ((isset($tpl['widgets']) && is_array($tpl['widgets'])) ? $tpl['widgets'] : array() as $wkey => $w) {
        $wpage = isset($w['page']) ? (string)$w['page'] : '';
        if ($wpage === '' ? !isset($header[$wkey]) : !isset($want[$wpage])) continue;
        $w['config'] = pg_site_kit_config(isset($w['config']) ? $w['config'] : array(), $keys);
        $kind = pg_sw_widget_kind($w['config']);
        if (isset($w['tree']) && is_array($w['tree'])) {
            $w['tree'] = (isset($own[$kind]) || _pg_site_kit_is_email_page($wpage))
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
        'name'           => isset($tpl['name']) ? $tpl['name'] : '',
        'version'        => isset($tpl['version']) ? $tpl['version'] : '',
        'framework'      => isset($tpl['framework']) ? $tpl['framework'] : 'bootstrap5',
        'folders'        => $folders,
        'pages'          => $pages,
        'widgets'        => $widgets,
        'shared'         => $shared,
        'header_widgets' => array_keys(array_intersect_key($header, $widgets)),
        'kit_parts'      => $parts,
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
