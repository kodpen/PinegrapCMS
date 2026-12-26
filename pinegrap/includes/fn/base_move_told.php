<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a move to another base currency (base_move.php) converts, what it
 * leaves and what somebody has to look at by hand: one list, for the question
 * before a move (pg_base_move_outlook()) and for the Site Log line and the
 * notice at its end (pg_base_move_tell()).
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
 * The counts of each part and what they are called. Counts of one name are
 * added; what else a part counts is not a record converted.
 *
 * @return array  part => array(count => name)
 */
function pg_base_move_told_names()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_catalogue.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_settings.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_erp.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_sums.php');

    return array(
        'balances' => array(
            'cards' => lang('Gift cards'),
            'credit' => lang('Store credit'),
            'commissions' => lang('Commissions'),
            'recurring_commission_profiles' => lang('Recurring commissions'),
        ),
        'catalogue' => pg_base_move_catalogue_names(),
        'settings' => pg_base_move_settings_names(),
        'orders' => array('old' => lang('Orders'), 'paying' => lang('Orders'), 'third' => lang('Orders in another currency')),
        'erp' => pg_base_move_erp_names(),
        'sums' => pg_base_move_sums_names(),
    );
}

/**
 * Counts under their names, those of one name added, without the zeros. Pure.
 *
 * @param array $counts  key => count, null for one that was not counted
 * @param array $names   key => name
 * @return array  name => count, or null
 */
function pg_base_move_told_named(array $counts, array $names)
{
    $told = array();

    foreach ($names as $key => $name) {
        if (array_key_exists($key, $counts) && ($counts[$key] === null)) {
            $told[$name] = null;
        } elseif (!empty($counts[$key])) {
            $told[$name] = ($told[$name] ?? 0) + (int) $counts[$key];
        }
    }

    return $told;
}

/**
 * Named counts in one line. Pure.
 *
 * @param array $told  pg_base_move_told_named()
 * @return string  '0' for none
 */
function pg_base_move_told_line(array $told)
{
    $line = array();

    foreach ($told as $name => $count) {
        $line[] = ($count === null) ? $name : $name . ' ' . $count;
    }

    return ($line === array()) ? '0' : implode(', ', $line);
}

/**
 * The groups of a move, part by part.
 *
 * @param array $done  part => counts: the record's 'done', or
 *                     pg_base_move_ahead()
 * @return array  part => array(name => count); a part without any is missing
 */
function pg_base_move_told_groups(array $done)
{
    $groups = array();

    foreach (pg_base_move_told_names() as $part => $names) {
        $groups[$part] = pg_base_move_told_named((array) ($done[$part] ?? array()), $names);
    }

    return array_filter($groups);
}

/**
 * How many records a move opened now would convert, by the counts the parts
 * use. Reads only; the visits are not counted, as their table has no index
 * for it.
 *
 * @return array  part => counts
 */
function pg_base_move_ahead()
{
    pg_base_move_told_names();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_balances.php');

    $where = pg_base_move_balances_where('gift_cards');
    $cards = (array) db_item("SELECT COALESCE(SUM(user_id = 0), 0) AS cards, COALESCE(SUM(user_id > 0), 0) AS credit FROM gift_cards WHERE " . $where);
    $balances = array('cards' => (int) ($cards['cards'] ?? 0), 'credit' => (int) ($cards['credit'] ?? 0));

    foreach (array('commissions', 'recurring_commission_profiles') as $table) {
        $balances[$table] = (int) db_value("SELECT COUNT(*) FROM " . $table . " WHERE " . pg_base_move_balances_where($table));
    }

    return array(
        'balances' => $balances,
        'catalogue' => pg_base_move_copy_count(pg_base_move_catalogue_tables(time())),
        'settings' => pg_base_move_settings_ahead(),
        'orders' => array('old' => (int) db_value("SELECT COUNT(*) FROM orders WHERE status <> 'incomplete' AND charged_currency = ''")),
        'erp' => pg_base_move_erp_ahead(),
        'sums' => array('visitors' => null),
    );
}

/**
 * What the move leaves as it is, a sentence each.
 *
 * @return array
 */
function pg_base_move_leaves()
{
    return array(
        lang('The totals of past orders: they keep their amounts and are marked with the old currency.'),
        lang('What names its own currency: market prices, prices of suppliers, subscriptions, repeating expenses and invoices, money columns of tables.'),
        lang('The prices of quote templates: they are marked with the old currency.'),
        lang('Past uses of gift cards, and the texts of notices and logs.'),
    );
}

/**
 * The counts of what is to be looked at by hand.
 *
 * @return array  flows (with a condition), offers (with a figure in a text
 *                customers read), marketplaces (accounts in use)
 */
function pg_base_move_by_hand_counts()
{
    return array(
        'flows' => pg_schema_has('ws_flows') ? (int) db_value("SELECT COUNT(*) FROM ws_flows WHERE status <> 'binned' AND draft LIKE '%\"condition\"%'") : 0,
        // The up-sell message and the description a customer reads: an offer
        // with a figure in either may name its limit in the old currency.
        'offers' => (int) db_value("SELECT COUNT(*) FROM offers WHERE status = 'enabled' AND (upsell_message REGEXP '[0-9]([^0-9.,%]|$)' OR description REGEXP '[0-9]([^0-9.,%]|$)')"),
        'marketplaces' => pg_schema_has('marketplace_accounts') ? (int) db_value("SELECT COUNT(*) FROM marketplace_accounts WHERE status = 'active'") : 0,
    );
}

