<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Personal data erasure: removing one person for a KVKK or GDPR request. The
 * person is looked up by e-mail address, or opened from their contact or
 * user (?contact_id=, ?user_id=), as on the export screen. The first step is
 * a dry run: what will be deleted and what will be kept with the personal
 * fields replaced (orders and ERP invoices stay for the legal retention
 * period). The erasure itself needs a confirmation and is one line in the
 * audit trail (includes/fn/privacy.php).
 *
 * The address is sent with POST, never in the address bar, so it stays out
 * of server logs and the browser's history.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

if (pg_post_body_discarded()) {
    output_error(lang('The request was too large for this server and arrived empty.'), 413);
}

$user = validate_user();
validate_area_access($user, 'manager');

// Without the audit trail an erasure could not be accounted for.
if (!pg_audit_ready()) {
    output_error(lang('The database has not been upgraded yet. Run the software update first.'));
}

// A person's open privacy requests are linked from the warning that holds
// the erasure.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');

// The erasure itself, and what is left of one to finish.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_gift_recipients.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_order_places.php');

include_once('liveform.class.php');
$liveform = new liveform('privacy_erase');

$privacy_erase_input = array('email' => '', 'user_id' => 0, 'contact_id' => 0, 'fediverse' => '', 'people' => null, 'address_only' => false, 'number_only' => false, 'former_only' => false, 'unfinished' => '');
$privacy_erase_apply = false;
$privacy_erase_gifts = array();
$privacy_erase_places = array();
$privacy_erase_email_ok = true;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    validate_token_field();

    $privacy_erase_input['email'] = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $privacy_erase_input['user_id'] = is_scalar($_POST['user_id'] ?? null) ? (int) $_POST['user_id'] : 0;
    $privacy_erase_input['contact_id'] = is_scalar($_POST['contact_id'] ?? null) ? (int) $_POST['contact_id'] : 0;
    $privacy_erase_input['fediverse'] = is_string($_POST['fediverse'] ?? null) ? trim($_POST['fediverse']) : '';
    $privacy_erase_input = pg_privacy_people_input($_POST) + $privacy_erase_input;
    $privacy_erase_gifts = pg_privacy_gift_ticked($_POST);
    $privacy_erase_places = pg_privacy_place_ticked($_POST);

    if (($privacy_erase_input['email'] !== '') && (pg_privacy_normalize_email($privacy_erase_input['email']) === '')) {
        $liveform->mark_error('email', lang('Enter one e-mail address.'));
        $privacy_erase_email_ok = false;
    }

    if (($privacy_erase_input['fediverse'] !== '') && (pg_privacy_normalize_actor($privacy_erase_input['fediverse']) === '')) {
        $liveform->mark_error('fediverse', lang('Enter the account\'s address, such as https://mastodon.example/users/name.'));
        $privacy_erase_email_ok = false;
    }

    // Without the box ticked the dry run is shown again.
    if ($privacy_erase_email_ok && (($_POST['erase'] ?? '') === '1')) {
        if (($_POST['confirm'] ?? '') === '1') {
            $privacy_erase_apply = true;
        } else {
            $liveform->mark_error('confirm', lang('Confirm that the erasure cannot be undone.'));
        }
    }
} else {
    $privacy_erase_input['user_id'] = is_scalar($_GET['user_id'] ?? null) ? (int) $_GET['user_id'] : 0;
    $privacy_erase_input['contact_id'] = is_scalar($_GET['contact_id'] ?? null) ? (int) $_GET['contact_id'] : 0;
}

$privacy_erase_result = null;

// An unfinished erasure is opened by its own id: its person is found by
// their contact or account, and by the address typed again when neither
// finds them.
$privacy_erase_unfinished = $_POST['unfinished'] ?? $_GET['unfinished'] ?? '';
$privacy_erase_unfinished = is_string($privacy_erase_unfinished) ? (pg_privacy_erase_left_works()[$privacy_erase_unfinished] ?? null) : null;

