<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The legal check of a "Describe it" plan: which legal pages and settings a
 * site needs (a KVKK notice, a privacy and a cookie policy for every site
 * that collects personal data; for a shop besides, the legal documents, a
 * returns and withdrawal page, terms on the checkout, the seller's details
 * and an accessibility statement), which the site already has, read from
 * its settings and its pages, and the answers a missing one may take on the
 * plan screen: make it in this design, it is at a page of the site, later.
 *
 * A legal page this design makes holds headings and lines marked for the
 * owner to fill in, and the seller's details Pinegrap already keeps in its
 * settings; no model writes any of it.
 *
 * Memory: docs/memory/designer/site-plan-legal.md
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Site pages the legal check reads by name order, and reads again by the
// items' words on a site that has more.
define('PG_SITE_LEGAL_PICK', 500);

/**
 * The legal items in the order the plan screen lists them. 'for' is 'data'
 * (a site that collects personal data) or 'shop'; 'page' is false for a
 * setting with no page of its own (the legal documents switch); 'words'
 * are folded address parts the site's pages are searched by; 'is' is the
 * pattern a page's whole folded name is recognised by ("best-sellers" holds
 * a word of the seller's details and is no such page), 'maybe' one of names
 * that say it on some sites only ("cookies"), offered as the answer and
 * never taken as found; 'setting' names the setting that points at the page
 * (the KVKK page, the checkout's Terms Page): such a row is found only
 * through that setting, and a page recognised by its name is offered as the
 * answer. Pure.
 *
 * @return array key => for, page, setting, words, is, maybe
 */
function pg_site_legal_items()
{
    return array(
        'kvkk'          => array('for' => 'data', 'page' => true, 'setting' => 'kvkk', 'words' => array('kvkk', 'aydinlatma', 'personal-data', 'kisisel-veri'),
            'is' => '/kvkk|(^|-)aydinlatma-?(metn|bilg|yukum|beyan|bildir|politika)|(^|-)personal-?data-|(^|-)kisisel-?veri/', 'maybe' => '/^personal-data$/'),
        'privacy'       => array('for' => 'data', 'page' => true, 'setting' => '', 'words' => array('privacy', 'gizlili'),
            'is' => '/(^|-)(data|veri)?(privacy|gizlili[kg])/', 'maybe' => ''),
        'cookies'       => array('for' => 'data', 'page' => true, 'setting' => '', 'words' => array('cookie', 'cerez'),
            'is' => '/(^|-)cookies?-?(policy|policies|notice|statement|declaration|information|info|settings|preferences|consent|use$|usage)|(^|-)cerez(ler)?-?(politika|bildirim|bilgi|aydinlatma|metn|ayar|tercih|onay|riza|kullanim)|(privacy|gizlilik).*-(cookies?|cerez)|(^|-)(cookies?-and-privacy|cerez-ve-gizlilik)/', 'maybe' => '/^(cookies?|cerez(ler)?)$/'),
        'documents'     => array('for' => 'shop', 'page' => false, 'setting' => 'documents', 'words' => array(), 'is' => '', 'maybe' => ''),
        'returns'       => array('for' => 'shop', 'page' => true, 'setting' => '', 'words' => array('iade', 'cayma', 'return', 'withdrawal', 'refund'),
            'is' => '/(^|-)(iade(ler|si)?|cayma|(?<!tax-)refunds?)(-|$)|(?<!my-)(?<!tax-)\b(returns)(-|$)|(^|-)(return|refund|withdrawal)s?-?(policy|policies|conditions|terms|information|form|and)|(^|-)right-of-withdrawal|^withdrawal$/', 'maybe' => ''),
        'terms'         => array('for' => 'shop', 'page' => true, 'setting' => 'terms', 'words' => array('terms', 'kosul', 'sartlar', 'satis-sozlesme'),
            'is' => '/^terms|(?<!affiliate)-terms(-|$)|^(satis|kullanim|hizmet|uyelik|genel)?-?(sart|kosul)lar|(^|-)(satis|kullanim|hizmet|uyelik)-(sart|kosul)|satis-?sozlesme/', 'maybe' => ''),
        'seller'        => array('for' => 'shop', 'page' => true, 'setting' => '', 'words' => array('satici', 'seller', 'kunye', 'imprint', 'impressum', 'sirket', 'firma', 'company'),
            'is' => '/(^|-)(seller|company)-?(information|info|details|identity)|(^|-)about-the-seller|(^|-)(satici|sirket|firma)-?(bilgi|unvan|kimlik)|(^|-)(kunye|imprint|impressum)(-|$)/', 'maybe' => ''),
        'accessibility' => array('for' => 'shop', 'page' => true, 'setting' => '', 'words' => array('erisilebilirlik', 'accessibility'),
            'is' => '/(^|-)(accessibility|erisilebilirlik)/', 'maybe' => ''),
    );
}

