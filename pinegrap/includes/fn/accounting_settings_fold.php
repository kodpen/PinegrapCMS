<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Accounting as folded rows (includes/settings/fold.php): the
 * rows' order, names and icons, and each part's one line of state with its
 * pill. The ERP's fields are cut by topic into Documents, Sales, Web orders,
 * Customer accounts, Foreign currency and Reminders and notices; the module's
 * other cards follow as rows of their own. The pg_accounting_fold_<part>()
 * lines are pure but for lang(); includes/settings/accounting.php reads the
 * facts they take.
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
 * The rows' keys in reading order. A key is its card's id without pgset-.
 *
 * @return string[]
 */
function pg_accounting_fold_order()
{
    return array(
        'erp', 'erp-sales', 'erp-orders', 'auto-receipts', 'erp-accounts', 'erp-currency', 'erp-notices',
        'invoice', 'erp-rules', 'fiscal-year', 'late-fee', 'remainder', 'efatura-threshold', 'stock-plan', 'erp-templates',
    );
}

/**
 * A row's name, icon and tone.
 *
 * @param string $key one of pg_accounting_fold_order()
 * @return array name, icon, tone
 */
function pg_accounting_fold_face($key)
{
    switch ($key) {
        case 'erp':
            return array('name' => lang('Documents'), 'icon' => 'bi-file-earmark-text', 'tone' => 'pg-tone-blue');
        case 'erp-sales':
            return array('name' => lang('Sales'), 'icon' => 'bi-shop-window', 'tone' => 'pg-tone-shop');
        case 'erp-orders':
            return array('name' => lang('Web orders'), 'icon' => 'bi-bag-check', 'tone' => 'pg-tone-teal');
        case 'auto-receipts':
            return array('name' => lang('Automatic receipts'), 'icon' => 'bi-receipt', 'tone' => 'pg-tone-teal');
        case 'erp-accounts':
            return array('name' => lang('Customer accounts'), 'icon' => 'bi-person-vcard', 'tone' => 'pg-tone-violet');
        case 'erp-currency':
            return array('name' => lang('Foreign currency'), 'icon' => 'bi-currency-exchange', 'tone' => 'pg-tone-amber');
        case 'erp-notices':
            return array('name' => lang('Reminders and notices'), 'icon' => 'bi-bell', 'tone' => 'pg-tone-rose');
        case 'invoice':
            return array('name' => lang('E-Invoice'), 'icon' => 'bi-send-check', 'tone' => 'pg-tone-blue');
        case 'erp-rules':
            return array('name' => lang('Accounting rules'), 'icon' => 'bi-journal-check', 'tone' => 'pg-tone-violet');
        case 'fiscal-year':
            return array('name' => lang('Fiscal year'), 'icon' => 'bi-calendar3', 'tone' => 'pg-tone-blue');
        case 'late-fee':
            return array('name' => lang('Late payment fee'), 'icon' => 'bi-hourglass-split', 'tone' => 'pg-tone-rose');
        case 'remainder':
            return array('name' => lang('Small remainders'), 'icon' => 'bi-coin', 'tone' => 'pg-tone-violet');
        case 'efatura-threshold':
            return array('name' => lang('e-Fatura threshold'), 'icon' => 'bi-speedometer2', 'tone' => 'pg-tone-amber');
        case 'stock-plan':
            return array('name' => lang('Stock planning'), 'icon' => 'bi-box-seam', 'tone' => 'pg-tone-teal');
        default:
            return array('name' => lang('Document templates'), 'icon' => 'bi-filetype-html', 'tone' => 'pg-tone-gray');
    }
}

/**
 * The On or Off pill of a part one switch turns on.
 *
 * @param bool $on
 * @return array words, tone class
 */
function pg_accounting_fold_switch_pill($on)
{
    return $on ? array(lang('On'), 'pg-tone-teal') : array(lang('Off'), 'pg-tone-gray');
}

/**
 * Documents' line: the invoice series, how numbers run and the default
 * payment term.
 *
 * @param string $series       the invoice series; '' is stored while the module
 *                             is off, and issuing refuses it
 * @param string $number_style gib, year or continuous
 * @param int    $due_days     the default payment term in days
 * @return array line, pill, attention
 */
