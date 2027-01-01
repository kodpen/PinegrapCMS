<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a bundle does with what its products carry of their own:
 *
 * - a product that gives its buyer something when it is sold (membership
 *   days, a ticket, a page by e-mail ...): the completion of an order reads
 *   the sold line's own product, a bundle, so the gift of a product in it is
 *   never given. Such a product is refused as a part, and a bundle that
 *   already holds one says so where staff see it (pg_product_gift_kinds());
 * - a price of its own in a market or for an account, which the sum of the
 *   products does not read (pg_bundle_price_gaps());
 * - the contents an order's line was sold with, for the buyer
 *   (pg_bundle_order_contents());
 * - a save that would turn a product in a bundle into something a bundle
 *   cannot sell, a gift card or a recurring payment (pg_bundle_part_refusal()).
 *
 * The pre-order date a bundle takes from its products is in preorder.php.
 *
 * Loaded by bundles.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

// The most names a notice lists; the others are counted.
define('PG_BUNDLE_NAMES_MAX', 5);

// The most bundles a refused save names.
define('PG_BUNDLE_PART_NAMES_MAX', 3);

/**
 * Everything a product can give its buyer when it is sold, as
 * pg_order_complete_lines() gives it: the one list the Bundle card, the API,
 * the copies and the notices ask. A kind added to the completion is added
 * here and is refused as a part at once.
 *
 * columns: what the rule reads of the products row. gives: whether a row
 * gives it. label: what it is called in a notice; refusal: why such a product
 * cannot be a part, both English for lang(). Pure.
 *
 * @return array kind => array(columns, gives, label, refusal)
 */
function pg_product_gift_kinds()
{
    $on = function ($column) {
        return function ($product) use ($column) {
            return (int) ($product[$column] ?? 0) > 0;
        };
    };

    return array(
        'access' => array(
            'columns' => array('grant_private_access'),
            'gives'   => $on('grant_private_access'),
            'label'   => 'private access',
            'refusal' => 'A product that grants private access cannot be part of a bundle.'),
        'membership' => array(
            'columns' => array('membership_renewal'),
            'gives'   => $on('membership_renewal'),
            'label'   => 'membership days',
            'refusal' => 'A product that adds days to a membership cannot be part of a bundle.'),
        'tickets' => array(
            'columns' => array('gives_tickets'),
            'gives'   => $on('gives_tickets'),
            'label'   => 'event tickets',
            'refusal' => 'A product that gives tickets cannot be part of a bundle.'),
        'email_page' => array(
            'columns' => array('email_page'),
            'gives'   => $on('email_page'),
            'label'   => 'the page sent by e-mail',
            'refusal' => 'A product that sends its buyer a page by e-mail cannot be part of a bundle.'),
        'form' => array(
            'columns' => array('submit_form', 'submit_form_custom_form_page_id', 'submit_form_create', 'submit_form_update'),
            'gives'   => function ($product) {
                return !empty($product['submit_form']) && !empty($product['submit_form_custom_form_page_id'])
                    && (!empty($product['submit_form_create']) || !empty($product['submit_form_update']));
            },
            'label'   => 'the submitted form',
            'refusal' => 'A product that creates or updates a submitted form cannot be part of a bundle.'),
        'comment' => array(
            'columns' => array('add_comment', 'add_comment_page_id'),
            'gives'   => function ($product) {
                return !empty($product['add_comment']) && !empty($product['add_comment_page_id']);
            },
            'label'   => 'the comment on a page',
            'refusal' => 'A product that adds a comment to a page cannot be part of a bundle.'),
    );
}

/**
 * What a product gives its buyer when it is sold. Pure.
 *
 * @param array $product products row with the columns of
 *                       pg_product_gift_select_sql(); a missing one is off
 * @return string[] kinds, keys of pg_product_gift_kinds()
 */
function pg_product_gifts($product)
{
    $gifts = array();

    foreach (pg_product_gift_kinds() as $kind => $rule) {
        if (call_user_func($rule['gives'], (array) $product)) {
            $gifts[] = $kind;
        }
    }

    return $gifts;
}

