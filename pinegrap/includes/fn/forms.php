<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: Control panel form helpers: select_*() builders, option lists, field preparation, reference codes, and the frontend screen loaders.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}
// Gets the activated style for a particular folder and device type.
// This is used in order to figure out the style for a page, when a page does not
// have a style set for it.  This function uses recursion to continue to look up
// into the tree into parent folders if a child folder does not have a style set.
function get_style($folder_id, $device_type = 'desktop')
{
    switch ($device_type) {
        case 'desktop':
            $query = "SELECT

                    folder_parent,

                    folder_style,

                    folder_level

                FROM folder

                WHERE folder_id = ?";
            $result = db_q($query, array((string) $folder_id)) or output_error(lang('Query failed'));
            $row = mysqli_fetch_assoc($result);
            // A missing folder (deleted, or a bad id) ends the search: on
            // PHP 8 '' == 0 is false, so a blank level would recurse forever.
            if (!$row) {
                return 0;
            }
            $folder_parent = $row['folder_parent'];
            $folder_style = $row['folder_style'];
            $folder_level = $row['folder_level'];
            // if there is a style for this folder, then return it
            if ($folder_style) {
                return $folder_style;
                // else if this is the root folder, then there is no where else to look, so return 0
            } else if ((int) $folder_level === 0) {
                return 0;
                // else use recursion to check for a style in the parent folder
            } else {
                return get_style($folder_parent, $device_type);
            }
            break;
        case 'mobile':
            $query = "SELECT

                    folder_parent,

                    mobile_style_id,

                    folder_level

                FROM folder

                WHERE folder_id = ?";
            $result = db_q($query, array((string) $folder_id)) or output_error(lang('Query failed'));
            $row = mysqli_fetch_assoc($result);
            // A missing folder ends the search (see the desktop branch).
            if (!$row) {
                return 0;
            }
            $folder_parent = $row['folder_parent'];
            $mobile_style_id = $row['mobile_style_id'];
            $folder_level = $row['folder_level'];
            // if there is a mobile style for this folder, then return it
            if ($mobile_style_id != 0) {
                return $mobile_style_id;
                // else if this is the root folder, then there is no where else to look, so return 0
            } else if ((int) $folder_level === 0) {
                return 0;
                // else use recursion to check for a style in the parent folder
            } else {
                return get_style($folder_parent, $device_type);
            }
            break;
    }
}
// Get the style that should be shown for a particular page.  If the visitor is
// a designer and is previewing styles, then this function will return the style
// that is currently being previewed.  Otherwise, if the visitor is a common
// website visitor, then it will return the activated style for the page.
function get_preview_style($properties)
{
    $page_id = $properties['page_id'];
    $folder_id = $properties['folder_id'];
    $page_style_id = $properties['page_style_id'];
    $page_mobile_style_id = $properties['page_mobile_style_id'];
    $device_type = $properties['device_type'];
    $style_id = '';
    // If theme/style preview is enabled, and this page is not being loaded in the
    // theme designer, or if the theme that is being edited in the theme designer
    // is the same as the theme that is being previewed, then check if we should use
    // a preview style instead of the activated style.
    if ((isset($_SESSION['software']['preview_theme_id']) == true) && (((isset($_GET['edit_theme']) ? $_GET['edit_theme'] : '') != 'true') || ((isset($_GET['theme_id']) ? $_GET['theme_id'] : '') == $_SESSION['software']['preview_theme_id']))) {
        // If the selected theme is the activated theme, then get style in a certain way.
        if (($_SESSION['software']['preview_theme_id']) && ($_SESSION['software']['preview_theme_id'] == db_value("SELECT id FROM files WHERE activated_" . sql_device_type($device_type) . "_theme = '1'"))) {
            // If a style has been selected, then use that style.
            if (isset($_SESSION['software']['preview_style']['theme_' . $_SESSION['software']['preview_theme_id'] . '_page_' . $page_id . '_' . $device_type]) == true) {
                // If the selected style is blank, then that means,
                // the default option has been selected, so get style from folders.
                if (!$_SESSION['software']['preview_style']['theme_' . $_SESSION['software']['preview_theme_id'] . '_page_' . $page_id . '_' . $device_type]) {
                    $style_id = get_style($folder_id, $device_type);
                    // If the device type is set to mobile and a default mobile style id
                    // could not be found, then get desktop style id because we fallback
                    // to a desktop style when a mobile style cannot be found for a page
                    if (($device_type == 'mobile') && !$style_id) {
                        $style_id = get_style($folder_id, 'desktop');
                    }
                    // Otherwise the selected style is not blank, so use that style.
                } else {
                    $style_id = $_SESSION['software']['preview_style']['theme_' . $_SESSION['software']['preview_theme_id'] . '_page_' . $page_id . '_' . $device_type];
                }
            }
            // Otherwise the selected theme is not the activated theme,
            // so get style in a different way.
        } else {
            // If a style has not been selected yet, then check for preview style in database.
            if (isset($_SESSION['software']['preview_style']['theme_' . $_SESSION['software']['preview_theme_id'] . '_page_' . $page_id . '_' . $device_type]) == false) {
                $style_id = db_value("SELECT style_id

                    FROM preview_styles

                    WHERE

                        (page_id = '" . e($page_id) . "')

                        AND (theme_id = '" . e($_SESSION['software']['preview_theme_id']) . "')

                        AND (device_type = '" . e($device_type) . "')");
                // Otherwise, use style that has been selected.
            } else {
                $style_id = $_SESSION['software']['preview_style']['theme_' . $_SESSION['software']['preview_theme_id'] . '_page_' . $page_id . '_' . $device_type];
            }
        }
    }
    // If no style is being previewed then get activated style.
    if (!$style_id) {
        $activated_style = get_activated_style(array(
            'page_id' => $page_id,
            'folder_id' => $folder_id,
            'page_style_id' => $page_style_id,
            'page_mobile_style_id' => $page_mobile_style_id,
            'device_type' => $device_type
        ));
        $style_id = $activated_style['id'];
        // If there was no mobile style, then the device type might have been
        // switched to desktop, so update the device type.
        $device_type = $activated_style['device_type'];
    }
    return array(
        'id' => $style_id,
        'device_type' => $device_type
    );
}
// Gets the activated style for a particular page and device type.
// If the page does not have style properties set on it,
// then it will check its parent folders for the style.
// This function ignores any style that might be being previewed.
// It just gets the current production style for a page.
// The page's own style ids come as the row holds them: NULL, '' and 0 all mean
// "from the folder". They are asked as falsy, never with == 0: on PHP 8 '' == 0
// is false, and the page would be drawn with no style at all.
function get_activated_style($properties)
{
    $page_id = $properties['page_id'];
    $folder_id = $properties['folder_id'];
    $page_style_id = $properties['page_style_id'];
    $page_mobile_style_id = $properties['page_mobile_style_id'];
    $device_type = $properties['device_type'];
    $style_id = '';
    // get the style id differently based on the device type
    switch ($device_type) {
        case 'desktop':
        default:
            $style_id = $page_style_id;
            // if the page does not have a desktop style, then get desktop style from parent folders
            if (!$style_id) {
                $style_id = get_style($folder_id, 'desktop');
            }
            break;
        case 'mobile':
            $style_id = $page_mobile_style_id;
            // if the page does not have a mobile style, then get mobile style from parent folders
            if (!$style_id) {
                $style_id = get_style($folder_id, 'mobile');
                // If a mobile style could not be found, then get desktop style and switch device type to desktop,
                // so that we don't use mobile theme.
                if (!$style_id) {
                    $style_id = $page_style_id;
                    // if the page does not have a desktop style, then get desktop style from parent folders
                    if (!$style_id) {
                        $style_id = get_style($folder_id, 'desktop');
                    }
                    $device_type = 'desktop';
                }
            }
            break;
    }
    return array(
        'id' => $style_id,
        'device_type' => $device_type
    );
}
/**
 *
 * Generate a random string using a variety of character sets.
 * Compatible with PHP 7.1 - 8.6. Uses the best available CSPRNG:
 *   - random_int (PHP 7+)
 *   - openssl_random_pseudo_bytes (fallback for PHP 5.6)
 *   - mt_rand (last resort; not cryptographically secure)
 *
 * Accepts $properties array with keys:
 *   - type: one of ('letters_and_numbers','lowercase_letters_and_numbers',
 *                    'uppercase_letters_and_numbers','lowercase_letters',
 *                    'uppercase_letters','numbers') or custom set via 'characters'
 *   - length: integer length of string (default 10)
 *   - characters: optional string or array of characters to use (overrides 'type')
 *
 * Returns generated string.
 */
function get_random_string($properties = array())
{
    // normalize input
    $type = isset($properties['type']) ? (string) $properties['type'] : 'letters_and_numbers';
    $length = isset($properties['length']) ? (int) $properties['length'] : 10;
    if ($length <= 0) {
        $length = 10;
    }

    // allow characters to be passed as array or string
    $characters = null;
    if (isset($properties['characters'])) {
        if (is_array($properties['characters'])) {
            $characters = implode('', $properties['characters']);
        } else {
            $characters = (string) $properties['characters'];
        }
    }

    // default character sets (only used if $characters not provided)
    if ($characters === null || $characters === '') {
        switch ($type) {
            case 'lowercase_letters_and_numbers':
                $characters = 'abcdefghijklmnopqrstuvwxyz0123456789';
                break;
            case 'uppercase_letters_and_numbers':
                $characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
                break;
            case 'lowercase_letters':
                $characters = 'abcdefghijklmnopqrstuvwxyz';
                break;
            case 'uppercase_letters':
                $characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
                break;
            case 'numbers':
                $characters = '0123456789';
                break;
            case 'letters_and_numbers':
            default:
                $characters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
                break;
        }
    }

    // Use 8bit to work with bytes/indexing reliably
    $chars_len = mb_strlen($characters, '8bit');
    if ($chars_len === 0) {
        return '';
    }
    $max = $chars_len - 1;

    // Helper to produce a secure random int in [min, max] where possible.
    $secureRandomInt = function ($min, $max) {
        // Try built-in random_int (PHP 7+)
        if (function_exists('random_int')) {
            try {
                return random_int($min, $max);
            } catch (Exception $e) {
                // fall through to other methods on failure
            }
        }

        // Fallback to OpenSSL where available (works on PHP 5.6+ typically)
        if (function_exists('openssl_random_pseudo_bytes')) {
            $range = ($max - $min) + 1;
            if ($range <= 1) {
                return $min;
            }
            // 31-bit positive integer max
            $max_rand = 0x7fffffff;
            // Use rejection sampling to avoid modulo bias
            $limit = (int) (floor($max_rand / $range) * $range);
            do {
                $bytes = openssl_random_pseudo_bytes(4);
                if ($bytes === false) {
                    break;
                }
                $unpacked = unpack('N', $bytes);
                $val = $unpacked[1] & 0x7fffffff; // force positive 31-bit
            } while ($val >= $limit);
            if (isset($val)) {
                return $min + ($val % $range);
            }
        }

        // Last resort: mt_rand (not cryptographically secure)
        return mt_rand($min, $max);
    };

    $result = '';
    for ($i = 0; $i < $length; $i++) {
        $idx = $secureRandomInt(0, $max);
        // use mb_substr with 8bit encoding to reliably index bytes
        $result .= mb_substr($characters, $idx, 1, '8bit');
    }

    return $result;
}

// outputs the form's <select> page list for selecting a page (value is page id)
//
// Pages in archived folders are left out (the Recycle Bin is one), except the
// selected page: the record being edited already points at it, so it stays
// and is marked, or a plain Save would write the blank option over it. Like
// get_page_options() it is marked in the bin under the name it had before the
// bin parked it, or archived. A basic user still sees only pages in folders
// they can edit.
function select_page($page_id = '', $page_type = '')
{
    return pg_page_select_options_html(pg_select_page_options($page_id, $page_type));
}

// The options of select_page() as array('id', 'label', 'selected') rows, in
// page name order, with the archived and bin marks of the stored page.
function pg_select_page_options($page_id = '', $page_type = '')
{
    global $user;
    $folders_that_user_has_access_to = array();
    $judged = array();
    // if user is a basic user, then get folders that user has access to
    if (isset($user['role']) && $user['role'] == 3) {
        $folders_that_user_has_access_to = get_folders_that_user_has_access_to($user['id']);
        // A draft is offered to who may edit the folder it is published to.
        $judged = pg_page_draft_judged_folders();
    }
    // A posted value can be anything; only a whole id is kept.
    $keep_id = is_scalar($page_id) ? (int) $page_id : 0;
    $bin_folders = ($keep_id > 0) ? array_flip(pg_recycle_bin_folder_ids()) : array();

    $options = array();
    foreach (pg_select_page_rows($page_type) as $page) {
        // if user has access to folder that page is in, then output option
        if (check_folder_access_in_array($judged[(int) $page['id']] ?? $page['folder_id'], $folders_that_user_has_access_to) != true) {
            continue;
        }
        $kept = ((int) $page['id'] === $keep_id);
        $status = pg_page_option_status((string) $page['folder_archived'] !== '0', isset($bin_folders[(int) $page['folder_id']]), true, $kept);
        if ($status === 'skip') {
            continue;
        }
        $page_name = $page['name'];
        if ($status === 'bin') {
            require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
            $original = pg_recycle_parked_original($page_name, $page['id']);
            $page_name = (($original !== '') ? $original : $page_name) . ' [' . lang('IN RECYCLE BIN') . ']';
        } elseif ($status === 'archived') {
            $page_name .= ' [' . lang('ARCHIVED') . ']';
        }
        $options[] = array('id' => (int) $page['id'], 'label' => (string) $page_name, 'selected' => $kept);
    }
    return $options;
}

// The pages of $page_type (one type, a list of types, or '' for every page),
// archived folders included, ordered by name. Read once per request for each
// type list: a page form asks for the same list many times.
function pg_select_page_rows($page_type = '')
{
    static $cache = array();
    $types = array();
    if ($page_type) {
        foreach ((array) $page_type as $type) {
            $types[] = (string) $type;
        }
    }
    $key = implode("\n", $types);
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    $where = $types ? 'WHERE page.page_type IN (' . implode(', ', array_fill(0, count($types), '?')) . ')' : '';
    $result = db_q(
        "SELECT
            page.page_id as id,
            page.page_name as name,
            page.page_folder as folder_id,
            folder.folder_archived
        FROM page
        LEFT JOIN folder ON page.page_folder = folder.folder_id
        $where
        ORDER BY page.page_name", $types) or output_error(lang('Query failed.'));
    $rows = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    return $cache[$key] = $rows;
}

// $options (array('id', 'label', 'selected') rows) as <option> markup. Pure.
function pg_page_select_options_html(array $options)
{
    $output = '';
    foreach ($options as $option) {
        $output .= '<option value="' . (int) $option['id'] . '"' . (!empty($option['selected']) ? ' selected="selected"' : '') . '>' . h($option['label']) . '</option>';
    }
    return $output;
}

// outputs the form's <select> page list for selecting a custom form: the
// labels of the Forms screen (a repeated form name gets its page name,
// binned forms are marked and go last)
function select_custom_form($page_id = '', $user = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

    // if access does not need to be validated
    // or custom form is the current selected custom form
    // or user has access to this custom form,
    // output custom form option
    $forms = pg_submitted_form_list_custom_forms(function ($row) use ($page_id, $user) {
        return !$user
            || ((string) $row['page_id'] === (string) $page_id)
            || (check_edit_access($row['judged_folder']) == true);
    });

    $output = '';
    foreach ($forms as $form) {
        $selected = ((string) $form['id'] === (string) $page_id) ? ' selected="selected"' : '';
        $output .= '<option value="' . (int) $form['id'] . '"' . $selected . '>' . h($form['name']) . '</option>';
    }
    return $output;
}
// outputs the form's <select> list for selecting a page type
function select_page_type($page_type, $user)
{
    $output = '';

    // Only the case matching the current page type sets its own variable below, but every
    // one of them is read when the option list is built, so they all have to start empty.
    $affiliate_sign_up_confirmation_status = '';
    $affiliate_sign_up_form_status = '';
    $affiliate_welcome_status = '';
    $billing_information_status = '';
    $calendar_event_view_status = '';
    $calendar_view_status = '';
    $catalog_detail_status = '';
    $catalog_status = '';
    $change_password_status = '';
    $custom_form_confirmation_status = '';
    $custom_form_status = '';
    $email_a_friend_status = '';
    $email_preferences_status = '';
    $error_status = '';
    $express_order_status = '';
    $folder_view_status = '';
    $forgot_password_status = '';
    $form_item_view_status = '';
    $form_list_view_status = '';
    $form_view_directory_status = '';
    $login_status = '';
    $logout_status = '';
    $membership_confirmation_status = '';
    $membership_entrance_status = '';
    $my_account_profile_status = '';
    $my_account_status = '';
    $order_form_status = '';
    $order_preview_status = '';
    $order_receipt_status = '';
    $photo_gallery_status = '';
    $registration_confirmation_status = '';
    $registration_entrance_status = '';
    $search_results_status = '';
    $set_password_status = '';
    $shipping_address_and_arrival_status = '';
    $shipping_method_status = '';
    $shopping_cart_status = '';
    $update_address_book_status = '';
    $view_order_status = '';

    switch ($page_type) {
        case 'change password':
            $change_password_status = ' selected="selected"';
            break;
        case 'set password':
            $set_password_status = ' selected="selected"';
            break;
        case 'email a friend':
            $email_a_friend_status = ' selected="selected"';
            break;
        case 'error':
            $error_status = ' selected="selected"';
            break;
        case 'folder view':
            $folder_view_status = ' selected="selected"';
            break;
        case 'forgot password':
            $forgot_password_status = ' selected="selected"';
            break;
        case 'login':
            $login_status = ' selected="selected"';
            break;
        case 'logout':
            $logout_status = ' selected="selected"';
            break;
        case 'my account':
            $my_account_status = ' selected="selected"';
            break;
        case 'my account profile':
            $my_account_profile_status = ' selected="selected"';
            break;
        case 'email preferences':
            $email_preferences_status = ' selected="selected"';
            break;
        case 'view order':
            $view_order_status = ' selected="selected"';
            break;
        case 'update address book':
            $update_address_book_status = ' selected="selected"';
            break;
        case 'search results':
            $search_results_status = ' selected="selected"';
            break;
        case 'registration entrance':
            $registration_entrance_status = ' selected="selected"';
            break;
        case 'registration confirmation':
            $registration_confirmation_status = ' selected="selected"';
            break;
        case 'membership entrance':
            $membership_entrance_status = ' selected="selected"';
            break;
        case 'membership confirmation':
            $membership_confirmation_status = ' selected="selected"';
            break;
        case 'custom form':
            $custom_form_status = ' selected="selected"';
            break;
        case 'custom form confirmation':
            $custom_form_confirmation_status = ' selected="selected"';
            break;
        case 'form list view':
            $form_list_view_status = ' selected="selected"';
            break;
        case 'form item view':
            $form_item_view_status = ' selected="selected"';
            break;
        case 'form view directory':
            $form_view_directory_status = ' selected="selected"';
            break;
        case 'calendar view':
            $calendar_view_status = ' selected="selected"';
            break;
        case 'calendar event view':
            $calendar_event_view_status = ' selected="selected"';
            break;
        case 'catalog':
            $catalog_status = ' selected="selected"';
            break;
        case 'catalog detail':
            $catalog_detail_status = ' selected="selected"';
            break;
        case 'express order':
            $express_order_status = ' selected="selected"';
            break;
        case 'order form':
            $order_form_status = ' selected="selected"';
            break;
        case 'shopping cart':
            $shopping_cart_status = ' selected="selected"';
            break;
        case 'shipping address and arrival':
            $shipping_address_and_arrival_status = ' selected="selected"';
            break;
        case 'shipping method':
            $shipping_method_status = ' selected="selected"';
            break;
        case 'billing information':
            $billing_information_status = ' selected="selected"';
            break;
        case 'order preview':
            $order_preview_status = ' selected="selected"';
            break;
        case 'order receipt':
            $order_receipt_status = ' selected="selected"';
            break;
        case 'affiliate sign up form':
            $affiliate_sign_up_form_status = ' selected="selected"';
            break;
        case 'affiliate sign up confirmation':
            $affiliate_sign_up_confirmation_status = ' selected="selected"';
            break;
        case 'affiliate welcome':
            $affiliate_welcome_status = ' selected="selected"';
            break;
        case 'photo gallery':
            $photo_gallery_status = ' selected="selected"';
            break;
    }
    // output the standard page type option
    $output .= '<option value="standard">' . lang('Standard') . '</option>';
    // Pages of the site itself, then the pages a visitor signs in, out and
    // sets a password on: two groups, so a sign-in page is not looked for
    // among the error and search pages. The rights are those of each type.
    $output_site_options = '';
    $output_sign_in_options = '';
    // if user is at least a manager or if they are able to create this type of page, then output the page type option
    if (($user['role'] < 3) || ($user['set_page_type_email_a_friend'] == true)) {
        $output_site_options .= '<option value="email a friend"' . $email_a_friend_status . '>' . lang('E-mail a Friend') . '</option>';
    }
    // if user is above a basic user role, then output error page type option.
    if ($user['role'] < 3) {
        $output_site_options .= '<option value="error"' . $error_status . '>' . lang('Error') . '</option>';
    }
    // If user is at least a manager or if they are able to create this type of page, then output the page type option.
    if (($user['role'] < 3) || ($user['set_page_type_folder_view'] == true)) {
        $output_site_options .= '<option value="folder view"' . $folder_view_status . '>' . lang('Folder View') . '</option>';
    }
    // if user is at least a manager or if they are able to create this type of page, then output the page type option
    if (($user['role'] < 3) || ($user['set_page_type_photo_gallery'] == true)) {
        $output_site_options .= '<option value="photo gallery"' . $photo_gallery_status . '>' . lang('Photo Gallery') . '</option>';
    }
    // The sign-in pages and the search results page are for staff only.
    if ($user['role'] < 3) {
        $output_site_options .= '<option value="search results"' . $search_results_status . '>' . lang('Search Results') . '</option>';
        $output_sign_in_options .= '<option value="login"' . $login_status . '>' . lang('Login') . '</option>'
            . '<option value="logout"' . $logout_status . '>' . lang('Logout') . '</option>'
            . '<option value="forgot password"' . $forgot_password_status . '>' . lang('Forgot Password') . '</option>'
            . '<option value="set password"' . $set_password_status . '>' . lang('Set Password') . '</option>'
            . '<option value="change password"' . $change_password_status . '>' . lang('Change Password') . '</option>';
    }
    if ($output_site_options != '') {
        $output .= '<optgroup label="' . lang('Site Pages') . '">' . $output_site_options . '</optgroup>';
    }
    if ($output_sign_in_options != '') {
        $output .= '<optgroup label="' . lang('Sign-In Pages') . '">' . $output_sign_in_options . '</optgroup>';
    }
    // if user is above a basic user role, then prepare system page types
    if ($user['role'] < 3) {
        $output .= '<optgroup label="' . lang('Registration') . '">

                <option value="registration entrance"' . $registration_entrance_status . '>' . lang('Registration Entrance') . '</option>

                <option value="registration confirmation"' . $registration_confirmation_status . '>' . lang('Registration Confirmation') . '</option>

            </optgroup>

            <optgroup label="' . lang('Membership') . '">

                <option value="membership entrance"' . $membership_entrance_status . '>' . lang('Membership Entrance') . '</option>

                <option value="membership confirmation"' . $membership_confirmation_status . '>' . lang('Membership Confirmation') . '</option>

            </optgroup>

            <optgroup label="' . lang('My Account') . '">

                <option value="my account"' . $my_account_status . '>' . lang('My Account') . '</option>

                <option value="my account profile"' . $my_account_profile_status . '>' . lang('My Account Profile') . '</option>

                <option value="email preferences"' . $email_preferences_status . '>' . lang('E-mail Preferences') . '</option>';
        // if e-commerce module is active, then prepare e-commerce page types
        if (ECOMMERCE == true) {
            $output .= '<option value="view order"' . $view_order_status . '>' . lang('View Order') . '</option>

                <option value="update address book"' . $update_address_book_status . '>' . lang('Update Address Book') . '</option>';
        }
        $output .= '</optgroup>';
    }
    // if forms module is active, then use forms page types
    if (FORMS == true) {
        $output_form_options = '';
        // if user is at least a manager or if they are able to create this type of page, then output the page type option
        if (($user['role'] < 3) || ($user['set_page_type_custom_form'] == true)) {
            $output_form_options .= '<option value="custom form"' . $custom_form_status . '>' . lang('Custom Form') . '</option>';
        }
        // if user is at least a manager or if they are able to create this type of page, then output the page type option
        if (($user['role'] < 3) || ($user['set_page_type_custom_form_confirmation'] == true)) {
            $output_form_options .= '<option value="custom form confirmation"' . $custom_form_confirmation_status . '>' . lang('Custom Form Confirmation') . '</option>';
        }
        // if user is at least a manager or if they are able to create this type of page, then output the page type option
        if (($user['role'] < 3) || ($user['set_page_type_form_list_view'] == true)) {
            $output_form_options .= '<option value="form list view"' . $form_list_view_status . '>' . lang('Form List View') . '</option>';
        }
        // if user is at least a manager or if they are able to create this type of page, then output the page type option
        if (($user['role'] < 3) || ($user['set_page_type_form_item_view'] == true)) {
            $output_form_options .= '<option value="form item view"' . $form_item_view_status . '>' . lang('Form Item View') . '</option>';
        }
        // if user is at least a manager or if they are able to create this type of page, then output the page type option
        if (($user['role'] < 3) || ($user['set_page_type_form_view_directory'] == true)) {
            $output_form_options .= '<option value="form view directory"' . $form_view_directory_status . '>' . lang('Form View Directory') . '</option>';
        }
        // if there are form options, then output the group
        if ($output_form_options != '') {
            $output .= '<optgroup label="' . lang('Forms') . '">

                    ' . $output_form_options . '

                </optgroup>';
        }
    }
    // if calendars module is active and user has access to calendars, then use calendars page types
    if ((CALENDARS == true) && (($user['role'] < 3) || ($user['manage_calendars'] == true))) {
        $output_calendar_options = '';
        // if user is at least a manager or if they are able to create this type of page, then output the page type option
        if (($user['role'] < 3) || ($user['set_page_type_calendar_view'] == true)) {
            $output_calendar_options .= '<option value="calendar view"' . $calendar_view_status . '>' . lang('Calendar View') . '</option>';
        }
        // if user is at least a manager or if they are able to create this type of page, then output the page type option
        if (($user['role'] < 3) || ($user['set_page_type_calendar_event_view'] == true)) {
            $output_calendar_options .= '<option value="calendar event view"' . $calendar_event_view_status . '>' . lang('Calendar Event View') . '</option>';
        }
        // if there are calendar options to output, then output them
        if ($output_calendar_options != '') {
            $output .= '<optgroup label="' . lang('Calendars') . '">

                    ' . $output_calendar_options . '

                </optgroup>';
        }
    }
    // if e-commerce module is active, then use e-commerce page types
    if (ECOMMERCE == true) {
        $output_commerce_options = '';
        // if user is at least a manager or if they are able to create this type of page, then output the page type option
        if (($user['role'] < 3) || ($user['set_page_type_catalog'] == true)) {
            $output_commerce_options .= '<option value="catalog"' . $catalog_status . '>' . lang('Catalog') . '</option>';
        }
        // if user is at least a manager or if they are able to create this type of page, then output the page type option
        if (($user['role'] < 3) || ($user['set_page_type_catalog_detail'] == true)) {
            $output_commerce_options .= '<option value="catalog detail"' . $catalog_detail_status . '>' . lang('Catalog Detail') . '</option>';
        }
        // if user is at least a manager or if they are able to create this type of page, then output the page type option
        if (($user['role'] < 3) || ($user['set_page_type_express_order'] == true)) {
            $output_commerce_options .= '<option value="express order"' . $express_order_status . '>' . lang('Express Order') . '</option>';
        }
        // if user is at least a manager or if they are able to create this type of page, then output the page type option
        if (($user['role'] < 3) || ($user['set_page_type_order_form'] == true)) {
            $output_commerce_options .= '<option value="order form"' . $order_form_status . '>' . lang('Order Form') . '</option>';
        }
        // if user is at least a manager or if they are able to create this type of page, then output the page type option
        if (($user['role'] < 3) || ($user['set_page_type_shopping_cart'] == true)) {
            $output_commerce_options .= '<option value="shopping cart"' . $shopping_cart_status . '>' . lang('Shopping Cart') . '</option>';
        }
        // if user is at least a manager or if they are able to create this type of page, then output the page type option
        if (($user['role'] < 3) || ($user['set_page_type_shipping_address_and_arrival'] == true)) {
            $output_commerce_options .= '<option value="shipping address and arrival"' . $shipping_address_and_arrival_status . '>' . lang('Shipping Address & Arrival') . '</option>';
        }
        // if user is at least a manager or if they are able to create this type of page, then output the page type option
        if (($user['role'] < 3) || ($user['set_page_type_shipping_method'] == true)) {
            $output_commerce_options .= '<option value="shipping method"' . $shipping_method_status . '>' . lang('Shipping Method') . '</option>';
        }
        // if user is at least a manager or if they are able to create this type of page, then output the page type option
        if (($user['role'] < 3) || ($user['set_page_type_billing_information'] == true)) {
            $output_commerce_options .= '<option value="billing information"' . $billing_information_status . '>' . lang('Billing Information') . '</option>';
        }
        // if user is at least a manager or if they are able to create this type of page, then output the page type option
        if (($user['role'] < 3) || ($user['set_page_type_order_preview'] == true)) {
            $output_commerce_options .= '<option value="order preview"' . $order_preview_status . '>' . lang('Order Preview') . '</option>';
        }
        // if user is at least a manager or if they are able to create this type of page, then output the page type option
        if (($user['role'] < 3) || ($user['set_page_type_order_receipt'] == true)) {
            $output_commerce_options .= '<option value="order receipt"' . $order_receipt_status . '>' . lang('Order Receipt') . '</option>';
        }
        // if there are ecommerce options to output, then output them
        if ($output_commerce_options != '') {
            $output .= '<optgroup label="' . lang('E-Commerce') . '">

                    ' . $output_commerce_options . '

                </optgroup>';
        }
    }
    // if affiliate program is active and user is above a basic user role, then use affiliate page types
    if ((AFFILIATE_PROGRAM == true) && ($user['role'] < 3)) {
        $output .= '<optgroup label="' . lang('Affiliate Program') . '">

                <option value="affiliate sign up form"' . $affiliate_sign_up_form_status . '>' . lang('Affiliate Sign Up Form') . '</option>

                <option value="affiliate sign up confirmation"' . $affiliate_sign_up_confirmation_status . '>' . lang('Affiliate Sign Up Confirmation') . '</option>

                <option value="affiliate welcome"' . $affiliate_welcome_status . '>' . lang('Affiliate Welcome') . '</option>

            </optgroup>';
    }
    return $output;
}
// $include_recycled false leaves out the groups in the Recycle Bin, except the
// one already selected ($product_group_id) and $keep_ids (the ones a multiple
// select or a form field already points at), which stay on the list marked as
// in the bin: a <select> that no longer has the stored value falls back to its
// first option, and the next save would quietly drop the setting or the link
// while the group waits to be restored (see pg_catalog_bin_live_sql()). True
// lists the bin as switched-off groups, as before it existed.
function get_product_group_options($product_group_id = 0, $parent_product_group_id = 0, $excluded_product_group_id = 0, $level = 0, $product_groups = array(), $include_select_product_groups = true, $format = 'text', $include_blank_option = false, $include_disabled = true, $include_recycled = true, $keep_ids = array())
{
    global $user;
    // If the format is text, then prepare output variable for that.
    if ($format == 'text') {
        $output = '';
        // Otherwise the format is array, so prepare output variable for that.
    } else {
        $output = array();
    }
    // If this is the first time this function has run, then get all product groups and put them in an array,
    // and determine if a blank option should be added.
    if (count($product_groups) == 0) {
        $sql_where = "WHERE 1 = 1";
        // If disabled product groups should not be included, then add SQL where
        // filter.
        if (!$include_disabled) {
            $sql_where .= " AND enabled = '1'";
        }
        $leave_bin_out = (!$include_recycled) && pg_catalog_bin_ready();
        if ($leave_bin_out) {
            $sql_where .= pg_catalog_bin_live_sql('product_groups', array_merge(pg_catalog_keep_ids($product_group_id), pg_catalog_keep_ids($keep_ids)));
        }
        // get all product groups
        $query = "SELECT

                id,

                name,

                enabled,

                parent_id,

                display_type" . ($leave_bin_out ? ",

                recycled" : "") . "

            FROM product_groups

            $sql_where

            ORDER BY sort_order, name";
        $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
        // add each product group to an array
        while ($row = mysqli_fetch_assoc($result)) {
            $product_groups[] = $row;
        }
        // A kept group whose parent is in the bin, and a group restored on its
        // own under one, would not be reached by the walk below.
        if ($leave_bin_out) {
            $product_groups = pg_catalog_group_rows_past_bin($product_groups, pg_catalog_group_map(true));
        }
        // If a blank option should be included, then include it.
        if ($include_blank_option == true) {
            // If the format is text, then get prepare blank option in a certain way.
            if ($format == 'text') {
                $output .= '<option value=""></option>';
                // Otherwise the format is array, so prepare blank option a different way.
            } else {
                $output[] = array(
                    'label' => '',
                    'value' => ''
                );
            }
        }
    }
    $child_product_groups = array();
    // loop through product groups array in order to get all product groups that are in parent product group
    foreach ($product_groups as $product_group) {
        // if the parent product group id for this product group is equal to the parent product group id,
        // and this product group is a browse product group or select product groups should be included
        // then this is a child product group and it should be added, so add to array
        if (($product_group['parent_id'] == $parent_product_group_id) && (($product_group['display_type'] == 'browse') || ($include_select_product_groups == true))) {
            $child_product_groups[] = $product_group;
        }
    }
    // loop through child product groups
    foreach ($child_product_groups as $child_product_group) {
        // if product group id is not equal to excluded product group id, then continue to prepare option and get child product groups
        if ($child_product_group['id'] != $excluded_product_group_id) {
            // prepare indentation
            $indentation = '';
            for ($i = 1; $i <= $level; $i++) {
                $indentation .= '&nbsp;&nbsp;&nbsp;&nbsp;';
            }
            $next_level = $level + 1;
            $disabled = '';
            // A group in the Recycle Bin is only here because it is already
            // selected; say where it is. Otherwise, if this product group is
            // disabled, then output "[DISABLED]" on the end of the label.
            if (!empty($child_product_group['recycled'])) {
                $disabled = ' [' . lang('IN RECYCLE BIN') . ']';
            } elseif (!$child_product_group['enabled']) {
                $disabled = ' [' . lang('DISABLED') . ']';
            }
            // If the format is text, then prepare output for that format.
            if ($format == 'text') {
                // if this product group is the selected product group, then this option should be selected
                if ($child_product_group['id'] == $product_group_id) {
                    $selected = ' selected';
                } else {
                    $selected = '';
                }
                $output .= '<option value="' . $child_product_group['id'] . '"' . $selected . '>' . $indentation . h(pg_tr_data_text($child_product_group['name'])) . $disabled . '</option>';
                // Otherwise the format is array, so prepare output for that format.
            } else {
                $output[] = array(
                    'label' => $indentation . h(pg_tr_data_text($child_product_group['name'])) . $disabled,
                    'value' => $child_product_group['id']
                );
            }
            // if this product group is a browse product group, then get child product groups
            if ($child_product_group['display_type'] == 'browse') {
                // If the format is text, then get child product groups in a certain way.
                if ($format == 'text') {
                    // get options for child product groups
                    $output .= get_product_group_options($product_group_id, $child_product_group['id'], $excluded_product_group_id, $next_level, $product_groups, $include_select_product_groups, $format, $include_blank_option, $include_disabled);
                    // Otherwise the format is array, so get child product groups in a different way.
                } else {
                    $output = array_merge($output, get_product_group_options($product_group_id, $child_product_group['id'], $excluded_product_group_id, $next_level, $product_groups, $include_select_product_groups, $format, $include_blank_option, $include_disabled));
                }
            }
        }
    }
    return $output;
}
// get an array of ad regions for pick lists
function get_ad_region_options()
{
    global $user;
    $sql_join = '';
    $where = '';
    $where_values = array();
    // if user is a user role, then prepare sql join and where
    if ($user['role'] == 3) {
        $sql_join = 'LEFT JOIN users_ad_regions_xref ON ad_regions.id = users_ad_regions_xref.ad_region_id';
        $where = "WHERE users_ad_regions_xref.user_id = ?";
        $where_values[] = (string) $user['id'];
    }
    // get ad regions
    $query = "SELECT
            id,
            name
        FROM ad_regions
        $sql_join
        $where
        ORDER BY name";
    $result = db_q($query, $where_values) or output_error(lang('Query failed.'));
    $rows = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    return pg_ad_region_option_list($rows);
}
/**
 * The Ad Region pick list from (id, name) rows: a blank first entry, then
 * escaped name => id. The label is the array key, so a region whose name
 * an earlier one already uses (stored before names were capped at the
 * column's length) gets its id after the name instead of replacing it.
 *
 * @param array $rows  Rows with 'id' and 'name', in display order
 * @return array
 */
function pg_ad_region_option_list(array $rows)
{
    $options = array('' => '');
    foreach ($rows as $row) {
        $label = h($row['name']);
        if (array_key_exists($label, $options)) {
            $label .= ' (#' . $row['id'] . ')';
        }
        $options[$label] = $row['id'];
    }
    return $options;
}
// get an array of states for pick lists
function get_state_options()
{
    // check if foreign states exist
    // foreign states are states that belong to a country that is not the default country
    $query = "SELECT COUNT(*)

        FROM states

        LEFT JOIN countries ON states.country_id = countries.id

        WHERE countries.default_selected = '0'";
    $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
    $row = mysqli_fetch_row($result);
    $foreign_states = false;
    // if foreign states exist, then remember that
    if ($row[0] > 0) {
        $foreign_states = true;
    }
    // get states
    $query = "SELECT
            states.id,
            states.name,
            countries.name as country_name,
            countries.code as country_code
        FROM states
        LEFT JOIN countries ON states.country_id = countries.id
        ORDER BY
            countries.name ASC,
            states.name ASC";
    $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
    $states = array();
    // loop through each state and add it to array
    while ($row = mysqli_fetch_assoc($result)) {
        $states[] = $row;
    }
    $state_options = array();
    $state_options[''] = '';
    // With foreign states the label carries the country, named in the
    // current language and ordered by that name, like the list's filter.
    foreach (pg_geo_state_option_labels($states, $foreign_states) as $option) {
        $state_options[h($option['label'])] = $option['id'];
    }
    return $state_options;
}


// outputs the form's <select> list for selecting a recurring payment period
function select_payment_period($payment_period = '')
{
    // only ever appended to below, so it has to start out empty
    $output = '';

    $payment_periods[] = '';
    $payment_periods[] = 'Monthly';
    $payment_periods[] = 'Weekly';
    $payment_periods[] = 'Every Two Weeks';
    $payment_periods[] = 'Twice every Month';
    $payment_periods[] = 'Every Four Weeks';
    $payment_periods[] = 'Quarterly';
    $payment_periods[] = 'Twice every Year';
    $payment_periods[] = 'Yearly';
    foreach ($payment_periods as $value) {
        if ($value == $payment_period) {
            $selected = ' selected="selected"';
        } else {
            $selected = '';
        }
        $label = '';
        switch ($value) {
            case 'Monthly':
                $label = lang('Monthly');
                break;
            case 'Weekly':
                $label = lang('Weekly');
                break;
            case 'Every Two Weeks':
                $label = lang('Every Two Weeks');
                break;
            case 'Twice every Month':
                $label = lang('Twice every Month');
                break;
            case 'Every Four Weeks':
                $label = lang('Every Four Weeks');
                break;
            case 'Quarterly':
                $label = lang('Quarterly');
                break;
            case 'Twice every Year':
                $label = lang('Twice every Year');
                break;
            case 'Yearly':
                $label = lang('Yearly');
                break;
        }
        $output .= '<option value="' . $value . '"' . $selected . '>' . $label . '</option>';
    }
    return $output;
}
function get_payment_period_options()
{
    $payment_period_options = array();
    $payment_period_options[''] = '';
    $payment_period_options[lang('Monthly')] = 'Monthly';
    $payment_period_options[lang('Weekly')] = 'Weekly';
    $payment_period_options[lang('Every Two Weeks')] = 'Every Two Weeks';
    $payment_period_options[lang('Twice every Month')] = 'Twice every Month';
    $payment_period_options[lang('Every Four Weeks')] = 'Every Four Weeks';
    $payment_period_options[lang('Quarterly')] = 'Quarterly';
    $payment_period_options[lang('Twice every Year')] = 'Twice every Year';
    $payment_period_options[lang('Yearly')] = 'Yearly';
    return $payment_period_options;
}
// outputs the form's <select> list for selecting a selection type for a product
function select_selection_type($selected_selection_type = '')
{
    $selection_types = array();
    $selection_types[] = array(
        'value' => 'checkbox',
        'name' => lang('Checkbox')
    );
    $selection_types[] = array(
        'value' => 'quantity',
        'name' => lang('Quantity')
    );
    $selection_types[] = array(
        'value' => 'donation',
        'name' => lang('Donation')
    );
    $selection_types[] = array(
        'value' => 'autoselect',
        'name' => lang('Auto-Select')
    );
    $output = '';
    foreach ($selection_types as $selection_type) {
        // if this selection type is the selected selection type then select this option
        if ($selection_type['value'] == $selected_selection_type) {
            $selected = ' selected="selected"';
        } else {
            $selected = '';
        }
        $output .= '<option value="' . $selection_type['value'] . '"' . $selected . '>' . $selection_type['name'] . '</option>';
    }
    return $output;
}
function get_registration_entrance_screen()
{
    // The site's registration entrance page, if it has one outside the Recycle Bin.
    // A visitor kept off the site's pages gets the default screen below.
    $row = pg_page_type_screen_kept_to_panel() ? null : pg_page_type_live_row('registration entrance');
    if ($row !== null) {
        require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
        // get page content
        $output = get_page_content($row['page_id'], $system_content = '', $extra_system_content = '', $mode = 'preview', $email = false, $dynamic_properties = array(), $toolbar = false, ($_SESSION['software']['device_type'] ?? ''));
        // else there is not a registration entrance page, so use default screen
    } else {
        require_once(PG_FUNCTIONS_DIR . '/get_registration_entrance.php');
        $kvkk_values = pg_legal_documents_form_values('register');
        $output = output_header_secure() . pg_legal_kvkk_signup_inject(get_registration_entrance(), $kvkk_values) . output_footer_secure();
    }
    return $output;
}
function get_membership_entrance_screen()
{
    // find if there is a membership entrance page
    // A page in the Recycle Bin keeps its type and is not counted.
    // A visitor kept off the site's pages gets the default screen below.
    $row = pg_page_type_screen_kept_to_panel() ? null : pg_page_type_live_row('membership entrance');
    // if there is a membership entrance page
    if ($row !== null) {
        require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
        // get page content
        $output = get_page_content($row['page_id'], $system_content = '', $extra_system_content = '', $mode = 'preview', $email = false, $dynamic_properties = array(), $toolbar = false, ($_SESSION['software']['device_type'] ?? ''));
        // else there is not a membership entrance page, so use default screen
    } else {
        require_once(PG_FUNCTIONS_DIR . '/get_membership_entrance.php');
        $kvkk_values = pg_legal_documents_form_values('membership_entrance');
        $output = output_header_secure() . pg_legal_kvkk_signup_inject(get_membership_entrance(), $kvkk_values) . output_footer_secure();
    }
    return $output;
}
/**
 * The registration confirmation screen.
 *
 * @param string|null $host host of the default content's "Continue" link;
 *        null keeps the request host (the visitor's screen), the staff
 *        e-mail passes HOSTNAME_SETTING
 * @return string
 */
function get_registration_confirmation_screen($host = null)
{
    // find if there is a registration confirmation page
    // A page in the Recycle Bin keeps its type and is not counted.
    // A visitor kept off the site's pages gets the default screen below.
    $row = pg_page_type_screen_kept_to_panel($host !== null) ? null : pg_page_type_live_row('registration confirmation');
    // if there is a registration confirmation page
    if ($row !== null) {
        require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
        require_once(PG_FUNCTIONS_DIR . '/get_registration_confirmation_screen_content.php');
        // The page's system region renders this content itself on the
        // request host; a given host builds it here instead.
        $system_content = ($host === null) ? '' : get_registration_confirmation_screen_content($host);
        // get page content
        $output = get_page_content($row['page_id'], $system_content, $extra_system_content = '', $mode = 'preview', $email = false, $dynamic_properties = array(), $toolbar = false, ($_SESSION['software']['device_type'] ?? ''));
        // else there is not a registration confirmation page, so use default screen
    } else {
        require_once(PG_FUNCTIONS_DIR . '/get_registration_confirmation_screen_content.php');
        $output = output_header_secure() . get_registration_confirmation_screen_content($host) . output_footer_secure();
    }
    return $output;
}
/**
 * Whether a membership's expiration date has passed. The date may be stored
 * (Y-m-d) or as a panel form shows it (pg_date_input_iso()); the last day
 * still counts, and no date, 0000-00-00 or text that is no date is a
 * lifetime membership. Pure.
 *
 * @param mixed  $expiration_date the contact's expiration_date
 * @param string $today           the site's date, Y-m-d
 * @return bool
 */
function pg_membership_ended($expiration_date, $today)
{
    $iso = pg_date_input_iso($expiration_date);

    return ($iso !== '') && ($iso < (string) $today);
}

/**
 * The line the membership confirmation (the visitor's screen and the staff
 * notice) adds when the activated membership has already ended: the account
 * opens, but member pages refuse it until the membership is renewed. ''
 * while the membership runs, for a lifetime one, or with no member id.
 * Pure but for lang().
 *
 * @param string $member_id       the contact's member id
 * @param mixed  $expiration_date the contact's expiration_date (Y-m-d)
 * @param string $today           the site's date, Y-m-d
 * @return string HTML
 */
function pg_membership_confirmation_ended_notice($member_id, $expiration_date, $today)
{
    if ((trim((string) $member_id) === '') || !pg_membership_ended($expiration_date, $today)) {
        return '';
    }

    $date = prepare_form_data_for_output(pg_date_input_iso($expiration_date), 'date', false);

    return '<p>' . h(lang(array(
        'string' => 'The account is open, but its membership ended on {var:1}. Member pages stay closed until the membership is renewed.',
        'vars'   => $date))) . '</p>
        ';
}

/**
 * The membership confirmation screen.
 *
 * @param string|null $host host of the default content's "Continue" link;
 *        null keeps the request host (the visitor's screen), the staff
 *        e-mail passes HOSTNAME_SETTING
 * @return string
 */
function get_membership_confirmation_screen($host = null)
{
    // find if there is a membership confirmation page
    // A page in the Recycle Bin keeps its type and is not counted.
    // A visitor kept off the site's pages gets the default screen below.
    $row = pg_page_type_screen_kept_to_panel($host !== null) ? null : pg_page_type_live_row('membership confirmation');
    // if there is a membership confirmation page
    if ($row !== null) {
        require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
        require_once(PG_FUNCTIONS_DIR . '/get_membership_confirmation_screen_content.php');
        // The page's system region renders this content itself on the
        // request host; a given host builds it here instead.
        $system_content = ($host === null) ? '' : get_membership_confirmation_screen_content($host);
        // get page content
        $output = get_page_content($row['page_id'], $system_content, $extra_system_content = '', $mode = 'preview', $email = false, $dynamic_properties = array(), $toolbar = false, ($_SESSION['software']['device_type'] ?? ''));
        // else there is not a membership confirmation page, so use default screen
    } else {
        require_once(PG_FUNCTIONS_DIR . '/get_membership_confirmation_screen_content.php');
        $output = output_header_secure() . get_membership_confirmation_screen_content($host) . output_footer_secure();
    }
    return $output;
}
function get_my_account_profile_screen()
{
    // find if there is a my account profile page
    // A page in the Recycle Bin keeps its type and is not counted.
    // A visitor kept off the site's pages gets the default screen below.
    $row = pg_page_type_screen_kept_to_panel() ? null : pg_page_type_live_row('my account profile');
    // if there is a my account profile page
    if ($row !== null) {
        require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
        // get page content
        $output = get_page_content($row['page_id'], $system_content = '', $extra_system_content = '', $mode = 'preview', $email = false, $dynamic_properties = array(), $toolbar = false, ($_SESSION['software']['device_type'] ?? ''));
        // else there is not a my account profile page, so use default screen
    } else {
        require_once(PG_FUNCTIONS_DIR . '/get_my_account_profile.php');
        $output = output_header_secure() . get_my_account_profile() . output_footer_secure();
    }
    return $output;
}
function get_email_preferences_screen()
{
    // find if there is an e-mail preferences page
    // A page in the Recycle Bin keeps its type and is not counted.
    // A visitor kept off the site's pages gets the default screen below.
    $row = pg_page_type_screen_kept_to_panel() ? null : pg_page_type_live_row('email preferences');
    // if there is an e-mail preferences page
    if ($row !== null) {
        require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
        // get page content
        $output = get_page_content($row['page_id'], $system_content = '', $extra_system_content = '', $mode = 'preview', $email = false, $dynamic_properties = array(), $toolbar = false, ($_SESSION['software']['device_type'] ?? ''));
        // else there is not an e-mail preferences page, so use default screen
    } else {
        require_once(PG_FUNCTIONS_DIR . '/get_email_preferences.php');
        $output = output_header_secure() . get_email_preferences() . output_footer_secure();
    }
    return $output;
}
function get_view_order_screen()
{
    // find if there is a view order page
    // A page in the Recycle Bin keeps its type and is not counted.
    // A visitor kept off the site's pages gets the default screen below.
    $row = pg_page_type_screen_kept_to_panel() ? null : pg_page_type_live_row('view order');
    // if there is a view order page
    if ($row !== null) {
        require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
        // get page content
        $output = get_page_content($row['page_id'], $system_content = '', $extra_system_content = '', $mode = 'preview', $email = false, $dynamic_properties = array(), $toolbar = false, ($_SESSION['software']['device_type'] ?? ''));
        // else there is not a view order page, so use default screen
    } else {
        require_once(PG_FUNCTIONS_DIR . '/get_view_order_screen_content.php');
        $output = output_header_secure() . get_view_order_screen_content(array()) . output_footer_secure();
    }
    return $output;
}
function get_update_address_book_screen()
{
    // find if there is an update address book page
    // A page in the Recycle Bin keeps its type and is not counted.
    // A visitor kept off the site's pages gets the default screen below.
    $row = pg_page_type_screen_kept_to_panel() ? null : pg_page_type_live_row('update address book');
    // if there is an update address book page
    if ($row !== null) {
        require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
        // get page content
        $output = get_page_content($row['page_id'], $system_content = '', $extra_system_content = '', $mode = 'preview', $email = false, $dynamic_properties = array(), $toolbar = false, ($_SESSION['software']['device_type'] ?? ''));
        // else there is not an update address book page, so use default screen
    } else {
        require_once(PG_FUNCTIONS_DIR . '/get_update_address_book.php');
        $output = output_header_secure() . get_update_address_book() . output_footer_secure();
    }
    return $output;
}
function get_error_screen($content)
{
    // Set while the designed error page renders: an error inside that render
    // falls back to the legacy screens below instead of trying it again.
    static $designed_rendering = false;

    // if the connection to the database was successful; a visitor kept off
    // the site's pages gets the message in the panel's frame below.
    if (defined('DB_CONNECTED') and DB_CONNECTED == true and !pg_page_type_screen_kept_to_panel()) {
        // A designed page carrying the error page widget comes first. The
        // starter sites ship a legacy error page, so the other order would
        // never show the one an operator built in the editor.
        if (!$designed_rendering) {
            pg_widget_load('error');
            $designed_page_id = pg_sw_error_page_id();
            if ($designed_page_id > 0) {
                $designed_rendering = true;
                require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
                return get_page_content($designed_page_id, $content, '', 'preview', false, array(), false, ($_SESSION['software']['device_type'] ?? ''));
            }
        }
        // find if there is an error page
        // A page in the Recycle Bin keeps its type and is not counted.
        $row = pg_page_type_live_row('error');
        // if there is an error page
        if ($row !== null) {
            require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
            // get page content
            $output = get_page_content($row['page_id'], $content, $extra_system_content = '', $mode = 'preview', $email = false, $dynamic_properties = array(), $toolbar = false, ($_SESSION['software']['device_type'] ?? ''));
            return $output;
        }
    }
    $output = output_header_secure() . $content . output_footer_secure();
    return $output;
}
// Whether the sign-in screens of the software directory keep this visitor on
// their built-in forms instead of the site's sign-in pages, because a page of
// the site would turn them away:
// - while maintenance mode holds (a new site held until its first design
//   included), every page render gets the maintenance screen, so the site's
//   login page would leave nobody a way to sign in and switch the mode off;
// - the country restriction refuses the site's pages to them but leaves the
//   control panel open (waf_country_keeps_to_panel()).
// $maintenance and $now are pg_maintenance_settings() and the time, read
// live when left out.
function pg_sign_in_kept_to_panel($maintenance = null, $now = null)
{
    if (($maintenance === null) && function_exists('pg_maintenance_settings')) {
        $maintenance = pg_maintenance_settings();
    }

    if (is_array($maintenance) && function_exists('pg_maintenance_holds')
        && pg_maintenance_holds($maintenance['on'] ?? false, $maintenance['until'] ?? 0, ($now === null) ? time() : (int) $now)) {
        return true;
    }

    return function_exists('waf_country_keeps_to_panel') && waf_country_keeps_to_panel();
}
// Whether a screen of the software directory that draws the site's page of
// its type (registration and membership entrance, email preferences, view
// order, ...) draws its built-in form in the panel's frame instead: the page
// is a page of the site, which a visitor kept to the panel
// (pg_sign_in_kept_to_panel(): maintenance mode, the country restriction)
// must not see. A mail body ($for_mail) is no visit and keeps the page.
// $maintenance and $now are passed on to pg_sign_in_kept_to_panel().
function pg_page_type_screen_kept_to_panel($for_mail = false, $maintenance = null, $now = null)
{
    return !$for_mail && pg_sign_in_kept_to_panel($maintenance, $now);
}
// The address of a sign-in screen for this visitor: the site's page of
// $page_type ('forgot password', 'set password'), or the software
// directory's own $script for a visitor kept to the panel. False when the
// site has no such page, as get_page_type_url() answers.
function pg_sign_in_screen_url($page_type, $script)
{
    if (pg_sign_in_kept_to_panel()) {
        return PATH . SOFTWARE_DIRECTORY . '/' . $script;
    }
    return get_page_type_url($page_type);
}
function get_forgot_password_screen()
{
    // The site's forgot password page is a page of the site; a visitor kept
    // to the panel (maintenance mode, the country restriction) gets the
    // panel's own form.
    if (pg_sign_in_kept_to_panel()) {
        require_once(PG_FUNCTIONS_DIR . '/get_forgot_password.php');
        return output_header_secure() . get_forgot_password() . output_footer_secure();
    }
    // The site's forgot password page, if it has one outside the Recycle Bin.
    $row = pg_page_type_live_row('forgot password');
    if ($row !== null) {
        require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
        // get page content
        $output = get_page_content($row['page_id'], $system_content = '', $extra_system_content = '', $mode = 'preview', $email = false, $dynamic_properties = array(), $toolbar = false, ($_SESSION['software']['device_type'] ?? ''));
        // else there is not a forgot password page, so use default screen
    } else {
        // A site built in the visual page editor keeps this form on the page
        // that carries the forgot password widget. See pg_sw_screen_page_url().
        pg_widget_load('account');
        $designed_url = pg_sw_screen_page_url('forgot password');
        if ($designed_url !== '') {
            header('Location: ' . URL_SCHEME . HOSTNAME . $designed_url);
            exit();
        }
        require_once(PG_FUNCTIONS_DIR . '/get_forgot_password.php');
        $output = output_header_secure() . get_forgot_password() . output_footer_secure();
    }
    return $output;
}
function get_login_screen()
{
    // The site's login page, legacy or designed, is a page of the site; a
    // visitor kept to the panel (maintenance mode, the country restriction)
    // gets the panel's own form, which posts to index.php like the others.
    if (pg_sign_in_kept_to_panel()) {
        require_once(PG_FUNCTIONS_DIR . '/get_login.php');
        return output_header_secure(array('title' => lang('Login'))) . get_login() . output_footer_secure();
    }
    // The site's login page, if it has one outside the Recycle Bin.
    $row = pg_page_type_live_row('login');
    if ($row !== null) {
        require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
        // get page content
        $output = get_page_content($row['page_id'], $system_content = '', $extra_system_content = '', $mode = 'preview', $email = false, $dynamic_properties = array(), $toolbar = false, ($_SESSION['software']['device_type'] ?? ''));
        // else there is not a login page, so use default screen
    } else {
        // A site built in the visual page editor signs visitors in on the page
        // that carries the login widget, so the control panel sends its
        // visitors there too, and after the sign-in they come back to the
        // screen they asked for. See pg_sw_screen_page_url().
        pg_widget_load('account');
        $designed_url = pg_sw_screen_page_url('login');
        if ($designed_url !== '') {
            header('Location: ' . URL_SCHEME . HOSTNAME . $designed_url);
            exit();
        }
        require_once(PG_FUNCTIONS_DIR . '/get_login.php');
        $output = output_header_secure(array('title' => lang('Login'))) . get_login() . output_footer_secure();
    }
    return $output;
}
function get_logout_screen()
{
    // The site's logout page, if it has one outside the Recycle Bin.
    // A visitor kept off the site's pages gets the default screen below.
    $row = pg_page_type_screen_kept_to_panel() ? null : pg_page_type_live_row('logout');
    if ($row !== null) {
        require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
        // get page content
        $output = get_page_content($row['page_id'], $system_content = '', $extra_system_content = '', $mode = 'preview', $email = false, $dynamic_properties = array(), $toolbar = false, ($_SESSION['software']['device_type'] ?? ''));
        // else there is not a login page, so use default screen
    } else {
        // The default screen, on the sign-in card inside
        // output_header_secure()'s Bootstrap 6. The sentence also fills a
        // logout page's system layout, so its trailing line break is
        // dropped here rather than in get_logout_screen_content().
        require_once(PG_FUNCTIONS_DIR . '/get_logout_screen_content.php');
        $content = preg_replace('#(\s*<br\s*/?>)+\s*$#i', '', get_logout_screen_content());
        $output = output_header_secure(array('title' => lang('Logout')))
            . pg_secure_card('bi-box-arrow-right', lang('Logout'), '<p class="mb-0">' . $content . '</p>')
            . output_footer_secure();
    }
    return $output;
}
function get_affiliate_sign_up_form_screen()
{
    // find if there is an affiliate sign up form page
    // A page in the Recycle Bin keeps its type and is not counted.
    // A visitor kept off the site's pages gets the default screen below.
    $row = pg_page_type_screen_kept_to_panel() ? null : pg_page_type_live_row('affiliate sign up form');
    // if there is an affiliate sign up form page
    if ($row !== null) {
        require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
        // get page content
        $output = get_page_content($row['page_id'], $system_content = '', $extra_system_content = '', $mode = 'preview', $email = false, $dynamic_properties = array(), $toolbar = false, ($_SESSION['software']['device_type'] ?? ''));
        // else there is not an affiliate sign up form page, so use default screen
    } else {
        require_once(PG_FUNCTIONS_DIR . '/get_affiliate_sign_up_form_screen_content.php');
        // There is no page of this type, so there are no page type properties
        // to read: the default screen runs with no terms page, the built-in
        // submit label and no next page.
        $properties = array(
            'current_page_id' => 0,
            'terms_page_id' => 0,
            'submit_button_label' => '',
            'next_page_id' => 0
        );
        $output = output_header_secure() . get_affiliate_sign_up_form_screen_content($properties) . output_footer_secure();
    }
    return $output;
}
/**
 * The affiliate sign up confirmation screen.
 *
 * @param bool $for_mail true when the screen is the confirmation mail's body,
 *        which keeps the site's page whatever holds the visitor
 * @return string
 */
function get_affiliate_sign_up_confirmation_screen($for_mail = false)
{
    // check if there is a affiliate sign up confirmation page
    // A page in the Recycle Bin keeps its type and is not counted.
    // A visitor kept off the site's pages gets the default screen below.
    $row = pg_page_type_screen_kept_to_panel($for_mail) ? null : pg_page_type_live_row('affiliate sign up confirmation');
    // if there is an affiliate sign up confirmation page
    if ($row !== null) {
        require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
        // get page content
        $output = get_page_content($row['page_id'], $system_content = '', $extra_system_content = '', $mode = 'preview', $email = false, $dynamic_properties = array(), $toolbar = false, ($_SESSION['software']['device_type'] ?? ''));
        // else there is not an affiliate sign up confirmation page, so use default screen
    } else {
        require_once(PG_FUNCTIONS_DIR . '/get_affiliate_sign_up_confirmation_screen_content.php');
        $output = output_header_secure() . get_affiliate_sign_up_confirmation_screen_content() . output_footer_secure();
    }
    return $output;
}
function get_affiliate_welcome_screen()
{
    // find if there is an affiliate welcome page
    // A page in the Recycle Bin keeps its type and is not counted.
    $row = pg_page_type_live_row('affiliate welcome');
    // if there is an affiliate welcome page
    if ($row !== null) {
        require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
        // get page content
        $output = get_page_content($row['page_id'], $system_content = '', $extra_system_content = '', $mode = 'preview', $email = true, array('email_sent' => true));
        // else there is not an affiliate welcome page, so use default screen
    } else {
        require_once(PG_FUNCTIONS_DIR . '/get_affiliate_welcome_screen_content.php');
        $output = output_header_secure() . get_affiliate_welcome_screen_content() . output_footer_secure();
    }
    return $output;
}
/**
 * The user names of the staff behind a "Log in as this user" session, the
 * first one first; array() for anybody else.
 *
 * @return string[]
 */
function pg_log_operators()
{
    static $names = array();

    $ids = !empty($_SESSION['software']['logged_in_as_different_user'])
        ? array_values(array_filter(array_map('intval', (array) ($_SESSION['software']['login_as_operators'] ?? array())))) : array();

    if (!$ids) {
        return array();
    }

    $key = implode(',', $ids);

    if (!isset($names[$key])) {
        $rows = db_items("SELECT user_id, user_username FROM user WHERE user_id IN (" . $key . ")");
        $found = array_column(is_array($rows) ? $rows : array(), 'user_username', 'user_id');
        $names[$key] = array();

        foreach ($ids as $id) {
            // An account deleted since is still told by its number.
            $names[$key][] = (string) ($found[$id] ?? ('#' . $id));
        }
    }

    return $names[$key];
}

/**
 * A site log line of staff who act as a customer: the row's user is the
 * customer's account, so the line names who was behind it. Pure.
 *
 * @param string   $description
 * @param string[] $operators pg_log_operators()
 * @return string
 */
function pg_log_operator_line($description, array $operators)
{
    if (!$operators) {
        return $description;
    }

    return $description . ' ' . lang(array('string' => '(done by {var:1}, logged in as this user)', 'vars' => array(implode(', ', $operators))));
}

function log_activity($description, $user = '')
{
    // What a job with a name of its own does (a run of the Site keeper) is
    // that job's, whoever's request carries it on.
    if (function_exists('pg_audit_job_name') && pg_audit_as_job() && (pg_audit_job_name() !== '')) {
        $user = pg_audit_job_name();
    }
    // If a username was not passed, and a user is logged in,
    // then use that user's username.
    if (($user == '') && defined('USER_USERNAME')) {
        $user = USER_USERNAME;
        $description = pg_log_operator_line((string) $description, pg_log_operators());
    }
    // The address the session rows carry (includes/authentication.php): the
    // visitor behind a trusted proxy as the firewall resolves it, else the
    // peer. Empty when the software runs from the command line, which is how
    // the scheduled jobs reach this function.
    $ip = pg_auth_request_address();

    $query = "INSERT INTO log (log_description, log_ip, log_user, log_timestamp) VALUES (?, ?, ?, UNIX_TIMESTAMP())";
    $result = db_q($query, array((string) $description, (string) $ip, (string) $user));
    if ($result === false) {
        // A site that lost tables is mended on the installation screen, so a
        // missing log must not close it (1146: no such table).
        if (defined('INSTALL_OR_UPDATE') && (mysqli_errno(db::$con) === 1146)) {
            return;
        }
        output_error(lang('Query failed.'));
    }
    // The ERP keeps its own lines past the six months this log is kept for
    // (includes/erp/audit.php).
    if (function_exists('erp_audit_log_line')) {
        erp_audit_log_line($description, $user);
    }
    // get a random number between 1 and 100 in order to determine if we should delete old log entries
    // there is a 1 in 100 chance that we will delete old log entries each time a log entry is added
    $random_number = rand(1, 100);
    // if the random number is 1, then delete old log entries
    // all log entries before 6 months ago are deleted
    if ($random_number == 1) {
        $query = "DELETE FROM log WHERE log_timestamp < (UNIX_TIMESTAMP() - 15552000)";
        $result = db_q($query) or output_error(lang('Query failed.'));
    }
}
/**
 * Who a site log row names, on the Site Log and in the dashboard's Activity
 * card. A row with no user, or the literal UNKNOWN older jobs wrote, and no
 * address came from a scheduled job (they run from the command line); with an
 * address it is a visitor nobody knows.
 *
 * @param string $user The row's log_user.
 * @param string $ip   The row's log_ip.
 * @return string Plain text.
 */
function pg_log_actor($user, $ip)
{
    $user = (string) $user;

    // Background writers (backups, operations alerts, recurring invoices,
    // outbound webhooks) store the literal SYSTEM.
    if ($user === 'SYSTEM') {
        return lang('System');
    }

    if (($user !== '') && ($user !== 'UNKNOWN')) {
        return $user;
    }

    return ((string) $ip === '') ? lang('Scheduled job') : lang('Unknown');
}

/**
 * Whether a user may clear a log for good (the clear action of the
 * Performance Log, the Firewall Log and the 404 log): administrators, or every
 * user who can open the screen when mass deletion is on. The Site Log has a
 * rule of its own: it is cleared only while mass deletion is on, by an
 * administrator too (view_log.php).
 *
 * @param mixed $mass_deletion The MASS_DELETION setting.
 * @param mixed $role          The user's role number (USER_ROLE), null when unknown.
 * @return bool
 */
function pg_log_clear_allowed($mass_deletion, $role)
{
    if ($mass_deletion == true) {
        return true;
    }

    return ($role !== null) && ((int) $role < 1);
}

/**
 * A log screen's search term from the request: made valid UTF-8, trimmed
 * and cut to $max characters. A byte that is no UTF-8 character becomes '?'
 * and the cut counts characters, so no letter is split: h() prints an
 * invalid string as an empty box, json_encode() refuses it and the search's
 * /u split finds no word in it, so the rows went unfiltered.
 *
 * @param mixed $value The request value; an array or null is no term.
 * @param int   $max   The most characters kept.
 * @return string
 */
function pg_log_search_term($value, $max = 200)
{
    if (!is_scalar($value)) {
        return '';
    }

    $value = (string) $value;

    if (!mb_check_encoding($value, 'UTF-8')) {
        $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
    }

    return mb_substr(trim($value), 0, $max, 'UTF-8');
}
function get_number_of_contacts($contact_group, $require_email = false)
{
    $where_values = array();
    // if contact group is [None]
    if ($contact_group == '[' . lang('None') . ']') {
        $where = "WHERE (contacts_contact_groups_xref.contact_group_id IS NULL)";
        // else contact group is not [None]
    } else {
        $where = "WHERE (contacts_contact_groups_xref.contact_group_id = ?)";
        $where_values[] = (string) $contact_group;
    }
    if ($require_email == true) {
        $where .= " AND (opt_in != 0)

            AND (email_address != '')";
    }
    // get number of contacts in group
    $query = "SELECT count(contacts.id)

        FROM contacts

        LEFT JOIN contacts_contact_groups_xref ON contacts.id = contacts_contact_groups_xref.contact_id

        $where";
    $result = db_q($query, $where_values) or output_error(lang('Query failed.'));
    $row = mysqli_fetch_row($result);
    return $row[0];
}
function validate_date($date)
{
    // An ISO date (YYYY-MM-DD) is what an <input type="date"> posts, which
    // the designed checkout and cart screens use.
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', trim((string)$date), $iso) == 1) {
        return checkdate((int)$iso[2], (int)$iso[3], (int)$iso[1]);
    }

    // The whole value is the date in the site's day and month order; a
    // date found inside longer text ('5/5/20271') was stored with a wrong year.
    // '.' is a separator as '/', '-' and ',' are: '13.11.2026' is how a date
    // is typed in Turkish, and the date-and-time control reads it so too.
    if (is_scalar($date) && (preg_match('/^\s*(\d{1,2})[-,\/.](\d{1,2})[-,\/.](\d{4})\s*$/', (string) $date, $date_parts) == 1)) {
        $year = $date_parts[3];
        if (DATE_FORMAT == 'month_day') {
            $month = $date_parts[1];
            $day = $date_parts[2];
        } else {
            $month = $date_parts[2];
            $day = $date_parts[1];
        }
        // if date is valid (i.e. does the day exist for the month)
        if (checkdate((int) $month, (int) $day, (int) $year) == true) {
            return true;
        } else {
            return false;
        }
    } else {
        return false;
    }
}
/**
 * A date typed into a panel field as an ISO date (YYYY-MM-DD), '' when it
 * is no real date. Reads ISO itself and the site's day and month order
 * (DATE_FORMAT) with any of the separators people type: '/', '-', ',' and
 * '.', so the Turkish "31.12.2026" is read too. The year has four digits:
 * "31/12/27" stood for the year 0027. prepare_form_data_for_input() turns
 * an impossible date into text MySQL stores as 0000-00-00 or refuses in a
 * comparison; this gives '' for it instead.
 *
 * @param mixed $text the typed value
 * @return string
 */
function pg_date_input_iso($text)
{
    if (!is_scalar($text)) {
        return '';
    }

    $text = trim((string) $text);

    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $text, $parts)) {
        list(, $year, $month, $day) = $parts;
    } elseif (preg_match('/^(\d{1,2})\s*[-,\/.]\s*(\d{1,2})\s*[-,\/.]\s*(\d{4})$/', $text, $parts)) {
        $year = $parts[3];

        if (defined('DATE_FORMAT') && (DATE_FORMAT == 'month_day')) {
            list(, $month, $day) = $parts;
        } else {
            list(, $day, $month) = $parts;
        }
    } else {
        return '';
    }

    if (((int) $year < 1) || !checkdate((int) $month, (int) $day, (int) $year)) {
        return '';
    }

    return sprintf('%04d-%02d-%02d', $year, $month, $day);
}