function pg_accounting_fold_documents($series, $number_style, $due_days)
{
    $series = trim((string) $series);
    $due_days = (int) $due_days;

    switch ((string) $number_style) {
        case 'year':
            $numbers = lang('numbers by year');
            break;
        case 'continuous':
            $numbers = lang('numbers never restart');
            break;
        default:
            $numbers = lang('numbers in the GİB shape');
    }

    $due = ($due_days > 0)
        ? lang(array('string' => 'due in {var:1} day{suffix:1}', 'vars' => $due_days, 'suffix' => array(($due_days === 1) ? '' : 's')))
        : lang('due on the invoice date');

    return array(
        'line'      => (($series !== '') ? lang(array('string' => 'Series {var:1}', 'vars' => array($series))) : lang('No invoice series')) . ' · ' . $numbers . ' · ' . $due,
        'pill'      => null,
        'attention' => false,
    );
}

/**
 * Sales' line: how the till shows prices, whether invoices move stock and
 * the walk-in sales account.
 *
 * @param string $till_prices     gross or net
 * @param bool   $stock_documents the Invoices change stock switch
 * @param string $walkin          the walk-in account's name, '' for none
 * @return array line, pill, attention
 */
function pg_accounting_fold_sales($till_prices, $stock_documents, $walkin)
{
    $walkin = trim((string) $walkin);

    return array(
        'line'      => ((($till_prices === 'net') ? lang('Till prices without tax') : lang('Till prices with tax'))
            . ' · ' . ($stock_documents ? lang('invoices change stock') : lang('invoices leave stock alone'))
            . ' · ' . (($walkin !== '') ? $walkin : lang('no walk-in account'))),
        'pill'      => null,
        'attention' => false,
    );
}

/**
 * The walk-in sales account kept as the select's picked option when it is
 * no longer in the list (made inactive, or no longer a customer): without it
 * the select falls back to None and a save of any other field wipes the
 * account. Pure.
 *
 * @param array       $accounts the listed accounts, each id and title
 * @param int         $id       the stored walk-in account's id
 * @param string|null $title    its title, null when the account is gone
 * @return string HTML, '' when nothing is to be added
 */
function pg_accounting_walkin_option($accounts, $id, $title)
{
    $id = (int) $id;

    if (($id <= 0) || ($title === null)) {
        return '';
    }

    foreach ((array) $accounts as $account) {
        if ((int) $account['id'] === $id) {
            return '';
        }
    }

    return '<option value="' . $id . '" selected>' . h((string) $title) . '</option>';
}

/**
 * Web orders' line: when a web order's invoice is issued, then whether it
 * is e-mailed. Before the upgrade added either, how shipping is taxed.
 *
 * While invoices are issued on their own, the line names every filter that
 * is on and the pill says On; issued from the order screen, Off.
 *
 * @param string|null $auto_invoice off, order_paid or order_shipped; null before its column
 * @param bool|null   $mail         the invoice e-mail switch; null before its column
 * @param string      $shipping_tax '', included or none
 * @param array       $filters      min (the smallest order as shown, '' for none),
 *                                  tax_number (bool), marketplace (bool)
 * @param string      $books_start  the day the books start as shown, '' for none
 * @return array line, pill, attention
 */
function pg_accounting_fold_orders($auto_invoice, $mail, $shipping_tax, $filters = array(), $books_start = '')
{
    $parts = array();

    if ($auto_invoice !== null) {
        if ($auto_invoice === 'order_paid') {
            $parts[] = lang('Invoiced once paid');
        } elseif ($auto_invoice === 'order_shipped') {
            $parts[] = lang('Invoiced once shipped');
        } else {
            $parts[] = lang('Invoiced from the order screen');
        }

        if ($auto_invoice !== 'off') {
            if ((string) ($filters['min'] ?? '') !== '') {
                $parts[] = lang(array('string' => 'orders from {var:1}', 'vars' => array((string) $filters['min'])));
            }

            if (!empty($filters['tax_number'])) {
                $parts[] = lang('buyers with a tax number');
            }

            if (!empty($filters['marketplace'])) {
                $parts[] = lang('marketplace orders too');
            }
        }

        if ($mail) {
            $parts[] = lang('e-mailed to the customer');
        }
    } elseif ($mail) {
        $parts[] = lang('Invoices e-mailed to the customer');
    } elseif ($shipping_tax === 'included') {
        $parts[] = lang('Shipping taxed at the goods\' rate');
    } elseif ($shipping_tax === 'none') {
        $parts[] = lang('Shipping not taxed');
    } else {
        $parts[] = lang('Shipping taxed by the store\'s country');
    }

    if ((string) $books_start !== '') {
        $parts[] = lang(array('string' => 'the books start on {var:1}', 'vars' => array((string) $books_start)));
    }

    $pill = ($auto_invoice !== null) ? pg_accounting_fold_switch_pill($auto_invoice !== 'off') : null;

    return array('line' => implode(' · ', $parts), 'pill' => $pill, 'attention' => false);
}

