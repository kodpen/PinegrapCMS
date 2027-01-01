<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - the SEO cards: how the site reads from outside.
 *
 * Each part is one folded row (includes/settings/fold.php) holding its card;
 * the rows' order, names and lines are includes/fn/seo_settings_fold.php.
 * Fills $pg_settings_cards with the one list of rows. Which
 * cards belong here is said once, in includes/settings/registry.php; this file
 * holds them, and <key>.save.php writes what they edit. The variables they read
 * are prepared by includes/settings/prep.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_settings_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_settings_open.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

// Each part's card by row key; drawn as rows at the end in
// pg_seo_fold_order(), each with its line of state.
$seo_parts = array();

// ── Search Engine Optimization ──
// The IndexNow key is typed on IndexNow's page of Connections; this card
// shows its state and leads there. The title sits in an inner div so the
// settings card's one-setting-a-line rule (label left, field right) leaves
// it under its label at the column's width, as the description is.
$indexnow_connected = (trim((string) $indexnow_key) !== '');

$seo_parts['seo'] = '
                        <div id="pgset-seo" class="pg-set-card">
                            <div class="card">
                                <div class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Search Engine Optimization') . '
                                </div>
                                <div class="card-body">
                                   <div class="row gy-5">
                                        <div class="col-12">
                                            <div>
                                                <label for="setting_title" class="form-label">' . lang('Web Browser Title') . '</label>
                                                <input type="text" name="title" id="setting_title" class="form-control" maxlength="255" value="' . h($title) . '"/>
                                                <div id="setting_seo_c_title" class="mt-1"></div>
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <label for="setting_meta_description" class="form-label">' . lang('Web Browser Description') . '</label>
                                            <textarea name="meta_description" id="setting_meta_description" class="form-control" maxlength="255" >' . h($meta_description) . '</textarea>
                                            <div id="setting_seo_c_meta_description" class="mt-1"></div>
                                        </div>'
                                        . pg_seo_settings_group(lang('Site map and crawling'), 'pgsub-sitemap')
                                        . pg_seo_settings_code_fold('additional_sitemap_content', lang('Additional sitemap.xml Content'), $additional_sitemap_content, pg_code_editor_attach(array('id' => 'additional_sitemap_content', 'code_type' => 'xml')))
                                        . pg_seo_settings_code_fold('additional_robots_content', lang('Additional robots.txt Content'), $additional_robots_content, pg_code_editor_attach(array('id' => 'additional_robots_content', 'code_type' => 'plain'))) . '
                                        <div class="col-12">
                                            <button type="button" class="pg-button pg-button-quiet pg-button-sm" onclick="pgRobotsNoIndex()" aria-describedby="robots_noindex_help"><i class="bi bi-slash-circle" aria-hidden="true"></i>' . lang('Block All Search Engines') . '</button>
                                            <p class="pg-field-help pg-text-meta fg-secondary mb-0" id="robots_noindex_help">' . lang('Adds the rule that closes the entire site to search engines.') . '</p>
                                            <div class="form-text fg-warning d-none" id="robots_noindex_hint"></div>
                                        </div>'
                                        . pg_seo_settings_switch('max_image_preview_large', (bool) $max_image_preview_large, lang('Allow large image previews in search results'), lang('A page can be shown with its large picture, as Google Discover does.'))
                                        . pg_seo_settings_switch('main_host_redirect', (bool) $main_host_redirect, lang('Redirect other host names to the site address'), lang(array('string' => 'Search engines see one copy of each page, on {var:1}. Turn it on once that name opens this site.', 'vars' => array(HOSTNAME_SETTING))))
                                        . pg_seo_settings_group('IndexNow') . '
                                        <div id="pgsub-indexnow" class="col-12">
                                            <div class="pg-card-inner connections-list">
                                                <div class="pg-card-inner-row connections-row">
                                                    <span class="pg-icon-tile pg-icon-tile-lg pg-tone-teal" aria-hidden="true"><i class="bi bi-lightning-charge"></i></span>
                                                    <span class="connections-row-main"><span class="connections-row-name">IndexNow</span><span class="pg-text-meta d-block">' . h($indexnow_connected
                                                        ? lang('Told when a page changes.')
                                                        : lang('Search engines that support IndexNow are told when a page changes.')) . '</span></span>
                                                    <span class="connections-row-side">' . ($indexnow_connected
                                                        ? '<span class="pg-pill pg-tone-teal">' . h(lang('Connected')) . '</span>'
                                                        : '<span class="pg-pill pg-tone-gray">' . h(lang('Not connected')) . '</span>') . '<a class="pg-button pg-button-quiet pg-button-sm" href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_connections_lead_url('indexnow', 'seo', 'pgset-seo')) . '">' . h($indexnow_connected ? lang('Manage in Connections') : lang('Connect in Connections')) . '</a></span>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <a class="d-inline-flex align-items-center gap-2 pg-text-2 fw-medium fg-primary text-decoration-none" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/search_audits.php">' . lang('Search and audits') . '<i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>';

