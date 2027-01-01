<?php

/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// ========================= DESIGN THEMES =========================================================
//
// A visual-editor design built on Bootstrap wears two independent things:
//
//   the look     shape, depth and type: corners, shadows, lines, fonts, how
//                buttons and cards behave (assets/css/themes/looks/<key>.css,
//                --pg-* tokens read by assets/css/themes/base.css)
//   the palette  colour: a primary and a secondary colour worked out into
//                every shade Bootstrap needs, light and dark mode
//                (assets/css/themes/palettes/<key>.css)
//
// Both are stylesheets: nothing is written into the pages. A design stores
// its choice on the style row (style.style_look, style.style_palette,
// 2026.4.5) as '' (none: plain Bootstrap), a built-in key, or file-<id> for
// a look or palette the operator made in the editor, saved as a design CSS
// file in the file manager so other designs can wear it too.
//
// The stylesheets load right after bootstrap.css, in this order:
//   bridge.css   Bootstrap's literal component colours pointed at variables
//   base.css     the look tokens applied to every component (with a look)
//   the look     its tokens
//   the palette  its colours
// so the design's own stylesheets, User Styles and the theme file still win.

// The columns exist (2026.4.5).
function pg_design_look_ready($recheck = false)
{
    static $cached = null;
    if ($cached !== null && !$recheck) return $cached;
    $cached = false;
    if (!isset(db::$con) || !db::$con) return false;
    $result = @mysqli_query(db::$con, "SHOW COLUMNS FROM style WHERE Field IN ('style_look', 'style_palette')");
    $cached = ($result && @mysqli_num_rows($result) == 2);
    return $cached;
}

// ── Colour mode ────────────────────────────────────────────────────────────
//
// A design's colour mode (style.style_color_mode, 2026.11.0, 11.0.186):
//   ''     none: the page sets no mode and looks as it always did
//   light  data-bs-theme="light" on <html>
//   dark   data-bs-theme="dark" on <html>
//   auto   the visitor's system (prefers-color-scheme), resolved in <head>
// A visitor's own choice, made with a theme switcher and stored under
// "pg-theme" (assets/js/pg_theme_switcher.js), wins over the design's mode;
// the mode only fills in where the visitor has stored nothing.

// The column exists (2026.11.0, 11.0.186).
function pg_design_color_mode_ready($recheck = false)
{
    static $cached = null;
    if ($cached !== null && !$recheck) return $cached;
    $cached = function_exists('pg_schema_has') && pg_schema_has('style', 'style_color_mode');
    return $cached;
}

// A stored or posted mode as one of the four keys; anything else is ''.
function pg_design_color_mode_key($value)
{
    $value = is_scalar($value) ? strtolower(trim((string)$value)) : '';
    return in_array($value, array('light', 'dark', 'auto'), true) ? $value : '';
}

// The inline script that puts the mode on <html> before the page paints:
// the visitor's stored choice first, then the design's mode from
// data-pg-color-mode; "auto" resolves to the system's and keeps following
// it while the page is open, unless a theme switcher's engine runs on the
// page (window.pgThemeInit): the engine follows the system itself and
// knows when the visitor has picked a mode since.
function pg_design_color_mode_script()
{
    return '<script>(function(){var d=document.documentElement,t=null,'
         . 'm=window.matchMedia?window.matchMedia("(prefers-color-scheme: dark)"):null;'
         . 'try{t=localStorage.getItem("pg-theme");}catch(e){}'
         . 'if(t!=="light"&&t!=="dark"&&t!=="auto"){t=d.getAttribute("data-pg-color-mode");}'
         . 'if(t==="auto"){var f=function(){d.setAttribute("data-bs-theme",(m&&m.matches)?"dark":"light");},'
         . 'g=function(){if(!window.pgThemeInit){f();}};f();'
         . 'if(m){if(m.addEventListener){m.addEventListener("change",g);}else if(m.addListener){m.addListener(g);}}}'
         . 'else if(t==="light"||t==="dark"){d.setAttribute("data-bs-theme",t);}})();</script>';
}

// The look a design wears, as data-pg-look on <html> names it: its key when
// the look's stylesheet loads, '' when none does (no look, a framework other
// than Bootstrap, a saved look whose file has gone). A design's User Styles
// scope what belongs to one look under [data-pg-look="<key>"].
function pg_design_worn_look($look, $framework = 'bootstrap5')
{
    foreach (pg_design_theme_assets($look, '', $framework) as $a) {
        if ($a['id'] === 'pg-theme-look') return pg_design_look_key($look);
    }
    return '';
}

