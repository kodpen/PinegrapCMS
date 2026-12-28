<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - what the Features screen writes: which parts of the software are switched on, and how images are handled.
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

pg_picture_load();

// The image boxes are refused when blank or out of range, before anything on
// this screen is written: an emptied box read as 0 was clamped to the
// smallest size (every product photo scaled to 200 px) or switched its limit
// off, and the dialog said "saved". Only a posted box is checked.
if (pg_image_settings_ready()) {
    $image_boxes = array(
        'image_product_max_dimension' => array(lang('Product Image Size Limit'), 200, 20000),
        'image_product_min_dimension' => array(lang('Smallest Acceptable Product Image'), 0, 20000),
        'image_file_resize_trigger'   => array(lang('Offer To Resize Files Above'), 200, 20000),
        'image_file_max_dimension'    => array(lang('Resize Files Down To'), 200, 20000),
        'image_upload_max_dimension'  => array(lang('Shrink Pictures On Upload Above'), 0, 20000),
        'image_editor_upload_max_mb'  => array(lang('Largest Video Or Sound In The Artifact Canvas (MB)'), 0, pg_image_editor_upload_max_mb_most()),
    );

    foreach ($image_boxes as $image_box_field => $image_box_rule) {
        if (array_key_exists($image_box_field, $_POST) && (pg_whole_number_in_range(post_value($image_box_field), $image_box_rule[1], $image_box_rule[2]) === null)) {
            $liveform->mark_error($image_box_field, lang(array('string' => '{var:1} must be a whole number from {var:2} to {var:3}.', 'vars' => $image_box_rule)));
        }
    }

    if ($liveform->check_form_errors()) {
        return;
    }
}

