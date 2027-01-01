<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: PHPMailer and email(): comment and form notifications, automatic campaigns, recipients, HTML/text conversion.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Manual includes for PHPMailer 6.x (no Composer)
require_once PG_FUNCTIONS_DIR . '/includes/phpmailer/src/Exception.php';
require_once PG_FUNCTIONS_DIR . '/includes/phpmailer/src/PHPMailer.php';
require_once PG_FUNCTIONS_DIR . '/includes/phpmailer/src/SMTP.php';
// PgMailMessage: PHPMailer's message with its added headers folded, not encoded.
require_once PG_FUNCTIONS_DIR . '/includes/mail/message.php';
// pg_smtp_tls_prepare(), pg_smtp_tls_repair(): the SMTP connection's TLS.
require_once PG_FUNCTIONS_DIR . '/includes/fn/smtp_tls.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_schedule.php';
// Which connected accounts may send the site's e-mail.
require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_accounts.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
/**
 * Writes every link of an e-mail's HTML as "text (address)" for the
 * plain-text part. The address is the tag's href wherever it stands among
 * the attributes, quoted or not; other tags inside the link stay for the
 * caller. An <a> without an href stays text, a link with neither text nor a
 * picture writes nothing. Pure.
 *
 * @param string $html
 * @return string
 */
function pg_mail_text_links($html)
{
    // The tag as a whole: a ">" inside a quoted value does not end it.
    $pieces = preg_split('/(<a\s(?:[^>"\']++|"[^"]*"|\'[^\']*\')*+>|<\/a\s*>)/i', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE);

    if ($pieces === false) {
        return (string) $html;
    }

    $output = '';
    $address = '';
    $text = '';

    foreach ($pieces as $index => $piece) {
        if (($index % 2) === 0) {
            $text .= $piece;
            continue;
        }

        if ($piece[1] !== '/') {
            // A link the page never closed keeps its text.
            $output .= $text;
            $text = '';
            $address = '';

            preg_match_all('/([^\s=>"\'\/]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?/', substr($piece, 2, -1), $attributes, PREG_SET_ORDER);

            foreach ($attributes as $attribute) {
                if (strtolower($attribute[1]) === 'href') {
                    $address = trim(implode('', array_slice($attribute, 2)));
                    break;
                }
            }

            continue;
        }

        if ($address !== '') {
            $text = (trim(strip_tags($text, '<img>'), " \n\t\x02\x03") === '') ? '' : (trim($text, " \n\t\x03") . ' (' . $address . ')');
        }

        $output .= $text;
        $text = '';
        $address = '';
    }

    return $output . $text;
}

