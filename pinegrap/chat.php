<?php
/**
 * PineGrap - Enterprise Website Platform — Live Chat module.
 *
 * All chat logic lives in this file: permission rules, conversation and
 * message CRUD, unread summaries, the panel's chat page and the site
 * (frontend) widget rendering. api.php only delegates here through thin
 * dispatchers (pg_chat_handle_backend_action / pg_chat_handle_site_action);
 * the schema and the side model carry both channels.
 *
 * Design rules:
 *  - Pairing rule: min(roleA, roleB) <= 2 — role 3 <-> role 3 cannot chat.
 *    Role hierarchy verified from code: 0=Administrator, 1=Designer,
 *    2=Manager, 3=User (select_user_role / validate_area_access).
 *  - Chat must never break a page: when the schema is missing,
 *    pg_chat_ready() returns false and the feature silently disappears
 *    (waf_schema_ready pattern).
 *  - Message bodies are plain text; 2000 characters max. Output never
 *    contains HTML — the JS side writes text with textContent only.
 *  - Presence: user.user_online_timestamp + the existing 50-second
 *    heartbeat. Thresholds: <120 s online, <1200 s away (heartbeat x2
 *    plus a buffer).
 *
 * @author  Erdal Güral (Kodpen)
 * @license https://opensource.org/licenses/mit-license.html MIT License
 */
    
// ── Readiness probe ──────────────────────────────────────────────────────

// The schema appears only after the database upgrade is run, which happens
// separately from deploying this code. In that window (or when the upgrade
// is never run) the feature must act disabled without producing errors. The
// result is statically cached for the request; $recheck exists only to
// refresh right after an upgrade.
function pg_chat_ready($recheck = false)
{
    static $ready = null;

    if ($ready !== null && $recheck == false) {
        return $ready;
    }

    if ($recheck) {
        pg_schema_forget('chat_conversations');
        pg_schema_forget('chat_messages');
    }

    $ready = (pg_schema_has('chat_conversations') && pg_schema_has('chat_messages'));

    return $ready;
}

// The master switch is absolute: when CHAT_ENABLED is off, nothing runs —
// no launcher, no actions.
function pg_chat_enabled()
{
    return (defined('CHAT_ENABLED') && CHAT_ENABLED && pg_chat_ready());
}

// The typing-indicator columns arrive with the 2026.4.3 upgrade; when the
// code ships first, the feature stays silently disabled (schema probe
// pattern).
function pg_chat_typing_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = (pg_chat_ready() && pg_schema_has('chat_conversations', 'initiator_typing_until')) ? true : false;
    }

    return $ready;
}

// File/image attachments require the 2026.4.2 columns; without them the
// attach button is never rendered and the upload endpoints politely refuse.
function pg_chat_attachments_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = (pg_chat_ready() && pg_schema_has('chat_messages', 'attachment_file_id')) ? true : false;
    }

    return $ready;
}

// Voice messages and audio files need the 2026.4.4 enum value. Writing
// 'audio' into an enum that does not list it stores an empty string with
// strict mode off (and fails with it on), so the button is never offered and
// the endpoints refuse until the column has been widened.
function pg_chat_audio_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = false;

        if (pg_chat_attachments_ready()) {
            $column = db_item("SHOW COLUMNS FROM chat_messages WHERE Field = 'attachment_kind'");

            $ready = (is_array($column) && isset($column['Type']) && strpos($column['Type'], "'audio'") !== false);
        }
    }

    return $ready;
}

// Is the audio switch on for the visitor side? Staff are not bound by it
// (same as images and files, which the panel sends regardless) - the setting
// governs what the site offers, not what the operator may answer with.
function pg_chat_audio_allowed()
{
    return (pg_chat_audio_ready() && defined('CHAT_ALLOW_AUDIO') && CHAT_ALLOW_AUDIO);
}

// Fragment that adds the attachment columns/JOIN to message SELECTs only
// when the schema is ready — kept in one place so the four queries can
// never drift apart.
function pg_chat_message_select()
{
    if (pg_chat_attachments_ready()) {
        return array(
            'cols' => ",
                chat_messages.attachment_file_id,
                chat_messages.attachment_kind,
                chat_messages.attachment_name,
                att_files.name AS attachment_path",
            'join' => "
            LEFT JOIN files att_files ON att_files.id = chat_messages.attachment_file_id"
        );
    }

    return array('cols' => '', 'join' => '');
}

// Shared attachment block for payloads. The URL is root-relative via
// files.name (same rule as avatars and router file serving).
function pg_chat_attachment_payload($row)
{
    if (!isset($row['attachment_kind'])
        || $row['attachment_kind'] == ''
        || $row['attachment_kind'] == 'none'
        || (int) $row['attachment_file_id'] <= 0
        || !isset($row['attachment_path'])
        || $row['attachment_path'] == ''
    ) {
        return null;
    }

    return array(
        'kind' => $row['attachment_kind'],
        'name' => ($row['attachment_name'] != '') ? $row['attachment_name'] : $row['attachment_path'],
        'url' => PATH . $row['attachment_path']
    );
}

// ── Attachment upload core ───────────────────────────────────────────────
// Same transport as api.php's upload_file pattern: the file arrives base64
// encoded in the JSON body (no multipart). The stored name is ENTIRELY
// synthetic (pg_chat_stored_name()): not a single character is carried over
// from the visitor-supplied name — the IIS non-ASCII filename problem and
// double-extension tricks become impossible by construction. The display
// name is stored separately on the message. EVERYTHING outside the
// extension allowlist is rejected; executable types such as PHP/HTML are
// not on the list. Images are content-checked with getimagesize, other
// files with finfo when available.
// Attachment kind from the extension: 'image' | 'file' | '' (not allowed).
// The extension lists live ONLY here — every server-side decision goes
// through this single function, so the lists cannot drift apart.
// The one and only extension allowlist. pg_chat_upload_kind() decides with
// it and pg_chat_accept_list() builds the filter of the file picker from it,
// so what the picker offers and what the server accepts are the same list.
//
// weba/webm and m4a are what MediaRecorder hands back: Chrome and Firefox
// record into a WebM container, Safari into MPEG-4. They sit beside the
// ordinary audio extensions because a recording and an uploaded track are
// the same thing once stored - a bubble with a player.
function pg_chat_upload_extensions()
{
    return array(
        'image' => array('jpg', 'jpeg', 'png', 'gif', 'webp'),
        'file' => array('pdf', 'zip', 'rar', '7z', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv'),
        'audio' => array('mp3', 'm4a', 'ogg', 'oga', 'wav', 'weba', 'webm')
    );
}

// accept="" for the file input, built from the kinds this side may send.
function pg_chat_accept_list($kinds)
{
    $extensions = pg_chat_upload_extensions();
    $accept = array();

    foreach ($kinds as $kind) {
        if (!isset($extensions[$kind])) {
            continue;
        }

        foreach ($extensions[$kind] as $extension) {
            $accept[] = '.' . $extension;
        }
    }

    return implode(',', $accept);
}

function pg_chat_upload_kind($original_name)
{
    $extensions = pg_chat_upload_extensions();
    $image_extensions = $extensions['image'];
    $file_extensions = $extensions['file'];
    $audio_extensions = $extensions['audio'];

    $original_name = trim((string) $original_name);
    $dot_position = mb_strrpos($original_name, '.');

    if ($original_name == '' || $dot_position === false) {
        return '';
    }

    $extension = mb_strtolower(mb_substr($original_name, $dot_position + 1));

    if (in_array($extension, $image_extensions, true)) {
        return 'image';
    }

    if (in_array($extension, $file_extensions, true)) {
        return 'file';
    }

    // Audio is offered only once the enum knows the value; before the
    // upgrade the extension is simply not an allowed type.
    if (in_array($extension, $audio_extensions, true) && pg_chat_audio_ready()) {
        return 'audio';
    }

    return '';
}

// The name an attachment is kept under, with 128 random bits.
function pg_chat_stored_name($extension)
{
    return 'chat-' . time() . '-' . bin2hex(random_bytes(16)) . '.' . $extension;
}

function pg_chat_store_upload($original_name, $data, $allow_images, $allow_files, $allow_audio = false)
{
    if (!pg_chat_attachments_ready()) {
        return array('error' => lang('Attachments are disabled.'));
    }

    $original_name = trim((string) $original_name);
    $kind = pg_chat_upload_kind($original_name);

    if ($kind == ''
        || ($kind == 'image' && !$allow_images)
        || ($kind == 'file' && !$allow_files)
        || ($kind == 'audio' && !$allow_audio)
    ) {
        return array('error' => lang('This file type is not allowed.'));
    }

    $extension = mb_strtolower(mb_substr($original_name, mb_strrpos($original_name, '.') + 1));

    // The same decode as the panel's upload_file action.
    $binary = pg_upload_base64_decode($data);

    if ($binary === false || strlen($binary) == 0) {
        return array('error' => lang('This file type is not allowed.'));
    }

    if (strlen($binary) > 5242880) {
        return array('error' => lang('File is too large.'));
    }

    // Synthetic, ASCII-guaranteed stored name + collision check.
    $stored_name = get_unique_name(array(
        'name' => pg_chat_stored_name($extension),
        'type' => 'file'
    ));

    $stored_path = FILE_DIRECTORY_PATH . '/' . $stored_name;

    // A file row with folder zero is in no folder at all: the file manager and the files screen both
    // list one folder at a time, so an attachment written that way was on disk and in the table but
    // nowhere to be seen. The folder comes from the settings, and falls back to the top folder. Asked
    // before the file is written: a query that fails ends the request and would leave the file behind.
    $upload_folder_id = pg_default_upload_folder('chat_upload_folder_id');

    if (!pg_file_write_whole($stored_path, $binary)) {
        return array('error' => lang('The file could not be saved.'));
    }

    // Content validation: a non-image is never accepted as an image; for
    // files, MIME is roughly checked with finfo when available (catches
    // executable content).
    if ($kind == 'image') {
        if (@getimagesize($stored_path) === false) {
            @unlink($stored_path);

            return array('error' => lang('This file type is not allowed.'));
        }
    } elseif ($kind == 'audio') {
        // Audio is checked by what the container actually is, not by the
        // extension the sender chose. video/webm and video/ogg are on the
        // allowed list because that is how libmagic labels an audio-only
        // WebM or Ogg stream - the very thing MediaRecorder produces.
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);

            if ($finfo) {
                $mime = (string) @finfo_file($finfo, $stored_path);
                unset($finfo);

                if (!preg_match('#^(audio/|video/webm|video/ogg|video/mp4|application/ogg)#i', $mime)) {
                    @unlink($stored_path);

                    return array('error' => lang('This file type is not allowed.'));
                }
            }
        }
    } elseif (function_exists('finfo_open')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);

        if ($finfo) {
            $mime = (string) @finfo_file($finfo, $stored_path);
            unset($finfo);

            // Any hint of script/HTML/executable content: hard reject.
            if (preg_match('#^(text/html|application/x-php|application/x-httpd|application/x-msdownload|application/x-sh|application/x-executable)#i', $mime)) {
                @unlink($stored_path);

                return array('error' => lang('This file type is not allowed.'));
            }
        }
    }

    // The place where a photo was taken is removed; the size below is the
    // file's after it.
    if (!pg_photo_location_clean_file($stored_path)) {
        @unlink($stored_path);

        return array('error' => lang('The file could not be saved.'));
    }

    $file_id = pg_file_record_new($stored_path, $stored_name, $extension, array(
        'folder'    => (int) $upload_folder_id,
        'size'      => (int) filesize($stored_path),
        'user'      => (defined('USER_LOGGED_IN') && USER_LOGGED_IN) ? (int) USER_ID : 0,
        'design'    => '0',
        'optimized' => '0'));

    // The stored name is not one the sender knows, so the file is named as
    // it was sent.
    if (!$file_id) {
        return array('error' => pg_file_not_recorded_message(mb_substr($original_name, 0, 120)));
    }

    // Display name: the original name with control characters stripped,
    // shortened.
    $display_name = mb_substr(preg_replace('/[\\x00-\\x1F\\x7F]/', '', $original_name), 0, 120);

    return array(
        'file_id' => (int) $file_id,
        'kind' => $kind,
        'display_name' => $display_name,
        'stored_name' => $stored_name
    );
}

