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
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/theme_preview.php');

$user = validate_user();
validate_area_access($user, 'manager');

validate_token_field();

// The theme is one value; one sent as an array (?id[]=x) counts as not given.
// Kept in the session, it broke the preview panel of every page after it.
pg_request_single_values(array('mode', 'id'));

// do different things depending on mode
switch (($_GET['mode'] ?? '')) {
    // if the user has selected to preview a theme, then do that
    case 'preview':
        // '' is the "-None-" option, a number a theme. An id that names no
        // theme (deleted, another kind of file, typed by hand) is previewed
        // as the activated theme, as an id not given is: kept in the session
        // it linked the site's home page as every page's stylesheet.
        $requested_theme_id = pg_theme_preview_requested_id($_GET['id'] ?? null);

        if (($requested_theme_id !== null) && ($requested_theme_id !== '') && !pg_theme_preview_theme_exists($requested_theme_id)) {
            $requested_theme_id = null;
        }

        // if a theme ID was not passed, then set the user to preview the activated desktop theme
        if ($requested_theme_id === null) {
            // do things differently based on the device type (i.e. desktop or mobile)
            switch ($_SESSION['software']['device_type'] ?? '') {
                // if the device type is desktop then get the activated desktop theme id
                case 'desktop':
                default:
                    $query = "SELECT id FROM files WHERE activated_desktop_theme = '1'";
                    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
                    
                    break;
                
                // if the device type is mobile, then get the activated mobile theme id
                // and fall back to the activated desktop theme if necessary
                case 'mobile':
                    $query = "SELECT id FROM files WHERE activated_mobile_theme = '1'";
                    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

                    // if an activated mobile theme could not be found, then get activated desktop theme id
                    if (mysqli_num_rows($result) == 0) {
                        $query = "SELECT id FROM files WHERE activated_desktop_theme = '1'";
                        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
                    }

                    break;
            }

            // if an activated theme was found, then set theme in the session
            if (mysqli_num_rows($result) != 0) {
                $row = mysqli_fetch_assoc($result);
                $_SESSION['software']['preview_theme_id'] = $row['id'];

            // Otherwise an activated theme was not found, so set it to the "none" theme,
            // so the theme preview pick list will still appear.
            } else {
                $_SESSION['software']['preview_theme_id'] = '';
            }

        // else a theme ID was passed, so set it in the session
        } else {
            $_SESSION['software']['preview_theme_id'] = $requested_theme_id;
        }
        
        // send user back to where they came from, so the user can preview the theme
        header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($_GET['send_to'] ?? ''));
        exit();
        
        break;
    
    // if the user has selected to cancel the theme preview, then do that
    case 'cancel':
        // remove the session values
        unset($_SESSION['software']['preview_theme_id']);
        unset($_SESSION['software']['preview_style']);
        
        // send user back to where they came from
        header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($_GET['send_to'] ?? ''));
        exit();
        
        break;
}
?>