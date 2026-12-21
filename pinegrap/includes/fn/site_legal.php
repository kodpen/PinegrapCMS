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

// Site pages the "It is at" picker lists at most.
define('PG_SITE_LEGAL_PICK', 500);

/**
 * The legal items in the order the plan screen lists them. 'for' is 'data'
 * (a site that collects personal data) or 'shop'; 'page' is false for a
 * setting with no page of its own (the legal documents switch); 'words'
 * are folded address parts a site page's name is recognised by; 'setting'
 * names the setting that points at the page (the KVKK page, the checkout's
 * Terms Page): such a row is found only through that setting, and a page
 * recognised by its name is offered as the answer. Pure.
 *
 * @return array key => for, page, setting, words
 */
function pg_site_legal_items()
{
    return array(
        'kvkk'          => array('for' => 'data', 'page' => true, 'setting' => 'kvkk', 'words' => array('kvkk', 'aydinlatma', 'personal-data')),
        'privacy'       => array('for' => 'data', 'page' => true, 'setting' => '', 'words' => array('privacy', 'gizlilik')),
        'cookies'       => array('for' => 'data', 'page' => true, 'setting' => '', 'words' => array('cookie', 'cerez')),
        'documents'     => array('for' => 'shop', 'page' => false, 'setting' => 'documents', 'words' => array()),
        'returns'       => array('for' => 'shop', 'page' => true, 'setting' => '', 'words' => array('iade', 'cayma', 'return', 'withdrawal', 'refund')),
        'terms'         => array('for' => 'shop', 'page' => true, 'setting' => 'terms', 'words' => array('terms', 'kosullar', 'satis-sozlesmesi')),
        'seller'        => array('for' => 'shop', 'page' => true, 'setting' => '', 'words' => array('satici', 'seller', 'kunye', 'imprint', 'sirket-bilgileri', 'company-information')),
        'accessibility' => array('for' => 'shop', 'page' => true, 'setting' => '', 'words' => array('erisilebilirlik', 'accessibility')),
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
 * The first site page recognised as an item by a word of its name folded
 * as an address; 0 for none. Pure.
 *
 * @param array $words the item's words
 * @param array $pages page id => page name
 * @return int
 */
function pg_site_legal_match($words, $pages)
{
    foreach ($pages as $id => $name) {
        $folded = pg_site_plan_address($name);
        foreach ($words as $word) {
            if ($word !== '' && strpos($folded, $word) !== false) {
                return (int) $id;
            }
        }
    }

    return 0;
}

/**
 * The legal rows of the plan screen. Each row: key, name, status ('found',
 * 'missing' or 'none' for not needed), page (id and name of the page found,
 * null otherwise), suggest (a page recognised by its name for a row found
 * only through a setting, 0 for none) and the answers a missing row may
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

            if ($item['setting'] === 'documents') {
                $row['status'] = !empty($site['documents']) ? 'found' : 'missing';
            } elseif ($item['setting'] !== '') {
                $id = isset($site[$item['setting']]) ? (int) $site[$item['setting']] : 0;
                $found = isset($pages[$id]) ? $id : 0;
                $row['suggest'] = $found ? 0 : pg_site_legal_match($item['words'], $pages);
            } else {
                $found = pg_site_legal_match($item['words'], $pages);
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
 * What the site holds for the check: its pages by id (name order, at most
 * PG_SITE_LEGAL_PICK), the KVKK notice page, the first checkout page's
 * Terms Page (express order, then order preview) and the legal documents
 * switch.
 *
 * @return array pages, kvkk, terms, documents
 */
function pg_site_legal_site()
{
    $pages = array();

    foreach ((array) db_items("SELECT page_id, page_name FROM page WHERE page_name <> '' ORDER BY page_name LIMIT " . PG_SITE_LEGAL_PICK) as $row) {
        $pages[(int) $row['page_id']] = (string) $row['page_name'];
    }

    $terms = 0;

    foreach (array('express_order_pages', 'order_preview_pages') as $table) {
        $terms = $terms ?: (int) db_value("SELECT terms_page_id FROM $table WHERE terms_page_id > 0 ORDER BY page_id LIMIT 1");
    }

    return array(
        'pages'     => $pages,
        'kvkk'      => defined('ECOMMERCE_KVKK_PAGE_ID') ? (int) ECOMMERCE_KVKK_PAGE_ID : 0,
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
 * "Switch it on"), "It is at…" with its page, or "Later". A found row,
 * an unknown key or answer and a second row of a key are dropped. Pure
 * but for the address fold of site_plan.php.
 *
 * @param mixed $legal the plan's rows
 * @return array key => answer (make, page, later), page (int), name, address
 */
function pg_site_legal_plan($legal)
{
    $items = pg_site_legal_items();
    $max = function_exists('pg_site_plan_limits') ? pg_site_plan_limits()['address'] : 60;
    $out = array();

    foreach (is_array($legal) ? $legal : array() as $r) {
        $key = (is_array($r) && isset($r['key']) && is_string($r['key'])) ? $r['key'] : '';

        if (!isset($items[$key]) || isset($out[$key]) || !isset($r['status']) || $r['status'] !== 'missing') {
            continue;
        }

        $answer = (isset($r['answer']) && is_string($r['answer'])) ? $r['answer'] : '';
        $row = array('answer' => $answer, 'page' => 0, 'name' => '', 'address' => '');

        if ($answer === 'page') {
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
