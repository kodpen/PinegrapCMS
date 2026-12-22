<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's favicon: the drawing of the main menu row a screen opens
 * (pg_menu_icon()) in bold white on a rounded tile filled with the colour of
 * the row's category, the same on a light and a dark tab strip.
 * output_menu() records the row its file switch marks
 * (pg_panel_favicon_row()); a screen with no row takes the Dashboard row's
 * tile. A red dot is added while the screen's own menu row has a count or
 * the bell has unread notifications; the server prints the starting state
 * from the row, backend.src.js (pgFaviconRefresh()) follows the row and the
 * bell afterwards.
 *
 * Screens a visitor also sees (sign-in, set password, OAuth consent, kiosk
 * and the like, all printed by output_header_secure()) carry the site's own
 * icon instead (Site Settings, SEO, Site Icon), or no icon at all, so the
 * tab does not name the software.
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
 * The tile colour of each menu category: the one place the favicon reads its
 * colours from. One set serves a light and a dark tab strip; every tone keeps
 * the white drawing at a WCAG contrast of at least 3:1.
 *
 * @return array tone => #rrggbb
 */
function pg_panel_favicon_tones()
{
    return array(
        'top'        => '#2f6fed',
        'content'    => '#0e9a74',
        'design'     => '#d43d6b',
        'ecommerce'  => '#b7791f',
        'accounting' => '#5f8a14',
        'marketing'  => '#7150e6',
        'system'     => '#6b7280',
    );
}

/**
 * The inner drawing of a menu row's icon for the favicon: pg_menu_icon()'s
 * paths without what moves them (data-m, pathLength, animation delays) and
 * without the live parts (the flows' running dot, Calendars' clock marks).
 * The menu's classes become the favicon's: f filled white, h filled in the
 * tile colour, t text in white. '' for a name without a drawing.
 *
 * @param string $name a menu_icon name of output_menu()
 * @return string
 */
function pg_panel_favicon_drawing($name)
{
    $svg = pg_menu_icon((string) $name, '', '');

    if (!preg_match('~^<svg[^>]*>(.*)</svg>$~s', $svg, $match)) {
        return '';
    }

    $body = $match[1];
    // The flows' dot has no place of its own: the menu's script runs it
    // along the connector.
    $body = preg_replace('~<[a-z]+\b[^>]*\sdata-l="[^"]*"[^>]*/>~', '', $body);
    $body = preg_replace('~\s(?:data-m|data-l|pathLength)="[^"]*"~', '', $body);
    $body = preg_replace('~\sstyle="animation-delay:[^"]*"~', '', $body);

    return strtr($body, array(
        'class="pg-mi-f"'    => 'class="f"',
        'class="pg-mi-h"'    => 'class="h"',
        'class="pg-mi-date"' => 'class="t"',
    ));
}

/**
 * The notification dot, added before </svg> while the screen's own menu row
 * has a count or the bell has unread notifications:
 * top right, small, with a white ring so it reads on a red or pink tile too.
 *
 * @return string
 */
function pg_panel_favicon_dot()
{
    return '<circle class="d" cx="19.5" cy="4.5" r="3.6" fill="#e5484d" stroke="#fff" stroke-width="1.6"/>';
}

/**
 * One row's favicon: the drawing in white at about 83 % of a 24-unit tile
 * filled with the category's tone, without an edge line. The same SVG serves
 * a light and a dark tab strip: at 16 px the colour mass is what the eye
 * reads first.
 *
 * @param string $name a menu_icon name; one without a drawing gives the
 *                     Dashboard's
 * @param string $tone pg_menu_category_tone(); an unknown one is 'top'
 * @param bool   $dot  with the notification dot
 * @return string the SVG markup
 */
function pg_panel_favicon_svg($name, $tone, $dot = false)
{
    $tones = pg_panel_favicon_tones();
    $fill = isset($tones[$tone]) ? $tones[$tone] : $tones['top'];
    $drawing = pg_panel_favicon_drawing($name);

    if ($drawing === '') {
        $drawing = pg_panel_favicon_drawing('dashboard');
    }

    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><style>'
        . '.b,.h{fill:' . $fill . '}.i{stroke:#fff}.f,.t{fill:#fff}'
        . '.t{stroke:none;font-family:system-ui,sans-serif}</style>'
        . '<rect class="b" width="24" height="24" rx="6"/>'
        . '<g class="i" transform="translate(2 2) scale(.833)" fill="none" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round">' . $drawing . '</g>'
        . ($dot ? pg_panel_favicon_dot() : '')
        . '</svg>';
}

/**
 * Whether the screen's own main menu row, as drawn, carries a count: the
 * row output_menu() marks active (an a#menu_item_N with the active class)
 * holds a pg-menu-badge. Counts on other rows (orders to ship, overdue ERP
 * records, unread forms) are standing counts and never light the tab's dot;
 * a screen with no row of its own (the Dashboard tile) has none here and
 * leaves the dot to the bell. backend.src.js (pgFaviconOwnRowCount()) reads
 * the live menu the same way.
 *
 * @param string $menu_html output_menu()'s markup
 * @return bool
 */
