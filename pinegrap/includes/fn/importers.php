<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The content import framework (2026.11.0, 11.0.156): a WordPress export
 * (WXR), a WooCommerce or a Shopify CSV is uploaded on import.php, read once
 * as a dry run, mapped, and then written in resumable chunks.
 *
 * - imports: one row per run (kind, file, status, mapping, counts, report).
 * - import_items: every row a run made, by kind and source key. The source
 *   key lets a resumed or repeated run skip what is already there, and the
 *   undo walks these rows within 30 days; older rows are swept, the imports
 *   row stays as the report.
 *
 * A reader lives in includes/import/<kind>.php and defines
 * pg_import_<kind>_open($file) (the first cursor, an array that survives
 * json_encode()), pg_import_<kind>_next(&$cursor) (the next item or null at
 * the end) and pg_import_<kind>_plan($item) (the dry run's line for it).
 * Optional: pg_import_<kind>_mapping($file) lists the mapping rows the
 * screen asks for the uploaded file; pg_import_<kind>_cut($cursor) tells a
 * file that breaks off (pg_import_cut()). An item is array('kind' => writer kind, 'source_key' => unique
 * within the export, 'title' => label, 'data' => what the writer needs).
 *
 * A writer lives in includes/import/write_<kind>.php and defines
 * pg_import_write_<kind>($item, $import) returning array('result' =>
 * 'made'|'skipped'|'failed', 'id' => the new row's id, 'reason' => text) and
 * pg_import_unwrite_<kind>($item_id) removing one made row through the
 * kind's own delete path.
 *
 * The place of a running import is data/temp/import_<id>.json, written after
 * every item, so a killed request carries on after the last item written.
 * Every reader asks pg_import_ready() first: files land before the upgrade.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The rows of people erased here (pg_import_item_erased()).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_imports.php');

// What the check knows of the file so far (pg_import_check_new()).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_check.php');

// Days an import can be undone after it finished.
const PG_IMPORT_UNDO_DAYS = 30;

// Skipped and failed lines the report keeps in full; the rest are counted.
const PG_IMPORT_REPORT_LINES = 2000;

// The characters a report line's reason holds.
const PG_IMPORT_REASON_LENGTH = 1000;

// Days an upload that was checked but never started keeps its file; the
// general job then removes the row and the file.
const PG_IMPORT_UNSTARTED_DAYS = 7;

// The value of a folder row's choice that leaves its pages or files out; the
// row's empty value imports them (pg_import_folder_row()).
const PG_IMPORT_LEAVE_OUT = 'leave_out';

/**
 * Thrown while the pictures of a body are fetched, when the time of the step
 * is up: nothing of the item is written yet, so the next step starts it again
 * and finds the pictures fetched so far (pg_import_write()). It
 * stands here and not in includes/import/media.php, as what catches it is
 * loaded without that file.
 */
class PgImportPicturesGoOn extends Exception
{
}

/**
 * The two tables come with the 2026.11.0 upgrade (11.0.156).
 *
 * @return bool
 */
function pg_import_ready()
{
    return pg_schema_has('imports') && pg_schema_has('import_items');
}

/**
 * The export kinds this site reads, each a value of the imports.kind ENUM:
 * pg_import_reader_file() takes only these.
 *
 * @return array<string,string> kind => label
 */
function pg_import_kinds()
{
    return array(
        'wordpress'   => lang('WordPress export (WXR)'),
        'woocommerce' => lang('WooCommerce products (CSV)'),
        'shopify'     => lang('Shopify products or customers (CSV)'),
        'squarespace' => lang('Squarespace site (XML), products or customers (CSV)'),
        'webflow'     => lang('Webflow collection, products or 301 redirects (CSV)'),
        'wix'         => lang('Wix collection, products or contacts (CSV)'),
    );
}

/**
 * What an import writes, as the import_items.kind ENUM lists them.
 *
 * @return array<string,string> kind => label
 */
function pg_import_writer_kinds()
{
    return array(
        'record'   => lang('Records'),
        'page'     => lang('Pages'),
        'file'     => lang('Files'),
        'comment'  => lang('Comments'),
        'contact'  => lang('Contacts'),
        'product'  => lang('Products'),
        'redirect' => lang('Redirects'),
        'user'     => lang('Authors'),
    );
}

/**
 * The kind of an export from its first bytes, '' when none fits. A WXR file
 * is RSS carrying the WordPress export namespace; a CSV is told apart by its
 * header line, read case-insensitively. Pure.
 *
 * Squarespace writes its site content in WordPress's format with nothing in
 * the channel head that names it, but its pages carry picture and form
 * addresses on squarespace.com: a WXR whose first bytes name Squarespace is
 * that kind, any other runs as WordPress.
 *
 * @param string $head the file's first few kilobytes
 * @return string
 */
function pg_import_detect_kind($head)
{
    $head = (string) $head;

    // A byte order mark before the first character.
    if (strncmp($head, "\xEF\xBB\xBF", 3) === 0) {
        $head = substr($head, 3);
    }

    if ((stripos($head, '<rss') !== false) && (stripos($head, 'wordpress.org/export/') !== false)) {
        return (stripos($head, 'squarespace') !== false) ? 'squarespace' : 'wordpress';
    }

    $line = strtok(str_replace("\r", "\n", ltrim($head)), "\n");

    if (!is_string($line) || ($line === '')) {
        return '';
    }

    $cells = array_map(function ($cell) {
        return strtolower(trim($cell, " \t\"'"));
    }, preg_split('/[,;\t]/', $line));

    $has = function ($names) use ($cells) {
        foreach ($names as $name) {
            if (!in_array($name, $cells, true)) {
                return false;
            }
        }

        return true;
    };

    // Shopify products: Handle with Body (HTML), URL handle with Option1
    // name since the columns were renamed; customers: the name columns
    // with the marketing consent column (named "Accepts Marketing" before
    // 2023, "Accepts Email Marketing" after).
    if ($has(array('handle', 'body (html)')) || $has(array('url handle', 'option1 name'))) {
        return 'shopify';
    }

    if ($has(array('first name', 'last name', 'email')) && ($has(array('accepts marketing')) || $has(array('accepts email marketing')))) {
        return 'shopify';
    }

    // WooCommerce's product exporter: ID, Type, SKU and Regular price.
    if ($has(array('id', 'type', 'sku', 'regular price'))) {
        return 'woocommerce';
    }

    // Squarespace products: Product Page with Product URL; customers: the
    // name columns with Customer Since (the file has no consent column).
    if ($has(array('product page', 'product url')) || $has(array('first name', 'last name', 'email', 'customer since'))) {
        return 'squarespace';
    }

    // Webflow products: Product Handle with Variant Price, the columns of
    // its import template.
    if ($has(array('product handle', 'variant price'))) {
        return 'webflow';
    }

    // Webflow's 301 redirects: two cells, a source and target header (the
    // ones pg_import_webflow_redirect_header() reads) or an old path and a
    // new address.
    if ((count($cells) === 2) && ((in_array($cells[0], array('source', 'old path', 'from', 'redirect from'), true) && in_array($cells[1], array('target', 'new path', 'to', 'redirect to'), true))
        || ((strpos($cells[0], '/') === 0) && preg_match('#^(/|https?://)#', $cells[1])))) {
        return 'webflow';
    }

    // A collection's CMS export: Webflow's carries Item ID and Slug, Wix's
    // the system fields ID with Owner or with its two dates.
    if ($has(array('item id', 'slug'))) {
        return 'webflow';
    }

    if ($has(array('id', 'owner')) || $has(array('id', 'created date', 'updated date'))) {
        return 'wix';
    }

    // Wix products: handle (handleId in the previous layout) with fieldType;
    // contacts: a name column with the labels or the e-mail subscription
    // status, as no help page lists its headings.
    if (($has(array('handle', 'fieldtype')) || $has(array('handleid', 'fieldtype')))) {
        return 'wix';
    }

    if (($has(array('first name')) || $has(array('last name'))) && ($has(array('labels')) || (bool) preg_grep('/subscri(ber|ption) status/', $cells))) {
        return 'wix';
    }

    return '';
}

/**
 * The kind of an uploaded file, with what to tell the person when it is not
 * read. A file pg_import_detect_kind() does not know may be a WooCommerce
 * export in another language, which its rows tell.
 *
 * @param string $file
 * @return array{kind:string,refusal:string}
 */
function pg_import_detect_file($file)
{
    $head = (string) @file_get_contents($file, false, null, 0, 8192);
    $kind = pg_import_detect_kind($head);

    if ($kind !== '') {
        return array('kind' => $kind, 'refusal' => '');
    }

    // An XML or a binary file has no rows to read.
    if ((strncmp(ltrim($head, "\xEF\xBB\xBF \t\r\n"), '<', 1) !== 0) && (strpos($head, "\0") === false) && pg_import_reader_load('woocommerce')) {
        $found = pg_import_woocommerce_recognize($file);

        if ($found['read']) {
            return array('kind' => 'woocommerce', 'refusal' => '');
        }

        if ($found['like']) {
            $refusal = lang('The file looks like a WooCommerce products export, but its columns cannot be told for certain: the headings are in another language and a column was left out, moved or added.');

            if ($found['doubt'] !== '') {
                $refusal .= ' ' . lang(array('string' => 'The first column in doubt is "{var:1}".', 'vars' => array($found['doubt'])));
            }

            return array('kind' => '', 'refusal' => $refusal . ' ' . lang('In WordPress, set the Language of your user profile to English (United States), export the products again with all columns, and upload the new file.'));
        }
    }

    return array('kind' => '', 'refusal' => lang('The file is not an export this screen knows: a WordPress or Squarespace site export (XML), a WooCommerce, Shopify, Squarespace, Webflow or Wix products CSV, a Shopify or Squarespace customers CSV, a Wix contacts CSV, a Webflow or Wix collection CSV, or a Webflow 301 redirects CSV.'));
}

/**
 * The reader file of a kind, '' when the kind has none on this site yet.
 *
 * @param string $kind
 * @return string
 */
function pg_import_reader_file($kind)
{
    if (!array_key_exists((string) $kind, pg_import_kinds())) {
        return '';
    }

    $file = PG_FUNCTIONS_DIR . '/includes/import/' . $kind . '.php';

    return is_file($file) ? $file : '';
}

/**
 * The next row of an export, false at the end; every reader of a CSV reads
 * its rows through here in all passes, so the byte offsets one pass keeps
 * hold for the others. The exports are plain CSV: a quote in a cell is doubled and a
 * backslash means nothing, so "3\" ends after the backslash. The NUL byte
 * as escape character turns fgetcsv()'s backslash escape off on every PHP
 * version ('' only does from 7.4), and is what WooCommerce writes with.
 *
 * @param resource $handle
 * @param string   $separator
 * @return array|false
 */
function pg_import_csv_cells($handle, $separator)
{
    return fgetcsv($handle, 0, $separator, '"', "\0");
}

/**
 * Loads a kind's reader; false when it has none or a function is missing.
 *
 * @param string $kind
 * @return bool
 */
function pg_import_reader_load($kind)
{
    $file = pg_import_reader_file($kind);

    if ($file === '') {
        return false;
    }

    require_once($file);

    foreach (array('open', 'next', 'plan') as $part) {
        if (!function_exists('pg_import_' . $kind . '_' . $part)) {
            return false;
        }
    }

    return true;
}

/**
 * Loads a writer kind's functions; false when this site has none yet.
 *
 * @param string $kind
 * @return bool
 */
function pg_import_writer_load($kind)
{
    if (!array_key_exists((string) $kind, pg_import_writer_kinds())) {
        return false;
    }

    $file = PG_FUNCTIONS_DIR . '/includes/import/write_' . $kind . '.php';

    if (is_file($file)) {
        require_once($file);
    }

    return function_exists('pg_import_write_' . $kind);
}

/**
 * What the writer of $kind answers for an item it will not write, null when
 * it would write it or has no check of its own
 * (pg_import_precheck_<kind>($item, $import) in its file). The dry run and
 * the run both ask it, so an item the run will refuse (an e-mail address or
 * a SKU the site holds already) is not counted as new. A check gives the
 * reason, which the run counts as skipped, or a writer's answer when the run
 * counts it as failed.
 *
 * @param string $kind
 * @param array  $item
 * @param array  $import pg_import_get(); in the dry run with 'check'
 *                       (pg_import_check_new())
 * @return array{result:string,id:int,reason:string}|null
 */
function pg_import_refusal($kind, $item, $import = array())
{
    $check = 'pg_import_precheck_' . $kind;

    if (!pg_import_writer_load($kind) || !function_exists($check)) {
        return null;
    }

    $refusal = call_user_func($check, $item, $import);
    $refusal = is_array($refusal) ? $refusal : array('result' => 'skipped', 'reason' => $refusal);
    $reason = trim((string) $refusal['reason']);

    return ($reason === '') ? null : array('result' => $refusal['result'], 'id' => 0, 'reason' => $reason);
}

/**
 * The reason of pg_import_refusal(), '' when the item would be written.
 *
 * @param string $kind
 * @param array  $item
 * @param array  $import
 * @return string
 */
function pg_import_precheck($kind, $item, $import = array())
{
    $refusal = pg_import_refusal($kind, $item, $import);

    return ($refusal === null) ? '' : $refusal['reason'];
}

/**
 * Why no writer is asked about an item, '' when one is: the check and the run
 * both start with it.
 *
 * @param string $kind
 * @param string $key  the source key
 * @return string
 */
function pg_import_item_problem($kind, $key)
{
    if (trim((string) $key) === '') {
        return lang('The item has no source id.');
    }

    return pg_import_writer_load($kind) ? '' : lang('This site cannot write this kind of item yet.');
}

/**
 * A writer's answer in the one shape the run counts, whatever it returned.
 * Pure.
 *
 * @param mixed $answer
 * @return array{result:string,id:int,reason:string,counted:string}
 */
function pg_import_writer_answer($answer)
{
    if (!is_array($answer) || !in_array($answer['result'] ?? '', array('made', 'skipped', 'failed'), true)) {
        return array('result' => 'failed', 'id' => 0, 'reason' => lang('The writer gave no answer.'));
    }

    $id = (int) ($answer['id'] ?? 0);

    // A made row without its id could never be undone.
    if (($answer['result'] === 'made') && ($id <= 0)) {
        return array('result' => 'failed', 'id' => 0, 'reason' => lang('The writer made a row but did not say which.'));
    }

    return array('result' => $answer['result'], 'id' => $id, 'reason' => trim((string) ($answer['reason'] ?? '')), 'counted' => (string) ($answer['counted'] ?? ''));
}

/**
 * An empty tally: made, skipped and failed per writer kind.
 *
 * @return array<string,array<string,int>>
 */
function pg_import_counts_empty()
{
    return array();
}

/**
 * Adds one result to the tally: skipped counts every item left out, seen
 * those of them imported already. A tally stored before seen was counted has
 * no such key. Pure.
 *
 * @param array  $counts
 * @param string $kind
 * @param string $result made, skipped or failed
 * @param bool   $seen   skipped because it was imported already
 * @return array
 */
function pg_import_tally($counts, $kind, $result, $seen = false)
{
    $counts = is_array($counts) ? $counts : array();
    $kind = (string) $kind;

    if (!isset($counts[$kind]) || !is_array($counts[$kind])) {
        $counts[$kind] = array('made' => 0, 'skipped' => 0, 'failed' => 0, 'seen' => 0);
    }

    if (in_array($result, array('made', 'skipped', 'failed'), true)) {
        $counts[$kind][$result] = (int) ($counts[$kind][$result] ?? 0) + 1;
    }

    if ($seen && ($result === 'skipped')) {
        $counts[$kind]['seen'] = (int) ($counts[$kind]['seen'] ?? 0) + 1;
    }

    return $counts;
}

/**
 * The check's counts when the mapping row that makes a kind is left out: what
 * would be new of it is skipped by the run (failed is the check's "Cannot be
 * placed"). The row is chosen after the check, so the screen asks this. Pure.
 *
 * @param array    $counts
 * @param string   $kind
 * @param int|null $moves how many of the new ones go with the row, null for all
 * @return array
 */
function pg_import_counts_left_out($counts, $kind, $moves = null)
{
    $counts = (array) $counts;

    if (isset($counts[$kind])) {
        $made = (int) ($counts[$kind]['made'] ?? 0);
        $moves = ($moves === null) ? $made : min($made, (int) $moves);
        $counts[$kind]['failed'] = (int) ($counts[$kind]['failed'] ?? 0) + $moves;
        $counts[$kind]['made'] = $made - $moves;
    }

    return $counts;
}

/**
 * The mapping row of a folder. Its first choice, the empty value, imports
 * and says where to; leave_out is the text of the choice that leaves the kind
 * out (PG_IMPORT_LEAVE_OUT), which the screen puts after the folders.
 *
 * @param string $what pages, files, or pictures: the files of an export that
 *                     lists none of its own, only pictures of its rows
 * @return array
 */
function pg_import_folder_row($what)
{
    $row = array('type' => 'folder', 'required' => false);

    if ($what === 'pages') {
        return $row + array(
            'label'     => lang('Folder for pages'),
            'first'     => lang('Into the drafts, no folder chosen yet'),
            'leave_out' => lang('Leave the pages out'),
            'help'      => lang('If the pages are left out, their comments are skipped and their old addresses get no redirect.'),
            'makes'     => 'page',
            'left_out'  => lang('Pages are left out of this import.'),
        );
    }

    $row['first'] = lang('Into the root folder');

    if ($what === 'pictures') {
        return $row + array(
            'label'     => lang('Folder for pictures'),
            'leave_out' => lang('Leave the pictures out'),
            'help'      => lang('If the pictures are left out, products and records are made without them, and pictures inside a text are still loaded from the old site.'),
        );
    }

    return $row + array(
        'label'     => lang('Folder for files'),
        'leave_out' => lang('Leave the files out'),
        'help'      => lang('If the files are left out, posts get no featured image, and pictures inside a text are still loaded from the old site.'),
        'makes'     => 'file',
        'left_out'  => lang('Files are left out of this import.'),
    );
}

/**
 * The mapping row of the product group a file's categories go under. Its
 * first choice, the empty value, is the top of the catalogue, which a shop
 * page for a group below it does not show.
 *
 * @return array
 */
function pg_import_product_group_row()
{
    return array(
        'label'    => lang('Product group the categories go under'),
        'type'     => 'product_group',
        'required' => false,
        'first'    => lang('At the top of the catalog'),
        'help'     => lang('A shop page lists one group and what is below it: choose the group your shop page lists, or its visitors do not see the products.'),
    );
}

/**
 * The value of a mapping row that leaves its kind out: a folder row's own
 * choice, any other row's empty one. Pure.
 *
 * @param array $row
 * @return string
 */
function pg_import_row_out_value($row)
{
    return isset($row['leave_out']) ? PG_IMPORT_LEAVE_OUT : '';
}

/**
 * Whether the import was started with this folder row's kind left out. Pure.
 *
 * @param array  $import pg_import_get()
 * @param string $name   page_folder or file_folder
 * @return bool
 */
function pg_import_left_out($import, $name)
{
    return (string) ($import['mapping'][$name] ?? '') === PG_IMPORT_LEAVE_OUT;
}

/**
 * What the check's screen changes with a mapping row, by item kind: the row
 * that makes the kind, the value that leaves it out, whether it starts
 * chosen, the reason of what is left out and how many go with it (null: all
 * new ones). Comments on the file's pages go with the pages. Pure.
 *
 * @param array $rows          the mapping rows
 * @param int   $page_comments the check's comments on pages it would make
 * @return array<string,array{name:string,out:string,chosen:bool,left_out:string,moves:int|null}>
 */
function pg_import_rows_by_kind($rows, $page_comments)
{
    $by = array();

    foreach ((array) $rows as $name => $row) {
        if (!isset($row['makes'])) {
            continue;
        }

        $out = pg_import_row_out_value($row);
        $by[$row['makes']] = array('name' => (string) $name, 'out' => $out, 'chosen' => ((string) ($row['default'] ?? '') !== $out), 'left_out' => (string) $row['left_out'], 'moves' => null);

        if (($row['makes'] === 'page') && ((int) $page_comments > 0)) {
            $by['comment'] = array('left_out' => lang('The post of this comment was not imported.'), 'moves' => (int) $page_comments) + $by['page'];
        }
    }

    return $by;
}

/**
 * The tally of a finished run in the groups the check before it names: made,
 * imported already, skipped for another reason, failed. Pure.
 *
 * @param array $counts
 * @return array|null null for a run counted before the two were told apart
 */
function pg_import_result_groups($counts)
{
    $groups = array();
    $told = !$counts;

    foreach ((array) $counts as $kind => $row) {
        $told = $told || isset($row['seen']);
        $seen = (int) ($row['seen'] ?? 0);
        $groups[$kind] = array(
            'made'    => (int) ($row['made'] ?? 0),
            'seen'    => $seen,
            'skipped' => max(0, (int) ($row['skipped'] ?? 0) - $seen),
            'failed'  => (int) ($row['failed'] ?? 0),
        );
    }

    return $told ? $groups : null;
}

/**
 * Totals over every kind of a tally. Pure.
 *
 * @param array $counts
 * @return array{made:int,skipped:int,failed:int}
 */
function pg_import_totals($counts)
{
    $totals = array('made' => 0, 'skipped' => 0, 'failed' => 0);

    foreach ((array) $counts as $row) {
        foreach ($totals as $key => $value) {
            $totals[$key] = $value + (int) ($row[$key] ?? 0);
        }
    }

    return $totals;
}

/**
 * Adds a skipped or failed line to the report: kept in full up to
 * PG_IMPORT_REPORT_LINES, counted beyond. Made rows are not listed, the
 * tally and import_items hold them, unless the writer gave a note (a
 * picture kept at its old address). Pure.
 *
 * @param array  $report array('lines' => array, 'more' => int)
 * @param string $result
 * @param array  $item
 * @param string $reason
 * @return array
 */
function pg_import_report_add($report, $result, $item, $reason)
{
    $report = is_array($report) ? $report : array();
    $report += array('lines' => array(), 'more' => 0);

    if (($result === 'made') && (trim((string) $reason) === '')) {
        return $report;
    }

    if (count($report['lines']) >= PG_IMPORT_REPORT_LINES) {
        $report['more']++;

        return $report;
    }

    $report['lines'][] = array(
        'result' => (string) $result,
        'kind'   => (string) ($item['kind'] ?? ''),
        'key'    => mb_substr((string) ($item['source_key'] ?? ''), 0, 191),
        'title'  => mb_substr((string) ($item['title'] ?? ''), 0, 200),
        'reason' => mb_substr((string) $reason, 0, PG_IMPORT_REASON_LENGTH),
    );

    return $report;
}

/**
 * The report with one more of what a writer only counts ('counted' in its
 * answer): too many rows can say it for a line each. Pure.
 *
 * @param array  $report
 * @param string $what   '' for nothing, a space between two
 * @return array
 */
function pg_import_report_count($report, $what)
{
    foreach (array_filter(explode(' ', (string) $what), 'strlen') as $one) {
        $report['counted'][$one] = (int) ($report['counted'][$one] ?? 0) + 1;
    }

    return $report;
}

/**
 * The report with one more customer the file marks tax exempt: the contact's
 * id, which names them only as long as the contact is on file, or one more
 * row that has no contact here. Pure.
 *
 * @param array $report
 * @param int   $contact_id 0 for none
 * @return array
 */
function pg_import_report_tax_exempt($report, $contact_id)
{
    if ((int) $contact_id > 0) {
        $report['tax_exempt'][(int) $contact_id] = 1;

        return $report;
    }

    return pg_import_report_count($report, 'tax_exempt_no_contact');
}

/**
 * What the check says of the prices in a shop's file before they are taken as
 * they stand: no file tells whether they hold their tax, and a price that
 * does would be taxed a second time where the tax is added at the checkout.
 * Pure but for lang().
 *
 * @param bool $tax_on  the shop charges tax
 * @param bool $include its prices hold their tax
 * @return string '' for a shop that charges none
 */
function pg_import_price_tax_sentence($tax_on, $include)
{
    if (!$tax_on) {
        return '';
    }

    return $include
        ? lang('The file does not say whether its prices hold their tax. This shop\'s prices do: a customer pays the price in the file. If the old shop added the tax at the checkout, look at Prices include tax in Site Settings › Ecommerce › Store before you start.')
        : lang('The file does not say whether its prices hold their tax. This shop adds the tax to them at the checkout. If the old shop\'s prices held it already, customers would pay it twice: look at Prices include tax in Site Settings › Ecommerce › Store before you start.');
}

/**
 * What the screen says of an exemption the old shop had: none is taken over,
 * and where staff leave the tax off a sale.
 *
 * @return string
 */
function pg_import_tax_exempt_sentence()
{
    return lang('No tax exemption is taken over from the old shop: for a sale without tax, staff switch on Tax-Exempt in Add Local Order, which shows it while Allow tax-exempt is on in Site Settings › Ecommerce › Store.');
}

/**
 * The sentences of what the report counted.
 *
 * @param array $report
 * @param bool  $undone the import was undone: what was said of the articles,
 *                      links and redirects it had made is left out
 * @return string[]
 */
function pg_import_report_counted($report, $undone = false)
{
    $erased = pg_import_erased_count_text($report['counted']['erased'] ?? 0);
    $yes = (int) ($report['counted']['sms_yes_lost'] ?? 0);
    $no = (int) ($report['counted']['sms_no_lost'] ?? 0);
    $held = (int) ($report['counted']['email_held'] ?? 0);
    $sms_held = (int) ($report['counted']['sms_held'] ?? 0);
    $gave_way = (int) ($report['counted']['undone_gave_way'] ?? 0);
    $sentences = ($erased !== '') ? array($erased) : array();
    $in_use = (int) ($report['counted']['files_in_use'] ?? 0);
    $unsure = (int) ($report['counted']['files_unsure'] ?? 0);

    if ($in_use > 0) {
        $sentences[] = lang(array('string' => 'Files of this import that stay, because something else on the site shows them: {var:1}', 'vars' => array(pg_format_number($in_use, 0))));
    }

    if ($unsure > 0) {
        $sentences[] = lang(array('string' => 'Files of this import that stay, because it could not be checked whether something shows them: {var:1}', 'vars' => array(pg_format_number($unsure, 0))));
    }

    if (!$undone) {
        $sentences = array_merge($sentences, pg_import_report_made($report));
    }

    if ($gave_way > 0) {
        $sentences[] = lang(array('string' => 'Products of an undone import that gave their SKU to a new one: {var:1}. They stay in the Recycle Bin with their orders.', 'vars' => array(pg_format_number($gave_way, 0))));
    }

    if ($held > 0) {
        $sentences[] = lang(array('string' => 'Contacts imported as opted out, because their e-mail address opted out earlier: {var:1}', 'vars' => array(pg_format_number($held, 0))));
    }

    if ($sms_held > 0) {
        $sentences[] = lang(array('string' => 'Contacts whose yes to marketing SMS was not taken, because they refused marketing SMS earlier: {var:1}', 'vars' => array(pg_format_number($sms_held, 0))));
    }

    if ($yes + $no === 0) {
        return $sentences;
    }

    $sentences[] = lang(array(
        'string' => 'Answers to marketing SMS not kept, because the row has no mobile number a message can go to: {var:1} (yes: {var:2}, no: {var:3})',
        'vars'   => array(pg_format_number($yes + $no, 0), pg_format_number($yes, 0), pg_format_number($no, 0)),
    ));

    return $sentences;
}

/**
 * The sentences about what an import made: articles without an owner and the
 * screen where one is given by hand, links turned to the files brought in,
 * and redirects from the files' old addresses.
 *
 * @param array $report
 * @return string[]
 */
function pg_import_report_made($report)
{
    $no_owner = (int) ($report['counted']['no_owner'] ?? 0);
    $links = (int) ($report['counted']['links_turned'] ?? 0);
    $redirects = (int) ($report['counted']['file_redirects'] ?? 0);
    $sentences = array();

    if ($no_owner > 0) {
        $sentences[] = lang(array(
            'string' => 'Articles without an owner, because no account that an import made for their author was found: {var:1}. To give one an owner by hand, open it in {var:2} and use "{var:3}".',
            'vars'   => array(pg_format_number($no_owner, 0), lang('Submitted Forms'), lang('Give this record to an account')),
        ));
    }

    if ($links > 0) {
        $sentences[] = lang(array('string' => 'Links in the imported texts that now lead to the files brought in: {var:1}', 'vars' => array(pg_format_number($links, 0))));
    }

    if ($redirects > 0) {
        $sentences[] = lang(array('string' => 'Old addresses of files, pictures aside, that now send visitors to the file here (301): {var:1}', 'vars' => array(pg_format_number($redirects, 0))));
    }

    return $sentences;
}

/**
 * Where a file breaks off: the title of the last whole item its reader gave,
 * '' when it is not known; null for a whole file, and for a kind whose
 * format has no end to look for (a CSV). Asked of the cursor the reader left
 * behind, at the end of the file or where the check's time ran out.
 *
 * @param string $kind
 * @param array  $cursor
 * @return array{last:string}|null
 */
function pg_import_cut($kind, $cursor)
{
    $asked = 'pg_import_' . $kind . '_cut';

    return function_exists($asked) ? call_user_func($asked, (array) $cursor) : null;
}

/**
 * What the screen says of a file that breaks off.
 *
 * @param array $cut  pg_import_cut()
 * @param bool  $done the import has run; else it is only checked
 * @return string
 */
function pg_import_cut_sentence($cut, $done)
{
    $last = (string) ($cut['last'] ?? '');

    if ($last === '') {
        $text = lang('This file is not whole: it breaks off before its end.');
    } else {
        $text = lang(array('string' => 'This file is not whole: it breaks off after "{var:1}", and nothing after that can be read.', 'vars' => array($last)));
    }

    return $text . ' ' . ($done
        ? lang('What was missing was not imported. Download the export again and import the new file: what is here already is skipped.')
        : lang('Download the export again and upload the new file, or start the import with what is there.'));
}

/**
 * Whether a finished import can still be undone at $now. Pure.
 *
 * @param string $status
 * @param int    $finished_at
 * @param int    $now
 * @return bool
 */
function pg_import_undo_open($status, $finished_at, $now)
{
    if (!in_array((string) $status, array('done', 'failed', 'running'), true)) {
        return false;
    }

    // A run stopped halfway has no end time; it can be undone at once.
    if ((int) $finished_at === 0) {
        return true;
    }

    return ((int) $now - (int) $finished_at) < (PG_IMPORT_UNDO_DAYS * 86400);
}

/**
 * The mapping the screen posted, kept to the rows the reader asked for and
 * the choices offered for each; anything else is dropped. A text row takes
 * what was typed, trimmed and cut to 191 characters. Pure.
 *
 * @param array $rows    name => array('choices' => array(value => label), 'required' => bool, 'type' => string)
 * @param array $posted  name => value
 * @return array{mapping:array<string,string>,missing:string[]}
 */
function pg_import_mapping_clean($rows, $posted)
{
    $mapping = array();
    $missing = array();

    foreach ((array) $rows as $name => $row) {
        $value = (isset($posted[$name]) && is_scalar($posted[$name])) ? (string) $posted[$name] : '';
        $choices = (array) ($row['choices'] ?? array());

        if (($row['type'] ?? '') === 'text') {
            $value = mb_substr(trim($value), 0, 191);
            $choices = array($value => $value);
        }

        if (($value !== '') && array_key_exists($value, $choices)) {
            $mapping[$name] = $value;
        } elseif (!empty($row['required'])) {
            $missing[] = (string) $name;
        }
    }

    return array('mapping' => $mapping, 'missing' => $missing);
}

/**
 * Whether a form field of $type may take a mapping row whose writer fills
 * only $types (all when empty). An information field holds no value and
 * never does; nor does a rows field ($kind), whose text is the codes of
 * rows kept as records of another form. Pure.
 *
 * @param string   $type
 * @param string[] $types
 * @param string   $kind  the field's collection kind
 * @return bool
 */
function pg_import_field_fits($type, $types, $kind = '')
{
    $type = (string) $type;

    if (($type === '') || ($type === 'information') || ($kind === 'rows')) {
        return false;
    }

    return !$types || in_array($type, (array) $types, true);
}

/**
 * Whether a field keeps a text as plain text, so that a formatted one loses
 * its headings, links, tables and pictures in it: a text box, or a text area
 * without the rich text editor. Pure.
 *
 * @param string $type
 * @param mixed  $wysiwyg the field's wysiwyg flag
 * @return bool
 */
function pg_import_field_plain($type, $wysiwyg)
{
    return ($type === 'text box') || (($type === 'text area') && empty($wysiwyg));
}

/**
 * The choices of a tree picker (folders, product groups): id => label in
 * tree order, siblings in the order given, each label its path ("Shop ›
 * private"), so two folders of one name tell apart. A lone top node (the
 * root folder) leads every path, so it is left out of them. A node in
 * $left_out drops with everything below it. Pure.
 *
 * @param array $rows     id => array('parent' => id, 'name' => text), siblings in order
 * @param int[] $left_out ids whose subtree is not offered
 * @return array<string,string>
 */
function pg_import_tree_choices($rows, $left_out)
{
    $children = array();

    foreach ((array) $rows as $id => $row) {
        $children[(int) ($row['parent'] ?? 0)][] = (int) $id;
    }

    $left_out = array_flip(array_map('intval', (array) $left_out));
    $choices = array();
    $seen = array();

    $lone_top = (count($children[0] ?? array()) === 1);

    // Depth first from the top nodes; $path holds the names that lead the
    // labels below.
    $walk = function ($parent, $path) use (&$walk, &$choices, &$seen, $children, $left_out, $rows, $lone_top) {
        foreach ($children[$parent] ?? array() as $id) {
            if (isset($left_out[$id]) || isset($seen[$id])) {
                continue;
            }

            $seen[$id] = true;
            $name = (string) ($rows[$id]['name'] ?? '');
            $own = array_merge($path, array($name));
            $choices[(string) $id] = implode(' › ', $own);
            $walk($id, (($parent === 0) && $lone_top) ? array() : $own);
        }
    };

    $walk(0, array());

    return $choices;
}

/**
 * A weight or size in the unit an export names, as products keeps it: in
 * pounds or inches (the product screen converts typed kilograms and
 * centimetres the same way), so a shop's kilograms stored as written would
 * ship as less than half their weight. Four places, the column's precision;
 * '' for none, zero or less, a figure its column cannot hold, and a unit
 * pg_measure_units() does not know, which is never guessed.
 *
 * @param float|int|string $figure
 * @param string           $unit   kg, g, lb, lbs, oz; cm, mm, m, in, ft, yd
 * @param string           $field  'weight', 'length', 'width' or 'height'
 * @return string
 */
function pg_import_measure($figure, $unit, $field)
{
    if (!is_numeric($figure) || !((float) $figure > 0)) {
        return '';
    }

    $stored = pg_measure_with_unit(number_format((float) $figure, 10, '.', '') . ' ' . trim((string) $unit), $field);

    return (($stored !== null) && ($stored > 0) && ($stored <= 99999999.9999)) ? rtrim(rtrim(number_format($stored, 4, '.', ''), '0'), '.') : '';
}

/**
 * A stock count of an export, null for a cell that is no number. A dot or a
 * comma before three digits groups thousands ("1,000", "1.000": a file saved
 * again by a spreadsheet program), any other dot is a decimal one. Less than
 * none is 0. Pure.
 *
 * @param string $cell
 * @return int|null
 */
function pg_import_stock_count($cell)
{
    $cell = trim((string) $cell);

    if (preg_match('/^[1-9]\d{0,2}(?:(?:,\d{3})+|(?:\.\d{3})+)$/D', $cell)) {
        $cell = str_replace(array(',', '.'), '', $cell);
    }

    return is_numeric($cell) ? max(0, (int) $cell) : null;
}

/**
 * The mapping row that asks the unit of a file's Weight column, or of its
 * Length, Width and Height columns. 'none' leaves the figures out.
 *
 * @param string $name    'weight_unit' or 'dimension_unit'
 * @param string $default the unit it starts on, '' for none
 * @param string $help    a line under the row
 * @return array
 */
function pg_import_measure_unit_row($name, $default, $help = '')
{
    $weight = ($name === 'weight_unit');

    return array(
        'label'    => $weight ? lang('Unit of the Weight column') : lang('Unit of the Length, Width and Height columns'),
        'type'     => 'select',
        'required' => true,
        'default'  => $default,
        'help'     => $help,
        'choices'  => ($weight
            ? array('kg' => lang('Kilograms (kg)'), 'g' => lang('Grams (g)'), 'lb' => lang('Pounds (lb)'), 'oz' => lang('Ounces (oz)'))
            : array('cm' => lang('Centimetres (cm)'), 'mm' => lang('Millimetres (mm)'), 'm' => lang('Metres (m)'), 'in' => lang('Inches (in)'), 'ft' => lang('Feet (ft)'), 'yd' => lang('Yards (yd)')))
            + array('none' => lang('Leave out')),
    );
}

/**
 * The report of a run that ends before its reader does (stopped by Undo, or
 * its kept file gone): the skipped and failed lines it gathered, which live
 * in its cursor file until the run finishes. Pure.
 *
 * @param array      $report the imports row's report
 * @param array|null $state  pg_import_cursor_read()
 * @param string[]   $marks  the import's mark: lines about them name nobody
 * @return array
 */
function pg_import_stopped_report($report, $state, $marks = array())
{
    if (is_array($state) && isset($state['report']) && is_array($state['report'])) {
        $report = $state['report'];
        $report['lines'] = pg_import_lines_erased((array) ($report['lines'] ?? array()), $state['of'] ?? array(), $marks);
    }

    return (is_array($report) ? $report : array()) + array('lines' => array(), 'more' => 0);
}

// ---- Files ---------------------------------------------------------------

// The uploaded export, kept until the import is undone or swept.
function pg_import_source_path($import_id, $file_name)
{
    $extension = strtolower(pathinfo(pg_basename((string) $file_name), PATHINFO_EXTENSION));

    if (!in_array($extension, array('xml', 'csv', 'txt', 'zip'), true)) {
        $extension = 'dat';
    }

    return PG_FUNCTIONS_DIR . '/data/temp/import_' . (int) $import_id . '_source.' . $extension;
}

// Where a running import keeps its place. Losing the file (the clean up
// tool empties data/temp) starts the reader from the first item again; the
// source keys already written are then skipped.
function pg_import_cursor_path($import_id)
{
    return PG_FUNCTIONS_DIR . '/data/temp/import_' . (int) $import_id . '.json';
}

/**
 * The saved place of an import, null when there is none.
 *
 * @param int $import_id
 * @return array|null
 */
function pg_import_cursor_read($import_id)
{
    $path = pg_import_cursor_path($import_id);

    if (!is_file($path)) {
        return null;
    }

    $state = json_decode((string) @file_get_contents($path), true);

    return (is_array($state) && isset($state['cursor']) && is_array($state['cursor'])) ? $state : null;
}

function pg_import_cursor_write($import_id, $state)
{
    $path = pg_import_cursor_path($import_id);

    // Written next to it and renamed, so a killed request never leaves half
    // a file that would start the reader over.
    if (@file_put_contents($path . '.tmp', json_encode($state)) !== false) {
        @rename($path . '.tmp', $path);
    }
}

// ---- Rows ----------------------------------------------------------------

/**
 * One imports row with its JSON columns decoded, null when not found.
 *
 * @param int $import_id
 * @return array|null
 */
function pg_import_get($import_id)
{
    $row = db_item("SELECT * FROM imports WHERE id = '" . (int) $import_id . "'");

    if (!is_array($row)) {
        return null;
    }

    foreach (array('mapping', 'counts', 'report') as $column) {
        $decoded = json_decode((string) $row[$column], true);
        $row[$column] = is_array($decoded) ? $decoded : array();
    }

    return $row;
}

/**
 * A new imports row for an uploaded file.
 *
 * @param string $kind
 * @param string $file_name the name the person gave
 * @param int    $user_id
 * @return int
 */
function pg_import_create($kind, $file_name, $user_id)
{
    db("INSERT INTO imports SET
        kind = '" . e($kind) . "',
        file_name = '" . e(mb_substr(pg_basename((string) $file_name), 0, 255)) . "',
        status = 'uploaded',
        user_id = '" . (int) $user_id . "',
        created_at = UNIX_TIMESTAMP()");

    return (int) mysqli_insert_id(db::$con);
}

function pg_import_save($import_id, $columns)
{
    $sets = array();

    foreach ($columns as $column => $value) {
        if (is_array($value)) {
            $value = json_encode($value);
        }

        $sets[] = "`" . $column . "` = '" . e((string) $value) . "'";
    }

    if ($sets) {
        db("UPDATE imports SET " . implode(', ', $sets) . " WHERE id = '" . (int) $import_id . "'");
    }
}

/**
 * The imports earlier runs of the same kind made that are not undone: a
 * second upload of the same export skips what the first one wrote.
 *
 * @param array $import
 * @return int[]
 */
function pg_import_related_ids($import)
{
    $ids = array_map('intval', (array) db_values("SELECT id FROM imports
        WHERE kind = '" . e($import['kind']) . "' AND status <> 'undone' AND id <= '" . (int) $import['id'] . "'"));

    return $ids ?: array((int) $import['id']);
}

/**
 * The row an earlier item of these imports made, 0 when none: writers use it
 * to find the record a comment belongs to, and the run to skip a source key
 * already written.
 *
 * @param int[]  $import_ids
 * @param string $kind
 * @param string $source_key
 * @return int
 */
function pg_import_item_id($import_ids, $kind, $source_key)
{
    $ids = implode(',', array_map('intval', (array) $import_ids));

    if ($ids === '') {
        return 0;
    }

    return (int) db_value("SELECT item_id FROM import_items
        WHERE import_id IN (" . $ids . ") AND kind = '" . e($kind) . "' AND source_key = '" . e(mb_substr((string) $source_key, 0, 191)) . "'
        LIMIT 1");
}

/**
 * What an earlier item with this item's source key made: its id, whether it
 * is gone from the site since and, of a product, whether it lies in the
 * Recycle Bin; null when nothing did. A shop's export
 * names no shop, so two shops with a product of one handle share its key: a
 * product another import made counts only when its SKU or its title is this
 * item's too (pg_import_product_differs()).
 *
 * @param array $import
 * @param int[] $related pg_import_related_ids()
 * @param array $item
 * @return array{id:int,gone:bool,binned:bool}|null
 */
function pg_import_seen($import, $related, $item)
{
    $kind = (string) ($item['kind'] ?? '');
    $key = mb_substr(trim((string) ($item['source_key'] ?? '')), 0, 191);
    $id = pg_import_item_id($related, $kind, $key);

    if ($id <= 0) {
        return null;
    }

    if (($kind === 'product') && (pg_import_item_id(array((int) $import['id']), $kind, $key) === 0)
        && pg_import_product_differs(db_item("SELECT name, short_description FROM products WHERE id = '" . $id . "'"), $item)) {
        return null;
    }

    return array('id' => $id, 'gone' => !pg_import_item_there($kind, $id), 'binned' => ($kind === 'product') && pg_catalog_product_binned($id));
}

/**
 * Whether a product an earlier import made is another product than the
 * item's: neither its SKU (one of the item's variations' too) nor its title
 * is the same, case ignored. A variation's title starts with its product's.
 * False for a product that is gone: nothing is left to compare. Pure.
 *
 * @param array|null $product name (the SKU), short_description
 * @param array      $item
 * @return bool
 */
function pg_import_product_differs($product, $item)
{
    if (!is_array($product) || !$product) {
        return false;
    }

    $data = (array) ($item['data'] ?? array());
    $skus = array((string) ($data['sku'] ?? ''));

    foreach ((array) ($data['variants'] ?? array()) as $variant) {
        $skus[] = (string) ($variant['sku'] ?? '');
    }

    $title = mb_strtolower(mb_substr(trim((string) ($item['title'] ?? '')), 0, 100));

    return !in_array(mb_strtolower((string) $product['name']), array_map('mb_strtolower', array_filter($skus, 'strlen')), true)
        && (($title === '') || (mb_strpos(mb_strtolower((string) $product['short_description']), $title) !== 0));
}

/**
 * Whether the row an item made is still on the site; one in the Recycle Bin
 * is.
 *
 * @param string $kind
 * @param int    $id
 * @return bool
 */
function pg_import_item_there($kind, $id)
{
    $tables = array(
        'record'   => array('forms', 'id'),
        'page'     => array('page', 'page_id'),
        'file'     => array('files', 'id'),
        'comment'  => array('comments', 'id'),
        'contact'  => array('contacts', 'id'),
        'product'  => array('products', 'id'),
        'redirect' => array('short_links', 'id'),
        'user'     => array('user', 'user_id'),
    );

    if (!isset($tables[$kind])) {
        return true;
    }

    return (int) db_value("SELECT COUNT(*) FROM " . $tables[$kind][0] . " WHERE " . $tables[$kind][1] . " = '" . (int) $id . "'") > 0;
}

/**
 * The words for an item imported before. Pure.
 *
 * @param array $seen pg_import_seen()
 * @return string
 */
function pg_import_seen_reason($seen)
{
    if (!empty($seen['binned'])) {
        return lang('Imported already; it is in the Recycle Bin.');
    }

    return !empty($seen['gone']) ? lang('Imported already, and deleted on this site since.') : lang('Imported already.');
}

/**
 * A skipped item's answer with what its kind's writer adds to the reason
 * (pg_import_skipped_<kind>()): what the row said and the site keeps, or
 * what the skip leaves open.
 *
 * @param array $answer
 * @param array $item
 * @param array $import
 * @return array{result:string,id:int,reason:string}
 */
function pg_import_skipped_answer($answer, $item, $import)
{
    $after = 'pg_import_skipped_' . (string) ($item['kind'] ?? '');

    // A product's part is about its old addresses, the redirect writer's.
    pg_import_writer_load('redirect');

    if (($answer['result'] === 'skipped') && function_exists($after)) {
        $answer['reason'] = trim($answer['reason'] . ' ' . call_user_func($after, $item, $import));
    }

    return $answer;
}

// ---- The run ---------------------------------------------------------------

/**
 * One item through its writer: skipped when these imports wrote its source
 * key already (seen) or for the reason the check names, else written and,
 * when made, listed in import_items. The row of a person erased here is
 * skipped before anything of it is read (erased: the report names it by
 * pg_import_erased_item()). The import's mark is held until the item is
 * written, so an erasure finds it whole or it is not written.
 *
 * @param array $import
 * @param int[] $related
 * @param array $item
 * @return array{result:string,id:int,reason:string,seen?:bool,tax_exempt?:int,erased?:bool}
 *         result 'again': nothing is written yet, the step's time went into
 *         the item's pictures; the same item is to be given again
 */
function pg_import_write($import, $related, $item)
{
    $kind = (string) ($item['kind'] ?? '');
    $key = mb_substr(trim((string) ($item['source_key'] ?? '')), 0, 191);

    $problem = pg_import_item_problem($kind, $key);

    if ($problem !== '') {
        return array('result' => 'failed', 'id' => 0, 'reason' => $problem);
    }

    $mark = pg_import_mark_hold(pg_import_mark_path($import['id']));

    if (pg_import_item_erased($related, $item) || array_intersect(pg_import_item_digests($item), pg_import_marks_read(array_map('pg_import_mark_path', $related)))) {
        if ($mark) {
            fclose($mark);
        }

        return array('result' => 'skipped', 'id' => 0, 'reason' => pg_import_erased_reason(), 'erased' => true, 'counted' => 'erased');
    }

    $seen = pg_import_seen($import, $related, $item);

    try {
        if ($seen !== null) {
            $answer = array('result' => 'skipped', 'id' => 0, 'reason' => pg_import_seen_reason($seen), 'seen' => true);
        } elseif (($refusal = pg_import_refusal($kind, $item, $import)) !== null) {
            $answer = $refusal;
        } else {
            $answer = pg_import_writer_answer(call_user_func('pg_import_write_' . $kind, $item, $import));
        }

        $answer = pg_import_skipped_answer($answer, $item, $import);
    } catch (\Throwable $error) {
        $answer = array('result' => ($error instanceof PgImportPicturesGoOn) ? 'again' : 'failed', 'id' => 0, 'reason' => $error->getMessage());
    }

    if ($answer['result'] === 'made') {
        db("INSERT IGNORE INTO import_items SET
            import_id = '" . (int) $import['id'] . "',
            kind = '" . e($kind) . "',
            item_id = '" . (int) $answer['id'] . "',
            source_key = '" . e($key) . "'");

        // Counted, not a line for each: one missing account can leave every
        // article of a file without an owner.
        if (($kind === 'record') && function_exists('pg_import_record_ownerless') && pg_import_record_ownerless($item, $related)) {
            $answer['counted'] = trim(($answer['counted'] ?? '') . ' no_owner');
        }

        // The general job works an import outside a signed-in request, and
        // most writers announce nothing the page cache hears.
        if (pg_import_kind_dirties_pages($kind) && function_exists('pg_page_cache_mark_dirty')) {
            pg_page_cache_mark_dirty();
        }
    }

    if (($kind === 'contact') && !empty($item['data']['tax_exempt'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/import/write_contact.php');
        $answer = pg_import_contact_tax_exempt($answer, $item, $related);
    }

    if ($mark) {
        fclose($mark);
    }

    return $answer;
}

/**
 * Whether a made item of this kind may show on a stored page: records,
 * pages, files, comments, products and redirects do; contacts and authors
 * appear on none. Pure.
 *
 * @param string $kind
 * @return bool
 */
function pg_import_kind_dirties_pages($kind)
{
    return in_array((string) $kind, array('record', 'page', 'file', 'comment', 'product', 'redirect'), true);
}

/**
 * Works an import for at most $budget seconds from where it stopped. Only
 * one request works an import at a time (a named database lock), so the
 * screen's short requests and the general job never write the same item
 * twice.
 *
 * @param int $import_id
 * @param int $budget seconds
 * @return array{status:string,counts:array,position:int,busy:bool}
 */
function pg_import_run($import_id, $budget)
{
    $import_id = (int) $import_id;
    $lock = 'pg_import_' . $import_id;
    $answer = array('status' => '', 'counts' => array(), 'position' => 0, 'busy' => false);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 0)") !== 1) {
        $answer['busy'] = true;

        return $answer;
    }

    $import = pg_import_get($import_id);

    if (($import === null) || ($import['status'] !== 'running')) {
        db("SELECT RELEASE_LOCK('" . e($lock) . "')");
        $answer['status'] = ($import === null) ? '' : $import['status'];
        $answer['counts'] = ($import === null) ? array() : $import['counts'];

        return $answer;
    }

    $kind = $import['kind'];
    $source = pg_import_source_path($import_id, $import['file_name']);

    if (!pg_import_reader_load($kind) || !is_file($source)) {
        pg_import_save($import_id, array('status' => 'failed', 'finished_at' => time(), 'report' => pg_import_stopped_report($import['report'], pg_import_cursor_read($import_id), pg_import_marks_read(pg_import_mark_path($import_id)))));
        db("SELECT RELEASE_LOCK('" . e($lock) . "')");
        $answer['status'] = 'failed';
        $answer['counts'] = $import['counts'];

        return $answer;
    }

    $state = pg_import_cursor_read($import_id);

    if ($state === null) {
        $state = array(
            'cursor'   => (array) call_user_func('pg_import_' . $kind . '_open', $source),
            'position' => 0,
            'counts'   => pg_import_counts_empty(),
            'report'   => array('lines' => array(), 'more' => 0),
        );
    }

    $related = pg_import_related_ids($import);
    $next = 'pg_import_' . $kind . '_next';
    $stop = microtime(true) + max(1, (int) $budget);
    $finished = false;

    // Once the reader is through, only the links are left (below).
    while (!isset($state['links']) && (microtime(true) < $stop)) {

        $cursor = $state['cursor'];
        $before = $cursor;
        $item = $next($cursor);
        $state['cursor'] = (array) $cursor;

        if ($item === null) {
            $cut = pg_import_cut($kind, $state['cursor']);

            if ($cut !== null) {
                $state['report']['cut'] = $cut;
            }

            $state['links'] = 0;
            pg_import_cursor_write($import_id, $state);
            break;
        }

        // A record and a page write nothing before their pictures are here, so
        // one with many of them goes on in the next step. A product makes its
        // categories and options first.
        $steps = in_array($item['kind'] ?? '', array('record', 'page'), true) ? array('stop' => $stop) : array();
        $result = pg_import_write($import + $steps, $related, (array) $item);

        if ($result['result'] === 'again') {
            $state['cursor'] = $before;
            break;
        }

        $state['position']++;
        $of = empty($result['erased']) ? pg_import_item_digests($item) : array();
        $item = empty($result['erased']) ? $item : pg_import_erased_item((array) $item);
        $lines = count($state['report']['lines']);
        $state['counts'] = pg_import_tally($state['counts'], (string) ($item['kind'] ?? ''), $result['result'], !empty($result['seen']));
        $state['report'] = pg_import_report_add($state['report'], $result['result'], (array) $item, $result['reason']);
        $state['report'] = pg_import_report_count($state['report'], (string) ($result['counted'] ?? ''));

        // Whose line it is, for an erasure before the report is written.
        if ($of && (count($state['report']['lines']) > $lines)) {
            $state['of'][$lines] = $of;
        }

        if (isset($result['tax_exempt'])) {
            $state['report'] = pg_import_report_tax_exempt($state['report'], $result['tax_exempt']);
        }

        // What the old site showed at an address of its own gets a 301 from
        // that path (includes/import/write_redirect.php).
        if (($result['result'] === 'made') && pg_import_writer_load('redirect')) {
            foreach (pg_import_redirect_after($import, (array) $item, (int) $result['id']) as $redirect) {
                $state['counts'] = pg_import_tally($state['counts'], 'redirect', $redirect['result']);
                $state['report'] = pg_import_report_add($state['report'], $redirect['result'], array('kind' => 'redirect') + (array) $item, $redirect['reason']);
                $state['report'] = pg_import_report_count($state['report'], (($redirect['result'] === 'made') && ($item['kind'] === 'file')) ? 'file_redirects' : '');
            }
        }

        pg_import_cursor_write($import_id, $state);
    }

    // The links of the texts made are turned to the files brought in, now that
    // every file of the export is here.
    if (isset($state['links'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/import/file_links.php');
        $links = pg_import_links_turn($import, $related, (int) $state['links'], $stop);
        $state['links'] = $links['after'];
        $state['report']['counted']['links_turned'] = (int) ($state['report']['counted']['links_turned'] ?? 0) + $links['turned'];
        $finished = $links['done'];
        pg_import_cursor_write($import_id, $state);
    }

    // The contact groups this slice put contacts into are announced once a
    // group: a run is worked in slices across requests, so the end of a
    // slice is the end of the batch its joins were written in.
    if (function_exists('pg_import_contact_joins_announce')) {
        pg_import_contact_joins_announce();
    }

    $columns = array(
        'counts' => $state['counts'],
        'cursor' => (string) $state['position'],
    );

    if ($finished) {
        $columns['status'] = 'done';
        $columns['finished_at'] = time();
        $columns['report'] = $state['report'];
    }

    $mark = $finished ? pg_import_mark_hold(pg_import_mark_path($import_id)) : false;

    if ($finished) {
        $columns['report']['lines'] = pg_import_lines_erased($state['report']['lines'], $state['of'] ?? array(), pg_import_marks_read(pg_import_mark_path($import_id)));
    }

    pg_import_save($import_id, $columns);

    if ($mark) {
        fclose($mark);
    }

    if ($finished) {
        @unlink(pg_import_cursor_path($import_id));
    }

    db("SELECT RELEASE_LOCK('" . e($lock) . "')");

    return array(
        'status'   => $finished ? 'done' : 'running',
        'counts'   => $state['counts'],
        'position' => (int) $state['position'],
        'busy'     => false,
    );
}

/**
 * The dry run: the reader walks the file for at most $budget seconds and
 * every item is counted by kind and checked against what these imports
 * wrote already, what the site holds and what the run will have made of the
 * file by then (includes/fn/import_check.php). The first $sample lines are
 * kept for the screen, and what cannot be placed by reason with its names.
 * Nothing is written but the imports row.
 *
 * @param int $import_id
 * @param int $budget
 * @param int $sample
 * @return array{counts:array,lines:array,unplaced:array,complete:bool}
 */
function pg_import_dry_run($import_id, $budget, $sample = 50)
{
    $import = pg_import_get($import_id);
    $dry = array('counts' => array(), 'lines' => array(), 'unplaced' => array('groups' => array(), 'lines' => array(), 'more' => 0), 'complete' => false, 'tax_exempt' => 0, 'page_comments' => 0, 'redirects' => false);

    if (($import === null) || !pg_import_reader_load($import['kind'])) {
        return $dry;
    }

    $kind = $import['kind'];
    $cursor = (array) call_user_func('pg_import_' . $kind . '_open', pg_import_source_path($import_id, $import['file_name']));
    $related = pg_import_related_ids($import);
    $next = 'pg_import_' . $kind . '_next';
    $stop = microtime(true) + max(1, (int) $budget);
    $marks = pg_import_marks_read(array_map('pg_import_mark_path', $related));
    $of = array();
    $unplaced_of = array();
    $import['check'] = pg_import_check_new();
    $ahead = array();
    pg_import_writer_load('redirect');

    // What was read ahead is checked also when the time is up.
    while ($ahead || (microtime(true) < $stop)) {

        $ahead = $ahead ?: pg_import_check_read($next, $cursor, $import['check']);
        $item = array_shift($ahead);

        if ($item === null) {
            $dry['complete'] = true;
            break;
        }

        $item_kind = (string) ($item['kind'] ?? '');
        $key = (string) ($item['source_key'] ?? '');
        $digests = pg_import_item_digests($item);
        $refusal = pg_import_item_problem($item_kind, $key);
        $erased = ($refusal === '') && (pg_import_item_erased($related, (array) $item) || array_intersect($digests, $marks));
        $item = $erased ? pg_import_erased_item((array) $item) : $item;
        $before = ($erased || ($refusal !== '')) ? null : pg_import_seen($import, $related, (array) $item);
        // The run finds the first of the two on the site.
        $twice = !$erased && ($refusal === '') && ($before === null) && pg_import_check_made($import, $item_kind, $key);
        $seen = ($before !== null) || $twice;

        if ($erased) {
            $refusal = pg_import_erased_reason();
        } elseif (!$seen && ($refusal === '')) {
            $refusal = pg_import_precheck($item_kind, $item, $import);
        }

        if (!$seen && ($refusal === '')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/import/write_redirect.php');
            pg_import_check_keep($import['check'], $item);
            $dry['redirects'] = $dry['redirects'] || (pg_import_redirect_old_addresses($kind, $item) !== array());
        }

        // The dry run's tally: made is new, skipped imported already, and
        // failed what the writer will refuse (shown as "Cannot be placed").
        $dry['counts'] = pg_import_tally($dry['counts'], $item_kind, $seen ? 'skipped' : (($refusal !== '') ? 'failed' : 'made'));
        $dry['tax_exempt'] += (($item_kind === 'contact') && !empty($item['data']['tax_exempt'])) ? 1 : 0;

        // A comment on a page of this file goes with the page, should the
        // pages be left out.
        $with_page = ($item_kind === 'comment') && !$seen && ($refusal === '') && (($item['data']['post_kind'] ?? '') === 'page')
            && pg_import_check_made($import, 'page', (string) ($item['data']['post'] ?? ''));
        $dry['page_comments'] += $with_page ? 1 : 0;

        if (!$seen && ($refusal !== '')) {
            $plan = $erased ? array('title' => $item['title'], 'detail' => '') : (array) call_user_func('pg_import_' . $kind . '_plan', $item);
            $line = pg_import_unplaced_add($dry['unplaced'], $item, $plan, $refusal);

            if ($line !== null) {
                $unplaced_of[$line] = $digests;
            }
        }

        if (count($dry['lines']) < $sample) {
            $line = (array) call_user_func('pg_import_' . $kind . '_plan', $item);
            $line['kind'] = $item_kind;
            $line['with_page'] = $with_page;
            // One in the Recycle Bin says so in its own words.
            $binned = $seen && !empty($before['binned']);
            $line['seen'] = $seen && !$binned && !$twice;
            $line['gone'] = $seen && !empty($before['gone']);
            $line['refusal'] = $binned ? pg_import_seen_reason($before) : ($twice ? lang('The file has this item twice; the first one is imported.') : $refusal);
            $of[count($dry['lines'])] = $digests;
            $dry['lines'][] = $line;
        }
    }

    $cut = pg_import_cut($kind, $cursor);

    if ($cut !== null) {
        $dry['cut'] = $cut;
    }

    $dry['unplaced']['groups'] = array_values($dry['unplaced']['groups']);
    $dry['no_design'] = pg_import_no_design($dry['unplaced']);

    // An erasure while the file was read has marked the import.
    $mark = pg_import_mark_hold(pg_import_mark_path($import_id));
    $marks = pg_import_marks_read(pg_import_mark_path($import_id));
    $dry['lines'] = pg_import_lines_erased($dry['lines'], $of, $marks);
    $dry['unplaced']['lines'] = pg_import_lines_erased($dry['unplaced']['lines'], $unplaced_of, $marks);
    pg_import_save($import_id, array('status' => 'dry_run', 'report' => array('dry' => $dry)));

    if ($mark) {
        fclose($mark);
    }

    return $dry;
}

/**
 * Starts a mapped import: the job and the screen's requests then work it.
 *
 * @param int   $import_id
 * @param array $mapping
 */
function pg_import_start($import_id, $mapping)
{
    @unlink(pg_import_cursor_path($import_id));

    pg_import_save($import_id, array(
        'status'     => 'running',
        'mapping'    => $mapping,
        'counts'     => array(),
        'cursor'     => '0',
        'report'     => array(),
        'started_at' => time(),
    ));
}

/**
 * Removes what an import made, through each kind's own delete path, for at
 * most $budget seconds; the screen calls it again until nothing is left.
 * A kind without a delete path keeps its rows, which are named in the
 * answer.
 *
 * closed: the import is missing or no longer undoable (undone already,
 * past the 30 days), so there is nothing to ask again. busy: another
 * request holds the import (a run step or a second undo); ask later.
 *
 * @param int $import_id
 * @param int $budget
 * @return array{removed:int,left:int,kept:int,done:bool,closed:bool,busy:bool}
 */
function pg_import_undo($import_id, $budget = 10)
{
    $import_id = (int) $import_id;
    $answer = array('removed' => 0, 'left' => 0, 'kept' => 0, 'done' => false, 'closed' => false, 'busy' => false);
    $import = pg_import_get($import_id);

    if (($import === null) || !pg_import_undo_open($import['status'], $import['finished_at'], time())) {
        $answer['done'] = true;
        $answer['closed'] = true;

        return $answer;
    }

    $lock = 'pg_import_' . $import_id;

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 0)") !== 1) {
        $answer['busy'] = true;

        return $answer;
    }

    $report = $import['report'];

    // A run still working stops here: the job does not take it up again. Its
    // skipped and failed lines go into the report the screen shows.
    if ($import['status'] === 'running') {
        $report = pg_import_stopped_report($report, pg_import_cursor_read($import_id), pg_import_marks_read(pg_import_mark_path($import_id)));
        pg_import_save($import_id, array('status' => 'failed', 'finished_at' => time(), 'report' => $report));
    }

    $stop = microtime(true) + max(1, (int) $budget);
    $kept_kinds = array();
    $kept_rows = 0;
    $binned_rows = 0;
    $ahead = 5;
    pg_contact_left_behind_batch(true);

    while (microtime(true) < $stop) {

        $not_kinds = $kept_kinds ? " AND kind NOT IN ('" . implode("','", array_map('e', $kept_kinds)) . "')" : '';

        // Files last: until they are gone, the import's own articles, pages
        // and products show them.
        $rows = db_items("SELECT id, kind, item_id FROM import_items WHERE import_id = '" . $import_id . "'" . $not_kinds . " ORDER BY (kind = 'file'), id DESC LIMIT 100");

        if (!$rows) {
            break;
        }

        if (((string) $rows[0]['kind'] === 'file') && pg_import_writer_load('file')) {
            $asked = microtime(true);
            $answer['removed'] += pg_import_undo_files($import_id, array_slice(array_unique(array_map('intval', array_column($rows, 'item_id'))), 0, $ahead), $report);
            $ahead = pg_import_undo_files_ahead($ahead, microtime(true) - $asked);
            continue;
        }

        // Where the translation store uses the records' texts, read once for all.
        require_once(PG_FUNCTIONS_DIR . '/includes/translate/record_texts.php');
        pg_tr_records_ahead(array_column(array_filter($rows, function ($row) {
            return $row['kind'] === 'record';
        }), 'item_id'));

        foreach ($rows as $row) {

            $kind = (string) $row['kind'];

            if ($kind === 'file') {
                break;
            }

            $unwrite = 'pg_import_unwrite_' . $kind;

            if (!pg_import_writer_load($kind) || !function_exists($unwrite)) {
                $kept_kinds[] = $kind;
                continue;
            }

            $unwritten = call_user_func($unwrite, (int) $row['item_id']);
            db("DELETE FROM import_items WHERE id = '" . (int) $row['id'] . "'");

            // A row someone took over after the import (an author enabled by
            // hand) is no longer the import's: it stays and the report names it.
            if (is_array($unwritten) && isset($unwritten['kept'])) {
                $report = pg_import_report_add($report, 'kept', array('kind' => $kind, 'title' => (string) $unwritten['kept']), (string) ($unwritten['why'] ?? lang('Taken over after the import, so it stays.')));
                $kept_rows++;
                continue;
            }

            if (is_array($unwritten) && !empty($unwritten['binned'])) {
                $report['binned'] = (int) ($report['binned'] ?? 0) + 1;
                $binned_rows++;
            }

            $answer['removed']++;

            if (microtime(true) >= $stop) {
                break;
            }
        }
    }

    pg_contact_left_behind_batch(false);
    $answer['left'] = (int) db_value("SELECT COUNT(*) FROM import_items WHERE import_id = '" . $import_id . "'");

    if ($kept_kinds) {
        $answer['kept'] = (int) db_value("SELECT COUNT(*) FROM import_items WHERE import_id = '" . $import_id . "'
            AND kind IN ('" . implode("','", array_map('e', array_unique($kept_kinds))) . "')");
    }

    // Rows of a kind without a delete path stay listed, and the run keeps
    // its status, so Undo can finish once that kind's writer has one.
    $answer['done'] = ($answer['left'] === $answer['kept']);

    if ($kept_rows + $binned_rows > 0) {
        pg_import_save($import_id, array('report' => $report));
    }

    if ($answer['left'] === 0) {
        pg_import_save($import_id, array('status' => 'undone'));
        @unlink(pg_import_cursor_path($import_id));
        @unlink(pg_import_source_path($import_id, $import['file_name']));
        @unlink(pg_import_mark_path($import_id));
    }

    db("SELECT RELEASE_LOCK('" . e($lock) . "')");

    return $answer;
}

/**
 * How many files the next question of an undo is for: more while the site's
 * texts are searched quickly, fewer where they are so many that a question
 * comes near a web server's own time limit. Pure.
 *
 * @param int   $ahead
 * @param float $seconds what the last question and its deletes took
 * @return int 1 to 100
 */
function pg_import_undo_files_ahead($ahead, $seconds)
{
    if ($seconds > 4) {
        return max(1, (int) floor($ahead / 2));
    }

    return ($seconds < 1) ? min(100, $ahead * 2) : $ahead;
}

/**
 * The kinds whose import_items rows go 30 days after the import: their
 * writers find what is on the site by itself (a contact's or an author's
 * address, a product's SKU, a link's name), and a contact's key holds an
 * address. A record, page, file or comment is known by its key alone, so its
 * row stays: without it a later upload of the same export made all of them
 * a second time. An author's row stays while its account stands
 * (pg_import_sweep_sql()). Pure.
 *
 * @return string[]
 */
function pg_import_swept_kinds()
{
    return array('contact', 'product', 'redirect', 'user');
}

/**
 * The statement that takes an old import's swept rows, so many a tick. An
 * author's row stays while the account it names is on the site and was not
 * erased (an erasure leaves a hash for its key): the articles of a later
 * upload find their owner by it. Pure.
 *
 * @param int $import_id
 * @return string
 */
function pg_import_sweep_sql($import_id)
{
    return "DELETE FROM import_items WHERE import_id = '" . (int) $import_id . "' AND kind IN ('" . implode("','", pg_import_swept_kinds()) . "')
        AND (kind <> 'user' OR source_key LIKE 'erased:%' OR NOT EXISTS (SELECT 1 FROM user WHERE user.user_id = import_items.item_id))
        LIMIT 5000";
}

/**
 * The general job's part: a running import is worked for the tick's budget,
 * waiting product pictures (includes/fn/product_picture_fetch.php) are
 * fetched, and the source file and swept rows (pg_import_swept_kinds()) of imports
 * finished more than 30 days ago go. A site with no import reads one small
 * table.
 *
 * @param int $budget
 * @return array{worked:int,swept:int}
 */
function pg_import_job_tick($budget)
{
    $answer = array('worked' => 0, 'swept' => 0);

    if (!pg_import_ready()) {
        return $answer;
    }

    $started = microtime(true);

    $running = (int) db_value("SELECT id FROM imports WHERE status = 'running' ORDER BY id LIMIT 1");

    if ($running > 0) {
        pg_import_run($running, $budget);
        $answer['worked'] = $running;
    }

    // Product pictures given as an address on another site, in the time the
    // import left, five seconds at least while one runs for hours.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_picture_fetch.php');
    pg_product_pictures_fetch_run(($budget > 0) ? max(min(5, $budget), $budget - (int) (microtime(true) - $started)) : 0);

    $cutoff = time() - (PG_IMPORT_UNDO_DAYS * 86400);

    foreach ((array) db_items("SELECT id, file_name FROM imports
        WHERE status IN ('done', 'failed') AND finished_at > 0 AND finished_at < '" . (int) $cutoff . "'") as $old) {

        db(pg_import_sweep_sql($old['id']));
        $answer['swept'] += (int) mysqli_affected_rows(db::$con);
        @unlink(pg_import_source_path($old['id'], $old['file_name']));
        @unlink(pg_import_mark_path($old['id']));
    }

    // An upload checked but never started made nothing; after a week its
    // row and its file (up to the upload limit in data/temp) go.
    foreach ((array) db_items("SELECT id FROM imports
        WHERE status IN ('uploaded', 'dry_run') AND created_at < '" . (int) (time() - (PG_IMPORT_UNSTARTED_DAYS * 86400)) . "'
        LIMIT 50") as $old) {
        pg_import_discard($old['id']);
    }

    return $answer;
}

/**
 * Removes an import that was never started (uploaded or checked) with its
 * file: it made nothing, so only the row and data/temp hold it. False when
 * the import is missing or was started.
 *
 * @param int $import_id
 * @return bool
 */
function pg_import_discard($import_id)
{
    $import = pg_import_get($import_id);

    if (($import === null) || !in_array($import['status'], array('uploaded', 'dry_run'), true)) {
        return false;
    }

    db("DELETE FROM imports WHERE id = '" . (int) $import['id'] . "' AND status IN ('uploaded', 'dry_run')");
    @unlink(pg_import_source_path($import['id'], $import['file_name']));
    @unlink(pg_import_cursor_path($import['id']));
    @unlink(pg_import_mark_path($import['id']));

    return true;
}
