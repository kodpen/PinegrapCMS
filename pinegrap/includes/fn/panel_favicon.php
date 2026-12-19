<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's favicon: the drawing of the main menu row a screen opens
 * (pg_menu_icon()), on a rounded tile in the colour of the row's category,
 * one SVG holding a light and a dark set that the browser's colour scheme
 * chooses between. output_menu() records the row its file switch marks
 * (pg_panel_favicon_row()); a screen with no row takes the Dashboard row's
 * tile. A red dot is added while anything unread is counted; the server
 * prints the starting state, backend.src.js (pgFaviconRefresh()) follows the
 * counts and the panel's own theme choice afterwards.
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
 * The ink of each menu category, light and dark: the one place the favicon
 * reads its colours from. The dark grey is lighter than the menu's, so the
 * system tile reads on a dark tab strip.
 *
 * @return array tone => array('light' => hex, 'dark' => hex)
 */
function pg_panel_favicon_tones()
{
    return array(
        'top'        => array('light' => '#2f6fed', 'dark' => '#6aa5ff'),
        'content'    => array('light' => '#0e9a74', 'dark' => '#3fd0a8'),
        'design'     => array('light' => '#d43d6b', 'dark' => '#f58aa0'),
        'ecommerce'  => array('light' => '#b7791f', 'dark' => '#f2b84b'),
        'accounting' => array('light' => '#5f8a14', 'dark' => '#b3d968'),
        'marketing'  => array('light' => '#7150e6', 'dark' => '#b19cff'),
        'system'     => array('light' => '#6b7280', 'dark' => '#b4bac2'),
    );
}

/**
 * $percent of $color over $base, as a hex colour (what color-mix() in srgb
 * gives; a favicon cannot use color-mix() itself).
 *
 * @param string $color   #rrggbb
 * @param int    $percent 0-100
 * @param string $base    #rrggbb
 * @return string #rrggbb
 */
function pg_panel_favicon_mix($color, $percent, $base)
{
    $color = ltrim((string) $color, '#');
    $base = ltrim((string) $base, '#');
    $share = max(0, min(100, (float) $percent)) / 100;
    $out = '#';

    for ($i = 0; $i < 6; $i += 2) {
        $c = hexdec(substr($color, $i, 2));
        $b = hexdec(substr($base, $i, 2));
        $out .= sprintf('%02x', (int) round(($c * $share) + ($b * (1 - $share))));
    }

    return $out;
}

/**
 * The inner drawing of a menu row's icon for the favicon: pg_menu_icon()'s
 * paths without what moves them (data-m, pathLength, animation delays) and
 * without the live parts (the flows' running dot, Calendars' clock marks).
 * The menu's classes become the favicon's: f filled in the ink, h filled in
 * the ground, t text in the ink. '' for a name without a drawing.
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
 * The colour rule that switches the tile to its dark set; backend.src.js
 * rewrites it to force one set when the panel's theme differs from the
 * browser's.
 *
 * @return string
 */
function pg_panel_favicon_dark_media()
{
    return '@media (prefers-color-scheme:dark)';
}

/**
 * The notification dot, added before </svg> while anything unread counts.
 *
 * @return string
 */
function pg_panel_favicon_dot()
{
    return '<circle class="d" cx="19" cy="19" r="4.6" fill="#e5484d" stroke-width="1.6"/>';
}

/**
 * One row's favicon: the drawing on a 24-unit tile, light and dark in one
 * SVG. Light: the ground is the tone 14 % over white, the edge 32 %. Dark:
 * 18 % and 40 % over the dark panel ground, the drawing in the dark tone.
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
    $tone = isset($tones[$tone]) ? $tone : 'top';
    $drawing = pg_panel_favicon_drawing($name);

    if ($drawing === '') {
        $drawing = pg_panel_favicon_drawing('dashboard');
    }

    $set = function ($ink, $base, $ground_share, $edge_share, $dot_edge) {
        $ground = pg_panel_favicon_mix($ink, $ground_share, $base);
        $edge = pg_panel_favicon_mix($ink, $edge_share, $base);

        return '.b{fill:' . $ground . ';stroke:' . $edge . '}.i{stroke:' . $ink . '}.f,.t{fill:' . $ink . '}.h{fill:' . $ground . '}.d{stroke:' . $dot_edge . '}';
    };

    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><style>'
        . $set($tones[$tone]['light'], '#ffffff', 14, 32, '#fff')
        . pg_panel_favicon_dark_media() . '{' . $set($tones[$tone]['dark'], '#11132b', 18, 40, '#202124') . '}'
        . '.t{stroke:none;font-family:system-ui,sans-serif}</style>'
        . '<rect class="b" x=".5" y=".5" width="23" height="23" rx="6.5"/>'
        . '<g class="i" transform="translate(3.2 3.2) scale(.733)" fill="none" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">' . $drawing . '</g>'
        . ($dot ? pg_panel_favicon_dot() : '')
        . '</svg>';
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
 * The app icon, for a browser without SVG favicons and for a home screen.
 *
 * @param string $base OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY
 * @return string
 */
function pg_panel_favicon_app_links($base)
{
    $png = h($base . '/assets/images/icon-192.png');

    return '<link rel="icon" type="image/png" sizes="192x192" href="' . $png . '">'
        . '<link rel="apple-touch-icon" href="' . $png . '">';
}

/**
 * The head links of a panel screen: the row's tile as an SVG data address
 * first, then the app icon. The SVG link carries what backend.src.js needs
 * to add the dot and force one set (data-pg-favicon-*).
 *
 * @param array  $row  pg_panel_favicon_row()
 * @param bool   $dot  something unread is counted on the page as drawn
 * @param string $base OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY
 * @return string
 */
function pg_panel_favicon_links($row, $dot, $base)
{
    $svg = pg_panel_favicon_svg($row['icon'], $row['tone'], $dot);

    return '<link rel="icon" type="image/svg+xml" href="' . h(pg_panel_favicon_data_url($svg)) . '"'
        . ' data-pg-favicon data-pg-favicon-dot="' . h(pg_panel_favicon_dot()) . '"'
        . ' data-pg-favicon-media="' . h(pg_panel_favicon_dark_media()) . '">'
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
