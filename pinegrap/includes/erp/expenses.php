<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - expenses.
 *
 * The receipts a business collects that are not purchase invoices from an
 * account: rent, electricity, fuel, a meal with a customer, a software
 * subscription. Each is one row with a date, a category, what it cost and the
 * VAT on it, kept in its own currency and in the base currency.
 *
 * An expense is paid now, from a till or bank account, or left to pay later
 * and paid from its own screen. Paying is a movement out of the till
 * (erp_cash_transactions, doc_type 'expense', doc_id the expense), written in
 * the same transaction as the expense's status, through erp_cash_post() like
 * every other till movement. Cancelling a paid expense turns that movement
 * round, dated today, the way a receipt is cancelled (doc_type 'cancel',
 * doc_id the movement), so the till book strikes it through with no special
 * case. Nothing touches an account's ledger: an expense is nobody's debt.
 *
 * The VAT on an expense is the store's to take back unless it says otherwise
 * (tax_deductible); the accountant's pack counts it with the purchases, and
 * the profit report counts the part that is not taken back as cost.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fiscal_year.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/on_behalf.php');

if (!defined('ERP_EXPENSE_FILE_MAX_BYTES')) {
    define('ERP_EXPENSE_FILE_MAX_BYTES', 10 * 1048576);
}

/**
 * The biggest file an ERP upload box takes: the box's own limit, or the
 * server's single-file limit (upload_max_filesize, held under
 * post_max_size) when that is lower. A box that states only its own limit
 * promises a size the server refuses before the screen sees it.
 *
 * @param int      $app_max    bytes, the box's own limit
 * @param int|null $server_max bytes, the server's; null reads pg_upload_limits()
 * @return int
 */
function erp_upload_max_bytes($app_max, $server_max = null)
{
    if ($server_max === null) {
        $limits = function_exists('pg_upload_limits') ? pg_upload_limits() : array();
        $server_max = (int) ($limits['file_max'] ?? 0);
    }

    $app_max = (int) $app_max;
    $server_max = (int) $server_max;

    if (($server_max > 0) && (($app_max <= 0) || ($server_max < $app_max))) {
        return $server_max;
    }

    return $app_max;
}

/**
 * A limit in megabytes for the "at most {var:1} MB" hints: whole when it is,
 * else to one decimal, so a 512 KB server limit does not read as 0 MB.
 *
 * @param int $bytes
 * @return string
 */
function erp_upload_mb_text($bytes)
{
    $mb = round(((int) $bytes) / 1048576, 1);

    return pg_format_number($mb, ($mb == floor($mb)) ? 0 : 1);
}

/**
 * What an ERP screen says when PHP threw its request away for being over
 * post_max_size (pg_post_body_discarded()): nothing typed arrived, so the
 * screen names the size that was sent and the most one request may carry.
 *
 * @param int|null $sent     bytes, the request's Content-Length; null reads it
 * @param int|null $post_max bytes, post_max_size; null reads pg_upload_limits()
 * @return string  Plain text
 */
function erp_upload_discarded_message($sent = null, $post_max = null)
{
    if ($sent === null) {
        $sent = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    }

    if ($post_max === null) {
        $limits = function_exists('pg_upload_limits') ? pg_upload_limits() : array();
        $post_max = (int) ($limits['post_max'] ?? 0);
    }

    return lang(array(
        'string' => 'Nothing was saved: the request was {var:1} and this server accepts at most {var:2} in one request. Choose a smaller file, or raise post_max_size and upload_max_filesize on the server.',
        'vars' => array(convert_bytes_to_string((int) $sent, 1), convert_bytes_to_string((int) $post_max, 1))));
}

/**
 * Why one $_FILES entry of an ERP upload box is refused, naming the file and
 * the limit it went over; '' for a file under both limits and for an empty
 * box, which each screen words itself.
 *
 * @param array|null $upload     one entry of $_FILES
 * @param int        $app_max    bytes, the box's own limit
 * @param int|null   $server_max bytes, the server's; null reads pg_upload_limits()
 * @return string  Plain text
 */
function erp_upload_refusal($upload, $app_max, $server_max = null)
{
    if (!is_array($upload)) {
        return '';
    }

    $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
    $name = (string) ($upload['name'] ?? '');

    if ($error === UPLOAD_ERR_NO_FILE) {
        return '';
    }

    $max = erp_upload_max_bytes($app_max, $server_max);

    if (in_array($error, array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), true)) {
        return lang(array(
            'string' => '{var:1} is larger than {var:2}, the biggest single file this server accepts.',
            'vars' => array($name, convert_bytes_to_string($max, 1))));
    }

    if ($error !== UPLOAD_ERR_OK) {
        return lang(array('string' => '{var:1} did not arrive whole. Please choose it again.', 'vars' => array($name)));
    }

    if ((int) ($upload['size'] ?? 0) > $max) {
        return lang(array(
            'string' => '{var:1} is larger than {var:2}, the biggest file this box takes.',
            'vars' => array($name, convert_bytes_to_string($max, 1))));
    }

    return '';
}

/**
 * Whether the expense tables are there (2026.4.4, 4.95).
 *
 * @return bool
 */
function erp_expenses_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column')
            && waf_table_has_column('erp_expenses', 'total_base')
            && waf_table_has_column('erp_expense_categories', 'code');
    }

    return $ready;
}

/**
 * The statuses, as the screens name them.
 *
 * @return array
 */
function erp_expense_statuses()
{
    return array(
        'unpaid' => lang('To pay'),
        'paid' => lang('Paid'),
        'cancelled' => lang('Cancelled'),
    );
}

/**
 * The categories a new store starts with, in the operator's language.
 *
 * @return string[]
 */
function erp_expense_category_defaults()
{
    return array(
        lang('Rent'),
        lang('Electricity, water and gas'),
        lang('Phone and internet'),
        lang('Software and subscriptions'),
        lang('Fuel and travel'),
        lang('Meals and hospitality'),
        lang('Office supplies'),
        lang('Shipping and courier'),
        lang('Advertising'),
        lang('Salaries and social security'),
        lang('Accounting and consulting'),
        lang('Repairs and maintenance'),
        lang('Bank fees and commissions'),
        lang('Taxes and fees'),
        lang('Other'),
    );
}

/**
 * The categories, in their order. The first call on an empty table writes
 * the defaults; categories are switched off rather than deleted, so an empty
 * table only ever means one that was never filled.
 *
 * @param bool $only_active
 * @return array
 */
