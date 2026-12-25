<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2016–2025 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
// Creating a design is a design job: a content-level operator edits pages
// that already exist, they do not start new ones.
validate_area_access($user, 'designer');

include_once('liveform.class.php');
include_once('includes/designer_screen.php');

$liveform = new liveform('add_system_style');

$from_pages = (isset($_GET['from']) && $_GET['from'] === 'pages')
           || (isset($_POST['from']) && $_POST['from'] === 'pages')
           || ($liveform->field_in_session('from') && $liveform->get_field_value('from') === 'pages');

// Straight onto the canvas. ?start=import opens the file-import dialog on top
// of it, ?start=paste the paste-HTML box and ?start=canva the Sketch tool
// with the Canva start's pages; the choice is made on
// view_system_styles.php.
$start = (isset($_GET['start']) && is_string($_GET['start'])) ? $_GET['start'] : '';

// An import or a paste is asked the framework first, like a blank design:
// a project on another Bootstrap goes into a custom design, with its own
// files. A link without the answer (an old bookmark, a menu) goes to the
// question.
if (!$_POST && ($start === 'import' || $start === 'paste' || $start === 'document') && !isset($_GET['framework'])) {
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_system_styles.php?start=' . $start . ($from_pages ? '&from=pages' : ''));
    exit();
}

// The framework the new design is built on (view_system_styles.php asks, for
// an import or a paste too), or the template it starts from - a template
// brings its own framework.
$template = null;
if ($start === 'template') {
    $template = pg_design_template(isset($_GET['template']) ? $_GET['template'] : '');
    if (!$template) {
        $lf_view = new liveform('view_system_styles');
        $lf_view->add_error(lang('The template could not be found.'));
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_system_styles.php');
        exit();
    }
}
$framework = $template ? $template['framework']
                       : pg_design_framework_key(isset($_GET['framework']) ? $_GET['framework'] : '');
// The legacy key is given only by moving a classic style into the editor,
// never chosen for a blank design.
if (!$template && pg_design_framework_has($framework, 'legacy')) $framework = 'bootstrap5';

// The look and the palette chosen with the template (the template dialog
// sends them; ?look= may be empty for plain Bootstrap). A template opened
// without a choice wears the default look; a blank design starts plain.
$look = isset($_GET['look']) ? pg_design_look_key($_GET['look'])
                             : ($template ? pg_design_default_look() : '');
$palette = isset($_GET['palette']) ? pg_design_palette_key($_GET['palette']) : '';
// The start questions of the New design window (?answers=, JSON): the feel
// chooses the look, the other answers the variables the first save writes.
$sd_start_vars = null;
if (!$template && isset($_GET['answers']) && is_string($_GET['answers'])) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_variables.php');
    $sd_start_vars = pg_design_variables_start($_GET['answers'], $look, $palette);
    $look = $sd_start_vars['look'];
}
// ?start=figma&import=<id>: the pages a Figma import made in the New design
// window open as unsaved tabs, with its shared components and variables.
$sd_figma = null;
if ($start === 'figma' && isset($_GET['import']) && is_string($_GET['import'])) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/figma.php');
    $sd_figma = pg_figma_import_ready($_GET['import']);
    if ($sd_figma && $sd_figma['variables']['model']) {
        $sd_start_vars = array('look' => $look, 'model' => $sd_figma['variables']['model'], 'css' => $sd_figma['variables']['css']);
    }
    if ($sd_figma) unset($sd_figma['variables']);
}
// A new e-mail design wears the site's palette, so its canvas and the mail
// it sends are in the site's colours.
if ($start === 'email' && !isset($_GET['palette'])) $palette = pg_email_site_palette();

// One of the template's assets ('css', 'js', 'fonts', 'head',
// 'body_classes'), '' when it has none.
$tpl_asset = function ($key) use ($template) {
    return ($template && isset($template['assets'][$key]) && is_string($template['assets'][$key])) ? $template['assets'][$key] : '';
};
// The first save writes the template's inline assets and managed JSON
// files into the files directory under their names: one this site already
// uses gets a free name in the new design's lists, as
// pg_design_template_install() gives it, so no file of the site is
// overwritten.
$tpl_asset_list = function ($key) use ($tpl_asset) {
    return (string) pg_designer_asset_free_names($tpl_asset($key), 'pg_designer_asset_name_taken');
};

