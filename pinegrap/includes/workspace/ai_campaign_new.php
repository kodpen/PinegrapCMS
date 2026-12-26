<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a new plain-text campaign an assistant proposes: what the kind
 * campaign (ai_campaign_kinds.php) takes for one, its check and its writer,
 * through the functions POST /campaigns calls
 * (includes/fn/email_campaign_create.php). It is kept paused, so making one
 * sends nothing.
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
 * What a new campaign takes beside its own fields, and what is said of it.
 * Pure but for lang().
 *
 * @return array create (fields), guide
 */
function ws_ai_cn_campaign_kind()
{
    return array(
        'create' => array(
            'contact_group_ids'          => array('ids', 'contact_group', lang('Contact Groups'), ''),
            'excluded_contact_group_ids' => array('ids', 'contact_group', lang('Excluded contact groups'), ''),
            'email_address'              => array('email', 100, lang('Also send message to the following e-mail address'), ''),
        ),
        'guide'  => 'A new one is plain text, goes to the addresses of contact_group_ids less those of excluded_contact_group_ids, plus email_address, and needs subject, body, from_email, purpose (commercial skips contacts who opted out) and a recipient; it is kept paused, so leave status out: making it ready is a change of its own; the people of a group filled by rules are picked when it is sent, so their count now is an estimate',
    );
}

/**
 * A new campaign checked as POST /campaigns checks it.
 *
 * @param array $viewer
 * @param array $values
 * @return array pg_email_campaign_text_check()
 */
function ws_ai_cn_campaign_read($viewer, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_create.php');

    $start = ws_ai_campaign_columns(array('send_at' => (string) ($values['send_at'] ?? '')))['start_time'];
    $checked = pg_email_campaign_text_check($viewer, array('start_time' => $start) + (array) $values);

    if (isset($values['status'])) {
        $checked['error'] = lang('A new campaign is kept paused. Make it ready in a change of its own.');
    }

    // Refused when it is proposed, not first when somebody applies it.
    if (($checked['error'] === '') && (pg_email_campaign_recipient_count($viewer, $checked) === 0)) {
        $checked['error'] = lang('The contact groups chosen hold no address this campaign may go to.');
    }

    return $checked;
}

/**
 * Contact groups by their names, a group gone since by its number.
 *
 * @param array $ids
 * @return string
 */
function ws_ai_cn_group_names($ids)
{
    $ids = array_values(array_filter(array_map('intval', (array) $ids)));

    return empty($ids) ? '' : ws_ai_setting_names($ids, (array) db_items("SELECT id, name FROM contact_groups WHERE id IN (" . implode(',', $ids) . ") ORDER BY name"));
}

/**
 * Whether a person reaches every one of the contact groups: the contacts
 * right, and below the manager role the groups given to them.
 *
 * @param array $viewer
 * @param array $ids
 * @return bool
 */
function ws_ai_cn_groups_reached($viewer, $ids)
{
    foreach (array_filter(array_map('intval', (array) $ids)) as $id) {
        if (empty($viewer['contacts']) || !validate_contact_group_access($viewer, $id)) {
            return false;
        }
    }

    return true;
}

/**
 * What stands for contact groups the reader does not reach: neither their
 * names, their numbers nor how many they are.
 *
 * @return string
 */
function ws_ai_cn_groups_hidden()
{
    return lang('Contact groups you do not have access to');
}

/**
 * The contact groups of a card as one reader sees them.
 *
 * @param array     $viewer
 * @param array|int $ids    a list, or the one id
 * @return string
 */
function ws_ai_cn_groups_show($viewer, $ids)
{
    if (!array_filter((array) $ids)) {
        return lang('(empty)');
    }

    return ws_ai_cn_groups_reached($viewer, $ids) ? ws_ai_cn_group_names($ids) : ws_ai_cn_groups_hidden();
}

/**
 * The card's line that says how many addresses a new campaign takes as the
 * contact groups are now. No line for a reader who does not reach every
 * group it names, nor when they could not be counted.
 *
 * @param array $viewer
 * @param array $values the proposal's fields
 * @return array[] one card field, or none
 */