/**
 * The items' names in the panel's language, by key.
 *
 * @return array
 */
function pg_site_legal_names()
{
    return array(
        'kvkk'          => lang('KVKK Notice'),
        'privacy'       => lang('Privacy policy'),
        'cookies'       => lang('Cookie Policy'),
        'documents'     => lang('Distance Sales Contract and Pre-Information Form'),
        'returns'       => lang('Returns and Withdrawal'),
        'terms'         => lang('Terms of Sale'),
        'seller'        => lang('Seller Information'),
        'accessibility' => lang('Accessibility Statement'),
    );
}

/**
 * Which items the site needs: those 'for' data when it collects personal
 * data (sign-up or a contact form: the kit's account or inbox part), those
 * 'for' shop when the plan makes the shop. Pure.
 *
 * @param string[] $parts the kit's parts (pg_site_plan_kit_parts())
 * @return array data, shop (bool)
 */
function pg_site_legal_needs($parts)
{
    $parts = is_array($parts) ? $parts : array();

    return array(
        'data' => in_array('account', $parts, true) || in_array('inbox', $parts, true),
        'shop' => in_array('shop', $parts, true),
    );
}

/**
 * The first site page whose name, folded as an address, says the item: by
 * the pattern, or as the item's own address in the panel's language (the
 * name a page made here gets, "-2" when it was taken); 0 for none. Pure.
 *
 * @param string $is    the item's 'is' or 'maybe' pattern, '' for none
 * @param string $own   the item's own address, '' for none
 * @param array  $pages page id => page name
 * @return int
 */
function pg_site_legal_match($is, $own, $pages)
{
    foreach ($pages as $id => $name) {
        $folded = pg_site_plan_address($name);

        if (($is !== '' && preg_match($is, $folded)) || ($own !== '' && preg_replace('/-\d+$/', '', $folded) === $own)) {
            return (int) $id;
        }
    }

    return 0;
}

/**
 * The legal rows of the plan screen. Each row: key, name, status ('found',
 * 'missing' or 'none' for not needed), page (id and name of the page found,
 * null otherwise), suggest (a page recognised by its name for a row found
 * only through a setting, or one that may be it, 0 for none) and the answers a missing row may
 * take: 'make' (made in this design; for the documents, switched on),
 * 'page' (it is at a page of the site; never for a setting) and 'later'.
 * Pure.
 *
 * @param array $needs pg_site_legal_needs()
 * @param array $site  pages (id => name), kvkk (page id), terms (page id), documents (bool)
 * @return array rows
 */
function pg_site_legal_rows($needs, $site)
{
    $pages = (isset($site['pages']) && is_array($site['pages'])) ? $site['pages'] : array();
    $names = pg_site_legal_names();
    $rows = array();

    foreach (pg_site_legal_items() as $key => $item) {
        $row = array('key' => $key, 'name' => $names[$key], 'status' => 'none', 'page' => null, 'suggest' => 0, 'answers' => array());

        if (!empty($needs[$item['for']])) {
            $found = 0;
            $row['status'] = 'missing';
            $own = $item['page'] ? pg_site_plan_address($names[$key]) : '';

            if ($item['setting'] === 'documents') {
                $row['status'] = !empty($site['documents']) ? 'found' : 'missing';
            } elseif ($item['setting'] !== '') {
                $id = isset($site[$item['setting']]) ? (int) $site[$item['setting']] : 0;
                $found = isset($pages[$id]) ? $id : 0;
                $row['suggest'] = $found ? 0 : (pg_site_legal_match($item['is'], $own, $pages) ?: pg_site_legal_match($item['maybe'], '', $pages));
            } else {
                $found = pg_site_legal_match($item['is'], $own, $pages);
                $row['suggest'] = $found ? 0 : pg_site_legal_match($item['maybe'], '', $pages);
            }
            if ($found) {
                $row['status'] = 'found';
                $row['page'] = array('id' => $found, 'name' => (string) $pages[$found]);
            }
            if ($row['status'] === 'missing') {
                $row['answers'] = $item['page'] ? array('make', 'page', 'later') : array('make', 'later');
            }
        }

        $rows[] = $row;
    }

    return $rows;
}

/**
 * The query for the first checkout page of a settings table that is on the
 * site, or for the Terms Page of the first one that has a live Terms Page.
 * Pure.
 *
 * @param string $table express_order_pages or order_preview_pages
 * @param bool   $terms the Terms Page's id instead of the checkout page's
 * @param int[]  $bin   pg_recycle_bin_folder_ids()
 * @return string
 */
