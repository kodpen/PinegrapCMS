<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The markup of a volunteer's own shifts (pg_volunteer_self_view()): each
 * programme with "My next shifts" and their Cancel, Offer my place or Keep
 * my place, "Shifts for you" with Sign up, Join the waitlist or Take this
 * place, the documents' dates with "Upload a new one", "Pause my
 * volunteering" and "Leave the programme". Drawn twice: in the site's look
 * (Bootstrap 5.3.8, the classes of widgets_volunteering.php) for the
 * my_account widget's "volunteering" section, and in look A for the signed
 * page volunteer.php. Every button is a small POST
 * form to volunteer.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_signup.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_board_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_documents.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_hours.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_volunteer_hours.php');

/**
 * The classes of look A (the signed page). Pure.
 *
 * @return array
 */
function pg_volunteer_page_secure_classes()
{
    return array(
        'box'    => 'pg-card mb-7',
        'body'   => 'p-7',
        'list'   => 'pg-card-inner mb-5',
        'item'   => 'pg-card-inner-row d-flex flex-wrap justify-content-between align-items-center gap-3',
        'meta'   => 'small fg-secondary',
        'pill'   => 'pg-pill pg-tone-',
        'tones'  => array('ok' => 'teal', 'wait' => 'amber', 'info' => 'blue', 'off' => 'gray'),
        'quiet'  => 'pg-button pg-button-sm pg-button-quiet',
        'fill'   => 'pg-button pg-button-sm pg-button-fill',
        'danger' => 'pg-button pg-button-sm pg-button-danger',
        'check'  => 'd-flex align-items-center gap-3 mb-0',
        'switch' => 'pg-switch',
        'label'  => '',
        'select' => 'pg-input w-auto',
        'input'  => 'pg-input',
        'field_label' => 'pg-field-label',
        'link'   => 'small ms-2',
        'expired' => 'small fg-danger',
    );
}

/**
 * A document's date as the volunteer reads it: "Valid until" to its last
 * day, "Expired on" after it (it no longer counts for a role), "No end
 * date" without one. Pure.
 *
 * @param string|null $valid_until 'YYYY-MM-DD'
 * @param string      $today       'YYYY-MM-DD'
 * @return array text, expired
 */
function pg_volunteer_document_date_text($valid_until, $today)
{
    if ($valid_until === null) {
        return array(lang('No end date'), false);
    }

    $day = get_absolute_time(array('timestamp' => strtotime((string) $valid_until), 'type' => 'date', 'format' => 'plain_text'));
    $expired = (substr((string) $valid_until, 0, 10) < substr((string) $today, 0, 10));

    return array(lang(array('string' => $expired ? 'Expired on {var:1}' : 'Valid until {var:1}', 'vars' => array($day))), $expired);
}

/**
 * A sign-up's state in the volunteer's words, with its tone. Pure.
 *
 * @param array $signup state, offered_at, swap_from; asked
 * @return array label, tone (ok, wait, info)
 */
function pg_volunteer_signup_label(array $signup)
{
    if ((string) $signup['state'] === 'waiting') {
        return ((int) $signup['swap_from'] > 0) ? array(lang('Waiting for approval'), 'info') : array(lang('On the waitlist'), 'wait');
    }

    if ((int) $signup['offered_at'] > 0) {
        return !empty($signup['asked']) ? array(lang('Someone asked to take it'), 'info') : array(lang('Place offered'), 'wait');
    }

    return array(lang('Signed up'), 'ok');
}

/**
 * One button as its own POST form to volunteer.php.
 *
 * @param array  $form    action, hidden (the fields every form carries)
 * @param string $class
 * @param string $label
 * @param array  $fields  name => value
 * @param string $confirm a question asked before sending, '' for none
 * @param string $yes     the sending button's label after the question,
 *                        '' for "Yes, cancel"
 * @return string HTML
 */