/**
 * Whether the cell of a date column is a date of zeros only, which other
 * systems write where they have no date: 0, 00000000, 0000-00-00,
 * 00/00/0000, 00.00.0000, with or without a midnight after it (00:00, or
 * 00.00 as some countries write a time), and 00:00:00, which is how the sheet
 * reader gives a workbook's date cell that holds 0.
 * An importer reads it as an empty cell. Only for a cell known to be a date:
 * in any other column 0 is a number. An empty text is false. Pure.
 *
 * @param mixed $text
 * @return bool
 */
function pg_date_input_zero($text)
{
    return is_scalar($text) && (preg_match(
        '/^(?:0+'
        . '|0{1,4}\s*([-\/.,])\s*0{1,2}\s*\1\s*0{1,4}(?:(?:\s+|T)0{1,2}:00(?::00(?:\.0+)?)?(?:Z|[-+]00:?00)?|\s+0{1,2}\.00(?:\.00)?)?'
        . '|0{1,2}:00(?::00)?)$/D',
        trim((string) $text)
    ) === 1);
}

function validate_date_and_time($date_and_time)
{
    // An ISO date and time ('2026-10-26T17:00'), as an <input
    // type="datetime-local"> of a designed form or product form posts it.
    if (preg_match('/^\s*(\d{4}-\d{1,2}-\d{1,2})[T ](\d{1,2}:\d{2}(?::\d{2})?)\s*$/', (string)$date_and_time, $iso)) {
        return validate_date($iso[1]) && (pg_time_24_hour_parts($iso[2]) !== null);
    }
    $date_and_time_parts = explode(' ', (string)$date_and_time, 2) + array('', '');
    $date = $date_and_time_parts[0];
    $time = $date_and_time_parts[1];
    if ((validate_date($date) == true) && (validate_time($time) == true)) {
        return true;
    } else {
        return false;
    }
}
// The top-level domain is 2 to 63 letters (.istanbul, .digital) or an
// xn-- punycode label, the lengths a DNS label allows.
function validate_email_address($email_address)
{
    if (preg_match("/^([-!#\$%&'*+.\/0-9=?A-Z^_`a-z{|}~])+@([-!#\$%&'*+\/0-9=?A-Z^_`a-z{|}~]+\\.)+([a-zA-Z]{2,63}|xn--[a-zA-Z0-9-]{1,59})\$/i", $email_address) == 1) {
        return true;
    } else {
        return false;
    }
}
/**
 * The letters a refused e-mail address cannot be written with, each once, in
 * the order typed: "ı" for yıldız@example.com. '' when the address is valid,
 * when the text is not one address (a name, a sentence) or when something
 * other than a letter is wrong. The address is never changed: which letter
 * was meant is a guess. Pure.
 *
 * @param mixed $email_address
 * @return string
 */