/**
 * Automatic receipts' line: how many payment methods have a till, or
 * that none is written. On without any, or with a till that can no longer be
 * used, the row asks for attention.
 *
 * @param bool $on
 * @param int  $named  payment methods with a till that can be used
 * @param int  $broken named tills that cannot be used any more
 * @return array line, pill, attention
 */
function pg_accounting_fold_auto_receipts($on, $named, $broken)
{
    if (!$on) {
        $line = lang('Receipts are recorded by hand');
    } elseif (((int) $named <= 0) && ((int) $broken <= 0)) {
        $line = lang('No till is named yet');
    } else {
        $line = lang(array('string' => 'A till is named for {var:1} payment method{suffix:1}', 'vars' => (int) $named, 'suffix' => array(((int) $named === 1) ? '' : 's')))
            . (((int) $broken > 0) ? ' · ' . lang(array('string' => '{var:1} till{suffix:1} cannot be used', 'vars' => (int) $broken, 'suffix' => array(((int) $broken === 1) ? '' : 's'))) : '');
    }

    return array(
        'line'      => $line,
        'pill'      => pg_accounting_fold_switch_pill((bool) $on),
        'attention' => (bool) $on && (((int) $named <= 0) || ((int) $broken > 0)),
    );
}

/**
 * Customer accounts' line: what a sale past the credit limit does, then
 * account prices in the store and paying on account when they are on.
 *
 * @param string|null $limit_mode   warn or block; null before its column
 * @param bool|null   $store_prices the Account prices in the store switch; null before its column
 * @param bool|null   $on_account   the Put it on my account switch; null before its column
 * @param string      $counter_mode warn or block for a counter sale; '' where it is not drawn
 * @return array line, pill, attention
 */
function pg_accounting_fold_accounts($limit_mode, $store_prices, $on_account, $counter_mode = '')
{
    $parts = array();

    if ($limit_mode !== null) {
        $parts[] = ($limit_mode === 'block') ? lang('Over the limit: refused') : lang('Over the limit: warned');

        if ($counter_mode === 'block') {
            $parts[] = lang('at the counter: refused');
        }

        if ($store_prices) {
            $parts[] = lang('account prices in the store');
        }

        if ($on_account) {
            $parts[] = lang('on account at checkout');
        }
    } else {
        if ($store_prices) {
            $parts[] = lang('Account prices in the store');
        }

        if ($on_account) {
            $parts[] = empty($parts) ? lang('On account at checkout') : lang('on account at checkout');
        }

        if (empty($parts)) {
            $parts[] = lang('List prices for everyone');
        }
    }

    return array('line' => implode(' · ', $parts), 'pill' => null, 'attention' => false);
}

/**
 * Foreign currency's line: Off with the base currency, or the currencies
 * allowed on documents.
 *
 * @param bool          $on     the foreign-currency switch
 * @param string        $base   the base currency's code
 * @param string[]      $codes  the currencies stored, the base left out
 * @param string[]|null $listed the currencies the row offers as ticks; a
 *                              stored one not among them is not ticked and
 *                              the next save drops it. Null: not checked.
 * @return array line, pill, attention
 */
