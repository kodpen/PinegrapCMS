<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - what the Visitors and privacy screen writes: visitor tracking, cookie consent, the interest score and the checkout's legal documents.
 *
 * Runs in the scope of includes/settings/screen.php, after the token check and
 * after post_value() is defined. Only the columns edited by the cards on this
 * screen are written, so a screen that was not submitted cannot have its
 * settings overwritten.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

    // The notice prints the cookie policy address as a link, so only a site
    // path or a web address is taken (escape_url()); anything else is refused
    // before a column of this screen is written.
    $cookie_consent_policy_url_input = trim((string) post_value('cookie_consent_policy_url'));

    if (($cookie_consent_policy_url_input !== '') && (escape_url($cookie_consent_policy_url_input) === false)) {
        $liveform->mark_error('cookie_consent_policy_url', lang('The cookie policy address must start with / or https://.'));
        return;
    }

    // The tracking code cookie lives this many days and an order looks back
    // as far: 0 would set an expired cookie and attribute nothing, so a
    // blank or out-of-range entry is refused rather than stored.
    $tracking_code_duration_input = pg_whole_number_in_range(post_value('tracking_code_duration'), 1, 365);

    if ($tracking_code_duration_input === null) {
        $liveform->mark_error('tracking_code_duration', lang('Remember a tracking code for 1 to 365 days.'));
    }

    // The interest score's settings (includes/fn/lead_score.php): only when
    // the card was posted, so a pane drawn before the journey's tables
    // existed leaves them alone. Written after the config update.
    $lead_score_text = null;

    if (array_key_exists('lead_score_card', $_POST) && pg_schema_has('config_text')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/lead_score.php');

        $lead_score_input = pg_lead_score_settings_input($_POST);

        foreach ($lead_score_input['errors'] as $lead_score_field => $lead_score_error) {
            $liveform->mark_error($lead_score_field, $lead_score_error);
        }

        $lead_score_text = pg_lead_score_settings_text($lead_score_input['settings']);
    }

    if ($liveform->check_form_errors()) {
        return;
    }

    // Visitor record retention (2026.4.10, 10.3): 0, or a whole number of
    // days within the bounds the module sets. Checked here, before anything
    // on this screen is written. Only when the form carried the field: a
    // missing one would read as 0 and quietly lift the limit.
    $visitor_retention_ready = pg_visitor_retention_ready() && array_key_exists('visitor_retention_days', $_POST);
    $visitor_retention_days_input = $visitor_retention_ready ? pg_visitor_retention_days_from_input(post_value('visitor_retention_days')) : 0;

    if ($visitor_retention_ready && ($visitor_retention_days_input === null)) {
        $liveform->mark_error('visitor_retention_days', lang(array('string' => 'Keep visitor records for 0 days (no limit), or for {var:1} to {var:2} days.', 'vars' => array(PG_VISITOR_RETENTION_MIN_DAYS, PG_VISITOR_RETENTION_MAX_DAYS))));
        return;
    }

    // The days after which a visit's IP address goes (2026.4.10, 10.8), the
    // same way: only when the form carried the field.
    $visitor_ip_ready = $visitor_retention_ready && pg_visitor_ip_ready() && array_key_exists('visitor_ip_days', $_POST);
    $visitor_ip_days_input = $visitor_ip_ready ? pg_visitor_ip_days_from_input(post_value('visitor_ip_days')) : 0;

    if ($visitor_ip_ready && ($visitor_ip_days_input === null)) {
        $liveform->mark_error('visitor_ip_days', lang(array('string' => 'Remove IP addresses after 0 days (keep them with the record), or after {var:1} to {var:2} days.', 'vars' => array(PG_VISITOR_IP_MIN_DAYS, PG_VISITOR_IP_MAX_DAYS))));
        return;
    }

    // The Recycle Bin's days: an administrator's field, read by the bins of
    // the File Manager, the catalogue, the workflow tables and the tasks. The
    // save only stores the figure; each bin's own cleanup applies it.
    $sql_recycle_days = '';

    if (isset($user['role']) && ((int) $user['role'] === 0) && array_key_exists('recycle_retention_days', $_POST) && pg_schema_has('config', 'recycle_retention_days')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention_overview.php');

        $recycle_days_input = pg_recycle_days_input(post_value('recycle_retention_days'), db_value("SELECT recycle_retention_days FROM config"));

        if ($recycle_days_input === null) {
            $liveform->mark_error('recycle_retention_days', lang(array('string' => 'Keep the Recycle Bin for {var:1} to {var:2} days.', 'vars' => array(PG_RECYCLE_DAYS_MIN, PG_RECYCLE_DAYS_MAX))));
            return;
        }

        $sql_recycle_days = "recycle_retention_days = '" . (int) $recycle_days_input . "',";
    }

    // Checkout legal documents (11.0.1). A template naming a field that does
    // not exist would print nothing where a customer expects a fact, and a
    // template past the column's size would be cut; either refuses the whole
    // save before anything below writes.
    $sql_legal_documents = '';
    // The KVKK consent sentence and the KVKK notice's switch: config_text
    // rows, written after the config update.
    $legal_kvkk_text = null;
    $legal_kvkk_on = null;
    // The note about a new template field is over once it is closed. A shop it
    // says nothing to has met the field: its texts are the built-in ones, or
    // have it, and a text it writes from here on is no reason to say it.
    $legal_field_seen = (post_value('legal_field_seen') === '1') || !pg_legal_document_field_news_now();

    if (pg_schema_has('config', 'ecommerce_legal_documents')) {
        $legal_values = array();
        $legal_drawn = post_value('ecommerce_legal_templates_language');
        $legal_drawn = is_string($legal_drawn) ? $legal_drawn : '';

        foreach (pg_legal_document_types() as $legal_type => $legal_label) {
            $legal_field = 'ecommerce_' . $legal_type . '_template';
            // The built-in template is stored as '', also when the panel's
            // language changed while the form was open.
            $legal_value = pg_legal_document_template_posted($legal_type, (string) post_value($legal_field), $legal_drawn, lang(array('info' => true)));

            $legal_unknown = pg_legal_document_unknown_placeholders($legal_value);

            if ($legal_unknown) {
                $liveform->mark_error($legal_field, lang(array('string' => '{var:1}: unknown field {var:2}.', 'vars' => array($legal_label, '^^' . implode('^^, ^^', array_map('h', $legal_unknown)) . '^^'))));
            } elseif (strlen($legal_value) > 65535) {
                $liveform->mark_error($legal_field, lang(array('string' => '{var:1} is too long.', 'vars' => array($legal_label))));
            }

            $legal_values[$legal_field] = $legal_value;
        }

        // The KVKK notice page and the explicit consent sentence (11.0.48).
        $legal_kvkk_sql = '';

        if (pg_schema_has('config', 'ecommerce_kvkk_page_id') && pg_schema_has('config_text')) {
            $legal_kvkk_text = trim(str_replace("\r\n", "\n", (string) post_value('ecommerce_kvkk_consent_text')));
            $legal_kvkk_on = (post_value('ecommerce_kvkk_enabled') == 1) ? '1' : '0';

            if (strlen($legal_kvkk_text) > 65535) {
                $liveform->mark_error('ecommerce_kvkk_consent_text', lang(array('string' => '{var:1} is too long.', 'vars' => array(lang('Explicit Consent Sentence')))));
            }

            $legal_kvkk_sql = "
            ecommerce_kvkk_page_id = '" . max(0, (int) post_value('ecommerce_kvkk_page_id')) . "',";
        }

        if ($liveform->check_form_errors()) {
            return;
        }

        $sql_legal_documents = $legal_kvkk_sql . "ecommerce_legal_documents = '" . ((post_value('ecommerce_legal_documents') == 1) ? 1 : 0) . "',";

        foreach ($legal_values as $legal_field => $legal_value) {
            $sql_legal_documents .= "
            " . $legal_field . " = " . (($legal_value === '') ? 'NULL' : "'" . escape($legal_value) . "'") . ",";
        }
    }

    // A changed retention period or summary switch clears the general job's
    // last look, so the change applies from its next tick.
    $sql_visitor_retention_fields = '';

    if ($visitor_retention_ready) {

        $visitor_summary_input = (post_value('visitor_summary') == '1') ? 1 : 0;

        $visitor_retention_current = pg_visitor_retention_settings();

        if (!is_array($visitor_retention_current)
            || ($visitor_retention_current['days'] !== $visitor_retention_days_input)
            || ($visitor_retention_current['summary'] !== ($visitor_summary_input === 1))
            || ($visitor_ip_ready && ($visitor_retention_current['ip_days'] !== $visitor_ip_days_input))
        ) {
            pg_visitor_cleanup_reset();
        }

        $sql_visitor_retention_fields =
            "visitor_retention_days = '" . (int) $visitor_retention_days_input . "',
            visitor_summary = '" . $visitor_summary_input . "',"
            . ($visitor_ip_ready ? "
            visitor_ip_days = '" . (int) $visitor_ip_days_input . "'," : "");
    }

    $sql_cookie_consent_fields = '';

    if (waf_table_has_column('config', 'cookie_consent')) {
        $sql_cookie_consent_fields =
            "cookie_consent = '" . ((post_value('cookie_consent') == '1') ? 1 : 0) . "',
            cookie_consent_policy_url = '" . escape($cookie_consent_policy_url_input) . "',";
    }

    // Only what the cards on this screen edit.
    db("UPDATE config
        SET
            $sql_visitor_retention_fields
            $sql_recycle_days
            $sql_cookie_consent_fields
            $sql_legal_documents
            visitor_tracking = '" . escape(post_value('visitor_tracking')) . "',
            tracking_code_duration = '" . (int) $tracking_code_duration_input . "',
            pay_per_click_flag = '" . escape(post_value('pay_per_click_flag')) . "',
            last_modified_user_id = '" . USER_ID . "',
            last_modified_timestamp = UNIX_TIMESTAMP()");

    if (waf_table_has_column('config', 'cookie_consent')) {
        pg_config_text_save(pg_consent_players_setting_name(), (post_value('cookie_consent_players') == '1') ? '1' : '');
    }

    // A new threshold, points or pages change the stored scores and hot
    // flags: every row is worked out again by the next scoring pass.
    if ($lead_score_text !== null) {
        $lead_score_before = pg_config_text('lead_score');
        pg_config_text_save('lead_score', $lead_score_text);

        if (pg_lead_score_settings_rework($lead_score_before, $lead_score_text)) {
            pg_lead_score_rework_all();
        }
    }

    if ($legal_field_seen) {
        pg_config_text_save(pg_legal_document_field_seen_name(), 'preorder_delivery');
    }

    if ($legal_kvkk_text !== null) {
        pg_config_text_save('ecommerce_kvkk_consent_text', $legal_kvkk_text);
        pg_config_text_save(pg_legal_kvkk_switch_name(), $legal_kvkk_on);
    }

    // The accessibility statement's texts (includes/fn/widgets_accessibility.php):
    // one config_text row as JSON; all empty removes it.
    if (array_key_exists('a11y_statement_card', $_POST) && pg_schema_has('config_text')) {
        pg_widget_load('accessibility');
        $a11y_statement_post = array();

        foreach (pg_a11y_statement_fields() as $a11y_field => $a11y_max) {
            $a11y_statement_post[$a11y_field] = (string) post_value('a11y_statement_' . $a11y_field);
        }

        $a11y_statement_post = pg_a11y_statement_clean($a11y_statement_post);
        pg_config_text_save('a11y_statement', (implode('', $a11y_statement_post) === '') ? '' : json_encode($a11y_statement_post, JSON_UNESCAPED_UNICODE));
    }

    // The location database, when its button asks for it. Last, so a slow
    // download comes after everything this screen saves.
    pg_geo_db_refresh_for_screen($liveform, (bool) post_value('geo_db_refresh'), false);
