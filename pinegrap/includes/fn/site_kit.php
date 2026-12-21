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

/**
 * The kind of kit page a plan's page stands for, read from its name and
 * address: 'contact', 'blog' (a blog or news page) or 'shop' (products,
 * a shop or a store), '' for any other. A word of the name or the address
 * folded as an address counts, and so does the whole name of the brief's
 * chip of that kind in the panel's language. Pure.
 *
 * @param string $name    the page's name
 * @param string $address its address
 * @return string
 */
function pg_site_kit_plan_role($name, $address)
{
    $words = array(
        'contact' => array('contact', 'iletisim', 'ulasin'),
        'blog'    => array('blog', 'news', 'haber', 'haberler', 'duyuru', 'duyurular'),
        'shop'    => array('shop', 'store', 'products', 'urunler', 'magaza', 'catalog', 'katalog'),
    );
    $chips = array('contact' => 'contact', 'blog' => 'blog', 'shop' => 'products');
    $names = function_exists('pg_site_brief_page_names') ? pg_site_brief_page_names() : array();
    $key = pg_site_plan_name_key($name);
    $tokens = array_merge(explode('-', pg_site_plan_fold($name)), explode('-', pg_site_plan_fold($address)));

    foreach ($words as $role => $list) {
        if (array_intersect($tokens, $list)) {
            return $role;
        }
        if ($key !== '' && isset($names[$chips[$role]]) && pg_site_plan_name_key($names[$chips[$role]]) === $key) {
            return $role;
        }
    }

    return '';
}

/**
 * The kit's parts a plan adds, by rule and never by the model: the account
 * always; the shop when the shop is switched on and the brief sells (a
 * shop site, or a page of products); the blog, with the staff area it
 * needs, when a page is a blog or news; the inbox with a contact page;
 * search and error always. Resolved (pg_site_kit_resolve_parts()). Pure.
 *
 * @param array $brief   pg_site_brief_check()'s brief
 * @param array $pages   pg_site_plan_pages()
 * @param bool  $shop_on the shop is switched on (ECOMMERCE)
 * @return string[] part names
 */
function pg_site_kit_plan_parts($brief, $pages, $shop_on)
{
    $roles = array();

    foreach (is_array($pages) ? $pages : array() as $p) {
        $role = pg_site_kit_plan_role(isset($p['name']) ? $p['name'] : '', isset($p['address']) ? $p['address'] : '');
        if ($role !== '') {
            $roles[$role] = true;
        }
    }

    $parts = array('account', 'search', 'error');
    $sells = (is_array($brief) && isset($brief['kind']) && $brief['kind'] === 'shop') || isset($roles['shop']);

    if ($shop_on && $sells) {
        $parts[] = 'shop';
    }
    if (isset($roles['blog'])) {
        $parts[] = 'blog';
    }
    if (isset($roles['contact'])) {
        $parts[] = 'inbox';
    }

    return pg_site_kit_resolve_parts($parts);
}

/**
 * Who may open a kit page, from its template folder: 'everyone' (public),
 * 'members' (registration) or 'staff' (private, and any other). Pure.
 *
 * @param string $folder a template folder key
 * @return string
 */
function pg_site_kit_access($folder)
{
    $who = array('public' => 'everyone', 'registration' => 'members');

    return isset($who[$folder]) ? $who[$folder] : 'staff';
}

// The kit pages' names in the panel's language, by key: the template's
// titles, which the rows of the plan screen start with.
function pg_site_kit_page_names()
{
    return array(
        'login'                  => lang('Log In'),
        'register'               => lang('Sign Up'),
        'forgot_password'        => lang('Forgot Password'),
        'set_password'           => lang('Set Password'),
        'logout'                 => lang('Log Out'),
        'my_account'             => lang('My Account'),
        'profile'                => lang('My Profile'),
        'change_password'        => lang('Change Password'),
        'email_preferences'      => lang('Email Preferences'),
        'email_account_welcome'  => lang('Account Welcome E-mail'),
        'email_password_reset'   => lang('Password Reset E-mail'),
        'contact'                => lang('Contact us'),
        'inbox'                  => lang('Inbox'),
        'conversation'           => lang('Conversation'),
        'email_new_message'      => lang('New Message E-mail'),
        'email_message_received' => lang('Message Received E-mail'),
        'email_reply'            => lang('New Reply E-mail'),
        'staff'                  => lang('Staff Area'),
        'staff_entry'            => lang('Add to the Staff Directory'),
        'staff_directory'        => lang('Staff Directory'),
        'blog'                   => lang('Blog'),
        'blog_post'              => lang('Blog Post'),
        'blog_new'               => lang('New Blog Post'),
        'blog_category_new'      => lang('Blog Categories'),
        'shop'                   => lang('Shop'),
        'product'                => lang('Product'),
        'cart'                   => lang('Shopping Cart'),
        'checkout'               => lang('Checkout'),
        'order'                  => lang('Order Summary'),
        'address_book'           => lang('Address Book'),
        'favourites'             => lang('Favourites'),
        'email_order'            => lang('Order Receipt E-mail'),
        'search'                 => lang('Support Center'),
        'error'                  => lang('Page Not Found'),
    );
}

