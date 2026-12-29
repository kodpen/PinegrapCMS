<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "Tax exemption" part of Edit Contact: the contact's certificates, the
 * dialog that adds one, and what its buttons write. The rows are read and
 * written through includes/fn/tax_exemption.php alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Whether Edit Contact draws the part: a site that sells, whose update made
 * the table.
 *
 * @return bool
 */
function pg_tax_exemption_card_shown()
{
    return defined('ECOMMERCE') && (ECOMMERCE === true) && pg_tax_exemptions_ready();
}

/**
 * Where a certificate holds, in words: everywhere, a whole country, or one
 * state of it. A code the shop's list lost is shown as it is. Pure but for
 * lang().
 *
 * @param array $row    country and state
 * @param array $places pg_tax_exemption_places()
 * @return string
 */
function pg_tax_exemption_place_text(array $row, array $places)
{
    if ((string) $row['country'] === '') {
        return lang('Everywhere');
    }

    $country = $places[$row['country']] ?? array('label' => $row['country'], 'states' => array());

    return $country['label'] . ' · ' . (((string) $row['state'] === '') ? lang('Whole country') : ($country['states'][$row['state']] ?? $row['state']));
}

/**
 * The rows of the list, the ones still valid first. Pure but for lang().
 *
 * @param array  $rows   the contact's certificates
 * @param array  $places pg_tax_exemption_places()
 * @param string $day    Y-m-d in the site's time zone
 * @return string HTML
 */
function pg_tax_exemption_card_rows(array $rows, array $places, $day)
{
    if (!$rows) {
        return '
                                    <p class="pg-text-meta mb-0">' . h(lang('No certificate yet. This contact pays tax like everybody else.')) . '</p>';
    }

    $html = array('valid' => '', 'ended' => '');

    foreach ($rows as $row) {
        $valid = pg_tax_exemption_valid($row, $day);
        $place = pg_tax_exemption_place_text($row, $places);
        $until = ($row['valid_until'] === null)
            ? lang('No end')
            : lang(array('string' => 'Valid until {var:1}', 'vars' => array(prepare_form_data_for_output($row['valid_until'], 'date', false))));
        $about = ' aria-label="{action}: ' . h($place . ', ' . $row['certificate_number']) . '"';

        // One whose last day is today has nothing left to end.
        $end = ($valid && ((string) $row['valid_until'] !== $day))
            ? '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-pg-tax-exemption="end" data-id="' . (int) $row['id'] . '"' . str_replace('{action}', h(lang('End today')), $about) . '>' . h(lang('End today')) . '</button>'
            : '';

        $html[$valid ? 'valid' : 'ended'] .= '
                                    <div class="pg-list-row"><div class="pg-list-row-main">
                                        <div class="pg-list-row-head pg-list-row-head-wrap"><span class="pg-list-row-title">' . h($place) . '</span><span class="pg-pill ' . ($valid ? 'pg-tone-teal' : 'pg-tone-gray') . '">' . h($valid ? lang('Valid') : lang('Ended')) . '</span></div>
                                        <div class="pg-text-2 text-break">' . h(lang(array('string' => 'Certificate {var:1}', 'vars' => array($row['certificate_number'])))) . ' · ' . h($until) . '</div>' . (($row['note'] !== '') ? '
                                        <div class="pg-text-meta text-break">' . h($row['note']) . '</div>' : '') . '
                                        <div class="pg-list-row-actions">' . $end . '<button type="button" class="pg-button pg-button-danger pg-button-sm" data-pg-tax-exemption="remove" data-id="' . (int) $row['id'] . '"' . str_replace('{action}', h(lang('Remove')), $about) . '>' . h(lang('Remove')) . '</button></div>
                                    </div></div>';
    }

    return $html['valid'] . $html['ended'];
}

/**
 * The card under the contact's addresses, '' where it is not drawn.
 *
 * @param int $contact_id
 * @return string HTML
 */