function pg_panel_favicon_own_row_count($menu_html)
{
    if (!preg_match_all('~<a id="menu_item_[^"]*"[^>]*>.*?</a>~s', (string) $menu_html, $rows)) {
        return false;
    }

    foreach ($rows[0] as $row) {
        $tag = substr($row, 0, strpos($row, '>') + 1);

        if (!preg_match('~\sclass="([^"]*)"~', $tag, $class)) {
            continue;
        }

        if (in_array('active', preg_split('~\s+~', trim($class[1])), true)) {
            return strpos($row, 'pg-menu-badge') !== false;
        }
    }

    return false;
}

/**
 * The row the menu marks on this screen, as output_menu() records it after
 * its file switch: array('icon' => menu_icon name, 'tone' => category). With
 * no argument it reads; before the menu was drawn, or where it is not, it
 * is the Dashboard row's.
 *
 * @param array|null $row array('icon' => …, 'tone' => …) to record
 * @return array
 */
function pg_panel_favicon_row($row = null)
{
    static $recorded = null;

    if (is_array($row)) {
        $recorded = array(
            'icon' => (isset($row['icon']) && is_string($row['icon']) && ($row['icon'] !== '')) ? $row['icon'] : 'dashboard',
            'tone' => (isset($row['tone']) && is_string($row['tone']) && ($row['tone'] !== '')) ? $row['tone'] : 'top',
        );

        // A row whose icon has no drawing takes the Dashboard's tile whole.
        if (pg_panel_favicon_drawing($recorded['icon']) === '') {
            $recorded = array('icon' => 'dashboard', 'tone' => 'top');
        }
    }

    return ($recorded !== null) ? $recorded : array('icon' => 'dashboard', 'tone' => 'top');
}

/**
 * The menu row a slot of output_menu() stands for, as pg_panel_favicon_row()
 * records it: the row's menu_icon and its category's tone. A slot the menu
 * did not build, or '' (no row marked), is the Dashboard's.
 *
 * @param int|string $slot       the switch's $active_menu
 * @param array      $menu_items output_menu()'s rows
 * @return array
 */
function pg_panel_favicon_slot_row($slot, $menu_items)
{
    if (($slot === '') || !isset($menu_items[$slot]['menu_icon'])) {
        return array('icon' => 'dashboard', 'tone' => 'top');
    }

    return array('icon' => (string) $menu_items[$slot]['menu_icon'], 'tone' => pg_menu_category_tone($slot));
}

/**
 * The brand's logo a private label puts in place of the app icon. Pure.
 *
 * @param bool   $private_label PRIVATE_LABEL
 * @param string $logo          LOGO_URL
 * @return string '' without a private label
 */
function pg_panel_favicon_brand_logo($private_label, $logo)
{
    return $private_label ? trim((string) $logo) : '';
}

/**
 * The app icon, for a browser without SVG favicons and for a home screen.
 * Under a private label it is the brand's logo: the app icon is the
 * software's own mark. The logo's type and size are not known, so its links
 * name neither.
 *
 * @param string      $base OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY
 * @param string|null $logo the brand's logo, '' for the app icon, null to
 *                          read the site's own (Private label branding)
 * @return string
 */
function pg_panel_favicon_app_links($base, $logo = null)
{
    if ($logo === null) {
        $logo = pg_panel_favicon_brand_logo(defined('PRIVATE_LABEL') && PRIVATE_LABEL, defined('LOGO_URL') ? LOGO_URL : '');
    }

    if ($logo !== '') {
        return '<link rel="icon" href="' . h($logo) . '">'
            . '<link rel="apple-touch-icon" href="' . h($logo) . '">';
    }

    $png = h($base . '/assets/images/icon-192.png');

    return '<link rel="icon" type="image/png" sizes="192x192" href="' . $png . '">'
        . '<link rel="apple-touch-icon" href="' . $png . '">';
}

/**
 * The head links of a panel screen: the row's tile as an SVG data address
 * first, then the app icon. The SVG link carries the dot backend.src.js
 * adds and removes (data-pg-favicon-dot).
 *
 * @param array  $row  pg_panel_favicon_row()
 * @param bool   $dot  the screen's own row has a count as drawn
 *                     (pg_panel_favicon_own_row_count())
 * @param string $base OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY
 * @return string
 */
function pg_panel_favicon_links($row, $dot, $base)
{
    $svg = pg_panel_favicon_svg($row['icon'], $row['tone'], $dot);

    return '<link rel="icon" type="image/svg+xml" href="' . h(pg_panel_favicon_data_url($svg)) . '"'
        . ' data-pg-favicon data-pg-favicon-dot="' . h(pg_panel_favicon_dot()) . '">'
        . pg_panel_favicon_app_links($base);
}

/**
 * An SVG as a data address.
 *
 * @param string $svg
 * @return string
 */
function pg_panel_favicon_data_url($svg)
{
    return 'data:image/svg+xml,' . rawurlencode((string) $svg);
}

