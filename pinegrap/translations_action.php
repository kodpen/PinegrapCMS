<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Translations screen's endpoint: "update translations", the browser
 * engine's batches and answers, a translation typed or reviewed by hand,
 * selected texts kept as written in the source language and approved,
 * clearing the translations of a scope, the CSV export and import, the
 * glossary.
 *
 * JSON in, JSON out, for everything but the CSV transfers and the glossary
 * forms: the export is a file download, the import a multipart form, the
 * glossary two plain forms. Every call needs a
 * signed-in manager and the session token - or, for the visual editor's
 * Translate section, a user with edit rights to the page being edited; a
 * refusal is JSON too, so the screen's script can show it instead of
 * choking on an HTML error page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require('init.php');

$user = validate_user();

// The CSV import is the one form this file takes; a CSV over post_max_size
// arrives without its 'action' field and would otherwise be read as a JSON
// call. Only a multipart body is checked: the JSON calls never fill $_POST.
if (stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data') === 0) {
    pg_upload_refuse_discarded_body();
}

$translations_form_action = (isset($_POST['action']) && is_string($_POST['action'])) ? $_POST['action'] : '';
$translations_is_import = in_array($translations_form_action, array('import', 'glossary_save', 'glossary_delete'), true);
$translations_is_export = (isset($_GET['action']) && ($_GET['action'] === 'export'));

// The JSON calls. The CSV import and the glossary post forms and the export
// is a GET, so their token is checked the usual way further down.
$request = array();

if (!$translations_is_import && !$translations_is_export) {
    $request = json_decode((string) @file_get_contents('php://input'), true);
    $request = is_array($request) ? $request : array();

    // The keys read as text or a number. One sent as a list or an object
    // counts as not given, where (string) logged "Array to string
    // conversion" and (int) read the string or the job it names as 1.
    foreach (array('action', 'language', 'scope', 'engine', 'fallback_engine', 'auto_update', 'fallback', 'from', 'job_id', 'string_id', 'text', 'page_id', 'drawn') as $translations_key) {
        if (isset($request[$translations_key]) && !is_scalar($request[$translations_key])) {
            unset($request[$translations_key]);
        }
    }
}

// The session as pg_session_release() wrote it, once a call let it go.
$translations_session = null;

/**
 * Answers and ends the request. What a call that let the session go wrote
 * into it afterwards is stored first.
 */
function translations_respond($response)
{
    global $translations_session;

    if ($translations_session !== null) {
        pg_session_settle($translations_session);
    }

    header('Content-Type: application/json; charset=utf-8');
    echo encode_json($response);
    exit;
}

/**
 * Stops a write to a translation changed after its row was drawn
 * (pg_tr_screen_row_changed()) and answers what it reads now, so the screen
 * can show it. A request without "drawn" (the visual editor) goes through.
 *
 * @param int         $string_id
 * @param string      $language
 * @param array       $request
 * @param string|null $typed the text about to be saved; null for an approval
 */
function translations_require_unchanged($string_id, $language, $request, $typed = null)
{
    if (!isset($request['drawn'])) {
        return;
    }

    $stored = db_item("SELECT text, engine, status, suspicious FROM translations WHERE string_id = '" . ((int) $string_id) . "' AND language = '" . e($language) . "' LIMIT 1");
    $stored = is_array($stored) ? $stored : null;

    if (!pg_tr_screen_row_changed((string) $request['drawn'], $stored, $typed)) {
        return;
    }

    if ($typed !== null) {
        // Isolated, so that a right-to-left wording keeps its own punctuation
        // inside the sentence.
        $message = lang(array('string' => 'This translation was changed after this screen was opened. It now reads: “{var:1}”. Your text is not saved; save again to put it in its place.', 'vars' => array("\u{2068}" . (string) $stored['text'] . "\u{2069}")));
    } elseif ($stored) {
        $message = lang('This translation was changed after this screen was opened. The box now shows the new wording: read it, then press again.');
    } else {
        $message = lang('This translation was deleted after this screen was opened.');
    }

    translations_respond(array(
        'status'  => 'error',
        'message' => $message,
        'row'     => array(
            'text'       => $stored ? (string) $stored['text'] : '',
            'engine'     => $stored ? (string) $stored['engine'] : '',
            'state'      => $stored ? (string) $stored['status'] : 'pending',
            'suspicious' => $stored ? (int) $stored['suspicious'] : 0,
        ),
    ));
}

/**
 * For a user limited to the page: whether they may change the
 * translation of this string from that page (pg_tr_string_page_scope()).
 *
 * @return string  'yes', 'elsewhere' or 'no'
 */
