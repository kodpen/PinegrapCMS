<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The cloud file picker of the File Manager's Upload window
 * (view_folders.php, the panel's cloud_pick action): a file from the
 * person's Google Drive, OneDrive or Dropbox goes into the file library.
 *
 * The browser opens the provider's own picker (the Google Picker, the
 * OneDrive file picker v8, the Dropbox Chooser) and hands back only the
 * chosen file's id or link. The server downloads the bytes - Google and
 * OneDrive with the person's own connection (purpose file_picker,
 * includes/connect/purposes/file_picker.php), Dropbox from the Chooser's
 * direct link, which needs no token - into a temporary
 * file, never past the biggest single upload the server accepts, and passes
 * that file to pg_file_store_upload() (includes/fn/files.php), the function
 * every browser upload goes through. Every download goes through
 * api_http_request(), which refuses an address inside the network.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}


// ----------------------------------------------------------------------------
// Rules that need no connection (tests/cloud_file_picker_test.php)
// ----------------------------------------------------------------------------

/**
 * The providers the picker offers, in the order the screen shows them.
 * account: whether the person must have connected an account for it;
 * connect: the connected-accounts provider behind it.
 *
 * @return array key => label, account, connect
 */
function pg_cloud_picker_providers()
{
    return array(
        'google'   => array('label' => 'Google Drive', 'account' => true, 'connect' => 'google'),
        'onedrive' => array('label' => 'OneDrive', 'account' => true, 'connect' => 'microsoft'),
        'dropbox'  => array('label' => 'Dropbox', 'account' => false, 'connect' => 'dropbox'),
    );
}

/**
 * The connected-accounts provider of a picker ('onedrive' is 'microsoft').
 *
 * @param string $key
 * @return string '' for an unknown picker
 */
function pg_cloud_picker_connect_provider($key)
{
    $providers = pg_cloud_picker_providers();

    return isset($providers[$key]) ? $providers[$key]['connect'] : '';
}

/**
 * The Graph scope the OneDrive download reads with: the purpose's own,
 * read-only.
 *
 * @return array
 */
function pg_cloud_picker_graph_scopes()
{
    return array('https://graph.microsoft.com/Files.Read');
}

/**
 * The Google Cloud project number the Picker asks for as its app id: the
 * digits a web client ID starts with ("123456789012-abc.apps.googleusercontent.com").
 *
 * @param string $client_id
 * @return string '' when the client ID does not carry one
 */
function pg_cloud_picker_google_app_id($client_id)
{
    return (preg_match('/^([0-9]{5,20})-[a-z0-9]+\.apps\.googleusercontent\.com$/', trim((string) $client_id), $match) === 1)
        ? $match[1]
        : '';
}

/**
 * Where the chosen file is read from, from what the browser sent.
 *
 * Google: a Drive file id; its metadata (name, type, size) is read first,
 * then its bytes, both with the person's token. Dropbox: the Chooser's
 * direct link, only on Dropbox's own download host, read without a token;
 * its name and size come from the Chooser and the download is held to the
 * size limit whatever they say. OneDrive: the picked item's drive id and
 * item id; its metadata and then its content are asked from Graph with the
 * person's Graph token (never from the endpoint the picker names), and
 * Graph answers the content with a pre-authenticated download address.
 *
 * @param string $provider
 * @param array  $choice   id (Google), drive_id and item_id (OneDrive) or
 *                         link, name, bytes (Dropbox)
 * @return array ok, error, url, meta_url, content_url, token (bool),
 *               scopes, name, size
 */