function pg_tax_exemption_card($contact_id)
{
    if (!pg_tax_exemption_card_shown()) {
        return '';
    }

    $rows = pg_tax_exemptions_of_contacts(array($contact_id))[(int) $contact_id] ?? array();

    return '
                            <section class="card pg-card mb-7" id="contact_tax_exemptions" aria-labelledby="contact_tax_exemptions_title">
                                <div class="card-header bg-reset border-0 d-flex flex-wrap align-items-center gap-3">
                                    <h2 class="pg-title-section m-0 me-auto" id="contact_tax_exemptions_title">' . h(lang('Tax exemption')) . '</h2>
                                    <button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="dialog" data-bs-target="#tax_exemption_dialog"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('Add certificate')) . '</button>
                                </div>
                                <div class="card-body pt-0">
                                    <p class="pg-card-sub mb-3">' . h(lang('The certificates that let this contact buy without tax, each for its own place.')) . '</p>' . (pg_tax_exempt_offered() ? '' : '
                                    <p class="pg-text-meta mb-3"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>' . h(lang('They count once Allow tax-exempt is switched on in Site Settings › Ecommerce › Store.')) . '</p>') . '
                                    <div data-pg-tax-exemption-rows>' . pg_tax_exemption_card_rows($rows, pg_tax_exemption_places(array_column($rows, 'country')), date('Y-m-d')) . '
                                    </div>
                                </div>
                            </section>';
}

/**
 * The dialog that adds a certificate and the part's script. It stands
 * outside the contact's own form, which a form cannot hold. The countries
 * and their states are asked for when it is first opened (the action
 * "places"): most who open the contact never open it.
 *
 * @param int $contact_id
 * @return string HTML
 */
function pg_tax_exemption_card_dialog($contact_id)
{
    if (!pg_tax_exemption_card_shown()) {
        return '';
    }

    $error = function ($field) {
        return '<div class="pg-field-help pg-field-error" id="tax_exemption_' . $field . '_error" data-pg-tax-exemption-error="' . $field . '" hidden></div>';
    };
    $script = '/assets/js/pg_contact_tax_exemptions.js';

    return '<dialog class="dialog pg-dialog-centered" id="tax_exemption_dialog" aria-labelledby="tax_exemption_dialog_title">
                    <form class="d-contents" action="edit_contact.php" method="post" novalidate data-pg-tax-exemption-form data-error-text="' . h(lang('An error occurred.')) . '" data-remove-title="' . h(lang('Remove this certificate?')) . '" data-remove-text="' . h(lang('It is taken off the contact, and nothing here says any more that there was one. To keep it on file, end it today instead.')) . '" data-remove-button="' . h(lang('Remove')) . '">
                        <div class="dialog-header">
                            <h5 class="dialog-title" id="tax_exemption_dialog_title">' . h(lang('Add certificate')) . '</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
                        </div>
                        <div class="dialog-body">
                            ' . get_token_field() . '
                            <input type="hidden" name="id" value="' . (int) $contact_id . '">
                            <input type="hidden" name="tax_exemption_action" value="add">
                            <div class="row">
                                <div class="col-12 md:col-6 my-3">
                                    <label class="pg-field-label" for="tax_exemption_country">' . h(lang('Country')) . '</label>
                                    <select class="pg-input" id="tax_exemption_country" name="country" aria-describedby="tax_exemption_country_error" disabled><option value="">' . h(lang('Everywhere')) . '</option></select>
                                    ' . $error('country') . '
                                </div>
                                <div class="col-12 md:col-6 my-3">
                                    <label class="pg-field-label" for="tax_exemption_state">' . h(lang('State')) . '</label>
                                    <select class="pg-input" id="tax_exemption_state" name="state" aria-describedby="tax_exemption_state_error" data-whole="' . h(lang('Whole country')) . '" disabled><option value="">' . h(lang('Everywhere')) . '</option></select>
                                    ' . $error('state') . '
                                </div>
                                <div class="col-12 md:col-6 my-3">
                                    <label class="pg-field-label" for="tax_exemption_certificate_number">' . h(lang('Certificate number')) . '</label>
                                    <input type="text" class="pg-input" id="tax_exemption_certificate_number" name="certificate_number" maxlength="100" autocomplete="off" required aria-describedby="tax_exemption_certificate_number_error">
                                    ' . $error('certificate_number') . '
                                </div>
                                <div class="col-12 md:col-6 my-3">
                                    <label class="pg-field-label" for="tax_exemption_valid_until">' . h(lang('Valid until')) . '</label>
                                    <input type="text" class="pg-input" id="tax_exemption_valid_until" name="valid_until" maxlength="10" autocomplete="off" data-pg-date aria-describedby="tax_exemption_valid_until_help tax_exemption_valid_until_error">
                                    <div class="pg-field-help" id="tax_exemption_valid_until_help">' . h(lang('The last day it counts. Empty: no end.')) . '</div>
                                    ' . $error('valid_until') . '
                                </div>
                                <div class="col-12 my-3">
                                    <label class="pg-field-label" for="tax_exemption_note">' . h(lang('Note')) . '</label>
                                    <input type="text" class="pg-input" id="tax_exemption_note" name="note" maxlength="255" autocomplete="off" aria-describedby="tax_exemption_note_error">
                                    ' . $error('note') . '
                                </div>
                            </div>
                        </div>
                        <div class="dialog-footer">
                            <button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog">' . h(lang('Cancel')) . '</button>
                            <button type="submit" class="pg-button pg-button-fill" disabled>' . h(lang('Add')) . '</button>
                        </div>
                    </form>
                </dialog>
                ' . pg_fields_script() . '
                <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . $script . '?v=' . @filemtime(PG_FUNCTIONS_DIR . $script) . '" defer></script>';
}

