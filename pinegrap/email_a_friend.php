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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');

validate_token_field();

include_once('liveform.class.php');
$liveform = new liveform('email_a_friend');

$liveform->add_fields_to_session();

// A field posted as a list counts as not given, so the visitor reads the
// form's own message instead of a fatal error or "Array" in the mail.
pg_liveform_single_values($liveform, array('current_page_id', 'link_url', 'from_email_address', 'recipients_email_address', 'subject', 'message', 'send_me_a_copy'));

// if user is logged into software, then get user info
if (isset($_SESSION['sessionusername']) == true) {
    $user = validate_user();
}

// The form is sent from an e-mail a friend page the visitor may open: the page's folder decides
// who may send from it, as it decides who may see it. Anything else is one "not found" screen
// (includes/fn/page_answer.php).
$page = pg_page_for_visitor($liveform->get_field_value('current_page_id'), 'email a friend');

if ($page === null) {
    log_activity(pg_log_lang(array('string' => 'access denied to e-mail a link to a friend because the visitor does not have access to the e-mail a friend page')), $_SESSION['sessionusername'] ?? '');
    pg_page_not_found();
}

// get folder id for later when we check if user has edit rights to folder
$folder_id = $page['page_folder'];

$liveform->validate_required_field('from_email_address', lang('Your E-mail Address is required.'));
$liveform->validate_required_field('recipients_email_address', lang('Recipient\'s E-mail Address is required.'));
$liveform->validate_required_field('subject', lang('Subject is required.'));

// if there is not already an error for the from e-mail address field, validate e-mail address
if ($liveform->check_field_error('from_email_address') == false) {
    if (validate_email_address($liveform->get_field_value('from_email_address')) == false) {
        $liveform->mark_error('from_email_address', lang('From E-mail Address is invalid.'));
    }
}

// if there is not already an error for the recipient e-mail address field, validate e-mail address
if ($liveform->check_field_error('recipients_email_address') == false) {
    if (validate_email_address($liveform->get_field_value('recipients_email_address')) == false) {
        $liveform->mark_error('recipients_email_address', lang('Recipient\'s E-mail Address is invalid.'));
    }
}

// if CAPTCHA is enabled then validate CAPTCHA
if (CAPTCHA == TRUE) {
    validate_captcha_answer($liveform);
}

// if there are no errors, then check to see if user has reached the usage limit for this feature
if ($liveform->check_form_errors() == false) {
    // assume that the visitor does not have edit rights to the page's folder, until we find out otherwise
    $edit_rights = false;
    
    // if the user is logged in and has edit rights to the page's folder, then remember that
    if ((isset($_SESSION['sessionusername']) == true) && (pg_page_edit_access($page['page_id'], $folder_id) == true)) {
        $edit_rights = true;
    }
    
    // if the visitor does not have edit rights to the page's folder, then check to see if the user has reached the usage limit for this feature
    if ($edit_rights == false) {
        // The visitor's address (an IPv6 /64) may send ten e-mails a day,
        // counted in the firewall's rate store (scope 'eaf', kept past the
        // hourly sweep by waf_rate_long_scopes()) before the mail goes, so
        // parallel requests cannot all pass. Fails open where the store is
        // not loaded.
        if (pg_eaf_limit_take(pg_auth_request_address())) {
            pg_eaf_limit_log(pg_auth_request_address());
            $liveform->mark_error('', lang('You have sent the maximum number of e-mails that you are allowed to send in one day. Please try again later.'));
        }
    }
}

// if an error exists, then send user back to previous screen
if ($liveform->check_form_errors() == true) {
    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . encode_url_path($page['page_name']));
    exit();
}

// setup variables
$link_url = $liveform->get_field_value('link_url');
$from_email_address = $liveform->get_field_value('from_email_address');
$recipients_email_address = $liveform->get_field_value('recipients_email_address');
$subject = $liveform->get_field_value('subject');
$message = $liveform->get_field_value('message');
$send_me_a_copy = $liveform->get_field_value('send_me_a_copy');

// The link goes out on the configured host: this form is anonymous, and the
// request's own Host header would let the sender mail a link to any host. A
// link that is not on this site becomes the home page.
$link_url = pg_eaf_link_url($link_url, HOSTNAME_SETTING, HOSTNAME, URL_SCHEME);

if ($link_url === '') {
    $link_url = URL_SCHEME . HOSTNAME_SETTING . PATH;
}

$to = array();

$to[] = $recipients_email_address;

// if the user checked to send a copy to him/herself
if ($send_me_a_copy == 1) {
    $to[] = $from_email_address;
}

$body = '';

// if the message is not empty, then add it to the body along with a line for spacing
if ($message != '') {
    $body =
        $message . "\n" .
        "\n";
}

// The friend reads the language of the page they are sent, not the panel's.
$body .= pg_site_lang(function () use ($from_email_address, $link_url) {
    return lang(array('string' => '{var:1} would like to share the following link with you:', 'vars' => $from_email_address)) . "\n" .
    "\n" .
    $link_url . "\n" .
    "\n" .
    lang(array('string' => 'This e-mail was sent to you by {var:1} via the website for {var:2} ({var:3}). For your privacy, your e-mail address has not been stored.', 'vars' => array($from_email_address, ORGANIZATION_NAME, URL_SCHEME . HOSTNAME_SETTING)));
}, true);

// In the past we would set the from info to the submitter's address
// however this caused issues with mail providers using DMARC (e.g. Yahoo, AOL),
// so we now send it from this site's info and add a reply to for the submitter.

$sent = email(array(
    'to' => $to,
    'from_name' => ORGANIZATION_NAME,
    'from_email_address' => EMAIL_ADDRESS,
    'reply_to' => $from_email_address,
    'subject' => $subject,
    'body' => $body));

// email() logs why it failed; the visitor goes back to the form with a
// message instead of on to the page that says the link was sent.
if (!$sent) {
    $liveform->mark_error('', lang('The e-mail could not be sent. Please try again later.'));
    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . encode_url_path($page['page_name']));
    exit();
}

// log that the user e-mailed a page to a friend
log_activity(pg_log_lang(array('string' => '{var:1} e-mailed a link ({var:2}) to a friend', 'vars' => array($from_email_address, $link_url))), $_SESSION['sessionusername'] ?? '');

// get next page id
$query =
    "SELECT next_page_id
    FROM email_a_friend_pages
    WHERE page_id = ?";
$result = db_q($query, array((string) $page['page_id'])) or output_error('Query failed.');
$row = mysqli_fetch_assoc($result);
$next_page_id = $row['next_page_id'];

// send user to next page
header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . encode_url_path(pg_live_page_name($next_page_id)));

// remove liveform
$liveform->remove_form();
?>