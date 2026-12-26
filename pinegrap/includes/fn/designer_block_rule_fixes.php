<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Corrected rules of the visual designer's ready-made blocks, for designs
 * saved before the correction. A block's rule is copied into the design's
 * User Styles when the block is dropped (_sdEnsureBlockStyles() in
 * assets/js/style_designer.src.js) or a template is installed
 * (pg_designer_block_css()), and both leave a rule that is already there, so
 * that an operator's edit is kept. This module holds the old text of each
 * corrected rule; an upgrade step runs pg_designer_block_rule_fixes_run(),
 * which puts the block's rule of today in the place of a stored rule that
 * is byte for byte an old one.
 *
 * Only the upgrade needs it, so the step loads it, not functions.php.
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
 * The corrected rules: the rule's selector and every old text of it, as the
 * editor and pg_designer_block_css() wrote it into User Styles (on as many
 * lines as the source has, both write the same bytes; a text only one of
 * them wrote is one more entry of 'old'). The new text is not kept here: it
 * is read from the block's source, so a rule corrected twice goes straight
 * to its last text.
 *
 * 'with' names a rule, in a row above, that took over a part of this one: the
 * old text goes only where that rule's text of today is, or the part would be
 * lost beside a rule changed by hand.
 *
 * 'without' is a text of a design whose own rules need the old text: where it
 * stands in the same User Styles, the old text stays.
 *
 * A pull request that changes a block's rule adds the text it replaces, and
 * a step of the open version that calls the runner.
 *
 * @return array  rows array('selector' => '.pg-…', 'with' => '.pg-…' (optional), 'without' => string (optional), 'old' => array(string))
 */