function _pg_volunteer_page_button(array $form, $class, $label, array $fields, $confirm = '', $yes = '')
{
    $html = '<form method="post" action="' . h($form['action']) . '" class="d-inline">' . $form['hidden'];

    foreach ($fields as $name => $value) {
        $html .= '<input type="hidden" name="' . h($name) . '" value="' . h((string) $value) . '">';
    }

    if ($confirm === '') {
        return $html . '<button type="submit" class="' . $class . '">' . h($label) . '</button></form>';
    }

    // Asked twice without a script: the button that sends shows only once
    // the volunteer opened this.
    return '<details><summary class="' . $class . '">' . h($label) . '</summary>' . $html
        . '<p class="small my-2">' . h($confirm) . '</p><button type="submit" class="' . $class . '">' . h(($yes !== '') ? $yes : lang('Yes, cancel')) . '</button></form></details>';
}

/**
 * What one programme's card says, as plain words, addresses and yes/no
 * values, with its forms as markup: the card below prints it and My
 * Account's volunteer lists carry it (pg_sw_list_account_volunteer_rows()).
 *
 * @param array $view pg_volunteer_self_view()
 * @param array $form action, hidden
 * @param array $c    the look's classes
 * @return array id, name, note, takes_shifts, is_active, shows_documents;
 *               shifts: when, role, label, tone (ok, wait, info), note,
 *               actions_html; offers: when, note, actions_html; documents:
 *               kind, url, date, expired; hours ('' unless active): number,
 *               poster_url, certificate_url, form_html; document_form_html,
 *               calls_form_html, moves_html ('' where the card has none)
 */
function pg_volunteer_programme_values(array $view, array $form, array $c)
{
    $programme = $view['programme'];
    $volunteer = $view['volunteer'];
    $profile = array('p' => (int) $volunteer['id']);
    $active = ($volunteer['state'] === 'active');
    $notes = array(
        'applied' => lang('Your application is being reviewed. You can sign up for shifts once it is approved.'),
        'paused'  => lang('Your volunteering is paused. Ask the coordinator to make it active again.'),
    );
    $note = $notes[$volunteer['state']] ?? (($programme['state'] === 'paused') ? lang('This programme takes no new sign-ups for now.') : '');
    $shifts = array();
    $offers = array();
    $documents = array();

    foreach ($view['mine'] as $signup) {
        $label = pg_volunteer_signup_label($signup);
        $fields = $profile + array('shift' => (int) $signup['shift_id']);
        $buttons = '';

        foreach ($signup['actions'] as $action) {
            if ($action === 'cancel') {
                // A waiting row with swap_from asks to take an offered
                // place: it is no waitlist place.
                $leave = ((int) $signup['swap_from'] > 0) ? lang('Withdraw my request') : lang('Leave the waitlist');
                $buttons .= _pg_volunteer_page_button($form, $c['danger'], ($signup['state'] === 'waiting') ? $leave : lang('Cancel'), $fields + array('action' => 'cancel'),
                    ($signup['state'] === 'signed') ? lang('Cancel this shift? Your place goes to the next volunteer.') : '');
            } elseif ($action === 'offer') {
                $buttons .= _pg_volunteer_page_button($form, $c['quiet'], lang('Offer my place'), $fields + array('action' => 'offer'));
            } elseif ($action === 'keep') {
                $buttons .= _pg_volunteer_page_button($form, $c['quiet'], lang('Keep my place'), $fields + array('action' => 'keep'));
            }
        }

        $shifts[] = array(
            'when'         => pg_volunteer_shift_when($signup['shift']),
            'role'         => pg_volunteer_role_name($programme, $signup['role']),
            'label'        => (string) $label[0],
            'tone'         => (string) $label[1],
            'note'         => (string) ($signup['shift']['note'] ?? ''),
            'actions_html' => $buttons,
        );
    }

    $takes = ($programme['state'] === 'open') && $active;

    if ($takes) {
        $words = array('sign_up' => lang('Sign up'), 'waitlist' => lang('Join the waitlist'), 'take' => lang('Take this place'));

        foreach ($view['open'] as $open) {
            $buttons = '';

            foreach ($open['choices'] as $choice) {
                $buttons .= _pg_volunteer_page_button($form, ($choice['action'] === 'sign_up') ? $c['fill'] : $c['quiet'], $words[$choice['action']] . ' · ' . pg_volunteer_role_name($programme, $choice['role']),
                    $profile + array('shift' => (int) $open['shift']['id'], 'action' => $choice['action'], 'role' => $choice['role'], 'target' => (int) $choice['signup']));
            }

            $offers[] = array('when' => pg_volunteer_shift_when($open['shift']), 'note' => (string) $open['shift']['note'], 'actions_html' => $buttons);
        }
    }

    foreach ($view['documents'] as $document) {
        $date = pg_volunteer_document_date_text($document['valid_until'], date('Y-m-d'));
        $documents[] = array(
            'kind'    => (string) $document['kind'],
            // The volunteer's own file, opened through get_file.php's
            // volunteer door.
            'url'     => ((string) ($document['file_name'] ?? '') !== '') ? OUTPUT_PATH . encode_url_path($document['file_name']) : '',
            'date'    => (string) $date[0],
            'expired' => (bool) $date[1],
        );
    }

    $kinds = pg_volunteer_programme_kinds($programme);

    return array(
        'id'                 => (int) $volunteer['id'],
        'name'               => (string) $programme['name'],
        'note'               => $note,
        'shifts'             => $shifts,
        'takes_shifts'       => $takes,
        'offers'             => $offers,
        'is_active'          => $active,
        'hours'              => $active ? pg_volunteer_page_hours_values($form, $c, $profile, $view['approved_minutes']) : array(),
        'shows_documents'    => ($documents || $kinds),
        'documents'          => $documents,
        'document_form_html' => pg_volunteer_doc_form_html($form, $c, $volunteer, $kinds),
        'calls_form_html'    => pg_volunteer_calls_form_html($form, $c, $volunteer, $view['call_channels']),
        'moves_html'         => pg_volunteer_self_move_html($form, $c, $volunteer),
    );
}