function pg_email_address_refused_letters($email_address)
{
    if (!is_string($email_address)) {
        return '';
    }

    // Letters in the domain are written its other way, not refused.
    $email_address = pg_email_one_spelling(trim($email_address));

    if (!preg_match('/^[^\s@]+@[^\s@]+$/uD', $email_address) || validate_email_address($email_address)) {
        return '';
    }

    preg_match_all('/\p{L}\p{M}*/u', $email_address, $letters);

    return implode(', ', array_unique(preg_grep('/[^\x00-\x7F]/', $letters[0])));
}
/**
 * A form's own error sentence with those letters named after it, as HTML.
 * It comes back as it is when no letter is at fault, when it is empty or
 * when it names them already.
 *
 * @param string $message
 * @param mixed  $email_address what the field holds
 * @return string
 */
function pg_email_address_error_text($message, $email_address)
{
    $letters = ((string) $message === '') ? '' : pg_email_address_refused_letters($email_address);

    if ($letters === '') {
        return $message;
    }

    $named = lang(array('string' => 'Not allowed in an e-mail address: {var:1}', 'vars' => h($letters)));

    if (strpos($message, $named) !== false) {
        return $message;
    }

    return $message . (preg_match('/[.!?:]\s*$/D', $message) ? ' ' : '. ') . $named;
}
// Hour, minute and second of a 24-hour time (H:MM or HH:MM, seconds
// optional, as <input type="time"> posts it), or null when the text is not
// one. Surrounding white space is allowed, other text is not.
function pg_time_24_hour_parts($time)
{
    if (!is_string($time) || !preg_match('/^\s*([01]?\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?\s*$/', $time, $parts)) {
        return null;
    }

    return array((int) $parts[1], (int) $parts[2], isset($parts[3]) ? (int) $parts[3] : 0);
}
// A 12-hour time (with AM/PM) or a 24-hour time.
function validate_time($time)
{
    // Not a 12-hour time: valid only as a 24-hour time.
    if (preg_match('/(\d{1,2})(:\d{1,2})(:\d{1,2})? (AM|PM)/i', $time, $time_parts) == 0) {
        return pg_time_24_hour_parts($time) !== null;
    }
    $hour = $time_parts[1];
    $minute = str_replace(':', '', $time_parts[2]);
    // Seconds are optional; the group is empty when they were not given.
    $second = (isset($time_parts[3]) && $time_parts[3] !== '') ? str_replace(':', '', $time_parts[3]) : 0;
    // if format of time is not valid
    if (($hour == 0) || ($hour > 12) || ($minute > 59) || ($second > 59)) {
        return false;
    } else {
        return true;
    }
}
/**
 * The form_data row of a product form answer the designer cart widget saves
 * (cart_action.php), column => value. name is the field's name, as the
 * classic cart and the express order write it: View Order, Print order, the
 * orders CSV export and order completion read the answer's label from it.
 *
 * @param array  $field           the field's row: id, name
 * @param int    $order_id
 * @param int    $order_item_id
 * @param int    $quantity_number
 * @param string $data            the value as stored
 * @param string $type            the form_data type (standard, date, ...)
 * @return array
 */
function pg_product_form_answer_row(array $field, $order_id, $order_item_id, $quantity_number, $data, $type)
{
    return array(
        'form_id' => 0,
        'form_field_id' => (int) (isset($field['id']) ? $field['id'] : 0),
        'data' => (string) $data,
        'file_id' => 0,
        'order_id' => (int) $order_id,
        'order_item_id' => (int) $order_item_id,
        'quantity_number' => (int) $quantity_number,
        'name' => isset($field['name']) ? (string) $field['name'] : '',
        'type' => (string) $type,
        'ship_to_id' => 0,
    );
}

/**
 * SQL for the question a form_data answer was given to: the field's label,
 * '' when the field is gone. The caller aliases it.
 *
 * @return string
 */
function pg_form_data_label_sql()
{
    return "COALESCE((SELECT form_fields.label FROM form_fields"
        . " WHERE form_fields.id = form_data.form_field_id LIMIT 1), '')";
}

/**
 * What an answer is headed with on the staff's screens and papers: the
 * question as the customer read it, without a colon of its own; the field's
 * name in words when the field is gone or has no label. Plain text.
 *
 * @param string|null $label pg_form_data_label_sql()
 * @param string      $name  the stored name of the field
 * @return string
 */
function pg_form_answer_question($label, $name)
{
    $label = rtrim(trim((string) $label), ": \t");

    return ($label !== '') ? $label : ucfirst(str_replace('_', ' ', trim((string) $name)));
}

/**
 * SQL for a form_data answer's name: the stored name, or the field's name
 * when the stored one is empty (designer cart answers saved before the cart
 * wrote it), or '' when the field is gone. The caller aliases it.
 *
 * @return string
 */
function pg_form_data_name_sql()
{
    return "IF(form_data.name = '', COALESCE((SELECT form_fields.name FROM form_fields"
        . " WHERE form_fields.id = form_data.form_field_id LIMIT 1), ''), form_data.name)";
}

/**
 * The error a product form value gets when the designer cart widget posts
 * it (cart_action.php), as HTML; null when it passes. A date, a date and
 * time, an e-mail address or a time must be one, as the classic cart and
 * the express order hold them; a pick list, radio button or check box value
 * must be of the field's option list (pg_cf_option_value_error()). An empty
 * value passes: the required check is the checkout's.
 *
 * @param array $field         the field's row: type, label
 * @param mixed $value         the posted value, a string or a list
 * @param array $option_values the field's form_field_options values
 * @return string|null
 */
function pg_product_form_value_error(array $field, $value, array $option_values)
{
    $type = isset($field['type']) ? (string) $field['type'] : '';
    $label = h(isset($field['label']) ? (string) $field['label'] : '');
    $text = is_array($value) ? '' : trim((string) $value);

    if ($text !== '') {
        if (($type === 'date') && !validate_date($text)) {
            return lang(array('string' => 'Please enter a valid date for {var:1}', 'vars' => $label));
        }

        if (($type === 'date and time') && !validate_date_and_time($text)) {
            return lang(array('string' => 'Please enter a valid date &amp; time for {var:1}', 'vars' => $label));
        }

        if (($type === 'email address') && !validate_email_address($text)) {
            return pg_email_address_error_text(lang(array('string' => 'Please enter a valid e-mail address for {var:1}', 'vars' => $label)), $text);
        }

        if (($type === 'time') && !validate_time($text)) {
            return lang(array('string' => 'Please enter a valid time for {var:1}', 'vars' => $label));
        }
    }

    return pg_cf_option_value_error($field, $value, $option_values);
}
// A form processor's single-value fields, after liveform::add_fields_to_session().
// A text box, a hidden field or a radio button posts one string, but a hand-made
// request can post any of them as an array (name[]=x), and the escaping, string
// and validation functions the processors hand the value to stop the request on
// an array. Such a value counts as not given: the field is emptied, so a
// required field is reported missing and the form comes back as it would for an
// empty field. Fields whose control legitimately posts an array (a check box
// group, a multi-select) must not be listed. $empty is what the array is
// replaced with: null for a field that is read as a number, where '' would stop
// the arithmetic as the array did, and null reads as a field not posted at all.
function pg_liveform_single_values($liveform, $fields, $empty = '')
{
    foreach ($fields as $field) {
        // The value as stored: get_field_value() decrypts a card number first,
        // which an array cannot go through.
        $stored = $liveform->get_field($field);

        if (isset($stored['value']) && is_array($stored['value'])) {
            $liveform->assign_field_value($field, $empty);
        }
    }
}
// An HTML body as email() sends it: a base tag and whole addresses, when the
// body has no base tag of its own.
function prepare_page_for_email($html)
{
    // No hard wrap: email() sends through PHPMailer, which encodes a line
    // over 998 characters as quoted-printable; a cut wrap split words, URLs,
    // multibyte characters and inline scripts.
    return pg_mail_page_absolute_links($html, URL_SCHEME . HOSTNAME_SETTING);
}
// outputs the form's <select> product list for selecting a product
//
// A product in the Recycle Bin is not offered, except the one already chosen
// (see pg_catalog_bin_live_sql()), which is marked so.
function select_product($selected_value = '', $value_type = 'id')
{
    $keep_id = (($value_type === 'id') && is_scalar($selected_value)) ? (int) $selected_value : 0;
    $keep_binned = ($keep_id > 0) && pg_catalog_product_binned($keep_id);

    $query = "SELECT
            id,
            name,
            enabled,
            short_description,
            price
        FROM products
        WHERE 1 = 1" . pg_catalog_bin_live_sql('products', $keep_id) . "
        ORDER BY name";

    $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
    $output = '';

    while ($row = mysqli_fetch_assoc($result)) {
        // value_type can be 'id' or 'name'
        $value = ($value_type === 'name') ? $row['name'] : $row['id'];

        // Selected check.
        if ($value == $selected_value) {
            $selected = ' selected="selected"';
        } else {
            $selected = '';
        }

        $output_disabled_label = '';
        // Append a label when the product is disabled.
        if ($keep_binned && ((int) $row['id'] === $keep_id)) {
            $output_disabled_label = ' [' . lang('IN RECYCLE BIN') . ']';
        } elseif ($row['enabled'] == 0) {
            $output_disabled_label = ' [' . lang('DISABLED') . ']';
        }

        $output .= '<option value="' . h($value) . '"' . $selected . '>'
            . h(pg_product_pair_name($row['name'], $row['short_description']))
            . ' (' . prepare_amount($row['price'] / 100) . ')'
            . $output_disabled_label
            . '</option>';
    }

    return $output;
}



// get an array of products for pick lists
//
// Products in the Recycle Bin are left out, except $keep_id: the product the
// record being edited already points at (see pg_catalog_bin_live_sql()).
function get_product_options($include_blank_option = true, $keep_id = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_choice_search.php');
    $product_options = array();
    if ($include_blank_option) {
        $product_options['-' . lang(array('string' => 'Select {var:1}', 'vars' => array(lang('product')))) . '-'] = '';
    }
    // A posted value can be anything; only a whole id is kept.
    $keep_id = is_scalar($keep_id) ? (int) $keep_id : 0;
    $keep_binned = ($keep_id > 0) && pg_catalog_product_binned($keep_id);
    // get all products
    $query = "SELECT
            id,
            name,
            enabled,
            short_description,
            price
        FROM products
        WHERE 1 = 1" . pg_catalog_bin_live_sql('products', $keep_id) . "
        ORDER BY name ASC";
    $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
    // loop through each product in order to add it to array
    while ($row = mysqli_fetch_assoc($result)) {
        $product_options[pg_product_choice_label($row, $keep_binned && ((int) $row['id'] === $keep_id))] = $row['id'];
    }
    return $product_options;
}
/**
 * The recipients a shopper picks from, label => value.
 *
 * @param bool $escaped true for a liveform select, which prints both raw;
 *                      false for a drawer that escapes them itself: a name
 *                      escaped twice is posted as another name and opens a
 *                      second recipient
 * @return array
 */
function get_recipient_options($escaped = true)
{
    $recipient_options = array();
    $recipient_options[''] = '';
    // The array is label => value; both sides are the translated name, so the
    // list does not show the English word and does not offer the buyer twice
    // once the name is in the session as well.
    $recipient_options[lang('myself')] = lang('myself');

    // if it has not been done already, add recipients to session
    initialize_recipients();
    // if there is at least one recipient stored in session
    if (isset($_SESSION['ecommerce']['recipients']) == true) {
        // loop through all recipients to build recipient options
        foreach ($_SESSION['ecommerce']['recipients'] as $recipient) {
            $value = $escaped ? h($recipient) : (string) $recipient;
            $recipient_options[$value] = $value;
        }
    }
    $recipient_options[lang('- add name below -')] = lang('- add name below -');

    return $recipient_options;
}
/**
 * The options of a single country select: each country named and ordered
 * in the current language (pg_geo_country_label()), its id as the value.
 * The given country is selected, else the default selected one.
 *
 * @param int|string $country_id
 * @return string  HTML
 */