function pg_designer_block_rule_fixes()
{
    return array(
        // The round numbers read on their disc in dark mode.
        array('selector' => '.pg-museum-no', 'old' => array(
            '.pg-museum-no { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; width: 2.25rem; height: 2.25rem; border-radius: 50%; background: var(--bs-primary); color: var(--bs-body-bg); font-weight: 700; font-variant-numeric: tabular-nums; }',
        )),
        // The plate is round whatever size its picture has; the lines take the palette's line shade.
        array('selector' => '.pg-restaurant-plate', 'old' => array(
            '.pg-restaurant-plate { width: min(100%, 30rem); aspect-ratio: 1 / 1; margin-inline: auto; padding: clamp(.75rem, 2.5vw, 1.5rem); border-radius: 50%; background-color: var(--bs-secondary-bg); box-shadow: 0 0 0 1px var(--bs-border-color), var(--bs-box-shadow-lg); } .pg-restaurant-plate img { display: block; width: 100%; aspect-ratio: 1 / 1; object-fit: cover; border-radius: 50%; } @media (min-width: 992px) { .pg-restaurant-plate { width: 115%; margin-inline: 0; } }',
        )),
        array('selector' => '.pg-restaurant-menu', 'old' => array(
            '.pg-restaurant-menu { outline: 1px solid var(--bs-border-color); outline-offset: -.75rem; } .pg-restaurant-menu .pg-restaurant-courses { margin: 0; padding: 0; list-style: none; } .pg-restaurant-menu .pg-restaurant-courses li::before { content: ""; display: block; width: 2.5rem; margin: 1.25rem auto; border-top: 1px solid var(--bs-primary); } .pg-restaurant-menu .pg-restaurant-price { font-variant-numeric: tabular-nums; }',
        )),
        array('selector' => '.pg-restaurant-counter', 'old' => array(
            '.pg-restaurant-counter .pg-restaurant-kitchen { padding: 1.5rem 1rem; border-radius: var(--bs-border-radius-xl) var(--bs-border-radius-xl) 0 0; background-color: var(--bs-secondary-bg); } @supports (background: color-mix(in srgb, red 50%, blue)) { .pg-restaurant-counter .pg-restaurant-kitchen { background: radial-gradient(ellipse 75% 130% at 50% 0%, color-mix(in srgb, var(--bs-primary) 35%, var(--bs-secondary-bg)), var(--bs-secondary-bg) 75%); } } .pg-restaurant-counter .pg-restaurant-bar { height: 1.25rem; border-radius: 0 0 var(--bs-border-radius-lg) var(--bs-border-radius-lg); background-color: var(--bs-primary); } .pg-restaurant-counter .pg-restaurant-seats { display: flex; justify-content: center; gap: clamp(.5rem, 3vw, 1.75rem); margin-top: 1rem; } .pg-restaurant-counter .pg-restaurant-seat { display: flex; align-items: center; justify-content: center; width: clamp(2rem, 9vw, 3.25rem); aspect-ratio: 1 / 1; border: 2px solid var(--bs-primary); border-radius: 50%; font-weight: 700; font-variant-numeric: tabular-nums; color: var(--bs-emphasis-color); background-color: var(--bs-body-bg); }',
        )),
        array('selector' => '.pg-restaurant-evening', 'old' => array(
            '.pg-restaurant-evening { margin: 0; padding: 0; list-style: none; border-top: 2px solid var(--bs-primary); } .pg-restaurant-evening li { display: grid; grid-template-columns: 3.5rem minmax(0, 1fr); gap: 1rem; align-items: baseline; padding: .75rem 0; border-bottom: 1px solid var(--bs-border-color); } .pg-restaurant-evening time { font-weight: 600; font-variant-numeric: tabular-nums; color: var(--bs-emphasis-color); }',
        )),
        // The card's inner frame and the ornament take the palette's line shade.
        array('selector' => '.pg-wedding-invite', 'old' => array(
            '.pg-wedding-invite { outline: 1px solid var(--bs-primary-border-subtle); outline-offset: -.75rem; } @media (min-width: 992px) { .pg-wedding-invite { margin-top: -8rem; } }',
        )),
        array('selector' => '.pg-wedding-rule', 'old' => array(
            '.pg-wedding-rule { display: flex; align-items: center; gap: .75rem; color: var(--bs-primary); } .pg-wedding-rule::before, .pg-wedding-rule::after { content: ""; flex: 1 1 0; border-top: 1px solid var(--bs-primary-border-subtle); }',
        )),
        // The film is dark in both modes, the frames and proofs keep 3 to 2, the line above the settings is as wide as their text.
        array('selector' => '.pg-photo-strip', 'old' => array(
            '.pg-photo-strip { position: relative; padding: 1.75rem .75rem; background: var(--bs-emphasis-color); color: var(--bs-body-bg); } .pg-photo-strip::before, .pg-photo-strip::after { content: ""; position: absolute; left: 0; right: 0; height: .5rem; background: repeating-linear-gradient(90deg, var(--bs-body-bg) 0 .75rem, transparent .75rem 1.5rem); opacity: .6; } .pg-photo-strip::before { top: .625rem; } .pg-photo-strip::after { bottom: .625rem; } .pg-photo-strip > ol > li { flex: 0 0 15rem; } .pg-photo-strip img { width: 100%; aspect-ratio: 3 / 2; object-fit: cover; background: var(--bs-secondary-bg); }',
        )),
        array('selector' => '.pg-photo-sheet', 'old' => array(
            '.pg-photo-sheet { display: grid; grid-template-columns: repeat(3, 1fr); gap: .5rem; padding: 1rem; background: var(--bs-tertiary-bg); border: 1px solid var(--bs-border-color); } .pg-photo-sheet > li { position: relative; } .pg-photo-sheet img { width: 100%; aspect-ratio: 3 / 2; object-fit: cover; background: var(--bs-secondary-bg); } .pg-photo-sheet .pg-photo-picked { outline: 3px solid var(--bs-primary); outline-offset: 2px; }',
        )),
        array('selector' => '.pg-photo-exif', 'old' => array(
            '.pg-photo-exif { font-variant-numeric: tabular-nums; border-top: 1px solid var(--bs-border-color); } .pg-photo-exif dd { font-family: var(--bs-font-monospace); }',
        )),
        // The number, the tick and the chosen tab read on the primary fill in dark mode.
        array('selector' => '.pg-campsite-marker', 'old' => array(
            '.pg-campsite-marker { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; width: 1.75rem; height: 1.75rem; border-radius: 50%; background: var(--bs-primary); color: var(--bs-body-bg); font-size: .8125rem; font-weight: 700; font-variant-numeric: tabular-nums; }',
            '.pg-campsite-marker { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; width: 1.75rem; height: 1.75rem; border-radius: 50%; background: var(--bs-primary); color: var(--pg-on-primary, var(--bs-body-bg)); font-size: .8125rem; font-weight: 700; font-variant-numeric: tabular-nums; }',
        )),
        // The Construction template lightens the primary under its stages in the dark theme, where white would not read.
        array('selector' => '.pg-cn-stages', 'without' => '.pcn-mark{--bs-primary:', 'old' => array(
            '.pg-cn-stages > li { position: relative; padding: 0 0 1.5rem 2.75rem; } .pg-cn-stages > li::before { content: ""; position: absolute; left: .875rem; top: 1.75rem; bottom: 0; border-left: 2px solid var(--bs-border-color); } .pg-cn-stages > li:last-child { padding-bottom: 0; } .pg-cn-stages > li:last-child::before { display: none; } .pg-cn-stages .pg-cn-dot { position: absolute; left: 0; top: 0; display: flex; align-items: center; justify-content: center; width: 1.75rem; height: 1.75rem; border-radius: 50%; border: 2px solid var(--bs-border-color); background: var(--bs-body-bg); color: var(--bs-secondary-color); } .pg-cn-stages .pg-cn-done .pg-cn-dot { border-color: var(--bs-primary); background: var(--bs-primary); color: var(--bs-body-bg); } .pg-cn-stages .pg-cn-now .pg-cn-dot { border-color: var(--bs-primary); color: var(--bs-primary); box-shadow: 0 0 0 .25rem rgba(var(--bs-primary-rgb), .2); }', /* @pg-site-output */
            '.pg-cn-stages > li { position: relative; padding: 0 0 1.5rem 2.75rem; } .pg-cn-stages > li::before { content: ""; position: absolute; left: .875rem; top: 1.75rem; bottom: 0; border-left: 2px solid var(--bs-border-color); } .pg-cn-stages > li:last-child { padding-bottom: 0; } .pg-cn-stages > li:last-child::before { display: none; } .pg-cn-stages .pg-cn-dot { position: absolute; left: 0; top: 0; display: flex; align-items: center; justify-content: center; width: 1.75rem; height: 1.75rem; border-radius: 50%; border: 2px solid var(--bs-border-color); background: var(--bs-body-bg); color: var(--bs-secondary-color); } .pg-cn-stages .pg-cn-done .pg-cn-dot { border-color: var(--bs-primary); background: var(--bs-primary); color: var(--pg-on-primary, var(--bs-body-bg)); } .pg-cn-stages .pg-cn-now .pg-cn-dot { border-color: var(--bs-primary); color: var(--bs-primary); box-shadow: 0 0 0 .25rem rgba(var(--bs-primary-rgb), .2); }', /* @pg-site-output */
        )),
        array('selector' => '.pg-appstudio-switch', 'old' => array(
            '.pg-appstudio-switch .pg-appstudio-stage { display: grid; } .pg-appstudio-switch .pg-appstudio-stage .pg-appstudio-phone { width: min(70vw, 18rem); } .pg-appstudio-switch .pg-appstudio-screen, .pg-appstudio-switch .pg-appstudio-note { grid-area: 1 / 1; opacity: 0; visibility: hidden; transition: opacity .45s ease, visibility .45s; } .pg-appstudio-switch:has(.pg-appstudio-pick-1:checked) .pg-appstudio-shows-1, .pg-appstudio-switch:has(.pg-appstudio-pick-2:checked) .pg-appstudio-shows-2, .pg-appstudio-switch:has(.pg-appstudio-pick-3:checked) .pg-appstudio-shows-3 { opacity: 1; visibility: visible; } .pg-appstudio-switch .pg-appstudio-tab:has(.btn-check:checked) .btn { color: var(--pg-on-primary, var(--bs-body-bg)); background-color: var(--bs-primary); border-color: var(--bs-primary); } .pg-appstudio-switch .pg-appstudio-tab:has(.btn-check:focus-visible) .btn { outline: 2px solid currentColor; outline-offset: 2px; } @media (prefers-reduced-motion: reduce) { .pg-appstudio-switch .pg-appstudio-screen, .pg-appstudio-switch .pg-appstudio-note { transition: none; } }',
        )),
        // The days off in the darker of the two quiet text colours.
        array('selector' => '.pg-clinic-rota', 'old' => array(
            '.pg-clinic-rota { min-width: 46rem; margin: 0; } .pg-clinic-rota th, .pg-clinic-rota td { padding: .85rem .75rem; vertical-align: middle; } .pg-clinic-rota thead th { text-align: center; font-size: .875em; color: var(--bs-secondary-color); border-bottom: 2px solid var(--bs-primary-border-subtle); } .pg-clinic-rota tbody th { min-width: 12rem; } .pg-clinic-rota td { text-align: center; } .pg-clinic-rota .pg-clinic-session { display: inline-flex; align-items: center; gap: .3rem; padding: .25rem .65rem; border-radius: 50rem; font-size: .8125em; font-weight: 600; background: var(--bs-primary-bg-subtle); color: var(--bs-primary-text-emphasis); } .pg-clinic-rota .pg-clinic-off { font-size: .8125em; color: var(--bs-tertiary-color); }',
        )),
        // The play button has a focus ring of its own.
        array('selector' => '.pg-filmstudio-scope', 'old' => array(
            '.pg-filmstudio-scope { position: relative; } .pg-filmstudio-scope .ratio { --bs-aspect-ratio: 41.84%; background-color: var(--bs-tertiary-bg); } .pg-filmstudio-scope .pg-filmstudio-play { position: absolute; top: 50%; left: 50%; z-index: 2; display: inline-flex; align-items: center; justify-content: center; width: 4.5rem; height: 4.5rem; padding: 0; font-size: 2rem; transform: translate(-50%, -50%); transition: transform .25s ease; box-shadow: 0 0 0 .5rem rgba(var(--bs-primary-rgb), .25); } .pg-filmstudio-scope .pg-filmstudio-play:hover, .pg-filmstudio-scope .pg-filmstudio-play:focus-visible { transform: translate(-50%, -50%) scale(1.12); } @media (prefers-reduced-motion: reduce) { .pg-filmstudio-scope .pg-filmstudio-play { transition: none; } }', /* @pg-site-output */
        )),
        // Each layer of the cake centres itself.
        array('selector' => '.pg-bakery-cake', 'old' => array(
            '.pg-bakery-cake { display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 7.5rem; padding-bottom: .375rem; border-bottom: 4px solid var(--bs-border-color); } .pg-bakery-cake .pg-bakery-layer { height: 3.25rem; border-top: .625rem solid var(--bs-primary); border-radius: .75rem .75rem .25rem .25rem; background-color: var(--bs-primary-bg-subtle); box-shadow: inset 0 -.5rem 0 var(--bs-secondary-bg); } .pg-bakery-cake .pg-bakery-d15 { width: 60%; } .pg-bakery-cake .pg-bakery-d20 { width: 80%; } .pg-bakery-cake .pg-bakery-d25 { width: 100%; }',
        )),
        // An area has its dashed border outside a plot too: it moved from the plot's rule to the area's.
        array('selector' => '.pg-campsite-area', 'old' => array(
            '.pg-campsite-area { display: flex; align-items: center; justify-content: center; font-size: .8125rem; font-weight: 600; }',
        )),
        array('selector' => '.pg-campsite-plot', 'with' => '.pg-campsite-area', 'old' => array(
            '.pg-campsite-plot { background: var(--bs-success-bg-subtle); border: 2px dashed var(--bs-success-border-subtle); border-radius: var(--bs-border-radius-lg); } .pg-campsite-plot .pg-campsite-area { border: 1px dashed var(--bs-success-text-emphasis); border-radius: var(--bs-border-radius); color: var(--bs-success-text-emphasis); }',
        )),
        // The stage picture keeps its 4 to 3 shape: its height attribute no longer wins over the ratio.
        array('selector' => '.pg-theatre-stage', 'old' => array(
            '.pg-theatre-stage { position: relative; overflow: hidden; border-radius: var(--bs-border-radius-lg) var(--bs-border-radius-lg) 0 0; background-color: var(--bs-secondary-bg); box-shadow: 0 0 0 1px var(--bs-border-color), var(--bs-box-shadow-lg); } .pg-theatre-stage img { display: block; width: 100%; aspect-ratio: 4 / 3; object-fit: cover; } .pg-theatre-stage .pg-theatre-pelmet { position: absolute; z-index: 2; inset: 0 0 auto 0; height: 12%; background-color: var(--bs-primary); border-bottom: 3px solid var(--bs-emphasis-color); } .pg-theatre-stage .pg-theatre-drape { position: absolute; z-index: 1; top: 0; bottom: 0; width: 18%; background-color: var(--bs-primary); background-image: repeating-linear-gradient(90deg, transparent 0 .9rem, var(--bs-primary-border-subtle) .9rem 1.4rem, transparent 1.4rem 2.2rem); } @supports (color: color-mix(in srgb, red 50%, blue)) { .pg-theatre-stage .pg-theatre-drape { background-image: repeating-linear-gradient(90deg, transparent 0 .9rem, color-mix(in srgb, var(--bs-body-bg) 28%, transparent) .9rem 1.4rem, transparent 1.4rem 2.2rem); } } .pg-theatre-stage .pg-theatre-drape-start { left: 0; border-bottom-right-radius: 70% 12%; } .pg-theatre-stage .pg-theatre-drape-end { right: 0; border-bottom-left-radius: 70% 12%; } .pg-theatre-lights { display: flex; justify-content: space-evenly; padding: .6rem 1rem; border-radius: 0 0 var(--bs-border-radius-lg) var(--bs-border-radius-lg); background-color: var(--bs-tertiary-bg); box-shadow: 0 0 0 1px var(--bs-border-color); } .pg-theatre-lights .pg-theatre-lamp { width: .6rem; aspect-ratio: 1 / 1; border-radius: 50%; background-color: var(--bs-warning); box-shadow: 0 -.35rem .9rem .15rem var(--bs-warning-border-subtle); }',
        )),
        // The play sign reads on the primary fill in dark mode without a palette too.
        array('selector' => '.pg-courses-play', 'old' => array(
            '.pg-courses-play { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; pointer-events: none; } .pg-courses-play span { display: inline-flex; align-items: center; justify-content: center; width: 4.5rem; height: 4.5rem; border-radius: 50%; font-size: 2rem; background: var(--bs-primary); color: var(--pg-on-primary, var(--bs-body-bg)); box-shadow: var(--bs-box-shadow); }',
        )),
        // A place card is never wider than its list: a narrow phone with a large text size.
        array('selector' => '.pg-map-list', 'old' => array(
            '.pg-map-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); gap: 1rem; padding: 0; margin: 0; list-style: none; } .pg-map-list .pg-map-card { padding: 1rem; border: var(--bs-border-width) solid var(--bs-border-color); border-radius: var(--bs-border-radius-lg); background: var(--bs-body-bg); }',
        )),
        // The bar's fill keeps the track open where a theme file sets its height to auto.
        array('selector' => '.pg-progress-8', 'old' => array(
            '.pg-progress-8 { height: 8px; }',
        )),
        array('selector' => '.pg-scroll-progress', 'old' => array(
            ".pg-scroll-progress { --bs-progress-height: .25rem; z-index: 1035; }\n.pg-scroll-progress .progress-bar { transition: none; }",
        )),
    );
}