/**
 * The volunteer's programmes with their shifts and documents.
 *
 * @param array $views   pg_volunteer_self_view() each
 * @param array $form    action, hidden
 * @param array $classes pg_volunteer_page_secure_classes() or the site's
 *                       (pg_volunteer_page_site_classes())
 * @return string HTML, '' without a programme
 */
function pg_volunteer_page_html(array $views, array $form, array $classes)
{
    $html = '';

    foreach ($views as $view) {
        $html .= pg_volunteer_programme_html(pg_volunteer_programme_values($view, $form, $classes), $classes);
    }

    return $html;
}

/**
 * One programme's card. My Account opens it into elements
 * (pg_volunteer_account_part()), which print the same.
 *
 * @param array $p pg_volunteer_programme_values()
 * @param array $c the look's classes
 * @return string HTML
 */
function pg_volunteer_programme_html(array $p, array $c)
{
    $heading = function ($text) {
        return '<h3 class="h6 mb-2">' . h($text) . '</h3>';
    };
    $list = function ($rows, $none, $end = '') use ($c) {
        return ($rows !== '') ? '<div class="' . $c['list'] . $end . '">' . $rows . '</div>' : '<p class="' . $c['meta'] . $end . '">' . h($none) . '</p>';
    };
    $note = function ($text) use ($c) {
        return ($text !== '') ? '<span class="d-block ' . $c['meta'] . '">' . h($text) . '</span>' : '';
    };
    $html = '<section class="' . $c['box'] . '"><div class="' . $c['body'] . '">'
        . '<h2 class="h5 mb-3">' . h($p['name']) . '</h2>'
        . (($p['note'] !== '') ? '<p class="' . $c['meta'] . '">' . h($p['note']) . '</p>' : '');
    $rows = '';

    foreach ($p['shifts'] as $shift) {
        $rows .= '<div class="' . $c['item'] . '"><span><span class="fw-semibold">' . h($shift['when']) . '</span>'
            . '<span class="d-block ' . $c['meta'] . '">' . h($shift['role']) . ' <span class="' . $c['pill'] . $c['tones'][$shift['tone']] . '">' . h($shift['label']) . '</span></span>'
            . $note($shift['note']) . '</span>'
            . (($shift['actions_html'] !== '') ? '<span class="d-flex flex-wrap gap-2">' . $shift['actions_html'] . '</span>' : '') . '</div>';
    }

    $html .= $heading(lang('My next shifts')) . $list($rows, lang('No shifts yet.'));

    if ($p['takes_shifts']) {
        $rows = '';

        foreach ($p['offers'] as $offer) {
            $rows .= '<div class="' . $c['item'] . '"><span><span class="fw-semibold">' . h($offer['when']) . '</span>' . $note($offer['note']) . '</span>'
                . '<span class="d-flex flex-wrap gap-2">' . $offer['actions_html'] . '</span></div>';
        }

        $html .= $heading(lang('Shifts for you')) . $list($rows, lang('No shifts for you right now.'));
    }

    if ($p['is_active']) {
        $html .= pg_volunteer_page_hours_html($p['hours'], $c);
    }

    if ($p['shows_documents']) {
        $rows = '';

        foreach ($p['documents'] as $document) {
            $open = ($document['url'] !== '')
                ? ' <a class="' . $c['link'] . '" href="' . h($document['url']) . '" target="_blank" rel="noopener">' . h(lang('Open it')) . '</a>'
                : '';
            $rows .= '<div class="' . $c['item'] . '"><span>' . h($document['kind']) . $open . '</span><span class="' . ($document['expired'] ? $c['expired'] : $c['meta']) . '">'
                . h($document['date']) . '</span></div>';
        }

        $html .= $heading(lang('My documents')) . $list($rows, lang('No documents yet.'), ' mb-0') . $p['document_form_html'];
    }

    if ($p['calls_form_html'] !== '') {
        $html .= '<h3 class="h6 mt-5 mb-2">' . h(lang('Shift calls')) . '</h3>' . $p['calls_form_html']
            . '<p class="' . $c['meta'] . ' mt-2 mb-0">' . h(lang('The reminder the day before your shift comes either way.')) . '</p>';
    }

    return $html . (($p['moves_html'] !== '') ? '<div class="d-flex flex-wrap gap-2 mt-5">' . $p['moves_html'] . '</div>' : '') . '</div></section>';
}

