<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the screen of an action asks before it is done, said on
 * the card of a proposed change that does the same: a campaign released, a
 * flow run, an e-mail or a product question answered, a cart quote's link
 * ended, a page put on the site or taken off it, and what goes with a
 * deletion. Each sentence is the screen's own where it has one. Loaded by
 * change_card_warning.php.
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
 * The sentences of one waiting change, for a reader who sees its values.
 *
 * @param array  $viewer
 * @param string $type
 * @param string $action
 * @param int    $id     0 for a record an earlier step makes
 * @param array  $values field => new value
 * @return string '' for none
 */
function ws_change_screen_warning($viewer, $type, $action, $id, $values)
{
    $id = (int) $id;

    if (($type === 'mail_reply') && ($action === 'create')) {
        return !empty($values['send']) ? lang('E-mails the customer') . '. ' . lang('An e-mail that was sent is not taken back.') : '';
    }

    if (($type === 'task') && in_array($action, array('create', 'update'), true)) {
        return ws_change_task_away($viewer, $id, $values);
    }

    if ($id <= 0) {
        return '';
    }

    if ($action === 'delete') {
        return ws_change_delete_takes($viewer, $type, $id);
    }

    if ($action !== 'update') {
        return '';
    }

    switch ($type) {
        case 'campaign':
            $campaign = db_item("SELECT id, type, status, start_time FROM email_campaigns WHERE id = '" . $id . "'");

            return is_array($campaign) ? ws_change_campaign_goes($campaign, $values,
                (int) db_value("SELECT COUNT(*) FROM email_recipients WHERE email_campaign_id = '" . $id . "' AND complete = '0'"), email_campaign_job_enabled(), time()) : '';

        case 'flow_state':
            return !empty($values['run']) ? ws_change_flow_run_asks(ws_flow($id)) : '';

        case 'comment':
            return ws_change_comment_mails($viewer, $id, $values) ? lang('Who asked is e-mailed the answer.') . ' ' . lang('An e-mail that was sent is not taken back.') : '';

        case 'cart_quote':
            return (($values['status'] ?? '') === 'cancelled') ? lang('The link of this cart quote stops working. This cannot be undone.') : '';

        case 'page_publish':
            return ws_change_page_moves($id, !empty($values['published']));

        case 'product_attribute':
            return ws_change_options_leave($id, (array) ($values['remove_options'] ?? array()));
    }

    return '';
}

/**
 * When a campaign's e-mails go out and to how many, for a change that
 * releases it or moves the time of one that is released. Pure but for lang().
 *
 * @param array $campaign email_campaigns row: type, status, start_time
 * @param array $values
 * @param int   $waiting  recipients it has not been sent to
 * @param bool  $job_on   the site sends its campaigns by itself
 * @param int   $now
 * @return string '' for a change that sends nothing
 */