function pg_site_legal_checkout_sql($table, $terms, $bin)
{
    return 'SELECT ' . ($terms ? 't.terms_page_id' : 't.page_id') . ' FROM ' . $table . ' t JOIN page c ON c.page_id = t.page_id'
        . ($terms ? ' JOIN page p ON p.page_id = t.terms_page_id' : '')
        . " WHERE c.page_name <> ''" . pg_designer_not_binned_sql_for($bin, 'c.page_folder')
        . ($terms ? ' AND t.terms_page_id > 0' . pg_designer_not_binned_sql_for($bin, 'p.page_folder') : '')
        . ' ORDER BY t.page_id LIMIT 1';
}

/**
 * The query for the site's pages the check reads: the first by name, or,
 * with $set, the pages of these ids and then the pages whose name holds an
 * item's word or its name in the panel's language. Pure but for lang().
 *
 * @param int[]      $bin pg_recycle_bin_folder_ids()
 * @param int[]|null $set the pages the settings name
 * @return string
 */
function pg_site_legal_pages_sql($bin, $set = null)
{
    $where = "page_name <> ''" . pg_designer_not_binned_sql_for($bin, 'page_folder');
    $order = 'page_name';

    if (is_array($set)) {
        $ids = implode(',', array_map('intval', array_merge(array(0), $set)));
        $names = pg_site_legal_names();
        $like = array();

        foreach (pg_site_legal_items() as $key => $item) {
            foreach ($item['page'] ? array_merge($item['words'], array(pg_site_plan_address($names[$key]))) : array() as $word) {
                $like[$word] = "page_name LIKE '%" . e(str_replace('-', '%', $word)) . "%'";
            }
        }

        $where .= " AND (page_id IN ($ids) OR " . implode(' OR ', $like) . ')';
        $order = "page_id IN ($ids) DESC, page_name";
    }

    return "SELECT page_id, page_name FROM page WHERE $where ORDER BY $order LIMIT " . PG_SITE_LEGAL_PICK;
}

/**
 * What the site holds for the check: its pages by id (name order, at most
 * PG_SITE_LEGAL_PICK; on a site that has more, besides these the pages the
 * settings name and those named after an item), the KVKK notice page, the first checkout page's
 * Terms Page (express order, then order preview) and the legal documents
 * switch. A page in the Recycle Bin is not on the site: it is no answer,
 * and neither is a checkout page's row whose page is gone or there.
 *
 * @return array pages, kvkk, terms, documents
 */
function pg_site_legal_site()
{
    $pages = array();
    $bin = pg_recycle_bin_folder_ids();
    $terms = 0;

    foreach (array('express_order_pages', 'order_preview_pages') as $table) {
        $terms = $terms ?: (int) db_value(pg_site_legal_checkout_sql($table, true, $bin));
    }

    $kvkk = defined('ECOMMERCE_KVKK_PAGE_ID') ? (int) ECOMMERCE_KVKK_PAGE_ID : 0;
    $rows = db_items(pg_site_legal_pages_sql($bin));
    $rows = is_array($rows) ? $rows : array();
    $more = count($rows) >= PG_SITE_LEGAL_PICK ? db_items(pg_site_legal_pages_sql($bin, array($kvkk, $terms))) : array();

    foreach (array_merge($rows, is_array($more) ? $more : array()) as $row) {
        $pages[(int) $row['page_id']] = (string) $row['page_name'];
    }
    if ($more) {
        uasort($pages, 'strcasecmp');
    }

    return array(
        'pages'     => $pages,
        'kvkk'      => $kvkk,
        'terms'     => $terms,
        'documents' => defined('ECOMMERCE_LEGAL_DOCUMENTS') && ECOMMERCE_LEGAL_DOCUMENTS,
    );
}

/**
 * The legal check as the plan's answer carries it (pg_site_plan_request()):
 * the rows and the site's pages the "It is at" picker lists.
 *
 * @param string[]   $parts the kit's parts
 * @param array|null $site  pg_site_legal_site(); read when null
 * @return array rows, pages (id, name)
 */
function pg_site_legal($parts, $site = null)
{
    $site = is_array($site) ? $site : pg_site_legal_site();
    $pick = array();

    foreach ($site['pages'] as $id => $name) {
        $pick[] = array('id' => (int) $id, 'name' => (string) $name);
    }

    return array('rows' => pg_site_legal_rows(pg_site_legal_needs($parts), $site), 'pages' => $pick);
}

/**
 * The headings of a legal page this design makes, each with the line the
 * owner fills in under it. Pure.
 *
 * @param string $key an item's key
 * @return array heading => line, empty for an unknown key or the documents
 */
