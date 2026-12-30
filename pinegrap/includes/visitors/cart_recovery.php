<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Recovered carts section of the Visitors overview: carts left in the
 * period, how many a message reached, how many came back and how many it
 * recovered with their revenue, each against the earlier period; the same
 * as a funnel, by channel and by message; above them, what weakens recovery
 * when a rule finds something. The figures are pg_cart_recovery_period()
 * (includes/fn/cart_recovery_figures.php), the rules
 * pg_cart_recovery_weak_period() (includes/fn/cart_recovery_weak.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_VISITORS_SCREEN')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/visitors/cards.php');

/**
 * The section; '' without commerce or before the touch table exists.
 *
 * @param array $period pg_visitor_period()
 * @param array $user   validate_user()
 * @return string HTML
 */
function pg_visitors_section_cart_recovery(array $period, array $user)
{
    if (!defined('ECOMMERCE') || (ECOMMERCE != true) || !pg_cart_recovery_ready()) {
        return '';
    }

    $now = pg_cart_recovery_period((int) $period['from_ts'], (int) $period['to_ts']);
    $before = $period['compare']
        ? pg_cart_recovery_period((int) $period['previous_from_ts'], (int) $period['previous_to_ts'])
        : null;

    $sections = pg_visitors_sections();
    $title = $sections['cart_recovery'];

    if ($now['left'] < 1) {
        return pg_visitors_cards('cart_recovery', $title, pg_visitors_card($title, pg_visitors_empty(lang('No cart was left in this period.'))));
    }

    $figures = array();

    foreach (pg_visitors_cart_recovery_tiles($now, $before) as $tile) {
        $figures[] = array(
            'label'  => $tile['label'],
            'icon'   => $tile['icon'],
            'tone'   => $tile['tone'],
            'value'  => ($tile['format'] === 'money') ? pg_visitors_cart_recovery_money($tile['value']) : pg_format_number($tile['value'], 0),
            'now'    => $tile['value'],
            'before' => $tile['before'],
            'lower'  => !empty($tile['lower_is_better']),
            'under'  => $tile['note'],
        );
    }

    $cards = pg_visitors_overview_figures($figures, $period);
    $weak = pg_cart_recovery_weak_period($now, (int) $period['from_ts'], (int) $period['to_ts']);

    if ($weak) {
        $cards .= '
            <section class="pg-card pg-visitors-attention" aria-labelledby="pg_visitors_weak_heading">
                ' . pg_visitors_overview_head('pg_visitors_weak_heading', lang('What weakens recovery'), pg_format_number(count($weak), 0), '', 3) . '
                ' . pg_visitors_cart_recovery_weak_list($weak) . '
            </section>';
    }

    $cards .= '<div class="pg-visitors-pair">'
        . pg_visitors_card(
            lang('From left to recovered'),
            pg_visitors_card_bars(pg_visitors_card_bar_rows(pg_visitors_cart_recovery_funnel($now)), lang('From left to recovered'))
        )
        . pg_visitors_card_table(
            lang('Recovered carts by channel'),
            pg_visitors_cart_recovery_headings(lang('Channel')),
            pg_visitors_cart_recovery_channel_rows($now['channels']),
            array('hide_first' => true)
        )
        . '</div>'
        . pg_visitors_card_table(
            lang('Recovered carts by message'),
            array_merge(
                array(lang('Message'), lang('Channel'), array('label' => lang('Sent'), 'end' => true)),
                array_slice(pg_visitors_cart_recovery_headings(''), 1)
            ),
            pg_visitors_cart_recovery_message_rows($now['messages']),
            array('hide_first' => true, 'limit' => PG_VISITORS_LIST_ROWS)
        )
        . '<p class="pg-visitors-cards-note">' . h(lang('A cart is left 6 hours after it was started. It counts as recovered when it is completed within 7 days of the last message it got.')) . '</p>';

    return pg_visitors_cards('cart_recovery', $title, $cards);
}

/**
 * Money in minor units as the base currency's text.
 *
 * @param int $minor_units
 * @return string
 */
function pg_visitors_cart_recovery_money($minor_units)
{
    return pg_money_text((int) $minor_units / 100, defined('BASE_CURRENCY_SYMBOL') ? BASE_CURRENCY_SYMBOL : '');
}

/**
 * The figures: label, value, the earlier value, format, the note under it
 * (the share of the step before) and, for the left carts only,
 * lower_is_better. Pure.
 *
 * @param array      $now    pg_cart_recovery_figures()
 * @param array|null $before the earlier period's, or null
 * @return array
 */
