<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - one payment reminder to each of many ERP accounts as a card of
 * rows (bulk_work.php), a row for each account.
 *
 * A row is checked, written and refused by the functions of the single
 * reminder (change_erp_reminder.php), so its mail names what that one names
 * and an account still gets one a day. Only a person's press sends them, and
 * nothing of it is undone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_reminder.php');

/**
 * The accounts a call means: those of its ids, or every one with an overdue
 * sales invoice. Of more than a card takes, those a reminder can go to come
 * first, the longest overdue before the others.
 *
 * @param array $bulk  ids, or scope all
 * @param int   $limit
 * @return array error, accounts: id => title, over: how many were cut
 */
function ws_bulk_reminders_find($bulk, $limit)
{
    $fail = function ($error) {
        return array('error' => $error, 'accounts' => array(), 'over' => 0);
    };
    $ids = $bulk['ids'] ?? array();
    $ids = is_array($ids) ? $ids : preg_split('/[\s,;]+/', (string) $ids, -1, PREG_SPLIT_NO_EMPTY);
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $scope = (string) ($bulk['scope'] ?? ($ids ? 'ids' : ''));

    if (($scope !== 'all') && (($scope !== 'ids') || !$ids)) {
        return $fail(lang('Name the accounts with ids, or with scope all: every account with an overdue sales invoice.'));
    }

    if ($scope === 'ids') {
        if (count($ids) > $limit) {
            return $fail(lang(array('string' => 'One card takes at most {var:1} accounts, and these are {var:2}. Ask for them in parts.', 'vars' => array($limit, count($ids)))));
        }

        $titles = array_column((array) db_items("SELECT id, title FROM erp_accounts WHERE id IN (" . implode(',', $ids) . ") ORDER BY title, id"), 'title', 'id');
        $gone = array_diff($ids, array_keys($titles));

        return $gone ? $fail(lang('The account could not be found.') . ' (id ' . implode(', ', $gone) . ')') : array('error' => '', 'accounts' => $titles, 'over' => 0);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    $found = array();

    foreach (erp_overdue_notify_candidates(time(), 0, true) as $rows) {
        foreach ($rows as $row) {
            $id = (int) $row['account_id'];

            if ($id > 0) {
                $found[$id] = array('id' => $id, 'title' => (string) $row['title'], 'days' => max((int) $row['days'], (int) ($found[$id]['days'] ?? 0)),
                    'no' => (erp_overdue_customer_address($row) === '') ? 1 : 0);
            }
        }
    }

    if (!$found) {
        return $fail(lang('No account has an overdue sales invoice. Say so in the answer.'));
    }

    foreach (erp_overdue_customers_mailed_at(array_keys($found)) as $id => $at) {
        $found[$id]['no'] = (date('Y-m-d', $at) === date('Y-m-d')) ? 1 : $found[$id]['no'];
    }

    usort($found, function ($a, $b) {
        return array($a['no'], $b['days'], $a['id']) <=> array($b['no'], $a['days'], $b['id']);
    });

    return array('error' => '', 'accounts' => array_column(array_slice($found, 0, $limit), 'title', 'id'), 'over' => max(0, count($found) - $limit));
}

/**
 * Checks the card for the person who will press it (ws_bulk_work_input()): an
 * account no reminder goes to is a row marked refused, with its reason.
 *
 * @return array ok, error, spec, matched, sample
 */
function ws_bulk_reminders_input($asker, $bulk, $for_proposal = false)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'spec' => null, 'matched' => 0, 'sample' => array());
    };

    if (((string) ($bulk['action'] ?? 'update') !== 'update') || (!is_string($bulk['value'] ?? null)) || (strtolower(trim($bulk['value'])) !== 'remind')) {
        return $fail(lang('Many accounts at once take action update, operation run and value remind, their payment reminder.'));
    }

    $never = ws_erp_reminder_never();
    $found = ($never === '') ? ws_bulk_reminders_find($bulk, WS_BULK_CREATE_MAX) : array('error' => $never);

    if ($found['error'] !== '') {
        return $fail($found['error']);
    }

    $rows = array();
    $sample = array();
    $refused = array();

    foreach ($found['accounts'] as $id => $title) {
        $checked = ws_changes_input(array(array('type' => 'erp_account', 'action' => 'remind', 'id' => (int) $id)), (int) $asker['id'], 0, 0, $for_proposal);

        if (!$checked['ok']) {
            // Beside what the asker is told, the reason without its order and
            // the one the question before the press counts by.
            $read = ws_erp_reminder_read((int) $id);
            $refused[] = array('label' => (string) $title, 'from' => '', 'to' => preg_replace('/^changes\[0\]: /', '', (string) $checked['error']), 'row' => 0, 'state' => 'refused', 'count' => 1, 'about' => (int) $id)
                + (($read['kind'] !== '') ? array('plain' => $read['why'], 'kind' => $read['kind']) : array());
            continue;
        }

        $key = count($rows) + 1;
        $rows[$key] = array('id' => (int) $id, 'action' => 'remind', 'fields' => $checked['rows'][0]['fields']);
        $sample[] = array('label' => (string) $title, 'row' => $key, 'from' => '', 'to' => ws_bulk_reminders_does($rows[$key]['fields']));
    }

    if (!$rows) {
        return $fail(lang(array('string' => 'None of these rows may be proposed. The first: {var:1}', 'vars' => $refused[0]['label'] . ': ' . $refused[0]['to'])));
    }

    if ($found['over'] > 0) {
        $refused[] = array('label' => lang(array('string' => '{var:1} more account{suffix:1}', 'vars' => $found['over'], 'suffix' => ($found['over'] === 1) ? '' : 's')), 'from' => '',
            'to' => lang(array('string' => 'One card takes at most {var:1} accounts. Ask again once these reminders are sent.', 'vars' => WS_BULK_CREATE_MAX)), 'row' => 0, 'state' => 'refused', 'count' => $found['over']);
    }

    return array('ok' => true, 'error' => '', 'matched' => count($rows), 'sample' => array_merge($sample, $refused), 'spec' => array(
        'type' => 'erp_account', 'action' => 'update', 'scope' => 'work', 'operation' => 'run', 'field' => '', 'fields' => array(), 'rows' => $rows));
}

