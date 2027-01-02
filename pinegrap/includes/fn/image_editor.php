<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The image editor's page side: the labels it shows, where its script and
 * stylesheet are, and the small inline loader behind window.pgImageEditor.
 *
 * A screen that may open the editor prints pg_image_editor_includes() once.
 * That costs one inline script: the editor's own files (the
 * pg_image_editor.min.js bundle and its stylesheet) are fetched the first
 * time pgImageEditor.open() is called, so a page where nobody edits a
 * picture never downloads them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The labels and actions of the 3D drawings part.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_layer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_things.php');

/**
 * The parts of the editor that keep their own labels: the core, then each
 * tool beside its script (assets/js/pg_image_editor_<part>.js), in the
 * bundle's order. Each part's labels are pg_image_editor_strings_<part>(), at
 * the end of this file.
 *
 * @return array part names
 */
function pg_image_editor_parts()
{
    return array('core', 'crop', 'adjust', 'layers', 'draw', 'fill', 'text', 'sticker', 'redact', 'area', 'versions', 'artboard', 'texture', 'glass', 'langview', 'langtexts', 'export', 'vector', 'svg', 'svgpictures', 'motion', 'tracks', 'sound', 'keyframes', 'render', 'scenes', 'present', 'access', 'record', 'follow', 'fonts', 'textstyles', 'glyph', 'elements', 'tabler', 'starts', 'resize', 'looks', 'frames', 'unsplash', 'openverse', 'layercrop', 'layeradjust', 'data', 'warp', 'puppet', 'outline', 'builder', 'video', 'clip', 'mix', 'upload', 'phone', 'colors', 'actions', 'assistant', 'notes', 'assistlive', 'shadow', 'drawing3d', 'drawing3dhand', 'drawing3dloop', 'drawing3dturning', 'light', 'style', 'menu', 'lock');
}

/**
 * Every label of the editor, by the key the script asks for. The script holds
 * no text of its own, so the panel's language reaches it through lang() here
 * and tools/check_lang.php sees each key. A key belongs to one part
 * (tests/image_editor_includes_test.php).
 *
 * @return array key => translated text
 */
function pg_image_editor_strings()
{
    $strings = array();

    // Loaded only where the editor is: every request loads this file.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_hand.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_turning.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_loop.php');

    foreach (pg_image_editor_parts() as $part) {
        $strings = array_merge($strings, call_user_func('pg_image_editor_strings_' . $part));
    }

    return $strings;
}

/**
 * The core's labels: the dialog, the top bar, the rail's tool names, the
 * view, saving, and the words the tools share (Reset, Apply, Width).
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_core()
{
    return array(
        'dialog'         => lang('Artifact Canvas'),
        'newImage'       => lang('New image'),
        'newPresentation' => lang('New presentation'),
        'presentationName' => lang('Untitled presentation'),
        'close'          => lang('Close'),
        'undo'           => lang('Undo'),
        'redo'           => lang('Redo'),
        'save'           => lang('Save'),
        'saveCopy'       => lang('Save as a copy'),
        'moreSave'       => lang('More save options'),
        // The main button's menu (M.sendMenu()) and its channel list.
        'sendOther'      => lang('Send to another channel…'),
        'sendChannel'    => lang('Send to a channel as a canvas…'),
        'download'       => lang('Download'),
        'sendFind'       => lang('Find a channel'),
        'sendLoading'    => lang('Finding your channels…'),
        'sendNone'       => lang('There is no channel you can write in.'),
        'sendError'      => lang('The canvas could not be sent.'),
        'sendSent'       => lang('The canvas was sent to {name}.'),
        // Save to Files from a channel's canvas: the folder window.
        'savePicture'    => lang('Save to Files as a picture'),
        'saveVideo'      => lang('Save to Files as a video'),
        'filesFolder'    => lang('Folder'),
        'filesLoading'   => lang('Finding your folders…'),
        'filesNone'      => lang('There is no folder you can save into.'),
        'filesError'     => lang('The folders could not be loaded.'),
        'filesNext'      => lang('Next'),
        'filesSaved'     => lang('Saved to Files > {folder}'),
        'filesOpen'      => lang('Open in Files'),
        'saving'         => lang('Saving…'),
        // Save leaves the canvas open: the line over the stage says it.
        'saved'          => lang('Saved'),
        'saveError'      => lang('The image could not be saved.'),
        'saveTooLarge'   => lang('This is larger than the server takes, so nothing was saved. Take out some pictures or use smaller ones, then try again.'),
        // A new canvas sent before anything was put on it.
        'canvasEmpty'    => lang('The canvas is empty. Add something to it first.'),
        'done'           => lang('Done'),
        'cancel'         => lang('Cancel'),
        'fullscreen'     => lang('Full screen'),
        'help'           => lang('Help'),
        'exitFullscreen' => lang('Exit full screen'),
        'zoomIn'         => lang('Zoom in'),
        'zoomOut'        => lang('Zoom out'),
        'zoomFit'        => lang('Fit to screen'),
        'zoomActual'     => lang('Actual size'),
        'percent'        => lang('{var:1}%'),
        'tools'          => lang('Tools'),
        'layers'         => lang('Layers'),
        'selection'      => lang('Selection'),
        'closePanel'     => lang('Close the panel'),
        'customColor'    => lang('Custom color'),
        'colorTransparent' => lang('Transparent'),
        'colorWhite'     => lang('White'),
        'colorBlack'     => lang('Black color'),
        'colorRed'       => lang('Red'),
        'colorOrange'    => lang('Orange'),
        'colorYellow'    => lang('Yellow'),
        'colorGreen'     => lang('Green'),
        'colorBlue'      => lang('Blue'),
        'colorPurple'    => lang('Purple'),
        'loading'        => lang('Opening the image…'),
        'loadError'      => lang('The image could not be opened.'),
        'tryAgain'       => lang('Try again'),
        'unsavedTitle'   => lang('Close without saving?'),
        'unsavedText'    => lang('Your changes to this image will be lost.'),
        'keepEditing'    => lang('Keep editing'),
        'discard'        => lang('Close without saving'),
        'hintView'       => lang('Hold Space or the middle button and drag to move the view. Ctrl and the wheel zoom.'),
        'tool_select'    => lang('Select'),
        'tool_crop'      => lang('Crop'),
        'tool_adjust'    => lang('Adjust'),
        'tool_draw'      => lang('Draw'),
        'tool_text'      => lang('Text'),
        'tool_redact'    => lang('Redact'),
        'tool_sticker'   => lang('Sticker'),
        'tool_frame'     => lang('Frame'),
        'tool_vector'    => lang('Vector'),
        'tool_scissors'  => lang('Scissors'),
        'tool_warp'      => lang('Warp'),
        'tool_puppet'    => lang('Free deformation'),
        'tool_builder'   => lang('Shape builder'),
        'tool_area'      => lang('Select area'),
        'tool_artboard'  => lang('Canvas'),
        'tool_photo'     => lang('Photo'),
        'tool_photos'    => lang('Photos'),
        'tool_vectors'   => lang('Vector'),
        'mode_vector'    => lang('Pen'),
        'railMode'       => lang('Mode'),
        'tool_image'     => lang('Image'),
        'tool_export'    => lang('Export'),
        'tool_arrow'     => lang('Arrow'),
        'tool_line'      => lang('Line'),
        'tool_rect'      => lang('Rectangle'),
        'tool_ellipse'   => lang('Ellipse'),
        'tool_pen'       => lang('Pen'),
        'reset'          => lang('Reset'),
        'apply'          => lang('Apply'),
        'width'          => lang('Width'),
        'height'         => lang('Height'),
    );
}

/**
 * The editor's stylesheet: the minified copy when the site runs minified and
 * the copy is there, else the source (as pg_js_bundle_files() chooses for
 * scripts), versioned by its modification time.
 *
 * @return string URL
 */
function pg_image_editor_style_url()
{
    // One source (includes/asset_lists/css/pg_image_editor.txt), so one address.
    $urls = pg_css_bundle_urls('assets/css/pg_image_editor.min.css');

    return isset($urls[0]) ? $urls[0] : '';
}

function pg_image_editor_decimal()
{
    $separators = function_exists('pg_number_separators') ? pg_number_separators() : array();

    return isset($separators['decimal']) ? $separators['decimal'] : '.';
}

/**
 * Whether the texts of a picture saved into Files are translated here: the
 * versions and the translation's tables are in place and the site has a
 * target language written left to right, the only ones a picture is drawn in.
 * A site of one language is answered from pg_tr_languages() alone.
 *
 * @return bool
 */
function pg_image_editor_text_languages()
{
    if (count(pg_tr_languages()) === 0) {
        return false;
    }

    pg_picture_load();

    return pg_file_versions_ready() && pg_picture_tr_ready() && pg_picture_tr_store_ready() && (count(pg_picture_tr_languages()) > 0);
}

/**
 * What the loader and the editor read from window.pgImageEditorConfig.
 *
 * @return array
 */
function pg_image_editor_config()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

    return array(
        'scripts' => pg_js_bundle_urls('assets/js/pg_image_editor.min.js'),
        'style'   => pg_image_editor_style_url(),
        'strings' => pg_image_editor_strings(),
        // The document head's words (pg_doc_head.js rides in the bundle).
        'docHead' => pg_doc_head_words(),
        // The decimal separator of the panel's language, for the figures the
        // editor writes (docs/memory/ui/panel-script-number-format.md).
        'decimal' => pg_image_editor_decimal(),
        // Where it opens and saves files, and the session's token for it.
        'api'     => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/image_editor_api.php',
        'token'   => isset($_SESSION['software']['token']) ? (string) $_SESSION['software']['token'] : '',
        // Without Imagick the browser sends the colour step done.
        'serverColor' => class_exists('Imagick'),
        // The Sticker tool's icons: the font and its name => code point map.
        'icons'   => pg_image_editor_icon_urls(),
        // Whether the site draws pictures in other languages: the Text
        // tool's note says so (M.textsTranslated()).
        'textLanguages' => pg_image_editor_text_languages(),
        // The Text panel's font pairs, read when the panel first opens.
        'fontPairs' => pg_image_editor_font_pairs_url(),
        // The Sticker tool's element sets, read when the panel first opens.
        'elements' => pg_image_editor_elements_url(),
        // The Layouts chip's grids, read when that chip is first picked.
        'layouts' => pg_image_editor_layouts_url(),
        // The Sticker tool's Tabler Icons, read when that set is first picked.
        'tabler' => pg_image_editor_tabler_url(),
        // The New image dialog's designs, read when its row first opens.
        'starts' => pg_image_editor_starts_urls(),
        // The animation encoder's script, started as a worker.
        'encoder' => pg_js_bundle_urls('assets/js/pg_image_editor_encode.min.js'),
        // Select subject's cut, started as a worker.
        'subject' => pg_js_bundle_urls('assets/js/pg_image_editor_subject.min.js'),
        // Follow's tracker, started as a worker.
        'track'   => pg_js_bundle_urls('assets/js/pg_image_editor_track.min.js'),
        // The design file's script, loaded the first time Import's design
        // item is used (designScript(), pg_image_editor_artboard.js).
        'design'  => pg_js_bundle_urls('assets/js/pg_image_editor_design.min.js'),
        // The largest file Save to Files and an upload take (0: no limit
        // known); a file larger than one part is sent in parts.
        'animationLimit' => pg_image_editor_upload_limits()['max'],
        'uploadPart'     => pg_image_editor_upload_limits()['part'],
        // Save to Files from a channel's canvas: offered only to someone who
        // may edit a folder; the File Manager's address for its link.
        'filesEdit'      => pg_image_editor_files_edit(),
        'filesUrl'       => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_folders.php',
        // The documentation page of the canvas in the panel's language, for
        // the top bar's help button; the open tool adds its anchor
        // (M.helpAnchor()). '' on a private-labelled site hides the button.
        'help'           => pg_help_url(array('topic' => 'artifact-canvas')),
        // The section on a language's texts, for the open row of the
        // Languages list (pg_image_editor_langtexts.js); '' as above.
        'helpTexts'      => pg_help_url(array('topic' => 'translated-pictures#texts-in-place')),
        // The Design Canvas's icon before the file name in the top bar.
        'brandIcon'      => pg_design_canvas_icon(),
        // Its one-colour form, for the buttons of a screen that opens it
        // among one-colour icons (the Page Design Studio's).
        'canvasIcon'     => pg_design_canvas_icon_one_colour(''),
        // The one picker for From the site (assets/js/pg_picker.js): its
        // settings and script, loaded the first time on a panel screen that
        // did not print them (pickerLoad(), pg_image_editor_artboard.js).
        'picker'         => array(
            'config'  => pg_picker_config(),
            'scripts' => pg_js_bundle_urls('assets/js/pg_picker.min.js'),
        ),
        // Import's From Unsplash: the site's key and the rich text editor's
        // Unsplash dialog, loaded the first time it is used; null without a
        // key (pg_image_editor_unsplash.js).
        'unsplash'       => pg_image_editor_unsplash_config(function_exists('pg_unsplash_key') ? pg_unsplash_key() : ''),
        // The right panel's Assistant tab (pg_image_editor_assistant.js);
        // null where the person has no talk with an assistant.
        'assistant'      => pg_image_editor_assistant_config(isset($GLOBALS['user']) ? $GLOBALS['user'] : null),
        // 3D drawings (pg_image_editor_drawing3d.js); null while they are
        // not offered.
        'drawing3d'      => pg_image_editor_drawing3d_config(),
    );
}

/**
 * The Design Canvas's own icon, the main menu's drawing (pg_menu_icon()) in
 * the design colour, for the editor's top bar; lists of one-colour icons
 * take pg_design_canvas_icon_one_colour(). .pg-dc-icon colours it
 * outside the main menu (backend.src.css, pg_image_editor.src.css).
 *
 * @param string $space margin class after the icon ('' for none)
 * @return string SVG markup
 */
function pg_design_canvas_icon($space = '')
{
    return pg_menu_icon('design_canvas', 'design-color pg-dc-icon', $space);
}

/**
 * The Design Canvas's icon in one colour, for the places where it stands
 * among one-colour icons: Workspace's New canvas entries, the File Manager's
 * context menu and file tools. The same drawing without the design colour,
 * the tints and the second hue: every line takes the text colour around it
 * (.pg-dc-mono in backend.src.css), so it follows its neighbours at rest, on
 * hover and when disabled.
 *
 * @param string $space margin class after the icon ('' for none)
 * @return string SVG markup
 */
function pg_design_canvas_icon_one_colour($space = '')
{
    return pg_menu_icon('design_canvas', 'pg-dc-icon pg-dc-mono', $space);
}

/**
 * The config and the loader, once per page. pgImageEditor.open(options)
 * loads the stylesheet and the scripts in order the first time, then opens
 * the editor and answers with its promise; pgImageEditor.load() only loads.
 * A plain inline script, so it also works in markup inserted later.
 *
 * @return string HTML
 */
function pg_image_editor_includes()
{
    static $printed = false;

    if ($printed) {
        return '';
    }

    $printed = true;

    // A site page in Edit mode has no panel head to say how dates are written.
    return '<script>' . pg_site_dates_js() . '
window.pgImageEditorConfig = ' . pg_code_editor_json(pg_image_editor_config()) . ';
(function () {
    var loading = null;
    function load() {
        if (window.PgImageEditor) { return Promise.resolve(window.PgImageEditor); }
        if (loading) { return loading; }
        var cfg = window.pgImageEditorConfig;
        loading = new Promise(function (resolve, reject) {
            var link = document.createElement("link");
            link.rel = "stylesheet";
            link.href = cfg.style;
            document.head.appendChild(link);
            var i = 0;
            (function next() {
                if (i >= cfg.scripts.length) { resolve(window.PgImageEditor); return; }
                var s = document.createElement("script");
                s.src = cfg.scripts[i++];
                s.onload = next;
                s.onerror = function () { loading = null; reject(new Error("image editor: " + s.src)); };
                document.head.appendChild(s);
            })();
        });
        return loading;
    }
    window.pgImageEditor = {
        load: load,
        open: function (options) { return load().then(function (E) { return E.open(options || {}); }); }
    };
    // The older call: a file by id or name is saved over (or copied when
    // allowReplace is false), saveUrl takes the edit somewhere else, and
    // onSaved gets the saved file.
    window.openImageEditor = function (o) {
        o = o || {};
        var options = { fileId: o.fileId, fileName: o.fileName, tools: o.tools, profile: o.profile, ratio: o.ratio, onClose: o.onCancel };
        if (o.saveUrl) {
            options.src = o.src;
            options.save = { mode: "url", url: o.saveUrl, label: o.saveLabel };
        } else {
            options.save = { mode: (o.allowReplace === false) ? "copy" : "replace" };
        }
        options.onSave = function (r) { if (typeof o.onSaved === "function") { o.onSaved(r.file || r); } };
        return window.pgImageEditor.open(options);
    };
    window.imageEditorAvailable = function () { return true; };
    // A button or link with data-pg-image-edit (the name of a file) opens the
    // file; with data-pg-image-language (a code) on the view of that language. A
    // copy saved from a picture of a page is put in that content
    // (data-pg-image-object, -object-id, -column: action content); then the
    // page is drawn again, past the week the browser may keep a picture.
    // Save leaves the canvas open: all this waits for Close, with the last
    // save.
    document.addEventListener("click", function (e) {
        var b = e.target && e.target.closest ? e.target.closest("[data-pg-image-edit]") : null;
        if (!b) { return; }
        e.preventDefault();
        var cfg = window.pgImageEditorConfig, name = b.getAttribute("data-pg-image-edit");
        window.pgImageEditor.open({ fileName: name, language: b.getAttribute("data-pg-image-language") || "", save: { mode: "replace" } }).then(function (r) {
            if (!r) { return; }
            var f = r.file || {}, object = b.getAttribute("data-pg-image-object"), steps = [];
            if (f.url) {
                var bare = String(f.url).split("?")[0];
                [bare, decodeURI(bare)].forEach(function (u) { steps.push(fetch(u, { cache: "reload", credentials: "same-origin" }).catch(function () {})); });
            }
            if (object && (f.mode === "copy")) {
                steps.push(fetch(cfg.api, { method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/json", Accept: "application/json" },
                    body: JSON.stringify({ token: cfg.token, action: "content", object_type: object, object_id: b.getAttribute("data-pg-image-object-id") || "",
                        column: b.getAttribute("data-pg-image-column") || "", from: name, to: f.id }) }).catch(function () {}));
            }
            Promise.all(steps).then(function () { window.location.reload(); });
        });
    });
    // #pg-image-edit=<name>: the address image_editor_edit.php sends to.
    var asked = /^#pg-image-edit=(.+)$/.exec(window.location.hash || "");
    if (asked) {
        if (window.history.replaceState) { window.history.replaceState(null, "", window.location.pathname + window.location.search); }
        try { asked = decodeURIComponent(asked[1]); } catch (err) { asked = ""; }
        if (asked) { window.pgImageEditor.open({ fileName: asked, save: { mode: "replace" } }).then(function (r) { if (r) { window.location.reload(); } }); }
    }
})();</script>';
}

// ---------------------------------------------------------------------------
// The server side: image_editor_api.php
// ---------------------------------------------------------------------------

/**
 * A finite JSON number within [min, max], else null. A numeric string is
 * refused: the editor sends numbers.
 *
 * @return float|null
 */
function pg_image_edit_number($value, $min, $max)
{
    if (!is_int($value) && !is_float($value)) {
        return null;
    }

    $value = (float) $value;

    if (is_nan($value) || is_infinite($value) || ($value < $min) || ($value > $max)) {
        return null;
    }

    return $value;
}

/**
 * A text layer's correction by hand for one language as it is kept: the
 * box's place (x, y), its width and the letters' size, each a JSON number
 * in range in the layer's own space. Twin of the editor's
 * languageCorrectionBox() (assets/js/pg_image_editor_model.js).
 *
 * @param mixed $box
 * @return array|null x, y, w, size as floats; null when malformed
 */
function pg_image_edit_correction($box)
{
    $ranges = array('x' => array(-100000, 100000), 'y' => array(-100000, 100000), 'w' => array(1, 100000), 'size' => array(0.5, 10000));
    $out = array();

    if (!is_array($box)) {
        return null;
    }

    foreach ($ranges as $key => $range) {
        $value = isset($box[$key]) ? pg_image_edit_number($box[$key], $range[0], $range[1]) : null;

        if ($value === null) {
            return null;
        }

        $out[$key] = $value;
    }

    return $out;
}

/**
 * Whether a language code may key a correction: letters, then parts of
 * letters and digits after a hyphen or an underscore (the editor's
 * languageCode()).
 *
 * @param mixed $code
 * @return bool
 */
function pg_image_edit_correction_code($code)
{
    return is_string($code) && (strlen($code) <= 20) && (bool) preg_match('/^[A-Za-z]{2,3}([-_][A-Za-z0-9]{1,8})*$/', $code);
}

/**
 * Whether a text layer's corrections are well formed: a JSON object (an
 * empty one decodes as an empty array) of at most 100 language codes, each
 * a pg_image_edit_correction() box.
 *
 * @param mixed $corrections
 * @return bool
 */
function pg_image_edit_corrections_valid($corrections)
{
    if (!is_array($corrections) || (count($corrections) > 100)) {
        return false;
    }

    foreach ($corrections as $code => $box) {
        if (!pg_image_edit_correction_code($code) || (pg_image_edit_correction($box) === null)) {
            return false;
        }
    }

    return true;
}

// The adjustments and their ranges; 0 changes nothing (ADJUST of
// assets/js/pg_image_editor_model.js).
function pg_image_edit_adjust_ranges()
{
    return array(
        'brightness' => array(-100, 100), 'contrast' => array(-100, 100), 'saturation' => array(-100, 100),
        'exposure' => array(-100, 100), 'temperature' => array(-100, 100), 'gamma' => array(-100, 100),
        'vignette' => array(0, 100), 'sharpen' => array(0, 100));
}

// The filters: fixed values of the adjustments, added to the sliders'
// (FILTERS of the model).
function pg_image_edit_filters()
{
    return array(
        'none'   => array(),
        'mono'   => array('saturation' => -100),
        'sepia'  => array('saturation' => -100, 'temperature' => 60, 'contrast' => -8, 'brightness' => 4),
        'cool'   => array('temperature' => -35, 'saturation' => 8, 'brightness' => 2),
        'warm'   => array('temperature' => 35, 'saturation' => 15),
        'fade'   => array('contrast' => -28, 'brightness' => 8, 'saturation' => -30),
        'vivid'  => array('contrast' => 15, 'saturation' => 45),
        'noir'   => array('saturation' => -100, 'contrast' => 50, 'brightness' => -6),
        'chrome' => array('contrast' => 22, 'saturation' => 22, 'exposure' => 6));
}

/**
 * A duotone's pair (filter 'duotone', duo: [dark, light]): duoPair() of the
 * model. Pure.
 *
 * @param mixed $duo the document's duo
 * @return array|null two lower-case '#rrggbb' colours, or null when $duo is
 *                    no such pair
 */
function pg_image_edit_duo($duo)
{
    if (!is_array($duo) || (array_keys($duo) !== array(0, 1)) || !is_string($duo[0]) || !is_string($duo[1])) {
        return null;
    }

    $pair = array(strtolower($duo[0]), strtolower($duo[1]));

    return (preg_match('/^#[0-9a-f]{6}$/', $pair[0]) && preg_match('/^#[0-9a-f]{6}$/', $pair[1])) ? $pair : null;
}

// An affine colour map as rows R, G, B of [r, g, b, offset]; $a after $b.
function pg_image_edit_affine($a, $b)
{
    $out = array();

    foreach ($a as $row) {
        $line = array();

        for ($c = 0; $c < 4; $c++) {
            $line[] = $row[0] * $b[0][$c] + $row[1] * $b[1][$c] + $row[2] * $b[2][$c] + (($c === 3) ? $row[3] : 0);
        }

        $out[] = $line;
    }

    return $out;
}

/**
 * The colour step of the adjustment values: colorMatrix() of the model, so
 * the server draws what the preview's SVG filter shows. Exposure scales,
 * brightness lifts, contrast spreads around the middle, saturation moves from
 * or towards grey (Rec. 709 luma), temperature warms or cools, on sRGB values
 * from 0 to 1; a duotone ($v['duo'], pg_image_edit_duo()) maps the result's
 * luma onto its two colours (dark + luma x (light - dark)); then gamma.
 *
 * @return array|null matrix: 20 numbers, rows R, G, B, A of r, g, b, a,
 *                    offset (0 to 1); gamma: the exponent. null for none.
 */
function pg_image_edit_color($v)
{
    $duo = isset($v['duo']) ? pg_image_edit_duo($v['duo']) : null;

    if (!$v['exposure'] && !$v['temperature'] && !$v['brightness'] && !$v['contrast'] && !$v['saturation'] && !$v['gamma'] && !$duo) {
        return null;
    }

    $e = pow(2, $v['exposure'] / 100);
    $t = $v['temperature'] / 100;
    $b = 0.25 * $v['brightness'] / 100;
    $c = pow(2, $v['contrast'] / 100);
    $s = 1 + $v['saturation'] / 100;
    $lr = 0.2126;
    $lg = 0.7152;
    $lb = 0.0722;
    $gains = function ($r, $g, $b, $offset) {
        return array(array($r, 0, 0, $offset), array(0, $g, 0, $offset), array(0, 0, $b, $offset));
    };

    $m = $gains($e, $e, $e, 0);
    $m = pg_image_edit_affine($gains(1, 1, 1, $b), $m);
    $m = pg_image_edit_affine($gains($c, $c, $c, 0.5 * (1 - $c)), $m);
    $m = pg_image_edit_affine(array(
        array($lr + (1 - $lr) * $s, $lg - $lg * $s, $lb - $lb * $s, 0),
        array($lr - $lr * $s, $lg + (1 - $lg) * $s, $lb - $lb * $s, 0),
        array($lr - $lr * $s, $lg - $lg * $s, $lb + (1 - $lb) * $s, 0)), $m);
    $m = pg_image_edit_affine($gains(1 + 0.2 * $t, 1 + 0.04 * $t, 1 - 0.2 * $t, 0), $m);

    if ($duo) {
        $rows = array();

        for ($c = 0; $c < 3; $c++) {
            $dark = hexdec(substr($duo[0], 1 + 2 * $c, 2)) / 255;
            $span = hexdec(substr($duo[1], 1 + 2 * $c, 2)) / 255 - $dark;
            $rows[] = array($span * $lr, $span * $lg, $span * $lb, $dark);
        }

        $m = pg_image_edit_affine($rows, $m);
    }

    $matrix = array(
        $m[0][0], $m[0][1], $m[0][2], 0, $m[0][3],
        $m[1][0], $m[1][1], $m[1][2], 0, $m[1][3],
        $m[2][0], $m[2][1], $m[2][2], 0, $m[2][3],
        0, 0, 0, 1, 0);

    return array(
        'matrix' => array_map(function ($x) { return round($x, 6); }, $matrix),
        'gamma'  => round(pow(2, -$v['gamma'] / 100), 6));
}

/**
 * Whether a document's play options (doc.present) are ones the editor
 * writes: only on a canvas (an artboard), auto and loop booleans, stay
 * 'scene' or 5, 10, 20 or 30 seconds, no other key.
 *
 * @param array $doc the decoded document, holding 'present'
 * @return bool
 */
function pg_image_edit_present_valid($doc)
{
    $present = $doc['present'];

    if (!isset($doc['artboard']) || !is_array($present)) {
        return false;
    }

    foreach ($present as $key => $value) {
        if ((($key === 'auto') || ($key === 'loop')) && is_bool($value)) {
            continue;
        }

        if (($key === 'stay') && in_array($value, array('scene', 5, 10, 20, 30), true)) {
            continue;
        }

        return false;
    }

    return true;
}

/**
 * The document the editor saves, checked before any pixel work and turned
 * into the recipe of pg_process_image_file()'s 'edit' option.
 *
 * Version 1 of the editor's format (newDocument() in
 * assets/js/pg_image_editor_model.js): a picture's source and geometry, or an
 * empty artboard. Each number has to lie in the range the editor keeps to,
 * else the whole document is refused: the recipe goes to the pixel code, and
 * a turn of 37 degrees or a crop outside the picture is no request the
 * editor makes.
 *
 * The crop lies in the turned space of the picture as the browser loaded it
 * (source.width x source.height, upright); space_w and space_h carry that
 * space to the engine. Without an output size the picture keeps the crop's.
 *
 * @param mixed $doc the decoded JSON
 * @return array error: '' or the part refused; edit: a picture's recipe;
 *               artboard: an empty one's width and height
 */
function pg_image_edit_validate($doc)
{
    $result = array('error' => '', 'edit' => null, 'artboard' => null);

    if (!is_array($doc) || !isset($doc['v']) || (pg_image_edit_number($doc['v'], 1, 1) === null)) {
        $result['error'] = 'v';
        return $result;
    }

    // The layers arrive drawn into the overlay; their number is capped all
    // the same, as the document is what a later version keeps.
    if (isset($doc['layers']) && (!is_array($doc['layers']) || (count($doc['layers']) > 500))) {
        $result['error'] = 'layers';
        return $result;
    }

    // A canvas's scenes: a closed one keeps its layers in its entry, capped
    // as the open one's (the editor's SCENE_MAX and SCENE_LAYERS_MAX).
    if (isset($doc['scenes'])) {
        if (!is_array($doc['scenes']) || !isset($doc['artboard']) || (count($doc['scenes']) > 50)) {
            $result['error'] = 'scenes';
            return $result;
        }

        foreach ($doc['scenes'] as $scene) {
            if (!is_array($scene) || (isset($scene['layers']) && (!is_array($scene['layers']) || (count($scene['layers']) > 500)))) {
                $result['error'] = 'scenes';
                return $result;
            }
        }
    }

    // How a canvas plays (doc.present, pg_image_editor_present.js): only on
    // a canvas, only auto and loop as booleans and stay as one of its five
    // choices.
    if (array_key_exists('present', $doc) && !pg_image_edit_present_valid($doc)) {
        $result['error'] = 'present';
        return $result;
    }

    // The Save animation dialog's choices an animation keeps (its
    // animation.save): a language's copy is made with them. Any other
    // member of a browser's animation is dropped by the save
    // (pg_image_editor_animation_strip(), pg_image_editor_animation_doc_json()).
    if (isset($doc['animation']) && is_array($doc['animation']) && array_key_exists('save', $doc['animation'])
        && !pg_image_editor_animation_save_valid($doc['animation']['save'])) {
        $result['error'] = 'animation';
        return $result;
    }

    // A text layer's corrections by hand, one per language: the server's
    // draw of a language reads them, so a malformed one is refused here.
    $lists = array(isset($doc['layers']) ? $doc['layers'] : array());

    foreach (isset($doc['scenes']) ? $doc['scenes'] : array() as $scene) {
        $lists[] = isset($scene['layers']) ? $scene['layers'] : array();
    }

    foreach ($lists as $layers) {
        foreach ($layers as $layer) {
            if (is_array($layer) && array_key_exists('corrections', $layer) && !pg_image_edit_corrections_valid($layer['corrections'])) {
                $result['error'] = 'corrections';
                return $result;
            }
        }
    }

    if (isset($doc['artboard'])) {
        $board = is_array($doc['artboard']) ? $doc['artboard'] : array();
        $width = isset($board['width']) ? pg_image_edit_number($board['width'], 16, 8000) : null;
        $height = isset($board['height']) ? pg_image_edit_number($board['height'], 16, 8000) : null;

        if (($width === null) || ($height === null)) {
            $result['error'] = 'artboard';
            return $result;
        }

        $result['artboard'] = array('width' => (int) round($width), 'height' => (int) round($height));
        return $result;
    }

    $source = (isset($doc['source']) && is_array($doc['source'])) ? $doc['source'] : array();
    $width = isset($source['width']) ? pg_image_edit_number($source['width'], 1, 100000) : null;
    $height = isset($source['height']) ? pg_image_edit_number($source['height'], 1, 100000) : null;
    $g = (isset($doc['geometry']) && is_array($doc['geometry'])) ? $doc['geometry'] : null;

    if (($width === null) || ($height === null) || ($g === null)) {
        $result['error'] = 'source';
        return $result;
    }

    $rot = isset($g['rot']) ? pg_image_edit_number($g['rot'], 0, 270) : 0.0;

    if (($rot === null) || !in_array($rot, array(0.0, 90.0, 180.0, 270.0), true)) {
        $result['error'] = 'rot';
        return $result;
    }

    $flip_x = isset($g['flipX']) ? $g['flipX'] : false;
    $flip_y = isset($g['flipY']) ? $g['flipY'] : false;

    if (!is_bool($flip_x) || !is_bool($flip_y)) {
        $result['error'] = 'flip';
        return $result;
    }

    $straighten = isset($g['straighten']) ? pg_image_edit_number($g['straighten'], -45, 45) : 0.0;

    if ($straighten === null) {
        $result['error'] = 'straighten';
        return $result;
    }

    $rw = (((int) $rot) % 180) ? $height : $width;
    $rh = (((int) $rot) % 180) ? $width : $height;
    $crop = null;

    // Half a pixel of slack: the box is worked out in floating point.
    if (isset($g['crop'])) {
        $c = is_array($g['crop']) ? $g['crop'] : array();
        $x = isset($c['x']) ? pg_image_edit_number($c['x'], -0.5, $rw) : null;
        $y = isset($c['y']) ? pg_image_edit_number($c['y'], -0.5, $rh) : null;
        $w = isset($c['w']) ? pg_image_edit_number($c['w'], 1, $rw + 0.5) : null;
        $h = isset($c['h']) ? pg_image_edit_number($c['h'], 1, $rh + 0.5) : null;

        if (($x === null) || ($y === null) || ($w === null) || ($h === null) || ($x + $w > $rw + 0.5) || ($y + $h > $rh + 0.5)) {
            $result['error'] = 'crop';
            return $result;
        }

        $x = max(0.0, $x);
        $y = max(0.0, $y);
        $crop = array('x' => $x, 'y' => $y, 'w' => min($w, $rw - $x), 'h' => min($h, $rh - $y));
    }

    $shape = isset($g['cropShape']) ? $g['cropShape'] : 'rect';

    if (!in_array($shape, array('rect', 'rounded', 'circle'), true)) {
        $result['error'] = 'shape';
        return $result;
    }

    if (isset($g['output'])) {
        $o = is_array($g['output']) ? $g['output'] : array();
        $out_w = isset($o['w']) ? pg_image_edit_number($o['w'], 1, 8000) : null;
        $out_h = isset($o['h']) ? pg_image_edit_number($o['h'], 1, 8000) : null;

        if (($out_w === null) || ($out_h === null)) {
            $result['error'] = 'output';
            return $result;
        }
    } else {
        $out_w = $crop ? $crop['w'] : $rw;
        $out_h = $crop ? $crop['h'] : $rh;
    }

    // The colour step: the adjustments plus the filter's, each in range.
    $adjust = isset($doc['adjust']) ? $doc['adjust'] : array();
    $filter = isset($doc['filter']) ? $doc['filter'] : 'none';
    $ranges = pg_image_edit_adjust_ranges();
    $filters = pg_image_edit_filters();

    if (!is_array($adjust)) {
        $result['error'] = 'adjust';
        return $result;
    }

    foreach ($adjust as $key => $value) {
        if (!isset($ranges[$key]) || (pg_image_edit_number($value, $ranges[$key][0], $ranges[$key][1]) === null)) {
            $result['error'] = 'adjust';
            return $result;
        }
    }

    // A duotone is no fixed set of values: it holds its pair (duo).
    $duo = ($filter === 'duotone') ? pg_image_edit_duo(isset($doc['duo']) ? $doc['duo'] : null) : null;

    if (!is_string($filter) || (!isset($filters[$filter]) && !$duo)) {
        $result['error'] = 'filter';
        return $result;
    }

    $values = array();

    foreach ($ranges as $key => $range) {
        $sum = (isset($adjust[$key]) ? $adjust[$key] : 0) + (isset($filters[$filter][$key]) ? $filters[$filter][$key] : 0);
        $values[$key] = max($range[0], min($range[1], (int) round($sum)));
    }

    if ($duo) {
        $values['duo'] = $duo;
    }

    $result['edit'] = array(
        'rot'        => (int) $rot,
        'flip_x'     => $flip_x,
        'flip_y'     => $flip_y,
        'straighten' => $straighten,
        'crop'       => $crop,
        'space_w'    => $rw,
        'space_h'    => $rh,
        'shape'      => $shape,
        'out_w'      => max(1, (int) round($out_w)),
        'out_h'      => max(1, (int) round($out_h)),
        'color'      => pg_image_edit_color($values),
        // Amounts as vignetteStops() and sharpenKernel() of the model use them.
        'vignette'   => 0.8 * $values['vignette'] / 100,
        'sharpen'    => 1.5 * $values['sharpen'] / 100);

    return $result;
}

// An answer of image_editor_api.php that refuses: the message, its HTTP
// status and, for a session that ended, code 'session'.
function pg_image_editor_refusal($message, $status = 200, $code = '')
{
    $payload = array('status' => 'error', 'message' => $message);

    if ($code !== '') {
        $payload['code'] = $code;
    }

    return array($payload, $status);
}

/**
 * Whether a request of the editor names a file this person may not open
 * (pg_file_open()): the edit right on its folder alone neither reads nor
 * copies it. A file that is not there, and an ERP document, are left to the
 * action, which says so in its own words.
 *
 * @param array $files pg_image_editor_request_files(): ids, names
 * @param array $user
 * @return bool
 */
function pg_image_editor_files_refused($files, $user)
{
    $where = array();

    if ($files['ids']) {
        $where[] = 'id IN (' . implode(',', array_map('intval', $files['ids'])) . ')';
    }

    if ($files['names']) {
        $where[] = "name IN ('" . implode("', '", array_map('e', $files['names'])) . "')";
    }

    $rows = $where ? db_items("SELECT id, name, folder AS folder_id, attachment FROM files WHERE " . implode(' OR ', $where)) : array();

    foreach (pg_files_open(is_array($rows) ? $rows : array(), $user) as $answer) {
        if (!$answer['open'] && ($answer['reason'] !== 'erp')) {
            return true;
        }
    }

    return false;
}

/**
 * The files row the editor opens or saves, and what this user may do with it.
 *
 * @return array refusal (pg_image_editor_refusal()) or null; row, path, type,
 *               animated, replace (whether the file may be written over)
 */
function pg_image_editor_file($file_id, $user)
{
    $file_id = (int) $file_id;
    $row = ($file_id > 0) ? db_item("SELECT id, name, folder, type, design FROM files WHERE id = '" . e($file_id) . "' LIMIT 1") : null;

    if (!$row) {
        return array('refusal' => pg_image_editor_refusal(lang('Sorry, we could not find the file.')));
    }

    // A file in the Recycle Bin is offline: neither opened nor saved, or a
    // copy would land in the bin folder with no recycle_bin row, out of the
    // bin's list and refused by its "move to bin".
    if (pg_folder_binned((int) $row['folder'])) {
        return array('refusal' => pg_image_editor_refusal(lang('Sorry, we could not find the file.')));
    }

    // A document the ERP module keeps (a receipt's picture, an expense's
    // scan) is read-only in the file manager.
    if (pg_files_include_erp_document(array($row['id']))) {
        return array('refusal' => pg_image_editor_refusal(lang('ERP documents are read-only in the file manager.'), 403));
    }

    if (!check_edit_access((int) $row['folder'])) {
        return array('refusal' => pg_image_editor_refusal(lang('Access denied'), 403));
    }

    // Only who may open the file, as by its address.
    if (pg_file_refused($row['id'], $user)) {
        return array('refusal' => pg_image_editor_refusal(lang('Sorry, we could not find the file.')));
    }

    // Read from the object store's cached copy for a stored file; every
    // write goes to the file directory (local), which the general job then
    // takes as the file's bytes (pg_file_storage_reconcile_run()).
    $path = pg_file_local_copy((int) $row['id']);
    $size = (($path !== '') && is_file($path)) ? @getimagesize($path) : false;

    // A picture the browser shows and the engine writes back; a browser shows
    // no TIFF.
    $types = array_diff(pg_image_supported_types(), array(IMAGETYPE_TIFF_II, IMAGETYPE_TIFF_MM));

    if (!$size || !in_array((int) $size[2], $types, true)) {
        return array('refusal' => pg_image_editor_refusal(lang('This file cannot be opened in the Artifact Canvas.')));
    }

    $animated = pg_image_is_animated($path);

    return array(
        'refusal'  => null,
        'row'      => $row,
        'path'     => $path,
        'local'    => FILE_DIRECTORY_PATH . '/' . $row['name'],
        'type'     => (int) $size[2],
        'animated' => $animated,
        // A design file is written over only by administrators (0) and
        // designers (1), as the file window allows; an animated file never,
        // because only its first frame would be left.
        'replace'  => !$animated && !(((int) $row['design'] === 1) && ($user['role'] > 1)));
}

/**
 * Action open: the file's address and what a save may do with it.
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_open($request, $user)
{
    $file_id = isset($request['file_id']) ? $request['file_id'] : 0;

    // A caller that knows the file only by its address (a page's picture,
    // the designer's image field) names it; the name is the files row's
    // address, so it is unique.
    if (!$file_id && isset($request['file_name']) && is_string($request['file_name']) && ($request['file_name'] !== '')) {
        $file_id = (int) db_value("SELECT id FROM files WHERE name = '" . e($request['file_name']) . "' LIMIT 1");
    }

    // An animation the editor made opens as its document (the render part).
    $animation = pg_image_editor_animation_open($file_id, $user);

    if ($animation !== null) {
        return $animation;
    }

    // A presentation the canvas saved opens as its document.
    $pptx = pg_image_editor_pptx_open($file_id, $user);

    if ($pptx !== null) {
        return $pptx;
    }

    // An SVG file opens as layers (the SVG part below).
    $svg = pg_image_editor_svg_open($file_id, $user);

    if ($svg !== null) {
        return $svg;
    }

    $file = pg_image_editor_file($file_id, $user);

    if ($file['refusal']) {
        return $file['refusal'];
    }

    $state = pg_file_versions_open_state((int) $file['row']['id'], $file['path']);
    $canvas = pg_image_editor_canvas_open_doc((int) $file['row']['id']);

    // A canvas opens from its document, its layers editable.
    if ($canvas) {
        $state['doc'] = $canvas;
        $state['base'] = 0;
    }

    return array(array(
        'status' => 'success',
        'file'   => array(
            'id'      => (int) $file['row']['id'],
            'name'    => (string) $file['row']['name'],
            // Stamped: the browser may keep a file for a week under one address.
            'url'     => PATH . encode_url_path($file['row']['name']) . '?v=' . (int) @filemtime($file['path']),
            'replace' => $file['replace'],
            // An animated picture opens as a canvas holding it as a clip, whose
            // save writes new files into its folder (pg_image_editor_clip.js);
            // the notice is for the editors that keep it a still picture.
            'animated' => $file['animated'],
            'folder'  => (int) $file['row']['folder'],
            'notice'  => $file['animated'] ? lang('An animated image is saved as a still copy.') : ''),
        // The newest save's document and the version it was drawn on, which
        // the browser loads instead of the file (action picture).
        'versions' => $state['count'],
        'doc'      => $state['doc'],
        'base'     => $state['base'],
        // The newest version_no: a canvas's Save sends it back (after).
        'version'  => pg_file_versions_newest_no((int) $file['row']['id']),
        // A canvas file: doc is its document, opened as a blank board.
        'canvas'   => (bool) $canvas,
        // Whether it is one of the site's canvas templates (Save as template).
        'template' => $canvas ? pg_image_editor_template_is((int) $file['row']['id']) : false), 200);
}

// Whether a file is one of the site's canvas templates.
function pg_image_editor_template_is($file_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/canvas_templates.php');

    return in_array((int) $file_id, pg_canvas_templates_ids(), true);
}

/**
 * Action template: a canvas file marked as a template of the site, or the
 * mark taken off ("Save as template" in the save menu). Only a person who
 * may edit the file marks it.
 *
 *   { file_id, on } -> { status, template }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_template($request, $user)
{
    $file = pg_image_editor_file(isset($request['file_id']) ? $request['file_id'] : 0, $user);

    if ($file['refusal']) {
        return $file['refusal'];
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/canvas_templates.php');

    $done = pg_canvas_template_mark((int) $file['row']['id'], !empty($request['on']));

    if (!$done['ok']) {
        return pg_image_editor_refusal($done['error']);
    }

    $line = $done['template']
        ? lang(array('string' => 'file ({var:1}) was made a canvas template', 'vars' => (string) $file['row']['name']))
        : lang(array('string' => 'file ({var:1}) is no longer a canvas template', 'vars' => (string) $file['row']['name']));

    log_activity($line, isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');

    return array(array('status' => 'success', 'template' => $done['template']), 200);
}

/**
 * A picture the browser drew as a data: URL (PNG or JPEG), decoded onto the
 * disk in pieces, as base64_decode() of the whole string would hold it three
 * times over; kept only when its bytes are the type the URL names.
 *
 * @return array|false getimagesize() of the file written to $destination
 */
function pg_image_editor_take_picture($data, $destination)
{
    $data = is_string($data) ? $data : '';

    if (!preg_match('#^data:image/(png|jpeg);base64,#', substr($data, 0, 32), $match)) {
        return false;
    }

    $handle = @fopen($destination, 'wb');

    if ($handle === false) {
        return false;
    }

    // A multiple of four: every piece is whole base64 groups, and only the
    // last one may carry padding.
    for ($offset = strlen($match[0]), $length = strlen($data); $offset < $length; $offset += 65532) {
        $chunk = base64_decode(substr($data, $offset, 65532), true);

        if (($chunk === false) || (fwrite($handle, $chunk) === false)) {
            fclose($handle);
            @unlink($destination);
            return false;
        }
    }

    fclose($handle);

    $size = @getimagesize($destination);

    if (!$size || ((int) $size[2] !== (($match[1] === 'png') ? IMAGETYPE_PNG : IMAGETYPE_JPEG))) {
        @unlink($destination);
        return false;
    }

    return $size;
}

// A PNG the browser drew (the overlay, an artboard), kept only at exactly
// w x h.
function pg_image_editor_take_png($data, $destination, $width, $height)
{
    $size = (strncmp(is_string($data) ? $data : '', 'data:image/png;', 15) === 0) ? pg_image_editor_take_picture($data, $destination) : false;

    if ($size && ((int) $size[0] === (int) $width) && ((int) $size[1] === (int) $height)) {
        return true;
    }

    if ($size) {
        @unlink($destination);
    }

    return false;
}

/**
 * Steps 1, 2, 5 and 6 of a save on the picture at $path: read it upright,
 * turn, flip, straighten, crop and size it, lay the overlay over it, cut the
 * crop shape and encode it in its own format, through the image engine.
 *
 * @param string $path
 * @param array  $edit    the recipe of pg_image_edit_validate()
 * @param array  $options more of pg_process_image_file()'s options (quality)
 * @return array the engine's report; data holds the bytes
 */
function pg_image_edit_apply($path, $edit, $options = array())
{
    return pg_process_image_file($path, array_merge($options, array('edit' => $edit, 'write' => false)));
}

// Bytes to a file through a temporary one, so the address never answers with
// half a picture.
function pg_image_editor_put($path, $data)
{
    $temporary = $path . '.' . (function_exists('getmypid') ? getmypid() : uniqid()) . '.tmp';

    if ((@file_put_contents($temporary, $data) === false) || !@rename($temporary, $path)) {
        @unlink($temporary);
        return false;
    }

    @clearstatcache(true, $path);

    return true;
}

// Why the engine wrote nothing, in the sentences the file manager's buttons
// use.
function pg_image_editor_report_message($report, $file_name)
{
    switch ($report['reason']) {

        case 'orientation_unreadable':
            return lang(array('string' => 'Sorry, {var:1} has a rotation tag this server cannot read. Changing it here could leave the picture on its side, so it was left alone.', 'vars' => $file_name));

        case 'color_profile':
            return lang(array('string' => 'Sorry, {var:1} has a colour profile this server cannot carry over. Changing it here would wash out its colours, so it was left alone.', 'vars' => $file_name));

        case 'missing':
            return lang(array('string' => 'Sorry, {var:1} is recorded here but is not on the disk.', 'vars' => $file_name));

        case 'too_large_to_process':
            return lang(array('string' => 'Sorry, {var:1} needs more memory than this server allows. Please resize it on your computer and upload it again.', 'vars' => $file_name));

        case 'no_library':
            return lang('No image library (Imagick or GD) is installed on this server, so images cannot be optimized or resized.');
    }

    return lang('Sorry, the file could not be saved.');
}

/**
 * The saved file's row: replace updates the file's own (its id and name stay,
 * so every link keeps working), copy and new add one.
 *
 * optimized = 0: these are fresh bytes, encoded for quality, and the file
 * manager offers Optimize for them as for an upload.
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_record($mode, $name, $folder, $type, $replaced, $user)
{
    $path = FILE_DIRECTORY_PATH . '/' . $name;
    $bytes = (int) @filesize($path);
    $size = @getimagesize($path);
    $width = $size ? (int) $size[0] : 0;
    $height = $size ? (int) $size[1] : 0;

    // The dimension columns came with 2026.4.4.
    $dimensions = pg_schema_has('files', 'image_width');

    if ($mode === 'replace') {
        $id = (int) $replaced['id'];
        $before = pg_audit_fetch('files', $id);
        $saved = $dimensions
            ? db_q("UPDATE files SET size = ?, image_width = ?, image_height = ?, optimized = 0, user = ?, timestamp = " . pg_file_next_stamp_sql() . " WHERE id = ?", array($bytes, $width, $height, (int) $user['id'], $id))
            : db_q("UPDATE files SET size = ?, optimized = 0, user = ?, timestamp = " . pg_file_next_stamp_sql() . " WHERE id = ?", array($bytes, (int) $user['id'], $id));

        if (!$saved) {
            return pg_image_editor_refusal(lang('Sorry, the file could not be saved.'));
        }

        pg_audit_record('update', 'files', $id, $before);
        log_activity(lang(array('string' => 'file ({var:1}) was updated in the Artifact Canvas', 'vars' => $name)), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');
        pg_image_editor_versions_drop($name);

    } else {
        $saved = $dimensions
            ? db_q("INSERT INTO files (name, folder, type, size, image_width, image_height, user, design, optimized, timestamp) VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, UNIX_TIMESTAMP())", array($name, $folder, $type, $bytes, $width, $height, (int) $user['id']))
            : db_q("INSERT INTO files (name, folder, type, size, user, design, optimized, timestamp) VALUES (?, ?, ?, ?, ?, 0, 0, UNIX_TIMESTAMP())", array($name, $folder, $type, $bytes, (int) $user['id']));

        if (!$saved) {
            @unlink($path);
            return pg_image_editor_refusal(lang('Sorry, the file could not be saved.'));
        }

        $id = (int) mysqli_insert_id(db::$con);

        pg_audit_record('create', 'files', $id);
        log_activity(lang(array('string' => 'file ({var:1}) was created in the Artifact Canvas', 'vars' => $name)), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');
    }

    return array(array(
        'status' => 'success',
        'mode'   => $mode,
        'id'     => $id,
        'name'   => $name,
        'folder' => (int) $folder,
        'url'    => PATH . encode_url_path($name) . '?v=' . time(),
        'width'  => $width,
        'height' => $height,
        'size'   => $bytes), 200);
}

/**
 * Region content without the version it holds in the addresses of one file:
 * ?v= and the file's change time, as pg_version_assets() writes it, stored
 * by an inline save of the region. The output leaves an address that has a
 * version alone, so a stored one would keep naming the replaced picture's
 * old copy in every browser and cache.
 *
 * Only src, href and srcset values that name the file on this site change,
 * and only a version of nine digits or more: one written by hand stays.
 *
 * @param string $content
 * @param string $name    the file's name
 * @param string $path    the site's install path (PATH)
 * @return string
 */
function pg_image_editor_without_version($content, $name, $path)
{
    if (((string) $content === '') || ((string) $name === '')) {
        return $content;
    }

    $quote = function ($text) {
        return preg_quote($text, '~');
    };
    $names = array_unique(array($name, h($name), encode_url_path($name)));
    $address = '(?:' . implode('|', array_map($quote, array_unique(array('{path}', (string) $path, '/')))) . ')?'
        . '(?:' . implode('|', array_map($quote, $names)) . ')';

    $attribute = function ($match) use ($address) {
        $value = $match[3];

        switch (strtolower($match[1])) {
            case 'src':
            case 'href':
                $value = preg_replace('~^(["\']\s*' . $address . ')\?v=\d{9,}(?=["\'#\s])~', '$1', $value);
                break;

            // Each candidate, alone or behind the parameters of a derivative.
            case 'srcset':
                $value = preg_replace('~((?:^["\']|,)\s*' . $address . ')\?v=\d{9,}(?=["\'\s,])~', '$1', $value);
                $value = ($value === null) ? null : preg_replace('~((?:^["\']|,)\s*' . $address . '\?[^\s"\',]+?)&(?:amp;)?v=\d{9,}(?=["\'\s,])~', '$1', $value);
                break;
        }

        return ($value === null) ? $match[0] : $match[1] . $match[2] . $value;
    };

    // Tag by tag, and in a tag attribute by attribute: text that only looks
    // like an address is never read as one.
    $result = preg_replace_callback('~<[a-z](?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>~i', function ($tag) use ($attribute) {
        if (strpos($tag[0], 'v=') === false) {
            return $tag[0];
        }

        $changed = preg_replace_callback('~(?<=\s)([^\s"\'>/=]++)(\s*+=\s*+)("[^"]*+"|\'[^\']*+\')~', $attribute, $tag[0]);

        return ($changed === null) ? $tag[0] : $changed;
    }, $content);

    return ($result === null) ? $content : $result;
}

/**
 * Takes the version of a replaced file out of the content the inline editor
 * stores: page regions, common regions and the pages' system headers and
 * footers. The address stays the file's own, so the region is not marked as
 * edited by this person; a page's change goes to the audit trail and the
 * whole to the activity log. A region saved by someone else in between keeps
 * that save.
 *
 * @param string $name the file's name
 * @return int how many contents changed
 */
function pg_image_editor_versions_drop($name)
{
    $changed = 0;
    $places = pg_image_editor_content_places();

    foreach (array('pregion', 'cregion', 'system_region_header', 'system_region_footer') as $type) {
        list($table, $key, $field) = $places[$type];
        $where = array();
        $values = array();

        foreach (array_unique(array($name, h($name), encode_url_path($name))) as $form) {
            $where[] = "`$field` LIKE ?";
            $values[] = '%' . escape_like($form) . '?%v=%';
        }

        $result = db_q("SELECT `$key` AS id, `$field` AS content FROM `$table` WHERE " . implode(' OR ', $where), $values);

        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $content = pg_image_editor_without_version((string) $row['content'], $name, PATH);

            if ($content === (string) $row['content']) {
                continue;
            }

            $before = pg_audit_fetch($table, (int) $row['id']);

            if (db_q("UPDATE `$table` SET `$field` = ? WHERE `$key` = ? AND `$field` = ?", array($content, (int) $row['id'], (string) $row['content']))
                && (mysqli_affected_rows(db::$con) > 0)) {
                pg_audit_record('update', $table, (int) $row['id'], $before);
                $changed++;
            }
        }
    }

    if ($changed) {
        log_activity(lang(array('string' => 'the old version of picture ({var:1}) was taken out of the stored content of {var:2} region(s)', 'vars' => array($name, $changed))), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');
    }

    return $changed;
}

/**
 * Action save. The browser sends the document and, when it has layers, an
 * overlay drawn at the output size; the server makes the pixels from the
 * original, so a phone photo edited on a preview is saved at full size.
 *
 *   replace  writes over file_id, keeping its id and name
 *   copy     a new file beside it, in its folder (the first frame of an
 *            animated one)
 *   new      an empty artboard: the browser's PNG (picture) into folder_id
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_save($request, $user)
{
    $check = pg_image_edit_validate(isset($request['doc']) ? $request['doc'] : null);
    $mode = isset($request['mode']) ? (string) $request['mode'] : '';

    if ($check['error'] !== '') {
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    pg_time_limit(120);

    if ($check['artboard']) {
        return pg_image_editor_save_canvas($request, $check['artboard'], $mode, $user);
    }

    if (($mode !== 'replace') && ($mode !== 'copy')) {
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    $file = pg_image_editor_file(isset($request['file_id']) ? $request['file_id'] : 0, $user);

    if ($file['refusal']) {
        return $file['refusal'];
    }

    // A file keeps its format and its address: a save in another format is
    // a copy beside it.
    $export = pg_image_editor_export_options(isset($request['export']) ? $request['export'] : null, pg_image_editor_export_format_of($file['type']), pg_image_editor_export_formats());

    if ($export === false) {
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    if (($export['format'] !== '') && ($mode === 'replace')) {
        $mode = 'copy';
    }

    if (($mode === 'replace') && !$file['replace']) {
        return $file['animated']
            ? pg_image_editor_refusal(lang('An animated image cannot be replaced. Save it as a new file instead.'))
            : pg_image_editor_refusal(lang('Access denied'), 403);
    }

    $edit = $check['edit'];
    $edit['first_frame'] = ($mode === 'copy');
    $name = (string) $file['row']['name'];

    // The canvas grown or trimmed, the overlay and the masks the browser drew.
    $parts = pg_image_editor_photo_parts($edit, $request, $name);

    if ($parts === false) {
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    list($edit, $parts) = $parts;
    $source = $file['path'];
    $base = null;
    $base_id = isset($request['base']) ? (int) $request['base'] : 0;

    // The document is drawn on the version the browser opened (the original
    // when the file has versions): the pixels are made from that one. A
    // replace keeps the pixels it writes over as a version first.
    if (pg_file_versions_ready()) {
        if ($mode === 'replace') {
            $base = pg_file_versions_before_save((int) $file['row']['id'], $file['path'], $base_id, $user['id']);

            if (!$base) {
                pg_image_editor_photo_parts_drop($parts);
                return pg_image_editor_refusal(($base_id > 0) ? lang('Invalid request.') : lang('Sorry, the file could not be saved.'));
            }
        } elseif ($base_id > 0) {
            $base = pg_file_versions_row((int) $file['row']['id'], $base_id);

            if (!$base || ((string) $base['doc_json'] !== '')) {
                pg_image_editor_photo_parts_drop($parts);
                return pg_image_editor_refusal(lang('Invalid request.'));
            }
        }

        if ($base_id > 0) {
            $source = pg_file_versions_path($base);
        }
    } elseif ($base_id > 0) {
        pg_image_editor_photo_parts_drop($parts);
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    $pixels = pg_image_editor_photo_pixels($edit, $parts, $request, $file, $source, $export);

    if ($pixels['refusal']) {
        return $pixels['refusal'];
    }

    $report = array('data' => $pixels['data']);
    $export = $pixels['export'];

    if ($mode === 'copy') {
        $name = get_unique_name(array('name' => prepare_file_name(($export['format'] !== '') ? pg_image_editor_export_name($name, $export['format']) : $name), 'type' => 'file'));

        if (pg_upload_name_blocked($name)) {
            return pg_image_editor_refusal(pg_upload_blocked_message($name));
        }
    }

    if (!pg_image_editor_put(FILE_DIRECTORY_PATH . '/' . $name, $report['data'])) {
        return pg_image_editor_refusal(lang('Sorry, the file could not be saved.'));
    }

    $type = ($export['format'] !== '') ? strtolower(pathinfo($name, PATHINFO_EXTENSION)) : (string) $file['row']['type'];
    $record = pg_image_editor_record($mode, $name, (int) $file['row']['folder'], $type, $file['row'], $user);

    // A copy keeps no document: its pictures live in its pixels only.
    if ($mode === 'replace') {
        $record = pg_image_editor_pictures_saved($record, $request, (int) $file['row']['folder'], $user);
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_loop.php');
        $record = pg_drawing_3d_loops_saved($record, $request, (int) $file['row']['folder'], $user);
    }

    if (($mode === 'replace') && $base && ($record[0]['status'] === 'success')) {
        pg_file_versions_after_save((int) $file['row']['id'], FILE_DIRECTORY_PATH . '/' . $name, isset($request['doc_object']) ? $request['doc_object'] : null, $base, $user['id'], !empty($edit['redact']));
    }

    return $record;
}

/**
 * The parts of a photo's save the browser drew beside its document, taken
 * into temporary files and named in the recipe: the canvas grown or trimmed
 * around the picture (extend), the overlay of the layers drawn at that size,
 * the redaction's masks and the selection's areas.
 *
 * @param array  $edit    the recipe of pg_image_edit_validate()
 * @param array  $request the save's request (extend, overlay, redact, masks)
 * @param string $name    the file's stored name, the temporary files' stem
 * @return array|false array(recipe, parts for pg_image_editor_photo_pixels())
 *                     or false when one is refused (nothing is left behind)
 */
function pg_image_editor_photo_parts($edit, $request, $name)
{
    $stem = FILE_DIRECTORY_PATH . '/' . $name . '.' . (function_exists('getmypid') ? getmypid() : uniqid());
    $extend = pg_image_edit_extend(isset($request['extend']) ? $request['extend'] : null, $edit['out_w'], $edit['out_h']);
    $overlay = '';

    if ($extend === false) {
        return false;
    }

    if ($extend) {
        $edit['extend'] = $extend;
    }

    if (!empty($request['overlay'])) {
        $overlay = $stem . '.overlay.tmp';

        if (!pg_image_editor_take_png($request['overlay'], $overlay, $extend ? $extend['w'] : $edit['out_w'], $extend ? $extend['h'] : $edit['out_h'])) {
            return false;
        }

        $edit['overlay'] = $overlay;
    }

    // Step 4, the redaction: masks the browser drew of each area, burned in
    // by the engine after the colour step and before the overlay.
    $redactions = pg_image_editor_take_redactions(isset($request['redact']) ? $request['redact'] : null, $edit, $stem);

    if ($redactions === false) {
        @unlink($overlay);
        return false;
    }

    if ($redactions) {
        $edit['redact'] = $redactions;
    }

    // The selection's areas (Erase, Adjust inside), before the redaction.
    $masks = pg_image_editor_take_masks(isset($request['masks']) ? $request['masks'] : null, $edit, $stem . '.m');

    if ($masks === false) {
        @unlink($overlay);
        pg_image_editor_drop_redactions($redactions);
        return false;
    }

    if ($masks) {
        $edit['masks'] = $masks;
    }

    return array($edit, array('overlay' => $overlay, 'masks' => array_merge($redactions, $masks)));
}

// The temporary files of pg_image_editor_photo_parts(), removed.
function pg_image_editor_photo_parts_drop($parts)
{
    if ($parts['overlay'] !== '') {
        @unlink($parts['overlay']);
    }

    pg_image_editor_drop_redactions($parts['masks']);
}

/**
 * A photo's pixels from its source as a save makes them: the colour step
 * (from the browser's colour layer on a server without Imagick), the
 * recipe and the parts through the image engine, encoded in the file's
 * format or the export's, with the camera details the export keeps. The
 * parts' files are removed either way.
 *
 * @param array  $edit    the recipe with its parts
 * @param array  $parts   pg_image_editor_photo_parts()
 * @param array  $request the save's request (colour, export)
 * @param array  $file    pg_image_editor_file()
 * @param string $source  the pixels the document is drawn on
 * @param array  $export  pg_image_editor_export_options()
 * @return array refusal (or null), data (the bytes), export
 */
function pg_image_editor_photo_pixels($edit, $parts, $request, $file, $source, $export)
{
    $name = (string) $file['row']['name'];
    $layer = '';

    // The picture as it was opened, for its camera details and the quality
    // a JPEG was saved at.
    $picture = $source;
    $export = pg_image_editor_export_start($export, $request, $picture);

    // A server without Imagick has no colour matrix: the browser sends the
    // picture it loaded with the colour step done (the colour layer), of its
    // shape and no larger, and the rest is drawn from that in the file's type.
    if (!empty($request['colour']) && !empty($edit['color'])) {
        $layer = FILE_DIRECTORY_PATH . '/' . $name . '.' . (function_exists('getmypid') ? getmypid() : uniqid()) . '.colour.tmp';
        $size = pg_image_editor_take_picture($request['colour'], $layer);
        $width = ($edit['rot'] % 180) ? $edit['space_h'] : $edit['space_w'];
        $height = ($edit['rot'] % 180) ? $edit['space_w'] : $edit['space_h'];

        if (!$size || ($size[0] > $width + 0.5) || ($size[1] > $height + 0.5) || (abs($size[0] - $size[1] * $width / $height) > 1.5)) {
            @unlink($layer);
            pg_image_editor_photo_parts_drop($parts);
            return array('refusal' => pg_image_editor_refusal(lang('Invalid request.')), 'data' => null, 'export' => $export);
        }

        $source = $layer;
        $edit['color'] = null;
        $edit['type'] = $file['type'];

    } elseif (!empty($edit['color']) && !class_exists('Imagick')) {
        pg_image_editor_photo_parts_drop($parts);
        return array('refusal' => pg_image_editor_refusal(lang('Invalid request.')), 'data' => null, 'export' => $export);
    }

    // Encoded in the file's own format and size at the quality the panel
    // opens on: 92, or a JPEG's own quality when lower, so a turn, a flip or
    // a crop is not heavier than its original
    // (pg_image_editor_export_start()). The export panel's settings change
    // these.
    list($edit, $engine) = pg_image_editor_export_edit($edit, $export);
    $report = pg_image_edit_apply($source, $edit, $engine);

    if ($layer !== '') {
        @unlink($layer);
    }

    pg_image_editor_photo_parts_drop($parts);

    if (($report['status'] !== 'success') || !is_string($report['data'])) {
        return array('refusal' => pg_image_editor_refusal(pg_image_editor_report_message($report, $name)), 'data' => null, 'export' => $export);
    }

    return array('refusal' => null, 'data' => pg_image_editor_export_camera($report['data'], $export, $picture), 'export' => $export);
}

/**
 * The keys of an image editor request that carry one value: text, a number,
 * a yes or no, or an id. The document, the export and extend settings, the
 * redactions, masks, pictures and motion are lists or objects. Pure.
 *
 * @return array
 */
function pg_image_editor_single_keys()
{
    return array(
        'token', 'action', 'mode', 'file_id', 'file_name', 'folder_id', 'version_id', 'base', 'name',
        'kind', 'object_type', 'object_id', 'column', 'from', 'to', 'target', 'upload', 'family',
        'weight', 'italic', 'search', 'svg', 'png', 'on', 'picture', 'overlay', 'colour', 'size',
        'offset', 'table', 'language', 'stamp', 'fit', 'copy_name', 'after', 'page',
    );
}

/**
 * An image editor request without the one-value keys that hold a list or an
 * object, which then count as not given. (string) logged "Array to string
 * conversion" for them, and (int) read file_id, version_id, base, to or
 * target as 1: the action opened, saved over or copied file 1, where
 * pg_image_editor_request_files() and the chat attachment check before it
 * read the same value as no file. Pure.
 *
 * @param  array $request the body decoded as arrays
 * @return array
 */
function pg_image_editor_request_values($request)
{
    foreach (pg_image_editor_single_keys() as $key) {
        if (isset($request[$key]) && !is_scalar($request[$key])) {
            unset($request[$key]);
        }
    }

    return $request;
}

// A value of json_decode() without assoc as json_decode($body, true) gives
// it: objects become arrays. Pure.
function pg_image_editor_arrays($value)
{
    if (is_object($value)) {
        $value = get_object_vars($value);
    }

    if (is_array($value)) {
        foreach ($value as $key => $item) {
            if (is_object($item) || is_array($item)) {
                $value[$key] = pg_image_editor_arrays($item);
            }
        }
    }

    return $value;
}

/**
 * One request of image_editor_api.php: its JSON body, checked and answered.
 * Every answer is JSON, refusals included; a page with a "go back" link is
 * a syntax error to fetch().
 *
 *   { token, action: 'open', file_id | file_name }
 *       -> { status, file: { id, name, url, replace, notice } }
 *       (and versions, doc, base: the versions this file has)
 *   { token, action: 'save', mode: 'replace'|'copy'|'new', file_id | folder_id,
 *     doc, base? (the version the document is drawn on), overlay?, picture?
 *     and name? (new), export? (pg_image_editor_export_options(): another
 *     format makes a replace a copy) }
 *       -> { status, mode, id, name, folder, url, width, height, size }
 *   { token, action: '<name>', … }
 *       -> pg_image_editor_action_<name>($request, $user), a tool's own
 *   { token, action: 'animation', … } then a line end and a file's bytes
 *       -> the bytes in $request['binary'] (pg_image_editor_binary_body())

 * @param string $body the raw request body
 * @param array  $user validate_user()
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_api($body, $user)
{
    if (strtoupper(isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : 'GET') !== 'POST') {
        return pg_image_editor_refusal(lang('Invalid request.'), 405);
    }

    if (trim((string) $body) === '') {

        // Something was sent and nothing arrived: PHP dropped a body over
        // post_max_size before this script ran.
        if (isset($_SERVER['CONTENT_LENGTH']) && ((int) $_SERVER['CONTENT_LENGTH'] > 0)) {
            $limits = pg_upload_limits();

            return pg_image_editor_refusal(lang(array(
                'string' => 'The image is larger than this server accepts in one request ({var:1}).',
                'vars'   => convert_bytes_to_string($limits['post_max']))), 413);
        }

        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    // Decoded once, as objects: a save keeps its document as objects for the
    // version (an empty {} stays one), the rest is read as arrays. The
    // overlay and colour strings are shared, not copied.
    $objects = json_decode($body);
    $binary = '';

    // A file the browser made (action animation) follows the request's line
    // as raw bytes.
    if (!is_object($objects)) {
        list($body, $binary) = pg_image_editor_binary_body($body);
        $objects = json_decode($body);
    }

    if (!is_object($objects)) {
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    $request = pg_image_editor_request_values(pg_image_editor_arrays($objects));
    $request['doc_object'] = isset($objects->doc) ? $objects->doc : null;
    $request['binary'] = $binary;

    // Checked here, not by validate_token_field(), which reads $_POST (a JSON
    // body never fills it) and answers with a page.
    $session = isset($_SESSION['software']['token']) ? (string) $_SESSION['software']['token'] : '';
    $token = isset($request['token']) ? (string) $request['token'] : '';

    if (($session === '') || !hash_equals($session, $token)) {
        return pg_image_editor_refusal(lang('Your session expired. Reload the page and try again.'), 403, 'session');
    }

    $action = isset($request['action']) ? (string) $request['action'] : '';

    if ($action === 'open') {
        return pg_image_editor_open($request, $user);
    }

    if ($action === 'save') {
        return pg_image_editor_save($request, $user);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_hand.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_turning.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_loop.php');

    // Any other action is a tool's, pg_image_editor_action_<name>($request,
    // $user) at the end of this file. The name is checked first, so a request
    // reaches only those functions.
    if (preg_match('/^[a-z][a-z0-9_]{0,30}$/D', $action) && function_exists('pg_image_editor_action_' . $action)) {
        return call_user_func('pg_image_editor_action_' . $action, $request, $user);
    }

    return pg_image_editor_refusal(lang('Invalid request.'));
}

// ---- The tools' own parts ----
// Each tool keeps its labels, and the API actions only it asks for
// (pg_image_editor_action_<name>(), reached through pg_image_editor_api()),
// under its own line below, so tools built side by side do not change the
// same lines. The labels of a layer type are layer_<type>.

// -- Crop (pg_image_editor_crop.js) --

/**
 * The crop tool: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_crop()
{
    return array(
        'cropRatio'      => lang('Ratio'),
        'cropFree'       => lang('Freeform'),
        'cropOriginal'   => lang('Original'),
        'cropGiven'      => lang('The shape the page shows it in'),
        'rotateFlip'     => lang('Rotate and flip'),
        'rotateLeft'     => lang('Rotate left'),
        'rotateRight'    => lang('Rotate right'),
        'flipH'          => lang('Flip horizontally'),
        'flipV'          => lang('Flip vertically'),
        'straighten'     => lang('Straighten'),
        'cropShape'      => lang('Crop shape'),
        'shapeRect'      => lang('Rectangle'),
        'shapeRounded'   => lang('Rounded corners'),
        'shapeCircle'    => lang('Circle'),
        'outputSize'     => lang('Output size'),
    );
}

// -- Crop on a canvas (pg_image_editor_layercrop.js) --

/**
 * Crop on a canvas, for the one selected picture layer: the panel's line
 * when no picture is selected or the selection is not cropped there. The
 * ratio tiles and the foot bar keep the crop tool's and the core's labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_layercrop()
{
    return array(
        'layerCropNone'     => lang('Select a picture on the canvas to crop it.'),
        'layerCropVideo'    => lang('Videos are not cropped on the canvas. Select a picture to crop it.'),
        'layerCropSvg'      => lang('SVG drawings are not cropped on the canvas. Select a picture to crop it.'),
        'layerCropUnsplash' => lang('Unsplash photos are kept by their address and are not cropped. Select another picture to crop it.'),
    );
}

// -- Adjust on a canvas (pg_image_editor_layeradjust.js) --

/**
 * Adjust on a canvas, for the one selected picture layer or filled frame:
 * the panel's line when nothing there can be adjusted. The sliders and the
 * filters keep the Adjust tool's labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_layeradjust()
{
    return array(
        'layerAdjustNone' => lang('Select a picture on the canvas to adjust it.'),
    );
}

// -- Adjust (pg_image_editor_adjust.js) --

/**
 * The Adjust tool: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_adjust()
{
    return pg_image_editor_strings_duotone() + array(
        'adjustments'     => lang('Adjustments'),
        'filters'         => lang('Filters'),
        'details'         => lang('Details'),
        'adj_brightness'  => lang('Brightness'),
        'adj_contrast'    => lang('Contrast'),
        'adj_saturation'  => lang('Saturation'),
        'adj_exposure'    => lang('Exposure'),
        'adj_temperature' => lang('Temperature'),
        'adj_gamma'       => lang('Gamma'),
        'adj_vignette'    => lang('Vignette'),
        'adj_sharpen'     => lang('Sharpen'),
        'filter_none'     => lang('Original'),
        'filter_mono'     => lang('Black and white'),
        'filter_sepia'    => lang('Sepia'),
        'filter_cool'     => lang('Cool'),
        'filter_warm'     => lang('Warm'),
        'filter_fade'     => lang('Faded'),
        'filter_vivid'    => lang('Vivid'),
        'filter_noir'     => lang('Noir'),
        'filter_chrome'   => lang('Chrome'),
        'hintAdjust'      => lang('Changes show at once. Double-click a slider to set it back to 0.'),
    );
}

/**
 * Adjust's Duotone group under the filters: labels (part of Adjust's).
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_duotone()
{
    return array(
        'duotone'    => lang('Duotone'),
        'duoCustom'  => lang('Custom duotone'),
        'duoDark'    => lang('Dark color'),
        'duoLight'   => lang('Light color'),
    );
}

// -- Layers and Select (pg_image_editor_layers.js) --

/**
 * The layers and the Select tool: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_layers()
{
    return array(
        'noLayers'       => lang('No layers yet.'),
        'hintSelect'     => lang('Click a layer to select it, with Shift to add more, or drag a box over layers. Drag a layer to move it; the handles resize and turn it. Drop a picture, a video or a sound here, or paste it with Ctrl+V, to add it as a layer.'),
        'selectAll'      => lang('Select all'),
        'layer_image'    => lang('Picture'),
        'rotate'         => lang('Rotate'),
        'show'           => lang('Show'),
        'hide'           => lang('Hide'),
        'lock'           => lang('Lock'),
        'unlock'         => lang('Unlock'),
        'arrange'        => lang('Arrange'),
        'bringFront'     => lang('Bring to front'),
        'bringForward'   => lang('Bring forward'),
        'sendBackward'   => lang('Send backward'),
        'sendBack'       => lang('Send to back'),
        'align'          => lang('Align'),
        'alignLeft'      => lang('Align left'),
        'alignCenter'    => lang('Align center'),
        'alignRight'     => lang('Align right'),
        'alignTop'       => lang('Align top'),
        'alignMiddle'    => lang('Align middle'),
        'alignBottom'    => lang('Align bottom'),
        'distributeX'    => lang('Distribute horizontally'),
        'distributeY'    => lang('Distribute vertically'),
        'opacity'        => lang('Layer opacity'),
        'groupOpacity'   => lang('Group opacity'),
        'blendMode'      => lang('Blend mode'),
        'blendNormal'    => lang('Normal'),
        'blendMultiply'  => lang('Multiply'),
        'blendScreen'    => lang('Screen'),
        'blendOverlay'   => lang('Overlay blend'),
        'blendSoftLight' => lang('Soft light'),
        'duplicate'      => lang('Duplicate'),
        'delete'         => lang('Delete'),
        'groups'         => lang('Groups'),
        'groupLayers'    => lang('Group'),
        'ungroupLayers'  => lang('Ungroup'),
        'groupName'      => lang('Group {n}'),
        'groupOpen'      => lang('Show the layers in the group'),
        'groupClose'     => lang('Hide the layers in the group'),
        'clipMaskMake'    => lang('Make clipping mask'),
        'clipMaskRelease' => lang('Release clipping mask'),
        'clipMaskMark'    => lang('Clipping mask'),
        'attachTo'       => lang('Attach to'),
        'attachNone'     => lang('Not attached'),
        'attachNote'     => lang('An attached layer takes the other layer\'s move, turn and size at every moment, with its own place and keys on top.'),
        'detach'         => lang('Detach'),
        'attachedTo'     => lang('Attached to {name}'),
        'attachGroupNote' => lang('To make a layer follow this group, pick that layer alone and choose this group under Attach to.'),
    );
}

// -- Draw (pg_image_editor_draw.js) --

/**
 * The drawing tool and its mini bar kinds: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_draw()
{
    return array(
        'hintDraw'       => lang('Drag to draw. Shift: straight angles and squares.'),
        'hintEraser'     => lang('Drag over pen strokes, shapes and paths to erase them. Locked layers stay.'),
        'drawKinds'      => lang('Shapes'),
        'layer_arrow'    => lang('Arrow'),
        'layer_line'     => lang('Line'),
        'layer_rect'     => lang('Box'),
        'layer_ellipse'  => lang('Ellipse'),
        'layer_triangle' => lang('Triangle'),
        'layer_polygon'  => lang('Polygon'),
        'layer_star'     => lang('Star'),
        'layer_bubble'   => lang('Bubble'),
        'layer_pen'      => lang('Pen'),
        'eraser'         => lang('Eraser'),
        'eraserSize'     => lang('Eraser size'),
        'eraserNote'     => lang('The eraser takes away what it passes over from pen strokes, shapes and paths. Locked layers stay as they are.'),
        'drawColor'      => lang('Color'),
        'strokeWidth'    => lang('Line width'),
        'strokeThin'     => lang('Thin'),
        'strokeMedium'   => lang('Medium'),
        'strokeThick'    => lang('Thick'),
        'drawFill'       => lang('Shape fill'),
        'fillNone'       => lang('No fill'),
        'fillSolid'      => lang('Color'),
        'fillSoft'       => lang('Tint'),
        'cornerRadius'   => lang('Corner radius'),
        'sides'          => lang('Sides'),
        'starPoints'     => lang('Points'),
        'innerRatio'     => lang('Inner ratio'),
        'arrowHeads'     => lang('Arrow heads'),
        'headsEnd'       => lang('At the end'),
        'headsBoth'      => lang('Both ends'),
        'headStyle'      => lang('Head style'),
        'headFill'       => lang('Filled'),
        'headOpen'       => lang('Open'),
        'headDot'        => lang('Dot'),
        'smoothing'      => lang('Smoothing'),
        'lineStyle'      => lang('Line style'),
        'dashSolid'      => lang('Solid'),
        'dashDashed'     => lang('Dashed'),
        'dashDotted'     => lang('Dotted'),
        'drawOpacity'    => lang('Opacity'),
    );
}

// -- Fill (pg_image_editor_fill.js) --

/**
 * The Fill part of a shape's panel and its gradient bar: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_fill()
{
    return array(
        'fillGradient' => lang('Gradient'),
        'gradKind'     => lang('Gradient type'),
        'gradLinear'   => lang('Linear'),
        'gradRadial'   => lang('Radial'),
        'gradAngle'    => lang('Angle'),
        'gradReverse'  => lang('Reverse gradient'),
        'gradStops'    => lang('Gradient stops'),
        'gradStop'     => lang('Gradient stop'),
        'stopColor'    => lang('Stop color'),
        // A ground's and a text background's gradient, ready ones, blobs.
        'readyGradients' => lang('Ready gradients'),
        'readyGradient'  => lang('Ready gradient'),
        'readyFirstRow'  => lang('First row: Site colours'),
        'colorBlobs'     => lang('Color blobs'),
        'blobColors'     => lang('Colors'),
        'blobsCount'     => lang('3 to 5 colors'),
        'softness'       => lang('Softness'),
        'shuffle'        => lang('Shuffle'),
        'addColor'       => lang('Add a color'),
        'removeColor'    => lang('Remove the selected color'),
        // A text's own fill: a picture cut to the letters, or the outline alone.
        'fillPicture'       => lang('Picture'),
        'fillChoosePicture' => lang('Choose a picture'),
        'fillHollow'        => lang('Hollow'),
    );
}

// -- Texture (pg_image_editor_texture.js) --

/**
 * The Texture part of a layer's and a blank canvas's ground panel: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_texture()
{
    return array(
        'texture'         => lang('Texture'),
        'textureNone'     => lang('No texture'),
        'textureGrain'    => lang('Grain'),
        'texturePaper'    => lang('Paper'),
        'textureDots'     => lang('Dots'),
        'textureStrength' => lang('Strength'),
        'textureSize'     => lang('Size'),
    );
}

// -- Glass (pg_image_editor_glass.js) --

/**
 * Glass on a drawn rect or ellipse: the Fill part's tile and its rows.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_glass()
{
    return array(
        'fillGlass'     => lang('Glass'),
        'glassBlur'     => lang('Blurriness'),
        'glassTint'     => lang('Glass tint'),
        'glassStrength' => lang('Strength'),
        'glassEdge'     => lang('Edge light'),
    );
}

// -- Shadow (pg_image_editor_shadow.js) --

/**
 * The Shadow part of the Text, Draw, Sticker and Select panels: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_shadow()
{
    return array(
        'shadow'         => lang('Shadow'),
        'shadowNone'     => lang('No shadow'),
        'shadowSoft'     => lang('Soft'),
        'shadowHard'     => lang('Hard'),
        'shadowGlow'     => lang('Glow'),
        'shadowColor'    => lang('Color'),
        'shadowBlur'     => lang('Blurriness'),
        'shadowDistance' => lang('Distance'),
        'shadowAngle'    => lang('Angle'),
    );
}

// -- Soft edge and Inner light (pg_image_editor_light.js) --

/**
 * The two parts after Shadow of the same panels: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_light()
{
    return array(
        'softEdge'    => lang('Soft edge'),
        'innerLight'  => lang('Inner light'),
        'innerNone'   => lang('None'),
        'innerSlight' => lang('Slight'),
        'innerStrong' => lang('Strong'),
        'innerLit'    => lang('Lit edge'),
        'innerShaded' => lang('Shaded edge'),
        'innerSize'   => lang('Size'),
        'innerAngle'  => lang('Angle'),
    );
}

// -- Text (pg_image_editor_text.js) --

/**
 * The text tool: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_text()
{
    return array(
        'layer_text'          => lang('Text'),
        'hintText'            => lang('Click an empty spot to add a text there, a layer to select it. Double-click a text to change it; the handles size and turn it.'),
        'textPlaceholder'     => lang('Type here'),
        'textNoteAdd'         => lang('Click anywhere on the image to add text.'),
        'textNoteEdit'        => lang('Text stays a layer; double-click it to change it later.'),
        'textNoteLanguages'   => lang('Text layers are translated into the site\'s other languages.'),
        'textAdd'             => lang('Add text'),
        'textColor'           => lang('Text color'),
        'textFont'            => lang('Font'),
        'textFontSans'        => lang('Clean'),
        'textFontSerif'       => lang('Classic'),
        'textFontHand'        => lang('Handwritten'),
        'textFontDisplay'     => lang('Poster'),
        'textFontMono'        => lang('Monospace'),
        'textSize'            => lang('Size'),
        'textCurve'           => lang('Curve'),
        'textStyle'           => lang('Style and alignment'),
        'textBold'            => lang('Bold'),
        'textOneWeight'       => lang('This font has one weight. Bold returns with a font that has it.'),
        'textItalic'          => lang('Italic'),
        'textAlignLeft'       => lang('Align text left'),
        'textAlignCenter'     => lang('Center text'),
        'textAlignRight'      => lang('Align text right'),
        'textBackground'      => lang('Text background'),
        'textWeight'          => lang('Font weight'),
        'textWeight300'       => lang('Light (300)'),
        'textWeight400'       => lang('Regular (400)'),
        'textWeight500'       => lang('Medium (500)'),
        'textWeight600'       => lang('Semibold (600)'),
        'textWeight700'       => lang('Bold (700)'),
        'textWeight800'       => lang('Extra bold (800)'),
        'textWeight900'       => lang('Heavy (900)'),
        'textLineHeight'      => lang('Line height'),
        'textSpacing'         => lang('Letter spacing'),
        'textPadding'         => lang('Padding'),
        'textRadius'          => lang('Corner radius'),
        'textOutline'         => lang('Text outline'),
        'textOutlineWidth'    => lang('Outline width'),
    ) + pg_image_editor_strings_text_effects() + pg_image_editor_strings_text_marks();
}

/**
 * The text tool's Highlight part: the marks' kinds, colour and button.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_text_marks()
{
    return array(
        'textHighlight'     => lang('Highlight'),
        'textMarkMarker'    => lang('Highlighter'),
        'textMarkBrush'     => lang('Brush'),
        'textMarkUnderline' => lang('Underline'),
        'textMarkColor'     => lang('Color'),
        'textMarkHint'      => lang('Select words to highlight'),
        'textMarkRemove'    => lang('Remove highlight'),
    );
}

/**
 * The text tool's Effects part: labels beside the shadow's
 * (pg_image_editor_strings_shadow()).
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_text_effects()
{
    return array(
        'textEffects'    => lang('Effects'),
        'textEffectNone' => lang('None'),
        'textEcho'       => lang('Echo'),
        'textSplice'     => lang('Splice'),
        'textEchoCopies' => lang('Copies'),
    );
}

/**
 * Action text_fonts: the font families the site's styles load from Google
 * Fonts (style_custom_fonts, the JSON list the designer writes), for the
 * text tool's font list. Families only, cleaned as the editor quotes them.
 *
 *   { token, action: 'text_fonts' } -> { status, fonts: [family, ...] }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_text_fonts($request, $user)
{
    $fonts = array();

    if (pg_schema_has('style', 'style_custom_fonts')) {
        $rows = db_values("SELECT DISTINCT style_custom_fonts FROM style WHERE style_custom_fonts != ''");

        foreach (is_array($rows) ? $rows : array() as $json) {
            foreach (pg_image_editor_text_families($json) as $family) {
                $fonts[strtolower($family)] = $family;
            }
        }
    }

    natcasesort($fonts);

    return array(array('status' => 'success', 'fonts' => array_values(array_slice($fonts, 0, 60))), 200);
}

/**
 * The enabled families of one style_custom_fonts value: the JSON list of
 * { family, weights, enabled }; the older one-URL-a-line form names none.
 *
 * @return array families, cleaned to letters, digits, spaces and - _ .
 */
function pg_image_editor_text_families($json)
{
    $list = json_decode((string) $json, true);
    $out = array();

    foreach (is_array($list) ? $list : array() as $font) {
        if (!is_array($font) || (isset($font['enabled']) && ($font['enabled'] === false)) || empty($font['family']) || !is_string($font['family'])) {
            continue;
        }

        $family = trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z0-9 _\-.]/', '', $font['family'])));

        if ($family !== '') {
            $out[] = mb_substr($family, 0, 60);
        }
    }

    return $out;
}

// -- Stickers and frames (pg_image_editor_sticker.js) --

/**
 * The sticker and frame tools: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_sticker()
{
    return array(
        'layer_sticker'   => lang('Sticker'),
        'stickerPercent'  => lang('20%'),
        'stickerNew'      => lang('NEW'),
        'stickerSale'     => lang('SALE'),
        'stickerSold'     => lang('SOLD OUT'),
        'stickerHello'    => lang('Hello!'),
        'stickerBurst'    => lang('Burst'),
        'stickerCheck'    => lang('Check mark'),
        'stickerStar'     => lang('Star'),
        'stickerHeart'    => lang('Heart'),
        'stickerColor'    => lang('Sticker color'),
        'stickerInk'      => lang('Text color'),
        'stickerLabel'    => lang('Sticker text'),
        'stickerDetails'  => lang('Details'),
        'stickerFiles'    => lang('Picture from Files'),
        'stickerFilesFind' => lang('Search pictures'),
        'stickerFilesNone' => lang('No pictures found.'),
        'stickerFilesError' => lang('The pictures could not be loaded.'),
        'hintSticker'     => lang('Click a sticker, then move it into place'),
        'frameNone'       => lang('None'),
        'frameLine'       => lang('Thin line'),
        'frameThick'      => lang('Thick edge'),
        'framePolaroid'   => lang('Polaroid'),
        'frameCorners'    => lang('Corners'),
        'frameColor'      => lang('Color'),
        'frameWidth'      => lang('Thickness'),
        'frameBackground' => lang('Background'),
        'hintFrame'       => lang('The frame is added to the saved image'),
    );
}

/**
 * The image files a sticker may be made from, out of files rows: the
 * pictures a browser draws, in the folders the user may reach.
 *
 * @param array      $rows    files rows (id, name, type, folder, image_width, image_height)
 * @param array|null $folders the folder ids a role-3 user may reach; null for every folder
 * @param bool       $svg     SVG files too (Import in the top bar), marked svg
 * @return array [{ id, name, url, width, height, svg? }]
 */
function pg_image_editor_sticker_rows($rows, $folders, $svg = false)
{
    $types = array('jpg', 'jpeg', 'png', 'gif', 'webp');
    $list = array();

    if ($svg) {
        $types[] = 'svg';
    }

    foreach ($rows as $row) {
        $type = strtolower((string) $row['type']);

        if (!in_array($type, $types, true)) {
            continue;
        }

        if (($folders !== null) && !in_array((int) $row['folder'], array_map('intval', $folders), true)) {
            continue;
        }

        $list[] = array(
            'id'     => (int) $row['id'],
            'name'   => (string) $row['name'],
            'url'    => PATH . encode_url_path((string) $row['name']),
            'width'  => (int) $row['image_width'],
            'height' => (int) $row['image_height']);

        if ($svg) {
            $list[count($list) - 1]['svg'] = ($type === 'svg');
        }
    }

    return $list;
}

/**
 * The WHERE clause of the sticker panel's listing: pictures only, none in
 * the Recycle Bin (pg_image_editor_file() treats those as offline), no ERP
 * document (expense receipts and signatures are personal data kept in
 * read-only virtual folders, left out like every other picker does), a
 * role-3 user's folders only, and the name search. The folders are filtered
 * here, before the LIMIT, so a user whose folders hold none of the newest
 * pictures still sees theirs.
 *
 * @param string     $search    the name search ('' for none)
 * @param array|null $folders   the folder ids a role-3 user may reach; null for every folder
 * @param array      $bin       the Recycle Bin's folder ids
 * @param bool|null  $erp_ready whether files.erp_doc_type exists; null asks the schema
 * @param bool       $svg       SVG files too (Import in the top bar)
 * @return string|null the clause, or null when the user may reach no folder
 */
function pg_image_editor_sticker_where($search, $folders, $bin, $erp_ready = null, $svg = false)
{
    if ($erp_ready === null) {
        $erp_ready = function_exists('waf_table_has_column') && waf_table_has_column('files', 'erp_doc_type');
    }

    $where = "(type IN ('jpg', 'jpeg', 'png', 'gif', 'webp'" . ($svg ? ", 'svg'" : '') . ")) AND (name != '')" . ($erp_ready ? " AND (erp_doc_type = '')" : '');
    // A volunteer's document is never offered (it opens for its programme's
    // people only).
    $where .= pg_volunteer_doc_files_sql();
    $ids = function ($list) {
        return implode(', ', array_map(function ($id) { return "'" . (int) $id . "'"; }, $list));
    };

    if ($folders !== null) {
        $folders = array_values(array_diff(array_map('intval', $folders), array_map('intval', $bin)));

        if (!$folders) {
            return null;
        }

        $where .= ' AND (folder IN (' . $ids($folders) . '))';
    } elseif ($bin) {
        $where .= ' AND (folder NOT IN (' . $ids($bin) . '))';
    }

    if ($search !== '') {
        $where .= " AND (name LIKE '" . e(pg_list_like_pattern($search)) . "')";
    }

    return $where;
}

/**
 * The folders whose files the editor's lists of Files leave out: the
 * Recycle Bin's, and the Workspace folder with every folder below it, whose
 * files belong to the conversation they were posted in (the File Manager's
 * lists and the picker close it too). Without it a member of staff saw the
 * names of every private channel's and note's pictures, sounds and videos.
 *
 * @return int[]
 */
function pg_image_editor_closed_folder_ids()
{
    $workspace = pg_schema_has('config', 'ws_folder_id') ? (int) db_value("SELECT ws_folder_id FROM config") : 0;

    return pg_image_editor_closed_folders_of(pg_recycle_bin_folder_ids(), $workspace, ($workspace > 0) ? db_items("SELECT folder_id, folder_parent FROM folder") : array());
}

/**
 * pg_image_editor_closed_folder_ids() from its parts: the bin's ids, the
 * Workspace folder's id (0 for none) and the folder rows (folder_id,
 * folder_parent). Pure.
 *
 * @return int[]
 */
function pg_image_editor_closed_folders_of($bin, $workspace, $rows)
{
    $ids = array_map('intval', (array) $bin);

    if ((int) $workspace <= 0) {
        return $ids;
    }

    $children = array();

    foreach ((array) $rows as $row) {
        $children[(int) $row['folder_parent']][] = (int) $row['folder_id'];
    }

    $stack = array((int) $workspace);

    while ($stack) {
        $folder = array_pop($stack);

        if (in_array($folder, $ids, true)) {
            continue;
        }

        $ids[] = $folder;

        foreach (isset($children[$folder]) ? $children[$folder] : array() as $child) {
            $stack[] = $child;
        }
    }

    return $ids;
}

/**
 * Action sticker_files: the newest pictures in Files, or those whose name
 * holds the search, for the sticker panel's "Picture from Files" and, with
 * svg, SVG files too for Import in the top bar. Read only; a role-3 user
 * sees the folders they may edit, as the File Manager shows them.
 *
 *   { search?: string, svg?: bool } -> { status, files: [{ id, name, url, width, height, svg? }] }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_sticker_files($request, $user)
{
    $search = (isset($request['search']) && is_string($request['search'])) ? trim(mb_substr($request['search'], 0, 100)) : '';
    $folders = ((int) $user['role'] === 3) ? get_folders_that_user_has_access_to($user['id']) : null;
    $svg = !empty($request['svg']);
    $where = pg_image_editor_sticker_where($search, $folders, pg_image_editor_closed_folder_ids(), null, $svg);
    $rows = ($where === null) ? array() : db_items(
        "SELECT id, name, type, folder, image_width, image_height
        FROM files
        WHERE $where" . pg_picture_tr_hidden_sql('id') . "
        ORDER BY timestamp DESC
        LIMIT 60");

    return array(array(
        'status' => 'success',
        'files'  => pg_image_editor_sticker_rows(is_array($rows) ? $rows : array(), $folders, $svg)), 200);
}

// -- Redact (pg_image_editor_redact.js) --

/**
 * The redaction tool: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_redact()
{
    return array(
        'layer_redact'     => lang('Redaction'),
        'redactMethod'     => lang('Method'),
        'redactPixel'      => lang('Pixelate'),
        'redactBlur'       => lang('Blur'),
        'redactSolid'      => lang('Solid box'),
        'redactArea'       => lang('Area'),
        'redactBox'        => lang('Box'),
        'redactBrush'      => lang('Brush'),
        'redactBrushSize'  => lang('Brush size'),
        'redactStrength'   => lang('Strength'),
        'redactIntro'      => lang('Drag over the area you want to hide.'),
        'redactNote'       => lang('Saving burns the redaction into the image and removes its metadata. Earlier versions stay in Versions, where anyone who may edit this folder can restore them; Save as a copy leaves this file as it is.'),
        'hintRedact'       => lang('Drag over the area to hide'));
}

// The redaction's methods (the model's REDACT_MODES).
function pg_image_edit_redact_modes()
{
    return array('pixel', 'blur', 'solid');
}

/**
 * The block of a pixelation and the radius (sigma) of a blur in output
 * pixels: shares of the longer side of the turned picture, as the preview
 * draws them (redactSizes() of the model, in its units), times the output's
 * scale. Pure.
 *
 * @param float $strength  1-100
 * @param float $space_max the longer side of the turned picture
 * @param float $scale     output pixels per turned-picture pixel
 * @return array block (int), sigma (float)
 */
function pg_image_edit_redact_sizes($strength, $space_max, $scale)
{
    $block = max(4, round($strength / 100 * 0.035 * $space_max));
    $sigma = max(2, $strength / 100 * 0.02 * $space_max);

    return array(
        'block' => max(2, (int) round($block * $scale)),
        'sigma' => max(1.0, round($sigma * $scale * 10) / 10));
}

/**
 * The redacted areas of a save, checked and their masks written next to
 * $prefix: each { mode, strength, x, y, mask } with the mask a PNG data: URL
 * whose opaque pixels are the area, its box at x, y inside the output.
 *
 * @param mixed  $regions the request's redact list
 * @param array  $edit    the recipe of pg_image_edit_validate()
 * @param string $prefix  path the mask files start with
 * @return array|false the engine's redact list (mode, block, sigma, x, y, w,
 *                     h, mask), an empty one for none; false when refused
 *                     (masks already written are removed)
 */
function pg_image_editor_take_redactions($regions, $edit, $prefix)
{
    if (($regions === null) || ($regions === array())) {
        return array();
    }

    if (!is_array($regions) || (count($regions) > 50)) {
        return false;
    }

    $crop_w = !empty($edit['crop']) ? $edit['crop']['w'] : $edit['space_w'];
    $scale = $edit['out_w'] / max(1, $crop_w);
    $space_max = max($edit['space_w'], $edit['space_h']);
    $list = array();

    foreach (array_values($regions) as $i => $region) {
        $mode = (is_array($region) && isset($region['mode'])) ? $region['mode'] : null;
        $strength = isset($region['strength']) ? pg_image_edit_number($region['strength'], 1, 100) : null;
        $x = isset($region['x']) ? pg_image_edit_number($region['x'], 0, $edit['out_w'] - 1) : null;
        $y = isset($region['y']) ? pg_image_edit_number($region['y'], 0, $edit['out_h'] - 1) : null;
        $path = $prefix . '.' . $i . '.redact.tmp';
        $size = (!is_string($mode) || !in_array($mode, pg_image_edit_redact_modes(), true) || ($strength === null) || ($x === null) || ($y === null) || ($x != floor($x)) || ($y != floor($y)) || !is_string(isset($region['mask']) ? $region['mask'] : null) || (strncmp($region['mask'], 'data:image/png;', 15) !== 0))
            ? false
            : pg_image_editor_take_picture($region['mask'], $path);

        if (!$size || ($x + $size[0] > $edit['out_w']) || ($y + $size[1] > $edit['out_h'])) {
            if ($size) {
                @unlink($path);
            }

            pg_image_editor_drop_redactions($list);
            return false;
        }

        $sizes = pg_image_edit_redact_sizes($strength, $space_max, $scale);
        $list[] = array('mode' => $mode, 'block' => $sizes['block'], 'sigma' => $sizes['sigma'], 'x' => (int) $x, 'y' => (int) $y, 'w' => (int) $size[0], 'h' => (int) $size[1], 'mask' => $path);
    }

    return $list;
}

/**
 * The colour step of an Adjust inside area: its adjustments and filter
 * checked as the document's are, summed and kept in range. Pure.
 *
 * @return array|null|false pg_image_edit_color()'s answer (null for no
 *                          change); false when a value is refused
 */
function pg_image_editor_mask_color($adjust, $filter)
{
    $ranges = pg_image_edit_adjust_ranges();
    $filters = pg_image_edit_filters();

    if (!is_array($adjust) || !is_string($filter) || !isset($filters[$filter])) {
        return false;
    }

    foreach ($adjust as $key => $value) {
        if (!isset($ranges[$key]) || (pg_image_edit_number($value, $ranges[$key][0], $ranges[$key][1]) === null)) {
            return false;
        }
    }

    $values = array();

    foreach ($ranges as $key => $range) {
        $sum = (isset($adjust[$key]) ? $adjust[$key] : 0) + (isset($filters[$filter][$key]) ? $filters[$filter][$key] : 0);
        $values[$key] = max($range[0], min($range[1], (int) round($sum)));
    }

    return pg_image_edit_color($values);
}

/**
 * The selection's areas of a save (Erase and Adjust inside layers, E27b),
 * checked and their masks written next to $prefix: each { op, x, y, mask }
 * with the mask a PNG data: URL whose opaque pixels are the area, its box
 * at x, y inside the output; an erase takes at most one of fill
 * ('#rrggbb'), blur (the picture under it blurred, a radius of 0.5-250
 * output pixels) or picture (a PNG or JPEG data: URL the browser drew at
 * the mask's size, Remove background's picture from Files); a colour area
 * adjust and filter as the document's.
 *
 * @param mixed  $areas  the request's masks list
 * @param array  $edit   the recipe of pg_image_edit_validate()
 * @param string $prefix path the mask files start with
 * @return array|false the engine's masks list (op, x, y, w, h, mask, fill,
 *                     blur, picture, color), an empty one for none; false
 *                     when refused
 *                     (masks already written are removed)
 */
function pg_image_editor_take_masks($areas, $edit, $prefix)
{
    if (($areas === null) || ($areas === array())) {
        return array();
    }

    if (!is_array($areas) || (count($areas) > 50)) {
        return false;
    }

    $list = array();

    foreach (array_values($areas) as $i => $area) {
        $op = (is_array($area) && isset($area['op'])) ? $area['op'] : null;
        $x = isset($area['x']) ? pg_image_edit_number($area['x'], 0, $edit['out_w'] - 1) : null;
        $y = isset($area['y']) ? pg_image_edit_number($area['y'], 0, $edit['out_h'] - 1) : null;
        $fill = null;
        $blur = null;
        $picture = null;
        $color = null;
        $ok = (($op === 'erase') || ($op === 'color')) && ($x !== null) && ($y !== null) && ($x == floor($x)) && ($y == floor($y))
            && is_string(isset($area['mask']) ? $area['mask'] : null) && (strncmp($area['mask'], 'data:image/png;', 15) === 0);

        if ($ok && ($op === 'erase') && isset($area['fill'])) {
            $ok = is_string($area['fill']) && preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $area['fill'], $m);
            $fill = $ok ? array(hexdec($m[1]), hexdec($m[2]), hexdec($m[3])) : null;
        }

        if ($ok && ($op === 'erase') && isset($area['blur'])) {
            $blur = pg_image_edit_number($area['blur'], 0.5, 250);
            $ok = ($blur !== null) && !$fill;
        }

        // The picture is taken once the mask's size is known.
        if ($ok && ($op === 'erase') && isset($area['picture'])) {
            $ok = is_string($area['picture']) && !$fill && ($blur === null);
        }

        if ($ok && ($op === 'color')) {
            $color = pg_image_editor_mask_color(isset($area['adjust']) ? $area['adjust'] : array(), isset($area['filter']) ? $area['filter'] : 'none');
            $ok = ($color !== false);

            // An area without a change has nothing to draw.
            if ($ok && !$color) {
                continue;
            }
        }

        $path = $prefix . '.' . $i . '.mask.tmp';
        $size = $ok ? pg_image_editor_take_picture($area['mask'], $path) : false;
        $ok = $size && ($x + $size[0] <= $edit['out_w']) && ($y + $size[1] <= $edit['out_h']);

        if ($ok && isset($area['picture'])) {
            $picture = $prefix . '.' . $i . '.fill.tmp';
            $fill_size = pg_image_editor_take_picture($area['picture'], $picture);
            $ok = $fill_size && ((int) $fill_size[0] === (int) $size[0]) && ((int) $fill_size[1] === (int) $size[1]);

            if ($fill_size && !$ok) {
                @unlink($picture);
            }
        }

        if (!$ok) {
            if ($size) {
                @unlink($path);
            }

            pg_image_editor_drop_redactions($list);
            return false;
        }

        $list[] = array('op' => $op, 'x' => (int) $x, 'y' => (int) $y, 'w' => (int) $size[0], 'h' => (int) $size[1], 'mask' => $path, 'fill' => $fill,
            'blur' => $blur, 'picture' => $picture, 'color' => $color);
    }

    return $list;
}

// The mask files of pg_image_editor_take_redactions() and
// pg_image_editor_take_masks(), removed.
function pg_image_editor_drop_redactions($list)
{
    foreach ((array) $list as $region) {
        @unlink($region['mask']);

        if (!empty($region['picture'])) {
            @unlink($region['picture']);
        }
    }
}

// -- Versions (pg_image_editor_versions.js) --
// A replace save keeps versions of the file in file_versions (2026.11.0,
// docs/memory/ui/image-editor-versions.md): a base row holds pixels and no
// document (version 1, the original, copied before the first save writes
// over the file; later ones where the file changed outside the editor); a
// save row holds the result pixels and the document, whose source.base names
// the base row it was drawn on. Opening loads that base and the document, so
// layers and texts edit again. The pixels lie under data/file_versions/,
// served only through this API.

/**
 * The versions drawer: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_versions()
{
    return array(
        'versions'          => lang('Versions'),
        'versionsIntro'     => lang('Every save becomes a new version. Texts and shapes are kept as layers, so they can be changed later.'),
        'versionN'          => lang('Version {n}'),
        'versionLatest'     => lang('Latest'),
        'versionOriginal'   => lang('Original upload'),
        'versionSaved'      => lang('Saved in the Artifact Canvas'),
        'versionRestored'   => lang('Restored from an earlier version'),
        'versionRedacted'   => lang('Saved with redaction'),
        'versionYou'        => lang('You'),
        'versionRestore'    => lang('Restore'),
        'versionRestoreAsk' => lang('Discard changes and restore'),
        'versionDelete'     => lang('Delete version'),
        'versionPreview'    => lang('Preview'),
        'versionPreviewing' => lang('Previewing version {n}'),
        'versionEndPreview' => lang('Back to editing'),
        'versionsNone'      => lang('No versions yet. The first save keeps the original.'),
        'versionsError'     => lang('The versions could not be loaded.'),
        'conflictTitle'     => lang('This canvas was changed after you opened it.'),
        'conflictBy'        => lang('{name} saved a newer version on {when}.'),
        'conflictMine'      => lang('You saved a newer version on {when}, in another window.'),
        'conflictWhen'      => lang('A newer version was saved on {when}.'),
        'conflictKeep'      => lang('Both stay in the canvas\'s versions, so either can be put back. To keep yours as a file of its own, use Save as a copy.'),
        'conflictSave'      => lang('Save mine as the newest'),
        'conflictOpen'      => lang('Open the newer one'),
        'conflictOpenAsk'   => lang('Your changes are not saved. Open the newer one anyway?'),
        'conflictDiscard'   => lang('Discard changes and open'),
        'versionRestoredMsg' => lang('Version {n} restored.'),
        'versionsKeep'      => lang('The original and the last 10 saves are kept.'));
}

// How many saves are kept besides version 1, the original (#4203).
function pg_file_versions_keep()
{
    return 10;
}

/**
 * The base rows the saves among $rows are drawn on: while such a save is
 * kept, its base stays, or it would reopen with its layers drawn in. Both
 * the retention and Delete version ask here. Pure.
 *
 * @param array $rows version_no and base_no, as pg_file_versions_pruned()
 *                    takes them
 * @return int[] version numbers, each once
 */
function pg_file_versions_bases($rows)
{
    $bases = array();

    foreach ($rows as $row) {
        $base_no = isset($row['base_no']) ? (int) $row['base_no'] : 0;

        // A base row names itself, which keeps nothing.
        if (($base_no > 0) && ($base_no !== (int) $row['version_no'])) {
            $bases[$base_no] = $base_no;
        }
    }

    return array_values($bases);
}

/**
 * The version ids the retention removes: every row but version 1, the newest
 * pg_file_versions_keep() and the base rows those are drawn on (a save whose
 * base went would reopen with its layers drawn in). Pure.
 *
 * @param array $rows version_id, version_no and base_no (the version_no of
 *                    the base row it is drawn on; its own for a base row, 0
 *                    when unknown) of one file's rows
 * @return int[] version ids, oldest first
 */
function pg_file_versions_pruned($rows)
{
    $saves = array();

    foreach ($rows as $row) {
        if ((int) $row['version_no'] > 1) {
            $saves[(int) $row['version_no']] = $row;
        }
    }

    krsort($saves);

    $bases = pg_file_versions_bases(array_slice($saves, 0, pg_file_versions_keep(), true));
    $removed = array();

    foreach (array_slice($saves, pg_file_versions_keep(), null, true) as $no => $row) {
        if (!in_array($no, $bases, true)) {
            $removed[$no] = (int) $row['version_id'];
        }
    }

    ksort($removed);

    return array_values($removed);
}

/**
 * A version's file name under data/file_versions/: the file, the version and
 * a digest, so no name repeats and nothing a user typed reaches the path.
 * Pure.
 *
 * @return string '' for a part that cannot be used
 */
function pg_file_versions_stored_name($file_id, $version_no, $format, $digest)
{
    $format = strtolower((string) $format);

    if (((int) $file_id <= 0) || ((int) $version_no <= 0) || !preg_match('/^[a-z0-9]{1,8}$/', $format) || !preg_match('/^[a-f0-9]{8,}$/', (string) $digest)) {
        return '';
    }

    return (int) $file_id . '-' . (int) $version_no . '-' . substr((string) $digest, 0, 16) . '.' . $format;
}

/**
 * Whether a document may be kept in a version row: at most 1 MB and no
 * picture inside it (a pasted picture is a data: URL). One that may not is
 * kept as a base row: its pixels, the layers drawn in. Pure.
 */
function pg_file_versions_doc_storable($json)
{
    $json = (string) $json;

    return ($json !== '') && (strlen($json) <= 1048576) && !preg_match('#data:[a-z]+\\\\?/[a-z0-9.+-]+;base64,#i', $json);
}

/**
 * The version_no of the base row a version was drawn on: its own for a base
 * row, the document's source.base for a save row, 0 when unknown. Pure.
 */
function pg_file_versions_base_no($row)
{
    if ((string) $row['doc_json'] === '') {
        return (int) $row['version_no'];
    }

    $doc = json_decode((string) $row['doc_json'], true);

    return (is_array($doc) && isset($doc['source']['base']) && is_int($doc['source']['base'])) ? $doc['source']['base'] : 0;
}

/**
 * The document a save row keeps: the browser's (decoded as objects), with
 * the base it was drawn on, as JSON; '' when it may not be kept
 * (pg_file_versions_doc_storable()). Pure.
 */
function pg_file_versions_doc_json($doc, $base_no)
{
    // An object from json_decode() without assoc keeps an empty {} an object;
    // as an array it would come back as [] and lose what a tool adds to it.
    if (!is_object($doc) || !isset($doc->source) || !is_object($doc->source)) {
        return '';
    }

    $doc = pg_image_editor_doc_svg_clean(pg_image_editor_animation_strip(clone $doc));
    $doc->source = clone $doc->source;
    $doc->source->base = (int) $base_no;
    $json = json_encode($doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    return pg_file_versions_doc_storable($json) ? $json : '';
}

function pg_file_versions_dir()
{
    return PG_FUNCTIONS_DIR . '/data/file_versions';
}

// Before the 2026.11.0 upgrade has run there is no table: saves keep no
// versions.
function pg_file_versions_ready()
{
    return pg_schema_has('file_versions');
}

/**
 * One file's versions, oldest first, without their documents.
 *
 * @return array rows
 */
function pg_file_versions_rows($file_id)
{
    $rows = db_items("SELECT version_id, file_id, version_no, doc_hash, stored_name, format, width, height, size, redacted, user_id, source, created_at, (doc_json <> '') AS has_doc FROM file_versions WHERE file_id = '" . (int) $file_id . "' ORDER BY version_no");

    return is_array($rows) ? $rows : array();
}

/**
 * Rows of pg_file_versions_rows() with base_no, the version_no of the base
 * row each is drawn on. The documents are read one at a time: each may be
 * 1 MB.
 *
 * @return array rows
 */
function pg_file_versions_with_base_no($rows)
{
    foreach ($rows as $i => $row) {
        $rows[$i]['base_no'] = empty($row['has_doc'])
            ? (int) $row['version_no']
            : pg_file_versions_base_no(array('version_no' => $row['version_no'], 'doc_json' => (string) db_value("SELECT doc_json FROM file_versions WHERE version_id = '" . (int) $row['version_id'] . "'")));
    }

    return $rows;
}

/**
 * Whether a kept save is drawn on this version: a base row whose version_no
 * is among pg_file_versions_bases(). Pure.
 *
 * @param array $row   version_no and has_doc
 * @param int[] $bases
 * @return bool
 */
function pg_file_versions_is_base($row, $bases)
{
    return empty($row['has_doc']) && in_array((int) $row['version_no'], $bases, true);
}

// One version of a file with its document, or null.
function pg_file_versions_row($file_id, $version_id)
{
    $row = db_item("SELECT * FROM file_versions WHERE file_id = '" . (int) $file_id . "' AND version_id = '" . (int) $version_id . "' LIMIT 1");

    return $row ? $row : null;
}

function pg_file_versions_newest($file_id)
{
    $row = db_item("SELECT * FROM file_versions WHERE file_id = '" . (int) $file_id . "' ORDER BY version_no DESC LIMIT 1");

    return $row ? $row : null;
}

// The newest version_no of a file, 0 when it has none (or no table yet).
function pg_file_versions_newest_no($file_id)
{
    return pg_file_versions_ready() ? (int) db_value("SELECT MAX(version_no) FROM file_versions WHERE file_id = '" . (int) $file_id . "'") : 0;
}

function pg_file_versions_path($row)
{
    return pg_file_versions_dir() . '/' . basename((string) $row['stored_name']);
}

// Whether the file holds the version's pixels, byte for byte: false once
// the file was changed outside the editor (rotated, optimized, uploaded over).
function pg_file_versions_matches_file($row, $path)
{
    $version = pg_file_versions_path($row);

    clearstatcache();

    return is_file($path) && is_file($version) && ((int) @filesize($path) === (int) @filesize($version)) && (sha1_file($path) === sha1_file($version));
}

/**
 * A new version of the file from the picture at $source_path, copied under
 * data/file_versions/.
 *
 * @param int    $file_id
 * @param string $source_path the pixels
 * @param string $doc_json    '' for a base row
 * @param string $source      save, restore, redact, copy or new
 * @param int    $user_id
 * @param bool   $redacted a save that burned a redaction in
 * @param string $animation the format of an animation the editor saved
 * @param int    $after     the version the write was made against: when
 *                          another version came since, nothing is written
 *                          (0 writes over whatever is newest)
 * @param int    $from      the newest version of the file this new one took
 *                          the place of: the numbers go on after it
 * @return array|null the row written
 */
function pg_file_versions_add($file_id, $source_path, $doc_json, $source, $user_id, $redacted = false, $animation = '', $after = 0, $from = 0)
{
    $size = @getimagesize($source_path);
    $bytes = (int) @filesize($source_path);
    $formats = array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp', IMAGETYPE_BMP => 'bmp');

    if (defined('IMAGETYPE_AVIF')) {
        $formats[IMAGETYPE_AVIF] = 'avif'; // phpcs:ignore PHPCompatibility.Constants.NewConstants.imagetype_avifFound -- guarded by defined()
    }

    // An animation the editor saved that is no picture (a video, a PDF)
    // is kept under its own extension, without a size.
    if (!$size && ($animation !== '') && (array_key_exists($animation, pg_image_editor_animation_formats()) || ($animation === 'pptx')) && ($bytes > 0)) {
        $size = array(0, 0, $animation);
        $formats[$animation] = $animation;
    }

    if (!$size || ($bytes <= 0) || !isset($formats[$size[2]])) {
        return null;
    }

    $dir = pg_file_versions_dir();

    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return null;
    }

    $version_no = pg_file_versions_next_no((int) db_value("SELECT MAX(version_no) FROM file_versions WHERE file_id = '" . (int) $file_id . "'"), $after, $from);

    if ($version_no === 0) {
        return null;
    }

    $name = pg_file_versions_stored_name($file_id, $version_no, $formats[$size[2]], sha1(uniqid((string) mt_rand(), true) . $source_path));
    $path = $dir . '/' . $name;

    if (($name === '') || !@copy($source_path, $path)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_version_rows.php');

    $version_id = pg_file_version_insert(array(
        'file_id' => (int) $file_id, 'version_no' => $version_no, 'doc_json' => (string) $doc_json, 'doc_hash' => ($doc_json === '') ? '' : sha1($doc_json),
        'stored_name' => $name, 'format' => $formats[$size[2]], 'width' => (int) $size[0], 'height' => (int) $size[1], 'size' => $bytes,
        'redacted' => $redacted ? 1 : 0, 'user_id' => (int) $user_id, 'source' => (string) $source));

    if (!$version_id) {
        @unlink($path);
        return null;
    }

    return pg_file_versions_row($file_id, $version_id);
}

/**
 * The number of the version a write adds: the one after the newest. A write
 * made against version $after (> 0) gets 0 when the newest is another one,
 * so a save that came in meanwhile is not buried under it; two writes
 * against the same version both get $after + 1 and the unique key
 * (file_id, version_no) refuses the second. Pure.
 *
 * @param int $max   the newest version_no, 0 for none
 * @param int $after the version the write was made against, 0 for any
 * @param int $from  for a file without a version yet, the newest version of
 *                   the file it took the place of: a change made against
 *                   that one must not fit the new file
 * @return int
 */
function pg_file_versions_next_no($max, $after = 0, $from = 0)
{
    if (((int) $after > 0) && ((int) $max !== (int) $after)) {
        return 0;
    }

    return (((int) $max > 0) ? (int) $max : max(0, (int) $from)) + 1;
}

function pg_file_versions_delete_row($row)
{
    db("DELETE FROM file_versions WHERE version_id = '" . (int) $row['version_id'] . "'");
    @unlink(pg_file_versions_path($row));
}

// The retention: the original, the last pg_file_versions_keep() saves and
// the base rows they are drawn on.
function pg_file_versions_prune($file_id)
{
    $rows = pg_file_versions_rows($file_id);

    if (count($rows) <= pg_file_versions_keep() + 1) {
        return;
    }

    $ids = pg_file_versions_pruned(pg_file_versions_with_base_no($rows));

    foreach ($rows as $row) {
        if (in_array((int) $row['version_id'], $ids, true)) {
            pg_file_versions_delete_row($row);
        }
    }
}

/**
 * A deleted file takes its versions along: the rows and their pictures.
 * Called where a files row is deleted for good (File Manager, Recycle Bin,
 * the file and design file screens).
 */
function pg_file_versions_delete_file($file_id)
{
    // Its texts in the translation and its languages' pictures go too.
    pg_picture_tr_forget($file_id);

    if (((int) $file_id <= 0) || !pg_file_versions_ready()) {
        return;
    }

    foreach (pg_file_versions_rows($file_id) as $row) {
        pg_file_versions_delete_row($row);
    }
}

// When the sweep of versions whose file is gone last ran (data/temp).
function pg_file_versions_sweep_file()
{
    return PG_FUNCTIONS_DIR . '/data/temp/file_versions_sweep.json';
}

// Whether the daily sweep is owed: it has not run in the last day.
function pg_file_versions_sweep_due()
{
    if (!pg_file_versions_ready()) {
        return false;
    }

    $state = @json_decode((string) @file_get_contents(pg_file_versions_sweep_file()), true);
    $done = (is_array($state) && isset($state['done_at'])) ? (int) $state['done_at'] : 0;

    return $done < (time() - 86400);
}

/**
 * The daily pass (job.php): the versions of files deleted where no direct
 * call took them along (a design file, a form, comment, chat or Workspace
 * attachment), rows and pictures, within the time budget. Writes the state
 * file when through.
 *
 * @param int $seconds
 * @return int rows removed
 */
function pg_file_versions_sweep($seconds = 5)
{
    if (!pg_file_versions_ready()) {
        return 0;
    }

    $removed = 0;
    $deadline = microtime(true) + max(1, (int) $seconds);
    $through = false;

    while (microtime(true) < $deadline) {
        $rows = db_items("SELECT file_versions.version_id, file_versions.stored_name FROM file_versions LEFT JOIN files ON files.id = file_versions.file_id WHERE files.id IS NULL LIMIT 200");

        if (!is_array($rows) || !$rows) {
            $through = is_array($rows);
            break;
        }

        foreach ($rows as $row) {
            pg_file_versions_delete_row($row);
            $removed++;
        }
    }

    if ($through) {
        @file_put_contents(pg_file_versions_sweep_file(), json_encode(array('done_at' => time())));
    }

    // The translated texts of pictures deleted elsewhere, binned or changed
    // outside the editor, in what is left of the budget.
    pg_picture_tr_prune($deadline);

    return $removed;
}

// The bytes the files and their versions take on this disk, for Disk Usage.
// Files moved to the object store are not on the disk; System Info and the
// System Status tile count them apart (pg_file_storage_usage()).
function pg_files_disk_usage()
{
    $bytes = pg_file_storage_usage()['local_bytes'];

    if (pg_file_versions_ready()) {
        $bytes += (float) db_value("SELECT SUM(size) FROM file_versions");
    }

    return $bytes;
}

/**
 * What opening a file needs from its versions: how many there are, and when
 * the file still holds the newest save, that save's document and the base
 * row it was drawn on.
 *
 * @return array count, doc (object or null), base (version id, 0 for the file
 *               itself)
 */
function pg_file_versions_open_state($file_id, $path)
{
    $state = array('count' => 0, 'doc' => null, 'base' => 0);

    if (!pg_file_versions_ready()) {
        return $state;
    }

    $state['count'] = count(pg_file_versions_rows($file_id));
    $newest = pg_file_versions_newest($file_id);

    if (!$newest || ((string) $newest['doc_json'] === '') || !pg_file_versions_matches_file($newest, $path)) {
        return $state;
    }

    // Decoded as objects, so an empty {} goes back to the browser as one.
    $doc = json_decode((string) $newest['doc_json']);
    $base_no = pg_file_versions_base_no($newest);
    $base = ($base_no > 0) ? db_item("SELECT * FROM file_versions WHERE file_id = '" . (int) $file_id . "' AND version_no = '" . $base_no . "' AND doc_json = '' LIMIT 1") : null;

    // A base the retention removed leaves the save's pixels: the file opens
    // as it is, the layers drawn in.
    if (!is_object($doc) || !$base || !is_file(pg_file_versions_path($base))) {
        return $state;
    }

    $state['doc'] = pg_image_editor_doc_svg_clean($doc);
    $state['base'] = (int) $base['version_id'];

    return $state;
}

/**
 * Before a replace save writes over the file: the base row its document is
 * drawn on, added when needed so the pixels being written over stay.
 *
 *   base_id > 0  the version the browser loaded; the file, when it was
 *                changed outside the editor since its newest version, is
 *                kept first as a base row of its own
 *   base_id 0    the file as it is; kept as a base row unless the newest
 *                version is already a base row holding it (version 1 at the
 *                first save)
 *
 * @return array|null the base row (path of its pixels in 'path'), or null
 *                    when it cannot be found or written
 */
function pg_file_versions_before_save($file_id, $path, $base_id, $user_id)
{
    $newest = pg_file_versions_newest($file_id);
    $same = $newest && pg_file_versions_matches_file($newest, $path);

    if ((int) $base_id > 0) {
        $base = pg_file_versions_row($file_id, $base_id);

        if (!$base || ((string) $base['doc_json'] !== '') || !is_file(pg_file_versions_path($base))) {
            return null;
        }

        if ($newest && !$same && !pg_file_versions_add($file_id, $path, '', 'save', $user_id)) {
            return null;
        }

        return $base;
    }

    if ($same && ((string) $newest['doc_json'] === '')) {
        return $newest;
    }

    return pg_file_versions_add($file_id, $path, '', 'save', $user_id);
}

/**
 * Before a file is written over: its current pixels kept as a save row
 * unless the newest version already holds them (the first one becomes the
 * original).
 *
 * @return bool false when they could not be kept
 */
function pg_file_versions_keep_current($file_id, $path, $user_id, $format = '')
{
    $newest = pg_file_versions_newest($file_id);

    if ($newest && pg_file_versions_matches_file($newest, $path)) {
        return true;
    }

    return (bool) pg_file_versions_add($file_id, $path, '', 'save', $user_id, false, $format);
}

/**
 * After a replace save: the result as a save row with its document, unless
 * the newest version already holds the same document; then the retention.
 */
function pg_file_versions_after_save($file_id, $path, $doc, $base, $user_id, $redacted = false)
{
    $json = pg_file_versions_doc_json($doc, (int) $base['version_no']);
    $newest = pg_file_versions_newest($file_id);

    if (($json !== '') && $newest && ((string) $newest['doc_hash'] === sha1($json))) {
        return;
    }

    pg_file_versions_add($file_id, $path, $json, $redacted ? 'redact' : 'save', $user_id, $redacted);
    pg_file_versions_prune($file_id);

    // The texts of the picture are the kept document's now (none when it
    // could not be kept), and its languages' pictures are out of date.
    pg_picture_tr_saved($file_id, ($json !== '') ? json_decode($json, true) : null, $user_id);
}

/**
 * What a restore of a version writes: a 'restore' row with its document, or,
 * for a row action animation wrote, an animation row again (its source and
 * format) whose animation member names the version it restores
 * (animation.restored), so the file still reads, opens and gets its language
 * copies as an animation. Pure.
 *
 * @param array $row the file_versions row restored (version_no, source, doc_json)
 * @return array source, doc_json, format (the animation's, else '')
 */
function pg_file_versions_restore_row($row)
{
    $json = (string) $row['doc_json'];
    $animation = ((string) $row['source'] === pg_image_editor_animation_source()) ? pg_image_editor_animation_of($json) : null;
    $doc = $animation ? json_decode($json) : null;

    if (!is_object($doc) || !isset($doc->animation) || !is_object($doc->animation)) {
        return array('source' => 'restore', 'doc_json' => $json, 'format' => '');
    }

    // Decoded as objects, so an empty {} is written back as one.
    $doc->animation->restored = (int) $row['version_no'];
    $kept = json_encode($doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    return array('source' => pg_image_editor_animation_source(), 'doc_json' => is_string($kept) ? $kept : $json, 'format' => $animation['format']);
}

/**
 * Whether restoring a version adds a row: always, but for the version the
 * file already holds. The newest version adds one too when the file was
 * changed outside the editor: that change was just kept as a row of its own,
 * and without a newer row the file would not match its newest version and
 * would open flat, its layers gone. Pure.
 *
 * @param array      $row     version_id of the version restored
 * @param array|null $newest  the newest version before the restore
 * @param bool       $outside the file no longer held that version
 * @return bool
 */
function pg_file_versions_restore_adds($row, $newest, $outside)
{
    return $outside || ((int) $row['version_id'] !== (int) ($newest ? $newest['version_id'] : 0));
}

/**
 * A version's kind in the drawer: original, restored (a 'restore' row, or an
 * animation row a restore wrote), redacted or saved. Pure.
 */
function pg_file_versions_kind($row)
{
    if ((int) $row['version_no'] === 1) {
        return 'original';
    }

    if ((string) $row['source'] === 'restore') {
        return 'restored';
    }

    if ((string) $row['source'] === pg_image_editor_animation_source()) {
        $doc = json_decode((string) $row['doc_json'], true);

        if (is_array($doc) && isset($doc['animation']['restored'])) {
            return 'restored';
        }
    }

    return ((int) $row['redacted'] === 1) ? 'redacted' : 'saved';
}

// A version as the drawer lists it (pg_file_versions_kind()); user '' for
// the one asking.
function pg_file_versions_entry($row, $current, $user)
{
    $user_id = (int) $row['user_id'];
    $kind = pg_file_versions_kind($row);

    return array(
        'id'      => (int) $row['version_id'],
        'no'      => (int) $row['version_no'],
        'kind'    => $kind,
        'when'    => get_absolute_time(array('timestamp' => (int) $row['created_at'], 'format' => 'plain_text')),
        'user'    => (!$user_id || ($user_id === (int) $user['id'])) ? '' : (string) db_value("SELECT user_username FROM user WHERE user_id = '" . $user_id . "' LIMIT 1"),
        'width'   => (int) $row['width'],
        'height'  => (int) $row['height'],
        'size'    => convert_bytes_to_string((int) $row['size']),
        // A presentation's version is no picture the stage could show.
        'preview' => (string) $row['format'] !== 'pptx',
        'current' => $current);
}

/**
 * Action versions { file_id }: the file's versions, newest first.
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_versions($request, $user)
{
    $file = pg_image_editor_canvas_file(isset($request['file_id']) ? $request['file_id'] : 0, $user);

    if ($file['refusal']) {
        return $file['refusal'];
    }

    $list = array();
    $rows = pg_file_versions_ready() ? pg_file_versions_rows($file['row']['id']) : array();
    $newest = $rows ? $rows[count($rows) - 1] : null;
    $current = $newest && pg_file_versions_matches_file($newest, $file['path']);
    $bases = pg_file_versions_bases(pg_file_versions_with_base_no($rows));

    foreach (array_reverse($rows) as $row) {
        $entry = pg_file_versions_entry($row, $current && ($row === $newest), $user);
        $entry['delete'] = $file['replace'] && ((int) $row['version_no'] > 1) && ($row !== $newest) && !pg_file_versions_is_base($row, $bases);
        $list[] = $entry;
    }

    return array(array('status' => 'success', 'versions' => $list, 'restore' => $file['replace']), 200);
}

/**
 * Action picture { file_id, version_id }: a version's pixels, for the
 * drawer's preview and for opening the base a document was drawn on.
 *
 * @return array array(payload, HTTP status); payload stream names the file
 *               image_editor_api.php sends instead of JSON
 */
function pg_image_editor_action_picture($request, $user)
{
    $file = pg_image_editor_file(isset($request['file_id']) ? $request['file_id'] : 0, $user);

    if ($file['refusal']) {
        return $file['refusal'];
    }

    $row = pg_file_versions_ready() ? pg_file_versions_row($file['row']['id'], isset($request['version_id']) ? $request['version_id'] : 0) : null;
    $path = $row ? pg_file_versions_path($row) : '';
    $size = ($path !== '') ? @getimagesize($path) : false;

    if (!$size) {
        return pg_image_editor_refusal(lang('Sorry, we could not find the file.'));
    }

    return array(array('status' => 'success', 'stream' => $path, 'type' => (string) $size['mime']), 200);
}

/**
 * Action restore { file_id, version_id }: the version's pixels become the
 * file again (same id and name) and a new version records it; answers what
 * opening the file answers, so the editor reloads it.
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_restore($request, $user)
{
    $file = pg_image_editor_canvas_file(isset($request['file_id']) ? $request['file_id'] : 0, $user);

    if ($file['refusal']) {
        return $file['refusal'];
    }

    if (!$file['replace'] || !pg_file_versions_ready()) {
        return pg_image_editor_refusal(lang('Access denied'), 403);
    }

    $file_id = (int) $file['row']['id'];
    $row = pg_file_versions_row($file_id, isset($request['version_id']) ? $request['version_id'] : 0);

    if (!$row || !is_file(pg_file_versions_path($row))) {
        return pg_image_editor_refusal(lang('Sorry, we could not find the file.'));
    }

    $newest = pg_file_versions_newest($file_id);

    // The file changed outside the editor since its newest version: kept
    // first, as a save would keep it.
    $outside = $newest && !pg_file_versions_matches_file($newest, $file['path']);

    $pptx = (pg_image_editor_canvas_kind_of((string) $file['row']['name']) === 'pptx') ? 'pptx' : '';

    if ($outside && !pg_file_versions_add($file_id, $file['path'], '', 'save', $user['id'], false, $pptx)) {
        return pg_image_editor_refusal(lang('Sorry, the file could not be saved.'));
    }

    $data = @file_get_contents(pg_file_versions_path($row));

    if (!is_string($data) || !pg_image_editor_put($file['local'], $data)) {
        return pg_image_editor_refusal(lang('Sorry, the file could not be saved.'));
    }

    // The restored bytes are the file now, whatever was read before.
    $file['path'] = $file['local'];

    $record = pg_image_editor_record('replace', (string) $file['row']['name'], (int) $file['row']['folder'], (string) $file['row']['type'], $file['row'], $user);

    if ($record[0]['status'] !== 'success') {
        return $record;
    }

    if (pg_file_versions_restore_adds($row, $newest, $outside)) {
        // An animation's version is restored as the animation it is: the
        // words over its scenes, a PDF of the scenes none, as action
        // animation writes them.
        $restore = pg_file_versions_restore_row($row);
        pg_file_versions_add($file_id, $file['path'], $restore['doc_json'], $restore['source'], $user['id'], (int) $row['redacted'] === 1, ($restore['format'] !== '') ? $restore['format'] : $pptx);
        pg_file_versions_prune($file_id);

        if ($restore['format'] === '') {
            pg_picture_tr_saved($file_id, pg_picture_tr_row_doc($row), $user['id']);
        } elseif (pg_image_editor_animation_copied($restore['format'])) {
            pg_picture_tr_saved($file_id, pg_picture_tr_row_doc($restore), $user['id'], true);
        }
    }

    $state = pg_file_versions_open_state($file_id, $file['path']);

    return array(array(
        'status'   => 'success',
        'no'       => (int) $row['version_no'],
        'file'     => $record[0],
        'url'      => $record[0]['url'],
        'versions' => $state['count'],
        'doc'      => $state['doc'],
        'base'     => $state['base'],
        'version'  => pg_file_versions_newest_no($file_id)), 200);
}

/**
 * Action delete_version { file_id, version_id }: removes a version; never
 * version 1, the original, nor the newest one, which the file holds, nor a
 * base row a kept save is drawn on.
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_delete_version($request, $user)
{
    $file = pg_image_editor_canvas_file(isset($request['file_id']) ? $request['file_id'] : 0, $user);

    if ($file['refusal']) {
        return $file['refusal'];
    }

    if (!$file['replace'] || !pg_file_versions_ready()) {
        return pg_image_editor_refusal(lang('Access denied'), 403);
    }

    $file_id = (int) $file['row']['id'];
    $row = pg_file_versions_row($file_id, isset($request['version_id']) ? $request['version_id'] : 0);
    $newest = pg_file_versions_newest($file_id);

    if (!$row || ((int) $row['version_no'] === 1) || ((int) $row['version_id'] === (int) $newest['version_id'])) {
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    $row['has_doc'] = ((string) $row['doc_json'] !== '');

    if (pg_file_versions_is_base($row, pg_file_versions_bases(pg_file_versions_with_base_no(pg_file_versions_rows($file_id))))) {
        return pg_image_editor_refusal(lang('This version cannot be deleted while a later save is drawn on it: the texts and shapes of that save could no longer be changed.'));
    }

    pg_file_versions_delete_row($row);

    return array(array('status' => 'success', 'versions' => count(pg_file_versions_rows($file_id))), 200);
}

// -- Canvas and artboard (pg_image_editor_artboard.js) --

/**
 * The canvas, artboard and Image tools: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_artboard()
{
    return array(
        'templateSave'      => lang('Save as template'),
        'templateRemove'    => lang('Remove from templates'),
        'templateSaved'     => lang('Saved as a template: agents can make canvases from it.'),
        'templateRemoved'   => lang('No longer a template.'),
        'preset_presentation' => lang('Presentation (16:9)'),
        'preset_square'     => lang('Square post'),
        'preset_portrait'   => lang('Portrait post'),
        'preset_story'      => lang('Story'),
        'preset_share'      => lang('Share image'),
        'preset_banner'     => lang('Web banner'),
        'preset_custom'     => lang('Custom size'),
        'boardBackground'   => lang('Background'),
        'boardLightBlue'    => lang('Light blue'),
        'boardPresets'      => lang('Preset sizes'),
        'canvasSize'        => lang('Canvas size'),
        'create'            => lang('Create'),
        'anchor'            => lang('Fixed point'),
        'anchorTopLeft'     => lang('Top left'),
        'anchorTop'         => lang('Top'),
        'anchorTopRight'    => lang('Top right'),
        'anchorLeft'        => lang('Left'),
        'anchorCenter'      => lang('Center'),
        'anchorRight'       => lang('Right'),
        'anchorBottomLeft'  => lang('Bottom left'),
        'anchorBottom'      => lang('Bottom'),
        'anchorBottomRight' => lang('Bottom right'),
        'fitContent'        => lang('Fit to content'),
        'fitSelection'      => lang('Fit to the selection'),
        'frameOutside'      => lang('Outside the picture (the canvas grows)'),
        'hintArtboard'      => lang('Drag the edges and corners: the artwork stays, the canvas slides over it. Shift keeps the ratio, Alt sizes from the center.'),
        'hintImage'         => lang('Choose an image, or drop or paste one onto the canvas.'),
        'imagePick'         => lang('Choose an image from this computer'),
        'imageNote'         => lang('You can also drop an image onto the canvas or paste one.'),
        'pictureFree'       => lang('Move and resize the picture on the canvas'),
        'pictureDelete'     => lang('Delete the picture'),
        'pictureTitle'      => lang('Picture'),
        'pictureLayer'      => lang('Convert to a layer'),
        'pictureLayerError' => lang('Sorry, the picture could not be made a layer.'),
        'import'            => lang('Import'),
        'importComputer'    => lang('From this computer'),
        'importSite'        => lang('From the site'),
        'importError'       => lang('This file cannot be imported.'),
        'importRefused'     => lang('{name} cannot be imported: Import takes pictures, SVG drawings, MP4 or WebM videos and sounds.'),
        'importHeic'        => pg_image_heic_refusal('{name}'),
        'importBroken'      => lang('{name} cannot be opened as a picture.'),
        // The sign over the window while a file is dragged over it.
        'dropLayer'         => lang('Drop to add as a layer'),
        'dropFrame'         => lang('Drop to fill the frame'),
        'dropKinds'         => lang('Pictures, SVG, video or sound'),
        // An item dropped or pasted by its address (site_file).
        'dropOutside'       => lang('This item is on another site: copy it and paste it here, or save it and drop the file.'),
        'dropMissing'       => lang('Sorry, we could not find the file.'),
        // Import's design file (pg_image_editor_design.js, loaded on use).
        'designImport'      => lang('A design file (.pptx)'),
        'designReading'     => lang('Reading the design file...'),
        'designOpening'     => lang('Bringing in the page and its pictures...'),
        'designAdded'       => lang('Page {n} added: {texts} texts, {pictures} pictures.'),
        'designError'       => lang('The design file could not be opened.'),
        // The page chooser, the New image dialog's door and the report line.
        'designDoor'        => lang('Open a design file'),
        'designDoorHint'    => lang('A .pptx file: in Canva, Share, Download, then PPTX. A Canva design of the Website kind has no download.'),
        'designTitle'       => lang('Open a design file'),
        'designPickOne'     => lang('Pick the page to add to this canvas.'),
        'designPage'        => lang('Page {n}'),
        'designPartial'     => lang('Not everything on this page could be brought in.'),
        'designTruncated'   => lang('Only the first {n} pages of this file can be opened.'),
        'designCanvases'    => lang('Open {n} pages as {n} canvases'),
        'designCanvasesOne' => lang('Open 1 page as 1 canvas'),
        'designAsScenes'    => lang('As scenes of one canvas'),
        'designAsScenesFoot' => lang('Open {n} pages as scenes of one canvas'),
        'designScenesMax'   => lang('One canvas holds at most {n} scenes.'),
        'designNone'        => lang('Tick a page to open.'),
        'designOpen'        => lang('Open it'),
        'designAddPage'     => lang('Add the page'),
        'designSaving'      => lang('Making the canvases: {done} of {n}...'),
        'designSaveStopped' => lang('{done} of {n} canvases were made.'),
        'designReportLine'  => lang('{texts} texts and {pictures} pictures brought in.'),
        'designReportFonts' => lang('Fonts replaced: {list}.'),
        'designReportLeft'  => lang('{n} elements left out.'),
        'designDetails'     => lang('Details'),
        'designFontSwap'    => lang('{from} replaced by {to}'),
        'designLeftKind'    => lang('{kind} left out: {n}'),
        'designSimplified'  => lang('Text boxes simplified: {n}'),
        'designLeft_chart'    => lang('Charts'),
        'designLeft_table'    => lang('Tables'),
        'designLeft_diagram'  => lang('Diagrams (SmartArt)'),
        'designLeft_object'   => lang('Embedded objects'),
        'designLeft_media'    => lang('Video and sound'),
        'designLeft_ink'      => lang('Ink drawings'),
        'designLeft_gradient' => lang('Gradient fills'),
        'designLeft_pattern'  => lang('Pattern fills'),
        'designLeft_picture'  => lang('Pictures that could not be read'),
        'designLeft_mask'     => lang('Picture masks'),
        'designLeft_other'    => lang('Other elements'),
        'languages'         => lang('Languages'),
        'langNote'          => lang('Each language\'s picture is drawn by itself from the last saved version once all its texts are translated, and shown on the pages in that language; "Draw" does it now.'),
        'langUnsaved'       => lang('Changes not saved yet are not in these pictures.'),
        'langLoading'       => lang('Loading…'),
        'langError'         => lang('The languages could not be loaded.'),
        'langNone'          => lang('This picture has no words to translate.'),
        'langCount'         => lang('{n} of {m} texts translated'),
        'langNotTranslated' => lang('Not translated'),
        'langTranslated'    => lang('Translated'),
        'langDrawn'         => lang('Picture drawn'),
        'langOutOfDate'     => lang('Out of date'),
        'langLook'          => lang('Look by hand'),
        'langLookNote'      => lang('A text does not fit even wrapped at its smallest size: place it with "Correct by hand".'),
        'langRtl'           => lang('Right to left: the source picture is shown.'),
        'langOutOfDateNote' => lang('Visitors see the source picture until this one is drawn again.'),
        'langOpen'          => lang('Open the picture: {name}'),
        'langMissing'       => lang('{n} texts are not translated yet: visitors see the source picture.'),
        'langMissingOne'    => lang('1 text is not translated yet: visitors see the source picture.'),
        'langSame'          => lang('A text that stays the same in every language, such as a brand name, is translated by typing the same word.'),
        'langDraw'          => lang('Draw'),
        'langDrawAll'       => lang('Draw all'),
        'langDrawing'       => lang('Drawing…'),
        'langDrawError'     => lang('The picture could not be drawn.'),
        'langCorrect'       => lang('Correct by hand'),
        'langCorrectedOne'  => lang('Corrected by hand: 1 text'),
        'langCorrected'     => lang('Corrected by hand: {n} texts'),
        'langFixNote'       => lang('A longer translation takes the free room around its text, then wraps and gets smaller; one that still does not fit is moved and sized for that language alone with "Correct by hand", and the source picture stays as it is.'),
        // An animation's list (its copies made with the save's renderer).
        'langAnimNote'      => lang('A language\'s animation is made from the last saved animation once all its texts are translated, and shown on the pages in that language; "Draw" makes it now.'),
        'langAnimFix'       => lang('A longer translation takes the free room around its text, then wraps and gets smaller; a text is corrected by hand on the canvas the animation was made from, and the animation is saved again.'),
        'langAnimOld'       => lang('Save the animation again to make its language copies.'),
        'langAnimOpen'      => lang('Open the animation: {name}'),
        'langAnimLook'      => lang('A text does not fit even wrapped at its smallest size: correct it on the canvas the animation was made from.'),
        'langAnimFrame'     => lang('Frame {n} of {m}'),
        'langAnimEncoding'  => lang('Encoding…'),
        'langAnimSaving'    => lang('Saving…'),
        'langAnimMaking'    => lang('Animations being made: {n} of {m}. Keep this window open.'),
        'langAnimFormat'    => lang('Another browser is needed: this one cannot make this animation\'s format.'),
        'langAnimLarge'     => lang('Save the animation smaller in the Artifact Canvas.'),
        'langWaiting'       => lang('Waiting'),
    );
}

/**
 * The language view (pg_image_editor_langview.js): labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_langview()
{
    return array(
        'langSaveFirst'     => lang('Save your changes first: a language is corrected on the saved picture.'),
        'langViewLine'      => lang('Only this language\'s texts move here. The source picture does not change.'),
        'langAuto'          => lang('Back to automatic'),
        'langAutoAll'       => lang('Take every correction of {name} off? Its texts go back to where they fit by themselves.'),
        'langDone'          => lang('Done'),
        'langViewMenu'      => lang('More'),
        'langEditWords'     => lang('Edit the words in Translations'),
        'langViewError'     => lang('This language\'s picture could not be shown.'),
    );
}

/**
 * A language's texts in the Languages list (pg_image_editor_langtexts.js):
 * labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_langtexts()
{
    return array(
        'langTexts'           => lang('Texts'),
        'langTextsSource'     => lang('{language} (source)'),
        'langTextSame'        => lang('Same'),
        'langTextSameTitle'   => lang('Keep the source word'),
        'langTextsShared'     => lang('A text that also stands on a page is one text: its translation changes there too.'),
        'langTextsRole'       => lang('Translations are written by a manager of the site.'),
        'langTextsSave'       => lang('Save texts'),
        'langTextsSaving'     => lang('Saving…'),
        'langTextsLeave'      => lang('Leave the texts without saving?'),
        'langTextsError'      => lang('The texts could not be saved. What you wrote is still in the boxes.'),
        'langTextsChanged'    => lang('The picture was saved with other texts meanwhile: these are its texts now. What you wrote for the ones still there is kept. Look them over and save again.'),
        'langTextElsewhere'   => lang('This text was changed elsewhere meanwhile: these are the newer words.'),
        'langTextsSaved'      => lang('{language}: {n} texts saved.'),
        'langTextsSavedOne'   => lang('{language}: 1 text saved.'),
        'langTextsDrawn'      => lang('{language}: {n} texts saved, picture drawn.'),
        'langTextsDrawnOne'   => lang('{language}: 1 text saved, picture drawn.'),
        'langTextsRemoved'    => lang('{language}: {n} translations removed.'),
        'langTextsRemovedOne' => lang('{language}: 1 translation removed.'),
        'langTextsKept'       => lang('{language}: these texts were saved already.'),
    );
}

/**
 * Action picture_languages: the Languages list of a canvas file
 * (pg_picture_tr_languages_answer()).
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_picture_languages($request, $user)
{
    return pg_picture_tr_languages_answer($request, $user);
}

/**
 * Action picture_language_texts: a picture's texts in a language typed in
 * the Languages list (pg_picture_tr_texts_answer()).
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_picture_language_texts($request, $user)
{
    return pg_picture_tr_texts_answer($request, $user);
}

/**
 * Action picture_language_draw: a language's picture drawn in the browser
 * (pg_picture_tr_draw_answer()).
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_picture_language_draw($request, $user)
{
    return pg_picture_tr_draw_answer($request, $user);
}

/**
 * Action picture_language_animation: a language's copy of an animation
 * made in the browser (pg_picture_tr_animation_answer()).
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_picture_language_animation($request, $user)
{
    return pg_picture_tr_animation_answer($request, $user);
}

/**
 * Action picture_language_large: an animation found too large to copy
 * before its copy was made (pg_picture_tr_large_answer()).
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_picture_language_large($request, $user)
{
    return pg_picture_tr_large_answer($request, $user);
}

/**
 * Action talk_piece: a video an open panel tab made for the person's talk
 * with an assistant (ws_talk_piece_upload_answer()).
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_talk_piece($request, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    return ws_talk_piece_upload_answer($request, $user);
}

/**
 * The canvas a picture's save is laid on (saveLayout() of the model): w x h
 * whole pixels, the picture's top left x, y on it (below 0: trimmed), its
 * size there pw x ph when it was resized on the canvas (else out_w x out_h)
 * and the fill, '#rrggbb' or 'transparent'. Some of the picture has to lie
 * on the canvas. Pure.
 *
 * @return array|null|false w, h, x, y, pw, ph, fill (array(r, g, b) or null
 *                          for transparent); null for none, false when refused
 */
function pg_image_edit_extend($value, $out_w, $out_h)
{
    if ($value === null) {
        return null;
    }

    if (!is_array($value)) {
        return false;
    }

    $w = isset($value['w']) ? pg_image_edit_number($value['w'], 1, 8000) : null;
    $h = isset($value['h']) ? pg_image_edit_number($value['h'], 1, 8000) : null;

    if (($w === null) || ($h === null)) {
        return false;
    }

    $pw = isset($value['pw']) ? pg_image_edit_number($value['pw'], 1, 8000) : $out_w;
    $ph = isset($value['ph']) ? pg_image_edit_number($value['ph'], 1, 8000) : $out_h;

    if (($pw === null) || ($ph === null) || (floor($pw) != $pw) || (floor($ph) != $ph)) {
        return false;
    }

    $x = isset($value['x']) ? pg_image_edit_number($value['x'], 1 - $pw, $w - 1) : null;
    $y = isset($value['y']) ? pg_image_edit_number($value['y'], 1 - $ph, $h - 1) : null;
    $fill = isset($value['fill']) ? $value['fill'] : null;

    if (($x === null) || ($y === null) || (floor($w) != $w) || (floor($h) != $h) || (floor($x) != $x) || (floor($y) != $y)) {
        return false;
    }

    if ($fill === 'transparent') {
        $fill = null;
    } elseif (is_string($fill) && preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $fill, $m)) {
        $fill = array(hexdec($m[1]), hexdec($m[2]), hexdec($m[3]));
    } else {
        return false;
    }

    return array('w' => (int) $w, 'h' => (int) $h, 'x' => (int) $x, 'y' => (int) $y, 'pw' => (int) $pw, 'ph' => (int) $ph, 'fill' => $fill);
}

/**
 * The pictures of image layers that came from this computer (picked,
 * dropped or pasted): the browser sends them beside the document as
 * pictures [{id: the layer's, data: a PNG or JPEG data: URL, name}]. Pure:
 * the list kept, or false when it is no such list (at most 50).
 *
 * @return array|false
 */
function pg_image_editor_picture_list($value)
{
    if ($value === null) {
        return array();
    }

    if (!is_array($value) || (count($value) > 50)) {
        return false;
    }

    $list = array();

    foreach ($value as $item) {
        if (!is_array($item) || !isset($item['id'], $item['data']) || !is_string($item['id']) || !preg_match('/^[a-z0-9_-]{1,64}$/i', $item['id'])
            || !is_string($item['data']) || !preg_match('#^data:image/(png|jpeg);base64,#', substr($item['data'], 0, 32))) {
            return false;
        }

        $list[] = array('id' => $item['id'], 'data' => $item['data'], 'name' => (isset($item['name']) && is_string($item['name'])) ? $item['name'] : '');
    }

    return $list;
}

/**
 * After a save that succeeded: each picture of the request kept as a file
 * in $folder (its own files row, named after the file it came from) and its
 * layer in the document pointed at it (src, fileId), so the version keeps a
 * document without pixels in it. Only a written save leaves files: an edit
 * that is cancelled sent nothing. A picture that cannot be kept is left in
 * the document as it came (the version then keeps the drawn pixels).
 *
 * @param array $record   pg_image_editor_record()'s answer
 * @param array $request  the save request; its doc_object is changed
 * @return array $record, with pictures: layer id => {id, url}, and turns
 *               when the save carried views (pg_drawing_3d_turns_saved())
 */
function pg_image_editor_pictures_saved($record, &$request, $folder, $user)
{
    // The views of a turning object are kept as they came, by their own part.
    if (isset($request['turns'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_turning.php');
        $record = pg_drawing_3d_turns_saved($record, $request, $folder, $user);
    }

    $list = pg_image_editor_picture_list(isset($request['pictures']) ? $request['pictures'] : null);

    if (($record[0]['status'] !== 'success') || !$list || !check_edit_access($folder) || pg_folder_binned($folder)) {
        return $record;
    }

    $saved = array();
    $kept = array();

    foreach ($list as $picture) {
        // The same picture in two layers is one file.
        $same = sha1($picture['data']);

        if (isset($kept[$same])) {
            $saved[$picture['id']] = $kept[$same];
            continue;
        }

        $type = (strncmp($picture['data'], 'data:image/png', 14) === 0) ? 'png' : 'jpg';
        $base = preg_replace('/\.[a-z0-9]{2,5}$/i', '', trim(pg_basename(str_replace('\\', '/', $picture['name']))));
        $name = get_unique_name(array('name' => prepare_file_name((($base !== '') ? $base : lang('Picture')) . '.' . $type), 'type' => 'file'));

        if (pg_upload_name_blocked($name)) {
            continue;
        }

        $path = FILE_DIRECTORY_PATH . '/' . $name;
        $temporary = $path . '.' . (function_exists('getmypid') ? getmypid() : uniqid()) . '.tmp';

        if (!pg_image_editor_take_picture($picture['data'], $temporary)) {
            continue;
        }

        // The site's upload cap, as a File Manager upload has it.
        $settings = pg_image_settings();

        if (!pg_image_upload_cap_apply($temporary, $settings['upload_max_dimension'], $settings['resize_quality'])) {
            pg_process_image_file($temporary);
        }

        if (!pg_photo_location_clean_file($temporary) || !@rename($temporary, $path)) {
            @unlink($temporary);
            continue;
        }

        $row = pg_image_editor_record('new', $name, $folder, $type, null, $user);

        if ($row[0]['status'] === 'success') {
            $saved[$picture['id']] = $kept[$same] = array('id' => (int) $row[0]['id'], 'url' => PATH . encode_url_path($name));
        }
    }

    $doc = isset($request['doc_object']) ? $request['doc_object'] : null;

    // The open scene's layers and a closed scene's (a canvas's scenes).
    $rows = array();

    if ($saved && is_object($doc) && isset($doc->layers) && is_array($doc->layers)) {
        $rows[] = $doc->layers;
    }

    if ($saved && is_object($doc) && isset($doc->scenes) && is_array($doc->scenes)) {
        foreach ($doc->scenes as $scene) {
            if (is_object($scene) && isset($scene->layers) && is_array($scene->layers)) {
                $rows[] = $scene->layers;
            }
        }
    }

    foreach ($rows as $layers) {
        foreach ($layers as $layer) {
            if (is_object($layer) && isset($layer->id) && is_string($layer->id) && isset($saved[$layer->id])) {
                $layer->src = $saved[$layer->id]['url'];
                $layer->fileId = $saved[$layer->id]['id'];
            }
        }
    }

    $record[0]['pictures'] = (object) $saved;

    return $record;
}

/**
 * What a canvas's file is, by its name: pptx (a presentation) or png. Pure.
 *
 * @param string $name
 * @return string
 */
function pg_image_editor_canvas_kind_of($name)
{
    return preg_match('/\.pptx$/i', (string) $name) ? 'pptx' : 'png';
}

/**
 * The kind a canvas's save writes: pptx when the editor asked for a
 * presentation (kind), else png. A replace keeps its file's kind and is
 * refused across kinds (''); a copy keeps the kind asked. Pure.
 *
 * @param string $asked  the request's kind
 * @param string $mode   new, replace or copy
 * @param string $stored the canvas file's name for a replace
 * @return string pptx, png, or '' when refused
 */
function pg_image_editor_canvas_kind($asked, $mode, $stored = '')
{
    $kind = ($asked === 'pptx') ? 'pptx' : 'png';

    if (($mode === 'replace') && (pg_image_editor_canvas_kind_of($stored) !== $kind)) {
        return '';
    }

    return $kind;
}

/**
 * A canvas's file name from the name typed or kept: its stem, with any
 * extension the person typed dropped, and the kind's. Pure.
 *
 * @param string $name
 * @param string $kind pptx or png
 * @param string $fallback when the stem is empty
 * @return string
 */
function pg_image_editor_canvas_file_name($name, $kind, $fallback)
{
    $base = preg_replace('/\.[a-z0-9]{2,5}$/i', '', trim((string) $name));

    return (($base !== '') ? $base : (string) $fallback) . '.' . (($kind === 'pptx') ? 'pptx' : 'png');
}

/**
 * A presentation's slides from the browser: each scene at rest as a JPEG
 * at the board's size (slides [{name, data, boxes}]), decoded onto the
 * disk, and a plain scene's boxes (pg_image_editor_take_boxes()).
 *
 * @param mixed  $slides
 * @param array  $board  width, height
 * @param string $stem   the temporary files' path start
 * @return array|false [{name, jpeg, boxes}], the caller deletes the files
 *                     (pg_image_editor_drop_slides())
 */
function pg_image_editor_take_slides($slides, $board, $stem)
{
    if (!is_array($slides) || !$slides || (count($slides) > 50)) {
        return false;
    }

    $out = array();

    foreach (array_values($slides) as $index => $slide) {
        $slide = is_object($slide) ? (array) $slide : $slide;
        $data = (is_array($slide) && isset($slide['data'])) ? $slide['data'] : '';
        $path = $stem . '.' . $index . '.jpeg';
        $size = (is_string($data) && (strncmp($data, 'data:image/jpeg;', 16) === 0)) ? pg_image_editor_take_picture($data, $path) : false;

        if (!$size || ((int) $size[0] !== (int) $board['width']) || ((int) $size[1] !== (int) $board['height'])) {
            @unlink($path);
            pg_image_editor_drop_slides($out);

            return false;
        }

        $name = (is_array($slide) && isset($slide['name']) && is_string($slide['name'])) ? trim($slide['name']) : '';
        $out[] = array('name' => mb_substr(($name !== '') ? $name : str_replace('{n}', (string) ($index + 1), lang('Scene {n}')), 0, 200), 'jpeg' => $path,
            'boxes' => pg_image_editor_take_boxes(is_array($slide) && isset($slide['boxes']) ? $slide['boxes'] : null, $board, $stem . '.' . $index));
    }

    return $out;
}

/**
 * A plain scene's boxes (CP3c), checked by pg_pptx_write_boxes_clean(),
 * each picture decoded onto the disk beside the slide's JPEG. Anything
 * refused leaves the scene its picture (null).
 *
 * @param mixed  $boxes
 * @param array  $board width, height
 * @param string $stem  the pictures' path start
 * @return array|null boxes with each picture's file and ext; the caller
 *                    deletes the files (pg_image_editor_drop_slides())
 */
function pg_image_editor_take_boxes($boxes, $board, $stem)
{
    if ($boxes === null) {
        return null;
    }

    $clean = pg_pptx_write_boxes_clean($boxes, $board['width'], $board['height']);

    if (!$clean) {
        return null;
    }

    $k = 0;

    foreach ($clean['items'] as $i => $item) {
        if ($item['kind'] !== 'picture') {
            continue;
        }

        $ext = (strncmp($item['data'], 'data:image/png', 14) === 0) ? 'png' : 'jpeg';
        $file = $stem . '.box' . (++$k) . '.' . $ext;

        if (!pg_image_editor_take_picture($item['data'], $file)) {
            pg_image_editor_drop_slides(array(array('boxes' => $clean)));
            return null;
        }

        unset($clean['items'][$i]['data']);
        $clean['items'][$i] += array('file' => $file, 'ext' => $ext);
    }

    return $clean;
}

// Deletes the files a presentation's slides were taken into.
function pg_image_editor_drop_slides($slides)
{
    foreach ($slides as $slide) {
        if (!empty($slide['jpeg'])) {
            @unlink($slide['jpeg']);
        }

        foreach (!empty($slide['boxes']['items']) ? $slide['boxes']['items'] : array() as $item) {
            if (!empty($item['file'])) {
                @unlink($item['file']);
            }
        }
    }
}

/**
 * A canvas file for a replace or a copy: a picture through
 * pg_image_editor_file(), a presentation (.pptx) through the same gates
 * without reading it as a picture.
 *
 * @return array refusal, row, path, type, replace (as pg_image_editor_file())
 */
function pg_image_editor_canvas_file($file_id, $user)
{
    $file_id = (int) $file_id;
    $name = ($file_id > 0) ? (string) db_value("SELECT name FROM files WHERE id = '" . $file_id . "'") : '';

    if (pg_image_editor_canvas_kind_of($name) !== 'pptx') {
        return pg_image_editor_file($file_id, $user);
    }

    $row = db_item("SELECT id, name, folder, type, design FROM files WHERE id = '" . $file_id . "' LIMIT 1");

    if (!$row || pg_folder_binned((int) $row['folder'])) {
        return array('refusal' => pg_image_editor_refusal(lang('Sorry, we could not find the file.')));
    }

    if (pg_files_include_erp_document(array($row['id']))) {
        return array('refusal' => pg_image_editor_refusal(lang('ERP documents are read-only in the file manager.'), 403));
    }

    if (!check_edit_access((int) $row['folder'])) {
        return array('refusal' => pg_image_editor_refusal(lang('Access denied'), 403));
    }

    // Only who may open the file, as by its address.
    if (pg_file_refused($row['id'], $user)) {
        return array('refusal' => pg_image_editor_refusal(lang('Sorry, we could not find the file.')));
    }

    $path = pg_file_local_copy((int) $row['id']);

    return array(
        'refusal'  => null,
        'row'      => $row,
        'path'     => $path,
        'local'    => FILE_DIRECTORY_PATH . '/' . $row['name'],
        'type'     => 0,
        'animated' => false,
        'replace'  => !(((int) $row['design'] === 1) && ($user['role'] > 1)));
}

/**
 * Action open for a presentation the canvas saved (.pptx): its document
 * while the file still holds the bytes it was saved as; null for a file
 * that is no .pptx, so the picture's open goes on. A .pptx changed outside
 * is refused here; the File Manager opens it as a design file instead.
 *
 * @return array|null array(payload, HTTP status)
 */
function pg_image_editor_pptx_open($file_id, $user)
{
    $name = ((int) $file_id > 0) ? (string) db_value("SELECT name FROM files WHERE id = '" . (int) $file_id . "'") : '';

    if (pg_image_editor_canvas_kind_of($name) !== 'pptx') {
        return null;
    }

    $file = pg_image_editor_canvas_file($file_id, $user);

    if ($file['refusal']) {
        return $file['refusal'];
    }

    $doc = pg_image_editor_canvas_open_doc((int) $file['row']['id']);

    if (!$doc) {
        return pg_image_editor_refusal(lang('This file cannot be opened in the Artifact Canvas.'));
    }

    return array(array(
        'status'   => 'success',
        'file'     => array(
            'id'      => (int) $file['row']['id'],
            'name'    => (string) $file['row']['name'],
            'url'     => PATH . encode_url_path($file['row']['name']) . '?v=' . (int) @filemtime($file['path']),
            'replace' => $file['replace'],
            'notice'  => ''),
        'versions' => count(pg_file_versions_rows((int) $file['row']['id'])),
        'doc'      => $doc,
        'base'     => 0,
        'version'  => pg_file_versions_newest_no((int) $file['row']['id']),
        'canvas'   => true,
        'template' => false), 200);
}

/**
 * A canvas's save (an artboard document), written as a new file into
 * folder_id (new), over the canvas file_id (replace) or beside it (copy):
 * the browser's PNG (picture) at the board's size, or for a presentation
 * (kind pptx) a .pptx of a slide per scene (slides). A replace keeps its
 * file's kind. The pictures from this computer become files and the
 * document is kept as the file's newest version, so the canvas opens again
 * with its layers. The answer says whether it was: kept, else why (a code
 * of pg_image_editor_canvas_unkept_why()) and why_text, its sentence; the
 * picture is written either way.
 *
 * @param array $board width and height of pg_image_edit_validate()
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_save_canvas($request, $board, $mode, $user)
{
    $row = null;
    $asked = (isset($request['kind']) && ($request['kind'] === 'pptx')) ? 'pptx' : 'png';

    if ($mode === 'new') {
        $folder = isset($request['folder_id']) ? (int) $request['folder_id'] : 0;

        if ($folder <= 0) {
            return pg_image_editor_refusal(lang('Invalid request.'));
        }

        // The bin folder takes no new file, as the File Manager's upload and
        // move refuse it.
        if (!check_edit_access($folder) || pg_folder_binned($folder)) {
            return pg_image_editor_refusal(lang('Access denied'), 403);
        }

        $kind = $asked;
        $name = get_unique_name(array('name' => prepare_file_name(pg_image_editor_canvas_file_name(isset($request['name']) ? (string) $request['name'] : '', $kind, lang('New image'))), 'type' => 'file'));

    } elseif (($mode === 'replace') || ($mode === 'copy')) {
        $file = pg_image_editor_canvas_file(isset($request['file_id']) ? $request['file_id'] : 0, $user);

        if ($file['refusal']) {
            return $file['refusal'];
        }

        // A canvas is a PNG; a replace writes a PNG over a PNG only. A photo
        // whose picture was deleted (a canvas now) goes beside it as a copy.
        if (($mode === 'replace') && ($asked === 'png') && $file['replace'] && ($file['type'] !== IMAGETYPE_PNG) && ($file['type'] !== 0)) {
            $mode = 'copy';
        }

        if (($mode === 'replace') && !$file['replace']) {
            return pg_image_editor_refusal(lang('Access denied'), 403);
        }

        $row = $file['row'];

        // A replace made against an older version than the newest (an
        // agent's edit or a colleague's save came in since the editor
        // opened it): nothing is written, the editor asks what to do.
        if (($mode === 'replace') && pg_file_versions_ready()) {
            $after = isset($request['after']) ? (int) $request['after'] : 0;
            $newest = ($after > 0) ? pg_file_versions_newest((int) $row['id']) : null;

            if ($newest && pg_image_editor_canvas_stale($after, (int) $newest['version_no'])) {
                $by = (int) $newest['user_id'];

                return pg_image_editor_canvas_conflict($newest, (int) $user['id'],
                    ($by > 0) ? (string) db_value("SELECT user_username FROM user WHERE user_id = '" . $by . "' LIMIT 1") : '',
                    get_absolute_time(array('timestamp' => (int) $newest['created_at'], 'format' => 'plain_text')));
            }
        }

        $kind = pg_image_editor_canvas_kind($asked, $mode, (string) $row['name']);

        // A presentation is written over a .pptx only, a picture over a PNG.
        if ($kind === '') {
            return pg_image_editor_refusal(lang('Invalid request.'));
        }

        $folder = (int) $row['folder'];
        // A copy may be named (copy_name, Resize to other sizes names each
        // size); else it takes the canvas's own name.
        $copy = trim(isset($request['copy_name']) ? (string) $request['copy_name'] : '');
        $copy = ($copy !== '') ? $copy : (string) $row['name'];
        $name = ($mode === 'replace') ? (string) $row['name']
            : get_unique_name(array('name' => prepare_file_name(pg_image_editor_canvas_file_name($copy, $kind, lang('New image'))), 'type' => 'file'));

    } else {
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    if (pg_upload_name_blocked($name)) {
        return pg_image_editor_refusal(pg_upload_blocked_message($name));
    }

    $path = FILE_DIRECTORY_PATH . '/' . $name;
    $temporary = $path . '.' . (function_exists('getmypid') ? getmypid() : uniqid()) . '.tmp';

    if ($kind === 'pptx') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/office_pptx_write.php');

        $slides = pg_image_editor_take_slides(isset($request['slides']) ? $request['slides'] : null, $board, $temporary);

        if ($slides === false) {
            return pg_image_editor_refusal(lang('Invalid request.'));
        }

        $written = pg_pptx_write_slides($temporary, $board['width'], $board['height'], $slides, preg_replace('/\.pptx$/i', '', $name));

        pg_image_editor_drop_slides($slides);

        if (!$written) {
            @unlink($temporary);
            return pg_image_editor_refusal(lang('Sorry, the file could not be saved.'));
        }
    } else {
        if (!pg_image_editor_take_png(isset($request['picture']) ? $request['picture'] : '', $temporary, $board['width'], $board['height'])) {
            return pg_image_editor_refusal(lang('Invalid request.'));
        }

        // The browser's PNG is recompressed when that makes it smaller.
        pg_process_image_file($temporary);
    }

    // A replace keeps the bytes it writes over as a version first, as a
    // picture's replace does: a PNG photo drawn on as a canvas, or a canvas
    // changed outside the editor, can then be restored.
    if (($mode === 'replace') && pg_file_versions_ready() && !pg_file_versions_keep_current((int) $row['id'], $file['path'], $user['id'], ($kind === 'pptx') ? 'pptx' : '')) {
        @unlink($temporary);
        return pg_image_editor_refusal(lang('Sorry, the file could not be saved.'));
    }

    if (!@rename($temporary, $path)) {
        @unlink($temporary);
        return pg_image_editor_refusal(lang('Sorry, the file could not be saved.'));
    }

    $record = pg_image_editor_record(($mode === 'replace') ? 'replace' : 'new', $name, $folder, $kind, $row, $user);
    $record = pg_image_editor_pictures_saved($record, $request, $folder, $user);

    // The loops of 3D drawings, for a page's pictures.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d_loop.php');
    $record = pg_drawing_3d_loops_saved($record, $request, $folder, $user);

    if ($record[0]['status'] === 'success') {
        $record[0]['mode'] = $mode;
        $record[0]['kind'] = $kind;

        // After the pictures: the kept document points at their files.
        $why = '';
        $kept = pg_image_editor_canvas_keep((int) $record[0]['id'], isset($request['doc_object']) ? $request['doc_object'] : null, $user['id'], ($mode === 'replace') ? 'saved' : 'new', true, 0, $why);

        if ($kept && ($mode === 'replace')) {
            pg_file_versions_prune((int) $record[0]['id']);
        }

        $record[0]['kept'] = $kept;
        $record[0]['why'] = $why;
        $record[0]['why_text'] = pg_image_editor_canvas_why_text($why);

        // The written file's newest version: the editor's next Save sends it.
        $record[0]['version'] = pg_file_versions_newest_no((int) $record[0]['id']);
    }

    return $record;
}

/**
 * Whether a canvas's replace made against version $after would write over
 * a newer one: the same rule an agent's keep follows
 * (pg_file_versions_next_no()). No version sent (0, an editor loaded before
 * the editor sent one) is never stale. Pure.
 *
 * @param int $after  the version the editor opened or last saved
 * @param int $newest the newest version_no of the file
 * @return bool
 */
function pg_image_editor_canvas_stale($after, $newest)
{
    return ((int) $newest > 0) && (pg_file_versions_next_no((int) $newest, (int) $after) === 0);
}

/**
 * The answer to a canvas's replace refused as stale: HTTP 409, status
 * conflict, the newest version (no, who saved it, when) for the editor's
 * question. by is '' when the asker saved it (another window) or nobody is
 * named on the row. Pure.
 *
 * @param array  $newest    the file_versions row
 * @param int    $viewer_id the asker
 * @param string $name      the user name of the row's user_id
 * @param string $when      its created_at as text
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_canvas_conflict($newest, $viewer_id, $name, $when)
{
    $by = (int) $newest['user_id'];
    $mine = ($by > 0) && ($by === (int) $viewer_id);

    return array(array(
        'status'  => 'conflict',
        'code'    => 'conflict',
        'message' => lang('This canvas was changed after you opened it.'),
        'newest'  => array(
            'no'   => (int) $newest['version_no'],
            'by'   => $mine ? '' : (string) $name,
            'mine' => $mine,
            'when' => (string) $when)), 409);
}

/**
 * Is this the document of a canvas: version 1, an artboard with its size, no
 * source picture? Works on the array and the object decode alike. Pure.
 *
 * @param mixed $doc
 * @return bool
 */
function pg_image_editor_canvas_is_doc($doc)
{
    if (is_object($doc)) {
        $doc = json_decode(json_encode($doc), true);
    }

    if (!is_array($doc) || ((isset($doc['v']) ? $doc['v'] : null) !== 1) || !empty($doc['source'])) {
        return false;
    }

    $board = isset($doc['artboard']) ? $doc['artboard'] : null;

    return is_array($board) && isset($board['width'], $board['height'])
        && is_numeric($board['width']) && is_numeric($board['height'])
        && ($board['width'] >= 1) && ($board['height'] >= 1);
}

/**
 * An SVG root id the editor may give its stage: a plain id of at most 64
 * characters, as the import gives one, else ''. Pure.
 *
 * @param mixed $id
 * @return string
 */
function pg_image_editor_svg_root_id($id)
{
    return (is_string($id) && preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/', $id)) ? $id : '';
}

/**
 * One selector of a kept document's style sheet, as the SVG import leaves
 * it: plain compounds (names, classes, ids) joined by descendant or child
 * combinators, starting at one of $scopes' ids, or with every compound
 * naming a sanitizer-prefixed id or class (pg_svg_sanitize_selectors()
 * leaves those unscoped so they reach <use> copies; the import may put an
 * i<n>- before an id). '' for any other selector. Pure.
 *
 * @param string $part
 * @param array  $scopes plain ids
 * @return string the selector, its spaces made even, or ''
 */
function pg_image_editor_svg_selector($part, $scopes)
{
    $name = '[a-zA-Z_-][a-zA-Z0-9_-]*';
    $compound = '(?:[a-zA-Z][a-zA-Z0-9_-]*(?:[.#]' . $name . ')*|(?:[.#]' . $name . ')+)';
    $part = preg_replace('/\s*>\s*/', ' > ', trim(preg_replace('/\s+/', ' ', (string) $part)));

    if (!preg_match('/^' . $compound . '(?: (?:> )?' . $compound . ')*$/', $part) || preg_match('/^svg(?![a-zA-Z0-9_-])/i', $part)) {
        return '';
    }

    foreach ($scopes as $scope) {
        if (preg_match('/^#' . preg_quote($scope, '/') . '(?![a-zA-Z0-9_-])/', $part)) {
            return $part;
        }
    }

    foreach (explode(' ', str_replace(' > ', ' ', $part)) as $item) {
        if (!preg_match('/[.#](?:i[0-9]+-)*pgsvg-[0-9a-f]{10}-[a-zA-Z0-9_-]/', $item)) {
            return '';
        }
    }

    return $part;
}

/**
 * A kept document's style sheet with only the rules the SVG import leaves:
 * their selectors as pg_image_editor_svg_selector() keeps them, their
 * declarations as a style attribute's (pg_svg_sanitize_style()). Comments,
 * at-rules and rules holding blocks go. Pure.
 *
 * @param string $text
 * @param array  $scopes plain ids a rule may start at
 * @return string the rules, one a line, or ''
 */
function pg_image_editor_svg_sheet($text, $scopes)
{
    $text = preg_replace('#/\*.*?(\*/|$)#s', ' ', (string) $text);
    $length = strlen($text);
    $depth = 0;
    $start = 0;
    $prelude = '';
    $body = 0;
    $rules = array();

    for ($i = 0; $i < $length; $i++) {
        $c = $text[$i];

        if ($c === '{') {
            if ($depth === 0) {
                $prelude = substr($text, $start, $i - $start);
                $body = $i + 1;
            }

            $depth++;
        } elseif ($c === '}') {
            if ($depth === 0) {
                $start = $i + 1;
                continue;
            }

            $depth--;

            if ($depth > 0) {
                continue;
            }

            $declarations = substr($text, $body, $i - $body);
            $start = $i + 1;

            if ((strpos(ltrim($prelude), '@') === 0) || (strpos($declarations, '{') !== false)) {
                continue;
            }

            $selectors = array();

            foreach (explode(',', $prelude) as $part) {
                $part = pg_image_editor_svg_selector($part, $scopes);

                if ($part !== '') {
                    $selectors[] = $part;
                }
            }

            $style = pg_svg_sanitize_style($declarations);

            if ($selectors && ($style !== '')) {
                $rules[] = implode(', ', $selectors) . '{' . $style . '}';
            }
        } elseif (($c === ';') && ($depth === 0)) {
            $start = $i + 1;
        }
    }

    return implode("\n", $rules);
}

/**
 * SVG markup of a kept document (an svg layer's element, the document's
 * <defs>) as pg_svg_sanitize() lets it through. Style sheets are taken out
 * first and put back cleaned by pg_image_editor_svg_sheet(): the
 * sanitizer renames every id of a drawing once a sheet keeps a rule, and the
 * document's layers point at ids of its definitions. Pure.
 *
 * @param mixed $markup
 * @param array $scopes plain ids a style rule may start at
 * @param bool  $own    whether the id of the markup's first element is one
 *                      too (an imported layer's group, its rules' scope)
 * @return string the markup, or '' when nothing is left
 */
function pg_image_editor_svg_markup($markup, $scopes, $own = false)
{
    $svgns = 'http://www.w3.org/2000/svg';

    if (!is_string($markup) || (trim($markup) === '') || !class_exists('DOMDocument')
        || (stripos($markup, '<!DOCTYPE') !== false) || (stripos($markup, '<!ENTITY') !== false)) {
        return '';
    }

    $wrap = '<svg xmlns="' . $svgns . '" xmlns:xlink="http://www.w3.org/1999/xlink">' . $markup . '</svg>';
    $source = new DOMDocument();
    $errors = libxml_use_internal_errors(true);
    $loaded = $source->loadXML($wrap, LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($errors);

    if (!$loaded || ($source->doctype !== null) || !$source->documentElement) {
        return '';
    }

    $first = $source->documentElement->firstChild;

    while ($first && ($first->nodeType !== XML_ELEMENT_NODE)) {
        $first = $first->nextSibling;
    }

    if ($own && $first && (($id = pg_image_editor_svg_root_id($first->getAttribute('id'))) !== '')) {
        $scopes[] = $id;
    }

    // Each sheet's place is held by an empty group the sanitizer keeps.
    $mark = 'pgiesheet' . substr(sha1($wrap), 0, 12) . '-';
    $sheets = array();
    $styles = array();

    foreach ($source->getElementsByTagNameNS($svgns, 'style') as $style) {
        $styles[] = $style;
    }

    foreach ($styles as $n => $style) {
        $sheets[$mark . $n] = pg_image_editor_svg_sheet($style->textContent, $scopes);
        $holder = $source->createElementNS($svgns, 'g');
        $holder->setAttribute('id', $mark . $n);
        $style->parentNode->replaceChild($holder, $style);
    }

    $clean = pg_svg_sanitize($source->saveXML($source->documentElement));
    $out = new DOMDocument();

    if (($clean === '') || !@$out->loadXML($clean, LIBXML_NONET)) {
        return '';
    }

    $holders = array();

    foreach ($out->getElementsByTagNameNS($svgns, 'g') as $holder) {
        if (isset($sheets[$holder->getAttribute('id')])) {
            $holders[] = $holder;
        }
    }

    foreach ($holders as $holder) {
        $sheet = $sheets[$holder->getAttribute('id')];

        if ($sheet === '') {
            $holder->parentNode->removeChild($holder);
            continue;
        }

        $style = $out->createElementNS($svgns, 'style');
        $style->appendChild($out->createTextNode($sheet));
        $holder->parentNode->replaceChild($style, $holder);
    }

    $text = '';

    foreach ($out->documentElement->childNodes as $child) {
        if ($child->nodeType === XML_ELEMENT_NODE) {
            $text .= $out->saveXML($child);
        }
    }

    return $text;
}

/**
 * Layers with each svg layer's markup cleaned (pg_image_editor_svg_markup());
 * one with nothing left draws an empty group. Pure.
 *
 * @param mixed  $layers
 * @param string $root   the document's root id
 * @return mixed
 */
function pg_image_editor_svg_layers_clean($layers, $root)
{
    if (!is_array($layers)) {
        return $layers;
    }

    foreach ($layers as $i => $layer) {
        if (!is_object($layer) || !isset($layer->type) || ($layer->type !== 'svg')) {
            continue;
        }

        $layer = clone $layer;
        $markup = pg_image_editor_svg_markup(isset($layer->markup) ? $layer->markup : '', ($root !== '') ? array($root) : array(), true);
        $layer->markup = ($markup !== '') ? $markup : '<g/>';
        $layers[$i] = $layer;
    }

    return $layers;
}

/**
 * An editor document (decoded as objects) with its SVG cleaned, as an
 * opened or imported SVG is: each svg layer's markup, of the open scene and
 * of every closed one, and svgDefs through pg_svg_sanitize(), their style
 * rules kept only where the import scopes them; svgRootId a plain id. Run
 * before a document is kept and again when a kept one is handed back, so
 * one stored before this check is cleaned too. Anything else comes back as
 * given. Pure.
 *
 * @param mixed $doc
 * @return mixed
 */
function pg_image_editor_doc_svg_clean($doc)
{
    if (!is_object($doc)) {
        return $doc;
    }

    $doc = clone $doc;
    $root = isset($doc->svgRootId) ? pg_image_editor_svg_root_id($doc->svgRootId) : '';

    if (property_exists($doc, 'svgRootId')) {
        $doc->svgRootId = $root;
    }

    if (property_exists($doc, 'svgDefs')) {
        $doc->svgDefs = pg_image_editor_svg_markup($doc->svgDefs, ($root !== '') ? array($root) : array());
    }

    if (isset($doc->layers)) {
        $doc->layers = pg_image_editor_svg_layers_clean($doc->layers, $root);
    }

    if (isset($doc->scenes) && is_array($doc->scenes)) {
        $scenes = $doc->scenes;

        foreach ($scenes as $i => $scene) {
            if (is_object($scene) && isset($scene->layers)) {
                $scene = clone $scene;
                $scene->layers = pg_image_editor_svg_layers_clean($scene->layers, $root);
                $scenes[$i] = $scene;
            }
        }

        $doc->scenes = $scenes;
    }

    return $doc;
}

/**
 * The canvas document as kept in a version row: JSON, or '' when it is no
 * canvas or may not be kept (pg_file_versions_doc_storable()). The object
 * decode keeps an empty {} an object. Pure.
 *
 * @param mixed $doc the editor's document, decoded as objects
 * @return string
 */
function pg_image_editor_canvas_doc_json($doc)
{
    if (!is_object($doc) || !pg_image_editor_canvas_is_doc($doc)) {
        return '';
    }

    $json = json_encode(pg_image_editor_doc_svg_clean(pg_image_editor_animation_strip($doc)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    return (is_string($json) && pg_file_versions_doc_storable($json)) ? $json : '';
}

/**
 * Keeps a canvas's document beside the file just written from it, as the
 * file's newest version ($source 'new' for a new file, 'saved' over one).
 * Nothing when the versions table is not installed yet or the document may
 * not be kept.
 *
 * @param int    $file_id
 * @param mixed  $doc     decoded as objects
 * @param int    $user_id
 * @param string $source
 * @param bool   $words   whether its texts enter the site's translation: a
 *                        canvas in Files; a Workspace canvas's do not
 * @param int    $after   the version the change was made against: nothing
 *                        is kept when another version came since (0 for
 *                        any, pg_file_versions_add())
 * @param string $why     set to '' when kept, else to no_versions (no
 *                        versions table here), a code of
 *                        pg_image_editor_canvas_unkept_why(), or failed (the
 *                        version was not written)
 * @param int    $from    pg_file_versions_add()
 * @return bool kept (a .pptx too, under its own format)
 */
function pg_image_editor_canvas_keep($file_id, $doc, $user_id, $source = 'new', $words = false, $after = 0, &$why = null, $from = 0)
{
    $json = pg_image_editor_canvas_doc_json($doc);
    $stored = ($json !== '') ? (string) db_value("SELECT name FROM files WHERE id = '" . (int) $file_id . "'") : '';
    // A presentation's .pptx is kept under its own extension, without a size.
    $format = (pg_image_editor_canvas_kind_of($stored) === 'pptx') ? 'pptx' : '';
    $kept = ($stored !== '') && pg_file_versions_ready()
        && (bool) pg_file_versions_add((int) $file_id, FILE_DIRECTORY_PATH . '/' . basename($stored), $json, $source, $user_id, false, $format, (int) $after, (int) $from);
    $why = '';

    if (!$kept) {
        $why = !pg_file_versions_ready() ? 'no_versions' : (($json === '') ? pg_image_editor_canvas_unkept_why($doc) : 'failed');
    }

    // The texts of the canvas are the kept document's (none when it was not
    // kept: the file holds flat pixels now).
    if ($words) {
        pg_picture_tr_saved($file_id, $kept ? json_decode($json, true) : null, $user_id);
    }

    return $kept;
}

/**
 * The canvas document a file was drawn from, while the file still holds
 * those pixels (not changed outside since); null for any other picture.
 *
 * @param int         $file_id
 * @param string|null $stored  the file's name as stored, '' when it is gone; null reads it
 * @return object|null decoded as objects
 */
function pg_image_editor_canvas_open_doc($file_id, $stored = null)
{
    if (!pg_file_versions_ready()) {
        return null;
    }

    if ($stored === null) {
        $stored = (string) db_value("SELECT name FROM files WHERE id = '" . (int) $file_id . "'");
    }

    $newest = ($stored !== '') ? pg_file_versions_newest((int) $file_id) : null;

    if (!$newest || ((string) $newest['doc_json'] === '') || !pg_file_versions_matches_file($newest, FILE_DIRECTORY_PATH . '/' . basename($stored))) {
        return null;
    }

    $doc = json_decode((string) $newest['doc_json']);

    return (is_object($doc) && pg_image_editor_canvas_is_doc($doc)) ? pg_image_editor_doc_svg_clean($doc) : null;
}

/**
 * How many scenes a canvas document holds: the length of its scenes list,
 * 0 for a document without one (a canvas of one scene) or no canvas. Pure.
 *
 * @param mixed $doc decoded as objects or arrays
 * @return int
 */
function pg_image_editor_canvas_scene_count($doc)
{
    if (is_object($doc)) {
        $doc = get_object_vars($doc);
    }

    if (!is_array($doc) || !isset($doc['artboard']) || !isset($doc['scenes']) || !is_array($doc['scenes'])) {
        return 0;
    }

    return count($doc['scenes']);
}

/**
 * The document a preview draws a canvas's scenes from: the newest saved
 * document (pg_image_editor_canvas_open_doc(), so none once the file was
 * changed outside the editor), only when it holds two scenes or more; a
 * canvas of one scene shows its picture. No other version and no table rows
 * go with it. The caller has checked the reader's right to view the file.
 *
 * @param int $file_id
 * @return object|null
 */
function pg_image_editor_canvas_slides_doc($file_id)
{
    $name = ((int) $file_id > 0) ? (string) db_value("SELECT name FROM files WHERE id = '" . (int) $file_id . "'") : '';

    return pg_image_editor_canvas_slides_pick($name, pg_image_editor_canvas_slides_named($name) ? pg_image_editor_canvas_open_doc((int) $file_id) : null);
}

/**
 * Whether a file of this name can open as a canvas's Slides: a PNG canvas.
 * A canvas saved as a presentation reads as Slides through its own .pptx
 * preview. Pure.
 *
 * @param string $name
 * @return bool
 */
function pg_image_editor_canvas_slides_named($name)
{
    return ((string) $name !== '') && (strtolower((string) pathinfo((string) $name, PATHINFO_EXTENSION)) === 'png');
}

/**
 * What a preview's door answers for a file: its saved document when the
 * file is a PNG canvas whose document holds two scenes or more, else null
 * (one scene, no document, or a file changed outside the editor, whose
 * document reads as null). Pure.
 *
 * @param string $name
 * @param mixed  $doc  pg_image_editor_canvas_open_doc()'s answer
 * @return mixed|null
 */
function pg_image_editor_canvas_slides_pick($name, $doc)
{
    return (pg_image_editor_canvas_slides_named($name) && (pg_image_editor_canvas_scene_count($doc) >= 2)) ? $doc : null;
}

/**
 * The play options a preview's Present plays a .pptx by: the kept canvas
 * document's present member alone, for a .pptx the canvas saved whose
 * newest kept version still holds the saved bytes
 * (pg_image_editor_canvas_open_doc()); null for any other file, so a .pptx
 * changed outside plays as any presentation. The caller has checked the
 * reader's right to view the file.
 *
 * @param int $file_id
 * @return array|null auto, stay, loop
 */
function pg_image_editor_canvas_pptx_present($file_id)
{
    $name = ((int) $file_id > 0) ? (string) db_value("SELECT name FROM files WHERE id = '" . (int) $file_id . "'") : '';

    return pg_image_editor_canvas_pptx_present_pick($name, (pg_image_editor_canvas_kind_of($name) === 'pptx') ? pg_image_editor_canvas_open_doc((int) $file_id) : null);
}

/**
 * The play options answered for a file: for a .pptx with a canvas document,
 * its present member read as the editor reads it (M.presentOptions():
 * absent or odd values are off, the scene's own time, off), with no other
 * key of the document; else null. Pure.
 *
 * @param string $name
 * @param mixed  $doc  pg_image_editor_canvas_open_doc()'s answer
 * @return array|null auto, stay, loop
 */
function pg_image_editor_canvas_pptx_present_pick($name, $doc)
{
    if (is_object($doc)) {
        $doc = json_decode(json_encode($doc), true);
    }

    if ((pg_image_editor_canvas_kind_of($name) !== 'pptx') || !is_array($doc) || !isset($doc['artboard']) || !is_array($doc['artboard'])) {
        return null;
    }

    $present = (isset($doc['present']) && is_array($doc['present'])) ? $doc['present'] : array();
    $stay = isset($present['stay']) ? $present['stay'] : 'scene';

    return array(
        'auto' => isset($present['auto']) && ($present['auto'] === true),
        'stay' => in_array($stay, array(5, 10, 20, 30), true) ? $stay : 'scene',
        'loop' => isset($present['loop']) && ($present['loop'] === true),
    );
}

/**
 * A canvas's drawn picture saved as a new file of a folder, in one of the
 * formats a save writes here (pg_image_editor_export_formats()): a PNG as it
 * was drawn, any other format encoded by the engine at the save's own
 * quality. The name takes the format's extension and is made unique. The
 * caller has checked the folder and writes the audit line.
 *
 * @param string $source  the picture's local path (a PNG)
 * @param string $name    the wanted name
 * @param int    $folder_id
 * @param string $format  jpeg, png, webp or avif
 * @param int    $user_id
 * @return array ok, error, id, name
 */
function pg_image_editor_canvas_export($source, $name, $folder_id, $format, $user_id)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'id' => 0, 'name' => '');
    };

    $formats = pg_image_editor_export_formats();
    $size = ($source !== '') ? @getimagesize($source) : false;

    if (!in_array($format, $formats, true)) {
        return $fail(lang(array('string' => 'format is one of {var:1}.', 'vars' => implode(', ', $formats))));
    }

    if (!$size || ((int) $size[2] !== IMAGETYPE_PNG)) {
        return $fail(lang('The canvas has no picture to save yet.'));
    }

    if ($format === 'png') {
        $data = @file_get_contents($source);
    } else {
        $check = pg_image_edit_validate(array('v' => 1, 'source' => array('width' => (int) $size[0], 'height' => (int) $size[1]), 'geometry' => array()));
        $export = pg_image_editor_export_options(array('format' => $format), 'png', $formats);

        if (($check['error'] !== '') || ($export === false)) {
            return $fail(lang('Invalid request.'));
        }

        pg_time_limit(60);

        list($edit, $engine) = pg_image_editor_export_edit($check['edit'], $export);
        $report = pg_image_edit_apply($source, $edit, $engine);
        $data = (($report['status'] === 'success') && is_string($report['data'])) ? $report['data'] : false;

        if ($data === false) {
            return $fail(pg_image_editor_report_message($report, $name));
        }
    }

    return pg_image_editor_canvas_file_add($data, $name, $folder_id, $format, $user_id);
}

/**
 * Writes the bytes of a file saved from a canvas as a new file of a folder:
 * the name takes the format's extension and is made unique. The caller has
 * checked the folder and writes the audit line.
 *
 * @param string $data
 * @param string $name    the wanted name
 * @param int    $folder_id
 * @param string $format  a picture format, or pptx
 * @param int    $user_id
 * @return array ok, error, id, name
 */
function pg_image_editor_canvas_file_add($data, $name, $folder_id, $format, $user_id)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'id' => 0, 'name' => '');
    };

    if (!is_string($data) || ($data === '')) {
        return $fail(lang('Sorry, the file could not be saved.'));
    }

    $name = get_unique_name(array('name' => prepare_file_name(pg_image_editor_export_name($name, $format)), 'type' => 'file'));

    if (pg_upload_name_blocked($name)) {
        return $fail(pg_upload_blocked_message($name));
    }

    $path = FILE_DIRECTORY_PATH . '/' . $name;

    if (!pg_image_editor_put($path, $data)) {
        return $fail(lang('Sorry, the file could not be saved.'));
    }

    $written = ($format === 'pptx') ? false : @getimagesize($path);
    $type = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $saved = pg_schema_has('files', 'image_width')
        ? db_q("INSERT INTO files (name, folder, type, size, image_width, image_height, user, design, optimized, timestamp) VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, UNIX_TIMESTAMP())", array($name, (int) $folder_id, $type, strlen($data), $written ? (int) $written[0] : 0, $written ? (int) $written[1] : 0, (int) $user_id))
        : db_q("INSERT INTO files (name, folder, type, size, user, design, optimized, timestamp) VALUES (?, ?, ?, ?, ?, 0, 0, UNIX_TIMESTAMP())", array($name, (int) $folder_id, $type, strlen($data), (int) $user_id));

    if (!$saved) {
        @unlink($path);

        return $fail(lang('Sorry, the file could not be saved.'));
    }

    return array('ok' => true, 'error' => '', 'id' => (int) mysqli_insert_id(db::$con), 'name' => $name);
}

// -- Export (pg_image_editor_export.js) --

/**
 * The export settings: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_export()
{
    return array(
        'hintExport'      => lang('Settings apply to the saved file; the original stays in versions.'),
        'exportSettings'  => lang('Export settings…'),
        'exFormat'        => lang('Format'),
        'exKeep'          => lang('Original'),
        'exQuality'       => lang('Quality'),
        'exEdge'          => lang('Longest edge'),
        'exOriginal'      => lang('Original'),
        'exOptions'       => lang('Options'),
        'exProgressive'   => lang('Progressive JPEG'),
        'exColors'        => lang('Reduce to 256 colours'),
        'exMeta'          => lang('Metadata'),
        'exGps'           => lang('Location (GPS) is always removed'),
        'exExif'          => lang('Remove camera details'),
        'exExifGone'      => lang('Camera details are kept only when a JPEG is saved as a JPEG.'),
        'exSrgb'          => lang('Convert colours to sRGB'),
        'exResult'        => lang('Result'),
        'exBefore'        => lang('Before'),
        'exAfter'         => lang('After'),
        'exWorking'       => lang('Calculating…'),
        'exUnknown'       => lang('The size could not be calculated.'),
        'exCopyNote'      => lang('Another format is saved as a copy; the file keeps its own format and address.'),
        'exSaveWith'      => lang('Save with these settings'),
    );
}

// The format name of an IMAGETYPE_*: jpeg, png, webp, avif, gif, bmp or ''.
// Pure.
function pg_image_editor_export_format_of($type)
{
    $names = array(IMAGETYPE_JPEG => 'jpeg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_BMP => 'bmp');

    if (defined('IMAGETYPE_WEBP')) {
        $names[IMAGETYPE_WEBP] = 'webp';
    }

    if (defined('IMAGETYPE_AVIF')) {
        $names[constant('IMAGETYPE_AVIF')] = 'avif';
    }

    return isset($names[(int) $type]) ? $names[(int) $type] : '';
}

// The formats a save may write on this server: JPEG and PNG always, WebP and
// AVIF when a library here writes them.
function pg_image_editor_export_formats()
{
    $formats = array('jpeg', 'png');

    foreach (array('webp', 'avif') as $format) {
        if (pg_image_format_writer($format) !== '') {
            $formats[] = $format;
        }
    }

    return $formats;
}

/**
 * A save's export settings (the panel's, M.exportRequest()), checked. Pure.
 *
 * @param mixed  $value   the request's export: null keeps everything as it was
 * @param string $own     the file's own format (pg_image_editor_export_format_of())
 * @param array  $formats what this server writes (pg_image_editor_export_formats())
 * @return array|false format ('' keeps the file's own), quality, edge (0 keeps
 *                     the size), colors (0 or 256, PNG only), progressive
 *                     (JPEG), camera (camera details kept, JPEG to JPEG),
 *                     srgb (converted to sRGB where the server can); false
 *                     when a value is not one the panel sends
 */
function pg_image_editor_export_options($value, $own, $formats)
{
    $options = array('format' => '', 'quality' => 92, 'edge' => 0, 'colors' => 0, 'progressive' => true, 'camera' => false, 'srgb' => false);

    if ($value === null) {
        return $options;
    }

    if (!is_array($value)) {
        return false;
    }

    if (isset($value['format'])) {
        if (!is_string($value['format']) || !in_array($value['format'], $formats, true)) {
            return false;
        }

        $options['format'] = ($value['format'] === $own) ? '' : $value['format'];
    }

    if (isset($value['quality'])) {
        if (!is_int($value['quality']) || ($value['quality'] < 40) || ($value['quality'] > 100)) {
            return false;
        }

        $options['quality'] = $value['quality'];
    }

    if (isset($value['edge'])) {
        if (!in_array($value['edge'], array(2560, 1920, 1280, 1080), true)) {
            return false;
        }

        $options['edge'] = $value['edge'];
    }

    $format = ($options['format'] !== '') ? $options['format'] : $own;

    if (isset($value['colors'])) {
        if (($value['colors'] !== 256) || ($format !== 'png')) {
            return false;
        }

        $options['colors'] = 256;
    }

    if (isset($value['progressive'])) {
        if (($value['progressive'] !== false) || ($format !== 'jpeg')) {
            return false;
        }

        $options['progressive'] = false;
    }

    // Camera details go from a JPEG into a JPEG (M.exportCamera()).
    if (isset($value['camera'])) {
        if (($value['camera'] !== true) || ($own !== 'jpeg') || ($format !== 'jpeg')) {
            return false;
        }

        $options['camera'] = true;
    }

    if (isset($value['srgb'])) {
        if ($value['srgb'] !== true) {
            return false;
        }

        $options['srgb'] = true;
    }

    return $options;
}

/**
 * The export settings with the quality a save starts at when the request
 * chose none: the lower of 92 and the quality the JPEG the editor opened
 * was saved at (pg_image_jpeg_start_quality()), so a turn, a flip or a crop
 * is not heavier than its original unless the user raises the quality. A
 * quality the request chose stays.
 *
 * @param array  $export  pg_image_editor_export_options()
 * @param array  $request the save or estimate request
 * @param string $picture the picture as it was opened
 * @return array
 */
function pg_image_editor_export_start($export, $request, $picture)
{
    if (!(isset($request['export']) && is_array($request['export']) && isset($request['export']['quality']))) {
        $export['quality'] = pg_image_jpeg_start_quality($picture, $export['quality']);
    }

    return $export;
}

// A file name with the extension of another format: photo.png as jpeg is
// photo.jpg. Pure.
function pg_image_editor_export_name($name, $format)
{
    $extension = ($format === 'jpeg') ? 'jpg' : $format;
    $dot = strrpos($name, '.');

    return (($dot === false) || ($dot === 0) ? $name : substr($name, 0, $dot)) . '.' . $extension;
}

/**
 * The written JPEG with the camera details of $picture (the file as it was
 * opened) when the settings keep them: make, model, lens, exposure, dates,
 * never the location or the thumbnail (pg_image_exif_camera()). Anything
 * else, or a picture without them, is $data as it was.
 *
 * @return string
 */
function pg_image_editor_export_camera($data, $options, $picture)
{
    if (empty($options['camera'])) {
        return $data;
    }

    $segments = pg_image_jpeg_app_segments($picture, 0xE1, "Exif\x00\x00");
    $tiff = $segments ? pg_image_exif_camera(substr($segments[0], 6)) : '';
    $with = ($tiff !== '') ? pg_image_jpeg_embed_exif($data, $tiff) : false;

    return is_string($with) ? $with : $data;
}

/**
 * The recipe and the engine's options for the export settings: WebP and AVIF
 * through the engine's format, JPEG and PNG as the type the edit writes, the
 * longest edge, colour reduction and progressive JPEG as edit steps. Pure.
 *
 * @param array $edit    pg_image_edit_validate()'s recipe
 * @param array $options pg_image_editor_export_options()
 * @return array array(recipe, pg_process_image_file() options)
 */
function pg_image_editor_export_edit($edit, $options)
{
    $engine = array('quality' => $options['quality']);

    if (($options['format'] === 'webp') || ($options['format'] === 'avif')) {
        $engine['format'] = $options['format'];
    } elseif ($options['format'] === 'jpeg') {
        $edit['type'] = IMAGETYPE_JPEG;
    } elseif ($options['format'] === 'png') {
        $edit['type'] = IMAGETYPE_PNG;
    }

    if ($options['edge'] > 0) {
        $edit['edge'] = $options['edge'];
    }

    if ($options['colors'] > 0) {
        $edit['colors'] = $options['colors'];
    }

    if (!$options['progressive']) {
        $edit['progressive'] = false;
    }

    if ($options['srgb']) {
        $edit['srgb'] = true;
    }

    return array($edit, $engine);
}

/**
 * Action estimate: the size a save with these export settings would write,
 * encoded here with the same engine; the overlay and the redaction are left
 * out (they change a few bytes, not the format's weight), and on a server
 * without Imagick the colour step too.
 *
 *   { file_id, doc, base?, export? }
 *     -> { before: { size, width, height }, after: { size, width, height },
 *          formats, colors, srgb, start_quality }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_estimate($request, $user)
{
    $check = pg_image_edit_validate(isset($request['doc']) ? $request['doc'] : null);

    if (($check['error'] !== '') || $check['artboard']) {
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    $file = pg_image_editor_file(isset($request['file_id']) ? $request['file_id'] : 0, $user);

    if ($file['refusal']) {
        return $file['refusal'];
    }

    $formats = pg_image_editor_export_formats();
    $export = pg_image_editor_export_options(isset($request['export']) ? $request['export'] : null, pg_image_editor_export_format_of($file['type']), $formats);
    $edit = $check['edit'];
    $edit['first_frame'] = true;
    $extend = pg_image_edit_extend(isset($request['extend']) ? $request['extend'] : null, $edit['out_w'], $edit['out_h']);

    if (($export === false) || ($extend === false)) {
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    if ($extend) {
        $edit['extend'] = $extend;
    }

    if (!class_exists('Imagick')) {
        $edit['color'] = null;
    }

    // Drawn on the version the browser opened, as a save is.
    $source = $file['path'];
    $base_id = isset($request['base']) ? (int) $request['base'] : 0;

    if ($base_id > 0) {
        $base = pg_file_versions_ready() ? pg_file_versions_row((int) $file['row']['id'], $base_id) : null;

        if (!$base) {
            return pg_image_editor_refusal(lang('Invalid request.'));
        }

        $source = pg_file_versions_path($base);
    }

    $export = pg_image_editor_export_start($export, $request, $source);

    pg_time_limit(60);

    list($edit, $engine) = pg_image_editor_export_edit($edit, $export);
    $report = pg_image_edit_apply($source, $edit, $engine);
    $size = @getimagesize($file['path']);
    $result = array(
        'status'  => 'success',
        'before'  => array('size' => (int) @filesize($file['path']), 'width' => $size ? (int) $size[0] : 0, 'height' => $size ? (int) $size[1] : 0),
        'after'   => null,
        'formats' => $formats,
        // Colour reduction is Imagick's; GD's palette loses the alpha.
        'colors'  => class_exists('Imagick'),
        // sRGB needs Imagick converting through lcms and the sRGB profile.
        'srgb'    => pg_image_imagick_converts() && (pg_image_srgb_icc() !== ''),
        // The quality the panel opens on (pg_image_editor_export_start()).
        'start_quality' => pg_image_jpeg_start_quality($source));

    if (($report['status'] === 'success') && is_string($report['data'])) {
        $result['after'] = array('size' => strlen(pg_image_editor_export_camera($report['data'], $export, $source)), 'width' => (int) $report['width'], 'height' => (int) $report['height']);
    }

    return array($result, 200);
}

// -- Vector (pg_image_editor_vector.js) --

/**
 * The vector pen: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_vector()
{
    return array(
        'hintVector'     => lang('Click: point. Drag: curve. Enter: finish. Esc: cancel.'),
        'hintNodes'      => lang('Drag points and handles. Double-click the path: add a point. Delete: remove the point. Esc: done.'),
        'vectorNote'     => lang('Click to place corner points, drag to pull curves. Click the first point to close the path; double-click or Enter ends it.'),
        'nodesNote'      => lang('Alt while dragging a handle breaks a smooth point into a corner.'),
        'layer_path'     => lang('Vector path'),
        'editPoints'     => lang('Edit points'),
        'stopEditing'    => lang('Stop editing'),
        'knotSmooth'     => lang('Smooth'),
        'knotSharp'      => lang('Sharp'),
        'pathClosed'     => lang('Closed'),
        'finishPath'     => lang('Finish'),
        'convertToPath'  => lang('Convert to path'),
        'hintScissors'   => lang('Click a path: cut it there. Drag across paths: cut where the line crosses.'),
        'scissorsNote'   => lang('Click a path or shape to cut it at that point: an open path becomes two, a closed one opens. Drag a line across paths to cut each where it crosses. A shape becomes a path first.'),
    );
}

// -- SVG (pg_image_editor_svg.js) --

/**
 * The SVG part: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_svg()
{
    return array(
        'layer_svg'         => lang('SVG element'),
        'svgOpenError'      => lang('This SVG file cannot be opened in the Artifact Canvas.'),
        'svgKeptNote'       => lang('This part of the SVG is kept as it was written. It can be moved, but not edited here.'),
        'svgFill'           => lang('Fill'),
        'svgStroke'         => lang('Outline'),
        'svgText'           => lang('Text'),
        'svgKind_path'      => lang('Path'),
        'svgKind_rect'      => lang('Rectangle'),
        'svgKind_circle'    => lang('Circle'),
        'svgKind_ellipse'   => lang('Ellipse'),
        'svgKind_line'      => lang('Line'),
        'svgKind_polyline'  => lang('Polyline'),
        'svgKind_polygon'   => lang('Polygon'),
        'svgKind_text'      => lang('Text'),
        'svgKind_g'         => lang('Group'),
        'svgKind_image'     => lang('Picture'),
        'svgKind_kept'      => lang('Kept element'),
        'svgBreakApart'     => lang('Break apart'),
        'svgWordsNote'      => lang('{n} texts in this drawing cannot be edited or translated.'),
        'svgWordsNoteOne'   => lang('1 text in this drawing cannot be edited or translated.'),
        'svgWordsTake'      => lang('Take the words out'),
        'svgWordsSome'      => lang('{n} texts are layers now, {m} stayed in the drawing.'),
        'svgWordsSomeOne'   => lang('1 text is a layer now, {m} stayed in the drawing.'),
        'svgWordsAll'       => lang('{n} texts are layers now.'),
        'svgWordsAllOne'    => lang('1 text is a layer now.'),
        'svgWordsNone'      => lang('No text of this drawing can be a layer.'),
        'svgWordsLeft'      => lang('Texts left in the drawing'),
        'svgWordsLayer'     => lang('Make it a text layer'),
        'svgWordsLayerNote' => lang('It can then be edited and translated.'),
        'svgWordsError'     => lang('The words could not be taken out. Please try again.'),
        'svgWord_filter'    => lang('It has an effect a text layer does not have.'),
        'svgWord_mask'      => lang('It is faded by a mask.'),
        'svgWord_clip'      => lang('A shape cuts it.'),
        'svgWord_blend'     => lang('It is blended with what lies under it.'),
        'svgWord_path'      => lang('It follows a path.'),
        'svgWord_slant'     => lang('It is slanted, stretched or mirrored.'),
        'svgWord_font'      => lang('Its font is not one of the site or of Google Fonts.'),
        'svgWord_part'      => lang('Its parts look different.'),
        'svgWord_line'      => lang('Its lines are not set like the lines of a text layer.'),
        'svgWord_fill'      => lang('A text layer cannot have its fill.'),
        'svgWord_stroke'    => lang('A text layer cannot have its outline.'),
        'svgWord_style'     => lang('Its letters have a setting a text layer does not have.'),
        'svgWord_rtl'       => lang('It is written from right to left.'),
        'svgWord_long'      => lang('It is too long for one text layer.'),
        'svgWord_covered'   => lang('A part of the drawing that cannot be split lies over it.'),
        'svgWord_reused'    => lang('The drawing uses it more than once.'),
    );
}

/**
 * The labels of the pictures an imported SVG leaves as layers
 * (pg_image_editor_svgpictures.js).
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_svgpictures()
{
    return array(
        'svgPicsOut'        => lang('{n} pictures of the drawing are layers now.'),
        'svgPicsOutOne'     => lang('1 picture of the drawing is a layer now.'),
        'svgPicsStayed'     => lang('{n} pictures stayed in the drawing, so the canvas can only be saved as a flat picture.'),
        'svgPicsStayedOne'  => lang('1 picture stayed in the drawing, so the canvas can only be saved as a flat picture.'),
        'svgPicsLeft'       => lang('Left out: {types}. A picture inside an SVG is a PNG, JPEG, WebP or GIF.'),
        'svgPic_filter'     => lang('It has an effect a picture layer does not have.'),
        'svgPic_slant'      => lang('It is slanted, stretched, mirrored or cut to its frame.'),
    );
}

/**
 * The files row of an SVG the editor opens or saves, with the same gates as
 * pg_image_editor_file() (Recycle Bin, ERP documents, folder access, design
 * files); null when the row is not an SVG.
 *
 * @return array|null refusal or null; row, path, replace
 */
function pg_image_editor_svg_file($file_id, $user)
{
    $file_id = (int) $file_id;
    $row = ($file_id > 0) ? db_item("SELECT id, name, folder, type, design FROM files WHERE id = '" . e($file_id) . "' LIMIT 1") : null;

    if (!$row || (strtolower((string) $row['type']) !== 'svg')) {
        return null;
    }

    if (pg_folder_binned((int) $row['folder'])) {
        return array('refusal' => pg_image_editor_refusal(lang('Sorry, we could not find the file.')));
    }

    if (pg_files_include_erp_document(array($row['id']))) {
        return array('refusal' => pg_image_editor_refusal(lang('ERP documents are read-only in the file manager.'), 403));
    }

    if (!check_edit_access((int) $row['folder'])) {
        return array('refusal' => pg_image_editor_refusal(lang('Access denied'), 403));
    }

    // Only who may open the file, as by its address.
    if (pg_file_refused($row['id'], $user)) {
        return array('refusal' => pg_image_editor_refusal(lang('Sorry, we could not find the file.')));
    }

    return array(
        'refusal' => null,
        'row'     => $row,
        'path'    => pg_file_local_copy((int) $row['id']),
        // A design file is written over only by administrators and designers.
        'replace' => !(((int) $row['design'] === 1) && ($user['role'] > 1)));
}

/**
 * The open answer for an SVG file: its sanitized text instead of a picture
 * address; null when the file is not an SVG (the picture path answers).
 *
 * @return array|null array(payload, HTTP status)
 */
function pg_image_editor_svg_open($file_id, $user)
{
    $file = pg_image_editor_svg_file($file_id, $user);

    if ($file === null) {
        return null;
    }

    if ($file['refusal']) {
        return $file['refusal'];
    }

    $bytes = is_file($file['path']) ? (int) @filesize($file['path']) : 0;
    $svg = (($bytes > 0) && ($bytes <= pg_svg_sanitize_max_bytes())) ? pg_svg_sanitize((string) @file_get_contents($file['path'])) : '';

    if ($svg === '') {
        return pg_image_editor_refusal(lang('This SVG file cannot be opened in the Artifact Canvas.'));
    }

    return array(array(
        'status'   => 'success',
        'file'     => array(
            'id'      => (int) $file['row']['id'],
            'name'    => (string) $file['row']['name'],
            'url'     => PATH . encode_url_path($file['row']['name']) . '?v=' . (int) @filemtime($file['path']),
            'replace' => $file['replace'],
            'notice'  => ''),
        'svg'      => $svg,
        'versions' => 0,
        'doc'      => null,
        'base'     => 0), 200);
}

/**
 * Action svg_import: an SVG for Import in the top bar, through
 * pg_svg_sanitize(), from the user's computer (svg, its text) or from Files
 * (file_id, with the gates of pg_image_editor_svg_file()). Writes nothing.
 *
 *   { svg?: string, file_id?: int, taken?: string[] } -> { status, svg, name }
 *
 * With taken, the ids the document holds, an SVG with pictures written in it
 * is answered as pg_image_editor_svg_pictures() says.
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_svg_import($request, $user)
{
    $name = '';

    if (!empty($request['file_id'])) {
        $file = pg_image_editor_svg_file((int) $request['file_id'], $user);

        if ($file === null) {
            return pg_image_editor_refusal(lang('Sorry, we could not find the file.'));
        }

        if ($file['refusal']) {
            return $file['refusal'];
        }

        $bytes = is_file($file['path']) ? (int) @filesize($file['path']) : 0;
        $text = (($bytes > 0) && ($bytes <= pg_svg_sanitize_max_bytes())) ? (string) @file_get_contents($file['path']) : '';
        $name = (string) $file['row']['name'];
    } else {
        $text = (isset($request['svg']) && is_string($request['svg'])) ? $request['svg'] : '';
    }

    $svg = ($text === '') ? '' : pg_svg_sanitize($text);

    if ($svg === '') {
        return pg_image_editor_refusal(lang('This SVG file cannot be imported.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_editor_svg_pictures.php');

    $apart = isset($request['taken']) ? pg_image_editor_svg_pictures($text, pg_image_editor_svg_taken($request['taken'])) : null;

    if ($apart && !(isset($apart['svg']) && ($apart['svg'] === ''))) {
        return array(array('status' => 'success', 'name' => $name) + $apart, 200);
    }

    return array(array('status' => 'success', 'svg' => $svg, 'name' => $name), 200);
}

/**
 * Action svg_save: the browser's SVG of an opened SVG file, through
 * pg_svg_sanitize(), over the file (replace) or beside it (copy).
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_svg_save($request, $user)
{
    $mode = isset($request['mode']) ? (string) $request['mode'] : '';

    if (($mode !== 'replace') && ($mode !== 'copy')) {
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    $file = pg_image_editor_svg_file(isset($request['file_id']) ? $request['file_id'] : 0, $user);

    if ($file === null) {
        return pg_image_editor_refusal(lang('This file cannot be opened in the Artifact Canvas.'));
    }

    if ($file['refusal']) {
        return $file['refusal'];
    }

    if (($mode === 'replace') && !$file['replace']) {
        return pg_image_editor_refusal(lang('Access denied'), 403);
    }

    $svg = pg_svg_sanitize(isset($request['svg']) ? $request['svg'] : '');

    if ($svg === '') {
        return pg_image_editor_refusal(lang('Sorry, the file could not be saved.'));
    }

    $svg = pg_image_editor_svg_motion_add($svg, isset($request['motion']) ? $request['motion'] : null);

    $name = (string) $file['row']['name'];

    if ($mode === 'copy') {
        $name = get_unique_name(array('name' => prepare_file_name($name), 'type' => 'file'));

        if (pg_upload_name_blocked($name)) {
            return pg_image_editor_refusal(pg_upload_blocked_message($name));
        }
    }

    if (!pg_image_editor_put(FILE_DIRECTORY_PATH . '/' . $name, '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $svg . "\n")) {
        return pg_image_editor_refusal(lang('Sorry, the file could not be saved.'));
    }

    return pg_image_editor_record($mode, $name, (int) $file['row']['folder'], 'svg', $file['row'], $user);
}

/**
 * A sanitized SVG with its layers' motion: one <style> the server writes
 * from the numbers (pg_image_editor_svg_motion_css()), first in the root,
 * which gets an id when it has none. The SVG as it was when nothing moves
 * or the numbers are refused.
 *
 * @param string $svg    pg_svg_sanitize()'s output
 * @param mixed  $motion the request's motion (M.svgMotion())
 *
 * @return string
 */
function pg_image_editor_svg_motion_add($svg, $motion)
{
    if (!is_array($motion) || !class_exists('DOMDocument')) {
        return $svg;
    }

    $dom = new DOMDocument();

    if (!@$dom->loadXML($svg, LIBXML_NONET) || !$dom->documentElement) {
        return $svg;
    }

    $root = $dom->documentElement;
    $id = $root->getAttribute('id');

    if (!preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/', $id)) {
        $id = 'pgsvg-' . substr(sha1($svg), 0, 10);
    }

    $css = pg_image_editor_svg_motion_css($motion, $id);

    if ($css === '') {
        return $svg;
    }

    $root->setAttribute('id', $id);

    $style = $dom->createElementNS('http://www.w3.org/2000/svg', 'style');
    $style->appendChild($dom->createCDATASection($css));
    $root->insertBefore($style, $root->firstChild);

    $out = $dom->saveXML($root);

    return ($out === false) ? $svg : $out;
}

/**
 * The @keyframes of an SVG's moving layers, from numbers only: for each
 * layer its group (class pgm-n, a child of the root #$id: a stale class on a
 * nested group never matches; a deep one, a clipped layer or its mask, any
 * element of that class) turns about its centre
 * through the sampled frames, the plays as the document's (0 forever),
 * all inside prefers-reduced-motion: no-preference, so a reader who asks
 * for less motion sees every layer at rest. '' when anything is out of
 * range: nothing the browser sent reaches the file as text.
 *
 * @param mixed  $motion { duration, loop, layers: [{ n, cx, cy, deep, frames: [[percent, opacity, x, y, scale, rot]] }] }
 * @param string $id     the root's id
 *
 * @return string
 */
function pg_image_editor_svg_motion_css($motion, $id)
{
    if (!is_array($motion) || !isset($motion['duration'], $motion['layers']) || !is_array($motion['layers'])
        || !preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/', (string) $id)) {
        return '';
    }

    $duration = $motion['duration'];
    $loop = isset($motion['loop']) ? $motion['loop'] : 0;

    if (!is_int($duration) || ($duration < 1000) || ($duration > 60000) || !is_int($loop) || ($loop < 0) || ($loop > 1000)
        || !$motion['layers'] || (count($motion['layers']) > 500)) {
        return '';
    }

    $number = function ($v, $min, $max) {
        return ((is_int($v) || is_float($v)) && is_finite((float) $v) && ($v >= $min) && ($v <= $max));
    };
    $text = function ($v) {
        $s = rtrim(rtrim(sprintf('%.3F', $v), '0'), '.');

        return ($s === '-0') ? '0' : $s;
    };

    $rules = array();
    $seen = array();

    foreach ($motion['layers'] as $layer) {
        if (!is_array($layer) || !isset($layer['n'], $layer['cx'], $layer['cy'], $layer['frames']) || !is_int($layer['n'])
            || ($layer['n'] < 0) || ($layer['n'] > 9999) || isset($seen[$layer['n']])
            || !$number($layer['cx'], -1e6, 1e6) || !$number($layer['cy'], -1e6, 1e6)
            || !is_array($layer['frames']) || (count($layer['frames']) < 2) || (count($layer['frames']) > 101)) {
            return '';
        }

        $seen[$layer['n']] = true;
        $name = $id . '-pgm-' . $layer['n'];
        $steps = array();
        $last = -1;

        foreach ($layer['frames'] as $f) {
            if (!is_array($f) || (count($f) !== 6) || (array_keys($f) !== range(0, 5)) || !$number($f[0], 0, 100) || ($f[0] <= $last)
                || !$number($f[1], 0, 1) || !$number($f[2], -1e6, 1e6) || !$number($f[3], -1e6, 1e6) || !$number($f[4], 0, 100) || !$number($f[5], -1e6, 1e6)) {
                return '';
            }

            $last = $f[0];
            $steps[] = $text($f[0]) . '%{opacity:' . $text($f[1]) . ';transform:translate(' . $text($layer['cx'] + $f[2]) . 'px,' . $text($layer['cy'] + $f[3]) . 'px) rotate('
                . $text($f[5]) . 'deg) scale(' . $text($f[4]) . ') translate(' . $text(-$layer['cx']) . 'px,' . $text(-$layer['cy']) . 'px)}';
        }

        $rules[] = '#' . $id . (empty($layer['deep']) ? ' > .pgm-' : ' .pgm-') . $layer['n'] . '{transform-box:view-box;transform-origin:0 0;animation:' . $name . ' ' . $text($duration / 1000) . 's linear '
            . ($loop ? $loop : 'infinite') . ' both}' . "\n" . '@keyframes ' . $name . '{' . implode('', $steps) . '}';
    }

    return '@media (prefers-reduced-motion: no-preference){' . "\n" . implode("\n", $rules) . "\n" . '}';
}

// -- Motion (pg_image_editor_motion.js) --

/**
 * The Animate tool: labels. {from}, {to} and {n} are filled in by the script.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_motion()
{
    return array(
        'tool_motion'          => lang('Animate'),
        'hintMotion'           => lang('Select a layer and give it an entrance, a loop and an exit. K: play or pause, J and L: backward or forward'),
        'motionPick'           => lang('Select a layer to give it motion.'),
        'motionNothing'        => lang('Add a text or a sticker, then give it motion here.'),
        'motionAddSticker'     => lang('Add a sticker'),
        'motionStill'          => lang('A redaction does not move: what it hides would show.'),
        'motionLayers'         => lang('{n} layers'),
        'motionIn'             => lang('Entrance'),
        'motionLoop'           => lang('Loop'),
        'motionOut'            => lang('Exit'),
        'motion_inKinds'       => lang('Entrance kinds'),
        'motion_loopKinds'     => lang('Loop kinds'),
        'motion_outKinds'      => lang('Exit kinds'),
        'motion_none'          => lang('None'),
        'motion_fade'          => lang('Fade'),
        'motion_slide'         => lang('Sliding'),
        'motion_rise'          => lang('Rise'),
        'motion_pop'           => lang('Pop'),
        'motion_zoom'          => lang('Zooming'),
        'motion_wipe'          => lang('Wipe'),
        'motion_spin'          => lang('Spin'),
        'motion_type'          => lang('Typewriter'),
        'motion_draw'          => lang('Draw on'),
        'motion_pulse'         => lang('Pulse'),
        'motion_float'         => lang('Floating'),
        'motion_blink'         => lang('Blink'),
        'motion_wiggle'        => lang('Wiggle'),
        'motion_swing'         => lang('Swing'),
        'motionTextOnly'       => lang('Only for a text layer'),
        'motionShapeOnly'      => lang('Only for a shape, a pen line or a path'),
        'motionDirection'      => lang('Direction'),
        'motionDir_left'       => lang('Left'),
        'motionDir_up'         => lang('Up'),
        'motionDir_right'      => lang('Right'),
        'motionDir_down'       => lang('Down'),
        'motionDelay'          => lang('Delay'),
        'motionDuration'       => lang('Duration'),
        'motionPeriod'         => lang('One cycle'),
        'motionEase'           => lang('Easing'),
        'motionEase_linear'    => lang('Linear'),
        'motionEase_out'       => lang('Ease out'),
        'motionEase_in'        => lang('Ease in'),
        'motionEase_in-out'    => lang('Gentle'),
        'motionEase_back'      => lang('Overshoot'),
        'motionEase_bounce'    => lang('Bounce'),
        'motionSaysIn'         => lang('Enters {from}–{to}'),
        'motionSaysLoop'       => lang('loops {from}–{to}'),
        'motionSaysOut'        => lang('leaves {from}–{to}'),
        'motionSecondsUnit'    => lang('s'),
        'motionRemove'         => lang('Remove'),
        'motionWhole'          => lang('Whole animation'),
        'motionLength'         => lang('Length'),
        'motionLongNote'       => lang('This moves for longer than 5 seconds. On a web page beside other content, visitors must be able to pause it (WCAG 2.2.2), and a GIF, APNG or WebP cannot be paused: shorten it, repeat it fewer times, or save it as a video.'),
        'motionRepeatCount'    => lang('Repeat'),
        'motionForever'        => lang('Forever'),
        'motionTimes'          => lang('{n} times'),
        'motionBase'           => lang('Picture move'),
        'motionBase_none'      => lang('None'),
        'motionBase_zoomin'    => lang('Slow zoom in'),
        'motionBase_zoomout'   => lang('Slow zoom out'),
        'motionBase_panleft'   => lang('Pan left'),
        'motionBase_panright'  => lang('Pan right'),
        'motionBar'            => lang('Animation preview'),
        'motionPlay'           => lang('Play (K)'),
        'motionPause'          => lang('Pause (K)'),
        'motionScrub'          => lang('Playhead'),
        'motionRepeat'         => lang('Repeat the preview'),
    ) + pg_image_editor_strings_motion_units();
}

/**
 * A text appearing or leaving by word or by letter: the Motion popover's
 * unit row and its delay, and the note of an SVG save that keeps it still.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_motion_units()
{
    return array(
        'motionUnits'       => lang('Text appears'),
        'motionUnit_whole'  => lang('Whole text'),
        'motionUnit_word'   => lang('By word'),
        'motionUnit_letter' => lang('By letter'),
        'motionGap'         => lang('Delay between'),
        'motionUnitsSvg'    => lang('Words and letters that appear one by one stay still in an SVG file.'),
    );
}

// -- Tracks (pg_image_editor_tracks.js) --

/**
 * The tracks part's labels: the rows under the play bar and the Animate
 * tool's hint while they show.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_tracks()
{
    return array(
        'tracksRegion' => lang('Animation tracks'),
        'tracksNote'   => lang('Drag a bar on its track to change when it plays, and its ends to change how long. Shift turns off the 0.1 s step.'),
        'tracksLayers' => lang('Layers'),
        'hintTracks'   => lang('Tracks: drag to move, ends change the duration, Shift turns off the 0.1 s step. K: play or pause'),
    );
}

// -- Sound (pg_image_editor_sound.js) --

/**
 * The sound part's labels: the sound rows under the tracks, the sound's
 * panel and the list of sound files.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_sound()
{
    return array(
        'soundTitle'      => lang('Sound'),
        'soundRows'       => lang('Sounds'),
        'soundRegion'     => lang('Sound tracks'),
        'soundAdd'        => lang('Add sound'),
        'soundFiles'      => lang('Sound from Files'),
        'soundFind'       => lang('Search sounds'),
        'soundFilesNone'  => lang('No sound files yet. Upload MP3, AAC, WAV or Ogg files in the File Manager.'),
        'soundFilesError' => lang('The sound files could not be loaded.'),
        'soundLoading'    => lang('Loading the sound...'),
        'soundError'      => lang('This browser could not play this sound.'),
        'soundStart'      => lang('Start on the timeline'),
        'soundFrom'       => lang('From the file at'),
        'soundTo'         => lang('To the file at'),
        'soundVolume'     => lang('Volume'),
        'soundMute'       => lang('Mute'),
        'soundUnmute'     => lang('Unmute'),
        'soundFadeIn'     => lang('Sound fade in'),
        'soundFadeOut'    => lang('Sound fade out'),
        'soundSplit'      => lang('Split the sound'),
        'soundSplitNote'  => lang('Splits the sound at the playhead'),
        'soundNote'       => lang('Music and sounds come from Files and play with the play bar. Drag a sound on its track to move it, its ends to trim it.'),
    );
}

/**
 * The sound types the editor plays (the model's SOUND_TYPES).
 *
 * @return array lower-case file types
 */
function pg_image_editor_sound_types()
{
    return array('mp3', 'm4a', 'aac', 'wav', 'ogg', 'oga', 'opus');
}

/**
 * The WHERE clause of the sound files' listing: the sound types, none in the
 * Recycle Bin, no ERP document (as the sticker listing), a role-3 user's
 * folders only (null when none is left), and the name search.
 *
 * @param string     $search    part of the name, '' for all
 * @param array|null $folders   the folder ids a role-3 user may reach; null for every folder
 * @param array      $bin       the Recycle Bin's folder ids
 * @param bool|null  $erp_ready files has erp_doc_type; null looks it up
 * @param array|null $types     the file types listed; null for the sound types
 * @return string|null
 */
function pg_image_editor_sound_where($search, $folders, $bin, $erp_ready = null, $types = null)
{
    $types = ($types === null) ? pg_image_editor_sound_types() : $types;

    if ($erp_ready === null) {
        $erp_ready = function_exists('waf_table_has_column') && waf_table_has_column('files', 'erp_doc_type');
    }

    $ids = function ($list) {
        return implode(', ', array_map(function ($id) { return "'" . (int) $id . "'"; }, $list));
    };
    // files.type is varchar(4): a .webmanifest is stored as "webm", so the
    // name's own extension must be one of the types as well.
    $names = implode(' OR ', array_map(function ($type) { return "(LOWER(name) LIKE '%." . e($type) . "')"; }, $types));
    $where = "(type IN ('" . implode("', '", array_map('e', $types)) . "')) AND ($names)" . ($erp_ready ? " AND (erp_doc_type = '')" : '');
    // A volunteer's document is never offered.
    $where .= pg_volunteer_doc_files_sql();

    if ($folders !== null) {
        $folders = array_values(array_diff(array_map('intval', $folders), array_map('intval', $bin)));

        if (!$folders) {
            return null;
        }

        $where .= ' AND (folder IN (' . $ids($folders) . '))';
    } elseif ($bin) {
        $where .= ' AND (folder NOT IN (' . $ids($bin) . '))';
    }

    if ($search !== '') {
        $where .= " AND (name LIKE '" . e(pg_list_like_pattern($search)) . "')";
    }

    return $where;
}

/**
 * The sound files of files rows the user may reach, for the editor: the type
 * and the name's extension both in the list (files.type is cut to four
 * characters). Pure.
 *
 * @param array      $rows    files rows (id, name, type, folder, size)
 * @param array|null $folders the folder ids a role-3 user may reach; null for every folder
 * @param array|null $types   the file types kept; null for the sound types
 * @return array [{ id, name, url, size }]
 */
function pg_image_editor_sound_rows($rows, $folders, $types = null)
{
    $types = ($types === null) ? pg_image_editor_sound_types() : $types;
    $list = array();

    foreach ($rows as $row) {
        if (!in_array(strtolower((string) $row['type']), $types, true)
            || !in_array(strtolower((string) pathinfo((string) $row['name'], PATHINFO_EXTENSION)), $types, true)) {
            continue;
        }

        if (($folders !== null) && !in_array((int) $row['folder'], array_map('intval', $folders), true)) {
            continue;
        }

        $list[] = array(
            'id'   => (int) $row['id'],
            'name' => (string) $row['name'],
            'url'  => PATH . encode_url_path((string) $row['name']),
            'size' => convert_bytes_to_string((int) $row['size']));
    }

    return $list;
}

/**
 * Action sound_files: the newest sound files in Files, or those whose name
 * holds the search, for Add sound in the Animate tool. Read only; a role-3
 * user sees the folders they may edit.
 *
 *   { search?: string } -> { status, files: [{ id, name, url, size }] }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_sound_files($request, $user)
{
    $search = (isset($request['search']) && is_string($request['search'])) ? trim(mb_substr($request['search'], 0, 100)) : '';
    $folders = ((int) $user['role'] === 3) ? get_folders_that_user_has_access_to($user['id']) : null;
    $where = pg_image_editor_sound_where($search, $folders, pg_image_editor_closed_folder_ids());
    $rows = ($where === null) ? array() : db_items(
        "SELECT id, name, type, folder, size
        FROM files
        WHERE $where
        ORDER BY timestamp DESC
        LIMIT 60");

    return array(array(
        'status' => 'success',
        'files'  => pg_image_editor_sound_rows(is_array($rows) ? $rows : array(), $folders)), 200);
}

// -- Keyframes (pg_image_editor_keyframes.js) --

/**
 * The keyframes part's labels: the Animate tool's Path tab, the key at the
 * playhead and the diamonds on the tracks. {time} is a time in seconds.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_keyframes()
{
    return array(
        'keysTab'     => lang('Path'),
        'keysNote'    => lang('Move the playhead, then drag the layer on the stage: where you put it becomes its place at that moment.'),
        'keysGroupNote' => lang('Keys here move the whole group; each layer keeps its own keys inside it.'),
        'keysGroupOwn'  => lang('Members also move on their own paths'),
        'keysGroupDrop' => lang('Remove their paths'),
        'keysOne'     => lang('Select one layer to give it a path.'),
        'keysList'    => lang('Keyframes'),
        'keysAdd'     => lang('Add a keyframe at {time}'),
        'keysAt'      => lang('Keyframe at {time}'),
        'keysX'       => lang('Across'),
        'keysY'       => lang('Down'),
        'keysScale'   => lang('Size'),
        'keysRot'     => lang('Turn'),
        'keysOpacity' => lang('Opacity'),
        'keysEase'    => lang('Easing into this keyframe'),
        'keysEaseAll' => lang('Easing of every keyframe'),
        'keysRemove'  => lang('Remove keyframe'),
        'keysClear'   => lang('Remove all keyframes'),
        'keysDiamond' => lang('Keyframe at {time}. Drag to move it, Delete removes it.'),
        'keysDiamondEased' => lang('Keyframe at {time}, easing into it: {ease}. Drag to move it, Delete removes it.'),
    );
}

// -- Render (pg_image_editor_render.js) --

/**
 * Frames and the Save animation dialog: labels. {n}, {count} and {name} are
 * filled in by the script.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_render()
{
    return array(
        'animSave'        => lang('Save animation'),
        'animTitle'       => lang('Save the animation'),
        'animPreview'     => lang('Preview'),
        'animFormat'      => lang('Format'),
        'animFormat_gif'  => lang('GIF'),
        'animFormat_apng' => lang('APNG'),
        'animFormat_webp' => lang('WebP'),
        'animFormat_mp4'  => lang('MP4 video'),
        'animFormat_webm' => lang('WebM video'),
        'animSize'        => lang('Longest edge'),
        'animRate'        => lang('Frame rate'),
        'animFps'         => lang('fps'),
        'animRepeat'      => lang('Repeat'),
        'animForever'     => lang('Forever'),
        'animTimes'       => lang('{n} times'),
        'animDither'      => lang('Smooth colour steps (dithering)'),
        'animEstimating'  => lang('Working out the size…'),
        'animFrames'      => lang('{n} frames'),
        'animTooLong'     => lang('This format holds at most {n} s. Shorten the animation to save it.'),
        'animLocal'       => lang('Frames are drawn and encoded in this browser.'),
        'animDownload'    => lang('Download'),
        'animKeepOpen'    => lang('Keep this window open. Cancel writes nothing.'),
        'animStep_base'   => lang('Picture from the server'),
        'animStep_frames' => lang('Drawing frames'),
        'animStep_encode' => lang('Encoding the file'),
        'animFrameOf'     => lang('Frame {n} / {count}'),
        'animDone'        => lang('{name} is downloaded.'),
        'animError'       => lang('Sorry, the animation could not be made.'),
        'animSaveFiles'   => lang('Save to Files'),
        'animReplace'     => lang('Replace {name}'),
        'animLimit'       => lang('Files take up to {size} here.'),
        'animOverLimit'   => lang('Larger than the {size} Files take here. Download it, or make it smaller.'),
        'animUseSmaller'  => lang('Use {size} at {fps} ({bytes})'),
        'animStep_upload' => lang('Saving into Files'),
        'animSaved'       => lang('{name} is saved in Files.'),
        'animSaveError'   => lang('Sorry, the animation could not be saved.'),
    );
}

/**
 * Action base { file_id, doc, base, redact, masks, colour, png }: the
 * picture an animation's frames are drawn on, its layers left out: the
 * document's crop, turn and colour on the version the browser opened, the
 * redaction burned in (pg_image_editor_render()). png: true writes a PNG
 * whatever the file's format, so erased areas and a crop shape's corners
 * stay see-through: the picture Convert to a layer turns into a layer.
 * Nothing is written.
 *
 * @return array array(payload, HTTP status); payload data holds the bytes
 *               image_editor_api.php sends instead of JSON
 */
function pg_image_editor_action_base($request, $user)
{
    $file = pg_image_editor_file(isset($request['file_id']) ? $request['file_id'] : 0, $user);

    if ($file['refusal']) {
        return $file['refusal'];
    }

    if (!isset($request['doc']) || !is_array($request['doc']) || !empty($request['doc']['artboard'])) {
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    $source = $file['path'];
    $base_id = isset($request['base']) ? (int) $request['base'] : 0;

    if ($base_id > 0) {
        $base = pg_file_versions_ready() ? pg_file_versions_row((int) $file['row']['id'], $base_id) : null;

        if (!$base) {
            return pg_image_editor_refusal(lang('Invalid request.'));
        }

        $source = pg_file_versions_path($base);
    }

    // The layers are drawn by the browser, frame by frame.
    $request['doc']['layers'] = array();
    unset($request['overlay']);

    $made = pg_image_editor_render($source, $request, !empty($request['png']));

    if ($made['error'] !== '') {
        return pg_image_editor_refusal($made['error']);
    }

    $types = array('jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif');

    return array(array('status' => 'success', 'data' => $made['data'], 'type' => $types[$made['extension']]), 200);
}

/**
 * The animation formats a file is saved in and their files.type and MIME
 * type. Pure.
 *
 * @return array extension => MIME type
 */
function pg_image_editor_animation_formats()
{
    return array('gif' => 'image/gif', 'png' => 'image/apng', 'webp' => 'image/webp', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'pdf' => 'application/pdf');
}

/**
 * An animation's format told by its bytes, never its name: GIF, APNG (an
 * acTL chunk before the first IDAT), animated WebP (VP8X with the animation
 * flag), MP4 (an ftyp box first), WebM (EBML with the webm doctype), PDF.
 * Pure.
 *
 * @param string $bytes the file, or at least its first 4 KB
 * @return string an extension of pg_image_editor_animation_formats(), or ''
 */
function pg_image_editor_animation_type($bytes)
{
    $bytes = (string) $bytes;
    $head = substr($bytes, 0, 4096);

    if ((strncmp($head, 'GIF89a', 6) === 0) || (strncmp($head, 'GIF87a', 6) === 0)) {
        return 'gif';
    }

    if (strncmp($head, "\x89PNG\r\n\x1a\n", 8) === 0) {
        // Chunks in order: an APNG's acTL comes before its first IDAT.
        for ($at = 8; $at + 8 <= strlen($bytes);) {
            $length = unpack('N', substr($bytes, $at, 4));
            $type = substr($bytes, $at + 4, 4);

            if ($type === 'acTL') {
                return 'png';
            }

            if (($type === 'IDAT') || ($type === 'IEND')) {
                return '';
            }

            $at += 12 + $length[1];
        }

        return '';
    }

    if ((strncmp($head, 'RIFF', 4) === 0) && (substr($head, 8, 8) === 'WEBPVP8X') && (strlen($head) >= 21)) {
        return (ord($head[20]) & 0x02) ? 'webp' : '';
    }

    if (substr($head, 4, 4) === 'ftyp') {
        return 'mp4';
    }

    // EBML: the doctype element (0x4282) names webm; plain Matroska is not
    // a browser's video.
    if (strncmp($head, "\x1a\x45\xdf\xa3", 4) === 0) {
        $at = strpos(substr($head, 0, 64), "\x42\x82");

        if (($at !== false) && isset($head[$at + 2])) {
            $size = ord($head[$at + 2]) & 0x7f;

            return (substr($head, $at + 3, $size) === 'webm') ? 'webm' : '';
        }

        return '';
    }

    if (strncmp($head, '%PDF-', 5) === 0) {
        return 'pdf';
    }

    return '';
}

/**
 * A body of image_editor_api.php that carries a file: one line of JSON (the
 * request; JSON.stringify() writes no line end), then the file's bytes as
 * they are, so nothing is sent base64 encoded. Pure.
 *
 * @param string $body
 * @return array array(JSON text, bytes; '' when the body is JSON alone)
 */
function pg_image_editor_binary_body($body)
{
    $body = (string) $body;
    $end = strpos($body, "\n");

    return ($end === false) ? array($body, '') : array(substr($body, 0, $end), (string) substr($body, $end + 1));
}

/**
 * Whether an animation's save is the Save animation dialog's choices:
 * edge (the longest side in pixels, 1-8000) and fps (a rate a format
 * offers) as whole numbers; loop (0 forever, else the times played,
 * at most 65535) a whole number, dither and sound true or false, each
 * optional; no other name. Pure.
 *
 * @param mixed $save the array decode
 * @return bool
 */
function pg_image_editor_animation_save_valid($save)
{
    if (!is_array($save) || !isset($save['edge'], $save['fps'])) {
        return false;
    }

    foreach ($save as $name => $value) {
        if ((($name === 'dither') || ($name === 'sound')) && is_bool($value)) {
            continue;
        }

        if (($name === 'edge') && is_int($value) && ($value >= 1) && ($value <= 8000)) {
            continue;
        }

        if (($name === 'fps') && in_array($value, array(1, 10, 15, 20, 24, 25, 30), true)) {
            continue;
        }

        if (($name === 'loop') && is_int($value) && ($value >= 0) && ($value <= 65535)) {
            continue;
        }

        return false;
    }

    return true;
}

/**
 * The save kept in an animation's document (animation.save), or null for a
 * document with none: an animation saved before its save was kept. Works
 * on the array and the object decode alike. Pure.
 *
 * @param mixed $doc
 * @return array|null edge, fps and what else was chosen
 */
function pg_image_editor_animation_save_of($doc)
{
    if (is_object($doc)) {
        $doc = json_decode(json_encode($doc), true);
    }

    $save = (is_array($doc) && isset($doc['animation']['save'])) ? $doc['animation']['save'] : null;

    return pg_image_editor_animation_save_valid($save) ? $save : null;
}

/**
 * The document an animation file's version keeps: the browser's (decoded as
 * objects) with an animation member naming the file its frames are drawn
 * from (a saved canvas's file; 0 for a canvas not saved), the version_no of that file's base row and the
 * format, and the Save animation dialog's choices the browser sent
 * (animation.save) when they pass pg_image_editor_animation_save_valid();
 * '' when it may not be kept (pg_file_versions_doc_storable()). Pure.
 *
 * @return string JSON
 */
function pg_image_editor_animation_doc_json($doc, $source_id, $base_no, $format)
{
    $formats = pg_image_editor_animation_formats();

    if (!is_object($doc) || !isset($formats[(string) $format])) {
        return '';
    }

    // The base is the source file's version, so it is not written into
    // source.base, which names a version of the file the row belongs to.
    $save = pg_image_editor_animation_save_of($doc);
    $doc = pg_image_editor_doc_svg_clean($doc);
    $doc->animation = (object) array('source' => (int) $source_id, 'base' => (int) $base_no, 'format' => (string) $format);

    if ($save !== null) {
        $doc->animation->save = (object) $save;
    }
    $json = json_encode($doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    return (is_string($json) && pg_file_versions_doc_storable($json)) ? $json : '';
}

/**
 * Whether an animation of this format gets a language's copy: GIF, APNG
 * (png), WebP, MP4 and WebM; a PDF of the scenes does not. Pure.
 *
 * @param string $format an extension of pg_image_editor_animation_formats()
 * @return bool
 */
function pg_image_editor_animation_copied($format)
{
    return in_array((string) $format, array('gif', 'png', 'webp', 'mp4', 'webm'), true);
}

/**
 * The version rows action animation writes are marked by their source, on
 * the server; the document's animation member alone proves nothing. Pure.
 */
function pg_image_editor_animation_source()
{
    return 'animation';
}

/**
 * A document the browser sent, without an animation member: only action
 * animation writes one (pg_image_editor_animation_doc_json()). Works on the
 * object decode, which it copies. Pure.
 *
 * @param mixed $doc
 * @return mixed
 */
function pg_image_editor_animation_strip($doc)
{
    if (is_object($doc) && property_exists($doc, 'animation')) {
        $doc = clone $doc;
        unset($doc->animation);
    }

    return $doc;
}

/**
 * The animation member of a kept document, or null for any other. Pure.
 *
 * @param string $json a version row's doc_json
 * @return array|null source, base, format
 */
function pg_image_editor_animation_of($json)
{
    $doc = ((string) $json !== '') ? json_decode((string) $json, true) : null;
    $animation = (is_array($doc) && isset($doc['animation']) && is_array($doc['animation'])) ? $doc['animation'] : null;
    $formats = pg_image_editor_animation_formats();

    if (!$animation || !isset($animation['source'], $animation['base'], $animation['format'])
        || !is_int($animation['source']) || !is_int($animation['base']) || !is_string($animation['format']) || !isset($formats[$animation['format']])) {
        return null;
    }

    return array('source' => $animation['source'], 'base' => $animation['base'], 'format' => $animation['format']);
}

/**
 * The largest animation a save takes: the upload limit, the request size
 * and the memory the body is read into (two copies of it at the peak),
 * from pg_upload_limits(); 0 when nothing bounds it. Pure.
 *
 * @param array $limits pg_upload_limits()
 * @return int bytes
 */
function pg_image_editor_animation_limit($limits)
{
    $bounds = array();

    foreach (array('file_max', 'request_max') as $key) {
        if (!empty($limits[$key])) {
            $bounds[] = (int) $limits[$key];
        }
    }

    // json_max is the memory left over 2.9 copies of a body; a binary body
    // is held twice.
    if (!empty($limits['json_max'])) {
        $bounds[] = (int) floor($limits['json_max'] * 2.9 / 2);
    }

    return $bounds ? min($bounds) : 0;
}

/**
 * An animation file the editor made: its row, while the file still holds the
 * newest version's bytes and that version's document names the animation.
 *
 * @param int $file_id
 * @return array|null row, path, doc (decoded as objects), animation
 *                    (pg_image_editor_animation_of())
 */
function pg_image_editor_animation_file($file_id)
{
    if (((int) $file_id <= 0) || !pg_file_versions_ready()) {
        return null;
    }

    $row = db_item("SELECT id, name, folder, type, design FROM files WHERE id = '" . (int) $file_id . "' LIMIT 1");
    $path = $row ? pg_file_local_copy((int) $row['id']) : '';
    $newest = (($path !== '') && is_file($path)) ? pg_file_versions_newest((int) $row['id']) : null;
    $animation = $newest ? pg_image_editor_animation_of($newest['doc_json']) : null;

    // Only a row action animation wrote: a document a still save kept is
    // the browser's, which could name any file as its source.
    if (!$animation || ((string) $newest['source'] !== pg_image_editor_animation_source()) || !pg_file_versions_matches_file($newest, $path)) {
        return null;
    }

    $doc = json_decode((string) $newest['doc_json']);

    return is_object($doc) ? array('row' => $row, 'path' => $path, 'doc' => pg_image_editor_doc_svg_clean($doc), 'animation' => $animation) : null;
}

/**
 * Opening an animation the editor made: its document again, its frames from
 * the source file (or the canvas it was drawn as). A still save never writes
 * over the source from here (replace false); Save animation replaces the
 * animation in the same format. Null for any other file, which opens as
 * before (a still copy of an animated one).
 *
 * @return array|null array(payload, HTTP status)
 */
function pg_image_editor_animation_open($file_id, $user)
{
    $made = pg_image_editor_animation_file($file_id);

    if (!$made) {
        return null;
    }

    $row = $made['row'];

    if (pg_folder_binned((int) $row['folder']) || !check_edit_access((int) $row['folder'])) {
        return null;
    }

    if (pg_file_refused($row['id'], $user)) {
        return pg_image_editor_refusal(lang('Sorry, we could not find the file.'));
    }

    // A clip or sound whose file was renamed since the save plays from its
    // address now.
    $made['doc'] = pg_image_editor_doc_media_fresh($made['doc'], $user);

    $animation = array(
        'id'      => (int) $row['id'],
        'name'    => (string) $row['name'],
        'format'  => $made['animation']['format'],
        'replace' => !(((int) $row['design'] === 1) && ($user['role'] > 1)));
    $versions = count(pg_file_versions_rows((int) $row['id']));

    // A canvas's animation opens as that canvas (a still save is a copy of
    // it), so Save animation names the canvas the animation was made from;
    // one whose canvas is gone, or was never saved, as a canvas of its own.
    if (pg_image_editor_canvas_is_doc($made['doc'])) {
        $canvas = ($made['animation']['source'] > 0) ? pg_image_editor_file($made['animation']['source'], $user) : null;
        $file = array('id' => (int) $row['id'], 'name' => (string) $row['name'], 'url' => '', 'replace' => false, 'notice' => '');

        if ($canvas && !$canvas['refusal']) {
            $file['id'] = (int) $canvas['row']['id'];
            $file['name'] = (string) $canvas['row']['name'];
            $file['notice'] = lang(array('string' => 'Editing the animation {var:1}: its frames are drawn from {var:2}.', 'vars' => array((string) $row['name'], (string) $canvas['row']['name'])));
            $versions = count(pg_file_versions_rows((int) $canvas['row']['id']));
        }

        return array(array(
            'status'    => 'success',
            'file'      => $file,
            'versions'  => $versions,
            'doc'       => $made['doc'],
            'base'      => 0,
            'canvas'    => true,
            'animation' => $animation), 200);
    }

    if ($made['animation']['source'] === 0) {
        return null;
    }

    $source = pg_image_editor_file($made['animation']['source'], $user);

    if ($source['refusal']) {
        return null;
    }

    // The pixels the frames were drawn on: the source's base row. Once the
    // source's retention removed it the animation opens as a still copy.
    $base = 0;

    if ($made['animation']['base'] > 0) {
        $base = (int) db_value("SELECT version_id FROM file_versions WHERE file_id = '" . (int) $source['row']['id'] . "' AND version_no = '" . (int) $made['animation']['base'] . "' AND doc_json = '' LIMIT 1");
        $kept = ($base > 0) ? pg_file_versions_row((int) $source['row']['id'], $base) : null;

        if (!$kept || !is_file(pg_file_versions_path($kept))) {
            return null;
        }
    }

    return array(array(
        'status'    => 'success',
        'file'      => array(
            'id'      => (int) $source['row']['id'],
            'name'    => (string) $source['row']['name'],
            'url'     => PATH . encode_url_path($source['row']['name']) . '?v=' . (int) @filemtime($source['path']),
            'replace' => false,
            'notice'  => lang(array('string' => 'Editing the animation {var:1}: its frames are drawn from {var:2}.', 'vars' => array((string) $row['name'], (string) $source['row']['name'])))),
        'versions'  => count(pg_file_versions_rows((int) $source['row']['id'])),
        'doc'       => $made['doc'],
        'base'      => $base,
        'canvas'    => false,
        'animation' => $animation), 200);
}

/**
 * The clips and sounds of a document that name a file of the site: each
 * video layer (in doc.layers and in a closed scene's layers) and each entry
 * of doc.sounds with a fileId. Pure.
 *
 * @param mixed $doc the object decode of a document
 * @return array the objects, as they are in $doc (src and fileId set)
 */
function pg_image_editor_doc_media($doc)
{
    $list = array();

    if (!is_object($doc)) {
        return $list;
    }

    $rows = array();

    if (isset($doc->layers) && is_array($doc->layers)) {
        $rows[] = $doc->layers;
    }

    if (isset($doc->scenes) && is_array($doc->scenes)) {
        foreach ($doc->scenes as $scene) {
            if (is_object($scene) && isset($scene->layers) && is_array($scene->layers)) {
                $rows[] = $scene->layers;
            }
        }
    }

    foreach ($rows as $layers) {
        foreach ($layers as $layer) {
            if (is_object($layer) && isset($layer->type) && ($layer->type === 'video')) {
                $list[] = $layer;
            }
        }
    }

    if (isset($doc->sounds) && is_array($doc->sounds)) {
        foreach ($doc->sounds as $sound) {
            if (is_object($sound)) {
                $list[] = $sound;
            }
        }
    }

    return array_values(array_filter($list, function ($item) {
        return isset($item->fileId, $item->src) && is_numeric($item->fileId) && ((int) $item->fileId > 0) && is_string($item->src);
    }));
}

/**
 * A document's clips and sounds pointed at their files by fileId: the
 * address and name they have now, so a source renamed in Files after the
 * save keeps playing, under its new name, when the project opens again. A
 * file not in $files keeps what it was saved with. Changes $doc. Pure.
 *
 * @param mixed $doc   the object decode of a document
 * @param array $files file id => {url, name} (pg_image_editor_sound_rows())
 * @return int how many addresses changed
 */
function pg_image_editor_doc_media_named($doc, $files)
{
    $changed = 0;

    foreach (pg_image_editor_doc_media($doc) as $item) {
        $id = (int) $item->fileId;
        $url = (isset($files[$id]['url']) && is_string($files[$id]['url'])) ? $files[$id]['url'] : '';

        if (($url === '') || ($item->src === $url)) {
            continue;
        }

        $item->src = $url;
        $changed++;

        if (isset($files[$id]['name']) && is_string($files[$id]['name']) && ($files[$id]['name'] !== '')) {
            $item->name = $files[$id]['name'];
        }
    }

    return $changed;
}

/**
 * The addresses of a reopened document's clips and sounds, read again from
 * Files: only video, animated picture and sound files the opener could pick in the editor
 * (pg_image_editor_sound_where(): not in the Recycle Bin, no ERP document,
 * a role-3 user's folders). One query for the whole document.
 *
 * @param mixed $doc changed in place
 * @return mixed $doc
 */
function pg_image_editor_doc_media_fresh($doc, $user)
{
    $ids = array_values(array_unique(array_map(function ($item) { return (int) $item->fileId; }, pg_image_editor_doc_media($doc))));

    if (!$ids) {
        return $doc;
    }

    $types = array_merge(pg_image_editor_clip_types(), pg_image_editor_clip_picture_types(), pg_image_editor_sound_types());
    $folders = ((int) $user['role'] === 3) ? get_folders_that_user_has_access_to($user['id']) : null;
    $where = pg_image_editor_sound_where('', $folders, pg_recycle_bin_folder_ids(), null, $types);
    $rows = ($where === null) ? array() : db_items(
        "SELECT id, name, type, folder, size
        FROM files
        WHERE $where AND (id IN ('" . implode("', '", $ids) . "'))");
    $files = array();

    foreach (pg_image_editor_sound_rows(is_array($rows) ? $rows : array(), $folders, $types) as $file) {
        $files[$file['id']] = $file;
    }

    pg_image_editor_doc_media_named($doc, $files);

    return $doc;
}

/**
 * Whether a file's newest version is a video project the editor saved: a
 * row action animation wrote (its server-side source) whose document names
 * an MP4, a WebM or a PDF. The File Manager offers the canvas on such a file;
 * the open itself checks the bytes too (pg_image_editor_animation_file()). Pure.
 *
 * @param array|null $newest pg_file_versions_newest()
 */
function pg_image_editor_video_project($newest)
{
    if (!is_array($newest) || !isset($newest['source'], $newest['doc_json']) || ((string) $newest['source'] !== pg_image_editor_animation_source())) {
        return false;
    }

    $animation = pg_image_editor_animation_of($newest['doc_json']);

    return $animation && in_array($animation['format'], array('mp4', 'webm', 'pdf'), true);
}

/**
 * Action animation: the file the browser encoded, sent after the request's
 * line as it is (pg_image_editor_binary_body()), saved into Files.
 *
 *   { mode: 'new', file_id (the source, or a saved canvas) | folder_id (a
 *     canvas not saved yet), name?, base?, doc }
 *       a new file beside the source, in the canvas's folder
 *   { mode: 'replace', target, file_id | folder_id, base?, doc }
 *       over an animation the editor made, in the same format
 *
 * Its version keeps the document with the source file's id and base, so it
 * opens again for editing (pg_image_editor_animation_open()).
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_animation($request, $user)
{
    // One request's bytes, or a file sent in parts (pg_image_editor_upload_take()).
    list($refusal, $bytes, , $upload) = pg_image_editor_upload_take($request, $user, 'animation');

    if ($refusal) {
        return $refusal;
    }

    $format = pg_image_editor_animation_type($bytes);
    $mode = isset($request['mode']) ? (string) $request['mode'] : '';
    $doc = isset($request['doc_object']) ? $request['doc_object'] : null;

    if (($format === '') || !is_object($doc) || (($mode !== 'new') && ($mode !== 'replace'))) {
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    // The document its version keeps passes the save's checks (the layers
    // and scenes capped).
    $check = pg_image_edit_validate(isset($request['doc']) ? $request['doc'] : null);

    if ($check['error'] !== '') {
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    pg_time_limit(120);

    $canvas = pg_image_editor_canvas_is_doc($doc);
    $file_id = isset($request['file_id']) ? (int) $request['file_id'] : 0;
    $source_id = 0;
    $base_no = 0;
    $stem = '';

    if (!$canvas) {
        $file = pg_image_editor_file($file_id, $user);

        if ($file['refusal']) {
            return $file['refusal'];
        }

        $source_id = (int) $file['row']['id'];
        $folder = (int) $file['row']['folder'];
        $stem = (string) $file['row']['name'];
        $base_id = isset($request['base']) ? (int) $request['base'] : 0;

        // The pixels the frames are drawn on stay as a base row of the
        // source, so the animation opens again on the same picture.
        if (pg_file_versions_ready()) {
            $base = ($base_id > 0) ? pg_file_versions_row($source_id, $base_id) : pg_file_versions_before_save($source_id, $file['path'], 0, $user['id']);

            if (!$base || ((string) $base['doc_json'] !== '')) {
                return pg_image_editor_refusal(lang('Invalid request.'));
            }

            $base_no = (int) $base['version_no'];
        }

    } elseif ($file_id > 0) {
        // An animation opened as its own canvas (its canvas gone, or never
        // saved) names itself: an MP4 or WebM is no picture, so it skips
        // the picture check of pg_image_editor_file(); the bin and edit
        // access are checked on its folder below.
        $self = pg_image_editor_animation_file($file_id);

        if ($self && pg_image_editor_canvas_is_doc($self['doc'])) {
            if (pg_files_include_erp_document(array($file_id))) {
                return pg_image_editor_refusal(lang('ERP documents are read-only in the file manager.'), 403);
            }

            if (pg_file_refused($self['row']['id'], $user)) {
                return pg_image_editor_refusal(lang('Sorry, we could not find the file.'));
            }

            $folder = (int) $self['row']['folder'];
            $stem = (string) $self['row']['name'];
            $source_id = (int) $self['animation']['source'];
        } else {
            // A saved canvas, with the same checks as opening it (the bin,
            // an ERP document, edit access).
            $file = pg_image_editor_file($file_id, $user);

            if ($file['refusal']) {
                return $file['refusal'];
            }

            $folder = (int) $file['row']['folder'];
            $stem = (string) $file['row']['name'];
            // The animation names its canvas, so only an animation of this
            // canvas is replaced from it; one opened as its own canvas keeps
            // the canvas it names.
            $source_id = $self ? (int) $self['animation']['source'] : $file_id;
        }

    } else {
        $folder = isset($request['folder_id']) ? (int) $request['folder_id'] : 0;
        $stem = isset($request['name']) ? (string) $request['name'] : '';
    }

    // A file outside every folder (an ERP document's) gets no animation
    // beside it.
    if ($folder <= 0) {
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    // The bin folder takes no new file, as the File Manager's upload and
    // move refuse it.
    if (!check_edit_access($folder) || pg_folder_binned($folder)) {
        return pg_image_editor_refusal(lang('Access denied'), 403);
    }

    $target = null;

    if ($mode === 'replace') {
        $made = pg_image_editor_animation_file(isset($request['target']) ? $request['target'] : 0);

        if (!$made || ($made['animation']['source'] !== $source_id)) {
            return pg_image_editor_refusal(lang('Invalid request.'));
        }

        if ($made['animation']['format'] !== $format) {
            return pg_image_editor_refusal(lang('An animation is replaced only by one in the same format. Save it as a new file instead.'));
        }

        $target = $made['row'];

        if (pg_folder_binned((int) $target['folder']) || !check_edit_access((int) $target['folder']) || (((int) $target['design'] === 1) && ($user['role'] > 1))
            || pg_file_refused($target['id'], $user)) {
            return pg_image_editor_refusal(lang('Access denied'), 403);
        }

        $name = (string) $target['name'];
        $folder = (int) $target['folder'];

    } else {
        $stem = pg_file_name_stem(trim($stem));
        $name = get_unique_name(array('name' => prepare_file_name((($stem !== '') ? $stem : lang('Animation')) . '.' . $format), 'type' => 'file'));

        if (pg_upload_name_blocked($name)) {
            return pg_image_editor_refusal(pg_upload_blocked_message($name));
        }
    }

    $path = FILE_DIRECTORY_PATH . '/' . $name;

    if (!pg_image_editor_upload_put($path, $bytes, $upload)) {
        return pg_image_editor_refusal(lang('Sorry, the file could not be saved.'));
    }

    $record = pg_image_editor_record($mode, $name, $folder, $format, $target, $user);

    if ($record[0]['status'] !== 'success') {
        return $record;
    }

    // Pictures from this computer become files beside it and their layers
    // point at them, so the document holds no pixels and can be kept.
    $record = pg_image_editor_pictures_saved($record, $request, $folder, $user);
    $json = pg_file_versions_ready() ? pg_image_editor_animation_doc_json($doc, $source_id, $base_no, $format) : '';

    if ($json !== '') {
        pg_file_versions_add((int) $record[0]['id'], $path, $json, pg_image_editor_animation_source(), $user['id'], false, $format);

        if ($mode === 'replace') {
            pg_file_versions_prune((int) $record[0]['id']);
        }
    }

    // The animation's words enter the site's translation, read over the
    // scenes it plays; a replace turns its languages' copies out of date.
    // A PDF of the scenes gets no copy (pg_picture_tr_version_kind()).
    if (pg_image_editor_animation_copied($format)) {
        pg_picture_tr_saved((int) $record[0]['id'], ($json !== '') ? json_decode($json, true) : null, (int) $user['id'], true);
    }

    $record[0]['format'] = $format;

    return $record;
}

// -- Scenes (pg_image_editor_scenes.js) --

/**
 * The scenes part's labels: the strip under the play bar and the open
 * scene's panel. {n} is a scene's number, {kind} a transition's name and
 * {time} its time.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_scenes()
{
    return array(
        'scenesRegion'        => lang('Scenes'),
        'scenesHead'          => lang('Scenes · {n}'),
        'scenesOne'           => lang('1 scene'),
        'scenesFold'          => lang('Fold the scenes'),
        'scenesUnfold'        => lang('Show the scenes'),
        'sceneMenu'           => lang('More for scene {n}'),
        'sceneName'           => lang('Scene {n}'),
        'sceneAdd'            => lang('Add a scene'),
        'scenesPdf'           => lang('All scenes as a PDF…'),
        'scenePng'            => lang('Save this scene as a picture (PNG)'),
        'saveAsVideo'         => lang('Save as a video…'),
        'saveAsGif'           => lang('Save as an animated picture (GIF)…'),
        'pptxNotice'          => lang('This canvas has {n} scenes. Save it as a presentation to keep them in one file.'),
        'pptxSaveAs'          => lang('Save as a presentation'),
        'sceneStill'          => lang('The picture is scene {n} of {total}.'),
        'sceneStillAll'       => lang('For all of them:'),
        'sceneMax'            => lang('A canvas holds at most {n} scenes.'),
        'sceneDuration'       => lang('Duration'),
        'sceneTransition'     => lang('Transition to the next scene'),
        'sceneTransitionTime' => lang('Transition time'),
        'sceneTransitionTip'  => lang('Transition: {kind} · {time}'),
        'sceneDuplicate'      => lang('Duplicate'),
        'sceneDelete'         => lang('Delete'),
        'sceneEarlier'        => lang('Move earlier'),
        'sceneLater'          => lang('Move later'),
        'sceneNote'           => lang('The layers move within their own scene\'s duration. Play shows the open scene; Save animation plays the scenes one after another.'),
    );
}

// -- Present and PDF (pg_image_editor_present.js) --

/**
 * The present part's labels: the Present button and its full screen, PDF in
 * Save animation.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_present()
{
    return array(
        'present'        => lang('Present'),
        'presentTitle'   => lang('Present the scenes full screen'),
        'presentDialog'  => lang('Presentation'),
        'presentPrev'    => lang('Previous scene'),
        'presentNext'    => lang('Next scene'),
        'presentCount'   => lang('Scene {n} of {count}'),
        'presentLeave'   => lang('Press Esc to leave'),
        'presentClose'   => lang('Leave the presentation'),
        'animFormat_pdf' => lang('PDF'),
        'animPages'      => lang('{n} pages, one a scene'),
        'presentOf'        => lang('{n} / {total}'),
        'presentPlay'      => lang('Play'),
        'presentPause'     => lang('Pause'),
        'presentOptions'   => lang('Options'),
        'presentAuto'      => lang('Play automatically'),
        'presentAutoNote'  => lang('The scenes move on by themselves once opened.'),
        'presentStay'      => lang('Time on each scene'),
        'presentStayScene' => lang('The scene\'s own time'),
        'presentStaySec'   => lang('{n} s'),
        'presentLoop'      => lang('Back to the start at the end'),
        'presentLoopNote'  => lang('After the last scene the first one comes.'),
        'presentReduced'   => lang('With Reduce motion on, playing does not start by itself; it starts when Play is pressed.'),
        'presentLeft'      => lang('Time left on this scene'),
    );
}

// -- Access (pg_image_editor_access.js) --

/**
 * The access part's labels: the keyboard help sheet, key names, the stage's
 * name.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_access()
{
    return array(
        'keySpace'      => lang('Space'),
        'keyDeleteName' => lang('Delete'),
        'keyArrows'     => lang('Arrow keys'),
        'keyDrag'       => lang('drag'),
        'keyClick'      => lang('click'),
        'keyDoubleClick' => lang('double click'),
        'stageLabel'    => lang('Picture. Press ? for the keyboard shortcuts.'),
        'keysTitle'     => lang('Keyboard shortcuts'),
        'keysTools'     => lang('Tools'),
        'keysEdit'      => lang('Editing'),
        'keysLayers'    => lang('Layers'),
        'keysView'      => lang('View and zoom'),
        'keysTouch'     => lang('Touch'),
        'keyApply'      => lang('Apply the crop'),
        'keyEscape'     => lang('Cancel, clear the selection, then close'),
        'keyHelp'       => lang('Show the keyboard shortcuts'),
        'keyNudge'      => lang('Move the selection by 1 pixel'),
        'keyNudgeMore'  => lang('Move the selection by 10 pixels'),
        'keyDelete'     => lang('Delete the selection'),
        'keyDuplicate'  => lang('Duplicate the selection'),
        'keyCopy'       => lang('Copy the selection'),
        'keyPaste'      => lang('Paste a picture or the copied layers'),
        'keySelectAll'  => lang('Select every layer'),
        'keyGroup'      => lang('Group the selected layers'),
        'keyUngroup'    => lang('Ungroup the selected group'),
        'keyPan'        => lang('Move the view'),
        'touchPan'      => lang('Two fingers: move and zoom the view'),
        'touchFit'      => lang('Double tap: actual size or fit to screen'),
        'touchTwist'    => lang('Hold a layer and twist with a second finger: turn it'),
        'keyAreaAdd'      => lang('Add to the selection'),
        'keyAreaSubtract' => lang('Take away from the selection'),
        'keyAreaClose'    => lang('Close the polygon'),
        'touchAreaClose'  => lang('Tap the first corner: close the polygon'),
        'keyBuilderRemove' => lang('Remove the regions you drag across'),
        'keyPinAdd'       => lang('Add a pin on the shape and drag it to bend'),
        'keyPinRemove'    => lang('Remove a pin'),
        'keyPinDelete'    => lang('Remove the chosen pin'),
        'keyPinNudge'     => lang('Move the chosen pin by 1 pixel'),
        'keyPinNudgeMore' => lang('Move the chosen pin by 10 pixels'),
        'keysTimeline'  => lang('Timeline'),
        'keyPlay'       => lang('Play or pause'),
        'keyShuttle'    => lang('Play backward or forward'),
        'keyFrame'      => lang('One frame back or forward'),
        'keySecond'     => lang('One second back or forward'),
        'keyStart'      => lang('Go to the start'),
        'keyEnd'        => lang('Go to the end'),
        'keyMarkIn'     => lang('Trim the selected clip\'s start to the playhead'),
        'keyMarkOut'    => lang('Trim the selected clip\'s end to the playhead'),
        'keySplit'      => lang('Split a clip at the playhead'),
    );
}

// -- Google Fonts (pg_image_editor_fonts.js) --

/**
 * The Google Fonts choice of the Text tool: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_fonts()
{
    return array(
        'googleFontsChoose' => lang('Choose from Google Fonts'),
        'googleFonts'       => lang('Google Fonts'),
        'fontSearch'        => lang('Search fonts'),
        'fontCategory'      => lang('Font category'),
        'fontAll'           => lang('All'),
        'fontCat_sans'      => lang('Sans serif'),
        'fontCat_serif'     => lang('Serif'),
        'fontCat_display'   => lang('Display fonts'),
        'fontCat_hand'      => lang('Handwriting'),
        'fontCat_mono'      => lang('Monospace'),
        'fontNone'          => lang('No font matches the search.'),
    );
}

// -- Icons and emoji (pg_image_editor_glyph.js) --

/**
 * The Sticker tool's icons and emoji: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_glyph()
{
    return array(
        'layer_glyph'        => lang('Icon or emoji'),
        'glyphIcons'         => lang('Icons'),
        'glyphIcon'          => lang('Icon'),
        'glyphEmoji'         => lang('Emoji'),
        'glyphIconFind'      => lang('Search icons by English name'),
        'glyphIconNone'      => lang('No icon matches the search.'),
        'glyphIconEnglish'   => lang('Icon names are in English, for example heart or star.'),
        'glyphIconMore'      => lang('Search to find the other icons.'),
        'glyphIconError'     => lang('The icons could not be loaded.'),
        'glyphRecent'        => lang('Recently used'),
        'glyphColor'         => lang('Icon colour'),
        'glyphEmojiCategory' => lang('Emoji category'),
        'glyphChange'        => lang('Change'),
        'glyphChangeHint'    => lang('Pick a sticker, icon or emoji to put in its place.'),
        'emojiCat_smileys'   => lang('Smileys'),
        'emojiCat_people'    => lang('People'),
        'emojiCat_nature'    => lang('Animals and nature'),
        'emojiCat_food'      => lang('Food and drink'),
        'emojiCat_travel'    => lang('Travel and places'),
        'emojiCat_activities' => lang('Activities'),
        'emojiCat_objects'   => lang('Objects'),
        'emojiCat_symbols'   => lang('Symbols'),
    );
}

/**
 * The Bootstrap Icons font the panel ships and its name => code point map,
 * for the Sticker tool's icons; each address carries the file's time so a
 * new icon set is fetched again.
 *
 * @return array font, map
 */
function pg_image_editor_icon_urls()
{
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/fonts/bootstrap-icons/';
    $dir = PG_FUNCTIONS_DIR . '/assets/fonts/bootstrap-icons/';

    return array(
        'font' => $base . 'fonts/bootstrap-icons.woff2?v=' . (int) @filemtime($dir . 'fonts/bootstrap-icons.woff2'),
        'map'  => $base . 'bootstrap-icons.json?v=' . (int) @filemtime($dir . 'bootstrap-icons.json'),
    );
}

// -- Data layer (pg_image_editor_data.js) --

/**
 * The data layer: its name and the words its drawing writes (%d is a
 * count of rows).
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_data()
{
    return array(
        'layer_data'  => lang('Data'),
        'dataEmpty'   => lang('No rows to show.'),
        'dataRefused' => lang('You cannot read this table.'),
        'dataMore'    => lang('%d more rows'),
        'dataCount'   => lang('Count'),
        'dataOther'   => lang('Other'),
        // A file the Workspace keeps draws no rows; an export is a still.
        'dataBare'    => lang('The rows show where the canvas is opened.'),
        'dataStill'   => lang('A saved picture keeps the rows as they are now and does not follow the table. The canvas opened again reads them anew.'),
        // The Data menu, its picker and the layer's panel.
        'dataPickTable'     => lang('Pick a table'),
        'dataPickView'      => lang('Pick a view'),
        'dataFind'          => lang('Search tables'),
        'dataNoTables'      => lang('There is no table you can read.'),
        'dataTablesError'   => lang('The tables could not be read.'),
        'dataRowsCount'     => lang('%d rows'),
        'dataNoChannel'     => lang('Not in a channel'),
        'dataBack'          => lang('Back'),
        'dataReading'       => lang('Reading the table…'),
        'dataOnlyTable'     => lang('Only a table fits: this table has no number column.'),
        'dataNoColumns'     => lang('This table has no columns to show.'),
        'dataColumnGone'    => lang('A column this layer showed was deleted from the table: pick another.'),
        'data_kind_table'   => lang('Table'),
        'data_kind_bar'     => lang('Bar chart'),
        'data_kind_stacked_bar' => lang('Stacked bar chart'),
        'data_kind_line'    => lang('Line chart'),
        'data_kind_area'    => lang('Area chart'),
        'data_kind_donut'   => lang('Donut chart'),
        'dataGroupLook'     => lang('Look'),
        'dataGroupText'     => lang('Text'),
        'dataTable'         => lang('Table'),
        'dataChange'        => lang('Change'),
        'dataLabel'         => lang('Label column'),
        'dataValues'        => lang('Value columns'),
        'dataGrouping'      => lang('Grouping'),
        'dataGroupNone'     => lang('None'),
        'dataSum'           => lang('Sum'),
        'dataAverage'       => lang('Average'),
        'dataSort'          => lang('Sort'),
        'dataSortLabel'     => lang('By label'),
        'dataSortValue'     => lang('By value'),
        'dataAsc'           => lang('Ascending'),
        'dataDesc'          => lang('Descending'),
        'dataLimit'         => lang('Row limit'),
        'dataKind'          => lang('Kind'),
        'dataColours'       => lang('Colours'),
        'dataPalette'       => lang('Palette'),
        'dataChannel'       => lang('Channel'),
        'dataChosen'        => lang('Chosen'),
        'dataLegend'        => lang('Chart legend'),
        'dataOff'           => lang('Off'),
        'dataTop'           => lang('Top'),
        'dataBottom'        => lang('Bottom'),
        'dataTitle'         => lang('Title'),
        'dataFormatNumbers' => lang('Number format'),
        'dataSize'          => lang('Type size'),
        'dataSmall'         => lang('Small'),
        'dataMedium'        => lang('Medium'),
        'dataLarge'         => lang('Large'),
    );
}

// -- Warp (pg_image_editor_warp.js) --

/**
 * The Warp tool: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_warp()
{
    return array(
        'hintWarp'       => lang('Select a path or shape, then pick a warp.'),
        'warpNote'       => lang('Select one path, shape or outlined text to warp it.'),
        'warpTextNote'   => lang('A text is warped once its letters are outlines.'),
        'warpToOutlines' => lang('Convert to outlines'),
        'warpStyles'     => lang('Warp styles'),
        'warp_none'      => lang('None'),
        'warp_arc'       => lang('Arc'),
        'warp_arch'      => lang('Arch'),
        'warp_bulge'     => lang('Bulge'),
        'warp_flag'      => lang('Flag'),
        'warp_wave'      => lang('Wave'),
        'warp_fish'      => lang('Fish'),
        'warp_rise'      => lang('Rise'),
        'warp_squeeze'   => lang('Squeeze'),
        'warp_twist'     => lang('Twist'),
        'warp_mesh'      => lang('Envelope'),
        'warpBend'       => lang('Bend'),
        'warpHorizontal' => lang('Horizontal distortion'),
        'warpVertical'   => lang('Vertical distortion'),
        'warpCols'       => lang('Columns'),
        'warpRows'       => lang('Rows'),
        'warpMeshNote'   => lang('Drag the mesh points on the picture to shape it.'),
        'warpMeshPoint'  => lang('Mesh point'),
        'warpReset'      => lang('Reset mesh'),
        'warpExpand'     => lang('Expand'),
        'warpExpandNote' => lang('Expand turns the warp into the path for good.'),
    );
}

// -- Free deformation (pg_image_editor_puppet.js) --

/**
 * The free deformation's labels.
 *
 * @return array
 */
function pg_image_editor_strings_puppet()
{
    return array(
        'hintPuppet'       => lang('Click the shape to pin it, then drag a pin to bend it. Alt and a click remove a pin.'),
        'puppetNote'       => lang('Select one path, shape or outlined text to pin it.'),
        'puppetTextNote'   => lang('A text takes pins once its letters are outlines.'),
        'puppetHowTo'      => lang('Click the shape to add a pin. Drag a pin to bend the shape around the others.'),
        'puppetCount'      => lang('Pins: {n}'),
        'puppetPin'        => lang('Deformation pin'),
        'puppetRemove'     => lang('Remove pin'),
        'puppetClear'      => lang('Remove all pins'),
        'puppetExpandNote' => lang('Expand turns the bent shape into the path for good.'),
    );
}

// -- Text to outlines (pg_image_editor_outline.js) --

/**
 * The Outline part's labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_outline()
{
    return array(
        'outlineConvert'    => lang('Convert to outlines'),
        'outlineNote'       => lang('The letters become a shape: they can no longer be typed into.'),
        'outlineSystemFont' => lang('This font comes with the computer and has no file to read. Choose a Google or site font first.'),
        'outlineShaping'    => lang('Letters of this script cannot be converted to outlines yet.'),
        'outlineMissing'    => lang('The font has no letter for: {chars}'),
        'outlineFontError'  => lang('The font file could not be loaded.'),
    );
}

/**
 * A Google Fonts family, weight and style as the editor names them:
 * family cleaned as pg_image_editor_text_families() does, weight 100-900
 * in hundreds (400 when not one).
 *
 * @return array family ('' when none is left), weight, italic, file (the
 *               cached file's name)
 */
function pg_image_editor_font_face($family, $weight, $italic)
{
    $family = mb_substr(trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z0-9 _\-.]/', '', (string) $family))), 0, 60);
    $weight = (int) $weight;
    $weight = (($weight >= 100) && ($weight <= 900)) ? (int) (round($weight / 100) * 100) : 400;
    $italic = !empty($italic);
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($family)), '-');

    return array(
        'family' => ($slug !== '') ? $family : '',
        'weight' => $weight,
        'italic' => $italic,
        'file'   => ($slug !== '') ? $slug . '-' . $weight . ($italic ? 'i' : '') . '.ttf' : '',
    );
}

/**
 * The Google Fonts stylesheet addresses to try for a face, nearest first:
 * the weight and style asked, the weight upright, the family's own face.
 * A family without the face asked is refused whole by Google.
 *
 * @return array URLs
 */
function pg_image_editor_font_css_urls($face)
{
    $base = 'https://fonts.googleapis.com/css2?family=' . str_replace('%20', '+', rawurlencode($face['family']));
    $urls = array();

    if ($face['italic']) {
        $urls[] = $base . ':ital,wght@1,' . $face['weight'];
    }

    $urls[] = $base . ':wght@' . $face['weight'];
    $urls[] = $base;

    return $urls;
}

/**
 * The first TrueType or OpenType file a Google Fonts stylesheet names (it
 * names one per face to a client that is not a browser), on Google's font
 * host only.
 *
 * @return string URL, or '' when there is none
 */
function pg_image_editor_font_file_url($css)
{
    if (preg_match_all('~url\((["\']?)(https://fonts\.gstatic\.com/[^)"\'\s]+)\1\)\s*format\(["\']?(truetype|opentype)["\']?\)~i', (string) $css, $m)) {
        return $m[2][0];
    }

    return '';
}

/**
 * Whether bytes start as a TrueType or CFF OpenType font (not WOFF, WOFF2
 * or a collection).
 *
 * @return bool
 */
function pg_image_editor_font_bytes_ok($bytes)
{
    return in_array(substr((string) $bytes, 0, 4), array("\x00\x01\x00\x00", 'OTTO', 'true'), true);
}

/**
 * Action font { family, weight, italic }: a Google Fonts face as its
 * TrueType file, fetched from Google once into data/fonts and sent from
 * there afterwards (browsers are served WOFF2, which needs Brotli to read).
 *
 * @return array array(payload, HTTP status): stream on success
 */
function pg_image_editor_action_font($request, $user)
{
    $face = pg_image_editor_font_face(isset($request['family']) ? $request['family'] : '', isset($request['weight']) ? $request['weight'] : 400, isset($request['italic']) ? $request['italic'] : false);

    if ($face['family'] === '') {
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_font_fetch.php');

    $path = pg_image_font_fetch($face)['path'];

    if ($path === '') {
        return pg_image_editor_refusal(lang('The font file could not be loaded.'));
    }

    return array(array('status' => 'success', 'stream' => $path, 'type' => (substr((string) @file_get_contents($path, false, null, 0, 4), 0, 4) === 'OTTO') ? 'font/otf' : 'font/ttf'), 200);
}

// -- Callers: an endpoint of their own, a page's content --

/**
 * An edit of the picture at $path, drawn as a copy is (first frame, the
 * file's own format), for an endpoint that stores the result itself
 * (workspace_file_save.php, save.url of the editor). The request is the
 * editor's save body: doc, overlay, redact and, without Imagick, colour.
 * The redaction is burned in as a save's step 4; its masks are removed on
 * every path.
 *
 * @param string $path
 * @param array  $request
 * @param bool   $png     write a PNG whatever the file's format, so what is
 *                        see-through stays clear (action base for Convert to
 *                        a layer); the endpoints keep the file's own format
 * @return array error: '' or why not; data: the bytes; extension: jpg,
 *               png, webp or gif; redacted: whether areas were burnt in
 */
function pg_image_editor_render($path, $request, $png = false)
{
    $check = pg_image_edit_validate(isset($request['doc']) ? $request['doc'] : null);
    $refused = array('error' => lang('Invalid request.'), 'data' => '', 'extension' => '', 'redacted' => false);
    $size = is_file($path) ? @getimagesize($path) : false;
    $types = array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif');

    if (($check['error'] !== '') || !$check['edit'] || !$size || !isset($types[(int) $size[2]])) {
        return $refused;
    }

    pg_time_limit(120);

    $edit = $check['edit'];
    $edit['first_frame'] = true;
    // Beside the picture, as a save keeps its temporary files.
    $stem = $path . '.' . (function_exists('getmypid') ? getmypid() : uniqid());
    $overlay = '';
    $layer = '';
    $source = $path;

    if (!empty($request['overlay'])) {
        $overlay = $stem . '.overlay.tmp';

        if (!pg_image_editor_take_png($request['overlay'], $overlay, $edit['out_w'], $edit['out_h'])) {
            return $refused;
        }

        $edit['overlay'] = $overlay;
    }

    // Step 4, the redaction, as for a save: refused areas end the render.
    $redactions = pg_image_editor_take_redactions(isset($request['redact']) ? $request['redact'] : null, $edit, $stem);

    if ($redactions === false) {
        @unlink($overlay);
        return $refused;
    }

    if ($redactions) {
        $edit['redact'] = $redactions;
    }

    // The selection's areas, as for a save; dropped with the redactions.
    $masks = pg_image_editor_take_masks(isset($request['masks']) ? $request['masks'] : null, $edit, $stem . '.m');

    if ($masks === false) {
        @unlink($overlay);
        pg_image_editor_drop_redactions($redactions);
        return $refused;
    }

    if ($masks) {
        $edit['masks'] = $masks;
    }

    // Without Imagick the browser sends the colour step done, as for a save.
    if (!empty($request['colour']) && !empty($edit['color'])) {
        $layer = $stem . '.colour.tmp';
        $taken = pg_image_editor_take_picture($request['colour'], $layer);
        $width = ($edit['rot'] % 180) ? $edit['space_h'] : $edit['space_w'];
        $height = ($edit['rot'] % 180) ? $edit['space_w'] : $edit['space_h'];

        if (!$taken || ($taken[0] > $width + 0.5) || ($taken[1] > $height + 0.5) || (abs($taken[0] - $taken[1] * $width / $height) > 1.5)) {
            @unlink($layer);
            @unlink($overlay);
            pg_image_editor_drop_redactions(array_merge($redactions, $masks));
            return $refused;
        }

        $source = $layer;
        $edit['color'] = null;
        $edit['type'] = (int) $size[2];

    } elseif (!empty($edit['color']) && !class_exists('Imagick')) {
        @unlink($overlay);
        pg_image_editor_drop_redactions(array_merge($redactions, $masks));
        return $refused;
    }

    if ($png) {
        $edit['type'] = IMAGETYPE_PNG;
    }

    $report = pg_image_edit_apply($source, $edit, array('quality' => 92));

    @unlink($overlay);
    @unlink($layer);
    pg_image_editor_drop_redactions(array_merge($redactions, $masks));

    if (($report['status'] !== 'success') || !is_string($report['data'])) {
        return array('error' => pg_image_editor_report_message($report, basename($path)), 'data' => '', 'extension' => '', 'redacted' => false);
    }

    $made = @getimagesizefromstring($report['data']);

    if (!$made || !isset($types[(int) $made[2]])) {
        return array('error' => lang('Sorry, the file could not be saved.'), 'data' => '', 'extension' => '', 'redacted' => false);
    }

    return array('error' => '', 'data' => $report['data'], 'extension' => $types[(int) $made[2]], 'redacted' => !empty($redactions));
}

/**
 * Where a page's picture lives, by the object type of its edit button
 * (includes/fn/content.php, frontend.src.js): the table, its id column and
 * the column holding the content. A product's column is chosen by the
 * button (image_name, details, else full_description).
 *
 * @return array type => array(table, id column, content column)
 */
function pg_image_editor_content_places()
{
    return array(
        'ad'                   => array('ads', 'id', 'content'),
        'calendar_event'       => array('calendar_events', 'id', 'full_description'),
        'cregion'              => array('cregion', 'cregion_id', 'cregion_content'),
        'pregion'              => array('pregion', 'pregion_id', 'pregion_content'),
        'system_region_header' => array('page', 'page_id', 'system_region_header'),
        'system_region_footer' => array('page', 'page_id', 'system_region_footer'),
        'product'              => array('products', 'id', 'full_description'),
        'product_group'        => array('product_groups', 'id', 'full_description'),
        'form_field'           => array('form_fields', 'id', 'information'));
}

/**
 * Whether the signed-in user may edit the page a picture stands on.
 *
 * @param int $page_id
 * @return bool
 */
function pg_image_editor_page_access($page_id)
{
    return pg_page_edit_access((int) $page_id, (int) db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $page_id . "'"));
}

/**
 * Whether a user of the user role (3) may change the content of an object;
 * the other roles may. The rules the page editor applies to each kind.
 *
 * @return bool
 */
function pg_image_editor_content_allowed($type, $id, $user)
{
    if ((int) $user['role'] < 3) {
        return true;
    }

    switch ($type) {
        case 'ad':
            return in_array((int) db_value("SELECT ad_region_id FROM ads WHERE id = '" . e($id) . "'"), array_map('intval', get_items_user_can_edit('ad_regions', $user['id'])), true);

        case 'pregion':
            return pg_image_editor_page_access((int) db_value("SELECT pregion_page FROM pregion WHERE pregion_id = '" . e($id) . "'"));

        case 'system_region_header':
        case 'system_region_footer':
            return pg_image_editor_page_access($id);

        case 'cregion':
            return in_array((int) $id, array_map('intval', get_items_user_can_edit('common_regions', $user['id'])), true);

        case 'calendar_event':
            return $user['manage_calendars'] && validate_calendar_event_access($id);

        case 'product':
        case 'product_group':
            return (bool) $user['manage_ecommerce'];

        case 'form_field':
            return pg_image_editor_page_access((int) db_value("SELECT page_id FROM form_fields WHERE id = '" . e($id) . "'"));
    }

    return false;
}

/**
 * Action content { object_type, object_id, column, from, to }: a copy saved
 * from a page's picture (to: its file id) takes the place of the picture it
 * was made from (from: that file's name) in the content of the page region,
 * ad, product or other object the edit button named.
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_content($request, $user)
{
    $type = isset($request['object_type']) ? (string) $request['object_type'] : '';
    $id = isset($request['object_id']) && is_scalar($request['object_id']) ? (int) $request['object_id'] : 0;
    $column = isset($request['column']) ? (string) $request['column'] : '';
    $from = isset($request['from']) && is_string($request['from']) ? $request['from'] : '';
    $places = pg_image_editor_content_places();
    $copy = pg_image_editor_file(isset($request['to']) ? $request['to'] : 0, $user);

    if ($copy['refusal']) {
        return $copy['refusal'];
    }

    if (!isset($places[$type]) || ($id <= 0) || ($from === '') || !db_value("SELECT id FROM files WHERE name = '" . e($from) . "'")) {
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    // A region made a shared component draws the component; its row is no
    // longer read.
    if (($type === 'cregion') && in_array($id, pg_common_region_converted_ids(), true)) {
        return array(array('status' => 'success'), 200);
    }

    if (!pg_image_editor_content_allowed($type, $id, $user)) {
        log_activity(lang('access denied to update content with image from the Artifact Canvas because user does not have access to edit it'), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');
        return pg_image_editor_refusal(lang('Access denied'), 403);
    }

    list($table, $key, $field) = $places[$type];
    $name = (string) $copy['row']['name'];

    if (($type === 'product') || ($type === 'product_group')) {
        $field = in_array($column, array('image_name', 'details'), true) ? $column : 'full_description';
    }

    if ($field === 'image_name') {
        $content = $name;
    } else {
        $content = update_image_in_content((string) db_value("SELECT `$field` FROM `$table` WHERE `$key` = '" . e($id) . "'"), $from, $name);
    }

    // Recorded as the object's own screen records a change: the audit trail
    // of a product or a page's header and footer, and the activity log.
    $before = pg_audit_fetch($table, $id);

    if (!db_q("UPDATE `$table` SET `$field` = ? WHERE `$key` = ?", array($content, $id))) {
        return pg_image_editor_refusal(lang('Sorry, the file could not be saved.'));
    }

    pg_audit_record('update', $table, $id, $before);
    log_activity(lang(array('string' => 'picture ({var:1}) was put in place of ({var:2}) from the Artifact Canvas', 'vars' => array($name, $from))), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');

    return array(array('status' => 'success'), 200);
}

// -- Shape builder (pg_image_editor_builder.js) --

/**
 * The Shape builder part's labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_builder()
{
    return array(
        'pathfinder'     => lang('Combine shapes'),
        'pfUnite'        => lang('Unite'),
        'pfMinusFront'   => lang('Subtract front'),
        'pfIntersect'    => lang('Intersect'),
        'pfExclude'      => lang('Exclude'),
        'pfDivide'       => lang('Divide'),
        'pathfinderNote' => lang('Select two or more closed shapes or paths to combine them, or click where shapes overlap to unite them. A drag across regions merges or removes only those regions.'),
        'builderNote'    => lang('Click where the selected shapes overlap to unite them; drag across their regions to merge or remove only those. Alt while dragging removes them too.'),
        'hintBuilder'    => lang('Click where shapes overlap: unite them. Drag across regions: merge only those. Alt-drag: remove them.'),
        'selectShapes'   => lang('Select all shapes'),
        'builderDrag'    => lang('Dragging across regions'),
        'builderMerge'   => lang('Merge'),
        'builderRemove'  => lang('Remove'),
    );
}

// -- Selection bar (pg_image_editor_actions.js) --

/**
 * The selection bar's own labels; its commands use the labels of the parts
 * that own them (Duplicate, Delete, Invert…).
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_actions()
{
    return array(
        'actBar'         => lang('Selection actions'),
        'actOptions'     => lang('Options'),
        'actEditText'    => lang('Edit text'),
        'actMotion'      => lang('Motion'),
        'actMore'        => lang('More'),
        'actMoreOptions' => lang('More options'),
        'actNudgeLeft'   => lang('Move left'),
        'actNudgeUp'     => lang('Move up'),
        'actNudgeDown'   => lang('Move down'),
        'actNudgeRight'  => lang('Move right'),
    );
}

// -- Context menu (pg_image_editor_menu.js) --

/**
 * The context menu's own labels; its other items use the labels of the
 * parts that own them (Duplicate, Bring to front, Combine shapes…).
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_menu()
{
    return array(
        'ctxMenu'       => lang('Commands'),
        'ctxCut'        => lang('Cut'),
        'ctxCopy'       => lang('Copy'),
        'ctxPaste'      => lang('Paste'),
        'ctxExpandWarp' => lang('Expand warp'),
        'ctxImportFile' => lang('Import from this computer'),
    );
}

// -- A locked layer in the panel (pg_image_editor_lock.js) --

/**
 * The line over the controls of a locked layer; its button is the layers
 * list's Unlock.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_lock()
{
    return array(
        'lockedOne'  => lang('This layer is locked.'),
        'lockedAll'  => lang('The selected layers are locked.'),
        'lockedSome' => lang('{n} of the {m} selected layers are locked and stay as they are.'),
    );
}

// -- Copy and paste style, the eyedropper (pg_image_editor_style.js) --

/**
 * The style keys' menu rows and their note, and the eyedropper's button
 * and hint.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_style()
{
    return array(
        'styleCopy'   => lang('Copy style'),
        'stylePaste'  => lang('Paste style'),
        'styleCopied' => lang('Style copied'),
        'eyedropper'  => lang('Pick a color from the canvas'),
        'eyedropHint' => lang('Click a color. Esc to leave.'),
    );
}

// -- Area selection (pg_image_editor_area.js) --

/**
 * The Select area part's labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_area()
{
    return array(
        'hintArea'        => lang('Drag on the picture to select an area. Shift adds to the selection, Alt takes away from it.'),
        'areaIntro'       => lang('Draw a shape on the picture, or click it with the magic wand, to select an area.'),
        'areaShape'       => lang('Shape'),
        'areaRect'        => lang('Rectangle'),
        'areaEllipse'     => lang('Ellipse'),
        'areaLasso'       => lang('Lasso'),
        'areaPolygon'     => lang('Polygon'),
        'areaWand'        => lang('Magic wand'),
        'areaMode'        => lang('Selection'),
        'areaNew'         => lang('New'),
        'areaAdd'         => lang('Add'),
        'areaSub'         => lang('Subtract'),
        'areaTolerance'   => lang('Tolerance'),
        'areaContiguous'  => lang('Contiguous'),
        'areaFeather'     => lang('Feather'),
        'areaInvert'      => lang('Invert'),
        'areaClear'       => lang('Deselect'),
        'areaRedact'      => lang('Redact the selection'),
        'areaPolygonNote' => lang('Click to add corners; double-click, or click the first corner, to close the shape.'),
        'areaWandNote'    => lang('The magic wand cannot read this picture.'),
        'subjectSelect'   => lang('Select subject'),
        'subjectBusy'     => lang('Finding the subject…'),
        'subjectNote'     => lang('Finds the subject of the picture; draw a rectangle round it first to help.'),
        'subjectNone'     => lang('No subject was found; draw a rectangle round it and try again.'),
        'subjectRead'     => lang('Select subject cannot read this picture.'),
        'subjectError'    => lang('The subject could not be found.'),
        'subjectRefine'   => lang('Refine the subject'),
        'subjectKeep'     => lang('Add to subject'),
        'subjectRemove'   => lang('Remove from subject'),
        'subjectBrush'    => lang('Brush size'),
        'subjectBrushNote' => lang('Paint over what to keep or take away; the subject is found again.'),
        'subjectRefining' => lang('Finding the subject again…'),
        'subjectEdge'     => lang('Soft edge'),
        'areaLimit'       => lang('The selection has as many shapes as it can hold; invert or deselect it to go on.'),
        'areaWith'        => lang('With the selection'),
        'areaErase'       => lang('Erase inside'),
        'areaKeep'        => lang('Keep only'),
        'areaCopy'        => lang('Copy to a layer'),
        'areaCut'         => lang('Cut to a layer'),
        'areaAdjust'      => lang('Adjust inside'),
        'areaCopyNote'    => lang('This picture cannot be read back, so the selection cannot be copied.'),
        'areaCutName'     => lang('Cut-out'),
        'layer_erase'     => lang('Erased area'),
        'layer_adjust'    => lang('Adjusted area'),
        'eraseFill'       => lang('Fill with a colour'),
        'eraseColour'     => lang('Fill colour'),
        'eraseWith'       => lang('Fill the erased part'),
        'eraseNone'       => lang('See-through'),
        'eraseColourKind' => lang('Colour'),
        'eraseBlur'       => lang('Blur'),
        'erasePicture'    => lang('Picture'),
        'eraseBlurAmount' => lang('Blur amount'),
        'erasePick'       => lang('Choose another picture'),
        'removeBg'        => lang('Remove background'),
        'eraseJpegNote'   => lang('A JPEG cannot be see-through: saving makes a PNG copy beside it. Choose a fill colour to keep the JPEG.'),
    );
}

// -- A recorded move (pg_image_editor_record.js) --

/**
 * The recording part's labels: Record beside Play, the Path tab's
 * recording section, the phone's pill and the hint.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_record()
{
    return array(
        'recRecord'    => lang('Record a move'),
        'recStop'      => lang('Stop recording'),
        'recBadge'     => lang('REC'),
        'recTitle'     => lang('Recording a move'),
        'recRate'      => lang('Recording speed'),
        'recNote'      => lang('While you drag the layer the time runs; letting go stops the recording and its path becomes keyframes with its speed. The keyframes inside the recorded span are replaced.'),
        'recPick'      => lang('Select one layer or a group to record its move.'),
        'recHint'      => lang('Recording: drag the layer, letting go stops it · Esc cancels the recording'),
        'recHintPhone' => lang('Drag the layer; letting go stops the recording.'),
    );
}

// -- Follow (pg_image_editor_follow.js) --

/**
 * Follow's labels: its button in the Path tab, the hint while a box is
 * drawn, the progress pill, and what is said when it cannot start or the
 * followed area is lost.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_follow()
{
    return array(
        'followFollow'    => lang('Follow'),
        'followCancel'    => lang('Cancel Follow'),
        'followPick'      => lang('Select one layer that is not a video to make it follow an area of a video.'),
        'followNote'      => lang('Follow moves the layer with an area of a video from the playhead on. A clip trimmed, moved, split or sped up later is not followed again by itself: press Follow again.'),
        'followHint'      => lang('Drag a box over what to follow · Esc cancels'),
        'followHintRun'   => lang('Following the area through the video · Esc cancels'),
        // On a touch screen the hints name no key.
        'followHintTouch'    => lang('Drag a box over what to follow'),
        'followHintRunTouch' => lang('Following the area through the video'),
        'followNoVideo'   => lang('Move the playhead onto a video first.'),
        'followShort'     => lang('Less than 0.2 s of the video is left from the playhead. Move the playhead back.'),
        'followBusy'      => lang('Following…'),
        'followCancelRun' => lang('Cancel'),
        'followLost'      => lang('Lost it at {var:1}. The move up to there is kept; move the playhead there and follow again.'),
        // Why it was lost and what helps: said in full the first time only,
        // then followLost (M.followLostText()).
        'followLostSmall' => lang('Lost it at {var:1}: in this video it is only a few pixels across. The move up to there is kept. A thing that shows larger follows better: a clip filmed closer or at a higher resolution.'),
        'followLostMatch' => lang('Lost it at {var:1}: what the box holds changed too much there, or the box holds background that moves differently. The move up to there is kept. Draw the box inside the thing, over its clearest part, and follow again from there.'),
        'followLostEdge'  => lang('It left the picture at {var:1}. The move up to there is kept.'),
        'followTiny'      => lang('The box is too small in this video\'s own pixels. Draw a larger box.'),
        'followFlat'      => lang('There is nothing in the box to follow. Draw it over a part with some detail.'),
        'followError'     => lang('The video could not be followed.'),
    );
}

// -- Reading a video (pg_image_editor_video.js) --

/**
 * The video reading part's labels: what is said when a video cannot be
 * opened or this browser cannot decode it.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_video()
{
    return array(
        'videoFormat'     => lang('This file is not an MP4 or WebM video.'),
        'videoBroken'     => lang('This video could not be read: the file is damaged or incomplete.'),
        'videoFragmented' => lang('This video is saved in parts for streaming and cannot be edited. Save it again as a normal MP4.'),
        'videoNoTrack'    => lang('This file has no picture track.'),
        'videoNoCodecs'   => lang('This browser cannot edit videos. Use a current Chrome, Edge, Safari or Firefox.'),
        'videoCodec'      => lang('This browser cannot play {var:1} video. Save the video as H.264 MP4 or WebM, or open it in another browser.'),
    );
}

// -- The video layer (pg_image_editor_clip.js) --

/**
 * The video layer's labels: its panel, the Import menu's item, the videos
 * from Files, the upload from this computer and the clip rows' editing.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_clip()
{
    return array(
        'layer_video'     => lang('Video'),
        'clipTab'         => lang('Video clip'),
        'clipTabMotion'   => lang('Motion'),
        'clipFrom'        => lang('Source in'),
        'clipTo'          => lang('Source out'),
        'clipSpeed'       => lang('Speed'),
        'clipSpeedMuted'  => lang('The sound of a clip plays only at 1× speed.'),
        'clipNoSound'     => lang('This video has no sound.'),
        'clipDetach'      => lang('Detach sound'),
        'clipDetachNote'  => lang('Mutes the clip and adds its sound as a row of its own'),
        'clipDetachFrom'  => lang('Detach from a video'),
        'clipDetachSpeed' => lang('The sound is detached only at 1× speed: set the clip\'s speed to 1× first.'),
        'clipDetachLocked' => lang('Unlock the clip to detach its sound.'),
        'clipDetachFull'  => lang('This canvas already holds {max} sounds: delete one to detach another.'),
        'clipDetachDone'  => lang('This clip\'s sound is already detached: it is a row under Sounds.'),
        'clipReplace'     => lang('Replace'),
        'clipBroken'      => lang('This video could not be opened in this browser.'),
        'clipNote'        => lang('The video plays with the play bar in the Animate tool. A saved picture shows its frame at the source in.'),
        'clipImportSite'  => lang('Video from the site'),
        'clipFiles'       => lang('Videos from Files'),
        'clipFind'        => lang('Search videos'),
        'clipFilesNone'   => lang('No videos yet. Upload MP4 or WebM files in the File Manager.'),
        'clipFilesError'  => lang('The videos could not be loaded.'),
        'clipLoading'     => lang('Opening the video...'),
        'clipUploading'   => lang('Uploading the video into Files...'),
        'clipUploadError' => lang('The video could not be uploaded.'),
        'clipNeedsFiles'  => lang('A video is added through Files: save this image in the File Manager first.'),
        'clipSplit'       => lang('Split clip'),
        'clipSplitNote'   => lang('Splits the clip in two at the playhead: in the Animate tool, put the playhead inside the clip.'),
        'clipMarkNote'    => lang('Put the playhead inside the clip to trim its start or end to it.'),
        'clipSameSource'  => lang('Same source'),
        'clipFromSource'  => lang('From the source'),
        'clipOnTimeline'  => lang('On the timeline'),
        'clipPillStart'   => lang('Start frame · source {source} · clip {length}'),
        'clipPillEnd'     => lang('End frame · source {source} · clip {length}'),
        'clipTracksNote'  => lang('While an end is dragged the stage shows its frame. The clips after it follow with no gap and the length of the document follows the clips. Ends snap to the playhead, the other layers\' ends and 0.1 s steps; Shift turns snapping off.'),
        'hintClipMove'    => lang('Clip: moving · Shift turns off snapping · Esc cancels'),
        'hintClipTrim'    => lang('Trim: dragging an end · Shift turns off snapping · Esc cancels'),
        'hintClips'       => lang('Clips: drag the middle to move · the ends trim · the button between two clips opens the transition'),
        'clipTabFx'       => lang('Effects'),
        'clipFxReset'     => lang('Reset'),
        'clipFxNote'      => lang('The settings apply to this clip in every frame.'),
        'clipFxNoteSound' => lang('Off 1× speed the clip\'s sound is muted.'),
        'clipFxBlurLabel' => lang('Blurriness'),
        'clipTransitionOff' => lang('No transition'),
        'clipCorners'     => lang('Corners'),
        'clipBorder'      => lang('Border'),
        'clipBorder_0'    => lang('White border'),
        'clipBorder_1'    => lang('Black border'),
        'clipBorder_2'    => lang('Red border'),
        'clipBorder_3'    => lang('Blue border'),
        'clipTransition'  => lang('Transition to the next clip'),
        'clipTransitionNone' => lang('No clip starts where this one ends on its row. Put the next clip right after it to add a transition.'),
        'clipTransitionOpen' => lang('Transition after {name}'),
        'clipPictureName' => lang('Animated picture'),
        'clipPictureLoading' => lang('Opening the animated picture...'),
        'clipPictureUploading' => lang('Uploading the animated picture into Files...'),
        'clipPictureStill' => lang('This browser cannot play it'),
        'clipPictureStillNote' => lang('This browser cannot play animated pictures: the first picture is shown and saved.'),
        'clipPictureNote' => lang('The picture plays with the play bar in the Animate tool. A saved picture shows its frame at the source in.'),
        'clipPictureNot'  => lang('{name} is not an animated picture.'),
    );
}

/**
 * The video types the editor's video layer reads (the model's CLIP_TYPES).
 *
 * @return array lower-case file types
 */
function pg_image_editor_clip_types()
{
    return array('mp4', 'm4v', 'webm');
}

/**
 * The animated picture types a clip reads beside the videos (the model's
 * picAnim()).
 *
 * @return array lower-case file types
 */
function pg_image_editor_clip_picture_types()
{
    return array('gif', 'png', 'webp');
}

/**
 * The format of a clip's upload told by its bytes, never its name:
 * 'mp4', 'webm' or an animated picture's 'gif', 'png', 'webp', '' for
 * anything else (pg_image_editor_animation_type()). Pure.
 *
 * @param string $bytes the file, or at least its head
 * @return string
 */
function pg_image_editor_clip_format($bytes)
{
    $format = pg_image_editor_animation_type($bytes);

    return in_array($format, array_merge(array('mp4', 'webm'), pg_image_editor_clip_picture_types()), true) ? $format : '';
}

/**
 * Action video_files: the newest videos in Files, or those whose name holds
 * the search, for Import's Video from the site and the clip's Replace. Read
 * only; a role-3 user sees the folders they may edit.
 *
 * Where the host reads a video's frame, each file carries its frame's
 * address and, once that frame has read it, its length
 * (pg_video_list_details()).
 *
 *   { search?: string } -> { status, files: [{ id, name, url, size, thumb?,
 *       length_label?, length_spoken? }] }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_video_files($request, $user)
{
    $search = (isset($request['search']) && is_string($request['search'])) ? trim(mb_substr($request['search'], 0, 100)) : '';
    $folders = ((int) $user['role'] === 3) ? get_folders_that_user_has_access_to($user['id']) : null;
    $where = pg_image_editor_sound_where($search, $folders, pg_image_editor_closed_folder_ids(), null, pg_image_editor_clip_types());
    $rows = ($where === null) ? array() : db_items(
        "SELECT id, name, type, folder, size, timestamp
        FROM files
        WHERE $where
        ORDER BY timestamp DESC
        LIMIT 60");
    $rows = is_array($rows) ? $rows : array();
    $files = pg_image_editor_sound_rows($rows, $folders, pg_image_editor_clip_types());
    $stamps = array_column($rows, 'timestamp', 'id');

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/video_frame.php');

    foreach ($files as $index => $file) {
        $video = pg_video_list_details($file['name'], $file['id']);

        if ($video['frame']) {
            $stamp = isset($stamps[$file['id']]) ? (int) $stamps[$file['id']] : 0;
            $files[$index]['thumb'] = pg_image_panel_thumb_url($file['url'] . ($stamp ? '?v=' . $stamp : ''), true);
            $files[$index]['length_label'] = $video['length_label'];
            $files[$index]['length_spoken'] = $video['length_spoken'];
        }
    }

    return array(array('status' => 'success', 'files' => $files), 200);
}

/**
 * Action video_upload: a video or an animated picture from this computer into Files, so a clip
 * names a file of the site. The bytes follow the request's line
 * (pg_image_editor_binary_body()), or came in parts (its upload member,
 * pg_image_editor_upload_take()); the type is told by them. It lands as
 * pg_image_editor_upload_place() says.
 *
 *   { file_id | folder_id, name?, upload? } + bytes
 *       -> { status, id, name, folder, url, size }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_video_upload($request, $user)
{
    list($refusal, $head, , $id) = pg_image_editor_upload_take($request, $user, 'video');

    if ($refusal) {
        return $refusal;
    }

    $format = pg_image_editor_clip_format($head);

    if ($format === '') {
        return pg_image_editor_refusal(lang('Only MP4 and WebM videos can be added.'));
    }

    $stem = in_array($format, pg_image_editor_clip_picture_types(), true) ? lang('Picture') : lang('Video');

    return pg_image_editor_upload_place($request, $user, $format, $stem, $head, $id);
}

// -- An animation's sound in its video (pg_image_editor_mix.js) --

/**
 * The mix part's labels: the Save animation dialog's note on the formats
 * without sound, its Sound field and the steps of mixing and encoding the
 * sound. {codec}, {names}, {format}, {size} and {name} are filled in by the
 * script.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_mix()
{
    return array(
        'mixNone'        => lang('GIF, APNG, WebP and PDF carry no sound: the sound of this document goes only into MP4 and WebM video.'),
        'mixSound'       => lang('Sound'),
        'mixSpec'        => lang('{codec} · 128 kbps · stereo'),
        'mixAdd'         => lang('Add sound: {names}'),
        'mixCannot'      => lang('This browser cannot encode the sound for {format}: the video is saved without it.'),
        'mixEstimate'    => lang('sound {size}'),
        'mixLocal'       => lang('Frames and sound are drawn, mixed and encoded in this browser.'),
        'mixRate'        => lang('{codec} 128 kbps'),
        'animStep_mix'   => lang('Mixing the sound'),
        'animStep_audio' => lang('Encoding the sound ({codec})'),
        'mixFileError'   => lang('The sound {name} could not be read.'),
        'mixError'       => lang('This browser cannot mix the sound.'),
    );
}

// -- Large files (pg_image_editor_upload.js) --

/**
 * The upload part's labels: a file sent in parts, its progress, a broken
 * connection, the resume, and a sound from this computer. {name}, {done},
 * {size} and {pct} are filled in by the script.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_upload()
{
    return array(
        'uploadSent'      => lang('{done} of {size} sent'),
        'uploadProgress'  => lang('Uploading {name}: {pct}'),
        'uploadResume'    => lang('Going on with {name} from {done}.'),
        'uploadWaiting'   => lang('The connection dropped: the upload goes on when it is back.'),
        'uploadBroken'    => lang('The upload stopped. Pick the same file again to go on from where it stopped.'),
        'uploadTooLarge'  => lang('The file is larger than the {size} Files take here.'),
        'uploadError'     => lang('The file could not be uploaded.'),
        'soundComputer'   => lang('From this computer'),
        'soundUploading'  => lang('Uploading the sound into Files...'),
        'soundNeedsFiles' => lang('A sound is added through Files: save this image in the File Manager first.'),
    );
}

/**
 * The phone's rows (pg_image_editor_phone.js): the folded sounds' line and
 * Split in the selection bar.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_phone()
{
    return array(
        'phoneSounds'    => lang('Sound · {n} rows'),
        'phoneSoundsOne' => lang('Sound · 1 row'),
        'actSplit'       => lang('Split'),
    );
}

/**
 * The kinds of file the editor sends in parts, each with the action that
 * takes the finished upload (its upload member names it).
 *
 * @return array kind => action
 */
function pg_image_editor_upload_kinds()
{
    return array('video' => 'video_upload', 'sound' => 'sound_upload', 'animation' => 'animation', 'design' => 'design_file');
}

/**
 * The highest value of the image editor's largest upload, in MB (the field
 * "Largest Video Or Sound In The Design Canvas (MB)"): 10 GB, far above what
 * a browser tab decodes or encodes, so the field never holds the editor back
 * while a typo of an extra digit is still refused.
 *
 * @return int
 */
function pg_image_editor_upload_max_mb_most()
{
    return 10240;
}

/**
 * The largest upload as stored (the config_text row
 * image_editor_upload_max_mb), held between 0 and
 * pg_image_editor_upload_max_mb_most(). Pure.
 *
 * @param mixed $value
 * @return int 0: PHP's upload_max_filesize
 */
function pg_image_editor_upload_max_mb_clamp($value)
{
    $value = is_numeric($value) ? (int) $value : 0;

    return max(0, min(pg_image_editor_upload_max_mb_most(), $value));
}

/**
 * The largest upload set under Site Settings, Features, in MB, kept as the
 * config_text row image_editor_upload_max_mb (the config row has no room for
 * a column); 0 without the row, the table or a value.
 *
 * @return int
 */
function pg_image_editor_upload_max_mb()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');

    return pg_image_editor_upload_max_mb_clamp(pg_config_text('image_editor_upload_max_mb'));
}

/**
 * Stores the largest upload in MB, clamped; 0 keeps PHP's upload_max_filesize.
 *
 * @param mixed $value
 * @return bool false without the config_text table or on a failed write
 */
function pg_image_editor_upload_max_mb_save($value)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');

    return pg_config_text_save('image_editor_upload_max_mb', (string) pg_image_editor_upload_max_mb_clamp($value));
}

/**
 * The bounds of a file sent in parts, from pg_upload_limits(), PHP's own
 * upload_max_filesize and the setting. Pure.
 *
 *   part     the bytes one part carries: one request's bound
 *            (pg_image_editor_animation_limit()) less room for the request's
 *            line, at most 8 MB so a dropped connection loses little
 *   request  one request's bound (0: none known)
 *   max      the largest file: the setting when above 0, else
 *            upload_max_filesize, which a host sets for a file whatever the
 *            request's size; never below one request (0: none known)
 *
 * The setting may stand above upload_max_filesize: each part is one request's
 * raw body, which that ini value does not bound.
 *
 * @param array $limits pg_upload_limits()
 * @param int $file_max upload_max_filesize in bytes
 * @param int $setting_mb pg_image_editor_upload_max_mb() (0: none)
 * @return array part, request, max
 */
function pg_image_editor_upload_limits_of($limits, $file_max, $setting_mb = 0)
{
    $request = pg_image_editor_animation_limit($limits);
    $most = 8 * 1024 * 1024;
    $part = ($request > 0) ? min($most, max(16384, $request - min(65536, (int) floor($request / 2)))) : $most;
    $setting_mb = pg_image_editor_upload_max_mb_clamp($setting_mb);
    $file_max = ($setting_mb > 0) ? $setting_mb * 1024 * 1024 : max(0, (int) $file_max);
    $max = ($file_max > 0) ? (($request > 0) ? max($file_max, $request) : $file_max) : $request;

    return array('part' => $part, 'request' => $request, 'max' => $max);
}

/**
 * This server's bounds (pg_image_editor_upload_limits_of()): every limit of
 * a large file is read here.
 *
 * @return array part, request, max
 */
function pg_image_editor_upload_limits()
{
    static $limits = null;

    if ($limits === null) {
        $limits = pg_image_editor_upload_limits_of(pg_upload_limits(), pg_ini_bytes(@ini_get('upload_max_filesize')), pg_image_editor_upload_max_mb());
    }

    return $limits;
}

// Unfinished uploads are scratch files: data/temp is never served and the
// Clean Up screen empties it.
function pg_image_editor_upload_dir()
{
    return PG_FUNCTIONS_DIR . '/data/temp/image_editor_uploads';
}

// An upload nothing was added to for a day is gone.
function pg_image_editor_upload_ttl()
{
    return 86400;
}

/**
 * An upload's id as the browser sends it: 32 lower-case hex digits. Pure.
 *
 * @param mixed $id
 * @return bool
 */
function pg_image_editor_upload_id_ok($id)
{
    return is_string($id) && (preg_match('/^[a-f0-9]{32}$/', $id) === 1);
}

/**
 * Whether a kept upload may go on for this user now. Pure.
 *
 * @param mixed $meta the upload's decoded .json (user, kind, size)
 * @param int $user_id
 * @param int $touched when its bytes were last written (Unix time)
 * @param int $now
 * @param int $ttl seconds
 * @return string '' it may, 'gone' no such upload, 'foreign' another
 *                user's, 'stale' nothing added for $ttl seconds
 */
function pg_image_editor_upload_state($meta, $user_id, $touched, $now, $ttl)
{
    $kinds = pg_image_editor_upload_kinds();

    if (!is_array($meta) || !isset($meta['user'], $meta['kind'], $meta['size']) || !is_int($meta['user']) || !is_int($meta['size'])
        || !is_string($meta['kind']) || !isset($kinds[$meta['kind']]) || ($meta['size'] <= 0)) {
        return 'gone';
    }

    if ($meta['user'] !== (int) $user_id) {
        return 'foreign';
    }

    return (((int) $now - (int) $touched) > (int) $ttl) ? 'stale' : '';
}

/**
 * Whether a part may be added: it starts where the server's bytes end, is
 * no longer than a part and does not run past the file's size. Pure.
 *
 * @return string '' it may, 'offset' it starts elsewhere (the browser goes
 *                on from the server's count), 'size' too long or empty
 */
function pg_image_editor_upload_part_check($size, $received, $offset, $length, $part)
{
    if ((int) $offset !== (int) $received) {
        return 'offset';
    }

    if (((int) $length <= 0) || ((int) $length > (int) $part) || ((int) $received + (int) $length > (int) $size)) {
        return 'size';
    }

    return '';
}

/**
 * A sound's format told by its bytes, never its name: one of
 * pg_image_editor_sound_types(), '' for anything else. Pure.
 *
 * @param string $bytes the file's first bytes
 * @return string
 */
function pg_image_editor_sound_format($bytes)
{
    $head = substr((string) $bytes, 0, 4096);

    if (strlen($head) < 12) {
        return '';
    }

    if (strncmp($head, 'ID3', 3) === 0) {
        return 'mp3';
    }

    // A frame sync: AAC's ADTS has the layer bits 00, MPEG audio 01-11.
    if ((ord($head[0]) === 0xff) && ((ord($head[1]) & 0xe0) === 0xe0)) {
        if ((ord($head[1]) & 0xf6) === 0xf0) {
            return 'aac';
        }

        return ((ord($head[1]) & 0x06) !== 0) ? 'mp3' : '';
    }

    if ((strncmp($head, 'RIFF', 4) === 0) && (substr($head, 8, 4) === 'WAVE')) {
        return 'wav';
    }

    if (strncmp($head, 'OggS', 4) === 0) {
        return (strpos(substr($head, 0, 128), 'OpusHead') !== false) ? 'opus' : 'ogg';
    }

    return (substr($head, 4, 4) === 'ftyp') ? 'm4a' : '';
}

/**
 * The format of a kind's file told by its first bytes. Pure.
 *
 * @return string '' when the bytes are not that kind's
 */
function pg_image_editor_upload_format($kind, $head)
{
    if ($kind === 'video') {
        return pg_image_editor_clip_format($head);
    }

    if ($kind === 'sound') {
        return pg_image_editor_sound_format($head);
    }

    if ($kind === 'design') {
        return pg_image_editor_design_format($head);
    }

    return ($kind === 'animation') ? pg_image_editor_animation_type($head) : '';
}

// The two files of an upload: its bytes so far and what it is.
function pg_image_editor_upload_paths($id)
{
    $base = pg_image_editor_upload_dir() . '/' . $id;

    return array($base . '.part', $base . '.json');
}

function pg_image_editor_upload_drop($id)
{
    if (pg_image_editor_upload_id_ok($id)) {
        foreach (pg_image_editor_upload_paths($id) as $path) {
            @unlink($path);
        }
    }
}

/**
 * A kept upload of this user, or the refusal that answers for it.
 *
 * @return array array(refusal|null, meta, path of its bytes, bytes received)
 */
function pg_image_editor_upload_load($id, $user)
{
    if (!pg_image_editor_upload_id_ok($id)) {
        return array(pg_image_editor_refusal(lang('Invalid request.')), null, '', 0);
    }

    list($part, $json) = pg_image_editor_upload_paths($id);
    @clearstatcache(true, $part);
    $there = is_file($part) && is_file($json);
    $meta = $there ? json_decode((string) @file_get_contents($json), true) : null;
    $state = pg_image_editor_upload_state($meta, (int) $user['id'], $there ? (int) @filemtime($part) : 0, time(), pg_image_editor_upload_ttl());

    if ($state === 'foreign') {
        return array(pg_image_editor_refusal(lang('Access denied'), 403), null, '', 0);
    }

    if ($state !== '') {
        if ($state === 'stale') {
            pg_image_editor_upload_drop($id);
        }

        return array(pg_image_editor_refusal(lang('This upload is no longer on the server. Pick the file again to start over.'), 410, 'upload_gone'), null, '', 0);
    }

    return array(null, $meta, $part, (int) @filesize($part));
}

// Uploads nothing was added to for a day go, so a broken one leaves
// nothing behind.
function pg_image_editor_upload_sweep()
{
    $now = time();

    foreach ((array) @glob(pg_image_editor_upload_dir() . '/*.json') as $json) {
        $id = basename((string) $json, '.json');
        list($part) = pg_image_editor_upload_paths($id);
        $touched = is_file($part) ? (int) @filemtime($part) : (int) @filemtime($json);

        if (($now - $touched) > pg_image_editor_upload_ttl()) {
            pg_image_editor_upload_drop($id);
        }
    }
}

/**
 * Action upload_start: a file to send in parts. Its size is checked against
 * the largest file (pg_image_editor_upload_limits()) and the disk's room;
 * where it lands is checked by the action that takes it.
 *
 *   { kind: video|sound|animation|design, size } -> { status, upload, part, received: 0, size }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_upload_start($request, $user)
{
    $kind = isset($request['kind']) ? (string) $request['kind'] : '';
    $size = (isset($request['size']) && is_int($request['size'])) ? $request['size'] : 0;
    $kinds = pg_image_editor_upload_kinds();
    $limits = pg_image_editor_upload_limits();

    if (!isset($kinds[$kind]) || ($size <= 0)) {
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    if (($limits['max'] > 0) && ($size > $limits['max'])) {
        return pg_image_editor_refusal(lang(array('string' => 'The file is larger than this server accepts ({var:1}).', 'vars' => convert_bytes_to_string($limits['max']))), 413);
    }

    $dir = pg_image_editor_upload_dir();

    if ((!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) || !pg_dir_writable($dir)) {
        return pg_image_editor_refusal(lang('Sorry, the file could not be saved.'));
    }

    pg_image_editor_upload_sweep();

    // The file lands in Files and may be copied once more as a version.
    $free = function_exists('disk_free_space') ? @disk_free_space($dir) : false;

    if (($free !== false) && ($free < (2 * $size) + (64 * 1024 * 1024))) {
        return pg_image_editor_refusal(lang('There is not enough room on the server for this file.'), 507);
    }

    $id = bin2hex(random_bytes(16));
    list($part, $json) = pg_image_editor_upload_paths($id);

    if ((@file_put_contents($part, '') === false) || (@file_put_contents($json, json_encode(array('user' => (int) $user['id'], 'kind' => $kind, 'size' => $size))) === false)) {
        pg_image_editor_upload_drop($id);

        return pg_image_editor_refusal(lang('Sorry, the file could not be saved.'));
    }

    return array(array('status' => 'success', 'upload' => $id, 'part' => $limits['part'], 'received' => 0, 'size' => $size), 200);
}

/**
 * Action upload_status: how many bytes of an upload the server holds, so a
 * broken upload goes on from there.
 *
 *   { upload } -> { status, upload, kind, received, size, part }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_upload_status($request, $user)
{
    $id = isset($request['upload']) ? $request['upload'] : '';
    list($refusal, $meta, , $received) = pg_image_editor_upload_load($id, $user);

    if ($refusal) {
        return $refusal;
    }

    $limits = pg_image_editor_upload_limits();

    return array(array('status' => 'success', 'upload' => $id, 'kind' => $meta['kind'], 'received' => $received, 'size' => $meta['size'], 'part' => $limits['part']), 200);
}

/**
 * Action upload_part: the next part's bytes after the request's line
 * (pg_image_editor_binary_body()). A part that starts elsewhere is refused
 * with the server's count (409), so a part sent twice is written once; the
 * first part tells the kind's format by its bytes.
 *
 *   { upload, offset } + bytes -> { status, received, size }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_upload_part($request, $user)
{
    $id = isset($request['upload']) ? $request['upload'] : '';
    $offset = (isset($request['offset']) && is_int($request['offset'])) ? $request['offset'] : -1;
    $bytes = isset($request['binary']) ? (string) $request['binary'] : '';
    list($refusal, $meta, $part) = pg_image_editor_upload_load($id, $user);

    if ($refusal) {
        return $refusal;
    }

    $limits = pg_image_editor_upload_limits();
    $handle = @fopen($part, 'ab');

    if (!$handle || !@flock($handle, LOCK_EX)) {
        if ($handle) {
            fclose($handle);
        }

        return pg_image_editor_refusal(lang('Sorry, the file could not be saved.'));
    }

    // Counted under the lock: a part sent again while the first try is
    // still being written waits, then finds it there.
    @clearstatcache(true, $part);
    $received = (int) @filesize($part);
    $check = pg_image_editor_upload_part_check($meta['size'], $received, $offset, strlen($bytes), $limits['part']);
    $written = false;

    if (($check === '') && ($received === 0) && (pg_image_editor_upload_format($meta['kind'], $bytes) === '')) {
        $check = 'format';
    }

    if ($check === '') {
        $written = (@fwrite($handle, $bytes) === strlen($bytes));
        @fflush($handle);
    }

    @clearstatcache(true, $part);
    $received = (int) @filesize($part);
    flock($handle, LOCK_UN);
    fclose($handle);

    if ($check === 'format') {
        pg_image_editor_upload_drop($id);

        $refusals = array(
            'sound'  => lang('Only MP3, AAC, M4A, WAV and Ogg sounds can be added.'),
            'video'  => lang('Only MP4 and WebM videos can be added.'),
            'design' => pg_image_editor_design_not_pptx(),
        );

        return pg_image_editor_refusal(isset($refusals[$meta['kind']]) ? $refusals[$meta['kind']] : lang('Invalid request.'));
    }

    if ($check !== '') {
        $out = pg_image_editor_refusal(lang('Invalid request.'), ($check === 'offset') ? 409 : 400, 'upload_' . $check);
        $out[0]['received'] = $received;

        return $out;
    }

    if (!$written) {
        // A short write leaves bytes no next part can follow.
        pg_image_editor_upload_drop($id);

        return pg_image_editor_refusal(lang('Sorry, the file could not be saved.'));
    }

    return array(array('status' => 'success', 'received' => $received, 'size' => $meta['size']), 200);
}

/**
 * The bytes an action places in Files: those after its request's line (one
 * request's bound), or a finished upload of the kind (its upload member).
 *
 * @return array array(refusal|null, the bytes or an upload's first 64 KB,
 *               size, upload id or '')
 */
function pg_image_editor_upload_take($request, $user, $kind)
{
    $id = isset($request['upload']) ? $request['upload'] : '';

    if ($id === '') {
        $bytes = isset($request['binary']) ? (string) $request['binary'] : '';
        $limit = pg_image_editor_animation_limit(pg_upload_limits());

        if (($limit > 0) && (strlen($bytes) > $limit)) {
            return array(pg_image_editor_refusal(lang(array('string' => 'The file is larger than this server accepts in one request ({var:1}).', 'vars' => convert_bytes_to_string($limit))), 413), '', 0, '');
        }

        return array(null, $bytes, strlen($bytes), '');
    }

    list($refusal, $meta, $part, $received) = pg_image_editor_upload_load($id, $user);

    if ($refusal) {
        return array($refusal, '', 0, '');
    }

    if (($meta['kind'] !== $kind) || ($received !== $meta['size'])) {
        return array(pg_image_editor_refusal(lang('The upload is not finished yet.'), 409, 'upload_open'), '', 0, '');
    }

    return array(null, (string) @file_get_contents($part, false, null, 0, 65536), $received, $id);
}

/**
 * Writes what pg_image_editor_upload_take() took at $path: an upload's file
 * is moved there, never read into memory.
 *
 * @return bool
 */
function pg_image_editor_upload_put($path, $bytes, $id)
{
    if ($id === '') {
        return pg_image_editor_put($path, $bytes);
    }

    list($part) = pg_image_editor_upload_paths($id);

    if (!@rename($part, $path) && (!@copy($part, $path) || !@unlink($part))) {
        @unlink($path);

        return false;
    }

    pg_image_editor_upload_drop($id);
    @clearstatcache(true, $path);

    return true;
}

/**
 * The folder of the file the editor names, for a video or sound from this
 * computer: a video project opened as its own canvas names its MP4 or WebM,
 * which is no picture, so it is taken as action animation takes it (an ERP
 * document refused); any other file passes the open's checks
 * (pg_image_editor_file()). The caller checks the folder's bin and edit
 * right.
 *
 * @return array array(refusal|null, folder id)
 */
function pg_image_editor_upload_folder($file_id, $user)
{
    $self = pg_image_editor_animation_file($file_id);

    if ($self && pg_image_editor_canvas_is_doc($self['doc'])) {
        if (pg_files_include_erp_document(array($file_id))) {
            return array(pg_image_editor_refusal(lang('ERP documents are read-only in the file manager.'), 403), 0);
        }

        return array(null, (int) $self['row']['folder']);
    }

    $file = pg_image_editor_file($file_id, $user);

    return $file['refusal'] ? array($file['refusal'], 0) : array(null, (int) $file['row']['folder']);
}

/**
 * Where a video or sound from this computer lands: beside the open file, or
 * in the folder of a canvas not saved yet, under the folder's edit right,
 * never in the Recycle Bin; a unique name with its format's extension.
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_upload_place($request, $user, $format, $stem_default, $bytes, $id)
{
    $file_id = isset($request['file_id']) ? (int) $request['file_id'] : 0;

    if ($file_id > 0) {
        list($refusal, $folder) = pg_image_editor_upload_folder($file_id, $user);

        if ($refusal) {
            return $refusal;
        }
    } else {
        $folder = isset($request['folder_id']) ? (int) $request['folder_id'] : 0;
    }

    if ($folder <= 0) {
        return pg_image_editor_refusal(lang('Invalid request.'));
    }

    if (!check_edit_access($folder) || pg_folder_binned($folder)) {
        return pg_image_editor_refusal(lang('Access denied'), 403);
    }

    pg_time_limit(120);

    $stem = pg_file_name_stem(trim(isset($request['name']) ? (string) $request['name'] : ''));
    $name = get_unique_name(array('name' => prepare_file_name((($stem !== '') ? $stem : $stem_default) . '.' . $format), 'type' => 'file'));

    if (pg_upload_name_blocked($name)) {
        return pg_image_editor_refusal(pg_upload_blocked_message($name));
    }

    if (!pg_image_editor_upload_put(FILE_DIRECTORY_PATH . '/' . $name, $bytes, $id)) {
        return pg_image_editor_refusal(lang('Sorry, the file could not be saved.'));
    }

    return pg_image_editor_record('new', $name, $folder, $format, null, $user);
}

/**
 * Action sound_upload: a sound from this computer into Files, as
 * video_upload puts a video there; its type is told by its bytes.
 *
 *   { file_id | folder_id, name?, upload? } + bytes
 *       -> { status, id, name, folder, url, size }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_sound_upload($request, $user)
{
    list($refusal, $head, , $id) = pg_image_editor_upload_take($request, $user, 'sound');

    if ($refusal) {
        return $refusal;
    }

    $format = pg_image_editor_sound_format($head);

    if ($format === '') {
        return pg_image_editor_refusal(lang('Only MP3, AAC, M4A, WAV and Ogg sounds can be added.'));
    }

    return pg_image_editor_upload_place($request, $user, $format, lang('Sound'), $head, $id);
}

/**
 * May the person save into a folder of Files at all? Staff edit every
 * folder; a user, the folders granted edit rights and below them. Only
 * whether to offer Save to Files from a channel (pg_image_editor_config());
 * the save itself asks check_edit_access() of the folder chosen.
 *
 * @param array         $user   validate_user()'s row, or null for whoever is signed in
 * @param callable|null $grants fn(int user id): how many folders the user was
 *                              granted edit rights to; null reads aclfolder
 * @return bool
 */
function pg_image_editor_files_edit($user = null, $grants = null)
{
    if ($user === null) {
        if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN) {
            return false;
        }

        $user = array('id' => USER_ID, 'role' => USER_ROLE);
    }

    if ((int) ($user['role'] ?? 3) < 3) {
        return true;
    }

    if ($grants === null) {
        $grants = function ($id) {
            return (int) db_value("SELECT COUNT(*) FROM aclfolder WHERE aclfolder_user = '" . (int) $id . "' AND aclfolder_rights = '2'");
        };
    }

    return (int) $grants((int) ($user['id'] ?? 0)) > 0;
}

/**
 * The folders Save to Files offers, in the tree's order with their depth:
 * those the person may edit, never inside a closed branch (the bin,
 * archived folders, the Workspace's own). Depth counts the listed folders
 * above it, so the indented list reads as a tree. Pure.
 *
 * @param array    $folders  folder id => array(parent, name, order)
 * @param callable $editable fn(int folder id): bool
 * @param int[]    $closed   folders whose branch is left out
 * @return array[] id, name, depth
 */
function pg_image_editor_folder_choices($folders, $editable, $closed)
{
    $children = array();

    foreach ((array) $folders as $id => $folder) {
        $children[(int) ($folder['parent'] ?? 0)][] = (int) $id;
    }

    $sort = function ($a, $b) use ($folders) {
        $order = (int) ($folders[$a]['order'] ?? 0) - (int) ($folders[$b]['order'] ?? 0);

        return ($order !== 0) ? $order : pg_geo_label_compare($folders[$a]['name'] ?? '', $folders[$b]['name'] ?? '', true);
    };
    $closed = array_flip(array_map('intval', (array) $closed));
    $out = array();
    $seen = array();

    $walk = function ($parent, $depth) use (&$walk, &$out, &$seen, $children, $folders, $editable, $closed, $sort) {
        $ids = $children[$parent] ?? array();
        usort($ids, $sort);

        foreach ($ids as $id) {
            if (isset($seen[$id]) || isset($closed[$id])) {
                continue;
            }

            $seen[$id] = true;
            $shown = $editable($id);

            if ($shown) {
                $out[] = array('id' => $id, 'name' => (string) ($folders[$id]['name'] ?? ''), 'depth' => $depth);
            }

            $walk($id, $shown ? $depth + 1 : $depth);
        }
    };

    $walk(0, 0);

    return $out;
}

/**
 * Action folders: where Save to Files may put a canvas from a channel.
 * Someone who may edit no folder is refused (403), as the save would be.
 *
 *   { token, action: 'folders' } -> { status, folders: [{id, name, depth}] }
 *
 * @param array         $request
 * @param array         $user
 * @param callable|null $grants as for pg_image_editor_files_edit()
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_folders($request, $user, $grants = null)
{
    if (!pg_image_editor_files_edit($user, $grants)) {
        return pg_image_editor_refusal(lang('Access denied'), 403);
    }

    $folders = array();
    $closed = array();

    foreach ((array) db_items("SELECT folder_id, folder_parent, folder_name, folder_order, folder_archived FROM folder") as $row) {
        $folders[(int) $row['folder_id']] = array('parent' => (int) $row['folder_parent'], 'name' => (string) $row['folder_name'], 'order' => (int) $row['folder_order']);

        if ((int) $row['folder_archived'] === 1) {
            $closed[] = (int) $row['folder_id'];
        }
    }

    if (function_exists('pg_recycle_bin_folder_id')) {
        $closed[] = (int) pg_recycle_bin_folder_id();
    }

    $closed[] = (int) pg_workspace_folder_id();

    return array(array('status' => 'success', 'folders' => pg_image_editor_folder_choices($folders, function ($id) {
        return check_edit_access($id) && !pg_folder_binned($id);
    }, $closed)), 200);
}

// -- Site colours (pg_image_editor_colors.js) --

/**
 * The site colours row of the shared swatches: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_colors()
{
    return array(
        'siteColors' => lang('Site colours'),
    );
}

/**
 * The site's colours for the row before the shared swatches: the palette
 * colours of its visual designs, then their colour variables, newest edited
 * design first. Empty on a site whose designs set neither.
 *
 *   { token, action: 'site_colors' } -> { status, colors: [{ color, name }, ...] }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_site_colors($request, $user)
{
    $designs = array();

    if (pg_design_look_ready()) {
        $framework = function_exists('pg_style_framework_ready') && pg_style_framework_ready();
        $rows = db_items("SELECT style_id, style_look, style_palette" . ($framework ? ', style_framework' : '')
            . " FROM style WHERE style_type = 'system' ORDER BY style_timestamp DESC, style_id DESC LIMIT 50");

        foreach (is_array($rows) ? $rows : array() as $row) {
            // Only a Bootstrap design wears a palette and variables.
            if ($framework) {
                $fw = pg_design_framework(isset($row['style_framework']) ? $row['style_framework'] : '');

                if (empty($fw['bootstrap'])) {
                    continue;
                }
            }

            $design = array('palette' => array(), 'variables' => array());
            $palette = pg_design_palette_key($row['style_palette']);

            // No palette is plain Bootstrap: not a colour the site chose.
            if ($palette !== '') {
                $design['palette'] = pg_image_editor_site_palette_colors(pg_image_editor_site_palette_name($palette), pg_design_palette_colors($palette));
            }

            $stored = pg_design_variables_stored((int) $row['style_id']);

            if ($stored !== null) {
                $design['variables'] = pg_image_editor_site_variable_colors($stored, pg_design_variables_defaults($row['style_look'], $palette));
            }

            $designs[] = $design;
        }
    }

    return array(array('status' => 'success', 'colors' => pg_image_editor_site_colors_list($designs)), 200);
}

/**
 * A palette choice's name: a built-in palette's, a palette file's, or ''
 * when its file has gone.
 *
 * @return string
 */
function pg_image_editor_site_palette_name($palette)
{
    $fid = pg_design_theme_file_id($palette);

    if ($fid > 0) {
        $files = pg_design_theme_files('palette');

        return isset($files[$fid]) ? (string) $files[$fid]['name'] : '';
    }

    $all = pg_design_palettes();

    return isset($all[$palette]) ? (string) $all[$palette]['name'] : '';
}

/**
 * A palette's two colours as swatches, each named after the palette.
 *
 * @param string $name   the palette's name
 * @param array  $colors array('primary' => hex, 'secondary' => hex)
 * @return array of array(color, name)
 */
function pg_image_editor_site_palette_colors($name, $colors)
{
    $out = array();

    foreach (array('primary' => '{var:1}: primary colour', 'secondary' => '{var:1}: secondary colour') as $role => $label) {
        if (isset($colors[$role])) {
            $out[] = array('color' => strtolower((string) $colors[$role]), 'name' => lang(array('string' => $label, 'vars' => array((string) $name))));
        }
    }

    return $out;
}

/**
 * A design's colour variables in their light form: the built-in ones named
 * by their label, own when they differ from the design's default, then the
 * designer's own colours, always own.
 *
 * @param array $model    a stored variables model (pg_design_variables_stored())
 * @param array $defaults the design's defaults (pg_design_variables_defaults())
 * @return array of array(color, name, own)
 */
function pg_image_editor_site_variable_colors($model, $defaults)
{
    $model = pg_design_variables_normalize($model, $defaults);
    $out = array();

    foreach (pg_design_variable_list() as $key => $def) {
        if ($def['kind'] !== 'color') {
            continue;
        }

        $light = $model['values'][$key]['light'];
        $base = isset($defaults['values'][$key]['light']) ? strtolower((string) $defaults['values'][$key]['light']) : '';
        $out[] = array('color' => strtolower($light), 'name' => (string) $def['label'], 'own' => (strtolower($light) !== $base));
    }

    foreach ($model['custom'] as $custom) {
        if ($custom['kind'] === 'color') {
            $out[] = array('color' => strtolower($custom['light']), 'name' => (string) $custom['name'], 'own' => true);
        }
    }

    return $out;
}

/**
 * The row's swatches from every design: the palettes' colours first, then
 * the variables a designer set, then the untouched ones; each colour once
 * (#rgb written out), anything but a hex colour dropped, twelve at most.
 *
 * @param array $designs list of array('palette' => rows, 'variables' => rows)
 * @param int   $max
 * @return array of array(color, name)
 */
function pg_image_editor_site_colors_list($designs, $max = 12)
{
    $groups = array(array(), array(), array());

    foreach (is_array($designs) ? $designs : array() as $design) {
        foreach (isset($design['palette']) ? (array) $design['palette'] : array() as $row) {
            $groups[0][] = $row;
        }

        foreach (isset($design['variables']) ? (array) $design['variables'] : array() as $row) {
            $groups[empty($row['own']) ? 2 : 1][] = $row;
        }
    }

    $out = array();
    $seen = array();

    foreach ($groups as $rows) {
        foreach ($rows as $row) {
            $hex = strtolower(trim(isset($row['color']) ? (string) $row['color'] : ''));

            if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $hex, $m)) {
                $hex = '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
            }

            if (!preg_match('/^#[0-9a-f]{6}$/', $hex) || isset($seen[$hex])) {
                continue;
            }

            if (count($out) >= $max) {
                return $out;
            }

            $seen[$hex] = true;
            $name = isset($row['name']) ? trim((string) $row['name']) : '';
            $out[] = array('color' => $hex, 'name' => ($name !== '') ? mb_substr($name, 0, 60) : $hex);
        }
    }

    return $out;
}

// -- Text styles and font pairs (pg_image_editor_textstyles.js) --

/**
 * The Text panel's three styles and its font pairs: labels, and the words a
 * pair writes on the board (keys named in assets/canvas/font-pairs.json).
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_textstyles()
{
    return array(
        'textAddHeading'    => lang('Add a heading'),
        'textAddSubheading' => lang('Add a subheading'),
        'textAddBody'       => lang('Add body text'),
        'fontPairs'         => lang('Font pairs'),
        'fontPairsError'    => lang('The font pairs could not be loaded.'),
        'showAll'           => lang('Show all ({var:1})'),
        'showLess'          => lang('Show less'),
        'fontPairClassicHead' => lang('Grand opening'),
        'fontPairClassicLine' => lang('Join us this Saturday at ten'),
        'fontPairModernHead' => lang('New collection'),
        'fontPairModernLine' => lang('Designed for every day'),
        'fontPairBoldHead' => lang('Big summer sale'),
        'fontPairBoldLine' => lang('Up to half off, this week only'),
        'fontPairElegantHead' => lang('Save the date'),
        'fontPairElegantLine' => lang('We are getting married'),
        'fontPairFriendlyHead' => lang('Hello there'),
        'fontPairFriendlyLine' => lang('Fresh coffee every morning'),
        'fontPairEditorialHead' => lang('The weekly letter'),
        'fontPairEditorialLine' => lang('Stories worth your time'),
        'fontPairStrongHead' => lang('Workshop'),
        'fontPairStrongLine' => lang('Learn, make and share in one day'),
        'fontPairStoryHead' => lang('Our story'),
        'fontPairStoryLine' => lang('Made by hand since 1998'),
        'fontPairLaunchHead' => lang('Launch day'),
        'fontPairLaunchLine' => lang('Version two is here'),
        'fontPairMenuHead' => lang('Weekend menu'),
        'fontPairMenuLine' => lang('Seasonal dishes, made fresh'),
        'fontPairPosterHead' => lang('Live music'),
        'fontPairPosterLine' => lang('Friday night, doors open at eight'),
        'fontPairThanksHead' => lang('Thank you'),
        'fontPairThanksLine' => lang('For being part of our day'),
    );
}

/**
 * The font pairs file of the Text panel; the address carries the file's time
 * so a changed file is fetched again.
 *
 * @return string address
 */
function pg_image_editor_font_pairs_url()
{
    return OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/canvas/font-pairs.json?v=' . (int) @filemtime(PG_FUNCTIONS_DIR . '/assets/canvas/font-pairs.json');
}

// -- Element sets (pg_image_editor_elements.js) --

/**
 * The Sticker tool's element sets: the section, its chips, the colour and
 * width of a placed element, and each element's name (keys named in
 * assets/canvas/elements.json).
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_elements()
{
    return array(
        'elements'               => lang('Elements'),
        'elementsError'          => lang('The elements could not be loaded.'),
        'elementColor'           => lang('Color'),
        'elementWidth'           => lang('Width'),
        'elementSet_lines'       => (lang(array('string' => 'Lines (drawn)', 'if_known' => true)) ?? lang('Lines')),
        'elementSet_badges'      => lang('Badges'),
        'elementSet_ribbons'     => lang('Ribbons'),
        'elementSet_blobs'       => lang('Blobs'),
        'elementSet_arrows'      => lang('Arrows'),
        'elementSet_speech'      => lang('Speech'),
        'elementSet_ornaments'   => lang('Ornaments'),
        'elementLineStraight' => lang('Straight line'),
        'elementLineDashed' => lang('Dashed line'),
        'elementLineDotted' => lang('Dotted line'),
        'elementLineWave' => lang('Wavy line'),
        'elementLineZigzag' => lang('Zigzag line'),
        'elementLineDouble' => lang('Double line'),
        'elementBadgeCircle' => lang('Circle badge'),
        'elementBadgeSeal' => lang('Seal'),
        'elementBadgeBurst' => lang('Starburst'),
        'elementBadgeShield' => lang('Shield'),
        'elementBadgeHexagon' => lang('Hexagon badge'),
        'elementBadgeRosette' => lang('Rosette'),
        'elementRibbonBanner' => lang('Banner'),
        'elementRibbonFolded' => lang('Folded ribbon'),
        'elementRibbonCorner' => lang('Corner ribbon'),
        'elementRibbonTag' => lang('Tag ribbon'),
        'elementRibbonBookmark' => lang('Bookmark'),
        'elementBlob1' => lang('Blob 1'),
        'elementBlob2' => lang('Blob 2'),
        'elementBlob3' => lang('Blob 3'),
        'elementBlob4' => lang('Blob 4'),
        'elementBlob5' => lang('Blob 5'),
        'elementBlob6' => lang('Blob 6'),
        'elementArrowStraight' => lang('Straight arrow'),
        'elementArrowDouble' => lang('Double arrow'),
        'elementArrowCurved' => lang('Curved arrow'),
        'elementArrowBent' => lang('Bent arrow'),
        'elementArrowLoop' => lang('Looped arrow'),
        'elementArrowSquiggle' => lang('Squiggly arrow'),
        'elementSpeechRound' => lang('Rounded speech bubble'),
        'elementSpeechOval' => lang('Oval speech bubble'),
        'elementSpeechThought' => lang('Thought bubble'),
        'elementSpeechShout' => lang('Shout bubble'),
        'elementSpeechSquare' => lang('Square speech bubble'),
        'elementOrnamentCorner' => lang('Corner ornament'),
        'elementOrnamentDivider' => lang('Diamond divider'),
        'elementOrnamentFlourish' => lang('Flourish'),
        'elementOrnamentBracket' => lang('Curly bracket'),
        'elementOrnamentSparkle' => lang('Sparkle'),
        'elementOrnamentAsterisk' => lang('Eight-pointed star'),
    );
}

/**
 * The element sets file of the Sticker tool; the address carries the file's
 * time so a changed file is fetched again.
 *
 * @return string address
 */
function pg_image_editor_elements_url()
{
    return OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/canvas/elements.json?v=' . (int) @filemtime(PG_FUNCTIONS_DIR . '/assets/canvas/elements.json');
}

// -- Tabler Icons (pg_image_editor_tabler.js) --

/**
 * The Sticker tool's second icon set: the set switch and the stroke width
 * of a placed icon.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_tabler()
{
    return array(
        'tablerSet'       => lang('Icon set'),
        'tablerSetBi'     => lang('Bootstrap'),
        'tablerSetTabler' => lang('Tabler'),
        'tablerWidth'     => lang('Stroke width'),
    );
}

/**
 * The Tabler Icons file of the Sticker tool (name => path); the address
 * carries the file's time so a new release is fetched again.
 *
 * @return string address
 */
function pg_image_editor_tabler_url()
{
    return OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/canvas/tabler-icons/icons.json?v=' . (int) @filemtime(PG_FUNCTIONS_DIR . '/assets/canvas/tabler-icons/icons.json');
}

// -- Start from a design (pg_image_editor_starts.js) --

/**
 * The New image dialog's "Start from a design": the row, its purpose chips,
 * the "Your picture" box, each design's name and the words its texts write
 * on the board (keys named in assets/canvas/designs.json and the files of
 * assets/canvas/designs/).
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_starts()
{
    return array(
        'startRow'                => lang('Start from a design'),
        'startBlank'              => lang('Blank'),
        'startLoading'            => lang('Loading designs…'),
        'startError'              => lang('The designs could not be loaded.'),
        'startNone'               => lang('No design for this purpose yet.'),
        'startPurpose_all'        => lang('All'),
        'startPurpose_post'       => lang('Post'),
        'startPurpose_story'      => lang('Story'),
        'startPurpose_banner'     => lang('Banner'),
        'startPurpose_announcement' => lang('Announcement'),
        'startPurpose_sale'       => lang('Sale'),
        'startPurpose_event'      => lang('Event'),
        'startPurpose_quote'      => lang('Quote'),
        'startPurpose_invitation' => lang('Invitation'),
        'startPicture'            => lang('Your picture'),
        'startPictureChoose'      => lang('Choose a picture'),
        'startPictureNote'        => lang('A picture from Files fills the box, cut to its shape.'),
        'startPictureHint'        => lang('Pick a picture for the box "Your picture".'),
        'startPictureError'       => lang('The picture could not be placed in the box.'),
        'startDesignSale'         => lang('Weekend sale'),
        'startDesignEvent'        => lang('Music night'),
        'startDesignQuote'        => lang('Quote card'),
        'startDesignStory'        => lang('New arrivals story'),
        'startDesignBanner'       => lang('Shop banner'),
        'startDesignInvite'       => lang('Garden party invitation'),
        'startDesignPostCoffee'   => lang('Coffee of the week'),
        'startDesignPostTips'     => lang('Three tips'),
        'startDesignPostTeam'     => lang('Meet the team'),
        'startDesignStoryDay'     => lang('Behind the scenes'),
        'startDesignStoryOffer'   => lang('Today\'s offer'),
        'startDesignStoryTips'    => lang('Quick tips story'),
        'startDesignBannerSale'   => lang('Season sale banner'),
        'startDesignBannerNews'   => lang('Newsletter banner'),
        'startDesignBannerSpring' => lang('New collection banner'),
        'startDesignAnnounceOpen' => lang('We are open'),
        'startDesignAnnounceHours' => lang('New opening hours'),
        'startDesignAnnounceNews' => lang('Big news'),
        'startDesignSaleFlash'    => lang('Flash sale story'),
        'startDesignSaleDrop'     => lang('Price drop'),
        'startDesignSaleCoupon'   => lang('Coupon card'),
        'startDesignEventWorkshop' => lang('Workshop'),
        'startDesignEventWebinar' => lang('Webinar banner'),
        'startDesignEventOpenDay' => lang('Open day'),
        'startDesignQuoteSquare'  => lang('Quote square'),
        'startDesignQuotePicture' => lang('Quote with a picture'),
        'startDesignQuoteStory'   => lang('Quote story'),
        'startDesignInviteBirthday' => lang('Birthday invitation'),
        'startDesignInviteDate'   => lang('Save the date'),
        'startDesignInviteOpening' => lang('Opening invitation'),
        'startSaleHead'           => lang('Big sale'),
        'startSaleOff'            => lang('Up to half off'),
        'startSaleWhen'           => lang('This weekend only'),
        'startSaleShop'           => lang('Shop now'),
        'startEventHead'          => lang('Live music night'),
        'startEventWhen'          => lang('Friday at eight'),
        'startEventNote'          => lang('Doors open at seven, free entry'),
        'startEventBook'          => lang('Book your seat'),
        'startQuoteLine1'         => lang('Small steps every day'),
        'startQuoteLine2'         => lang('lead to big changes.'),
        'startQuoteAuthor'        => lang('Your name'),
        'startStoryHead'          => lang('New arrivals'),
        'startStoryLine'          => lang('Fresh picks for the season'),
        'startStorySwipe'         => lang('Swipe up'),
        'startBannerHead'         => lang('Welcome to our shop'),
        'startBannerLine'         => lang('Quality products, friendly service'),
        'startBannerVisit'        => lang('Visit us'),
        'startInviteHead'         => lang('You are invited'),
        'startInviteWhat'         => lang('To our garden party'),
        'startInviteWhen'         => lang('Saturday afternoon at four'),
        'startInviteReply'        => lang('Please reply by the end of May'),
        'startPostCoffeeHead'     => lang('Fresh from the roaster'),
        'startPostCoffeeLine'     => lang('Smooth, nutty and ready for your morning'),
        'startPostCoffeeTry'      => lang('Try it today'),
        'startPostTipsHead'       => lang('Three quick tips'),
        'startPostTipsOne'        => lang('Plan your week on Sunday'),
        'startPostTipsTwo'        => lang('Drink water before coffee'),
        'startPostTipsThree'      => lang('Take a short walk after lunch'),
        'startPostTeamSmall'      => lang('Meet the team'),
        'startPostTeamHead'       => lang('Our new colleague'),
        'startPostTeamLine'       => lang('Glad to have you with us'),
        'startPostTeamName'       => lang('Name and role'),
        'startStoryDaySmall'      => lang('Behind the scenes'),
        'startStoryDayHead'       => lang('A day at our studio'),
        'startStoryDayLine'       => lang('See how your order is made'),
        'startStoryOfferSmall'    => lang('Today only'),
        'startStoryOfferHead'     => lang('Buy one, get one free'),
        'startStoryOfferLine'     => lang('Show this story at the till'),
        'startStoryOfferOrder'    => lang('Order now'),
        'startStoryTipsHead'      => lang('Did you know?'),
        'startStoryTipsLine'      => lang('Three things our customers love'),
        'startStoryTipsOne'       => lang('Free delivery on every order'),
        'startStoryTipsTwo'       => lang('Easy returns'),
        'startStoryTipsThree'     => lang('Friendly help every day'),
        'startStoryTipsMore'      => lang('Swipe up to learn more'),
        'startBannerSaleSmall'    => lang('End of season'),
        'startBannerSaleHead'     => lang('Final reductions'),
        'startBannerSaleLine'     => lang('On every item in store and online'),
        'startShopSale'           => lang('Shop the sale'),
        'startBannerNewsHead'     => lang('Join our newsletter'),
        'startBannerNewsLine'     => lang('News, offers and ideas once a month'),
        'startSignUp'             => lang('Sign up'),
        'startBannerSpringSmall'  => lang('New collection'),
        'startBannerSpringHead'   => lang('Made for spring'),
        'startBannerSpringLine'   => lang('Light colours, soft fabrics'),
        'startAnnounceSmall'      => lang('Announcement'),
        'startAnnounceOpenHead'   => lang('We are open'),
        'startAnnounceOpenLine'   => lang('Come and say hello from Monday'),
        'startAnnounceOpenWhere'  => lang('Your address here'),
        'startAnnounceHoursHead'  => lang('New opening hours'),
        'startAnnounceHoursLine'  => lang('From the first of the month'),
        'startHoursWeek'          => lang('Monday to Friday'),
        'startHoursWeekTime'      => lang('9:00 – 19:00'),
        'startHoursSat'           => lang('Saturday'),
        'startHoursSatTime'       => lang('10:00 – 16:00'),
        'startHoursSun'           => lang('Sunday'),
        'startHoursSunTime'       => lang('Closed'),
        'startHoursBye'           => lang('See you soon'),
        'startAnnounceNewsHead'   => lang('Big news'),
        'startAnnounceNewsLine'   => lang('We are moving to a bigger place'),
        'startAnnounceNewsSoon'   => lang('More details coming soon'),
        'startSaleFlashHead'      => lang('Flash sale'),
        'startSaleFlashWhen'      => lang('48 hours only'),
        'startSaleFlashBig'       => lang('Big savings'),
        'startSaleDropHead'       => lang('Price drop'),
        'startSaleDropLine'       => lang('New prices on our best sellers'),
        'startSaleDropWhen'       => lang('Until the end of the month'),
        'startSaleDropNow'        => lang('Now'),
        'startSaleCouponSmall'    => lang('Your coupon'),
        'startSaleCouponHead'     => lang('A gift for your next order'),
        'startSaleCouponLine'     => lang('Use the code at checkout'),
        'startSaleCouponCode'     => lang('Your code'),
        'startEventShopSmall'     => lang('Free workshop'),
        'startEventShopHead'      => lang('Learn to bake bread'),
        'startEventShopWhen'      => lang('Saturday, ten in the morning'),
        'startEventShopNote'      => lang('Places are limited'),
        'startEventWebSmall'      => lang('Online webinar'),
        'startEventWebHead'       => lang('Grow your small business'),
        'startEventWebWhen'       => lang('Thursday at six, online and free'),
        'startEventWebBook'       => lang('Save your place'),
        'startEventDayHead'       => lang('Open day'),
        'startEventDayLine'       => lang('Come and visit us'),
        'startEventDayWhen'       => lang('Sunday from noon'),
        'startEventDayNote'       => lang('Snacks and music for all'),
        'startQuoteSqLine1'       => lang('Do what you love,'),
        'startQuoteSqLine2'       => lang('love what you do.'),
        'startQuotePicLine1'      => lang('The best things in life'),
        'startQuotePicLine2'      => lang('are the simple ones.'),
        'startQuoteStorySmall'    => lang('Thought of the day'),
        'startQuoteStoryLine1'    => lang('Every day is'),
        'startQuoteStoryLine2'    => lang('a fresh start.'),
        'startInviteBdSmall'      => lang('Join us for'),
        'startInviteBdHead'       => lang('A birthday party'),
        'startInviteBdWhen'       => lang('Saturday at three in the afternoon'),
        'startInviteBdWhere'      => lang('At our home'),
        'startInviteBdReply'      => lang('Please reply'),
        'startInviteDateHead'     => lang('Save the date'),
        'startInviteDateWhat'     => lang('Our wedding'),
        'startInviteDateWhen'     => lang('The twelfth of June'),
        'startInviteDateNote'     => lang('Invitation to follow'),
        'startInviteOpenSmall'    => lang('You are invited to'),
        'startInviteOpenHead'     => lang('Our grand opening'),
        'startInviteOpenWhen'     => lang('Friday evening at seven'),
        'startInviteOpenNote'     => lang('Drinks and music'),
    ) + pg_image_editor_strings_starts_modern() + pg_image_editor_strings_starts_more();
}

/**
 * The words of the designs drawn with the canvas's modern looks (grainy
 * gradients, bento boards, duotone, big type, curved text, glass, colour
 * blobs): their names and their texts.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_starts_modern()
{
    return array(
        'startDesignGrainPoster' => lang('Grainy gradient poster'),
        'startDesignBento'       => lang('Bento product board'),
        'startDesignDuoQuote'    => lang('Duotone quote'),
        'startDesignBigType'     => lang('Big type announcement'),
        'startDesignBadge'       => lang('Curved sale badge'),
        'startDesignGlass'       => lang('Glass card over a photo'),
        'startDesignBlobs'       => lang('Colour blobs story'),
        'startGrainPosterSmall'  => lang('Every Friday'),
        'startGrainPosterHead1'  => lang('Summer'),
        'startGrainPosterHead2'  => lang('sessions'),
        'startGrainPosterLine'   => lang('Live music from eight until late'),
        'startBentoSmall'        => lang('New in'),
        'startBentoHead1'        => lang('The everyday'),
        'startBentoHead2'        => lang('bag'),
        'startBentoLine'         => lang('Soft leather, made to last'),
        'startBentoPrice'        => lang('See the colours'),
        'startDuoQuoteLine1'     => lang('Keep going,'),
        'startDuoQuoteLine2'     => lang('you are closer than you think.'),
        'startBigTypeHead1'      => lang('Something'),
        'startBigTypeHead2'      => lang('new is'),
        'startBigTypeHead3'      => lang('coming'),
        'startBigTypeLine'       => lang('A new look, a new place, the same team'),
        'startBigTypeWhen'       => lang('From the first of June'),
        'startBadgeArc'          => lang('Limited time only'),
        'startBadgeBig'          => lang('30%'),
        'startBadgeOff'          => lang('off everything'),
        'startGlassSmall'        => lang('Join us for a'),
        'startGlassHead'         => lang('Photo walk'),
        'startGlassWhen'         => lang('Sunday, nine in the morning'),
        'startGlassWhere'        => lang('We meet at the park gate'),
        'startBlobsSmall'        => lang('New this week'),
        'startBlobsHead1'        => lang('Hello,'),
        'startBlobsHead2'        => lang('weekend'),
        'startBlobsLine'         => lang('Slow mornings and fresh ideas'),
    );
}

/**
 * The words of the designs drawn with the canvas's layout, device, text
 * and motion looks (a device mockup, a collage, a highlighted headline, an
 * echo title, a price tag, a paper invitation, a title appearing word by
 * word): their names and their texts.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_starts_more()
{
    return array(
        'startDesignAppLaunch'   => lang('App launch on a phone'),
        'startDesignMoodBoard'   => lang('Collage mood board'),
        'startDesignHighlight'   => lang('Highlighted headline'),
        'startDesignEchoCover'   => lang('Echo title cover'),
        'startDesignPriceTag'    => lang('Price tag sale'),
        'startDesignPaperInvite' => lang('Invitation on paper'),
        'startDesignWordByWord'  => lang('Word by word story'),
        'startLaunchSmall'       => lang('Now on your phone'),
        'startLaunchHead1'       => lang('Our app'),
        'startLaunchHead2'       => lang('is here'),
        'startLaunchLine'        => lang('Order, track and pay in a few taps'),
        'startLaunchButton'      => lang('Download now'),
        'startLaunchNote'        => lang('Free on iPhone and Android'),
        'startMoodSmall'         => lang('Mood board'),
        'startMoodHead'          => lang('Autumn notes'),
        'startMoodLine'          => lang('Warm tones, soft light, slow days'),
        'startMarkSmall'         => lang('Tip of the week'),
        'startMarkHead1'         => lang('Small steps,'),
        'startMarkHead2'         => lang('big changes'),
        'startMarkHead3'         => lang('every day.'),
        'startMarkLine'          => lang('Start with ten minutes a day'),
        'startEchoSmall'         => lang('The podcast'),
        'startEchoHead'          => lang('Season two'),
        'startEchoLine'          => lang('New episodes every Monday'),
        'startTagSmall'          => lang('Big sale'),
        'startTagBig'            => lang('-40%'),
        'startTagOff'            => lang('on the whole store'),
        'startTagWhen'           => lang('This weekend only'),
        'startPaperSmall'        => lang('You are invited to'),
        'startPaperHead1'        => lang('Our garden'),
        'startPaperHead2'        => lang('party'),
        'startPaperWhen'         => lang('Saturday, the twelfth of July'),
        'startPaperTime'         => lang('Four in the afternoon'),
        'startPaperReply'        => lang('Kindly reply by the first of July'),
        'startWordsSmall'        => lang('Our year in review'),
        'startWordsHead1'        => lang('Three things'),
        'startWordsHead2'        => lang('we learned'),
        'startWordsLine'         => lang('What worked, what did not, what comes next'),
    );
}

/**
 * Where "Start from a design" reads its designs: the index, and the folder
 * of the design files (each <id>.json); the addresses carry the index's time
 * so changed files are fetched again.
 *
 * @return array index, base and v
 */
function pg_image_editor_starts_urls()
{
    $dir = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/canvas/';
    $v = (int) @filemtime(PG_FUNCTIONS_DIR . '/assets/canvas/designs.json');

    return array('index' => $dir . 'designs.json?v=' . $v, 'base' => $dir . 'designs/', 'v' => $v);
}

// -- Resize to other sizes (pg_image_editor_resize.js) --

/**
 * The Canvas tool's "Resize to other sizes": the button, its list of sizes,
 * the line saying what was made and the texts that came out too small.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_resize()
{
    return array(
        'resizeOpen'     => lang('Resize to other sizes'),
        'resizeCustom'   => lang('Custom size'),
        'resizeNote'     => lang('Each size is saved as a new canvas in Files, its layers placed and scaled to fit it.'),
        'resizeMake'     => lang('Make {n} sizes'),
        'resizeMakeOne'  => lang('Make 1 size'),
        'resizeEmpty'    => lang('Tick at least one size.'),
        'resizeMaking'   => lang('Making {done} of {n} sizes…'),
        'resizeMade'     => lang('{n} sizes made in Files.'),
        'resizeMadeOne'  => lang('1 size made in Files.'),
        'resizeStopped'  => lang('{done} of {n} sizes were made.'),
        'resizeSmall'    => lang('Text smaller than {floor} px: {list}'),
        'resizeShow'     => lang('Show'),
        'resizeNoFiles'  => lang('Save this canvas in Files to make other sizes.'),
    );
}

// -- Looks (pg_image_editor_looks.js) --

/**
 * The Looks part of the Canvas tool's panel: its name, Shuffle, the
 * fixed looks' names and what an applied look says of locked layers.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_looks()
{
    return array(
        'looks'       => lang('Looks'),
        'lookShuffle' => lang('Shuffle'),
        'lookSunset'  => lang('Sunset'),
        'lookOcean'   => lang('Ocean'),
        'lookForest'  => lang('Forest'),
        'lookNight'   => lang('Night'),
        'lookPastel'  => lang('Pastel'),
        'lookMono'    => lang('Monochrome'),
        // After a look is applied, here and by the assistant.
        'lookLeftOne' => lang('1 locked layer kept its colours and font.'),
        'lookLeft'    => lang(array('string' => '{var:1} locked layers kept their colours and fonts.', 'vars' => '{n}')),
    );
}

// -- Photo frames (pg_image_editor_frames.js) --

/**
 * The photo frames: the Picture frames chip among the elements, the shapes' names,
 * an empty frame's words, a frame's panel and the photo's moving inside it.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_frames()
{
    return pg_image_editor_strings_layouts() + pg_image_editor_strings_devices() + array(
        // The panel's title over a selected frame.
        'layer_frame'       => lang('Picture frame'),
        'elementSet_frames' => lang('Picture frames'),
        'frameCircle'       => lang('Circle'),
        'frameRounded'      => lang('Rounded square'),
        'frameArch'         => lang('Arch'),
        'frameBlob'         => lang('Blob'),
        'framePicture'      => lang('Your picture'),
        'frameNote'         => lang('Drop a picture on the frame, or choose one from Files.'),
        'frameChoose'       => lang('Choose a picture'),
        'frameReplace'      => lang('Replace picture'),
        'frameMove'         => lang('Move the photo'),
        'frameMoving'       => lang('Drag to move the photo inside its frame. Press Escape or outside the frame to finish.'),
        'frameDone'         => lang('Done'),
        'frameZoom'         => lang('Zoom'),
        'frameRemove'       => lang('Remove picture'),
        'frameError'        => lang('The picture could not be put in the frame.'),
        'frameFor'          => lang('Pick a picture to fill the frame.'),
        // Asked before a save or an export that would show an empty frame.
        'framesEmptyOne'     => lang('One picture frame is still empty'),
        'framesEmptyMany'    => lang('{n} picture frames are still empty'),
        'framesEmptyNote'    => lang('An empty frame comes out as a grey shape with the words “{words}”.'),
        'framesEmptyWhere'   => lang('On: {list}'),
        'framesEmptyMore'    => lang('and {n} more'),
        'framesEmptyShow'    => lang('Go to the first one'),
        'framesEmptyShowOne' => lang('Go to the frame'),
        'framesEmptyDrop'    => lang('Take the empty ones out'),
        'framesEmptyDropOne' => lang('Take it out'),
        'framesEmptyKeep'    => lang('Go on as it is'),
    );
}

// -- Layout grids (pg_image_editor_frames.js, the Layouts chip) --

/**
 * The layout grids of the frames part: the Layouts chip among the elements,
 * a grid tile's name, and a laid group's Layout part.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_layouts()
{
    return array(
        'elementSet_layouts' => lang('Layouts'),
        'layoutBento'        => lang('Bento grid'),
        'layoutCollage'      => lang('Collage'),
        'layoutHead'         => lang('Layout'),
        'layoutGap'          => lang('Gap'),
        'layoutCorners'      => lang('Corners'),
        'layoutMargin'       => lang('Margin'),
        'layoutChange'       => lang('Change layout'),
        'layoutError'        => lang('The layouts could not be loaded.'),
    );
}

/**
 * The layout grids file of the Layouts chip; the address carries the file's
 * time so a changed file is fetched again.
 *
 * @return string address
 */
function pg_image_editor_layouts_url()
{
    return OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/canvas/layouts.json?v=' . (int) @filemtime(PG_FUNCTIONS_DIR . '/assets/canvas/layouts.json');
}

// -- Device frames (pg_image_editor_frames.js, the Devices chip) --

/**
 * The device frames of the frames part: the Devices chip among the elements,
 * each device's name, and a device's Tone part and address field.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_devices()
{
    return array(
        'elementSet_devices' => lang('Devices'),
        'devicePhone'        => lang('Phone'),
        'deviceTablet'       => lang('Tablet'),
        'deviceLaptop'       => lang('Laptop'),
        'deviceDesktop'      => lang('Desktop screen'),
        'deviceBrowser'      => lang('Browser window'),
        'deviceTone'         => lang('Tone'),
        'deviceDark'         => lang('Dark'),
        'deviceLight'        => lang('Light'),
        'deviceColor'        => lang('Color'),
        'deviceAddress'      => lang('Address text'),
    );
}

// -- From Unsplash (pg_image_editor_unsplash.js) --

/**
 * Import's From Unsplash: the item, the credit line of a picture layer's
 * panel and the refusal.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_unsplash()
{
    return array(
        'unsplashImport' => lang('From Unsplash'),
        'unsplashCredit' => lang('Photo by {var:1} on Unsplash'),
        'unsplashError'  => lang('The photo could not be placed.'),
    );
}

/**
 * What the canvas needs to open the Unsplash dialog the rich text editor
 * has (pgUnsplash in pg_editor_bridge.min.js): the site's access key, the
 * bundle's addresses and the dialog's words. The access key is the public
 * client id Unsplash's API takes from a browser, as the editor's bridge
 * hands it out (pg_editor_bridge_script()). Pure but for lang() and the
 * bundle's addresses.
 *
 * @param string $key the site's Unsplash access key
 * @return array|null null without a key
 */
function pg_image_editor_unsplash_config($key)
{
    $key = trim((string) $key);

    if ($key === '') {
        return null;
    }

    return array(
        'key'     => $key,
        'scripts' => pg_js_bundle_urls('assets/js/pg_editor_bridge.min.js'),
        'texts'   => pg_editor_bridge_texts(),
    );
}

// -- Free photos (pg_image_editor_openverse.js) --

/**
 * Free photos: the Photos mode of the Photo rail item, Import's row that
 * opens it, the credit and licence line of a picture layer's panel, and the
 * refusals. They need no key, so the mode is on every canvas.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_openverse()
{
    return array(
        'openverseImport'     => lang('Free photos'),
        'openverseFind'       => lang('Search free photos'),
        'openverseNote'       => lang('Each photo\'s credit stays with its picture on the canvas.'),
        'openverseNone'       => lang('No photos found.'),
        'openverseError'      => lang('Free photos cannot be searched for now. Try again later.'),
        'openverseMade'       => lang('Made using Openverse'),
        'openverseMore'       => lang('More photos'),
        'photoCredit'         => lang('Photo by {var:1} on {var:2}'),
        'openverseCredit'     => lang('Photo by {var:1} via Openverse'),
        'openverseCc0'        => lang('CC0 (no rights reserved)'),
        'openversePdm'        => lang('Public domain'),
        'openversePage'       => lang('Original page'),
        'openverseUnknown'    => lang('an unknown author'),
        'openversePlaceError' => lang('The photo could not be placed.'),
        // The Photos mode of the Photo rail item: its parts and topics
        // (a topic is asked in English).
        'openversePart'       => lang('Free photos'),
        'openverseYours'      => lang('Your pictures'),
        'openverseTopics'     => lang('Topic'),
        'openverseTopicNature' => lang('Nature'),
        'openverseTopicOffice' => lang('Office'),
        'openverseTopicFood'   => lang('Food'),
        'openverseTopicCity'   => lang('City'),
        'openverseSearching'   => lang('Searching…'),
    );
}

/** The free photo requests one user may send in a minute, searches and picks. */
define('PG_FREE_PHOTOS_PER_MINUTE', 60);

/**
 * Before a free photo request: whether this user may ask now. Loads the
 * photo sources and lets the session go, which a slow source would hold.
 *
 * @param array $user
 * @return bool
 */
function pg_image_editor_free_photos_ready($user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_photos.php');

    if (function_exists('waf_rate_exceeded') && waf_rate_exceeded('free_photos|' . (int) $user['id'], 'free_photos', PG_FREE_PHOTOS_PER_MINUTE, 60)) {
        return false;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    return true;
}

/**
 * A free photo as the canvas reads it (M.openverseRecord()). The address of
 * the picture itself goes only with a photo shown from there; one that is
 * copied comes through the site (action free_photo). Pure.
 *
 * @param array $record ws_canvas_photo_api_record()'s or ws_canvas_photo_openverse_record()'s
 * @return array
 */
function pg_image_editor_free_photo_row($record)
{
    $keep = (string) ($record['keep'] ?? 'copy');
    $row = array('source' => (string) ($record['source'] ?? 'openverse'), 'sourceName' => (string) ($record['sourceName'] ?? 'Openverse'), 'licenseName' => (string) ($record['licenseName'] ?? ''),
        'keep' => $keep, 'creditRequired' => !empty($record['creditRequired']));

    foreach (array('id', 'title', 'creator', 'creatorUrl', 'license', 'licenseUrl', 'page', 'thumb') as $key) {
        $row[$key] = (string) $record[$key];
    }

    if ($keep === 'link') {
        $row['full'] = (string) $record['full'];
    }

    return $row + array('width' => (int) $record['width'], 'height' => (int) $record['height']);
}

/**
 * A search's answer for the canvas. A site with its own Unsplash key offers
 * that source by its key, so its photos are left out here. Pure but for
 * lang().
 *
 * @param array $found ws_canvas_photo_openverse_search()'s
 * @param bool  $keyed whether the site has its own Unsplash key
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_free_photos_answer($found, $keyed)
{
    if ($found['error'] !== '') {
        return pg_image_editor_refusal(lang('Free photos cannot be searched for now. Try again later.'));
    }

    $photos = array();

    foreach ($found['photos'] as $record) {
        if (!$keyed || (($record['source'] ?? '') !== 'unsplash')) {
            $photos[] = pg_image_editor_free_photo_row($record);
        }
    }

    return array(array('status' => 'success', 'photos' => $photos, 'more' => (bool) $found['more']), 200);
}

/**
 * Action free_photos: a page of the free photos a person picks from.
 *
 *   { q: string, page?: int } -> { status, photos: [M.openverseRecord()'s], more }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_free_photos($request, $user)
{
    $q = (isset($request['q']) && is_string($request['q'])) ? trim($request['q']) : '';
    $page = max(1, (int) ($request['page'] ?? 1));

    if (!pg_image_editor_free_photos_ready($user)) {
        return pg_image_editor_free_photos_answer(array('error' => 'busy'), false);
    }

    return pg_image_editor_free_photos_answer(ws_canvas_photo_openverse_search($q, $page, null, null, 'person'), pg_unsplash_key() !== '');
}

/**
 * Action free_photo: one free photo picked, read again from its source by
 * its id. A photo the site may copy is downloaded and answered as its bytes;
 * one shown from its own address as its record, with nothing kept.
 *
 *   { id: string } -> the picture, or { status, photo: M.openverseRecord()'s }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_free_photo($request, $user)
{
    $busy = pg_image_editor_refusal(lang('The photo source did not answer. Try again later.'));

    if (!pg_image_editor_free_photos_ready($user)) {
        return $busy;
    }

    $id = pg_photo_route_id($request['id'] ?? null);
    $found = ($id === '') ? array('error' => 'missing', 'record' => null) : ws_canvas_photo_openverse_find($id, null, null, true);

    if (($found['error'] !== '') && ($found['error'] !== 'missing')) {
        return $busy;
    }

    if ($found['record'] && (($found['record']['keep'] ?? 'copy') === 'link')) {
        return array(array('status' => 'success', 'photo' => pg_image_editor_free_photo_row($found['record'])), 200);
    }

    $picture = $found['record'] ? ws_canvas_photo_bytes($found['record'], ws_canvas_photo_cap()) : null;

    if ($picture === null) {
        return pg_image_editor_refusal(lang('The photo could not be placed.'));
    }

    return array(array('data' => $picture[0], 'type' => ($picture[1] === 'png') ? 'image/png' : 'image/jpeg'), 200);
}

// -- The Assistant tab (pg_image_editor_assistant.js) --

/**
 * The Assistant tab's labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_assistant()
{
    return array(
        'assistTabs'      => lang('Panel'),
        'assistTab'       => lang('Assistant'),
        'assistScope'     => lang('What the assistant may change'),
        'assistSelection' => lang('Selection'),
        'assistCanvas'    => lang('Canvas'),
        'assistChosenOne' => lang('1 layer chosen'),
        'assistChosen'    => lang(array('string' => '{var:1} layers chosen', 'vars' => '{n}')),
        'assistNoChoice'  => lang('Choose layers on the canvas first.'),
        'assistUntitled'  => lang('Untitled canvas'),
        'assistFailed'    => lang('An error occurred.'),
        'assistLoading'   => lang('Loading...'),
        // The rows of an answer's steps on the canvas ({name}: the layer).
        'assistDidAdd'        => lang(array('string' => 'Added {var:1}', 'vars' => '{name}')),
        'assistDidRemove'     => lang(array('string' => 'Removed {var:1}', 'vars' => '{name}')),
        'assistDidText'       => lang(array('string' => 'Changed the text of {var:1}', 'vars' => '{name}')),
        'assistDidBox'        => lang(array('string' => 'Moved {var:1}', 'vars' => '{name}')),
        'assistDidStyle'      => lang(array('string' => 'Restyled {var:1}', 'vars' => '{name}')),
        'assistDidOrder'      => lang(array('string' => 'Changed the order of {var:1}', 'vars' => '{name}')),
        'assistDidName'       => lang(array('string' => 'Renamed {var:1}', 'vars' => '{name}')),
        'assistDidLock'       => lang(array('string' => 'Locked {var:1}', 'vars' => '{name}')),
        'assistDidUnlock'     => lang(array('string' => 'Unlocked {var:1}', 'vars' => '{name}')),
        'assistDidBackground' => lang('Set the background'),
        'assistDidScene'      => lang('Added a scene'),
        'assistDidSize'       => lang('Changed the canvas size'),
        'assistDidLook'       => lang('Applied a look'),
        'assistGone'          => lang(array('string' => 'Not done: {var:1} is no longer on the canvas.', 'vars' => '{name}')),
        'assistOutside'       => lang(array('string' => 'Not done: {var:1} is outside the layers chosen.', 'vars' => '{name}')),
        'assistLocked'        => lang(array('string' => 'Not done: {var:1} is locked.', 'vars' => '{name}')),
        'assistNotText'       => lang(array('string' => 'Not done: {var:1} holds no text.', 'vars' => '{name}')),
        'assistNoBoard'       => lang('Not done: this picture has no background or scenes to change.'),
        'assistNoFit'         => lang(array('string' => 'Not done: {var:1} does not take this change.', 'vars' => '{name}')),
        'assistRefused'       => lang('Not done: the canvas could not make this change.'),
        // A free photo's step (canvas_ai_photos.php): its pixels read first.
        'assistPhotoFailed'   => lang('Not done: the photo could not be loaded.'),
        'assistPhotoLoading'  => lang('Loading the pictures for the canvas...'),
        'assistPictureFailed' => lang('Not done: the picture could not be loaded.'),
        'assistLayer'         => lang('a layer'),
        'assistAppliedOne'    => lang('1 change applied to the canvas'),
        'assistApplied'       => lang(array('string' => '{var:1} changes applied to the canvas', 'vars' => '{n}')),
        'assistUndone'        => lang('The changes were undone.'),
    );
}

/**
 * What the Assistant tab reads from the editor's config: null for nobody
 * signed in to the panel; for a person whose "May use assistants" is off, the note that stands in place
 * of the writing box (assistant-talk-right). The talk itself is drawn by
 * window.pgAssistantTalk, which the panel's top bar prints for a person
 * who may use it; the tab offers it only where that script is on the page.
 * Reads the signed-in row validate_user() loaded: no query of its own.
 *
 * @param array|null $user validate_user()
 * @return array|null off, note, who (the person's id: the notes pinned on a
 *                    canvas are kept in the browser for them alone)
 */
function pg_image_editor_assistant_config($user)
{
    if (!is_array($user) || ((int) ($user['id'] ?? 0) <= 0) || !function_exists('ws_user_may_use_assistants')) {
        return null;
    }

    if (ws_user_may_use_assistants($user)) {
        return array('off' => false, 'note' => '', 'who' => (int) $user['id']);
    }

    return array('off' => true, 'note' => function_exists('ws_assistants_off_note') ? ws_assistants_off_note() : '');
}

// -- The notes pinned for the assistant (pg_image_editor_notes.js) --

/**
 * The labels of the part that runs an assistant's operations while it works
 * (pg_image_editor_assistlive.js): none, its rows are the Assistant tab's.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_assistlive()
{
    return array();
}

/**
 * The labels of the notes pinned on the canvas for the assistant. The
 * refusals are the server's own (ws_talk_canvas_note_refusal()), said
 * before the line is sent.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_notes()
{
    return array(
        'notesBar'     => lang('Notes for the assistant'),
        'notesPin'     => lang('Pin a note'),
        'notesMark'    => lang('Mark an area'),
        'notesSel'     => lang('Note on selection'),
        'notesClear'   => lang('Remove all'),
        'notesOne'     => lang('1 note'),
        'notesMany'    => lang(array('string' => '{var:1} notes', 'vars' => '{n}')),
        'notesPress'   => lang('Press on the canvas where the note belongs.'),
        'notesDrag'    => lang('Drag over the area the note is about.'),
        'notesAsk'     => lang('What should change here?'),
        'notesDone'    => lang('Done'),
        'notesName'    => lang(array('string' => 'Note {var:1}', 'vars' => '{n}')),
        'notesRemove'  => lang(array('string' => 'Remove note {var:1}', 'vars' => '{n}')),
        'notesShow'    => lang('Show it on the canvas'),
        'notesStood'   => lang(array('string' => 'Note {var:1} is shown faded where it stood.', 'vars' => '{n}')),
        'notesKeys'    => lang('The arrow keys move the note, with Shift by 10 pixels. Alt with an arrow key sizes an area. Delete removes the note.'),
        'notesScope'   => lang('With notes the assistant may change the whole canvas.'),
        // Where a note stands.
        'notesLayer'   => lang(array('string' => '{var:1} layer', 'vars' => '{name}')),
        'notesLayers'  => lang(array('string' => '{var:1} layers', 'vars' => '{n}')),
        'notesArea'    => lang('Area on the canvas'),
        'notesPoint'   => lang('Point on the canvas'),
        'notesGone'    => lang('No longer on the canvas'),
        // Why notes cannot go with a line ({n}: the note's number).
        'notesFull'    => lang(array('string' => 'At most {var:1} notes can go with one message. Please remove some.', 'vars' => 20)),
        'notesBlank'   => lang(array('string' => 'Note {var:1} has no words. Please write what should change there, or remove it.', 'vars' => '{n}')),
        'notesLong'    => lang(array('string' => 'Note {var:1} is longer than {var:2} characters. Please shorten it.', 'vars' => array('{n}', 500))),
        'notesOutside' => lang(array('string' => 'Note {var:1} is outside the canvas. Please move it onto the canvas.', 'vars' => '{n}')),
        'notesNoLayer' => lang(array('string' => 'Note {var:1} is on a layer that did not go with the message. Please remove it or pin it again.', 'vars' => '{n}')),
        'notesNoScene' => lang(array('string' => 'Note {var:1} is on a scene that is no longer on the canvas. Please remove it or pin it again.', 'vars' => '{n}')),
        'notesClosed'  => lang(array('string' => 'Note {var:1} is on a layer of a scene that is not open. Please open that scene and send it again.', 'vars' => '{n}')),
        'notesTwin'    => lang(array('string' => 'Note {var:1} is on a scene that shares its name with another. Please open that scene and send it again.', 'vars' => '{n}')),
    );
}