function pg_site_legal_sections($key)
{
    $sections = array(
        'kvkk' => array(
            lang('Data controller') => lang('Fill in: the data controller\'s title and address.'),
            lang('Purposes of processing') => lang('Fill in: why the personal data is processed.'),
            lang('Who it is transferred to and why') => lang('Fill in: the parties the data is transferred to and the purpose.'),
            lang('How it is collected and the legal basis') => lang('Fill in: how the data is collected and on which legal basis.'),
            lang('Your rights') => lang('Fill in: the rights of the data subject and how to use them.'),
        ),
        'privacy' => array(
            lang('What we collect') => lang('Fill in: the personal data the site collects.'),
            lang('Why we use it') => lang('Fill in: what the data is used for.'),
            lang('How long we keep it') => lang('Fill in: how long each kind of data is kept.'),
            lang('Who we share it with') => lang('Fill in: who the data is shared with.'),
            lang('Your rights') => lang('Fill in: the rights of the data subject and how to use them.'),
            lang('How to reach us') => lang('Fill in: the address, e-mail and phone for privacy questions.'),
        ),
        'cookies' => array(
            lang('Cookies we use') => lang('Fill in: each cookie, its purpose and how long it stays.'),
            lang('Necessary cookies') => lang('Fill in: the cookies the site cannot work without.'),
            lang('Optional cookies') => lang('Fill in: the cookies used only with the visitor\'s consent.'),
            lang('Changing your choice') => lang('Fill in: how a visitor changes or withdraws consent.'),
        ),
        'returns' => array(
            lang('Right of withdrawal') => lang('Fill in: the withdrawal period and how to use the right.'),
            lang('Sending a product back') => lang('Fill in: the return address and carrier.'),
            lang('Refunds') => lang('Fill in: when and how the price is refunded.'),
            lang('Products that cannot be returned') => lang('Fill in: the exceptions to the right of withdrawal.'),
        ),
        'terms' => array(
            lang('Orders and prices') => lang('Fill in: how an order is made and what its price includes.'),
            lang('Payment') => lang('Fill in: the payment methods accepted.'),
            lang('Delivery') => lang('Fill in: delivery times, places and costs.'),
            lang('Withdrawal and returns') => lang('Fill in: the withdrawal and return terms, or a link to the returns and withdrawal page.'),
            lang('Disputes') => lang('Fill in: where a complaint or dispute is taken.'),
        ),
        'seller' => array(
            lang('Trade name') => lang('Fill in: the seller\'s full trade name.'),
            lang('Address') => lang('Fill in: the seller\'s address.'),
            lang('MERSİS number') => lang('Fill in: the MERSİS number.'),
            lang('Tax office') => lang('Fill in: the tax office.'),
            lang('Tax number') => lang('Fill in: the tax number.'),
            lang('E-mail') => lang('Fill in: the e-mail address customers write to.'),
            lang('Phone') => lang('Fill in: the phone number.'),
        ),
        'accessibility' => array(
            lang('Scope') => lang('Fill in: which site and services the statement covers.'),
            lang('Standard') => lang('Fill in: the standard the site aims to meet.'),
            lang('Known issues') => lang('Fill in: the parts that are not accessible yet.'),
            lang('Reporting a problem') => lang('Fill in: how to report an accessibility problem.'),
            lang('Date') => lang('Fill in: the date of the statement.'),
        ),
    );

    return isset($sections[$key]) ? $sections[$key] : array();
}

/**
 * A legal page this design makes, in the design template page format
 * (key, name, folder, title, tree): the page's title, a line saying the
 * page is to be completed, then a heading a section with its fill-in line.
 * The seller's details Pinegrap keeps (pg_legal_document_seller()) stand
 * in place of their lines. No model writes any of it. Pure apart from
 * $seller.
 *
 * @param string     $key    an item's key with a page
 * @param array|null $seller pg_legal_document_seller(); read when null
 * @return array|null null for an unknown key or the documents
 */