/**
 * Old rule text → array('today' => the block's rule of today, 'with' => the
 * text that has to be there too, or '', 'without' => the text that must not be
 * there, or ''). A rule the sources no longer have is
 * left out, and so is an old text that is the rule of today again.
 */
function pg_designer_block_rule_fixes_map()
{
    static $map = null;

    if ($map !== null) {
        return $map;
    }

    $map = array();
    $source = _pg_designer_block_css_source();

    foreach (pg_designer_block_rule_fixes() as $row) {
        $name = substr($row['selector'], 1);
        $today = isset($source['rules'][$name]) ? $source['rules'][$name] : '';

        if ($today === '') {
            continue;
        }

        $with = '';

        if (isset($row['with'])) {
            $with_name = substr($row['with'], 1);
            $with = isset($source['rules'][$with_name]) ? $source['rules'][$with_name] : '';
        }

        foreach ($row['old'] as $old) {
            if ($old !== $today) {
                $map[$old] = array('today' => $today, 'with' => $with, 'without' => isset($row['without']) ? $row['without'] : '');
            }
        }
    }

    return $map;
}

/**
 * User Styles with every old block rule replaced. A rule counts only as the
 * writers left it: the whole line, at the top level of the stylesheet, not
 * in a comment or a string and not the end of a selector list begun on a
 * line above. Anything else was written by hand and stays.
 *
 * @return string
 */
