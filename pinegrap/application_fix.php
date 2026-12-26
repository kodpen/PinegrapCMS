<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The correction page of a not eligible application entry, opened from the
 * signed link of its e-mail with no account (includes/fn/application_jurors.php):
 * the form's name, and only the answers the eligibility reasons name, open
 * to change. Saving writes them, checks the entry again against the
 * programme's rules and says where it stands; a still failing entry can be
 * corrected again until the programme closes.
 *
 *   GET  application_fix.php?t=<token>
 *   POST application_fix.php?t=<token>   t, the answers (field id => value), files
 *
 * Counted on the firewall's sensitive allowance (waf.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
pg_guest_page_language();
require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_jurors.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_box.php');

// A personal page: never kept by a cache, never indexed, never framed, and
// the signed address is not handed to another site as a referrer.
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');

$af_post = (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST');
// A body over post_max_size arrives empty: the link is then read from the
// address the form was sent to.
$af_discarded = pg_post_body_discarded();
$af_input = ($af_post && !$af_discarded) ? $_POST : $_GET;
$af_token = is_string($af_input['t'] ?? null) ? $af_input['t'] : '';
$af_fix = pg_application_fix_find($af_token);
$af_state = pg_application_fix_link_state($af_fix['entry'] ?? null, $af_fix['program']['status'] ?? 0, $af_fix['program']['closes_at'] ?? 0, time());
$af_page = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/application_fix.php';
$af_form_name = $af_fix ? (string) db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '" . (int) $af_fix['program']['page_id'] . "'") : '';
$af_title = ($af_form_name !== '') ? $af_form_name : ($af_fix['program']['name'] ?? lang('Your application'));

if ($af_state !== 'open') {
    $af_words = array(
        'invalid' => array(404, lang('This link is not valid. A newer correction link may have replaced it.')),
        'expired' => array(410, lang('This link has expired: the programme no longer takes applications.')),
        'decided' => array(410, lang('A decision was made on your application, so it can no longer be changed.')),
        'done'    => array(200, lang('Your application meets the programme\'s rules. Thank you, nothing more is needed.')),
    );
    set_response_code($af_words[$af_state][0]);
    print output_header_secure(array('title' => $af_title))
        . pg_secure_card(($af_state === 'done') ? 'bi-check2-circle' : 'bi-pencil-square', $af_title, '<p class="mb-0" role="status">' . h($af_words[$af_state][1]) . '</p>')
        . output_footer_secure();
    exit;
}

$af_fields = pg_application_fix_form_fields($af_fix);
$af_error = '';

if ($af_discarded) {
    $af_error = pg_upload_body_discarded_message(pg_ini_bytes(ini_get('post_max_size')));
} elseif ($af_post) {
    validate_token_field();
    // A corrected upload replaces the file sent first, which goes with it.
    $af_uploads = array_filter($af_fields, function ($field) {
        return (string) $field['type'] === 'file upload';
    });
    $af_replaced = pg_submitted_form_upload_ids($af_fix['entry']['form_id'], array_column($af_uploads, 'id'));
    $af_saved = pg_application_fix_save($af_fix, $af_fields, pg_application_fix_input($af_fields, is_array($_POST['answer'] ?? null) ? $_POST['answer'] : array()), pg_application_fix_files($_FILES['answer'] ?? null));
    pg_submitted_form_forget_replaced($af_replaced, (int) $af_fix['entry']['form_id']);

    if ($af_saved['ok']) {
        go(pg_tr_script_url($af_page . '?t=' . $af_token . ($af_saved['eligible'] ? '' : '&again=1')));
    }

    $af_error = $af_saved['error'];
}

$af_reasons = '';
$af_labels = array();

foreach ($af_fields as $field) {
    $af_labels[(string) $field['name']] = ((string) $field['label'] !== '') ? (string) $field['label'] : (string) $field['name'];
}

foreach ($af_fix['entry']['eligibility_note'] ? (json_decode((string) $af_fix['entry']['eligibility_note'], true)['reasons'] ?? array()) : array() as $reason) {
    $af_reasons .= '<li>' . h(pg_application_reason_text($reason, $af_labels[$reason['field']] ?? '')) . '</li>';
}

$af_inputs = '';
// The page takes any file the site does not block (pg_application_fix_upload_refusal()).
$af_takes = pg_file_box_takes(array(), pg_upload_limits()['file_max']);

foreach ($af_fields as $field) {
    $id = (int) $field['id'];
    $label = $af_labels[(string) $field['name']];
    $name = 'answer[' . $id . ']';

    if ((string) $field['type'] === 'file upload') {
        $control = (($field['file'] !== '') ? '<div class="pg-field-help mb-2">' . h(lang(array('string' => 'Sent now: {var:1}', 'vars' => array($field['file'])))) . '</div>' : '')
            . '<input type="file" class="pg-input" id="af_' . $id . '" name="' . $name . '"' . pg_file_box_attributes_html($af_takes, 'af_' . $id) . '>'
            . pg_file_box_line_html($af_takes, 'af_' . $id, 'pg-field-help mt-2');
    } elseif ($field['options'] && ((string) $field['type'] === 'check box')) {
        $control = '';

        foreach ($field['options'] as $value => $option) {
            $control .= '<div class="d-flex align-items-start gap-3 mb-2"><input class="pg-checkbox mt-1" type="checkbox" name="' . $name . '[]" value="' . h($value) . '" id="af_' . $id . '_' . md5($value) . '"' . (in_array((string) $value, $field['values'], true) ? ' checked' : '') . '>'
                . '<label for="af_' . $id . '_' . md5($value) . '">' . h($option) . '</label></div>';
        }
    } elseif ($field['options']) {
        // A multiple pick list is drawn as the site form draws it: a select
        // that takes several choices, posted as a list.
        $multiple = pg_application_fix_field_multiple($field);
        $control = '<select class="pg-input" id="af_' . $id . '" name="' . $name . ($multiple ? '[]" multiple size="' . min(max(count($field['options']), 2), 8) . '">' : '"><option value=""></option>');

        foreach ($field['options'] as $value => $option) {
            $control .= '<option value="' . h($value) . '"' . (in_array((string) $value, $field['values'], true) ? ' selected' : '') . '>' . h($option) . '</option>';
        }

        $control .= '</select>';
    } else {
        $control = '<input type="text" class="pg-input" id="af_' . $id . '" name="' . $name . '" value="' . h($field['values'][0] ?? '') . '" maxlength="1000">';
    }

    $af_inputs .= '<div class="mb-5">' . ((string) $field['type'] === 'check box' && $field['options'] ? '<div class="pg-field-label">' . h($label) . '</div>' : '<label class="pg-field-label" for="af_' . $id . '">' . h($label) . '</label>') . $control . '</div>';
}

$af_content = (($af_error !== '') ? '<div class="alert theme-danger" role="alert">' . h($af_error) . '</div>' : '')
    . (!empty($_GET['again']) ? '<div class="alert theme-warning" role="status">' . h(lang('Your answers were saved, but the application does not meet the programme\'s rules yet.')) . '</div>' : '')
    . '<p>' . h(lang(array('string' => 'Your application to "{var:1}" does not meet the programme\'s rules yet:', 'vars' => array($af_fix['program']['name'])))) . '</p>'
    . (($af_reasons !== '') ? '<ul class="mb-5">' . $af_reasons . '</ul>' : '')
    . '<form method="post" action="' . h(pg_tr_script_url($af_page . '?t=' . $af_token)) . '" enctype="multipart/form-data">' . get_token_field()
    . '<input type="hidden" name="t" value="' . h($af_token) . '">'
    . $af_inputs
    . '<p class="pg-field-help">' . h(lang('Only these answers can be changed; the rest of your application stays as you sent it.')) . '</p>'
    . '<button type="submit" class="pg-button pg-button-fill">' . h(lang('Save the corrections')) . '</button></form>';
$af_content = pg_file_box_inject($af_content);

print output_header_secure(array('title' => $af_title))
    . pg_secure_card('bi-pencil-square', $af_title, $af_content)
    . output_footer_secure();
