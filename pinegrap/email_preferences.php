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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_address_changed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_address_link.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_preference_lists.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_answers_unproven.php');

// if user has not yet completed form
if (!$_POST) {
    // A link whose person has another address by now opens the unsubscribe
    // card only. A signed-in visitor gets their own preferences, whatever the
    // link.
    $left_address = (pg_session_signed_in() == true) ? '' : pg_email_link_left($_GET['id'] ?? '', $_GET['sig'] ?? '');

    if ($left_address !== '') {
        pg_email_link_left_page($left_address, $_GET['id'], $_GET['sig']);
    }

    print get_email_preferences_screen();

// else user has completed form, so process form
} else {

    // One-click unsubscribe (RFC 8058). A mail client that found the
    // List-Unsubscribe and List-Unsubscribe-Post headers on a commercial
    // campaign POSTs "List-Unsubscribe=One-Click" to the address in the
    // header, with no session, no page and no form token. The signature in
    // the address is what authorises the request - it can only have come from
    // a message this site sent to that address - so no CSRF token is asked
    // for; the RFC forbids requiring one. The answer is plain text, never a
    // redirect: the client does not follow it and nobody reads it.
    if (($_POST['List-Unsubscribe'] ?? '') === 'One-Click') {

        // Only a string can be an id or a signature; an array (id[]=) is refused
        // as a missing one is.
        $one_click_id = (isset($_GET['id']) && is_string($_GET['id'])) ? $_GET['id'] : '';
        $one_click_sig = (isset($_GET['sig']) && is_string($_GET['sig'])) ? $_GET['sig'] : '';

        $one_click_address = str_rot13((string) base64_decode($one_click_id));

        header('Content-Type: text/plain; charset=utf-8');

        if (
            ($one_click_address === '')
            || !pg_email_preferences_signature_valid($one_click_address, $one_click_sig)
        ) {
            http_response_code(403);
            print 'Invalid signature';
            exit;
        }

        // A mail sent before the person changed the address carries the old
        // one: the button then unsubscribes the address they have now.
        pg_email_unsubscribe($one_click_address);

        log_activity(pg_log_lang(array('string' => '{var:1} unsubscribed with one click.', 'vars' => array($one_click_address))), 'UNKNOWN');

        http_response_code(200);
        print 'Unsubscribed';
        exit;
    }

    validate_token_field();

    // The button of the card an old e-mail's link opens (pg_email_link_left_html()).
    // The signature is what authorises it, as for the one-click unsubscribe,
    // so it does not matter who is signed in by now, or whether a contact has
    // taken the address since the card was drawn.
    if (($_POST['unsubscribe'] ?? '') === '1') {
        $left_id = (isset($_POST['id']) && is_string($_POST['id'])) ? $_POST['id'] : '';
        $left_sig = (isset($_POST['sig']) && is_string($_POST['sig'])) ? $_POST['sig'] : '';
        $left_address = str_rot13((string) base64_decode(trim($left_id)));

        if (!validate_email_address($left_address) || !pg_email_preferences_signature_valid($left_address, trim($left_sig))) {
            output_error(lang('The email preferences link is not valid.'));
        }

        pg_email_unsubscribe($left_address);
        log_activity(pg_log_lang(array('string' => '{var:1} unsubscribed through the link of an old e-mail.', 'vars' => array($left_address))), 'UNKNOWN');
        pg_email_link_left_page($left_address, $left_id, $left_sig, true);
    }
    
    include_once('liveform.class.php');
    $liveform = new liveform('email_preferences');

    $liveform->add_fields_to_session();

    // The address and the opt-in are single values, and so are the id and the
    // signature the form carries; the list check boxes are handled once the
    // lists are known, below.
    pg_liveform_single_values($liveform, array('email_address', 'opt_in', 'opt_in_sms', 'opt_in_sms_shown', 'preferences_drawn', 'id', 'sig'));

    // The id and signature of the link the visitor came from, for the way back
    // and for a visitor who is not signed in. Only a string can be either.
    $posted_id = (isset($_POST['id']) && is_string($_POST['id'])) ? $_POST['id'] : '';
    $posted_sig = (isset($_POST['sig']) && is_string($_POST['sig'])) ? $_POST['sig'] : '';

    // The signed-in account, by the session's id: the session's username is a
    // copy taken at sign-in that goes stale when the account is renamed in
    // another browser, and a later account can take the old name.
    $signed_in_user_id = (pg_session_signed_in() == true) ? pg_session_user_id($_SESSION) : 0;

    // A member who leaves the address alone saves the rest, even when that
    // address would be refused today; only a new one is checked. It is saved
    // as stored: the browser posts the domain in another spelling.
    $address_kept = false;

    if ($signed_in_user_id > 0) {
        $stored_address = (string) db_value("SELECT user_email FROM user WHERE user_id = '" . (int) $signed_in_user_id . "'");
        $address_kept = pg_email_preferences_address_kept($stored_address, $liveform->get_field_value('email_address'), $_POST['preferences_drawn'] ?? null);

        if ($address_kept) {
            $liveform->assign_field_value('email_address', $stored_address);
        }
    }

    $liveform->validate_required_field('email_address', lang('Email is required.'));

    // An address longer than its column would be stored cut, as another
    // address, on the account, its username and the contacts.
    pg_member_text_lengths($liveform, array('email' => 'email_address'));
    
    // The site's e-mail preferences page, if it has one outside the Recycle
    // Bin: a deleted page keeps its type there and answers as not found.
    // A visitor kept off the site's pages (maintenance mode) comes back to
    // the default screen, which get_*_screen() draws for them.
    $email_preferences_page = pg_page_type_screen_kept_to_panel() ? null : pg_page_type_live_row('email preferences', 'page_name');

    // if there is a email preferences page, prepare path with page name
    if ($email_preferences_page && ((string) $email_preferences_page['page_name'] !== '')) {
        $email_preferences_path = PATH . encode_url_path($email_preferences_page['page_name']);
        
    // else there is not a email preferences, so prepare default path
    } else {
        $email_preferences_path = PATH . SOFTWARE_DIRECTORY . '/email_preferences.php';
    }
    
    // A designed page (the email_preferences widget) names itself in
    // return_to; every answer goes back there. The id and signature are
    // added below as for the legacy page, so they are left off its address.
    // pg_controls lists what the widget drew: the opt-in and the lists it
    // did not draw are left as they are. preferences_drawn says the same of
    // every page, a site's own layout too, and which boxes stood ticked.
    pg_widget_load('account');
    $pg_return_to = pg_sw_return_to();
    $pg_controls  = pg_sw_posted_controls();
    $boxes_drawn  = pg_email_preferences_drawn_read($_POST['preferences_drawn'] ?? null);
    $box_drawn    = function ($name) use ($boxes_drawn, $pg_controls) {
        return ($boxes_drawn === null) ? pg_sw_posted_control($pg_controls, $name) : isset($boxes_drawn[$name]);
    };
    if ($pg_return_to !== '') {
        $email_preferences_path = strtok($pg_return_to, '?');
    }

    // if an id was submitted, set id (and its signature) for query string in case we need to forward user back to e-mail preferences screen
    if (!empty($posted_id)) {
        $url_id = '?id=' . urlencode($posted_id) . '&sig=' . urlencode($posted_sig);
    } else {
        $url_id = '';
    }
    
    // if there are validation errors, then send user back to e-mail preferences screen
    if ($liveform->check_form_errors() == true) {
        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . $email_preferences_path . $url_id);
        exit();
    }

    // validate e-mail address
    if (!$address_kept && (validate_email_address($liveform->get_field_value('email_address')) == false)) {
        // The typed address stays in the box, so a typo is corrected rather
        // than the whole address typed again.
        $liveform->mark_error('email_address', lang('Please enter a valid email address.'));
        
        // send user back to e-mail preferences screen
        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . $email_preferences_path . $url_id);
        exit();
    }
    
    $user_id = 0;

    // Whether this save made the contact and the page drew no opt-in box: its
    // opt-in of 0 is then nobody's answer.
    $contact_unasked = false;

    // What the page says about the link mailed to a new address: typed by a
    // visitor not signed in, or by a member on a site that does not say
    // whether an address has an account.
    $address_proof_notice = '';

    // if user is logged in
    if ($signed_in_user_id > 0) {
        // There the address changes from its link alone; the other
        // preferences are saved for the one the account has.
        if (!$address_kept && pg_account_address_waits($stored_address, $liveform->get_field_value('email_address'))) {
            $address_proof_notice = pg_account_address_ask($signed_in_user_id, $stored_address, $liveform->get_field_value('email_address'));
            $liveform->assign_field_value('email_address', $stored_address);
            $address_kept = true;
        }

        // check to see if e-mail address is already in use
        $query =
            "SELECT user_id
            FROM user
            WHERE
                (
                    (" . pg_email_address_sql('user_username', $liveform->get_field_value('email_address')) . ")
                    OR (" . pg_email_address_sql('user_email', $liveform->get_field_value('email_address')) . ")
                )
                AND (user_id != ?)";
        $result = db_q($query, array(
            (string) $signed_in_user_id)) or output_error('Query failed.');
        
        // if e-mail address is already in use by another user
        if (!$address_kept && (mysqli_num_rows($result) > 0)) {
            $liveform->mark_error('email_address', lang('That email address is already in use. Please enter a different email address.'));
            
            // send user back to e-mail preferences screen
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . $email_preferences_path. $url_id);
            exit();
        }
        
        // get user information
        $query =
            "SELECT
                user_id,
                user_username,
                user_contact,
                user_email
            FROM user
            WHERE user_id = ?";
        $result = db_q($query, array((string) $signed_in_user_id)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        
        $user_id = $row['user_id'];
        $current_username = $row['user_username'];
        $contact_id = $row['user_contact'];
        $current_email_address = $row['user_email'];

        // The boxes as the page showed them, before a contact is created.
        $address_proven = pg_email_account_proven($user_id);
        $answers_where = pg_email_answers_where((int) $user_id, (int) $contact_id, $current_email_address, $address_proven);
        $lists_shown = pg_email_lists_shown($answers_where);
        $opt_in_shown = pg_email_opt_in_shown($answers_where);

        // look for contact
        $query = "SELECT id FROM contacts WHERE id = ?";
        $result = db_q($query, array((string) $contact_id)) or output_error('Query failed.');

        // if a contact was not found, create contact (we will update later)
        if (mysqli_num_rows($result) == 0) {
            $query = "INSERT INTO contacts
                     SET
                        email_address = ?,
                        " . pg_contact_opt_in_sql(false, true, 0) . ",
                        user = ?,
                        timestamp = UNIX_TIMESTAMP()";
            $result = db_q($query, array((string) $current_email_address, (string) $user_id)) or output_error('Query failed.');

            // get contact id so we can connect user to contact
            $contact_id = mysqli_insert_id(db::$con);
            $answers_where = pg_email_contacts_where((int) $contact_id, $current_email_address, $address_proven);

            // The form may draw no opt-in box: the contact starts opted out and
            // the others of the address keep theirs. The answer of a drawn box
            // is written below.
            $contact_unasked = !$box_drawn('opt_in');
            pg_audit_site_record('create', 'contacts', (int) $contact_id);

            // A visitor who set their e-mail preferences without having a
            // contact record has one now.
            pg_announce_contact_created($contact_id);
            
            // assign contact to the registration contact group when it exists
            // and is not filled by rules (pg_audience_hand_sql()), announcing the join
            pg_audience_door_join($contact_id, (int) REGISTRATION_CONTACT_GROUP_ID);
        }
        
        // if e-mail address has changed and the current username is the current e-mail address, in any letter case,
        if (($liveform->get_field_value('email_address') != $current_email_address) && pg_email_address_matches($current_email_address, $current_username)) {
            // prepare sql to update user's username
            $sql_update_username = "user_username = ?, ";
            $sql_update_username_values = array((string) $liveform->get_field_value('email_address'));
        } else {
            $sql_update_username = '';
            $sql_update_username_values = array();
        }

        // A pending reset or set password link went to the old address: a new
        // address ends it, so the old mailbox cannot set the password, and
        // the new address is not proven yet. The fragment compares with the
        // stored address, so it comes before user_email in the SET. An address
        // left alone stays as it is, with what hangs on it.
        $sql_address = '';
        $sql_address_values = array();

        if (!$address_kept) {
            $sql_address = pg_user_reset_link_clear_sql((string) $liveform->get_field_value('email_address')) . ' user_email = ?,';
            $sql_address_values = array((string) $liveform->get_field_value('email_address'));
        }

        $user_before = pg_audit_fetch('user', (int) $user_id);

        // update user
        $query = "UPDATE user SET $sql_address $sql_update_username user_contact = ? WHERE user_id = ?";
        $result = db_q($query, array_merge(
            $sql_address_values,
            $sql_update_username_values,
            array((string) $contact_id, (string) $user_id))) or output_error('Query failed.');

        // Staff see on the account that its address changed, and by whom.
        pg_audit_site_record('update', 'user', (int) $user_id, $user_before);

        pg_email_move_bookings((int) $user_id, $current_email_address, $liveform->get_field_value('email_address'));
        pg_account_address_changed((int) $user_id, $current_email_address, $liveform->get_field_value('email_address'), $address_proven);

        // if username was changed
        if ($sql_update_username) {
            // The remember-me token is keyed by user id, not username, so an
            // email or username change needs no cookie update at all.

            // update username in session
            $_SESSION['sessionusername'] = $liveform->get_field_value('email_address');
            
            $liveform->add_notice(lang(array('string' => 'Your username has been updated. Username: {var:1}', 'vars' => array(h($liveform->get_field_value('email_address'))))));
        }
    
    // else user is not logged in
    } else {
        $current_email_address = str_rot13(base64_decode($posted_id));
        
        // Only a link this site signed for the address may change the contact behind it;
        // the id alone is an obfuscated e-mail address anyone could produce.
        if (pg_email_preferences_signature_valid($current_email_address, $posted_sig) == false) {
            output_error(lang('The email preferences link is not valid.'));
        }
        
        // The person the link was sent to has the address no more, or it is
        // another contact's by now. Nothing is saved.
        $contact_id = pg_email_link_contact($current_email_address, $posted_sig);

        if ($contact_id === 0) {
            $liveform->remove_form();
            pg_email_link_left_page($current_email_address, $posted_id, $posted_sig);
        }

        // The signed link proves the address, for this visit.
        $address_proven = true;
        $answers_where = pg_email_answers_where(0, (int) $contact_id, $current_email_address, true);
        $lists_shown = pg_email_lists_shown($answers_where);
        $opt_in_shown = pg_email_opt_in_shown($answers_where);
        
        // A new address takes effect only when its holder presses the
        // button behind a link mailed to it (confirm_email_address.php):
        // whoever holds a preferences link, a forwarded e-mail is enough,
        // must not turn the record to somebody else's address. The address
        // stays and the other preferences are saved below. The page says the
        // same sentence whether or not the new address is a contact's and
        // whether or not the daily limits let a mail go, so it never tells
        // which addresses are known.
        if (pg_eap_needed($current_email_address, $liveform->get_field_value('email_address'))) {
            pg_eap_request($current_email_address, trim((string) $liveform->get_field_value('email_address')), (int) $contact_id);

            $address_proof_notice = lang(array(
                'string' => 'A confirmation link was sent to {var:1}. Until it is confirmed, the e-mails go to {var:2}.',
                'vars' => array(
                    h(trim((string) $liveform->get_field_value('email_address'))),
                    h($current_email_address))));

            $liveform->assign_field_value('email_address', $current_email_address);
        }
    }
    
    // get all subscription contact groups, so that contacts can be opted-in or opted-out to contact groups
    $query =
        "SELECT
            id,
            name,
            email_subscription_type
        FROM contact_groups
        WHERE email_subscription = 1";
    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
    
    $contact_groups = array();
    
    while ($row = mysqli_fetch_assoc($result)) {
        $contact_groups[] = $row;
    }

    // One check box per list, each a single value.
    pg_liveform_single_values($liveform, array_map(function ($contact_group) {
        return 'contact_group_' . $contact_group['id'];
    }, $contact_groups));
    
    $lists_posted = array();

    // loop through contact groups in order to determine which contact groups appeared on form
    foreach ($contact_groups as $key => $contact_group) {
        // An open list is always on the form, a closed one only for a person
        // who is in it.
        $list_id = (int) $contact_group['id'];
        $list_box = 'contact_group_' . $list_id;

        if ((($contact_group['email_subscription_type'] != 'open') && !isset($lists_shown[$list_id])) || !$box_drawn($list_box)) {
            unset($contact_groups[$key]);
            continue;
        }

        $lists_posted[$list_id] = array(
            'shown' => ($boxes_drawn === null) ? !empty($lists_shown[$list_id]) : $boxes_drawn[$list_box],
            'ticked' => (bool) $liveform->get_field_value($list_box));
    }

    // What the boxes answer: a list ticked is a yes to marketing e-mail, the
    // first box cleared a no to every list.
    $answer = pg_email_preferences_answer(
        array(
            'drawn' => $box_drawn('opt_in'),
            'shown' => ($boxes_drawn === null) ? (bool) $opt_in_shown : !empty($boxes_drawn['opt_in']),
            'ticked' => ($liveform->get_field_value('opt_in') === '1')),
        $lists_posted);

    // The account holds a contact that is not known to be its own, and has
    // not confirmed the address: no marketing answer is written.
    $answers_held = ($answers_where === '');

    if ($answers_held) {
        $answer = array('opt_in' => null, 'lists' => array(), 'ticked_now' => array());
        $contact_groups = array();
    }
    
    // get the contacts the page speaks for, so they can be updated; a held
    // contact is among them for a new address only
    $query = "SELECT id, first_name, (" . pg_email_address_sql('email_address', $current_email_address) . ") AS has_address FROM contacts WHERE "
        . ($answers_held ? "id = '" . (int) $contact_id . "'" : $answers_where);
    $result = db_q($query, array()) or output_error('Query failed.');
    
    $contacts = array();
    
    // assume that the main contact for this visitor has another address until we find out otherwise
    // (this happens if a user's contact's e-mail address does not match the user's e-mail address)
    $main_contact_has_address = false;
    
    while ($row = mysqli_fetch_assoc($result)) {
        $contacts[] = $row;
        
        if (($row['id'] == $contact_id) && $row['has_address']) {
            $main_contact_has_address = true;
        }
    }

    // A new address is the member's own, not that of the others who share the
    // old one: they keep it with their opt-in and lists, and the answers of
    // this save are for those who move. Without a new address the answers
    // stay the address's, for all its contacts.
    if (pg_email_given($current_email_address, $liveform->get_field_value('email_address'))) {
        $moving_ids = pg_contacts_going_along($contacts, (int) $contact_id);

        $contacts = array_values(array_filter($contacts, function ($contact) use ($moving_ids) {
            return in_array((int) $contact['id'], $moving_ids, true);
        }));

        // A list ticked through somebody who stays: an open one is joined at
        // the new address, as the page and the consent log say. A closed one
        // is only for those put in it.
        $lists_left = pg_email_lists_left_behind(
            $answer['lists'],
            $lists_shown,
            pg_email_lists_where('contacts.id IN (' . implode(', ', $moving_ids) . ')'));

        foreach ($contact_groups as $key => $contact_group) {
            $list_id = (int) $contact_group['id'];

            if (!in_array($list_id, $lists_left, true)) {
                continue;
            }

            if ($contact_group['email_subscription_type'] == 'open') {
                unset($lists_shown[$list_id]);
            } else {
                unset($contact_groups[$key], $answer['lists'][$list_id]);
            }
        }
    }

    // contacts.user is the account that changed the contact last (the Contacts
    // list and Approve Affiliate show it). It is written only from the signed-in
    // path; a visitor arriving from a campaign link has no user to record.
    if ($user_id > 0) {
        $sql_update_user = "user = '" . (int) $user_id . "',";
    } else {
        $sql_update_user = '';
    }

    // An address the member has not proven, a new one included, changes the
    // member's own contact only: a no is written, a yes waits for the proof.
    $given_address = (string) $liveform->get_field_value('email_address');
    $answers_unproven = ($user_id > 0) && !$answers_held && (!$address_proven || pg_email_given($current_email_address, $given_address));
    $answers_kept = array();

    if ($answers_unproven) {
        $own_on = pg_email_opt_in_shown(pg_email_contacts_where((int) $contact_id, '', false));
        $first_shown = ($boxes_drawn === null) ? (bool) $opt_in_shown : !empty($boxes_drawn['opt_in']);
        $unproven = pg_email_unproven_answer($answer, !$address_proven, $own_on, $first_shown, $lists_shown);
        $answer = $unproven['answer'];
        $answers_kept = $unproven['kept'];
        $opt_in_shown = $own_on;

        $contact_groups = array_filter($contact_groups, function ($contact_group) use ($answer) {
            return isset($answer['lists'][(int) $contact_group['id']]);
        });
    }
    
    // The opt-in column is written only when the boxes answer it; its value
    // goes beside the clause. $sql_update_user holds an integer only.
    $opt_in_saved = $answer['opt_in'];
    $stored_opt_in = (int) db_value("SELECT opt_in FROM contacts WHERE id = '" . (int) $contact_id . "'");

    // The box also stood ticked for another contact of the address.
    if ($opt_in_shown) {
        $stored_opt_in = 1;
    }

    pg_contact_left_behind_batch(true);

    // An address left alone is not written to the contacts that have it. The
    // member's own contact with another address takes the account's, unless
    // that one is no address.
    $contact_address_written = function ($contact) use ($address_kept, $main_contact_has_address, $contact_id, $current_email_address) {
        return !$address_kept
            || (!$main_contact_has_address && ((int) $contact['id'] === (int) $contact_id) && validate_email_address($current_email_address));
    };

    // loop through all contacts in order to update them
    foreach ($contacts as $contact) {
        // update contact
        $audit_before = pg_audit_fetch('contacts', (int) $contact['id']);
        $write_address = $contact_address_written($contact);
        $query =
            "UPDATE contacts
            SET
                " . ($write_address ? 'email_address = ?,' : '') . "
                " . (($opt_in_saved !== null) ? "opt_in = ?" . pg_contact_answered_sql() . "," : '') . "
                $sql_update_user
                timestamp = UNIX_TIMESTAMP()
            WHERE id = ?";
        $result = db_q($query, array_merge(
            $write_address ? array((string) $liveform->get_field_value('email_address')) : array(),
            ($opt_in_saved !== null) ? array($opt_in_saved) : array(),
            array((string) $contact['id']))) or output_error('Query failed.');
        pg_audit_site_record('update', 'contacts', (int) $contact['id'], $audit_before);
        
        // loop through contact groups in order to opt-in or opt-out contact
        foreach ($contact_groups as $contact_group) {
            $list_on = $answer['lists'][(int) $contact_group['id']];

            // Another contact of the address may be on a list the page did not
            // show as joined: it takes only an answer that was changed.
            if (!pg_email_list_answer_for(
                (int) $contact['id'] === (int) $contact_id,
                !empty($lists_shown[(int) $contact_group['id']]),
                $list_on)
            ) {
                continue;
            }

            // if user opted-in to this group
            if ($list_on) {
                // add contact to contact group unless already in it, announcing
                // the join (a group filled by rules keeps only the opt-in choice)
                // A new yes is the person's own act: the browser that allowed
                // marketing cookies is tied to the contact (visitor journey).
                if (pg_audience_door_join((int) $contact['id'], (int) $contact_group['id'])) {
                    pg_lead_tie('newsletter', (int) $contact['id'], (int) $contact_group['id']);
                }
            }
            
            // check to see if there is already an opt-in record
            $query =
                "SELECT contact_id
                FROM opt_in
                WHERE
                    (contact_id = ?)
                    AND (contact_group_id = ?)";
            $result = db_q($query, array((string) $contact['id'], (string) $contact_group['id'])) or output_error('Query failed.');
            
            // if there is not already an opt-in record, then create record
            if (mysqli_num_rows($result) == 0) {
                $query =
                    "INSERT INTO opt_in (
                        contact_id,
                        contact_group_id,
                        opt_in)
                    VALUES (
                        ?,
                        ?,
                        ?)";
                $result = db_q($query, array(
                    (string) $contact['id'],
                    (string) $contact_group['id'],
                    $list_on ? '1' : '0')) or output_error('Query failed.');
                
            // else an opt-in record already exists, so update record
            } else {
                $query =
                    "UPDATE opt_in
                    SET opt_in = ?
                    WHERE
                        (contact_id = ?)
                        AND (contact_group_id = ?)";
                $result = db_q($query, array(
                    $list_on ? '1' : '0',
                    (string) $contact['id'],
                    (string) $contact_group['id'])) or output_error('Query failed.');
            }
        }
    }

    pg_contact_left_behind_batch(false);
    
    if ($user_id > 0) {
        pg_email_move_waiting_mail($current_email_address, $liveform->get_field_value('email_address'));
    }

    // A member who moves to an address that other contacts have: an opt-out
    // on either side holds for the address, unless the member switched the
    // opt-in or a list on just now. A box that only stood ticked was about
    // the old address.
    $address_opted_out = false;

    if (
        ($user_id > 0)
        && pg_email_given($current_email_address, $liveform->get_field_value('email_address'))
        && !(($opt_in_saved === '1') && ($answer['ticked_now'] || pg_email_opt_in_answered($stored_opt_in, $opt_in_saved)))
    ) {
        $address_opted_out = pg_email_keep_opt_out((int) $contact_id, $liveform->get_field_value('email_address'), true, !$contact_unasked && !in_array('marketing', $answers_kept, true));
    }

    // The answers of this post for the consent log, as they were written
    // above: the opt-in, and each list the page drew.
    $consent_answers = array();

    // A box that stood ticked for an address that stays opted out is no yes.
    if (($opt_in_saved !== null) && !($address_opted_out && ($opt_in_saved === '1'))) {
        $consent_answers['email:marketing'] = ($opt_in_saved === '1');
    }

    foreach ($answer['lists'] as $list_id => $list_on) {
        $consent_answers['email:group:' . $list_id] = $list_on;
    }

    // The SMS box: drawn by a widget that lists it, or by the legacy screen's
    // layout, which marks it with opt_in_sms_shown (a custom layout without
    // the box posts neither, so its silence is no refusal). It is recorded
    // only while SMS is on and the contact has a mobile number, as the
    // screen drew it; the consent log is where the answer is kept.
    $sms_drawn = ($pg_controls === null)
        ? ($liveform->get_field_value('opt_in_sms_shown') === '1')
        : pg_sw_posted_control($pg_controls, 'opt_in_sms');
    $sms_number_known = pg_consent_sms_contact_known($contact_id);
    $consent_answers += pg_consent_sms_answers(
        !$answers_held && $sms_drawn && pg_consent_sms_offered($sms_number_known),
        $sms_number_known,
        $liveform->get_field_value('opt_in_sms'));

    // Only the answers that differ from the person's last recorded ones are
    // written, once per person rather than once per contact. The address is
    // the one just saved; the rows recorded under the address before the
    // save are read as well, whichever account or contact they carry. A
    // signed-in visitor answers on the account page, a visitor without a
    // session through the signed link in an e-mail. An account that has not
    // confirmed the address, a new one included, is a source of its own: it
    // lifts no block on the address.
    pg_consent_log_answers(
        array(
            'email' => $liveform->get_field_value('email_address'),
            'user_id' => $user_id,
            'contact_id' => $contact_id,
            'previous_email' => $current_email_address),
        $consent_answers,
        ($signed_in_user_id <= 0) ? 'unsubscribe' : (
            ($address_proven && !pg_email_given($current_email_address, $liveform->get_field_value('email_address'))) ? 'account' : 'account_unproven'));

    if ($answers_unproven && ($opt_in_saved === '0')) {
        pg_email_answer_keep((int) $user_id, (int) $contact_id, $given_address, 'marketing', false);
    }

    foreach ($answers_kept as $purpose) {
        pg_email_answer_keep((int) $user_id, (int) $contact_id, $given_address, $purpose, true);
        $liveform->assign_field_value(str_replace('group:', 'contact_group_', $purpose), '');
    }

    // The page shows what was saved, not what was typed.
    $mail_on = $address_opted_out ? false : (($opt_in_saved === null) ? (bool) $opt_in_shown : ($opt_in_saved === '1'));
    $liveform->assign_field_value('opt_in', $mail_on ? '1' : '');

    foreach ($answer['lists'] as $list_id => $list_on) {
        $liveform->assign_field_value('contact_group_' . $list_id, ($mail_on && $list_on) ? '1' : '');
    }

    $lists_turned_on = array();

    foreach ($contact_groups as $contact_group) {
        if (in_array((int) $contact_group['id'], $answer['ticked_now'], true)) {
            $lists_turned_on[] = pg_tr_data_text((string) $contact_group['name']);
        }
    }

    // A list ticked while marketing e-mail was off switched both on.
    if ($lists_turned_on && !$opt_in_shown) {
        $liveform->add_notice(lang(array(
            'string' => 'Your e-mail preferences are saved; campaign e-mails and these mailing lists are now on: {var:1}.',
            'vars' => array(h(implode(', ', $lists_turned_on))))));
    } elseif (!$answers_held) {
        $liveform->add_notice(lang('Your email preferences have been updated.'));
    }

    if ($answers_kept) {
        $liveform->add_notice(lang('What you switched on starts once you confirm your e-mail address.'));
    }

    if ($address_proof_notice !== '') {
        $liveform->add_notice($address_proof_notice);
    }
    
    // send user back to e-mail preferences screen
    header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . $email_preferences_path . $url_id);

}