// Writes the attachment into the conversation as a message (empty body;
// preview = file name) and updates the conversation summary. The side
// columns come from the caller.
function pg_chat_insert_attachment_message($conversation, $side, $sender_kind, $sender_user_id, $stored)
{
    $now = time();

    db("INSERT INTO chat_messages
            (conversation_id, sender_kind, sender_user_id, body, created_at, attachment_file_id, attachment_kind, attachment_name)
        VALUES
            ('" . e((int) $conversation['id']) . "', '" . $sender_kind . "', '" . e((int) $sender_user_id) . "', '', '" . e($now) . "',
             '" . e((int) $stored['file_id']) . "', '" . e($stored['kind']) . "', '" . e($stored['display_name']) . "')");

    $message_id = mysqli_insert_id(db::$con);

    $my_read_column = ($side == 'initiator') ? 'initiator_last_read_id' : 'target_last_read_id';
    $my_seen_column = ($side == 'initiator') ? 'initiator_last_seen' : 'target_last_seen';

    db("UPDATE chat_conversations SET
            last_message_id = '" . e($message_id) . "',
            last_message_at = '" . e($now) . "',
            last_message_preview = '" . e(mb_substr($stored['display_name'], 0, 120)) . "',
            " . $my_read_column . " = '" . e($message_id) . "',
            " . $my_seen_column . " = '" . e($now) . "'
        WHERE id = '" . e((int) $conversation['id']) . "'");

    pg_chat_push_peer($conversation, $message_id, $sender_user_id);

    return array(
        'id' => (int) $message_id,
        'conversation_id' => (int) $conversation['id'],
        'sender_kind' => $sender_kind,
        'sender_user_id' => (int) $sender_user_id,
        'kind' => $sender_kind,
        'mine' => true,
        'body' => '',
        'created_at' => $now,
        'attachment' => array(
            'kind' => $stored['kind'],
            'name' => $stored['display_name'],
            'url' => PATH . $stored['stored_name']
        )
    );
}

// Conversations this person has not caught up with, in the shape a device
// notification wants. Read by the service worker after a push wakes it, so the
// banner can name who is waiting instead of saying only that something
// happened.
function pg_chat_unread_for_push($user_id, $limit = 3)
{
    $user_id = (int) $user_id;
    $limit = (int) $limit;

    if (($user_id < 1) || (!pg_chat_ready())) {
        return array();
    }

    $rows = db_items("SELECT id, channel, party_name, last_message_preview, last_message_at,
            initiator_user_id, target_user_id
        FROM chat_conversations
        WHERE status = 'open'
        AND (
            (initiator_user_id = '" . $user_id . "' AND initiator_last_read_id < last_message_id)
            OR (target_user_id = '" . $user_id . "' AND target_last_read_id < last_message_id)
        )
        ORDER BY last_message_at DESC
        LIMIT " . (($limit > 0) ? $limit : 3));

    $items = array();

    foreach ($rows as $row) {

        // Who is waiting: the other account on a panel conversation, the name
        // the visitor gave on a site one.
        if ($row['channel'] == 'backend') {

            $peer = pg_chat_user_row(pg_chat_peer_id($row, $user_id));
            $title = ($peer) ? pg_chat_display_name($peer['first_name'], $peer['last_name'], $peer['username'], $peer['business_country']) : lang('New message');

        } else {

            $title = (trim((string) $row['party_name']) != '') ? $row['party_name'] : lang('New message');
        }

        $items[] = array(
            'id'        => 'chat-' . (int) $row['id'],
            'title'     => $title,
            'body'      => (string) $row['last_message_preview'],
            'url'       => 'conversations.php?chat=' . (int) $row['id'],
            'icon'      => 'assets/images/notification-chat.png',
            'badge'     => 'assets/images/notification-chat-badge.png',
            'tag'       => 'pg-chat-' . (int) $row['id'],
            'timestamp' => (int) $row['last_message_at']
        );
    }

    return $items;
}

// Wakes the other end of a conversation, later.
//
// Later, because a message someone is already reading on the screen in front of
// them does not need a banner on their phone as well. The queue holds the row
// for a minute and drops it unsent if the read mark has moved past the message
// by the time it comes due, which is what "unanswered" means here.
function pg_chat_push_peer($conversation, $message_id, $sender_user_id)
{
    $recipient = pg_chat_push_recipient($conversation, $sender_user_id,
        defined('CHAT_OPERATOR_USER_ID') ? (int) CHAT_OPERATOR_USER_ID : 0);

    if ($recipient < 1) {
        return;
    }

    include_once(dirname(__FILE__) . '/includes/push.php');

    pg_push_enqueue($recipient, 'chat', $message_id, pg_push_chat_delay());
}

// The account a message wakes, 0 for nobody. A panel conversation wakes the
// other side. A site conversation has two ends: the person who started it -
// an anonymous visitor (initiator 0, no account to wake) or a signed-in
// member - and the staff side, which is the operator it was addressed to (the
// configured operator when none was stored) or a role-0 administrator
// answering in its place. A message from the starter wakes the operator; a
// message from anyone on the staff side wakes the member who started it.
function pg_chat_push_recipient($conversation, $sender_user_id, $operator_user_id)
{
    $sender_user_id = (int) $sender_user_id;

    if ($conversation['channel'] != 'site') {
        $recipient = ((int) $conversation['initiator_user_id'] === $sender_user_id)
            ? (int) $conversation['target_user_id']
            : (int) $conversation['initiator_user_id'];
    } elseif ((int) $conversation['initiator_user_id'] === $sender_user_id) {
        $recipient = (int) $conversation['target_user_id'];

        if ($recipient < 1) {
            $recipient = (int) $operator_user_id;
        }
    } else {
        $recipient = (int) $conversation['initiator_user_id'];
    }

    return ($recipient === $sender_user_id) ? 0 : $recipient;
}

// ── Permission rules ─────────────────────────────────────────────────────

// Backend pairing rule: at least one side must be staff (role <= 2).
// Admin/designer/manager can chat with everyone. Role 3 <-> role 3 is
// allowed only between two team members - both holding manage_workspace
// while the workspace is switched on - so a site member can still never
// open a conversation with another site member. Two people of the team talk
// in their direct message, never here, while direct messages are on
// (pg_chat_pair_is_direct()). The ids are optional for the callers that only
// know the roles; without them the rule is the strict one.
function pg_chat_can_pair($role_a, $role_b, $user_a = 0, $user_b = 0)
{
    if (pg_chat_pair_is_direct($user_a, $user_b)) {
        return false;
    }

    if (min((int) $role_a, (int) $role_b) <= 2) {
        return true;
    }

    return (pg_chat_is_team_member($user_a) && pg_chat_is_team_member($user_b));
}

/**
 * Do these two accounts talk in their direct message rather than in the
 * chat: two different accounts, both of the team, while direct messages
 * are on (ws_direct_url_for())?
 *
 * @param int $user_a
 * @param int $user_b
 * @return bool
 */
function pg_chat_pair_is_direct($user_a, $user_b)
{
    $user_a = (int) $user_a;
    $user_b = (int) $user_b;

    if (($user_a <= 0) || ($user_b <= 0) || ($user_a === $user_b)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/access.php');

    return ws_direct_url_for($user_a, $user_b) !== '';
}

/**
 * Is the signed-in person one of the team while direct messages are on:
 * the chat then lists for them only the accounts outside the team.
 *
 * @return bool
 */
function pg_chat_viewer_in_directs()
{
    if (!defined('USER_ID') || ((int) USER_ID <= 0)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/access.php');

    return ws_direct_on() && !empty(ws_rights_for_id((int) USER_ID)['member']);
}

// A basic user who belongs to the team: the workspace is on and the account
// holds its gate. Probed defensively - before the upgrade the column is not
// there and nobody is.
function pg_chat_is_team_member($user_id)
{
    static $cache = array();

    $user_id = (int) $user_id;

    if (($user_id <= 0) || !defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED
        || !function_exists('pg_user_has_ws_columns') || !pg_user_has_ws_columns()) {
        return false;
    }

    if (!isset($cache[$user_id])) {
        $cache[$user_id] = ((int) db_value("SELECT manage_workspace FROM user WHERE user_id = '" . $user_id . "'") === 1);
    }

    return $cache[$user_id];
}

/**
 * Where a talk between the signed-in person and another account opens when
 * both are of the team and the Workspace and direct messages are on: their
 * direct message (workspace.php?direct=N). '' when the chat keeps it.
 *
 * @param int $target_user_id
 * @return string
 */
function pg_chat_direct_url($target_user_id)
{
    if (((int) $target_user_id <= 0) || !defined('USER_ID')) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/access.php');

    return ws_direct_url_for((int) USER_ID, (int) $target_user_id);
}

// ── User presentation helpers ────────────────────────────────────────────

function pg_chat_presence($timestamp)
{
    $timestamp = (int) $timestamp;

    if ($timestamp <= 0) {
        return 'offline';
    }

    $ago = time() - $timestamp;

    if ($ago < 120) {
        return 'online';
    }

    if ($ago < 1200) {
        return 'away';
    }

    return 'offline';
}

// Human-readable "last seen" for away/offline users. Empty for online
// users and for users who never logged in. Relative up to a week, an
// absolute date beyond that; the exact timestamp travels separately for
// tooltips.
function pg_chat_last_seen_label($timestamp)
{
    $timestamp = (int) $timestamp;

    if ($timestamp <= 0 || pg_chat_presence($timestamp) == 'online') {
        return '';
    }

    $ago = time() - $timestamp;

    if ($ago < 3600) {
        $count = max(1, (int) floor($ago / 60));

        return lang(array('string' => '{var:1} minute{suffix:1} ago', 'vars' => $count, 'suffix' => ($count == 1 ? '' : 's')));
    }

    if ($ago < 86400) {
        $count = (int) floor($ago / 3600);

        return lang(array('string' => '{var:1} hour{suffix:1} ago', 'vars' => $count, 'suffix' => ($count == 1 ? '' : 's')));
    }

    if ($ago < 604800) {
        $count = (int) floor($ago / 86400);

        return lang(array('string' => '{var:1} day{suffix:1} ago', 'vars' => $count, 'suffix' => ($count == 1 ? '' : 's')));
    }

    return get_absolute_time(array('timestamp' => $timestamp, 'type' => 'date', 'format' => 'plain_text'));
}

// Whether a viewer is given a person's last seen time (pure): a signed-in
// member (role 3) is not given a staff member's (role <= 2); presence
// (online/away/offline) is still shown.
function pg_chat_last_seen_shown($viewer_role, $peer_role)
{
    return !((int) $viewer_role >= 3 && (int) $peer_role <= 2);
}

// Exact "last seen" timestamp for tooltips (empty when never logged in).
function pg_chat_last_seen_exact($timestamp)
{
    $timestamp = (int) $timestamp;

    return ($timestamp > 0) ? get_absolute_time(array('timestamp' => $timestamp, 'format' => 'plain_text')) : '';
}

function pg_chat_role_label($role)
{
    switch ((int) $role) {
        case 0:
            return lang('Administrator');
        case 1:
            return lang('Designer');
        case 2:
            return lang('Manager');
        default:
            return lang('User');
    }
}

// Avatar source uses the same priority as the dashboard's Whois Online
// widget: contacts.file_id > contacts.image > the letters of the name
// (includes/fn/contacts.php). The files name comes from the LEFT JOIN in the
// query, so there is no extra query per row.
function pg_chat_avatar_src($image, $image_file_id, $image_file_name, $first_name = '', $last_name = '', $username = '', $seed = '', $image_file_timestamp = 0)
{
    // The file's change stamp rides on its address, so a picture saved again
    // under the same name is drawn anew (pg_file_stamped_address()).
    if (((int) $image_file_id > 0) && ($image_file_name != '')) {
        return pg_file_stamped_address(PATH, $image_file_name, $image_file_timestamp);
    }

    if ($image != '') {
        return pg_contact_image_address($image);
    }

    if (function_exists('pg_avatar_for')) {
        return pg_avatar_for($first_name, $last_name, $username, $seed);
    }

    return PATH . SOFTWARE_DIRECTORY . '/assets/images/person1.png';
}

// What a chat person's picture is: their own (photo), the letters of their
// name (contact), or the letters of a login without a name (user), the kinds
// ws_avatar_kind() gives.
function pg_chat_avatar_kind($image, $image_file_id, $image_file_name, $first_name, $last_name)
{
    if ((((int) $image_file_id > 0) && ($image_file_name != '')) || ($image != '')) {
        return 'photo';
    }

    return ((trim((string) $first_name) !== '') || (trim((string) $last_name) !== '')) ? 'contact' : 'user';
}

// $country: the contact's business_country, for the order of the names.
function pg_chat_display_name($first_name, $last_name, $username, $country = '')
{
    $name = pg_person_name($first_name, $last_name, $country);

    if ($name != '') {
        return $name;
    }

    return $username;
}

// User row: everything the chat panel needs in a single query.
// (email_address feeds the offline-operator email notification.)
function pg_chat_user_row($user_id)
{
    return db_item("
        SELECT
            user.user_id AS id,
            user.user_role AS role,
            user.user_username AS username,
            user.user_online_timestamp AS online_timestamp,
            user.user_email AS email_address,
            contacts.id AS contact_id,
            contacts.first_name AS first_name,
            contacts.last_name AS last_name,
            contacts.business_country AS business_country,
            contacts.image AS image,
            contacts.file_id AS image_file_id,
            files.name AS image_file_name,
            files.timestamp AS image_file_timestamp" . (pg_user_has_disabled_at() ? ', user.user_disabled_at' : '') . "
        FROM user
        LEFT JOIN contacts ON contacts.id = user.user_contact
        LEFT JOIN files ON files.id = contacts.file_id
        WHERE user.user_id = '" . e((int) $user_id) . "'");
}

function pg_chat_user_brief($row)
{
    if (!$row) {
        return null;
    }

    $first_name = isset($row['first_name']) ? $row['first_name'] : '';
    $last_name = isset($row['last_name']) ? $row['last_name'] : '';
    $image = isset($row['image']) ? $row['image'] : '';
    $image_file_id = isset($row['image_file_id']) ? $row['image_file_id'] : 0;
    $image_file_name = isset($row['image_file_name']) ? $row['image_file_name'] : '';
    $online_timestamp = isset($row['online_timestamp']) ? $row['online_timestamp'] : 0;
    $last_seen_shown = pg_chat_last_seen_shown(defined('USER_ROLE') ? USER_ROLE : 3, $row['role']);

    return array(
        'id' => (int) $row['id'],
        'name' => pg_chat_display_name($first_name, $last_name, $row['username'], $row['business_country'] ?? ''),
        'username' => $row['username'],
        'role' => (int) $row['role'],
        'role_label' => pg_chat_role_label($row['role']),
        'avatar' => pg_chat_avatar_src($image, $image_file_id, $image_file_name, $first_name, $last_name, $row['username'], $row['id'], $row['image_file_timestamp'] ?? 0),
        'avatar_kind' => pg_chat_avatar_kind($image, $image_file_id, $image_file_name, $first_name, $last_name),
        'initials' => pg_initials($first_name, $last_name, $row['username']),
        'tone' => pg_avatar_tone(pg_initials($first_name, $last_name, $row['username']), $row['id']),
        'presence' => pg_chat_presence($online_timestamp),
        // "Last seen" for away/offline users (empty for online); the exact
        // timestamp feeds the hover tooltip.
        'last_seen' => $last_seen_shown ? pg_chat_last_seen_label($online_timestamp) : '',
        'last_seen_exact' => $last_seen_shown ? pg_chat_last_seen_exact($online_timestamp) : '',
        // Profile links in the panel. Display-only convenience flags — the
        // edit pages re-check on their own — but they mirror the real gates
        // so nobody is handed a link that ends in "Access denied":
        //  - edit_user.php: manager area (role <= 2) AND admin-or-strictly-
        //    higher rank than the target.
        //  - edit_contact.php: staff (role <= 2); role 3 is skipped (its
        //    access depends on contact-group membership).
        'contact_id' => (int) (isset($row['contact_id']) ? $row['contact_id'] : 0),
        'can_edit_user' => (defined('USER_ROLE') && (int) USER_ROLE <= 2
            && ((int) USER_ROLE === 0 || (int) USER_ROLE < (int) $row['role'])),
        'can_edit_contact' => (defined('USER_ROLE') && (int) USER_ROLE <= 2
            && (int) (isset($row['contact_id']) ? $row['contact_id'] : 0) > 0)
    );
}

// ── Online user list ─────────────────────────────────────────────────────

// Staff (role <= 2) sees everyone; role 3 sees staff only — the list-side
// counterpart of the pairing rule. Ordered by most recently active; the
// LIMIT is fixed, so query cost stays constant as the table grows.
function pg_chat_online_users()
{
    $where = "user.user_id != '" . e((int) USER_ID) . "'";

    if (pg_chat_viewer_in_directs()) {
        // A person of the team talks with the team in direct messages: the
        // chat lists only the accounts outside it (ws_team_condition()).
        $where .= " AND NOT ((user.user_role < 3 OR user.manage_workspace = 1)
            AND user.user_id NOT IN (SELECT user_id FROM ws_profiles WHERE excluded = 1))";

        if ((int) USER_ROLE >= 3) {
            $where .= " AND user.user_role <= 2";
        }
    } elseif ((int) USER_ROLE >= 3) {
        // A team member also sees the other team members, the list-side
        // counterpart of the widened pairing rule.
        $where .= pg_chat_is_team_member((int) USER_ID)
            ? " AND (user.user_role <= 2 OR user.manage_workspace = 1)"
            : " AND user.user_role <= 2";
    }

    $rows = db_items("
        SELECT
            user.user_id AS id,
            user.user_role AS role,
            user.user_username AS username,
            user.user_online_timestamp AS online_timestamp,
            contacts.id AS contact_id,
            contacts.first_name AS first_name,
            contacts.last_name AS last_name,
            contacts.business_country AS business_country,
            contacts.image AS image,
            contacts.file_id AS image_file_id,
            files.name AS image_file_name,
            files.timestamp AS image_file_timestamp
        FROM user
        LEFT JOIN contacts ON contacts.id = user.user_contact
        LEFT JOIN files ON files.id = contacts.file_id
        WHERE " . $where . "
        ORDER BY user.user_online_timestamp DESC
        LIMIT 100");

    $users = array();

    foreach ($rows as $row) {
        $users[] = pg_chat_user_brief($row);
    }

    return $users;
}

// ── Conversation helpers ─────────────────────────────────────────────────

function pg_chat_conversation($conversation_id)
{
    return db_item("SELECT * FROM chat_conversations WHERE id = '" . e((int) $conversation_id) . "'");
}

// The user's side in a conversation: 'initiator' | 'target' | false.
// In the site channel, role 0 administrators count as the operator (target)
// side so they can see and answer site conversations.
function pg_chat_side($conversation, $user_id)
{
    $user_id = (int) $user_id;

    if ($user_id > 0 && (int) $conversation['initiator_user_id'] === $user_id) {
        return 'initiator';
    }

    if ($user_id > 0 && (int) $conversation['target_user_id'] === $user_id) {
        return 'target';
    }

    if ($conversation['channel'] == 'site' && defined('USER_ROLE') && (int) USER_ROLE === 0) {
        return 'target';
    }

    return false;
}

// Close/delete authority is hierarchical: it always belongs to the higher
// rank. In the backend channel the rule is one line: I have authority when
// my role is LOWER than or EQUAL to the peer's (0 is highest) — between
// admin and manager only the admin, between equal roles both sides. Role 3
// never has authority. In the site channel the staff side (operator +
// role 0) has it.
function pg_chat_can_manage($conversation)
{
    if (!defined('USER_ROLE') || (int) USER_ROLE > 2) {
        return false;
    }

    if ($conversation['channel'] != 'backend') {
        return true;
    }

    if ((int) USER_ROLE === 0) {
        return true;
    }

    $peer_role = db_value("SELECT user_role FROM user WHERE user_id = '" . e(pg_chat_peer_id($conversation, (int) USER_ID)) . "'");

    if ($peer_role === null) {
        return true;
    }

    return ((int) USER_ROLE <= (int) $peer_role);
}

// Who the person on the other side is, as a brief - or null when there is
// nobody to name.
//
// A site conversation used to have a peer only for the staff side, because
// the other side was an anonymous visitor. Since a signed-in member now
// reads their own site conversations in the same window, the initiator of
// one has a peer as well: the operator it was addressed to. Without this the
// member is shown their OWN name and their OWN address as the party they are
// talking to.
function pg_chat_conversation_peer($conversation, $user_id, $side)
{
    if ($conversation['channel'] == 'backend' || $side == 'initiator') {
        return pg_chat_user_brief(pg_chat_user_row(pg_chat_peer_id($conversation, $user_id)));
    }

    return null;
}

// The peer's user id (backend channel).
function pg_chat_peer_id($conversation, $user_id)
{
    if ((int) $conversation['initiator_user_id'] === (int) $user_id) {
        return (int) $conversation['target_user_id'];
    }

    return (int) $conversation['initiator_user_id'];
}

function pg_chat_message_payload($row)
{
    return array(
        'id' => (int) $row['id'],
        'sender_kind' => $row['sender_kind'],
        'sender_user_id' => (int) $row['sender_user_id'],
        'body' => pg_chat_line_text($row),
        'created_at' => (int) $row['created_at'],
        'attachment' => pg_chat_attachment_payload($row)
    );
}

// The lines of a conversation for the panel's window. On the staff side of a
// site chat several people answer, so a colleague's line carries the name of
// the person who wrote it; the customer's side is told no names.
function pg_chat_messages_payload($messages, $conversation, $side)
{
    $items = array();
    $names = array();

    foreach ($messages as $message) {
        $item = pg_chat_message_payload($message);

        if (pg_chat_line_of_colleague($message, $conversation, $side, (int) USER_ID)) {
            $user_id = (int) $message['sender_user_id'];

            if (!isset($names[$user_id])) {
                $row = pg_chat_user_row($user_id);
                $names[$user_id] = $row ? pg_chat_display_name($row['first_name'], $row['last_name'], $row['username'], $row['business_country']) : lang('Team');
            }

            $item['sender_name'] = $names[$user_id];
        }

        $items[] = $item;
    }

    return $items;
}

// Was this line of a site chat written by another person of the staff than
// the viewer, who is on the staff side? Pure.
function pg_chat_line_of_colleague($message, $conversation, $side, $user_id)
{
    return ($conversation['channel'] == 'site')
        && ($side === 'target')
        && ($message['sender_kind'] == 'user')
        && ((int) $message['sender_user_id'] !== (int) $user_id)
        && ((int) $message['sender_user_id'] !== (int) $conversation['initiator_user_id']);
}

// The two sentences the chat itself writes into a conversation. They are
// stored in English and read in the reader's language: the staff member who
// closes a chat and the visitor who reads it may use different ones. A line
// written before is stored in one language and shown as it is.
function pg_chat_own_line($body)
{
    switch ((string) $body) {
        case 'Conversation closed.':
            return lang('Conversation closed.');

        case 'We are offline right now. Leave a message and we will get back to you.':
            return lang('We are offline right now. Leave a message and we will get back to you.');
    }

    return (string) $body;
}

// A chat_messages row's text for the reader.
function pg_chat_line_text($row)
{
    return ($row['sender_kind'] == 'system') ? pg_chat_own_line($row['body']) : $row['body'];
}

// Conversation + peer + latest messages: one response on window open.
function pg_chat_conversation_payload($conversation, $with_messages = true)
{
    $me = (int) USER_ID;
    $side = pg_chat_side($conversation, $me);

    $peer = pg_chat_conversation_peer($conversation, $me, $side);

    $my_read_column = ($side == 'initiator') ? 'initiator_last_read_id' : 'target_last_read_id';
    $peer_read_column = ($side == 'initiator') ? 'target_last_read_id' : 'initiator_last_read_id';

    $payload = array(
        'id' => (int) $conversation['id'],
        'channel' => $conversation['channel'],
        'status' => $conversation['status'],
        'side' => $side,
        'peer' => $peer,
        'party_name' => $conversation['party_name'],
        // Visitor IP for the panel header: the staff side of a site
        // conversation only. The member reading their own conversation has
        // no use for their own address.
        'ip_address' => (($conversation['channel'] == 'site' && $side != 'initiator') ? (string) $conversation['ip_address'] : ''),
        'last_message_id' => (int) $conversation['last_message_id'],
        'last_message_at' => (int) $conversation['last_message_at'],
        'last_message_preview' => ($conversation['status'] == 'closed') ? pg_chat_own_line($conversation['last_message_preview']) : $conversation['last_message_preview'],
        'unread' => ((int) $conversation['last_message_id'] > (int) $conversation[$my_read_column]),
        // Delivered/seen ticks: the peer's read cursor. Compared against my
        // own message ids — once the cursor passes an id, it is "seen".
        'peer_read_id' => (int) $conversation[$peer_read_column],
        // can_manage only decides whether the UI shows the buttons; the real
        // check is repeated server-side on every action (rendering is never
        // an authority check).
        'can_manage' => pg_chat_can_manage($conversation)
    );

    if ($with_messages) {
        $select = pg_chat_message_select();

        $messages = db_items("
            SELECT chat_messages.id, chat_messages.sender_kind, chat_messages.sender_user_id, chat_messages.body, chat_messages.created_at" . $select['cols'] . "
            FROM chat_messages" . $select['join'] . "
            WHERE chat_messages.conversation_id = '" . e((int) $conversation['id']) . "'
            ORDER BY chat_messages.id DESC
            LIMIT 50");

        $messages = array_reverse($messages);

        $payload['messages'] = pg_chat_messages_payload($messages, $conversation, $side);
    }

    return $payload;
}

// ── Opening a conversation (backend) ─────────────────────────────────────

// Finds the open conversation for a pair regardless of direction (null when
// none). Both chat_open and the first message (pg_chat_send) use it — a
// single finder exists so the two paths can never reach different results.
function pg_chat_find_open_backend_conversation($user_a, $user_b)
{
    $user_a = (int) $user_a;
    $user_b = (int) $user_b;

    $conversation = db_item("
        SELECT * FROM chat_conversations
        WHERE channel = 'backend'
            AND status = 'open'
            AND (
                (initiator_user_id = '" . e($user_a) . "' AND target_user_id = '" . e($user_b) . "')
                OR (initiator_user_id = '" . e($user_b) . "' AND target_user_id = '" . e($user_a) . "')
            )
        ORDER BY id DESC
        LIMIT 1");

    return $conversation ? $conversation : null;
}

function pg_chat_open_backend_conversation($target_user_id)
{
    $me = (int) USER_ID;
    $target_user_id = (int) $target_user_id;

    if ($target_user_id <= 0 || $target_user_id === $me) {
        return array('status' => 'error', 'message' => lang('You cannot chat with this user.'));
    }

    $target = pg_chat_user_row($target_user_id);

    if (!$target) {
        return array('status' => 'error', 'message' => lang('You cannot chat with this user.'));
    }

    // Pairing rule at open time; it is verified again on every send.
    if (!pg_chat_can_pair(USER_ROLE, $target['role'], USER_ID, $target_user_id)) {
        return array('status' => 'error', 'message' => lang('You cannot chat with this user.'));
    }

    // A single open conversation per pair, regardless of direction.
    $existing = pg_chat_find_open_backend_conversation($me, $target_user_id);

    if ($existing) {
        return array('status' => 'success', 'data' => pg_chat_conversation_payload($existing));
    }

    // The conversation row is created on the FIRST MESSAGE (pg_chat_send).
    // Clicking a user and leaving without typing leaves no empty
    // conversation behind — the draft lives only in the client (id = 0)
    // and never appears in any list.
    return array('status' => 'success', 'data' => array(
        'id' => 0,
        'draft' => true,
        'channel' => 'backend',
        'status' => 'open',
        'side' => 'initiator',
        'peer' => pg_chat_user_brief($target),
        'party_name' => '',
        'last_message_id' => 0,
        'last_message_at' => 0,
        'last_message_preview' => '',
        'unread' => false,
        'can_manage' => ((int) USER_ROLE === 0 || ((int) USER_ROLE <= 2 && (int) USER_ROLE <= (int) $target['role'])),
        'messages' => array()
    ));
}

// ── Sending messages ─────────────────────────────────────────────────────

// Session-based rate limit: at most 30 messages per 60 seconds. The counter
// itself lives in the session; no extra database writes.
function pg_chat_rate_limited()
{
    $now = time();

    if (!isset($_SESSION['chat']['send_times']) || !is_array($_SESSION['chat']['send_times'])) {
        $_SESSION['chat']['send_times'] = array();
    }

    $recent = array();

    foreach ($_SESSION['chat']['send_times'] as $timestamp) {
        if (($now - (int) $timestamp) < 60) {
            $recent[] = (int) $timestamp;
        }
    }

    $_SESSION['chat']['send_times'] = $recent;

    if (count($recent) >= 30) {
        return true;
    }

    $_SESSION['chat']['send_times'][] = $now;

    return false;
}

// The longest message body, in characters; the panel's composer gets the
// same value as its maxlength.
function pg_chat_max_length()
{
    return 2000;
}

// Trims a message body and checks it: anything but a string or a number
// (an array from a crafted request) counts as empty. Returns the trimmed
// body and an error message, '' when the body is fine.
function pg_chat_check_body($body)
{
    if (!is_string($body) && !is_int($body) && !is_float($body)) {
        $body = '';
    }

    $body = trim((string) $body);

    if ($body === '') {
        return array('body' => '', 'error' => lang('Message is empty.'));
    }

    if (mb_strlen($body) > pg_chat_max_length()) {
        return array('body' => $body, 'error' => lang(array('string' => 'Message is too long. The limit is {var:1} characters.', 'vars' => pg_chat_max_length())));
    }

    return array('body' => $body, 'error' => '');
}

function pg_chat_send($conversation_id, $body, $target_user_id = 0)
{
    $me = (int) USER_ID;
    $conversation_id = (int) $conversation_id;

    // The body and the rate limit are checked before anything is written,
    // so a refused first message leaves no conversation row behind.
    $checked = pg_chat_check_body($body);

    if ($checked['error'] !== '') {
        return array('status' => 'error', 'message' => $checked['error']);
    }

    $body = $checked['body'];

    if (pg_chat_rate_limited()) {
        return array('status' => 'error', 'message' => lang('You are sending messages too quickly. Please wait a moment.'));
    }

    // First message coming from a draft: the conversation row is created
    // only now (chat_open writes no row, so empty conversations are never
    // born). The existing open conversation is looked up first so two tabs
    // sending their first message at the same time cannot create duplicate
    // rows — the same finder as chat_open is used.
    if ($conversation_id <= 0) {
        $target_user_id = (int) $target_user_id;

        if ($target_user_id <= 0 || $target_user_id === $me) {
            return array('status' => 'error', 'message' => lang('You cannot chat with this user.'));
        }

        $target = pg_chat_user_row($target_user_id);

        if (!$target || !pg_chat_can_pair(USER_ROLE, $target['role'], USER_ID, $target_user_id)) {
            return array('status' => 'error', 'message' => lang('You cannot chat with this user.'));
        }

        $conversation = pg_chat_find_open_backend_conversation($me, $target_user_id);

        if (!$conversation) {
            db("INSERT INTO chat_conversations
                    (channel, status, initiator_user_id, target_user_id, created_at)
                VALUES
                    ('backend', 'open', '" . e($me) . "', '" . e($target_user_id) . "', '" . e(time()) . "')");

            $conversation = pg_chat_conversation(mysqli_insert_id(db::$con));
        }
    } else {
        $conversation = pg_chat_conversation($conversation_id);
    }

    if (!$conversation) {
        return array('status' => 'error', 'message' => lang('Conversation not found.'));
    }

    $side = pg_chat_side($conversation, $me);

    // Non-participants must not even learn the conversation exists: same
    // "not found".
    if (!$side) {
        return array('status' => 'error', 'message' => lang('Conversation not found.'));
    }

    if ($conversation['status'] != 'open') {
        return array('status' => 'error', 'message' => lang('This conversation is closed.'));
    }

    // The pairing rule is re-verified on every message — roles may have
    // changed after the conversation was opened. Hiding in the UI is not an
    // authority check.
    if ($conversation['channel'] == 'backend') {
        $peer_role = db_value("SELECT user_role FROM user WHERE user_id = '" . e(pg_chat_peer_id($conversation, $me)) . "'");

        if ($peer_role === null || !pg_chat_can_pair(USER_ROLE, $peer_role, USER_ID, pg_chat_peer_id($conversation, $me))) {
            return array('status' => 'error', 'message' => lang('You cannot chat with this user.'));
        }
    }

    $now = time();

    db("INSERT INTO chat_messages
            (conversation_id, sender_kind, sender_user_id, body, created_at)
        VALUES
            ('" . e((int) $conversation['id']) . "', 'user', '" . e($me) . "', '" . e($body) . "', '" . e($now) . "')");

    $message_id = mysqli_insert_id(db::$con);

    // The summary is kept on the conversation so the list screen never has
    // to touch the message table.
    $preview = mb_substr(str_replace(array("\r", "\n"), ' ', $body), 0, 120);

    $my_read_column = ($side == 'initiator') ? 'initiator_last_read_id' : 'target_last_read_id';
    $my_seen_column = ($side == 'initiator') ? 'initiator_last_seen' : 'target_last_seen';

    db("UPDATE chat_conversations SET
            last_message_id = '" . e($message_id) . "',
            last_message_at = '" . e($now) . "',
            last_message_preview = '" . e($preview) . "',
            " . $my_read_column . " = '" . e($message_id) . "',
            " . $my_seen_column . " = '" . e($now) . "'
        WHERE id = '" . e((int) $conversation['id']) . "'");

    pg_chat_push_peer($conversation, $message_id, $me);

    return array('status' => 'success', 'data' => array(
        'id' => (int) $message_id,
        'conversation_id' => (int) $conversation['id'],
        'sender_kind' => 'user',
        'sender_user_id' => $me,
        'body' => $body,
        'created_at' => $now
    ));
}

// ── Poll ─────────────────────────────────────────────────────────────────

function pg_chat_poll($conversation_id, $since_id, $mark_read, $typing = false)
{
    $conversation = pg_chat_conversation($conversation_id);

    if (!$conversation) {
        // The peer may have deleted the conversation; the UI uses this
        // response to end the window gracefully.
        return array('status' => 'error', 'code' => 'gone', 'message' => lang('Conversation not found.'));
    }

    $me = (int) USER_ID;
    $side = pg_chat_side($conversation, $me);

    if (!$side) {
        return array('status' => 'error', 'code' => 'gone', 'message' => lang('Conversation not found.'));
    }

    $since_id = (int) $since_id;

    if ($since_id > 0) {
        $select = pg_chat_message_select();

        $messages = db_items("
            SELECT chat_messages.id, chat_messages.sender_kind, chat_messages.sender_user_id, chat_messages.body, chat_messages.created_at" . $select['cols'] . "
            FROM chat_messages" . $select['join'] . "
            WHERE chat_messages.conversation_id = '" . e((int) $conversation['id']) . "'
                AND chat_messages.id > '" . e($since_id) . "'
            ORDER BY chat_messages.id ASC
            LIMIT 100");
    } else {
        $select = pg_chat_message_select();

        $messages = db_items("
            SELECT chat_messages.id, chat_messages.sender_kind, chat_messages.sender_user_id, chat_messages.body, chat_messages.created_at" . $select['cols'] . "
            FROM chat_messages" . $select['join'] . "
            WHERE chat_messages.conversation_id = '" . e((int) $conversation['id']) . "'
            ORDER BY chat_messages.id DESC
            LIMIT 50");

        $messages = array_reverse($messages);
    }

    $items = pg_chat_messages_payload($messages, $conversation, $side);

    // Presence is written at most once per 30 seconds, not on every poll
    // (never write on every request). With the condition inside the WHERE,
    // no separate query is needed to read the old value.
    $now = time();
    $my_seen_column = ($side == 'initiator') ? 'initiator_last_seen' : 'target_last_seen';

    db("UPDATE chat_conversations SET " . $my_seen_column . " = '" . e($now) . "'
        WHERE id = '" . e((int) $conversation['id']) . "'
            AND ('" . e($now) . "' - " . $my_seen_column . ") > 30");

    // When this session last had the talk open, so that a colleague in the
    // same site chat can be told from the viewer (pg_chat_in_use()).
    if (($now - (int) ($_SESSION['software']['chat_open_at'][(int) $conversation['id']] ?? 0)) > 20) {
        $open_at = array_filter((array) ($_SESSION['software']['chat_open_at'] ?? array()), function ($at) use ($now) {
            return ($now - (int) $at) < 300;
        });
        $open_at[(int) $conversation['id']] = $now;
        $_SESSION['software']['chat_open_at'] = $open_at;
    }

    // The client requests mark_read when the window is open and focused;
    // the cursor only moves forward.
    if ($mark_read) {
        $my_read_column = ($side == 'initiator') ? 'initiator_last_read_id' : 'target_last_read_id';

        db("UPDATE chat_conversations SET " . $my_read_column . " = last_message_id
            WHERE id = '" . e((int) $conversation['id']) . "'
                AND last_message_id > " . $my_read_column);
    }

    // The typing signal is not a separate request; it piggybacks on the
    // poll. Columns arrive with 2026.4.3 — silently skipped on installs
    // that have not upgraded.
    $peer_typing = false;

    if (pg_chat_typing_ready()) {
        $my_typing_column = ($side == 'initiator') ? 'initiator_typing_until' : 'target_typing_until';
        $peer_typing_column = ($side == 'initiator') ? 'target_typing_until' : 'initiator_typing_until';

        if ($typing) {
            // 8-second window; not rewritten while the column is still fresh
            // (beyond now+5) — keeps the write count low.
            db("UPDATE chat_conversations SET " . $my_typing_column . " = '" . e($now + 8) . "'
                WHERE id = '" . e((int) $conversation['id']) . "'
                    AND " . $my_typing_column . " < '" . e($now + 5) . "'");
        } else {
            db("UPDATE chat_conversations SET " . $my_typing_column . " = 0
                WHERE id = '" . e((int) $conversation['id']) . "'
                    AND " . $my_typing_column . " > '" . e($now) . "'");
        }

        $peer_typing = (isset($conversation[$peer_typing_column]) && (int) $conversation[$peer_typing_column] > $now);
    }

    $peer = pg_chat_conversation_peer($conversation, $me, $side);

    // Delivered/seen ticks: the peer's read cursor. The row was read at the
    // start of the poll, so it can be at most one round stale — the cursor
    // only moves forward, so the client merges with Math.max.
    $peer_read_column = ($side == 'initiator') ? 'target_last_read_id' : 'initiator_last_read_id';

    return array('status' => 'success', 'data' => array(
        'status' => $conversation['status'],
        'messages' => $items,
        'peer' => $peer,
        'peer_typing' => $peer_typing,
        'peer_read_id' => (int) $conversation[$peer_read_column]
    ));
}

// ── Unread summary ───────────────────────────────────────────────────────

// The badge only needs "open conversations containing unread messages". A
// single OR query could not use an index, so two indexed queries are summed.
function pg_chat_unread_total()
{
    $me = (int) USER_ID;

    $as_target = (int) db_value("
        SELECT COUNT(*) FROM chat_conversations
        WHERE target_user_id = '" . e($me) . "'
            AND status = 'open'
            AND last_message_id > target_last_read_id");

    $as_initiator = (int) db_value("
        SELECT COUNT(*) FROM chat_conversations
        WHERE initiator_user_id = '" . e($me) . "'
            AND status = 'open'
            AND last_message_id > initiator_last_read_id");

    return $as_target + $as_initiator;
}

// ── Conversation list ────────────────────────────────────────────────────

function pg_chat_conversation_list()
{
    $me = (int) USER_ID;

    $where = "((c.initiator_user_id = '" . e($me) . "') OR (c.target_user_id = '" . e($me) . "'))";

    // Role 0 administrators see every conversation in the site channel.
    if ((int) USER_ROLE === 0) {
        $where = "(" . $where . " OR (c.channel = 'site'))";
    }

    // The fifty newest, and whoever waits: an open chat with a line the
    // viewer has not read stays listed however many newer ones came in, as
    // the badge counts it too (pg_chat_unread_total()). A day of junk chats
    // pushed a real visitor's off the list.
    $newest_ids = array_map('intval', (array) db_values("
        SELECT c.id
        FROM chat_conversations c
        WHERE " . $where . "
            AND c.last_message_id > 0
        ORDER BY c.last_message_at DESC, c.id DESC
        LIMIT 50"));

    if (!$newest_ids) {
        return array();
    }

    $rows = db_items("
        SELECT
            c.id, c.channel, c.status,
            c.initiator_user_id, c.target_user_id, c.party_name, c.party_email, c.ip_address, c.page_url,
            c.last_message_id, c.last_message_at, c.last_message_preview,
            c.initiator_last_read_id, c.target_last_read_id,
            u.user_id AS peer_id,
            u.user_role AS peer_role,
            u.user_username AS peer_username,
            u.user_online_timestamp AS peer_online_timestamp,
            contacts.id AS peer_contact_id,
            contacts.first_name AS first_name,
            contacts.last_name AS last_name,
            contacts.business_country AS business_country,
            contacts.image AS image,
            contacts.file_id AS image_file_id,
            files.name AS image_file_name,
            files.timestamp AS image_file_timestamp,
            op.user_username AS operator_username
        FROM chat_conversations c
        LEFT JOIN user u ON u.user_id = IF(c.initiator_user_id = '" . e($me) . "', c.target_user_id, c.initiator_user_id)
        LEFT JOIN contacts ON contacts.id = u.user_contact
        LEFT JOIN files ON files.id = contacts.file_id
        LEFT JOIN user op ON op.user_id = c.target_user_id
        WHERE " . $where . "
            AND c.last_message_id > 0
            AND (
                c.id IN (" . implode(',', $newest_ids) . ")
                OR ((c.status = 'open') AND (c.last_message_id > IF(c.initiator_user_id = '" . e($me) . "', c.initiator_last_read_id, c.target_last_read_id)))
            )
        ORDER BY c.last_message_at DESC, c.id DESC
        LIMIT 500");

    $conversations = array();

    foreach ($rows as $row) {
        $side = ((int) $row['initiator_user_id'] === $me) ? 'initiator' : 'target';
        $my_read = ($side == 'initiator') ? $row['initiator_last_read_id'] : $row['target_last_read_id'];

        // A site conversation the viewer STARTED is read from the other
        // end: the peer is the operator, exactly as in the window. Only the
        // staff side sees a visitor here.
        if ($row['channel'] == 'site' && ($side != 'initiator' || $row['peer_id'] === null)) {
            $title = ($row['party_name'] != '') ? $row['party_name'] : lang('Visitor') . ' #' . (int) $row['id'];
            $peer = null;
        } else {
            $first_name = isset($row['first_name']) ? $row['first_name'] : '';
            $last_name = isset($row['last_name']) ? $row['last_name'] : '';
            $last_seen_shown = pg_chat_last_seen_shown(USER_ROLE, $row['peer_role']);

            $peer = array(
                'id' => (int) $row['peer_id'],
                'name' => pg_chat_display_name($first_name, $last_name, $row['peer_username'], $row['business_country'] ?? ''),
                'username' => (string) $row['peer_username'],
                'role' => (int) $row['peer_role'],
                'role_label' => pg_chat_role_label($row['peer_role']),
                'avatar' => pg_chat_avatar_src(
                    isset($row['image']) ? $row['image'] : '',
                    isset($row['image_file_id']) ? $row['image_file_id'] : 0,
                    isset($row['image_file_name']) ? $row['image_file_name'] : '',
                    $first_name,
                    $last_name,
                    $row['peer_username'],
                    $row['peer_id'],
                    $row['image_file_timestamp'] ?? 0
                ),
                'avatar_kind' => pg_chat_avatar_kind(isset($row['image']) ? $row['image'] : '', isset($row['image_file_id']) ? $row['image_file_id'] : 0, isset($row['image_file_name']) ? $row['image_file_name'] : '', $first_name, $last_name),
                'initials' => pg_initials($first_name, $last_name, $row['peer_username']),
                'tone' => pg_avatar_tone(pg_initials($first_name, $last_name, $row['peer_username']), $row['peer_id']),
                'presence' => pg_chat_presence($row['peer_online_timestamp']),
                'last_seen' => $last_seen_shown ? pg_chat_last_seen_label($row['peer_online_timestamp']) : '',
                'last_seen_exact' => $last_seen_shown ? pg_chat_last_seen_exact($row['peer_online_timestamp']) : '',
                // Same profile-link gates as pg_chat_user_brief.
                'contact_id' => (int) (isset($row['peer_contact_id']) ? $row['peer_contact_id'] : 0),
                'can_edit_user' => ((int) USER_ROLE <= 2
                    && ((int) USER_ROLE === 0 || (int) USER_ROLE < (int) $row['peer_role'])),
                'can_edit_contact' => ((int) USER_ROLE <= 2
                    && (int) (isset($row['peer_contact_id']) ? $row['peer_contact_id'] : 0) > 0)
            );

            $title = $peer['name'];
        }

        $conversations[] = array(
            'id' => (int) $row['id'],
            'channel' => $row['channel'],
            'status' => $row['status'],
            'title' => $title,
            'peer' => $peer,
            // Visitor IP, shown to staff in the conversation header. Site
            // channel only — backend peers are logged-in users, not
            // visitors. Captured once at conversation creation
            // (waf_client_ip, real address behind CDN/proxy).
            'ip_address' => (($row['channel'] == 'site' && $side != 'initiator') ? (string) $row['ip_address'] : ''),
            // Visitor context for the header: email under the name, the
            // page the chat was started from in the hover tooltip.
            'party_email' => (($row['channel'] == 'site' && $side != 'initiator') ? (string) $row['party_email'] : ''),
            'page_url' => (($row['channel'] == 'site' && $side != 'initiator') ? (string) $row['page_url'] : ''),
            // Which operator a site conversation was addressed to. Since
            // role 0 sees all site conversations, this is carried explicitly
            // so another operator's conversation never looks like it was
            // addressed to the viewer.
            'operator' => (($row['channel'] == 'site') ? array(
                'id' => (int) $row['target_user_id'],
                'username' => (string) $row['operator_username']
            ) : null),
            // Hierarchical authority: only drives button visibility in the
            // window opened from this row (server actions verify on their
            // own).
            'can_manage' => (($row['channel'] == 'site')
                ? ((int) USER_ROLE <= 2)
                : ((int) USER_ROLE === 0 || ((int) USER_ROLE <= 2 && $row['peer_role'] !== null && (int) USER_ROLE <= (int) $row['peer_role']))),
            'preview' => ($row['status'] == 'closed') ? pg_chat_own_line($row['last_message_preview']) : $row['last_message_preview'],
            // The last line the list shows: a picked conversation with a
            // later one is left out (pg_chat_left_out()).
            'last_message_id' => (int) $row['last_message_id'],
            'last_message_at' => (int) $row['last_message_at'],
            'unread' => ((int) $row['last_message_id'] > (int) $my_read)
        );
    }

    return $conversations;
}

// ── Closing / deleting ───────────────────────────────────────────────────

// How many conversations one request takes (the list's own limit), and how
// long it works before it hands the rest back: under any server's time
// limit, so the browser asks again instead of losing the answer.
if (!defined('PG_CHAT_MANY_LIMIT')) {
    define('PG_CHAT_MANY_LIMIT', 500);
}

if (!defined('PG_CHAT_MANY_SECONDS')) {
    define('PG_CHAT_MANY_SECONDS', 10);
}

/**
 * Whether somebody other than the viewer is in the conversation now: the
 * other side had it open in the last minute (the window's poll writes it at
 * most every 30 seconds), either side is typing, or, in a site chat several
 * administrators can answer, a colleague had it open. The staff side has one
 * cursor, so a colleague shows only as an opening later than the viewer's
 * own. Pure.
 *
 * @param array  $conversation chat_conversations row
 * @param string $side         the viewer's side, pg_chat_side()
 * @param int    $now
 * @param int    $mine         when the viewer last had it open, 0 for never
 * @return bool
 */
function pg_chat_in_use($conversation, $side, $now, $mine = 0)
{
    $my = ($side === 'initiator') ? 'initiator' : 'target';
    $other = ($side === 'initiator') ? 'target' : 'initiator';

    if (((int) ($conversation['initiator_typing_until'] ?? 0) > $now) || ((int) ($conversation['target_typing_until'] ?? 0) > $now)) {
        return true;
    }

    if (($now - (int) ($conversation[$other . '_last_seen'] ?? 0)) <= 60) {
        return true;
    }

    if (($conversation['channel'] !== 'site') || ($my !== 'target')) {
        return false;
    }

    $seen = (int) ($conversation['target_last_seen'] ?? 0);

    // The viewer's own mark is up to 20 seconds older than the row's.
    return (($now - $seen) <= 60) && (($seen - (int) $mine) > 25);
}

/**
 * Why a conversation picked in a list is left alone: 'new' when somebody
 * wrote after the line the list showed, 'present' when somebody is in it
 * now, '' when it may go. Asked inside the transaction that holds its row;
 * the lines are read with a lock too, so none is added until it ends.
 *
 * @param array  $conversation chat_conversations row, locked
 * @param string $side
 * @param int    $seen_id      the last line's id when the list was drawn
 * @return string
 */
function pg_chat_left_out($conversation, $side, $seen_id)
{
    $new_id = (int) db_value("
        SELECT id FROM chat_messages
        WHERE conversation_id = '" . e((int) $conversation['id']) . "'
            AND id > '" . e((int) $seen_id) . "'
            AND sender_kind <> 'system'
        ORDER BY id
        LIMIT 1
        FOR UPDATE");

    if ($new_id > 0) {
        return 'new';
    }

    $mine = (int) ($_SESSION['software']['chat_open_at'][(int) $conversation['id']] ?? 0);

    return pg_chat_in_use($conversation, $side, time(), $mine) ? 'present' : '';
}

// The conversation's row, held until the transaction ends. Null when it is
// gone.
function pg_chat_conversation_locked($conversation_id)
{
    $conversation = db_item("SELECT * FROM chat_conversations WHERE id = '" . e((int) $conversation_id) . "' FOR UPDATE");

    return $conversation ? $conversation : null;
}

// The answer for a conversation left as it was, its transaction ended.
function pg_chat_left_answer($code)
{
    db("ROLLBACK");

    return array('status' => 'error', 'code' => $code, 'message' => ($code === 'gone')
        ? lang('Conversation not found.')
        : (($code === 'new') ? lang('A new message came in.') : lang('Somebody is in the conversation now.')));
}

/**
 * Closes or deletes the conversations picked in the list, each through
 * pg_chat_close() / pg_chat_delete(): its own rights, its own transaction.
 * One that cannot take it never ends the run. When the time is up the rest
 * is handed back, so a long list ends on a slow server too; a run cut short
 * goes on when it is asked again.
 *
 * @param string $kind  'close' | 'delete'
 * @param mixed  $items [[id, seen], …]: seen is the last line's id the list
 *                      showed
 * @return array data: done ids; left ids by reason (present, new, denied,
 *               closed, gone); rest ids not reached
 */
function pg_chat_many($kind, $items)
{
    $picked = array();

    foreach ((is_array($items) ? $items : array()) as $item) {
        $id = is_array($item) ? (int) ($item['id'] ?? 0) : 0;

        if ($id > 0) {
            $picked[$id] = (int) ($item['seen'] ?? 0);
        }
    }

    if (!$picked) {
        return array('status' => 'error', 'message' => lang('Please select at least one item.'));
    }

    if (count($picked) > PG_CHAT_MANY_LIMIT) {
        return array('status' => 'error', 'message' => lang(array('string' => 'At most {var:1} conversations can be picked at once.', 'vars' => array(PG_CHAT_MANY_LIMIT))));
    }

    // The run reads the session and writes nothing to it: the open talk and
    // the other panels need not wait for its end.
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $until = microtime(true) + PG_CHAT_MANY_SECONDS;
    $done = array();
    $left = array('present' => array(), 'new' => array(), 'denied' => array(), 'closed' => array(), 'gone' => array());
    $rest = array();

    foreach ($picked as $id => $seen) {
        // The first one is always taken, so asking again always gets on.
        if (($done || array_filter($left)) && (microtime(true) >= $until)) {
            $rest[] = $id;
            continue;
        }

        $answer = ($kind === 'delete') ? pg_chat_delete($id, $seen) : pg_chat_close($id, $seen);

        if ($answer['status'] !== 'success') {
            $left[isset($answer['code'], $left[$answer['code']]) ? $answer['code'] : 'denied'][] = $id;
        } elseif (!empty($answer['data']['already'])) {
            $left['closed'][] = $id;
        } else {
            $done[] = $id;
        }
    }

    return array('status' => 'success', 'data' => array('done' => $done, 'left' => $left, 'rest' => $rest));
}

// Closing: the staff side of the conversation (role <= 2). Role 3 cannot
// close. $seen_id comes with a conversation picked in the list: the last
// line it showed (pg_chat_left_out()); null for the talk that is open.
function pg_chat_close($conversation_id, $seen_id = null)
{
    $conversation = pg_chat_conversation($conversation_id);

    if (!$conversation) {
        return array('status' => 'error', 'code' => 'gone', 'message' => lang('Conversation not found.'));
    }

    $me = (int) USER_ID;
    $side = pg_chat_side($conversation, $me);

    // Hierarchy: closing authority belongs to the higher (or equal) role.
    if (!$side || !pg_chat_can_manage($conversation)) {
        return array('status' => 'error', 'code' => 'denied', 'message' => lang('Access denied'));
    }

    if ($conversation['status'] == 'closed') {
        return array('status' => 'success', 'data' => array('closed' => true, 'already' => true));
    }

    $now = time();

    // The status, the closing line and the cursors change together, on the
    // row as it is once held.
    db("START TRANSACTION");

    $conversation = pg_chat_conversation_locked($conversation['id']);

    if (!$conversation) {
        return pg_chat_left_answer('gone');
    }

    $left_out = (($seen_id !== null) && ($conversation['status'] == 'open')) ? pg_chat_left_out($conversation, $side, $seen_id) : '';

    if ($left_out !== '') {
        return pg_chat_left_answer($left_out);
    }

    // The status flips only while the row is still open, so of two staff
    // closing the same chat at once only one writes the closing line; the
    // other finds it closed and answers as for a closed chat.
    db("UPDATE chat_conversations SET
            status = 'closed',
            closed_at = '" . e($now) . "',
            closed_by = '" . e($me) . "'
        WHERE id = '" . e((int) $conversation['id']) . "'
            AND status = 'open'");

    if (mysqli_affected_rows(db::$con) !== 1) {
        db("ROLLBACK");

        return array('status' => 'success', 'data' => array('closed' => true, 'already' => true));
    }

    // The closure is also written as a system message so it stays visible
    // in the history.
    db("INSERT INTO chat_messages
            (conversation_id, sender_kind, sender_user_id, body, created_at)
        VALUES
            ('" . e((int) $conversation['id']) . "', 'system', '0', 'Conversation closed.', '" . e($now) . "')");

    $message_id = mysqli_insert_id(db::$con);

    // The closer's read cursor moves onto the closing message, like a
    // sender's on their own message: their own close never shows as unread
    // to them, while the other side still sees it as new.
    $my_read_column = ($side == 'initiator') ? 'initiator_last_read_id' : 'target_last_read_id';

    db("UPDATE chat_conversations SET
            last_message_id = '" . e($message_id) . "',
            " . $my_read_column . " = '" . e($message_id) . "',
            last_message_at = '" . e($now) . "',
            last_message_preview = 'Conversation closed.'
        WHERE id = '" . e((int) $conversation['id']) . "'");

    db("COMMIT");

    log_activity(pg_log_lang(array('string' => 'chat conversation closed')) . ' (#' . (int) $conversation['id'] . ')', $_SESSION['sessionusername']);

    return array('status' => 'success', 'data' => array('closed' => true));
}

// Immediate deletion: permanent cleanup without waiting for the retention
// period (privacy/GDPR button). Role 0 can delete any conversation; staff
// (role <= 2) only conversations they are a side of. $seen_id as in
// pg_chat_close().
function pg_chat_delete($conversation_id, $seen_id = null)
{
    $conversation = pg_chat_conversation($conversation_id);

    if (!$conversation) {
        return array('status' => 'error', 'code' => 'gone', 'message' => lang('Conversation not found.'));
    }

    $me = (int) USER_ID;
    $side = pg_chat_side($conversation, $me);

    // Hierarchy: deletion authority belongs to the higher (or equal) role;
    // role 0 can delete any conversation (top administrator).
    if ((int) USER_ROLE !== 0) {
        if (!$side || !pg_chat_can_manage($conversation)) {
            return array('status' => 'error', 'code' => 'denied', 'message' => lang('Access denied'));
        }
    }

    // Rows, files and the bell line go in one transaction. A run cut in the
    // middle leaves the conversation in the list, and deleting it again
    // finishes the work.
    db("START TRANSACTION");

    $conversation = pg_chat_conversation_locked($conversation['id']);

    if (!$conversation) {
        return pg_chat_left_answer('gone');
    }

    $left_out = ($seen_id !== null) ? pg_chat_left_out($conversation, $side, $seen_id) : '';

    if ($left_out !== '') {
        return pg_chat_left_answer($left_out);
    }

    // Linked attachments are cleaned up too: attachment files from the
    // conversation's messages are removed from both disk and the files
    // table (Files screen). Note: a chat attachment must not be reused as
    // site content — deleting the conversation deletes the file as well.
    if (pg_chat_attachments_ready()) {
        $attachment_file_ids = db_values("
            SELECT attachment_file_id FROM chat_messages
            WHERE conversation_id = '" . e((int) $conversation['id']) . "'
                AND attachment_file_id > 0");

        foreach ($attachment_file_ids as $attachment_file_id) {
            $attachment_file = db_item("SELECT name FROM files WHERE id = '" . e((int) $attachment_file_id) . "'");

            if ($attachment_file && $attachment_file['name'] != '') {
                @unlink(FILE_DIRECTORY_PATH . '/' . $attachment_file['name']);
            }

            pg_cloudflare_note_files(array($attachment_file_id));
            db("DELETE FROM files WHERE id = '" . e((int) $attachment_file_id) . "'");
        }
    }

    db("DELETE FROM chat_messages WHERE conversation_id = '" . e((int) $conversation['id']) . "'");
    db("DELETE FROM chat_conversations WHERE id = '" . e((int) $conversation['id']) . "'");

    // Its "New site chat message" bell line quotes the visitor's words: it
    // goes with the chat.
    $bell_ids = ($conversation['channel'] == 'site')
        ? db_values("SELECT id FROM notifications WHERE (action = 'custom') AND (send_to = '" . e(pg_chat_bell_mark($conversation['id'])) . "')")
        : array();

    if ($bell_ids) {
        require_once(dirname(__FILE__) . '/includes/notifications.php');
        pg_notification_delete($bell_ids);
    }

    db("COMMIT");

    log_activity(lang('chat conversation deleted') . ' (#' . (int) $conversation['id'] . ')', $_SESSION['sessionusername']);

    return array('status' => 'success', 'data' => array('deleted' => true));
}

// ── Empty conversation sweep ─────────────────────────────────────────────

// The normal flow produces no empty conversations (the row is created on
// the first message); this sweep collects legacy leftovers and possible
// race residue. The 5-minute guard avoids accidentally deleting a row whose
// first message is being written right now. Runs on panel open
// (chat_bootstrap); the table is small, the cost negligible.
function pg_chat_cleanup_empty()
{
    db("DELETE FROM chat_conversations
        WHERE last_message_id = 0
            AND created_at < '" . e(time() - 300) . "'");
}

// ── api.php dispatcher ───────────────────────────────────────────────────

// The chat_* cases in api.php delegate here. Session and token checks are
// done in api.php (validate_token); everything left here is application
// logic.
function pg_chat_handle_backend_action($action, $request)
{
    if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN) {
        return array('status' => 'error', 'message' => lang('Invalid login'));
    }

    if (!pg_chat_enabled()) {
        return array('status' => 'error', 'message' => lang('Chat is not available right now.'));
    }

    $conversation_id = isset($request['conversation_id']) ? (int) $request['conversation_id'] : 0;

    switch ($action) {

        case 'chat_bootstrap':
            pg_chat_adopt_session_conversation();
            pg_chat_cleanup_empty();

            return array('status' => 'success', 'data' => array(
                'me' => array('id' => (int) USER_ID, 'role' => (int) USER_ROLE),
                'unread' => pg_chat_unread_total(),
                'online_users' => pg_chat_online_users(),
                'conversations' => pg_chat_conversation_list()
            ));

        case 'chat_online_users':
            return array('status' => 'success', 'data' => array('online_users' => pg_chat_online_users()));

        case 'chat_open':
            $target_user_id = isset($request['target_user_id']) ? (int) $request['target_user_id'] : 0;

            // A talk between two people of the team opens as a direct
            // message in the Workspace while it is on.
            $direct_url = pg_chat_direct_url($target_user_id);

            if ($direct_url !== '') {
                return array('status' => 'success', 'data' => array('direct_url' => $direct_url));
            }

            return pg_chat_open_backend_conversation($target_user_id);

        case 'chat_send':
            $body = isset($request['body']) ? $request['body'] : '';
            $target_user_id = isset($request['target_user_id']) ? (int) $request['target_user_id'] : 0;
            return pg_chat_send($conversation_id, $body, $target_user_id);

        case 'chat_poll':
            $since_id = isset($request['since_id']) ? (int) $request['since_id'] : 0;
            $mark_read = !empty($request['mark_read']);
            $typing = !empty($request['typing']);
            return pg_chat_poll($conversation_id, $since_id, $mark_read, $typing);

        case 'chat_unread_check':
            return array('status' => 'success', 'data' => array('unread' => pg_chat_unread_total()));

        case 'chat_mark_read':
            return pg_chat_poll($conversation_id, isset($request['since_id']) ? (int) $request['since_id'] : 0, true);

        case 'chat_conversations':
            return array('status' => 'success', 'data' => array('conversations' => pg_chat_conversation_list()));

        case 'chat_close':
            return pg_chat_close($conversation_id);

        case 'chat_delete':
            return pg_chat_delete($conversation_id);

        case 'chat_close_many':
            return pg_chat_many('close', $request['items'] ?? null);

        case 'chat_delete_many':
            return pg_chat_many('delete', $request['items'] ?? null);

        case 'chat_request_boxes':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/chat_requests.php');
            return pg_chat_request_boxes($conversation_id);

        case 'chat_request':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/chat_requests.php');
            return pg_chat_request_make($conversation_id, isset($request['box_id']) ? (int) $request['box_id'] : 0);

        case 'chat_attach':
            $name = isset($request['name']) ? $request['name'] : '';
            $data = isset($request['data']) ? $request['data'] : '';
            return pg_chat_attach($conversation_id, $name, $data);
    }

    return array('status' => 'error', 'message' => lang('Unknown action.'));
}

// Panel-side attachment upload: EXISTING conversations only (no attaching
// to a draft — a message must be written first). Staff may send both images
// and files freely; the allowlist, size and content checks still apply.
function pg_chat_attach($conversation_id, $name, $data)
{
    $conversation = pg_chat_conversation($conversation_id);

    if (!$conversation) {
        return array('status' => 'error', 'message' => lang('Conversation not found.'));
    }

    $me = (int) USER_ID;
    $side = pg_chat_side($conversation, $me);

    if (!$side) {
        return array('status' => 'error', 'message' => lang('Conversation not found.'));
    }

    if ($conversation['status'] != 'open') {
        return array('status' => 'error', 'message' => lang('This conversation is closed.'));
    }

    if ($conversation['channel'] == 'backend') {
        $peer_role = db_value("SELECT user_role FROM user WHERE user_id = '" . e(pg_chat_peer_id($conversation, $me)) . "'");

        if ($peer_role === null || !pg_chat_can_pair(USER_ROLE, $peer_role, USER_ID, pg_chat_peer_id($conversation, $me))) {
            return array('status' => 'error', 'message' => lang('You cannot chat with this user.'));
        }
    }

    if (pg_chat_rate_limited()) {
        return array('status' => 'error', 'message' => lang('You are sending messages too quickly. Please wait a moment.'));
    }

    // Staff (role <= 2) sends without limits; panel users (role 3) follow
    // the visitor rules: 1 file per conversation, limited images.
    if ((int) USER_ROLE >= 3 && pg_chat_attachments_ready()) {
        $kind = pg_chat_upload_kind($name);

        if ($kind != '') {
            // Role 3 panel users are bound by the visitor image limit too.
            $limit = ($kind == 'file') ? 1 : (defined('CHAT_VISITOR_IMAGE_LIMIT') ? max(1, (int) CHAT_VISITOR_IMAGE_LIMIT) : 5);

            $count = (int) db_value("
                SELECT COUNT(*) FROM chat_messages
                WHERE conversation_id = '" . e((int) $conversation['id']) . "'
                    AND attachment_kind = '" . e($kind) . "'
                    AND sender_user_id = '" . e($me) . "'");

            if ($count >= $limit) {
                return array('status' => 'error', 'message' => lang('File limit reached for this conversation.'));
            }
        }
    }

    $stored = pg_chat_store_upload($name, $data, true, true, pg_chat_audio_ready());

    if (isset($stored['error'])) {
        return array('status' => 'error', 'message' => $stored['error']);
    }

    return array('status' => 'success', 'data' => pg_chat_insert_attachment_message($conversation, $side, 'user', $me, $stored));
}

// ── The chat page (conversations.php) ────────────────────────────────────

// Every string the panel's chat page and the signed-in site widget put on
// screen. One table for both: the two windows show the same conversations
// and must not end up calling the same thing by two names. Neither JS file
// contains any user-visible literal text.
function pg_chat_panel_strings()
{
    return array(
        'chat' => lang('Chat'),
        'direct_messages' => lang('Direct messages'),
        'site_visitors' => lang('Site visitors'),
        'search' => lang('Search a person or a conversation'),
        'new_conversation' => lang('New conversation'),
        'choose_conversation' => lang('Choose a conversation or start one.'),
        'conversation_missing' => lang('This conversation could not be found, or it is not yours to read.'),
        'no_match' => lang('No results found.'),
        'online_users' => lang('Online Users'),
        'conversations' => lang('Conversations'),
        'no_online_users' => lang('No one else is online right now.'),
        'no_conversations' => lang('No conversations yet.'),
        'type_a_message' => lang('Type a message'),
        'messages' => lang('Messages'),
        'send' => lang('Send'),
        'back' => lang('Back'),
        'close_conversation' => lang('Close Conversation'),
        'delete_conversation' => lang('Delete Conversation'),
        'delete_confirm' => lang('This conversation will be permanently deleted. Continue?'),
        'closed_short' => lang('Closed'),
        'close_confirm' => lang('This conversation will be closed and cannot be reopened. Continue?'),
        'sound' => lang('Notification sound'),
        'unread_conversations' => lang('Unread conversations'),
        'chars_left' => lang('Characters left'),
        'delete' => lang('Delete'),
        'cancel' => lang('Cancel'),
        'request_failed' => lang('An error occurred.'),
        'no_answer' => lang('The site did not answer. Check the connection and try again.'),
        'file_no_answer' => lang('The site did not answer, so the file may not have been sent. Try again?'),
        'loading' => lang('Loading'),
        'online' => lang('Online'),
        'away' => lang('Away'),
        'offline' => lang('Offline'),
        'site' => lang('Site'),
        'panel' => lang('Panel'),
        'start_chat' => lang('Start Chat'),
        'typing' => lang('Typing'),
        'close' => lang('Close'),
        'tab_users' => lang('Users'),
        'tab_conversations' => lang('Conversations'),
        'attach' => lang('Attach File'),
        'file_too_big' => lang('File is too large.'),
        'file_type' => lang('This file type is not allowed.'),
        'write_first' => lang('Write a message first.'),
        // The "Delivered" language key belongs to shipping delivery -
        // the chat tick needs its own keys.
        'delivered' => lang('Message delivered'),
        'seen' => lang('Message seen'),
        'ip' => lang('IP'),
        'last_seen' => lang('Last seen'),
        'edit_contact' => lang('Edit Contact'),
        'edit_user' => lang('Edit User'),
        'page' => lang('Page'),
        // "Make a request": a site chat into a support box's request.
        'make_request' => lang('Make a support request'),
        'support_box' => lang('Support box'),
        'request_loading' => lang('Loading support boxes…'),
        'no_support_box' => lang('No support box takes requests by e-mail yet.'),
        'request_help' => lang('The customer gets the box\'s automatic answer with a link to follow the request.'),
        // Composer toolbar (2026.4.4).
        'emoji' => lang('Emoji'),
        'recent' => lang('Recently used'),
        'voice_message' => lang('Record voice message'),
        'stop_recording' => lang('Stop recording'),
        'discard_recording' => lang('Discard recording'),
        'mic_denied' => lang('Microphone permission was denied.'),
        'mic_unsupported' => lang('Voice recording is not supported in this browser.'),
        // Emoji palette tab names, in the order of EMOJI in chat_backend.src.js.
        'emoji_groups' => array(
            lang('Smileys'), lang('People and hands'), lang('Hearts and symbols'), lang('Animals and nature'),
            lang('Food and drink'), lang('Activities and travel'), lang('Objects'), lang('Signs')
        )
    );
}

/**
 * The texts of the list's "Select" mode. %n is a number, %m a second one,
 * %s names; worded so that each holds for one conversation and for many.
 *
 * @return array
 */
function pg_chat_pick_strings()
{
    return array(
        'pick' => lang('Select conversations'),
        'pick_done' => lang('Done'),
        'pick_all' => lang('Select all shown'),
        'pick_count' => lang(array('string' => '{var:1} selected', 'vars' => array('%n'))),
        'pick_denied' => lang('You do not have the right to close or delete this conversation.'),
        'pick_close' => lang('Close the selected conversations'),
        'pick_delete' => lang('Delete the selected conversations'),
        'pick_close_confirm' => lang('The selected conversations will be closed and cannot be reopened.'),
        'pick_delete_confirm' => lang('The selected conversations will be permanently deleted with their messages and files. This cannot be undone.'),
        'pick_left_rule' => lang('A conversation somebody is in now, or one with a new message, is left out and named.'),
        'pick_accounts' => lang(array('string' => 'With people who have an account: {var:1}', 'vars' => array('%n'))),
        'pick_question' => lang(array('string' => 'Conversations selected: {var:1}', 'vars' => array('%n'))),
        'pick_working' => lang(array('string' => 'Working: {var:1} of {var:2}', 'vars' => array('%n', '%m'))),
        'pick_closed' => lang(array('string' => 'Conversations closed: {var:1}', 'vars' => array('%n'))),
        'pick_deleted' => lang(array('string' => 'Conversations deleted: {var:1}', 'vars' => array('%n'))),
        'pick_left_present' => lang(array('string' => 'Left out, somebody is there now: {var:1}', 'vars' => array('%s'))),
        'pick_left_new' => lang(array('string' => 'Left out, a new message came in: {var:1}', 'vars' => array('%s'))),
        'pick_left_denied' => lang(array('string' => 'Left out, you do not have the right: {var:1}', 'vars' => array('%s'))),
        'pick_left_closed' => lang(array('string' => 'Already closed: {var:1}', 'vars' => array('%n'))),
        'pick_left_gone' => lang(array('string' => 'No longer there: {var:1}', 'vars' => array('%n'))),
        'pick_more' => lang(array('string' => 'and {var:1} more', 'vars' => array('%n'))),
        'pick_cut' => lang('The answer did not arrive, so some of them may be done already. Press the button again to go on with the rest.')
    );
}

/**
 * The chat script's settings: the API, the person, the attachments, the
 * clock and every text. Every string is translated here with lang() and
 * handed to JS as JSON; chat_backend.src.js contains no text.
 * The chat page and the Workspace's frame mount the same script with it.
 *
 * @return array
 */
function pg_chat_page_config()
{
    $config = array(
        'api_url' => PATH . SOFTWARE_DIRECTORY . '/api.php',
        'token' => isset($_SESSION['software']['token']) ? $_SESSION['software']['token'] : '',
        // The person's face and name head their own lines, as in a
        // Workspace channel.
        'me' => array('id' => (int) USER_ID, 'role' => (int) USER_ROLE) + (array) pg_chat_user_brief(pg_chat_user_row((int) USER_ID)),
        'attach' => array(
            'enabled' => pg_chat_attachments_ready(),
            'audio' => pg_chat_audio_ready(),
            'accept' => pg_chat_accept_list(pg_chat_audio_ready() ? array('image', 'file', 'audio') : array('image', 'file')),
            'max' => 5242880
        ),
        'poll' => array('list' => 15, 'conversation' => 5),
        'max_length' => pg_chat_max_length(),
        // Profile edit link targets; the JS appends the id. Rendered only
        // for peers whose can_edit_user / can_edit_contact flags are true.
        'urls' => array(
            'edit_user' => PATH . SOFTWARE_DIRECTORY . '/edit_user.php?id=',
            'edit_contact' => PATH . SOFTWARE_DIRECTORY . '/edit_contact.php?id=',
            // A talk in the Workspace's frame (?chat=N).
            'frame' => PATH . SOFTWARE_DIRECTORY . '/workspace.php?chat='
        ),
        // The site's date order and clock for the times the page draws.
        'clock' => array(
            'date_order' => (DATE_FORMAT == 'month_day') ? 'month_day' : 'day_month',
            'twelve_hours' => (TIME_FORMAT == 'twelve_hours'),
            // The person's own zone when they have one, otherwise the site's,
            // like every other time in the panel (get_absolute_time()).
            'zone' => (pg_time_uses_user_zone(array()) ? pg_timezone_canonical(USER_TIMEZONE) : date_default_timezone_get())
        ),
        // "Convert to text" under a voice message (pg_voice_text.js).
        'strings' => pg_chat_panel_strings() + pg_chat_pick_strings() + pg_voice_text_strings()
    );

    return $config;
}

/**
 * The chat script's file under the software directory: the chat_backend
 * bundle's as pg_js_bundle_files() picks it, the .min.js when the site runs
 * minified and the copy is there, else its source, so an update that left
 * the copy out still serves a working chat.
 *
 * @return string
 */
function pg_chat_script_file()
{
    $files = pg_js_bundle_files('assets/js/chat_backend.min.js');

    return $files ? $files[0] : 'assets/js/chat_backend.src.js';
}

/**
 * The chat script's address, with its file time as the version.
 *
 * @return string
 */
function pg_chat_script_url()
{
    $js_file = pg_chat_script_file();

    return PATH . SOFTWARE_DIRECTORY . '/' . $js_file . '?v=' . (int) @filemtime(dirname(__FILE__) . '/' . $js_file);
}

/**
 * Which mount of the chat a person gets: 'frame' for a person of the team
 * whose main menu draws slot 23 (the Workspace on, or its "Chat" form while
 * direct messages are on), where "Site visitors" holds the list and
 * workspace.php?chat=N the talk; 'page' for anybody else, who keeps the
 * "Chat" row (slot 30) and conversations.php.
 *
 * @param bool $member       ws_rights()['member']
 * @param bool $workspace_on WORKSPACE_ENABLED
 * @param bool $direct_on    ws_direct_on()
 * @return string 'frame' | 'page'
 */
function pg_chat_mount_for($member, $workspace_on, $direct_on)
{
    return ($member && ($workspace_on || $direct_on)) ? 'frame' : 'page';
}

/**
 * pg_chat_mount_for() for the signed-in person.
 *
 * @param array $user validate_user()
 * @return string 'frame' | 'page'
 */
function pg_chat_viewer_mount($user)
{
    if ((int) $user['role'] >= 3 && !(defined('USER_MANAGE_WORKSPACE') && USER_MANAGE_WORKSPACE)) {
        return 'page';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');

    $rights = ws_ready() ? ws_rights($user) : null;

    return pg_chat_mount_for(!empty($rights['member']), defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED, ws_direct_on());
}

/**
 * Where the chat page's address leads a person of the frame: ?chat=N to the
 * talk in the frame, ?with=N to a new talk with that account (chat_with),
 * anything else to the frame with nothing chosen.
 *
 * @param string $base workspace.php's address
 * @param array  $get  the page's query
 * @return string
 */
function pg_chat_frame_url($base, $get)
{
    $chat = (int) ($get['chat'] ?? 0);
    $with = (int) ($get['with'] ?? 0);

    if ($chat > 0) {
        return $base . '?chat=' . $chat;
    }

    if ($with > 0) {
        return $base . '?chat_with=' . $with;
    }

    return $base;
}

/**
 * What the Workspace's frame needs to mount the talk (workspace.php): the
 * rules, the config and the script, which then defines window.PGChat
 * without drawing anything itself.
 *
 * @return string '' while the chat is off
 */
function pg_chat_frame_assets()
{
    if (!pg_chat_enabled()) {
        return '';
    }

    return pg_chat_page_styles()
        . '<script type="application/json" id="pg-chat-config">' . encode_json(pg_chat_page_config()) . '</script>'
        . pg_js_bundle_tags('assets/js/pg_voice_text.min.js')
        . '<script src="' . h(pg_chat_script_url()) . '"></script>';
}

// The chat page's body: the root the script draws the list and the talk
// into, the rules, the config and the script.
function pg_chat_render_page()
{
    if (!pg_chat_enabled()) {
        return '';
    }

    return '
        <div id="pg-chat-root" class="ws-app pg-chat-page pg-print-none"></div>'
        . pg_chat_page_styles() . '
        <script type="application/json" id="pg-chat-config">' . encode_json(pg_chat_page_config()) . '</script>'
        . pg_js_bundle_tags('assets/js/pg_voice_text.min.js') . '
        <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/workspace_send_key.js?v=' . (int) @filemtime(PG_FUNCTIONS_DIR . '/assets/js/workspace_send_key.js') . '" defer></script>
        <script src="' . h(pg_chat_script_url()) . '" defer></script>';
}

// The chat's rules, inline: only the chat page and the Workspace screen
// that holds a talk carry them. #pg-chat-root is the page's root or, in the
// frame, the talk's box (.pg-chat-frame).
function pg_chat_page_styles()
{
    return '
        <style>
            /* The page: the list column and the talk, side by side in the
               box of the Workspace frame (.ws-app), down to the bottom of
               the window.
               On a phone one of the two fills the screen at a time:
               .pg-chat-talking while a talk is open. */
            body.pg-chat-screen .software-content > #footer { display: none !important; }
            #pg-chat-root.pg-chat-page { grid-template-columns: minmax(16rem, 20rem) minmax(0, 1fr); height: calc(100vh - var(--pg-navbar-h)); }
            @supports (height: 100dvh) { #pg-chat-root.pg-chat-page { height: calc(100dvh - var(--pg-navbar-h)); } }
            #pg-chat-root .pg-chat-list { display: flex; flex-direction: column; min-height: 0; border-right: 1px solid var(--pg-border-color); background: var(--pg-bg-1); }
            #pg-chat-root .pg-chat-list-title { flex: 1 1 auto; min-width: 0; margin: 0; font-size: 1rem; font-weight: 600; }
            #pg-chat-root .pg-chat-search { padding: 0 var(--ws-space-3) var(--ws-space-2); }
            #pg-chat-root .pg-chat-talk { display: flex; flex-direction: column; min-width: 0; min-height: 0; background: var(--pg-bg-body); }
            #pg-chat-root .pg-chat-talk > .pg-chat-body { flex: 1 1 auto; }
            #pg-chat-root .pg-chat-empty { flex: 1 1 auto; display: flex; align-items: center; justify-content: center; padding: 1.5rem; text-align: center; color: var(--pg-fg-2); }
            #pg-chat-root .pg-chat-row.pg-chat-row-current { background: var(--ws-soft); }
            /* The talk in the Workspace frame (workspace.php?chat=N): the
               box fills the place of the channel view. */
            #pg-chat-root.pg-chat-frame { display: flex; flex-direction: column; flex: 1 1 auto; min-width: 0; min-height: 0; height: 100%; background: var(--pg-bg-body); }
            #pg-chat-root.pg-chat-frame > .pg-chat-body,
            #pg-chat-root.pg-chat-frame > .pg-chat-empty { flex: 1 1 auto; }
            #pg-chat-root.pg-chat-frame .pg-chat-head-btn.pg-chat-back { display: inline-flex; }
            #pg-chat-root .pg-chat-head-btn.pg-chat-back { display: none; }
            @media (max-width: 575.98px) {
                #pg-chat-root.pg-chat-page { grid-template-columns: minmax(0, 1fr); }
                #pg-chat-root.pg-chat-talking .pg-chat-list,
                #pg-chat-root:not(.pg-chat-talking) .pg-chat-talk { display: none; }
                #pg-chat-root .pg-chat-head-btn.pg-chat-back { display: inline-flex; }
                #pg-chat-root .pg-chat-head-btn { min-width: 32px; min-height: 32px; }
            }
            #pg-chat-root .pg-chat-body { flex: 1 1 auto; overflow-y: auto; overscroll-behavior: contain; }
            #pg-chat-root .pg-chat-body:focus-visible { outline: 2px solid transparent; box-shadow: inset 0 0 0 var(--pg-focus-ring-width) var(--pg-focus-ring-color); }
            #pg-chat-root .pg-chat-row { display: flex; align-items: center; gap: 10px; border-radius: 12px; margin: 4px 8px; padding: 8px 10px; cursor: pointer; background: var(--pg-bg-body); transition: background .12s ease; }
            #pg-chat-root .pg-chat-row:hover { background: var(--pg-bg-2); }
            #pg-chat-root .pg-chat-row:focus-visible { outline: 2px solid transparent; background: var(--pg-bg-2); box-shadow: 0 0 0 var(--pg-focus-ring-width) var(--pg-focus-ring-color); }
            #pg-chat-root .pg-chat-row-main { flex: 1 1 auto; min-width: 0; }
            #pg-chat-root .pg-chat-row-name { font-size: 0.8125rem; line-height: 1.35; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
            #pg-chat-root .pg-chat-row-unread .pg-chat-row-name { font-weight: 600; }
            #pg-chat-root .pg-chat-row-sub { font-size: 0.71875rem; line-height: 1.35; color: var(--pg-fg-2); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
            #pg-chat-root .pg-chat-row-side { flex-shrink: 0; display: flex; flex-direction: column; align-items: flex-end; gap: 5px; }
            #pg-chat-root .pg-chat-row-time { font-size: 0.65625rem; color: var(--pg-fg-2); white-space: nowrap; }
            #pg-chat-root .pg-chat-row-dot { width: 9px; height: 9px; border-radius: 50%; background: #dc3545; }
            #pg-chat-root .pg-chat-face { --bs-avatar-size: 2.125rem; flex-shrink: 0; }
            #pg-chat-root .pg-chat-chip { flex-shrink: 0; font-size: 0.59375rem; font-weight: 700; letter-spacing: .3px; text-transform: uppercase; color: var(--pg-fg-2); border: 1px solid var(--pg-border-color); border-radius: 5px; padding: 0 4px; line-height: 1.58; }
            #pg-chat-root .pg-chat-dot { width: 10px; height: 10px; bottom: 0; right: 0; }
            #pg-chat-root .pg-chat-dot-online { background: #10b981; }
            #pg-chat-root .pg-chat-dot-away { background: #f59e0b; }
            #pg-chat-root .pg-chat-dot-offline { background: #a1a1a1; }
            #pg-chat-root .pg-chat-dot { border-color: var(--pg-bg-body); }
            /* The text of a line under the name, as in a Workspace channel (.ws-msg). */
            #pg-chat-root .pg-chat-text { white-space: pre-wrap; unicode-bidi: plaintext; overflow-wrap: break-word; font-size: 0.8125rem; }
            #pg-chat-root .pg-chat-tick { display: inline-block; margin-left: 7px; font-size: 0.6875rem; line-height: 1; color: var(--pg-fg-2); letter-spacing: -2px; white-space: nowrap; vertical-align: baseline; }
            #pg-chat-root .pg-chat-tick-seen { color: var(--pg-primary-fg-emphasis); }
            /* Composer: one framed box holding the text area with the tool
               row underneath it - attach, emoji and microphone on the left,
               the round send button on the right. The same shape the site
               widget draws, so the two windows read as one feature. */
            #pg-chat-root .pg-chat-composer { border: 1px solid var(--pg-border-color); border-radius: 14px; background: var(--pg-bg-body); padding: 7px 8px 6px; transition: border-color .15s ease; }
            #pg-chat-root .pg-chat-composer textarea { display: block; width: 100%; resize: none; border: 0; outline: 0; background: transparent; color: var(--pg-fg-body); font-size: 0.8125rem; line-height: 1.45; height: auto; min-height: 1.5625rem; max-height: 6rem; padding: 1px 4px 5px; overflow-y: hidden; }
            /* The page keeps its own scrollbars: an unstyled one is
               the native Windows control, arrow buttons and all, and it sat
               inside the composer the moment the field grew. */
            #pg-chat-root ::-webkit-scrollbar { width: 8px; height: 8px; background: transparent; }
            #pg-chat-root ::-webkit-scrollbar-button { display: none; width: 0; height: 0; }
            #pg-chat-root ::-webkit-scrollbar-track { background: transparent; border: 0; box-shadow: none; }
            #pg-chat-root ::-webkit-scrollbar-thumb { background: var(--pg-border-color); border: 0; border-radius: 4px; }
            #pg-chat-root { scrollbar-width: thin; }
            #pg-chat-root .pg-chat-tools { display: flex; align-items: center; gap: 1px; }
            #pg-chat-root .pg-chat-tool { flex-shrink: 0; width: 30px; height: 30px; border: 0; background: transparent; color: var(--pg-fg-2); border-radius: 8px; display: flex; align-items: center; justify-content: center; }
            #pg-chat-root .pg-chat-tool:hover { background: var(--pg-bg-2); color: var(--pg-fg-body); }
            #pg-chat-root .pg-chat-tool.pg-chat-tool-on { color: var(--pg-primary-fg-emphasis); background: var(--pg-bg-2); }
            #pg-chat-root .pg-chat-tools-grow { flex: 1 1 auto; }
            #pg-chat-root .pg-chat-send { flex-shrink: 0; width: 32px; height: 32px; border: 0; border-radius: 50%; background: var(--pg-primary); color: var(--pg-on-accent); display: flex; align-items: center; justify-content: center; }
            #pg-chat-root .pg-chat-send:disabled { background: var(--pg-bg-2); color: var(--pg-fg-2); }
            /* Recording replaces the tool row, so the microphone cannot be
               armed twice and the only two things on offer are stop and
               discard. */
            #pg-chat-root .pg-chat-rec { display: none; align-items: center; gap: 9px; padding: 0 2px; }
            #pg-chat-root .pg-chat-composer.pg-chat-recording .pg-chat-tools { display: none; }
            #pg-chat-root .pg-chat-composer.pg-chat-recording .pg-chat-rec { display: flex; }
            #pg-chat-root .pg-chat-composer.pg-chat-recording textarea { display: none; }
            #pg-chat-root .pg-chat-rec-dot { width: 10px; height: 10px; border-radius: 50%; background: #dc3545; animation: pgChatPulse 1.1s ease-in-out infinite; }
            #pg-chat-root .pg-chat-rec-time { font-size: 0.78125rem; font-variant-numeric: tabular-nums; }
            @keyframes pgChatPulse { 0%, 100% { opacity: 1; } 50% { opacity: .25; } }
            /* Emoji palette: no external font or library, just the
               characters the browser already draws. */
            #pg-chat-root .pg-chat-emoji { display: none; border-top: 1px solid var(--pg-border-color); padding: 6px 8px 8px; }
            #pg-chat-root .pg-chat-emoji.pg-chat-emoji-on { display: block; }
            #pg-chat-root .pg-chat-emoji-tabs { display: flex; gap: 1px; margin-bottom: 5px; overflow-x: auto; }
            #pg-chat-root .pg-chat-emoji-tab { flex-shrink: 0; border: 0; background: transparent; font-size: 0.9375rem; line-height: 1; padding: 5px 7px; border-radius: 8px; opacity: .55; }
            #pg-chat-root .pg-chat-emoji-tab.pg-chat-tool-on { opacity: 1; background: var(--pg-bg-2); }
            #pg-chat-root .pg-chat-emoji-grid { display: grid; grid-template-columns: repeat(8, 1fr); gap: 1px; height: 8.625rem; overflow-y: auto; overscroll-behavior: contain; }
            #pg-chat-root .pg-chat-emoji-grid button { border: 0; background: transparent; font-size: 1.1875rem; line-height: 1; padding: 4px 0; border-radius: 8px; }
            #pg-chat-root .pg-chat-emoji-grid button:hover { background: var(--pg-bg-2); }
            #pg-chat-root .pg-chat-text audio { display: block; width: 210px; max-width: 100%; height: 34px; margin-top: 3px; }
            #pg-chat-root .pg-chat-file { display: inline-flex; align-items: center; gap: 7px; color: inherit; text-decoration: none; }
            #pg-chat-root .pg-chat-file:hover .pg-chat-file-name { text-decoration: underline; }
            #pg-chat-root .pg-chat-file-ext { flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center; min-width: 2.25rem; height: 1.375rem; padding: 0 6px; border-radius: 6px; background: rgba(0,0,0,.14); font-size: 0.625rem; font-weight: 700; letter-spacing: .4px; text-transform: uppercase; }
            /* The raw file input is NOT inside the root of the page: it is created
               on demand, parked directly on the body, clicked and removed
               again. Off-screen rather than display:none, which some engines
               treat as "not clickable"; the element carries the same rules
               inline with !important as well. */
            #pg-chat-backend-file { position: fixed !important; left: -9999px !important; top: 0 !important; width: 1px !important; height: 1px !important; opacity: 0 !important; z-index: -1 !important; pointer-events: none !important; }
            #pg-chat-root .pg-chat-compose .btn { border-radius: 10px; }
            #pg-chat-root .pg-chat-row-unread { font-weight: 600; }
            /* The "Select" mode of the list: the bar over the rows; the rows are
               placed in backend.src.css (.pg-chat-pick-*), the side list needs them too. */
            #pg-chat-root .pg-chat-pick { padding: 0 var(--ws-space-3) var(--ws-space-2); }
            /* The support request strip under the header: placement only,
               its field and buttons are the look recipes. */
            #pg-chat-root .pg-chat-request { display: flex; flex-direction: column; gap: 8px; padding: 10px 16px 12px; border-bottom: 1px solid var(--pg-border-color); }
            #pg-chat-root .pg-chat-request-foot { display: flex; justify-content: flex-end; gap: 8px; }
            #pg-chat-root .pg-chat-link { color: inherit; text-decoration: none; }
            #pg-chat-root .pg-chat-link:hover { text-decoration: underline; }
            /* Header icon buttons are at least 24x24 px targets (32 px on a
               phone, where the window fills the screen and they sit in a
               row). */
            #pg-chat-root .pg-chat-head-btn { display: inline-flex; align-items: center; justify-content: center; min-width: 24px; min-height: 24px; }
            #pg-chat-root .pg-chat-chars-left { margin-top: 4px; }
            /* Forced colours drop backgrounds: the two parts get a real
               line between them, and the transparent outline of a focused
               row turns visible. */
            @media (forced-colors: active) {
                #pg-chat-root .pg-chat-list { border-right-color: CanvasText; }
                #pg-chat-root .pg-chat-row.pg-chat-row-current { forced-color-adjust: none; background: Highlight; color: HighlightText; }
            }
        </style>';
}

// ═════════════════════════════════════════════════════════════════════════
// SITE CHANNEL — visitor / member ↔ operator
// ═════════════════════════════════════════════════════════════════════════

// The row of the person chosen to answer visitors, null when the account is
// gone. Kept for the request: the bubble asks on every page view.
function pg_chat_operator_row($user_id)
{
    static $rows = array();

    $user_id = (int) $user_id;

    if (!array_key_exists($user_id, $rows)) {
        $row = pg_chat_user_row($user_id);
        $rows[$user_id] = $row ? $row : null;
    }

    return $rows[$user_id];
}

// Can the person chosen under "Who answers visitors" answer? '' when so,
// else why not: 'none' (nobody is chosen), 'deleted' or 'disabled' (the
// account signs in nowhere). The one check behind the bubble, the site
// actions and the settings screen.
function pg_chat_operator_state($user_id)
{
    if ((int) $user_id <= 0) {
        return 'none';
    }

    $row = pg_chat_operator_row($user_id);

    if (!$row) {
        return 'deleted';
    }

    return pg_user_is_disabled($row) ? 'disabled' : '';
}

// The chat's master switch (CHAT_ENABLED) and the site bubble's own.
function pg_chat_site_switched_on()
{
    return (pg_chat_enabled() && defined('CHAT_SITE_ENABLED') && CHAT_SITE_ENABLED);
}

// May a visitor start a chat? Both switches are on and somebody can answer.
function pg_chat_site_enabled()
{
    return (pg_chat_site_switched_on()
        && defined('CHAT_OPERATOR_USER_ID') && pg_chat_operator_state(CHAT_OPERATOR_USER_ID) === '');
}

// While nobody can answer, a chat that is already open goes on: an
// administrator reads and answers it in the operator's place. A poll always
// passes, so the page learns that its chat was closed or deleted.
function pg_chat_site_continues($action = '')
{
    return (pg_chat_site_switched_on()
        && ($action == 'site_chat_poll' || pg_chat_site_conversation() || pg_chat_site_closed_answer()));
}

// Member mode: a signed-in visitor gets the PANEL's chat on the front of the
// site - their own conversation list and the staff they may write to - rather
// than the single-operator visitor bubble. It is the same pool of
// conversations the panel shows, reached through the same chat_* endpoints,
// so a conversation started in one place continues in the other.
//
// The site switch still governs (an operator who turned the frontend bubble
// off gets no bubble for anyone), but no operator has to be configured:
// member mode does not route to one.
function pg_chat_site_member_enabled()
{
    return (pg_chat_enabled()
        && defined('CHAT_SITE_ENABLED') && CHAT_SITE_ENABLED
        && defined('USER_LOGGED_IN') && USER_LOGGED_IN
        && defined('USER_ID') && (int) USER_ID > 0);
}

// The person who answers visitors, null while nobody can.
function pg_chat_site_operator()
{
    return (pg_chat_operator_state(CHAT_OPERATOR_USER_ID) === '') ? pg_chat_operator_row(CHAT_OPERATOR_USER_ID) : null;
}

function pg_chat_site_operator_online()
{
    $operator = pg_chat_site_operator();

    return ($operator && pg_chat_presence($operator['online_timestamp']) == 'online');
}

// The visitor's display name/email. From the contact record for members;
// from the (optional) identity stored in the session for anonymous
// visitors.
function pg_chat_site_identity()
{
    if (defined('USER_LOGGED_IN') && USER_LOGGED_IN) {
        $name = '';

        if (defined('USER_CONTACT_ID') && USER_CONTACT_ID != '') {
            $contact = db_item("SELECT first_name, last_name FROM contacts WHERE id = '" . e((int) USER_CONTACT_ID) . "'");

            if ($contact) {
                $name = pg_person_name($contact['first_name'], $contact['last_name']);
            }
        }

        if ($name == '') {
            $name = USER_USERNAME;
        }

        return array('member' => true, 'name' => $name, 'email' => USER_EMAIL_ADDRESS);
    }

    return array(
        'member' => false,
        'name' => isset($_SESSION['chat']['site_name']) ? $_SESSION['chat']['site_name'] : '',
        'email' => isset($_SESSION['chat']['site_email']) ? $_SESSION['chat']['site_email'] : ''
    );
}

// The visitor's OPEN site conversation (null when none). Anonymous
// ownership is established through the id in the session (same pattern as
// the cart's order_id); for members initiator_user_id is permanent.
function pg_chat_site_conversation()
{
    if (defined('USER_LOGGED_IN') && USER_LOGGED_IN) {
        $conversation = db_item("
            SELECT * FROM chat_conversations
            WHERE channel = 'site'
                AND status = 'open'
                AND initiator_user_id = '" . e((int) USER_ID) . "'
            ORDER BY id DESC
            LIMIT 1");

        return $conversation ? $conversation : null;
    }

    if (empty($_SESSION['chat']['site_conversation_id'])) {
        return null;
    }

    $conversation = pg_chat_conversation((int) $_SESSION['chat']['site_conversation_id']);

    if (!$conversation
        || $conversation['channel'] != 'site'
        || $conversation['status'] != 'open'
        || (int) $conversation['initiator_user_id'] !== 0
    ) {
        // A closed chat whose answer the visitor has not seen stays theirs
        // until they open the window (pg_chat_site_closed_answer()).
        if (!pg_chat_site_answers_unread($conversation)) {
            unset($_SESSION['chat']['site_conversation_id']);
        }

        return null;
    }

    return $conversation;
}

// How many answers of the staff the signed-out visitor who started this chat
// has not seen, once it is closed; 0 for any other conversation. The closing
// line alone is no answer.
function pg_chat_site_answers_unread($conversation)
{
    if (!$conversation
        || $conversation['channel'] != 'site'
        || $conversation['status'] != 'closed'
        || (int) $conversation['initiator_user_id'] !== 0
        || (int) $conversation['last_message_id'] <= (int) $conversation['initiator_last_read_id']
    ) {
        return 0;
    }

    return (int) db_value("
        SELECT COUNT(*) FROM chat_messages
        WHERE conversation_id = '" . e((int) $conversation['id']) . "'
            AND id > '" . e((int) $conversation['initiator_last_read_id']) . "'
            AND sender_kind = 'user'");
}

// The signed-out visitor's chat that was answered and closed before they saw
// the answer, null when there is none.
function pg_chat_site_closed_answer()
{
    if ((defined('USER_LOGGED_IN') && USER_LOGGED_IN) || empty($_SESSION['chat']['site_conversation_id'])) {
        return null;
    }

    $conversation = pg_chat_conversation((int) $_SESSION['chat']['site_conversation_id']);

    return pg_chat_site_answers_unread($conversation) ? $conversation : null;
}

// A conversation started while signed out, claimed by the account that just
// signed in. Without this the history of the visitor would be stranded: the
// session id is the only thing that owned it, and member mode never looks at
// that id again.
//
// The messages are rewritten along with the row. They were written by this
// person, and the panel decides which side of the window a message sits on
// by sender_user_id - left as visitor/0 the words of the member would come
// back as the words of the other side. Both writes are bounded by the
// conversation and repeat harmlessly.
//
// Exactly one attempt is made whatever the outcome: the session key has done
// its job at the moment it is read, and an id that turned out to belong to
// somebody else must not follow the account from page to page.
function pg_chat_adopt_session_conversation()
{
    if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN || (int) USER_ID <= 0) {
        return false;
    }

    if (empty($_SESSION['chat']['site_conversation_id']) || !pg_chat_ready()) {
        return false;
    }

    $conversation_id = (int) $_SESSION['chat']['site_conversation_id'];

    unset($_SESSION['chat']['site_conversation_id']);
    unset($_SESSION['chat']['site_name']);
    unset($_SESSION['chat']['site_email']);

    $conversation = pg_chat_conversation($conversation_id);

    // Only an unclaimed site conversation, and never one this account is
    // already the staff side of - a row whose two sides are the same user
    // has no peer to answer it.
    if (!$conversation
        || $conversation['channel'] != 'site'
        || (int) $conversation['initiator_user_id'] !== 0
        || (int) $conversation['target_user_id'] === (int) USER_ID
    ) {
        return false;
    }

    $identity = pg_chat_site_identity();

    $name = ($identity['name'] != '') ? $identity['name'] : $conversation['party_name'];
    $email = ($identity['email'] != '') ? $identity['email'] : $conversation['party_email'];

    db("UPDATE chat_conversations SET
            initiator_user_id = '" . e((int) USER_ID) . "',
            party_name = '" . e(mb_substr((string) $name, 0, 100)) . "',
            party_email = '" . e(mb_substr((string) $email, 0, 255)) . "'
        WHERE id = '" . e((int) $conversation['id']) . "'
            AND channel = 'site'
            AND initiator_user_id = 0");

    db("UPDATE chat_messages SET
            sender_kind = 'user',
            sender_user_id = '" . e((int) USER_ID) . "'
        WHERE conversation_id = '" . e((int) $conversation['id']) . "'
            AND sender_kind = 'visitor'");

    return true;
}

// Does the client-supplied id really belong to this visitor? Non-owners
// must not even learn the conversation exists.
function pg_chat_site_own_conversation($conversation_id)
{
    $conversation = pg_chat_conversation((int) $conversation_id);

    if (!$conversation || $conversation['channel'] != 'site') {
        return null;
    }

    if (defined('USER_LOGGED_IN') && USER_LOGGED_IN) {
        return ((int) $conversation['initiator_user_id'] === (int) USER_ID) ? $conversation : null;
    }

    if (!empty($_SESSION['chat']['site_conversation_id'])
        && (int) $_SESSION['chat']['site_conversation_id'] === (int) $conversation['id']
        && (int) $conversation['initiator_user_id'] === 0
    ) {
        return $conversation;
    }

    return null;
}

function pg_chat_site_message_payload($row)
{
    $mine = false;

    if ($row['sender_kind'] == 'visitor') {
        $mine = true;
    } elseif ($row['sender_kind'] == 'user'
        && defined('USER_LOGGED_IN') && USER_LOGGED_IN
        && (int) $row['sender_user_id'] === (int) USER_ID
    ) {
        $mine = true;
    }

    return array(
        'id' => (int) $row['id'],
        'kind' => $row['sender_kind'],
        'mine' => $mine,
        'body' => pg_chat_line_text($row),
        'created_at' => (int) $row['created_at'],
        'attachment' => pg_chat_attachment_payload($row)
    );
}

function pg_chat_site_messages($conversation_id, $since_id)
{
    $since_id = (int) $since_id;

    $select = pg_chat_message_select();

    if ($since_id > 0) {
        $rows = db_items("
            SELECT chat_messages.id, chat_messages.sender_kind, chat_messages.sender_user_id, chat_messages.body, chat_messages.created_at" . $select['cols'] . "
            FROM chat_messages" . $select['join'] . "
            WHERE chat_messages.conversation_id = '" . e((int) $conversation_id) . "'
                AND chat_messages.id > '" . e($since_id) . "'
            ORDER BY chat_messages.id ASC
            LIMIT 100");
    } else {
        $rows = array_reverse(db_items("
            SELECT chat_messages.id, chat_messages.sender_kind, chat_messages.sender_user_id, chat_messages.body, chat_messages.created_at" . $select['cols'] . "
            FROM chat_messages" . $select['join'] . "
            WHERE chat_messages.conversation_id = '" . e((int) $conversation_id) . "'
            ORDER BY chat_messages.id DESC
            LIMIT 50"));
    }

    $messages = array();

    foreach ($rows as $row) {
        $messages[] = pg_chat_site_message_payload($row);
    }

    return $messages;
}

// Site-side rate limit: at least 1 second between sends, at most 20
// messages per 2 minutes. The counter lives in the session — no extra
// database writes.
function pg_chat_site_rate_limited()
{
    $now = time();

    $last = isset($_SESSION['chat']['site_last_send']) ? (int) $_SESSION['chat']['site_last_send'] : 0;

    if (($now - $last) < 1) {
        return true;
    }

    if (!isset($_SESSION['chat']['site_send_times']) || !is_array($_SESSION['chat']['site_send_times'])) {
        $_SESSION['chat']['site_send_times'] = array();
    }

    $recent = array();

    foreach ($_SESSION['chat']['site_send_times'] as $timestamp) {
        if (($now - (int) $timestamp) < 120) {
            $recent[] = (int) $timestamp;
        }
    }

    if (count($recent) >= 20) {
        $_SESSION['chat']['site_send_times'] = $recent;

        return true;
    }

    $recent[] = $now;
    $_SESSION['chat']['site_send_times'] = $recent;
    $_SESSION['chat']['site_last_send'] = $now;

    return false;
}

// New site chats a signed-out visitor may start from one address (its
// waf_ip_subject(), the /64 for IPv6) in PG_CHAT_SITE_NEW_WINDOW seconds.
define('PG_CHAT_SITE_NEW_LIMIT', 10);
define('PG_CHAT_SITE_NEW_WINDOW', 3600);

// Whether this visitor's address has started more new chats than the limit
// allows; counts this one. Fails open like every firewall counter, works with
// the firewall off, and skips an address that is not counted (a trusted
// proxy, a private address) so one shared hop never holds every visitor.
function pg_chat_site_new_throttled()
{
    if (!function_exists('waf_rate_exceeded') || !function_exists('waf_client_ip') || !function_exists('waf_ip_subject')) {
        return false;
    }

    $ip = (string) waf_client_ip();

    if (($ip === '') || (function_exists('waf_ip_is_counted') && !waf_ip_is_counted($ip))) {
        return false;
    }

    if (!waf_rate_exceeded(waf_ip_subject($ip), 'chat_site_new', PG_CHAT_SITE_NEW_LIMIT, PG_CHAT_SITE_NEW_WINDOW)) {
        return false;
    }

    if (function_exists('waf_log_event') && isset(db::$con) && db::$con) {
        waf_log_event('rate', 'rate-chat-site-new', 'rate', 5, 'chat', PG_CHAT_SITE_NEW_LIMIT . '/' . (int) round(PG_CHAT_SITE_NEW_WINDOW / 60) . 'min');
    }

    if (function_exists('waf_text_log')) {
        waf_text_log('DENY', $ip, array('status' => 429, 'rule' => 'rate-chat-site-new'));
    }

    return true;
}

// What the bell line of a site chat carries in notifications.send_to, so the
// chat's delete finds the line (pg_chat_delete()).
function pg_chat_bell_mark($conversation_id)
{
    return 'conversations.php?chat=' . (int) $conversation_id;
}

// Visitor sent a message. The conversation row is created on the FIRST
// message (same empty-conversation rule as the backend).
function pg_chat_site_send($conversation_id, $body, $page_url)
{
    $identity = pg_chat_site_identity();

    // Anonymous visitors cannot send before solving the captcha.
    // code=captcha makes the client open the puzzle. Never asked of
    // members.
    if (!$identity['member']
        && defined('CHAT_CAPTCHA') && CHAT_CAPTCHA
        && !pg_puzzle_captcha_solved('site_chat')
    ) {
        return array('status' => 'error', 'code' => 'captcha', 'message' => lang('Slide the piece into place to continue'));
    }

    $checked = pg_chat_check_body($body);

    if ($checked['error'] !== '') {
        return array('status' => 'error', 'message' => $checked['error']);
    }

    $body = $checked['body'];

    if (pg_chat_site_rate_limited()) {
        return array('status' => 'error', 'message' => lang('You are sending messages too quickly. Please wait a moment.'));
    }

    $conversation = null;

    if ((int) $conversation_id > 0) {
        $conversation = pg_chat_site_own_conversation($conversation_id);

        if ($conversation && $conversation['status'] != 'open') {
            $conversation = null;
        }
    }

    if (!$conversation) {
        $conversation = pg_chat_site_conversation();
    }

    $is_new_conversation = false;
    $now = time();

    if (!$conversation) {
        $operator = pg_chat_site_operator();

        if (!$operator) {
            return array('status' => 'error', 'message' => lang('Chat is not available right now.'));
        }

        // Each new chat rings the operator (bell, and a mail while nobody is
        // online); a visitor who drops the cookie gets a fresh session and
        // past the session's own limit, so new chats are counted per address.
        if (!$identity['member'] && pg_chat_site_new_throttled()) {
            return array('status' => 'error', 'message' => lang('Too many chats were started from your connection. Please try again later.'));
        }

        $ip_address = function_exists('waf_client_ip') ? waf_client_ip() : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');

        db("INSERT INTO chat_conversations
                (channel, status, initiator_user_id, target_user_id, party_name, party_email, ip_address, page_url, created_at)
            VALUES
                ('site', 'open',
                 '" . e($identity['member'] ? (int) USER_ID : 0) . "',
                 '" . e((int) CHAT_OPERATOR_USER_ID) . "',
                 '" . e(mb_substr($identity['name'], 0, 100)) . "',
                 '" . e(mb_substr($identity['email'], 0, 255)) . "',
                 '" . e(mb_substr($ip_address, 0, 45)) . "',
                 '" . e(mb_substr((string) $page_url, 0, 500)) . "',
                 '" . e($now) . "')");

        $conversation = pg_chat_conversation(mysqli_insert_id(db::$con));
        $is_new_conversation = true;

        if (!$identity['member']) {
            $_SESSION['chat']['site_conversation_id'] = (int) $conversation['id'];
        }
    }

    $sender_kind = $identity['member'] ? 'user' : 'visitor';
    $sender_user_id = $identity['member'] ? (int) USER_ID : 0;

    db("INSERT INTO chat_messages
            (conversation_id, sender_kind, sender_user_id, body, created_at)
        VALUES
            ('" . e((int) $conversation['id']) . "', '" . $sender_kind . "', '" . e($sender_user_id) . "', '" . e($body) . "', '" . e($now) . "')");

    $message_id = mysqli_insert_id(db::$con);
    $preview = mb_substr(str_replace(array("\r", "\n"), ' ', $body), 0, 120);

    db("UPDATE chat_conversations SET
            last_message_id = '" . e($message_id) . "',
            last_message_at = '" . e($now) . "',
            last_message_preview = '" . e($preview) . "',
            initiator_last_read_id = '" . e($message_id) . "',
            initiator_last_seen = '" . e($now) . "'
        WHERE id = '" . e((int) $conversation['id']) . "'");

    pg_chat_push_peer($conversation, $message_id, $sender_user_id);

    $messages = array(array(
        'id' => (int) $message_id,
        'kind' => $sender_kind,
        'mine' => true,
        'body' => $body,
        'created_at' => $now
    ));

    $offline_line = pg_chat_site_offline_alert($conversation, $is_new_conversation, $preview, $identity);

    if ($offline_line) {
        $messages[] = $offline_line;
    }

    return array('status' => 'success', 'data' => array(
        'conversation_id' => (int) $conversation['id'],
        'messages' => $messages,
        'operator_online' => pg_chat_site_operator_online()
    ));
}

// Does a visitor's line tell the operator that somebody writes while they are
// away? The first line of a chat does; a later one does when the staff had
// read everything before it, so a visitor who writes on and on rings once and
// one who comes back the next day is not left unheard. Pure.
//
// @param array $conversation  chat_conversations row as it was before the line
// @param bool  $is_new        the line opened the chat
function pg_chat_site_alert_due($conversation, $is_new)
{
    return $is_new || ((int) $conversation['target_last_read_id'] >= (int) $conversation['last_message_id']);
}

// The visitor wrote while the operator is away: the thread says so, the
// operator gets a bell line and, when the setting is on, an e-mail. Returns
// the thread's line as the bubble draws it, null when nothing is due.
function pg_chat_site_offline_alert($conversation, $is_new, $preview, $identity)
{
    if (pg_chat_site_operator_online() || !pg_chat_site_alert_due($conversation, $is_new)) {
        return null;
    }

    $now = time();
    $offline_note = 'We are offline right now. Leave a message and we will get back to you.';

    db("INSERT INTO chat_messages
            (conversation_id, sender_kind, sender_user_id, body, created_at)
        VALUES
            ('" . e((int) $conversation['id']) . "', 'system', '0', '" . e($offline_note) . "', '" . e($now) . "')");

    $system_message_id = mysqli_insert_id(db::$con);

    db("UPDATE chat_conversations SET
            last_message_id = '" . e($system_message_id) . "',
            initiator_last_read_id = '" . e($system_message_id) . "'
        WHERE id = '" . e((int) $conversation['id']) . "'");

    $operator = pg_chat_site_operator();

    // The bell notification goes to the operator; it stays in the panel
    // until read. Nobody is told while the chosen person cannot sign in.
    if ($operator && function_exists('create_notification')) {
        create_notification(array(
            'action' => 'custom',
            // Stored raw; pg_notification_display() escapes it for the panel.
            'title' => pg_log_lang(array('string' => 'New site chat message')) . ': ' . $preview,
            'send_to' => pg_chat_bell_mark($conversation['id']),
            'user' => $operator['username']
        ));
    }

    // Email: silently skipped when no address is configured.
    if ($operator && defined('CHAT_OFFLINE_EMAIL') && CHAT_OFFLINE_EMAIL
        && isset($operator['email_address']) && $operator['email_address'] != ''
        && function_exists('email')
    ) {
        // PHPMailer rejects an empty From address, so one must always be
        // supplied — an anonymous visitor may not have entered an email.
        // From is the site's own address (falling back to the operator's)
        // so SPF/DKIM stay valid; the visitor's address, when present and
        // valid, goes into Reply-To so the operator can reply directly.
        $from_email_address = (defined('EMAIL_ADDRESS') && EMAIL_ADDRESS != '')
            ? EMAIL_ADDRESS
            : $operator['email_address'];

        $reply_to = ($identity['email'] != '' && filter_var($identity['email'], FILTER_VALIDATE_EMAIL))
            ? $identity['email']
            : '';

        email(array(
            'to' => $operator['email_address'],
            'from_email_address' => $from_email_address,
            'from_name' => (defined('TITLE') && TITLE != '') ? TITLE : lang('Live Support'),
            'reply_to' => $reply_to,
            'subject' => pg_log_lang(array('string' => 'New site chat message')),
            // The conversation itself on the chat page, as the push
            // banners lead (pg_chat_unread_for_push()).
            'body' => $preview . "\n\n" . URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/conversations.php?chat=' . (int) $conversation['id'],
            // The visitor's message does not wait on the mail server.
            'source' => 'system',
            'queue' => true
        ));
    }

    return array(
        'id' => (int) $system_message_id,
        'kind' => 'system',
        'mine' => false,
        'body' => pg_chat_own_line($offline_note),
        'created_at' => $now
    );
}

function pg_chat_site_poll($conversation_id, $since_id, $typing, $seen = true)
{
    $conversation = pg_chat_site_own_conversation($conversation_id);

    if (!$conversation) {
        return array('status' => 'error', 'code' => 'gone', 'message' => lang('Conversation not found.'));
    }

    $now = time();

    // Background poll while the window is CLOSED ($seen = false) serves the
    // badge/sound only: no message bodies are fetched, the read cursor and
    // presence are NOT written — otherwise messages would show as "seen" on
    // the operator side without ever being opened, and the unread badge
    // would never light up.
    if (!$seen) {
        $unread = 0;

        if ($conversation['status'] == 'closed') {
            $unread = pg_chat_site_answers_unread($conversation);
        } elseif ((int) $conversation['last_message_id'] > (int) $conversation['initiator_last_read_id']) {
            $unread = (int) db_value("
                SELECT COUNT(*) FROM chat_messages
                WHERE conversation_id = '" . e((int) $conversation['id']) . "'
                    AND id > '" . e((int) $conversation['initiator_last_read_id']) . "'");
        }

        return array('status' => 'success', 'data' => array(
            'status' => $conversation['status'],
            'messages' => array(),
            'operator_online' => pg_chat_site_operator_online(),
            'peer_typing' => false,
            'peer_read_id' => (int) $conversation['target_last_read_id'],
            'unread' => $unread
        ));
    }

    $messages = pg_chat_site_messages($conversation['id'], $since_id);

    // With the window open the poll is already arriving: the read cursor is
    // advanced and presence is written throttled (same rules as the
    // backend).
    db("UPDATE chat_conversations SET initiator_last_read_id = last_message_id
        WHERE id = '" . e((int) $conversation['id']) . "'
            AND last_message_id > initiator_last_read_id");

    db("UPDATE chat_conversations SET initiator_last_seen = '" . e($now) . "'
        WHERE id = '" . e((int) $conversation['id']) . "'
            AND ('" . e($now) . "' - initiator_last_seen) > 30");

    $peer_typing = false;

    if (pg_chat_typing_ready()) {
        if ($typing) {
            db("UPDATE chat_conversations SET initiator_typing_until = '" . e($now + 8) . "'
                WHERE id = '" . e((int) $conversation['id']) . "'
                    AND initiator_typing_until < '" . e($now + 5) . "'");
        } else {
            db("UPDATE chat_conversations SET initiator_typing_until = 0
                WHERE id = '" . e((int) $conversation['id']) . "'
                    AND initiator_typing_until > '" . e($now) . "'");
        }

        $peer_typing = (isset($conversation['target_typing_until']) && (int) $conversation['target_typing_until'] > $now);
    }

    return array('status' => 'success', 'data' => array(
        'status' => $conversation['status'],
        'messages' => $messages,
        'operator_online' => pg_chat_site_operator_online(),
        'peer_typing' => $peer_typing,
        'peer_read_id' => (int) $conversation['target_last_read_id'],
        'unread' => 0
    ));
}

// Visitor attachment upload. Rules:
//  - EXISTING open conversations only (at least one message must have been
//    written first) — a bot cannot upload as its opening move.
//  - Image/file permissions come from the site settings
//    (CHAT_ALLOW_IMAGES/FILES).
//  - Name + email are REQUIRED for anonymous visitors (when skipped, the
//    client shows the fields again as mandatory; the server also validates
//    here) and there is a 1-file-per-visitor limit.
//  - Images are limited per conversation (see below). The captcha must be
//    solved.
function pg_chat_site_attach($conversation_id, $name, $data)
{
    if (!pg_chat_attachments_ready()) {
        return array('status' => 'error', 'message' => lang('Attachments are disabled.'));
    }

    $identity = pg_chat_site_identity();

    if (!$identity['member']
        && defined('CHAT_CAPTCHA') && CHAT_CAPTCHA
        && !pg_puzzle_captcha_solved('site_chat')
    ) {
        return array('status' => 'error', 'code' => 'captcha', 'message' => lang('Slide the piece into place to continue'));
    }

    $conversation = null;

    if ((int) $conversation_id > 0) {
        $conversation = pg_chat_site_own_conversation($conversation_id);
    }

    if (!$conversation) {
        $conversation = pg_chat_site_conversation();
    }

    if (!$conversation || $conversation['status'] != 'open') {
        return array('status' => 'error', 'message' => lang('Write a message first.'));
    }

    if (pg_chat_site_rate_limited()) {
        return array('status' => 'error', 'message' => lang('You are sending messages too quickly. Please wait a moment.'));
    }

    $allow_images = (defined('CHAT_ALLOW_IMAGES') && CHAT_ALLOW_IMAGES) ? true : false;
    $allow_files = (defined('CHAT_ALLOW_FILES') && CHAT_ALLOW_FILES) ? true : false;
    $allow_audio = pg_chat_audio_allowed();

    $kind = pg_chat_upload_kind($name);

    if ($kind == ''
        || ($kind == 'image' && !$allow_images)
        || ($kind == 'file' && !$allow_files)
        || ($kind == 'audio' && !$allow_audio)
    ) {
        return array('status' => 'error', 'message' => lang('This file type is not allowed.'));
    }

    // No name-and-email gate here. A visitor reaches this point only after
    // the captcha and the first message, and the two fields take whatever
    // is typed into them - two scribbled characters passed the old check as
    // easily as a real address did. It cost the honest visitor a puzzling
    // refusal and cost an attacker nothing.

    // The visitor side's existing attachments in this conversation (for
    // the limits).
    $sender_condition = $identity['member']
        ? "sender_kind = 'user' AND sender_user_id = '" . e((int) USER_ID) . "'"
        : "sender_kind = 'visitor'";

    if ($kind == 'file') {
        $file_count = (int) db_value("
            SELECT COUNT(*) FROM chat_messages
            WHERE conversation_id = '" . e((int) $conversation['id']) . "'
                AND attachment_kind = 'file'
                AND " . $sender_condition);

        if ($file_count >= 1) {
            return array('status' => 'error', 'message' => lang('File limit reached for this conversation.'));
        }
    } else {
        // Images and voice notes share the ceiling from the site settings
        // (default 5, min 1) but are counted separately: five pictures and
        // five recordings, not five of the two together.
        $media_limit = defined('CHAT_VISITOR_IMAGE_LIMIT') ? max(1, (int) CHAT_VISITOR_IMAGE_LIMIT) : 5;

        $media_count = (int) db_value("
            SELECT COUNT(*) FROM chat_messages
            WHERE conversation_id = '" . e((int) $conversation['id']) . "'
                AND attachment_kind = '" . e($kind) . "'
                AND " . $sender_condition);

        if ($media_count >= $media_limit) {
            return array('status' => 'error', 'message' => lang('File limit reached for this conversation.'));
        }
    }

    $stored = pg_chat_store_upload($name, $data, $allow_images, $allow_files, $allow_audio);

    if (isset($stored['error'])) {
        return array('status' => 'error', 'message' => $stored['error']);
    }

    $sender_kind = $identity['member'] ? 'user' : 'visitor';
    $sender_user_id = $identity['member'] ? (int) USER_ID : 0;

    $payload = pg_chat_insert_attachment_message($conversation, 'initiator', $sender_kind, $sender_user_id, $stored);
    // The open window's next poll brings the thread's offline line.
    pg_chat_site_offline_alert($conversation, false, mb_substr($stored['display_name'], 0, 120), $identity);
    $payload['operator_online'] = pg_chat_site_operator_online();

    return array('status' => 'success', 'data' => $payload);
}

// CSRF for site actions: everything except bootstrap requires the session
// token (initialize_token() generates one for every visitor; bootstrap
// hands it to the client).
function pg_chat_site_token_ok($request)
{
    return (isset($request['token'])
        && isset($_SESSION['software']['token'])
        && $_SESSION['software']['token'] != ''
        && (string) $request['token'] === (string) $_SESSION['software']['token']);
}

function pg_chat_handle_site_action($action, $request)
{
    if (!pg_chat_site_enabled() && !pg_chat_site_continues($action)) {
        return array('status' => 'error', 'message' => lang('Chat is not available right now.'));
    }

    // Every field of these calls holds one value: a list counts as not sent,
    // or the word "Array" would be the visitor's name.
    $request = array_filter((array) $request, 'is_scalar');

    if ($action != 'site_chat_bootstrap' && !pg_chat_site_token_ok($request)) {
        return array('status' => 'error', 'message' => pg_session_refusal_message($_COOKIE));
    }

    $conversation_id = isset($request['conversation_id']) ? (int) $request['conversation_id'] : 0;

    switch ($action) {

        case 'site_chat_bootstrap':
            $identity = pg_chat_site_identity();
            $conversation = pg_chat_site_conversation() ?: pg_chat_site_closed_answer();

            $data = array(
                'token' => isset($_SESSION['software']['token']) ? $_SESSION['software']['token'] : '',
                'operator_online' => pg_chat_site_operator_online(),
                'welcome' => defined('CHAT_WELCOME_MESSAGE') ? CHAT_WELCOME_MESSAGE : '',
                'me' => $identity,
                'captcha_required' => (!$identity['member']
                    && defined('CHAT_CAPTCHA') && CHAT_CAPTCHA
                    && !pg_puzzle_captcha_solved('site_chat')),
                'conversation' => null
            );

            if ($conversation) {
                $data['conversation'] = array(
                    'id' => (int) $conversation['id'],
                    'status' => $conversation['status'],
                    'peer_read_id' => (int) $conversation['target_last_read_id'],
                    'messages' => pg_chat_site_messages($conversation['id'], 0)
                );

                // A closed chat is not polled: this is where its answer is seen.
                if ($conversation['status'] == 'closed') {
                    db("UPDATE chat_conversations SET initiator_last_read_id = last_message_id
                        WHERE id = '" . e((int) $conversation['id']) . "'
                            AND last_message_id > initiator_last_read_id");
                }
            }

            return array('status' => 'success', 'data' => $data);

        case 'site_chat_captcha':
            $op = isset($request['op']) ? $request['op'] : 'challenge';

            if ($op == 'verify') {
                return array('status' => 'success', 'data' => pg_puzzle_captcha_verify('site_chat', isset($request['position']) ? $request['position'] : -1));
            }

            return array('status' => 'success', 'data' => pg_puzzle_captcha_challenge('site_chat'));

        case 'site_chat_send':
            $body = isset($request['body']) ? $request['body'] : '';
            $page_url = isset($request['page_url']) ? $request['page_url'] : '';

            return pg_chat_site_send($conversation_id, $body, $page_url);

        case 'site_chat_poll':
            $since_id = isset($request['since_id']) ? (int) $request['since_id'] : 0;
            $typing = !empty($request['typing']);

            // When seen is absent (older cached client) the window is
            // assumed open — legacy behavior is preserved exactly.
            $seen = !isset($request['seen']) || !empty($request['seen']);

            return pg_chat_site_poll($conversation_id, $since_id, $typing, $seen);

        case 'site_chat_attach':
            $name = isset($request['name']) ? $request['name'] : '';
            $data = isset($request['data']) ? $request['data'] : '';

            return pg_chat_site_attach($conversation_id, $name, $data);

        case 'site_chat_update_identity':
            // A member's identity comes from the account; this endpoint is
            // for anonymous visitors.
            if (defined('USER_LOGGED_IN') && USER_LOGGED_IN) {
                return array('status' => 'success', 'data' => array('saved' => false));
            }

            $name = mb_substr(trim((string) (isset($request['name']) ? $request['name'] : '')), 0, 100);
            $email_address = pg_email_address_pasted(trim((string) (isset($request['email']) ? $request['email'] : '')));

            if ($email_address != '' && !filter_var($email_address, FILTER_VALIDATE_EMAIL)) {
                $email_address = '';
            }

            $_SESSION['chat']['site_name'] = $name;
            $_SESSION['chat']['site_email'] = mb_substr($email_address, 0, 255);

            $conversation = pg_chat_site_conversation();

            if ($conversation) {
                db("UPDATE chat_conversations SET
                        party_name = '" . e($_SESSION['chat']['site_name']) . "',
                        party_email = '" . e($_SESSION['chat']['site_email']) . "'
                    WHERE id = '" . e((int) $conversation['id']) . "'");
            }

            return array('status' => 'success', 'data' => array('saved' => true));
    }

    return array('status' => 'error', 'message' => lang('Unknown action.'));
}

// ── Site bubble rendering ────────────────────────────────────────────────
// Called by get_page_content.php just before </body>. Two different windows
// come out of this one function:
//
//  - VISITOR (signed out): the single-operator bubble, unchanged.
//  - MEMBER (signed in): the PANEL's chat, on the front of the site. The
//    same conversation list, the same people and the same chat_* endpoints
//    the panel window uses, so a conversation started in one place is
//    continued in the other. Nothing here grants rights: those endpoints
//    apply the pairing rule, the role gates and the ownership checks on
//    their own, exactly as they do for the panel.
//
// Frontend pages have no Bootstrap/jQuery guarantee, so both modes are
// FULLY self-contained: the CSS lives under the pg-chat-site (pgcs-*)
// prefix, the JS in its own file (chat_site.*.js) over XMLHttpRequest.
// Theme, color and icon come from the site settings; a visitor who never
// opens the chat causes no extra request.
function pg_chat_render_site_widget()
{
    $member = pg_chat_site_member_enabled();

    if (!$member && !pg_chat_site_enabled() && !pg_chat_site_continues()) {
        return '';
    }

    // A conversation started before signing in belongs to the account from
    // here on. Claimed at render time so it happens on the first page after
    // the login, whether or not the window is ever opened.
    if ($member) {
        pg_chat_adopt_session_conversation();
    }

    $identity = pg_chat_site_identity();

    $has_conversation = false;
    $unread = 0;
    $conversation_id = 0;

    if ($member) {
        // The member's badge is the panel's badge: every open conversation
        // of theirs with something unread, in either channel.
        $unread = pg_chat_unread_total();
    } elseif (!empty($_SESSION['chat']['site_conversation_id'])) {
        // A single indexed read so visitors with a conversation get the
        // unread badge on the bubble - anonymous visitors who never used the
        // chat cause no query at all.
        $conversation = pg_chat_site_conversation() ?: pg_chat_site_closed_answer();

        if ($conversation) {
            $has_conversation = true;
            $conversation_id = (int) $conversation['id'];

            // Badge count: only counted when the cursor is behind. Handing
            // the id to the client does not loosen ownership - every
            // request re-validates against the session
            // (pg_chat_site_own_conversation).
            if ($conversation['status'] == 'closed') {
                $unread = pg_chat_site_answers_unread($conversation);
            } elseif ((int) $conversation['last_message_id'] > (int) $conversation['initiator_last_read_id']) {
                $unread = (int) db_value("
                    SELECT COUNT(*) FROM chat_messages
                    WHERE conversation_id = '" . e($conversation_id) . "'
                        AND id > '" . e((int) $conversation['initiator_last_read_id']) . "'");
            }
        }
    }

    $theme = defined('CHAT_WIDGET_THEME') ? CHAT_WIDGET_THEME : 'auto';

    if (!in_array($theme, array('auto', 'light', 'dark'), true)) {
        $theme = 'auto';
    }

    $color = defined('CHAT_WIDGET_COLOR') ? CHAT_WIDGET_COLOR : '#0d6efd';

    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
        $color = '#0d6efd';
    }

    $icon = defined('CHAT_WIDGET_ICON') ? CHAT_WIDGET_ICON : 'chat';

    if (!in_array($icon, array('chat', 'support', 'help'), true)) {
        $icon = 'chat';
    }

    // Bubble label from the settings (2026.4.2), e.g. "Technical Support",
    // "Sales". Empty falls back to the language file's "Live Support".
    $widget_label = (defined('CHAT_WIDGET_TITLE') && trim((string) CHAT_WIDGET_TITLE) != '')
        ? trim((string) CHAT_WIDGET_TITLE)
        : lang('Live Support');

    // What this side of the wire may upload. Members are panel users and
    // follow the panel's rule (the schema decides); visitors follow the
    // three site switches. One shape for both so the client has a single
    // test, and the accept list is built from the server's own allowlist.
    if ($member) {
        $allow_images = pg_chat_attachments_ready();
        $allow_files = pg_chat_attachments_ready();
        $allow_audio = pg_chat_audio_ready();
    } else {
        $allow_images = (defined('CHAT_ALLOW_IMAGES') && CHAT_ALLOW_IMAGES && pg_chat_attachments_ready()) ? true : false;
        $allow_files = (defined('CHAT_ALLOW_FILES') && CHAT_ALLOW_FILES && pg_chat_attachments_ready()) ? true : false;
        $allow_audio = pg_chat_audio_allowed();
    }

    $accept_kinds = array();

    if ($allow_images) {
        $accept_kinds[] = 'image';
    }

    if ($allow_files) {
        $accept_kinds[] = 'file';
    }

    if ($allow_audio) {
        $accept_kinds[] = 'audio';
    }

    $config = array(
        'api_url' => PATH . SOFTWARE_DIRECTORY . '/api.php',
        'token' => isset($_SESSION['software']['token']) ? $_SESSION['software']['token'] : '',
        'member_mode' => $member,
        'member' => $identity['member'],
        'theme' => $theme,
        'unread' => $unread,
        // The longest message pg_chat_check_body() takes.
        'max_length' => pg_chat_max_length(),
        'attach' => array(
            'images' => $allow_images,
            'files' => $allow_files,
            'audio' => $allow_audio,
            'accept' => pg_chat_accept_list($accept_kinds),
            'max' => 5242880
        )
    );

    if ($member) {
        $config['me'] = array('id' => (int) USER_ID, 'role' => (int) USER_ROLE);
        // Same cadence as the panel's chat page: the badge is cheap, the open
        // conversation is not.
        $config['poll'] = array('badge' => 60, 'list' => 15, 'conversation' => 5);
        // Presence heartbeat. The panel writes user_online_timestamp on
        // every page load; a member who spends the afternoon on the front of
        // the site never loads one, and would sit in the staff list as
        // offline while typing. Same period as the panel's own check.
        $config['heartbeat'] = 50;
        $config['urls'] = array('panel' => PATH . SOFTWARE_DIRECTORY . '/welcome.php');
        $config['strings'] = array_merge(pg_chat_panel_strings(), array(
            'title' => (defined('TITLE') && TITLE != '') ? TITLE : $widget_label,
            'subtitle' => $widget_label,
            'unavailable' => lang('Chat is not available right now.'),
            'connection' => lang('Could not be sent. Check your internet connection and try again.')
        ));
    } else {
        $config['name'] = $identity['name'];
        $config['email'] = $identity['email'];
        $config['welcome'] = defined('CHAT_WELCOME_MESSAGE') ? CHAT_WELCOME_MESSAGE : '';
        $config['has_conversation'] = $has_conversation;
        $config['conversation_id'] = $conversation_id;
        $config['strings'] = array(
            'title' => (defined('TITLE') && TITLE != '') ? TITLE : $widget_label,
            'subtitle' => $widget_label,
            'online' => lang('Online'),
            'offline' => lang('Offline'),
            'offline_note' => lang('We are offline right now. Leave a message and we will get back to you.'),
            'placeholder' => lang('Write your message'),
            'send' => lang('Send'),
            'identity_invite' => lang('Leave your name and email and we can help you better.'),
            'name_placeholder' => lang('Your name (optional)'),
            'email_placeholder' => lang('Your email (optional)'),
            'captcha_hint' => lang('Slide the piece into place to continue'),
            'captcha_fail' => lang('Verification failed. Please try again.'),
            'captcha_locked' => lang('Too many attempts. Please wait a moment.'),
            'typing' => lang('Typing'),
            'closed' => lang('This conversation is closed.'),
            'unavailable' => lang('Chat is not available right now.'),
            'connection' => lang('Could not be sent. Check your internet connection and try again.'),
            'attach' => lang('Attach File'),
            'file_too_big' => lang('File is too large.'),
            'file_type' => lang('This file type is not allowed.'),
            'write_first' => lang('Write a message first.'),
            // "Delivered" is the shipping-delivery language key; the chat
            // tick uses its own keys.
            'delivered' => lang('Message delivered'),
            'seen' => lang('Message seen'),
            'new_chat' => lang('Start New Chat'),
            // Composer toolbar (2026.4.5).
            'emoji' => lang('Emoji'),
            'recent' => lang('Recently used'),
            'voice_message' => lang('Record voice message'),
            'stop_recording' => lang('Stop recording'),
            'discard_recording' => lang('Discard recording'),
            'mic_denied' => lang('Microphone permission was denied.'),
            'mic_unsupported' => lang('Voice recording is not supported in this browser.')
        );
    }

    $js_file = 'chat_site.' . ENVIRONMENT_SUFFIX . '.js';
    $js_url = PATH . SOFTWARE_DIRECTORY . '/' . $js_file . '?v=' . @filemtime(dirname(__FILE__) . '/' . $js_file);

    // Bubble icon: inline SVG — no external request, works in every theme.
    $icons = array(
        'chat' => '<svg viewBox="0 0 24 24" width="26" height="26" fill="currentColor" aria-hidden="true"><path d="M4 4h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H8l-5 4V6a2 2 0 0 1 2-2z"/></svg>',
        'support' => '<svg viewBox="0 0 24 24" width="26" height="26" fill="currentColor" aria-hidden="true"><path d="M12 2a8 8 0 0 0-8 8v5a3 3 0 0 0 3 3h1v-7H6v-1a6 6 0 1 1 12 0v1h-2v7h2a4.4 4.4 0 0 1-3.6 2.1 1.5 1.5 0 1 0 .1 1.9A6.4 6.4 0 0 0 20 16.6V10a8 8 0 0 0-8-8z"/></svg>',
        'help' => '<svg viewBox="0 0 24 24" width="26" height="26" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm1 17h-2v-2h2v2zm1.8-7.3-.9.9c-.6.6-.9 1-.9 2.4h-2v-.5c0-1.1.3-1.9.9-2.5l1.2-1.2a1.9 1.9 0 0 0-1.3-3.3 2 2 0 0 0-2 2h-2a4 4 0 1 1 7 2.2z"/></svg>'
    );

    $output = '
<div id="pg-chat-site" data-theme="' . h($theme) . '"' . ($member ? ' data-mode="member"' : '') . ' style="--pinegrap-chat-accent: ' . h($color) . ';"></div>
<style>
/* ── Isolation ──────────────────────────────────────────────────────────
   The widget is dropped into a stylesheet written by somebody else. Every declaration
   below carries !important and every selector is anchored to the id of the widget
   id, which together outrank anything a theme declares about buttons, text
   areas, links or scrollbars. The blanket rule underneath neutralises the
   handful of INHERITED properties a theme sets far away and which would
   otherwise arrive here unannounced - an uppercase transform on every form
   control being the usual one. SVG is excluded: the size and colour of an icon
   come from presentation attributes that a reset would throw away.

   Text, and the boxes it has to fit in, are max(px, rem): the rem follows the
   text size of the browser, the px keeps the size on a design whose root is
   smaller than 16 px. */
#pg-chat-site *:not(svg):not(svg *) { box-sizing: border-box !important; margin: 0 !important; padding: 0 !important; font-family: inherit !important; text-transform: none !important; letter-spacing: normal !important; word-spacing: normal !important; text-indent: 0 !important; text-shadow: none !important; float: none !important; list-style: none !important; }
#pg-chat-site ::-webkit-scrollbar { width: 8px !important; height: 8px !important; background: transparent !important; }
#pg-chat-site ::-webkit-scrollbar-button { display: none !important; width: 0 !important; height: 0 !important; }
#pg-chat-site ::-webkit-scrollbar-track { background: transparent !important; border: 0 !important; box-shadow: none !important; }
#pg-chat-site ::-webkit-scrollbar-thumb { background: var(--pinegrap-chat-border) !important; border: 0 !important; border-radius: 4px !important; }
#pg-chat-site ::-webkit-scrollbar-corner { background: transparent !important; }

#pg-chat-site { position: fixed !important; z-index: 2147483000 !important; right: 20px !important; bottom: calc(20px + env(safe-area-inset-bottom, 0px) + var(--pinegrap-chat-exit, 0px)) !important; font-family: -apple-system, "Segoe UI", Roboto, Arial, sans-serif !important; font-size: max(14px, .875rem) !important; line-height: 1.4 !important; font-weight: 400 !important; font-style: normal !important; text-align: start !important; scrollbar-width: thin !important;
  --pinegrap-chat-bg: #ffffff; --pinegrap-chat-text: #1f2329; --pinegrap-chat-muted: #6b7280; --pinegrap-chat-border: #e5e7eb; --pinegrap-chat-peer-bubble: #f0f2f5; }
/* Closed, the button gives way to the open cookie notice (pg_consent.js
   make_room() sets the lift and the no-room class) and lies under it. */
#pg-chat-site:not(.pinegrap-chat-open) { z-index: 2147482999 !important; bottom: calc(20px + env(safe-area-inset-bottom, 0px) + var(--pinegrap-chat-exit, 0px) + var(--pinegrap-chat-lift, 0px)) !important; }
#pg-chat-site.pinegrap-chat-no-room:not(.pinegrap-chat-open) { visibility: hidden !important; }
/* A kiosk\'s Exit button (frontend.src.js) has this corner. */
body:has(#software_kiosk_logout_button) #pg-chat-site { --pinegrap-chat-exit: 64px; }
#pg-chat-site[data-theme="dark"] { --pinegrap-chat-bg: #1f2329; --pinegrap-chat-text: #e5e7eb; --pinegrap-chat-muted: #9ca3af; --pinegrap-chat-border: #374151; --pinegrap-chat-peer-bubble: #2b3138; }
#pg-chat-site .pinegrap-chat-bubble { width: 56px !important; height: 56px !important; border: 0 !important; border-radius: 50% !important; cursor: pointer !important; color: #fff !important; background: var(--pinegrap-chat-accent) !important; box-shadow: 0 6px 20px rgba(0,0,0,.28) !important; display: flex !important; align-items: center !important; justify-content: center !important; position: relative !important; }
#pg-chat-site .pinegrap-chat-badge { position: absolute !important; top: -5px !important; right: -5px !important; min-width: max(18px, 1.125rem) !important; height: max(18px, 1.125rem) !important; border-radius: max(9px, .5625rem) !important; background: #dc3545 !important; color: #fff !important; font-size: max(11px, .6875rem) !important; font-weight: 700 !important; line-height: max(14px, .875rem) !important; padding: 0 4px !important; border: 2px solid #fff !important; display: none !important; align-items: center !important; justify-content: center !important; }
#pg-chat-site .pinegrap-chat-window { position: absolute !important; right: 0 !important; bottom: 70px !important; width: max(340px, 21.25rem) !important; max-width: calc(100vw - 32px) !important; height: max(480px, 30rem) !important; max-height: calc(100vh - 110px - env(safe-area-inset-bottom, 0px) - var(--pinegrap-chat-exit, 0px)) !important; background: var(--pinegrap-chat-bg) !important; color: var(--pinegrap-chat-text) !important; border: 1px solid var(--pinegrap-chat-border) !important; border-radius: 14px !important; box-shadow: 0 12px 40px rgba(0,0,0,.25) !important; display: none !important; flex-direction: column !important; overflow: hidden !important; overscroll-behavior: contain !important; }
#pg-chat-site.pinegrap-chat-open .pinegrap-chat-window { display: flex !important; }
#pg-chat-site .pinegrap-chat-header { background: var(--pinegrap-chat-accent) !important; color: #fff !important; padding: 12px 44px 12px 14px !important; position: relative !important; flex: 0 0 auto !important; }
#pg-chat-site .pinegrap-chat-close { position: absolute !important; inset-inline-end: 8px !important; top: 10px !important; width: 30px !important; height: 30px !important; border: 0 !important; background: transparent !important; color: #fff !important; font-size: max(17px, 1.0625rem) !important; line-height: 1 !important; cursor: pointer !important; opacity: .85 !important; }
#pg-chat-site .pinegrap-chat-close:hover { opacity: 1 !important; }
#pg-chat-site .pinegrap-chat-header strong { display: block !important; font-size: max(15px, .9375rem) !important; font-weight: 700 !important; color: #fff !important; overflow: hidden !important; text-overflow: ellipsis !important; white-space: nowrap !important; }
#pg-chat-site .pinegrap-chat-status { font-size: max(12px, .75rem) !important; opacity: .9 !important; color: #fff !important; overflow: hidden !important; text-overflow: ellipsis !important; white-space: nowrap !important; }
#pg-chat-site .pinegrap-chat-offline-note { background: #fff3cd !important; color: #664d03 !important; font-size: max(12px, .75rem) !important; padding: 8px 12px !important; border-bottom: 1px solid var(--pinegrap-chat-border) !important; flex: 0 0 auto !important; }
#pg-chat-site[data-theme="dark"] .pinegrap-chat-offline-note { background: #4a3f12 !important; color: #ffe69c !important; }
#pg-chat-site .pinegrap-chat-messages { flex: 1 1 auto !important; overflow-y: auto !important; padding: 10px 12px !important; overscroll-behavior: contain !important; }
#pg-chat-site .pinegrap-chat-row { display: flex !important; margin-bottom: 6px !important; }
#pg-chat-site .pinegrap-chat-msg { max-width: 82% !important; padding: 7px 11px !important; border-radius: 14px !important; white-space: pre-wrap !important; unicode-bidi: plaintext !important; overflow-wrap: break-word !important; font-size: max(13px, .8125rem) !important; }
#pg-chat-site .pinegrap-chat-mine { margin-inline-start: auto !important; background: var(--pinegrap-chat-accent) !important; color: #fff !important; border-end-end-radius: 4px !important; }
#pg-chat-site .pinegrap-chat-tick { display: inline-block !important; margin-inline-start: 7px !important; font-size: max(11px, .6875rem) !important; line-height: 1 !important; color: rgba(255,255,255,.65) !important; letter-spacing: -2px !important; white-space: nowrap !important; vertical-align: baseline !important; }
#pg-chat-site .pinegrap-chat-tick-seen { color: #9ff3ff !important; }
#pg-chat-site .pinegrap-chat-newchat { display: block !important; margin: 2px auto 6px !important; border: 1px solid var(--pinegrap-chat-border) !important; background: var(--pinegrap-chat-bg) !important; color: var(--pinegrap-chat-accent) !important; border-radius: 999px !important; padding: 5px 14px !important; font-size: max(12px, .75rem) !important; font-weight: 600 !important; cursor: pointer !important; }
#pg-chat-site .pinegrap-chat-newchat:hover { border-color: var(--pinegrap-chat-accent) !important; }
#pg-chat-site .pinegrap-chat-peer { margin-inline-end: auto !important; background: var(--pinegrap-chat-peer-bubble) !important; color: var(--pinegrap-chat-text) !important; border-end-start-radius: 4px !important; }
#pg-chat-site .pinegrap-chat-system { margin: 0 auto !important; background: transparent !important; color: var(--pinegrap-chat-muted) !important; font-size: max(12px, .75rem) !important; text-align: center !important; }
#pg-chat-site .pinegrap-chat-typing { font-size: max(12px, .75rem) !important; color: var(--pinegrap-chat-muted) !important; padding: 0 14px 4px !important; display: none !important; flex: 0 0 auto !important; }
/* The name and e-mail are asked for AFTER the first message, and then only
   as one quiet line; the two fields appear when it is clicked. Nothing is
   asked of somebody who has not said anything yet. */
#pg-chat-site .pinegrap-chat-identity { display: none !important; flex-direction: column !important; gap: 6px !important; padding: 8px 12px !important; border-top: 1px solid var(--pinegrap-chat-border) !important; flex: 0 0 auto !important; }
#pg-chat-site .pinegrap-chat-identity.pinegrap-chat-on { display: flex !important; }
#pg-chat-site .pinegrap-chat-identity-invite { border: 0 !important; background: transparent !important; color: var(--pinegrap-chat-muted) !important; font-size: max(11.5px, .71875rem) !important; line-height: 1.35 !important; text-align: start !important; cursor: pointer !important; padding: 0 !important; text-transform: none !important; }
#pg-chat-site .pinegrap-chat-identity-invite:hover { color: var(--pinegrap-chat-accent) !important; }
#pg-chat-site .pinegrap-chat-identity-fields { display: none !important; flex-direction: column !important; gap: 6px !important; }
#pg-chat-site .pinegrap-chat-identity.pinegrap-chat-expanded .pinegrap-chat-identity-fields { display: flex !important; }
#pg-chat-site .pinegrap-chat-identity.pinegrap-chat-expanded .pinegrap-chat-identity-invite { display: none !important; }
#pg-chat-site .pinegrap-chat-identity input { width: 100% !important; border: 1px solid var(--pinegrap-chat-border) !important; background: var(--pinegrap-chat-bg) !important; color: var(--pinegrap-chat-text) !important; border-radius: 8px !important; padding: 6px 9px !important; font-size: max(12px, .75rem) !important; line-height: 1.4 !important; height: auto !important; min-height: 0 !important; box-shadow: none !important; outline: 0 !important; text-align: start !important; vertical-align: middle !important; -webkit-appearance: none !important; appearance: none !important; }
#pg-chat-site .pinegrap-chat-identity input.pinegrap-chat-required { border-color: #dc3545 !important; }
#pg-chat-site .pinegrap-chat-msg img { max-width: 100% !important; width: auto !important; height: auto !important; border-radius: 10px !important; display: block !important; cursor: pointer !important; }
#pg-chat-site .pinegrap-chat-msg audio { display: block !important; width: 210px !important; max-width: 100% !important; height: 34px !important; margin-top: 3px !important; }
#pg-chat-site .pinegrap-chat-msg a.pinegrap-chat-file { display: inline-flex !important; align-items: center !important; gap: 7px !important; color: inherit !important; text-decoration: none !important; word-break: break-all !important; background: transparent !important; }
#pg-chat-site .pinegrap-chat-msg a.pinegrap-chat-file:hover span.pinegrap-chat-file-name { text-decoration: underline !important; }
#pg-chat-site .pinegrap-chat-file-ext { flex-shrink: 0 !important; display: inline-flex !important; align-items: center !important; justify-content: center !important; min-width: max(36px, 2.25rem) !important; height: max(22px, 1.375rem) !important; padding: 0 6px !important; border-radius: 6px !important; background: rgba(0,0,0,.14) !important; font-size: max(10px, .625rem) !important; font-weight: 700 !important; letter-spacing: .4px !important; text-transform: uppercase !important; }
#pg-chat-site .pinegrap-chat-mine .pinegrap-chat-file-ext { background: rgba(255,255,255,.22) !important; }

/* ── Composer ──────────────────────────────────────────────────────────
   One framed box holding the text area with the tool row underneath it:
   attach, emoji, microphone on the left, the round send button on the
   right. Both modes use it. The text area is written out property by
   property rather than trusting a reset, because it is the one control a
   theme is certain to have opinions about. */
#pg-chat-site .pinegrap-chat-compose { padding: 10px 12px !important; border-top: 1px solid var(--pinegrap-chat-border) !important; flex: 0 0 auto !important; background: var(--pinegrap-chat-bg) !important; }
#pg-chat-site .pinegrap-chat-composer { border: 1px solid var(--pinegrap-chat-border) !important; border-radius: 14px !important; background: var(--pinegrap-chat-bg) !important; padding: 7px 8px 6px !important; transition: border-color .15s ease !important; box-shadow: none !important; }
#pg-chat-site .pinegrap-chat-composer.pinegrap-chat-focus { border-color: var(--pinegrap-chat-accent) !important; }
#pg-chat-site .pinegrap-chat-composer textarea { display: block !important; width: 100% !important; resize: none !important; border: 0 none !important; outline: 0 !important; background: transparent none !important; color: var(--pinegrap-chat-text) !important; font-family: inherit !important; font-size: max(13px, .8125rem) !important; font-weight: 400 !important; font-style: normal !important; line-height: 1.45 !important; letter-spacing: normal !important; text-transform: none !important; text-align: start !important; text-indent: 0 !important; height: auto !important; min-height: max(25px, 1.5625rem) !important; max-height: max(96px, 6rem) !important; padding: 1px 4px 5px !important; margin: 0 !important; overflow-y: hidden !important; box-shadow: none !important; border-radius: 0 !important; vertical-align: top !important; -webkit-appearance: none !important; appearance: none !important; }
#pg-chat-site .pinegrap-chat-composer textarea::placeholder { color: var(--pinegrap-chat-muted) !important; opacity: 1 !important; font-size: max(13px, .8125rem) !important; text-transform: none !important; letter-spacing: normal !important; }
#pg-chat-site .pinegrap-chat-composer textarea::-webkit-input-placeholder { color: var(--pinegrap-chat-muted) !important; opacity: 1 !important; font-size: max(13px, .8125rem) !important; text-transform: none !important; letter-spacing: normal !important; }
#pg-chat-site .pinegrap-chat-composer textarea::-moz-placeholder { color: var(--pinegrap-chat-muted) !important; opacity: 1 !important; font-size: max(13px, .8125rem) !important; text-transform: none !important; letter-spacing: normal !important; }
#pg-chat-site .pinegrap-chat-tools { display: flex !important; align-items: center !important; gap: 1px !important; }
#pg-chat-site .pinegrap-chat-tool { flex-shrink: 0 !important; width: 30px !important; height: 30px !important; border: 0 !important; background: transparent !important; color: var(--pinegrap-chat-muted) !important; border-radius: 8px !important; cursor: pointer !important; display: flex !important; align-items: center !important; justify-content: center !important; box-shadow: none !important; }
#pg-chat-site .pinegrap-chat-tool:hover { background: var(--pinegrap-chat-peer-bubble) !important; color: var(--pinegrap-chat-text) !important; }
#pg-chat-site .pinegrap-chat-tool.pinegrap-chat-on { color: var(--pinegrap-chat-accent) !important; background: var(--pinegrap-chat-peer-bubble) !important; }
#pg-chat-site .pinegrap-chat-tools-grow { flex: 1 1 auto !important; }
#pg-chat-site .pinegrap-chat-send { flex-shrink: 0 !important; width: 32px !important; height: 32px !important; border: 0 !important; border-radius: 50% !important; background: var(--pinegrap-chat-accent) !important; color: #fff !important; cursor: pointer !important; display: flex !important; align-items: center !important; justify-content: center !important; box-shadow: none !important; padding: 0 !important; }
#pg-chat-site .pinegrap-chat-send:disabled { background: var(--pinegrap-chat-peer-bubble) !important; color: var(--pinegrap-chat-muted) !important; cursor: default !important; }

/* Recording replaces the tool row, so the microphone cannot be armed twice
   and the only two things on offer are stop and discard. */
#pg-chat-site .pinegrap-chat-rec { display: none !important; align-items: center !important; gap: 9px !important; padding: 0 2px !important; }
#pg-chat-site .pinegrap-chat-composer.pinegrap-chat-recording .pinegrap-chat-tools { display: none !important; }
#pg-chat-site .pinegrap-chat-composer.pinegrap-chat-recording .pinegrap-chat-rec { display: flex !important; }
#pg-chat-site .pinegrap-chat-composer.pinegrap-chat-recording textarea { display: none !important; }
#pg-chat-site .pinegrap-chat-rec-dot { width: 10px !important; height: 10px !important; border-radius: 50% !important; background: #dc3545 !important; animation: pinegrapChatPulse 1.1s ease-in-out infinite !important; }
#pg-chat-site .pinegrap-chat-rec-time { font-size: max(12.5px, .78125rem) !important; color: var(--pinegrap-chat-text) !important; font-variant-numeric: tabular-nums !important; }
@keyframes pinegrapChatPulse { 0%, 100% { opacity: 1; } 50% { opacity: .25; } }

/* Emoji palette: no external font or library, just the characters the
   browser already draws. */
#pg-chat-site .pinegrap-chat-emoji { display: none !important; border-top: 1px solid var(--pinegrap-chat-border) !important; padding: 6px 8px 8px !important; flex: 0 0 auto !important; }
#pg-chat-site .pinegrap-chat-emoji.pinegrap-chat-on { display: block !important; }
#pg-chat-site .pinegrap-chat-emoji-tabs { display: flex !important; gap: 1px !important; margin-bottom: 5px !important; overflow-x: auto !important; }
#pg-chat-site .pinegrap-chat-emoji-tab { flex-shrink: 0 !important; border: 0 !important; background: transparent !important; font-size: max(15px, .9375rem) !important; line-height: 1 !important; padding: 5px 7px !important; border-radius: 8px !important; cursor: pointer !important; opacity: .55 !important; }
#pg-chat-site .pinegrap-chat-emoji-tab.pinegrap-chat-on { opacity: 1 !important; background: var(--pinegrap-chat-peer-bubble) !important; }
#pg-chat-site .pinegrap-chat-emoji-grid { display: grid !important; grid-template-columns: repeat(8, 1fr) !important; gap: 1px !important; height: max(138px, 8.625rem) !important; overflow-y: auto !important; overscroll-behavior: contain !important; }
#pg-chat-site .pinegrap-chat-emoji-grid button { border: 0 !important; background: transparent !important; font-size: max(19px, 1.1875rem) !important; line-height: 1 !important; padding: 4px 0 !important; border-radius: 8px !important; cursor: pointer !important; }
#pg-chat-site .pinegrap-chat-emoji-grid button:hover { background: var(--pinegrap-chat-peer-bubble) !important; }

/* ── Puzzle captcha (anonymous visitors) ─────────────────────────────── */
#pg-chat-site .pinegrap-chat-captcha { padding: 12px 14px !important; border-top: 1px solid var(--pinegrap-chat-border) !important; display: none !important; flex: 0 0 auto !important; }
#pg-chat-site .pinegrap-chat-captcha-hint { font-size: max(12px, .75rem) !important; color: var(--pinegrap-chat-muted) !important; margin-bottom: 8px !important; }
#pg-chat-site .pinegrap-chat-cimg { position: relative !important; height: 96px !important; border-radius: 10px !important; overflow: hidden !important; background: var(--pinegrap-chat-peer-bubble) !important; touch-action: none !important; user-select: none !important; -webkit-user-select: none !important; }
#pg-chat-site .pinegrap-chat-hole { position: absolute !important; top: 24px !important; width: 48px !important; height: 48px !important; background: rgba(0,0,0,.55) !important; }
#pg-chat-site .pinegrap-chat-piece { position: absolute !important; top: 24px !important; left: 0 !important; width: 48px !important; height: 48px !important; cursor: grab !important; touch-action: none !important; filter: drop-shadow(0 2px 5px rgba(0,0,0,.45)) !important; }
#pg-chat-site .pinegrap-chat-cimg.pinegrap-chat-solved .pinegrap-chat-hole { display: none !important; }
#pg-chat-site .pinegrap-chat-piece.pinegrap-chat-snap { transition: left .18s ease-out !important; }
#pg-chat-site .pinegrap-chat-error { color: #dc3545 !important; font-size: max(12px, .75rem) !important; margin-top: 6px !important; display: none !important; }

/* ── Member mode: list view ────────────────────────────────────────────── */
#pg-chat-site .pinegrap-chat-back { position: absolute !important; inset-inline-start: 6px !important; top: 10px !important; width: 30px !important; height: 30px !important; border: 0 !important; background: transparent !important; color: #fff !important; cursor: pointer !important; display: none !important; align-items: center !important; justify-content: center !important; opacity: .85 !important; }
#pg-chat-site .pinegrap-chat-back:hover { opacity: 1 !important; }
#pg-chat-site .pinegrap-chat-head-action { position: absolute !important; inset-inline-end: 40px !important; top: 10px !important; width: 30px !important; height: 30px !important; border: 0 !important; background: transparent !important; color: #fff !important; cursor: pointer !important; display: none !important; align-items: center !important; justify-content: center !important; opacity: .85 !important; }
#pg-chat-site .pinegrap-chat-head-action:hover { opacity: 1 !important; }
#pg-chat-site .pinegrap-chat-list { flex: 1 1 auto !important; overflow-y: auto !important; overscroll-behavior: contain !important; display: none !important; }
#pg-chat-site .pinegrap-chat-tabs { display: flex !important; gap: 4px !important; padding: 8px 8px 2px !important; }
#pg-chat-site .pinegrap-chat-tab { flex: 1 1 0 !important; border: 0 !important; background: transparent !important; color: var(--pinegrap-chat-muted) !important; font-size: max(12.5px, .78125rem) !important; font-weight: 600 !important; padding: 6px 8px !important; border-radius: 9px !important; cursor: pointer !important; }
#pg-chat-site .pinegrap-chat-tab.pinegrap-chat-on { color: var(--pinegrap-chat-accent) !important; background: var(--pinegrap-chat-peer-bubble) !important; }
#pg-chat-site .pinegrap-chat-item { display: flex !important; align-items: center !important; gap: 9px !important; padding: 7px 9px !important; margin: 2px 6px !important; border-radius: 11px !important; cursor: pointer !important; }
#pg-chat-site .pinegrap-chat-item:hover { background: var(--pinegrap-chat-peer-bubble) !important; }
#pg-chat-site .pinegrap-chat-ava-wrap { position: relative !important; flex-shrink: 0 !important; }
#pg-chat-site .pinegrap-chat-ava { width: max(34px, 2.125rem) !important; height: max(34px, 2.125rem) !important; border-radius: 50% !important; object-fit: cover !important; display: block !important; }
#pg-chat-site .pinegrap-chat-ava-letter { width: max(34px, 2.125rem) !important; height: max(34px, 2.125rem) !important; border-radius: 50% !important; display: flex !important; align-items: center !important; justify-content: center !important; background: var(--pinegrap-chat-peer-bubble) !important; color: var(--pinegrap-chat-muted) !important; font-size: max(14px, .875rem) !important; font-weight: 700 !important; }
#pg-chat-site .pinegrap-chat-dot { position: absolute !important; inset-inline-end: -1px !important; bottom: -1px !important; width: 11px !important; height: 11px !important; border-radius: 50% !important; border: 2px solid var(--pinegrap-chat-bg) !important; }
#pg-chat-site .pinegrap-chat-dot-online { background: #10b981 !important; }
#pg-chat-site .pinegrap-chat-dot-away { background: #f59e0b !important; }
#pg-chat-site .pinegrap-chat-dot-offline { background: #a1a1a1 !important; }
#pg-chat-site .pinegrap-chat-item-main { flex: 1 1 auto !important; min-width: 0 !important; }
#pg-chat-site .pinegrap-chat-item-name { font-size: max(13px, .8125rem) !important; overflow: hidden !important; text-overflow: ellipsis !important; white-space: nowrap !important; }
#pg-chat-site .pinegrap-chat-item-unread .pinegrap-chat-item-name { font-weight: 700 !important; }
#pg-chat-site .pinegrap-chat-item-sub { font-size: max(11.5px, .71875rem) !important; color: var(--pinegrap-chat-muted) !important; overflow: hidden !important; text-overflow: ellipsis !important; white-space: nowrap !important; }
#pg-chat-site .pinegrap-chat-item-badge { flex-shrink: 0 !important; width: 9px !important; height: 9px !important; border-radius: 50% !important; background: var(--pinegrap-chat-accent) !important; }
#pg-chat-site .pinegrap-chat-chip { flex-shrink: 0 !important; font-size: max(10px, .625rem) !important; font-weight: 700 !important; letter-spacing: .3px !important; text-transform: uppercase !important; color: var(--pinegrap-chat-muted) !important; border: 1px solid var(--pinegrap-chat-border) !important; border-radius: 5px !important; padding: 1px 5px !important; }
#pg-chat-site .pinegrap-chat-empty { padding: 20px 16px !important; text-align: center !important; color: var(--pinegrap-chat-muted) !important; font-size: max(12.5px, .78125rem) !important; }
#pg-chat-site.pinegrap-chat-view-list .pinegrap-chat-list { display: block !important; }
#pg-chat-site.pinegrap-chat-view-list .pinegrap-chat-messages,
#pg-chat-site.pinegrap-chat-view-list .pinegrap-chat-typing,
#pg-chat-site.pinegrap-chat-view-list .pinegrap-chat-emoji,
#pg-chat-site.pinegrap-chat-view-list .pinegrap-chat-compose { display: none !important; }
#pg-chat-site.pinegrap-chat-view-conv .pinegrap-chat-back,
#pg-chat-site.pinegrap-chat-view-conv .pinegrap-chat-head-action.pinegrap-chat-shown { display: flex !important; }
#pg-chat-site.pinegrap-chat-view-conv .pinegrap-chat-header { padding-inline-start: 42px !important; }
@media (max-width: 575.98px) {
  /* Full-screen window on phones: the header stays FIXED at the top, only
     the message area scrolls. A fixed element is anchored to the LAYOUT
     viewport, which the on-screen keyboard does not shrink, so focusing the
     compose field would push the window above the visible area. 100dvh is
     the CSS-only floor (and the fallback for browsers without dvh support);
     the script pins top/height to the visual viewport where that API
     exists. */
  #pg-chat-site .pinegrap-chat-window { position: fixed !important; top: 0 !important; left: 0 !important; right: 0 !important; bottom: 0 !important; width: 100% !important; max-width: 100% !important; height: 100% !important; height: 100dvh !important; max-height: none !important; border-radius: 0 !important; padding-bottom: calc(env(safe-area-inset-bottom, 0px) + var(--pinegrap-chat-exit, 0px)) !important; }
  #pg-chat-site.pinegrap-chat-open .pinegrap-chat-bubble { display: none !important; }
}
/* The page does not move while the window is open. The in-window scroll
   guard alone was not enough: themes that drive scrolling themselves (a
   smooth-scroll or parallax script listening on wheel) move the page anyway,
   and the page slid under the chat on every wheel turn. */
html.pinegrap-chat-no-scroll, body.pinegrap-chat-no-scroll { overflow: hidden !important; }
/* The raw file input is NOT inside the widget: themes that restyle or
   replace file inputs kept catching it there. It is created on demand,
   parked directly on the body, clicked, and removed again. It is parked
   off-screen rather than with display:none, which some engines treat as
   "not clickable", and the element also carries the same rules inline with
   !important, which no stylesheet can outrank. */
#pg-chat-site-file { position: fixed !important; left: -9999px !important; top: 0 !important; width: 1px !important; height: 1px !important; opacity: 0 !important; z-index: -1 !important; pointer-events: none !important; }
</style>
<script type="application/json" id="pg-chat-site-config">' . encode_json($config) . '</script>
<script type="text/template" id="pg-chat-site-icon">' . $icons[$icon] . '</script>
<script src="' . h($js_url) . '" defer></script>';

    return $output;
}
