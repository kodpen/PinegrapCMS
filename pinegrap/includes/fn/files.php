<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: File names, upload limits and blocked uploads.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}


// Claims a file name for this request, false when another request holds it.
// A new file is written under its name first and gets its record after, so
// two people storing a file of one name at the same moment both found it free:
// one file was written over the other and two records led to it. The claim is
// a database lock that ends with the request's connection and is never waited
// for. A server that gives no answer (NULL) holds nobody back. GET_LOCK names
// belong to the whole database server, hence the database in it.
function pg_file_name_claim($name)
{
    $claimed = db_value(
        "SELECT GET_LOCK(CONCAT('pg_file_', MD5(CONCAT(DATABASE(), ':', '" . e(mb_strtolower((string) $name)) . "'))), 0)");

    return ($claimed === null) || ($claimed === false) || ((int) $claimed === 1);
}

// Create function that will allow us to get a unique name for an item
// in order to prevent multiple items from having the same name.
// Properties:
// name: the name of the item that you are attempting to use.
// type: the type of item (e.g. common region)
function get_unique_name($properties)
{
    $name = $properties['name'];
    $type = $properties['type'];
    // Determine if name is available in different ways depending on the type.
    switch ($type) {
        // For pages and files, we use a special function because
        // we need to make sure there are no name space conflicts in web root.
        case 'page':
        case 'file':
            // An address that still leads to a record's replaced file.
            if (($type === 'file') && function_exists('pg_record_old_file_kept') && pg_record_old_file_kept($name)) {
                break;
            }

            // A file's name is claimed before it is looked up: asked the
            // other way round, another request could write its record in
            // between.
            if (
                (($type !== 'file') || pg_file_name_claim($name))
                && ((($type === 'file') && function_exists('pg_file_name_available'))
                    ? pg_file_name_available($name)
                    : (check_name_availability(array('name' => $name)) == true))
            ) {
                return $name;
            }
            break;
        case 'common_region':
        case 'designer_region':
            if (db_value("SELECT COUNT(*) FROM cregion WHERE cregion_name = '" . escape($name) . "'") == 0) {
                return $name;
            }
            break;
        case 'folder':
            if (db_value("SELECT COUNT(*) FROM folder WHERE folder_name = '" . escape($name) . "'") == 0) {
                return $name;
            }
            break;
        case 'menu':
            if (db_value("SELECT COUNT(*) FROM menus WHERE name = '" . e($name) . "'") == 0) {
                return $name;
            }
            break;
        case 'style':
            if (db_value("SELECT COUNT(*) FROM style WHERE style_name = '" . escape($name) . "'") == 0) {
                return $name;
            }
            break;
        case 'product':
            if (db_value("SELECT COUNT(*) FROM products WHERE name = '" . escape($name) . "'") == 0) {
                return $name;
            }
            break;
        case 'product_group':
            if (db_value("SELECT COUNT(*) FROM product_groups WHERE name = '" . escape($name) . "'") == 0) {
                return $name;
            }
            break;
        case 'email_campaign_profile':
            if (db_value("SELECT COUNT(*) FROM email_campaign_profiles WHERE name = '" . e($name) . "'") == 0) {
                return $name;
            }
            break;
    }
    // If we have gotten here, then the name is already in use,
    // so prepare new name differently based on the item type.
    switch ($type) {
        default:
            // A name is cut to fit its column (100 characters) before its
            // suffix: a longer one would be cut by the column after the
            // suffix and come out as the name it was meant to differ from.
            $new_name = pg_bracket_suffix_name($name, pg_unique_name_limit($type));
            break;
        case 'file':
            $new_name = pg_file_unique_suffix_name($name);
            break;
        // For menus use a dash instead of brackets because we don't allow brackets in menu names
        // The base is cut to fit the 100-character column, or the column
        // would cut the suffix off and the copy would get the same name.
        case 'menu':
            $new_name = pg_dash_suffix_name($name, pg_name_max_length());
            break;
    }
    // Use recursion to check if this new name is unique
    // and get a different name if necessary.
    return get_unique_name(array(
        'name' => $new_name,
        'type' => $type
    ));
}
// The next name a taken file name gets: "[1]" before a short extension (or
// at the end of a name with none or a long one), a "[n]" already there
// counted up, the part before it cut so the whole stays inside the
// 100-character column. Pure.
function pg_file_unique_suffix_name($name)
{
    $position_of_last_period = mb_strrpos($name, '.');
    $extension = '';

    if ($position_of_last_period !== false) {
        $extension = mb_substr($name, $position_of_last_period + 1);
    }

    $has_extension = (($extension != '') && (mb_strlen($extension) < 6));
    $stem = $has_extension ? mb_substr($name, 0, $position_of_last_period) : $name;
    $tail = $has_extension ? '.' . $extension : '';

    if (preg_match('/(.*?)\[(\d+)\]$/', $stem, $matches) == 1) {
        $stem = $matches[1];
        $unique_suffix = '[' . ($matches[2] + 1) . ']';
    } else {
        $unique_suffix = '[1]';
    }

    $room = 100 - mb_strlen($unique_suffix) - mb_strlen($tail);

    if (mb_strlen($stem . $unique_suffix . $tail) > 100) {
        $stem = mb_substr($stem, 0, $room);
    }

    return $stem . $unique_suffix . $tail;
}

// The first name from $name on, counted up with pg_file_unique_suffix_name(),
// that $is_taken (a callable given the name) does not hold; '' once $limit
// names were all held. Pure. A door that writes into the files directory
// asks it with a check of the disk beside get_unique_name(), which reads the
// records and the web root only: a file there with no record was written
// over.
function pg_file_name_free_of($name, $is_taken, $limit = 1000)
{
    for ($i = 0; $i < $limit; $i++) {
        if (!$is_taken($name)) {
            return $name;
        }

        $name = pg_file_unique_suffix_name($name);
    }

    return '';
}

// The name a new file is stored under: get_unique_name(), which reads the
// records and the web root, and a look at the files directory itself. A file
// there with no record (left by a request that died, a restored database or a
// hand copy) holds its name as well: a door that refuses to write over it
// failed on every try, and one that does not wrote over it. '' when $limit
// names in a row were held.
function pg_file_name_free($name, $limit = 1000)
{
    for ($i = 0; $i < $limit; $i++) {
        $name = get_unique_name(array('name' => $name, 'type' => 'file'));

        if (!file_exists(FILE_DIRECTORY_PATH . '/' . $name)) {
            return $name;
        }

        $name = pg_file_unique_suffix_name($name);
    }

    return '';
}

// Reduce a string to characters that survive a round trip through a URL.
//
// A file whose name is not ASCII cannot be opened on an IIS install. Measured
// on one: the browser requests the percent-encoded UTF-8 path correctly, but
// PHP is handed REQUEST_URI already decoded and re-encoded in the server's ANSI
// code page, so "görüntüsü" arrives as the single bytes f6/fc rather than the
// UTF-8 pairs c3b6/c3bc that were stored. router.php looks the file up with
// WHERE name = <those bytes> and finds nothing, and the visitor gets the site's
// 404 page. rawurldecode() cannot help — there is nothing left to decode.
//
// Nothing in the request path can be fixed from here, so the name is kept
// inside the character set that has no such problem. Turkish is mapped first:
// a generic accent-stripper turns ı into i but also turns İ into I and leaves
// ş and ğ to be replaced wholesale, which produces names nobody recognises.
//
// Files stored before this are untouched and keep working if they already did.
//
// The letters of the other alphabets an address is written from (Cyrillic,
// Greek, Armenian, Georgian) follow with the addresses' own table:
// "отчёт.pdf" is "otchet.pdf". $all_letters false gives the name a file was
// stored under before that, for finding such a file.
function pg_ascii_file_name($value, $all_letters = true)
{
    $map = array(
        // Turkish
        'ı' => 'i', 'İ' => 'I', 'ş' => 's', 'Ş' => 'S', 'ğ' => 'g', 'Ğ' => 'G',
        'ü' => 'u', 'Ü' => 'U', 'ö' => 'o', 'Ö' => 'O', 'ç' => 'c', 'Ç' => 'C',
        // Latin-1 and common Latin Extended
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'ā' => 'a', 'ă' => 'a', 'ą' => 'a',
        'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A', 'Ā' => 'A', 'Ă' => 'A', 'Ą' => 'A',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e', 'ė' => 'e', 'ę' => 'e', 'ě' => 'e',
        'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Ē' => 'E', 'Ė' => 'E', 'Ę' => 'E', 'Ě' => 'E',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ī' => 'i', 'į' => 'i',
        'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ī' => 'I', 'Į' => 'I',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ō' => 'o', 'ø' => 'o', 'ő' => 'o',
        'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ō' => 'O', 'Ø' => 'O', 'Ő' => 'O',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ū' => 'u', 'ů' => 'u', 'ű' => 'u',
        'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ū' => 'U', 'Ů' => 'U', 'Ű' => 'U',
        'ñ' => 'n', 'Ñ' => 'N', 'ń' => 'n', 'Ń' => 'N', 'ň' => 'n', 'Ň' => 'N',
        'ý' => 'y', 'Ý' => 'Y', 'ÿ' => 'y', 'ž' => 'z', 'Ž' => 'Z', 'ź' => 'z', 'Ź' => 'Z', 'ż' => 'z', 'Ż' => 'Z',
        'š' => 's', 'Š' => 'S', 'ś' => 's', 'Ś' => 'S', 'ř' => 'r', 'Ř' => 'R',
        'ď' => 'd', 'Ď' => 'D', 'ť' => 't', 'Ť' => 'T', 'ł' => 'l', 'Ł' => 'L',
        'ć' => 'c', 'Ć' => 'C', 'č' => 'c', 'Č' => 'C',
        'æ' => 'ae', 'Æ' => 'AE', 'œ' => 'oe', 'Œ' => 'OE', 'ß' => 'ss',
        'ð' => 'd', 'Ð' => 'D', 'þ' => 'th', 'Þ' => 'TH');

    $value = strtr($value, $map);

    if ($all_letters) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_letters.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/content.php');

        $value = pg_address_to_ascii($value);
    }

    // Whatever is left outside the set — other alphabets, emoji, punctuation
    // that means something in a URL — becomes an underscore. A run of them
    // collapses, so a name written entirely in another script does not turn
    // into forty underscores.
    //
    // Square brackets are IN the set, and that is not an oversight. They are
    // the software's own suffix for a name that is taken — get_unique_name()
    // produces "photo[1].png" — and the release files are named the same way:
    // pinegrap_hash_referance[2026.4.1].json. Stripping them renamed those on
    // upload, so the update mechanism asked for a file that no longer existed
    // under that name and every integrity check failed to fetch its reference.
    // They are safe: measured, /avatar-2[2].png answers 200.
    $value = preg_replace('/[^A-Za-z0-9._\-\[\]]+/', '_', $value);
    $value = preg_replace('/_{2,}/', '_', $value);
    $value = trim($value, '_');

    return $value;
}

// ── What an uploaded file may never be called ──────────────────────────────
//
// One rule for every door a file comes in through: the file manager, the
// classic upload screen, the editors' pickers, the public forms, the zip and
// site importers and the API. A name is refused when the web server would run
// it or read it as its own settings -- .php under every name a handler has
// been mapped to, the scripts other servers run, what Windows executes,
// .htaccess, web.config and the like.
//
// Every extension in the name has to pass, not only the last one: a
// misconfigured Apache serves "shell.php.jpg" as PHP. The comparison is on
// the lower-cased name, so "Shell.PHP" is the same file as "shell.php".
//
// The lists live here rather than in the file manager because the file
// manager is only one of the doors. Uploading in the backup folder and
// extracting an archive add a couple of names of their own on top of these.
function pg_blocked_upload_names()
{
    return array('web.config', '.htaccess', '.htpasswd', '.user.ini', 'php.ini');
}

function pg_blocked_upload_extensions()
{
    return array(
        // PHP, under every name a handler has been mapped to
        'php', 'php2', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phps', 'phtml', 'phtm', 'phar', 'pht', 'phpt', 'hphp', 'ctp',
        // The server's own settings
        'htaccess', 'htpasswd', 'config', 'ini', 'inc', 'conf',
        // Scripts other servers run
        'cgi', 'fcgi', 'pl', 'py', 'pyc', 'rb', 'sh', 'bash', 'zsh', 'ksh', 'csh',
        'jsp', 'jspx', 'jsw', 'jsv', 'jspf', 'asp', 'aspx', 'asa', 'asax', 'ascx', 'ashx', 'asmx', 'axd', 'cshtml', 'vbhtml',
        'cfm', 'cfc', 'cfml', 'shtml', 'shtm', 'stm',
        // What Windows runs when it is opened
        'exe', 'com', 'bat', 'cmd', 'msi', 'msp', 'mst', 'dll', 'so', 'jar', 'scr', 'pif', 'cpl', 'msc', 'hta',
        'vbs', 'vbe', 'ws', 'wsf', 'wsh', 'ps1', 'psm1', 'psd1', 'reg', 'lnk');
}

// The last segment of a path, cut at the last "/" by hand, as basename() cuts
// it on Linux, trailing slashes ignored. For a name a person gave (an upload,
// an archive entry, a link) basename() itself is not used: before PHP 8.0 it
// reads the name in the server's locale, and in the "C" locale it drops the
// non-ASCII letters a segment starts with ("Özet.pdf" becomes "zet.pdf",
// "отчет.xlsx" becomes ".xlsx"). A caller that also takes "\" as a separator
// turns it into "/" first.
function pg_basename($path)
{
    $path = rtrim((string) $path, '/');
    $slash = strrpos($path, '/');

    return ($slash === false) ? $path : substr($path, $slash + 1);
}

// The last segment without its last extension, as pathinfo($path,
// PATHINFO_FILENAME) gives it from PHP 8.0: "Özet.tar.gz" is "Özet.tar",
// ".htaccess" is "". For a name a person gave, for the reason pg_basename()
// gives.
function pg_file_name_stem($path)
{
    $base = pg_basename($path);
    $dot = strrpos($base, '.');

    return ($dot === false) ? $base : substr($base, 0, $dot);
}

// Whether a name, as the operator or the visitor gave it, is one the rule
// above refuses. Asked before prepare_file_name() so the refusal can name the
// file as it was sent; a dotfile counts, because a name with nothing in front
// of its extension is a hidden file, not a file called by its extension.
function pg_upload_name_blocked($name)
{
    $base = mb_strtolower(pg_basename(trim(str_replace('\\', '/', (string) $name))));

    if (($base == '') or (mb_substr($base, 0, 1) == '.')) {
        return true;
    }

    if (in_array($base, pg_blocked_upload_names(), true)) {
        return true;
    }

    $blocked = pg_blocked_upload_extensions();
    $parts = explode('.', $base);

    array_shift($parts);

    foreach ($parts as $part) {
        if (in_array($part, $blocked, true)) {
            return true;
        }
    }

    return false;
}

