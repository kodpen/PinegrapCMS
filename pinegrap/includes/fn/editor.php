<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: The WYSIWYG editor, the image editor and the code editor includes, rich text preparation.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}
// The script that starts the rich text editor (CKEditor 4) on the given
// textareas. The "Previous" editor (TinyMCE 3) left the package: the
// page_editor_version column is no longer read, and a site that chose it
// gets this editor too.
// You can pass a $style_theme_name in order to override the activated theme that is loaded for the rich-text editor.
// If a theme is currently being previewed, then that will be used instead of the style theme.
// $media false leaves the media button (a player of another site) out, for a text whose printing drops every player,
// and with it the script its plugin loads from another site as soon as the editor opens.
function get_wysiwyg_editor_code($editor_ids, $activate_editors = true, $folder_id = 0, $edit_region_dialog = false, $style_theme_name = '', $media = true)
{
    // get values for page editor buttons from config table so that we will know which buttons to output
    $query = "SELECT
            page_editor_font,
            page_editor_font_size,
            page_editor_font_style,
            page_editor_font_color,
            page_editor_background_color
        FROM config";
    $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
    $row = mysqli_fetch_assoc($result);
    $page_editor_font_style = $row['page_editor_font_style'];
    $page_editor_font = $row['page_editor_font'];
    $page_editor_font_size = $row['page_editor_font_size'];
    $page_editor_font_color = $row['page_editor_font_color'];
    $page_editor_background_color = $row['page_editor_background_color'];

    $theme_name = '';
    // If the visitor is previewing a theme, then use that theme.
    if (isset($_SESSION['software']['preview_theme_id']) == true) {
        // If the visitor has selected a theme to preview, then use that theme.
        // This check is necessary because a user might have selected the none theme in the previous pick list.
        if ($_SESSION['software']['preview_theme_id'] != '') {
            $theme_name = db_value("SELECT name FROM files WHERE id = '" . escape($_SESSION['software']['preview_theme_id']) . "'");
        }
        // Otherwise if there is a style theme name, then use that.
    } else if ($style_theme_name != '') {
        $theme_name = $style_theme_name;
        // Otherwise use activated theme.
    } else {
        // get theme name differently based on the device type (i.e. desktop or mobile)
        switch (isset($_SESSION['software']['device_type']) ? $_SESSION['software']['device_type'] : 'desktop') {
            // if the device type is desktop then get the activated desktop theme name
            case 'desktop':
            default:
                $theme_name = db_value("SELECT name FROM files WHERE activated_desktop_theme = '1'");
                break;
            // if the device type is mobile, then get the activated mobile theme name
            // and fall back to the activated desktop theme if necessary
            case 'mobile':
                $theme_name = db_value("SELECT name FROM files WHERE activated_mobile_theme = '1'");
                // if an activated mobile theme could not be found, then get activated desktop theme name
                if ($theme_name == '') {
                    $theme_name = db_value("SELECT name FROM files WHERE activated_desktop_theme = '1'");
                }
                break;
        }
    }
    $output_custom_format_toolbar_property = '';
    $output_editor_properties = '';
    $custom_formats_found = false;
    // If a theme was found and the theme file exists, then use stylesheet for editor.
    if (($theme_name != '') && (file_exists(FILE_DIRECTORY_PATH . '/' . $theme_name) == true)) {
        $output_editor_properties .= 'contentsCss: ["' . PATH . h($theme_name) . '", "' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/ckeditor_4_20/contents.css"]';
        $output_custom_formats = '';
        $custom_formats = get_custom_formats($theme_name);
        // if there is at least one custom format, then loop through all custom formats in order to prepare lists for editor
        if (count($custom_formats) > 0) {
            $output_custom_format_toolbar_property = '["Styles"],';
            // loop through the custom formats in order to prepare list of data
            foreach ($custom_formats as $custom_format) {
                $output_class_name = escape_javascript($custom_format['name']);
                // if this is not the first custom format, then add separation
                if ($output_custom_formats != '') {
                    $output_custom_formats .= ',';
                }
                // prepare style format for this custom format differently based on its class name
                // we do special things for the default custom formats
                switch ($custom_format['name']) {
                    case 'heading-primary':
                    case 'heading-secondary':
                        $output_custom_formats .= '{name: "' . $output_class_name . '", element: ["h1", "h2", "h3", "h4", "h5", "h6"], attributes: {"class": "' . $output_class_name . '"}}';
                        break;
                    case 'image-primary':
                    case 'image-secondary':
                    case 'image-left-primary':
                    case 'image-left-secondary':
                    case 'image-right-primary':
                    case 'image-right-secondary':
                    case 'image-mobile-hide':
                    case 'image-desktop-hide':
                        $output_custom_formats .= '{name: "' . $output_class_name . '", element: "img", attributes: {"class": "' . $output_class_name . '"}}';
                        break;
                    case 'link-button-primary-large':
                    case 'link-button-primary-small':
                    case 'link-button-secondary-large':
                    case 'link-button-secondary-small':
                    case 'link-content-more':
                    case 'link-menu-item':
                    case 'link-mobile-hide':
                    case 'link-desktop-hide':
                    case 'list-accordion-expanded':
                        $output_custom_formats .= '{name: "' . $output_class_name . '", element: "a", attributes: {"class": "' . $output_class_name . '"}}';
                        break;
                    case 'list-accordion':
                    case 'list-tabs':
                        $output_custom_formats .= '{name: "' . $output_class_name . '", element: ["ul", "ol"], attributes: {"class": "' . $output_class_name . '"}}';
                        break;
                    case 'paragraph-indent':
                    case 'paragraph-box-example':
                    case 'paragraph-box-notice':
                    case 'paragraph-box-primary':
                    case 'paragraph-box-secondary':
                    case 'paragraph-box-warning':
                    case 'paragraph-no-margin':
                    case 'paragraph-no-margin-top':
                    case 'paragraph-no-margin-bottom':
                    case 'paragraph-mobile-hide':
                    case 'paragraph-desktop-hide':
                    case 'video-primary':
                    case 'video-secondary':
                    case 'video-left-primary':
                    case 'video-left-secondary':
                    case 'video-right-primary':
                    case 'video-right-secondary':
                    case 'video-mobile-hide':
                    case 'video-desktop-hide':
                        $output_custom_formats .= '{name: "' . $output_class_name . '", element: "p", attributes: {"class": "' . $output_class_name . '"}}';
                        break;
                    case 'table-primary':
                    case 'table-secondary':
                    case 'table-left':
                    case 'table-right':
                    case 'table-center':
                    case 'table-mobile-hide':
                    case 'table-desktop-hide':
                        $output_custom_formats .= '{name: "' . $output_class_name . '", element: "table", attributes: {"class": "' . $output_class_name . '"}}';
                        break;
                    case 'table-row-header':
                        $output_custom_formats .= '{name: "' . $output_class_name . '", element: "thead", attributes: {"class": "' . $output_class_name . '"}}';
                        break;
                    case 'table-row-body':
                        $output_custom_formats .= '{name: "' . $output_class_name . '", element: "tbody", attributes: {"class": "' . $output_class_name . '"}}';
                        break;
                    case 'table-row-footer':
                        $output_custom_formats .= '{name: "' . $output_class_name . '", element: "tfoot", attributes: {"class": "' . $output_class_name . '"}}';
                        break;
                    case 'table-cell-header':
                        $output_custom_formats .= '{name: "' . $output_class_name . '", element: "th", attributes: {"class": "' . $output_class_name . '"}}';
                        break;
                    case 'table-cell-data':
                    case 'table-cell-mobile-fill':
                    case 'table-cell-mobile-wrap':
                    case 'table-cell-mobile-hide':
                    case 'table-cell-desktop-hide':
                        $output_custom_formats .= '{name: "' . $output_class_name . '", element: "td", attributes: {"class": "' . $output_class_name . '"}}';
                        break;
                    default:
                        // If an element was supplied with the custom format, then use that.
                        if ($custom_format['element']) {
                            $element = escape_javascript($custom_format['element']);
                            // Otherwise use span element.
                        } else {
                            $element = 'span';
                        }
                        $output_custom_formats .= '{name: "' . $output_class_name . '", element: "' . $element . '", attributes: {"class": "' . $output_class_name . '"}}';
                        break;
                }
            }
            if ($output_editor_properties != '') {
                $output_editor_properties .= ',';
            }
            $output_editor_properties .= 'stylesSet: [' . $output_custom_formats . ']';
            $custom_formats_found = true;
        }
    } else {
        $output_editor_properties .= 'contentsCss: "' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/ckeditor_4_20/contents.css"';
    }
    if ($custom_formats_found == false) {
        if ($output_editor_properties != '') {
            $output_editor_properties .= ',';
        }
        $output_editor_properties .= 'stylesSet: []';
    }
    // Browsing and uploading are offered only to someone the upload
    // endpoint accepts: a visitor on a form with a rich-text field got an
    // Upload tab that could only refuse, and the page carried the
    // session token in its upload addresses.
    $files_allowed = (USER_LOGGED_IN == true) && ((USER_ROLE < 3) || (no_acl_check(USER_ID) == true));
    $output_filebrowser_properties = _pg_wysiwyg_file_properties(
        $files_allowed,
        OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY,
        $_SESSION['software']['token'] ?? '',
        $folder_id
    );
    // The Link and Image dialogs choose through the picker, behind the
    // same gate (pg_editor_bridge_script()).
    $output_picker_bridge = $files_allowed ? pg_editor_bridge_script() : '';
    $output_include_source_plugin = '';
    $output_remove_sourcedialog_plugin = '';
    $output_editor_initialization = '';
    if ($edit_region_dialog == true) {
        // do nothing
    } else {
        $output_include_source_plugin = ',"Source"';
        $output_remove_sourcedialog_plugin = ',sourcedialog';
        foreach ($editor_ids as $editor_id) {
            // Each editor named by its field's caption (pg_ckeditor_source.js).
            $output_editor_initialization .= 'pgCkeditorReplace("' . $editor_id . '", software_ckeditor_config);';
        }
        $output_editor_initialization = 'if (typeof(software_$) != "undefined") {
                software_$(document).ready(function() {
                    ' . $output_editor_initialization . '
                });
            } else {
                $(document).ready(function() {
                    ' . $output_editor_initialization . '
                });
            }';
    }
    $output_font_style_toolbar_property = '';
    if ($page_editor_font_style == 1) {
        $output_font_style_toolbar_property = '["Format"],';
    }
    $output_font_toolbar_property = '';
    if ($page_editor_font == 1) {
        $output_font_toolbar_property = '["Font"], ';
    }
    $output_font_size_toolbar_property = '';
    if ($page_editor_font_size == 1) {
        $output_font_size_toolbar_property = '["FontSize"], ';
    }
    $output_font_color_toolbar_property = '';
    if ($page_editor_font_color == 1) {
        $output_font_color_toolbar_property = '["TextColor"], ';
    }
    $output_background_color_toolbar_property = '';
    if ($page_editor_background_color == 1) {
        $output_background_color_toolbar_property = '["BGColor"],';
    }

    // We have to remove the various plugins listed by removePlugins,
    // because we were using those plugins at one point during testing
    // and we told ckbuilder to add them to the bundled ckeditor.js file.
    // We are no longer using those plugins in production.
    // We don't want to bother having to run ckbuilder again for now, so we are just
    // dynamically telling ckeditor to remove them.  We have to tell ckeditor
    // to remove them, because we have since deleted their directories
    // so a JavaScript error would appear otherwise.  When we update ckeditor
    // in the future, then tell ckbuilder next time, that we don't want those plugins,
    // and then we can remove them from the list below.
    // Setting customConfig to an empty string is necessary so that CKEditor
    // does not try to load the non-existent config.js file in the ckeditor directory.
    // We load a dynamic config object and do not use the external config.js feature.
    // This avoids slow load-speed and browser generating 404 errors.
    return
        '<script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/ckeditor_4_20/ckeditor.js?v=' . pg_code_editor_asset_version('/assets/lib/ckeditor_4_20/ckeditor.js') . '"></script>
        ' . pg_code_editor_includes() . '
        <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_ckeditor_source.js?v=' . pg_code_editor_asset_version('/assets/js/pg_ckeditor_source.js') . '"></script>
        ' . $output_picker_bridge . '
        <script>
            CKEDITOR.config.language = "' . lang(array('info' => '')) . '";
            // The stamp CKEditor puts on the files it loads (its
            // language file, skin and dialogs), so a corrected
            // language file is fetched again.
            CKEDITOR.timestamp = "' . pg_ckeditor_timestamp() . '";
            // A property of CKEDITOR itself, read when the page is ready:
            // without it every contenteditable element, such as a code
            // editor .cm-content, became an inline editor that asked
            // for the missing config.js.
            CKEDITOR.disableAutoInline = true;
            CKEDITOR.config.toolbarCanCollapse = true;
            

            
            var software_ckeditor_config = {
                allowedContent: true,
                autoGrow_onStartup: true,
                customConfig: "",
                dialogFieldsDefaultValues: {
                    table: {
                        info: {
                            txtWidth: "100%",
                            txtBorder: "0",
                            txtCellSpace: "",
                            txtCellPad: ""
                        }
                    }
                },
                disableNativeSpellChecker: false,
                ' . $output_filebrowser_properties . '
                image_previewText: " ",
                removeButtons: "addFile,addImage",
                removeDialogTabs: "image:Link",
                removePlugins: "div,pagebreak,smiley,youtube' . ($media ? '' : ',oembed') . $output_remove_sourcedialog_plugin . '",
                resize_dir: "vertical",
                title: false,
                ' . pg_ckeditor_safety_config() . '
                ' . pg_ckeditor_output_config() . '
                ' . pg_ckeditor_paste_config($output_filebrowser_properties !== '') . '
                toolbar: [
                    ["Maximize"], 
                    ["Find","Cut","PasteText","PasteFromWord"],
                    ' . $output_font_style_toolbar_property . $output_custom_format_toolbar_property . $output_font_toolbar_property . $output_font_size_toolbar_property . $output_font_color_toolbar_property . $output_background_color_toolbar_property . '
                    ["Bold", "Italic", "Underline", "Strike"],
                    ["JustifyLeft", "JustifyCenter", "JustifyRight", "RemoveFormat"],
                    [ "NumberedList","BulletedList","Outdent","Indent"],
                    ["Link", "Image", ' . ($media ? '"oembed",' : '') . '"Table", "HorizontalRule", "Blockquote", "Anchor", "SpecialChar"], 
                    ["ShowBlocks"' . $output_include_source_plugin . ', "Sourcedialog"]
                ],
                ' . $output_editor_properties . '
            };
            CKEDITOR.config.skin = "moono-lisa";
            // Source mode and the Source dialog show the HTML in the code
            // editor every other code field uses (pg_ckeditor_source.js).
            CKEDITOR.config.extraPlugins = "sourcedialog,pgcodeeditor";
            ' . $output_editor_initialization . '

        </script>';

}