/**
 * The dialog's countries, each with its states, as lists of pairs: a list
 * keeps its order, an object whose keys are numbers (some states' codes)
 * does not. Pure.
 *
 * @param array $places pg_tax_exemption_places()
 * @return array list of array(code, label, list of array(code, name))
 */
function pg_tax_exemption_card_places(array $places)
{
    $list = array();

    foreach ($places as $code => $country) {
        $states = array();

        foreach ($country['states'] as $state_code => $name) {
            $states[] = array((string) $state_code, $name);
        }

        $list[] = array((string) $code, $country['label'], $states);
    }

    return $list;
}

/**
 * What the part's buttons ask for, written and answered as JSON: the rows as
 * they stand now, or what is wrong by field. The screen has checked the
 * token and that the person may open this contact.
 *
 * @param int   $contact_id
 * @param array $post tax_exemption_action (places, add, end, remove) with its fields
 * @param array $user validate_user()'s answer
 * @return void ends the request
 */
function pg_tax_exemption_card_answer($contact_id, array $post, $user)
{
    $done = false;
    $gone = false;
    $errors = array();

    if (($post['tax_exemption_action'] === 'places') && pg_tax_exemption_card_shown()) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('ok' => true, 'places' => pg_tax_exemption_card_places(pg_tax_exemption_places())), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        exit;
    }

    if (pg_tax_exemption_card_shown()) {
        $row_id = (isset($post['tax_exemption_id']) && is_scalar($post['tax_exemption_id'])) ? (int) $post['tax_exemption_id'] : 0;

        if ($post['tax_exemption_action'] === 'add') {
            // The date is typed in the site's order; one that is no date
            // stays as typed and is refused by the check.
            $day = pg_date_input_iso($post['valid_until'] ?? '');
            $checked = pg_tax_exemption_checked((($day !== '') ? array('valid_until' => $day) : array()) + $post, pg_tax_exemption_places());
            $errors = $checked['errors'];
            $done = !$errors && pg_tax_exemption_add($contact_id, $checked['row'], $user['id']);
        } elseif (!in_array($row_id, array_map('intval', array_column(pg_tax_exemptions_of_contacts(array($contact_id))[(int) $contact_id] ?? array(), 'id')), true)) {
            // Taken off meanwhile, in another window or over the API: the
            // list is drawn as it stands.
            $gone = in_array($post['tax_exemption_action'], array('end', 'remove'), true);
        } elseif ($post['tax_exemption_action'] === 'end') {
            $done = pg_tax_exemption_end($contact_id, $row_id, date('Y-m-d'));
        } elseif ($post['tax_exemption_action'] === 'remove') {
            $done = pg_tax_exemption_remove($contact_id, $row_id);
        }
    }

    $answer = array('ok' => $done || $gone, 'errors' => (object) $errors);

    if ($done || $gone) {
        $rows = pg_tax_exemptions_of_contacts(array($contact_id))[(int) $contact_id] ?? array();
        $said = array(
            'add' => lang('The certificate has been added.'),
            'end' => lang('Today is the certificate\'s last day.'),
            'remove' => lang('The certificate has been removed.'),
        );
        $answer += array(
            'message' => $gone ? lang('The certificate is no longer on this contact.') : $said[$post['tax_exemption_action']],
            'html' => pg_tax_exemption_card_rows($rows, pg_tax_exemption_places(array_column($rows, 'country')), date('Y-m-d')),
        );
    }

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}
