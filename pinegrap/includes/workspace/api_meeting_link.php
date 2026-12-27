<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the caller's own meeting link in the external API and MCP:
 * what the screen "My meeting link" (workspace_meeting_link.php) shows a
 * booking staff member, and the screen's three writes (the meeting address,
 * the short address saved and removed) for the person's own team devices
 * session, through the functions the screen saves with.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The meeting link route, merged into ws_api_routes().
 *
 * @return array[]
 */
function ws_meeting_link_api_routes()
{
    return array(
        array(
            'id'          => 'workspace.meeting_link.get',
            'method'      => 'GET',
            'path'        => '/workspace/meeting-link',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_meeting_link_get',
            'returns'     => 'WorkspaceMeetingLink',
            'summary'     => 'The owner\'s own meeting link',
            'description' => 'What the screen My meeting link shows the owner when they are booking staff: bookable, link_url (the address a visitor books them through), short_url, meeting_url (their online meeting room) and services (each offered on the link or not; price in minor units). The person only: an application key gets 403 forbidden. An owner who is not booking staff gets 404 not_found.',
            'details'     => 'bookable: the link offers at least one of their services (one without a deposit). link_url is null when not bookable or the site has no encryption key. short_url is the live short address of the site that points at the link, null when there is none. meeting_url is empty for none. A service not offered on the link because it takes a deposit has reason deposit. The person\'s own team devices session changes the meeting address (POST /workspace/meeting-link/meeting-url) and the short address (POST /workspace/meeting-link/short, removed with POST /workspace/meeting-link/short/delete).',
            'params'      => array(),
        ),

        // The screen's writes are the person's own: no tool for a
        // connection, which is refused.
        array(
            'id'          => 'workspace.meeting_link.meeting_url.set',
            'method'      => 'POST',
            'path'        => '/workspace/meeting-link/meeting-url',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_meeting_link_meeting_url_set',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceMeetingLink',
            'summary'     => 'Set the owner\'s own meeting address',
            'description' => 'Saves the online meeting room shown with a booking made through the owner\'s meeting link, the way the Meeting address card of the screen My meeting link does: an http or https address, or an empty meeting_url to remove it. The answer is the meeting link as GET /workspace/meeting-link gives it. Refusals: 422 validation_failed on meeting_url for something that is not a web address (or one on a private network); 404 not_found for an owner who is not booking staff; 503 before the database is updated. Only a team devices session (a Bearer token from POST /auth/login) may: an application key and an OAuth connection are refused with 403 forbidden.',
            'params'      => array(
                array('name' => 'meeting_url', 'in' => 'body', 'type' => 'string', 'max_length' => 500, 'required' => true, 'description' => 'The address; empty removes it.'),
            ),
        ),
        array(
            'id'          => 'workspace.meeting_link.short.set',
            'method'      => 'POST',
            'path'        => '/workspace/meeting-link/short',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_meeting_link_short_set',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceMeetingLink',
            'summary'     => 'Name the owner\'s short address',
            'description' => 'Gives the owner\'s meeting link a short address of the site, or renames the one it has, the way Save on the Short address card of the screen My meeting link does: name is the part after the site\'s address, read by the short links\' own rules (an address pasted whole keeps its path, spaces become underscores; free across pages, files and other short links). The answer is the meeting link as GET /workspace/meeting-link gives it, short_url set. The QR code of the screen keeps carrying the link itself. Refusals: 422 validation_failed on name (empty, against the name rule, already used, held by a short link in the Recycle Bin, or one that would make a loop of redirects) or when the link offers nothing to book (bookable false); 404 not_found for an owner who is not booking staff. Only a team devices session (a Bearer token from POST /auth/login) may: an application key and an OAuth connection are refused with 403 forbidden.',
            'params'      => array(
                array('name' => 'name', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'required' => true),
            ),
        ),
        array(
            'id'          => 'workspace.meeting_link.short.delete_post',
            'method'      => 'POST',
            'path'        => '/workspace/meeting-link/short/delete',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_meeting_link_short_delete',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceMeetingLink',
            'summary'     => 'Remove the owner\'s short address',
            'description' => 'Removes the short address of the owner\'s meeting link, the way Remove on the screen My meeting link does: to the Recycle Bin where the site has one. The meeting link itself keeps working. The answer is the meeting link as GET /workspace/meeting-link gives it, short_url null. Refusals: 404 not_found for an owner who is not booking staff or has no short address. Only a team devices session (a Bearer token from POST /auth/login) may: an application key and an OAuth connection are refused with 403 forbidden.',
            'params'      => array(),
        ),
    );
}