function ws_ai_cn_recipients_row($viewer, $values)
{
    $ids = array_merge((array) ($values['contact_group_ids'] ?? array()), (array) ($values['excluded_contact_group_ids'] ?? array()));

    if (!ws_ai_cn_groups_reached($viewer, $ids)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_create.php');

    $count = pg_email_campaign_recipient_count($viewer, pg_email_campaign_text_check($viewer, (array) $values));

    return ($count === null) ? array() : array(array('name' => 'recipients', 'label' => lang('Recipients'), 'from' => '', 'to' => array_intersect(array_map('intval', $ids), pg_audience_dynamic_group_ids()) ? pg_email_campaign_pick_about($count) . ' · ' . lang('Picked when the campaign is sent') : pg_format_number($count, 0), 'html' => ''));
}

/**
 * The card's line that names the fields a campaign would send as they are
 * written (pg_campaign_unfilled_fields()): those of the texts as the change
 * leaves them. No line when every field is filled.
 *
 * @param array      $values the proposal's fields
 * @param array|null $record type, action, subject, body, format of the
 *                           campaign changed; null for a new one
 * @return array[] one card field, or none
 */
function ws_ai_cn_unfilled_row($values, $record)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_merge_fields.php');

    $lines = array();

    foreach (pg_campaign_unfilled_fields('email', array_intersect_key((array) $values, array('subject' => 1, 'body' => 1)) + (array) $record) as $entry) {
        $line = '^^' . $entry['field'] . '^^ (' . pg_campaign_field_place_name($entry['place']) . ')';

        if (($entry['suggestion'] !== '') && ($entry['suggestion'] !== $entry['field'])) {
            $line .= ' ' . lang(array('string' => 'Did you mean {var:1}?', 'vars' => array('^^' . $entry['suggestion'] . '^^')));
        }

        $lines[$line] = $line;
    }

    return $lines ? array(array('name' => 'unfilled_fields', 'label' => lang('Sent as they are written'), 'from' => '', 'to' => implode(' · ', $lines), 'html' => '')) : array();
}

/**
 * What a card says beside its fields: the recipients of a new campaign that
 * waits, and the fields one that waits, or a change to one, leaves
 * unfilled. Nothing for any other change. The caller has asked whether the
 * reader sees the record.
 *
 * @param array $viewer
 * @param array $row    ws_ai_changes
 * @param array $values the proposal's fields
 * @return array[] card fields
 */
function ws_ai_cn_card_rows($viewer, $row, $values)
{
    if (((string) $row['record_type'] !== 'campaign') || ((string) $row['status'] !== 'pending')) {
        return array();
    }

    if ((string) $row['action'] === 'create') {
        return array_merge(ws_ai_cn_recipients_row($viewer, $values), ws_ai_cn_unfilled_row($values, null));
    }

    // Its words, or its release: not a change of its sender or its time.
    if (((string) $row['action'] !== 'update') || ((($values['status'] ?? '') !== 'ready') && !isset($values['subject']) && !isset($values['body']))) {
        return array();
    }

    $record = ((int) ($row['record_id'] ?? 0) > 0) ? db_item("SELECT type, action, subject, body, format FROM email_campaigns WHERE id = '" . (int) $row['record_id'] . "'") : null;

    return is_array($record) ? ws_ai_cn_unfilled_row($values, $record) : array();
}

/**
 * A new campaign made with its recipients and kept paused, as
 * POST /campaigns makes one (ws_change_write_campaign()).
 *
 * @param array $viewer
 * @param array $values
 * @return array ok, error, id
 */
function ws_ai_cn_campaign_write($viewer, $values)
{
    $checked = ws_ai_cn_campaign_read($viewer, $values);
    $made = ($checked['error'] !== '') ? array('id' => 0, 'error' => $checked['error']) : pg_email_campaign_text_create($viewer, $checked);

    if ($made['error'] !== '') {
        return array('ok' => false, 'error' => $made['error'], 'id' => 0);
    }

    ws_change_log(lang(array('string' => 'Campaign (subject: {var:1}) was created in the Workspace.', 'vars' => array($checked['values']['subject']))));

    return array('ok' => true, 'error' => '', 'id' => (int) $made['id']);
}