function select_country($country_id = '')
{
    $rows = array();

    $result = mysqli_query(db::$con, "SELECT id, name, code, default_selected FROM countries") or output_error(lang('Query failed.'));

    while ($row = mysqli_fetch_assoc($result)) {
        $row['label'] = pg_geo_country_label($row['name'], $row['code']);
        $rows[] = $row;
    }

    return pg_country_select_options(pg_geo_sort_by_label(pg_geo_label_disambiguate($rows)), $country_id);
}

/**
 * The option tags of select_country() from rows with 'id', 'label' and
 * 'default_selected', in the order given. A country id that matches no row
 * (the country was deleted) gets an empty, selected "Select a country"
 * option first, so the browser does not select the first country instead.
 *
 * @param array      $rows
 * @param int|string $country_id The selected country; '' selects the default one
 * @return string  HTML
 */
function pg_country_select_options($rows, $country_id = '')
{
    $output = '';
    $matched = false;

    foreach ($rows as $row) {
        $match = ((string) $row['id'] === (string) $country_id);
        $matched = $matched || $match;
        $selected = ($match || (($row['default_selected'] == 1) && ((string) $country_id === '')))
            ? ' selected="selected"'
            : '';
        $output .= '<option value="' . h($row['id']) . '"' . $selected . '>' . h($row['label']) . '</option>';
    }

    if (!$matched && ((string) $country_id !== '')) {
        $output = '<option value="" selected="selected">' . h(lang('Select a country')) . '</option>' . $output;
    }

    return $output;
}
// outputs the options for a drop-down selection field for selecting a referral source
function select_referral_source($referral_source_code = '')
{
    // only ever appended to below, so it has to start out empty
    $output = '';

    $query = "SELECT name, code FROM referral_sources ORDER BY sort_order, name";
    $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) {
        if (($referral_source_code) && ($row['code'] == $referral_source_code)) {
            $selected = ' selected="selected"';
        } else {
            $selected = '';
        }
        $output .= '<option value="' . $row['code'] . '"' . $selected . '>' . h($row['name']) . '</option>';
    }
    return $output;
}
// output options for drop-down selection for selecting an offer rule
function select_offer_rule($offer_rule_id = '')
{
    // only ever appended to below, so it has to start out empty
    $output = '';

    // get offer rule
    $query = "SELECT id, name FROM offer_rules ORDER BY name";
    $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) {
        if ($row['id'] == $offer_rule_id) {
            $selected = ' selected="selected"';
        } else {
            $selected = '';
        }
        $output .= '<option value="' . $row['id'] . '"' . $selected . '>' . $row['name'] . '</option>';
    }
    return $output;
}
// output options for drop-down selection for selecting an offer action type
function select_offer_action_type($offer_action_type = '')
{
    // Only the case matching the current type sets its own variable below, but all of them are
    // read when the option list is built, so they all have to start out empty.
    $order_discount_status = '';
    $product_discount_status = '';
    $add_product_status = '';
    $shipping_discount_status = '';

    switch ($offer_action_type) {
        case 'discount order':
            $order_discount_status = ' selected="selected"';
            break;
        case 'discount product':
            $product_discount_status = ' selected="selected"';
            break;
        case 'add product':
            $add_product_status = ' selected="selected"';
            break;
        case 'discount shipping':
            $shipping_discount_status = ' selected="selected"';
            break;
    }
    $output_discount_shipping_option = '';
    // if shipping is on, then prepare to output discount shipping option
    if (ECOMMERCE_SHIPPING == true) {
        $output_discount_shipping_option = '<option value="discount shipping"' . $shipping_discount_status . '>' . lang('Discount Shipping') . '</option>';
    }
    return '<option value="discount order"' . $order_discount_status . '>' . lang('Discount Order') . '</option>

        <option value="discount product"' . $product_discount_status . '>' . lang('Discount Product') . '</option>

        <option value="add product"' . $add_product_status . '>' . lang('Add Product') . '</option>

        ' . $output_discount_shipping_option;
}
// output options for drop-down selection for selecting a field type
function select_field_type($field_type = '', $form_type = 'custom')
{
    $text_box_status = '';
    $text_area_status = '';
    $pick_list_status = '';
    $radio_button_status = '';
    $check_box_status = '';
    $file_upload_status = '';
    $date_status = '';
    $date_and_time_status = '';
    $email_address_status = '';
    $information_status = '';
    $time_status = '';
    $signature_status = '';

    switch ($field_type) {
        case 'text box':
            $text_box_status = ' selected="selected"';
            break;
        case 'text area':
            $text_area_status = ' selected="selected"';
            break;
        case 'pick list':
            $pick_list_status = ' selected="selected"';
            break;
        case 'radio button':
            $radio_button_status = ' selected="selected"';
            break;
        case 'check box':
            $check_box_status = ' selected="selected"';
            break;
        case 'file upload':
            $file_upload_status = ' selected="selected"';
            break;
        case 'date':
            $date_status = ' selected="selected"';
            break;
        case 'date and time':
            $date_and_time_status = ' selected="selected"';
            break;
        case 'email address':
            $email_address_status = ' selected="selected"';
            break;
        case 'information':
            $information_status = ' selected="selected"';
            break;
        case 'time':
            $time_status = ' selected="selected"';
            break;
        case 'signature':
            $signature_status = ' selected="selected"';
            break;
    }
    $output_file_upload_field_option = '';
    // A custom form, a product form and a variant set's form template take a
    // file; a shipping or billing form does not.
    if (in_array($form_type, array('custom', 'product', 'product_group'), true)) {
        $output_file_upload_field_option = '<option value="file upload"' . $file_upload_status . '>' . lang('File Upload') . '</option>';
    }
    // Custom forms only, and only where the database can store the value. A
    // screen that offers a type the column does not have would save a text box
    // and say nothing, and the person would find that out after someone signed.
    $output_signature_field_option = '';

    if (($form_type == 'custom') && function_exists('pg_signature_ready') && pg_signature_ready()) {
        $output_signature_field_option = '<option value="signature"' . $signature_status . '>' . lang('Signature') . '</option>';
    }
    $output = '
        <optgroup label="' . lang('Standard') . '">
            <option value="text box"' . $text_box_status . '>' . lang('Text Box') . '</option>
            <option value="text area"' . $text_area_status . '>' . lang('Text Area') . '</option>
            <option value="pick list"' . $pick_list_status . '>' . lang('Pick List') . '</option>
            <option value="radio button"' . $radio_button_status . '>' . lang('Radio Button') . '</option>
            <option value="check box"' . $check_box_status . '>' . lang('Check Box') . '</option>
            ' . $output_file_upload_field_option . '
        </optgroup>
        <optgroup label="' . lang('Special') . '">
            <option value="date"' . $date_status . '>' . lang('Date') . '</option>
            <option value="date and time"' . $date_and_time_status . '>' . lang('Date & Time') . '</option>
            <option value="email address"' . $email_address_status . '>' . lang('E-mail Address') . '</option>
            <option value="information"' . $information_status . '>' . lang('Information') . '</option>
            <option value="time"' . $time_status . '>' . lang('Time') . '</option>
            ' . $output_signature_field_option . '
        </optgroup>';
    return $output;
}
// output options for drop-down selection for selecting a field's position
function select_field_position($position, $field_id, $page_or_product_id, $page_type, $form_type)
{
    if ($form_type == 'product') {
        $form_fields_identifier_column = 'product_id';
    } elseif ($form_type == 'product_group') {
        // 2026.4: a variant set's form template.
        $form_fields_identifier_column = 'product_group_id';
    } else {
        $form_fields_identifier_column = 'page_id';
    }
    // Prepare sql filter in order to get correct fields
    $form_type_filter = "form_fields." . $form_fields_identifier_column . " = ?";
    $form_type_values = array((string) $page_or_product_id);
    // If the page type is express order then we need to add an extra filter for the form type
    if ($page_type == 'express order') {
        $form_type_filter .= " AND form_fields.form_type = ?";
        $form_type_values[] = (string) $form_type;
    }
    // Pinning form_type is mandatory for a template, not optional as it is
    // elsewhere: the copies generated from a template carry the same
    // product_group_id, so filtering on that column alone returns the template
    // AND every product's copy of it.
    if ($form_type == 'product_group') {
        $form_type_filter .= " AND form_fields.form_type = 'product_group'";
    }
    if ($position == 'top') {
        $top_selected = ' selected="selected"';
    } else {
        $top_selected = '';
    }
    $output = '<option value="top"' . $top_selected . '>' . lang('Top') . '</option>';
    // get all fields
    $query = "SELECT
                id,
                name
             FROM form_fields
             WHERE $form_type_filter
             ORDER BY sort_order";
    $result = db_q($query, $form_type_values) or output_error(lang('Query failed.'));
    while ($row = mysqli_fetch_assoc($result)) {
        if ($row['id'] != $field_id) {
            if ($row['id'] == $position) {
                $selected = ' selected="selected"';
            } else {
                $selected = '';
            }
            $output .= '<option value="' . $row['id'] . '"' . $selected . '>' . lang(array('string' => 'Below {var:1}', 'vars' => h($row['name']))) . '</option>';
        }
    }
    return $output;
}
// output options for drop-down selection for selecting a contact field
function select_contact_field($selected_contact_field = '')
{
    // only ever appended to below, so it has to start out empty
    $output = '';

    $contact_fields = array();
    $contact_fields[] = array(
        'value' => 'salutation',
        'name' => lang('Salutation')
    );
    $contact_fields[] = array(
        'value' => 'first_name',
        'name' => lang('First Name')
    );
    $contact_fields[] = array(
        'value' => 'last_name',
        'name' => lang('Last Name')
    );
    $contact_fields[] = array(
        'value' => 'suffix',
        'name' => lang('Suffix')
    );
    $contact_fields[] = array(
        'value' => 'nickname',
        'name' => lang('Nickname')
    );
    $contact_fields[] = array(
        'value' => 'image',
        'name' => lang('Image')
    );
    $contact_fields[] = array(
        'value' => 'company',
        'name' => lang('Company')
    );
    $contact_fields[] = array(
        'value' => 'title',
        'name' => lang('Job Title')
    );
    $contact_fields[] = array(
        'value' => 'department',
        'name' => lang('Department')
    );
    $contact_fields[] = array(
        'value' => 'office_location',
        'name' => lang('Office Location')
    );
    $contact_fields[] = array(
        'value' => 'business_address_1',
        'name' => lang('Business Address') . ' 1'
    );
    $contact_fields[] = array(
        'value' => 'business_address_2',
        'name' => lang('Business Address') . ' 2'
    );
    $contact_fields[] = array(
        'value' => 'business_city',
        'name' => lang('Business City')
    );
    $contact_fields[] = array(
        'value' => 'business_state',
        'name' => lang('Business State')
    );
    $contact_fields[] = array(
        'value' => 'business_zip_code',
        'name' => lang('Business Zip Code')
    );
    $contact_fields[] = array(
        'value' => 'business_country',
        'name' => lang('Business Country')
    );
    $contact_fields[] = array(
        'value' => 'business_phone',
        'name' => lang('Business Phone')
    );
    $contact_fields[] = array(
        'value' => 'business_fax',
        'name' => lang('Business Fax')
    );
    $contact_fields[] = array(
        'value' => 'home_address_1',
        'name' => lang('Home Address') . ' 1'
    );
    $contact_fields[] = array(
        'value' => 'home_address_2',
        'name' => lang('Home Address') . ' 2'
    );
    $contact_fields[] = array(
        'value' => 'home_city',
        'name' => lang('Home City')
    );
    $contact_fields[] = array(
        'value' => 'home_state',
        'name' => lang('Home State')
    );
    $contact_fields[] = array(
        'value' => 'home_zip_code',
        'name' => lang('Home Zip Code')
    );
    $contact_fields[] = array(
        'value' => 'home_country',
        'name' => lang('Home Country')
    );
    $contact_fields[] = array(
        'value' => 'home_phone',
        'name' => lang('Home Phone')
    );
    $contact_fields[] = array(
        'value' => 'home_fax',
        'name' => lang('Home Fax')
    );
    $contact_fields[] = array(
        'value' => 'mobile_phone',
        'name' => lang('Mobile Phone')
    );
    $contact_fields[] = array(
        'value' => 'email_address',
        'name' => lang('E-mail Address')
    );
    $contact_fields[] = array(
        'value' => 'website',
        'name' => lang('Website')
    );
    $contact_fields[] = array(
        'value' => 'lead_source',
        'name' => lang('Lead Source')
    );
    $contact_fields[] = array(
        'value' => 'opt_in',
        'name' => lang('Opt-In')
    );
    // The SMS marketing answer: no contacts column holds it, it is written
    // to the consent log (pg_cf_contact_column()).
    $contact_fields[] = array(
        'value' => 'opt_in_sms',
        'name' => lang('SMS Opt-In')
    );
    $contact_fields[] = array(
        'value' => 'description',
        'name' => lang('Description')
    );
    $contact_fields[] = array(
        'value' => 'affiliate_name',
        'name' => lang('Affiliate Name')
    );
    foreach ($contact_fields as $contact_field) {
        // if this contact field is the selected contact field, select this option
        if ($contact_field['value'] == $selected_contact_field) {
            $selected = ' selected="selected"';
        } else {
            $selected = '';
        }
        $output .= '<option value="' . $contact_field['value'] . '"' . $selected . '>' . $contact_field['name'] . '</option>';
    }
    return $output;
}
// Gets the number of users who have access to the control panel to edit something.
// The $exception_user_id is used by the edit user screen to ignore the current
// user that is being edited when figuring out the number of edit users.
function get_number_of_edit_users($exception_user_id = 0)
{
    // Get all editors that we can figure out by just looking at the user table.
    $sql_calendars = "";
    if (CALENDARS) {
        $sql_calendars = "OR (user_manage_calendars = 'yes')";
    }
    $sql_ecommerce = "";
    if (ECOMMERCE) {
        $sql_offline_payment = "";
        if (ECOMMERCE_OFFLINE_PAYMENT) {
            $sql_offline_payment = "OR (user_set_offline_payment = '1')";
        }
        $sql_ecommerce = "OR (user_manage_ecommerce = 'yes')
            OR (manage_ecommerce_reports = '1')
            $sql_offline_payment";
    }
    $general_editors = db_values("SELECT user_id FROM user
        WHERE
            (user_role < 3)
            $sql_calendars
            OR (user_manage_visitors = 'yes')
            OR (user_manage_contacts = 'yes')
            OR (user_manage_emails = 'yes')
            $sql_ecommerce");
    // Get other types of editors that we need to check other tables for.
    $folder_editors = db_values("SELECT DISTINCT(aclfolder_user) FROM aclfolder

        LEFT JOIN user ON aclfolder.aclfolder_user = user.user_id

        WHERE (aclfolder.aclfolder_rights = '2') AND (user.user_role = '3')");
    $common_region_editors = db_values("SELECT DISTINCT(users_common_regions_xref.user_id)
        FROM users_common_regions_xref
        LEFT JOIN user ON users_common_regions_xref.user_id = user.user_id
        WHERE user.user_role = '3'");
    $menu_editors = db_values("SELECT DISTINCT(users_menus_xref.user_id)
        FROM users_menus_xref
        LEFT JOIN user ON users_menus_xref.user_id = user.user_id
        WHERE user.user_role = '3'");
    $ad_region_editors = array();
    if (ADS) {
        $ad_region_editors = db_values("SELECT DISTINCT(users_ad_regions_xref.user_id)
            FROM users_ad_regions_xref
            LEFT JOIN user ON users_ad_regions_xref.user_id = user.user_id
            WHERE user.user_role = '3'");
    }
    // Combine all the different types of editors into one array so we can remove duplicates and count.
    $editors = array_merge($general_editors, $folder_editors, $common_region_editors, $menu_editors, $ad_region_editors);
    // Remove duplicate users from the array, so we can get an accurate unique count.
    $editors = array_unique($editors);
    // If there is an exception user (i.e. user being edited), then remove it from the array,
    // because we don't want to count it.
    if ($exception_user_id) {
        if (($key = array_search($exception_user_id, $editors)) !== false) {
            unset($editors[$key]);
        }
    }
    // Return the total number of editors.
    return count($editors);
}
function logout()
{
    $username = isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '';
    $logged_in_as_different_user = isset($_SESSION['software']['logged_in_as_different_user'])
        ? $_SESSION['software']['logged_in_as_different_user'] : false;

    // Revoke this browser's remember-me token in the database before the session
    // goes, so a copied cookie cannot outlive the logout: the token the session
    // is bound to, whether or not the cookie still arrives, and the cookie's
    // own when its validator verifies (pg_logout_token_plan()). Not the
    // operator's after "log in as": that cookie is kept below so the operator
    // is signed back in under their own account.
    $auth_cookie = pg_sign_in_cookie();
    $auth_tables = pg_auth_tokens_table_exists();
    $auth_plan = pg_logout_token_plan(
        (string) strtok($auth_cookie, ':'),
        (($auth_cookie !== '') && ($logged_in_as_different_user == false) && $auth_tables) ? (int) pg_auth_token_verify($auth_cookie) : 0,
        (string) ($_SESSION['software']['auth_selector'] ?? ''),
        (int) ($_SESSION['software']['auth_user_id'] ?? 0),
        (int) ($_SESSION['sessionuserid'] ?? 0),
        ($logged_in_as_different_user != false));

    if ($auth_tables) {
        foreach ($auth_plan['revoke'] as $auth_selector) {
            pg_auth_token_revoke($auth_selector);
        }
    }

    session_unset();
    session_destroy();
    // Panel pages may sit in the browser's back/forward cache (private,
    // no-cache, pg_panel_cache_headers()); the sign-out answer drops them.
    pg_session_end_clear_cache();
    // If the user was not logged in as a different user, then also clear the
    // remember me cookie. We don't clear it when logged in as a different user,
    // so the user can automatically log back in under their own account now,
    // unless the cookie held the left account's own token, revoked above.
    if ($auth_plan['clear_cookie']) {
        pg_sign_in_cookie_clear();
    }
    // remove the device type cookie, so if this visitor is a control panel user that was just previewing
    // mobile then the mobile site will not appear by default in their desktop web browser the next time
    // the visitor visits the site
    setcookie('software[device_type]', '', time() - 1000, '/');
    unset($_COOKIE['software']['device_type']);
    // if user was logged in
    if ($username) {
        log_activity(pg_log_lang(array('string' => 'user logged out')), $username);
        // else there was no user to logout
    } else {
        output_error(lang('You are not logged in.'));
    }
}
function select_month($month)
{
    $output = '';
    $months = array();
    $months[] = array(
        'name' => lang('January'),
        'value' => '01'
    );
    $months[] = array(
        'name' => lang('February'),
        'value' => '02'
    );
    $months[] = array(
        'name' => lang('March'),
        'value' => '03'
    );
    $months[] = array(
        'name' => lang('April'),
        'value' => '04'
    );
    $months[] = array(
        'name' => lang('May'),
        'value' => '05'
    );
    $months[] = array(
        'name' => lang('June'),
        'value' => '06'
    );
    $months[] = array(
        'name' => lang('July'),
        'value' => '07'
    );
    $months[] = array(
        'name' => lang('August'),
        'value' => '08'
    );
    $months[] = array(
        'name' => lang('September'),
        'value' => '09'
    );
    $months[] = array(
        'name' => lang('October'),
        'value' => '10'
    );
    $months[] = array(
        'name' => lang('November'),
        'value' => '11'
    );
    $months[] = array(
        'name' => lang('December'),
        'value' => '12'
    );
    foreach ($months as $key => $value) {
        // if this month is the selected month, select this option
        if ($months[$key]['value'] == $month) {
            $selected = ' selected="selected"';
        } else {
            $selected = '';
        }
        $output .= '<option value="' . $months[$key]['value'] . '"' . $selected . '>' . $months[$key]['name'] . '</option>';
    }
    return $output;
}
function select_day($day)
{
    $output = '';
    $days = array();
    $days[] = array(
        'name' => '1',
        'value' => '01'
    );
    $days[] = array(
        'name' => '2',
        'value' => '02'
    );
    $days[] = array(
        'name' => '3',
        'value' => '03'
    );
    $days[] = array(
        'name' => '4',
        'value' => '04'
    );
    $days[] = array(
        'name' => '5',
        'value' => '05'
    );
    $days[] = array(
        'name' => '6',
        'value' => '06'
    );
    $days[] = array(
        'name' => '7',
        'value' => '07'
    );
    $days[] = array(
        'name' => '8',
        'value' => '08'
    );
    $days[] = array(
        'name' => '9',
        'value' => '09'
    );
    $days[] = array(
        'name' => '10',
        'value' => '10'
    );
    $days[] = array(
        'name' => '11',
        'value' => '11'
    );
    $days[] = array(
        'name' => '12',
        'value' => '12'
    );
    $days[] = array(
        'name' => '13',
        'value' => '13'
    );
    $days[] = array(
        'name' => '14',
        'value' => '14'
    );
    $days[] = array(
        'name' => '15',
        'value' => '15'
    );
    $days[] = array(
        'name' => '16',
        'value' => '16'
    );
    $days[] = array(
        'name' => '17',
        'value' => '17'
    );
    $days[] = array(
        'name' => '18',
        'value' => '18'
    );
    $days[] = array(
        'name' => '19',
        'value' => '19'
    );
    $days[] = array(
        'name' => '20',
        'value' => '20'
    );
    $days[] = array(
        'name' => '21',
        'value' => '21'
    );
    $days[] = array(
        'name' => '22',
        'value' => '22'
    );
    $days[] = array(
        'name' => '23',
        'value' => '23'
    );
    $days[] = array(
        'name' => '24',
        'value' => '24'
    );
    $days[] = array(
        'name' => '25',
        'value' => '25'
    );
    $days[] = array(
        'name' => '26',
        'value' => '26'
    );
    $days[] = array(
        'name' => '27',
        'value' => '27'
    );
    $days[] = array(
        'name' => '28',
        'value' => '28'
    );
    $days[] = array(
        'name' => '29',
        'value' => '29'
    );
    $days[] = array(
        'name' => '30',
        'value' => '30'
    );
    $days[] = array(
        'name' => '31',
        'value' => '31'
    );
    foreach ($days as $key => $value) {
        // if this day is the selected day, select this option
        if ($days[$key]['value'] == $day) {
            $selected = ' selected="selected"';
        } else {
            $selected = '';
        }
        $output .= '<option value="' . $days[$key]['value'] . '"' . $selected . '>' . $days[$key]['name'] . '</option>';
    }
    return $output;
}
function select_year($years, $year)
{
    // only ever appended to below, so it has to start out empty
    $output = '';

    foreach ($years as $value) {
        // if this year is the selected year, select this option
        if ($value == $year) {
            $selected = ' selected="selected"';
        } else {
            $selected = '';
        }
        $output .= '<option value="' . $value . '"' . $selected . '>' . $value . '</option>';
    }
    return $output;
}
// output options for drop-down selection for selecting a user's role
function select_user_role($selected_user_role, $parent_user_role)
{
    $user_roles = array();
    // if parent user is an administrator then prepare certain roles for picklist
    if ($parent_user_role == 0) {
        $user_roles[] = array(
            'value' => '0',
            'name' => lang('Administrator')
        );
        $user_roles[] = array(
            'value' => '1',
            'name' => lang('Designer')
        );
    }
    $user_roles[] = array(
        'value' => '2',
        'name' => lang('Manager')
    );
    $user_roles[] = array(
        'value' => '3',
        'name' => lang('User')
    );
    $output = '';
    foreach ($user_roles as $user_role) {
        // if this user role is the selected user role, select this option
        if ($user_role['value'] == $selected_user_role) {
            $selected = ' selected="selected"';
        } else {
            $selected = '';
        }
        $output .= '<option value="' . $user_role['value'] . '"' . $selected . '>' . $user_role['name'] . '</option>';
    }
    return $output;
}
/**
 * The contact groups by name, each with whether a pick list offers it: the
 * groups the user may use (pg_contact_form_groups()), every group with no
 * user or above the user role. The rights are one read for the whole list.
 *
 * A form that draws several lists of the groups reads them once with this and
 * hands them to select_contact_group().
 *
 * @param array|string $user The signed-in user (validate_user()), empty to
 *                           offer every group
 * @return array[] id, name and offered (bool)
 */
function pg_contact_group_choices($user = '')
{
    $open = null;

    if ($user && ($user['role'] >= 3)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');
        $open = array_flip(array_map('intval', array_column(pg_contact_form_groups($user), 'id')));
    }

    $choices = array();
    $result = mysqli_query(db::$con, "SELECT id, name FROM contact_groups ORDER BY name") or output_error(lang('Query failed.'));

    while ($row = mysqli_fetch_assoc($result)) {
        $row['offered'] = ($open === null) || isset($open[(int) $row['id']]);
        $choices[] = $row;
    }

    return $choices;
}
/**
 * The options of a contact group pick list: the groups the user has access to
 * and the group chosen now.
 *
 * @param int|string   $contact_group_id The group chosen now
 * @param array|string $user             The signed-in user, empty to offer
 *                                       every group
 * @param array|null   $choices          pg_contact_group_choices() of the same
 *                                       user, when the form draws several lists
 * @return string
 */
function select_contact_group($contact_group_id = '', $user = '', $choices = null)
{
    $output = '';

    if ($choices === null) {
        $choices = pg_contact_group_choices($user);
    }

    foreach ($choices as $choice) {
        $selected = ($choice['id'] == $contact_group_id) ? ' selected="selected"' : '';

        if ($selected || $choice['offered']) {
            $output .= '<option value="' . $choice['id'] . '"' . $selected . '>' . h($choice['name']) . '</option>';
        }
    }

    return $output;
}
// Prepare options for a pick list of offers.
function select_offer($offer_id = '')
{
    // Get all offers.
    $offers = db_items("SELECT

            id,

            code,

            description,

            status

        FROM offers

        ORDER BY code ASC");
    $output = '';
    // Loop through offers in order to prepare options.
    foreach ($offers as $offer) {
        // If the user has access to commerce or this is the selected offer, then output it.
        if (USER_MANAGE_ECOMMERCE || ($offer['id'] == $offer_id)) {
            $selected = '';
            // If this offer is the selected offer, then select it by default.
            if ($offer['id'] == $offer_id) {
                $selected = ' selected="selected"';
            }
            // Start the label with the offer code.
            $output_label = h($offer['code']);
            // If there is a description, then add it to the label.
            if ($offer['description'] != '') {
                $output_label .= ' - ';
                // Truncate the raw description to 50 characters, then escape it,
                // so the cut never splits an entity.
                $description = $offer['description'];
                if (mb_strlen($description) > 50) {
                    $description = mb_substr($description, 0, 50) . '...';
                }
                $output_label .= h($description);
            }
            // A key code or grant for an offer that is not enabled never
            // applies, so the offer is marked rather than picked unknowingly.
            if ($offer['status'] !== 'enabled') {
                $output_label .= ' [' . lang('DISABLED') . ']';
            }
            $output .= '<option value="' . $offer['id'] . '"' . $selected . '>' . $output_label . '</option>';
        }
    }
    return $output;
}
function get_page_type_properties($page_id, $page_type, $collection = '')
{
    $page_type_table_name = str_replace(' ', '_', $page_type) . '_pages';
    $sql_collection = '';
    // If this is a form list or item view, then deal with collection.
    if ($page_type == 'form list view' or $page_type == 'form item view') {
        // If the collection was not passed, then assume A collection.
        if (!$collection) {
            $collection = 'a';
        }
        $sql_collection = "AND (collection = '$collection')";
    }
    return db_item("SELECT *

        FROM $page_type_table_name

        WHERE

            (page_id = '" . e($page_id) . "')

            $sql_collection");
}
function check_for_page_type_properties($page_type)
{
    if (($page_type == 'email a friend') || ($page_type == 'folder view') || ($page_type == 'photo gallery') || ($page_type == 'search results') || ($page_type == 'custom form') || ($page_type == 'custom form confirmation') || ($page_type == 'form list view') || ($page_type == 'form item view') || ($page_type == 'form view directory') || ($page_type == 'calendar view') || ($page_type == 'calendar event view') || ($page_type == 'catalog') || ($page_type == 'catalog detail') || ($page_type == 'express order') || ($page_type == 'order form') || ($page_type == 'shopping cart') || ($page_type == 'shipping address and arrival') || ($page_type == 'shipping method') || ($page_type == 'billing information') || ($page_type == 'order preview') || ($page_type == 'order receipt') || ($page_type == 'affiliate sign up form') || ($page_type == 'update address book')) {
        return true;
    } else {
        return false;
    }
}
function create_or_update_page_type_record($page_type, $properties)
{
    $page_type_table_name = str_replace(' ', '_', $page_type) . '_pages';
    $sql_collection = "";
    $collection_values = array();
    // If this is a form list or item view, then deal with the collection.
    if ($page_type == 'form list view' or $page_type == 'form item view') {
        // If the collection is not set, then set to default collection A.
        if (empty($properties['collection'])) {
            $properties['collection'] = 'a';
        }

        // A row copied from another page or another site brings the order-by
        // fields as they stand there: only one of the list is written.
        if ($page_type == 'form list view') {
            foreach (array(1, 2, 3) as $number) {
                if (isset($properties['order_by_' . $number . '_standard_field'])) {
                    $properties['order_by_' . $number . '_standard_field'] = pg_form_list_view_order_field($properties['order_by_' . $number . '_standard_field'], $number == 1);
                }
            }
        }
        $sql_collection = "AND (collection = ?)";
        $collection_values[] = (string) $properties['collection'];
    }
    // check to see if there is already a page type record
    $query = "SELECT COUNT(*)

        FROM $page_type_table_name

        WHERE

            (page_id = ?)

            $sql_collection";
    $result = db_q($query, array_merge(array((string) $properties['page_id']), $collection_values)) or output_error(lang('Query failed.'));
    $row = mysqli_fetch_row($result);
    $number_of_records = $row[0];
    // if a record does not exist, create record
    if ($number_of_records == 0) {
        $count = 1;
        $columns = '';
        $placeholders = '';
        $insert_values = array();
        foreach ($properties as $field => $value) {
            $columns .= $field;
            $placeholders .= "?";
            $insert_values[] = (string) (isset($value) ? $value : '');
            if ($count < count($properties)) {
                $columns .= ', ';
                $placeholders .= ', ';
            }
            $count++;
        }
        $query = "INSERT INTO $page_type_table_name ($columns) VALUES ($placeholders)";
        $result = db_q($query, $insert_values) or output_error(lang('Query failed.'));
        // else a record exists, so update record
    } else {
        $count = 1;
        $sql_update = '';
        $update_values = array();
        foreach ($properties as $field => $value) {
            $sql_update .= "$field = ?";
            $update_values[] = (string) $value;
            if ($count < count($properties)) {
                $sql_update .= ', ';
            }
            $count++;
        }
        $query = "UPDATE $page_type_table_name

            SET $sql_update

            WHERE

                (page_id = ?)

                $sql_collection";
        $result = db_q($query, array_merge($update_values, array((string) $properties['page_id']), $collection_values)) or output_error(lang('Query failed.'));
    }
}
/**
 * Every page type, stored code => the name the panel shows for it.
 *
 * @return array
 */
function get_page_type_names()
{
    return array(
        'standard' => lang('Standard'),
        'change password' => lang('Change Password'),
        'set password' => lang('Set Password'),
        'email a friend' => lang('E-mail a Friend'),
        'error' => lang('Error'),
        'folder view' => lang('Folder View'),
        'forgot password' => lang('Forgot Password'),
        'login' => lang('Login'),
        'logout' => lang('Logout'),
        'photo gallery' => lang('Photo Gallery'),
        'membership confirmation' => lang('Membership Confirmation'),
        'membership entrance' => lang('Membership Entrance'),
        'my account' => lang('My Account'),
        'my account profile' => lang('My Account Profile'),
        'email preferences' => lang('E-mail Preferences'),
        'view order' => lang('View Order'),
        'update address book' => lang('Update Address Book'),
        'custom form' => lang('Custom Form'),
        'custom form confirmation' => lang('Custom Form Confirmation'),
        'form list view' => lang('Form List View'),
        'form item view' => lang('Form Item View'),
        'form view directory' => lang('Form View Directory'),
        'calendar view' => lang('Calendar View'),
        'calendar event view' => lang('Calendar Event View'),
        'catalog' => lang('Catalog'),
        'catalog detail' => lang('Catalog Detail'),
        'express order' => lang('Express Order'),
        'order form' => lang('Order Form'),
        'shopping cart' => lang('Shopping Cart'),
        'shipping address and arrival' => lang('Shipping Address & Arrival'),
        'shipping method' => lang('Shipping Method'),
        'billing information' => lang('Billing Information'),
        'order preview' => lang('Order Preview'),
        'order receipt' => lang('Order Receipt'),
        'registration confirmation' => lang('Registration Confirmation'),
        'registration entrance' => lang('Registration Entrance'),
        'search results' => lang('Search Results'),
        'affiliate sign up form' => lang('Affiliate Sign Up Form'),
        'affiliate sign up confirmation' => lang('Affiliate Sign Up Confirmation'),
        'affiliate welcome' => lang('Affiliate Welcome'),
    );
}

function get_page_type_name($page_type)
{
    $names = get_page_type_names();

    return isset($names[$page_type]) ? $names[$page_type] : null;
}

/**
 * The type a File Manager page item shows beside "Page": the panel-language
 * name of a non-standard type ('custom form' -> "Custom Form"), '' for a
 * standard page, and the stored code itself for a type no name is known for,
 * so the column is never drawn empty.
 *
 * @param  string $page_type stored page.page_type
 * @return string
 */
function pg_explorer_page_type_name($page_type)
{
    // Kept for the request: a long listing asks for every page.
    static $kept = array();

    $page_type = (string) $page_type;

    if (($page_type === '') || ($page_type === 'standard')) {
        return '';
    }

    if (!isset($kept[$page_type])) {
        $name = get_page_type_name($page_type);
        $kept[$page_type] = ($name !== null) ? $name : $page_type;
    }

    return $kept[$page_type];
}
/**
 * The stored name of a currency the store lists, '' for a blank code or a
 * currency it does not list (a marketplace order charged in another
 * currency, a currency deleted after the order).
 *
 * @param string $currency_code
 * @return string
 */
function get_currency_name_from_code($currency_code)
{
    if ((string) $currency_code === '') {
        return '';
    }

    $result = db_q("SELECT name FROM currencies WHERE code = ? ORDER BY id LIMIT 1", array((string) $currency_code));
    $row = $result ? mysqli_fetch_assoc($result) : null;

    return is_array($row) ? (string) $row['name'] : '';
}

/**
 * A currency as the order and visitor screens and reports name it: the
 * stored name in the panel language (pg_currency_label()) and the code,
 * "Euro (EUR)"; the code alone when the store does not list it; '' without
 * a code. Pure but for lang().
 *
 * @param string|null $name  get_currency_name_from_code()
 * @param string|null $code
 * @return string
 */
function pg_currency_name_and_code($name, $code)
{
    $code = trim((string) $code);

    if ($code === '') {
        return '';
    }

    $name = trim((string) $name);

    return ($name === '') ? $code : pg_currency_label($name) . ' (' . $code . ')';
}
// The classes of a member's badge: a theme colours a badge by the class made
// from its label. '' for no badge.
function pg_user_badge_class($label)
{
    return ((string) $label === '') ? '' : 'software_badge ' . get_class_name((string) $label);
}
function get_login_region_content($login_region_id)
{
    // if the user is not logged in then prepare header, possibly body with form, and footer
    if (isset($_SESSION['sessionusername']) == false) {
        // get information from the database
        $query = "SELECT 

                not_logged_in_header,

                login_form,

                not_logged_in_footer

            FROM login_regions

            WHERE id = ?";
        $result = db_q($query, array((string) $login_region_id)) or output_error(lang('Query failed.'));
        $row = mysqli_fetch_assoc($result);
        $login_region_header = $row['not_logged_in_header'];
        $login_form = $row['login_form'];
        $login_region_footer = $row['not_logged_in_footer'];
        // assume that the login region body should be blank, until we find out otherwise
        $login_region_body = '';
        // if the login form is enabled, then output it
        if ($login_form == 1) {
            $liveform = new liveform('login');
            // if software is in secure mode, then make sure that form is submitted to a secure URL
            if (URL_SCHEME == 'https://') {
                $action_url = 'https://' . HOSTNAME . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/index.php';
                // else software is not in secure mode, so just use relative URL
            } else {
                $action_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/index.php';
            }
            $output_remember_me = '';
            // if the remember me feature is enabled, then deal with it
            if (REMEMBER_ME == true) {
                // if the form has not been submitted yet and the visitor checked remember me during the last login,
                // then check the remember me check box by default
                if (($liveform->field_in_session('email') == false) && (isset($_COOKIE['software']['remember_me'])) && ($_COOKIE['software']['remember_me'] == 'true')) {
                    $liveform->assign_field_value('remember_me', '1');
                }
                $output_remember_me = '<div>' . $liveform->output_field(array(
                    'type' => 'checkbox',
                    'name' => 'remember_me',
                    'id' => 'remember_me',
                    'value' => '1',
                    'class' => 'software_input_checkbox'
                )) . '<label for="remember_me">' . lang('Remember Me') . '</label></div>';

            }
            $output_forgot_password_link = '';
            // if the forgot password link is enabled in the settings, output link
            if (FORGOT_PASSWORD_LINK == true) {
                // nofollow for the same reason as the add-comment sign-in link
                // in get_page_content.php: send_to carries the current page, so
                // every page that shows a sign-in form renders a different
                // forgot-password URL, and crawlers walk all of them. That is
                // the likeliest source of the crawler traffic seen on this
                // endpoint - and it sends them at the one page that answers by
                // sending an email.
                $output_forgot_password_link = '<div><a class="forgot_button" rel="nofollow" href="' . h(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/forgot_password.php', pg_visitor_return_url())) . '">' . lang('Forgot password?') . '</a></div>' . "\n";
            }
            // index.php takes an email address or a username in the "email"
            // field, so the field is plain text: type="email" made the
            // browser refuse a username before it was sent.
            $login_region_body = $liveform->output_errors() . '

                <form name="login" action="' . $action_url . '" method="post" style="margin: 0px;">

                    ' . get_token_field() . '

                    <input type="hidden" name="login_region" id="login_region" value="true" />

                    <input type="hidden" name="send_to" id="send_to" value="' . h(get_request_uri()) . '" />

                    <input type="hidden" name="require_cookies" value="true" />

                    <div class="username_label"><label for="email">' . lang('Email or username') . ':</label></div>

                    <div>' . $liveform->field(array(
                            'type' => 'text',
                            'id' => 'email',
                            'name' => 'email',
                            'class' => 'software_input_text',
                            'required' => 'true',
                            'autocomplete' => 'username',
                            'spellcheck' => 'false'
                        )) . '

                    </div>

                    <div class="password_label"><label for="password">' . lang('Password') . ':</label></div>

                    <div>' . $liveform->field(array(
                            'type' => 'password',
                            'id' => 'password',
                            'name' => 'password',
                            'class' => 'software_input_password',
                            'required' => 'true',
                            'autocomplete' => 'current-password',
                            'spellcheck' => 'false'
                        )) . '

                    </div>

                    ' . $output_remember_me . '
                    <div style="margin-top: .5em;">
                        <button type="submit" name="submit_login" value="Login" class="software_input_submit_primary login_button">' . lang('Login') . '</button>
                    </div>
                    ' . $output_forgot_password_link . '

                </form>';
            $liveform->remove();
        }
        // else the user is logged in, so prepare header, body with username, and footer
    } else {
        // get header and footer information from the datbase
        $query = "SELECT 

                logged_in_header,

                logged_in_footer

            FROM login_regions

            WHERE id = ?";
        $result = db_q($query, array((string) $login_region_id)) or output_error(lang('Query failed.'));
        $row = mysqli_fetch_assoc($result);
        $login_region_header = $row['logged_in_header'];
        $login_region_footer = $row['logged_in_footer'];
        $output_badge = '';
        // Get badge info for user.
        $query = "SELECT user_badge AS badge, user_badge_label AS badge_label FROM user WHERE " . pg_email_address_sql('user_username', $_SESSION['sessionusername']);
        $result = db_q($query, array()) or output_error(lang('Query failed.'));
        $row = mysqli_fetch_assoc($result);
        $badge = $row['badge'];
        $badge_label = $row['badge_label'];
        // If badge is enabled for user and there is a badge label, then output badge.
        if (($badge == 1) && (($badge_label != '') || (BADGE_LABEL != ''))) {
            // If the user's badge label is blank, then use default label.
            if ($badge_label == '') {
                $badge_label = BADGE_LABEL;
            }
            $output_badge = ' <span class="' . h(pg_user_badge_class($badge_label)) . '">' . h($badge_label) . '</span>';
        }
        $login_region_body = h($_SESSION['sessionusername']) . $output_badge;
    }
    $login_region_content = '<div class="software_login_region">

            ' . $login_region_header . '

            ' . $login_region_body . '

            ' . $login_region_footer . '

        </div>';
    return $login_region_content;
}
function get_salutation_options()
{
    // Label => stored value: the label is in the site's language, the value
    // stays the English abbreviation that orders and addresses keep.
    return array(
        '' => '',
        lang('Dr.') => 'Dr.',
        lang('Miss') => 'Miss',
        lang('Mr.') => 'Mr.',
        lang('Mrs.') => 'Mrs.',
        lang('Ms.') => 'Ms.',
        lang('Prof.') => 'Prof.',
        lang('Rev.') => 'Rev.'
    );
}
// A posted salutation as it is stored: one of the get_salutation_options()
// values, trimmed, else ''. The forms draw a pick list, but a post can carry
// any text, which would reach the order, the address book, the greetings and
// the order exports.
function pg_salutation_value($value)
{
    $value = is_string($value) ? trim($value) : '';

    return in_array($value, get_salutation_options(), true) ? $value : '';
}
// pg_salutation_value() on a liveform's salutation fields, for a handler
// that saves them; a field the post did not carry is left as it is.
function pg_liveform_salutation_values($liveform, $fields)
{
    foreach ($fields as $field) {
        $stored = $liveform->get_field($field);

        if (is_array($stored) && array_key_exists('value', $stored)) {
            $liveform->assign_field_value($field, pg_salutation_value($stored['value']));
        }
    }
}
function get_suffix_options()
{
    return array(
        '' => '',
        'I' => 'I',
        'II' => 'II',
        'III' => 'III',
        'IV' => 'IV',
        'Jr.' => 'Jr.',
        'Sr.' => 'Sr.'
    );
}
/**
 * The zones an address falls in, in the order they apply (owner, poll 29).
 * A zone "names" a state when it lists the state's country and the state;
 * it covers the whole country when it lists the country and none of that
 * country's states. A known state takes the zones that name it and, when
 * none does, the whole-country zones; no state, or one the site does not
 * know, takes the whole-country zones first, then the other zones of the
 * country. Within a level the oldest (lowest id) first. A zone that names a
 * state and not its country is not among $country_zones: it matches
 * nothing. Tax takes the first, shipping all of them. Pure.
 *
 * @param array $country_zones every zone that lists the country: its id =>
 *                             the ids of the country's states it lists
 * @param int   $state_id      the address's state among the country's
 *                             states, 0 for none or one not known
 * @return int[] zone ids
 */
function pg_zone_address_zones(array $country_zones, $state_id)
{
    $state_id = (int) $state_id;
    $zone_ids = array_map('intval', array_keys($country_zones));
    sort($zone_ids);

    $named = array();
    $whole = array();
    $other = array();

    foreach ($zone_ids as $zone_id) {
        $states = array_map('intval', (array) ($country_zones[$zone_id] ?? $country_zones[(string) $zone_id] ?? array()));

        if (!$states) {
            $whole[] = $zone_id;
        } else {
            $other[] = $zone_id;

            if (($state_id > 0) && in_array($state_id, $states, true)) {
                $named[] = $zone_id;
            }
        }
    }

    if ($state_id > 0) {
        return $named ? $named : $whole;
    }

    return array_merge($whole, $other);
}

/**
 * The zones an address falls in (pg_zone_address_zones()), read for tax
 * zones or for shipping zones: the zones that list the country, the states
 * of that country each of them lists, and the address's state among the
 * country's. A state code is unique only within its country (WA is
 * Washington and Western Australia), so the state is found in its country
 * and its links are read by its id.
 *
 * @param string $kind         'tax' for tax zones, 'shipping' for shipping zones
 * @param string $country_code
 * @param string $state_code
 * @return int[] zone ids, in the order they apply
 */
function pg_zone_address_zone_ids($kind, $country_code, $state_code)
{
    if ($kind === 'tax') {
        $countries_xref = 'tax_zones_countries_xref';
        $states_xref = 'tax_zones_states_xref';
        $column = 'tax_zone_id';
    } else {
        $countries_xref = 'zones_countries_xref';
        $states_xref = 'zones_states_xref';
        $column = 'zone_id';
    }

    $country_zones = array();
    $rows = db_q_rows("SELECT " . $countries_xref . "." . $column . " AS zone_id
        FROM " . $countries_xref . "
        INNER JOIN countries ON countries.id = " . $countries_xref . ".country_id
        WHERE countries.code = ?
        ORDER BY " . $countries_xref . "." . $column, array((string) $country_code));

    foreach ($rows as $row) {
        $country_zones[(int) $row['zone_id']] = array();
    }

    if (!$country_zones) {
        return array();
    }

    $rows = db_q_rows("SELECT id FROM countries WHERE code = ?", array((string) $country_code));

    // No row when the country code is not in the database.
    $country_id = isset($rows[0]['id']) ? (int) $rows[0]['id'] : 0;

    // The states of that country each zone lists: a zone with none of them
    // covers the whole country.
    $rows = db_q_rows("SELECT " . $states_xref . "." . $column . " AS zone_id, " . $states_xref . ".state_id
        FROM " . $states_xref . "
        INNER JOIN states ON states.id = " . $states_xref . ".state_id
        WHERE states.country_id = ?", array($country_id));

    foreach ($rows as $row) {
        if (isset($country_zones[(int) $row['zone_id']])) {
            $country_zones[(int) $row['zone_id']][] = (int) $row['state_id'];
        }
    }

    $state_id = 0;

    if ((string) $state_code !== '') {
        $rows = db_q_rows("SELECT id FROM states WHERE (code = ?) AND (country_id = ?)", array((string) $state_code, $country_id));
        $state_id = isset($rows[0]['id']) ? (int) $rows[0]['id'] : 0;

        // An address saved before the country had a list, or sent by an
        // application, may hold the state's name.
        if ($state_id === 0) {
            foreach (db_q_rows("SELECT id, code, name FROM states WHERE country_id = ?", array($country_id)) as $row) {
                if (pg_state_is($row, $state_code)) {
                    $state_id = (int) $row['id'];
                    break;
                }
            }
        }
    }

    return pg_zone_address_zones($country_zones, $state_id);
}

/**
 * The tax rate of the zone an address falls in: the first of
 * pg_zone_address_zones(), so of several zones on one level the oldest is
 * charged. false when it falls in none. A zone of 0 is a rate too: being in
 * a zone decides whether tax is charged, not the size of its rate.
 *
 * @param string $country_code
 * @param string $state_code
 * @return mixed the zone's tax_rate, or false
 */
function get_tax_rate_for_address($country_code, $state_code)
{
    $zone_ids = pg_zone_address_zone_ids('tax', $country_code, $state_code);

    if (!$zone_ids) {
        return false;
    }

    $rows = db_q_rows("SELECT tax_rate FROM tax_zones WHERE id = ?", array((string) $zone_ids[0]));

    // A zone set to 0.000 is still a zone: a shop that keeps its rates on
    // the articles sets the zone to zero, and treating that as "outside
    // every zone" would stop tax on every product with a rate of its own.
    return $rows[0]['tax_rate'] ?? null;
}
function generate_order_reference_code()
{
    $characters = array('0', '1', '2', '3', '4', '5', '6', '7', '8', '9', 'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'T', 'U', 'V', 'W', 'X', 'Y', 'Z');
    // built up in the loop below, so it has to start out empty
    $reference_code = '';

    for ($i = 1; $i <= 10; $i++) {
        $index = random_int(0, 35);
        $reference_code .= $characters[$index];
    }
    // check to see if reference code is already in use
    $query = "SELECT id FROM orders WHERE reference_code = ?";
    $result = db_q($query, array((string) $reference_code)) or output_error(lang('Query failed.'));
    // if reference code is already in use, use recursion to generate a new reference code
    if (mysqli_num_rows($result) > 0) {
        return generate_order_reference_code();
        // else reference code is not already in use, so return reference code
    } else {
        return $reference_code;
    }
}
function generate_affiliate_code()
{
    $characters = array('0', '1', '2', '3', '4', '5', '6', '7', '8', '9', 'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'T', 'U', 'V', 'W', 'X', 'Y', 'Z');
    $affiliate_code = '';
    for ($i = 1; $i <= 5; $i++) {
        $index = random_int(0, 35);
        $affiliate_code .= $characters[$index];
    }
    // check to see if affiliate code is already in use
    $query = "SELECT id FROM contacts WHERE affiliate_code = ?";
    $result = db_q($query, array((string) $affiliate_code)) or output_error(lang('Query failed.'));
    // if affiliate code is already in use, use recursion to generate a new affiliate code
    if (mysqli_num_rows($result) > 0) {
        return generate_affiliate_code();
        // else affiliate code is not already in use, so return affiliate code
    } else {
        return $affiliate_code;
    }
}

// create function to get current URL
function get_request_uri()
{
    // X-Rewrite-URL counts on IIS only (pg_request_uri_from_server()).
    return pg_request_uri_from_server($_SERVER);
}


// The value a form list's advanced search field searches for. A field that
// holds one value counts as not given when its value arrives as an array
// (?<id>_<field>[]=x): the search SQL and the date and time conversion refused
// it with an error page. A field that takes several values (a multi-selection
// pick list or a check box group) keeps its plain values; values that are
// arrays themselves (?<id>_<field>[0][]=x) are dropped.
function pg_form_list_search_value($value, $multiple)
{
    if (is_array($value) == FALSE) {
        return $value;
    }

    if ($multiple) {
        $values = array_filter($value, 'is_string');

        if ($values) {
            return $values;
        }
    }

    return '';
}

// The query string a form list view's browse filter and pagination links
// carry over from the current address: every parameter $skip($name) does not
// refuse, a list as name[]=value pairs, joined with "&" and without the "?".
// A nested list (?a[x][y]=1) is left out: the view reads none, and
// urlencode() of an array throws a TypeError that took the page down.
function pg_form_list_carry_query(array $parameters, callable $skip)
{
    $pairs = array();

    foreach ($parameters as $name => $value) {
        $name = (string) $name;

        if ($skip($name)) {
            continue;
        }

        if (is_array($value)) {
            foreach ($value as $subvalue) {
                if (!is_array($subvalue)) {
                    $pairs[] = urlencode($name . '[]') . '=' . urlencode((string) $subvalue);
                }
            }
        } else {
            $pairs[] = urlencode($name) . '=' . urlencode((string) $value);
        }
    }

    return implode('&', $pairs);
}

// The address a form list view's item links name as their send_to (the Back
// button of the item view): the current address without its own send_to.
// A list drawn on a page opened with send_to (a related-items list on an item
// view) otherwise wrapped that send_to inside the next one, every hop gave a
// new, longer address, and crawlers walked that endless URL space.
function pg_form_list_back_url($url)
{
    return pg_url_without_send_to($url);
}

// The properties of one field tag in a form list's advanced search layout,
// the text between the outer braces of {{...}}. The field tags the panel lists
// are written in JavaScript object form ({name: 'subject', dynamic: true}),
// which json_decode() refuses, so besides strict JSON this reads unquoted
// keys, single-quoted strings and trailing commas. Strict JSON is decoded
// as is. Returns null when the text cannot be read either way.
function pg_form_list_advanced_field_properties($text)
{
    $properties = json_decode($text, true);

    if (is_array($properties)) {
        return $properties;
    }

    // One pass from left to right, so a key or a comma inside a string is
    // never touched: a double-quoted string is kept, a single-quoted one is
    // requoted, a key is quoted and a comma before a closing bracket dropped.
    // Anything else is left for json_decode() to accept or refuse.
    $json = preg_replace_callback(
        '/"(?:[^"\\\\]|\\\\.)*"|\'((?:[^\'\\\\]|\\\\.)*)\'|([\p{L}_$][\p{L}\p{N}_$]*)(?=\s*:)|,(?=\s*[}\]])/su',
        function ($match) {
            if ($match[0][0] == '"') {
                return $match[0];
            }

            if ($match[0][0] == '\'') {
                return '"' . preg_replace_callback(
                    '/\\\\(.)|"/su',
                    function ($character) {
                        if ($character[0] == '"') {
                            return '\\"';
                        }

                        return ($character[1] == '\'') ? '\'' : $character[0];
                    },
                    $match[1]) . '"';
            }

            if (isset($match[2]) && ($match[2] !== '')) {
                return '"' . $match[2] . '"';
            }

            return '';
        },
        $text);

    // Text that is not valid UTF-8 leaves the pattern unmatched (null).
    if (!is_string($json)) {
        return null;
    }

    $properties = json_decode($json, true);

    return is_array($properties) ? $properties : null;
}
// Hour, minute and AM/PM of the time in a form value, for
// prepare_form_data_for_input(): index 1 to 3, as the 12-hour pattern
// captures them. A 24-hour time comes back with an empty AM/PM, which leaves
// its hour as it is; a value that is neither has empty parts.
function pg_form_input_time_parts($text)
{
    if (preg_match('/(\d+):(\d+) (AM|PM)/i', $text, $time_parts)) {
        return $time_parts;
    }

    $parts = pg_time_24_hour_parts($text);

    if ($parts === null) {
        return array('', '', '', '');
    }

    return array('', (string) $parts[0], sprintf('%02d', $parts[1]), '');
}
/**
 * The value a native <input type="date">, "datetime-local" or "time" takes
 * for a stored, default or typed value: ISO ('2026-10-26',
 * '2026-10-26T17:05', '17:05'). A browser drops any other text from such an
 * input, so a default in the site's format ('26/10/2026', '5:05 PM') or a
 * stored 'Y-m-d H:i' is converted; text that is no date or time is
 * returned as it is.
 *
 * @param string $value
 * @param string $type  the input's type: date, datetime-local or time
 * @return string
 */
function pg_native_date_value($value, $type)
{
    $value = trim((string)$value);
    $type = strtolower((string)$type);
    if ($value === '') return '';

    if ($type === 'date') {
        if (preg_match('/^\d{4}-\d{1,2}-\d{1,2}/', $value, $m) && validate_date($m[0])) {
            return (string)prepare_form_data_for_input($m[0], 'date');
        }
        // The date part of a site date and time ('26/10/2026 5:05 PM').
        $date = preg_split('/\s+/', $value)[0];
        return validate_date($date) ? (string)prepare_form_data_for_input($date, 'date') : $value;
    }
    if ($type === 'datetime-local') {
        if (!validate_date_and_time($value)) {
            // A date alone is midnight, as the date-and-time control reads it.
            if (preg_match('/\s/', $value) || !validate_date($value)) return $value;
            $value .= ' 00:00';
        }
        return str_replace(' ', 'T', (string)prepare_form_data_for_input($value, 'date and time'));
    }
    if ($type === 'time') {
        return validate_time($value) ? (string)prepare_form_data_for_input($value, 'time') : $value;
    }
    return $value;
}
function prepare_form_data_for_input($data, $type)
{
    if ($data) {
        switch ($type) {
            case 'date':
                // Already ISO (YYYY-MM-DD, as an <input type="date"> posts it):
                // splitting it the site-format way read the year as the day.
                if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', trim((string)$data), $iso)) {
                    return sprintf('%04d-%02d-%02d', $iso[1], $iso[2], $iso[3]);
                }
                // Split on every separator validate_date() takes.
                $date_parts = preg_split('/[-,\/.]/', trim((string) $data));

                // A value that is not in a date format does not split into three parts.
                $date_parts = $date_parts + array('', '', '');

                $year = $date_parts[2];
                if (DATE_FORMAT == 'month_day') {
                    $month = $date_parts[0];
                    $day = $date_parts[1];
                } else {
                    $month = $date_parts[1];
                    $day = $date_parts[0];
                }
                $year = str_pad($year, 4, '0', STR_PAD_LEFT);
                $month = str_pad($month, 2, '0', STR_PAD_LEFT);
                $day = str_pad($day, 2, '0', STR_PAD_LEFT);
                return $year . '-' . $month . '-' . $day;
                break;
            case 'date and time':
                // Already ISO ('2026-10-26T17:00', as an <input
                // type="datetime-local"> posts it, or with a space): read
                // the site's way it was stored as '0026-10-2026 17:00'. Only a
                // 24-hour time to the end of the text is taken as it is; any
                // other time ('2026-10-26 5:00 PM') is read below with its
                // AM/PM, which was dropped when the hour alone was matched.
                if (preg_match('/^\s*(\d{4})-(\d{1,2})-(\d{1,2})[T ](\d{1,2}):(\d{2})(?::(\d{2}))?\s*$/', (string)$data, $iso)) {
                    return sprintf('%04d-%02d-%02d %02d:%02d', $iso[1], $iso[2], $iso[3], $iso[4], $iso[5]);
                }
                if (preg_match('/^\s*(\d{4})-(\d{1,2})-(\d{1,2})[T ](.*)$/', (string)$data, $iso)) {
                    $year = $iso[1];
                    $month = $iso[2];
                    $day = $iso[3];
                    $time = $iso[4];
                } else {
                    // Parts missing from a value that is not in a date and time
                    // format (e.g. a search term) count as empty.
                    $date_and_time_parts = explode(' ', $data, 2) + array('', '');
                    $date = $date_and_time_parts[0];
                    $time = $date_and_time_parts[1];
                    $date_parts = preg_split('/[-,\/.]/', $date) + array('', '', '');
                    $year = $date_parts[2];
                    if (DATE_FORMAT == 'month_day') {
                        $month = $date_parts[0];
                        $day = $date_parts[1];
                    } else {
                        $month = $date_parts[1];
                        $day = $date_parts[0];
                    }
                }
                $year = str_pad($year, 4, '0', STR_PAD_LEFT);
                $month = str_pad($month, 2, '0', STR_PAD_LEFT);
                $day = str_pad($day, 2, '0', STR_PAD_LEFT);
                $time_parts = pg_form_input_time_parts($time);
                $hour = $time_parts[1];
                $minute = $time_parts[2];
                $am_pm = mb_strtoupper($time_parts[3]);
                // convert hour to military format
                if (($am_pm == 'PM') && ($hour != 12)) {
                    $hour = $hour + 12;
                }
                // convert 12 AM to 0 AM
                if (($am_pm == 'AM') && ($hour == 12)) {
                    $hour = 0;
                }
                $hour = str_pad($hour, 2, '0', STR_PAD_LEFT);
                $minute = str_pad($minute, 2, '0', STR_PAD_LEFT);
                return $year . '-' . $month . '-' . $day . ' ' . $hour . ':' . $minute;
                break;
            case 'time':
                // A value that is not in a time format (e.g. a search term)
                // has no parts; they count as empty.
                $time_parts = pg_form_input_time_parts($data);
                $hour = $time_parts[1];
                $minute = $time_parts[2];
                $am_pm = mb_strtoupper($time_parts[3]);
                // convert hour to military format
                if (($am_pm == 'PM') && ($hour != 12)) {
                    $hour = $hour + 12;
                }
                // convert 12 AM to 0 AM
                if (($am_pm == 'AM') && ($hour == 12)) {
                    $hour = 0;
                }
                $hour = str_pad($hour, 2, '0', STR_PAD_LEFT);
                $minute = str_pad($minute, 2, '0', STR_PAD_LEFT);
                return $hour . ':' . $minute;
                break;
            default:
                return $data;
                break;
        }
    } else {
        return $data;
    }
}
// A stored time of day ('17:05:00' or '17:05') as the site's clock prints
// it: '17:05' with the 24-hour clock, '5:05 PM' otherwise. The setting is
// read from TIME_FORMAT unless a value is passed. Both forms are read back
// by validate_time() and prepare_form_data_for_input().
function pg_form_output_time($time, $time_format = null)
{
    if (!preg_match('/^\s*(\d{1,2}):(\d{1,2})/', (string) $time, $parts)) {
        return trim((string) $time);
    }

    return date(pg_time_format_code($time_format), mktime((int) $parts[1], (int) $parts[2], 0, 1, 1, 2000));
}

/**
 * Whether a date with the `relative` format may read "2 minutes ago": only
 * while a page is drawn. An e-mail is read later, so it gets the absolute
 * date. get_page_content() names what it draws for the whole render
 * (pg_sw_render_context()'s 'email'); a subject, a plain text body or a
 * campaign is filled in outside any render, where the context names nothing.
 *
 * @return bool
 */
function pg_form_relative_dates_ok()
{
    $context = function_exists('pg_sw_render_context') ? pg_sw_render_context() : array();

    return isset($context['email']) && !$context['email'];
}

/**
 * Whether a language is held for the part of the request being written (a
 * customer's e-mail from the panel, a job or the API, pg_tr_hold_language()),
 * and that part is not one for the site's own people (pg_tr_suspend()).
 *
 * @return bool
 */
function pg_form_language_held()
{
    return function_exists('pg_tr_held_language') && (pg_tr_held_language() !== '') && pg_tr_active();
}

/**
 * A moment in a date() format. On a page being drawn and while a language is
 * held its month and day names are written in the reader's language;
 * otherwise date()'s own, as a form's fields and the panel read them back.
 *
 * @param string $format    a date() format; an escaped letter is no name
 * @param int    $timestamp
 * @param DateTimeZone|null $zone the zone to write it in, null for the site's
 * @return string
 */
function pg_form_date_written($format, $timestamp, $zone = null)
{
    $date = new DateTime('@' . (int) $timestamp);
    $date->setTimezone(($zone !== null) ? $zone : new DateTimeZone(date_default_timezone_get()));

    if (pg_form_relative_dates_ok() || pg_form_language_held()) {
        $format = preg_replace_callback('/\\\\.|[FMlD]/s', function ($found) use ($date) {
            if ($found[0][0] === '\\') {
                return $found[0];
            }

            $name = $date->format($found[0]);
            $name = ($found[0] === 'M') ? pg_short_month_names()[$name] : lang($name);

            return preg_replace('/[A-Za-z\\\\]/', '\\\\$0', $name);
        }, (string) $format);
    }

    return $date->format((string) $format);
}

function prepare_form_data_for_output($data, $type, $prepare_for_html = true, $date_format = '')
{
    // The absolute date takes the shape a widget's date has without a
    // format, in the site's time zone: the sender's own is not the reader's.
    if (($date_format == 'relative') && in_array($type, array('date', 'date and time'), true) && !pg_form_relative_dates_ok()) {
        $date_format = pg_sw_default_date_format($type);
    }

    // In a held language a date without a format takes that language's own
    // form ("31.3.2027"), where it has one beside the site's.
    if (($date_format == '') && in_array($type, array('date', 'date and time'), true) && pg_form_language_held() && (pg_tr_locale('date') !== '')) {
        $date_format = pg_sw_default_date_format($type);
    }

    // An answer typed before its field became a date is no date: it is printed
    // as it was given, as the forms that edit the submission show it.
    if ($data && in_array($type, array('date', 'date and time'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_stored_date.php');

        if (!pg_form_stored_date_readable($type, $data, $date_format != '')) {
            $type = '';
        }
    }

    if ($data) {
        switch ($type) {
            case 'date':
                // if a date format was passed, then output date with that format
                if ($date_format != '') {
                    // if the format is relative, then get relative time
                    if ($date_format == 'relative') {
                        // If this is being prepared for HTML, then add tooltip with absolute date and time,
                        // so a user can hover over the relative time and see the absolute date and time
                        if ($prepare_for_html == true) {
                            $output = get_relative_time(array(
                                'timestamp' => strtotime($data),
                                'format' => 'html',
                                'type' => 'date'
                            ));
                            // because we have HTML in this output now,
                            // set the prepare for HTML value to false, so down below we don't escape HTML
                            $prepare_for_html = false;
                            // Otherwise this is being prepared for plain text, so do not add any HTML.
                        } else {
                            $output = get_relative_time(array(
                                'timestamp' => strtotime($data),
                                'format' => 'plain_text',
                                'type' => 'date'
                            ));
                        }
                        // else the format is not relative, so use format
                    } else {
                        $output = pg_form_date_written($date_format, strtotime($data));
                    }
                    // else a date format was not passed, so output date with standard format
                } else {
                    $date_parts = explode('-', trim($data));
                    $month = $date_parts[1];
                    // If the first character of the month is 0, then remove the 0.
                    if (mb_substr($month, 0, 1) == '0') {
                        $month = mb_substr($month, 1);
                    }
                    $day = $date_parts[2];
                    // If the first character of the day is 0, then remove the 0.
                    if (mb_substr($day, 0, 1) == '0') {
                        $day = mb_substr($day, 1);
                    }
                    $year = $date_parts[0];
                    if (DATE_FORMAT == 'month_day') {
                        $output = $month . '/' . $day . '/' . $year;
                    } else {
                        $output = $day . '/' . $month . '/' . $year;
                    }
                }
                break;
            case 'date and time':
                // if a date format was passed, then output date with that format
                if ($date_format != '') {
                    // if the format is relative, then get relative time
                    if ($date_format == 'relative') {
                        // If this is being prepared for HTML, then add tooltip with absolute date and time,
                        // so a user can hover over the relative time and see the absolute date and time
                        if ($prepare_for_html == true) {
                            $output = get_relative_time(array(
                                'timestamp' => strtotime($data),
                                'format' => 'html'
                            ));
                            // because we have HTML in this output now,
                            // set the prepare for HTML value to false, so down below we don't escape HTML
                            $prepare_for_html = false;
                            // Otherwise this is being prepared for plain text, so do not add any HTML.
                        } else {
                            $output = get_relative_time(array(
                                'timestamp' => strtotime($data),
                                'format' => 'plain_text'
                            ));
                        }
                        // else the format is not relative, so use format
                    } else {
                        // On a page a format that names the time zone is written
                        // in the zone of the signed-in person who reads it. In
                        // an e-mail that person is the sender, so it stays in
                        // the site's, as its other dates.
                        if (pg_form_relative_dates_ok() && pg_time_uses_user_zone(array()) && ((preg_match("/[^\\\]T/", $date_format) == 1) || (preg_match("/[^\\\]e/", $date_format) == 1))) {
                            $output = pg_form_date_written($date_format, strtotime($data), pg_timezone_object(USER_TIMEZONE));
                            // Otherwise get date & time in site's timezone.
                        } else {
                            $output = pg_form_date_written($date_format, strtotime($data));
                        }
                    }
                    // else a date format was not passed, so output date with standard format
                } else {
                    $date_and_time_parts = preg_split('/[ T]/', trim($data), 2);
                    $date = $date_and_time_parts[0];
                    $time = $date_and_time_parts[1];
                    $date_parts = explode('-', $date);
                    $month = $date_parts[1];
                    // If the first character of the month is 0, then remove the 0.
                    if (mb_substr($month, 0, 1) == '0') {
                        $month = mb_substr($month, 1);
                    }
                    $day = $date_parts[2];
                    // If the first character of the day is 0, then remove the 0.
                    if (mb_substr($day, 0, 1) == '0') {
                        $day = mb_substr($day, 1);
                    }
                    $year = $date_parts[0];
                    if (DATE_FORMAT == 'month_day') {
                        $output = $month . '/' . $day . '/' . $year . ' ' . pg_form_output_time($time);
                    } else {
                        $output = $day . '/' . $month . '/' . $year . ' ' . pg_form_output_time($time);
                    }
                }
                break;
            case 'time':
                $output = pg_form_output_time($data);
                break;
            // A signature's stored value is the file it was drawn into, and a
            // file name proves nothing to whoever is reading. This is the one
            // field whose whole purpose is to be seen, so the token prints the
            // signature itself - as an image, never a control. What already
            // happened is shown, not offered again. A signature given by typing
            // the name says so beside it, as on every screen that shows one.
            case 'signature':
                $signature_note = pg_signature_file_method_note($data);

                // The ink is dark on a transparent picture, so the picture
                // brings its own white ground to a dark page or e-mail.
                if ($prepare_for_html == true) {
                    $output = '<img src="' . h(OUTPUT_PATH . encode_url_path($data)) . '" alt="' . h(lang('Signature')) . '" style="max-width:320px;height:auto;background-color:#ffffff">'
                        . (($signature_note !== '') ? '<br><span style="overflow-wrap:anywhere">' . h($signature_note) . '</span>' : '');
                    $prepare_for_html = false;

                // Plain text - an e-mail body, an export - gets an address the
                // reader can open instead of markup they would have to read. No
                // page completes a path there, so the address names the site.
                } else {
                    $output = ((defined('URL_SCHEME') && defined('HOSTNAME_SETTING')) ? URL_SCHEME . HOSTNAME_SETTING : '') . OUTPUT_PATH . $data . (($signature_note !== '') ? ' (' . $signature_note . ')' : '');
                }

                break;
            // Form data of type html is the markup a WYSIWYG text area was
            // filled in with, and it is printed unescaped. The author may be an
            // anonymous visitor, so the markup is filtered on the way out too;
            // this covers rows stored before the filter existed.
            case 'html':
                $output = $data;
                if ($prepare_for_html == false) {
                    $output = pg_sanitize_rich_text($output);
                }
                break;
            default:
                $output = $data;
                break;
        }
        if ($prepare_for_html == true) {
            $output = h($output);
            $output = nl2br($output);
        }
    } else {
        $output = $data;
    }
    return $output;
}
/**
 * The newest comment as ^^newest_comment^^ prints it in a form item view or a
 * form list view: the first 100 characters of the raw message and "...".
 * Called before prepare_form_data_for_output(): cutting the escaped text
 * split "&amp;" into "&am" and a line break's "<br />" into an open "<br"
 * tag that swallowed the layout markup after it.
 */
function pg_form_view_newest_comment($message)
{
    $message = (string) $message;

    if (mb_strlen($message) > 100) {
        $message = mb_substr($message, 0, 100) . '...';
    }

    return $message;
}

/**
 * Whether a form item view's {if ^^name^^ OPERATOR 'VALUE'} block prints its
 * first part for a record: true for the first part, false for the {else}
 * part, null for an operator the block does not know (the whole block is
 * dropped). A field left empty has no form_data row and arrives as null; it
 * compares as the empty text the layout prints, so === '' holds for it and
 * !== '' does not.
 *
 * @param string|null $value    The stored value
 * @param string      $operator =, ==, ===, !=, <>, !==, <, >, <= or >=
 * @param string      $wanted   The quoted value of the block
 * @return bool|null
 */
function pg_form_item_view_if_holds($value, $operator, $wanted)
{
    $value = (string) $value;
    $wanted = (string) $wanted;

    switch ((string) $operator) {
        case '=':
        case '==':  return $value == $wanted;
        case '===': return $value === $wanted;
        case '!=':
        case '<>':  return $value != $wanted;
        case '!==': return $value !== $wanted;
        case '<':   return $value < $wanted;
        case '>':   return $value > $wanted;
        case '<=':  return $value <= $wanted;
        case '>=':  return $value >= $wanted;
    }

    return null;
}

/**
 * The shape checks of a get_forms / get_form request (forms.php), run before
 * anything reads the database. Returns the error message, or '' when the
 * request is well formed. A limit or offset must be a positive whole number
 * in digits: is_numeric() let "1.0", "1e1" and "+5" through into the SQL
 * LIMIT clause, where they failed with an HTML error page. fields must be a
 * list of names and each filter or sort entry an object with a name as its
 * field: anything else reached in_array() or an array key and threw a
 * TypeError on PHP 8.
 */
function pg_forms_request_problem($request)
{
    $is_name = function ($value) {
        return is_string($value) || is_int($value);
    };

    foreach (array('offset', 'limit') as $key) {
        $value = $request[$key] ?? '';

        if (($value === '') || ($value === null) || ($value === 0) || ($value === '0') || ($value === false)) {
            continue;
        }

        if (!(is_int($value) && ($value > 0)) && !(is_string($value) && ctype_digit($value) && (ltrim($value, '0') !== ''))) {
            return 'The ' . $key . ' ("' . (is_scalar($value) ? $value : gettype($value)) . '") is not valid. Please use a positive integer.';
        }
    }

    if (!empty($request['fields'])) {
        if (!is_array($request['fields'])) {
            return 'The fields must be a list of field names.';
        }

        foreach ($request['fields'] as $field) {
            if (!$is_name($field)) {
                return 'The fields must be a list of field names.';
            }
        }
    }

    if (!empty($request['filters']) && is_array($request['filters'])) {
        foreach ($request['filters'] as $filter) {
            if (!is_array($filter)) {
                return 'A filter must be an object with a field, an operator and a value.';
            }

            if (isset($filter['field']) && !$is_name($filter['field'])) {
                return 'The field for a filter must be a field name.';
            }
        }
    }

    if (!empty($request['sort'])) {
        if (is_array($request['sort'])) {
            foreach ($request['sort'] as $sort_field) {
                if (!is_array($sort_field)) {
                    return 'A sort must be an object with a field and an order.';
                }

                if ((isset($sort_field['field']) && !$is_name($sort_field['field'])) || (isset($sort_field['order']) && !is_string($sort_field['order']))) {
                    return 'The field for a sort must be a field name.';
                }
            }
        } else if (!$is_name($request['sort']) || (isset($request['sort_order']) && !is_string($request['sort_order']))) {
            return 'The field for the sort must be a field name.';
        }
    }

    return '';
}

/**
 * The SQL of a record's number of views, for a query over `forms`: those on
 * every page of the form added up, since a record that moves to another page
 * is counted there from 0 (#19424). NULL for a record nobody opened.
 *
 * submitted_form_info has no unique key: two rows of one page and record are
 * both raised by each view, so each counts for its share. Pure.
 *
 * @return string
 */
function pg_record_views_sql()
{
    return "(SELECT ROUND(SUM(pg_seen.number_of_views / (SELECT COUNT(*) FROM submitted_form_info AS pg_twin
            WHERE pg_twin.submitted_form_id = pg_seen.submitted_form_id AND pg_twin.page_id = pg_seen.page_id)))
        FROM submitted_form_info AS pg_seen WHERE pg_seen.submitted_form_id = forms.id)";
}

function get_standard_fields_for_view()
{
    $standard_fields = array(
        array(
            'name' => lang('Reference Code'),
            'value' => 'reference_code',
            'sql_name' => 'forms.reference_code',
            'type' => ''
        ),
        array(
            'name' => lang('Complete'),
            'value' => 'complete',
            'sql_name' => 'CASE WHEN (forms.complete) THEN "Complete" ELSE "" END',
            'type' => ''
        ),
        array(
            'name' => lang('Address Name'),
            'value' => 'address_name',
            'sql_name' => 'forms.address_name',
            'type' => ''
        ),
        array(
            'name' => lang('Tracking Code'),
            'value' => 'tracking_code',
            'sql_name' => 'forms.tracking_code',
            'type' => ''
        ),
        array(
            'name' => lang('Affiliate Code'),
            'value' => 'affiliate_code',
            'sql_name' => 'forms.affiliate_code',
            'type' => ''
        ),
        array(
            'name' => lang('Referring URL'),
            'value' => 'referring_url',
            'sql_name' => 'forms.http_referer',
            'type' => ''
        ),
        array(
            'name' => lang('Submitter'),
            'value' => 'submitter',
            'sql_name' => 'submitter.user_username',
            'type' => 'username'
        ),
        array(
            'name' => lang('Submitted Date & Time'),
            'value' => 'submitted_date_and_time',
            'sql_name' => pg_site_datetime_sql('forms.submitted_timestamp'),
            'type' => 'date and time'
        ),
        array(
            'name' => lang('Last Modifier'),
            'value' => 'last_modifier',
            'sql_name' => 'last_modifier.user_username',
            'type' => 'username'
        ),
        array(
            'name' => lang('Last Modified Date & Time'),
            'value' => 'last_modified_date_and_time',
            'sql_name' => pg_site_datetime_sql('forms.last_modified_timestamp'),
            'type' => 'date and time'
        ),
        array(
            'name' => lang('Number of Views'),
            'value' => 'number_of_views',
            'sql_name' => pg_record_views_sql(),
            'type' => ''
        ),
        array(
            'name' => lang('Number of Comments'),
            'value' => 'number_of_comments',
            'sql_name' => 'submitted_form_info.number_of_comments',
            'type' => ''
        ),
        array(
            'name' => lang('Newest Comment Name'),
            'value' => 'newest_comment_name',
            'sql_name' => 'newest_comment.name',
            'type' => ''
        ),
        array(
            'name' => lang('Newest Comment'),
            'value' => 'newest_comment',
            'sql_name' => 'newest_comment.message',
            'type' => ''
        ),
        array(
            'name' => lang('Newest Comment Date & Time'),
            'value' => 'newest_comment_date_and_time',
            'sql_name' => pg_site_datetime_sql('newest_comment.created_timestamp'),
            'type' => 'date and time'
        ),
        array(
            'name' => lang('Newest Comment ID'),
            'value' => 'newest_comment_id',
            'sql_name' => 'newest_comment.id',
            'type' => ''
        ),
        array(
            'name' => lang('Newest Activity Date & Time'),
            'value' => 'newest_activity_date_and_time',
            'sql_name' => pg_site_datetime_sql('GREATEST(forms.submitted_timestamp, IFNULL(newest_comment.created_timestamp, 0))'),
            'type' => 'date and time'
        ),
        array(
            'name' => lang('Comment Attachments'),
            'value' => 'comment_attachments',
            'sql_name' => "(SELECT GROUP_CONCAT(files.name ORDER BY comments.id ASC SEPARATOR '||')

                    FROM comments

                    LEFT JOIN files ON files.id = comments.file_id

                    WHERE

                        (comments.page_id = submitted_form_info.page_id)

                        AND (comments.item_id = forms.id)

                        AND (comments.item_type = 'submitted_form')

                        AND (comments.published = 1)

                        AND (comments.file_id != 0))",
            'type' => ''
        )
    );
    // The fee of a designed form (2026.11.0, 11.0.158): the number of the
    // order the record points at once that order is completed, and Paid
    // for a fee that was paid and did not go back
    // (pg_form_payment_ended_sql()). Offered only once the columns are there.
    if (function_exists('pg_form_payment_ready') && pg_form_payment_ready()) {
        $standard_fields[] = array(
            'name' => lang('Order Number'),
            'value' => 'order_number',
            'sql_name' => '(SELECT orders.order_number FROM orders WHERE (forms.order_id != 0) AND (orders.id = forms.order_id) AND (orders.order_number != 0))',
            'type' => ''
        );
        $standard_fields[] = array(
            'name' => lang('Paid'),
            'value' => 'paid',
            'sql_name' => 'CASE WHEN (forms.paid_at > 0) AND (' . pg_form_payment_ended_sql('forms') . ' = \'\') THEN "Paid" ELSE "" END',
            'type' => ''
        );
    }
    return $standard_fields;
}

// A standard field's value as a page or an e-mail prints it. The query answers
// "Paid" whatever the language, so a stored filter goes on matching; whoever
// reads the page is told in the words of the rest of it.
function pg_form_standard_shown($name, $data)
{
    return (($name === 'paid') && ($data === 'Paid')) ? lang('Paid') : $data;
}

// The value a filter compares the field Paid with: the word the pages print
// ("Pagado") is the "Paid" of the query. Any other field keeps its value.
function pg_form_paid_filter_value($sql_name, $value)
{
    if (!is_string($sql_name) || (strpos($sql_name, 'THEN "Paid" ELSE') === false)) {
        return $value;
    }

    $typed = mb_strtolower(trim((string) $value), 'UTF-8');

    return (($typed !== '') && ($typed === mb_strtolower(lang('Paid'), 'UTF-8'))) ? 'Paid' : $value;
}

// The ORDER BY of a classic form list view's page, ending on the record id.
// The page is read with LIMIT start, count; by the configured sort fields
// alone, records sharing a value (one category, one submit second) have no
// fixed order, so the server may return them in another order for the next
// page and a record is shown twice while another is never shown. Without a
// sort field the records come in the order they were submitted. Pure.
function pg_form_list_view_order_sql($order_by)
{
    $order_by = trim((string) $order_by);

    if ($order_by === '') {
        return 'ORDER BY forms.id ASC';
    }

    return $order_by . ', forms.id ASC';
}

// The condition that keeps a classic form list view, its RSS feed and its
// sitemap entries to complete records: a record saved for later (or waiting
// for its payment) is not on the site, as the designed list widget and the
// search index treat it. A list filtered to the viewer's own records
// ($viewer_filtered) still shows them, so a submitter can open one and
// finish it. Pure.
function pg_form_list_view_complete_sql($viewer_filtered)
{
    return $viewer_filtered ? '' : ' AND (forms.complete = 1)';
}

// The condition that leaves the records of cancelled orders and of tickets
// given back out of a classic form list view, its RSS feed and its sitemap
// entries, as out of a designed list (pg_sw_form_list_attendees_sql()). The
// page type has no setting that lists them.
function pg_form_list_view_attendees_sql($custom_form_page_id)
{
    if ((int) $custom_form_page_id <= 0) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_state.php');

    return pg_order_made_attendees_sql(array((int) $custom_form_page_id));
}

// The standard fields a classic form list view may sort and filter by, the
// only list of them: form_list_view_pages.order_by_1_standard_field to _3 and
// form_list_view_filters.standard_field are plain text, so the screen offers,
// the save takes and every reader uses what stands here and nothing else.
// 'random' is an order of the first level only ($random). Order Number and
// Paid of get_standard_fields_for_view() are variables of the layout, not
// fields to sort or filter by. Pure.
function pg_form_list_view_field_values($random = false)
{
    $values = array(
        'reference_code', 'complete', 'address_name', 'tracking_code', 'affiliate_code', 'referring_url',
        'submitter', 'submitted_date_and_time', 'last_modifier', 'last_modified_date_and_time',
        'number_of_views', 'number_of_comments', 'newest_comment_name', 'newest_comment',
        'newest_comment_date_and_time', 'newest_comment_id', 'newest_activity_date_and_time', 'comment_attachments',
    );

    if ($random) {
        $values[] = 'random';
    }

    return $values;
}

// The entries of get_standard_fields_for_view() the form list view screen
// offers to sort and filter by.
function pg_form_list_view_fields()
{
    $fields = array();

    foreach (get_standard_fields_for_view() as $field) {
        if (in_array($field['value'], pg_form_list_view_field_values(), true)) {
            $fields[] = $field;
        }
    }

    return $fields;
}

// The record statistics a form list view sorts by and never filters on:
// orders of their own terms (pg_sw_counter_order()).
function pg_form_list_view_counted_orders()
{
    return array('comment_rating_average' => lang('Average star rating'), 'record_like_count' => lang('Number of likes'));
}

// The fields the form list view screen offers to sort by: those and the
// record statistics.
function pg_form_list_view_order_fields()
{
    $fields = pg_form_list_view_fields();

    foreach (pg_form_list_view_counted_orders() as $value => $name) {
        $fields[] = array('name' => $name, 'value' => $value, 'sql_name' => '', 'type' => '');
    }

    return $fields;
}

// Whether a field picked as an order-by is one the view can store:
// pg_form_list_view_field_allowed() and the record statistics. Pure.
function pg_form_list_view_order_allowed($value, array $form_field_ids, $allow_random = false)
{
    return (is_string($value) && isset(pg_form_list_view_counted_orders()[$value])) || pg_form_list_view_field_allowed($value, $form_field_ids, $allow_random);
}

// The standard field a stored order-by column names, '' for one the view
// cannot sort by: a word outside the list, or a number, which a reader would
// take for the id of a form field. Pure.
function pg_form_list_view_order_field($value, $random = false)
{
    $value = is_scalar($value) ? (string) $value : '';

    return (isset(pg_form_list_view_counted_orders()[$value]) || in_array($value, pg_form_list_view_field_values($random), true)) ? $value : '';
}

// Whether a field picked on the form list view screen (an order-by or a
// filter field) is one the view can store: '' (none), a value of
// pg_form_list_view_field_values(), 'random' where $allow_random, or the id of
// one of the form's own fields. Pure.
function pg_form_list_view_field_allowed($value, array $form_field_ids, $allow_random = false)
{
    if (!is_string($value) && !is_int($value)) {
        return false;
    }

    $value = (string) $value;

    if ($value === '') {
        return true;
    }

    if (ctype_digit($value)) {
        foreach ($form_field_ids as $form_field_id) {
            if ((string) $form_field_id === $value) {
                return true;
            }
        }

        return false;
    }

    return in_array($value, pg_form_list_view_field_values($allow_random), true);
}

// A result limit of a form list view (Maximum Number of Results, Maximum
// Number of Results Per Page): a whole number up to the unsigned INT column's
// top, 0 for empty (no limit), null for any other text. The column clipped
// "-5" to 0, no limit, and rounded "12.5" without a word. Pure.
function pg_form_list_view_result_limit($value)
{
    if (!is_string($value) && !is_int($value)) {
        return null;
    }

    $value = trim((string) $value);

    if ($value === '') {
        return 0;
    }

    if (!ctype_digit($value) || (strlen(ltrim($value, '0')) > 10) || ((float) $value > 4294967295)) {
        return null;
    }

    return (int) $value;
}

// The day count of a form list view filter's "Day(s) Ago" dynamic value: a
// whole number up to the unsigned INT column's top, 0 for empty (today), null
// for any other text. The column stored "-3" as 0 and "1.5" as 2 without a
// word, so the filter compared with another day than the one typed. Pure.
function pg_form_list_view_days_ago($value)
{
    return pg_form_list_view_result_limit($value);
}

// The browse field a form list view expands by default: the posted field id
// when it is one of the view's ticked browse fields, else 0 (none). The list
// expands only a browse field, so an unticked one showed the browse pick
// list with nothing chosen while the screen still named it. Pure.
function pg_form_list_view_browse_default($field_id, array $browse_field_ids)
{
    if ((!is_string($field_id) && !is_int($field_id)) || !ctype_digit((string) $field_id) || ((int) $field_id === 0)) {
        return 0;
    }

    foreach ($browse_field_ids as $browse_field_id) {
        if ((string) $browse_field_id === (string) $field_id) {
            return (int) $field_id;
        }
    }

    return 0;
}

// The text a form list view filter stores for the value typed on its edit
// screen. A whole date, date and time or time is stored the way form data
// is (a date alone on a date and time field as that day); any other text,
// such as "2026" or "2026-11" for "contains", is kept as typed: split as a
// date it was stored as "0000-00-2026" and the filter matched nothing. Pure.
function pg_form_list_view_filter_value_for_storage($value, $type)
{
    $value = (string) $value;

    if ($value === '') {
        return '';
    }

    switch ($type) {
        case 'date':
            return validate_date($value) ? (string) prepare_form_data_for_input($value, 'date') : $value;

        case 'date and time':
            if (validate_date_and_time($value)) {
                return (string) prepare_form_data_for_input($value, 'date and time');
            }

            return validate_date($value) ? (string) prepare_form_data_for_input($value, 'date') : $value;

        case 'time':
            return validate_time($value) ? (string) prepare_form_data_for_input($value, 'time') : $value;
    }

    return (string) prepare_form_data_for_input($value, $type);
}

// The text the edit screen shows for a stored filter value: a stored date,
// date and time or time in the panel's format, any other text as it is
// (formatted as a date, "2026" showed as "//2026"). Not escaped. Pure.
function pg_form_list_view_filter_value_for_screen($value, $type)
{
    $value = (string) $value;

    if (($type === 'date') || ($type === 'date and time')) {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return (string) prepare_form_data_for_output($value, 'date', false);
        }

        if (($type === 'date and time') && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $value)) {
            return (string) prepare_form_data_for_output($value, 'date and time', false);
        }

        return $value;
    }

    if ($type === 'time') {
        return preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $value) ? (string) prepare_form_data_for_output($value, 'time', false) : $value;
    }

    return (string) prepare_form_data_for_output($value, $type, false);
}

// This function is used by form list view to create sql for filters.
function prepare_sql_operation($operator, $operand_1, $operand_2)
{
    // A viewer who is not known matches no record: only the two operators
    // that ask for a difference are true.
    if ((string) $operand_2 === pg_filter_unknown_viewer()) {
        return (($operator == 'is not equal to') || ($operator == 'does not contain')) ? '(TRUE = TRUE)' : '(TRUE = FALSE)';
    }
    $operand_2 = pg_form_paid_filter_value($operand_1, $operand_2);
    $quote = '';
    // If the operator is a size operator and the second operand is not numeric,
    // then prepare to add single quotes around the second operand.  We have to eliminate
    // quotes for numeric values so that MySQL will compare the operands correctly.
    if ((($operator == 'is less than') || ($operator == 'is less than or equal to') || ($operator == 'is greater than') || ($operator == 'is greater than or equal to')) && (is_numeric($operand_2) == false)) {
        $quote = "'";
    }
    switch ($operator) {
        case 'contains':
        default:
            return "IFNULL(" . $operand_1 . ", '') LIKE '%" . e(escape_like($operand_2)) . "%'";
            break;
        case 'does not contain':
            return "IFNULL(" . $operand_1 . ", '') NOT LIKE '%" . e(escape_like($operand_2)) . "%'";
            break;
        case 'is equal to':
            return "IFNULL(" . $operand_1 . ", '') = '" . e($operand_2) . "'";
            break;
        case 'is not equal to':
            return "IFNULL(" . $operand_1 . ", '') != '" . e($operand_2) . "'";
            break;
        case 'is less than':
            return "IFNULL(" . $operand_1 . ", '') < " . $quote . e($operand_2) . $quote;
            break;
        case 'is less than or equal to':
            return "IFNULL(" . $operand_1 . ", '') <= " . $quote . e($operand_2) . $quote;
            break;
        case 'is greater than':
            return "IFNULL(" . $operand_1 . ", '') > " . $quote . e($operand_2) . $quote;
            break;
        case 'is greater than or equal to':
            return "IFNULL(" . $operand_1 . ", '') >= " . $quote . e($operand_2) . $quote;
            break;
    }
}
// The signed-in account a dynamic filter value reads: its id and stored
// e-mail address, 0 and '' with nobody signed in.
function pg_filter_viewer_account()
{
    $account = array('id' => 0, 'email_address' => '');
    if (isset($_SESSION['sessionusername']) == true) {
        $result = db_q("SELECT user_id, user_email FROM user WHERE " . pg_email_address_sql('user_username', $_SESSION['sessionusername'])) or output_error(lang('Query failed.'));
        $row = mysqli_fetch_assoc($result);
        if (is_array($row)) {
            $account = array('id' => (int) $row['user_id'], 'email_address' => (string) $row['user_email']);
        }
    }
    return $account;
}
// What stands in a record filter for a viewer who is not known: a value made
// for this request. prepare_sql_operation() knows it and matches no record
// with it.
function pg_filter_unknown_viewer()
{
    static $value = null;
    if ($value === null) {
        $value = 'unknown-viewer-' . bin2hex(random_bytes(16));
    }
    return $value;
}
// The value a record filter on the viewer compares with: the username or the
// proven e-mail address, pg_filter_unknown_viewer() when it is blank (nobody
// signed in, no address, or one that is not proven).
function pg_filter_viewer_value($value)
{
    if (trim((string) $value) === '') {
        return pg_filter_unknown_viewer();
    }
    return (string) $value;
}
// this function is used by form list view to convert a dynamic value to a static value
function get_dynamic_value($dynamic_value, $dynamic_value_attribute = '')
{
    switch ($dynamic_value) {
        case 'current date':
            return date('Y-m-d');
            break;
        case 'current date and time':
            return date('Y-m-d H:i:s');
            break;
        case 'current time':
            return date('H:i:s');
            break;
        case 'days ago':
            return date('Y-m-d H:i:s', time() - (86400 * $dynamic_value_attribute));
            break;
        case 'viewer':
            return pg_filter_viewer_value($_SESSION['sessionusername'] ?? '');
            break;
        case 'viewers email address':
            $viewer = pg_filter_viewer_account();
            return pg_filter_viewer_value(pg_proven_email_address($viewer['id'], $viewer['email_address']));
            break;
    }
}
// A panel report's dynamic filter value for a field of $field_type. The Order
// and Visitor reports compare a date field as a bare 'Y-m-d' string, so
// 'days ago' becomes a whole calendar date there (a date-and-time would sort
// after the same day and drop it); strtotime() keeps it right across DST.
// Everything else is get_dynamic_value()'s value.
function pg_report_dynamic_value($dynamic_value, $dynamic_value_attribute, $field_type, $now = null)
{
    if ($dynamic_value === 'days ago' && $field_type === 'date') {
        if ($now === null) {
            $now = time();
        }
        return date('Y-m-d', strtotime('-' . (int) $dynamic_value_attribute . ' days', $now));
    }
    // A report lists orders and visits for staff, not a form's records: the
    // username as it is and the stored address, proven or not.
    if ($dynamic_value === 'viewer') {
        return (string) ($_SESSION['sessionusername'] ?? '');
    }
    if ($dynamic_value === 'viewers email address') {
        return pg_filter_viewer_account()['email_address'];
    }
    return get_dynamic_value($dynamic_value, $dynamic_value_attribute);
}
function generate_email_recipient_reference_code()
{
    $characters = array(
        '0',
        '1',
        '2',
        '3',
        '4',
        '5',
        '6',
        '7',
        '8',
        '9',
        'A',
        'B',
        'C',
        'D',
        'E',
        'F',
        'G',
        'H',
        'I',
        'J',
        'K',
        'L',
        'M',
        'N',
        'O',
        'P',
        'Q',
        'R',
        'S',
        'T',
        'U',
        'V',
        'W',
        'X',
        'Y',
        'Z'
    );
    // built up in the loop below, so it has to start out empty
    $reference_code = '';

    for ($i = 1; $i <= 10; $i++) {
        $index = random_int(0, 35);
        $reference_code .= $characters[$index];
    }
    // check to see if reference code is already in use
    $query = "SELECT id FROM email_recipients WHERE reference_code = ?";
    $result = db_q($query, array((string) $reference_code)) or output_error(lang('Query failed.'));
    // if reference code is already in use, use recursion to generate a new reference code
    if (mysqli_num_rows($result) > 0) {
        return generate_email_recipient_reference_code();
        // else reference code is not already in use, so return reference code
    } else {
        return $reference_code;
    }
}

/**
 * Whether a value can be an e-mail recipient's reference code: letters and
 * digits, at most ten, as generate_email_recipient_reference_code() writes
 * them. A recipient gets its code when the campaign is sent, so one still
 * waiting has an empty code, and the column's collation ignores characters
 * such as NUL or a zero-width space: a value made only of those equalled the
 * empty code in a lookup. Pure.
 *
 * @param mixed $code the value sent
 * @return bool
 */
function pg_email_recipient_code_valid($code)
{
    return is_string($code) && (preg_match('/^[A-Za-z0-9]{1,10}\z/', $code) === 1);
}

function generate_form_reference_code()
{
    $characters = array(
        '0',
        '1',
        '2',
        '3',
        '4',
        '5',
        '6',
        '7',
        '8',
        '9',
        'A',
        'B',
        'C',
        'D',
        'E',
        'F',
        'G',
        'H',
        'I',
        'J',
        'K',
        'L',
        'M',
        'N',
        'O',
        'P',
        'Q',
        'R',
        'S',
        'T',
        'U',
        'V',
        'W',
        'X',
        'Y',
        'Z'
    );
    // built up in the loop below, so it has to start out empty
    $reference_code = '';

    for ($i = 1; $i <= 10; $i++) {
        $index = random_int(0, 35);
        $reference_code .= $characters[$index];
    }
    // check to see if reference code is already in use
    $query = "SELECT id FROM forms WHERE reference_code = ?";
    $result = db_q($query, array((string) $reference_code)) or output_error(lang('Query failed.'));
    // if reference code is already in use, use recursion to generate a new reference code
    if (mysqli_num_rows($result) > 0) {
        return generate_form_reference_code();
        // else reference code is not already in use, so return reference code
    } else {
        return $reference_code;
    }
}
function generate_commission_reference_code()
{
    $characters = array(
        '0',
        '1',
        '2',
        '3',
        '4',
        '5',
        '6',
        '7',
        '8',
        '9',
        'A',
        'B',
        'C',
        'D',
        'E',
        'F',
        'G',
        'H',
        'I',
        'J',
        'K',
        'L',
        'M',
        'N',
        'O',
        'P',
        'Q',
        'R',
        'S',
        'T',
        'U',
        'V',
        'W',
        'X',
        'Y',
        'Z'
    );
    // built up in the loop below, so it has to start out empty
    $reference_code = '';

    for ($i = 1; $i <= 10; $i++) {
        $index = random_int(0, 35);
        $reference_code .= $characters[$index];
    }
    // check to see if reference code is already in use
    $query = "SELECT id FROM commissions WHERE reference_code = ?";
    $result = db_q($query, array((string) $reference_code)) or output_error(lang('Query failed.'));
    // if reference code is already in use, use recursion to generate a new reference code
    if (mysqli_num_rows($result) > 0) {
        return generate_commission_reference_code();
        // else reference code is not already in use, so return reference code
    } else {
        return $reference_code;
    }
}
function generate_encryption_key()
{
    $characters = array(
        '0',
        '1',
        '2',
        '3',
        '4',
        '5',
        '6',
        '7',
        '8',
        '9',
        'A',
        'B',
        'C',
        'D',
        'E',
        'F',
        'G',
        'H',
        'I',
        'J',
        'K',
        'L',
        'M',
        'N',
        'O',
        'P',
        'Q',
        'R',
        'S',
        'T',
        'U',
        'V',
        'W',
        'X',
        'Y',
        'Z'
    );
    $key = '';
    for ($i = 1; $i <= 32; $i++) {
        $index = random_int(0, 35);
        $key .= $characters[$index];
    }
    return $key;
}
function get_tracking_code()
{
    // if there is a tracking code in the session, then return it
    if (isset($_SESSION['software']['tracking_code']) && $_SESSION['software']['tracking_code']) {
        return $_SESSION['software']['tracking_code'];
        // else if there is a tracking code in a cookie, then return it
    } elseif (isset($_COOKIE['software']['tracking_code']) && $_COOKIE['software']['tracking_code']) {
        return $_COOKIE['software']['tracking_code'];
        // else no tracking code can be found, so return empty string
    } else {
        return '';
    }
}
function get_affiliate_code()
{
    // if there is a tracking code in the session, then return it
    if (isset($_SESSION['software']['affiliate_code']) && $_SESSION['software']['affiliate_code']) {
        return $_SESSION['software']['affiliate_code'];
        // else if there is a tracking code in a cookie, then return it
    } elseif (isset($_COOKIE['software']['affiliate_code']) && $_COOKIE['software']['affiliate_code']) {
        return $_COOKIE['software']['affiliate_code'];
        // else no tracking code can be found, so return empty string
    } else {
        return '';
    }
}
function validate_order_item_for_arrival_date($order_item_id)
{
    // get information for order item
    $query = "SELECT

            ship_tos.id AS ship_to_id,

            ship_tos.arrival_date,

            ship_tos.zip_code,

            ship_tos.country,

            ship_tos.shipping_method_id

        FROM order_items

        LEFT JOIN ship_tos ON order_items.ship_to_id = ship_tos.id

        WHERE order_items.id = ?";
    $result = db_q($query, array((string) $order_item_id)) or output_error(lang('Query failed.'));
    $row = mysqli_fetch_assoc($result);
    $ship_to_id = $row['ship_to_id'];
    $arrival_date = $row['arrival_date'];
    $zip_code = $row['zip_code'];
    $country = $row['country'];
    $shipping_method_id = $row['shipping_method_id'];
    // if the requested arrival date is not at once
    if ($arrival_date != '0000-00-00') {
        // The shipping cut-off of an offered arrival date on that day and this
        // method: a disabled or ended arrival date's cut-off does not count.
        $shipping_cutoff_date_and_time = pg_arrival_date_cutoff($arrival_date, $shipping_method_id);
        // if there is a shipping cut-off, then the order item is valid until the cut-off passes, because we ignore the product preparation time when there is a shipping cut-off
        if ($shipping_cutoff_date_and_time !== '') {
            return $shipping_cutoff_date_and_time > date('Y-m-d H:i:s');
            // else there is not a shipping cut-off, so determine if the order item is valid for the arrival date by looking at the transit time
        } else {
            require_once(PG_FUNCTIONS_DIR . '/shipping.php');
            $response = get_delivery_date(array(
                'ship_to_id' => $ship_to_id,
                'shipping_method' => array(
                    'id' => $shipping_method_id
                ),
                'zip_code' => $zip_code,
                'country' => $country
            ));
            $delivery_date = $response['delivery_date'];
            if (!$delivery_date or $delivery_date > $arrival_date or pg_stock_pickup_closed_on($shipping_method_id, $arrival_date)) {
                return false;
            } else {
                return true;
            }
        }
        // else the requested arrival date is at once, so the product is valid for the requested arrival date
    } else {
        return true;
    }
}
function get_update_currency_form()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');

    // On a site with markets the visitor changes their country instead: the
    // market holding it decides the currency.
    if (pg_markets_on()) {
        return pg_market_country_form(get_request_uri(), 'classic');
    }
    // if multi-currency is disabled in the settings, then do not return form and return empty string
    if (ECOMMERCE_MULTICURRENCY == false) {
        return '';
    }
    // Get all currencies where the exchange rate is not 0, with base currency first.
    $currencies = db_items("SELECT

            id,

            name,

            code,

            exchange_rate

        FROM currencies

        WHERE exchange_rate != '0'

        ORDER BY

            base DESC,

            name ASC");
    // If there is less than 2 currencies, then return empty string.
    if (count($currencies) < 2) {
        return '';
    }
    $output_currency_options = '';
    // loop through all currencies
    foreach ($currencies as $currency) {
        $selected = '';
        // if this currency matches which currency the user chose, display it as selected in the picklist.
        if ($currency['id'] == VISITOR_CURRENCY_ID) {
            $selected = ' selected="selected"';
        }
        // prepare option for currency
        $output_currency_options .= '<option value="' . $currency['id'] . '"' . $selected . '>' . h(pg_currency_label($currency['name'])) . ' (' . h($currency['code']) . ')</option>';
    }
    return '<form action="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/update_currency.php" method="post" class="currency" style="text-align: right; margin-top: 15px; margin-bottom: 15px"' . pg_form_values_mark('cart') . '>

            ' . get_token_field() . '

            <input type="hidden" name="send_to" value="' . h(get_request_uri()) . '">

            <select name="currency_id" class="software_select">' . $output_currency_options . '</select> <button type="submit" name="submit" value="Update" class="software_input_submit_small_secondary">' . lang('Update') . '</button>

        </form>';
}
function get_currency_amount($amount, $exchange_rate)
{
    return $amount * $exchange_rate;
}
function get_currency_options($currency_code = '')
{
    // only ever appended to below, so it has to start out empty
    $output = '';

    // Get currency names and codes, with the base currency first.
    $query = "SELECT

            name,

            code

        FROM currencies

        ORDER BY

            base DESC,

            name ASC";
    $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));
    // loop through each currency and create an <option> tag
    while ($row = mysqli_fetch_assoc($result)) {
        if ($row['code'] == $currency_code) {
            $selected = ' selected="selected"';
        } else {
            $selected = '';
        }
        $output .= '<option value="' . h($row['code']) . '"' . $selected . '>' . h(pg_currency_label($row['name'])) . ' (' . h($row['code']) . ')</option>';
    }
    return $output;
}
function get_spell_checker_engine_info()
{
    $spell_checker_engine_info = array();

    // if pspell extension is loaded in PHP, then return its information
    if (function_exists("pspell_new")) {
        $spell_checker_engine_info['name'] = lang('Pspell Extension');
        return $spell_checker_engine_info;
    }

    // if the server is not running Windows, then try to find aspell
    if (mb_strtoupper(mb_substr(PHP_OS, 0, 3)) != 'WIN' && function_exists('shell_exec')) {

        // try to find aspell at /usr/bin/aspell
        $path = '/usr/bin/aspell';
        $data = shell_exec($path . ' --version');
        if (!empty($data)) {
            $spell_checker_engine_info['name'] = 'Aspell';
            $spell_checker_engine_info['path'] = $path;
            return $spell_checker_engine_info;
        }

        // try to find aspell at /usr/local/bin/aspell
        $path = '/usr/local/bin/aspell';
        $data = shell_exec($path . ' --version');
        if (!empty($data)) {
            $spell_checker_engine_info['name'] = 'Aspell';
            $spell_checker_engine_info['path'] = $path;
            return $spell_checker_engine_info;
        }
    }

    // fallback: Google
    $spell_checker_engine_info['name'] = 'Google';
    return $spell_checker_engine_info;
}
// get three digit country code from 2 character country code
function get_country_number($country_code)
{
    switch ($country_code) {
        case 'US':
            return '840';
        case 'AF':
            return '004';
        case 'AX':
            return '248';
        case 'AL':
            return '008';
        case 'DZ':
            return '012';
        case 'AS':
            return '016';
        case 'AD':
            return '020';
        case 'AO':
            return '024';
        case 'AI':
            return '660';
        case 'AQ':
            return '010';
        case 'AG':
            return '028';
        case 'AR':
            return '032';
        case 'AM':
            return '051';
        case 'AW':
            return '533';
        case 'AU':
            return '036';
        case 'AT':
            return '040';
        case 'AZ':
            return '031';
        case 'BS':
            return '044';
        case 'BH':
            return '048';
        case 'BD':
            return '050';
        case 'BB':
            return '052';
        case 'BY':
            return '112';
        case 'BE':
            return '056';
        case 'BZ':
            return '084';
        case 'BJ':
            return '204';
        case 'BM':
            return '060';
        case 'BT':
            return '064';
        case 'BO':
            return '068';
        case 'BA':
            return '070';
        case 'BW':
            return '072';
        case 'BV':
            return '074';
        case 'BR':
            return '076';
        case 'IO':
            return '086';
        case 'BN':
            return '096';
        case 'BG':
            return '100';
        case 'BF':
            return '854';
        case 'BI':
            return '108';
        case 'KH':
            return '116';
        case 'CM':
            return '120';
        case 'CA':
            return '124';
        case 'CV':
            return '132';
        case 'KY':
            return '136';
        case 'CF':
            return '140';
        case 'TD':
            return '148';
        case 'XX':
            return '830';
        case 'CL':
            return '152';
        case 'CN':
            return '156';
        case 'CX':
            return '162';
        case 'CC':
            return '166';
        case 'CO':
            return '170';
        case 'KM':
            return '174';
        case 'CD':
            return '180';
        case 'CG':
            return '178';
        case 'CK':
            return '184';
        case 'CR':
            return '188';
        case 'CI':
            return '384';
        case 'HR':
            return '191';
        case 'CU':
            return '192';
        case 'CY':
            return '196';
        case 'CZ':
            return '203';
        case 'DK':
            return '208';
        case 'DJ':
            return '262';
        case 'DM':
            return '212';
        case 'DO':
            return '214';
        case 'EC':
            return '218';
        case 'EG':
            return '818';
        case 'SV':
            return '222';
        case 'GQ':
            return '226';
        case 'ER':
            return '232';
        case 'EE':
            return '233';
        case 'ET':
            return '231';
        case 'FK':
            return '238';
        case 'FO':
            return '234';
        case 'FJ':
            return '242';
        case 'FI':
            return '246';
        case 'FR':
            return '250';
        case 'FX':
            return '249';
        case 'GF':
            return '254';
        case 'PF':
            return '258';
        case 'TF':
            return '260';
        case 'GA':
            return '266';
        case 'GM':
            return '270';
        case 'GE':
            return '268';
        case 'DE':
            return '276';
        case 'GH':
            return '288';
        case 'GI':
            return '292';
        case 'GR':
            return '300';
        case 'GL':
            return '304';
        case 'GD':
            return '308';
        case 'GP':
            return '312';
        case 'GU':
            return '316';
        case 'GT':
            return '320';
        case 'GN':
            return '324';
        case 'GW':
            return '624';
        case 'GY':
            return '328';
        case 'HT':
            return '332';
        case 'HM':
            return '334';
        case 'VA':
            return '336';
        case 'HN':
            return '340';
        case 'HK':
            return '344';
        case 'HU':
            return '348';
        case 'IS':
            return '352';
        case 'IN':
            return '356';
        case 'ID':
            return '360';
        case 'IR':
            return '364';
        case 'IQ':
            return '368';
        case 'IE':
            return '372';
        case 'IM':
            return '833';
        case 'IL':
            return '376';
        case 'IT':
            return '380';
        case 'JM':
            return '388';
        case 'JP':
            return '392';
        case 'JO':
            return '400';
        case 'KZ':
            return '398';
        case 'KE':
            return '404';
        case 'KI':
            return '296';
        case 'KP':
            return '408';
        case 'KR':
            return '410';
        case 'KW':
            return '414';
        case 'KG':
            return '417';
        case 'LA':
            return '418';
        case 'LV':
            return '428';
        case 'LB':
            return '422';
        case 'LS':
            return '426';
        case 'LR':
            return '430';
        case 'LY':
            return '434';
        case 'LI':
            return '438';
        case 'LT':
            return '440';
        case 'LU':
            return '442';
        case 'MO':
            return '446';
        case 'MK':
            return '807';
        case 'MG':
            return '450';
        case 'MW':
            return '454';
        case 'MY':
            return '458';
        case 'MV':
            return '462';
        case 'ML':
            return '466';
        case 'MT':
            return '470';
        case 'MH':
            return '584';
        case 'MQ':
            return '474';
        case 'MR':
            return '478';
        case 'MU':
            return '480';
        case 'YT':
            return '175';
        case 'MX':
            return '484';
        case 'FM':
            return '583';
        case 'MD':
            return '498';
        case 'MC':
            return '492';
        case 'MN':
            return '496';
        case 'MS':
            return '500';
        case 'MA':
            return '504';
        case 'MZ':
            return '508';
        case 'MM':
            return '104';
        case 'NA':
            return '516';
        case 'NR':
            return '520';
        case 'NP':
            return '524';
        case 'NL':
            return '528';
        case 'AN':
            return '530';
        case 'NC':
            return '540';
        case 'NZ':
            return '554';
        case 'NI':
            return '558';
        case 'NE':
            return '562';
        case 'NG':
            return '566';
        case 'NU':
            return '570';
        case 'NF':
            return '574';
        case 'MP':
            return '580';
        case 'NO':
            return '578';
        case 'OM':
            return '512';
        case 'PK':
            return '586';
        case 'PW':
            return '585';
        case 'PS':
            return '275';
        case 'PA':
            return '591';
        case 'PG':
            return '598';
        case 'PY':
            return '600';
        case 'PE':
            return '604';
        case 'PH':
            return '608';
        case 'PN':
            return '612';
        case 'PL':
            return '616';
        case 'PT':
            return '620';
        case 'PR':
            return '630';
        case 'QA':
            return '634';
        case 'RE':
            return '638';
        case 'RO':
            return '642';
        case 'RU':
            return '643';
        case 'RW':
            return '646';
        case 'SH':
            return '654';
        case 'KN':
            return '659';
        case 'LC':
            return '662';
        case 'PM':
            return '666';
        case 'VC':
            return '670';
        case 'WS':
            return '882';
        case 'SM':
            return '674';
        case 'ST':
            return '678';
        case 'SA':
            return '682';
        case 'SN':
            return '686';
        case 'CS':
            return '891';
        case 'SC':
            return '690';
        case 'SL':
            return '694';
        case 'SG':
            return '702';
        case 'SK':
            return '703';
        case 'SI':
            return '705';
        case 'SB':
            return '090';
        case 'SO':
            return '706';
        case 'ZA':
            return '710';
        case 'GS':
            return '239';
        case 'ES':
            return '724';
        case 'LK':
            return '144';
        case 'SD':
            return '736';
        case 'SR':
            return '740';
        case 'SJ':
            return '744';
        case 'SZ':
            return '748';
        case 'SE':
            return '752';
        case 'CH':
            return '756';
        case 'SY':
            return '760';
        case 'TW':
            return '158';
        case 'TJ':
            return '762';
        case 'TZ':
            return '834';
        case 'TH':
            return '764';
        case 'TL':
            return '626';
        case 'TG':
            return '768';
        case 'TK':
            return '772';
        case 'TO':
            return '776';
        case 'TT':
            return '780';
        case 'TN':
            return '788';
        case 'TR':
            return '792';
        case 'TM':
            return '795';
        case 'TC':
            return '796';
        case 'TV':
            return '798';
        case 'UG':
            return '800';
        case 'UA':
            return '804';
        case 'AE':
            return '784';
        case 'GB':
            return '826';
        case 'UM':
            return '581';
        case 'UY':
            return '858';
        case 'UZ':
            return '860';
        case 'VU':
            return '548';
        case 'VE':
            return '862';
        case 'VN':
            return '704';
        case 'VG':
            return '092';
        case 'VI':
            return '850';
        case 'WF':
            return '876';
        case 'EH':
            return '732';
        case 'YE':
            return '887';
        case 'ZM':
            return '894';
        case 'ZW':
            return '716';
        default:
            return '';
    }
}
/**
 * Whether an address line is a post office box or a street address, which
 * decides the shipping methods offered (Allow Street Address, Allow PO Box).
 *
 * A box is the words for one at the start of the line, with what names it
 * behind them: "P.O. Box 12", "PO 12", "POB 12", the rural routes of the
 * United States ("RR 2 Box 15", "HC 1", "Rt. 4"), and in Portuguese, Spanish
 * and Arabic "Caixa Postal 12", "Apartado Postal 12" and "ص.ب 12". The same
 * letters begin streets elsewhere: "P. de los Héroes 9250", "Route de Lyon 4",
 * "Rr. Myslym Shyri", "Po Shan Road". Pure.
 *
 * @param string $address the first address line
 * @return string 'po box' or 'street address'
 */