if ($privacy_erase_unfinished !== null) {
    $privacy_erase_input['unfinished'] = $privacy_erase_unfinished->id;

    foreach (array('contact_id' => $privacy_erase_unfinished->contact_ids, 'user_id' => $privacy_erase_unfinished->user_ids) as $privacy_erase_key => $privacy_erase_ids) {
        $privacy_erase_input[$privacy_erase_key] = ($privacy_erase_input[$privacy_erase_key] > 0) ? $privacy_erase_input[$privacy_erase_key] : (int) reset($privacy_erase_ids);
    }
}

// One erasure at a time.
if ($privacy_erase_apply && !pg_privacy_erase_turn()) {
    $privacy_erase_apply = false;
    $liveform->mark_error('', lang('Another erasure is running now. Try again in a minute.'));
}

if ($privacy_erase_email_ok) {
    $privacy_erase_result = pg_privacy_erase(
        $privacy_erase_input + array('gift_recipients' => $privacy_erase_gifts, 'order_places' => $privacy_erase_places),
        array('role' => (int) $user['role'], 'id' => (int) $user['id']),
        $privacy_erase_apply
    );
}

if ($privacy_erase_apply && !empty($privacy_erase_result['gifts']['refused'])) {
    $privacy_erase_apply = false;
    $liveform->mark_error('', lang('The orders sent to this person have changed. Nothing was erased; look at the list and tick again.'));
}

if ($privacy_erase_apply && !empty($privacy_erase_result['places']['refused'])) {
    $privacy_erase_apply = false;
    $liveform->mark_error('', pg_privacy_places_refused_text(true));
} elseif ($privacy_erase_apply && is_array($privacy_erase_result) && ($privacy_erase_result['status'] === 'unticked')) {
    $privacy_erase_apply = false;
    $liveform->mark_error('', lang('Nothing is ticked, so nothing was erased.'));
}

$privacy_erase_done = $privacy_erase_apply && is_array($privacy_erase_result) && ($privacy_erase_result['status'] === 'ok');

if ($privacy_erase_done) {
    log_activity(lang('personal data of a person was erased'), $_SESSION['sessionusername']);
    // Not called done while records are left out.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_former.php');
    $liveform->add_notice((empty($privacy_erase_result['found']['old']['left']) && (pg_privacy_former_left($privacy_erase_result['found'])['left'] === 0))
        ? lang('The person has been erased. The records below were deleted or kept with their personal fields replaced.')
        : lang('The records below were deleted or kept with their personal fields replaced. Some records are left out.'));
}

$privacy_erase_fediverse = is_array($privacy_erase_result)
    ? pg_privacy_erase_fediverse_text($privacy_erase_result['work'], $privacy_erase_result['found']['person']['actors'] ?? array()) : '';

if ($privacy_erase_apply && is_array($privacy_erase_result) && ($privacy_erase_result['status'] === 'unfinished')) {
    // The sections done so far are erased; the screen reads anew what is left.
    log_activity(pg_log_lang('personal data erasure of a person is not finished'), $_SESSION['sessionusername']);
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/privacy_erase.php?unfinished=' . $privacy_erase_result['work']->id);
    exit();
}

$privacy_erase_begun = (is_array($privacy_erase_result) && !$privacy_erase_done && ($privacy_erase_result['work']->id !== '')) ? $privacy_erase_result['work'] : null;

$liveform->assign_field_value('email', $privacy_erase_done ? '' : $privacy_erase_input['email']);
$liveform->assign_field_value('fediverse', $privacy_erase_done ? '' : $privacy_erase_input['fediverse']);

// Several people share the address: staff tick who is meant.
$privacy_erase_people_card = is_array($privacy_erase_result) && !$privacy_erase_done && !in_array($privacy_erase_result['status'], array('refused', 'self'), true)
    ? pg_privacy_people_card('privacy_erase.php', $privacy_erase_result['found'], $privacy_erase_input, isset($_POST['choose']) || $privacy_erase_apply, (int) ($privacy_erase_result['left'] ?? 0))
    : '';

$privacy_erase_body = '';
$privacy_erase_side = '';