function pg_accounting_fold_currency($on, $base, $codes, $listed = null)
{
    $base = strtoupper(trim((string) $base));
    $allowed = array();
    $offered = null;

    if ($listed !== null) {
        $offered = array();

        foreach ((array) $listed as $code) {
            $offered[] = strtoupper(trim((string) $code));
        }
    }

    foreach ((array) $codes as $code) {
        $code = strtoupper(trim((string) $code));

        if (($code !== '') && ($code !== $base) && !in_array($code, $allowed, true)
            && (($offered === null) || in_array($code, $offered, true))) {
            $allowed[] = $code;
        }
    }

    if (!$on) {
        $line = lang(array('string' => 'Off: everything in {var:1}', 'vars' => array($base)));
    } elseif (empty($allowed)) {
        $line = lang(array('string' => 'No currency picked beside {var:1}', 'vars' => array($base)));
    } else {
        $line = implode(', ', $allowed);
    }

    return array('line' => $line, 'pill' => pg_accounting_fold_switch_pill((bool) $on), 'attention' => false);
}

/**
 * Reminders and notices' line: when an overdue receivable is announced, or
 * No reminder, then how many notices as they happen are on.
 *
 * @param int      $days      the reminder threshold in days (0: off)
 * @param string   $frequency daily or weekly
 * @param int      $hour      0 to 23
 * @param int|null $notices   how many notices are switched on; null before their columns
 * @return array line, pill, attention
 */
function pg_accounting_fold_notices($days, $frequency, $hour, $notices)
{
    $days = (int) $days;
    $at = pg_form_output_time(sprintf('%02d:00', min(23, max(0, (int) $hour))));

    if ($days > 0) {
        $line = ($frequency === 'weekly')
            ? lang(array('string' => 'Overdue after {var:1} day{suffix:1}, weekly at {var:2}', 'vars' => array($days, $at), 'suffix' => array(($days === 1) ? '' : 's')))
            : lang(array('string' => 'Overdue after {var:1} day{suffix:1}, daily at {var:2}', 'vars' => array($days, $at), 'suffix' => array(($days === 1) ? '' : 's')));
    } else {
        $line = lang('No reminder');
    }

    if ($notices !== null) {
        $notices = (int) $notices;
        $line .= ' · ' . (($notices > 0)
            ? lang(array('string' => '{var:1} notice{suffix:1} on', 'vars' => $notices, 'suffix' => array(($notices === 1) ? '' : 's')))
            : lang('no notice on'));
    }

    // The pill is On while anything in the row sends: the reminder or a notice.
    return array('line' => $line, 'pill' => pg_accounting_fold_switch_pill(($days > 0) || ((int) $notices > 0)), 'attention' => false);
}

/**
 * E-Invoice's line: the provider in use and its connection. A provider
 * picked and not connected asks for attention.
 *
 * @param string $provider  the provider's name, '' for none
 * @param bool   $connected
 * @return array line, pill, attention
 */
function pg_accounting_fold_edoc($provider, $connected)
{
    $provider = trim((string) $provider);

    if ($provider === '') {
        return array('line' => lang('No e-document provider'), 'pill' => pg_accounting_fold_switch_pill(false), 'attention' => false);
    }

    if (!$connected) {
        return array(
            'line'      => lang(array('string' => '{var:1} is not connected', 'vars' => array($provider))),
            'pill'      => array(lang('Not connected'), 'pg-tone-amber'),
            'attention' => true,
        );
    }

    return array(
        'line'      => lang(array('string' => '{var:1} · connected', 'vars' => array($provider))),
        'pill'      => pg_accounting_fold_switch_pill(true),
        'attention' => false,
    );
}

/**
 * Accounting rules' line: how withheld VAT is reported and the exemption
 * code, where the rules are offered.
 *
 * @param bool   $editable  erp_settings_rules_editable()
 * @param bool   $net       withheld VAT taken off the calculated VAT
 * @param string $code      the exemption code, '' for none
 * @return array line, pill, attention
 */
function pg_accounting_fold_rules($editable, $net, $code)
{
    if (!$editable) {
        return array('line' => lang('VAT taken back is set with the expense categories'), 'pill' => null, 'attention' => false);
    }

    $code = trim((string) $code);

    return array(
        'line'      => ($net ? lang('Withheld VAT taken off') : lang('Withheld VAT shown beside'))
            . ' · ' . (($code !== '') ? lang(array('string' => 'exemption code {var:1}', 'vars' => array($code))) : lang('no exemption code')),
        'pill'      => null,
        'attention' => false,
    );
}

/**
 * The fiscal year's line: the day it starts on.
 *
 * @param string $start the day in words
 * @return array line, pill, attention
 */
