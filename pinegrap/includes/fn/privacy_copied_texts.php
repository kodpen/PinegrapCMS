<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An erased person's name in the texts the software copied by itself: a
 * payment's words taken from the bank's line, a line of the audit trail or
 * of the site log, the report of an import. Each is changed only where a
 * record ties it to the person (pg_privacy_copied_scope()), never because
 * the name stands in it: somebody else may have the same one. What is found
 * by the name alone, and what a person typed, stays and is listed by
 * includes/fn/privacy_names_left.php.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The ids one statement asks for, and the rows one read brings.
define('PG_PRIVACY_COPIED_PIECE', 200);

/**
 * The words of a name: its runs of letters and digits. Pure.
 *
 * @param string $name
 * @return string[]
 */
function pg_privacy_name_words($name)
{
    return (array) preg_split('/[^\p{L}\p{N}]+/u', (string) $name, -1, PREG_SPLIT_NO_EMPTY);
}

/**
 * The pattern of one word in any case, with or without its Turkish letters
 * and accents: banks write "DEFNE ORNEK" for "Defne Örnek". Pure.
 *
 * @param string $word
 * @return string
 */
function pg_privacy_name_word_pattern($word)
{
    $letters = array('iıİî', 'sş', 'cç', 'gğ', 'oöô', 'uüû', 'aâáàä', 'eéèêë', 'nñ');
    $pattern = '';

    foreach ((array) preg_split('//u', (string) $word, -1, PREG_SPLIT_NO_EMPTY) as $letter) {
        $any = preg_quote($letter, '/');

        foreach ($letters as $index => $group) {
            if (preg_match('/[' . $group . ']/iu', $letter) === 1) {
                // A lower-cased İ is an i with a dot of its own.
                $any = '[' . $group . ']' . (($index === 0) ? '\x{0307}?' : '');
                break;
            }
        }

        $pattern .= $any;
    }

    return $pattern;
}

/**
 * The pattern that finds one of the names whole: its words one after the
 * other, the last one first too, and never as a part of a longer word. A
 * name of one word is left out unless asked for: "Can" is a word of many
 * sentences. Pure.
 *
 * @param string[] $names
 * @param bool     $one_word  take names of one word too
 * @return string '' when there is nothing to look for
 */
function pg_privacy_names_pattern(array $names, $one_word = false)
{
    $any = array();

    foreach ($names as $name) {
        $words = array_map('pg_privacy_name_word_pattern', pg_privacy_name_words($name));

        if (count($words) < ($one_word ? 1 : 2)) {
            continue;
        }

        $any[] = implode('[^\p{L}\p{N}]{1,3}', $words);
        array_unshift($words, array_pop($words));
        $any[] = implode('[^\p{L}\p{N}]{1,3}', $words);
    }

    // The longest first, or a short name would leave the rest of a long one.
    $any = array_unique($any);
    usort($any, function ($a, $b) {
        return strlen($b) - strlen($a);
    });

    return $any ? '/(?<![\p{L}\p{N}])(?:' . implode('|', $any) . ')(?![\p{L}\p{N}])/iu' : '';
}

/**
 * The pattern of the person's addresses, each whole and not as a part of a
 * longer one. Pure.
 *
 * @param string[] $emails
 * @return string '' for none
 */
function pg_privacy_addresses_pattern(array $emails)
{
    $any = array_map(function ($email) {
        return preg_quote($email, '/');
    }, array_filter(pg_email_spellings($emails), 'strlen'));

    return $any ? '/(?<![\p{L}\p{N}._%+-])(?:' . implode('|', $any) . ')(?![\p{L}\p{N}-]|\.[\p{L}\p{N}])/iu' : '';
}

/**
 * A text with the names replaced. Pure.
 *
 * @param string $text
 * @param string $pattern  pg_privacy_names_pattern()
 * @param string $name     what stands there from now on
 * @return string
 */
function pg_privacy_name_replaced($text, $pattern, $name)
{
    $changed = ($pattern === '') ? null : preg_replace_callback($pattern, function () use ($name) {
        return (string) $name;
    }, (string) $text);

    return is_string($changed) ? $changed : (string) $text;
}