function pg_cloud_picker_source($provider, $choice)
{
    $source = array('ok' => false, 'error' => '', 'url' => '', 'meta_url' => '', 'content_url' => '', 'token' => false, 'scopes' => array(), 'name' => '', 'size' => 0);

    $choice = is_array($choice) ? $choice : array();

    if ($provider === 'google') {
        $id = isset($choice['id']) ? (string) $choice['id'] : '';

        if (preg_match('/^[A-Za-z0-9_-]{10,200}$/', $id) !== 1) {
            $source['error'] = lang('The chosen file could not be found.');

            return $source;
        }

        $base = 'https://www.googleapis.com/drive/v3/files/' . $id;

        $source['ok'] = true;
        $source['token'] = true;
        $source['meta_url'] = $base . '?fields=name%2CmimeType%2Csize&supportsAllDrives=true';
        $source['url'] = $base . '?alt=media&supportsAllDrives=true';

        return $source;
    }

    if ($provider === 'onedrive') {
        $drive_id = (isset($choice['drive_id']) && is_string($choice['drive_id'])) ? $choice['drive_id'] : '';
        $item_id = (isset($choice['item_id']) && is_string($choice['item_id'])) ? $choice['item_id'] : '';

        // Personal ids carry a "!" (D4648F06C91D9D3D!54927), work drive ids
        // start with "b!"; no slash, dot or query can reach the path.
        if ((preg_match('/^[A-Za-z0-9!_-]{1,200}$/', $drive_id) !== 1) || (preg_match('/^[A-Za-z0-9!_-]{1,200}$/', $item_id) !== 1)) {
            $source['error'] = lang('The chosen file could not be found.');

            return $source;
        }

        $base = 'https://graph.microsoft.com/v1.0/drives/' . $drive_id . '/items/' . $item_id;

        $source['ok'] = true;
        $source['token'] = true;
        $source['scopes'] = pg_cloud_picker_graph_scopes();
        $source['meta_url'] = $base . '?$select=name,size,file';
        $source['content_url'] = $base . '/content';

        return $source;
    }

    if ($provider === 'dropbox') {
        $link = (isset($choice['link']) && is_scalar($choice['link'])) ? trim((string) $choice['link']) : '';
        $host = pg_cloud_picker_https_host($link);

        // Only Dropbox's download host: anything else would let the browser
        // name an address for the server to fetch.
        if (($host !== 'dl.dropboxusercontent.com') && !pg_cloud_picker_host_under($host, '.dl.dropboxusercontent.com')) {
            $source['error'] = lang('The chosen file could not be found.');

            return $source;
        }

        $source['ok'] = true;
        $source['url'] = $link;
        $source['name'] = pg_basename(isset($choice['name']) ? (string) $choice['name'] : '');
        $source['size'] = isset($choice['bytes']) ? max(0, (int) $choice['bytes']) : 0;

        return $source;
    }

    $source['error'] = lang('This kind of connection is not available.');

    return $source;
}

/**
 * The name a picked file is stored under: a Drive or OneDrive title need not
 * end in an extension, while the file library reads a file's type (how it
 * is served, whether it is an image) from its name. A name without one gets
 * the extension of the MIME type the provider reports; a name that has one,
 * or a type not listed here, is left as it is. Digits alone after the last
 * dot are no extension.
 *
 * @param string $name
 * @param string $mime
 * @return string
 */
function pg_cloud_picker_name_with_extension($name, $mime)
{
    $name = (string) $name;

    // An ending of digits alone ("Scan 12.03.2025", "Plan 1.2") is a date
    // or a version in the title, not an extension.
    if (($name === '') || ((preg_match('/\.[A-Za-z0-9]{1,10}$/', $name) === 1) && (preg_match('/\.[0-9]+$/', $name) !== 1))) {
        return $name;
    }

    $mime = strtolower(trim(explode(';', (string) $mime)[0]));

    $extensions = array(
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp',
        'image/svg+xml' => 'svg', 'image/heic' => 'heic', 'image/heif' => 'heif', 'image/avif' => 'avif',
        'image/bmp' => 'bmp', 'image/tiff' => 'tif',
        'application/pdf' => 'pdf', 'text/plain' => 'txt', 'text/csv' => 'csv', 'application/json' => 'json',
        'application/rtf' => 'rtf', 'application/zip' => 'zip',
        'application/msword' => 'doc', 'application/vnd.ms-excel' => 'xls', 'application/vnd.ms-powerpoint' => 'ppt',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        'video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm',
        'audio/mpeg' => 'mp3', 'audio/wav' => 'wav', 'audio/x-wav' => 'wav', 'audio/mp4' => 'm4a');

    return isset($extensions[$mime]) ? $name . '.' . $extensions[$mime] : $name;
}

/**
 * The name and size of a Drive file from its metadata, or the reason it
 * cannot be taken: a Google Docs, Sheets or Slides file has no bytes of its
 * own to download.
 *
 * @param array|null $data the decoded answer of the metadata request
 * @return array ok, error, name, size
 */
function pg_cloud_picker_google_meta($data)
{
    $data = is_array($data) ? $data : array();
    $name = pg_basename(isset($data['name']) ? (string) $data['name'] : '');
    $type = isset($data['mimeType']) ? (string) $data['mimeType'] : '';

    if ($name === '') {
        return array('ok' => false, 'error' => lang('The chosen file could not be found.'), 'name' => '', 'size' => 0);
    }

    // The Picker lists shortcuts beside files; the id is the shortcut's own,
    // which has no bytes, and drive.file reaches only what was picked.
    if ($type === 'application/vnd.google-apps.shortcut') {
        return array('ok' => false, 'name' => $name, 'size' => 0, 'error' => lang(array(
            'string' => '{var:1} is a shortcut in Google Drive. Pick the file it points to instead.',
            'vars'   => array($name))));
    }

    if (strpos($type, 'application/vnd.google-apps.') === 0) {
        return array('ok' => false, 'name' => $name, 'size' => 0, 'error' => lang(array(
            'string' => '{var:1} is a Google Docs, Sheets or Slides file. Download it from Google Drive in another format and upload that.',
            'vars'   => array($name))));
    }

    return array('ok' => true, 'error' => '', 'name' => pg_cloud_picker_name_with_extension($name, $type), 'size' => isset($data['size']) ? max(0, (int) $data['size']) : 0);
}

