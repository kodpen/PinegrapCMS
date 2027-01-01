<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: The control panel shell: header, footer, menu, toolbar, page shell, licence check, asset versioning.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The ?v= of a local file's address. A file of its own: get_file.php loads it
// without the rest.
require_once(__DIR__ . '/asset_version.php');


/**
 * The documentation address for a screen, or '' where help is not offered.
 *
 * A private-labelled site carries no Pinegrap links, help included. The table
 * of screens and the lookup are in get_help_url.php, which is only loaded
 * here, so the requests that draw no header never read it.
 *
 * @param array $properties topic and/or screen, see get_help_url()
 * @return string
 */
function pg_help_url($properties = array())
{
    if (defined('PRIVATE_LABEL') && PRIVATE_LABEL == true) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/get_help_url.php');

    if (!is_array($properties)) {
        $properties = array();
    }

    $properties['languageinfo'] = lang(array('info' => ''));

    return get_help_url($properties);
}


/**
 * The head every panel screen shares: the theme, the libraries and
 * backend.src.js.
 *
 * $help_topic is the "page#anchor" a screen names for its help through
 * output_header()'s 'help' property; '' looks the screen up by its script.
 *
 * Every screen is told where the code editor is (window.pgCodeEditorConfig,
 * two addresses); its script is fetched by window.pgCodeEditorUse()
 * (backend.src.js) the first time a code field is drawn.
 */
function output_control_panel_header_includes($help_topic = '')
{
    $help_url = pg_help_url(array('topic' => (string) $help_topic));

    // Read once a request: a panel screen that built its header and then
    // stopped with output_error() asks for the panel's frame a second time
    // (pg_error_panel_screen()), and a second define() is a warning.
    if (defined('DB_CONNECTED') && !defined('CUSTOM_CSS')) {
        $query = "SELECT custom_css FROM config";
        $result = mysqli_query(db::$con, $query) or pg_db_failed();
        $row = mysqli_fetch_assoc($result);
        define('CUSTOM_CSS', $row['custom_css']);
    }

    if (!defined('CONTROL_PANEL_STYLESHEET_URL')) {
        define('CONTROL_PANEL_STYLESHEET_URL', pg_default_control_panel_stylesheet_url());
    }
    if (!defined('CUSTOM_CSS')) {
        define('CUSTOM_CSS', '');
    }

    // Strings the panel scripts (backend.src.js, via lang() / pgLang()) ask
    // for at run time. Every key must also exist in the language file; the
    // client falls back to the English key when an entry is missing.
    $translate = array(
        'No data available in table' => lang('No data available in table'),
        'Query failed.' => lang('Query failed.'),
        // An open form whose record an assistant changed (pg_record_follow.js).
        'This record has changed.' => lang('This record has changed.'),
        'This record has changed. The screen shows the new values.' => lang('This record has changed. The screen shows the new values.'),
        'This record was deleted or put in the Recycle Bin.' => lang('This record was deleted or put in the Recycle Bin.'),
        'Reload' => lang('Reload'),
        'Hold, move and reposition' => lang('Hold, move and reposition'),
        'Pin' => lang('Pin'),
        'Remove' => lang('Remove'),
        // A picture tile of the product screens (pgPicsTile()).
        'Move photo' => lang('Move photo'),
        'Picture menu' => lang('Picture menu'),
        'Address' => lang('Address'),
        'Field to set' => lang('Field to set'),
        'New value' => lang('New value'),
        'Close' => lang('Close'),
        // The card of a call ringing the person (assets/js/pg_call_ring.js).
        'Decline' => lang('Decline'),
        'Accept' => lang('Accept'),
        // A missed call's row in the bell (pg_bell_row()).
        'Call back' => lang('Call back'),
        'Unpin' => lang('Unpin'),
        'Mark as unread' => lang('Mark as unread'),
        'Mark as read' => lang('Mark as read'),
        'Mark all as read' => lang('Mark all as read'),
        '{var:1} new' => lang('{var:1} new'),
        'Remove this notification' => lang('Remove this notification'),
        'Delete All Notifications' => lang('Delete All Notifications'),
        'Unlimited' => lang('Unlimited'),
        'Unpin this Link' => lang('Unpin this Link'),
        'Pin this Link' => lang('Pin this Link'),
        'The maximum link pin limit has been reached. Remove one to pin a new one.' => lang('The maximum link pin limit has been reached. Remove one to pin a new one.'),
        'Please Wait' => lang('Please Wait'),
        'Shop' => lang('Shop'),
        'Accounting' => lang('Accounting'),
        'Content' => lang('Content'),
        'Team' => lang('Team'),
        'System' => lang('System'),
        'Reply' => lang('Reply'),
        'Show' => lang('Show'),
        'Approve' => lang('Approve'),
        'Try again' => lang('Try again'),
        'Mark as done' => lang('Mark as done'),
        'Today' => lang('Today'),
        'Yesterday' => lang('Yesterday'),
        'Earlier' => lang('Earlier'),
        'More actions' => lang('More actions'),
        'Show {var:1} more' => lang('Show {var:1} more'),
        'Hide' => lang('Hide'),
        'Join' => lang('Join'),
        'Add Page' => lang('Add Page'),
        'Add Product' => lang('Add Product'),
        'Files' => lang('Files'),
        'Pages' => lang('Pages'),
        'Products' => lang('Products'),
        'An error occurred.' => lang('An error occurred.'),
        'Product Groups' => lang('Product Groups'),
        'Add Offer' => lang('Add Offer'),
        'Settings' => lang('Settings'),
        'Menus' => lang('Menus'),
        'Calendars' => lang('Calendars'),
        'Email Campaigns' => lang('Email Campaigns'),
        'Design Files' => lang('Design Files'),
        'Styles' => lang('Styles'),
        'Users' => lang('Users'),
        'Contacts' => lang('Contacts'),
        'Common Regions' => lang('Common Regions'),
        'Login Regions' => lang('Login Regions'),
        'Short Links' => lang('Short Links'),
        'Search...' => lang('Search...'),
        'Load More' => lang('Load More'),
        // The panel's search box (assets/js/pg_panel_search.js).
        'Search' => lang('Search'),
        '↑ ↓ to move, Enter to open, Esc to close' => lang('↑ ↓ to move, Enter to open, Esc to close'),
        '{var:1} found' => lang('{var:1} found'),
        'Searching…' => lang('Searching…'),
        'Show all ({var:1})' => lang('Show all ({var:1})'),
        'Type for results' => lang('Type for results'),
        'Screens and settings' => lang('Screens and settings'),
        'Best matches' => lang('Best matches'),
        'No Search Result' => lang('No Search Result'),
        'The picker is not loaded on this screen.' => lang('The picker is not loaded on this screen.'),
        'No text yet. Aim for {var:1} to {var:2} characters.' => lang('No text yet. Aim for {var:1} to {var:2} characters.'),
        '{var:1} characters, too short. Aim for {var:2} to {var:3}.' => lang('{var:1} characters, too short. Aim for {var:2} to {var:3}.'),
        '{var:1} characters, good length. Aim for {var:2} to {var:3}.' => lang('{var:1} characters, good length. Aim for {var:2} to {var:3}.'),
        '{var:1} characters, too long. Aim for {var:2} to {var:3}.' => lang('{var:1} characters, too long. Aim for {var:2} to {var:3}.'),
        'A wide letter (Chinese, Japanese, Korean) counts as two, and so do most emoji.' => lang('A wide letter (Chinese, Japanese, Korean) counts as two, and so do most emoji.'),
        '{var:1} characters' => lang('{var:1} characters'),
        '{var:1} to {var:2} reads best' => lang('{var:1} to {var:2} reads best'),
        'WARNING: The selected {var}(s) will be opted-in.' => lang('WARNING: The selected {var}(s) will be opted-in.'),
        'WARNING: The selected {var}(s) will be opted-out.' => lang('WARNING: The selected {var}(s) will be opted-out.'),
        'WARNING: The selected duplicate {var}(s) will be merged together.' => lang('WARNING: The selected duplicate {var}(s) will be merged together.'),
        'WARNING: The selected {var}(s) will be permanently deleted.' => lang('WARNING: The selected {var}(s) will be permanently deleted.'),
        'Loading...' => lang('Loading...'),
        'System Fields' => lang('System Fields'),
        'Reference Code' => lang('Reference Code'),
        'Form Fields' => lang('Form Fields'),
        'Current Date' => lang('Current Date'),
        'Current Date & Time' => lang('Current Date & Time'),
        'Day(s) Ago' => lang('Day(s) Ago'),
        'day(s)' => lang('day(s)'),
        'Field' => lang('Field'),
        'Operator' => lang('Operator'),
        'Value' => lang('Value'),
        'Dynamic Value' => lang('Dynamic Value'),
        'Filter {var:1}' => lang('Filter {var:1}'),
        'Delete filter' => lang('Delete filter'),
        '(incompatible — choose again)' => lang('(incompatible — choose again)'),
        'This field is not in the form, so no record is shown. Choose the field again.' => lang('This field is not in the form, so no record is shown. Choose the field again.'),
        'This operator is not known, so no record is shown. Choose the operator again.' => lang('This operator is not known, so no record is shown. Choose the operator again.'),
        'Current Time' => lang('Current Time'),
        'Viewer' => lang('Viewer'),
        'Viewer\'s E-mail Address' => lang('Viewer\'s E-mail Address'),
        'Save & Continue' => lang('Save & Continue'),
        'Save' => lang('Save'),
        'Ad Region' => lang('Ad Region'),
        'Common Region' => lang('Common Region'),
        'Designer Region' => lang('Designer Region'),
        'Dynamic Region' => lang('Dynamic Region'),
        'Login Region' => lang('Login Region'),
        'Menu Region' => lang('Menu Region'),
        'Menu Sequence Region' => lang('Menu Sequence Region'),
        'System Region' => lang('System Region'),
        'Use Page' => lang('Use Page'),
        'Please select a region name.' => lang('Please select a region name.'),
        'Please add one "Use Page" system region before continuing.' => lang('Please add one "Use Page" system region before continuing.'),
        'Your browser does not support secure key generation. Please use a modern browser.' => lang('Your browser does not support secure key generation. Please use a modern browser.'),
        'An error occurred while generating the key. Please try again.' => lang('An error occurred while generating the key. Please try again.'),
        'Retry Backup' => lang('Retry Backup'),
        'Backing up' => lang('Backing up'),
        'Backup Builder Starting...' => lang('Backup Builder Starting...'),
        'Backup Manager' => lang('Backup Manager'),
        'Replace' => lang('Replace'),
        'The backup was not taken.' => lang('The backup was not taken.'),
        'This button is answered now. If the answer to the button you pressed just before has not come, press that button again.' => lang('This button is answered now. If the answer to the button you pressed just before has not come, press that button again.'),
        "The server's answer to the backup step could not be read ({var}). The server's PHP error log may say why." => lang("The server's answer to the backup step could not be read ({var}). The server's PHP error log may say why."),
        'Label Designer' => lang('Label Designer'),
        'Library not loaded.' => lang('Library not loaded.'),
        'Drag fields to canvas' => lang('Drag fields to canvas'),
        'Reset to Default' => lang('Reset to Default'),
        'Cancel' => lang('Cancel'),
        // The way out of a question before a cancellation (pgConfirm()).
        'Do Not Cancel' => lang('Do Not Cancel'),
        'Save Template' => lang('Save Template'),
        'SKU' => lang('SKU'),
        'Product Name' => lang('Product Name'),
        'Attributes' => lang('Attributes'),
        'Product Image' => lang('Product Image'),
        'Reset to default template?' => lang('Reset to default template?'),
        'Saving...' => lang('Saving...'),
        'Error saving template.' => lang('Error saving template.'),
        'Network error.' => lang('Network error.'),
        'Please allow pop-up windows for this site to print barcodes.' => lang('Please allow pop-up windows for this site to print barcodes.'),
        'Barcode preview' => lang('Barcode preview'),
        // The Label Designer's element kinds, fields and choices.
        'Barcode' => lang('Barcode'),
        'Rectangle' => lang('Rectangle'),
        'Price' => lang('Price'),
        'Unit price (e.g. per kg)' => lang('Unit price (e.g. per kg)'),
        'Left' => lang('Left'),
        'Center' => lang('Center'),
        'Right' => lang('Right'),
        'Normal' => lang('Normal'),
        'Bold' => lang('Bold'),
        'Image' => lang('Image'),
        'Add Text' => lang('Add Text'),
        'Add Rect' => lang('Add Rect'),
        'Add Image' => lang('Add Image'),
        'Rotate 90°' => lang('Rotate 90°'),
        'Bring to Front' => lang('Bring to Front'),
        'Send to Back' => lang('Send to Back'),
        'Delete' => lang('Delete'),
        // The shipping cut-off rows of the arrival date form.
        'Shipping Method' => lang('Shipping Method'),
        'Cut-off Date & Time' => lang('Cut-off Date & Time'),
        'Left (mm)' => lang('Left (mm)'),
        'Top (mm)' => lang('Top (mm)'),
        'Font size' => lang('Font size'),
        'Color' => lang('Color'),
        'Align' => lang('Align'),
        'Weight' => lang('Weight'),
        'Scroll X' => lang('Scroll X'),
        'Text' => lang('Text'),
        'Format' => lang('Format'),
        'Show text' => lang('Show text'),
        'Border color' => lang('Border color'),
        'Fill color' => lang('Fill color'),
        'Border width' => lang('Border width'),
        'Radius' => lang('Radius'),
        'Dynamic (changes per product)' => lang('Dynamic (changes per product)'),
        'Image URL / path' => lang('Image URL / path'),
        'e.g. uploads/logo.png' => lang('e.g. uploads/logo.png'),
        'Browse' => lang('Browse'),
        'Label Size' => lang('Label Size'),
        'Width (mm)' => lang('Width (mm)'),
        'Height (mm)' => lang('Height (mm)'),
        'Background' => lang('Background'),
        'The primary barcode element cannot be deleted.' => lang('The primary barcode element cannot be deleted.'),
        'Invalid barcode' => lang('Invalid barcode'),
        'Barcode value is required.' => lang('Barcode value is required.'),
        'Barcode saved.' => lang('Barcode saved.'),
        'Error.' => lang('Error.'),
        'Generating...' => lang('Generating...'),
        'Error generating barcode.' => lang('Error generating barcode.'),
        'Barcodes' => lang('Barcodes'),
        'No barcodes assigned to this product.' => lang('No barcodes assigned to this product.'),
        'Print' => lang('Print'),
        'Are you sure you want to delete the barcode for this product?' => lang('Are you sure you want to delete the barcode for this product?'),
        'Save a barcode first before printing.' => lang('Save a barcode first before printing.'),
        'Confirm' => lang('Confirm'),
        'OK' => lang('OK'),
        'Sort' => lang('Sort'),
        'Sort (Shift+click adds a level)' => lang('Sort (Shift+click adds a level)'),
        'Ascending' => lang('Ascending'),
        'Descending' => lang('Descending'),
        'The change could not be saved. Check the connection and try again.' => lang('The change could not be saved. Check the connection and try again.'),
    );

    // First in <head>, before any script an old browser might stop on.
    return '
    ' . pg_old_browser_notice() . '
    <script type="text/javascript">
        var path = "' . escape_javascript(PATH) . '",
            software_directory = "' . escape_javascript(SOFTWARE_DIRECTORY) . '",
            software_system_language = "' . escape_javascript(lang(array('info' => ''))) . '",
            software_token = "' . ($_SESSION['software']['token'] ?? '') . '",
            software_user = ' . (int) ($_SESSION['sessionuserid'] ?? 0) . ',
            software_user_role = ' . (defined('USER_ROLE') ? (int) USER_ROLE : 3) . ',
            software_backend_user = ' . (defined('USER_ROLE') ? 'true' : 'false') . ',
            software_user_manage_ecommerce = ' . ((defined('USER_MANAGE_ECOMMERCE') && USER_MANAGE_ECOMMERCE) ? 'true' : 'false') . ',
            software_update_check_needed = ' . ((defined('SOFTWARE_UPDATE_CHECK_NEEDED') && SOFTWARE_UPDATE_CHECK_NEEDED) ? 'true' : 'false') . ',
            help_url = "' . escape_javascript($help_url) . '",
            translate = ' . encode_json($translate) . ';
        ' . pg_site_dates_js() . '
        (function() {
          let storedTheme = null;
          // Reading localStorage throws where the browser refuses storage;
          // the page then follows the system.
          try { storedTheme = localStorage.getItem("pinegrap backend color scheme"); } catch (e) {}
          const prefersDark = window.matchMedia("(prefers-color-scheme: dark)").matches;
          const theme = (storedTheme && storedTheme !== "auto") ? storedTheme : (prefersDark ? "dark" : "light");
          document.documentElement.setAttribute("data-bs-theme", theme);
        })();
        // The removed AI Chat\'s talks kept in the browser are cleared.
        try { localStorage.removeItem("chat-page-sessions"); } catch (e) {}
    </script>
    ' . pg_light_draw_script() . '
    <style>@layer colors, config, root, reboot, layout, content, forms, components, vendor, custom, helpers, utilities;</style>
    <link rel="stylesheet" type="text/css" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/bootstrap-6/css/bootstrap.min.css?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/lib/bootstrap-6/css/bootstrap.min.css') . '"/>
    <style>@import url("' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/fonts/bootstrap-icons/bootstrap-icons.min.css?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/fonts/bootstrap-icons/bootstrap-icons.min.css') . '") layer(vendor);</style>
    <style>@import url("' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/fonts/material-icons/material-icons.css?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/fonts/material-icons/material-icons.css') . '") layer(vendor);</style>
    <script type="text/javascript" src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/Jquery/jquery.min.js"></script>
    <script type="module" src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_bs6_bridge.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_bs6_bridge.js') . '"></script>
    <script type="text/javascript" src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_typing.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_typing.js') . '"></script>
    <script type="text/javascript" src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_ui.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_ui.js') . '"></script>
    <script type="text/javascript" src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/lazy.min.js"></script>
    <script type="text/javascript" src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/multiselect-checkbox/jquery-multiselect-checkbox.min.js"></script>
    <script type="text/javascript" src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/Inputmask-5.x/jquery.inputmask.min.js"></script>
    <script type="text/javascript" src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/Inputmask-5.x/bindings/inputmask.binding.js"></script>
    <script>window.pgCodeEditorConfig = ' . pg_code_editor_json(pg_code_editor_urls()) . ';</script>
    ' . pg_control_panel_stylesheet_tags() . '
    ' . pg_js_bundle_tags('assets/js/backend.min.js', false) . '
    <style>' . pg_style_tag_css(CUSTOM_CSS) . '</style>';


}

/**
 * A classic script for <head>, before the stylesheets, that gives a browser
 * drawing with the processor alone the panel's light drawing: it puts
 * pg-light-draw on <html>, and the panel's sheets then draw no
 * backdrop-filter and no blurred layer (backend.src.css, pg_dash.src.css).
 *
 * Software drawing is read off WebGL: no context at all, or a renderer
 * named SwiftShader, llvmpipe or (Microsoft) Basic Render. The probe's
 * answer is kept in sessionStorage, so it runs once a browser session; the
 * probe's context is released at once. A person who asked for less
 * transparency (prefers-reduced-transparency: reduce) gets the same class,
 * read on every page and followed when it changes. A probe that throws
 * counts as a browser with a graphics card. ES5, no text, nothing fetched.
 *
 * @return string HTML: one <script> element
 */
function pg_light_draw_script()
{
    return <<<'PGLIGHTDRAW'
<script>
(function () {
    var root = document.documentElement;
    var key = 'pinegrap light draw';
    var soft = null;
    try {
        soft = window.sessionStorage.getItem(key);
    } catch (e) {
        soft = null;
    }
    if (soft !== '1' && soft !== '0') {
        soft = '0';
        try {
            var canvas = document.createElement('canvas');
            var gl = canvas.getContext('webgl') || canvas.getContext('experimental-webgl');
            if (!gl) {
                soft = '1';
            } else {
                var info = gl.getExtension('WEBGL_debug_renderer_info');
                var name = String(gl.getParameter(info ? info.UNMASKED_RENDERER_WEBGL : gl.RENDERER) || '');
                if (/swiftshader|llvmpipe|basic render/i.test(name)) {
                    soft = '1';
                }
                var lose = gl.getExtension('WEBGL_lose_context');
                if (lose) {
                    lose.loseContext();
                }
            }
        } catch (e) {
            soft = '0';
        }
        try {
            window.sessionStorage.setItem(key, soft);
        } catch (e) {
            // A private window without storage probes again on the next page.
        }
    }
    var less = window.matchMedia ? window.matchMedia('(prefers-reduced-transparency: reduce)') : null;
    function apply() {
        if (soft === '1' || (less && less.matches)) {
            root.classList.add('pg-light-draw');
        } else {
            root.classList.remove('pg-light-draw');
        }
    }
    apply();
    if (less) {
        if (less.addEventListener) {
            less.addEventListener('change', apply);
        } else if (less.addListener) {
            less.addListener(apply);
        }
    }
})();
</script>
PGLIGHTDRAW;
}

/**
 * A classic script for <head> that asks a browser too old for Bootstrap 6
 * to be updated. It tests CSS.supports() for light-dark(), :has() and
 * relative oklch() colours, which Bootstrap 6 and the panel stylesheet rely
 * on and which fail below Chrome/Edge 123, Firefox 128 and Safari 17.5; a
 * browser without CSS.supports() counts as old. Only then is a small bar
 * put at the bottom of the window, which its close button removes for the
 * rest of the browser session (sessionStorage). Nothing blocks the page,
 * nothing is fetched, and a page inside a frame shows no bar of its own.
 *
 * The script is ES5 so that the browsers it is for can run it. The bar has
 * its own fixed colours: the theme's colours are light-dark() values, which
 * such a browser cannot read. The texts go in as text nodes, written as JSON
 * with < > & ' " escaped, so no translation can close the script element.
 *
 * @param string $text  the notice, translated
 * @param string $close the close button's name, translated
 * @return string HTML: one <script> element, '' when a text is not UTF-8
 */
function pg_old_browser_notice_script($text, $close)
{
    $texts = json_encode(
        array('text' => (string) $text, 'close' => (string) $close),
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

    if (!is_string($texts)) {
        return '';
    }

    $script = <<<'PGOLDBROWSER'
<script>
(function () {
    var texts = PG_OLD_BROWSER_TEXTS;
    var supported = false;
    try {
        supported = !!(window.CSS && CSS.supports &&
            CSS.supports('color', 'light-dark(#000, #fff)') &&
            CSS.supports('selector(:has(*))') &&
            CSS.supports('color', 'oklch(from red l c h)'));
    } catch (e) {
        supported = false;
    }
    if (supported || (window.self !== window.top)) {
        return;
    }
    try {
        if (window.sessionStorage && (sessionStorage.getItem('pg-old-browser-notice') === '1')) {
            return;
        }
    } catch (e) {
    }
    function show() {
        if (!document.body || document.getElementById('pg-old-browser-notice')) {
            return;
        }
        var bar = document.createElement('div');
        var message = document.createElement('span');
        var button = document.createElement('button');
        bar.id = 'pg-old-browser-notice';
        bar.setAttribute('role', 'status');
        bar.style.cssText = 'position:fixed;left:12px;right:12px;bottom:12px;z-index:2147483000;max-width:40rem;margin:0 auto;'
            + 'display:flex;align-items:center;padding:6px 6px 6px 14px;border:1px solid #c99a00;border-radius:8px;'
            + 'background:#fff3cd;color:#3d2e00;box-shadow:0 4px 16px rgba(0,0,0,.25);'
            + 'font:14px/1.4 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;';
        message.style.cssText = 'flex:1 1 auto;';
        message.appendChild(document.createTextNode(texts.text));
        button.type = 'button';
        button.setAttribute('aria-label', texts.close);
        button.title = texts.close;
        button.style.cssText = 'flex:0 0 auto;margin-left:8px;min-width:32px;min-height:32px;padding:0 8px;border:0;'
            + 'border-radius:6px;background:transparent;color:inherit;font:inherit;font-size:20px;line-height:1;cursor:pointer;';
        button.appendChild(document.createTextNode(String.fromCharCode(215)));
        button.onclick = function () {
            try {
                sessionStorage.setItem('pg-old-browser-notice', '1');
            } catch (e) {
            }
            if (bar.parentNode) {
                bar.parentNode.removeChild(bar);
            }
        };
        bar.appendChild(message);
        bar.appendChild(button);
        document.body.appendChild(bar);
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', show);
    } else {
        show();
    }
})();
</script>
PGOLDBROWSER;

    return str_replace('PG_OLD_BROWSER_TEXTS', $texts, $script);
}

/**
 * The old browser notice as the panel head (output_control_panel_header_includes())
 * and the standalone screens that load Bootstrap 6 without it print it.
 *
 * @return string HTML
 */
function pg_old_browser_notice()
{
    return pg_old_browser_notice_script(
        lang('Your browser is out of date, so parts of this page may not look or work right. Please update your browser.'),
        lang('Close'));
}

/**
 * The main menu's "Chat" row (slot 30): the chat's own page,
 * conversations.php, with the conversations not yet read as its count.
 *
 * For any signed-in panel account while "Chat" is on. Chat must never break
 * a page: a missing module file, the master switch off or a database that
 * has not been upgraded give no row.
 *
 * @return array|null the row's options for output_menu() but its id, or null
 */
function pg_chat_menu_row()
{
    if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN) return null;
    if (!defined('CHAT_ENABLED') || !CHAT_ENABLED)     return null;
    if (!file_exists(PG_FUNCTIONS_DIR . '/chat.php'))  return null;

    require_once(PG_FUNCTIONS_DIR . '/chat.php');

    if (!function_exists('pg_chat_enabled') || !pg_chat_enabled()) return null;

    $unread = pg_chat_unread_total();

    return array(
        'href' => 'conversations.php',
        'menu_icon' => 'chat',
        'color_class' => 'workspace-color',
        'title' => 'Chat',
        'badge' => $unread,
        'badge_title' => lang(array('string' => '{var:1} unread conversation(s)', 'vars' => $unread)),
    );
}

/**
 * The Pinegrap wordmark, as inline SVG.
 *
 * Inline rather than an <img> so the gradient can read the theme's
 * --pg-logo-color-* variables and follow light/dark mode; each stop carries
 * its colour as the fallback for a page without the panel stylesheet. One
 * line drawn with round ends (stroke 22 here: the header and curtain sizes;
 * assets/images/pinegrap-wordmark.svg is the 18 master). The view box keeps
 * 100 units above the letters, as much as the descenders take below, so a
 * flex row centres the letters' height on the mascot beside them.
 *
 * $id_suffix keeps the gradient id unique when two copies are on the page
 * (header and loading curtain): duplicate ids resolve to the first element.
 */
function pg_logo_svg($id_suffix = '')
{
    $svg = <<<'PGLOGOSVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="-152 -100 958 375" role="img" aria-label="Pinegrap"><defs><linearGradient id="pgLogoGradient" gradientUnits="userSpaceOnUse" x1="-151" y1="0" x2="805" y2="0"><stop offset="0" style="stop-color:var(--pg-logo-color-1, #3D5AFE)"/><stop offset=".5" style="stop-color:var(--pg-logo-color-3, #B44DFF)"/><stop offset="1" style="stop-color:var(--pg-logo-color-2, #FF3D72)"/></linearGradient></defs><g fill="none" stroke="url(#pgLogoGradient)" stroke-width="22" stroke-linecap="round" stroke-linejoin="round"><path d="M-142 9V166"/><circle cx="-86" cy="65" r="56"/><path d="M12 54V146A20 20 0 0 0 52 146V98A44 44 0 0 1 140 98V146A20 20 0 0 0 180 146V110H292A56 56 0 0 0 180 110A56 56 0 0 0 276.3 148.9C293.9 130.7 325.9 126.3 333.9 124.5"/><circle cx="388" cy="110" r="56"/><path d="M444 54V236C444 262.6 421.5 266 416.5 266C394.5 266 388 245.8 388 240C388 232 389.6 223.9 408 215.7L454 195.2C463.4 191 488 175.9 488 146V89.5A35.5 35.5 0 0 1 523.5 54H588"/><circle cx="588" cy="110" r="56"/><path d="M644 54V146A20 20 0 0 0 684 146"/><path d="M684 54V266"/><circle cx="740" cy="110" r="56"/></g><circle cx="12" cy="12" r="14" fill="url(#pgLogoGradient)"/></svg>
PGLOGOSVG;

    if ($id_suffix !== '') {
        $svg = str_replace('pgLogoGradient', 'pgLogoGradient' . $id_suffix, $svg);
    }
    return $svg;
}

/**
 * The brand in the panel: the mascot's window and the wordmark beside it.
 *
 * The mascot is a 12-second muted loop (WebM, then MP4) over its still frame
 * as the poster. Nothing is downloaded until backend.js starts it
 * (pgLogoVideos()), which it does not do for reduced motion, a data saver or
 * a small device: those, and a browser that will not play it, keep the still
 * frame. The wordmark is pg_logo_svg(). A narrow place shows the mascot
 * alone: the header below md hides the wordmark in CSS
 * (.pinegrap-logo-word). The name stays in the hidden text for both.
 * Sizes live in backend.src.css.
 *
 * @param string $id_suffix passed to pg_logo_svg()
 * @return string HTML
 */
function pg_logo_markup($id_suffix = '')
{
    $images = ((defined('OUTPUT_PATH') && defined('OUTPUT_SOFTWARE_DIRECTORY')) ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY : '') . '/assets/images/';

    return '<span class="pinegrap-logo">'
        . '<video class="pinegrap-logo-mark" width="32" height="32" muted loop playsinline preload="none" disablepictureinpicture'
        . ' poster="' . h($images . 'pinegrap-mascot-still.webp') . '" aria-hidden="true" data-pg-logo-video>'
        . '<source src="' . h($images . 'pinegrap-mascot-loop.webm') . '" type="video/webm">'
        . '<source src="' . h($images . 'pinegrap-mascot-loop.mp4') . '" type="video/mp4">'
        . '<img src="' . h($images . 'pinegrap-mascot-still.webp') . '" width="32" height="32" alt="">'
        . '</video>'
        . '<span class="pinegrap-logo-word" aria-hidden="true">' . pg_logo_svg($id_suffix) . '</span>'
        . '<span class="visually-hidden">Pinegrap</span>'
        . '</span>';
}


/**
 * The loading curtain and the leaving bar.
 *
 * Arriving: an admin screen assembles itself in the browser — the grid
 * settles, the sidebar snaps into place, tables take their widths — and on a
 * slow page that half-built layout sliding sideways reads as a fault. The
 * curtain stays transparent for its first 120 ms and fades in over 100 ms, so
 * a screen that is ready by then shows nothing at all; a slower one is
 * covered until the document is ready and the curtain fades out in 100 ms.
 * A screen still building after that (the visual editor) sets
 * window.pgPreloaderHold and calls window.pgPreloaderDone() once painted;
 * only that curtain shows the mark in the middle.
 *
 * Leaving: no curtain. The old page stays visible; once a navigation has
 * been under way for 150 ms a thin bar runs across the top and the pointer
 * turns to "progress", and they stay until the page is gone (pagehide). No
 * timer or interaction takes them down while the navigation runs. A
 * navigation that never happens shows nothing: a cancelled confirm() never
 * navigates, a cancelled "unsaved changes" prompt is read back from the
 * beforeunload event, and an answer that turns out to be a download (it
 * carries the pg_download cookie, pg_download_marker_hook()) clears the bar
 * and tells the page (the event pg:file-came).
 *
 * Deliberately self-contained — markup, style hook and script arrive
 * together, right after <body>, so the curtain is up before any stylesheet or
 * script further down has had to load. If this script never runs, a CSS
 * animation hides the curtain after ten seconds.
 *
 * toolbar.php is excluded — it is the strip inside the frontend edit frame,
 * and a curtain over the site being edited would be the opposite of
 * reassuring.
 */
function pg_preloader_markup()
{
    $script = basename(isset($_SERVER['SCRIPT_NAME']) ? (string)$_SERVER['SCRIPT_NAME'] : '');
    if ($script === 'toolbar.php') {
        return '';
    }

    // The mark in the middle, drawn only by a held curtain (CSS). On a
    // private-label install there is no mark to show — the whole point of
    // that mode is that the software does not name itself — so those
    // screens get the three dots and nothing else.
    $mark = '';
    if (!defined('PRIVATE_LABEL') or !PRIVATE_LABEL) {
        $mark = '<span class="pg-preloader-logo">' . pg_logo_markup('-pl') . '</span>';
    }

    $session_url = (defined('OUTPUT_PATH') && defined('OUTPUT_SOFTWARE_DIRECTORY'))
        ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/session_state.php' : '';

    $markup = '<div id="pg-preloader" class="pg-preloader" aria-hidden="true" data-pg-session="' . h($session_url) . '" data-pg-view="' . h(pg_session_view_key()) . '">'
            . '<div class="pg-preloader-bar"><i></i></div>'
            . '<div class="pg-preloader-mark">' . $mark
            . '<div class="pg-preloader-dots"><i></i><i></i><i></i></div>'
            . '</div></div>'
            . '<div class="pg-leave-bar" aria-hidden="true"><i></i></div>'
            . '<style>html.pg-session-check body{visibility:hidden}</style>'
            . '<noscript><style>#pg-preloader{display:none !important;}</style></noscript>';

    return $markup . <<<'PGPRELOADER'

    <script>
    (function () {
        var host = document.getElementById('pg-preloader');
        if (!host) return;
        var root = document.documentElement;
        var timer = 0;

        function hide() {
            clearTimeout(timer);
            if (host.classList.contains('is-done')) return;
            // The arrival fade-in and the CSS failsafe are animations; taking
            // them off would snap the curtain to its resting opacity, so the
            // opacity it has reached is pinned first and then faded out from.
            // Getting here also proves the script ran, so the failsafe goes.
            host.style.opacity = getComputedStyle(host).opacity;
            host.style.animation = 'none';
            void host.offsetWidth;
            host.style.opacity = '';
            host.classList.add('is-done');
        }

        window.pgPreloaderDone = hide;

        if (window.pgPreloaderHold) {
            host.classList.add('is-hold');
        } else if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', hide);
        } else {
            hide();
        }
        timer = setTimeout(hide, 9000);

        /* ── On the way out ──────────────────────────────────────────── */
        var wait = 0, poll = 0, started = 0, unload = null, skipUntil = 0;
        var cookie = /(?:^|;\s*)pg_download=/;

        function dropMarker() {
            if (cookie.test(document.cookie)) {
                document.cookie = 'pg_download=; Max-Age=0; Path=/; SameSite=Lax';
                return true;
            }
            return false;
        }
        function settle() {
            clearTimeout(wait);
            clearInterval(poll);
            wait = poll = 0;
            root.classList.remove('pg-is-leaving');
        }
        // An "unsaved changes" prompt was asked for by the beforeunload of
        // this navigation. Read after the event, when every listener has run.
        function prompted() {
            if (!unload || unload.at < started - 50) return false;
            var e = unload.e;
            return e.defaultPrevented || (typeof e.returnValue === 'string' && e.returnValue !== '');
        }
        function leaving(e) {
            settle();
            started = Date.now();
            dropMarker();
            wait = setTimeout(function () {
                wait = 0;
                if ((e && e.defaultPrevented) || prompted()) return;
                root.classList.add('pg-is-leaving');
                poll = setInterval(function () {
                    if (!dropMarker()) return;
                    settle();
                    // The page stays; the form keeper frees the button.
                    window.dispatchEvent(new Event('pg:file-came'));
                }, 400);
            }, 150);
        }

        var nav = window.navigation;
        var hasNav = !!(nav && typeof nav.addEventListener === 'function' && 'NavigateEvent' in window);

        window.addEventListener('beforeunload', function (e) {
            unload = { e: e, at: Date.now() };
            // Without the Navigation API this is the one signal every way of
            // leaving gives: a link, a form, location.href, history.go().
            if (!hasNav && !wait && !root.classList.contains('pg-is-leaving') && Date.now() > skipUntil) {
                leaving(null);
            }
            // Runs once a prompt is answered; a cancelled one stays here.
            setTimeout(function () { if (prompted()) settle(); }, 0);
        });

        // A page reached through Back or Forward may come from the
        // back/forward cache (persisted) or from the HTTP cache (a
        // back_forward navigation), and the session that drew it may have
        // ended or been replaced by another user's since. It stays hidden
        // until session_state.php answers with this page's view key
        // (pg_session_view_key()); any other answer, or none, loads it
        // again and the server decides what to show. A reload is not a
        // back_forward navigation, so a failing check cannot loop.
        function historyVisit() {
            try {
                var n = performance.getEntriesByType('navigation')[0];
                return !!(n && n.type === 'back_forward');
            } catch (err) { return false; }
        }
        function checkSession() {
            var at = host.getAttribute('data-pg-session');
            // Empty when the screen drew without an open session: then a
            // signed-in session is all that can be asked for.
            var want = host.getAttribute('data-pg-view') || '';
            if (!at || !window.fetch) { root.classList.remove('pg-session-check'); return; }
            root.classList.add('pg-session-check');
            fetch(at, { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (d) {
                    if (d && d.signed_in === true && (want === '' || d.view === want)) root.classList.remove('pg-session-check');
                    else location.reload();
                })
                .catch(function () { location.reload(); });
        }
        if (historyVisit()) root.classList.add('pg-session-check');

        // Coming back through the browser's back button hands us the page
        // exactly as it was, bar and all.
        window.addEventListener('pageshow', function (e) {
            if (e.persisted) { settle(); hide(); }
            if (e.persisted || historyVisit()) checkSession();
        });

        if (hasNav) {
            // Every navigation of this window, however it was started; links
            // that open elsewhere, cancelled clicks and in-page answers never
            // reach it.
            nav.addEventListener('navigate', function (e) {
                if (e.hashChange || e.downloadRequest != null) return;
                if (e.destination && e.destination.sameDocument) return;
                var url;
                try { url = new URL(e.destination.url); } catch (err) { return; }
                if (url.origin !== location.origin) return;
                var src = e.sourceElement;
                if (src && src.closest && src.closest('[data-pg-no-curtain]')) return;
                if (src && src.form && src.form.hasAttribute('data-pg-no-curtain')) return;
                leaving(e);
            });
            return;
        }

        // Without the Navigation API, beforeunload starts the bar; these say
        // which clicks and submits must not.
        function skip() { skipUntil = Date.now() + 1000; }
        document.addEventListener('click', function (e) {
            var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
            if (!a) return;
            if (a.hasAttribute('data-pg-no-curtain')) return skip();
            var href = a.getAttribute('href') || '';
            if (/^(javascript|mailto|tel|sms|data):/i.test(href)) return skip();
            var url;
            try { url = new URL(a.href, location.href); } catch (err) { return skip(); }
            if (url.origin !== location.origin) skip();
        }, true);
        document.addEventListener('submit', function (e) {
            var f = e.target;
            if (f && f.hasAttribute && f.hasAttribute('data-pg-no-curtain')) skip();
        }, true);
    })();
    </script>
PGPRELOADER;
}

/**
 * Panel screens that show a secret and so never enter the browser's caches,
 * the back/forward cache included: API keys and secrets, connected-account
 * tokens, an account's sign-in factors and recovery, key codes, and bearer
 * links (calendar feed, accountant access, one-time file and short links,
 * cart quote and quote guest links, the MCP value shown once). Screens
 * outside output_header() (sign-in, password reset and set, two-factor
 * setup, passkeys, account security) keep PHP's session default, which is
 * no-store already.
 *
 * @return string[] script file names
 */
function pg_panel_no_store_screens()
{
    return array(
        'api_settings.php',
        'connections.php',
        'connected_apps.php',
        'edit_user.php',
        'view_key_codes.php',
        'add_key_code.php',
        'edit_key_code.php',
        'import_key_codes.php',
        'workspace_calendar_feed.php',
        'workspace_mcp.php',
        'erp_accountant.php',
        'edit_erp_quote.php',
        'view_short_links.php',
        'view_folders.php',
        'view_cart_quotes.php',
        'settings_security.php',
        'settings_commerce.php',
        'view_not_found_log.php',
    );
}

/**
 * The view key of a page drawn for the signed-in user of this session: a
 * hash of a random value kept in the session and the user's id. A panel page
 * carries it (pg_preloader_markup()) and session_state.php answers with the
 * current one, so a page brought back by Back or Forward after a sign-out,
 * or after another user signed in in the same browser, no longer matches.
 * Empty without a signed-in user.
 *
 * @return string
 */
function pg_session_view_key()
{
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['sessionuserid'])) {
        return '';
    }
    if (empty($_SESSION['software']['view_nonce']) || !is_string($_SESSION['software']['view_nonce'])) {
        $_SESSION['software']['view_nonce'] = bin2hex(random_bytes(16));
    }
    return pg_session_view_key_for($_SESSION['software']['view_nonce'], $_SESSION['sessionuserid']);
}

/**
 * @param string     $nonce   the session's random value
 * @param int|string $user_id
 * @return string 32 hex characters, or empty without either
 */
function pg_session_view_key_for($nonce, $user_id)
{
    $nonce = (string) $nonce;
    $user_id = (int) $user_id;
    if ($nonce === '' || $user_id <= 0) {
        return '';
    }
    return substr(hash('sha256', $nonce . '|' . $user_id), 0, 32);
}

/**
 * Sends Clear-Site-Data: "cache" on an answer that ends a session, so the
 * browser drops this origin's HTTP cache and back/forward cache entries and
 * Back on a shared computer does not show a panel screen again. Browsers
 * honour it over HTTPS only; elsewhere the pageshow session check
 * (pg_preloader_markup()) is what remains. The browser's saved cart goes with
 * the session (pg_cart_saved_forget()): on a shared computer nobody finds the
 * cart of the account that signed out.
 */
function pg_session_end_clear_cache()
{
    if (!headers_sent()) {
        header('Clear-Site-Data: "cache"');
    }
    if (function_exists('pg_cart_saved_forget')) {
        pg_cart_saved_forget();
    }
}

/**
 * The Cache-Control a panel screen's HTML is sent with: private, no-cache
 * (revalidated on every ordinary visit, but allowed into the back/forward
 * cache), or private, no-store for a screen in pg_panel_no_store_screens().
 *
 * @param string $script the screen's path or file name
 * @return string
 */
function pg_panel_cache_control($script)
{
    $script = strtolower(basename((string) $script));
    if (in_array($script, pg_panel_no_store_screens(), true)) {
        return 'private, no-store';
    }
    return 'private, no-cache';
}

/**
 * Whether the Cache-Control about to be sent is still the session's own
 * (PHP's nocache limiter) or missing; a screen that chose its own
 * (device_pairing.php sends no-store) keeps it.
 *
 * @param array $headers header lines (headers_list())
 * @return bool
 */
function pg_panel_cache_is_session_default(array $headers)
{
    foreach ($headers as $line) {
        if (preg_match('/^\s*cache-control\s*:\s*(.*)$/i', (string) $line, $m)) {
            // Older PHP versions add ", post-check=0, pre-check=0".
            return strpos(strtolower(trim($m[1])), 'no-store, no-cache, must-revalidate') === 0;
        }
    }
    return true;
}

/**
 * output_header(): replaces the session's no-store headers (PHP's
 * session.cache_limiter = nocache) for panel HTML, so Back and Forward
 * restore a panel screen at once. A page shown by Back or Forward stays
 * hidden until session_state.php confirms the session and user that drew
 * it (pg_preloader_markup(), pg_session_view_key()).
 */
function pg_panel_cache_headers()
{
    if (headers_sent() || !pg_panel_cache_is_session_default(headers_list())) {
        return;
    }
    header('Cache-Control: ' . pg_panel_cache_control(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : ''));
    header_remove('Pragma');
    header_remove('Expires');
}

/**
 * Whether an answer about to be sent is a file download, from the headers
 * PHP is going to send (headers_list()).
 *
 * @param array $headers header lines
 * @return bool
 */
function pg_download_marker_needed(array $headers)
{
    foreach ($headers as $line) {
        if (preg_match('/^\s*content-disposition\s*:\s*attachment\b/i', (string) $line)) {
            return true;
        }
    }
    return false;
}

/**
 * Header callback: a download answer carries a short-lived pg_download
 * cookie. The page that asked for it is still on screen with its leaving bar
 * running (pg_preloader_markup()); the bar sees the cookie and stops.
 */
function pg_download_marker_hook()
{
    if (pg_download_marker_needed(headers_list())) {
        header('Set-Cookie: pg_download=1; Max-Age=60; Path=/; SameSite=Lax', false);
    }
}

/**
 * init.php: registers pg_download_marker_hook() for this request.
 */
function pg_download_marker_watch()
{
    if (function_exists('pg_header_callback_add')) {
        pg_header_callback_add('pg_download_marker_hook');
    }
}


/**
 * The page shell of a panel screen: output_header() with the screen's tour
 * named in its head. It takes output_header()'s keys (title, extra classes,
 * icon, heading, heading_description, cancel, breadcrumb, back, head, hide_menu,
 * menu_drawer)
 * plus 'tour' and 'pre_main_html'. The screen's actions are not drawn here:
 * they go into its toolbar, pg_screen_toolbar(), inside <main>.
 *
 * The page owns its own <main>: every screen writes the element itself so it
 * can pick .container or .container-fluid, and closes it before
 * output_footer().
 *
 * @param array $properties
 * @return string Page-shell HTML up to the point where the caller opens <main>.
 */
function pg_page_shell($properties = array())
{
    if (!is_array($properties)) {
        $properties = array();
    }

    // A screen that names a tour says so here.  The engine itself is already
    // in the head, put there by the header for the tour of the frame, so all
    // this adds is the one thing the screen's own tour cannot work out: has
    // this person watched it.
    if ((isset($properties['tour'])) && ($properties['tour'] != '')) {
        $properties['head'] = (isset($properties['head']) ? $properties['head'] : '') . pg_tour_head($properties['tour']);
    }

    $output = output_header($properties);

    // The hint line of a screen in the launch journey's catalogue, under the
    // title, for a new person until they mark it (Don't show again).
    if (empty($properties['hide_menu']) && function_exists('pg_launch_journey_hint_html')) {
        $output .= pg_launch_journey_hint_html($_SERVER['SCRIPT_NAME'] ?? '', $GLOBALS['user'] ?? null);
    }

    // Opt-in raw HTML printable between <body>/header and <main>.
    // Used by pages like view_log.php that render an advanced filter bar outside <main>.
    if (isset($properties['pre_main_html']) && is_string($properties['pre_main_html']) && $properties['pre_main_html'] !== '') {
        $output .= $properties['pre_main_html'];
    }

    return $output;
}


/**
 * The toolbar under a panel screen's heading: nav#button_bar.pg-toolbar, the
 * one place for everything the screen can do. The slots are drawn in a fixed
 * order whatever order the caller lists them in:
 *
 *   primary    the main action (often a menu)
 *   secondary  tools and related screens
 *   grow       location, breadcrumb or a fact line; takes the free space
 *   search     search or filter
 *   view       view switches
 *   overflow   the three-dots menu of rare, screen-specific things
 *
 * A slot is markup the screen built (a menu, a form, pg_filter_select()), a
 * button array, or a list of either. A button array is
 * ['label' => …, 'url' => …, 'icon' => 'bi-…', 'id' => …], plain text escaped
 * here and drawn in its slot's recipe; markup is printed as given. When the
 * right-hand cluster (search, view, overflow) has no grow before it, an empty
 * grow pushes it to the bar's right end.
 *
 * The markup is drawn in the order a phone shows it (.pg-toolbar-rows):
 * .pg-toolbar-head holds the primary action, the search field (a search item
 * carrying .pg-toolbar-search) and the overflow menu (an item opening a
 * menu); .pg-toolbar-tools holds the secondary tools, a grow made of
 * controls, the rest of the search slot (sort, filter selects), the view
 * switches and overflow items that are plain buttons; a grow holding a fact comes
 * last, on a line of its own. With no primary action and no search field the
 * tools row sits inside the head, before the overflow menu, as one row. Below 768 px these are two rows that never
 * wrap, the tools row scrolling sideways, so Tab follows the rows as drawn.
 * From 768 px up the rows dissolve and each part takes its slot's place
 * (.pg-toolbar-at-1 to -7), so the wide bar reads as before.
 *
 * Options:
 *   label  the bar's accessible name; defaults to "Button Bar"
 *   class  extra classes on the bar
 *
 * @param array $slots
 * @param array $opts
 * @return string '' when no slot is filled
 */
function pg_screen_toolbar($slots, $opts = array())
{
    // Look A's buttons: the slot's one main action filled, the rest ghost.
    $recipes = array(
        'primary'   => 'pg-button pg-button-fill',
        'secondary' => 'pg-button pg-button-ghost',
        'grow'      => 'pg-button pg-button-ghost',
        'search'    => 'pg-button pg-button-ghost',
        'view'      => 'pg-button pg-button-ghost',
        'overflow'  => 'pg-button pg-button-ghost',
    );

    $drawn = array();
    $pieces = array();
    foreach ($recipes as $slot => $recipe) {
        $pieces[$slot] = array();
        $items = isset($slots[$slot]) ? $slots[$slot] : '';
        // One button array, or a list of markup strings and button arrays.
        if (!is_array($items) || isset($items['label'])) {
            $items = array($items);
        }
        foreach ($items as $item) {
            if (is_array($item)) {
                if (!isset($item['label']) || (string) $item['label'] === '') {
                    continue;
                }
                $icon = (isset($item['icon']) && $item['icon'] !== '') ? '<i class="bi ' . h((string) $item['icon']) . '" aria-hidden="true"></i>' : '';
                $id = (isset($item['id']) && $item['id'] !== '') ? ' id="' . h((string) $item['id']) . '"' : '';
                $url = isset($item['url']) ? (string) $item['url'] : '#';
                $pieces[$slot][] = '<a class="' . $recipe . '"' . $id . ' href="' . h($url) . '">' . $icon . h((string) $item['label']) . '</a>';
            } elseif (is_string($item) && $item !== '') {
                $pieces[$slot][] = $item;
            }
        }
        $drawn[$slot] = implode('', $pieces[$slot]);
    }

    if (implode('', $drawn) === '') {
        return '';
    }

    // The search field leads the head row; the sort menu and the filter
    // selects passed with it are tools.
    $search_field = '';
    $search_tools = '';
    foreach ($pieces['search'] as $piece) {
        if (strpos($piece, 'pg-toolbar-search') !== false) {
            $search_field .= $piece;
        } else {
            $search_tools .= $piece;
        }
    }

    // The overflow menu ends the head row; buttons passed as overflow (an
    // export link, a run button) would crowd it and end the tools row.
    $overflow_menu = '';
    $overflow_tools = '';
    foreach ($pieces['overflow'] as $piece) {
        if (strpos($piece, 'data-bs-toggle="menu"') !== false) {
            $overflow_menu .= $piece;
        } else {
            $overflow_tools .= $piece;
        }
    }

    // A grow made of controls (filter tabs, a period navigator) is tools;
    // a grow of words (a location, a count) keeps a line of its own.
    $grow = '';
    $grow_tools = '';
    if ($drawn['grow'] !== '') {
        $grow_box = '<div class="pg-toolbar-grow">' . $drawn['grow'] . '</div>';
        if (preg_match('/<(?:select|input|button|textarea|form)\b|\bpg-seg\b/i', $drawn['grow'])) {
            $grow_tools = $grow_box;
        } else {
            $grow = $grow_box;
        }
    } elseif ($drawn['search'] . $drawn['view'] . $drawn['overflow'] !== '') {
        // An empty grow is the spacer; the narrow-screen CSS hides it (:empty).
        $grow = '<div class="pg-toolbar-grow"></div>';
    }

    $part = function ($at, $html) {
        return ($html === '') ? '' : '<div class="pg-toolbar-part pg-toolbar-at-' . $at . '">' . $html . '</div>';
    };
    $head = $part(1, $drawn['primary']) . $part(4, $search_field) . $part(7, $overflow_menu);
    $tools = $part(2, $drawn['secondary']) . $grow_tools . $part(5, $search_tools) . $part(6, $drawn['view']) . $part(7, $overflow_tools);

    $tools = ($tools !== '') ? '<div class="pg-toolbar-tools">' . $tools . '</div>' : '';
    if ($drawn['primary'] === '' && $search_field === '' && $overflow_menu !== '') {
        // A head of ⋯ alone would spend a row on it: the tools scroll
        // beside it instead, ⋯ held at the right end.
        $inner = '<div class="pg-toolbar-head">' . $tools . $head . '</div>' . $grow;
    } else {
        $inner = (($head !== '') ? '<div class="pg-toolbar-head">' . $head . '</div>' : '') . $tools . $grow;
    }

    $label = (isset($opts['label']) && $opts['label'] !== '') ? (string) $opts['label'] : lang('Button Bar');
    $class = (isset($opts['class']) && $opts['class'] !== '') ? ' ' . h((string) $opts['class']) : '';

    return '<nav id="button_bar" class="pg-toolbar pg-toolbar-rows' . $class . '" aria-label="' . h($label) . '">' . $inner . '</nav>';
}


/**
 * The address of the settings, for a link.
 *
 * Site Settings is a dialog now. pgSettingsModal reads this address off the
 * href and opens over the screen the operator is already on, so nothing has to
 * travel with the link -- which matters, because the breadcrumb, the cancel
 * button and the widget helpers all emit a bare <a href> and pass no
 * attributes through. The address stays a real screen, and that is what the
 * link does where the dialog is not printed, on a middle click and in a new
 * tab.
 *
 * Named here rather than written out at the call sites because the category
 * list is registry.php's to answer, including which category comes first.
 *
 * @param string $pane    a category key, or '' for the one last used
 * @param string $section a card inside it, e.g. 'pgset-waf'
 * @return string
 */
function pg_settings_link($pane = '', $section = '')
{
    if (!defined('PG_SETTINGS_MENU')) {
        define('PG_SETTINGS_MENU', true);
    }

    include_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

    // There is no hub screen: the sidebar of the dialog is the hub, and the
    // page path is the category screens with nothing above them. So the
    // address for "the settings, no category in particular" is the first of
    // them. The dialog then opens on THAT category rather than on the one last
    // used, because the address names one -- the gear in the header is what
    // carries "wherever I was".
    if ($pane === '') {

        foreach (pg_settings_categories() as $first => $category) {
            $pane = $first;
            break;
        }
    }

    $url = pg_settings_url($pane);

    return ($section !== '') ? ($url . '#' . $section) : $url;
}

/**
 * The address of a Workspace settings card in the Site Settings dialog. An
 * old Workspace Settings anchor (ws-mail, ws-mcp-4) or a card's own
 * (pgset-ws-mail) names the category holding that card; without one, or for
 * an anchor no card answers, the first Workspace category the reader may
 * open. The three share one gate, so a link drawn without a reader names
 * the first of them. Read from pg_settings_legacy_anchors(), which lists
 * every Workspace card, so no database is asked without a reader.
 *
 * @param string     $anchor an anchor, with or without its '#'
 * @param array|null $user   the row validate_user() returned
 * @return string '' when the reader may open no Workspace category
 */
function pg_settings_workspace_link($anchor = '', $user = null)
{
    if (!defined('PG_SETTINGS_MENU')) {
        define('PG_SETTINGS_MENU', true);
    }

    include_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

    $anchor = ltrim((string) $anchor, '#');
    $moved = array();
    $cards = array();

    foreach (pg_settings_legacy_anchors() as $old => $target) {

        if (strpos($old, 'ws-') !== 0) {
            continue;
        }

        if (!isset($cards[$target[0]])) {

            if (is_array($user) && !pg_settings_may_open($target[0], $user)) {
                continue;
            }

            $cards[$target[0]] = array();
        }

        $moved[$old] = $target;
        $cards[$target[0]][$target[1]] = true;
    }

    if (!$cards) {
        return '';
    }

    // ws-mcp-4 is the MCP card's server 4: the longest moved anchor it
    // starts with names the card.
    for ($old = $anchor; strpos($old, '-') !== false; $old = (string) substr($old, 0, (int) strrpos($old, '-'))) {

        if (isset($moved[$old])) {
            return pg_settings_link($moved[$old][0], $moved[$old][1]);
        }
    }

    foreach ($cards as $key => $sections) {

        if (isset($sections[$anchor])) {
            return pg_settings_link($key, $anchor);
        }
    }

    reset($cards);

    return pg_settings_link((string) key($cards));
}

/**
 * A list filter as a select in the screen's toolbar: a GET form of its own
 * that submits when the choice changes (a button under <noscript>). It sits
 * in #button_bar as a direct child; the bar's CSS lays the form out on its
 * line. A row of buttons is not used for a filter: it spreads across the
 * bar and wraps into a second row as soon as the labels carry counts.
 *
 * Options:
 *   keep   names of $_GET values to carry along (a search, another filter);
 *          nothing else is carried, so the filter reads as the links it
 *          replaces, each a fresh address
 *   hidden name => value pairs the form sends whatever the address holds (the
 *          list's own filters, pg_list_tab_keep())
 *   label  the select's accessible name, also shown on the left when icon
 *          is given; defaults to "Filter"
 *   icon   a Bootstrap Icons name (without "bi-") drawn on the left
 *   action the form's action; '' submits to the current address
 *   id     the select's id; defaults to pg_filter_<name>
 *
 * @param string $name    the query parameter the screen reads
 * @param array  $options value => label (plain text, escaped here)
 * @param string $current the value in effect
 * @param array  $opts
 * @return string
 */
function pg_filter_select($name, $options, $current, $opts = array())
{
    $name = (string) $name;
    $current = (string) $current;
    $keep = isset($opts['keep']) ? (array) $opts['keep'] : array();
    $label = (isset($opts['label']) && ((string) $opts['label'] !== '')) ? (string) $opts['label'] : lang('Filter');
    $icon = isset($opts['icon']) ? (string) $opts['icon'] : '';
    $action = isset($opts['action']) ? (string) $opts['action'] : '';
    $id = isset($opts['id']) ? (string) $opts['id'] : 'pg_filter_' . preg_replace('/[^A-Za-z0-9_]/', '_', $name);

    $hidden = '';

    foreach ($keep as $key) {
        $key = (string) $key;

        if (($key === $name) || !isset($_GET[$key]) || !is_scalar($_GET[$key]) || ((string) $_GET[$key] === '')) {
            continue;
        }

        $hidden .= '<input type="hidden" name="' . h($key) . '" value="' . h((string) $_GET[$key]) . '">';
    }

    foreach ((array) ($opts['hidden'] ?? array()) as $key => $value) {
        $hidden .= '<input type="hidden" name="' . h((string) $key) . '" value="' . h((string) $value) . '">';
    }

    $items = '';

    foreach ($options as $value => $text) {
        $value = (string) $value;
        $items .= '<option value="' . h($value) . '"' . (($value === $current) ? ' selected' : '') . '>' . h((string) $text) . '</option>';
    }

    $select = '<select id="' . h($id) . '" name="' . h($name) . '" class="form-control form-control-sm w-auto" onchange="this.form.submit()" aria-label="' . h($label) . '">' . $items . '</select>';

    if ($icon !== '') {
        $select = '<div class="input-group input-group-sm w-auto flex-nowrap">'
            . '<label class="input-group-text" for="' . h($id) . '" title="' . h($label) . '"><i class="bi bi-' . h($icon) . '" aria-hidden="true"></i><span class="visually-hidden">' . h($label) . '</span></label>'
            . $select . '</div>';
    }

    return '<form method="get"' . (($action !== '') ? ' action="' . h($action) . '"' : '') . ' class="pg-toolbar-filter disable_shortcut">'
        . $hidden . $select
        . '<noscript><button type="submit" class="btn btn-sm btn-outline theme-secondary">' . h(lang('Apply')) . '</button></noscript>'
        . '</form>';
}

/**
 * The unit a date range steps by: a single day, a week (seven days from the
 * week's first day), a calendar year, or - for a calendar month and any
 * other range - a month.
 *
 * @param array    $range     start_month, start_day, start_year, stop_month, stop_day, stop_year
 * @param int|null $first_day the day a week starts on, 0 (Sunday) to 6; the
 *                            panel language's (pg_list_period_week_first_day()) when null
 * @return string day | week | month | year
 */
function pg_period_unit($range, $first_day = null)
{
    if ($first_day === null) {
        $first_day = pg_list_period_week_first_day();
    }

    $start = mktime(0, 0, 0, (int) ($range['start_month'] ?? 1), (int) ($range['start_day'] ?? 1), (int) ($range['start_year'] ?? date('Y')));
    $stop = mktime(0, 0, 0, (int) ($range['stop_month'] ?? 1), (int) ($range['stop_day'] ?? 1), (int) ($range['stop_year'] ?? date('Y')));

    // Rounded: a range across a daylight saving change is an hour short or long.
    $days = (int) round(($stop - $start) / 86400) + 1;

    if ($days === 1) {
        return 'day';
    }

    if (($days === 7) && ((int) date('w', $start) === (int) $first_day)) {
        return 'week';
    }

    if ((date('m-d', $start) === '01-01') && (date('m-d', $stop) === '12-31') && (date('Y', $start) === date('Y', $stop))) {
        return 'year';
    }

    return 'month';
}

/**
 * The period navigator of a list screen's toolbar: ‹ [unit ▾] › and the
 * range on screen. The arrows step by the unit pg_period_unit() reads off
 * the range; the menu jumps to today, this week, this month or this year.
 * Every link is the screen's own address with the six range values, which
 * is what the screens read (and keep in their session).
 *
 * @param string $url        the screen, e.g. 'view_orders.php'
 * @param array  $range      the range on screen (start_/stop_ month, day, year)
 * @param array  $periods    unit => array(previous range, this range, next range),
 *                           for day, week, month and year
 * @param string $range_html the range as text, already escaped
 * @param string $class      extra classes for the group (' d-none' hides it)
 * @param array  $query      more values every link carries, e.g. the view of a
 *                           screen that reads it only from the address
 *                           (view_contacts.php's filter)
 * @return string
 */
function pg_period_nav($url, $range, $periods, $range_html, $class = '', $query = array())
{
    $link = function ($to) use ($url, $query) {
        return $url . '?' . http_build_query($query + array(
            'start_month' => $to['start_month'], 'start_day' => $to['start_day'], 'start_year' => $to['start_year'],
            'stop_month' => $to['stop_month'], 'stop_day' => $to['stop_day'], 'stop_year' => $to['stop_year'],
        ));
    };

    $labels = array(
        'day'   => array(lang('Day'), lang('Today')),
        'week'  => array(lang('Week'), lang('This week')),
        'month' => array(lang('Month'), lang('This month')),
        'year'  => array(lang('Year'), lang('This year')),
    );

    $unit = pg_period_unit($range);
    $items = '';

    foreach ($labels as $key => $label) {
        $items .= '<li><a class="menu-item pg-link-body-emphasis' . (($key === $unit) ? ' active' : '') . '" href="' . h($link($periods[$key][1])) . '">' . h($label[1]) . '</a></li>';
    }

    return '
                    <div class="d-inline-block' . h($class) . '" role="group" aria-label="' . h(lang('Period')) . '">
                        <a class="pg-icon-button" href="' . h($link($periods[$unit][0])) . '" title="' . h(lang('Previous')) . '" aria-label="' . h(lang('Previous')) . '"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>
                        <div class="pg-menu-wrap">
                            <button type="button" class="btn btn-sm btn-text theme-secondary pg-menu-caret" data-bs-toggle="menu" data-bs-placement="bottom-end" aria-expanded="false"><i class="bi bi-calendar3 me-1" aria-hidden="true"></i>' . h($labels[$unit][0]) . '</button>
                            <ul class="menu pg-menu-end">' . $items . '</ul>
                        </div>
                        <a class="pg-icon-button" href="' . h($link($periods[$unit][2])) . '" title="' . h(lang('Next')) . '" aria-label="' . h(lang('Next')) . '"><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
                        <span class="small fg-secondary text-nowrap">' . $range_html . '</span>
                    </div>';
}

/**
 * The sort, direction and page number of a sortable list screen, kept in the
 * session per screen. The sort is stored as a column code, never as the
 * translated heading, so a choice survives a language change, and only a
 * column the current view offers is ever handed back: anything else falls
 * back to the default, which keeps a stale or forged value out of ORDER BY.
 *
 * A sort picked without a direction starts in the default direction when it
 * is the default column and ascending otherwise. A link that still carries a
 * heading instead of a code is matched against the labels.
 *
 * A list can also be sorted by several columns at once, each one ordering
 * the rows the one before it leaves equal. The address then names the
 * levels in order as code:direction pairs, e.g.
 * sort=inventory_quantity:desc,price:asc (pg_list_sort_value() writes it).
 * Every level goes through the same check as a single sort, a column named
 * twice counts once, and when no level is left the default applies. The
 * first level is kept in the session the way a single sort always was; the
 * ones after it are kept under 'then', only when there are any.
 *
 * @param string $screen  the list's session key, e.g. 'view_products'
 * @param array  $columns code => heading of the columns this view sorts by
 * @param array  $default array('sort' => code, 'order' => 'asc'|'desc')
 * @return array array('sort' => code, 'order' => 'asc'|'desc' (the first
 *               level), 'sorts' => every level in order, each
 *               array('sort' => code, 'order' => 'asc'|'desc'),
 *               'screen' => page number, 1 or more)
 */
function pg_list_state($screen, $columns, $default)
{
    $state = $_SESSION['software']['list_state'][$screen] ?? array();
    $levels = array(array('sort' => (string) ($state['sort'] ?? ''), 'order' => (string) ($state['order'] ?? '')));

    if (isset($state['then']) && is_array($state['then'])) {
        $levels = array_merge($levels, $state['then']);
    }

    if (isset($_REQUEST['sort'])) {
        $levels = pg_list_sort_parse(is_scalar($_REQUEST['sort']) ? (string) $_REQUEST['sort'] : '', $columns);
    }

    // The direction alone, from an older link: it turns the first level.
    if (isset($_REQUEST['order'])) {
        $levels[0]['order'] = (is_scalar($_REQUEST['order']) && (strtolower((string) $_REQUEST['order']) === 'desc')) ? 'desc' : 'asc';
    }

    $levels = pg_list_sort_clean($levels, $columns, $default);
    $kept = $levels[0];

    if (count($levels) > 1) {
        $kept['then'] = array_slice($levels, 1);
    }

    $_SESSION['software']['list_state'][$screen] = $kept;

    // A positive whole number, or the first page: the value reaches LIMIT.
    $page = pg_list_page_number($_REQUEST['screen'] ?? '');

    return array('sort' => $levels[0]['sort'], 'order' => $levels[0]['order'], 'sorts' => $levels, 'screen' => $page);
}

/**
 * The sort levels a list's address asks for, not yet checked. A bare code,
 * or a heading from an older link, is a single level with no direction;
 * anything else is read as code:direction pairs separated by commas.
 *
 * @param string $value   the sort value from the address
 * @param array  $columns code => heading of the columns the view sorts by
 * @return array list of array('sort' => code, 'order' => direction or '')
 */
function pg_list_sort_parse($value, $columns)
{
    $value = (string) $value;

    if (array_key_exists($value, $columns)) {
        return array(array('sort' => $value, 'order' => ''));
    }

    $code = array_search($value, $columns, true);

    if ($code !== false) {
        return array(array('sort' => (string) $code, 'order' => ''));
    }

    $levels = array();

    foreach (explode(',', $value) as $item) {
        $parts = explode(':', trim($item), 2);
        $levels[] = array('sort' => trim($parts[0]), 'order' => strtolower(trim($parts[1] ?? '')));
    }

    return $levels;
}

/**
 * Sort levels reduced to what the view offers: unknown columns and repeats
 * dropped, every direction asc or desc (a missing one starts the way
 * pg_list_state() describes), and the default when nothing is left. Only
 * what this returns may reach ORDER BY.
 *
 * @param array $levels  list of array('sort' => code, 'order' => direction)
 * @param array $columns code => heading of the columns the view sorts by
 * @param array $default array('sort' => code, 'order' => 'asc'|'desc')
 * @return array list of array('sort' => code, 'order' => 'asc'|'desc'), never empty
 */
function pg_list_sort_clean($levels, $columns, $default)
{
    $clean = array();

    foreach ((array) $levels as $level) {
        $sort = (is_array($level) && isset($level['sort']) && is_scalar($level['sort'])) ? (string) $level['sort'] : '';

        if (($sort === '') || !array_key_exists($sort, $columns) || isset($clean[$sort])) {
            continue;
        }

        $order = (isset($level['order']) && is_scalar($level['order'])) ? (string) $level['order'] : '';

        if (($order !== 'asc') && ($order !== 'desc')) {
            $order = ($sort === $default['sort']) ? $default['order'] : 'asc';
        }

        $clean[$sort] = array('sort' => $sort, 'order' => $order);
    }

    if (!$clean) {
        return array(array('sort' => $default['sort'], 'order' => $default['order']));
    }

    return array_values($clean);
}

/**
 * Sort levels as the address carries them: code:direction pairs in order,
 * separated by commas, e.g. 'inventory_quantity:desc,price:asc'.
 *
 * @param array $levels list of array('sort' => code, 'order' => 'asc'|'desc')
 * @return string
 */
function pg_list_sort_value($levels)
{
    $pairs = array();

    foreach ($levels as $level) {
        $pairs[] = rawurlencode((string) $level['sort']) . ':' . (($level['order'] === 'desc') ? 'desc' : 'asc');
    }

    return implode(',', $pairs);
}

/**
 * The levels after a Shift+click on a column heading: a column not yet
 * sorted by joins at the end, ascending; an ascending level turns
 * descending; a descending one leaves the list, unless it is the only
 * level, which turns ascending again.
 *
 * @param array  $levels list of array('sort' => code, 'order' => 'asc'|'desc')
 * @param string $code   the column clicked
 * @return array
 */
function pg_list_sort_toggle($levels, $code)
{
    $code = (string) $code;

    foreach ($levels as $index => $level) {
        if ((string) $level['sort'] !== $code) {
            continue;
        }

        if ($level['order'] === 'asc') {
            $levels[$index]['order'] = 'desc';
        } elseif (count($levels) > 1) {
            array_splice($levels, $index, 1);
        } else {
            $levels[$index]['order'] = 'asc';
        }

        return array_values($levels);
    }

    $levels[] = array('sort' => $code, 'order' => 'asc');

    return $levels;
}

/**
 * The ORDER BY list for sort levels. Each code is looked up in $map, which
 * holds the SQL for every column the view sorts by; a code missing from it
 * is skipped, so nothing from the address is ever written into the query.
 *
 * @param array $levels list of array('sort' => code, 'order' => 'asc'|'desc'),
 *                      as pg_list_state() returns them
 * @param array $map    code => column or expression to sort by
 * @return string e.g. 'products.inventory_quantity desc, products.price asc'
 */
function pg_list_order_by($levels, $map)
{
    $parts = array();

    foreach ($levels as $level) {
        $code = (string) ($level['sort'] ?? '');

        if (!isset($map[$code])) {
            continue;
        }

        $parts[] = $map[$code] . ((($level['order'] ?? '') === 'desc') ? ' desc' : ' asc');
    }

    return implode(', ', $parts);
}

/**
 * A sortable column heading on a list sorted by levels (get_column_heading()
 * hands over to this when it is given the levels instead of one sort).
 *
 * A click sorts by this column alone, reversing it when it already leads.
 * Shift+click keeps the other levels (pg_list_sort_toggle()); the browser
 * follows data-pg-sort-add for it (backend.src.js). Once there is more than
 * one level, a sorted column shows its number. The number and the arrow are
 * icons, not text, so the heading's text stays the column's name wherever
 * it is read (the column chooser lists it).
 *
 * @param string $label  the heading, not escaped
 * @param string $code   the column's sort code
 * @param array  $levels the levels the list is sorted by
 * @param string $extras more of the query string, starting with '&', escaped
 * @return string
 */
function pg_list_sort_heading($label, $code, $levels, $extras = '')
{
    $code = (string) $code;
    $levels = array_values($levels);
    $rank = -1;

    foreach ($levels as $index => $level) {
        if ((string) $level['sort'] === $code) {
            $rank = $index;
            break;
        }
    }

    $order = ($rank >= 0) ? $levels[$rank]['order'] : '';
    $next = (($rank === 0) && ($order === 'asc')) ? 'desc' : 'asc';
    $base = h($_SERVER['PHP_SELF'] ?? '') . '?sort=';

    if ($order === '') {
        $icon = '<i class="bi bi-arrow-down-up opacity-50 ms-1" aria-hidden="true"></i>';
        $title = lang('Sort (Shift+click adds a level)');
    } else {
        $icon = '<i class="bi bi-caret-' . (($order === 'asc') ? 'up' : 'down') . '-fill ms-1" aria-hidden="true"></i>';
        $title = ($order === 'asc') ? lang('Ascending') : lang('Descending');
    }

    $number = ((count($levels) > 1) && ($rank >= 0) && ($rank < 9))
        ? '<i class="bi bi-' . ($rank + 1) . '-circle-fill small ms-1" aria-hidden="true"></i>'
        : '';

    return '<a href="' . $base . h(pg_list_sort_value(array(array('sort' => $code, 'order' => $next)))) . $extras . '"'
        . ' data-pg-sort-add="' . $base . h(pg_list_sort_value(pg_list_sort_toggle($levels, $code))) . $extras . '"'
        . ' class="link-top-row btn btn-sm" title="' . h($title) . '">' . h($label) . $icon . $number . '</a>';
}

/**
 * The toolbar's sort menu for a list sorted by levels: the levels in order,
 * each with its direction to reverse and a way to drop it, a list to add
 * the next level from, and a way back to the default. Everything in it is a
 * plain link or a GET form, so it works by touch, by keyboard and without
 * Shift+click.
 *
 * @param string $url     the list screen, e.g. 'view_products.php'
 * @param array  $columns code => heading of the columns the view sorts by
 * @param array  $levels  the levels the list is sorted by
 * @param array  $default array('sort' => code, 'order' => 'asc'|'desc')
 * @param array  $query   name => value of the rest of the address that every
 *                        link and the form keep, for a list that reads its
 *                        view from the address, e.g. array('filter' => ...)
 * @param string $list    the name of the list the table driver redraws the
 *                        menu for; '' for the screen's basename
 * @return string
 */
function pg_list_sort_menu($url, $columns, $levels, $default, $query = array(), $list = '')
{
    $kept = $query ? '&' . http_build_query($query) : '';

    $link = function ($to) use ($url, $kept) {
        return $url . '?sort=' . pg_list_sort_value($to) . $kept;
    };

    $hidden = '';

    foreach ($query as $name => $value) {
        $hidden .= '<input type="hidden" name="' . h((string) $name) . '" value="' . h((string) $value) . '">';
    }

    $levels = array_values($levels);
    $count = count($levels);
    $used = array();
    $rows = '';

    foreach ($levels as $index => $level) {
        $used[(string) $level['sort']] = true;
        $ascending = ($level['order'] === 'asc');

        $reversed = $levels;
        $reversed[$index]['order'] = $ascending ? 'desc' : 'asc';

        $removed = $levels;
        array_splice($removed, $index, 1);

        $rows .= '<li class="d-flex align-items-center gap-1 px-5 py-1">'
            . '<span class="fg-secondary small">' . ($index + 1) . '.</span>'
            . '<span class="flex-grow-1 text-truncate">' . h((string) ($columns[$level['sort']] ?? $level['sort'])) . '</span>'
            . '<a class="btn btn-sm btn-text theme-secondary text-nowrap" href="' . h($link($reversed)) . '" title="' . h(lang('Reverse the direction')) . '">'
            . '<i class="bi bi-caret-' . ($ascending ? 'up' : 'down') . '-fill me-1" aria-hidden="true"></i>' . h($ascending ? lang('Ascending') : lang('Descending')) . '</a>'
            . (($count > 1)
                ? '<a class="btn btn-sm btn-text theme-secondary" href="' . h($link($removed)) . '" title="' . h(lang('Remove this sort level')) . '" aria-label="' . h(lang('Remove this sort level')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></a>'
                : '')
            . '</li>';
    }

    $options = '';

    foreach ($columns as $code => $label) {
        $code = (string) $code;

        if (isset($used[$code])) {
            continue;
        }

        $choices = array(
            'asc'  => lang(array('string' => '{var:1}, ascending', 'vars' => array($label))),
            'desc' => lang(array('string' => '{var:1}, descending', 'vars' => array($label))),
        );

        foreach ($choices as $order => $text) {
            $options .= '<option value="' . h(pg_list_sort_value(array_merge($levels, array(array('sort' => $code, 'order' => $order))))) . '">' . h($text) . '</option>';
        }
    }

    // An empty first choice keeps the form from sending an empty sort, which
    // would put the list back to the default.
    $form = ($options === '') ? '' : '<li><form method="get" action="' . h($url) . '" class="d-flex gap-1 px-5 py-3 disable_shortcut">'
        . $hidden
        . '<select name="sort" class="form-control form-control-sm" required aria-label="' . h(lang('Then sort by')) . '">'
        . '<option value="" selected>' . h(lang('Then sort by')) . '</option>' . $options . '</select>'
        . '<button type="submit" class="btn btn-sm btn-outline theme-secondary">' . h(lang('Add')) . '</button>'
        . '</form></li>';

    $reset = (($count === 1) && ($levels[0]['sort'] === $default['sort']) && ($levels[0]['order'] === $default['order']))
        ? ''
        : '<li><hr class="menu-divider"></li>'
            . '<li><a class="menu-item pg-link-body-emphasis" href="' . h($link(array($default))) . '"><i class="bi bi-arrow-counterclockwise me-3" aria-hidden="true"></i>' . h(lang('Reset the sort order')) . '</a></li>';

    // A list on the table driver whose name is the screen's (view_products)
    // takes this menu over (assets/js/pg_list_table.js): it sorts without a
    // reload there, so the menu follows the headings.
    return '<div class="pg-menu-wrap" data-pg-list-sort-menu="' . h(((string) $list !== '') ? (string) $list : basename((string) $url, '.php')) . '"'
        . ' data-pg-sort-default="' . h(pg_list_sort_value(array($default))) . '">'
        . '<button type="button" class="btn btn-sm btn-text theme-secondary pg-menu-caret" data-bs-toggle="menu" data-bs-placement="bottom-end" data-bs-auto-close="outside" aria-expanded="false">'
        . '<i class="bi bi-sort-down me-1" aria-hidden="true"></i>' . h(lang('Sort by'))
        . (($count > 1) ? ' <span class="badge rounded-pill theme-secondary">' . $count . '</span>' : '')
        . '</button>'
        . '<ul class="menu pg-menu-end" style="min-width: min(20rem, 90vw);">' . $rows . $form . $reset . '</ul>'
        . '</div>';
}

/*
 * Quick edit on list screens: a cell changed in place, without leaving the
 * list.
 *
 * A screen describes the columns it lets change once, as field => definition:
 *
 *   'type'     'text', 'textarea' (several lines), 'integer', 'money', 'select'
 *              or 'multiselect' (several of the options)
 *   'label'    the column's heading, for the input's name and the messages
 *   'max'      the longest text, or the highest number
 *   'min'      the lowest number (integer; 0 when not given)
 *   'again'    the stored value written once more is sent too, for a screen
 *              where that says something (a rate that is today's)
 *   'empty'    an integer or an amount may be left empty, which reads as ''
 *   'required' a text may not be left empty; a multiselect needs one choice
 *   'options'  value => label for 'select' and 'multiselect', in the order
 *              they are offered; a multiselect's values hold no comma
 *
 * The table names the address that takes the change and carries the
 * definitions (pg_list_edit_table()); each cell that can change carries its
 * field, record and current value (pg_list_edit_cell()). backend.src.js opens
 * an input on the cell and posts the new value to that address. The screen
 * answers before it draws anything: pg_list_edit_request() checks the request
 * and the value, the screen writes it with its own save code, and
 * pg_list_edit_reply() sends back the cell drawn the way the list draws it,
 * so the list shows what was stored rather than what was typed.
 */

/**
 * Whether this request is a quick edit from a list (backend.src.js sends
 * pg_list_edit with every one).
 *
 * @return bool
 */
function pg_list_edit_requested()
{
    return isset($_POST['pg_list_edit']);
}

/**
 * The attributes a list table takes for quick edit: the address the changes
 * go to and the column definitions the script builds its inputs from.
 * Nothing when there is no column to change, so a viewer who may not change
 * the list gets a plain table.
 *
 * @param string $url     the screen that answers the change, e.g. 'view_products.php'
 * @param array  $columns field => definition
 * @return string
 */
function pg_list_edit_table($url, $columns)
{
    if (!$columns) {
        return '';
    }

    $client = array();

    foreach ($columns as $field => $column) {
        $entry = array(
            'type'  => (string) ($column['type'] ?? 'text'),
            'label' => (string) ($column['label'] ?? $field),
        );

        foreach (array('min', 'max') as $key) {
            if (isset($column[$key])) {
                $entry[$key] = (int) $column[$key];
            }
        }

        // The stored value written once more is sent too (a rate that is
        // today's again); elsewhere it is no change.
        if (!empty($column['again'])) {
            $entry['again'] = true;
        }

        // The marks a box of a finer price is written out with
        // (erp_price_box_marks_told()); the page loads pg_price_box.js.
        if (isset($column['price_box'])) {
            $entry['price_box'] = (array) $column['price_box'];
        }

        // A searching select asks this address for its choices as the
        // operator types (GET source&q=text answering {results: [{id, text}]}).
        if (isset($column['source'])) {
            $entry['source'] = (string) $column['source'];
        }

        // Pairs rather than an object: an object with numeric keys comes
        // back in numeric order, and the order of the choices is the screen's.
        // An option with a class ('option_classes', value => class) carries
        // it as a third item.
        if (isset($column['options'])) {
            $entry['options'] = array();
            $classes = (array) ($column['option_classes'] ?? array());

            foreach ((array) $column['options'] as $value => $label) {
                $pair = array((string) $value, (string) $label);

                if (isset($classes[$value]) && ((string) $classes[$value] !== '')) {
                    $pair[] = (string) $classes[$value];
                }

                $entry['options'][] = $pair;
            }
        }

        $client[(string) $field] = $entry;
    }

    return ' data-pg-edit-url="' . h($url) . '" data-pg-edit-columns="' . h(json_encode($client, JSON_UNESCAPED_UNICODE)) . '"';
}

/**
 * The attributes of a cell that changes in place: its field, the record it
 * belongs to and the value the input opens with. Nothing when the field is
 * not one the list lets change, which is how a screen leaves a single cell
 * (a product that does not track stock) or a viewer without the right out.
 * The hint is the pencil backend.src.js draws on the cell, not a title: the
 * panel turns every title into a hover popover, one per cell of the list.
 *
 * @param array      $columns field => definition
 * @param string     $field
 * @param int        $id      the record's number
 * @param string|int $value   the stored value, as the input should show it
 * @return string
 */
function pg_list_edit_cell($columns, $field, $id, $value)
{
    $output = '';

    foreach (pg_list_edit_cell_attributes($columns, $field, $id, $value) as $name => $attribute) {
        $output .= ' ' . $name . '="' . h($attribute) . '"';
    }

    return $output;
}

/**
 * The attributes pg_list_edit_cell() writes, as name => value, not escaped:
 * for a row built as cells (pg_list_cell()) that a list paged on the server
 * sends as data.
 *
 * @param array  $columns the screen's editable columns
 * @param string $field
 * @param int    $id      the record
 * @param mixed  $value   the stored value the input opens with
 * @param string|null $text a searching select's stored choice as named
 *                        (its options are not in the definition)
 * @return array empty when the column is not editable
 */
function pg_list_edit_cell_attributes($columns, $field, $id, $value, $text = null)
{
    if (!isset($columns[$field]) || ((int) $id <= 0)) {
        return array();
    }

    $attributes = array(
        'data-pg-edit' => (string) $field,
        'data-pg-edit-id' => (string) (int) $id,
        'data-pg-edit-value' => (string) $value,
    );

    if ($text !== null) {
        $attributes['data-pg-edit-text'] = (string) $text;
    }

    $attributes['tabindex'] = '0';

    return $attributes;
}

/**
 * A typed value read the way its column says, or the reason it cannot be.
 * Only the shape is decided here; turning an amount into minor units is the
 * screen's, with the reader its own form uses, so the list and the edit
 * screen cannot read the same typing two ways.
 *
 *   text     trimmed, control characters turned into spaces (a one-line
 *            field; a pasted value often brings a line break)
 *   textarea the same over several lines: line breaks kept as "\n",
 *            tabs and other control characters turned into spaces
 *   integer  an int, or '' when the column allows empty
 *   money    the digits and separators as typed, spaces taken out
 *   decimal  the same, for a figure that is not an amount (a weight)
 *   select   the value of one of the options, as a string
 *   multiselect  the values of the options named, comma-separated in the
 *            post and in the cell's value, as a list in the options' order
 *   search   a record id from the column's source, as a string, or '' when
 *            not required; whether that record may be chosen is the
 *            screen's own save to decide (the choices are never all known)
 *
 * @param array $column the column's definition
 * @param mixed $raw    the posted value
 * @return array array('ok' => bool, 'value' => the value read, 'error' => the reason, for the operator)
 */
function pg_list_edit_parse($column, $raw)
{
    $label = (string) ($column['label'] ?? '');
    $value = is_scalar($raw) ? trim((string) $raw) : '';

    $fail = function ($message) {
        return array('ok' => false, 'value' => null, 'error' => $message);
    };

    $pass = function ($value) {
        return array('ok' => true, 'value' => $value, 'error' => '');
    };

    if (!mb_check_encoding($value, 'UTF-8')) {
        return $fail(lang('The value could not be read.'));
    }

    switch ((string) ($column['type'] ?? '')) {
        case 'text':
            $value = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value));

            if (($value === '') && !empty($column['required'])) {
                return $fail(lang(array('string' => '{var:1|c} is required', 'vars' => array($label))));
            }

            if (isset($column['max']) && (mb_strlen($value, 'UTF-8') > (int) $column['max'])) {
                return $fail(lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array($label, (int) $column['max']))));
            }

            return $pass($value);

        case 'textarea':
            $value = preg_replace('/\r\n?/', "\n", $value);
            $value = trim(preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', $value));

            if (($value === '') && !empty($column['required'])) {
                return $fail(lang(array('string' => '{var:1|c} is required', 'vars' => array($label))));
            }

            if (isset($column['max']) && (mb_strlen($value, 'UTF-8') > (int) $column['max'])) {
                return $fail(lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array($label, (int) $column['max']))));
            }

            return $pass($value);

        case 'integer':
            if (($value === '') && !empty($column['empty'])) {
                return $pass('');
            }

            $min = (int) ($column['min'] ?? 0);
            $max = (int) ($column['max'] ?? 2147483647);

            if ((preg_match('/^-?[0-9]{1,15}$/', $value) !== 1) || ((int) $value < $min) || ((int) $value > $max)) {
                return $fail(lang(array('string' => '{var:1} takes a whole number from {var:2} to {var:3}.', 'vars' => array($label, pg_format_number($min, 0), pg_format_number($max, 0)))));
            }

            return $pass((int) $value);

        case 'money':
            $value = preg_replace('/[\s\x{00A0}]+/u', '', $value);

            if (($value === '') && !empty($column['empty'])) {
                return $pass('');
            }

            if (preg_match('/^[0-9]+([.,][0-9]+)*$/', $value) !== 1) {
                return $fail(lang(array('string' => '{var:1} takes an amount, such as {var:2}.', 'vars' => array($label, pg_format_number(12.5, 2)))));
            }

            return $pass($value);

        case 'decimal':
            $value = preg_replace('/[\s\x{00A0}]+/u', '', $value);

            if (($value === '') && !empty($column['empty'])) {
                return $pass('');
            }

            if (preg_match('/^[0-9]+([.,][0-9]+)*$/', $value) !== 1) {
                return $fail(lang(array('string' => '{var:1} takes a number, such as {var:2}.', 'vars' => array($label, pg_format_number(1.5, 1)))));
            }

            return $pass($value);

        case 'select':
            foreach ((array) ($column['options'] ?? array()) as $option => $text) {
                if ((string) $option === $value) {
                    return $pass((string) $option);
                }
            }

            return $fail(lang(array('string' => 'Choose one of the values offered for {var:1}.', 'vars' => array($label))));

        case 'multiselect':
            $named = array();

            foreach (explode(',', $value) as $part) {
                $part = trim($part);

                if ($part !== '') {
                    $named[$part] = true;
                }
            }

            $chosen = array();

            foreach ((array) ($column['options'] ?? array()) as $option => $text) {
                if (isset($named[(string) $option])) {
                    $chosen[] = (string) $option;
                    unset($named[(string) $option]);
                }
            }

            if ($named) {
                return $fail(lang(array('string' => 'Choose one of the values offered for {var:1}.', 'vars' => array($label))));
            }

            if (!$chosen && !empty($column['required'])) {
                return $fail(lang(array('string' => '{var:1|c} is required', 'vars' => array($label))));
            }

            return $pass($chosen);

        case 'search':
            if ($value === '') {
                return !empty($column['required']) ? $fail(lang(array('string' => '{var:1|c} is required', 'vars' => array($label)))) : $pass('');
            }

            if ((preg_match('/^[0-9]{1,10}$/', $value) !== 1) || ((int) $value < 1) || ((int) $value > 2147483647)) {
                return $fail(lang(array('string' => 'Choose one of the values offered for {var:1}.', 'vars' => array($label))));
            }

            return $pass((string) (int) $value);
    }

    return $fail(lang('This column cannot be changed here.'));
}

/**
 * The change a quick edit asks for, checked: a POST from a signed-in user the
 * screen lets change the list, carrying the session's token, naming a column
 * the list offers and a record by its number, with a value that fits the
 * column. Anything else is answered here in JSON and the request ends there;
 * validate_user()'s login redirect, validate_token_field() and the access
 * checks answer with a page the script could not read.
 *
 * @param array    $columns field => definition
 * @param callable $allowed function ($user): whether this user may change the list
 * @return array array('user' => the user, 'field' => field, 'id' => record number,
 *               'value' => the value pg_list_edit_parse() read,
 *               'was' => the value the cell opened with, pg_list_edit_was())
 */
function pg_list_edit_request($columns, $allowed)
{
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
        header('Allow: POST');
        pg_list_edit_reply(array('ok' => false, 'code' => 'method', 'message' => lang('Access denied.')), 405);
    }

    if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN) {
        pg_list_edit_reply(array('ok' => false, 'code' => 'session', 'message' => lang('Your session has expired. Reload the page and sign in again.')), 401);
    }

    $user = validate_user();

    if (!call_user_func($allowed, $user)) {
        pg_list_edit_reply(array('ok' => false, 'code' => 'denied', 'message' => lang('Access denied.')), 403);
    }

    $session_token = (string) ($_SESSION['software']['token'] ?? '');
    $post_token = (isset($_POST['token']) && is_string($_POST['token'])) ? $_POST['token'] : '';

    if (($session_token === '') || !hash_equals($session_token, $post_token)) {
        // code 'token': the page renews its token and sends once more
        // (assets/js/pg_token_retry.js); nothing was read or written yet.
        pg_list_edit_reply(array('ok' => false, 'code' => 'token', 'message' => lang('Your session expired. Reload the page and try again.')), 403);
    }

    $field = (isset($_POST['field']) && is_string($_POST['field'])) ? $_POST['field'] : '';
    $id = (isset($_POST['id']) && is_scalar($_POST['id']) && (preg_match('/^[1-9][0-9]{0,9}$/', (string) $_POST['id']) === 1)) ? (int) $_POST['id'] : 0;

    if (!isset($columns[$field]) || ($id <= 0)) {
        pg_list_edit_reply(array('ok' => false, 'code' => 'invalid', 'message' => lang('This column cannot be changed here.')), 422);
    }

    $parsed = pg_list_edit_parse($columns[$field], $_POST['value'] ?? '');

    if (!$parsed['ok']) {
        pg_list_edit_reply(array('ok' => false, 'code' => 'invalid', 'message' => $parsed['error']), 422);
    }

    return array('user' => $user, 'field' => $field, 'id' => $id, 'value' => $parsed['value'], 'was' => pg_list_edit_was($_POST));
}

/**
 * The value the edited cell opened with, as the list drew it (its
 * data-pg-edit-value): a screen whose write must not overwrite a change
 * made elsewhere since the list was drawn compares it with what is stored.
 * Null when the request does not carry it (a page drawn by an older
 * script). Pure.
 *
 * @param array $post the request's fields
 * @return string|null
 */
function pg_list_edit_was(array $post)
{
    return (isset($post['was']) && is_string($post['was'])) ? $post['was'] : null;
}

/**
 * Answer a quick edit and end the request. A success carries 'ok' => true,
 * the cell's new 'value' (what the input opens with next time) and what the
 * list should draw: the cell's 'html', 'class', 'title' and 'sort' (its
 * data-sort, for a table the browser sorts), each only when it changes, and
 * 'cells' for the other cells of the row that change with it, keyed by their
 * data-pg-cell name, and 'rows' (row id => such cells) for other rows the
 * change also redrew. A refusal carries 'ok' => false and a 'message'.
 *
 * @param array $data
 * @param int   $status
 */
function pg_list_edit_reply($data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex');
    echo json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
    exit();
}


/**
 * A short line under a list cell's coloured text that names the state the
 * colour stands for (Disabled, Expired …), so the state is not told by the
 * green or red alone.
 *
 * @param string $text translated, not escaped
 * @return string
 */
function pg_list_status_word($text)
{
    return '<div class="small fg-secondary">' . h($text) . '</div>';
}


/**
 * The look's tone for a Bootstrap theme name a status list carries
 * (success, warning, danger, primary, info, secondary …): the status pill
 * reads tones, the older badges read theme names.
 *
 * @param string $theme a theme name, or already a tone (teal, amber …)
 * @return string
 */
function pg_pill_tone($theme)
{
    $theme = (string) $theme;
    $tones = array(
        'success' => 'teal',
        'warning' => 'amber',
        'danger' => 'rose',
        'primary' => 'blue',
        'info' => 'violet',
    );

    if (isset($tones[$theme])) {
        return $tones[$theme];
    }

    return in_array($theme, array('blue', 'violet', 'amber', 'teal', 'rose', 'gray'), true) ? $theme : 'gray';
}


/**
 * A status pill (.pg-pill) in the tone of a theme name.
 *
 * @param string $text       translated, not escaped
 * @param string $theme      see pg_pill_tone()
 * @param string $attributes extra attributes, already escaped (title="…")
 * @return string
 */
function pg_pill($text, $theme = 'secondary', $attributes = '')
{
    return '<span class="pg-pill pg-tone-' . pg_pill_tone($theme) . '"' . (($attributes !== '') ? ' ' . $attributes : '') . '>' . h($text) . '</span>';
}


/**
 * The head's grey line: its parts joined by a middle dot, an empty part
 * left out.
 *
 * @param array $parts markup the caller escaped
 * @return string
 */
function pg_record_head_meta(array $parts)
{
    $parts = array_values(array_filter(array_map('trim', array_map('strval', $parts)), 'strlen'));

    if ($parts === array()) {
        return '';
    }

    return '<p class="pg-record-head-meta">' . implode(' · ', array_map('pg_rtl_isolate', $parts)) . '</p>';
}

/**
 * The head of a record screen (Design examples, "Record head"; View Order):
 * the title with a copy button and the state pills, the grey line under it,
 * the screen's toolbar at the right.
 *
 * @param array $head title (plain text), copy (text the button copies, ''
 *                    for none), copy_label, pills (array(text, tone) or
 *                    null each), meta (see pg_record_head_meta()),
 *                    actions (the toolbar's markup), id (the title's id,
 *                    default pg_record_head_title), media (markup before
 *                    the title, e.g. a product's cover picture; '' for none)
 * @return string
 */
function pg_record_head(array $head)
{
    $pills = '';
    foreach ((array) ($head['pills'] ?? array()) as $pill) {
        if (is_array($pill) && isset($pill[0], $pill[1])) {
            $pills .= pg_pill((string) $pill[0], (string) $pill[1]);
        }
    }

    $id = ((string) ($head['id'] ?? '') !== '') ? (string) $head['id'] : 'pg_record_head_title';

    $copy = ((string) ($head['copy'] ?? '') !== '')
        ? '<span class="pg-copy">' . pg_copy_button((string) $head['copy'], (string) ($head['copy_label'] ?? lang('Copy')), $id) . '</span>'
        : '';

    $actions = (string) ($head['actions'] ?? '');
    $media = (string) ($head['media'] ?? '');

    // part: the head follows its record while the screen is open
    // (assets/js/pg_record_follow.js).
    return '<div class="pg-record-head"' . (!empty($head['part']) ? ' data-pg-records-part="head"' : '') . '>' . (($media !== '') ? '
                <div class="pg-record-head-media">' . $media . '</div>' : '') . '
                <div class="pg-record-head-main">
                    <div class="pg-record-head-line">
                        <h2 class="pg-record-head-title" id="' . h($id) . '">' . h((string) ($head['title'] ?? '')) . '</h2>' . $copy . (($pills !== '') ? '<span class="pg-record-head-pills">' . $pills . '</span>' : '') . '
                    </div>
                    ' . pg_record_head_meta((array) ($head['meta'] ?? array())) . '
                </div>' . (($actions !== '') ? '
                <div class="pg-record-head-actions">' . $actions . '</div>' : '') . '
            </div>';
}


/**
 * One cell of the figure grid (Design examples, "Figure grid").
 *
 * @param string $label translated
 * @param string $value markup, escaped by the caller
 * @param string $note  translated text, '' for none
 * @param string $tone  is-good, is-bad or ''
 * @return string
 */
function pg_figure_grid_cell($label, $value, $note = '', $tone = '')
{
    return '<div class="pg-figure-grid-cell"><span class="pg-figure-label">' . h($label) . '</span>'
        . '<span class="pg-figure-value">' . $value . '</span>'
        . (($note !== '') ? '<span class="pg-figure-note' . (($tone !== '') ? ' ' . $tone : '') . '">' . h($note) . '</span>' : '')
        . '</div>';
}


/**
 * A copy button of the panel (Design examples, "Copy button"): an icon
 * button that copies the text it carries, named for a screen reader, with
 * the polite status the panel's one listener (backend.src.js, data-pg-copy)
 * fills with "Copied" or the refusal. The text is what the screen shows,
 * with no label.
 *
 * @param string $text      the text copied; '' prints nothing, unless $from_field
 * @param string $label     the button's name, translated ("Copy the order number")
 * @param string $source_id the id of the element showing the text, selected
 *                          when the browser refuses the copy
 * @param bool   $from_field true: $source_id is an input or a textarea whose
 *                          value is copied at the press (a box a script fills
 *                          later, such as the offer editor's new key codes)
 * @return string
 */
function pg_copy_button($text, $label, $source_id = '', $from_field = false)
{
    $text = (string) $text;
    $from_field = $from_field && ((string) $source_id !== '');

    if ($text === '' && !$from_field) {
        return '';
    }

    return '<button type="button" class="pg-icon-button pg-icon-button-sm" data-pg-copy="' . h($text) . '"'
        . (((string) $source_id !== '') ? ' data-pg-copy-source="' . h((string) $source_id) . '"' : '')
        . ($from_field ? ' data-pg-copy-field' : '')
        . ' title="' . h($label) . '" aria-label="' . h($label) . '"><i class="bi bi-copy" aria-hidden="true"></i></button>'
        . '<span class="visually-hidden" role="status" aria-live="polite" data-copied="' . h(lang('Copied')) . '" data-refused="' . h(lang('The browser did not let the text be copied. Select it and copy it from here.')) . '"></span>';
}


/**
 * Where to send a browser that has finished with a tool and wants the settings.
 *
 * There is no settings screen to redirect TO any more, so the address names a
 * screen and the dialog on top of it; pgSettingsModal opens it from the
 * fragment on arrival, and settings_pane.php hands over whatever notice the
 * tool left in the form on its way out. Returned as a bare file name, the way
 * each caller builds its own prefix.
 *
 * @param string $pane    a category key, or '' for the one last used
 * @param string $section a card inside it, e.g. 'pgset-channel'
 * @return string
 */
function pg_settings_return_url($pane = '', $section = '')
{
    $hash = '#settings';

    if ($pane !== '') {
        $hash .= '/' . $pane . (($section !== '') ? '/' . $section : '');
    }

    return 'welcome.php' . $hash;
}


/**
 * Validate a candidate "send_to" / back-navigation URL against an allowlist.
 * Use to avoid open-redirect when echoing user-supplied $_REQUEST['send_to']
 * into a cancel-button URL.
 *
 * Accepts:
 *   - Empty / missing candidate → returns $fallback
 *   - Relative same-script paths like "view_pages.php", "edit_user.php?id=5"
 *   - Absolute URLs whose host matches the current HTTP_HOST
 * Everything else (other hosts, javascript:, data:, protocol-relative //evil.com, etc.)
 *   → returns $fallback
 *
 * @param string $candidate Untrusted URL (typically from $_REQUEST/$_GET)
 * @param string $fallback  Safe default to return when the candidate is rejected
 * @return string A safe URL string suitable to put inside a JS location assignment
 */
function pg_safe_back_url($candidate, $fallback)
{
    $candidate = is_string($candidate) ? trim($candidate) : '';
    if ($candidate === '') {
        return $fallback;
    }

    // Control characters are refused anywhere, before any other reading: a
    // browser drops tabs and line breaks from an address before it parses it,
    // so "/<TAB>/evil.com" is followed as "//evil.com" and "java<TAB>script:"
    // as "javascript:", and CR/LF would split a Location header.
    if (preg_match('/[\x00-\x1F\x7F]/', $candidate)) {
        return $fallback;
    }

    // Reject protocol-relative URLs and dangerous schemes outright. A
    // backslash counts as a slash here: browsers read "/\evil.com" (and
    // "\\evil.com") as "//evil.com", another host.
    if ((strpos($candidate, '//') === 0) || (strpos($candidate, '/\\') === 0) || (strpos($candidate, '\\') === 0)) {
        return $fallback;
    }
    $lower = strtolower($candidate);
    if (strpos($lower, 'javascript:') === 0 || strpos($lower, 'data:') === 0 || strpos($lower, 'vbscript:') === 0) {
        return $fallback;
    }

    // Relative .php path (optionally with query string and #fragment), no host/scheme
    if (preg_match('~^[A-Za-z0-9_./-]+\.php(\?[^\s]*)?(#[^\s]*)?$~', $candidate)) {
        return $candidate;
    }

    // Root-relative path — e.g. "/siparis", "/dukkan/urun-1?q=foo".
    // The protocol-relative "//host" and "/\host" forms and control
    // characters were already rejected above, so a single leading "/" is
    // unambiguously same-origin.
    if (strlen($candidate) > 0 && $candidate[0] === '/') {
        return $candidate;
    }

    // Absolute URL: only allow if host matches current request host. Not with
    // a backslash in it: parse_url() reads "https://evil.com\@site/" as user
    // "evil.com\" on host "site", a browser as host "evil.com".
    if (strpos($candidate, '\\') !== false) {
        return $fallback;
    }

    $parts = @parse_url($candidate);
    if (is_array($parts) && isset($parts['host'])) {
        $current_host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
        if ($current_host !== '' && strcasecmp($parts['host'], $current_host) === 0) {
            return $candidate;
        }
    }

    return $fallback;
}


/**
 * Render an empty-state placeholder for list pages with no data.
 * Additive — call sites must opt in.
 *
 * @param string $icon         Bootstrap Icon class without the leading "bi" (e.g. "bi-folder2-open")
 * @param string $title        Visible heading (will be HTML-escaped)
 * @param string $message      Optional sub-message (will be HTML-escaped)
 * @param string $action_label Optional CTA button label (will be HTML-escaped)
 * @param string $action_url   Optional CTA button href (will be HTML-escaped)
 * @return string Bootstrap-styled empty state HTML
 */
function pg_empty_state($icon, $title, $message = '', $action_label = '', $action_url = '')
{
    $icon = (string) $icon;
    $icon_class = ($icon !== '') ? htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') : 'bi-inbox';

    $output = '<div class="pg-empty-state text-center fg-secondary py-12 px-5">'
        . '<i class="bi ' . $icon_class . ' d-block mb-5" style="font-size:3rem;line-height:1;" aria-hidden="true"></i>'
        . '<h4 class="mb-3">' . htmlspecialchars((string) $title, ENT_QUOTES, 'UTF-8') . '</h4>';

    if ($message !== '') {
        $output .= '<p class="mb-5">' . htmlspecialchars((string) $message, ENT_QUOTES, 'UTF-8') . '</p>';
    }

    if ($action_label !== '' && $action_url !== '') {
        $output .= '<a class="btn btn-solid theme-primary" href="' . htmlspecialchars((string) $action_url, ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars((string) $action_label, ENT_QUOTES, 'UTF-8')
            . '</a>';
    }

    $output .= '</div>';
    return $output;
}


/**
 * The row of a table that has nothing to list: the sentence in the middle of
 * the visible part of the table (.pg-table-empty, backend.src.css). Centred
 * over all columns it was cut on a phone, where the table scrolls sideways.
 * The row keeps its place when the table is sorted. The table's parent is
 * the element that scrolls.
 *
 * @param int    $columns  How many columns the table has
 * @param string $html     The sentence, as HTML (lang() text)
 * @return string
 */
function pg_table_empty_row($columns, $html)
{
    return '<tr data-pg-sort-fixed><td colspan="' . max(1, (int) $columns) . '" class="pg-table-empty"><div>' . $html . '</div></td></tr>';
}


/**
 * The empty state a dashboard widget shows when it has nothing to list.
 *
 * There were five of these before this function, invented separately by
 * whoever built each card, and three of them were wrong on screen:
 *
 *   - Ten cards centred a paragraph with `position-absolute top-50 start-50
 *     translate-middle`. That positions against the nearest POSITIONED
 *     ancestor, which is the card -- not the box the message belongs in. On a
 *     normal card it merely sat too high, centred over the header as well as
 *     the body. On the Orders card, which is split into two halves, both
 *     halves resolved to the same centre and printed their two messages on top
 *     of each other, one sentence overlapping the other.
 *   - The Calendars card printed a bare string with no wrapper, so it landed
 *     flush against the top left corner.
 *   - The rest each had their own spacing, icon size and muted colour.
 *
 * So the rule here is that the message centres itself inside whatever box it
 * is dropped into, by filling that box, rather than by measuring itself
 * against an ancestor it cannot see. A card body and one half of a split card
 * are then the same case, and no call site has to know which it is.
 *
 * @param string $icon    Bootstrap Icon class, e.g. "bi-cart4". Use the card's
 *                        own header icon so the empty state reads as a quiet
 *                        version of the card, except where empty is good news
 *                        -- an empty out-of-stock list wants a tick, not a
 *                        warning triangle.
 * @param string $message One sentence, escaped here.
 * @param string $tone    '' for the ordinary case, 'good' where empty is the
 *                        outcome the operator wants -- nothing out of stock,
 *                        no comments held for approval, no refund unpaid.
 *                        Those cards were already drawing a green tick by
 *                        hand; this keeps that meaning without keeping four
 *                        private copies of the styling.
 * @param string $action_label Optional button. Only worth offering where the
 *                        card can name the one thing that would change what it
 *                        is reporting -- an off firewall has a switch to point
 *                        at, an empty contact list does not.
 * @param string $action_url   Where that button goes.
 * @return string
 */
function pg_widget_empty($icon, $message, $tone = '', $action_label = '', $action_url = '')
{
    $icon = trim((string) $icon);

    if ($icon === '') {
        $icon = 'bi-inbox';
    }

    $has_action = (($action_label !== '') && ($action_url !== ''));

    $class = 'pg-widget-empty' . (($tone === 'good') ? ' is-good' : '');

    $output = '<div class="' . $class . '">'
        . '<i class="bi ' . h($icon) . '" aria-hidden="true"></i>'
        . '<p>' . h((string) $message) . '</p>';

    if ($has_action) {

        // position-relative so it sits above the stretched-link several cards
        // lay over their whole body; without it the card's own link swallows
        // the click and the button goes wherever the card goes.
        $output .= '<a class="btn btn-sm btn-outline theme-secondary position-relative" href="'
            . h((string) $action_url) . '">' . h((string) $action_label) . '</a>';
    }

    return $output . '</div>';
}


// The stylesheet the control panel loads when config.php does not name one.
// init.php defines CONTROL_PANEL_STYLESHEET_URL from this, and private_label.php
// compares against it to tell a private-label stylesheet from the default.
//
// The minified copy (pg_css_bundles()) when the site runs minified
// (ENVIRONMENT_SUFFIX 'min', the default) and the copy is there; the first
// source in src mode, and when an update left the copy out
// (pg_default_control_panel_stylesheet_urls() has them all).
function pg_default_control_panel_stylesheet_url()
{
    $urls = pg_default_control_panel_stylesheet_urls();

    return isset($urls[0]) ? $urls[0] : '';
}

// Cloudflare's Email Address Obfuscation rewrites every address in an HTML
// response into "[email protected]" and a script that decodes it in the
// browser. On the software's own screens that breaks what the script does
// not reach (table cells drawn again by script, title attributes, text
// copied into inputs) and shows staff the placeholder instead of the
// address. Cloudflare leaves alone what sits between these two comments, so
// the panel chrome wraps the whole body in them. Pages built in the
// designer do not pass through here and keep the protection.
function pg_output_email_off_open()
{
    return '<!--email_off-->';
}

function pg_output_email_off_close()
{
    return '<!--/email_off-->';
}

// The screen's name in front of the <title>, ending in " - "; '' for none.
// Escaped: a title can carry text from outside, such as the name an OAuth
// client registered for itself on the consent screen, and a "</title>" in
// it would end the element and open markup. Entities already written in a
// translated title (&amp;) are kept as they are.
function pg_output_page_title($title)
{
    if (!is_string($title) || ($title === '')) {
        return '';
    }

    return htmlspecialchars($title, ENT_QUOTES, 'UTF-8', false) . ' - ';
}

/**
 * What a tab title says between the screen's name and the host: the software
 * and its version, nothing under a private label. Pure.
 *
 * @param bool   $private_label PRIVATE_LABEL
 * @param string $version       get_short_version()
 * @return string
 */
function pg_panel_software_title($private_label, $version)
{
    return $private_label ? '' : trim('Pinegrap ' . $version) . ' | ';
}

/**
 * The application name of a staff screen, escaped for the head. A browser
 * offers it as the name of a shortcut, so under a private label it is the
 * site's name: the organization name, else the host. Pure.
 *
 * @param bool        $private_label PRIVATE_LABEL
 * @param string|null $organization  ORGANIZATION_NAME
 * @param string      $host
 * @return string
 */
function pg_panel_application_name($private_label, $organization, $host)
{
    return $private_label ? pg_panel_secure_site_name($organization, $host) : 'Pinegrap CMS';
}

/**
 * The brand's logo under a private label, for the link of the panel's bar.
 * Its shape is not known: backend.src.css (.pg-brand-logo) fits it into the
 * bar in its own proportions. Pure.
 *
 * @param string $url  LOGO_URL
 * @param string $name what the picture stands for, already escaped
 * @return string HTML
 */
function pg_panel_brand_logo($url, $name)
{
    return '<span class="pg-brand-logo"><img src="' . h($url) . '" alt="' . $name . '"></span>';
}

/**
 * The stylesheet a page of output_header_secure() links when it is written
 * from right to left: it turns round what the panel's sheet places by one
 * side. '' for a page written from left to right.
 *
 * @param string $attrs pg_guest_page_html_attrs()
 * @return string HTML
 */
function pg_secure_rtl_stylesheet($attrs)
{
    if (strpos((string) $attrs, ' dir="rtl"') === false) {
        return '';
    }

    return '
    <link rel="stylesheet" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/css/secure_rtl.css?v=' . (int) @filemtime(PG_FUNCTIONS_DIR . '/assets/css/secure_rtl.css') . '">';
}

function output_header_secure($properties = false)
{
    // Messages printed from here on are panel markup (liveform::panel_output()).
    if (!defined('PG_PANEL_OUTPUT')) {
        define('PG_PANEL_OUTPUT', true);
    }

    $private_label = (defined('PRIVATE_LABEL') && PRIVATE_LABEL);
    $software_title = pg_panel_software_title($private_label, get_short_version());

    $output_body_class = '';
    if (isset($properties['extra classes'])) {
        $output_body_class = ' class="' . $properties['extra classes'] . '"';
    }


    // The update search index job prints this header from the command line
    // too, where there is no Host header. HOSTNAME is the request's host on
    // the web and the site's hostname setting otherwise (init.php); it is
    // only missing for an error printed before init.php got that far.
    $output_host = defined('HOSTNAME') ? HOSTNAME : ($_SERVER['HTTP_HOST'] ?? '');

    // A screen a visitor sees (sign-in, password, MFA, OAuth consent, kiosk
    // and the like) carries the site's name and icon, so the tab names
    // neither the software nor its version; a staff screen keeps both.
    $output_visitor = pg_panel_secure_visitor(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '', pg_panel_favicon_staff());
    $output_organization = defined('ORGANIZATION_NAME') ? ORGANIZATION_NAME : '';
    $output_title = pg_panel_secure_title(is_array($properties) && isset($properties['title']) ? $properties['title'] : '', $output_visitor, $output_organization, $output_host, $software_title);
    $output_application = $output_visitor ? pg_panel_secure_site_name($output_organization, $output_host) : pg_panel_application_name($private_label, $output_organization, $output_host);

    // The direction goes with the language the page's texts are in.
    $output_html_attrs = pg_guest_page_html_attrs();

    // Light until the head's script sets the visitor's theme: without scripts
    // the page stays light in a dark system too, because the panel's dark
    // colours hang on this attribute while light-dark() follows the system.
    $output = '<!DOCTYPE html>
<html' . $output_html_attrs . ' data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,minimum-scale=1">
    <title>' . $output_title . '</title>
    <meta name="application-name" content="' . $output_application . '">
    <meta name="color-scheme" content="light dark">
    ' . pg_panel_favicon_secure_links(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '', pg_panel_favicon_staff(), OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY) . '
    <meta name="theme-color" content="#111111" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#222222" media="(prefers-color-scheme: dark)">
    ' . output_control_panel_header_includes() . pg_secure_rtl_stylesheet($output_html_attrs) . '
</head>
<body' . $output_body_class . '>
' . pg_output_email_off_open();

    return $output;
}


// The handler of a button that goes to $url (pgSettingsGo()), ready for an
// attribute. The address is a JSON string first and HTML second: the
// attribute's entities are decoded before the script runs, so an apostrophe
// escaped for HTML alone would close a quoted string, and a send_to read
// from the request would run as script.
function pg_output_go_script($url)
{
    $json = json_encode((string)$url, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return htmlspecialchars('pgSettingsGo(' . ($json === false ? '""' : $json) . ');', ENT_QUOTES, 'UTF-8');
}

function output_header($properties = false)
{
    // Messages printed from here on are panel markup (liveform::panel_output()).
    if (!defined('PG_PANEL_OUTPUT')) {
        define('PG_PANEL_OUTPUT', true);
    }

    pg_panel_cache_headers();

    //output
    $output = '';
    //user
    global $user;

    // Both the button and the dialog itself are drawn by this function.
    include_once(PG_FUNCTIONS_DIR . '/includes/settings/modal.php');

    $url_filter = '';
    if (isset($_GET['filter'])) {
        $url_filter = $_GET['filter'];
    }

    $url_from = '';
    if (isset($_GET['from'])) {
        $url_from = ($_GET['from'] ?? '');
    }

    // Read up here rather than beside its first old use: the heading below
    // asks whether this is the toolbar, and it is built long before that.
    $toolbar = '';
    if (isset($properties['toolbar'])) {
        $toolbar = $properties['toolbar'];
    }

    // The guide topic this screen names, for the head's rel="help" link and
    // for the foot's line; a screen drawn inside a frame has no such line.
    $agent_guide_topic = isset($properties['agent_guide']) ? (string) $properties['agent_guide'] : '';
    pg_agent_guide_foot_topic((($toolbar == true) || !empty($properties['hide_menu'])) ? false : $agent_guide_topic);

    // The documentation for this screen: the topic the screen names in its
    // 'help' property ("page#anchor"), or the one its script maps to in
    // get_help_url.php. '' on a private-labelled site, where no help control
    // is drawn at all.
    $help_topic = (isset($properties['help']) && is_string($properties['help'])) ? $properties['help'] : '';
    $help_url = pg_help_url(array('topic' => $help_topic));

    $output_body_class = '';
    if (isset($properties['extra classes'])) {
        $output_body_class = $properties['extra classes'];
    }

    $software_page_title = pg_output_page_title(is_array($properties) && isset($properties['title']) ? $properties['title'] : '');

    if (defined('ADVANCED_VISUAL_EFFECTS') && ADVANCED_VISUAL_EFFECTS == 1) {
        $output_body_class .= ' advanced-visuals';
    }

    $cancel = '';
    if (isset($properties['cancel'])) {
        $cancel = $properties['cancel'];
    }

    $output_cancel_button_class = '';
    $output_cancel_button_action = '';
    $output_cancel_button_title = lang('Cancel');
    if (is_array($cancel)) {
        if ($cancel['enable'] == 'true') {
            $output_cancel_button_class = 'show';
        }
        if (isset($cancel['onclick'])) {
            $output_cancel_button_action = 'OnClick="' . $cancel['onclick'] . '"';
            if (isset($cancel['title'])) {
                $output_cancel_button_title = $cancel['title'];
            }
        } elseif (isset($cancel['url']) && $cancel['url'] !== '') {
            // An explicit cancel URL replaces the fragile history.go(-1)
            // fallback. Through pgSettingsGo() because this is a button and not
            // a link: a cancel that points at the settings has to open the
            // dialog over this screen rather than walk to a page, and the
            // delegated handler that does that for links never sees a button.
            $output_cancel_button_action = 'OnClick="' . pg_output_go_script($cancel['url']) . '"';
            if (isset($cancel['title'])) {
                $output_cancel_button_title = $cancel['title'];
            }
        } else {
            $output_cancel_button_action = 'OnClick="javascript:history.go(-1);"';
        }
    } else {
        if ($cancel == true) {
            $output_cancel_button_class = 'show';
            $output_cancel_button_action = 'OnClick="javascript:history.go(-1);"';
        }
    }

    // The back control rides at the head of the breadcrumb strip instead of the
    // navbar: both ways out of a screen then sit together, and the bar keeps one
    // left-hand anchor. Titles arrive pre-escaped from some callers, so decode
    // before escaping to keep entities out of the attribute.
    $output_cancel_button = '';
    if ($output_cancel_button_class === 'show') {
        $cancel_title_attr = h(html_entity_decode((string) $output_cancel_button_title, ENT_QUOTES, 'UTF-8'));
        $output_cancel_button = '<button type="button" ' . $output_cancel_button_action . ' class="pg-backbtn no-popover" data-bs-toggle="tooltip" title="' . $cancel_title_attr . '" aria-label="' . $cancel_title_attr . '"><span class="bi bi-arrow-left" aria-hidden="true"></span></button>';
    }





    $output_heading = '';
    if (isset($properties['heading'])) {
        // Page name over an optional one line description. The title keeps its
        // unescaped output because callers have always been allowed to pass markup
        // here; the description is escaped.
        //
        // Filter driven screens build the heading and the description as a pair -
        // view_pages alone has 34 of them - so both follow whatever the filter
        // selected. Entities are decoded before escaping because several of those
        // strings are stored already escaped ("edit &amp; duplicate"), and
        // escaping them a second time would print the entity itself.
        $heading_text = (string) $properties['heading'];
        $heading_description_text = trim((string) ($properties['heading_description'] ?? ''));
        $output_heading_description = '';
        if ($heading_description_text !== '') {
            $heading_description_text = html_entity_decode($heading_description_text, ENT_QUOTES, 'UTF-8');
            $output_heading_description = '
                <span class="pg-navhead-desc no-popover">' . h($heading_description_text) . '</span>';
        }
        // Both lines are clipped with an ellipsis, so the full text stays
        // reachable as a tooltip.
        //
        // Not in the toolbar. There the heading is a page name that carries its
        // own link and its own tooltip, and this popover only repeated the name
        // beside it - two balloons over one word.
        $output_heading_popover = ($toolbar == true) ? '' :
            ' data-bs-toggle="popover" data-bs-custom-class="contextmenu popover shadow-lg backdrop bs-popover-auto popover-info" data-bs-trigger="hover focus" data-bs-title="' . h(html_entity_decode(strip_tags($heading_text), ENT_QUOTES, 'UTF-8')) . '" data-bs-content="' . h($heading_description_text) . '"';

        $output_heading = '
            <div class="pg-navhead"' . $output_heading_popover . '>
                <h1 class="pg-navhead-title">' . $heading_text . '</h1>' . $output_heading_description . '
            </div>';
    }

    // Optional breadcrumb. Pass ['breadcrumb' => [['label'=>'Pages','url'=>'view_pages.php'], ['label'=>'Edit Page']]]
    // Last item is rendered as the active page (no link, aria-current="page"). Empty/missing => no output.
    $output_breadcrumb = '';
    $output_breadcrumb_trail = '';
    if (isset($properties['breadcrumb']) && is_array($properties['breadcrumb']) && count($properties['breadcrumb']) > 0) {
        $crumb_items_html = '';
        $crumbs = array_values($properties['breadcrumb']);
        $last_index = count($crumbs) - 1;
        foreach ($crumbs as $i => $crumb) {
            if (!is_array($crumb) || !isset($crumb['label'])) {
                continue;
            }
            $label = htmlspecialchars((string) $crumb['label'], ENT_QUOTES, 'UTF-8');
            if ($i === $last_index) {
                $crumb_items_html .= '<li class="breadcrumb-item active" aria-current="page">' . $label . '</li>';
            } elseif (isset($crumb['url']) && $crumb['url'] !== '') {
                $url = htmlspecialchars((string) $crumb['url'], ENT_QUOTES, 'UTF-8');
                $crumb_items_html .= '<li class="breadcrumb-item"><a href="' . $url . '">' . $label . '</a></li>';
            } else {
                $crumb_items_html .= '<li class="breadcrumb-item">' . $label . '</li>';
            }
        }
        if ($crumb_items_html !== '') {
            $output_breadcrumb_trail = '<nav aria-label="breadcrumb"><ol class="breadcrumb mb-0">' . $crumb_items_html . '</ol></nav>';
        }
    }

    // Chrome, not content: the strip runs the full width under the header while
    // <main> stays its own container. The <nav> wraps only the trail, so a screen
    // that has a back control but no crumbs still gets the strip without
    // announcing an empty breadcrumb landmark.
    // Optional way back to the place that led here, beside the trail:
    // ['back' => ['label' => 'Back to Backups', 'url' => 'settings_maintenance.php#pgset-backup']].
    $output_back_link = '';
    if (isset($properties['back']) && is_array($properties['back'])
        && isset($properties['back']['label'], $properties['back']['url']) && ((string) $properties['back']['url'] !== '')) {
        $output_back_link = '<a class="pg-button pg-button-quiet pg-button-sm ms-auto" href="' . h((string) $properties['back']['url']) . '">'
            . '<i class="bi bi-arrow-left" aria-hidden="true"></i>' . h((string) $properties['back']['label']) . '</a>';
    }

    // The strip itself is put together with the phone name line, once it is
    // known whether the screen has a top bar (pg_header_phone_name()).



    $output_parent_target = '';
    $output_menu_title = '';
    // if the header is being outputted for the toolbar, then prepare to output parent target
    if ($toolbar == true) {
        $output_parent_target = ' target="_parent"';
    } else {
        //if not toolbar we output a shortcut
        $output_menu_title = ' (Ctrl+D | &#x2318;+D)';
    }

    $private_label = (defined('PRIVATE_LABEL') && PRIVATE_LABEL);
    $software_title = pg_panel_software_title($private_label, get_short_version());



    // The workspace rights of the person signed in, for the quick note beside
    // the bell and the calendar subscription in the account menu. Only the
    // Workspace's frame file is loaded (the functions the header and the menu
    // call, includes/workspace/frame.php), and only then: a Workspace screen
    // has loaded the whole module itself.
    $output_workspace_rights = null;
    if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED && (($user['role'] < 3) || (defined('USER_MANAGE_WORKSPACE') && USER_MANAGE_WORKSPACE))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');
        $output_workspace_rights = ws_ready() ? ws_rights($user) : null;
    }

    // The quick note beside the bell (ws_notes_quick_markup()), for the same
    // people while the workspace keeps notes, and the way to My Notes. Not in
    // the toolbar, for the reason the settings are not: that header is a thin
    // strip inside the frame of the site being edited.
    $output_quick_note = '';
    if (($toolbar != true) && $output_workspace_rights && $output_workspace_rights['member']) {
        $output_quick_note = ws_notes_quick_markup($output_workspace_rights, $output_parent_target);
    }

    // The bell's filters, for everybody: one segmented control (All, Unread,
    // Asked of me) over the whole width, then the module chips on one line,
    // toggles with no All chip (backend.src.js shows a chip only while the
    // list holds a row of it, and the line only with two modules or more).
    // The list is loaded whole, so the script applies all of them together.
    $output_bell_filters = '<div class="pg-bell-filters">
                <div class="pg-seg pg-bell-seg" role="group" aria-label="' . h(lang('Filter')) . '">';

    foreach (array('all' => lang('All'), 'unread' => lang('Unread'), 'ask' => lang('Asked of me')) as $view => $label) {
        $output_bell_filters .= '<button type="button" class="pg-seg-item pg-bell-view no-popover" data-pg-bell-view="' . $view . '" aria-pressed="' . (($view === 'all') ? 'true' : 'false') . '">'
            . h($label) . (($view === 'all') ? '' : ' <span class="pg-seg-count pg-bell-count" hidden></span>') . '</button>';
    }

    $output_bell_filters .= '</div>
                <div class="pg-bell-chips" role="group" aria-label="' . h(lang('Modules')) . '" hidden>';

    // Each chip wears its module's tone, as the rows' tiles do.
    foreach (array('shop' => array(lang('Shop'), 'teal'), 'erp' => array(lang('Accounting'), 'amber'), 'content' => array(lang('Content'), 'rose'), 'team' => array(lang('Team'), 'blue'), 'system' => array(lang('System'), 'gray')) as $filter => $chip) {
        $output_bell_filters .= '<button type="button" class="pg-bell-filter pg-tone-' . $chip[1] . ' no-popover" data-pg-bell-filter="' . $filter . '" aria-pressed="false" hidden>'
            . '<span class="pg-bell-filter-name">' . h($chip[0]) . '</span><span class="pg-bell-count" hidden></span></button>';
    }

    $output_bell_filters .= '</div>
            </div>';

    // The bell's drawer at the right edge, full height: the head (the name,
    // the "N new" pill, then Search, More actions and Close as icon buttons;
    // Search puts a search field in the head's place), then the filters,
    // the list (the only part that scrolls) and the push line at the foot.
    // The head's menu always stands and holds "Mark all as read" and
    // "Delete All Notifications", disabled while they have nothing to act
    // on. The list's states (no row, all read, no match, failed) wait
    // hidden beside the list. Printed outside the header: Bootstrap 6 hides a
    // drawer that sits inside a .navbar whenever the navbar resizes.
    require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');
    $output_bell_drawer = '
        <dialog class="drawer drawer-end pg-bell-drawer pg-print-none" id="notifications" aria-labelledby="pg_bell_heading">
            <div class="drawer-header pg-bell-head">
                <div class="pg-bell-head-main">
                    <h2 class="drawer-title pg-bell-heading" id="pg_bell_heading">' . h(lang('Notifications')) . '</h2>
                    <span class="pg-pill pg-bell-new" hidden></span>
                    <button type="button" class="pg-icon-button pg-bell-search-open no-popover" aria-controls="pg_bell_search_bar" aria-expanded="false" aria-label="' . h(lang('Search notifications')) . '" title="' . h(lang('Search notifications')) . '"><span class="bi bi-search" aria-hidden="true"></span></button>
                    <div class="pg-bell-menu-wrap pg-bell-head-menu">
                        <button type="button" class="pg-icon-button pg-bell-menu-toggle no-popover" aria-expanded="false" aria-controls="pg_bell_head_menu" aria-label="' . h(lang('More actions')) . '" title="' . h(lang('More actions')) . '"><span class="bi bi-three-dots" aria-hidden="true"></span></button>
                        <div class="pg-bell-menu" id="pg_bell_head_menu" hidden>
                            <button type="button" class="pg-bell-menu-item pg-bell-mark-all" disabled><span class="bi bi-check2-all" aria-hidden="true"></span>' . h(lang('Mark all as read')) . '</button>
                            <button type="button" class="pg-bell-menu-item pg-bell-delete-all" disabled><span class="bi bi-trash" aria-hidden="true"></span>' . h(lang('Delete All Notifications')) . '</button>
                        </div>
                    </div>
                    <button type="button" class="pg-icon-button pg-bell-close no-popover" data-bs-dismiss="drawer" aria-label="' . h(lang('Close')) . '" title="' . h(lang('Close')) . '"><span class="bi bi-x-lg" aria-hidden="true"></span></button>
                </div>
                <div class="pg-bell-search-bar" id="pg_bell_search_bar" hidden>
                    <button type="button" class="pg-icon-button pg-bell-search-back no-popover" aria-label="' . h(lang('Close search')) . '" title="' . h(lang('Close search')) . '"><span class="bi bi-arrow-left" aria-hidden="true"></span></button>
                    <span class="pg-input pg-bell-search-field">
                        <span class="bi bi-search" aria-hidden="true"></span>
                        <input type="search" class="pg-bell-search" id="pg_bell_search" placeholder="' . h(lang('Search notifications')) . '" aria-label="' . h(lang('Search notifications')) . '" autocomplete="off">
                        <button type="button" class="pg-icon-button pg-icon-button-sm pg-bell-search-clear no-popover" aria-label="' . h(lang('Clear search')) . '" title="' . h(lang('Clear search')) . '" hidden><span class="bi bi-x-circle-fill" aria-hidden="true"></span></button>
                    </span>
                </div>
            </div>
            <div class="drawer-body pg-bell-body">
                ' . $output_bell_filters . '
                <div class="pg-bell-scroll"></div>
                ' . pg_bell_state_note('empty', 'gray', 'bi-bell', lang('No notifications'), lang('New orders, forms and team messages appear here.'), '') . '
                ' . pg_bell_state_note('all-read', 'teal', 'bi-check2-all', lang('Everything is read'), lang('No unread notifications.'), lang('Show all')) . '
                ' . pg_bell_state_note('no-match', 'gray', 'bi-funnel', '', lang('No notification matches these filters.'), lang('Clear filters')) . '
                ' . pg_bell_state_note('failed', 'rose', 'bi-exclamation-triangle', lang('Notifications could not be loaded'), '', lang('Try again')) . '
                <div id="push_row" class="pg-bell-foot d-none">
                    <span class="bi bi-bell pg-bell-foot-icon" aria-hidden="true"></span>
                    <label class="pg-bell-foot-name" for="push_toggle">' . h(lang('Notifications on this device')) . '</label>
                    <input type="checkbox" role="switch" class="pg-switch pg-push-toggle" id="push_toggle">
                </div>
                <div id="push_hint" class="pg-bell-foot pg-bell-foot-off d-none">
                    <span class="bi bi-bell-slash pg-bell-foot-icon" aria-hidden="true"></span>
                    <span class="pg-bell-foot-text"><span class="pg-bell-foot-name pg-bell-foot-refused" hidden>' . h(lang('Notifications are off for this site')) . '</span><span class="pg-bell-foot-hint">' . h(lang('Add the panel to your home screen first, then turn notifications on from there.')) . '</span></span>
                </div>
            </div>
        </dialog>';

    $output_home_page_link_url = '';
    // get home page(s)
    $query = "SELECT page_name FROM page WHERE page_home = 'yes'";
    $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
    // if there is one home page, then prepare URL with page name
    if (mysqli_num_rows($result) == 1) {
        $row = mysqli_fetch_assoc($result);
        $home_page_name = $row['page_name'];
        $output_home_page_link_url = OUTPUT_PATH . h(encode_url_path($home_page_name));
        // else there is not a home page or there are multiple home pages, so prepare general home URL
        // so that they receive an error for no home page or receive a random home page if there are multiple
    } else {
        $output_home_page_link_url = OUTPUT_PATH;
    }

    // if the path is more than just "/", then add the path to the home title
    if (PATH != '/') {
        $output_home_title = h(HOSTNAME) . OUTPUT_PATH;
        // else the path is just "/", so set the home title to just the hostname
    } else {
        $output_home_title = h(HOSTNAME);
    }

    $output_software_metanames = '';
    $output_logo = '';
    $output_application = pg_panel_application_name($private_label, defined('ORGANIZATION_NAME') ? ORGANIZATION_NAME : '', HOSTNAME);

    if (!defined('PRIVATE_LABEL') or PRIVATE_LABEL == false) {
        $output_software_metanames = '<link rel="manifest" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/manifest.php">';
        // Brand lockup: the mascot and the wordmark (pg_logo_markup()); below
        // md only the mascot shows. Nothing is drawn over the logo: the
        // version is in the page title. Sizes live in backend.src.css
        // (.pinegrap-logo).
        $output_logo = '<span class="pinegrap-logo-lockup">'
            . pg_logo_markup()
            . '</span>';
    } else {
        $output_logo = pg_panel_brand_logo(LOGO_URL, $output_application);
    }

    // Carries its own list wrapper so the whole group disappears when there is
    // nothing to show, rather than leaving an empty <ul> in the row.
    $output_home_button = '';
    if (
        isset($properties['replace_home_with'])
        && $properties['replace_home_with'] == 'close'
    ) {
        $output_home_button = '
        <ul class="navbar-nav pg-siteout">
            <li class="nav-item">
                <button class="nav-link close no-popover align-self-center position-relative" title="' . lang('Close') . '">
                    <span class="bi bi-x-lg"></span>
                </button>
            </li>
        </ul>';
    } elseif ($toolbar != true) {
        // The one control in this cluster that leaves the panel, so it sits at
        // the end of the row past the account menu instead of leading it. Above
        // lg it carries its label; below lg it falls back to the icon. The
        // toolbar already runs inside the site, so the link is dropped there.
        $output_home_button = '
        <ul class="navbar-nav pg-siteout">
            <li class="nav-item">
                <a id="go_home_button" class="btn btn-solid theme-secondary pg-sitebtn d-none lg:d-inline-flex align-items-center gap-1" href="' . $output_home_page_link_url . '"' . $output_parent_target . ' data-bs-toggle="tooltip" title="' . lang('Homepage') . ' (' . $output_home_title . ')">
                    <span class="bi bi-box-arrow-up-right"></span><span>' . lang('Go to Site') . '</span>
                </a>
                <a class="nav-link align-self-center position-relative lg:d-none" href="' . $output_home_page_link_url . '"' . $output_parent_target . ' data-bs-toggle="tooltip" title="' . lang('Homepage') . ' (' . $output_home_title . ')">
                    <span class="bi bi-box-arrow-up-right"></span>
                </a>
            </li>
        </ul>';
    }

    // Go to Site at the drawer's foot, on a screen that draws no top bar
    // (pg_menu_drawer_bar()): there the link keeps its label at every width.
    $output_drawer_site_link = '';
    if ($toolbar != true) {
        $output_drawer_site_link = '
                <a id="go_home_button" class="pg-button pg-button-quiet pg-db-site" href="' . $output_home_page_link_url . '"' . $output_parent_target . ' title="' . lang('Homepage') . ' (' . $output_home_title . ')">
                    <span class="bi bi-box-arrow-up-right" aria-hidden="true"></span><span>' . lang('Go to Site') . '</span>
                </a>';
    }







    // The main menu's state on a wide screen, as its controls left it in the
    // cookie (pg_menu_state()). Drawn here so the page arrives in it; below
    // the lg breakpoint the menu is a drawer and backend.src.js sets it aside.
    $menu_state = pg_menu_state(isset($_COOKIE['softwaremenustatus']) ? $_COOKIE['softwaremenustatus'] : '');
    $menu_expanded_class = ($menu_state === 'expanded') ? ' expanded' : '';
    $menu_hidden_class = '';
    $menu_navigator_attribute = '';

    // The button in the bar sets how the menu shows: on a phone it slides the
    // drawer in and out, on a wide screen it walks mini, open and hidden
    // (open and mini only on a navigator screen, below).
    $output_menu_mode_button = '';
    $output_software_sidebar = '';
    $output_menu_nav = '';
    $menu_drawer_class = '';
    $menu_parts = pg_menu_shell_parts($properties);
    if ($menu_parts['sidebar']) {
        // The menu first: a screen whose own navigation sits in one of its
        // panels (pg_menu_navigator()) shows it open, or narrowed to the
        // rail, from a cookie of its own; never hidden there, since the
        // screen would lose its way around.
        $output_menu = output_menu(array('toolbar' => $toolbar));

        if (pg_menu_navigator()) {
            $menu_state = pg_menu_navigator_state(isset($_COOKIE['softwaremenunav']) ? $_COOKIE['softwaremenunav'] : '');
            $menu_expanded_class = ($menu_state === 'expanded') ? ' expanded' : '';
            $menu_navigator_attribute = ' data-pg-menu-navigator';
        }

        if ($menu_parts['drawer_only']) {
            // A screen that needs its whole width (Page Design Studio) keeps
            // the menu as the phone's drawer at every width: no column, no
            // wide-screen state, opened by a button of the screen's own
            // (data-pg-menu-drawer-toggle, backend.src.js).
            $menu_expanded_class = '';
            $menu_navigator_attribute = '';
            $menu_drawer_class = ' menu-drawer-only';
        } else {
            $output_menu_mode_button = pg_menu_mode_button($menu_state);

            // Only a screen that draws the menu gives up its column for it.
            $menu_hidden_class = ($menu_state === 'hidden') ? ' menu-hidden' : '';
        }

        $output_menu_nav = '
            <nav id="menu" class="z-1  ' . $menu_expanded_class . '" aria-label="' . h(lang('Main menu')) . '" style="position:sticky;left:0;top:0;bottom:0;">

                <div class="menu-body">
                    ' . $output_menu . '
                </div>
            </nav>';
    }

    // A drawer-only screen draws no top bar: its controls stand in the
    // drawer (pg_menu_drawer_bar()). Not in the bar over a site page.
    $bar_in_drawer = ($menu_parts['bar_in_drawer'] && ($toolbar != true) && ($output_menu_nav !== ''));
    if ($bar_in_drawer) {
        $menu_drawer_class .= ' pg-bar-in-drawer';
    }

    // "Ask the assistant" before the bell, toggling the Assistant column
    // (includes/fn/assistant_panel.php) printed beside the bell's drawer,
    // open or shut as the session keeps it, with its script (the
    // pg_assistant bundle). Not in the toolbar over a site page, nor where
    // the bar's controls stand in the main menu's drawer: that is the Page
    // Design Studio, which has an Assistant of its own. Read from the
    // rights, the config row and the user row the header already holds, the
    // person's "May use assistants" once the talk's schema step has run; the
    // model assistants the column lists are asked only when neither of the
    // product's own is on (pg_assistant_panel_models()).
    $output_ask_button = '';
    $output_ask_drawer = '';
    $output_ask_script = '';
    $output_ask_shown = false;
    $output_assistant_screen = '';
    if (($toolbar != true) && !$bar_in_drawer && $output_workspace_rights && !empty($output_workspace_rights['member'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
        $output_assistant_screen = pg_assistant_panel_screen($_SERVER['SCRIPT_NAME'] ?? '');
        $output_ask_config = function_exists('waf_config_row') ? waf_config_row() : null;
        // The person's right first, read off the row validate_user()
        // loaded: the button's own question then finds the answer kept
        // and asks no query.
        $output_ask_shown = pg_assistant_panel_shown(true, $user)
            && (pg_assistant_panel_offered($output_workspace_rights, $output_ask_config, false)
                || pg_assistant_panel_offered($output_workspace_rights, $output_ask_config, pg_assistant_panel_models()));
    }
    if ($output_ask_shown) {
        $output_assistant_open = pg_assistant_panel_is_open();
        $output_ask_button = pg_assistant_panel_button($output_assistant_open);
        $output_ask_drawer = pg_assistant_panel_column($output_assistant_open, $output_assistant_screen);
        $output_ask_script = pg_js_bundle_tags_once('assets/js/pg_assistant.min.js');
        $output_body_class .= pg_assistant_panel_body_class($output_assistant_open);
        // A list row's "Ask the assistant" is shown only where the column is
        // (pg_list_row_ask_item()).
        $output_body_class .= ' pg-assistant-on';
    }


    $output_toolbar_toggle_button = '';
    if ($toolbar != false) {

        // Sits in the normal flow. It used to be absolutely positioned at
        // right:7px with z-index 1020, which parked it on top of the home button
        // on every toolbar page. The stray quote in the old title attribute cut
        // the shortcut hint out of the tooltip.
        $output_toolbar_toggle_button = '
        <ul class="navbar-nav">
            <li class="nav-item">
                <button type="button"
                    class="nav-link align-self-center position-relative no-popover"
                    title="' . lang('Activate Fullscreen Mode') . ' (Ctrl+D | &#8984;+D)"
                    onclick="parent.document.getElementById(\'software_fullscreen_toggle\').click();">
                    <span class="bi bi-arrow-bar-up"></span>
                </button>
            </li>
        </ul>';
    }

    // Section rail, for the long add/edit screens that ask for one.
    //
    // The rail itself -- the slot, and the builder a screen uses when it names
    // its own sections -- is in includes/sections.php. Pulled in here rather
    // than by init.php because all 308 entry points load this file and only a
    // handful of them draw a rail: a screen without one never parses a line
    // of it, and the rail has one home to be read and changed in.
    //
    // Opt-in per screen rather than automatic: a rail helps a form with six
    // sections and is noise on one with two, and only the screen knows which
    // it is.
    $output_section_nav_slot = '';

    if (!empty($properties['section_nav']) && $toolbar != true && empty($properties['hide_menu'])) {
        include_once(PG_FUNCTIONS_DIR . '/includes/sections.php');
        $output_section_nav_slot = pg_section_nav_slot($properties['section_nav']);
    }

    // Expanded search, centred in the header, wide screens only.
    //
    // A button dressed as a field rather than a second input. The search is a
    // window of its own -- results, keyboard navigation, paging and the Ctrl+K
    // binding all live in assets/js/pg_panel_search.js -- and a real input out
    // here would be a second implementation of every one of them. This opens
    // the same window, so there is one search with two ways in, and the compact button
    // in the right cluster stands down while this is on screen.
    //
    // The toolbar gets it too. It did not use to: output_toolbar() filled the
    // middle of the header there with a row of buttons, so a centred field had
    // nowhere to go and came out narrow and pushed to the left. Those buttons
    // are in the page panel now and the middle is empty, which is the only
    // thing that was ever in the way.
    //
    // Not on the screens that hide the menu (the visual editor): those are
    // immersive tools and keep the compact button they have always had.
    // Site Settings is a dialog that opens over whatever screen the operator
    // is on, so both halves of it are printed here rather than in the footer:
    // the visual editor is a full-height application that never calls
    // output_footer(), and a setting is wanted from it as much as from any
    // other screen.
    //
    // Not in the toolbar. That header is the thin strip inside the frame of
    // the site being edited, and a dialog the size of the viewport has
    // nowhere to open there.
    $output_settings_button = '';
    $output_settings_modal  = '';

    if ($toolbar != true && is_array($user)) {
        $output_settings_button = pg_settings_modal_button($user);
        $output_settings_modal  = pg_settings_modal_markup($user);
    }

    // Help for the screen on view, beside the settings. Not in the toolbar,
    // for the same reason as the settings: that header is a thin strip inside
    // the frame of the site being edited, and its account menu already
    // carries the same link. Not on a phone either, where the row has no
    // room left; the account menu is the way there.
    $output_help_button = '';
    // In the drawer the row has room at every width.
    // Below 768px the bar draws no heading: the screen's name stands in one
    // line under the breadcrumb strip instead (pg_header_phone_name()). A back
    // arrow then moves onto that line, so the
    // strip's copy is drawn from 768px only and a strip left with nothing else
    // in it is not drawn below 768px either. Only one copy shows at any width,
    // the other is display: none, so one arrow is ever in the Tab order.
    $output_phone_name = pg_header_phone_name($properties['heading'] ?? '', $properties['breadcrumb'] ?? array(), $bar_in_drawer, $output_cancel_button);
    $output_strip_class = 'pg-breadcrumb pg-print-none';
    if (($output_cancel_button !== '') && ($output_phone_name !== '')) {
        $output_cancel_button = str_replace('class="pg-backbtn no-popover"', 'class="pg-backbtn pg-backbtn-wide no-popover"', $output_cancel_button);
        if (($output_breadcrumb_trail === '') && ($output_back_link === '')) {
            $output_strip_class .= ' pg-breadcrumb-wide';
        }
    }

    if ($output_breadcrumb_trail !== '' || $output_cancel_button !== '') {
        $output_breadcrumb = '<div class="' . $output_strip_class . '">' . $output_cancel_button . $output_breadcrumb_trail . $output_back_link . '</div>';
    }

    $help_nav_class = $bar_in_drawer ? 'navbar-nav' : 'navbar-nav d-none sm:d-flex';

    if (($help_url !== '') && ($toolbar != true)) {
        $output_help_button = '
                <ul class="' . $help_nav_class . '">
                    <li class="nav-item no-popover" title="' . h(lang('Help for this screen')) . ' (F1)">
                        <a id="help_button" class="nav-link nav-link-sm no-popover" href="' . h($help_url) . '" target="_blank" rel="noopener" aria-label="' . h(lang('Help for this screen')) . '">
                            <span class="bi bi-question-circle" aria-hidden="true"></span>
                        </a>
                    </li>
                </ul>';
    }

    $output_header_search = '';
    if (empty($properties['hide_menu'])) {
        $output_header_search = '
                <div class="pg-searchbar pg-search-enable d-none">
                    <button type="button" class="pg-searchbar-field no-popover" data-pg-search-open aria-haspopup="dialog">
                        <span class="bi bi-search pg-searchbar-icon" aria-hidden="true"></span>
                        <span class="pg-searchbar-text">' . lang('Search...') . '</span>
                        <span class="pg-searchbar-kbd" aria-hidden="true"><span data-pg-mod>Ctrl</span>+K</span>
                    </button>
                </div>';
    }

    // The tour engine is only sent where there is a tour to run.  The tour of
    // the frame stands down on toolbar screens; a screen that brought a tour of
    // its own still needs the engine, so both are asked before deciding.
    $output_tour_of_frame = pg_tour_shell_head($toolbar);
    $output_tour_head = '';

    if (($output_tour_of_frame !== '') || ((isset($properties['tour'])) && ($properties['tour'] != ''))) {
        $output_tour_head = pg_tour_assets() . $output_tour_of_frame;
    }

    // The Feedback row and its window (pg_vendor_feedback_shown()).
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/vendor_feedback.php');

    // No tour of the frame here means no entry to play it with either: a menu
    // item that answers nothing is worse than one that is not there.
    $output_account_menu = pg_account_menu($user, array(
        'parent_target' => $output_parent_target,
        'help_url' => $help_url,
        'tour' => ($output_tour_of_frame !== ''),
        'workspace' => $output_workspace_rights,
        'ask' => $output_ask_shown,
    ));

    // The sheet of keyboard shortcuts, opened with the ? key and from the
    // search box rather than from a row of any menu.
    $output_shortcuts_dialog = pg_shortcuts_dialog();

    // The Send feedback window the account menu's Feedback row opens; none
    // under a private label or in demo mode, where the row is not drawn.
    if (pg_vendor_feedback_shown(defined('PRIVATE_LABEL') && PRIVATE_LABEL, pg_demo())) {
        $output_shortcuts_dialog .= pg_vendor_feedback_dialog();
    }

    // The search button and the bell, in the bar or in the drawer.
    $output_search_button = '
                <ul class="navbar-nav d-none" id="EnableSearch">
                    <li class="nav-item  no-popover"  title="' . lang('Search') . ' (Ctrl+K | &#8984;+K)">
                        <button type="button" class="btn" data-pg-search-open aria-haspopup="dialog" aria-label="' . lang('Search') . '"><span class="bi bi-search"></span></button>
                    </li>
                </ul>';

    $output_bell_button = '
                <ul class="navbar-nav">
                    <li class="nav-item no-popover" title="' . lang('Notifications') . ' (Ctrl+Q)">
                        <button type="button" id="notification_toggle" class="nav-link nav-link-sm no-popover" data-bs-toggle="drawer" data-bs-target="#notifications" aria-controls="notifications" aria-haspopup="dialog">
                            <span class="visually-hidden">' . h(lang('Notifications')) . '</span>
                            <span class="has-notification-icon bi bi-bell"></span>
                        </button>
                        <script type="application/json" id="pg-push-config">' . json_encode(array(
                            // The worker is registered at this address, so a
                            // changed file is a changed registration and the
                            // browser installs it on the next panel load. Left
                            // to its own revalidation a browser can keep an old
                            // worker for a day, which on a phone means an old
                            // worker until somebody notices.
                            'version' => (string) @filemtime(PG_FUNCTIONS_DIR . '/sw.js'),
                            'strings' => array(
                                'title' => lang('Notification'),
                                'body' => lang('There is something new in your panel.'),
                                // The worker's offline notice (offline.html).
                                'offline_title' => lang('You are offline'),
                                'offline_body' => lang('The panel cannot be reached right now. Check the connection and try again.'),
                                'offline_retry' => lang('Retry'),
                                'on' => lang('Turn off'),
                                'off' => lang('Turn on'),
                                'working' => lang('Please wait') . '...',
                                'state_on' => lang('On'),
                                'state_off' => lang('Off'),
                                'state_blocked' => lang('Blocked'),
                                'installed_first' => lang('Add the panel to your home screen first, then turn notifications on from there.'),
                                'dismissed' => lang('The browser did not show the permission prompt. Allow notifications from the site settings in your browser, then try again.'),
                                'not_ready' => lang('Notifications are not ready in this browser yet. Reload the page and try again.'),
                                'blocked' => lang('Notifications are turned off for this site. Turn them on in the browser, or in the notification settings of the installed application.'),
                                // Under the bell's "Notifications are off for this site".
                                'blocked_hint' => lang('Turn them on in the browser, or in the notification settings of the installed application.')
                            )
                        ), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>
                    </li>
                </ul>';

    // The top bar; on a drawer-only screen its controls stand in the drawer
    // instead, and the sidebar holds them around the menu.
    $output_navbar = '';
    if ($bar_in_drawer) {
        $output_software_sidebar = '
        <div class="software-sidebar position-fixed pg-print-none bg-software-navbar backdrop">' . pg_menu_drawer_bar($output_menu_nav, array(
            'logo' => $output_logo,
            'home' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/welcome.php',
            'parent_target' => $output_parent_target,
            'tools' => array($output_search_button, $output_quick_note, $output_help_button, $output_settings_button, $output_bell_button),
            'site' => $output_drawer_site_link,
            'account' => $output_account_menu,
        )) . '
        </div>';
    } else {
        if ($output_menu_nav !== '') {
            $output_software_sidebar = '
        <div class="software-sidebar position-fixed pg-print-none bg-software-navbar backdrop">' . $output_menu_nav . '
        </div>';
        }

        $output_navbar = '
        <div class="software-navbar fixed-top pg-print-none ">
            <nav id="header" class="z-1 position-sticky h-100 p-0 top-0 start-100 navbar navbar-expand bg-software-navbar backdrop" aria-label="' . h(lang('Top Bar')) . '">
                <ul class="navbar-nav">
                    ' . $output_menu_mode_button . '

                    <li class="nav-item pg-brand-item">
                        <a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/welcome.php"' . $output_parent_target . ' class="nav-link rounded-pill fw-bolder">
                            ' . $output_logo . '
                        </a>
                    </li>
                </ul>
                <ul class="navbar-nav d-none lg:d-flex"><li class="vh nav-item pe-1 me-1 border-end my-auto"></li></ul>
                ' . $output_heading . '
                <ul class="navbar-nav mx-auto"></ul>
                ' . $output_header_search . '
                
                ' . output_toolbar($toolbar) . '
                <div class="pg-rightcluster">
                ' . $output_search_button . '
                ' . $output_quick_note . '
                ' . $output_help_button . '
                ' . $output_settings_button . '
                ' . $output_ask_button . '
                ' . $output_bell_button . '
                <ul class="navbar-nav">
                    ' . $output_account_menu . '
                </ul>
                ' . $output_home_button . '
                ' . $output_toolbar_toggle_button . '
                </div>
            </nav>
        </div>';
    }

    // The favicon: the tile of the row the menu marks (output_menu() records
    // it), with the dot when that row as drawn has a count (the bell's unread
    // count is added by backend.src.js); the Pinegrap Premium screen keeps
    // the app icon.
    if (isset($properties['favicon']) && ($properties['favicon'] === 'app')) {
        $output_favicon = pg_panel_favicon_app_links(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY);
    } else {
        $output_favicon = pg_panel_favicon_links(
            pg_panel_favicon_row(),
            isset($output_menu) && pg_panel_favicon_own_row_count($output_menu),
            OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY
        );
    }

    $output = '<!DOCTYPE html>
    <html lang="' . h(lang(array('info' => ''))) . '">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width,minimum-scale=1">
        <title>' . $software_page_title . $software_title . h($_SERVER['HTTP_HOST']) . ' </title>
        <meta name="application-name" content="' . $output_application . '">
        <meta name="color-scheme" content="light dark">
        ' . $output_software_metanames . '
        <link rel="help" type="text/markdown" href="' . h(pg_agent_guide_url($agent_guide_topic)) . '">
        ' . $output_favicon . '
        <meta name="theme-color" content="#111111" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="#222222" media="(prefers-color-scheme: dark)">
        ' . output_control_panel_header_includes($help_topic) . '
        ' . $output_tour_head . '
        ' . $output_ask_script . '
        ' . (isset($properties['head']) ? $properties['head'] : '') . '
    </head>
    <body class="' . $output_body_class . '">
    ' . pg_output_email_off_open() . '
    ' . pg_preloader_markup() . '
    <a class="pg-skip-link" href="#content">' . lang('Skip to main content') . '</a>
    <div class="software-container ' . $menu_expanded_class . $menu_hidden_class . $menu_drawer_class . '"' . $menu_navigator_attribute . '>
        ' . $output_navbar . '
        ' . $output_bell_drawer . $output_software_sidebar . $output_settings_modal . $output_ask_drawer . '
        ' . $output_shortcuts_dialog . '

        <div class="software-content' . ($output_section_nav_slot !== '' ? ' pg-awaiting-rail' : '') . '">
        ' . $output_section_nav_slot . '
        ' . $output_breadcrumb . '
        ' . $output_phone_name . '
        ';

    return $output;
}

/**
 * The line that names a screen below 768px, where the top bar draws no
 * heading (ui/panel-top-bar-phone.md): the heading's words alone, as plain
 * text, in a rank-1 heading the stylesheet draws only below 768px, so one
 * h1 shows at every width. No line for a screen with no heading, for one
 * whose breadcrumb trail already ends in the same words (compared as plain
 * text) or for one with no top bar (the main menu's drawer holds its
 * controls). Given the screen's back arrow, the line is a row holding the
 * arrow and then the name (div.pg-phone-head), so the arrow takes no row of
 * its own on a phone.
 *
 * @param string $heading    the heading output_header() was given; may hold markup
 * @param array  $breadcrumb output_header()'s breadcrumb, [['label' => …], …]
 * @param bool   $no_bar     true when the screen prints no top bar
 * @param string $back       the screen's back arrow (button.pg-backbtn), or
 *                           '': given, the arrow and the name share one row,
 *                           the arrow first (before the name in Tab order)
 * @return string the markup, or ''
 */
function pg_header_phone_name($heading, $breadcrumb, $no_bar = false, $back = '')
{
    $plain = function ($text) {
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    };
    $name = $plain($heading);

    if ($no_bar || ($name === '')) {
        return '';
    }

    $last = '';

    foreach (is_array($breadcrumb) ? $breadcrumb : array() as $crumb) {
        if (is_array($crumb) && isset($crumb['label'])) {
            $last = $plain($crumb['label']);
        }
    }

    if ($last === $name) {
        return '';
    }

    if ((string) $back !== '') {
        return '<div class="pg-phone-head pg-print-none">' . $back . '<h1 class="pg-phone-name">' . h($name) . '</h1></div>';
    }

    return '<h1 class="pg-phone-name pg-print-none">' . h($name) . '</h1>';
}

/**
 * The address of the guide for AI agents through the panel's session
 * (agent_guide.php): the topic list, or one topic. Printed as the panel
 * head's rel="help" link and as the account menu's "AI agent guide" row.
 *
 * @param string $topic a guide topic id, or '' for the list
 * @return string
 */
function pg_agent_guide_url($topic = '')
{
    return PATH . SOFTWARE_DIRECTORY . '/agent_guide.php' . (($topic !== '') ? '?topic=' . rawurlencode($topic) : '');
}

/**
 * The guide topic the panel's foot links to. output_header() notes it, and
 * output_footer() reads it: the foot is printed without the screen's
 * properties.
 *
 * @param string|false|null $topic a topic id ('' for the list), false for a
 *                                 screen without the line, null to read only
 * @return string|false false until a header of a panel screen was drawn
 */
function pg_agent_guide_foot_topic($topic = null)
{
    static $noted = false;

    if ($topic !== null) {
        $noted = $topic;
    }

    return $noted;
}

/**
 * The line of the panel's foot that names the guide for AI agents: the link
 * and what it gives, then the documentation's index, which a private label
 * leaves out. It is text a person reads too: it says what the guide holds and
 * asks nothing of anybody.
 *
 * @param string|false $topic         pg_agent_guide_foot_topic()
 * @param bool         $signed_in     true in a signed-in session: the guide
 *                                    answers no other
 * @param bool         $private_label
 * @return string the paragraph, or ''
 */
function pg_agent_guide_foot($topic, $signed_in, $private_label)
{
    if (($topic === false) || !$signed_in) {
        return '';
    }

    $guide = '<a href="' . h(pg_agent_guide_url($topic)) . '" target="_blank" rel="noopener"><i class="bi bi-robot me-1" aria-hidden="true"></i>' . lang('AI agent guide') . '</a>';

    $line = lang(array('string' => '{var:1}: what this account can open on this site and the short way to each job, for an assistant working in this browser.', 'vars' => array($guide)));

    if (!$private_label) {
        $address = 'https://pinegrap.com/llms.txt';
        $line .= ' ' . lang(array('string' => 'Pinegrap CMS full documentation: {var:1}', 'vars' => array('<a href="' . $address . '" target="_blank" rel="noopener">' . $address . '</a>')));
    }

    return '<p class="mx-auto small mb-0 fg-secondary text-center">' . $line . '</p>';
}

/**
 * The account menu at the right end of the header: the button (picture,
 * name, licence gem) and the menu it opens, as one item of the header's
 * navbar list.
 *
 * Where the menu opens is the stylesheet's business (backend.src.css,
 * "Account menu"): a card under the right edge of the header, or on a phone
 * a sheet over everything below the header. Both are fixed to the viewport
 * rather than hung from the button, because Bootstrap leaves Popper out of
 * dropdowns inside a .navbar and nothing else would keep the menu on the
 * screen.
 *
 * $options:
 *   parent_target  ' target="_parent"' when the header is drawn inside the
 *                  toolbar frame, '' otherwise
 *   help_url       the documentation of the screen on view, or ''
 *   tour           true when the tour of the frame can be played here
 *   workspace      ws_rights() of the signed-in user, or null
 *   ask            true when the top bar draws "Ask the assistant": its
 *                  item stands here too (pg_assistant_panel_menu_row())
 *
 * @param array $user    the signed-in user (validate_user())
 * @param array $options
 * @return string
 */
function pg_account_menu($user, $options = array())
{
    $parent_target = isset($options['parent_target']) ? (string) $options['parent_target'] : '';
    $help_url = isset($options['help_url']) ? (string) $options['help_url'] : '';
    $workspace = isset($options['workspace']) ? $options['workspace'] : null;
    $private_label = (defined('PRIVATE_LABEL') && PRIVATE_LABEL);
    $software_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY;
    $username = (string) ($_SESSION['sessionusername'] ?? '');

    // The person behind the login, in one round trip: the name and the
    // picture of the address book entry the user is linked to.
    $person = db_item(
        "SELECT contacts.file_id AS contact_file_id,
                contacts.image AS contact_image,
                contacts.first_name AS contact_first_name,
                contacts.last_name AS contact_last_name,
                contacts.business_country AS contact_country,
                files.name AS file_name,
                files.timestamp AS file_timestamp
            FROM user
            LEFT JOIN contacts ON contacts.id = user.user_contact
            LEFT JOIN files ON files.id = contacts.file_id
            WHERE user.user_id = '" . e(USER_ID) . "'"
    );

    $first_name = trim((string) ($person['contact_first_name'] ?? ''));
    $last_name = trim((string) ($person['contact_last_name'] ?? ''));
    $named = (($first_name !== '') || ($last_name !== ''));
    $display_name = $named ? pg_person_name($first_name, $last_name, $person['contact_country'] ?? '') : $username;

    $picture = '';

    if (!empty($person['contact_file_id']) && !empty($person['file_name'])) {
        $picture = pg_file_stamped_address(PATH, $person['file_name'], $person['file_timestamp'] ?? 0);
    } elseif (!empty($person['contact_image'])) {
        $picture = pg_contact_image_address($person['contact_image']);
    }

    $has_photo = ($picture !== '');

    // No picture: the letters of the name, or of the username in a grey
    // square while there is no name in the address book
    // (includes/fn/contacts.php).
    if (!$has_photo) {
        $picture = function_exists('pg_initials_avatar_url')
            ? pg_initials_avatar_url(pg_initials($first_name, $last_name, $username), $named ? 'contact' : 'user', (string) USER_ID)
            : $software_url . '/assets/images/person1.png';
    }

    // The same person as a Bootstrap 6 Avatar: letters on their tone, not
    // the picture of letters, wherever the panel draws them.
    $avatar = array(
        'avatar'      => $has_photo ? $picture : '',
        'avatar_kind' => $has_photo ? 'photo' : ($named ? 'contact' : 'user'),
    ) + pg_avatar_letters(pg_initials($first_name, $last_name, $username), (string) USER_ID);

    $roles = array(
        '0' => lang('administrator'),
        '1' => lang('designer'),
        '2' => lang('manager'),
        '3' => lang('user'));

    $role = isset($roles[(string) $user['role']]) ? $roles[(string) $user['role']] : '';

    // A row of the menu. $extra carries the attributes a row needs beyond the
    // address (the parent target, a new tab); a row that leaves for another
    // tab says so after its label.
    $row = function ($href, $icon, $label, $extra = '', $external = false) {
        return '
                            <li><a class="menu-item" href="' . h($href) . '"' . $extra . '><i class="bi ' . $icon . '" aria-hidden="true"></i><span class="pg-um-text">' . $label . '</span>'
            . ($external ? '<i class="bi bi-box-arrow-up-right pg-um-ext" aria-hidden="true"></i><span class="visually-hidden">' . lang('(opens in a new tab)') . '</span>' : '')
            . '</a></li>';
    };

    $new_tab = ' target="_blank" rel="noopener"';

    // ── Who is signed in ────────────────────────────────────────────────
    // Only an administrator may open a user record, so only they get a link.
    // The close button is for the phone sheet, which covers the screen.
    $identity = '
                                ' . pg_avatar_markup($avatar, '', 'pg-um-avatar') . '
                                <span class="pg-um-idtext">
                                    <span class="pg-um-name">' . h($display_name) . '</span>
                                    <span class="pg-um-sub">' . ($named ? '<span class="pg-um-login">' . h($username) . '</span>' : '') . '<span class="pg-um-role">' . h($role) . '</span></span>
                                </span>';

    if ($user['role'] < 1) {
        $identity = '<a class="pg-um-identity" href="' . h($software_url . '/edit_user.php?id=' . (int) $user['id']) . '"' . $parent_target . '>' . $identity . '<i class="bi bi-chevron-right pg-um-idgo" aria-hidden="true"></i></a>';
    } else {
        $identity = '<span class="pg-um-identity">' . $identity . '</span>';
    }

    $output = '
                            <li class="pg-um-head">
                                ' . $identity . '
                                <button type="button" class="pg-um-close no-popover" data-pg-account-close aria-label="' . h(lang('Close')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                            </li>';

    // ── What is missing of the name and the picture ─────────────────────
    // The form is the first one on every screen while it shows. Ctrl+S
    // (backend.src.js) submits the form around the focus, or the first form
    // when the focus is in none, and hints the shortcut on that form's
    // button: so it is kept out (disable_shortcut), or the shortcut would save
    // the account menu instead of the screen. The script that sends it is
    // pg_contact_quick_init() in backend.src.js.
    if ((!$named || !$has_photo) && function_exists('pg_contact_quick_save') && (USER_ID > 0)) {
        $photo_only = $named;

        $output .= '
                            <li class="pg-um-card" id="pg_contact_quick"' . ($photo_only ? ' data-photo-only' : '') . '>
                                <form data-pg-contact-quick class="disable_shortcut" novalidate
                                    data-api="' . h($software_url . '/api.php') . '"
                                    data-error-type="' . h(lang('The picture has to be a JPEG, PNG or WebP image.')) . '"
                                    data-error-save="' . h(lang('Your details could not be saved.')) . '">
                                    <div class="pg-um-cardtitle"><i class="bi ' . ($photo_only ? 'bi-person-bounding-box' : 'bi-person-exclamation') . '" aria-hidden="true"></i>' . ($photo_only ? lang('Add a profile picture') : lang('Complete your address book details')) . '</div>
                                    <div class="pg-um-cardtext">' . ($photo_only ? lang('Your colleagues then see your face next to your name instead of its initials.') : lang('Your colleagues then see you by your name and its initials instead of your username.')) . '</div>'
            . ($photo_only ? '' : '
                                    <div class="d-flex gap-3 mb-3">
                                        <input type="text" class="form-control form-control-sm" name="first_name" maxlength="50" autocomplete="given-name" placeholder="' . h(lang('First name')) . '" aria-label="' . h(lang('First name')) . '">
                                        <input type="text" class="form-control form-control-sm" name="last_name" maxlength="50" autocomplete="family-name" placeholder="' . h(lang('Last name')) . '" aria-label="' . h(lang('Last name')) . '">
                                    </div>
                                    <input type="tel" class="form-control form-control-sm mb-3" name="mobile_phone" maxlength="50" autocomplete="tel" placeholder="' . h(lang('Mobile phone (optional)')) . '" aria-label="' . h(lang('Mobile phone (optional)')) . '">') . '
                                    <div class="d-flex align-items-center gap-3 mb-3">
                                        <img src="' . h($picture) . '" alt="" width="36" height="36" class="pg-um-cardpic" data-pg-contact-preview>
                                        <label class="btn btn-sm btn-outline theme-secondary rounded-pill mb-0 text-nowrap">
                                            <i class="bi bi-image me-1" aria-hidden="true"></i>' . ($has_photo ? lang('Change the picture') : lang('Choose a picture')) . '
                                            <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="visually-hidden">
                                        </label>'
            . ($photo_only ? '' : '<span class="small fg-secondary text-nowrap">' . lang('Optional') . '</span>') . '
                                    </div>
                                    <div class="d-flex align-items-center gap-3">
                                        <button type="submit" class="pg-button pg-button-fill">' . lang('Save') . '</button>'
            . ($photo_only ? '<button type="button" class="btn btn-sm btn-link fg-secondary px-1" data-pg-contact-later>' . lang('Not now') . '</button>' : '') . '
                                        <span class="small fg-danger" data-pg-contact-error role="alert"></span>
                                    </div>
                                </form>
                            </li>';
    }

    // ── Licence and appearance ──────────────────────────────────────────
    $output .= license_check(array('output' => 'bar')) . '
                            <li class="pg-um-theme">
                                <span class="pg-um-label" id="pg_um_theme_label">' . lang('Appearance') . '</span>
                                <span class="pg-um-themeswitch" role="group" aria-labelledby="pg_um_theme_label">
                                    <button type="button" id="theme-light" class="pg-um-themebtn no-popover" data-bs-theme-value="light" title="' . h(lang('Light')) . '" aria-label="' . h(lang('Light')) . '"><i class="bi bi-sun" aria-hidden="true"></i></button>
                                    <button type="button" id="theme-dark" class="pg-um-themebtn no-popover" data-bs-theme-value="dark" title="' . h(lang('Dark')) . '" aria-label="' . h(lang('Dark')) . '"><i class="bi bi-moon-stars" aria-hidden="true"></i></button>
                                    <button type="button" id="theme-auto" class="pg-um-themebtn no-popover" data-bs-theme-value="auto" title="' . h(lang('Auto')) . '" aria-label="' . h(lang('Auto')) . '"><i class="bi bi-circle-half" aria-hidden="true"></i></button>
                                </span>
                            </li>
                            <li><hr class="menu-divider"></li>';

    // ── The account's own places ────────────────────────────────────────
    // The account page is found only when the link is followed: the lookup
    // can scan every designed page's tree (my_account_link.php).
    // The person's own status, above My Account: a team member's only
    // (includes/workspace/person_status_screen.php).
    if (function_exists('ws_person_status_menu_row')) {
        $output .= ws_person_status_menu_row($workspace, (int) $user['id'], $software_url, $parent_target);
    }

    $output .= $row($software_url . '/my_account_link.php', 'bi-person', lang('My Account'), $parent_target);

    // "Ask the assistant", also where the bar has no room for its button.
    if (!empty($options['ask']) && function_exists('pg_assistant_panel_menu_row')) {
        $output .= pg_assistant_panel_menu_row();
    }

    // Connected applications (connected_apps.php), offered while the site has
    // an OAuth application switched on: that is when a person can have one.
    // Read without the db() helpers, which treat a failed query as fatal, so
    // that a screen drawn before the upgrade has added the column still opens.
    $oauth_on = @mysqli_query(db::$con, "SELECT 1 FROM api_apps WHERE kind = 'oauth' AND status = 'active' LIMIT 1");

    if ($oauth_on && (mysqli_num_rows($oauth_on) > 0)) {
        $output .= $row($software_url . '/connected_apps.php', 'bi-plug', lang('Connected applications'), $parent_target);
    }

    // Pair a device (device_pairing.php), offered while a device application
    // is switched on and the account has something a device could be used
    // for: the same two conditions the screen and POST /auth/pair ask. The
    // cheap query comes first, so the API files load only on sites that use
    // devices.
    $device_on = @mysqli_query(db::$con, "SELECT 1 FROM api_apps WHERE kind = 'device' AND status = 'active' AND (expires_at = 0 OR expires_at > " . time() . ") LIMIT 1");

    if ($device_on && (mysqli_num_rows($device_on) > 0)) {
        pg_api_panel_require('scopes');
        pg_api_panel_require('devices');

        if (api_device_account_has_rights($user)) {
            $output .= $row($software_url . '/device_pairing.php', 'bi-qr-code', lang('Pair a device'), $parent_target);
        }
    }

    // Calendar subscription (workspace_calendar_feed.php), offered to the
    // members of the team while the workspace is on: a person's own address
    // for the calendar on their phone or computer.
    if ($workspace && !empty($workspace['member'])) {
        $output .= $row($software_url . '/workspace_calendar_feed.php', 'bi-calendar-plus', lang('Calendar subscription'), $parent_target);
    }

    // The start page, while the user can open the page it names.
    if (!empty($user['home'])) {
        $start_page_name = pg_user_start_page_name($user['id'], $user['role'], $user['home']);

        if ($start_page_name != '') {
            $output .= $row(OUTPUT_PATH . encode_url_path($start_page_name), 'bi-bookmark-star', lang('My Start Page'), $parent_target);
        }
    }

    // Install the panel as an application. Hidden until the browser says it
    // can be installed (beforeinstallprompt, backend.src.js); a private label
    // does not name the software.
    $output .= '
                            <li id="pg_install_app" class="d-none"><a class="menu-item" href="#" role="button" data-pg-install><i class="bi bi-download" aria-hidden="true"></i><span class="pg-um-text">' . ($private_label ? lang('Install as an app') : lang('Install Pinegrap')) . '</span></a></li>';

    // ── Help and support ────────────────────────────────────────────────
    $help = '';

    // Plays the tour of the frame again. It belongs beside Help rather than
    // on any one screen, because what it explains is the furniture every
    // screen sits in; includes/fn/tour.php answers the click on #tour_link.
    if (!empty($options['tour'])) {
        $help .= '
                            <li id="tour_link"><a class="menu-item" href="#" role="button"><i class="bi bi-compass" aria-hidden="true"></i><span class="pg-um-text">' . lang('Interface tour') . '</span></a></li>';
    }

    // The guide for an AI agent that works in this browser: Markdown about
    // this site, read with the same session (agent_guide.php).
    $help .= $row(pg_agent_guide_url(), 'bi-robot', lang('AI agent guide'), $new_tab, true);

    if (!$private_label) {
        // A plain link to the documentation of this screen, so a middle
        // click, a copied address and a new tab all work like any other link.
        // F1 follows it too (backend.src.js), which is why it keeps its id.
        if ($help_url !== '') {
            $help .= str_replace('<li>', '<li id="help_link">', $row($help_url, 'bi-question-circle', lang('Help'), $new_tab, true));
        }

        $help .= $row('https://kodpen.com/iletisim', 'bi-headset', lang('Developer Customer Support'), $new_tab, true);

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/vendor_feedback.php');

        // Send feedback: a window of the panel (pg_vendor_feedback_dialog(),
        // printed with the page), never in demo mode.
        if (pg_vendor_feedback_shown(false, pg_demo())) {
            $help .= '
                            <li><a id="feedback_link" class="menu-item" href="#" role="button" aria-haspopup="dialog" aria-controls="pg_feedback"><i class="bi bi-chat-square-heart" aria-hidden="true"></i><span class="pg-um-text">' . lang('Feedback') . '</span></a></li>';
        }
    } else {
        // A private label brings its own links in place of the software's.
        for ($i = 1; $i <= 5; $i++) {
            $label = defined('FOOTER_LINK_' . $i . '_LABEL') ? (string) constant('FOOTER_LINK_' . $i . '_LABEL') : '';
            $url = defined('FOOTER_LINK_' . $i . '_URL') ? (string) constant('FOOTER_LINK_' . $i . '_URL') : '';

            if ($label === '') {
                continue;
            }

            $help .= ($url !== '')
                ? $row($url, 'bi-link-45deg', h($label), $new_tab, true)
                : '
                            <li><span class="menu-text pg-um-note"><i class="bi bi-info-circle" aria-hidden="true"></i><span class="pg-um-text">' . h($label) . '</span></span></li>';
        }
    }

    if ($help !== '') {
        $output .= '
                            <li><hr class="menu-divider"></li>
                            <li class="pg-um-section">' . lang('Help & Support') . '</li>' . $help;
    }

    // ── The way out, and what is running ────────────────────────────────
    // No colour on the row: menus carry none, the icon says what it does.
    $environment = '';

    if (($user['role'] < 3) && pg_development_mode()) {
        $environment = '<span class="pg-um-metaitem pg-um-env" title="' . h(lang('Environment')) . '">' . lang('Development') . '</span>';
    }

    $output .= '
                            <li><hr class="menu-divider"></li>'
        . $row($software_url . '/logout.php?token=' . urlencode($_SESSION['software']['token'] ?? ''), 'bi-box-arrow-right', lang('Logout'), $parent_target) . '
                            <li class="pg-um-meta">
                                <span class="pg-um-metaitem" title="' . h(lang('Version')) . '">' . h(VERSION) . '</span>
                                <span class="pg-um-metaitem" title="' . h(lang('Edition')) . '">' . h(EDITION) . '</span>' . $environment . '
                            </li>';

    // ── The button ──────────────────────────────────────────────────────
    // The licence state rides on the picture as a gem in the upper corner,
    // where a presence dot never sits. text-bg-* pairs the ink with the fill,
    // which matters because warning is the one state a white glyph cannot
    // sit on. '' when no subscription key is configured. While a Pinegrap AI
    // campaign runs the gem is a gift, and the title names the campaign.
    $badge = '';
    $badge_color = license_check(array('output' => 'badge'));

    if ($badge_color !== '') {
        $campaign = license_check(array('output' => 'campaign'));
        $badge_title = lang('Premium features access status') . (($campaign !== null) ? ' · ' . $campaign['label'] : '');
        $badge = '<span class="pg-lic-badge no-popover bg-' . h($badge_color) . ' fg-contrast-' . h($badge_color) . '" title="' . h($badge_title) . '"><i class="bi ' . (($campaign !== null) ? 'bi-gift' : 'bi-gem') . '" aria-hidden="true"></i></span>';
    }

    return '
                    <li class="nav-item pg-menu-wrap no-arrow pg-account">
                        <button type="button" id="user_menu_toggle" class="btn btn-solid theme-secondary pg-acctbtn pg-menu-caret" data-bs-toggle="menu" data-bs-placement="bottom-end" data-bs-display="static" data-bs-auto-close="outside" aria-expanded="false" aria-haspopup="true" aria-controls="user_menu" title="' . h(lang('My Menu')) . '">
                            <span class="pg-avwrap">
                                ' . pg_avatar_markup($avatar, '', 'pg-avatar') . '' . $badge . '
                            </span>
                            <span class="pg-acctname d-none lg:d-inline">' . h($display_name) . '</span>
                            <i class="bi bi-chevron-down pg-chev" aria-hidden="true"></i>
                        </button>
                        <ul id="user_menu" class="menu pg-menu-end pg-usermenu backdrop" aria-labelledby="user_menu_toggle">' . $output . '
                        </ul>
                    </li>';
}

/**
 * The state of the main menu on a wide screen, from the value its controls
 * keep in the softwaremenustatus cookie (backend.src.js).
 *
 *   expanded   icons and labels
 *   collapsed  the icon rail; also what anything unknown or missing means
 *   hidden     no menu, the screen has the whole width
 *
 * Below the lg breakpoint the menu is a drawer, open or shut, and this state
 * is set aside until the window is wide again.
 *
 * @param mixed $value
 * @return string
 */
function pg_menu_state($value)
{
    $value = is_string($value) ? $value : '';

    return in_array($value, array('expanded', 'collapsed', 'hidden'), true) ? $value : 'collapsed';
}

/**
 * The state of the main menu on a navigator screen, a screen whose own way
 * around sits in a panel of the menu (the Workspace list, the explorer's
 * tree), from its softwaremenunav cookie: open, unless it was narrowed to
 * the rail there. Never hidden. The other screens keep softwaremenustatus.
 *
 * @param mixed $value
 * @return string expanded or collapsed
 */
function pg_menu_navigator_state($value)
{
    return ($value === 'collapsed') ? 'collapsed' : 'expanded';
}

/**
 * Whether the menu being drawn holds the screen's own navigation: a panel
 * output_menu() prints to open by itself (data-pg-menu-auto). output_menu()
 * raises the flag; output_header() reads it once the menu is built.
 *
 * @param bool|null $set true to raise it
 * @return bool
 */
function pg_menu_navigator($set = null)
{
    static $navigator = false;

    if ($set === true) {
        $navigator = true;
    }

    return $navigator;
}

/**
 * Which parts of the main menu output_header() draws for a screen.
 *
 * hide_menu draws no menu and no bar button (the section rail and the search
 * field read it on their own). menu_drawer draws the menu as the phone's
 * drawer at every width: the sidebar is printed, the bar button is not (the
 * screen brings its own opener, marked data-pg-menu-drawer-toggle) and the
 * container carries menu-drawer-only, under which the menu takes no column
 * and no wide-screen state applies. menu_drawer wins over hide_menu.
 * bar_in_drawer goes with it: such a screen draws no top bar, its controls
 * stand at the head and the foot of the drawer (pg_menu_drawer_bar()).
 *
 * @param array $properties output_header()'s properties
 * @return array sidebar, button, drawer_only and bar_in_drawer, each a bool
 */
function pg_menu_shell_parts($properties)
{
    if (!is_array($properties)) {
        $properties = array();
    }

    $drawer = !empty($properties['menu_drawer']);
    $hidden = !empty($properties['hide_menu']);

    return array(
        'sidebar' => ($drawer || !$hidden),
        'button' => (!$drawer && !$hidden),
        'drawer_only' => $drawer,
        'bar_in_drawer' => $drawer,
    );
}

/**
 * The main menu's drawer on a screen that draws no top bar (Page Design
 * Studio, menu_drawer): the bar's controls stand in it instead.
 *
 * The head is the logo, leading to the panel's home, and the button that
 * shuts the drawer; under it one row of the bar's tools (search, quick note,
 * help for this screen, Site Settings, notifications). The main menu follows
 * as it is, and the foot holds Go to Site and the account menu, which opens
 * upward over the drawer. The whole is #header, so every control keeps the
 * rules and the scripts it has in the bar; the stylesheet lays it out as a
 * column (backend.src.css, "The top bar in the drawer").
 *
 * $controls:
 *   logo           the logo's markup, as in the bar
 *   home           the address of the panel's home
 *   parent_target  ' target="_parent"' inside a frame, '' otherwise
 *   tools          the tools' markup, each in its own list, in order
 *   site           the Go to Site link
 *   account        the account menu's list item (pg_account_menu())
 *
 * @param string $menu     the main menu (nav#menu)
 * @param array  $controls
 * @return string
 */
function pg_menu_drawer_bar($menu, $controls)
{
    $controls += array(
        'logo' => '',
        'home' => '',
        'parent_target' => '',
        'tools' => array(),
        'site' => '',
        'account' => '',
    );

    $hide = lang('Hide menu');

    return '
                <div id="header" class="pg-drawer-bar">
                    <div class="pg-db-head">
                        <ul class="navbar-nav">
                            <li class="nav-item pg-db-brand">
                                <a href="' . h($controls['home']) . '"' . $controls['parent_target'] . ' class="nav-link rounded-pill fw-bolder">
                                    ' . $controls['logo'] . '
                                </a>
                            </li>
                        </ul>
                        <button type="button" class="pg-icon-button pg-db-close no-popover" data-pg-menu-drawer-close aria-controls="menu" aria-label="' . h($hide) . '" title="' . h($hide) . '"><span class="bi bi-x-lg" aria-hidden="true"></span></button>
                    </div>
                    <div class="pg-rightcluster pg-db-tools">
                        ' . implode('', (array) $controls['tools']) . '
                    </div>
                    ' . $menu . '
                    <div class="pg-rightcluster pg-db-foot">
                        ' . $controls['site'] . '
                        <ul class="navbar-nav pg-db-account">' . trim($controls['account']) . '</ul>
                    </div>
                </div>';
}

/**
 * The button at the left end of the bar that sets how the main menu shows.
 *
 * On a wide screen each click moves the menu on to the next of its three
 * states: mini (the icon rail), open (icons and labels), hidden (no column),
 * then mini again; on a navigator screen (pg_menu_navigator()) it only
 * switches between open and mini, kept in softwaremenunav, and never hides
 * the menu. Ctrl+D presses it. On a phone the menu is a drawer and the
 * button slides it in and out. Its picture is the state the menu is in: every
 * picture is printed and the stylesheet shows the one that fits the state and
 * the width, so the right one is there before any script has run. The label
 * follows in backend.src.js, from the data-label-* attributes.
 *
 * @param string $state pg_menu_state()
 * @return string
 */
function pg_menu_mode_button($state)
{
    $state = pg_menu_state($state);
    $names = array(
        'collapsed' => lang('Mini'),
        'expanded' => lang('Expanded'),
        'hidden' => lang('Hidden'));
    $label = lang('Menu view') . ': ' . $names[$state];

    return '
                    <li class="nav-item pg-menu-toggle-item">
                        <button type="button" id="menu_mode_toggle" class="btn btn-link pg-link-body-emphasis no-popover" aria-controls="menu" aria-expanded="' . (($state !== 'hidden') ? 'true' : 'false') . '" aria-label="' . h($label) . '" title="' . h($label) . ' (Ctrl+D)" data-label-view="' . h(lang('Menu view')) . '" data-label-collapsed="' . h($names['collapsed']) . '" data-label-expanded="' . h($names['expanded']) . '" data-label-hidden="' . h($names['hidden']) . '" data-label-show="' . h(lang('Show menu')) . '" data-label-hide="' . h(lang('Hide menu')) . '">
                            <i class="bi bi-layout-sidebar-inset pg-mt-collapsed" aria-hidden="true"></i>
                            <i class="bi bi-square-half pg-mt-expanded" aria-hidden="true"></i>
                            <i class="bi bi-layout-sidebar pg-mt-hidden" aria-hidden="true"></i>
                            <i class="bi bi-layout-sidebar pg-mt-shut" aria-hidden="true"></i>
                            <i class="bi bi-layout-sidebar-inset pg-mt-open" aria-hidden="true"></i>
                        </button>
                    </li>';
}

/**
 * The keyboard shortcuts, as a dialog of the header.
 *
 * Not a row of the account menu any more: nobody found them there. The ?
 * key opens the dialog from anywhere outside a text field, and so does the
 * chip the search box offers for "shortcut" (backend.src.js). A <kbd> marked
 * data-pg-mod reads Ctrl and turns into the command key on an Apple device;
 * a row whose third item is false keeps Ctrl there too (Ctrl+Q: Command+Q
 * quits the browser on a Mac before the page sees it).
 *
 * @return string
 */
function pg_shortcuts_dialog()
{
    $groups = array(
        lang('While on the Panel') => array(
            array(array('Ctrl', 'K'), lang('Show/Hide Search Box')),
            array(array('Ctrl', 'S'), lang('Submit Form/Save')),
            array(array('Ctrl', 'Q'), lang('Toggle Notifications'), false),
            array(array('Ctrl', 'D'), lang('Change menu view')),
            array(array('F1'), lang('Help for this screen')),
            array(array('?'), lang('Keyboard Shortcuts'))),
        lang('While on the Pages') => array(
            array(array('Ctrl', 'D'), lang('Toggle Fullscreen Mode')),
            array(array('Ctrl', 'E'), lang('Toggle Edit Mode')),
            array(array('Ctrl', 'G'), lang('Toggle Page or Style Designer')),
            array(array('Ctrl', 'I'), lang('Toggle Page Panel'))));

    $body = '';

    foreach ($groups as $title => $shortcuts) {
        $body .= '
                    <h3 class="pg-keys-title">' . h($title) . '</h3>
                    <dl class="pg-keys">';

        foreach ($shortcuts as $shortcut) {
            $keys = '';

            foreach ($shortcut[0] as $key) {
                $keys .= '<kbd' . ((($key === 'Ctrl') && (($shortcut[2] ?? true) !== false)) ? ' data-pg-mod' : '') . '>' . h($key) . '</kbd>';
            }

            $body .= '
                        <div class="pg-keys-row"><dt>' . $keys . '</dt><dd>' . h($shortcut[1]) . '</dd></div>';
        }

        $body .= '
                    </dl>';
    }

    return '
        <dialog class="dialog pg-keys-modal pg-dialog-centered" id="pg_shortcuts" aria-labelledby="pg_shortcuts_title">
                    <div class="dialog-header">
                        <h2 class="dialog-title" id="pg_shortcuts_title"><i class="bi bi-keyboard" aria-hidden="true"></i>' . h(lang('Keyboard Shortcuts')) . '</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
                    </div>
                    <div class="dialog-body">' . $body . '
                    </div>
        </dialog>';
}

/**
 * The panel's background draw of translated Artifact Canvas pictures and of
 * the drawings the server left to a browser (assets/js/picture_auto.js):
 * its tag with the rows this person may draw, after the Artifact Canvas's
 * loader it draws with. Printed only while a mark says a row may wait (no
 * query while both are clear) and the person's queue is not empty; never
 * for a visitor.
 *
 * @return string HTML
 */
function pg_picture_tr_auto_tag()
{
    if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN) {
        return '';
    }

    // Every panel page asks the marks: the two files that read them, and the
    // whole family only for a row that waits.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_drawing.php');

    // An animation's rows come marked (anim): the script takes one under its
    // bound of frames times pixels. One found too large to copy is left out
    // until its source is saved again.
    return pg_picture_tr_auto_tag_with(function () {
        return pg_picture_tr_marked() || pg_picture_tr_marked(pg_picture_drawing_mark_path());
    }, function () {
        // A drawing whose picture is still missing comes first.
        return array_merge(pg_picture_drawing_queue(), pg_picture_tr_marked() ? pg_picture_tr_queue_kinds(200) : array());
    }, function ($rows) {
        pg_picture_load();
        $file = 'assets/js/picture_auto.js';

        return pg_image_editor_includes() . pg_picture_tr_auto_script(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $file . '?v=' . (int) @filemtime(PG_FUNCTIONS_DIR . '/' . $file), $rows);
    });
}

/**
 * The tag with the mark, the queue and the drawing of the tag handed in:
 * nothing while $marked() is false ($queue is not asked) or the queue is
 * empty; else $render() with each row's picture and language, anim 1 on an
 * animation's row. A row too large to copy (large) is left out. A drawing
 * that waits (pg_picture_drawing_queue()) names its version in place of a
 * language.
 *
 * @param callable $marked () => bool
 * @param callable $queue  () => rows of pg_picture_tr_queue_kinds() and
 *                         pg_picture_drawing_queue()
 * @param callable $render (rows of file_id, language, anim? or file_id,
 *                         drawing) => HTML
 * @return string HTML
 */
function pg_picture_tr_auto_tag_with($marked, $queue, $render)
{
    if (!call_user_func($marked)) {
        return '';
    }

    $rows = call_user_func($queue);
    $list = array();

    foreach (is_array($rows) ? $rows : array() as $row) {
        if (!empty($row['large'])) {
            continue;
        }

        if (!empty($row['drawing'])) {
            $list[] = array('file_id' => (int) $row['file_id'], 'drawing' => (int) $row['drawing']);
            continue;
        }

        $item = array('file_id' => (int) $row['file_id'], 'language' => (string) $row['language']);

        if (!empty($row['animation'])) {
            $item['anim'] = 1;
        }

        $list[] = $item;
    }

    return $list ? (string) call_user_func($render, $list) : '';
}

/**
 * The script's tag: deferred, the rows in its data-rows. Pure.
 *
 * @param string $src
 * @param array  $rows of file_id, language, anim?
 * @return string HTML
 */
function pg_picture_tr_auto_script($src, $rows)
{
    return '<script src="' . h($src) . '" id="pg_picture_auto" data-rows="' . h(json_encode(array_values($rows))) . '" defer></script>';
}

function output_footer($properties = false)
{
    $output_software_labeling = '';
    if (PRIVATE_LABEL != true) {
        $output_software_labeling =
            '<p class="mx-auto small mb-0 fg-secondary">' . lang('Pinegrap Content Management System') . '</p>' .
            '<p class="version_and_copyright mx-auto small mb-0 fg-secondary">v' . VERSION . ' ' . EDITION .
            ' - <i class="bi bi-c-circle" aria-hidden="true"></i> ' . date('Y', time()) . '</p>';
    }

    $output_agent_guide = pg_agent_guide_foot(pg_agent_guide_foot_topic(), defined('USER_LOGGED_IN') && USER_LOGGED_IN, PRIVATE_LABEL == true);

    // The foot stands outside <main>: a landmark names it. An empty landmark
    // is not listed, and with a private label a screen without the guide's
    // line prints no line at all.
    $output_footer_role = (($output_agent_guide . $output_software_labeling) !== '') ? ' role="contentinfo"' : '';

    $output = '
        <div id="footer"' . $output_footer_role . ' class="footer p-5 d-flex flex-wrap justify-content-center md:justify-content-between fg-secondary pg-print-none">
            ' . $output_agent_guide . $output_software_labeling . '
        </div>
        </div>
        </div>
        ' . pg_picture_tr_auto_tag() . '
        ' . pg_output_email_off_close() . '
        </body>
        </html>';

    return $output;
}

function output_footer_secure($properties = false)
{
    $output = '
        </div>
        </div>
        ' . pg_output_email_off_close() . '
        </body>
        </html>';

    return $output;
}

// pg_menu_icon()
// The drawings of the panel's main menu rows: one line family on a 24-unit
// grid, stroked in currentColor at one weight. A row shows its drawing on a
// tile in its category's colour (pg_menu_icon_tile()), so the svg carries no
// colour of its own; .pg-mi-f parts are filled with the line colour and
// .pg-mi-h parts with the menu's ground, to hide the line behind them.
//
// Parts that move on hover are named by data-m (the move) and data-l (a live
// part, the Automation flows dot, which runs while the row carries
// data-pg-flows-running); the moves live in backend.src.css under "Main menu
// icons".
//
// Calendars: today's day of the month, from the site's time zone; the svg
// keeps the site's time of day (data-pg-day, seconds since midnight) and date
// for initMenuDay() in backend.src.js, which rolls the day over at midnight.
//
// $space is the margin class after the icon; the menu's rows pass '' and the
// tile carries the margin. The Artifact Canvas's drawing (design_canvas) is
// shown outside the menu (pg_design_canvas_icon()) and keeps its two colours.
function pg_menu_icon($name, $color_class = '', $space = 'me-3')
{
    $extra = '';

    $icons = array(
        'dashboard' => '<rect data-m="pop" x="3.5" y="3.5" width="7.5" height="17" rx="2"/><rect data-m="pop" style="animation-delay:.08s" x="13.5" y="3.5" width="7" height="7" rx="2"/><rect data-m="pop" style="animation-delay:.16s" x="13.5" y="13.5" width="7" height="7" rx="2"/>',
        'flows' => '<rect x="2.5" y="3.5" width="8" height="6.5" rx="2"/><path d="M10.5 6.75h4a3 3 0 0 1 3 3V14"/><rect data-m="pulse" x="13.5" y="14" width="8" height="6.5" rx="2"/><circle class="pg-mi-f" data-l="run" r="1.4"/>',
        'data' => '<rect x="3.5" y="4" width="17" height="16" rx="2.2"/><path d="M3.5 9.3h17M3.5 14.6h17M9.2 4v16M14.8 4v16"/><rect class="pg-mi-f" data-m="pop" x="15.9" y="15.7" width="3.5" height="3.2" rx=".7"/>',
        'workspace' => '<path d="M9.3 4.5L7.7 19.5M16.3 4.5l-1.6 15"/><path data-m="write" d="M4.5 9h15.5"/><path data-m="write2" d="M4 15h15.5"/>',
        'notes' => '<path d="M5.5 3.5h13a2 2 0 0 1 2 2V14l-6.5 6.5h-8.5a2 2 0 0 1-2-2v-13a2 2 0 0 1 2-2z"/><path data-m="peel" d="M20.5 14H16a2 2 0 0 0-2 2v4.5"/><path d="M7.5 8.5h8M7.5 12h4.5"/>',
        'mail' => '<path d="M3.5 13.5l2.6-8a1.5 1.5 0 0 1 1.4-1h9a1.5 1.5 0 0 1 1.4 1l2.6 8V18a2 2 0 0 1-2 2h-13a2 2 0 0 1-2-2z"/><path d="M3.5 13.5h4.7l1.3 2.5h5l1.3-2.5h4.7"/><path data-m="drop" d="M12 6.5v5M9.9 9.5l2.1 2.1 2.1-2.1"/>',
        'pages' => '<rect x="3" y="4" width="18" height="16" rx="2.2"/><path d="M3 8.5h18"/><circle class="pg-mi-f" cx="6" cy="6.3" r=".85"/><circle class="pg-mi-f" cx="8.7" cy="6.3" r=".85"/><rect x="6" y="11.5" width="4.5" height="5.5" rx="1"/><path data-m="write" d="M13.5 12.3h4.5"/><path data-m="write2" d="M13.5 15.8h3"/>',
        'folders' => '<path data-m="up" d="M12.5 8.5V5.5H19v3.5"/><path d="M3 8a2 2 0 0 1 2-2h4l2 2.5h8a2 2 0 0 1 2 2V17a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M3 12h18"/>',
        'calendars' => '<rect x="3.5" y="5" width="17" height="15.5" rx="2.2"/><path d="M3.5 9.5h17M8 3v3.5M16 3v3.5"/><text class="pg-mi-date" data-m="flip" x="12" y="17.9" font-size="8" font-weight="700" text-anchor="middle">{day}</text>',
        'forms' => '<path d="M4 4.5h6"/><rect x="3.5" y="7" width="17" height="6.5" rx="1.8"/><path data-m="write" d="M6.5 10.3h6"/><rect class="pg-mi-f" data-m="pulse" style="animation-delay:.2s" x="12" y="16.5" width="8.5" height="4.3" rx="2.15"/>',
        'design' => '<g data-m="resize"><rect x="5.5" y="5.5" width="11" height="9.5" rx=".6"/><rect class="pg-mi-h" x="4" y="4" width="3" height="3" rx=".8"/><rect class="pg-mi-h" x="15" y="4" width="3" height="3" rx=".8"/><rect class="pg-mi-h" x="4" y="13.5" width="3" height="3" rx=".8"/></g><path class="pg-mi-f" data-m="drag" d="M14.3 13l6.7 2.6-2.8 1.2-1.2 2.8z"/>',
        'orders' => '<g data-m="print"><path d="M6 3.5h12V20.5l-2-1.3-2 1.3-2-1.3-2 1.3-2-1.3-2 1.3z"/><path d="M9 7.8h6M9 11h3.5"/><path data-m="draw" pathLength="30" d="M9.2 15.2l1.7 1.7 3.6-3.8"/></g>',
        'products' => '<g data-m="up"><path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/><path d="M4 7.5l8 4.5 8-4.5M12 12v9"/></g>',
        'catalog' => '<rect x="3.5" y="3.5" width="8" height="5" rx="1.5"/><path d="M7 8.5v9h4.5M7 12.5h4.5"/><rect data-m="in" x="11.5" y="10.5" width="9" height="4" rx="1.3"/><rect data-m="in" style="animation-delay:.12s" x="11.5" y="15.5" width="9" height="4" rx="1.3"/>',
        'offers' => '<g data-m="tilt"><path d="M3.5 7.5a2 2 0 0 1 2-2h13a2 2 0 0 1 2 2v2.2a2.3 2.3 0 0 0 0 4.6v2.2a2 2 0 0 1-2 2h-13a2 2 0 0 1-2-2v-2.2a2.3 2.3 0 0 0 0-4.6z"/><path d="M9.8 14.7l4.4-5.4"/><circle cx="9.4" cy="9.8" r="1.1"/><circle cx="14.6" cy="14.2" r="1.1"/></g>',
        'shipping' => '<path data-m="speed" d="M2 10h2.5M1 13h3.5"/><g data-m="drive"><rect x="5.5" y="6" width="9" height="10.5" rx="1.8"/><path d="M14.5 9.5h3a2 2 0 0 1 1.7.9l1.8 2.9v3.2h-6.5z"/><circle class="pg-mi-h" cx="9" cy="17.3" r="1.9"/><circle class="pg-mi-h" cx="17.5" cy="17.3" r="1.9"/></g>',
        'erp' => '<rect x="4" y="3.5" width="16" height="17" rx="2.2"/><path d="M4 8.5h16M12 8.5v12"/><path data-m="write" d="M6.5 12h3"/><path d="M6.5 15.8h3"/><path data-m="write2" d="M14.5 12h3"/>',
        'statistics' => '<path data-m="draw" pathLength="30" d="M2.5 12.5h4l2.5-6.5 4 12.5 2.5-6h6"/>',
        'contacts' => '<rect x="4" y="3" width="14" height="18" rx="2.2"/><circle cx="11" cy="9.7" r="2.2"/><path d="M7.3 16.5a3.8 3.8 0 0 1 7.4 0"/><path data-m="tab" d="M18 7h2.5"/><path data-m="tab" style="animation-delay:.08s" d="M18 12h2.5"/><path data-m="tab" style="animation-delay:.16s" d="M18 17h2.5"/>',
        'chat' => '<path d="M12 4c4.7 0 8.5 3.1 8.5 7s-3.8 7-8.5 7c-1 0-2-.1-2.9-.4L4.5 19.5l1.2-3.6C4.3 14.6 3.5 12.9 3.5 11c0-3.9 3.8-7 8.5-7z"/><circle data-m="pop" cx="8.5" cy="11" r=".6"/><circle data-m="pop" style="animation-delay:.08s" cx="12" cy="11" r=".6"/><circle data-m="pop" style="animation-delay:.16s" cx="15.5" cy="11" r=".6"/>',
        'communication' => '<path d="M5 4h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-7.5l-4 3.5V17H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/><g data-m="send"><path d="M8 8.3h8M13.8 6.3l2.2 2-2.2 2"/></g><g data-m="recv"><path d="M16 12.8H8M10.2 10.8l-2.2 2 2.2 2"/></g>',
        'users' => '<circle cx="9" cy="8.5" r="3"/><path d="M3.5 19.5a5.5 5.5 0 0 1 11 0"/><g data-m="join"><circle cx="16.8" cy="9.5" r="2.3"/><path d="M16.5 14.2a4.5 4.5 0 0 1 4.3 5.3"/></g>',
        'tools' => '<rect x="3" y="10" width="18" height="10" rx="2"/><rect x="10.5" y="12.5" width="3" height="3" rx=".7"/><g data-m="lid"><path d="M3 10V9a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v1"/><path d="M9.5 7V5.5A1.5 1.5 0 0 1 11 4h2a1.5 1.5 0 0 1 1.5 1.5V7"/></g>',
    );

    if (isset($icons[$name])) {
        $body = $icons[$name];

        if ($name === 'calendars') {
            $seconds = ((int) date('G') * 3600) + ((int) date('i') * 60) + (int) date('s');
            $extra = ' data-pg-day="' . $seconds . '" data-pg-day-date="' . date('Y-m-d') . '"';
            $body = str_replace('{day}', date('j'), $body);
        }
    } else if ($name === 'design_canvas') {
        // Module tint, accent tint and solid fill attribute sets.
        $tint = ' fill="currentColor" fill-opacity=".3" stroke="none"';
        $d = ' class="pg-mi-2"' . $tint;

        // Two sheets: the back one, tinted, ends where the front one
        // covers it; a wave on the front sheet is the second colour.
        $back = 'M17 7V6.1A3.6 3.6 0 0 0 13.4 2.5H6.1A3.6 3.6 0 0 0 2.5 6.1v7.3A3.6 3.6 0 0 0 6.1 17H7';
        $body =
            '<path' . $d . ' d="' . $back . 'v-6.4A3.6 3.6 0 0 1 10.6 7z"/>' .
            '<path d="' . $back . '"/>' .
            '<rect x="7" y="7" width="14.5" height="14.5" rx="3.6"/>' .
            '<g class="pg-mi-a pg-mi-wave"><path d="M9.9 18.7C10.8 15.2 11.8 13 13.2 13C14.6 13 14.4 14.9 15.8 14.9C17.3 14.9 18 12.4 18.7 9.8"/></g>';
    } else {
        return '';
    }

    return '<svg class="pg-mi pg-mi-' . $name . ($space !== '' ? ' ' . $space : '') . ($color_class !== '' ? ' ' . $color_class : '') . '"' . $extra . ' width="1.3rem" height="1.3rem" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg">' . $body . '</svg>';
}

/**
 * A main menu row's drawing where a place outside the menu stands for that
 * row (a Notes tile, a dashboard card's head): at rest, in the size and
 * colour of the glyph it replaces (.pg-mi-cite, backend.src.css). An icon of
 * an action or an object keeps its Bootstrap icon.
 *
 * @param string $name  a menu_icon name of output_menu()
 * @param string $class classes added to the svg (a margin)
 * @return string the svg, '' for a name without a drawing
 */
function pg_menu_icon_cite($name, $class = '')
{
    return pg_menu_icon((string) $name, 'pg-mi-cite' . ($class !== '' ? ' ' . $class : ''), '');
}

/**
 * A main menu row's icon on its tile: the drawing (pg_menu_icon()) or the
 * fallback icon, in the colour of the row's category, on a tint of it.
 *
 * @param string $icon the icon markup
 * @param string $tone the row's category (pg_menu_category_tone())
 * @return string
 */
function pg_menu_icon_tile($icon, $tone)
{
    $tone = preg_match('/^[a-z]+$/', (string) $tone) ? $tone : 'top';

    return '<span class="pg-mi-tile me-3" data-pg-menu-tone="' . $tone . '">' . $icon . '</span>';
}

function output_menu($properties = false)
{
    // get user informations.
    global $user;
    $menu_items = array();
    // Panels drawn without a row of their own: the second level of System
    // tools.
    $menu_panels_nested = '';
    // What follows the rows and panels: the Workspace list's data and script.
    $menu_tail = '';

    $toolbar = '';
    if (isset($properties['toolbar'])) {
        $toolbar = $properties['toolbar'];
    }
    $output_parent_target = '';
    if ($toolbar == true) {
        $output_parent_target = ' target=\'_parent\'';
    }

    //WELCOME
    $menu_items[0]['id'] = 0;
    $menu_items[0]['href'] = 'welcome.php';
    $menu_items[0]['menu_icon'] = 'dashboard';
    $menu_items[0]['color_class'] = 'dashboard-color';
    $menu_items[0]['title'] = 'Dashboard';
    // A single link. The Site Log is reached from Site Settings (Monitoring),
    // and the dashboard's widget settings are a card of Site Settings ›
    // Appearance.

    if (($user['role'] < 3) || (no_acl_check($user['id']) == true)) {
        // FILE MANAGER. The row opens the explorer itself; its panel holds only
        // the explorer's tree (pg_menu_explorer_side()): its views across every
        // file (Files, Pictures, Pages, ...) and the folders. Creating a
        // folder or a file and uploading happen on the explorer, so the panel
        // carries no links of its own. The tree box is drawn whether or not it
        // holds links (empty on the explorer's own screen, which moves its
        // tree in), so the row asks for its panel by the flag. Slot 3, the
        // Files row, is retired and never reused.
        $menu_items[1]['id'] = 1;
        $menu_items[1]['href'] = 'view_folders.php';
        $menu_items[1]['menu_icon'] = 'folders';
        $menu_items[1]['color_class'] = 'folders-color';
        $menu_items[1]['title'] = 'File Manager';
        $menu_items[1]['context'] = true;
        $menu_items[1]['panel'] = true;
        $menu_items[1]['data-bs-content'] = pg_menu_explorer_side('files', $user, $toolbar, $menu_tail);
        // PAGES
        $menu_items[2]['id'] = 2;
        $menu_items[2]['href'] = 'view_pages.php';
        $menu_items[2]['menu_icon'] = 'pages';
        $menu_items[2]['color_class'] = 'pages-color';
        $menu_items[2]['title'] = 'Pages';
        $menu_items[2]['context'] = true;
        $menu_items[2]['data-bs-content'] = '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_pages.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-window bi-me-2\'>' . lang('Pages') . '</a>';
        // add_page.php refuses a role 3 user without create_pages, as
        // view_pages.php hides its own Add Page button from them.
        if (($user['role'] < 3) || !empty($user['create_pages'])) {
            $menu_items[2]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_page.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Page'))) . '</a>';
        }
        // PAGES > Page Design Studio. Its home admits managers and users at
        // content level (pg_designer_access()): the designs and the pages
        // they may edit. Roles 0-1 have the entry in the studio's own row (21).
        if ($user['role'] >= 2) {
            $menu_items[2]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_system_styles.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-magic bi-me-2\'>' . lang('Page Design Studio') . '</a>';
        }
        // PAGES > Translations. translations.php admits managers
        // (validate_area_access($user, 'manager')); roles 0-1 have it in the
        // Page Design Studio row (21), so this entry is the manager's way to it.
        if ((int) $user['role'] === 2) {
            $menu_items[2]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/translations.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-translate bi-me-2\'>' . lang('Translations') . '</a>';
        }
        // PAGES > Content review (view_content_review.php): every panel user,
        // a user (role 3) sees only the items they are the person of.
        if (function_exists('pg_content_review_ready') && pg_content_review_ready()) {
            $menu_items[2]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_content_review.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-calendar-check bi-me-2\'>' . lang('Content review') . '</a>';
        }
        // PAGES > Courses (view_courses.php): managers and up, while the
        // Courses switch is on.
        if (($user['role'] < 3) && function_exists('pg_course_switch_on') && pg_course_ready() && pg_course_switch_on()) {
            $menu_items[2]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_courses.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-mortarboard bi-me-2\'>' . lang('Courses') . '</a>';
        }
        // PAGES > Search and audits (search_audits.php: the search index and
        // the SEO, structure and accessibility passes, managers and up)
        if ($user['role'] < 3) {
            $menu_items[2]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[2]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/search_audits.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-activity bi-me-2\'>' . lang('Search and audits') . '</a>';
            // PAGES > Import from another platform (import.php, managers and
            // up), once the upgrade that adds its tables has run.
            if (pg_schema_has('imports')) {
                $menu_items[2]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/import.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-box-arrow-in-down bi-me-2\'>' . lang('Import from another platform') . '</a>';
            }
        }
        // PAGES > Short Links (short links sit outside the folder-based rights, so the screens are gated at manager level and users do not get the entries)
        if ($user['role'] < 3) {
            $menu_items[2]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[2]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_short_links.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-link-45deg bi-me-2\'>' . lang('Short Links') . '</a>';
            $menu_items[2]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_short_link.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Short Link'))) . '</a>';
            // PAGES > 404 Log (includes/fn/not_found_log.php), once the table is there.
            if (pg_not_found_log_ready()) {
                $menu_items[2]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_not_found_log.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-sign-dead-end bi-me-2\'>' . lang('404 Log') . '</a>';
            }
            // PAGES > Accessibility report (view_accessibility.php, managers and up).
            $menu_items[2]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_accessibility.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-universal-access bi-me-2\'>' . lang('Accessibility report') . '</a>';
        }
        // PAGES > Auto Dialogs (the screens are gated at manager level, so users do not get the entries)
        if ($user['role'] < 3) {
            $menu_items[2]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[2]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_auto_dialogs.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-window-stack bi-me-2\'>' . lang('Auto Dialogs') . '</a>';
            $menu_items[2]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_auto_dialog.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Auto Dialog'))) . '</a>';
        }
        // PAGES > Comments
        $menu_items[2]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
        $menu_items[2]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_comments.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-chat-square-quote bi-me-2\'>' . lang('Comments') . '</a>';

    }


    // The menu's link look, followed by each entry's icon.
    $menu_link_class = 'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi ';

    // The calendar screens also need at least one calendar assigned to a role 3
    // user (validate_calendars_access()); without one every entry is refused.
    if ((CALENDARS === true) && validate_calendars_access($user, true)) {
        // CALENDARS
        $menu_items[4]['id'] = 4;
        $menu_items[4]['href'] = 'view_calendars.php';
        $menu_items[4]['menu_icon'] = 'calendars';
        $menu_items[4]['color_class'] = 'calendars-color';
        $menu_items[4]['title'] = 'Calendars';
        $menu_items[4]['context'] = true;
        $menu_items[4]['data-bs-content'] = '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_calendars.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-calendar-event bi-me-2\'>' . lang('Calendars') . '</a>';
        $menu_items[4]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/calendars.php?date=&calendar_id=&view=monthly&status=\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-calendar2-range bi-me-2\'>' . lang('All Calendars') . '</a>';
        if ($user['role'] != 3) {
            $menu_items[4]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_calendar.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Calendar'))) . '</a>';
            // CALENDARS > Events Locations
            $menu_items[4]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[4]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_calendar_event_locations.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-geo-alt bi-me-2\'>' . lang('Event Locations') . '</a>';
            $menu_items[4]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_calendar_event_location.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Calendar Event Location'))) . '</a>';
        }
        // CALENDARS > Visitors by kind: while event tickets are on.
        if (pg_event_tickets_on()) {
            $menu_items[4]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[4]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/event_visitors.php\'' . $output_parent_target . ' class=\'' . $menu_link_class . 'bi-bar-chart bi-me-2\'>' . lang('Visitors by kind') . '</a>';
        }
        // CALENDARS > Bookings: once a booking service exists, for those the
        // agenda opens to (includes/fn/booking_agenda.php).
        if (pg_menu_bookings_open($user)) {
            $menu_items[4]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[4]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_bookings.php\'' . $output_parent_target . ' class=\'' . $menu_link_class . 'bi-calendar-check bi-me-2\'>' . lang('Bookings') . '</a>';
        }
        // CALENDARS > Queue: the walk-in queue's places, roles 0-2
        // (view_queue_places.php).
        if (($user['role'] < 3) && pg_waiting_ready()) {
            // Beside Bookings, or after a line of its own without them.
            if (strpos($menu_items[4]['data-bs-content'], 'view_bookings.php') === false) {
                $menu_items[4]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            }

            $menu_items[4]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_queue_places.php\'' . $output_parent_target . ' class=\'' . $menu_link_class . 'bi-people bi-me-2\'>' . lang('Queue') . '</a>';
        }
    }

    // CALENDARS > Bookings for a role 3 staff member without calendars of
    // their own: view_bookings.php admits them by their staff link alone
    // (pg_booking_agenda_user_scope()), so the row is built for that entry.
    if ((CALENDARS === true) && empty($menu_items[4]) && ((int) $user['role'] === 3) && pg_menu_bookings_open($user)) {
        $menu_items[4] = pg_menu_row_add_entries(null, array('id' => 4, 'href' => 'view_bookings.php', 'menu_icon' => 'calendars', 'color_class' => 'calendars-color', 'title' => 'Calendars'),
            '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_bookings.php\'' . $output_parent_target . ' class=\'' . $menu_link_class . 'bi-calendar-check bi-me-2\'>' . lang('Bookings') . '</a>');
    }

    // CALENDARS > My desk: a role-3 user on a queue place's staff list
    // (queue_desk.php), with or without calendars of their own.
    if ((CALENDARS === true) && ((int) $user['role'] === 3) && pg_waiting_ready()) {
        $desk_scope = pg_waiting_user_desk_scope($user);

        if (is_array($desk_scope)) {
            $desk_entries = '';

            foreach ((array) db_items("SELECT id, name FROM waiting_places WHERE id IN (" . implode(', ', array_map('intval', $desk_scope)) . ") ORDER BY name") as $desk_place) {
                $desk_label = (count($desk_scope) > 1) ? lang('My desk') . ' · ' . $desk_place['name'] : lang('My desk');
                $desk_entries .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/queue_desk.php?place=' . (int) $desk_place['id'] . '\'' . $output_parent_target . ' class=\'' . $menu_link_class . 'bi-person-workspace bi-me-2\'>' . h($desk_label) . '</a>';
            }

            $menu_items[4] = pg_menu_row_add_entries(isset($menu_items[4]) ? $menu_items[4] : null, array('id' => 4, 'href' => 'queue_desk.php?place=' . $desk_scope[0], 'menu_icon' => 'calendars', 'color_class' => 'calendars-color', 'title' => 'Calendars'), $desk_entries);
        }
    }

    if ((FORMS === true) && (($user['role'] < 3) || ($user['manage_forms'] == true))) {
        // FORMS
        $menu_items[5]['id'] = 5;
        $menu_items[5]['href'] = 'view_submitted_forms.php';
        $menu_items[5]['menu_icon'] = 'forms';
        $menu_items[5]['color_class'] = 'forms-color';
        $menu_items[5]['title'] = 'Forms';
        $menu_items[5]['context'] = true;
        $forms_link_class = 'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi ';
        $menu_items[5]['data-bs-content'] = '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_submitted_forms.php\'' . $output_parent_target . ' class=\'' . $forms_link_class . 'bi-ui-checks bi-me-2\'>' . lang('All Forms') . '</a>';
        // The row's count is the person's unread "A custom form was submitted"
        // bell rows they may open; the entry under All Forms opens Submitted
        // Forms narrowed to them.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_unread.php');
        $forms_unread = pg_form_unread_menu_count($user);
        $menu_items[5]['badge'] = $forms_unread['count'];
        $menu_items[5]['badge_title'] = lang(array('string' => '{var:1} unread submission(s)', 'vars' => $menu_items[5]['badge']));
        if ($menu_items[5]['badge'] > 0) {
            $menu_items[5]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . h(pg_form_unread_menu_url($forms_unread['oldest'], time())) . '\'' . $output_parent_target . ' data-pg-menu-label=\'' . h(lang('Unread')) . '\' class=\'' . $forms_link_class . 'bi-envelope-exclamation bi-me-2 pg-menu-has-badge\'>' . lang('Unread') . pg_menu_count_badge($menu_items[5]['badge'], $menu_items[5]['badge_title']) . '</a>';
        }
        // add_submitted_form.php opens to the same people (validate_forms_access()).
        $menu_items[5]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_submitted_form.php\'' . $output_parent_target . ' class=\'' . $forms_link_class . 'bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Add {var:1}', 'vars' => lang('Form'))) . '</a>';
        // view_application_programs.php opens to the same people.
        $menu_items[5]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_application_programs.php\'' . $output_parent_target . ' class=\'' . $forms_link_class . 'bi-clipboard-check bi-me-2\'>' . lang('Application programmes') . '</a>';
    }

    // MY REVIEWS. Slot 28, the next free one (slots are never reused): a
    // reviewer of an open or closed application programme, by membership
    // alone, with no Forms right (my_reviews.php). One screen, no panel.
    if (pg_application_review_member((int) $user['id'])) {
        $menu_items[28]['id'] = 28;
        $menu_items[28]['href'] = 'my_reviews.php';
        $menu_items[28]['menu_icon'] = 'forms';
        $menu_items[28]['color_class'] = 'forms-color';
        $menu_items[28]['title'] = 'My reviews';
    }

    if (($user['role'] < 3) || ($user['manage_visitors'] == true)) {
        // VISITORS
        $menu_items[6]['id'] = 6;
        $menu_items[6]['href'] = 'visitors.php';
        $menu_items[6]['menu_icon'] = 'statistics';
        $menu_items[6]['color_class'] = 'statistics-color';
        $menu_items[6]['title'] = 'Visitors';
        $menu_items[6]['context'] = true;
        // VISITORS > Overview, then the screen's other tabs: smaller, without
        // an icon tile, under the Overview entry (.pg-menu-anchor). A tab
        // whose every section waits for its figures or for commerce is not
        // listed (pg_visitors_open_tabs()).
        $menu_items[6]['data-bs-content'] = '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/visitors.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-speedometer bi-me-2\'>' . lang('Overview') . '</a>';
        foreach (pg_visitors_open_tabs() as $visitor_tab => $visitor_tab_shown) {
            if ($visitor_tab !== 'overview') {
                $menu_items[6]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_visitors_tab_url($visitor_tab) . '\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate pg-menu-anchor\'>' . h($visitor_tab_shown['label']) . '</a>';
            }
        }

        // VISITORS > Saved reports, and Lead sources once the visitor
        // journey's tables are there. The menu's link look, one string for
        // the group's links followed by each one's icon.
        $visitor_link_class = 'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-me-2 ';
        $menu_items[6]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
        $menu_items[6]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_visitor_reports.php\'' . $output_parent_target . ' class=\'' . $visitor_link_class . 'bi-clipboard2-data\'>' . lang('Saved reports') . '</a>';
        $menu_items[6]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_visitor_report.php\'' . $output_parent_target . ' class=\'' . $visitor_link_class . 'bi-plus-lg\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Visitor Report'))) . '</a>';
        if (function_exists('pg_lead_ready') && pg_lead_ready()) {
            $menu_items[6]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/lead_sources.php\'' . $output_parent_target . ' class=\'' . $visitor_link_class . 'bi-signpost-split\'>' . lang('Lead sources') . '</a>';
        }
        if (ECOMMERCE === true and USER_MANAGE_ECOMMERCE_REPORTS) {
            // ECOMMERCE > Order Reports. The menu's link look, one string for
            // the group's links followed by each one's icon.
            $report_link_class = 'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-me-2 ';
            $menu_items[6]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[6]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order_reports.php\'' . $output_parent_target . ' class=\'' . $report_link_class . 'bi-graph-up-arrow\'>' . lang('All Order Reports') . '</a>';
            $menu_items[6]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order_report.php\'' . $output_parent_target . ' class=\'' . $report_link_class . 'bi-plus-lg\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Order Report'))) . '</a>';
            $menu_items[6]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_customer_report.php\'' . $output_parent_target . ' class=\'' . $report_link_class . 'bi-people\'>' . lang('Customers Report') . '</a>';
            $menu_items[6]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_referral_report.php\'' . $output_parent_target . ' class=\'' . $report_link_class . 'bi-person-plus\'>' . lang('Referrals Report') . '</a>';
        }
        if (ECOMMERCE === true and USER_MANAGE_ECOMMERCE_REPORTS and ECOMMERCE_SHIPPING) {
            // ECOMMERCE > Shipping Reports
            $menu_items[6]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[6]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_shipping_report.php\'' . $output_parent_target . ' class=\'' . $report_link_class . 'bi-bar-chart\'>' . lang('Shipping Report') . '</a>';
            $menu_items[6]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_carrier_scorecard.php\'' . $output_parent_target . ' class=\'' . $report_link_class . 'bi-truck\'>' . lang('Carrier Scorecard') . '</a>';
        }


        // VISITORS > Search Console settings
        $menu_items[6]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
        $menu_items[6]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/search_console.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-google bi-me-2\'>' . lang('Search Console settings') . '</a>';

        // VISITORS > Analystics
        // if an external web stats link is supplied in the settings, then prepare link to web stats
        // Only a web address is linked, escaped: the setting is free text.
        if ((defined('STATS_URL') == true) && preg_match('#^https?://#i', (string) STATS_URL)) {
            $menu_items[6]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[6]['data-bs-content'] .= '<a href=\'' . h(STATS_URL) . '\' target=\'_blank\' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-box-arrow-up-right bi-me-2\'>' . lang('Website Analytics') . '</a>';
        }
    }

    // The contact screens also need at least one contact group assigned to a
    // role 3 user (validate_contacts_access()); without one every entry is
    // refused.
    if (validate_contacts_access($user, true)) {
        // CONTACTS
        $contacts_link_class = 'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi ';
        $menu_items[7]['id'] = 7;
        $menu_items[7]['href'] = 'view_contacts.php';
        $menu_items[7]['menu_icon'] = 'contacts';
        $menu_items[7]['color_class'] = 'contacts-color';
        $menu_items[7]['title'] = 'Contacts';
        $menu_items[7]['context'] = true;
        $menu_items[7]['data-bs-content'] = '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_contacts.php\'' . $output_parent_target . ' class=\'' . $contacts_link_class . 'bi-person-vcard bi-me-2\'>' . lang('Contacts') . '</a>';
        $menu_items[7]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_contact.php\'' . $output_parent_target . ' class=\'' . $contacts_link_class . 'bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Contact'))) . '</a>';
        // CONTACTS > Contact Groups
        $menu_items[7]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
        $menu_items[7]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_contact_groups.php\'' . $output_parent_target . ' class=\'' . $contacts_link_class . 'bi-person-rolodex bi-me-2\'>' . lang('All Contact Groups') . '</a>';
        // add_contact_group.php refuses role 3 (view_contact_groups.php shows
        // its Create button to role < 3 only).
        if ($user['role'] < 3) {
            $menu_items[7]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_contact_group.php\'' . $output_parent_target . ' class=\'' . $contacts_link_class . 'bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Contact Group'))) . '</a>';
        }

        // CONTACTS > Volunteers: roles 0-2 and the programmes' coordinators
        // (view_volunteer_programmes.php).
        if (($user['role'] < 3) ? pg_volunteer_ready() : pg_volunteer_coordinator((int) $user['id'])) {
            $menu_items[7]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[7]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_volunteer_programmes.php\'' . $output_parent_target . ' class=\'' . $contacts_link_class . 'bi-person-heart bi-me-2\'>' . lang('Volunteers') . '</a>';
        }

        // CONTACTS > Personal data export and erasure (staff only: they read
        // users and orders too)
        if ($user['role'] < 3) {
            $menu_items[7]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            foreach (array(
                'privacy_export.php' => array('bi-person-down', lang('Personal data export')),
                'privacy_erase.php'  => array('bi-person-x', lang('Personal data erasure')),
                'privacy_centre.php' => array('bi-shield-lock', lang('Privacy centre')),
            ) as $privacy_screen => $privacy_link) {
                $menu_items[7]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $privacy_screen . '\'' . $output_parent_target . ' class=\'' . $contacts_link_class . $privacy_link[0] . ' bi-me-2\'>' . $privacy_link[1] . '</a>';
            }
        }
    } elseif (((int) $user['role'] === 3) && pg_volunteer_coordinator((int) $user['id'])) {
        // CONTACTS > Volunteers for a programme's coordinator without contacts:
        // view_volunteer_programmes.php admits them by membership alone, so
        // the row is built for that entry.
        $menu_items[7] = pg_menu_row_add_entries(null, array('id' => 7, 'href' => 'view_volunteer_programmes.php', 'menu_icon' => 'contacts', 'color_class' => 'contacts-color', 'title' => 'Contacts'),
            '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_volunteer_programmes.php\'' . $output_parent_target . ' class=\'' . $menu_link_class . 'bi-person-heart bi-me-2\'>' . lang('Volunteers') . '</a>');
    }

    if ($user['role'] < 3) {
        // USERS
        $menu_items[8]['id'] = 8;
        $menu_items[8]['href'] = 'view_users.php';
        $menu_items[8]['menu_icon'] = 'users';
        $menu_items[8]['color_class'] = 'users-color';
        $menu_items[8]['title'] = 'Users';
        $menu_items[8]['context'] = true;
        $menu_items[8]['data-bs-content'] = '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_users.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-people bi-me-2\'>' . lang('Users') . '</a>';
        $menu_items[8]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_user.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('User'))) . '</a>';
        $menu_items[8]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
        $menu_items[8]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_sessions.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-laptop bi-me-2\'>' . lang('Sessions') . '</a>';
    }

    // COMMUNICATION: the messages area. Its panel lists the tabs this person
    // may open (each under its screen's own gate) and New campaign
    // (includes/fn/messages_area.php). Somebody who reads a mailbox without
    // campaign rights gets the row with Incoming e-mail alone.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_area.php');
    $messages_tabs = pg_messages_tabs_for_user($user);

    if ($messages_tabs) {
        $messages_tab_list = pg_messages_area_tabs();
        $menu_items[9]['id'] = 9;
        $menu_items[9]['href'] = $messages_tab_list[$messages_tabs[0]]['file'];
        $menu_items[9]['menu_icon'] = 'communication';
        $menu_items[9]['color_class'] = 'campaigns-color';
        $menu_items[9]['title'] = 'Communication';
        $menu_items[9]['context'] = true;

        // The open e-mail conversations unread for the person, on the row
        // and on its Incoming e-mail entry, which opens what is counted.
        $messages_counts = array();
        if (in_array('mail', $messages_tabs, true)) {
            $menu_items[9]['badge'] = pg_messages_mail_unread($user);
            $menu_items[9]['badge_title'] = lang(array('string' => '{var:1} unread e-mail conversation(s)', 'vars' => $menu_items[9]['badge']));
            $messages_counts['mail'] = array('count' => $menu_items[9]['badge'], 'title' => $menu_items[9]['badge_title']);
        }
        $menu_items[9]['data-bs-content'] = pg_messages_menu_entries($messages_tabs, OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/', $output_parent_target, $messages_counts);

        // Incoming e-mail pinned to the menu by the person (Pin to main menu
        // on the tab, includes/workspace/mail_menu.php): a row of its own
        // under the Workspace and My Notes (pg_menu_categories()), slot 27,
        // the next free one, never reused. One screen, so no panel; it
        // carries the unread count Communication's row has, counted once.
        // Communication keeps its row and its tab. The tab's gate is asked
        // above, so nobody gets a row that leads to a refusal.
        if (in_array('mail', $messages_tabs, true) && function_exists('ws_mail_menu_pinned') && ws_mail_menu_pinned((int) $user['id'])) {
            $menu_items[27]['id'] = 27;
            $menu_items[27]['href'] = 'messages_mail.php';
            $menu_items[27]['menu_icon'] = 'mail';
            $menu_items[27]['color_class'] = 'campaigns-color';
            $menu_items[27]['title'] = 'Incoming e-mail';
            $menu_items[27]['badge'] = $menu_items[9]['badge'];
            $menu_items[27]['badge_title'] = $menu_items[9]['badge_title'];
        }
    }

    // The order reports' Customers and Referrals screens admit everyone with
    // the reports right: in the Visitors panel, or, for a person without that
    // row, beside All Order Reports in the store row that holds them
    // (pg_menu_customer_reports_row()). Given a row, the entries when that row
    // holds them, else ''.
    $customer_reports_row = pg_menu_customer_reports_row(isset($menu_items[6]['id']), (bool) USER_MANAGE_ECOMMERCE);
    $customer_reports_entries = function ($row) use ($customer_reports_row, $output_parent_target, $menu_link_class) {
        if ($row !== $customer_reports_row) {
            return '';
        }

        return '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_customer_report.php\'' . $output_parent_target . ' class=\'' . $menu_link_class . 'bi-people bi-me-2\'>' . lang('Customers Report') . '</a>'
            . '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_referral_report.php\'' . $output_parent_target . ' class=\'' . $menu_link_class . 'bi-person-plus bi-me-2\'>' . lang('Referrals Report') . '</a>';
    };

    // ECOMMERCE
    if (((ECOMMERCE === true) and (($user['role'] < 3) or USER_MANAGE_ECOMMERCE or USER_MANAGE_ECOMMERCE_REPORTS))) {

        if (USER_MANAGE_ECOMMERCE) {
            // ECOMMERCE > Orders
            $menu_items[10]['id'] = 10;
            $menu_items[10]['href'] = 'view_orders.php';
            $menu_items[10]['menu_icon'] = 'orders';
            $menu_items[10]['color_class'] = 'ecommerce-color';
            // The Ecommerce heading over the store rows says what they are,
            // so each row is named for its subject. The first entry keeps its
            // "All ..." name and carries the row's name in data-pg-menu-label,
            // which markMenuCurrent() compares with the row's, so the row
            // shows no hint on its own list screen.
            $menu_items[10]['title'] = 'Orders';
            $menu_items[10]['context'] = true;
            $menu_items[10]['data-bs-content'] = '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php?reset=true\'' . $output_parent_target . ' data-pg-menu-label=\'' . h(lang('Orders')) . '\' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-bag-check bi-me-2\'>' . lang('All Orders') . '</a>';
            // The row's count is the orders All Orders' quick filter "To ship"
            // keeps, over every period: the entry under All Orders opens that
            // list, so the opened panel shows what the count is about.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/menu_to_ship.php');
            $orders_to_ship = pg_order_to_ship_menu_count();
            $menu_items[10]['badge'] = $orders_to_ship['count'];
            $menu_items[10]['badge_title'] = pg_menu_to_ship_title($orders_to_ship['count']);
            $menu_items[10]['row_attributes'] = pg_menu_to_ship_mark($orders_to_ship, true);
            $menu_items[10]['data-bs-content'] .= pg_menu_to_ship_entry($orders_to_ship, $output_parent_target);
            $menu_items[10]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[10]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php?reset=true&status=incomplete\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-basket bi-me-2\'>' . lang('Shopping Carts') . '</a>';
            $menu_items[10]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php?reset=true&type=online\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-cart bi-me-2\'>' . lang('All Online Orders') . '</a>';
            $menu_items[10]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[10]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php?reset=true&status=any&type=local\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-shop-window bi-me-2\'>' . lang('Local Orders') . ' </a>';
            $menu_items[10]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_order.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(['string' => 'Add {var:1}', 'vars' => [lang('Order')]]) . '</a>';
            $menu_items[10]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            // Returns and Delivery problems share the menu's link look,
            // each followed by its icon.
            $orders_link_class = 'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-me-2 ';
            $menu_items[10]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_returns.php\'' . $output_parent_target . ' class=\'' . $orders_link_class . 'bi-arrow-return-left\'>' . lang('Returns') . '</a>';
            $menu_items[10]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_delivery_problems.php\'' . $output_parent_target . ' class=\'' . $orders_link_class . 'bi-truck\'>' . lang('Delivery problems') . '</a>';
            if (pg_pick_waves_ready()) {
                $menu_items[10]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_pick_waves.php\'' . $output_parent_target . ' class=\'' . $orders_link_class . 'bi-basket2\'>' . lang('Pick waves') . '</a>';
                $menu_items[10]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/pack.php\'' . $output_parent_target . ' class=\'' . $orders_link_class . 'bi-upc-scan\'>' . lang('Pack') . '</a>';
            }
            $menu_items[10]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_cart_quotes.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-cart3 bi-me-2\'>' . lang('Cart quotes') . '</a>';
            $menu_items[10]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_subscriptions.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-arrow-repeat bi-me-2\'>' . lang('Subscriptions') . '</a>';

            if ((ECOMMERCE === true) and USER_MANAGE_ECOMMERCE_REPORTS) {
                // ECOMMERCE > Order Reports
                $menu_items[10]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
                $menu_items[10]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order_reports.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-graph-up-arrow bi-me-2\'>' . lang('All Order Reports') . '</a>';
                $menu_items[10]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order_report.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Order Report'))) . '</a>';
                $menu_items[10]['data-bs-content'] .= $customer_reports_entries(10);
            }
            if (USER_MANAGE_ECOMMERCE_REPORTS and ECOMMERCE_SHIPPING) {
                // ECOMMERCE > Shipping Reports
                $menu_items[10]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
                // The menu's link look, followed by each link's icon.
                $shipping_link_class = 'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-me-2 ';
                $menu_items[10]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_shipping_report.php\'' . $output_parent_target . ' class=\'' . $shipping_link_class . 'bi-bar-chart\'>' . lang('Shipping Report') . '</a>';
                $menu_items[10]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_carrier_scorecard.php\'' . $output_parent_target . ' class=\'' . $shipping_link_class . 'bi-truck\'>' . lang('Carrier Scorecard') . '</a>';
            }
            if (defined('ENABLE_PARASUT') && ENABLE_PARASUT && defined('PARASUT_COMPANY_ID') && PARASUT_COMPANY_ID !== '') {
                // ECOMMERCE > Parasut E-Invoice Inbox
                $menu_items[10]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
                $menu_items[10]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_parasut_inbox.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-inbox bi-me-2\'>' . lang('Parasut E-Invoice Inbox') . '</a>';
            }


            // ECOMMERCE > Products
            $menu_items[11]['id'] = 11;
            $menu_items[11]['href'] = 'view_products.php';
            $menu_items[11]['menu_icon'] = 'products';
            $menu_items[11]['color_class'] = 'ecommerce-color';
            $menu_items[11]['title'] = 'Products';
            $menu_items[11]['context'] = true;
            // One All Products entry, on the full list: the bare address
            // reopens the filter last used (Out of Stock, say) under that name.
            $menu_items[11]['data-bs-content'] = '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_products.php?filter=all_products\'' . $output_parent_target . ' data-pg-menu-label=\'' . h(lang('Products')) . '\' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-box-seam bi-me-2\'>' . lang('All Products') . '</a>';
            // The row's quiet count is the products out of stock: it only
            // informs, so the number and a dot in the warning tone, never the
            // red pill. The "Out of stock" entry under All Products opens the
            // list's view of them and carries the same count.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
            $menu_items[11]['live'] = pg_product_out_of_stock_menu_count();
            $menu_items[11]['live_title'] = lang(array('string' => '{var:1} product(s) out of stock', 'vars' => $menu_items[11]['live']));
            $menu_items[11]['live_tone'] = 'warning';
            $menu_items[11]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_products.php?filter=out_of_stock_products\'' . $output_parent_target . ' data-pg-menu-label=\'' . h(lang('Out of stock')) . '\' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-cart-x bi-me-2' . (($menu_items[11]['live'] > 0) ? ' pg-menu-has-badge' : '') . '\'>' . lang('Out of stock') . pg_menu_live_count($menu_items[11]['live'], $menu_items[11]['live_title'], 'warning') . '</a>';
            $menu_items[11]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_product.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Product'))) . '</a>';

            // ECOMMERCE > Products > barcode stock, attributes, featured and
            // new, supplier feeds: one loop over screen, icon and label, a
            // null starting a group under a divider.
            foreach (array(
                null,
                array('barcode_increase_inventory.php', 'bi-arrow-up-circle', lang('Product Inventory Quantity Increase')),
                array('barcode_decrease_inventory.php', 'bi-arrow-down-circle', lang('Product Inventory Quantity Decrease')),
                null,
                array('view_product_attributes.php', 'bi-tags', lang('All Product Attributes')),
                array('add_product_attribute.php', 'bi-plus-lg', lang(array('string' => 'Create {var:1}', 'vars' => lang('Product Attribute')))),
                null,
                array('edit_featured_and_new_items.php', 'bi-star', lang('Edit Featured & New Items')),
                null,
                array('view_supplier_feeds.php', 'bi-cloud-download', lang('Supplier feeds')),
            ) as $products_link) {
                $menu_items[11]['data-bs-content'] .= ($products_link === null)
                    ? '<hr class=\'divider my-3\' />'
                    : '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $products_link[0] . '\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi ' . $products_link[1] . ' bi-me-2\'>' . $products_link[2] . '</a>';
            }

            // ECOMMERCE > Product Groups
            $menu_items[12]['id'] = 12;
            $menu_items[12]['href'] = 'view_product_groups.php';
            $menu_items[12]['menu_icon'] = 'catalog';
            $menu_items[12]['color_class'] = 'ecommerce-color neon';
            // Named for what the screen is rather than for one of the things
            // in it. It stopped being a list of product groups when it became
            // the catalog explorer: the tree, the products inside each group,
            // the variant sets, the bin and the import / export all live here.
            //
            // "Manager" to match the File Manager, because the two are the
            // same screen with different tables behind them -- the tree,
            // the grid, the right button, F2, Ctrl+Z and the bin all behave the
            // same in both. The name is the cheapest way to say so.
            $menu_items[12]['title'] = 'Catalog Manager';
            $menu_items[12]['context'] = true;
            // As in the File Manager panel, the tree marks the open group.
            $menu_items[12]['data-bs-content'] = '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_product_groups.php\'' . $output_parent_target . ' data-pg-menu-skip class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-boxes bi-me-2\'>' . lang('Catalog Manager') . '</a>';
            $menu_items[12]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_product_group.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Product Group'))) . '</a>';
            // ECOMMERCE > > Featured and New
            $menu_items[12]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[12]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_featured_and_new_items.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-star bi-me-2\'>' . lang('Edit Featured & New Items') . '</a>';
            // ECOMMERCE > Product Groups > the tree (pg_menu_explorer_side())
            $menu_items[12]['data-bs-content'] .= '<hr class=\'divider my-3\' />' . pg_menu_explorer_side('catalog', $user, $toolbar, $menu_tail);

            // ECOMMERCE > Offers
            $menu_items[14]['id'] = 14;
            $menu_items[14]['href'] = 'view_offers.php';
            $menu_items[14]['menu_icon'] = 'offers';
            $menu_items[14]['color_class'] = 'ecommerce-color';
            $menu_items[14]['title'] = 'Offers';
            $menu_items[14]['context'] = true;
            $menu_items[14]['data-bs-content'] = '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_offers.php\'' . $output_parent_target . ' data-pg-menu-label=\'' . h(lang('Offers')) . '\' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-percent bi-me-2\'>' . lang('All Offers') . '</a>';
            $menu_items[14]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_offer.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Offer'))) . '</a>';
            // ECOMMERCE > Gift Cards
            $menu_items[14]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[14]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_gift_cards.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-gift bi-me-2\'>' . lang('All Gift Cards') . '</a>';
            $menu_items[14]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_gift_card.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Gift Card'))) . '</a>';
            // ECOMMERCE > Gift Cards
            $menu_items[14]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[14]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_key_codes.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-ticket-perforated bi-me-2\'>' . lang('All Key Codes') . '</a>';
            $menu_items[14]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_key_code.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Key Code'))) . '</a>';
        }

        if (USER_MANAGE_ECOMMERCE and AFFILIATE_PROGRAM) {
            // ECOMMERCE > Commissions
            $menu_items[14]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[14]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_commissions.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-cash-coin bi-me-2\'>' . lang('All Commissions') . '</a>';
            // ECOMMERCE > Commissions Profiles
            $menu_items[14]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_recurring_commission_profiles.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-repeat bi-me-2\'>' . lang('All Commission Profiles') . '</a>';
        }


        // ECOMMERCE > Shipping, and the store's other lists. The row is built
        // for everyone who sees the store (role < 3, manage_ecommerce or
        // manage_ecommerce_reports); each entry below is under the gate of its
        // own screen.
        $menu_items[15]['id'] = 15;
        $menu_items[15]['href'] = 'view_shipping_methods.php';
        $menu_items[15]['menu_icon'] = 'shipping';
        $menu_items[15]['color_class'] = 'ecommerce-color';
        $menu_items[15]['title'] = 'Shipping';
        $menu_items[15]['context'] = true;
        $menu_items[15]['data-bs-content'] = '';

        if (USER_MANAGE_ECOMMERCE and ECOMMERCE_SHIPPING) {
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_shipping_methods.php\'' . $output_parent_target . ' data-pg-menu-label=\'' . h(lang('Shipping')) . '\' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-truck bi-me-2\'>' . lang('All Shipping Methods') . '</a>';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_shipping_method.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Shipping Method'))) . '</a>';
            // ECOMMERCE > Zones
            $menu_items[15]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_zones.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-globe2 bi-me-2\'>' . lang('All Shipping Zones') . '</a>';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_zone.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Shipping Zone'))) . '</a>';
            // ECOMMERCE > Arrival Dates
            $menu_items[15]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_arrival_dates.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-calendar2-check bi-me-2\'>' . lang('All Shipping Arrival Dates') . '</a>';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_arrival_date.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Arrival Date'))) . '</a>';
            // ECOMMERCE > Shipping Addresses
            $menu_items[15]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_verified_shipping_addresses.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-house-check bi-me-2\'>' . lang('All Verified Shipping Addresses') . '</a>';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_verified_shipping_address.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Verified Shipping Address'))) . '</a>';
            // ECOMMERCE > Containers
            $menu_items[15]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_containers.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-box bi-me-2\'>' . lang('All Containers') . '</a>';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_container.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Container'))) . '</a>';
            // ECOMMERCE > Ship Date Adjustments (validate_ecommerce_access(): they
            // do not need the reports right)
            $menu_items[15]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_ship_date_adjustments.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-calendar4-range bi-me-2\'>' . lang('All Ship Date Adjustments') . '</a>';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_ship_date_adjustment.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Ship Date Adjustment'))) . '</a>';
        }

        if (USER_MANAGE_ECOMMERCE) {
            // ECOMMERCE > Countries
            if ($menu_items[15]['data-bs-content'] !== '') {
                $menu_items[15]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            }
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_countries.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-flag bi-me-2\'>' . lang('All Countries') . '</a>';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_country.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Country'))) . '</a>';
            // ECOMMERCE > States
            $menu_items[15]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_states.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-map bi-me-2\'>' . lang('All States') . '</a>';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_state.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('State'))) . '</a>';
            // ECOMMERCE > Tax
            $menu_items[15]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_tax_zones.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-calculator bi-me-2\'>' . lang('All Tax Zones') . '</a>';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_tax_zone.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Tax Zone'))) . '</a>';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/tax_report.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-percent bi-me-2\'>' . lang('Tax Report') . '</a>';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/oss_report.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-globe-europe-africa bi-me-2\'>' . lang('One-Stop Shop Report') . '</a>';
            // ECOMMERCE > Referral Sources and Currencies. Site Settings › Store
            // Lists has them too, but a role 3 user does not get that row.
            $menu_items[15]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_referral_sources.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-signpost-2 bi-me-2\'>' . lang('All Referral Sources') . '</a>';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_currencies.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-coin bi-me-2\'>' . lang('All Currencies') . '</a>';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_markets.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-globe-americas bi-me-2\'>' . lang('Markets') . '</a>';
        } elseif (USER_MANAGE_ECOMMERCE_REPORTS) {
            // A role 3 user with the reports right only: view_shipping_methods.php
            // refuses them, and no other row of theirs holds the order reports
            // (Orders needs manage_ecommerce, Visitors manage_visitors).
            $menu_items[15]['href'] = 'view_order_reports.php';
            $menu_items[15]['menu_icon'] = 'orders';
            $menu_items[15]['title'] = 'Order Reports';
            // ECOMMERCE > Order Reports
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order_reports.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-graph-up-arrow bi-me-2\'>' . lang('All Order Reports') . '</a>';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order_report.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Order Report'))) . '</a>';            $menu_items[15]['data-bs-content'] .= $customer_reports_entries(15);
        }

        if (USER_MANAGE_ECOMMERCE_REPORTS and ECOMMERCE_SHIPPING) {
            // ECOMMERCE > Shipping Reports
            if ($menu_items[15]['data-bs-content'] !== '') {
                $menu_items[15]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            }
            // The menu's link look, followed by each link's icon.
            $shipping_link_class = 'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-me-2 ';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_shipping_report.php\'' . $output_parent_target . ' class=\'' . $shipping_link_class . 'bi-bar-chart\'>' . lang('Shipping Report') . '</a>';
            $menu_items[15]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_carrier_scorecard.php\'' . $output_parent_target . ' class=\'' . $shipping_link_class . 'bi-truck\'>' . lang('Carrier Scorecard') . '</a>';
        }
    }

    // The shop switched off with orders, returns or subscriptions left: their
    // screens alone.
    if ((ECOMMERCE !== true) && USER_MANAGE_ECOMMERCE) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/shop_owed.php');
        $owed_row = pg_shop_owed_menu_row($output_parent_target, $menu_link_class);

        if ($owed_row !== null) {
            $menu_items[10] = $owed_row;
        }
    }

    // A user with the "Packing only" right and no store right: one row, Pick
    // waves, the screen that right opens.
    if (($user['role'] == 3) && !USER_MANAGE_ECOMMERCE && !empty($user['manage_packing']) && pg_pick_waves_ready() && pg_shop_part_open('orders')) {
        $menu_items[29]['id'] = 29;
        $menu_items[29]['href'] = 'view_pick_waves.php';
        $menu_items[29]['menu_icon'] = 'orders';
        $menu_items[29]['color_class'] = 'ecommerce-color';
        $menu_items[29]['title'] = 'Pick waves';
    }

    // PAGE DESIGN STUDIO > Other. The classic designer's screens and Ads sit
    // behind the Other entry of the Page Design Studio row (21). They were
    // the Page Styles row (slot 17) and the Ads row (slot 16): both slots are
    // retired and, like 3, 13, 18, 19 and 20, never reused. Each group below
    // keeps the gate of its own screens.
    $design_other_content = '';

    if (($user['role'] < 2)) {
        // OTHER > Page Styles
        $design_other_content = '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_styles.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-columns-gap bi-me-2\'>' . lang('Page Styles') . '</a>';
        $design_other_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_custom_style.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Page Style'))) . '</a>';
        // OTHER > Import Design (closed on a hosted site, import_design.php)
        if (!pg_hosted()) {
            $design_other_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/import_design.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-cloud-arrow-down bi-me-2\'>' . lang('Import My Site') . '</a>';
        }

        // OTHER > Themes
        $design_other_content .= '<hr class=\'divider my-3\' />';
        $design_other_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_themes.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-palette bi-me-2\'>' . lang('All Themes') . '</a>';
        $design_other_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_theme_file.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Theme'))) . '</a>';

        // OTHER > Design File
        $design_other_content .= '<hr class=\'divider my-3\' />';
        $design_other_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_design_files.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-file-earmark-code bi-me-2\'>' . lang('All Design Files') . '</a>';
        $design_other_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_design_file.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-upload bi-me-2\'>' . lang('Upload Design Files') . '</a>';
        // OTHER > Import Zip
        $design_other_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/import_zip.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-file-earmark-zip bi-me-2\'>' . lang('Import ZIP File') . '</a>';
        // if the user is an administrator and migration enabled
        if (($user['role'] < 1) && (defined('MIG') == true) && (MIG == true)) {
            // OTHER > Migration
            $design_other_content .= '<hr class=\'divider my-3\' />';
            $design_other_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/migration.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-database-down bi-me-2\'>' . lang('Migration') . '</a>';
        }
        // OTHER > Find And Replace
        $design_other_content .= '<hr class=\'divider my-3\' />';
        $design_other_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/find_and_replace.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-binoculars bi-me-2\'>' . lang('Find And Replace') . '</a>';
        // OTHER > Mass Edit
        $design_other_content .= '<hr class=\'divider my-3\' />';
        $design_other_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/mass_edit.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-pencil-square bi-me-2\'>' . lang('Mass Edit') . '</a>';

        // OTHER > Menus
        $design_menus_content = '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_menus.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-menu-button bi-me-2\'>' . lang('All Menus') . '</a>';
        $design_menus_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_menu.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Menu'))) . '</a>';

        // OTHER > Common Regions
        $design_regions_content = '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_regions.php?filter=all_common_regions\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-layout-text-window-reverse bi-me-2\'>' . lang('All Common Regions') . '</a>';
        $design_regions_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_common_region.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Common Region'))) . '</a>';
        // OTHER > Designer Regions
        $design_regions_content .= '<hr class=\'divider my-3\' />';
        $design_regions_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_regions.php?filter=all_designer_regions\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-code-square bi-me-2\'>' . lang('All Designer Regions') . '</a>';
        $design_regions_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_designer_region.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Designer Region'))) . '</a>';
        // OTHER > Login Regions
        $design_regions_content .= '<hr class=\'divider my-3\' />';
        $design_regions_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_regions.php?filter=all_login_regions\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-box-arrow-in-right bi-me-2\'>' . lang('All Login Regions') . '</a>';
        $design_regions_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_login_region.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Login Region'))) . '</a>';
        if (ADS === true) {
            // OTHER > Ad Regions
            $design_regions_content .= '<hr class=\'divider my-3\' />';
            $design_regions_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_regions.php?filter=all_ad_regions\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-aspect-ratio bi-me-2\'>' . lang('All Ad Regions') . '</a>';
            $design_regions_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_ad_region.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Ad Region'))) . '</a>';
        }
        // if the user is an administrator and dynamic regions are enabled, then prepare to output dynamic regions link
        if (($user['role'] < 1) && ((defined('DYNAMIC_REGIONS') == true) && (DYNAMIC_REGIONS == true))) {
            // OTHER > Dynamic Regions
            $design_regions_content .= '<hr class=\'divider my-3\' />';
            $design_regions_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_regions.php?filter=all_dynamic_regions\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-filetype-php bi-me-2\'>' . lang('All Dynamic Regions') . '</a>';
            $design_regions_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_dynamic_region.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Dynamic Region'))) . '</a>';
        }

        // Page styles, menus and regions make up the classic template
        // screens, and a designer working in one needs the others at hand.
        $design_other_content .= '<hr class=\'divider my-3\' />' . $design_menus_content
            . '<hr class=\'divider my-3\' />' . $design_regions_content;
    }

    if ((ADS === true) && (($user['role'] < 3) || (count(get_items_user_can_edit('ad_regions', $user['id'])) > 0))) {
        // OTHER > Ads
        if ($design_other_content !== '') {
            $design_other_content .= '<hr class=\'divider my-3\' />';
        }

        $design_other_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_ads.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-badge-ad bi-me-2\'>' . lang('Ads') . '</a>';
        $design_other_content .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_ad.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-plus-lg bi-me-2\'>' . lang(array('string' => 'Create {var:1}', 'vars' => lang('Ad'))) . '</a>';
    }

    // PAGE DESIGN STUDIO: the designs made in it. The row is built for
    // whoever may open one of its entries: the studio's own (role < 2), or one
    // behind Other, which joins the panel below once the page's row is known.
    // Its home admits every panel role (pg_designer_access()), so the row's
    // own address refuses nobody it is drawn for.
    if (($user['role'] < 2) || ($design_other_content !== '')) {
        $menu_items[21]['id'] = 21;
        $menu_items[21]['href'] = 'view_system_styles.php';
        $menu_items[21]['menu_icon'] = 'design';
        $menu_items[21]['color_class'] = 'design-color';
        $menu_items[21]['title'] = 'Page Design Studio';
        $menu_items[21]['context'] = true;
        $menu_items[21]['data-bs-content'] = '';

        if ($user['role'] < 2) {
            $studio_link_class = 'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi ';
            $menu_items[21]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_system_styles.php\'' . $output_parent_target . ' class=\'' . $studio_link_class . 'bi-magic bi-me-2\'>' . lang('Page Design Studio') . '</a>';
            $menu_items[21]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_system_style.php\'' . $output_parent_target . ' class=\'' . $studio_link_class . 'bi-plus-lg bi-me-2\'>' . lang('Start Blank') . '</a>';
            $menu_items[21]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_system_style.php?start=import\'' . $output_parent_target . ' class=\'' . $studio_link_class . 'bi-file-earmark-zip bi-me-2\'>' . lang('Import HTML / ZIP') . '</a>';
            $menu_items[21]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_system_styles.php?start=template\'' . $output_parent_target . ' class=\'' . $studio_link_class . 'bi-grid-1x2 bi-me-2\'>' . lang('Choose a Template') . '</a>';
            // PAGE DESIGN STUDIO > Translations: the pages of a design in
            // the site's other languages (includes/translate/).
            $menu_items[21]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[21]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/translations.php\'' . $output_parent_target . ' class=\'' . $studio_link_class . 'bi-translate bi-me-2\'>' . lang('Translations') . '</a>';
            // PAGE DESIGN STUDIO > Experiments: the A/B experiments of designed
            // pages and their results (experiments.php, designers).
            $menu_items[21]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/experiments.php\'' . $output_parent_target . ' class=\'' . $studio_link_class . 'bi-bar-chart-line bi-me-2\'>' . lang('Experiments') . '</a>';
            // PAGE DESIGN STUDIO > Bundles: release bundles, drafts that go
            // on the site together and a live page's new version
            // (page_bundles.php, designers, as its area gate).
            $menu_items[21]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/page_bundles.php\'' . $output_parent_target . ' class=\'' . $studio_link_class . 'bi-collection bi-me-2\'>' . lang('Bundles') . '</a>';
        }
    }

    // ERP. Slot 22: the numbers are what an operator pins in
    // user.selected_appmenu_items_array, so they are never reused and never
    // shuffled. Slot 20, the Site Settings row, is retired.
    if (defined('ERP_ENABLED') && ERP_ENABLED && (($user['role'] < 3) || USER_MANAGE_ERP)) {

        $menu_items[22]['id'] = 22;
        $menu_items[22]['href'] = 'erp_dashboard.php';
        $menu_items[22]['menu_icon'] = 'erp';
        $menu_items[22]['color_class'] = 'erp-color';
        $menu_items[22]['title'] = 'Resource planning (ERP)';
        $menu_items[22]['context'] = true;
        // Open sales invoices and opening lines past due; the dashboard card's number.
        $menu_items[22]['badge'] = pg_erp_overdue_badge_count();
        $menu_items[22]['badge_title'] = lang(array('string' => '{var:1} document(s) past due', 'vars' => $menu_items[22]['badge']));
        $menu_items[22]['data-bs-content'] = '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_dashboard.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-speedometer2 bi-me-2\'>' . lang('ERP Dashboard') . '</a>';
        $menu_items[22]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
        $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_accounts.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-building bi-me-2\'>' . lang('Accounts') . '</a>';
        $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_invoices.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-receipt bi-me-2\'>' . lang('Invoices') . '</a>';
        // The row's count is what is overdue to the shop: the entry that lists
        // them carries it, so the opened panel shows what the count is about.
        if ($menu_items[22]['badge'] > 0) {
            $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . h(pg_erp_overdue_list_url()) . '\'' . $output_parent_target . ' data-pg-menu-label=\'' . h(lang('Overdue')) . '\' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-exclamation-circle bi-me-2 pg-menu-has-badge\'>' . lang('Overdue') . pg_menu_count_badge($menu_items[22]['badge'], $menu_items[22]['badge_title']) . '</a>';
        }
        $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_quotes.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-file-earmark-text bi-me-2\'>' . lang('Quotes') . '</a>';
        $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_purchase_orders.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-cart-check bi-me-2\'>' . lang('Purchase orders') . '</a>';
        // Screens only an e-document provider can fill; a store without one
        // (or with one that does not hand these over) is not shown them.
        if (pg_erp_provider_offers('inbox')) {
            $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_inbox.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-inbox bi-me-2\'>' . lang('Incoming e-invoices') . '</a>';
        }

        if (pg_erp_provider_offers('accounts')) {
            $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_account_sync.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-arrow-left-right bi-me-2\'>' . lang('Account sync') . '</a>';
        }

        $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_aging.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-bar-chart-steps bi-me-2\'>' . lang('Aging report') . '</a>';
        $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_profit.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-graph-up bi-me-2\'>' . lang('Profit and loss') . '</a>';
        // Accounting > Profitability: each product's net profit by channel
        // (includes/erp/profitability.php).
        $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_profitability.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-pie-chart-fill bi-me-2\'>' . lang('Profitability') . '</a>';
        $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_vat_report.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-file-earmark-bar-graph bi-me-2\'>' . h(pg_erp_tax_report_label()) . '</a>';
        $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_stock.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-pie-chart bi-me-2\'>' . lang('Stock and cost') . '</a>';
        $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_stock_plan.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-calendar2-range bi-me-2\'>' . lang('Stock Planning') . '</a>';
        $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_expenses.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-wallet2 bi-me-2\'>' . lang('Expenses') . '</a>';
        $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_waybills.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-clipboard2-check bi-me-2\'>' . lang('Delivery Notes') . '</a>';
        $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_export.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-download bi-me-2\'>' . lang('Export') . '</a>';
        $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_accountant.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-briefcase bi-me-2\'>' . lang('Accountant') . '</a>';

        if (USER_MANAGE_ERP_CASH) {
            $menu_items[22]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_cash.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-cash-stack bi-me-2\'>' . lang('Cash and Bank') . '</a>';
            $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_cashflow.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-bar-chart-line bi-me-2\'>' . lang('Cash flow') . '</a>';
            $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_cheques.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-postcard bi-me-2\'>' . lang('Cheques and notes') . '</a>';
            $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_bank_statements.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-bank bi-me-2\'>' . lang('Bank statements') . '</a>';
        }

        if (USER_MANAGE_ERP_SETTINGS || (defined('USER_ERP_READONLY') && USER_ERP_READONLY)) {
            $menu_items[22]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            $menu_items[22]['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_audit.php\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-shield-check bi-me-2\'>' . lang('Audit trail') . '</a>';
        }

        // The accountant's read-only right wins over the settings right:
        // validate_erp_access($user, 'settings') refuses it (erp_accountant.php
        // computes the same $can_settings).
        // Below role 3 the ERP settings are the Accounting category of Site
        // Settings, opened in the dialog (no data-pg-settings-page); a role 3
        // user, who has no Site Settings, keeps the ERP Settings screen.
        if (USER_MANAGE_ERP_SETTINGS && !(defined('USER_ERP_READONLY') && USER_ERP_READONLY)) {
            if ($user['role'] < 3) {
                $menu_erp_settings_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_settings_link('accounting');
            } else {
                $menu_erp_settings_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_settings.php';
            }

            $menu_items[22]['data-bs-content'] .= '<a href=\'' . h($menu_erp_settings_url) . '\'' . $output_parent_target . ' class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-sliders bi-me-2\'>' . lang('ERP Settings') . '</a>';
        }

    }

    // The Automation flows row (slot 26, built below in id order), asked
    // here because the Workspace list leaves the Flows screen to it.
    $menu_flows = pg_flows_menu_row($user);

    // The Data tables row (slot 31, built below in id order), asked here for
    // the same reason: the Workspace list leaves the Data screen to it.
    $menu_data = pg_data_menu_row($user);

    // WORKSPACE. Slot 23, under the same never-reused rule as the ERP's 22. The
    // Workspace's frame file (includes/workspace/frame.php: the row, its
    // count, the list's shell, the pinned My Notes row) is loaded only here
    // and only when the module is on, so a site that never switches it on
    // pays nothing on every panel page (but for the flows row's gate,
    // pg_flows_menu_row()). The list's data comes only on a Workspace screen,
    // which has loaded the whole module before the menu is drawn.
    // With the Workspace off the row is drawn in its "Chat" form while the
    // chat is on (CHAT_ENABLED, then ws_direct_on()): the chat icon, "Chat",
    // the unread lines of the person's direct messages and the chat's unread
    // conversations; its list holds the talks only (ws_side_talks_payload()).
    $ws_menu_on = defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED;

    if (($ws_menu_on || (defined('CHAT_ENABLED') && CHAT_ENABLED)) && (($user['role'] < 3) || (defined('USER_MANAGE_WORKSPACE') && USER_MANAGE_WORKSPACE))) {

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');

        $ws_menu_rights = ws_ready() ? ws_rights($user) : null;

        $ws_menu_talks = !$ws_menu_on && $ws_menu_rights && $ws_menu_rights['member'] && ws_direct_on();

        if (($ws_menu_on || $ws_menu_talks) && $ws_menu_rights && $ws_menu_rights['member']) {

            $menu_items[23]['id'] = 23;
            $menu_items[23]['href'] = 'workspace.php';
            $menu_items[23]['menu_icon'] = $ws_menu_talks ? 'chat' : 'workspace';
            $menu_items[23]['color_class'] = 'workspace-color';
            $menu_items[23]['title'] = $ws_menu_talks ? 'Chat' : 'Workspace';
            $menu_items[23]['context'] = true;
            // The "Chat" form lights a dot on a phone's menu button while
            // its count is above 0, as the chat's own row does.
            $menu_items[23]['chat_dot'] = $ws_menu_talks;
            // The notifications the Workspace list places on its rows and
            // its tools dock's cells, their sum: one bounded count, as this
            // row draws on every panel page.
            if (!$ws_menu_talks) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notice_places.php');
            }
            // With them the unread lines of the person's direct messages
            // and the chat's unread conversations: the list holds both
            // ("Direct messages", "Site visitors"), and the chat's own row
            // is not drawn for a team member while slot 23 is.
            $menu_chat = pg_chat_menu_row();
            $ws_menu_chat_in = true;
            $menu_items[23]['badge'] = ($ws_menu_talks ? 0 : ws_notice_count((int) $user['id'], $ws_menu_rights)) + ws_direct_unread_count((int) $user['id'])
                + (($menu_chat !== null) ? (int) $menu_chat['badge'] : 0);
            $menu_items[23]['badge_title'] = lang(array('string' => '{var:1} new item(s) for you', 'vars' => $menu_items[23]['badge']));
            // The panel holds the Workspace list - the channels, discussions,
            // groups and the workspace's screens - drawn by
            // assets/js/workspace_side.js (includes/workspace/nav.php). It
            // starts empty, so the row opens a panel by the flag rather than
            // by counting its links.
            $menu_items[23]['panel'] = true;
            $ws_side_screen = ($toolbar == true) ? '' : ws_side_screen($_SERVER['SCRIPT_NAME'] ?? '');

            // The Flows screen lights its own row and leaves the list shut;
            // the list keeps its link to it.
            if (($ws_side_screen === 'flows') && ($menu_flows !== null)) {
                $ws_side_screen = '';
            }

            // So does the Data screen while its row is drawn.
            if (($ws_side_screen === 'wtables') && ($menu_data !== null)) {
                $ws_side_screen = '';
            }

            // With the Workspace off only the channel screen holds the talks.
            if ($ws_menu_talks && ($ws_side_screen !== 'channels')) {
                $ws_side_screen = '';
            }

            if ($ws_side_screen !== '') {
                pg_menu_navigator(true);
            }
            $menu_items[23]['data-bs-content'] = ws_side_markup(array(
                'api'     => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/api.php',
                'target'  => ($toolbar == true) ? '_parent' : '',
                // The workspace's own screens open the panel by themselves
                // while the menu shows its labels (backend.src.js).
                'auto'    => ($ws_side_screen !== ''),
                'loading' => lang('Loading…'),
                'error'   => lang('Something went wrong. Please try again.'),
                'retry'   => lang('Try again'),
            ));

            // The list's data comes with the page only on the workspace's
            // own screens, which open it at once and have passed
            // ws_screen_gate(); anywhere else it is asked for (ws_side) the
            // first time the panel opens, so a page that never opens it
            // pays nothing for it. Those screens have loaded the module; the
            // require_once only costs a lookup there and keeps the payload's
            // functions certain on any screen ws_side_screen() names.
            if ($ws_side_screen !== '') {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
                $menu_tail .= ws_side_inline(ws_side_payload(ws_viewer($user), $ws_side_screen));
            }

            $menu_tail .= pg_js_bundle_tags('assets/js/workspace_side.min.js');

            // My Notes pinned to the menu by the person (the pin button of the
            // notes screen): a row of its own, drawn right under the workspace.
            // Slot 24, never reused, like 22 and 23. It has no panel of its
            // own: a click opens the Workspace list (slot 23's panel), where
            // the notes are one of the places, so the menu shows the
            // workspace whichever of the two rows was used. The row keeps
            // its address, so a new tab still opens the notes.
            if (!$ws_menu_talks && function_exists('ws_notes_ready') && ws_notes_ready()
                && function_exists('ws_notes_menu_pinned') && ws_notes_menu_pinned((int) $user['id'])) {
                $menu_items[24]['id'] = 24;
                $menu_items[24]['href'] = 'workspace_notes.php';
                $menu_items[24]['menu_icon'] = 'notes';
                $menu_items[24]['color_class'] = 'workspace-color';
                $menu_items[24]['title'] = 'My Notes';
                $menu_items[24]['panel_of'] = 23;
            }
        }
    }

    // CHAT. Slot 30, never reused: the chat's own page (conversations.php)
    // for any signed-in panel account while "Chat" is on, drawn right under
    // the Workspace's row, with the conversations not yet read as its count.
    // backend.src.js asks chat_unread_check again every 60 seconds. A team
    // member reaches the chat from the Workspace list's "Site visitors"
    // while the Workspace row is drawn, so the row is left out for them.
    $menu_chat = empty($ws_menu_chat_in) ? pg_chat_menu_row() : null;

    if ($menu_chat !== null) {
        $menu_items[30] = $menu_chat;
        $menu_items[30]['id'] = 30;
    }

    // Slot 20, the Site Settings row, is retired: the settings open from the
    // gear in the header (the modal), and their pages from links inside
    // screens.

    // SYSTEM TOOLS. Slot 25: 3, 13, 18, 19 and 20 are retired and 22 to 24
    // are taken, and operators pin rows by their slot
    // (user.selected_appmenu_items_array), so no slot is ever reused. The
    // screens beside Site Settings, under system_tools.php's own gate: every
    // tool of pg_settings_tool_groups() in one list under its group's
    // heading, each under its own gate (pg_menu_tools_markup()).
    // The groups live in the settings registry, which is not one of the
    // function modules and loads only behind PG_SETTINGS_MENU.
    $menu_tools_groups = array();

    if ($user['role'] <= 2) {
        if (!defined('PG_SETTINGS_MENU')) {
            define('PG_SETTINGS_MENU', true);
        }

        include_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

        $menu_tools_groups = pg_settings_tool_groups($user);
    }

    if ($user['role'] <= 2 && pg_settings_tool_count($menu_tools_groups) > 0) {
        $menu_tools = pg_menu_tools_markup($menu_tools_groups, OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/', $output_parent_target);

        $menu_items[25]['id'] = 25;
        $menu_items[25]['href'] = 'system_tools.php';
        $menu_items[25]['menu_icon'] = 'tools';
        $menu_items[25]['color_class'] = 'settings-color';
        $menu_items[25]['title'] = 'System tools';
        $menu_items[25]['context'] = true;
        $menu_items[25]['data-bs-content'] = $menu_tools;
    }

    // AUTOMATION FLOWS. Slot 26, the next free one (22 to 25 are taken, the
    // retired slots are never reused), drawn at the top between the Dashboard
    // and the Workspace (pg_menu_categories()). One screen, so no panel; the
    // Workspace list keeps its Flows link to the same screen. Flows run with
    // the Workspace on or off, and the row follows the screen's gate
    // (pg_flows_menu_row()). Beside it the flows running now, as a quiet
    // count rather than the red pill: nothing there asks to be acted on; the
    // icon moves slowly while there are some (backend.src.css).
    if ($menu_flows !== null) {
        $menu_items[26]['id'] = 26;
        $menu_items[26]['href'] = 'workspace_flows.php';
        $menu_items[26]['menu_icon'] = 'flows';
        $menu_items[26]['color_class'] = 'workspace-color';
        $menu_items[26]['title'] = 'Automation flows';
        $menu_items[26]['live'] = $menu_flows['running'];
        $menu_items[26]['live_title'] = lang(array('string' => '{var:1} flow(s) running now', 'vars' => $menu_flows['running']));

        if ($menu_flows['running'] > 0) {
            $menu_items[26]['row_attributes'] = ' data-pg-flows-running';
        }
    }

    // DATA TABLES. Slot 31, the next free one (29 and 30 are taken, the
    // retired slots are never reused), drawn right under Automation flows
    // (pg_menu_categories()). Data tables are on at every site whose
    // database holds them, with the Workspace on or off, so the row follows
    // the Data screen's gate (pg_data_menu_row()); the Workspace list keeps
    // its own Data entry while the Workspace is on.
    if ($menu_data !== null) {
        $menu_items[31] = $menu_data;
        $menu_items[31]['id'] = 31;
    }

    // get the name of the PHP script that was just accessed in order to determine which tab should be highlighted
    $url_path_parts = explode('/', $_SERVER['SCRIPT_NAME']);
    $file_name = $url_path_parts[count($url_path_parts) - 1];
    $active_menu = '';
    // Whether the page is a screen of one of Other's entries (the Page
    // Design Studio row).
    $menu_other_here = false;
    switch ($file_name) {
        case 'welcome.php':
            $active_menu = 0;
            break;
        // The file manager and the screens of its files and folders, every
        // view of the explorer included: the File Manager row's panel marks
        // the view that is open.
        case 'view_folders.php':
        case 'duplicate_folder.php':
        case 'create_file.php':
            $active_menu = 1;
            break;
        case 'view_pages.php':
        case 'add_page.php':
        case 'edit_page.php':
        case 'edit_form_list_view.php':
        case 'edit_form_item_view.php':
        case 'update_search_index.php':
        case 'search_audits.php':
        case 'import.php':
        case 'toolbar.php':
        case 'generate_layout.php':
        case 'view_short_links.php':
        case 'add_short_link.php':
        case 'edit_short_link.php':
        case 'view_not_found_log.php':
        case 'view_accessibility.php':
        case 'view_content_review.php':
        case 'view_courses.php':
        case 'edit_course.php':
        case 'view_auto_dialogs.php':
        case 'add_auto_dialog.php':
        case 'edit_auto_dialog.php':
        case 'view_comments.php':
        case 'edit_comment.php':
            $active_menu = 2;
            break;
        case 'calendars.php':
        case 'view_calendars.php':
        case 'add_calendar.php':
        case 'edit_calendar.php':
        case 'add_calendar_event.php':
        case 'edit_calendar_event.php':
        case 'view_calendar_event_locations.php':
        case 'add_calendar_event_location.php':
        case 'edit_calendar_event_location.php':
        case 'view_bookings.php':
        case 'edit_booking.php':
        case 'view_queue_places.php':
        case 'edit_queue_place.php':
        case 'queue_desk.php':
        case 'event_visitors.php':
            $active_menu = 4;
            break;
        case 'view_submitted_forms.php':
        case 'add_submitted_form.php':
        case 'edit_submitted_form.php':
        case 'import_submitted_forms.php':
        case 'ticked_consents.php':
        case 'view_application_programs.php':
        case 'edit_application_program.php':
            $active_menu = 5;
            break;
        case 'my_reviews.php':
            $active_menu = 28;
            break;
        case 'visitors.php':
        case 'view_visitor_reports.php':
        case 'view_visitor_report.php':
        case 'lead_sources.php':
        case 'view_visitor.php':
        case 'search_console.php':
        case 'visitor_search.php':
        case 'visitor_vitals.php':
        case 'visitor_ai.php':
            $active_menu = 6;
            break;
        case 'view_contacts.php':
        case 'add_contact.php':
        case 'edit_contact.php':
        case 'import_contacts.php':
        case 'view_contact_groups.php':
        case 'add_contact_group.php':
        case 'edit_contact_group.php':
        case 'organize_contacts.php':
        case 'privacy_export.php':
        case 'privacy_erase.php':
        case 'privacy_centre.php':
        case 'view_volunteer_programmes.php':
        case 'edit_volunteer_programme.php':
            $active_menu = 7;
            break;
        case 'view_users.php':
        case 'add_user.php':
        case 'edit_user.php':
        case 'user_held.php':
        case 'user_hand_over.php':
        case 'import_users.php':
            $active_menu = 8;
            break;
        case 'view_email_campaigns.php':
        case 'add_email_campaign.php':
        case 'edit_email_campaign.php':
        case 'view_email_campaign_history.php':
        case 'view_email_campaign_profiles.php':
        case 'add_email_campaign_profile.php':
        case 'edit_email_campaign_profile.php':
        case 'import_email_campaign_profiles.php':
        case 'view_sms_campaigns.php':
        case 'edit_sms_campaign.php':
        case 'messages_automatic.php':
        case 'messages_templates.php':
        case 'messages_sends.php':
        case 'messages_surveys.php':
        case 'edit_feedback_survey.php':
        case 'messages_survey_results.php':
        case 'messages_channels.php':
        case 'messages_notifications.php':
            $active_menu = 9;
            break;
        case 'messages_mail.php':
            // Pinned to the menu, Incoming e-mail lights its own row.
            $active_menu = isset($menu_items[27]) ? 27 : 9;
            break;
        case 'erp_dashboard.php':
        case 'erp_accounts.php':
        case 'add_erp_account.php':
        case 'edit_erp_account.php':
        case 'erp_account_prices.php':
        case 'erp_accounts_import.php':
        case 'erp_invoices.php':
        case 'erp_invoice_recurrences.php':
        case 'erp_quotes.php':
        case 'add_erp_quote.php':
        case 'edit_erp_quote.php':
        case 'erp_purchase_orders.php':
        case 'add_erp_purchase_order.php':
        case 'edit_erp_purchase_order.php':
        case 'erp_inbox.php':
        case 'erp_inbox_document.php':
        case 'erp_account_sync.php':
        case 'erp_account_sync_item.php':
        case 'erp_aging.php':
        case 'erp_stock.php':
        case 'erp_stock_minimums.php':
        case 'erp_stock_plan.php':
        case 'erp_stock_counts.php':
        case 'erp_stock_count.php':
        case 'erp_makes.php':
        case 'add_erp_make.php':
        case 'erp_make.php':
        case 'erp_accountant.php':
        case 'erp_expenses.php':
        case 'add_erp_expense.php':
        case 'edit_erp_expense.php':
        case 'erp_expense_categories.php':
        case 'erp_profit.php':
        case 'erp_profitability.php':
        case 'erp_vat_report.php':
        case 'add_erp_invoice.php':
        case 'erp_orders_to_invoice.php':
        case 'add_erp_manual_invoice.php':
        case 'edit_erp_invoice_draft.php':
        case 'add_erp_return.php':
        case 'edit_erp_invoice.php':
        case 'erp_cash.php':
        case 'add_erp_till.php':
        case 'edit_erp_till.php':
        case 'add_erp_receipt.php':
        case 'erp_receipt.php':
        case 'add_erp_transfer.php':
        case 'erp_waybills.php':
        case 'add_erp_waybill.php':
        case 'edit_erp_waybill.php':
        case 'erp_reconciliation.php':
        case 'erp_cashflow.php':
        case 'erp_cheques.php':
        case 'erp_cheque.php':
        case 'erp_bank_statements.php':
        case 'erp_bank_statement.php':
        case 'erp_export.php':
        case 'erp_audit.php':
        case 'erp_settings.php':
            $active_menu = 22;
            break;
        case 'conversations.php':
            $active_menu = 30;
            break;
        case 'workspace.php':
        case 'workspace_tasks.php':
        case 'workspace_board.php':
        case 'workspace_calendar.php':
        case 'workspace_my_calendar.php':
        case 'workspace_meeting_link.php':
        case 'site_keeper.php':
        case 'workspace_timeline.php':
        case 'workspace_mcp.php':
        case 'workspace_settings.php':
        case 'settings_workspace_team.php':
        case 'settings_workspace_assistants.php':
        case 'settings_workspace_channels.php':
        case 'workspace_template.php':
        case 'workspace_calendar_feed.php':
            $active_menu = 23;
            break;
        case 'workspace_wtables.php':
            // Its own row; the Workspace's where the row is not built.
            $active_menu = isset($menu_items[31]) ? 31 : 23;
            break;
        case 'workspace_notes.php':
            // Pinned to the menu, My Notes lights its own row.
            $active_menu = isset($menu_items[24]) ? 24 : 23;
            break;
        case 'workspace_flows.php':
            // Its own row; the Workspace's on a site whose database has no
            // flows yet, where the screen opens with the Workspace alone.
            $active_menu = isset($menu_items[26]) ? 26 : 23;
            break;
        case 'view_orders.php':
        case 'view_order.php':
        case 'edit_order_answers.php':
        case 'edit_order_tax_number.php':
        case 'edit_order_staff_note.php':
        case 'order_proof.php':
        case 'view_orders_for_contact.php':
        case 'add_order.php':
        case 'view_parasut_inbox.php':
        case 'view_returns.php':
        case 'view_return.php':
        case 'view_withdrawal.php':
        case 'view_delivery_problems.php':
        case 'add_return.php':
        case 'view_cart_quotes.php':
        case 'add_cart_quote.php':
        case 'view_subscriptions.php':
        case 'edit_subscriptions.php':
            $active_menu = 10;
            break;
        case 'view_pick_waves.php':
        case 'pick_wave.php':
        case 'pack.php':
            // A user with the "Packing only" right alone has its own row.
            $active_menu = isset($menu_items[29]) ? 29 : 10;
            break;
        case 'view_order_reports.php':
        case 'view_order_report.php':
            // A reports-only user has them in the store's last row instead.
            $active_menu = USER_MANAGE_ECOMMERCE ? 10 : 15;
            break;
        case 'view_customer_report.php':
        case 'view_referral_report.php':
            // The Visitors panel, else the store row beside the order reports.
            $active_menu = pg_menu_customer_reports_row(isset($menu_items[6]['id']), (bool) USER_MANAGE_ECOMMERCE);
            break;
        case 'view_products.php':
        case 'add_product.php':
        case 'edit_product.php':
        case 'import_products.php':
        case 'local_sale.php':
        case 'barcode_increase_inventory.php':
        case 'barcode_decrease_inventory.php':
        case 'edit_featured_and_new_items.php':
        case 'view_supplier_feeds.php':
        case 'edit_supplier_feed.php':
            $active_menu = 11;
            break;
        case 'view_product_groups.php':
        case 'add_product_group.php':
        case 'edit_product_group.php':
        case 'duplicate_product_group.php':
            $active_menu = 12;
            break;
        // The attribute screens are in the Products panel (there is no row 13).
        case 'view_product_attributes.php':
        case 'add_product_attribute.php':
        case 'edit_product_attribute.php':
            $active_menu = 11;
            break;

        case 'view_offers.php':
        case 'add_offer.php':
        case 'edit_offer.php':
        case 'view_key_codes.php':
        case 'add_key_code.php':
        case 'edit_key_code.php':
        case 'import_key_codes.php':
        case 'delete_key_codes.php':
        case 'view_gift_cards.php':
        case 'add_gift_card.php':
        case 'edit_gift_card.php':
        case 'view_commissions.php':
        case 'edit_commission.php':
        case 'view_recurring_commission_profiles.php':
        case 'edit_recurring_commission_profile.php':
            $active_menu = 14;
            break;
        case 'view_zones.php':
        case 'add_zone.php':
        case 'edit_zone.php':
        case 'view_shipping_methods.php':
        case 'add_shipping_method.php':
        case 'edit_shipping_method.php':
        case 'view_arrival_dates.php':
        case 'add_arrival_date.php':
        case 'edit_arrival_date.php':
        case 'view_verified_shipping_addresses.php':
        case 'add_verified_shipping_address.php':
        case 'edit_verified_shipping_address.php':
        case 'view_containers.php':
        case 'add_container.php':
        case 'edit_container.php':
        case 'view_shipping_report.php':
        case 'view_carrier_scorecard.php':
        case 'view_ship_date_adjustments.php':
        case 'add_ship_date_adjustment.php':
        case 'edit_ship_date_adjustment.php':
        case 'view_tax_zones.php':
        case 'add_tax_zone.php':
        case 'edit_tax_zone.php':
        case 'tax_report.php':
        case 'oss_report.php':
        case 'view_countries.php':
        case 'add_country.php':
        case 'edit_country.php':
        case 'view_states.php':
        case 'add_state.php':
        case 'add_country_states.php':
        case 'edit_state.php':
            $active_menu = 15;
            break;
        // Ads and the classic designer's screens are behind Other in the
        // Page Design Studio row: they mark that row, and Other stands open
        // on them (below). Slots 16 and 17 are retired.
        case 'view_ads.php':
        case 'add_ad.php':
        case 'edit_ad.php':
            $active_menu = 21;
            $menu_other_here = true;
            break;
        case 'view_system_styles.php':
            // Below the designer the studio's home is in the Pages panel.
            $active_menu = ($user['role'] < 2) ? 21 : 2;
            break;
        case 'add_system_style.php':
        case 'edit_system_style.php':
            $active_menu = 21;
            break;
        case 'view_styles.php':
        case 'add_style.php':
        case 'view_system_style_source.php':
        case 'add_custom_style.php':
        case 'edit_custom_style.php':
        case 'view_themes.php':
        case 'add_theme_file.php':
        case 'edit_theme_file.php':
        case 'theme_designer.php':
        case 'edit_theme_css.php':
        case 'view_design_files.php':
        case 'add_design_file.php':
        case 'edit_javascript.php':
        case 'import_design.php':
        case 'import_zip.php':
        case 'legacy_to_designer.php':
        case 'migration.php':
        case 'find_and_replace.php':
        case 'mass_edit.php':
            $active_menu = 21;
            $menu_other_here = true;
            break;
        case 'view_menus.php':
        case 'add_menu.php':
        case 'edit_menu.php':
        case 'view_menu_items.php':
        case 'add_menu_item.php':
        case 'edit_menu_item.php':
            // Menus and regions are reached through Other too, after the
            // page styles.
            $active_menu = 21;
            $menu_other_here = true;
            break;
        case 'view_regions.php':
        case 'add_common_region.php':
        case 'edit_common_region.php':
        case 'edit_designer_region.php':
        case 'add_designer_region.php':
        case 'add_ad_region.php':
        case 'edit_ad_region.php':
        case 'add_dynamic_region.php':
        case 'edit_dynamic_region.php':
        case 'add_login_region.php':
        case 'edit_login_region.php':
            $active_menu = 21;
            $menu_other_here = true;
            break;

        case 'view_fields.php':
        case 'add_field.php':
        case 'preview_form.php':
            // A form's fields: a page's form (Pages), a product's (Products)
            // or a variant set's template (Catalog Manager), named in the
            // address or the form sent.
            $active_menu = pg_menu_form_fields_row($_REQUEST['page_id'] ?? '', $_REQUEST['product_id'] ?? '', $_REQUEST['product_group_id'] ?? '');
            break;
        case 'edit_field.php':
            // One field, by its id: its form says whose it is.
            $menu_field = db_item("SELECT page_id, product_id, form_type FROM form_fields WHERE id = '" . e((string) ($_REQUEST['id'] ?? '')) . "'");
            $active_menu = is_array($menu_field) ? pg_menu_form_fields_row($menu_field['page_id'], $menu_field['product_id'], '', $menu_field['form_type']) : 2;
            break;

        // The pages of Site Settings (settings_<category>.php) have no row
        // since slot 20 was retired, so they mark none.
        case 'experiments.php':
        case 'page_experiments.php':
        case 'page_bundles.php':
            $active_menu = 21;
            break;
        case 'translations.php':
            // A manager reaches it from the Pages panel; row 21 holds it for
            // role < 2 only.
            $active_menu = ($user['role'] < 2) ? 21 : 2;
            break;

        // System tools and the screens of its group panels
        // (pg_settings_tool_groups()). view_sessions.php is in the Users
        // panel too and stays unmarked.
        case 'system_tools.php':
        case 'view_log.php':
        case 'view_audit_log.php':
        case 'api_settings.php':
        case 'connections.php':
        case 'marketplace_settings.php':
        case 'software_update.php':
        case 'software_repair.php':
        case 'view_performance_log.php':
        case 'database_engine.php':
        case 'mail_queue.php':
        case 'backups.php':
        case 'cloudflare.php':
            $active_menu = 25;
            break;
        case 'view_referral_sources.php':
        case 'add_referral_source.php':
        case 'edit_referral_source.php':
        case 'view_currencies.php':
        case 'add_currency.php':
        case 'edit_currency.php':
            // System tools › Store Lists; a role 3 user, who has no System
            // tools row, finds them in the shipping row.
            $active_menu = ($user['role'] <= 2) ? 25 : 15;
            break;
        case 'view_markets.php':
            $active_menu = 15;
            break;
    }

    // The panel's favicon draws the row this switch marks (panel_favicon.php).
    pg_panel_favicon_row(pg_panel_favicon_slot_row($active_menu, $menu_items));

    // PAGE DESIGN STUDIO > Other: the last entry of the row's panel, shut
    // until opened, drawn only when one of its own entries is there
    // (pg_menu_other_markup()). On the screens of its entries it is marked,
    // so its panel is kept open from one of them to the next, and the row
    // opens it at once (pg_menu_row_click_panel()).
    if (isset($menu_items[21]['id']) && ($design_other_content !== '')) {
        $design_other = pg_menu_other_markup(21, $design_other_content, $output_parent_target, pg_menu_category_tone(21), $menu_other_here);

        if ($design_other['entry'] !== '') {
            if ($menu_items[21]['data-bs-content'] !== '') {
                $menu_items[21]['data-bs-content'] .= '<hr class=\'divider my-3\' />';
            }

            $menu_items[21]['data-bs-content'] .= $design_other['entry'];
            $menu_panels_nested .= $design_other['panel'];

            if ($menu_other_here) {
                $menu_items[21]['opens'] = $design_other['panel_id'];
            }
        }
    }

    // The rows come in categories (pg_menu_categories()), drawn in the order
    // of that table, not the order they were built in above; the ids, which
    // the active-row switch reads, stay. Only the rows built above are laid
    // out, so a category whose rows this person may not reach, or whose
    // module is off, gets no heading (pg_menu_layout()).
    $menu_drawn = array();
    foreach ($menu_items as $key => $options) {
        if (isset($options['id'])) {
            $menu_drawn[] = (int) $key;
        }
    }

    $menu_rows = array();
    $output_menu_panels = '';
    // The rows whose panels are drawn so far, for a row that opens another
    // row's panel (pg_menu_row_panel_id()); rows come in the order they were
    // built, so the Workspace row's panel is drawn before the My Notes row.
    $menu_panels_drawn = array();
    foreach ($menu_drawn as $key) {
        $options = $menu_items[$key];

        //also add active class for full menu item that user viewed.
        $active_menu_class = '';
        if (isset($active_menu) && isset($options['id']) && $active_menu === $options['id']) {
            $active_menu_class = ' active';
        }

        // The entries of a row are the string built above under each entry's
        // own permission check. They are drawn as they are, so the panel shows
        // exactly what this person may reach and nothing is checked twice.
        $menu_panel_entries = '';
        if (isset($options['context']) && $options['context'] != false && isset($options['data-bs-content']) && $options['data-bs-content'] != false) {
            $menu_panel_entries = (string) $options['data-bs-content'];
        }

        $menu_panel_id = pg_menu_row_panel_id($options, $menu_panel_entries, $menu_panels_drawn);

        // The row's drawing (pg_menu_icon()), then a Bootstrap icon, then a
        // hand-made svg, then a letter in a circle, on a tile in the colour
        // of the row's category.
        $menu_row_tone = pg_menu_category_tone($key);
        if (isset($options['menu_icon']) && (($menu_icon_svg = pg_menu_icon($options['menu_icon'], '', '')) !== '')) {
            $output_menu_item_icon = $menu_icon_svg;
        } else if (isset($options['icon']) && $options['icon'] != '') {
            $output_menu_item_icon = '<i class="bi ' . $options['icon'] . '"></i>';
        } else if (isset($options['svg']) && $options['svg'] != '') {
            $output_menu_item_icon = $options['svg'];
        } else {
            $output_menu_item_icon = '<svg style="font-size:10px" width="16px" height="16px" data-name="empty icon" fill="currentcolor" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16"><text transform="translate(5 12)"><tspan x="0" y="0">' . (function_exists('mb_substr') ? mb_substr(lang($options['title']), 0, 1, 'UTF-8') : substr(lang($options['title']), 0, 1)) . '</tspan></text><path d="M8,.55C3.89.55.55,3.89.55,8s3.34,7.45,7.45,7.45,7.45-3.34,7.45-7.45S12.11.55,8,.55ZM8,14.86c-3.79,0-6.86-3.07-6.86-6.86S4.21,1.14,8,1.14s6.86,3.07,6.86,6.86-3.07,6.86-6.86,6.86Z"/></svg>';
        }
        $output_menu_item_icon = pg_menu_icon_tile($output_menu_item_icon, $menu_row_tone);

        // A count worth acting on, pinned to the row's right edge; collapsed
        // to the rail it sits on the icon's corner (backend.src.css). Zero
        // draws nothing: an empty pill would read as "something".
        // The panel's entry that the count is about carries the same pill, so
        // an opened row says where the number comes from.
        $output_menu_item_badge = pg_menu_count_badge($options['badge'] ?? 0, $options['badge_title'] ?? '')
            . pg_menu_live_count($options['live'] ?? 0, $options['live_title'] ?? '', $options['live_tone'] ?? 'live');

        // A row with a panel keeps its address, so a middle click or "open in
        // a new tab" still reaches its screen; a plain click opens the panel
        // instead (backend.src.js). The hint is filled there with the entry
        // of the panel that is the current page.
        $output_menu_row_panel = isset($options['row_attributes']) ? $options['row_attributes'] : '';
        $output_menu_row_end = '';
        if ($menu_panel_id !== '') {
            // The panel the click shows is the row's own, or a second-level
            // panel that stands open on this screen (pg_menu_row_click_panel()).
            $menu_click_panel_id = pg_menu_row_click_panel($options, $menu_panel_id);
            $output_menu_row_panel .= ' data-pg-menu-panel="' . $menu_click_panel_id . '" aria-controls="' . $menu_click_panel_id . '" aria-expanded="false"';
            $output_menu_row_end = '<span class="pg-menu-hint"></span><i class="bi bi-chevron-right pg-menu-chevron" aria-hidden="true"></i>';

            // A row that opens another row's panel draws none of its own.
            if ($menu_panel_id === 'menu_panel_' . (int) $options['id']) {
                $output_menu_panels .= pg_menu_panel($menu_panel_id, 'menu_item_' . $options['id'], lang($options['title']), $menu_panel_entries, $menu_row_tone);
                $menu_panels_drawn[(int) $options['id']] = true;
            }
        }

        // A row without a panel is the page itself when active (the
        // Dashboard); a panel row's current entry is marked by
        // markMenuCurrent() (backend.src.js).
        if (($active_menu_class !== '') && ($menu_panel_id === '')) {
            $output_menu_row_panel .= ' aria-current="page"';
        }

        // no-popover: the row keeps the browser's own title hint, which names
        // the icon on the rail, instead of a hover popover (pgBindTitlePopovers()).
        $menu_rows[$key] = '<a id="menu_item_' . $options['id'] . '"' . $output_menu_row_panel . (!empty($options['chat_dot']) ? ' data-pg-chat-dot' : '') . ' class="list-group-item list-group-item-action border-0 no-popover' . (($menu_panel_id !== '') ? ' pg-menu-parent' : '') . $active_menu_class . '" title="' . lang($options['title']) . '" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $options['href'] . '" ' . $output_parent_target . '>' . $output_menu_item_icon . '<span class="list-group-text">' . lang($options['title']) . '</span>' . $output_menu_item_badge . $output_menu_row_end . '</a>';


    }

    // The second level, opened from entries of a first-level panel.
    $output_menu_panels .= $menu_panels_nested;

    // The rows, then the panels they open; backend.src.js shows one of the
    // two at a time.
    // Each category's heading, then its rows; the untitled block at the top
    // (the dashboard and the workspace) has none.
    $output_all_menu_items = '';
    foreach (pg_menu_layout($menu_drawn, pg_menu_categories()) as $block) {
        if ($block['label'] !== '') {
            $output_all_menu_items .= pg_menu_heading($block['key'], lang($block['label']));
        }

        foreach ($block['slots'] as $slot) {
            $output_all_menu_items .= $menu_rows[$slot];
        }
    }

    return '<div class="pg-menu-main list-group list-group-flush" style="--bs-list-group-bg:transparent;">' . $output_all_menu_items . '</div>'
        . (($output_menu_panels !== '') ? '<div class="pg-menu-panels">' . $output_menu_panels . '</div>' : '')
        . $menu_tail;
}

/**
 * The explorer's tree in an area's menu panel (includes/fn/explorer_side.php).
 * Called inside the area's row, under its gate. On the area's own screen the
 * box is empty, opens by itself and marks the screen a navigator
 * (pg_menu_navigator()): the screen moves its tree into it. Anywhere else it
 * holds the fixed entries as links and the script that fills the tree is
 * added to what follows the menu, once.
 *
 * @param string $area      files or catalog
 * @param array  $user      the row validate_user() returned
 * @param bool   $toolbar   the menu is the front-end toolbar's
 * @param string $menu_tail what output_menu() prints after the menu
 * @return string
 */
function pg_menu_explorer_side($area, $user, $toolbar, &$menu_tail)
{
    static $script = false;

    if (pg_explorer_side_screen($_SERVER['SCRIPT_NAME'] ?? '', $toolbar == true) === $area) {
        pg_menu_navigator(true);

        return pg_explorer_side_markup(array('area' => $area, 'inplace' => true));
    }

    if (!$script) {
        $script = true;
        $menu_tail .= pg_js_bundle_tags('assets/js/explorer_side.min.js');
    }

    $erp = defined('ERP_ENABLED') && ERP_ENABLED && (($user['role'] < 3) || !empty($user['manage_erp']));

    return pg_explorer_side_markup(array(
        'area'    => $area,
        'api'     => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/api.php',
        'base'    => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/',
        'target'  => ($toolbar == true) ? '_parent' : '',
        'quick'   => pg_explorer_side_quick($area, (int) $user['role'], $erp, pg_schema_has('file_versions', 'artifact')),
        'loading' => lang('Loading…'),
        'error'   => lang('Something went wrong. Please try again.'),
        'retry'   => lang('Try again'),
        'expand'  => lang('Expand'),
        'close'   => lang('Collapse'),
    ));
}

/**
 * The categories of the main menu's rows, in the order they are drawn.
 *
 * Each category is a heading (an English lang() source) over its rows, named
 * by the slot ids output_menu() builds them under; the rows come in the order
 * listed. The untitled first one is drawn without a heading. Slots 3, 13, 16,
 * 17, 18 and 19 are retired and never come back, and no slot is ever
 * renumbered (operators pin rows by their slot); a new row gets a place here,
 * or is drawn at the end without a heading (pg_menu_layout()).
 *
 * @return array key => label (lang() source, '' for none), slots (ids)
 */
function pg_menu_categories()
{
    return array(
        // Automation flows (26) between the Dashboard and the Workspace: they
        // reach every part of the site, so they sit under no heading. A
        // person's pinned Incoming e-mail (27) comes after the Workspace and
        // My Notes, then a reviewer's My reviews (28).
        // Chat (30) right under the Workspace. Data tables (31) under the
        // flows: on with the Workspace off too.
        ''           => array('label' => '', 'slots' => array(0, 26, 31, 23, 30, 24, 27, 28)),
        'content'    => array('label' => 'Content', 'slots' => array(2, 1, 4, 5)),
        'design'     => array('label' => 'Design', 'slots' => array(21)),
        // Pick waves (29) is the row of a user with the "Packing only" right
        // alone, who has none of the others.
        'ecommerce'  => array('label' => 'Ecommerce', 'slots' => array(10, 11, 12, 14, 15, 29)),
        // The ERP has its own switch and rights, and runs without the store.
        'accounting' => array('label' => 'Accounting', 'slots' => array(22)),
        'marketing'  => array('label' => 'Marketing', 'slots' => array(6, 7, 9)),
        // Slot 20, the retired Site Settings row, is listed no more.
        'system'     => array('label' => 'System', 'slots' => array(8, 25)),
    );
}

/**
 * The rows a person gets, laid out in the menu's categories.
 *
 * Built only from the rows output_menu() built, each under its own gate, so a
 * category none of whose rows is there is left out with its heading: nothing
 * is checked a second time here. A row no category lists goes into an
 * untitled block at the end instead of being lost.
 *
 * @param array $drawn      the slot ids of the rows built, in any order
 * @param array $categories pg_menu_categories()
 * @return array of blocks: key, label ('' for none), slots (in the table's order)
 */
function pg_menu_layout($drawn, $categories)
{
    $here = array();

    foreach ($drawn as $slot) {
        $here[(int) $slot] = true;
    }

    $blocks = array();
    $listed = array();

    foreach ($categories as $key => $category) {
        $slots = array();

        foreach ($category['slots'] as $slot) {
            $listed[$slot] = true;

            if (isset($here[$slot])) {
                $slots[] = $slot;
            }
        }

        if (!empty($slots)) {
            $blocks[] = array('key' => (string) $key, 'label' => $category['label'], 'slots' => $slots);
        }
    }

    $rest = array();

    foreach ($drawn as $slot) {
        if (!isset($listed[(int) $slot])) {
            $rest[] = (int) $slot;
        }
    }

    if (!empty($rest)) {
        $blocks[] = array('key' => '', 'label' => '', 'slots' => $rest);
    }

    return $blocks;
}

/**
 * A category heading of the main menu: its name over the rows while the
 * labels show, a short line between the icons on the rail (backend.src.css).
 * Not a link and not a .list-group-item, so the menu's scripts, the loading
 * curtain and the current-entry marking pass it by.
 *
 * @param string $key   the category's key (pg_menu_categories())
 * @param string $label its name, translated
 * @return string
 */
function pg_menu_heading($key, $label)
{
    return '<div class="pg-menu-heading" id="menu_heading_' . h($key) . '"><span class="pg-menu-heading-text">' . h($label) . '</span></div>';
}

/**
 * The System tools row's entries: every tool of the System tools screen in
 * one list, under a heading per group of pg_settings_tool_groups().
 *
 * No entry for the screen itself (it opens from Site Settings' "System
 * tools" row and the search) and no second-level panels: a group's name is
 * only a heading. A group with no tool for the person prints no heading. A
 * tool keeps its own target (rel noopener) and its question
 * (data-confirm-content, asked by the panel's link handler).
 *
 * @param array  $groups        label, icon, items (label, icon, url, target, confirm)
 * @param string $base          the panel folder's address, ending in /
 * @param string $parent_target ' target=\'_parent\'' in the front-end toolbar
 * @return string the entries, '' when no group has a tool
 */
function pg_menu_tools_markup($groups, $base, $parent_target)
{
    $class = 'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi ';
    $entries = '';

    foreach ($groups as $group) {

        if (empty($group['items'])) {
            continue;
        }

        // A heading, not a link: the menu's script and its search read only
        // the links of a panel.
        $entries .= '<div class=\'pg-menu-panel-heading\'>' . h($group['label']) . '</div>';

        foreach ($group['items'] as $item) {
            $target = isset($item['target']) ? ' target=\'' . h($item['target']) . '\' rel=\'noopener\'' : $parent_target;
            $confirm = isset($item['confirm']) ? ' data-confirm-content=\'' . h($item['confirm']) . '\'' : '';

            // The name in a box of its own, so a name longer than the panel
            // ends in an ellipsis inside the entry (the entry is a flex row),
            // with the whole name as its title. A tool that opens outside the
            // panel says so with the mark at the row's end.
            $external = isset($item['target']) && ($item['target'] === '_blank');
            $entries .= '<a href=\'' . h($base . $item['url']) . '\'' . $target . $confirm . ' title=\'' . h($item['label']) . '\' class=\'' . $class . h($item['icon']) . ' bi-me-2\'>'
                . '<span class=\'pg-menu-entry-label\'>' . h($item['label']) . '</span>'
                . ($external ? '<i class=\'bi bi-box-arrow-up-right pg-menu-entry-ext\' aria-hidden=\'true\'></i><span class=\'visually-hidden\'>' . lang('(opens in a new tab)') . '</span>' : '')
                . '</a>';
        }
    }

    return $entries;
}

/**
 * The Other entry of a row's panel and the second-level panel it opens: the
 * entries kept one step further in. Under the Page Design Studio row these
 * are the classic designer's screens and Ads.
 *
 * The entry's address is Other's first screen, for a middle click; a plain
 * click opens the panel. It stands for a group and never for a page, so it is
 * left out of the search for the page's entry (data-pg-menu-skip). Nothing is
 * drawn when Other holds no link: the entry is there only for a person who
 * may open one of its screens.
 *
 * On a screen of one of Other's entries ($here) the entry is marked the way a
 * row is on its own screens (.active, with aria-current), which is what the
 * menu's script reads to keep a panel open from one page to the next: Other
 * stays open across its screens, those without an entry of their own
 * included.
 *
 * @param int    $row           the slot of the row whose panel holds the entry
 * @param string $entries       Other's entries, as output_menu() built them
 * @param string $parent_target ' target=\'_parent\'' in the front-end toolbar
 * @param string $tone          the row's category (pg_menu_category_tone()), for the
 *                              panel's icons
 * @param bool   $here          the page is a screen of one of Other's entries
 * @return array entry and panel (markup) and panel_id; all '' when Other
 *               holds no link
 */
function pg_menu_other_markup($row, $entries, $parent_target, $tone = '', $here = false)
{
    $entries = (string) $entries;

    if (!preg_match('/<a\b[^>]*\shref\s*=\s*([\'"])(.*?)\1/i', $entries, $first)) {
        return array('entry' => '', 'panel' => '', 'panel_id' => '');
    }

    $entry_id = 'menu_entry_' . (int) $row . '_other';
    $panel_id = 'menu_panel_' . (int) $row . '_other';
    $label = lang('Other');

    $entry = '<a id=\'' . $entry_id . '\' href=\'' . h(html_entity_decode($first[2], ENT_QUOTES, 'UTF-8')) . '\'' . $parent_target
        . ' data-pg-menu-skip class=\'btn btn-link pg-link-body-emphasis text-start text-decoration-none text-truncate bi bi-three-dots bi-me-2 pg-menu-parent' . ($here ? ' active\' aria-current=\'true' : '') . '\''
        . ' data-pg-menu-panel=\'' . $panel_id . '\' aria-controls=\'' . $panel_id . '\' aria-expanded=\'false\'>' . h($label)
        . '<i class=\'bi bi-chevron-right pg-menu-chevron\' aria-hidden=\'true\'></i></a>';

    return array(
        'entry'    => $entry,
        'panel'    => pg_menu_panel($panel_id, $entry_id, $label, $entries, $tone),
        'panel_id' => $panel_id,
    );
}

/**
 * The panel a click on a row of the main menu shows: the row's own, or the
 * second-level panel the row names in 'opens'. A row names one on the screens
 * of that panel's entries, where it stands open: the click lands in it, and
 * its way back leads to the row's own panel.
 *
 * @param array  $options  the row, as output_menu() built it
 * @param string $panel_id the row's panel (pg_menu_row_panel_id()), '' for none
 * @return string the id of the panel the click shows, '' for a plain link
 */
function pg_menu_row_click_panel($options, $panel_id)
{
    $panel_id = (string) $panel_id;

    if (($panel_id !== '') && isset($options['opens']) && preg_match('/^menu_panel_[a-z0-9_]+$/', (string) $options['opens'])) {
        return (string) $options['opens'];
    }

    return $panel_id;
}

/**
 * Whether a row of the main menu opens a panel of its entries inside the menu
 * or is a plain link to its screen.
 *
 * A row opens a panel when it has more than one entry, a control of its own
 * (a form or a select), or a single entry that goes somewhere other than the
 * row itself. One entry that is the row's own screen would make a panel of
 * one line, so that row stays a link.
 *
 * @param string $entries  the row's entries, as output_menu() built them
 * @param string $row_href the row's own address, relative to the panel folder
 * @return bool
 */
function pg_menu_row_opens_panel($entries, $row_href)
{
    $entries = (string) $entries;

    if (trim($entries) === '') {
        return false;
    }

    if (preg_match('/<(form|select|input|textarea|button)\b/i', $entries)) {
        return true;
    }

    $count = preg_match_all('/<a\b[^>]*>/i', $entries, $links);

    if (!$count) {
        return false;
    }

    if ($count > 1) {
        return true;
    }

    if (!preg_match('/\shref\s*=\s*([\'"])(.*?)\1/i', $links[0][0], $href)) {
        return true;
    }

    $target = html_entity_decode($href[2], ENT_QUOTES, 'UTF-8');
    $row_href = (string) $row_href;

    if (($row_href === '') || ($target === '')) {
        return true;
    }

    return !(($target === $row_href) || (substr($target, -(strlen($row_href) + 1)) === '/' . $row_href));
}

/**
 * Whether a row of the main menu opens a panel: a row that asks for one
 * ('panel', for a panel a script fills, such as the Workspace list), or one
 * whose entries make it one (pg_menu_row_opens_panel()).
 *
 * @param array  $options the row, as output_menu() built it
 * @param string $entries the row's entries
 * @return bool
 */
function pg_menu_row_has_panel($options, $entries)
{
    if (!empty($options['panel']) && (trim((string) $entries) !== '')) {
        return true;
    }

    return pg_menu_row_opens_panel($entries, isset($options['href']) ? $options['href'] : '');
}

/**
 * The panel a row of the main menu opens: its own (menu_panel_<row id>), the
 * panel of the row it names in 'panel_of' once that panel is drawn (the
 * pinned My Notes row opens the Workspace list), or none.
 *
 * @param array  $options the row, as output_menu() built it
 * @param string $entries the row's entries
 * @param array  $drawn   row id => true for each row whose panel is drawn so far
 * @return string the panel's id, '' for a row that is a plain link
 */
function pg_menu_row_panel_id($options, $entries, $drawn)
{
    if (isset($options['panel_of'])) {
        $of = (int) $options['panel_of'];

        return isset($drawn[$of]) ? 'menu_panel_' . $of : '';
    }

    return pg_menu_row_has_panel($options, $entries) ? 'menu_panel_' . (int) $options['id'] : '';
}

/**
 * The row whose panel holds the store's Customers and Referrals reports
 * (view_customer_report.php, view_referral_report.php), which admit everyone
 * with the reports right: the Visitors row (6) when it is built, else the
 * Orders row (10) of a store user, else the Order Reports row (15) a
 * reports-only user gets.
 *
 * @param bool $visitors_row     the Visitors row is built for the person
 * @param bool $manage_ecommerce the person has the store right (USER_MANAGE_ECOMMERCE)
 * @return int the row's slot
 */
function pg_menu_customer_reports_row($visitors_row, $manage_ecommerce)
{
    if ($visitors_row) {
        return 6;
    }

    return $manage_ecommerce ? 10 : 15;
}

/**
 * Adds entries to a row of the main menu, building the row from $defaults
 * when it is not there: a screen that admits a person without the row it
 * usually sits in (a role 3 booking staff member without calendars, a
 * volunteer coordinator without contacts) still has its way from the menu.
 * Entries after others go under a divider.
 *
 * @param array|null $row      the row as output_menu() built it so far, or null
 * @param array      $defaults id, href, menu_icon, color_class, title of a new row
 * @param string     $entries  the entries' markup
 * @return array the row
 */
function pg_menu_row_add_entries($row, $defaults, $entries)
{
    if (empty($row) || !isset($row['id'])) {
        $row = $defaults;
        $row['context'] = true;
        $row['data-bs-content'] = '';
    }

    $content = isset($row['data-bs-content']) ? (string) $row['data-bs-content'] : '';

    if ($content !== '') {
        $content .= '<hr class=\'divider my-3\' />';
    }

    $row['data-bs-content'] = $content . $entries;

    return $row;
}

/**
 * The row a form field screen (view_fields.php, add_field.php,
 * edit_field.php, preview_form.php) marks: the row of the form's owner. A
 * page's form is in Pages (2), a product's in Products (11), a variant set's
 * form template in the Catalog Manager (12). The ids are read in the order
 * the screens read them: a page first, then a product, then a variant set;
 * a field read by its id names its form type, which tells a template
 * (product_group) from a product's copy of it.
 *
 * @param mixed  $page_id
 * @param mixed  $product_id
 * @param mixed  $product_group_id
 * @param string $form_type the field's form_type, '' when not read
 * @return int the row's slot
 */
function pg_menu_form_fields_row($page_id, $product_id, $product_group_id, $form_type = '')
{
    $given = function ($id) {
        return is_scalar($id) && ((string) $id !== '') && ((string) $id !== '0');
    };

    if ($given($page_id)) {
        return 2;
    }

    if ($form_type === 'product_group') {
        return 12;
    }

    if ($given($product_id)) {
        return 11;
    }

    return $given($product_group_id) ? 12 : 2;
}

/**
 * Whether the main menu draws the Bookings entry for a person: once a booking
 * service exists, for those the agenda opens to (view_bookings.php,
 * pg_booking_agenda_user_scope()).
 *
 * @param array $user the row validate_user() returned
 * @return bool
 */
function pg_menu_bookings_open($user)
{
    if (!pg_booking_ready() || ((int) db_value("SELECT COUNT(*) FROM booking_services") === 0)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    return pg_booking_agenda_user_scope($user) !== false;
}

/**
 * The red count pill of a menu row or of a panel entry.
 *
 * Zero or less draws nothing: an empty pill would read as "something".
 *
 * @param mixed  $count
 * @param string $title  Hover text naming what is counted
 * @return string
 */
function pg_menu_count_badge($count, $title = '')
{
    $count = is_numeric($count) ? (int) $count : 0;

    if ($count <= 0) {
        return '';
    }

    $title = (string) $title;

    return '<span class="pg-menu-badge badge rounded-pill theme-danger"' . (($title !== '') ? ' title="' . h($title) . '"' : '') . '>' . (($count > 99) ? '99+' : (string) $count) . '</span>';
}

/**
 * The quiet count of a menu row: how many of something are going on now
 * (the Automation flows row's flows running), which asks nothing of the
 * person, so a small dot and the number in the label's second shade, never
 * the red pill. On the rail only the dot shows, on the icon's corner
 * (backend.src.css); the words are there for a screen reader.
 *
 * Tone 'warning' is the count of something that only informs and is not
 * going on (the Products row's products out of stock): the dot in the
 * warning tone and still, with no pulse.
 *
 * Zero or less draws nothing, like pg_menu_count_badge().
 *
 * @param mixed  $count
 * @param string $title the words for the count, its hover text
 * @param string $tone  'live' (the pulsing success dot) or 'warning'
 * @return string
 */
function pg_menu_live_count($count, $title = '', $tone = 'live')
{
    $count = is_numeric($count) ? (int) $count : 0;

    if ($count <= 0) {
        return '';
    }

    $title = (string) $title;
    $shown = ($count > 99) ? '99+' : (string) $count;

    return '<span class="pg-menu-live' . (($tone === 'warning') ? ' pg-menu-live-warning' : '') . '"' . (($title !== '') ? ' title="' . h($title) . '"' : '') . '>'
        . '<span class="pg-menu-live-n"' . (($title !== '') ? ' aria-hidden="true"' : '') . '>' . $shown . '</span>'
        . (($title !== '') ? '<span class="visually-hidden">' . h($title) . '</span>' : '')
        . '</span>';
}

/**
 * The colour of a main menu row and of the panel it opens: the key of the
 * row's category in pg_menu_categories() ('top' for the untitled block at
 * the top, and for a row no category lists).
 *
 * A row's tile (pg_menu_icon_tile()) and its panel (data-pg-menu-tone)
 * carry it; backend.src.css gives each category its tone.
 *
 * @param int $slot the row's slot id
 * @return string top, content, design, ecommerce, accounting, marketing or system
 */
function pg_menu_category_tone($slot)
{
    foreach (pg_menu_categories() as $key => $category) {
        if (in_array((int) $slot, $category['slots'], true)) {
            return ($key === '') ? 'top' : (string) $key;
        }
    }

    return 'top';
}

/**
 * One panel of the main menu: what a row with several entries opens inside
 * the menu in place of the rows, headed by the way back and the row's name.
 *
 * @param string $panel_id id of the panel (menu_panel_<row id>)
 * @param string $row_id   id of the row that opens it
 * @param string $title    the row's name, translated
 * @param string $entries  the row's entries, as output_menu() built them
 * @param string $tone     the row's category (pg_menu_category_tone()), which colours
 *                         the entries' icons; '' leaves them plain
 * @return string
 */
function pg_menu_panel($panel_id, $row_id, $title, $entries, $tone = '')
{
    $tone = preg_match('/^[a-z]+$/', (string) $tone) ? ' data-pg-menu-tone="' . $tone . '"' : '';

    // The entries wrap onto a second line in the panel instead of ending in
    // an ellipsis (backend.src.css): the text-truncate utility output_menu()
    // gives them would win over the panel's rule from its later layer.
    $entries = str_replace(' text-truncate ', ' ', (string) $entries);

    return '<div id="' . $panel_id . '" class="pg-menu-panel" data-pg-menu-row="' . $row_id . '"' . $tone . ' role="group" aria-labelledby="' . $panel_id . '_title">'
        . '<div class="pg-menu-panel-head">'
        . '<button type="button" class="pg-menu-back no-popover" data-pg-menu-back aria-label="' . h(lang('Back')) . '" title="' . h(lang('Back')) . '"><i class="bi bi-arrow-left" aria-hidden="true"></i></button>'
        . '<span id="' . $panel_id . '_title" class="pg-menu-panel-title">' . h($title) . '</span>'
        . '</div>'
        . '<div class="pg-menu-panel-body">' . $entries . '</div>'
        . '</div>';
}

// The address the account menu's Check License button opens: the screen it is
// on, with that screen's own query (view_order.php?id=…) kept, and
// check_license_again set to the moment the button was drawn
// (pg_license_force_requested()). A relative "?…" keeps the path.
function pg_license_check_again_url($query, $now = null)
{
    $query = is_array($query) ? $query : array();
    unset($query['check_license_again']);
    $query['check_license_again'] = ($now === null) ? time() : (int) $now;

    return '?' . http_build_query($query);
}

// Whether check_license_again ($value, the moment Check License was drawn)
// forces a check: only when no check has been made since ($last_check, the
// session's last attempt). The address keeps the value, so a reload, or a
// link of the next screen that copies the query, comes after the forced
// check and reads the session instead of asking the server on every page.
function pg_license_force_requested($value, $last_check)
{
    if (!is_string($value) || (preg_match('/\A[1-9][0-9]{0,18}\z/', $value) !== 1)) {
        return false;
    }

    return (int) $value >= (int) $last_check;
}

// Whether license_check() should ask the license server now. $status is the
// status the session holds from the last attempt ('' when that attempt got no
// usable answer), $last_check its time (0 when this session has not asked
// yet). A good answer is trusted for 12 hours; a failed attempt is retried
// after 15 minutes rather than on every page, since an unreachable server
// costs each attempt up to the request's 10-second timeout. $kept: the status
// is the one from before a failed attempt (pg_license_state_kept()), so the
// failed attempt's wait counts.
function pg_license_check_due($force, $status, $last_check, $now, $kept = false)
{
    if ($force) {
        return true;
    }

    $last_check = (int) $last_check;

    if ($last_check <= 0) {
        return true;
    }

    $elapsed = (int) $now - $last_check;

    if (((string) $status === '') || $kept) {
        return $elapsed >= 900;
    }

    return $elapsed > 43200;
}

// A licence key in its one form: dashes and blanks out, upper case. The key
// field takes it with or without dashes, in any case.
function pg_license_key_normalize($key)
{
    $key = is_string($key) ? $key : '';

    // strtoupper() follows the locale before PHP 8.2.
    return strtr((string) preg_replace('/[\s-]+/', '', $key), 'abcdefghijklmnopqrstuvwxyz', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ');
}

// Whether a normalised key can be a licence key: 16 of 0-9 and A-Z without
// I, L, O and U (the old 16-digit keys among them). Any other key is not
// sent to the licence server.
function pg_license_key_valid($key)
{
    return is_string($key) && (preg_match('/\A[0-9A-HJKMNP-TV-Z]{16}\z/', $key) === 1);
}

// The pg_vendor_api_request() options of POST /licenses/verify for a
// normalised key: the key as the bearer, the version (only a release number)
// and the update channel as the body. site_required: the licence binds to
// the site name, so without one nothing is sent. $keeper: the field a site
// with a Site keeper adds.
function pg_license_v1_options($key, $version, $channel, $keeper = null)
{
    $body = array();

    if ((string) $version !== '') {
        $body['version'] = (string) $version;
    }

    $body['channel'] = (string) $channel;

    // The Site keeper's heartbeat (site_keeper_heartbeat.php).
    if (is_array($keeper)) {
        $body['keeper'] = $keeper;
    }

    return array(
        'headers'       => array('Authorization: Bearer ' . $key),
        'body'          => json_encode($body),
        'site_required' => true,
    );
}

// The licence check's answer, asked by $ask with the field $keeper. A body
// the server cannot take (400, 413, 422) says nothing about the licence: it
// is asked once more without the field, which alone can be at fault. 'taken':
// whether the server took the field. Pure but for $ask.
function pg_license_verify_ask($ask, $keeper)
{
    $answer = $ask($keeper);
    $taken = ((int) $answer['status'] === 200);

    if (($keeper !== null) && in_array((int) $answer['status'], array(400, 413, 422), true)) {
        $answer = $ask(null);
    }

    return array('answer' => $answer, 'taken' => $taken);
}

// What one answer of POST /licenses/verify tells the licence check
// (tests/fixtures/vendor_api/licence_mapping.json): status, error_code and
// P_end_d in the shape license_check() stored from the old server, plus the
// card's type and site rights. Only a schema-valid 200, a 401 problem with
// code invalid_license and a 403 problem with code seats_full or
// access_blocked are an answer; anything else is unusable (status '', asked
// again after 15 minutes). Type and site rights come only from a 200.
function pg_license_map_v1($answer)
{
    $out = array('status' => '', 'error_code' => '', 'P_end_d' => '', 'type' => '', 'sites_used' => null, 'sites_total' => null);
    $answer = is_array($answer) ? $answer : array();

    if (!empty($answer['errno'])) {
        return $out;
    }

    $status = isset($answer['status']) ? (int) $answer['status'] : 0;

    if ($status !== 200) {
        $problem = pg_vendor_api_problem($answer);
        $codes = array(401 => array('invalid_license' => 'no_match'), 403 => array('seats_full' => 'seats_full', 'access_blocked' => 'access_blocked'));

        if ($problem && isset($codes[$problem['status']][$problem['code']])) {
            $out['status'] = 'error';
            $out['error_code'] = $codes[$problem['status']][$problem['code']];
        }

        return $out;
    }

    if (pg_vendor_api_media_type(isset($answer['content_type']) ? $answer['content_type'] : '') !== 'application/json') {
        return $out;
    }

    $data = json_decode(isset($answer['body']) ? (string) $answer['body'] : '');
    $license = (($data instanceof stdClass) && isset($data->license)) ? $data->license : null;

    if (!($license instanceof stdClass)
        || !isset($license->status) || !in_array($license->status, array('active', 'expired', 'suspended'), true)
        || !isset($license->valid_until) || !is_string($license->valid_until)
        || (preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $license->valid_until, $date) !== 1)
        || !checkdate((int) $date[2], (int) $date[3], (int) $date[1])
        || !isset($license->type) || !is_string($license->type)
        || !isset($license->sites) || !($license->sites instanceof stdClass)
        || !isset($license->sites->used, $license->sites->total)
        || !is_int($license->sites->used) || ($license->sites->used < 0)
        || !is_int($license->sites->total) || ($license->sites->total < 1)) {
        return $out;
    }

    if ($license->status === 'suspended') {
        $out['status'] = 'error';
        $out['error_code'] = 'suspended';
    } else {
        // An expired licence is told by its past date, as before.
        $out['status'] = 'success';
        $out['P_end_d'] = $license->valid_until;
    }

    $out['type'] = $license->type;
    $out['sites_used'] = $license->sites->used;
    $out['sites_total'] = $license->sites->total;

    return $out;
}

/**
 * The licence state a check without an answer leaves in place: one the Kodpen
 * API confirmed (status 'success', source 'v1') whose last day has not
 * passed. A server that is down says nothing about the licence. Pure.
 *
 * @param mixed    $before the session's licence state before the check
 * @param string   $status the check's status, '' when no usable answer came
 * @param DateTime $today  today without a time
 * @return array|null the values to put back, the days left counted from
 *                    $today and 'kept' set for pg_license_check_due(); null
 *                    when nothing is kept (a refusal, an ended licence, the
 *                    old server's state)
 */
function pg_license_state_kept($before, $status, DateTime $today)
{
    $before = is_array($before) ? $before : array();
    $ends = isset($before['expiration_date_formatted']) ? $before['expiration_date_formatted'] : null;

    if (((string) $status !== '')
        || !isset($before['status'], $before['source'])
        || ($before['status'] !== 'success') || ($before['source'] !== 'v1')
        || !($ends instanceof DateTime) || ($today > $ends)) {
        return null;
    }

    return array(
        'status'                    => 'success',
        'error_code'                => '',
        'countdown'                 => (int) $today->diff($ends)->format('%a'),
        'expiration_date_formatted' => $ends,
        'type'                      => isset($before['type']) ? $before['type'] : '',
        'sites_used'                => isset($before['sites_used']) ? $before['sites_used'] : null,
        'sites_total'               => isset($before['sites_total']) ? $before['sites_total'] : null,
        'kept'                      => true,
    );
}

// The licence type's name for the card: Kodpen's own name of a known type,
// any other type by its code (escaped); '' when the type is not known (the
// old server, or an answer other than a schema-valid 200). HTML.
function pg_license_type_name($type)
{
    $names = array('demo' => lang('Demo'), 'premium' => lang('Premium'), 'enterprise' => lang('Enterprise'));
    $type = is_string($type) ? $type : '';

    if ($type === '') {
        return '';
    }

    return isset($names[$type]) ? $names[$type] : h($type);
}

// The licence card's row: "Pinegrap <type> · <state>" when the type is known,
// else the product's paid licence name as before. $short leaves the product's
// name out, for the row that names a campaign too. HTML.
function pg_license_card_title($type, $status_text, $short = false)
{
    $name = pg_license_type_name($type);

    if ($short) {
        $title = ($name === '') ? 'Premium' : $name;
    } else {
        $title = ($name === '') ? 'Pinegrap Premium™' : 'Pinegrap ' . $name;
    }

    return $title . ' · ' . h((string) $status_text);
}

// The licence card's site rights: "3 / 5" when both counts are known. The
// type is named on the card's row (pg_license_card_title()).
function pg_license_card_details($sites_used, $sites_total)
{
    if (!is_int($sites_used) || !is_int($sites_total)) {
        return '';
    }

    return '<div class="px-5 pt-3 text-center"><div class="pg-lic-sites fg-secondary small">'
        . lang(array('string' => 'Site rights: {var:1} / {var:2}', 'vars' => array($sites_used, $sites_total)))
        . '</div></div>';
}

// The licence card's expiry date as plain text, in the panel's language and
// the site's date order like the panel's other dates (get_absolute_time()).
// The licence ends on a day, so only the date is written.
function pg_license_expiry_text(DateTime $expiration)
{
    return get_absolute_time(array('timestamp' => $expiration->getTimestamp(), 'type' => 'date', 'format' => 'plain_text'));
}

// The licence card's sentence for a definitive refusal; '' for a technical
// failure, which keeps its own text.
function pg_license_error_notice($error_code)
{
    switch ((string) $error_code) {
        case 'no_match':
        case 'no_key':
            return lang('Your license is not valid. You cannot benefit from some features.');
        case 'suspended':
            return lang('Your license is suspended. You cannot benefit from some features.');
        case 'seats_full':
            return lang('Every site right of this license is in use; to use it on a new site, first have one of its sites released.');
        case 'access_blocked':
            return lang('Service access is closed for this site.');
    }

    return '';
}

/**
 * The Hostname box as the column keeps it: the host and its port. A scheme,
 * a path, a query and a fragment are cut, so an address copied from the
 * browser ("https://example.com/") does not store a slash that doubles in
 * every link built from HOSTNAME_SETTING. Pure.
 *
 * @param mixed $raw the posted box
 * @return string
 */
function pg_general_hostname_posted($raw)
{
    $hostname = trim(is_scalar($raw) ? (string) $raw : '');
    $hostname = preg_replace('#^https?://#i', '', $hostname);
    $cut = strcspn($hostname, '/?#');

    return trim(substr($hostname, 0, $cut));
}

/**
 * Why a new Hostname cannot be kept, '' when it can: every link in a mail
 * and the sitemap start with it, and none opens with a space, an @ or a comma
 * in it. One already stored stops no save of another field. Pure but for
 * lang().
 *
 * @param string $hostname pg_general_hostname_posted()
 * @param string $stored   the Hostname as it is
 * @return string
 */
function pg_general_hostname_refusal($hostname, $stored)
{
    if (($hostname === '') || ($hostname === $stored) || preg_match('/^(?:\[[0-9a-f:.]+\]|[\p{L}\p{N}\p{M}._-]+)(?::[0-9]{1,5})?$/iuD', $hostname)) {
        return '';
    }

    return lang('Type the Hostname as the site\'s name alone, for example www.example.com: links in e-mails would not open with this one.');
}

// What the key field warns about the site name ($hostname, HOSTNAME_SETTING):
// 'local' when only this machine or its network knows it (it still spends a
// site right), 'none' when it is no site name at all (every check fails),
// '' otherwise, a non-ASCII name without intl included.
function pg_license_site_warning($hostname, $idn = null)
{
    $canonical = pg_vendor_api_canonical_site($hostname, $idn);

    if ($canonical === false) {
        return '';
    }

    if ($canonical === null) {
        return 'none';
    }

    return pg_vendor_api_site_local($canonical) ? 'local' : '';
}

// license_check()
// PHP 7.1 - 8.6 compatible helper to validate and display subscription/license status.
// Improvements:
//  - Robust input checks and fallbacks (cURL or file_get_contents).
//  - Safer JSON handling and session updates.
//  - Clear docblock and conservative use of language/features compatible with PHP 7.0+.
//  - Keeps original behavior: returns different outputs depending on $properties['output']
//    ('bar' returns HTML fragment for header bar, 'text' returns 'licensed'/'not_licensed',
//     otherwise it will block access and display a promotional/licensing page).
function license_check($properties = false)
{
    // Simple doc / usage:
    // license_check(); // default behavior - may exit() if not licensed
    // license_check(array('output'=>'bar')); // returns the account menu status block, or '' if no key
    // license_check(array('output'=>'badge')); // returns a colour word for the avatar dot, or '' if no key
    // license_check(array('output'=>'campaign')); // returns the campaigns in force on a valid license (pg_ai_quota_campaign()), or null
    // license_check(array('output'=>'text')); // returns 'licensed' or 'not_licensed'
    global $user;

    // normalize properties
    $output_information = '';
    if (is_array($properties) && isset($properties['output'])) {
        $output_information = $properties['output'];
    }

    $output_notice_title_classes = '';
    $output_counter = '';
    $output_license_status_color_class = '';
    $output_extend_license_button = '';
    // Whether the license state offers Check License; drawn only for a role
    // that may force the re-check (see $force_check below).
    $output_check_license_button = false;
    $license_valid = false;

    // Use DateTime for date arithmetic, use today without time
    try {
        $today = new DateTime('today');
    } catch (\Exception $e) {
        // fallback: create from formatted string
        $today = new DateTime(date('Y-m-d'));
    }

    // Ensure SUBSCRIPTION_KEY constant exists and is not empty
    if (defined('SUBSCRIPTION_KEY') && trim(SUBSCRIPTION_KEY) !== '') {

        // initialize session array path
        if (!isset($_SESSION['software'])) {
            $_SESSION['software'] = array();
        }
        if (!isset($_SESSION['software']['settings'])) {
            $_SESSION['software']['settings'] = array();
        }
        if (!isset($_SESSION['software']['settings']['license'])) {
            $_SESSION['software']['settings']['license'] = array();
        }

        // Determine whether we should force-check the license (GET param) or re-check after 12 hours
        // Only manager-level and above (role <= 2) may trigger an immediate re-check;
        // this prevents lower-privilege users from hammering the license server on every request.
        $last_check = isset($_SESSION['software']['settings']['license']['last_check']) ? (int) ($_SESSION['software']['settings']['license']['last_check'] ?? '') : 0;

        $force_check = false;
        if (isset($_GET['check_license_again']) && isset($user['role']) && ((int) $user['role'] <= 2)) {
            $force_check = pg_license_force_requested($_GET['check_license_again'], $last_check);
        }

        // A state the old api2 server left in the session (an update
        // installed during it) is asked again at once.
        if (($_SESSION['software']['settings']['license']['source'] ?? '') !== 'v1') {
            $last_check = 0;
        }
        $session_status = isset($_SESSION['software']['settings']['license']['status']) ? (string) $_SESSION['software']['settings']['license']['status'] : '';
        $need_check = pg_license_check_due($force_check, $session_status, $last_check, time(), !empty($_SESSION['software']['settings']['license']['kept']));

        // The account menu asks more than once on one page (the licence card,
        // the avatar dot, the campaign); only the first call may go to the
        // server, so a forced re-check is not sent twice either.
        static $license_asked_this_request = false;

        if ($license_asked_this_request) {
            $need_check = false;
        }

        if ($need_check) {
            $license_asked_this_request = true;
            $license_before = $_SESSION['software']['settings']['license'];

            // Clear previous license indicators (we'll set again below)
            $_SESSION['software']['settings']['license']['status'] = '';
            $_SESSION['software']['settings']['license']['error_code'] = '';
            $_SESSION['software']['settings']['license']['countdown'] = '';
            $_SESSION['software']['settings']['license']['expiration_date_formatted'] = '';

            // The card's type and site rights, and which server answered.
            $_SESSION['software']['settings']['license']['type'] = '';
            $_SESSION['software']['settings']['license']['sites_used'] = null;
            $_SESSION['software']['settings']['license']['sites_total'] = null;
            unset($_SESSION['software']['settings']['license']['source'], $_SESSION['software']['settings']['license']['kept']);

            // The Kodpen API. A key outside the licence alphabet is not
            // sent: it is refused at once, like a key the server does
            // not know.
            $license_key = pg_license_key_normalize(SUBSCRIPTION_KEY);

            if (pg_license_key_valid($license_key)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_heartbeat.php');
                $keeper_beat = pg_keeper_beat_now(time());
                $asked = pg_license_verify_ask(function ($keeper) use ($license_key) {
                    return pg_vendor_api_request('POST', pg_vendor_api_url('/licenses/verify'),
                        pg_license_v1_options($license_key, pg_vendor_api_version(), function_exists('pg_update_channel') ? pg_update_channel() : 'stable', $keeper));
                }, $keeper_beat);
                $answer = $asked['answer'];
                pg_keeper_beat_done($keeper_beat, $asked['taken'], time());
                $decoded = pg_license_map_v1($answer);
                $response = $answer['body'];
                $curl_errno = $answer['errno'];
                $curl_error = $answer['error'];
            } else {
                $decoded = array('status' => 'error', 'error_code' => 'no_match', 'P_end_d' => '', 'type' => '', 'sites_used' => null, 'sites_total' => null);
                $response = '';
                $curl_errno = 0;
                $curl_error = '';
            }

            $_SESSION['software']['settings']['license']['type'] = $decoded['type'];
            $_SESSION['software']['settings']['license']['sites_used'] = $decoded['sites_used'];
            $_SESSION['software']['settings']['license']['sites_total'] = $decoded['sites_total'];
            $_SESSION['software']['settings']['license']['source'] = 'v1';

            // Stamped for every attempt, answered or not: pg_license_check_due()
            // measures the wait from it, after a failure too.
            $_SESSION['software']['settings']['license']['last_check'] = time();

            if ($decoded && isset($decoded['status'])) {
                $_SESSION['software']['settings']['license']['status'] = $decoded['status'];
            } else {
                // If no structured response, set a technical error message for display
                $_SESSION['software']['settings']['license']['status'] = '';
            }

            if ($decoded && isset($decoded['error_code'])) {
                $_SESSION['software']['settings']['license']['error_code'] = $decoded['error_code'];
            }

            // successful license verification path
            if (isset($_SESSION['software']['settings']['license']['status']) && ($_SESSION['software']['settings']['license']['status'] ?? '') === 'success') {
                // server returns end date in 'P_end_d' per original code - guard it
                if (isset($decoded['P_end_d']) && $decoded['P_end_d'] !== '') {
                    try {
                        $expiration_date = new DateTime($decoded['P_end_d']);
                    } catch (\Exception $e) {
                        // try alternate formats
                        $expiration_date = DateTime::createFromFormat('d-m-Y', $decoded['P_end_d']);
                        if ($expiration_date === false) {
                            // last fallback: try to parse using strtotime
                            $ts = strtotime($decoded['P_end_d']);
                            $expiration_date = $ts ? new DateTime(date('Y-m-d', $ts)) : null;
                        }
                    }
                    if ($expiration_date instanceof DateTime) {
                        $_SESSION['software']['settings']['license']['expiration_date_formatted'] = $expiration_date;
                        // compute days difference
                        $diff = $today->diff($expiration_date);
                        // %a gives total days; ensure format method exists (it does)
                        $countdown = (int) $diff->format('%a');
                        $_SESSION['software']['settings']['license']['countdown'] = $countdown;
                    }
                }
            } else {
                // store diagnostic info for admin display
                $_SESSION['software']['settings']['license']['diag_errno'] = $curl_errno;
                $_SESSION['software']['settings']['license']['diag_error'] = $curl_error;
                $_SESSION['software']['settings']['license']['diag_response'] = is_string($response) ? mb_substr($response, 0, 300, 'UTF-8') : '';
            }

            // No answer: a licence confirmed before stays until its last day.
            $license_kept = pg_license_state_kept($license_before, $_SESSION['software']['settings']['license']['status'], $today);

            if ($license_kept !== null) {
                $_SESSION['software']['settings']['license'] = array_merge($_SESSION['software']['settings']['license'], $license_kept);
            }
        } // end need_check

        // Interpret the session license values and set output variables
        $status = isset($_SESSION['software']['settings']['license']['status']) ? ($_SESSION['software']['settings']['license']['status'] ?? '') : '';
        $error_code = isset($_SESSION['software']['settings']['license']['error_code']) ? ($_SESSION['software']['settings']['license']['error_code'] ?? '') : '';
        $countdown = isset($_SESSION['software']['settings']['license']['countdown']) ? (int) ($_SESSION['software']['settings']['license']['countdown'] ?? '') : 0;
        $expiration_dt = isset($_SESSION['software']['settings']['license']['expiration_date_formatted']) ? ($_SESSION['software']['settings']['license']['expiration_date_formatted'] ?? '') : null;
        $diag = array(
            'errno' => isset($_SESSION['software']['settings']['license']['diag_errno']) ? ($_SESSION['software']['settings']['license']['diag_errno'] ?? '') : '',
            'error' => isset($_SESSION['software']['settings']['license']['diag_error']) ? ($_SESSION['software']['settings']['license']['diag_error'] ?? '') : '',
            'response' => isset($_SESSION['software']['settings']['license']['diag_response']) ? ($_SESSION['software']['settings']['license']['diag_response'] ?? '') : '',
        );

        if ($status === 'success' && $expiration_dt instanceof DateTime && ($countdown >= 0) && ($today <= $expiration_dt)) {
            $output_notice_title = lang('Congratulations! Your license is valid.');
            $output_notice_title_classes .= ' rounded-4 fg-success';
            $output_counter = '<h6 class="text-center">' . lang(array('string' => '{var:1} days left', 'vars' => array($countdown))) . '</h6>';
            $progress_width = ($countdown / 365 * 100);
            if ($progress_width < 0) {
                $progress_width = 0;
            }
            if ($progress_width > 100) {
                $progress_width = 100;
            }
            $output_counter .=
                '<div class="m-3 row">
                    <div class="col p-0" style="padding-right:2px !important">
                        <div class="progress rounded-0 w-100" style="--bs-progress-height: .2rem;">
                            <div class="progress-bar" style="width: ' . h($progress_width) . '%;" aria-valuenow="' . h($countdown) . '" aria-valuemin="0" aria-valuemax="365"></div>
                        </div>
                    </div>
                </div>';

            $output_license_status_color_class = '';
            if ($countdown <= 60) {
                $output_license_status_color_class = ' fg-warning';
                $output_extend_license_button = '<a href="https://www.kodpen.com/iletisim" class="menu-item text-truncate" target="_blank">' . lang('Extend License') . '</a>';
                if ($countdown <= 10) {
                    $output_notice_title_classes .= ' rounded-4 fg-danger';
                    $output_notice_title = lang('Your software license is about to expire, and if it is not renewed, you will be deprived of some features.');
                }
            }

            $license_valid = true;
        } else {
            // Not successful or expired
            if ($status === 'success' && $expiration_dt instanceof DateTime) {
                // expired
                $output_notice_title = lang('Your license has expired. You cannot benefit from some features.');
                $output_notice_title_classes .= ' rounded-4 fg-danger';
                $output_license_status_color_class = ' fg-danger';
                $output_check_license_button = true;
                $output_extend_license_button = '<a href="https://www.kodpen.com/iletisim" class="menu-item text-truncate" target="_blank">' . lang('Buy License') . '</a>';
            } else {
                // invalid or technical error
                if (pg_license_error_notice($error_code) !== '') {
                    // A definitive refusal: an unknown key, a suspended
                    // licence, no free site right, closed service access.
                    $output_notice_title = pg_license_error_notice($error_code);
                    $output_notice_title_classes .= ' rounded-4 fg-danger';
                    $output_license_status_color_class = ' fg-danger';
                    $output_check_license_button = true;
                    if (in_array($error_code, array('no_match', 'no_key', 'seats_full'), true)) {
                        $output_extend_license_button = '<a href="https://www.kodpen.com/iletisim" class="menu-item text-truncate" target="_blank">' . lang('Buy License') . '</a>';
                    }
                } else {
                    $output_notice_title = lang('License verification failed due to technical reason. You cannot benefit from some features.');
                    $output_notice_title_classes .= ' rounded-4 fg-danger';
                    $output_license_status_color_class = ' fg-danger';
                    $output_check_license_button = true;
                }
            }
        }
    } else {
        // No subscription key provided
        $output_notice_title = lang('No license key provided in Site Settings. You cannot benefit from some features.');
        $output_notice_title_classes .= ' rounded-4 fg-danger';
    }

    // The Pinegrap AI figures the card shows, and the campaign among them:
    // only with a valid license, where the card reads the kept counter too.
    $ai_view = null;
    $campaign = null;

    if ($license_valid && (($output_information === 'bar') || ($output_information === 'campaign'))) {
        $ai_view = pg_ai_quota_view(pg_ai_quota(), time());
        $campaign = pg_ai_quota_campaign($ai_view, lang(array('info' => true)));
    }

    if ($output_information === 'campaign') {
        return $campaign;
    }

    // Output according to request
    if ($output_information === 'bar' || $output_information === 'badge') {
        if (defined('SUBSCRIPTION_KEY') && SUBSCRIPTION_KEY != '') {

            // ── Derive display state ─────────────────────────────────────────
            if ($license_valid) {
                if ($countdown <= 10) {
                    $bar_color = 'danger';
                } elseif ($countdown <= 60) {
                    $bar_color = 'warning';
                } else {
                    $bar_color = 'success';
                }
                $bar_status_text = lang('Active');
            } elseif ($status === 'success') {
                $bar_color = 'danger';
                $bar_status_text = lang('Expired');
            } else {
                $bar_color = 'secondary';
                $bar_status_text = ($error_code === 'suspended')
                    ? lang('Suspended')
                    : ((pg_license_error_notice($error_code) !== '') ? lang('Invalid') : lang('Unavailable'));
            }

            $bar_icon_cls = 'text-' . $bar_color;
            $bar_badge_cls = 'bg-' . $bar_color . ($bar_color === 'warning' ? ' fg-black' : '');

            // The avatar dot only needs the state, not the panel.
            if ($output_information === 'badge') {
                return $bar_color;
            }

            // ── Countdown / expiration block ─────────────────────────────────
            $bar_body = '';
            if ($license_valid && $expiration_dt instanceof DateTime) {
                $bar_progress = min(100, max(0, round($countdown / 365 * 100)));
                $bar_body = '
                <div class="px-5 pt-3 pb-1 text-center">
                    <span class="fw-bold lh-1 fg-' . h($bar_color) . '" style="font-size:2.25rem">' . (int) $countdown . '</span>
                    <div class="fg-secondary small">' . lang('days remaining') . '</div>
                    <div class="fg-secondary mt-1" style="font-size:.7rem;letter-spacing:.02em">' . h(pg_license_expiry_text($expiration_dt)) . '</div>
                </div>
                <div class="px-5 pt-1 pb-3">
                    <div class="progress rounded-pill overflow-hidden" style="height:3px">
                        <div class="progress-bar bg-' . h($bar_color) . '" role="progressbar"
                             style="width:' . h($bar_progress) . '%"
                             aria-valuenow="' . (int) $countdown . '" aria-valuemin="0" aria-valuemax="365"></div>
                    </div>
                </div>' . pg_ai_quota_card_html($ai_view);
            } elseif ($status === 'success' && $expiration_dt instanceof DateTime) {
                // expired — show the date it expired
                $bar_body = '
                <div class="px-5 py-3 text-center">
                    <div class="fg-danger small">' . lang('Expired') . ': ' . h(pg_license_expiry_text($expiration_dt)) . '</div>
                </div>';
            } else {
                // A technical error shows its diagnostic to managers and up.
                // A key the server answered for (no_match, suspended, seats
                // full...) has its own notice and no diagnostic.
                $bar_diag_html = '';
                if (isset($user['role']) && (int) $user['role'] <= 2 && (pg_license_error_notice($error_code) === '') && ($diag['errno'] || $diag['response'] || $diag['error'])) {
                    $diag_lines = array();
                    if ($diag['errno'])
                        $diag_lines[] = 'cURL errno: ' . (int) $diag['errno'];
                    if ($diag['error'])
                        $diag_lines[] = 'cURL error: ' . h($diag['error']);
                    if ($diag['response'])
                        $diag_lines[] = h(lang('Response')) . ': ' . h($diag['response']);
                    $bar_diag_html = '
                    <details class="pg-lic-diag px-3 pb-1">
                        <summary class="fg-secondary">' . h(lang('Diagnostic')) . '</summary>
                        <pre class="text-start fg-danger bg-2 rounded-4 p-1 mt-1 mb-0">' . implode("\n", $diag_lines) . '</pre>
                    </details>';
                }
                $bar_body = '
                <div class="px-5 pt-3 pb-1 text-center">
                    <small class="fg-secondary">' . h($output_notice_title) . '</small>
                </div>' . $bar_diag_html;
            }

            // The Kodpen API's site rights, above the state.
            $bar_body = pg_license_card_details(
                $_SESSION['software']['settings']['license']['sites_used'] ?? null,
                $_SESSION['software']['settings']['license']['sites_total'] ?? null
            ) . $bar_body;

            // ── Action buttons ───────────────────────────────────────────────
            $bar_actions_html = '';
            $bar_btn_check = '';
            $bar_btn_extend = '';

            // A link to the same screen with its query kept: a GET form
            // sends only its own fields, so a record screen
            // (view_order.php?id=…) lost its id and answered "Record not
            // found.". Only for a role that may force the re-check: for any
            // other the parameter is ignored and the button did nothing.
            if ($output_check_license_button && isset($user['role']) && ((int) $user['role'] <= 2)) {
                $bar_btn_check = '
                <a href="' . h(pg_license_check_again_url($_GET)) . '" class="pg-button pg-button-quiet w-100">
                    <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>' . lang('Check License') . '
                </a>';
            }
            if ($output_extend_license_button) {
                $btn_label = ($status === 'success') ? lang('Extend License') : lang('Buy License');
                $bar_btn_extend = '
                <a href="https://www.kodpen.com/iletisim" target="_blank"
                   class="pg-button pg-button-quiet w-100">
                    <i class="bi bi-gem" aria-hidden="true"></i>' . $btn_label . '
                </a>';
            }
            if ($bar_btn_check || $bar_btn_extend) {
                $bar_actions_html = '
                <div class="p-3 border-top d-grid gap-1">' . $bar_btn_check . $bar_btn_extend . '</div>';
            }

            // Short right hand figure on the summary row. The full date, the
            // progress bar and the action buttons stay in the collapsed panel.
            $bar_row_meta = '';
            if ($license_valid && $expiration_dt instanceof DateTime) {
                // Just the unit here. "610 kalan gun" cost the label the words
                // that say which state it is in, and the row already reads as a
                // countdown; the sentence is two lines below in the panel.
                $bar_row_meta = '<span class="pg-lic-meta">' . (int) $countdown . ' ' . lang('days') . '</span>';
            }

            // While a campaign runs the gem is a gift and the row names it; the
            // ids let the script open the card the first time (backend.src.js).
            $bar_label = '<span class="pg-lic-label">' . pg_license_card_title($_SESSION['software']['settings']['license']['type'] ?? '', $bar_status_text, $campaign !== null) . '</span>';

            if ($campaign !== null) {
                $bar_label = '<span class="pg-lic-named">' . $bar_label . pg_ai_quota_campaign_pill_html($campaign) . '</span>';
            }

            return '
            <li class="pg-lic-item no-popover pg-lic-' . h($bar_color) . '">
                <button type="button" class="pg-lic-row" data-bs-toggle="collapse"
                        data-bs-target="#pg_license_panel" aria-expanded="false"
                        aria-controls="pg_license_panel"' . (($campaign !== null) ? ' data-pg-campaigns="' . h(json_encode($campaign['ids'])) . '"' : '') . '
                        title="' . (($campaign !== null) ? h($campaign['label']) : lang('Premium features access status')) . '">
                    <i class="bi ' . (($campaign !== null) ? 'bi-gift' : 'bi-gem') . '"></i>
                    ' . $bar_label . '
                    ' . $bar_row_meta . '
                    <i class="bi bi-chevron-down pg-lic-chev"></i>
                </button>
                <div class="collapse" id="pg_license_panel">
                    <div class="pg-lic-panel">
                        ' . $bar_body . $bar_actions_html . '
                    </div>
                </div>
            </li>';
        }
        return '';
    } else if ($output_information === 'text') {
        return ($license_valid === true) ? 'licensed' : 'not_licensed';
    } else {
        // Default: block access if NOT licensed
        if ($license_valid !== true) {
            // show promotional/licensing page and exit
            print

                $output = output_header([
                    'title' => lang('Pinegrap Premium™'),
                    'extra classes' => 'setting',
                    'icon' => 'setting',
                    'favicon' => 'app',
                    'heading' => lang('Pinegrap Premium™'),
                    'cancel' => true
                ]) . '
            <main class="container mb-12" style="min-height:calc(100vh - 175px)" id="content">
                <div class="col-12 md:col-8 md:offset-2">
                    <div class="card my-12 border-4">
                        <div class="card-body mb-0 p-7">
                        <div class=" text-center"><span class="material-icons fg-white" style="font-size:5em;line-height:1em;">diamond</span></div>
                        <h6 class="fg-success text-center">Pinegrap Premium™</h6>
                        <h5>' . lang('Advantages') . ':</h5>
                        <ul>
                            <li>' . lang('Simplify your remote server operations with API support.') . '</li>
                            <li>' . lang('Enrich website functions with custom coding support.') . '</li>
                            <li>' . lang('Keep stocks under control easily with barcode transactions without requiring additional software.') . '</li>
                            <li>' . lang('Sell locally with your barcode device.') . '</li>
                            <li>' . lang('Get website design and editing support, your website design will not fall behind the times.') . '</li>
                            <li>' . lang('Get the latest updates and security patches.') . '</li>
                            <li>' . lang('Take advantage of our 24/7 customer support service.') . '</li>
                        </ul>
                        <p class="alert theme-danger ">' . lang('The page you are trying to access requires a premium license. If you already have a premium license key, report the problem to us on our contact page.') . '</p>
                        <a href="https://www.kodpen.com/iletisim" target="_blank" class="btn-link pg-link-secondary"><i class="material-icons me-3">support_agent</i>' . lang('Contact Us') . '</a>
                        </div>
                    </div>
                </div>
            </main>
            ' . output_footer();
            exit();
        }
    }
}



/**
 * Fetches the toolbar page row (page + folder_archived) with a per-request
 * static cache so toolbar.php and output_toolbar() don't both execute the
 * same query on the same request.
 */
function get_toolbar_page_row($page_id)
{
    static $cache = array();
    $key = (string) $page_id;
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    $query =
        "SELECT
            page.page_id,
            page.page_name,
            page.page_folder,
            page.page_home,
            page.page_search,
            page.page_search_keywords,
            page.page_style,
            page.mobile_style_id,
            page.page_type,
            page.comments,
            page.comments_automatic_publish,
            page.comments_administrator_email_to_email_address,
            page.seo_score,
            page.sitemap,
            page.page_timestamp,
            page.page_user,
            folder.folder_archived
        FROM page
        LEFT JOIN folder ON page.page_folder = folder.folder_id
        WHERE page.page_id = ?";
    $result = db_q($query, array((string) $page_id)) or output_error('Query failed.');
    $cache[$key] = mysqli_fetch_assoc($result);
    return $cache[$key];
}

/**
 * Whether this user may be told what a page is, and offered what to do with it.
 *
 * The two gates the toolbar dropdown applied: a plain user needs edit rights
 * somewhere at all, and on the folder that decides about this page
 * (pg_page_judged_folder()). Memoized because both
 * pg_page_facts() and pg_page_actions() ask, and the answer for a plain user
 * costs a walk of the whole folder tree.
 *
 * @param int   $page_folder
 * @param array $user
 * @return bool
 */
function pg_page_properties_visible($page_folder, $user)
{
    static $cache = array();

    if (!is_array($user) || empty($user) || !isset($user['role'])) {
        return false;
    }

    $key = $user['id'] . ':' . $page_folder;

    if (isset($cache[$key])) {
        return $cache[$key];
    }

    if (($user['role'] >= 3) && (no_acl_check($user['id']) != true)) {
        $cache[$key] = false;
    } elseif ($user['role'] == 3) {
        $cache[$key] = (check_folder_access_in_array($page_folder, get_folders_that_user_has_access_to($user['id'])) == true);
    } else {
        $cache[$key] = true;
    }

    return $cache[$key];
}

/**
 * Address an admin screen opened from the front end panel should return to.
 *
 * The panel lives on the page being looked at, so that is where every screen
 * opened from it comes back to. URL encoded, ready to sit in a query string.
 */
function pg_page_panel_send_to($send_to = null)
{
    if ($send_to === null) {
        $send_to = defined('REQUEST_URL') ? REQUEST_URL : (isset($_GET['send_to']) ? $_GET['send_to'] : '');
    }

    return urlencode($send_to);
}

/**
 * The descriptive facts about a page, as data rather than markup.
 *
 * These used to be assembled as dropdown items inside output_toolbar(). They
 * are drawn on the front end now, in the panel behind the SEO ring, where the
 * surrounding document belongs to whoever built the site: no Bootstrap, no
 * icon font, and every link has to carry its full path because the panel sits
 * on the visitor's page and not inside the toolbar's iframe.
 *
 * A fact carrying a label renders as a two column row; one without a label is
 * a sentence and spans the row. Returns an empty array when the caller may not
 * see this page's properties.
 *
 * @param int    $page_id
 * @param int    $style_id style the page is being rendered with
 * @param array  $user     row from validate_user() / initialize_user()
 * @param string $send_to  address the admin screens should return to
 * @return array list of label / text / url
 */
function pg_page_facts($page_id, $style_id, $user, $send_to = null)
{
    $facts = array();
    $row = get_toolbar_page_row($page_id);

    if (!is_array($row) || !pg_page_properties_visible(pg_page_judged_folder($page_id, $row['page_folder']), $user)) {
        return $facts;
    }

    $page_folder = $row['page_folder'];
    $send_to = pg_page_panel_send_to($send_to);
    $software = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';

    $page_id = $row['page_id'];
    $page_type = $row['page_type'];
    $access_control_type = get_access_control_type($page_folder);

    // Whether visitors have the page at all comes before who may open it.
    $draft = pg_page_is_draft($page_folder);
    $times = pg_page_schedule_times(array($page_id));
    $times = isset($times[(int) $page_id]) ? $times[(int) $page_id] : array('publish_at' => 0, 'unpublish_at' => 0);
    $facts = pg_page_schedule_facts($draft, $times['publish_at'], $times['unpublish_at'], 'pg_page_schedule_label');

    $facts[] = array('label' => lang('Access'), 'text' => get_access_control_type_name($access_control_type));

    if ($page_type != '') {
        $facts[] = array('label' => lang('Page Type'), 'text' => get_page_type_name($page_type));
    }

    // Most recent short link pointing at this page, if there is one. It opens
    // for editing rather than just being read out: the operator who looks it
    // up here is usually about to change or retire it.
    $short_link = db_item(
        "SELECT id, name
        FROM short_links
        WHERE
            (destination_type = 'page')
            AND (page_id = '" . escape($page_id) . "')
        ORDER BY last_modified_timestamp DESC
        LIMIT 1");

    // Short links are a manager-and-up area, so a plain user is not shown one.
    if (($user['role'] < 3) && is_array($short_link) && ($short_link['name'] != '')) {
        $facts[] = array(
            'label' => lang('Short Link'),
            'text'  => $short_link['name'],
            'url'   => $software . 'view_folders.php?view=short_links&edit=' . (int) $short_link['id']);
    }

    if (check_for_page_type_properties($page_type) == true) {
        $page_type_properties = get_page_type_properties($page_id, $page_type);

        // A catalog detail page carries a next page that is only walked to
        // when the visitor may order, so it is not a property of the page
        // itself unless ordering is turned on.
        //
        // NULL is "this page type has no next page at all"; an id that
        // resolves to nothing still gets a row, because a step whose
        // destination was never chosen is the case worth reporting.
        $next_page_id = NULL;

        if (
            (isset($page_type_properties['next_page_id']) == true)
            &&
            (
                ($page_type != 'catalog detail')
                || ($page_type_properties['allow_customer_to_add_product_to_order'] == 1)
            )
        ) {
            $next_page_id = $page_type_properties['next_page_id'];
        } elseif (isset($page_type_properties['add_button_next_page_id']) && ($page_type_properties['add_button_next_page_id'] != 0)) {
            $next_page_id = $page_type_properties['add_button_next_page_id'];
        }

        if ($next_page_id !== NULL) {
            $facts[] = pg_page_fact_page(lang('Next Page'), get_page_name($next_page_id), OUTPUT_PATH, $next_page_id);
        }

        if (isset($page_type_properties['skip_button_next_page_id']) && ($page_type_properties['skip_button_next_page_id'] != 0)) {
            $facts[] = pg_page_fact_page(lang('Skip Page'), get_page_name($page_type_properties['skip_button_next_page_id']), OUTPUT_PATH, $page_type_properties['skip_button_next_page_id']);
        }
    }

    if ($row['page_search'] == 1) {
        $facts[] = array('label' => lang('Searchable'), 'text' => lang('Enabled'));

        if ($row['page_search_keywords'] != '') {
            $facts[] = array('label' => lang('Keyword'), 'text' => $row['page_search_keywords']);
        }
    }

    if ($row['comments'] == '1') {
        $facts[] = array(
            'text' => ($row['comments_automatic_publish'] == '1')
                ? lang('Comments automatically published')
                : lang('Comments require approval'));

        // Only worth a row when somebody is actually waiting. The line above
        // says approval is required; this one says whether that is a job.
        $pending = (int) db_value(
            "SELECT COUNT(id) FROM comments WHERE (page_id = '" . escape($page_id) . "') AND (published = '0')");

        if ($pending > 0) {
            $facts[] = array(
                'label' => lang('Comments'),
                'text'  => lang('Pending') . ': ' . $pending,
                'url'   => $software . 'view_comments.php');
        }

        if ($row['comments_administrator_email_to_email_address'] != '') {
            $facts[] = array('label' => lang('Moderator'), 'text' => $row['comments_administrator_email_to_email_address']);
        }
    }

    // A feed is only ever served to visitors, so a page behind a login has
    // none whatever its own settings say.
    $rss = NULL;

    if ($page_type == 'form list view') {
        $number_of_rss_fields = db_value(
            "SELECT COUNT(form_fields.rss_field)
            FROM form_list_view_pages
            LEFT JOIN form_fields ON form_fields.page_id = form_list_view_pages.custom_form_page_id
            WHERE
                (form_list_view_pages.page_id = '" . escape($page_id) . "')
                AND (form_list_view_pages.collection = 'a')
                AND (rss_field != '')");

        if ($number_of_rss_fields > 0) {
            $rss = ($access_control_type == 'public');
        }
    } elseif ($page_type == 'calendar view') {
        $rss = ($access_control_type == 'public');
    }

    if ($rss !== NULL) {
        $facts[] = array(
            'label' => 'RSS',
            'text'  => $rss ? lang('Enabled') : lang('Disabled because Page is not in a Public Folder.'));
    }

    $style = db_item("SELECT style_name, style_type FROM style WHERE style_id = '" . escape($style_id) . "'");

    if (is_array($style) && ($style['style_name'] != '')) {
        $fact = array('label' => lang('Page Style'), 'text' => $style['style_name']);

        // Only a designer may open the style, so only a designer gets a link.
        if ($user['role'] <= 1) {
            $fact['url'] = $software . 'edit_' . $style['style_type'] . '_style.php?id=' . urlencode($style_id) . '&send_to=' . $send_to;
        }

        $facts[] = $fact;
    }

    // A draft is out of the sitemap for being one, which its status says.
    if (($row['sitemap'] == 1) && !$draft) {

        if (($access_control_type == 'public') && ($row['folder_archived'] == 0)) {
            $sitemap = lang('Included');
        } else {
            $message = ($access_control_type != 'public') ? lang('not in a Public Folder.') : lang('is archived');
            $sitemap = lang(array('string' => 'Excluded because Page {var:1}', 'vars' => array($message)));
        }

        $facts[] = array('label' => lang('Sitemap'), 'text' => $sitemap);
    }

    // How much this page is read, next to how well it scores: the SEO panel
    // answers "what is wrong here", and this answers "is it worth fixing".
    // Same summary table the dashboard and the Pages list read, so the three
    // cannot disagree; on an installation without the rollup there is no
    // number to give and the row is left out rather than guessed at.
    if (pg_visitor_rollup_ready()) {

        $views = (int) db_value(
            "SELECT SUM(views)
            FROM visitor_content_hourly
            WHERE
                (page_id = '" . escape($page_id) . "')
                AND (stat_date >= '" . date('Y-m-d', strtotime('-30 days')) . "')");

        if ($views > 0) {
            $facts[] = array(
                'label' => lang('Page Views'),
                'text'  => pg_format_number($views, 0) . ' · ' . lang('Last 30 days'));
        }
    }

    // Who touched it last. page_user is a user id and that user can be gone,
    // so the name is looked up rather than stored, and a missing one is said
    // out loud instead of leaving the row half written.
    if (((int) $row['page_timestamp']) > 0) {

        $editor = (string) db_value("SELECT user_username FROM user WHERE user_id = '" . escape($row['page_user']) . "'");

        $facts[] = array(
            'label' => lang('Last Modified'),
            'text'  => get_relative_time(array('timestamp' => (int) $row['page_timestamp'], 'format' => 'plain_text'))
                     . ' · ' . (($editor !== '') ? $editor : lang('Unknown')));
    }

    return $facts;
}

/**
 * A page panel fact naming another page: its name, linked to the page. The
 * name is encoded for the path, since a page name may hold "#", "?" or "%".
 * A page that is not set or no longer exists reads "[Not Set]" with no link.
 * A page in the Recycle Bin reads its own name; the address keeps the stored
 * one. Pure.
 *
 * @param string      $label
 * @param string|null $page_name get_page_name() of the page, '' when none
 * @param string      $path      site path the page names sit under
 * @param int         $page_id   the page's id
 * @return array label / text / url
 */
function pg_page_fact_page($label, $page_name, $path, $page_id)
{
    $page_name = (string) $page_name;

    if ($page_name === '') {
        return array('label' => $label, 'text' => '[' . lang('Not Set') . ']');
    }

    return array('label' => $label, 'text' => pg_row_own_name($page_name, $page_id), 'url' => $path . encode_url_path($page_name));
}

/**
 * What can be done to a page, as data rather than markup.
 *
 * The companion of pg_page_facts(): that one says what the page is, this one
 * what to do with it. All of these were icons in the toolbar, where a picture
 * had to stand in for a sentence because there was no room for one; in the
 * panel they are written out.
 *
 * Returned in groups, each with an optional heading. The first group acts on
 * the page just described above it and needs no heading of its own; the design
 * tools do, because they act on the style the page is wearing rather than on
 * the page. The mobile toggle sits with them: it decides whether the desktop
 * or the mobile style renders, which is the same question.
 *
 * Each action also names a Bootstrap Icon. The panel ignores it and writes the
 * label - that is the whole point of the panel - but the strip the toolbar can
 * be switched to (pg_page_action_bar) has room for one row and nothing else,
 * and an icon with a tooltip is what fits there. Naming it here keeps the two
 * views describing the same action the same way.
 *
 * @param int    $page_id
 * @param int    $style_id style the page is being rendered with
 * @param array  $user     row from validate_user() / initialize_user()
 * @param string $send_to  address the screen should return to
 * @return array list of label / actions, each action icon / label / url / class
 */
function pg_page_actions($page_id, $style_id, $user, $send_to = null)
{
    $groups = array();
    $row = get_toolbar_page_row($page_id);

    if (!is_array($row) || !pg_page_properties_visible(pg_page_judged_folder($page_id, $row['page_folder']), $user)) {
        return $groups;
    }

    $page_id = (int) $row['page_id'];
    $send_to = pg_page_panel_send_to($send_to);
    $software = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';

    // get_token_query_string_field() hands back an attribute-ready fragment
    // (&amp;). These urls are escaped where they are drawn, like every other
    // one here, so the separator goes in plain.
    $token = str_replace('&amp;', '&', get_token_query_string_field());

    // ---- the page itself -------------------------------------------------

    // Where the page is edited decides what the button is called. On a visual
    // design the destination is the editor, which carries the page's settings
    // in a panel of its own - calling that "page properties" would name the
    // smaller half of what it opens.
    $page = pg_page_edit_row($page_id);
    $edit_url = is_array($page) ? pg_page_edit_url($page) : ('edit_page.php?id=' . $page_id);
    $visual = is_array($page) && pg_page_is_visual_design($page);

    $actions = array(array(
        'icon'  => $visual ? 'pencil-square' : 'sliders',
        'label' => $visual ? lang('Edit Page') : lang('Edit Page Properties'),
        'url'   => $software . $edit_url . (strpos($edit_url, '?') === false ? '?' : '&') . 'send_to=' . $send_to));

    // Duplicating creates a page, which is a right of its own: edit rights on
    // a folder do not by themselves let a plain user add to it.
    if (($user['role'] < 3) || ($user['create_pages'] == TRUE)) {
        $actions[] = array(
            'icon'  => 'files',
            'label' => lang('Duplicate Page'),
            'url'   => $software . 'duplicate_page.php?id=' . $page_id . $token);
    }

    // Offered whether or not one exists already - a page is allowed more than
    // one - while the facts above show the most recent and open it for editing.
    // Both go to the File Manager's short link area rather than to the classic
    // add_short_link.php / edit_short_link.php pair, and both carry what they
    // are about so the window opens on it instead of on an empty destination.
    // Creating a short link is a manager-and-up right, so a plain user is not
    // offered it; the File Manager refuses the create for that role anyway.
    if ($user['role'] < 3) {
        $actions[] = array(
            'icon'  => 'link-45deg',
            'label' => lang(array('string' => 'Create {var:1}', 'vars' => lang('Short Link'))),
            'url'   => $software . 'view_folders.php?view=short_links&create=short_link&page_id=' . $page_id);
    }

    $groups[] = array('label' => '', 'actions' => $actions);

    // ---- the design it is wearing ----------------------------------------

    $actions = array();
    $style_type = (string) db_value("SELECT style_type FROM style WHERE style_id = '" . escape($style_id) . "'");

    // On one of the design's own pages the style designer opens on that page,
    // as the toolbar's edit button (pg_page_edit_url()) does. Without &page=
    // edit_system_style.php opens the design's first page, so Ctrl+G - which
    // clicks the button below - landed on that first page from every page.
    // Both design actions carry it, so the de-duplication below still sees
    // one screen under two names.
    $style_page = (($style_type == 'system') && $visual && ((int) $page['page_style'] === (int) $style_id))
        ? '&page=' . $page_id
        : '';

    if ($user['role'] < 2) {

        // The style designer, under the page_designer_button class the
        // Ctrl+G handlers click by that name (backend.src.js,
        // frontend.src.js). A custom style has no such button: its code is
        // edited through "Edit Page Style" below.
        if ($style_type == 'system') {

            // A page that draws a custom layout lands on the designer's
            // layout tab. The URL then differs from "Edit Page Style", which
            // opens the canvas, and both stay.
            $layout_tab = '';

            if ($style_page !== '') {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');
                $layout_tab = pg_layout_tab_param($page_id, pg_layout_custom_page_ids(array($page_id)), $user['role'], pg_hosted());
            }

            $actions[] = array(
                'icon'  => 'easel',
                'label' => lang('Open Style Designer'),
                'url'   => $software . 'edit_system_style.php?id=' . urlencode($style_id) . $style_page . $layout_tab . '&send_to=' . $send_to,
                'class' => 'page_designer_button');
        }

        $actions[] = array(
            'icon'  => 'palette',
            'label' => lang('Edit Page Style'),
            'url'   => $software . 'edit_' . $style_type . '_style.php?id=' . urlencode($style_id) . $style_page . '&send_to=' . $send_to);
    }

    // The switch that turns theme preview on. While it is on the controls
    // themselves stand at the head of the panel (pg_page_preview_tools) and
    // there is nothing here to offer.
    if (($user['role'] < 3) && (isset($_SESSION['software']['preview_theme_id']) == FALSE)) {
        $actions[] = array(
            'icon'  => 'eye',
            'label' => lang('Preview Page Styles & Themes'),
            'url'   => $software . 'preview_theme.php?mode=preview&send_to=' . $send_to . $token);
    }

    if (MOBILE == true) {

        if ($_SESSION['software']['device_type'] == 'mobile') {
            $device_type = 'desktop';
            $device_icon = 'display';
            $device_label = lang('Enable Desktop Mode');
        } else {
            $device_type = 'mobile';
            $device_icon = 'phone';
            $device_label = lang('Enable Mobile Mode');
        }

        $actions[] = array(
            'icon'  => $device_icon,
            'label' => $device_label,
            'url'   => $software . 'update_device_type.php?device_type=' . $device_type . '&send_to=' . $send_to . $token);
    }

    // On a visual design the style IS the designer, so "Open Style Designer"
    // and "Edit Page Style" are the same screen under two names. As icons in
    // the toolbar that went unnoticed; written out, a list that offers one
    // destination twice reads as two different things. First name wins.
    $seen = array();

    foreach ($actions as $index => $action) {

        if (isset($seen[$action['url']])) {
            unset($actions[$index]);
            continue;
        }

        $seen[$action['url']] = true;
    }

    if ($actions) {
        $groups[] = array('label' => lang('Design'), 'actions' => array_values($actions));
    }

    return $groups;
}

/**
 * The style and theme pick lists, while a theme preview is running.
 *
 * Drawn only in that mode, which is why it used to be a dropdown the toolbar
 * forced open (`class="show menu"`): there is no sense in a control
 * you have to find for a mode you are already in. In the panel it takes the
 * top, above the page's own description, for the same reason - while previewing
 * this is what the operator came for.
 *
 * The reading below is the toolbar's, moved: which options exist, which one is
 * marked [A]ctivated or [P]review, and which is selected all follow the same
 * rules. What changed is the surroundings - their ids are prefixed so they
 * cannot collide with the site's own markup, and "Default" is translated here
 * instead of by a class the front end has no script for.
 *
 * The selects navigate window.parent. This block is drawn both on the page,
 * where the parent of a browsing context is the context itself, and inside
 * the toolbar frame, where the site underneath is the thing a preview has to
 * reload to change anything at all.
 *
 * @return array html, css
 */
function pg_page_preview_tools($page_id, $style_id, $user, $send_to = null)
{
    $none = array('html' => '', 'css' => '');
    $row = get_toolbar_page_row($page_id);

    if (!is_array($row) || !pg_page_properties_visible(pg_page_judged_folder($page_id, $row['page_folder']), $user)) {
        return $none;
    }

    if (($user['role'] >= 3) || (isset($_SESSION['software']['preview_theme_id']) == FALSE)) {
        return $none;
    }

    $page_id = (int) $row['page_id'];
    $page_folder = $row['page_folder'];
    $send_to = pg_page_panel_send_to($send_to);
    $software = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    $token = str_replace('&amp;', '&', get_token_query_string_field());

    $device_type = $_SESSION['software']['device_type'];
    $preview_theme_id = $_SESSION['software']['preview_theme_id'];
    $activated_theme_id = db_value("SELECT id FROM files WHERE activated_" . sql_device_type($device_type) . "_theme = '1'");
    $activated_style_id_for_device_type = ($device_type == 'desktop') ? $row['page_style'] : $row['mobile_style_id'];

    // Which style the operator last picked for this page, in this theme, on
    // this device. Long key, kept as it is: preview_style.php writes it.
    $session_style_key = 'theme_' . $preview_theme_id . '_page_' . $page_id . '_' . $device_type;
    $session_style = isset($_SESSION['software']['preview_style'][$session_style_key])
        ? $_SESSION['software']['preview_style'][$session_style_key]
        : NULL;

    // Styles offered for this device. Desktop takes everything that is not a
    // mobile-only layout; mobile takes custom styles and mobile layouts.
    if ($device_type == 'desktop') {
        $sql_where = "WHERE style_layout != 'one_column_mobile'";
    } elseif (MOBILE == true) {
        $sql_where = "WHERE (style_type = 'custom') OR (style_layout = 'one_column_mobile')";
    } else {
        $sql_where = "";
    }

    $styles = db_items("SELECT style_id AS id, style_name AS name FROM style $sql_where ORDER BY style_name ASC");

    // The default style this folder resolves to, for the first option's label.
    $default_label = function () use ($page_folder, $device_type) {
        $default_style_id = get_style($page_folder, $device_type);

        // A page with no mobile style of its own falls back to its desktop one.
        if (($device_type == 'mobile') && ($default_style_id == 0)) {
            $default_style_id = get_style($page_folder, 'desktop');
        }

        if (!$default_style_id) {
            return '';
        }

        $name = db_value("SELECT style_name FROM style WHERE style_id = '" . (int) $default_style_id . "'");

        return ($name != '') ? (': ' . $name) : '';
    };

    $options = '';

    if (($preview_theme_id == $activated_theme_id) || ($preview_theme_id == '')) {

        // Previewing the theme the site already runs, so the first option is
        // the style that is really in force and the marks read [A]ctivated.
        $first = (!$activated_style_id_for_device_type ? '[A] ' : '') . lang('Default') . $default_label();
        $options .= '<option value="">' . h($first) . '</option>';
        $marked_style_id = $activated_style_id_for_device_type;
        $mark = '[A] ';

    } else {

        // Previewing a different theme: the first option is what the page
        // wears outside the preview, and the marks read [P]review.
        if ($activated_style_id_for_device_type) {
            $first = '[A] ' . db_value("SELECT style_name FROM style WHERE style_id = '" . (int) $activated_style_id_for_device_type . "'");
        } else {
            $first = '[A] ' . lang('Default') . $default_label();
        }

        $options .= '<option value="">' . h($first) . '</option>';

        $marked_style_id = $preview_theme_id
            ? db_value(
                "SELECT style_id
                FROM preview_styles
                WHERE
                    (page_id = '" . escape($page_id) . "')
                    AND (theme_id = '" . escape($preview_theme_id) . "')
                    AND (device_type = '" . escape($device_type) . "')")
            : '';
        $mark = '[P] ';
    }

    foreach ($styles as $style) {

        // What the operator last picked wins; with nothing picked, the marked
        // style is the one already in force.
        $selected = ($session_style !== NULL)
            ? ($style['id'] == $session_style)
            : ($style['id'] == $marked_style_id);

        $options .=
            '<option value="' . (int) $style['id'] . '"' . ($selected ? ' selected="selected"' : '') . '>'
            . (($style['id'] == $marked_style_id) ? $mark : '') . h($style['name']) . '</option>';
    }

    $style_url = $software . 'preview_style.php?mode=preview&page_id=' . $page_id . '&send_to=' . $send_to . $token . '&style_id=';

    $set_title = (($preview_theme_id == $activated_theme_id) || ($preview_theme_id == ''))
        ? lang('Set Activated Page Style')
        : lang('Set Preview Page Style');

    // ---- themes ----------------------------------------------------------

    $themes = db_items(
        "SELECT id, name, activated_" . sql_device_type($device_type) . "_theme AS activated
        FROM files
        WHERE (type = 'css') AND (design = '1') AND (theme = '1')
        ORDER BY name ASC");

    $theme_options = '<option value="">-' . h(lang('None')) . '-</option>';

    foreach ($themes as $theme) {
        $theme_options .=
            '<option value="' . (int) $theme['id'] . '"' . (($theme['id'] == $preview_theme_id) ? ' selected="selected"' : '') . '>'
            . (($theme['activated'] == 1) ? '[A] ' : '') . h($theme['name']) . '</option>';
    }

    $theme_url = $software . 'preview_theme.php?mode=preview&send_to=' . $send_to . $token . '&id=';

    // Only a designer edits a theme, and only a real one - the "none" theme
    // has no file behind it. Every theme, a system theme too, opens its
    // stylesheet in the CSS editor.
    $edit_theme = '';

    if ($preview_theme_id && ($user['role'] < 2)) {

        $edit_theme_url = $software . 'edit_theme_css.php?id=' . urlencode($preview_theme_id) . '&send_to=' . $send_to;

        $edit_theme = '<a class="pg_pi_btn pg_pi_btn_narrow" target="_parent" href="' . h($edit_theme_url) . '" title="' . h(lang('Edit Theme')) . '">&#9998;</a>';
    }

    $html =
        '<div class="pg_seo_tb_head">' . h(lang('Preview Page Styles & Themes')) . '</div>
        <div class="pg_pi_pick">
            <select class="pg_pi_select" id="pg_preview_style_id" aria-label="' . h(lang('Style')) . '"
                onchange="parent.location.href=' . h(json_encode($style_url, JSON_UNESCAPED_SLASHES)) . '+encodeURIComponent(this.value);">' . $options . '</select>
            <a class="pg_pi_btn pg_pi_btn_narrow" target="_parent" href="' . h($software . 'preview_style.php?mode=set&page_id=' . $page_id . '&send_to=' . $send_to . $token) . '"
                title="' . h($set_title) . '">&#10003;</a>
        </div>
        <div class="pg_pi_pick">
            <select class="pg_pi_select" id="pg_preview_theme_id" aria-label="' . h(lang('Theme')) . '"
                onchange="parent.location.href=' . h(json_encode($theme_url, JSON_UNESCAPED_SLASHES)) . '+encodeURIComponent(this.value);">' . $theme_options . '</select>
            ' . $edit_theme . '
        </div>
        <div class="pg_pi_actions">
            <a class="pg_pi_btn" target="_parent" href="' . h($software . 'preview_theme.php?mode=cancel&send_to=' . $send_to . $token) . '">'
                . h(lang('Close Preview')) . '</a>
        </div>';

    // A <select> is the element a site theme is most certain to have dressed
    // up - height, uppercase, letter spacing, its own arrow. The panel id puts
    // these rules above nearly all of that, and every property a theme
    // commonly sets is named rather than left to inherit: an unset one is the
    // theme's, and the first draft came out as two 60px tall boxes of
    // SHOUTING CAPITALS.
    $css = '
            .pg_pi_pick{ display: flex; align-items: stretch; gap: 6px; margin-top: 6px; }
            #software_seo_panel .pg_pi_select{
                flex: 1 1 auto;
                min-width: 0;
                width: auto;
                height: auto;
                min-height: 0;
                max-width: none;
                margin: 0;
                border: 1px solid var(--pg-sp-border);
                border-radius: 3px;
                background: var(--pg-sp-bg);
                color: var(--pg-sp-fg);
                padding: 4px 6px;
                font: inherit;
                font-size: 11px;
                line-height: 1.35;
                text-transform: none;
                letter-spacing: normal;
                box-shadow: none;
            }
            #software_seo_panel .pg_pi_btn_narrow{ flex: 0 0 auto; padding: 5px 9px; font-size: 13px; }
    ';

    return array('html' => $html, 'css' => $css);
}

/**
 * Page name, page facts and page actions, rendered for the panel on the front end.
 *
 * Self-contained on purpose, the same way pg_seo_page_toolbar() is: its own
 * class names, its own colours, inline SVG instead of an icon font. The markup
 * around it was written by whoever built the site and nothing about it can be
 * assumed.
 *
 * Returns the block and the rules it needs, so the caller can drop the CSS
 * into the <style> the toolbar already emits.
 *
 * @return array html, css
 */
function pg_page_info_block($page_id, $style_id, $user, $send_to = null)
{
    $row = get_toolbar_page_row($page_id);

    if (!is_array($row)) {
        return array('html' => '', 'css' => '');
    }

    $facts = pg_page_facts($page_id, $style_id, $user, $send_to);
    $groups = pg_page_actions($page_id, $style_id, $user, $send_to);
    $preview = pg_page_preview_tools($page_id, $style_id, $user, $send_to);

    // A house for the home page and a window for every other one, matching the
    // icons the toolbar puts next to the same name.
    if ($row['page_home'] == 'yes') {
        $icon = '<svg width="13" height="13" viewBox="0 0 16 16" fill="#198754" aria-hidden="true">
                    <path d="M8.354 1.146a.5.5 0 0 0-.708 0l-6 6A.5.5 0 0 0 1.5 7.5v7a.5.5 0 0 0 .5.5h4.5a.5.5 0 0 0 .5-.5v-4h2v4a.5.5 0 0 0 .5.5H14a.5.5 0 0 0 .5-.5v-7a.5.5 0 0 0-.146-.354L13 5.793V2.5a.5.5 0 0 0-.5-.5h-1a.5.5 0 0 0-.5.5v1.293z"/>
                </svg>';
        $icon_title = lang('Homepage');
    } else {
        $icon = '<svg width="13" height="13" viewBox="0 0 16 16" fill="#1976d2" aria-hidden="true">
                    <path d="M2.5 4a.5.5 0 1 0 0-1 .5.5 0 0 0 0 1M4 3.5a.5.5 0 1 1-1 0 .5.5 0 0 1 1 0m1 .5a.5.5 0 1 0 0-1 .5.5 0 0 0 0 1"/>
                    <path d="M2 2a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2zm12 1a1 1 0 0 1 1 1v1H1V4a1 1 0 0 1 1-1zM1 12V6h14v6a1 1 0 0 1-1 1H2a1 1 0 0 1-1-1"/>
                </svg>';
        $icon_title = lang('Page');
    }

    // Archived was a suffix on the toolbar heading. It is the one entry here
    // that changes what the page does rather than describing it, so it stays
    // beside the name instead of dropping into the list below.
    $archived = ($row['folder_archived'] == '1')
        ? '<span class="pg_pi_tag">' . h(lang('ARCHIVED')) . '</span>'
        : '';

    $html =
        '<div class="pg_pi_name" title="' . h($icon_title) . '">'
            . $icon
            . '<span class="pg_pi_nametext">' . h(pg_row_shown_name($row['page_name'], $page_id, $row['page_folder'], pg_recycle_bin_folder_id())) . '</span>'
            . $archived .
        '</div>'
        . $preview['html'];

    if ($facts) {
        $html .= '<div class="pg_seo_tb_head">' . h(lang('Page Information')) . '</div>';

        foreach ($facts as $fact) {
            $text = isset($fact['text']) ? $fact['text'] : '';

            $value = (isset($fact['url']) && ($fact['url'] !== ''))
                ? '<a target="_parent" href="' . h($fact['url']) . '">' . h($text) . '</a>'
                : h($text);

            $label = (isset($fact['label']) && ($fact['label'] !== ''))
                ? '<span class="pg_pi_label">' . h($fact['label']) . '</span>'
                : '';

            $html .=
                '<div class="pg_pi_row">'
                    . $label
                    . '<span class="pg_pi_value">' . $value . '</span>' .
                '</div>';
        }
    }

    // Written out rather than drawn: these were icons in the toolbar because
    // a picture was all that fit there, and an icon is a word nobody taught
    // the operator. They sit under the facts, beside what they act on, not in
    // the row of SEO buttons at the foot of the panel.
    //
    // target="_parent" on every address this block writes, here and in the
    // facts above. The panel is drawn twice: on the page, where the parent of
    // the browsing context is the context itself and the attribute means
    // nothing, and inside the toolbar frame, where without it a whole admin
    // screen loads into a fifty-pixel strip - carrying its own toolbar in.
    // The header and the menu drawer have always answered this the same way.
    foreach ($groups as $group) {

        if ($group['label'] !== '') {
            $html .= '<div class="pg_seo_tb_head">' . h($group['label']) . '</div>';
        }

        $html .= '<div class="pg_pi_actions">';

        foreach ($group['actions'] as $action) {
            $class = 'pg_pi_btn' . (isset($action['class']) ? ' ' . $action['class'] : '');
            $html .= '<a class="' . h($class) . '" target="_parent" href="' . h($action['url']) . '">' . h($action['label']) . '</a>';
        }

        $html .= '</div>';
    }

    $css = '
            .pg_pi_name{
                display: flex;
                align-items: center;
                gap: 6px;
                padding: 2px 0 4px;
                font-size: 13px;
                font-weight: 600;
                color: var(--pg-sp-fg);
            }
            .pg_pi_name svg{ flex: 0 0 auto; }
            .pg_pi_nametext{ min-width: 0; overflow-wrap: anywhere; }
            .pg_pi_tag{
                flex: 0 0 auto;
                background: var(--pg-sp-faint);
                color: var(--pg-sp-bg);
                border-radius: 2px;
                padding: 1px 4px;
                font-size: 9px;
                font-weight: 700;
                letter-spacing: .04em;
            }
            .pg_pi_row{ display: flex; align-items: flex-start; gap: 6px; padding: 3px 0; border-bottom: 1px solid var(--pg-sp-line-soft); }
            .pg_pi_label{ flex: 0 0 96px; color: var(--pg-sp-muted); }
            .pg_pi_value{ flex: 1 1 auto; min-width: 0; overflow-wrap: anywhere; }
            .pg_pi_actions{ display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
            /* Deliberately the same shape as the SEO buttons at the foot of
               the panel (pg_seo_tb_btn, seo.php): one panel, one kind of
               button. Its own class because the panel binds a fetch handler
               to that one. */
            #software_seo_panel .pg_pi_btn{
                flex: 1 1 auto;
                display: flex;
                align-items: center;
                justify-content: center;
                border: 1px solid var(--pg-sp-border);
                background: var(--pg-sp-bg);
                color: var(--pg-sp-fg);
                border-radius: 3px;
                padding: 5px 8px;
                font: inherit;
                font-size: 11px;
                line-height: 1.35;
                text-align: center;
                text-transform: none;
                letter-spacing: normal;
                text-decoration: none;
                cursor: pointer;
            }
            #software_seo_panel .pg_pi_btn:hover{ background: var(--pg-sp-hover); color: var(--pg-sp-fg); text-decoration: none; }
            /* The one element a site theme is certain to have an opinion
               about, so the link rules carry the panel id to outrank it. */
            #software_seo_panel .pg_pi_row a{ color: var(--pg-sp-link); text-decoration: none; }
            #software_seo_panel .pg_pi_row a:hover{ text-decoration: underline; }
    ' . $preview['css'];

    return array('html' => $html, 'css' => $css);
}

/**
 * The same page actions as one row of icons, for the toolbar's compact view.
 *
 * The panel writes every action out because an icon is a word nobody taught
 * the operator. That is right the first week and wrong the hundredth: once the
 * hand knows where each one is, a column three hundred pixels wide is spent on
 * something already known by heart. So the toolbar offers both and remembers
 * which was picked - the panel for reading, this for reaching.
 *
 * Only the actions. The facts, the SEO checklist and the score breakdown have
 * no short form and stay in the panel; the score itself rides on the button
 * that switches back to it, which is the one thing here that has to keep
 * saying something rather than doing something.
 *
 * Empty while a theme preview is running: those controls are two pick lists,
 * not buttons, and they are the reason the operator opened this at all. The
 * toolbar falls back to the panel for the length of the preview.
 *
 * @param int    $page_id
 * @param int    $style_id style the page is being rendered with
 * @param array  $user     row from validate_user() / initialize_user()
 * @param string $send_to  address the screens should return to
 * @param array  $score    value (int or null), hex and band, from pg_seo_page_toolbar()
 * @return array html, css
 */
function pg_page_action_bar($page_id, $style_id, $user, $send_to = null, $score = null)
{
    $none = array('html' => '', 'css' => '');
    $groups = pg_page_actions($page_id, $style_id, $user, $send_to);

    if (!$groups) {
        return $none;
    }

    $preview = pg_page_preview_tools($page_id, $style_id, $user, $send_to);

    if ($preview['html'] !== '') {
        return $none;
    }

    $buttons = '';
    $first = true;

    foreach ($groups as $group) {

        // The group headings are what the panel uses to say these act on the
        // style rather than on the page. Here there is no room for a word, so
        // the same break is drawn as a rule between the clusters.
        if (!$first) {
            $buttons .= '<span class="pg-pbar-sep" aria-hidden="true"></span>';
        }

        $first = false;

        foreach ($group['actions'] as $action) {

            $icon = isset($action['icon']) ? $action['icon'] : 'dot';
            // no-popover: the panel screens turn every [title] into a
            // Bootstrap popover, which on a 30px icon button is a card where
            // a tooltip was meant. The name still has to be there for the
            // browser's own tip and for anyone not looking at the screen.
            $class = 'pg-pbar-btn no-popover' . (isset($action['class']) ? ' ' . $action['class'] : '');

            // The label is the accessible name as well as the tooltip: an icon
            // with neither is a button that cannot be described to anyone who
            // is not looking at it.
            $buttons .=
                '<a class="' . h($class) . '" target="_parent" href="' . h($action['url']) . '"
                    title="' . h($action['label']) . '" aria-label="' . h($action['label']) . '">
                    <i class="bi bi-' . h($icon) . '" aria-hidden="true"></i>
                </a>';
        }
    }

    $value = (is_array($score) && isset($score['value'])) ? $score['value'] : NULL;

    // The band names the figure's text shade below; the score's hex is a
    // fill and too light for text on the light bar.
    $band = (is_array($score) && !empty($score['band'])) ? $score['band'] : 'none';

    $score_title = lang('SEO Score') . (($value === NULL) ? '' : ': ' . (int) $value . '/100');

    $buttons .=
        '<span class="pg-pbar-sep" aria-hidden="true"></span>
        <button type="button" class="pg-pbar-btn pg-pbar-score no-popover" data-pg-page-view="panel"
            title="' . h($score_title . ' — ' . lang('Page Panel')) . '" aria-label="' . h(lang('Page Panel')) . '">
            <span class="pg-pbar-band-' . h($band) . '">' . (($value === NULL) ? '&#8211;' : (int) $value) . '</span>
            <i class="bi bi-chevron-down" aria-hidden="true"></i>
        </button>';

    $html = '<div id="pg_page_bar"><div class="pg-pbar-box">' . $buttons . '</div></div>';

    // The panel's --pg-* tokens rather than the page panel's --pg-sp-* set.
    // The page panel carries that set because it is also drawn over the
    // visitor's page, where there is no panel stylesheet; this strip is only
    // ever drawn in the toolbar, under backend.css, and those are the tokens
    // the bar above it is painted with - so the two read as one surface
    // without a second mapping in between.
    $css = '
            #pg_page_bar{
                position: fixed;
                top: var(--pg-navbar-h, 50px);
                right: 12px;
                margin-top: -1px;
                z-index: 0;
                display: flex;
                justify-content: flex-end;
                max-width: calc(100vw - 24px);
                font-family: system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;
            }
            .pg-pbar-box{
                display: flex;
                align-items: center;
                gap: 2px;
                padding: 3px 5px;
                background: rgb(var(--pg-navbar-bg-rgb));
                border: 1px solid var(--pg-border-color);
                border-top: 0;
                border-bottom-left-radius: 6px;
                border-bottom-right-radius: 6px;
                overflow-x: auto;
            }
            #pg_page_bar .pg-pbar-btn{
                flex: 0 0 auto;
                display: flex;
                align-items: center;
                justify-content: center;
                width: 30px;
                height: 28px;
                border: 0;
                border-radius: 4px;
                background: transparent;
                color: var(--pg-fg-body);
                padding: 0;
                font: inherit;
                font-size: 15px;
                line-height: 1;
                text-decoration: none;
                cursor: pointer;
            }
            #pg_page_bar .pg-pbar-btn:hover,
            #pg_page_bar .pg-pbar-btn:focus-visible{
                background: var(--pg-bg-1);
                color: var(--pg-fg-body);
                text-decoration: none;
            }
            #pg_page_bar .pg-pbar-btn i{ line-height: 1; }
            #pg_page_bar .pg-pbar-score{ width: auto; min-width: 30px; gap: 2px; padding: 0 5px 0 6px; font-size: 12px; font-weight: 700; }
            #pg_page_bar .pg-pbar-score i{ font-size: 10px; color: var(--pg-fg-2); }
            #pg_page_bar .pg-pbar-band-success{ color: var(--pg-success-fg-emphasis); }
            #pg_page_bar .pg-pbar-band-warning{ color: var(--pg-warning-fg-emphasis); }
            #pg_page_bar .pg-pbar-band-orange{ color: color-mix(in srgb, #fd7e14 55%, var(--pg-fg-emphasis)); }
            #pg_page_bar .pg-pbar-band-danger{ color: var(--pg-danger-fg-emphasis); }
            #pg_page_bar .pg-pbar-band-none{ color: var(--pg-fg-2); }
            .pg-pbar-sep{
                flex: 0 0 auto;
                width: 1px;
                align-self: stretch;
                margin: 2px 3px;
                background: var(--pg-border-color-translucent);
            }
    ';

    return array('html' => $html, 'css' => $css);
}

/**
 * The toolbar's own controls: one, and it opens the page panel.
 *
 * Everything this used to draw stands in that panel now, written out instead
 * of drawn as icons: what the page is (pg_page_facts), what can be done to it
 * and to the style it wears (pg_page_actions), and the style and theme pick
 * lists while a preview runs (pg_page_preview_tools).
 *
 * The panel is on the page, behind the SEO ring - but the ring is covered
 * while the bar is open, and a hand that has spent years reaching for this bar
 * keeps arriving here and finding nothing. So the same panel is drawn inside
 * the bar as well (toolbar.php), down its right-hand side, with no switch: the
 * bar is only on screen when somebody asked for it, and that is what they came
 * for.
 *
 * The bar itself keeps what belongs to the session rather than to this page:
 * the logo, the page name, search, notifications, the account menu. The
 * function stays because pg_page_shell() asks every screen for its navbar
 * controls and this one's answer is "none".
 */
function output_toolbar($toolbar)
{
    return '';
}

/**
 * SQL expression that folds every name for the home page into one group.
 *
 * The home page is not a fixed page. Any page can carry page_home = 'yes',
 * more than one can carry it at a time, and get_page.php picks between them
 * with ORDER BY RAND() — so the site root can serve a different page on each
 * request, by design.
 *
 * Older installs recorded the home page under the root's aliases ('/',
 * 'index.php', a legacy 'example.com/') beside its own name, so reports
 * showed the same page twice, splitting its traffic and pushing it down the
 * ranking. get_page.php now records the home page's own name for the root.
 *
 * An empty landing_page_name is no home alias: the visitors row is opened
 * before the address is resolved and named only once a page is drawn, so ''
 * is a visit that ended on "Page cannot be found.", a redirect or a page the
 * visitor may not open. It groups as NULL, apart from the home page.
 *
 * Read from the database on every call rather than cached in config, because
 * the operator can change which page is home at any time and a stale answer
 * would merge the wrong rows — a subtler wrong than not merging at all.
 *
 * Returns an expression to GROUP BY, mapping every home alias to '' and an
 * empty name to NULL.
 */
function pg_home_page_group_expression($column = 'landing_page_name')
{
    static $expression = null;

    if ($expression !== null) {
        return str_replace('landing_page_name', $column, $expression);
    }

    $names = array();
    $result = @mysqli_query(db::$con, "SELECT page_name FROM page WHERE page_home = 'yes'");

    if ($result) {
        while ($row = @mysqli_fetch_assoc($result)) {
            if (trim($row['page_name']) !== '') {
                $names[] = "'" . escape(trim($row['page_name'])) . "'";
            }
        }
    }

    // Always-present aliases for the root, whatever the home page happens to
    // be. 'example.com/' is a legacy value some installs recorded.
    $aliases = array("'/'", "'index.php'", "'example.com/'");
    $all = array_merge($aliases, $names);

    $expression = "CASE WHEN landing_page_name = '' THEN NULL WHEN landing_page_name IN (" . implode(', ', $all) . ") THEN '' ELSE landing_page_name END";

    return str_replace('landing_page_name', $column, $expression);
}

/**
 * The visual designer's own sources, in the order they run: the core
 * (assets/js/style_designer.src.js), then every block family file
 * (assets/js/style_designer_blocks_<family>.js) sorted by name. A family file
 * registers its palette group, blocks, builders and block rules with
 * StyleDesigner.registerBlockFamily(), so adding one edits neither the core
 * nor this list. The readers of the core's _sdT() keys and block rules
 * (pg_designer_i18n_keys(), _pg_designer_block_css_source(),
 * tools/check_lang.php) read the same list.
 *
 * @return array paths under the software directory
 */
function pg_designer_js_sources()
{
    $families = glob(PG_FUNCTIONS_DIR . '/assets/js/style_designer_blocks_*.js');
    $out = array();
    foreach (is_array($families) ? $families : array() as $path) {
        $name = basename($path);
        if (preg_match('/^style_designer_blocks_[a-z0-9_]+\.js$/', $name)) {
            $out[] = 'assets/js/' . $name;
        }
    }
    sort($out, SORT_STRING);
    return array_merge(array('assets/js/style_designer.src.js'), $out);
}

/**
 * The conditions a designer part may be handed on (its file's 'when'), a
 * closed list. 'always' is every editor and 'off' none; the designer screen
 * works out the others for the operator (pg_designer_parts_for()):
 * 'designer' full designer access, 'ai' the assistant on, 'comments' the
 * prototype comments for designers, 'phone' the phone preview, 'publishcheck'
 * the Publish sheet, 'clicks' the Clicks layer.
 *
 * @return array condition names
 */
function pg_designer_part_conditions()
{
    return array('always', 'designer', 'ai', 'comments', 'phone', 'publishcheck', 'clicks', 'off');
}

/**
 * The designer's parts as their files under includes/designer_parts/ describe
 * them, sorted by name and read once per request. A part is added by adding
 * its file (<name>.php, returning array('sources' => array(...), 'when' =>
 * '<condition>')): no list is edited. Its sources, in load order, build the
 * bundle assets/js/style_designer_<name>.min.js (pg_js_bundles()). A part
 * may also name 'styles', stylesheets under assets/css/ in order: they build
 * assets/css/style_designer_<name>.min.css (pg_css_bundles()), loaded with
 * the part before its scripts run.
 *
 * @return array part name => array('sources' => array, 'styles' => array, 'when' => string)
 */
function pg_designer_part_files()
{
    static $parts = null;

    if ($parts !== null) {
        return $parts;
    }

    $parts = array();
    $files = glob(PG_FUNCTIONS_DIR . '/includes/designer_parts/*.php');

    foreach (is_array($files) ? $files : array() as $path) {
        $name = basename($path, '.php');

        if (!preg_match('/^[a-z0-9]+$/', $name)) {
            continue;
        }

        $part = _pg_designer_part_read($path);
        $parts[$name] = array(
            'sources' => (is_array($part) && isset($part['sources']) && is_array($part['sources'])) ? array_values($part['sources']) : array(),
            'styles'  => (is_array($part) && isset($part['styles']) && is_array($part['styles'])) ? array_values($part['styles']) : array(),
            'when'    => (is_array($part) && isset($part['when'])) ? (string) $part['when'] : '',
        );
    }

    ksort($parts, SORT_STRING);
    return $parts;
}

/**
 * Includes one part file in a scope of its own and answers what it returns.
 *
 * @param string $path the part file
 * @return mixed
 */
function _pg_designer_part_read($path)
{
    return include $path;
}

/**
 * The visual designer's parts not needed to open a page, by name: each is a
 * bundle of pg_js_bundles() kept out of style_designer.min.js. The designer
 * screen hands the addresses of the parts the operator may use to the editor
 * (sdDesign.parts, pg_designer_parts_for(), pg_designer_part_urls()); the
 * editor runs a part's files the first time something asks for it
 * (_sdPartLoad()).
 *
 * @return array part name => bundle under the software directory
 */
function pg_designer_parts()
{
    $out = array();

    foreach (pg_designer_part_files() as $name => $part) {
        $out[$name] = 'assets/js/style_designer_' . $name . '.min.js';
    }

    return $out;
}

/**
 * The parts to hand to the editor: every part whose condition holds.
 * 'always' always holds and 'off' never does, whatever $conditions says; a
 * condition outside pg_designer_part_conditions() never holds.
 *
 * @param array $conditions condition name => whether it holds
 * @return array part names, sorted
 */
function pg_designer_parts_for($conditions)
{
    $known = array_flip(pg_designer_part_conditions());
    $out = array();

    foreach (pg_designer_part_files() as $name => $part) {
        $when = $part['when'];

        if (!isset($known[$when]) || ($when === 'off')) {
            continue;
        }

        if (($when === 'always') || !empty($conditions[$when])) {
            $out[] = $name;
        }
    }

    return $out;
}

/**
 * Every source of the visual designer: the bundled ones
 * (pg_designer_js_sources(), then the scripts its bundle starts with), then
 * the sources of its parts
 * (pg_designer_parts()). The readers of the editor's _sdT() keys read this
 * list, so a key only a part uses still reaches the editor's map.
 *
 * @return array paths under the software directory
 */
function pg_designer_js_all_sources()
{
    $out = pg_designer_js_sources();
    $bundles = pg_js_bundles();

    foreach (array_merge(array('assets/js/style_designer.min.js'), pg_designer_parts()) as $bundle) {
        foreach (isset($bundles[$bundle]) ? $bundles[$bundle] : array() as $source) {
            if (!in_array($source, $out, true)) {
                $out[] = $source;
            }
        }
    }

    return $out;
}

/**
 * The file addresses of the designer parts named, in load order, for
 * sdDesign.parts: a part's stylesheet first (pg_css_bundle_urls() of
 * assets/css/style_designer_<name>.min.css, when its file names 'styles'),
 * then its scripts. _sdPartLoad() adds a .css address as a <link>. An
 * unknown name is left out.
 *
 * @param array $names part names of pg_designer_parts()
 * @return array part name => list of addresses
 */
function pg_designer_part_urls($names)
{
    $parts = pg_designer_parts();
    $files = pg_designer_part_files();
    $out = array();

    foreach ($names as $name) {
        if (isset($parts[$name])) {
            $styles = isset($files[$name]) && $files[$name]['styles'] ? pg_css_bundle_urls('assets/css/style_designer_' . $name . '.min.css') : array();
            $out[$name] = array_merge($styles, pg_js_bundle_urls($parts[$name]));
        }
    }

    return $out;
}

/**
 * The files a page loads for one of pg_js_bundles(): the .min.js when the
 * site runs minified (ENVIRONMENT_SUFFIX 'min', the default), the sources one
 * by one when it runs in development. The sources are also the answer when
 * the .min.js is missing, so an update that left it out still serves a
 * working screen.
 *
 * @param string $bundle a key of pg_js_bundles()
 * @return array paths under the software directory, in load order
 */
function pg_js_bundle_files($bundle)
{
    $bundles = pg_js_bundles();

    if (!isset($bundles[$bundle])) {
        return array();
    }

    $minified = !defined('ENVIRONMENT_SUFFIX') || (ENVIRONMENT_SUFFIX === 'min');

    if ($minified && is_file(PG_FUNCTIONS_DIR . '/' . $bundle)) {
        return array($bundle);
    }

    return $bundles[$bundle];
}

/**
 * The addresses of pg_js_bundle_files(), each versioned by its own
 * modification time so a rebuilt file reaches every browser and CDN.
 *
 * @param string $bundle a key of pg_js_bundles()
 * @return array URLs, in load order
 */
function pg_js_bundle_urls($bundle)
{
    $urls = array();

    foreach (pg_js_bundle_files($bundle) as $file) {
        $urls[] = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $file . '?v=' . (int) @filemtime(PG_FUNCTIONS_DIR . '/' . $file);
    }

    return $urls;
}

/**
 * <script> tags for one of pg_js_bundles().
 *
 * @param string $bundle a key of pg_js_bundles()
 * @param bool   $defer  run after the document is parsed, in order
 * @return string
 */
function pg_js_bundle_tags($bundle, $defer = true)
{
    $tags = '';

    foreach (pg_js_bundle_urls($bundle) as $url) {
        $tags .= '
<script src="' . h($url) . '"' . ($defer ? ' defer' : '') . '></script>';
    }

    return $tags;
}

/**
 * pg_js_bundle_tags() for a bundle two parts of one page may ask for (the
 * Assistant column and the Workspace screen's button ask for pg_assistant):
 * the first call prints it, a later one prints nothing, so the page carries
 * one copy.
 *
 * @param string $bundle a key of pg_js_bundles()
 * @param bool   $defer  run after the document is parsed, in order
 * @return string
 */
function pg_js_bundle_tags_once($bundle, $defer = true)
{
    static $printed = array();

    if (isset($printed[$bundle])) {
        return '';
    }

    $printed[$bundle] = true;

    return pg_js_bundle_tags($bundle, $defer);
}

/**
 * One stamp for a list of script addresses: the ?v= number of each, in load
 * order, joined by a dot. An update that rewrites any of the files changes it.
 *
 * @param array $urls addresses as pg_js_bundle_urls() returns them
 * @return string '' when no address carries a number stamp
 */
function pg_js_urls_stamp($urls)
{
    $stamps = array();

    foreach (is_array($urls) ? $urls : array() as $url) {
        if (preg_match('/[?&]v=([0-9]+)(?:[&#]|$)/', (string) $url, $match)) {
            $stamps[] = $match[1];
        }
    }

    return implode('.', $stamps);
}

/**
 * The stamp of one of pg_js_bundles() as a page drawn now loads it.
 *
 * @param string $bundle a key of pg_js_bundles()
 * @return string
 */
function pg_js_bundle_stamp($bundle)
{
    return pg_js_urls_stamp(pg_js_bundle_urls($bundle));
}

/**
 * Whether a page drawn with one script stamp runs older script than the
 * server serves now. A page that sent no stamp (drawn before pages carried
 * one) is not called stale: nothing is known about it.
 *
 * @param mixed  $page the stamp the page was drawn with
 * @param string $now  pg_js_bundle_stamp() of the same bundle
 * @return bool
 */
function pg_js_stamp_stale($page, $now)
{
    $page = is_string($page) ? trim($page) : '';
    $now = is_string($now) ? trim($now) : '';

    return ($page !== '') && ($now !== '') && ($page !== $now);
}

/**
 * X-Content-Type-Options: nosniff, once. The firewall's copy leaves the header
 * to the web server where its rules add it already (waf_send_nosniff());
 * before waf.php is loaded, PHP sends it.
 */
function pg_send_nosniff()
{
    if (function_exists('waf_send_nosniff')) {
        waf_send_nosniff();
    } elseif (!headers_sent()) {
        header('X-Content-Type-Options: nosniff');
    }
}
