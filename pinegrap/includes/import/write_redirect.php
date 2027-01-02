<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The redirects of a content import (includes/fn/importers.php): an item
 * made from something the old site showed at an address of its own (a
 * WordPress or Squarespace post or page, a Shopify or Squarespace product)
 * gets a 301 short link from that path to what it became, so links and
 * search results that name the old address keep working once the domain
 * points here.
 *
 * - The link goes through the short link rules (includes/fn/short_link_redirects.php):
 *   the name rule, a name no page, file or link holds, and the loop checks.
 *   A name in use is skipped and named in the report; nothing is replaced.
 * - A page, product or file is the link's destination itself, so it follows
 *   it when it is renamed; a record is sent to its address.
 * - An incomplete record (a draft) gets none: it is not on the site.
 * - Each link is an import_items row of kind redirect, written right after
 *   its item, so undo (newest first) removes it before what it leads to.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

if (!function_exists('pg_short_link_name_from_address')) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/short_link_redirects.php');
}

require_once(PG_FUNCTIONS_DIR . '/includes/import/item_page.php');

/**
 * The addresses the old site showed an item at, none when it had none worth
 * a redirect: a WordPress or Squarespace post or page by its <link> (a ?p=
 * address is the home page's path), a Shopify product at /products/<handle>,
 * a Squarespace product at both of its addresses (data.addresses: the file
 * does not say whether the site ran 7.0 or 7.1), a Webflow product at
 * /product/<handle> (data.addresses), a Webflow collection item
 * at the collection's address the mapping gives, then its slug, and a file of
 * a WordPress or Squarespace export (pg_import_redirect_file_address()). The
 * WooCommerce products export and Wix's collection file carry no address.
 * Two addresses with one name are one. Pure.
 *
 * @param string $import_kind the reader
 * @param array  $item
 * @param array  $mapping the import's mapping
 * @return string[]
 */
function pg_import_redirect_old_addresses($import_kind, $item, $mapping = array())
{
    $kind = (string) ($item['kind'] ?? '');
    $addresses = array();

    if (in_array($import_kind, array('wordpress', 'squarespace'), true) && in_array($kind, array('record', 'page'), true)) {
        $addresses[] = (string) ($item['data']['link'] ?? '');
    } elseif (in_array($import_kind, array('wordpress', 'squarespace'), true) && ($kind === 'file')) {
        $addresses[] = pg_import_redirect_file_address($item);
    } elseif (($import_kind === 'shopify') && ($kind === 'product')) {
        $key = (string) ($item['source_key'] ?? '');
        $addresses[] = (strpos($key, 'shopify:product:') === 0) ? '/products/' . substr($key, strlen('shopify:product:')) : '';
    } elseif (in_array($import_kind, array('squarespace', 'webflow'), true) && ($kind === 'product')) {
        $addresses = (array) ($item['data']['addresses'] ?? array());
    } elseif (($import_kind === 'webflow') && ($kind === 'record')) {
        $addresses[] = pg_import_redirect_collection_address((string) ($mapping['address_base'] ?? ''), (string) ($item['data']['slug'] ?? ''));
    }

    $kept = array();
    $names = array();

    foreach ($addresses as $address) {
        $address = trim((string) $address);
        $name = pg_import_redirect_name($address);

        if (($name !== '') && !isset($names[$name])) {
            $names[$name] = true;
            $kept[] = $address;
        }
    }

    return $kept;
}

/**
 * A file's old address, '' for one that gets no redirect: a picture (a site
 * has thousands, shown inside its pages and not opened by their address), and
 * a file the old site kept on another host (a CDN), whose visitors do not
 * come here with the domain. Pure.
 *
 * @param array $item
 * @return string
 */
function pg_import_redirect_file_address($item)
{
    $url = trim((string) ($item['data']['url'] ?? ''));
    $host = preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
    $path = (string) parse_url($url, PHP_URL_PATH);

    if (($host === '') || preg_match('/\.(?:jpe?g|jfif|png|gif|webp|avif|hei[cf]|bmp|ico|tiff?|svg)$/i', $path)) {
        return '';
    }

    return (preg_replace('#[/:].*$#s', '', (string) ($item['source_key'] ?? '')) === $host) ? $url : '';
}