/**
 * The stamp CKEditor adds to the address of each file it loads after
 * ckeditor.js (the language file, the skin, plugin dialogs): the newest
 * modification time of the shipped language files, in base 36, or the
 * bundle's own stamp when none can be read. The bundle's stamp never changes, so
 * a browser kept a corrected language file from its cache.
 *
 * @return string
 */
function pg_ckeditor_timestamp()
{
    $newest = 0;

    foreach ((array) glob(PG_FUNCTIONS_DIR . '/assets/lib/ckeditor_4_20/lang/*.js') as $file) {
        $newest = max($newest, (int) @filemtime($file));
    }

    return ($newest > 0) ? strtoupper(base_convert((string) $newest, 10, 36)) : 'M8SC';
}

/**
 * Two CKEditor settings for get_wysiwyg_editor_code()'s config object, each
 * line ending in a comma. versionCheck: false keeps the editor (4.22+) from
 * asking CKSource for the newest version and from showing its "not secure"
 * notice in the panel and on a site page. iframe_attributes: from 4.21 the
 * editor gives every iframe it loads or the IFrame dialog writes a sandbox,
 * an empty one by default, which stops a map or video embed from running;
 * this one lets the embed run its scripts on its own origin, open a popup
 * (the provider's own page) and go full screen, but not navigate the page.
 * An iframe that already carries a sandbox keeps it as written. Older
 * versions ignore both settings.
 *
 * @return string
 */
function pg_ckeditor_safety_config()
{
    return 'versionCheck: false,
                    iframe_attributes: function (iframe) {
                        if (iframe.attributes && iframe.attributes.sandbox !== undefined) {
                            return undefined;
                        }
                        return {sandbox: "allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-presentation allow-forms"};
                    },';
}