// How many page revisions are kept, and for how long: a 0 typed for "no
// limit" was stored as 1, the strictest bound, for the next daily run to
// delete by. A box left empty keeps the stored number further down.
if (function_exists('pg_page_revisions_retention') && pg_schema_has('config', 'page_revisions_days')) {
    foreach (array(
        'page_revisions_keep' => array(lang('Revisions Kept per Page or Item'), 1, PG_PAGE_REVISIONS_KEEP_MAX),
        'page_revisions_days' => array(lang('Revisions Kept for'), 1, PG_PAGE_REVISIONS_DAYS_MAX),
    ) as $page_revisions_field => $page_revisions_rule) {
        $page_revisions_typed = is_scalar($_POST[$page_revisions_field] ?? '') ? trim((string) ($_POST[$page_revisions_field] ?? '')) : '-';

        if (($page_revisions_typed !== '') && (!preg_match('/^[0-9]+$/D', $page_revisions_typed) || ((int) $page_revisions_typed < 1) || ((int) $page_revisions_typed > $page_revisions_rule[2]))) {
            $liveform->mark_error($page_revisions_field, lang(array('string' => '{var:1} must be a whole number from {var:2} to {var:3}.', 'vars' => $page_revisions_rule)));
        }
    }

    if ($liveform->check_form_errors()) {
        return;
    }
}


    // Site search tuning: synonyms and promoted results, each a config_text
    // row (includes/fn/site_search_tuning.php); an empty box removes its row.
    if (array_key_exists('search_tuning_card', $_POST) && pg_schema_has('config_text')) {
        pg_search_tuning_save(post_value('search_synonyms'), post_value('search_promoted'));

        // The good lines are saved; a line that makes no entry is named
        // rather than dropped without a word.
        $search_promoted_rejected = pg_search_promoted_rejected(post_value('search_promoted'), PATH);

        if ($search_promoted_rejected) {
            $liveform->add_warning(h(lang(array(
                'string' => 'These Promoted Results lines were left out: each needs "terms => address" with a path on this site as the address: {var:1}',
                'vars'   => array(implode(' · ', $search_promoted_rejected))))));
        }
    }

    // Clicks and scrolling: through the switch's one saver
    // (includes/fn/page_clicks.php), only when its card was on the form.
    if (array_key_exists('page_clicks_card', $_POST) && function_exists('pg_page_clicks_switch_save')) {
        pg_page_clicks_switch_save((bool) post_value('page_clicks_on'));
    }

    // Maps: the switch and the tiles (includes/fn/place_tiles.php), only
    // when the card was on the form. An empty key box keeps the saved key.
    if (array_key_exists('place_map_card', $_POST) && pg_schema_has('config_text')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/place_tiles.php');
        pg_place_tiles_switch_save((bool) post_value('place_map_on'));

        $place_tiles_refusal = pg_place_tiles_save(
            (string) post_value('place_map_tiles'),
            (string) post_value('place_map_credit'),
            (string) post_value('place_map_key'),
            (bool) post_value('place_map_key_clear'));

        if ($place_tiles_refusal !== '') {
            $liveform->add_warning(h($place_tiles_refusal));
        }
    }

    // Courses: one config_text row, '1' on, removed when off, only when its
    // card was on the form.
    if (array_key_exists('courses_card', $_POST) && function_exists('pg_course_switch_save')) {
        pg_course_switch_save((bool) post_value('courses_on'));
    }

    // Event tickets: one config_text row, '1' on, removed when off, only when
    // its card was on the form.
    if (array_key_exists('event_tickets_card', $_POST) && function_exists('pg_event_tickets_switch_save')) {
        pg_event_tickets_switch_save((bool) post_value('event_tickets_on'));
    }

    // Visitor notifications: through the switch's one saver
    // (includes/fn/site_push.php), only when its card was on the form.
    if (array_key_exists('site_push_card', $_POST) && function_exists('pg_site_push_switch_save')) {
        pg_site_push_switch_save((bool) post_value('site_push_on'));
        pg_site_push_app_save((bool) post_value('site_push_app_on'));
    }

    // Content changes that wait for approval: one config_text row. A form
    // without the channel field (the Workspace off) keeps the stored channel.
    // Only a designer or an administrator sets it (pg_content_proposals_may_set()).
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals.php');
    if (array_key_exists('content_approval_card', $_POST) && pg_content_proposals_may_set($user)) {

        if (pg_content_proposals_ready()) {
            $content_approval_was = pg_content_proposals_settings(true);
            // A channel the card does not offer keeps the stored one.
            $content_approval_channel = (array_key_exists('content_approval_channel', $_POST)
                    && pg_content_proposals_channel_offered((int) post_value('content_approval_channel')))
                ? (int) post_value('content_approval_channel')
                : $content_approval_was['channel_id'];
            pg_config_text_save(PG_CONTENT_PROPOSALS_SETTING,
                pg_content_proposals_settings_encode((bool) post_value('content_approval_on'), $content_approval_channel));
            pg_content_proposals_settings(true);
        }
    }

    // ── Performance monitoring ───────────────────────────────────────────
    //
    // Switching it off discards what was collected. Keeping the rows would
    // leave a report that silently ages: the screen still opens, the numbers
    // still look current, and nothing says they stopped being updated weeks
    // ago. Stale data presented as live is worse than no data.
    //
    // Only on the transition, so re-saving the screen while it is already off
    // does not fire the queries again.
    $perf_monitor_new = post_value('perf_monitor') ? 1 : 0;
    $perf_monitor_old = (int) db_value("SELECT perf_monitor FROM config");

    if ($perf_monitor_old === 1 && $perf_monitor_new === 0) {
        if (pg_schema_has('perf_stats')) {
            db("TRUNCATE perf_stats");
        }

        if (pg_schema_has('perf_log')) {
            db("TRUNCATE perf_log");
        }

        log_activity(lang('performance monitoring was turned off and its records were cleared'), $_SESSION['sessionusername']);
    }

    // ── Image limits ────────────────────────────────────
    // Same fragment pattern as the firewall block below: on an install without
    // the 2026.4.4 columns nothing is written and the save still succeeds.
    //
    // Clamped here as well as in pg_image_settings(). The screen is not the
    // only way into this table — a restored backup or a hand-edited row can
    // carry anything — and a ceiling of zero would scale every product photo
    // to a single pixel.
    $sql_image_settings = '';

    if (pg_image_settings_ready()) {

        $image_product_max = max(200, min(20000, pg_parse_whole_number(post_value('image_product_max_dimension'), 20000)));
        $image_product_min = max(0,   min($image_product_max, pg_parse_whole_number(post_value('image_product_min_dimension'), 20000)));
        $image_file_max    = max(200, min(20000, pg_parse_whole_number(post_value('image_file_max_dimension'), 20000)));

        // The trigger cannot sit below the target: the button it controls
        // would then be offered for images the resize would not change.
        $image_file_trigger = max($image_file_max, min(20000, pg_parse_whole_number(post_value('image_file_resize_trigger'), 20000)));

        $image_quality = max(40, min(100, pg_parse_whole_number(post_value('image_resize_quality'), 100)));

        $sql_image_settings =
            "image_product_optimize = '" . escape(post_value('image_product_optimize') ? 1 : 0) . "',
             image_product_max_dimension = " . $image_product_max . ",
             image_product_min_dimension = " . $image_product_min . ",
             image_file_resize_trigger = " . $image_file_trigger . ",
             image_file_max_dimension = " . $image_file_max . ",
             image_resize_quality = " . $image_quality . ",";

        // The upload size cap: 0 (or an empty box) is off.
        if (pg_schema_has('config', 'image_upload_max_dimension')) {
            $sql_image_settings .=
                "image_upload_max_dimension = " . pg_image_upload_cap_clamp(pg_parse_whole_number(post_value('image_upload_max_dimension'), 20000)) . ",";
        }

        // The image editor's largest upload in MB, a config_text row: 0 (or an
        // empty box) keeps PHP's upload_max_filesize.
        pg_image_editor_upload_max_mb_save(pg_parse_whole_number(post_value('image_editor_upload_max_mb'), pg_image_editor_upload_max_mb_most()));
    }

    // How pictures are delivered (2026.11.0). Clamped by the function
    // get_file.php and the markup read them through, so what is stored is
    // what both use. A changed format set changes the <source>s the pages'
    // Image elements carry, so the page HTML is drawn again after the save.
    $image_formats_changed = false;
    $image_bits_changed = false;

    if (pg_image_settings_ready() && pg_image_delivery_ready()) {

        // Only the formats (bits 1, 2) change the pages' <source>s; the
        // own-address switches (4, 8) change what get_file.php answers.
        $image_bits_before = (int) pg_image_settings()['derivative_formats'];
        $image_formats_before = $image_bits_before & 3;

        $image_delivery = pg_image_delivery_settings(array(
            'image_derivative_formats' => (post_value('image_derivative_webp') ? 1 : 0)
                | (post_value('image_derivative_avif') ? 2 : 0)
                | (post_value('image_same_address') ? 4 : 0)
                | (post_value('image_same_address_cdn') ? 8 : 0),
            'image_quality_webp'       => trim((string) post_value('image_quality_webp')),
            'image_quality_avif'       => trim((string) post_value('image_quality_avif'))));

        $image_formats_stored = pg_image_delivery_bits($image_delivery);
        $image_formats_changed = (($image_formats_stored & 3) !== $image_formats_before);
        $image_bits_changed = ($image_formats_stored !== $image_bits_before);

        $sql_image_settings .=
            "image_derivative_formats = " . $image_formats_stored . ",
             image_quality_webp = " . (int) $image_delivery['quality']['webp'] . ",
             image_quality_avif = " . (int) $image_delivery['quality']['avif'] . ",";
    }
    // Page revisions: how many are kept and for how long (2026.11.0), only
    // once the columns exist. A box left empty or holding no number keeps
    // the stored value rather than falling to the bottom of the range, which
    // would let the next daily sweep remove all but one revision of a page.
    $sql_page_revisions_settings = '';

    if (function_exists('pg_page_revisions_retention') && pg_schema_has('config', 'page_revisions_days')) {

        $page_revisions_keep_posted = trim((string) post_value('page_revisions_keep'));
        $page_revisions_days_posted = trim((string) post_value('page_revisions_days'));

        $page_revisions_retention = pg_page_revisions_retention(
            ctype_digit($page_revisions_keep_posted) ? (int) $page_revisions_keep_posted : null,
            ctype_digit($page_revisions_days_posted) ? (int) $page_revisions_days_posted : null);

        $sql_page_revisions_settings =
            "page_revisions_keep = " . (int) $page_revisions_retention['keep'] . ",
             page_revisions_days = " . (int) $page_revisions_retention['days'] . ",";
    }

    // Page cache: its lifetime is a line in data/config.php, written only
    // when it changes. A file that cannot be read or written keeps the old
    // value and says so; the other settings are saved all the same, so it
    // is a warning: an error would answer the save as refused, keep the
    // dialog's changes unsaved and leave the stored ones out of the Site Log.
    if (function_exists('pg_page_cache_ttl_from_form')) {

        $page_cache_ttl_old = pg_page_cache_ttl();
        $page_cache_ttl_new = pg_page_cache_ttl_from_form(post_value('page_cache'), (string) post_value('page_cache_ttl'), $page_cache_ttl_old);

        if ($page_cache_ttl_new !== $page_cache_ttl_old) {

            $page_cache_config = @file_get_contents(CONFIG_FILE_PATH);

            if (is_string($page_cache_config) && (trim($page_cache_config) !== '')
                && pg_write_config_file(update_config_define($page_cache_config, 'PAGE_CACHE_TTL', (string) $page_cache_ttl_new))) {

                // Copies kept under the old setting are never served again.
                if (function_exists('pg_page_cache_bump')) {
                    pg_page_cache_bump();
                }

                log_activity(($page_cache_ttl_new > 0)
                    ? lang(array('string' => 'the page cache was turned on with a lifetime of {var:1} seconds', 'vars' => array($page_cache_ttl_new)))
                    : lang('the page cache was turned off'), $_SESSION['sessionusername']);

            } else {
                $liveform->add_warning(h(lang('The page cache setting was not saved, because the config.php file could not be written. The other settings were saved.')));
            }
        }
    }

    // Whether pages with a form are kept (config_text, on until turned off).
    if (function_exists('pg_page_cache_ttl') && pg_schema_has('config_text')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');

        $page_cache_forms_new = (post_value('page_cache_forms') == 1);

        if ($page_cache_forms_new !== pg_page_cache_forms_chosen()) {
            if (pg_page_cache_forms_save($page_cache_forms_new)) {
                log_activity($page_cache_forms_new
                    ? lang('the page cache was set to keep pages with a form')
                    : lang('the page cache was set to draw pages with a form at every visit'), $_SESSION['sessionusername']);
            } else {
                $liveform->add_warning(h(lang('Keep Pages with a Form was not saved. The other settings were saved.')));
            }
        }
    }

    // The workspace switch, only once its column exists.
    $sql_workspace_setting = '';

    $workspace_switched_on = false;

    if (db_item("SHOW COLUMNS FROM config WHERE Field = 'workspace_enabled'")) {
        $workspace_switched_on = post_value('workspace_enabled') && !db_value("SELECT workspace_enabled FROM config LIMIT 1");
        $sql_workspace_setting = "workspace_enabled = '" . (post_value('workspace_enabled') ? 1 : 0) . "',";
    }

    // The menu-link prefetch switch, only once its column exists (2026.11.0).
    if (db_item("SHOW COLUMNS FROM config WHERE Field = 'speculation_prefetch'")) {
        $sql_workspace_setting .= "speculation_prefetch = '" . (post_value('speculation_prefetch') ? 1 : 0) . "',";
    }

    // The time stamp authority password is drawn empty, so an empty box
    // keeps the stored one and only the remove tick clears it.
    $signature_tsa_password_new = pg_signature_tsa_password_to_store(
        (string) post_value('signature_tsa_password'),
        (string) db_value("SELECT signature_tsa_password FROM config"),
        (bool) post_value('signature_tsa_password_clear'));

    // Only what the cards on this screen edit.
    db("UPDATE config
        SET
            mobile = '" . escape(post_value('mobile')) . "',
            search_type = '" . escape(post_value('search_type')) . "',
            social_networking = '" . escape(post_value('social_networking')) . "',
            social_networking_type = '" . escape(post_value('social_networking_type')) . "',
            social_networking_facebook = '" . escape(post_value('social_networking_facebook')) . "',
            social_networking_twitter = '" . escape(post_value('social_networking_twitter')) . "',
            social_networking_linkedin = '" . escape(post_value('social_networking_linkedin')) . "',
            social_networking_whatsapp = '" . escape(post_value('social_networking_whatsapp')) . "',
            social_networking_telegram = '" . escape(post_value('social_networking_telegram')) . "',
            social_networking_pinterest = '" . escape(post_value('social_networking_pinterest')) . "',
            social_networking_reddit = '" . escape(post_value('social_networking_reddit')) . "',
            social_networking_email = '" . escape(post_value('social_networking_email')) . "',
            social_networking_code = '" . escape(post_value('social_networking_code')) . "',
            auto_dialogs = '" . escape(post_value('auto_dialogs')) . "',
            badge_label = '" . escape(trim((string) post_value('badge_label'))) . "',
            perf_monitor = '" . escape($perf_monitor_new) . "',
            forms = '" . escape(post_value('forms')) . "',
            calendars = '" . escape(post_value('calendars')) . "',
            ads = '" . escape(post_value('ads')) . "',
            signature_tsa_url = '" . escape(trim(post_value('signature_tsa_url'))) . "',
            signature_tsa_auth = '" . escape((post_value('signature_tsa_auth') === 'basic') ? 'basic' : 'none') . "',
            signature_tsa_username = '" . escape(post_value('signature_tsa_username')) . "',
            signature_tsa_password = '" . escape($signature_tsa_password_new) . "',
            " . $sql_image_settings . "
            " . $sql_page_revisions_settings . "
            " . $sql_workspace_setting . "
            last_modified_user_id = '" . USER_ID . "',
            last_modified_timestamp = UNIX_TIMESTAMP()");

// The Workspace switched on brings its scheduled job.
if ($workspace_switched_on) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/workspace_job.php');
    pg_workspace_job_switch_on(false);
}