function pg_site_legal_page($key, $seller = null)
{
    $sections = pg_site_legal_sections($key);
    $names = pg_site_legal_names();

    if (!$sections) {
        return null;
    }
    if ($key === 'seller' && !is_array($seller)) {
        $seller = function_exists('pg_legal_document_seller') ? pg_legal_document_seller() : array();
    }

    $known = array(
        lang('Trade name') => 'name',
        lang('Address')    => 'address',
        lang('Tax office') => 'tax_office',
        lang('Tax number') => 'tax_number',
        lang('E-mail')     => 'email',
    );
    $text = function ($content, $tag, $words, $class = '') {
        $props = array('contentType' => $content, 'text' => $words, 'cssClass' => $class);
        if ($tag !== '') {
            $props['tag'] = $tag;
        }
        return array('type' => 'content', 'props' => $props, 'children' => array());
    };
    $body = array(
        $text('heading', 'h1', $names[$key], 'mb-3'),
        $text('paragraph', '', lang('Complete every line that starts with "Fill in" before you publish this page, and have it checked.'), 'text-body-secondary'), /* @pg-site-output */
    );

    foreach ($sections as $heading => $line) {
        $value = ($key === 'seller' && isset($known[$heading]) && isset($seller[$known[$heading]])) ? trim((string) $seller[$known[$heading]]) : '';
        $body[] = $text('heading', 'h2', $heading, 'h5 mt-4');
        $body[] = $value !== '' ? $text('paragraph', '', $value) : $text('paragraph', '', $line, 'fst-italic text-body-secondary'); /* @pg-site-output */
    }

    return array(
        'key'    => 'legal_' . $key,
        'name'   => pg_site_plan_address($names[$key]),
        'folder' => 'public',
        'title'  => $names[$key],
        'tree'   => array(
            array('type' => 'semantic', 'props' => array('tag' => 'section', 'cssClass' => 'py-5', 'customName' => $names[$key]), 'children' => array(
                array('type' => 'container', 'props' => array('fluid' => false, 'cssClass' => ''), 'children' => $body),
            )),
        ),
    );
}

/**
 * The plan's kept legal rows (pg_site_plan.legal, legalPlan() in
 * assets/js/designer_describe.js) that ask the run for something: a
 * missing row answered "Make it in this design" (for the documents row:
 * "Switch it on"), "It is at…" with its page, or "Later"; and the found
 * Terms Page (answer 'found'), which a checkout page the design makes needs
 * too (pg_site_legal_set_rows()). Any other found row, an unknown key or
 * answer and a second row of a key are dropped. Pure but for the address
 * fold of site_plan.php.
 *
 * @param mixed $legal the plan's rows
 * @return array key => answer (make, page, later, found), page (int), name, address
 */
function pg_site_legal_plan($legal)
{
    $items = pg_site_legal_items();
    $max = function_exists('pg_site_plan_limits') ? pg_site_plan_limits()['address'] : 60;
    $out = array();

    foreach (is_array($legal) ? $legal : array() as $r) {
        $key = (is_array($r) && isset($r['key']) && is_string($r['key'])) ? $r['key'] : '';

        $found = $key === 'terms' && isset($r['status']) && $r['status'] === 'found';

        if (!isset($items[$key]) || isset($out[$key]) || !isset($r['status']) || ($r['status'] !== 'missing' && !$found)) {
            continue;
        }

        $answer = $found ? 'found' : ((isset($r['answer']) && is_string($r['answer'])) ? $r['answer'] : '');
        $row = array('answer' => $answer, 'page' => 0, 'name' => '', 'address' => '');

        if ($answer === 'page' || $answer === 'found') {
            $row['page'] = (isset($r['page']) && is_numeric($r['page'])) ? max(0, (int) $r['page']) : 0;

            if (!$items[$key]['page'] || !$row['page']) {
                continue;
            }
        } elseif ($answer === 'make' && $items[$key]['page']) {
            $row['name'] = (isset($r['name']) && is_scalar($r['name'])) ? trim(mb_substr((string) $r['name'], 0, 255)) : '';
            $address = (isset($r['address']) && is_scalar($r['address']) && function_exists('pg_site_plan_fold')) ? pg_site_plan_fold((string) $r['address']) : '';
            $row['address'] = mb_substr($address, 0, $max);
        } elseif ($answer !== 'make' && $answer !== 'later') {
            continue;
        }

        $out[$key] = $row;
    }

    return $out;
}

/**
 * The run's kit with the plan's legal answers: a legal page for each
 * "Make it in this design" row (pg_site_legal_page(), named and titled as
 * the plan's row says, its content in a root's <main>) among the kit's pages, the marker part
 * 'legal_documents' in `kit_parts` for "Switch it on" (switched on at
 * Publish, pg_site_legal_documents_setup()), and the names of the rows
 * left for later (`legal_later`) for the run's last line. Pure but for
 * lang() and the seller's details.
 *
 * @param array      $kit    pg_site_kit_for_plan()
 * @param array      $rows   pg_site_legal_plan()
 * @param array|null $seller pg_legal_document_seller(); read when null
 * @return array the kit
 */
