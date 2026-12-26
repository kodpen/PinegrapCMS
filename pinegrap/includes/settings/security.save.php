<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - what the Accounts and sign-in screen writes: who gets an account, how they sign in, the blocked e-mail addresses and the encryption key.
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

    // The rows of pg_security_admin_fields() are an administrator's. What
    // anybody else posts for them is left out before anything is checked, so
    // it refuses nothing either, their stored values stay, and the other rows
    // are saved. The screen posts none of these fields for such a person: a
    // post that holds one was made by hand, and the site log says so once.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/security_settings_fold.php');

    $security_admin = pg_security_admin_may($user);

    if (!$security_admin && ($security_left_out = pg_security_admin_rows_posted($_POST))) {
        foreach (pg_security_admin_fields() as $security_fields) {
            foreach ($security_fields as $security_field) {
                unset($_POST[$security_field]);
            }
        }

        log_activity(lang(array(
            'string' => 'Accounts and sign-in: values posted for rows only an administrator can change were left out ({var:1})',
            'vars'   => array(implode(', ', array_map(function ($row) {
                return pg_security_fold_face($row)['name'];
            }, $security_left_out))))));
    }

    // The Audit Trail card: checked before anything is written, and written
    // on its own, only once the 2026.11.0 step has added the column and the
    // card's field was posted.
    $audit_retention_post = (post_value('audit_log_retention_years') !== NULL)
        && pg_schema_has('config', 'audit_log_retention_years');
    $audit_retention_input = $audit_retention_post ? pg_audit_retention_years_from_input(post_value('audit_log_retention_years')) : null;

    if ($audit_retention_post && ($audit_retention_input === null)) {
        $audit_retention_limits = pg_privacy_retention_limits();

        $liveform->mark_error('audit_log_retention_years', lang(array('string' => 'Keep audit trail lines for 0 years (no limit), or for {var:1} to {var:2} years.', 'vars' => array($audit_retention_limits['audit_min'], $audit_retention_limits['audit_max']))));

        return;
    }

    // The Spam Protection card's CAPTCHA provider: checked, and its keys
    // asked about, before anything is written, like Apple's application.
    $captcha_settings_post = function_exists('pg_captcha_settings_check') ? pg_captcha_settings_check($_POST, $liveform) : null;

    // The registration and membership notices go to one address each.
    foreach (pg_email_field_errors(array(
        'registration_email_address' => post_value('registration_email_address'),
        'membership_email_address' => post_value('membership_email_address'),
    )) as $email_field => $email_error) {
        $liveform->mark_error($email_field, $email_error);
    }

    // The sign-in throttle's numbers are refused when blank or out of range
    // instead of being clamped: an emptied "Failed Attempts" box read as 0
    // was clamped to 1, which locks an account after one wrong password.
    if (function_exists('waf_table_has_column') && waf_table_has_column('config', 'login_throttle')) {
        foreach (array(
            'login_throttle_attempts' => array(lang('Failed Attempts'), 1, 1000),
            'login_throttle_minutes'  => array(lang('Counted Over'), 1, 1440),
            'login_throttle_lockout'  => array(lang('Locked Out For'), 1, 43200),
        ) as $throttle_field => $throttle_rule) {
            if (array_key_exists($throttle_field, $_POST) && (pg_whole_number_in_range(post_value($throttle_field), $throttle_rule[1], $throttle_rule[2]) === null)) {
                $liveform->mark_error($throttle_field, lang(array('string' => '{var:1} must be a whole number from {var:2} to {var:3}.', 'vars' => $throttle_rule)));
            }
        }
    }

    // The boxes where 0 switches a check off are refused the same way: a
    // blank box, or one holding letters (a password manager's saved user
    // name), was read as 0 and quietly turned the limit off.
    $zero_off_boxes = array();

    if (function_exists('waf_table_has_column') && waf_table_has_column('config', 'login_throttle_captcha_after')) {
        $zero_off_boxes += array(
            'login_throttle_captcha_after' => array(lang('Ask a Question After'), 0, 100),
        );
    }
    if (function_exists('pg_schema_has') && pg_schema_has('config', 'form_limit_ip_hour')) {
        $zero_off_boxes += array(
            'form_limit_ip_hour'       => array(lang('Per visitor address'), 0, 10000),
            'form_limit_recipient_day' => array(lang('Per e-mail address'), 0, 10000),
            'form_limit_domain_hour'   => array(lang('Per e-mail domain'), 0, 10000),
        );
    }
    // The device limit is refused the same way: an emptied box was floored
    // to 1, so with the limit on every member kept a single device.
    if (function_exists('pg_schema_has') && pg_schema_has('config', 'remember_me_device_limit')) {
        $zero_off_boxes += array(
            'remember_me_device_limit' => array(lang('Max devices per account'), 1, 1000),
        );
    }
    foreach ($zero_off_boxes as $zero_off_field => $zero_off_rule) {
        if (array_key_exists($zero_off_field, $_POST) && (pg_whole_number_in_range(post_value($zero_off_field), $zero_off_rule[1], $zero_off_rule[2]) === null)) {
            $liveform->mark_error($zero_off_field, lang(array('string' => '{var:1} must be a whole number from {var:2} to {var:3}.', 'vars' => $zero_off_rule)));
        }
    }

    // The membership expiration warning is sent from a page, some days
    // before the end: switched on, it needs both, or the job sends nothing
    // (no page) or warns members whose membership has already ended (a
    // negative number of days).
    if (post_value('membership_expiration_warning_email') == 1) {
        if ((int) post_value('membership_expiration_warning_email_page_id') <= 0) {
            $liveform->mark_error('membership_expiration_warning_email_page_id', lang('Choose the page the expiration warning e-mail is sent from.'));
        }

        if (pg_whole_number_in_range(post_value('membership_expiration_warning_email_days_before_expiration'), 1, 999) === null) {
            $liveform->mark_error('membership_expiration_warning_email_days_before_expiration', lang('Send the expiration warning 1 to 999 days before the membership ends.'));
        }
    }

    // A key reset loses what the re-seal registry cannot carry over (the
    // card's second list) and stops the links already sent: it waits for the
    // box under them.
    if ((post_value('ecommerce_reset_encryption_key') == 1)
        && (post_value('ecommerce_reset_encryption_key_confirm') != 1)) {
        $reset_split = pg_encryption_key_reset_split(
            pg_encryption_key_reset_counts(pg_encryption_key_reset_source()),
            pg_encryption_key_reset_carried_areas(pg_reseal_registry())
        );

        if (pg_encryption_key_link_counts(time())) {
            $liveform->mark_error('ecommerce_reset_encryption_key_confirm', lang('Tick the box saying you understand what will stop working, or turn Reset Encryption Key off.'));
        } elseif ($reset_split['lost']) {
            $liveform->mark_error('ecommerce_reset_encryption_key_confirm', lang('Tick the box saying the listed items will have to be set up again, or turn Reset Encryption Key off.'));
        }
    }

    if ($liveform->check_form_errors()) {
        return;
    }

    // ── Firewall settings ────────────────────────────────────────────────
    // Built as a fragment rather than inlined, so an install that has not run
    // the 2026.2.4 upgrade simply saves nothing here instead of failing the
    // whole settings save with an unknown-column error.
    // Sign-in throttle settings. Built as a fragment for the same reason as
    // the firewall block below: an install that has not run the 2026.4.4
    // upgrade saves nothing here instead of failing the whole settings save
    // with an unknown-column error.
    $sql_login_throttle = '';

    if ($security_admin && function_exists('waf_table_has_column')
        && waf_table_has_column('config', 'login_throttle')
    ) {
        // Clamped to the same bounds pg_login_throttle_limits() enforces at
        // read time, so a value typed here cannot mean one thing in the box
        // and another in the counter.
        $login_post_attempts = max(1, min(1000,  pg_parse_whole_number(post_value('login_throttle_attempts'), 1000)));
        $login_post_minutes  = max(1, min(1440,  pg_parse_whole_number(post_value('login_throttle_minutes'), 1440)));
        $login_post_lockout  = max(1, min(43200, pg_parse_whole_number(post_value('login_throttle_lockout'), 43200)));

        $sql_login_throttle =
            "login_throttle = '" . escape(post_value('login_throttle') ? 1 : 0) . "',
             login_throttle_attempts = " . $login_post_attempts . ",
             login_throttle_minutes = " . $login_post_minutes . ",
             login_throttle_lockout = " . $login_post_lockout . ",";

        // The sign-in question arrives with 4.40; own guard, same reason.
        if (waf_table_has_column('config', 'login_throttle_captcha_after')) {
            $sql_login_throttle .=
                "login_throttle_captcha_after = " . max(0, min(100, pg_parse_whole_number(post_value('login_throttle_captcha_after'), 100))) . ",";
        }
    }
    // Form submission limits (2026.11.0): the same fragment pattern, clamped
    // to the bounds pg_cf_throttle_limits() applies when it reads them.
    $sql_form_limits = '';

    if (function_exists('pg_schema_has') && pg_schema_has('config', 'form_limit_ip_hour')) {
        $sql_form_limits =
            "form_limit_ip_hour = " . max(0, min(10000, pg_parse_whole_number(post_value('form_limit_ip_hour'), 10000))) . ",
             form_limit_recipient_day = " . max(0, min(10000, pg_parse_whole_number(post_value('form_limit_recipient_day'), 10000))) . ",
             form_limit_domain_hour = " . max(0, min(10000, pg_parse_whole_number(post_value('form_limit_domain_hour'), 10000))) . ",
             form_spam_blacklist = " . (post_value('form_spam_blacklist') ? 1 : 0) . ",";
    }

    // The two switches of Deleting many at once: null leaves the stored value
    // alone.
    $deletion_mass = pg_security_deletion_posted($user, $_POST, 'mass_deletion_card', 'mass_deletion');
    $deletion_bulk = pg_security_deletion_posted($user, $_POST, 'ws_bulk_card', 'ws_bulk_delete');
    $sql_mass_deletion = ($deletion_mass === null) ? '' : "mass_deletion = '" . ($deletion_mass ? 1 : 0) . "',";

    // The columns of an administrator's rows; a switch that is off is not
    // posted, so for anybody else they are not in the write at all.
    $sql_admin_rows = !$security_admin ? '' :
        "strong_password = '" . escape(post_value('strong_password')) . "',
            password_hint = '" . escape(post_value('password_hint')) . "',
            remember_me = '" . escape(post_value('remember_me')) . "',
            forgot_password_link = '" . escape(post_value('forgot_password_link')) . "',
            oauth_google_enabled = '" . escape(post_value('oauth_google_enabled')) . "',
            " . $sql_mass_deletion . $sql_login_throttle;

    // Only what the cards on this screen edit.
    db("UPDATE config
        SET
            captcha = '" . escape(post_value('captcha')) . "',
            " . $sql_admin_rows . "
            " . $sql_form_limits . "
            registration_contact_group_id = '" . escape(post_value('registration_contact_group_id')) . "',
            registration_email_address = '" . escape(post_value('registration_email_address')) . "',
            member_id_label = '" . escape(post_value('member_id_label')) . "',
            membership_contact_group_id = '" . escape(post_value('membership_contact_group_id')) . "',
            membership_email_address = '" . escape(post_value('membership_email_address')) . "',
            membership_expiration_warning_email = '" . escape(post_value('membership_expiration_warning_email')) . "',
            membership_expiration_warning_email_subject = '" . escape(post_value('membership_expiration_warning_email_subject')) . "',
            membership_expiration_warning_email_page_id = '" . escape(post_value('membership_expiration_warning_email_page_id')) . "',
            membership_expiration_warning_email_days_before_expiration = '" . escape(post_value('membership_expiration_warning_email_days_before_expiration')) . "',
            last_modified_user_id = '" . USER_ID . "',
            last_modified_timestamp = UNIX_TIMESTAMP()");

    // Written only when it differs, as each write leaves its Site Log line.
    if (($deletion_bulk !== null) && pg_security_deletion_assistants_ready() && ($deletion_bulk !== ws_bulk_delete_allowed())) {
        ws_bulk_settings_save($deletion_bulk);
    }

    if (function_exists('pg_captcha_settings_save')) {
        pg_captcha_settings_save($captcha_settings_post, USER_ID, $liveform);
    }

    // Written only while the switch is offered: an unticked box and a missing
    // one post the same nothing.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_existence.php');

    if (pg_account_existence_offered()) {
        pg_account_existence_save(post_value('account_existence_hidden') == 1);
    }

    if ($security_admin && $audit_retention_post) {
        db("UPDATE config SET audit_log_retention_years = '" . (int) $audit_retention_input . "'");
    }

    // Email block list (the Spam Protection card). Its column arrives with migration 4.15, so a database
    // that has not been upgraded yet must not break the rest of this save.
    // Normalised on the way in: trimmed, lower-cased, de-duplicated - the list
    // is matched case-insensitively, and a tidy list is one an operator can
    // still read a year from now.
    if (pg_schema_has('config', 'banned_email_addresses')) {
        $bea_entries = array();

        foreach (preg_split('/[\r\n,;]+/', (string) post_value('banned_email_addresses')) as $bea_entry) {
            $bea_entry = pg_email_fold(trim($bea_entry));

            if (($bea_entry !== '') && !in_array($bea_entry, $bea_entries, true)) {
                $bea_entries[] = $bea_entry;
            }
        }

        db("UPDATE config SET banned_email_addresses = '" . escape(implode(',', $bea_entries)) . "'");

        // Blocking an address has to reach the session that is already open,
        // or the person being blocked simply carries on until their token
        // expires - which is the whole complaint the list exists to answer.
        // Only accounts that actually hold a live token are examined, and only
        // members: a revoked token ends the session on that browser's very
        // next request (initialize_user treats a missing token as fatal). A
        // token of any kind counts: this read finds who has to be ended.
        //
        // The freshly saved list is read here rather than the constant, which
        // still holds the value this request started with.
        $bea_live = mysqli_query(db::$con,
            "SELECT DISTINCT user.user_id, user.user_email
            FROM auth_tokens
            INNER JOIN user ON auth_tokens.user_id = user.user_id
            WHERE user.user_role = 3");

        if ($bea_live) {
            $bea_list = implode(',', $bea_entries);

            while ($bea_row = mysqli_fetch_assoc($bea_live)) {
                $bea_email = pg_email_fold(trim((string) $bea_row['user_email']));

                if (($bea_email === '') || ($bea_list === '')) {
                    continue;
                }

                $bea_at = strrpos($bea_email, '@');
                $bea_domain = ($bea_at === false) ? '' : substr($bea_email, $bea_at);

                foreach ($bea_entries as $bea_entry) {
                    $bea_entry = ltrim($bea_entry, '*');

                    if (strpos($bea_entry, '@') === false) {
                        $bea_entry = '@' . $bea_entry;
                    }

                    $bea_hit = (strpos($bea_entry, '@') === 0)
                        ? (($bea_domain !== '') && ($bea_domain === $bea_entry))
                        : ($bea_entry === $bea_email);

                    if ($bea_hit) {
                        pg_auth_token_revoke_user((int) $bea_row['user_id']);

                        log_activity(lang(array(
                            'string' => 'sessions ended because the email address was blocked ({var:1})',
                            'vars'   => array($bea_row['user_email']))), $_SESSION['sessionusername'] ?? '');

                        break;
                    }
                }
            }
        }
    }


    // Device limit lives in a column a not-yet-upgraded database may not have
    // yet (migration 4.14). Save it on its own, only when the column exists, so
    // the rest of Settings still saves either way.
    if ($security_admin && function_exists('pg_schema_has') && pg_schema_has('config', 'remember_me_device_limit')) {
        db("UPDATE config SET remember_me_device_limit_enabled = '" . ((post_value('remember_me_device_limit_enabled') == '1') ? 1 : 0) . "', remember_me_device_limit = '" . max(1, pg_parse_whole_number(post_value('remember_me_device_limit'), 1000)) . "'");

        // Strict mode arrives with migration 4.16, one release later than the
        // limit itself, so it gets its own column check.
        if (pg_schema_has('config', 'remember_me_device_limit_strict')) {
            db("UPDATE config SET remember_me_device_limit_strict = '" . ((post_value('remember_me_device_limit_strict') == '1') ? 1 : 0) . "'");
        }
    }

    // Two-step verification (8.40): own query, only when the column exists
    // and the field was posted. A disabled select is not posted; reading the
    // missing value as 0 would oblige administrators to have a second factor.
    if ($security_admin && function_exists('waf_table_has_column')
        && waf_table_has_column('config', 'mfa_required_role')
        && (post_value('mfa_required_role') !== NULL)
    ) {
        $mfa_post_role = (int) post_value('mfa_required_role');

        if (!in_array($mfa_post_role, array(0, 1, 2, 3, 99), true)) {
            $mfa_post_role = 99;
        }

        $mfa_previous_role = (int) db_value("SELECT mfa_required_role FROM config");

        // 99 is "no role"; as a bound below it covers nobody.
        $mfa_previous_bound = ($mfa_previous_role >= 99) ? -1 : $mfa_previous_role;

        db("UPDATE config SET mfa_required_role = " . $mfa_post_role);

        // Accounts the rule now covers but did not before, and that have no
        // second factor (authenticator key or passkey), lose their remembered
        // devices: a remembered sign-in would otherwise keep opening a
        // session on a password typed before the rule applied. The operator
        // saving the rule keeps their own session (the session is bound to
        // its token) and is asked at their next sign-in; a pinned device is left to the sign-in gate, which
        // sends it to setup on its next use.
        if (($mfa_post_role < 99) && ($mfa_post_role > $mfa_previous_role)
            && function_exists('pg_mfa_table_exists') && pg_mfa_table_exists()
            && function_exists('pg_auth_tokens_table_exists') && pg_auth_tokens_table_exists()) {

            $mfa_uncovered_ids = db_values(
                "SELECT user.user_id
                FROM user
                LEFT JOIN user_mfa ON user_mfa.user_id = user.user_id
                WHERE user.user_role <= " . $mfa_post_role . "
                    AND user.user_role > " . $mfa_previous_bound . "
                    AND user.user_id <> '" . (int) USER_ID . "'
                    AND (user_mfa.user_id IS NULL OR user_mfa.enabled_at = 0 OR user_mfa.totp_secret = '')"
                    // A passkey satisfies the rule where the site can ask for one.
                    . ((function_exists('pg_passkeys_available') && pg_passkeys_available())
                        ? " AND NOT EXISTS (SELECT 1 FROM user_passkeys WHERE user_passkeys.user_id = user.user_id)"
                        : ""));

            // Through pg_auth_token_revoke(), so each dropped browser's
            // device notifications end with its sign-in.
            foreach ($mfa_uncovered_ids as $mfa_uncovered_id) {
                pg_auth_token_revoke_selectors(db_values("SELECT selector FROM auth_tokens WHERE user_id = '" . (int) $mfa_uncovered_id . "'"
                    . pg_auth_token_unpinned_sql()));
            }
        }
    }

    // Sign-in with a passkey alone (11.0.41). A switch that is off is not
    // posted, so the column is written whenever it exists.
    if ($security_admin && function_exists('pg_schema_has') && pg_schema_has('config', 'passkey_signin')) {
        db("UPDATE config SET passkey_signin = " . ((post_value('passkey_signin') == '1') ? 1 : 0));
    }

    // Sign in with Microsoft and Apple (10.74): the switches; their
    // applications are saved on their pages of Connections. They wait for
    // the upgrade, like the columns above.
    if ($security_admin && function_exists('pg_signin_schema_ready') && pg_signin_schema_ready() && pg_schema_has('config', 'signin_providers')) {

        $signin_list = array();

        foreach (array('microsoft', 'apple') as $signin_key) {
            if (post_value('signin_' . $signin_key) == '1') {
                $signin_list[] = $signin_key;
            }
        }

        // A provider this screen has no card for keeps its switch.
        foreach (pg_connect_scope_list(str_replace(',', ' ', (string) db_value("SELECT signin_providers FROM config"))) as $signin_key) {
            if (!in_array($signin_key, array('microsoft', 'apple'), true)) {
                $signin_list[] = $signin_key;
            }
        }

        db("UPDATE config SET signin_providers = '" . escape(implode(',', $signin_list)) . "'");
    }

    // The Encryption Key card: a new key in config.php, then the values the
    // re-seal registry lists sealed again with it. Last, after every write
    // above: those that seal a value (the CAPTCHA keys)
    // seal it with the ENCRYPTION_KEY constant, which holds the old key in
    // this request, and the re-seal then carries them to the new one with
    // the rest.
    if ($security_admin && (post_value('ecommerce_reset_encryption_key') == 1)) {
    
        // if OpenSSL is disabled, then output error
        if (extension_loaded('openssl') == FALSE) {
            output_error(lang('The encryption key could not be reset, because the OpenSSL PHP extension is not enabled') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }
        
        // One reset at a time: a second one running beside it (a save sent
        // twice) would write a third key over the first run's while that run
        // seals values with it. The lock ends with the request.
        if ((int) db_value("SELECT GET_LOCK('" . e(pg_encryption_key_reset_lock(DB_DATABASE)) . "', 0)") !== 1) {
            output_error(lang('The encryption key could not be reset, because another reset is running. Reload the page when it has ended.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        // get contents of config.php file in order to reset encryption key
        $config_content = @file_get_contents(CONFIG_FILE_PATH);

        // A file that could not be read must not be rewritten from nothing.
        if (!is_string($config_content) || (trim($config_content) === '')) {
            output_error(lang('Config file could not be opened.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        $old_encryption_key = (defined('ENCRYPTION_KEY') == TRUE) ? ENCRYPTION_KEY : '';
        $new_encryption_key = generate_encryption_key();

        // A reset that ended after this request started has a key on disk
        // that this request does not hold; the values are sealed with it.
        $config_key_on_disk = pg_encryption_key_config_key($config_content);

        if (($config_key_on_disk !== null) && ($config_key_on_disk !== (string) $old_encryption_key)) {
            output_error(lang('The encryption key could not be reset, because it was reset again since this page was opened. Reload the page to see the new state.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        // Only the ENCRYPTION_KEY define changes; a file where it cannot be
        // found for sure is not written, so no value is sealed with a key
        // config.php does not hold.
        $config_content = pg_encryption_key_config_content($config_content, (string) $old_encryption_key, $new_encryption_key, defined('ENCRYPTION_KEY'));

        if ($config_content === '') {
            output_error(lang('The encryption key could not be reset, because its line in the config.php file could not be found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        // A first key: the job seals once more what a request stores that began
        // without it (pg_encryption_key_first_daily()).
        if (!pg_encryption_key_is_own((string) $old_encryption_key)) {
            pg_encryption_key_first_mark('written');
        }

        // The key and the links kept as a hash of it, before any stored value
        // is sealed again; a key that is not on disk must not be used on the
        // stored data.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');

        $reset_written = pg_encryption_key_reset_write(pg_encryption_key_is_own((string) $old_encryption_key), array(
            'keep'     => function () use ($old_encryption_key, $new_encryption_key) {
                return pg_person_keys_keep((string) $old_encryption_key, (string) $new_encryption_key);
            },
            'kept'     => function () use ($old_encryption_key) {
                pg_person_keys_drop((string) $old_encryption_key);
            },
            'begin'    => function () {
                return @mysqli_begin_transaction(db::$con);
            },
            'remake'   => function () use ($old_encryption_key, $new_encryption_key) {
                return pg_encryption_key_links_remake((string) $old_encryption_key, (string) $new_encryption_key);
            },
            'write'    => function () use ($config_content) {
                return pg_write_config_file($config_content);
            },
            'commit'   => function () {
                return @mysqli_commit(db::$con);
            },
            'rollback' => function () {
                return @mysqli_rollback(db::$con);
            },
        ));

        // What was sealed with a key the file did not take opens with none.
        if (($reset_written !== 'written') && (pg_encryption_key_config_key((string) @file_get_contents(CONFIG_FILE_PATH)) === (string) $old_encryption_key)) {
            pg_person_keys_drop((string) $new_encryption_key);
        }

        if ($reset_written === 'unkept') {
            output_error(lang('The encryption key could not be reset, because the database could not be written. The key is unchanged. Please try again.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        if ($reset_written === 'failed') {
            output_error(lang('The encryption key could not be reset, because the links already sent could not be renewed in the database. The key is unchanged. Please try again.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        if ($reset_written !== 'written') {
            output_error(lang(array('string'=>'The encryption key could not be reset, because the config.php file ({var:1}) is not writable. Please configure the config.php file so it can be written to and then try again. For Unix, set the permissions for the file to 777. For Windows, give the anonymous web user rights to write to and delete the file.','vars'=>array(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/data/config.php') )) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }

        // Every value sealed with the old key follows the new one
        // (pg_reseal_registry()); one that does not open with the old key is
        // left as it is.
        $reseal_result = pg_reseal_run((string) $old_encryption_key, (string) $new_encryption_key);

        // Who and when, in the Site Log and in the audit trail; never the key.
        log_activity(lang('The encryption key was reset'), $_SESSION['sessionusername'] ?? '');
        pg_audit('rotate', 'settings', 0, array(), array(), lang('Encryption key'));

        // The counts go into the save's message; a value that opened but could
        // not be sealed again is named in a warning, as it now reads empty.
        $reseal_summary = pg_encryption_key_reset_summary($reseal_result['areas'], pg_encryption_key_reset_labels());

        $liveform->add_notice($reseal_summary['done']
            ? lang(array('string' => 'The encryption key has been reset. Sealed again with the new key: {var:1}.', 'vars' => implode(', ', $reseal_summary['done'])))
            : lang('The encryption key has been reset.'));

        if ($reseal_summary['failed']) {
            $liveform->add_warning(lang(array('string' => 'These values could not be sealed again with the new key and will have to be entered again: {var:1}.', 'vars' => implode(', ', $reseal_summary['failed']))));
        }
    }