function pg_designer_block_rule_fixes_css($css)
{
    $css = (string) $css;

    foreach (pg_designer_block_rule_fixes_map() as $old => $fix) {
        if ($fix['with'] !== '' && strpos($css, $fix['with']) === false) {
            continue;
        }

        if ($fix['without'] !== '' && strpos($css, $fix['without']) !== false) {
            continue;
        }

        $today = $fix['today'];
        $length = strlen($old);
        $from = 0;

        while (($at = strpos($css, $old, $from)) !== false) {
            $from = $at + $length;
            $next = substr($css, $from, 2);

            if (($at > 0 && $css[$at - 1] !== "\n")
                || ($next !== '' && $next[0] !== "\n" && $next !== "\r\n")) {
                continue;
            }

            // Comments and strings blanked, at the same offsets.
            $mask = pg_theme_vars_mask($css);

            if ($mask[$at] !== '.') {
                continue;
            }

            $before = rtrim(substr($mask, 0, $at));

            if (($before !== '' && strpos('};', substr($before, -1)) === false)
                || substr_count($before, '{') !== substr_count($before, '}')) {
                continue;
            }

            $css = substr($css, 0, $at) . $today . substr($css, $from);
            $from = $at + strlen($today);
        }
    }

    return $css;
}

/**
 * A design's asset list (style.style_custom_css) with the old rules of its
 * User Styles entries replaced, or null when nothing changes.
 */
