<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The my account widget's referral part (site output, Bootstrap 5.3.8): the
 * signed-in customer's referral link with Copy and share links, the friends'
 * orders that earned a reward with their state, the store credit earned,
 * and why a customer cannot refer yet. Section "referral", flags
 * has_referral and can_refer, link ^^__referral_url^^; the same data as
 * values, flags and the list account.referrals for the opened section.
 * Read through the rules of referral.php; nothing here writes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most referral rows the my account part lists. */
define('PG_REFERRAL_ACCOUNT_LIMIT', 50);

/**
 * What the part shows a customer: 'hidden' (programme off, upgrade not
 * run, no code or no account), 'affiliate' (an approved affiliate, who
 * shares the affiliate link instead), 'no_order' (no completed order yet)
 * or 'ready'. The same referrer rules as pg_referral_check(). Pure.
 *
 * @param array $facts on, ready, code, referrer (pg_referral_referrer() or null)
 * @return string
 */
function pg_referral_account_reason(array $facts)
{
    if (empty($facts['on']) || empty($facts['ready']) || ((string) ($facts['code'] ?? '') === '') || !is_array($facts['referrer'] ?? null)) {
        return 'hidden';
    }

    if ((int) ($facts['referrer']['affiliate_approved'] ?? 0) === 1) {
        return 'affiliate';
    }

    return ((int) ($facts['referrer']['orders'] ?? 0) > 0) ? 'ready' : 'no_order';
}

/**
 * A friend's initials from the order's billing name, "A. K.", '' without a
 * name. Pure.
 *
 * @param mixed $first
 * @param mixed $last
 * @return string
 */
function pg_referral_initials($first, $last)
{
    $parts = array();

    foreach (array($first, $last) as $name) {
        $name = trim((string) $name);

        if ($name !== '') {
            $parts[] = mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8') . '.';
        }
    }

    return implode(' ', $parts);
}

/**
 * The share links of a referral link, built by the site with no third-party
 * script: WhatsApp, e-mail, X and Facebook. Pure.
 *
 * @param string $link
 * @param string $message the words before the link
 * @return array rows of key, label, url; none without a link
 */
function pg_referral_share_links($link, $message)
{
    $link = (string) $link;

    if ($link === '') {
        return array();
    }

    $message = (string) $message;
    $text = trim($message . ' ' . $link);

    return array(
        array('key' => 'whatsapp', 'label' => lang('WhatsApp'), 'url' => 'https://wa.me/?text=' . rawurlencode($text)),
        array('key' => 'email', 'label' => lang('E-mail'), 'url' => 'mailto:?subject=' . rawurlencode($message) . '&body=' . rawurlencode($text)),
        array('key' => 'x', 'label' => lang('X'), 'url' => 'https://twitter.com/intent/tweet?text=' . rawurlencode($message) . '&url=' . rawurlencode($link)),
        array('key' => 'facebook', 'label' => lang('Facebook'), 'url' => 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($link)),
    );
}

/**
 * The customer's referral rows, newest first: each friend's order that
 * earned a reward, with the friend's billing name for the initials.
 *
 * @param string $code the customer's referral code
 * @return array rows of id, status, amount, created_timestamp,
 *               billing_first_name, billing_last_name
 */
