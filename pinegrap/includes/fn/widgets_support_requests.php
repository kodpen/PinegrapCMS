<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The my account widget's support requests (site output, Bootstrap 5.3.8):
 * the signed-in member's requests, each with its signed link to the
 * request's page (support_request.php, support_requests.php), as the
 * section "requests", the flag has_requests and the list account.requests.
 * While the account's address is not proven the rows stand without their
 * links, under one sentence that says where the answers go.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_requests.php');

/**
 * The sentence over the requests of an account whose address is not proven
 * (pure): it names the account's address, masked, when every request was
 * made with it. After a change of address earlier answers went elsewhere.
 *
 * @param string $address the account's
 * @param array  $rows    pg_support_request_account_rows()
 * @return string plain text
 */
function pg_support_request_account_note($address, array $rows)
{
    foreach ($rows as $row) {
        if (!pg_email_address_matches((string) ($row['customer_email'] ?? ''), (string) $address)) {
            return lang('The answers are sent by e-mail to the address each request was made with. They are shown here once the address of your account is confirmed.');
        }
    }

    return lang(array('string' => 'The answers are sent to {var:1}. They are shown here once this address is confirmed.', 'vars' => array(pg_comments_mask_email($address))));
}

/**
 * The My Account requests section: one link per request to its page, or its
 * row alone where the view has no link, which then says that the answer
 * went by e-mail, under the sentence $note
 * (Bootstrap 5.3.8, the site's). Pure; the designer canvas draws its twin
 * (_sdAccountRequestsHtml()).
 *
 * @param array  $view pg_support_request_account_view()
 * @param string $note pg_support_request_account_note(), '' for none
 * @param string $confirm pg_confirm_address_block(), '' for none
 * @return string HTML, '' without requests
 */
function pg_support_request_account_html(array $view, $note = '', $confirm = '')
{
    if (!$view) {
        return '';
    }

    $html = '<div class="list-group pg-sw-requests">'
        . (($note !== '') ? '<div class="list-group-item small text-body-secondary">' . h($note) . $confirm . '</div>' : '');

    foreach ($view as $row) {
        $answer = ($row['last_answer'] !== '') ? lang(array('string' => 'Last answer {var:1}', 'vars' => array($row['last_answer']))) : lang('Not answered yet');
        $linked = ($row['url'] !== '');
        $answer .= (!$linked && ($row['last_answer'] !== '')) ? ' · ' . lang('Answered by e-mail') : '';
        $html .= ($linked ? '<a href="' . h($row['url']) . '" class="list-group-item list-group-item-action' : '<div class="list-group-item') . ' d-flex justify-content-between align-items-center gap-2">'
            . '<span><span class="fw-semibold">' . h($row['subject']) . '</span>'
            . '<span class="d-block small text-body-secondary">' . h($row['number']) . ' · ' . h($answer) . '</span></span>'
            . '<span class="badge text-bg-' . h($row['tone']) . '">' . h($row['label']) . '</span>'
            . ($linked ? '</a>' : '</div>');
    }

    return $html . '</div>';
}

/**
 * The rows of the account.requests list, as pg_sw_list_publish('account')
 * files them: array('account.requests' => array($account_id => rows)).
 * Plain words, escaped once by the pass.
 *
 * @param int   $account_id
 * @param array $view pg_support_request_account_view()
 * @return array
 */
function pg_sw_list_account_request_rows($account_id, array $view)
{
    $rows = array();

    foreach ($view as $row) {
        $rows[] = array(
            '__request_number'      => (string) $row['number'],
            '__request_subject'     => (string) $row['subject'],
            '__request_last_answer' => (string) $row['last_answer'],
            '__request_state'       => (string) $row['state'],
            '__request_state_label' => (string) $row['label'],
            '__request_tone'        => (string) $row['tone'],
            '__request_url'         => (string) $row['url'],
        );
    }

    return array('account.requests' => array((int) $account_id => $rows));
}