function pg_designer_block_rule_fixes_assets_json($json)
{
    return pg_theme_vars_upgrade_assets_json($json, 'pg_designer_block_rule_fixes_css');
}

/**
 * The same for a design template made from a design
 * (design_template.template_json, its assets.css list).
 */
function pg_designer_block_rule_fixes_template_json($json)
{
    return pg_theme_vars_upgrade_template_json($json, 'pg_designer_block_rule_fixes_css');
}

/**
 * The upgrade's walk over every place that serves a stored User Styles
 * entry without the editor: the designs, the per-page copy designs saved
 * before 2026.4.4 still render from, and the design templates made from a
 * design. Data only, called by an upgrade step (the install_* helpers are
 * the upgrade runner's). A row without an old rule is read, not written, so
 * it can run any number of times and by any number of steps.
 */
function pg_designer_block_rule_fixes_run()
{
    // Kept in memory for the next pass of the same request, so the walk moves
    // on even where data/temp cannot be written.
    static $progress = null;

    $saved = null;

    if ($progress === null) {
        $progress = array();
        $saved = @json_decode((string) @file_get_contents(pg_designer_block_rule_fixes_progress_file()), true);
    }

    // A file older than ten minutes belongs to a run that was given up on:
    // the rows may have been restored from a backup since.
    if (is_array($saved) && isset($saved['time'], $saved['rows']) && is_array($saved['rows']) && (time() - (int) $saved['time']) < 600) {
        foreach ($saved['rows'] as $key => $row) {
            if (is_array($row) && isset($row['last'], $row['changed'])) {
                $progress[(string) $key] = array('last' => (int) $row['last'], 'changed' => (int) $row['changed']);
            }
        }
    }

    $designs = pg_designer_block_rule_fixes_rows($progress, 'style', 'style_id', 'style_custom_css', 'pg_designer_block_rule_fixes_assets_json');
    $pages = pg_designer_block_rule_fixes_rows($progress, 'page', 'page_id', 'page_custom_css', 'pg_designer_block_rule_fixes_assets_json');
    $templates = pg_designer_block_rule_fixes_rows($progress, 'design_template', 'id', 'template_json', 'pg_designer_block_rule_fixes_template_json');

    @unlink(pg_designer_block_rule_fixes_progress_file());
    $progress = null;

    if (($designs + $pages + $templates) === 0) {
        install_skipped('Visual designer: no saved design keeps the old style rule of a corrected ready-made block.');
        return;
    }

    install_ran('Visual designer: the corrected style rules of the ready-made blocks were put into saved designs that still had the old ones (designs: ' . $designs . ', pages: ' . $pages . ', design templates: ' . $templates . '). A rule changed by hand was left as it is.');
}