/**
 * The name and size of a OneDrive item from its Graph metadata, or the
 * reason it cannot be taken: an item without the file facet (a OneNote
 * notebook, a folder) has no bytes of its own to download.
 *
 * @param array|null $data the decoded answer of the metadata request
 * @return array ok, error, name, size
 */
function pg_cloud_picker_onedrive_meta($data)
{
    $data = is_array($data) ? $data : array();
    $name = pg_basename(isset($data['name']) ? (string) $data['name'] : '');

    if ($name === '') {
        return array('ok' => false, 'error' => lang('The chosen file could not be found.'), 'name' => '', 'size' => 0);
    }

    if (!isset($data['file']) || !is_array($data['file'])) {
        return array('ok' => false, 'name' => $name, 'size' => 0, 'error' => lang(array(
            'string' => '{var:1} is a OneNote notebook or another OneDrive item without a file of its own. Export it from OneDrive as a file and upload that.',
            'vars'   => array($name))));
    }

    $type = isset($data['file']['mimeType']) ? (string) $data['file']['mimeType'] : '';

    return array('ok' => true, 'error' => '', 'name' => pg_cloud_picker_name_with_extension($name, $type), 'size' => isset($data['size']) ? max(0, (int) $data['size']) : 0);
}

/**
 * Whether the address Graph sends a OneDrive item's content to is one of
 * Microsoft's storage hosts (SharePoint for work accounts, 1drv.com and
 * microsoftpersonalcontent.com for personal ones). The address carries its
 * own short-lived permission and is read without a token.
 *
 * @param string $url
 * @return bool
 */
function pg_cloud_picker_onedrive_download_url($url)
{
    $host = pg_cloud_picker_https_host((string) $url);

    foreach (array('.sharepoint.com', '.1drv.com', '.microsoftpersonalcontent.com', '.livefilestore.com') as $suffix) {
        if (pg_cloud_picker_host_under($host, $suffix)) {
            return true;
        }
    }

    return false;
}

/**
 * The host of an https address the server may download from, in lower case,
 * or '' when the address is not one: another scheme, a user or a port, a
 * control character anywhere, or a host that is not a plain DNS name. A
 * character such as a backslash or a percent sign in the host can be read
 * one way by parse_url() and another by curl, so the host the checks see
 * would not be the host that is called.
 *
 * @param string $url
 * @return string
 */