// ── Site Icon, Social Sharing, Structured Data ──
// One card each for the blocks includes/settings/prep.php builds. A block
// exists only where the columns behind it do, so a card with nothing to
// show is not drawn; Structured Data always has its switch.
foreach (array(
    'pgset-site-icon'  => array(lang('Site Icon'), $output_site_icon_picker . $output_app_icon_picker),
    'pgset-social'     => array(lang('Social Sharing'), $output_share_image_pickers),
    'pgset-structured' => array(lang('Structured Data'), $output_structured_data_section),
) as $seo_card_id => $seo_card) {
    if ($seo_card[1] === '') {
        continue;
    }

    // The picture fields search the server (pg_picker_field()); the first
    // card that holds one brings the picker script (printed once per
    // request).
    if ($seo_card_id !== 'pgset-structured') {
        $seo_card[1] .= pg_picker_script();
    }

    // The site-wide JSON-LD field (built in prep.php) gets its editor from
    // the card that prints it; see the note there.
    if (($seo_card_id === 'pgset-structured') && ($output_structured_data_dependent !== '')) {
        $seo_card[1] .= pg_code_editor_attach(array('id' => 'custom_jsonld', 'code_type' => 'application/json'));
    }

    $seo_parts[substr($seo_card_id, strlen('pgset-'))] = '
                        <div id="' . $seo_card_id . '" class="pg-set-card">
                            <div class="card">
                                <div class="card-header bg-reset border-0 pg-title-section">
                                    ' . $seo_card[0] . '
                                </div>
                                <div class="card-body">
                                   <div class="row gy-5">' . $seo_card[1] . '
                                   </div>
                                </div>
                            </div>
                        </div>';
}