function pg_visitors_cart_recovery_tiles(array $now, $before)
{
    $earlier = function ($name) use ($before) {
        return is_array($before) ? (int) $before[$name] : null;
    };

    $share = function ($part, $base, $text) {
        $rate = pg_cart_recovery_rate($part, $base);

        return ($rate === null) ? '' : lang(array('string' => $text, 'vars' => array(pg_format_number($rate, 1))));
    };

    return array(
        // More left carts is worse news, so a rise is drawn as a fall.
        array('label' => lang('Left carts'), 'icon' => 'bi-cart-x', 'tone' => 'amber', 'value' => (int) $now['left'], 'before' => $earlier('left'), 'format' => 'number', 'note' => '', 'lower_is_better' => true),
        array('label' => lang('Reached'), 'icon' => 'bi-envelope', 'tone' => 'blue', 'value' => (int) $now['reached'], 'before' => $earlier('reached'), 'format' => 'number', 'note' => $share($now['reached'], $now['left'], '{var:1}% of left carts')),
        array('label' => lang('Came back'), 'icon' => 'bi-arrow-return-left', 'tone' => 'violet', 'value' => (int) $now['returned'], 'before' => $earlier('returned'), 'format' => 'number', 'note' => $share($now['returned'], $now['reached'], '{var:1}% of reached')),
        array('label' => lang('Recovered'), 'icon' => 'bi-cart-check', 'tone' => 'teal', 'value' => (int) $now['recovered'], 'before' => $earlier('recovered'), 'format' => 'number', 'note' => $share($now['recovered'], $now['reached'], '{var:1}% of reached')),
        array('label' => lang('Recovered revenue'), 'icon' => 'bi-cash-stack', 'tone' => 'blue', 'value' => (int) $now['revenue'], 'before' => $earlier('revenue'), 'format' => 'money', 'note' => ''),
    );
}

/**
 * The funnel as bar rows, each with its share of the left carts. Pure.
 *
 * @param array $now pg_cart_recovery_figures()
 * @return array rows for pg_visitors_card_bar_rows()
 */
function pg_visitors_cart_recovery_funnel(array $now)
{
    $rows = array();

    foreach (array('left' => lang('Left carts'), 'reached' => lang('Reached'), 'returned' => lang('Came back'), 'recovered' => lang('Recovered')) as $name => $label) {
        $rate = pg_cart_recovery_rate($now[$name], $now['left']);

        $rows[] = array(
            'label' => $label,
            'value' => (int) $now[$name],
            'figure' => pg_format_number($now[$name], 0),
            'share' => ($rate === null) ? '' : pg_visitors_percent($rate, 0),
        );
    }

    return $rows;
}

/**
 * The figure headings shared by the channel and the message tables.
 *
 * @param string $first the first column's heading
 * @return array
 */
function pg_visitors_cart_recovery_headings($first)
{
    return array(
        $first,
        array('label' => lang('Reached'), 'end' => true),
        array('label' => lang('Came back'), 'end' => true),
        array('label' => lang('Recovered'), 'end' => true),
        array('label' => lang('Revenue'), 'end' => true),
    );
}

/**
 * A channel's name. Pure.
 *
 * @param string $channel
 * @return string
 */
function pg_visitors_cart_recovery_channel_label($channel)
{
    $labels = array(
        'email'    => lang('E-mail'),
        'whatsapp' => lang('WhatsApp'),
        'sms'      => lang('SMS'),
        'page'     => lang('Offer on a page'),
    );

    return isset($labels[$channel]) ? $labels[$channel] : (string) $channel;
}

/**
 * The figure cells of a row: reached, came back, recovered, revenue. Pure.
 *
 * @param array $row
 * @return array
 */
function pg_visitors_cart_recovery_cells(array $row)
{
    return array(
        array('html' => h(pg_format_number($row['reached'], 0)), 'sort' => (int) $row['reached']),
        array('html' => h(pg_format_number($row['returned'], 0)), 'sort' => (int) $row['returned']),
        array('html' => h(pg_format_number($row['recovered'], 0)), 'sort' => (int) $row['recovered']),
        array('html' => h(pg_visitors_cart_recovery_money($row['revenue'])), 'sort' => (int) $row['revenue']),
    );
}

/**
 * The channel table's rows. Pure.
 *
 * @param array $channels pg_cart_recovery_figures()['channels']
 * @return array
 */
function pg_visitors_cart_recovery_channel_rows(array $channels)
{
    $rows = array();

    foreach ($channels as $channel => $row) {
        $rows[] = array_merge(array(pg_visitors_cart_recovery_channel_label($channel)), pg_visitors_cart_recovery_cells($row));
    }

    return $rows;
}

/**
 * The message table's rows, the most recovered revenue first, then the most
 * carts reached. Pure.
 *
 * @param array $messages pg_cart_recovery_period()['messages']
 * @return array
 */