function pg_cloud_picker_https_host($url)
{
    $url = (string) $url;

    if (($url === '') || (preg_match('/[\x00-\x1f\x7f\\\\]/', $url) === 1)) {
        return '';
    }

    $parts = @parse_url($url);

    if (!is_array($parts) || (strtolower($parts['scheme'] ?? '') !== 'https') || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || !isset($parts['host'])) {
        return '';
    }

    $host = strtolower($parts['host']);

    return (preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/', $host) === 1) ? $host : '';
}

/**
 * Whether a host lies under a domain ($suffix with its leading dot), not
 * being the bare domain itself.
 *
 * @param string $host
 * @param string $suffix
 * @return bool
 */
function pg_cloud_picker_host_under($host, $suffix)
{
    $host = (string) $host;

    return (strlen($host) > strlen($suffix)) && (substr($host, -strlen($suffix)) === $suffix);
}

/**
 * Where the OneDrive picker opens for this person, from Graph's answer for
 * their drive (/me/drive). A personal account opens Microsoft's consumer
 * picker; a work or school account the picker page of its own SharePoint
 * host (https://<tenant>-my.sharepoint.com), the resource its tokens are for.
 *
 * @param array|null $data the decoded answer of /me/drive
 * @return array ok, kind (personal|work), picker_url, resource, error
 */
function pg_cloud_picker_onedrive_drive($data)
{
    $drive = array('ok' => false, 'kind' => '', 'picker_url' => '', 'resource' => '', 'error' => lang('Your OneDrive could not be read.'));
    $data = is_array($data) ? $data : array();
    $type = isset($data['driveType']) ? (string) $data['driveType'] : '';

    if ($type === 'personal') {
        $drive['ok'] = true;
        $drive['kind'] = 'personal';
        $drive['picker_url'] = 'https://onedrive.live.com/picker';
        $drive['error'] = '';

        return $drive;
    }

    if ($type !== 'business') {
        return $drive;
    }

    $resource = pg_cloud_picker_sharepoint_origin(isset($data['webUrl']) ? (string) $data['webUrl'] : '');

    if ($resource === '') {
        return $drive;
    }

    $drive['ok'] = true;
    $drive['kind'] = 'work';
    $drive['resource'] = $resource;
    $drive['picker_url'] = $resource . '/_layouts/15/FilePicker.aspx';
    $drive['error'] = '';

    return $drive;
}

/**
 * The origin (https://host) of a SharePoint Online address, or ''.
 *
 * @param string $url
 * @return string
 */
function pg_cloud_picker_sharepoint_origin($url)
{
    $parts = @parse_url(trim((string) $url));

    if (!is_array($parts) || (strtolower($parts['scheme'] ?? '') !== 'https') || isset($parts['user']) || isset($parts['port']) || !isset($parts['host'])) {
        return '';
    }

    $host = strtolower($parts['host']);

    return (preg_match('/^[a-z0-9-]+\.sharepoint\.com$/', $host) === 1) ? 'https://' . $host : '';
}

/**
 * The scopes of the token the OneDrive picker is handed. The picker reads
 * with OneDrive or SharePoint tokens, not Graph ones: a personal account gets
 * OneDrive.ReadOnly whatever the picker names; a work account a token for
 * the SharePoint host the picker names, only on the person's own tenant
 * (contoso.sharepoint.com and contoso-my.sharepoint.com).
 *
 * @param array  $drive    what pg_cloud_picker_onedrive_drive() returned
 * @param string $resource the picker's authenticate command's resource; ''
 *                         for the drive's own
 * @return array empty when refused
 */
function pg_cloud_picker_onedrive_scopes($drive, $resource)
{
    if (empty($drive['ok'])) {
        return array();
    }

    if ($drive['kind'] === 'personal') {
        return array('OneDrive.ReadOnly');
    }

    // A SharePoint token is for a host, whatever site path the picker names.
    $origin = ((string) $resource === '') ? $drive['resource'] : pg_cloud_picker_sharepoint_origin($resource);

    if ($origin === '') {
        return array();
    }

    $tenant = function ($origin) {
        $label = substr($origin, strlen('https://'), -strlen('.sharepoint.com'));

        return (substr($label, -3) === '-my') ? substr($label, 0, -3) : $label;
    };

    if ($tenant($origin) !== $tenant($drive['resource'])) {
        return array();
    }

    return array($origin . '/.default');
}

/**
 * The sentence refusing a file over the limit, or '' when it fits.
 *
 * @param string $name
 * @param int    $size bytes
 * @param int    $max  bytes; 0 is no limit
 * @return string
 */
function pg_cloud_picker_size_problem($name, $size, $max)
{
    if (((int) $max <= 0) || ((int) $size <= (int) $max)) {
        return '';
    }

    return lang(array(
        'string' => '{var:1} is larger than {var:2}, the biggest single file this server accepts.',
        'vars'   => array($name, convert_bytes_to_string((int) $max, 1))));
}

/**
 * Writes one piece of a download to its file, unless it would take the file
 * past $max. Answers false to end the transfer.
 *
 * @param resource $handle
 * @param string   $chunk
 * @param int      $written bytes written so far, updated
 * @param bool     $over    set when the limit stopped it
 * @param int      $max     0 is no limit
 * @return bool
 */
function pg_cloud_picker_write($handle, $chunk, &$written, &$over, $max)
{
    $length = strlen($chunk);

    if (((int) $max > 0) && (($written + $length) > (int) $max)) {
        $over = true;

        return false;
    }

    if (($length > 0) && (fwrite($handle, $chunk) !== $length)) {
        return false;
    }

    $written += $length;

    return true;
}


// ----------------------------------------------------------------------------
// Downloading
// ----------------------------------------------------------------------------

/**
 * Streams one address into a file, never past $max bytes.
 *
 * @param string $url
 * @param array  $headers "Name: value" strings
 * @param int    $max     bytes; 0 is no limit
 * @param string $path    the file to write; emptied first
 * @return array ok, status, size, over (bool), error
 */
function pg_cloud_picker_download($url, $headers, $max, $path)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');

    $outcome = array('ok' => false, 'status' => 0, 'size' => 0, 'over' => false, 'error' => '');

    $handle = @fopen($path, 'wb');

    if ($handle === false) {
        $outcome['error'] = lang('The server could not write a temporary file.');

        return $outcome;
    }

    $written = 0;
    $over = false;

    $result = api_http_request('GET', $url, array(
        'headers'  => $headers,
        'timeout'  => 600,
        'max_body' => 2000,
        'agent'    => 'connect',
        'write'    => function ($chunk) use ($handle, &$written, &$over, $max) {
            return pg_cloud_picker_write($handle, $chunk, $written, $over, $max);
        },
    ));

    fclose($handle);

    $outcome['status'] = (int) $result['status'];
    $outcome['size'] = $written;
    $outcome['over'] = $over;
    $outcome['ok'] = !$over && $result['ok'];
    $outcome['error'] = $over ? '' : (string) $result['error'];

    return $outcome;
}