/**
 * "Pause my volunteering" (an active volunteer) and "Leave the programme"
 * (active or paused), each asking first what happens: the buttons alone.
 *
 * @param array $form      action, hidden
 * @param array $c         the classes
 * @param array $volunteer id, state
 * @return string HTML, '' for an applicant
 */
function pg_volunteer_self_move_html(array $form, array $c, array $volunteer)
{
    $profile = array('p' => (int) $volunteer['id']);
    $given = lang('Your coming shifts are given up and their places go to the next volunteers on the waitlist; the coordinator is told. Shift calls stop. Your hours stay.');
    $buttons = '';

    if ($volunteer['state'] === 'active') {
        $buttons .= _pg_volunteer_page_button($form, $c['quiet'], lang('Pause my volunteering'), $profile + array('action' => 'pause'),
            lang('Pause your volunteering?') . ' ' . $given . ' ' . lang('Only the coordinator can make your volunteering active again.'), lang('Yes, pause'));
    }

    if (in_array($volunteer['state'], array('active', 'paused'), true)) {
        $buttons .= _pg_volunteer_page_button($form, $c['danger'], lang('Leave the programme'), $profile + array('action' => 'leave'),
            lang('Leave the programme?') . ' ' . $given . ' ' . lang('You can no longer sign up for its shifts, and this page closes.'), lang('Yes, leave'));
    }

    return $buttons;
}

/**
 * The volunteer's "Shift calls" switch with the channel chosen, as one POST
 * form to volunteer.php; '' when no call can reach them. A single channel is
 * not posted, so saving the switch keeps the choice stored. Its heading and
 * the line under it are the card's.
 *
 * @param array $form      action, hidden
 * @param array $c         the classes
 * @param array $volunteer id, calls, call_channel
 * @param array $channels  the channels a call can reach them by
 * @return string HTML
 */
