<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The screens' parts of the move to another base currency: the question
 * Create and Edit Currency ask when a changed base has to be answered first
 * (pg_base_move_question()), and the card of Edit Currency that says how far
 * the move is and, after its end, what it did (pg_base_move_card()). What
 * they show is read in includes/fn/base_move_door.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_door.php');

/**
 * One line of a list of effects.
 *
 * @param string $kind  keep, go, info
 * @param string $text  plain text
 * @param string $line  a second line, HTML
 * @return string
 */
function pg_base_move_effect($kind, $text, $line = '')
{
    $icons = array('keep' => 'bi-check-circle-fill', 'go' => 'bi-exclamation-circle-fill', 'info' => 'bi-info-circle-fill');

    return '<li class="pg-effect pg-effect-' . $kind . '"><i class="bi ' . $icons[$kind] . '" aria-hidden="true"></i><div>' . h($text)
        . (($line !== '') ? '<span class="pg-effect-line">' . $line . '</span>' : '') . '</div></li>';
}

/**
 * A titled list of effects.
 *
 * @param string $title
 * @param string $lines  pg_base_move_effect() lines
 * @return string
 */
function pg_base_move_effects($title, $lines)
{
    return ($lines === '') ? '' : '
                        <h3 class="pg-group-label mt-5">' . h($title) . '</h3>
                        <ul class="pg-card-inner pg-effects">' . $lines . '</ul>';
}

/**
 * Counted records in a line: "Products 27, Offers 3"; a name without a count
 * where nothing was counted.
 *
 * @param array $told  name => count or null
 * @return string  HTML
 */
function pg_base_move_counts(array $told)
{
    $parts = array();

    foreach ($told as $name => $count) {
        $parts[] = '<span class="text-nowrap">' . h($name) . (($count === null) ? '' : ' <strong class="pg-tabular">' . h(pg_format_number($count, 0)) . '</strong>') . '</span>';
    }

    return implode(', ', $parts);
}

/**
 * The lists of what a move converts and what to look at by hand, the same
 * before it and after its end.
 *
 * @param array $told  converts, by_hand (pg_base_move_outlook(),
 *                     pg_base_move_result())
 * @param bool  $done  the move is over
 * @return string
 */
function pg_base_move_lists(array $told, $done)
{
    $names = pg_base_move_part_names();
    $converts = '';
    $by_hand = '';

    foreach ($told['converts'] as $part => $counts) {
        $converts .= pg_base_move_effect($done ? 'keep' : 'info', $names[$part], pg_base_move_counts($counts));
    }

    foreach ($told['by_hand'] as $item) {
        $by_hand .= pg_base_move_effect('go', $item['name'] . (($item['count'] === null) ? '' : ' (' . pg_format_number($item['count'], 0) . ')'),
            h($item['text']) . ' <a href="' . h($item['url']) . '" target="_blank" rel="noopener">' . h(lang('View')) . '</a>');
    }

    $leaves = '';

    foreach ($told['leaves'] ?? array() as $sentence) {
        $leaves .= pg_base_move_effect('keep', $sentence);
    }

    return pg_base_move_effects($done ? lang('Converted') : lang('What is converted'), $converts)
        . pg_base_move_effects(lang('What stays as it is'), $leaves)
        . pg_base_move_effects(lang('What to look at by hand'), $by_hand);
}

/**
 * The question of a changed base currency, a form of its own that carries
 * what was typed on the currency's screen.
 *
 * @param array  $ask     pg_base_move_ask()
 * @param string $action  the screen the form is posted to
 * @param array  $fields  the currency's form, name => value
 * @return string
 */