/**
 * How the rich text editor writes its HTML, for get_wysiwyg_editor_code()'s
 * config object, each line ending in a comma. entities: false writes every
 * letter as it was typed: CKEditor's default wrote the Latin-1 letters and a
 * few marks as named entities (ç as &ccedil;, ö as &ouml;, ' as &#39;) but
 * left ş, ğ and ı as they are, so a Turkish word was stored half encoded and
 * a search for it in a product's description found nothing. &amp;, &lt;,
 * &gt; and &nbsp; are still written (config.basicEntities), and attribute
 * values are still escaped.
 *
 * @return string
 */
function pg_ckeditor_output_config()
{
    return 'entities: false,';
}

/**
 * What the editor says about a paste, for get_wysiwyg_editor_code()'s config
 * object, the line ending in a comma: config.pgPaste, a text for each thing
 * the paste clean-up (window.pgCkeditorPasteRules, pg_ckeditor_source.js)
 * can leave out. Pure but for lang().
 *
 * @param bool $upload whether this editor can upload a picture
 * @return string
 */
function pg_ckeditor_paste_config($upload)
{
    $pictures = $upload
        ? lang('Some pictures were left out: they are only on your computer or in your mailbox, and nobody else would see them. Copy and paste each picture by itself, or add it with the Image button.')
        : lang('Some pictures were left out: they are only on your computer or in your mailbox, and nobody else would see them.');

    return 'pgPaste: ' . json_encode(array(
        'pictures'     => $pictures,
        'docsPictures' => lang('The pictures copied from Google Docs are still kept by Google and can disappear later. To keep them, add them with the Image button.'),
        'links'        => lang('Links to files on your computer were removed; their text stayed.'),
        'comments'     => lang('Word comments and deleted text were left out.'),
    ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . ',';
}

/**
 * The CKEditor settings that let the editor browse and upload files, for
 * get_wysiwyg_editor_code(): empty when $allowed is false (a visitor, or a
 * user with no folder to edit), so the Link and Image dialogs show no Upload
 * tab. $base is the software address, $folder_id the
 * folder an upload goes to (0: the endpoint's default). The Image dialog's
 * address says picture=1: the endpoint then refuses a photo no browser shows.
 */
function _pg_wysiwyg_file_properties($allowed, $base, $token, $folder_id)
{
    if (!$allowed) {
        return '';
    }

    $upload = escape_javascript($base . '/editor_add_file.php?token=' . rawurlencode((string) $token)
        . (((int) $folder_id > 0) ? '&folder_id=' . (int) $folder_id : ''));

    // Neither the Link nor the Image dialog has a browse window of its own:
    // their Browse Server opens the picker (pg_editor_bridge_script()).
    // With an image upload address the uploadimage plugin takes pasted
    // pictures over from the clipboard plugin; it switches the clipboard's
    // own handling off itself, but warns
    // "clipboard-image-handling-disabled" in the console for every editor
    // unless the setting is already off.
    return 'filebrowserUploadMethod: "form",
                clipboard_handleImages: false,
                filebrowserUploadUrl: "' . $upload . '",
                filebrowserImageUploadUrl: "' . $upload . '&picture=1",';
}

/**
 * Whether an upload from the editor's Upload tab carries the session's form
 * token. CKEditor posts the file to the address
 * _pg_wysiwyg_file_properties() builds, which holds the token in its query
 * string, so the body has none; a token field in the body is read too.
 * Compared in constant time. Pure.
 *
 * @param mixed $session_token the session's token
 * @param mixed $post          $_POST
 * @param mixed $get           $_GET
 * @return bool
 */
function pg_editor_upload_token_ok($session_token, $post, $get)
{
    if (!is_string($session_token) || ($session_token === '')) {
        return false;
    }

    foreach (array($post, $get) as $request) {
        if (is_array($request) && isset($request['token']) && is_string($request['token']) && hash_equals($session_token, $request['token'])) {
            return true;
        }
    }

    return false;
}

/**
 * The folder an upload from the editor's Upload tab asks for: the folder_id
 * of the query string, which _pg_wysiwyg_file_properties() adds only on a
 * screen with a folder (a page's regions), as a positive whole number; 0
 * when it is left out or is not one. Pure.
 *
 * @param mixed $get $_GET
 * @return int
 */
function pg_editor_upload_folder_request($get)
{
    if (!is_array($get) || !isset($get['folder_id']) || !is_scalar($get['folder_id'])) {
        return 0;
    }

    $folder_id = trim((string) $get['folder_id']);

    return (preg_match('/^[1-9][0-9]{0,9}$/', $folder_id) === 1) ? (int) $folder_id : 0;
}

/**
 * The words the editors' bridge to the picker shows (the Link and Image
 * dialogs' buttons, the designer's source choice, the picker titles, the
 * Unsplash dialog), by their English text. Pure but for lang().
 *
 * @return array
 */
function pg_editor_bridge_texts()
{
    $texts = array();

    foreach (array(
        'Page…', 'File…', 'Picture…', 'Choose a page', 'Choose a file', 'Choose a picture', 'Short links',
        'Choose a link', 'A page or a short link', 'A file', 'From the site',
        'Search', 'Load More', 'Cancel', 'Close', 'Loading', 'Select', '{var:1} result(s)',
        'Sorry, we could not find any images.',
    ) as $text) {
        $texts[$text] = lang($text);
    }

    return $texts;
}

/**
 * The kind the framed picker (picker_frame.php) opens: the three the rich
 * text editor's dialogs ask for. Pure.
 *
 * @param mixed $kind the kind named in the request
 * @return string the kind, or '' for any other
 */
function pg_editor_frame_kind($kind)
{
    return (is_string($kind) && in_array($kind, array('page', 'file', 'image'), true)) ? $kind : '';
}

/**
 * The editors' bridge to the picker (assets/js/pg_ckeditor_picker.js and the
 * Unsplash dialog, in pg_editor_bridge.min.js) with its settings, and the
 * picker itself (pg_picker_script()): for get_wysiwyg_editor_code() when the
 * user may browse files, and for the visual designer's screen. Short links are offered to a manager and up, as
 * their screens are; the Unsplash key is the one the site set. Printed once.
 *
 * @return string
 */
function pg_editor_bridge_script()
{
    static $printed = false;

    if ($printed) {
        return '';
    }

    $printed = true;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

    $config = array(
        'endpoint' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/picker.php',
        // Where the panel's dialog layer is missing (a site page in Edit
        // mode) the picker opens in this page, framed.
        'frame' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/picker_frame.php',
        'path' => PATH,
        'short_links' => defined('USER_ROLE') && ((int) USER_ROLE <= 2),
        'unsplash' => function_exists('pg_unsplash_key') ? pg_unsplash_key() : '',
        'texts' => pg_editor_bridge_texts(),
    );

    return pg_picker_script()
        . '<script type="application/json" id="pg_editor_bridge_config">' . json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . '</script>'
        . pg_js_bundle_tags('assets/js/pg_editor_bridge.min.js');
}

/**
 * The code editor facade (assets/js/pg_code_editor.js, window.PgCodeEditor)
 * for a panel screen: the engine's translated texts, added to the addresses
 * the panel header already names (window.pgCodeEditorConfig, see
 * pg_code_editor_urls()).
 *
 * Printed once per request, by pg_code_editor_attach() or by a screen that
 * opens an editor of its own. Nothing is fetched here: window.pgCodeEditorUse()
 * (backend.src.js) loads the facade the first time a field asks for it, and
 * the facade loads its engine, the CodeMirror 6 bundle, when the first editor
 * opens. The engine's own texts (the search panel, the line prompt, the fold
 * markers) are translated here; a screen's labels stay with the screen. Being
 * a plain inline script, it also works in markup put into a page later (a
 * pane of the settings dialog), where a script tag with a src would be
 * fetched by jQuery with a blocking request.
 */
function pg_code_editor_includes()
{
    static $printed = false;

    if ($printed) {
        return '';
    }

    $printed = true;

    $config = pg_code_editor_urls();
    $config['phrases'] = pg_code_editor_phrases();
    // keysHint: the line under a rich text editor in Source mode
    // (pg_ckeditor_source.js), as under a code field.
    $config['labels'] = array(
        'syntaxError' => lang('Syntax error'),
        'keysHint'    => lang('Tab indents. {var} makes Tab move to the next field.'),
    );

    return '<script>window.pgCodeEditorConfig = ' . pg_code_editor_json($config) . ';</script>';
}

// Where the facade and its engine are, each with a cache-busting stamp.
function pg_code_editor_urls()
{
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY;
    $facade = '/assets/js/pg_code_editor.js';
    $bundle = '/assets/lib/code_editor/cm6.bundle.js';

    return array(
        'facade' => $base . $facade . '?v=' . pg_code_editor_asset_version($facade),
        'bundle' => $base . $bundle . '?v=' . pg_code_editor_asset_version($bundle),
    );
}

/**
 * A code field on a panel screen: the editor of the facade takes the place
 * of the textarea $properties['id']. The textarea keeps the value current, so
 * the form that submits it sees every edit and the screen's save path does
 * not change.
 *
 * $properties:
 *   'id'        the textarea
 *   'code_type' 'mixed', 'css', 'javascript', 'application/json', 'php',
 *               'xml', 'plain', …; see pg_code_editor_language()
 *   'readonly'  true shows the text and refuses changes (the cursor, the
 *               keyboard and the search panel still work)
 *   'height'    a CSS height; without it the editor grows with the text
 *   'lint'      false leaves the text unchecked for syntax errors: bare PHP
 *               code (no opening tag) is not markup, and the HTML grammar
 *               that colours it reads "$a<b" as a tag. Plain text is never
 *               checked.
 *
 * F11 fills the window with the editor, Esc leaves. The instance is kept in
 * window.pgCodeEditors[id] for a screen that needs it, such as one that
 * changes the language after the file name; the textarea raises
 * "pgcodeeditorready" (detail: the instance) once it is there.
 */
function pg_code_editor_attach($properties)
{
    $id = isset($properties['id']) ? (string) $properties['id'] : 'code';

    $options = array(
        'language'  => pg_code_editor_language(isset($properties['code_type']) ? $properties['code_type'] : ''),
        'readOnly'  => !empty($properties['readonly']),
        'theme'     => pg_code_editor_theme(),
        'className' => 'pg-code-field' . (!empty($properties['readonly']) ? ' pg-code-field-ro' : ''),
        'labels'    => array('syntaxError' => lang('Syntax error')),
    );

    if (!empty($properties['height'])) {
        $options['height'] = (string) $properties['height'];
    }

    $lint = !isset($properties['lint']) || $properties['lint'];

    // Plain text (a list of options, a .txt file) is shown with the HTML
    // grammar for its colours only; a stray < in it is not a syntax error.
    if (!$lint || pg_code_editor_is_plain(isset($properties['code_type']) ? $properties['code_type'] : '')) {
        $options['lint'] = false;
    }

    // Every field gets a row under it with a minimap toggle (off on panel
    // screens until it is pressed). An editable field also gets a "Format
    // code" button there, shown while the editor's language has a formatter
    // (create_file.php changes the language after the start, so the button
    // follows setLanguage()).
    $format = '';

    // An editable field also says, at the row's left, that Tab indents and
    // how to make it move to the next field instead (Ctrl+M, bound in the
    // facade); the editor's content names this line in aria-describedby.
    // Tab already moves on from a read-only field.
    $hint = '';

    if (empty($properties['readonly'])) {
        $options['describedBy'] = $id . '_keys_hint';

        $hint = '
                    var hint = document.createElement("span");
                    hint.id = options.describedBy;
                    hint.className = "form-text me-auto align-self-center";
                    var platform = (navigator.userAgentData && navigator.userAgentData.platform) || navigator.platform || navigator.userAgent || "";
                    hint.textContent = ' . pg_code_editor_json(lang('Tab indents. {var} makes Tab move to the next field.')) . '.replace("{var}", /mac|iphone|ipad|ipod/i.test(platform) ? "Shift+Alt+M" : "Ctrl+M");
                    tools.insertBefore(hint, tools.firstChild);';

        $format = '
                    var formats = ["css","javascript","json"];
                    var format = document.createElement("button");
                    format.type = "button";
                    format.className = "btn btn-sm btn-outline theme-secondary pg-code-field-format";
                    format.title = "Shift+Alt+F";
                    format.textContent = ' . pg_code_editor_json(lang('Format code')) . ';
                    format.addEventListener("click", function () {
                        editor.format();
                        editor.focus();
                    });
                    tools.insertBefore(format, minimap);
                    var sync = function () { format.classList.toggle("d-none", formats.indexOf(editor.getLanguage()) === -1); };
                    var setLanguage = editor.setLanguage;
                    editor.setLanguage = function () {
                        var result = setLanguage.apply(editor, arguments);
                        sync();
                        return result;
                    };
                    sync();';
    }

    // An editable field asks before the page is left while its text differs
    // from what the editor held when it arrived (read from the editor, which
    // may have normalised the line ends). Left out: a field with no form
    // (edit_page_layout.php guards its own), a field in the settings dialog
    // (it tracks its own changes) and an editor released since. The form's
    // own submit stops the question unless a handler prevented it; it is
    // heard through jQuery, because the Ctrl+S fallback calls jQuery's
    // form.submit(), which no native listener hears.
    $guard = '';

    if (empty($properties['readonly'])) {
        $guard = '
                    var form = field.form;
                    if (form && !(field.closest && field.closest("#pg_settings_modal"))) {
                        var saved = editor.getValue();
                        var sent = null;
                        var onSubmit = function (e) { sent = e; };
                        if (window.jQuery) window.jQuery(form).on("submit", onSubmit);
                        else form.addEventListener("submit", onSubmit);
                        window.addEventListener("beforeunload", function (e) {
                            if (window.pgCodeEditors[field.id] !== instance) return;
                            if (sent && !(sent.isDefaultPrevented ? sent.isDefaultPrevented() : sent.defaultPrevented)) return;
                            if (editor.getValue() === saved) return;
                            e.preventDefault();
                            e.returnValue = "";
                        });
                    }';
    }

    $tools = '
                    var tools = document.createElement("div");
                    tools.className = "pg-code-field-tools gap-3";
                    var minimap = document.createElement("button");
                    minimap.type = "button";
                    minimap.className = "btn btn-sm btn-outline theme-secondary pg-code-field-minimap";
                    minimap.textContent = ' . pg_code_editor_json(lang('Minimap')) . ';
                    var syncMinimap = function () {
                        var on = editor.hasMinimap();
                        minimap.setAttribute("aria-pressed", on ? "true" : "false");
                        minimap.classList.toggle("active", on);
                    };
                    minimap.addEventListener("click", function () {
                        editor.setMinimap(!editor.hasMinimap());
                        syncMinimap();
                        editor.focus();
                    });
                    syncMinimap();
                    tools.appendChild(minimap);' . $format . $hint . '
                    var destroy = editor.destroy;
                    editor.destroy = function () {
                        if (tools.parentNode) tools.parentNode.removeChild(tools);
                        return destroy.apply(editor, arguments);
                    };
                    // A read-only line (a command to copy) has nothing a
                    // minimap could show, so it gets no row under it.
                    if (!options.readOnly || (editor.getValue().indexOf("\\n") !== -1)) {
                        editor.container.parentNode.insertBefore(tools, editor.container.nextSibling);
                    }';

    return pg_code_editor_includes() . '<script>
        (function () {
            var field = document.getElementById(' . pg_code_editor_json($id) . ');
            if (!field || (typeof window.pgCodeEditorUse !== "function")) return;
            var options = ' . pg_code_editor_json($options) . ';
            var editor = null;
            var full = function (on) {
                if (!editor || !editor.host) return false;
                editor.host.classList.toggle("pg-code-field-full", on);
                document.body.classList.toggle("pg-code-field-open", on);
                return true;
            };
            var isFull = function () { return !!(editor && editor.host && editor.host.classList.contains("pg-code-field-full")); };
            options.keys = [
                { key: "F11", run: function () { return full(!isFull()); } },
                { key: "Escape", run: function () { return isFull() ? full(false) : false; } }
            ];
            window.pgCodeEditors = window.pgCodeEditors || {};
            window.pgCodeEditorUse(function () {
                // The facade or its engine could not be fetched: the textarea
                // stays a plain field, which is what a missing editor looked
                // like before.
                if (typeof PgCodeEditor === "undefined") return;
                PgCodeEditor.attach(field, options).then(function (instance) {
                    editor = instance;
                    window.pgCodeEditors[field.id] = instance;' . $tools . $guard . '
                    // A screen that changes the editor (its language, after a
                    // choice made before it arrived) hears when it is there.
                    try { field.dispatchEvent(new CustomEvent("pgcodeeditorready", { detail: instance })); } catch (e) {}
                }, function () {});
            });
        })();
    </script>';
}

/**
 * The facade's language for a code type of pg_code_editor_attach():
 * 'css', 'javascript', 'json', 'xml' or 'html'. XML and SVG are the HTML
 * grammar with self-closing tags; PHP and plain text are shown with the HTML
 * grammar as it is. MIME names ('text/css', 'application/json', …) are read
 * as well.
 */
function pg_code_editor_language($code_type)
{
    $type = mb_strtolower(trim((string) $code_type));

    if (($type === 'css') || ($type === 'text/css')) {
        return 'css';
    }

    if (($type === 'javascript') || ($type === 'js') || ($type === 'text/javascript') || ($type === 'application/javascript')) {
        return 'javascript';
    }

    if (($type === 'json') || ($type === 'application/json')) {
        return 'json';
    }

    if (in_array($type, array('xml', 'svg', 'text/xml', 'application/xml', 'image/svg+xml'), true)) {
        return 'xml';
    }

    return 'html';
}

// Whether a code type of pg_code_editor_attach() means plain text.
function pg_code_editor_is_plain($code_type)
{
    $type = mb_strtolower(trim((string) $code_type));

    return in_array($type, array('plain', 'text', 'text.txt', 'text/plain'), true);
}

// The editor follows the panel's colour scheme: the cookie the panel sets
// when the person picks dark mode.
function pg_code_editor_theme()
{
    return (isset($_COOKIE['prefers-color-scheme']) && ($_COOKIE['prefers-color-scheme'] == 'dark')) ? 'dark' : 'light';
}

// The engine's own texts, keyed by its English phrases ($ is the number the
// engine fills in). The designer builds the same map in JavaScript
// (_sdCodePhrases(), style_designer.js); the keys are shared in tr.json.
function pg_code_editor_phrases()
{
    return array(
        'Find'                      => lang('Find'),
        'Replace'                   => lang('Replace'),
        'next'                      => lang('next'),
        'previous'                  => lang('previous'),
        'all'                       => lang('all'),
        'match case'                => lang('match case'),
        'by word'                   => lang('by word'),
        'regexp'                    => lang('regexp'),
        'replace'                   => lang('replace'),
        'replace all'               => lang('replace all'),
        'close'                     => lang('close'),
        'current match'             => lang('current match'),
        'replaced $ matches'        => lang('replaced $ matches'),
        'replaced match on line $'  => lang('replaced match on line $'),
        'on line'                   => lang('on line'),
        'Go to line'                => lang('Go to line'),
        'go'                        => lang('go'),
        'to'                        => lang('to'),
        'Diagnostics'               => lang('Diagnostics'),
        'No diagnostics'            => lang('No diagnostics'),
        'Completions'               => lang('Completions'),
        'Control character'         => lang('Control character'),
        'Selection deleted'         => lang('Selection deleted'),
        'folded code'               => lang('folded code'),
        'unfold'                    => lang('unfold'),
        'Fold line'                 => lang('Fold line'),
        'Unfold line'               => lang('Unfold line'),
        'Folded lines'              => lang('Folded lines'),
        'Unfolded lines'            => lang('Unfolded lines'),
    );
}

// A cache-busting stamp for a file under the software directory: its
// modification time, or the version when the file cannot be read.
function pg_code_editor_asset_version($path)
{
    $stamp = @filemtime(PG_FUNCTIONS_DIR . $path);

    return $stamp ? $stamp : (defined('VERSION') ? rawurlencode(VERSION) : '1');
}

// JSON for an inline <script>: < > & are escaped so a translated phrase can
// never close the script element.
function pg_code_editor_json($value)
{
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
}

// create function that replaces the actual path in the content from a rich-text editor with the {path} placeholder,
// so that the actual path is not stored in the database. $path is the site path
// the addresses start with: PATH unless a caller names it (the unit tests run
// without PATH). An address where another slash follows the path is left as
// it is: on a site at the web root that is a protocol-relative address on
// another host (the Media Embed button's src="//www.youtube.com/embed/…"),
// which {path} would turn into a path on this site wherever {path} is filled
// with more than "/" (the external API, a site moved into a folder).
function prepare_rich_text_editor_content_for_input($content, $path = null)
{
    if ($path === null) {
        $path = PATH;
    }

    // A list is folded item by item and anything else read as text, as
    // str_replace() read them before.
    if (is_array($content)) {
        foreach ($content as $key => $item) {
            $content[$key] = prepare_rich_text_editor_content_for_input($item, $path);
        }

        return $content;
    }

    $content = is_scalar($content) ? (string) $content : '';
    $path = (string) $path;

    if (($content === '') || ($path === '')) {
        return $content;
    }

    return preg_replace('~(href|src|value)="' . preg_quote($path, '~') . '(?!/)~', '$1="{path}', $content);
}

// What pg_sanitize_rich_text() keeps, as data: the sanitiser reads its lists
// here, and the external API hands the same lists to a client that writes
// rich text (GET /forms/{id}/fields, html_allowed), so the two never drift.
// Lists are keyed by name for isset() lookups.
//
//   dropped_tags              removed with everything inside them
//   tags                      kept; any other tag is unwrapped (its text stays)
//   attributes                kept on every kept tag (the visitor profile
//                             removes class and narrows style)
//   tag_attributes            the attributes one tag keeps besides those
//   visitor_style_properties  the style properties visitor text keeps
//   url_schemes               the schemes a link or image address may use
//                             (a relative address and {path} always pass)
function pg_rich_text_allow_list()
{
    return array(
        // Elements whose content is code or a foreign document: removed with
        // everything inside them.
        'dropped_tags' => array(
            'script' => 1, 'style' => 1, 'iframe' => 1, 'frame' => 1, 'frameset' => 1,
            'object' => 1, 'embed' => 1, 'applet' => 1, 'noscript' => 1, 'noembed' => 1,
            'noframes' => 1, 'template' => 1, 'svg' => 1, 'math' => 1, 'xmp' => 1,
            'plaintext' => 1, 'meta' => 1, 'link' => 1, 'base' => 1, 'title' => 1,
            'head' => 1, 'form' => 1, 'input' => 1, 'button' => 1, 'select' => 1,
            'option' => 1, 'textarea' => 1,
        ),

        // Formatting the rich-text editor produces. Anything else is unwrapped:
        // the tag goes, its content stays.
        'tags' => array(
            'p' => 1, 'br' => 1, 'div' => 1, 'span' => 1, 'b' => 1, 'strong' => 1,
            'i' => 1, 'em' => 1, 'u' => 1, 's' => 1, 'strike' => 1, 'del' => 1,
            'ins' => 1, 'sub' => 1, 'sup' => 1, 'small' => 1, 'mark' => 1, 'abbr' => 1,
            'cite' => 1, 'q' => 1, 'code' => 1, 'pre' => 1, 'blockquote' => 1,
            'h1' => 1, 'h2' => 1, 'h3' => 1, 'h4' => 1, 'h5' => 1, 'h6' => 1,
            'ul' => 1, 'ol' => 1, 'li' => 1, 'dl' => 1, 'dt' => 1, 'dd' => 1,
            'a' => 1, 'img' => 1, 'hr' => 1, 'font' => 1, 'center' => 1,
            'table' => 1, 'caption' => 1, 'thead' => 1, 'tbody' => 1, 'tfoot' => 1,
            'tr' => 1, 'td' => 1, 'th' => 1, 'colgroup' => 1, 'col' => 1,
        ),

        // Attributes kept on every allowed element. Event handlers, name and
        // data-* hooks are not on the list and so are removed. An id is kept
        // under a prefix of its own (_pg_rich_text_marks()), so a text never
        // takes a name the page's scripts use (DOM clobbering).
        'attributes' => array(
            'id' => 1,
            'class' => 1, 'style' => 1, 'title' => 1, 'dir' => 1, 'lang' => 1,
            'align' => 1, 'valign' => 1, 'width' => 1, 'height' => 1, 'border' => 1,
            'cellpadding' => 1, 'cellspacing' => 1, 'colspan' => 1, 'rowspan' => 1,
            'color' => 1, 'face' => 1, 'size' => 1, 'start' => 1, 'alt' => 1,
        ),

        // What one tag keeps besides those. href and src must pass
        // _pg_rich_text_url_is_safe(); the visitor profile writes rel itself.
        'tag_attributes' => array(
            'a'   => array('href' => 1, 'target' => 1, 'rel' => 1),
            'img' => array('src' => 1),
            'ol'  => array('type' => 1),
            'ul'  => array('type' => 1),
            'li'  => array('type' => 1),
        ),

        // The style properties visitor text keeps (_pg_rich_text_visitor_style()).
        'visitor_style_properties' => array(
            'color' => 1, 'background-color' => 1, 'font-family' => 1, 'font-size' => 1,
            'font-style' => 1, 'font-weight' => 1, 'font-variant' => 1, 'text-align' => 1,
            'text-decoration' => 1, 'text-decoration-line' => 1, 'text-decoration-color' => 1,
            'text-decoration-style' => 1, 'text-transform' => 1, 'text-indent' => 1,
            'line-height' => 1, 'vertical-align' => 1, 'margin-left' => 1, 'margin-right' => 1,
            'padding-left' => 1, 'padding-right' => 1, 'list-style-type' => 1, 'direction' => 1,
            'border' => 1, 'border-width' => 1, 'border-style' => 1, 'border-color' => 1,
            'border-collapse' => 1,
        ),

        // The schemes an address may use (_pg_rich_text_url_is_safe()).
        'url_schemes' => array('http' => 1, 'https' => 1, 'mailto' => 1, 'tel' => 1),
    );
}

/**
 * Reduce rich text that came from an untrusted browser to an allow-list of
 * harmless HTML.
 *
 * A WYSIWYG text area on a custom form or a product form is filled in by an
 * anonymous visitor or a shopper, and its value is stored with the form data
 * type "html" so that the screens print it verbatim: the public form item and
 * list views, the confirmation screen, the order screens in the panel, printed
 * orders and receipts. Nothing a visitor typed may run there. The filter keeps
 * the formatting the editor produces (paragraphs, inline styling, lists,
 * tables, links, images) and removes everything that can execute or load
 * code: script-like elements, event handler attributes, javascript:/data:
 * URLs and CSS that pulls in resources.
 *
 * The markup is parsed and re-serialised, so entity-encoded tricks
 * (`&#106;avascript:`) are judged on their decoded form. The filter runs both
 * when a value is stored and when a stored value is printed unescaped, so
 * records saved before it existed are covered as well.
 *
 * Two profiles share that allow-list. 'staff' (panel screens, a record the
 * team wrote: pg_record_rich_text_profile()) keeps it as it is. 'visitor',
 * the default and the profile for anything else printed on the site, also
 * removes what can restyle or cover the page or call out of it: the class
 * attribute, every style property that is not plain text formatting, images
 * outside the site, and it marks the links that lead out of the site as user
 * content (rel="nofollow ugc noopener"); a link inside the site has no rel.
 * An unknown profile is treated as 'visitor'.
 *
 * A mark (the editor's Anchor button, an old <a name>, an id typed in the
 * source) is printed as id="t-<name>" by both, and the links to it inside
 * the same text follow (_pg_rich_text_marks()). 'editor' is the staff
 * allow-list with marks and their links as typed: for a text that goes into
 * the staff's editor or is stored by them, never for one that is printed.
 *
 * $removed, when passed, is filled with what was taken out, by name and
 * count, never the removed text itself: 'tags' (tag => count: dropped with
 * their content or unwrapped), 'attributes' (attribute => count; a style
 * that lost some of its declarations counts as style) and 'images' (the
 * images outside the site). A link's rel is not counted.
 */
function pg_sanitize_rich_text($content, $profile = 'visitor', &$removed = null)
{
    $content = (string) $content;

    $removed = array('tags' => array(), 'attributes' => array(), 'images' => 0);

    if (trim($content) === '') {
        return $content;
    }

    // Without ext/dom the markup cannot be parsed reliably, so it is reduced
    // to escaped text instead of being trusted.
    if (!class_exists('DOMDocument')) {
        return h(strip_tags($content));
    }

    $previous_setting = libxml_use_internal_errors(true);
    $document = new DOMDocument('1.0', 'UTF-8');
    // The processing instruction tells libxml the bytes are UTF-8; the
    // wrapper keeps leading text out of the implied <p> the parser would
    // otherwise add.
    $loaded = $document->loadHTML('<?xml encoding="UTF-8"><html><body><div>' . $content . '</div></body></html>', LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previous_setting);

    $body = $loaded ? $document->getElementsByTagName('body')->item(0) : null;

    if (!$body) {
        return h(strip_tags($content));
    }

    $wrapper = $body->firstChild;
    _pg_sanitize_rich_text_children($body, ($profile !== 'staff') && ($profile !== 'editor'), $removed);

    if ($profile !== 'editor') {
        _pg_rich_text_marks($body, $removed);
    }

    // A stray closing tag in the input ends the wrapper early and leaves the
    // rest as siblings of it; both parts are kept.
    $output = '';

    foreach ($body->childNodes as $node) {
        if ($wrapper && $node->isSameNode($wrapper)) {
            foreach ($wrapper->childNodes as $child) {
                $output .= pg_dom_html($child);
            }
        } else {
            $output .= pg_dom_html($node);
        }
    }

    // libxml percent-encodes a link's name and address; the staff's editor
    // gets a mark and the links to it back in the letters they were typed in.
    if ($profile === 'editor') {
        $output = _pg_rich_text_rewrite_names($output, function ($attribute, $value) {
            if (($attribute === 'id') || (($attribute === 'href') && (substr($value, 0, 1) !== '#'))) {
                return $value;
            }

            $typed = rawurldecode(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            return (preg_match('//u', $typed) === 1) ? htmlspecialchars($typed, ENT_COMPAT, 'UTF-8') : $value;
        });
    }

    // libxml percent-encodes the {path} placeholder that
    // prepare_rich_text_editor_content_for_input() writes at the front of
    // an address; the placeholder has to survive so the path is restored on
    // output.
    return str_replace(array('href="%7Bpath%7D', 'src="%7Bpath%7D'), array('href="{path}', 'src="{path}'), $output);
}

// Walk one level of the tree for pg_sanitize_rich_text() and recurse into the
// elements that stay. $visitor applies the visitor profile on top of the
// shared allow-list. $removed counts what goes (pg_sanitize_rich_text()).
function _pg_sanitize_rich_text_children($parent, $visitor = true, &$removed = null)
{
    if (!is_array($removed)) {
        $removed = array('tags' => array(), 'attributes' => array(), 'images' => 0);
    }

    static $rules = null;

    if ($rules === null) {
        $rules = pg_rich_text_allow_list();
    }

    $dropped_tags = $rules['dropped_tags'];
    $allowed_tags = $rules['tags'];
    $allowed_attributes = $rules['attributes'];

    // The live child list shifts while nodes are removed, so a copy is walked.
    $children = array();

    foreach ($parent->childNodes as $child) {
        $children[] = $child;
    }

    foreach ($children as $child) {
        if ($child->nodeType != XML_ELEMENT_NODE) {
            // Text stays; comments, CDATA and processing instructions go.
            if ($child->nodeType != XML_TEXT_NODE) {
                $parent->removeChild($child);
            }

            continue;
        }

        $tag = strtolower($child->nodeName);

        if (isset($dropped_tags[$tag])) {
            $removed['tags'][$tag] = (isset($removed['tags'][$tag]) ? $removed['tags'][$tag] : 0) + 1;
            $parent->removeChild($child);
            continue;
        }

        if (!isset($allowed_tags[$tag])) {
            $removed['tags'][$tag] = (isset($removed['tags'][$tag]) ? $removed['tags'][$tag] : 0) + 1;
            _pg_sanitize_rich_text_children($child, $visitor, $removed);

            while ($child->firstChild) {
                $parent->insertBefore($child->firstChild, $child);
            }

            $parent->removeChild($child);
            continue;
        }

        // An outside image tells another server who read the text and when.
        if ($visitor && ($tag == 'img')
            && !_pg_rich_text_image_is_local($child->getAttribute('src'), defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '')) {
            $removed['images']++;
            $parent->removeChild($child);
            continue;
        }

        $attributes = array();

        foreach ($child->attributes as $attribute) {
            $attributes[] = $attribute;
        }

        foreach ($attributes as $attribute) {
            $name = strtolower($attribute->name);
            $value = (string) $attribute->value;
            $keep = false;
            // A visitor's link has no rel of its own: one that leads out gets
            // it below.
            $counted = !(($name == 'rel') && ($tag == 'a') && $visitor);

            if ($visitor && (($name == 'class') || (($name == 'rel') && ($tag == 'a')))) {
                $keep = false;
            } elseif ($visitor && ($name == 'style')) {
                $sent = _pg_rich_text_declaration_count($value);
                $value = _pg_rich_text_style_is_safe($value) ? _pg_rich_text_visitor_style($value) : '';
                $keep = ($value !== '');

                if ($keep) {
                    $attribute->value = $value;

                    // Some declarations went: the style counts as narrowed.
                    if (_pg_rich_text_declaration_count($value) < $sent) {
                        $removed['attributes']['style'] = (isset($removed['attributes']['style']) ? $removed['attributes']['style'] : 0) + 1;
                    }
                }
            } elseif (($name == 'id') || (($name == 'name') && ($tag == 'a'))) {
                // The name of a mark; _pg_rich_text_marks() writes its printed form.
                $keep = (pg_rich_text_mark_name($value) !== '');
            } elseif (isset($allowed_attributes[$name])) {
                $keep = ($name != 'style') || _pg_rich_text_style_is_safe($value);
            } elseif (isset($rules['tag_attributes'][$tag][$name])) {
                $keep = (($name != 'href') && ($name != 'src')) || _pg_rich_text_url_is_safe($value);
            }

            if (!$keep) {
                if ($counted) {
                    $removed['attributes'][$name] = (isset($removed['attributes'][$name]) ? $removed['attributes'][$name] : 0) + 1;
                }

                $child->removeAttributeNode($attribute);
            }
        }

        if ($visitor && ($tag == 'a')
            && _pg_rich_text_link_leads_out($child->getAttribute('href'), defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '')) {
            $child->setAttribute('rel', 'nofollow ugc noopener');
        }

        _pg_sanitize_rich_text_children($child, $visitor, $removed);
    }
}

/**
 * The one form of a mark's name, for the mark, for the links to it and for
 * an address that names it: letters and digits of every alphabet, "-" and
 * "_", any run of other characters one "-", at most 100 characters. The
 * prefix a printed mark carries is taken off, so a text filtered twice reads
 * the same. '' for a name without a letter or a digit. cleanName() in
 * assets/js/pg_text_marks.js is its twin. Pure.
 *
 * @param string $name
 * @return string
 */
function pg_rich_text_mark_name($name)
{
    $name = rawurldecode((string) $name);

    if (preg_match('//u', $name) !== 1) {
        return '';
    }

    // One letter typed in two ways (a composed and a decomposed one) is one
    // name; without ext/intl each stays as typed.
    if (class_exists('Normalizer')) {
        $composed = Normalizer::normalize($name, Normalizer::FORM_C);
        $name = is_string($composed) ? $composed : $name;
    }

    $name = preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $name);
    $name = preg_replace('/[^\p{L}\p{M}\p{N}_-]+/u', '-', (string) $name);
    $name = preg_replace('/^t-(?=.*[\p{L}\p{N}])/u', '', (string) $name);

    if (!preg_match('/^.{0,99}[\p{L}\p{N}]/u', (string) $name)) {
        return '';
    }

    return preg_replace('/^(.{100}).*$/u', '$1', $name);
}

// The marks of a filtered text in their printed form: the first element of a
// name gets id="t-<name>", a later one of the same name loses it, and a link
// inside the text that names a mark follows. A link to anything the text does
// not hold is left as typed. $removed counts the names that went.
function _pg_rich_text_marks($body, &$removed)
{
    $elements = array();

    // The live list is copied before attributes change.
    foreach ($body->getElementsByTagName('*') as $element) {
        $elements[] = $element;
    }

    $marks = array();
    $other_names = array();

    foreach ($elements as $element) {
        if (!$element->hasAttribute('id') && !$element->hasAttribute('name')) {
            continue;
        }

        $id = pg_rich_text_mark_name($element->getAttribute('id'));
        $name = pg_rich_text_mark_name($element->getAttribute('name'));
        $mark = ($id !== '') ? $id : $name;
        $element->removeAttribute('id');
        $element->removeAttribute('name');

        if (($mark === '') || isset($marks['#' . $mark])) {
            $removed['attributes']['id'] = (isset($removed['attributes']['id']) ? $removed['attributes']['id'] : 0) + 1;
            continue;
        }

        $marks['#' . $mark] = $mark;
        $element->setAttribute('id', 't-' . $mark);

        if (($name !== '') && ($name !== $mark) && !isset($other_names['#' . $name])) {
            $other_names['#' . $name] = $mark;
        }
    }

    // A mark whose id and name differ is reached by both.
    $marks += $other_names;

    foreach ($marks ? $elements : array() as $element) {
        $href = ($element->nodeName === 'a') ? trim($element->getAttribute('href')) : '';

        if (($href === '') || ($href[0] !== '#')) {
            continue;
        }

        $name = '#' . pg_rich_text_mark_name(substr($href, 1));

        if (isset($marks[$name])) {
            $element->setAttribute('href', '#t-' . $marks[$name]);
        }
    }
}

/**
 * A text printed by pg_sanitize_rich_text() with the names of its marks as
 * they are typed: the prefix off the marks and off the links to them. For a
 * text changed where it is shown and stored from there. Pure.
 *
 * @param string $html
 * @return string
 */
function pg_rich_text_marks_typed($html)
{
    $html = (string) $html;

    $marks = array();

    _pg_rich_text_rewrite_names($html, function ($attribute, $value) use (&$marks) {
        if (($attribute === 'id') && (strncmp($value, 't-', 2) === 0)) {
            $marks['#' . $value] = substr($value, 2);
        }

        return $value;
    });

    return !$marks ? $html : _pg_rich_text_rewrite_names($html, function ($attribute, $value) use ($marks) {
        // libxml percent-encodes the address of a link.
        $name = ($attribute === 'href') ? rawurldecode($value) : '#' . $value;

        if (($attribute === 'name') || !isset($marks[$name])) {
            return $value;
        }

        return (($attribute === 'href') ? '#' : '') . $marks[$name];
    });
}

/**
 * Rewrites the id, name and href values of a text the filter wrote. Every tag
 * is read attribute by attribute, so what looks like one of them inside the
 * value of another attribute is not taken for one. Only a value in double
 * quotes is handed over, and $rewrite answers with a value escaped for them.
 *
 * @param string   $html
 * @param callable $rewrite function ($attribute, $value): the new value
 * @return string
 */
function _pg_rich_text_rewrite_names($html, $rewrite)
{
    $attribute = '\s+([^\s"\'<>\/=]++)(?:=(?:"([^"]*+)"|\'[^\']*+\'))?+';

    $written = preg_replace_callback('/<[a-z][a-z0-9]*+(?:' . $attribute . ')++/i', function ($tag) use ($attribute, $rewrite) {
        return preg_replace_callback('/' . $attribute . '/', function ($found) use ($rewrite) {
            if (!isset($found[2]) || !in_array($found[1], array('id', 'name', 'href'), true)) {
                return $found[0];
            }

            return ' ' . $found[1] . '="' . $rewrite($found[1], $found[2]) . '"';
        }, $tag[0]);
    }, $html);

    return is_string($written) ? $written : $html;
}

/**
 * The script that leads an address naming #name to the mark of a text
 * (assets/js/pg_text_marks.js), for a page that prints one; any other page
 * gets nothing. Asked in the page's last pass (pg_tr_finalize()), once every
 * widget, region and shared component is drawn in.
 *
 * @param string      $content page HTML
 * @param string|null $src     the script's address; null builds it from the
 *                             software directory and the file's time
 * @return string
 */
function pg_rich_text_marks_inject($content, $src = null)
{
    if ((strpos($content, ' id="t-') === false)
        || !preg_match('/<[a-z][^<>]*\sid="t-[^"]/i', $content)
        || (strpos($content, '/assets/js/pg_text_marks.js') !== false)) {
        return $content;
    }

    if ($src === null) {
        $src = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_text_marks.js?v='
             . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_text_marks.js');
    }

    $file = '<script src="' . h($src) . '" defer></script>' . "\n";

    // The last </body>: an earlier one can belong to markup the page shows
    // as text or carries in an attribute.
    $body = strripos($content, '</body>');

    return ($body !== false) ? substr_replace($content, $file, $body, 0) : $content . $file;
}

// The declarations of a style attribute that have a property and a value.
function _pg_rich_text_declaration_count($style)
{
    $count = 0;

    foreach (explode(';', preg_replace('/\/\*.*?\*\//s', '', (string) $style)) as $declaration) {
        $colon = strpos($declaration, ':');

        if (($colon !== false) && (trim(substr($declaration, 0, $colon)) !== '') && (trim(substr($declaration, $colon + 1)) !== '')) {
            $count++;
        }
    }

    return $count;
}

// The style declarations a visitor's text keeps: text formatting and the
// editor's indent. Position, z-index, display, sizes and the rest of layout
// are dropped, and so are negative lengths and viewport units, which move
// or stretch text over the rest of the page. Returns the declarations that
// stay, or '' when none do.
function _pg_rich_text_visitor_style($style)
{
    static $allowed_properties = null;

    if ($allowed_properties === null) {
        $allowed_properties = pg_rich_text_allow_list();
        $allowed_properties = $allowed_properties['visitor_style_properties'];
    }

    $kept = array();

    foreach (explode(';', preg_replace('/\/\*.*?\*\//s', '', (string) $style)) as $declaration) {
        $colon = strpos($declaration, ':');

        if ($colon === false) {
            continue;
        }

        $property = strtolower(trim(substr($declaration, 0, $colon)));
        $value = trim(substr($declaration, $colon + 1));

        if (!isset($allowed_properties[$property])
            || ($value === '')
            || !preg_match('/^[a-z0-9#%.,\s\'"()-]+$/i', $value)
            || preg_match('/(^|[\s(,])-[\d.]/', $value)
            || preg_match('/\d(vw|vh|vmin|vmax)\b/i', $value)) {
            continue;
        }

        $kept[] = $property . ':' . $value;
    }

    return implode('; ', $kept);
}

// Whether a visitor's image address stays on the site: a relative address
// (the {path} placeholder included), or http(s) on $host (HOSTNAME_SETTING, never the
// request's Host header). A protocol-relative address, an address with user
// information and every other scheme are outside.
function _pg_rich_text_image_is_local($src, $host)
{
    $probe = html_entity_decode((string) $src, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $probe = strtolower(preg_replace('/[\x00-\x20\x7f]+/', '', $probe));

    // Page output replaces every {path} with the site path, which starts and
    // ends with a slash, so the address is judged as the browser will get it:
    // "{path}/host/a.png" or "/{path}host/a.png" is "//host/a.png". The
    // sanitizer turns libxml's percent-encoded placeholder back into {path},
    // so that spelling counts too.
    $probe = str_replace(array('{path}', '%7bpath%7d'), '/', $probe);

    if ($probe === '') {
        return false;
    }

    // Browsers read a backslash as a slash, so "/\host" is "//host".
    if (preg_match('~^[/\\\\]{2}~', $probe)) {
        return false;
    }

    $colon = strpos($probe, ':');

    if (($colon === false) || (strcspn($probe, '/?#') < $colon)) {
        return true;
    }

    if (!in_array(substr($probe, 0, $colon), array('http', 'https'), true)) {
        return false;
    }

    $parts = parse_url($probe);
    $host = strtolower(preg_replace('/:\d+$/', '', trim((string) $host)));

    return ($host !== '')
        && is_array($parts)
        && !isset($parts['user'])
        && isset($parts['host'])
        && ($parts['host'] === $host);
}

// Whether a link leads to another site, judged as a visitor's image address
// is (_pg_rich_text_image_is_local()). A link without an address (a mark), one
// to a mark of the page, an e-mail address and a phone number lead to none.
function _pg_rich_text_link_leads_out($href, $host)
{
    $probe = html_entity_decode((string) $href, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $probe = strtolower(preg_replace('/[\x00-\x20\x7f]+/', '', $probe));

    if (($probe === '') || (strpos($probe, 'mailto:') === 0) || (strpos($probe, 'tel:') === 0)) {
        return false;
    }

    return !_pg_rich_text_image_is_local($href, $host);
}

// A link or image address may be relative, a {path} placeholder, or use one
// of the schemes a browser only navigates with. Every other scheme
// (javascript:, data:, vbscript:, ...) is rejected. Browsers skip control
// characters and whitespace while reading the scheme, so they are skipped
// here before the check; HTML5 entities the parser left in place (&colon;)
// are decoded for the same reason.
function _pg_rich_text_url_is_safe($url)
{
    $probe = html_entity_decode((string) $url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $probe = strtolower(preg_replace('/[\x00-\x20\x7f]+/', '', $probe));

    if (($probe === '') || (strpos($probe, '{path}') === 0)) {
        return true;
    }

    $colon = strpos($probe, ':');

    // No scheme at all, or the colon belongs to the path or query part.
    if (($colon === false) || (strcspn($probe, '/?#') < $colon)) {
        return true;
    }

    $rules = pg_rich_text_allow_list();

    return isset($rules['url_schemes'][substr($probe, 0, $colon)]);
}

// Inline styles from the editor are colours, alignment and sizes. Anything
// that can run code or fetch a resource from a style (legacy expression()
// and behavior, bindings, url(), @import) is dropped; escapes and comments
// are removed first because they can hide those words.
function _pg_rich_text_style_is_safe($style)
{
    $probe = preg_replace('/\/\*.*?\*\//s', '', (string) $style);
    $probe = strtolower(preg_replace('/[\x00-\x20\x7f]+/', '', $probe));

    if (strpos($probe, '\\') !== false) {
        return false;
    }

    foreach (array('expression', 'behavior', 'binding', 'url(', '@import', 'javascript', 'vbscript') as $needle) {
        if (strpos($probe, $needle) !== false) {
            return false;
        }
    }

    return true;
}
/**
 * Flatten WYSIWYG rich text into inline-safe HTML.
 *
 * Fields edited through the rich-text editor (products.out_of_stock_message,
 * details, …) are stored block-wrapped: `<p>Sorry, this item…</p>`. A system
 * widget binds those values into whatever element the designer chose, and that
 * element is very often a <p> — the starter trees use content/paragraph nodes.
 *
 * `<p>` inside `<p>` is illegal HTML. The browser does not nest it; it CLOSES
 * the outer paragraph at the inner opening tag and re-opens an empty one at the
 * stray `</p>`. One bound element therefore becomes three DOM nodes: an empty
 * shell that still carries the designer's classes, the orphaned message, and a
 * trailing empty paragraph. On a plain product the shell collapses (the
 * `[data-pg-bind]:empty` rule hides it) and only the orphan shows. On a variant
 * product pg_civ_variants.js then writes the message into the shell as well —
 * and the visitor sees the same sentence twice, once boxed and once bare.
 *
 * Stripping the block wrappers at the source keeps the value legal inside any
 * host element while preserving the operator's inline emphasis. Consecutive
 * blocks become <br> so multi-paragraph copy stays readable.
 */
function _pg_rich_text_to_inline($html)
{
    $html = (string)$html;
    if ($html === '') return '';

    // Block boundaries become line breaks before the tags are removed, so
    // "<p>A</p><p>B</p>" reads as "A<br>B" rather than "AB".
    $html = preg_replace('~</(?:p|div|h[1-6]|li|tr|blockquote)>\s*~i', '<br>', $html);
    $html = preg_replace('~<br\s*/?>\s*<br\s*/?>~i', '<br>', $html);

    // Keep inline formatting the operator may rely on; drop everything that
    // carries its own box.
    $html = strip_tags($html, '<a><b><strong><i><em><u><s><small><span><br><sup><sub><code>');

    // A single trailing <br> is an artefact of the last closing block tag.
    $html = preg_replace('~(?:\s|<br\s*/?>)+$~i', '', $html);
    $html = preg_replace('~^(?:\s|<br\s*/?>)+~i', '', $html);

    return trim($html);
}

// create function that will replace the {path} placeholder with the actual path so that the content works correctly
// in the rich-text editor
function prepare_rich_text_editor_content_for_output($content)
{
    $content = str_replace('href="{path}', 'href="' . PATH, $content);
    $content = str_replace('src="{path}', 'src="' . PATH, $content);
    $content = str_replace('value="{path}', 'value="' . PATH, $content);
    return $content;
}