/**
 * A new temporary file for a download, removed when the request ends
 * whatever happens: the caller deletes it once stored or refused, and a
 * request cut short (the time limit, a fatal error while the file is stored)
 * would otherwise leave a file as large as the upload limit behind.
 *
 * @return string '' when none could be made
 */
function pg_cloud_picker_temp_file()
{
    $path = @tempnam(sys_get_temp_dir(), 'pgpick');

    if (!is_string($path) || ($path === '')) {
        return '';
    }

    register_shutdown_function('pg_cloud_picker_remove_temp', $path);

    return $path;
}

/**
 * Removes a temporary download if it is still there.
 *
 * @param string $path
 */
function pg_cloud_picker_remove_temp($path)
{
    if (((string) $path !== '') && is_file($path)) {
        @unlink($path);
    }
}

/**
 * Downloads the chosen file into a temporary file within the upload limit.
 * The caller passes the file to pg_file_store_upload() and deletes it.
 *
 * @param string $provider
 * @param array  $choice        what the browser sent
 * @param int    $connection_id the person's connection (Google, OneDrive), else 0
 * @param int    $max           bytes; 0 is no limit
 * @return array ok, message, path, name, size
 */
function pg_cloud_picker_fetch($provider, $choice, $connection_id, $max)
{
    $fail = function ($message, $path = '') {
        if (($path !== '') && is_file($path)) {
            @unlink($path);
        }

        return array('ok' => false, 'message' => $message, 'path' => '', 'name' => '', 'size' => 0);
    };

    $labels = pg_cloud_picker_providers();
    $label = isset($labels[$provider]) ? $labels[$provider]['label'] : $provider;

    $source = pg_cloud_picker_source($provider, $choice);

    if (!$source['ok']) {
        return $fail($source['error']);
    }

    $name = $source['name'];
    $size = $source['size'];

    if ($source['meta_url'] !== '') {
        $meta = pg_connect_api($connection_id, 'GET', $source['meta_url'], array('max_body' => 65536), $source['scopes']);

        if (!$meta['ok']) {
            return $fail(pg_cloud_picker_failed_message($label, $meta));
        }

        $taken = ($provider === 'onedrive') ? pg_cloud_picker_onedrive_meta($meta['data']) : pg_cloud_picker_google_meta($meta['data']);

        if (!$taken['ok']) {
            return $fail($taken['error']);
        }

        $name = $taken['name'];
        $size = $taken['size'];
    }

    if ($name === '') {
        return $fail(lang('The chosen file could not be found.'));
    }

    // Refused before a byte is fetched when the size is known up front.
    $problem = pg_cloud_picker_size_problem($name, $size, $max);

    if ($problem !== '') {
        return $fail($problem);
    }

    // Graph answers a OneDrive item's content with a redirect to a short-lived
    // download address on Microsoft's storage, which carries its own
    // permission. api_http_request() follows no redirect, so the address is
    // checked here and read without the token.
    if ($source['content_url'] !== '') {
        $content = pg_connect_api($connection_id, 'GET', $source['content_url'], array('max_body' => 4096, 'response_headers' => true), $source['scopes']);
        $location = isset($content['headers']['location']) ? (string) $content['headers']['location'] : '';

        if (((int) $content['status'] !== 302) || !pg_cloud_picker_onedrive_download_url($location)) {
            return $fail(pg_cloud_picker_failed_message($label, $content['ok'] ? array('status' => $content['status']) : $content));
        }

        $source['url'] = $location;
        $source['token'] = false;
    }

    $path = pg_cloud_picker_temp_file();

    if ($path === '') {
        return $fail(lang('The server could not write a temporary file.'));
    }

    @set_time_limit(660);

    $download = array();

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $headers = array();

        if ($source['token']) {
            $token = pg_connect_access_token($connection_id, array(), $attempt > 0);

            if (!$token['ok']) {
                return $fail($token['error'], $path);
            }

            $headers[] = 'Authorization: Bearer ' . $token['token'];
        }

        $download = pg_cloud_picker_download($source['url'], $headers, $max, $path);

        // A token that ran out between the two requests is renewed once.
        if (!$source['token'] || ($download['status'] !== 401)) {
            break;
        }
    }

    if ($download['over']) {
        return $fail(pg_cloud_picker_size_problem($name, $max + 1, $max), $path);
    }

    if (!$download['ok']) {
        return $fail(pg_cloud_picker_failed_message($label, $download), $path);
    }

    return array('ok' => true, 'message' => '', 'path' => $path, 'name' => $name, 'size' => (int) $download['size']);
}