function pg_volunteer_calls_form_html(array $form, array $c, array $volunteer, array $channels)
{
    if (!$channels) {
        return '';
    }

    $words = array('email' => lang('E-mail'), 'sms' => lang('SMS'), 'whatsapp' => lang('WhatsApp'));
    $id = 'vo_calls_' . (int) $volunteer['id'];
    $options = '';

    foreach ($channels as $channel) {
        $options .= '<option value="' . h($channel) . '"' . (((string) $volunteer['call_channel'] === $channel) ? ' selected' : '') . '>' . h($words[$channel] ?? $channel) . '</option>';
    }

    return '<form method="post" action="' . h($form['action']) . '" class="d-flex flex-wrap align-items-center gap-3">' . $form['hidden']
        . '<input type="hidden" name="p" value="' . (int) $volunteer['id'] . '"><input type="hidden" name="action" value="calls">'
        . '<span class="' . $c['check'] . '"><input class="' . $c['switch'] . '" type="checkbox" role="switch" name="calls" value="1" id="' . $id . '"' . (!empty($volunteer['calls']) ? ' checked' : '') . '>'
        . '<label class="' . $c['label'] . '" for="' . $id . '">' . h(lang('Ask me when a shift still needs volunteers')) . '</label></span>'
        . ((count($channels) > 1) ? '<select name="channel" class="' . $c['select'] . '" aria-label="' . h(lang('Channel')) . '">' . $options . '</select>' : '')
        . '<button type="submit" class="' . $c['quiet'] . '">' . h(lang('Save')) . '</button></form>';
}

/**
 * What an action's outcome tells the volunteer. Pure.
 *
 * @param string $answer pg_volunteer_self_act()
 * @return array text, ok
 */
function pg_volunteer_answer_text($answer)
{
    $hours = pg_volunteer_hours_answer_text($answer);

    if ($hours !== null) {
        return $hours;
    }

    $texts = array(
        'signed'    => lang('You are signed up for the shift.'),
        'waiting'   => lang('You are on the waitlist. We will e-mail you when a place opens.'),
        'asked'     => lang('You asked to take the place. The coordinator will answer.'),
        'cancelled' => lang('Your place was cancelled.'),
        'waitlist_left' => lang('You are no longer waiting for this shift.'),
        'offered'   => lang('Your place is offered to the other volunteers. You keep it until someone takes it.'),
        'kept'      => lang('You kept your place.'),
        'paused'    => lang('Your volunteering is paused and your coming shifts were given up. Ask the coordinator to make it active again.'),
        'left'      => lang('You left the programme and your coming shifts were given up. Thank you for volunteering with us.'),
        'calls_saved' => lang('Your shift calls choice was saved.'),
        'doc_saved'   => lang('Your document was uploaded.'),
    );
    $refusals = array(
        'already_paused' => lang('Your volunteering is already paused.'),
        'calls_channel' => lang('Your shift calls choice was saved, but the channel was not changed: the programme no longer offers it.'),
        'doc_kind'    => lang('Please choose one of the documents listed.'),
        'doc_date'    => lang('Please enter the date the document is valid until, today or later.'),
        'doc_missing' => lang('Please choose the file to upload.'),
        'doc_file'    => lang('Only a PDF or a picture (JPG, PNG, WebP) can be uploaded.'),
        'doc_size'    => lang('The file is too large.'),
        'doc_full'    => lang('You have uploaded as many documents as can be kept. Please ask the coordinator to remove an old one.'),
        'doc_failed'  => lang('The document could not be saved. Please try again.'),
    );

    if (isset($refusals[$answer])) {
        return array($refusals[$answer], false);
    }

    return isset($texts[$answer]) ? array($texts[$answer], true) : array(lang('This could not be done: the shift changed meanwhile. Please check it and try again.'), false);
}