// The SEO card brings its own two scripts. They were page-level on the single
// settings screen; they belong to the card that uses them, and nothing else
// on the site calls either one.
$pg_settings_scripts[] = '
    <script>
        // SEO character counters — logic in assets/js/backend.src.js
        initSeoCounters([
            { sel: "#setting_title",            counterId: "setting_seo_c_title",            min: 50,  max: 60,  words: true },
            { sel: "#setting_meta_description", counterId: "setting_seo_c_meta_description", min: 150, max: 160, words: true }
        ]);

        // Whether the catch-all group closes the whole site, read as
        // pg_robots_catch_all_closed() reads it (includes/fn/ai_crawlers.php):
        // comments taken off, a group is its User-agent lines and the rules
        // under them, so a "Disallow: /" of another crawler\'s group does not
        // count.
        function pgRobotsCatchAllClosed(text) {
            var lines = String(text).split(/\\r\\n|\\r|\\n/);
            var agents = [];
            var readingAgents = false;
            for (var i = 0; i < lines.length; i++) {
                var line = lines[i].replace(/#.*$/, "").trim();
                if (line === "") {
                    continue;
                }
                var match = /^user-agent\\s*:\\s*(\\S+)/i.exec(line);
                if (match) {
                    if (!readingAgents) {
                        agents = [];
                    }
                    agents.push(match[1]);
                    readingAgents = true;
                    continue;
                }
                readingAgents = false;
                if (agents.indexOf("*") !== -1 && /^disallow\\s*:\\s*\\/$/i.test(line)) {
                    return true;
                }
            }
            return false;
        }

        // Fills the additional robots.txt field with the rule that blocks every crawler.
        // The field is the code editor (pg_code_editor_attach()), which hides the
        // textarea and keeps its own document, so the text is written through the
        // editor; it writes the textarea back itself.
        function pgRobotsNoIndex() {
            var snippet = "User-agent: *\\nDisallow: /";
            var textarea = document.getElementById("additional_robots_content");
            var hint = document.getElementById("robots_noindex_hint");
            if (!textarea) {
                return;
            }

            // The field is folded under its name: open it, so the rule is seen.
            var fold = document.getElementById("additional_robots_content_fold");
            if (fold) {
                fold.open = true;
            }

            var cm = (window.pgCodeEditors && window.pgCodeEditors.additional_robots_content) || null;
            if (cm && cm.isDestroyed && cm.isDestroyed()) {
                cm = null;
            }
            var current = cm ? cm.getValue() : textarea.value;

            if (pgRobotsCatchAllClosed(current)) {
                if (hint) {
                    hint.textContent = ' . json_encode(lang('This rule has already been added.')) . ';
                    hint.classList.remove("d-none");
                }
                return;
            }

            // Keep whatever the operator already wrote, append below it.
            var updated = (current.replace(/\\s+$/, "") === "") ? snippet : current.replace(/\\s+$/, "") + "\\n\\n" + snippet;
            if (cm) {
                // In the undo history: Ctrl+Z in the field takes the rule back out.
                cm.setValue(updated, true);
            } else {
                textarea.value = updated;
            }
            // The rule is the operator\'s change: the Site Settings dialog
            // enables Save for it (pgSettingsAdopt()).
            if (window.pgSettingsAdopt) {
                window.pgSettingsAdopt([textarea]);
            }
            // The fold says the field\'s line count (pg_seo_settings_code_state()):
            // it follows the text just written.
            var state = fold ? fold.querySelector(".pg-sub-fold-state") : null;
            if (state) {
                var count = updated.split("\\n").length;
                state.textContent = (count === 1)
                    ? ' . json_encode(lang(array('string' => '{var:1} line{suffix:1}', 'vars' => 1, 'suffix' => ''))) . '
                    : ' . json_encode(lang(array('string' => '{var:1} line{suffix:1}', 'vars' => '%n%', 'suffix' => 's'))) . '.replace("%n%", count);
            }
            if (hint) {
                hint.textContent = ' . json_encode(lang('The entire site will be closed to search engines. It takes effect once you save.')) . ';
                hint.classList.remove("d-none");
            }
        }
    </script>';

// ── AI Crawlers ──
// What robots.txt tells AI crawlers, and llms.txt (includes/fn/ai_crawlers.php),
// with the firewall's two AI bot switches ($output_waf_ai_block, prepared in
// includes/settings/prep.php): this card is the one place for AI bots, so
// robots.txt and the firewall never say different things. The Firewall card
// only reports the switches. The fields are drawn before the 11.0.21 step as
// well; seo.save.php writes nothing until the columns are there.
$ai_crawlers_catalog = pg_ai_crawler_catalog();

$seo_parts['ai'] = '
                        <div id="pgset-ai" class="pg-set-card">
                            <div class="card">
                                <div class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('AI Crawlers') . '
                                </div>
                                <div class="card-body">
                                   <div class="row gy-5">' . (!$ai_crawlers['ready'] ? '
                                        <div class="col-12">
                                            <p class="pg-text-meta fg-warning mb-0">' . h(lang('These settings become available once the database upgrade has run.')) . '</p>
                                        </div>' : '')
                                        . pg_seo_settings_switch('robots_ai_rules', (bool) $ai_crawlers['rules'], lang('Write AI crawler rules into robots.txt'), lang('Says how AI tools may use the pages and asks the crawlers not allowed here to stay away.'))
                                        . pg_seo_settings_switch('robots_ai_training', (bool) $ai_crawlers['training'], lang('Allow AI training'), lang(array('string' => 'Lets {var:1} train AI models on the pages; turned off, the firewall turns them away.', 'vars' => array(implode(', ', $ai_crawlers_catalog['train'])))))
                                        . (($output_waf_ai_block !== '') ? pg_seo_settings_group(lang('Firewall')) . $output_waf_ai_block : '')
                                        . pg_seo_settings_group('llms.txt')
                                        . pg_seo_settings_switch('llms_txt', (bool) $ai_crawlers['llms'], lang('Publish llms.txt'), lang('A short guide to the site for AI tools at /llms.txt: its description and up to 50 pages.')) . '
                                        <div class="pg-f-lg">
                                            <label for="additional_llms_content" class="form-label">' . lang('Additional llms.txt Content') . '</label>
                                            <textarea name="additional_llms_content" id="additional_llms_content" class="form-control" aria-describedby="additional_llms_content_help">' . h($ai_crawlers['llms_text']) . '</textarea>
                                            ' . pg_code_editor_attach(array('id' => 'additional_llms_content', 'code_type' => 'plain')) . '
                                            <p class="pg-field-help pg-text-meta fg-secondary mb-0" id="additional_llms_content_help">' . lang('Markdown, written after the description. A part that starts with a ## heading gives AI tools a list of links of your own.') . '</p>
                                        </div>
                                        <div class="col-12 d-flex flex-wrap gap-2">
                                            <a class="pg-button pg-button-quiet pg-button-sm" href="' . h(PATH . 'robots.txt') . '" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>robots.txt</a>' . ($ai_crawlers['llms'] ? '
                                            <a class="pg-button pg-button-quiet pg-button-sm" href="' . h(PATH . 'llms.txt') . '" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>llms.txt</a>' : '') . '
                                        </div>
                                   </div>
                                </div>
                            </div>
                        </div>';

// ── The rows ──
// Each part's line of state, from the values prep.php read for its fields.
// A part only reports what its card draws: the application icon, the share
// card, the Google Merchant facts and the firewall's switches exist only
// where their columns do.
$seo_site_icon = ($output_site_icon_picker !== '') ? pg_site_icon_name() : '';

// Without a typed rate the site reads shipping from the methods
// (pg_merchant_shipping_from_methods()); asked here whatever the switch above.
$merchant_from_methods = false;

if (($output_structured_data_dependent !== '') && ($merchant_shipping_rate < 0) && ECOMMERCE_SHIPPING) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_markup.php');
    $merchant_from_methods = (bool) pg_shipping_markup_methods();
}