/**
 * A collection item's old address: the collection's address as typed (a
 * path or a whole address, slashes around it dropped), then the item's
 * slug; '' when either is missing. Pure.
 *
 * @param string $base
 * @param string $slug
 * @return string
 */
function pg_import_redirect_collection_address($base, $slug)
{
    $base = trim((string) $base);
    $slug = trim((string) $slug, " \t/");

    if (preg_match('#^[a-z][a-z0-9+.\-]*://#i', $base)) {
        $base = (string) parse_url($base, PHP_URL_PATH);
    }

    $base = trim($base, " \t/");

    return (($base === '') || ($slug === '')) ? '' : '/' . $base . '/' . $slug;
}

/**
 * The first old address of an item, '' when it has none. Pure.
 *
 * @param string $import_kind the reader
 * @param array  $item
 * @return string
 */
function pg_import_redirect_old_address($import_kind, $item)
{
    $addresses = pg_import_redirect_old_addresses($import_kind, $item);

    return $addresses ? $addresses[0] : '';
}

/**
 * The short link name an old address becomes: its path, decoded, in the
 * stored form, the old site's host dropped. Pure.
 *
 * @param string $address
 * @return string
 */
function pg_import_redirect_name($address)
{
    return pg_short_link_name_from_address((string) $address, '/');
}

/**
 * Whether a redirect name is the page's own name: a WordPress page at
 * /about/ is imported as page "about", so its old address is its new one
 * and needs no redirect. Letter case is ignored, as page names are. Pure.
 *
 * @param string $name      pg_import_redirect_name()
 * @param string $page_name
 * @return bool
 */
function pg_import_redirect_is_own_address($name, $page_name)
{
    $name = (string) $name;

    return ($name !== '') && (mb_strtolower($name) === mb_strtolower((string) $page_name));
}

/**
 * Whether a redirect name is the address a record is shown at already: a
 * post at /blog/hello-world/ that became a record shown at
 * /blog/hello-world needs no redirect, and the short link rules would
 * refuse it as one that sends visitors to its own address. Letter case is
 * ignored. Pure but for the short link rules' file.
 *
 * @param string $name pg_import_redirect_name()
 * @param string $url  pg_import_redirect_record_url()
 * @param string $base the site's path (PATH)
 * @return bool
 */
function pg_import_redirect_is_own_url($name, $url, $base = '/')
{
    // A ?r= address is not the path alone.
    if (strpos((string) $url, '?') !== false) {
        return false;
    }

    $path = pg_short_link_url_name((string) $url, '', (string) $base, array());

    return ($path !== null) && pg_import_redirect_is_own_address($name, $path);
}

/**
 * A record's address on the page that shows it, from the host's root under
 * the site's path: a short link's /x address is read from the host's root,
 * so a site installed at /cms/ needs /cms/ in front. Pure.
 *
 * @param string $page_name
 * @param string $reference_code
 * @param string $address_name
 * @param bool   $pretty
 * @param string $base the site's path (PATH), '/' when it is the host's root
 * @return string
 */
function pg_import_redirect_record_url($page_name, $reference_code, $address_name, $pretty, $base = '/')
{
    $base = trim((string) $base, '/');
    $url = '/' . (($base !== '') ? $base . '/' : '') . encode_url_path((string) $page_name);
    $address_name = trim((string) $address_name);

    if ($pretty && ($address_name !== '')) {
        return $url . '/' . encode_url_path($address_name);
    }

    return $url . '?r=' . rawurlencode((string) $reference_code);
}

/**
 * The group a product's variations are chosen in, 0 for a product without
 * one. The page of a single variation offers no other one.
 *
 * @param int $product_id
 * @return int
 */
