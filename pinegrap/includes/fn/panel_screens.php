<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The screens the panel search box offers as chips and the gates that offer
 * them to a viewer (the main menu's rules). The search box
 * (includes/panel/search.php) draws its chips from them; the guide's panel
 * topic (includes/fn/agent_guide_panel.php) lists the same screens to an AI
 * agent working in the viewer's browser. The names of the main menu itself,
 * read from the menu as it is drawn for the viewer, are added to the search
 * box's list here too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The chip gates of a viewer, from a user array in validate_user()'s shape:
// pg_panel_search_chip_gates() over the viewer's rights, the ones that need
// a query read once and only for role 3, plus content_review (the Content
// review screen is set up and the viewer opens folders). The search box and
// the guide's panel topic (includes/fn/agent_guide_panel.php) read it. A
// user with no role opens nothing, not even the help: read as a number, a
// missing role would be 0, the administrator's.
function pg_panel_search_viewer_gates($user)
{
    if (!is_numeric($user['role'] ?? null)) {
        return array_fill_keys(array_keys(pg_panel_search_chip_gates(array())), false) + array('content_review' => false);
    }

    $role = (int) $user['role'];

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_area.php');

    $gate = pg_panel_search_chip_gates(array(
        'role'                     => $role,
        'create_pages'             => !empty($user['create_pages']),
        'manage_visitors'          => ($user['manage_visitors'] == true),
        'manage_forms'             => ($user['manage_forms'] == true),
        'manage_emails'            => ($user['manage_emails'] == true),
        // The rules of USER_MANAGE_ECOMMERCE(_REPORTS) in initialize_user().
        'manage_ecommerce'         => ($user['manage_ecommerce'] == 'yes'),
        'manage_ecommerce_reports' => !empty($user['manage_ecommerce_reports']),
        'folder_edit'              => ($role == 3) && no_acl_check($user['id']),
        'contact_group'            => ($role == 3) && validate_contacts_access($user, true),
        'calendar'                 => ($role == 3) && validate_calendars_access($user, true),
        'ad_region'                => ($role == 3) && (ADS === true) && (count(get_items_user_can_edit('ad_regions', $user['id'])) > 0),
        'ecommerce_module'         => (ECOMMERCE === true),
        'orders_open'              => (($role < 3) || ($user['manage_ecommerce'] == 'yes')) && pg_shop_part_open('orders'),
        'calendars_module'         => (CALENDARS === true),
        'forms_module'             => (FORMS === true),
        'ads_module'               => (ADS === true),
        'shipping_module'          => defined('ECOMMERCE_SHIPPING') && (ECOMMERCE_SHIPPING == true),
        'dynamic_regions_module'   => defined('DYNAMIC_REGIONS') && (DYNAMIC_REGIONS == true),
        'not_found_log_ready'      => ($role < 3) && pg_not_found_log_ready(),
        'imports_ready'            => ($role < 3) && pg_schema_has('imports'),
        'courses_on'               => ($role < 3) && function_exists('pg_course_switch_on') && pg_course_ready() && pg_course_switch_on(),
        'pick_waves_ready'         => (ECOMMERCE === true) && pg_pick_waves_ready(),
        'volunteers'               => ($role < 3) ? pg_volunteer_ready() : pg_volunteer_coordinator((int) $user['id']),
        'flows'                    => pg_flows_user_may($user),
        'data_tables'              => pg_data_user_may($user),
        'incoming_mail'            => pg_messages_mail_visible($user),
    ));

    $gate['content_review'] = $gate['folders'] && function_exists('pg_content_review_ready') && pg_content_review_ready();

    return $gate;
}

// The screens the search box offers as chips, in the order it lists them.
// Each: gate (the pg_panel_search_viewer_gates() flag that offers it), group
// (its main-menu section), label (English, a lang() key; with noun, the
// "Create {var:1}" label takes that noun), icon, url (under the software
// folder, or a "#" fragment for a dialog of the header), keys, and
// after_settings for the chips listed after the settings ones. The guide's
// panel topic (includes/fn/agent_guide_panel.php) reads the same list and,
// held to its bytes, leaves the rows marked more to the search box.
function pg_panel_search_screens()
{
    $rows = array(
        array('folders', 'Pages', 'Pages', 'bi-file-earmark-text', 'view_pages.php', array('sayfa', 'sayfalar', 'page', 'pages', 'say')),
        array('add_page', 'Pages', 'Create {var:1}', 'bi-file-earmark-plus', 'add_page.php', array('sayfa ekle', 'sayfa olustur', 'page add', 'yeni sayfa', 'add page', 'create page', 'sayfaekle'), 'Page'),
        array('folders', 'Pages', 'File Manager', 'bi-folder2', 'view_folders.php', array('klasor', 'klasör', 'folder', 'fol', 'kla', 'dosya', 'yonetici', 'file', 'manager')),
        array('folders', 'Pages', 'Page Design Studio', 'bi-magic', 'view_system_styles.php', array('sayfa tasarim', 'studyo', 'stüdyo', 'tasarimlar', 'tasarım', 'studio', 'designs', 'design template', 'sablon', 'şablon', 'page editor', 'visual editor', 'visual page editor', 'visual designer', 'gorsel tasarim'), 'more' => true),
        array('manage', 'Pages', 'Translations', 'bi-translate', 'translations.php', array('ceviri', 'çeviri', 'ceviriler', 'cevir', 'translate', 'translation', 'translated'), 'more' => true),
        array('imports', 'Pages', 'Import from another platform', 'bi-box-arrow-in-down', 'import.php', array('ice aktar', 'içe aktar', 'wordpress', 'woocommerce', 'shopify', 'import', 'tasima', 'taşıma', 'migrate'), 'more' => true),
        array('courses', 'Pages', 'Courses', 'bi-mortarboard', 'view_courses.php', array('kurs', 'kurslar', 'egitim', 'eğitim', 'course', 'lesson', 'ders'), 'more' => true),
        array('flows', 'Automation', 'Automation flows', 'bi-diagram-3', 'workspace_flows.php', array('akis', 'akış', 'akislar', 'otomasyon', 'automation', 'flow', 'workspace flows', 'workflow'), 'more' => true),
        array('data_tables', 'Automation', 'Data tables', 'bi-table', 'workspace_wtables.php', array('veri tablo', 'tablo', 'tablolar', 'table', 'data table', 'workflow table'), 'more' => true),
        array('manage', 'Pages', 'Short Links', 'bi-link-45deg', 'view_short_links.php', array('kisa link', 'kisa', 'short', 'link', 'kis')),
        array('not_found_log', 'Pages', '404 Log', 'bi-sign-dead-end', 'view_not_found_log.php', array('404', 'bulunamadi', 'bulunamayan', 'not found', 'kirik link', 'broken link', 'yonlendirme', 'redirect')),
        array('manage', 'Pages', 'Search and audits', 'bi-activity', 'search_audits.php', array('arama dizini', 'dizin', 'search index', 'index', 'denetim', 'audit', 'seo', 'tarama', 'yapi', 'structure')),
        array('manage', 'Pages', 'Accessibility report', 'bi-universal-access', 'view_accessibility.php', array('erisilebilirlik', 'erişilebilirlik', 'accessibility', 'a11y', 'wcag', 'engelli')),
        array('content_review', 'Pages', 'Content review', 'bi-calendar-check', 'view_content_review.php', array('icerik', 'içerik', 'gozden gecir', 'gözden geçir', 'content review', 'review', 'eskimis', 'overdue', 'gecikmis')),
        array('folders', 'Pages', 'Comments', 'bi-chat-dots', 'view_comments.php', array('yorum', 'comment', 'com', 'yor')),
        array('manage', 'Pages', 'Auto Dialogs', 'bi-chat-square-text', 'view_auto_dialogs.php', array('dialog', 'auto', 'oto', 'diy')),
        array('folders', 'Files', 'Files', 'bi-folder2-open', 'view_folders.php?view=files', array('dosya', 'dosyalar', 'file', 'files', 'fil', 'dos')),
        array('folders', 'Files', 'Add File', 'bi-file-earmark-arrow-up', 'view_folders.php?view=files&upload=1', array('dosya yukle', 'dosya ekle', 'upload', 'add file', 'yukle')),
        array('orders', 'Store', 'Orders', 'bi-receipt', 'view_orders.php', array('siparis', 'siparisler', 'order', 'orders', 'ord', 'sip')),
        array('ecommerce', 'Store', 'Returns', 'bi-arrow-return-left', 'view_returns.php', array('iade', 'iadeler', 'return', 'returns', 'customer return', 'refund', 'rma'), 'more' => true),
        array('ecommerce', 'Store', 'Delivery problems', 'bi-truck', 'view_delivery_problems.php', array('teslimat', 'teslimat sorun', 'delivery', 'delivery problem', 'late parcel', 'geciken'), 'more' => true),
        array('pick_waves', 'Store', 'Pick waves', 'bi-basket2', 'view_pick_waves.php', array('toplama', 'toplama dalga', 'pick', 'picking', 'paketleme'), 'more' => true),
        array('ecommerce', 'Store', 'Cart quotes', 'bi-cart3', 'view_cart_quotes.php', array('sepet teklif', 'fiyat teklif', 'quote', 'quotes', 'cart quote'), 'more' => true),
        array('ecommerce', 'Store', 'Subscriptions', 'bi-arrow-repeat', 'view_subscriptions.php', array('abone', 'abonelik', 'abonelikler', 'subscription', 'recurring'), 'more' => true),
        array('ecommerce', 'Store', 'Products', 'bi-box-seam', 'view_products.php', array('urun', 'urunler', 'product', 'products', 'pro', 'uru')),
        array('ecommerce', 'Store', 'Create {var:1}', 'bi-box-seam', 'add_product.php', array('urun ekle', 'urun olustur', 'add product', 'create product', 'yeni urun', 'urunek'), 'Product'),
        array('ecommerce', 'Store', 'Supplier feeds', 'bi-cloud-download', 'view_supplier_feeds.php', array('tedarikci', 'tedarikçi', 'xml', 'supplier', 'feed', 'besleme', 'stok senkron', 'bayi')),
        array('ecommerce', 'Store', 'Product Groups', 'bi-boxes', 'view_product_groups.php', array('urun grubu', 'grup', 'product group', 'group', 'gru')),
        array('ecommerce', 'Store', 'Add Product Group', 'bi-boxes', 'add_product_group.php', array('grup ekle', 'add group', 'yeni grup', 'grupekle')),
        array('ecommerce', 'Store', 'Offers', 'bi-percent', 'view_offers.php', array('teklif', 'teklifler', 'indirim', 'offer', 'offers', 'off', 'tek', 'ind')),
        array('ecommerce', 'Store', 'Add Offer', 'bi-percent', 'add_offer.php', array('teklif ekle', 'add offer', 'indirim ekle', 'teklifekle')),
        array('ecommerce', 'Store', 'Gift Cards', 'bi-gift', 'view_gift_cards.php', array('hediye', 'gift', 'kart', 'giftcard', 'hed')),
        array('shipping', 'Store', 'Shipping Methods', 'bi-truck', 'view_shipping_methods.php', array('nakliye', 'kargo', 'shipping', 'gonder', 'gönderim', 'kar')),
        array('ecommerce', 'Store', 'Currencies', 'bi-currency-exchange', 'view_currencies.php', array('para', 'doviz', 'döviz', 'currency', 'cur', 'par', 'döv')),
        array('ecommerce', 'Store', 'Markets', 'bi-globe-americas', 'view_markets.php', array('pazar', 'pazarlar', 'market', 'markets', 'ulke fiyat', 'yurt disi', 'yurt dışı', 'mar')),
        array('ecommerce', 'Store', 'Countries', 'bi-globe2', 'view_countries.php', array('ulke', 'ülke', 'country', 'countries', 'ulk')),
        array('ecommerce', 'Store', 'Tax Zones', 'bi-receipt-cutoff', 'view_tax_zones.php', array('vergi', 'kdv', 'tax', 'ver')),
        array('ecommerce', 'Store', 'Tax Report', 'bi-percent', 'tax_report.php', array('vergi raporu', 'vergi rapor', 'tax report', 'sales tax', 'satis vergisi', 'satış vergisi', 'gst', 'qst', 'hst', 'pst')),
        array('ecommerce', 'Store', 'One-Stop Shop Report', 'bi-globe-europe-africa', 'oss_report.php', array('oss', 'tek durak', 'kdv beyan', 'vat return', 'one-stop', 'ab kdv', 'eu vat')),
        array('shipping', 'Store', 'Shipping Zones', 'bi-map', 'view_zones.php', array('nakliye bolge', 'nakliye bölge', 'kargo bolge', 'bolge', 'bölge', 'shipping zone', 'zone', 'zon', 'böl')),
        array('ecommerce', 'Store', 'States/Provinces', 'bi-geo-alt', 'view_states.php', array('iller', 'eyalet', 'eyaletler', 'sehir', 'şehir', 'state', 'province', 'seh')),
        // A right of its own: a role 3 user may hold it without manage_ecommerce.
        array('order_reports', 'Store', 'Order Reports', 'bi-bar-chart', 'view_order_reports.php', array('siparis rapor', 'order report', 'rapor sip', 'raporord')),
        array('order_reports', 'Store', 'Customers Report', 'bi-people', 'view_customer_report.php', array('musteri rapor', 'müşteri rapor', 'customer report', 'customers report'), 'more' => true),
        array('visitors', 'Visitors', 'Visitors', 'bi-speedometer', 'visitors.php', array('ziyaretci', 'ziyaretçi', 'visitors', 'genel bakis', 'overview', 'trafik', 'traffic', 'kaynak', 'kanal')),
        array('visitors', 'Visitors', 'Visitor Reports', 'bi-people', 'view_visitor_reports.php', array('ziyaretci', 'ziyaretçi', 'visitor', 'visit', 'zia', 'rap')),
        array('visitors', 'Visitors', 'Visitor Report', 'bi-graph-up', 'view_visitor_report.php', array('ziyaret rapor', 'visitor report', 'rapor ziy', 'ziyrapor')),
        array('visitors', 'Visitors', 'Google Search Console', 'bi-google', 'search_console.php', array('search console', 'arama konsolu', 'google arama', 'gsc', 'site haritasi', 'sitemap', 'tiklama', 'gosterim')),
        array('visitors', 'Visitors', 'Page Speed', 'bi-speedometer2', 'visitors.php?tab=experience#speed', array('sayfa hizi', 'page speed', 'web vitals', 'lcp', 'inp', 'cls', 'hiz')),
        array('visitors', 'Visitors', 'AI Visibility', 'bi-robot', 'visitors.php?tab=search#ai', array('yapay zeka', 'ai visibility', 'ai gorunurluk', 'chatgpt', 'llms', 'bot')),
        array('contacts', 'Contacts', 'Contacts', 'bi-people', 'view_contacts.php', array('kisi', 'kişi', 'contact', 'rehber', 'con', 'kis', 'reh')),
        array('contacts', 'Contacts', 'Add Contact', 'bi-person-plus', 'add_contact.php', array('kisi ekle', 'add contact', 'yeni kisi', 'kisieki')),
        array('contacts', 'Contacts', 'Contact Groups', 'bi-people-fill', 'view_contact_groups.php', array('grup kisi', 'contact group', 'kisigrup')),
        array('volunteers', 'Contacts', 'Volunteers', 'bi-person-heart', 'view_volunteer_programmes.php', array('gonullu', 'gönüllü', 'volunteer'), 'more' => true),
        array('manage', 'Contacts', 'Personal data export', 'bi-person-down', 'privacy_export.php', array('kisisel veri', 'kişisel veri', 'kvkk', 'gdpr', 'personal data', 'data export'), 'more' => true),
        array('manage', 'Contacts', 'Personal data erasure', 'bi-person-x', 'privacy_erase.php', array('kisisel veri', 'kişisel veri', 'kvkk', 'gdpr', 'personal data', 'erase', 'unutulma'), 'more' => true),
        array('manage', 'Contacts', 'Privacy centre', 'bi-shield-lock', 'privacy_centre.php', array('gizlilik', 'gizlilik merkezi', 'privacy', 'privacy center', 'kvkk', 'gdpr'), 'more' => true),
        array('users', 'Users', 'Users', 'bi-person-gear', 'view_users.php', array('kullanici', 'kullanıcı', 'user', 'usr', 'kul')),
        array('users', 'Users', 'Add User', 'bi-person-plus', 'add_user.php', array('kullanici ekle', 'add user', 'yeni kullanici', 'kullanicieki')),
        array('campaigns', 'Email', 'Email Campaigns', 'bi-megaphone', 'view_email_campaigns.php', array('kampanya', 'mail', 'email', 'campaign', 'kamp')),
        array('campaigns', 'Email', 'Add Email Campaign', 'bi-megaphone', 'add_email_campaign.php', array('kampanya ekle', 'add campaign', 'kampanyaekle')),
        array('incoming_mail', 'Email', 'Incoming e-mail', 'bi-envelope', 'messages_mail.php', array('gelen', 'gelen e-posta', 'incoming', 'incoming mail', 'incoming email', 'inbox', 'mailbox'), 'more' => true),
        array('campaigns', 'Email', 'Automatic sends', 'bi-diagram-3', 'messages_automatic.php', array('otomatik gonderim', 'otomatik gönderim', 'automatic send', 'automatic email'), 'more' => true),
        array('campaigns', 'Email', 'Templates', 'bi-card-text', 'messages_templates.php', array('mesaj sablon', 'mesaj şablon', 'sablon', 'şablon', 'message template', 'email template', 'e-mail template'), 'more' => true),
        array('campaigns', 'Email', 'Sends', 'bi-send', 'messages_sends.php', array('gonderimler', 'gönderimler', 'send', 'sent'), 'more' => true),
        array('manage', 'Email', 'Surveys', 'bi-emoji-smile', 'messages_surveys.php', array('anket', 'anketler', 'survey', 'nps'), 'more' => true),
        array('manage', 'Email', 'Channels', 'bi-broadcast', 'messages_channels.php', array('kanal', 'kanallar', 'channel', 'sms', 'whatsapp', 'bildirim'), 'more' => true),
        array('calendars', 'Calendars', 'Calendars', 'bi-calendar3', 'view_calendars.php', array('takvim', 'calendar', 'tak', 'cal')),
        array('forms', 'Forms', 'Submitted Forms', 'bi-ui-checks', 'view_submitted_forms.php', array('form', 'gonderilen', 'submitted', 'frm', 'gon')),
        array('forms', 'Forms', 'Application programmes', 'bi-clipboard-check', 'view_application_programs.php', array('basvuru', 'başvuru', 'program', 'application programme', 'application program'), 'more' => true),
        array('menus', 'Menus', 'Menus', 'bi-menu-button', 'view_menus.php', array('menu', 'men')),
        array('ads', 'Ads', 'Ads', 'bi-badge-ad', 'view_ads.php', array('reklam', 'ad', 'ads', 'rek')),
        array('design', 'Design', 'Experiments', 'bi-bar-chart-line', 'experiments.php', array('deney', 'deneyler', 'ab test', 'a/b', 'experiment', 'experiments', 'varyant', 'variant')),
        array('design', 'Design', 'Bundles', 'bi-collection', 'page_bundles.php', array('surum paketi', 'yayin paketi', 'release bundle', 'page bundle'), 'more' => true),
        array('design', 'Design', 'Page Styles', 'bi-window', 'view_styles.php', array('stil', 'stiller', 'style', 'styles', 'stl')),
        array('design', 'Design', 'Create {var:1}', 'bi-window-plus', 'add_custom_style.php', array('stil ekle', 'stil olustur', 'add style', 'create style', 'yeni stil', 'stilekle'), 'Page Style'),
        array('design', 'Design', 'Themes', 'bi-palette', 'view_themes.php', array('tema', 'theme', 'them', 'tem')),
        array('design', 'Design', 'Design Files', 'bi-filetype-css', 'view_design_files.php', array('tasarim dosya', 'design file', 'css', 'js', 'des', 'tas')),
        array('design', 'Design', 'Common Regions', 'bi-columns-gap', 'view_regions.php?filter=all_common_regions', array('ortak bolge', 'common region', 'region', 'reg', 'ort', 'common', 'bol')),
        array('design', 'Design', 'Login Regions', 'bi-shield-lock', 'view_regions.php?filter=all_login_regions', array('giris bolge', 'login region', 'logi', 'gir')),
        array('design', 'Design', 'Designer Regions', 'bi-code-square', 'view_regions.php?filter=all_designer_regions', array('tasarim bolge', 'designer region', 'desi')),
        array('design', 'Design', 'Find & Replace', 'bi-search', 'find_and_replace.php', array('bul degistir', 'find replace', 'degistir', 'bul')),
        // view_regions.php lists dynamic regions for administrators only.
        array('dynamic_regions', 'Design', 'Dynamic Regions', 'bi-arrow-repeat', 'view_regions.php?filter=all_dynamic_regions', array('dinamik bolge', 'dynamic region', 'dyna', 'din')),
        // The keyboard shortcuts are a dialog of the header: the search box
        // (assets/js/pg_panel_search.js) opens it for the fragment, as the ?
        // key does.
        array('help', 'Help', 'Keyboard Shortcuts', 'bi-keyboard', '#keyboard-shortcuts', array('klavye', 'kisayol', 'kısayol', 'keyboard', 'shortcut', 'tus', 'tuş')),
    );

    $screens = array();

    foreach ($rows as $row) {
        $screens[] = array(
            'gate'           => $row[0],
            'group'          => $row[1],
            'label'          => $row[2],
            'icon'           => $row[3],
            'url'            => $row[4],
            'keys'           => $row[5],
            'noun'           => isset($row[6]) ? $row[6] : '',
            'more'           => !empty($row['more']),
            'after_settings' => in_array($row[1], array('Design', 'Help'), true),
        );
    }

    return $screens;
}

// The label a screen goes by in English, as pg_panel_search_screens() holds
// it with its noun filled in.
function pg_panel_search_screen_label($screen)
{
    return ($screen['noun'] === '') ? $screen['label'] : str_replace('{var:1}', $screen['noun'], $screen['label']);
}

// One screen of pg_panel_search_screens() as the chip the search box
// answers with: its label in the panel's language and its full address.
function pg_panel_search_screen_action($screen, $base_url)
{
    $label = ($screen['noun'] === '') ? lang($screen['label']) : lang(array('string' => $screen['label'], 'vars' => lang($screen['noun'])));

    return array(
        'label' => $label,
        'icon'  => $screen['icon'],
        'url'   => (substr($screen['url'], 0, 1) === '#') ? $screen['url'] : $base_url . '/' . $screen['url'],
        'keys'  => $screen['keys'],
    );
}


// Which chips of the panel search box the viewer gets: each one under the
// rule of the main-menu entry that opens the same screen (output_menu() in
// includes/fn/output.php), so a chip never ends on "Access denied" and
// none is missing for someone the screen lets in. $rights holds the role,
// the user's rights, the rights that need a query (folder_edit: an edit
// folder, contact_group, calendar, ad_region), the module switches (the
// shipping switch among them) and
// whether the 404 log table is there.
function pg_panel_search_chip_gates($rights)
{
    $r = array_merge(array(
        'role' => 3, 'create_pages' => false, 'manage_visitors' => false,
        'manage_forms' => false, 'manage_emails' => false, 'manage_ecommerce' => false,
        'manage_ecommerce_reports' => false, 'folder_edit' => false, 'contact_group' => false,
        'calendar' => false, 'ad_region' => false, 'ecommerce_module' => false, 'orders_open' => false,
        'calendars_module' => false, 'forms_module' => false, 'ads_module' => false,
        'shipping_module' => false, 'dynamic_regions_module' => false, 'not_found_log_ready' => false,
        'imports_ready' => false, 'courses_on' => false, 'pick_waves_ready' => false,
        'volunteers' => false, 'flows' => false, 'data_tables' => false, 'incoming_mail' => false,
    ), (array) $rights);

    $role = (int) $r['role'];
    $below_user = ($role < 3);
    // validate_area_access('user') lets a role 3 user in with an edit folder.
    $folders = $below_user || $r['folder_edit'];

    return array(
        'folders'         => $folders,
        // add_page.php also asks a role 3 user for create_pages.
        'add_page'        => $folders && ($below_user || $r['create_pages']),
        'manage'          => $below_user,
        'not_found_log'   => $below_user && $r['not_found_log_ready'],
        'ecommerce'       => $r['ecommerce_module'] && ($below_user || $r['manage_ecommerce']),
        // The orders alone stay open while the shop is off and holds some.
        'orders'          => ($r['ecommerce_module'] || $r['orders_open']) && ($below_user || $r['manage_ecommerce']),
        // The menu lists Shipping Methods and Shipping Zones only while
        // shipping is on (ECOMMERCE_SHIPPING).
        'shipping'        => $r['ecommerce_module'] && $r['shipping_module'] && ($below_user || $r['manage_ecommerce']),
        'order_reports'   => $r['ecommerce_module'] && ($below_user || $r['manage_ecommerce_reports']),
        'visitors'        => $below_user || $r['manage_visitors'],
        'contacts'        => $below_user || $r['contact_group'],
        'users'           => $below_user,
        'campaigns'       => $below_user || $r['manage_emails'],
        'calendars'       => $r['calendars_module'] && ($below_user || $r['calendar']),
        'forms'           => $r['forms_module'] && ($below_user || $r['manage_forms']),
        'ads'             => $r['ads_module'] && ($below_user || $r['ad_region']),
        'menus'           => ($role < 2),
        'design'          => ($role < 2),
        'dynamic_regions' => ($role < 1) && $r['dynamic_regions_module'],
        'imports'         => $below_user && $r['imports_ready'],
        'courses'         => $below_user && $r['courses_on'],
        'pick_waves'      => $r['ecommerce_module'] && $r['pick_waves_ready'] && ($below_user || $r['manage_ecommerce']),
        // The menu rows' own checks, which read more than the role.
        'volunteers'      => (bool) $r['volunteers'],
        'flows'           => (bool) $r['flows'],
        'data_tables'     => (bool) $r['data_tables'],
        'incoming_mail'   => (bool) $r['incoming_mail'],
        'help'            => true,
    );
}

// The links of the main menu as output_menu() draws it: each row, then each
// entry of the panels. Each: name (its data-pg-menu-label, "Orders", or else
// what it shows), shown (the words the menu shows, "All Orders", without its
// count or its "(opens in a new tab)"), row (the name of the row whose panel holds
// it, '' for a row itself), url, icon (its Bootstrap icon, '' when it is
// drawn otherwise) and asks (the menu puts a question before it follows the
// link). An entry that only opens a second panel (Other) is no screen and is
// left out; that panel's entries count to the row it belongs to.
function pg_panel_menu_entries($menu)
{
    $entries = array();
    $rows = array();
    $parts = preg_split('/(?=<div id="menu_panel_)/', (string) $menu);

    foreach ($parts as $place => $part) {
        $row = '';

        if (($place > 0) && preg_match('/^<div id="menu_panel_(\d+)/', $part, $panel)) {
            $row = isset($rows[$panel[1]]) ? $rows[$panel[1]] : '';
        }

        preg_match_all('/<a\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>(.*?)<\/a>/s', $part, $links, PREG_SET_ORDER);

        foreach ($links as $link) {
            $attributes = array();
            preg_match_all('/([a-z][a-z0-9-]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'))?/i', $link[1], $pairs, PREG_SET_ORDER);

            foreach ($pairs as $pair) {
                $attributes[strtolower($pair[1])] = html_entity_decode(isset($pair[3]) ? $pair[3] : (isset($pair[2]) ? $pair[2] : ''), ENT_QUOTES, 'UTF-8');
            }

            $url = isset($attributes['href']) ? $attributes['href'] : '';

            if (($url === '') || (($place > 0) && isset($attributes['data-pg-menu-panel']))) {
                continue;
            }

            // The drawing goes first (the Calendars row writes the day in
            // it); a count and the words for a screen reader follow the name.
            $shown = preg_replace('/<svg\b.*?<\/svg>/s', '', $link[2]);
            $shown = preg_split('/<span class=["\'](?:pg-menu-badge|pg-menu-live|pg-menu-hint|visually-hidden)\b/', $shown);
            $shown = html_entity_decode(strip_tags($shown[0]), ENT_QUOTES, 'UTF-8');
            $shown = trim(preg_replace('/\s+/u', ' ', $shown));
            $name = isset($attributes['data-pg-menu-label']) ? trim(preg_replace('/\s+/u', ' ', $attributes['data-pg-menu-label'])) : $shown;

            if ($name === '') {
                continue;
            }

            if (($place === 0) && isset($attributes['id']) && preg_match('/^menu_item_(\d+)$/', $attributes['id'], $slot)) {
                $rows[$slot[1]] = $name;
            }

            $drawn = (isset($attributes['class']) ? $attributes['class'] : '') . ' ' . $link[2];

            $entries[] = array(
                'name'  => $name,
                'shown' => $shown,
                'row'   => $row,
                'url'   => $url,
                'icon'  => preg_match('/\bbi-(?!me-|chevron-)[a-z0-9-]+/', $drawn, $icon) ? $icon[0] : '',
                'asks'  => isset($attributes['data-confirm-content']),
            );
        }
    }

    return $entries;
}