/**
 * The columns pg_product_gifts() reads, for a SELECT on the products table
 * (or its alias), with a comma in front; one the upgrade has not added yet is
 * left out.
 *
 * @param string $table
 * @return string
 */
function pg_product_gift_select_sql($table)
{
    $sql = '';

    foreach (pg_product_gift_kinds() as $rule) {
        foreach ($rule['columns'] as $column) {
            // The only one that is not in every installation's table.
            if (($column !== 'gives_tickets') || pg_schema_has('products', $column)) {
                $sql .= ', ' . $table . '.' . $column;
            }
        }
    }

    return $sql;
}

/**
 * The names of what a product gives, in the reader's language, joined by
 * commas. Plain text.
 *
 * @param string[] $gifts pg_product_gifts()
 * @return string
 */
function pg_product_gift_names($gifts)
{
    $kinds = pg_product_gift_kinds();
    $names = array();

    foreach ((array) $gifts as $kind) {
        $names[] = lang($kinds[$kind]['label']);
    }

    return implode(', ', $names);
}

/**
 * Names joined by commas, cut after $most with the count of the others. Pure
 * but for the language.
 *
 * @param string[] $names ready to print
 * @param int|null $total how many there are, when $names is already cut
 * @param int      $most  how many are printed
 * @return string
 */
function pg_bundle_names_cut($names, $total = null, $most = PG_BUNDLE_NAMES_MAX)
{
    $names = array_values((array) $names);
    $total = max(count($names), (int) $total);
    $shown = array_slice($names, 0, $most);
    $more = $total - count($shown);

    return implode(', ', $shown) . (($more > 0) ? ' ' . lang(array('string' => 'and {var:1} more', 'vars' => array($more))) : '');
}

/**
 * What a bundle that already holds such a product says of it: the bundle goes
 * on selling, and staff hand the gift over. HTML, '' for a product that gives
 * nothing.
 *
 * @param array $product products row with name, short_description and the
 *                       gift columns
 * @return string
 */
function pg_bundle_part_gift_note($product)
{
    $gifts = pg_product_gifts($product);

    if (!$gifts) {
        return '';
    }

    return lang(array(
        'string' => '{var:1}: a buyer of this bundle does not get what the product gives when it is sold alone ({var:2}). Give it to them yourself.',
        'vars'   => array(h(pg_bundle_item_label($product)), h(pg_product_gift_names($gifts)))));
}

/**
 * When the file a bundle gives opens, for the Bundle card: an order line has
 * one day, so the file follows the last of the products. '' for a bundle that
 * opens no private folder and for one with no part on pre-order. HTML.
 *
 * @param array $bundle     a product row with the private access columns
 * @param bool  $part_waits whether a product in it is on pre-order now
 * @return string
 */
function pg_bundle_file_note($bundle, $part_waits)
{
    if (!$part_waits || empty($bundle['grant_private_access']) || ((int) ($bundle['private_folder'] ?? 0) <= 0)) {
        return '';
    }

    return h(lang('The file this bundle gives opens when the last product in it is out. To let it open on a day of its own, sell it as a product beside the others with an offer, not in a bundle.'));
}

/**
 * What a product's own screen says while bundles hold it and it gives
 * something: the bundles by name with a link to each, and what their buyers
 * do not get. HTML, '' when there is nothing to say.
 *
 * @param string[] $gifts   pg_product_gifts()
 * @param array    $bundles rows with id, name and short_description
 * @param string   $url     the address of a product's screen, up to its id
 * @return string
 */
function pg_bundle_gift_holders_note($gifts, $bundles, $url)
{
    if (!$gifts || !$bundles) {
        return '';
    }

    $names = array();

    foreach (array_slice(array_values($bundles), 0, PG_BUNDLE_NAMES_MAX) as $bundle) {
        $names[] = '<a href="' . h($url . (int) $bundle['id']) . '">' . h(pg_bundle_item_label($bundle)) . '</a>';
    }

    return lang(array(
        'string' => 'This product is part of a bundle: {var:1}. Whoever buys the bundle does not get what the product gives when it is sold alone ({var:2}). Give it to them yourself.',
        'vars'   => array(pg_bundle_names_cut($names, count($bundles)), h(pg_product_gift_names($gifts)))));
}

