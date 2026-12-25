<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer's Design step: "What is this site for?" as chips that
 * filter the templates (the purposes of the site set-up journey, kept so the
 * first day does not ask again) beside a search box; the chosen template's
 * preview with its theme (four ready themes, the whole theme picker in a
 * dialog); the template tiles; "I will choose the
 * design later in the panel"; and a small link to the classic sample site.
 * What the form posts (design_template, its look and palette) is unchanged.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/install/design_index.php');

// The templates the step offers, keyed and ordered as pg_design_templates(),
// each thinned (pg_design_template_thin()) and with 'starter_kinds', the
// widget layouts its tile asks the editor's code for
// (pg_design_template_starter_kinds()): they come from the template's
// widgets, which a thinned template no longer has. A shipped template comes
// from the index (includes/install/design_index.php) while its files are the
// ones the index was built from, else from its own files, one at a time:
// including all of them does not fit PHP's default memory_limit of 128 MB
// without OPcache. $index: pg_install_design_index(), which null reads.
function pg_install_ui_design_templates($index = null)
{
    $templates = array();
    $files = glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php');
    $index = ($index === null) ? pg_install_design_index() : $index;

    foreach ($files ? $files : array() as $file) {
        $id = basename($file, '.php');

        if (isset($index[$id]['hash']) && ($index[$id]['hash'] === pg_install_design_index_hash($file))) {
            $template = pg_install_design_index_template($index[$id], $id);

            if ($template) {
                $templates[$id] = $template;
            }

            unset($template);
            continue;
        }

        $template = _pg_tpl_builtin_load($file);

        if ($template) {
            $templates[$template['id']] = pg_design_template_thin($template) + array('starter_kinds' => pg_design_template_starter_kinds($template, true));
        }

        unset($template);
        // A template read whole leaves circular references behind (some 4 MB
        // each), which an older PHP keeps past the limit.
        gc_collect_cycles();
    }

    $custom = array();
    _pg_tpl_add_custom($custom);

    foreach ($custom as $id => $template) {
        if (!isset($templates[$id])) {
            $templates[$id] = pg_design_template_thin($template) + array('starter_kinds' => pg_design_template_starter_kinds($template, true));
        }
    }

    _pg_tpl_sort($templates);

    return $templates;
}

// The purpose chips in the journey's order, each with its name, icon and how
// many templates it shows ($template_purposes: template id => purpose, ''
// for a template no purpose names). $cards: pg_launch_journey_purpose_cards().
// Pure.
function pg_install_ui_design_purposes($template_purposes, $cards)
{
    $counts = array_count_values(array_map('strval', array_values((array) $template_purposes)));
    $chips = array();

    foreach ($cards as $purpose => $card) {
        $chips[$purpose] = array(
            'name' => (string) $card['name'],
            'icon' => (string) $card['icon'],
            'count' => isset($counts[$purpose]) ? (int) $counts[$purpose] : 0,
        );
    }

    return $chips;
}

// The four ready themes the chosen template's block offers: its own pair
// first ($look, $palette: what picking the template wears), then the pairs
// it names (pg_design_template_pairs()), then the ready pairs
// (pg_design_theme_pairs()) until $limit; no pair twice. Pure.
function pg_install_ui_design_pairs($look, $palette, $template_pairs, $ready_pairs, $limit = 4)
{
    $pairs = array();
    $seen = array();
    $all = array_merge(array(array('look' => $look, 'palette' => $palette)), (array) $template_pairs, (array) $ready_pairs);

    foreach ($all as $pair) {
        if ((!is_array($pair)) || (!isset($pair['look'], $pair['palette'])) || (count($pairs) >= $limit)) {
            continue;
        }

        $key = (string) $pair['look'] . '|' . (string) $pair['palette'];

        if (isset($seen[$key])) {
            continue;
        }

        $seen[$key] = true;
        $pairs[] = array('look' => (string) $pair['look'], 'palette' => (string) $pair['palette']);
    }

    return $pairs;
}

