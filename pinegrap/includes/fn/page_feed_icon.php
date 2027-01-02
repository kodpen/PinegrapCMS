<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The feed a page has by its page type and the small RSS icon under its
 * content: one answer to "where is this page's feed" for the classic page,
 * which prints the icon after its System region, and for a page whose System
 * region became a widget, which keeps the icon as elements of its own
 * (pg_page_feed_icon_nodes()). Loaded by whoever calls it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The page types that have a feed at ?rss=true.
 *
 * @return array
 */
function pg_page_feed_types()
{
    return array('form list view', 'calendar view', 'order form', 'catalog', 'catalog detail');
}

/**
 * Whether a page may announce its feed: a type that has one, open to
 * everyone, its shop on and the item its address names still there. Pure
 * with $shop_on given.
 *
 * @param string    $page_type
 * @param string    $access   get_access_control_type() of the page's folder
 * @param bool      $gone     the address names a product or group not there
 * @param bool|null $shop_on  null reads the site's switch
 * @return bool
 */
function pg_page_feed_allowed($page_type, $access, $gone, $shop_on = null)
{
    return in_array((string) $page_type, pg_page_feed_types(), true) && ((string) $access === 'public')
        && !$gone && !pg_shop_off_page_feed($page_type, $shop_on);
}

/**
 * The feed of a page by its type, as a path after the site's base path, ''
 * when it has none. Pure.
 *
 * @param string $page_type
 * @param string $page_name
 * @param array  $facts  'segment' (what follows the page's name in the
 *                       address, null for nothing), 'searched' (a catalog
 *                       showing search results), 'group' (the product group a
 *                       catalog detail address opens, null for none),
 *                       'fields' (the list's form has an RSS field)
 * @return string
 */
function pg_page_type_feed_path($page_type, $page_name, $facts = array())
{
    $page = encode_url_path($page_name);

    switch ($page_type) {
        case 'form list view':
            return empty($facts['fields']) ? '' : $page . '?rss=true';

        case 'calendar view':
        case 'order form':
            return $page . '?rss=true';

        case 'catalog':
            if (!empty($facts['searched'])) {
                return '';
            }

            return $page . (isset($facts['segment']) ? '/' . encode_url_path($facts['segment']) : '') . '?rss=true';

        case 'catalog detail':
            return isset($facts['group']) ? $page . '/' . encode_url_path($facts['group']) . '?rss=true' : '';
    }

    return '';
}

/**
 * Whether a page's Catalog widget shows search results: its search is on and
 * the address asks for a word, as the widget reads it. Pure.
 *
 * @param array|null $widget  _pg_find_system_widget_on_page()
 * @param mixed      $query   the address's query=
 * @return bool
 */
function pg_page_list_searched($widget, $query)
{
    return !empty($widget['cfg']['search_enabled']) && is_scalar($query) && (trim((string) $query) !== '');
}

/**
 * The address of a page's feed on this request, '' when it has none. Whether
 * the page may announce it is pg_page_feed_allowed().
 *
 * @param array       $page         page_id, page_name, page_type
 * @param string|null $layout_type  how the classic page reads its search
 *                                  (pg_catalog_search_term()); null for a page
 *                                  drawn by a Catalog widget
 * @return string  not escaped
 */