/**
 * The sentence for a request to the provider that failed.
 *
 * @param string $label
 * @param array  $result status, error
 * @return string
 */
function pg_cloud_picker_failed_message($label, $result)
{
    $reason = ((string) ($result['error'] ?? '') !== '') ? (string) $result['error'] : ('HTTP ' . (int) ($result['status'] ?? 0));

    return lang(array(
        'string' => 'The file could not be downloaded from {var:1}: {var:2}',
        'vars'   => array($label, $reason)));
}


// ----------------------------------------------------------------------------
// The screen
// ----------------------------------------------------------------------------

/**
 * The person's connection for a picker, or 0.
 *
 * @param string $provider the picker's key
 * @param int    $user_id
 * @return int
 */
function pg_cloud_picker_connection($provider, $user_id)
{
    $connect = pg_cloud_picker_connect_provider($provider);

    if ($connect === '') {
        return 0;
    }

    foreach (pg_connect_accounts(array('provider' => $connect, 'user_id' => (int) $user_id, 'purpose' => 'file_picker')) as $account) {
        if ($account['status'] === 'active') {
            return (int) $account['id'];
        }
    }

    return 0;
}

/**
 * What the Upload window offers this person: the providers they can
 * pick from now (with what the browser's picker needs), and those whose
 * application is set up but whose account they have not connected yet.
 * Nothing set up: both are empty and the screen is as it was.
 *
 * @param int $user_id
 * @return array pick => key => label, client (the browser's settings);
 *               connect => key => label
 */
function pg_cloud_picker_choices($user_id)
{
    $choices = array('pick' => array(), 'connect' => array());

    if (!pg_connect_schema_ready()) {
        return $choices;
    }

    foreach (pg_cloud_picker_providers() as $key => $provider) {
        $app = pg_connect_app($provider['connect']);

        if (!pg_connect_app_ready($app)) {
            continue;
        }

        if ($key === 'dropbox') {
            $choices['pick'][$key] = array('label' => $provider['label'], 'client' => array('app_key' => $app['client_id']));

            continue;
        }

        if ($key === 'onedrive') {
            if (!pg_connect_can_seal()) {
                continue;
            }

            // Where the picker opens depends on the person's account
            // (personal or work), asked for when they open it.
            if (pg_cloud_picker_connection($key, $user_id) > 0) {
                $choices['pick'][$key] = array('label' => $provider['label'], 'client' => array('account' => true));
            } else {
                $choices['connect'][$key] = $provider['label'];
            }

            continue;
        }

        // The Google Picker needs the browser API key and the project number
        // besides the person's token.
        $api_key = isset($app['options']['picker_api_key']) ? trim((string) $app['options']['picker_api_key']) : '';
        $app_id = pg_cloud_picker_google_app_id($app['client_id']);

        if (($api_key === '') || ($app_id === '') || !pg_connect_can_seal()) {
            continue;
        }

        if (pg_cloud_picker_connection($key, $user_id) > 0) {
            $choices['pick'][$key] = array('label' => $provider['label'], 'client' => array('api_key' => $api_key, 'app_id' => $app_id));
        } else {
            $choices['connect'][$key] = $provider['label'];
        }
    }

    return $choices;
}

/**
 * The cloud picker's parts of the File Manager's Upload window: a "Pick from
 * …" button for each provider the person can pick from and a "Connect your …
 * account" button for each they can connect, in the row of "Choose files";
 * the status line under the row; and, outside the window, the Connect forms,
 * the picker's settings and its script. All empty when nothing is set up.
 * Connect comes back to the File Manager with the window open, and the
 * status line says what the connection did.
 *
 * @param int $user_id
 * @return array buttons, status, after (HTML)
 */
