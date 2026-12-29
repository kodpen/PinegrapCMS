<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * E-mail designs: pages drawn as e-mails in the visual designer. A design
 * lives in the private "E-mail designs" folder (made on first use), its
 * root carries props.pgEmail, and the designer opens it on a 600 px canvas
 * with a 375 px Phone view and the mail blocks in its palette.
 *
 * A mail block is a semantic node whose props._mail names its kind. Its
 * stored tree keeps only classes and props; the look a mail program needs
 * inline is written when the node is drawn, from one map per kind
 * (pg_mail_block_styles()). The canvas draws it from the same map's twin
 * (_SD_MAIL_STYLES in style_designer.src.js). Colours are written as
 * var(--x,#hex): the canvas follows the design's colours, and the mail pass
 * writes the colour of the design's palette, or else the hex
 * (pg_mail_pass_var_fallbacks(), pg_email_palette_vars()).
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
 * The config_text row that holds the folder's id.
 *
 * @return string
 */
function pg_email_designs_folder_key()
{
    return 'email_designs_folder_id';
}

/**
 * The inline look of every mail block kind. The frame and the columns are
 * presentation tables, so Outlook's Word engine lays them out; the head
 * style of the mail pass makes the frame and the columns fit a phone.
 *
 * @return array kind => CSS declarations
 */
function pg_mail_block_styles()
{
    $font = 'font-family:Arial,Helvetica,sans-serif';

    return array(
        'frame'      => 'width:100%;max-width:600px;margin:0 auto;border-collapse:collapse;background-color:var(--bs-body-bg,#ffffff)',
        'cell'       => 'padding:24px;' . $font . ';font-size:16px;line-height:1.5;color:var(--bs-body-color,#212529)',
        'heading'    => 'margin:0 0 12px;' . $font . ';font-size:24px;line-height:1.3;font-weight:bold;color:var(--bs-emphasis-color,#000000)',
        'text'       => 'margin:0 0 16px;' . $font . ';font-size:16px;line-height:1.5;color:var(--bs-body-color,#212529)',
        'button_row' => 'margin:0 0 16px;text-align:center',
        'button'     => 'display:inline-block;padding:12px 24px;border-radius:6px;background-color:var(--bs-primary,#0d6efd);color:var(--pg-on-primary,#ffffff);' . $font . ';font-size:16px;font-weight:bold;line-height:1.2;text-decoration:none',
        'picture'    => 'display:block;width:100%;max-width:100%;height:auto;border:0',
        'divider'    => 'height:0;margin:24px 0;border:0;border-top:1px solid var(--bs-border-color,#dee2e6)',
        'space'      => 'height:24px;line-height:24px;font-size:0',
        'group'      => 'margin:0;padding:0',
        'columns'    => 'width:100%;border-collapse:collapse',
        'column'     => 'padding:0 8px;vertical-align:top',
        'header'     => 'padding:0 0 16px;text-align:center',
        'logo'       => 'display:inline-block;width:160px;max-width:100%;height:auto;border:0',
        'product'    => 'margin:0 0 16px;padding:16px;border:1px solid var(--bs-border-color,#dee2e6);border-radius:8px;text-align:center',
        'price'      => 'margin:0 0 12px;' . $font . ';font-size:18px;line-height:1.3;font-weight:bold;color:var(--bs-emphasis-color,#000000)',
        'footer'     => 'padding:16px 0 0;' . $font . ';font-size:12px;line-height:1.5;color:#6c757d;text-align:center',
        'footer_text' => 'margin:0 0 8px;' . $font . ';font-size:12px;line-height:1.5;color:#6c757d',
        'footer_link' => 'color:#6c757d;text-decoration:underline',
    );
}

/**
 * The inline style a node is drawn with: its mail block look first, then
 * the style it was given in the designer, which wins on a repeat.
 *
 * @param array $props a node's props
 * @return string
 */
function pg_mail_block_inline($props)
{
    $own = (is_array($props) && isset($props['inlineStyle']) && is_scalar($props['inlineStyle']))
        ? rtrim((string) $props['inlineStyle'], "; \t\n\r") : '';
    $kind = (is_array($props) && isset($props['_mail']) && is_string($props['_mail'])) ? $props['_mail'] : '';
    $styles = pg_mail_block_styles();

    if ($kind === '' || !isset($styles[$kind])) {
        return $own;
    }

    return $styles[$kind] . ($own !== '' ? ';' . $own : '');
}

/**
 * Whether a page tree is an e-mail design: its root carries props.pgEmail.
 *
 * @param mixed $tree a decoded tree
 * @return bool
 */
function pg_email_design_tree_is($tree)
{
    return is_array($tree) && isset($tree['props']) && is_array($tree['props']) && !empty($tree['props']['pgEmail']);
}

/**
 * A semantic node of a mail block.
 *
 * @param string $tag
 * @param string $kind     the block kind, a key of pg_mail_block_styles()
 * @param string $name     the layer name
 * @param array  $children
 * @param array  $extra    more props (text, href, cssClass, _attrs …)
 * @return array
 */
function pg_mail_block_node($tag, $kind, $name, $children = array(), $extra = array())
{
    return array(
        'type'     => 'semantic',
        'props'    => array_merge(array('tag' => $tag, 'cssClass' => '', 'customName' => $name, '_mail' => $kind), $extra),
        'children' => $children,
    );
}

/**
 * The attributes of a presentation table.
 *
 * @param string $width
 * @return array
 */
function pg_mail_table_attrs($width)
{
    return array(
        array('name' => 'role', 'value' => 'presentation'),
        array('name' => 'width', 'value' => $width),
        array('name' => 'cellpadding', 'value' => '0'),
        array('name' => 'cellspacing', 'value' => '0'),
        array('name' => 'border', 'value' => '0'),
    );
}

/**
 * The frame every e-mail design is built in: a centred 600 px table with
 * one cell, the blocks inside it.
 *
 * @param array $blocks the cell's children
 * @return array
 */
function pg_mail_frame_tree($blocks)
{
    $attrs = pg_mail_table_attrs('600');
    $attrs[] = array('name' => 'align', 'value' => 'center');

    return pg_mail_block_node('table', 'frame', lang('E-mail frame'), array(
        array('type' => 'semantic', 'props' => array('tag' => 'tbody', 'cssClass' => '', 'customName' => ''), 'children' => array(
            array('type' => 'semantic', 'props' => array('tag' => 'tr', 'cssClass' => '', 'customName' => ''), 'children' => array(
                pg_mail_block_node('td', 'cell', lang('Content'), $blocks),
            )),
        )),
    ), array('cssClass' => 'pg-mail-frame', '_attrs' => $attrs));
}

/**
 * The tree a new e-mail design starts with: the frame with a heading, a
 * line of text and a button.
 *
 * @return array
 */
function pg_email_design_starter_tree()
{
    return array(
        'type'     => 'root',
        'props'    => array('pgEmail' => 1),
        'children' => array(
            pg_mail_frame_tree(array(
                pg_mail_block_node('h1', 'heading', lang('Heading'), array(), array('text' => lang('A heading for your e-mail'))),
                pg_mail_block_node('p', 'text', lang('Text'), array(), array('text' => lang('Write what you want to tell your readers here.'))),
                pg_mail_block_node('p', 'button_row', lang('Button'), array(
                    pg_mail_block_node('a', 'button', lang('Button link'), array(), array('text' => lang('Visit our site'), 'href' => '/', 'target' => '')),
                )),
            )),
        ),
    );
}

/**
 * A page name for a new e-mail design: the words as an address, with the
 * first number from 2 that no page has taken when the plain name is taken.
 *
 * @param string        $words    e.g. "E-posta tasarımı"
 * @param array         $taken    page names already used (any case)
 * @param callable|null $is_taken whether a name is held by something else
 *                                (a file, a short link, a language directory)
 * @return string
 */
function pg_email_design_page_name($words, $taken, $is_taken = null)
{
    $base = trim(str_replace('_', '-', pg_sw_slugify(pg_transliterate_to_ascii($words))), '-');
    if ($base === '') {
        $base = 'email-design';
    }

    $used = array();
    foreach ((array) $taken as $name) {
        $used[mb_strtolower((string) $name, 'UTF-8')] = true;
    }

    $name = $base;
    $held = function ($name) use ($used, $is_taken) {
        return isset($used[$name]) || (is_callable($is_taken) && $is_taken($name));
    };

    for ($n = 2; $held($name) && $n < 10000; $n++) {
        $name = $base . '-' . $n;
    }

    return $name;
}

/**
 * A page name for a new e-mail design that no page has yet, and that the
 * save would not refuse as held by a file, a short link, a root folder or a
 * language directory. The base is letters, digits and hyphens only, so it
 * needs no LIKE escaping.
 *
 * @param string $words
 * @return string
 */
function pg_email_design_free_page_name($words)
{
    $base = pg_email_design_page_name($words, array());
    $rows = db_values("SELECT page_name FROM page WHERE page_name LIKE '" . e($base) . "%'");

    return pg_email_design_page_name($words, is_array($rows) ? $rows : array(), function ($name) {
        return pg_designer_page_name_taken_elsewhere($name) || pg_tr_is_reserved_name($name);
    });
}

/**
 * The tree with an editor id (`sd_<n>`) on every node that has none. The
 * canvas finds an element by its node id, so a node without one resolves
 * to the first element on the page. Ids already present are kept; new ones
 * count on past the highest `sd_<n>` the tree holds, so none repeats.
 *
 * @param array $tree
 * @return array
 */
function pg_email_design_tree_ids($tree)
{
    $n = 0;
    $walk = function ($node) use (&$walk, &$n) {
        if (!is_array($node)) {
            return;
        }
        if (isset($node['_id']) && preg_match('/^sd_(\d+)$/', (string) $node['_id'], $m) && (int) $m[1] > $n) {
            $n = (int) $m[1];
        }
        if (!empty($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $child) {
                $walk($child);
            }
        }
    };
    $walk($tree);
    _pg_tpl_assign_ids($tree, 'sd_', $n);

    return $tree;
}

/**
 * The editor's first tab for a new e-mail design: the starter tree, in the
 * e-mail designs folder, kept out of search, the sitemap and the search
 * engines, never a draft (the folder is private already).
 *
 * @param int    $folder_id
 * @param string $page_name the tab's and the page's name
 * @param array|null $tree  the tree to start from (a ready design); the starter when null
 * @return array a page descriptor as pg_designer_blank_page() gives
 */
function pg_email_design_new_page($folder_id, $page_name = '', $tree = null)
{
    $page = pg_designer_blank_page(0, pg_email_design_tree_ids(is_array($tree) ? $tree : pg_email_design_starter_tree()));
    // The tab carries the design's own words, not the editor's "New Page".
    $page['page_name']     = (string) $page_name;
    $page['page_folder']   = (int) $folder_id;
    $page['page_search']   = 0;
    $page['page_sitemap']  = 0;
    $page['page_noindex']  = 1;
    $page['page_nofollow'] = 1;

    return $page;
}

/**
 * The private "E-mail designs" folder, made on first use when $create is
 * set. 0 while there is none. A folder deleted by hand or sent to the
 * recycle bin is no longer it: a new one is made.
 *
 * @param bool $create
 * @return int
 */
function pg_email_designs_folder_id($create = false)
{
    $id = (int) pg_config_text(pg_email_designs_folder_key());

    if ($id > 0 && (!db_value("SELECT COUNT(*) FROM folder WHERE folder_id = '$id'") || in_array($id, pg_recycle_bin_folder_ids(), true))) {
        $id = 0;
    }

    if ($id > 0 || !$create) {
        return $id;
    }

    $root_id = (int) db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");
    $root_level = (int) db_value("SELECT folder_level FROM folder WHERE folder_id = '$root_id'");
    $name = lang('E-mail designs');

    db("INSERT INTO folder (folder_name, folder_parent, folder_level, folder_order, folder_access_control_type, folder_archived, folder_style, mobile_style_id, folder_timestamp, folder_user)
        VALUES ('" . e($name) . "', '$root_id', '" . ($root_level + 1) . "', '9997', 'private', '0', '0', '0', UNIX_TIMESTAMP(), '" . (defined('USER_ID') ? (int) USER_ID : 0) . "')");

    $id = (int) mysqli_insert_id(db::$con);

    if ($id <= 0) {
        return 0;
    }

    pg_config_text_save(pg_email_designs_folder_key(), (string) $id);
    log_activity(lang(array('string' => 'folder ({var:1}) was created', 'vars' => array($name))), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');

    return $id;
}

/**
 * The sender's organization as one line of text: name, address lines,
 * then city, state, postal code and country, the empty parts left out; in
 * the order of a country that has its own.
 *
 * @param array $org     name, address_1, address_2, city, state, zip_code, country
 * @param bool  $ordered false: the software's own order in every country, as
 *                       footers stored before carry it
 * @return string
 */
function pg_mail_footer_address($org, $ordered = true)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

    $org = (is_array($org) ? $org : array()) + array('name' => '', 'address_1' => '', 'address_2' => '', 'city' => '', 'state' => '', 'zip_code' => '', 'country' => '');
    $lines = $ordered ? pg_organization_address_footer_lines($org) : null;

    if ($lines !== null) {
        return implode(', ', array_filter(array_merge(array(trim((string) $org['name'])), $lines), 'strlen'));
    }

    // The country alone is no address.
    $country = pg_organization_address_given($org) ? $org['country'] : '';
    $place = trim(preg_replace('/\s+/', ' ', $org['city'] . ' ' . $org['state'] . ' ' . $org['zip_code'] . ' ' . $country));
    $parts = array();

    foreach (array(trim((string) $org['name']), trim((string) $org['address_1']), trim((string) $org['address_2']), $place) as $part) {
        if ($part !== '') {
            $parts[] = $part;
        }
    }

    return implode(', ', $parts);
}

/**
 * The footer block of an e-mail design filled in a stored campaign body:
 * its links (#pgmail-web, #pgmail-preferences, #pgmail-unsubscribe,
 * which the body's preparation may have made absolute or given a tracking
 * code) point at the web version and the preferences page, and the element
 * marked data-pg-mail-address holds the organization's address. The
 * addresses keep the tags the senders fill per recipient.
 *
 * @param string $html
 * @param string $web_url         the web version, with <reference_code></reference_code>
 * @param string $preferences_url the preferences page, with <email_address_id></email_address_id>
 * @param string $address         plain text
 * @return string
 */
function pg_mail_footer_fill($html, $web_url, $preferences_url, $address)
{
    $urls = array('web' => $web_url, 'preferences' => $preferences_url, 'unsubscribe' => $preferences_url);
    $html = (string) preg_replace_callback('/href=(["\'])[^"\']*#pgmail-(web|preferences|unsubscribe)\b[^"\']*\1/i', function ($m) use ($urls) {
        return 'href="' . $urls[strtolower($m[2])] . '"';
    }, (string) $html);

    return (string) preg_replace_callback('/(<([a-z0-9]+)\b[^>]*\sdata-pg-mail-address(?:=(["\'])[^"\']*\3)?[^>]*>).*?(<\/\2\s*>)/is', function ($m) use ($address) {
        return $m[1] . h($address) . $m[4];
    }, $html);
}

/**
 * Whether a body gives its reader a way out: a link to the preferences page
 * or to unsubscribe (#pgmail-preferences, #pgmail-unsubscribe), the links
 * pg_mail_footer_fill() points at the preferences page. A design whose own
 * footer lost both keeps the fixed campaign footer, so no campaign goes out
 * without an unsubscribe link.
 *
 * @param string $html
 * @return bool
 */
function pg_mail_footer_has_unsubscribe($html)
{
    return (bool) preg_match('/href=(["\'])[^"\']*#pgmail-(preferences|unsubscribe)(?![A-Za-z0-9_-])[^"\']*\1/i', (string) $html);
}

/**
 * The colours of a palette as the mail pass writes them: the custom
 * properties its stylesheet sets on a light page for the primary and the
 * secondary colour (pg_design_palette_css()), hex values only. Empty for
 * plain Bootstrap, so the blocks' fallbacks are written as before.
 *
 * @param string $primary   #rrggbb, '' for plain Bootstrap
 * @param string $secondary #rrggbb
 * @return array '--name' => '#rrggbb'
 */
function pg_email_palette_vars_from($primary, $secondary)
{
    $p = _pg_theme_rgb((string) $primary);
    $s = _pg_theme_rgb((string) $secondary);

    if (!$p || !$s) {
        return array();
    }

    list($primary_vars) = _pg_theme_role('primary', $p);
    list($secondary_vars) = _pg_theme_role('secondary', $s);
    $vars = array();

    foreach (array_merge($primary_vars, $secondary_vars) as $name => $value) {
        if (preg_match('/^#[0-9a-f]{6}$/', strtolower((string) $value))) {
            $vars[$name] = strtolower((string) $value);
        }
    }

    return $vars;
}

/**
 * The colours of a design's palette for the mail pass (none for plain
 * Bootstrap or a design without a framework's theme).
 *
 * @param string $palette style.style_palette
 * @return array pg_email_palette_vars_from()
 */
function pg_email_palette_vars($palette)
{
    $palette = pg_design_palette_key((string) $palette);

    if ($palette === '') {
        return array();
    }

    $colors = pg_design_palette_colors($palette);

    return pg_email_palette_vars_from($colors['primary'], $colors['secondary']);
}

/**
 * The palette of the site's own design, the one its home page wears: a new
 * e-mail design starts in it and the ready designs are previewed in it.
 * '' (plain Bootstrap) before the theme columns or without a home page.
 *
 * @return string
 */
function pg_email_site_palette()
{
    static $palette = null;

    if ($palette !== null) {
        return $palette;
    }

    $palette = '';

    if (pg_design_look_ready()) {
        $palette = pg_design_palette_key((string) db_value(
            "SELECT style.style_palette FROM page
            INNER JOIN style ON page.page_style = style.style_id
            WHERE page.page_home = 'yes' ORDER BY page.page_id LIMIT 1"
        ));
    }

    return $palette;
}

/**
 * The palette a page's design wears, '' when none.
 *
 * @param int $page_id
 * @return string
 */
function pg_email_page_palette($page_id)
{
    if (!pg_design_look_ready()) {
        return '';
    }

    return pg_design_palette_key((string) db_value(
        "SELECT style.style_palette FROM page
        INNER JOIN style ON page.page_style = style.style_id
        WHERE page.page_id = '" . (int) $page_id . "' LIMIT 1"
    ));
}
