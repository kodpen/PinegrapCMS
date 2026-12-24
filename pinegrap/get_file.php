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

// This script is dispatched by router.php, which defines the db class and
// opens the connection before requiring it. get_file.php is a real file, so
// the rewrite rules let a direct request reach it without the router; that
// request has no database at all and would die on the first query below.
// Answer it with a plain 404 instead: files are served by their own URL.
if (!class_exists('db', false)) {
    header('HTTP/1.1 404 Not Found');
    exit;
}

// Shared sign-in primitives (pg_auth_token_verify, pg_load_user_row and the
// token revoke) and the folder access checks (get_access_control_type,
// check_view_access, check_edit_access, check_private_access). This file
// still never loads functions.php; both moved to includes/authentication.php
// so both sides run the same code, and our local db()/db_value()/db_item()/
// db_items()/escape() below are exactly what it needs.
require_once(dirname(__FILE__) . '/includes/authentication.php');

// Get config settings.
$query =
    "SELECT
        url_scheme,
        hostname,
        timezone
    FROM config";
$result = mysqli_query(db::$con, $query) or output_error('Query failed.');
$row = mysqli_fetch_assoc($result);
define('URL_SCHEME', $row['url_scheme']);
define('HOSTNAME_SETTING', $row['hostname']);
define('TIMEZONE', $row['timezone']);

// lang() and the software language, which init.php would otherwise provide:
// the access lines this file writes to the site log are read in the panel.
// The router read the whole config row ($router_config_row) before it
// dispatched here.
if (!defined('PG_FUNCTIONS_DIR')) {
    define('PG_FUNCTIONS_DIR', dirname(__FILE__));
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/lang_files.php');
// As init.php does: a PHP worker hands on the memory of the request before.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/memory_limit.php');
pg_memory_limit_raise();
require_once(PG_FUNCTIONS_DIR . '/includes/fn/lang.php');
// The forwarded-scheme parser and the peer trust check, which the local
// check_if_request_is_secure() below decides with, and the request's address
// the local get_request_uri() reads.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/request_scheme.php');
pg_software_language_define(isset($router_config_row['software_language']) ? $router_config_row['software_language'] : '');

// If this request was made over the web instead of a cron job,
// then deal with forcing secure mode and starting session.
if (!empty($_SERVER['HTTP_HOST'])) {

    // Determine if request is secure or not.
    $secure_request = check_if_request_is_secure();

    // Safe access to secure_mode query param (default: null)
    $secure_mode = isset($_GET['secure_mode']) ? $_GET['secure_mode'] : null;

    // If secure mode is enabled, and the visitor is not in secure mode,
    // and REQUIRE_SECURE_MODE has not been disabled in the config.php file,
    // then don't complete this request for the visitor.
    if (
        (URL_SCHEME === 'https://')
        && ($secure_request === false)
        && (
            (defined('REQUIRE_SECURE_MODE') === false)
            || (REQUIRE_SECURE_MODE !== false)
        )
    ) {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            output_error(
                'Sorry, this website does not allow insecure requests. Please submit the form to a secure address (i.e. "https" instead of "http").',
                403
            );

        // Redirect loop guard - see the matching block in init.php.
        } elseif (pg_forwarded_https($_SERVER) === TRUE) {
            initialize_url_constants();
            // The whole page in the language chosen without the database,
            // its title and "Error:" label included.
            $loop_guard_language = pg_secure_mode_loop_guard_language();
            http_response_code(500);
            echo pg_secure_mode_loop_guard_page(
                PATH . SOFTWARE_DIRECTORY . '/test_secure_mode.php',
                $loop_guard_language,
                pg_secure_mode_loop_guard_translator($loop_guard_language)
            );
            exit();
        } else {
            initialize_url_constants();
            // Temporary redirect - a 301 would be cached by the browser and would keep
            // looping even after the server side has been fixed.
            header('Location: https://' . HOSTNAME_SETTING . pg_uri_ascii(get_request_uri()), true, 302);
            exit();
        }

    // Otherwise, on a site without Secure Mode, a secure request asking for
    // secure_mode=false is sent to the plain address. A Secure Mode site never
    // sends a visitor to http (the parameter is ignored there), and the switch
    // is temporary: a 301 would stay cached in the visitor's browser.
    } elseif (
        (URL_SCHEME !== 'https://')
        && ($secure_request === true)
        && ($secure_mode === 'false')
    ) {
        header('Location: http://' . HOSTNAME_SETTING . pg_uri_ascii(get_request_uri()), true, 302);
        exit();
    }

    // If secure mode is enabled, then setup the session cookie
    if (URL_SCHEME === 'https://') {
        ini_set('session.cookie_secure', '1');
    }

    // If PHP version is greater or equal to 5.2.0 then set HttpOnly flag
    if (version_compare(PHP_VERSION, '5.2.0', '>=')) {
        ini_set('session.cookie_httponly', '1');
    }

    // Start session after secure mode checks
    pg_session_install_open();
}

$file = array();
// A missing or array-valued name (?name[]=x) is no file: escape() takes a
// string only.
$file['name'] = (isset($_GET['name']) && is_string($_GET['name'])) ? $_GET['name'] : '';

// Check to see if file exists in database and get file info.
// We get the official name of the file, even though we already have the name
// so that we have the name with the proper case so further below
// when we check if the file exists on the file system, that check will be successful
// on case-sensitive operating systems (e.g. Unix).  This is necessary,
// because the visitor might not request the file with the correct case.
// Where the bytes are (files.storage, 2026.11.0): until the upgrade has run
// the columns are missing and the query fails (false, mysqli reporting is
// off), so the file is read as local with the older query.
$query =
    "SELECT
        id,
        name,
        folder AS folder_id,
        attachment,
        type,
        size,
        storage,
        storage_key
    FROM files
    WHERE name = '" . escape($file['name']) . "'";
$result = @mysqli_query(db::$con, $query);

if ($result === false) {
    $query =
        "SELECT
            id,
            name,
            folder AS folder_id,
            attachment
        FROM files
        WHERE name = '" . escape($file['name']) . "'";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
}

// if the file does not exist, then output error
if (mysqli_num_rows($result) == 0) {
    output_error(get_file_text('Sorry, the file that you requested does not exist. It might have recently been deleted or the address might be incorrect.'), 404);
}

$row = mysqli_fetch_assoc($result);

$file['id'] = $row['id'];
$file['name'] = $row['name'];
$file['folder_id'] = $row['folder_id'];
$file['attachment'] = $row['attachment'];
$file['type'] = isset($row['type']) ? (string) $row['type'] : '';
$file['size'] = isset($row['size']) ? (int) $row['size'] : 0;
$file['stored'] = isset($row['storage']) && ($row['storage'] === 's3') && !empty($row['storage_key']);
$file['storage_key'] = $file['stored'] ? (string) $row['storage_key'] : '';

// The DKIM signing key lives in the file directory so the mailer can read it,
// and older installations registered it in a public folder. It must never
// leave the server, whatever folder its record sits in.
if (mb_strtolower($file['name']) === 'dkim.key') {
    output_error(get_file_text('Sorry, the file that you requested does not exist. It might have recently been deleted or the address might be incorrect.'), 404);
}

// A document the ERP keeps (an issued invoice, a delivery note, an e-document,
// a reconciliation letter) sits in the file directory with no folder, and a
// file with no folder is otherwise public. It is personal data, so it is only
// served to a signed-in user with the ERP right, and to anyone else it does
// not exist. Every such file is named "erp-..." (includes/erp/archive.php), so
// the column is only asked about for those; before 4.65 the query fails and
// nothing is an ERP file.
$erp_document = false;

if (strncasecmp($file['name'], 'erp-', 4) === 0) {
    $erp_result = mysqli_query(db::$con, "SELECT erp_doc_type FROM files WHERE id = '" . (int) $file['id'] . "'");
    $erp_row = ($erp_result !== false) ? mysqli_fetch_assoc($erp_result) : null;

    if (is_array($erp_row) && ((string) $erp_row['erp_doc_type'] !== '')) {
        $erp_document = true;

        if (defined('USER_LOGGED_IN') == false) {
            initialize_user();
        }

        $erp_user = (USER_LOGGED_IN == true) ? pg_load_user_row((int) USER_ID) : null;

        if (!is_array($erp_user) || ((int) $erp_user['role'] >= 3 && empty($erp_user['manage_erp']))) {
            output_error(get_file_text('Sorry, the file that you requested does not exist. It might have recently been deleted or the address might be incorrect.'), 404);
        }
    }
}

// A file posted into a workspace channel. Since 4.82 it sits in the channel's
// folder under the private "Workspace" folder, and the folder's own private
// access decides (staff, and the channel's basic-user members, who are given
// it); what that cannot say is that anyone in the team may open the files of
// a public channel, so that is allowed here. The same goes for the folder of
// a personal note (4.110) that is shared in a public channel: its channel's
// readers may read the note, so they may open its files. An attachment from
// before, with no folder and named "ws-<channel>-<time>-<random>", is served
// to the channel's readers only (and staff who opened it for inspection), and
// not at all once its message was deleted. Before 4.80 the queries fail and
// nothing is a workspace file.
$workspace_file = false;

// Set when a page built in the visual editor opened a submitted form's file.
$designed_attachment = false;