function pg_page_type_feed_address($page, $layout_type = null)
{
    $type = (string) $page['page_type'];
    $request = (string) ($_GET['page'] ?? '');
    $slash = mb_strpos($request, '/');
    $facts = array('segment' => ($slash !== false) ? mb_substr($request, $slash + 1) : null);

    if ($type === 'form list view') {
        $facts['fields'] = (bool) db_value(
            "SELECT form_fields.id
            FROM form_list_view_pages
            INNER JOIN form_fields ON form_fields.page_id = form_list_view_pages.custom_form_page_id
            WHERE form_list_view_pages.page_id = '" . (int) $page['page_id'] . "'
                AND form_list_view_pages.collection = 'a'
                AND form_fields.rss_field != ''
            LIMIT 1");
    } elseif ($type === 'catalog') {
        $widget = ($layout_type === null) ? _pg_find_system_widget_on_page($page['page_id'], 'catalog_listing') : null;

        // A converted page is searched by its classic address too.
        if (!empty($widget['cfg']['classic_page'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_classic_page.php');
            $facts['searched'] = pg_classic_page_old_query($page['page_id'], !empty($widget['cfg']['search_enabled'])) !== '';
        }

        $facts['searched'] = ($layout_type === null)
            ? (!empty($facts['searched']) || pg_page_list_searched($widget, $_GET['query'] ?? null))
            : (pg_catalog_search_term($page['page_id'], $layout_type) != '');
    } elseif (($type === 'catalog detail') && ($facts['segment'] !== null)) {
        $item = get_catalog_item_from_url();

        if (($item['type'] ?? '') === 'product group') {
            $facts['group'] = $item['address_name'];
        }
    }

    $path = pg_page_type_feed_path($type, $page['page_name'], $facts);

    return ($path === '') ? '' : PATH . $path;
}

/**
 * The address of the feed the drawn page itself has, '' when it may announce
 * none: what the page fact __page_feed reads (page_facts.php).
 *
 * @param array $page  page_id, page_name, page_type, page_folder
 * @param bool  $gone  the address names an item that is not there
 * @return string  not escaped
 */
function pg_page_own_feed_address($page, $gone)
{
    if (!in_array((string) $page['page_type'], pg_page_feed_types(), true)) {
        return '';
    }

    return pg_page_feed_allowed($page['page_type'], get_access_control_type($page['page_folder']), $gone) ? pg_page_type_feed_address($page) : '';
}

/**
 * A converted page's widget in the box the classic page prints around its
 * list, calendar, order form or shipping step. A theme spaces the RSS icon by that box
 * (.software_calendar_view ~ .software_rss_link), so without it the icon
 * stands closer to what follows, and an order form's check boxes by theirs
 * (.software_order_form .checkbox), the shipping method page's tables by
 * theirs (.software_shipping_method) and the order preview's
 * (.software_order_preview). Any other type's widget is returned as it is.
 *
 * @param string $page_type
 * @param array  $node  the widget's shared_ref
 * @return array
 */
function pg_page_type_box($page_type, $node)
{
    $classes = array('form list view' => 'software_form_list_view', 'calendar view' => 'software_calendar_view', 'order form' => 'software_order_form',
        'shipping method' => 'software_shipping_method', 'order preview' => 'software_order_preview');

    return isset($classes[$page_type])
        ? array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => $classes[$page_type]), 'children' => array($node))
        : $node;
}

/**
 * The RSS icon as elements of a page: the classic page's box, link and
 * picture. The box is shown only while the page has a feed and the link is
 * bound to its address, so the icon comes and goes as on the classic page
 * and a designer can move it or take it away. While the page shows its share
 * buttons the icon stands in them (pg_page_share_buttons_html()), not here.
 *
 * @param string $page_type
 * @return array  nodes, none for a type with no feed
 */
function pg_page_feed_icon_nodes($page_type)
{
    if (!in_array((string) $page_type, pg_page_feed_types(), true)) {
        return array();
    }

    $image = array('type' => 'content', 'props' => array(
        'contentType' => 'image', 'src' => '{path}{software_directory}/assets/images/icon_rss.png', 'alt' => 'RSS',
        'width' => '27', 'height' => '20', 'title' => lang('Subscribe to RSS feed')), 'children' => array());
    $link = array('type' => 'content', 'props' => array(
        'contentType' => 'link', 'text' => '', 'href' => '?rss=true',
        '_bindings' => array('href' => '__page_feed')), 'children' => array($image));

    return array(array('type' => 'semantic', 'props' => array(
        'tag' => 'div', 'cssClass' => 'software_rss_link', 'inlineStyle' => 'margin-top: .5em; margin-bottom: .5em',
        '_bindings' => array('show_if' => '__page_feed', 'show_if_2' => '__page_share'),
        '_bindParams' => array('show_if' => array('op' => 'not_empty'), 'show_if_2' => array('op' => 'empty'))), 'children' => array($link)));
}