function pg_referral_account_rows($code)
{
    if (((string) $code === '') || !pg_referral_ready()) {
        return array();
    }

    pg_base_move_settle('commissions');

    return (array) db_items(
        "SELECT c.id, c.status, c.amount, c.created_timestamp, o.billing_first_name, o.billing_last_name
        FROM commissions AS c
        LEFT JOIN orders AS o ON o.id = c.order_id
        WHERE (c.affiliate_code = '" . e((string) $code) . "') AND " . pg_referral_row_sql('c.affiliate_code') . "
        ORDER BY c.created_timestamp DESC, c.id DESC
        LIMIT " . PG_REFERRAL_ACCOUNT_LIMIT);
}

/**
 * The part's view of those rows: the friend as initials, the date, the
 * state (a paid row rewarded, any other taken back) and the reward through
 * $money; with the counts and the credit the kept rewards earned. Pure but
 * for the formatter it is given.
 *
 * @param array    $rows        pg_referral_account_rows()
 * @param callable $money       minor units => text
 * @param string   $date_format
 * @param array|null $totals    rewarded, taken_back, earned over every
 *                              referral row (pg_referral_account_totals());
 *                              null counts the listed rows only
 * @return array rows (friend, date, state, state_label, tone, amount_info),
 *               rewarded, taken_back, earned (minor units), earned_info
 */
function pg_referral_account_view(array $rows, $money, $date_format, $totals = null)
{
    $view = array('rows' => array(), 'rewarded' => 0, 'taken_back' => 0, 'earned' => 0, 'earned_info' => '');

    foreach ($rows as $row) {
        $kept = ((string) $row['status'] === 'paid');
        $initials = pg_referral_initials($row['billing_first_name'] ?? '', $row['billing_last_name'] ?? '');

        if ($kept) {
            $view['rewarded']++;
            $view['earned'] += (int) $row['amount'];
        } else {
            $view['taken_back']++;
        }

        $view['rows'][] = array(
            'friend'      => ($initials !== '') ? $initials : lang('A friend'),
            'date'        => ((int) $row['created_timestamp'] > 0) ? date($date_format, (int) $row['created_timestamp']) : '',
            'state'       => $kept ? 'rewarded' : 'taken_back',
            'state_label' => $kept ? lang('Rewarded') : lang('Taken back'),
            'tone'        => $kept ? 'success' : 'secondary',
            'amount_info' => (string) $money((int) $row['amount']),
        );
    }

    // The list stops at PG_REFERRAL_ACCOUNT_LIMIT rows; the counts and the
    // credit cover every row.
    if (is_array($totals)) {
        $view['rewarded'] = (int) ($totals['rewarded'] ?? 0);
        $view['taken_back'] = (int) ($totals['taken_back'] ?? 0);
        $view['earned'] = (int) ($totals['earned'] ?? 0);
    }

    $view['earned_info'] = (string) $money($view['earned']);

    return $view;
}

/**
 * The part's totals from the referral rows grouped by status: a paid row is
 * a reward kept, any other a reward taken back; only kept rewards count in
 * the credit earned. Pure.
 *
 * @param array $groups rows of status, rows, amount (the group's sum)
 * @return array rewarded, taken_back, earned (minor units)
 */
function pg_referral_account_totals_from(array $groups)
{
    $totals = array('rewarded' => 0, 'taken_back' => 0, 'earned' => 0);

    foreach ($groups as $group) {
        if ((string) $group['status'] === 'paid') {
            $totals['rewarded'] += (int) $group['rows'];
            $totals['earned'] += (int) $group['amount'];
        } else {
            $totals['taken_back'] += (int) $group['rows'];
        }
    }

    return $totals;
}

/**
 * The totals of every referral row of the customer's code, past the rows
 * the part lists.
 *
 * @param string $code the customer's referral code
 * @return array|null pg_referral_account_totals_from(); null with no row
 *                    read, so the part counts the rows it lists
 */
function pg_referral_account_totals($code)
{
    if (((string) $code === '') || !pg_referral_ready()) {
        return null;
    }

    pg_base_move_settle('commissions');

    $groups = db_items(
        "SELECT status, COUNT(*) AS `rows`, COALESCE(SUM(amount), 0) AS amount
        FROM commissions
        WHERE (affiliate_code = '" . e((string) $code) . "') AND " . pg_referral_row_sql('affiliate_code') . "
        GROUP BY status");

    return !empty($groups) ? pg_referral_account_totals_from($groups) : null;
}

/**
 * The link box: the referral link in a read-only field and its Copy button.
 * Copy selects the field first, so a browser that refuses the clipboard (an
 * app's own browser often does) still leaves the link ready to copy by hand,
 * and "Copied" is said only when it was. The section
 * "referral_link" of the opened part too; the designer canvas draws its
 * twin (_sdAccountReferralLinkHtml()). Pure.
 *
 * @param string $link
 * @return string HTML, '' without a link
 */
function pg_referral_account_link_html($link)
{
    if ((string) $link === '') {
        return '';
    }

    return '<input type="text" id="pg_sw_referral_link" class="form-control" value="' . h($link) . '" readonly aria-label="' . h(lang('Your referral link')) . '" onclick="this.select()">'
        . '<button type="button" class="btn btn-outline-primary" data-pg-done="' . h(lang('Copied')) . '"'
        . ' onclick="var i=document.getElementById(\'pg_sw_referral_link\');i.select();var b=this,d=function(){b.textContent=b.getAttribute(\'data-pg-done\');},o=function(){i.select();if(document.execCommand(\'copy\')){d();}};if(navigator.clipboard){navigator.clipboard.writeText(i.value).then(d,o);}else{o();}">'
        . h(lang('Copy')) . '</button>';
}

/**
 * What the opened section (pg_acct_part('referral')) stands on: its values
 * and share links by token, plain text, the share links empty while the
 * customer cannot refer; its flags; the link box. Pure.
 *
 * @param array $part as pg_referral_account_html() takes it
 * @return array links, flags, link_box
 */
function pg_referral_account_open(array $part)
{
    $reason = (string) ($part['reason'] ?? 'hidden');
    $ready = ($reason === 'ready');
    $view = (array) ($part['view'] ?? array());
    $rows = ($reason !== 'hidden') && !empty($view['rows']);
    $links = array(
        '__referral_reward'       => (string) ($part['reward_info'] ?? ''),
        '__referral_smallest'     => (string) ($part['smallest_info'] ?? ''),
        '__referral_count'        => (string) (int) ($view['rewarded'] ?? 0),
        '__referral_earned'       => (string) ($view['earned_info'] ?? ''),
        '__referral_whatsapp_url' => '',
        '__referral_email_url'    => '',
        '__referral_x_url'        => '',
        '__referral_facebook_url' => '',
    );

    foreach ($ready ? (array) ($part['share'] ?? array()) : array() as $share) {
        $links['__referral_' . $share['key'] . '_url'] = (string) $share['url'];
    }

    return array(
        'links'    => $links,
        'flags'    => array(
            'referral_no_order'  => ($reason === 'no_order'),
            'referral_affiliate' => ($reason === 'affiliate'),
            'has_referrals'      => $rows,
            'no_referrals'       => $ready && !$rows,
        ),
        'link_box' => $ready ? pg_referral_account_link_html((string) ($part['link'] ?? '')) : '',
    );
}

/**
 * The rows of the account.referrals list, as pg_sw_list_publish('account')
 * files them: array('account.referrals' => array($account_id => rows)).
 * Plain words, escaped once by the pass.
 *
 * @param int   $account_id
 * @param array $view the rows of pg_referral_account_view()
 * @return array
 */
function pg_sw_list_account_referral_rows($account_id, array $view)
{
    $rows = array();

    foreach ($view as $row) {
        $rows[] = array(
            '__referral_friend'      => (string) $row['friend'],
            '__referral_date'        => (string) $row['date'],
            '__referral_amount'      => (string) $row['amount_info'],
            '__referral_state'       => (string) $row['state'],
            '__referral_state_label' => (string) $row['state_label'],
            '__referral_tone'        => (string) $row['tone'],
        );
    }

    return array('account.referrals' => array((int) $account_id => $rows));
}

/**
 * The referrals read for a member in this page request, kept so the list
 * (pg_sw_list_account_rows()) shows what the section shows without a second
 * read. With $view the member's referrals are kept, without it they are given.
 *
 * @param int        $user_id
 * @param array|null $view the rows of pg_referral_account_view()
 * @return array the rows, empty for a member none were read for
 */
function pg_referral_account_shown($user_id, $view = null)
{
    static $shown = array();

    if ($view !== null) {
        $shown[(int) $user_id] = (array) $view;
    }

    return isset($shown[(int) $user_id]) ? $shown[(int) $user_id] : array();
}

/**
 * The my account referral section (Bootstrap 5.3.8, the site's): what the
 * programme gives, the link with Copy and the share links while the
 * customer can refer, else the reason, and the referrals. Pure; the
 * designer canvas draws its twin (_sdAccountReferralHtml()).
 *
 * @param array $part reason, link, share, reward_info, smallest_info, view
 * @return string HTML, '' when hidden
 */
function pg_referral_account_html(array $part)
{
    $reason = (string) ($part['reason'] ?? 'hidden');

    if (!in_array($reason, array('ready', 'no_order', 'affiliate'), true)) {
        return '';
    }

    $html = '<div class="pg-sw-referral">';

    if ($reason === 'ready') {
        $html .= '<p class="mb-2">' . h(lang(array('string' => 'Share your link. When a friend\'s first order is complete, you earn {var:1} in store credit.',
            'vars' => array((string) $part['reward_info']))));

        if ((string) ($part['smallest_info'] ?? '') !== '') {
            $html .= ' ' . h(lang(array('string' => 'The order must be at least {var:1}.', 'vars' => array((string) $part['smallest_info']))));
        }

        $html .= '</p><div class="input-group mb-2">' . pg_referral_account_link_html($part['link']) . '</div>';

        if (!empty($part['share'])) {
            $html .= '<div class="d-flex flex-wrap gap-2 mb-3">';

            foreach ($part['share'] as $share) {
                $html .= '<a href="' . h($share['url']) . '" class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener nofollow">' . h($share['label']) . '</a>';
            }

            $html .= '</div>';
        }
    } elseif ($reason === 'no_order') {
        $html .= '<p class="mb-3 text-body-secondary">' . h(lang('You can refer friends once you have a completed order.')) . '</p>';
    } else {
        $html .= '<p class="mb-3 text-body-secondary">' . h(lang('As an affiliate, share your affiliate link instead: it earns you commission.')) . '</p>';
    }

    $view = (array) ($part['view'] ?? array());

    if (empty($view['rows'])) {
        return $html . ($reason === 'ready' ? '<p class="small text-body-secondary mb-0">' . h(lang('No referrals yet.')) . '</p>' : '') . '</div>';
    }

    // Each total stays whole and the two wrap as items: a separator between
    // them was left hanging at a line end on a phone.
    $html .= '<p class="mb-2 d-flex flex-wrap column-gap-3">'
        . '<span class="text-nowrap">' . h(lang(array('string' => 'Rewards earned: {var:1}', 'vars' => array((int) $view['rewarded'])))) . '</span>'
        . '<span class="text-nowrap">' . h(lang(array('string' => 'Store credit earned: {var:1}', 'vars' => array((string) $view['earned_info'])))) . '</span></p>'
        . '<div class="list-group pg-sw-referrals">';

    foreach ($view['rows'] as $row) {
        $html .= '<div class="list-group-item d-flex justify-content-between align-items-center gap-2">'
            . '<span><span class="fw-semibold">' . h($row['friend']) . '</span>'
            . '<span class="text-body-secondary small ms-2">' . h($row['date']) . '</span></span>'
            . '<span><span class="me-2">' . h($row['amount_info']) . '</span>'
            . '<span class="badge text-bg-' . h($row['tone']) . '">' . h($row['state_label']) . '</span></span>'
            . '</div>';
    }

    return $html . '</div></div>';
}

/**
 * The my account widget's referral part for the signed-in customer: the
 * section, the link, the flags and the data they are drawn from ('part',
 * as pg_referral_account_html() takes it); empty while hidden.
 *
 * @param int $user_id
 * @param int $contact_id
 * @return array section, link, has, can, part
 */
function pg_referral_account($user_id, $contact_id)
{
    $empty = array('section' => '', 'link' => '', 'has' => false, 'can' => false, 'part' => array());

    if (((int) $user_id <= 0) || ((int) $contact_id <= 0)) {
        return $empty;
    }

    $settings = pg_referral_settings();
    $ready = $settings['on'] && pg_referral_ready();
    $code = $ready ? pg_referral_code_for_contact((int) $contact_id) : '';
    $referrer = ($code !== '') ? pg_referral_referrer((int) $contact_id) : null;
    $reason = pg_referral_account_reason(array('on' => $settings['on'], 'ready' => $ready, 'code' => $code, 'referrer' => $referrer));

    if ($reason === 'hidden') {
        return $empty;
    }

    // Plain text: the symbol may be stored as an HTML entity, and the
    // section escapes what it prints.
    $money = function ($cents) {
        return pg_money_text((int) $cents / 100, defined('BASE_CURRENCY_SYMBOL') ? BASE_CURRENCY_SYMBOL : '');
    };
    $link = ($reason === 'ready')
        ? pg_affiliate_link(defined('URL_SCHEME') ? URL_SCHEME : '', defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '', defined('PATH') ? PATH : '/', $code)
        : '';
    $message = ($settings['offer_id'] > 0)
        ? lang('Take a look at this shop: your first order gets an offer.')
        : lang('Take a look at this shop.');
    $part = array(
        'reason'        => $reason,
        'link'          => $link,
        'share'         => pg_referral_share_links($link, $message),
        'reward_info'   => $money($settings['reward']),
        'smallest_info' => ($settings['smallest'] > 0) ? $money($settings['smallest']) : '',
        'view'          => pg_referral_account_view(pg_referral_account_rows($code), $money, pg_sw_default_date_format('date'), pg_referral_account_totals($code)),
    );

    return array('section' => pg_referral_account_html($part), 'link' => $link, 'has' => true, 'can' => ($reason === 'ready'), 'part' => $part);
}