function pg_accounting_fold_fiscal_year($start)
{
    return array(
        'line'      => lang(array('string' => 'Starts on {var:1}', 'vars' => array((string) $start))),
        'pill'      => null,
        'attention' => false,
    );
}

/**
 * Small remainders' line: the largest one that may be closed, or that none
 * is.
 *
 * @param int    $limit minor units of the base currency
 * @param string $shown the amount with its currency
 * @return array line, pill, attention
 */
function pg_accounting_fold_remainder($limit, $shown)
{
    $on = ((int) $limit > 0);

    return array(
        'line'      => $on ? lang(array('string' => 'Closed by hand up to {var:1}', 'vars' => array((string) $shown))) : lang('No remainder is closed'),
        'pill'      => pg_accounting_fold_switch_pill($on),
        'attention' => false,
    );
}

/**
 * Late payment fee's line: the monthly rate, or No fee.
 *
 * @param float  $rate  the monthly rate
 * @param string $shown the rate as the card writes it
 * @return array line, pill, attention
 */
function pg_accounting_fold_late_fee($rate, $shown)
{
    $on = ((float) $rate > 0);

    return array(
        'line'      => $on ? lang(array('string' => '{var:1}% a month', 'vars' => array((string) $shown))) : lang('No fee'),
        'pill'      => pg_accounting_fold_switch_pill($on),
        'attention' => false,
    );
}

/**
 * e-Fatura threshold's line: the two amounts System Status warns at; 0
 * switches a warning off.
 *
 * @param int    $web          the internet sales amount in minor units
 * @param int    $general      the all sales amount in minor units
 * @param string $web_shown    the internet sales amount as written
 * @param string $general_shown the all sales amount as written
 * @return array line, pill, attention
 */
function pg_accounting_fold_threshold($web, $general, $web_shown, $general_shown)
{
    $web = (int) $web;
    $general = (int) $general;

    if (($web <= 0) && ($general <= 0)) {
        return array('line' => lang('No warning'), 'pill' => pg_accounting_fold_switch_pill(false), 'attention' => false);
    }

    return array(
        'line'      => lang(array('string' => 'Internet sales {var:1} · all sales {var:2}', 'vars' => array(
            ($web > 0) ? (string) $web_shown : lang('off'),
            ($general > 0) ? (string) $general_shown : lang('off'),
        ))),
        'pill'      => pg_accounting_fold_switch_pill(true),
        'attention' => false,
    );
}

/**
 * Stock planning's line: the safety, cover and dead-stock days.
 *
 * @param int $safety
 * @param int $cover
 * @param int $dead
 * @return array line, pill, attention
 */
function pg_accounting_fold_stock_plan($safety, $cover, $dead)
{
    return array(
        'line'      => lang(array('string' => 'Safety {var:1} days · cover {var:2} days · dead stock after {var:3} days', 'vars' => array((int) $safety, (int) $cover, (int) $dead))),
        'pill'      => null,
        'attention' => false,
    );
}

/**
 * Document templates' line: how many documents print a saved template.
 *
 * @param int $saved the documents with a saved template
 * @param int $total the documents listed
 * @return array line, pill, attention
 */
function pg_accounting_fold_templates($saved, $total)
{
    $saved = (int) $saved;

    return array(
        'line'      => ($saved > 0)
            ? lang(array('string' => '{var:1} of {var:2} documents print a saved template', 'vars' => array($saved, (int) $total)))
            : lang('Every document prints the built-in template'),
        'pill'      => null,
        'attention' => false,
    );
}

/* ---------------------------------------------------------------------------
   Inside the rows: the pane's switch and radio rows
   --------------------------------------------------------------------------- */

/**
 * A pg-switch with its label and at most one line of help, as every switch
 * inside an Accounting row is drawn. Pure.
 *
 * @param string $name  the field's name and id
 * @param bool   $on    it is on
 * @param string $label plain text
 * @param string $help  plain text, '' for none
 * @return string HTML, a full-width cell
 */