function pg_site_legal_kit($kit, $rows, $seller = null)
{
    $names = pg_site_legal_names();
    $kit['legal_later'] = array();
    $kit['pages'] = (isset($kit['pages']) && is_array($kit['pages'])) ? $kit['pages'] : array();
    $kit['kit_parts'] = (isset($kit['kit_parts']) && is_array($kit['kit_parts'])) ? $kit['kit_parts'] : array();

    foreach (is_array($rows) ? $rows : array() as $key => $row) {
        if ($row['answer'] === 'later') {
            $kit['legal_later'][] = $names[$key];
        } elseif ($row['answer'] === 'make' && $key === 'documents') {
            $kit['kit_parts'][] = 'legal_documents';
        } elseif ($row['answer'] === 'make') {
            $page = pg_site_legal_page($key, $seller);

            if (!$page) {
                continue;
            }
            if ($row['address'] !== '') {
                $page['name'] = $row['address'];
            }
            if ($row['name'] !== '') {
                $page['title'] = $row['name'];
            }

            // A template page is one root node with its content in <main>,
            // as the kit's own pages are (pg_feature_pages_framed_tree()):
            // the run frames it in its header and footer.
            $page['tree'] = array('type' => 'root', 'props' => array('cssClass' => ''), 'children' => array(
                array('type' => 'semantic', 'props' => array('tag' => 'main', 'cssClass' => '', 'customName' => lang('Main Content')), 'children' => $page['tree']),
            ));

            $kit['pages'][] = $page;
        }
    }

    return $kit;
}

/**
 * The legal documents switch (Settings › Legal Documents) at the Publish
 * of a run whose plan answered "Switch it on": listed while it is off, and
 * switched on with `run`. Nothing when it is on already or the column is
 * not there yet.
 *
 * @param bool $run switch it on now
 * @return array the Publish sheet's items (pg_design_template_features_items())
 */
function pg_site_legal_documents_setup($run)
{
    if (!function_exists('pg_schema_has') || !pg_schema_has('config', 'ecommerce_legal_documents')) {
        return array();
    }
    if ((int) db_value("SELECT ecommerce_legal_documents FROM config LIMIT 1") === 1) {
        return array();
    }
    if ($run && db("UPDATE config SET ecommerce_legal_documents = '1', last_modified_timestamp = UNIX_TIMESTAMP()") === false) {
        return array();
    }

    return array(array(
        'setup' => 'features',
        'key'   => 'legal_documents',
        'label' => pg_site_legal_names()['documents'],
        'icon'  => 'bi-toggle-on',
        'line'  => '',
    ));
}

/**
 * The settings the plan's legal answers point at a page: the KVKK notice
 * page and the checkout's Terms Page, for a page made in this design (its
 * draft tab, `tab:<tab key>`, until the save gives it an id) or chosen on
 * the plan screen (its id). The Terms Page goes on the kit's checkout page
 * (`on`, its tab) when the kit makes one; so does the Terms Page the site's
 * checkout already has, which is each checkout page's own setting. Pure.
 *
 * @param array $rows pg_site_legal_plan()
 * @param array $tabs the kit's page key => its draft tab key
 * @return array list of key (kvkk, terms), page, on
 */
function pg_site_legal_set_rows($rows, $tabs)
{
    $out = array();

    foreach (array('kvkk', 'terms') as $key) {
        $row = (is_array($rows) && isset($rows[$key])) ? $rows[$key] : null;
        $page = '';

        if ($row && ($row['page'] > 0) && (($row['answer'] === 'page') || (($row['answer'] === 'found') && !empty($tabs['checkout'])))) {
            $page = (string) (int) $row['page'];
        } elseif ($row && ($row['answer'] === 'make') && !empty($tabs['legal_' . $key])) {
            $page = 'tab:' . $tabs['legal_' . $key];
        }
        if ($page === '') {
            continue;
        }

        $on = (($key === 'terms') && !empty($tabs['checkout'])) ? 'tab:' . $tabs['checkout'] : '';
        $out[] = array('key' => $key, 'page' => $page, 'on' => $on);
    }

    return $out;
}

/**
 * The keys of the rows the plan left for later, in the plan's order. Pure.
 *
 * @param array $rows pg_site_legal_plan()
 * @return string[]
 */
function pg_site_legal_later_keys($rows)
{
    $out = array();

    foreach (is_array($rows) ? $rows : array() as $key => $row) {
        if (isset($row['answer']) && $row['answer'] === 'later') {
            $out[] = (string) $key;
        }
    }

    return $out;
}

/**
 * The set-up rows the editor posts after a save gave the legal pages their
 * ids (designer/site_legal_setup): a row whose page, or checkout page, is
 * still a draft tab or no id is dropped, as are unknown keys and a second
 * row of a key. Pure.
 *
 * @param mixed $set the posted rows (key, page, on)
 * @return array list of key, page (int), on (int, 0 for none)
 */