// The chosen template's block above the tiles: its home page large, its
// name, page count and description, what it has, and the theme: the head
// line "Theme" with the worn pair's name, four ready-theme cards and "All
// themes", which opens the whole theme picker in a dialog. $fields: the
// hidden design_template_look and design_template_palette inputs. The cards
// are drawn by PGThemePicker (assets/js/pg_theme_picker.js) from $data, the
// JSON the page's script reads.
function pg_install_ui_design_chosen($fields, $data)
{
    return '<div class="pg-design-custom pg-design-chosen d-none" id="pg_design_custom">'
        . '<div class="pg-design-chosen-picture">'
        . '<div class="pg-design-frame" id="pg_design_frame_box">'
        . '<iframe id="pg_design_frame" title="' . h(lang('Preview')) . '" sandbox="allow-scripts" tabindex="-1"></iframe>'
        . '<div class="pg-design-frame-wait"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span>' . h(lang('Loading')) . '</div>'
        . '<a class="pg-design-frame-open" id="pg_design_tour_cover" href="#" target="_blank" rel="noopener" tabindex="-1" aria-hidden="true"></a>'
        . '<a class="pg-button pg-button-fill pg-button-sm pg-design-tour-link" id="pg_design_tour" href="#" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>' . h(lang('See all pages in a new tab')) . '</a>'
        . '</div>'
        . '</div>'
        . '<div class="pg-design-chosen-text">'
        . '<div class="pg-design-chosen-head">'
        . '<div class="pg-design-chosen-title"><i class="bi" id="pg_design_chosen_icon" aria-hidden="true"></i><span id="pg_design_chosen_name"></span> <span class="pg-pill pg-tone-gray" id="pg_design_chosen_pages"></span></div>'
        . '<span class="pg-seg" role="group" aria-label="' . h(lang('Preview')) . '">'
        . '<button type="button" class="pg-seg-item active" id="pg_design_desktop" title="' . h(lang('Desktop')) . '" aria-pressed="true"><i class="bi bi-display" aria-hidden="true"></i><span class="visually-hidden">' . h(lang('Desktop')) . '</span></button>'
        . '<button type="button" class="pg-seg-item" id="pg_design_mobile" title="' . h(lang('Mobile')) . '" aria-pressed="false"><i class="bi bi-phone" aria-hidden="true"></i><span class="visually-hidden">' . h(lang('Mobile')) . '</span></button>'
        . '</span>'
        . '</div>'
        . '<div class="pg-text-2 pg-design-chosen-description" id="pg_design_chosen_description"></div>'
        . '<details class="pg-design-chosen-more" id="pg_design_chosen_more">'
        . '<summary>' . h(lang('What this template has')) . '</summary>'
        . '<ul class="pg-design-points list-unstyled" id="pg_design_chosen_points"></ul>'
        . '</details>'
        . '<div class="pg-design-theme" role="group" aria-labelledby="pg_design_theme_label">'
        . $fields
        . '<div class="pg-design-theme-head"><span class="pg-field-label" id="pg_design_theme_label">' . h(lang('Theme')) . '</span><span class="pg-text-meta" id="pg_design_theme_name" aria-live="polite"></span></div>'
        . '<div class="pg-design-theme-cards" id="pg_design_theme_cards"></div>'
        . '<button type="button" class="pg-button pg-button-quiet pg-button-sm pg-design-theme-all" id="pg_design_theme_all" aria-haspopup="dialog"><i class="bi bi-grid" aria-hidden="true"></i>' . h(lang('All themes')) . '</button>'
        . '<script type="application/json" id="pg_design_theme_data">' . $data . '</script>'
        . '</div>'
        . '<div class="pg-field-help">' . h(lang('You can change both later in the editor, under Settings, Design, Theme.')) . '</div>'
        . '</div>'
        . '</div>';
}