// The System Status line on WebP at a picture's own address reads these
// switches; its ten-minute cache would show the old answer after a change.
if ($image_bits_changed) {
    @unlink(PG_FUNCTIONS_DIR . '/data/temp/system_status_cache.json');
}

// The card's own button: the settings are written first, then the authority is
// asked to stamp a throwaway digest. The values are handed over explicitly
// rather than read from the constants, which still hold what this request was
// started with - testing those would answer a question nobody asked.
if (post_value('submit_test_tsa')) {

    $test_url = trim(post_value('signature_tsa_url'));

    if ($test_url === '') {
        $liveform->add_notice(lang('No time stamp authority is set, so nothing was asked.'));

    } else {
        $test_reason = '';
        $test_stamp = pg_signature_request_stamp(
            hash('sha256', 'pinegrap-tsa-test-' . microtime(true)),
            array(
                'url' => $test_url,
                'auth' => post_value('signature_tsa_auth'),
                'username' => post_value('signature_tsa_username'),
                'password' => $signature_tsa_password_new,
            ),
            $test_reason);

        if ($test_stamp === false) {
            $liveform->add_error(lang(array(
                'string' => 'The time stamp authority could not be reached: {var:1}',
                'vars' => h($test_reason),
            )));

        } else {
            $liveform->add_notice(lang(array(
                'string' => 'Time stamp received. The authority reports {var:1}.',
                'vars' => ($test_stamp['time'] ? (gmdate('Y-m-d H:i:s', $test_stamp['time']) . ' UTC') : lang('no time')),
            )));
        }
    }
}