// The places of the Workspace list, which a script draws into the main
// menu's Workspace panel, as entries of pg_panel_menu_entries(): each by the
// name on its tile and by its full one. $groups: ws_nav_groups().
function pg_panel_menu_workspace_entries($groups)
{
    $entries = array();

    foreach ($groups as $items) {
        foreach ($items as $item) {
            $entries[] = array('name' => $item['label'], 'shown' => isset($item['short']) ? $item['short'] : $item['label'], 'row' => lang('Workspace'), 'url' => html_entity_decode($item['url'], ENT_QUOTES, 'UTF-8'), 'icon' => $item['icon'], 'asks' => false);
        }
    }

    return $entries;
}

// Every name of the main menu for a viewer. The menu is drawn as a page
// draws it, so its rights, its switches and its language are the menu's own
// and no second list of its names is kept.
function pg_panel_menu_entries_of($user)
{
    // output_menu() reads the signed-in user from the global.
    $before = isset($GLOBALS['user']) ? $GLOBALS['user'] : null;
    $GLOBALS['user'] = $user;

    $menu = output_menu();
    $entries = pg_panel_menu_entries($menu);

    // The Workspace panel holds an empty list; with the Workspace off it
    // holds the person's talks alone.
    if ((strpos($menu, ' data-ws-side ') !== false) && ws_enabled()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        $entries = array_merge($entries, pg_panel_menu_workspace_entries(ws_nav_groups(ws_viewer($user))));
    }

    $GLOBALS['user'] = $before;

    return $entries;
}