// The Design step. $args: purposes (pg_install_ui_design_purposes()),
// purpose (the one chosen, '' for none), hidden (the posted hidden fields),
// theme_fields (the look and palette fields), theme_data (the theme
// picker's JSON, pg_install_ui_design_chosen()), tiles (the template tiles' markup), count (how many),
// selected (the design chosen: a template's id, 'later' or 'standard'),
// language (the language of step 1: not English, a line says the classic
// sample site is in English).
function pg_install_ui_design_step($args)
{
    $chips = '';

    foreach ($args['purposes'] as $purpose => $chip) {
        $pressed = ((string) $purpose === (string) $args['purpose']);

        $chips .= '<button type="button" class="pg-seg-item" data-pg-purpose="' . h($purpose) . '" aria-pressed="' . ($pressed ? 'true' : 'false') . '">'
            . '<i class="bi ' . h($chip['icon']) . '" aria-hidden="true"></i>' . h($chip['name'])
            . (($chip['count'] > 0) ? ' <span class="pg-seg-count">' . (int) $chip['count'] . '</span>' : '')
            . '</button>';
    }

    $later = ($args['selected'] === 'later');
    $standard = ($args['selected'] === 'standard');
    // The classic sample site is English whatever the language of step 1 (pg_install_classic_starter()).
    $english = (!isset($args['language']) || ((string) $args['language'] === '') || ((string) $args['language'] === 'en'));

    $body = '<div class="alert theme-secondary small d-flex gap-3 d-none" id="pg_design_only_starter">'
        . '<i class="bi bi-info-circle" aria-hidden="true"></i>'
        . '<div>' . h(lang('A design template can be used with a starter site only. A backup or a zip file is restored exactly as it was.')) . '</div>'
        . '</div>'
        . $args['hidden']
        . '<fieldset class="pg-install-purpose">'
        . '<legend class="pg-field-label" id="pg_purpose_label">' . h(lang('What is this site for?')) . '</legend>'
        . '<div class="pg-install-purpose-row">'
        . '<span class="pg-seg pg-seg-wrap" role="group" aria-labelledby="pg_purpose_label" aria-describedby="pg_purpose_help">' . $chips . '</span>'
        . '<label class="pg-input pg-input-sm pg-install-design-search"><i class="bi bi-search" aria-hidden="true"></i>'
        . '<input type="search" id="pg_design_search" autocomplete="off" placeholder="' . h(lang('Search templates')) . '" aria-label="' . h(lang('Search templates')) . '" aria-controls="pg_design_tiles"></label>'
        . '</div>'
        . '<div class="pg-field-help" id="pg_purpose_help">' . h(lang('Only the templates made for it are shown. "Set up your site" in the panel follows the answer and does not ask again.')) . '</div>'
        . '</fieldset>'
        . pg_install_ui_design_chosen($args['theme_fields'], $args['theme_data'])
        . '<div class="pg-install-design-head">'
        . '<span class="pg-group-label">' . h(lang('Templates')) . ' <span class="pg-group-label-count" id="pg_design_count">' . (int) $args['count'] . '</span></span>'
        . '<span class="pg-text-meta">' . h(lang('Click a template; its home page opens above.')) . '</span>'
        . '</div>'
        . '<div role="radiogroup" aria-label="' . h(lang('Templates')) . '">'
        . '<div class="pg-design-tiles" id="pg_design_tiles">' . $args['tiles'] . '</div>'
        . '<p class="pg-text-meta pg-design-filter-note" id="pg_design_filter_note" role="status" data-pg-none="' . h(lang('No template matches the search.')) . '" data-pg-all="' . h(lang('No template is made for this purpose yet; every template is shown.')) . '"></p>'
        . '<div class="pg-source pg-design pg-design-later' . ($later ? ' selected' : '') . '" id="pg_design_later" data-design="later">'
        . '<input type="radio" class="visually-hidden pg-choice-input" name="pg_design_choice" value="later" aria-labelledby="pg_design_name_later" aria-describedby="pg_design_line_later"' . ($later ? ' checked' : '') . '>'
        . '<span class="pg-radio" aria-hidden="true"></span>'
        . '<div class="pg-design-later-text">'
        . '<div class="pg-design-name" id="pg_design_name_later">' . h(lang('I will choose the design later in the panel')) . '</div>'
        . '<div class="pg-text-meta" id="pg_design_line_later">' . h(lang('The New design window of the panel starts one from a description, Figma, Canva, a document or a ZIP file, or from a template.')) . '</div>'
        . '</div>'
        . '</div>'
        . '<div class="pg-design-classic">'
        . '<button type="button" class="pg-button pg-button-ghost pg-button-sm pg-design pg-design-standard' . ($standard ? ' selected' : '') . '" id="pg_design_standard" data-design="standard" data-review="' . h(lang('Classic sample site')) . '" aria-pressed="' . ($standard ? 'true' : 'false') . '" aria-describedby="pg_design_classic_note pg_design_classic_english">'
        . '<i class="bi bi-box-seam" aria-hidden="true"></i><span class="pg-design-name">' . h(lang('Install with the classic sample site (advanced)')) . '</span></button>'
        . '<div class="pg-field-help pg-design-classic-note" id="pg_design_classic_note">' . h(lang('The starter site is installed with its own classic pages; they are not built in the Page Design Studio.')) . '</div>'
        . '<div class="pg-field-help' . ($english ? ' d-none' : '') . '" id="pg_design_classic_english">' . h(lang('The classic sample site is in English.')) . '</div>'
        . '</div>'
        . '</div>'
        . '<p class="pg-text-meta pg-design-template-note">' . h(lang('With a design template the site starts with its settings and the template\'s own content in the chosen language. The template\'s pages are published as a new design of the Page Design Studio and its home page becomes the home page of the site.')) . '</p>';

    return pg_install_ui_panel(4, lang('Design'), lang('How should the site look after the installation?'), $body, pg_install_ui_foot(true, true));
}
