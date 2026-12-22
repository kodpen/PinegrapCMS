<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether this browser's session is still signed in, and its view key, as
 * {"signed_in": bool, "view": string}. A panel screen shown by Back or
 * Forward asks it on pageshow (pg_preloader_markup() in
 * includes/fn/output.php) and loads itself again unless the session is
 * signed in with the view key the page carries (pg_session_view_key()), so
 * a page of a signed-out or different user is never shown. A panel form asks
 * it before it is posted (assets/js/pg_form_keeper.js): "user" is the
 * session's own user id, 0 without one, so the same person signed in again
 * is told from somebody else, and "texts" holds what that script says when a
 * save cannot go out or a window would drop a typed text. It names nobody.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-cache');
header_remove('Pragma');
header_remove('Expires');
header('X-Robots-Tag: noindex');

$signed_in = (bool) pg_session_signed_in();
$view = $signed_in ? pg_session_view_key() : '';
$user = $signed_in ? (int) $_SESSION['sessionuserid'] : 0;

// Read only: let go of the session lock now, so the screen being loaded
// again behind this answer does not wait for the rest of this request.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

echo json_encode(array(
    'signed_in' => $signed_in,
    'view' => $view,
    'user' => $user,
    'texts' => array(
        'title' => lang('Not saved yet'),
        'ended' => lang('You are signed out, so nothing was saved. What you wrote stays on this page. Sign in again in a new tab, come back here and save again.'),
        'other' => lang('Another sign-in is open in this browser now, so nothing was saved. What you wrote stays on this page. Sign in with your own account in a new tab, come back here and save again.'),
        'offline' => lang('The site could not be reached, so nothing was saved. What you wrote stays on this page. Check your connection and save again.'),
        'sign_in' => lang('Sign in in a new tab'),
        'unsaved' => lang('Unsaved Changes'),
        'drop' => lang('Close without saving? What you changed in this window is lost.'),
        'discard' => lang('Discard the changes'),
        'edit' => lang('Keep Editing'),
        'again' => lang('Try again'),
        'stay' => lang('Back to the form'),
    ),
));