function pg_accounting_settings_switch($name, $on, $label, $help = '')
{
    return '
                    <div class="col-12" id="' . h($name) . '_cell">
                        <div class="d-flex align-items-center gap-5">
                            <input type="checkbox" class="pg-switch" value="1"' . ($on ? ' checked="checked"' : '') . ' id="' . h($name) . '" name="' . h($name) . '" data-pg-feedback-in="' . h($name) . '_cell"' . (($help !== '') ? ' aria-describedby="' . h($name) . '_help"' : '') . '/>
                            <label class="pg-text-2" for="' . h($name) . '">' . h($label) . '</label>
                        </div>' . (($help !== '') ? '
                        <p class="pg-field-help pg-text-meta fg-secondary mb-0" id="' . h($name) . '_help">' . h($help) . '</p>' : '') . '
                    </div>';
}

/**
 * A choice of a few as radio rows under their legend, each with its one
 * line, posting the values the select did; the choice's own line follows.
 * A radio's id is the name and its value, "default" for the empty one. Pure.
 *
 * @param string $name    the radios' name
 * @param string $legend  plain text
 * @param array  $options each value, label and line (plain text, '' for none), on
 * @param string $help    plain text, '' for none
 * @return string HTML, a full-width cell
 */
function pg_accounting_settings_choice($name, $legend, $options, $help = '')
{
    $rows = '';

    foreach ($options as $option) {
        $id = $name . '_' . (($option['value'] !== '') ? $option['value'] : 'default');
        $rows .= '
                            <div class="form-field">
                                <input value="' . h($option['value']) . '" class="radio" type="radio" id="' . h($id) . '" name="' . h($name) . '"' . (($option['line'] !== '') ? ' aria-describedby="' . h($id) . '_help"' : '') . ($option['on'] ? ' checked="checked"' : '') . '/>
                                <label for="' . h($id) . '">' . h($option['label']) . '</label>
                            </div>' . (($option['line'] !== '') ? '
                            <div class="form-text mb-3" id="' . h($id) . '_help">' . h($option['line']) . '</div>' : '');
    }

    return '
                    <div class="col-12">
                        <fieldset' . (($help !== '') ? ' aria-describedby="' . h($name) . '_help"' : '') . '><legend class="form-label pg-field-label">' . h($legend) . '</legend>' . $rows . '
                        </fieldset>' . (($help !== '') ? '
                        <p class="pg-field-help pg-text-meta fg-secondary mb-0" id="' . h($name) . '_help">' . h($help) . '</p>' : '') . '
                    </div>';
}

/**
 * One tick of a row of ticks, posting 1 when ticked, as a checkbox setting
 * the select or switch did. Pure.
 *
 * @param string $name  the field's name and id
 * @param bool   $on    it is ticked
 * @param string $label plain text
 * @return string HTML, an inline cell
 */
function pg_accounting_settings_tick($name, $on, $label)
{
    return '
                            <div class="form-field d-inline-grid me-5">
                                <input value="1" class="check" type="checkbox" id="' . h($name) . '" name="' . h($name) . '"' . ($on ? ' checked="checked"' : '') . '/>
                                <label for="' . h($name) . '">' . h($label) . '</label>
                            </div>';
}

/**
 * A row of ticks (pg_accounting_settings_tick()) under their legend, with
 * the group's one line under it. Pure.
 *
 * @param string $group  the group's id, naming its help line
 * @param string $legend plain text
 * @param string $ticks  the ticks' HTML
 * @param string $help   plain text, '' for none
 * @return string HTML, a full-width cell
 */
function pg_accounting_settings_ticks($group, $legend, $ticks, $help = '')
{
    return '
                    <div class="col-12">
                        <fieldset' . (($help !== '') ? ' aria-describedby="' . h($group) . '_help"' : '') . '><legend class="form-label pg-field-label">' . h($legend) . '</legend>' . $ticks . '
                        </fieldset>' . (($help !== '') ? '
                        <p class="pg-field-help pg-text-meta fg-secondary mb-0" id="' . h($group) . '_help">' . h($help) . '</p>' : '') . '
                    </div>';
}


/* ---------------------------------------------------------------------------
   "How does this work?": one line under a field, the rest in its row's drawer
   --------------------------------------------------------------------------- */

/**
 * Keeps a field's longer explanation for its row's "How does this work?"
 * drawer and gives back the one line drawn under the field. Pure.
 *
 * @param array  $guide the entries by row key, added to
 * @param string $row   the row's key (pg_accounting_fold_order())
 * @param string $title the field's label, plain text
 * @param string $line  the one line under the field, plain text
 * @param string $more  the whole explanation, plain text
 * @return string $line
 */
