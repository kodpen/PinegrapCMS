<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the card a stored hourly rate is typed on in the panel: a
 * person's own on Edit User, a customer's on Edit Account. A form of its
 * own beside the screen's; the caller asked ws_time_rates_card_may() and checks
 * the form's token. A channel's rates are typed on its "Time spent" card
 * (assets/js/workspace_task_time.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/time_rates.php');

/**
 * Is the card drawn for this person, and its form taken? Loads the ERP and
 * the Workspace only when it is.
 *
 * @param array $user      validate_user()
 * @param int   $person_id whose own rate the card is about, 0 for a customer's
 * @return bool
 */
function ws_time_rates_card_may($user, $person_id = 0)
{
    if (!ws_time_rates_may($user) || !defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    // Somebody who left the team keeps the card while a rate is kept: it
    // still fills a draft of their hours.
    return ws_time_rates_ready() && (((int) $person_id === 0) || ws_is_team_member($person_id)
        || ((int) db_value("SELECT COUNT(*) FROM ws_time_rates WHERE " . ws_time_rates_place_sql('user_id', $person_id)) > 0));
}

/**
 * Keeps what the card sent and says so on it, where the screen opens again.
 *
 * @param string $place     user_id or erp_account_id
 * @param int    $id
 * @param array  $post      time_rate, time_rate_was (user id => as typed), time_rate_person, time_rate_new;
 *                          or time_rate_other (currency codes): the rates kept in them are deleted
 * @param int    $editor_id
 * @return void
 */
function ws_time_rates_card_post($place, $id, $post, $editor_id)
{
    $form = new liveform('time_rates');
    $form->remove_form();

    if (!empty($post['time_rate_other'])) {
        ws_time_rates_other_delete($place, $id, $post['time_rate_other'], erp_base_currency(), $editor_id);
        $form->add_notice(h(lang('The rates in another currency were deleted.')));

        return;
    }

    $typed = is_array($post['time_rate'] ?? null) ? $post['time_rate'] : array();
    $was = is_array($post['time_rate_was'] ?? null) ? $post['time_rate_was'] : array();
    $new_person = is_scalar($post['time_rate_person'] ?? null) ? (int) $post['time_rate_person'] : 0;
    $new_rate = is_scalar($post['time_rate_new'] ?? null) ? trim((string) $post['time_rate_new']) : '';

    if (($place === 'erp_account_id') && ($new_rate !== '') && ($new_person <= 0)) {
        $saved = array('ok' => false, 'error' => lang('Choose the person this rate is for.'), 'field' => null, 'changed' => 0);
    } else {
        if ($new_person > 0) {
            $typed[$new_person] = $new_rate;
        }

        $saved = ws_time_rates_save($place, $id, $typed, $was, erp_base_currency(), $editor_id);
    }

    if ($saved['ok']) {
        $form->add_notice(h(lang('The hourly rates were saved.')));
    } else {
        $form->mark_error('_error', h($saved['error']));
        // What was typed is drawn again, for this record alone.
        $form->assign_field_value('kept', json_encode(array('place' => $place, 'id' => (int) $id, 'rates' => array_filter($typed, 'is_scalar'),
            'person' => $new_person, 'new' => $new_rate)));
    }
}

/**
 * The card.
 *
 * @param string $place   user_id or erp_account_id
 * @param int    $id
 * @param string $action  the screen the form is sent to
 * @param string $send_to
 * @return string HTML
 */
function ws_time_rates_card_html($place, $id, $action, $send_to = '')
{
    $id = (int) $id;
    $currency = erp_base_currency();
    $form = new liveform('time_rates');
    $messages = (string) $form->output_errors() . (string) $form->output_notices();
    $kept = json_decode((string) $form->get_field_value('kept'), true);
    $kept = (is_array($kept) && ($kept['place'] === $place) && ((int) $kept['id'] === $id)) ? $kept : array();
    $form->remove_form();

    $own = ($place === 'user_id');
    $boxes = $own
        ? array(array('id' => $id, 'name' => '', 'value' => array_map(function ($rate) use ($currency) {
            return erp_money_input($rate, $currency);
        }, ws_time_rates_of($place, $id, $currency))[$id] ?? ''))
        : ws_time_rates_boxes($place, $id, $currency);
    $rows = '';

    foreach ($boxes as $box) {
        $label = $own ? lang(array('string' => 'Hourly rate ({var:1})', 'vars' => $currency))
            : (($box['id'] === 0) ? lang(array('string' => 'Everyone ({var:1})', 'vars' => $currency)) : $box['name']);
        $shown = $kept['rates'][$box['id']] ?? $box['value'];
        $rows .= '
                            <div class="col-12 sm:col-6">
                                <label class="pg-field-label" for="time_rate_' . $box['id'] . '">' . h($label) . '</label>
                                <input data-pg-secret type="text" inputmode="decimal" autocomplete="off" class="pg-input" id="time_rate_' . $box['id'] . '" name="time_rate[' . $box['id'] . ']" value="' . h($shown) . '">
                                <input type="hidden" name="time_rate_was[' . $box['id'] . ']" value="' . h($box['value']) . '">
                            </div>';
    }

    // One more person's rate; saved, it has a box of its own above.
    if (!$own) {
        $options = '<option value="">' . h(lang('Choose a person')) . '</option>';

        foreach (ws_team_members() as $member) {
            if (!in_array((int) $member['id'], array_column($boxes, 'id'), true)) {
                $options .= '<option value="' . (int) $member['id'] . '"' . (((int) ($kept['person'] ?? 0) === (int) $member['id']) ? ' selected' : '') . '>' . h($member['name']) . '</option>';
            }
        }

        $rows .= '
                            <div class="col-12 sm:col-6">
                                <label class="pg-field-label" for="time_rate_person">' . h(lang('A rate for one person')) . '</label>
                                <select class="pg-input" id="time_rate_person" name="time_rate_person">' . $options . '</select>
                            </div>
                            <div class="col-12 sm:col-6">
                                <label class="pg-field-label" for="time_rate_new">' . h(lang('Their hourly rate')) . '</label>
                                <input data-pg-secret type="text" inputmode="decimal" autocomplete="off" class="pg-input" id="time_rate_new" name="time_rate_new" value="' . h($kept['new'] ?? '') . '">
                            </div>';
    }

    $keys = get_token_field() . '
                            <input type="hidden" name="id" value="' . $id . '">
                            <input type="hidden" name="step" value="time_rates">
                            <input type="hidden" name="send_to" value="' . h($send_to) . '">';
    $other = ws_time_rates_other($place, $id, $currency);
    $output_other = ($other['text'] === '') ? '' : '
                        <form method="post" action="' . h($action) . '" class="disable_shortcut mt-5" id="time_rates_other" data-pg-confirm="' . h(lang('Delete the rates kept in another currency?')) . '" data-pg-confirm-title="' . h(lang('Delete')) . '" data-pg-confirm-ok="' . h(lang('Delete')) . '">' . $keys . '
                            <input type="hidden" name="time_rate_other" value="' . h(implode(',', $other['currencies'])) . '">
                            <div class="small fg-secondary text-break mb-3" data-pg-secret>' . h($other['text']) . '</div>
                            <button type="submit" class="pg-button pg-button-danger pg-button-sm">' . h(lang('Delete these rates')) . '</button>
                        </form>';

    return '
                <div class="card pg-card my-7" id="time_rates">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . h($own ? lang('Hourly rate') : lang('Hourly rates')) . '</h2>
                    <div class="card-body">
                        ' . $messages . '
                        <p class="small fg-secondary">' . h($own
                            ? lang('Fills an invoice draft made from this person\'s hours when the channel and the customer have no rate. 0 is work that is not charged, an empty box is no rate.')
                            : lang('Fills an invoice draft made from the hours of this customer\'s channels, unless the channel has a rate of its own. 0 is work that is not charged, an empty box is no rate.')) . '</p>
                        <form method="post" action="' . h($action) . '" class="disable_shortcut">' . $keys . '
                            <div class="row g-5">' . $rows . '
                            </div>
                            <button type="submit" class="pg-button pg-button-quiet mt-5">' . h($own ? lang('Save the rate') : lang('Save the rates')) . '</button>
                        </form>' . $output_other . '
                    </div>
                </div>';
}