/**
 * What somebody has to look at by hand, before the move and after it. Pure
 * but for lang().
 *
 * @param array $counts  pg_base_move_by_hand_counts(); a move's 'sums' has
 *                       them as they were at its end
 * @return array  each: name, text, count (null when it is not counted), url
 */
function pg_base_move_by_hand(array $counts)
{
    $list = array(
        array(
            'name' => lang('Price endings'),
            'text' => lang('Every price becomes what the rate gives, so an ending such as .90 is lost.'),
            'count' => null,
            'url' => 'view_products.php',
        ),
        array(
            'name' => lang('Flows'),
            'text' => lang('Numbers in the conditions of flows stay as they are: nothing says which of them is an amount.'),
            'count' => (int) ($counts['flows'] ?? 0),
            'url' => 'workspace_flows.php',
        ),
        array(
            'name' => lang('Texts'),
            'text' => lang('Amounts written in the texts of pages and e-mails stay as they are.'),
            'count' => null,
            'url' => 'view_pages.php',
        ),
        array(
            'name' => lang('Texts of offers'),
            'text' => lang('A figure in an offer\'s description or up-sell message stays as it is, though the offer\'s own limits and discounts are converted.'),
            'count' => (int) ($counts['offers'] ?? 0),
            'url' => 'view_offers.php',
        ),
        array(
            'name' => lang('Marketplace prices'),
            'text' => lang('The converted prices are sent to the marketplaces after the move. Look at the prices there.'),
            'count' => (int) ($counts['marketplaces'] ?? 0),
            'url' => 'marketplace_products.php',
        ),
    );

    return array_values(array_filter($list, function ($item) {
        return $item['count'] !== 0;
    }));
}

/**
 * The list for the question before a move. Reads only.
 *
 * @return array  converts (pg_base_move_told_groups()), leaves
 *                (pg_base_move_leaves()), by_hand (pg_base_move_by_hand())
 */
function pg_base_move_outlook()
{
    return array(
        'converts' => pg_base_move_told_groups(pg_base_move_ahead()),
        'leaves' => pg_base_move_leaves(),
        'by_hand' => pg_base_move_by_hand(pg_base_move_by_hand_counts()),
    );
}

/**
 * The same list of a move that ended. Pure but for lang().
 *
 * @param array $move  the record
 * @return array  converts, by_hand
 */
function pg_base_move_result(array $move)
{
    return array(
        'converts' => pg_base_move_told_groups($move['done']),
        'by_hand' => pg_base_move_by_hand((array) ($move['done']['sums'] ?? array())),
    );
}

/**
 * What to look at by hand, in one line. Pure.
 *
 * @param array $list  pg_base_move_by_hand()
 * @return string
 */
function pg_base_move_by_hand_line(array $list)
{
    return implode(', ', array_map(function ($item) {
        return ($item['count'] === null) ? $item['name'] : $item['name'] . ' ' . $item['count'];
    }, $list));
}

/**
 * Tells the end of a move: one line of the Site Log with the counts group by
 * group and what to look at by hand, and one notice for the administrators,
 * whose text is built from the record (pg_base_move_notice()).
 *
 * @param array|null $move
 * @return void
 */
function pg_base_move_tell($move)
{
    if ($move === null) {
        return;
    }

    $result = pg_base_move_result($move);
    $converts = array();

    foreach ($result['converts'] as $told) {
        $converts[] = pg_base_move_told_line($told);
    }

    log_activity(pg_log_lang(array(
        'string' => 'What the move from {var:1} to {var:2} converted: {var:3}. To look at by hand: {var:4}.',
        'vars' => array($move['old'], $move['new'], ($converts === array()) ? '0' : implode('; ', $converts), pg_base_move_by_hand_line($result['by_hand'])),
    )), 'SYSTEM');

    create_notification(array(
        'action' => 'base_currency_moved',
        'type' => 'info',
        'title' => $move['old'] . ' ' . $move['new'],
        'order_total' => (string) (int) $move['at'],
        'user' => 'system',
    ));
}

/**
 * The texts of that notice, in the reader's language.
 *
 * @param string     $codes  the notice's title: the old and the new code
 * @param string     $at     the moment of its move
 * @param array|null $move   the record; an earlier move's notice has only
 *                           its title
 * @return array  title, details, brief (HTML)
 */
function pg_base_move_notice($codes, $at, $move)
{
    $codes = array_pad(explode(' ', (string) $codes, 2), 2, '');
    $title = lang(array('string' => 'The shop moved from {var:1} to {var:2}.', 'vars' => array(h($codes[0]), h($codes[1]))));

    if (($move === null) || ((string) (int) $move['at'] !== (string) $at) || pg_base_move_is_open($move)) {
        return array('title' => $title, 'details' => '', 'brief' => '');
    }

    $result = pg_base_move_result($move);
    $lines = array();

    foreach ($result['converts'] as $told) {
        $lines[] = h(pg_base_move_told_line($told));
    }

    $hand = h(lang(array('string' => 'To look at by hand: {var:1}.', 'vars' => array(pg_base_move_by_hand_line($result['by_hand'])))));

    // What asks for work comes first: the bell may cut a long text.
    $text = implode('<br/>', array_merge(array($hand), $lines));

    return array('title' => $title, 'details' => $text, 'brief' => $text);
}