// The type a Create File post (create_file.php) names, in lower case, or ''
// for one the screen's type menu does not offer. Only these take the typed
// content; another posted type made an empty file under any extension.
function pg_create_file_type($posted)
{
    if (!is_string($posted)) {
        return '';
    }

    $type = strtolower(trim($posted));

    return in_array($type, array('txt', 'json', 'svg', 'xml', 'css', 'js'), true) ? $type : '';
}

// The name a typed Create File name and its type give, before
// prepare_file_name(). The type gives the extension, so a typed copy of it
// at the end is not doubled ("style.css" with .css stays "style.css");
// another extension typed is part of the name.
function pg_create_file_typed_name($typed, $type)
{
    $name = is_string($typed) ? trim($typed) : '';
    $suffix = '.' . $type;

    if ((strlen($name) >= strlen($suffix)) && (strtolower(substr($name, -strlen($suffix))) === strtolower($suffix))) {
        $name = substr($name, 0, -strlen($suffix));
    }

    return $name . $suffix;
}

// A volunteer's document file (includes/fn/volunteer_documents.php) is
// stored under this prefix with attachment = 1 and folder = 0, so it sits in
// no File Manager folder; the panel search and the file pickers that may
// reach files outside a folder leave these names out with
// pg_volunteer_doc_files_sql(), and get_file.php opens one only after the
// document's own check.
if (!defined('PG_VOLUNTEER_DOC_PREFIX')) {
    define('PG_VOLUNTEER_DOC_PREFIX', 'volunteer-doc-');
}

/**
 * The condition that leaves volunteer document files out of a files query,
 * starting with " AND ". Pure.
 *
 * @param string $column the name column, qualified when the query joins
 * @return string
 */
function pg_volunteer_doc_files_sql($column = 'name')
{
    return ' AND (' . $column . " NOT LIKE '" . PG_VOLUNTEER_DOC_PREFIX . "%')";
}

// The one file the panel never hands out: dkim.key, the private key that
// signs the site's mail. get_file.php never serves it, whatever folder its
// record sits in (older installations registered it in a public folder), so
// the file screens show no content for it, leave it out of the archives they
// build, and neither copy it nor rename it: an archive, a copy or a renamed
// file would be an ordinary file that get_file.php then serves. The mailer
// reads it by this name, so it stays where the SMTP settings screen wrote it. Other .key
// and .pub files are not affected.
function pg_file_withheld($name)
{
    return mb_strtolower(trim((string) $name)) === 'dkim.key';
}

// Whether a file in the object store has to come back to the disk: a rename
// or the design flag made it a file the move job never takes
// (pg_file_storage_movable(): a design or theme file, a style sheet, a
// script), which the design screens, the code editors and the design export
// read only by path, and whose {path} get_file.php rewrites only on the disk.
// Pure; $row is the files row as it is after the change, with storage and
// storage_key.
function pg_file_storage_comes_home(array $row)
{
    return function_exists('pg_file_storage') && function_exists('pg_file_storage_movable')
        && (pg_file_storage($row) === 's3') && !pg_file_storage_movable($row);
}