function pg_site_legal_set_clean($set)
{
    $out = array();
    $seen = array();

    foreach (is_array($set) ? $set : array() as $r) {
        $key = (is_array($r) && isset($r['key']) && is_string($r['key'])) ? $r['key'] : '';
        $page = (isset($r['page']) && is_scalar($r['page']) && ctype_digit((string) $r['page'])) ? (int) $r['page'] : 0;
        $on = (isset($r['on']) && is_scalar($r['on'])) ? (string) $r['on'] : '';

        if (!in_array($key, array('kvkk', 'terms'), true) || isset($seen[$key]) || ($page <= 0) || (($on !== '') && !ctype_digit($on))) {
            continue;
        }

        $seen[$key] = true;
        $out[] = array('key' => $key, 'page' => $page, 'on' => ($key === 'terms') ? (int) $on : 0);
    }

    return $out;
}

/**
 * The launch journey's row with the plan's later legal rows (`legal_later`,
 * keys), which the set-up card names until the pages are there. Other keys
 * are kept as they were. Pure.
 *
 * @param string   $json the row's JSON
 * @param string[] $keys the later rows' keys
 * @return string
 */
function pg_site_legal_later_stored($json, $keys)
{
    $row = json_decode((string) $json, true);
    $row = is_array($row) ? $row : array();
    $items = pg_site_legal_items();
    $row['legal_later'] = array_values(array_unique(array_filter(is_array($keys) ? $keys : array(), function ($k) use ($items) {
        return is_string($k) && isset($items[$k]);
    })));

    return (string) json_encode($row);
}

/**
 * The names of the later rows still missing on the site, for the set-up
 * card's legal step: a row found since (its setting set, a page of its
 * name made) drops out. Pure.
 *
 * @param mixed $keys the stored `legal_later`
 * @param array $rows pg_site_legal_rows() with every item needed
 * @return string[]
 */
function pg_site_legal_later_left($keys, $rows)
{
    $missing = array();

    foreach (is_array($rows) ? $rows : array() as $r) {
        if ($r['status'] === 'missing') {
            $missing[$r['key']] = $r['name'];
        }
    }

    $out = array();

    foreach (is_array($keys) ? $keys : array() as $key) {
        if (is_string($key) && isset($missing[$key])) {
            $out[] = $missing[$key];
        }
    }

    return array_values(array_unique($out));
}

/**
 * What the set-up writes for the rows: the KVKK notice page on `config`,
 * the Terms Page on the checkout page's row, and the items the editor
 * shows. A row whose page is gone or in the Recycle Bin, or a Terms Page with no checkout page,
 * writes nothing. A setting that points at another page of the site by now
 * (set since the plan was made) keeps it, and its item says so. The items
 * of the writes come first, in their order. Pure but for lang().
 *
 * @param array    $set   pg_site_legal_set_clean()
 * @param string[] $later the later rows' keys
 * @param array    $site  pages (id => name, the rows' pages), kvkk_column
 *                        (bool), kvkk_on (the notice switch), checkout
 *                        (table, id, or null), now (kvkk and terms: the
 *                        name of the page the setting points at now, ''
 *                        for none or the row's own)
 * @return array writes (SQL), items (key, label, line, tone)
 */
function pg_site_legal_settings_plan($set, $later, $site)
{
    $names = pg_site_legal_names();
    $pages = (isset($site['pages']) && is_array($site['pages'])) ? $site['pages'] : array();
    $out = array('writes' => array(), 'items' => array());
    $kept = array();

    foreach ($set as $r) {
        $now = isset($site['now'][$r['key']]) ? (string) $site['now'][$r['key']] : '';
        $page = isset($pages[$r['page']]) ? (string) $pages[$r['page']] : '';

        if ($page === '') {
            continue;
        }

        if ($now !== '') {
            $kept[] = array('key' => $r['key'], 'label' => ($r['key'] === 'kvkk') ? lang('KVKK Notice Page') : lang('Terms Page'),
                'line' => lang(array('string' => 'Another page was chosen in the meantime, so {var:1} is kept.', 'vars' => array('/' . $now))), 'tone' => 'warning');
            continue;
        }

        if ($r['key'] === 'kvkk') {
            if (empty($site['kvkk_column'])) {
                continue;
            }

            $on = !empty($site['kvkk_on']);
            $out['writes'][] = "UPDATE config SET ecommerce_kvkk_page_id = '" . (int) $r['page'] . "', last_modified_timestamp = UNIX_TIMESTAMP()";
            $out['items'][] = array('key' => 'kvkk', 'label' => lang('KVKK Notice Page'), 'line' => $on ? '/' . $page
                : lang('Switch on "Show the KVKK notice" in Settings, Visitors and privacy, to show it at checkout and sign-up.'), 'tone' => $on ? '' : 'warning');
            continue;
        }

        $checkout = isset($site['checkout']) ? $site['checkout'] : null;

        if (!is_array($checkout) || !in_array($checkout['table'], array('express_order_pages', 'order_preview_pages'), true)) {
            continue;
        }

        $out['writes'][] = "UPDATE " . $checkout['table'] . " SET terms_page_id = '" . (int) $r['page'] . "' WHERE page_id = '" . (int) $checkout['id'] . "'";
        $out['items'][] = array('key' => 'terms', 'label' => lang('Terms Page'), 'line' => '/' . $page, 'tone' => '');
    }

    $out['items'] = array_merge($out['items'], $kept);

    foreach ($later as $key) {
        if (isset($names[$key])) {
            $out['items'][] = array('key' => 'later_' . $key, 'label' => $names[$key], 'line' => lang('Left for later: the set-up card on the dashboard keeps it.'), 'tone' => 'warning');
        }
    }

    return $out;
}