function ws_api_meeting_link_get($params)
{
    $viewer = ws_api_viewer();
    ws_api_person_only(lang('Only the person, signed in on a device, can read their meeting link; an application cannot read it for them.'));

    ws_api_meeting_link_get_for($viewer, $params);
}

/**
 * GET /workspace/meeting-link for a viewer: the viewer's own link only,
 * what their booking page already publishes. The route lets only the
 * person's own device call it; Pinegrap AI reads it for the person who
 * asked.
 *
 * @param array $viewer ws_viewer() of a member
 * @param array $params
 */
function ws_api_meeting_link_get_for($viewer, $params)
{
    $found = ws_api_meeting_link_member_of((int) $viewer['id']);

    api_ok(ws_api_meeting_link_answer($found['user_id'], $found['member']));
}

/**
 * The caller's booking staff row, or the screen's 404 for anyone who is no
 * booking staff.
 *
 * @return array user_id, member
 */
function ws_api_meeting_link_member()
{
    $app = api_current_app();

    return ws_api_meeting_link_member_of((int) (($app['owner'] ?? array())['id'] ?? 0));
}

/**
 * A user's booking staff row, or the screen's 404 for anyone who is no
 * booking staff.
 *
 * @param int $user_id
 * @return array user_id, member
 */
function ws_api_meeting_link_member_of($user_id)
{
    $user_id = (int) $user_id;
    // The screen's own reading: null for anyone who is no booking staff.
    $member = pg_booking_link_screen_member($user_id);

    if ($member === null) {
        api_fail_not_found(lang('Meeting link'));
    }

    return array('user_id' => $user_id, 'member' => $member);
}

/**
 * Both paths the screen looks for its short address under.
 *
 * @param array $member
 * @return string[] the link's path first
 */
function ws_api_meeting_link_targets($member)
{
    $key = pg_booking_key();

    return array(
        pg_booking_link_short_target($member, $key, PATH, SOFTWARE_DIRECTORY),
        pg_booking_link_short_target($member, $key, PATH, ''),
    );
}

/**
 * The meeting link as GET /workspace/meeting-link gives it.
 *
 * @param int   $user_id
 * @param array $member
 * @return array
 */
function ws_api_meeting_link_answer($user_id, $member)
{
    pg_widget_load('booking');
    list($all_services) = pg_booking_widget_data();

    $bookable = pg_booking_link_screen_bookable($member, $all_services);
    $link_url = $bookable ? (string) pg_booking_link_url($member) : '';

    // The screen, not a read, puts an old row's path right.
    $short = pg_booking_link_short_link(ws_api_meeting_link_targets($member));

    return ws_api_meeting_link_present(
        $bookable,
        $link_url,
        $short ? (string) $short['name'] : '',
        URL_SCHEME . HOSTNAME_SETTING . PATH,
        pg_booking_link_meeting_url($user_id),
        pg_booking_link_screen_services($all_services, $member)
    );
}

// The screen's writes are the person's own, from their team devices session.
function ws_api_meeting_link_write_gate()
{
    ws_api_viewer();
    ws_api_own_words_only(lang('Only the person\'s own team devices session (POST /auth/login) can change their meeting link; an application key or an OAuth connection cannot do it for them.'));
}

// The short links' own files, which the screen loads too.
function ws_api_meeting_link_short_files()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/forms/short_link_form.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_bin.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/explorer/short_links.php');
}

function ws_api_meeting_link_meeting_url_set($params)
{
    ws_api_meeting_link_write_gate();

    $found = ws_api_meeting_link_member();

    if (!pg_booking_link_meeting_ready()) {
        api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
    }

    $url = pg_booking_link_meeting_url_clean((string) (api_request_input()['meeting_url'] ?? ''));

    if ($url === false) {
        api_fail_validation(lang('The meeting link is not a web address.'), 'meeting_url');
    }

    api_dry_run_stop('updated', 'workspace_meeting_link', array('meeting_url' => $url));

    $saved = pg_booking_link_meeting_url_save($found['user_id'], $url);

    if (!$saved['ok']) {
        api_fail_validation($saved['error'], 'meeting_url');
    }

    api_ok(ws_api_meeting_link_answer($found['user_id'], $found['member']));
}

