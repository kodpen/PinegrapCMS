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
$user = validate_user();

$output = '';

// Without a region type the answer stays empty, as before, without the PHP
// notice.
switch ($_GET['region_type'] ?? '') {
    // if type is pregion
    case 'pregion':
        // get region information
        $query =
            "SELECT
                pregion.pregion_content,
                pregion.pregion_page as page_id,
                page.page_folder as folder_id
            FROM pregion
            LEFT JOIN page ON pregion.pregion_page = page.page_id
            WHERE pregion.pregion_id = ?";
        $result = db_q($query, array((string) ($_GET['region_id'] ?? ''))) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        
        $pregion_content = $row['pregion_content'];
        $page_id = $row['page_id'];
        $folder_id = $row['folder_id'];
        
        // if the user does not have access to this page region, then output a notice to give the user
        if (pg_page_edit_access($page_id, $folder_id) == false) {
            log_activity(lang('access denied to edit region because user does not have access to modify folder that page is in'), $_SESSION['sessionusername']);
            output_error(lang('Access denied.'));
            
        // else the user has access so set output
        } else {
            $output = $pregion_content;
        }
        break;
    
    // if type is cregion
    case 'cregion':
        $cregion_id = (int)(isset($_GET['region_id']) ? $_GET['region_id'] : 0);
        $row = db_item("SELECT cregion_name, cregion_content, cregion_designer_type FROM cregion WHERE cregion_id = '" . $cregion_id . "'");

        if (!is_array($row)) {
            output_error(lang('Access denied.'));
        }

        // A designer region is design, not content: the screens that open one
        // require the designer role, so does reading it here for the inline editor.
        if (($row['cregion_designer_type'] == 'yes') && ($user['role'] > 1)) {
            log_activity(lang(array('string' => 'access denied because user does not have access to edit designer region ({var:1})', 'vars' => array($row['cregion_name']))), $_SESSION['sessionusername']);
            output_error(lang('Access denied.'));
        }

        // if user has a user role and if they do not have access to this common region, then user does not have access to edit region, so output error
        if (($user['role'] == 3) && (in_array($cregion_id, get_items_user_can_edit('common_regions', $user['id'])) == FALSE)) {
            log_activity(lang(array('string' => 'access denied because user does not have access to edit common region ({var:1})', 'vars' => array($row['cregion_name']))), $_SESSION['sessionusername']);
            output_error(lang('Access denied.'));
        
        // else the user has access to output the content
        } else {
            $output = $row['cregion_content'];
        }
        break;

    // if type is system_region_header
    case 'system_region_header':
        // get system region header content
        $query =
            "SELECT
                system_region_header,
                page_folder as folder_id
            FROM page
            WHERE page_id = ?";
        $result = db_q($query, array((string) ($_GET['region_id'] ?? ''))) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        
        $system_region_header = $row['system_region_header'];
        $folder_id = $row['folder_id'];
        
        // if the user does not have access to the page, then output a notice to the user
        if (pg_page_edit_access($_GET['region_id'] ?? 0, $folder_id) == false) {
            log_activity(lang('access denied to edit system region header because user does not have access to modify folder that page is in'), $_SESSION['sessionusername']);
            output_error(lang('Access denied.'));
            
        // else the user has access so set output
        } else {
            $output = $system_region_header;
        }

        break;

    // if type is system_region_footer
    case 'system_region_footer':
        // get system region footer content
        $query =
            "SELECT
                system_region_footer,
                page_folder as folder_id
            FROM page
            WHERE page_id = ?";
        $result = db_q($query, array((string) ($_GET['region_id'] ?? ''))) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        
        $system_region_footer = $row['system_region_footer'];
        $folder_id = $row['folder_id'];
        
        // if the user does not have access to the page, then output a notice to the user
        if (pg_page_edit_access($_GET['region_id'] ?? 0, $folder_id) == false) {
            log_activity(lang('access denied to edit system region footer because user does not have access to modify folder that page is in'), $_SESSION['sessionusername']);
            output_error(lang('Access denied.'));
            
        // else the user has access so set output
        } else {
            $output = $system_region_footer;
        }
        
        break;
}

// replace {path} placeholders with actual path so content works correctly in rich-text editor
// and then print the output
print prepare_rich_text_editor_content_for_output($output);
?>