function ws_change_campaign_goes($campaign, $values, $waiting, $job_on, $now)
{
    $was = (string) $campaign['status'];
    $becomes = (string) ($values['status'] ?? $was);

    if (($becomes !== 'ready') || ($was === 'complete') || (!isset($values['status']) && !array_key_exists('send_at', $values))) {
        return '';
    }

    if ((int) $waiting <= 0) {
        return lang('No recipient of this campaign waits for it, so nobody is e-mailed.');
    }

    if (!$job_on) {
        return lang('This site does not send campaigns by itself: nobody is e-mailed until Send Campaign is pressed on Edit Campaign.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_campaigns.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');
    $start = (string) ($values['send_at'] ?? $campaign['start_time']);

    if ((string) $campaign['type'] === 'manual') {
        $start = pg_email_campaign_released_start($start, $was, $becomes, $now);
    }

    $at = pg_messages_campaign_start_time($start);
    $suffix = ((int) $waiting === 1) ? '' : 's';
    $said = ($at > (int) $now)
        ? lang(array('string' => 'The campaign is e-mailed to {var:1} recipient{suffix:1} from {var:2} on.', 'vars' => array((int) $waiting, pg_short_time_text($at)), 'suffix' => $suffix))
        : lang(array('string' => 'The campaign is e-mailed to {var:1} recipient{suffix:1} right away.', 'vars' => array((int) $waiting), 'suffix' => $suffix));

    return $said . ' ' . lang('An e-mail that was sent is not taken back.');
}

/**
 * The question the canvas asks before Run.
 *
 * @param array|null $flow ws_flows row
 * @return string
 */
function ws_change_flow_run_asks($flow)
{
    $version = $flow ? ws_flow_version((int) $flow['version_id']) : null;

    return $version ? lang(array('string' => 'Run “{var:1}” now? Version {var:2} starts at once in the name of the owner of the flow.', 'vars' => array((string) $flow['name'], (int) $version['n']))) : '';
}

/**
 * Whether a change of a product question e-mails who asked it: its first
 * answer does, and so does publishing a question that has one
 * (ws_change_write_comment()).
 *
 * @param array $viewer
 * @param int   $id
 * @param array $values
 * @return bool
 */
function ws_change_comment_mails($viewer, $id, $values)
{
    if (!pg_product_questions_ready()) {
        return false;
    }

    $question = db_item("SELECT published, created_user_id FROM comments WHERE id = '" . (int) $id . "' AND kind = 'question'");

    if (!is_array($question)) {
        return false;
    }

    $publishes = !empty($values['published']) && ((int) $question['published'] !== 1);
    $question['published'] = (string) (int) ($values['published'] ?? $question['published']);
    $answer = db_item("SELECT published, created_user_id FROM comments WHERE answer_of = '" . (int) $id . "' AND kind = 'answer' ORDER BY published DESC, id DESC LIMIT 1");

    if (!is_array($answer)) {
        $answer = (pg_product_question_answer_text($values['reply'] ?? '') !== '') ? array('published' => '1', 'created_user_id' => (int) $viewer['id']) : null;
    } elseif (!$publishes) {
        return false;
    }

    return pg_product_question_answer_mail_due($question, $answer, (string) db_value("SELECT user_email FROM user WHERE user_id = '" . (int) $question['created_user_id'] . "'"));
}

/**
 * What a page's move onto the site or off it does beside the move.
 *
 * @param int  $id
 * @param bool $on
 * @return string
 */
function ws_change_page_moves($id, $on)
{
    $page = db_item("SELECT page_name, page_folder FROM page WHERE page_id = '" . (int) $id . "'");

    if (!is_array($page)) {
        return '';
    }

    if ($on) {
        return (string) pg_page_draft_folder_said((int) $id, (string) $page['page_name'])['note'];
    }

    return pg_page_is_draft((int) $page['page_folder']) ? '' : lang(array(
        'string' => '"{var:1}" will be taken off the site and kept in the private Drafts folder. Visitors will not be able to open it; administrators will.',
        'vars'   => (string) $page['page_name'],
    ));
}

/**
 * What Save asks on Edit Product Attribute when options products have are
 * removed.
 *
 * @param int      $id
 * @param string[] $lines remove_options of the change
 * @return string '' where no product has one of them
 */
function ws_change_options_leave($id, $lines)
{
    if (!$lines) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_attribute_form.php');
    $removed = ws_ai_store_attribute_removals($lines, (array) db_items("SELECT id, label FROM product_attribute_options WHERE product_attribute_id = '" . (int) $id . "'"));
    $products = (is_array($removed) && $removed)
        ? (int) db_value("SELECT COUNT(DISTINCT product_id) FROM products_attributes_xref WHERE attribute_id = '" . (int) $id . "' AND option_id IN (" . implode(',', array_map('intval', $removed)) . ")") : 0;

    if ($products <= 0) {
        return '';
    }

    return str_replace('{count}', (string) $products, pg_product_attribute_form_removed_text((string) pg_product_attribute_setting((int) $id)['role']));
}

/**
 * Who is away on the days of the work a change gives them, as the task's
 * window says before it saves that.
 *
 * @param array $viewer
 * @param int   $id     0 for a new task
 * @param array $values
 * @return string
 */
function ws_change_task_away($viewer, $id, $values)
{
    if (!array_intersect_key((array) $values, array_flip(array('assignees', 'start_date', 'due_date', 'estimate_minutes', 'department_id')))) {
        return '';
    }

    $task = ($id > 0) ? ws_task($id) : array('id' => 0, 'status' => 'todo');

    if (!$task) {
        return '';
    }

    foreach (array('start_date', 'due_date') as $name) {
        $task[$name] = array_key_exists($name, $values) ? (ws_date_or_null($values[$name]) ?: null) : ($task[$name] ?? null);
    }

    foreach (array('estimate_minutes', 'department_id', 'status', 'title') as $name) {
        $task[$name] = $values[$name] ?? ($task[$name] ?? '');
    }

    return ws_task_handover_away(ws_task_handover($viewer, $task, (array) ($values['assignees'] ?? (($id > 0) ? ws_task_assignee_ids($id) : array()))));
}

/**
 * What goes with a deleted record or stops for want of it, as the question of
 * its own screen counts it; '' where nothing does.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $id
 * @return string
 */
function ws_change_delete_takes($viewer, $type, $id)
{
    $say = function ($sentences) {
        return implode(' ', array_map('lang', $sentences));
    };

    switch ($type) {
        case 'shipping_zone':
            require_once(PG_FUNCTIONS_DIR . '/includes/forms/zone_form.php');
            $counts = pg_zone_form_delete_counts($id);

            return array_filter($counts) ? $say(pg_zone_form_delete_confirm(...$counts)) : '';

        case 'shipping_method':
            require_once(PG_FUNCTIONS_DIR . '/includes/forms/shipping_method_form.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/zone_without_method.php');
            $counts = pg_shipping_method_form_delete_counts($id);

            return trim((array_filter($counts) ? $say(pg_shipping_method_form_delete_confirm(...$counts)) : '')
                . ' ' . pg_zone_left_text(pg_zone_left_names(pg_zone_unserved(), pg_zone_unserved($id))));

        case 'country':
            require_once(PG_FUNCTIONS_DIR . '/includes/forms/country_form.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/forms/zone_form.php');

            return $say(pg_country_form_delete_confirm(...pg_zone_form_member_delete_counts('country', $id)));

        case 'state':
            require_once(PG_FUNCTIONS_DIR . '/includes/forms/state_form.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/forms/zone_form.php');
            $country = (int) db_value("SELECT country_id FROM states WHERE id = '" . (int) $id . "'");
            $addresses = (int) pg_state_form_delete_counts($id)[0];
            $sentences = pg_state_form_delete_confirm($addresses, pg_store_state_zone_effect($id, $country), pg_store_country_name($country));

            return (($addresses > 0) || (count($sentences) > 1)) ? $say($sentences) : '';

        case 'product_attribute':
            require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_attribute_form.php');
            $counts = pg_product_attribute_form_delete_counts($id);

            return array_filter($counts) ? $say(pg_product_attribute_form_delete_confirm(...$counts)) : '';

        case 'contact_group':
            $offers = pg_contact_group_offer_names($id);

            if (!$offers) {
                return '';
            }

            // The offers are the shop's, the group is not.
            return ws_change_warning_names($viewer, 'offer', 0) ? $say(pg_contact_group_delete_offer_sentences($offers))
                : lang('Offers apply to this contact group, and will apply to nobody once it is deleted.');

        case 'page':
        case 'page_new':
            require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
            $flows = pg_explorer_page_mail_flows(null, array($id), $viewer);

            if (!$flows || empty($viewer['read_by_others'])) {
                return pg_explorer_page_mail_flows_text($flows, false);
            }

            return lang('A live flow sends this page as an e-mail. Once the page is deleted for good, that e-mail is no longer sent.');
    }

    return '';
}