function pg_visitors_cart_recovery_message_rows(array $messages)
{
    usort($messages, function ($a, $b) {
        if ((int) $a['revenue'] !== (int) $b['revenue']) {
            return ((int) $b['revenue'] < (int) $a['revenue']) ? -1 : 1;
        }

        return (int) $b['reached'] - (int) $a['reached'];
    });

    $rows = array();

    foreach ($messages as $message) {
        $rows[] = array_merge(
            array(
                isset($message['label']) ? (string) $message['label'] : '',
                pg_visitors_cart_recovery_channel_label($message['channel']),
                array('html' => h(pg_format_number($message['sent'], 0)), 'sort' => (int) $message['sent']),
            ),
            pg_visitors_cart_recovery_cells($message)
        );
    }

    return $rows;
}

/**
 * A checkout step's name. Pure.
 *
 * @param string $step pg_cart_recovery_weak_steps()
 * @return string
 */
function pg_visitors_cart_recovery_step_label($step)
{
    $labels = array(
        'cart'     => lang('the cart'),
        'shipping' => lang('the shipping address'),
        'billing'  => lang('the billing details'),
        'payment'  => lang('the payment'),
    );

    return isset($labels[$step]) ? $labels[$step] : (string) $step;
}

/**
 * The text of a finding of pg_cart_recovery_weak().
 *
 * @param array $finding
 * @return string plain text
 */
function pg_visitors_cart_recovery_weak_text(array $finding)
{
    $count = function ($value) {
        return pg_format_number((int) $value, 0);
    };

    switch ($finding['rule']) {

        case 'unreachable':
            if ((int) $finding['no_consent'] === 0) {
                return lang(array('string' => '{var:1} of {var:2} left carts ({var:3} %) could not be reached: they have no e-mail address.', 'vars' => array($count($finding['carts']), $count($finding['left']), $finding['percent'])));
            }

            if ((int) $finding['no_address'] === 0) {
                return lang(array('string' => '{var:1} of {var:2} left carts ({var:3} %) could not be reached: they have no consent to commercial mail.', 'vars' => array($count($finding['carts']), $count($finding['left']), $finding['percent'])));
            }

            return lang(array('string' => '{var:1} of {var:2} left carts ({var:3} %) could not be reached: {var:4} with no e-mail address, {var:5} with no consent to commercial mail.', 'vars' => array($count($finding['carts']), $count($finding['left']), $finding['percent'], $count($finding['no_address']), $count($finding['no_consent']))));

        case 'stalled':
            $text = lang(array('string' => '{var:1} of {var:2} carts that came back were not recovered: {var:3} are still open, {var:4} were completed after the 7 days.', 'vars' => array($count($finding['carts']), $count($finding['returned']), $count($finding['open']), $count($finding['late']))));

            if ($finding['step'] !== '') {
                $text .= ' ' . lang(array('string' => 'Most open ones stopped at {var:1}.', 'vars' => array(pg_visitors_cart_recovery_step_label($finding['step']))));
            }

            return $text;

        case 'late':
            return lang(array('string' => 'The first message reached {var:1} of {var:2} open carts ({var:3} %) more than a day after they were left.', 'vars' => array($count($finding['carts']), $count($finding['timed']), $finding['percent'])));

        case 'stock':
            return lang(array('string' => '{var:1} of {var:2} left carts ({var:3} %) hold a product that is out of stock.', 'vars' => array($count($finding['carts']), $count($finding['left']), $finding['percent'])));

        case 'message':
            return lang(array('string' => '{var:1} ({var:2}) was sent {var:3} times, but only {var:4} of the {var:5} carts it reached came back ({var:6} %).', 'vars' => array($finding['label'], pg_visitors_cart_recovery_channel_label($finding['channel']), $count($finding['sent']), $count($finding['returned']), $count($finding['reached']), $finding['percent'])));
    }

    return '';
}

/**
 * The findings as the lines of an attention card.
 *
 * @param array $findings pg_cart_recovery_weak()
 * @return string HTML
 */
function pg_visitors_cart_recovery_weak_list(array $findings)
{
    $icons = array(
        'unreachable' => 'bi-envelope-slash',
        'stalled'     => 'bi-sign-stop',
        'late'        => 'bi-hourglass-split',
        'stock'       => 'bi-box-seam',
        'message'     => 'bi-envelope-exclamation',
    );

    $items = '';

    foreach ($findings as $finding) {
        $icon = isset($icons[$finding['rule']]) ? $icons[$finding['rule']] : 'bi-exclamation-triangle';

        $items .= '
            <li class="is-' . h($finding['rule']) . '">
                <span class="pg-icon-tile pg-tone-amber" aria-hidden="true"><i class="bi ' . $icon . '"></i></span>
                <span class="pg-visitors-attention-text">' . h(pg_visitors_cart_recovery_weak_text($finding)) . '</span>
            </li>';
    }

    return '<ul class="pg-visitors-attention-list">' . $items . '</ul>';
}