function ws_api_meeting_link_short_set($params)
{
    pg_widget_load('booking');
    ws_api_meeting_link_write_gate();

    $found = ws_api_meeting_link_member();
    ws_api_meeting_link_short_files();

    $targets = ws_api_meeting_link_targets($found['member']);
    list($all_services) = pg_booking_widget_data();

    // The screen offers the card only beside a working link.
    if (($targets[0] === '') || !pg_booking_link_screen_bookable($found['member'], $all_services)) {
        api_fail_validation(lang('Your meeting link offers nothing to book yet, so it has no short address.'));
    }

    $short = pg_booking_link_short_link($targets);
    $checked = pg_short_link_name_check(trim((string) (api_request_input()['name'] ?? '')), $short ? (int) $short['id'] : null);

    if ($checked['error'] !== '') {
        api_fail_validation($checked['error'], 'name');
    }

    $rehearsed = pg_booking_link_short_save($short, $targets[0], $checked['name'], $found['user_id'], false);

    if (!$rehearsed['ok']) {
        api_fail_validation($rehearsed['error'], 'name');
    }

    api_dry_run_stop($short ? 'updated' : 'created', 'workspace_meeting_link_short', array('name' => $checked['name']));

    // An old row of the screen's first version keeps the root path; it is
    // pointed at the link's own path as the screen does on opening.
    if ($short && ((string) $short['url'] !== $targets[0])) {
        db_q("UPDATE short_links SET url = ? WHERE id = ?", array($targets[0], (string) (int) $short['id']));
    }

    $user_id = $found['user_id'];
    $name = $checked['name'];
    $target = $targets[0];

    $saved = ws_api_as_owner(function () use ($short, $target, $name, $user_id) {
        return pg_booking_link_short_save($short, $target, $name, $user_id);
    });

    if (!$saved['ok']) {
        api_fail_validation($saved['error'], 'name');
    }

    api_ok(ws_api_meeting_link_answer($found['user_id'], $found['member']));
}

function ws_api_meeting_link_short_delete($params)
{
    ws_api_meeting_link_write_gate();

    $found = ws_api_meeting_link_member();
    ws_api_meeting_link_short_files();

    $short = pg_booking_link_short_link(ws_api_meeting_link_targets($found['member']));

    if (!$short) {
        api_fail_not_found(lang('Short address'));
    }

    api_dry_run_stop('deleted', 'workspace_meeting_link_short', array('name' => (string) $short['name']));

    $user = array('id' => $found['user_id']);

    ws_api_as_owner(function () use ($short, $user) {
        pg_booking_link_short_remove($short, $user);
    });

    api_ok(ws_api_meeting_link_answer($found['user_id'], $found['member']));
}

/**
 * The meeting link as the API gives it: a short address only beside a
 * link, as the screen shows it. Pure.
 *
 * @param bool   $bookable
 * @param string $link_url    pg_booking_link_url(), '' for none
 * @param string $short_name  the short link's name, '' for none
 * @param string $site_base   the site's address up to its path
 * @param string $meeting_url
 * @param array  $services    pg_booking_link_screen_services()
 * @return array
 */
function ws_api_meeting_link_present($bookable, $link_url, $short_name, $site_base, $meeting_url, $services)
{
    $link_url = $bookable ? (string) $link_url : '';
    $rows = array();

    foreach ((array) $services as $service) {
        $offered = !empty($service['offered']);

        $rows[] = array(
            'id'             => (int) $service['id'],
            'name'           => (string) $service['name'],
            'length_minutes' => (int) $service['length_minutes'],
            'price'          => (int) round((float) ($service['price'] ?? 0)),
            'offered'        => $offered,
            'reason'         => $offered ? '' : 'deposit',
        );
    }

    return array(
        'bookable'    => (bool) $bookable,
        'link_url'    => ($link_url !== '') ? $link_url : null,
        'short_url'   => (($link_url !== '') && ((string) $short_name !== '')) ? (string) $site_base . encode_url_path((string) $short_name) : null,
        'meeting_url' => (string) $meeting_url,
        'services'    => $rows,
    );
}

function ws_api_meeting_link_schema()
{
    return array(
        'bookable'    => 'boolean',
        'link_url'    => 'string?',
        'short_url'   => 'string?',
        'meeting_url' => 'string',
        'services'    => 'WorkspaceMeetingLinkService[]',
    );
}

function ws_api_meeting_link_service_schema()
{
    return array(
        'id'             => 'integer',
        'name'           => 'string',
        'length_minutes' => 'integer',
        'price'          => 'integer',
        'offered'        => 'boolean',
        'reason'         => 'string',
    );
}