if (is_array($privacy_erase_result) && in_array($privacy_erase_result['status'], array('refused', 'self'), true)) {

    $privacy_erase_body = '
            <div class="alert theme-warning">' . h(($privacy_erase_result['status'] === 'self')
                ? lang('This is your own account. Ask another administrator to erase it.')
                : lang('This person has a user account with a role as high as yours or higher. Ask an administrator to erase their data.')) . '</div>';

} elseif (is_array($privacy_erase_result) && in_array($privacy_erase_result['status'], array('request', 'link', 'invoice'), true)) {

    // An open request is answered or refused first; an erasure request is
    // done from its Answer tab with "Erase and send". A live download link
    // not yet used is waited for, and an order without its invoice is
    // invoiced or cancelled first. No Erase card here, the export stays.
    $privacy_erase_hidden = pg_privacy_people_hidden($privacy_erase_input);

    foreach (array_diff_key($privacy_erase_input, array('people' => 1, 'address_only' => 1, 'number_only' => 1, 'former_only' => 1)) as $privacy_erase_key => $privacy_erase_value) {
        $privacy_erase_hidden .= '<input type="hidden" name="' . h($privacy_erase_key) . '" value="' . h((string) $privacy_erase_value) . '">';
    }

    if ($privacy_erase_result['status'] === 'request') {
        $privacy_erase_wait = h(lang('This person has an open privacy request. Answer or refuse it first, then erase.'))
            . pg_privacy_request_open_links($privacy_erase_result['requests'], time());
    } elseif ($privacy_erase_result['status'] === 'link') {
        $privacy_erase_wait = h(lang('The person has not downloaded the copy of their data sent to them yet. Erasing waits until it is downloaded, the link ends or the link is withdrawn.'))
            . pg_privacy_request_link_links($privacy_erase_result['links'], time());
    } else {
        $privacy_erase_wait = h(pg_privacy_erase_invoice_text($privacy_erase_result['to_invoice']));
    }

    $privacy_erase_body = '
            <div class="alert theme-warning">' . $privacy_erase_wait . '</div>';

    $privacy_erase_side = '
            <div class="card mb-12">
                <div class="card-body">
                    <form action="privacy_export.php" method="post" class="disable_shortcut">
                        ' . get_token_field() . $privacy_erase_hidden . '
                        <button type="submit" class="pg-button pg-button-quiet pg-button-sm"><i class="bi bi-download" aria-hidden="true"></i>' . h(lang('Export this person\'s data')) . '</button>
                    </form>
                </div>
            </div>';

} elseif (is_array($privacy_erase_result) && ($privacy_erase_result['status'] === 'address')) {

    $privacy_erase_body = '
            <div class="alert theme-warning">' . h(pg_privacy_erase_left_text($privacy_erase_begun) . ' ' . lang('Type the person\'s e-mail address again to finish it: the address itself is not kept.') . rtrim(' ' . $privacy_erase_fediverse)) . '</div>';

} elseif (is_array($privacy_erase_result) && ($privacy_erase_result['status'] === 'not_found')) {

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_accounts.php');
    $privacy_erase_body = pg_privacy_accounts_none_html(count($privacy_erase_result['scope']['left_account_ids'] ?? array()), (int) ($privacy_erase_result['found']['old']['left'] ?? 0));

} elseif (is_array($privacy_erase_result) && in_array($privacy_erase_result['status'], array('ok', 'unticked'), true)) {

    $privacy_erase_tables = pg_privacy_erase_tables();
    $privacy_erase_labels = pg_privacy_erase_labels();
    $privacy_erase_inventory = pg_privacy_inventory();
    $privacy_erase_categories = pg_privacy_inventory_categories();
    $privacy_erase_rows = array('delete' => '', 'anonymise' => '');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_kept_threads.php');
    $privacy_erase_threads = pg_privacy_thread_notes($privacy_erase_result['threads']);
    $privacy_erase_said = trim((($privacy_erase_begun !== null) ? pg_privacy_erase_left_text($privacy_erase_begun) . ' ' : '') . $privacy_erase_fediverse);
    $privacy_erase_body = (($privacy_erase_said !== '') ? '
            <div class="alert theme-warning">' . h($privacy_erase_said) . '</div>' : '')
        . ($privacy_erase_done ? '' : pg_privacy_erase_cannot_html($privacy_erase_result['work']->cannot));
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_accounts.php');
    $privacy_erase_said = pg_privacy_accounts_left_text(count($privacy_erase_result['scope']['left_account_ids'] ?? array()));
    $privacy_erase_body .= ($privacy_erase_said !== '') ? '
            <div class="alert theme-warning">' . h($privacy_erase_said) . '</div>' : '';
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    $privacy_erase_said = pg_privacy_old_left_text($privacy_erase_result['found']['old']['left'] ?? 0);
    $privacy_erase_body .= ($privacy_erase_said !== '') ? '
            <div class="alert theme-warning">' . h($privacy_erase_said) . '</div>' : '';

    foreach ($privacy_erase_result['tables'] as $privacy_erase_table => $privacy_erase_done_table) {
        // What a kept section replaces, by the inventory's categories.
        $privacy_erase_words = pg_privacy_erase_section_words($privacy_erase_table, $privacy_erase_tables[$privacy_erase_table], $privacy_erase_inventory, $privacy_erase_categories, 'lang');

        $privacy_erase_rows[$privacy_erase_done_table['action']] .= '
                        <tr>
                            <td>' . h($privacy_erase_labels[$privacy_erase_table] ?? $privacy_erase_table)
                                . (($privacy_erase_words !== '') ? '<div class="pg-text-meta">' . h($privacy_erase_words) . '</div>' : '') . '</td>
                            <td class="text-end">' . pg_format_number((int) $privacy_erase_done_table['rows'], 0) . '</td>
                        </tr>';
    }

    foreach (array(
        'delete'    => $privacy_erase_done ? lang('Deleted') : lang('Will be deleted'),
        'anonymise' => $privacy_erase_done ? lang('Kept with personal fields replaced') : lang('Will be kept with personal fields replaced'),
    ) as $privacy_erase_action => $privacy_erase_title) {
        if ($privacy_erase_rows[$privacy_erase_action] === '') {
            continue;
        }

        // What happens to the threads under the submissions.
        $privacy_erase_said = array_values(array_filter(array($privacy_erase_threads[($privacy_erase_action === 'delete') ? 'gone' : 'kept']), 'strlen'));

        $privacy_erase_body .= '
            <div class="card overflow-hidden mb-12">
                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                    <span>' . h($privacy_erase_title) . '</span>
                </div>
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover mb-0 pg-card-table pg-card-table-fit">
                        <thead>
                            <tr>
                                <th>' . h(lang('Section')) . '</th>
                                <th class="text-end">' . h(lang('Records')) . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $privacy_erase_rows[$privacy_erase_action] . '
                        </tbody>
                    </table>
                </div>' . ($privacy_erase_said ? '
                <div class="card-body pg-text-meta">' . implode('<br>', array_map('h', $privacy_erase_said)) . '</div>' : '') . '
            </div>';
    }

    // What the erasure leaves for the reader to finish: first once it has run.
    $privacy_erase_left = pg_privacy_names_left_card($privacy_erase_result, (int) $user['role'], $privacy_erase_done);
    $privacy_erase_body = $privacy_erase_done ? $privacy_erase_left . $privacy_erase_body : $privacy_erase_body . $privacy_erase_left;
    $privacy_erase_body .= pg_privacy_gift_card($privacy_erase_result['gifts'], $privacy_erase_done ? 'done' : 'tick', 'privacy_erase_form');
    $privacy_erase_body .= pg_privacy_place_card($privacy_erase_result['places'], $privacy_erase_done ? 'done' : 'erase', 'privacy_erase_form');
    $privacy_erase_body .= pg_privacy_erase_bookings_card($privacy_erase_result['bookings'], $privacy_erase_done);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_public_addresses.php');
    $privacy_erase_body .= pg_privacy_coming_card($privacy_erase_result['coming'], $privacy_erase_done);
    $privacy_erase_body .= pg_privacy_erase_wtables_card($privacy_erase_result['wtables'], $privacy_erase_done);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_ws_records.php');
    $privacy_erase_body .= pg_privacy_ws_places_card($privacy_erase_result['ws_places']);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_forms.php');
    $privacy_erase_body .= pg_privacy_unsure_forms_card($privacy_erase_result['unsure_forms'], $privacy_erase_done ? 'erased' : 'erase', time());

    // Who was found, and the erasure itself once the dry run has been read.
    $privacy_erase_found = $privacy_erase_result['found'];
    $privacy_erase_people = '';

    foreach ($privacy_erase_found['users'] as $privacy_erase_user) {
        $privacy_erase_people .= '
                        <li class="mb-1"><i class="bi bi-person me-1" aria-hidden="true"></i>' . h($privacy_erase_user['user_username']) . ' <span class="fg-secondary small">' . h(pg_user_role_name($privacy_erase_user['user_role'])) . '</span></li>';
    }

    foreach ($privacy_erase_found['contacts'] as $privacy_erase_contact) {
        $privacy_erase_name = pg_contact_heading_name($privacy_erase_contact);

        $privacy_erase_people .= '
                        <li class="mb-1"><i class="bi bi-person-vcard me-1" aria-hidden="true"></i>' . h(($privacy_erase_name !== '') ? $privacy_erase_name : '#' . (int) $privacy_erase_contact['id']) . ' <span class="fg-secondary small">' . h(lang('Contact')) . '</span></li>';
    }

    $privacy_erase_emails = '';

    foreach ($privacy_erase_found['person']['emails'] as $privacy_erase_email) {
        $privacy_erase_emails .= '<div class="text-break">' . h($privacy_erase_email) . '</div>';
    }

    $privacy_erase_actors = '';

    foreach ((isset($privacy_erase_found['person']['actors']) ? $privacy_erase_found['person']['actors'] : array()) as $privacy_erase_actor) {
        $privacy_erase_actors .= '<div class="text-break">' . h($privacy_erase_actor) . '</div>';
    }

    $privacy_erase_hidden = pg_privacy_people_hidden($privacy_erase_input);

    foreach (array_diff_key($privacy_erase_input, array('people' => 1, 'address_only' => 1, 'number_only' => 1, 'former_only' => 1)) as $privacy_erase_key => $privacy_erase_value) {
        $privacy_erase_hidden .= '<input type="hidden" name="' . h($privacy_erase_key) . '" value="' . h((string) $privacy_erase_value) . '">';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_webhook_queue.php');
    $privacy_erase_form = '
                        <form id="privacy_erase_form" action="privacy_erase.php" method="post" class="disable_shortcut">
                            ' . get_token_field() . $privacy_erase_hidden . '
                            <input type="hidden" name="erase" value="1">
                            ' . ($privacy_erase_done ? '' : pg_privacy_webhook_not_told_html()) . '
                            <div class="d-flex align-items-start gap-3 mb-5">
                                <input type="checkbox" class="pg-checkbox mt-1" id="confirm" name="confirm" value="1" required>
                                <label class="pg-text-2" for="confirm">' . h(lang('I understand that the erasure cannot be undone.')) . '</label>
                            </div>
                            <button type="submit" class="pg-button pg-button-danger" data-confirm-content="' . h(lang('WARNING: This person\'s data will be erased for good.')) . '"><i class="bi bi-person-x" aria-hidden="true"></i>' . h(($privacy_erase_begun !== null) ? lang('Finish the erasure') : lang('Erase')) . '</button>
                        </form>
                        <p class="small fg-secondary mt-5 mb-0">' . h(lang('Orders and invoices are kept for the legal retention period without the person\'s name, address and contact details. The erasure is recorded in the audit trail without them.')) . ' ' . h(lang('When records of a shared e-mail address or phone number stay behind, after an erasure or after a contact that had it is deleted, merged or changed, the audit trail keeps a mark made from it, not the address or number itself, so that later requests ask again whose they are.')) . (empty($privacy_erase_result['scope']['ws_conversations']) ? '' : ' ' . h(pg_privacy_ws_conversations_line())) . '</p>
                        <form action="privacy_export.php" method="post" class="disable_shortcut mt-5">
                            ' . get_token_field() . $privacy_erase_hidden . '
                            <button type="submit" class="pg-button pg-button-quiet pg-button-sm"><i class="bi bi-download" aria-hidden="true"></i>' . h(lang('Export this person\'s data')) . '</button>
                        </form>';

    $privacy_erase_side = $privacy_erase_done ? '' : '
            <div class="position-sticky" style="top:3.3rem;">
                <div class="card mb-12">
                    <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                        <span>' . h(lang('Who this is about')) . '</span>
                    </div>
                    <div class="card-body">
                        <div class="small fg-secondary">' . h(lang('E-mail Address')) . '</div>
                        <div class="mb-5">' . (($privacy_erase_emails !== '') ? $privacy_erase_emails : '<span class="fg-secondary">' . h(lang('None')) . '</span>') . '</div>
                        ' . (($privacy_erase_actors !== '') ? '<div class="small fg-secondary">' . h(lang('Fediverse account')) . '</div><div class="mb-5">' . $privacy_erase_actors . '</div>' : '') . '
                        ' . (($privacy_erase_people !== '') ? '<ul class="list-unstyled mb-5">' . $privacy_erase_people . '</ul>' : '') . '
                        ' . $privacy_erase_form . '
                    </div>
                </div>
            </div>';
}