/**
 * The LIKE conditions that bring every text which may hold one of the names:
 * each of its words, in any order. A letter written in several ways is left
 * open and the pattern decides. Pure.
 *
 * @param string   $column
 * @param string[] $names
 * @param bool     $any_word  one word of three letters or more is enough
 * @param bool     $one_word  look for names of one word too
 * @return string '' when there is nothing to look for
 */
function pg_privacy_names_like($column, array $names, $any_word = false, $one_word = false)
{
    $conditions = array();

    foreach ($names as $name) {
        $words = pg_privacy_name_words($name);
        $likes = array();

        if ($any_word) {
            $words = pg_privacy_name_long_words(array($name));
        } elseif (count($words) < ($one_word ? 1 : 2)) {
            continue;
        }

        foreach ($words as $word) {
            $likes[] = $column . " LIKE '%" . e(preg_replace('/[iI]|[^\x00-\x7F]/u', '%', $word)) . "%'";
        }

        if ($likes) {
            $conditions[] = '(' . implode($any_word ? ' OR ' : ' AND ', array_unique($likes)) . ')';
        }
    }

    return $conditions ? '(' . implode(' OR ', array_unique($conditions)) . ')' : '';
}

/**
 * The words of the names that say something by themselves: three letters or
 * more. Pure.
 *
 * @param string[] $names
 * @return string[]
 */
function pg_privacy_name_long_words(array $names)
{
    $long = array();

    foreach ($names as $name) {
        foreach (pg_privacy_name_words($name) as $word) {
            if (mb_strlen($word, 'UTF-8') >= 3) {
                $long[$word] = $word;
            }
        }
    }

    return array_values(array_map('strval', $long));
}

/**
 * The names of a person: their contacts' now and as the audit trail kept
 * them (a contact merged away, a name corrected), and the titles their
 * current accounts have and had. The name on the bill stands in only where
 * these say nothing: a bill may be somebody else's.
 *
 * @param array    $found   see pg_privacy_export_find()
 * @param array    $scope   see pg_privacy_erase_scope()
 * @param string[] $titles  the accounts' titles (erp_audit_erase_changes())
 * @return string[]
 */
function pg_privacy_person_names(array $found, array $scope, array $titles = array())
{
    $names = $titles;
    $of = function ($row) {
        return (is_array($row) && is_scalar($row['first_name'] ?? '') && is_scalar($row['last_name'] ?? ''))
            ? ($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '') : '';
    };

    foreach ((array) ($found['contacts'] ?? array()) as $contact) {
        $names[] = $of($contact);
    }

    foreach (array_chunk($scope['audit_ids'], PG_PRIVACY_COPIED_PIECE) as $ids) {
        foreach (db_items("SELECT before_json, after_json FROM audit_log WHERE entity_type = 'contact' AND " . _pg_privacy_export_in('id', $ids)) as $row) {
            $sides = array((array) json_decode((string) $row['before_json'], true), (array) json_decode((string) $row['after_json'], true));

            foreach ($sides as $index => $side) {
                // A corrected surname alone stands beside the name that stayed.
                $names[] = $of($side + $sides[1 - $index]);
            }
        }
    }

    $names = pg_privacy_names_kept($names);

    if (!$names && $scope['order_ids']) {
        foreach (db_items("SELECT DISTINCT billing_first_name AS first_name, billing_last_name AS last_name FROM orders WHERE " . _pg_privacy_export_in('id', $scope['order_ids'])) as $row) {
            $names[] = $of($row);
        }

        $names = pg_privacy_names_kept($names);
    }

    return $names;
}

/**
 * Names once each, without the empty ones and those an erasure wrote. Pure
 * but for lang().
 *
 * @param array $names
 * @return string[]
 */
function pg_privacy_names_kept(array $names)
{
    $kept = array();

    foreach ($names as $name) {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name));

        if ((mb_strlen($name, 'UTF-8') >= 2) && !in_array($name, array(lang('Deleted customer'), 'Deleted customer'), true)) {
            $kept[mb_strtolower($name, 'UTF-8')] = $name;
        }
    }

    return array_values($kept);
}