if (!$_POST) {
    if (isset($_SESSION['software']['liveforms']['add_system_style'][0]) == FALSE) {
        $liveform->add_fields_to_session();
        if (SOCIAL_NETWORKING == TRUE) {
            $liveform->assign_field_value('social_networking_position', 'bottom_left');
        }
        $liveform->assign_field_value('collection', 'a');
    }
    $liveform->assign_field_value('id', 0);
    $liveform->assign_field_value('send_to', '');

    // A new design: no style row yet, one blank page tab. The first save
    // creates both and sends the browser to the edit screen.
    pg_designer_screen_render(array(
        'mode'           => 'add',
        'style_id'       => 0,
        'style'          => array(
            'name'                              => '',
            'theme_id'                          => $liveform->get_field_value('theme_id'),
            'collection'                        => $liveform->get_field_value('collection'),
            'social_networking_position'        => $liveform->get_field_value('social_networking_position'),
            // A template brings its assets (a template made from a design
            // the design's, a shipped one its User Styles and fonts); the
            // editor's hidden fields carry them to the first save.
            'additional_body_classes'           => $tpl_asset('body_classes'),
            'style_head'                        => $tpl_asset('head'),
            'style_empty_cell_width_percentage' => '',
            'style_custom_css'                  => $tpl_asset_list('css'),
            'style_custom_js'                   => $tpl_asset_list('js'),
            'style_custom_fonts'                => $tpl_asset('fonts'),
            'last_modified_timestamp'           => 0,
            'last_modified_username'            => '',
            'framework'                         => $framework,
            'template'                          => $template ? $template['id'] : '',
            'template_version'                  => $template ? $template['version'] : '',
            'look'                              => $look,
            'palette'                           => $palette,
        ),
        'pages'          => array(),
        'active_page_id' => 0,
        'liveform'       => $liveform,
        'user'           => $user,
        'send_to'        => '',
        'from_pages'     => $from_pages,
        'delete_button'  => '',
        // The start questions' variables model and its stylesheet, or null.
        'start_variables' => ($sd_start_vars && $sd_start_vars['model']) ? $sd_start_vars : null,
        'auto_import'    => ($start === 'import'),
        'auto_paste'     => ($start === 'paste'),
        'start_document' => ($start === 'document'),
        // ?start=canva and ?start=describe: the Canva pages or the plan of
        // pages wait in this browser as sketch pages; the Prototype view
        // opens with the Sketch switch on.
        'auto_sketch'    => ($start === 'canva' || $start === 'describe'),
        // ?start=describe: the approved plan of pages is then made, one
        // page after the other (style_designer_siterun.js).
        'site_run'       => ($start === 'describe'),
        'figma'          => $sd_figma,
        'template'       => $template ? pg_design_template_summary($template) : null,
        // ?folder= from the design chooser: the first page's folder.
        'start_action'   => pg_designer_start_action($user, 0),
        // ?start=email: an e-mail design, its folder made on first use.
        'email_folder_id' => ($start === 'email') ? pg_email_designs_folder_id(true) : 0,
        // ?ready=<key>: the new e-mail design starts as that ready design,
        // the site's logo in its header;
        // ?copy=<page_id> as a copy of that page (a template's e-mail page or
        // a campaign's), when it is offered as one.
        'email_tree'      => ($start === 'email')
            ? ((isset($_GET['copy']) && is_scalar($_GET['copy']) && (int) $_GET['copy'] > 0)
                ? pg_email_design_copy_source((int) $_GET['copy'])
                : pg_email_ready_design_tree(isset($_GET['ready']) ? $_GET['ready'] : '', pg_email_site_logo()))
            : null,
    ));

    $liveform->remove_form();

} else {
    validate_token_field();
    $liveform->add_fields_to_session();

    pg_designer_screen_post_once(array(
        'mode'       => 'add',
        'style_id'   => 0,
        'liveform'   => $liveform,
        'user'       => $user,
        'from_pages' => $from_pages,
    ));
}
?>