$privacy_erase_works = pg_privacy_erase_left_works();
$privacy_erase_address = ($privacy_erase_begun !== null) ? '<input type="hidden" name="unfinished" value="' . h($privacy_erase_begun->id) . '">' : '';
$privacy_erase_search = '
            <div class="card mb-12">
                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                    <span>' . h(lang('Find a person')) . '</span>
                </div>
                <div class="card-body">
                    <form action="privacy_erase.php" method="post" class="disable_shortcut row g-3 align-items-end">
                        ' . get_token_field() . $privacy_erase_address . '
                        <div class="col-12 md:col-6">
                            <label for="email" class="form-label">' . h(lang('E-mail Address')) . '</label>
                            ' . $liveform->output_field(array('type' => 'email', 'id' => 'email', 'name' => 'email', 'class' => 'form-control', 'maxlength' => '254', 'autocomplete' => 'off')) . '
                        </div>
                        <div class="col-12">
                            <label for="fediverse" class="form-label">' . h(lang('Fediverse account')) . '</label>
                            ' . $liveform->output_field(array('type' => 'url', 'id' => 'fediverse', 'name' => 'fediverse', 'class' => 'form-control', 'maxlength' => '255', 'autocomplete' => 'off', 'spellcheck' => 'false', 'placeholder' => 'https://mastodon.example/users/name')) . '
                        </div>
                        <div class="col-12 md:col-auto">
                            <button type="submit" class="pg-button pg-button-fill"><i class="bi bi-search" aria-hidden="true"></i>' . h(lang('Find')) . '</button>
                        </div>
                        <div class="col-12 small fg-secondary">' . h(lang('Nothing is changed until the erasure is confirmed: first the screen lists what will be deleted and what will be kept with the personal fields replaced.')) . '</div>
                    </form>
                </div>
            </div>';

echo
pg_page_shell(array(
        'title'               => lang('Personal data erasure'),
        'extra classes'       => 'contact pg-measure-edit',
        'icon'                => 'contact',
        'heading'             => lang('Personal data erasure'),
        'heading_description' => lang('Erase one person who asked for it: their account and contact go; orders, invoices and submissions other people answered stay without their personal fields.'),
        'cancel'              => true,
    )) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->output_notices() . '
        </div>
        <div class="col-12 lg:col-8 2xl:col-9 order-1">
            ' . $privacy_erase_search . $privacy_erase_people_card . '
            ' . $privacy_erase_body . '
            ' . pg_privacy_erase_left_card(($privacy_erase_begun !== null) ? array_diff_key($privacy_erase_works, array($privacy_erase_begun->id => 0)) : $privacy_erase_works) . '
        </div>
        <div class="col-12 lg:col-4 2xl:col-3 order-2">
            ' . $privacy_erase_side . '
        </div>
    </div>
</main>
' .
output_footer();

$liveform->remove_form();
