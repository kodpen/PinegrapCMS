<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The share buttons of a page (Social networking in the site settings): one
 * answer to "has this page share buttons, and which" for the classic page,
 * which prints them above or under its System region, and for a page whose
 * System region became a widget, which holds an element in that place
 * (pg_page_share_nodes()). Loaded by whoever calls it.
 *
 * Read on every request, for both pages: the site's switch, its services or
 * its own code, and the design's position for "disabled" and the side the
 * buttons float to. Above or under is where the element stands.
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
 * The page types that have share buttons.
 *
 * @return array
 */
function pg_page_share_types()
{
    return array('standard', 'folder view', 'photo gallery', 'custom form', 'form list view', 'form item view',
        'form view directory', 'calendar view', 'calendar event view', 'catalog', 'catalog detail', 'order form');
}

/**
 * The services of the type "simple", in the order they are printed: key =>
 * array(label, colour, address before the page's own, encoded one).
 *
 * @return array
 */
function pg_page_share_services()
{
    return array(
        'facebook'  => array('Facebook', '#1877f2', 'https://www.facebook.com/sharer/sharer.php?u='),
        'twitter'   => array('X', '#000', 'https://twitter.com/intent/tweet?url='),
        'linkedin'  => array('LinkedIn', '#0a66c2', 'https://www.linkedin.com/sharing/share-offsite/?url='),
        'whatsapp'  => array('WhatsApp', '#25d366', 'https://wa.me/?text='),
        'telegram'  => array('Telegram', '#229ed9', 'https://t.me/share/url?url='),
        'pinterest' => array('Pinterest', '#e60023', 'https://pinterest.com/pin/create/button/?url='),
        'reddit'    => array('Reddit', '#ff4500', 'https://www.reddit.com/submit?url='),
        'email'     => array('Email', '#555', 'mailto:?body='),
    );
}

/**
 * The site's settings for the share buttons.
 *
 * @return array  'type' ('simple', 'advanced'), 'services' (the keys of
 *                pg_page_share_services() switched on)
 */
function pg_page_share_settings()
{
    $services = array();

    foreach (array_keys(pg_page_share_services()) as $key) {
        if (constant('SOCIAL_NETWORKING_' . strtoupper($key)) == true) {
            $services[] = $key;
        }
    }

    return array('type' => (string) SOCIAL_NETWORKING_TYPE, 'services' => $services);
}

/**
 * The site's own code for the type "advanced", read once a request.
 *
 * @return string
 */
function pg_page_share_code()
{
    static $code = null;

    if ($code === null) {
        $code = (string) db_value("SELECT social_networking_code FROM config");
    }

    return $code;
}

/**
 * Whether a page of this type, in a design with this position, has share
 * buttons once it is public. The caller has checked the site's switch and
 * that the page is drawn neither for an e-mail nor in edit mode. Pure.
 *
 * @param string $page_type
 * @param string $position  the design's social_networking_position
 * @param array  $settings  pg_page_share_settings()
 * @return bool
 */
function pg_page_share_may($page_type, $position, $settings)
{
    return ((string) $position !== 'disabled')
        && in_array((string) $page_type, pg_page_share_types(), true)
        && (($settings['type'] === 'advanced') || (($settings['type'] === 'simple') && $settings['services']));
}

/**
 * Whether the element of a converted page prints buttons: the page is open
 * to everyone and, with the type "advanced", the site has code. For a page
 * that pg_page_share_may() allows.
 *
 * @param int $folder_id  the page's folder
 * @return bool
 */
function pg_page_share_shown($folder_id)
{
    return (get_access_control_type($folder_id) === 'public')
        && ((SOCIAL_NETWORKING_TYPE !== 'advanced') || (pg_page_share_code() !== ''));
}

/**
 * The share buttons as both pages print them, '' for none.
 *
 * @param string      $position  the design's position: the side they float to
 * @param string      $url       the page's canonical address
 * @param string      $feed      the address of the page's feed, escaped, ''
 *                               for none: its icon stands in the buttons
 * @param array       $settings  pg_page_share_settings()
 * @param string|null $code      the site's own code; null reads it
 * @return string
 */