function pg_cloud_picker_upload_parts($user_id)
{
    $parts = array('buttons' => '', 'status' => '', 'after' => '');
    $choices = pg_cloud_picker_choices($user_id);

    if (!$choices['pick'] && !$choices['connect']) {
        return $parts;
    }

    $config = array(
        'pick'  => array(),
        'texts' => array(
            'downloading'   => lang('Downloading the file to the server…'),
            'failed'        => lang('Sorry, the file could not be added. Please try again.'),
            'load_failed'   => lang('The picker could not be loaded. Check the connection and try again.'),
            'popup_blocked' => lang('The browser blocked the picker window. Allow pop-ups for this site and try again.'),
        ));

    $icons = array('google' => 'bi-google', 'onedrive' => 'bi-microsoft', 'dropbox' => 'bi-dropbox');

    foreach ($choices['pick'] as $key => $pick) {
        $config['pick'][$key] = $pick['client'];

        $parts['buttons'] .= '<button type="button" class="pg-button pg-button-sm" data-pg-cloud-pick="' . h($key) . '"><span class="bi ' . h($icons[$key]) . '" aria-hidden="true"></span>' . h(lang(array('string' => 'Pick from {var:1}', 'vars' => array($pick['label'])))) . '</button>';
    }

    foreach ($choices['connect'] as $key => $label) {
        // The button sits in the window but submits its own form, placed
        // outside it (the settings Connect-button pattern).
        $parts['buttons'] .= '<button type="submit" form="pg_cloud_connect_' . h($key) . '" class="pg-button pg-button-sm pg-button-ghost"><span class="bi ' . h($icons[$key]) . '" aria-hidden="true"></span>' . h(lang(array('string' => 'Connect your {var:1} account', 'vars' => array($label)))) . '</button>';

        $parts['after'] .= '<form id="pg_cloud_connect_' . h($key) . '" action="connect.php" method="post" hidden>'
            . pg_connect_start_fields(pg_cloud_picker_connect_provider($key), 'file_picker', 'view_folders.php?view=files&upload=1&picker_connect=1', 'person')
            . '</form>';
    }

    $flash = isset($_GET['picker_connect']) ? pg_connect_flash_take() : null;

    $parts['status'] = '<p id="pg_cloud_status" class="small mt-3 mb-0' . (($flash && ($flash['kind'] === 'error')) ? ' fg-danger' : '') . '" role="status" aria-live="polite">' . ($flash ? h($flash['text']) : '') . '</p>';

    if ($choices['pick']) {
        $parts['after'] .= '<script type="application/json" id="pg_cloud_picker_config">' . str_replace('</', '<\/', encode_json($config)) . '</script>'
            . pg_js_bundle_tags('assets/js/cloud_file_picker.min.js');
    }

    return $parts;
}

/**
 * One field of the picker's request as a string; a list sent under the
 * field's name (cloud_provider[]=x) is read as empty.
 *
 * @param array  $request
 * @param string $name
 * @return string
 */
function pg_cloud_picker_field($request, $name)
{
    return (isset($request[$name]) && is_scalar($request[$name])) ? (string) $request[$name] : '';
}

/**
 * Whether the request carries the session's form token. The picker's
 * requests answer in JSON, so a refusal is said in JSON too
 * (validate_token_field() prints a page).
 *
 * @return bool
 */
function pg_cloud_picker_token_valid()
{
    $session = (string) ($_SESSION['software']['token'] ?? '');
    $posted = (isset($_POST['token']) && is_string($_POST['token'])) ? $_POST['token'] : '';

    return ($session !== '') && hash_equals($session, $posted);
}

/**
 * Prints a JSON answer and ends the request.
 *
 * @param int   $status
 * @param array $data
 */