/**
 * One table's rows with a User Styles entry, one at a time in id order (a
 * design's assets can be megabytes), each rewritten when $rewrite gives a
 * new text. Past the pass budget the place reached is written to the
 * progress file and the version pauses; the next pass goes on after it.
 *
 * @return int  rows rewritten, in this pass and the ones before it
 */
function pg_designer_block_rule_fixes_rows(&$progress, $table, $id_column, $column, $rewrite)
{
    if (!install_table_exists($table) || !install_column_exists($table, $column)) {
        return 0;
    }

    $key = $table . '.' . $column;

    if (!isset($progress[$key])) {
        $progress[$key] = array('last' => 0, 'changed' => 0);
    }

    while (true) {
        $row = db_item(
            "SELECT `$id_column` AS id, `$column` AS value FROM `$table`
            WHERE (`$id_column` > '" . (int) $progress[$key]['last'] . "') AND (`$column` LIKE '%user-styles%')
            ORDER BY `$id_column`
            LIMIT 1");

        if (!$row) {
            break;
        }

        $progress[$key]['last'] = (int) $row['id'];
        $new = $rewrite((string) $row['value']);

        if (is_string($new) && $new !== (string) $row['value']) {
            db("UPDATE `$table` SET `$column` = '" . e($new) . "' WHERE `$id_column` = '" . (int) $row['id'] . "'");

            // Steps that run again at the version the site already had
            // (another beta build, a repair) leave the page cache's key as it
            // was, so a stored page would keep the old rule. Raised at a
            // table's first change, so a pass cut short has done it too; until
            // the steps end, pages are stored under the version before.
            if (($progress[$key]['changed'] === 0) && function_exists('pg_page_cache_bump')) {
                pg_page_cache_bump();
            }

            $progress[$key]['changed']++;
        }

        if (install_pass_seconds() >= install_pause_budget()) {
            $file = pg_designer_block_rule_fixes_progress_file();

            if (!is_dir(dirname($file))) {
                @mkdir(dirname($file), 0755, true);
            }

            @file_put_contents($file, json_encode(array('time' => time(), 'rows' => $progress)), LOCK_EX);

            install_pause('Visual designer: putting the corrected block rules into saved designs, ' . $table . ' up to id ' . (int) $row['id'] . '.');
        }
    }

    return $progress[$key]['changed'];
}

/**
 * Where the walk got to when a pass ran out of time. Named after the
 * database, as the upgrade lock is: sites can share one software directory.
 */
function pg_designer_block_rule_fixes_progress_file()
{
    $database = defined('DB_DATABASE') ? DB_DATABASE . '@' . (defined('DB_HOST') ? DB_HOST : '') : (string) db_value("SELECT DATABASE()");

    return PG_FUNCTIONS_DIR . '/data/temp/upgrade_block_rule_fixes_' . md5($database) . '.json';
}