// Brings back to the disk the stored files among these ids that may no
// longer stay in the object store (pg_file_storage_comes_home()), once the
// door that renamed them or set their design flag has written its row. The
// bytes are copied into the file directory (pg_file_make_local()), which the
// general job's reconcile pass then sets the row back to local for; a file
// whose bytes cannot be fetched now stays stored, still served, and is named
// in the Site Log.
function pg_file_storage_bring_home($ids)
{
    if (!function_exists('pg_file_storage_ready') || !pg_file_storage_ready()) {
        return;
    }

    $ids = array_values(array_filter(array_map('intval', (array) $ids)));

    if (!$ids) {
        return;
    }

    $rows = db_items("SELECT id, name, design, theme, storage, storage_key FROM files
        WHERE storage = 's3' AND id IN (" . implode(',', $ids) . ")");

    foreach ((is_array($rows) ? $rows : array()) as $row) {
        if (pg_file_storage_comes_home($row) && (pg_file_make_local($row['name']) === '')) {
            log_activity(pg_log_lang(array('string' => 'The file {var:1} could not be brought back from the object store to the disk.', 'vars' => array($row['name']))), 'UNKNOWN');
        }
    }
}

// Whether this person may not give a file this name. The one such name is
// dkim.key: the mailer signs the site's mail with whatever file is called
// that (includes/fn/mail.php), and the SMTP settings screen offers its
// record's description as the TXT record to publish. Staff (roles 0-2) may
// add it; a basic user (role 3) and a visitor who is not signed in ($role
// null) may not. $name is the name as it will be stored, so a name that only
// becomes dkim.key on the way in ("dkım.key" after pg_ascii_file_name()) or
// that a case-insensitive file system keeps as the same file ("DKIM.KEY") is
// the same name.
function pg_file_name_reserved($name, $role)
{
    return pg_file_withheld($name) && (($role === null) || ((int) $role >= 3));
}

// The one sentence every door says when it refuses such a file.
function pg_upload_blocked_message($name = '')
{
    if ((string) $name != '') {
        return lang(array('string' => 'Sorry, {var:1} was not accepted. Files of that type cannot be uploaded here.', 'vars' => $name));
    }

    return lang('Sorry, files of that type cannot be uploaded here.');
}

// The floor under the doors. Every door refuses such a file with a message
// of its own first; this is for the door that forgot to ask, so a name the
// rule refuses still never reaches the disk under that name. The dot in
// front of each refused extension becomes an underscore -- "shell.php.jpg"
// is stored as "shell_php.jpg", "web.config" as "web_config" -- so the file
// keeps its content and loses its teeth. Called from prepare_file_name(), so
// it applies wherever that does.
function pg_upload_neutralize_name($file_name)
{
    $file_name = (string) $file_name;
    $lower = mb_strtolower($file_name);

    if (in_array($lower, pg_blocked_upload_names(), true)) {
        return str_replace('.', '_', $file_name);
    }

    if (mb_strpos($file_name, '.') === false) {
        return $file_name;
    }

    $blocked = pg_blocked_upload_extensions();
    $parts = explode('.', $file_name);
    $result = array_shift($parts);

    foreach ($parts as $part) {
        $result .= (in_array(mb_strtolower($part), $blocked, true) ? '_' : '.') . $part;
    }

    return $result;
}

/**
 * One line of the Cleanup tool's list (includes/fn/clean_up_tool.php): a
 * Material icon and a name. The name is a path on disk; a file left in data/files outside the
 * uploader (FTP, an unpacked archive) keeps whatever name it was given, so it
 * is printed as text.
 *
 * @param string $icon the Material icon name (folder, insert_drive_file)
 * @param string $name
 * @return string
 */
function pg_clean_up_list_row($icon, $name)
{
    return '<li class="list-group-item bg-reset border-0 fg-danger"><span class="material-icons me-5">' . h((string) $icon) . '</span>' . h((string) $name) . '</li>';
}

/**
 * The Summary card of the Cleanup tool's old status column (the
 * product_builder layout of ui/edit-screen-wide-layout.md), a .pg-kv label
 * and value list (ui/look-kv-list.md): how many folders,
 * files and expired payment records the delete removes, and that it cannot
 * be undone. $records is null when e-commerce is off, so the row is left out.
 *
 * @param int      $folders
 * @param int      $files    files only, without the payment records
 * @param int|null $records  expired iyzipay_3ds_state rows, null to hide
 * @return string
 */
function pg_clean_up_summary($folders, $files, $records = null)
{
    $rows = array(
        lang('Folders') => (int) $folders,
        lang('Files') => (int) $files,
    );

    if ($records !== null) {
        $rows[lang('Expired payment records')] = (int) $records;
    }

    $output = '';
    foreach ($rows as $label => $value) {
        $output .= '
                                            <dt>' . h($label) . '</dt>
                                            <dd>' . pg_format_number($value, 0) . '</dd>';
    }

    return '
                                <div class="card mb-7">
                                    <h2 class="card-header bg-reset border-0 pg-title-section">
                                        ' . lang('Summary') . '
                                    </h2>
                                    <div class="card-body pt-0">
                                        <dl class="pg-kv mb-3">' . $output . '
                                        </dl>
                                        <p class="pg-text-meta fg-danger mb-0"><span class="material-icons align-middle me-2" aria-hidden="true">warning</span>' . lang('Everything listed here is deleted permanently.') . '</p>
                                    </div>
                                </div>';
}

/**
 * The places, relative to the software folder, that earlier releases carried
 * and this one no longer uses: what the Cleanup tool deletes
 * besides the sweep of data/temp, and what the Security Scan reports as
 * file_php_retired (includes/fn/security_scan_files.php). A folder dropped as
 * a whole is listed as the folder. One list: both read it here.
 *
 * A name comes off this list the moment the software starts using it again.
 * image_editor_save.php was once here as a LiveSite leftover while the name
 * served the previous image editor's endpoint -- so running the cleanup
 * deleted a live part of the software, and every save from the image editor
 * answered 404 from then on. That editor is gone now (the image editor is
 * assets/js/pg_image_editor.js, saved through image_editor_api.php), and its
 * files are listed below.
 *
 * Before adding a name here, check that nothing references it:
 * grep -rn "<name>" --include=*.php --include=*.js .
 * A PHP file deleted from the software folder or includes/ must join the
 * list: tools/check_pr.php refuses a change that drops one without it.
 *
 * @return string[]
 */
function pg_clean_up_file_list()
{
    return array(
        'image_editor_save.php',
        'assets/js/image_editor_modal.js',
        'assets/lib/image_editor',
        'image_editor_send.php',
        'image_editor_close.php',
        'threeds_payment.php',
        'changelog.php',
        'widget_api.php',
        'backend.min.css',
        'backend.src.css',
        'backend.min.js',
        'backend.src.js',
        'clean_up_software_trashs.php',
        'clean_up_software_trash.php',
        'add_product_variants.php',
        'assets/add_product_variants.js',
        'pinegrap.php',
        '../terminal.php',
        '../terminal_data.php',
        'files',
        'layouts',
        'error_log',
        'install/error_log',
        '../error_log',
        'assets/images/dashboard_bg_l.jpg',
        'assets/images/dashboard_bg_d.jpg',
        'data_api.php',
        'view_products_development.php',
        'datatable_serverside_script.php',
        'JSON.php',
        // The config.php editor. A screen that rewrote any define() in the file
        // let an administrator switch PHP execution back on from the panel; the
        // file is edited by hand where a site needs a setting changed.
        'edit_config.php',
        // PHP's information page, open to anybody. si.php draws the same
        // information behind its own gate (includes/fn/system_info.php); the
        // 2026.11.0 upgrade deletes this file too.
        'pi.php',
        // The offer library screens. An offer now owns its rule and its actions
        // through edit_offer.php, which writes the same tables; these screens
        // edited rows that several offers could share, so a change made here
        // silently changed every offer that used the row. They were taken out of
        // the menu with 2026.4.4 and nothing links to them any more.
        'view_offer_rules.php',
        'add_offer_rule.php',
        'edit_offer_rule.php',
        'view_offer_actions.php',
        'add_offer_action.php',
        'edit_offer_action.php',
        'includes/templates/view_offer_rules.php',
        'includes/templates/edit_offer_rule.php',
        'apps.php',
        'apps_settings.php',
        // The single Site Settings screen, 5219 lines of it. Its cards and its
        // save code were split into the eight category modules under
        // includes/settings/, which are reached through the dialog in the header
        // or, where there is no JavaScript, through settings_<category>.php.
        // Nothing links here any more and no code includes it. The dialog's
        // address resolver still recognises a settings.php link found in saved
        // content and opens the right pane instead of following it, so removing
        // the file costs only a bookmark typed straight into the address bar.
        'settings.php',
        // The MailChimp screen. Its card is in Site Settings -> Communication now,
        // reading and writing the same seven config columns, and nothing links
        // here any more.
        'mailchimp_settings.php',
        'includes/templates/mailchimp_settings.php',
        // A development leftover: a one-shot diagnostic page for the
        // shared-component placeholder invariant, written while that invariant was
        // being introduced. The designer's save path enforces the rule itself and
        // nothing links to the page.
        'check_shared_invariant.php',
        // The XML endpoint of the classic folder tree screen. Its script
        // (assets/folder_tree.js, listed below) is already retired and no other
        // code requests the endpoint, so it goes the same way.
        'get_folder_tree.php',
        // Legacy LiveSite container templates. The root add_container.php,
        // edit_container.php and view_containers.php render their markup inline,
        // and no page type maps to these templates, so nothing includes them.
        'includes/templates/edit_container.php',
        'includes/templates/view_containers.php',
        // The shipping method's service template. shipping_method.php draws its
        // form inline and nothing includes the template; dropped from the package
        // after 2026.4.10.
        'includes/templates/shipping_method_service.php',
        // PHPMailer 5.2 and the helper script of its successor. mail.php loads
        // PHPMailer 6 from includes/phpmailer/src and nothing named these.
        'includes/phpmailer/class.phpmailer.php',
        'includes/phpmailer/class.smtp.php',
        'includes/phpmailer/get_oauth_token.php',
        // The XML endpoint of the old product-group tree widget. No screen or
        // script requests it any more.
        'get_product_group_tree.php',
        // A third-party single-file barcode generator that sat at the web root
        // with its own request handler, callable by anyone without a session and
        // rendering an image of whatever size the request asked for. Nothing in
        // the software requested it: barcodes are drawn in the browser by
        // JsBarcode. Removed from the package with 2026.4.4.
        'barcode.php',

        // The pre-lib/ asset tree, superseded in 2026.4.4 and dropped from the
        // package. Every library below is also carried under assets/lib, the
        // bundles moved to assets/js and assets/css, the PHP libraries belong in
        // includes/, and includes/ now owns the language and template folders.
        // Installations upgraded from an older package still have these on disk,
        // so the names stay here until those sites have run the cleanup.
        'assets/DataTables',
        'assets/GoldenLayout',
        'assets/Inputmask-5.x',
        'assets/Jquery',
        'assets/JsBarcode',
        'assets/backend.src.css',
        'assets/backend.src.js',
        'assets/bootstrap-5.3.0',
        'assets/bootstrap-5.3.8',
        'assets/boxpacker',
        'assets/chartjs',
        'assets/chat_backend.min.js',
        'assets/chat_backend.src.js',
        'assets/ckeditor_4_20',
        'assets/class_suggestions.js',
        // The designer's fixed list of Bootstrap classes, replaced by the smart
        // completion (assets/js/pg_style_suggest.js with the predictor and the
        // generated vocabulary). Dropped from the package with 2026.11.0.
        'assets/js/class_suggestions.js',
        // The designer's script, now served as assets/js/style_designer.min.js
        // built from assets/js/style_designer.src.js. Renamed with 2026.11.0.
        'assets/js/style_designer.js',
        'assets/codemirror',
        'assets/codemirror-5.65.9',
        'assets/codemirror_modal.js',
        // CodeMirror 5, replaced by the code editor facade (assets/js/
        // pg_code_editor.js, CodeMirror 6 in assets/lib/code_editor) on every
        // screen, and the rich text editor's own copy, replaced by its
        // pgcodeeditor plugin (assets/js/pg_ckeditor_source.js). Dropped from the
        // package with 2026.11.0.
        'assets/lib/codemirror',
        'assets/lib/codemirror-5.65.9',
        'assets/lib/ckeditor_4_20/plugins/codemirror',
        // A third-party skin shipped beside moono-lisa that no editor named.
        // The CKEditor 4.22.1 build (2026.11.0) leaves it out.
        'assets/lib/ckeditor_4_20/skins/moono-dark',
        // TinyMCE 3.5.10, the "Previous" rich text editor, with its PHP list
        // and upload handlers. One rich text editor (CKEditor) is left; the
        // Editor version setting went with it. Dropped from the package with
        // 2026.11.0.
        'assets/lib/tiny_mce_3_5_10',
        // The jQuery UI timepicker add-on. The panel's and the sites' date and
        // time fields are drawn by assets/js/pg_datetime.js and pg_fields.js, so
        // no page loads it. Dropped from the package with 2026.11.0.
        'assets/lib/Jquery/jquery-ui-timepicker-addon-1.2.1.min.js',
        'assets/lib/Jquery/jquery-ui-timepicker-addon-1.2.1.src.js',
        // DataTables and its checkbox extension. Every panel list is drawn by
        // the list table driver (assets/js/pg_list_table.js) or is a plain
        // table, so no page loads them. Dropped from the package with 2026.11.0.
        'assets/lib/DataTables',
        'assets/lib/Jquery/jquery_datatables_checkbox.min.js',
        'assets/lib/Jquery/jquery_datatables_checkbox.min.js.map',
        'assets/colorpicker',
        'assets/dropzone',
        'assets/file-explorer',
        'assets/folder_tree.js',
        'assets/image_editor',
        'assets/iyzipay-php',
        'assets/json2',
        'assets/lazy',
        'assets/lightbox',
        'assets/local',
        'assets/multiselect-checkbox',
        'assets/page_designer.css',
        'assets/page_designer.js',
        // The folder screens and the classic files list, retired with 2026.11.0:
        // folders are made, renamed, set up and given their access rules in the
        // File Manager (view_folders.php), whose Files view has the list's
        // filters, sorting and actions.
        'add_folder.php',
        'edit_folder.php',
        'includes/forms/folder_form.php',
        'view_files.php',
        // Edit File, retired with 2026.11.0: a file is renamed, moved,
        // described, edited and converted in the File Manager's file window
        // (view_folders.php?file=N&window=1).
        'edit_file.php',
        // Edit Design File, retired with 2026.11.0: a design file is
        // renamed, moved, described, switched to a theme and opened in its
        // code editor in the same file window.
        'edit_design_file.php',
        // Upload File, retired with 2026.11.0: files and folders are uploaded
        // in the File Manager's Upload window (view_folders.php?upload=1),
        // which has the cloud picker too; other screens upload through the
        // panel's upload_files action.
        'add_file.php',
        // The legacy page designer, retired with 2026.11.0: a classic style
        // opens in the visual designer and a page's custom layout in
        // edit_page_layout.php.
        'page_designer.php',
        'assets/js/page_designer.js',
        'assets/css/page_designer.css',
        'assets/pg_carousel_layout.css',
        'assets/pg_civ_variants.js',
        'assets/pg_lightbox.css',
        'assets/pg_lightbox.js',
        'assets/phpexcel',
        'assets/phpmailer',
        'assets/product_builder.js',
        'assets/select2',
        'assets/stripe',
        'assets/style_designer.css',
        'assets/style_designer.js',
        'assets/templates',
        'assets/tiny_mce_3_5_10',
        'assets/vendor',
        // The logo of the third-party image editor the software used before its
        // own; nothing shows it since the image editor became pg_image_editor.js.
        'assets/images/icon_image_editor.png',
        // The rich text editor's old link window; the Link dialog and the
        // visual designer choose through the picker (pg_editor_bridge_script()).
        'editor_select_page_or_file.php',
        // The rich text editor's old image window; the Image dialog, the product
        // builder's pictures and a contact's photo choose through the picker.
        'editor_select_image.php',
        // The spreadsheet library the importers and the Paraşüt exports used
        // before the sheet reader (includes/fn/sheet_read.php) and the xlsx
        // writer (includes/fn/xlsx_write.php) took its place.
        'includes/phpexcel',
        // The top bar's "Ask the assistant" drawer and the chat that talked
        // with an assistant in a Workspace channel, retired with 2026.11.0:
        // the panel's Assistant column (includes/fn/assistant_panel.php)
        // shows the person's own talk.
        'includes/fn/panel_ask.php',
        'includes/asset_lists/js/pg_ask.txt',
        'assets/js/pg_ask_drawer.js',
        'assets/js/pg_ask_talk.js',
        'assets/js/pg_ask.min.js',
        // The refund without an answer found by its Site Log line; the refund
        // attempts (includes/fn/order_refund_attempts.php) took its place.
        'includes/fn/order_refund_unclear.php',
        // The per-screen .ico and PNG favicons; the panel draws each screen's
        // tile from its menu row (includes/fn/panel_favicon.php).
        'assets/icons',
        // The word list that hid lines of the Site keeper's step "Permission";
        // the plan's question says what the report is (site_keeper_plan_ask.php).
        'includes/workspace/site_keeper_left_out.php',
    );
}

/**
 * Is a place, relative to the software folder, on the Cleanup tool's list:
 * the listed name itself or a path inside a listed folder?
 *
 * @param string $place
 * @param string[]|null $list pg_clean_up_file_list() when null
 * @return bool
 */
function pg_clean_up_place_listed($place, $list = null)
{
    $place = (string) $place;

    if ($place === '') {
        return false;
    }

    foreach (($list === null) ? pg_clean_up_file_list() : $list as $entry) {
        $entry = rtrim((string) $entry, '/');

        if (($entry !== '') && (($place === $entry) || (strpos($place, $entry . '/') === 0))) {
            return true;
        }
    }

    return false;
}

/**
 * The names under data/temp that the Cleanup tool never lists:
 * the directory guard and the records nothing writes again as the same file.
 * hash_reference.json is this installation's own integrity baseline;
 * hash_reference_github.json is the release tree of this version the
 * integrity check fetched, which the Security Scan judges unknown and retired
 * PHP files by: without it the scan right after a clean-up could not close
 * the findings of the files the clean-up deleted (a copy stamped for another
 * version is ignored, and the check fetches it anew every 12 hours);
 * erp_packages holds the ZIPs the accountant's link reads; csp_reports.json,
 * js_errors.json, php_errors.log, shield_pending.log, waf_ban_notice.log and
 * ai_write_usage.json are logs, queues and today's AI counter; server_config
 * holds the copies of web.config / .htaccess the server rules repair keeps
 * before it rewrites them (pg_server_config_backup()).
 *
 * @return array
 */
function pg_clean_up_temp_keep()
{
    return array(
        '.', '..', '.htaccess', 'hash_reference.json', 'hash_reference_github.json',
        'erp_packages', 'csp_reports.json', 'js_errors.json', 'php_errors.log',
        'shield_pending.log', 'waf_ban_notice.log', 'ai_write_usage.json',
        'server_config',
    );
}

/**
 * Delete a file or a folder with everything in it for the Cleanup tool and
 * say whether it is gone. A file the web server may not remove (no right, held
 * open by another request) makes the answer false and keeps its folder, so the
 * tool does not count it as deleted.
 *
 * @param string $path
 * @return bool true when the path existed and no longer does
 */
function pg_clean_up_delete_path($path)
{
    if (is_link($path) || is_file($path)) {
        return @unlink($path);
    }

    if (!is_dir($path)) {
        return false;
    }

    $removed = true;
    // scandir() rather than a glob: a {,.}* pattern also matched '..'.
    foreach (array_diff((array) @scandir($path), array('.', '..')) as $item) {
        if (!pg_clean_up_delete_path($path . '/' . $item)) {
            $removed = false;
        }
    }

    return $removed && @rmdir($path);
}

/**
 * A Cleanup sentence with the folder and file counts in it: $string carries
 * {var:1} (folders), {var:2} (" and"), {var:3} (files) and their two plural
 * suffixes. Both counts 0 gives '', so the caller says that nothing was found
 * or deleted instead of printing the sentence with its counts left empty.
 *
 * @param string $string the English key
 * @param int    $folders
 * @param int    $files
 * @param array  $more  further values for {var:4} onwards
 * @return string
 */
function pg_clean_up_count_text($string, $folders, $files, $more = array())
{
    $folders = (int) $folders;
    $files = (int) $files;

    if (($folders === 0) && ($files === 0)) {
        return '';
    }

    $folder_text = ($folders !== 0) ? ' ' . $folders . ' ' . lang('folder') : '';
    $and_text = (($folders !== 0) && ($files !== 0)) ? ' ' . lang('and') : '';
    $file_text = ($files !== 0) ? ' ' . $files . ' ' . lang('file') : '';

    return lang(array(
        'string' => $string,
        'vars'   => array_merge(array($folder_text, $and_text, $file_text), array_values((array) $more)),
        'suffix' => array(($folders > 1) ? 's' : '', ($files > 1) ? 's' : ''),
    ));
}

// Create a function that is used in various areas where files are added,
// in order to reduce the file name length (if necessary) and replace special characters.
// Adds '-<suffix>' to a file name in front of its extension and keeps the
// result within $limit characters (the files.name column) by shortening the
// part before the suffix, never the suffix or the extension. $at_first_dot
// puts the suffix before the first dot ("site-tag.min.js", the ZIP import's
// tag), otherwise before the last one ("site.min-backup.js"). A name whose
// extension leaves no room is cut as a whole, the way prepare_file_name()
// cuts an odd extension.
function pg_file_name_add_suffix($name, $suffix, $at_first_dot = false, $limit = 100)
{
    $name = (string) $name;
    $suffix = '-' . (string) $suffix;
    $dot = $at_first_dot ? mb_strpos($name, '.') : mb_strrpos($name, '.');

    // No dot, or only a leading one: the whole name is the part before.
    if (($dot === false) || ($dot === 0)) {
        $stem = $name;
        $tail = '';
    } else {
        $stem = mb_substr($name, 0, $dot);
        $tail = mb_substr($name, $dot);
    }

    $room = $limit - mb_strlen($suffix) - mb_strlen($tail);

    if ($room < 1) {
        return mb_substr($stem . $suffix . $tail, 0, $limit);
    }

    return mb_substr($stem, 0, $room) . $suffix . $tail;
}

/**
 * The name a save of a file's record stores. A name posted unchanged
 * (trimmed) is kept as stored: a file named before today's rules (a space,
 * a plus sign, a comma) would otherwise be renamed on disk by a save of its
 * description alone, and every link to it would break. A changed name is
 * prepared as every other way of naming a file prepares it.
 */
function pg_file_save_name($posted, $stored)
{
    $stored = (string) $stored;

    if (trim((string) $posted) === $stored) {
        return $stored;
    }

    return prepare_file_name((string) $posted);
}

// $all_letters: pg_ascii_file_name()'s.
function prepare_file_name($file_name, $all_letters = true)
{
    $file_name = trim($file_name);
    // If file name is invalid, change file name.
    if ($file_name == '.htaccess') {
        $file_name = 'file';
    }
    // Done before the length check below so that the 100 character limit is
    // measured against the name that actually gets stored.
    $file_name = pg_ascii_file_name($file_name, $all_letters);
    // A name written entirely in another script leaves nothing in front of the
    // extension. ".png" is not a file called png — it is a hidden file with no
    // name, and every such upload would be asking for the same one.
    if (($file_name === '') or ($file_name === '.') or (mb_substr($file_name, 0, 1) === '.')) {
        $file_name = 'file' . $file_name;
    }
    // If the file name is longer than 100 characters, then reduce the length of the file name.
    // We have to do this because the database limits the file name to 100 characters,
    // and also we don't want huge file names because they break UI elements.
    if (mb_strlen($file_name) > 100) {
        $position_of_last_period = mb_strrpos($file_name, '.');
        $file_extension = '';
        // If there is a period in the file name, then continue to get file extension.
        if ($position_of_last_period !== false) {
            $file_extension = mb_substr($file_name, $position_of_last_period + 1);
        }
        // If the file name has an extension and it is a normal size,
        // then reduce the length of the part of the file name before the extension.
        if (($file_extension != '') && (mb_strlen($file_extension) < 6)) {
            $file_name_without_extension = mb_substr($file_name, 0, $position_of_last_period);
            // Calculate a new length for the part of the file name before the extension
            // based on the total 100 character limit, period, and extension size.
            $new_length_of_file_name_without_extension = 100 - 1 - mb_strlen($file_extension);
            // Reduce the size of the part of the file name before the extension.
            $new_file_name_without_extension = mb_substr($file_name_without_extension, 0, $new_length_of_file_name_without_extension);
            // Prepare the new file name.
            $file_name = $new_file_name_without_extension . '.' . $file_extension;
            // Otherwise the file name does not have an extension or it has a weird one,
            // so just reduce the length of the whole file name.
        } else {
            $file_name = mb_substr($file_name, 0, 100);
        }
    }
    // Replace certain special characters with an underscore in order to avoid a bug
    // where someone cannot access a file with those characters.  mod_rewrite has a [B] flag
    // that should allow us to use these special characters but it was recently added in Apache 2.2.7
    // and was buggy until 2.2.12, so we have decided not to use it and just ban the characters for now.
    $file_name = str_replace(' ', '_', $file_name);
    $file_name = str_replace('&', '_', $file_name);
    $file_name = str_replace('+', '_', $file_name);
    $file_name = str_replace('#', '_', $file_name);
    // A run of dots becomes one: the theme, CSS and design file screens refuse
    // to open a name with ".." in it, so such a record could be neither fixed
    // nor deleted there. Asked after the length limit, which can cut the
    // part before the extension right after a dot.
    $file_name = preg_replace('/\.{2,}/', '.', $file_name);
    // Windows drops the dots at the end of a file name, so "photo.jpg." would
    // be written over photo.jpg while its record kept a name of its own. The
    // length limit above can leave one too. Never empty here: a name that
    // started with a dot was given "file" in front of it.
    $file_name = rtrim($file_name, '.');
    // A name the web server would run or read as its own settings is
    // defused here whichever door it came through; see
    // pg_upload_neutralize_name() for the rule and the shape it leaves.
    // Asked after the length limit and the trim: a cut can end the name, or
    // the part before its extension, on a refused extension
    // ("x.php123456" cut to "x.php"), which the door's own check, made on
    // the name as it was sent, never saw.
    $file_name = pg_upload_neutralize_name($file_name);
    // A basic user or a visitor may not add dkim.key (pg_file_name_reserved()).
    // Asked last, on the name as it is stored: the transliteration above turns
    // "dkım.key" into "dkim.key", and a case-insensitive disk keeps "DKIM.KEY"
    // as the same file. Without a session (a job, the external API) nobody
    // counts as staff.
    $role = (defined('USER_LOGGED_IN') && USER_LOGGED_IN && defined('USER_ROLE')) ? USER_ROLE : null;
    if (pg_file_name_reserved($file_name, $role)) {
        $file_name = 'file';
    }
    return $file_name;
}

/**
 * Whether a design file's stored name would leave the files folder when it is
 * joined to it: empty, "." or "..", a slash or backslash, or a NUL byte. A
 * name that merely holds two dots ("old..theme.css", stored before
 * prepare_file_name() collapsed them) stays inside and is opened, so it can be
 * renamed or deleted.
 *
 * @param mixed $name the stored name
 * @return bool
 */
function pg_design_file_name_unsafe($name)
{
    if (!is_string($name) || ($name === '') || ($name === '.') || ($name === '..')) {
        return true;
    }

    return strpbrk($name, "/\\\0") !== false;
}

/**
 * Whether a design file's text can be shown in a code editor and saved back.
 * h() turns text that is not UTF-8 (a file saved as Windows-1254) into an
 * empty string, so the editor opened empty and Save emptied the file. A file
 * missing from the disk is editable: Save writes it again.
 *
 * @param string $path the file's path on the disk
 * @return bool
 */
function pg_design_file_text_editable($path)
{
    if (!is_file((string) $path)) {
        return true;
    }

    $content = @file_get_contents((string) $path);

    return is_string($content) && mb_check_encoding($content, 'UTF-8');
}

/**
 * Whether a single-file box arrived without a file chosen. Read before
 * prepare_file_name(), which turns an empty name into "file".
 *
 * @param array|null $file the $_FILES entry
 * @return bool
 */
function pg_upload_file_missing($file)
{
    if (!is_array($file) || !isset($file['name']) || !is_string($file['name'])) {
        return true;
    }

    if (isset($file['error']) && is_scalar($file['error']) && ((int) $file['error'] === UPLOAD_ERR_NO_FILE)) {
        return true;
    }

    return trim($file['name']) === '';
}

/**
 * The bytes of a file posted base64, after a "data:...;base64," prefix or
 * without one. The text is cut at the first "base64," only: base64 itself
 * can hold the letters "base64", and a cut at the last of them kept only the
 * tail of the file. A space is read as "+", which a body posted without
 * encoding turns into one; line breaks are skipped. The decode is strict, so
 * text that is not base64 is refused rather than stored as broken bytes.
 *
 * @param mixed $data the posted text
 * @return string|false the bytes ('' for an empty body), false when the text
 *                      is not base64
 */
function pg_upload_base64_decode($data)
{
    if (!is_string($data)) {
        return false;
    }

    $parts = explode('base64,', $data, 2);

    return base64_decode(str_replace(' ', '+', end($parts)), true);
}

/**
 * The sentence that says a file was stored under another name than the one
 * typed or uploaded (letters an address cannot carry replaced), or '' when
 * the name was kept.
 *
 * @param string $typed  the name as typed or uploaded
 * @param string $stored the name stored
 * @return string HTML
 */
function pg_file_name_saved_as_notice($typed, $stored)
{
    if ((string) $typed === (string) $stored) {
        return '';
    }

    return lang(array('string' => 'Saved as {var:1}: a file name is its address, so letters an address cannot carry are replaced.', 'vars' => h((string) $stored)));
}

// The digest an editor form carries of the file it opened: the sha1 of its
// content, or 'none' when the file is not on the disk or cannot be read.
function pg_file_opened_digest($path)
{
    $path = (string) $path;

    if (($path === '') || !is_file($path) || !is_readable($path)) {
        return 'none';
    }

    $sha1 = @sha1_file($path);

    return is_string($sha1) ? $sha1 : 'none';
}

// Whether the file on the disk changed after the form that posted
// $opened_digest was opened (another tab, another designer, the theme
// designer), so a save would write an older copy over a newer one. A value
// that is no digest (a form opened before the field existed) is no check.
function pg_file_changed_since_opened($path, $opened_digest)
{
    if (!is_string($opened_digest) || !preg_match('/^(?:[0-9a-f]{40}|none)$/', $opened_digest)) {
        return false;
    }

    clearstatcache(true, (string) $path);

    return pg_file_opened_digest($path) !== $opened_digest;
}

// Writes $content to $path as a whole and returns true, or returns false
// with the stored file left as it was. The content goes to a temporary file
// in the same folder first; only when every byte is written and the file is
// closed does it take the stored file's place, so a full disk or a folder
// PHP may not write never leaves a cut-off or empty file behind. A file
// another account owns cannot always be replaced in place, so when the
// rename over it fails it is deleted and the rename tried again (the editors
// deleted the old file before writing for the same reason).
function pg_file_write_whole($path, $content)
{
    $path = (string) $path;
    $content = (string) $content;
    $folder = dirname($path);

    if (($path === '') || !is_dir($folder) || is_dir($path)) {
        return false;
    }

    $temporary = $folder . '/.' . basename($path) . '.' . bin2hex(random_bytes(6)) . '.tmp';
    $handle = @fopen($temporary, 'xb');

    if ($handle === false) {
        return false;
    }

    $length = strlen($content);
    $written = 0;

    while ($written < $length) {
        $bytes = @fwrite($handle, substr($content, $written));

        if (($bytes === false) || ($bytes === 0)) {
            break;
        }

        $written += $bytes;
    }

    $closed = @fclose($handle);
    clearstatcache(true, $temporary);

    if (($written === $length) && $closed && (@filesize($temporary) === $length)) {
        if (@rename($temporary, $path)) {
            return true;
        }

        if (is_file($path) && @unlink($path) && @rename($temporary, $path)) {
            return true;
        }
    }

    @unlink($temporary);

    return false;
}

// Create a function that is used in order to determine if a page type
// requires that "from=control_panel" be added to links to the page so that
// errors about missing information are not outputted when an editor is simply
// trying to edit the page (e.g. avoids missing reference code error for form item view)
function check_if_page_type_requires_from_control_panel($page_type)
{
    switch ($page_type) {
        case 'view order':
        case 'custom form confirmation':
        case 'custom form':
        case 'calendar event view':
        case 'catalog detail':
        case 'shipping address and arrival':
        case 'shipping method':
        case 'logout':
            return true;
            break;
        default:
            return false;
            break;
    }
}
// Used in order to determine if a certain page type supports a system/custom layout selection.
function check_if_page_type_supports_layout($page_type)
{
    switch ($page_type) {
        case 'billing information':
        case 'catalog':
        case 'catalog detail':
        case 'change password':
        case 'set password':
        case 'custom form':
        case 'email preferences':
        case 'express order':
        case 'forgot password':
        case 'form item view':
        case 'form list view':
        case 'login':
        case 'membership entrance':
        case 'my account':
        case 'my account profile':
        case 'view order':
        case 'order form':
        case 'order preview':
        case 'order receipt':
        case 'photo gallery':
        case 'registration entrance':
        case 'search results':
        case 'shipping address and arrival':
        case 'shipping method':
        case 'shopping cart':
        case 'update address book':
            return true;
            break;
        default:
            return false;
            break;
    }
}


/**
 * Get the first public root folder ID.
 *
 * This function queries the `folders` table and returns the `folder_id`
 * of the first record that matches:
 *   - folder_parent = 0
 *   - folder_level = 0
 *   - folder_access_control_type = 'public'
 *
 * If no matching record is found, the function returns 0.
 *
 * @return int The folder_id if found, otherwise 0
 */
function getPublicRootFolderId()
{
    // Run the query to fetch one matching folder
    $folder_id = db("
        SELECT folder_id
        FROM folder
        WHERE folder_parent = 0
          AND folder_level = 0
          AND folder_access_control_type = 'public'
        LIMIT 1
    ");
    // Check if a result exists
    if ($folder_id) {
        return (int) $folder_id;
    }

    // Return 0 if no record found
    return 0;
}

/**
 * The folders whose files every visitor opens: public by their own type or
 * by the first type set up their parent chain, and not in the Recycle Bin.
 * The same answer get_access_control_type() gives per folder; a folder that
 * inherits keeps '' in its own column, so a test on that column alone leaves
 * it out, and a public folder moved into the bin keeps 'public' there. Pure.
 *
 * @param array $rows   folder_id => folder_parent, folder_access_control_type
 * @param int   $bin_id the Recycle Bin folder, 0 for none
 * @return int[]
 */
function pg_folder_public_ids($rows, $bin_id)
{
    $ids = array();

    foreach ((array) $rows as $folder_id => $row) {
        if (pg_folder_access_resolve($rows, $folder_id, (int) $bin_id) === 'public') {
            $ids[] = (int) $folder_id;
        }
    }

    return $ids;
}

/**
 * The SQL condition on `files` for a file every visitor opens, from the
 * folders pg_folder_public_ids() names: in one of them, and not a form or
 * comment upload (attachment = 1), which get_file.php opens only to people
 * who may see its record. Pure.
 *
 * @param array $folder_ids
 * @return string
 */
function pg_files_public_sql_for($folder_ids)
{
    $ids = array();

    foreach ((array) $folder_ids as $id) {
        $ids[] = (int) $id;
    }

    return ($ids ? "(files.folder IN (" . implode(', ', $ids) . "))" : "(1 = 0)") . " AND (files.attachment = '0')";
}

/**
 * pg_files_public_sql_for() over this site's folder tree, read once per
 * request (pg_folder_access_tree()), without the folders of deleted notes
 * and conversations and without the files chat messages
 * carry: they lie in the public top folder by default, and get_file.php opens
 * them only to the conversation's sides.
 *
 * @return string
 */
function pg_files_public_sql()
{
    $tree = pg_folder_access_tree();
    $public = pg_folder_public_ids($tree['rows'], $tree['bin']);

    $public = array_diff($public, pg_folders_left_ids($public));

    return pg_files_public_sql_for($public) . pg_files_not_chat_sql('files.id')
        . (pg_schema_has('file_translation', 'picture_file_id') ? pg_files_open_source_sql($public) : '');
}

/**
 * The condition, starting with " AND ", that holds a picture's copy in a
 * language of the site to its source: public only while that is, by
 * pg_files_public_sql_for()'s rule. Pure.
 *
 * @param array $folder_ids
 * @return string
 */
function pg_files_open_source_sql($folder_ids)
{
    return ' AND (files.id NOT IN (SELECT ft.picture_file_id FROM file_translation ft
        LEFT JOIN files AS source ON source.id = ft.file_id
        WHERE source.id IS NULL OR NOT (' . str_replace('files.', 'source.', pg_files_public_sql_for($folder_ids)) . ')))';
}

