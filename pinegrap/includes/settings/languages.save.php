<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - what the Languages and Translation screen writes: the source
 * language, the target languages and their settings, the attribution switch
 * and the style note. The Google Cloud key is saved on its Connections page.
 *
 * Runs in the scope of includes/settings/screen.php, after the token check and
 * after post_value() is defined. Only the columns edited by the cards on this
 * screen are written, so a screen that was not submitted cannot have its
 * settings overwritten. A language is added only when nothing of the site is
 * named like it: the save is refused and the names listed otherwise. A
 * removed language takes its translations, jobs and glossary terms with it.
 * The addresses of a prefix served no more lead on through short links
 * (pg_short_link_languages_apply()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

// The columns arrive together with the 2026.4.6 upgrade; on a site that has
// not run it the cards show a note and there is nothing to write.
if (waf_table_has_column('config', 'translation_prefixes')) {

    pg_tr_load();

    $translation_known = pg_tr_known_languages();
    $translation_existing = pg_tr_languages(false, true);
    // Every engine, whether or not the Workspace is on: a language set to
    // Pinegrap AI keeps that setting while the module is off for a while.
    $translation_engine_options = pg_tr_engine_options(true);
    $translation_now = time();

    // ── the source language ──
    $translation_source = trim((string) post_value('translation_source_language'));

    if (!isset($translation_known[$translation_source])) {
        $translation_source = '';
    }

    // The language the pages will be taken as written in once this is
    // saved: an empty setting stands for the panel language, which this
    // screen does not write.
    $translation_panel_language = (string) db_value("SELECT software_language FROM config");
    $translation_effective_source = pg_tr_effective_source_language($translation_source, $translation_panel_language);

    // ── the language to add, checked before anything is written ──
    $translation_add = trim((string) post_value('translation_add_language'));

    if ($translation_add !== '') {

        if (!isset($translation_known[$translation_add]) || isset($translation_existing[$translation_add]) || ($translation_add === $translation_effective_source)) {
            $liveform->mark_error('translation_add_language', lang('The language cannot be added: it is the source language or is already in the list.'));
        } else {
            $translation_conflicts = pg_tr_name_conflicts(array($translation_add, mb_strtolower($translation_add)));

            if ($translation_conflicts) {
                $translation_conflict_names = array();

                foreach ($translation_conflicts as $translation_conflict) {
                    $translation_conflict_names[] = $translation_conflict[1] . ' (' . $translation_conflict[0] . ')';
                }

                $liveform->mark_error('translation_add_language', lang(array(
                    'string' => 'The language "{var:1}" was not added: a page, file or short link carries a name the language directory would shadow. Rename these first: {var:2}',
                    'vars'   => array($translation_add, implode(', ', $translation_conflict_names)))));
            }
        }
    }

    // ── the address prefixes, settled before anything is written ──
    // Two languages under one prefix leave one of them unreachable: a
    // prefix no fallback can free stops the save (pg_tr_prefixes_settle()).
    $translation_posted = post_value('languages');
    $translation_posted = is_array($translation_posted) ? $translation_posted : array();
    // What each language asks for and what it is saved with: a language that
    // keeps it settles first, so a refusal names the language whose prefix
    // was changed.
    list($translation_prefix_wanted, $translation_prefix_stored) = pg_tr_prefixes_posted($translation_existing, $translation_posted);

    // The language to add is served under its code, lower-cased.
    if (($translation_add !== '') && !isset($translation_prefix_wanted[$translation_add])) {
        $translation_prefix_wanted[$translation_add] = '';
    }

    list($translation_prefix_of, $translation_prefix_conflicts) = pg_tr_prefixes_settle($translation_prefix_wanted, $translation_prefix_stored);

    foreach ($translation_prefix_conflicts as $translation_code) {
        $liveform->mark_error(($translation_code === $translation_add) ? 'translation_add_language' : 'languages[' . $translation_code . '][prefix]', lang(array(
            'string' => 'The address prefix of {var:1} is used by another language. Give it a prefix of its own.',
            'vars'   => array($translation_code))));
    }

    // A prefix changed to the name of a page, file or short link would hide
    // it behind the language's directory: refused as a language being added
    // is. Only a changed prefix is checked, so a site whose prefix already
    // shadows a name can still save its other settings.
    foreach (pg_tr_prefixes_changed($translation_prefix_of, $translation_prefix_stored) as $translation_code => $translation_prefix_new) {
        $translation_conflicts = pg_tr_name_conflicts(array($translation_prefix_new));

        if ($translation_conflicts) {
            $translation_conflict_names = array();

            foreach ($translation_conflicts as $translation_conflict) {
                $translation_conflict_names[] = $translation_conflict[1] . ' (' . $translation_conflict[0] . ')';
            }

            $liveform->mark_error('languages[' . $translation_code . '][prefix]', lang(array(
                'string' => 'The address prefix "{var:1}" of {var:2} was not saved: a page, file or short link carries that name and the language directory would shadow it. Choose another prefix or rename these first: {var:3}',
                'vars'   => array($translation_prefix_new, $translation_code, implode(', ', $translation_conflict_names)))));
        }
    }

    // ── og:locale, refused rather than blanked ──
    // Blanking an invalid value also threw away the valid one stored before.
    foreach ($translation_prefix_wanted as $translation_code => $translation_unused) {

        if (!isset($translation_posted[$translation_code]) || !is_array($translation_posted[$translation_code])) {
            continue;
        }

        $translation_og = trim((string) ($translation_posted[$translation_code]['og_locale'] ?? ''));

        if (($translation_og !== '') && !preg_match('/^[a-z]{2,3}_[A-Z]{2,4}$/', $translation_og)) {
            $liveform->mark_error('languages[' . $translation_code . '][og_locale]', lang(array(
                'string' => 'The og:locale of {var:1} must look like en_US: a lower-case language code, an underscore and an upper-case country code.',
                'vars'   => array($translation_code))));
        }
    }

    if ($liveform->check_form_errors()) {
        // Nothing is written: the operator sees the errors and the form as it was.
        return;
    }

    // The prefixes visitors are served until this save, for the short links
    // of the addresses it retires (below).
    $translation_served_before = pg_lang_prefix_pairs((string) db_value("SELECT translation_prefixes FROM config"));

    // ── config ──
    // What the source language was, to tell below whether the pages' kept
    // answers still hold. Both sides are compared resolved: the screen always
    // posts a language, the panel language when the setting is empty, so a
    // site that never chose one would otherwise count its first save as a
    // change.
    $translation_source_before = pg_tr_effective_source_language((string) db_value("SELECT translation_source_language FROM config"), $translation_panel_language);

    $translation_sets = array(
        "translation_source_language = '" . e($translation_source) . "'",
        "translation_style_note = '" . e(mb_substr(trim((string) post_value('translation_style_note')), 0, 2000)) . "'",
        "translation_attribution = '" . (post_value('translation_attribution') ? 1 : 0) . "'",
        "last_modified_user_id = '" . USER_ID . "'",
        "last_modified_timestamp = UNIX_TIMESTAMP()",
    );

    db("UPDATE config SET " . implode(', ', $translation_sets));

    // A target language that is the source from now on is no language to
    // translate into: an open update of it would go on sending its texts to
    // the engine, a paid one included, with nothing on the Translations
    // screen to stop it.
    if ($translation_effective_source !== $translation_source_before) {
        foreach ((array) db_items("SELECT id FROM translation_jobs WHERE language = '" . e($translation_effective_source) . "' AND status IN ('queued', 'sent', 'running')") as $translation_job) {
            pg_tr_job_cancel($translation_job['id']);
        }
    }

    // ── the target languages ──
    $translation_policy_changed = false;
    $translation_served_again = array();

    foreach ($translation_existing as $translation_code => $translation_row) {

        if (!isset($translation_posted[$translation_code]) || !is_array($translation_posted[$translation_code])) {
            // The source language's row is not drawn; a row that is not on the
            // form is left as it is.
            continue;
        }

        $translation_values = $translation_posted[$translation_code];

        if (!empty($translation_values['remove'])) {
            pg_tr_language_purge($translation_code);
            log_activity(lang(array('string' => 'the language {var:1} was removed with its translations', 'vars' => array($translation_code))), $_SESSION['sessionusername']);
            continue;
        }

        $translation_prefix = $translation_prefix_of[$translation_code];

        $translation_engine = (string) ($translation_values['engine'] ?? 'manual');

        if (!isset($translation_engine_options[$translation_engine])) {
            $translation_engine = 'manual';
        }

        $translation_fallback = (string) ($translation_values['fallback_engine'] ?? '');

        if (($translation_fallback !== '') && (!isset($translation_engine_options[$translation_fallback]) || ($translation_fallback === 'manual') || ($translation_fallback === $translation_engine))) {
            $translation_fallback = '';
        }

        $translation_policy = (string) ($translation_values['index_policy'] ?? 'reviewed');

        if (!in_array($translation_policy, array('reviewed', 'all', 'none'), true)) {
            $translation_policy = 'reviewed';
        }

        if ((string) ($translation_row['index_policy'] ?? '') !== $translation_policy) {
            $translation_policy_changed = true;
        }

        if (!empty($translation_values['enabled']) && empty($translation_row['enabled'])) {
            $translation_served_again[] = $translation_code;
        }

        $translation_og = trim((string) ($translation_values['og_locale'] ?? ''));

        if (($translation_og !== '') && !preg_match('/^[a-z]{2,3}_[A-Z]{2,4}$/', $translation_og)) {
            $translation_og = '';
        }

        db("UPDATE site_languages SET
            label = '" . e(mb_substr(trim((string) ($translation_values['label'] ?? '')), 0, 100)) . "',
            enabled = '" . (!empty($translation_values['enabled']) ? 1 : 0) . "',
            prefix = '" . e($translation_prefix) . "',
            engine = '" . e($translation_engine) . "',
            fallback_engine = '" . e($translation_fallback) . "',
            index_policy = '" . e($translation_policy) . "',
            locale_number = '" . e(mb_substr(trim((string) ($translation_values['locale_number'] ?? '')), 0, 16)) . "',
            locale_date = '" . e(mb_substr(trim((string) ($translation_values['locale_date'] ?? '')), 0, 32)) . "',
            og_locale = '" . e($translation_og) . "',"
            . (array_key_exists('auto_update', $translation_existing[$translation_code]) ? "
            auto_update = '" . (!empty($translation_values['auto_update']) ? 1 : 0) . "'," : '') . "
            updated_at = '$translation_now'
            WHERE code = '" . e($translation_code) . "'");
    }

    // ── the new language, with the defaults of the known list ──
    if ($translation_add !== '') {
        $translation_info = $translation_known[$translation_add];
        // The browser engine: it needs no key and costs nothing, and "by
        // hand" left nothing to press for a new language. An engine that is
        // paid for or queued (Google, Claude, Pinegrap AI) is chosen on the
        // language's row once it is added.
        $translation_default_engine = 'chrome';
        $translation_order = (int) db_value("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM site_languages");

        db("INSERT INTO site_languages (code, label, enabled, prefix, engine, fallback_engine, index_policy, locale_number, locale_date, og_locale, sort_order, created_at, updated_at)
            VALUES ('" . e($translation_add) . "', '" . e($translation_info[1]) . "', 1, '" . e($translation_prefix_of[$translation_add]) . "', '" . e($translation_default_engine) . "', '', 'reviewed',
                    '" . e($translation_info[3]) . "', '" . e($translation_info[4]) . "', '" . e($translation_info[2]) . "', '$translation_order', '$translation_now', '$translation_now')");
    }

    // The router reads one column; it is rewritten from the rows as they are
    // now. The drawn bodies are derived data and always go, because a prefix
    // may have changed. The pages' kept "index" answers go only when the
    // source language or an index policy changed: they are kept per page and
    // language, not per prefix, and with "no answer means not offered"
    // (pg_tr_index_decide()) dropping them on every save would take every
    // language address out of sitemap.xml and the alternates until each page
    // is drawn again. A removed language lost its rows in
    // pg_tr_language_purge().
    pg_tr_prefixes_rewrite($translation_effective_source);

    // The old addresses of a language switched off, removed or given another
    // prefix lead on through short links; the save says which it wrote.
    $translation_link_messages = pg_short_link_languages_messages(pg_short_link_languages_apply(
        $translation_served_before,
        pg_lang_prefix_pairs((string) db_value("SELECT translation_prefixes FROM config")),
        $translation_prefix_stored,
        USER_ID), PATH);

    foreach ($translation_link_messages['notes'] as $translation_link_message) {
        $liveform->add_notice(h($translation_link_message));
    }

    foreach ($translation_link_messages['warnings'] as $translation_link_message) {
        $liveform->add_warning(h($translation_link_message));
    }

    // A language served again loses its answers as well: a page saved while no
    // language was served dropped none, and an answer from before that edit
    // would offer an untranslated page to the search engines.
    foreach ($translation_served_again as $translation_code) {
        pg_tr_invalidate_pages($translation_code);
    }

    pg_tr_invalidate_pages('', 0, ($translation_effective_source !== $translation_source_before) || $translation_policy_changed);
}

// ── the place of the currency sign: a config_text row, none for "by language" ──
if (array_key_exists('currency_sign', $_POST)) {
    $currency_sign = (string) post_value('currency_sign');
    pg_config_text_save('currency_sign', in_array($currency_sign, array('before', 'after'), true) ? $currency_sign : '');
}

// ── the automatic language redirect (2026.4.10) ──
if (waf_table_has_column('config', 'language_redirect')) {

    $language_redirect_on = post_value('language_redirect') ? 1 : 0;
    $language_redirect_mode = (string) post_value('language_redirect_mode');
    $language_redirect_scope = (string) post_value('language_redirect_scope');
    $language_redirect_fallback = trim((string) post_value('language_redirect_fallback'));

    if (!in_array($language_redirect_mode, array('language', 'country', 'both'), true)) {
        $language_redirect_mode = 'both';
    }

    if ($language_redirect_scope !== 'all') {
        $language_redirect_scope = 'home';
    }

    // A served target language, or none. A language removed or turned off
    // later is ignored by the redirect itself (pg_lang_pick()).
    if (($language_redirect_fallback !== '') && (!function_exists('pg_tr_languages') || !isset(pg_tr_languages(true, true)[$language_redirect_fallback]))) {
        $language_redirect_fallback = '';
    }

    db("UPDATE config SET
        language_redirect = '" . $language_redirect_on . "',
        language_redirect_mode = '" . e($language_redirect_mode) . "',
        language_redirect_scope = '" . e($language_redirect_scope) . "',
        language_redirect_fallback = '" . e($language_redirect_fallback) . "'");

    // The location database, when the button asks for it or the redirect
    // reads the visitor's location and the site has none yet.
    pg_geo_db_refresh_for_screen($liveform, (bool) post_value('geo_db_refresh'), $language_redirect_on && ($language_redirect_mode !== 'language'));
}
