<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The my account widget's support requests (site output, Bootstrap 5.3.8):
 * the signed-in member's requests, each with its signed link to the
 * request's page (support_request.php, support_requests.php), as the
 * section "requests", the flag has_requests and the list account.requests.
 * A request made with an address the account has not proven stands without
 * its link, under one sentence that says where the answers go.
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
 * The sentence over requests of which some have no link (pure): it names
 * the account's address, masked, when each of those was made with it. An
 * earlier address is not named, and confirming the account's own opens only
 * the requests made with that one.
 *
 * @param string $address the account's
 * @param array  $rows    pg_support_request_account_rows()
 * @return array note (plain text, '' when every request has its link),
 *               confirm (bool: confirming the address opens some of them)
 */
function pg_support_request_account_note($address, array $rows)
{
    $own = 0;
    $other = 0;

    foreach ($rows as $row) {
        if (empty($row['proven'])) {
            pg_email_address_matches((string) ($row['customer_email'] ?? ''), (string) $address) ? $own++ : $other++;
        }
    }

    if ($other > 0) {
        return array('note' => ($own > 0)
            ? lang('The answers to a request that does not open here are sent by e-mail to the address it was made with. Those made with the address of your account open here once it is confirmed.')
            : lang('The answers to a request that does not open here are sent by e-mail to the address it was made with.'), 'confirm' => ($own > 0));
    }

    return array('note' => ($own === 0) ? '' : lang(array('string' => 'The answers are sent to {var:1}. They are shown here once this address is confirmed.', 'vars' => array(pg_comments_mask_email($address)))), 'confirm' => ($own > 0));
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
 * @return array view, section, has, note ('' while every row has its link;
 *               else pg_support_request_account_note()), confirm (the button
 *               under that sentence)
 */
function pg_support_request_account($user_id)
{
    $key = pg_support_request_key();
    $rows = ($key === '') ? array() : pg_support_request_account_rows((int) $user_id);
    $view = pg_support_request_account_view($rows, $key, pg_support_request_base(false), pg_sw_default_date_format('date'));
    $said = array('note' => '', 'confirm' => false);

    if (in_array('', array_column($view, 'url'), true)) {
        $said = pg_support_request_account_note((string) db_value("SELECT user_email FROM user WHERE user_id = '" . (int) $user_id . "'"), $rows);
    }

    pg_support_request_account_shown($user_id, $view);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/confirm_address.php');
    $confirm = !$said['confirm'] ? '' : pg_confirm_address_block((int) $user_id, 'requests', '', 'site', '');

    return array('view' => $view, 'section' => pg_support_request_account_html($view, $said['note'], $confirm), 'has' => !empty($view), 'note' => $said['note'], 'confirm' => $confirm);
}

/**
 * Takes the link off each request that has none in a my account tree opened
 * into elements: there an <a> is drawn as a <div> with what stands in it and
 * any other element bound to the address is not drawn, the sentence stands
 * first in the box the opened section made, and "Answered by e-mail" after
 * the date of the last answer.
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

    // Drawn only for a request with its link, or only for one without.
    $when = function ($node, $op) {
        $joined = $node['props']['_bindParams']['show_if']['join'] ?? 'all';

        foreach (array('show_if', 'show_if_2', 'show_if_3') as $name) {
            if (empty($node['props']['_bindings'][$name]) && ($joined === 'all')) {
                $node['props']['_bindings'][$name] = '__request_url';
                $node['props']['_bindParams'][$name] = array('op' => $op);

                return $node;
            }
        }

        // Its own conditions leave no room for one more.
        return pg_sw_part_el('div', '', '', pg_sw_part_when('__request_url', $op), array($node));
    };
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

        pg_support_request_account_unlink($child, $note, $confirm);

        if (($child['props']['_bindings']['href'] ?? '') === '__request_url') {
            $kept[] = $when($child, 'not_empty');

            if ((($child['type'] ?? '') !== 'semantic') || (($child['props']['tag'] ?? '') !== 'a')) {
                continue;
            }

            $child['props']['tag'] = 'div';
            $child['props']['cssClass'] = trim(preg_replace('/(^|\s)list-group-item-action(?=\s|$)/', '', (string) ($child['props']['cssClass'] ?? '')));
            unset($child['props']['_bindings']['href'], $child['props']['href'], $child['props']['target'], $child['props']['rel']);
            $child = $when($child, 'empty');
        }

        $kept[] = $child;

        if (!empty($child['props']['_sentence']) && (($child['children'][0]['props']['_bindings']['text'] ?? '') === '__request_last_answer')) {
            $kept[] = $when(pg_sw_part_el('span', '', '', array('text' => ' · ' . lang('Answered by e-mail')) + pg_sw_part_when('__request_last_answer', 'not_empty')), 'empty');
        }
    }

    $tree['children'] = $kept;
}