/**
 * The condition, starting with " AND ", that leaves out the files a chat
 * message carries; '' before the chat's attachment column exists, where the
 * query would fail.
 *
 * @param string $column files.id as the query names it
 * @return string
 */
function pg_files_not_chat_sql($column)
{
    if (!pg_schema_has('chat_messages', 'attachment_file_id')) {
        return '';
    }

    return " AND (" . $column . " NOT IN (SELECT m.attachment_file_id FROM chat_messages m
        WHERE m.attachment_file_id > 0))";
}

/* ---------------------------------------------------------------------------
 * Image processing
 *
 * One engine, pg_process_image_file() in includes/image_engine.php. Everything
 * that recompresses or resizes an image goes through it: the optimize button,
 * the bulk optimize on the file list, the dashboard file manager widget, the
 * silent pass a product photo makes on its way in, and the responsive
 * derivatives get_file.php makes on request. pg_ini_bytes(), which the upload
 * limits below read, is in the same file because the engine's memory guard
 * needs it on the get_file.php path too.
 *
 * Two separate jobs, and the difference is the whole point of the pair of
 * buttons on the file screens:
 *
 *   optimize  strips metadata and recompresses at the same pixel size. The
 *             picture keeps its dimensions, so nothing that already points at
 *             it changes shape. This is what the software has always done and
 *             its output is unchanged.
 *
 *   resize    scales the longest edge down to a ceiling first, aspect ratio
 *             kept, and then compresses. This is the only thing that helps
 *             with an 8 MB camera photo: compression alone takes such a file
 *             from 8 MB to about 6, because the pixels are the weight.
 *
 * Resizing is never implied. A caller that does not ask for it gets the first
 * job, which is why the optimize button on the file screens cannot silently
 * change the size of a design asset somebody placed at exact dimensions.
 * ------------------------------------------------------------------------- */

/**
 * What this server will actually accept in one upload.
 *
 * Three separate ceilings, and an upload has to clear all of them:
 *
 *   post_max_size       the whole request. Exceeding it is the worst of the
 *                       three, because PHP throws the body away before any
 *                       script runs — see pg_post_body_discarded().
 *   upload_max_filesize one file. A file over it arrives with an error code
 *                       and an empty temporary name.
 *   max_file_uploads    how many files one request may carry. Files past the
 *                       limit are dropped without an error code at all.
 *
 * request_max subtracts an allowance for the multipart envelope — the
 * boundaries, the field names, the token — because a request built to exactly
 * post_max_size is a request that is over it.
 *
 * @return array post_max, file_max, max_files, request_max (0 = no limit)
 */
/**
 * How much memory one large upload request is allowed to claim.
 *
 * The file manager sends a file base64 encoded inside a json body, and that body is read whole
 * and then parsed, so two copies of it are alive at the peak.  On a 128 MB memory_limit that
 * puts the biggest workable file at about 35 MB - not because the server could not carry more,
 * but because the default allowance is sized for ordinary page requests, not for one carrying a
 * file.  api.php lifts the limit for exactly those requests, up to the ceiling below, and this
 * function is what both the lift and the advertised limit agree on.
 *
 * The server setting is a floor and is never lowered.  Set UPLOAD_MEMORY_CEILING in
 * data/config.php (for example '1G') to allow larger uploads still.
 *
 * @return int bytes, or 0 when memory_limit is unlimited
 */
function pg_upload_memory_ceiling()
{
    $configured = pg_ini_bytes(@ini_get('memory_limit'));

    // Unlimited stays unlimited.
    if ($configured === 0) {
        return 0;
    }

    $ceiling = defined('UPLOAD_MEMORY_CEILING') ? pg_ini_bytes(UPLOAD_MEMORY_CEILING) : (512 * 1024 * 1024);

    if ($ceiling === 0) {
        return 0;
    }

    return max($ceiling, $configured);
}