// Markup with data-pg-look on its first <html>, replacing one the design's
// own markup put there; empty for a design that wears no look. Markup
// without <html> comes back unchanged.
function pg_design_look_attr_apply($content, $look)
{
    if (!is_string($content)) return $content;
    if (!preg_match('~<html\b[^>]*>~i', $content, $m, PREG_OFFSET_CAPTURE)) return $content;
    $tag = $m[0][0];
    $new = preg_replace('~\s+data-pg-look\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $tag);
    $new = preg_replace('~^<html\b~i', '<html data-pg-look="' . h((string)$look) . '"', $new);
    return substr_replace($content, $new, $m[0][1], strlen($tag));
}

// A published page in the design's colour mode: the mode on the first
// <html> (data-pg-color-mode, and data-bs-theme for light and dark, so the
// page reads right without script) and the script above before </head>.
// An empty mode, or markup without <html>, comes back unchanged.
function pg_design_color_mode_apply($content, $mode)
{
    $mode = pg_design_color_mode_key($mode);
    if ($mode === '' || !is_string($content)) return $content;
    if (!preg_match('~<html\b[^>]*>~i', $content, $m, PREG_OFFSET_CAPTURE)) return $content;

    $tag = $m[0][0];
    // The design's mode replaces a data-bs-theme the design's own markup
    // put on <html>.
    $new = preg_replace('~\s+data-(?:bs-theme|pg-color-mode)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $tag);
    $attrs = ' data-pg-color-mode="' . $mode . '"';
    if ($mode !== 'auto') $attrs .= ' data-bs-theme="' . $mode . '"';
    $new = preg_replace('~^<html\b~i', '<html' . $attrs, $new);
    $content = substr_replace($content, $new, $m[0][1], strlen($tag));

    $script = pg_design_color_mode_script() . "\n";
    $head = stripos($content, '</head>');
    return ($head !== false) ? substr_replace($content, $script, $head, 0) : $content;
}

// Every built-in look, in the order they are offered. `family` is its chip
// in the theme picker (pg_design_look_families()); `preview` feeds the small
// sample the editor draws on the look's card.
function pg_design_looks()
{
    return array(
        'modern-soft' => array(
            'name'        => lang('Modern Soft'),
            'family'      => 'soft',
            'description' => lang('Rounded corners, soft shadows and roomy controls.'),
            'preview'     => array('radius' => 12, 'btn_radius' => 10, 'shadow' => 'soft', 'border' => 1, 'heading' => 'sans', 'weight' => 700, 'caps' => false),
        ),
        'modern-sharp' => array(
            'name'        => lang('Modern Sharp'),
            'family'      => 'sharp',
            'description' => lang('Square corners, crisp lines and capital letters on the buttons.'),
            'preview'     => array('radius' => 0, 'btn_radius' => 0, 'shadow' => 'none', 'border' => 1, 'heading' => 'sans', 'weight' => 800, 'caps' => true),
        ),
        'minimal' => array(
            'name'        => lang('Minimal'),
            'family'      => 'plain',
            'description' => lang('Hairlines, small corners and plenty of air.'),
            'preview'     => array('radius' => 6, 'btn_radius' => 5, 'shadow' => 'none', 'border' => 1, 'heading' => 'sans', 'weight' => 500, 'caps' => false),
        ),
        'corporate' => array(
            'name'        => lang('Corporate'),
            'family'      => 'plain',
            'description' => lang('Measured corners, compact controls, made for information.'),
            'preview'     => array('radius' => 6, 'btn_radius' => 5, 'shadow' => 'crisp', 'border' => 1, 'heading' => 'sans', 'weight' => 600, 'caps' => false),
        ),
        'elegant' => array(
            'name'        => lang('Elegant'),
            'family'      => 'serif',
            'description' => lang('Serif headings, fine lines and spaced capitals.'),
            'preview'     => array('radius' => 2, 'btn_radius' => 0, 'shadow' => 'none', 'border' => 1, 'heading' => 'serif', 'weight' => 400, 'caps' => true),
        ),
        'playful' => array(
            'name'        => lang('Playful'),
            'family'      => 'soft',
            'description' => lang('Pill buttons, big round corners and coloured shadows.'),
            'preview'     => array('radius' => 20, 'btn_radius' => 99, 'shadow' => 'glow', 'border' => 0, 'heading' => 'rounded', 'weight' => 800, 'caps' => false),
        ),
        'bold' => array(
            'name'        => lang('Brutalist'),
            'family'      => 'sharp',
            'description' => lang('Thick outlines, hard offset shadows and heavy type.'),
            'preview'     => array('radius' => 8, 'btn_radius' => 8, 'shadow' => 'hard', 'border' => 2, 'heading' => 'sans', 'weight' => 900, 'caps' => false),
        ),
        'editorial' => array(
            'name'        => lang('Editorial'),
            'family'      => 'serif',
            'description' => lang('Magazine page: serif text, heavy headings, hairlines, square corners.'),
            'preview'     => array('radius' => 2, 'btn_radius' => 2, 'shadow' => 'none', 'border' => 1, 'heading' => 'serif', 'weight' => 800, 'caps' => false),
        ),
        'technical' => array(
            'name'        => lang('Technical'),
            'family'      => 'sharp',
            'description' => lang('Monospace headings, square corners, thin outlines, capitals on the buttons.'),
            'preview'     => array('radius' => 0, 'btn_radius' => 0, 'shadow' => 'crisp', 'border' => 1, 'heading' => 'mono', 'weight' => 600, 'caps' => true),
        ),
        'organic' => array(
            'name'        => lang('Organic'),
            'family'      => 'soft',
            'description' => lang('Rounded type, big soft corners, soft layered shadows, no card outline.'),
            'preview'     => array('radius' => 16, 'btn_radius' => 14, 'shadow' => 'soft', 'border' => 0, 'heading' => 'rounded', 'weight' => 700, 'caps' => false),
        ),
        'luxe' => array(
            'name'        => lang('Luxe'),
            'family'      => 'serif',
            'description' => lang('Light serif headings, widely spaced capitals, deep shadows, slim lines.'),
            'preview'     => array('radius' => 4, 'btn_radius' => 0, 'shadow' => 'deep', 'border' => 1, 'heading' => 'serif', 'weight' => 300, 'caps' => true),
        ),
        'glass' => array(
            'name'        => lang('Glass'),
            'family'      => 'soft',
            'description' => lang('Large corners, pill buttons, no outlines, deep layered shadows, grotesque headings.'),
            'preview'     => array('radius' => 14, 'btn_radius' => 99, 'shadow' => 'deep', 'border' => 0, 'heading' => 'grotesk', 'weight' => 600, 'caps' => false),
        ),
        'display' => array(
            'name'        => lang('Display Headlines'),
            'family'      => 'soft',
            'description' => lang('Very light, large headings with tight letter spacing, large corners and soft depth.'),
            'preview'     => array('radius' => 20, 'btn_radius' => 99, 'shadow' => 'soft', 'border' => 0, 'heading' => 'sans', 'weight' => 200, 'caps' => false),
        ),
        'precision' => array(
            'name'        => lang('Precision'),
            'family'      => 'sharp',
            'description' => lang('Flat and square: no shadows, thin type, widely spaced capitals on the buttons.'),
            'preview'     => array('radius' => 0, 'btn_radius' => 0, 'shadow' => 'none', 'border' => 1, 'heading' => 'sans', 'weight' => 300, 'caps' => true),
        ),
        'pill' => array(
            'name'        => lang('Pill'),
            'family'      => 'soft',
            'description' => lang('Fully rounded buttons and fields, large card corners, one soft wide shadow, no lines.'),
            'preview'     => array('radius' => 22, 'btn_radius' => 99, 'shadow' => 'soft', 'border' => 0, 'heading' => 'sans', 'weight' => 700, 'caps' => false),
        ),
        'layered' => array(
            'name'        => lang('Layered'),
            'family'      => 'soft',
            'description' => lang('Cards floating on a deep two-step shadow, rounded buttons, heavy headings.'),
            'preview'     => array('radius' => 18, 'btn_radius' => 14, 'shadow' => 'deep', 'border' => 0, 'heading' => 'sans', 'weight' => 800, 'caps' => false),
        ),
        'paper' => array(
            'name'        => lang('Paper'),
            'family'      => 'serif',
            'description' => lang('Flat: firm lines in place of shadows, small corners, serif headings.'),
            'preview'     => array('radius' => 10, 'btn_radius' => 8, 'shadow' => 'none', 'border' => 2, 'heading' => 'serif', 'weight' => 600, 'caps' => false),
        ),
    );
}

// The look new designs start with.
function pg_design_default_look()
{
    return 'modern-soft';
}

// Every built-in palette: a primary and a secondary colour. Chosen so white
// text on either reads at 4.5:1 or better, except where the generator turns
// the text dark (amber, silver). The palettes listed first also carry a
// `paper` (the page and its soft surfaces) and an `accent` (badges, marks,
// highlights; never a button or a link); they are offered before the older
// two-colour ones, whose values and stylesheets stay as they are. `tone` is
// the palette's chip in the theme picker (pg_design_palette_tones()); it
// writes nothing into the stylesheet.
function pg_design_palettes()
{
    return array(
        'terracotta' => array('name' => lang('Terracotta'),      'tone' => 'warm', 'primary' => '#a8492a', 'secondary' => '#2f3e46', 'paper' => '#fbf6f0', 'accent' => '#e9c46a'),
        'olive'      => array('name' => lang('Olive Grove'),     'tone' => 'nature', 'primary' => '#5a6b2f', 'secondary' => '#3a2e25', 'paper' => '#f8f6ec', 'accent' => '#d9a441'),
        'ink-sand'   => array('name' => lang('Ink and Sand'),    'tone' => 'neutral', 'primary' => '#1f2933', 'secondary' => '#946026', 'paper' => '#f7f3ea', 'accent' => '#d1495b'),
        'deep-teal'  => array('name' => lang('Deep Teal'),       'tone' => 'cool', 'primary' => '#0b5563', 'secondary' => '#a84a1a', 'paper' => '#f1f8f8', 'accent' => '#f4b942'),
        'plum'       => array('name' => lang('Plum'),            'tone' => 'purple', 'primary' => '#6d2e5b', 'secondary' => '#2d3047', 'paper' => '#faf5f8', 'accent' => '#e0a458'),
        'nordic'     => array('name' => lang('Nordic'),          'tone' => 'cool', 'primary' => '#2e4a62', 'secondary' => '#4f6f66', 'paper' => '#f3f7f9', 'accent' => '#e07a5f'),
        'rosewood'   => array('name' => lang('Rosewood'),        'tone' => 'warm', 'primary' => '#a23b4a', 'secondary' => '#3d405b', 'paper' => '#fdf6f4', 'accent' => '#81b29a'),
        'pine'       => array('name' => lang('Pine'),            'tone' => 'nature', 'primary' => '#1f5c4a', 'secondary' => '#23302b', 'paper' => '#f2f8f4', 'accent' => '#e9b44c'),
        'royal'      => array('name' => lang('Royal'),           'tone' => 'cool', 'primary' => '#3a3fa8', 'secondary' => '#111827', 'paper' => '#f5f6fd', 'accent' => '#f2a65a'),
        'clay-sky'   => array('name' => lang('Clay and Sky'),    'tone' => 'warm', 'primary' => '#96553a', 'secondary' => '#2f6690', 'paper' => '#faf6f2', 'accent' => '#86bbd8'),
        'warm-mono'  => array('name' => lang('Warm Mono'),       'tone' => 'neutral', 'primary' => '#262220', 'secondary' => '#7a6f66', 'paper' => '#f8f5f1', 'accent' => '#c8553d'),
        'berry'      => array('name' => lang('Berry'),           'tone' => 'warm', 'primary' => '#b0224f', 'secondary' => '#1b3a4b', 'paper' => '#fdf5f7', 'accent' => '#f6ae2d'),
        'classic'    => array('name' => lang('Classic Blue'),    'tone' => 'cool', 'primary' => '#2563eb', 'secondary' => '#475569'),
        'ocean'      => array('name' => lang('Ocean'),           'tone' => 'cool', 'primary' => '#0f766e', 'secondary' => '#1e3a8a'),
        'emerald'    => array('name' => lang('Emerald'),         'tone' => 'nature', 'primary' => '#047857', 'secondary' => '#1f2937'),
        'forest'     => array('name' => lang('Forest'),          'tone' => 'nature', 'primary' => '#3f6212', 'secondary' => '#78350f'),
        'sunset'     => array('name' => lang('Sunset'),          'tone' => 'warm', 'primary' => '#c2410c', 'secondary' => '#6b21a8'),
        'coral'      => array('name' => lang('Coral'),           'tone' => 'warm', 'primary' => '#e11d48', 'secondary' => '#0f766e'),
        'lavender'   => array('name' => lang('Lavender'),        'tone' => 'purple', 'primary' => '#7c3aed', 'secondary' => '#be185d'),
        'midnight'   => array('name' => lang('Midnight'),        'tone' => 'cool', 'primary' => '#1e3a8a', 'secondary' => '#b45309'),
        'burgundy'   => array('name' => lang('Burgundy'),        'tone' => 'warm', 'primary' => '#9f1239', 'secondary' => '#57534e'),
        'amber'      => array('name' => lang('Amber'),           'tone' => 'warm', 'primary' => '#d97706', 'secondary' => '#1c1917'),
        'sky'        => array('name' => lang('Sky'),             'tone' => 'cool', 'primary' => '#0369a1', 'secondary' => '#4338ca'),
        'fuchsia'    => array('name' => lang('Fuchsia'),         'tone' => 'purple', 'primary' => '#a21caf', 'secondary' => '#312e81'),
        'graphite'   => array('name' => lang('Graphite'),        'tone' => 'neutral', 'primary' => '#18181b', 'secondary' => '#71717a'),
        'aurora'     => array('name' => lang('Northern Lights'), 'tone' => 'cool', 'primary' => '#4f46e5', 'secondary' => '#0e7490'),
        'cobalt'     => array('name' => lang('Cobalt'),          'tone' => 'cool', 'primary' => '#0047ab', 'secondary' => '#0f172a'),
        'crimson'    => array('name' => lang('Crimson'),         'tone' => 'warm', 'primary' => '#b91c1c', 'secondary' => '#1f2937'),
        'sage'       => array('name' => lang('Sage'),            'tone' => 'nature', 'primary' => '#4a6b53', 'secondary' => '#9a3412'),
        'cocoa'      => array('name' => lang('Cocoa'),           'tone' => 'warm', 'primary' => '#6f4e37', 'secondary' => '#0f766e'),
        'steel'      => array('name' => lang('Steel'),           'tone' => 'cool', 'primary' => '#3e5c76', 'secondary' => '#0f766e'),
        'onyx'       => array('name' => lang('Onyx'),            'tone' => 'neutral', 'primary' => '#0b0b0f', 'secondary' => '#0062ff'),
        'silver'     => array('name' => lang('Silver'),          'tone' => 'neutral', 'primary' => '#c4c8d0', 'secondary' => '#16171c'),
        'electric'   => array('name' => lang('Electric Blue'),   'tone' => 'cool', 'primary' => '#0062ff', 'secondary' => '#a1a6b0'),
    );
}

// The look families of the theme picker, in the order of their chips; "No
// theme" (the empty key) sits last under `plain`.
function pg_design_look_families()
{
    return array(
        'soft'  => lang('Soft'),
        'sharp' => lang('Sharp'),
        'serif' => lang('Classic'),
        'plain' => lang('Plain'),
    );
}

// The palette tones of the theme picker, in the order of their chips;
// "Bootstrap" (the empty key) sits last under `cool`.
function pg_design_palette_tones()
{
    return array(
        'warm'    => lang('Warm'),
        'nature'  => lang('Nature'),
        'cool'    => lang('Cool'),
        'purple'  => lang('Purple'),
        'neutral' => lang('Neutral'),
    );
}

// The family and the tone of the empty keys: "No theme" and "Bootstrap".
function pg_design_theme_empty_places()
{
    return array('family' => 'plain', 'tone' => 'cool');
}

// The ready themes of the theme picker, look then palette, in the order they
// are offered: no look and no palette twice.
function pg_design_theme_pairs()
{
    return array(
        array('look' => 'modern-soft', 'palette' => 'classic'),
        array('look' => 'organic',     'palette' => 'pine'),
        array('look' => 'display',     'palette' => 'onyx'),
        array('look' => 'luxe',        'palette' => 'plum'),
        array('look' => 'bold',        'palette' => 'amber'),
        array('look' => 'minimal',     'palette' => 'nordic'),
        array('look' => 'elegant',     'palette' => 'terracotta'),
        array('look' => 'editorial',   'palette' => 'ink-sand'),
        array('look' => 'technical',   'palette' => 'graphite'),
        array('look' => 'playful',     'palette' => 'coral'),
        array('look' => 'corporate',   'palette' => 'steel'),
        array('look' => 'glass',       'palette' => 'aurora'),
    );
}

// The colours a palette's card shows when drawn dark, as its stylesheet's
// dark block writes them: the primary and secondary as text and lines on
// the dark surfaces (--pg-*-fg), the paper as Bootstrap's dark body (the
// dark block gives var(--bs-body-bg)) and the accent unchanged. '' where
// the palette has no paper or accent. False for a colour that is not a hex.
function pg_design_palette_dark_colors($primary, $secondary, $paper = '', $accent = '')
{
    $p = _pg_theme_rgb($primary);
    $s = _pg_theme_rgb($secondary);
    if (!$p || !$s) return false;
    list(, $pd) = _pg_theme_role('primary', $p);
    list(, $sd) = _pg_theme_role('secondary', $s);
    $ac = ((string)$accent !== '') ? _pg_theme_rgb($accent) : null;
    return array(
        'primary'   => $pd['--pg-primary-fg'],
        'secondary' => $sd['--pg-secondary-fg'],
        'paper'     => ((string)$paper !== '') ? '#212529' : '',
        'accent'    => $ac ? _pg_theme_hex($ac) : '',
    );
}

// Bootstrap's own colours, for the "no palette" swatch.
function pg_design_bootstrap_colors()
{
    return array('primary' => '#0d6efd', 'secondary' => '#6c757d');
}

// '' | a built-in key | file-<id>; anything else reads as ''.
function pg_design_look_key($value)
{
    $value = is_scalar($value) ? strtolower(trim((string)$value)) : '';
    if ($value === '') return '';
    $looks = pg_design_looks();
    if (isset($looks[$value])) return $value;
    if (preg_match('/^file-([1-9][0-9]{0,9})$/', $value)) return $value;
    return '';
}

function pg_design_palette_key($value)
{
    $value = is_scalar($value) ? strtolower(trim((string)$value)) : '';
    if ($value === '') return '';
    $palettes = pg_design_palettes();
    if (isset($palettes[$value])) return $value;
    if (preg_match('/^file-([1-9][0-9]{0,9})$/', $value)) return $value;
    return '';
}

// The file id of a file-<id> key, 0 for anything else.
function pg_design_theme_file_id($key)
{
    return preg_match('/^file-([1-9][0-9]{0,9})$/', (string)$key, $m) ? (int)$m[1] : 0;
}

// Where the shipped stylesheets are, on disk and on the site.
function pg_design_theme_dir()
{
    return PG_FUNCTIONS_DIR . '/assets/css/themes';
}

function pg_design_theme_url($relative)
{
    $path = pg_design_theme_dir() . '/' . $relative;
    return (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : '')
        . '/assets/css/themes/' . $relative . '?v=' . (int)@filemtime($path);
}

// ── Custom looks and palettes (design CSS files) ───────────────────────────

// A saved look or palette opens with a one-line header the editor reads back
// to offer the file again and to reopen it for changes:
//   /*! pg-theme {"kind":"look","base":"modern-soft","controls":{...}} */
function pg_design_theme_header($meta)
{
    // Slashes stay escaped, so nothing in a name can close the comment.
    return '/*! pg-theme ' . json_encode($meta, JSON_UNESCAPED_UNICODE) . ' */';
}

// A name made safe to stand inside a /* ... */ comment. One pass of
// str_replace('*/', '') would turn "**//" into "*/", so it repeats until
// none is left.
function pg_design_theme_comment_text($text)
{
    $text = (string)$text;
    while (strpos($text, '*/') !== false) {
        $text = str_replace('*/', '', $text);
    }
    return $text;
}

function pg_design_theme_read_header($file_name)
{
    $path = FILE_DIRECTORY_PATH . '/' . $file_name;
    if ($file_name === '' || strpos($file_name, '/') !== false || !is_file($path)) return null;
    $fh = @fopen($path, 'rb');
    if (!$fh) return null;
    $head = (string)fread($fh, 4096);
    fclose($fh);
    if (!preg_match('~^/\*! pg-theme (\{.*?\}) \*/~s', $head, $m)) return null;
    $meta = json_decode($m[1], true);
    return is_array($meta) && isset($meta['kind']) ? $meta : null;
}

// Every custom look or palette in the file manager: array of
// array(id, name, file, url, meta). Read once per request.
function pg_design_theme_files($kind = null)
{
    static $all = null;
    if ($all === null) {
        $all = array('look' => array(), 'palette' => array());
        $rows = db_items("SELECT id, name, timestamp FROM files WHERE type = 'css' AND design = '1' ORDER BY name ASC");
        foreach ((is_array($rows) ? $rows : array()) as $r) {
            $meta = pg_design_theme_read_header((string)$r['name']);
            if (!$meta || !isset($all[$meta['kind']])) continue;
            $all[$meta['kind']][(int)$r['id']] = array(
                'id'   => (int)$r['id'],
                'name' => isset($meta['name']) && $meta['name'] !== '' ? (string)$meta['name'] : preg_replace('/\.css$/i', '', (string)$r['name']),
                'file' => (string)$r['name'],
                'url'  => (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (string)$r['name'] . '?v=' . (int)$r['timestamp'],
                'meta' => $meta,
            );
        }
    }
    if ($kind === null) return $all;
    return isset($all[$kind]) ? $all[$kind] : array();
}

// ── What a design loads ────────────────────────────────────────────────────

// The stylesheets of a look and a palette, in load order: array of
// array(id, url). Empty for a design without a framework, and for a choice
// whose file has gone. $variables_url is the design's variables stylesheet
// (pg_design_variables_url()), loaded last; it needs the bridge and the
// look engine, whose defaults are plain Bootstrap.
function pg_design_theme_assets($look, $palette, $framework = 'bootstrap5', $variables_url = '')
{
    $out = array();
    if (function_exists('pg_design_framework')) {
        $fw = pg_design_framework($framework);
        if (empty($fw['bootstrap'])) return $out;
    }
    $look    = pg_design_look_key($look);
    $palette = pg_design_palette_key($palette);

    $look_url = '';
    if ($look !== '') {
        $fid = pg_design_theme_file_id($look);
        if ($fid > 0) {
            $files = pg_design_theme_files('look');
            if (isset($files[$fid])) $look_url = $files[$fid]['url'];
        } else {
            $look_url = pg_design_theme_url('looks/' . $look . '.css');
        }
    }
    $palette_url = '';
    if ($palette !== '') {
        $fid = pg_design_theme_file_id($palette);
        if ($fid > 0) {
            $files = pg_design_theme_files('palette');
            if (isset($files[$fid])) $palette_url = $files[$fid]['url'];
        } else {
            $palette_url = pg_design_theme_url('palettes/' . $palette . '.css');
        }
    }

    $variables_url = (string)$variables_url;
    if ($look_url === '' && $palette_url === '' && $variables_url === '') return $out;
    $out[] = array('id' => 'pg-theme-bridge', 'url' => pg_design_theme_url('bridge.css'));
    if ($look_url !== '' || $variables_url !== '') {
        $out[] = array('id' => 'pg-theme-base', 'url' => pg_design_theme_url('base.css'));
    }
    if ($look_url !== '') {
        $out[] = array('id' => 'pg-theme-look', 'url' => $look_url);
    }
    if ($palette_url !== '') {
        $out[] = array('id' => 'pg-theme-palette', 'url' => $palette_url);
    }
    if ($variables_url !== '') {
        $out[] = array('id' => 'pg-theme-variables', 'url' => $variables_url);
    }
    return $out;
}

// The same, as <link> tags for the page head.
function pg_design_theme_links($look, $palette, $framework = 'bootstrap5', $variables_url = '')
{
    $html = '';
    foreach (pg_design_theme_assets($look, $palette, $framework, $variables_url) as $a) {
        $html .= '<link rel="stylesheet" id="' . h($a['id']) . '" href="' . h($a['url']) . '">';
    }
    return $html;
}

// The print stylesheet of a page whose stylesheets ($theme_links,
// pg_design_theme_links()) do not carry the print block of themes/base.css:
// a classic style, or a design with no look and no variables. '' for the rest.
function pg_design_print_link($theme_links)
{
    if (strpos((string)$theme_links, 'id="pg-theme-base"') !== false) return '';
    $url = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : '')
        . '/assets/css/site_print.css?v=' . (int)@filemtime(PG_FUNCTIONS_DIR . '/assets/css/site_print.css');
    return '<link rel="stylesheet" id="pg-site-print" media="print" href="' . h($url) . '">';
}

// What a visitor's page needs where the browser paints in the system's own
// colours (a Windows contrast theme, forced-colors: active): fills go there,
// and with them every tick, chosen tab and pressed button that Bootstrap 5
// draws by a fill alone. Ticked boxes and radios become the browser's own,
// the rest takes the system's highlight; a cross, a chevron and the menu's
// lines are pictures in one colour, so they are drawn as masks. Printed in
// the page, as no one stylesheet reaches every kind of design; the browser
// reads it nowhere else. :root lifts each rule over Bootstrap's.
function pg_design_contrast_style()
{
    $on = ':root :is(.btn-check:checked + .btn, .btn.active, .btn[aria-pressed="true"], .nav-link.active,'
        . ' .list-group-item.active, .dropdown-item.active, .page-item.active > .page-link, .page-link.active)';
    return '<style id="pg-contrast">@media (forced-colors: active) {'
        . ' :root .form-check-input:is([type="checkbox"], [type="radio"]) { appearance: auto; background-image: none; }'
        . ' ' . $on . ' { forced-color-adjust: none; color: HighlightText; background: Highlight; border-color: Highlight; }'
        . ' ' . $on . ' * { color: inherit; }'
        . ' :root .progress { border: 1px solid CanvasText; }'
        . ' :root .progress-bar { forced-color-adjust: none; color: HighlightText; background: Highlight; }'
        . ' :root .btn-close { forced-color-adjust: none; background: ButtonText; mask: var(--bs-btn-close-bg) center / 1em no-repeat; filter: none; }'
        . ' :root .navbar-toggler-icon { forced-color-adjust: none; background: ButtonText; mask: var(--bs-navbar-toggler-icon-bg) center / 100% no-repeat; filter: none; }'
        . ' :root .accordion-button::after { forced-color-adjust: none; background: ButtonText; mask: var(--bs-accordion-btn-icon) center / var(--bs-accordion-btn-icon-width) no-repeat; }'
        . ' }</style>';
}

// The page's markup and its stylesheets, array($content, $stylesheet), with
// the readable inks of a dark page (themes/dark_text.css) linked right after
// Bootstrap, wherever the design's assets have put it. Only for a Bootstrap
// design without the bridge, which has them already ($theme_links,
// pg_design_theme_links()), and only when the page can be dark: the design has
// a colour mode, the page a theme switcher, or its markup a dark part.
function pg_design_dark_text_place($content, $stylesheet, $theme_links, $framework, $mode)
{
    $same = array($content, $stylesheet);
    if (empty($framework['bootstrap']) || strpos((string)$theme_links, 'id="pg-theme-bridge"') !== false) return $same;
    if (pg_design_color_mode_key($mode) === ''
        && strpos((string)$content, 'data-pg-theme-switcher') === false
        && !preg_match('~<[a-z][^<>]*\sdata-bs-theme\s*=\s*["\']?dark\b~i', (string)$content)) return $same;

    $link = '<link rel="stylesheet" id="pg-dark-text" href="' . h(pg_design_theme_url('dark_text.css')) . '">';
    // The assets panel's Bootstrap row stands in the page's head already.
    foreach (array(1, 0) as $i) {
        if (preg_match_all('~<link\b[^>]*\shref="[^"]*/bootstrap(?:\.rtl)?(?:\.min)?\.css(?:[?#][^"]*)?"[^>]*>~i', (string)$same[$i], $found, PREG_OFFSET_CAPTURE)) {
            $last = end($found[0]);
            $same[$i] = substr_replace($same[$i], $link, $last[1] + strlen($last[0]), 0);
            return $same;
        }
    }
    return $same;
}

// A look's or palette's display name, for lists; '' for none.
function pg_design_look_label($look)
{
    $look = pg_design_look_key($look);
    if ($look === '') return '';
    $fid = pg_design_theme_file_id($look);
    if ($fid > 0) {
        $files = pg_design_theme_files('look');
        return isset($files[$fid]) ? $files[$fid]['name'] : '';
    }
    $looks = pg_design_looks();
    return $looks[$look]['name'];
}

// The two colours of a palette choice: array(primary, secondary). Bootstrap's
// own for none or a palette whose file has gone.
function pg_design_palette_colors($palette)
{
    $palette = pg_design_palette_key($palette);
    $fid = pg_design_theme_file_id($palette);
    if ($fid > 0) {
        $files = pg_design_theme_files('palette');
        if (isset($files[$fid]['meta']['primary'], $files[$fid]['meta']['secondary'])) {
            return array('primary' => (string)$files[$fid]['meta']['primary'], 'secondary' => (string)$files[$fid]['meta']['secondary']);
        }
    } elseif ($palette !== '') {
        $all = pg_design_palettes();
        return array('primary' => $all[$palette]['primary'], 'secondary' => $all[$palette]['secondary']);
    }
    return pg_design_bootstrap_colors();
}

// What the editor needs to offer every choice without another request.
function pg_design_theme_catalog()
{
    $custom_looks = array();
    foreach (pg_design_theme_files('look') as $f) {
        $custom_looks[] = array('key' => 'file-' . $f['id'], 'name' => $f['name'], 'url' => $f['url'],
                                'base' => isset($f['meta']['base']) ? (string)$f['meta']['base'] : '',
                                'controls' => isset($f['meta']['controls']) && is_array($f['meta']['controls']) ? $f['meta']['controls'] : new stdClass());
    }
    $custom_palettes = array();
    foreach (pg_design_theme_files('palette') as $f) {
        $primary   = isset($f['meta']['primary']) ? (string)$f['meta']['primary'] : '';
        $secondary = isset($f['meta']['secondary']) ? (string)$f['meta']['secondary'] : '';
        $custom_palettes[] = array('key' => 'file-' . $f['id'], 'name' => $f['name'], 'url' => $f['url'],
                                   'primary' => $primary, 'secondary' => $secondary,
                                   'dark' => pg_design_palette_dark_colors($primary, $secondary));
    }
    $catalog = pg_design_theme_builtin_catalog();
    $catalog['customLooks']    = $custom_looks;
    $catalog['customPalettes'] = $custom_palettes;
    return array(
        'ready'          => pg_design_look_ready(),
        'colorModeReady' => pg_design_color_mode_ready(),
        'bridge'         => pg_design_theme_url('bridge.css'),
        'base'           => pg_design_theme_url('base.css'),
        'darkText'       => pg_design_theme_url('dark_text.css'),
    ) + $catalog + array(
        'defaultLook'    => pg_design_default_look(),
        'lookControls'   => pg_design_look_controls(),
    );
}

// The catalogue's built-in part, which reads no database: the looks and
// palettes with their stylesheets, Bootstrap's colours and the theme
// picker's lists; customLooks and customPalettes are empty. The theme
// picker of a screen that offers no look or palette of one's own (the
// Design examples screen) is drawn from it.
function pg_design_theme_builtin_catalog()
{
    $looks = array();
    foreach (pg_design_looks() as $key => $l) {
        $looks[] = array('key' => $key, 'name' => $l['name'], 'family' => $l['family'], 'description' => $l['description'],
                         'preview' => $l['preview'], 'url' => pg_design_theme_url('looks/' . $key . '.css'));
    }
    $palettes = array();
    foreach (pg_design_palettes() as $key => $p) {
        $paper  = isset($p['paper']) ? $p['paper'] : '';
        $accent = isset($p['accent']) ? $p['accent'] : '';
        $palettes[] = array('key' => $key, 'name' => $p['name'], 'tone' => $p['tone'], 'primary' => $p['primary'], 'secondary' => $p['secondary'],
                            'paper' => $paper, 'accent' => $accent,
                            'dark' => pg_design_palette_dark_colors($p['primary'], $p['secondary'], $paper, $accent),
                            'url' => pg_design_theme_url('palettes/' . $key . '.css'));
    }
    return array(
        'looks'          => $looks,
        'palettes'       => $palettes,
        'customLooks'    => array(),
        'customPalettes' => array(),
        'bootstrap'      => pg_design_bootstrap_colors(),
    ) + pg_design_theme_picker_lists();
}

// A key => label list as an ordered list of {key, name}, for a script.
function _pg_design_theme_chips($list)
{
    $out = array();
    foreach ($list as $key => $name) $out[] = array('key' => $key, 'name' => $name);
    return $out;
}

// What the theme picker adds to the catalogue: the family and tone chips in
// order, where the empty keys sit, Bootstrap's dark colours and the ready
// pairs.
function pg_design_theme_picker_lists()
{
    $bs = pg_design_bootstrap_colors();
    return array(
        'families'      => _pg_design_theme_chips(pg_design_look_families()),
        'tones'         => _pg_design_theme_chips(pg_design_palette_tones()),
        'emptyPlaces'   => pg_design_theme_empty_places(),
        'bootstrapDark' => pg_design_palette_dark_colors($bs['primary'], $bs['secondary']),
        'pairs'         => pg_design_theme_pairs(),
    );
}

// The theme picker's words for a PHP host (PGThemePicker.mount()'s texts):
// {n} in showAll is the number of ready themes, {looks} and {palettes} in
// foldCount the numbers of looks and palettes; the script fills them in.
function pg_design_theme_picker_texts()
{
    return array(
        'theme'             => lang('Theme'),
        'light'             => lang('Light'),
        'dark'              => lang('Dark'),
        'madeFor'           => lang('Made for this template'),
        'otherReady'        => lang('Other ready themes'),
        'showAll'           => lang(array('string' => 'Show all {var:1}', 'vars' => array('{n}'))),
        'fold'              => lang('Choose the look and the colours one by one'),
        'foldCount'         => lang(array('string' => '{var:1} looks, {var:2} palettes', 'vars' => array('{looks}', '{palettes}'))),
        'look'              => lang('Look'),
        'lookHint'          => lang('corners, shadows, lines and type'),
        'palette'           => lang('Colour palette'),
        'all'               => lang('All'),
        'yours'             => lang('Yours'),
        'search'            => lang('Search palettes'),
        'noMatch'           => lang('No palette matches'),
        'clearSearch'       => lang('Clear the search'),
        'noLook'            => lang('No theme'),
        'noLookDescription' => lang('Plain Bootstrap, as it comes.'),
        'noPalette'         => lang('Bootstrap'),
        'newLook'           => lang('Make your own look'),
        'newPalette'        => lang('Your own colours'),
        'families'          => lang('Look families'),
        'tones'             => lang('Palette tones'),
    );
}

// ── Colour arithmetic ──────────────────────────────────────────────────────

function _pg_theme_rgb($hex)
{
    $hex = ltrim(trim((string)$hex), '#');
    if (strlen($hex) === 3) $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) return null;
    return array(hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
}

function _pg_theme_hex($rgb)
{
    return sprintf('#%02x%02x%02x', max(0, min(255, (int)round($rgb[0]))), max(0, min(255, (int)round($rgb[1]))), max(0, min(255, (int)round($rgb[2]))));
}

// $weight of $b mixed into $a (Sass mix($b, $a, $weight)).
function _pg_theme_mix($a, $b, $weight)
{
    return array($a[0] + ($b[0] - $a[0]) * $weight, $a[1] + ($b[1] - $a[1]) * $weight, $a[2] + ($b[2] - $a[2]) * $weight);
}

function _pg_theme_tint($c, $w)  { return _pg_theme_mix($c, array(255, 255, 255), $w); }
function _pg_theme_shade($c, $w) { return _pg_theme_mix($c, array(0, 0, 0), $w); }

function _pg_theme_luminance($c)
{
    $l = array();
    foreach ($c as $v) {
        $v = max(0, min(255, $v)) / 255;
        $l[] = ($v <= 0.03928) ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4);
    }
    return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
}

function _pg_theme_contrast($a, $b)
{
    $la = _pg_theme_luminance($a);
    $lb = _pg_theme_luminance($b);
    return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
}

/**
 * Text colour for a label drawn on a user-chosen background: white when it
 * reads at 4.5:1 there, else near-black. An unreadable value gets white, the
 * colour such labels had before.
 *
 * @param string $hex Background colour, #rgb or #rrggbb.
 * @return string
 */
function pg_readable_ink_on($hex)
{
    $rgb = _pg_theme_rgb($hex);

    if ($rgb === null) {
        return '#fff';
    }

    return (_pg_theme_contrast($rgb, array(255, 255, 255)) >= 4.5) ? '#fff' : '#18181b';
}

// $c moved toward white (or black) until it reads at $ratio on $bg. With
// $written the shade is measured as the stylesheet writes it, in whole
// numbers: rounding alone can take a shade just at the ratio below it.
function _pg_theme_readable($c, $bg, $ratio, $toward_white, $written = false)
{
    for ($i = 0; $i <= 20; $i++) {
        $try = $toward_white ? _pg_theme_tint($c, $i * 0.05) : _pg_theme_shade($c, $i * 0.05);
        if ($written) $try = _pg_theme_rgb(_pg_theme_hex($try));
        if (_pg_theme_contrast($try, $bg) >= $ratio) return $try;
    }
    return $toward_white ? array(255, 255, 255) : array(0, 0, 0);
}

function _pg_theme_rgb_list($c)
{
    return (int)round($c[0]) . ', ' . (int)round($c[1]) . ', ' . (int)round($c[2]);
}

// Every variable one colour role needs, light and dark.
function _pg_theme_role($role, $c)
{
    $white   = array(255, 255, 255);
    $ink     = array(17, 24, 39);
    // Bootstrap's dark body, and its dark body-tertiary surface, the lighter
    // of the two dark surfaces a design puts text and buttons on: what reads
    // on it reads on the body too.
    $dark_body = array(33, 37, 41);
    $dark_bg   = array(43, 48, 53);

    // Text on the colour: white wherever it reads at 4.5:1, else whichever
    // of white and ink reads better.
    $on_white = _pg_theme_contrast($c, $white) >= 4.5 || _pg_theme_contrast($c, $white) >= _pg_theme_contrast($c, $ink);
    $on = $on_white ? $white : $ink;
    // Buttons darken under the pointer when their text is white, and lighten
    // when it is dark - as Bootstrap's own .btn-warning does.
    // A near-black colour has nowhere darker to go; it lightens instead.
    $very_dark = _pg_theme_luminance($c) < 0.02;
    $hover  = ($on_white && !$very_dark) ? _pg_theme_shade($c, 0.15) : _pg_theme_tint($c, $very_dark ? 0.12 : 0.15);
    $active = ($on_white && !$very_dark) ? _pg_theme_shade($c, 0.2)  : _pg_theme_tint($c, $very_dark ? 0.18 : 0.2);
    // The dark-mode emphasis text of a near-black colour is worked out from a
    // lifted copy, or it takes many steps to leave the dark background.
    $cd = $very_dark ? _pg_theme_tint($c, 0.3) : $c;

    $fg_light = _pg_theme_readable($c, $white, 4.5, false);
    // A colour under 3:1 on white is too pale to be seen there as a line: the
    // outline of an outline button, the ring of a focused control and the
    // range thumb are drawn in its readable shade on a white page. On the
    // dark body such a colour stands out, and is its own line again.
    $pale = _pg_theme_contrast($c, $white) < 3;
    $line = $pale ? $fg_light : $c;
    // The other way round on the dark surfaces: most palette colours are too
    // dark to be seen there as a line, and an outline button read as loose
    // text. Such a colour draws its lines lifted toward white to 3:1.
    $line_dark = (_pg_theme_contrast($c, $dark_bg) >= 3) ? $c : _pg_theme_readable($c, $dark_bg, 3, true);
    // The subtle background is a fifth of that line in the dark body, so it is
    // lighter than the page: a shade of the colour itself was darker than the
    // body and read as a hole. Its border is two fifths of the same line.
    $subtle_dark = _pg_theme_rgb(_pg_theme_hex(_pg_theme_mix($dark_body, $line_dark, 0.2)));
    $border_dark = _pg_theme_mix($dark_body, $line_dark, 0.4);
    // The colour as text (links, .text-primary) stands on that background and
    // on the tertiary surface: it is lifted for whichever of them is lighter.
    $fg_bg    = (_pg_theme_luminance($subtle_dark) > _pg_theme_luminance($dark_bg)) ? $subtle_dark : $dark_bg;
    $fg_dark  = _pg_theme_readable(_pg_theme_tint($c, 0.3), $fg_bg, 4.5, true, true);
    $emphasis_dark = _pg_theme_readable(_pg_theme_tint($cd, 0.4), $subtle_dark, 4.5, true, true);

    $light = array(
        '--bs-' . $role                     => _pg_theme_hex($c),
        '--bs-' . $role . '-rgb'            => _pg_theme_rgb_list($c),
        '--bs-' . $role . '-text-emphasis'  => _pg_theme_hex(_pg_theme_shade($c, 0.6)),
        '--bs-' . $role . '-bg-subtle'      => _pg_theme_hex(_pg_theme_tint($c, 0.8)),
        '--bs-' . $role . '-border-subtle'  => _pg_theme_hex(_pg_theme_tint($c, 0.6)),
        '--pg-on-' . $role                  => _pg_theme_hex($on),
        '--pg-' . $role . '-fg'             => _pg_theme_hex($fg_light),
        '--pg-' . $role . '-fg-rgb'         => _pg_theme_rgb_list($fg_light),
        '--pg-' . $role . '-hover'          => _pg_theme_hex($hover),
        '--pg-' . $role . '-hover-rgb'      => _pg_theme_rgb_list(_pg_theme_shade($fg_light, 0.2)),
        '--pg-' . $role . '-active'         => _pg_theme_hex($active),
    );
    $dark = array(
        '--bs-' . $role . '-text-emphasis'  => _pg_theme_hex($emphasis_dark),
        '--bs-' . $role . '-bg-subtle'      => _pg_theme_hex($subtle_dark),
        '--bs-' . $role . '-border-subtle'  => _pg_theme_hex($border_dark),
        '--pg-' . $role . '-fg'             => _pg_theme_hex($fg_dark),
        '--pg-' . $role . '-fg-rgb'         => _pg_theme_rgb_list($fg_dark),
        '--pg-' . $role . '-hover-rgb'      => _pg_theme_rgb_list(_pg_theme_tint($fg_dark, 0.2)),
    );
    // The readable shade is made for white. On the colour's own subtle
    // background, a fifth of the colour, it can fall under 4.5:1: such a colour
    // gets the first darker shade that reads there, for bridge.css to draw
    // inside a soft band or an alert only. The hover shade reads on every one.
    $on_subtle = _pg_theme_readable($fg_light, _pg_theme_rgb($light['--bs-' . $role . '-bg-subtle']), 4.5, false, true);
    if (_pg_theme_hex($on_subtle) !== _pg_theme_hex($fg_light)) {
        $light['--pg-' . $role . '-on-subtle-rgb'] = _pg_theme_rgb_list($on_subtle);
    }
    // Written in both blocks whenever either differs from the colour: a light
    // section inside a dark page would otherwise inherit the dark line.
    if ($pale || ($line_dark !== $c)) {
        $light['--pg-' . $role . '-line']     = _pg_theme_hex($line);
        $light['--pg-' . $role . '-line-rgb'] = _pg_theme_rgb_list($line);
        $dark['--pg-' . $role . '-line']      = _pg_theme_hex($line_dark);
        $dark['--pg-' . $role . '-line-rgb']  = _pg_theme_rgb_list($line_dark);
    }
    if ($role === 'primary') {
        $light['--bs-link-color']            = _pg_theme_hex($fg_light);
        $light['--bs-link-color-rgb']        = _pg_theme_rgb_list($fg_light);
        $light['--bs-link-hover-color']      = _pg_theme_hex(_pg_theme_shade($fg_light, 0.2));
        $light['--bs-link-hover-color-rgb']  = _pg_theme_rgb_list(_pg_theme_shade($fg_light, 0.2));
        $light['--bs-focus-ring-color']      = 'rgba(' . _pg_theme_rgb_list($line) . ', 0.25)';
        $light['--pg-primary-focus-border']  = _pg_theme_hex(_pg_theme_tint($line, 0.5));
        // The tick, the dot, the dash and the switch knob of a checked
        // control are white images in Bootstrap, lost on a pale colour:
        // there they are drawn in the text colour of the primary, in both
        // modes, as the control is filled with the colour in both.
        if ($pale) {
            foreach (_pg_theme_control_marks(_pg_theme_hex($on)) as $name => $image) {
                $light['--pg-' . $name . '-mark'] = $image;
            }
        }
        $dark['--bs-link-color']             = _pg_theme_hex($fg_dark);
        $dark['--bs-link-color-rgb']         = _pg_theme_rgb_list($fg_dark);
        $dark['--bs-link-hover-color']       = _pg_theme_hex(_pg_theme_tint($fg_dark, 0.2));
        $dark['--bs-link-hover-color-rgb']   = _pg_theme_rgb_list(_pg_theme_tint($fg_dark, 0.2));
        $dark['--bs-focus-ring-color']       = 'rgba(' . _pg_theme_rgb_list(_pg_theme_tint($c, 0.2)) . ', 0.3)';
        $dark['--pg-primary-focus-border']   = _pg_theme_hex(_pg_theme_tint($c, 0.3));
    }
    return array($light, $dark);
}

// The images Bootstrap draws on a checked control, in $hex (#rrggbb)
// instead of white: the tick, the radio's dot, the dash of an indeterminate
// checkbox and the switch's knob. Bootstrap's own drawings, so a palette
// changes their colour and nothing else.
function _pg_theme_control_marks($hex)
{
    $ink  = '%23' . ltrim($hex, '#');
    $svg  = "url(\"data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox=";
    $path = "%3e%3cpath fill='none' stroke='" . $ink . "' stroke-linecap='round' stroke-linejoin='round' stroke-width='3' d=";
    return array(
        'check'  => $svg . "'0 0 20 20'" . $path . "'m6 10 3 3 6-6'/%3e%3c/svg%3e\")",
        'radio'  => $svg . "'-4 -4 8 8'%3e%3ccircle r='2' fill='" . $ink . "'/%3e%3c/svg%3e\")",
        'dash'   => $svg . "'0 0 20 20'" . $path . "'M6 10h8'/%3e%3c/svg%3e\")",
        'switch' => $svg . "'-4 -4 8 8'%3e%3ccircle r='3' fill='" . $ink . "'/%3e%3c/svg%3e\")",
    );
}

// The variables of a palette's paper: the page and its soft surfaces in the
// light block. Cards, fields and menus keep Bootstrap's white body colour.
// The dark block puts Bootstrap's dark surfaces back, as `:root` matches a
// page that is dark as a whole too: a dark design does not use the paper.
function _pg_theme_paper($c)
{
    $tertiary  = _pg_theme_shade($c, 0.03);
    $secondary = _pg_theme_shade($c, 0.08);
    $light = array(
        '--pg-paper'              => _pg_theme_hex($c),
        '--bs-tertiary-bg'        => _pg_theme_hex($tertiary),
        '--bs-tertiary-bg-rgb'    => _pg_theme_rgb_list($tertiary),
        '--bs-secondary-bg'       => _pg_theme_hex($secondary),
        '--bs-secondary-bg-rgb'   => _pg_theme_rgb_list($secondary),
    );
    $dark = array(
        '--pg-paper'              => 'var(--bs-body-bg)',
        '--bs-tertiary-bg'        => '#2b3035',
        '--bs-tertiary-bg-rgb'    => '43, 48, 53',
        '--bs-secondary-bg'       => '#343a40',
        '--bs-secondary-bg-rgb'   => '52, 58, 64',
    );
    return array($light, $dark);
}

// The variables of a palette's accent, for small parts only (a badge, a
// mark, a highlight); never a button's or a link's colour. Its text is dark
// or white, whichever reads better on it; the highlight of <mark> is written
// in both blocks so a dark section shows the same accent as its page.
function _pg_theme_accent($c)
{
    $ink = array(28, 29, 34);
    $on  = (_pg_theme_contrast($c, $ink) > _pg_theme_contrast($c, array(255, 255, 255))) ? $ink : array(255, 255, 255);
    $light = array(
        '--pg-accent'             => _pg_theme_hex($c),
        '--pg-accent-rgb'         => _pg_theme_rgb_list($c),
        '--pg-on-accent'          => _pg_theme_hex($on),
        '--bs-highlight-bg'       => _pg_theme_hex($c),
        '--bs-highlight-color'    => _pg_theme_hex($on),
    );
    $dark = array(
        '--bs-highlight-bg'       => _pg_theme_hex($c),
        '--bs-highlight-color'    => _pg_theme_hex($on),
    );
    return array($light, $dark);
}

// The stylesheet of a palette. False for a colour that is not #rgb/#rrggbb.
// $paper and $accent are optional ('' for none); without them the stylesheet
// is the two-colour one, byte for byte.
function pg_design_palette_css($primary, $secondary, $title = '', $paper = '', $accent = '')
{
    $p = _pg_theme_rgb($primary);
    $s = _pg_theme_rgb($secondary);
    if (!$p || !$s) return false;
    $pa = ((string)$paper !== '') ? _pg_theme_rgb($paper) : null;
    $ac = ((string)$accent !== '') ? _pg_theme_rgb($accent) : null;
    if (((string)$paper !== '' && !$pa) || ((string)$accent !== '' && !$ac)) return false;
    list($pl, $pd) = _pg_theme_role('primary', $p);
    list($sl, $sd) = _pg_theme_role('secondary', $s);
    $light = array_merge($pl, $sl);
    $dark  = array_merge($pd, $sd);
    $from  = array(_pg_theme_hex($p), _pg_theme_hex($s));
    if ($pa) {
        list($xl, $xd) = _pg_theme_paper($pa);
        $light  = array_merge($light, $xl);
        $dark   = array_merge($dark, $xd);
        $from[] = 'paper ' . _pg_theme_hex($pa);
    }
    if ($ac) {
        list($xl, $xd) = _pg_theme_accent($ac);
        $light  = array_merge($light, $xl);
        $dark   = array_merge($dark, $xd);
        $from[] = 'accent ' . _pg_theme_hex($ac);
    }
    $last = array_pop($from);
    $block = function ($selector, $vars) {
        $css = $selector . " {\n";
        foreach ($vars as $k => $v) $css .= '    ' . $k . ': ' . $v . ";\n";
        return $css . "}\n";
    };
    return "/* Pinegrap colour palette" . ($title !== '' ? ': ' . pg_design_theme_comment_text($title) : '') . ". Generated from "
        . implode(', ', $from) . ' and ' . $last . ". */\n"
        . $block(":root,\n[data-bs-theme=light]", $light)
        . "\n"
        . $block('[data-bs-theme=dark]', $dark);
}

// ── Custom looks ───────────────────────────────────────────────────────────

// The controls the look builder offers and the tokens each choice writes.
// The builder sends choices, never CSS: whatever arrives is looked up here.
function pg_design_look_controls()
{
    $sans    = 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", "Noto Sans", Arial, sans-serif';
    return array(
        'font_body' => array(
            'label'   => lang('Text font'),
            'options' => array(
                'system'   => array('label' => lang('System sans-serif'), 'value' => $sans),
                'modern'   => array('label' => lang('Modern sans-serif'), 'value' => '"Inter", "Segoe UI Variable Text", ' . $sans),
                'humanist' => array('label' => lang('Humanist'),          'value' => '"Avenir Next", Avenir, "Segoe UI", ' . $sans),
                'rounded-4'  => array('label' => lang('Rounded'),           'value' => '"Nunito", "Quicksand", ui-rounded, "SF Pro Rounded", ' . $sans),
                'serif'    => array('label' => lang('Serif'),             'value' => '"Iowan Old Style", "Palatino Linotype", Palatino, Georgia, "Times New Roman", serif'),
                'mono'     => array('label' => lang('Monospace'),         'value' => 'ui-monospace, SFMono-Regular, Menlo, Consolas, "Liberation Mono", monospace'),
            ),
        ),
        'font_heading' => array(
            'label'   => lang('Heading font'),
            'options' => array(
                'body'     => array('label' => lang('Same as the text'),  'value' => 'var(--pg-font-body)'),
                'modern'   => array('label' => lang('Modern sans-serif'), 'value' => '"Inter", "Segoe UI Variable Text", ' . $sans),
                'grotesk'  => array('label' => lang('Grotesque'),         'value' => '"Space Grotesk", "Archivo", "Helvetica Neue", Helvetica, Arial, sans-serif'),
                'rounded-4'  => array('label' => lang('Rounded'),           'value' => '"Nunito", "Quicksand", ui-rounded, "SF Pro Rounded", ' . $sans),
                'serif'    => array('label' => lang('Serif'),             'value' => '"Iowan Old Style", "Palatino Linotype", Palatino, Georgia, "Times New Roman", serif'),
                'mono'     => array('label' => lang('Monospace'),         'value' => 'ui-monospace, SFMono-Regular, Menlo, Consolas, monospace'),
            ),
        ),
        'heading_weight' => array(
            'label'   => lang('Heading weight'),
            'options' => array(
                '400' => array('label' => lang('Regular'),    'value' => '400'),
                '500' => array('label' => lang('Medium'),     'value' => '500'),
                '600' => array('label' => lang('Semibold'),   'value' => '600'),
                '700' => array('label' => lang('Bold'),       'value' => '700'),
                '800' => array('label' => lang('Extra bold'), 'value' => '800'),
                '900' => array('label' => lang('Black'),      'value' => '900'),
            ),
        ),
        'radius' => array(
            'label'   => lang('Corners'),
            'options' => array(
                'square'  => array('label' => lang('Square'),       'value' => array(0, 0, 0, 0)),
                'subtle'  => array('label' => lang('Subtle'),       'value' => array(0.125, 0.25, 0.375, 0.5)),
                'normal'  => array('label' => lang('Normal'),       'value' => array(0.25, 0.375, 0.5, 1)),
                'rounded-4' => array('label' => lang('Rounded'),      'value' => array(0.5, 0.75, 1, 1.5)),
                'round'   => array('label' => lang('Very rounded'), 'value' => array(0.75, 1, 1.5, 2)),
            ),
        ),
        'button_shape' => array(
            'label'   => lang('Buttons'),
            'options' => array(
                'corners' => array('label' => lang('Follow the corners'), 'value' => ''),
                'square'  => array('label' => lang('Square'),             'value' => '0'),
                'pill'    => array('label' => lang('Pill'),               'value' => '50rem'),
            ),
        ),
        'button_case' => array(
            'label'   => lang('Button text'),
            'options' => array(
                'normal' => array('label' => lang('As written'), 'value' => 'none'),
                'upper'  => array('label' => lang('Capitals'),   'value' => 'uppercase'),
            ),
        ),
        'shadow' => array(
            'label'   => lang('Shadows'),
            'options' => array(
                'none'   => array('label' => lang('None'),       'value' => 'none'),
                'soft'   => array('label' => lang('Soft'),       'value' => 'soft'),
                'crisp'  => array('label' => lang('Crisp'),      'value' => 'crisp'),
                'deep'   => array('label' => lang('Deep'),       'value' => 'deep'),
                'glow'   => array('label' => lang('Coloured'),   'value' => 'glow'),
                'hard'   => array('label' => lang('Hard offset'), 'value' => 'hard'),
            ),
        ),
        'border' => array(
            'label'   => (lang(array('string' => 'Lines (drawn)', 'if_known' => true)) ?? lang('Lines')),
            'options' => array(
                '0' => array('label' => lang('No card outline'), 'value' => '0'),
                '1' => array('label' => lang('Thin'),            'value' => '1'),
                '2' => array('label' => lang('Thick'),           'value' => '2'),
            ),
        ),
        'density' => array(
            'label'   => lang('Spacing'),
            'options' => array(
                'compact'     => array('label' => lang('Compact'),     'value' => 0.8),
                'normal'      => array('label' => lang('Normal'),      'value' => 1),
                'comfortable' => array('label' => lang('Comfortable'), 'value' => 1.25),
            ),
        ),
    );
}

// The --pg-* tokens of a built-in look, read out of its stylesheet.
function pg_design_look_tokens($key)
{
    $looks = pg_design_looks();
    if (!isset($looks[$key])) return array();
    $css = @file_get_contents(pg_design_theme_dir() . '/looks/' . $key . '.css');
    $out = array();
    if ($css && preg_match_all('/(--pg-[a-z0-9-]+)\s*:\s*([^;]+);/i', $css, $m, PREG_SET_ORDER)) {
        foreach ($m as $hit) $out[strtolower($hit[1])] = trim($hit[2]);
    }
    return $out;
}

// The [data-bs-theme=dark] and [data-bs-theme=light] blocks of a built-in
// look, in that order, as CSS; '' for a look without them.
function _pg_design_look_mode_css($key)
{
    $css = (string)@file_get_contents(pg_design_theme_dir() . '/looks/' . $key . '.css');
    $out = '';
    foreach (array('dark', 'light') as $mode) {
        if (preg_match('/^\[data-bs-theme=' . $mode . '\] \{[^{}<>]*\}/m', $css, $m)) $out .= "\n" . $m[0] . "\n";
    }
    return $out;
}

// The shadow presets of the look builder: for each, the small, normal and
// large shadow, the card's shadow at rest and under the pointer, the card's
// lift, and the button's shadow at rest and under the pointer.
function _pg_design_look_shadows()
{
    return array(
        'none'  => array('none', '0 6px 18px rgba(0, 0, 0, 0.08)', '0 16px 40px rgba(0, 0, 0, 0.12)', 'none', 'none', 'none', 'none', 'none'),
        'soft'  => array('0 1px 2px rgba(16, 24, 40, 0.05), 0 1px 3px rgba(16, 24, 40, 0.07)', '0 4px 10px -2px rgba(16, 24, 40, 0.08), 0 2px 4px -2px rgba(16, 24, 40, 0.05)', '0 20px 36px -10px rgba(16, 24, 40, 0.16), 0 8px 14px -6px rgba(16, 24, 40, 0.06)', 'var(--pg-shadow-sm)', 'var(--pg-shadow-lg)', 'translateY(-3px)', '0 1px 2px rgba(16, 24, 40, 0.08)', '0 6px 14px -4px rgba(16, 24, 40, 0.2)'),
        'crisp' => array('0 1px 2px rgba(0, 0, 0, 0.06)', '0 3px 8px rgba(0, 0, 0, 0.1)', '0 10px 26px rgba(0, 0, 0, 0.14)', '0 1px 2px rgba(0, 0, 0, 0.05)', 'var(--pg-shadow)', 'none', 'none', 'none'),
        'deep'  => array('0 2px 6px rgba(0, 0, 0, 0.1)', '0 12px 28px -8px rgba(0, 0, 0, 0.25)', '0 30px 60px -18px rgba(0, 0, 0, 0.35)', 'var(--pg-shadow)', 'var(--pg-shadow-lg)', 'translateY(-4px)', '0 4px 10px -4px rgba(0, 0, 0, 0.3)', '0 10px 20px -6px rgba(0, 0, 0, 0.35)'),
        'glow'  => array('0 2px 8px -2px color-mix(in srgb, var(--pg-primary) 18%, transparent)', '0 10px 26px -10px color-mix(in srgb, var(--pg-primary) 30%, transparent)', '0 24px 48px -16px color-mix(in srgb, var(--pg-primary) 38%, transparent)', '0 8px 24px -10px color-mix(in srgb, var(--pg-primary) 28%, transparent)', '0 20px 40px -14px color-mix(in srgb, var(--pg-primary) 40%, transparent)', 'translateY(-5px)', '0 4px 12px -6px color-mix(in srgb, var(--pg-primary) 50%, transparent)', '0 10px 20px -8px color-mix(in srgb, var(--pg-primary) 55%, transparent)'),
        'hard'  => array('3px 3px 0 0 var(--bs-emphasis-color)', '5px 5px 0 0 var(--bs-emphasis-color)', '8px 8px 0 0 var(--bs-emphasis-color)', '5px 5px 0 0 var(--bs-emphasis-color)', '8px 8px 0 0 var(--bs-emphasis-color)', 'translate(-3px, -3px)', '3px 3px 0 0 var(--bs-emphasis-color)', '5px 5px 0 0 var(--bs-emphasis-color)'),
    );
}

// The stylesheet of a custom look: the base look's tokens with the builder's
// choices laid over them. False when the base is not a built-in look.
function pg_design_custom_look_css($base, $controls, $name)
{
    $looks = pg_design_looks();
    if (!isset($looks[$base])) return false;
    $defs  = pg_design_look_controls();
    $pick  = array();
    foreach ($defs as $ctl => $def) {
        $v = isset($controls[$ctl]) ? (string)$controls[$ctl] : '';
        if ($v !== '' && isset($def['options'][$v])) $pick[$ctl] = $v;
    }
    $t = pg_design_look_tokens($base);

    if (isset($pick['font_body']))      $t['--pg-font-body'] = $defs['font_body']['options'][$pick['font_body']]['value'];
    if (isset($pick['font_heading']))   $t['--pg-font-heading'] = $defs['font_heading']['options'][$pick['font_heading']]['value'];
    if (isset($pick['heading_weight'])) {
        $w = $defs['heading_weight']['options'][$pick['heading_weight']]['value'];
        $t['--pg-heading-weight'] = $w;
        $t['--pg-display-weight'] = $w;
    }
    if (isset($pick['radius'])) {
        list($sm, $md, $lg, $xl) = $defs['radius']['options'][$pick['radius']]['value'];
        $t['--pg-radius-sm']     = $sm . 'rem';
        $t['--pg-radius']        = $md . 'rem';
        $t['--pg-radius-lg']     = $lg . 'rem';
        $t['--pg-radius-xl']     = $xl . 'rem';
        $t['--pg-radius-xxl']    = ($xl * 1.5) . 'rem';
        $t['--pg-radius-input']  = $md . 'rem';
        $t['--pg-radius-card']   = $lg . 'rem';
        $t['--pg-radius-badge']  = $sm . 'rem';
        $t['--pg-radius-menu']   = $md . 'rem';
        $t['--pg-radius-modal']  = $xl . 'rem';
        $t['--pg-radius-btn']    = $md . 'rem';
        $t['--pg-radius-btn-sm'] = $sm . 'rem';
        $t['--pg-radius-btn-lg'] = $lg . 'rem';
        $t['--pg-radius-check']  = $md > 0 ? '0.3em' : '0';
    }
    if (isset($pick['button_shape']) && $pick['button_shape'] !== 'corners') {
        $r = $defs['button_shape']['options'][$pick['button_shape']]['value'];
        $t['--pg-radius-btn'] = $t['--pg-radius-btn-sm'] = $t['--pg-radius-btn-lg'] = $r;
        if ($pick['button_shape'] === 'pill') $t['--pg-radius-badge'] = '50rem';
    }
    if (isset($pick['button_case'])) {
        $upper = ($pick['button_case'] === 'upper');
        $t['--pg-btn-transform'] = $upper ? 'uppercase' : 'none';
        $t['--pg-btn-tracking']  = $upper ? '0.08em' : 'normal';
        $t['--pg-btn-font-size'] = $upper ? '0.8125rem' : '1rem';
    }
    if (isset($pick['border'])) {
        $b = (int)$defs['border']['options'][$pick['border']]['value'];
        $t['--pg-border-width']      = max(1, $b) . 'px';
        $t['--pg-card-border-width'] = $b . 'px';
        // A look without a card border may leave its line colours transparent:
        // a line chosen here takes the colour base.css gives a card's line,
        // and a hovered card and a menu take the card's.
        foreach (array('--pg-card-border-color' => 'var(--bs-border-color-translucent)', '--pg-card-hover-border-color' => 'var(--pg-card-border-color)', '--pg-menu-border-color' => 'var(--pg-card-border-color)') as $line => $colour) {
            if ($b > 0 && isset($t[$line]) && $t[$line] === 'transparent') $t[$line] = $colour;
        }
    }
    if (isset($pick['shadow'])) {
        $shadows = _pg_design_look_shadows();
        list($s_sm, $s_md, $s_lg, $card, $card_h, $card_t, $btn, $btn_h) = $shadows[$pick['shadow']];
        $t['--pg-shadow-sm']          = $s_sm;
        $t['--pg-shadow']             = $s_md;
        $t['--pg-shadow-lg']          = $s_lg;
        $t['--pg-card-shadow']        = $card;
        $t['--pg-card-shadow-hover']  = $card_h;
        $t['--pg-card-hover-transform'] = $card_t;
        $t['--pg-btn-shadow']         = $btn;
        $t['--pg-btn-shadow-hover']   = $btn_h;
        $t['--pg-btn-shadow-active']  = ($pick['shadow'] === 'hard') ? '0 0 0 0 var(--bs-emphasis-color)' : $btn;
        $t['--pg-btn-hover-transform']  = ($pick['shadow'] === 'hard') ? 'translate(-2px, -2px)' : (($pick['shadow'] === 'none' || $pick['shadow'] === 'crisp') ? 'none' : 'translateY(-1px)');
        $t['--pg-btn-active-transform'] = ($pick['shadow'] === 'hard') ? 'translate(3px, 3px)' : 'none';
        $t['--pg-menu-shadow']        = ($pick['shadow'] === 'hard') ? 'var(--pg-shadow)' : 'var(--pg-shadow-lg)';
    }
    if (isset($pick['density'])) {
        $k = (float)$defs['density']['options'][$pick['density']]['value'];
        $t['--pg-btn-py']   = round(0.5 * $k, 4) . 'rem';
        $t['--pg-btn-px']   = round(1.05 * $k, 4) . 'rem';
        $t['--pg-input-py'] = round(0.5 * $k, 4) . 'rem';
        $t['--pg-input-px'] = round(0.8 * $k, 4) . 'rem';
        $t['--pg-card-py']  = round(1.25 * $k, 4) . 'rem';
        $t['--pg-card-px']  = round(1.25 * $k, 4) . 'rem';
    }

    $name = trim((string)$name);
    $css  = pg_design_theme_header(array('kind' => 'look', 'name' => $name, 'base' => $base, 'controls' => (object)$pick)) . "\n"
          . '/* Pinegrap look "' . pg_design_theme_comment_text($name) . '", made in the visual editor from ' . $looks[$base]['name'] . ". */\n"
          . ":root,\n[data-bs-theme] {\n";
    foreach ($t as $k => $v) {
        // Every value comes from a look file or the table above; the check
        // keeps a hand-edited base file from carrying a rule break-out along.
        if (strpbrk($v, '{};<>') !== false) continue;
        $css .= '    ' . $k . ': ' . $v . ";\n";
    }
    $css .= "}\n";
    // A look without a card border draws the card's edge on a dark page in a
    // block of its own, and gives a light section its shadows back in the
    // next. Both hold the look's shadows: with a line or a shadow chosen in
    // the builder they would override that choice.
    if (!isset($pick['border']) && !isset($pick['shadow'])) $css .= _pg_design_look_mode_css($base);
    return $css;
}

// Writes a custom look or palette to the file manager as a design CSS file.
// Returns array(id, name, file, url) or a string error message.
function pg_design_theme_save_file($kind, $name, $css, $user_id)
{
    $name = trim((string)$name);
    if ($name === '' || mb_strlen($name) > 60) return lang('Please enter a name of up to 60 characters.');
    $slug = prepare_file_name(($kind === 'look' ? 'look-' : 'palette-') . $name);
    $slug = preg_replace('/\.css$/i', '', $slug);
    if ($slug === '' || $slug === 'look-' || $slug === 'palette-') return lang('Please enter a valid theme name.');
    $file_name = $slug . '.css';
    for ($i = 2; check_name_availability(array('name' => $file_name)) == false && $i < 100; $i++) {
        $file_name = $slug . '-' . $i . '.css';
    }
    if (check_name_availability(array('name' => $file_name)) == false) {
        return lang(array('string' => 'The Theme ({var:1}) already exists.', 'vars' => $file_name));
    }
    // Asked before the file is written: a query that fails ends the request
    // and would leave the file behind.
    $folder_id = (int)db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");
    if (!pg_file_write_whole(FILE_DIRECTORY_PATH . '/' . $file_name, $css)) {
        return lang(array('string' => '{var:1} could not be written to disk.', 'vars' => $file_name));
    }
    $id = pg_file_record_new(FILE_DIRECTORY_PATH . '/' . $file_name, $file_name, 'css', array(
        'folder'      => $folder_id,
        'description' => '',
        'size'        => strlen($css),
        'user'        => (int)$user_id,
        'design'      => '1',
        'theme'       => '0'));
    if (!$id) return lang('The theme could not be saved.');
    return array('id' => $id, 'name' => $name, 'file' => $file_name,
                 'url' => (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . $file_name . '?v=' . time());
}

// ── A design's variables file ──────────────────────────────────────────
//
// The variables of a design (includes/fn/design_variables.php) are one
// design CSS file per design, found by its name, so no column points at it:
// a design that never saved its variables has no file and loads nothing.

// The file name of a design's variables, '' for no design.
function pg_design_variables_file_name($style_id)
{
    $style_id = (int)$style_id;
    return $style_id > 0 ? 'design-variables-' . $style_id . '.css' : '';
}

// Whether a file name is the variables file of a design (any design): such
// a file is found by its name only, so no text ever names it.
function pg_design_variables_file_is($name)
{
    return (bool)preg_match('~^design-variables-[1-9][0-9]*\.css$~i', (string)$name);
}

// Whether the start of a file is a variables head: another file uploaded
// under the same name is never loaded as variables.
function pg_design_variables_head_ok($head)
{
    return strncmp((string)$head, '/*! pg-theme {"kind":"variables"', 32) === 0;
}

// The site address of a design's variables stylesheet, '' when the design
// has none. A stat and 32 bytes per request, kept for the request.
function pg_design_variables_url($style_id)
{
    static $seen = array();
    $name = pg_design_variables_file_name($style_id);
    if ($name === '' || !defined('FILE_DIRECTORY_PATH')) return '';
    if (isset($seen[$name])) return $seen[$name];
    $path = FILE_DIRECTORY_PATH . '/' . $name;
    $url = '';
    if (is_file($path)) {
        $fh = @fopen($path, 'rb');
        $head = $fh ? (string)fread($fh, 32) : '';
        if ($fh) fclose($fh);
        if (pg_design_variables_head_ok($head)) {
            $url = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . $name . '?v=' . (int)@filemtime($path);
        }
    }
    return $seen[$name] = $url;
}

// The stored variables model of a design, as written (not yet normalized
// to a look and palette), or null when it has none.
function pg_design_variables_stored($style_id)
{
    $name = pg_design_variables_file_name($style_id);
    if ($name === '' || !defined('FILE_DIRECTORY_PATH')) return null;
    $path = FILE_DIRECTORY_PATH . '/' . $name;
    if (!is_file($path)) return null;
    $fh = @fopen($path, 'rb');
    if (!$fh) return null;
    // The head is at most 8192 bytes (PG_DESIGN_VARIABLES_HEAD_MAX).
    $head = (string)fread($fh, 8256);
    fclose($fh);
    if (!pg_design_variables_head_ok($head) || !preg_match('~^/\*! pg-theme (\{.*?\}) \*/~s', $head, $m)) return null;
    $meta = json_decode($m[1], true);
    return is_array($meta) ? $meta : null;
}

// Writes a design's variables file for its look and palette and keeps its
// file manager row. A page-only model (pg_design_variables_page_only())
// sets the page transition on the stored model. $model null rewrites the stored model on the current
// choice (a changed palette carries the untouched colours along) and
// writes nothing when there is none. Returns true or an error message.
function pg_design_variables_save($style_id, $model, $look, $palette, $user_id)
{
    $name = pg_design_variables_file_name($style_id);
    if ($name === '') return lang('The design could not be saved. Please try again.');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_variables.php');
    if (pg_design_variables_page_only($model)) {
        // The page transition alone (Settings, Theme, "Page transition"
        // while the Variables tab never ran): the stored values stay.
        $model = pg_design_variables_with_page(pg_design_variables_stored($style_id), $model);
        if ($model === null) return true;
    }
    if ($model === null) {
        $model = pg_design_variables_stored($style_id);
        if ($model === null) return true;
    }
    $state = pg_design_variables_state($model, $look, $palette);
    $css = $state['css'];
    $path = FILE_DIRECTORY_PATH . '/' . $name;
    $row = db_item("SELECT id FROM files WHERE name = '" . e($name) . "' LIMIT 1");
    if (is_file($path)) {
        $fh = @fopen($path, 'rb');
        $head = $fh ? (string)fread($fh, 32) : '';
        if ($fh) fclose($fh);
        if (!pg_design_variables_head_ok($head)) {
            return lang(array('string' => 'The variables were not saved: the file manager holds another file named {var:1}.', 'vars' => $name));
        }
        if ((string)file_get_contents($path) === $css && $row) return true;
    }
    // A design file like any other: its trail line carries the content's
    // digest, so a change of the same size is still a change.
    $audit_before = $row ? pg_audit_fetch_file((int)$row['id'], $path) : array();
    if (!pg_file_write_whole($path, $css)) {
        return lang(array('string' => '{var:1} could not be written to disk.', 'vars' => $name));
    }
    if ($row) {
        db("UPDATE files SET size = '" . (int)strlen($css) . "', user = '" . (int)$user_id . "', timestamp = UNIX_TIMESTAMP() WHERE id = '" . (int)$row['id'] . "'");
        pg_audit_record_file((int)$row['id'], $audit_before, $path);
    } else {
        $folder_id = (int)db_value("SELECT folder_id FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");
        db("INSERT INTO files (name, folder, description, type, size, user, design, theme, timestamp)
            VALUES ('" . e($name) . "', '$folder_id', '', 'css', '" . (int)strlen($css) . "', '" . (int)$user_id . "', '1', '0', UNIX_TIMESTAMP())");
        $file_id = (int)mysqli_insert_id(db::$con);
        if ($file_id > 0) pg_audit_record('create', 'files', $file_id);
    }
    return true;
}

// ── Look drawings ──────────────────────────────────────────────────────────

// The `preview` row of "Plain Bootstrap" (no look): what a look's small
// drawing (_sdLookDrawing() in style_designer.src.js) and the theme picker's
// small page draw when there is none.
function pg_design_plain_look_preview()
{
    return array('radius' => 6, 'btn_radius' => 6, 'shadow' => 'none', 'border' => 1, 'heading' => 'sans', 'weight' => 500, 'caps' => false);
}

// ── Thumbnails ─────────────────────────────────────────────────────────────

// The CSS variables a design thumbnail is drawn with: the palette's colours
// and the look's corners, outline and shadow. The template dialog repeats
// this in JavaScript to redraw the thumbnails as the choice changes.
function pg_design_thumb_vars($look, $palette)
{
    $look = pg_design_look_key($look);
    $pv = array('radius' => 6, 'btn_radius' => 6, 'shadow' => 'none', 'border' => 1);
    $looks = pg_design_looks();
    $fid = pg_design_theme_file_id($look);
    if ($fid > 0) {
        $files = pg_design_theme_files('look');
        $base = isset($files[$fid]['meta']['base']) ? (string)$files[$fid]['meta']['base'] : '';
        if (isset($looks[$base])) $pv = $looks[$base]['preview'];
    } elseif ($look !== '') {
        $pv = $looks[$look]['preview'];
    }
    $c = pg_design_palette_colors($palette);
    $p = _pg_theme_rgb($c['primary']);
    $shadows = array(
        'none'  => 'none',
        'soft'  => 'drop-shadow(0 2px 3px rgba(16, 24, 40, 0.16))',
        'crisp' => 'drop-shadow(0 1px 1px rgba(0, 0, 0, 0.18))',
        'glow'  => 'drop-shadow(0 3px 4px rgba(' . ($p ? _pg_theme_rgb_list($p) : '13, 110, 253') . ', 0.35))',
        'hard'  => 'drop-shadow(2px 2px 0 #111827)',
        'deep'  => 'drop-shadow(0 4px 6px rgba(0, 0, 0, 0.28))',
    );
    $r  = min((float)$pv['radius'], 14) * 0.5;
    $br = ((float)$pv['btn_radius'] >= 50) ? 5.5 : min((float)$pv['btn_radius'], 14) * 0.5;
    $bw = (int)$pv['border'];
    return '--tp:' . $c['primary'] . ';--ts:' . $c['secondary'] . ';--tr:' . $r . 'px;--tbr:' . $br . 'px;'
         . '--tsh:' . (isset($shadows[$pv['shadow']]) ? $shadows[$pv['shadow']] : 'none') . ';'
         . '--tbw:' . ($bw * 0.75) . 'px;--tbc:' . ($pv['shadow'] === 'hard' ? '#111827' : '#e5e7eb');
}

// A small drawing of a design's home page in its look and colours: the
// picture a template is known by, in the template dialog and on the list of
// designs. Inline SVG, coloured through CSS variables (pg_design_thumb_vars()).
// $kind is the template's 'thumb': a drawing of its own when a function
// _pg_design_thumb_<kind>() exists (dashes in the kind become underscores:
// 'store' draws a shop front with _pg_design_thumb_store()), the starter
// site's home page for anything else. Such a function returns the inside of
// a 320x200 <svg>, drawn with the same variables. The kind comes from a
// template file, so it is checked before it names a function.
function pg_design_thumb_svg($look, $palette, $class = '', $label = '', $kind = '')
{
    $vars = pg_design_thumb_vars($look, $palette);
    $a11y = ($label !== '') ? ' role="img" aria-label="' . h($label) . '"' : ' aria-hidden="true" focusable="false"';
    $draw = (is_string($kind) && preg_match('/^[a-z0-9-]+$/', $kind)) ? '_pg_design_thumb_' . str_replace('-', '_', $kind) : '';
    if ($draw !== '' && function_exists($draw)) {
        return '<svg class="' . h(trim('pg-design-thumb ' . $class)) . '" viewBox="0 0 320 200" xmlns="http://www.w3.org/2000/svg" style="' . h($vars) . '"' . $a11y . '>'
            . $draw() . '</svg>';
    }
    $card = function ($x, $y) {
        return '<g style="filter:var(--tsh)">'
             . '<rect x="' . $x . '" y="' . $y . '" width="84" height="36" rx="3" style="rx:var(--tr);fill:#fff;stroke:var(--tbc);stroke-width:var(--tbw)"/>'
             . '</g>'
             . '<rect x="' . ($x + 7) . '" y="' . ($y + 7) . '" width="11" height="11" rx="3" style="rx:var(--tr);fill:var(--tp);opacity:.18"/>'
             . '<rect x="' . ($x + 9.5) . '" y="' . ($y + 9.5) . '" width="6" height="6" rx="1.5" style="fill:var(--tp)"/>'
             . '<rect x="' . ($x + 7) . '" y="' . ($y + 22) . '" width="48" height="4" rx="2" fill="#1f2937"/>'
             . '<rect x="' . ($x + 7) . '" y="' . ($y + 29) . '" width="64" height="3" rx="1.5" fill="#cbd5e1"/>';
    };
    return '<svg class="' . h(trim('pg-design-thumb ' . $class)) . '" viewBox="0 0 320 200" xmlns="http://www.w3.org/2000/svg" style="' . h($vars) . '"' . $a11y . '>'
        // page and navigation
        . '<rect width="320" height="200" fill="#fff"/>'
        . '<rect width="320" height="20" fill="#fff"/><rect y="19.5" width="320" height="0.75" fill="#e5e7eb"/>'
        . '<circle cx="14" cy="10" r="4" style="fill:var(--tp)"/><rect x="22" y="7" width="30" height="6" rx="2" fill="#111827"/>'
        . '<rect x="150" y="8.5" width="18" height="3" rx="1.5" fill="#94a3b8"/><rect x="174" y="8.5" width="18" height="3" rx="1.5" fill="#94a3b8"/>'
        . '<rect x="198" y="8.5" width="18" height="3" rx="1.5" fill="#94a3b8"/><rect x="222" y="8.5" width="18" height="3" rx="1.5" fill="#94a3b8"/>'
        . '<rect x="262" y="4.5" width="46" height="11" rx="3" style="rx:var(--tbr);fill:var(--tp)"/>'
        // hero: words, two buttons, a picture
        . '<rect y="20" width="320" height="74" style="fill:var(--tp);opacity:.07"/>'
        . '<rect x="18" y="31" width="34" height="6" rx="3" style="fill:var(--tp);opacity:.25"/>'
        . '<rect x="18" y="42" width="128" height="9" rx="2" fill="#111827"/><rect x="18" y="54" width="96" height="9" rx="2" fill="#111827"/>'
        . '<rect x="18" y="67" width="130" height="3.5" rx="1.75" fill="#94a3b8"/><rect x="18" y="73" width="108" height="3.5" rx="1.75" fill="#94a3b8"/>'
        . '<rect x="18" y="80" width="44" height="10" rx="3" style="rx:var(--tbr);fill:var(--tp)"/>'
        . '<rect x="67" y="80" width="42" height="10" rx="3" style="rx:var(--tbr);fill:#fff;stroke:var(--ts);stroke-width:1"/>'
        . '<g style="filter:var(--tsh)"><rect x="176" y="29" width="126" height="58" rx="4" style="rx:var(--tr);fill:var(--ts)"/></g>'
        . '<rect x="176" y="29" width="126" height="58" rx="4" style="rx:var(--tr);fill:var(--tp);opacity:.55"/>'
        . '<path d="M188 80 L214 56 L232 72 L246 62 L290 80 Z" fill="#fff" opacity=".55"/><circle cx="276" cy="44" r="6" fill="#fff" opacity=".7"/>'
        // three feature cards
        . '<rect x="128" y="102" width="64" height="5" rx="2" fill="#111827"/>'
        . $card(18, 113) . $card(118, 113) . $card(218, 113)
        // numbers band in the second colour
        . '<rect y="158" width="320" height="22" style="fill:var(--ts)"/>'
        . '<rect x="34" y="164" width="30" height="6" rx="1.5" fill="#fff"/><rect x="34" y="173" width="40" height="2.5" rx="1.25" fill="#fff" opacity=".6"/>'
        . '<rect x="112" y="164" width="30" height="6" rx="1.5" fill="#fff"/><rect x="112" y="173" width="40" height="2.5" rx="1.25" fill="#fff" opacity=".6"/>'
        . '<rect x="190" y="164" width="30" height="6" rx="1.5" fill="#fff"/><rect x="190" y="173" width="40" height="2.5" rx="1.25" fill="#fff" opacity=".6"/>'
        . '<rect x="268" y="164" width="30" height="6" rx="1.5" fill="#fff"/><rect x="268" y="173" width="30" height="2.5" rx="1.25" fill="#fff" opacity=".6"/>'
        // footer
        . '<rect y="180" width="320" height="20" fill="#f8fafc"/><rect y="180" width="320" height="0.75" fill="#e5e7eb"/>'
        . '<rect x="18" y="188.5" width="50" height="3" rx="1.5" fill="#94a3b8"/><rect x="220" y="188.5" width="82" height="3" rx="1.5" fill="#94a3b8"/>'
        . '</svg>';
}

// The shop front: a header with search and cart, the category links, an
// offer band, four products with their prices and cart buttons, the
// footer with the payment marks. Same variables as the home page drawing.
function _pg_design_thumb_store()
{
    $products = array(
        // a shirt
        '<path d="M%1$s %2$s l5 -2.5 q3 3 6 0 l5 2.5 l3.5 5.5 l-4.5 2.2 v13.3 h-14 v-13.3 l-4.5 -2.2 z" style="fill:var(--tp);opacity:.6"/>',
        // a bag
        '<rect x="%3$s" y="%4$s" width="18" height="15" rx="2" style="fill:var(--ts);opacity:.75"/><path d="M%5$s %4$s v-3 a4 4 0 0 1 8 0 v3" fill="none" style="stroke:var(--ts)" stroke-width="1.4"/>',
        // a watch
        '<rect x="%6$s" y="%7$s" width="8" height="26" rx="2" fill="#cbd5e1"/><circle cx="%8$s" cy="%9$s" r="7.5" style="fill:var(--tp)"/><circle cx="%8$s" cy="%9$s" r="5.2" fill="#fff"/><path d="M%8$s %10$s v3.5 h2.5" fill="none" stroke="#1f2937" stroke-width="1" stroke-linecap="round"/>',
        // headphones
        '<path d="M%11$s %12$s v-4 a10 10 0 0 1 20 0 v4" fill="none" style="stroke:var(--ts)" stroke-width="2.2"/><rect x="%13$s" y="%14$s" width="6" height="10" rx="2" style="fill:var(--tp)"/><rect x="%15$s" y="%14$s" width="6" height="10" rx="2" style="fill:var(--tp)"/>',
    );
    $cards = '';
    foreach (array(12, 88, 164, 240) as $i => $x) {
        $y  = 103;
        $cx = $x + 34;
        $cy = $y + 20;
        $cards .= '<g style="filter:var(--tsh)"><rect x="' . $x . '" y="' . $y . '" width="68" height="66" rx="3" style="rx:var(--tr);fill:#fff;stroke:var(--tbc);stroke-width:var(--tbw)"/></g>'
            . '<rect x="' . ($x + 4) . '" y="' . ($y + 4) . '" width="60" height="32" rx="2" style="rx:var(--tr);fill:var(--tp);opacity:.08"/>'
            . sprintf($products[$i],
                $cx - 8, $cy - 9,           // shirt: the left shoulder
                $cx - 9, $cy - 5, $cx - 4,  // bag: body, handle
                $cx - 4, $cy - 13, $cx, $cy, $cy - 3.5, // watch: band, face, hands
                $cx - 10, $cy + 4, $cx - 13, $cy + 1, $cx + 7) // headphones: band, cups
            . '<rect x="' . ($x + 5) . '" y="' . ($y + 41) . '" width="' . ($i === 1 ? 38 : 46) . '" height="3.5" rx="1.75" fill="#1f2937"/>'
            . '<rect x="' . ($x + 5) . '" y="' . ($y + 47.5) . '" width="30" height="2.5" rx="1.25" fill="#cbd5e1"/>'
            . '<rect x="' . ($x + 5) . '" y="' . ($y + 54) . '" width="20" height="5" rx="1.5" style="fill:var(--tp)"/>'
            . ($i === 1 ? '<rect x="' . ($x + 28) . '" y="' . ($y + 55.25) . '" width="11" height="2.5" rx="1.25" fill="#cbd5e1"/>'
                        . '<rect x="' . ($x + 7) . '" y="' . ($y + 7) . '" width="16" height="6" rx="3" style="fill:var(--ts)"/><rect x="' . ($x + 10) . '" y="' . ($y + 9.25) . '" width="10" height="1.5" rx=".75" fill="#fff"/>' : '')
            . '<rect x="' . ($x + 45) . '" y="' . ($y + 52) . '" width="18" height="9" rx="3" style="rx:var(--tbr);fill:var(--tp)"/>'
            . '<path d="M' . ($x + 51) . ' ' . ($y + 56.5) . ' h6 M' . ($x + 54) . ' ' . ($y + 53.5) . ' v6" stroke="#fff" stroke-width="1.1" stroke-linecap="round"/>';
    }
    return '<rect width="320" height="200" fill="#fff"/>'
        // the offer line above the header
        . '<rect width="320" height="8" style="fill:var(--ts)"/><rect x="120" y="3" width="80" height="2" rx="1" fill="#fff" opacity=".75"/>'
        // header: name, search, account, cart with its count
        . '<circle cx="16" cy="18" r="4.5" style="fill:var(--tp)"/><rect x="24" y="15" width="28" height="6" rx="2" fill="#111827"/>'
        . '<rect x="96" y="12.5" width="128" height="11" rx="5.5" style="fill:#f8fafc;stroke:var(--tbc);stroke-width:.75"/>'
        . '<circle cx="104" cy="17.6" r="2.4" fill="none" stroke="#94a3b8" stroke-width="1"/><path d="M105.8 19.4 l1.8 1.8" stroke="#94a3b8" stroke-width="1" stroke-linecap="round"/>'
        . '<rect x="112" y="16.8" width="44" height="2.4" rx="1.2" fill="#cbd5e1"/>'
        . '<circle cx="262" cy="16" r="2.4" fill="none" stroke="#475569" stroke-width="1.1"/><path d="M257.6 23 q4.4 -4.6 8.8 0" fill="none" stroke="#475569" stroke-width="1.1" stroke-linecap="round"/>'
        . '<path d="M279 15 h10 l-1 9 h-8 z" fill="none" stroke="#475569" stroke-width="1.1" stroke-linejoin="round"/><path d="M281.5 15 v-1.2 a2.5 2.5 0 0 1 5 0 v1.2" fill="none" stroke="#475569" stroke-width="1.1"/>'
        . '<circle cx="290.5" cy="13" r="3.6" style="fill:var(--tp)"/><rect x="289.6" y="11.6" width="1.8" height="2.8" rx=".5" fill="#fff"/>'
        . '<rect y="27.5" width="320" height="0.75" fill="#e5e7eb"/>'
        // the categories
        . '<rect x="18" y="31.5" width="22" height="3" rx="1.5" style="fill:var(--tp)"/><rect x="18" y="36.5" width="22" height="1" style="fill:var(--tp)"/>'
        . '<rect x="50" y="31.5" width="26" height="3" rx="1.5" fill="#94a3b8"/><rect x="86" y="31.5" width="20" height="3" rx="1.5" fill="#94a3b8"/>'
        . '<rect x="116" y="31.5" width="28" height="3" rx="1.5" fill="#94a3b8"/><rect x="154" y="31.5" width="18" height="3" rx="1.5" fill="#94a3b8"/>'
        . '<rect y="37.5" width="320" height="0.75" fill="#e5e7eb"/>'
        // the offer band: words, a button, a bag and a discount
        . '<g style="filter:var(--tsh)"><rect x="12" y="44" width="296" height="42" rx="4" style="rx:var(--tr);fill:var(--tp)"/></g>'
        . '<rect x="26" y="51" width="30" height="4" rx="2" fill="#fff" opacity=".6"/><rect x="26" y="59" width="96" height="7" rx="2" fill="#fff"/>'
        . '<rect x="26" y="69" width="70" height="3" rx="1.5" fill="#fff" opacity=".7"/>'
        . '<rect x="26" y="75" width="36" height="7" rx="3" style="rx:var(--tbr)" fill="#fff"/><rect x="32" y="77.75" width="24" height="1.5" rx=".75" style="fill:var(--tp)"/>'
        . '<rect x="206" y="57" width="22" height="22" rx="2" fill="#fff" opacity=".35"/><path d="M211.5 57 v-3 a5.5 5.5 0 0 1 11 0 v3" fill="none" stroke="#fff" stroke-width="1.4" opacity=".6"/>'
        . '<circle cx="268" cy="65" r="14" fill="#fff" opacity=".92"/>'
        . '<circle cx="263.6" cy="60.6" r="2.2" fill="none" style="stroke:var(--tp)" stroke-width="1.4"/><circle cx="272.4" cy="69.4" r="2.2" fill="none" style="stroke:var(--tp)" stroke-width="1.4"/>'
        . '<path d="M273.2 59 l-10.4 12" style="stroke:var(--tp)" stroke-width="1.6" stroke-linecap="round"/>'
        // the products
        . '<rect x="12" y="92" width="52" height="5" rx="2" fill="#111827"/><rect x="276" y="93" width="32" height="3" rx="1.5" style="fill:var(--tp)"/>'
        . $cards
        // footer: links, the payment marks
        . '<rect y="176" width="320" height="24" fill="#f8fafc"/><rect y="176" width="320" height="0.75" fill="#e5e7eb"/>'
        . '<rect x="12" y="184" width="50" height="3" rx="1.5" fill="#94a3b8"/><rect x="12" y="190" width="34" height="2.5" rx="1.25" fill="#cbd5e1"/>'
        . '<rect x="236" y="183.5" width="14" height="9" rx="1.5" fill="#fff" stroke="#e5e7eb" stroke-width=".75"/><rect x="254" y="183.5" width="14" height="9" rx="1.5" fill="#fff" stroke="#e5e7eb" stroke-width=".75"/>'
        . '<rect x="272" y="183.5" width="14" height="9" rx="1.5" fill="#fff" stroke="#e5e7eb" stroke-width=".75"/><rect x="290" y="183.5" width="14" height="9" rx="1.5" fill="#fff" stroke="#e5e7eb" stroke-width=".75"/>'
        . '<circle cx="241" cy="188" r="2.2" style="fill:var(--tp)" opacity=".7"/><circle cx="244" cy="188" r="2.2" style="fill:var(--ts)" opacity=".7"/>'
        . '<rect x="257" y="186.5" width="8" height="3" rx="1" fill="#94a3b8"/><rect x="275" y="186.5" width="8" height="3" rx="1" fill="#94a3b8"/><rect x="293" y="186.5" width="8" height="3" rx="1" fill="#94a3b8"/>';
}

// The playful personal site: a header with a round avatar and a sticker, a
// big "Hi" with three coloured stickers beside a round photo ringed by icon
// badges, four "currently" cards, three colourful project cards, the say-hi
// band and the footer. Same variables as the home page drawing.
function _pg_design_thumb_playground()
{
    $ink = '#111827';
    // A rounded block with the thick dark outline every sticker wears.
    $block = function ($x, $y, $w, $h, $fill) use ($ink) {
        return '<g style="filter:var(--tsh)"><rect x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $h . '" rx="6" style="rx:var(--tr);fill:' . $fill . '" stroke="' . $ink . '" stroke-width="1.2"/></g>';
    };
    $pill = function ($x, $y, $w, $fill) use ($ink) {
        return '<rect x="' . $x . '" y="' . $y . '" width="' . $w . '" height="7" rx="3.5" fill="' . $fill . '" stroke="' . $ink . '" stroke-width=".8"/>'
             . '<rect x="' . ($x + 3) . '" y="' . ($y + 2.75) . '" width="' . ($w - 6) . '" height="1.5" rx=".75" fill="' . $ink . '" opacity=".7"/>';
    };
    $badge = function ($cx, $cy, $fill) use ($ink) {
        return '<circle cx="' . $cx . '" cy="' . $cy . '" r="7" fill="' . $fill . '" stroke="' . $ink . '" stroke-width="1.2"/>'
             . '<path d="M' . $cx . ' ' . ($cy - 3.5) . ' l1 2.5 l2.5 1 l-2.5 1 l-1 2.5 l-1 -2.5 l-2.5 -1 l2.5 -1 z" fill="#fff"/>';
    };

    // four "currently" cards: a soft colour each, an icon, a label, a value
    $currently = '';
    foreach (array('#fef3c7', '#cffafe', '#d1fae5', '#fee2e2') as $i => $fill) {
        $x = 12 + $i * 76;
        $currently .= $block($x, 103, 68, 24, $fill)
            . '<circle cx="' . ($x + 9) . '" cy="' . 111 . '" r="3.5" style="fill:var(--tp)"/>'
            . '<rect x="' . ($x + 6) . '" y="117" width="22" height="2.5" rx="1.25" fill="' . $ink . '" opacity=".75"/>'
            . '<rect x="' . ($x + 6) . '" y="121.5" width="' . (40 - $i * 4) . '" height="2.5" rx="1.25" fill="#64748b"/>';
    }

    // three project cards: a round icon sticker, a tag, the title, a line, "See it"
    $projects = '';
    foreach (array('#fde68a', '#a5f3fc', '#bbf7d0') as $i => $fill) {
        $x = 12 + $i * 101;
        $projects .= $block($x, 132, 93, 28, $fill)
            . '<circle cx="' . ($x + 11) . '" cy="143" r="6" fill="#fff" stroke="' . $ink . '" stroke-width="1"/>'
            . '<circle cx="' . ($x + 11) . '" cy="143" r="2.6" style="fill:var(--tp)"/>'
            . '<rect x="' . ($x + 66) . '" y="137" width="21" height="6" rx="3" fill="#fff" stroke="' . $ink . '" stroke-width=".7"/>'
            . '<rect x="' . ($x + 22) . '" y="139.5" width="' . (30 + $i * 4) . '" height="4" rx="2" fill="' . $ink . '"/>'
            . '<rect x="' . ($x + 7) . '" y="151" width="62" height="2.5" rx="1.25" fill="#475569"/>'
            . '<rect x="' . ($x + 7) . '" y="155" width="16" height="2.5" rx="1.25" fill="' . $ink . '"/>';
    }

    return '<rect width="320" height="200" fill="#fff"/>'
        // header: round avatar, name with its sticker, menu, a thick line under it
        . '<circle cx="17" cy="13" r="7" style="fill:var(--tp)" stroke="' . $ink . '" stroke-width="1.4"/>'
        . '<rect x="13.5" y="11.6" width="7" height="2.8" rx="1.4" fill="#fff"/>'
        . '<rect x="28" y="7" width="34" height="5" rx="2" fill="' . $ink . '"/>'
        . '<rect x="28" y="14.5" width="30" height="5" rx="2.5" fill="#22c55e" stroke="' . $ink . '" stroke-width=".7"/>'
        . '<rect x="178" y="11.5" width="16" height="3" rx="1.5" fill="#64748b"/><rect x="200" y="11.5" width="24" height="3" rx="1.5" fill="#64748b"/>'
        . '<rect x="230" y="11.5" width="12" height="3" rx="1.5" fill="#64748b"/><rect x="248" y="11.5" width="12" height="3" rx="1.5" fill="#64748b"/>'
        . '<rect x="266" y="11.5" width="20" height="3" rx="1.5" fill="#64748b"/><rect x="292" y="11.5" width="16" height="3" rx="1.5" style="fill:var(--tp)"/>'
        . '<rect y="25.5" width="320" height="1.6" fill="' . $ink . '"/>'
        // hero: a big "Hi", three stickers, two lines, two pill buttons
        . '<text x="16" y="62" font-family="system-ui,-apple-system,Segoe UI,Roboto,sans-serif" font-size="30" font-weight="900" fill="' . $ink . '">Hi!</text>'
        . $pill(18, 68, 24, '#fbbf24') . $pill(46, 68, 24, '#22d3ee') . $pill(74, 68, 46, '#f87171')
        . '<rect x="18" y="79" width="120" height="3" rx="1.5" fill="#94a3b8"/><rect x="18" y="84.5" width="96" height="3" rx="1.5" fill="#94a3b8"/>'
        . '<rect x="18" y="90" width="44" height="9" rx="4.5" style="fill:var(--tp)" stroke="' . $ink . '" stroke-width="1"/>'
        . '<rect x="25" y="93.5" width="30" height="2" rx="1" fill="#fff"/>'
        . '<rect x="66" y="90" width="28" height="9" rx="4.5" fill="#fff" stroke="' . $ink . '" stroke-width="1"/>'
        . '<rect x="72" y="93.5" width="16" height="2" rx="1" fill="' . $ink . '"/>'
        // the round photo: sky, sun and a hill inside the circle
        . '<g style="filter:var(--tsh)"><circle cx="246" cy="62" r="31" style="fill:var(--ts)"/></g>'
        . '<circle cx="246" cy="62" r="31" style="fill:var(--tp)" opacity=".45"/>'
        . '<circle cx="256" cy="50" r="6" fill="#fff" opacity=".8"/>'
        . '<path d="M216.5 71 Q234 56 250 68 Q262 60 275.5 71 A31 31 0 0 1 216.5 71 Z" fill="#fff" opacity=".6"/>'
        . '<circle cx="246" cy="62" r="31" fill="none" stroke="' . $ink . '" stroke-width="2"/>'
        . $badge(272, 37, '#fbbf24') . $badge(215, 62, '#22d3ee') . $badge(272, 87, '#22c55e')
        // what is on the desk right now, and the things made
        . $currently
        . $projects
        // the say-hi band in the palette colour, a white pill button
        . '<rect y="165" width="320" height="18" style="fill:var(--tp)"/>'
        . '<rect x="14" y="170" width="92" height="4.5" rx="2" fill="#fff"/><rect x="14" y="177" width="64" height="2.5" rx="1.25" fill="#fff" opacity=".65"/>'
        . '<rect x="270" y="169" width="36" height="10" rx="5" fill="#fff" stroke="' . $ink . '" stroke-width="1"/>'
        . '<rect x="278" y="173" width="20" height="2" rx="1" fill="' . $ink . '"/>'
        // footer: a thick line on top, the coffee note, social circles, the copyright
        . '<rect y="183" width="320" height="17" fill="#f8fafc"/><rect y="183" width="320" height="2" style="fill:var(--tp)"/>'
        . '<path d="M14 189 h6 v4 a3 3 0 0 1 -6 0 z" style="fill:var(--tp)"/><rect x="24" y="190.5" width="48" height="2.5" rx="1.25" fill="' . $ink . '"/>'
        . '<circle cx="146" cy="192" r="3.6" fill="#fff" stroke="' . $ink . '" stroke-width=".8"/><circle cx="155" cy="192" r="3.6" fill="#fff" stroke="' . $ink . '" stroke-width=".8"/>'
        . '<circle cx="164" cy="192" r="3.6" fill="#fff" stroke="' . $ink . '" stroke-width=".8"/><circle cx="173" cy="192" r="3.6" fill="#fff" stroke="' . $ink . '" stroke-width=".8"/>'
        . '<rect x="262" y="191" width="46" height="2.5" rx="1.25" fill="#94a3b8"/>';
}

// The boutique: a thin dark line, the name centred over a centred menu, a
// two-picture hero (a large picture with a small square laid over its
// corner), a strip of new arrivals, a dark band with a quote and three
// numbers, and a light footer. Same variables as the home page drawing.
function _pg_design_thumb_boutique()
{
    // A cut gem, the boutique's mark, drawn in the palette's colour.
    $gem = function ($cx, $cy, $s, $style) {
        $w = 18 * $s; $h = 16 * $s; $top = $cy - $h / 2; $mid = $top + 5 * $s;
        return '<path d="M' . ($cx - $w / 2 + 4 * $s) . ' ' . $top . ' h' . ($w - 8 * $s) . ' l' . (4 * $s) . ' ' . (5 * $s)
            . ' l' . (-$w / 2) . ' ' . ($h - 5 * $s) . ' l' . (-$w / 2) . ' ' . (-$h + 5 * $s) . ' z'
            . ' M' . ($cx - $w / 2) . ' ' . $mid . ' h' . $w
            . ' M' . ($cx - 3 * $s) . ' ' . $top . ' l' . (-2 * $s) . ' ' . (5 * $s) . ' l' . (5 * $s) . ' ' . ($h - 5 * $s)
            . ' M' . ($cx + 3 * $s) . ' ' . $top . ' l' . (2 * $s) . ' ' . (5 * $s) . ' l' . (-5 * $s) . ' ' . ($h - 5 * $s) . '"'
            . ' fill="none" stroke-width="' . (1.4 * $s) . '" stroke-linejoin="round" style="' . $style . '"/>';
    };
    // The new arrivals: square pictures with a "new" mark, the name and the
    // price under each; the fourth runs off the edge, as the strip scrolls.
    $cards = '';
    $tints = array('.10', '.18', '.07', '.14');
    foreach (array(18, 96, 174, 252) as $i => $x) {
        $cards .= '<g style="filter:var(--tsh)"><rect x="' . $x . '" y="124" width="70" height="28" rx="2" style="rx:var(--tr);fill:#fff;stroke:var(--tbc);stroke-width:var(--tbw)"/></g>'
            . '<rect x="' . $x . '" y="124" width="70" height="28" rx="2" style="rx:var(--tr);fill:var(--tp);opacity:' . $tints[$i] . '"/>'
            . '<rect x="' . ($x + 3) . '" y="127" width="12" height="4" fill="#fff"/><rect x="' . ($x + 5) . '" y="128.5" width="8" height="1" rx=".5" fill="#475569"/>'
            . '<circle cx="' . ($x + 35) . '" cy="138" r="7" fill="#fff" opacity=".55"/>'
            . '<rect x="' . ($x + 29) . '" y="134" width="12" height="8" rx="1.5" fill="none" style="stroke:var(--tp)" stroke-width="1.1"/>'
            . '<path d="M' . ($x + 32) . ' 134 v-1.5 a3 3 0 0 1 6 0 v1.5" fill="none" style="stroke:var(--tp)" stroke-width="1.1"/>'
            . '<rect x="' . $x . '" y="155" width="' . ($i % 2 ? 30 : 38) . '" height="2.6" rx="1.3" fill="#1f2937"/>'
            . '<rect x="' . $x . '" y="159.5" width="16" height="2" rx="1" fill="#94a3b8"/>';
    }
    // The name in widely spaced thin capitals.
    $brand = '';
    for ($i = 0; $i < 9; $i++) {
        $brand .= '<rect x="' . (132 + $i * 6.5) . '" y="12" width="3.4" height="4.2" rx=".3" fill="#111827" opacity="' . ($i === 4 ? '0' : '.7') . '"/>';
    }
    return '<rect width="320" height="200" fill="#fff"/>'
        // the thin dark line: the announcement and the account links
        . '<rect width="320" height="7" fill="#1f2937"/><rect x="18" y="2.75" width="54" height="1.5" rx=".75" fill="#fff" opacity=".7"/>'
        . '<rect x="262" y="2.75" width="14" height="1.5" rx=".75" fill="#fff" opacity=".7"/><rect x="280" y="2.75" width="22" height="1.5" rx=".75" fill="#fff" opacity=".7"/>'
        // the header: a pin on the left, the name in the middle, the search on the right
        . '<path d="M20 12.5 a2.6 2.6 0 0 1 5.2 0 c0 2 -2.6 4.6 -2.6 4.6 s-2.6 -2.6 -2.6 -4.6 z" fill="none" stroke="#475569" stroke-width=".9"/>'
        . '<rect x="27.5" y="13.2" width="20" height="2" rx="1" fill="#94a3b8"/>'
        . $brand
        . '<circle cx="298" cy="13.4" r="2.6" fill="none" stroke="#475569" stroke-width="1"/><path d="M300 15.4 l2 2" stroke="#475569" stroke-width="1" stroke-linecap="round"/>'
        // the menu, centred, the current page underlined
        . '<rect x="98" y="22.5" width="16" height="2" rx="1" fill="#475569"/><rect x="98" y="26.2" width="16" height=".8" fill="#111827"/>'
        . '<rect x="120" y="22.5" width="10" height="2" rx="1" fill="#94a3b8"/><rect x="136" y="22.5" width="26" height="2" rx="1" fill="#94a3b8"/>'
        . '<rect x="168" y="22.5" width="10" height="2" rx="1" fill="#94a3b8"/><rect x="184" y="22.5" width="16" height="2" rx="1" fill="#94a3b8"/>'
        . '<rect x="206" y="22.5" width="16" height="2" rx="1" fill="#94a3b8"/>'
        . '<rect y="30" width="320" height=".75" fill="#e5e7eb"/>'
        // the hero, left: a small line, a serif title on three lines, a sentence, a dark button and a link
        . '<rect x="18" y="44" width="30" height="2" rx="1" fill="#94a3b8"/>'
        . '<rect x="18" y="50" width="104" height="7" rx="1" fill="#111827"/><rect x="18" y="60" width="118" height="7" rx="1" fill="#111827"/>'
        . '<rect x="18" y="70" width="62" height="7" rx="1" fill="#111827"/>'
        . '<rect x="18" y="82" width="120" height="2.6" rx="1.3" fill="#94a3b8"/><rect x="18" y="87" width="96" height="2.6" rx="1.3" fill="#94a3b8"/>'
        . '<rect x="18" y="95" width="40" height="10" rx="0" style="rx:var(--tbr)" fill="#1f2937"/><rect x="25" y="99.25" width="26" height="1.5" rx=".75" fill="#fff"/>'
        . '<rect x="66" y="99.25" width="30" height="1.5" rx=".75" fill="#111827"/><rect x="66" y="101.8" width="30" height=".6" fill="#111827"/>'
        // the hero, right: the large picture and the small square over its corner
        . '<g style="filter:var(--tsh)"><rect x="172" y="38" width="130" height="66" rx="2" style="rx:var(--tr);fill:#fff"/></g>'
        . '<rect x="172" y="38" width="130" height="66" rx="2" style="rx:var(--tr);fill:var(--tp);opacity:.12"/>'
        . '<circle cx="240" cy="71" r="21" fill="#fff" opacity=".5"/>'
        . $gem(243, 74, 1.7, 'stroke:var(--tp);opacity:.35')
        . $gem(240, 71, 1.7, 'stroke:var(--tp)')
        . '<g style="filter:drop-shadow(0 2px 3px rgba(16,24,40,.22))"><rect x="156" y="90" width="28" height="28" fill="#fff"/></g>'
        . '<rect x="158.5" y="92.5" width="23" height="23" style="fill:var(--ts);opacity:.35"/>'
        . '<rect x="164" y="102" width="12" height="9" fill="none" style="stroke:var(--tp)" stroke-width="1.1"/><rect x="163" y="99" width="14" height="3" fill="none" style="stroke:var(--tp)" stroke-width="1.1"/>'
        . '<path d="M170 99 v12 M170 99 q-4 -4 -5 -1 M170 99 q4 -4 5 -1" fill="none" style="stroke:var(--tp)" stroke-width="1.1"/>'
        // the new arrivals
        . $cards
        // the dark band: a quote and three numbers
        . '<rect y="166" width="320" height="20" fill="#1f2937"/>'
        . '<rect x="18" y="171" width="120" height="2.6" rx="1.3" fill="#fff" opacity=".85"/><rect x="18" y="176" width="96" height="2.6" rx="1.3" fill="#fff" opacity=".85"/>'
        . '<rect x="18" y="181" width="40" height="1.6" rx=".8" fill="#fff" opacity=".45"/>'
        . '<rect x="214" y="171" width="10" height="5" rx="1" fill="#fff"/><rect x="211" y="179" width="16" height="1.6" rx=".8" fill="#fff" opacity=".5"/>'
        . '<rect x="244" y="171" width="12" height="5" rx="1" fill="#fff"/><rect x="242" y="179" width="16" height="1.6" rx=".8" fill="#fff" opacity=".5"/>'
        . '<rect x="276" y="171" width="10" height="5" rx="1" fill="#fff"/><rect x="273" y="179" width="16" height="1.6" rx=".8" fill="#fff" opacity=".5"/>'
        // the footer: the name centred, small links under it
        . '<rect y="186" width="320" height="14" fill="#f8fafc"/>'
        . '<rect x="140" y="189" width="40" height="3" rx=".5" fill="#475569"/>'
        . '<rect x="112" y="195" width="18" height="1.6" rx=".8" fill="#cbd5e1"/><rect x="136" y="195" width="18" height="1.6" rx=".8" fill="#cbd5e1"/>'
        . '<rect x="160" y="195" width="22" height="1.6" rx=".8" fill="#cbd5e1"/><rect x="188" y="195" width="18" height="1.6" rx=".8" fill="#cbd5e1"/>';
}

// The bookshop: a header with a wide search and a category row, the staff
// picks (a large dark panel beside three small picks), the bestsellers as
// horizontal cards, and the dark footer with the opening hours. Same
// variables as the home page drawing.
function _pg_design_thumb_bookshop()
{
    // A book standing on its own: cover, spine and a title band.
    $book = function ($x, $y, $w, $h, $fill) {
        return '<rect x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $h . '" rx="1" style="' . $fill . '"/>'
            . '<rect x="' . $x . '" y="' . $y . '" width="' . max(1.5, $w * 0.14) . '" height="' . $h . '" rx=".75" fill="#000" opacity=".18"/>'
            . '<rect x="' . ($x + $w * 0.3) . '" y="' . ($y + $h * 0.22) . '" width="' . ($w * 0.55) . '" height="' . max(1.5, $h * 0.08) . '" rx=".75" fill="#fff" opacity=".8"/>';
    };

    // The three small picks on the right: a square cover and two lines.
    $picks = '';
    foreach (array(0, 1, 2) as $i) {
        $y = 42 + $i * 23.5;
        $picks .= '<g style="filter:var(--tsh)"><rect x="186" y="' . $y . '" width="124" height="20" rx="3" style="rx:var(--tr);fill:#fff;stroke:var(--tbc);stroke-width:var(--tbw)"/></g>'
            . '<rect x="188" y="' . ($y + 2) . '" width="16" height="16" rx="2" style="fill:var(--ts);opacity:.14"/>'
            . $book(192, $y + 4.5, 8, 11, $i === 1 ? 'fill:var(--tp)' : 'fill:var(--ts)')
            . '<rect x="209" y="' . ($y + 4) . '" width="24" height="2" rx="1" style="fill:var(--tp)"/>'
            . '<rect x="209" y="' . ($y + 8.5) . '" width="' . (52 - $i * 6) . '" height="3" rx="1.5" fill="#1f2937"/>'
            . '<rect x="209" y="' . ($y + 14) . '" width="' . (76 - $i * 8) . '" height="2" rx="1" fill="#cbd5e1"/>';
    }

    // The bestsellers: horizontal cards, a cover on the left, the badge,
    // the name, the price and the button on the right.
    $best = '';
    foreach (array(10, 162) as $i => $x) {
        $y = 128;
        $best .= '<g style="filter:var(--tsh)"><rect x="' . $x . '" y="' . $y . '" width="148" height="34" rx="3" style="rx:var(--tr);fill:#fff;stroke:var(--tbc);stroke-width:var(--tbw)"/></g>'
            . '<rect x="' . ($x + 1) . '" y="' . ($y + 1) . '" width="40" height="32" rx="2" style="fill:var(--tp);opacity:.08"/>'
            . $book($x + 12, $y + 6, 17, 22, $i === 0 ? 'fill:var(--tp)' : 'fill:var(--ts)')
            . '<rect x="' . ($x + 48) . '" y="' . ($y + 5) . '" width="24" height="5" rx="2.5" style="fill:var(--ts);opacity:.22"/>'
            . '<path d="M' . ($x + 51.5) . ' ' . ($y + 6.2) . ' l.8 1.5 1.6 .2 -1.2 1.1 .3 1.6 -1.5 -.8 -1.5 .8 .3 -1.6 -1.2 -1.1 1.6 -.2 z" style="fill:var(--ts)"/>'
            . '<rect x="' . ($x + 56) . '" y="' . ($y + 6.75) . '" width="13" height="1.5" rx=".75" style="fill:var(--ts)"/>'
            . '<rect x="' . ($x + 48) . '" y="' . ($y + 14) . '" width="' . ($i === 0 ? 58 : 48) . '" height="3.5" rx="1.75" fill="#1f2937"/>'
            . '<rect x="' . ($x + 48) . '" y="' . ($y + 25) . '" width="20" height="3.5" rx="1.75" fill="#1f2937"/>'
            . '<rect x="' . ($x + 108) . '" y="' . ($y + 22.5) . '" width="34" height="8" rx="2.5" style="rx:var(--tbr);fill:var(--tp)"/>'
            . '<rect x="' . ($x + 115) . '" y="' . ($y + 25.75) . '" width="20" height="1.5" rx=".75" fill="#fff"/>';
    }

    return '<rect width="320" height="200" fill="#fff"/>'
        // header: the brand mark and name, the wide search with its button,
        // the two thin links on the right
        . '<rect x="10" y="6" width="12" height="12" rx="2.5" style="fill:var(--tp)"/>'
        . '<path d="M12.6 9.6 q1.7 -.9 3.4 0 v5.4 q-1.7 -.9 -3.4 0 z M16 9.6 q1.7 -.9 3.4 0 v5.4 q-1.7 -.9 -3.4 0 z" fill="#fff"/>'
        . '<rect x="26" y="9.5" width="30" height="5" rx="2" fill="#111827"/>'
        . '<rect x="66" y="6" width="170" height="12" rx="3" style="rx:var(--tbr);fill:#fff;stroke:var(--tbc);stroke-width:.75"/>'
        . '<circle cx="73" cy="11.6" r="2.3" fill="none" stroke="#94a3b8" stroke-width="1"/><path d="M74.7 13.3 l1.6 1.6" stroke="#94a3b8" stroke-width="1" stroke-linecap="round"/>'
        . '<rect x="80" y="10.8" width="62" height="2.4" rx="1.2" fill="#cbd5e1"/>'
        . '<path d="M212 6 h21 a3 3 0 0 1 3 3 v6 a3 3 0 0 1 -3 3 h-21 z" style="fill:var(--tp)"/>'
        . '<rect x="217" y="11" width="14" height="2" rx="1" fill="#fff"/>'
        . '<circle cx="250" cy="11" r="2" fill="none" style="stroke:var(--tp)" stroke-width="1"/><rect x="254" y="10" width="20" height="2.4" rx="1.2" fill="#94a3b8"/>'
        . '<path d="M281 9.2 q0 4.4 4 4.4" fill="none" style="stroke:var(--tp)" stroke-width="1.2" stroke-linecap="round"/><rect x="288" y="10" width="22" height="2.4" rx="1.2" fill="#94a3b8"/>'
        // the category row: Browse, the four categories, events on the right
        . '<rect y="24" width="320" height="11" fill="#f8fafc"/><rect y="24" width="320" height=".75" fill="#e5e7eb"/><rect y="34.25" width="320" height=".75" fill="#e5e7eb"/>'
        . '<rect x="12" y="27.5" width="1.6" height="1.6" fill="#111827"/><rect x="14.5" y="27.5" width="1.6" height="1.6" fill="#111827"/><rect x="12" y="30" width="1.6" height="1.6" fill="#111827"/><rect x="14.5" y="30" width="1.6" height="1.6" fill="#111827"/>'
        . '<rect x="19" y="28.3" width="20" height="2.6" rx="1.3" fill="#111827"/>'
        . '<rect x="48" y="28.3" width="16" height="2.6" rx="1.3" fill="#94a3b8"/><rect x="72" y="28.3" width="34" height="2.6" rx="1.3" fill="#94a3b8"/>'
        . '<rect x="114" y="28.3" width="20" height="2.6" rx="1.3" fill="#94a3b8"/><rect x="142" y="28.3" width="24" height="2.6" rx="1.3" fill="#94a3b8"/>'
        . '<rect x="240" y="28.3" width="18" height="2.6" rx="1.3" fill="#94a3b8"/><rect x="264" y="28.3" width="22" height="2.6" rx="1.3" fill="#94a3b8"/><rect x="292" y="28.3" width="16" height="2.6" rx="1.3" fill="#94a3b8"/>'
        // the staff picks: a large dark panel with the book of the week
        . '<g style="filter:var(--tsh)"><rect x="10" y="42" width="170" height="68" rx="4" style="rx:var(--tr);fill:var(--tp)"/></g>'
        . '<rect x="10" y="42" width="170" height="68" rx="4" style="rx:var(--tr)" fill="#000" opacity=".22"/>'
        . '<rect x="20" y="49" width="42" height="5" rx="2.5" fill="#fff"/><rect x="25" y="50.75" width="33" height="1.5" rx=".75" style="fill:var(--tp)"/>'
        . '<rect x="20" y="58" width="112" height="7" rx="2" fill="#fff"/><rect x="20" y="67" width="70" height="7" rx="2" fill="#fff"/>'
        . '<rect x="20" y="78" width="96" height="14" rx="2.5" fill="#fff" opacity=".12"/>'
        . $book(24, 80, 8, 10, 'fill:#fff;opacity:.9')
        . '<rect x="37" y="82" width="40" height="3" rx="1.5" fill="#fff"/><rect x="37" y="87" width="58" height="2" rx="1" fill="#fff" opacity=".6"/>'
        . '<rect x="20" y="97" width="36" height="8" rx="2.5" style="rx:var(--tbr)" fill="#fff"/><rect x="25" y="100.25" width="26" height="1.5" rx=".75" style="fill:var(--tp)"/>'
        . '<rect x="60" y="97" width="36" height="8" rx="2.5" style="rx:var(--tbr)" fill="none" stroke="#fff" stroke-width=".9"/><rect x="65" y="100.25" width="26" height="1.5" rx=".75" fill="#fff"/>'
        // a stack of books on the panel
        . $book(140, 70, 12, 34, 'fill:#fff;opacity:.28') . $book(154, 64, 14, 40, 'fill:var(--ts)')
        . '<rect x="134" y="104" width="40" height="1.5" rx=".75" fill="#fff" opacity=".5"/>'
        . $picks
        // the bestsellers heading, with its rule, and the cards
        . '<rect x="10" y="115" width="44" height="2" rx="1" style="fill:var(--tp)"/><rect x="10" y="119" width="70" height="4.5" rx="2" fill="#111827"/>'
        . '<rect x="280" y="120" width="30" height="2.5" rx="1.25" style="fill:var(--tp)"/>'
        . '<rect x="10" y="125.5" width="300" height=".6" fill="#e5e7eb"/>'
        . $best
        // the dark footer: the opening hours, the links, the address, the payment marks
        . '<rect y="168" width="320" height="32" fill="#212529"/>'
        . '<rect x="10" y="174" width="30" height="2.4" rx="1.2" fill="#f8fafc"/>'
        . '<rect x="10" y="180" width="24" height="2" rx="1" fill="#6c757d"/><rect x="46" y="180" width="22" height="2" rx="1" fill="#adb5bd"/>'
        . '<rect x="10" y="185" width="18" height="2" rx="1" fill="#6c757d"/><rect x="46" y="185" width="22" height="2" rx="1" fill="#adb5bd"/>'
        . '<rect x="10" y="190" width="16" height="2" rx="1" fill="#6c757d"/><rect x="46" y="190" width="22" height="2" rx="1" fill="#adb5bd"/>'
        . '<rect x="112" y="174" width="22" height="2.4" rx="1.2" fill="#f8fafc"/>'
        . '<rect x="112" y="180" width="26" height="2" rx="1" fill="#adb5bd"/><rect x="112" y="185" width="34" height="2" rx="1" fill="#adb5bd"/><rect x="112" y="190" width="22" height="2" rx="1" fill="#adb5bd"/>'
        . '<rect x="158" y="180" width="22" height="2" rx="1" fill="#adb5bd"/><rect x="158" y="185" width="26" height="2" rx="1" fill="#adb5bd"/><rect x="158" y="190" width="18" height="2" rx="1" fill="#adb5bd"/>'
        . '<rect x="214" y="174" width="24" height="2.4" rx="1.2" fill="#f8fafc"/>'
        . '<circle cx="216" cy="181" r="1.3" style="fill:var(--tp)"/><rect x="220" y="180" width="44" height="2" rx="1" fill="#adb5bd"/>'
        . '<circle cx="216" cy="186" r="1.3" style="fill:var(--tp)"/><rect x="220" y="185" width="32" height="2" rx="1" fill="#adb5bd"/>'
        . '<rect x="274" y="186" width="10" height="7" rx="1.2" fill="none" stroke="#6c757d" stroke-width=".7"/><rect x="287" y="186" width="10" height="7" rx="1.2" fill="none" stroke="#6c757d" stroke-width=".7"/>'
        . '<rect x="300" y="186" width="10" height="7" rx="1.2" fill="none" stroke="#6c757d" stroke-width=".7"/>';
}

// The clinic: the emergency line above the header, a header with the menu
// and the booking button, the hero on a soft band (the words and buttons on
// the left, a picture with a pulse line and the opening hours on the
// right), the four ways in, the service cards with their round icons, the
// booking band and the dark footer. Same variables as the home page
// drawing.
function _pg_design_thumb_clinic()
{
    // A medical cross, centred on ($x, $y).
    $cross = function ($x, $y, $s, $fill) {
        $t = $s / 3;
        return '<path d="M' . ($x - $t / 2) . ' ' . ($y - $s / 2) . ' h' . $t . ' v' . $t . ' h' . $t . ' v' . $t . ' h-' . $t . ' v' . $t . ' h-' . $t . ' v-' . $t . ' h-' . $t . ' v-' . $t . ' h' . $t . ' z" style="' . $fill . '"/>';
    };

    // The four ways in: a card with a round tile and two lines.
    $actions = '';
    foreach (array(10, 87, 164, 241) as $i => $x) {
        $actions .= '<g style="filter:var(--tsh)"><rect x="' . $x . '" y="106" width="69" height="20" rx="3" style="rx:var(--tr);fill:#fff;stroke:var(--tbc);stroke-width:var(--tbw)"/></g>'
            . '<circle cx="' . ($x + 10) . '" cy="116" r="5.5" style="fill:var(--tp);opacity:.14"/>'
            . '<circle cx="' . ($x + 10) . '" cy="116" r="2.2" style="fill:var(--tp)"/>'
            . '<rect x="' . ($x + 19) . '" y="111.5" width="' . (34 - $i * 3) . '" height="3" rx="1.5" fill="#1f2937"/>'
            . '<rect x="' . ($x + 19) . '" y="117.5" width="44" height="2" rx="1" fill="#cbd5e1"/>';
    }

    // The service cards: a round icon with a cross, a title and two lines.
    $services = '';
    foreach (array(10, 112, 214) as $i => $x) {
        $services .= '<rect x="' . $x . '" y="141" width="96" height="21" rx="3" style="rx:var(--tr)" fill="#f8fafc"/>'
            . '<circle cx="' . ($x + 11) . '" cy="151.5" r="6.5" style="fill:var(--tp);opacity:.16"/>'
            . $cross($x + 11, 151.5, 6, 'fill:var(--tp)')
            . '<rect x="' . ($x + 22) . '" y="146" width="' . (40 - $i * 4) . '" height="3.5" rx="1.75" fill="#1f2937"/>'
            . '<rect x="' . ($x + 22) . '" y="152.5" width="64" height="2" rx="1" fill="#cbd5e1"/>'
            . '<rect x="' . ($x + 22) . '" y="156.5" width="48" height="2" rx="1" fill="#cbd5e1"/>';
    }

    return '<rect width="320" height="200" fill="#fff"/>'
        // the emergency line: a red mark and the words; the sign-in on the right
        . '<rect width="320" height="7" fill="#f8fafc"/><rect y="6.6" width="320" height=".5" fill="#e5e7eb"/>'
        . '<circle cx="12" cy="3.5" r="1.4" fill="#dc3545"/><rect x="16" y="2.6" width="58" height="1.8" rx=".9" fill="#94a3b8"/>'
        . '<rect x="276" y="2.6" width="14" height="1.8" rx=".9" fill="#94a3b8"/><rect x="294" y="1.6" width="16" height="3.8" rx="1.2" fill="none" style="stroke:var(--tp)" stroke-width=".6"/>'
        // header: the round brand mark with a cross, the name, the menu, the phone and the button
        . '<circle cx="16" cy="17" r="6" style="fill:var(--tp)"/>' . $cross(16, 17, 6, 'fill:#fff')
        . '<rect x="26" y="14.5" width="34" height="5" rx="2" fill="#111827"/>'
        . '<rect x="92" y="15.8" width="20" height="2.4" rx="1.2" fill="#94a3b8"/><rect x="118" y="15.8" width="18" height="2.4" rx="1.2" fill="#94a3b8"/>'
        . '<rect x="142" y="15.8" width="16" height="2.4" rx="1.2" fill="#94a3b8"/><rect x="164" y="15.8" width="22" height="2.4" rx="1.2" fill="#94a3b8"/>'
        . '<rect x="192" y="15.8" width="12" height="2.4" rx="1.2" fill="#94a3b8"/><rect x="210" y="15.8" width="16" height="2.4" rx="1.2" fill="#94a3b8"/>'
        . '<circle cx="241" cy="17" r="2" fill="none" style="stroke:var(--tp)" stroke-width="1"/><rect x="245" y="15.8" width="16" height="2.4" rx="1.2" fill="#475569"/>'
        . '<rect x="266" y="11" width="44" height="12" rx="3" style="rx:var(--tbr);fill:var(--tp)"/><rect x="273" y="16" width="30" height="2" rx="1" fill="#fff"/>'
        . '<rect y="27.5" width="320" height=".6" fill="#e5e7eb"/>'
        // the hero on a soft band: the badge, the title, the words, two buttons, three marks
        . '<rect y="28" width="320" height="72" style="fill:var(--tp);opacity:.08"/>'
        . '<rect x="14" y="36" width="44" height="6" rx="3" fill="#fff"/><circle cx="19" cy="39" r="1.4" style="fill:var(--tp)"/><rect x="23" y="38.2" width="30" height="1.6" rx=".8" style="fill:var(--tp)"/>'
        . '<rect x="14" y="47" width="126" height="8" rx="2" fill="#111827"/><rect x="14" y="58" width="92" height="8" rx="2" fill="#111827"/>'
        . '<rect x="14" y="70" width="136" height="3" rx="1.5" fill="#94a3b8"/><rect x="14" y="75.5" width="112" height="3" rx="1.5" fill="#94a3b8"/>'
        . '<rect x="14" y="83" width="50" height="10" rx="3" style="rx:var(--tbr);fill:var(--tp)"/><rect x="21" y="87" width="36" height="2" rx="1" fill="#fff"/>'
        . '<rect x="68" y="83" width="44" height="10" rx="3" style="rx:var(--tbr);fill:#fff;stroke:var(--tp);stroke-width:.9"/><rect x="75" y="87" width="30" height="2" rx="1" style="fill:var(--tp)"/>'
        . '<circle cx="120" cy="88" r="1.6" style="fill:var(--tp)"/><rect x="124" y="87.2" width="22" height="1.6" rx=".8" fill="#94a3b8"/>'
        // the picture with the opening hours card on it
        . '<g style="filter:var(--tsh)"><rect x="170" y="34" width="140" height="60" rx="4" style="rx:var(--tr);fill:var(--ts)"/></g>'
        . '<rect x="170" y="34" width="140" height="60" rx="4" style="rx:var(--tr);fill:var(--tp);opacity:.6"/>'
        . '<path d="M180 52 h26 l4 -9 l6 18 l5 -15 l3 6 h18" fill="none" stroke="#fff" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" opacity=".8"/>'
        . '<circle cx="276" cy="56" r="15" fill="#fff" opacity=".22"/>' . $cross(276, 56, 14, 'fill:#fff;opacity:.9')
        . '<g style="filter:var(--tsh)"><rect x="176" y="68" width="50" height="21" rx="3" style="rx:var(--tr)" fill="#fff"/></g>'
        . '<circle cx="182" cy="73" r="1.6" fill="none" style="stroke:var(--tp)" stroke-width=".8"/><rect x="186" y="72" width="24" height="2" rx="1" fill="#1f2937"/>'
        . '<rect x="180" y="77.5" width="16" height="1.6" rx=".8" fill="#94a3b8"/><rect x="204" y="77.5" width="16" height="1.6" rx=".8" fill="#475569"/>'
        . '<rect x="180" y="81.5" width="12" height="1.6" rx=".8" fill="#94a3b8"/><rect x="204" y="81.5" width="16" height="1.6" rx=".8" fill="#475569"/>'
        . '<rect x="180" y="85.5" width="10" height="1.6" rx=".8" fill="#94a3b8"/><rect x="204" y="85.5" width="12" height="1.6" rx=".8" fill="#475569"/>'
        . $actions
        // the services heading, its link and rule, and the cards
        . '<rect x="10" y="130" width="30" height="2" rx="1" style="fill:var(--tp)"/><rect x="10" y="133.5" width="56" height="4" rx="2" fill="#111827"/>'
        . '<rect x="274" y="134" width="36" height="2.4" rx="1.2" style="fill:var(--tp)"/><rect x="10" y="139" width="300" height=".6" fill="#e5e7eb"/>'
        . $services
        // the booking band: the words and a light button
        . '<rect y="166" width="320" height="18" style="fill:var(--tp)"/>'
        . '<rect x="14" y="171.5" width="110" height="3.4" rx="1.7" fill="#fff"/><rect x="14" y="177" width="80" height="2" rx="1" fill="#fff" opacity=".65"/>'
        . '<rect x="250" y="170" width="44" height="10" rx="3" style="rx:var(--tbr)" fill="#fff"/><rect x="257" y="174" width="30" height="2" rx="1" style="fill:var(--tp)"/>'
        // the dark footer
        . '<rect y="184" width="320" height="16" fill="#212529"/>'
        . '<circle cx="14" cy="190" r="2.6" style="fill:var(--tp)"/><rect x="19" y="189" width="24" height="2.2" rx="1.1" fill="#f8fafc"/>'
        . '<rect x="10" y="195" width="60" height="1.6" rx=".8" fill="#6c757d"/>'
        . '<rect x="104" y="189" width="20" height="1.8" rx=".9" fill="#adb5bd"/><rect x="104" y="194" width="26" height="1.8" rx=".9" fill="#adb5bd"/>'
        . '<rect x="150" y="189" width="24" height="1.8" rx=".9" fill="#adb5bd"/><rect x="150" y="194" width="18" height="1.8" rx=".9" fill="#adb5bd"/>'
        . '<circle cx="216" cy="190" r="1.2" style="fill:var(--tp)"/><rect x="220" y="189" width="40" height="1.8" rx=".9" fill="#adb5bd"/>'
        . '<circle cx="216" cy="195" r="1.2" style="fill:var(--tp)"/><rect x="220" y="194" width="30" height="1.8" rx=".9" fill="#adb5bd"/>'
        . '<rect x="276" y="189" width="34" height="1.8" rx=".9" fill="#6c757d"/><rect x="284" y="194" width="26" height="1.8" rx=".9" fill="#6c757d"/>';
}

// The café: the notice above the header, a header with the menu and the
// booking button, the hero on a soft band (the words and buttons on the
// left, a picture with a steaming cup and the opening hours on the right),
// the four ways in, the favourites of the menu as cards with a round plate,
// the table band and the dark footer. Same variables as the home page
// drawing.
function _pg_design_thumb_cafe()
{
    // A cup on its saucer, with a handle on the right; ($x, $y) is the top
    // left of the cup, $w its width.
    $cup = function ($x, $y, $w, $fill, $stroke) {
        $h = $w * 0.62;
        $r = $w * 0.32;
        return '<path d="M' . $x . ' ' . $y . ' h' . $w . ' v' . ($h - $r) . ' a' . $r . ' ' . $r . ' 0 0 1 -' . $r . ' ' . $r
            . ' h-' . ($w - 2 * $r) . ' a' . $r . ' ' . $r . ' 0 0 1 -' . $r . ' -' . $r . ' z" style="' . $fill . '"/>'
            . '<path d="M' . ($x + $w) . ' ' . ($y + $h * 0.15) . ' h' . ($w * 0.08) . ' a' . ($w * 0.14) . ' ' . ($w * 0.14) . ' 0 0 1 0 ' . ($w * 0.28) . ' h-' . ($w * 0.08) . '" fill="none" style="' . $stroke . '"/>';
    };

    // The four ways in: a card with a round tile and two lines.
    $actions = '';
    foreach (array(10, 87, 164, 241) as $i => $x) {
        $actions .= '<g style="filter:var(--tsh)"><rect x="' . $x . '" y="104" width="69" height="18" rx="3" style="rx:var(--tr);fill:#fff;stroke:var(--tbc);stroke-width:var(--tbw)"/></g>'
            . '<circle cx="' . ($x + 10) . '" cy="113" r="5.5" style="fill:var(--tp);opacity:.14"/>'
            . '<circle cx="' . ($x + 10) . '" cy="113" r="2.2" style="fill:var(--tp)"/>'
            . '<rect x="' . ($x + 19) . '" y="108.5" width="' . (30 - $i * 3) . '" height="3" rx="1.5" fill="#1f2937"/>'
            . '<rect x="' . ($x + 19) . '" y="114.5" width="44" height="2" rx="1" fill="#cbd5e1"/>';
    }

    // The favourites: a square picture with a plate on it, the name and the
    // price on one line, a line of words.
    $dishes = '';
    foreach (array(10, 87, 164, 241) as $i => $x) {
        $dishes .= '<g style="filter:var(--tsh)"><rect x="' . $x . '" y="138" width="69" height="25" rx="3" style="rx:var(--tr);fill:#fff;stroke:var(--tbc);stroke-width:var(--tbw)"/></g>'
            . '<rect x="' . ($x + 3) . '" y="141" width="19" height="19" rx="2" style="fill:var(--ts);opacity:.22"/>'
            . '<circle cx="' . ($x + 12.5) . '" cy="150.5" r="6.5" fill="#fff"/>'
            . '<circle cx="' . ($x + 12.5) . '" cy="150.5" r="3.6" style="fill:var(--tp);opacity:' . (0.45 + $i * 0.12) . '"/>'
            . '<rect x="' . ($x + 26) . '" y="144" width="' . (24 - $i * 2) . '" height="3" rx="1.5" fill="#1f2937"/>'
            . '<rect x="' . ($x + 56) . '" y="144" width="10" height="3" rx="1.5" style="fill:var(--tp)"/>'
            . '<rect x="' . ($x + 26) . '" y="150.5" width="40" height="2" rx="1" fill="#cbd5e1"/>'
            . '<rect x="' . ($x + 26) . '" y="155" width="16" height="3.6" rx="1.8" style="fill:var(--ts);opacity:.25"/>';
    }

    return '<rect width="320" height="200" fill="#fff"/>'
        // the notice: a mark and the words; the sign-in on the right
        . '<rect width="320" height="7" fill="#f8fafc"/><rect y="6.6" width="320" height=".5" fill="#e5e7eb"/>'
        . '<circle cx="12" cy="3.5" r="1.4" style="fill:var(--tp)"/><rect x="16" y="2.6" width="58" height="1.8" rx=".9" fill="#94a3b8"/>'
        . '<rect x="276" y="2.6" width="14" height="1.8" rx=".9" fill="#94a3b8"/><rect x="294" y="1.6" width="16" height="3.8" rx="1.2" fill="none" style="stroke:var(--tp)" stroke-width=".6"/>'
        // header: the round brand mark with a cup, the name, the menu and the button
        . '<circle cx="16" cy="17" r="6" style="fill:var(--tp)"/>' . $cup(13, 14.6, 5.4, 'fill:#fff', 'stroke:#fff;stroke-width:.8')
        . '<rect x="26" y="14.5" width="34" height="5" rx="2" fill="#111827"/>'
        . '<rect x="104" y="15.8" width="14" height="2.4" rx="1.2" fill="#94a3b8"/><rect x="124" y="15.8" width="20" height="2.4" rx="1.2" fill="#94a3b8"/>'
        . '<rect x="150" y="15.8" width="18" height="2.4" rx="1.2" fill="#94a3b8"/><rect x="174" y="15.8" width="24" height="2.4" rx="1.2" fill="#94a3b8"/>'
        . '<rect x="204" y="15.8" width="16" height="2.4" rx="1.2" fill="#94a3b8"/><rect x="226" y="15.8" width="16" height="2.4" rx="1.2" fill="#94a3b8"/>'
        . '<rect x="262" y="11" width="48" height="12" rx="3" style="rx:var(--tbr);fill:var(--tp)"/><rect x="269" y="16" width="34" height="2" rx="1" fill="#fff"/>'
        . '<rect y="27.5" width="320" height=".6" fill="#e5e7eb"/>'
        // the hero on a soft band: the badge, the title, the words, two buttons, three marks
        . '<rect y="28" width="320" height="70" style="fill:var(--tp);opacity:.08"/>'
        . '<rect x="14" y="36" width="50" height="6" rx="3" fill="#fff"/><circle cx="19" cy="39" r="1.4" style="fill:var(--tp)"/><rect x="23" y="38.2" width="36" height="1.6" rx=".8" style="fill:var(--tp)"/>'
        . '<rect x="14" y="47" width="132" height="8" rx="2" fill="#111827"/><rect x="14" y="58" width="104" height="8" rx="2" fill="#111827"/>'
        . '<rect x="14" y="70" width="136" height="3" rx="1.5" fill="#94a3b8"/><rect x="14" y="75.5" width="118" height="3" rx="1.5" fill="#94a3b8"/>'
        . '<rect x="14" y="83" width="46" height="10" rx="3" style="rx:var(--tbr);fill:var(--tp)"/><rect x="21" y="87" width="32" height="2" rx="1" fill="#fff"/>'
        . '<rect x="64" y="83" width="46" height="10" rx="3" style="rx:var(--tbr);fill:#fff;stroke:var(--tp);stroke-width:.9"/><rect x="71" y="87" width="32" height="2" rx="1" style="fill:var(--tp)"/>'
        . '<circle cx="118" cy="88" r="1.6" style="fill:var(--tp)"/><rect x="122" y="87.2" width="24" height="1.6" rx=".8" fill="#94a3b8"/>'
        // the picture: a steaming cup on its saucer, and the opening hours card
        . '<g style="filter:var(--tsh)"><rect x="170" y="34" width="140" height="60" rx="4" style="rx:var(--tr);fill:var(--ts)"/></g>'
        . '<rect x="170" y="34" width="140" height="60" rx="4" style="rx:var(--tr);fill:var(--tp);opacity:.62"/>'
        . '<path d="M249 52 q-3 -4 0 -7 q3 -3 0 -7 M257 52 q-3 -4 0 -7 q3 -3 0 -7 M265 52 q-3 -4 0 -7 q3 -3 0 -7" fill="none" stroke="#fff" stroke-width="1.3" stroke-linecap="round" opacity=".75"/>'
        . $cup(240, 56, 34, 'fill:#fff;opacity:.92', 'stroke:#fff;stroke-width:2.4;opacity:.92')
        . '<rect x="232" y="79" width="54" height="3" rx="1.5" fill="#fff" opacity=".92"/>'
        . '<g style="filter:var(--tsh)"><rect x="176" y="66" width="50" height="22" rx="3" style="rx:var(--tr)" fill="#fff"/></g>'
        . '<circle cx="182" cy="71" r="1.6" fill="none" style="stroke:var(--tp)" stroke-width=".8"/><rect x="186" y="70" width="24" height="2" rx="1" fill="#1f2937"/>'
        . '<rect x="180" y="75.5" width="16" height="1.6" rx=".8" fill="#94a3b8"/><rect x="204" y="75.5" width="18" height="1.6" rx=".8" fill="#475569"/>'
        . '<rect x="180" y="79.5" width="14" height="1.6" rx=".8" fill="#94a3b8"/><rect x="204" y="79.5" width="18" height="1.6" rx=".8" fill="#475569"/>'
        . '<rect x="180" y="83.5" width="18" height="1.6" rx=".8" fill="#94a3b8"/><rect x="204" y="83.5" width="14" height="1.6" rx=".8" fill="#475569"/>'
        . $actions
        // the favourites' heading, its link and rule, and the cards
        . '<rect x="10" y="126" width="30" height="2" rx="1" style="fill:var(--tp)"/><rect x="10" y="129.5" width="62" height="4" rx="2" fill="#111827"/>'
        . '<rect x="270" y="130" width="40" height="2.4" rx="1.2" style="fill:var(--tp)"/><rect x="10" y="135" width="300" height=".6" fill="#e5e7eb"/>'
        . $dishes
        // the table band: a cup, the words and a light button
        . '<rect y="166" width="320" height="18" style="fill:var(--tp)"/>'
        . $cup(13, 171.5, 8, 'fill:#fff', 'stroke:#fff;stroke-width:1')
        . '<rect x="28" y="171.5" width="110" height="3.4" rx="1.7" fill="#fff"/><rect x="28" y="177" width="80" height="2" rx="1" fill="#fff" opacity=".65"/>'
        . '<rect x="206" y="170" width="44" height="10" rx="3" style="rx:var(--tbr)" fill="#fff"/><rect x="213" y="174" width="30" height="2" rx="1" style="fill:var(--tp)"/>'
        . '<rect x="256" y="170" width="44" height="10" rx="3" style="rx:var(--tbr)" fill="none" stroke="#fff" stroke-width=".8"/><rect x="263" y="174" width="30" height="2" rx="1" fill="#fff"/>'
        // the dark footer
        . '<rect y="184" width="320" height="16" fill="#212529"/>'
        . '<circle cx="14" cy="190" r="2.6" style="fill:var(--tp)"/><rect x="19" y="189" width="24" height="2.2" rx="1.1" fill="#f8fafc"/>'
        . '<rect x="10" y="195" width="60" height="1.6" rx=".8" fill="#6c757d"/>'
        . '<rect x="104" y="189" width="20" height="1.8" rx=".9" fill="#adb5bd"/><rect x="104" y="194" width="26" height="1.8" rx=".9" fill="#adb5bd"/>'
        . '<rect x="150" y="189" width="24" height="1.8" rx=".9" fill="#adb5bd"/><rect x="150" y="194" width="18" height="1.8" rx=".9" fill="#adb5bd"/>'
        . '<circle cx="216" cy="190" r="1.2" style="fill:var(--tp)"/><rect x="220" y="189" width="40" height="1.8" rx=".9" fill="#adb5bd"/>'
        . '<circle cx="216" cy="195" r="1.2" style="fill:var(--tp)"/><rect x="220" y="194" width="30" height="1.8" rx=".9" fill="#adb5bd"/>'
        . '<rect x="276" y="189" width="34" height="1.8" rx=".9" fill="#6c757d"/><rect x="284" y="194" width="26" height="1.8" rx=".9" fill="#6c757d"/>';
}

// The news site: the dark top bar, the masthead with the name, the search
// and the subscribe button, the sections bar in the palette's colour, the
// breaking strip, the lead grid (a large story and two beside it, their
// words on a dark gradient), the featured row, a section block with its
// coloured rule beside the most read box with outlined numbers, and the
// dark footer. Same variables as the home page drawing.
function _pg_design_thumb_news()
{
    // A lead story: a picture in the second colour, darkened towards its
    // foot, where the words sit.
    $lead = function ($x, $y, $w, $h) {
        return '<rect x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $h . '" rx="3" style="rx:var(--tr);fill:var(--ts);opacity:.9"/>'
            . '<rect x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $h . '" rx="3" style="rx:var(--tr)" fill="url(#pg-thumb-news-scrim)"/>';
    };

    // The featured row: a 3:2 picture, a kicker and two lines of headline.
    $featured = '';
    foreach (array(10, 87, 164, 241) as $i => $x) {
        $featured .= '<rect x="' . $x . '" y="118" width="70" height="14" rx="2" style="rx:var(--tr);fill:var(--ts);opacity:.25"/>'
            . '<rect x="' . $x . '" y="135" width="14" height="2" rx="1" style="fill:var(--tp)"/>'
            . '<rect x="' . $x . '" y="139" width="' . (60 - $i * 4) . '" height="2.6" rx="1.3" fill="#1f2937"/>'
            . '<rect x="' . $x . '" y="143.4" width="' . (40 + $i * 3) . '" height="2.6" rx="1.3" fill="#1f2937"/>';
    }

    // Two stories of the section block: a square picture and two lines.
    $rows = '';
    foreach (array(10, 106) as $x) {
        $rows .= '<rect x="' . $x . '" y="166" width="16" height="16" rx="2" style="rx:var(--tr);fill:var(--ts);opacity:.35"/>'
            . '<rect x="' . ($x + 20) . '" y="168" width="64" height="2.6" rx="1.3" fill="#1f2937"/>'
            . '<rect x="' . ($x + 20) . '" y="173" width="48" height="2" rx="1" fill="#94a3b8"/>';
    }

    // The most read box: three outlined numbers and their headlines.
    $ranks = '';
    foreach (array(163, 170.5, 178) as $i => $y) {
        $ranks .= '<circle cx="220" cy="' . $y . '" r="2.6" fill="none" style="stroke:var(--tp)" stroke-width=".9"/>'
            . '<rect x="226" y="' . ($y - 1.2) . '" width="' . (70 - $i * 8) . '" height="2.4" rx="1.2" fill="#1f2937"/>';
    }

    // The sections bar's links, the first marked current.
    $nav = '';
    foreach (array(0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10) as $i) {
        $nav .= '<rect x="' . (10 + $i * 26) . '" y="33" width="' . (14 + ($i * 3) % 7) . '" height="2" rx="1" fill="#fff"/>';
    }

    return '<defs><linearGradient id="pg-thumb-news-scrim" x1="0" y1="1" x2="0" y2="0">'
        . '<stop offset="0" stop-color="#000" stop-opacity=".85"/><stop offset=".5" stop-color="#000" stop-opacity=".45"/><stop offset="1" stop-color="#000" stop-opacity="0"/>'
        . '</linearGradient></defs>'
        . '<rect width="320" height="200" fill="#fff"/>'
        // the dark top bar: quick links on the left, the theme and the sign-in on the right
        . '<rect width="320" height="7" fill="#212529"/>'
        . '<rect x="10" y="2.6" width="22" height="1.8" rx=".9" fill="#adb5bd"/><rect x="36" y="2.6" width="18" height="1.8" rx=".9" fill="#adb5bd"/>'
        . '<rect x="276" y="1.6" width="10" height="3.8" rx="1.9" fill="#6c757d"/><rect x="290" y="1.6" width="20" height="3.8" rx="1.2" fill="none" stroke="#adb5bd" stroke-width=".6"/>'
        // the masthead: the name and its line, the search and the subscribe button
        . '<rect x="10" y="12" width="70" height="7" rx="1" fill="#111827"/><rect x="10" y="22" width="40" height="2" rx="1" fill="#94a3b8"/>'
        . '<rect x="196" y="13.5" width="70" height="9" rx="3" style="rx:var(--tr)" fill="#f1f5f9"/><circle cx="202" cy="18" r="1.8" fill="none" stroke="#94a3b8" stroke-width=".7"/>'
        . '<rect x="272" y="13" width="40" height="10" rx="3" style="rx:var(--tbr);fill:var(--tp)"/><rect x="280" y="17" width="24" height="2" rx="1" fill="#fff"/>'
        . '<rect y="28.4" width="320" height=".6" fill="#e5e7eb"/>'
        // the sections bar in the palette's colour
        . '<rect y="29" width="320" height="10" style="fill:var(--tp)"/>' . $nav
        . '<rect x="10" y="37" width="14" height="2" fill="#fff"/>'
        // the breaking strip: the red label and the moving headlines
        . '<rect x="10" y="40" width="30" height="6" rx="1" fill="#dc3545"/><rect x="15" y="42.2" width="20" height="1.6" rx=".8" fill="#fff"/>'
        . '<rect x="46" y="42" width="70" height="2" rx="1" fill="#475569"/><circle cx="121" cy="43" r=".9" fill="#94a3b8"/>'
        . '<rect x="126" y="42" width="84" height="2" rx="1" fill="#475569"/><circle cx="215" cy="43" r=".9" fill="#94a3b8"/>'
        . '<rect x="220" y="42" width="76" height="2" rx="1" fill="#475569"/>'
        . '<rect y="47" width="320" height=".6" fill="#e5e7eb"/>'
        // the lead grid: the large story with its badge, headline and summary, two beside it
        . $lead(10, 52, 196, 60)
        . '<rect x="16" y="86" width="18" height="3" rx="1" style="fill:var(--tp)"/>'
        . '<rect x="16" y="92" width="120" height="5" rx="1.5" fill="#fff"/><rect x="16" y="99" width="90" height="5" rx="1.5" fill="#fff"/>'
        . '<rect x="16" y="106.5" width="100" height="2" rx="1" fill="#fff" opacity=".7"/>'
        . $lead(212, 52, 98, 29) . '<rect x="217" y="74" width="70" height="3" rx="1.5" fill="#fff"/>'
        . $lead(212, 83, 98, 29) . '<rect x="217" y="105" width="60" height="3" rx="1.5" fill="#fff"/>'
        // the featured row
        . $featured
        // a section block: its title over a rule in the section's colour, and two stories
        . '<rect x="10" y="153" width="26" height="4" rx="1" fill="#c8302a"/>'
        . '<rect x="10" y="161" width="190" height=".6" fill="#e5e7eb"/><rect x="10" y="160" width="26" height="2" fill="#c8302a"/>'
        . $rows
        // the most read box
        . '<rect x="212" y="152" width="98" height="30" style="rx:var(--tr)" fill="#fff" stroke="#e5e7eb" stroke-width=".6"/>'
        . '<rect x="217" y="155" width="30" height="2.4" rx="1.2" fill="#111827"/>'
        . $ranks
        // the dark footer
        . '<rect y="184" width="320" height="16" fill="#212529"/>'
        . '<rect x="10" y="188.5" width="40" height="3" rx="1" fill="#f8fafc"/><rect x="10" y="194" width="60" height="1.6" rx=".8" fill="#6c757d"/>'
        . '<rect x="104" y="189" width="20" height="1.8" rx=".9" fill="#adb5bd"/><rect x="104" y="194" width="26" height="1.8" rx=".9" fill="#adb5bd"/>'
        . '<rect x="160" y="189" width="24" height="1.8" rx=".9" fill="#adb5bd"/><rect x="160" y="194" width="18" height="1.8" rx=".9" fill="#adb5bd"/>'
        . '<rect x="216" y="189" width="30" height="1.8" rx=".9" fill="#adb5bd"/><rect x="216" y="194" width="22" height="1.8" rx=".9" fill="#adb5bd"/>'
        . '<rect x="272" y="189" width="28" height="1.8" rx=".9" fill="#adb5bd"/><rect x="272" y="194" width="20" height="1.8" rx=".9" fill="#adb5bd"/>';
}

// The long-read magazine: a quiet top row with the subscribe button, the
// name centred over its line, the sections over a double rule, the cover
// (a picture beside a large title, with no words on the picture), the
// latest stories as three portrait cards, the editor's letter on a paper
// tint, and the footer. Every colour but the greys follows the palette, the
// paper as the template's own CSS mixes it. Same variables as the home page
// drawing.
function _pg_design_thumb_magazine()
{
    // The section links, centred.
    $nav = '';
    for ($i = 0; $i < 6; $i++) {
        $nav .= '<rect x="' . (87 + $i * 26) . '" y="36" width="16" height="2" rx="1" fill="#475569"/>';
    }

    // The latest: a 4:5 picture cut to the band, a kicker and two lines.
    $cards = '';
    foreach (array(12, 114, 216) as $i => $x) {
        $cards .= '<rect x="' . $x . '" y="124" width="92" height="34" rx="2" style="rx:var(--tr);fill:var(--ts);opacity:.25"/>'
            . '<rect x="' . $x . '" y="161" width="16" height="1.5" rx=".75" style="fill:var(--ts)"/>'
            . '<rect x="' . $x . '" y="164.5" width="' . (80 - $i * 6) . '" height="2.4" rx="1.2" fill="#1f2937"/>'
            . '<rect x="' . $x . '" y="168" width="' . (58 + $i * 5) . '" height="2.4" rx="1.2" fill="#1f2937"/>';
    }

    // The footer's link groups.
    $footer = '';
    foreach (array(12, 92, 172, 252) as $i => $x) {
        $footer .= '<rect x="' . $x . '" y="194.4" width="' . (28 - $i * 2) . '" height="1.2" rx=".6" fill="#adb5bd"/>'
            . '<rect x="' . $x . '" y="197.2" width="' . (18 + $i * 2) . '" height="1.2" rx=".6" fill="#adb5bd"/>';
    }

    return '<rect width="320" height="200" fill="#fff"/>'
        // the top row: quick links on the left, Subscribe on the right
        . '<rect x="12" y="3.25" width="14" height="1.5" rx=".75" fill="#94a3b8"/><rect x="30" y="3.25" width="14" height="1.5" rx=".75" fill="#94a3b8"/>'
        . '<rect x="48" y="3.25" width="14" height="1.5" rx=".75" fill="#94a3b8"/>'
        . '<rect x="288" y="1.5" width="22" height="5" rx="2" style="rx:var(--tbr);fill:var(--tp)"/>'
        . '<rect y="7.6" width="320" height=".4" fill="#e5e7eb"/>'
        // the name, centred, and its line
        . '<rect x="112" y="14" width="96" height="9" rx="4.5" fill="#111827"/>'
        . '<rect x="133" y="27" width="54" height="2" rx="1" fill="#94a3b8"/>'
        // the sections over the double rule
        . '<rect y="33.6" width="320" height=".4" fill="#e5e7eb"/>' . $nav
        . '<rect y="40.4" width="320" height=".8" fill="#111827"/><rect y="42.6" width="320" height="1.6" fill="#111827"/>'
        // the cover: the picture, then the kicker, the title, the standfirst and the byline beside it
        . '<rect x="12" y="50" width="170" height="68" rx="2" style="rx:var(--tr);fill:var(--ts);opacity:.35"/>'
        . '<rect x="192" y="56" width="26" height="2" rx="1" style="fill:var(--ts)"/>'
        . '<rect x="192" y="62" width="110" height="7" rx="1.5" fill="#111827"/><rect x="192" y="72" width="96" height="7" rx="1.5" fill="#111827"/>'
        . '<rect x="192" y="82" width="70" height="7" rx="1.5" fill="#111827"/>'
        . '<rect x="192" y="94" width="100" height="2" rx="1" fill="#64748b"/><rect x="192" y="99" width="100" height="2" rx="1" fill="#64748b"/>'
        . '<rect x="192" y="107" width="40" height="2" rx="1" fill="#64748b"/>'
        // the latest
        . $cards
        // the editor's letter on paper: the portrait and two lines
        . '<rect y="174" width="320" height="18" fill="#fff"/><rect y="174" width="320" height="18" style="fill:var(--ts);opacity:.06"/>'
        . '<circle cx="40" cy="183" r="7" style="fill:var(--ts);opacity:.4"/>'
        . '<rect x="54" y="179" width="120" height="3" rx="1.5" fill="#1f2937"/><rect x="54" y="185" width="90" height="2" rx="1" fill="#64748b"/>'
        // the footer
        . '<rect y="192" width="320" height="8" fill="#f1f3f5"/>' . $footer;
}

// The community forum: a header with the mark, the main links and the Start
// a Topic button; the tinted hero with the title, the search box and the
// forum's three numbers beside a large chat mark; the six board tiles, each
// with its icon; the latest topics, the pinned one on the tint, each with
// its board badge and its counts, beside a side box; and the footer. Same
// variables as the home page drawing.
function _pg_design_thumb_forum()
{
    // The forum's numbers: three small cards under the search.
    $stats = '';
    foreach (array(18, 64, 110) as $i => $x) {
        $stats .= '<rect x="' . $x . '" y="70" width="40" height="11" rx="2" style="rx:var(--tr);fill:#fff;stroke:var(--tbc);stroke-width:var(--tbw)"/>'
            . '<rect x="' . ($x + 4) . '" y="72.5" width="' . (14 + $i * 2) . '" height="3" rx="1" fill="#111827"/>'
            . '<rect x="' . ($x + 4) . '" y="77" width="20" height="1.6" rx=".8" fill="#94a3b8"/>';
    }

    // The boards: two rows of three tiles, an icon beside two lines each.
    $boards = '';
    foreach (array(98, 114) as $r => $y) {
        foreach (array(12, 114, 216) as $c => $x) {
            $boards .= '<g style="filter:var(--tsh)"><rect x="' . $x . '" y="' . $y . '" width="92" height="13" rx="2" style="rx:var(--tr);fill:#fff;stroke:var(--tbc);stroke-width:var(--tbw)"/></g>'
                . '<rect x="' . ($x + 3) . '" y="' . ($y + 2.5) . '" width="8" height="8" rx="2" style="rx:var(--tr);fill:var(--tp);opacity:.15"/>'
                . '<rect x="' . ($x + 5) . '" y="' . ($y + 4.5) . '" width="4" height="4" rx="1" style="fill:var(--tp)"/>'
                . '<rect x="' . ($x + 15) . '" y="' . ($y + 3.5) . '" width="' . (34 + (($r * 3 + $c) % 3) * 6) . '" height="2.6" rx="1.3" fill="#1f2937"/>'
                . '<rect x="' . ($x + 15) . '" y="' . ($y + 8) . '" width="58" height="1.8" rx=".9" fill="#94a3b8"/>';
        }
    }

    // The latest topics: a board badge, a title and a line, the counts on
    // the right; the first row is pinned, on the tint.
    $topics = '<rect x="12" y="141" width="194" height="11" style="fill:var(--tp);opacity:.07"/>';
    foreach (array(141, 152, 163, 174) as $i => $y) {
        $x = ($i === 0) ? 15 : 12;
        $topics .= '<rect x="' . $x . '" y="' . ($y + 1.8) . '" width="16" height="3" rx="1.5" style="fill:var(--tp);opacity:.3"/>'
            . '<rect x="' . ($x + 19) . '" y="' . ($y + 1.8) . '" width="' . (96 - $i * 9) . '" height="3" rx="1.2" fill="#1f2937"/>'
            . '<rect x="' . $x . '" y="' . ($y + 6.6) . '" width="' . (54 + $i * 6) . '" height="1.8" rx=".9" fill="#94a3b8"/>'
            . '<rect x="180" y="' . ($y + 2) . '" width="8" height="2.6" rx="1" fill="#1f2937"/><rect x="194" y="' . ($y + 2) . '" width="8" height="2.6" rx="1" fill="#1f2937"/>'
            . '<rect x="12" y="' . ($y + 10.6) . '" width="194" height=".5" fill="#e5e7eb"/>';
    }

    // The side box: a title and four topics waiting for an answer.
    $side = '<rect x="216" y="134" width="92" height="48" rx="2" style="rx:var(--tr);fill:#fff;stroke:var(--tbc);stroke-width:var(--tbw)"/>'
        . '<rect x="221" y="138.5" width="42" height="3" rx="1.2" fill="#111827"/>';
    foreach (array(146, 154, 162, 170) as $i => $y) {
        $side .= '<rect x="221" y="' . $y . '" width="' . (74 - $i * 7) . '" height="2.2" rx="1.1" fill="#1f2937"/>'
            . '<rect x="221" y="' . ($y + 3.6) . '" width="30" height="1.6" rx=".8" fill="#94a3b8"/>';
    }

    // The footer's link groups.
    $footer = '';
    foreach (array(12, 92, 172, 252) as $i => $x) {
        $footer .= '<rect x="' . $x . '" y="190" width="' . (26 - $i * 2) . '" height="1.6" rx=".8" fill="#94a3b8"/>'
            . '<rect x="' . $x . '" y="194" width="' . (18 + $i * 2) . '" height="1.4" rx=".7" fill="#cbd5e1"/>';
    }

    return '<rect width="320" height="200" fill="#fff"/>'
        // the header: the mark and the name, the main links (the current
        // one underlined), the theme, the sign-in and Start a Topic
        . '<rect x="12" y="6" width="10" height="10" rx="2.5" style="rx:var(--tr);fill:var(--tp)"/>'
        . '<path d="M14.6 9 h4.8 v3 h-2.6 l-1.4 1.2 v-1.2 h-0.8 z" fill="#fff"/>'
        . '<rect x="26" y="9" width="40" height="4.5" rx="2" fill="#111827"/>'
        . '<rect x="84" y="10" width="16" height="2.4" rx="1.2" fill="#475569"/><rect x="106" y="10" width="14" height="2.4" rx="1.2" fill="#475569"/>'
        . '<rect x="126" y="10" width="20" height="2.4" rx="1.2" fill="#475569"/><rect x="152" y="10" width="14" height="2.4" rx="1.2" fill="#475569"/>'
        . '<rect x="84" y="14.2" width="16" height=".9" style="fill:var(--tp)"/>'
        . '<circle cx="244" cy="11" r="3.4" fill="none" stroke="#94a3b8" stroke-width=".8"/>'
        . '<rect x="252" y="9.5" width="24" height="3" rx="1.5" fill="#94a3b8"/>'
        . '<rect x="282" y="5.5" width="28" height="11" rx="3" style="rx:var(--tbr);fill:var(--tp)"/><rect x="287" y="10" width="18" height="2" rx="1" fill="#fff"/>'
        . '<rect y="21.6" width="320" height=".6" fill="#e5e7eb"/>'
        // the hero on the tint: the kicker, the title, the line, the search and the numbers
        . '<rect y="22.2" width="320" height="64" style="fill:var(--tp);opacity:.07"/>'
        . '<rect x="18" y="29" width="24" height="2.2" rx="1.1" style="fill:var(--tp)"/>'
        . '<rect x="18" y="34" width="118" height="8" rx="2" fill="#111827"/>'
        . '<rect x="18" y="46" width="150" height="2.6" rx="1.3" fill="#64748b"/>'
        . '<rect x="18" y="53" width="168" height="12" rx="3" style="rx:var(--tr);fill:#fff;stroke:var(--tbc);stroke-width:var(--tbw)"/>'
        . '<rect x="23" y="58" width="60" height="2.2" rx="1.1" fill="#cbd5e1"/>'
        . '<rect x="188" y="53" width="18" height="12" rx="3" style="rx:var(--tbr);fill:var(--tp)"/>'
        . '<circle cx="196.4" cy="58.6" r="2.4" fill="none" stroke="#fff" stroke-width="1"/><path d="M198.2 60.4 l1.8 1.8" stroke="#fff" stroke-width="1" stroke-linecap="round"/>'
        . $stats
        // a large chat mark on the right of the hero
        . '<g style="filter:var(--tsh)"><rect x="236" y="32" width="58" height="34" rx="6" style="rx:var(--tr);fill:var(--tp)"/></g>'
        . '<path d="M246 66 v8 l8 -8 z" style="fill:var(--tp)"/>'
        . '<rect x="244" y="40" width="40" height="3" rx="1.5" fill="#fff" opacity=".85"/><rect x="244" y="47" width="32" height="3" rx="1.5" fill="#fff" opacity=".6"/>'
        . '<rect x="244" y="54" width="36" height="3" rx="1.5" fill="#fff" opacity=".6"/>'
        . '<rect y="86.2" width="320" height=".6" fill="#e5e7eb"/>'
        // the boards
        . '<rect x="12" y="91" width="48" height="4" rx="1.5" fill="#111827"/>'
        . $boards
        // the latest topics and the side box
        . '<rect x="12" y="134" width="56" height="4" rx="1.5" fill="#111827"/>'
        . $topics
        . $side
        // the footer
        . '<rect y="186" width="320" height="14" fill="#f1f3f5"/><rect y="186" width="320" height=".6" fill="#e5e7eb"/>'
        . $footer;
}
