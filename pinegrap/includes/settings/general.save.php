<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - what the General screen writes: who runs the site, where it is, what the software is and the time it keeps.
 *
 * Runs in the scope of includes/settings/screen.php, after the token check and
 * after post_value() is defined. Only the columns edited by the cards on this
 * screen are written, so a screen that was not submitted cannot have its
 * settings overwritten -- which is what the single screen used to do.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

// The fields a Workspace proposal may change too: their values pass the
// same rule here (pg_settings_field_value()).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/settings_fields.php');


    
    // The host and its port alone: the scheme is kept in url_scheme, and a
    // pasted URL's path must not end up in the column.
    $hostname = pg_general_hostname_posted(post_value('hostname'));
    $hostname_refusal = pg_general_hostname_refusal($hostname, (string) HOSTNAME_SETTING);

    if ($hostname_refusal !== '') {
        $liveform->mark_error('hostname', $hostname_refusal);
    }

    // The Support E-mail Address is the From of system mail: a broken one
    // refuses the whole save before anything is written. Blank is allowed.
    foreach (pg_email_field_errors(array('email_address' => post_value('email_address'))) as $email_field => $email_error) {
        $liveform->mark_error($email_field, $email_error);
    }

    // The Software Language is written whenever config.software_language
    // exists and the posted code is offered (pg_software_languages()) and
    // listed by the column's own ENUM: before the upgrade widens the column,
    // the non-strict session would store a code it cannot hold as ''.
    $posted_software_language = (string) ($_POST['software_language'] ?? '');
    $software_language_column = db_item("SHOW COLUMNS FROM config WHERE Field = 'software_language'");
    $software_language_decision = pg_software_language_save_decision(
        is_array($software_language_column),
        $posted_software_language,
        array_keys(pg_software_languages()),
        is_array($software_language_column) ? pg_software_language_enum_codes($software_language_column['Type']) : array()
    );

    if ($software_language_decision === 'not_offered') {
        $liveform->mark_error('software_language', lang('Choose a software language from the list.'));
    } elseif ($software_language_decision === 'upgrade') {
        $liveform->mark_error('software_language', lang('This language needs the database upgrade. Run the software update first, then choose it again.'));
    }

    if ($liveform->check_form_errors()) {
        return;
    }
    
    // Secure Mode - the url_scheme column - is saved by the Firewall screen,
    // next to HSTS and the trusted proxies it depends on. It must not be
    // written here: a save of this screen carries no secure_mode field, and
    // deriving the scheme from its absence would switch Secure Mode off on
    // every save of the General screen.





    $sql_software_language = ($software_language_decision === 'write')
        ? "software_language = '" . escape($posted_software_language) . "',"
        : '';

    // The licence key in its one form (dashes and blanks out, upper case);
    // nothing is refused here, the licence check judges the key.
    $subscription_key = pg_license_key_normalize((string) post_value('subscription_key'));

    // A real key change, or a new Hostname the licence binds to, forgets
    // the licence state, so the next page asks again.
    if (($subscription_key !== pg_license_key_normalize((string) SUBSCRIPTION_KEY))
        || (strtolower($hostname) !== strtolower((string) HOSTNAME_SETTING))) {
        unset($_SESSION['software']['settings']['license']);
    }

    // The seller's tax number, kept the way the store's country writes it:
    // digits in Turkey (VKN/TCKN), as typed elsewhere - an EU VAT id carries
    // its country prefix and letters. Never longer than the column holds
    // (32 from 2026.4.4/4.70, 11 before it), so the save never fails on it.
    $erp_seller_vkn_width = (int) db_value("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'config' AND COLUMN_NAME = 'erp_seller_vkn' LIMIT 1");
    $erp_seller_vkn_width = ($erp_seller_vkn_width > 0) ? $erp_seller_vkn_width : 11;
    $erp_seller_vkn_value = trim((string) post_value('erp_seller_vkn'));
    $erp_seller_vkn_value = (pg_erp_store_country() === 'TR')
        ? substr(preg_replace('/\D/', '', $erp_seller_vkn_value), 0, 11)
        : mb_substr($erp_seller_vkn_value, 0, $erp_seller_vkn_width);

    // The Organization card's logo, where the SEO save wrote it before: only
    // once the structured data columns exist. It is shown to everyone, so no
    // attachment or ERP document (pg_public_image_choice_ok()).
    $organization_logo_ready = waf_table_has_column('config', 'og_default_image');
    $organization_logo_input = $organization_logo_ready ? trim((string) post_value('organization_logo')) : '';

    if ($organization_logo_ready
        && !pg_public_image_choice_ok($organization_logo_input, (string) db_value("SELECT organization_logo FROM config"), pg_public_image_file_types())
    ) {
        $liveform->mark_error('organization_logo', lang('Choose a picture from the File Manager that everyone may see.'));
        return;
    }

    $sql_organization_logo = $organization_logo_ready
        ? "organization_logo = '" . escape($organization_logo_input) . "',"
        : '';

    // The details as they were, for what follows them after the save.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/company_renamed.php');
    $company_before = pg_company_identity();
    $mail_senders_before = pg_mail_queue_senders();

    // Only what the cards on this screen edit.
    db("UPDATE config
        SET
            organization_name = '" . escape(pg_settings_field_value('organization_name', post_value('organization_name'))) . "',
            organization_address_1 = '" . escape(pg_settings_field_value('organization_address_1', post_value('organization_address_1'))) . "',
            organization_address_2 = '" . escape(pg_settings_field_value('organization_address_2', post_value('organization_address_2'))) . "',
            organization_city = '" . escape(pg_settings_field_value('organization_city', post_value('organization_city'))) . "',
            organization_state = '" . escape(pg_settings_field_value('organization_state', post_value('organization_state'))) . "',
            organization_zip_code = '" . escape(pg_settings_field_value('organization_zip_code', post_value('organization_zip_code'))) . "',
            organization_country = '" . escape(pg_settings_field_value('organization_country', post_value('organization_country'))) . "',
            " . $sql_organization_logo . "
            erp_seller_vkn = '" . escape($erp_seller_vkn_value) . "',
            erp_seller_tax_office = '" . escape(trim(post_value('erp_seller_tax_office'))) . "',
            hostname = '" . escape($hostname) . "',
            email_address = '" . escape(trim((string) post_value('email_address'))) . "',
            proxy_address = '" . escape(post_value('proxy_address')) . "',
            debug = '" . escape(post_value('debug')) . "',
            subscription_key = '" . escape($subscription_key) . "',
            $sql_software_language 
            timezone = '" . escape(post_value('timezone')) . "',
            date_format = '" . escape(pg_settings_field_value('date_format', post_value('date_format'))) . "',
            time_format = '" . escape(pg_settings_field_value('time_format', post_value('time_format'))) . "',
            last_modified_user_id = '" . USER_ID . "',
            last_modified_timestamp = UNIX_TIMESTAMP()");

    // A form drawn before the box existed posts none, and the number stays.
    if (isset($_POST['organization_phone'])) {
        pg_config_text_save('organization_phone', pg_settings_field_value('organization_phone', post_value('organization_phone')));
    }

    // A new name, address or e-mail address: what the software stored with
    // the old ones takes the new, and the save says where they still stand.
    $company_said = pg_company_renamed($company_before);

    foreach ($company_said['notices'] as $company_line) {
        $liveform->add_notice(h($company_line));
    }

    foreach ($company_said['warnings'] as $company_line) {
        $liveform->add_warning(h($company_line));
    }

    // The system e-mail still waiting to be sent leaves from the new address.
    $mail_senders_moved = pg_mail_queue_senders_follow($mail_senders_before);

    if ($mail_senders_moved > 0) {
        $liveform->add_notice(h(lang(array('string' => '{var:1} e-mail(s) in the mail queue will leave from the new address.', 'vars' => array(pg_format_number($mail_senders_moved, 0))))));
    }

    // A new Hostname: the campaigns waiting to be sent take the new address
    // into their stored links, and the save says what still holds the old one.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_address_move.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_copy.php');

    if (pg_address_move_moved(HOSTNAME_SETTING, $hostname)) {
        $moved_campaigns = pg_address_move_campaigns(HOSTNAME_SETTING, PATH, URL_SCHEME . $hostname, PATH);

        if ($moved_campaigns > 0) {
            $liveform->add_notice(h(lang(array('string' => 'The links of {var:1} e-mail campaign(s) waiting to be sent were changed to the new address.', 'vars' => array(pg_format_number($moved_campaigns, 0))))));
        }

        $moved_queued = pg_address_move_queued(HOSTNAME_SETTING, PATH, URL_SCHEME . $hostname, PATH);

        if ($moved_queued > 0) {
            $liveform->add_notice(h(lang(array('string' => 'The links of {var:1} e-mail(s) and text message(s) waiting in the queues were changed to the new address.', 'vars' => array(pg_format_number($moved_queued, 0))))));
        }

        pg_address_move_feeds_due();

        $moved_notes = pg_address_move_notes(HOSTNAME_SETTING, PATH, URL_SCHEME . $hostname, PATH);

        if ($moved_notes > 0) {
            $liveform->add_notice(h(lang(array('string' => 'The pictures and files in {var:1} Workspace note(s) are read from the new address.', 'vars' => array(pg_format_number($moved_notes, 0))))));
        }

        // The store, the backup copies and people's calendars stay the old address's until an
        // administrator says the site itself moved.
        $outside_owner = pg_outside_moved(HOSTNAME_SETTING, PATH, $hostname, PATH);

        if ($outside_owner !== '') {
            $liveform->add_warning(h(pg_outside_line($outside_owner)));
        }

        $unknown_line = pg_address_move_unknown_line($hostname, MAIN_HOST_REDIRECT);

        if ($unknown_line !== '') {
            $liveform->add_warning(h($unknown_line));
        }

        $answers_line = pg_address_move_answers_line(HOSTNAME_SETTING, $hostname, MAIN_HOST_REDIRECT);

        if ($answers_line !== '') {
            $liveform->add_warning(h($answers_line));
        }

        // Back at the address the site was moved from, what was made there works again.
        $moved_home_since = pg_address_move_home_since(pg_config_text('site_address_before'), $hostname);

        foreach (pg_address_move_lines(HOSTNAME_SETTING, pg_address_move_left(HOSTNAME_SETTING, $hostname, $moved_home_since)) as $moved_line) {
            $liveform->add_warning(h($moved_line));
        }

        pg_address_move_keep(HOSTNAME_SETTING);
    } elseif ((post_value('outside_site_take') === '1') && (pg_outside_other_site() !== '')) {
        pg_outside_take();
        pg_site_copy_seen();
        log_activity(lang('confirmed that the site moved to this address: its file storage, remote backup copies and calendars are written again'), $_SESSION['sessionusername']);
        $liveform->add_notice(h(lang('The file storage, the remote backup copies and the calendars are written from this address again.')));
    }

    // Who and what goes on using the old Support E-mail Address: its lines
    // carry links and are HTML already.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/company_address_left.php');

    foreach (pg_company_address_said($company_before['email_address'], post_value('email_address'), $user) as $address_line) {
        $liveform->add_warning($address_line);
    }

    if (post_value('site_copy_seen') === '1') {
        pg_site_copy_seen();
    }

    if (post_value('secure_mode_off_seen') === '1') {
        pg_config_text_save('secure_mode_off_by_restore', '');
    }

    // Pinegrap AI sends this key to its gateway (includes/workspace/ai.php).
    // What the gateway said about the old key is forgotten with it: a key it
    // turned down is otherwise never asked about again.
    if (($subscription_key !== pg_license_key_normalize((string) SUBSCRIPTION_KEY))
        && function_exists('waf_table_has_column') && waf_table_has_column('config', 'ws_ai_license_state')) {
        db("UPDATE config SET ws_ai_license_state = '', ws_ai_license_checked = 0, ws_ai_license_expires = 0, ws_ai_error = '', ws_ai_hold_until = 0");

        // The old licence's Pinegrap AI count of the day goes with it.
        if (function_exists('pg_ai_quota_forget')) {
            pg_ai_quota_forget();
        }
    }