function pg_upload_limits()
{
    static $cached = null;

    if ($cached !== null) {
        return $cached;
    }

    $post_max  = pg_ini_bytes(@ini_get('post_max_size'));
    $file_max  = pg_ini_bytes(@ini_get('upload_max_filesize'));
    $max_files = (int) @ini_get('max_file_uploads');

    // A file cannot be bigger than the request that carries it, whatever the
    // two settings say individually.
    if (($post_max > 0) && (($file_max === 0) || ($file_max > $post_max))) {
        $file_max = $post_max;
    }

    $request_max = ($post_max > 0) ? max(0, $post_max - (64 * 1024)) : 0;

    // The file manager sends the file base64 encoded inside a json request, not as a form.  Most
    // servers still hand that body to the script even when it is over post_max_size, because that
    // setting governs the form parser, and a json body is read straight from php://input.  So the
    // limit that really applies here is memory.  On a server that does throw the body away, api.php
    // answers with the size it can take and the screen lowers its own limit to match, so nobody is
    // left guessing.
    //
    // Two copies of the body are alive at the peak: php://input is read whole, and json_decode
    // builds its own copy of the payload while it parses the text it was handed.  The file itself
    // is no longer among them - it is decoded to disk in chunks - which is what the flat quarter of
    // the memory limit used to be paying for.  Base64 costs about 1.37 bytes per byte of file, so
    // two copies come to 2.74; 2.9 leaves room for the json envelope around the payload.
    // Not ini_get('memory_limit'): what matters is the room an upload request will have once
    // api.php has lifted the limit for it, and this listing request has had no reason to lift
    // anything.  Reporting the un-lifted figure would cap the screen at a size the upload path
    // is not actually held to.
    $memory_max = pg_upload_memory_ceiling();

    $json_max = 0;

    if ($memory_max > 0) {

        // What this request has already spent.  Loading the software is nearly all of it and an
        // upload request starts from the same place, so it is a fair measure of what the file will
        // not get - and it adapts to a server we have never seen instead of assuming one.
        $memory_used = memory_get_peak_usage(true);

        // Inside an upload the peak above is not only the software: api.php has already read the
        // body and json_decode has already copied the payload out of it, so two copies of the
        // file are counted in there.  Take them back out.  Left in, the allowance falls as the
        // file grows and the upload is refused for being the size that was measured.
        if (isset($GLOBALS['pg_request_body_bytes'])) {

            $memory_used = max(0, $memory_used - (2 * (int) $GLOBALS['pg_request_body_bytes']));

        }

        // Headroom for what the upload does around the payload: the folder checks, the insert, the
        // response, and whatever the allocator rounds up on the way.
        $memory_reserve = max(8 * 1024 * 1024, (int) floor($memory_max * 0.1));

        $memory_free = $memory_max - $memory_used - $memory_reserve;

        $json_max = ($memory_free > 0) ? (int) floor($memory_free / 2.9) : 0;
    }

    // what a strict server would accept in one request, base64 included
    $json_post_max = ($request_max > 0) ? (int) floor($request_max * 0.74) : 0;

    $cached = array(
        'post_max'    => $post_max,
        'file_max'    => $file_max,
        'json_max'      => $json_max,
        'json_post_max' => $json_post_max,
        'memory_max'    => $memory_max,
        'max_files'   => max(0, $max_files),
        'request_max' => $request_max);

    return $cached;
}


/**
 * Whether PHP threw this request's body away before the script started.
 *
 * When a POST is larger than post_max_size, PHP discards the whole body at
 * request startup: $_POST and $_FILES arrive empty, the only trace is a
 * warning in the error log, and the script has no way to tell this apart from
 * a fresh visit — so an upload screen renders its form again, with a 200
 * status, and the browser reports success. That is how "it says it uploaded
 * and nothing happened" happens.
 *
 * Content-Length is what gives it away: the browser sent a body, and none of
 * it is here.
 *
 * @return bool
 */
function pg_post_body_discarded()
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return false;
    }

    if (!empty($_POST) || !empty($_FILES)) {
        return false;
    }

    return ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0);
}

/**
 * What to tell the person about a body PHP threw away for being over
 * post_max_size, naming the most one request may carry.
 *
 * @param int $post_max bytes, post_max_size (0: not known)
 * @param int $file_max bytes, the largest single file, named as well when it
 *                      is lower (0: not known)
 * @return string
 */
function pg_upload_body_discarded_message($post_max, $file_max = 0)
{
    $sentence = lang('The request was too large for this server and arrived empty.');

    if ((int) $post_max <= 0) {
        return $sentence;
    }

    if (((int) $file_max > 0) && ((int) $file_max < (int) $post_max)) {
        return $sentence . ' ' . lang(array(
            'string' => 'One file can be at most {var:1}, and everything sent together at most {var:2}.',
            'vars'   => array(convert_bytes_to_string((int) $file_max, 1), convert_bytes_to_string((int) $post_max, 1))));
    }

    return $sentence . ' ' . lang(array(
        'string' => 'The file can be at most {var:1}.',
        'vars'   => array(convert_bytes_to_string((int) $post_max, 1))));
}

/**
 * Ends a form-POST screen whose body PHP threw away (pg_post_body_discarded())
 * with a 413 page that names the limit, instead of drawing the form again as
 * if nothing had been sent. Called right after init.php; never from an
 * endpoint whose body is JSON.
 */
function pg_upload_refuse_discarded_body()
{
    if (!pg_post_body_discarded()) {
        return;
    }

    $limits = pg_upload_limits();

    output_error(h(pg_upload_body_discarded_message($limits['post_max'], $limits['file_max'])) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 413);
}

/**
 * What to tell the person about a file PHP did not take in whole, naming the
 * file and, for an oversize one, the limit.
 *
 * @param string $name     the file's name as it was sent
 * @param int    $error    PHP's upload error code
 * @param int    $file_max bytes, the largest single file the server takes
 * @return string '' for UPLOAD_ERR_OK
 */
function pg_upload_error_message($name, $error, $file_max)
{
    $error = (int) $error;

    if ($error === UPLOAD_ERR_OK) {
        return '';
    }

    if (in_array($error, array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), true)) {
        return lang(array(
            'string' => '{var:1} is larger than {var:2}, the biggest single file this server accepts.',
            'vars'   => array($name, convert_bytes_to_string($file_max, 1))));
    }

    if ($error === UPLOAD_ERR_PARTIAL) {
        return lang(array(
            'string' => '{var:1} only arrived in part, so it was not saved. Please try again.',
            'vars'   => array($name)));
    }

    return lang(array(
        'string' => 'The server could not accept {var:1}. Please try again.',
        'vars'   => array($name)));
}

/**
 * The refusal for one $_FILES entry of a single-file box, read before the
 * file is opened: an oversize file arrives with an empty tmp_name, which
 * fopen() and copy() turn into an error page (PHP 8 throws on an empty path)
 * or a misleading "empty" or "not a valid zip" answer.
 *
 * @param array|null $file     the $_FILES entry
 * @param int        $file_max bytes, the largest single file the server takes
 * @return string '' when the file arrived or none was chosen (the screen's
 *                own "choose a file" answer covers that)
 */
function pg_upload_file_refusal($file, $file_max)
{
    if (!is_array($file) || !isset($file['error']) || is_array($file['error'])) {
        return '';
    }

    $error = (int) $file['error'];

    if ($error === UPLOAD_ERR_NO_FILE) {
        return '';
    }

    return pg_upload_error_message(pg_basename((string) ($file['name'] ?? '')), $error, $file_max);
}

/**
 * The sentence under a single-file box: the largest file it takes, the
 * screen's own limit when that is lower than the server's.
 *
 * @param int      $app_max  bytes, the screen's own limit (0: none)
 * @param int|null $file_max bytes, the server's limit (null: pg_upload_limits())
 * @return string '' when neither limits the file
 */
function pg_upload_limit_sentence($app_max = 0, $file_max = null)
{
    if ($file_max === null) {
        $limits = pg_upload_limits();
        $file_max = $limits['file_max'];
    }

    $max = (int) $file_max;
    $app_max = (int) $app_max;

    if (($app_max > 0) && (($max <= 0) || ($app_max < $max))) {
        $max = $app_max;
    }

    if ($max <= 0) {
        return '';
    }

    // A whole unit is written whole ('1 MB', as the screens' own refusals
    // say it), never '1,024.0 KB'.
    $units = array('B', 'KB', 'MB', 'GB');
    $unit = 0;

    while (($unit < 3) && ($max >= pow(1024, $unit + 1))) {
        $unit++;
    }

    $size = (($max % pow(1024, $unit)) === 0)
        ? pg_format_number(intdiv($max, pow(1024, $unit)), 0) . ' ' . $units[$unit]
        : convert_bytes_to_string($max, 'auto');

    return lang(array(
        'string' => 'The file can be at most {var:1}.',
        'vars'   => array($size)));
}

/**
 * pg_upload_limit_sentence() as the hint line under a file box.
 *
 * @param int $app_max bytes, the screen's own limit (0: none)
 * @return string HTML, '' when there is no limit to state
 */
function pg_upload_limit_hint($app_max = 0)
{
    $sentence = pg_upload_limit_sentence($app_max);

    return ($sentence === '') ? '' : '<div class="form-text">' . h($sentence) . '</div>';
}

/**
 * The rules a library upload (the panel's upload_files) is
 * held to: 'product' (compressed, scaled down to the shop's product
 * ceiling, checked against its minimum) only when the caller asked for it and the shop's product pipeline
 * (image_product_optimize) is on; '' otherwise, and the file is stored as
 * sent (but for the site's upload cap). The product and variant set screens
 * ask; the Pictures card does not while its "Compress and scale down"
 * switch is off.
 *
 * @param mixed $posted   the posted image_profile field
 * @param array $settings pg_image_settings()
 * @return string 'product' or ''
 */
function pg_upload_image_profile($posted, $settings)
{
    if (!is_string($posted) || ($posted !== 'product')) {
        return '';
    }

    return empty($settings['product_optimize']) ? '' : 'product';
}


/**
 * A folder of this name directly under the top folder, outside the Recycle
 * Bin: the one found, or, for a person, a public one made when there is none.
 *
 * @param string $name
 * @param int    $make_for the person a missing folder is made for, 0 only to
 *                         look
 * @return int 0 when there is none
 */