function erp_expense_categories($only_active = false)
{
    static $checked = false;

    if (!erp_expenses_ready()) {
        return array();
    }

    if (!$checked) {
        $checked = true;

        if ((int) db_value("SELECT COUNT(*) FROM erp_expense_categories") === 0) {
            // Two first visits at once must not write the list twice.
            $locked = ((int) db_value("SELECT GET_LOCK('erp_expense_categories_seed', 5)") === 1);

            if ($locked && ((int) db_value("SELECT COUNT(*) FROM erp_expense_categories") === 0)) {
                $order = 0;

                foreach (erp_expense_category_defaults() as $name) {
                    $order += 10;
                    db("INSERT INTO erp_expense_categories (name, code, sort_order, is_active, created_at, updated_at)
                        VALUES ('" . escape(mb_substr($name, 0, 100)) . "', '', '" . $order . "', 1, '" . time() . "', '" . time() . "')");
                }
            }

            if ($locked) {
                db_value("SELECT RELEASE_LOCK('erp_expense_categories_seed')");
            }
        }
    }

    return (array) db_items("SELECT * FROM erp_expense_categories"
        . ($only_active ? " WHERE is_active = 1" : "")
        . " ORDER BY sort_order ASC, name ASC, id ASC");
}

/**
 * Whether the categories carry their own "VAT taken back" default (2026.4.4,
 * 4.103).
 *
 * @return bool
 */
function erp_expense_categories_have_deductible()
{
    return function_exists('waf_table_has_column') && waf_table_has_column('erp_expense_categories', 'tax_deductible');
}

/**
 * Whether an expense of a category takes its VAT back unless the operator
 * says otherwise: the category's own default, on for a category that has
 * none (and before 4.103).
 *
 * @param int $category_id
 * @return bool
 */
function erp_expense_category_deductible($category_id)
{
    if (!erp_expense_categories_have_deductible() || ((int) $category_id <= 0)) {
        return true;
    }

    $value = db_value("SELECT tax_deductible FROM erp_expense_categories WHERE id = '" . (int) $category_id . "'");

    return ($value === null) || ($value === false) || ((int) $value === 1);
}

/**
 * The first category row whose name is blank (spaces only count as blank),
 * or 0 when every row has a name. Rows of ids the list does not know are
 * skipped, as the save skips them.
 *
 * @param array $rows       id => ['name', ...]
 * @param array $known_ids  The ids of the stored categories
 * @return int
 */
function erp_expense_categories_blank_row($rows, $known_ids)
{
    $known = array_flip(array_map('intval', (array) $known_ids));

    foreach ((array) $rows as $id => $row) {
        $id = (int) $id;

        if (!isset($known[$id])) {
            continue;
        }

        if (!is_array($row) || erp_expense_category_name_clean($row['name'] ?? '') === '') {
            return $id;
        }
    }

    return 0;
}

/**
 * A category name as it is stored: runs of spaces, tabs and no-break spaces
 * become one space and the ends are trimmed, so a name of spaces only is ''.
 *
 * @param string $name
 * @return string
 */
function erp_expense_category_name_clean($name)
{
    return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', (string) $name));
}

/**
 * The row whose name another category already carries after the save, or 0
 * when every name is its own. Names are compared without case and spacing,
 * with the Turkish İ, I, ı and i read as one letter. A row the save leaves as it was
 * never clashes, so two stored rows of one name do not block every later
 * save; a row renamed onto a used name does, and so does a new category
 * (-1). Rows of ids the list does not know are skipped, as the save skips
 * them.
 *
 * @param array  $stored    id => stored name
 * @param array  $rows      id => ['name', ...] as posted
 * @param string $new_name  The new category's name, '' for none
 * @return int
 */
function erp_expense_categories_name_clash($stored, $rows, $new_name)
{
    $key = function ($name) {
        // İ, I, ı and i are one letter: mb_strtolower() turns İ into i and a
        // combining dot, so "KİRA" and "Kira" were two names.
        return mb_strtolower(str_replace(array('İ', 'I', 'ı'), 'i', erp_expense_category_name_clean($name)), 'UTF-8');
    };

    $taken = array();
    $changed = array();

    foreach ((array) $stored as $id => $name) {
        $id = (int) $id;
        $before = $key($name);
        $after = (isset($rows[$id]) && is_array($rows[$id])) ? $key($rows[$id]['name'] ?? '') : $before;

        if ($after === $before) {
            $taken[$after] = true;
        } else {
            $changed[$id] = $after;
        }
    }

    foreach ($changed as $id => $after) {
        if (($after !== '') && isset($taken[$after])) {
            return $id;
        }

        $taken[$after] = true;
    }

    $new_key = $key($new_name);

    if (($new_key !== '') && isset($taken[$new_key])) {
        return -1;
    }

    return 0;
}

/**
 * Whether the new category's row holds an account code but no name. The
 * save adds a new category only when it is named, so the code typed was
 * dropped behind "The categories were saved."
 *
 * @param array $new  ['name', 'code', ...]
 * @return bool
 */
function erp_expense_categories_new_row_blank($new)
{
    $new = (array) $new;

    return (erp_expense_category_name_clean($new['name'] ?? '') === '')
        && (erp_expense_category_name_clean($new['code'] ?? '') !== '');
}

/**
 * Save the category list: the rows shown, and at most one new one. Every
 * row is checked first and the writes go in one transaction, so a refusal
 * leaves the list as it was.
 *
 * @param array $rows  id => ['name', 'code', 'sort_order', 'is_active',
 *                     'tax_deductible', 'on_behalf']; a mark left out stays
 * @param array $new   ['name', 'code', 'tax_deductible', 'on_behalf']
 * @return array ['success' => bool, 'error' => string, 'added' => int,
 *               'id' => the refused row, when one is]
 */
function erp_expense_categories_save($rows, $new = array())
{
    if (!erp_expenses_ready()) {
        return array('success' => false, 'error' => lang('Expenses come with the software update; run the update to use them.'), 'added' => 0);
    }

    $known = array();
    foreach (erp_expense_categories() as $category) {
        $known[(int) $category['id']] = $category;
    }

    $with_deductible = erp_expense_categories_have_deductible();
    $with_on_behalf = erp_on_behalf_ready('erp_expense_categories');

    // Every row is checked before any is written: a blank name further down
    // used to leave the rows above it saved behind a "nothing saved" error.
    $blank = erp_expense_categories_blank_row($rows, array_keys($known));

    if ($blank > 0) {
        return array('success' => false, 'error' => lang('Every category needs a name.'), 'added' => 0, 'id' => $blank);
    }

    if (erp_expense_categories_new_row_blank($new)) {
        return array('success' => false, 'error' => lang('Every category needs a name.'), 'added' => 0, 'id' => -1);
    }

    if (!erp_tx_begin()) {
        return array('success' => false, 'error' => erp_tx_error(), 'added' => 0);
    }

    // The names are compared on the rows as they stand, locked, so a save
    // sent at the same moment cannot add or rename onto the same name. Two
    // categories of one name read alike in the expense form's list (where
    // the second hid the first) and in the reports.
    $stored = array();
    foreach ((array) db_items("SELECT id, name FROM erp_expense_categories ORDER BY id FOR UPDATE") as $category) {
        $stored[(int) $category['id']] = (string) $category['name'];
    }

    $clash = erp_expense_categories_name_clash($stored, $rows, (string) ($new['name'] ?? ''));

    if ($clash !== 0) {
        erp_tx_rollback();

        return array('success' => false, 'error' => lang('Another category already has this name.'), 'added' => 0, 'id' => $clash);
    }

    foreach ((array) $rows as $id => $row) {
        $id = (int) $id;

        if (!isset($known[$id]) || !is_array($row)) {
            continue;
        }

        $name = erp_expense_category_name_clean($row['name'] ?? '');

        $updated = db("UPDATE erp_expense_categories SET
                name = '" . escape(mb_substr($name, 0, 100)) . "',
                code = '" . escape(mb_substr(trim((string) ($row['code'] ?? '')), 0, 32)) . "',
                sort_order = '" . (int) ($row['sort_order'] ?? $known[$id]['sort_order']) . "',
                is_active = '" . (!empty($row['is_active']) ? 1 : 0) . "',"
                . (($with_deductible && array_key_exists('tax_deductible', $row)) ? "
                tax_deductible = '" . (!empty($row['tax_deductible']) ? 1 : 0) . "'," : "")
                . (array_key_exists('on_behalf', $row) ? erp_on_behalf_sql($row, 'erp_expense_categories') : '') . "
                updated_at = '" . time() . "'
            WHERE id = '" . $id . "'");

        if ($updated === false) {
            $error = erp_db_error();
            erp_tx_rollback();

            return array('success' => false, 'error' => $error, 'added' => 0, 'id' => $id);
        }
    }

    $added = 0;
    $new_name = erp_expense_category_name_clean($new['name'] ?? '');

    if ($new_name !== '') {
        $order = (int) db_value("SELECT COALESCE(MAX(sort_order), 0) FROM erp_expense_categories") + 10;

        $inserted = db("INSERT INTO erp_expense_categories (name, code, sort_order, is_active, " . ($with_deductible ? "tax_deductible, " : "") . ($with_on_behalf ? "on_behalf, " : "") . "created_at, updated_at)
            VALUES (
                '" . escape(mb_substr($new_name, 0, 100)) . "',
                '" . escape(mb_substr(trim((string) ($new['code'] ?? '')), 0, 32)) . "',
                '" . $order . "', 1, " . ($with_deductible ? "'" . ((!array_key_exists('tax_deductible', $new) || !empty($new['tax_deductible'])) ? 1 : 0) . "', " : "") . ($with_on_behalf ? "'" . (erp_on_behalf_marked($new) ? 1 : 0) . "', " : "") . "'" . time() . "', '" . time() . "')");

        if ($inserted === false) {
            $error = erp_db_error();
            erp_tx_rollback();

            return array('success' => false, 'error' => $error, 'added' => 0);
        }

        $added = (int) mysqli_insert_id(db::$con);
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();

        return array('success' => false, 'error' => $error, 'added' => 0);
    }

    return array('success' => true, 'error' => '', 'added' => $added);
}

/**
 * Whether a typed amount or rate reads as a number: digits with point, comma
 * or space separators, a minus sign in front when $signed, a percent sign
 * around it when not. erp_kurus() and erp_quantity_in() drop every other
 * character, so 'twenty' read as 0, '1e3' as 13 and '-18' as a rate of 18;
 * the form refuses those instead. An empty value is left to the caller.
 *
 * @param mixed $value
 * @param bool  $signed  True for an amount, false for a rate
 * @return bool
 */
function erp_expense_number_typed($value, $signed)
{
    $raw = trim((string) $value);

    if ($raw === '') {
        return true;
    }

    $pattern = $signed
        ? '/^-?\s*[0-9][0-9., ]*$/'
        : '/^%?\s*[0-9][0-9., ]*\s*%?$/';

    return (preg_match($pattern, str_replace("\xC2\xA0", ' ', $raw)) === 1);
}

/**
 * Net, tax and total from what was typed.
 *
 * The amount is the total as printed on the receipt (tax included) or the
 * net before tax. A tax amount typed from the receipt wins over the one
 * worked out from the rate, so the books carry what the paper says, to the
 * kurus; it has to be one the rate could give, give or take the rounding of a
 * receipt with several lines.
 *
 * An amount that is all tax (import tax paid at customs, on a paper with no
 * goods on it) has a net of 0 and is taken only with $tax_only, so
 * erp_expense_tax_only() can read it back from the figures.
 *
 * @param int      $amount        Kurus
 * @param bool     $includes_tax
 * @param float    $rate          Percentage
 * @param int|null $typed_tax     Kurus, or null to work it out
 * @param int      $step          pg_currency_minor_step() of the expense's currency: the tax is worked
 *                                out in whole units of one without decimals, unless a figure typed is
 *                                not whole
 * @param string   $currency      the expense's currency, for the refusal; '' the home one
 * @param bool     $tax_only      the whole amount is tax; $includes_tax is not read
 * @return array ['net', 'tax', 'total', 'error', 'field']: field is the
 *               form field the error belongs to (amount, tax_rate, tax_amount)
 */
function erp_expense_figures($amount, $includes_tax, $rate, $typed_tax = null, $step = 1, $currency = '', $tax_only = false)
{
    $amount = (int) $amount;
    $rate = (float) $rate;
    $fail = function ($message, $field = 'amount') {
        return array('net' => 0, 'tax' => 0, 'total' => 0, 'error' => $message, 'field' => $field);
    };

    if ($amount <= 0) {
        return $fail(lang('Enter an amount greater than zero.'));
    }
    if (($rate < 0) || ($rate >= 100)) {
        return $fail(lang('Enter a tax rate between 0 and 100.'), 'tax_rate');
    }

    if ($tax_only) {
        // The rate as the column keeps it: one that is stored as 0 is 0.
        if (round($rate, 3) <= 0) {
            return $fail(lang(array(
                'string' => 'An amount that is all {var:1} needs the rate it was charged at: at 0, or exempt, there is no {var:1} to pay.',
                'vars' => erp_tax_label('tax'),
            )), 'tax_rate');
        }
        if (($typed_tax !== null) && ((int) $typed_tax !== $amount)) {
            return $fail(lang('When the whole amount is tax, the tax amount is the amount itself. Leave the tax amount empty.'), 'tax_amount');
        }

        return array('net' => 0, 'tax' => $amount, 'total' => $amount, 'error' => '', 'field' => '');
    }

    $step = pg_money_step_kept($step, array($amount, (int) $typed_tax));

    if ($includes_tax) {
        $split = erp_split_gross(intdiv($amount, $step), $rate);
        $net = $split['net'] * $step;
        $tax = $split['tax'] * $step;
    } else {
        $net = $amount;
        $tax = erp_apply_rate(intdiv($net, $step), $rate) * $step;
    }

    if ($typed_tax !== null) {
        $typed_tax = (int) $typed_tax;

        if ($typed_tax < 0) {
            return $fail(lang('The tax amount cannot be negative.'), 'tax_amount');
        }
        if (($typed_tax > 0) && ($rate <= 0)) {
            return $fail(lang('A tax amount needs a tax rate.'), 'tax_amount');
        }

        // A receipt rounds each of its lines; allow a kurus per ten units
        // of the net, and never more than a tenth of the worked-out tax; two
        // of the currency's smallest units always.
        $slack = max(2, min((int) round($tax / $step / 10), (int) ceil($net / $step / 1000))) * $step;

        if (abs($typed_tax - $tax) > $slack) {
            return $fail(lang(array(
                'string' => 'The tax amount does not fit the rate: at {var:1} it would be about {var:2}. Check the rate, or leave the tax amount empty.',
                'vars' => array(erp_percent_text($rate), ((string) $currency !== '') ? erp_money_out_currency($tax, (string) $currency, false) : erp_money_out($tax, false)),
            )), 'tax_amount');
        }

        if ($includes_tax) {
            $net = $amount - $typed_tax;

            // The slack of a receipt of a few kurus is as large as the receipt.
            if ($net <= 0) {
                return $fail(lang('The tax amount has to be less than the total.'), 'tax_amount');
            }
        }

        $tax = $typed_tax;
    }

    return array('net' => $net, 'tax' => $tax, 'total' => $net + $tax, 'error' => '', 'field' => '');
}

/**
 * Whether the whole amount of an expense is tax, as paid at customs: a net of
 * 0 with a tax, which erp_expense_figures() takes only when it is told so.
 * Read from the document's own figures, since a small net can be 0 in the
 * home currency. Pure.
 *
 * @param array $expense  net_amount, tax_amount
 * @return bool
 */
function erp_expense_tax_only($expense)
{
    return ((int) ($expense['net_amount'] ?? 0) === 0) && ((int) ($expense['tax_amount'] ?? 0) !== 0);
}

/**
 * One expense with its category and till, or null.
 *
 * @param int $id
 * @return array|null
 */
function erp_expense($id)
{
    if (!erp_expenses_ready()) {
        return null;
    }

    $row = db_item("SELECT e.*, c.name AS category_name, c.code AS category_code, t.name AS till_name, t.currency AS till_currency,
            u.user_username AS created_by_name
        FROM erp_expenses e
        LEFT JOIN erp_expense_categories c ON c.id = e.category_id
        LEFT JOIN erp_cash_accounts t ON t.id = e.cash_account_id
        LEFT JOIN user u ON u.user_id = e.created_by
        WHERE e.id = '" . (int) $id . "'
        LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * The LIMIT of erp_expenses_list(): 1000 rows unless the caller names
 * another number, 5000 at most. A limit of 0 reads the whole period, for a
 * workbook. Pure.
 *
 * @param array $filters  limit
 * @return string
 */
function erp_expenses_limit_sql($filters)
{
    $limit = (int) ($filters['limit'] ?? 1000);

    return ($limit === 0) ? '' : (' LIMIT ' . max(1, min(5000, $limit)));
}

/**
 * The expenses of a period, newest first.
 *
 * @param array $filters  from, to (Y-m-d), category_id, status, query, limit
 *                        (erp_expenses_limit_sql())
 * @return array
 */
function erp_expenses_list($filters = array())
{
    if (!erp_expenses_ready()) {
        return array();
    }

    $where = erp_expenses_where($filters);

    return (array) db_items("SELECT e.*, c.name AS category_name, c.code AS category_code, t.name AS till_name
        FROM erp_expenses e
        LEFT JOIN erp_expense_categories c ON c.id = e.category_id
        LEFT JOIN erp_cash_accounts t ON t.id = e.cash_account_id
        WHERE " . $where . "
        ORDER BY e.expense_date DESC, e.id DESC" . erp_expenses_limit_sql($filters));
}

/**
 * Every expense of a period, cancelled ones included, oldest first.
 *
 * For the reports that add a period up (the VAT report, the accountant's
 * pack): erp_expenses_list() serves a screen and stops at 5000 rows, newest
 * first, so a busy period would lose its oldest expenses and their tax.
 *
 * @param string $from  Y-m-d
 * @param string $to    Y-m-d
 * @return array
 */
function erp_expenses_period($from, $to)
{
    if (!erp_expenses_ready()) {
        return array();
    }

    $where = erp_expenses_where(array('from' => $from, 'to' => $to, 'status' => 'all'));

    return (array) db_items("SELECT e.*, c.name AS category_name, c.code AS category_code, t.name AS till_name
        FROM erp_expenses e
        LEFT JOIN erp_expense_categories c ON c.id = e.category_id
        LEFT JOIN erp_cash_accounts t ON t.id = e.cash_account_id
        WHERE " . $where . "
        ORDER BY e.expense_date ASC, e.id ASC");
}

// The category filter of the "No category" line: the expenses erp_expense_totals()
// counts there, those with no category and those whose category is gone. 0 is
// every category.
if (!defined('ERP_EXPENSE_NO_CATEGORY')) {
    define('ERP_EXPENSE_NO_CATEGORY', -1);
}

/**
 * The WHERE of a list or a total, over erp_expenses e.
 *
 * @param array $filters
 * @return string
 */
function erp_expenses_where($filters)
{
    $parts = array('1 = 1');
    $date = '/^\d{4}-\d{2}-\d{2}$/';

    if (preg_match($date, (string) ($filters['from'] ?? ''))) {
        $parts[] = "e.expense_date >= '" . escape((string) $filters['from']) . "'";
    }
    if (preg_match($date, (string) ($filters['to'] ?? ''))) {
        $parts[] = "e.expense_date <= '" . escape((string) $filters['to']) . "'";
    }
    if ((int) ($filters['category_id'] ?? 0) > 0) {
        $parts[] = "e.category_id = '" . (int) $filters['category_id'] . "'";
    } elseif ((int) ($filters['category_id'] ?? 0) === ERP_EXPENSE_NO_CATEGORY) {
        $parts[] = 'NOT EXISTS (SELECT 1 FROM erp_expense_categories known WHERE known.id = e.category_id)';
    }

    $status = (string) ($filters['status'] ?? '');

    if (isset(erp_expense_statuses()[$status])) {
        $parts[] = "e.status = '" . escape($status) . "'";
    } elseif ($status === 'standing') {
        $parts[] = "e.status <> 'cancelled'";
    }

    $query = trim((string) ($filters['query'] ?? ''));

    if ($query !== '') {
        $like = "'%" . escape(addcslashes($query, '%_\\')) . "%'";
        $parts[] = "(e.supplier LIKE " . $like . " OR e.document_no LIKE " . $like . " OR e.description LIKE " . $like
            . " OR e.supplier_tax_number LIKE " . $like . ")";
    }

    return implode(' AND ', $parts);
}

/**
 * Totals of a period by category, cancelled expenses left out. Amounts are
 * in the base currency; cost is what the expense costs the store: the net,
 * plus the VAT when it is not taken back. An expense whose category is gone
 * counts in the one "No category" line, category_id 0.
 *
 * @param string $from
 * @param string $to
 * @return array ['categories' => [...], 'total' => [...]]
 */
function erp_expense_totals($from, $to)
{
    $empty = array('count' => 0, 'net' => 0, 'tax' => 0, 'deductible_tax' => 0, 'total' => 0, 'cost' => 0, 'unpaid' => 0);
    $result = array('categories' => array(), 'total' => $empty);

    if (!erp_expenses_ready()) {
        return $result;
    }

    foreach ((array) db_items("SELECT COALESCE(c.id, 0) AS category_id, c.name AS category_name, c.code AS category_code,
            COUNT(*) AS count,
            SUM(e.net_base) AS net,
            SUM(e.tax_base) AS tax,
            SUM(IF(e.tax_deductible = 1, e.tax_base, 0)) AS deductible_tax,
            SUM(e.total_base) AS total,
            SUM(IF(e.status = 'unpaid', e.total_base, 0)) AS unpaid
        FROM erp_expenses e
        LEFT JOIN erp_expense_categories c ON c.id = e.category_id
        WHERE e.status <> 'cancelled'
          AND e.expense_date BETWEEN '" . escape((string) $from) . "' AND '" . escape((string) $to) . "'
        GROUP BY COALESCE(c.id, 0), c.name, c.code
        ORDER BY SUM(e.total_base) DESC") as $row) {

        $line = array(
            'category_id' => (int) $row['category_id'],
            'name' => ((string) $row['category_name'] !== '') ? (string) $row['category_name'] : lang('No category'),
            'code' => (string) $row['category_code'],
            'count' => (int) $row['count'],
            'net' => (int) $row['net'],
            'tax' => (int) $row['tax'],
            'deductible_tax' => (int) $row['deductible_tax'],
            'total' => (int) $row['total'],
            'unpaid' => (int) $row['unpaid'],
        );
        $line['cost'] = $line['total'] - $line['deductible_tax'];

        $result['categories'][] = $line;

        foreach (array('count', 'net', 'tax', 'deductible_tax', 'total', 'cost', 'unpaid') as $key) {
            $result['total'][$key] += $line[$key];
        }
    }

    return $result;
}

/**
 * The expenses still to pay, whatever their date: how many, how much in the
 * base currency, and how many of them are past their due date.
 *
 * @return array ['count' => int, 'total' => kurus, 'overdue' => int]
 */
function erp_expense_unpaid_summary()
{
    $out = array('count' => 0, 'total' => 0, 'overdue' => 0);

    if (!erp_expenses_ready()) {
        return $out;
    }

    $row = db_item("SELECT COUNT(*) AS count, COALESCE(SUM(total_base), 0) AS total,
            SUM(IF(due_date > '0000-00-00' AND due_date < CURDATE(), 1, 0)) AS overdue
        FROM erp_expenses WHERE status = 'unpaid'");

    if (is_array($row)) {
        $out = array('count' => (int) $row['count'], 'total' => (int) $row['total'], 'overdue' => (int) $row['overdue']);
    }

    return $out;
}

/**
 * The "all dates" period of the expenses list: from the first expense to the
 * last one or today, whichever is later. The dashboard's "Expenses to pay"
 * card counts the unpaid expenses of any date and links here; a two-date
 * period is capped at two years, so it cannot list them all.
 *
 * @param string $first  Y-m-d of the earliest expense, '' when there is none
 * @param string $last   Y-m-d of the latest expense, '' when there is none
 * @param string $today  Y-m-d
 * @return array ['from', 'to', 'range' => 'all', 'error' => '']
 */
function erp_expense_all_period($first, $last, $today)
{
    $valid = function ($date) {
        return is_string($date) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    };

    $from = $valid($first) ? (string) $first : (string) $today;
    $to = ($valid($last) && ((string) $last > (string) $today)) ? (string) $last : (string) $today;

    if ($from > $to) {
        $from = $to;
    }

    return array('from' => $from, 'to' => $to, 'range' => 'all', 'error' => '');
}

/**
 * The fiscal years the expenses list's period picker offers, the newest
 * first: this year and last year, and every earlier one back to the first
 * expense, so a year does not leave the picker on its last day while it has
 * expenses. Pure when the start is handed over.
 *
 * @param string   $first  Y-m-d of the earliest expense, '' when there is none
 * @param string   $today  Y-m-d
 * @param int|null $start  the day the year starts on; the firm's when null
 * @return int[]  the calendar years they start in, for erp_fiscal_year()
 */
function erp_expense_period_years($first, $today, $start = null)
{
    $start = ($start === null) ? erp_fiscal_year_start() : $start;
    $year = erp_fiscal_year_of($today, $start)['year'];
    $oldest = erp_fiscal_year_of($first, $start);
    $oldest = ($oldest === null) ? $year : $oldest['year'];

    return range($year, min($year - 1, max(ERP_PROFIT_FIRST_YEAR, $oldest)));
}

/**
 * Check a till can pay an amount in a currency.
 *
 * With foreign currencies off, home money still goes out of no till that holds
 * another currency (erp_till_money_currency()), nor foreign money out of a
 * home one.
 *
 * @param int    $cash_account_id
 * @param string $currency
 * @param mixed  $rate             the expense's exchange rate
 * @return string  Why not, or ''
 */
function erp_expense_till_refusal($cash_account_id, $currency, $rate)
{
    $till = db_item("SELECT id, currency, is_active FROM erp_cash_accounts WHERE id = '" . (int) $cash_account_id . "' LIMIT 1");

    if (is_array($till) && !erp_fx_enabled()) {
        $currency = erp_fx_money_currency(array('currency' => $currency, 'exchange_rate' => $rate), false);

        if ($currency === erp_base_currency()) {
            $till['currency'] = erp_till_money_currency($till, false);
        }
    }

    return erp_expense_till_row_refusal($till, $currency, true);
}

/**
 * Why a till, as read from erp_cash_accounts, cannot pay in a currency, or ''.
 * A till taken off (is_active = 0) pays nothing: the screens no longer offer
 * it, but a repeat set to pay from it would still take money out of a till
 * no total counts.
 *
 * While foreign currency is on a till holds one currency, as for a receipt.
 * A till made before foreign currency keeps a blank code and holds the
 * store's currency (erp_transfer_till_currency()); skipped as "no currency",
 * it paid out euros from a till of liras.
 *
 * @param array|null $till        id, currency, is_active
 * @param string     $currency    the expense's currency ('' is the store's)
 * @param bool|null  $fx_enabled  null reads erp_fx_enabled()
 * @return string
 */
function erp_expense_till_row_refusal($till, $currency, $fx_enabled = null)
{
    if (!is_array($till)) {
        return lang('Choose a till or bank account.');
    }

    if ((int) ($till['is_active'] ?? 0) !== 1) {
        return lang('That till or bank account is not active.');
    }

    // Before foreign currency every till carried one fixed code: nothing to ask.
    if (!(($fx_enabled === null) ? erp_fx_enabled() : $fx_enabled)) {
        return '';
    }

    $base = erp_base_currency();
    $till_currency = erp_transfer_till_currency($till['currency'] ?? '', $base);
    $currency = erp_transfer_till_currency($currency, $base);

    if ($till_currency !== $currency) {
        return lang(array(
            'string' => 'That till or bank account is kept in {var:1}, so it cannot take a movement in {var:2}.',
            'vars' => array($till_currency, $currency),
        ));
    }

    return '';
}

/**
 * Why an expense cannot be paid this way, or '': the payment method, the
 * period lock on the day, a day before the expense or after today, the till,
 * and whether a cash till holds the amount (erp_till_outflow_refusal()).
 *
 * @param array  $expense  expense_date, currency, total_amount
 * @param array  $payment  cash_account_id, paid_date, payment_method
 * @param string $field    Set to the form field the refusal belongs to
 *                         (payment_method, paid_date or cash_account_id)
 * @return string
 */
function erp_expense_payment_refusal($expense, $payment, &$field = null)
{
    $paid_date = (string) ($payment['paid_date'] ?? date('Y-m-d'));
    $method = (string) ($payment['payment_method'] ?? 'cash');
    $field = 'payment_method';

    if (!in_array($method, erp_cash_payment_methods(), true)) {
        return lang('Choose a payment method.');
    }

    $field = 'paid_date';

    if (($refusal = erp_lock_refusal($paid_date)) !== '') {
        return $refusal;
    }

    if (($refusal = erp_till_future_date_refusal($paid_date)) !== '') {
        return $refusal;
    }

    if ($paid_date < (string) $expense['expense_date']) {
        return lang('The payment cannot be dated before the expense.');
    }

    $field = 'cash_account_id';

    if (($refusal = erp_expense_till_refusal((int) ($payment['cash_account_id'] ?? 0), (string) $expense['currency'], $expense['exchange_rate'] ?? 1)) !== '') {
        return $refusal;
    }

    // Inside the payment's transaction this read locks the till row, so two
    // expenses paid at once cannot both take the same money.
    return erp_till_outflow_refusal((int) ($payment['cash_account_id'] ?? 0), (int) ($expense['total_amount'] ?? 0), $paid_date);
}

/**
 * Write the payment of an expense: the movement out of the till and the
 * expense's paid fields. Runs inside the caller's transaction.
 *
 * @param array $expense  erp_expenses row (id, currency, exchange_rate, ...)
 * @param array $payment  cash_account_id, paid_date, payment_method
 * @param int   $user_id
 * @return string  Why it failed, or ''
 */
function erp_expense_post_payment($expense, $payment, $user_id)
{
    $paid_date = (string) ($payment['paid_date'] ?? date('Y-m-d'));
    $method = (string) ($payment['payment_method'] ?? 'cash');
    $cash_account_id = (int) ($payment['cash_account_id'] ?? 0);

    // Asked again under the row lock: the lock date or the till may have
    // changed since the caller's check.
    if (($refusal = erp_expense_payment_refusal($expense, $payment)) !== '') {
        return $refusal;
    }

    $description = trim((string) $expense['supplier']);
    $description = mb_substr(lang(array(
        'string' => 'Expense #{var:1}',
        'vars' => (int) $expense['id'],
    )) . (($description !== '') ? (' - ' . $description) : '')
        . (((string) $expense['description'] !== '') ? (' - ' . (string) $expense['description']) : ''), 0, 255);

    $cash_id = erp_cash_post(array(
        'cash_account_id' => $cash_account_id,
        'doc_date' => $paid_date,
        'direction' => 'out',
        'amount' => (int) $expense['total_amount'],
        'amount_base' => (int) $expense['total_base'],
        'currency' => (string) $expense['currency'],
        'exchange_rate' => (float) $expense['exchange_rate'],
        'exchange_rate_date' => (string) $expense['exchange_rate_date'],
        'exchange_rate_source' => (string) $expense['exchange_rate_source'],
        'account_id' => 0,
        'doc_type' => 'expense',
        'doc_id' => (int) $expense['id'],
        'payment_method' => $method,
        'description' => $description,
        'created_by' => (int) $user_id,
    ));

    if ($cash_id === false) {
        $error = erp_db_error();
        return ($error !== '') ? $error : lang('The payment was not saved.');
    }

    if (erp_query("UPDATE erp_expenses SET
            status = 'paid',
            cash_account_id = '" . $cash_account_id . "',
            cash_id = '" . (int) $cash_id . "',
            payment_method = '" . escape($method) . "',
            paid_date = '" . escape($paid_date) . "',
            updated_at = '" . time() . "'
        WHERE id = '" . (int) $expense['id'] . "'") === false) {
        return erp_db_error();
    }

    if (!erp_cash_refresh_balance($cash_account_id)) {
        return erp_db_error();
    }

    return '';
}

/**
 * Why an expense cannot be recorded or changed as given, with what would be
 * written: every check erp_expense_save() makes before its transaction, the
 * payment of one paid on the spot included.
 *
 * @param array $data  As for erp_expense_save()
 * @param int   $id    0 for a new one
 * @return array ['error' => string, 'field' => string, 'existing' => array|null,
 *                'columns' => array, 'pay' => bool]
 */
function erp_expense_save_check($data, $id = 0)
{
    $fail = function ($message, $field = '') {
        return array('error' => $message, 'field' => $field, 'existing' => null, 'columns' => array(), 'pay' => false);
    };

    if (!erp_expenses_ready()) {
        return $fail(lang('Expenses come with the software update; run the update to use them.'));
    }

    $id = (int) $id;
    $existing = null;

    if ($id > 0) {
        $existing = erp_expense($id);

        if ($existing === null) {
            return $fail(lang('The expense could not be found.'));
        }
        if ((string) $existing['status'] === 'cancelled') {
            return $fail(lang('A cancelled expense is not changed.'));
        }
        if (($refusal = erp_lock_refusal((string) $existing['expense_date'])) !== '') {
            return $fail($refusal);
        }
    }

    $paid = is_array($existing) && ((string) $existing['status'] === 'paid');

    $category_id = (int) ($data['category_id'] ?? 0);
    $category = ($category_id > 0) ? db_item("SELECT id, is_active FROM erp_expense_categories WHERE id = '" . $category_id . "' LIMIT 1") : null;

    // A category switched off since keeps the expenses already in it.
    if (!is_array($category) || (((int) $category['is_active'] !== 1) && (!is_array($existing) || ((int) $existing['category_id'] !== $category_id)))) {
        return $fail(lang('Choose a category.'), 'category_id');
    }

    $tax_number = erp_tax_number_check((string) ($data['supplier_tax_number'] ?? ''));

    if ($tax_number['error'] !== '') {
        return $fail($tax_number['error'], 'supplier_tax_number');
    }

    $columns = array(
        'category_id' => $category_id,
        'supplier' => mb_substr(trim((string) ($data['supplier'] ?? '')), 0, 255),
        'supplier_tax_number' => mb_substr((string) $tax_number['value'], 0, 32),
        'document_no' => mb_substr(trim((string) ($data['document_no'] ?? '')), 0, 64),
        'description' => mb_substr(trim((string) ($data['description'] ?? '')), 0, 255),
        'tax_deductible' => !empty($data['tax_deductible']) ? 1 : 0,
    );

    // Money paid for a customer; the receipt's tax figures stay as printed
    // and none of it is taken back.
    if (erp_on_behalf_ready('erp_expenses')) {
        $columns = erp_on_behalf_expense_columns($columns, erp_on_behalf_expense((array) $data, $existing));
    }

    if (!$paid) {
        $date_pattern = '/^\d{4}-\d{2}-\d{2}$/';
        $expense_date = (string) ($data['expense_date'] ?? '');

        if (!preg_match($date_pattern, $expense_date)) {
            return $fail(lang('Please enter a valid date.'), 'expense_date');
        }
        if (($refusal = erp_lock_refusal($expense_date)) !== '') {
            return $fail($refusal, 'expense_date');
        }

        // A receipt is written when the money is spent, never ahead of it.
        if ($expense_date > date('Y-m-d')) {
            return $fail(lang('The date of an expense cannot be after today.'), 'expense_date');
        }

        $base = erp_base_currency();
        $currency = strtoupper(trim((string) ($data['currency'] ?? $base)));
        $currency = ($currency !== '') ? $currency : $base;

        // The currency given is the expense's even with foreign currencies
        // off: putting the home one in its place kept 100 USD as 100 TRY.
        // Off, only the home currency is allowed, so a foreign one is refused.
        if (!erp_fx_currency_allowed($currency)) {
            return $fail(lang('That currency is not enabled for the ERP.'), 'currency');
        }

        $exchange_rate = ($currency === $base) ? 1.0 : (float) ($data['exchange_rate'] ?? 0);

        if ($exchange_rate <= 0) {
            return $fail(lang('Enter an exchange rate greater than zero.'), 'exchange_rate');
        }

        // A rate past what the rate column keeps was cut or refused by the
        // database while the base figures used the typed one.
        if (($refusal = erp_exchange_rate_refusal($exchange_rate)) !== '') {
            return $fail($refusal, 'exchange_rate');
        }

        $figures = erp_expense_figures(
            (int) ($data['amount'] ?? 0),
            !empty($data['includes_tax']),
            (float) ($data['tax_rate'] ?? 0),
            (array_key_exists('tax_amount', $data) && ($data['tax_amount'] !== null)) ? (int) $data['tax_amount'] : null,
            pg_currency_minor_step($currency),
            $currency,
            !empty($data['tax_only'])
        );

        if ($figures['error'] !== '') {
            return $fail($figures['error'], $figures['field']);
        }

        // The coming ones of a repeat are written from their total and rate.
        if (!empty($data['tax_only']) && is_array($existing) && !erp_expense_tax_only($existing) && erp_expense_repeats($existing)) {
            return $fail(erp_expense_tax_only_repeat_refusal(), 'tax_only');
        }

        // erp_to_base() of a total past the integer range gave a random
        // figure (PHP 8.3) or a warning (PHP 8.5).
        if (($currency !== $base) && !erp_base_amount_fits($figures['total'], $exchange_rate)) {
            return $fail(lang('The total is too large in the home currency.'), 'exchange_rate');
        }

        // The base figures add up the way the document ones do: the total
        // is converted once, the tax once, and the net is what is left.
        $total_base = ($currency === $base) ? $figures['total'] : erp_home_value($figures['total'], $exchange_rate);
        $tax_base = ($currency === $base) ? $figures['tax'] : erp_home_value($figures['tax'], $exchange_rate);

        $due_date = (string) ($data['due_date'] ?? '');

        $columns += array(
            'expense_date' => $expense_date,
            'currency' => $currency,
            'exchange_rate' => erp_rate_text($exchange_rate),
            'exchange_rate_date' => preg_match($date_pattern, (string) ($data['exchange_rate_date'] ?? '')) ? (string) $data['exchange_rate_date'] : $expense_date,
            'exchange_rate_source' => ($currency === $base) ? 'base' : mb_substr((string) ($data['exchange_rate_source'] ?? 'manual'), 0, 32),
            'net_amount' => $figures['net'],
            'tax_rate' => number_format((float) ($data['tax_rate'] ?? 0), 3, '.', ''),
            'tax_amount' => $figures['tax'],
            'total_amount' => $figures['total'],
            'net_base' => $total_base - $tax_base,
            'tax_base' => $tax_base,
            'total_base' => $total_base,
            'due_date' => preg_match($date_pattern, $due_date) ? $due_date : '0000-00-00',
        );
    }

    $pay = !$paid && !empty($data['pay']);

    if ($pay) {
        if ((int) ($data['cash_account_id'] ?? 0) <= 0) {
            return $fail(lang('Choose a till or bank account.'), 'cash_account_id');
        }

        $refusal = erp_expense_payment_refusal(array(
            'expense_date' => $columns['expense_date'],
            'currency' => $columns['currency'],
            'exchange_rate' => $columns['exchange_rate'],
            'total_amount' => $columns['total_amount'],
        ), erp_expense_save_payment($data, $columns['expense_date']), $refusal_field);

        if ($refusal !== '') {
            return $fail($refusal, $refusal_field);
        }
    }

    return array('error' => '', 'field' => '', 'existing' => $existing, 'columns' => $columns, 'pay' => $pay);
}

/**
 * The payment a save that pays on the spot makes: the expense date when no
 * paid_date is given.
 *
 * @param array  $data          As for erp_expense_save()
 * @param string $expense_date
 * @return array  cash_account_id, payment_method, paid_date
 */
function erp_expense_save_payment($data, $expense_date)
{
    $paid_date = (string) ($data['paid_date'] ?? '');

    return array(
        'cash_account_id' => (int) ($data['cash_account_id'] ?? 0),
        'payment_method' => (string) ($data['payment_method'] ?? 'cash'),
        'paid_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $paid_date) ? $paid_date : (string) $expense_date,
    );
}

/**
 * Record an expense, or change one.
 *
 * A paid expense keeps its figures and date, which are what left the till;
 * what it is (category, supplier, receipt number, words, whether its VAT is
 * taken back) can still be corrected. Nothing dated in a locked period is
 * written or changed.
 *
 * @param array $data     expense_date, category_id, supplier, supplier_tax_number,
 *                        document_no, description, currency, exchange_rate,
 *                        exchange_rate_date, exchange_rate_source, amount (kurus),
 *                        includes_tax (bool), tax_rate, tax_amount (kurus or null),
 *                        tax_only (bool: the whole amount is tax, paid at customs),
 *                        tax_deductible (bool), on_behalf (bool; left out, the
 *                        stored one or the category's), due_date; to pay it now:
 *                        pay (bool), cash_account_id, payment_method, paid_date
 * @param int   $user_id
 * @param int   $id       0 to record a new one
 * @return array ['success' => bool, 'id' => int, 'error' => string, 'field' => string]
 */
function erp_expense_save($data, $user_id = 0, $id = 0)
{
    $fail = function ($message, $field = '') {
        return array('success' => false, 'id' => 0, 'error' => $message, 'field' => $field);
    };

    $checked = erp_expense_save_check($data, $id);

    if ($checked['error'] !== '') {
        return $fail($checked['error'], $checked['field']);
    }

    $id = (int) $id;
    $existing = $checked['existing'];
    $columns = $checked['columns'];
    $pay = $checked['pay'];

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    // Read again under the lock: an expense paid or cancelled since the check
    // (another tab, the API) is not changed or paid on what the check saw. A
    // second "Paid now" would take the money out of the till twice, and new
    // figures would no longer match the till movement that paid it.
    if ($id > 0) {
        $locked = db_item("SELECT id, status FROM erp_expenses WHERE id = '" . $id . "' LIMIT 1 FOR UPDATE");

        if (!is_array($locked) || ((string) $locked['status'] !== (string) $existing['status'])) {
            erp_tx_rollback();
            return $fail(is_array($locked) ? lang('The expense was paid or cancelled meanwhile; open it again to see it as it is now.') : lang('The expense could not be found.'));
        }
    }

    $sets = array();
    foreach ($columns as $column => $value) {
        $sets[] = $column . " = '" . escape((string) $value) . "'";
    }
    $sets[] = "updated_at = '" . time() . "'";

    if ($id > 0) {
        $ok = erp_query("UPDATE erp_expenses SET " . implode(', ', $sets) . " WHERE id = '" . $id . "'");
    } else {
        $sets[] = "status = 'unpaid'";
        $sets[] = "created_by = '" . (int) $user_id . "'";
        $sets[] = "created_at = '" . time() . "'";
        $ok = erp_query("INSERT INTO erp_expenses SET " . implode(', ', $sets));

        if ($ok !== false) {
            $id = (int) mysqli_insert_id(db::$con);
        }
    }

    if ($ok === false) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(lang('The expense was not saved.') . ' ' . $error);
    }

    // A correction is meant for the coming ones too: the active repeat of
    // this expense takes the new figures (erp_expense_recurrence_follow()).
    if (($existing !== null) && !erp_expense_recurrence_follow($id)) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(lang('The expense was not saved.') . ' ' . $error);
    }

    if ($pay) {
        $expense = db_item("SELECT * FROM erp_expenses WHERE id = '" . $id . "' LIMIT 1 FOR UPDATE");

        $error = erp_expense_post_payment($expense, erp_expense_save_payment($data, (string) $expense['expense_date']), $user_id);

        if ($error !== '') {
            erp_tx_rollback();
            return $fail($error, 'cash_account_id');
        }
    }

    // Queued inside the transaction, so a save that rolls back announces
    // nothing; a new expense paid on the spot announces both steps.
    if ($existing === null) {
        erp_event_expense($id, 'erp.expense.created');
    }

    if ($pay) {
        erp_event_expense($id, 'erp.expense.paid');
    }

    if (!erp_tx_commit()) {
        erp_tx_rollback();
        return $fail(lang('The expense was not saved.'));
    }

    return array('success' => true, 'id' => $id, 'error' => '', 'field' => '');
}

/**
 * Why an expense cannot be paid this way, or '': it must be waiting to be
 * paid, and erp_expense_payment_refusal() must take the payment.
 *
 * @param int   $id
 * @param array $payment  cash_account_id, paid_date, payment_method
 * @return array ['error' => string, 'expense' => array|null, 'field' => the
 *               form field the refusal is about, or '']
 */
function erp_expense_pay_check($id, $payment)
{
    $expense = erp_expense((int) $id);

    if ($expense === null) {
        return array('error' => lang('The expense could not be found.'), 'expense' => null);
    }
    if ((string) $expense['status'] !== 'unpaid') {
        return array('error' => lang('That expense is not waiting to be paid.'), 'expense' => null);
    }

    $field = '';
    $refusal = erp_expense_payment_refusal($expense, $payment, $field);

    return array('error' => $refusal, 'expense' => ($refusal === '') ? $expense : null, 'field' => ($refusal !== '') ? (string) $field : '');
}

/**
 * Pay an expense that was left to pay later.
 *
 * @param int   $id
 * @param array $payment  cash_account_id, paid_date, payment_method
 * @param int   $user_id
 * @return array ['success' => bool, 'error' => string, 'field' => the form
 *               field a refusal is about, when one is]
 */
function erp_expense_pay($id, $payment, $user_id = 0)
{
    $checked = erp_expense_pay_check($id, $payment);

    if ($checked['error'] !== '') {
        return array('success' => false, 'error' => $checked['error'], 'field' => (string) ($checked['field'] ?? ''));
    }

    if (!erp_tx_begin()) {
        return array('success' => false, 'error' => erp_tx_error());
    }

    // Read again under the lock: another payment may have come in since.
    $expense = db_item("SELECT * FROM erp_expenses WHERE id = '" . (int) $id . "' LIMIT 1 FOR UPDATE");

    if (!is_array($expense) || ((string) $expense['status'] !== 'unpaid')) {
        erp_tx_rollback();
        return array('success' => false, 'error' => is_array($expense) ? lang('That expense is not waiting to be paid.') : lang('The expense could not be found.'));
    }

    $error = erp_expense_post_payment($expense, $payment, $user_id);

    if ($error !== '') {
        erp_tx_rollback();
        return array('success' => false, 'error' => $error);
    }

    erp_event_expense((int) $expense['id'], 'erp.expense.paid');

    if (!erp_tx_commit()) {
        erp_tx_rollback();
        return array('success' => false, 'error' => lang('The payment was not saved.'));
    }

    return array('success' => true, 'error' => '');
}

/**
 * Why an expense cannot be cancelled, or '': the reason, the expense not
 * cancelled already, and neither it nor the payment of a paid one in a
 * locked period.
 *
 * @param int    $id
 * @param string $reason
 * @return array ['error' => string, 'expense' => array|null, 'movement' => array|null]
 *               movement: the payment's till movement, for a paid expense
 */
function erp_expense_cancel_check($id, $reason)
{
    $refuse = function ($message) {
        return array('error' => $message, 'expense' => null, 'movement' => null);
    };

    if (trim((string) $reason) === '') {
        return $refuse(lang('The reason is required.'));
    }

    $expense = erp_expense((int) $id);

    if ($expense === null) {
        return $refuse(lang('The expense could not be found.'));
    }
    if ((string) $expense['status'] === 'cancelled') {
        return $refuse(lang('That expense has already been cancelled.'));
    }
    if (($refusal = erp_lock_refusal((string) $expense['expense_date'])) !== '') {
        return $refuse($refusal);
    }

    $movement = null;

    if ((string) $expense['status'] === 'paid') {
        $movement = db_item("SELECT * FROM erp_cash_transactions WHERE id = '" . (int) $expense['cash_id'] . "' LIMIT 1");

        if (!is_array($movement)) {
            return $refuse(lang('The payment of this expense could not be found.'));
        }
        if (($refusal = erp_lock_refusal((string) $movement['doc_date'])) !== '') {
            return $refuse($refusal);
        }
    }

    return array('error' => '', 'expense' => $expense, 'movement' => $movement);
}

/**
 * Cancel an expense. A paid one gets its money back into the till with a
 * reversal dated today; neither the expense nor its payment may sit in a
 * locked period.
 *
 * @param int    $id
 * @param string $reason
 * @param int    $user_id
 * @param bool   $may_refund  Whether the caller holds the right to the tills,
 *                            which a paid expense's cancel needs: it puts
 *                            money back into a till
 * @return array ['success' => bool, 'error' => string, 'repeat_stopped' => bool]:
 *               repeat_stopped when an active repeat started from this
 *               expense was stopped with it
 */
function erp_expense_cancel($id, $reason, $user_id = 0, $may_refund = true)
{
    $reason = trim((string) $reason);
    $checked = erp_expense_cancel_check($id, $reason);

    if ($checked['error'] !== '') {
        return array('success' => false, 'error' => $checked['error']);
    }

    if (!erp_tx_begin()) {
        return array('success' => false, 'error' => erp_tx_error());
    }

    $fail = function ($message) {
        erp_tx_rollback();
        return array('success' => false, 'error' => $message);
    };

    // Read again under the lock: an expense paid or cancelled since the
    // check is not cancelled on what the check saw.
    $expense = db_item("SELECT * FROM erp_expenses WHERE id = '" . (int) $id . "' LIMIT 1 FOR UPDATE");

    if (!is_array($expense)) {
        return $fail(lang('The expense could not be found.'));
    }
    if ((string) $expense['status'] === 'cancelled') {
        return $fail(lang('That expense has already been cancelled.'));
    }
    if ((string) $expense['status'] !== (string) $checked['expense']['status']) {
        return $fail(lang('The expense could not be cancelled.'));
    }

    // Judged on the locked row: a caller that read the expense as unpaid
    // before it was paid would otherwise put its money back into the till
    // without the right to the tills.
    if (((string) $expense['status'] === 'paid') && !$may_refund) {
        return $fail(lang('Cancelling a paid expense needs the right to the tills.'));
    }

    // A repeat started from this expense would go on writing it every
    // period: it stops with the cancel, in the same transaction. Before the
    // till is touched, the order the run of the repeats locks them in, so a
    // cancel and a run at once wait for each other instead of deadlocking.
    $repeats_stopped = function_exists('erp_expense_recurrences_stop_for_cancel')
        ? erp_expense_recurrences_stop_for_cancel((int) $expense['id'], (int) $user_id) : 0;

    if ($repeats_stopped === false) {
        return $fail(erp_db_error());
    }

    if ((string) $expense['status'] === 'paid') {
        $movement = $checked['movement'];

        $reversal = erp_cash_post(array(
            'cash_account_id' => (int) $movement['cash_account_id'],
            'doc_date' => date('Y-m-d'),
            'direction' => ((string) $movement['direction'] === 'out') ? 'in' : 'out',
            'amount' => (int) $movement['amount'],
            'amount_base' => (int) $movement['amount_base'],
            'currency' => (string) $movement['currency'],
            'exchange_rate' => (float) $movement['exchange_rate'],
            'exchange_rate_date' => (string) $movement['exchange_rate_date'],
            'exchange_rate_source' => (string) $movement['exchange_rate_source'],
            'account_id' => 0,
            'doc_type' => 'cancel',
            'doc_id' => (int) $movement['id'],
            'payment_method' => (string) $movement['payment_method'],
            'description' => mb_substr(lang(array(
                'string' => 'Cancellation of expense #{var:1}: {var:2}',
                'vars' => array((int) $expense['id'], $reason),
            )), 0, 255),
            'created_by' => (int) $user_id,
        ));

        if ($reversal === false) {
            $error = erp_db_error();
            return $fail(($error !== '') ? $error : lang('The expense could not be cancelled.'));
        }

        if (!erp_cash_refresh_balance((int) $movement['cash_account_id'])) {
            return $fail(erp_db_error());
        }
    }

    if (erp_query("UPDATE erp_expenses SET
            status = 'cancelled',
            cancel_reason = '" . escape(mb_substr($reason, 0, 255)) . "',
            cancelled_at = '" . time() . "',
            cancelled_by = '" . (int) $user_id . "',
            updated_at = '" . time() . "'
        WHERE id = '" . (int) $expense['id'] . "'") === false) {
        return $fail(erp_db_error());
    }

    erp_event_expense((int) $expense['id'], 'erp.expense.cancelled');

    if (!erp_tx_commit()) {
        return $fail(lang('The expense could not be cancelled.'));
    }

    return array('success' => true, 'error' => '', 'repeat_stopped' => ($repeats_stopped > 0));
}

/**
 * What kind of file a receipt is, read from its bytes rather than from its
 * name or from what the browser said.
 *
 * @param string $bytes
 * @return string  'pdf', 'jpg', 'png', 'gif', 'webp', or '' for anything else
 */
function erp_expense_receipt_type($bytes)
{
    $bytes = (string) $bytes;

    if (strncmp($bytes, '%PDF-', 5) === 0) {
        return 'pdf';
    }

    if (!function_exists('getimagesizefromstring')) {
        return '';
    }

    $image = @getimagesizefromstring($bytes);
    $types = array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif');

    if (defined('IMAGETYPE_WEBP')) {
        $types[IMAGETYPE_WEBP] = 'webp';
    }

    return (is_array($image) && isset($types[$image[2]])) ? $types[$image[2]] : '';
}

/**
 * The content type a kept receipt is served with.
 *
 * @param string $extension
 * @return string
 */
function erp_expense_receipt_mime($extension)
{
    $types = array(
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
    );

    return $types[strtolower((string) $extension)] ?? 'application/octet-stream';
}

/**
 * Why the receipt kept with an expense cannot be replaced now, or ''.
 *
 * A receipt that was already kept is replaced only while the expense can
 * still be changed: a cancelled expense is not changed, and one dated in a
 * locked period has gone to the accountant with the file it had.
 *
 * @param array $expense  erp_expenses row
 * @return string
 */
function erp_expense_receipt_refusal($expense)
{
    if ((string) ($expense['status'] ?? '') === 'cancelled') {
        return lang('A cancelled expense is not changed.');
    }

    if (!erp_locked((string) ($expense['expense_date'] ?? ''))) {
        return '';
    }

    return lang(array(
        'string' => 'The books are locked up to {var:1}: this receipt went to the accountant as it is, so its file is not replaced.',
        'vars' => prepare_form_data_for_output(erp_lock_date(), 'date', false),
    ));
}

/**
 * Keep the picture or PDF of an expense's receipt.
 *
 * One file stands for the expense. A second one is only taken in its place
 * when asked ($replace): the earlier file is not removed but stays with the
 * expense, listed as replaced, so what the books were shown before can
 * still be seen.
 *
 * @param int    $id
 * @param string $bytes
 * @param int    $user_id
 * @param bool   $replace  Take this file in place of the one kept
 * @return array ['success' => bool, 'error' => string, 'replaced' => bool, 'code' => string]
 *               code: '' | 'not_found' | 'not_ready' | 'exists' | 'refused' | 'invalid' | 'disk'
 */
function erp_expense_keep_receipt($id, $bytes, $user_id = 0, $replace = false)
{
    $checked = erp_expense_receipt_check($id, $bytes, $replace);

    if ($checked['error'] !== '') {
        return array('success' => false, 'error' => $checked['error'], 'replaced' => false, 'code' => $checked['code']);
    }

    $expense = $checked['expense'];
    $existing = $checked['existing'];
    $bytes = (string) $bytes;

    $label = ((string) $expense['document_no'] !== '') ? (string) $expense['document_no'] : ('G' . (int) $id);
    $kept = erp_archive_store('expense', (int) $id, $bytes, $label, $checked['extension'], (int) $user_id, $existing !== null);

    if (($kept === null) || (($existing !== null) && ((int) $kept['id'] === (int) $existing['id']))) {
        return array('success' => false, 'error' => lang('The file could not be kept.'), 'replaced' => false, 'code' => 'disk');
    }

    return array('success' => true, 'error' => '', 'replaced' => ($existing !== null), 'code' => '');
}

/**
 * Why a receipt file cannot be kept with an expense, or '': everything
 * erp_expense_keep_receipt() asks before the file reaches the disk.
 *
 * @param int    $id
 * @param string $bytes
 * @param bool   $replace  Take this file in place of the one kept
 * @return array ['error' => string, 'code' => string, 'expense' => array|null,
 *                'existing' => array|null, 'extension' => string]
 *               code as for erp_expense_keep_receipt()
 */
function erp_expense_receipt_check($id, $bytes, $replace = false)
{
    $fail = function ($message, $code) {
        return array('error' => $message, 'code' => $code, 'expense' => null, 'existing' => null, 'extension' => '');
    };

    $expense = erp_expense($id);

    if ($expense === null) {
        return $fail(lang('The expense could not be found.'), 'not_found');
    }
    if (!function_exists('erp_archive_ready') || !erp_archive_ready()) {
        return $fail(lang('Files can be kept once the software update has been run.'), 'not_ready');
    }

    $existing = erp_archive_file('expense', (int) $id);

    if (($existing !== null) && !$replace) {
        return $fail(lang('This expense already has its receipt.'), 'exists');
    }

    if (($existing !== null) && (($refusal = erp_expense_receipt_refusal($expense)) !== '')) {
        return $fail($refusal, 'refused');
    }

    $bytes = (string) $bytes;
    $size = strlen($bytes);

    if (($size <= 0) || ($size > ERP_EXPENSE_FILE_MAX_BYTES)) {
        return $fail(lang(array('string' => 'The file can be at most {var:1} MB.', 'vars' => (int) (ERP_EXPENSE_FILE_MAX_BYTES / 1048576))), 'invalid');
    }

    $extension = erp_expense_receipt_type($bytes);

    if ($extension === '') {
        return $fail(lang('Choose a picture (JPG, PNG, WEBP) or a PDF of the receipt.'), 'invalid');
    }

    return array('error' => '', 'code' => '', 'expense' => $expense, 'existing' => $existing, 'extension' => $extension);
}

/**
 * Keep the receipt a form uploaded.
 *
 * @param int   $id
 * @param array $upload   One entry of $_FILES
 * @param int   $user_id
 * @param bool  $replace  Take it in place of the file already kept
 * @return array ['success' => bool, 'error' => string, 'replaced' => bool, 'code' => string]
 */
function erp_expense_attach($id, $upload, $user_id = 0, $replace = false)
{
    if (!is_array($upload) || ((int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) || !is_uploaded_file((string) ($upload['tmp_name'] ?? ''))) {
        $refusal = erp_upload_refusal(is_array($upload) ? $upload : null, ERP_EXPENSE_FILE_MAX_BYTES);

        return array(
            'success' => false,
            'error' => ($refusal !== '') ? $refusal : lang('Choose a picture or a PDF of the receipt.'),
            'replaced' => false,
            'code' => 'invalid',
        );
    }

    // Measured before it is read: a file far over the limit is refused
    // without taking its size in memory.
    $size = (int) filesize((string) $upload['tmp_name']);

    if (($size <= 0) || ($size > ERP_EXPENSE_FILE_MAX_BYTES)) {
        return array(
            'success' => false,
            'error' => lang(array('string' => 'The file can be at most {var:1} MB.', 'vars' => (int) (ERP_EXPENSE_FILE_MAX_BYTES / 1048576))),
            'replaced' => false,
            'code' => 'invalid',
        );
    }

    return erp_expense_keep_receipt($id, (string) file_get_contents((string) $upload['tmp_name']), $user_id, $replace);
}

/**
 * Every file kept for an expense's receipt, newest first: the one in use,
 * then the ones it replaced.
 *
 * @param int $id
 * @return array  From erp_archive_files()
 */
function erp_expense_receipts($id)
{
    return function_exists('erp_archive_files') ? erp_archive_files('expense', (int) $id) : array();
}

/**
 * The expense a till movement pays or cancels, for the till book.
 *
 * @param array $movement  erp_cash_transactions row
 * @return int  Expense id, or 0
 */
function erp_expense_of_movement($movement)
{
    return ((string) ($movement['doc_type'] ?? '') === 'expense') ? (int) $movement['doc_id'] : 0;
}