function pg_page_share_buttons_html($position, $url, $feed, $settings, $code = null)
{
    $float = (($position === 'top_left') || ($position === 'bottom_left')) ? 'left' : 'right';
    $open = '<div class="software_social_networking" style="float: ' . $float . '; margin-top: 1em; margin-bottom: 1em">';

    if ($settings['type'] === 'advanced') {
        $code = ($code === null) ? pg_page_share_code() : (string) $code;

        if ($code === '') {
            return '';
        }

        // The part between <rss> tags is for a page with a feed.
        if ($feed !== '') {
            $code = preg_replace('/<rss>(.*?)<\/rss>/si', '$1', $code);
            $code = preg_replace('/{rss_url}/i', pg_regex_replacement($feed), $code);
        } else {
            $code = preg_replace('/<rss>.*?<\/rss>/si', '', $code);
        }

        $code = preg_replace('/{url}/i', pg_regex_replacement(h($url)), $code);

        return $open . '
                                ' . $code . '
                            </div>
                            <div style="clear: both"></div>';
    }

    $encoded_url = rawurlencode($url);
    $buttons = '';

    if ($feed !== '') {
        $buttons .= '<div style="float: left; margin-right: 14px; padding-top: .5em"><a href="' . $feed . '"><img src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/images/icon_rss.png" width="27" height="20" alt="RSS" title="' . lang('Subscribe to RSS feed') . '" border="0" /></a></div>
                            ';
    }

    // Plain links to each service's own address, no outside script.
    foreach (pg_page_share_services() as $key => $service) {
        if (!in_array($key, $settings['services'], true)) {
            continue;
        }

        $buttons .= '<div style="float:left;margin-right:8px;padding-top:.5em;padding-bottom:.5em">
                                <a href="' . $service[2] . $encoded_url . '"' . (($key === 'email') ? '' : ' target="_blank" rel="noopener"')
            . ' style="' . pg_page_share_button_style($service[1]) . '">' . $service[0] . '</a>
                            </div>
                            ';
    }

    return $open . '
                            ' . $buttons . '<div style="clear: both"></div>
                        </div>
                        <div style="clear: both"></div>';
}

/**
 * The inline style of one button. Pure.
 *
 * @param string $colour
 * @return string
 */
function pg_page_share_button_style($colour)
{
    return 'display:inline-block;padding:4px 11px;border-radius:3px;color:#fff;font-family:sans-serif;font-size:13px;text-decoration:none;font-weight:500;background:' . $colour . ';';
}

/**
 * What a converted page's drawing holds where its buttons are printed: the
 * element's binding (pg_page_record_bind_props()) marked with this request's
 * mark, so the same words typed by a visitor are never one.
 *
 * @return string
 */
function pg_page_share_slot()
{
    return '{pg-rh.' . pg_page_record_nonce() . ':__page_share}';
}

/**
 * Whether the drawn page holds the share buttons' element.
 *
 * @param string $content
 * @return bool
 */
function pg_page_share_placed($content)
{
    return strpos($content, pg_page_share_slot()) !== false;
}

/**
 * The share buttons as an element of a page: one Custom HTML element that
 * prints what the classic page prints, so the site's switch, services and
 * own code keep working from the site settings. The tree holds a picture of
 * the buttons for the canvas and never the site's own code.
 *
 * @return array  node
 */
function pg_page_share_node()
{
    $sample = '';

    foreach (array_slice(pg_page_share_services(), 0, 3) as $service) {
        $sample .= '<span style="' . pg_page_share_button_style($service[1]) . 'margin-right:8px">' . $service[0] . '</span>';
    }

    return array('type' => 'content', 'props' => array(
        'contentType' => 'custom_html', '_label' => lang('Sharing buttons'),
        'html' => '<div class="software_social_networking" style="margin-top: 1em; margin-bottom: 1em">' . $sample . '</div>',
        '_bindings' => array('html' => '__page_share', 'show_if' => '__page_share'),
        '_bindParams' => array('show_if' => array('op' => 'not_empty'))), 'children' => array());
}

/**
 * What the classic page prints around its System region, as elements for a
 * page whose System region becomes a widget: the share buttons above or
 * under it, the RSS icon under it. The buttons' element is there with the
 * setting off or "disabled" too, showing nothing, so switching it on later
 * works as on the classic page; "disabled" puts it under the widget, where
 * a new design has it.
 *
 * @param string $page_type
 * @param string $position   the design's social_networking_position
 * @return array  'before' and 'after', lists of nodes
 */
function pg_page_type_around($page_type, $position)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_feed_icon.php');

    $share = in_array((string) $page_type, pg_page_share_types(), true) ? array(pg_page_share_node()) : array();
    $top = ($position === 'top_left') || ($position === 'top_right');

    return array(
        'before' => $top ? $share : array(),
        'after'  => array_merge($top ? array() : $share, pg_page_feed_icon_nodes($page_type)),
    );
}

/**
 * What "Convert to design elements" in the editor puts around the widget
 * that takes a page's System region, as the move's run does: page id =>
 * pg_page_type_around() and 'box', the props of the box the widget stands in
 * (pg_page_type_box()), null for none. Pages with nothing around them are
 * left out.
 *
 * @param array  $page_ids
 * @param string $position  the design's social_networking_position
 * @return array
 */
function pg_page_type_arounds($page_ids, $position)
{
    $ids = array_filter(array_map('intval', (array) $page_ids));
    $out = array();

    if (!$ids) {
        return $out;
    }

    foreach ((array) db_items("SELECT page_id, page_type FROM page WHERE page_id IN (" . implode(',', $ids) . ")") as $page) {
        $around = pg_page_type_around($page['page_type'], $position);
        $box = pg_page_type_box($page['page_type'], array());

        if ($around['before'] || $around['after'] || $box) {
            $out[(int) $page['page_id']] = $around + array('box' => $box ? $box['props'] : null);
        }
    }

    return $out;
}
