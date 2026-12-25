<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reading the install baseline (includes/install/baseline.sql): the state a
 * new site starts from, built by tools/build_install_baseline.php from an
 * english_default installation with every version run and the starter's
 * content, sample rows, words and region taken out. The file is the tables'
 * structure and the rows a site needs to run, with the released version it
 * was built at in its header.
 *
 * These functions only read the text: its statements, its version, and what
 * would make it wrong (tools/check_install_baseline.php, CI). Loading it into
 * a database is the installer's.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

function pg_install_baseline_path()
{
    return PG_FUNCTIONS_DIR . '/includes/install/baseline.sql';
}

// The version line of the header ("-- version: 2026.4.10"), '' without one.
function pg_install_baseline_version($sql)
{
    if (preg_match('/^-- version: ([0-9][0-9.]*)[ \t]*$/m', (string) $sql, $match) === 1) {
        return $match[1];
    }
    return '';
}

// The file's statements without their closing semicolons, in order. A
// semicolon inside a quoted value or a backticked name does not end one;
// comment lines between statements are skipped. A statement left open at the
// end (an unclosed quote, a missing semicolon) comes back as the last one
// with 'open' => true.
//
// Returns a list of array('sql' => statement, 'open' => bool).
function pg_install_baseline_statements($sql)
{
    $sql = (string) $sql;
    $length = strlen($sql);
    $statements = array();
    $current = '';
    $quote = '';
    for ($i = 0; $i < $length; $i++) {
        $char = $sql[$i];
        if ($quote !== '') {
            $current .= $char;
            if (($char === '\\') && ($quote === "'") && ($i + 1 < $length)) {
                $current .= $sql[++$i];
            } elseif ($char === $quote) {
                $quote = '';
            }
            continue;
        }
        // A comment line, only where a statement has not started.
        if (($char === '-') && (trim($current) === '') && (substr($sql, $i, 3) === '-- ' || substr($sql, $i, 3) === "--\n")) {
            $end = strpos($sql, "\n", $i);
            $i = ($end === false) ? $length : $end;
            continue;
        }
        if ($char === ';') {
            if (trim($current) !== '') {
                $statements[] = array('sql' => trim($current), 'open' => false);
            }
            $current = '';
            continue;
        }
        if (($char === "'") || ($char === '`')) {
            $quote = $char;
        }
        $current .= $char;
    }
    if (trim($current) !== '') {
        $statements[] = array('sql' => trim($current), 'open' => true);
    }
    return $statements;
}

// The tables the baseline holds no row of: the classic site's pages and
// looks, the starter's sample data, what the installer writes itself, and the
// region rows a region file writes (lists of docs/memory/platform/
// install-baseline-census*.md).
function pg_install_baseline_empty_tables()
{
    return array(
        // The classic sample site.
        'page', 'style', 'pregion', 'cregion', 'menus', 'menu_items', 'login_regions', 'aclfolder',
        'forms', 'form_data', 'form_fields', 'form_field_options', 'files', 'comments', 'search_items',
        // Sample data.
        'products', 'products_groups_xref', 'products_zones_xref', 'products_attributes_xref',
        'product_attributes', 'product_attribute_options', 'product_groups_attributes_xref',
        'product_submit_form_fields', 'product_price_history', 'products_images_xref',
        'product_groups_images_xref', 'tag_cloud_keywords', 'tag_cloud_keywords_xref',
        'offers', 'offer_actions', 'offer_rules', 'offers_offer_actions_xref',
        'offer_rules_products_xref', 'offer_actions_shipping_methods_xref', 'key_codes', 'gift_cards',
        'contacts', 'contacts_contact_groups_xref', 'address_book',
        'calendars', 'calendar_event_locations', 'calendar_events',
        'orders', 'order_items', 'order_item_gift_cards', 'order_tax_parts', 'ship_tos', 'shipping_tracking_numbers',
        'visitors', 'visitor_stats_hourly', 'visitor_content_hourly',
        'submitted_form_info', 'submitted_form_views', 'submitted_form_view_stats',
        'order_reports', 'order_report_filters', 'visitor_reports', 'auto_dialogs',
        'email_campaign_profiles',
        // Written by the installer.
        'user', 'log', 'dashboard_layout',
        // Region rows.
        'states', 'currencies', 'zones', 'zones_countries_xref', 'zones_states_xref',
        'tax_zones', 'tax_zone_taxes', 'tax_zones_countries_xref', 'tax_zones_states_xref',
        'shipping_methods', 'shipping_methods_zones_xref', 'excluded_transit_dates',
    );
}

// The table a CREATE TABLE or INSERT INTO statement names, '' for another.
function pg_install_baseline_statement_table($statement, $verb)
{
    $pattern = ($verb === 'create') ? '/^CREATE TABLE `([^`]+)`/' : '/^INSERT INTO `([^`]+)`/';
    return (preg_match($pattern, (string) $statement, $match) === 1) ? $match[1] : '';
}

// What is wrong with the baseline's text, one sentence a problem; an empty
// list when it is sound. $versions is the list of includes/migrations/
// versions.php: the header's version must be one of them and older than its
// newest row, the open version.
function pg_install_baseline_problems($sql, array $versions)
{
    $sql = (string) $sql;
    if (trim($sql) === '') {
        return array('The baseline is empty.');
    }

    $problems = array();
    $version = pg_install_baseline_version($sql);
    $open = (string) end($versions);
    if ($version === '') {
        $problems[] = 'The baseline names no version (a "-- version: <version>" line).';
    } elseif (!in_array($version, $versions, true)) {
        $problems[] = 'The baseline names version ' . $version . ', which is not in versions.php.';
    } elseif (version_compare($version, $open, '>=')) {
        $problems[] = 'The baseline names version ' . $version . ', not a released one: ' . $open . ' is open.';
    }

    $empty = array_flip(pg_install_baseline_empty_tables());
    $created = array();
    $config = false;
    foreach (pg_install_baseline_statements($sql) as $number => $statement) {
        $text = $statement['sql'];
        $label = 'Statement ' . ($number + 1);
        if ($statement['open']) {
            $problems[] = $label . ' is not closed (a quote or the semicolon is missing).';
            continue;
        }
        $table = pg_install_baseline_statement_table($text, 'create');
        if ($table !== '') {
            if (isset($created[$table])) {
                $problems[] = $label . ' creates table ' . $table . ' a second time.';
            }
            $created[$table] = true;
            continue;
        }
        $table = pg_install_baseline_statement_table($text, 'insert');
        if ($table === '') {
            $problems[] = $label . ' is neither CREATE TABLE nor INSERT INTO: ' . substr($text, 0, 60);
            continue;
        }
        if (!isset($created[$table])) {
            $problems[] = $label . ' fills table ' . $table . ' before it is created.';
        }
        if (isset($empty[$table])) {
            $problems[] = $label . ' holds rows of ' . $table . ', a table the baseline leaves empty.';
        }
        if ($table === 'config') {
            $config = true;
            if (($version !== '') && (strpos($text, "'" . $version . "'") === false)) {
                $problems[] = 'The config row does not carry version ' . $version . '.';
            }
        }
    }
    if (!$created) {
        $problems[] = 'The baseline creates no table.';
    } elseif (!$config) {
        $problems[] = 'The baseline has no config row.';
    }
    return $problems;
}