// The search box's list with the names of the main menu: an address the list
// already offers is found by its menu names too (the short one and the words
// shown), and every other entry gets a
// line at the end, named after its row ("Shipping - All Containers"), as two
// rows may hold entries of one name. A link the menu asks before following
// is left to the list, whose line opens the screen that asks
// (pg_panel_search_tool_actions()).
function pg_panel_search_menu_actions($actions, $entries)
{
    $places = array();

    foreach ($actions as $place => $action) {
        $places += array($action['url'] => $place);
    }

    foreach ($entries as $entry) {
        if ($entry['asks']) {
            continue;
        }

        if (!isset($places[$entry['url']])) {
            $places[$entry['url']] = count($actions);
            $actions[] = array(
                'label' => (($entry['row'] === '') || ($entry['row'] === $entry['name'])) ? $entry['name'] : $entry['row'] . ' - ' . $entry['name'],
                'icon'  => ($entry['icon'] === '') ? 'bi-window' : $entry['icon'],
                'url'   => $entry['url'],
                'keys'  => array(),
            );
        }

        $place = $places[$entry['url']];

        foreach (array($entry['name'], $entry['shown']) as $name) {
            if (($name !== '') && !in_array($name, $actions[$place]['keys'], true)) {
                $actions[$place]['keys'][] = $name;
            }
        }
    }

    return $actions;
}