/**
 * What a row's mail says, in a line: how many invoices, how much of each
 * currency, and what is left of it where the account has money or a debt of
 * ours to set against it.
 *
 * @param array[] $fields as stored (ws_erp_reminder_fill())
 * @return string
 */
function ws_bulk_reminders_does($fields)
{
    $item = array_column((array) $fields, null, 'name')['reminder'] ?? array();
    $count = (int) ($item['to'] ?? 0);
    $parts = array(empty($item['seen']['lines'])
        ? lang(array('string' => '{var:1} overdue invoice{suffix:1}', 'vars' => $count, 'suffix' => ($count === 1) ? '' : 's'))
        : lang(array('string' => '{var:1} document(s) past due', 'vars' => $count)));

    foreach ((array) ($item['seen']['sums'] ?? array()) as $sum) {
        $parts[] = ws_erp_money_out((int) $sum['open'], (string) $sum['currency']);

        if (((int) ($sum['held'] ?? 0) > 0) || ((int) ($sum['own'] ?? 0) > 0)) {
            $parts[] = lang('Still to pay') . ': ' . ws_erp_money_out((int) $sum['left'], (string) $sum['currency']);
        }
    }

    return implode(' · ', $parts);
}

/**
 * A count of accounts in words (ws_bulk_work_count()).
 *
 * @param string $what erp_account:update, and :ask or :done
 * @return string
 */
function ws_bulk_reminders_count($what, $count)
{
    $vars = array('vars' => (int) $count, 'suffix' => ((int) $count === 1) ? '' : 's');
    $texts = array(
        'erp_account:update'      => lang(array('string' => '{var:1} account{suffix:1}') + $vars),
        'erp_account:update:ask'  => lang(array('string' => 'This e-mails a payment reminder to {var:1} account{suffix:1}, and an e-mail that was sent is not taken back.') + $vars),
        'erp_account:update:done' => lang(array('string' => '{var:1} payment reminder{suffix:1} e-mailed.') + $vars),
    );

    return $texts[(string) $what] ?? '';
}

/**
 * The card's heading: how many accounts and, for readers who may open them,
 * how much is overdue in each currency.
 *
 * @return string
 */
function ws_bulk_reminders_summary($spec, $values = true)
{
    $rows = (array) ($spec['rows'] ?? array());
    $sums = array();

    foreach ($values ? $rows : array() as $row) {
        foreach ((array) (array_column((array) $row['fields'], 'seen', 'name')['reminder']['sums'] ?? array()) as $sum) {
            $sums[(string) $sum['currency']] = ($sums[(string) $sum['currency']] ?? 0) + (int) $sum['open'];
        }
    }

    ksort($sums);

    return ws_erp_reminder_words()['remind'][0] . ' · ' . ws_bulk_reminders_count('erp_account:update', count($rows))
        . ($sums ? ' · ' . lang('Overdue total') . ': ' . implode(', ', array_map('ws_erp_money_out', $sums, array_keys($sums))) : '');
}

/**
 * The question before the press: how many accounts are written to, and how
 * many are not, by reason.
 *
 * @param array $state its sample has the rows not proposed
 * @param int   $open  rows still waiting
 * @return string
 */