/**
 * Whether a screen printed by output_header_secure() wears the site's icon.
 * The screens a visitor meets on the way in and out always do, whoever opens
 * them: sign-in, forgotten and set password, MFA, device limit, OAuth
 * consent, logout, kiosk, the picker frame. Any other screen of that frame
 * (a panel screen's error, the print views, System Info) shows the panel's
 * tile to signed-in staff, and the site's icon to everyone else: a visitor
 * form or booking page, and the sign-in a panel address shows while signed
 * out.
 *
 * @param string $script the running script's file name
 * @param bool   $staff  a panel user of role Manager or above is signed in
 * @return bool
 */
function pg_panel_favicon_visitor_screen($script, $staff)
{
    $visitor = array(
        'get_login.php',
        'get_forgot_password.php',
        'get_set_password.php',
        'set_password.php',
        'mfa.php',
        'device_limit.php',
        'oauth.php',
        'logout.php',
        'kiosk.php',
        'picker_frame.php',
    );

    return !$staff || in_array((string) $script, $visitor, true);
}

/**
 * Whether the person is signed in as staff (role Manager, Designer or
 * Administrator), for pg_panel_favicon_secure_links().
 *
 * @return bool
 */
function pg_panel_favicon_staff()
{
    global $user;

    return defined('USER_LOGGED_IN') && USER_LOGGED_IN && is_array($user) && isset($user['role']) && ((int) $user['role'] < 3);
}

/**
 * The site icon's links for a visitor screen: the favicon sizes and the
 * apple-touch-icon of Site Settings, SEO, Site Icon, without the site's
 * manifest. '' with no site icon set: then no icon is linked at all.
 *
 * @return string
 */
function pg_panel_favicon_site_links()
{
    if (!function_exists('pg_site_icon_name')) {
        return '';
    }

    $name = pg_site_icon_name();
    $kind = pg_site_icon_kind($name);

    if ($kind === '') {
        return '';
    }

    $source = pg_site_icon_source_path($name);

    if ($source === '') {
        return '';
    }

    $stamp = pg_site_icon_stamp($name, $source);

    if (($kind === 'png') && !pg_site_icon_current($stamp)) {
        $drawn = pg_site_icon_generate($name);

        if (!$drawn['ok']) {
            return '';
        }
    }

    return pg_site_icon_head_html($kind, PATH, PATH . encode_url_path(pg_basename($name)), $stamp, array('manifest'));
}

/**
 * The icon links of output_header_secure(): the site's icon on a visitor
 * screen, the Dashboard tile on a staff screen, nothing while installing
 * (no site and no database yet).
 *
 * @param string $script_name $_SERVER['SCRIPT_NAME']
 * @param bool   $staff       pg_panel_favicon_staff()
 * @param string $base        OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY
 * @return string
 */
function pg_panel_favicon_secure_links($script_name, $staff, $base)
{
    $script_name = str_replace('\\', '/', (string) $script_name);

    if (strpos($script_name, '/install/') !== false) {
        return '';
    }

    if (pg_panel_secure_visitor($script_name, $staff)) {
        return pg_panel_favicon_site_links();
    }

    return pg_panel_favicon_links(pg_panel_favicon_row(), false, $base);
}

/**
 * Whether a screen of output_header_secure() is shown as the site's own
 * rather than the panel's: pg_panel_favicon_visitor_screen(), and never
 * while installing (no site yet). The icon and the tab title both follow it.
 *
 * @param string $script_name $_SERVER['SCRIPT_NAME']
 * @param bool   $staff       pg_panel_favicon_staff()
 * @return bool
 */
function pg_panel_secure_visitor($script_name, $staff)
{
    $script_name = str_replace('\\', '/', (string) $script_name);

    if (strpos($script_name, '/install/') !== false) {
        return false;
    }

    return pg_panel_favicon_visitor_screen(basename($script_name), $staff);
}

/**
 * The site's name for a visitor screen, escaped for the head: the
 * organization name (Site Settings), trimmed, else the host. Entities
 * already written in it are kept, as pg_output_page_title() does.
 *
 * @param string|null $organization ORGANIZATION_NAME
 * @param string      $host
 * @return string
 */
function pg_panel_secure_site_name($organization, $host)
{
    $name = trim((string) $organization);

    if ($name === '') {
        $name = (string) $host;
    }

    return htmlspecialchars($name, ENT_QUOTES, 'UTF-8', false);
}

/**
 * The <title> text of output_header_secure(), escaped. A visitor screen
 * reads "<screen> - <site name>", naming neither the software nor its
 * version; a staff screen keeps "<screen> - <software> | <host>".
 *
 * @param string      $title        the screen's name, '' for none
 * @param bool        $visitor      pg_panel_secure_visitor()
 * @param string|null $organization ORGANIZATION_NAME
 * @param string      $host
 * @param string      $software     "Pinegrap <version> | ", or " | " under a private label
 * @return string
 */
function pg_panel_secure_title($title, $visitor, $organization, $host, $software)
{
    $prefix = pg_output_page_title($title);

    if ($visitor) {
        return $prefix . pg_panel_secure_site_name($organization, $host);
    }

    return $prefix . $software . h($host);
}