function pg_base_move_question(array $ask, $action, array $fields)
{
    $change = $ask['change'];
    $old = $change['old'];
    $new = $change['new'];
    $hidden = '';

    foreach ($fields as $name => $value) {
        $hidden .= '<input type="hidden" name="' . h($name) . '" value="' . h((string) $value) . '">';
    }

    $choice = function ($value, $tone, $icon, $title, $text, $disabled = false) {
        return '
                            <div class="form-field form-field-card">
                                <input class="radio" type="radio" id="base_change_' . $value . '" name="base_change" value="' . $value . '" required aria-describedby="base_change_' . $value . '_help"' . ($disabled ? ' disabled' : '') . '>
                                <label class="pg-start-head" for="base_change_' . $value . '"><span class="pg-icon-tile pg-tone-' . $tone . '" aria-hidden="true"><i class="bi ' . $icon . '"></i></span><strong>' . h($title) . '</strong><span class="pg-start-mark" aria-hidden="true"><i class="bi bi-check"></i></span></label>
                                <div class="form-text" id="base_change_' . $value . '_help">' . h($text) . '</div>
                            </div>';
    };

    $refused = ($ask['refused'] !== '');
    $move = '';

    if (!$refused) {
        $meanwhile = pg_base_move_effect('go', lang('The shop takes no order until its prices are converted.'), h(lang('For a small shop that is seconds, for a large one some minutes. A payment that has started goes through.')))
            . pg_base_move_effect('go', lang('Accounting takes no entries until its records are converted.'), h(lang('An order paid meanwhile is not invoiced by itself: make its invoice by hand.')))
            . pg_base_move_effect('info', lang('Close other open screens first.'), h(lang('A form opened before the move and saved after it writes the old figures. A price typed anew as the same number while the conversion runs is converted too.')))
            . pg_base_move_effect('info', lang('Programs that read the shop over the API get old figures until their part is converted.'))
            . (pg_schema_has('erp_invoices') && !(defined('ERP_FX_ENABLED') && ERP_FX_ENABLED)
                ? pg_base_move_effect('info', lang(array('string' => 'Selling in foreign currency is switched on in accounting, as its old records stay in {var:1}.', 'vars' => array($old)))) : '');

        if ($ask['stopped'] !== '') {
            $meanwhile .= pg_base_move_effect('go', $ask['stopped'], h(lang('The conversion needs it to go on by itself. Without it, stay on the next screen after saving and press Go On Now: the page then carries on to the end.')));
        }

        $rate_day = ((int) $ask['rate_day'] > 0)
            ? lang(array('string' => 'It is the exchange rate saved on {var:1}, last changed on {var:2}. To use another, cancel, save the rate on the currency, then make it the base.', 'vars' => array($new, get_absolute_time(array('timestamp' => $ask['rate_day'], 'type' => 'date', 'size' => 'long', 'format' => 'plain_text')))))
            : lang(array('string' => 'It is the exchange rate saved on {var:1}. To use another, cancel, save the rate on the currency, then make it the base.', 'vars' => array($new)));

        $move = '
                <section class="pg-card p-5 mb-7" id="base_change_move_about" aria-labelledby="base_change_move_title">
                    <h2 class="pg-title-section" id="base_change_move_title">' . h(lang(array('string' => 'If the shop moves to {var:1}', 'vars' => array($new)))) . '</h2>
                    <div class="pg-card-inner mt-5">
                        <div class="pg-value-row"><span class="pg-icon-tile pg-tone-blue" aria-hidden="true"><i class="bi bi-currency-exchange"></i></span>
                            <span class="pg-value-row-text"><span class="pg-value-row-name pg-tabular">' . h('1 ' . $old . ' = ' . rtrim(rtrim(pg_format_number((float) $change['rate'], PG_STORE_CURRENCY_RATE_DECIMALS), '0'), '.,') . ' ' . $new) . '</span>
                            <span class="pg-value-row-line">' . h(lang(array('string' => '{var:1} becomes {var:2}.', 'vars' => $ask['example']))) . ' ' . h($rate_day) . '</span></span></div>
                    </div>' . pg_base_move_lists($ask['outlook'], false) . pg_base_move_effects(lang('While it runs'), $meanwhile) . '
                    <div class="alert theme-warning mt-5 mb-0">
                        <p class="mb-3">' . h(lang('The move cannot be taken back once it has started. Take a backup first.')) . ' <a href="backups.php" target="_blank" rel="noopener">' . h(lang('Open Backups')) . '</a></p>
                        <label class="d-flex align-items-start gap-3" for="base_change_sure"><input type="checkbox" class="pg-checkbox" id="base_change_sure" name="base_change_sure" value="1"><span>' . h(lang(array('string' => 'I understand that the move from {var:1} to {var:2} cannot be taken back.', 'vars' => array($old, $new)))) . '</span></label>
                    </div>
                </section>';
    }

    return '
                <form action="' . h($action) . '" method="post" class="disable_shortcut" id="base_change_form">
                    ' . get_token_field() . $hidden . '
                    <input type="hidden" name="base_change_asked" value="1">
                    <input type="hidden" name="base_change_rate" value="' . h($change['rate']) . '">
                <section class="pg-card p-5 mb-7" aria-labelledby="base_change_title">
                    <h2 class="pg-title-section" id="base_change_title">' . h(lang(array('string' => 'The base currency changes from {var:1} to {var:2}. Which is the case?', 'vars' => array($old, $new)))) . '</h2>
                    <p class="pg-card-sub mb-5">' . h(lang('The shop has orders, balances or accounting records, so nothing is saved before you choose.')) . '</p>
                    <fieldset><legend class="visually-hidden">' . h(lang('Which is the case?')) . '</legend>
                        <div class="pg-start pg-start-choice">'
                            . $choice('move', 'blue', 'bi-arrow-left-right', lang(array('string' => 'From today we trade in {var:1}', 'vars' => array($new))),
                                lang(array('string' => 'Prices and balances are converted to {var:1}. Past orders stay in {var:2}.', 'vars' => array($new, $old))), $refused)
                            . $choice('correction', 'gray', 'bi-pencil-square', lang('The currency was wrong all along'),
                                lang(array('string' => 'Nothing is converted. Every amount keeps its figure and is read in {var:1}, past orders too.', 'vars' => array($new)))) . '
                        </div>
                    </fieldset>
                    ' . ($refused ? '<div class="alert theme-warning mt-5 mb-0" id="base_change_refused">' . h($ask['refused']) . '</div>' : '') . '
                </section>' . $move . '
                    <div class="d-flex flex-wrap justify-content-end gap-3 mb-7">
                        <a href="view_currencies.php" class="pg-button pg-button-quiet">' . h(lang('Cancel')) . '</a>
                        <button type="submit" class="pg-button pg-button-fill">' . h(lang('Save and change the base currency')) . '</button>
                    </div>
                </form>
                <script>
                (function () {
                    // The confirmation is asked of the move alone.
                    var form = document.getElementById("base_change_form");
                    var sure = document.getElementById("base_change_sure");

                    if (form && sure) {
                        form.addEventListener("change", function () {
                            sure.required = form.elements.base_change.value === "move";
                        });
                    }
                })();
                </script>';
}