function translations_page_scope($string_id, $page_id, $user)
{
    static $pages = array();

    return pg_tr_string_page_scope($string_id, $page_id, function ($other_page_id) use ($user, &$pages) {
        if (!isset($pages[$other_page_id])) {
            $pages[$other_page_id] = (pg_designer_page_access($other_page_id, $user) === 'edit');
        }

        return $pages[$other_page_id];
    });
}

/**
 * Ends the request when a user limited to the page may not change the
 * translation of this string.
 */
function translations_require_page_scope($string_id, $page_id, $user)
{
    $scope = translations_page_scope($string_id, $page_id, $user);

    if ($scope === 'elsewhere') {
        translations_respond(array('status' => 'error', 'message' => lang('This text is also used in places you cannot edit; a site manager can change its translation on the Translations screen.')));
    }

    if ($scope !== 'yes') {
        translations_respond(array('status' => 'error', 'message' => lang('Only the translations of the texts on the page you are editing can be changed here.')));
    }
}

if (!$translations_is_import && !$translations_is_export) {

    // The role gate answers in JSON: validate_area_access() prints a page.
    //
    // A manager runs the whole screen. A user (role 3) who edits a page's
    // content in the visual editor gets the editor's three calls - read the
    // texts of the selected element, save a translation, approve one - for a
    // page whose folder they have edit rights to, the same rule that opens
    // the page in the editor (pg_designer_page_access()). Which texts are
    // theirs is checked where a translation is written.
    $translations_page_only = ((int) $user['role'] > 2);
    $translations_page_id = (isset($request['page_id']) && is_numeric($request['page_id'])) ? (int) $request['page_id'] : 0;

    if ($translations_page_only) {
        require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');

        $editor_action = isset($request['action']) ? (string) $request['action'] : '';

        if (!in_array($editor_action, array('node', 'save', 'status'), true) || ($translations_page_id <= 0)
            || (pg_designer_access($user) === PG_DESIGNER_ACCESS_NONE)
            || (pg_designer_page_access($translations_page_id, $user) !== 'edit')) {
            http_response_code(403);
            translations_respond(array('status' => 'error', 'message' => lang('Access denied.')));
        }
    }

    $session_token = (string) ($_SESSION['software']['token'] ?? '');
    $sent_token = (isset($request['token']) && is_string($request['token'])) ? $request['token'] : '';

    if (($session_token === '') || !hash_equals($session_token, $sent_token)) {
        http_response_code(403);
        translations_respond(array('status' => 'error', 'code' => 'token', 'message' => lang('Your session expired. Reload the page and try again.')));
    }

    if (!pg_tr_ready()) {
        translations_respond(array('status' => 'error', 'message' => lang('These settings arrive with the 2026.4.6 upgrade, which this site has not run yet.')));
    }

    pg_tr_load();

    $action = isset($request['action']) ? (string) $request['action'] : '';
    $language = isset($request['language']) ? trim((string) $request['language']) : '';

    // Everything but a job call names a language, and it has to be one of
    // the site's target languages.
    if (($language !== '') && (!pg_tr_language_row($language) || ($language === pg_tr_source_language()))) {
        translations_respond(array('status' => 'error', 'message' => lang('The language is not one of the site\'s target languages.')));
    }

    // These ask an engine, scan the site or follow one another without a
    // pause, up to twenty seconds each: every other request of this browser
    // would wait for the session until they answer.
    if (in_array($action, array('update', 'retry', 'again', 'package', 'results', 'run'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');
        $translations_session = pg_session_release();
    }

    switch ($action) {

        // "Update translations": extract the scope and open a job for what
        // is pending; a server engine's job is then worked by "run".
        case 'update':
            $scope = isset($request['scope']) ? (string) $request['scope'] : 'all';

            if (!preg_match('/^(all|page:\d+|group:[a-z]+)$/', $scope) || ($language === '')) {
                translations_respond(array('status' => 'error', 'message' => lang('Invalid request.')));
            }

            $engine = isset($request['engine']) ? (string) $request['engine'] : '';
            // The screen scans the site in turns (pg_tr_update()).
            $from = isset($request['from']) ? max(0, (int) $request['from']) : -1;
            $result = pg_tr_update($language, $scope, (int) $user['id'], $engine, $from);

            if (!$result['ok']) {
                translations_respond(array('status' => 'error', 'message' => $result['error']));
            }

            if (!empty($result['extracting'])) {
                translations_respond(array('status' => 'success') + $result);
            }

            // Texts are sent only when a job was created; a language
            // translated by hand, or nothing pending, is a scan only.
            if (!empty($result['job_id'])) {
                log_activity(lang(array('string' => 'translations were updated ({var:1}, {var:2} text(s) sent)', 'vars' => array($language, $result['pending']))), $_SESSION['sessionusername']);
            } else {
                log_activity(lang(array('string' => 'the texts of {var:1} were scanned ({var:2} text(s) pending)', 'vars' => array($language, $result['pending']))), $_SESSION['sessionusername']);
            }

            translations_respond(array('status' => 'success') + $result);
            break;

        // The dialog "Automation for <language>": the engine, the fallback
        // engine and "Translate on save", the columns the settings card of
        // Languages and Translation writes, saved together with its button.
        case 'automation':
            $row = ($language !== '') ? pg_tr_language_row($language) : null;

            if (!$row) {
                translations_respond(array('status' => 'error', 'message' => lang('Invalid request.')));
            }

            $values = pg_tr_automation_values($request, pg_tr_engine_options(array((string) $row['engine'], (string) $row['fallback_engine'])));

            if (!$values['ok']) {
                translations_respond(array('status' => 'error', 'message' => $values['error']));
            }

            // auto_update arrives with an upgrade; until then it is not written.
            db("UPDATE site_languages SET engine = '" . e($values['engine']) . "', fallback_engine = '" . e($values['fallback_engine']) . "',"
                . (array_key_exists('auto_update', $row) ? " auto_update = '" . (int) $values['auto_update'] . "'," : '')
                . " updated_at = '" . time() . "' WHERE code = '" . e($language) . "'");

            if ((string) $row['engine'] !== $values['engine']) {
                log_activity(lang(array('string' => 'the translation engine of {var:1} was set to {var:2}', 'vars' => array($language, $values['engine']))), $_SESSION['sessionusername']);
            }

            translations_respond(array('status' => 'success') + $values);
            break;

        // An update of "Activity" for its drawer: the figures, the error,
        // the failed texts with their reasons.
        case 'activity_job':
            $job_id = isset($request['job_id']) ? (int) $request['job_id'] : 0;
            $detail = pg_tr_activity_job_detail($job_id, $language);

            if (!$detail) {
                translations_respond(array('status' => 'error', 'message' => lang('The job could not be found.')));
            }

            // What the drawer prints as it is: the engine's name, who started
            // it and when, in the panel's own time format.
            $detail_job = $detail['job'];
            $detail_engine = pg_tr_engine((string) $detail_job['engine']);
            $detail_people = pg_tr_activity_user_names(array((int) $detail_job['created_by']));
            $detail['engine_label'] = $detail_engine ? $detail_engine['label'] : (string) $detail_job['engine'];
            $detail['by'] = isset($detail_people[(int) $detail_job['created_by']]) ? $detail_people[(int) $detail_job['created_by']] : '';
            $detail['started_text'] = get_absolute_time(array('timestamp' => (int) $detail_job['created_at'], 'format' => 'plain_text'));
            $detail['finished_text'] = ((int) $detail_job['finished_at'] > 0) ? get_absolute_time(array('timestamp' => (int) $detail_job['finished_at'], 'format' => 'plain_text')) : '';
            $detail['open'] = pg_tr_activity_open($detail_job['status']);
            $detail['text_group'] = pg_tr_activity_text_group((string) $detail_job['scope']);

            translations_respond(array('status' => 'success') + $detail);
            break;

        // "Try again with the failed ones", to the same engine or the
        // language's fallback engine.
        case 'retry':
            $job_id = isset($request['job_id']) ? (int) $request['job_id'] : 0;
            $result = pg_tr_activity_retry($language, $job_id, !empty($request['fallback']), (int) $user['id']);

            if (!$result['ok']) {
                translations_respond(array('status' => 'error', 'message' => $result['error']));
            }

            if (!empty($result['job_id'])) {
                log_activity(lang(array('string' => 'translations were updated ({var:1}, {var:2} text(s) sent)', 'vars' => array($language, $result['pending']))), $_SESSION['sessionusername']);
            }

            translations_respond(array('status' => 'success') + $result);
            break;

        // The browser engine asks for its next batch of texts.
        case 'package':
            $job_id = isset($request['job_id']) ? (int) $request['job_id'] : 0;
            $package = pg_tr_job_package($job_id, 40);

            if (!$package['job']) {
                translations_respond(array('status' => 'error', 'message' => lang('The job could not be found.')));
            }

            translations_respond(array('status' => 'success', 'job' => $package['job'], 'items' => $package['items'], 'source' => $package['source']));
            break;

        // ... and brings the answers back.
        case 'results':
            $job_id = isset($request['job_id']) ? (int) $request['job_id'] : 0;
            $results = (isset($request['results']) && is_array($request['results'])) ? $request['results'] : array();
            $summary = pg_tr_job_results($job_id, $results, (int) $user['id']);

            translations_respond(array('status' => 'success', 'job' => pg_tr_job_get($job_id)) + $summary);
            break;

        // A server engine's job, worked twenty seconds at a time from the
        // panel instead of waiting for the scheduled job.
        case 'run':
            $job_id = isset($request['job_id']) ? (int) $request['job_id'] : 0;
            $run = pg_tr_job_run_server($job_id, 20);

            translations_respond(array('status' => 'success', 'job' => pg_tr_job_get($job_id)) + $run);
            break;

        case 'job':
            $job_id = isset($request['job_id']) ? (int) $request['job_id'] : 0;
            $job = pg_tr_job_get($job_id);

            if (!$job) {
                translations_respond(array('status' => 'error', 'message' => lang('The job could not be found.')));
            }

            translations_respond(array('status' => 'success', 'job' => $job));
            break;

        case 'cancel':
            $job_id = isset($request['job_id']) ? (int) $request['job_id'] : 0;
            pg_tr_job_cancel($job_id);

            translations_respond(array('status' => 'success', 'job' => pg_tr_job_get($job_id)));
            break;

        // A translation typed in the editor. What the operator wrote is
        // reviewed by definition, unless they say it is still a draft.
        case 'save':
            $string_id = isset($request['string_id']) ? (int) $request['string_id'] : 0;
            $text = isset($request['text']) ? (string) $request['text'] : '';

            // From the visual editor: wording typed since the page was last
            // saved is not stored yet. It is stored now, so the translation
            // is in place when the page is saved and extracted.
            if (($string_id <= 0) && isset($request['source']) && is_string($request['source']) && ($language !== '')) {
                $source_format = (isset($request['format']) && ($request['format'] === 'inline')) ? 'inline' : 'text';
                $normalized = pg_tr_normalize($request['source'], $source_format);

                if (($normalized !== '') && pg_tr_translatable($normalized)) {
                    $string_id = (int) pg_tr_string_upsert($normalized, $source_format, 'content');
                }
            }

            $string = db_item("SELECT * FROM translation_strings WHERE id = '$string_id' LIMIT 1");

            if (!is_array($string) || ($language === '')) {
                translations_respond(array('status' => 'error', 'message' => lang('Invalid request.')));
            }

            if ($translations_page_only) {
                translations_require_page_scope($string_id, $translations_page_id, $user);
            }

            if (pg_tr_text_loses_words($text, $string['format'])) {
                translations_respond(array('status' => 'error', 'message' => lang('Part of the translation reads as an HTML tag, from a “<” sign on, and this text cannot hold tags. Write it without that sign.')));
            }

            $clean = pg_tr_sanitize_incoming($text, $string['format']);

            translations_require_unchanged($string_id, $language, $request, $clean);

            if (trim($clean) === '') {
                // An emptied box takes the translation away: the source shows
                // again and the text is pending once more.
                db("DELETE FROM translations WHERE string_id = '$string_id' AND language = '" . e($language) . "'");
                pg_tr_invalidate_pages($language);
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');
                pg_picture_tr_translations_removed($language);

                translations_respond(array('status' => 'success', 'string_id' => $string_id, 'text' => '', 'engine' => '', 'state' => 'pending', 'suspicious' => 0));
            }

            $check = pg_tr_result_check($string['source_text'], $clean, $string['format'], pg_tr_keep_terms($language));

            if (!$check['ok']) {
                switch ($check['error']) {
                    case 'placeholders':
                        $message = lang(array('string' => 'The placeholders of the source text ({var:1}) have to appear in the translation as well.', 'vars' => array(implode(' ', pg_tr_tokens_of($string['source_text'])))));
                        break;
                    case 'markup':
                        // "words": the editor's box that shows words, not tags.
                        $message = empty($request['words'])
                            ? lang('The translation has to carry the same inline tags as the source text.')
                            : lang('The translation has to keep the bold words, links and line breaks of the source text, as many as there. Write over the words part by part.');
                        break;
                    case 'empty':
                        $message = lang('The translation shows nothing: it has only spaces or invisible characters. Write the translation, or empty the box to take it away.');
                        break;
                    default:
                        $message = lang('The translation was not accepted.');
                }

                translations_respond(array('status' => 'error', 'message' => $message));
            }

            $status = (isset($request['status']) && ($request['status'] === 'machine')) ? 'machine' : 'reviewed';
            pg_tr_save_translation($string_id, $language, $clean, 'manual', $status, (int) $user['id'], $check['suspicious'] ? 1 : 0, true);

            translations_respond(array('status' => 'success', 'string_id' => $string_id, 'text' => $clean, 'engine' => 'manual', 'state' => $status, 'suspicious' => $check['suspicious'] ? 1 : 0));
            break;

        // The visual editor's Translate section: the texts of the selected
        // element with their translation in every target language.
        case 'node':
            $node = (isset($request['node']) && is_array($request['node'])) ? $request['node'] : array();
            $targets = pg_tr_target_languages();
            $segments = array();
            $translations_reach = pg_tr_reach_where(((int) $user['role'] < 3) || !empty($user['manage_forms']), $user);

            foreach (array_slice(pg_tr_node_segments($node), 0, 30) as $segment) {
                $string_id = (int) db_value("SELECT id FROM translation_strings WHERE hash = '" . e($segment['hash']) . "' LIMIT 1");

                // A text only form records use, for somebody who may not
                // read them, answers as one the store does not know.
                if (($string_id > 0) && pg_tr_reach_withheld($string_id, $translations_reach)) {
                    $string_id = 0;
                }

                $found = array();

                if ($string_id > 0) {
                    foreach ((array) db_items("SELECT language, text, engine, status, suspicious FROM translations WHERE string_id = '$string_id'") as $row) {
                        if (isset($targets[$row['language']])) {
                            $found[$row['language']] = array(
                                'text'       => (string) $row['text'],
                                'engine'     => (string) $row['engine'],
                                'state'      => (string) $row['status'],
                                'suspicious' => (int) $row['suspicious'],
                            );
                        }
                    }
                }

                $segments[] = array(
                    'field'        => (string) $segment['field'],
                    'format'       => (string) $segment['format'],
                    'source'       => (string) $segment['text'],
                    'string_id'    => $string_id,
                    'translations' => $found ? $found : new stdClass(),
                    // Shown read-only to a user limited to the page.
                    'locked'       => ($translations_page_only && ($string_id > 0)
                                       && (translations_page_scope($string_id, $translations_page_id, $user) !== 'yes')),
                );
            }

            translations_respond(array('status' => 'success', 'segments' => $segments));
            break;

        // Reviewed or back to machine, without touching the text.
        case 'status':
            $string_id = isset($request['string_id']) ? (int) $request['string_id'] : 0;
            $status = (isset($request['status']) && ($request['status'] === 'reviewed')) ? 'reviewed' : 'machine';

            if (($string_id <= 0) || ($language === '')) {
                translations_respond(array('status' => 'error', 'message' => lang('Invalid request.')));
            }

            if ($translations_page_only) {
                translations_require_page_scope($string_id, $translations_page_id, $user);
            }

            translations_require_unchanged($string_id, $language, $request);
            pg_tr_set_status($string_id, $language, $status, (int) $user['id']);

            translations_respond(array('status' => 'success', 'state' => $status));
            break;

        // What a row's "Details" shows: where the text is used, the wording
        // it replaced and why its translation is flagged suspicious. Read
        // only; each place links to the screen's list of its texts.
        case 'details':
            $string_id = isset($request['string_id']) ? (int) $request['string_id'] : 0;
            $details = (($string_id > 0) && ($language !== '')) ? pg_tr_screen_details($string_id, $language) : null;

            if (!$details) {
                translations_respond(array('status' => 'error', 'message' => lang('Invalid request.')));
            }

            $used = array();

            foreach ($details['used'] as $line) {
                $used[] = array(
                    'label' => $line['label'],
                    'icon'  => $line['icon'],
                    'href'  => $line['scope'] ? 'translations.php?' . http_build_query(array('language' => $language) + $line['scope']) : '',
                );
            }

            translations_respond(array(
                'status'  => 'success',
                'used'    => $used,
                'more'    => (int) $details['more'],
                'earlier' => $details['earlier'],
                'reason'  => $details['reason'],
            ));
            break;

        // Every machine translation of the scope reviewed at once; the ones
        // flagged suspicious too when the dialog was ticked.
        case 'review_all':
            $scope = isset($request['scope']) ? (string) $request['scope'] : 'all';

            if (!preg_match('/^(all|page:\d+|group:[a-z]+)$/', $scope) || ($language === '')) {
                translations_respond(array('status' => 'error', 'message' => lang('Invalid request.')));
            }

            $count = pg_tr_review_all($language, $scope, (int) $user['id'], !empty($request['suspicious']));

            if ($count > 0) {
                log_activity(lang(array('string' => 'machine translations were marked as reviewed ({var:1}, {var:2} text(s))', 'vars' => array($language, $count))), $_SESSION['sessionusername']);
            }

            translations_respond(array('status' => 'success', 'count' => $count, 'message' => lang(array('string' => '{var:1} translation(s) marked as reviewed.', 'vars' => array($count)))));
            break;

        // The selected texts kept as they are written in the source
        // language: the source text approved as the translation. A reviewed
        // translation among them is left as it is.
        case 'accept_source':
            $string_ids = pg_tr_screen_string_ids(isset($request['string_ids']) ? $request['string_ids'] : null);

            if (!$string_ids || ($language === '')) {
                translations_respond(array('status' => 'error', 'message' => lang('Invalid request.')));
            }

            $accepted = pg_tr_accept_source($language, $string_ids, (int) $user['id']);

            if ($accepted['written'] > 0) {
                log_activity(lang(array('string' => 'texts were approved as written in the source language ({var:1}, {var:2} text(s))', 'vars' => array($language, $accepted['written']))), $_SESSION['sessionusername']);
            }

            $accept_message = ($accepted['kept'] > 0)
                ? lang(array('string' => '{var:1} text(s) approved as written in the source language; {var:2} reviewed translation(s) left as they were.', 'vars' => array($accepted['written'], $accepted['kept'])))
                : lang(array('string' => '{var:1} text(s) approved as written in the source language.', 'vars' => array($accepted['written'])));

            // A source the incoming-text sanitizer would alter (a plain text
            // with "<" in it) is not written shortened; the operator is told.
            if ($accepted['changed'] > 0) {
                $accept_message .= ' ' . lang(array('string' => '{var:1} text(s) were skipped because their source contains markup that cannot be kept as written; translate them by hand.', 'vars' => array($accepted['changed'])));
            }

            translations_respond(array('status' => 'success', 'count' => $accepted['written'], 'kept' => $accepted['kept'], 'changed' => $accepted['changed'], 'ids' => $accepted['ids'], 'message' => $accept_message));
            break;

        // "Approve" of the selection bar: the ticked machine translations
        // marked as reviewed; a pending or reviewed text is left as it is.
        case 'approve':
            $string_ids = pg_tr_screen_string_ids(isset($request['string_ids']) ? $request['string_ids'] : null);

            if (!$string_ids || ($language === '')) {
                translations_respond(array('status' => 'error', 'message' => lang('Invalid request.')));
            }

            $marked = pg_tr_screen_approve($language, $string_ids, (int) $user['id']);

            if ($marked) {
                log_activity(lang(array('string' => 'machine translations were marked as reviewed ({var:1}, {var:2} text(s))', 'vars' => array($language, count($marked)))), $_SESSION['sessionusername']);
            }

            translations_respond(array('status' => 'success', 'count' => count($marked), 'ids' => $marked, 'message' => lang(array('string' => '{var:1} translation(s) marked as reviewed.', 'vars' => array(count($marked))))));
            break;

        // "Translate again" of the selection bar or a row's details: the
        // ticked texts' translations deleted (the reviewed ones only when
        // the dialog says so) and sent to the language's engine in a job,
        // which the screen then follows as it follows "Translate pending".
        case 'again':
            $scope = isset($request['scope']) ? (string) $request['scope'] : 'all';
            $string_ids = pg_tr_screen_string_ids(isset($request['string_ids']) ? $request['string_ids'] : null);

            if (!$string_ids || ($language === '') || !preg_match('/^(all|page:\d+|group:[a-z]+)$/', $scope)) {
                translations_respond(array('status' => 'error', 'message' => lang('Invalid request.')));
            }

            $engine = isset($request['engine']) ? (string) $request['engine'] : '';
            $again = pg_tr_screen_translate_again($language, $scope, $string_ids, !empty($request['reviewed']), (int) $user['id'], $engine);

            if (!$again['ok']) {
                translations_respond(array('status' => 'error', 'message' => $again['error']));
            }

            if ($again['job_id']) {
                log_activity(lang(array('string' => 'translations were updated ({var:1}, {var:2} text(s) sent)', 'vars' => array($language, $again['pending']))), $_SESSION['sessionusername']);
            }

            $again['message'] = $again['kept']
                ? lang(array('string' => '{var:1} text(s) sent to the engine again; {var:2} reviewed translation(s) left as they were.', 'vars' => array($again['pending'], count($again['kept']))))
                : lang(array('string' => '{var:1} text(s) sent to the engine again.', 'vars' => array($again['pending'])));

            translations_respond(array('status' => 'success') + $again);
            break;

        // The translations of the scope deleted, so the next update sends
        // the texts again: the machine ones, the reviewed ones on request.
        case 'clear':
            $scope = isset($request['scope']) ? (string) $request['scope'] : 'all';
            $with_reviewed = !empty($request['reviewed']);

            // "Clear" of the selection bar: the ticked texts only.
            if (isset($request['string_ids'])) {
                $string_ids = pg_tr_screen_string_ids($request['string_ids']);

                if (!$string_ids || ($language === '')) {
                    translations_respond(array('status' => 'error', 'message' => lang('Invalid request.')));
                }

                $cleared = pg_tr_screen_clear($language, $string_ids, $with_reviewed);

                if ($cleared) {
                    log_activity(lang(array('string' => 'translations were cleared ({var:1}, {var:2}, {var:3} text(s))', 'vars' => array($language, $scope, count($cleared)))), $_SESSION['sessionusername']);
                }

                translations_respond(array('status' => 'success', 'count' => count($cleared), 'ids' => $cleared, 'message' => lang(array('string' => '{var:1} translation(s) deleted.', 'vars' => array(count($cleared))))));
            }

            if (!preg_match('/^(all|page:\d+|group:[a-z]+)$/', $scope) || ($language === '')) {
                translations_respond(array('status' => 'error', 'message' => lang('Invalid request.')));
            }

            $count = pg_tr_clear($language, $scope, $with_reviewed);

            if ($count > 0) {
                log_activity(lang(array('string' => 'translations were cleared ({var:1}, {var:2}, {var:3} text(s))', 'vars' => array($language, $scope, $count))), $_SESSION['sessionusername']);
            }

            translations_respond(array('status' => 'success', 'count' => $count, 'message' => lang(array('string' => '{var:1} translation(s) deleted.', 'vars' => array($count)))));
            break;

        default:
            translations_respond(array('status' => 'error', 'message' => lang('Invalid request.')));
    }
}

// ── CSV ──

validate_area_access($user, 'manager');
validate_token_field();

if (!pg_tr_ready()) {
    output_error(lang('These settings arrive with the 2026.4.6 upgrade, which this site has not run yet.'));
}

pg_tr_load();

if ($translations_is_export) {

    $language = isset($_GET['language']) ? trim((string) $_GET['language']) : '';
    $scope = isset($_GET['scope']) ? (string) $_GET['scope'] : 'all';
    $pending = !empty($_GET['pending']);

    if (!pg_tr_language_row($language) || ($language === pg_tr_source_language()) || !preg_match('/^(all|page:\d+|group:[a-z]+)$/', $scope)) {
        output_error(lang('Invalid request.'));
    }

    $csv = pg_tr_csv_export($language, $scope, $pending);
    $file_name = 'translations-' . preg_replace('/[^a-z0-9-]/i', '', $language) . '-' . date('Ymd-His') . '.csv';
    pg_list_excel_capture(array(), lang('Translations'));

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $file_name . '"');
    header('Cache-Control: no-store, private');
    echo $csv;
    exit;
}

include_once('liveform.class.php');

$language = isset($_POST['language']) ? trim((string) $_POST['language']) : '';
// Back to the view the form was posted from: the same page or group, filter
// and search.
$back = PATH . SOFTWARE_DIRECTORY . '/translations.php?' . pg_tr_screen_view_query($language, $_POST);

$liveform = new liveform('translations');

if (!pg_tr_language_row($language) || ($language === pg_tr_source_language())) {
    $liveform->mark_error('', lang('The language is not one of the site\'s target languages.'));
    go($back);
}

// ── the glossary ──
//
// A term with the translation the engines are to use, or a term they are to
// keep as written; for one language or for every language.

if ($translations_form_action === 'glossary_delete') {
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    $row = db_item("SELECT term FROM translation_glossary WHERE id = '$id' LIMIT 1");

    if (is_array($row)) {
        pg_tr_glossary_delete($id);
        log_activity(pg_tr_glossary_log_text($row, true), $_SESSION['sessionusername']);
        $liveform->add_notice(lang('The term was removed from the glossary.'));
    }

    go($back . '#pg_tr_glossary');
}

if ($translations_form_action === 'glossary_save') {
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    $term = isset($_POST['term']) ? trim(preg_replace('/\s+/u', ' ', (string) $_POST['term'])) : '';
    $translation = isset($_POST['translation']) ? trim(preg_replace('/\s+/u', ' ', (string) $_POST['translation'])) : '';
    $keep = !empty($_POST['keep']) ? 1 : 0;
    $case_sensitive = !empty($_POST['case_sensitive']) ? 1 : 0;
    $note = isset($_POST['note']) ? trim((string) $_POST['note']) : '';
    $for_all = !empty($_POST['all_languages']);

    // A refused save hands what was typed back to the screen, which opens
    // the glossary dialog again with it.
    $glossary_refused = function () use ($liveform, $id, $term, $translation, $keep, $case_sensitive, $note, $for_all) {
        $liveform->assign_field_value('glossary_form', '1');
        $liveform->assign_field_value('id', (string) $id);
        $liveform->assign_field_value('term', $term);
        $liveform->assign_field_value('translation', $translation);
        $liveform->assign_field_value('keep', (string) $keep);
        $liveform->assign_field_value('case_sensitive', (string) $case_sensitive);
        $liveform->assign_field_value('all_languages', $for_all ? '1' : '0');
        $liveform->assign_field_value('note', $note);
    };

    $checked = pg_tr_glossary_row(array('language' => $language, 'term' => $term, 'translation' => $translation, 'keep' => $keep,
        'all_languages' => $for_all, 'case_sensitive' => $case_sensitive, 'note' => $note));

    if ($checked['error'] !== '') {
        $liveform->mark_error($checked['field'], $checked['error']);
        $glossary_refused();
        go($back . '#pg_tr_glossary');
    }

    $same = pg_tr_glossary_repeat($checked['row'], $id);

    if ($same !== null) {
        $liveform->mark_error('term', h(lang(array('string' => 'The term "{var:1}" is already in the glossary. Edit that term instead.', 'vars' => array($same['term'])))));
        $glossary_refused();
        go($back . '#pg_tr_glossary');
    }

    $exists = ($id > 0) && db_value("SELECT id FROM translation_glossary WHERE id = '$id' LIMIT 1");
    pg_tr_glossary_save($checked['row'], $exists ? $id : 0);
    log_activity(pg_tr_glossary_log_text($checked['row']), $_SESSION['sessionusername']);
    $liveform->add_notice(lang('The term was saved. It applies to the texts sent to an engine from now on.'));

    go($back . '#pg_tr_glossary');
}

// ── the import: a posted file, written as reviewed translations, then back
// to the screen with the counts ──

require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');

// A refused import keeps its tick for the dialog: sent again without it, the
// file's machine translations would be written as reviewed. It keeps the
// character set too, and the screen opens the dialog again for either.
$import_refused = function ($field, $message) use ($liveform, $back, &$translations_session) {
    $liveform->mark_error($field, $message);
    $liveform->assign_field_value('as_machine', empty($_POST['as_machine']) ? '0' : '1');
    $liveform->assign_field_value('encoding', pg_csv_set_posted('csv'));
    $liveform->assign_field_value('import_refused', $message);
    pg_session_settle($translations_session);
    go($back);
};

// A workbook comes in as the CSV file of its chosen sheet, written with the
// semicolon the export writes.
$sheet_refusal = pg_sheet_import_upload('csv', lang('Translations'), array('separator' => ';', 'back' => $back));

if ($sheet_refusal !== '') {
    $import_refused('', h($sheet_refusal));
}

$upload_limits = pg_upload_limits();
$upload_refusal = pg_upload_file_refusal($_FILES['csv'] ?? null, $upload_limits['file_max']);

if ($upload_refusal !== '') {
    $import_refused('', h($upload_refusal));
}

if (empty($_FILES['csv']) || !pg_sheet_import_file($_FILES['csv'])) {
    $import_refused('', lang('Please choose a CSV file.'));
}

$csv = (string) file_get_contents($_FILES['csv']['tmp_name']);

// A long file takes seconds; its counts go into the session at the end.
$translations_session = pg_session_release();
$summary = pg_tr_csv_import($language, $csv, (int) $user['id'], !empty($_POST['as_machine']), pg_csv_set_posted('csv'));

if ($summary['error'] !== '') {
    $import_refused('csv', h($summary['error']));
}

log_activity(lang(array('string' => 'translations were imported from a CSV file ({var:1}, {var:2} text(s))', 'vars' => array($language, $summary['written']))), $_SESSION['sessionusername']);

$liveform->add_notice(lang(array(
    'string' => 'CSV import: {var:1} translation(s) written, {var:2} unchanged, {var:3} empty row(s) skipped, {var:4} row(s) whose text has since changed, {var:5} row(s) rejected.',
    'vars'   => array($summary['written'], $summary['unchanged'], $summary['skipped'], $summary['stale'], $summary['rejected']))));

if (pg_csv_read_text($summary['read']) !== '') {
    $liveform->add_notice(h(pg_csv_read_text($summary['read'])));
}

// The first rejected rows, each with its file line and reason.
if ($summary['problems']) {
    $shown = array_map('h', array_slice($summary['problems'], 0, 20));

    if (count($summary['problems']) > 20) {
        $shown[] = h(lang(array('string' => 'and {var:1} more line(s) that could not be used.', 'vars' => array(count($summary['problems']) - 20))));
    }

    $liveform->add_error(implode('<br>', $shown));
}

pg_session_settle($translations_session);
go($back);