function get_address_type($address)
{
    $address = mb_strtolower(trim((string) $address), 'UTF-8');
    $box = preg_match('/^(?:'
        . 'p[\s.,]*o[\s.,]*(?:b(?:ox|x)?\b|drawer\b|#|\d)'
        . '|post(?:al)?\s+(?:office\s+)?box\b'
        . '|p[\s.,]*b[\s.,]*(?:#|\d)'
        . '|(?:rr|hc|rte?|route|rural\s+route)\b[\s.,]*(?:#|no\b\.?|box\b|\d)'
        . '|(?:caixa|cx\.?)\s*postal\b|(?:apartado|apdo\.?)\s*(?:postal\b|\d)'
        . '|ص\s*\.?\s*ب(?!\p{L})|صندوق\s+(?:ال)?بريد'
        . ')/u', $address);

    return ($box === 1) ? 'po box' : 'street address';
}
// The label of RSS role $role, from its capitalised key: ucwords() works
// byte by byte and turns the Turkish "içerik" into "Içerik". '' for none.
function pg_rss_field_label($role)
{
    $labels = array(
        'category'    => lang('Category'),
        'title'       => lang('Title'),
        'description' => lang('Description'),
        'media'       => lang('Media'),
        'content'     => lang('Content'),
    );
    return isset($labels[(string)$role]) ? $labels[(string)$role] : '';
}
function select_rss_field($rss_field = '')
{
    $rss_field_options = '';
    // put rss field types into an array
    $rss_field_options_in_array = array(
        '',
        'category',
        'title',
        'description',
        'media',
        'content'
    );
    // loop through each rss field type and build options for select list
    foreach ($rss_field_options_in_array as $rss_field_option_in_array) {
        $selected = '';
        // if rss field type is equal to the rss field value from the database, then select the option
        if ($rss_field_option_in_array == $rss_field) {
            $selected = ' selected="selected"';
        }
        if ($rss_field_options != '') {
            $rss_field_option_in_array_for_title = ' (' . $rss_field_option_in_array . ')';
        } else {
            $rss_field_option_in_array_for_title = '-' . lang(array('string' => 'Select {var:1}', 'vars' => lang('Element'))) . '-';
        }

        $rss_field_options .= '<option value="' . h($rss_field_option_in_array) . '"' . $selected . '>' . h(pg_rss_field_label($rss_field_option_in_array)) . $rss_field_option_in_array_for_title . '</option>';
    }
    return $rss_field_options;
}
// outputs checkboxes with labels for page types
function get_page_type_checkboxes_and_labels($set_page_type_values = array())
{
    $output = '';

    // This is also called for a brand new user, where no values exist yet.  Every key read
    // below is filled in with an empty string, which is the same value the checks treat as
    // "not set yet", so the defaults stay exactly as they were.
    foreach (array(
        'set_page_type_billing_information',
        'set_page_type_calendar_event_view',
        'set_page_type_calendar_view',
        'set_page_type_catalog',
        'set_page_type_catalog_detail',
        'set_page_type_custom_form',
        'set_page_type_custom_form_confirmation',
        'set_page_type_email_a_friend',
        'set_page_type_express_order',
        'set_page_type_folder_view',
        'set_page_type_form_item_view',
        'set_page_type_form_list_view',
        'set_page_type_form_view_directory',
        'set_page_type_order_form',
        'set_page_type_order_preview',
        'set_page_type_order_receipt',
        'set_page_type_photo_gallery',
        'set_page_type_shipping_address_and_arrival',
        'set_page_type_shipping_method',
        'set_page_type_shopping_cart') as $set_page_type_key) {
        if (isset($set_page_type_values[$set_page_type_key]) == false) {
            $set_page_type_values[$set_page_type_key] = '';
        }
    }

    $set_page_type_email_a_friend_checked = '';
    $set_page_type_calendar_style = '';
    // if email a friend is set to blank or if it is turned on, then check it's checkbox
    if (($set_page_type_values['set_page_type_email_a_friend'] == '') || ($set_page_type_values['set_page_type_email_a_friend'] == '1')) {
        $set_page_type_email_a_friend_checked = ' checked="checked"';
    }
    $set_page_type_folder_view_checked = '';
    // If folder view is set to blank or if it is turned on, then check it's checkbox.
    if (($set_page_type_values['set_page_type_folder_view'] == '') || ($set_page_type_values['set_page_type_folder_view'] == '1')) {
        $set_page_type_folder_view_checked = ' checked="checked"';
    }
    $set_page_type_photo_gallery_checked = '';
    // if photo gallery is set to blank or if it is turned on, then check it's checkbox
    if (($set_page_type_values['set_page_type_photo_gallery'] == '') || ($set_page_type_values['set_page_type_photo_gallery'] == '1')) {
        $set_page_type_photo_gallery_checked = ' checked="checked"';
    }
    // output basic page types
    $output .= '<div class="form-field"><input type="checkbox" name="set_page_type_standart" id="set_page_type_standart" value="1" class="check disabled" checked disabled readonly/><label class="" for="set_page_type_standart"> ' . lang('Standard') . '</label></div>

        <div class="form-field"><input type="checkbox" name="set_page_type_email_a_friend" id="set_page_type_email_a_friend" value="1" class="check  multiselect-checkbox"' . $set_page_type_email_a_friend_checked . ' /><label class="" for="set_page_type_email_a_friend"> ' . lang('Email a Friend') . '</label></div>

        <div class="form-field"><input type="checkbox" name="set_page_type_folder_view" id="set_page_type_folder_view" value="1" class="check  multiselect-checkbox"' . $set_page_type_folder_view_checked . ' /><label class="" for="set_page_type_folder_view"> ' . lang('Folder View') . '</label></div>

        <div class="form-field"><input type="checkbox" name="set_page_type_photo_gallery" id="set_page_type_photo_gallery" value="1" class="check  multiselect-checkbox"' . $set_page_type_photo_gallery_checked . ' /><label class="" for="set_page_type_photo_gallery"> ' . lang('Photo Gallery') . '</label></div>';
    // if forms module is active, then display forms page types
    if (FORMS == true) {
        $set_page_type_custom_form_checked = '';
        // if custom form is set to blank or if it is turned on, then check it's checkbox
        if (($set_page_type_values['set_page_type_custom_form'] == '') || ($set_page_type_values['set_page_type_custom_form'] == '1')) {
            $set_page_type_custom_form_checked = ' checked="checked"';
        }
        $set_page_type_custom_form_confirmation_checked = '';
        // if custom form confirmation is set to blank or if it is turned on, then check it's checkbox
        if (($set_page_type_values['set_page_type_custom_form_confirmation'] == '') || ($set_page_type_values['set_page_type_custom_form_confirmation'] == '1')) {
            $set_page_type_custom_form_confirmation_checked = ' checked="checked"';
        }
        $set_page_type_form_list_view_checked = '';
        // if form list view is set to blank or if it is turned on, then check it's checkbox
        if (($set_page_type_values['set_page_type_form_list_view'] == '') || ($set_page_type_values['set_page_type_form_list_view'] == '1')) {
            $set_page_type_form_list_view_checked = ' checked="checked"';
        }
        $set_page_type_form_item_view_checked = '';
        // if form item view is set to blank or if it is turned on, then check it's checkbox
        if (($set_page_type_values['set_page_type_form_item_view'] == '') || ($set_page_type_values['set_page_type_form_item_view'] == '1')) {
            $set_page_type_form_item_view_checked = ' checked="checked"';
        }
        $set_page_type_form_view_directory_checked = '';
        // if form view directory is set to blank or if it is turned on, then check it's checkbox
        if (($set_page_type_values['set_page_type_form_view_directory'] == '') || ($set_page_type_values['set_page_type_form_view_directory'] == '1')) {
            $set_page_type_form_view_directory_checked = ' checked="checked"';
        }
        $output .= '<div class="form-field"><input type="checkbox" name="set_page_type_custom_form" id="set_page_type_custom_form" value="1" class="check  multiselect-checkbox"' . $set_page_type_custom_form_checked . ' /><label class="" for="set_page_type_custom_form"> ' . lang('Custom Form') . '</label></div>

            <div class="form-field"><input type="checkbox" name="set_page_type_custom_form_confirmation" id="set_page_type_custom_form_confirmation" value="1" class="check  multiselect-checkbox"' . $set_page_type_custom_form_confirmation_checked . ' /><label class="" for="set_page_type_custom_form_confirmation"> ' . lang('Custom Form Confirmation') . '</label></div>

            <div class="form-field"><input type="checkbox" name="set_page_type_form_list_view" id="set_page_type_form_list_view" value="1" class="check  multiselect-checkbox"' . $set_page_type_form_list_view_checked . ' /><label class="" for="set_page_type_form_list_view"> ' . lang('Form List View') . '</label></div>

            <div class="form-field"><input type="checkbox" name="set_page_type_form_item_view" id="set_page_type_form_item_view" value="1" class="check  multiselect-checkbox"' . $set_page_type_form_item_view_checked . ' /><label class="" for="set_page_type_form_item_view"> ' . lang('Form Item View') . '</label></div>

            <div class="form-field"><input type="checkbox" name="set_page_type_form_view_directory" id="set_page_type_form_view_directory" value="1" class="check  multiselect-checkbox"' . $set_page_type_form_view_directory_checked . ' /><label class="" for="set_page_type_form_view_directory"> ' . lang('Form View Directory') . '</label></div>';
    }
    // if calendars module is active and user has access to calendars, then display calendars page types
    if (CALENDARS == true) {
        $set_page_type_calendar_view_checked = '';
        // if calendar view is set to blank or if it is turned on, then check it's checkbox
        if (($set_page_type_values['set_page_type_calendar_view'] == '') || ($set_page_type_values['set_page_type_calendar_view'] == '1')) {
            $set_page_type_calendar_view_checked = ' checked="checked"';
        }
        $set_page_type_calendar_event_view_checked = '';
        // if calendar event view is set to blank or if it is turned on, then check it's checkbox
        if (($set_page_type_values['set_page_type_calendar_event_view'] == '') || ($set_page_type_values['set_page_type_calendar_event_view'] == '1')) {
            $set_page_type_calendar_event_view_checked = ' checked="checked"';
        }
        $output .= '<div class="form-field" style="' . $set_page_type_calendar_style . '"><input type="checkbox" name="set_page_type_calendar_view" id="set_page_type_calendar_view" value="1" class="check  multiselect-checkbox"' . $set_page_type_calendar_view_checked . ' /><label class="" for="set_page_type_calendar_view"> ' . lang('Calendar View') . '</label></div>

            <div class="form-field" style="' . $set_page_type_calendar_style . '"><input type="checkbox" name="set_page_type_calendar_event_view" id="set_page_type_calendar_event_view" value="1" class="check  multiselect-checkbox"' . $set_page_type_calendar_event_view_checked . ' /><label class="" for="set_page_type_calendar_event_view"> ' . lang('Calendar Event View') . '</label></div>';
    }
    // if e-commerce module is active, then display e-commerce page types
    if (ECOMMERCE == true) {
        $set_page_type_catalog_checked = '';
        // if catalog is set to blank or if it is turned on, then check it's checkbox
        if (($set_page_type_values['set_page_type_catalog'] == '') || ($set_page_type_values['set_page_type_catalog'] == '1')) {
            $set_page_type_catalog_checked = ' checked="checked"';
        }
        $set_page_type_catalog_detail_checked = '';
        // if catalog detail is set to blank or if it is turned on, then check it's checkbox
        if (($set_page_type_values['set_page_type_catalog_detail'] == '') || ($set_page_type_values['set_page_type_catalog_detail'] == '1')) {
            $set_page_type_catalog_detail_checked = ' checked="checked"';
        }
        $set_page_type_express_order_checked = '';
        // if express order is set to blank or if it is turned on, then check it's checkbox
        if (($set_page_type_values['set_page_type_express_order'] == '') || ($set_page_type_values['set_page_type_express_order'] == '1')) {
            $set_page_type_express_order_checked = ' checked="checked"';
        }
        $set_page_type_order_form_checked = '';
        // if order form is set to blank or if it is turned on, then check it's checkbox
        if (($set_page_type_values['set_page_type_order_form'] == '') || ($set_page_type_values['set_page_type_order_form'] == '1')) {
            $set_page_type_order_form_checked = ' checked="checked"';
        }
        $set_page_type_shopping_cart_checked = '';
        // if shopping cart is set to blank or if it is turned on, then check it's checkbox
        if (($set_page_type_values['set_page_type_shopping_cart'] == '') || ($set_page_type_values['set_page_type_shopping_cart'] == '1')) {
            $set_page_type_shopping_cart_checked = ' checked="checked"';
        }
        $set_page_type_shipping_address_and_arrival_checked = '';
        // if shipping address and arrival is set to blank or if it is turned on, then check it's checkbox
        if (($set_page_type_values['set_page_type_shipping_address_and_arrival'] == '') || ($set_page_type_values['set_page_type_shipping_address_and_arrival'] == '1')) {
            $set_page_type_shipping_address_and_arrival_checked = ' checked="checked"';
        }
        $set_page_type_shipping_method_checked = '';
        // if shipping method is set to blank or if it is turned on, then check it's checkbox
        if (($set_page_type_values['set_page_type_shipping_method'] == '') || ($set_page_type_values['set_page_type_shipping_method'] == '1')) {
            $set_page_type_shipping_method_checked = ' checked="checked"';
        }
        $set_page_type_billing_information_checked = '';
        // if billing information is set to blank or if it is turned on, then check it's checkbox
        if (($set_page_type_values['set_page_type_billing_information'] == '') || ($set_page_type_values['set_page_type_billing_information'] == '1')) {
            $set_page_type_billing_information_checked = ' checked="checked"';
        }
        $set_page_type_order_preview_checked = '';
        // if order preview is set to blank or if it is turned on, then check it's checkbox
        if (($set_page_type_values['set_page_type_order_preview'] == '') || ($set_page_type_values['set_page_type_order_preview'] == '1')) {
            $set_page_type_order_preview_checked = ' checked="checked"';
        }
        $set_page_type_order_receipt_checked = '';
        // if order receipt is set to blank or if it is turned on, then check it's checkbox
        if (($set_page_type_values['set_page_type_order_receipt'] == '') || ($set_page_type_values['set_page_type_order_receipt'] == '1')) {
            $set_page_type_order_receipt_checked = ' checked="checked"';
        }
        $output .= '<div class="form-field"><input type="checkbox" name="set_page_type_catalog" id="set_page_type_catalog" value="1" class="check  multiselect-checkbox"' . $set_page_type_catalog_checked . ' /><label class="" for="set_page_type_catalog"> ' . lang('Catalog') . '</label></div>

            <div class="form-field"><input type="checkbox" name="set_page_type_catalog_detail" id="set_page_type_catalog_detail" value="1" class="check  multiselect-checkbox"' . $set_page_type_catalog_detail_checked . ' /><label class="" for="set_page_type_catalog_detail"> ' . lang('Catalog Detail') . '</label></div>

            <div class="form-field"><input type="checkbox" name="set_page_type_express_order" id="set_page_type_express_order" value="1" class="check  multiselect-checkbox"' . $set_page_type_express_order_checked . ' /><label class="" for="set_page_type_express_order"> ' . lang('Express Order') . '</label></div>

            <div class="form-field"><input type="checkbox" name="set_page_type_order_form" id="set_page_type_order_form" value="1" class="check  multiselect-checkbox"' . $set_page_type_order_form_checked . ' /><label class="" for="set_page_type_order_form"> ' . lang('Order Form') . '</label></div>

            <div class="form-field"><input type="checkbox" name="set_page_type_shopping_cart" id="set_page_type_shopping_cart" value="1" class="check  multiselect-checkbox"' . $set_page_type_shopping_cart_checked . ' /><label class="" for="set_page_type_shopping_cart"> ' . lang('Shopping Cart') . '</label></div>

            <div class="form-field"><input type="checkbox" name="set_page_type_shipping_address_and_arrival" id="set_page_type_shipping_address_and_arrival" value="1"' . $set_page_type_shipping_address_and_arrival_checked . ' class="check  multiselect-checkbox" /><label class="" for="set_page_type_shipping_address_and_arrival"> ' . lang('Shipping Address and Arrival') . '</label></div>

            <div class="form-field"><input type="checkbox" name="set_page_type_shipping_method" id="set_page_type_shipping_method" value="1" class="check  multiselect-form-check-input  multiselect-checkbox"' . $set_page_type_shipping_method_checked . ' /><label class="" for="set_page_type_shipping_method"> ' . lang('Shipping Method') . '</label></div>

            <div class="form-field"><input type="checkbox" name="set_page_type_billing_information" id="set_page_type_billing_information" value="1" class="check  multiselect-checkbox"' . $set_page_type_billing_information_checked . ' /><label class="" for="set_page_type_billing_information"> ' . lang('Billing Information') . '</label></div>

            <div class="form-field"><input type="checkbox" name="set_page_type_order_preview" id="set_page_type_order_preview" value="1" class="check  multiselect-checkbox"' . $set_page_type_order_preview_checked . ' /><label class="" for="set_page_type_order_preview"> ' . lang('Order Preview') . '</label></div>

            <div class="form-field"><input type="checkbox" name="set_page_type_order_receipt" id="set_page_type_order_receipt" value="1" class="check  multiselect-checkbox"' . $set_page_type_order_receipt_checked . ' /><label class="" for="set_page_type_order_receipt"> ' . lang('Order Receipt') . '</label></div>';
    }
    return $output;
}
// this function is responsible for building options for the filters picklist
function get_filter_options($filters_in_array, $current_filter)
{
    $output = '';
    // loop through each of the filters in the array, and build the picklist options
    foreach ($filters_in_array as $filter_value => $filter_name) {
        $selected = '';
        // if the filter value is equal to the current filter, then select the option
        if ($filter_value == $current_filter) {
            $selected = ' selected="selected"';
        }
        // output the option
        $output .= '<option value="' . $filter_value . '"' . $selected . '>' . $filter_name . '</option>';
    }
    return $output;
}
// Create function that can be used to build the options for a pick list of themes.
function get_theme_options()
{
    $theme_options = array();
    $theme_options[''] = '';
    // Get all themes.
    $themes = db_items("SELECT

            id,

            name

        FROM files

        WHERE

            (type = 'css')

            AND (design = '1')

        ORDER BY name ASC");
    // Loop through the themes in order to prepare options.
    foreach ($themes as $theme) {
        $theme_options[h($theme['name'])] = $theme['id'];
    }
    return $theme_options;
}
/**
 * The table holding a page form's settings row (form_name, quiz), or '' when
 * the form has none.
 *
 * The legacy field screens built the name from the page type
 * ("<page_type>_pages"). A form drawn in the visual designer sits on a page
 * that keeps page_type 'standard', so that sent them to standard_pages, which
 * does not exist. A custom form's row is always in custom_form_pages, whatever
 * the page type; only the four tables below carry a form name.
 */
function pg_form_settings_table($page_type, $form_type)
{
    if ($form_type === 'custom') {
        return 'custom_form_pages';
    }

    switch ($page_type) {
        case 'express order':
            return 'express_order_pages';
        case 'shipping address and arrival':
            return 'shipping_address_and_arrival_pages';
        case 'billing information':
            return 'billing_information_pages';
    }

    return '';
}

/**
 * Is this page's form drawn in the visual designer?
 *
 * Yes for a page that pg_form_page_sql() counts as a form page and whose type
 * is not the legacy 'custom form'. Its fields are derived from the canvas on
 * every design save (pg_cf_reconcile_page_form()), so the legacy field screens
 * show them without changing them: an edit made there would be overwritten.
 */
function pg_page_has_designer_form($page_id)
{
    $page_id = (int) $page_id;

    if (($page_id <= 0) || !function_exists('pg_form_page_sql') || !pg_cf_page_form_ready()) {
        return false;
    }

    return (int) db_value(
        "SELECT COUNT(*)
        FROM page
        WHERE
            (page.page_id = '" . $page_id . "')
            AND (page.page_type <> 'custom form')
            AND " . pg_form_page_sql('page')) > 0;
}
/**
 * Stop a field screen that would add or delete fields on a page that has no
 * form it may change: a designer form (its fields come from the canvas, so a
 * change made here would be undone by the next design save) or a page with no
 * form at all. Does not return.
 */
function pg_form_fields_refuse_page($page_id)
{
    if (pg_page_has_designer_form($page_id)) {
        output_error(
            lang('The fields of this form are edited in the Page Design Studio.')
            . ' <a href="' . h(pg_page_edit_url_by_id($page_id)) . '">' . lang('Open in the Page Design Studio') . '</a>');
    }

    output_error(lang('This page has no form.'), 404);
}

// The name of a form field type, as the field screens show it.
function get_field_type_name($field_type)
{
    switch ($field_type) {
        case 'text box':
            return lang('Text Box');
            break;
            
        case 'text area':
            return lang('Text Area');
            break;
        
        case 'pick list':
            return lang('Pick List');
            break;
        
        case 'radio button':
            return lang('Radio Button');
            break;
        
        case 'check box':
            return lang('Check Box');
            break;
            
        case 'file upload':
            return lang('File Upload');
            break;
            
        case 'date':
            return lang('Date');
            break;
            
        case 'date and time':
            return lang('Date & Time');
            break;
            
        case 'email address':
            return lang('E-mail Address');
            break;
        
        case 'information':
            return lang('Information');
            break;
            
        case 'time':
            return lang('Time');
            break;

        case 'signature':
            return lang('Signature');
            break;

        default:
            return h($field_type);
    }
}

// Whether a row read from an import file holds no value: fgetcsv() gives
// array(null) for a blank line and empty strings for a row of commas.
// Import Submitted Forms passes over such a row instead of creating an
// empty submitted form for it.
function pg_import_row_is_blank($row)
{
    foreach ((array) $row as $cell) {
        if (trim((string) $cell) !== '') {
            return false;
        }
    }

    return true;
}

// Whether a stored picture value is a file name worth looking up in the
// files table: an http(s) address names no file of this site.
function pg_stored_file_needs_check($value)
{
    $value = (string) $value;

    return ($value !== '') && !preg_match('/^https?:\/\//i', $value);
}

// The option a picture picker appends, selected, for a stored value its list
// does not offer, so a Save cannot clear it. A file name that no files row
// carries any more (renamed, converted or deleted) is marked, so the picker
// does not look as if the picture were still there. A picker lists only some
// types, so "not in the list" alone is no sign the file is gone; the caller
// asks the files table and passes $file_exists.
function pg_stored_file_option($value, $file_exists)
{
    $value = (string) $value;
    $label = h($value);

    if (!$file_exists && pg_stored_file_needs_check($value)) {
        $label .= ' ' . lang('(file not found)');
    }

    return '<option value="' . h($value) . '" selected="selected">' . $label . '</option>';
}

// Whether a files row carries this name.
function pg_stored_file_exists($value)
{
    if (!pg_stored_file_needs_check($value)) {
        return true;
    }

    return (int) db_value("SELECT COUNT(*) FROM files WHERE name = '" . e((string) $value) . "'") > 0;
}

/**
 * Count one E-mail a Friend attempt on the visitor's daily allowance and say
 * whether it is over the limit (ten a day). Counting and testing are one
 * atomic step (waf_rate_record() is a single INSERT ... ON DUPLICATE KEY
 * UPDATE) taken before the mail goes, so parallel requests cannot all read
 * room under the limit and all send. An IPv6 visitor is counted by the /64
 * (waf_ip_subject()), so the addresses of one network share one allowance.
 * A refused attempt is counted too. Fails open: a counter that cannot be
 * written answers 0.
 *
 * @param string        $ip     The visitor's address (pg_auth_request_address())
 * @param callable|null $record (subject, scope, window) => new total;
 *                              waf_rate_record() when null
 * @return bool True when this attempt is over the limit
 */
function pg_eaf_limit_take($ip, $record = null)
{
    $live = ($record === null);

    if ($live) {
        if (!function_exists('waf_rate_record')) {
            return false;
        }

        $record = 'waf_rate_record';
    }

    $subject = function_exists('waf_ip_subject') ? waf_ip_subject((string) $ip) : (string) $ip;
    $over = ((int) call_user_func($record, $subject, 'eaf', 86400) > 10);

    // The firewall's sweep runs only while the firewall is on; this counter
    // works without it, so it brings its own, as the form limits do.
    if ($live && function_exists('waf_rate_sweep') && (mt_rand(1, 50) === 1)) {
        waf_rate_sweep();
    }

    return $over;
}

/**
 * Log a refusal by E-mail a Friend's daily limit in the firewall log and in
 * data/firewall.log, so the limit never refuses silently.
 *
 * @param string $ip The visitor's address
 * @return void
 */
function pg_eaf_limit_log($ip)
{
    if (function_exists('waf_log_event') && isset(db::$con) && db::$con) {
        waf_log_event('rate', 'form-eaf', 'rate', 5, 'email_a_friend.php', '10/day');
    }

    if (function_exists('waf_text_log')) {
        waf_text_log('DENY', (string) $ip, array('status' => 429, 'rule' => 'form-eaf'));
    }
}

/**
 * The link an E-mail a Friend mail carries: a link on this site, moved onto
 * the configured host, or '' when it is not one (the caller links the home
 * page). A link on the host the visitor browses keeps its page, so an alias
 * or a www. host does not turn it into the home page; the mail still never
 * names a host the request chose (platform/hostname-in-mail-links.md). Only
 * http and https are taken, and a link with white space or control
 * characters is refused, so it cannot add lines of text to the mail.
 *
 * @param mixed  $url          The posted link (or the screen's referer)
 * @param string $site_host    HOSTNAME_SETTING
 * @param string $request_host HOSTNAME, the host the visitor browses
 * @param string $scheme       URL_SCHEME
 * @return string
 */
function pg_eaf_link_url($url, $site_host, $request_host, $scheme)
{
    if (!is_string($url) || ($url === '') || preg_match('/[\s\x00-\x1F\x7F]/', $url)) {
        return '';
    }

    $parts = parse_url($url);

    if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])
        || !in_array(strtolower($parts['scheme']), array('http', 'https'), true)) {
        return '';
    }

    $host = strtolower($parts['host']);
    $authority = $host . (isset($parts['port']) ? ':' . $parts['port'] : '');
    $ours = array_filter(array(strtolower((string) $site_host), strtolower((string) $request_host)), 'strlen');

    if (!in_array($authority, $ours, true) && !in_array($host, $ours, true)) {
        return '';
    }

    return $scheme . $site_host
        . ((isset($parts['path']) && ($parts['path'] !== '')) ? $parts['path'] : '/')
        . (isset($parts['query']) ? '?' . $parts['query'] : '')
        . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
}

// Whether a form list view page lists its records now. A page with neither
// search nor a usable browse (a browse field with at least one filter) has
// nothing for the visitor to do first, so it always lists; otherwise it lists
// when "Show Results by Default" is on or the visitor has browsed or searched.
function pg_form_list_view_shows_results($search, $browse_enabled, $show_results_by_default, $visitor_filtered)
{
    if ((int) $search === 0 && !$browse_enabled) {
        return true;
    }
    return (int) $show_results_by_default === 1 || (bool) $visitor_filtered;
}

// Returns an SQL condition that is true when $column_sql holds the viewer's
// e-mail address. Callers give the viewer's proven address
// (pg_proven_email_address()). A blank address never matches: a viewer
// without a stored or a proven address gets a condition that is always false, and a blank column value
// (a record without a contact e-mail, a watcher row stored by user id) is
// never taken as the viewer's address.
function pg_viewer_email_match_sql($column_sql, $email_address)
{
    $email_address = trim((string) $email_address);

    if ($email_address === '') {
        return '(TRUE = FALSE)';
    }

    return '((' . pg_email_address_sql($column_sql, $email_address) . ") AND ($column_sql != ''))";
}