// Rebuild Page HTML: every visual designer page drawn again from its stored
// tree (pg_designer_rebuild_page_code()), after the settings above are in
// force. Asked for by the card's button, and done unasked when the formats
// offered changed. A site too large for one request goes on from where it
// stopped on the next press; where that was is kept in the session for an
// hour, an older note starts over.
if ((post_value('submit_rebuild_pages') || $image_formats_changed) && pg_multi_page_design_ready()) {

    pg_image_settings(true);

    $rebuild_state = (isset($_SESSION['software']['page_rebuild']) && is_array($_SESSION['software']['page_rebuild'])
        && ((time() - (int) $_SESSION['software']['page_rebuild']['time']) < 3600))
        ? $_SESSION['software']['page_rebuild']
        : array('after' => 0, 'checked' => 0, 'changed' => 0, 'time' => time());

    $rebuild = pg_designer_rebuild_page_code((int) $rebuild_state['after'], 15);

    $rebuild_state['after']    = $rebuild['after'];
    $rebuild_state['checked'] += $rebuild['checked'];
    $rebuild_state['changed'] += $rebuild['changed'];
    $rebuild_state['time']     = time();

    if ($rebuild['done']) {

        unset($_SESSION['software']['page_rebuild']);

        $liveform->add_notice(lang(array(
            'string' => 'Page HTML rebuilt: {var:1} Page Design Studio pages drawn again, {var:2} of them changed.',
            'vars'   => array($rebuild_state['checked'], $rebuild_state['changed']))));

        if ($rebuild_state['changed'] > 0) {
            log_activity(lang(array(
                'string' => 'the HTML of {var:1} Page Design Studio pages was rebuilt',
                'vars'   => array($rebuild_state['changed']))), $_SESSION['sessionusername']);
        }

    } else {

        $_SESSION['software']['page_rebuild'] = $rebuild_state;

        $liveform->add_notice(lang(array(
            'string' => '{var:1} Page Design Studio pages drawn again so far, {var:2} still to go. Press Save and rebuild page HTML again to go on.',
            'vars'   => array($rebuild_state['checked'], $rebuild['left']))));
    }
}