function pg_accounting_help(&$guide, $row, $title, $line, $more)
{
    $guide[$row][] = array('title' => (string) $title, 'text' => (string) $more);

    return (string) $line;
}

/**
 * The element id of a row's "How does this work?" drawer. Not pgset-: an id
 * starting so would end the card before it in the settings search index.
 *
 * @param string $row the row's key
 * @return string
 */
function pg_accounting_guide_id($row)
{
    return 'pg-acc-guide-' . preg_replace('/[^a-z0-9-]/', '', (string) $row);
}

/**
 * The button "How does this work?" at the top of a row's card. Pure but for
 * lang().
 *
 * @param string $row the row's key
 * @return string HTML, a full-width cell
 */
function pg_accounting_guide_button($row)
{
    $id = pg_accounting_guide_id($row);

    return '
                    <div class="col-12">
                        <button type="button" class="pg-button pg-button-ghost pg-button-sm" data-bs-toggle="drawer" data-bs-target="#' . h($id) . '" aria-controls="' . h($id) . '"><i class="bi bi-question-circle" aria-hidden="true"></i>' . h(lang('How does this work?')) . '</button>
                    </div>';
}

/**
 * The body of a row's "How does this work?" drawer: the numbered steps of a
 * job when the row has one, then each field's whole explanation under its
 * label. Pure but for lang().
 *
 * @param array  $entries     title, text, in the order the row draws them
 * @param string $steps_title the steps' group label, '' for none
 * @param array  $steps       title, text
 * @return string HTML
 */
function pg_accounting_guide_body($entries, $steps_title = '', $steps = array())
{
    $html = '';

    if (($steps_title !== '') && !empty($steps)) {
        $items = '';

        foreach ($steps as $step) {
            $items .= '
                        <li class="stepper-item active">
                            <div>
                                <div class="pg-field-label">' . h($step['title']) . '</div>
                                <div class="pg-text-2 fg-secondary">' . h($step['text']) . '</div>
                            </div>
                        </li>';
        }

        $html .= '<h4 class="pg-group-label">' . h($steps_title) . '</h4><ol class="stepper pg-stepper-cards mb-5">' . $items . '</ol>';
    }

    foreach ($entries as $entry) {
        $html .= '
                        <div class="mb-5">' . (($entry['title'] !== '') ? '
                            <div class="pg-field-label">' . h($entry['title']) . '</div>' : '') . '
                            <p class="pg-text-2 fg-secondary mb-0">' . h($entry['text']) . '</p>
                        </div>';
    }

    return $html;
}

/**
 * The steps that set a shop up to issue a web order's invoice on its own,
 * opening Web orders' drawer. Pure but for lang().
 *
 * @return array title, text
 */
function pg_accounting_auto_invoice_steps()
{
    return array(
        array('title' => lang('Switch the ERP module on'), 'text' => lang('Enable the ERP module stands at the top of this pane.')),
        array('title' => lang('Give invoices a series'), 'text' => lang('In Documents, write the letters every invoice number starts with.')),
        array('title' => lang('Pick the moment'), 'text' => lang('Under The invoice of a web order, choose once paid or once shipped, then Save.')),
        array('title' => lang('Narrow it if you need to'), 'text' => lang('A smallest amount or a tax number leaves the other orders to the order screen.')),
        array('title' => lang('Watch the bell'), 'text' => lang('An order that cannot be invoiced yet waits on its screen with the reason, and the panel bell names it.')),
    );
}

/**
 * The help of the ERP's own cards (includes/erp/settings_cards.php), drawn
 * on Site Settings › Accounting and on ERP Settings: each item's one line on
 * the card and its whole text for the card's "How does this work?" drawer.
 * Pure but for lang().
 *
 * @param string $card the card's row key: erp-rules, late-fee,
 *                     efatura-threshold, stock-plan
 * @return array key => title, line, more; empty for another key
 */