function pg_import_redirect_product_set($product_id)
{
    return (int) db_value("SELECT product_groups.id
        FROM products_groups_xref
        JOIN product_groups ON product_groups.id = products_groups_xref.product_group
        WHERE products_groups_xref.product = '" . (int) $product_id . "'
            AND product_groups.display_type = 'select'" . pg_catalog_bin_live_sql('product_groups') . "
        ORDER BY product_groups.id DESC
        LIMIT 1");
}

/**
 * The short link columns that lead to what an item became, or a reason
 * string when nothing can lead there.
 *
 * @param string $kind record, page, product
 * @param int    $id
 * @return array|string
 */
function pg_import_redirect_destination($kind, $id)
{
    $id = (int) $id;

    if ($kind === 'page') {
        return array('destination_type' => 'page', 'page_id' => $id);
    }

    if ($kind === 'product') {
        $page_id = pg_import_product_page();

        if ($page_id <= 0) {
            return lang('The site has no catalog detail page to show the product on.');
        }

        $group_id = pg_import_redirect_product_set($id);

        return ($group_id > 0)
            ? array('destination_type' => 'product_group', 'product_group_id' => $group_id, 'page_id' => $page_id)
            : array('destination_type' => 'product', 'product_id' => $id, 'page_id' => $page_id);
    }

    if ($kind === 'record') {
        $record = db_item("SELECT page_id, reference_code, address_name, complete FROM forms WHERE id = '" . $id . "'");

        if (!is_array($record) || ((int) $record['complete'] !== 1)) {
            return '';
        }

        $page = pg_import_item_page($record['page_id'], $id);

        if ($page === null) {
            return lang('The form has no page that shows its records.');
        }

        $named = (trim((string) $record['address_name']) !== '') ? pg_import_item_named_page($page, $record['page_id']) : '';

        return array('destination_type' => 'url', 'url' => pg_import_redirect_record_url(($named !== '') ? $named : $page['page_name'], $record['reference_code'], $record['address_name'], $named !== '', defined('PATH') ? PATH : '/'));
    }

    return '';
}

/**
 * The source key of an item's redirect: the first keeps the item's key, a
 * second address of the same item adds its number, so each has its own
 * import_items row. Pure.
 *
 * @param string $source_key the item's
 * @param int    $index      the address's place, from 0
 * @return string
 */
function pg_import_redirect_source_key($source_key, $index)
{
    $suffix = ((int) $index > 0) ? ':' . ((int) $index + 1) : '';

    return mb_substr('redirect:' . (string) $source_key, 0, 191 - strlen($suffix)) . $suffix;
}

/**
 * Adds the redirects of an item just made: none when the item has no old
 * address (nothing to count), else one answer per address.
 *
 * @param array $import
 * @param array $item
 * @param int   $item_id what the item's writer made
 * @return array[] each array{result:string,id:int,reason:string}
 */
function pg_import_redirect_after($import, $item, $item_id)
{
    $addresses = pg_import_redirect_old_addresses((string) $import['kind'], $item, (array) ($import['mapping'] ?? array()));

    if (!$addresses) {
        return array();
    }

    if (!function_exists('pg_short_link_redirects_ready') || !pg_short_link_redirects_ready()) {
        return array(array('result' => 'failed', 'id' => 0, 'reason' => lang('The database is not up to date.')));
    }

    // A file is the link's destination itself, so it is followed when renamed.
    $destination = ((string) $item['kind'] === 'file')
        ? array('destination_type' => 'file', 'file_id' => (int) $item_id)
        : pg_import_redirect_destination((string) $item['kind'], $item_id);

    if ($destination === '') {
        return array();
    }

    if (is_string($destination)) {
        return array(array('result' => 'skipped', 'id' => 0, 'reason' => $destination));
    }

    $own_name = '';

    if ($destination['destination_type'] === 'page') {
        $own_name = (string) db_value("SELECT page_name FROM page WHERE page_id = '" . (int) $destination['page_id'] . "'");
    } elseif ($destination['destination_type'] === 'file') {
        $own_name = (string) db_value("SELECT name FROM files WHERE id = '" . (int) $destination['file_id'] . "'");
    }

    $answers = array();

    foreach ($addresses as $index => $address) {
        $name = pg_import_redirect_name($address);

        // The page or file made under its old address answers there itself, as
        // does a record shown at its old address.
        if (($own_name !== '') && pg_import_redirect_is_own_address($name, $own_name)) {
            continue;
        }

        if (($destination['destination_type'] === 'url') && pg_import_redirect_is_own_url($name, $destination['url'], defined('PATH') ? PATH : '/')) {
            continue;
        }

        $answer = pg_import_redirect_add($import, $name, $destination);

        if ($answer['result'] === 'made') {
            db("INSERT IGNORE INTO import_items SET
                import_id = '" . (int) $import['id'] . "',
                kind = 'redirect',
                item_id = '" . (int) $answer['id'] . "',
                source_key = '" . e(pg_import_redirect_source_key((string) $item['source_key'], $index)) . "'");
        }

        $answers[] = $answer;
    }

    return $answers;
}

/**
 * Whether the site answers an address of two parts with something of its
 * own: a product or product group that is on after a catalog page's
 * name, a record after its list's or its view's. The router asks short links
 * first, so a redirect of that name would take the address over.
 *
 * @param string $name pg_import_redirect_name()
 * @return bool
 */
function pg_import_redirect_address_live($name)
{
    $name = (string) $name;
    $slash = mb_strpos($name, '/');

    if (!$slash) {
        return false;
    }

    $page = db_item("SELECT page_id, page_type, layout_type FROM page WHERE page_name = '" . e(mb_substr($name, 0, $slash)) . "'");

    if (!is_array($page)) {
        return false;
    }

    if ($page['page_type'] === 'form list view') {
        if (!function_exists('pg_not_found_log_item_named')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/not_found_log.php');
        }

        return pg_not_found_log_item_named($name) === true;
    }

    $segment = pg_sw_request_segment($name);
    $catalog = in_array($page['page_type'], array('catalog', 'catalog detail'), true);

    if (!$catalog && ($page['layout_type'] === 'system')) {
        $widgets = pg_sw_page_widgets((int) $page['page_id']);
        $catalog = pg_sw_catalog_reads_segment($widgets);

        foreach ($catalog ? array() : $widgets as $widget) {
            $type = (string) ($widget['cfg']['regionType'] ?? '');

            if (($type !== 'form_item_view') && !in_array($type, pg_sw_form_list_types(), true)) {
                continue;
            }

            $form_id = pg_sw_form_widget_form_page_id($widget['cfg']);

            if (($form_id > 0) && pg_sw_form_pretty_urls($form_id) && pg_sw_record_by_address($form_id, $segment)) {
                return true;
            }
        }
    }

    if (!$catalog || ($segment === '')) {
        return false;
    }

    foreach (array('products', 'product_groups') as $table) {
        if ((int) db_value("SELECT COUNT(*) FROM " . $table . " WHERE address_name = '" . e($segment) . "' AND enabled = 1") > 0) {
            return true;
        }
    }

    return false;
}

/**
 * What a skipped product leaves open: its addresses on the old site that
 * lead nowhere here. No redirect is guessed to the product that holds its
 * SKU, which may be another thing under the same code.
 *
 * @param array $item
 * @param array $import
 * @return string the sentence for the report, '' when each one leads somewhere
 */
function pg_import_skipped_product($item, $import)
{
    $open = array();

    foreach (pg_import_redirect_old_addresses((string) $import['kind'], $item, (array) ($import['mapping'] ?? array())) as $address) {
        $name = pg_import_redirect_name($address);

        if (((int) db_value("SELECT COUNT(*) FROM short_links WHERE name = '" . e($name) . "'") === 0) && !pg_import_redirect_address_live($name)) {
            $open[] = '/' . $name;
        }
    }

    return $open ? lang(array('string' => 'Its old address leads nowhere here: {var:1}', 'vars' => array(implode(', ', $open)))) : '';
}

/**
 * Why no redirect from $name to $destination is made, '' when one is: the
 * short link rules, a name in use here and the loops. The run asks it for
 * each redirect it adds, the check for the redirects a file lists itself.
 *
 * @param string      $name        pg_import_redirect_name()
 * @param array       $destination pg_import_redirect_destination()
 * @param object|null $check       pg_import_check_new(), null in the run
 * @return string
 */
function pg_import_redirect_problem($name, $destination, $check = null)
{
    $problem = pg_short_link_name_problem($name);

    if (($problem === '') && pg_short_link_is_pattern($name)) {
        $problem = lang('The old address holds a *, which would make the redirect a pattern.');
    }

    if (($problem === '') && ($destination['destination_type'] === 'url')) {
        $problem = pg_short_link_url_problem($destination['url']);
    }

    if ($problem !== '') {
        return $problem;
    }

    if (pg_import_redirect_taken($name, $check)) {
        return lang(array('string' => 'The old address /{var:1} is in use on this site already, so no redirect was added.', 'vars' => array($name)));
    }

    $checked = pg_short_link_redirect_columns(array('id' => 0, 'name' => $name, 'url' => '') + $destination, 301, 0, ($check === null) ? null : pg_import_redirect_check_links($check));

    return ($checked['problem'] !== null) ? (string) $checked['problem']['message'] : '';
}

/**
 * Whether an old address is in use on this site, or in the check by a
 * redirect the file listed before. A name the check asked ahead and found in
 * no table is only looked for where no table is read.
 *
 * @param string      $name
 * @param object|null $check
 * @return bool
 */
function pg_import_redirect_taken($name, $check = null)
{
    if (($check !== null) && isset(pg_import_redirect_check_links($check)['index']['exact'][pg_short_link_key($name)])) {
        return true;
    }

    if (($check === null) || !isset($check->asked[$name])) {
        return (check_name_availability(array('name' => $name)) == false) || pg_import_redirect_address_live($name);
    }

    if (isset($check->taken[pg_short_link_key($name)]) || (check_name_availability(array('name' => $name, 'not_in_tables' => true)) == false)) {
        return true;
    }

    $slash = mb_strpos($name, '/');

    return $slash && isset($check->taken[pg_short_link_key(mb_substr($name, 0, $slash))]) && pg_import_redirect_address_live($name);
}

/**
 * The site's short links and the file's redirects so far, prepared for the
 * loop check.
 *
 * @param object $check
 * @return array
 */
function pg_import_redirect_check_links($check)
{
    if ($check->links === null) {
        $check->links = pg_short_link_prepare(pg_short_link_redirect_links());
    }

    return $check->links;
}

/**
 * Keeps a redirect the check counts as new, for the lines after it. Its id
 * stands for the one the run will have given it.
 *
 * @param object $check
 * @param array  $data the item's data
 */
function pg_import_redirect_check_keep($check, $data)
{
    pg_import_redirect_check_links($check);
    pg_short_link_prepared_put($check->links, array(
        'id' => PHP_INT_MAX - count($check->links['by_id']),
        'name' => pg_import_redirect_name((string) ($data['from'] ?? '')),
        'destination_type' => 'url',
        'url' => trim((string) ($data['to'] ?? '')),
    ));
}

/**
 * Asks the site for the names of some redirect lines at once: which of them,
 * and which first parts of them ("blog" of blog/x), a page, a file or a short
 * link has (taken).
 *
 * @param object  $check
 * @param array[] $items
 */
function pg_import_redirect_check_ahead($check, $items)
{
    $names = array();
    $check->asked = array();
    $check->taken = array();

    foreach ($items as $item) {
        $name = (($item['kind'] ?? '') === 'redirect') ? pg_import_redirect_name((string) ($item['data']['from'] ?? '')) : '';

        if ($name !== '') {
            $check->asked[$name] = true;
            $names[$name] = "'" . e($name) . "'";
            $slash = mb_strpos($name, '/');

            if ($slash) {
                $names[mb_substr($name, 0, $slash)] = "'" . e(mb_substr($name, 0, $slash)) . "'";
            }
        }
    }

    if (!$names) {
        return;
    }

    $in = implode(', ', $names);
    $found = array_merge(
        (array) db_values("SELECT page_name FROM page WHERE page_name IN (" . $in . ")"),
        (array) db_values("SELECT name FROM files WHERE name IN (" . $in . ")"),
        (array) db_values("SELECT name FROM short_links WHERE name IN (" . $in . ")")
    );
    // The keys of all names, read together for the lines to come.
    pg_short_link_keys(array_keys($names));
    $check->taken = array_fill_keys(array_values(pg_short_link_keys($found)), true);
}

/**
 * One short link from $name to $destination, by the short link rules.
 *
 * @param array  $import
 * @param string $name        pg_import_redirect_name()
 * @param array  $destination pg_import_redirect_destination()
 * @return array{result:string,id:int,reason:string}
 */
function pg_import_redirect_add($import, $name, $destination)
{
    $problem = pg_import_redirect_problem($name, $destination);

    if ($problem !== '') {
        return array('result' => 'skipped', 'id' => 0, 'reason' => $problem);
    }

    $user_id = (int) ($import['user_id'] ?? 0);
    $columns = array(
        "name = '" . e($name) . "'",
        "destination_type = '" . e($destination['destination_type']) . "'",
        "page_id = '" . (int) ($destination['page_id'] ?? 0) . "'",
        "product_group_id = '" . (int) ($destination['product_group_id'] ?? 0) . "'",
        "product_id = '" . (int) ($destination['product_id'] ?? 0) . "'",
        "file_id = '" . (isset($destination['file_id']) ? (int) $destination['file_id'] : '') . "'",
        "url = '" . e((string) ($destination['url'] ?? '')) . "'",
        "created_user_id = '" . $user_id . "'",
        "created_timestamp = UNIX_TIMESTAMP()",
        "last_modified_user_id = '" . $user_id . "'",
        "last_modified_timestamp = UNIX_TIMESTAMP()",
    );

    if (pg_short_link_modes_ready()) {
        $columns[] = "link_mode = 'permanent'";
    }

    $columns[] = "redirect_code = '" . (int) pg_short_link_answer_for(301, $name) . "'";
    $columns[] = "is_pattern = '0'";

    db("INSERT INTO short_links SET " . implode(', ', $columns));
    $id = (int) mysqli_insert_id(db::$con);

    if ($id <= 0) {
        return array('result' => 'failed', 'id' => 0, 'reason' => lang('The redirect could not be saved.'));
    }

    pg_audit_brought('short_links', array($id));

    return array('result' => 'made', 'id' => $id, 'reason' => '');
}

/**
 * Where a reader's own redirect item leads.
 *
 * @param array $data the item's data
 * @return array|string as pg_import_redirect_destination(), the reason when there is none
 */
function pg_import_redirect_item_destination($data)
{
    if (!isset($data['product'])) {
        return array('destination_type' => 'url', 'url' => trim((string) ($data['to'] ?? '')));
    }

    $product_id = pg_import_redirect_woo_product((array) $data['product']);

    return ($product_id > 0)
        ? pg_import_redirect_destination('product', $product_id)
        : lang('No WooCommerce products file imported here made its product. If such a file holds it, import that one first, then this one again.');
}

/**
 * The product a WooCommerce products file made of a post of the WordPress
 * export, 0 for none. Both number it by the post; as every shop counts from
 * 1, the SKU or the name has to be the product's too. The rows that hold the
 * number go 30 days after the import (pg_import_swept_kinds()): from then on
 * the SKU alone tells it.
 *
 * @param array $asked key (the products file's source key), sku, name
 * @return int
 */
function pg_import_redirect_woo_product($asked)
{
    $rows = (array) db_items("SELECT products.id, products.name, products.short_description
        FROM import_items
        JOIN imports ON imports.id = import_items.import_id
        JOIN products ON products.id = import_items.item_id
        WHERE import_items.kind = 'product' AND import_items.source_key = '" . e((string) ($asked['key'] ?? '')) . "'
            AND imports.kind = 'woocommerce' AND imports.status <> 'undone'" . pg_catalog_bin_live_sql('products') . "
        ORDER BY import_items.id DESC");

    foreach ($rows as $row) {
        if (pg_import_redirect_is_product($row, (string) ($asked['sku'] ?? ''), (string) ($asked['name'] ?? ''))) {
            return (int) $row['id'];
        }
    }

    $sku = trim((string) ($asked['sku'] ?? ''));

    return ($sku !== '')
        ? (int) db_value("SELECT id FROM products WHERE name = '" . e($sku) . "'" . pg_catalog_bin_live_sql('products') . " ORDER BY id LIMIT 1")
        : 0;
}

/**
 * Whether a product is the one a post names: by its SKU, or by its name,
 * which a variation follows with its options ("Tee - Blue"). Pure.
 *
 * @param array  $product name (its SKU) and short_description (its name)
 * @param string $sku
 * @param string $name
 * @return bool
 */
function pg_import_redirect_is_product($product, $sku, $name)
{
    $sku = mb_strtolower(trim($sku));
    $name = mb_strtolower(trim($name));
    $has = mb_strtolower(trim((string) $product['short_description']));

    return (($sku !== '') && ($sku === mb_strtolower(trim((string) $product['name']))))
        || (($name !== '') && (($name === $has) || (strpos($has, $name . ' - ') === 0)));
}

/**
 * Why a reader's own redirect item is skipped, '' when it is written: the
 * reason the reader gave (data.error), such as a wildcard line. The check
 * asks the short link rules here too; the run asks them as it adds the link
 * (pg_import_redirect_add()).
 *
 * @param array $item
 * @param array $import
 * @return string
 */
function pg_import_precheck_redirect($item, $import = array())
{
    $data = (array) ($item['data'] ?? array());
    $error = trim((string) ($data['error'] ?? ''));

    if (($error !== '') || !isset($import['check'])) {
        return $error;
    }

    $destination = pg_import_redirect_item_destination($data);

    if (is_string($destination)) {
        return $destination;
    }

    if (!function_exists('pg_short_link_redirects_ready') || !pg_short_link_redirects_ready()) {
        return lang('The database is not up to date.');
    }

    return pg_import_redirect_problem(pg_import_redirect_name((string) ($data['from'] ?? '')), $destination, $import['check']);
}

/**
 * A redirect item a reader hands over itself: data from (the old address)
 * and to (an address on this site) or product (a WooCommerce product, which
 * another import made); one the reader gave a reason against (data.error) is
 * skipped with it.
 *
 * @param array $item
 * @param array $import
 * @return array{result:string,id:int,reason:string}
 */
function pg_import_write_redirect($item, $import)
{
    $refusal = pg_import_precheck_redirect($item);

    if ($refusal !== '') {
        return array('result' => 'skipped', 'id' => 0, 'reason' => $refusal);
    }

    if (!function_exists('pg_short_link_redirects_ready') || !pg_short_link_redirects_ready()) {
        return array('result' => 'failed', 'id' => 0, 'reason' => lang('The database is not up to date.'));
    }

    $data = (array) ($item['data'] ?? array());
    $destination = pg_import_redirect_item_destination($data);

    if (is_string($destination)) {
        return array('result' => 'skipped', 'id' => 0, 'reason' => $destination);
    }

    return pg_import_redirect_add($import, pg_import_redirect_name((string) ($data['from'] ?? '')), $destination);
}

/**
 * Removes an imported redirect: the short link, as its screen deletes one.
 *
 * @param int $link_id
 * @return true
 */
function pg_import_unwrite_redirect($link_id)
{
    db("DELETE FROM short_links WHERE id = '" . (int) $link_id . "'");

    return true;
}

/**
 * The redirects an import made, as view_short_links.php exports links, for
 * pg_short_link_csv().
 *
 * @param int $import_id
 * @return array[]
 */
function pg_import_redirect_links($import_id)
{
    return (array) db_items("SELECT
            short_links.name,
            short_links.destination_type,
            short_links.url,
            short_links.tracking_code,
            short_links.page_id,
            short_links.redirect_code,
            short_links.file_id,
            page.page_name,
            product_groups.address_name AS product_group_address_name,
            products.address_name AS product_address_name,
            files.name AS file_name
        FROM import_items
        JOIN short_links ON short_links.id = import_items.item_id
        LEFT JOIN page ON short_links.page_id = page.page_id
        LEFT JOIN product_groups ON short_links.product_group_id = product_groups.id
        LEFT JOIN products ON short_links.product_id = products.id
        LEFT JOIN files ON short_links.file_id = files.id
        WHERE import_items.import_id = '" . (int) $import_id . "' AND import_items.kind = 'redirect'
        ORDER BY short_links.name");
}