/**
 * The requests read for a member in this page request, kept so the list
 * (pg_sw_list_account_rows()) shows what the section shows without a second
 * read. With $view the member's requests are kept, without it they are given.
 *
 * @param int        $user_id
 * @param array|null $view pg_support_request_account_view()
 * @return array the view, empty for a member none was read for
 */
function pg_support_request_account_shown($user_id, $view = null)
{
    static $shown = array();

    if ($view !== null) {
        $shown[(int) $user_id] = (array) $view;
    }

    return isset($shown[(int) $user_id]) ? $shown[(int) $user_id] : array();
}

/**
 * The my account widget's requests: the view, the section and the flag.
 * The view is kept for the list as well (pg_support_request_account_shown()).
 *
 * @param int $user_id
 * @return array view, section, has, note ('' while the rows have their
 *               links; else the sentence of an address not proven),
 *               confirm (the button under that sentence)
 */
function pg_support_request_account($user_id)
{
    $key = pg_support_request_key();
    $rows = ($key === '') ? array() : pg_support_request_account_rows((int) $user_id);
    $proven = !$rows || (pg_support_request_account_proven((int) $user_id) === true);
    $view = pg_support_request_account_view($rows, $key, pg_support_request_base(false), pg_sw_default_date_format('date'), $proven);
    $note = $proven ? '' : pg_support_request_account_note((string) db_value("SELECT user_email FROM user WHERE user_id = '" . (int) $user_id . "'"), $rows);
    pg_support_request_account_shown($user_id, $view);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/confirm_address.php');
    $confirm = $proven ? '' : pg_confirm_address_block((int) $user_id, 'requests', '', 'site', '');

    return array('view' => $view, 'section' => pg_support_request_account_html($view, $note, $confirm), 'has' => !empty($view), 'note' => $note, 'confirm' => $confirm);
}

/**
 * Takes the request's link out of a my account tree opened into elements,
 * for an account whose address is not proven: an <a> becomes a <div> with
 * what stands in it, any other element bound to the address goes, the
 * sentence stands first in the box the opened section made, and "Answered by
 * e-mail" after the date of the last answer.
 *
 * @param array  $tree changed in place
 * @param string $note pg_support_request_account_note()
 * @param string $confirm pg_confirm_address_block(), under the sentence
 */
function pg_support_request_account_unlink(&$tree, $note, $confirm = '')
{
    if (!is_array($tree) || empty($tree['children']) || !is_array($tree['children'])) {
        return;
    }

    $box = preg_match('/(^|\s)pg-sw-requests(\s|$)/', (string) ($tree['props']['cssClass'] ?? ''));
    $kept = array();

    foreach ($tree['children'] as $child) {
        if ($box && (($child['type'] ?? '') === 'loop_area') && (($child['props']['source'] ?? '') === 'account.requests')) {
            $kept[] = pg_sw_part_el('div', 'list-group-item small text-body-secondary', '', array('text' => $note));

            if ($confirm !== '') {
                $kept[] = pg_sw_part_el('div', 'list-group-item', '', array(), array(
                    array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => $confirm), 'children' => array())));
            }
        }

        if (($child['props']['_bindings']['href'] ?? '') === '__request_url') {
            if ((($child['type'] ?? '') !== 'semantic') || (($child['props']['tag'] ?? '') !== 'a')) {
                continue;
            }

            $child['props']['tag'] = 'div';
            $child['props']['cssClass'] = trim(preg_replace('/(^|\s)list-group-item-action(?=\s|$)/', '', (string) ($child['props']['cssClass'] ?? '')));
            unset($child['props']['_bindings']['href'], $child['props']['href'], $child['props']['target'], $child['props']['rel']);
        }

        pg_support_request_account_unlink($child, $note, $confirm);
        $kept[] = $child;

        if (!empty($child['props']['_sentence']) && (($child['children'][0]['props']['_bindings']['text'] ?? '') === '__request_last_answer')) {
            $kept[] = pg_sw_part_el('span', '', '', array('text' => ' · ' . lang('Answered by e-mail')) + pg_sw_part_when('__request_last_answer', 'not_empty'));
        }
    }

    $tree['children'] = $kept;
}