/**
 * The legal settings a run's plan asked for, written after the save that
 * gave the pages their ids (pg_site_legal_settings_plan()), and the later
 * rows kept in the launch journey's row for the set-up card.
 *
 * @param array    $set   pg_site_legal_set_clean()
 * @param string[] $later the later rows' keys
 * @return array the items written
 */
function pg_site_legal_settings_setup($set, $later)
{
    $live = function ($id) {
        return ($id > 0 && !pg_recycle_page_binned($id)) ? (string) get_page_name($id) : '';
    };
    $site = array('pages' => array(), 'checkout' => null, 'now' => array(),
        'kvkk_column' => pg_schema_has('config', 'ecommerce_kvkk_page_id'),
        'kvkk_on' => function_exists('pg_legal_kvkk_enabled') && pg_legal_kvkk_enabled());

    foreach ($set as $r) {
        $site['pages'][$r['page']] = $live($r['page']);
        $now = ($r['key'] === 'kvkk' && defined('ECOMMERCE_KVKK_PAGE_ID')) ? (int) ECOMMERCE_KVKK_PAGE_ID : 0;

        if ($r['key'] === 'terms' && $site['pages'][$r['page']] !== '') {
            $site['checkout'] = pg_site_legal_checkout_page($r['on']);
            $now = $site['checkout'] ? (int) db_value("SELECT terms_page_id FROM " . $site['checkout']['table'] . " WHERE page_id = '" . (int) $site['checkout']['id'] . "'") : 0;
        }

        $site['now'][$r['key']] = ($now === (int) $r['page']) ? '' : $live($now);
    }

    $plan = pg_site_legal_settings_plan($set, $later, $site);
    $items = array();

    foreach ($plan['writes'] as $i => $sql) {
        if (db($sql) !== false) {
            $items[] = $plan['items'][$i];
        }
    }

    if ($later && function_exists('pg_launch_journey_row_change')) {
        pg_launch_journey_row_change(function ($json) use ($later) {
            return pg_site_legal_later_stored($json, $later);
        });
    }

    return array_merge($items, array_slice($plan['items'], count($plan['writes'])));
}

/**
 * The checkout page a Terms Page is written to: the kit's own (an express
 * order page whose row is added if its first draw has not come yet), else
 * the first checkout page on the site (express order, then order preview).
 *
 * @param int $on the kit's checkout page, 0 for none
 * @return array|null table, id
 */
function pg_site_legal_checkout_page($on)
{
    $on = (int) $on;

    if ($on > 0 && (string) get_page_name($on) !== '' && !pg_recycle_page_binned($on)) {
        if ((int) db_value("SELECT COUNT(*) FROM order_preview_pages WHERE page_id = '" . $on . "'")) {
            return array('table' => 'order_preview_pages', 'id' => $on);
        }

        $offline = (defined('ECOMMERCE_OFFLINE_PAYMENT') && ECOMMERCE_OFFLINE_PAYMENT == true) ? 1 : 0;
        pg_express_order_page_row_add($on, array(), $offline);

        return (int) db_value("SELECT COUNT(*) FROM express_order_pages WHERE page_id = '" . $on . "'") ? array('table' => 'express_order_pages', 'id' => $on) : null;
    }

    foreach (array('express_order_pages', 'order_preview_pages') as $table) {
        $id = (int) db_value(pg_site_legal_checkout_sql($table, false, pg_recycle_bin_folder_ids()));

        if ($id > 0) {
            return array('table' => $table, 'id' => $id);
        }
    }

    return null;
}