function ws_bulk_reminders_confirm($state, $open)
{
    if ($open < 1) {
        return '';
    }

    $why = array();

    foreach ((array) ($state['sample'] ?? array()) as $row) {
        if (($row['state'] ?? '') === 'refused') {
            $reason = (string) ($row['kind'] ?? $row['to']);
            $why[$reason] = ($why[$reason] ?? 0) + (int) ($row['count'] ?? 1);
        }
    }

    $said = array(ws_bulk_reminders_count('erp_account:update:ask', $open));

    if ($why) {
        $said[] = lang(array('string' => '{var:1} account{suffix:1} not written to:', 'vars' => array_sum($why), 'suffix' => (array_sum($why) === 1) ? '' : 's'));

        foreach ($why as $reason => $count) {
            $said[] = $count . ' × ' . $reason;
        }
    }

    return implode(' ', $said) . ' ' . lang('Go on?');
}

/**
 * The rows with the reasons one reader may read: no order's number for a
 * person who may not see orders. Pure.
 *
 * @param array   $viewer
 * @param array[] $rows as ws_bulk_work_present() gives them
 * @return array[]
 */
function ws_bulk_reminders_reasons_for($viewer, $rows)
{
    foreach ($rows as &$row) {
        if (isset($row['plain']) && empty($viewer['ecommerce'])) {
            $row['to'] = $row['why'] = $row['plain'];
        }

        unset($row['plain'], $row['kind']);
    }

    return $rows;
}

/**
 * The rows one reader sees: whoever may see ERP accounts, the asker all of
 * them and anybody else the first few. A waiting row brings the question its
 * own press asks.
 *
 * @return array rows
 */
function ws_bulk_reminders_rows_for($viewer, $row, $spec, $rows, $asker)
{
    $one = (array) (array_values((array) ($spec['rows'] ?? array()))[0] ?? array());

    if (!$one || !ws_change_sees($viewer, 'erp_account', (string) (ws_change_types()['erp_account']['right'] ?? 'erp'), ws_bulk_work_single($row, $spec, $one))) {
        return array();
    }

    $rows = ws_bulk_reminders_reasons_for($viewer, array_values($asker ? $rows : array_slice($rows, 0, WS_BULK_SAMPLE)));

    foreach ($rows as &$shown) {
        if ((($shown['state'] ?? '') === '') && isset($spec['rows'][(int) ($shown['row'] ?? 0)])) {
            $shown['asks'] = ws_erp_reminder_warning();
        }
    }

    return $rows;
}

/**
 * Settles the row a killed run left uncertain (ws_bulk_step(), under its
 * lock): the account's invoices are stamped after its mail, so a later stamp
 * says it went. Without one nobody can tell, and it is not mailed again.
 *
 * @param array $state by reference
 */
function ws_bulk_reminders_settle($spec, &$state)
{
    foreach ((array) ($state['rows'] ?? array()) as $key => $went) {
        $row = $spec['rows'][$key] ?? null;

        if (($went[0] !== 'lost') || !$row) {
            continue;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        $seen = array_column((array) $row['fields'], 'seen', 'name')['reminder'] ?? array();

        if ((int) (erp_overdue_customers_mailed_at(array((int) $row['id']))[(int) $row['id']] ?? 0) > (int) ($seen['mailed'] ?? 0)) {
            $state['rows'][$key] = array('done', lang('The work stopped at this row, and a reminder went to the account.'));
        }
    }

    $state = ws_bulk_work_tally($state) + $state;
}

/**
 * Why Pinegrap AI may not propose the card (ws_bulk_work_refusal()): the
 * permission its application lacks, or an id it did not read.
 *
 * @return string
 */
function ws_bulk_reminders_refusal($bulk, $seen, $scopes)
{
    if (!in_array('erp:read', $scopes, true)) {
        return 'Pinegrap AI\'s application lacks the permission erp:read. Tell the person who asked that an administrator grants it on the Pinegrap AI row of Site Settings > Assistants and agents, and propose nothing of this kind.';
    }

    $ids = is_array($bulk['ids'] ?? null) ? $bulk['ids'] : preg_split('/[\s,;]+/', (string) ($bulk['ids'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);

    foreach ($ids as $id) {
        if (!in_array('erp_account:' . (int) $id, $seen, true)) {
            return 'Do not guess ids. Use scope all for every account with an overdue sales invoice, or find the accounts with search_records first, then call propose_bulk_change again.';
        }
    }

    return '';
}

/**
 * What Pinegrap AI and an application are told of a card of reminders.
 *
 * @return string
 */
function ws_bulk_reminders_guide()
{
    return 'A payment reminder to several accounts, two named ones as well, is one call: type erp_account, action update, operation run, value remind, with scope all (every account with an overdue sales invoice or opening balance line, found by the site) or ids. '
        . 'It makes one card with a row for each account, at most ' . WS_BULK_CREATE_MAX . '; an account it does not write to comes back in left_out with its reason: say how many and why. '
        . 'Leave no account out on your own judgement, such as a name that looks like a test: the card lists it and the person unticks it. ';
}
