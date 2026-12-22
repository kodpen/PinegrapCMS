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
            'email_address'              => array('email', 100, lang('One more address'), ''),
        ),
        'guide'  => 'A new one is plain text, goes to the addresses of contact_group_ids less those of excluded_contact_group_ids, plus email_address, and needs subject, body, from_email, purpose (commercial skips contacts who opted out) and a recipient; it is kept paused, so leave status out: making it ready is a change of its own',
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