function pg_top_folder_named($name, $make_for = 0)
{
    $top = db_item("SELECT folder_id, folder_level FROM folder WHERE folder_parent = '0' ORDER BY folder_id LIMIT 1");

    if (!is_array($top) || ((int) ($top['folder_id'] ?? 0) <= 0)) {
        return 0;
    }

    $bin_ids = array_map('intval', pg_recycle_bin_folder_ids());

    foreach ((array) db_values("SELECT folder_id FROM folder WHERE folder_parent = '" . (int) $top['folder_id'] . "' AND folder_name = '" . e($name) . "' ORDER BY folder_id") as $found) {
        if (!in_array((int) $found, $bin_ids, true)) {
            return (int) $found;
        }
    }

    if ((int) $make_for <= 0) {
        return 0;
    }

    db("INSERT INTO folder (folder_name, folder_parent, folder_level, folder_order, folder_access_control_type, folder_archived, folder_timestamp, folder_user)
        VALUES ('" . e($name) . "', '" . (int) $top['folder_id'] . "', '" . ((int) $top['folder_level'] + 1) . "', '0', 'public', '0', UNIX_TIMESTAMP(), '" . (int) $make_for . "')");
    $id = (int) mysqli_insert_id(db::$con);

    if ($id > 0) {
        log_activity(lang(array('string' => 'folder ({var:1}) was created', 'vars' => array($name))), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');
    }

    return $id;
}

/**
 * Whether a library upload may land in this folder: a positive folder id
 * that exists and is neither the Recycle Bin nor inside it. The rule the
 * File Manager's own upload keeps (pg_explorer_handle_upload()). A file
 * stored with folder 0 or a deleted folder sits in no folder the File
 * Manager lists, and one stored into the bin has no restore record; a
 * Manager's check_edit_access() says yes to all three.
 *
 * @param mixed $folder  the posted folder
 * @param bool  $exists  whether a folder row has this id
 * @param array $bin_ids pg_recycle_bin_folder_ids(): the bin and what is in it
 * @return bool
 */
function pg_upload_folder_takes_files($folder, $exists, $bin_ids)
{
    if (is_int($folder)) {
        $folder_id = $folder;
    } elseif (is_string($folder) && ctype_digit($folder)) {
        $folder_id = (int) $folder;
    } else {
        return false;
    }

    return ($folder_id > 0) && $exists && !in_array($folder_id, array_map('intval', (array) $bin_ids), true);
}

/**
 * pg_upload_folder_takes_files() for a posted folder, read from the folder
 * table.
 *
 * @param mixed $folder
 * @return bool
 */
function pg_upload_folder_open($folder)
{
    $folder_id = (is_int($folder) || (is_string($folder) && ctype_digit($folder))) ? (int) $folder : 0;
    $exists = ($folder_id > 0) && ((int) db_value("SELECT COUNT(*) FROM folder WHERE folder_id = '" . $folder_id . "'") > 0);

    return pg_upload_folder_takes_files($folder, $exists, pg_recycle_bin_folder_ids());
}

/**
 * Writes the files row of a file just put on the disk. When the row cannot be
 * written the file is removed: it would take up room, and its name, with no
 * record that owns it.
 *
 * db_q() and not db(), which would end the request before the removal.
 *
 * @param string $path   the new file
 * @param string $name   its name
 * @param string $type   its extension
 * @param array  $values the other columns, column => value; the timestamp is
 *                       set here
 * @return int the new row's id, 0 when it was not written
 */
function pg_file_record_new($path, $name, $type, array $values)
{
    $saved = db_q(
        'INSERT INTO files (name, type, ' . implode(', ', array_keys($values)) . ', timestamp)
        VALUES (?, ?, ' . str_repeat('?, ', count($values)) . 'UNIX_TIMESTAMP())',
        array_merge(array($name, $type), array_values($values)));

    if ($saved) {
        return (int) mysqli_insert_id(db::$con);
    }

    if (isset(db::$con) && db::$con) {
        error_log('Pinegrap: query failed: ' . mysqli_error(db::$con));
    }

    @unlink($path);

    return 0;
}

/**
 * What the person reads when pg_file_record_new() took the file back.
 *
 * @param string $name the file's name
 * @return string
 */
function pg_file_not_recorded_message($name)
{
    return lang(array(
        'string' => '{var:1} was not saved: the database could not store its record. Please try again.',
        'vars'   => array($name)));
}

/**
 * Stores one file that arrived for the file library: the rules every
 * library upload goes through (the panel's upload_files action), whether the
 * browser sent it or the server downloaded it from the person's cloud
 * storage (includes/fn/cloud_file_picker.php).
 *
 * In order: a name the web server would run is refused, a file over the
 * biggest single upload this server accepts is refused, the name is
 * prepared and made unique, the bytes are copied in, a product photo is
 * processed (image_profile 'product'), and only then is the row written and
 * announced. Nothing is recorded for a file that is not on the disk.
 *
 * The caller has checked the token and the person's right to the folder,
 * and logs a refusal.
 *
 * @param string $source_path the file as it arrived (PHP's temporary upload, a download)
 * @param string $file_name   the name it was given, before prepare_file_name()
 * @param int    $file_size   its size in bytes
 * @param array  $options     folder, description, design (null when the
 *                            person may not set it), image_profile,
 *                            image_settings (pg_image_settings()), file_max
 *                            (0: no limit)
 * @return array ok, message (when refused), file (when stored: id, name,
 *               type, size, original_size, width, height, resized,
 *               too_small, folder, optimized, shrunk and shrunk_to
 *               (pg_image_upload_cap_answer()))
 */
function pg_file_store_upload($source_path, $file_name, $file_size, $options)
{
    $file_size = (int) $file_size;
    $file_max = isset($options['file_max']) ? (int) $options['file_max'] : 0;

    // The caller writes a refusal to the Site Log, so these rules run
    // without a database too (tests/cloud_file_picker_test.php).
    $refuse = function ($message) {
        return array('ok' => false, 'message' => $message);
    };

    // A name the web server would run or read as its own settings is
    // refused, not renamed: the operator should know it did not arrive.
    if (pg_upload_name_blocked($file_name)) {
        return $refuse(pg_upload_blocked_message($file_name));
    }

    // PHP enforces this itself for a browser upload; a downloaded file is
    // held to the same ceiling here.
    if (($file_max > 0) && ($file_size > $file_max)) {
        return $refuse(lang(array(
            'string' => '{var:1} is larger than {var:2}, the biggest single file this server accepts.',
            'vars'   => array($file_name, convert_bytes_to_string($file_max, 1)))));
    }

    $file_name = prepare_file_name($file_name);

    $file_name = get_unique_name(array(
        'name' => $file_name,
        'type' => 'file'));

    $array_file_extension = explode('.', $file_name);
    $file_extension = $array_file_extension[count($array_file_extension) - 1];

    $file_path = FILE_DIRECTORY_PATH . '/' . $file_name;

    $not_stored = lang(array(
        'string' => 'The server could not accept {var:1}. Please try again.',
        'vars'   => array($file_name)));

    // No row for a file that was not written whole, and nothing left under
    // the name on a full disk.
    if (!pg_photo_copy_new($source_path, $file_path)) {
        return $refuse($not_stored);
    }

    // A photo's location data may have been taken out of the copy.
    $original_size = $file_size;
    clearstatcache(true, $file_path);
    $file_size = (int) filesize($file_path);
    $image_profile = isset($options['image_profile']) ? (string) $options['image_profile'] : '';
    $image_settings = isset($options['image_settings']) ? $options['image_settings'] : array();

    // Product photos are compressed on the way in, and scaled down when they
    // are over the ceiling. Nothing is refused and nothing is enlarged: an
    // image below the minimum is stored as it is and reported back so the
    // screen can say so.
    $image_report = null;
    $cap_report = null;
    $image_values = array();

    if ($image_profile === 'product') {

        // A 24 megapixel photo takes a couple of seconds to resample, and the
        // picker sends a whole selection in one request. The default 30
        // seconds is a page that dies half way through the third file.
        pg_time_limit(120);

        $image_report = pg_process_image_file($file_path, array(
            'max_dimension' => $image_settings['product_max_dimension'],
            'min_dimension' => $image_settings['product_min_dimension'],
            'quality'       => $image_settings['resize_quality']));

        if ($image_report['status'] === 'success') {

            @clearstatcache(true, $file_path);
            $file_size = filesize($file_path);

            // Flagged optimized so the Files screen does not offer to do it
            // again: the badge there would promise a saving that has already
            // been taken, and pressing it would recompress an image that is
            // already at its target quality.
            $image_values = array(
                'optimized'            => 1,
                'image_width'          => (int) $image_report['width'],
                'image_height'         => (int) $image_report['height'],
                'optimization_percent' => 0);

            if ($image_report['changed']) {
                log_activity(pg_staff_lang(function () use ($file_name, $image_report) {
                    return lang(array(
                        'string' => 'image ({var:1}) was optimized on upload ({var:2} -> {var:3})',
                        'vars'   => array(
                            $file_name,
                            convert_bytes_to_string($image_report['bytes_before'], 'auto'),
                            convert_bytes_to_string($image_report['bytes_after'], 'auto'))));
                }));
            }
        }

    } elseif (!empty($image_settings['upload_max_dimension'])) {

        // Every other picture is shrunk only when its longest edge is above
        // the site's upload cap, in its own format; one at or under it is
        // stored byte for byte. Not flagged optimized: only its size was
        // taken down, not its quality profile.
        $cap_report = pg_image_upload_cap_apply($file_path, $image_settings['upload_max_dimension'], $image_settings['resize_quality']);

        if ($cap_report && ($cap_report['status'] === 'success') && $cap_report['resized']) {

            $file_size = filesize($file_path);

            $image_values = array(
                'image_width'  => (int) $cap_report['width'],
                'image_height' => (int) $cap_report['height']);

            log_activity(pg_log_lang(array(
                'string' => 'image ({var:1}) was shrunk on upload to {var:2} x {var:3} px',
                'vars'   => array($file_name, (int) $cap_report['width'], (int) $cap_report['height']))));
        }
    }

    $values = array(
        'folder'      => (string) ($options['folder'] ?? ''),
        'description' => (string) ($options['description'] ?? ''),
        'size'        => (int) $file_size) + $image_values;

    // Only a designer or administrator sets the design property.
    if (isset($options['design']) && ($options['design'] !== null)) {
        $values['design'] = (string) $options['design'];
    }

    $values['user'] = defined('USER_ID') ? (int) USER_ID : 0;

    $new_file_id = pg_file_record_new($file_path, $file_name, $file_extension, $values);

    if (!$new_file_id) {
        return $refuse($not_stored);
    }

    pg_audit_record('create', 'files', $new_file_id);

    // The agency summary's customer page stores files with no one signed in
    // (includes/fn/launch_summary.php).
    log_activity(pg_log_lang(array('string' => 'file ({var:1}) was created', 'vars' => $file_name)), (string) ($_SESSION['sessionusername'] ?? ''));

    // A file uploaded from the panel is as new to an integration as one
    // posted to the API, so it is announced the same way.
    pg_announce('file.created', array('id' => $new_file_id, 'name' => $file_name));

    return array('ok' => true, 'file' => array(
        'id'            => $new_file_id,
        'name'          => $file_name,
        'type'          => $file_extension,
        'size'          => $file_size,
        // What arrived, so the caller can add up the saving.
        'original_size' => $original_size,
        // Zero when the file was not measured, which is every upload that
        // did not ask for a profile. The caller reads too_small rather than
        // comparing these itself, so the minimum lives in one place.
        'width'         => $image_report ? (int) $image_report['width'] : 0,
        'height'        => $image_report ? (int) $image_report['height'] : 0,
        'resized'       => (bool) ($image_report && $image_report['resized']),
        'too_small'     => (bool) ($image_report && $image_report['too_small']),
        // The rest of a picture tile's facts (the product screens' menu).
        'folder'        => (int) ($options['folder'] ?? 0),
        'optimized'     => (bool) ($image_report && ($image_report['status'] === 'success')))
        + pg_image_upload_cap_answer($cap_report, $image_settings['upload_max_dimension'] ?? 0));
}

/**
 * Stores every file of a multipart upload's file[] field through
 * pg_file_store_upload(), one by one: a file that fails does not stop the
 * rest. Each refusal is written to the Site Log. Used by the panel's
 * upload_files action (includes/panel/content.php).
 *
 * @param array $files   $_FILES['file'] (name, tmp_name, size, error lists)
 * @param array $options pg_file_store_upload()'s options
 * @return array 'files' (each stored file), 'failed' (name, message)
 */
function pg_file_store_upload_batch($files, $options)
{
    $uploaded = array();
    $failed = array();
    $file_max = isset($options['file_max']) ? (int) $options['file_max'] : 0;

    $names = (is_array($files) && isset($files['name']) && is_array($files['name'])) ? $files['name'] : array();

    foreach ($names as $index => $file_name) {

        $file_name = (string) $file_name;

        $error = isset($files['error'][$index]) ? (int) $files['error'][$index] : UPLOAD_ERR_NO_FILE;

        if ($error !== UPLOAD_ERR_OK) {

            // An empty slot of the form (an unused row of the fallback file
            // input) is not a failure and says nothing.
            if ($error !== UPLOAD_ERR_NO_FILE) {
                $message = pg_upload_error_message($file_name, $error, $file_max);

                log_activity($message);

                $failed[] = array('name' => $file_name, 'message' => $message);
            }

            continue;
        }

        $stored = pg_file_store_upload(
            (string) $files['tmp_name'][$index],
            $file_name,
            (int) $files['size'][$index],
            $options);

        if ($stored['ok']) {
            $uploaded[] = $stored['file'];
        } else {
            log_activity($stored['message']);

            $failed[] = array('name' => $file_name, 'message' => $stored['message']);
        }
    }

    return array('files' => $uploaded, 'failed' => $failed);
}

/**
 * The JSON answer to a screen that uploads in the background and shows each
 * file at once: the stored names (prepare_file_name() and get_unique_name()
 * may have changed the one sent), the files that did not make it, and the
 * product minimum for the caller's own warning. 'success' says the request
 * was handled; a batch where one photo was too big and four were fine is
 * not a failed request.
 *
 * @param array  $uploaded       stored files (pg_file_store_upload()'s file)
 * @param array  $failed         name, message
 * @param string $image_profile  pg_upload_image_profile()
 * @param array  $image_settings pg_image_settings()
 * @return array
 */
function pg_file_upload_answer($uploaded, $failed, $image_profile, $image_settings)
{
    return array(
        'status'            => 'success',
        'files'             => array_values((array) $uploaded),
        'failed'            => array_values((array) $failed),
        'minimum_dimension' => ($image_profile === 'product') ? (int) ($image_settings['product_min_dimension'] ?? 0) : 0);
}

/**
 * An address that reads one entry of a zip archive no further than $limit
 * bytes, for XMLReader::open() and fopen() wherever
 * 'zip://' . $archive . '#' . $entry would go.
 *
 * Give the entry's own size (pg_zip_entry_size()): an honest entry is read
 * whole, one that inflates past what the archive declares for it fails at
 * the first byte too many (includes/zip_stream_cap.php), and
 * pg_zip_entry_overran() says so once the read is done. Without the limit a
 * stream reads such an entry to its end before libzip compares the sizes.
 *
 * @param string $archive the zip on disk
 * @param string $entry   the entry's name inside it
 * @param int    $limit   bytes the read may pass
 * @return string
 */
function pg_zip_entry_uri($archive, $entry, $limit)
{
    static $registered = false;

    if (!$registered) {
        require_once(PG_FUNCTIONS_DIR . '/includes/zip_stream_cap.php');
        $registered = in_array('pg_zip_cap.*', stream_get_filters(), true) || stream_filter_register('pg_zip_cap.*', 'pg_zip_stream_cap');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/zip_stream_cap.php');
    pg_zip_stream_cap::$overran = false;

    return 'php://filter/read=pg_zip_cap.' . max(0, (int) $limit) . '/resource=zip://' . $archive . '#' . $entry;
}

/**
 * Did the stream behind the last pg_zip_entry_uri() go past its limit?
 * Asked once its read is over; the next address clears the answer.
 *
 * @return bool
 */
function pg_zip_entry_overran()
{
    return class_exists('pg_zip_stream_cap', false) && pg_zip_stream_cap::$overran;
}

/**
 * How large an entry of a zip archive says it unpacks, in bytes, or -1 when
 * the archive cannot be opened or holds no such entry.
 *
 * @param string $archive
 * @param string $entry
 * @return int
 */
function pg_zip_entry_size($archive, $entry)
{
    if (!class_exists('ZipArchive')) {
        return -1;
    }

    $zip = new ZipArchive();

    if ($zip->open((string) $archive) !== true) {
        return -1;
    }

    $stat = $zip->statName((string) $entry);
    $zip->close();

    return ($stat === false) ? -1 : (int) $stat['size'];
}

/**
 * One entry of an open zip archive, whole, as a string. Null when the archive
 * has no such entry, when the entry declares more than $limit bytes, or when
 * it does not unpack to exactly the size and checksum it declares.
 *
 * The declared size is what the archive's directory says, and what the
 * ceilings in front of a read add up (pg_office_open(),
 * pg_zip_import_open()). getFromIndex() is asked for one byte more than
 * that: an honest entry returns its size, one that inflates further returns
 * the extra byte and is refused, so an entry that declares a kilobyte and
 * inflates to gigabytes costs a kilobyte and one byte. An entry that holds
 * less than it declares comes back short and is refused as well, and so is
 * one that declares nothing over data that inflates to something, or over a
 * stream that cannot be inflated. A size past PHP_INT_MAX (negative on a
 * 32-bit build) is too large. The checksum is compared here, so a damaged
 * entry is refused the same way on every PHP version (getFromIndex()
 * compares it itself only in recent releases).
 *
 * @param ZipArchive $zip
 * @param string|int $entry the entry's name, or its index
 * @param int|float  $limit the most the entry may declare, in bytes
 * @param string     $error '' when the entry came back; 'missing', 'large'
 *                          or 'damaged' when null did
 * @return string|null
 */
function pg_zip_entry_contents($zip, $entry, $limit, &$error)
{
    $error = '';

    // statName('') throws a ValueError on PHP 8; no name is no entry.
    if (!is_int($entry) && ((string) $entry === '')) {
        $error = 'missing';

        return null;
    }

    $stat = is_int($entry) ? $zip->statIndex($entry) : $zip->statName((string) $entry);

    if (($stat === false) || !isset($stat['size'], $stat['index'], $stat['crc'])) {
        $error = 'missing';

        return null;
    }

    if (((int) $stat['size'] < 0) || ((float) $stat['size'] > (float) $limit)) {
        $error = 'large';

        return null;
    }

    $size = (int) $stat['size'];
    $data = '';

    // An entry that declares nothing is asked for one byte through its
    // stream, as getFromIndex() answers it with '' without reading it up to
    // PHP 8.3 and in older 8.4 and 8.5 releases. An empty file gives none,
    // whatever its compressed stream looks like (zlib writes 2 bytes, Go's
    // archive/zip 5, a sync-flushing writer 7, bzip2 14), and an entry that
    // hides data behind a size of nothing gives some.
    if (($size === 0) && isset($stat['comp_size']) && ((int) $stat['comp_size'] !== 0)) {

        $stream = method_exists($zip, 'getStreamIndex')
            ? $zip->getStreamIndex((int) $stat['index'])
            : $zip->getStream((string) $stat['name']);

        if (!is_resource($stream)) {
            $error = 'damaged';

            return null;
        }

        // A stream that cannot be inflated, or that ends on another checksum
        // than the one declared, warns. fread() returns false for it from
        // PHP 7.4 on but '' before, as it does at the end of an empty file,
        // so the warning is what tells the two apart.
        $failed = false;

        set_error_handler(function () use (&$failed) {
            $failed = true;

            return true;
        });

        $byte = fread($stream, 1);
        restore_error_handler();
        fclose($stream);

        if ($failed || ($byte !== '')) {
            $error = 'damaged';

            return null;
        }

    } elseif ($size > 0) {

        // Recent releases (PHP 8.4.26, 8.5.12) read past the entry's last
        // byte so that libzip compares its checksum, and warn and return
        // false when it does not match; older ones return the data. The
        // checksum is compared below on every version, without the warning.
        $data = @$zip->getFromIndex((int) $stat['index'], $size + 1);

        if (!is_string($data) || (strlen($data) !== $size)) {
            $error = 'damaged';

            return null;
        }
    }

    if (hash('crc32b', $data) !== sprintf('%08x', $stat['crc'] & 0xFFFFFFFF)) {
        $error = 'damaged';

        return null;
    }

    return $data;
}

/**
 * A zip that is taken apart entry by entry, each entry read whole into
 * memory and written out (Import ZIP File, the designer's HTML / ZIP
 * import): the most entries it may hold, the most one entry may unpack to,
 * and the most all of them may unpack to together, in bytes. The entry and
 * byte totals are the file manager's extraction ceilings.
 */
define('PG_ZIP_IMPORT_MAX_ENTRIES', 10000);
define('PG_ZIP_IMPORT_MAX_ENTRY', 64 * 1024 * 1024);
define('PG_ZIP_IMPORT_MAX_BYTES', 2147483648);

/**
 * Opens a zip that is to be imported entry by entry, and measures it from
 * its directory before a byte of it is inflated: more than
 * PG_ZIP_IMPORT_MAX_ENTRIES entries, more than PG_ZIP_IMPORT_MAX_BYTES
 * declared, or more than the disk has room for, and it is refused whole.
 * A single entry past PG_ZIP_IMPORT_MAX_ENTRY is left to the caller, which
 * may not need it; pg_zip_entry_contents() refuses to read it.
 *
 * @param string $path
 * @param string $error a sentence for the operator when null comes back
 * @return ZipArchive|null
 */
function pg_zip_import_open($path, &$error)
{
    $error = '';

    if (!class_exists('ZipArchive')) {
        $error = lang('Zip support is not available on this server, so the archive cannot be extracted.');

        return null;
    }

    $zip = new ZipArchive();

    // 22 bytes is the shortest zip (its end record alone); an empty file
    // would otherwise open as an empty archive. An archive with no entries
    // is refused the same way.
    if (!is_file((string) $path) || (filesize((string) $path) < 22) || (@$zip->open((string) $path) !== true)) {
        $error = lang('The zip file cannot be extracted, because it is not a valid zip file.');

        return null;
    }

    if ($zip->numFiles < 1) {
        $zip->close();
        $error = lang('The zip file cannot be extracted, because it is not a valid zip file.');

        return null;
    }

    if ($zip->numFiles > PG_ZIP_IMPORT_MAX_ENTRIES) {
        $zip->close();
        $error = lang('Sorry, that archive is too large to extract here.');

        return null;
    }

    $total = 0.0;

    for ($index = 0; $index < $zip->numFiles; $index++) {

        $stat = $zip->statIndex($index);

        // A size that cannot be read cannot be measured: refused, like a
        // damaged directory in the file manager.
        if (($stat === false) || !isset($stat['size'])) {
            $zip->close();
            $error = lang('The archive could not be opened. It might be damaged.');

            return null;
        }

        // Negative on a 32-bit build: past PHP_INT_MAX, so past the ceiling.
        $total += ((int) $stat['size'] < 0) ? (float) PG_ZIP_IMPORT_MAX_BYTES + 1 : (float) $stat['size'];
    }

    if ($total > PG_ZIP_IMPORT_MAX_BYTES) {
        $zip->close();
        $error = lang('Sorry, that archive is too large to extract here.');

        return null;
    }

    if (!pg_explorer_disk_has_room($total)) {
        $zip->close();
        $error = lang('There is not enough free disk space to extract the archive.');

        return null;
    }

    return $zip;
}

/**
 * An entry's name as a path: "." segments and doubled slashes dropped, ".."
 * resolved and never above the top, no leading slash. A directory keeps its
 * trailing slash. ("./css//a.css" and "x/../css/a.css" are "css/a.css".)
 *
 * @param string $name
 * @return string
 */
function pg_zip_entry_path($name)
{
    $name = (string) $name;
    $out = array();

    foreach (explode('/', $name) as $segment) {

        if (($segment === '') || ($segment === '.')) {
            continue;
        }

        if ($segment === '..') {
            array_pop($out);
            continue;
        }

        $out[] = $segment;
    }

    $path = implode('/', $out);

    return (($path !== '') && (substr($name, -1) === '/')) ? $path . '/' : $path;
}

/**
 * Whether the disk the data folder sits on has room for $bytes plus a
 * margin. Hosts that switch disk_free_space() off answer "unknown", which is
 * not a refusal.
 *
 * @param int|float $bytes
 * @return bool
 */
function pg_explorer_disk_has_room($bytes)
{
    if (!function_exists('disk_free_space')) {
        return true;
    }

    $free = @disk_free_space(PG_FUNCTIONS_DIR . '/data');

    return ($free === false) || ((float) $free >= ((float) $bytes + 67108864));
}

/**
 * Whether any of these `files` rows is a document the ERP module keeps.
 *
 * Issued invoices, delivery notes, accepted e-documents and e-mailed
 * reconciliation letters are kept as ordinary `files` rows with no folder and
 * files.erp_doc_type naming the document (includes/erp/archive.php). They are
 * read-only everywhere a file is changed by id: an issued document keeps its
 * number and its PDF, and a request that names one by id - typed by hand or
 * left over from another screen - must not rename, move, replace or delete
 * it. Installs from before the column existed have no such rows.
 *
 * @param array $file_ids
 * @return bool
 */
function pg_files_include_erp_document($file_ids)
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column') && waf_table_has_column('files', 'erp_doc_type');
    }

    if (!$ready) {
        return false;
    }

    $ids = array();

    foreach ((array) $file_ids as $file_id) {
        $file_id = (int) $file_id;

        if ($file_id > 0) {
            $ids[$file_id] = $file_id;
        }
    }

    if (count($ids) == 0) {
        return false;
    }

    return ((int) db_value("SELECT COUNT(*) FROM files WHERE id IN (" . implode(',', $ids) . ") AND erp_doc_type <> ''") > 0);
}

/**
 * The image types a public picture picker of Site Settings offers (Default
 * Share Image, Organization Logo, App Icon); the Site Icon takes PNG and SVG.
 *
 * @return array
 */
function pg_public_image_file_types()
{
    return array('jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp');
}

/**
 * The folders whose files a visitor without a session may open: public
 * along their parent chain (get_access_control_type()) and not in the
 * Recycle Bin, which reads as private.
 *
 * @return int[]
 */
function pg_public_folder_ids()
{
    if (!function_exists('pg_folder_access_tree')) {
        return array();
    }

    $tree = pg_folder_access_tree();

    return pg_public_folder_ids_of($tree['rows'], $tree['bin']);
}

/**
 * pg_public_folder_ids() over given rows. Pure.
 *
 * @param array $rows   folder_id => folder_parent, folder_access_control_type
 * @param int   $bin_id the Recycle Bin folder, 0 when none
 * @return int[]
 */
function pg_public_folder_ids_of($rows, $bin_id)
{
    $ids = array();

    foreach (array_keys((array) $rows) as $folder_id) {
        if (pg_folder_access_resolve($rows, $folder_id, $bin_id) === 'public') {
            $ids[] = (int) $folder_id;
        }
    }

    return $ids;
}

/**
 * The `files` condition of a picker whose choice is shown to everyone (site
 * icon, app icon, share image, logo): no attachment, no ERP document, and a
 * file in a folder every visitor may open. An ERP document (an invoice, a
 * quote signature, an expense receipt) is served to the ERP right only; a
 * file in a private folder or in the Recycle Bin (its pgbin_ names) sends a
 * visitor without a session to the sign-in page. The site icon is redrawn
 * and served without a session, so naming such a file would publish it.
 *
 * @param bool|null  $erp_ready Whether files.erp_doc_type exists; asked when null
 * @param int[]|null $folders   The public folders; read when null
 * @return string
 */
function pg_public_image_files_where($erp_ready = null, $folders = null)
{
    if ($erp_ready === null) {
        $erp_ready = function_exists('waf_table_has_column') && waf_table_has_column('files', 'erp_doc_type');
    }

    if ($folders === null) {
        $folders = pg_public_folder_ids();
    }

    $folders = array_values(array_unique(array_map('intval', (array) $folders)));

    return '(attachment = 0)' . ($erp_ready ? " AND (erp_doc_type = '')" : '')
        . ' AND (folder IN (' . (empty($folders) ? '-1' : implode(', ', $folders)) . '))';
}

/**
 * Whether a save may write $input into a public picture setting.
 *
 * Empty is always allowed. A files row is allowed when it is no attachment,
 * no ERP document, in a folder every visitor may open and one of $types. A
 * name no files row carries is allowed only when it is the stored value (an
 * old hand-typed address the picker keeps as its own option), so saving the
 * screen never clears it; a stored file that is now private or in the
 * Recycle Bin is refused all the same. A stored public file of a type the
 * picker no longer lists is kept for the same reason.
 *
 * @param string     $input   The posted name
 * @param string     $stored  The value saved before
 * @param array      $types   The files.type values the picker lists
 * @param array|null $row     The files row named $input: type, attachment,
 *                            erp_doc_type, public (its folder is public)
 * @return bool
 */
function pg_public_image_choice_verdict($input, $stored, $types, $row)
{
    $input = (string) $input;

    if ($input === '') {
        return true;
    }

    if (!is_array($row)) {
        return ($input === (string) $stored);
    }

    if (((int) ($row['attachment'] ?? 0) !== 0) || ((string) ($row['erp_doc_type'] ?? '') !== '') || empty($row['public'])) {
        return false;
    }

    return in_array(strtolower((string) ($row['type'] ?? '')), (array) $types, true) || ($input === (string) $stored);
}

/**
 * The files row a public picture setting names, with `public` set from its
 * folder; null when no row carries the name or the query fails.
 *
 * @param string $name
 * @return array|null
 */
function pg_public_image_row($name)
{
    $erp_ready = function_exists('waf_table_has_column') && waf_table_has_column('files', 'erp_doc_type');

    $row = db_item("SELECT type, attachment, folder" . ($erp_ready ? ', erp_doc_type' : '') . " FROM files WHERE name = '" . e((string) $name) . "' LIMIT 1");

    if (!is_array($row) || !$row) {
        return null;
    }

    $row['public'] = in_array((int) $row['folder'], pg_public_folder_ids(), true);

    return $row;
}

/**
 * pg_public_image_choice_verdict() with the files row read by name. A failed
 * query reads as no row, so only the stored value gets through.
 *
 * @param string $input
 * @param string $stored
 * @param array  $types
 * @return bool
 */
function pg_public_image_choice_ok($input, $stored, $types)
{
    $input = trim((string) $input);

    if ($input === '') {
        return true;
    }

    return pg_public_image_choice_verdict($input, trim((string) $stored), $types, pg_public_image_row($input));
}

// The width of the name columns the File and Catalog Manager and the folder
// screens write: folder.folder_name, page.page_name, products.name,
// product_groups.name and product_groups.short_description are varchar(100).
function pg_name_max_length()
{
    return 100;
}

/**
 * The width of the column get_unique_name() writes a name of this type to,
 * or 0 when the copy's name is not cut. Pure.
 *
 * @param string $type
 * @return int
 */
function pg_unique_name_limit($type)
{
    return in_array($type, array('page', 'folder', 'product', 'product_group', 'common_region', 'designer_region', 'style'), true) ? pg_name_max_length() : 0;
}

/**
 * The next name in the [n] series: the number in a bracket at the end of the
 * name goes up by one, a name without one gets [1]. With a limit, the part
 * before the bracket is cut so that the whole name fits in that many
 * characters. Pure.
 *
 * @param string $name
 * @param int    $limit 0 for no limit
 * @return string
 */
function pg_bracket_suffix_name($name, $limit = 0)
{
    $name = (string) $name;

    if (preg_match('/^(.*?)\[(\d+)\]$/su', $name, $matches) == 1) {
        $base = $matches[1];
        $suffix = '[' . ($matches[2] + 1) . ']';
    } else {
        $base = $name;
        $suffix = '[1]';
    }

    $limit = (int) $limit;

    if (($limit > 0) && (mb_strlen($base . $suffix, 'UTF-8') > $limit)) {
        $base = mb_substr($base, 0, max(0, $limit - mb_strlen($suffix, 'UTF-8')), 'UTF-8');
    }

    return $base . $suffix;
}

/**
 * The next name in the -n series (menus, whose names take no brackets): the
 * number after the last dash goes up by one, a name without one gets -1.
 * With a limit, the part before the dash is cut so that the whole name fits
 * in that many characters. Pure.
 *
 * @param string $name
 * @param int    $limit 0 for no limit
 * @return string
 */
function pg_dash_suffix_name($name, $limit = 0)
{
    $name = (string) $name;

    if (preg_match('/^(.*?)-(\d+)$/su', $name, $matches) == 1) {
        $base = $matches[1];
        $suffix = '-' . ($matches[2] + 1);
    } else {
        $base = $name;
        $suffix = '-1';
    }

    $limit = (int) $limit;

    if (($limit > 0) && (mb_strlen($base . $suffix, 'UTF-8') > $limit)) {
        $base = mb_substr($base, 0, max(0, $limit - mb_strlen($suffix, 'UTF-8')), 'UTF-8');
    }

    return $base . $suffix;
}

/**
 * A name cut to fit its column before get_unique_name() checks it: the check
 * looks for the whole name, so a longer one never matched the row the column
 * had already cut and two items got the same name. With $keep_extension a
 * short extension (up to five characters after the dot) stays and the part
 * before it is cut. Pure.
 *
 * @param string $name
 * @param bool   $keep_extension
 * @param int    $limit
 * @return string
 */
function pg_import_name_fit($name, $keep_extension = false, $limit = 100)
{
    $name = (string) $name;
    $limit = max(1, (int) $limit);

    if (mb_strlen($name, 'UTF-8') <= $limit) {
        return $name;
    }

    $extension = '';

    if ($keep_extension) {
        $dot = mb_strrpos($name, '.', 0, 'UTF-8');

        if (($dot !== false) && ($dot > 0) && ((mb_strlen($name, 'UTF-8') - $dot) <= 6)) {
            $extension = mb_substr($name, $dot, null, 'UTF-8');
            $name = mb_substr($name, 0, $dot, 'UTF-8');
        }
    }

    $cut = mb_substr($name, 0, max(1, $limit - mb_strlen($extension, 'UTF-8')), 'UTF-8');

    // A cut that ends on a separator leaves "name-.css" or "name-".
    $trimmed = rtrim($cut, " -_.");

    return (($trimmed !== '') ? $trimmed : $cut) . $extension;
}

// The longest tag Import My Site takes: the tag is added to every page,
// style, file and folder name, which are 100 characters wide.
function pg_site_import_tag_max_length()
{
    return 40;
}

/**
 * The folder name Import My Site gives one import: the address without its
 * scheme, the time of the scan and the tag, cut to the folder column. Built
 * once at the scan and kept with it, so the name the scan shows is the one
 * the import creates. Pure.
 *
 * @param string $url
 * @param string $time_text
 * @param string $tag
 * @return string
 */
function pg_site_import_folder_name($url, $time_text, $tag)
{
    $name = str_replace(array('https://', 'http://'), '', (string) $url) . ' ' . (string) $time_text;

    $tag = (string) $tag;

    if ($tag !== '') {
        // The tag is what tells two imports of one site apart, so the
        // address gives way first.
        $tail = ' ' . (string) $time_text . '-' . $tag;
        $head = str_replace(array('https://', 'http://'), '', (string) $url);
        $room = pg_name_max_length() - mb_strlen($tail, 'UTF-8');

        if ($room >= 10) {
            return pg_import_name_fit($head, false, $room) . $tail;
        }

        $name .= '-' . $tag;
    }

    return pg_import_name_fit($name, false, pg_name_max_length());
}

/**
 * The scans Import My Site keeps in the session, with one more added under
 * its id: each tab's scan is its own, so an Import takes only the scan its
 * form came from. The oldest beyond $keep are dropped. Pure.
 *
 * @param mixed  $scans  What the session holds (array of id => scan)
 * @param string $id
 * @param array  $scan
 * @param int    $keep
 * @return array
 */
function pg_site_import_scans_add($scans, $id, $scan, $keep = 5)
{
    $scans = is_array($scans) ? $scans : array();

    unset($scans[$id]);
    $scans[$id] = $scan;

    $keep = max(1, (int) $keep);

    while (count($scans) > $keep) {
        reset($scans);
        unset($scans[key($scans)]);
    }

    return $scans;
}

// True when a name is longer than its column. The session is not strict, so
// a longer value would be cut without an error; the limit is in characters,
// as a utf8mb4 varchar's is.
function pg_name_too_long($name, $limit = null)
{
    if ($limit === null) {
        $limit = pg_name_max_length();
    }

    return mb_strlen((string) $name, 'UTF-8') > (int) $limit;
}

// The query that asks whether a child folder of $parent_id other than
// $except_id already has $name: it answers a folder id, or no row. The name
// is compared by the database under folder_name's collation
// (utf8mb4_unicode_ci), so case, accents and the Turkish dotted capital do not
// tell two names apart ("İzmir" is "izmir", "Café" is "Cafe"), and trailing
// spaces are ignored. File Manager Rename and Move and the Site API's folder
// create and update all ask this one query, so they refuse the same names;
// a comparison in PHP (mb_strtolower) disagreed with the collation. $except_id
// keeps a renamed folder's own row out, so it may change only its own case.
// A binned sibling is parked under a "pgbin_<id>_" name nobody types, so it
// never matches. The caller runs it with its own reader (db_value() in the
// panel, api_value() in the Site API), which keeps each one's failure answer.
function pg_folder_name_in_use_sql($parent_id, $name, $except_id = 0)
{
    return
        "SELECT folder_id FROM folder
        WHERE
            (folder_parent = '" . e((int) $parent_id) . "')
            AND (folder_name = '" . e(trim((string) $name)) . "')
            AND (folder_id != '" . e((int) $except_id) . "')
        LIMIT 1";
}

// True when a child folder of $parent_id other than $except_id already has
// $name, compared as pg_folder_name_in_use_sql() says. Two folders of one name
// side by side cannot be told apart in the tree or a folder picker. A failed
// query ends the request through the db helpers' error answer.
function pg_folder_name_in_use($parent_id, $name, $except_id = 0)
{
    return db_value(pg_folder_name_in_use_sql($parent_id, $name, $except_id)) !== null;
}

// "600 × 600 px", the way the File Manager writes an image's size; '' when
// either side is unknown or not a positive number.
function pg_image_dimensions_label($width, $height)
{
    if (!is_numeric($width) || !is_numeric($height) || ($width <= 0) || ($height <= 0)) {
        return '';
    }

    return round($width) . ' × ' . round($height) . ' px';
}

/**
 * A file name's extension, lower-cased, read from the name: files.type is
 * four characters wide, so it holds "woff" for a .woff2. A name with no dot,
 * or one that ends in a dot, has no extension. Pure.
 *
 * @param string $name
 * @return string
 */
function pg_file_name_extension($name)
{
    $name = (string) $name;
    $dot = mb_strrpos($name, '.');

    if ($dot === false) {
        return '';
    }

    return mb_strtolower(mb_substr($name, $dot + 1));
}

/**
 * The `files` condition that leaves out files in the Recycle Bin and in the
 * folders under it: a design file sent there is no longer one of the site's
 * design files until the bin's own restore brings it back.
 *
 * @param int[]|null $bin_folder_ids the bin and its sub-folders; read when null
 * @return string " AND (...)" or ""
 */
function pg_design_files_bin_where($bin_folder_ids = null)
{
    if ($bin_folder_ids === null) {
        $bin_folder_ids = function_exists('pg_recycle_bin_folder_ids') ? pg_recycle_bin_folder_ids() : array();
    }

    $ids = array_values(array_unique(array_map('intval', (array) $bin_folder_ids)));

    if (count($ids) == 0) {
        return '';
    }

    return ' AND (files.folder NOT IN (' . implode(', ', $ids) . '))';
}

// The name a panel user is shown by beside a change: the first and last name
// of the user's contact (user.user_contact), else the username, as the
// Workspace writes a person. $country is that contact's business_country,
// which says whether the family name stands first; '' takes the site's.
function pg_user_display_name($first_name, $last_name, $username, $country = '')
{
    $name = pg_person_name($first_name, $last_name, $country);

    return ($name !== '') ? $name : (string) $username;
}

/**
 * The Modify Selected dialog of the design files list (view_design_files.php).
 * Its fields belong to the page's form by their form attribute, so Save posts
 * them with the ticked files[] to edit_files.php; the form carries the token
 * and the action field. An empty pick list leaves its property alone; the
 * Design pick list is offered to a designer or administrator only.
 *
 * @param array  $user    validate_user()
 * @param string $form_id the id of the page's form that posts the change
 * @return string HTML
 */
function pg_design_files_modify_dialog($user, $form_id)
{
    $id = 'design_files_modify_dialog';
    $owner = ' form="' . h($form_id) . '"';

    // Printed in the two option labels, so what the operator is choosing
    // between is a pair of numbers rather than a pair of adjectives.
    $optimize_settings = pg_image_settings();
    $optimize_resize_trigger = $optimize_settings['file_resize_trigger'];
    $optimize_resize_target = $optimize_settings['file_max_dimension'];

    $output_design_field = '';

    if ((int) $user['role'] <= 1) {
        $output_design_field = '
                    <div class="col-12 sm:col-6">
                        <label class="form-label" for="' . $id . '_design">' . lang('Design') . '</label>
                        <select class="form-control" id="' . $id . '_design" name="edit_design"' . $owner . '><option value=""></option><option value="1">' . h(lang('Yes')) . '</option><option value="0">' . h(lang('No')) . '</option></select>
                    </div>';
    }

    return '<dialog id="' . $id . '" class="dialog" aria-labelledby="' . $id . '_title" data-pg-modify-form="' . h($form_id) . '">
            <div class="dialog-header">
                <h5 class="dialog-title" id="' . $id . '_title">' . lang('Modify Files') . '</h5>
                <button type="button" class="btn-close no-submit" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
            </div>
            <div class="dialog-body">
                <p class="small fg-secondary">' . lang('You may update the selected Files via the form below. You may leave an option unselected if you do not want to modify a property.') . '</p>
                <div class="row g-5">
                    <div class="col-12 sm:col-6">
                        <label class="form-label" for="' . $id . '_folder">' . lang('Folder') . '</label>
                        <select class="form-control" id="' . $id . '_folder" name="move_to_folder"' . $owner . '><option value=""></option>' . select_folder() . '</select>
                    </div>' . $output_design_field . '
                    <div class="col-12">
                        <div class="form-field">
                            <div class="switch"><input type="checkbox" id="' . $id . '_optimize" value="1" /></div>
                            <label for="' . $id . '_optimize">' . lang('Optimize Images') . '</label>
                        </div>
                        <div class="mt-3">
                            <select class="form-control" id="' . $id . '_optimize_mode" aria-label="' . h(lang('Optimize Images')) . '">
                                <option value="optimize">' . lang('Compress only, keep the original size') . '</option>
                                <option value="resize">' . lang(array('string' => 'Compress, and shrink any image whose longest edge is over {var:1} pixels', 'vars' => array($optimize_resize_trigger))) . '</option>
                            </select>
                            <div class="form-text">' . lang(array('string' => 'Shrinking scales the longest edge down to {var:1} pixels, keeping the proportions. Smaller images are left alone.', 'vars' => array($optimize_resize_target))) . '</div>
                        </div>
                        <input type="hidden" name="optimize"' . $owner . ' />
                    </div>
                </div>
            </div>
            <div class="dialog-footer">
                <button type="button" class="no-submit btn btn-solid theme-secondary" data-bs-dismiss="dialog">' . lang('Cancel') . '</button>
                <button type="button" class="no-submit btn btn-solid theme-primary" data-pg-modify-save><i class="bi bi-check-lg me-3" aria-hidden="true"></i>' . lang('Modify Files') . '</button>
            </div>
        </dialog>
        <script>
            // Modify Selected: the dialog opens empty, so nothing left from an
            // earlier opening is posted; Save submits the page form only once
            // the dialog has closed. Optimizing can take a while, so a status
            // notice tells the operator to stay on the page first.
            (function () {
                var dialog = document.getElementById("' . $id . '");
                var form = dialog ? document.getElementById(dialog.getAttribute("data-pg-modify-form")) : null;

                if (!dialog || !form) {
                    return;
                }

                var save = dialog.querySelector("[data-pg-modify-save]");
                var optimize = document.getElementById("' . $id . '_optimize");

                document.addEventListener("click", function (event) {
                    if (!event.target.closest("[data-pg-modify-open]")) {
                        return;
                    }
                    dialog.querySelectorAll("select").forEach(function (select) {
                        select.selectedIndex = 0;
                    });
                    optimize.checked = false;
                    save.disabled = false;
                    pgUI.dialog.show(dialog);
                });

                save.addEventListener("click", function () {
                    /* The mode travels in the optimize field; edit_files.php
                       treats any truthy value other than resize as plain
                       optimizing. */
                    form.elements.optimize.value = optimize.checked ? document.getElementById("' . $id . '_optimize_mode").value : "";
                    form.elements.action.value = "edit";
                    save.disabled = true;

                    pgUI.dialog.hide(dialog).then(function () {
                        if (!optimize.checked) {
                            form.submit();
                            return;
                        }

                        window.scrollTo(0, 0);

                        // The status region goes in empty and is filled a moment
                        // later, so screen readers hear the notice. The bar is
                        // indeterminate: it is named but claims no value.
                        var notice = $(\'<div class="alert theme-secondary software_notice" role="status"></div>\');

                        $("#content").prepend(notice);

                        setTimeout(function () {
                            notice.html(\'\
                                <h4 class="alert-heading">' . lang('Optimizing images') . '...</h4>\
                                <p>' . lang('Please stay on this page until this process is complete.') . '</p>\
                                <div class="progress">\
                                  <div class="progress-bar progress-bar-striped progress-bar-animated bg-secondary" role="progressbar" aria-label="' . h(lang('Optimizing images')) . '" style="width: 100%"></div>\
                                </div>\');
                        }, 50);

                        // A short delay before the post, so the notice is drawn.
                        setTimeout(function () {
                            form.submit();
                        }, 500);
                    });
                });
            }());
        </script>';
}

/**
 * The config columns that name one file of the Files screen as a site-wide
 * picture (Site Settings): the Default Share Image, the Organization Logo
 * and the Application Icon. The Site Icon is the settings text 'site_icon'.
 *
 * @return array
 */
function pg_file_rename_setting_columns()
{
    return array('og_default_image', 'organization_logo', 'app_icon');
}

/**
 * Which of those settings name $old and so take $new once the file is
 * renamed: name => new value. Pure.
 *
 * @param array  $values  setting name => stored value
 * @param string $old
 * @param string $new
 * @return array
 */
function pg_file_rename_setting_changes($values, $old, $new)
{
    $old = (string) $old;
    $new = (string) $new;
    $changes = array();

    if (($old === '') || ($new === '') || ($old === $new)) {
        return $changes;
    }

    foreach ((array) $values as $name => $value) {
        if ((string) $value === $old) {
            $changes[$name] = $new;
        }
    }

    return $changes;
}

/**
 * The statements that give a renamed file's new name to the products and
 * product groups showing it, as the cover or as a gallery photo, to the
 * swatch of an attribute's option and to a product's picture of one:
 * table => array(sql, params). The name is compared byte for byte, since
 * the tables' collation finds "kase.jpg" for "kaşe.jpg". Pure.
 *
 * @param string $old
 * @param string $new
 * @return array
 */
function pg_file_rename_catalog_statements($old, $new)
{
    $old = (string) $old;
    $new = (string) $new;
    $statements = array();

    if (($old === '') || ($new === '') || ($old === $new)) {
        return $statements;
    }

    $columns = array(
        'products' => 'image_name',
        'product_groups' => 'image_name',
        'products_images_xref' => 'file_name',
        'product_groups_images_xref' => 'file_name',
        'product_attribute_options' => 'image_name',
        'products_attributes_xref' => 'image_name',
    );

    foreach ($columns as $table => $column) {
        $statements[$table] = array("UPDATE " . $table . " SET " . $column . " = ? WHERE " . $column . " = BINARY ?", array($new, $old));
    }

    return $statements;
}

/**
 * Keep the site-wide pictures and the catalog's photos named by a file
 * renamed in the File Manager, the file window or Edit File: they store the
 * name, so before this a renamed logo left the site icon, share picture,
 * logo and panel icon, and a renamed photo its products, pointing at a name
 * no file carries.
 *
 * @param string $old  The stored name before the rename
 * @param string $new  The stored name after it
 * @return void
 */
function pg_file_rename_follow_settings($old, $new)
{
    $columns = array();

    foreach (pg_file_rename_setting_columns() as $column) {
        if (pg_schema_has('config', $column)) {
            $columns[] = $column;
        }
    }

    $values = array();

    if ($columns) {
        $row = db_item("SELECT " . implode(', ', $columns) . " FROM config LIMIT 1");
        $values = is_array($row) ? $row : array();
    }

    if (pg_schema_has('config_text')) {
        $values['site_icon'] = pg_config_text('site_icon');
    }

    foreach (pg_file_rename_setting_changes($values, $old, $new) as $name => $value) {
        if ($name === 'site_icon') {
            pg_config_text_save('site_icon', $value);
        } elseif (in_array($name, $columns, true)) {
            db_q("UPDATE config SET " . $name . " = ?", array($value));
        }
    }

    foreach (pg_file_rename_catalog_statements($old, $new) as $table => $statement) {
        // The two of the attributes had no picture before the upgrade.
        if (pg_schema_has($table) && ((strpos($table, 'attribute') === false) || pg_schema_has($table, 'image_name'))) {
            db_q($statement[0], $statement[1]);
        }
    }
}