/**
 * The gifts of a stored product.
 *
 * @param int $product_id
 * @return string[] pg_product_gifts()
 */
function pg_product_gifts_of($product_id)
{
    $row = db_item("SELECT id" . pg_product_gift_select_sql('products') . " FROM products WHERE id = '" . (int) $product_id . "' LIMIT 1");

    return is_array($row) ? pg_product_gifts($row) : array();
}

/**
 * pg_bundle_gift_holders_note() of a stored product.
 *
 * @param int           $product_id
 * @param string[]|null $gifts_before the gifts it had before a save: the note
 *                                    is made only when the save added one
 * @return string
 */
function pg_bundle_part_note($product_id, $gifts_before = null)
{
    $bundle_ids = pg_bundle_ids_containing($product_id);

    if (!$bundle_ids) {
        return '';
    }

    $gifts = pg_product_gifts_of($product_id);

    if (($gifts_before !== null) && !array_diff($gifts, $gifts_before)) {
        return '';
    }

    $bundles = $gifts ? db_items(
        "SELECT products.id, products.name, products.short_description
        FROM products
        WHERE (products.id IN (" . implode(',', $bundle_ids) . "))" . pg_catalog_bin_live_sql('products') . "
        ORDER BY products.short_description, products.name, products.id") : array();

    return pg_bundle_gift_holders_note($gifts, (array) $bundles, OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_product.php?id=');
}

/**
 * What the lines of an order do not give by themselves, for the order's
 * screen: the products a bundle line was sold with that give something when
 * they are sold alone.
 *
 * @param int $order_id
 * @return array order item id => HTML, only lines with something to say
 */
function pg_bundle_order_gift_lines($order_id)
{
    if (!pg_schema_has('order_item_components')) {
        return array();
    }

    $parts = array();

    foreach ((array) db_items(
        "SELECT order_item_components.order_item_id, products.name, " . pg_order_part_title_sql() . " AS short_description" . pg_product_gift_select_sql('products') . "
        FROM order_item_components
        INNER JOIN products ON products.id = order_item_components.product_id
        WHERE order_item_components.order_id = '" . (int) $order_id . "'
        ORDER BY order_item_components.id") as $row) {
        $gifts = pg_product_gifts($row);

        if ($gifts) {
            $parts[(int) $row['order_item_id']][] = h(pg_order_part_name($row['short_description'], $row['name'], 'both')) . ' (' . h(pg_product_gift_names($gifts)) . ')';
        }
    }

    $lines = array();

    foreach ($parts as $order_item_id => $names) {
        $lines[$order_item_id] = lang(array('string' => 'Not given by itself, give it to the buyer: {var:1}', 'vars' => array(implode(', ', $names))));
    }

    return $lines;
}

/**
 * The markets and the accounts in which a product of a bundle has a price of
 * its own and the bundle has none. There a bundle priced as the sum of its
 * products still costs the sum of their unit prices. An account that buys at
 * another account's prices is left out: its own rows are not read.
 *
 * @param int $bundle_id
 * @return array markets, accounts: names in order
 */
function pg_bundle_price_gaps($bundle_id)
{
    $bundle_id = (int) $bundle_id;
    $gaps = array('markets' => array(), 'accounts' => array());

    if (($bundle_id <= 0) || !pg_bundles_ready()) {
        return $gaps;
    }

    if (pg_market_prices_ready()) {
        $gaps['markets'] = (array) db_values(
            "SELECT DISTINCT markets.name
            FROM product_bundle_items
            INNER JOIN market_prices ON market_prices.product_id = product_bundle_items.product_id
            INNER JOIN markets ON markets.id = market_prices.market_id
            WHERE (product_bundle_items.bundle_id = '" . $bundle_id . "')
                AND NOT EXISTS (SELECT 1 FROM market_prices AS own
                    WHERE own.product_id = '" . $bundle_id . "' AND own.market_id = market_prices.market_id)
            ORDER BY markets.name");
    }

    if (defined('ERP_ENABLED') && ERP_ENABLED && pg_schema_has('erp_account_prices', 'discount_rate')) {
        // A price below half a hundredth stands in price_fine alone.
        $fine = pg_schema_has('erp_account_prices', 'price_fine');

        $gaps['accounts'] = (array) db_values(
            "SELECT erp_accounts.title
            FROM product_bundle_items
            INNER JOIN erp_account_prices ON erp_account_prices.product_id = product_bundle_items.product_id
            INNER JOIN erp_accounts ON erp_accounts.id = erp_account_prices.account_id
            WHERE (product_bundle_items.bundle_id = '" . $bundle_id . "')
                AND ((erp_account_prices.price > 0)" . ($fine ? " OR (erp_account_prices.price_fine > 0)" : '') . " OR (erp_account_prices.discount_rate > 0))"
                . (pg_schema_has('erp_accounts', 'price_account_id') ? "
                AND (erp_accounts.price_account_id IN (0, erp_accounts.id))" : '') . "
                AND NOT EXISTS (SELECT 1 FROM erp_account_prices AS own
                    WHERE own.product_id = '" . $bundle_id . "' AND own.account_id = erp_account_prices.account_id
                        AND ((own.price > 0)" . ($fine ? " OR (own.price_fine > 0)" : '') . " OR (own.discount_rate > 0)))
            GROUP BY erp_accounts.id, erp_accounts.title
            ORDER BY erp_accounts.title, erp_accounts.id");
    }

    return $gaps;
}

/**
 * pg_bundle_price_gaps() in words: where the bundle has no price of its own
 * and what it costs there. HTML paragraphs, '' for no gap. Pure but for the
 * language.
 *
 * @param array $gaps     pg_bundle_price_gaps()
 * @param bool  $accounts whether the reader may see the names of accounts;
 *                        without it they are counted
 * @return string
 */
function pg_bundle_price_gaps_html($gaps, $accounts)
{
    $said = array();

    if (!empty($gaps['markets'])) {
        $said[] = lang(array(
            'string' => 'A product in this bundle has a fixed price in these markets and the bundle has none: {var:1}. There the bundle costs the sum of the products\' unit prices less the discount, converted. Type a price for the bundle if it should cost something else.',
            'vars'   => array(pg_bundle_names_cut(array_map('h', $gaps['markets'])))));
    }

    if (!empty($gaps['accounts'])) {
        $said[] = $accounts
            ? lang(array(
                'string' => 'A product in this bundle has a price of its own for these accounts and the bundle has none: {var:1}. For them the bundle is priced from the sum of the products\' unit prices less the discount. Add the bundle to their prices if it should cost something else.',
                'vars'   => array(pg_bundle_names_cut(array_map('h', $gaps['accounts'])))))
            : lang(array(
                'string' => 'A product in this bundle has a price of its own for some accounts and the bundle has none (accounts: {var:1}). For them the bundle is priced from the sum of the products\' unit prices less the discount.',
                'vars'   => array(count($gaps['accounts']))));
    }

    return implode('', array_map(function ($sentence) {
        return '<p class="mb-1">' . $sentence . '</p>';
    }, $said));
}

/**
 * pg_bundle_price_gaps_html() of a stored bundle, for the signed-in reader.
 *
 * @param int $bundle_id
 * @return string
 */
function pg_bundle_price_gaps_note($bundle_id)
{
    $user = isset($GLOBALS['user']) ? $GLOBALS['user'] : null;

    // The accounts' names are for whoever may read the ERP.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

    return pg_bundle_price_gaps_html(pg_bundle_price_gaps($bundle_id), pg_picker_erp_rights($user, defined('ERP_ENABLED') && ERP_ENABLED));
}

/**
 * The words that say what a bundle line holds: "2 × Mug, 1 × Tea", the pieces
 * counted for the whole line. A part is named as the store names its product,
 * in the page's language. Plain text, '' for no part. Pure but for the
 * language.
 *
 * @param array $parts    rows with quantity (in one bundle), and name and
 *                        short_description, both null for a deleted product
 * @param int   $quantity the line's quantity
 * @return string
 */
function pg_bundle_contents_words($parts, $quantity)
{
    $words = array();

    foreach ((array) $parts as $part) {
        $words[] = pg_format_number(max(0, (int) $part['quantity']) * max(0, (int) $quantity), 0) . ' × '
            . pg_tr_data_text(pg_order_part_name($part['short_description'] ?? '', $part['name'] ?? ''));
    }

    return implode(', ', $words);
}

/**
 * What the buyer of an order reads under each bundle line: the contents the
 * sale kept (order_item_components), so a later change of the bundle changes
 * no order, each part by the name it was sold under, as the line itself.
 *
 * The receipt e-mail is drawn before the lines are carried out
 * (pg_order_receipt_audience()): a bundle line in it reads the contents the
 * sale is about to keep. A line without kept contents says nothing anywhere
 * else: it was sold before they were kept.
 *
 * @param int $order_id
 * @return array order item id => array(name: the line's product as the store
 *               names it, words: pg_bundle_contents_words()), plain text
 */
function pg_bundle_order_contents($order_id)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_bundles_ready() || !pg_schema_has('order_item_components')) {
        return array();
    }

    $drawn_first = (pg_order_receipt_audience() !== 'screen');
    $parts = array();

    foreach ((array) db_items(
        "SELECT order_item_components.order_item_id, order_item_components.quantity, products.name, " . pg_order_part_title_sql() . " AS short_description
        FROM order_item_components
        LEFT JOIN products ON products.id = order_item_components.product_id
        WHERE order_item_components.order_id = '" . $order_id . "'
        ORDER BY order_item_components.id") as $part) {
        $parts[(int) $part['order_item_id']][] = $part;
    }

    if (!$parts && !$drawn_first) {
        return array();
    }

    $contents = array();

    foreach ((array) db_items(
        "SELECT order_items.id, order_items.product_id, order_items.product_name, order_items.quantity, " . pg_order_line_title_sql() . " AS short_description, products.bundle
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . $order_id . "')" . pg_order_item_active_sql() . "
        ORDER BY order_items.id") as $line) {
        $id = (int) $line['id'];

        if (!isset($parts[$id]) && $drawn_first && !empty($line['bundle'])) {
            $parts[$id] = pg_bundle_items($line['product_id']);
        }

        $words = pg_bundle_contents_words($parts[$id] ?? array(), $line['quantity']);

        if ($words !== '') {
            $contents[$id] = array(
                'name'  => pg_tr_data_text(pg_product_title_text(pg_product_store_name($line['short_description'], $line['product_name']))),
                'words' => $words);
        }
    }

    return $contents;
}

/**
 * One line's "Contents: ..." for the buyer. Plain text, '' for a line that is
 * not a bundle.
 *
 * @param array $contents      pg_bundle_order_contents()
 * @param int   $order_item_id
 * @return string
 */
function pg_bundle_contents_line($contents, $order_item_id)
{
    $words = $contents[(int) $order_item_id]['words'] ?? '';

    return ($words !== '') ? lang('Contents') . ': ' . $words : '';
}

/**
 * Every bundle of an order with its contents, for a layout that has no place
 * under the line. HTML, one row a bundle.
 *
 * @param array $contents pg_bundle_order_contents()
 * @return string[]
 */
function pg_bundle_contents_named($contents)
{
    $rows = array();

    foreach ((array) $contents as $order_item_id => $line) {
        $rows[] = '<strong>' . h($line['name']) . '</strong> - ' . h(pg_bundle_contents_line($contents, $order_item_id));
    }

    return $rows;
}

/**
 * Tells the channels of the bundles that hold a product that they ship on
 * another day, after a save that moved the product's own: their stock and
 * price did not change, so nothing else queues them.
 *
 * @param int    $product_id
 * @param string $before     pg_preorder_active_date() of the product before the save
 * @return int the bundles told
 */
function pg_bundle_preorder_moved($product_id, $before)
{
    if (!pg_product_preorder_ready()
        || (pg_preorder_active_date(pg_preorder_product_row($product_id), pg_preorder_today()) === (string) $before)) {
        return 0;
    }

    $bundle_ids = pg_bundle_ids_containing($product_id);

    foreach ($bundle_ids as $bundle_id) {
        pg_marketplace_product_changed($bundle_id);
    }

    return count($bundle_ids);
}

/**
 * Why a product that a bundle holds may not take these values, '' when it
 * may. The rule is pg_bundle_component_problem()'s, asked only about what
 * the save turns on: a product switched before this was checked can still
 * have its other values saved, and be switched back. Pure.
 *
 * @param array $stored products row, the columns of $change
 * @param array $change column => new value
 * @return string the reason, in English for lang()
 */
function pg_bundle_part_switch_problem($stored, $change)
{
    return pg_bundle_component_problem(array_diff_assoc((array) $change, (array) $stored), true);
}

/**
 * The refusal of such a save: the reason, the bundles that hold the product
 * and what to do. Pure but for the language.
 *
 * @param string $problem pg_bundle_part_switch_problem()
 * @param array  $bundles rows with name and short_description, and recycled
 *                        when the column exists
 * @return string plain text, '' for no problem
 */
function pg_bundle_part_switch_text($problem, $bundles)
{
    if ($problem === '') {
        return '';
    }

    $names = array_map(function ($bundle) {
        return pg_bundle_item_label($bundle) . (!empty($bundle['recycled']) ? ' [' . lang('Recycle Bin') . ']' : '');
    }, array_values((array) $bundles));

    return lang($problem) . ' '
        . lang(array('string' => 'This product is part of: {var:1}.', 'vars' => array(pg_bundle_names_cut($names, null, PG_BUNDLE_PART_NAMES_MAX))))
        . ' ' . lang('Take it out of the bundle before saving.');
}

/**
 * Why a save of a product is refused because a bundle holds it, '' when it is
 * not: the bundle would go on selling what it cannot give, a gift card that
 * is never sent or a payment that never recurs. A bundle in the Recycle Bin
 * counts, as it does when a product is deleted: it can come back.
 *
 * @param int   $product_id
 * @param array $change column => value the save writes; columns the rule does
 *                      not read may be among them
 * @return string plain text
 */
function pg_bundle_part_refusal($product_id, $change)
{
    // Most saves turn nothing on: asked without the stored row first.
    if (pg_bundle_part_switch_problem(array(), $change) === '') {
        return '';
    }

    $bundle_ids = pg_bundle_ids_containing($product_id);

    if (!$bundle_ids) {
        return '';
    }

    $stored = db_item("SELECT selection_type, gift_card, recurring, grant_private_access FROM products WHERE id = '" . (int) $product_id . "' LIMIT 1");
    $problem = pg_bundle_part_switch_problem(is_array($stored) ? $stored : array(), $change);

    if ($problem === '') {
        return '';
    }

    return pg_bundle_part_switch_text($problem, (array) db_items(
        "SELECT id, name, short_description" . (pg_catalog_bin_ready() ? ', recycled' : '') . "
        FROM products
        WHERE id IN (" . implode(',', $bundle_ids) . ")
        ORDER BY short_description, name, id"));
}

/**
 * Every product a bundle holds, for a file of many rows.
 *
 * @return array product id => true
 */
function pg_bundle_part_ids()
{
    return pg_bundles_ready()
        ? array_fill_keys(array_map('intval', (array) db_values("SELECT DISTINCT product_id FROM product_bundle_items")), true)
        : array();
}

/**
 * The cells of a products sheet's row that pg_bundle_part_refusal() reads. An
 * empty cell keeps what is stored and is left out. Pure.
 *
 * @param array $row          the row's cells, yes/no cells already 1 or 0
 * @param array $column_names position => products column
 * @return array column => value
 */
function pg_bundle_part_row_switches($row, $column_names)
{
    $switches = array();

    foreach (array('gift_card', 'recurring', 'grant_private_access', 'selection_type') as $column) {
        $position = array_search($column, (array) $column_names, true);
        $cell = ($position === false) ? '' : trim((string) ($row[$position] ?? ''));

        if ($cell !== '') {
            $switches[$column] = strtolower($cell);
        }
    }

    return $switches;
}