/**
 * The payments and collections of the person's accounts whose words are the
 * bank line's own: the line stands on the movement and was recorded as it,
 * or is the same day, amount and words of the same till (a line opened again
 * after its receipt was cancelled). A movement typed by hand and matched to
 * a line later is not one of them. The account's row carries the same words.
 *
 * @param int[] $account_ids
 * @return array  cash: movement id => its words; ledger: ids of
 *                erp_account_transactions; lines: the bank lines' ids
 */
function pg_privacy_bank_copies(array $account_ids)
{
    $copies = array('cash' => array(), 'ledger' => array(), 'lines' => array());
    $mine = _pg_privacy_export_in('c.account_id', $account_ids);

    if (($mine === '') || !pg_schema_has('erp_bank_statement_lines', 'cash_id') || !pg_schema_has('erp_account_transactions', 'doc_id')) {
        return $copies;
    }

    foreach (db_items("SELECT c.id, c.description, l.id AS line_id, l.description AS line, l.status, l.cash_id FROM erp_cash_transactions c
        INNER JOIN erp_bank_statement_lines l ON l.cash_account_id = c.cash_account_id
            AND l.doc_date = c.doc_date
            AND l.amount = (CASE WHEN c.direction = 'in' THEN c.amount ELSE -c.amount END)
        WHERE " . $mine . " AND c.doc_type IN ('collection', 'payment') AND c.description <> ''") as $row) {
        $typed = ($row['status'] === 'matched') && ((int) $row['cash_id'] === (int) $row['id']);

        // Compared here: the database takes "Ayşe" and "AYSE" for one.
        if (!$typed && ((string) $row['description'] === (string) $row['line'])) {
            $copies['cash'][(int) $row['id']] = (string) $row['description'];
            $copies['lines'][] = (int) $row['line_id'];
        }
    }

    $mine = _pg_privacy_export_in('account_id', $account_ids);

    foreach (array_chunk(array_keys($copies['cash']), PG_PRIVACY_COPIED_PIECE) as $ids) {
        foreach (db_items("SELECT id, doc_id, description FROM erp_account_transactions
            WHERE " . $mine . " AND doc_type IN ('collection', 'payment') AND " . _pg_privacy_export_in('doc_id', $ids)) as $row) {
            if ((string) $row['description'] === $copies['cash'][(int) $row['doc_id']]) {
                $copies['ledger'][] = (int) $row['id'];
            }
        }
    }

    return $copies;
}

/**
 * The ERP audit trail's lines of those movements: the words an event line
 * repeats become the ones the movement gets.
 *
 * @param string[] $cash  movement id => its words
 * @param string   $words what the movement says from now on
 * @return array  line id => array('detail' => new value)
 */
function pg_privacy_bank_copies_trail(array $cash, $words)
{
    $changes = array();

    foreach (array_chunk(array_keys($cash), PG_PRIVACY_COPIED_PIECE) as $ids) {
        foreach (db_items("SELECT id, object_id, detail FROM erp_audit_log WHERE object_type = 'receipt' AND " . _pg_privacy_export_in('object_id', $ids)) as $row) {
            $detail = json_decode((string) $row['detail'], true);

            if (is_array($detail) && (($detail['description'] ?? null) === $cash[(int) $row['object_id']])) {
                $detail['description'] = (string) $words;
                $changes[(int) $row['id']] = array('detail' => json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
        }
    }

    return $changes;
}

/**
 * The products the person sold to the store: on a purchase order or a
 * purchase invoice of their accounts. One that somebody of the same name
 * sold too is left out: a line about it may mean them.
 *
 * @param int[]  $account_ids
 * @param string $pattern  pg_privacy_names_pattern()
 * @return int[]
 */
function pg_privacy_sold_products(array $account_ids, $pattern)
{
    if (!$account_ids || ($pattern === '')) {
        return array();
    }

    $of = function (array $ids) {
        $products = array();

        if (pg_schema_has('erp_invoice_items', 'product_id')) {
            $products = (array) db_values("SELECT DISTINCT product_id FROM erp_invoice_items WHERE product_id > 0
                AND invoice_id IN (SELECT id FROM erp_invoices WHERE direction = 'purchase' AND " . _pg_privacy_export_in('account_id', $ids) . ")");
        }

        if (pg_schema_has('erp_purchase_orders', 'line_data')) {
            foreach (db_values("SELECT line_data FROM erp_purchase_orders WHERE " . _pg_privacy_export_in('account_id', $ids)) as $lines) {
                $products = array_merge($products, _pg_privacy_export_column(array_filter((array) json_decode((string) $lines, true), 'is_array'), 'product_id'));
            }
        }

        return _pg_privacy_export_ids($products);
    };

    $namesakes = array();

    foreach (db_items("SELECT id, title FROM erp_accounts WHERE NOT (" . _pg_privacy_export_in('id', $account_ids) . ")") as $row) {
        if (preg_match($pattern, (string) $row['title']) === 1) {
            $namesakes[] = (int) $row['id'];
        }
    }

    return array_values(array_diff($of($account_ids), $namesakes ? $of($namesakes) : array()));
}

/**
 * The audit trail's lines of those products that carry the name, with it
 * replaced in every text a line holds.
 *
 * @param int[]    $product_ids
 * @param string[] $names
 * @param string   $name
 * @return array  line id => column => new value
 */
function pg_privacy_product_trail(array $product_ids, array $names, $name)
{
    $pattern = pg_privacy_names_pattern($names);
    $likes = array_filter(array(pg_privacy_names_like('label', $names), pg_privacy_names_like('before_json', $names), pg_privacy_names_like('after_json', $names)), 'strlen');
    $changes = array();

    foreach ($likes ? array_chunk($product_ids, PG_PRIVACY_COPIED_PIECE) : array() as $ids) {
        foreach (db_items("SELECT id, label, before_json, after_json FROM audit_log WHERE entity_type = 'product' AND " . _pg_privacy_export_in('entity_id', $ids) . " AND (" . implode(' OR ', $likes) . ")") as $row) {
            foreach (array('label', 'before_json', 'after_json') as $column) {
                $new = pg_privacy_name_replaced_deep($row[$column], $pattern, $name);

                if ($new !== $row[$column]) {
                    $changes[(int) $row['id']][$column] = $new;
                }
            }
        }
    }

    return $changes;
}

/**
 * A text with the names replaced, inside its values when it is JSON. Pure.
 *
 * @param string|null $text
 * @param string      $pattern
 * @param string      $name
 * @return string|null as it was when nothing in it changes
 */
function pg_privacy_name_replaced_deep($text, $pattern, $name)
{
    $values = is_string($text) ? json_decode($text, true) : null;

    if (!is_array($values)) {
        return is_string($text) ? pg_privacy_name_replaced($text, $pattern, $name) : $text;
    }

    $changed = false;
    array_walk_recursive($values, function (&$value) use ($pattern, $name, &$changed) {
        $new = is_string($value) ? pg_privacy_name_replaced($value, $pattern, $name) : $value;
        $changed = $changed || ($new !== $value);
        $value = $new;
    });

    return $changed ? json_encode($values, pg_audit_json_flags()) : $text;
}

/**
 * The site log's lines about the person. The log holds no record id, so a
 * line is theirs when it was written with one that has: the ERP's own trail
 * keeps the same sentence of the same moment, and an audit line of their
 * contact or account stands beside it, written by the same user.
 *
 * @param array    $trail  ERP trail line id => column => new value
 * @param array    $scope  see pg_privacy_erase_scope()
 * @param string[] $names
 * @param string   $name
 * @return array log id => array('log_description' => the new line)
 */
function pg_privacy_site_log_changes(array $trail, array $scope, array $names, $name)
{
    $changes = array();
    $lines = array_filter($trail, function ($change) {
        return isset($change['description']);
    });

    foreach (array_chunk(array_keys($lines), PG_PRIVACY_COPIED_PIECE) as $ids) {
        $twins = array();
        $at = array();

        foreach (db_items("SELECT id, created_at, description FROM erp_audit_log WHERE event = 'log' AND " . _pg_privacy_export_in('id', $ids)) as $row) {
            $twins[(string) $row['description']][] = array((int) $row['created_at'], $lines[(int) $row['id']]['description']);
            $at[] = (int) $row['created_at'];
        }

        foreach (pg_privacy_site_log_at($at) as $row) {
            foreach ($twins[(string) $row['log_description']] ?? array() as $twin) {
                if (abs($twin[0] - (int) $row['log_timestamp']) <= 2) {
                    $changes[(int) $row['log_id']] = $twin[1];
                }
            }
        }
    }

    $pattern = pg_privacy_names_pattern($names);

    foreach (($pattern === '') ? array() : array_chunk($scope['audit_ids'], PG_PRIVACY_COPIED_PIECE) as $ids) {
        $beside = array();

        foreach (db_items("SELECT created_at, username FROM audit_log WHERE entity_type IN ('contact', 'user') AND " . _pg_privacy_export_in('id', $ids)) as $row) {
            $beside[] = array((int) $row['created_at'], (string) $row['username']);
        }

        foreach (pg_privacy_site_log_at(array_column($beside, 0)) as $row) {
            foreach ($beside as $line) {
                if ((abs($line[0] - (int) $row['log_timestamp']) <= 2) && ($line[1] === (string) $row['log_user'])) {
                    $new = pg_privacy_name_replaced($changes[(int) $row['log_id']] ?? $row['log_description'], $pattern, $name);

                    if ($new !== (string) $row['log_description']) {
                        $changes[(int) $row['log_id']] = $new;
                    }

                    break;
                }
            }
        }
    }

    return array_map(function ($line) {
        return array('log_description' => $line);
    }, $changes);
}

/**
 * The site log's lines written within two seconds of these moments, read by
 * the log's time index.
 *
 * @param int[] $moments
 * @return array[]
 */
function pg_privacy_site_log_at(array $moments)
{
    $near = array();

    foreach (array_unique($moments) as $at) {
        $near[] = '(log_timestamp BETWEEN ' . ((int) $at - 2) . ' AND ' . ((int) $at + 2) . ')';
    }

    return $near ? (array) db_items("SELECT log_id, log_description, log_user, log_timestamp FROM log WHERE " . implode(' OR ', $near)) : array();
}

/**
 * One line of an import's report about the person, without their name and
 * address; null when the line is not theirs: neither their address stands in
 * it nor does it name the row their contact was made from. Pure.
 *
 * @param array    $line    result, kind, key, title, reason; or a line of the
 *                          check before an import
 * @param string[] $emails  the person's addresses
 * @param string[] $keys    the source keys of their contacts
 * @param string   $pattern pg_privacy_names_pattern()
 * @param string   $name
 * @return array|null
 */
function pg_privacy_import_line(array $line, array $emails, array $keys, $pattern, $name)
{
    $texts = array_filter($line, 'is_string');

    if (!pg_list_run_row_of($texts, $emails) && !in_array((string) ($line['key'] ?? ''), $keys, true)) {
        return null;
    }

    foreach ($texts as $column => $text) {
        foreach ($emails as $email) {
            if (pg_list_run_row_of(array($text), array($email))) {
                $text = preg_replace('/' . preg_quote($email, '/') . '/iu', ($column === 'key') ? pg_privacy_person_token($email) : $name, $text);
            }
        }

        $line[$column] = pg_privacy_name_replaced($text, $pattern, $name);
    }

    // What a contact's line is called by is their name, whatever its form.
    if (in_array((string) ($line['kind'] ?? ''), array('contact', 'user'), true) && isset($line['title'])) {
        $line['title'] = $name;
    }

    return $line;
}

/**
 * The import reports that name the person, rewritten. One still running is
 * left: its report is kept beside it and written over when it ends.
 *
 * @param array    $scope
 * @param string[] $names
 * @param string   $name
 * @return array import id => array('report' => the new JSON)
 */
function pg_privacy_import_reports(array $scope, array $names, $name)
{
    $changes = array();

    if (!pg_schema_has('imports', 'report')) {
        return $changes;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run_erase.php');

    $emails = array_values(array_map(function ($email) {
        return mb_strtolower((string) $email, 'UTF-8');
    }, $scope['plain_emails']));
    $pattern = pg_privacy_names_pattern($names);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    $mine = _pg_privacy_export_in('item_id', pg_privacy_scope_contact_numbers($scope));
    $keys = ($mine !== '') ? array_map('strval', (array) db_values("SELECT DISTINCT source_key FROM import_items WHERE kind = 'contact' AND " . $mine)) : array();

    foreach (($emails || $keys) ? db_values("SELECT id FROM imports WHERE status <> 'running' AND report <> ''") : array() as $id) {
        $report = json_decode((string) db_value("SELECT report FROM imports WHERE id = '" . (int) $id . "'"), true);
        $changed = false;

        // The lines of the run, and those of the check before it: its first
        // items and the names of what it cannot place.
        foreach (array(array('lines'), array('dry', 'lines'), array('dry', 'unplaced', 'lines')) as $path) {
            $lines = is_array($report) ? $report : array();

            foreach ($path as $step) {
                $lines = (array) ($lines[$step] ?? array());
            }

            foreach ($lines as $index => $line) {
                $new = is_array($line) ? pg_privacy_import_line($line, $emails, $keys, $pattern, $name) : null;

                if (($new !== null) && ($new !== $line)) {
                    $lines[$index] = $new;
                    $changed = true;
                    $report = array_replace_recursive($report, array_reduce(array_reverse($path), function ($inner, $step) {
                        return array($step => $inner);
                    }, $lines));
                }
            }
        }

        if ($changed) {
            $changes[(int) $id] = array('report' => json_encode($report));
        }
    }

    return $changes;
}

/**
 * What an erasure changes in the copied texts, for its entries (erp_bank_*,
 * site_log, product_audit, import_reports). Read before anything is
 * written: the texts are found through the records the erasure empties.
 *
 * @param array $scope  see pg_privacy_erase_scope()
 * @param array $found  see pg_privacy_export_find()
 * @param array $trail  see erp_audit_erase_changes()
 * @return array  the scope with names, usernames, bank_cash_ids, bank_ledger_ids,
 *                bank_line_ids, site_log_ids, product_audit_ids, import_report_ids, and
 *                copied: entry => row id => column => new value
 */
function pg_privacy_copied_scope(array $scope, array $found, array $trail)
{
    $name = lang('Deleted customer');
    $bank = pg_privacy_bank_copies($scope['account_ids']);
    $names = pg_privacy_person_names($found, $scope, (array) ($trail['titles'] ?? array()));

    $scope['names'] = $names;
    $scope['usernames'] = array_values(array_filter(array_map('strval', array_column((array) ($found['users'] ?? array()), 'user_username')), 'strlen'));
    $scope['bank_cash_ids'] = array_keys($bank['cash']);
    $scope['bank_ledger_ids'] = $bank['ledger'];
    $scope['bank_line_ids'] = $bank['lines'];
    $scope['copied'] = array(
        'site_log'       => pg_privacy_site_log_changes($trail['changes'], $scope, $names, $name),
        'product_audit'  => pg_audit_ready() ? pg_privacy_product_trail(pg_privacy_sold_products($scope['account_ids'], pg_privacy_names_pattern($names)), $names, $name) : array(),
        'import_reports' => pg_privacy_import_reports($scope, $names, $name),
    );
    $scope['site_log_ids'] = array_keys($scope['copied']['site_log']);
    $scope['product_audit_ids'] = array_keys($scope['copied']['product_audit']);
    $scope['import_report_ids'] = array_keys($scope['copied']['import_reports']);

    return $scope;
}

/**
 * Write the texts of one entry, row by row. Who did what, when and from
 * where stay.
 *
 * @param string $table
 * @param string $key      the table's id column
 * @param array  $changes  row id => column => new value
 * @return void
 */
function pg_privacy_copied_write($table, $key, array $changes)
{
    foreach ($changes as $id => $columns) {
        $set = array();

        foreach ($columns as $column => $value) {
            $set[] = $column . " = '" . e((string) $value) . "'";
        }

        db("UPDATE " . $table . " SET " . implode(', ', $set) . " WHERE " . $key . " = '" . (int) $id . "'");
    }
}

/**
 * The erasure's steps for the entries site_log, product_audit and
 * import_reports (pg_privacy_erase_run()).
 */
function _pg_privacy_erase_apply_site_log($where, array $fields, array $scope, $name)
{
    pg_privacy_copied_write('log', 'log_id', $scope['copied']['site_log']);
}

function _pg_privacy_erase_apply_product_audit($where, array $fields, array $scope, $name)
{
    pg_privacy_copied_write('audit_log', 'id', $scope['copied']['product_audit']);
}

function _pg_privacy_erase_apply_import_reports($where, array $fields, array $scope, $name)
{
    pg_privacy_copied_write('imports', 'id', $scope['copied']['import_reports']);
}