function pg_accounting_cards_help($card)
{
    switch ((string) $card) {
        case 'erp-rules':
            return array(
                'withholding' => array(
                    'title' => lang('VAT withheld on sales, in the VAT report and the accountant\'s pack'),
                    'line' => lang('The invoices carry the whole VAT either way; only the report\'s difference changes.'),
                    'more' => lang('The invoices do not change: they carry the whole VAT and the withheld part either way. Only the difference the report works out does.'),
                ),
                'exemption' => array(
                    'title' => lang('Exemption code for zero-rated lines'),
                    'line' => lang('Written on a 0% e-document line whose product has no code; ask your accountant which fits.'),
                    'more' => lang('A 0% line on an e-document has to say why it carries no VAT. A line takes its product\'s code when the product has one, otherwise this one; empty leaves the line without a code. Which code fits your sales is for your accountant to say.'),
                ),
            );

        case 'fiscal-year':
            return array(
                'intro' => array(
                    'title' => lang('Fiscal year'),
                    'line' => lang('Reports count the year from this day; changing it renumbers nothing.'),
                    'more' => lang('The day your firm\'s financial year begins, as your accountant has it. The years of the reports, and the start the reconciliation letter and the late payment fee propose, follow it. So do document numbers such as PGF-2026-0001: they start again on this day and print the year it fell in. Numbers in the GİB shape, quarters and the VAT report keep the calendar year. Changing the day renumbers nothing and rewrites no document.'),
                ),
            );

        case 'late-fee':
            return array(
                'intro' => array(
                    'title' => lang('Late payment fee'),
                    'line' => lang('A monthly rate on what a customer owes past the due date; nothing is charged by itself.'),
                    'more' => lang('A monthly rate on what a customer owes past the due date, counted day by day until it is paid. The account screen and the reconciliation letter screen show what an account has run up and write it on a sales invoice draft for you to check and issue; nothing is charged by itself.'),
                ),
            );

        case 'remainder':
            return array(
                'intro' => array(
                    'title' => lang('Small remainders'),
                    'line' => lang('A small amount left on an invoice that nobody will collect can be closed by hand, up to the amount set here.'),
                    'more' => lang('An invoice whose open remainder is at or under this amount shows the button Close the remainder. It writes one entry on the account, so the balance, the overdue list, the reminders and the late payment fee no longer count the remainder. Profit and loss shows it as given up, or as income when a supplier lets it go. The invoice and its tax do not change, and the entry can be taken back on the invoice. An invoice in another currency is compared at the rate it was booked at. Nothing is closed by itself.'),
                ),
            );

        case 'efatura-threshold':
            return array(
                'intro' => array(
                    'title' => lang('e-Fatura threshold'),
                    'line' => lang('System Status warns as this year\'s sales near the amounts that make e-Fatura compulsory.'),
                    'more' => lang('A seller outside e-Fatura must join it from the seventh month of the year after its gross sales reached one of these amounts. System Status weighs this year\'s completed orders against them and warns from four fifths on. The tax authority changes the amounts; enter the ones in force. 0 switches a warning off.'),
                ),
            );

        case 'stock-plan':
            return array(
                'intro' => array(
                    'title' => lang('Stock planning'),
                    'line' => lang('These days shape the nightly plan of when each product runs out and how many to order.'),
                    'more' => lang('Stock Planning works out every night, per product, when it runs out and how many to order. These days shape it from the next night on.'),
                ),
            );
    }

    return array();
}

/**
 * A row's "How does this work?" drawer on a screen outside Site Settings
 * (ERP Settings), drawn as the settings screen draws its drawers. Pure but
 * for lang().
 *
 * @param string $row  the row's key
 * @param string $name the card's name, plain text, under the title
 * @param string $body HTML, pg_accounting_guide_body()
 * @return string HTML
 */
function pg_accounting_guide_drawer($row, $name, $body)
{
    $id = pg_accounting_guide_id($row);
    $close = lang('Close');

    return '
    <dialog class="drawer drawer-end pg-set-drawer" id="' . h($id) . '" aria-labelledby="' . h($id . '_title') . '">
        <div class="drawer-header">
            <div class="flex-grow-1 min-w-0"><h5 class="drawer-title" id="' . h($id . '_title') . '">' . h(lang('How does this work?')) . '</h5><p class="small fg-2 mb-0 mt-1">' . h($name) . '</p></div>
            <button type="button" class="btn-close" data-bs-dismiss="drawer" aria-label="' . h($close) . '"></button>
        </div>
        <div class="drawer-body">' . $body . '</div>
    </dialog>';
}