function pg_cloud_picker_json($status, $data)
{
    http_response_code((int) $status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo encode_json($data);
    exit();
}

/**
 * The picker's access token for this person (cloud_action=token). Google:
 * the person's own drive.file token, which the Picker needs in the browser
 * to show their Drive. OneDrive (cloud_provider=onedrive): a OneDrive or
 * SharePoint token for the resource the picker asks for (resource; empty on
 * opening), with where the picker opens for this account.
 *
 * @param array $user
 */
function pg_cloud_picker_token_answer($user)
{
    if (!pg_cloud_picker_token_valid()) {
        pg_cloud_picker_json(403, array('status' => 'error', 'message' => lang('Your session expired. Reload the page and try again.')));
    }

    $provider = (($_POST['cloud_provider'] ?? '') === 'onedrive') ? 'onedrive' : 'google';
    $connection_id = pg_cloud_picker_connection($provider, (int) $user['id']);

    if ($connection_id === 0) {
        $labels = pg_cloud_picker_providers();

        pg_cloud_picker_json(404, array('status' => 'error', 'message' => lang(array(
            'string' => 'Connect your {var:1} account first.',
            'vars'   => array($labels[$provider]['label'])))));
    }

    if ($provider === 'google') {
        $token = pg_connect_access_token($connection_id);

        if (!$token['ok']) {
            pg_cloud_picker_json(502, array('status' => 'error', 'message' => $token['error']));
        }

        pg_cloud_picker_json(200, array('status' => 'success', 'token' => $token['token']));
    }

    $me = pg_connect_api($connection_id, 'GET', 'https://graph.microsoft.com/v1.0/me/drive?$select=driveType,webUrl', array('max_body' => 65536), pg_cloud_picker_graph_scopes());
    $drive = pg_cloud_picker_onedrive_drive($me['ok'] ? $me['data'] : null);

    if (!$drive['ok']) {
        pg_cloud_picker_json(502, array('status' => 'error', 'message' => ($me['ok'] || ($me['error'] === '')) ? $drive['error'] : $me['error']));
    }

    $resource = (isset($_POST['resource']) && is_string($_POST['resource'])) ? $_POST['resource'] : '';
    $scopes = pg_cloud_picker_onedrive_scopes($drive, $resource);

    if (!$scopes) {
        pg_cloud_picker_json(403, array('status' => 'error', 'message' => lang('The picker asked for a token this site does not give.')));
    }

    $token = pg_connect_access_token($connection_id, $scopes);

    if (!$token['ok']) {
        // A work account whose organization has not allowed the SharePoint
        // permission the picker reads with.
        $message = (strpos($token['error'], 'AADSTS65001') !== false)
            ? lang('Your organization has not allowed this site to read OneDrive files yet: an administrator has to grant the application the SharePoint permission MyFiles.Read.')
            : $token['error'];

        pg_cloud_picker_json(502, array('status' => 'error', 'message' => $message));
    }

    pg_cloud_picker_json(200, array(
        'status'     => 'success',
        'token'      => $token['token'],
        'kind'       => $drive['kind'],
        'picker_url' => $drive['picker_url']));
}

/**
 * A file picked in the person's cloud storage (cloud_provider and
 * cloud_choice, the id or link the browser's picker handed back), downloaded
 * no further than the biggest single upload and stored through
 * pg_file_store_upload() into folder, with description and, for a designer
 * or administrator, design. The token is checked by the caller.
 *
 * @param array $user
 * @param array $request
 * @return array pg_file_upload_answer(); a refusal ends the request
 */
function pg_cloud_picker_store($user, $request)
{
    $provider = pg_cloud_picker_field($request, 'cloud_provider');
    $choices = pg_cloud_picker_choices((int) $user['id']);

    if (!isset($choices['pick'][$provider])) {
        pg_cloud_picker_json(404, array('status' => 'error', 'message' => lang('This kind of connection is not available.')));
    }

    $folder = pg_cloud_picker_field($request, 'folder');

    // A folder that exists outside the Recycle Bin, and the right to it,
    // before anything is downloaded.
    if (!pg_upload_folder_open($folder) || (check_edit_access($folder) == false)) {
        log_activity(lang('access denied to upload file into folder'), $_SESSION['sessionusername']);
        pg_cloud_picker_json(403, array('status' => 'error', 'message' => lang('Access denied.')));
    }

    $upload_limits = pg_upload_limits();
    $image_settings = pg_image_settings();
    // Stored as picked: a file in the library can be a design asset or a
    // print original, so no product photo processing.
    $image_profile = '';

    $choice = json_decode(pg_cloud_picker_field($request, 'cloud_choice'), true);

    $fetched = pg_cloud_picker_fetch($provider, $choice, pg_cloud_picker_connection($provider, (int) $user['id']), $upload_limits['file_max']);

    // A download can take minutes, in which the folder can be deleted or
    // moved to the Recycle Bin: a file stored then would sit in no listed
    // folder.
    if ($fetched['ok'] && !pg_upload_folder_open($folder)) {
        pg_cloud_picker_remove_temp($fetched['path']);

        $fetched = array('ok' => false, 'message' => lang('The folder was deleted or moved to the Recycle Bin while the file was downloading.'), 'path' => '', 'name' => $fetched['name'], 'size' => 0);
    }

    $stored = $fetched['ok']
        ? pg_file_store_upload($fetched['path'], $fetched['name'], $fetched['size'], array(
            'folder'         => $folder,
            'description'    => pg_cloud_picker_field($request, 'description'),
            'design'         => ($user['role'] <= 1) ? pg_cloud_picker_field($request, 'design') : null,
            'image_profile'  => $image_profile,
            'image_settings' => $image_settings,
            'file_max'       => $upload_limits['file_max']))
        : array('ok' => false, 'message' => $fetched['message']);

    if ($fetched['ok']) {
        pg_cloud_picker_remove_temp($fetched['path']);
    }

    if ($stored['ok']) {
        return pg_file_upload_answer(array($stored['file']), array(), $image_profile, $image_settings);
    }

    log_activity($stored['message']);

    return pg_file_upload_answer(array(), array(array(
        'name'    => ($fetched['name'] !== '') ? $fetched['name'] : $provider,
        'message' => $stored['message'])), $image_profile, $image_settings);
}