/**
 * The kit's rows on the plan screen ("Pages the site needs to work"): a
 * kit page a row, with its part, name, address, who may open it and
 * whether the site already has a page at its address. A plan page that
 * stands for a kit page (pg_site_kit_plan_role(): the contact page, the
 * blog, the shop) is that page: the first such plan page is named under
 * 'stands' by its address, and the kit's row waits behind it (the screen
 * shows it again when that plan page is removed). Addresses are unique
 * against the plan's and against the site's (#17154): the template's
 * address, or with -2, -3 (pg_site_plan_unique()); 'elsewhere' says the
 * site already used the template's. Pure apart from $site.
 *
 * @param array         $kit   pg_site_kit_template()
 * @param array         $pages pg_site_plan_pages()
 * @param callable|null $site  function (string $name): bool, true when the site uses it
 * @return array parts, rows (key, part, name, address, who, elsewhere), stands (kit key => plan address)
 */
function pg_site_kit_plan_rows($kit, $pages, $site = null)
{
    $site = is_callable($site) ? $site : null;
    $max = pg_site_plan_limits()['address'];
    $names = pg_site_kit_page_names();
    $parts = (is_array($kit) && isset($kit['kit_parts'])) ? (array) $kit['kit_parts'] : array();
    $part_of = array();
    $all = pg_site_kit_parts();

    foreach ($parts as $part) {
        foreach ($all[$part]['pages'] as $key) {
            if (!isset($part_of[$key])) {
                $part_of[$key] = $part;
            }
        }
    }

    $taken = array();
    $stands = array();

    foreach (is_array($pages) ? $pages : array() as $p) {
        $address = isset($p['address']) ? (string) $p['address'] : '';
        $taken[$address] = true;
        $role = pg_site_kit_plan_role(isset($p['name']) ? $p['name'] : '', $address);
        if ($role !== '' && isset($part_of[$role]) && !isset($stands[$role])) {
            $stands[$role] = $address;
        }
    }

    $rows = array();

    foreach ((is_array($kit) && isset($kit['pages'])) ? $kit['pages'] : array() as $p) {
        $key = isset($p['key']) ? (string) $p['key'] : '';
        if (!isset($part_of[$key])) {
            continue;
        }
        $base = pg_site_plan_fold(isset($p['name']) ? $p['name'] : $key);
        $base = $base !== '' ? $base : pg_site_plan_address($key);
        $address = pg_site_plan_unique($base, $taken, $max, $site);
        $taken[$address] = true;
        $title = isset($names[$key]) ? $names[$key] : (isset($p['title']) ? (string) $p['title'] : $key);

        $rows[] = array(
            'key'       => $key,
            'part'      => $part_of[$key],
            'name'      => pg_sketch_ai_plain($title, pg_site_plan_limits()['name']),
            'address'   => $address,
            'who'       => pg_site_kit_access(isset($p['folder']) ? (string) $p['folder'] : ''),
            'elsewhere' => $site !== null && call_user_func($site, $base),
        );
    }

    return array('parts' => $parts, 'rows' => $rows, 'stands' => $stands);
}

/**
 * The kit a plan adds, as the plan's answer carries it
 * (pg_site_plan_request()): the parts by rule and their rows, the
 * addresses checked with the site; null when the template the kit is cut
 * from is not there.
 *
 * @param array         $brief pg_site_brief_check()'s brief
 * @param array         $pages pg_site_plan_pages()
 * @param callable|null $site  pg_site_plan_site_taken()
 * @return array|null pg_site_kit_plan_rows()
 */
function pg_site_kit_plan($brief, $pages, $site = null)
{
    $kit = pg_site_kit(pg_site_kit_plan_parts($brief, $pages, defined('ECOMMERCE') && ECOMMERCE));

    return is_array($kit) ? pg_site_kit_plan_rows($kit, $pages, $site) : null;
}