$seo_lines = array(
    'seo'        => pg_seo_fold_search($title, $meta_description, $additional_robots_content, $indexnow_connected, !empty($seo_home_noindex)),
    'site-icon'  => pg_seo_fold_site_icon($seo_site_icon, $output_app_icon_picker !== '', $app_icon, pg_seo_fold_site_icon_fault($seo_site_icon)),
    'social'     => pg_seo_fold_social(isset($share_card_on) ? (bool) $share_card_on : null, $og_default_image, !empty($share_card_drawn)),
    'structured' => pg_seo_fold_structured($strutured_data == 1, ($output_structured_data_dependent !== '') ? pg_seo_fold_merchant_told(pg_merchant_country((string) $merchant_country, (string) $organization_country), $merchant_shipping_rate, $merchant_return_days, $merchant_from_methods) : ''),
    'ai'         => pg_seo_fold_ai($ai_crawlers, $output_waf_ai_block !== ''),
);

$seo_rows = array();

foreach (pg_seo_fold_order() as $seo_key) {
    if (isset($seo_parts[$seo_key])) {
        $seo_rows[] = array('key' => $seo_key, 'html' => $seo_parts[$seo_key]) + pg_seo_fold_face($seo_key) + $seo_lines[$seo_key];
    }
}

$pg_settings_cards[] = pg_settings_fold($seo_rows);
