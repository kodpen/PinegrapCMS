<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The overdue reminders of one line of an opening balance: the card under the
 * line on its own screen (erp_opening_lines_form.php), where they are put off
 * and resumed as on an invoice, and the crossed bell in the list of lines.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * Until when the reminders of these lines are put off.
 *
 * @param int[] $line_ids
 * @param int   $now
 * @return array  line id => timestamp, of those that are
 */
function erp_opening_lines_snoozed(array $line_ids, $now)
{
    if (!$line_ids || !erp_overdue_lines_ready()) {
        return array();
    }

    return array_map('intval', array_column((array) db_items("SELECT id, overdue_snoozed_until FROM erp_account_transactions
        WHERE id IN (" . implode(',', array_map('intval', $line_ids)) . ") AND overdue_snoozed_until > '" . (int) $now . "'"), 'overdue_snoozed_until', 'id'));
}

/**
 * The crossed bell of a line whose reminders are put off, as the Invoices
 * list draws it.
 *
 * @param int $until  0 for none
 * @return string  HTML
 */
function erp_opening_line_bell_html($until)
{
    if ((int) $until <= 0) {
        return '';
    }

    $text = lang(array('string' => 'Reminders put off until {var:1}', 'vars' => prepare_form_data_for_output(date('Y-m-d', (int) $until), 'date')));

    return ' <i class="bi bi-bell-slash fg-secondary" aria-hidden="true" title="' . h($text) . '"></i><span class="visually-hidden">' . h($text) . '</span>';
}

/**
 * Puts the reminders of the line off, or lets them resume, as the card was
 * posted. The caller has checked the token and the write right.
 *
 * @param int   $account_id
 * @param array $line    erp_overdue_line()
 * @param array $posted  erp_action and snooze_until
 * @return array  ['error' => plain text, 'notice' => plain text]
 */
function erp_opening_line_reminder_act($account_id, array $line, array $posted)
{
    $line_id = (int) $line['opening_txn_id'];
    $number = (string) $line['full_number'];
    $user = $_SESSION['sessionusername'] ?? '';

    if (($posted['erp_action'] ?? '') === 'unsnooze') {
        $done = erp_overdue_line_snooze($account_id, $line_id, '');

        if (!$done['success']) {
            return array('error' => $done['error'], 'notice' => '');
        }

        log_activity(lang(array('string' => 'erp overdue reminders for ({var:1}) were resumed', 'vars' => $number)), $user);

        return array('error' => '', 'notice' => lang('The reminders for this line will resume.'));
    }

    // The field is typed in the site's date format; the module wants Y-m-d.
    $typed = is_scalar($posted['snooze_until'] ?? null) ? trim((string) $posted['snooze_until']) : '';
    $done = (($typed !== '') && validate_date($typed))
        ? erp_overdue_line_snooze($account_id, $line_id, prepare_form_data_for_input($typed, 'date'))
        : array('success' => false, 'error' => lang('Please enter a valid date.'), 'until' => 0);

    if (!$done['success']) {
        return array('error' => $done['error'], 'notice' => '');
    }

    log_activity(lang(array('string' => 'erp overdue reminders for ({var:1}) were put off until {var:2}', 'vars' => array($number, date('Y-m-d', $done['until'])))), $user);

    return array('error' => '', 'notice' => lang(array('string' => 'The reminders for this line are put off until {var:1}.', 'vars' => prepare_form_data_for_output(date('Y-m-d', $done['until']), 'date'))));
}

/**
 * Where the line stands with the reminders, in sentences.
 *
 * @param array $state        erp_overdue_invoice_state() of the line
 * @param bool  $passed       the run does not write to its customer
 *                            (erp_overdue_lines_passed())
 * @param int   $sms_queued   erp_overdue_sms_queued_at()
 * @return string[]  plain text
 */
function erp_opening_line_reminder_texts(array $state, $passed, $sms_queued)
{
    $day = function ($stamp) {
        return prepare_form_data_for_output(date('Y-m-d', (int) $stamp), 'date');
    };
    $say = function ($text, $vars) {
        return lang(array('string' => $text, 'vars' => $vars));
    };
    $late = array($state['days'], $state['threshold']);
    $texts = array();
    $phase = (string) $state['phase'];

    if ($phase === 'not_due') {
        $texts[] = lang('Not yet due.');
    } elseif ($phase === 'below') {
        $texts[] = $say('{var:1} day(s) overdue; the reminder threshold for this account is {var:2} days. It will be announced once it passes.', $late);
    } elseif ($phase === 'pending') {
        $texts[] = $say('{var:1} day(s) overdue, past the {var:2}-day threshold. It will be announced in the next digest.', $late);
    } elseif ($phase === 'pending_second') {
        $texts[] = $say('Announced on {var:1}. A month past the threshold and still open: the next digest lists it a second and last time.', $day($state['notified_at']));
    } elseif ($phase === 'snoozed') {
        $texts[] = $say('Put off: left out of the digests until {var:1}.', $day($state['snoozed_until']));
    } elseif (($phase === 'covered') && !$state['covered_by']) {
        $texts[] = $say('{var:1} day(s) overdue, past the {var:2}-day threshold. No reminder goes out: the unallocated money on the account covers it.', $late);
    } elseif ($phase === 'covered') {
        $texts[] = $say(($state['money_used'] > 0)
            ? '{var:1} day(s) overdue, past the {var:2}-day threshold. No reminder goes out: the unallocated money on the account and what you owe it on due purchase invoices cover it.'
            : '{var:1} day(s) overdue, past the {var:2}-day threshold. No reminder goes out: what you owe this account on due purchase invoices covers it.', $late);
    } elseif (($phase === 'off') && !erp_overdue_notify_enabled()) {
        $texts[] = lang('Reminders are switched off in Site Settings › Accounting › Reminders and notices.');
    }

    if (($state['notified_at'] > 0) && ($phase !== 'pending_second')) {
        $texts[] = $say('Announced on {var:1}.', $day($state['notified_at']));
    }

    if ($state['second_notified_at'] > 0) {
        $texts[] = $say('Announced a second and last time on {var:1}. From now on it only counts in the total.', $day($state['second_notified_at']));
    }

    if ($state['customer_notified_at'] > 0) {
        $texts[] = $say('The customer was e-mailed on {var:1}.', $day($state['customer_notified_at']));
    } elseif ($phase !== 'off') {
        if ($passed && ($state['days'] > 0)) {
            $texts[] = lang('From the opening balance and late before the reminders read it: the site does not write to the customer about it by itself.');
        } elseif (defined('ERP_OVERDUE_NOTIFY_CUSTOMER') && ERP_OVERDUE_NOTIFY_CUSTOMER) {
            if (!$state['customer_wanted']) {
                $texts[] = lang('This account does not receive reminder e-mails.');
            } elseif ($state['customer_address'] === '') {
                $texts[] = lang('The account has no e-mail address, so the customer cannot be written to.');
            }
        }
    }

    if ((int) $sms_queued > 0) {
        $texts[] = $say('A reminder text message to the customer was queued on {var:1}.', $day($sms_queued));
    }

    return $texts;
}

/**
 * The reminders' card of a line, with its own forms. The line's screen is for
 * who may write, so the card asks no right.
 *
 * @param array  $line    erp_overdue_line()
 * @param string $action  the screen's own address
 * @param string $typed   the date as it was typed, '' to propose one
 * @param string $error   what was wrong with it, plain text
 * @return string  HTML, '' while there is nothing to say of the line
 */
function erp_opening_line_reminder_card(array $line, $action, $typed = '', $error = '')
{
    $now = time();
    $state = erp_overdue_invoice_state($line, $now);

    if (($state['phase'] === 'off') && ($state['notified_at'] <= 0) && ($state['snoozed_until'] <= 0)) {
        return '';
    }

    $passed = erp_overdue_lines_passed(array($line), erp_overdue_lines_since($now));
    $said = '';

    foreach (erp_opening_line_reminder_texts($state, !empty($passed[0]['customer_passed']),
        erp_overdue_sms_queued_at((int) $line['account_id'], $state['notified_at'], $state['second_notified_at'])) as $text) {
        $said .= '<div>' . h($text) . '</div>';
    }

    $forms = '';
    $form = function ($what) use ($action) {
        return '
                            <form action="' . h($action) . '" method="post">
                                ' . get_token_field() . '
                                <input type="hidden" name="erp_action" value="' . $what . '" />';
    };

    // Offered while the reminders have anything left to say, as on an invoice.
    if (($state['phase'] !== 'off') && (($state['second_notified_at'] === 0) || ($state['phase'] === 'snoozed'))) {
        $wrong = erp_openings_box_error('snooze_until', $error);
        $until = ($state['snoozed_until'] > $now) ? date('Y-m-d', $state['snoozed_until']) : date('Y-m-d', strtotime('+14 days', $now));
        $forms = $form('snooze') . '
                                <label for="snooze_until" class="form-label">' . lang('Put the reminders off until') . '</label>
                                <div class="d-flex gap-3">
                                    <input type="text" class="form-control' . $wrong['class'] . '" id="snooze_until" name="snooze_until" data-pg-date value="' . h(($typed !== '') ? $typed : prepare_form_data_for_output($until, 'date')) . '" maxlength="10" autocomplete="off"' . $wrong['attributes'] . ' />
                                    <button type="submit" class="pg-button pg-button-quiet flex-shrink-0"><i class="bi bi-bell-slash" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Put off') . '</span></button>
                                </div>
                                ' . $wrong['line'] . '
                            </form>';
    }

    if ($state['phase'] === 'snoozed') {
        $forms .= $form('unsnooze') . '
                                <button type="submit" class="pg-button pg-button-quiet mt-3"><i class="bi bi-bell" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Let the reminders resume') . '</span></button>
                            </form>';
    }

    return '
                <div class="card pg-card my-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Overdue reminders') . '</h2>
                    <div class="card-body">
                        <div class="row g-5">
                            <div class="col-12 lg:col-7">' . $said . '</div>
                            <div class="col-12 lg:col-5">' . $forms . '</div>
                        </div>
                        <div class="form-text">' . lang('The digest goes to the panel bell, by e-mail and to subscribed devices as set in Site Settings › Accounting › Reminders and notices. A document is announced when it passes the threshold and once more a month later; putting it off keeps it out of the digests until the date you choose.') . '</div>
                    </div>
                </div>';
}