if ($erp_document === false) {
    $ws_row = null;
    $ws_legacy = false;

    if ((int) $file['folder_id'] > 0) {
        $ws_result = @mysqli_query(db::$con, "SELECT id AS channel_id, kind, 0 AS deleted_at FROM ws_channels
            WHERE folder_id = '" . (int) $file['folder_id'] . "' AND folder_id > 0 LIMIT 1");
        $ws_row = ($ws_result !== false) ? mysqli_fetch_assoc($ws_result) : null;

        // A channel's own note is read by whoever reads its channel, and no
        // share of it counts (ws_note_access_of()). Before the channel notes
        // step there is no owner_channel_id and the query fails.
        if (!is_array($ws_row)) {
            $ws_result = @mysqli_query(db::$con, "SELECT c.id AS channel_id, c.kind, 0 AS deleted_at
                FROM ws_notes n
                INNER JOIN ws_channels c ON c.id = n.owner_channel_id
                WHERE n.folder_id = '" . (int) $file['folder_id'] . "' AND n.folder_id > 0 AND n.owner_channel_id > 0
                LIMIT 1");
            $ws_row = ($ws_result !== false) ? mysqli_fetch_assoc($ws_result) : null;
        }

        if (!is_array($ws_row)) {
            $ws_result = @mysqli_query(db::$con, "SELECT c.id AS channel_id, c.kind, 0 AS deleted_at
                FROM ws_notes n
                INNER JOIN ws_note_shares s ON s.note_id = n.id AND s.channel_id > 0
                INNER JOIN ws_channels c ON c.id = s.channel_id AND c.kind = 'public'
                WHERE n.folder_id = '" . (int) $file['folder_id'] . "' AND n.folder_id > 0
                LIMIT 1");
            $ws_row = ($ws_result !== false) ? mysqli_fetch_assoc($ws_result) : null;
        }
    } elseif (preg_match('/^ws-[0-9]+-[0-9]+-[0-9a-f]+\./i', $file['name'])) {
        $ws_legacy = true;
        $ws_result = @mysqli_query(db::$con, "SELECT m.channel_id, m.deleted_at, c.kind
            FROM files f
            LEFT JOIN ws_messages m ON m.file_id = f.id
            LEFT JOIN ws_channels c ON c.id = m.channel_id
            WHERE f.id = '" . (int) $file['id'] . "'
            ORDER BY m.id
            LIMIT 1");
        $ws_row = ($ws_result !== false) ? mysqli_fetch_assoc($ws_result) : null;
    }

    if (is_array($ws_row)) {
        if (defined('USER_LOGGED_IN') == false) {
            initialize_user();
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/workspace_file_gate.php');

        $ws_user = (USER_LOGGED_IN == true) ? pg_load_user_row((int) USER_ID) : null;
        $ws_member = false;
        $ws_role = 3;

        if (is_array($ws_user)) {
            $ws_role = (int) $ws_user['role'];
            $ws_profile = mysqli_query(db::$con, "SELECT excluded FROM ws_profiles WHERE user_id = '" . (int) $ws_user['id'] . "'");
            $ws_profile_row = ($ws_profile !== false) ? mysqli_fetch_assoc($ws_profile) : null;
            $ws_excluded = is_array($ws_profile_row) && ((int) $ws_profile_row['excluded'] === 1);
            $ws_member = pg_ws_file_team($ws_role, $ws_excluded, !empty($ws_user['manage_workspace']));
        }

        if (!$ws_legacy) {
            // A channel's readers open its file (a public channel's: the
            // whole team). Anyone else is left to the folder's private
            // access, which staff pass for every folder: they are refused.
            // Membership is asked out of the team too: a user whose
            // Workspace right was taken keeps the channel's folder right.
            $ws_channel_id = (int) $ws_row['channel_id'];
            $ws_in = false;
            $ws_audit = false;

            if (is_array($ws_user) && ((string) $ws_row['kind'] !== 'public')) {
                $ws_in_result = mysqli_query(db::$con, "SELECT 1 FROM ws_channel_members
                    WHERE channel_id = '" . $ws_channel_id . "' AND user_id = '" . (int) $ws_user['id'] . "'");
                $ws_in = ($ws_in_result !== false) && (mysqli_num_rows($ws_in_result) > 0);

                if ($ws_member && !$ws_in && ($ws_role < 3) && !empty($_SESSION['software']['ws_audit'][$ws_channel_id])) {
                    $ws_staff = mysqli_query(db::$con, "SELECT 1 FROM ws_channel_members m
                        JOIN user u ON u.user_id = m.user_id
                        WHERE m.channel_id = '" . $ws_channel_id . "' AND u.user_role < 3 LIMIT 1");

                    $ws_audit = ($ws_staff !== false) && (mysqli_num_rows($ws_staff) === 0);
                }
            }

            $ws_verdict = pg_ws_channel_file_verdict((string) $ws_row['kind'], $ws_role, $ws_member, $ws_in, $ws_audit);

            if ($ws_verdict === 'open') {
                $workspace_file = true;
            } elseif ($ws_verdict === 'refuse') {
                header('Cache-Control: no-store');
                output_error(get_file_text('Sorry, the file that you requested does not exist. It might have recently been deleted or the address might be incorrect.'), 404);
            }
        } else {
            $workspace_file = true;
            $ws_allowed = false;
            $ws_channel_id = (int) $ws_row['channel_id'];

            if ($ws_member && ((string) $ws_row['kind'] !== '') && ((int) $ws_row['deleted_at'] === 0)) {
                if ($ws_row['kind'] === 'public') {
                    $ws_allowed = true;
                } else {
                    $ws_in = mysqli_query(db::$con, "SELECT 1 FROM ws_channel_members
                        WHERE channel_id = '" . $ws_channel_id . "' AND user_id = '" . (int) $ws_user['id'] . "'");

                    $ws_allowed = (($ws_in !== false) && (mysqli_num_rows($ws_in) > 0));

                    // Opened for inspection, and no member of staff in it:
                    // staff do not inspect each other's private channels.
                    if (!$ws_allowed && ($ws_role < 3) && !empty($_SESSION['software']['ws_audit'][$ws_channel_id])) {
                        $ws_staff = mysqli_query(db::$con, "SELECT 1 FROM ws_channel_members m
                            JOIN user u ON u.user_id = m.user_id
                            WHERE m.channel_id = '" . $ws_channel_id . "' AND u.user_role < 3 LIMIT 1");

                        $ws_allowed = ($ws_staff !== false) && (mysqli_num_rows($ws_staff) === 0);
                    }
                }
            }

            if (!$ws_allowed) {
                header('Cache-Control: no-store');
                output_error(get_file_text('Sorry, the file that you requested does not exist. It might have recently been deleted or the address might be incorrect.'), 404);
            }
        }
    }
}

// A file of a note's folder that no public channel opened to the team: the
// folder's private access follows the note's readers (notes.php), but staff
// pass every private folder, and a note gives them nothing by rank. Staff
// get it only while they read the note: its owner, a person it is shared
// with, a member of a channel it is shared in, or for a channel's own note
// a member of that channel. Out of the team nobody reads a note. Before
// the notes tables the query fails and nothing changes.
if (($erp_document === false) && ($workspace_file === false) && ((int) $file['folder_id'] > 0)) {
    $ws_note_result = @mysqli_query(db::$con, "SELECT id, user_id, owner_channel_id FROM ws_notes
        WHERE folder_id = '" . (int) $file['folder_id'] . "' AND folder_id > 0 LIMIT 1");

    // Before the channel notes step there is no owner_channel_id.
    if ($ws_note_result === false) {
        $ws_note_result = @mysqli_query(db::$con, "SELECT id, user_id, 0 AS owner_channel_id FROM ws_notes
            WHERE folder_id = '" . (int) $file['folder_id'] . "' AND folder_id > 0 LIMIT 1");
    }

    $ws_note = ($ws_note_result !== false) ? mysqli_fetch_assoc($ws_note_result) : null;

    if (is_array($ws_note)) {
        if (defined('USER_LOGGED_IN') == false) {
            initialize_user();
        }

        // A user is asked too: out of the team they keep the view right the
        // note's readers were given on its folder.
        $ws_note_user = (USER_LOGGED_IN == true) ? pg_load_user_row((int) USER_ID) : null;

        if (is_array($ws_note_user)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/workspace_file_gate.php');

            $ws_me = (int) USER_ID;
            $ws_note_role = (int) $ws_note_user['role'];
            $ws_note_profile = mysqli_query(db::$con, "SELECT excluded FROM ws_profiles WHERE user_id = '" . $ws_me . "'");
            $ws_note_profile_row = ($ws_note_profile !== false) ? mysqli_fetch_assoc($ws_note_profile) : null;
            $ws_note_team = pg_ws_file_team($ws_note_role, is_array($ws_note_profile_row) && ((int) $ws_note_profile_row['excluded'] === 1), !empty($ws_note_user['manage_workspace']));
            $ws_note_id = (int) $ws_note['id'];
            $ws_owner_channel = (int) $ws_note['owner_channel_id'];

            if ($ws_owner_channel > 0) {
                $ws_reader_result = mysqli_query(db::$con, "SELECT 1 FROM ws_channel_members
                    WHERE channel_id = '" . $ws_owner_channel . "' AND user_id = '" . $ws_me . "' LIMIT 1");
            } else {
                $ws_reader_result = ((int) $ws_note['user_id'] === $ws_me) ? true : mysqli_query(db::$con, "SELECT 1 FROM ws_note_shares s
                    LEFT JOIN ws_channel_members m ON m.channel_id = s.channel_id AND s.channel_id > 0 AND m.user_id = '" . $ws_me . "'
                    WHERE s.note_id = '" . $ws_note_id . "' AND (s.user_id = '" . $ws_me . "' OR m.user_id IS NOT NULL)
                    LIMIT 1");
            }

            $ws_reader = ($ws_reader_result === true) || (($ws_reader_result !== false) && (mysqli_num_rows($ws_reader_result) > 0));

            if (pg_ws_note_file_verdict($ws_note_role, $ws_reader, $ws_note_team) === 'refuse') {
                header('Cache-Control: no-store');
                output_error(get_file_text('Sorry, the file that you requested does not exist. It might have recently been deleted or the address might be incorrect.'), 404);
            }
        }
    }
}

// A file of a note behind its reader's closed notes lock is not served,
// whatever the folder allows (includes/workspace/note_lock.php). Only a
// file in a note's folder loads the workspace; before the notes lock the
// query fails and nothing changes.
if ((int) $file['folder_id'] > 0) {
    $ws_lock_result = @mysqli_query(db::$con, "SELECT n.id FROM ws_notes n
        WHERE n.folder_id = '" . (int) $file['folder_id'] . "' AND EXISTS (SELECT 1 FROM ws_note_locks l LIMIT 1)
        LIMIT 1");

    if (($ws_lock_result !== false) && (mysqli_num_rows($ws_lock_result) > 0)) {
        if (defined('USER_LOGGED_IN') == false) {
            initialize_user();
        }

        if (USER_LOGGED_IN == true) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

            if (ws_note_lock_folder_closed((int) $file['folder_id'], (int) USER_ID)) {
                header('Cache-Control: no-store');
                output_error(get_file_text('Sorry, the file that you requested does not exist. It might have recently been deleted or the address might be incorrect.'), 404);
            }
        }
    }
}

// A file a team chat message carries opens only for a side of that
// conversation or a role-0 administrator, whatever its folder allows: staff
// conversations may carry personal data. Before the chat tables or the
// attachment column exist the query fails and nothing is a chat attachment.
$chat_attachment = false;

if ($erp_document === false) {
    $chat_result = @mysqli_query(db::$con, "SELECT c.initiator_user_id, c.target_user_id
        FROM chat_messages m
        INNER JOIN chat_conversations c ON c.id = m.conversation_id AND c.channel = 'backend'
        WHERE m.attachment_file_id = '" . (int) $file['id'] . "' AND m.attachment_file_id > 0");
    $chat_conversations = array();

    while (($chat_result !== false) && ($chat_row = mysqli_fetch_assoc($chat_result))) {
        $chat_conversations[] = $chat_row;
    }

    if ($chat_conversations) {
        $chat_attachment = true;

        if (defined('USER_LOGGED_IN') == false) {
            initialize_user();
        }

        if (USER_LOGGED_IN == false) {
            get_file_sign_in_redirect('index.php');
        }

        $chat_user = pg_load_user_row((int) USER_ID);
        $chat_allowed = is_array($chat_user)
            && pg_chat_attachment_access_verdict((int) $chat_user['id'], (int) $chat_user['role'], $chat_conversations);

        if (!$chat_allowed) {
            log_activity(pg_log_lang(array('string' => 'access denied to file attachment ({var:1})', 'vars' => array($file['name']))), $_SESSION['sessionusername']);
            header('Cache-Control: no-store');
            output_error(get_file_text('Sorry, you do not have access to view this file attachment.'), 403);
        }
    }
}

// If a file directory path is not set, then set it to the default which is a path
// inside the software directory. A custom file directory path is used when
// an adminstrator wants the file directory to be located in a different area.
// For example, this is required under a multitenant architecture where multiple sites
// are using the same software directory.
if (defined('FILE_DIRECTORY_PATH') == false) {
    define('FILE_DIRECTORY_PATH', dirname(__FILE__) . '/data/files');
}

// if the file does not exist on the file system, then output error. A file
// in the object store has no bytes here; it is answered further below.
$file['local'] = file_exists(FILE_DIRECTORY_PATH . '/' . $file['name']);

if (!$file['local'] && !$file['stored']) {
    output_error(get_file_text('Sorry, a record of the file exists in the database, but the actual file does not exist on the file system.  The administrator should restore the file on the file system or delete the file in the control panel and re-upload the file.'), 404);
}

// A file a shopper uploaded with a product form answer (form_data.form_id is
// 0, the answer belongs to a cart line) opens for the visitor whose cart
// holds the line or who has just placed its order (the receipt page links
// it), the signed-in buyer of the order, and staff who manage
// orders, whatever its folder allows; anyone else is answered as a private
// file answers a visitor without access. Decided here, before the folder's
// own check and the submitted-form attachment check, neither of which knows
// a cart line.
$product_form_upload = false;

// The name it is saved under once the order is placed: the order's number
// and the field's name (includes/fn/order_files.php).
$product_form_name = '';

if (($erp_document === false) && ($workspace_file === false) && ($chat_attachment === false) && ($file['attachment'] == 1)) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');

    $pfu_lines = pg_pfu_file_lines((int) $file['id']);

    if ($pfu_lines) {
        $product_form_upload = true;

        if (defined('USER_LOGGED_IN') == false) {
            initialize_user();
        }

        $pfu_user = (USER_LOGGED_IN == true) ? pg_load_user_row((int) USER_ID) : null;
        $pfu_allowed = pg_pfu_access_verdict($pfu_lines, pg_pfu_viewer(
            $pfu_user,
            (int) ($_SESSION['ecommerce']['order_id'] ?? 0),
            (int) ($_SESSION['ecommerce']['completed_order_id'] ?? 0)));

        if (!$pfu_allowed) {
            header('Cache-Control: no-store');

            if (USER_LOGGED_IN == false) {
                get_file_sign_in_redirect('index.php');
            }

            log_activity(pg_log_lang(array('string' => 'access denied to private file ({var:1})', 'vars' => array($file['name']))), $_SESSION['sessionusername']);
            output_error(get_file_text('Sorry, you do not have access to view this file.'), 403);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_files.php');
        $product_form_name = pg_order_file_download_name((int) $file['id'], $pfu_lines);
    }
}

// A volunteer document's file (an attachment a volunteer_documents row holds)
// opens only for roles 0 to 2, the coordinators of the volunteer's programme,
// the volunteer signed in and the volunteer whose signed link opened this
// session, whatever its folder allows; never a public copy in a cache.
// Before the volunteer tables exist the query fails and nothing is one.
$volunteer_document = false;

if (($erp_document === false) && ($workspace_file === false) && ($chat_attachment === false) && ($product_form_upload === false) && ($file['attachment'] == 1)) {
    $volunteer_result = @mysqli_query(db::$con, "SELECT d.volunteer_id, v.contact_id, v.link_issued_at, v.link_hash, v.state, p.coordinators
        FROM volunteer_documents d
        INNER JOIN volunteers v ON v.id = d.volunteer_id
        LEFT JOIN volunteer_programmes p ON p.id = v.programme_id
        WHERE d.file_id = '" . (int) $file['id'] . "' AND d.file_id > 0");
    $volunteer_holders = array();

    while (($volunteer_result !== false) && ($volunteer_row = mysqli_fetch_assoc($volunteer_result))) {
        $volunteer_holders[] = $volunteer_row;
    }

    if ($volunteer_holders) {
        $volunteer_document = true;

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_shifts.php');

        if (defined('USER_LOGGED_IN') == false) {
            initialize_user();
        }

        $volunteer_user = (USER_LOGGED_IN == true) ? pg_load_user_row((int) USER_ID) : null;

        // A signed link holds only while it is the volunteer's live link: a
        // new "Send sign-up link" ends what the old one opened.
        $volunteer_rows = array();

        foreach ($volunteer_holders as $volunteer_holder) {
            $volunteer_rows[] = array('id' => $volunteer_holder['volunteer_id'], 'link_issued_at' => $volunteer_holder['link_issued_at'], 'link_hash' => $volunteer_holder['link_hash'], 'state' => $volunteer_holder['state']);
        }

        $volunteer_links = pg_volunteer_session_live_ids($_SESSION['volunteer']['links'] ?? array(), $volunteer_rows);
        $volunteer_allowed = pg_volunteer_document_access_verdict($volunteer_holders, array(
            'user_id' => is_array($volunteer_user) ? (int) $volunteer_user['id'] : 0,
            'role' => is_array($volunteer_user) ? (int) $volunteer_user['role'] : 3,
            'contact_id' => is_array($volunteer_user) ? (int) $volunteer_user['contact_id'] : 0,
            'link_volunteer_ids' => $volunteer_links,
        ));

        if (!$volunteer_allowed) {
            header('Cache-Control: no-store');

            if (USER_LOGGED_IN == false) {
                get_file_sign_in_redirect('index.php');
            }

            log_activity(pg_log_lang(array('string' => 'access denied to file attachment ({var:1})', 'vars' => array($file['name']))), $_SESSION['sessionusername']);
            output_error(get_file_text('Sorry, you do not have access to view this file attachment.'), 403);
        }
    }
}

// An ERP document or a workspace file has no folder and was checked above;
// the folder walk would read a folder row that is not there. A product form
// answer's and a volunteer document's file were let through above.
$access_control_type = ($erp_document || $workspace_file || $product_form_upload || $volunteer_document) ? 'public' : get_access_control_type($file['folder_id']);

// Whether the private folder check let the file through because the visitor
// sent it with their own record.
$own_record_file = false;

// if the access control type is not public, then do access control checks
if (
    ($access_control_type !== 'public')
    && ($access_control_type !== '')
) {
    // The ERP, workspace and chat checks above may have initialized the user.
    if (defined('USER_LOGGED_IN') == false) {
        initialize_user();
    }

    // do different things depending on access control type of file
    switch ($access_control_type) {
        case 'private':
            // if the user is logged in, then check if the user has access to this private file
            if (USER_LOGGED_IN == TRUE) {
                $access_check = check_private_access($file['folder_id']);

                // The user who sent the file with a record of theirs opens
                // it where a page shows them that record.
                if (($access_check['expired'] == true) || ($access_check['access'] == false)) {
                    $own_record_file = get_file_own_record($file['id']);

                    if ($own_record_file) {
                        break;
                    }
                }

                // If the user's private access to this folder has expired, then log activity and output error.
                if ($access_check['expired'] == true) {
                    log_activity(pg_log_lang(array('string' => 'access denied to private file ({var:1}) because user\'s access had expired', 'vars' => array($file['name']))), $_SESSION['sessionusername']);

                    output_error(get_file_ended_message('access', $file['folder_id'], 'Sorry, you do not have access to view this file because your access has expired.'), 403);

                // Otherwise if the user just doesn't have private access to this folder, then log activity and output error.
                } else if ($access_check['access'] == false) {
                    log_activity(pg_log_lang(array('string' => 'access denied to private file ({var:1})', 'vars' => array($file['name']))), $_SESSION['sessionusername']);

                    output_error(get_file_ended_message('refused', $file['folder_id'], 'Sorry, you do not have access to view this file.'), 403);
                }

            // else the user is not logged in, so forward user to login screen
            } else {
                get_file_sign_in_redirect('index.php');
            }

            break;

        case 'guest':
            // if the user is not logged in and the user has not selected to be a guest,
            // then forward user to registration entrance screen with guest option
            if (
                (USER_LOGGED_IN == FALSE)
                && (($_SESSION['software']['guest'] ?? false) !== TRUE)
            ) {
                get_file_sign_in_redirect('registration_entrance.php?allow_guest=true');
            }

            break;

        case 'registration':
            // if the user is not logged in, then forward user to registration entrance screen
            if (USER_LOGGED_IN == FALSE) {
                get_file_sign_in_redirect('registration_entrance.php');
            }

            break;

        case 'membership':
            // if the user is not logged in, the forward user to membership entrance screen
            if (USER_LOGGED_IN == FALSE) {
                get_file_sign_in_redirect('membership_entrance.php');
            }

            // if the user does not have edit rights to this file's folder,
            // then validate membership
            if (check_edit_access($file['folder_id']) == false) {
                // if the user is not a member, then output error
                if (USER_MEMBER_ID == '') {
                    // get member ID label for error message
                    $query = "SELECT member_id_label FROM config";
                    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
                    $row = mysqli_fetch_assoc($result);
                    $member_id_label = $row['member_id_label'];

                    output_error(get_file_text(array('string' => 'Sorry, the file that you requested requires membership. Your {var:1} could not be found. You can view your membership status in your account area. Please contact us for more information.', 'vars' => array($member_id_label))), 403);
                }

                $expiration_date = USER_EXPIRATION_DATE;

                // if expiration date is blank, then set the expiration date to the highest possible value for lifetime membership
                if (
                    ($expiration_date == '')
                    || ($expiration_date == '0000-00-00')
                ) {
                    $expiration_date = '9999-99-99';
                }

                initialize_timezone();

                // if the user's membership has expired, then output error
                if ($expiration_date < date('Y-m-d')) {
                    output_error(get_file_ended_message('membership', $file['folder_id'], 'Sorry, the file that you requested requires membership. Your membership could not be verified.  You can view your membership status in your account area. Please contact us for more information.'), 403);
                }
            }
            
            break;
    }
}

// If the file is a comment or submitted form attachment
// then check if visitor has access to attachment.
if (($file['attachment'] == 1) && ($product_form_upload === false) && ($volunteer_document === false)) {
    // Assume that visitor does not have access to attachment
    // until we find out otherwise.
    $attachment_access = false;

    // If the user has not already been initialized in access control check above, then init user.
    if (defined('USER_LOGGED_IN') == false) {
        initialize_user();
    }

    // If the visitor has edit access to the attachment's folder, or the folder
    // check above found that they sent it, then grant access.
    if ($own_record_file || (check_edit_access($file['folder_id']) == true)) {
        $attachment_access = true;

    // Otherwise we need to check if visitor has access to
    // the item that the attachment is attached to.
    } else {
        // If the file is a comment attachment, then check access in a certain way.
        // An attachment can belong to multiple comments if a page is duplicated.
        if (
            $comments = db_items(
                "SELECT
                    comments.page_id,
                    comments.item_id,
                    comments.item_type,
                    comments.published,
                    page.page_folder AS folder_id,
                    page.page_type AS page_type,
                    page.comments AS page_comments
                FROM comments
                LEFT JOIN page ON comments.page_id = page.page_id
                WHERE comments.file_id = '" . $file['id'] . "'")
        ) {
            // Loop through the comments to see if visitor has access to any of them.
            // We only require that visitor have access to view one of the comments
            // for this attachment.  Visitor does not have to have access to view
            // all comments on various pages for this attachment.
            foreach ($comments as $comment) {
                // If the visitor has edit access to the comment, then grant access,
                // and break out of loop because we now know the visitor has access,
                // so we don't need to check the other comments.
                if (check_edit_access($comment['folder_id']) == true) {
                    $attachment_access = true;
                    break;

                // Otherwise the visitor does not have edit access to the comment,
                // so check if visitor has view access.
                } else {
                    // If comments are still enabled for the page,
                    // and the comment is published,
                    // and the user has view access to this page,
                    // then continue to check if user has access.
                    if (
                        ($comment['page_comments'] == 1)
                        && ($comment['published'] == 1)
                        && (check_view_access($comment['folder_id']) == true)
                    ) {
                        // If the page is a form item view,
                        // and the comment is for a specific submitted form,
                        // then determine if we need to check submitter security,
                        // in order to determine if visitor has view access.
                        if (
                            ($comment['page_type'] == 'form item view')
                            && ($comment['item_type'] == 'submitted_form')
                        ) {
                            // Get various info for form item view.
                            $form_item_view = db_item(
                                "SELECT
                                    custom_form_page_id,
                                    submitter_security
                                FROM form_item_view_pages
                                WHERE
                                    (page_id = '" . $comment['page_id'] . "')
                                    AND (collection = 'a')");

                            // If submitter security is enabled for the form item view,
                            // then check if the viewer is authorized to view the
                            // submitted form that this comment belongs to.
                            if (is_array($form_item_view) && ($form_item_view['submitter_security'] == 1)) {
                                // If this visitor is logged in, then continue to check if visitor has view access.
                                if (USER_LOGGED_IN == true) {
                                    // Get various info for the submitted form.
                                    $submitted_form = db_item(
                                        "SELECT
                                            forms.id,
                                            forms.form_editor_user_id,
                                            forms.user_id AS submitter_user_id,
                                            page.page_folder AS custom_form_folder_id
                                        FROM forms
                                        LEFT JOIN page ON forms.page_id = page.page_id
                                        WHERE forms.id = '" . $comment['item_id'] . "'");

                                    // The record the comment stood on may be gone: it is
                                    // read as one nobody sent.
                                    if (!is_array($submitted_form)) {
                                        $submitted_form = array('id' => 0, 'form_editor_user_id' => null, 'submitter_user_id' => null, 'custom_form_folder_id' => null);
                                    }

                                    // If this user has edit access to the custom form,
                                    // or is the form editor for this submitted form,
                                    // or is the submitter by direct user id connection,
                                    // then the user has view access.
                                    if (
                                        (check_edit_access($submitted_form['custom_form_folder_id']) == true)
                                        || (USER_ID == $submitted_form['form_editor_user_id'])
                                        || (USER_ID == $submitted_form['submitter_user_id'])
                                    ) {
                                        $attachment_access = true;
                                        break;

                                    // Otherwise this user does not have access through those ways
                                    // so check if user has access in other ways.
                                    } else {
                                        $submitter_email_address = db_value(
                                            "SELECT form_data.data
                                            FROM form_data
                                            LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
                                            WHERE
                                                (form_data.form_id = '" . $submitted_form['id'] . "')
                                                AND (form_fields.contact_field = 'email_address')");

                                        // If this user has the same e-mail address as the connect-to-contact e-mail address
                                        // field value for this submitted form, then the user has view access.
                                        if (pg_email_address_matches(pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS), $submitter_email_address)) {
                                            $attachment_access = true;
                                            break;

                                        // Otherwise this user is not the submitter, but if they are a watcher,
                                        // then grant access and break out of loop.
                                        } else if (
                                            db_value(
                                                "SELECT COUNT(*)
                                                FROM watchers
                                                WHERE
                                                    (
                                                        (user_id = '" . USER_ID . "')
                                                        OR ((email_address = '" . escape(pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS)) . "') AND (email_address != ''))
                                                    )
                                                    AND (page_id = '" . $comment['page_id'] . "')
                                                    AND (item_id = '" . $submitted_form['id'] . "')
                                                    AND (item_type = 'submitted_form')")
                                            > 0
                                        ) {
                                            $attachment_access = true;
                                            break;
                                        }
                                    }
                                }

                            // Otherwise submitter security is disabled,
                            // so that means the visitor has access,
                            // so break out of loop through comments.
                            } else {
                                $attachment_access = true;
                                break;
                            }

                        // Otherwise the page is not a form item view,
                        // so we know the visitor has view access, so grant access,
                        // and break out of loop through comments.
                        } else {
                            $attachment_access = true;
                            break;
                        }
                    }
                }
            }

        // Otherwise if the file is a submitted form attachment
        // (which it should always be if it is not a comment attachment),
        // then check access in a different way.  Unlike comment attachments,
        // submitted form attachments only belong to one submitted form.
        } else if (
            $submitted_form = db_item(
                "SELECT
                    page.page_id AS custom_form_page_id,
                    page.page_folder AS custom_form_folder_id,
                    form_fields.name AS attachment_field_name,
                    form_fields.rss_field AS attachment_field_rss_field,
                    forms.id,
                    forms.user_id AS submitter_user_id,
                    forms.form_editor_user_id
                FROM form_data
                LEFT JOIN forms ON form_data.form_id = forms.id
                LEFT JOIN page ON forms.page_id = page.page_id
                LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
                WHERE form_data.file_id = '" . $file['id'] . "'")
        ) {
            // If the user has access to edit the submitted form, via the forms tab,
            // then grant access to visitor to view attachment.
            if (
                (USER_LOGGED_IN == true)
                && (USER_MANAGE_FORMS == true)
                && (check_edit_access($submitted_form['custom_form_folder_id']) == true)
            ) {
                $attachment_access = true;

            // Otherwise the user does not have access to edit submitted form,
            // so check if the user has view access to a form list view or form item view,
            // that shows the attachment.
            } else {
                // The form's RSS media field counts as printed by every view of the
                // record: the software publishes that field's address as the record's
                // picture (og:image, the feed's enclosure) wherever the record is shown.
                $attachment_field_media = ((string) $submitted_form['attachment_field_rss_field'] === 'media');

                // Get all form list views that might show the attachment.
                $form_list_views = db_items(
                    "SELECT
                        page.page_id,
                        form_list_view_pages.layout,
                        form_list_view_pages.form_item_view_page_id,
                        form_list_view_pages.viewer_filter,
                        form_list_view_pages.viewer_filter_submitter,
                        form_list_view_pages.viewer_filter_watcher,
                        form_list_view_pages.viewer_filter_editor,
                        page.page_folder AS folder_id
                    FROM page
                    LEFT JOIN form_list_view_pages ON page.page_id = form_list_view_pages.page_id
                    WHERE
                        (page.page_type = 'form list view')
                        AND (form_list_view_pages.custom_form_page_id = '" . $submitted_form['custom_form_page_id'] . "')");

                // Loop through the form list views in order to determine
                // if they show the attachment.
                foreach ($form_list_views as $form_list_view) {
                    // Whether the list prints the attachment on a page the visitor
                    // may view, and whether its viewer filter lets the visitor in.
                    $list_prints = (
                        ($attachment_field_media || (preg_match('/\^\^' . preg_quote($submitted_form['attachment_field_name'], '/') . '\^\^/i', $form_list_view['layout']) != 0))
                        && (check_view_access($form_list_view['folder_id']) == true)
                    );
                    $list_viewer = false;

                    if ($list_prints) {
                        // If there is a viewer filter for the form list view
                        // then determine if visitor has access to the submitted form
                        // that the attachment belongs to.
                        if ($form_list_view['viewer_filter'] == 1) {
                            // If the visitor is logged in, then continue to check if he/she has access.
                            if (USER_LOGGED_IN == true) {
                                // If the editor filter is enabled, then check if visitor is the form editor.
                                if (
                                    ($form_list_view['viewer_filter_editor'] == 1)
                                    && (USER_ID == $submitted_form['form_editor_user_id'])
                                ) {
                                    $list_viewer = true;
                                }

                                // If the submitter filter is enabled, then check if visitor is the submitter.
                                if (($list_viewer == false) && ($form_list_view['viewer_filter_submitter'] == 1)) {
                                    // If the visitor is the direct submitter of the form, then the list is for them.
                                    if (USER_ID == $submitted_form['submitter_user_id']) {
                                        $list_viewer = true;
                                    } else {
                                        $submitter_email_address = db_value(
                                            "SELECT form_data.data
                                            FROM form_data
                                            LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
                                            WHERE
                                                (form_data.form_id = '" . $submitted_form['id'] . "')
                                                AND (form_fields.contact_field = 'email_address')");

                                        // If this user has the same e-mail address as the connect-to-contact e-mail address
                                        // field value for this submitted form, then the list is for them.
                                        if (pg_email_address_matches(pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS), $submitter_email_address)) {
                                            $list_viewer = true;
                                        }
                                    }
                                }

                                // If the watcher filter is enabled, then check if visitor is a watcher.
                                if (($list_viewer == false) && ($form_list_view['viewer_filter_watcher'] == 1)) {
                                    if (
                                        db_value(
                                            "SELECT COUNT(*)
                                            FROM watchers
                                            WHERE
                                                (
                                                    (user_id = '" . USER_ID . "')
                                                    OR ((email_address = '" . escape(pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS)) . "') AND (email_address != ''))
                                                )
                                                AND (page_id = '" . $form_list_view['form_item_view_page_id'] . "')
                                                AND (item_id = '" . $submitted_form['id'] . "')
                                                AND (item_type = 'submitted_form')")
                                        > 0
                                    ) {
                                        $list_viewer = true;
                                    }
                                }
                            }

                        // Otherwise there is no viewer filter, so the list is for every visitor.
                        } else {
                            $list_viewer = true;
                        }

                        // A record's file opens through the list when the list
                        // shows the record.
                        if ($list_viewer && get_file_classic_list_shows($form_list_view, $submitted_form)) {
                            $attachment_access = true;
                            break;
                        }
                    }

                    // The form item view the list names shows a record by its
                    // own rule. It is asked unless the list's viewer filter
                    // kept the visitor out.
                    if ((!$list_prints || $list_viewer) && $form_list_view['form_item_view_page_id']) {
                        // Get various info for form item view.
                        $form_item_view = db_item(
                            "SELECT
                                form_item_view_pages.page_id,
                                form_item_view_pages.layout,
                                form_item_view_pages.submitter_security,
                                page.page_folder AS folder_id
                            FROM form_item_view_pages
                            LEFT JOIN page ON form_item_view_pages.page_id = page.page_id
                            WHERE
                                (form_item_view_pages.page_id = '" . $form_list_view['form_item_view_page_id'] . "')
                                AND (form_item_view_pages.collection = 'a')");

                        // If the item view page still exists (form_item_view_page_id
                        // is not cleared when the page is deleted, and a missing
                        // folder would read as public), and the layout contains a
                        // variable for the attachment field, and the visitor has
                        // view access to the form item view, then continue to check
                        // if the visitor should have access to view attachment.
                        if (
                            is_array($form_item_view)
                            && ($form_item_view['folder_id'] !== null)
                            && ($attachment_field_media || (preg_match('/\^\^' . preg_quote($submitted_form['attachment_field_name'], '/') . '\^\^/i', $form_item_view['layout']) != 0))
                            && (check_view_access($form_item_view['folder_id']) == true)
                        ) {
                            // If submitter security is enabled for the form item view,
                            // then check if the viewer is authorized to view the
                            // submitted form for the attachment.
                            if ($form_item_view['submitter_security'] == 1) {
                                // If this visitor is logged in, then continue to check if visitor has view access.
                                if (USER_LOGGED_IN == true) {
                                    // If the user is the form editor for this submitted form,
                                    // or is the submitter by direct user id connection,
                                    // then the user has view access.
                                    if (
                                        (USER_ID == $submitted_form['form_editor_user_id'])
                                        || (USER_ID == $submitted_form['submitter_user_id'])
                                    ) {
                                        $attachment_access = true;
                                        break;

                                    // Otherwise this user does not have access through those ways
                                    // so check if user has access in other ways.
                                    } else {
                                        $submitter_email_address = db_value(
                                            "SELECT form_data.data
                                            FROM form_data
                                            LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
                                            WHERE
                                                (form_data.form_id = '" . $submitted_form['id'] . "')
                                                AND (form_fields.contact_field = 'email_address')");

                                        // If this user has the same e-mail address as the connect-to-contact e-mail address
                                        // field value for this submitted form, then the user has view access.
                                        if (pg_email_address_matches(pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS), $submitter_email_address)) {
                                            $attachment_access = true;
                                            break;

                                        // Otherwise this user is not the submitter, but if they are a watcher,
                                        // then grant access and break out of loop.
                                        } else if (
                                            db_value(
                                                "SELECT COUNT(*)
                                                FROM watchers
                                                WHERE
                                                    (
                                                        (user_id = '" . USER_ID . "')
                                                        OR ((email_address = '" . escape(pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS)) . "') AND (email_address != ''))
                                                    )
                                                    AND (page_id = '" . $form_item_view['page_id'] . "')
                                                    AND (item_id = '" . $submitted_form['id'] . "')
                                                    AND (item_type = 'submitted_form')")
                                            > 0
                                        ) {
                                            $attachment_access = true;
                                            break;
                                        }
                                    }
                                }

                            // Otherwise submitter security is disabled,
                            // so that means the visitor has access,
                            // so break out of loop through form list views.
                            } else {
                                $attachment_access = true;
                                break;
                            }
                        }
                    }
                }

                // A page built in the visual editor shows a record through a
                // form widget, which the classic pages above know nothing
                // of: a public record view or list printing this field, on a
                // page the visitor may view, for a record its filters let
                // through. Loaded only here, where the file would otherwise
                // be refused.
                if ($attachment_access == false) {
                    if (!defined('PG_GET_FILE')) {
                        define('PG_GET_FILE', true);
                    }

                    require_once(dirname(__FILE__) . '/includes/record_files.php');

                    $attachment_access = pg_record_file_designed_access(
                        $submitted_form['custom_form_page_id'],
                        $submitted_form['id'],
                        $submitted_form['attachment_field_name']
                    );

                    $designed_attachment = $attachment_access;
                }
            }
        }
    }

    // A page may show the record to its sender alone.
    if (($attachment_access == false) && (USER_LOGGED_IN == true) && get_file_own_record($file['id'])) {
        $attachment_access = true;
    }

    // If the visitor does not have access to the attachment, then deal with that.
    if ($attachment_access == false) {
        // A picture the record no longer shows, which only its History holds:
        // the visitor is sent on to the one it shows now, if everyone may
        // open that one. Temporary, as it may be replaced again.
        if (!defined('PG_GET_FILE')) {
            define('PG_GET_FILE', true);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');
        $replaced_by = pg_record_file_replaced_by($file['id'], $file['name']);

        if ($replaced_by !== '') {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_old_file.php');
            initialize_url_constants();
            unset($_GET['name']);
            header('Cache-Control: private, no-store');
            header('Location: ' . URL_SCHEME . HOSTNAME . pg_record_old_file_location(PATH, $replaced_by, $_GET), true, 302);
            exit();
        }

        // If the visitor is not logged in, then forward visitor to login/register screen.
        if (USER_LOGGED_IN == false) {
            get_file_sign_in_redirect('registration_entrance.php');

        // Otherwise the visitor is logged in, so we know the visitor
        // should not have access, so log activity and output error.
        } else {
            log_activity(pg_log_lang(array('string' => 'access denied to file attachment ({var:1})', 'vars' => array($file['name']))), $_SESSION['sessionusername']);

            output_error(get_file_text('Sorry, you do not have access to view this file attachment.'), 403);
        }
    }
}

// The visitor may open the file: a short link that led here counts the visit,
// and one that sends visitors on does so now (router.php).
if (function_exists('pg_short_link_answer_open')) {
    pg_short_link_answer_open();
}

// If this is a private file, then log access so admins can keep track of users accessing private
// content.  We purposely log down below the file attachment access check above, in case the user
// did not have access to the attachment and so did not actually view the file.

if ($access_control_type == 'private') {
    log_activity(
        pg_log_lang(array('string' => 'User viewed private file.')) . "\n" .
        "\n" .
        URL_SCHEME . HOSTNAME_SETTING . get_request_uri(),
        $_SESSION['sessionusername']);
}

// We are using strrchr instead of mb_strrchr because mb_strrchr requires PHP 5.2,
// and we still have some sites on PHP 5.1 (probably won't cause any utf-8 issue).

$extension = mb_substr(strrchr($file['name'], '.'), 1);
$extension = mb_strtolower($extension);

require_once(PG_FUNCTIONS_DIR . '/includes/fn/media_types.php');

// Sounds and videos come from the list the feeds read too.
$mimetype = pg_media_types() + array(
    'ez'=> 'application/andrew-inset',
    'hqx'=> 'application/mac-binhex40',
    'cpt'=> 'application/mac-compactpro',
    'doc'=> 'application/msword',
    'bin'=> 'application/octet-stream',
    'dms'=> 'application/octet-stream',
    'lha'=> 'application/octet-stream',
    'lzh'=> 'application/octet-stream',
    'exe'=> 'application/octet-stream',
    'class'=> 'application/octet-stream',
    'so'=> 'application/octet-stream',
    'dll'=> 'application/octet-stream',
    'oda'=> 'application/oda',
    'pdf'=> 'application/pdf',
    'ai'=> 'application/postscript',
    'eps'=> 'application/postscript',
    'ps'=> 'application/postscript',
    'smi'=> 'application/smil',
    'smil'=> 'application/smil',
    'mif'=> 'application/vnd.mif',
    'xls'=> 'application/vnd.ms-excel',
    'xlsx'=> 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'xlsm'=> 'application/vnd.ms-excel.sheet.macroEnabled.12',
    'xltx'=> 'application/vnd.openxmlformats-officedocument.spreadsheetml.template',
    'docx'=> 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'docm'=> 'application/vnd.ms-word.document.macroEnabled.12',
    'dotx'=> 'application/vnd.openxmlformats-officedocument.wordprocessingml.template',
    'pptx'=> 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'ppt'=> 'application/vnd.ms-powerpoint',
    'wbxml'=> 'application/vnd.wap.wbxml',
    'wmlc'=> 'application/vnd.wap.wmlc',
    'wmlsc'=> 'application/vnd.wap.wmlscriptc',
    'bcpio'=> 'application/x-bcpio',
    'vcd'=> 'application/x-cdlink',
    'pgn'=> 'application/x-chess-pgn',
    'cpio'=> 'application/x-cpio',
    'csh'=> 'application/x-csh',
    'dcr'=> 'application/x-director',
    'dir'=> 'application/x-director',
    'dxr'=> 'application/x-director',
    'dvi'=> 'application/x-dvi',
    'spl'=> 'application/x-futuresplash',
    'gtar'=> 'application/x-gtar',
    'hdf'=> 'application/x-hdf',
    'js'=> 'application/x-javascript',
    'skp'=> 'application/x-koan',
    'skd'=> 'application/x-koan',
    'skt'=> 'application/x-koan',
    'skm'=> 'application/x-koan',
    'latex'=> 'application/x-latex',
    'nc'=> 'application/x-netcdf',
    'cdf'=> 'application/x-netcdf',
    'sh'=> 'application/x-sh',
    'shar'=> 'application/x-shar',
    'swf'=> 'application/x-shockwave-flash',
    'sit'=> 'application/x-stuffit',
    'sv4cpio'=> 'application/x-sv4cpio',
    'sv4crc'=> 'application/x-sv4crc',
    'tar'=> 'application/x-tar',
    'tcl'=> 'application/x-tcl',
    'tex'=> 'application/x-tex',
    'texinfo'=> 'application/x-texinfo',
    'texi'=> 'application/x-texinfo',
    't'=> 'application/x-troff',
    'tr'=> 'application/x-troff',
    'roff'=> 'application/x-troff',
    'man'=> 'application/x-troff-man',
    'me'=> 'application/x-troff-me',
    'ms'=> 'application/x-troff-ms',
    'ustar'=> 'application/x-ustar',
    'src'=> 'application/x-wais-source',
    'xhtml'=> 'application/xhtml+xml',
    'xht'=> 'application/xhtml+xml',
    'zip'=> 'application/zip',
    'pdb'=> 'chemical/x-pdb',
    'xyz'=> 'chemical/x-xyz',
    'bmp'=> 'image/bmp',
    'gif'=> 'image/gif',
    'ief'=> 'image/ief',
    'jpeg'=> 'image/jpeg',
    'jpg'=> 'image/jpeg',
    'jpe'=> 'image/jpeg',
    'png'=> 'image/png',
    'tiff'=> 'image/tiff',
    'tif'=> 'image/tiff',
    'djvu'=> 'image/vnd.djvu',
    'djv'=> 'image/vnd.djvu',
    'wbmp'=> 'image/vnd.wap.wbmp',
    'ico'=> 'image/x-icon',
    'ras'=> 'image/x-cmu-raster',
    'pnm'=> 'image/x-portable-anymap',
    'pbm'=> 'image/x-portable-bitmap',
    'pgm'=> 'image/x-portable-graymap',
    'ppm'=> 'image/x-portable-pixmap',
    'rgb'=> 'image/x-rgb',
    'xbm'=> 'image/x-xbitmap',
    'xpm'=> 'image/x-xpixmap',
    'xwd'=> 'image/x-xwindowdump',
    'igs'=> 'model/iges',
    'iges'=> 'model/iges',
    'msh'=> 'model/mesh',
    'mesh'=> 'model/mesh',
    'silo'=> 'model/mesh',
    'wrl'=> 'model/vrml',
    'vrml'=> 'model/vrml',
    'css'=> 'text/css',
    'html'=> 'text/html',
    'htm'=> 'text/html',
    'asc'=> 'text/plain',
    'txt'=> 'text/plain',
    'rtx'=> 'text/richtext',
    'rtf'=> 'text/rtf',
    'sgml'=> 'text/sgml',
    'sgm'=> 'text/sgml',
    'tsv'=> 'text/tab-separated-values',
    'wml'=> 'text/vnd.wap.wml',
    'wmls'=> 'text/vnd.wap.wmlscript',
    'etx'=> 'text/x-setext',
    'xsl'=> 'text/xml',
    'xml'=> 'text/xml',
    // Data a page or browser reads by its address (a web app manifest):
    // shown in place, never run, so neither needs the sandbox below.
    'json' => 'application/json',
    'webmanifest' => 'application/manifest+json',
    'ice'=> 'x-conference/x-cooltalk',
    'svg' => 'image/svg+xml',
    'svgz' => 'image/svg+xml',
    'webp' => 'image/webp',
    'avif' => 'image/avif',
);

// Everything this request needs from the session and the database has now
// been read: who is asking, whether they may have the file, what its access
// control type is. Both are let go here, before a byte of the file is sent,
// because both used to be held for the whole transfer, and the transfer is
// the slow part of serving a picture.
//
// The session lock is the one that serialised a folder of thumbnails: PHP
// holds a user's session file exclusively from session_start() to the end
// of the script, so a user's second picture request waited behind their
// first one's readfile(), the third behind the second, and a screen of
// three hundred pictures loaded one at a time. Every request in that queue
// was also sitting on a database connection it no longer needed -- which,
// on a busy site, is how one open folder exhausted the pool and took the
// storefront down with it for the breaker's full window.
//
// $_SESSION stays readable after session_write_close(); only writes stop,
// and the one write this script makes (initialize_user() adopting a
// remember-me token) has already happened by this point.
if (function_exists('session_status') && (session_status() === PHP_SESSION_ACTIVE)) {
    session_write_close();
}

// The operator's image delivery settings (formats offered, quality of each),
// read now for a derivative request: the connection closes below. Its own
// query and not part of the config read at the top, because the columns come
// with the 2026.11.0 upgrade; until it has run the query fails (false, it
// does not throw: router.php turned mysqli reporting off) and the defaults
// of pg_image_delivery_settings() apply.
$image_delivery_row = null;

// A JPEG or PNG asked for at its own address (no f=) may be answered with its
// WebP derivative when the browser's Accept names image/webp and the operator
// switched it on (includes/image_negotiation.php; bit 4 of
// config.image_derivative_formats, read from the router's config row, so no
// query of its own). ?f=original always sends the uploaded bytes. Files that
// get no derivatives (ERP documents, workspace files, attachments) are never
// negotiated. Through a CDN or proxy nobody confirmed (bit 8) the answer is
// private, or the original when the self-test found the edge keeps private
// answers too: its state sits beside the derivatives (same_address.json,
// includes/fn/image_vary_check.php), read only for such a request.
$image_negotiation = array('format' => '', 'vary' => false, 'private' => false);
$image_original_asked = false;

if (($erp_document === false) && ($workspace_file === false) && ($file['attachment'] != 1)) {
    if (!defined('PG_GET_FILE')) {
        define('PG_GET_FILE', true);
    }

    require_once(dirname(__FILE__) . '/includes/image_negotiation.php');

    $image_original_asked = pg_image_original_asked($_GET);
    $image_negotiation_row = isset($router_config_row) ? $router_config_row : null;
    $image_negotiation_mode = 'private';

    if (pg_image_behind_proxy($_SERVER) && !pg_image_same_address_settings($image_negotiation_row)['cdn']) {
        $image_negotiation_mode = pg_image_same_address_mode(
            @json_decode((string) @file_get_contents(dirname(FILE_DIRECTORY_PATH) . '/cache/img/same_address.json'), true));
    }

    $image_negotiation = pg_image_negotiated_format(
        $image_negotiation_row,
        $extension,
        $_GET,
        $_SERVER,
        $image_negotiation_mode);
}

// A photo sent through a form's image field or with a comment has the copies a
// picture of the File Manager has (?w=, ?f=). It is let through here, after the attachment
// check above opened the original to this visitor, and nowhere else: a copy
// has no check and no address of its own. It is never negotiated, so its own
// address keeps answering with the bytes the sender gave.
$form_photo = false;

if (
    ($file['attachment'] == 1)
    && (isset($_GET['w']) || isset($_GET['f']))
    && ($erp_document === false)
    && ($workspace_file === false)
    && ($chat_attachment === false)
    && ($product_form_upload === false)
    && ($volunteer_document === false)
) {
    if (!defined('PG_GET_FILE')) {
        define('PG_GET_FILE', true);
    }

    require_once(dirname(__FILE__) . '/includes/record_files.php');
    require_once(dirname(__FILE__) . '/includes/image_negotiation.php');

    $form_photo = (pg_record_file_photo_ids(array($file['id'])) !== array());
    $image_original_asked = pg_image_original_asked($_GET);
}

if ((isset($_GET['w']) || isset($_GET['f']) || ($image_negotiation['format'] !== '')) && !$image_original_asked && isset(db::$con) && db::$con) {
    $image_delivery_result = @mysqli_query(db::$con,
        "SELECT
            image_derivative_formats,
            image_quality_webp,
            image_quality_avif,
            image_resize_quality
        FROM config
        LIMIT 1");

    if ($image_delivery_result) {
        $image_delivery_row = mysqli_fetch_assoc($image_delivery_result);
    }
}

// A frame of a video in Files, asked on its own address as ?w=<width>&f=webp
// (includes/fn/video_frame.php): the files that get no picture derivative
// get no frame. A Workspace file's frame is made after the channel file's
// gate above let this person open the video, at its tiles' width only
// (ws_file_frame_url()), as its pictures get their 320 px copy alone.
$video_frame_request = null;

if (!$image_original_asked && ($erp_document === false) && ($file['attachment'] != 1)
    && in_array($extension, array('mp4', 'm4v', 'webm'), true)) {
    if (!defined('PG_GET_FILE')) {
        define('PG_GET_FILE', true);
    }

    require_once(dirname(__FILE__) . '/includes/image_engine.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/video_frame.php');

    $video_frame_request = pg_video_frame_request($_GET);

    if ($workspace_file && ($video_frame_request !== null)) {
        $video_frame_request = array('width' => 320);
    }
}

// A file in the object store, past every access check above
// (includes/file_store_serve.php): a local file or a cached copy is sent as
// any file is; otherwise the browser goes to a presigned address that lives
// five minutes, asked to answer with this file's type and name. The
// settings are read before the connection closes.
$file_store_answer = '';
$file_store_url = '';
$file_store_copy = '';

if ($file['stored'] && !$file['local']) {
    require_once(dirname(__FILE__) . '/includes/file_store_serve.php');

    $file_store_copy = pg_file_serve_cached_copy($file['id'], $file['type'], $file['size']);

    if ($file_store_copy === '') {
        $file_store_type = isset($mimetype[$extension]) ? $mimetype[$extension] : 'application/octet-stream';

        $file_store_url = pg_os_presign(
            pg_file_serve_store_config(db::$con),
            $file['storage_key'],
            300,
            array(
                'content_type' => $file_store_type,
                'disposition'  => pg_file_serve_disposition(($product_form_name !== '') ? $product_form_name : $file['name'], $file_store_type !== 'application/octet-stream'),
            ));
    }

    $file_store_answer = pg_file_serve_plan(false, $file_store_copy, $file_store_url);
}

if (isset(db::$con) && db::$con) {
    @mysqli_close(db::$con);
    db::$con = null;
}

if ($file_store_answer === 'unavailable') {
    output_error(get_file_text('Sorry, the file that you requested cannot be reached right now. Please try again later.'), 503);
}

// No frame without the bytes here, and never the video's bytes to an img.
if (($file_store_answer === 'redirect') && ($video_frame_request !== null)) {
    header('Cache-Control: no-store');
    http_response_code(404);
    exit();
}

if ($file_store_answer === 'redirect') {
    // Short enough that a kept answer never outlives the address it names.
    // Behind a one-time or timed short link it is kept by nobody: the next
    // visit has to pass the link's own check again (router.php).
    header('Cache-Control: ' . (defined('PG_SHORT_LINK_CLOSES') ? 'private, no-store' : 'private, max-age=240'));
    header('Location: ' . $file_store_url, true, 302);
    exit();
}

$file['path'] = ($file_store_answer === 'copy') ? $file_store_copy : FILE_DIRECTORY_PATH . '/' . $file['name'];
$file['download_name'] = ($product_form_name !== '') ? $product_form_name : $file['name'];

// A responsive derivative: the picture at one of a few fixed widths, or as
// WebP / AVIF, asked for as ?w=960&f=webp (includes/image_engine.php). It is
// made on the first request and kept under data/cache/img. Whether this
// visitor may have the file was decided above for the original and holds for
// its derivatives. ERP documents and attachments are personal data and get no
// copies in the cache; a photo of a form or a comment ($form_photo) does,
// sent private as its original is and deleted with it
// (pg_image_derivative_forget()). A workspace file gets one: its 320 px
// copy in its own format, whatever else ?w= or ?f= ask, for a tile of the
// channel's Files tab (ws_file_thumb_url()). It is the copy the API's
// preview of the same picture already keeps (ws_file_preview()), sent only
// after the Workspace checks above and never kept by a shared cache.
//
// Here, after the session and the connection were let go: making one can
// take seconds, and nothing else waits on this request meanwhile.
$derivative_status = '';

// A video's frame: made on the first request after the connection was let
// go, under the derivative's lock and the encode slots. With no ffmpeg, or
// a read that failed or ran out of time, the answer is 404, never the
// video's bytes to an img; another request at work on it or every encode
// slot taken, a wait of a few seconds, then 503. Neither is kept by anyone.
if ($video_frame_request !== null) {
    $video_frame = pg_video_frame_waited($file['path'], $file['id'], $video_frame_request['width']);

    if ($video_frame['status'] !== 'frame') {
        header('Cache-Control: no-store');

        if ($video_frame['status'] === 'busy') {
            header('Retry-After: 2');
        }

        http_response_code(($video_frame['status'] === 'busy') ? 503 : 404);
        exit();
    }

    $derivative_status = 'derivative';
    $file['path'] = $video_frame['path'];
    $extension = 'webp';
    $file['download_name'] = pg_image_derivative_download_name($file['name'], $video_frame['width'], 'webp');

} else if (
    (isset($_GET['w']) || isset($_GET['f']) || ($image_negotiation['format'] !== ''))
    && !$image_original_asked
    && ($erp_document === false)
    && (($workspace_file === false) || isset($_GET['w']))
    && (($file['attachment'] != 1) || $form_photo)
) {
    if (!defined('PG_GET_FILE')) {
        define('PG_GET_FILE', true);
    }

    require_once(dirname(__FILE__) . '/includes/image_engine.php');

    $derivative_request = pg_image_derivative_request($_GET);

    if ($workspace_file && ($derivative_request !== null)) {
        $derivative_request = array('width' => 320, 'format' => '');
    }

    // The negotiated format at the asked width (0 = the picture's own).
    if ($image_negotiation['format'] !== '') {
        $derivative_request = array(
            'width'  => ($derivative_request !== null) ? $derivative_request['width'] : 0,
            'format' => $image_negotiation['format']);
    }

    if ($derivative_request !== null) {
        // Nothing makes a form photo's copies ahead of its visitors, so a
        // list of new photos waits for an encode slot for a moment instead
        // of being sent every original.
        $derivative = $form_photo
            ? pg_image_derivative_waited($file['id'], $file['path'], $derivative_request, pg_image_derivative_directory(), pg_image_delivery_settings($image_delivery_row))
            : pg_image_derivative($file['id'], $file['path'], $derivative_request, pg_image_derivative_directory(), pg_image_delivery_settings($image_delivery_row));
        $derivative_status = $derivative['status'];

        // Deleted by another request while its copy was made.
        if (!is_file($derivative['path'])) {
            header('Cache-Control: no-store');
            output_error(get_file_text('Sorry, the file that you requested does not exist. It might have recently been deleted or the address might be incorrect.'), 404);
        }

        if ($derivative_status === 'derivative') {
            $file['path'] = $derivative['path'];
            $extension = $derivative['extension'];

            // The plain address keeps the picture's name, so the copy saves
            // as photo.webp; a width asked for names it, as before.
            $file['download_name'] = (($image_negotiation['format'] !== '') && ($derivative_request['width'] < 1))
                ? pg_image_negotiated_download_name($file['name'], $derivative['extension'])
                : pg_image_derivative_download_name($file['name'], $derivative['width'], $derivative['extension']);
        }
    }
}

// The answer depends on Accept wherever the switch could give either format,
// the original included and on a 304 too, so a cache keeps one copy per
// format. Appended: another layer may have set Vary already.
if ($image_negotiation['vary']) {
    header('Vary: Accept', false);
}

$if_modified_since = '';
if(isset($_SERVER['HTTP_IF_MODIFIED_SINCE'])){
    $if_modified_since = preg_replace( '/;.*$/', '', $_SERVER['HTTP_IF_MODIFIED_SINCE']);
}

$file_changed = filemtime($file['path']);
$stylesheet = null;

// A stylesheet's pictures and fonts are sent with their versions, like a
// page's (pg_version_css()): one replaced under its name is asked for again.
// The stylesheet is then as new as the newest of them, or a browser's copy
// with the old address in it would be answered 304. Read here, after the
// access checks above; a stylesheet inside a workspace or an ERP document is
// sent as it is.
if (($extension == 'css') && !$erp_document && !$workspace_file && !$chat_attachment && ($file['attachment'] != 1)) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/asset_version.php');
    initialize_url_constants();

    $stylesheet = pg_css_placeholders((string) file_get_contents($file['path']));
    $file_changed = pg_css_version($file['path'], $stylesheet);
}

$last_modified = gmdate('D, d M Y H:i:s', $file_changed) . ' GMT';

// if user's cache is current, then output 304 not modified header
if ($if_modified_since == $last_modified) {
    header('HTTP/1.1 304 Not Modified');

// else user's cache is not current, so output last modified, content-type, and content-disposition
} else {
    header('Last-Modified: ' . $last_modified);

    // The name goes into Content-Disposition in quotes: a file stored with a
    // comma in its name before 2026.4.1 is otherwise read by Chrome as two
    // values of the header and refused (pg_http_content_disposition()).
    require_once(dirname(__FILE__) . '/includes/http_range.php');

    // if file can be displayed in browser, display file in browser
    if (isset($mimetype[$extension]) && ($mimetype[$extension] != 'application/octet-stream')) {
        header('Content-type: ' . $mimetype[$extension]);
        header('Content-Disposition: ' . pg_http_content_disposition($file['download_name'], true));

        // A compressed .svgz is drawn only when the browser knows it is gzip.
        $content_encoding = pg_http_content_encoding($extension, (string) @file_get_contents($file['path'], false, null, 0, 2));

        if ($content_encoding !== '') {
            header('Content-Encoding: ' . $content_encoding);
        }

        // HTML, XHTML, SVG and XML are documents the browser will execute
        // when they are opened by their own address: an inline <script> in
        // an uploaded .svg or .html would then run on this site's origin with
        // the visitor's session. Uploading them stays allowed -- SVG logos
        // and XML feeds are ordinary site content -- so the response is
        // neutralised instead: the sandbox directive drops the document into
        // an opaque origin with scripting, forms and plugins disabled, and
        // nosniff stops the browser from promoting a mislabelled type to a
        // document. A CSP header only governs documents, so an .svg placed in
        // an <img> tag or a CSS background keeps rendering exactly as before.
        if (in_array($extension, array('html', 'htm', 'xhtml', 'xht', 'svg', 'svgz', 'xml', 'xsl'), true)) {
            header('Content-Security-Policy: sandbox');
            // Once: IIS may add it from web.config (waf_send_nosniff()).
            if (function_exists('waf_send_nosniff')) {
                waf_send_nosniff();
            } else {
                header('X-Content-Type-Options: nosniff');
            }
        }

    // else file cannot be displayed in browser, so force download dialog
    } else {
        header('Content-type: application/octet-stream');
        header('Content-Disposition: ' . pg_http_content_disposition($file['download_name'], false));
    }
}

// Set expires header so that the file will be cached for 1 week.
// We previously used 1 day but Google PageSpeed Insights prefers 1 week+.
// This is the old header for caching a file.
header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 604800) . ' GMT');

$cache_control_type = '';

// get the cache control type differently based on the access control type
switch ($access_control_type) {
    // if the file is public then set the cache control type to public,
    // which means that proxies and browsers should cache it
    case 'public':
    case '':
        $cache_control_type = 'public';
        break;

    // if the file is any other access control type,
    // then set the cache control type to private,
    // which means that proxies should not cache it, but browsers can
    default:
        $cache_control_type = 'private';
        break;
}

// Set the cache-control header so that the file will be cached for 1 week.
// We previously used 1 day but Google PageSpeed Insights prefers 1 week+.
// This is the new header for caching a file.
// An ERP document is kept by nobody: not a proxy, and not the browser either,
// so signing out is the end of it.
// A workspace file may stay in the reader's browser, which draws it again every
// time the channel is opened, but never in a shared proxy.
if ($workspace_file) {
    $cache_control_type = 'private';
}

// A file a designed page opened depends on the visitor (the page's folder)
// and on the record as it is now (its filters): a shared cache keeping it
// would serve it to visitors the page does not show it to, and keep a record
// taken back to draft open for a week.
if ($designed_attachment) {
    $cache_control_type = 'private';
}

// A submitted-form or comment attachment was let through by the attachment
// check above, which a shared cache never runs: a CDN that keeps a public
// copy (by extension: .pdf, .jpg, .docx) would hand it to the next anonymous
// request for the same address, whatever the folder's access says.
if ($file['attachment'] == 1) {
    $cache_control_type = 'private';
}

// A negotiated picture through a CDN or proxy nobody confirmed keeps a copy
// per format: no shared cache keeps either answer (or the 304), so none can
// hand a browser the other's copy; the browser keeps its own for a week.
if ($image_negotiation['private']) {
    $cache_control_type = 'private';
}

// The original sent in place of a derivative that is still being made, or
// that the cache folder cannot hold yet, must not be kept under the
// derivative's address: the next request should get the derivative.
// A .css or .js file at its bare address (a style's "{path}site.js") is
// asked for again on every use: Edit JS and Edit CSS save it under the same
// name, and a week's copy would keep the old one in browsers and CDNs. The
// 304 above answers it while Last-Modified is the same.
if ($derivative_status === 'busy') {
    header('Cache-Control: no-store');
} else {
    require_once(dirname(__FILE__) . '/includes/http_range.php');
    header('Cache-Control: ' . (($erp_document || $chat_attachment || $volunteer_document) ? 'private, no-store' : ($cache_control_type . ', ' . pg_file_cache_lifetime($extension, $_GET))));
}

// A file shown at a one-time or timed short link's address is kept by nobody
// either: a CDN or browser copy would go on answering that address after the
// link was used or its time ran out (router.php).
if (defined('PG_SHORT_LINK_CLOSES')) {
    header('Cache-Control: private, no-store');
}

// Set the pragma cache.  Technically, this header should not be necessary,
// however we use it to make sure that this works in all browsers.
header('Pragma: public');

// if the user's cache is current, we don't need to output the file, so just exit
if ($if_modified_since == $last_modified) {
    exit();

// else if the file is a CSS or JS file, then replace placeholders (e.g. {path}) and then output file
// We added support for this with JS files in v9 so that halcyonic and verti themes would
// work in a sub-directory. halcyonic-config.js and verti-init.js require a path to be set.
} else if (
    ($extension == 'css')
    || ($extension == 'js')
) {
    if ($stylesheet !== null) {
        $content = pg_version_css($stylesheet, '&');
    } else {
        // get content of the file
        $content = file_get_contents($file['path']);

        // set PATH constant
        initialize_url_constants();

        // replace path placeholders
        $content = preg_replace('/{path}/i', PATH, $content);

        // Replace software directory placeholders.
        $content = preg_replace('/{software_directory}/i', SOFTWARE_DIRECTORY, $content);
    }

    // We are purposely using strlen instead of mb_strlen,
    // because we want to know the number of bytes and not the number of characters.
    header('Content-length: ' . strlen($content));
    
    echo $content;
    exit();

// else if x-sendfile is enabled then output file through Apache instead of PHP for performance reasons
// We can't use x-sendfile for CSS files because they might contain paths that need to be replaced.
// A derivative is sent by PHP as well: it is small, and it sits in
// data/cache/img, which mod_xsendfile's XSendFilePath may not allow.
} else if (defined('XSENDFILE') and XSENDFILE and ($derivative_status !== 'derivative') and ($file_store_answer !== 'copy')) {
    // we have to use an absolute path because x-sendfile assumes relative paths
    // are relative to the virtual files directory
    header('X-Sendfile: ' . FILE_DIRECTORY_PATH . '/' . $file['name']);
    exit();
    
// else just output the file through PHP, or the one part of it a Range
// header asks for: Safari plays a sound or a video only when it is answered
// 206 Partial Content, and every player winds forward that way. The access
// checks above have all run by now; a part is never more than the whole.
} else {
    if (!defined('PG_GET_FILE')) {
        define('PG_GET_FILE', true);
    }

    require_once(dirname(__FILE__) . '/includes/http_range.php');

    $size = (int) filesize($file['path']);

    $range = pg_http_range_answer(
        isset($_SERVER['HTTP_RANGE']) ? $_SERVER['HTTP_RANGE'] : '',
        isset($_SERVER['HTTP_IF_RANGE']) ? $_SERVER['HTTP_IF_RANGE'] : '',
        array($last_modified),
        $size);

    header('Accept-Ranges: bytes');

    if ($range === false) {
        http_response_code(416);
        header('Content-Range: ' . pg_http_content_range(false, $size));
        header('Content-length: 0');
        exit();
    }

    if (is_array($range)) {
        http_response_code(206);
        header('Content-Range: ' . pg_http_content_range($range, $size));
        header('Content-length: ' . ($range[1] - $range[0] + 1));
        pg_http_send_file_part($file['path'], $range[0], $range[1] - $range[0] + 1);
        exit();
    }

    header('Content-length: ' . $size);
    readfile($file['path']);
    exit();
}

/**
 * Translate when the translator is loaded, and fall back to English when it is not.
 *
 * router.php dispatches this file without going through init.php - deliberately,
 * because functions.php is megabytes and every image request would otherwise pay
 * for loading it - so lang() does not exist on the path that actually serves the
 * site's files. Every error message below used to call it anyway, which turned an
 * ordinary "this file is missing" into an uncaught Error and a blank HTTP 500,
 * hiding the real problem from whoever was trying to fix it. Mirrors waf_text(),
 * which exists for the same reason.
 */
function get_file_text($string)
{
    if (function_exists('lang')) {
        return lang($string);
    }

    if (!is_array($string)) {
        return $string;
    }

    // The array form carries the sentence plus the values that fill its
    // {var:n} placeholders. Left unsubstituted the fallback would print the
    // placeholder at the visitor.
    $text = isset($string['string']) ? $string['string'] : '';
    $vars = isset($string['vars']) ? $string['vars'] : array();

    if (!is_array($vars)) {
        $vars = array($vars);
    }

    $number = 1;

    foreach ($vars as $value) {
        $text = str_replace('{var:' . $number . '}', $value, $text);
        $number++;
    }

    return $text;
}

function output_error($error_message, $response_code = 0) {

    // Lost half way: the site is busy, and the message below would be wrong.
    if (function_exists('pg_db_guard_stop_if_lost')) {
        pg_db_guard_stop_if_lost();
    }

    // If there is a response code, then output header for that.
    if ($response_code) {

        // If this is PHP 5.4+ which has a function to do response codes, then use that.
        if (function_exists('http_response_code')) {
            http_response_code($response_code);

        // Otherwise create our own code.
        } else {
            switch ($response_code) {
                case 403:
                    header('HTTP/1.1 403 Forbidden');
                    break;

                case 404:
                    header('HTTP/1.1 404 Not Found');
                    break;

                case 410:
                    header('HTTP/1.1 410 Gone');
                    break;
            }
        }
    }

    $mysql_error = '';

    if (db::$con) {
        $mysql_error = mysqli_error(db::$con);
    }

    // The database's own text goes to the server log, never on the page.
    // Written here, as pg_db_failed() is in functions.php, which this file
    // does not load.
    if ($mysql_error !== '') {
        error_log('Pinegrap get_file: ' . $error_message . ' ' . $mysql_error);
    }

    echo
        '<!DOCTYPE html>
        <html lang="en">
            <head>
                <meta charset="utf-8">
                <title>Error</title>
            </head>
            <body>
                <div style="color: red">Error: ' . $error_message . '</div>
            </body>
        </html>';

    exit();
}

// Create function that can be used for general database queries that update or insert.
// It does not return anything.
function db($query) {
    mysqli_query(db::$con, $query) or output_error('Query failed.');
}

// Create function that can be used to query for a single value (e.g. SELECT COUNT(*) FROM page).
// No row answers null, as db_value() of includes/fn/core.php does: a warning
// here would go out ahead of the file's bytes where errors are shown.
function db_value($query) {
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
    $row = mysqli_fetch_row($result);
    return isset($row[0]) ? $row[0] : null;
}

// Create function that can be used to get an array of values for a single item (e.g. the properties for a single page)
function db_item($query) {
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
    return mysqli_fetch_assoc($result);
}

// Create function that can be used to get an array of multiple items (e.g. the properties of many pages)
function db_items($query) {

    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

    $items = array();
    
    while ($item = mysqli_fetch_assoc($result)) {
        $items[] = $item;
    }
    
    return $items;
}

// create function to escape information in database queries
function escape($string) {
    return mysqli_real_escape_string(db::$con, $string);
}

function log_activity($description, $user)
{
    // The address as includes/fn/forms.php records it: the visitor behind a
    // trusted proxy as the firewall resolves it, else the peer
    // (includes/authentication.php, loaded above).
    $query = "INSERT INTO log (log_description, log_ip, log_user, log_timestamp) "
            ."VALUES ('" . escape($description) . "', '" . escape(pg_auth_request_address()) . "', '" . escape($user) . "', UNIX_TIMESTAMP())";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
    
    // get a random number between 1 and 100 in order to determine if we should delete old log entries
    // there is a 1 in 100 chance that we will delete old log entries each time a log entry is added
    $random_number = rand(1, 100);
    
    // if the random number is 1, then delete old log entries
    // all log entries before 6 months ago are deleted
    if ($random_number == 1) {
        $query = "DELETE FROM log WHERE log_timestamp < (UNIX_TIMESTAMP() - 15552000)";
        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
    }
}

// create function to set user information if user is logged in
function initialize_user()
{
    // One request may reach this twice: a workspace channel's file reads the
    // visitor first, and a folder that is not public asks again. The
    // constants are set by then. Defining one again is a warning (an error
    // from PHP 9), and where errors are shown the warnings went out ahead of
    // the file's bytes, which broke the picture.
    if (defined('USER_LOGGED_IN')) {
        return;
    }

    // check if remember me is on
    $query = "SELECT remember_me FROM config";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    $remember_me = $row['remember_me'];

    // Remember-me via the sign-in cookie's token, but only when no session user is
    // set yet. Same shape as initialize_user(): verify the token, load the row by
    // id, adopt it into the session. This used to be a second copy of the cookie
    // auto-login; it now shares pg_load_user_row() with initialize_user().
    if (
        ($remember_me == 1)
        && (isset($_SESSION['sessionuserid']) == FALSE)
        && (pg_sign_in_cookie() !== '')
    ) {
        $token_user_id = pg_auth_token_verify(pg_sign_in_cookie());

        // The refusals initialize_user() makes, from the same function: a
        // disabled account's or a blocked member's token signs nobody in and
        // its cookie is cleared. A token whose account owes a second factor
        // is only not adopted here: the cookie stays, so the panel's next
        // request retires it and sends the visitor to the setup. A session
        // opened here would pass the panel without either check.
        $remembered_refusal = $token_user_id ? pg_auth_remembered_signin_refusal($token_user_id) : '';

        if ($remembered_refusal === 'factor') {
            // Not adopted; the cookie is left for the panel.
        } elseif ($token_user_id && ($remembered_refusal === '')) {

            $user = pg_load_user_row($token_user_id);

            if (is_array($user) && isset($user['id'])) {
                pg_session_sign_in($user['id'], $user['username']);
                pg_session_bind_token(pg_sign_in_cookie_selector(), $user['id']);
                log_activity(pg_log_lang(array('string' => 'user logged in')), $user['username']);
            } else {
                $user = null;
            }

        // else the token is not valid, so delete the cookie
        } else {
            pg_sign_in_cookie_clear();
        }

    // else if there is a signed-in user id in the session, load that row
    } else if (isset($_SESSION['sessionuserid']) == TRUE) {

        // The same binding check the pages make (pg_session_token_binding_broken()
        // in includes/authentication.php): a session whose token row was
        // revoked ends here too, else a file in a private folder would still
        // be served to it.
        $binding_broken = pg_session_token_binding_broken();

        if ($binding_broken !== '') {
            log_activity(pg_log_lang(array('string' => 'session ended on this device ({var:1})', 'vars' => array($binding_broken))), (string) ($_SESSION['sessionusername'] ?? ''));

            session_unset();
            session_destroy();
            pg_sign_in_cookie_clear();
        } elseif (!pg_auth_user_disabled((int) $_SESSION['sessionuserid'])) {
            // A disabled account's live session is treated as signed out.
            $user = pg_load_user_row((int) $_SESSION['sessionuserid']);
        }
    }

    // if the user is logged in, then store user info in global constants to be used later
    if (isset($user) == TRUE) {
        define('USER_LOGGED_IN', TRUE);
        define('USER_ID', $user['id']);
        define('USER_EMAIL_ADDRESS', $user['email_address']);
        define('USER_ROLE', $user['role']);
        define('USER_MEMBER_ID', $user['member_id']);
        define('USER_EXPIRATION_DATE', $user['expiration_date']);

        // check_view_access() reads USER_MEMBER for membership folders; mirror the
        // active-member rule used by initialize_user() in includes/fn/auth.php.
        // The day is the site's: this file never runs init.php, so without
        // the site time zone a membership that ended yesterday on the site
        // would still count as running while the server's day lags behind.
        initialize_timezone();

        if ((USER_MEMBER_ID != '') && ((USER_EXPIRATION_DATE == '') || (USER_EXPIRATION_DATE == '0000-00-00') || (USER_EXPIRATION_DATE >= date('Y-m-d')))) {
            define('USER_MEMBER', true);
        } else {
            define('USER_MEMBER', false);
        }

        if ((USER_ROLE < 3) || ($user['manage_forms'] == 'yes')) {
            define('USER_MANAGE_FORMS', true);
        } else {
            define('USER_MANAGE_FORMS', false);
        }

    // else the user is not logged in, so store that
    } else {
        define('USER_LOGGED_IN', FALSE);
        define('USER_ID', '');
    }
}

// Whether the signed-in visitor sent this file with a record of theirs that a
// page shows them (pg_record_file_own_access()). Asked only where the file
// would otherwise be refused, so the rule is loaded only there.
function get_file_own_record($file_id)
{
    if (!defined('PG_GET_FILE')) {
        define('PG_GET_FILE', true);
    }

    require_once(dirname(__FILE__) . '/includes/record_files.php');

    return pg_record_file_own_access($file_id, (int) USER_ID);
}

// Whether a classic form list view shows the record a file was sent with to
// this visitor (pg_record_file_classic_list_shows()); its viewer filter is
// checked by the caller.
function get_file_classic_list_shows($form_list_view, $submitted_form)
{
    if (!defined('PG_GET_FILE')) {
        define('PG_GET_FILE', true);
    }

    require_once(dirname(__FILE__) . '/includes/record_files.php');

    $viewer = array();

    if (USER_LOGGED_IN == true) {
        $viewer = array(
            'username' => (string) ($_SESSION['sessionusername'] ?? ''),
            'email_address' => pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS),
        );
    }

    return pg_record_file_classic_list_shows($form_list_view, $submitted_form['custom_form_page_id'], $submitted_form['id'], $viewer);
}

/**
 * Whether the request fetches a part of a page (an <img>, a style sheet, a
 * font), so that no one reads what is answered in its place.
 *
 * @return bool
 */
function get_file_is_subresource()
{
    return function_exists('waf_fetch_is_subresource') && waf_fetch_is_subresource(
        isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '',
        isset($_SERVER['HTTP_SEC_FETCH_DEST']) ? $_SERVER['HTTP_SEC_FETCH_DEST'] : '',
        isset($_SERVER['HTTP_ACCEPT']) ? $_SERVER['HTTP_ACCEPT'] : ''
    );
}

/**
 * What the signed-in visitor reads whose own access to a file's folder, or
 * own membership, has ended: what a page of the folder says, with the day and
 * the order; and who never had access, the products on sale that open the
 * folder. A file fetched as a part of a page keeps the general sentence.
 *
 * @param string $kind      'access', 'membership' or 'refused'
 * @param int    $folder_id the file's folder
 * @param string $text      the general sentence
 * @return string HTML
 */
function get_file_ended_message($kind, $folder_id, $text)
{
    if (get_file_is_subresource()) {
        return get_file_text($text);
    }

    // The visitor's own dates, on a file address a CDN may cache by its
    // extension.
    header('Cache-Control: no-store');

    initialize_url_constants();

    require_once(PG_FUNCTIONS_DIR . '/includes/file_access_ended.php');

    $config = $GLOBALS['router_config_row'] ?? null;

    if ($kind === 'refused') {
        $message = pg_file_access_sale_message($folder_id, $config);

        return ($message !== '') ? $message : get_file_text($text);
    }

    return ($kind === 'membership') ? pg_file_membership_ended_message($config) : pg_file_access_ended_message($folder_id, $config);
}

/**
 * Send a visitor who is not signed in to the site's sign-in page (the designed
 * one, else the classic screen: pg_file_sign_in_url()), and back to this file
 * once they are.
 *
 * Only for a request that draws a page. A page's sub-resource fetch - an
 * <img>, a style sheet, a font - cannot show a sign-in form in its place: the
 * browser follows the redirect, is handed HTML where it expected pixels and
 * drops it, and the firewall has counted one more call to the sign-in screen
 * on the visitor's address. A page with forty such images spent the whole
 * sign-in allowance in one second and had its reader banned for an hour. Such
 * a fetch is refused here, with a status the page's script can read, and goes
 * nowhere. router.php loads waf.php, which judges the request's kind, before
 * it dispatches this file.
 *
 * @param string $screen the classic screen's file name, with a query of its own when
 *                       it has one (registration_entrance.php?allow_guest=true)
 */
function get_file_sign_in_redirect($screen)
{
    if (get_file_is_subresource()) {
        // An answer for this visitor on a file address a CDN may cache by its
        // extension.
        header('Cache-Control: no-store');
        output_error(get_file_text('Sorry, you need to sign in to view this file.'), 403);
    }

    initialize_url_constants();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_address.php');

    $here = pg_url_without_send_to(get_request_uri());
    $url = pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/' . $screen, $here);

    // The site's designed sign-in page when it has one. Loaded only here, for
    // a request that is redirected.
    require_once(PG_FUNCTIONS_DIR . '/includes/file_sign_in.php');

    $url = pg_file_sign_in_url($screen, $here, $url, $GLOBALS['router_config_row'] ?? null);

    header('Location: ' . URL_SCHEME . HOSTNAME . $url);
    exit();
}

function initialize_url_constants()
{
    if (!defined('HOSTNAME')) {
        define('HOSTNAME', $_SERVER['HTTP_HOST']);
    }

    if (mb_strtoupper(mb_substr(PHP_OS, 0, 3)) == 'WIN') {
        $delimiter = '\\';
    } else {
        $delimiter = '/';
    }

    $path_parts = explode($delimiter, dirname(__FILE__));
    if (!defined('SOFTWARE_DIRECTORY')) {
        define('SOFTWARE_DIRECTORY', $path_parts[count($path_parts) - 1]);
    }

    // In any case, as init.php finds it: the address keeps the spelling it
    // was typed with, which on Windows need not be the folder's.
    $position = mb_strripos($_SERVER['SCRIPT_NAME'], '/' . SOFTWARE_DIRECTORY);

    if ($position === FALSE) {
        $url_path = '/';
    } else {
        $url_path = mb_substr($_SERVER['SCRIPT_NAME'], 0, $position);
    }

    if ($url_path != '/') {
        $url_path .= '/';
    }

    if (!defined('PATH')) {
        define('PATH', $url_path);
    }
}


// create function to get current URL
function get_request_uri()
{
    // X-Rewrite-URL counts on IIS only (pg_request_uri_from_server()).
    return pg_request_uri_from_server($_SERVER);
}

// Local copy of the helper in includes/fn/core.php. This script is required
// directly by router.php without loading functions.php, so it has to stand on
// its own. KEEP IN SYNC with check_if_request_is_secure() in core.php - a
// mismatch means downloads and pages disagree about whether the visitor is on
// HTTPS. The parsing and the peer trust are includes/fn/request_scheme.php's,
// loaded above, so only the direct check and the two calls are repeated here.
function check_if_request_is_secure()
{
    // Direct TLS on the origin. Always trusted - set by the web server, not the client.
    if (
        (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == '443')
    ) {
        return TRUE;
    }

    // Forwarded headers are client-supplied: believed only from a trusted
    // peer (Trusted Proxies, a Cloudflare edge, or the config constant).
    if (!pg_forwarded_https($_SERVER)) {
        return FALSE;
    }

    $remote = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';

    $trusted = function_exists('waf_setting') ? (string) waf_setting('waf_trusted_proxies', '') : '';

    return pg_https_peer_trusted($remote, $trusted);
}

// Create a function that we can use to set the timezone before we need to use date functions
// in PHP.  We create a function and selectively run this code in order to increase performance.
// We are not updating MySQL unlike other areas of the system in order to increase performance here.
function initialize_timezone()
{
    // If PHP is at least v5.1.3, then update timezone in PHP.
    if (version_compare(PHP_VERSION, '5.1.3', '>=') == true) {
        // Use the timezone set in the site settings when this PHP knows it
        // (a system time zone database without the legacy links does not
        // know old names such as US/Eastern); otherwise the server's.
        if ((TIMEZONE == '') || !@date_default_timezone_set(TIMEZONE)) {
            date_default_timezone_set(@date_default_timezone_get());
        }
    }
}