function convert_html_to_text($html)
{
    // remove white-space from beginning and end
    $content = trim($html);
    // replace various HTML elements with plain text
    $content = preg_replace("/\r/", '', $content);
    $content = preg_replace("/[\n\t]+/", ' ', $content);
    $content = preg_replace('/<title[^>]*>.*?<\/title>/i', '', $content);
    $content = preg_replace('/<script[^>]*>.*?<\/script>/i', '', $content);
    $content = preg_replace('/<style[^>]*>.*?<\/style>/i', '', $content);
    // Bold text and headings keep their letters: in capitals a code is another
    // code and a Turkish i an I. A heading stands between empty lines; the
    // mark holds its place until the empty lines are closed up below, and one
    // that is in the text already is taken out first. A tag name is matched
    // whole here and below: <i> is not <img> or <iframe>, <em> is not <embed>.
    $content = str_replace(array("\x02", "\x03"), '', $content);
    $content = preg_replace('/<\/?h[1-6](?:\s[^>]*)?>/i', "\x02", $content);
    // A block's edges are marked too, and become line ends below.
    $content = preg_replace('/<\/?div(?:\s[^>]*)?>/i', "\x03", $content);
    $content = preg_replace('/<p[^>]*>/i', "\n\n", $content);
    $content = preg_replace('/<br[^>]*>/i', "\n", $content);
    $content = preg_replace('/<i(?:\s[^>]*)?>(.+?)<\/i>/i', '_\\1_', $content);
    $content = preg_replace('/<em(?:\s[^>]*)?>(.+?)<\/em>/i', '_\\1_', $content);
    $content = preg_replace('/(<ul[^>]*>|<\/ul>)/i', "\n\n", $content);
    $content = preg_replace('/(<ol[^>]*>|<\/ol>)/i', "\n\n", $content);
    $content = preg_replace('/<link[^>]*>/i', '', $content);
    $content = preg_replace('/<li[^>]*>/i', "\n*", $content);
    $content = pg_mail_text_links($content);
    $content = preg_replace('/<hr[^>]*>/i', "\n-------------------------\n", $content);
    $content = preg_replace('/(<table[^>]*>|<\/table>)/i', "\n\n", $content);
    $content = preg_replace('/(<tr[^>]*>|<\/tr>)/i', "\n", $content);
    // A cell may hold line breaks, so the pattern reads across them.
    $content = preg_replace('/<td(?:\s[^>]*)?>(.+?)<\/td>/is', "\t\t\\1\n", $content);
    $content = preg_replace('/<th(?:\s[^>]*)?>(.+?)<\/th>/is', "\t\t\\1\n", $content);
    $content = preg_replace('/&nbsp;/i', ' ', $content);
    $content = preg_replace('/&copy;/i', '(c)', $content);
    $content = preg_replace('/&trade;/i', '(tm)', $content);
    $content = preg_replace('/&#8220;/', '"', $content);
    $content = preg_replace('/&#8221;/', '"', $content);
    $content = preg_replace('/&#8211;/', '-', $content);
    $content = preg_replace('/&#8217;/', "'", $content);
    $content = preg_replace('/&#169;/', '(c)', $content);
    $content = preg_replace('/&#8482;/', '(tm)', $content);
    $content = preg_replace('/&#151;/', '--', $content);
    $content = preg_replace('/&#147;/', '"', $content);
    $content = preg_replace('/&#148;/', '"', $content);
    $content = preg_replace('/&#149;/', '*', $content);
    $content = preg_replace('/&reg;/i', '(R)', $content);
    $content = preg_replace('/&bull;/i', '*', $content);
    // remove any remaining tags
    $content = strip_tags($content);
    // A block starts a line of its own. At a line's start or end its edge
    // writes nothing, so blocks inside each other, and one alone in a table
    // cell, add no empty line.
    $content = preg_replace('/ *\x03[ \x03]*(?=\n|$)/D', '', $content);
    $content = preg_replace('/(^|[\n\t\x02]) *\x03[ \x03]*/', '$1', $content);
    $content = preg_replace('/ *\x03[ \x03]*/', "\n", $content);
    // Every other entity, &lt; and &amp; among them, is decoded to its
    // character after the tags are gone and in one pass, so what somebody
    // typed ("<Şişli>", "&copy;") stays as text; one PHP does not know is
    // dropped.
    $content = preg_replace_callback('/&[a-z0-9#]+;/i', function ($matches) {
        $character = html_entity_decode($matches[0], ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return ($character === $matches[0]) ? '' : $character;
    }, $content);
    // do not allow more than 2 empty lines in a row
    $content = preg_replace("/\n\s+\n/", "\n", $content);
    $content = preg_replace("/[\n]{3,}/", "\n\n", $content);
    // one empty line above and below a heading
    $content = preg_replace("/\s*\x02[\s\x02]*/", "\n\n", $content);
    // replace multiple spaces with a single space
    $content = preg_replace("/ +/", ' ', $content);
    // wrap content
    $content = wordwrap($content);
    return $content;
}
function convert_text_to_html($content)
{
    $content = (string) $content;

    // Each address is cut out of the text by its offset, and the text
    // between addresses is escaped piece by piece. The address is never put
    // into a preg_replace() replacement, where a $0 or \0 it carries would be
    // read as a back reference, and no placeholder is written into the text,
    // where the visitor may have typed the same characters: either way a link
    // could land inside another link's href and leave the rest of a visitor's
    // address as bare attributes of the tag.
    $output = '';
    $offset = 0;

    if (preg_match_all('/(((http|https|ftp):\/\/)(\S*?\.\S*?))(\s|\;|\)|\]|\[|\{|\}|,|"|\'|:|\<|$|\.\s)/i', $content, $matches, PREG_OFFSET_CAPTURE)) {
        foreach ($matches[1] as $match) {
            $url = $match[0];
            $start = $match[1];

            $output_url = h($url);

            $output .= h(substr($content, $offset, $start - $offset))
                . '<a href="' . $output_url . '" target="_blank" rel="nofollow">' . $output_url . '</a>';

            $offset = $start + strlen($url);
        }
    }

    $output .= h(substr($content, $offset));

    // convert all new lines to line breaks
    return nl2br($output);
}


// store list of recipients from address book in session
function initialize_recipients()
{
    // If recipients have not already been initialized, and user is logged in and not ghosting,
    // store recipients from address book in session.
    if (empty($_SESSION['ecommerce']['initialized_recipients']) and USER_LOGGED_IN and empty($_SESSION['software']['ghost'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_own_recipient.php');

        // get user id
        $query = "SELECT user_id FROM user WHERE " . pg_email_address_sql('user_username', $_SESSION['sessionusername']);
        $result = db_q($query, array()) or output_error(lang('Query failed.'));
        $row = mysqli_fetch_assoc($result);
        $user_id = $row['user_id'];
        // get all recipients in address book
        $query = "SELECT ship_to_name FROM address_book WHERE user = ? ORDER BY ship_to_name";
        $result = db_q($query, array((string) $user_id)) or output_error(lang('Query failed.'));
        // loop through all recipients in address book to make sure recipient is in ship to selection
        while ($row = mysqli_fetch_assoc($result)) {
            $recipient_in_session = false;
            // if there are recipients in the session
            if (!empty($_SESSION['ecommerce']['recipients'])) {
                // loop through all recipients
                foreach ($_SESSION['ecommerce']['recipients'] as $recipient) {
                    // if recipient from address book is already in session, remember that
                    if (mb_strtolower($recipient) == mb_strtolower($row['ship_to_name'])) {
                        $recipient_in_session = true;
                        break;
                    }
                }
            }
            // if recipient was not found in the session and recipient is not the
            // buyer's own name - stored translated, in the language of its day -
            // add recipient to session
            if (($recipient_in_session == false) && !pg_own_recipient_is($row['ship_to_name'])) {
                $_SESSION['ecommerce']['recipients'][] = $row['ship_to_name'];
            }
        }
        // remember that recipients have been initialized
        $_SESSION['ecommerce']['initialized_recipients'] = true;
    }
}
// add a recipient to session so that ship to name appears in ship to pick lists
function add_recipient($ship_to_name)
{
    // if shipping is on and recipient mode is multi-recipient and ship to name is
    // not the buyer's own name - stored translated, in any language - continue
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_own_recipient.php');

    if ((ECOMMERCE_SHIPPING == true) && (ECOMMERCE_RECIPIENT_MODE == 'multi-recipient') && !pg_own_recipient_is($ship_to_name)) {
        // initialize variable that will be used to determine if recipient is already in session
        $recipient_in_session = false;
        // if recipients have been stored in session
        if (!empty($_SESSION['ecommerce']['recipients'])) {
            // loop through all recipients
            foreach ($_SESSION['ecommerce']['recipients'] as $recipient) {
                // if recipient from address book is already in session, remember that
                if (mb_strtolower($recipient) == mb_strtolower($ship_to_name)) {
                    $recipient_in_session = true;
                    break;
                }
            }
        }
        // if recipient is not already in the session, add recipient to session
        if ($recipient_in_session == false) {
            // if recipients array in session is not set, create it
            if (!isset($_SESSION['ecommerce']['recipients'])) {
                $_SESSION['ecommerce']['recipients'] = array();
            }
            $_SESSION['ecommerce']['recipients'][] = $ship_to_name;
        }
    }
}

// Whether the scheduled e-mail campaign job is switched on in config.php.
// The define is written as a real boolean, but older installers and settings
// screens stored it as the quoted strings 'true' / 'false'; the string 'false'
// is truthy in PHP, so every consumer goes through here instead of testing the
// constant directly.
function email_campaign_job_enabled()
{
    if (defined('EMAIL_CAMPAIGN_JOB') == false) {
        return false;
    }

    return email_campaign_job_value_enabled(EMAIL_CAMPAIGN_JOB);
}

// Whether a value of the EMAIL_CAMPAIGN_JOB define switches the job on: true,
// a number other than 0, or the string 'true' or '1' in any case. Pure; E-mail
// sending's switch reads the define through email_campaign_job_enabled() too,
// so it never shows off while the job runs.
function email_campaign_job_value_enabled($value)
{
    if (is_string($value) == true) {
        $value = strtolower(trim($value));
        return (($value === 'true') || ($value === '1'));
    }

    return ($value == true);
}

// Whether the 2026.4.8 upgrade has added the retry columns to
// email_recipients. All six are asked for: an upgrade interrupted halfway
// leaves some of them, and the job reads and writes every one. Until then the
// campaign job keeps its previous flow, which needs none of them. Asked once
// per request.
function pg_email_retry_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = (count(db_items(
            "SHOW COLUMNS FROM email_recipients
            WHERE Field IN ('claimed_at', 'claim_token', 'attempts', 'last_error', 'next_attempt_at', 'failed')")) === 6);
    }

    return $ready;
}

// The e-mail preferences screen can be reached without a session from the
// "update preferences / unsubscribe" link in a campaign. The link names the
// contact through an obfuscated id (rot13 + base64 of the address, kept for the
// links already in circulation) and proves it was issued by this site through a
// signature over the same address, keyed with ENCRYPTION_KEY. Without the
// signature anyone able to spell an address could rewrite that contact's e-mail
// and subscriptions.
function pg_email_preferences_id($email_address)
{
    return base64_encode(str_rot13((string) $email_address));
}

// The signature over the address, and over the contact the e-mail goes to when
// there is one: "<contact id>-<mac>" then, so the link opens the whole page
// only while that contact has the address (pg_email_link_contact()). Without a
// contact the bare mac, as in the links already in circulation. The signed
// text of a contact starts with a capital letter, which a lowercased address
// never does, so neither form passes for the other.
// Empty when the site has no key: then no anonymous link verifies, which is the
// safe answer for a site that cannot sign.
function pg_email_preferences_signature($email_address, $contact_id = 0)
{
    $key = pg_encryption_key_own();

    if ($key === '') {
        return '';
    }

    $address = strtolower(pg_email_one_spelling(trim((string) $email_address)));
    $contact_id = (int) $contact_id;

    if ($contact_id <= 0) {
        return substr(hash_hmac('sha256', $address, $key), 0, 40);
    }

    return $contact_id . '-' . substr(hash_hmac('sha256', 'Contact:' . $contact_id . "\n" . $address, $key), 0, 40);
}

// The contact a signature names, 0 for none. It proves nothing by itself:
// pg_email_preferences_signature_valid() does.
function pg_email_preferences_signature_contact($signature)
{
    return (is_string($signature) && preg_match('/^([1-9][0-9]{0,9})-[0-9a-f]{40}$/D', $signature, $match)) ? (int) $match[1] : 0;
}

// hash_equals because the compared value comes from the request.
function pg_email_preferences_signature_valid($email_address, $signature)
{
    $expected = pg_email_preferences_signature($email_address, pg_email_preferences_signature_contact($signature));

    if (($expected === '') || !is_string($signature) || ($signature === '')) {
        return false;
    }

    return hash_equals($expected, $signature);
}

// Query string (without the leading "?") for a link to the screen: id and
// signature. $contact_id is the contact the e-mail goes to, 0 for none.
// $separator is "&amp;" when the link is written into HTML.
function pg_email_preferences_query($email_address, $contact_id = 0, $separator = '&')
{
    return 'id=' . urlencode(pg_email_preferences_id($email_address)) . $separator . 'sig=' . pg_email_preferences_signature($email_address, $contact_id);
}

// Stored HTML campaign bodies carry the footer link as
// "?id=<email_address_id></email_address_id>"; this is what the placeholder is
// replaced with at send time, so the same footer yields a signed link.
function pg_email_preferences_placeholder_value($email_address, $contact_id = 0)
{
    return urlencode(pg_email_preferences_id($email_address)) . '&amp;sig=' . pg_email_preferences_signature($email_address, $contact_id);
}

/**
 * The whole address of the e-mail preferences screen for one address, from
 * the site's base address ($base: scheme, host and software directory, no
 * trailing slash) and the signature over that address. '' when the address
 * is empty or has no "@", or there is no signature (a site without
 * ENCRYPTION_KEY), so a mail merge field filled with it falls back to the
 * other half of its [[...||...]] block instead of a link that cannot work.
 * The address is not validated further: the List-Unsubscribe header of a
 * campaign uses this too, and every address mail is sent to keeps it.
 *
 * @param string $base
 * @param string $email_address
 * @param string $signature pg_email_preferences_signature() of the address
 * @return string
 */
function pg_email_preferences_url_build($base, $email_address, $signature)
{
    $email_address = (string) $email_address;
    $signature = (string) $signature;

    if (($signature === '') || (strpos(trim($email_address), '@') === false)) {
        return '';
    }

    return (string) $base . '/email_preferences.php?id=' . urlencode(pg_email_preferences_id($email_address)) . '&sig=' . urlencode($signature);
}

// The preferences link for $email_address on this site, or '' (see
// pg_email_preferences_url_build()). $contact_id is the contact the e-mail
// goes to, 0 for none.
function pg_email_preferences_url($email_address, $contact_id = 0)
{
    return pg_email_preferences_url_build(
        URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY,
        $email_address,
        pg_email_preferences_signature($email_address, $contact_id));
}

// The email preferences form of the default screen (a site without an Email
// Preferences page), drawn in pg_secure_card() on look A's field, checkbox
// and button recipes. $args carries what the system layout gets: messages,
// attributes, contact_groups, sms_opt_in, my_account_url, system. The field
// names are the system layout's; liveform::prepare() fills their values. The
// contact groups stay hidden until the e-mail box is ticked
// (init_email_preferences()).
function pg_email_preferences_default_form(array $args)
{
    $html = $args['messages'] . '
        <form ' . $args['attributes'] . '>
            ' . pg_secure_field_row(h(lang('Email')), 'email_address',
                '<input type="email" name="email_address" id="email_address" autocomplete="off" class="pg-input">')
        . pg_secure_check_row('opt_in', '<input type="checkbox" name="opt_in" id="opt_in" value="1" class="pg-checkbox">', h(OPT_IN_LABEL));

    if ($args['sms_opt_in']) {
        $html .= pg_secure_check_row('opt_in_sms', '<input type="checkbox" name="opt_in_sms" id="opt_in_sms" value="1" class="pg-checkbox">', h(pg_sms_opt_in_label()))
            . '<input type="hidden" name="opt_in_sms_shown" value="1">';
    }

    if ($args['contact_groups']) {
        $html .= '<fieldset class="contact_groups mb-5">
            <legend class="pg-field-label">' . h(lang('Opt me in or out of the following lists')) . '</legend>';

        foreach ($args['contact_groups'] as $contact_group) {
            $id = 'contact_group_' . (int) $contact_group['id'];
            $html .= pg_secure_check_row($id, '<input type="checkbox" name="' . $id . '" id="' . $id . '" value="1" class="pg-checkbox">', h($contact_group['name'])
                . (($contact_group['description'] != '') ? '<span class="d-block pg-text-meta">' . h($contact_group['description']) . '</span>' : ''));
        }

        $html .= '</fieldset>';
    }

    $html .= '
            <div class="d-flex flex-wrap gap-3">
                <button type="submit" name="submit" value="Update" class="pg-button pg-button-fill update_button">' . h(lang('Update')) . '</button>'
        . (($args['my_account_url'] != '') ? '<a href="' . h($args['my_account_url']) . '" class="pg-button pg-button-quiet cancel_button">' . h(lang('Cancel')) . '</a>' : '') . '
            </div>
            ' . $args['system'] . '
        </form>';

    return $html;
}

function get_email_campaign_status_name($status)
{
    switch ($status) {
        case 'ready':
            if (email_campaign_job_enabled()) {
                return lang('Scheduled');
            } else {
                return lang('Ready to Send');
            }
            break;
        case 'paused':
            return lang('Paused');
            break;
        case 'cancelled':
            return lang('Cancelled');
            break;
        case 'complete':
            return lang('Complete');
            break;
    }
}
// This function is currently used when a comment is added
// by the product submit form feature, and by job.php when a
// scheduled comment is published.
// It is not currently used when a comment is added manually,
// because that area of the code is a little different,
// however it could be used for that also in the future.
function send_comment_email_to_administrators($comment_id)
{
    // The comment a reply answers is named in the e-mail, as add_comment.php
    // does; the column is read only once it exists (2026.11.0, 11.0.31).
    $parent_column = pg_comment_replies_ready() ? ',

            parent_id' : '';

    // Get comment info.
    $comment = db_item("SELECT

            id,

            page_id,

            item_id,

            item_type,

            name,

            created_user_id,

            " . (pg_product_questions_ready() ? 'kind' : "'comment' AS kind") . ",

            message$parent_column

        FROM comments

        WHERE id = '" . escape($comment_id) . "'");

    // A comment that answers none, or whose comment is gone, gets no line.
    $parent = (!empty($comment['parent_id'])) ? pg_comment_parent_row($comment['parent_id']) : null;

    // Get info for the page that the comment is connected to.
    $page = db_item("SELECT

            page_id AS id,

            page_name AS name,

            page_type AS type,

            comments_label,

            comments_administrator_email_to_email_address,

            comments_administrator_email_subject,

            comments_administrator_email_conditional_administrators

        FROM page

        WHERE page_id = '" . $comment['page_id'] . "'");
    // The conditional administrators and the form editor of a record's
    // thread, added to the page's own address by pg_comment_admin_addresses().
    $conditional_option_addresses = array();
    $form_editor_email_address = '';
    // If the comment is connected to a submitted form,
    // then get additional administrator e-mail addresses.
    if ($comment['item_type'] == 'submitted_form') {
        // If e-mailing conditional administrators is enabled,
        // then check if there are any to add.
        if ($page['comments_administrator_email_conditional_administrators']) {
            $custom_form_page_id = db_value("SELECT page_id FROM forms WHERE id = '" . $comment['item_id'] . "'");
            // An option may name several addresses, separated by commas
            // (e.g. ^^example1@example.com,example2@example.com^^).
            $conditional_option_addresses = db_values("SELECT form_field_options.email_address

                FROM form_field_options

                LEFT JOIN form_data ON form_field_options.form_field_id = form_data.form_field_id

                WHERE

                    (form_field_options.page_id = '$custom_form_page_id')

                    AND (form_data.form_id = '" . $comment['item_id'] . "')

                    AND (form_field_options.email_address != '')

                    AND " . pg_cf_option_answer_sql($custom_form_page_id));
        }
        $form_editor_email_address = db_value("SELECT user.user_email as form_editor_email_address

            FROM forms

            LEFT JOIN user ON forms.form_editor_user_id = user.user_id" . pg_user_enabled_sql('user') . "

            WHERE forms.id = '" . $comment['item_id'] . "'");
    }
    // The comment is published: its own writer needs no e-mail about it.
    $writer_email_address = ((int) $comment['created_user_id'] > 0) ? db_value("SELECT user_email FROM user WHERE user_id = '" . (int) $comment['created_user_id'] . "'") : '';
    $administrator_email_addresses = pg_comment_admin_addresses($page['comments_administrator_email_to_email_address'], (array) $conditional_option_addresses, $form_editor_email_address, $writer_email_address);
    // If there is at least one administrator email address to e-mail,
    // then send emails to administrators.
    if (count($administrator_email_addresses) > 0) {
        // The moderators read the software language: an order that adds the
        // comment may be placed from a page in another site language.
        list($subject, $body) = pg_staff_lang(function () use ($comment, $page, $parent) {
            $comment_label = get_comment_label(array(
                'label' => pg_product_question_mail_label($comment['kind'], $page['comments_label'])
            ));
            $comment_label_lowercase = pg_comment_label_in_sentence($comment_label);
            // What the comment is written on: its name and a record's code.
            $thread = pg_comment_admin_mail_thread($page['id'], $comment['item_type'], $comment['item_id']);
            // A product question has a subject of its own.
            $question_subject = pg_product_question_mail_subject($comment['kind'], ($comment['kind'] === 'question') ? pg_comment_item_name($comment['item_type'], $comment['item_id']) : '');
            if ($question_subject !== '') {
                $page['comments_administrator_email_subject'] = $question_subject;
            }
            // If the administrator e-mail subject is not blank,
            // then prepare it for output and set it to the e-mail subject
            if ($page['comments_administrator_email_subject'] != '') {
                // If the item is a submitted form, then replace variables
                // in subject with submitted form data
                if ($comment['item_type'] == 'submitted_form') {
                    $subject = get_variable_submitted_form_data_for_content($page['id'], $comment['item_id'], $page['comments_administrator_email_subject'], $prepare_for_html = false);
                    // Otherwise the item is not a submitted form, so just use the subject.
                } else {
                    $subject = $page['comments_administrator_email_subject'];
                }
                // Otherwise, use the default subject.
            } else {
                $subject = pg_comment_admin_mail_subject(lang(array('string' => 'A {var:1} has been added and published.', 'vars' => $comment_label_lowercase)), $thread);
            }
            $body = lang(array('string' => 'The following {var:1} has been added and published', 'vars' => $comment_label_lowercase)) . ':' . "\n" . "\n" . pg_comment_admin_mail_about($thread) . lang('Display Name') . ': ' . $comment['name'] . "\n" . "\n" . pg_comment_parent_mail_line(pg_comment_parent_told($parent, $comment['page_id'])) . pg_comment_label_line_start($comment_label, lang(array('info' => ''))) . ': ' . $comment['message'] . "\n";
            // A record's comment on a designed page links with the record's ?r=,
            // as add_comment.php's own mail does; every comment shows and a
            // comments widget opens the page of the thread that holds this one.
            $query_string = pg_comment_view_query(get_query_string_for_page_url((($comment['item_type'] == 'submitted_form') ? 'form item view' : $page['type']), $comment['item_id'], $comment['item_type']), $comment['id']);
            // Mailed links use the configured hostname: comments arrive from anonymous
            // visitors, and a spoofed Host header must not choose where this points.
            $body .= "\n" . lang(array('string' => 'The {var:1} appears at the link below.', 'vars' => $comment_label_lowercase)) . "\n" . "\n" . URL_SCHEME . HOSTNAME_SETTING . PATH . encode_url_path($page['name']) . $query_string . '#c-' . $comment['id'];

            return array($subject, $body);
        });
        email(array(
            'to' => $administrator_email_addresses,
            'from_name' => ORGANIZATION_NAME,
            'from_email_address' => EMAIL_ADDRESS,
            'subject' => $subject,
            'body' => $body,
            'source' => 'comment',
            'queue' => true
        ));
    }
}
function send_comment_email_to_custom_form_submitter($comment_id)
{
    // get comment data
    $query = "SELECT 

            comments.page_id,

            comments.item_id,

            comments.name,

            comments.message,

            files.name as file_name,

            files.size as file_size,

            comments.created_timestamp

        FROM comments

        LEFT JOIN files ON comments.file_id = files.id

        WHERE comments.id = ?";
    $result = db_q($query, array((string) $comment_id)) or output_error(lang('Query failed.'));
    $row = mysqli_fetch_assoc($result);
    $page_id = $row['page_id'];
    $item_id = $row['item_id'];
    $name = $row['name'];
    $message = $row['message'];
    $file_name = $row['file_name'];
    $file_size = $row['file_size'];
    $created_timestamp = $row['created_timestamp'];
    // get page properties
    $query = "SELECT

            page.page_type,

            page.comments_submitter_email_page_id,

            page.comments_submitter_email_subject,

            custom_form_pages.submitter_email_from_email_address

        FROM page

        LEFT JOIN form_item_view_pages ON

            (page.page_id = form_item_view_pages.page_id)

            AND (form_item_view_pages.collection = 'a')

        LEFT JOIN custom_form_pages ON form_item_view_pages.custom_form_page_id = custom_form_pages.page_id

        WHERE page.page_id = ?";
    $result = db_q($query, array((string) $page_id)) or output_error(lang('Query failed.'));
    $row = mysqli_fetch_assoc($result);
    $page_type = $row['page_type'];
    $submitter_email_from_email_address = $row['submitter_email_from_email_address'];
    $comments_submitter_email_page_id = $row['comments_submitter_email_page_id'];
    $comments_submitter_email_subject = $row['comments_submitter_email_subject'];
    // get forms reference code
    $query = "SELECT reference_code FROM forms WHERE id = ?";
    $result = db_q($query, array((string) $item_id)) or output_error(lang('Query failed.'));
    $row = mysqli_fetch_assoc($result);
    $reference_code = $row['reference_code'];
    // The author of a public thread follows it like anybody else and hears of
    // this comment by the watchers' e-mail, while they follow.
    if (pg_comment_author_follows($page_id, $item_id)) {
        return;
    }
    $email_address = pg_comment_submitter_address($item_id);
    // if there is a page to send and an e-mail address to e-mail, e-mail page
    if ($comments_submitter_email_page_id && $email_address) {
        if ($submitter_email_from_email_address) {
            $from_email_address = $submitter_email_from_email_address;
        } else {
            $from_email_address = EMAIL_ADDRESS;
        }
        // check the subject line for variable data and replace any variables with content from the submitted form
        $comments_submitter_email_subject = pg_site_lang(function () use ($page_id, $item_id, $comments_submitter_email_subject) {
            return pg_comment_mail_subject_filled($page_id, $item_id, $comments_submitter_email_subject);
        });
        // The reader did not make this request: the comment's writer, on a page in
        // another site language, or the member of staff who publishes it did.
        $extra_system_content = pg_site_lang(function () use ($name, $message, $file_name, $file_size, $created_timestamp, $comment_id, $page_id, $reference_code) {
            // No name, or the stored 'Anonymous', reads in the site language.
            $name = pg_comment_display_name($name);
            $output_file_attachment = '';
            // if there is a file attachment, then output it
            if ($file_name != '') {
                // we are using a separate link for the image and the file name because we don't want an underline on the image and we don't want to have to update all themes with new CSS
                $output_file_attachment = '<div class="software_attachment" style="margin-top: 1.5em"><a href="' . OUTPUT_PATH . h(encode_url_path($file_name)) . '" target="_blank" style="background: none; padding: 0"><img src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/images/icon_attachment.png" width="16" height="16" alt="attachment" title="" border="0" style="padding-right: .5em; vertical-align: middle" /></a><a href="' . OUTPUT_PATH . h(encode_url_path($file_name)) . '" target="_blank">' . h($file_name) . '</a> (' . convert_bytes_to_string($file_size) . ')</div>';
            }
            // set body message
            return '<div class="comment">

                    <div class="name_line"><span class="added_by">' . lang('Added by') . '</span> <span class="name">' . h($name) . '</span></div>

                    <div class="date_and_time">' . get_absolute_time(array(
                    'timestamp' => $created_timestamp,
                    'size' => 'long',
                    'timezone_type' => 'site'
                )) . '</div>

                    <br />

                    <div class="message">' . convert_text_to_html($message) . '</div>

                    ' . $output_file_attachment . '

                </div>

                <div style="margin-top: 1em;"><a class="software_input_submit_primary reply_button" href="' . h(URL_SCHEME . HOSTNAME_SETTING . PATH . encode_url_path(get_page_name($page_id)) . pg_comment_view_query('?r=' . $reference_code, $comment_id) . '#c-' . $comment_id) . '">' . lang('View or Reply') . '</a></div>';
        });
        require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
        // Drawn as the site's own page, not in the request's language.
        $body = pg_staff_lang(function () use ($comments_submitter_email_page_id, $extra_system_content, $comment_id) {
            // An e-mail page that places a comments widget is told which comment this is: the widget draws it in its
            // own layout and the markup above is then left out (widgets_comments.php). Any other e-mail page is drawn
            // as before, with the markup in its System region.
            pg_widget_load('comments');
            if (pg_comments_page_has_widget($comments_submitter_email_page_id)) {
                $body = get_page_content($comments_submitter_email_page_id, $system_content = '', $extra_system_content, $mode = 'preview', $email = true, array('email_sent' => true, 'comment_id' => (int) $comment_id));
            } else {
                $body = get_page_content($comments_submitter_email_page_id, $system_content = '', $extra_system_content, $mode = 'preview', $email = true, array('email_sent' => true));
            }

            return $body;
        });
        pg_comment_announce_mail(array(
            'to' => $email_address,
            'from_name' => ORGANIZATION_NAME,
            'from_email_address' => $from_email_address,
            'subject' => $comments_submitter_email_subject,
            'format' => 'html',
            'body' => $body,
            'source' => 'comment',
            'queue' => true
        ));
    }
}
function send_comment_email_to_watchers($comment_id)
{
    // get comment and page info (the email_page join is used to determine if the page still exists)
    $query = "SELECT 

            comments.page_id,

            comments.item_id,

            comments.item_type,

            comments.name,

            comments.message,

            files.name as file_name,

            files.size as file_size,

            comments.created_timestamp,

            comments.created_user_id,

            writer.user_email AS writer_email,

            page.page_name,

            page.page_type,

            page.page_folder,

            page.comments_watcher_email_page_id,

            page.comments_watcher_email_subject,

            email_page.page_id as email_page_id

        FROM comments

        LEFT JOIN files ON comments.file_id = files.id

        LEFT JOIN page ON comments.page_id = page.page_id

        LEFT JOIN page AS email_page ON page.comments_watcher_email_page_id = email_page.page_id

        LEFT JOIN user AS writer ON comments.created_user_id = writer.user_id

        WHERE comments.id = ?";
    $result = db_q($query, array((string) $comment_id)) or output_error(lang('Query failed.'));
    $row = mysqli_fetch_assoc($result);
    $page_id = $row['page_id'];
    $item_id = $row['item_id'];
    $item_type = $row['item_type'];
    $name = $row['name'];
    $message = $row['message'];
    $file_name = $row['file_name'];
    $file_size = $row['file_size'];
    $created_timestamp = $row['created_timestamp'];
    $writer_user_id = $row['created_user_id'];
    $writer_email = (string) $row['writer_email'];
    $page_name = $row['page_name'];
    $page_type = $row['page_type'];
    $page_folder = $row['page_folder'];
    $comments_watcher_email_page_id = $row['comments_watcher_email_page_id'];
    $comments_watcher_email_subject = $row['comments_watcher_email_subject'];
    $email_page_id = $row['email_page_id'];
    // A page built in the visual editor shows a record with its Form Item
    // View widget and its comments belong to that record, as on a form item
    // view page (add_comment.php decides the same): the link carries ?r=
    // and the subject may name the record's fields.
    if (($page_type != 'form item view') && ($item_type == 'submitted_form')) {
        $page_type = 'form item view';
    }
    // A form record its page would answer with 404 (a draft under the record
    // view's filters) is mailed to no watcher: the e-mail page draws it by
    // id, past those filters.
    // A record that moved between pages of its form is followed on all of
    // them, and a comment left behind goes out while another page shows it.
    $record_state = (($email_page_id != '') && ($item_type == 'submitted_form')) ? pg_comment_record_view_state($page_id, $item_id) : null;
    $record_thread = null;
    if ($record_state !== null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_record_threads.php');
        $record_thread = pg_comment_record_mail($page_id, $item_id, $record_state);
        $record_state = $record_thread['state'];
    }
    if (!pg_comment_watcher_record_live($item_type, $record_state)) {
        return;
    }
    // if the page to be e-mailed still exists, then continue to e-mail watchers
    if ($email_page_id != '') {
        if ($record_thread !== null) {
            $watchers = pg_comment_record_watchers($page_id, $record_thread['form'], $record_thread['pages']);
        } else {
            // get all watchers for this page and etc.
            $query = "SELECT

                    watchers.user_id,

                    watchers.email_address AS watcher_email_address,

                    user.user_email AS user_email_address

                FROM watchers

                LEFT JOIN user ON watchers.user_id = user.user_id

                WHERE

                    (watchers.page_id = ?)

                    AND (watchers.item_id = ?)

                    AND (watchers.item_type = ?)";
            $result = db_q($query, array((string) $page_id, (string) $item_id, (string) $item_type)) or output_error(lang('Query failed.'));
            $watchers = array();
            // loop through all watchers in order to add them to array
            while ($row = mysqli_fetch_assoc($result)) {
                $watchers[] = $row;
            }
        }
        $home_pages = ($record_thread !== null) ? $record_thread['home'] : array();
        // Only a watcher who may open the page right now is written to, by
        // the page's own view rule: the e-mail carries the comment's text. A
        // record view for signed-in visitors needs a login like a folder.
        $watchers = pg_comment_watchers_with_access($watchers, pg_comment_watcher_page_public(pg_page_is_draft($page_folder) ? 'private' : get_access_control_type($page_folder), ($item_type == 'submitted_form') ? pg_comment_record_view_access($page_id) : null) && ((count($home_pages) === 0) || pg_comment_record_mail_opens($home_pages)), function ($user_id) use ($page_folder, $page_id, $home_pages) {
            return pg_comment_watcher_can_view($page_folder, $user_id, $page_id) && ((count($home_pages) === 0) || pg_comment_record_mail_opens($home_pages, $user_id));
        });
        // Somebody the submitter e-mail tells of this comment is not told twice.
        $watchers = pg_comment_watchers_without($watchers, pg_comment_submitter_mail_address($page_id, $item_type, $item_id, $writer_user_id));
        // if the page that the comment was added to is a form item view, then check the subject line for variable data and replace any variables with content from the submitted form
        if ($page_type == 'form item view') {
            $comments_watcher_email_subject = pg_site_lang(function () use ($page_id, $item_id, $comments_watcher_email_subject) {
                return pg_comment_mail_subject_filled($page_id, $item_id, $comments_watcher_email_subject);
            });
        }
        // Every comment shows and a comments widget opens the page of the
        // thread that holds this one.
        $query_string = pg_comment_view_query(get_query_string_for_page_url($page_type, $item_id, $item_type), $comment_id);
        // The reader did not make this request: the comment's writer, on a page in
        // another site language, or the member of staff who publishes it did.
        $extra_system_content = pg_site_lang(function () use ($name, $message, $file_name, $file_size, $created_timestamp, $comment_id, $page_name, $query_string) {
            // No name, or the stored 'Anonymous', reads in the site language.
            $name = pg_comment_display_name($name);
            $output_file_attachment = '';
            // if there is a file attachment, then output it
            if ($file_name != '') {
                // we are using a separate link for the image and the file name because we don't want an underline on the image and we don't want to have to update all themes with new CSS
                $output_file_attachment = '<div class="software_attachment" style="margin-top: 1.5em"><a href="' . OUTPUT_PATH . h(encode_url_path($file_name)) . '" target="_blank" style="background: none; padding: 0"><img src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/images/icon_attachment.png" width="16" height="16" alt="attachment" title="" border="0" style="padding-right: .5em; vertical-align: middle" /></a><a href="' . OUTPUT_PATH . h(encode_url_path($file_name)) . '" target="_blank">' . h($file_name) . '</a> (' . convert_bytes_to_string($file_size) . ')</div>';
            }
            // set body message
            return '<div class="comment">

                    <div class="name_line"><span class="added_by">' . lang('Added by') . '</span> <span class="name">' . h($name) . '</span></div>

                    <div class="date_and_time">' . get_absolute_time(array(
                    'timestamp' => $created_timestamp,
                    'size' => 'long',
                    'timezone_type' => 'site'
                )) . '</div>

                    <br />

                    <div class="message">' . convert_text_to_html($message) . '</div>

                    ' . $output_file_attachment . '

                </div>

                <div style="margin-top: 1em;"><a class="software_input_submit_primary reply_button" href="' . h(URL_SCHEME . HOSTNAME_SETTING . PATH . encode_url_path($page_name) . $query_string . '#c-' . $comment_id) . '">' . lang('View or Reply') . '</a></div>';
        });
        require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
        // Drawn as the site's own page, not in the request's language.
        $body = pg_staff_lang(function () use ($comments_watcher_email_page_id, $extra_system_content, $comment_id) {
            // An e-mail page that places a comments widget is told which comment this is: the widget draws it in its
            // own layout and the markup above is then left out (widgets_comments.php). Any other e-mail page is drawn
            // as before, with the markup in its System region.
            pg_widget_load('comments');
            if (pg_comments_page_has_widget($comments_watcher_email_page_id)) {
                $body = get_page_content($comments_watcher_email_page_id, $system_content = '', $extra_system_content, $mode = 'preview', $email = true, array('email_sent' => true, 'comment_id' => (int) $comment_id));
            } else {
                $body = get_page_content($comments_watcher_email_page_id, $system_content = '', $extra_system_content, $mode = 'preview', $email = true, array('email_sent' => true));
            }

            return $body;
        });
        // E-mail each watcher once, the comment's own writer excepted: the
        // writer is often a watcher of the thread too, and is written to
        // again when a moderator publishes their comment.
        foreach (pg_comment_watcher_addresses($watchers, $writer_user_id, $writer_email) as $to) {
            pg_comment_announce_mail(array(
                'to' => $to,
                'from_name' => ORGANIZATION_NAME,
                'from_email_address' => EMAIL_ADDRESS,
                'subject' => $comments_watcher_email_subject,
                'format' => 'html',
                'body' => $body,
                'source' => 'comment',
                'queue' => true
            ));
        }
    }
}
/**
 * Runs a builder of a mail about a placed order that somebody else sends (a
 * member of staff, the job), in the language the customer checked out in
 * (orders.legal_acceptance), or the site's source language when the order
 * names none or the site no longer serves it.
 *
 * @param array    $order a row with legal_acceptance
 * @param callable $build
 * @return mixed what the builder returns
 */
function pg_order_mail_lang(array $order, callable $build)
{
    $legal = pg_order_legal_acceptance_read($order['legal_acceptance'] ?? null, '', 0, pg_tr_served_languages());

    return ($legal['language'] !== '') ? pg_tr_hold_language($legal['language'], $build) : pg_site_lang($build);
}

/**
 * The language an automatic campaign about an order is written in: the one
 * the customer checked out in (orders.legal_acceptance).
 *
 * @param int $order_id
 * @return string '' when the order names none, or one the site no longer
 *                serves beside its own
 */
function pg_auto_campaign_order_language($order_id)
{
    if (((int) $order_id <= 0) || !pg_schema_has('orders', 'legal_acceptance')) {
        return '';
    }

    $json = db_value("SELECT legal_acceptance FROM orders WHERE id = '" . (int) $order_id . "'");

    return pg_order_legal_acceptance_read(is_string($json) ? $json : null, '', 0, pg_tr_served_languages())['language'];
}

/**
 * Runs the builder of an automatic campaign about an order in the language
 * the customer ordered in, else that of the visitor's own page or one already
 * held, else the site's source language; never the panel's or the job's. The
 * request has its own language back after, also when the builder throws.
 *
 * @param int      $order_id 0 for a campaign about no order: it is built in
 *                           the language the request has
 * @param callable $build
 * @return mixed what the builder returns
 */
function pg_auto_campaign_lang($order_id, callable $build)
{
    if ((int) $order_id <= 0) {
        return $build();
    }

    $language = pg_auto_campaign_order_language($order_id);

    if ($language === '') {
        return pg_site_lang($build, true);
    }

    pg_auto_campaign_renderer_language();

    return pg_tr_hold_language($language, $build);
}

/**
 * Lets get_page_content() translate a page in a request without a page
 * language (the panel, a job, the API): it asks whether the constant is
 * there before it reads a translation, and pg_tr_language() for the language
 * itself, which is held. Empty, it changes no other text of the request.
 *
 * @return void
 */
function pg_auto_campaign_renderer_language()
{
    if (!defined('FRONTEND_LANGUAGE')) {
        define('FRONTEND_LANGUAGE', '');
    }
}

/**
 * Whether a language beside the site's own is spoken now: its texts and page
 * addresses differ. A held source language has neither.
 *
 * @return bool
 */
function pg_auto_campaign_translated()
{
    return pg_tr_active() && (pg_tr_language() !== pg_tr_source_language());
}

/**
 * The words before the preferences link that the send adds to a plain-text
 * commercial campaign, in the language of the order it is about, else in the
 * site's: the job and the staff who send it speak the panel's.
 *
 * @param int $email_campaign_id
 * @return string
 */
function pg_auto_campaign_preferences_label($email_campaign_id)
{
    static $labels = array();

    $email_campaign_id = (int) $email_campaign_id;

    if (!isset($labels[$email_campaign_id])) {
        $order_id = (int) db_value("SELECT order_id FROM email_campaigns WHERE id = '" . $email_campaign_id . "'");
        $label = function () {
            return lang('Update email preferences or unsubscribe');
        };
        $labels[$email_campaign_id] = ($order_id > 0) ? pg_auto_campaign_lang($order_id, $label) : pg_site_lang($label, true);
    }

    return $labels[$email_campaign_id];
}

/**
 * The page of an automatic campaign in the language held: the texts it reads
 * from the database, and its links to pages in the language's directory. A
 * link to a field (^^tracking_url^^) is no address yet and stays. Unchanged
 * in the site's source language, whose pages have no directory.
 *
 * @param string $body
 * @return string
 */
function pg_auto_campaign_page_translated($body)
{
    if (!pg_auto_campaign_translated()) {
        return $body;
    }

    $body = preg_replace('/(\shref\s*=\s*["\'])(?=\^\^)/i', '$1#pg-field:', (string) $body);

    return str_replace('#pg-field:^^', '^^', pg_tr_email($body));
}

/**
 * Builds the options for a pick list of email campaign profiles.
 *
 * @param int[] $exclude_ids  Profiles left out (a profile and those that follow it)
 * @param int   $keep_id      The stored pick, listed even when excluded so the
 *                            picker shows what is saved
 * @return array label => id
 */
function get_email_campaign_profile_options($exclude_ids = array(), $keep_id = 0)
{
    $email_campaign_profile_options = array();
    $email_campaign_profile_options['-' . lang(array('string' => 'Select {var:1}', 'vars' => array(lang('campaign profile')))) . '-'] = '';
    // Get email campaign profiles in order to prepare options.
    $email_campaign_profiles = db_items("SELECT

            id,

            name,

            created_user_id

        FROM email_campaign_profiles

        ORDER BY name ASC");
    // Loop through the profiles in order to prepare options.
    foreach ($email_campaign_profiles as $email_campaign_profile) {
        // If this user has a role greater than a user role or if this user is the creator,
        // then add this profile as an option.
        if (
            ((USER_ROLE < 3) || (USER_ID == $email_campaign_profile['created_user_id']))
            && (
                !in_array((int) $email_campaign_profile['id'], $exclude_ids, true)
                || ((int) $email_campaign_profile['id'] == (int) $keep_id)
            )
        ) {
            $email_campaign_profile_options[h($email_campaign_profile['name'])] = $email_campaign_profile['id'];
        }
    }
    return $email_campaign_profile_options;
}

/**
 * The language PHPMailer writes its error messages in: the panel language
 * when PHPMailer ships phpmailer.lang-<code>.php for it, '' (its own
 * English) for English or a language it has no file for.
 *
 * @param string $code panel language code
 * @param string $dir  PHPMailer's language folder, ending in a slash
 * @return string
 */
function pg_mail_phpmailer_language($code, $dir)
{
    $code = strtolower((string) $code);

    if (($code === 'en') || !preg_match('/^[a-z]{2}(_[a-z]{2,4})?$/', $code)) {
        return '';
    }

    return is_file($dir . 'phpmailer.lang-' . $code . '.php') ? $code : '';
}

/**
 * Reads back the mail-merge fields the editor stored percent-encoded inside a
 * tag (href="%5E%5Ereview_url%5E%5E", the hex digits in either case) as
 * ^^review_url^^, so they are filled like the plain form. Run on a page's
 * body before its addresses are made whole: an encoded field reads there as a
 * relative address. Only a whole field in a tag is read back; any other
 * percent sign of an address, and text between tags, stay as written.
 *
 * @param string        $html
 * @param string[]|null $names the fields to read back; null for any name of
 *                             letters, digits and "_". A body that already
 *                             holds submitted values names its own.
 * @return string
 */
function pg_mail_decode_merge_fields($html, $names = null)
{
    $html = (string) $html;

    if (($names === array()) || (stripos($html, '%5E%5E') === false)) {
        return $html;
    }

    $name = ($names === null) ? '[A-Za-z0-9_]+' : implode('|', array_map(function ($name) {
        return preg_quote((string) $name, '/');
    }, $names));
    $token = '/%5[eE]%5[eE](' . $name . ')%5[eE]%5[eE]/';

    $result = preg_replace_callback('/<[^<>]*>/', function ($tag) use ($token) {
        return preg_replace($token, '^^$1^^', $tag[0]);
    }, $html);

    return ($result === null) ? $html : $result;
}

/**
 * Takes the scheme off a link whose address is exactly a mail-merge field that
 * holds a whole address (href="http://^^review_url^^" becomes
 * href="^^review_url^^"). The editor's Link dialog puts its default protocol
 * (http://) in front of whatever is typed into it, and the field brings its
 * own, so the e-mail would link to "http://https://...". Any other address,
 * one with a host or more text around the field included, is left as it is.
 *
 * @param string $body   the e-mail's HTML
 * @param array  $fields names of the fields that hold a whole address; by
 *                       default those of the auto campaigns: review_url
 *                       (review request), tracking_url (order shipped and
 *                       order delivered), subscription_card_url and
 *                       subscription_confirm_url (subscription payment failed),
 *                       access_buy_url (access ends soon)
 * @return string
 */
function pg_mail_merge_address_hrefs($body, $fields = array('review_url', 'tracking_url', 'subscription_card_url', 'subscription_confirm_url', 'booking_manage_url', 'booking_meeting_url', 'credit_account_url', 'access_buy_url'))
{
    $body = (string) $body;
    $names = array();

    foreach ((array) $fields as $field) {
        if ((string) $field !== '') {
            $names[] = preg_quote((string) $field, '/');
        }
    }

    if (!$names || ($body === '')) {
        return $body;
    }

    // The field must close the attribute with the quote that opened it.
    $result = preg_replace(
        '/(<\s*a\s(?:[^>]*?\s)?href\s*=\s*(["\']))\s*https?:\/\/(\^\^(?:' . implode('|', $names) . ')\^\^)(?=\2)/i',
        '$1$3',
        $body);

    return ($result === null) ? $body : $result;
}

// The create_auto_email_campaigns() calls a contact_group.members_changed
// event makes: one per contact it put into the group, each once, with the
// group as the profiles' action_item_id. Every other event, and a change that
// only took contacts out, makes none.
function pg_contact_group_joined_campaign_calls($event, $data)
{
    $calls = array();

    if (((string) $event !== 'contact_group.members_changed') || !is_array($data) || ((int) ($data['id'] ?? 0) <= 0)) {
        return $calls;
    }

    $seen = array();

    foreach ((array) ($data['added'] ?? array()) as $contact_id) {
        $contact_id = (int) $contact_id;

        if (($contact_id <= 0) || isset($seen[$contact_id])) {
            continue;
        }

        $seen[$contact_id] = true;

        $calls[] = array(
            'action' => 'contact_group_joined',
            'action_item_id' => (int) $data['id'],
            'contact_id' => $contact_id,
        );
    }

    return $calls;
}

// Heard from pg_announce(): every door that puts contacts into a group (the
// contact screens, a form, an order, the API, the rule recompute) announces
// contact_group.members_changed there, so a profile with the "joined a
// group" action sends each contact who joined one mail under the purpose
// rules of every profile mail (create_auto_email_campaigns()). One count
// first: a recompute pass of thousands reads no contact while no enabled
// profile follows the group.
function pg_contact_group_joined_heard($event, $data)
{
    $calls = pg_contact_group_joined_campaign_calls($event, $data);

    if (!$calls) {
        return;
    }

    if ((int) db_value(
        "SELECT COUNT(*) FROM email_campaign_profiles
        WHERE (enabled = '1') AND (action = 'contact_group_joined') AND (action_item_id = '" . (int) $calls[0]['action_item_id'] . "')"
    ) < 1) {
        return;
    }

    foreach ($calls as $call) {
        create_auto_email_campaigns($call);
    }
}

// Whether a contact put into a group is opted out of that group's e-mail: the
// group takes e-mail subscriptions and the contact's opt_in row for it says 0.
// A missing row (NULL) is subscribed, as for a manual campaign to the group
// (pg_email_campaign_opt_in_condition()). Pure.
function pg_auto_campaign_group_opted_out($email_subscription, $opt_in)
{
    return ((string) $email_subscription === '1') && ($opt_in !== null) && ((string) $opt_in === '0');
}

/**
 * An HTML mail page with a base tag and absolute addresses, the one rule of
 * every mail made from a page: relative links, images and background images
 * become addresses of the site. As in a browser, a name ("shop", "./shop")
 * is below the site's folder, and a path from the root ("/shop/x", as the
 * software writes them, folder included) and "../x" are below the host. A
 * page that has a base tag of its own is left as it is, and so is an address
 * that is whole already: one naming its scheme (tel:, data:, cid: and the
 * rest), a protocol-relative //host, an #anchor, or a mail-merge field
 * (href="^^review_url^^"), which holds a whole address.
 * Pure but for PATH, read when no $base is given.
 *
 * @param string      $body the page's HTML
 * @param string      $site scheme and host, no trailing slash (https://example.com)
 * @param string|null $base the site's base path, "/" at the root; null for PATH
 * @return string
 */
function pg_mail_page_absolute_links($body, $site, $base = null)
{
    $body = (string) $body;

    if (preg_match('/<\s*base\s+[^>]*href\s*=\s*["\'](?:http:\/\/|https:\/\/|ftp:\/\/).*?["\']/is', $body)) {
        return $body;
    }

    if ($base === null) {
        $base = defined('PATH') ? PATH : '/';
    }

    $folder = trim((string) $base, '/');
    $root = $site . '/';
    $home = ($folder === '') ? $root : $root . h($folder) . '/';

    // The quote and the spaces before an address are taken possessively, so
    // a refused lookahead cannot backtrack to read the quote or a space as
    // the start of a relative address (url('//cdn...') became
    // url(https://site/'//cdn...')).
    $lead = '\s*+';
    // Not an address that is whole already, then the start that names where
    // a relative one begins.
    $relative = '(?![a-z][a-z0-9+.\-]*:|\/\/|\^\^|#)(\/|\.\.\/|\.\/|)';

    $patterns = array(
        // Links.
        '/(<\s*a\s+[^>]*href\s*=\s*["\']' . $lead . ')' . $relative . '(.*?["\'].*?>)/is',
        // Images.
        '/(<\s*img\s+[^>]*src\s*=\s*["\']' . $lead . ')' . $relative . '(.*?["\'].*?>)/is',
        // CSS background images, the quote optional.
        '/(background-image\s*:\s*url\s*\(' . $lead . '["\']?+' . $lead . ')' . $relative . '(.*?\))/is',
        // HTML background images.
        '/(background\s*=\s*["\']' . $lead . ')' . $relative . '(.*?["\'])/is',
    );

    $body = preg_replace_callback('/<head>/i', function () use ($home) {
        return '<head>' . "\n" . '<base href="' . $home . '" />';
    }, $body);

    return (string) preg_replace_callback($patterns, function ($match) use ($root, $home) {
        return $match[1] . ((($match[2] === '/') || ($match[2] === '../')) ? $root : $home) . $match[3];
    }, $body);
}

/**
 * The tracking code a commercial mail's links carry (?t=): the page's name,
 * then the day and time it was made, in the site's date order. Pure but for
 * DATE_FORMAT.
 *
 * @param string $page_name
 * @param int    $time
 * @return string
 */
function pg_mail_page_tracking_code($page_name, $time)
{
    $month_and_day = (defined('DATE_FORMAT') && (DATE_FORMAT == 'month_day')) ? 'm/d' : 'd/m';

    return $page_name . '_' . date($month_and_day . '/Y_h:i_A', (int) $time);
}

/**
 * Whether a link's query already carries a t parameter, so no tracking code
 * is added to it. Only a parameter named t counts: cat=, sort= or format=
 * hold the letters "t=" too and must still get the code. The query may come
 * from HTML, where the parameters are joined with "&amp;". Pure.
 *
 * @param string $query the query of a link, without "?"
 * @return bool
 */
function pg_mail_query_has_tracking_code($query)
{
    return (bool) preg_match('/(?:^|&|;)t=/', (string) $query);
}

/**
 * The page of an e-mail drawn, or why it cannot be. A page that needs a record
 * or a right it was not given ends in output_error(), which prints a screen
 * and exits: in a visitor's request that is their answer to a form that was
 * saved, in a job every mail and run still waiting. Here it is the reason of
 * this mail alone.
 *
 * @param callable $draw returns the page's HTML
 * @return array html, error ('' when it was drawn)
 */
function pg_mail_page_drawn($draw)
{
    $throws = pg_error_throws();
    $level = ob_get_level();
    $context = function_exists('pg_sw_render_context') ? pg_sw_render_context() : null;
    $drawn = array('html' => '', 'error' => '');

    pg_error_throws(true);

    try {
        $drawn['html'] = (string) call_user_func($draw);
    } catch (Throwable $e) {
        // The screen's "Go back" link says nothing in a log or a run's result.
        $message = trim(preg_replace('/\s*' . preg_quote(lang('Go back'), '/') . '\s*\.?$/u', '', $e->getMessage()));
        $drawn['error'] = ($message !== '') ? $message : get_class($e);

        while (ob_get_level() > $level) {
            ob_end_clean();
        }

        if ($context !== null) {
            pg_sw_render_context($context);
        }
    } finally {
        pg_error_throws($throws);
    }

    return $drawn;
}

/**
 * An HTML mail with ?t=<code> on every link to this site that has none yet,
 * so a visit from the mail is counted as the campaign's. A link to another
 * site, a mailto: link, the mail's own #anchor and one whose address is a
 * mail-merge field (its address is known only once the field is filled, and
 * a code added now would land behind its #fragment) are left as they are.
 * With $email_medium, utm_medium=email follows the code: a mail program sends
 * no referring site, so without it the visit counts as Direct. A link with a
 * medium of its own, an empty one too, keeps it. Pure.
 *
 * @param string $body
 * @param string $code         pg_mail_page_tracking_code()
 * @param string $hostname     this site's host name (HOSTNAME_SETTING)
 * @param bool   $email_medium
 * @return string
 */
function pg_mail_page_tracking_codes($body, $code, $hostname, $email_medium = false)
{
    $body = (string) $body;
    $host = mb_strtolower(str_replace('www.', '', (string) $hostname));

    preg_match_all('/(<\s*a\s+[^>]*href\s*=\s*["\']\s*)(.*?)(\s*["\'].*?>)/is', $body, $links);

    foreach ($links[0] as $key => $link) {
        $url = str_replace(array("\r\n", "\n"), '', $links[2][$key]);

        if (mb_substr($url, 0, 2) == '^^' || mb_substr($url, 0, 1) == '#') {
            continue;
        }

        $parts = @parse_url($url);

        if (
            ($parts == false)
            || (!empty($parts['scheme']) && !in_array(mb_strtolower($parts['scheme']), array('http', 'https'), true))
            || (!empty($parts['host']) && (mb_strtolower(str_replace('www.', '', $parts['host'])) != $host))
            || (!empty($parts['query']) && pg_mail_query_has_tracking_code($parts['query']))
        ) {
            continue;
        }

        $new_url = (!empty($parts['scheme']) ? $parts['scheme'] . '://' : (!empty($parts['host']) ? '//' : ''))
            . (!empty($parts['host']) ? $parts['host'] : '')
            . (!empty($parts['path']) ? $parts['path'] : '')
            . '?' . (!empty($parts['query']) ? $parts['query'] . '&amp;' : '')
            . 't=' . h(urlencode($code))
            . (($email_medium && !preg_match('/(?:^|&|;)utm_medium=/', $parts['query'] ?? '')) ? '&amp;utm_medium=email' : '')
            . (!empty($parts['fragment']) ? '#' . $parts['fragment'] : '');

        $body = str_replace($link, $links[1][$key] . $new_url . $links[3][$key], $body);
    }

    return $body;
}

/**
 * The organization's name and address as a commercial mail's footer gives
 * them: name, address lines, then city, state, zip code and country. The
 * country alone is no address, so it is empty beside an empty one.
 *
 * @return array name, address_1, address_2, city, state, zip_code, country
 */
function pg_mail_organization()
{
    $value = function ($name) {
        return defined($name) ? (string) constant($name) : '';
    };

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

    $organization = array(
        'name'      => $value('ORGANIZATION_NAME'),
        'address_1' => $value('ORGANIZATION_ADDRESS_1'),
        'address_2' => $value('ORGANIZATION_ADDRESS_2'),
        'city'      => $value('ORGANIZATION_CITY'),
        'state'     => $value('ORGANIZATION_STATE'),
        'zip_code'  => $value('ORGANIZATION_ZIP_CODE'),
        'country'   => $value('ORGANIZATION_COUNTRY'),
    );

    if (!pg_organization_address_given($organization)) {
        $organization['country'] = '';
    }

    return $organization;
}

/**
 * The organization's name and address on one line, the parts that are not
 * empty joined by a space, as a plain text commercial mail ends; in the order
 * of a country that has its own. Pure.
 *
 * @param array $organization pg_mail_organization()
 * @return string
 */
function pg_mail_organization_line($organization)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

    $lines = pg_organization_address_footer_lines((array) $organization);
    $parts = ($lines === null) ? array_values((array) $organization) : array_merge(array($organization['name'] ?? ''), $lines);

    return implode(' ', array_filter(array_map('strval', $parts), function ($part) {
        return $part !== '';
    }));
}

/**
 * The organization's name and address inside the fixed footer of an HTML
 * mail, one part on a line of the source; in the order of a country that has
 * its own. pg_company_renamed_body() finds it again in a stored campaign.
 * Pure.
 *
 * @param array  $organization pg_mail_organization()
 * @param string $between      the white space between two parts
 * @return string HTML
 */
function pg_mail_organization_html($organization, $between = "\n")
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

    $organization = (array) $organization + array_fill_keys(array('name', 'address_1', 'address_2', 'city', 'state', 'zip_code', 'country'), '');
    $lines = pg_organization_address_footer_lines($organization);

    if ($lines !== null) {
        return implode($between, array_map('h', array_merge(array($organization['name']), $lines)));
    }

    return h($organization['name']) . $between . h($organization['address_1']) . $between . h($organization['address_2']) . $between
        . h($organization['city']) . ' ' . h($organization['state']) . ' ' . h($organization['zip_code']) . ' ' . h($organization['country']);
}

/**
 * What a commercial HTML mail's footer says: the organization's name and
 * address and, with a preferences address, the links to update e-mail
 * preferences or unsubscribe, in the language the reader's mail is held in,
 * else the site's: the member of staff or the job that makes it speaks the
 * panel's.
 *
 * @param array  $organization    pg_mail_organization()
 * @param string $preferences_url the preferences screen's address, HTML
 *                                ready (its <email_address_id> placeholder
 *                                is filled per recipient); '' for none
 * @return string HTML
 */
function pg_mail_commercial_content_html($organization, $preferences_url)
{
    $html = pg_mail_organization_html($organization) . '<br>';

    if ((string) $preferences_url !== '') {
        $html .= pg_site_lang(function () use ($preferences_url) {
            return '<a href="' . $preferences_url . '" style="color: #666666">' . lang('Update email preferences') . '</a>' . lang(' or ') . '<a href="' . $preferences_url . '" style="color: #666666">' . lang('unsubscribe') . '</a><br>';
        }, true);
    }

    return $html;
}

/**
 * The commercial footer of an automatic campaign's HTML page: the
 * organization and the links to update e-mail preferences or unsubscribe,
 * whose <email_address_id> placeholder the send fills for the recipient's
 * address. Every commercial mail carries them, with or without a contact.
 * Pure.
 *
 * @param array  $organization pg_mail_organization()
 * @param string $software     scheme, host and software directory, no
 *                             trailing slash
 * @return string HTML
 */
function pg_auto_campaign_commercial_footer_html($organization, $software)
{
    return pg_mail_commercial_content_html($organization, rtrim((string) $software, '/') . '/email_preferences.php?id=<email_address_id></email_address_id>');
}

/**
 * The fields a mail fills for the person it goes to (^^name^^,
 * ^^first_name^^, ^^last_name^^), from their contact: name is the nickname,
 * else salutation, first and last name and suffix. Pure.
 *
 * @param array|null $contact first_name, last_name, nickname, salutation,
 *                            suffix; null for an address with no contact
 * @return array replace_variables() fields
 */
function pg_mail_merge_contact_fields($contact)
{
    $contact = (is_array($contact) ? $contact : array()) + array('first_name' => '', 'last_name' => '', 'nickname' => '', 'salutation' => '', 'suffix' => '');
    $part = function ($key) use ($contact) {
        return trim((string) $contact[$key]);
    };

    $name = ($part('nickname') !== '') ? $part('nickname') : trim(pg_person_name($contact['first_name'], $contact['last_name'],
        $contact['business_country'] ?? '', $contact['salutation'])
        . (($part('suffix') !== '') ? ', ' . $part('suffix') : ''));

    return array(
        array('name' => 'name', 'data' => $name, 'type' => ''),
        array('name' => 'first_name', 'data' => $part('first_name'), 'type' => ''),
        array('name' => 'last_name', 'data' => $part('last_name'), 'type' => ''),
    );
}

/**
 * A profile's text with the fields it must not leave out: each one that has a
 * text and is not used in the body is put at its end, before the footer of a
 * page. Pure.
 *
 * @param string   $body
 * @param string   $format html or plain_text
 * @param array    $fields replace_variables() fields
 * @param string[] $names
 * @return string
 */
function pg_auto_campaign_unless_named($body, $format, array $fields, array $names)
{
    $body = (string) $body;

    foreach ($fields as $field) {
        $text = trim((string) ($field['data'] ?? ''));

        if (($text === '') || !in_array($field['name'] ?? '', $names, true) || (stripos($body, '^^' . $field['name'] . '^^') !== false)) {
            continue;
        }

        $body = pg_mail_body_ended($body, $format, '^^' . $field['name'] . '^^');
    }

    return $body;
}

/**
 * A mail's body with one more paragraph at its end, before the footer of a
 * page. Pure.
 *
 * @param string $body
 * @param string $format html or plain_text
 * @param string $text   as the format takes it; '' leaves the body as it is
 * @return string
 */
function pg_mail_body_ended($body, $format, $text)
{
    if ((string) $text === '') {
        return $body;
    }

    if ($format !== 'html') {
        return rtrim($body) . "\n\n" . $text;
    }

    $paragraph = '<p style="font-family: arial; font-size: 14px; text-align: center; margin: 15px 0; padding: 0 20px">' . $text . '</p>';
    $at = strripos($body, '<div class="software_email_footer"');
    $at = ($at === false) ? strripos($body, '</body>') : $at;

    return ($at === false) ? $body . $paragraph : substr($body, 0, $at) . $paragraph . substr($body, $at);
}

// Create function that is used to see if auto email campaigns need to be created after a specific action has occurred
// and then create them if necessary.
// Properties:
// action: "calendar_event_reserved", "custom_form_submitted", "email_campaign_sent", "order_abandoned", "order_completed", "order_review_request", "order_shipped", "order_delivered", "product_ordered", "subscription_renewed", "subscription_failed", "subscription_cancelled", "subscription_price_changed", "subscription_updated", "booking_confirmed", "booking_reminder", "booking_rescheduled", "booking_cancelled", "contact_group_joined", "credit_issued", "credit_expiring", "access_ending"
// action_item_id: The id of item that is related to the action (e.g. the calendar event id)
// campaign_item_id: The id stored on the campaign when it differs from the profiles'
// action_item_id: a booking's mail is made from the profiles of item 0 and keeps the
// booking's id, so the send attaches its .ics.
// calendar_event_recurrence_number
// order_id: Used by the order_abandoned, order_review_request and access_ending actions.
// due_profile_id: The one profile the campaign is made of, now: the caller has
// already counted its schedule (pg_access_ending_mails_run()).
// purpose: 'commercial' or 'transactional' for the profiles of that purpose alone.
// profile_id: The one profile to make a campaign of, on its own schedule.
// contact_id: The ID of the contact that generated the action.
// record: array(table, id) of the record the contact was read from. One of an earlier holder of the
// contact number goes to the passed address alone, or to nobody (pg_contact_since_of()).
// email_address: You can pass an email address for recipient, instead of the contact above.
// If you pass both, then the contact email address will be used.
// email_address_first: true uses the passed email address before the contact's; the contact's
// opt-out still counts.
// fields: An array of mail-merge fields (e.g. so ^^order_number^^ can be replaced in subject/body).
// unless_named: Names of fields whose text is put at the end of the body when the profile's text does not use the field.
// ending: A closure given the profile and the recipient's address; what it returns, as the profile's format takes it, is put at the end of the body.
// data: An array of misc data that will be passed to get_page_content(), so custom PHP on page can
// use the data.
// subject: A closure that is given a profile's subject and returns the one to fill in, for a
// built-in subject that says more in this one mail (pg_booking_mail_subject()).
// body: The same for a profile's plain-text body (pg_booking_mail_body()).
// words: A closure that is given the whole profile first and returns it, for built-in words that
// follow the reader's language (pg_booking_mail_words_read()).
// fields and data may each be a closure that returns the array: it runs in the language the
// campaign is written in (pg_auto_campaign_lang()), so what it words speaks the reader's language.
function create_auto_email_campaigns($properties)
{
    pg_auto_campaign_lang((int) ($properties['order_id'] ?? 0), function () use ($properties) {
        foreach (array('fields', 'data') as $name) {
            if (isset($properties[$name]) && ($properties[$name] instanceof Closure)) {
                $properties[$name] = $properties[$name]();
            }
        }

        pg_auto_campaigns_write($properties);
    });
}

// Tells the Site Log why a record brought no automatic e-mail: it is an earlier holder's of its
// contact number and holds no address. Nothing when no profile would have made one.
function pg_auto_campaign_earlier_log($action, $action_item_id, array $record)
{
    if ((int) db_value("SELECT COUNT(*) FROM email_campaign_profiles
        WHERE (enabled = '1') AND (action = '" . e($action) . "') AND (action_item_id = '" . e($action_item_id) . "')") === 0) {
        return;
    }

    log_activity(pg_log_lang(array(
        'string' => 'No automatic e-mail ({var:1}) was made for record {var:2}: it belongs to an earlier holder of its contact number and has no e-mail address of its own.',
        'vars'   => array((string) $action, $record[0] . ' ' . (int) $record[1]))), $_SESSION['sessionusername'] ?? '');
}
// Writes the campaigns create_auto_email_campaigns() was asked for, in the language it holds.
function pg_auto_campaigns_write($properties)
{
    // Everything except 'action' is optional (see the notes above), so fill in whatever the
    // caller left out.
    $properties = $properties + array(
        'action_item_id'                   => '',
        'campaign_item_id'                 => null,
        'subject'                          => null,
        'body'                             => null,
        'words'                            => null,
        'calendar_event_recurrence_number' => '',
        'order_id'                         => '',
        'due_profile_id'                   => 0,
        'purpose'                          => '',
        'profile_id'                       => 0,
        'contact_id'                       => '',
        'record'                           => null,
        'email_address'                    => '',
        'fields'                           => array(),
        'data'                             => array());

    $action = $properties['action'];
    $action_item_id = $properties['action_item_id'];
    $campaign_item_id = ($properties['campaign_item_id'] !== null) ? (int) $properties['campaign_item_id'] : $action_item_id;
    $calendar_event_recurrence_number = $properties['calendar_event_recurrence_number'];
    $order_id = $properties['order_id'];
    $due_profile_id = (int) $properties['due_profile_id'];
    $contact_id = $properties['contact_id'];
    // An erased person has no address to write to.
    $email_address = pg_privacy_shown_address($properties['email_address']);
    $fields = $properties['fields'];
    $data = $properties['data'];
    if ($contact_id && $properties['record']) {
        $contact_id = pg_contact_since_of($properties['record'][0], $properties['record'][1], $contact_id);

        if (!$contact_id && !$email_address) {
            pg_auto_campaign_earlier_log($action, $action_item_id, $properties['record']);
        }
    }
    // If a contact id was not passed and there is no email address, then abort.
    if (!$contact_id and !$email_address) {
        return;
    }
    $contact = array();
    // If a contact id was passed, then get contact info in order to determine if contact is
    // opted-out and to get e-mail address.
    if ($contact_id) {
        $contact = db_item("SELECT
                id,
                opt_in,
                email_address
            FROM contacts
            WHERE id = '" . e($contact_id) . "'");
    }
    // If a contact email was found, then use that email address for recipient.
    if (!empty($contact['email_address']) && (empty($properties['email_address_first']) || !$email_address)) {
        $email_address = $contact['email_address'];
        // Otherwise if no email address was passed either, then return, because we have no one to email.
    } else if (!$email_address) {
        return;
    }
    // A contact who joined a subscription group they had unsubscribed from
    // (the opt_in row survives leaving and rejoining the group) gets no
    // commercial mail of that group, as a manual campaign to it leaves them out.
    $group_opted_out = false;
    if (($action === 'contact_group_joined') && !empty($contact['id'])) {
        $group = db_item("SELECT
                contact_groups.email_subscription,
                opt_in.opt_in
            FROM contact_groups
            LEFT JOIN opt_in ON (opt_in.contact_group_id = contact_groups.id) AND (opt_in.contact_id = '" . e($contact['id']) . "')
            WHERE contact_groups.id = '" . e($action_item_id) . "'");
        $group_opted_out = is_array($group) && pg_auto_campaign_group_opted_out($group['email_subscription'], $group['opt_in']);
    }
    // Get all enabled email campaign profiles for this action and action item.
    $email_campaign_profiles = db_items("SELECT

            email_campaign_profiles.id,

            email_campaign_profiles.name,

            email_campaign_profiles.subject,

            email_campaign_profiles.format,

            email_campaign_profiles.body,

            email_campaign_profiles.page_id,

            page.page_name,

            email_campaign_profiles.from_name,

            email_campaign_profiles.from_email_address,

            email_campaign_profiles.reply_email_address,

            email_campaign_profiles.bcc_email_address,

            email_campaign_profiles.schedule_time,

            email_campaign_profiles.schedule_length,

            email_campaign_profiles.schedule_unit,

            email_campaign_profiles.schedule_period,

            email_campaign_profiles.schedule_base,

            email_campaign_profiles.purpose,

            email_campaign_profiles.created_user_id

        FROM email_campaign_profiles

        LEFT JOIN page ON email_campaign_profiles.page_id = page.page_id

        WHERE

            (email_campaign_profiles.enabled = '1')

            AND (email_campaign_profiles.action = '$action')

            AND (email_campaign_profiles.action_item_id = '" . e($action_item_id) . "')

            " . (($due_profile_id > 0) ? "AND (email_campaign_profiles.id = '" . $due_profile_id . "')" : '') . "

            " . (((int) $properties['profile_id'] > 0) ? "AND (email_campaign_profiles.id = '" . (int) $properties['profile_id'] . "')" : '') . "

            " . (($properties['purpose'] !== '') ? "AND (email_campaign_profiles.purpose = '" . e($properties['purpose']) . "')" : '') . "

        ORDER BY email_campaign_profiles.name ASC");
    if ($action === 'calendar_event_reserved') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');
    }
    // Loop through the profiles in order to create auto email campaigns.
    foreach ($email_campaign_profiles as $email_campaign_profile) {
        // The profile's words in the order's language, before a field is filled in.
        $email_campaign_profile = pg_auto_campaign_words_translated($email_campaign_profile, $order_id);
        $email_campaign_profile = $properties['words'] ? $properties['words']($email_campaign_profile) : $email_campaign_profile;
        // If the purpose is commercial and there is a contact email and the contact is opted-out,
        // then we don't want to send email to recipient, so skip to the next profile.
        if ($email_campaign_profile['purpose'] == 'commercial' and !empty($contact['email_address']) and $contact['opt_in'] != 1) {
            continue;
        }
        // The same for a commercial "joined" mail of a group the contact opted out of.
        if ($email_campaign_profile['purpose'] == 'commercial' and $group_opted_out) {
            continue;
        }
        // A second place on the same date brings no second message about that date.
        if (($action === 'calendar_event_reserved') && pg_calendar_event_message_waits($email_campaign_profile, $action_item_id, $calendar_event_recurrence_number, $contact['id'] ?? 0, $email_address)) {
            continue;
        }
        $subject = $properties['subject'] ? $properties['subject']($email_campaign_profile['subject']) : $email_campaign_profile['subject'];
        // If there are mail-merge fields, then replace in subject.
        if ($fields) {
            $subject = replace_variables(array(
                'content' => $subject,
                'fields' => $fields,
                'format' => 'plain_text'
            ));
        }
        // If plain text was selected for the format, then store body in variable
        // and clear page id so that we don't store it with the e-mail campaign.
        if ($email_campaign_profile['format'] == 'plain_text') {
            $body = $properties['body'] ? $properties['body']($email_campaign_profile['body']) : $email_campaign_profile['body'];
            $email_campaign_profile['page_id'] = '';
            // An HTML profile whose page row is gone (LEFT JOIN page gave no
            // name) would queue a body without the page content: skip it.
        } else if ($email_campaign_profile['page_name'] === null) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_page_failed.php');
            pg_mail_page_failed_log(pg_log_lang(array('string' => 'auto campaign for profile ({var:1}) was not created, because the page it sends has been deleted', 'vars' => array($email_campaign_profile['name']))), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');
            continue;
        // Otherwise HTML was selected for the format, so prepare body for that format.
        } else {
            require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');
            // Get html for page.
            $drawn = pg_mail_page_drawn(function () use ($email_campaign_profile, $data) {
                return get_page_content($email_campaign_profile['page_id'], '', '', 'preview', true, array('email_sent' => true) + (array) $data);
            });

            if ($drawn['error'] !== '') {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_page_failed.php');
                pg_mail_page_failed_log(pg_log_lang(array('string' => 'auto campaign for profile ({var:1}) was not created, because the page it sends could not be drawn: {var:2}', 'vars' => array($email_campaign_profile['name'], $drawn['error']))), isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');
                continue;
            }

            $body = pg_mail_decode_merge_fields($drawn['html']);
            // A link made with the editor's Link button to a field holding a whole address (^^review_url^^, ^^tracking_url^^, ...) was stored with http:// in front of it.
            $body = pg_mail_merge_address_hrefs($body);
            $body = pg_auto_campaign_page_translated($body);
            $body = pg_mail_page_absolute_links($body, URL_SCHEME . HOSTNAME_SETTING);
            $commercial_content = '';
            // If the campaign is commercial, then add tracking codes to links and prepare
            // commercial content for footer.
            if ($email_campaign_profile['purpose'] == 'commercial') {
                $body = pg_mail_page_tracking_codes($body, pg_mail_page_tracking_code($email_campaign_profile['page_name'], time()), HOSTNAME_SETTING, true);
                // The preferences and unsubscribe links for every address,
                // a guest's without a contact too: the send fills the
                // placeholder per address, as the plain text footer does.
                $commercial_content = pg_auto_campaign_commercial_footer_html(pg_mail_organization(), URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY);
            }
            // get URL for page
            $page_url = URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_email_campaign.php?r=<reference_code></reference_code>';
            $footer = '<div class="software_email_footer" style="font-family: arial; font-size: 11px; color: #666666; text-align: center; background-color: #ffffff; padding: 5px; margin-top: 15px">
				    <a href="' . $page_url . '" style="color: #666666">' . pg_site_lang(function () { return lang('View this email at our site'); }, true) . '</a><br>
				    ' . $commercial_content . '
				</div>
				</body>';
            $body = preg_replace('/<\/body>/i', pg_regex_replacement($footer), $body);
        }
        // No hard wrap: email() sends through PHPMailer, which encodes a line
        // over 998 characters as quoted-printable; a cut wrap split words,
        // URLs, multibyte characters and inline scripts.
        // If there are mail-merge fields, then replace in body.
        if ($fields) {
            $body = pg_auto_campaign_unless_named($body, $email_campaign_profile['format'], $fields, (array) ($properties['unless_named'] ?? array()));
            $body = replace_variables(array(
                'content' => $body,
                'fields' => $fields,
                'format' => $email_campaign_profile['format']
            ));
        }
        $body = !empty($properties['ending']) ? pg_mail_body_ended($body, $email_campaign_profile['format'], $properties['ending']($email_campaign_profile, $email_address)) : $body;
        // Prepare start date and time for email campaign.
        // We start with the schedule base and then use the length of the schedule to calculate the start timestamp.
        // The calculated start timestamp goes back or forward at least the amount of the schedule length (e.g. 5 days)
        // and then might go back more (for "before") or forward more (for "after") so that the time matches the schedule time override (e.g. 12:00 PM).
        $current_timestamp = time();
        // Set base timestamp differently based on the selected base.
        switch ($email_campaign_profile['schedule_base']) {
            // If the schedule base is the action, then set the base timestamp to the current timestamp.
            case 'action':
                $base_timestamp = $current_timestamp;
                break;
            // The start or the end of the reserved date of the event.
            case 'calendar_event_start_time':
            case 'calendar_event_end_time':
                $base_timestamp = pg_calendar_event_base_time(pg_calendar_event_reserved($action_item_id, $calendar_event_recurrence_number), $email_campaign_profile['schedule_base']);
                break;
        }
        // Set start timestamp differently based on the period.
        switch ($email_campaign_profile['schedule_period']) {
            case 'before':
                // If there is a schedule length, then calculate the start timestamp.
                if ($email_campaign_profile['schedule_length'] != 0) {
                    $start_timestamp = strtotime('-' . $email_campaign_profile['schedule_length'] . ' ' . $email_campaign_profile['schedule_unit'], $base_timestamp);
                    // Otherwise there is not a schedule length, so just set the start timestamp to the base timestamp.
                } else {
                    $start_timestamp = $base_timestamp;
                }
                // If there is a schedule time, and the calculated start time does not happen to equal that time,
                // then adjust the start timestamp to be at the schedule time.
                if (($email_campaign_profile['schedule_time'] != '00:00:00') && (date('H:i:s', $start_timestamp) != $email_campaign_profile['schedule_time'])) {
                    // If the schedule time comes before the calculated start time, then set the start timestamp
                    // to the schedule time on the same calculated date.
                    if ($email_campaign_profile['schedule_time'] < date('H:i:s', $start_timestamp)) {
                        $start_timestamp = strtotime(date('Y-m-d', $start_timestamp) . ' ' . $email_campaign_profile['schedule_time'], $start_timestamp);
                        // Otherwise the schedule time comes after the calculated start time, so set the start timestamp
                        // to the schedule time on the day before the calculated date.
                    } else {
                        $start_timestamp = strtotime('-1 day', $start_timestamp);
                        $start_timestamp = strtotime(date('Y-m-d', $start_timestamp) . ' ' . $email_campaign_profile['schedule_time'], $start_timestamp);
                    }
                }
                break;
            case 'after':
                // If there is a schedule length, then calculate the start timestamp.
                if ($email_campaign_profile['schedule_length'] != 0) {
                    $start_timestamp = strtotime('+' . $email_campaign_profile['schedule_length'] . ' ' . $email_campaign_profile['schedule_unit'], $base_timestamp);
                    // Otherwise there is not a schedule length, so just set the start timestamp to the base timestamp.
                } else {
                    $start_timestamp = $base_timestamp;
                }
                // If there is a schedule time, and the calculated start time does not happen to equal that time,
                // then adjust the start timestamp to be at the schedule time.
                if (($email_campaign_profile['schedule_time'] != '00:00:00') && (date('H:i:s', $start_timestamp) != $email_campaign_profile['schedule_time'])) {
                    // If the schedule time comes after the calculated start time, then set the start timestamp
                    // to the schedule time on the same calculated date.
                    if ($email_campaign_profile['schedule_time'] > date('H:i:s', $start_timestamp)) {
                        $start_timestamp = strtotime(date('Y-m-d', $start_timestamp) . ' ' . $email_campaign_profile['schedule_time'], $start_timestamp);
                        // Otherwise the schedule time comes before the calculated start time, so set the start timestamp
                        // to the schedule time on the day after the calculated date.
                    } else {
                        $start_timestamp = strtotime('+1 day', $start_timestamp);
                        $start_timestamp = strtotime(date('Y-m-d', $start_timestamp) . ' ' . $email_campaign_profile['schedule_time'], $start_timestamp);
                    }
                }
                break;
        }
        // The caller has counted the schedule: the campaign is due now.
        if ($due_profile_id > 0) {
            $start_timestamp = $current_timestamp;
        }
        // If the campaign is set to be scheduled for the present or future, then create campaign.
        // We don't create campaigns if the scheduled date and time is in the past.
        if ($start_timestamp >= $current_timestamp) {
            $start_date_and_time = date('Y-m-d H:i:s', $start_timestamp);
            $status = 'ready';
            // Create e-mail campaign.
            db("INSERT INTO email_campaigns (

                    type,

                    email_campaign_profile_id,

                    action,

                    action_item_id,

                    calendar_event_recurrence_number,

                    order_id,

                    from_name,

                    from_email_address,

                    reply_email_address,

                    bcc_email_address,

                    subject,

                    format,

                    body,

                    page_id,

                    start_time,

                    status,

                    purpose,

                    created_user_id,

                    created_timestamp,

                    last_modified_user_id,

                    last_modified_timestamp)

                VALUES (

                    'automatic',

                    '" . $email_campaign_profile['id'] . "',

                    '" . $action . "',

                    '" . e($campaign_item_id) . "',

                    '" . $calendar_event_recurrence_number . "',

                    '" . e($order_id) . "',

                    '" . e($email_campaign_profile['from_name']) . "',

                    '" . e($email_campaign_profile['from_email_address']) . "',

                    '" . e($email_campaign_profile['reply_email_address']) . "',

                    '" . e($email_campaign_profile['bcc_email_address']) . "',

                    '" . e($subject) . "',

                    '" . $email_campaign_profile['format'] . "',

                    '" . e($body) . "',

                    '" . $email_campaign_profile['page_id'] . "',

                    '$start_date_and_time',

                    '$status',

                    '" . e($email_campaign_profile['purpose']) . "',

                    '" . $email_campaign_profile['created_user_id'] . "',

                    UNIX_TIMESTAMP(),

                    '" . $email_campaign_profile['created_user_id'] . "',

                    UNIX_TIMESTAMP())");
            $email_campaign_id = mysqli_insert_id(db::$con);
            // Create record for e-mail recipient.
            db("INSERT INTO email_recipients (

                    email_campaign_id,

                    type,

                    email_address,

                    contact_id)

                VALUES (

                    '$email_campaign_id',

                    'automatic',

                    '" . e($email_address) . "',

                    '" . (isset($contact['id']) ? (int) $contact['id'] : 0) . "')");
            // Get user-friendly action name for log message, in the panel's language.
            pg_tr_suspend(true);
            switch ($action) {
                case 'calendar_event_reserved':
                    $log_action = lang('calendar event reserved');
                    break;
                case 'custom_form_submitted':
                    $log_action = lang('custom form submitted');
                    break;
                case 'email_campaign_sent':
                    $log_action = lang('auto campaign sent');
                    break;
                case 'order_abandoned':
                    $log_action = lang('order abandoned');
                    break;
                case 'order_completed':
                    $log_action = lang('order completed');
                    break;
                case 'order_review_request':
                    $log_action = lang('order review request');
                    break;
                case 'order_shipped':
                    $log_action = lang('order shipped');
                    break;
                case 'order_delivered':
                    $log_action = lang('order delivered');
                    break;
                case 'product_ordered':
                    $log_action = lang('product ordered');
                    break;
                case 'subscription_renewed':
                    $log_action = lang('subscription renewed');
                    break;
                case 'subscription_failed':
                    $log_action = lang('subscription payment failed');
                    break;
                case 'subscription_cancelled':
                    $log_action = lang('subscription cancelled');
                    break;
                case 'subscription_price_changed':
                    $log_action = lang('subscription price changed');
                    break;
                case 'subscription_updated':
                    $log_action = lang('subscription changed');
                    break;
                case 'booking_confirmed':
                    $log_action = lang('booking confirmed');
                    break;
                case 'booking_reminder':
                    $log_action = lang('booking reminder');
                    break;
                case 'booking_rescheduled':
                    $log_action = lang('booking rescheduled');
                    break;
                case 'booking_cancelled':
                    $log_action = lang('booking cancelled');
                    break;
                case 'contact_group_joined':
                    $log_action = lang('joined a contact group');
                    break;
                case 'credit_issued':
                    $log_action = lang('store credit issued');
                    break;
                case 'credit_expiring':
                    $log_action = lang('store credit expiring');
                    break;
                case 'access_ending':
                    $log_action = lang('access ends soon');
                    break;
                default:
                    $log_action = $action;
                    break;
            }

            $log_text = lang(array('string' => 'auto campaign for profile ({var:1}) was created because of an action ({var:2})', 'vars' => array($email_campaign_profile['name'], $log_action)));
            pg_tr_suspend(false);
            log_activity($log_text, isset($_SESSION['sessionusername']) ? $_SESSION['sessionusername'] : '');
        }
    }
}
// Create function that is used to replace variables with data (e.g. ^^name^^ in email campaigns)
// Properties:
// content: The content that you want to replace variables in.
// fields: An array of fields
//     name: The system name of the field (e.g. "name")
//     data: The content/data that the variable should be replaced with.
//     type: The type of field (e.g. "standard")
// format: "plain_text" or "html"
function replace_variables($properties)
{
    $content = $properties['content'];
    $fields = $properties['fields'];
    $format = $properties['format'];
    // if the content contains variables then replace them with data
    if (mb_strpos($content, '^^') !== false) {
        // Set prepare for html value based on the format.
        switch ($format) {
            case 'plain_text':
                $prepare_for_html = false;
                break;
            case 'html':
                $prepare_for_html = true;
                break;
        }
        // Get all conditionals.
        preg_match_all('/\[\[(.*?\^\^(.*?)\^\^.*?)(\|\|(.*?))?\]\]/si', $content, $conditionals, PREG_SET_ORDER);
        // Loop through all conditionals in order to replace them with either the positive or negative version
        // depending on whether there is data for a field or not.
        foreach ($conditionals as $conditional) {
            $whole_string = $conditional[0];
            $positive_string = $conditional[1];
            // Optional capture group: absent when the conditional has no else part.
            $negative_string = $conditional[4] ?? '';
            $field_name = $conditional[2];
            // Assume that the field name is not valid, until we find out otherwise.
            $field_name_valid = false;
            // Loop through the fields in order to determine if the field name is valid
            // and store field data in $field variable for use below.
            foreach ($fields as $field) {
                // If this field name matches the field name from the variable, then the field name from the variable is valid,
                // so remember that and break out of the loop.
                if ($field['name'] == $field_name) {
                    $field_name_valid = true;
                    break;
                }
            }
            // If the field name is valid, then replace conditional.
            if ($field_name_valid == true) {
                // If there is data to output, use first part of conditional.
                if ($field['data'] != '') {
                    $content = str_replace($whole_string, $positive_string, $content);
                    // Otherwise there is no data to output, so use second part of conditional.
                } else {
                    $content = str_replace($whole_string, $negative_string, $content);
                }
            }
        }
        // Replace every variable in one pass over the content, so a value
        // already filled in (e.g. a customer-typed name holding ^^code^^) is
        // never read again as a variable: it would take that field's data and
        // leave the field's own place raw.
        $content = preg_replace_callback('/\^\^(.*?)\^\^(%%(.*?)%%)?/i', function ($variable) use ($fields, $format, $prepare_for_html) {
            $field_name = $variable[1];
            $date_format = '';
            // If a date format was passed along with the variable, then store that.
            if (isset($variable[3]) == true) {
                $date_format = $variable[3];
                // If the format is html, then that means we have to use unhtmlspecialchars()
                // because the date format might contain HTML entities (e.g. &lt;)
                // and the date() function would convert those characters into date elements.
                if ($format == 'html') {
                    $date_format = unhtmlspecialchars($date_format);
                }
            }
            foreach ($fields as $field) {
                if ($field['name'] == $field_name) {
                    // Update the data so that it is ready for output (e.g. convert dates to fiendly formats).
                    return (string) prepare_form_data_for_output($field['data'], $field['type'] ?? '', $prepare_for_html, $date_format);
                }
            }
            // Not a field of this message: left as written.
            return $variable[0];
        }, $content);
    }
    return $content;
}

// These two aliases are file-scoped: from this point to the end of the file an
// unqualified "Exception" resolves to PHPMailer\PHPMailer\Exception rather than the
// global class. Any catch or type hint below that means the global one must spell it
// "\Exception" explicitly.

/**
 * The name outgoing mail introduces itself with: the Message-ID domain and the
 * EHLO greeting.
 *
 * PHPMailer takes it from the web request when there is one. A scheduled job
 * has no request, so it falls back to the machine name ("WIN-4F2...") or to
 * localhost.localdomain, and receiving filters score both against the
 * message. The site's configured hostname is the name that belongs there.
 *
 * @return string A dotted host name, or '' to leave PHPMailer's own choice.
 */
function pg_mail_hostname()
{
    $host = defined('HOSTNAME_SETTING') ? strtolower(trim((string) HOSTNAME_SETTING)) : '';

    // A configured "example.com:8080" names the host, not the port.
    $host = preg_replace('/:\d+$/', '', $host);

    if (
        ($host === '')
        || (strpos($host, '.') === false)
        || filter_var($host, FILTER_VALIDATE_IP)
        || !preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $host)
        || preg_match('/\.(localhost|local|localdomain|test|invalid)$/', $host)
    ) {
        return '';
    }

    return $host;
}

/**
 * The envelope sender (Return-Path) for a message.
 *
 * Normally the From address. The exception is an authenticated SMTP account
 * whose login is an address on a different domain from the one in From: the
 * receiving server checks SPF against the envelope domain, and the server that
 * actually hands the message over is the one the SMTP account belongs to, so
 * an envelope on the From domain fails SPF whenever that domain does not list
 * the account's server. Many submission servers also refuse an envelope the
 * account does not own. The login address passes both checks and is where
 * bounces belong. Domains that are the same or one inside the other are left
 * alone, since they already align.
 *
 * @param PHPMailer $mail               Configured for its transport already.
 * @param string    $from_email_address
 * @return string
 */
function pg_mail_envelope_sender($mail, $from_email_address)
{
    if (($mail->Mailer !== 'smtp') || !$mail->SMTPAuth) {
        return $from_email_address;
    }

    $login = trim((string) $mail->Username);

    if (!filter_var($login, FILTER_VALIDATE_EMAIL) || !filter_var($from_email_address, FILTER_VALIDATE_EMAIL)) {
        return $from_email_address;
    }

    $login_domain = strtolower(substr(strrchr($login, '@'), 1));
    $from_domain = strtolower(substr(strrchr($from_email_address, '@'), 1));

    if (
        ($login_domain === $from_domain)
        || (substr($login_domain, -strlen('.' . $from_domain)) === '.' . $from_domain)
        || (substr($from_domain, -strlen('.' . $login_domain)) === '.' . $login_domain)
    ) {
        return $from_email_address;
    }

    return $login;
}

/**
 * The connected account a kind of mail is sent from, or null when it goes
 * through the SMTP server or mail() as before.
 *
 * SMTP Settings stores the choice per kind (SYSTEM_MAIL_CONNECTION,
 * CAMPAIGN_MAIL_CONNECTION in data/config.php). An account that has since
 * been disconnected, or serves neither sending e-mail nor a mailbox (whose
 * permission carries sending), is no choice.
 *
 * @param string $type 'system' or 'campaign'
 * @return array|null the account (pg_connect_account())
 */
function pg_mail_connection($type)
{
    $constant = ($type === 'campaign') ? 'CAMPAIGN_MAIL_CONNECTION' : 'SYSTEM_MAIL_CONNECTION';
    $connection_id = defined($constant) ? (int) constant($constant) : 0;

    if ($connection_id <= 0) {
        return null;
    }

    $account = pg_connect_account($connection_id);

    if (!is_array($account) || !pg_mail_account_sends($account['purposes'])) {
        return null;
    }

    return $account;
}

/**
 * How campaigns were set to leave on E-mail sending (config_text
 * campaign_mail_way): 'system' (the same way as system e-mail), 'server' (the
 * campaign server alone, no sending service), an account or service way, or
 * '' when never chosen, which keeps the order campaigns always had.
 *
 * @return string
 */
function pg_mail_campaign_way()
{
    return function_exists('pg_config_text') ? pg_config_text('campaign_mail_way') : '';
}

/**
 * Which kind's account and server a message of a type leaves through, and
 * whether a sending service may take it. Only campaigns have a way of their
 * own; every other type (system, a Workspace mailbox's answer through the
 * site, one nobody knows yet) leaves as system e-mail does, so PHP mail() is
 * reached only when the site has no account, service or server for it. Pure.
 *
 * @param string $type         email()'s type: system, campaign or another
 * @param string $campaign_way pg_mail_campaign_way()
 * @return array kind (system or campaign),
 *               service (a sending service switched on may send it)
 */
function pg_mail_kind_route($type, $campaign_way)
{
    if ($type === 'campaign') {
        if ($campaign_way === 'system') {
            return array('kind' => 'system', 'service' => true);
        }

        return array('kind' => 'campaign', 'service' => ($campaign_way !== 'server'));
    }

    return array('kind' => 'system', 'service' => true);
}

/**
 * The way one email() message leaves, read from its properties: its own
 * server ('smtp', a Workspace mailbox's) first, then its own connected
 * account ('connection'), which take no kind and no sending service;
 * otherwise its kind's way (pg_mail_kind_route()). Pure.
 *
 * @param array  $properties   email()'s properties
 * @param string $campaign_way pg_mail_campaign_way() for a campaign, else ''
 * @return array own (smtp, connection or ''), kind (system, campaign, ''
 *               for a message with its own way), service
 */
function pg_mail_message_route(array $properties, $campaign_way)
{
    if (isset($properties['smtp']) && is_array($properties['smtp']) && !empty($properties['smtp']['host'])) {
        return array('own' => 'smtp', 'kind' => '', 'service' => false);
    }

    if (!empty($properties['connection'])) {
        return array('own' => 'connection', 'kind' => '', 'service' => false);
    }

    $type = (isset($properties['type']) && is_string($properties['type'])) ? $properties['type'] : 'system';

    return array('own' => '') + pg_mail_kind_route($type, $campaign_way);
}

/**
 * The From and Reply-To of a message sent from a connected account.
 *
 * A mailbox sends as itself: Gmail rewrites any other From to the account,
 * Microsoft refuses one the account may not send as. So the message is from
 * the account, under the name it was given, and replies go to the address
 * it was meant to come from unless it already names where replies go.
 *
 * @param string $account_address the connected account
 * @param string $from_email_address
 * @param string $reply_to
 * @return array array('from' => string, 'reply_to' => string)
 */
function pg_mail_connection_from($account_address, $from_email_address, $reply_to)
{
    $account_address = trim((string) $account_address);
    $from_email_address = (string) $from_email_address;
    $reply_to = (string) $reply_to;

    if (!filter_var($account_address, FILTER_VALIDATE_EMAIL) || (strcasecmp($account_address, $from_email_address) === 0)) {
        return array('from' => $from_email_address, 'reply_to' => $reply_to);
    }

    return array(
        'from'     => $account_address,
        'reply_to' => (trim($reply_to) !== '') ? $reply_to : $from_email_address,
    );
}

/**
 * The finished message, as an SMTP server would have received it.
 *
 * PHPMailer builds and signs it (preSend()) without connecting anywhere.
 * Over SMTP the Bcc recipients travel only in the envelope; a provider's API
 * reads them from the message, so the header is put back in front - after
 * signing, which never covers Bcc.
 *
 * @param PHPMailer $mail set to SMTP, for CRLF line ends
 * @return string
 * @throws Exception when PHPMailer cannot build it
 */
function pg_mail_connection_mime($mail)
{
    $mail->preSend();

    $mime = $mail->getSentMIMEMessage();
    $bcc = $mail->getBccAddresses();

    if ($bcc) {
        $mime = $mail->addrAppend('Bcc', $bcc) . $mime;
    }

    return $mime;
}

/**
 * The request that hands a message to a provider (the purpose 'mail' says
 * how, per provider).
 *
 * @param array  $send the provider's entry under 'send'
 * @param string $mime
 * @return array ok, body, headers, error, permanent (a refusal no later
 *               attempt changes: the message as stored is too large)
 */
function pg_mail_connection_request($send, $mime)
{
    $body = (isset($send['encoding']) && ($send['encoding'] === 'base64')) ? base64_encode($mime) : $mime;
    $max_bytes = isset($send['max_bytes']) ? (int) $send['max_bytes'] : 0;

    if (($max_bytes > 0) && (strlen($body) > $max_bytes)) {
        return array(
            'ok'      => false,
            'body'    => '',
            'headers' => array(),
            'error'   => lang(array(
                'string' => 'The message is {var:1} and the account takes at most {var:2}. Send large files as a link.',
                'vars'   => array(convert_bytes_to_string(strlen($body)), convert_bytes_to_string($max_bytes)))),
            'permanent' => true,
        );
    }

    return array(
        'ok'      => true,
        'body'    => $body,
        'headers' => array('Content-Type: ' . $send['content_type'], 'Accept: application/json'),
        'error'   => '',
        'permanent' => false,
    );
}

/**
 * Whether a provider's HTTP answer to a send refuses the message itself, so
 * that sending it again fails the same way: 413, the message is too large.
 * An expired sign-in, a missing permission, a rate limit or a server fault
 * can pass, and the queue tries again. Pure.
 *
 * @param int $status
 * @return bool
 */
function pg_mail_connection_status_permanent($status)
{
    return ((int) $status === 413);
}

/**
 * Sends a finished message from a connected account.
 *
 * @param array  $account pg_connect_account()
 * @param string $mime
 * @return array error ('' when the provider took it, otherwise why not),
 *               permanent (sending the same message again fails the same way)
 */
function pg_mail_connection_deliver($account, $mime)
{
    $purpose = pg_connect_purpose('mail');

    if (!is_array($purpose) || !isset($purpose['send'][$account['provider']])) {
        return array('error' => lang('This kind of connection is not available.'), 'permanent' => false);
    }

    $send = $purpose['send'][$account['provider']];
    $request = pg_mail_connection_request($send, $mime);

    if (!$request['ok']) {
        return array('error' => $request['error'], 'permanent' => !empty($request['permanent']));
    }

    $result = pg_connect_api($account['id'], 'POST', $send['url'], array(
        'body'     => $request['body'],
        'headers'  => $request['headers'],
        'timeout'  => 60,
        'max_body' => 65536,
        'agent'    => 'mail',
    ), isset($send['scopes']) ? $send['scopes'] : array());

    if ($result['ok']) {
        return array('error' => '', 'permanent' => false);
    }

    $permanent = pg_mail_connection_status_permanent($result['status']);

    // Google and Microsoft both answer {"error": {"message": ...}}.
    if (is_array($result['data']) && isset($result['data']['error']['message']) && is_string($result['data']['error']['message'])) {
        return array('error' => pg_connect_clip($account['label'] . ': ' . $result['data']['error']['message']), 'permanent' => $permanent);
    }

    return array('error' => pg_connect_clip($account['label'] . ': ' . (($result['error'] !== '') ? $result['error'] : 'HTTP ' . (int) $result['status'])), 'permanent' => $permanent);
}

/**
 * The DNS TXT record a site publishes for its DKIM key: the public key's
 * base64 body, without the PEM lines, under <selector>._domainkey.<domain>.
 *
 * @param string $selector
 * @param string $domain
 * @param string $public_pem
 * @return string
 */
function pg_dkim_txt_record($selector, $domain, $public_pem)
{
    $public = trim(str_replace(
        array('-----BEGIN PUBLIC KEY-----', '-----END PUBLIC KEY-----', "\r", "\n"),
        '',
        $public_pem
    ));

    return $selector . '._domainkey.' . $domain . ' IN TXT "v=DKIM1; k=rsa; p=' . $public . '"';
}

/**
 * A new RSA 2048 key pair for signing the site's mail. Nothing is written:
 * the SMTP settings screen replaces the pair in use only once this returns
 * one, so a server where OpenSSL cannot make a key keeps signing with the
 * old pair.
 *
 * @param string $selector
 * @param string $domain
 * @return array|false array('private' => PEM, 'public' => PEM, 'txt_record' => string),
 *                     or false when OpenSSL could not make or export a key
 */
function pg_dkim_key_pair($selector, $domain)
{
    if (!function_exists('openssl_pkey_new') || !function_exists('openssl_pkey_export') || !function_exists('openssl_pkey_get_details')) {
        return false;
    }

    $made = pg_openssl_key_new(array('private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA));

    if (!$made) {
        return false;
    }

    // The export reads the same configuration file the key was made with.
    $private = '';

    if (!@openssl_pkey_export($made['key'], $private, null, $made['arguments']) || (trim((string) $private) === '')) {
        return false;
    }

    $details = @openssl_pkey_get_details($made['key']);

    if (!$details || empty($details['key'])) {
        return false;
    }

    return array(
        'private'    => $private,
        'public'     => $details['key'],
        'txt_record' => pg_dkim_txt_record($selector, $domain, $details['key']),
    );
}

/**
 * The mark this site puts on every mail it sends (the X-Pinegrap-Mail
 * header), so a Workspace mailbox of the same site turns its own mail away
 * instead of answering it in a loop. Derived from the site's key, so the
 * mail of another Pinegrap site, a shop writing to its supplier's support
 * box, still comes in.
 *
 * @return string 16 hex characters
 */
function pg_mail_site_mark()
{
    $key = defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '';

    if ($key === '') {
        $key = pg_mail_hostname() . '|' . (defined('EMAIL_ADDRESS') ? (string) EMAIL_ADDRESS : '');
    }

    return substr(hash_hmac('sha256', 'pinegrap-mail', $key), 0, 16);
}

/**
 * The threading headers email() takes from its 'headers' property: only
 * Message-ID, In-Reply-To and References, each one or more <id@host>
 * tokens. Anything else, or a value that could carry another header, is
 * dropped.
 *
 * @param mixed $headers name => value
 * @return array Message-ID, In-Reply-To, References (only those given and valid)
 */
function pg_mail_thread_headers($headers)
{
    $names = array('message-id' => 'Message-ID', 'in-reply-to' => 'In-Reply-To', 'references' => 'References');
    $out = array();

    foreach ((array) $headers as $name => $value) {
        $key = strtolower(trim((string) $name));

        if (!isset($names[$key]) || !is_string($value)) {
            continue;
        }

        $ids = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY);

        if (!$ids || (($key !== 'references') && (count($ids) > 1))) {
            continue;
        }

        foreach ($ids as $id) {
            if (!preg_match('/^<[\x21-\x3B\x3D\x3F-\x7E]+@[A-Za-z0-9.\-\[\]:]+>$/', $id)) {
                continue 2;
            }
        }

        $out[$names[$key]] = implode(' ', $ids);
    }

    return $out;
}

/**
 * A header as the lines it is sent in, without the last line end: folded at
 * its white space so that a line stays within 78 characters where it can, a
 * word (an address, a message id) never broken. Pure.
 *
 * @param string $name
 * @param string $value plain ASCII
 * @param string $eol   the message's line end
 * @return string '' for a value that is empty, holds a line break or another
 *                control character, or has a word no line of 998 characters
 *                (RFC 5322, section 2.1.1) takes: such a header is not sent
 */
function pg_mail_header_fold($name, $value, $eol)
{
    if (preg_match('/[^\x20-\x7E]/', $name . $value) === 1) {
        return '';
    }

    $words = preg_split('/ +/', $value, -1, PREG_SPLIT_NO_EMPTY);

    if (!$words) {
        return '';
    }

    $lines = array();
    $line = $name . ': ' . array_shift($words);

    foreach ($words as $word) {
        if (strlen($line) + 1 + strlen($word) <= 78) {
            $line .= ' ' . $word;
            continue;
        }

        $lines[] = $line;
        $line = ' ' . $word;
    }

    $lines[] = $line;

    return (max(array_map('strlen', $lines)) <= 998) ? implode($eol, $lines) : '';
}

/**
 * What stands in the BCC copy of a campaign mail where the customer's own
 * preferences or unsubscribe link was written out.
 *
 * @return string
 */
function pg_mail_campaign_bcc_left_out()
{
    return (string) lang('[the recipient\'s own link, left out of this copy]');
}

/**
 * The parts of a campaign mail's links that belong to one recipient: their
 * signed preferences link (also the unsubscribe link) and, with a reference
 * code, the web version of their recipient row. Pure.
 *
 * @param string $email_address  the customer's address
 * @param string $reference_code the recipient row's reference code, '' none
 * @return string[]
 */
function pg_mail_campaign_personal_marks($email_address, $reference_code = '')
{
    $marks = array();

    if (trim((string) $email_address) !== '') {
        $marks[] = 'email_preferences.php?id=' . urlencode(pg_email_preferences_id((string) $email_address));
    }

    if (trim((string) $reference_code) !== '') {
        $marks[] = 'view_email_campaign.php?r=' . (string) $reference_code;
    }

    return $marks;
}

/**
 * A campaign body without the customer's own links: a link (<a>) whose
 * address holds one of the marks keeps only its words, and an address
 * holding one written out as text becomes pg_mail_campaign_bcc_left_out().
 * Campaign-wide links (?t= codes) stay. Pure.
 *
 * @param string   $body
 * @param string   $format plain_text | html
 * @param string[] $marks  pg_mail_campaign_personal_marks()
 * @return string
 */
function pg_mail_campaign_bcc_body($body, $format, array $marks)
{
    $body = (string) $body;
    $marks = array_values(array_filter(array_map('strval', $marks), 'strlen'));

    if (empty($marks)) {
        return $body;
    }

    $holds = function ($text) use ($marks) {
        // An HTML attribute writes & as &amp;, which a mark never holds.
        foreach ($marks as $mark) {
            if (strpos($text, $mark) !== false) {
                return true;
            }
        }

        return false;
    };

    $note = pg_mail_campaign_bcc_left_out();

    if ($format === 'html') {
        $body = (string) preg_replace_callback('~<a\b([^>]*)>(.*?)</a\s*>~is', function ($m) use ($holds) {
            return $holds($m[1]) ? $m[2] : $m[0];
        }, $body);
        $note = h($note);
    }

    $quoted = implode('|', array_map(function ($mark) {
        return preg_quote($mark, '~');
    }, $marks));

    return (string) preg_replace('~[^\s"\'<>]*(?:' . $quoted . ')[^\s"\'<>]*~', $note, $body);
}

/**
 * A campaign mail with a BCC, split in two messages. Over SMTP a BCC gets
 * the very message the customer gets, headers and body, so it carried the
 * customer's preferences link and List-Unsubscribe headers, and pressing
 * Unsubscribe in the BCC inbox unsubscribed the customer. The customer's
 * message goes without the BCC and is otherwise unchanged; the copy goes
 * to the BCC address with pg_mail_campaign_bcc_body(), no purpose (email()
 * adds List-Unsubscribe only for a commercial purpose), no bounce
 * reference (a bounce of the copy is not the campaign's) and no sender
 * notice. null when the mail is not a campaign or has no BCC. Pure.
 *
 * @param array    $properties email() properties
 * @param string[] $marks      pg_mail_campaign_personal_marks()
 * @return array|null customer, copy
 */
function pg_mail_campaign_bcc_split(array $properties, array $marks)
{
    $bcc = $properties['bcc'] ?? '';

    if ((($properties['type'] ?? '') !== 'campaign') || (is_array($bcc) ? empty($bcc) : (trim((string) $bcc) === ''))) {
        return null;
    }

    $customer = $properties;
    unset($customer['bcc']);

    $copy = $customer;
    unset($copy['purpose'], $copy['bounce_ref'], $copy['cc'], $copy['keep_mime'], $copy['reference_code'], $copy['contact_id']);
    $copy['to'] = $bcc;
    $copy['to_name'] = '';
    $copy['notify_sender'] = false;
    $copy['body'] = pg_mail_campaign_bcc_body((string) ($properties['body'] ?? ''), (string) ($properties['format'] ?? 'plain_text'), $marks);

    return array('customer' => $customer, 'copy' => $copy);
}

/**
 * The whole mail the last email() call sent, when it was asked for with
 * 'keep_mime' => true ('' otherwise): a Workspace answer puts it into the
 * mailbox's sent folder.
 *
 * @param string|null $set
 * @return string
 */
function pg_mail_last_sent_mime($set = null)
{
    static $mime = '';

    if ($set !== null) {
        $mime = (string) $set;
    }

    return $mime;
}

/**
 * A subject as the one line a mail header takes: a line break, with the
 * blanks around it, is one space. PHPMailer takes the break out alone and
 * leaves the words on both sides joined. Pure.
 *
 * @param mixed $subject
 * @return string
 */
function pg_mail_subject_line($subject)
{
    return trim((string) preg_replace('/[ \t]*[\r\n][ \t\r\n]*/', ' ', (string) $subject));
}

function email($properties)
{
    $to = isset($properties['to']) ? $properties['to'] : '';
    $to_name = isset($properties['to_name']) ? $properties['to_name'] : '';
    $bcc = isset($properties['bcc']) ? $properties['bcc'] : '';
    // 'cc': an address or a list of them, as 'bcc'; carried through the queue too.
    $cc = isset($properties['cc']) ? $properties['cc'] : '';
    $from_name = isset($properties['from_name']) ? $properties['from_name'] : '';
    $from_email_address = isset($properties['from_email_address']) ? $properties['from_email_address'] : '';
    $reply_to = isset($properties['reply_to']) ? $properties['reply_to'] : '';
    $subject = pg_mail_subject_line($properties['subject'] ?? '');
    $format = isset($properties['format']) ? $properties['format'] : 'plain_text';
    $body = isset($properties['body']) ? $properties['body'] : '';
    $type = isset($properties['type']) ? $properties['type'] : 'system';
    $notify_sender = isset($properties['notify_sender']) ? $properties['notify_sender'] : true;
    pg_mail_last_sent_mime('');

    // Anyone can sign in to a demonstration site, so it sends nothing: the
    // server it shares with other sites is not turned into a mail relay.
    if (pg_demo()) {
        log_activity(pg_log_lang(array('string' => 'An e-mail was not sent because this is a demonstration site.')));
        return true;
    }

    // 'queue' => true asks for the message to be handed to the general job
    // (includes/fn/mail_queue.php) instead of being sent within this request,
    // when a job is known to come soon; 'wait' for one that may wait longer.
    // What a queued message refused where it was sent at once becomes.
    $keep_refused = pg_mail_refused_mode($properties);
    unset($properties['keep_refused']);

    if (!empty($properties['queue'])) {
        $queue = $properties['queue'];
        unset($properties['queue']);

        return pg_mail_queue_or_send($properties, $keep_refused, $queue);
    }

    // A campaign mail's BCC gets a message of its own, without the
    // customer's links and List-Unsubscribe headers
    // (pg_mail_campaign_bcc_split()), sent only once the customer's went,
    // so a retried delivery does not copy the BCC again. What the caller
    // reads afterwards (last error, sent MIME) is the customer's message.
    $split = pg_mail_campaign_bcc_split($properties, pg_mail_campaign_personal_marks(is_array($to) ? (string) reset($to) : (string) $to, (string) ($properties['reference_code'] ?? '')));

    if ($split !== null) {
        $sent = email($split['customer']);

        if ($sent) {
            $state = array(pg_mail_last_error(), pg_mail_last_error_permanent(), pg_mail_last_sent_mime(), pg_smtp_tls_last_repair());
            email($split['copy']);
            pg_mail_last_error($state[0]);
            pg_mail_last_error_permanent($state[1]);
            pg_mail_last_sent_mime($state[2]);
            pg_smtp_tls_last_repair($state[3]);
        }

        return $sent;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/mail/recipients.php');
    pg_mail_last_error('');
    pg_mail_last_error_permanent(false);
    pg_mail_last_delivered(array());
    pg_mail_last_missed(array());
    pg_smtp_tls_last_repair('');

    // The addresses nothing can be sent to, left out so the others get the
    // message: address => reason; and the reply addresses among them.
    $left_out = array();
    $no_reply = array();

    // Set while the message is checked against what it was given: a failure
    // there is in the stored properties, so sending again fails the same way.
    $permanent = false;

    // Set when PHP mail() refused a fully built message (pg_mail_send_built()).
    $transport_failed = false;

    // Set when no secure connection to the SMTP server could be made, and
    // the server's route: system, campaign or a Workspace mailbox.
    $unanswered = false;
    $smtp_route = '';

    $mail = new PgMailMessage(true);

    // Why a message did not go is read by staff (the log, the mail queue, the
    // bell), also when a visitor's request sends it: every reason below is
    // worded in the panel language, PHPMailer's own messages too.
    $phpmailer_language = pg_mail_phpmailer_language((string) pg_log_lang(array('info' => '')), PG_FUNCTIONS_DIR . '/includes/phpmailer/language/');
    if ($phpmailer_language !== '') {
        $mail->setLanguage($phpmailer_language, PG_FUNCTIONS_DIR . '/includes/phpmailer/language/');
    }

    try {
        $mail->CharSet = 'UTF-8';
        $mail->XMailer = '';
        PHPMailer::$validator = 'html5';

        // A connected account, chosen on SMTP Settings, comes before the SMTP
        // server. The message is still built as for SMTP (CRLF line ends, the
        // headers a submission server receives); it is handed to the
        // provider's API at the end instead of to a server.
        // 'smtp' names a server of the message's own (a Workspace mailbox
        // answering from its address): host, port, user and the password
        // sealed with pg_connect_seal(), so a queued row never holds it in
        // the clear. It comes before everything else; the writer is waiting,
        // so the timeout is short.
        // The way the message leaves (pg_mail_message_route()): its own
        // server or account, else its kind's way. A campaign may be set to
        // leave as system e-mail does, or through its own server alone;
        // every other type leaves as system e-mail does.
        $route = pg_mail_message_route($properties, ($type === 'campaign') ? pg_mail_campaign_way() : '');
        $smtp = ($route['own'] === 'smtp') ? $properties['smtp'] : null;

        // 'connection' names a connected account of the message's own (a
        // Workspace mailbox's, purpose mail_read): it comes before the one
        // SMTP Settings chose, and a gone one fails the message rather than
        // sending it from another address.
        if ($route['own'] === 'connection') {
            $connection = pg_connect_account((int) $properties['connection']);

            if (!is_array($connection) || !in_array('mail_read', (array) $connection['purposes'], true)) {
                $permanent = true;

                throw new Exception(pg_log_lang(array('string' => 'The connected account answers are sent through is gone or must be connected again.')));
            }
        } else {
            $connection = (!$smtp && ($route['kind'] !== '')) ? pg_mail_connection($route['kind']) : null;
        }

        // A sending service's API (includes/fn/mail_transport.php) takes
        // what no server or account of the message's own, and no connected
        // account chosen for its kind, sends; 'smtp' keeps the server below.
        $transport = (!$smtp && !$connection && $route['service']) ? pg_mail_transport() : 'smtp';

        // The SMTP server whose port a certificate repair stores: system,
        // campaign or a Workspace mailbox ('box' in 'smtp').
        $smtp_box = 0;

        // SMTP config
        if ($smtp) {
            $smtp_secret = pg_connect_unseal(isset($smtp['secret']) ? (string) $smtp['secret'] : '');

            if (!isset($smtp_secret['password'])) {
                $permanent = true;

                throw new Exception(pg_log_lang(array('string' => 'The password of the sending server cannot be read; enter it again.')));
            }

            $mail->isSMTP();
            $mail->Host = (string) $smtp['host'];
            $mail->Port = !empty($smtp['port']) ? (int) $smtp['port'] : 587;
            $mail->SMTPAuth = true;
            $mail->Username = isset($smtp['user']) ? (string) $smtp['user'] : '';
            $mail->Password = (string) $smtp_secret['password'];
            $mail->Timeout = 15;
            $smtp_route = 'mailbox';
            $smtp_box = isset($smtp['box']) ? (int) $smtp['box'] : 0;
        } elseif ($connection) {
            $mail->isSMTP();
        } elseif ($transport !== 'smtp') {
            // Built as for SMTP; handed to the service's API at the end.
            $mail->isSMTP();
        } elseif ($route['kind'] === 'system' && defined('SYSTEM_SMTP_HOSTNAME') && SYSTEM_SMTP_HOSTNAME !== '') {
            $mail->isSMTP();
            $mail->Host = SYSTEM_SMTP_HOSTNAME;
            if (defined('SYSTEM_SMTP_USERNAME') && SYSTEM_SMTP_USERNAME !== '') {
                $mail->SMTPAuth = true;
                $mail->Username = SYSTEM_SMTP_USERNAME;
                $mail->Password = defined('SYSTEM_SMTP_PASSWORD') ? SYSTEM_SMTP_PASSWORD : '';
            }
            $mail->Port = (defined('SYSTEM_SMTP_PORT') && SYSTEM_SMTP_PORT !== '') ? SYSTEM_SMTP_PORT : 587;
            $smtp_route = 'system';
        } elseif ($route['kind'] === 'campaign' && defined('CAMPAIGN_SMTP_HOSTNAME') && CAMPAIGN_SMTP_HOSTNAME !== '') {
            $mail->isSMTP();
            $mail->Host = CAMPAIGN_SMTP_HOSTNAME;
            if (defined('CAMPAIGN_SMTP_USERNAME') && CAMPAIGN_SMTP_USERNAME !== '') {
                $mail->SMTPAuth = true;
                $mail->Username = CAMPAIGN_SMTP_USERNAME;
                $mail->Password = defined('CAMPAIGN_SMTP_PASSWORD') ? CAMPAIGN_SMTP_PASSWORD : '';
            }
            $mail->Port = (defined('CAMPAIGN_SMTP_PORT') && CAMPAIGN_SMTP_PORT !== '') ? CAMPAIGN_SMTP_PORT : 587;
            $smtp_route = 'campaign';
        } elseif (!function_exists('mail')) {
            // No way to send at all until an SMTP server is set up: the queue
            // gives the message up instead of trying it again.
            log_activity(pg_log_lang(array('string' => 'Email could not be sent because the PHP mail() function is disabled.')));
            pg_mail_last_error(pg_log_lang(array('string' => 'Email could not be sent because the PHP mail() function is disabled.')));
            pg_mail_last_error_permanent(true);
            return false;
        }

        // Every SMTP server is verified against the CA store the site chose
        // (platform/ca-store-choice.md); port 465 speaks TLS before the
        // greeting.
        $smtp_cafile = function_exists('pg_ca_bundle_effective') ? (string) pg_ca_bundle_effective() : '';

        if ($smtp_route !== '') {
            $mail->Port = pg_smtp_tls_moved_port($mail->Host, $mail->Port);
            pg_smtp_tls_prepare($mail, $smtp_cafile);

            // A run that has to end within its own time waits less for each
            // answer of the server.
            if (!empty($properties['answer_wait'])) {
                $mail->getSMTPInstance()->Timelimit = min((int) $mail->getSMTPInstance()->Timelimit, max(1, (int) $properties['answer_wait']));
            }
        }

        $mail_hostname = pg_mail_hostname();

        if ($mail_hostname !== '') {
            $mail->Hostname = $mail_hostname;
        }

        // No recipient, or nothing to say: PHPMailer would refuse the message
        // too, but a body of white space alone it would send.
        $problem = pg_mail_permanent_problem($properties);

        if ($problem !== '') {
            $permanent = true;

            throw new Exception(($problem === 'no_recipient')
                ? pg_log_lang(array('string' => 'The message has no recipient.'))
                : pg_log_lang(array('string' => 'The message has no content.')));
        }

        // Addresses. One PHPMailer refuses is left out; the message fails
        // when no main recipient is left.
        $permanent = true;

        $refusal = pg_mail_add_people($mail, 'addAddress', $to, is_array($to) ? '' : $to_name, $left_out);

        if ($refusal) {
            throw $refusal;
        }

        pg_mail_add_people($mail, 'addCC', $cc, '', $left_out);
        pg_mail_add_people($mail, 'addBCC', $bcc, '', $left_out);

        // Those who have it from an earlier attempt (pg_mail_with_delivered()).
        $mail->passBy((array) ($properties['delivered'] ?? array()));

        $header_from = $from_email_address;
        $header_reply_to = $reply_to;

        if ($connection) {
            $sender = pg_mail_connection_from($connection['label'], $from_email_address, $reply_to);
            $header_from = $sender['from'];
            $header_reply_to = $sender['reply_to'];
        }

        $mail->setFrom($header_from, $from_name);
        $mail->Sender = pg_mail_envelope_sender($mail, $header_from);

        // VERP: a queued or campaign message to one recipient carries a
        // signed token in its return path, so the bounce mailbox can tell
        // whose delivery failed (includes/fn/mail_bounces.php). Not through
        // a connected account, whose provider sets its own return path. With
        // PHP's mail() the token stands in a header (pg_mail_bounce_way()).
        if (!$connection && !empty($properties['bounce_ref']) && function_exists('pg_mail_bounce_return_path_for')) {
            $bounce_way = pg_mail_bounce_way($mail->Sender, pg_mail_bounce_return_path_for((string) $properties['bounce_ref'], $to), $mail->Mailer === 'mail');
            $mail->Sender = $bounce_way['sender'];

            if ($bounce_way['header'] !== '') {
                $mail->addCustomHeader(pg_mail_bounce_header_name(), $bounce_way['header']);
            }
        }
        pg_mail_add_people($mail, 'addReplyTo', $header_reply_to, '', $no_reply);

        $permanent = false;

        // Threading headers of an answer, and the site's own mark on every
        // message (pg_mail_site_mark()).
        $thread_headers = pg_mail_thread_headers(isset($properties['headers']) ? $properties['headers'] : array());

        if (isset($thread_headers['Message-ID'])) {
            $mail->MessageID = $thread_headers['Message-ID'];
            unset($thread_headers['Message-ID']);
        }

        foreach ($thread_headers as $header_name => $header_value) {
            $mail->addCustomHeader($header_name, $header_value);
        }

        $mail->addCustomHeader('X-Pinegrap-Mail', pg_mail_site_mark());

        // An answer no person wrote (RFC 3834), so the receiving side's own
        // automatic answers stay quiet instead of starting a loop.
        if (!empty($properties['auto_submitted'])) {
            $mail->addCustomHeader('Auto-Submitted', 'auto-replied');
        }

        // One-click unsubscribe for commercial campaigns (RFC 8058). The
        // mailto part goes to whoever reads the replies.
        $list_unsubscribe_headers = array();

        if (($type === 'campaign') && isset($properties['purpose']) && ($properties['purpose'] === 'commercial')) {
            $list_unsubscribe_headers = pg_mail_list_unsubscribe_for(
                is_array($to) ? (string) reset($to) : (string) $to,
                !empty($reply_to) ? $reply_to : $from_email_address,
                (int) ($properties['contact_id'] ?? 0));

            foreach ($list_unsubscribe_headers as $header_name => $header_value) {
                $mail->addCustomHeader($header_name, $header_value);
            }
        }

        // Attachments: each an array with name and content (the bytes) and
        // optionally type, or with path (a file on this server) and
        // optionally name and type. A path is read at send time, which is
        // what lets a queued message carry a large file; the file is left
        // where it is, deleting it is the caller's decision. A missing file
        // and anything shaped differently are skipped.
        if (!empty($properties['attachments']) && is_array($properties['attachments'])) {
            foreach ($properties['attachments'] as $attachment) {
                if (!is_array($attachment)) {
                    continue;
                }
                if (isset($attachment['path']) && ((string) $attachment['path'] !== '')) {
                    $attachment_path = (string) $attachment['path'];
                    if (!is_file($attachment_path) || !is_readable($attachment_path)) {
                        continue;
                    }
                    $attachment_name = (isset($attachment['name']) && ((string) $attachment['name'] !== '')) ? (string) $attachment['name'] : basename($attachment_path);
                    $mail->addAttachment($attachment_path, $attachment_name, PHPMailer::ENCODING_BASE64, isset($attachment['type']) ? (string) $attachment['type'] : '');
                    continue;
                }
                if (!isset($attachment['name'], $attachment['content'])) {
                    continue;
                }
                $mail->addStringAttachment((string) $attachment['content'], (string) $attachment['name'], PHPMailer::ENCODING_BASE64, isset($attachment['type']) ? (string) $attachment['type'] : '');
            }
        }

        // Subject & body
        $mail->Subject = $subject;
        if ($format === 'html') {
            $body = prepare_page_for_email($body);
            $mail->isHTML(true);
            $mail->Body = $body;
            $mail->AltBody = convert_html_to_text($mail->Body);
            $charset = get_charset($mail->Body);
            $mail->CharSet = $charset ? $charset : 'utf-8';
        } else {
            $mail->Body = $body;
            $mail->CharSet = 'utf-8';
        }

        // DKIM. A sending service signs with the key of the domain set up
        // with it.
        if (($transport === 'smtp') && file_exists(FILE_DIRECTORY_PATH . '/dkim.key')) {
            // The domain Sending domain checks: DKIM_DOMAIN, unless empty or
            // the default config's example.com, else the site address's.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_domain_health.php');
            $mail->DKIM_domain = pg_mail_sending_domain(defined('DKIM_DOMAIN') ? (string) DKIM_DOMAIN : '', EMAIL_ADDRESS);
            $mail->DKIM_private = FILE_DIRECTORY_PATH . '/dkim.key';
            $mail->DKIM_selector = (defined('DKIM_SELECTOR') && DKIM_SELECTOR) ? DKIM_SELECTOR : 'pinegrap';

            // The signature covers the body byte for byte: PHPMailer signs with
            // "simple" body canonicalisation. An 8bit body is exactly what a
            // relay without 8BITMIME rewrites into quoted-printable on the way,
            // and the receiving server then finds a body that no longer matches
            // its signature. Encoding the parts before signing leaves a relay
            // nothing to convert (RFC 6376, section 5.3).
            $mail->Encoding = PHPMailer::ENCODING_QUOTED_PRINTABLE;

            // RFC 8058 requires both List-Unsubscribe headers to be covered by
            // the DKIM signature; a receiver offers the one-click button only
            // then. PHPMailer signs a fixed set of headers unless told more.
            if ($list_unsubscribe_headers) {
                $mail->DKIM_extraHeaders = array_keys($list_unsubscribe_headers);
            }
        }

        if ($connection) {
            $delivery = pg_staff_lang(function () use ($connection, $mail) {
                return pg_mail_connection_deliver($connection, pg_mail_connection_mime($mail));
            });

            if ($delivery['error'] !== '') {
                // A message too large for the account is given up by the
                // queue at once instead of after hours of attempts.
                $permanent = $delivery['permanent'];
                $mail->ErrorInfo = $delivery['error'];
                throw new Exception($delivery['error']);
            }

            pg_mail_after_partly_sent($properties, $mail, $left_out, $no_reply);

            return true;
        }

        if ($transport !== 'smtp') {
            $delivery = pg_staff_lang(function () use ($transport, $mail, $type) {
                return pg_mail_transport_deliver($transport, pg_mail_transport_message($mail, $type, pg_mail_transport_raw($transport)));
            });

            if (!$delivery['ok']) {
                $permanent = $delivery['permanent'];
                $mail->ErrorInfo = $delivery['error'];
                throw new Exception($delivery['error']);
            }

            // The copy a caller keeps (a sent folder): the message as SMTP
            // would have carried it. It is sent already, so a failure to
            // build the copy only leaves it out.
            if (!empty($properties['keep_mime'])) {
                try {
                    $mail->preSend();
                    pg_mail_last_sent_mime($mail->getSentMIMEMessage());
                } catch (Exception $e) {
                    pg_mail_last_sent_mime('');
                }
            }

            pg_mail_after_partly_sent($properties, $mail, $left_out, $no_reply);

            return true;
        }

        try {
            $sent = pg_mail_send_built($mail, $transport_failed, !empty($properties['sent_again']));
        } catch (Exception $e) {
            // A server whose certificate fails, or whose port does not
            // answer, may verify on the same host's other secure port: the
            // message goes out there and the route keeps that port.
            // Otherwise the error says what is wrong with the certificate,
            // or that both ports were tried.
            $repair = ($smtp_route !== '')
                ? pg_staff_lang(function () use ($mail, $smtp_route, $smtp_box, $e, $smtp_cafile) {
                    return pg_smtp_tls_repair($mail, $smtp_route, $smtp_box, ($mail->ErrorInfo !== '') ? $mail->ErrorInfo : $e->getMessage(), $smtp_cafile);
                })
                : null;

            if ($repair === null) {
                throw $e;
            }

            if (!$repair['repaired']) {
                $unanswered = true;
                $mail->ErrorInfo = $repair['sentence'];

                throw new Exception($repair['sentence']);
            }

            $mail->ErrorInfo = '';
            $sent = pg_mail_send_built($mail, $transport_failed, !empty($properties['sent_again']));
        }

        if (!$sent && $transport_failed) {
            throw new Exception(pg_mail_transport_failure_sentence());
        }

        if ($sent && !empty($properties['keep_mime'])) {
            pg_mail_last_sent_mime($mail->getSentMIMEMessage());
        }

        if ($sent) {
            pg_mail_after_partly_sent($properties, $mail, $left_out, $no_reply);
        }

        return $sent;

    } catch (Exception $e) {
        $translations = $mail->getTranslations();
        $unanswered = $unanswered || pg_smtp_tls_port_failure(($mail->ErrorInfo !== '') ? $mail->ErrorInfo : $e->getMessage(), $translations);
        $outcome = pg_mail_failure_outcome(pg_mail_error_printable(($mail->ErrorInfo !== '') ? $mail->ErrorInfo : $e->getMessage(), array(
            isset($translations['smtp_detail']) ? $translations['smtp_detail'] : 'Detail:',
            isset($translations['smtp_code']) ? $translations['smtp_code'] : 'SMTP code:',
            isset($translations['smtp_code_ex']) ? $translations['smtp_code_ex'] : 'Additional SMTP info:',
            isset($translations['smtp_error']) ? $translations['smtp_error'] : 'SMTP server error:',
        )), $permanent, $transport_failed, pg_mail_notice_server_silent($unanswered, $smtp_route, $mail->Host, defined('SYSTEM_SMTP_HOSTNAME') ? SYSTEM_SMTP_HOSTNAME : ''));

        $error = $outcome['error'];
        $permanent = $outcome['permanent'];

        $log = pg_log_lang(array('string' => 'The following email could not be delivered.')) . "\n\n";
        $log .= pg_log_lang(array('string' => 'Error')) . ': ' . $error . "\n\n";
        $log .= pg_log_lang(array('string' => 'Subject')) . ': ' . $subject . "\n";

        // Who has it, from now or from an earlier attempt, is not named among
        // those it could not be delivered to.
        $have = array_merge((array) ($properties['delivered'] ?? array()), $mail->takenRecipients());
        $missed = $have ? array(
            'to'  => pg_mail_still_waiting(array('to' => $to, 'delivered' => $have)),
            'cc'  => pg_mail_still_waiting(array('to' => $cc, 'delivered' => $have)),
            'bcc' => pg_mail_still_waiting(array('to' => $bcc, 'delivered' => $have)),
        ) : array('to' => $to, 'cc' => $cc, 'bcc' => $bcc);

        if (!$have || $missed['to']) {
            $log .= pg_log_lang(array('string' => 'To')) . ': ' . implode(', ', (array) $missed['to']) . "\n";
        }

        if ($missed['cc']) {
            $log .= pg_log_lang(array('string' => 'CC')) . ': ' . implode(', ', (array) $missed['cc']) . "\n";
        }

        if ($missed['bcc']) {
            $log .= pg_log_lang(array('string' => 'BCC')) . ': ' . implode(', ', (array) $missed['bcc']) . "\n";
        }

        $log .= pg_log_lang(array('string' => 'From')) . ': ' . ($from_name ? "$from_name <$from_email_address>" : $from_email_address) . "\n";

        if ($reply_to) {
            $log .= pg_log_lang(array('string' => 'Reply-To')) . ': ' . $reply_to . "\n";
        }

        if (pg_mail_failure_body_shown($properties)) {
            $log .= pg_log_lang(array('string' => 'Body')) . ":\n" . $body;
        }

        $log = pg_mail_failure_unnamed($log, $to, $properties);
        log_activity($log);

        // 'permanent' asks for the notice only when no later attempt can
        // succeed (the mail queue before its last attempt).
        if ($outcome['notify'] && (($notify_sender === 'permanent') ? $permanent : $notify_sender)) {
            email([
                'to' => $from_email_address,
                'to_name' => $from_name,
                'from_name' => ORGANIZATION_NAME,
                'from_email_address' => EMAIL_ADDRESS,
                'subject' => pg_log_lang(array('string' => 'Email delivery failed')) . ' (' . $subject . ')',
                'body' => $log,
                'notify_sender' => false
            ]);
        }

        // Set last: the notice to the sender above is an email() call of its
        // own and resets the values.
        pg_mail_last_error($error);
        pg_mail_last_error_permanent($permanent);
        pg_mail_last_delivered($mail->takenRecipients());
        pg_mail_last_missed(array('missed' => array_map(function ($answer) {
            return $answer['reason'];
        }, $mail->refusedRecipients())));

        return false;
    }
}

// Hands a built PHPMailer message over, as PHPMailer's send() does, in its
// two halves so a failure of the hand-over itself is told apart from one in
// building the message. $transport_failed is set when the PHP mail()
// transport (no SMTP server, no connected account) refused a message that
// was built without fault: the server cannot send e-mail that way, and
// trying the same message again changes nothing. A failure in building, or
// of an SMTP server, leaves it false. Exceptions are passed on. $short: the
// message can be sent later, so the server gets less time to answer the
// connection (pg_smtp_tls_connect_short()).
function pg_mail_send_built($mail, &$transport_failed, $short = false)
{
    $transport_failed = false;

    if (!$mail->preSend()) {
        return false;
    }

    try {
        if ($short) {
            pg_smtp_tls_connect_short($mail);
        }

        $sent = $mail->postSend();
    } catch (\Exception $e) {
        $transport_failed = ($mail->Mailer === 'mail');

        throw $e;
    }

    if (!$sent) {
        $transport_failed = ($mail->Mailer === 'mail');
    }

    return $sent;
}

// Whether email() writes a message's body into the failure entry of the
// activity log and the "delivery failed" notice to the sender: plain text
// only (HTML is left out), and never a message marked 'secret' => true (a
// password reset link, which works for whoever reads it).
function pg_mail_failure_body_shown($properties)
{
    if (!is_array($properties)) return false;
    $format = isset($properties['format']) ? $properties['format'] : 'plain_text';
    return ($format !== 'html') && empty($properties['secret']) && !isset($properties['unnamed']);
}

// The failure entry of a message whose recipient the site no longer keeps:
// 'unnamed' => the word that stands for the address, wherever the entry or
// the server's own answer in it has the address. Other entries stay as they
// are. Pure.
function pg_mail_failure_unnamed($log, $to, $properties)
{
    if (!is_array($properties) || !isset($properties['unnamed'])) return $log;
    return str_ireplace(array_filter(array_map('strval', (array) $to), 'strlen'), (string) $properties['unnamed'], $log);
}

// Looks at 3 different areas of a submitted form in order to determine
// which we consider to be the submitter email address for a submitted form.
function get_submitter_email_address($submitted_form_id)
{
    $submitter_email_address = '';
    // Check if there is a connect-to-contact email field,
    // and use that as the submitter email address if we find one.
    $submitter_email_address = db_value("SELECT form_data.data

        FROM form_data

        LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id

        WHERE

            (form_data.form_id = '" . e($submitted_form_id) . "')

            AND (form_fields.contact_field = 'email_address')

        LIMIT 1");
    // Staff typed the form in for a customer: the customer's address, before
    // that of the account that typed it.
    if (!$submitter_email_address) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/submission_customer.php');
        $submitter_email_address = pg_submission_customer_address($submitted_form_id);
    }
    // If a submitter email address was not found from a
    // contact-to-contact email field, then check if there was a user that
    // submitted form.
    // One typed in for an earlier holder of the contact number is not the account's either.
    if (!$submitter_email_address && !pg_submission_customer_earlier($submitted_form_id)) {
        $submitter_email_address = db_value("SELECT user.user_email

            FROM forms

            LEFT JOIN user ON forms.user_id = user.user_id

            WHERE forms.id = '" . e($submitted_form_id) . "'");
    }
    // If a submitter email address has still not been found,
    // then check for just a field with an email type.
    if (!$submitter_email_address) {
        $email_addresses = db_values("SELECT form_data.data

            FROM form_data

            LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id

            WHERE

                (form_data.form_id = '" . e($submitted_form_id) . "')

                AND (form_fields.type = 'email address')");
        // If only one email address was found,
        // then it is safe to assume that is the submitter
        // email address, so we can use it.
        if (count($email_addresses) == 1) {
            $submitter_email_address = $email_addresses[0];
        }
    }
    // A form without a submitter (no field, no user row) gives '' rather
    // than the NULL db_value() returns, so callers can compare it as text.
    return (string) $submitter_email_address;
}
// Sends the notification e-mails (submitter e-mail and administrator e-mail)
// for a submitted form, and creates any auto e-mail campaigns that are
// triggered by a custom form submission.
// This logic used to live inline in edit_submitted_form.php.  It was extracted
// so that add_submitted_form.php can reuse it instead of duplicating it.
// $require_save_for_later preserves the original behavior of
// edit_submitted_form.php, which only sent notifications for custom forms that
// have save-for-later enabled.
function pg_send_custom_form_notifications($custom_form_page_id, $form_id, $contact_id = 0, $require_save_for_later = false)
{
    $named_contact_id = (int) $contact_id;
    $contact_id = pg_contact_since_of('forms', $form_id, $named_contact_id);

    // The record was just completed outside the site's form: a quiz gets its
    // score now, before an e-mail or a page in it shows the record.
    pg_cf_quiz_rescore($form_id);

    $custom_form = db_item(
        "SELECT
            page.page_id,
            custom_form_pages.form_name,
            custom_form_pages.enabled,
            custom_form_pages.save,
            custom_form_pages.submitter_email,
            custom_form_pages.submitter_email_from_email_address,
            custom_form_pages.submitter_email_subject,
            custom_form_pages.submitter_email_format,
            custom_form_pages.submitter_email_body,
            custom_form_pages.submitter_email_page_id,
            custom_form_pages.administrator_email,
            custom_form_pages.administrator_email_to_email_address,
            custom_form_pages.administrator_email_bcc_email_address,
            custom_form_pages.administrator_email_subject,
            custom_form_pages.administrator_email_format,
            custom_form_pages.administrator_email_body,
            custom_form_pages.administrator_email_page_id
        FROM page
        LEFT JOIN custom_form_pages ON page.page_id = custom_form_pages.page_id
        WHERE
            (page.page_id = '" . e($custom_form_page_id) . "')
            AND " . pg_form_page_sql('page'));

    // If the custom form could not be found, or it is not enabled, then there
    // is nothing to send.
    if (!$custom_form['enabled']) {
        return false;
    }

    // If the caller requires save-for-later to be enabled (edit screen), and it
    // is not enabled, then do not send anything.
    if (($require_save_for_later == true) && (!$custom_form['save'])) {
        return false;
    }

    $submitter_email_address = '';

    // If the submitter or admin email is enabled, then get
    // submitter email address for later.
    if ($custom_form['submitter_email'] or $custom_form['administrator_email']) {
        $submitter_email_address = get_submitter_email_address($form_id);
    }

    // If submitter email is enabled, and a submitter email address
    // was found, then determine if there is a recipient to send email to.
    if ($custom_form['submitter_email'] and $submitter_email_address) {

        if ($custom_form['submitter_email_from_email_address']) {
            $from_email_address = $custom_form['submitter_email_from_email_address'];
        } else {
            $from_email_address = EMAIL_ADDRESS;
        }

        // The signed links (^^email_preferences_url^^, ^^confirm_subscription_url^^)
        // are filled in for the address this copy goes to, and in no other e-mail.
        pg_cf_mail_links_context(array(
            'email_address' => $submitter_email_address,
            'contact_id' => (int) $contact_id,
            'custom_form_page_id' => (int) $custom_form['page_id'],
            'form_id' => (int) $form_id));

        $mail_link_values = pg_cf_mail_link_values();

        // The link fields go into the template before the submitted values, so a
        // value holding "[[" or "]]" cannot open or close a block around other text.
        $build = function () use ($custom_form, $form_id, $mail_link_values, $contact_id) {

            // A known customer reads it in their language, not in the panel's.
            if ((int) $contact_id > 0) {
                $custom_form['submitter_email_subject'] = (string) pg_tr_text((string) $custom_form['submitter_email_subject']);
                $custom_form['submitter_email_body'] = (string) pg_tr_text((string) $custom_form['submitter_email_body']);
            }

            $subject = get_variable_submitted_form_data_for_content($custom_form['page_id'], $form_id, pg_cf_fill_mail_links($custom_form['submitter_email_subject'], $mail_link_values, 'plain_text'), $prepare_for_html = false);

            // If the format of the e-mail should be plain text,
            // then prepare that.
            if ($custom_form['submitter_email_format'] == 'plain_text') {

                // Check the body for variable data and replace
                // any variables with content from the submitted form;
                // an empty body becomes the list of the form's fields.
                $body = get_variable_submitted_form_data_for_content($custom_form['page_id'], $form_id, pg_cf_fill_mail_links(pg_cf_email_body_or_default($custom_form['page_id'], $custom_form['submitter_email_body'], true), $mail_link_values, 'plain_text'), $prepare_for_html = false);

            // Otherwise the format of the e-mail should be HTML, so prepare that.
            } else {

                require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');

                $body = get_page_content($custom_form['submitter_email_page_id'], $system_content = '', $extra_system_content = '', $mode = 'preview', $email = true, array('email_sent' => true, 'form_id' => $form_id));

                if ((int) $contact_id > 0) {
                    $body = pg_tr_email($body);
                }

                // Bare link fields only: the body already holds the submitted values.
                $body = pg_cf_fill_mail_link_tokens($body, $mail_link_values, 'html');

            }

            return array($subject, $body, pg_tr_text((string) $custom_form['form_name']));
        };

        if ((int) $contact_id > 0) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/outside_mail_language.php');
            list($subject, $body, $named) = pg_outside_mail_lang(array('contact_id' => (int) $contact_id, 'email' => $submitter_email_address), $build);
        } else {
            list($subject, $body, $named) = $build();
        }

        email(array(
            'to' => $submitter_email_address,
            'from_name' => ORGANIZATION_NAME,
            'from_email_address' => $from_email_address,
            'subject' => pg_cf_form_mail_subject($subject, $named),
            'format' => $custom_form['submitter_email_format'],
            'body' => $body,
            // A signed link stays out of the failure log and the delivery-failed notice.
            'secret' => pg_cf_mail_links_in($subject . $body, $mail_link_values),
            'source' => 'form:' . (int) $form_id,
            'queue' => true
        ));

        pg_cf_mail_links_context(false);

    }

    // If admin email is enabled, then determine if we should send it.
    if ($custom_form['administrator_email']) {

        $administrator_email_addresses = array();

        if ($custom_form['administrator_email_to_email_address']) {
            $administrator_email_addresses[] = $custom_form['administrator_email_to_email_address'];
        }

        // Get conditional administrators.
        $conditional_administrators = db_values(
            "SELECT form_field_options.email_address
            FROM form_field_options
            LEFT JOIN form_data ON form_field_options.form_field_id = form_data.form_field_id
            WHERE
                (form_field_options.page_id = '" . $custom_form['page_id'] . "')
                AND (form_data.form_id = '" . e($form_id) . "')
                AND (form_field_options.email_address != '')
                AND " . pg_cf_option_answer_sql($custom_form['page_id']));

        // Loop through the conditional administrators in order to add them.
        foreach ($conditional_administrators as $conditional_administrator) {
            // We support multiple conditional admin email addresses, separated by comma,
            // (e.g. ^^example1@example.com,example2@example.com^^), so deal with that.
            $conditional_email_addresses = explode(',', $conditional_administrator);

            foreach ($conditional_email_addresses as $conditional_email_address) {
                $conditional_email_address = trim($conditional_email_address);

                // If this e-mail address has not already been added, then add it.
                if (in_array($conditional_email_address, $administrator_email_addresses) == false) {
                    $administrator_email_addresses[] = $conditional_email_address;
                }
            }
        }

        // If there is an admin to email, then continue to send email.
        if (
            $administrator_email_addresses
            or $custom_form['administrator_email_bcc_email_address']
        ) {

            // The signed links belong to the sender alone: empty here, filled into
            // the template before the submitted values go in.
            $subject = get_variable_submitted_form_data_for_content($custom_form['page_id'], $form_id, pg_cf_fill_mail_links($custom_form['administrator_email_subject'], array(), 'plain_text'), $prepare_for_html = false);

            // If the format of the e-mail should be plain text,
            // then prepare that.
            if ($custom_form['administrator_email_format'] == 'plain_text') {

                // Check the body for variable data and replace
                // any variables with content from the submitted form;
                // an empty body becomes the list of the form's fields.
                $body = get_variable_submitted_form_data_for_content($custom_form['page_id'], $form_id, pg_cf_fill_mail_links(pg_cf_email_body_or_default($custom_form['page_id'], $custom_form['administrator_email_body']), array(), 'plain_text'), $prepare_for_html = false);

            // Otherwise the format of the e-mail should be HTML, so prepare that.
            } else {

                require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');

                $body = get_page_content($custom_form['administrator_email_page_id'], $system_content = '', $extra_system_content = '', $mode = 'preview', $email = true, array('email_sent' => true, 'form_id' => $form_id));
                $body = pg_cf_fill_mail_link_tokens($body, array(), 'html');

            }

            email(array(
                'to' => $administrator_email_addresses,
                'bcc' => $custom_form['administrator_email_bcc_email_address'],
                'from_name' => ORGANIZATION_NAME,
                'from_email_address' => EMAIL_ADDRESS,
                'reply_to' => $submitter_email_address,
                'subject' => pg_cf_form_mail_subject($subject, $custom_form['form_name']),
                'format' => $custom_form['administrator_email_format'],
                'body' => $body,
                'source' => 'form:' . (int) $form_id,
                'queue' => true
            ));

        }

    }

    // Check if there are auto e-mail campaigns that should be
    // created based on this custom form being submitted. Those of a record
    // with a fee order start at its payment (pg_form_payment_campaigns()).
    if (!pg_form_payment_ready() || ((int) db_value("SELECT order_id FROM forms WHERE id = '" . (int) $form_id . "'") <= 0)) {
        create_auto_email_campaigns(array(
            'action' => 'custom_form_submitted',
            'action_item_id' => $custom_form['page_id'],
            'contact_id' => $named_contact_id,
            'record' => array('forms', (int) $form_id)));
    }

    return true;
}

// Why each of these single-address boxes (field name => what was typed)
// cannot be saved: it holds something validate_email_address() refuses.
// A blank box is allowed. A list is refused too: email() hands the string
// to PHPMailer's addAddress() or addBCC() as one address.
function pg_email_field_errors($values)
{
    $errors = array();

    foreach ($values as $field => $value) {
        if ($value === null) {
            continue;
        }

        $address = is_scalar($value) ? trim((string) $value) : '';

        if (is_scalar($value) && (($address === '') || validate_email_address($address))) {
            continue;
        }

        $errors[$field] = lang(array(
            'string' => 'Not an e-mail address: {var:1}',
            'vars'   => array(h($address)),
        ));
    }

    return $errors;
}