/**
 * The card of Edit Currency: how far a move under way is, with the button
 * that carries it on in the request; of the last one that ended, on the base
 * currency's screen, what it converted and what to look at by hand.
 *
 * @param int  $currency_id
 * @param bool $is_base     the screen is the base currency's
 * @param bool $go_on       the button was pressed: the page presses it again
 *                          until the move is through
 * @return string  '' when there is nothing to show
 */
function pg_base_move_card($currency_id, $is_base, $go_on = false)
{
    // A save that was killed before it wrote the base started nothing.
    pg_base_move_orphan_drop();
    $move = pg_base_move_decode((string) pg_base_move_read());
    $open = pg_base_move_is_open($move);

    if (($move === null) || (!$open && !$is_base)) {
        return '';
    }

    $title = $open
        ? lang(array('string' => 'The shop is moving from {var:1} to {var:2}', 'vars' => array($move['old'], $move['new'])))
        : lang(array('string' => 'The shop moved from {var:1} to {var:2}.', 'vars' => array($move['old'], $move['new'])));

    if (!$open) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_told.php');

        return '
                <details class="pg-card p-5 mb-7" id="base_move_done"' . ((time() - (int) $move['finished'] < 86400) ? ' open' : '') . '>
                    <summary class="pg-title-section">' . h($title) . '</summary>
                    <p class="pg-card-sub">' . h(lang(array('string' => 'On {var:1}, at the rate 1 {var:2} = {var:3} {var:4}.', 'vars' => array(get_absolute_time(array('timestamp' => $move['at'], 'type' => 'date', 'size' => 'long', 'format' => 'plain_text')), $move['old'], rtrim(rtrim(pg_format_number((float) $move['rate'], PG_STORE_CURRENCY_RATE_DECIMALS), '0'), '.,'), $move['new'])))) . '</p>'
                    . pg_base_move_lists(pg_base_move_result($move), true) . '
                </details>';
    }

    $names = pg_base_move_part_names();
    $pills = array('done' => array('teal', lang('Converted')), 'now' => array('blue', lang('Under way')), 'waits' => array('gray', lang('Waiting')));
    $rows = '';

    foreach (pg_base_move_part_states($move) as $part => $state) {
        $rows .= '
                        <div class="pg-value-row"><span class="pg-value-row-text"><span class="pg-value-row-name">' . h($names[$part]) . '</span></span><span class="pg-pill pg-tone-' . $pills[$state][0] . '">' . h($pills[$state][1]) . '</span></div>';
    }

    $held = pg_base_move_part_open($move, pg_base_move_sale_part());
    $stopped = pg_base_move_job_text();

    // A stuck move has its own alert and button above (pg_base_move_sale_card()).
    $button = pg_base_move_sale_stuck($move, time()) ? '' : '
                    <form action="edit_currency.php" method="post" class="disable_shortcut mt-5" id="base_move_go_on">
                        ' . get_token_field() . '
                        <input type="hidden" name="id" value="' . (int) $currency_id . '">
                        <input type="hidden" name="submit_base_move_on" value="1">
                        <button type="submit" class="pg-button pg-button-quiet">' . h(lang('Go On Now')) . '</button>
                    </form>' . ($go_on ? '
                    <script>
                    window.setTimeout(function () { document.getElementById("base_move_go_on").submit(); }, 1000);
                    </script>' : '');

    return '
                <section class="pg-card p-5 mb-7" id="base_move_open" aria-labelledby="base_move_open_title">
                    <h2 class="pg-title-section" id="base_move_open_title">' . h($title) . '</h2>
                    <p class="pg-card-sub mb-5">' . h($held ? lang('The shop takes no order until the prices and the settings are converted.') : lang('The prices are converted and the shop takes orders.')) . ' '
                        . h($go_on ? lang('Leave this page open: it carries on by itself to the end.')
                            : (($stopped !== '') ? $stopped . ' ' . lang('Press Go On Now and leave the page open until the move is complete.') : lang('The scheduled job carries on by itself; you can leave this page.'))) . '</p>
                    <div class="pg-card-inner">' . $rows . '
                    </div>' . $button . '
                </section>';
}
