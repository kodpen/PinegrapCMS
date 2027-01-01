<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// get the content for a page ($system_content is content that should be inserted in place of <system></system> tags)

function get_page_content($page_id, $system_content = '', $extra_system_content = '', $mode = 'preview', $email = false, $dynamic_properties = array(), $toolbar = FALSE, $device_type = 'desktop') {

    global $user;

    // What the page is drawn for holds for the whole render
    // (pg_sw_render_context()), not only for the widget pass, which adds the
    // record the sender passed: an e-mail body draws no edit pencil, the
    // comment pencil drawn after that pass included. The caller's context
    // comes back once the page is drawn.
    $pg_render_prev_ctx = function_exists('pg_sw_render_context')
        ? pg_sw_render_context(array('email' => (bool)$email))
        : null;

    // Whether the texts the head takes from the content leave their e-mail
    // addresses out, as the mail links of the body are hidden below.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_in_text.php');
    $pg_hide_email = pg_email_protection_on($email, $mode);

    // The menu addresses noted so far belong to the caller's page; what this
    // render's menus note is dropped again when it gets no prefetch block.
    $pg_speculation_mark = pg_speculation_mark();

    // Figures and country names are in the page's language until this render
    // ends, also when the panel or the job draws it (pg_page_language()).
    $pg_page_drawing = new PgPageDrawing();

    // get data for the page
    $query = "SELECT * " .
             "FROM page " .
             "WHERE page_id = ?";
    $result = db_q($query, array((string) $page_id)) or output_error('Query failed');

    // The page can be missing (for example when a screen points at a page that was never set up
    // or was deleted), in which case there is no row here at all.
    $row = mysqli_fetch_assoc($result);

    // The visual editor's SEO check draws the page it holds, saved or not
    // (includes/fn/seo_draft.php). Only in a background render: a visitor's
    // request never reads a draft.
    if (function_exists('pg_seo_draft_override') && pg_seo_rendering()) {
        $row = pg_seo_draft_apply($row, pg_seo_draft_override());
    }

    $page_name = $row['page_name'] ?? '';
    $page_folder = $row['page_folder'] ?? '';
    $page_style = $row['page_style'] ?? '';
    $mobile_style_id = $row['mobile_style_id'] ?? '';
    $page_home = $row['page_home'] ?? '';
    $page_title = $row['page_title'] ?? '';
    $page_meta_description = $row['page_meta_description'] ?? '';

    // On a page drawn in another language the title and the description are
    // read from the translation table like the texts of the body.
    if (defined('FRONTEND_LANGUAGE')) {
        $page_title = pg_tr_text($page_title, 'text', 'seo');
        $page_meta_description = pg_tr_text($page_meta_description, 'text', 'seo');
    }

    $page_noindex = (int) ($row['noindex'] ?? 0);
    $page_nofollow = (int) ($row['nofollow'] ?? 0);
    $page_custom_jsonld = trim((string) ($row['custom_jsonld'] ?? ''));
    // The page's own meta tags (includes/fn/meta_tags.php); absent before
    // 2026.11.0 (11.0.3), and then there are none.
    $page_meta_tags = (string) ($row['page_meta_tags'] ?? '');
    // The page's own canonical address and the robots directives besides
    // noindex (includes/fn/seo.php); absent before 2026.11.0 (11.0.22), and
    // then there are none.
    $page_canonical_url = (string) ($row['canonical_url'] ?? '');
    $page_noarchive = (int) ($row['noarchive'] ?? 0);
    $page_max_snippet = $row['max_snippet'] ?? null;
    $page_type = $row['page_type'] ?? '';
    $comments = $row['comments'] ?? '';
    $comments_label = $row['comments_label'] ?? '';
    $comments_message = $row['comments_message'] ?? '';
    $comments_rating = $row['comments_rating'] ?? '';
    $comments_allow_new_comments = $row['comments_allow_new_comments'] ?? '';
    $comments_disallow_new_comment_message = $row['comments_disallow_new_comment_message'] ?? '';
    $comments_automatic_publish = $row['comments_automatic_publish'] ?? '';
    $comments_allow_user_to_select_name = $row['comments_allow_user_to_select_name'] ?? '';
    $comments_require_login_to_comment = $row['comments_require_login_to_comment'] ?? '';
    $comments_allow_file_attachments = $row['comments_allow_file_attachments'] ?? '';
    $comments_show_submitted_date_and_time = $row['comments_show_submitted_date_and_time'] ?? '';
    $comments_administrator_email_to_email_address = $row['comments_administrator_email_to_email_address'] ?? '';
    $comments_administrator_email_conditional_administrators = $row['comments_administrator_email_conditional_administrators'] ?? '';
    $comments_submitter_email_page_id = $row['comments_submitter_email_page_id'] ?? '';
    $comments_watcher_email_page_id = $row['comments_watcher_email_page_id'] ?? '';
    $comments_watchers_managed_by_submitter = $row['comments_watchers_managed_by_submitter'] ?? '';
    $system_region_header = $row['system_region_header'] ?? '';
    $system_region_footer = $row['system_region_footer'] ?? '';

    // Save per-page asset fields before $row is overwritten by the style query.
    // Since the multi-page designer these are a FALLBACK only: the shared
    // assets live on the style (style_custom_*) and win below when present.
    // Kept so an install that took the files before running the migration
    // still renders its pages with their old per-page assets.
    $page_custom_fonts = isset($row['page_custom_fonts']) ? trim($row['page_custom_fonts']) : '';
    $page_custom_css   = isset($row['page_custom_css'])   ? trim($row['page_custom_css'])   : '';
    $page_custom_js    = isset($row['page_custom_js'])    ? trim($row['page_custom_js'])    : '';

    // Per-page generated layout. A visual-designer page carries its own tree
    // and the HTML built from it; several pages can share one style row for
    // assets and theme, so the style's own style_code is no longer the page.
    // Column is probed via `SELECT *` above — absent on an un-migrated
    // database, in which case this stays '' and style_code is used as before.
    $page_tree_code = isset($row['page_tree_code']) ? (string)$row['page_tree_code'] : '';

    // A page experiment's variant swaps in its draft's body only: the title,
    // meta tags, structured data and address above stay the live page's.
    $page_body_id = function_exists('pg_experiment_body_page_id') ? pg_experiment_body_page_id((int) $page_id) : (int) $page_id;

    if ($page_body_id !== (int) $page_id) {
        $variant_code = pg_experiment_variant_code($page_body_id);

        if ($variant_code !== '') {
            $page_tree_code = $variant_code;
        } else {
            $page_body_id = (int) $page_id;
        }
    }

    // A Legacy design's page previewed in its Bootstrap 5 trial design
    // (design_preview.php): the page's converted tree here and the trial's
    // row below, nothing written (includes/fn/legacy_bootstrap_trial.php).
    $pg_lbs_preview = function_exists('pg_lbs_preview_override') ? pg_lbs_preview_override() : null;
    if (is_array($pg_lbs_preview) && ((int) $pg_lbs_preview['page_id'] === (int) $page_id)) {
        $page_tree_code = (string) $pg_lbs_preview['code'];
    } else {
        $pg_lbs_preview = null;
    }

    // Remember the requested device type, because we might change this below
    // if a mobile style does not exist.  We want to remember the requested device type,
    // because we still want to output the appropriate mobile switch.
    $requested_device_type = $device_type;
    
    $preview_style = get_preview_style(array(
        'page_id' => $page_id,
        'folder_id' => $page_folder,
        'page_style_id' => $page_style,
        'page_mobile_style_id' => $mobile_style_id,
        'device_type' => $device_type));

    $style_id = $preview_style['id'];
    $device_type = $preview_style['device_type'];
    if ($pg_lbs_preview !== null) {
        $style_id = (int) $pg_lbs_preview['style_id'];
    }


	$edit_label = '<i class="bi bi-pencil"></i>';



	
    // Create global constant for style id so that we don't have to figure out the
    // current style again for the toolbar.
    if (!defined('STYLE_ID')) {
        define('STYLE_ID', $style_id);
    }

    // Get style information.
    // `style.*` rather than a column list: style_custom_css / _js / _fonts
    // arrived with the multi-page designer step of 2026.4.4, and naming them
    // here would break the query on a database that has the new files but
    // has not run the upgrade yet.
    $query =
        "SELECT
            style.*,
            files.name AS style_theme_name
        FROM style
        LEFT JOIN files ON style.theme_id = files.id
        WHERE style.style_id = ?";
    $result = db_q($query, array((string) $style_id)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    $style_name = $row['style_name'] ?? '';

    // On a page drawn in another language the body is the tree drawn with the
    // translations: from page_translations while the source body is
    // unchanged, drawn now otherwise. The page's own body stays as it is.
    if (defined('FRONTEND_LANGUAGE') && ($page_tree_code !== '')) {
        $page_tree_code = pg_tr_page_body($page_body_id, $page_tree_code, $style_name, (string) ($row['additional_body_classes'] ?? ''));
    }

    // The page's own generated layout wins when it has one; the style's code
    // is the fallback for legacy styles and for pages saved before the
    // per-page tree existed.
    $content = ($page_tree_code !== '') ? $page_tree_code : ($row['style_code'] ?? '');

    // Shared assets live on the style; a page's own columns are the fallback
    // for installs that haven't migrated. trim() so a column holding only
    // whitespace doesn't shadow a real per-page value.
    $style_custom_fonts = isset($row['style_custom_fonts']) ? trim((string)$row['style_custom_fonts']) : '';
    $style_custom_css   = isset($row['style_custom_css'])   ? trim((string)$row['style_custom_css'])   : '';
    $style_custom_js    = isset($row['style_custom_js'])    ? trim((string)$row['style_custom_js'])    : '';
    if ($style_custom_fonts !== '') $page_custom_fonts = $style_custom_fonts;
    if ($style_custom_css   !== '') $page_custom_css   = $style_custom_css;
    if ($style_custom_js    !== '') $page_custom_js    = $style_custom_js;
    $style_type = $row['style_type'] ?? '';
    $style_head = $row['style_head'] ?? '';
    $style_meta_tags = (string) ($row['style_meta_tags'] ?? '');
    $social_networking_position = $row['social_networking_position'] ?? '';

    // Social sharing is available when the site setting is on and either the
    // advanced type is selected or at least one simple-type network is enabled.
    // Computed once here so every gate below tests the same list of networks.
    $social_networking_enabled =
        (SOCIAL_NETWORKING == TRUE)
        &&
        (
            (SOCIAL_NETWORKING_TYPE == 'advanced')
            ||
            (
                (SOCIAL_NETWORKING_TYPE == 'simple')
                &&
                (
                    (SOCIAL_NETWORKING_FACEBOOK == TRUE)
                    || (SOCIAL_NETWORKING_TWITTER == TRUE)
                    || (SOCIAL_NETWORKING_LINKEDIN == TRUE)
                    || (SOCIAL_NETWORKING_WHATSAPP == TRUE)
                    || (SOCIAL_NETWORKING_TELEGRAM == TRUE)
                    || (SOCIAL_NETWORKING_PINTEREST == TRUE)
                    || (SOCIAL_NETWORKING_REDDIT == TRUE)
                    || (SOCIAL_NETWORKING_EMAIL == TRUE)
                )
            )
        );
    $collection = $row['collection'] ?? '';
    $layout_type = $row['layout_type'] ?? '';
    $style_layout = $row['style_layout'] ?? '';
    // The framework a visual-editor design is built on (2026.4.5). A custom
    // design loads no framework files; a design from before the column, or
    // a style that is not a visual design, reads as Bootstrap 5.
    $pg_design_fw = pg_design_framework($row['style_framework'] ?? '');
    // A page of a Bootstrap 5.3.8 design prints its page types' Bootstrap 3
    // class names as their 5.3.8 names (pg_lbs_layout_html(), where each
    // system region is drawn); every other page gets its markup as written.
    if ($style_layout === 'visual_designer' && !$email) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_bootstrap.php');
    }
    $pg_lbs_layout_map = function_exists('pg_lbs_layout_output_applies')
        && pg_lbs_layout_output_applies($style_layout, $pg_design_fw['key'], $email);
    // The design's look and colour palette (2026.4.5): stylesheets loaded
    // right after the framework's, so everything the design adds still wins.
    // Its variables file, when it saved one, comes last of them.
    $pg_theme_links = ($style_layout === 'visual_designer' && function_exists('pg_design_theme_links'))
        ? pg_design_theme_links($row['style_look'] ?? '', $row['style_palette'] ?? '', $row['style_framework'] ?? '',
            pg_design_variables_url($style_id))
        : '';
    // The look's key for <html data-pg-look>: what belongs to one look in the
    // design's User Styles is scoped under it; '' when it wears none.
    $pg_look_worn = ($style_layout === 'visual_designer' && function_exists('pg_design_worn_look'))
        ? pg_design_worn_look($row['style_look'] ?? '', $row['style_framework'] ?? '')
        : null;
    // The design's colour mode (2026.11.0, 11.0.186): light, dark or the
    // visitor's system on <html>; '' (and a database before the column)
    // leaves the page as it was.
    $pg_color_mode = ($style_layout === 'visual_designer' && function_exists('pg_design_color_mode_key'))
        ? pg_design_color_mode_key($row['style_color_mode'] ?? '')
        : '';
    $style_theme_id = $row['theme_id'] ?? '';
    $style_theme_name = $row['style_theme_name'] ?? '';

    // Remember the collection and the style's layout override, so that the
    // separate files that generate the system regions know which to use.
    //
    // Set on every render, not latched once. These used to be constants only,
    // which is right for a request - one request renders one page - and wrong
    // for a process that renders many: the search indexer and the SEO structure
    // pass render hundreds, and every page after the first was built with the
    // first page's collection and the first page's layout override.
    //
    // The constants are still defined, on first render, for anything outside
    // the software that reads them. Nothing inside it does any more.
    pg_render_collection($collection);
    pg_render_layout_type($layout_type);

    if (!defined('COLLECTION')) {
        define('COLLECTION', $collection);
    }

    if (!defined('STYLE_LAYOUT_TYPE')) {
        define('STYLE_LAYOUT_TYPE', $layout_type);
    }
    
    // if this is a system style and there is head content, then add head content
    if (($style_type == 'system') && ($style_head != '')) {
        $content = str_replace('</head>', $style_head . '</head>', $content);
    }

    // Inject per-page custom fonts / CSS / JS (Visual Pinegrap Editor assets)
    if ($style_type == 'system') {
        // ── Per-page assets: Fonts → CSS (head) | JS (body bottom) ──────────────
        // Note: $page_custom_* variables were captured from the PAGE query above
        // (before $row was overwritten by the style query).

        // 1. FONTS — first in </head>. Loads Google Font <link> tags only.
        // We INTENTIONALLY do not emit a `body { font-family: 'X' }` rule
        // for enabled fonts: that auto-overlay used to silently override
        // the user's design when multiple fonts were enabled (last-wins
        // cascade), and there's no way to "uninstall" the rule short of
        // disabling the font itself. Applying a font to elements is the
        // user's job — via the Options panel font picker (writes
        // tree.props.fontFamily), User Styles, or the Themes panel's
        // `--bs-body-font-family` variable. Loading the link only makes
        // the typeface available; the cascade decides what uses it.
        $pg_pending_overlays_css = '';  // kept for backward-compat below; never written to
        if ($page_custom_fonts !== '') {
            $_font_links = '';
            $_fonts_arr = json_decode($page_custom_fonts, true);
            if (is_array($_fonts_arr)) {
                // New JSON format
                foreach ($_fonts_arr as $_gf) {
                    foreach (pg_google_font_hrefs($_gf) as $_gf_url) {
                        $_font_links .= '<link rel="stylesheet" href="' . htmlspecialchars($_gf_url, ENT_QUOTES, 'UTF-8') . '">' . "\n";
                    }
                }
            } else {
                // Legacy: URL-per-line format
                foreach (explode("\n", $page_custom_fonts) as $_fl) {
                    $_fl = trim($_fl);
                    if ($_fl === '') continue;
                    if (strpos($_fl, '@import') === 0) {
                        $_font_links .= $_fl . "\n";
                    } elseif (filter_var($_fl, FILTER_VALIDATE_URL)) {
                        $_font_links .= '<link rel="stylesheet" href="' . htmlspecialchars($_fl, ENT_QUOTES, 'UTF-8') . '">' . "\n";
                    }
                }
            }
            if ($_font_links !== '') {
                $content = str_replace('</head>', $_font_links . '</head>', $content);
            }
        }

        // ── Bootstrap sentinel CDN URLs ─────────────────────────────────────
        // Single source of truth — Visual Pinegrap Editor entries with
        // meta=bootstrap-* are emitted from these URLs (not their stored
        // `content`) so a server-side bump applies to every existing style
        // without a re-save.
        // The framework URLs come from the design's framework
        // (pg_design_frameworks()); a custom design has none, and its
        // sentinel rows, should it carry any, emit nothing.
        $_bs_css_url   = $pg_design_fw['css'];
        $_bs_icons_url = pg_design_icons_url();
        $_bs_js_url    = $pg_design_fw['js'];
        $_jquery_url   = 'https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js';

        // These flags signal to the legacy hardcoded Bootstrap injection block
        // (further down in this function) that the per-page JSON already owns
        // Bootstrap placement, so the legacy injection MUST be suppressed —
        // otherwise Bootstrap would be loaded twice and the user's chosen
        // ordering would be undone.
        $pg_has_bs_css_sentinel = false;
        $pg_has_bs_js_sentinel  = false;

        // Custom CSS: JSON [{id,name,type,content,enabled,locked,meta}] or legacy plain text
        // types: 'css' (inline), 'external-css' (<link href>)
        // meta:  'bootstrap-css' / 'bootstrap-icons' — framework sentinels.
        //        'user-styles'                       — handwritten Styles panel rules.
        $pg_user_styles_css = '';   // collected separately; emitted as its own <style id="pg-user-styles">
        // The design links a Bootstrap Icons sheet of its own: the stock one
        // (the sentinel row, or the fallback below) stands down.
        $pg_design_own_icons = false;
        if ($page_custom_css !== '') {
            $_css_inline = '';
            $_css_links  = '';
            $_css_arr = json_decode($page_custom_css, true);
            if (is_array($_css_arr)) {
                foreach ($_css_arr as $_cf) {
                    if (!is_array($_cf) || (isset($_cf['enabled']) && $_cf['enabled'] === false)) continue;
                    if (!empty($_cf['meta']) || !isset($_cf['type']) || $_cf['type'] !== 'external-css') continue;
                    if (!pg_design_asset_on_page($_cf, $page_body_id)) continue;
                    if (pg_design_is_icons_url(isset($_cf['content']) ? $_cf['content'] : '')) $pg_design_own_icons = true;
                }
                foreach ($_css_arr as $_cf) {
                    if (isset($_cf['enabled']) && $_cf['enabled'] === false) continue;
                    // A row limited to some pages of the design (a page's own
                    // stylesheet) is left out everywhere else.
                    if (!pg_design_asset_on_page($_cf, $page_body_id)) continue;
                    $_ctype = isset($_cf['type']) ? $_cf['type'] : 'css';
                    $_meta  = isset($_cf['meta']) ? $_cf['meta'] : '';

                    if ($_meta === 'bootstrap-css') {
                        if ($_bs_css_url !== '') {
                            $_css_links .= '<link rel="stylesheet" href="' . htmlspecialchars($_bs_css_url,   ENT_QUOTES, 'UTF-8') . '">' . "\n";
                            $_css_links .= $pg_theme_links !== '' ? $pg_theme_links . "\n" : '';
                        }
                        $pg_has_bs_css_sentinel = true;
                        continue;
                    }
                    if ($_meta === 'bootstrap-icons') {
                        if (!$pg_design_own_icons) {
                            $_css_links .= '<link rel="stylesheet" href="' . htmlspecialchars($_bs_icons_url, ENT_QUOTES, 'UTF-8') . '">' . "\n";
                        }
                        $pg_has_bs_css_sentinel = true;
                        continue;
                    }
                    if ($_meta === 'user-styles') {
                        // Stash; emitted last so it cascades over everything
                        // else (page-css, page-overlays).
                        if (!empty($_cf['content'])) $pg_user_styles_css .= $_cf['content'] . "\n";
                        continue;
                    }

                    if ($_ctype === 'external-css') {
                        // {path} and {software_directory} filled in, then checked.
                        $_url = pg_design_asset_address(isset($_cf['content']) ? $_cf['content'] : '', PATH, SOFTWARE_DIRECTORY);
                        if ($_url !== '') {
                            $_css_links .= '<link rel="stylesheet" href="' . htmlspecialchars($_url, ENT_QUOTES, 'UTF-8') . '">' . "\n";
                        }
                    } else {
                        // inline css or unknown
                        if (!empty($_cf['content'])) {
                            $_css_inline .= '/* ' . str_replace('*/', '', isset($_cf['name']) ? $_cf['name'] : 'file') . " */\n" . $_cf['content'] . "\n";
                        }
                    }
                }
            } else {
                $_css_inline = $page_custom_css; // legacy plain text
            }
            $_head_inject = '';
            // CRITICAL: sentinels and external links are emitted in their JSON
            // order — concatenate $_css_links FIRST so a user file that was
            // moved above bootstrap-css actually loads first. Inline <style>
            // always lands last so it can override link-loaded rules.
            if ($_css_links  !== '') $_head_inject .= $_css_links;
            if (trim($_css_inline) !== '') $_head_inject .= '<style id="pg-page-css">' . "\n" . $_css_inline . '</style>' . "\n";
            if ($_head_inject !== '') {
                $content = str_replace('</head>', $_head_inject . '</head>', $content);
            }
        }

        // Pending overlay rules — Google Font auto-overlays only. Emitted as
        // <style id="pg-page-overlays"> AFTER pg-page-css so overlay rules
        // cascade over Bootstrap, the user's stylesheets, and the page-css
        // inline block.
        if ($pg_pending_overlays_css !== '') {
            $content = str_replace('</head>',
                '<style id="pg-page-overlays">' . "\n" . $pg_pending_overlays_css . '</style>' . "\n</head>",
                $content);
        }

        // User Styles — handwritten rules from the bottom Styles panel.
        // Emitted as <style id="pg-user-styles"> AFTER pg-page-overlays so
        // they win the cascade against everything else, and kept in their
        // own block so the editor's matching list can identify and skip
        // them (the User Styles section already exposes them editably).
        if ($pg_user_styles_css !== '') {
            $content = str_replace('</head>',
                '<style id="pg-user-styles">' . "\n" . $pg_user_styles_css . '</style>' . "\n</head>",
                $content);
        }

        // Custom JS: JSON [{id,name,type,content,enabled,locked,meta}] or legacy plain text
        // types: 'js' (inline), 'json' (inline as application/json), 'external-js' (<script src>)
        // meta:  'bootstrap-js' — sentinel row that emits the bundle CDN script
        //        at its JSON-array position (default: end of body, can be
        //        moved earlier so it executes before user scripts).
        if ($page_custom_js !== '') {
            $_js_inline  = '';
            $_js_srcs    = '';
            $_js_json    = '';   // <script type="application/json"> blocks
            $_js_modules = '';   // inline ES modules, each in its own block
            // The Security Scan reads the list through the same helpers
            // (pg_security_content_asset_list()).
            $_js_arr = pg_design_asset_list($page_custom_js);
            if (is_array($_js_arr)) {
                foreach ($_js_arr as $_jf) {
                    if (isset($_jf['enabled']) && $_jf['enabled'] === false) continue;
                    // A page's own script (an import keeps each page's) runs
                    // on that page only.
                    if (!pg_design_asset_on_page($_jf, $page_body_id)) continue;
                    $_jtype = isset($_jf['type']) ? $_jf['type'] : 'js';
                    // A sentinel row (pg_design_asset_is_sentinel()) prints
                    // the software's own script; any other meta value is
                    // printed by its type.
                    $_meta  = pg_design_asset_is_sentinel($_jf) ? $_jf['meta'] : '';

                    if ($_meta === 'bootstrap-js') {
                        if ($_bs_js_url !== '') {
                            $_js_srcs .= '<script src="' . htmlspecialchars($_bs_js_url, ENT_QUOTES, 'UTF-8') . '"></script>' . "\n";
                        }
                        $pg_has_bs_js_sentinel = true;
                        continue;
                    }
                    if ($_meta === 'jquery-js') {
                        // jQuery sentinel — opt-in (default disabled in the
                        // designer); when enabled we emit the CDN <script>
                        // at the user-chosen position. No legacy injection
                        // path to suppress (jQuery was never auto-included
                        // server-side; pageSettings.jquery was canvas-only).
                        $_js_srcs .= '<script src="' . htmlspecialchars($_jquery_url, ENT_QUOTES, 'UTF-8') . '"></script>' . "\n";
                        continue;
                    }

                    if ($_jtype === 'external-js') {
                        // {path} and {software_directory} filled in, then checked.
                        $_url = pg_design_asset_address(isset($_jf['content']) ? $_jf['content'] : '', PATH, SOFTWARE_DIRECTORY);
                        if ($_url !== '') {
                            $_js_srcs .= '<script' . (!empty($_jf['module']) ? ' type="module"' : '') . ' src="' . htmlspecialchars($_url, ENT_QUOTES, 'UTF-8') . '"></script>' . "\n";
                        }
                    } elseif ($_jtype === 'json') {
                        if (!empty($_jf['content'])) {
                            $_js_json .= pg_design_asset_json_block(isset($_jf['name']) ? $_jf['name'] : 'data', $_jf['content']);
                        }
                    } elseif (!empty($_jf['module'])) {
                        if (!empty($_jf['content'])) {
                            $_js_modules .= '<script type="module">' . "\n" . '/* ' . str_replace('*/', '', isset($_jf['name']) ? $_jf['name'] : 'file') . " */\n" . str_ireplace('</script', '<\\/script', $_jf['content']) . "\n</script>\n";
                        }
                    } else {
                        if (!empty($_jf['content'])) {
                            $_js_inline .= '/* ' . str_replace('*/', '', isset($_jf['name']) ? $_jf['name'] : 'file') . " */\n" . $_jf['content'] . "\n";
                        }
                    }
                }
            } else {
                $_js_inline = $page_custom_js; // legacy plain text
            }
            $_body_inject = '';
            if ($_js_srcs   !== '') $_body_inject .= $_js_srcs;
            // JSON data first so the scripts after it can read it; classic
            // inline code shares one block, modules keep their own.
            if ($_js_json   !== '') $_body_inject .= $_js_json;
            if (trim($_js_inline) !== '') {
                if (!is_array($_js_arr) && strpos($_js_inline, '<script') !== false) {
                    $_body_inject .= $_js_inline;   // legacy plain text carrying its own tags
                } else {
                    $_body_inject .= '<script id="pg-page-js">' . "\n" . $_js_inline . '</script>' . "\n";
                }
            }
            if ($_js_modules !== '') $_body_inject .= $_js_modules;
            if ($_body_inject !== '') {
                $content = str_replace('</body>', $_body_inject . '</body>', $content);
            }
        }
    }

    // ── Shared Component placeholder expansion (F9) ─────────────────────────────
    // style_code is a CACHE, and shared components are referenced by marker (not inline-
    // expanded), so we must resolve `<!--pg-shared-ref:ID-->` markers from the live
    // `shared_components.tree_json` on every page render. This is what makes a shared
    // component edit visible on every referencing style immediately — without rebuilding
    // any style_code. See `_expand_shared_refs()` in functions.php.
    //
    // Run BEFORE cregion/dregion/PHP replacement so a shared component can legitimately
    // contain regions and they get processed by the pipeline below.
    if (strpos($content, '<!--pg-shared-ref:') !== false) {
        $content = _expand_shared_refs($content);
    }

    // ── System widget marker expansion ──────────────────────────────────────────
    // `_expand_shared_refs()` defers system widgets (shared components with
    // system_region_config) to `<!--pg-system-widget:ID-->` markers. Resolve them
    // here — after shared-ref expansion (so a widget nested inside a shared component
    // also gets processed) but before region replacement (so widget output can contain
    // <cregion>, <dregion>, etc. that the pipeline below will process normally).
    // The widgets are told what the page is drawn for: an e-mail, and the
    // record the sender passed with it (a form's confirmation: form_id; an
    // order receipt: order_id), which on an e-mail page no URL carries.
    if (function_exists('pg_sw_item_missing')) pg_sw_item_missing(false);
    if (!$email) pg_sw_catalog_left(false);
    if (function_exists('pg_sw_item_view_bare') && !$email) pg_sw_item_view_bare(false);
    // Whether a widget read the address segment; a page drawn meanwhile (an
    // e-mail, another page) keeps the answer of the one drawn around it.
    $pg_segment_read_prev = function_exists('pg_sw_segment_read') ? pg_sw_segment_read(false) : false;
    // An e-mail drawn while a page is drawn adds nothing and clears nothing.
    if (function_exists('pg_sw_url_filter_state') && !$email) pg_sw_url_filter_state(false);
    if (function_exists('pg_sw_list_page_requests') && !$email) pg_sw_list_page_requests(false);
    // The pages whose comment thread a comments widget drew in this pass
    // (widgets_comments.php); the classic comments block below leaves them
    // alone.
    $pg_cw_pages = array();
    // The record the page opens, published by its widget (page_facts.php),
    // kept until the pass ends.
    $pg_pr_prev = pg_page_record_begin();
    // What is drawn so far is the page's design (the body, the style, the
    // shared components): its record placeholders are marked as the ones to
    // fill; text a widget prints from here on is not the design's.
    $content = pg_page_record_mark($content);
    if (strpos($content, '<!--pg-system-widget:') !== false) {
        // The drawn page's id wins over a dynamic property of that name: a
        // widget whose data is the page's own (its comment thread) reads it
        // here.
        $pg_sw_prev_ctx = function_exists('pg_sw_render_context')
            ? pg_sw_render_context(array('email' => (bool)$email, 'page_id' => (int)$page_id) + (is_array($dynamic_properties) ? $dynamic_properties : array()))
            : null;
        // Each pass keeps its own record of the pages a comments widget drew:
        // an e-mail or another page drawn meanwhile neither adds to it nor
        // clears it.
        $pg_cw_prev = pg_comments_widget_pages(array());
        // A widget's own layout can place shared components and other
        // widgets; their markers come out of the widget's render. The Cart
        // Link widgets are drawn last, once the cart is priced.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_header_late.php');
        $content = pg_cart_link_expand_last($content, $mode, $email, $page_type);
        $pg_cw_pages = pg_comments_widget_pages($pg_cw_prev);
        if (is_array($pg_sw_prev_ctx)) pg_sw_render_context($pg_sw_prev_ctx);

        // A list page asked for a page past its last one is not there: a
        // 404 with noindex and no canonical (pg_sw_item_missing()), not an
        // empty or repeated page answered 200.
        if (!$email && ($mode != 'edit') && function_exists('pg_sw_list_page_past')
            && pg_sw_list_page_past(pg_sw_list_page_requests())
        ) {
            pg_sw_item_missing(true);
        }
    }

    // Links kept by page id (in the page tree and in shared components, drawn
    // above) point at the page's current address, so a rename reaches them;
    // a page missing or in the bin keeps the typed href. Before the language
    // pass, which adds its prefix to them.
    if (stripos($content, 'data-pg-page-link=') !== false && function_exists('pg_page_link_expand')) {
        $content = pg_page_link_expand($content);
    }

    // An address segment after the page name that nothing on the page read
    // (/about/xyz, a classic system-layout page included) is not there: a 404
    // with noindex that goes into the 404 log, as a missing record or product
    // answers. Only for the page this request asked for (a classic form list
    // address shows its item view page under another name), never in an
    // e-mail or edit mode.
    if (!$email && ($mode != 'edit') && function_exists('pg_sw_unread_segment_missing')
        && !defined('PRETTY_URL_PATH')
        && ((int)$page_id === _pg_sw_current_page_id())
        && pg_sw_unread_segment_missing(pg_sw_request_segment(), pg_sw_segment_read(), $page_type)
    ) {
        pg_sw_item_missing(true);
    }
    // Nor is one the page's product list and its product detail left to each
    // other.
    if (!$email && ($mode != 'edit') && pg_sw_catalog_left()) {
        pg_sw_item_missing(true);
    }
    if ($pg_segment_read_prev) pg_sw_segment_read(true);

    // A part of a detail widget the page does not draw shows nothing
    // (widgets_parts_anywhere.php).
    if (strpos($content, '<!--pg-wpart:') !== false) {
        $content = pg_sw_away_place($content, array());
    }

    // ── Page conditions ─────────────────────────────────────────────────────────
    // Elements shown by a fact of the visit (signed in, cart) or by the
    // page's record stand between
    // markers in the stored body and in shared components; decided here, once
    // every shared component and widget is drawn, and the record's values
    // printed outside the widget filled in; a copyright line's year too
    // (page_facts.php).
    if (strpos($content, '<!--pg-pf:') !== false || strpos($content, '{pg-r') !== false || strpos($content, 'data-pg-year') !== false) {
        $content = pg_page_facts_apply($content, $email);
    }
    // Where content is shown to returning visitors, a page drawn for a visit
    // tells the browser it was here, once analytics is allowed, so its next
    // visit reads as returning (page_audience.php).
    if (!pg_page_fact_background($email)) {
        pg_audience_returning_touch();
    }

    // ── Custom PHP marker expansion ─────────────────────────────────────────────
    // Visual-designer `custom_php` content nodes are emitted as `<!--pg-custom-php:BASE64-->`
    // markers. Eval them here so the PHP runs at page-render time (fresh state every request).
    // Runs AFTER shared_refs expansion so PHP snippets living INSIDE a shared component also
    // get executed (shared expansion may splice in new markers from shared_components.tree_json).
    if (strpos($content, '<!--pg-custom-php:') !== false) {
        $content = _expand_custom_php($content);
    }

    // ── Scripts the drawn blocks bring ──────────────────────────────────────────
    // The blocks below carry a marker and no script; each pass adds its file
    // once, when the page holds the marker and the file is not there yet. The
    // passes run here, once every shared component and widget is drawn in, and
    // once more after a common region made a shared component or a designed
    // pop-up is drawn (further down), so a block in those gets its script too.
    // $rich_text false: the editor for designed forms was already decided.
    $pg_block_scripts = function ($content, $rich_text = true) use ($email, $page_id, $style_layout) {
        // ── Theme switcher ──────────────────────────────────────────────────────────
        // A theme switcher carries no script of its own. Checked once every shared
        // component and widget is drawn in, so a switcher in a shared component -
        // of this design or of another one - brings the file as surely as one
        // placed on the page (pg_theme_switcher_inject()). Not in an e-mail.
        if (!$email && strpos($content, 'data-pg-theme-switcher') !== false && function_exists('pg_theme_switcher_inject')) {
            $content = pg_theme_switcher_inject($content);
        }

        // ── Sideways rows ───────────────────────────────────────────────────────────
        // The previous / next buttons of a row marked data-pg-scroller carry no
        // script either; the row brings it (pg_scroller_inject()), checked once
        // everything is drawn in. Not in an e-mail.
        if (!$email && stripos($content, 'data-pg-scroller') !== false && function_exists('pg_scroller_inject')) {
            $content = pg_scroller_inject($content);
        }

        // ── Back to top and Scroll progress ─────────────────────────────────────────
        // Both, and a menu's scroll rows, carry a marker and no script; the page brings it
        // (pg_page_scroll_inject()), checked once everything is drawn in. Not in
        // an e-mail.
        if (!$email && stripos($content, 'data-pg-') !== false && function_exists('pg_page_scroll_inject')) {
            $content = pg_page_scroll_inject($content);
        }

        // ── Turning object ──────────────────────────────────────────────────────────
        // Its box carries data-pg-turn and no script; the page brings it
        // (pg_turning_object_inject()), checked once everything is drawn in. The
        // module loads only for such a page. Not in an e-mail.
        if (!$email && stripos($content, 'data-pg-turn') !== false) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/turning_object.php');
            $content = pg_turning_object_inject($content);
        }

        // ── Listen ──────────────────────────────────────────────────────────────────
        // A "Listen" block carries data-pg-listen and no script; the page brings
        // the script and its labels (pg_listen_inject()), checked once everything
        // is drawn in. The module loads only for such a page. Not in an e-mail.
        if (!$email && stripos($content, 'data-pg-listen') !== false) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/listen.php');
            $content = pg_listen_inject($content);
        }

        // ── Map of places ───────────────────────────────────────────────────────────
        // The block carries data-pg-map and no script; the page brings the script,
        // its texts and the page's id (pg_place_list_inject()), and the script
        // asks places.php for the places. The module loads only for such a page.
        if (!$email && stripos($content, 'data-pg-map') !== false) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/place_list.php');
            $content = pg_place_list_inject($content, (int) $page_id);
        }

        // ── Course blocks ───────────────────────────────────────────────────────────
        // The learner's blocks carry data-pg-course, no script, and are hidden;
        // while the "Courses" switch is on the page brings the script and its
        // settings (pg_course_blocks_inject()), and the script asks
        // course_action.php for the member's view. The module loads only for
        // such a page. Not in an e-mail.
        if (!$email && stripos($content, 'data-pg-course') !== false) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/course_blocks.php');
            $content = pg_course_blocks_inject($content, (int) $page_id);
        }

        // ── Notify me ───────────────────────────────────────────────────────────────
        // A "Notify me" block carries data-pg-push, no script, and is hidden; while
        // visitor notifications are on the page brings the script and its settings
        // (pg_site_push_block_inject()), checked once everything is drawn in. The
        // module loads only for such a page. Not in an e-mail.
        if (!$email && stripos($content, 'data-pg-push') !== false) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_push_block.php');
            $content = pg_site_push_block_inject($content);
        }

        // ── Interactions ────────────────────────────────────────────────────────────
        // A node with an interaction carries data-pg-fx attributes, no script;
        // the page brings the head style and the script (pg_fx_inject()),
        // checked once everything is drawn in. Not in an e-mail.
        if (!$email && stripos($content, 'data-pg-fx') !== false && function_exists('pg_fx_inject')) {
            $content = pg_fx_inject($content);
        }

        // ── Responsive offcanvas ────────────────────────────────────────────────────
        // One that is a drawer below a width only: the page brings the rules that
        // show it from that width up. Not in an e-mail.
        if (!$email && strpos($content, 'offcanvas-') !== false && function_exists('pg_offcanvas_responsive_inject')) {
            $content = pg_offcanvas_responsive_inject($content);
        }

        // ── Overlined text ──────────────────────────────────────────────────────────
        // Bootstrap has no rule for the class the editor's Overline choice writes:
        // the page brings it (pg_overline_text_inject()). The module loads only
        // for such a page. Not in an e-mail.
        if (!$email && strpos($content, 'text-decoration-overline') !== false) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/overline_text.php');
            $content = pg_overline_text_inject($content);
        }

        // ── Sliders that play by themselves ─────────────────────────────────────────
        // Bootstrap turns such a carousel whatever the visitor asked for: the page
        // brings the script that keeps it still under reduced motion and holds it
        // while the keyboard is inside it. Not in an e-mail.
        if (!$email && stripos($content, 'data-bs-ride') !== false && function_exists('pg_carousel_calm_inject')) {
            $content = pg_carousel_calm_inject($content);
        }

        // ── Tooltips and popovers ───────────────────────────────────────────────────
        // Bootstrap starts neither by itself: a visual editor page holding a
        // tooltip (the panel's Tooltip option) or a popover gets the small script
        // that does (pg_bs_tips_inject()), checked once everything is drawn in.
        // A page with tabs gets it too: it shows the tab holding the address's
        // anchor, which Bootstrap does not.
        // Classic pages start their own. Not in an e-mail.
        if (!$email && $style_layout === 'visual_designer' && function_exists('pg_bs_tips_inject')) {
            $content = pg_bs_tips_inject($content);
        }

        // ── In-browser summary ──────────────────────────────────────────────────────
        // A form item view's button bound to the ai_summarize action brings the
        // script that summarizes the record with the browser's built-in AI
        // (pg_ai_summary_inject()), checked once everything is drawn in, the way
        // the theme switcher is. Not in an e-mail.
        if (!$email && strpos($content, 'data-pg-ai-summarize') !== false && function_exists('pg_ai_summary_inject')) {
            $content = pg_ai_summary_inject($content);
        }

        // ── Was this helpful? ───────────────────────────────────────────────────────
        // A form item view's Yes or No button (data-pg-kb-vote) brings the
        // script that shows them and sends the answer (pg_kb_vote_inject()),
        // checked once everything is drawn in. Not in an e-mail.
        if (!$email && strpos($content, 'data-pg-kb-vote=') !== false && function_exists('pg_kb_vote_inject')) {
            $content = pg_kb_vote_inject($content);
        }

        // ── A record's likes ────────────────────────────────────────────────────────
        // A form item view's like control a member may press brings the
        // script that sends the like in place (pg_record_like_inject()).
        if (!$email && strpos($content, 'data-pg-record-like-form=') !== false && function_exists('pg_record_like_inject')) {
            $content = pg_record_like_inject($content);
        }

        // ── Favourite hearts ────────────────────────────────────────────────────────
        // A catalog widget's heart (data-pg-wishlist) brings the script that
        // fills it from the visitor's list and saves to it (pg_wishlist_inject()),
        // checked once everything is drawn in. Not in an e-mail.
        if (!$email && strpos($content, 'data-pg-wishlist') !== false && function_exists('pg_wishlist_inject')) {
            $content = pg_wishlist_inject($content);
        }

        // ── Booking widget ──────────────────────────────────────────────────────────
        // A booking widget with services (data-pg-booking) brings its script
        // (pg_booking_widget_inject()); its calendar comes with the site's date
        // control, which the same attribute brings. Not in an e-mail.
        if (!$email && strpos($content, 'data-pg-booking=') !== false) {
            pg_widget_load('booking');
            $content = pg_booking_widget_inject($content);
        }

        // ── Rich-text editor for designed forms ─────────────────────────────────────
        // A designed form's rich-text text areas carry data-pg-rich-text; one
        // editor for all of them is loaded once everything is drawn in, so a
        // second form and a form inside a shared component are covered
        // (pg_cf_rich_text_inject()). Not in an e-mail, not in a background
        // render (the SEO pass, the editor's Preview, the search index).
        if (!$email && !pg_seo_rendering() && !(defined('UPDATE_SEARCH_INDEX') && UPDATE_SEARCH_INDEX === true)
            && $rich_text && strpos($content, 'data-pg-rich-text') !== false && function_exists('pg_cf_rich_text_inject')) {
            $content = pg_cf_rich_text_inject($content);
        }

        return $content;
    };
    $content = $pg_block_scripts($content);
    // Whether the first run met a designed form's rich-text area: its editor
    // is loaded once, so the second run leaves it alone.
    $pg_block_scripts_rich_text = (strpos($content, 'data-pg-rich-text') === false);

    // ── Colour mode ─────────────────────────────────────────────────────────────
    // The design's mode on <html>, with the few lines in <head> that let a
    // visitor's stored theme choice win (pg_design_color_mode_apply()). Not
    // in an e-mail.
    if (!$email && $pg_color_mode !== '') {
        $content = pg_design_color_mode_apply($content, $pg_color_mode);
    }
    // The look the design wears, on <html> (pg_design_look_attr_apply()).
    if (!$email && $pg_look_worn !== null) {
        $content = pg_design_look_attr_apply($content, $pg_look_worn);
    }

    // ── Search marking ──────────────────────────────────────────────────────────
    // A site search result that matched a search section links here with
    // ?highlight= and the section's anchor: the words are marked in yellow
    // inside the section (pg_search_highlight_inject()). The canonical
    // address leaves the parameter out, so the marked copy is never a page
    // of its own for a search engine.
    if (!$email && isset($_GET['highlight']) && is_scalar($_GET['highlight']) && trim((string)$_GET['highlight']) !== ''
        && function_exists('pg_search_highlight_inject')) {
        $content = pg_search_highlight_inject($content);
    }

    // ── Messages placeholder expansion ─────────────────────────────────────────
    // Visual-designer `messages` content nodes baked into style_code as
    // `<!--pg-messages-placeholder-->`. Replace with live session messages.
    // A placeholder may carry the node's alert look, dismiss button, class
    // and style (pg_messages_marker()).
    if (strpos($content, '<!--pg-messages-placeholder') !== false
        && preg_match('/' . pg_messages_marker_pattern() . '/', $content, $pg_messages_marker)) {
        $pg_messages_set  = pg_messages_marker_settings($pg_messages_marker[0]);
        $pg_messages_html = '';
        // An e-mail body, a background render (the editor's Preview, the SEO
        // pass) and the search index never show the session's messages.
        if (!$email && !pg_sw_messages_held_back() && !(defined('UPDATE_SEARCH_INDEX') && UPDATE_SEARCH_INDEX === true)
            && !empty($_SESSION['software']['liveforms']) && is_array($_SESSION['software']['liveforms'])) {
            // The boxes carry the classes liveform's own output_errors() /
            // output_notices() emit (software_error + alert alert-danger /
            // software_notice + alert alert-success / software_warning +
            // alert alert-warning). The session is read straight rather
            // than through liveform instances, which returned empty in some
            // session states.
            //
            // The session is only read here: a form further down still
            // needs its marks and typed values. What is printed is noted,
            // left out by the form's own region and taken away when the
            // request ends (pg_messages_shown_note()).
            foreach ($_SESSION['software']['liveforms'] as $lf_name => $lf_indexes) {
                if (!is_array($lf_indexes)) continue;
                foreach ($lf_indexes as $lf_idx => $lf_data) {
                    if (!is_array($lf_data)) continue;
                    // Errors (field by field), notices and warnings, as
                    // the widgets' Messages nodes print them.
                    $pg_messages_boxes = pg_messages_form_alerts($lf_data, $pg_messages_set, isset($pg_messages_set['class']) ? $pg_messages_set['class'] : '');
                    if ($pg_messages_boxes) {
                        pg_messages_shown_note($lf_name, $lf_idx, $lf_data);
                    }
                    $pg_messages_html .= implode('', $pg_messages_boxes);
                }
            }
        }
        // Replace ONLY the first marker with the messages HTML — system widgets
        // (catalog_item_view, catalog_listing) auto-prepend a marker so server-
        // side validation errors (e.g. "Lütfen bir alıcı seçin") surface on
        // the redirected page even when the designer didn't manually place a
        // messages region. Stripping the remaining markers prevents the same
        // alert from showing up multiple times when several widgets sit on
        // the same page.
        $content = preg_replace('/' . pg_messages_marker_pattern() . '/', pg_regex_replacement($pg_messages_html), $content, 1);
        $content = preg_replace('/' . pg_messages_marker_pattern() . '/', '', $content);
    }

    // While the visual designer asks for the page's regions
    // (pg_layout_regions_preview()), each region tag is wrapped in markers
    // naming its type, name and order; every pass below replaces the tag as
    // before and its output lands between them. Off in every other request.
    if (function_exists('pg_layout_region_marking') && pg_layout_region_marking()) {
        $content = pg_layout_region_mark_tags($content);
    }

    // Find all designer regions and replace them with their content.
    // We do the designer regions first, so that they can contain common regions,
    // page regions or etc. Those embedded regions will get replaced properly if we
    // first replace designer regions.  We also replace designer regions inside of other
    // designer regions in this block of code (only one level though).
    preg_match_all('/<cregion>.*?<\/cregion>/i', $content, $regions);

    // The regions the content names are read in one query, then the regions
    // those designer regions name in a second (pg_common_regions() keeps both
    // for the common region pass below).
    $cregion_rows = pg_common_regions(array_map('strip_tags', $regions[0]));
    $embedded_cregion_names = array();

    foreach ($cregion_rows as $row) {
        if (($row !== null) && ($row['cregion_designer_type'] == 'yes')) {
            preg_match_all('/<cregion>.*?<\/cregion>/i', $row['cregion_content'], $embedded_regions);
            $embedded_cregion_names = array_merge($embedded_cregion_names, array_map('strip_tags', $embedded_regions[0]));
        }
    }

    $embedded_cregion_rows = pg_common_regions($embedded_cregion_names);

    foreach ($regions[0] as $region) {
        $row = $cregion_rows[strip_tags($region)];

        // No region by that name: the tag stays as it is.
        if ($row === null) {
            continue;
        }

        $cregion_id = $row['cregion_id'];
        $cregion_content = $row['cregion_content'];
        $cregion_designer_type = $row['cregion_designer_type'];
        $cregion_name = $row['cregion_name'];

        // If this is a designer region, then continue to replace it.
        if ($cregion_designer_type == 'yes') {
            // Replace other designer regions that might exist inside this designer region.
            preg_match_all('/<cregion>.*?<\/cregion>/i', $cregion_content, $embedded_regions);
            foreach ($embedded_regions[0] as $embedded_region) {
                $row = $embedded_cregion_rows[strip_tags($embedded_region)];

                if ($row === null) {
                    continue;
                }

                $embedded_cregion_id = $row['cregion_id'];
                $embedded_cregion_content = $row['cregion_content'];
                $embedded_cregion_designer_type = $row['cregion_designer_type'];
                $embedded_cregion_name = $row['cregion_name'];

                // If this is a designer region, then continue to replace it.
                if ($embedded_cregion_designer_type == 'yes') {
                    // If mode is edit and user is at least a designer then add edit container.
                    if (($mode == 'edit') && ($user['role'] < 2)) {
                        // if cregion content is empty, then add some default content to resolve spacing issues
                        if ($embedded_cregion_content == '') {
                            $embedded_cregion_content = '<div style="padding: 5px">&nbsp;</div>';
                        }
                        
                        $embedded_cregion_content = '<div class="edit_mode" style="position: relative; outline: 1px dashed #c2185b;"><a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_designer_region.php?id=' . $embedded_cregion_id . '&send_to=' . h(urlencode(get_request_uri())) . '" class="software_pinegrap_inline_edit_button design" title="' . lang('Designer Region') . ': ' . h($embedded_cregion_name) . '">' . $edit_label . '</a>'. $embedded_cregion_content . '</div>';
                    }

                    $cregion_content = str_replace($embedded_region, $embedded_cregion_content, $cregion_content);
                }
            }

            // If mode is edit and user is at least a designer then add edit container.
            if (($mode == 'edit') && ($user['role'] < 2)) {
                // if cregion content is empty, then add some default content to resolve spacing issues
                if ($cregion_content == '') {
                    $cregion_content = '<div style="padding: 5px">&nbsp;</div>';
                }
                
                $cregion_content = '<div class="edit_mode" style="position: relative; outline: 1px dashed #c2185b;"><a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_designer_region.php?id=' . $cregion_id . '&send_to=' . h(urlencode(get_request_uri())) . '" class="software_pinegrap_inline_edit_button design" title="' . lang('Designer Region') . ': ' . h($cregion_name) . '">' . $edit_label . '</a>'. $cregion_content . '</div>';
            }

            $content = str_replace($region, $cregion_content, $content);
        }
    }

    // It is important that we parse for PHP & dynamic regions towards the top of this script,
    // before we prepare other content, because, for security reasons, we need to make sure there
    // is no user input in any of the content, in order to prevent someone from including malicious
    // PHP code.
    // 
    // We deal with PHP & dynamic regions after designer regions, so that designer regions
    // can include PHP & dynamic regions like styles can.

    // If PHP regions are enabled, and there is a PHP region in the content, then execute PHP code.
    if (defined('PHP_REGIONS') and PHP_REGIONS and strpos($content, '<?') !== false) {
        // What the code prints may depend on the visitor: never shared.
        if (function_exists('pg_page_cache_personal')) {
            pg_page_cache_personal('php_region');
        }

        ob_start();
        eval('?>' . $content);
        $content = ob_get_clean();
    }

    // If dynamic regions are enabled, then execute PHP code in them.
    if (defined('DYNAMIC_REGIONS') and DYNAMIC_REGIONS) {
        preg_match_all('/<dregion(.*?)>(.*?)<\/dregion>/i', $content, $dregions, PREG_SET_ORDER);
        if ($dregions) {
            foreach ($dregions as $key => $value) {
                $attribute_string = $dregions[$key][1];
                if ($attribute_string != '') {
                    preg_match('/"(.*?)"/', $attribute_string, $attribute_value);
                    $dregion_attribute = $attribute_value[1];
                }
                $dregion_name = $dregions[$key][2];

                if (function_exists('pg_page_cache_personal')) {
                    pg_page_cache_personal('dynamic_region');
                }

                $query = "SELECT dregion_code "
                        ."FROM dregion "
                        ."WHERE dregion_name = ?";
                $result = db_q($query, array((string) $dregion_name)) or output_error('Query failed');
                $row = mysqli_fetch_array($result);
                ob_start();
                eval(prepare_for_eval($row['dregion_code']));
                $dregion_output = ob_get_contents();
                ob_end_clean();
                $content = preg_replace('/<dregion.*?>.*?<\/dregion>/i', pg_regex_replacement($dregion_output), $content, 1);
            }
        }
    }

    // The address names a product or product group that is not there or not on
    // sale: the classic page types' own answer, which the page's system region
    // draws further down, or a designed page's (pg_sw_item_missing()). The
    // head is then the page's own and says nothing of the item: no address,
    // title, picture, description, feed or structured data.
    $pg_catalog_gone = false;

    if (!$email && (($page_type == 'catalog') || ($page_type == 'catalog detail'))
        && ((strpos($content, '<system></system>') !== false)
            || (strpos($content, '<system>' . $page_name . '</system>') !== false)
            || ((strpos($content, '<system') === false) && (strpos($content, '<!--pg-comments-block-->') !== false)))
    ) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');
        $pg_catalog_gone = pg_catalog_address_gone($page_type, $page_id);
    }

    $pg_item_gone = $pg_catalog_gone || (!$email && function_exists('pg_sw_item_missing') && pg_sw_item_missing());

    // Prepare canonical URL for canonical tag and social.
    
    $path = '';
    $query_string = '';

    // If this is the home page, then just set the path to the base path.
    if ($page_home == 'yes') {

        $path = PATH;

    // Otherwise if this is an error, then use the URL that the visitor requested, so that we
    // don't use the same canonical to the error page (e.g. /site-error) for all errors.
    // A designed page drawn as the error screen (pg_sw_error_context()) is one too: the
    // language pass builds the language links and the alternates from this address.
    } else if (($page_type == 'error')
        || (pg_sw_error_context() !== null)) {
        
        $path = pg_market_link_strip(REQUEST_URL);

    // Otherwise figure out the path and query string.
    } else {

        // if this page is a catalog or catalog detail page,
        // and there is an address name in the path,
        // then get the path in a specific way, because we can't use short links with an address name in the path
        if (
            (($page_type == 'catalog') || ($page_type == 'catalog detail'))
            && !$pg_item_gone
            && (isset($_GET['page']) && (mb_strpos($_GET['page'], '/') !== FALSE))
        ) {
            // get address name from the current path
            $address_name = mb_substr(mb_substr($_GET['page'], mb_strpos($_GET['page'], '/')), 1);
            
            // set the path
            $path = PATH . encode_url_path($page_name) . '/' . encode_url_path($address_name);

        // Otherwise if a pretty URL path is set, then that means this is a form item view
        // with a pretty URL (e.g. /blog/happy-holidays), so prepare path in a different way.
        } else if (defined('PRETTY_URL_PATH') == true) {
            $path = PATH . PRETTY_URL_PATH;
            
        // Otherwise, just use the page name for the path.
        } else {
            $path = PATH . encode_url_path($page_name);
        }
        
        // get the query string differently based on the page type
        switch ($page_type) {
                
            case 'form item view':

                // If the current request is not using a pretty URL,
                // and if a reference code is in the query string,
                // the add it to the query string
                if (
                    (defined('PRETTY_URL_PATH') == false)
                    && (isset($_GET['r']) == TRUE)
                    && is_string($_GET['r'])
                ) {
                    $query_string = '?r=' . urlencode($_GET['r']);
                }

                break;

            case 'form list view':

                // If there is a specific page number for this page, then use it.
                // Only a whole number above 1 names a later page.
                if (($pg_canonical_page = pg_canonical_page_number($_GET[$page_id . '_page_number'] ?? null)) > 0) {
                    $query_string = '?' . $page_id . '_page_number=' . $pg_canonical_page;

                // Otherwise if there is a general page number, then use it.
                } else if (($pg_canonical_page = pg_canonical_page_number($_GET['page_number'] ?? null)) > 0) {
                    $query_string = '?page_number=' . $pg_canonical_page;
                }

                break;

            case 'calendar event view':

                // if there is an id in the query string, then add it to the query string
                if ((isset($_GET['id']) == TRUE) && is_string($_GET['id'])) {
                    $query_string = '?id=' . urlencode($_GET['id']);
                }
                
                // if there is a recurrence number in the query string, then add it to the query string
                if ((isset($_GET['recurrence_number']) == TRUE) && is_string($_GET['recurrence_number'])) {
                    // if there are no other values in the query string so far, then add question mark
                    if ($query_string == '') {
                        $query_string .= '?';
                        
                    // else there are other values in the query string, so add ampersand
                    } else {
                        $query_string .= '&';
                    }
                    
                    // add recurrence number to the query string
                    $query_string .= 'recurrence_number=' . urlencode($_GET['recurrence_number']);
                }

                break;

            case 'photo gallery':

                // if a folder id is in the query string, the add it to the query string.
                // Only a whole number is a folder id: anything else (?folder_id[]=x,
                // ?folder_id=abc, an empty value) is ignored, so the address stays plain.
                if (
                    isset($_GET['folder_id'])
                    && is_string($_GET['folder_id'])
                    && (filter_var($_GET['folder_id'], FILTER_VALIDATE_INT, array('options' => array('min_range' => 1))) !== false)
                ) {
                    $query_string = '?folder_id=' . (int) $_GET['folder_id'];
                }

                break;

            case 'search results':

                // If there is a specific query for this page, then use it.
                // A query sent as an array (?query[]=x) is ignored, as on the
                // search results themselves: trim() refused it with an error page.
                if (isset($_GET[$page_id . '_query']) && is_string($_GET[$page_id . '_query']) && $_GET[$page_id . '_query'] != '') {
                    $query_string = '?' . $page_id . '_query=' . urlencode(trim($_GET[$page_id . '_query']));

                // Otherwise if there is a general query, then use it.
                } else if (isset($_GET['query']) && is_string($_GET['query']) && $_GET['query'] != '') {
                    $query_string = '?query=' . urlencode(trim($_GET['query']));
                }

                break;
        }
    }

    // A page built in the visual editor that shows one product, product
    // group or record through a system widget is that item's page: the
    // item's address, not the bare page's, is canonical, and the title and
    // description further below are the item's (pg_sw_page_item()).
    $pg_sw_item = null;

    if (($page_type == 'standard') && ($email == FALSE) && function_exists('pg_sw_page_item')) {
        $pg_sw_item = pg_sw_page_item($page_id, $page_name, ($page_home == 'yes'));

        if (is_array($pg_sw_item)) {
            $path = $pg_sw_item['path'];
            $query_string = $pg_sw_item['query'];

        // A list that took its records from a value in the address (an
        // author's or a tag's archive) is that address: the applied
        // parameters and the later page it showed stay in it.
        } elseif (function_exists('pg_sw_url_filter_query')
            && (($pg_sw_url_filter_query = pg_sw_url_filter_query(pg_sw_url_filter_state())) !== '')
        ) {
            $query_string = '?' . $pg_sw_url_filter_query;
        }
    }

    // A later page of a large product group is an address of its own, on the home
    // page too: the page shown, so a number past the end names the last. Only the
    // classic catalog, which fills the page's own system region, is asked: the
    // designed Catalog widget pages by a number of items of its own. A group that is
    // not there or not on sale, and a shop switched off, list nothing.
    if (!$email && ($page_type == 'catalog') && !$pg_item_gone && !pg_shop_off_page_feed($page_type)
        && ((strpos($content, '<system></system>') !== false) || (strpos($content, '<system>' . $page_name . '</system>') !== false))
    ) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog_pages.php');
        $pg_catalog_later_page = pg_catalog_browse_later_page($page_id, (string) ($_GET['page'] ?? ''));

        if ($pg_catalog_later_page['page'] > 0) {
            $query_string = '?page_number=' . $pg_catalog_later_page['page'];
        }
    }

    $canonical_url = URL_SCHEME . HOSTNAME_SETTING . $path . $query_string;

    // We purposely replace the designer regions up above, before we prepare the JS
    // below that needs to be injected, because the designer might have placed
    // various tags like the </head> tag in the designer region and we look for
    // those tags below to choose the placement for the injected JS.

    // if this is not an e-mail page, then prepare and add frontend javascript to page content
    if ($email == FALSE) {

        // If environment is development then output JS variable for that, so in other areas
        // we know whether to load .src or .min JS files.

        $software_environment = '';

        if (pg_development_mode()) {
            $software_environment = 'var software_environment = "development";';
        }

        // How money is written on this site (separators, the visitor's
        // symbol and rate), so the scripts that redraw a price write it the
        // way the server does.
        if (function_exists('pg_money_format_json')) {
            $software_environment .= ' var software_money_format = ' . pg_money_format_json() . ';';
        }

        $output_kiosk_javascript = '';

        // If kiosk mode is enabled then output javascript variable for that.
        if (isset($_SESSION['software']['kiosk']['enabled']) && ($_SESSION['software']['kiosk']['enabled'] ?? '') == true) {
            if (($_SESSION['software']['kiosk']['activity'] ?? '') == true) {
                $output_kiosk_activity_value = 'true';
            } else {
                $output_kiosk_activity_value = 'false';
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/fn/kiosk.php');
            $kiosk_defaults = pg_kiosk_defaults();

            $output_kiosk_javascript =
                'var software_kiosk = true;
            var software_kiosk_activity = ' . $output_kiosk_activity_value . ';
            var software_kiosk_inactivity_time = ' . escape_javascript(($_SESSION['software']['kiosk']['inactivity_time'] ?? '')) . ';
            var software_kiosk_dialog_time = ' . escape_javascript(($_SESSION['software']['kiosk']['dialog_time'] ?? '')) . ';
            var software_kiosk_dialog_message = "' . escape_javascript(pg_kiosk_text($_SESSION['software']['kiosk'], 'dialog_message', $kiosk_defaults)) . '";
            var software_kiosk_continue_button_label = "' . escape_javascript(pg_kiosk_text($_SESSION['software']['kiosk'], 'continue_button_label', $kiosk_defaults)) . '";
            var software_kiosk_logout_button_label = "' . escape_javascript(pg_kiosk_text($_SESSION['software']['kiosk'], 'logout_button_label', $kiosk_defaults)) . '";';

            $output_kiosk_javascript .= pg_kiosk_leave_script() . pg_kiosk_keep_alive_script(
                PATH . SOFTWARE_DIRECTORY . '/kiosk.php?action=keep_alive',
                pg_kiosk_start_url(PATH . SOFTWARE_DIRECTORY . '/kiosk.php', $_SESSION['software']['kiosk'], $kiosk_defaults),
                (int) ini_get('session.gc_maxlifetime')
            );
        }

        $output_edit_region_code = '';
        
        // if the mode is edit, then output the includes and css that is needed for the edit region dialog
        if ($mode == 'edit') {
            // The image editor's loader, for the edit buttons on the pictures
            // (includes/fn/content.php, frontend.src.js).
            pg_picture_load();
            $output_edit_region_code .= pg_image_editor_includes();
            $output_edit_region_code .=
                '<link rel="stylesheet" type="text/css" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/Jquery/ui/jquery-ui.theme.' . ENVIRONMENT_SUFFIX . '.css" />
                ' . get_wysiwyg_editor_code(array('software_edit_region_textarea'), $activate_editors = false, $page_folder, $edit_region_dialog = TRUE, $style_theme_name) . '
                <script type="text/javascript">var software_editor_content = \'\';</script>
                <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.3/font/bootstrap-icons.css">
                <style type="text/css">
                    .submit-primary
                    {
                        color: #fff !important;
                        background: #3e6b0e url(' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/images/submit_primary_background.png) top repeat-x !important;
                        border: 1px solid #000 !important;
                        padding: .25em .5em !important;
                        font-size: 13px !important;
                        text-decoration: none !important;
                        -moz-border-radius: 5px !important;
                        -webkit-border-radius: 5px !important;
                        border-radius: 5px !important;
                    }
                    
                    .submit-secondary
                    {
                        color: #000 !important;
                        background: #d1d1d1 url(' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/images/submit_secondary_background.png) top repeat-x !important;
                        border: 1px solid !important;
                        padding: .25em .5em !important;
                        font-size: 13px !important;
                        text-decoration: none !important;
                        -moz-border-radius: 5px !important;
                        -webkit-border-radius: 5px !important;
                        border-radius: 5px !important;
                    }
                </style>';
        }
        
        $output_lightbox_includes = '';
        
        // if this is a photo gallery, then output the lightbox includes
        if ($page_type == 'photo gallery') {
            $output_lightbox_includes = '<script type="text/javascript" src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/lightbox/jquery.lightbox-0.5.js"></script><link rel="stylesheet" type="text/css" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/lightbox/jquery.lightbox-0.5.css" />';
        }

        // With the CDN on, jQuery and jQuery UI come from code.jquery.com,
        // pinned by Subresource Integrity; the local copy under
        // assets/lib/Jquery/ui is the same jQuery UI release (1.13.3, the
        // fix for CVE-2022-31160 in 1.13.2 included).
        if ((defined('CDN') == false) || (CDN == true)) {
            $output_jquery = '
            <link rel="stylesheet" type="text/css" href="https://code.jquery.com/ui/1.13.3/themes/base/jquery-ui.min.css" integrity="sha384-/sabCyiqgk1iEAFRWfrrAxK3GOpHCGe5cImfsl4N9OuY5ye83XpTAmFnMA27d7xw" crossorigin="anonymous"/>
            <script type="text/javascript" src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha384-1H217gwSVyLSIfaLxHbE7dRb3v4mYCKbpQvzx0cegeju1MVsGrX5xXxAvs/HgeFs" crossorigin="anonymous"></script>
            <script type="text/javascript" src="https://code.jquery.com/ui/1.13.3/jquery-ui.min.js" integrity="sha384-oVpH0DXO9nadZxTmPSQo3YwWqfN/Up9aRDHCxLrw8A2LjkFNcM/XILw4KGMaL95z" crossorigin="anonymous"></script>';
            // else CDN is disabled, so use local jQuery and MDI
        } else {
            $output_jquery = '
            <link rel="stylesheet" type="text/css" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/Jquery/ui/jquery-ui.min.css" />
            <script type="text/javascript" src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/Jquery/jquery.min.js"></script>
            <script type="text/javascript" src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/Jquery/ui/jquery-ui.min.js"></script>';
        }

        //if user is logged in than output login translates
        $output_restricted_area_translates = '';
        if(isset($_SESSION['sessionusername']) != false){
            $output_restricted_area_translates = '
                "Deactivate Fullscreen Mode":"' . lang('Deactivate Fullscreen Mode') . '",
                "Activate Fullscreen Mode":"' . lang('Activate Fullscreen Mode') . '",
                "Page Region":"' . lang('Page Region') . '",
                "Common Region":"' . lang('Common Region') . '",
                "System Region Header":"' . lang('System Region Header') . '",
                "System Region Footer":"' . lang('System Region Footer') . '",
                "Your updates have been <strong>canceled</strong>":"' . lang('Your updates have been <strong>canceled</strong>') . '",
                "Your updates have been <strong>saved</strong>.":"' . lang('Your updates have been <strong>saved</strong>.') . '",
                "WARNING: If you leave this page, then your unsaved changes will be lost.":"' . lang('WARNING: If you leave this page, then your unsaved changes will be lost.') . '",
                "Saving... (please wait)":"' . lang('Saving... (please wait)') . '",
                "Sorry, your updates could not be saved. Please try again later.":"' . lang('Sorry, your updates could not be saved. Please try again later.') . '",
                "Save current page edits":"' . lang('Save current page edits') . '",
                "Cancel current page edits.":"' . lang('Cancel current page edits.') . '",
                "Edit in Artifact Canvas":"' . lang('Edit in Artifact Canvas') . '",';
        }


        // The start/end "pinegrap dynamic code" comments below are used by the
        // import feature to know which content to remove.

        $output_javascript_and_css =
        '
        <!-- Start Pinegrap dynamic code -->
        <script>
            var software_path = "' . escape_javascript(PATH) . '";
            var software_directory = "' . escape_javascript(SOFTWARE_DIRECTORY) . '";
            var software_system_language = "' . escape_javascript(lang(array('info'=>''))) . '";
            var software_token = "' . ($email ? '' : ($_SESSION['software']['token'] ?? '')) . '";
            var software_device_type = "' . $device_type . '";
            var software_page_id = ' . $page_id . ';
            var translate ={
                "Sorry, we don\'t have any verified addresses for that Country.":"' . lang('Sorry, we don\'t have any verified addresses for that Country.') . '",
                "Sorry, we don\'t have any verified addresses for that State.":"' . lang('Sorry, we don\'t have any verified addresses for that State.') . '",
                "The shipping address fields have been updated with":"' . lang('The shipping address fields have been updated with') . '",
                "The shipping methods cannot be read now. They will be asked for again when there is a connection.":"' . escape_javascript(lang('The shipping methods cannot be read now. They will be asked for again when there is a connection.')) . '",
                "Remove Advanced Search":"' . lang('Remove Advanced Search') . '",
                "Add Advanced Search":"' . lang('Add Advanced Search') . '",
                "Attribute Helper":"' . lang('Attribute Helper') . '",
                "Copy to Clipboard":"' . lang('Copy to Clipboard') . '",
                "Cancel":"' . lang('Cancel') . '",
                "Close":"' . lang('Close') . '",
                "Image {var:1} of {var:2}":"' . escape_javascript(lang('Image {var:1} of {var:2}')) . '",
                "Notice":"' . lang('Notice') . '",
                "Error":"' . lang('Error') . '",
                "An error occurred":"' . lang('An error occurred') . '",
                "Rich-text Editor":"' . lang('Rich-text Editor') . '",
                "Share":"' . lang('Share') . '",
                "products matched":"' . lang('products matched') . '",
                "product matched":"' . lang('product matched') . '",
                "Please make a choice before the time runs out":"' . lang('Please make a choice before the time runs out') . '",
                "seconds":"' . lang('seconds') . '",
                "There is no connection. This page starts again as soon as it is back.":"' . escape_javascript(lang('There is no connection. This page starts again as soon as it is back.')) . '",
                "WARNING: If you leave this page, then your content will NOT be added.":"' . lang('WARNING: If you leave this page, then your content will NOT be added.') . '",' . $output_restricted_area_translates . '
            };
            ' . $software_environment . '
            ' . $output_kiosk_javascript . '
        </script>
        ' . $output_jquery . '
        ' . $output_edit_region_code . '
        <script  src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/frontend.' . ENVIRONMENT_SUFFIX . '.js?v=' . @filemtime(dirname(__FILE__) . '/frontend.' . ENVIRONMENT_SUFFIX . '.js') . '"></script>
        <script defer src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_send_once.js?v=' . @filemtime(dirname(__FILE__) . '/assets/js/pg_send_once.js') . '" data-text="' . h(lang('It is being sent. Please wait, there is no need to press again.')) . '" data-offline="' . h(lang('There is no connection. What you typed is still here; send it again when the connection is back.')) . '"></script>
        ' . $output_lightbox_includes . '
        <!-- End Pinegrap dynamic code -->';

        // If there is a <stylesheet></stylesheet> tag, then add JavaScript and CSS after that tag for performance reasons.
        // We are outputting the JavaScript after the stylesheet in order to increase performance.
        // There might be problems with putting this code right before the </head>.
        // For example an administrator might have added their own jQuery version and it might only work
        // if our jQuery is outputted first. Eventually, we should look into outputting this code
        // right before the </body> tag for the best performance, however we can't do this currently
        // because JavaScript calls appear in the HTML code that is outputted before the </body>
        // (e.g. pop-up and accordion menus)
        if (preg_match('/<stylesheet><\/stylesheet>/i', $content) != 0) {
            $content = preg_replace('/(<stylesheet><\/stylesheet>)/i', '$1' . pg_regex_replacement($output_javascript_and_css), $content);
        
        // else if there is a head tag, then add JavaScript and CSS after that tag
        } else if (preg_match('/<head\b.*?>/i', $content) != 0) {
            $content = preg_replace('/(<head\b.*?>)/i', '$1' . pg_regex_replacement($output_javascript_and_css), $content);
            
        // else if there is a body tag, then add JavaScript and CSS after that tag
        } else if (preg_match('/<body.*?>/i', $content) != 0) {
            $content = preg_replace('/(<body.*?>)/i', '$1' . pg_regex_replacement($output_javascript_and_css), $content);

        // else a stylesheet, head, or body tag was not found so if mode is edit
        // then add JavaScript and CSS to the beginning of the content
        // we only want to add JavaScript and CSS if mode is edit, because the page might be outputting
        // an XML file (e.g. sitemap.xml) where we don't want JavaScript or CSS outputted
        } else if ($mode == 'edit') {
            $content = $output_javascript_and_css . $content;
        }
        
        // if Google Analytics is enabled and there is a Web Property ID, then add Google Analytics JavaScript.
        // Not in a background render (the SEO pass, the prototype frame): that is nobody's visit, and the
        // tag would report a page view with the address the render was asked by.
        // A stored ID that is not a Google tag ID prints no tag at all: it
        // would break the script address and the inline script.
        // An ID stored in lower case before the form took it in upper case.
        // None while staff act as the customer: their browsing, and the order
        // they place, are no visit of the customer's.
        $google_analytics_tag_id = strtoupper(pg_ga_tag_id(GOOGLE_ANALYTICS_WEB_PROPERTY_ID));

        if ((GOOGLE_ANALYTICS == TRUE) && ($google_analytics_tag_id !== '') && !pg_seo_rendering()
            && !pg_consent_staff_session($_SESSION['software'] ?? null)) {

            $output_ecommerce_tracking_data = '';

            // If this is an order receipt and this visitor has completed an order,
            // then output ecommerce data for Google Analytics.
            if (
                ($page_type == 'order receipt')
                && (isset($_SESSION['ecommerce']['completed_order_id']) == TRUE)
            ) {

                $completed_order_id = (int) $_SESSION['ecommerce']['completed_order_id'];

                require_once(PG_FUNCTIONS_DIR . '/includes/fn/google_analytics.php');

                // The order's amounts are in the currency it was charged in
                // (pg_ga_purchase_event()), so that currency is read with them,
                // and what tells an order a move of the base has not reached.
                $order = db_item(
                    "SELECT
                        id,
                        status,
                        order_number,
                        order_date,
                        total,
                        tax,
                        shipping" . (pg_schema_has('orders', 'charged_currency') ? ",
                        charged_currency" : "") . "
                    FROM orders
                    WHERE id = '" . $completed_order_id . "'");

                $sql_recurring_start_date = "";

                // If the payment service is not ClearCommerce, then prepare to get recurring order items
                // where start date is less than or equal to order date.
                if (
                    (ECOMMERCE_CREDIT_DEBIT_CARD == FALSE)
                    || (ECOMMERCE_PAYMENT_GATEWAY != 'ClearCommerce')
                ) {
                    $sql_recurring_start_date = "|| (order_items.recurring_start_date <= '" . date('Y-m-d', (int) ($order['order_date'] ?? 0)) . "')";
                }
                
                // Get order items that appear in today's charges (i.e. does not include future charges for recurring products,
                // because Google Analytics does not support that).
                // If there are multiple order items for the same product (e.g. multiple recipients),
                // then they will be grouped together, because Google requires that.
                // This code has an issue where the data might not be correct if there are multiple order items for the same product,
                // and the price is different for the order items because of offers that are only allowed to affect one recipient.
                // Google Analytics does not have a solution for this issue.
                $order_items = db_items(
                    "SELECT
                        order_items.product_name,
                        products.short_description,
                        products.image_name as image_name,
                        products.brand as brand,
                        products.mpn as mpn,
                        products.gtin as gtin,   
                        order_items.price,
                        SUM(order_items.quantity) AS quantity
                    FROM order_items
                    LEFT JOIN products ON order_items.product_id = products.id
                    WHERE
                        (order_items.order_id = '" . $completed_order_id . "')
                        AND
                        (
                            (order_items.recurring_payment_period = '')
                            " . $sql_recurring_start_date . "
                        )
                    GROUP BY order_items.product_id
                    ORDER BY order_items.id ASC");

                $output_ecommerce_tracking_data .= pg_ga_purchase_event($order, $order_items, BASE_CURRENCY_CODE, ORGANIZATION_NAME);
            }
            $output_google_analytics =
                '<!-- Google tag (gtag.js) -->' . "\n" .
                '<script async src="https://www.googletagmanager.com/gtag/js?id=' . h(rawurlencode($google_analytics_tag_id)) . '"></script>' . "\n" .
                '<script>' . "\n" .
                '    window.dataLayer = window.dataLayer || [];' . "\n" .
                '    function gtag(){dataLayer.push(arguments);}' . "\n" .
                '    gtag(\'js\', new Date());' . "\n" .
                '    gtag(\'config\', \'' . escape_javascript($google_analytics_tag_id) . '\');' . "\n" .
                    $output_ecommerce_tracking_data .
                '</script>';

            // With cookie consent on, the tag waits as an inert script until
            // the visitor allows statistics (includes/fn/consent.php), unless
            // the site measures refusing visitors without cookies and the
            // page gets the Consent Mode default (denied) ahead of the tag.
            // The purchase event goes with it: it names no person. A page the
            // page cache may keep holds the tag for everybody.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/google_analytics.php');

            if (!pg_ga_tag_runs(
                pg_consent_drawn_allows('analytics'),
                pg_ga_cookieless_active(),
                pg_consent_default_reaches($content, $mode != 'edit')
            )) {
                $output_google_analytics = pg_consent_hold_scripts($output_google_analytics, 'analytics');
            }

            // We are using stristr instead of mb_stristr because mb_stristr requires PHP 5.2,
            // and we still have some sites on PHP 5.1 (probably won't cause any utf-8 issue).
            
            // if </head> is in the HTML, place Google Analytics code before </head> (this is recommended by Google)
            // we are not going to output Google Analytics code if there is no closing head, body, or html tag, because the page might contain some other type of data (e.g. XML)
            if (stristr($content, '</head>')) {
                $content = preg_replace('/<\/head>/i', pg_regex_replacement($output_google_analytics) . '</head>', $content);
            
            // if </body> is in the HTML, place Google Analytics code before </body>
            } else if (stristr($content, '</body>')) {
                $content = preg_replace('/<\/body>/i', pg_regex_replacement($output_google_analytics) . '</body>', $content);
                
            // else if </html> is in the HTML, place Google Analytics code before </html>
            } elseif (stristr($content, '</html>')) {
                $content = preg_replace('/<\/html>/i', pg_regex_replacement($output_google_analytics) . '</html>', $content);
            }
        }
        
        // if the mode is edit, then output the edit region content form and the function call that initializes the dialog box to the bottom of the HTML document
        if ($mode == 'edit') {
            include_once('liveform.class.php');
            $liveform_region_content = new liveform('region_content');
            
            // prepare the text editor and dialog for output
            $output_text_editor_content = 
                '<div id="software_edit_region_dialog">
                    <form action="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/save_region_content.php" method="post">
                        ' . get_token_field() . '
                        ' . $liveform_region_content->output_field(array('type'=>'hidden', 'id'=>'page_id', 'name'=>'page_id', 'value'=>$page_id)) . '
                        ' . $liveform_region_content->output_field(array('type'=>'hidden', 'id'=>'region_type', 'name'=>'region_type')) . '
                        ' . $liveform_region_content->output_field(array('type'=>'hidden', 'id'=>'region_id', 'name'=>'region_id')) . '
                        ' . $liveform_region_content->output_field(array('type'=>'hidden', 'id'=>'region_order', 'name'=>'region_order')) . '
                        ' . $liveform_region_content->output_field(array('type' => 'hidden', 'name' => 'collection', 'value' => $collection)) . '
                        ' . $liveform_region_content->output_field(array('type'=>'hidden', 'name'=>'send_to', 'value'=>get_request_uri())) . '
                        <div style="margin-bottom: 1.5em;">' . $liveform_region_content->output_field(array('type'=>'textarea', 'id'=>'software_edit_region_textarea', 'name'=>'region_content', 'value'=>'', 'style'=>'visibility: hidden')) . '</div>
                        <div><button type="submit" name="submit" value="Save" class="submit-primary">' . lang('Save') . '</button>&nbsp;&nbsp;&nbsp;<input type="button" name="cancel" value="Cancel" onclick="software_$(software_$(\'#software_edit_region_dialog\')[0]).dialog(\'close\')" class="submit-secondary"></div>
                    </form>
                </div>
                <script type="text/javascript">software_initialize_edit_region_dialog()</script>';

            // We are using stristr instead of mb_stristr because mb_stristr requires PHP 5.2,
            // and we still have some sites on PHP 5.1 (probably won't cause any utf-8 issue).
            
            // if </body> is in the HTML, place rich-text editor before </body>
            if (stristr($content, '</body>')) {
                $content = preg_replace('/<\/body>/i', pg_regex_replacement($output_text_editor_content) . '</body>', $content);
                
            // else if </html> is in the HTML, place rich-text editor before </html>
            } elseif (stristr($content, '</html>')) {
                $content = preg_replace('/<\/html>/i', pg_regex_replacement($output_text_editor_content) . '</html>', $content);
                
            // else HTML does not contain </body> or </html>, so just place rich-text editor at the end of the content
            } else {
                $content .= $output_text_editor_content;
            }
            
            $liveform_region_content->remove_form();
        }

        // The cookie notice, last, so it can see every script the page holds
        // back for consent. Not while editing: the editor is staff's own view.
        // Not in a background render (the search index, the SEO pass): no
        // visitor sees it, and its text would count as every page's content.
        if ($mode != 'edit' && !pg_seo_rendering()
            && !(defined('UPDATE_SEARCH_INDEX') && UPDATE_SEARCH_INDEX === true)) {
            $content = pg_consent_inject($content);
        }
    }

    // Find all if tags and replace them with content.
    // If tags allow blocks of content to only be outputted
    // if a visitor has view access to a particular folder.
    // Also an else tag can be added if visitor does not have access.
    // If tags might be used in the future for other types of checks.
    preg_match_all('/<if\s(.*?)>(.*?)<\/if>\s*(<else>(.*?)<\/else>)?/is', $content, $if_tags, PREG_SET_ORDER);

    foreach ($if_tags as $tag) {
        // If the if tag contains "view-access" then we know it is an if tag
        // that we need to deal with.  We only support that type of if tag for now.
        if (mb_strpos(mb_strtolower($tag[1]), 'view-access') !== false) {
            $if_content = '';

            // Get folder id.
            // A tag without the attribute has no id; edit mode says so below.
            $folder_id = preg_match('/folder-id="(.*?)"/is', $tag[1], $folder_id_match) ? trim($folder_id_match[1]) : '';

            // If a folder id was found, then check if folder exists.
            if ($folder_id) {
                $original_folder_id = $folder_id;

                $folder_id = db_value("SELECT folder_id FROM folder WHERE folder_id = '" . escape($folder_id) . "'");

                // If folder exists, then check if visitor has view access to the folder.
                if ($folder_id) {
                    // If visitor has view access to folder,
                    // then allow the visitor to see this content.
                    if (check_view_access($folder_id) == true) {
                        $if_content = $tag[2];

                    // Otherwise the visitor does not have view access,
                    // so if there is an else tag, then output content for it.
                    } else if (isset($tag[4]) && $tag[4] != '') {
                        $if_content = $tag[4];
                    }

                // Otherwise the folder does not exist, so if the user is in edit mode,
                // then output error.
                } else if ($mode == 'edit') {
                    $if_content ='<div style="color:red;">' . lang(array('string'=>'Sorry, a folder could not be found for the folder id ("{var:1}") in the if tag. An incorrect folder id might have been entered or the folder might have been deleted since the if tag was added. Please use the following format: {var:2}','vars'=>array(h($original_folder_id), h('<if view-access folder-id="123">' . lang('content') . '</if>') ) )) . '</div>';
                }
                
            // Otherwise a folder id was not found, so if the user is in edit mode,
            // then output error.
            } else if ($mode == 'edit') {
                $if_content ='<div style="color:red;">' . lang(array('string'=>'Sorry, the if tag is missing a folder id. Please use the following format: {var:1}','vars'=>h('<if view-access folder-id="123">' . lang('content') . '</if>') )) . '</div>';
            }

            // Replace the if tag with the appropriate content.
            $content = str_replace($tag[0], $if_content, $content);
        }
    }

    // If ads are enabled, then replace ad tags with ad content.
    if (ADS === true) {
        // assume that we don't need to include dynamic ad region javascript files, until we find out otherwise
        $include_dynamic_ad_region_javascript_files = false;

        // replace ad regions with ads
        preg_match_all('/<ad>.*?<\/ad>/i', $content, $regions);
        foreach ($regions[0] as $region) {
            $ad_region_name = strip_tags($region);
            
            // get ad region information
            $query =
                "SELECT
                    id,
                    display_type,
                    transition_type,
                    transition_duration,
                    slideshow,
                    slideshow_interval,
                    slideshow_continuous
                FROM ad_regions
                WHERE name = ?";
            $result = db_q($query, array((string) $ad_region_name)) or output_error('Query failed.');
            
            $ad_region_content = '';
            
            // if an ad region was found, then continue to get content for ad region
            if (mysqli_num_rows($result) > 0) {
                $row = mysqli_fetch_assoc($result);
                
                $ad_region_id = $row['id'];
                $ad_region_display_type = $row['display_type'];
                $ad_region_transition_type = $row['transition_type'];
                $ad_region_transition_duration = $row['transition_duration'];
                $ad_region_slideshow = $row['slideshow'];
                $ad_region_slideshow_interval = pg_ad_region_interval_seconds($row['slideshow_interval']);
                $ad_region_slideshow_continuous = $row['slideshow_continuous'];
                
                // if this is a static ad region, then prepare content for static ad region
                if ($ad_region_display_type == 'static') {
                    // Get a random ad that is assigned to this ad region
                    $query =
                        "SELECT
                            id,
                            name,
                            content
                        FROM ads
                        WHERE ad_region_id = ?
                        ORDER BY RAND()
                        LIMIT 1";
                    $result = db_q($query, array((string) $ad_region_id)) or output_error('Query failed.');
                    
                    $ad_content = '';
                    
                    // if an ad was found, then continue to get content for ad region
                    if (mysqli_num_rows($result) > 0) {
                        $row = mysqli_fetch_assoc($result);
                        $ad_id = $row['id'];
                        $ad_name = $row['name'];
                        $ad_content = $row['content'];
                        
                        // if mode is edit, and user is at least a manager or if they have access to edit the containing ad region, then add edit button for images and edit button for ad
                        if (($mode == 'edit') && (($user['role'] < 3) || (in_array($ad_region_id, get_items_user_can_edit('ad_regions', $user['id'])) == true))) {
                            // add edit button for images
                            $ad_content = add_edit_button_for_images('ad', $ad_id, $ad_content);
                            
                            // add edit button for ad
                            $ad_content =
                                '<div class="edit_mode" style="position: relative; outline: 1px dashed #788207;">
                                    <a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_ad.php?id=' . $ad_id . '&send_to=' . h(urlencode(get_request_uri())) . '"class="software_pinegrap_inline_edit_button ads" title="' . lang('Ad') . ': ' . h($ad_name) . '">' . $edit_label . '</a>
                                    ' . $ad_content . '
                                </div>';
                        }
                    }
                    
                    $ad_region_content = '<div id="software_ad_region_' . $ad_region_name . '" class="software_ad_region_static">' . $ad_content . '</div>';
                    
                // else this is a dynamic ad region, so prepare content for dynamic ad region
                } else {
                    $output_ad_region_javascript_initialization = '';
                    $output_ad_region_interior_content = '';
                    
                    // get ads that are assigned to this ad region
                    $query =
                        "SELECT
                            id,
                            name,
                            content,
                            caption,
                            label,
                            sort_order
                        FROM ads
                        WHERE ad_region_id = ?
                        ORDER BY sort_order ASC";
                    $result = db_q($query, array((string) $ad_region_id)) or output_error('Query failed.');
                    
                    // if an ad was found, then continue to get content for ad region
                    if (mysqli_num_rows($result) > 0) {
                        // prepare javascript value for slideshow
                        if ($ad_region_slideshow == 1) {
                            $output_ad_region_slideshow_javascript_value = 'true';
                        } else {
                            $output_ad_region_slideshow_javascript_value = 'false';
                        }

                        // Prepare JavaScript value for slideshow continuous.
                        if ($ad_region_slideshow_continuous == 1) {
                            $output_ad_region_slideshow_continuous_javascript_value = 'true';
                        } else {
                            $output_ad_region_slideshow_continuous_javascript_value = 'false';
                        }
                        
                        // prepare javascript initialization
                        $output_ad_region_javascript_initialization = '<script type="text/javascript">software_initialize_dynamic_ad_region("' . $ad_region_name . '", "' . $ad_region_transition_type . '", ' . $ad_region_transition_duration . ', ' . $output_ad_region_slideshow_javascript_value . ', ' . $ad_region_slideshow_interval . ', ' . $output_ad_region_slideshow_continuous_javascript_value . ');</script>' . "\n";
                        
                        $ads = array();
                        
                        // assume that a sort order does not exist until we find out otherwise (we will use this later to determine if the order should be random)
                        $sort_order_exists = false;
                        
                        // loop through results in order to add ads to array
                        while($row = mysqli_fetch_assoc($result)) {
                            $ads[] = $row;
                            
                            // if there is a sort order, then remember that
                            if ($row['sort_order'] != 0) {
                                $sort_order_exists = true;
                            }
                        }
                        
                        // if a sort order does not exist, then the order should be random, so randomize the array
                        if ($sort_order_exists == false) {
                            shuffle($ads);
                        }
                        
                        $output_ad_region_menu_items = '';
                        $output_ad_region_ads = '';
                        $output_ad_region_captions = '';
                        
                        // loop through the ads in order to prepare content for them
                        foreach ($ads as $ad) {
                            // if there is a label, then prepare menu item
                            if ($ad['label'] != '') {
                                $output_ad_region_menu_items .= '<li><a href="#software_ad_' . $ad['id'] . '">' . h($ad['label']) . '</a></li>' . "\n";
                            } else {
                                $output_ad_region_menu_items .= '<li><a href="#software_ad_' . $ad['id'] . '"></a></li>' . "\n";
                            }
                            
                            // if mode is edit, and user is at least a manager or if they have access to edit the containing ad region, then add edit button for images and edit button for ad
                            if (($mode == 'edit') && (($user['role'] < 3) || (in_array($ad_region_id, get_items_user_can_edit('ad_regions', $user['id'])) == true))) {
                                // add edit button for images
                                $ad['content'] = add_edit_button_for_images('ad', $ad['id'], $ad['content']);
                                
                                // add edit button for ad
                                // we had to remove "position: relative; " from the first line below
                                // because it was interfering with the transition effect for the dynamic ad region
                                $ad['content'] =
                                    '<div style="border: 1px dashed #788207">
                                        <a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_ad.php?id=' . $ad['id'] . '&send_to=' . h(urlencode(get_request_uri())) . '"class="software_pinegrap_inline_edit_button ads" title="' . lang('Ad') . ': ' . h($ad['name']) . '">' . $edit_label . '</a>
                                        ' . $ad['content'] . '
                                    </div>';
                            }
                            
                            $output_ad_region_ads .= '<div class="item" id="software_ad_' . $ad['id'] . '">' . $ad['content'] . '</div>' . "\n";

                            // If there is a caption for this ad, then output it.
                            if ($ad['caption'] != '') {
                                $output_ad_region_captions .=
                                    '<div id="software_ad_' . $ad['id'] . '_caption" class="caption">
                                        <div class="caption_content">
                                            ' . $ad['caption'] . '
                                        </div>
                                    </div>';
                            }
                        }
                        
                        // if the transition type is slide, then add the ads container to the ads,
                        // and remember that we need to include dynamic ad region javascript files
                        if ($ad_region_transition_type == 'slide') {
                            $output_ad_region_ads = 
                                '<div class="items">
                                    ' . $output_ad_region_ads . '
                                </div>';
                            
                            // remember that we need to include dynamic ad region javascript files
                            $include_dynamic_ad_region_javascript_files = true;
                        }

                        $output_previous_and_next_buttons = '';

                        // If there is more than one ad, then output previous and next buttons.
                        if (count($ads) > 1) {
                            $output_previous_and_next_buttons =
                                '<a class="previous" title="' . lang('Previous') . '"></a>
                                <a class="next" title="' . lang('Next') . '"></a>';
                        }
                        
                        $output_ad_region_interior_content =
                            '<div class="items_container">
                                ' . $output_ad_region_ads . '
                            </div>
                            ' . $output_ad_region_captions . '
                            <ul class="menu">
                                ' . $output_ad_region_menu_items . '
                            </ul>
                            ' . $output_previous_and_next_buttons;
                    }
                    
                    $ad_region_content =
                        $output_ad_region_javascript_initialization . '
                        <div id="software_ad_region_' . $ad_region_name . '" class="software_ad_region_dynamic">
                            ' . $output_ad_region_interior_content . '
                        </div>';
                }
                
                // if mode is edit, and user is at least a manager or if they have access to edit the containing ad region, then add edit container
                if (($mode == 'edit') && (($user['role'] < 3) || (in_array($ad_region_id, get_items_user_can_edit('ad_regions', $user['id'])) == true))) {
                    $ad_region_content =
                        '<div class="edit_mode" style="position: relative; outline: 1px dashed #c2185b;">
                            <a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_ad_region.php?id=' . $ad_region_id . '&send_to=' . h(urlencode(get_request_uri())) . '"class="software_pinegrap_inline_edit_button design" title="' . lang('Ad Region') . ': ' . h($ad_region_name) . '">' . $edit_label . '</a>
                            <div style="padding: 0">' . $ad_region_content . '</div>
                        </div>';
                }
            }
            
            // replace the ad region tag with the ad region content
            $content = preg_replace('/<ad>.*?<\/ad>/i', pg_regex_replacement($ad_region_content), $content, 1);
        }

        // if we need to include dynamic ad region javascript files, then do so
        if ($include_dynamic_ad_region_javascript_files == true) {
            $dynamic_ad_region_javascript_includes =
                '<script type="text/javascript" src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/Jquery/jquery.scrollTo-1.4.2.min.js"></script>
                <script type="text/javascript" src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/lib/Jquery/jquery.serialScroll-1.2.3b.min.js"></script>' . "\n";
            
            $content = preg_replace('/(<\/head>)/i', pg_regex_replacement($dynamic_ad_region_javascript_includes) . '$1', $content);
        }
    }
    
    // The cart region waits until the System Regions below are drawn: the cart
    // and the express order price the lines while they are drawn.
    $cart_region_placeholder = '';
    if (ECOMMERCE == true) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_header_late.php');
        list($content, $cart_region_placeholder) = pg_cart_region_hold($content);
    }
    
    // replace login region with login form
    preg_match_all('/<login>.*?<\/login>/i', $content, $regions);
    foreach ($regions[0] as $region) {
        $login_region_name = strip_tags($region);
        
        $login_region_content = '';
        
        // get login region id
        $query = "SELECT id FROM login_regions WHERE name = ?";
        $result = db_q($query, array((string) $login_region_name)) or output_error('Query failed');
        
        // if a login region was found, then get login region content
        if (mysqli_num_rows($result) > 0) {
            $row = mysqli_fetch_assoc($result);
            $login_region_id = $row['id'];
            $login_region_content = get_login_region_content($login_region_id);
        }
        
        // replace the login tags with the software login form
        $content = preg_replace('/<login>.*?<\/login>/i', pg_regex_replacement($login_region_content), $content, 1);
    }
    
    // replace code with menus
    preg_match_all('/<menu>.*?<\/menu>/i', $content, $regions);
    foreach ($regions[0] as $region) {
        $menu_name = strip_tags($region);
        $query =
            "SELECT
                id,
                name,
                effect,
                first_level_popup_position,
                second_level_popup_position
            FROM menus
            WHERE name = ?";
        $result = db_q($query, array((string) $menu_name)) or output_error('Query failed.');
        
        $menu_content = '';
        
        // if a menu was found, then get menu content
        if (mysqli_num_rows($result) > 0) {
            $row = mysqli_fetch_assoc($result);
            $menu_id = $row['id'];
            
            // The first item by id, among those the visitor sees, that links to this page:
            // it is marked as the current one and tells an accordion menu what to open.
            // Only one item is marked, because the accordion's script assumes there is
            // one current item and would not close the others.
            $menu_tree = pg_menu_tree($menu_id);
            $current_menu_item_id = pg_menu_shown_current_id(
                $menu_tree['children'] ? call_user_func_array('array_merge', array_values($menu_tree['children'])) : array(),
                $page_id,
                function ($folder_id) { return check_view_access($folder_id) == true; },
                'pg_menu_page_offline');
            
            // Only a manager or a user granted this menu edits its items: the
            // pencils and the edit frame open screens that refuse anyone else.
            $menu_editable = ($mode == 'edit') && (($user['role'] < 3) || in_array($menu_id, get_items_user_can_edit('menus', $user['id'])));
            $menu_item_edit_context = $menu_editable ? array('from' => 'pages', 'send_to' => get_request_uri()) : array();
            $menu_content .= get_menu_content($menu_id, 0, $current_menu_item_id, $menu_editable, $menu_item_edit_context);

            // If this page is not being e-mailed and it is a pop-up menu, then initialize pop-up menu.
            if ($email == FALSE) {
                $menu_content .= pg_menu_effect_script($row);
            }
            
            // if mode is edit, and user is at least a manager or if they have access to edit this menu, then add edit container
            if ($menu_editable) {
                $menu_content =
                    '<div class="edit_mode" style="position: relative; outline: 1px dashed #c2185b;">
                        <a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_menu_items.php?id=' . $menu_id . '&from=pages&send_to=' . h(urlencode(get_request_uri())) . '"class="software_pinegrap_inline_edit_button design" title="' . lang('Menu') . ': ' . h($menu_name) . '">' . $edit_label . '</a>
                        ' . $menu_content . '
                    </div>';
            }
        }
        
        // replace the menu tag with the menu content
        $content = preg_replace('/<menu>.*?<\/menu>/i', pg_regex_replacement($menu_content), $content, 1);
    }
    
    // replace code with menu sequence region
    preg_match_all('/<menu_sequence>.*?<\/menu_sequence>/i', $content, $regions);
    foreach ($regions[0] as $region) {
        $menu_name = strip_tags($region);
        $query = "SELECT id FROM menus WHERE name = ?";
        $result = db_q($query, array((string) $menu_name)) or output_error('Query failed.');
        
        $menu_sequence_content = '';
        
        // if a menu was found, then prepare and output the menu sequence region
        if (mysqli_num_rows($result) > 0) {
            $row = mysqli_fetch_assoc($result);
            $menu_id = $row['id'];
            
            $menu_sequence = Array();
            
            // get the menu sequence
            $menu_sequence = get_menu_sequence($menu_id);
            
            $current_menu_item = Array();
            $current_menu_item_array_index = 0;
            
            // loop through each menu item to find the menu item that correlates to this page
            foreach($menu_sequence as $key => $menu_item) {
                // if the menu item's link to page is equal to this page's name, then set the current menu item, and save it's array index
                if ($menu_item['link_page_name'] == $page_name) {
                    $current_menu_item = $menu_item;
                    $current_menu_item_array_index = $key;
                    break;
                }
            }
            
            // if there is a current menu item, then continue to prepare and output the menu sequence region
            if (empty($current_menu_item) == FALSE) {
                $output_links = '';
                
                // if there is a previous menu item, then output the previous link
                if (($current_menu_item_array_index > 0) && isset($menu_sequence[$current_menu_item_array_index - 1]) && (is_array($menu_sequence[$current_menu_item_array_index - 1]) == TRUE)) {
                    $output_links = '<a href="' . OUTPUT_PATH . h(encode_url_path($menu_sequence[$current_menu_item_array_index - 1]['link_page_name'])) . '" class="previous">&lt;</a>&nbsp;&nbsp;&nbsp;';
                }
                
                $next_menu_item_array_index = 0;
                
                // if there is a next menu item, then set it
                if (isset($menu_sequence[$current_menu_item_array_index + 1]) && (is_array($menu_sequence[$current_menu_item_array_index + 1]) == TRUE)) {
                    $next_menu_item_array_index = $current_menu_item_array_index + 1;
                }
                
                // build the output
                $menu_sequence_content = '<div class="software_menu_sequence">' . $output_links . '<a href="' . OUTPUT_PATH . h(encode_url_path($menu_sequence[$next_menu_item_array_index]['link_page_name'])) . '" class="next">&gt;</a></div>';
            }
        }
        
        // replace the menu tag with the menu content
        $content = preg_replace('/<menu_sequence>.*?<\/menu_sequence>/i', pg_regex_replacement($menu_sequence_content), $content, 1);
    }

    // If there is a mobile switch region, then determine if we should output mobile switch.
    if (preg_match('/<mobile_switch><\/mobile_switch>/i', $content) != 0) {
       
        // If mobile site setting is enabled, then output mobile switch.
        if (MOBILE == true) {
            $output_mobile_switch_class = '';
            $output_mobile_switch_device_type = '';
            $output_mobile_switch_label = '';

            // prepare parts of the mobile switch differently based on the device type
            switch ($requested_device_type) {
                case 'desktop':
                default:
                    $output_mobile_switch_class = 'software_mobile_switch_desktop';
                    $output_mobile_switch_device_type = 'mobile';
                    $output_mobile_switch_label = lang('Mobile Site');

                    break;
                
                case 'mobile':
                    $output_mobile_switch_class = 'software_mobile_switch_mobile';
                    $output_mobile_switch_device_type = 'desktop';
                    $output_mobile_switch_label = lang('Full Site');

                    break;
            }


            $output_mobile_switch = '<div class="software_mobile_switch ' . $output_mobile_switch_class . '"><a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/update_device_type.php?device_type=' . $output_mobile_switch_device_type . '&amp;send_to=' . h(urlencode(get_request_uri())) . get_token_query_string_field() . '" class="software_button_tiny_secondary">' . $output_mobile_switch_label . '</a></div>';

        // Otherwise the mobile site setting is disabled, so output nothing.
        } else  {
            $output_mobile_switch = '';
        }
       
        $content = preg_replace('/<mobile_switch><\/mobile_switch>/i', pg_regex_replacement($output_mobile_switch), $content);
    }
    
    // replace tag cloud region with a tag cloud
    preg_match_all('/<tcloud>.*?<\/tcloud>/i', $content, $regions);
    foreach ($regions[0] as $region) {
        pg_widget_load('tag_cloud');
        $search_results_page_name = strip_tags($region);
        
        // A page in the Drafts folder or the recycle bin is not on the site:
        // neither lookup takes it, so the region draws nothing, as it does
        // for an unknown name, instead of links visitors cannot open.

        // if the search results page name is blank, then use the first one on the site
        if ($search_results_page_name == '') {
            $query = "SELECT page_name FROM page WHERE page_type = 'search results'"
                . pg_tcw_on_site_page_sql(pg_page_off_site_folder_ids()) . " LIMIT 1";
            $result = mysqli_query(db::$con, $query) or output_error('Query failed');
            $row = mysqli_fetch_assoc($result);
            $search_results_page_name = $row['page_name'] ?? '';
        }
        
        // get search catalog items and product group id for this page
        $query = 
            "SELECT 
                page.page_id,
                page.page_name,
                search_results_pages.search_catalog_items, 
                search_results_pages.product_group_id,
                search_results_pages.catalog_detail_page_id
            FROM search_results_pages 
            LEFT JOIN page ON page.page_id = search_results_pages.page_id
            WHERE page_name = ?"
            . pg_tcw_on_site_page_sql(pg_page_off_site_folder_ids());
        $result = db_q($query, array((string) $search_results_page_name)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result) ?: array();
        $search_results_page_id = $row['page_id'] ?? '';
        $search_results_page_name = $row['page_name'] ?? '';
        $search_catalog_items = $row['search_catalog_items'] ?? '';
        $product_group_id = $row['product_group_id'] ?? '';
        $catalog_detail_page_id = $row['catalog_detail_page_id'] ?? '';
        
        $tag_cloud_content = '';
        
        // if there is a search results page name, then build the tag cloud
        if ($search_results_page_id != '') {
            $tag_cloud_keywords = array();
        
            // if the search results page is set to search products, then get tag cloud keywords for just catalog items (i.e. not pages)
            if ($search_catalog_items == 1) {
                $tag_cloud_keywords_xref = array();
                
                // get data from tag cloud xref table
                $query = "SELECT item_id, item_type FROM tag_cloud_keywords_xref WHERE search_results_page_id = ?";
                $result = db_q($query, array((string) $search_results_page_id)) or output_error('Query failed.');
                while ($row = mysqli_fetch_assoc($result)) {
                    $tag_cloud_keywords_xref[] = $row;
                }
                
                // if there is at least one tag cloud keyword xref, then prepare query to get tag cloud keywords
                if (count($tag_cloud_keywords_xref) > 0) {
                    $where = '';
                    
                    // loop through the tag cloud xref records to build an sql where statement
                    foreach ($tag_cloud_keywords_xref as $tag_cloud_keyword_xref) {
                        if ($where != '') {
                            $where .= ' OR ';
                        }
                        
                        $where .= "(item_id = '" . escape($tag_cloud_keyword_xref['item_id']) . "' AND item_type = '" . escape($tag_cloud_keyword_xref['item_type']) . "')";
                    }
                    
                    // get the top 25 keywords
                    $query =
                        "SELECT
                            keyword,
                            COUNT(keyword) AS count
                       FROM tag_cloud_keywords
                       WHERE ($where)" . pg_tcw_binned_item_sql(pg_catalog_bin_ready()) . "
                        GROUP BY keyword
                        ORDER BY
                           count DESC,
                           keyword ASC
                       LIMIT 25";
                    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
                    
                    while ($row = mysqli_fetch_assoc($result)) {
                        $tag_cloud_keywords[] = $row;
                    }
                }
            
            // else the search results page is set to not search products, so get tag cloud keywords for just pages
            } else {
                // the 25 keywords used most by the pages the visitor may view
                $tag_cloud_keywords = pg_tcw_merge_keywords(pg_tcw_page_keyword_counts(), array());
            }
            
            // if there is at least one tag cloud keyword, then output them
            if (count($tag_cloud_keywords) > 0) {
                // get the max and min font size percentage
                $max_font_size = 200;
                $min_font_size = 100;
                
                // get the max and min spread
                $max_spread = $tag_cloud_keywords[0]['count'];
                $min_spread = $tag_cloud_keywords[count($tag_cloud_keywords) - 1]['count'];
                
                // get the spread
                $spread = $max_spread - $min_spread;
                
                // initialize the step at one so that if there is not a spread, then the font size calculation will always return 100%
                $step = 1;
                
                // if the spread is not zero, then get the step
                if ($spread != 0) {
                    $step = ($max_font_size - $min_font_size) / ($spread);
                }
                
                // put the tag cloud keywords in alphabetical order
                usort($tag_cloud_keywords, function ($a, $b) {
                    return pg_geo_label_compare($a['keyword'], $b['keyword'], true);
                });
                
                // loop through the keywords and prepare them for output
                foreach ($tag_cloud_keywords as $tag_cloud_keyword) {
                    // if there is already a tag in the tag cloud content, then add a space for separation
                    if ($tag_cloud_content != '') {
                        $tag_cloud_content .= ' &nbsp; ';
                    }
                    
                    // get the font size for the keyword
                    $font_size = round($min_font_size + (($tag_cloud_keyword['count'] - $min_spread) * $step));
                    
                    // build the tag
                    $tag_cloud_content .= '<a href="' . OUTPUT_PATH . h(encode_url_path($search_results_page_name)) . '?query=' . h(urlencode($tag_cloud_keyword['keyword'])) . '" style="font-size: ' . $font_size . '% !important">' . h($tag_cloud_keyword['keyword']) . '</a>';
                }
                
                // build the tag cloud
                $tag_cloud_content = '<div class="software_tag_cloud">' . $tag_cloud_content . '</div>';
            }
        }
        
        // replace the tag cloud tags with the tag cloud
        $content = preg_replace('/<tcloud>.*?<\/tcloud>/i', pg_regex_replacement($tag_cloud_content), $content, 1);
    }
    
    // if there is a PDF region, then prepare PDF link
    if (preg_match('/<pdf><\/pdf>/i', $content) != 0) {
        // parse the current URL in order to prepare new PDF URL
        $parsed_url = parse_url(get_request_uri());
        
        // if there is a query string in the current URL, then add the pdf attribute to the query string
        if ((isset($parsed_url['query']) == true) && ($parsed_url['query'] != '')) {
            $query_string = '?' . $parsed_url['query'] . '&pdf=true';
            
        // else there is not a query string, so add one with pdf attribute
        } else {
            $query_string = '?pdf=true';
        }
        
        $pdf_link = '<div class="software_pdf_link"><a href="' . URL_SCHEME . HOSTNAME . h($parsed_url['path'] . $query_string) . '" target="_blank"><img src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/images/icon_pdf.gif" width="55" height="20" alt="' . lang('PDF Version') . '" title="' . lang('PDF Version') . '" border="0" /></a></div>';
        
        $content = preg_replace('/<pdf><\/pdf>/i', pg_regex_replacement($pdf_link), $content);
    }

    // Create an array to store data about RSS feeds, so that when we loop through system regions
    // we can add data for each feed so we will have it later when we need to output link tags in the head.
    $rss_feeds = array();

    // ── System-widget catalog RSS + structured data (JSON-LD) ──────────────────
    // Legacy RSS <link> autodiscovery and schema.org JSON-LD are only produced by
    // the whole-page-type-driven pipeline further below (page_type 'catalog' /
    // 'catalog detail', etc.) — a page built with the visual designer's "Katalog
    // Ürünleri" (catalog_listing) / "Ürün Detay" (catalog_item_view) system
    // widgets is page_type='standard' and never matches that gate, so it got
    // neither feature. This block extends both to those pages, using the exact
    // same product data + resolution rules the widget itself renders with (see
    // functions.php: _pg_find_system_widget_on_page and friends). Kept
    // independent of the per-system-region loop below rather than woven into
    // it, since that loop's shape assumes a legacy whole-page system region.
    // A catalog detail page whose layout has no System region draws its
    // product only through its catalog_item_view widget, so the widget's
    // Product block is its only structured data; with a real or synthetic
    // System region the classic 'catalog detail' case below writes it. Such
    // a page gets only that block: no feed link (the classic page announces
    // a feed only for a product group) and no Open Graph override (its Open
    // Graph comes from get_catalog_item_from_url()).
    $_pg_sw_detail_only = _pg_catalog_detail_widget_writes_jsonld($page_type, $content);
    if ($mode != 'edit' && ($page_type == 'standard' || $_pg_sw_detail_only)) {
        $_pg_sw_access_control_type = get_access_control_type($page_folder);
        if ($_pg_sw_access_control_type == 'public') {
            // One feed per page, chosen as get_page.php chooses it for
            // ?rss=true: a form widget (record page over list) before the
            // catalog widgets. The catalog structured data below does not
            // depend on which feed the page announces.
            $_pg_sw_form_feed      = (!$_pg_sw_detail_only && function_exists('pg_sw_page_form_feed_widget')) ? pg_sw_page_form_feed_widget($page_id) : null;
            // An address that names nothing has no feed and no structured
            // data of the catalog widgets.
            $_pg_sw_listing_widget = ($pg_item_gone || $_pg_sw_detail_only || pg_sw_feature_off('catalog_listing') !== '') ? null : _pg_find_system_widget_on_page($page_id, 'catalog_listing');
            $_pg_sw_item_widget    = $pg_item_gone ? null : _pg_find_system_widget_on_page($page_id, 'catalog_item_view');

            $_pg_sw_page_full  = isset($_GET['page']) ? (string)$_GET['page'] : '';
            $_pg_sw_slash      = mb_strpos($_pg_sw_page_full, '/');
            $_pg_sw_sub_path   = ($_pg_sw_slash !== false) ? mb_substr($_pg_sw_page_full, $_pg_sw_slash + 1) : '';
            $_pg_sw_title      = ($page_title != '') ? h(HOSTNAME_SETTING) . ' - ' . h(trim($page_title)) : h(HOSTNAME_SETTING) . ' - ' . h($page_name);
            $_pg_sw_structured_data_enabled = ((defined('STRUTURED_DATA') == FALSE) || (STRUTURED_DATA == TRUE));

            // The product whose Product block the page writes, the widget that
            // shows it and the address the block names.
            $_pg_sw_product = null;
            $_pg_sw_product_widget = null;
            $_pg_sw_product_url = '';

            // A list widget takes the page's feed and its address; an address
            // that names a product of the detail widget beside it is that
            // product's page all the same, and its structured data the
            // product's, not the list's.
            if ($_pg_sw_listing_widget && $_pg_sw_item_widget) {
                if ($_pg_sw_structured_data_enabled && ($page_home != 'yes')) {
                    pg_widget_load('catalog');
                    $_pg_sw_product = _pg_catalog_item_address_product($_pg_sw_item_widget['product_group_id']);
                }

                if (is_array($_pg_sw_product)) {
                    $_pg_sw_product_widget = $_pg_sw_item_widget;
                    $_pg_sw_product_url = URL_SCHEME . HOSTNAME_SETTING . PATH . encode_url_path($page_name)
                        . ((($_pg_sw_product['address_name'] ?? '') !== '') ? '/' . encode_url_path((string) $_pg_sw_product['address_name']) : '?pid=' . (int) $_pg_sw_product['id']);
                } else {
                    $_pg_sw_product = null;
                }

                $_pg_sw_item_widget = null;
            }

            if ($_pg_sw_form_feed) {
                // A list's feed for the value its address applied.
                $_pg_sw_feed_query = (($_pg_sw_form_feed['type'] === 'form_list_view') && function_exists('pg_sw_url_filter_query'))
                    ? pg_sw_url_filter_query(pg_sw_url_filter_state(), false) : '';
                // A record page announces the feed of the page that lists
                // its records, when one does (pg_sw_form_feed_list_channel()).
                $_pg_sw_feed_list = ($_pg_sw_form_feed['type'] === 'form_item_view' && function_exists('pg_sw_form_feed_list_channel'))
                    ? pg_sw_form_feed_list_channel($page_id) : null;
                $_pg_sw_feed_page_name = $_pg_sw_feed_list ? $_pg_sw_feed_list['page_name'] : $page_name;
                if ($_pg_sw_feed_list) {
                    // That page's feed of these records: ?rss=true, or
                    // ?list=<widget id>&rss=true for a further list.
                    $_pg_sw_feed_query = $_pg_sw_feed_list['query'];
                    $_pg_sw_title = h(HOSTNAME_SETTING) . ' - ' . h(trim($_pg_sw_feed_list['page_title']) !== '' ? trim($_pg_sw_feed_list['page_title']) : $_pg_sw_feed_page_name);
                }
                $rss_feeds[] = array(
                    'sort'         => 0,
                    'output_title' => $_pg_sw_title,
                    'output_url'   => OUTPUT_PATH . h(encode_url_path($_pg_sw_feed_page_name)) . '?' . h(($_pg_sw_feed_query !== '' ? $_pg_sw_feed_query . '&' : '') . 'rss=true'),
                );
            }

            if ($_pg_sw_listing_widget) {
                // Autodiscovery URL must follow the visitor DOWN the category
                // tree: on /<page>/<group-slug> the feed for that sub-category
                // is /<page>/<group-slug>?rss=true, not the catalog root's.
                // Legacy does the same (see the 'catalog' case further below,
                // which appends the address name before '?rss=true').
                if (!$_pg_sw_form_feed) {
                    $rss_feeds[] = array(
                        'sort'         => 0,
                        'output_title' => $_pg_sw_title,
                        'output_url'   => OUTPUT_PATH . h(encode_url_path($page_name))
                                          . ($_pg_sw_sub_path !== '' ? '/' . h($_pg_sw_sub_path) : '')
                                          . '?rss=true',
                    );
                }

                if ($_pg_sw_structured_data_enabled && !$_pg_sw_product) {
                    // The products the widget showed on the page asked for,
                    // in its order and number, at the addresses its cards
                    // link to; nothing when it showed none.
                    $_pg_sw_shown = pg_jsonld_list_shown($_pg_sw_listing_widget['widget_id']);
                    pg_widget_load('catalog');
                    $_pg_sw_jsonld = is_array($_pg_sw_shown)
                        ? _pg_build_catalog_listing_jsonld($_pg_sw_shown['products'], $page_name, $_pg_sw_shown['detail_page_name'])
                        : null;
                    if ($_pg_sw_jsonld) {
                        $content = preg_replace(
                            '/<\/head>/i',
                            pg_regex_replacement("\n<!-- Start Structured Data -->\n<script type=\"application/ld+json\">" . pg_jsonld_script_json(pg_jsonld_without_email($_pg_sw_jsonld, $pg_hide_email)) . "</script>\n<!-- End Structured Data -->\n") . '</head>',
                            $content,
                            1
                        );
                    }
                }
            } elseif ($_pg_sw_item_widget) {
                $_pg_sw_canonical_path = OUTPUT_PATH . encode_url_path($page_name) . ($_pg_sw_sub_path !== '' ? '/' . $_pg_sw_sub_path : '');

                if (!$_pg_sw_form_feed && !$_pg_sw_detail_only) {
                    $rss_feeds[] = array(
                        'sort'         => 0,
                        'output_title' => $_pg_sw_title,
                        'output_url'   => h($_pg_sw_canonical_path) . '?rss=true',
                    );
                }

                if ($_pg_sw_structured_data_enabled) {
                    pg_widget_load('catalog');
                    $_pg_sw_product = _pg_catalog_item_resolve_product($_pg_sw_item_widget['product_group_id']);
                    if (is_array($_pg_sw_product)) {
                        $_pg_sw_product_widget = $_pg_sw_item_widget;
                        $_pg_sw_product_url = (is_array($pg_sw_item) || $_pg_sw_detail_only) ? $canonical_url : URL_SCHEME . HOSTNAME_SETTING . $_pg_sw_canonical_path;

                        // Remembered for the Open Graph block far below: a
                        // widget-built product page shares with the product's
                        // picture and og:type=product, like its legacy twin,
                        // a product without a picture too.
                        if (!$_pg_sw_detail_only) {
                            $pg_og_sw_product_id = (int) ($_pg_sw_product['id'] ?? 0);
                            $pg_og_sw_product_image_name = pg_shop_picture_given($_pg_sw_product['image_name'] ?? '', $_pg_sw_product['id'] ?? 0);
                            $pg_og_sw_product = true;
                        }
                    }
                }
            }

            // A page with several lists announces each list's feed
            // (pg_sw_list_feed_links()): the one ?rss=true answers from
            // first, the others at ?list=<widget id>&rss=true. A record
            // page and a product page keep the one feed they announce.
            $_pg_sw_first_list_id = ($_pg_sw_form_feed && $_pg_sw_form_feed['type'] === 'form_list_view')
                ? (int)$_pg_sw_form_feed['widget']['id']
                : ((!$_pg_sw_form_feed && $_pg_sw_listing_widget) ? (int)$_pg_sw_listing_widget['widget_id'] : 0);
            // A page whose ?rss=true answers none of its lists (its first form
            // list is not public, and no catalog widget) announces each public
            // list at its list= address all the same.
            $_pg_sw_no_page_feed = (!$pg_item_gone && $_pg_sw_first_list_id === 0 && !$_pg_sw_form_feed && !$_pg_sw_listing_widget
                && !$_pg_sw_item_widget && !$_pg_sw_detail_only && count($rss_feeds) === 0);
            if (!$pg_item_gone && (($_pg_sw_first_list_id > 0 && count($rss_feeds) === 1) || $_pg_sw_no_page_feed) && function_exists('pg_sw_page_list_feeds')) {
                $_pg_sw_lists = array();
                foreach (pg_sw_page_list_feeds($page_id) as $_pg_sw_list) {
                    $_pg_sw_list['path'] = OUTPUT_PATH . h(encode_url_path($page_name));
                    if ($_pg_sw_list['kind'] === 'form') {
                        $_pg_sw_list['query'] = function_exists('pg_sw_url_filter_query') ? pg_sw_url_filter_query(pg_sw_url_filter_state(), false) : '';
                    } else {
                        // A catalog list's drill segment stays in its address.
                        $_pg_sw_list['path'] .= ($_pg_sw_sub_path !== '' ? '/' . h($_pg_sw_sub_path) : '');
                        $_pg_sw_list['query'] = '';
                    }
                    $_pg_sw_lists[] = $_pg_sw_list;
                }
                $rss_feeds = pg_sw_list_feed_links($_pg_sw_lists, $_pg_sw_no_page_feed
                    ? array('id' => 0, 'sort' => 0, 'output_title' => $_pg_sw_title, 'output_url' => '')
                    : array('id' => $_pg_sw_first_list_id) + $rss_feeds[0], h(HOSTNAME_SETTING));
            }

            if (is_array($_pg_sw_product) && $_pg_sw_product_widget) {
                $_pg_sw_product_id = isset($_pg_sw_product['id']) ? $_pg_sw_product['id'] : 0;
                // The page that lists the product and opens it here: the
                // breadcrumb's middle step, and its group, when the widget
                // names none, the root of the product's category.
                $_pg_sw_list_page = pg_product_list_page($page_id);
                $_pg_sw_category_root = ((int) $_pg_sw_product_widget['product_group_id'] > 0)
                    ? (int) $_pg_sw_product_widget['product_group_id']
                    : ($_pg_sw_list_page ? (int) $_pg_sw_list_page['root'] : 0);
                // A product's answered questions, while the page's
                // questions widget shows them.
                pg_widget_load('catalog');
                $_pg_sw_jsonld = _pg_build_product_jsonld($_pg_sw_product, $_pg_sw_product_url,
                    pg_comment_product_view_rating_shown($page_id, $_pg_sw_product_id),
                    pg_product_question_markup_shown($page_id, $_pg_sw_product_id) ? pg_product_question_jsonld($page_id, $_pg_sw_product_id) : array(),
                    $_pg_sw_category_root);
                // A meta description the shop wrote stays as it wrote it.
                $_pg_sw_jsonld = pg_jsonld_without_email($_pg_sw_jsonld, $pg_hide_email,
                    empty($_pg_sw_product['meta_description']) ? array() : array((string) ($_pg_sw_jsonld['description'] ?? '')));
                $_pg_sw_breadcrumb = pg_product_breadcrumb_jsonld($_pg_sw_list_page, $_pg_sw_jsonld['name'], $_pg_sw_product_url);
                $content = preg_replace(
                    '/<\/head>/i',
                    pg_regex_replacement("\n<!-- Start Structured Data -->\n<script type=\"application/ld+json\">" . pg_jsonld_script_json($_pg_sw_jsonld) . "</script>\n"
                        . ($_pg_sw_breadcrumb ? '<script type="application/ld+json">' . pg_jsonld_script_json($_pg_sw_breadcrumb) . "</script>\n" : '')
                        . "<!-- End Structured Data -->\n") . '</head>',
                    $content,
                    1
                );
            }

            // A form list's records as an ItemList (pg_sw_form_list_jsonld()),
            // on a page that shows no single record or product of its own.
            if ($_pg_sw_structured_data_enabled && !$_pg_sw_detail_only && !$_pg_sw_product
                && function_exists('pg_sw_form_list_jsonld')
                && !pg_sw_page_widget($page_id, 'form_item_view')
                && ($_pg_sw_form_list_jsonld = pg_sw_form_list_jsonld($page_id))
            ) {
                $content = preg_replace(
                    '/<\/head>/i',
                    pg_regex_replacement("\n<!-- Start Structured Data -->\n<script type=\"application/ld+json\">" . pg_jsonld_script_json(pg_jsonld_without_email($_pg_sw_form_list_jsonld, $pg_hide_email)) . "</script>\n<!-- End Structured Data -->\n") . '</head>',
                    $content,
                    1
                );
            }
        }
    }

    $inline_editing_region_count = 0;

    // Detect if the style has a comments_block placeholder.
    // When present, comments HTML is injected at the placeholder position
    // instead of being appended inside the system region output.
    $has_comments_block = (strpos($content, '<!--pg-comments-block-->') !== false);
    $comments_block_html = '';

    // If the style has a Comments Block but NO <system> region anywhere,
    // the comments rendering pipeline (which lives inside the foreach
    // below) never fires and the marker silently expands to nothing.
    // Inject a synthetic primary system region right before the marker so
    // the loop populates $comments_block_html. The synth region is wrapped
    // in marker comments so we can nuke its (unwanted) other output
    // after the loop completes — see the matching preg_replace below.
    // On a classic shop page whose own region is a widget now, a region of
    // another page (a footer's) does not stand for it.
    $injected_synth_system = false;
    if ($has_comments_block
        && ((strpos($content, '<system>') === false && strpos($content, '<system ') === false)
            || (($page_type == 'catalog' || $page_type == 'catalog detail')
                && strpos($content, '<system></system>') === false
                && strpos($content, '<system>' . $page_name . '</system>') === false))) {
        $content = str_replace(
            '<!--pg-comments-block-->',
            '<!--pg-synth-system-start--><system></system><!--pg-synth-system-end--><!--pg-comments-block-->',
            $content
        );
        $injected_synth_system = true;
    }

    // Set by a catalog or an order form system region below, and read after the
    // loop: null while no region has drawn one, as on a catalog detail page or
    // in a design without that region.
    $catalog_product_group_id = null;
    $order_form_product_group_id = null;

    // Read as text, each region is named where it stands (page_as_visitor.php).
    $content = pg_sw_drawn_regions($content, $page_type);

    // replace system region tags with system region content
    preg_match_all('/<system>.*?<\/system>/i', $content, $regions);
    foreach ($regions[0] as $region) {
        // get the system page name
        $system_page_name = strip_tags($region);
        
        $system_region_properties = array();
        
        // if the system page name is blank, then use the current page's info
        if ($system_page_name == '') {
            $system_region_properties['page_id'] = $page_id;
            $system_region_properties['page_name'] = $page_name;
            $system_region_properties['page_type'] = $page_type;
            $system_region_properties['comments'] = $comments;
            $system_region_properties['page_folder'] = $page_folder;
            $system_region_properties['page_title'] = $page_title;
            $system_region_properties['comments_label'] = $comments_label;
            $system_region_properties['comments_message'] = $comments_message;
            $system_region_properties['comments_rating'] = $comments_rating;
            $system_region_properties['comments_allow_new_comments'] = $comments_allow_new_comments;
            $system_region_properties['comments_disallow_new_comment_message'] = $comments_disallow_new_comment_message;
            $system_region_properties['comments_automatic_publish'] = $comments_automatic_publish;
            $system_region_properties['comments_allow_user_to_select_name'] = $comments_allow_user_to_select_name;
            $system_region_properties['comments_require_login_to_comment'] = $comments_require_login_to_comment;
            $system_region_properties['comments_allow_file_attachments'] = $comments_allow_file_attachments;
            $system_region_properties['comments_show_submitted_date_and_time'] = $comments_show_submitted_date_and_time;
            $system_region_properties['comments_administrator_email_to_email_address'] = $comments_administrator_email_to_email_address;
            $system_region_properties['comments_administrator_email_conditional_administrators'] = $comments_administrator_email_conditional_administrators;
            $system_region_properties['comments_submitter_email_page_id'] = $comments_submitter_email_page_id;
            $system_region_properties['comments_watcher_email_page_id'] = $comments_watcher_email_page_id;
            $system_region_properties['comments_watchers_managed_by_submitter'] = $comments_watchers_managed_by_submitter;
            $system_region_properties['system_region_header'] = $system_region_header;
            $system_region_properties['system_region_footer'] = $system_region_footer;
            
        // else the system page name is not blank, so get its page info
        } else {
            $query =
                "SELECT
                    page_id,
                    page_name,
                    page_type,
                    page_folder,
                    page_title,
                    layout_type,
                    page_style,
                    comments,
                    comments_label,
                    comments_message,
                    comments_rating,
                    comments_allow_new_comments,
                    comments_disallow_new_comment_message,
                    comments_automatic_publish,
                    comments_allow_user_to_select_name,
                    comments_require_login_to_comment,
                    comments_allow_file_attachments,
                    comments_show_submitted_date_and_time,
                    comments_administrator_email_to_email_address,
                    comments_administrator_email_conditional_administrators,
                    comments_submitter_email_page_id,
                    comments_watcher_email_page_id,
                    comments_watchers_managed_by_submitter,
                    system_region_header,
                    system_region_footer
                FROM page
                WHERE page_name = ?";
            $result = db_q($query, array((string) $system_page_name)) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);

            // No page by that name: it was deleted, or it is in the Recycle
            // Bin, which parks a binned page's name. The region has always
            // drawn nothing then; it is emptied here before the checks below
            // read the missing page's properties (a warning on every line).
            if (!$row) {
                $content = pg_system_region_fill($content, $system_page_name, '');
                continue;
            }

            $system_region_properties = $row;

            // A region that draws another page asks that page's right to
            // view. Who may not see it gets nothing in this place, as for a
            // page that is gone.
            if ($system_region_properties['page_id'] != $page_id) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');

                if (!pg_region_page_shown($system_region_properties['page_id'], $system_region_properties['page_folder'], $email && !empty($dynamic_properties['email_sent']))) {
                    $content = pg_system_region_fill($content, $system_page_name, '');
                    continue;
                }
            }
        }
        
        // init the primary system region variable to false until proven otherwise
        // this is used to output content only for the primary system region, ie system content variable
        $primary_system_region = FALSE;
        
        // if the system page id is equal to the page id, then this is the primary system region
        if ($system_region_properties['page_id'] == $page_id) {
            $primary_system_region = TRUE;
        }

        // assume that the visitor does not have edit access to this page, until we find out otherwise
        $edit_access = false;
        
        // if the visitor has edit access to this page, then remember that (we will use this is several places below)
        if (pg_page_edit_access($system_region_properties['page_id'], $system_region_properties['page_folder']) == true) {
            $edit_access = true;
        }
        
        $system_output = '';
        // Where the page type's own markup starts in $system_output: after
        // a secondary region's header.
        $pg_lbs_from = 0;
        $strutured_data_feeds = '';
        // if this is the primary system region
        // or this secondary system region's page type is valid,
        // then prepare system region content
        if (
            ($primary_system_region == TRUE)
            || ($system_region_properties['page_type'] == 'folder view')
            || ($system_region_properties['page_type'] == 'photo gallery')
            || ($system_region_properties['page_type'] == 'custom form')
            || ($system_region_properties['page_type'] == 'form list view')
            || ($system_region_properties['page_type'] == 'form view directory')
            || ($system_region_properties['page_type'] == 'calendar view')
            || ($system_region_properties['page_type'] == 'catalog')
            || ($system_region_properties['page_type'] == 'express order')
            || ($system_region_properties['page_type'] == 'order form')
            || ($system_region_properties['page_type'] == 'shopping cart')
            || ($system_region_properties['page_type'] == 'search results')
        ) {
            // if this system region is a secondary system region then add system region header
            if ($primary_system_region == FALSE) {
                $output_system_region_header = $system_region_properties['system_region_header'];

                // If the mode is edit and the user has edit access to this system region's page,
                // then add edit button for images and edit button for system region header.
                if (($mode == 'edit') && ($edit_access == true)) {
                    $inline_editing_region_count++;

                    // If content is empty, then add some default content so inline editor is not collapsed.
                    if ($output_system_region_header == '') {
                        $output_system_region_header = '<p>&nbsp;</p>';
                    }

                    $output_system_region_header =
                        '<div class="edit_mode" style="position: relative; outline: 1px dashed black;">
                            <div id="software_inline_editing_region_' . $inline_editing_region_count . '" class="software_system_region_header" title="' . lang('System Region Header') . ': ' . h($system_region_properties['page_name']) . '">
                                ' . $output_system_region_header . '
                            </div>
                            <script>software.inline_editing.init_region({container_id: "software_inline_editing_region_' . $inline_editing_region_count . '", type: "system_region_header", id: ' . $system_region_properties['page_id'] . ', count: ' . $inline_editing_region_count . '})</script>
                        </div>';

                // Otherwise the mode is not edit, so just wrap header with a container.
                } else {
                    $output_system_region_header = '<div class="software_system_region_header">' . $output_system_region_header . '</div>';
                }

                $system_output .= $output_system_region_header;
                $pg_lbs_from = strlen($system_output);
            }

            $access_control_type = '';

            // If this system region might have an RSS feed or social networking buttons,
            // then get access control type, because we will need it further below.
            // We want to find the access control now for performance reasons,
            // so that we don't get it multiple times, and so we only get it for system regions
            // that we need it for.  We don't show social buttons in edit mode in order to increase
            // performance for the editor.
            if (
                (
                    ($system_region_properties['page_type'] == 'form list view')
                    || ($system_region_properties['page_type'] == 'calendar view')
                    || ($system_region_properties['page_type'] == 'order form')
                    || ($system_region_properties['page_type'] == 'catalog')
                    || ($system_region_properties['page_type'] == 'catalog detail')
                )
                ||
                (
                    ($social_networking_enabled == TRUE)
                    && ($social_networking_position != 'disabled')
                    && ($email == FALSE)
                    && ($mode != 'edit')
                    && ($primary_system_region == TRUE)
                    &&
                    (
                        ($page_type == 'standard')
                        || ($page_type == 'folder view')
                        || ($page_type == 'photo gallery')
                        || ($page_type == 'custom form')
                        || ($page_type == 'form list view')
                        || ($page_type == 'form item view')
                        || ($page_type == 'form view directory')
                        || ($page_type == 'calendar view')
                        || ($page_type == 'calendar event view')
                        || ($page_type == 'catalog')
                        || ($page_type == 'catalog detail')
                        || ($page_type == 'order form')
                    )
                )
            ) {
                $access_control_type = get_access_control_type($system_region_properties['page_folder']);
            }

            $output_rss_url = '';

            // If this page has a page type that supports RSS and the page is public, then prepare RSS info.
            if (
                (
                    ($system_region_properties['page_type'] == 'form list view')
                    || ($system_region_properties['page_type'] == 'calendar view')
                    || ($system_region_properties['page_type'] == 'order form')
                    || ($system_region_properties['page_type'] == 'catalog')
                    || ($system_region_properties['page_type'] == 'catalog detail')
                )
                && ($access_control_type == 'public')
                && !pg_shop_off_page_feed($system_region_properties['page_type'])
                && !($pg_catalog_gone && $primary_system_region)
            ) {
                // Get RSS URL differently based on the page type.
                switch ($system_region_properties['page_type']) {
                    case 'form list view':
                        // Get the the custom form page id for this form list view.
                        $query =
                            "SELECT custom_form_page_id
                            FROM form_list_view_pages
                            WHERE
                                (page_id = ?)
                                AND (collection = 'a')";
                        $result = db_q($query, array((string) $system_region_properties['page_id'])) or output_error('Query failed.');
                        $row = mysqli_fetch_assoc($result);
                        $custom_form_page_id = $row['custom_form_page_id'];

                        // determine if there are any RSS fields for the custom form
                        $query = "SELECT COUNT(*) FROM form_fields WHERE (page_id = ?) AND (rss_field != '')";
                        $result = db_q($query, array((string) $custom_form_page_id)) or output_error('Query failed.');
                        $row = mysqli_fetch_row($result);
                        
                        // if there is at least one RSS field, then continue
                        if ($row[0] > 0) {
                            $output_rss_url = OUTPUT_PATH . h(encode_url_path($system_region_properties['page_name'])) . '?rss=true';
                        }
                        
                        break;
                        
                    case 'calendar view':
                    case 'order form':                    
                        $output_rss_url = OUTPUT_PATH . h(encode_url_path($system_region_properties['page_name'])) . '?rss=true';
                        break;
                        
                    case 'catalog':
                        // If the catalog is not searching, then output RSS button.
                        // It is asked the way the catalog reads its term: a blank
                        // or list query, the Clear button and an empty page query
                        // beside ?query=x all show the product group.
                        if (pg_catalog_search_term($system_region_properties['page_id'], get_layout_type($system_region_properties['page_id'])) == '') {
                            // if an address name has been passed in the current URL, then prepare RSS button link with address name
                            if (isset($_GET['page']) && (mb_strpos($_GET['page'], '/') !== FALSE)) {
                                // get address name
                                $address_name = mb_substr(mb_substr($_GET['page'], mb_strpos($_GET['page'], '/')), 1);
                                
                                $output_rss_url = OUTPUT_PATH . h(encode_url_path($system_region_properties['page_name'])) . '/' . h(encode_url_path($address_name)) . '?rss=true';
                                
                            // else an address name has not been passed in the current URL, so prepare RSS button with just the page name
                            } else {
                                $output_rss_url = OUTPUT_PATH . h(encode_url_path($system_region_properties['page_name'])) . '?rss=true';
                            }
                        }

                        // ── ItemList JSON-LD ────────────────────────────────
                        //
                        // The products the page lists, as get_catalog() lists
                        // them while browsing: the group's own products on the
                        // page shown, in its order; none while it shows search
                        // results. Built by the Catalog widget's builder.
                        // Gated up front rather than at the splice: with the
                        // setting off there is no reason to run the queries.
                        if (((defined('STRUTURED_DATA') == FALSE) || (STRUTURED_DATA == TRUE))
                            && (pg_catalog_search_term($system_region_properties['page_id'], get_layout_type($system_region_properties['page_id'])) == '')
                        ) {
                            // The page's own group. Zero has always meant the
                            // top-level group here - the sitemap builder reads
                            // it the same way - and the resolver then follows
                            // the drill segment in the URL, so a page at
                            // /catalog/group-address describes that group's
                            // list rather than the root's.
                            $legacy_catalog_info = db_item(
                                "SELECT
                                    catalog_pages.product_group_id,
                                    catalog_detail_page.page_name AS catalog_detail_page_name
                                FROM catalog_pages
                                LEFT JOIN page AS catalog_detail_page ON catalog_pages.catalog_detail_page_id = catalog_detail_page.page_id
                                WHERE catalog_pages.page_id = '" . e($system_region_properties['page_id']) . "'");

                            $legacy_catalog_group_id = (int) ($legacy_catalog_info['product_group_id'] ?? 0);

                            if ($legacy_catalog_group_id == 0) {
                                $legacy_catalog_group_id = (int) db_value("SELECT id FROM product_groups WHERE parent_id = '0' LIMIT 1");
                            }

                            pg_widget_load('catalog');
                            $legacy_catalog_group_id = _pg_catalog_listing_resolve_active_group($legacy_catalog_group_id, (string) ($_GET['page'] ?? ''));
                            require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog_pages.php');
                            $legacy_catalog_products = pg_catalog_browse_products($legacy_catalog_group_id, $_GET['page_number'] ?? null);

                            $jsonld = _pg_build_catalog_listing_jsonld(
                                (array) $legacy_catalog_products,
                                $system_region_properties['page_name'],
                                (string) ($legacy_catalog_info['catalog_detail_page_name'] ?? ''));

                            if ($jsonld) {
                                $jsonld = pg_jsonld_without_email($jsonld, $pg_hide_email);
                                $content = preg_replace(
                                    '/<\/head>/i',
                                    pg_regex_replacement(
                                        "\n<!-- Start Structured Data -->\n"
                                        . '<script type="application/ld+json">' . pg_jsonld_script_json($jsonld) . '</script>'
                                        . "\n<!-- End Structured Data -->\n") . '</head>',
                                    $content,
                                    1);
                            }

                            unset($jsonld);
                        }

                        break;
                        
                    case 'catalog detail':
                        // If there is a forward slash in the page name then determine if we should prepare the RSS URL.
                        if (isset($_GET['page']) && (mb_strpos($_GET['page'], '/') !== FALSE)) {
                            $item = get_catalog_item_from_url();

                            // if the item that is being viewed is a product group, then prepare RSS URL.
                            if ($item['type'] == 'product group') {
                                $output_rss_url = OUTPUT_PATH . h(encode_url_path($system_region_properties['page_name'])) . '/' . h(encode_url_path($item['address_name'])) . '?rss=true';
                            }
                        }
                        // ── Product / ItemList JSON-LD (rewritten 2026.4.4) ──
                        //
                        // The old block here concatenated JSON by hand and carried
                        // a hard-coded review/aggregateRating pair whose own
                        // comment admitted it was invented ("google require it so
                        // we set random"). Google asks for ONE of review,
                        // aggregateRating or offers - the Rich Results Test merely
                        // WARNS when offers stands alone - so the fabricated pair
                        // was never needed, and invented ratings are the kind of
                        // markup that draws a manual action. Rebuilt on arrays and
                        // json_encode: a product name with a quote in it used to
                        // make the whole block invalid JSON, silently dropped by
                        // every reader. priceValidUntil was d-m-Y, not ISO 8601.
                        $strutured_data_feeds = '';

                        // The RSS branch above only resolved the item when the URL
                        // carried a slash, yet the old JSON-LD read it regardless.
                        // The resolver is memoised per request, so asking again is
                        // free and makes this branch self-sufficient.
                        $item = get_catalog_item_from_url();

                        // A product page describes one Product.
                        if ((($item['id'] ?? '') != '') && (($item['type'] ?? '') == 'product')) {
                            $jsonld = array(
                                '@context' => 'https://schema.org/',
                                '@type'    => 'Product',
                                // The display name lives in short_description; the
                                // name column is the operator's stock code, which
                                // is what sku is for.
                                'name'     => ($item['short_description'] != '') ? pg_jsonld_page_text($item['short_description']) : $item['name'],
                            );

                            // The meta description, else the full one as
                            // text, as the Catalog Detail widget writes it.
                            if (($jsonld_description = pg_product_jsonld_description($item)) !== '') {
                                $jsonld['description'] = $jsonld_description;
                            }

                            if ($item['name'] != '') {
                                $jsonld['sku'] = $item['name'];
                            }

                            if ($item['brand'] != '') {
                                $jsonld['brand'] = array('@type' => 'Brand', 'name' => $item['brand']);
                            }

                            if ($item['mpn'] != '') {
                                $jsonld['mpn'] = $item['mpn'];
                            }

                            // Digits with a right check digit, or none:
                            // an ISBN is stored with its dashes.
                            $jsonld_gtin = pg_product_feed_gtin($item['gtin']);

                            if ($jsonld_gtin !== '') {
                                $jsonld['gtin'] = $jsonld_gtin;
                            }

                            // The offer price everybody gets is the price
                            // the page shows.
                            $jsonld_offer_ends = array();
                            $jsonld_offer_prices = get_discounted_product_prices(false, $jsonld_offer_ends);
                            $jsonld_offer_price = (is_array($jsonld_offer_prices) && isset($jsonld_offer_prices[$item['id']])) ? $jsonld_offer_prices[$item['id']] : null;
                            $jsonld_price = pg_product_jsonld_price($item['id'], (int) str_replace(',', '', $item['price']), $jsonld_offer_price,
                                $jsonld_offer_ends[$item['id']] ?? null, date('Y-m-d'));

                            // A donation whose amount the visitor types has no
                            // price to name: no offer, and none of the facts
                            // that ride on it.
                            if (!pg_catalog_product_open_amount($item)) {
                                $jsonld['offers'] = array(
                                    '@type'           => 'Offer',
                                    'url'             => $canonical_url,
                                    'priceCurrency'   => $jsonld_price['currency'],
                                    'price'           => sprintf('%01.2f', $jsonld_price['cents'] / 100),
                                    'itemCondition'   => 'https://schema.org/NewCondition',
                                ) + pg_product_jsonld_stock($item, date('Y-m-d'));

                                // Google's merchant listing facts (shipping, returns)
                                // ride on the offer; site-wide values from Settings,
                                // physical products only.
                                if (pg_merchant_jsonld_configured()) {
                                    $merchant_shippable = (int) db_value("SELECT shippable FROM products WHERE id = '" . e($item['id']) . "'");

                                    foreach (pg_product_merchant_jsonld_parts($merchant_shippable) as $merchant_key => $merchant_value) {
                                        $jsonld['offers'][$merchant_key] = $merchant_value;
                                    }
                                }
                            }

                            // The rating of the product's verified reviews, on
                            // the page that shows them with their stars: markup
                            // may only describe reviews a visitor can read here
                            // (includes/fn/reviews.php).
                            if (
                                ($system_region_properties['comments'] == '1')
                                && !empty($system_region_properties['comments_rating'])
                                && (($aggregate_rating = pg_review_product_aggregate_jsonld($item['id'])) !== null)
                            ) {
                                $jsonld['aggregateRating'] = $aggregate_rating;
                            }

                            // The picture and gallery, the category under the
                            // list page's group and a real end of the price, as
                            // the Catalog Detail widget writes them; then home >
                            // list page > product. Read only when written.
                            if ((defined('STRUTURED_DATA') == FALSE) || (STRUTURED_DATA == TRUE)) {
                                $jsonld_list_page = pg_product_list_page($system_region_properties['page_id']);

                                $jsonld = pg_product_jsonld_apply_parts($jsonld, array(
                                    'image'             => pg_product_jsonld_images($item['id'], $item['image_name']),
                                    'category'          => pg_product_jsonld_category($item['id'], $jsonld_list_page ? $jsonld_list_page['root'] : 0),
                                    'price_valid_until' => $jsonld_price['valid_until'],
                                    'unit_price'        => pg_product_jsonld_unit_price($item['id'], $jsonld_price),
                                    'meanings'          => pg_product_jsonld_meanings($item['id']),
                                ));

                                // A meta description the shop wrote stays as it wrote it.
                                $jsonld = pg_jsonld_without_email($jsonld, $pg_hide_email,
                                    empty($item['meta_description']) ? array() : array((string) ($jsonld['description'] ?? '')));

                                $jsonld_breadcrumb = pg_product_breadcrumb_jsonld($jsonld_list_page, $jsonld['name'], $canonical_url);
                            }

                        // A product group page is a list, and its markup should
                        // say so. The old code looped the group's products into a
                        // single Product whose every field was whatever the LAST
                        // product left behind - a category page claiming to be one
                        // arbitrary product.
                        } elseif ((($item['id'] ?? '') != '') && (($item['type'] ?? '') == 'product group')) {
                            $group_products = db_items(
                                "SELECT
                                    products.name,
                                    products.short_description,
                                    products.address_name
                                FROM products_groups_xref
                                LEFT JOIN products ON products.id = products_groups_xref.product
                                WHERE
                                    (products_groups_xref.product_group = '" . e($item['id']) . "')
                                    AND (products.enabled = '1')
                                ORDER BY products_groups_xref.sort_order ASC");

                            // Each product at its own address under this
                            // page (pg_catalog_group_list_jsonld()).
                            $group_jsonld = pg_catalog_group_list_jsonld((array) $group_products,
                                URL_SCHEME . HOSTNAME_SETTING . PATH, $system_region_properties['page_name']);

                            if ($group_jsonld) {
                                $jsonld = pg_jsonld_without_email($group_jsonld, $pg_hide_email);
                            }

                            unset($group_jsonld);
                        }

                        if (isset($jsonld)) {
                            $strutured_data_feeds =
                                "\n<!-- Start Structured Data -->\n"
                                . '<script type="application/ld+json">' . pg_jsonld_script_json($jsonld) . '</script>'
                                . (!empty($jsonld_breadcrumb) ? "\n" . '<script type="application/ld+json">' . pg_jsonld_script_json($jsonld_breadcrumb) . '</script>' : '')
                                . "\n<!-- End Structured Data -->\n";
                            unset($jsonld, $jsonld_breadcrumb);
                        }

                        // && binds tighter than ||: the old test parsed as
                        // ($feeds && !defined) || (STRUTURED_DATA == TRUE), so the
                        // feeds guard never actually gated the splice, and the
                        // bare constant became an Error on PHP 8 when undefined.
                        if (($strutured_data_feeds != '')
                            && ((defined('STRUTURED_DATA') == FALSE) || (STRUTURED_DATA == TRUE))
                        ) {
                            $content = preg_replace('/<\/head>/i', pg_regex_replacement($strutured_data_feeds) . '</head>', $content, 1);
                        }
                        
                    break;
                }
                
                // If the page has an RSS feed, then prepare title and store info in array.
                if ($output_rss_url != '') {
                    // The page's browser title, else its name, as the feed's
                    // channel names itself (pg_feed_channel_names()).
                    $_pg_feed_names = pg_feed_channel_names($system_region_properties['page_title'], '', $system_region_properties['page_name']);
                    $output_rss_title = h(HOSTNAME_SETTING) . ' - ' . $_pg_feed_names['title'];
                    
                    // If this is a primary system region, then set the sort to 0,
                    // so that its link tag will be ouputted first.
                    if ($primary_system_region == TRUE) {
                        $sort = 0;
                        
                        // Otherwise this is a secondary system region, so set the sort to 1.
                    } else {
                        $sort = 1;
                    }
                    
                    // Store RSS feed info in array so we have it later when we need to output RSS link tags.
                    $rss_feeds[] = array(
                        'sort' => $sort,
                        'output_title' => $output_rss_title,
                        'output_url' => $output_rss_url
                    );
                }
            }
            
            $output_social_networking_buttons = '';
            
            // If social networking is enabled in the site settings,
            // and type is simple with at least one service selected or type is advanced,
            // and social networking is enabled in this page's style,
            // and this page is not for an e-mail,
            // and edit mode is disabled,
            // and this is the primary system region,
            // and the page type is valid for social networking,
            // and the page is public,
            // then determine if we should output social networking buttons.
            // We don't show social buttons in edit mode in order to increase
            // performance for the editor.
            if (
                ($social_networking_enabled == TRUE)
                && ($social_networking_position != 'disabled')
                && ($email == FALSE)
                && ($mode != 'edit')
                && ($primary_system_region == TRUE)
                &&
                (
                    ($page_type == 'standard')
                    || ($page_type == 'folder view')
                    || ($page_type == 'photo gallery')
                    || ($page_type == 'custom form')
                    || ($page_type == 'form list view')
                    || ($page_type == 'form item view')
                    || ($page_type == 'form view directory')
                    || ($page_type == 'calendar view')
                    || ($page_type == 'calendar event view')
                    || ($page_type == 'catalog')
                    || ($page_type == 'catalog detail')
                    || ($page_type == 'order form')
                )
                && ($access_control_type == 'public')
            ) {
                // If the position is top left or bottom left, then float the social networking buttons to the left.
                if (
                    ($social_networking_position == 'top_left')
                    || ($social_networking_position == 'bottom_left')
                ) {
                    $output_float = 'left';

                // Otherwise the position is top right or bottom right, so float the social networking buttons to the right.
                } else {
                    $output_float = 'right';
                }

                // If the social networking type is "simple", then output buttons in a certain way.
                if (SOCIAL_NETWORKING_TYPE == 'simple') {

                    $output_rss_button = '';

                    // If there is an RSS feed for this system region's page, then prepare RSS button.
                    if ($output_rss_url != '') {
                        $output_rss_button = '<div style="float: left; margin-right: 14px; padding-top: .5em"><a href="' . $output_rss_url . '"><img src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/images/icon_rss.png" width="27" height="20" alt="RSS" title="' . lang('Subscribe to RSS feed') . '" border="0" /></a></div>';
                    }
                    
                    // Build share buttons using URL-based links (no external SDKs).
                    $encoded_url = rawurlencode($canonical_url);
                    $btn = 'display:inline-block;padding:4px 11px;border-radius:3px;color:#fff;font-family:sans-serif;font-size:13px;text-decoration:none;font-weight:500;';

                    $output_facebook_button = '';
                    if (SOCIAL_NETWORKING_FACEBOOK == TRUE) {
                        $output_facebook_button =
                            '<div style="float:left;margin-right:8px;padding-top:.5em;padding-bottom:.5em">
                                <a href="https://www.facebook.com/sharer/sharer.php?u=' . $encoded_url . '" target="_blank" rel="noopener" style="' . $btn . 'background:#1877f2;">Facebook</a>
                            </div>';
                    }

                    $output_twitter_button = '';
                    if (SOCIAL_NETWORKING_TWITTER == TRUE) {
                        $output_twitter_button =
                            '<div style="float:left;margin-right:8px;padding-top:.5em;padding-bottom:.5em">
                                <a href="https://twitter.com/intent/tweet?url=' . $encoded_url . '" target="_blank" rel="noopener" style="' . $btn . 'background:#000;">X</a>
                            </div>';
                    }

                    $output_linkedin_button = '';
                    if (SOCIAL_NETWORKING_LINKEDIN == TRUE) {
                        $output_linkedin_button =
                            '<div style="float:left;margin-right:8px;padding-top:.5em;padding-bottom:.5em">
                                <a href="https://www.linkedin.com/sharing/share-offsite/?url=' . $encoded_url . '" target="_blank" rel="noopener" style="' . $btn . 'background:#0a66c2;">LinkedIn</a>
                            </div>';
                    }

                    $output_whatsapp_button = '';
                    if (SOCIAL_NETWORKING_WHATSAPP == TRUE) {
                        $output_whatsapp_button =
                            '<div style="float:left;margin-right:8px;padding-top:.5em;padding-bottom:.5em">
                                <a href="https://wa.me/?text=' . $encoded_url . '" target="_blank" rel="noopener" style="' . $btn . 'background:#25d366;">WhatsApp</a>
                            </div>';
                    }

                    $output_telegram_button = '';
                    if (SOCIAL_NETWORKING_TELEGRAM == TRUE) {
                        $output_telegram_button =
                            '<div style="float:left;margin-right:8px;padding-top:.5em;padding-bottom:.5em">
                                <a href="https://t.me/share/url?url=' . $encoded_url . '" target="_blank" rel="noopener" style="' . $btn . 'background:#229ed9;">Telegram</a>
                            </div>';
                    }

                    $output_pinterest_button = '';
                    if (SOCIAL_NETWORKING_PINTEREST == TRUE) {
                        $output_pinterest_button =
                            '<div style="float:left;margin-right:8px;padding-top:.5em;padding-bottom:.5em">
                                <a href="https://pinterest.com/pin/create/button/?url=' . $encoded_url . '" target="_blank" rel="noopener" style="' . $btn . 'background:#e60023;">Pinterest</a>
                            </div>';
                    }

                    $output_reddit_button = '';
                    if (SOCIAL_NETWORKING_REDDIT == TRUE) {
                        $output_reddit_button =
                            '<div style="float:left;margin-right:8px;padding-top:.5em;padding-bottom:.5em">
                                <a href="https://www.reddit.com/submit?url=' . $encoded_url . '" target="_blank" rel="noopener" style="' . $btn . 'background:#ff4500;">Reddit</a>
                            </div>';
                    }

                    $output_email_button = '';
                    if (SOCIAL_NETWORKING_EMAIL == TRUE) {
                        $output_email_button =
                            '<div style="float:left;margin-right:8px;padding-top:.5em;padding-bottom:.5em">
                                <a href="mailto:?body=' . $encoded_url . '" style="' . $btn . 'background:#555;">Email</a>
                            </div>';
                    }

                    $output_social_networking_buttons =
                        '<div class="software_social_networking" style="float: ' . $output_float . '; margin-top: 1em; margin-bottom: 1em">
                            ' . $output_rss_button . '
                            ' . $output_facebook_button . '
                            ' . $output_twitter_button . '
                            ' . $output_linkedin_button . '
                            ' . $output_whatsapp_button . '
                            ' . $output_telegram_button . '
                            ' . $output_pinterest_button . '
                            ' . $output_reddit_button . '
                            ' . $output_email_button . '
                            <div style="clear: both"></div>
                        </div>
                        <div style="clear: both"></div>';

                // Otherwise the social networking type is "advanced", so output code for buttons.
                } else {
                    // Get social networking code.
                    $query = "SELECT social_networking_code FROM config";
                    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
                    $row = mysqli_fetch_assoc($result);
                    $social_networking_code = $row['social_networking_code'];

                    // If there is social networking code, then output it.
                    if ($social_networking_code != '') {

                        // If there is an RSS feed for this system region's page, then replace RSS tags with the content in them
                        // and replace RSS URL.
                        if ($output_rss_url != '') {
                            $social_networking_code = preg_replace('/<rss>(.*?)<\/rss>/si', '$1', $social_networking_code);
                            $social_networking_code = preg_replace('/{rss_url}/i', pg_regex_replacement($output_rss_url), $social_networking_code);

                        // Otherwise there is not an RSS feed, so replace RSS tags with empty string.
                        } else {
                            $social_networking_code = preg_replace('/<rss>.*?<\/rss>/si', '', $social_networking_code);
                        }

                        // Replace URL placeholder with URL.
                        $social_networking_code = preg_replace('/{url}/i', pg_regex_replacement(h($canonical_url)), $social_networking_code);

                        $output_social_networking_buttons =
                            '<div class="software_social_networking" style="float: ' . $output_float . '; margin-top: 1em; margin-bottom: 1em">
                                ' . $social_networking_code . '
                            </div>
                            <div style="clear: both"></div>';
                    }
                }
            }

            // If there are social networking buttons and the position is top, then output them here.
            if (
                ($output_social_networking_buttons != '')
                &&
                (
                    ($social_networking_position == 'top_left')
                    || ($social_networking_position == 'top_right')
                )
            ) {
                $system_output .= $output_social_networking_buttons;
            }
            
            // determine what type of page this is and output it's content
            // An account's cart waits for its sign-in (cart_held.php).
            $held_cart = ($mode === 'edit') ? '' : pg_cart_held_page($system_region_properties['page_type']);
            $system_output .= $held_cart;
            switch (($held_cart !== '') ? '' : $system_region_properties['page_type']) {
                case 'change password':
                    
                    require_once(dirname(__FILE__) . '/get_change_password.php');

                    $system_output .= get_change_password(array(
                            'page_id' => $system_region_properties['page_id']));

                    break;

                case 'set password':

                    require_once(dirname(__FILE__) . '/get_set_password.php');

                    $system_output .= get_set_password(array(
                        'page_id' => $system_region_properties['page_id'],
                        'folder_id' => $page_folder));
                    
                    break;
                    
                case 'email a friend':
                    $properties = get_page_type_properties($system_region_properties['page_id'], $system_region_properties['page_type']);

                    require_once(dirname(__FILE__) . '/get_email_a_friend_screen_content.php');

                    $system_output .= '<div class="software_email_a_friend">' .
                        get_email_a_friend_screen_content(
                            array (
                                'current_page_id'=>$system_region_properties['page_id'], 
                                'submit_button_label'=>$properties['submit_button_label'])) . '</div>';
                    break;

                case 'error':
                    $system_output .= '<div class="software_error_page software_error">';
                        // if there is system content, and if this is the primary system region, then use system content
                        if (($system_content) && ($primary_system_region == TRUE)) {
                              $system_output .= $system_content;
                        // else, assign system output
                        } else {
                            $system_output .= '<i>' . lang('Site error messages will appear here.') . '</i>';
                        }
                    $system_output .= '</div>';
                    break;

                case 'folder view':
                    $properties = get_page_type_properties($system_region_properties['page_id'], $system_region_properties['page_type']);

                    require_once(dirname(__FILE__) . '/get_folder_view_screen_content.php');
                    
                    $system_output .= get_folder_view_screen_content(array(
                        'current_page_id'=>$system_region_properties['page_id'], 
                        'pages'=>$properties['pages'], 
                        'files'=>$properties['files']));

                    break;

                case 'forgot password':

                    // if there is system content, and if this is the primary system region, then use system content
                    if (($system_content) && ($primary_system_region == TRUE)) {
                        $system_output .= $system_content;

                    // else, assign system output
                    } else {
                        require_once(dirname(__FILE__) . '/get_forgot_password.php');

                        $system_output .= get_forgot_password(array(
                            'page_id' => $system_region_properties['page_id']));
                    }

                    break;

                case 'login':
                    $system_output .= '<div class="software_login">';

                    // if there is system content, and if this is the primary system region, then use system content
                    if (($system_content) && ($primary_system_region == TRUE)) {
                        $system_output .= $system_content;
                    // else, get system content
                    } else {
                        require_once(dirname(__FILE__) . '/get_login.php');

                        $system_output .= get_login(array(
                            'page_id' => $system_region_properties['page_id']));
                    }

                    $system_output .= '</div>';

                    break;

                case 'logout':
                    $system_output .= '<div class="software_logout">';
                    // if there is system content, and if this is the primary system region, then use system content
                    if (($system_content) && ($primary_system_region == TRUE)) {
                        $system_output .= $system_content;
                    // else, get system content
                    } else {
                        require_once(dirname(__FILE__) . '/get_logout_screen_content.php');

                        $system_output .= get_logout_screen_content();
                    }
                    $system_output .= '</div>';
                    break;
                    
                case 'photo gallery':
                    
                    $editable = false;
                    
                    // if mode is edit then edit container should be outputted
                    if ($mode == 'edit') {
                        $editable = true;
                    }

                    require_once(dirname(__FILE__) . '/get_photo_gallery.php');
                    
                    $system_output .= get_photo_gallery(array(
                                'page_id' => $system_region_properties['page_id'], 
                                'editable' => $editable,
                                'device_type' => $device_type));

                    break;
                
                case 'membership confirmation':
                    $system_output .= '<div class="software_membership_confirmation">';
                    // if there is system content, and if this is the primary system region, then use system content
                    if (($system_content) && ($primary_system_region == TRUE)) {
                        $system_output .= $system_content;
                    // else, get system content
                    } else {
                        require_once(dirname(__FILE__) . '/get_membership_confirmation_screen_content.php');

                        $system_output .= get_membership_confirmation_screen_content();
                    }
                    $system_output .= '</div>';
                    break;
                
                case 'membership entrance':
                    $system_output .= '<div class="software_membership_entrance">';

                    // if there is system content, and if this is the primary system region, then use system content
                    if (($system_content) && ($primary_system_region == TRUE)) {
                        $system_output .= $system_content;
                        
                    // else, get system content
                    } else {
                        require_once(dirname(__FILE__) . '/get_membership_entrance.php');

                        $kvkk_values = pg_legal_documents_form_values('membership_entrance');
                        $system_output .= pg_legal_kvkk_signup_inject(get_membership_entrance(array(
                            'page_id' => $system_region_properties['page_id'],
                            'device_type' => $device_type)), $kvkk_values);
                    }

                    $system_output .= '</div>';

                    break;

                case 'my account':
                    require_once(dirname(__FILE__) . '/get_my_account.php');

                    $system_output .= get_my_account(array(
                            'page_id' => $system_region_properties['page_id']));

                    break;
                
                case 'my account profile':
                    require_once(dirname(__FILE__) . '/get_my_account_profile.php');

                    $system_output .=
                        '<div class="software_my_account_profile">
                            ' . get_my_account_profile(array(
                                'page_id' => $system_region_properties['page_id'])) . '
                        </div>';

                    break;
                    
                case 'email preferences':
                    require_once(dirname(__FILE__) . '/get_email_preferences.php');

                    $system_output .=
                        '<div class="software_email_preferences">
                            ' . get_email_preferences(array(
                                'page_id' => $system_region_properties['page_id'])) . '
                        </div>';

                    break;
                    
                case 'view order':
                    require_once(dirname(__FILE__) . '/get_view_order_screen_content.php');

                    $system_output .= 
                        '<div class="software_view_order">
                            ' . get_view_order_screen_content(array(
                                'device_type' => $device_type,
                                'page_id' => $system_region_properties['page_id'])) . '
                        </div>';

                    // "Notify me on this device" for the order shown; the
                    // screen above has already refused a visitor who does not
                    // own it. Not in an e-mail.
                    if (!$email) {
                        $system_output .= pg_site_push_order_button(is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0);
                    }
                    
                    break;

                case 'update address book':
                    
                    require_once(dirname(__FILE__) . '/get_update_address_book.php');

                    $system_output .= '<div class="software_update_address_book">' . 
                        get_update_address_book(
                            array(
                                'page_id' => $system_region_properties['page_id']
                            )
                        ) . '</div>';

                    break;

                case 'custom form':

                    // If a custom_form system widget is placed on this page via the Visual Editor,
                    // it handles form rendering — skip legacy get_custom_form_screen_content output
                    // to avoid duplicate form fields.
                    //
                    // Two places a widget can live: a page region (the legacy
                    // editor drops a marker comment into pregion_content) and
                    // the page's own layout tree, where it is a shared_ref
                    // carrying the component id. A visual-designer page has no
                    // regions at all, so the first query alone could not see
                    // its widget and the legacy form was drawn under the
                    // designed one.
                    $pg_custom_form_widget_active = (int) db_value(
                        "SELECT COUNT(*)
                         FROM pregion pr, shared_components sc
                         WHERE pr.pregion_page = '" . e($system_region_properties['page_id']) . "'
                           AND LOCATE(CONCAT('<!--pg-system-widget:', sc.id, '-->'), pr.pregion_content) > 0
                           AND sc.system_region_config LIKE '%\"regionType\":\"custom_form\"%'"
                    );
                    if ($pg_custom_form_widget_active === 0 && function_exists('pg_page_tree_json')) {
                        $pg_cf_tree = json_decode((string)pg_page_tree_json((int)$system_region_properties['page_id']), true);
                        $pg_cf_sids = array();
                        if (is_array($pg_cf_tree)) {
                            $pg_cf_find = function ($n) use (&$pg_cf_find, &$pg_cf_sids) {
                                if (!is_array($n)) return;
                                if (isset($n['type']) && $n['type'] === 'shared_ref') {
                                    $sid = (int)(isset($n['props']['sharedId']) ? $n['props']['sharedId'] : 0);
                                    if ($sid > 0) $pg_cf_sids[$sid] = $sid;
                                    return;
                                }
                                if (!empty($n['children']) && is_array($n['children'])) foreach ($n['children'] as $c) $pg_cf_find($c);
                            };
                            $pg_cf_find($pg_cf_tree);
                        }
                        // A widget inside a shared component the page places
                        // (a contact section holding the form) counts too.
                        if (!empty($pg_cf_sids)) {
                            $pg_cf_sids = pg_shared_component_reach_read($pg_cf_sids, 'db_items');
                        }
                        if (!empty($pg_cf_sids)) {
                            $pg_custom_form_widget_active = (int) db_value(
                                "SELECT COUNT(*) FROM shared_components
                                 WHERE id IN (" . implode(',', array_map('intval', $pg_cf_sids)) . ")
                                   AND system_region_config LIKE '%\"regionType\":\"custom_form\"%'"
                            );
                        }
                    }
                    if ($pg_custom_form_widget_active > 0) break;

                    $properties = get_page_type_properties($system_region_properties['page_id'], $system_region_properties['page_type']);
                    
                    $editable = false;
                    
                    // if mode is edit then edit container should be outputted
                    if ($mode == 'edit') {
                        $editable = true;
                    }
                    
                    require_once(dirname(__FILE__) . '/get_custom_form_screen_content.php');

                    $system_output .=
                        '<div class="software_custom_form">' .
                            get_custom_form_screen_content(array(
                                'current_page_id' => $system_region_properties['page_id'],
                                'form_name' => $properties['form_name'],
                                'enabled' => $properties['enabled'],
                                'label_column_width' => $properties['label_column_width'],
                                'watcher_page_id' => $properties['watcher_page_id'],
                                'save' => $properties['save'],
                                'submit_button_label' => $properties['submit_button_label'],
                                'membership' => $properties['membership'],
                                'membership_days' => $properties['membership_days'],
                                'confirmation_type' => $properties['confirmation_type'],
                                'confirmation_message' => $properties['confirmation_message'],
                                'confirmation_page_id' => $properties['confirmation_page_id'] ?? 0,
                                'return_type' => $properties['return_type'],
                                'return_message' => $properties['return_message'],
                                'return_page_id' => $properties['return_page_id'],
                                'return_alternative_page' => $properties['return_alternative_page'],
                                'return_alternative_page_contact_group_id' => $properties['return_alternative_page_contact_group_id'],
                                'return_alternative_page_id' => $properties['return_alternative_page_id'],
                                'editable' => $editable,
                                'device_type' => $device_type,
                                'folder_id_for_default_value' => $page_folder)) .
                        '</div>';

                    break;

                case 'custom form confirmation':
                    $properties = get_page_type_properties($system_region_properties['page_id'], $system_region_properties['page_type']);

                    require_once(dirname(__FILE__) . '/get_custom_form_confirmation_screen_content.php');

                    $system_output .=
                        '<div class="software_custom_form_confirmation">
                            ' . get_custom_form_confirmation_screen_content(array(
                                    'current_page_id'=>$system_region_properties['page_id'],
                                    'continue_button_label'=>$properties['continue_button_label'],
                                    'next_page_id'=>$properties['next_page_id'],
                                    'form_id' => (isset($dynamic_properties['form_id']) ? $dynamic_properties['form_id'] : ''))) . '
                        </div>';

                    break;

                case 'form list view':
                    
                    $editable = false;
                    
                    // if mode is edit then edit container should be outputted
                    if ($mode == 'edit') {
                        $editable = true;
                    }

                    require_once(dirname(__FILE__) . '/get_form_list_view.php');

                    $system_output .= get_form_list_view(array(
                        'page_id' => $system_region_properties['page_id'],
                        'editable' => $editable,
                        'email' => $email));
                    
                    break;

                case 'form item view':
                    
                    $editable = false;
                    
                    // if mode is edit then edit container should be outputted
                    if ($mode == 'edit') {
                        $editable = true;
                    }

                    require_once(dirname(__FILE__) . '/get_form_item_view.php');
                    
                    $output_form_item_view = get_form_item_view(array(
                        'page_id' => $system_region_properties['page_id'],
                        'form_id' => (isset($dynamic_properties['form_id']) ? $dynamic_properties['form_id'] : ''),
                        'editable' => $editable));
                    
                    // if this form item view page is editable, then add edit buttons to images in content
                    if ($editable == true) {
                        $output_form_item_view = add_edit_button_for_images('form_item_view', 0, $output_form_item_view);
                    }

                    $system_output .= $output_form_item_view;
                    
                    break;
                    
                case 'form view directory':
                    $properties = get_page_type_properties($system_region_properties['page_id'], $system_region_properties['page_type']);

                    require_once(dirname(__FILE__) . '/get_form_view_directory_screen_content.php');

                    $system_output .= '<div class="software_form_view_directory">' . 
                        get_form_view_directory_screen_content(
                            array (
                                'current_page_id' => $system_region_properties['page_id'], 
                                'summary' => $properties['summary'],
                                'summary_days' => $properties['summary_days'],
                                'summary_maximum_number_of_results' => $properties['summary_maximum_number_of_results'],
                                'form_list_view_heading' => $properties['form_list_view_heading'],
                                'subject_heading' => $properties['subject_heading'],
                                'number_of_submitted_forms_heading' => $properties['number_of_submitted_forms_heading']
                            )
                    
                        ) . '</div>';

                    break;
                    
                case 'calendar view':
                    $properties = get_page_type_properties($system_region_properties['page_id'], $system_region_properties['page_type']);

                    require_once(dirname(__FILE__) . '/get_calendar_view_screen_content.php');

                    $system_output .= '<div class="software_calendar_view">' . get_calendar_view_screen_content(array('current_page_id'=>$system_region_properties['page_id'], 'default_view'=>$properties['default_view'], 'number_of_upcoming_events'=>$properties['number_of_upcoming_events'], 'calendar_event_view_page_id'=>$properties['calendar_event_view_page_id'], 'device_type' => $device_type)) . '</div>';

                    break;
                    
                case 'calendar event view':
                    $properties = get_page_type_properties($system_region_properties['page_id'], $system_region_properties['page_type']);
                    
                    // if mode is edit then edit container should be outputted
                    $editable = false;
                    
                    if ($mode == 'edit') {
                        $editable = true;
                    }

                    require_once(dirname(__FILE__) . '/get_calendar_event_view_screen_content.php');
                    
                    $output_calendar_event_view =
                        '<div class="software_calendar_event_view">
                            ' . get_calendar_event_view_screen_content(array(
                                    'current_page_id' => $system_region_properties['page_id'],
                                    'notes' => $properties['notes'],
                                    'back_button_label' => $properties['back_button_label'],
                                    'editable' => $editable,
                                    'calendar_event_id' => (isset($dynamic_properties['calendar_event_id']) ? $dynamic_properties['calendar_event_id'] : ''))) . '
                        </div>';
                    
                    // if the mode is edit then determine if user has access to edit calendar event in order to determine if edit container should be outputted
                    if ($mode == 'edit') {
                        // get calendar event info
                        $query =
                            "SELECT
                                name,
                                published
                            FROM calendar_events
                            WHERE id = ?";
                        $result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');
                        $calendar_event = mysqli_fetch_assoc($result);
                        
                        // if the user has access to edit calendar event, then output edit container
                        if (
                            ($user['role'] < 3)
                            ||
                            (
                                ($user['manage_calendars'] == TRUE) 
                                && (validate_calendar_event_access($_GET['id']) == TRUE)
                                &&
                                (
                                    ($calendar_event['published'] == 0)
                                    || ($user['publish_calendar_events'] == TRUE)
                                )
                            )
                        ) {
                            $output_query_string_recurrence_number = '';
                            
                            // if there is a recurrence number, then add recurrence number to query string
                            if ((isset($_GET['recurrence_number']) == TRUE) && is_string($_GET['recurrence_number'])) {
                                $output_query_string_recurrence_number = '&recurrence_number=' . h($_GET['recurrence_number']);
                            }
                            
                            // add edit container to calendar event
                            $output_calendar_event_view = '<div class="edit_mode" style="position: relative; outline: 1px dashed #FF9539;"><a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_calendar_event.php?id=' . h($_GET['id']) . $output_query_string_recurrence_number . '&send_to=' . h(urlencode(get_request_uri())) . '" class="software_pinegrap_inline_edit_button calendar" title="' . lang('Calendar Event') . ': ' . h($calendar_event['name']) . '">' . $edit_label . '</a>'. $output_calendar_event_view . '</div>';
                        }
                    }

                    $system_output .= $output_calendar_event_view;
                    
                    break;
                    
                case 'catalog':

                    $properties = get_page_type_properties($system_region_properties['page_id'], $system_region_properties['page_type']);
                
                    // set the catalog product group, to be used later on
                    $catalog_product_group_id = $properties['product_group_id'];
                    
                    $editable = false;
                    
                    // if mode is edit and user has access to e-commerce, then enable edit mode
                    if (($mode == 'edit') && (($user['role'] < 3) || ($user['manage_ecommerce'] == true))) {
                        $editable = true;
                    }

                    require_once(dirname(__FILE__) . '/get_catalog.php');
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_catalog.php');

                    $system_output .= pg_catalog_back_drawn(get_catalog(array(
                        'page_id' => $system_region_properties['page_id'],
                        'editable' => $editable,
                        'device_type' => $device_type)));
                    
                    break;
                    
                case 'catalog detail':
                    
                    $editable = false;
                    
                    // if mode is edit and user has access to e-commerce, then enable edit mode
                    if (($mode == 'edit') && (($user['role'] < 3) || ($user['manage_ecommerce'] == true))) {
                        $editable = true;
                    }

                    require_once(dirname(__FILE__) . '/get_catalog_detail.php');
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_catalog.php');

                    $output_catalog_detail = pg_catalog_back_drawn(get_catalog_detail(array(
                        'page_id' => $system_region_properties['page_id'],
                        'editable' => $editable,
                        'device_type' => $device_type)));

                    // if there is a forward slash in the page name then get item information (we will use this in several places below) and output edit container if necessary
                    // we will use this information in several places below
                    if (isset($_GET['page']) && (mb_strpos($_GET['page'], '/') !== FALSE)) {
                        $item = array();
                        $item = get_catalog_item_from_url();
                        
                        // if the mode is edit and the user has access to e-commerce, add edit container for product group or product
                        if (($mode == 'edit') && (($user['role'] < 3) || ($user['manage_ecommerce'] == true))) {
                            // if the item is a product group, then set information in a certain way
                            if ($item['type'] == 'product group') {
                                // output edit product group page to link
                                $output_link_page = 'edit_product_group.php';
                                
                                // output title for tooltip
                                $output_tooltip_title = lang('Product Group');
                                
                            // else the item is a product, so set information in a different way
                            } else {
                                // output edit product page to link
                                $output_link_page = 'edit_product.php';
                                
                                // output title for tooltip
                                $output_tooltip_title = lang('Product');
                            }
                            
                            // if there is a short description then use it for the tooltop
                            if ($item['short_description'] != '') {
                                $output_tooltip = $item['short_description'];
                            
                            // else if there is a name, then use it for the tooltip
                            } elseif ($item['name'] != '') {
                                $output_tooltip = $item['name'];
                            }
                            
                            // add edit container to product group
                            $output_catalog_detail = '<div class="edit_mode" style="position: relative; outline: 1px dashed #689f38;"><a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $output_link_page . '?id=' . $item['id'] . '&send_to=' . h(urlencode(REQUEST_URL)) . '" class="software_pinegrap_inline_edit_button ecommerce" title="' . $output_tooltip_title . ': ' . h($output_tooltip) . '">' . $edit_label . '</a>'. $output_catalog_detail . '</div>';
                        }
                    }

                    $system_output .= $output_catalog_detail;
                    
                    break;

                case 'express order':
                    
                    $editable = false;
                    
                    // if mode is edit and user has access to e-commerce, then enable edit mode
                    if (($mode == 'edit') && (($user['role'] < 3) || ($user['manage_ecommerce'] == true))) {
                        $editable = true;
                    }
                    
                    require_once(dirname(__FILE__) . '/get_express_order.php');

                    // The checkout documents' checkboxes go in front of the
                    // purchase button; the page itself is not changed.
                    $legal_values = pg_legal_documents_form_values('express_order');

                    $express_order_output = get_express_order(array(
                        'page_id'=>$system_region_properties['page_id'],
                        'editable'=>$editable,
                        'device_type' => $device_type,
                        'folder_id_for_default_value' => $page_folder));

                    // Whether the layout drew the terms checkbox, for submit_order.php.
                    pg_checkout_terms_note($system_region_properties['page_id'], $express_order_output);

                    $system_output .= pg_legal_documents_inject($express_order_output, $legal_values);

                    break;

                case 'order form':

                    $properties = get_page_type_properties($system_region_properties['page_id'], $system_region_properties['page_type']);

                    // Set the order form product group, to be used later on.
                    $order_form_product_group_id = $properties['product_group_id'];
                    
                    $editable = false;
                    
                    // if mode is edit and user has access to e-commerce, then enable edit mode
                    if (($mode == 'edit') && (($user['role'] < 3) || ($user['manage_ecommerce'] == true))) {
                        $editable = true;
                    }

                    require_once(dirname(__FILE__) . '/get_order_form.php');
                    
                    $output_order_form =
                        '<div class="software_order_form">' .
                            get_order_form(array(
                                'page_id' => $system_region_properties['page_id'],
                                'editable' => $editable,
                                'device_type' => $device_type)) . '
                        </div>';
                    
                    // if mode is edit and user has access to e-commerce, add edit container for product group
                    if (($mode == 'edit') && (($user['role'] < 3) || ($user['manage_ecommerce'] == true))) {
                        // Get product group name
                        $query =
                            "SELECT
                               id,
                               name,
                               short_description,
                                meta_description
                            FROM product_groups 
                            WHERE id = ?";
                          
                        $result = db_q($query, array((string) $properties['product_group_id'])) or output_error('Query failed.');
                        
                        $row = mysqli_fetch_assoc($result);
                        
                        // If there is a short description
                        if ($row['short_description'] != '') {
                            // Output the short description in the tooptip
                            $output_tooltip = $row['short_description'];
                        
                        // Else if there is a product group name
                        } elseif ($row['name'] != '') {
                            // Output the product group name
                            $output_tooltip = $row['name'];
                        }
                        
                        // add edit container to product group
                        $output_order_form = '<div class="edit_mode" style="position: relative; outline: 1px dashed #689f38;"><a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_product_group.php?id=' . $row['id'] . '&send_to=' . h(urlencode(get_request_uri())) . '" class="software_pinegrap_inline_edit_button ecommerce" title="' . lang('Product Group') . ': ' . h($output_tooltip) . '">' . $edit_label . '</a>'. $output_order_form . '</div>';
                    }

                    $system_output .= $output_order_form;
                    
                    break;

                case 'shopping cart':
                    
                    $editable = false;
                    
                    // if mode is edit and user has access to e-commerce, then enable edit mode
                    if (($mode == 'edit') && (($user['role'] < 3) || ($user['manage_ecommerce'] == true))) {
                        $editable = true;
                    }
                    
                    require_once(dirname(__FILE__) . '/get_shopping_cart.php');

                    $system_output .= get_shopping_cart(array(
                        'page_id' => $system_region_properties['page_id'],
                        'editable' => $editable,
                        'device_type' => $device_type,
                        'folder_id_for_default_value' => $page_folder));
                    
                    break;

                case 'shipping address and arrival':
                    
                    // If mode is edit then edit container should be outputted.
                    if ($mode == 'edit') {
                        $editable = true;
                    } else {
                        $editable = false;
                    }

                    require_once(dirname(__FILE__) . '/get_shipping_address_and_arrival.php');

                    $system_output .= get_shipping_address_and_arrival(array(
                        'page_id' => $system_region_properties['page_id'],
                        'editable' => $editable,
                        'device_type' => $device_type,
                        'folder_id_for_default_value' => $page_folder));

                    break;

                case 'shipping method':

                    require_once(dirname(__FILE__) . '/get_shipping_method.php');

                    $system_output .= get_shipping_method(array(
                        'page_id' => $system_region_properties['page_id']));

                    break;

                case 'billing information':
                    
                    // If mode is edit then edit container should be outputted.
                    if ($mode == 'edit') {
                        $editable = true;
                    } else {
                        $editable = false;
                    }

                    require_once(dirname(__FILE__) . '/get_billing_information.php');

                    $system_output .= get_billing_information(array(
                        'page_id' => $system_region_properties['page_id'],
                        'editable' => $editable,
                        'device_type' => $device_type,
                        'folder_id_for_default_value' => $page_folder));

                    break;

                case 'order preview':

                    require_once(dirname(__FILE__) . '/get_order_preview.php');

                    $legal_values = pg_legal_documents_form_values('order_preview');

                    $order_preview_output = get_order_preview(array(
                        'page_id' => $system_region_properties['page_id'],
                        'device_type' => $device_type));

                    // Whether the layout drew the terms checkbox, for submit_order.php.
                    pg_checkout_terms_note($system_region_properties['page_id'], $order_preview_output);

                    $system_output .= pg_legal_documents_inject($order_preview_output, $legal_values);

                    break;

                case 'order receipt':

                    require_once(dirname(__FILE__) . '/get_order_receipt.php');
                    
                    // An e-mail names the order it is sent for: no session
                    // holds it while the receipt is mailed.
                    $system_output .= get_order_receipt(array(
                        'page_id' => $system_region_properties['page_id'],
                        'device_type' => $device_type,
                        'order_id' => $email ? (int) ($dynamic_properties['order_id'] ?? 0) : 0));

                    // "Notify me on this device" for the order this session
                    // has just completed. Not in an e-mail.
                    if (!$email) {
                        $system_output .= pg_site_push_order_button((int) ($_SESSION['ecommerce']['completed_order_id'] ?? 0));
                    }

                    break;

                case 'registration confirmation':
                    $system_output .= '<div class="software_registration_confirmation">';

                    // if there is system content, and if this is the primary system region, then use system content
                    if (($system_content) && ($primary_system_region == TRUE)) {
                        $system_output .= $system_content;
                    // else, get system content
                    } else {
                        require_once(dirname(__FILE__) . '/get_registration_confirmation_screen_content.php');

                        $system_output .= get_registration_confirmation_screen_content();
                    }

                    $system_output .= '</div>';

                    break;

                case 'registration entrance':
                    $system_output .= '<div class="software_registration_entrance">';

                    // if there is system content, and if this is the primary system region, then use system content
                    if (($system_content) && ($primary_system_region == TRUE)) {
                        $system_output .= $system_content;

                    // else, get system content
                    } else {
                        require_once(dirname(__FILE__) . '/get_registration_entrance.php');

                        $kvkk_values = pg_legal_documents_form_values('register');
                        $system_output .= pg_legal_kvkk_signup_inject(get_registration_entrance(array(
                            'page_id' => $system_region_properties['page_id'],
                            'device_type' => $device_type)), $kvkk_values);
                    }

                    $system_output .= '</div>';

                    break;

                case 'search results':

                    // If mode is edit then edit container should be outputted.
                    if (
                        ($mode == 'edit')
                        && (
                            ($user['role'] < 3)
                            || ($user['manage_ecommerce'] == true)
                        )
                    ) {
                        $editable = true;
                    } else {
                        $editable = false;
                    }

                    require_once(dirname(__FILE__) . '/get_search_results.php');

                    $system_output .= get_search_results(array(
                        'page_id' => $system_region_properties['page_id'],
                        'editable' => $editable));

                    break;
                    
                case 'affiliate sign up form':
                    $properties = get_page_type_properties($system_region_properties['page_id'], $system_region_properties['page_type']);

                    require_once(dirname(__FILE__) . '/get_affiliate_sign_up_form_screen_content.php');

                    $system_output .= '<div class="software_affiliate_sign_up_form">' . get_affiliate_sign_up_form_screen_content(array('current_page_id'=>$system_region_properties['page_id'], 'terms_page_id'=>$properties['terms_page_id'], 'submit_button_label'=>$properties['submit_button_label'], 'next_page_id'=>$properties['next_page_id'])) . '</div>';

                    break;
                    
                case 'affiliate sign up confirmation':
                    require_once(dirname(__FILE__) . '/get_affiliate_sign_up_confirmation_screen_content.php');

                    $system_output .= '<div class="software_affiliate_sign_up_confirmation">' . get_affiliate_sign_up_confirmation_screen_content() . '</div>';

                    break;
                    
                case 'affiliate welcome':
                    require_once(dirname(__FILE__) . '/get_affiliate_welcome_screen_content.php');

                    $system_output .= '<div class="software_affiliate_welcome">' . get_affiliate_welcome_screen_content() . '</div>';

                    break;
            }

            // If there are social networking buttons and the position is bottom, then output them here.
            if (
                ($output_social_networking_buttons != '')
                &&
                (
                    ($social_networking_position == 'bottom_left')
                    || ($social_networking_position == 'bottom_right')
                )
            ) {
                $system_output .= $output_social_networking_buttons;
            }

            // If there is an RSS feed for this system region's page,
            // and the RSS button was not included in the social networking buttons because there were none,
            // then output solo RSS button.
            if (
                ($output_rss_url != '')
                && ($output_social_networking_buttons == '')
            ) {
                $system_output .= '<div class="software_rss_link" style="margin-top: .5em; margin-bottom: .5em"><a href="' . $output_rss_url . '"><img src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/images/icon_rss.png" width="27" height="20" alt="RSS" title="' . lang('Subscribe to RSS feed') . '" border="0" /></a></div>';
            }
            
            // The page's comment settings as the shared comment rules read them
            // (includes/fn/comments.php); the HTML below still reads its texts and
            // switches from the region's page row.
            $comments_settings = pg_comments_settings($system_region_properties);

            // A page built in the visual editor shows a submitted form through its
            // form_item_view widget rather than a page type. Its comments belong
            // to that record, as on a legacy form item view page, and the widget's
            // access setting stands in for the page type's submitter security: a
            // record the visitor may not see gets no comments at all.
            $comments_page_type = $system_region_properties['page_type'];
            $comments_record = null;
            if (
                $comments_settings['enabled']
                && ($comments_page_type != 'form item view')
                && function_exists('pg_sw_record_comment_context')
            ) {
                $comments_record = pg_sw_record_comment_context($system_region_properties['page_id']);
                if ($comments_record !== null) {
                    $comments_page_type = 'form item view';
                }
            }

            // A designed page that shows one product (a standard page with a
            // catalog_item_view widget) reads as a catalog detail page: the
            // block shows the reviews of the product in its address, picked
            // and checked as the comments widget picks them, and nothing when
            // the address names no product the page could show. Every other
            // page keeps its own type, so its HTML is unchanged.
            $comments_product_view = false;
            $comments_product_item = null;
            if ($comments_settings['enabled'] && ($comments_record === null)) {
                $comments_page_type = pg_comment_thread_page_type($system_region_properties['page_id'], $comments_page_type);
                $comments_product_view = ($comments_page_type !== $system_region_properties['page_type']);
            }
            if ($comments_product_view) {
                $comments_product_item = pg_comment_address_item('catalog detail', pg_comment_address_item_facts($system_region_properties['page_id'], 'catalog detail', pg_sw_render_context(), true));
                if (($comments_product_item !== null) && ($comments_product_item['item_type'] !== '')) {
                    $comments_product_verified = pg_comment_thread_verify($system_region_properties['page_id'], $system_region_properties['page_type'], $comments_product_item['item_type'], $comments_product_item['item_id']);
                    if (!$comments_product_verified['accept']) {
                        $comments_product_item = null;
                    }
                }
            }

            // A page of a visual design on Bootstrap gets its comments in
            // Bootstrap's markup - cards, form controls, buttons - and an
            // editor gets the pencil on each comment without an edit mode. A
            // legacy theme keeps the classes its stylesheet was written for.
            $cm_bs = (($style_layout == 'visual_designer') || ($page_tree_code !== ''))
                  && !empty($pg_design_fw['bootstrap']);
            $cm_text     = 'software_input_text' . ($cm_bs ? ' form-control' : '');
            $cm_select   = 'software_select' . ($cm_bs ? ' form-select' : '');
            $cm_textarea = 'software_textarea' . ($cm_bs ? ' form-control' : '');
            $cm_file     = 'software_input_file' . ($cm_bs ? ' form-control' : '');
            $cm_check    = 'software_input_checkbox' . ($cm_bs ? ' form-check-input' : '');
            $cm_btn_secondary = $cm_bs ? ' btn btn-sm btn-outline-secondary' : '';

            // if comments are turned on for this page then output comments, add comment form, and watch comments area.
            // A comments widget that drew this page's thread owns it: no second list,
            // no second reader of the add_comment form state and no append to the
            // System region. A comments-block marker is still emptied further down,
            // as $comments_block_html stays empty.
            if ($comments_settings['enabled']) {
                pg_widget_load('comments');
            }

            if ($comments_settings['enabled'] && (($comments_record === null) || $comments_record['visible']) && (!$comments_product_view || ($comments_product_item !== null)) && !pg_comments_widget_drawn($system_region_properties['page_id'], $pg_cw_pages)) {
                $item_id = '0';
                $item_type = '';

                // Only known when a submitted form is being shown. A form item view
                // opened without a reference code (an editor previewing the page)
                // has none.
                $form_editor_user_id = '';
                $form_editor_username = '';
                $form_editor_email_address = '';
                $form_submitter_user_id = '';

                // The item thread the page shows; null on a page that shows no
                // item, whose block reads every comment on the page.
                $comments_thread = null;
                $sql_where_watchers = '';

                // 'missing' or 'off' when the product or product group of the
                // address is gone or switched off (pg_comment_catalog_item_state()).
                $comments_item_state = '';

                $comment_label = get_comment_label(array('label' => $system_region_properties['comments_label']));
                $output_comment_label = h($comment_label);
                $comment_label_lowercase = pg_comment_label_in_sentence($comment_label);
                $output_comment_label_lowercase = h($comment_label_lowercase);
                
                include_once('liveform.class.php');
                $liveform = new liveform('add_comment', $system_region_properties['page_id']);
                
                // if this page has a page type which shows data for different items, then get item id, item type, and prepare sql filter
                if (
                    ($comments_page_type == 'catalog')
                    || ($comments_page_type == 'catalog detail')
                    || ($comments_page_type == 'calendar event view')
                    || ($comments_page_type == 'form item view')
                ) {
                    switch($comments_page_type) {
                        case 'catalog':
                            // if there is a forward slash in the page name then get the items id
                            if (isset($_GET['page']) && (mb_strpos($_GET['page'], '/') !== FALSE)) {
                                $item = get_catalog_item_from_url();
                                $item_id = $item['id'];
                                
                            // else if there is a default product group set, then use that
                            } elseif ($catalog_product_group_id != 0) {
                                $item_id = $catalog_product_group_id;
                                
                            // else no product group can be found, so get top-level product group
                            } else {
                                $query = "SELECT id FROM product_groups WHERE parent_id = '0'";
                                $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
                                $row = mysqli_fetch_assoc($result);
                                $item_id = $row['id'];
                            }
                            
                            $item_type = 'product_group';
                            
                            break;
                        
                        case 'catalog detail':
                            // A designed product page: the product picked above.
                            if ($comments_product_view) {
                                $item_id = (string) $comments_product_item['item_id'];
                                $item_type = $comments_product_item['item_type'];

                            // if there is a forward slash in the page name then get the items information
                            } elseif (isset($_GET['page']) && (mb_strpos($_GET['page'], '/') !== FALSE)) {
                                $item = get_catalog_item_from_url();
                                $item_id = $item['id'];
                                
                                // if the item type is a product group, then set the item type accordingly
                                if ($item['type'] == 'product group') {
                                    $item_type = 'product_group';
                                    
                                // else if item type is a product, then set the item type accordingly
                                } elseif ($item['type'] == 'product') {
                                    $item_type = 'product';
                                }
                            }
                            break;
                            
                        case 'calendar event view':
                            // If the calendar event id was passed via the dynamic properties (e.g. by the site search indexing)
                            // then use that for calendar event id.
                            if (isset($dynamic_properties['calendar_event_id']) == true) {
                                $item_id = $dynamic_properties['calendar_event_id'];
                                $item_type = 'calendar_event';

                            // Otherwise if an id was passed through the URL, then use that for the calendar event id.
                            } else if (!empty($_GET['id'])) {
                                $item_id = $_GET['id'];
                                $item_type = 'calendar_event';
                            }

                            break;
                            
                        case 'form item view':
                            // If the form id was passed via the dynamic properties (e.g. by the site search indexing)
                            // then get information for submitted form in a certain way.
                            if (isset($dynamic_properties['form_id']) == true) {
                                $submitted_form = db_item(
                                    "SELECT
                                        forms.id,
                                        forms.form_editor_user_id,
                                        user.user_username AS form_editor_username,
                                        user.user_email AS form_editor_email_address,
                                        forms.user_id
                                    FROM forms
                                    LEFT JOIN user ON forms.form_editor_user_id = user.user_id
                                    WHERE forms.id = '" . escape($dynamic_properties['form_id']) . "'");
                                
                                $item_id = $submitted_form['id'];
                                $form_editor_user_id = $submitted_form['form_editor_user_id'];
                                $form_editor_username = $submitted_form['form_editor_username'];
                                $form_editor_email_address = $submitted_form['form_editor_email_address'];
                                $form_submitter_user_id = $submitted_form['user_id'];
                                $item_type = 'submitted_form';

                            // A designed detail page: the record its widget shows (?r= of
                            // the widget's own custom form), already read above.
                            } else if ($comments_record !== null) {
                                $item_id = $comments_record['form']['id'];
                                $form_editor_user_id = $comments_record['form']['form_editor_user_id'];
                                $form_editor_username = $comments_record['form']['form_editor_username'];
                                $form_editor_email_address = $comments_record['form']['form_editor_email_address'];
                                $form_submitter_user_id = $comments_record['form']['user_id'];

                                $item_type = 'submitted_form';

                            // Otherwise if a reference code was passed through the URL, then get submitted form info in a different way.
                            } else if (!empty($_GET['r']) && is_string($_GET['r'])) {
                                $query =
                                    "SELECT
                                        forms.id,
                                        forms.form_editor_user_id,
                                        user.user_username AS form_editor_username,
                                        user.user_email AS form_editor_email_address,
                                        forms.user_id
                                    FROM forms
                                    LEFT JOIN user ON forms.form_editor_user_id = user.user_id
                                    WHERE forms.reference_code = ?";
                                $result = db_q($query, array((string) $_GET['r'])) or output_error('Query failed.');
                                $row = mysqli_fetch_assoc($result);

                                // A record the page keeps from this visitor has no thread here.
                                require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_record_shown.php');

                                if ($row && pg_classic_record_hidden($system_region_properties['page_id'], $row['id'])) {
                                    $row = null;
                                }

                                $item_id = $row['id'] ?? null;
                                $form_editor_user_id = $row['form_editor_user_id'] ?? null;
                                $form_editor_username = $row['form_editor_username'] ?? null;
                                $form_editor_email_address = $row['form_editor_email_address'] ?? null;
                                $form_submitter_user_id = $row['user_id'] ?? null;
                                
                                $item_type = 'submitted_form';
                            }
                            break;
                    }
                    
                    $comments_thread = array('item_type' => $item_type, 'item_id' => $item_id);

                    if (($comments_page_type == 'catalog') || ($comments_page_type == 'catalog detail')) {
                        $comments_item_state = pg_comment_catalog_item_state($item_type, $item_id);
                    }

                    // store the sql where here, because we will need this later for the watchers area
                    $sql_where_watchers = pg_comments_thread_sql($comments_thread);
                }

                $form_submitter_email_address = '';

                // We will need the form submitter email address in various areas below,
                // so get that now if necessary.
                if (
                    ($comments_page_type == 'form item view')
                    and $system_region_properties['comments_watcher_email_page_id']
                ) {
                    $form_submitter_email_address = get_submitter_email_address($item_id);
                }

                // The search index stores what an anonymous visitor reads of
                // a record on a visual page, even when an editor's click on
                // the panel button runs it.
                $comments_for_search_index = ($comments_record !== null)
                    && defined('UPDATE_SEARCH_INDEX') && (UPDATE_SEARCH_INDEX === true);

                // The author of a public thread is a follower like anybody else:
                // counted, and offered to stop, as one.
                if (($form_submitter_email_address != '') && $system_region_properties['comments_submitter_email_page_id']
                    && pg_comment_author_follows($system_region_properties['page_id'], $item_id, USER_LOGGED_IN && !$comments_for_search_index)) {
                    $system_region_properties['comments_submitter_email_page_id'] = 0;
                }

                // Who reads the thread: staff (edit access to this page), the
                // shown record's form editor, and the comments this browser
                // session added.
                $comments_viewer = pg_comments_viewer($edit_access, ($comments_page_type == 'form item view') ? array('form_editor_user_id' => $form_editor_user_id, 'form_editor_username' => $form_editor_username) : null, $comments_for_search_index);
                // A record that left other pages is shown with their threads.
                $comments_viewer = pg_comments_viewer_left($comments_viewer, $system_region_properties['page_id'], $comments_record, pg_comment_own_session());
                $form_editor = $comments_viewer['form_editor'];

                // The comments this visitor reads, a product's review thread
                // newest first and every other thread oldest first: everyone the
                // published ones and their own of this session, staff and the
                // form editor every one. While featured comments exist and
                // ?comments is unset or 'featured', only the featured ones;
                // the count is of all of them. $comments, the page's comments
                // switch above, holds the rows from here on as it always has,
                // so a second blank <system> region of the page draws no
                // comments. A thread of more than PG_COMMENTS_BLOCK_PAGE
                // comments is read one page at a time (?comments_page=, else
                // the page that holds ?comment=, else the newest); the search
                // index reads it whole, as it does the comments widget.
                $comments_part_asked = (defined('UPDATE_SEARCH_INDEX') && (UPDATE_SEARCH_INDEX === true)) ? array() : array(
                    'size' => PG_COMMENTS_BLOCK_PAGE,
                    'page' => pg_comments_widget_page_param($_GET['comments_page'] ?? null),
                    'comment' => pg_comment_parent_posted_id($_GET['comment'] ?? null),
                );
                $comments_read = pg_comments_rows($system_region_properties['page_id'], $comments_thread, $comments_viewer, array('featured' => 'filter', 'view' => $_GET['comments'] ?? null, 'part' => $comments_part_asked));
                $comments_part = $comments_read['part'] ?? null;
                $comments_in_parts = !empty($comments_read['in_parts']);
                $number_of_comments = $comments_read['count'];
                $featured_comments_exist = $comments_read['has_featured'];
                $featured = $comments_read['featured_view'];
                $comments = $comments_read['rows'];

                // Whether the thread takes new comments: an item's own switch in
                // allow_new_comments_for_items when it has one, else the page's.
                $allow_new_comments = pg_comments_allow_new($system_region_properties['page_id'], $item_type, $item_id, $comments_settings['allow_new']);

                // The add comment form is drawn while the thread takes comments
                // and its product or product group is on sale.
                $add_comment_shown = $allow_new_comments && ($comments_item_state === '');

                $output_comments = '';
                
                // if there is at least one comment, then prepare to output list of comments
                if (count($comments) > 0) {
                    $output_title = '';
                    $output_switch = '';

                    // If featured comments are being outputted, then prepare values for that.
                    if ($featured == true) {
                        $output_title =
                        lang('Featured ') .
                        h(get_comment_label(array(
                            'label' => $system_region_properties['comments_label'],
                            'number' => $comments_part ? $comments_part['total'] : count($comments))));
                        // Same address with comments=all; the rest of the query is kept.
                        $output_switch_url = h(pg_comment_view_switch_url(get_request_uri(), 'all', $comments_in_parts) . '#software_comments');
                        $output_switch = '<a href="' . $output_switch_url . '" class="show_all">' . lang('Show All') . ' (' . pg_format_number($number_of_comments, 0) . ')</a> &nbsp; &nbsp; ';
						


                    // Otherwise all comments are being outputted, so prepare values for that.
                    } else {
                        $output_title =
                            pg_format_number($number_of_comments, 0) . ' ' .
                            h(get_comment_label(array(
                                'label' => $system_region_properties['comments_label'],
                                'number' => $number_of_comments)));
						

                        // If there are featured comments, then output switch for that.
                        if ($featured_comments_exist == true) {
                            // Same address without the comments parameter.
                            $output_switch_url = h(pg_comment_view_switch_url(get_request_uri(), '', $comments_in_parts) . '#software_comments');
                            $output_switch = '<a href="' . $output_switch_url . '" class="show_featured">' . lang('Show Featured') . '</a> &nbsp; &nbsp; ';
							
                           
                        }
                    }
                    
                    // start the list of comments with a heading with the number of comments

					$software_add_comment_link_label ='';
                    $software_add_comment_link_label = lang(array('string'=>'Add {var:1}','vars'=>$output_comment_label));
                    $output_add_comment_link = $add_comment_shown
                        ? '<a href="#software_add_comment" class="add_comment">' . $software_add_comment_link_label . '</a>'
                        : '';
					
                    if ($cm_bs) {
                        $output_comments =
                            '<a id="software_comments"></a>
                            <div class="comments_heading d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                                <h2 class="title h5 mb-0">' . $output_title . '</h2>
                                <div class="links d-flex flex-wrap align-items-center gap-3 small">' . str_replace(' &nbsp; &nbsp; ', '', $output_switch) . $output_add_comment_link . '</div>
                            </div>';
                    } else {
                        $output_comments =
                            '<a id="software_comments"></a>
                            <div class="comments_heading">
                                <table width="100%" border="0">
                                    <tr>
                                        <td class="title mobile_left mobile_width">' . $output_title . '</td>
                                        <td class="links mobile_left" style="text-align: right">' . $output_switch . $output_add_comment_link . '</td>
                                    </tr>
                                </table>
                            </div>';
                    }
                    
                    // A comment keeps the number it has in the whole thread.
                    $count = $comments_part ? $comments_part['before'] : 0;
                    
                    // loop through all comments in order to prepare to output them
                    foreach ($comments as $comment) {
                        // increment the counter
                        $count++;

                        // Who edits a comment written on a page the record
                        // left is asked of that page.
                        $comment_edit_access = !empty(pg_comments_viewer_on($comments_viewer, $comment['page_id'] ?? 0)['staff']);

                        $output_edit_container_start = '';
                        $output_edit_container_start = '';
                        $output_published_notices = '';
                        
                        // Only produced in edit mode, but both are printed when the
                        // comment is assembled further below.
                        $output_edit_container_start = '';
                        $output_edit_container_end = '';

                        // If the visitor has edit access to this page and edit mode is on,
                        // then output grids.
                        if (($comment_edit_access) && ($mode == 'edit') && !$cm_bs) {
                            $output_edit_container_start = '<div class="edit_mode" style="position: relative; outline: 1px dashed #4780C5;"><a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_comment.php?id=' . $comment['id'] . '&send_to=' . h(urlencode(get_request_uri())) . '" class="software_pinegrap_inline_edit_button page" title="' . lang('Comment') . ': #' . pg_format_number($count, 0) . '">' . $edit_label . '</a><div style="padding: 2em 0 0 0">';
                            $output_edit_container_end = '</div></div>';
                        }

                        // If the comment is not published,
                        // and the visitor has edit access to this page or is the form editor,
                        // then output published status.
                        if (
                            ($comment['published'] == '0')
                            && ($comment_edit_access || $form_editor)
                        ) {

                            $output_published_notices .= lang('Not Published');

                            if ($comment['publish_date_and_time'] != '0000-00-00 00:00:00') {
                                $output_relative_time = get_relative_time(array('timestamp' => strtotime($comment['publish_date_and_time'])));

                                // Change "A moment ago/from now" so the "A" is lowercase,
                                // because the relative time will appear in the middle of a phrase.
                                // We can't just lowercase the whole thing, because the
                                // relative time will sometimes contain things like "March 15".
                                $output_relative_time = str_replace(lang('A moment'),lang('a moment'), $output_relative_time);

                                $output_published_notices .= ' (' . lang(array('string'=>'scheduled for {var:1}','vars'=>$output_relative_time));

                                if ($comment['publish_cancel']) {
                                    $output_published_notices .= ', ' . lang(array('string'=>'unless a new {var:1} is added first','vars'=>$output_comment_label_lowercase));
                                }

                                $output_published_notices .= ')';
                            }
                        }

                        $output_featured_class = '';

                        // If this comment is featured, then output featured class.
                        if ($comment['featured'] == 1) {
                            $output_featured_class = ' featured';
                        }
                        
                        // If there were comments added this session,
                        // and if the visitor added this comment this session,
                        // and if the comment is not published,
                        // and if the comment is not scheduled,
                        // then output notice
                        if (
                            (isset($_SESSION['software']['added_comments']))
                            && (in_array($comment['id'], $_SESSION['software']['added_comments']) == TRUE)
                            && ($comment['published'] == '0')
                            && ($comment['publish_date_and_time'] == '0000-00-00 00:00:00')
                        ) {
                            if ($output_published_notices != '') {
                                $output_published_notices .= '<br />';
                            }

							$output_published_notices ='';
                            $output_published_notices .= lang(array('string'=>'Your {var:1} is awaiting approval','vars'=>$output_comment_label_lowercase));
                        }
                        
                        // No name, or the stored 'Anonymous', reads in the site language.
                        $comment['name'] = pg_comment_display_name($comment['name']);
                        
                        $output_submitter_name = '';
                        
                        // if the visitor has edit access to this page and there is a username for the user that submitted this comment, then prepare to output the username next to name
                        if (($comment_edit_access == TRUE) && ($comment['username'] != '')) {
                            $submitter_name = '';
                            
                            // if the username is the same as the display name, then get the user's full name from their contact record
                            if ($comment['username'] == $comment['name']) {
                                // get the user's contact info
                                $query =
                                    "SELECT
                                        contacts.first_name,
                                        contacts.last_name
                                    FROM user
                                    LEFT JOIN contacts ON user.user_contact = contacts.id
                                    WHERE user.user_id = ?";
                                $result = db_q($query, array((string) $comment['user_id'])) or output_error('Query failed');
                                $row = mysqli_fetch_assoc($result);
                                $first_name = $row['first_name'];
                                $last_name = $row['last_name'];
                                
                                // if the first name is not blank, then add it to the submitter name
                                if ($first_name != '') {
                                    $submitter_name = $first_name;
                                }
                                
                                // if the last name is not blank, then add it to the submitter name
                                if ($last_name != '') {
                                    if ($first_name != '') {
                                        $submitter_name .= ' ';
                                    }
                                    
                                    $submitter_name .= $last_name;
                                }
                            }
                            
                            // if the submitter name is blank, then set the username as the submitter's name
                            if ($submitter_name == '') {
                                $submitter_name = $comment['username'];
                            }
                            
                            // output the submitter name
                            $output_submitter_name = ' (' . h($submitter_name) . ')';
                        }
                        
                        $output_badge = '';
                        
                        // If the badge is enabled for the comment submitter and there is a badge label, then output badge.
                        if (
                            ($comment['user_badge'] == 1)
                            &&
                            (
                                ($comment['user_badge_label'] != '')
                                || (BADGE_LABEL != '')
                            )
                        ) {
                            // If the user has a badge label, then use that.
                            if ($comment['user_badge_label'] != '') {
                                $badge_label = $comment['user_badge_label'];

                            // Otherwise, the user does not have a badge label, so use default label.
                            } else {
                                $badge_label = BADGE_LABEL;
                            }

                            $output_badge = ' <span class="software_badge ' . h(get_class_name($badge_label)) . '">' . h($badge_label) . '</span>';
                        }

                        // A review written from a verified purchase says so
                        // beside the name (includes/fn/reviews.php).
                        $output_verified_purchase = '';

                        if ((int) $comment['verified_order_id'] > 0) {
                            $output_verified_purchase = ' <span class="software_verified_purchase' . ($cm_bs ? ' badge rounded-pill text-bg-success ms-1' : '') . '">' . h(lang('Verified purchase')) . '</span>';
                        }

                        // The store's reply, under the review it answers.
                        $output_seller_reply = pg_review_reply_html(
                            $comment['seller_reply'],
                            ((int) $comment['seller_reply_at'] > 0) ? get_relative_time(array('timestamp' => $comment['seller_reply_at'])) : '',
                            $cm_bs);

                        $output_submitted_date_and_time = '';
                        
                        // if the page is set so that the submitted date & time should be shown, then output it
                        if ($system_region_properties['comments_show_submitted_date_and_time'] == 1) {
                            $output_submitted_date_and_time = '<div class="date_and_time">' . get_relative_time(array('timestamp' => $comment['created_timestamp'])) . '</div>';
                        }
                        
                        $output_file_attachment = '';
                        
                        // if there is a file attachment, then output it
                        if ($comment['file_name'] != '') {
                            // we are using a separate link for the image and the file name because we don't want an underline on the image and we don't want to have to update all themes with new CSS
                            $output_file_attachment = $cm_bs
                                ? '<div class="software_attachment small mt-3 d-flex align-items-center gap-2"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M4.5 3a2.5 2.5 0 0 1 5 0v9a1.5 1.5 0 0 1-3 0V5a.5.5 0 0 1 1 0v7a.5.5 0 0 0 1 0V3a1.5 1.5 0 1 0-3 0v9a2.5 2.5 0 0 0 5 0V5a.5.5 0 0 1 1 0v7a3.5 3.5 0 1 1-7 0z"/></svg><a href="' . OUTPUT_PATH . h(encode_url_path($comment['file_name'])) . '" target="_blank">' . h($comment['file_name']) . '</a> <span class="text-body-secondary">(' . convert_bytes_to_string($comment['file_size']) . ')</span></div>'
                                : '<div class="software_attachment" style="margin-top: 1.5em"><a href="' . OUTPUT_PATH . h(encode_url_path($comment['file_name'])) . '" target="_blank" style="background: none; padding: 0"><img src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/images/icon_attachment.png" width="16" height="16" alt="attachment" title="" border="0" style="padding-right: .5em; vertical-align: middle" /></a><a href="' . OUTPUT_PATH . h(encode_url_path($comment['file_name'])) . '" target="_blank">' . h($comment['file_name']) . '</a> (' . convert_bytes_to_string($comment['file_size']) . ')</div>';
                        }

                        // A review photo shows as a thumbnail above its link.
                        if (!empty($comments_read['review']) && ($output_file_attachment !== '') && pg_comment_file_is_image($comment['file_name'])) {
                            $output_file_attachment = '<div class="software_attachment_photo' . ($cm_bs ? ' mt-3' : '" style="margin-top: 1.5em') . '">' . pg_comment_image_thumbnail_html($comment['file_name']) . '</div>' . $output_file_attachment;
                        }
                        
                        //command rating
                        //if rating is not 0 than 
                        $output_comment_rating = '';
                        if($comments_rating != false && $comment['rating'] != 0){
                            $i = 1;
                            $stars = '';
                            //we output 5 star svg icon
                            while($i <= 5){
                                //output filled stars while rating
                                if($comment['rating'] >= $i){
                                    $stars .= '<span class="star-fill"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-star-fill" viewBox="0 0 16 16"><path d="M3.612 15.443c-.386.198-.824-.149-.746-.592l.83-4.73L.173 6.765c-.329-.314-.158-.888.283-.95l4.898-.696L7.538.792c.197-.39.73-.39.927 0l2.184 4.327 4.898.696c.441.062.612.636.282.95l-3.522 3.356.83 4.73c.078.443-.36.79-.746.592L8 13.187l-4.389 2.256z"/></svg></span>';
                                }else{
                                    //else output not unfilled stars.
                                    $stars .= '<span class="star"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-star" viewBox="0 0 16 16"><path d="M2.866 14.85c-.078.444.36.791.746.593l4.39-2.256 4.389 2.256c.386.198.824-.149.746-.592l-.83-4.73 3.522-3.356c.33-.314.16-.888-.282-.95l-4.898-.696L8.465.792a.513.513 0 0 0-.927 0L5.354 5.12l-4.898.696c-.441.062-.612.636-.283.95l3.523 3.356-.83 4.73zm4.905-2.767-3.686 1.894.694-3.957a.565.565 0 0 0-.163-.505L1.71 6.745l4.052-.576a.525.525 0 0 0 .393-.288L8 2.223l1.847 3.658a.525.525 0 0 0 .393.288l4.052.575-2.906 2.77a.565.565 0 0 0-.163.506l.694 3.957-3.686-1.894a.503.503 0 0 0-.461 0z"/></svg></span>';
                                }
                                $i++;
                            }
                            //output comment rating
                            $output_comment_rating = '
                            <div class="rating">' . $stars . '</div>';
                        }

                        // Output comment.
                        // The c-123 in the bookmark anchor id attribute is the
                        // new standard that is shorter. We are leaving the old
                        // software_comment_123 in the name attribute for backwards
                        // compatibility reasons.  Should remove sometime in the future.

						if ($cm_bs) {
						    $cm_comment =
						        '<div class="comment card mb-3' . $output_featured_class . ($output_featured_class !== '' ? ' border-primary' : '') . '">
						            <a id="c-' . $comment['id'] . '" name="software_comment_' . $comment['id'] . '"></a>
						            <div class="card-body' . (($comment_edit_access && function_exists('pg_sw_add_edit_chip')) ? ' ps-5' : '') . '">
						                ' . ($output_published_notices !== '' ? '<div class="notice small text-danger mb-2">' . $output_published_notices . '</div>' : '') . '
						                ' . ($output_comment_rating !== '' ? str_replace('class="rating"', 'class="rating text-warning mb-1"', $output_comment_rating) : '') . '
						                <div class="name_line d-flex flex-wrap align-items-center gap-1 pe-4">
						                    <span class="name fw-semibold">' . h($comment['name']) . '</span>' . $output_submitter_name
						                    . str_replace('class="software_badge ', 'class="software_badge badge rounded-pill text-bg-secondary ms-1 ', $output_badge)
						                    . $output_verified_purchase . '
						                </div>
						                ' . str_replace('class="date_and_time"', 'class="date_and_time small text-body-secondary"', $output_submitted_date_and_time) . '
						                <div class="message mt-2">' . convert_text_to_html($comment['message']) . '</div>
						                ' . $output_file_attachment . '
						                ' . $output_seller_reply . '
						            </div>
						            <a href="javascript:void(0)" class="share btn btn-link btn-sm text-body-secondary position-absolute top-0 end-0 m-2 p-1 lh-1" title="' . lang('Share') . ': ' . $output_comment_label . '" aria-label="' . lang('Share') . '" data-id="' . $comment['id'] . '">
						                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M13.5 1a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3M11 2.5a2.5 2.5 0 1 1 .603 1.628l-6.718 3.12a2.5 2.5 0 0 1 0 1.504l6.718 3.12a2.5 2.5 0 1 1-.488.876l-6.718-3.12a2.5 2.5 0 1 1 0-3.256l6.718-3.12A2.5 2.5 0 0 1 11 2.5m-8.5 4a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3m11 5.5a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3"/></svg>
						            </a>
						        </div>';
						    // The pencil for an editor of this page, without an edit mode.
						    if ($comment_edit_access && function_exists('pg_sw_add_edit_chip') && pg_sw_edit_chips_on()) {
						        $cm_comment = pg_sw_add_edit_chip($cm_comment, OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_comment.php?id=' . (int)$comment['id'] . '&send_to=' . urlencode(get_request_uri()), lang('Edit the comment'), 'page');
						    }
						    $output_comments .= $cm_comment;
						} else {
						    $output_comments .=
                            $output_edit_container_start . '
                            <div class="comment row_' . ($count % 2) . $output_featured_class . '" style="position: relative">
                                <a id="c-' . $comment['id'] . '" name="software_comment_' . $comment['id'] . '"></a>
                                <div class="notice">' . $output_published_notices . '</div>
                                ' . $output_comment_rating . '
                                <div class="name_line">
                                    ' . lang(array('string'=>'{var:1} {var:2}','vars'=>array('<span class="added_by">' . lang('Added by') . '</span>','<span class="name">' . h($comment['name']) . '</span>') )) .
                                    $output_submitter_name . $output_badge . $output_verified_purchase . '
                                </div>
                                ' . $output_submitted_date_and_time . '
                                <br />
                                <div class="message">' . convert_text_to_html($comment['message']) . '</div>
                                ' . $output_file_attachment . '
                                ' . $output_seller_reply . '
                                <a href="javascript:void(0)" class="share" style="position: absolute; top: 1em; right: 1em; padding: .25em" title="' . lang('Share') . ': ' . $output_comment_label . '" data-id="' . $comment['id'] . '">
                                        <img src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/images/share.png" width="20" height="20" alt="' . lang('Share') . '" style="opacity: 0.15">
                                </a>
                            </div>
                            ' . $output_edit_container_end;
						}
                    }

                    // The way to the rest of a long thread, in the view shown.
                    // An e-mail has no address of its own to lead to.
                    if ($comments_part && !$email) {
                        $output_comments .= pg_comments_part_links_html($comments_part, $cm_bs, pg_comment_view_switch_url(get_request_uri(), ($featured_comments_exist && !$featured) ? 'all' : '', true));
                    }
                }
                
                $output_allow_new_comments_form = '';
                
                // if the user has edit rights to this page, then output form that will allow the user to allow/disallow new comments
                if ($edit_access == TRUE) {
                    $liveform_allow_or_disallow_new_comments = new liveform('allow_or_disallow_new_comments', $system_region_properties['page_id']);
                    
                    // if new comments are allowed, then prepare action and prepare to output disallow button
                    if ($allow_new_comments == TRUE) {
                        $action = 'disallow';
                        $output_allow_new_comments_button_label_prefix = lang(array('string'=>'Do Not Allow New {var:1}','vars'=>h(get_comment_label(array('label' => $system_region_properties['comments_label'],'number' => 2)))));
                       
                    // else new comments are not allowed, so prepare action and prepare to output allow button
                    } else {
                        $action = 'allow';
                        $output_allow_new_comments_button_label_prefix = lang(array('string'=>'Allow New {var:1}','vars'=>h(get_comment_label(array('label' => $system_region_properties['comments_label'],'number' => 2)))));
                    }
                    
                    $output_allow_new_comments_form =
                        '<a id="software_allow_or_disallow_new_comments"></a>
                        <form action="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/allow_or_disallow_new_comments.php" method="post" style="margin-top: 1em; margin-bottom: 1em">
                            ' . get_token_field() . '
                            ' . $liveform_allow_or_disallow_new_comments->output_field(array('type'=>'hidden', 'name'=>'send_to', 'value'=>get_request_uri())) . '
                            ' . $liveform_allow_or_disallow_new_comments->output_field(array('type'=>'hidden', 'name'=>'page_id', 'value'=>$system_region_properties['page_id'])) . '
                            ' . $liveform_allow_or_disallow_new_comments->output_field(array('type'=>'hidden', 'name'=>'item_id', 'value'=>$item_id)) . '
                            ' . $liveform_allow_or_disallow_new_comments->output_field(array('type'=>'hidden', 'name'=>'item_type', 'value'=>$item_type)) . '
                            ' . $liveform_allow_or_disallow_new_comments->output_field(array('type'=>'hidden', 'name'=>'action', 'value'=>$action)) . '
                            <input type="submit" name="submit" value="' . $output_allow_new_comments_button_label_prefix . '" class="software_input_submit_secondary new_comments_button' . $cm_btn_secondary . '" />
                        </form>';
                }

                // Assume that the visitor is not a watcher, until we find out otherwise.
                // We will use this in several places below.
                $visitor_is_a_watcher = false;

                // If watching is enabled and the visitor is logged in,
                // then continue to check if visitor is a watcher.
                if (
                    ($system_region_properties['comments_watcher_email_page_id'] != 0)
                    && (USER_LOGGED_IN == true)
                ) {
                    $query = 
                        "SELECT id
                        FROM watchers
                        WHERE
                            (
                                (user_id = '" . USER_ID . "')
                                || " . pg_viewer_email_match_sql('email_address', pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS)) . "
                            )
                            AND (page_id = '" . escape($system_region_properties['page_id']) . "')$sql_where_watchers";
                    // Of a record, a watcher of a page it left counts too.
                    if ($comments_record !== null) {
                        require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_record_threads.php');
                        $visitor_is_a_watcher = pg_comment_record_watches($system_region_properties['page_id'], $comments_record['form'],
                            "(user_id = '" . USER_ID . "') || " . pg_viewer_email_match_sql('email_address', pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS)));
                    } else {
                        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

                        // if the user is already a watcher, then remember that
                        if (mysqli_num_rows($result) > 0) {
                            $visitor_is_a_watcher = true;
                        }
                    }
                }
                
                $output_comment_form = '';
                $output_disallow_new_comment_message = '';
                $add_comment_login_message_shown = false;
                $add_comment_heading ='';

                // A review of a product comes only from somebody who bought it
                // (includes/fn/reviews.php): a visitor is asked to sign in, and a
                // customer with no purchase of it left to review is told so, before
                // anything is typed that add_comment.php would turn away. Staff,
                // who may edit the page, are not asked.
                $review_refusal = '';

                if ($add_comment_shown && !$edit_access && pg_review_gate_applies($item_type, $item_id)) {
                    $review_refusal = pg_review_eligibility(USER_LOGGED_IN ? (int) USER_ID : 0, $item_type, $item_id)['refusal'];
                }

                // A product review takes a file by the photo review setting
                // alone, and only an image (includes/fn/reviews.php).
                $review_photo_thread = pg_review_gate_applies($item_type, $item_id);
                $comments_file_field_on = pg_comment_attachments_allowed(($system_region_properties['comments_allow_file_attachments'] == 1), $review_photo_thread, pg_review_photos_on());

                // if new comments are allowed, then prepare to output add comment form.
                if ($add_comment_shown) {
                    // add the stuff at the start of the comment form
                    $add_comment_heading =lang(array('string'=>'Add {var:1}','vars'=>$output_comment_label));


                    $output_comment_form = $cm_bs
                        ? '<a id="software_add_comment"></a>
                        ' . $liveform->output_errors() . '
                        <h3 class="add_comment_heading h6 mt-4 mb-2">' . $add_comment_heading . '</h3>
                        ' . ($system_region_properties['comments_message'] !== '' ? '<p class="add_comment_message small text-body-secondary mb-2">' . h($system_region_properties['comments_message']) . '</p>' : '')
                        : '<a id="software_add_comment"></a>
                        ' . $liveform->output_errors() . '
                        <div class="add_comment_heading">'.$add_comment_heading.':</div>
                        <div class="add_comment_message">' . h($system_region_properties['comments_message']) . '</div>';
                    
                    // if the user is not logged in and a login is required to comment, then output the login message
                    if (!pg_comment_form_signed_in(isset($_SESSION['sessionusername']), $user) && (($system_region_properties['comments_require_login_to_comment'] == 1) || ($review_refusal === 'sign_in'))) {
                        // On a designed page the designed sign-in page, on a
                        // classic one the live registration entrance page.
                        $link_url = h(pg_comments_widget_login_url($system_region_properties['page_id'], pg_visitor_return_url('#software_add_comment')));
                        
                        $output_link = '';
                        
                        // rel="nofollow" is load-bearing here, not decoration.
                        //
                        // This link carries the current article in send_to, so
                        // every article renders a DIFFERENT sign-in URL. A
                        // crawler reads those as thousands of separate pages
                        // and fetches them all, and every crawler does it
                        // independently.
                        //
                        // Measured on a live site: the sign-in page was the
                        // single most requested page on the whole installation
                        // with 1.7 million views, against 100-200 real visitors
                        // a day from search. It burned the crawl budget that
                        // should have gone to the articles, inflated the
                        // visitor counter past any use, and filled the view and
                        // visitor tables. The firewall was right not to block
                        // it: Googlebot was behaving correctly. The mistake was
                        // inviting it.
                        //
                        // Signing in is an action, not a document. Nothing on
                        // the other side of this link belongs in an index.
                        if ($review_refusal === 'sign_in') {
                            $output_link = lang(array('string'=>'Please {var:1} to review a product you bought.','vars'=>array('<a style="font-weight: bold;" rel="nofollow" href="' . $link_url . '">' . lang('login or register') . '</a>')));
                        } elseif ($system_region_properties['comments_watcher_email_page_id'] != 0) {
                            $output_link = lang(array('string'=>'Please {var:1} to add your {var:2} or get notified when a {var:2} is added.','vars'=>array('<a style="font-weight: bold;" rel="nofollow" href="' . $link_url . '">' . lang('login or register') . '</a>',$output_comment_label_lowercase)));
                        // else output the standard link
                        } else {
                            $output_link = lang(array('string'=>'Please {var:1} to add your {var:2}.','vars'=>array('<a style="font-weight: bold;" rel="nofollow" href="' . $link_url . '">' . lang('login or register') . '</a>',$output_comment_label_lowercase)));
                        }

                        // Remember that we have already told the visitor to login to add a comment,
                        // so that we don't show redundant info below for the watcher area.
                        $add_comment_login_message_shown = true;
                        
                        // output the link
                        $output_comment_form .= $cm_bs
                            ? '<div class="text-box-notice alert alert-secondary">' . $output_link . '</div>'
                            : '<div class="text-box-notice" style="display: inline-block; margin-bottom: 1em;">' . $output_link . '</div>';

                    // A signed-in customer who has nothing bought left to review
                    // is told why instead of being given the form.
                    } elseif ($review_refusal !== '') {
                        $output_comment_form .= $cm_bs
                            ? '<div class="text-box-notice alert alert-secondary">' . h(pg_review_refusal_message($review_refusal)) . '</div>'
                            : '<div class="text-box-notice" style="display: inline-block; margin-bottom: 1em;">' . h(pg_review_refusal_message($review_refusal)) . '</div>';

                    // else prepare and output the comment form
                    } else {
                        // assume that we don't need to set enctype for HTML form until we find out otherwise
                        $enctype = '';
                        
                        // if file attachments are allowed for comments, then prepare to set enctype for HTML form
                        if ($comments_file_field_on) {
                            $enctype = ' enctype="multipart/form-data"';
                        }
                        
                        $folders_that_user_has_access_to = array();

                        // A session whose user row was not read is drawn as a visitor's.
                        $comment_form_signed_in = pg_comment_form_signed_in(isset($_SESSION['sessionusername']), $user);
                        
                        // If the user is a basic user then get the folders they have access to.
                        if ($comment_form_signed_in && isset($user['role']) && ($user['role'] == 3)) {
                            $folders_that_user_has_access_to = get_folders_that_user_has_access_to($user['id']);
                        }
                        
                        $output_comment_name_field = '';
                        $output_name_optional_label = '';

                        // A label in the running text of the older markup looks
                        // like that text, whatever the theme gives its labels.
                        $comment_label_style = 'margin: 0; padding: 0; font: inherit; color: inherit; text-transform: inherit; letter-spacing: inherit';
                        
                        // if the user is not logged in,
                        // or if the user is greater than a user role
                        // or if the user has edit rights to this page
                        // or if the user is viewing a submitted form and the user is the form editor for this form
                        // then output the name input field
                        if (
                            ($comment_form_signed_in == FALSE)
                            || (($user['role'] != '') && ($user['role'] < 3))
                            || (check_folder_access_in_array(pg_page_judged_folder($system_region_properties['page_id'], $system_region_properties['page_folder']), $folders_that_user_has_access_to) == TRUE)
                            || (($item_type == 'submitted_form') && ($user['id'] == $form_editor_user_id))
                        ) {
                            $output_name_optional_label = lang(' (optional)');
                            
                            // If the user is signed in and the add comment form was not just submitted,
                            // then prefill the name field with the display name of the account's contact.
                            if ($comment_form_signed_in && (isset($_SESSION['software']['liveforms']['add_comment'][$system_region_properties['page_id']]) == FALSE)) {
                                $contact = pg_comment_member_contact($user['id']);
                                $liveform->assign_field_value('name', pg_contact_display_name($contact['first_name'], $contact['last_name'], $contact['nickname']));
                            }
                            
                            // Staff's answer in a customer's conversation is signed with the site's
                            // name when the name is left empty (add_comment.php); the field says so.
                            $comment_name_hint = '';

                            if ($comment_form_signed_in && ($item_type == 'submitted_form')) {
                                $comment_conversation = pg_comment_is_conversation($item_type, $comments_record, ($comments_record !== null) ? 0
                                    : db_value("SELECT submitter_security FROM form_item_view_pages WHERE (page_id = '" . (int) $system_region_properties['page_id'] . "') AND (collection = 'a')"));

                                if (pg_comment_signed_by_site($comment_conversation, 'typed', $user['id'], pg_comment_conversation_sender($item_id, $form_submitter_user_id, $user['id']))) {
                                    $comment_name_hint = pg_comment_name_hint();
                                }
                            }

                            // output the name input field
                            $output_comment_name_field = $liveform->output_field(array('type'=>'text', 'name'=>'name', 'id'=>'comment_name', 'maxlength'=>'50', 'size'=>'32', 'placeholder'=>$comment_name_hint, 'class'=>$cm_text));
                        
                        // Else the user is signed in and may not type a name: the name comes from
                        // pg_comment_member_name(), which add_comment.php asks too. On a page of a
                        // visual design it is the contact's display name, elsewhere the login
                        // username. The comment's own page decides, also in a region that shows
                        // another page's comments.
                        } else {
                            $comments_designed = pg_sw_page_is_visual($system_region_properties['page_id']);
                            $contact = (($system_region_properties['comments_allow_user_to_select_name'] == 1) || $comments_designed)
                                ? pg_comment_member_contact($user['id'])
                                : array();

                            // If the user is allowed to select a name, then output the pick list
                            // (the options are keyed by their escaped label).
                            if ($system_region_properties['comments_allow_user_to_select_name'] == 1) {
                                $name_options = array();

                                foreach (pg_comment_name_choices($user['username'], $contact, $comments_designed) as $value => $choice) {
                                    $label = ($value === 'anonymous') ? lang('Anonymous') : h($choice);
                                    $name_options[$label] = $value;
                                }

                                $output_comment_name_field .= $liveform->output_field(array('type'=>'select', 'name'=>'name_type', 'id'=>'comment_name', 'options'=>$name_options, 'class'=>$cm_select));

                            // Else output the name the comment will be stored under.
                            } else {
                                $output_comment_name_field = '<strong>' . h(pg_comment_member_name($user['username'], $contact, $comments_designed, false)) . '</strong>';
                            }
                        }
                        
                        $output_file_attachment_field = '';
                        
                        // if file attachments are allowed for comments, then output file attachment field
                        if ($comments_file_field_on) {
                            // A review takes a photo only.
                            $file_label = $review_photo_thread ? lang('Add a Photo') : lang('Attach a File');
                            require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_box.php');
                            $file_takes = pg_file_box_for_comment($review_photo_thread);
                            $file_attributes = pg_file_box_attributes($file_takes, 'comment_file');
                            $output_file_attachment_field = $cm_bs
                                ? '<div class="mb-3"><label class="file_upload_label form-label" for="comment_file">' . $file_label . '</label>' . $liveform->output_field(array('type'=>'file', 'name'=>'file', 'id'=>'comment_file', 'class'=>$cm_file) + $file_attributes) . pg_file_box_line_html($file_takes, 'comment_file') . '</div>'
                                : '<div style="margin-bottom: 1em"><label class="file_upload_label" for="comment_file" style="' . $comment_label_style . '">' . $file_label . ': </label>' . $liveform->output_field(array('type'=>'file', 'name'=>'file', 'id'=>'comment_file', 'class'=>'software_input_file') + $file_attributes) . pg_file_box_line_html($file_takes, 'comment_file') . '</div>';
						}
                        
                        $output_publish = '';
                        
                        // If the visitor has edit access to this page or is the form editor,
                        // then allow visitor to select publish option.
                        if ($edit_access || $form_editor) {
                            $publish_options = array();
							$publish_options[lang('Now')] = 'now';
							$publish_options[lang('At a Scheduled Time')] = 'schedule';
							$publish_options[lang('Maybe Later')] = 'manual';
                            // If the add comment form has not been submitted yet,
                            // then set default values for fields.
                            if ($liveform->get_field_value('publish') == '') {
                                // If auto-publish is on then select now option.
                                if ($system_region_properties['comments_automatic_publish'] == '1') {
                                    $liveform->assign_field_value('publish', 'now');

                                // Otherwise auto-publish is disabled, so select manual option.
                                } else {
                                    $liveform->assign_field_value('publish', 'manual');
                                }

                                // If the date format is month and then day, then use that format.
                                if (DATE_FORMAT == 'month_day') {
                                    $month_and_day_format = 'n/j';

                                // Otherwise the date format is day and then month, so use that format.
                                } else {
                                    $month_and_day_format = 'j/n';
                                }

                                $liveform->assign_field_value('publish_date_and_time', date($month_and_day_format . '/Y ' . pg_time_format_code(), time() + 3600));

                                $liveform->assign_field_value('publish_cancel', '1');
                            }
                            $publish_label = '';
							$publish_cancel_label ='';
                            $publish_label = '<label for="publish" style="display: inline; ' . $comment_label_style . '">' . lang('Publish') . ': </label>';
                            $publish_cancel_label = lang(array('string'=>'Cancel if a new {var:1} is added first.','vars'=>$output_comment_label_lowercase));

                            $output_publish =
                                '<div style="margin-bottom: 1em">
                                    ' .$publish_label.
                                    $liveform->output_field(array(
                                        'type' => 'select',
                                        'id' => 'publish',
                                        'name' => 'publish',
                                        'options' => $publish_options,
                                        'class' => $cm_select . ($cm_bs ? ' form-select-sm d-inline-block w-auto' : ''))) . '

                                    <span class="publish_schedule" style="display: none"> ' .
                                        $liveform->output_field(array(
                                            'type' => 'text',
                                            'id' => 'publish_date_and_time',
                                            'name' => 'publish_date_and_time',
                                            'maxlength' => '19',
                                            'size' => '21',
                                            'class' => $cm_text . ($cm_bs ? ' form-control-sm d-inline-block w-auto' : ''),
                                            'data-pg-datetime' => '')) . ' &nbsp; ' .

                                        $liveform->output_field(array(
                                            'type' => 'checkbox',
                                            'name' => 'publish_cancel',
                                            'id' => 'publish_cancel',
                                            'value' => '1',
                                            'class' => 'software_input_checkbox')) .
                                        '<label for="publish_cancel"> '.$publish_cancel_label.'</label>
                                    </span>

                                    <script>software.init_add_comment_publish()</script>
                                </div>';
                        }
                        
                        $output_watcher_check_box = '';
                        
                        // If comment watching is enabled and the visitor is logged in,
                        // and the visitor is not already a watcher,
                        // then determine if we should output the watcher check box in the add comment form.
                        if (
                            ($system_region_properties['comments_watcher_email_page_id'] != 0)
                            && (USER_LOGGED_IN == true)
                            && ($visitor_is_a_watcher == false)
                        ) {                            
                            // Assume that the user is not notified already, until we find out otherwise.
                            // We don't want to show the watcher option when adding a comment if the user is already
                            // notified by a different feature.
                            $user_is_notified_already = FALSE;

                            // If the user is a moderator or form editor,
                            // then the user is notified already, so remember that.
                            if (
                                (mb_strpos(mb_strtolower($system_region_properties['comments_administrator_email_to_email_address']), mb_strtolower(USER_EMAIL_ADDRESS)) !== FALSE)
                                || $form_editor
                            ) {
                                $user_is_notified_already = TRUE;
                            }

                            // If the user is not already notified so far and this is a form item view,
                            // then check other features where a user might be notified.
                            if (
                                ($user_is_notified_already == FALSE)
                                && ($comments_page_type == 'form item view')
                            ) {
                                // If e-mailing conditional administrators is enabled, then check that feature.
                                if ($system_region_properties['comments_administrator_email_conditional_administrators'] == 1) {

                                    // Get the custom form for this form item view (a designed
                                    // page names it in its widget).
                                    $custom_form_page_id = ($comments_record !== null)
                                        ? (int)$comments_record['custom_form_page_id']
                                        : db("
                                        SELECT custom_form_page_id FROM form_item_view_pages
                                        WHERE
                                            (page_id = '" . e($system_region_properties['page_id']) . "')
                                            AND (collection = 'a')");
                                    
                                    // Check if this user's e-mail address matches the conditonal
                                    // administrator for this submitted form.  We support multiple
                                    // conditional admin email addresses, separated by comma,
                                    // (e.g. ^^example1@example.com,example2@example.com^^),
                                    // so that is why we use LIKE instead of a direct comparison.
                                    $query = 
                                        "SELECT COUNT(*)
                                        FROM form_field_options
                                        LEFT JOIN form_data ON form_field_options.form_field_id = form_data.form_field_id
                                        WHERE
                                            (form_field_options.page_id = ?)
                                            AND (form_data.form_id = ?)
                                            AND (form_field_options.email_address LIKE ?)
                                            AND " . pg_cf_option_answer_sql($custom_form_page_id);
                                    $result = db_q($query, array((string) $custom_form_page_id, (string) $item_id, '%' . escape_like(USER_EMAIL_ADDRESS) . '%')) or output_error('Query failed.');
                                    $row = mysqli_fetch_row($result);

                                    // If this user's e-mail address matches the conditional administrator for this submitted form,
                                    // then the user is notified already, so remember that.
                                    if ($row[0] != 0) {
                                        $user_is_notified_already = TRUE;
                                    }
                                }

                                // If the user is not already notified so far and if the custom form submitter
                                // is e-mailed when a comment is published, and this user is the submitter,
                                // then remember that.
                                if (
                                    ($user_is_notified_already == FALSE)
                                    and ($system_region_properties['comments_submitter_email_page_id'] != 0)
                                    and (mb_strtolower(USER_EMAIL_ADDRESS) == mb_strtolower($form_submitter_email_address))
                                ) {
                                    $user_is_notified_already = true;
                                }
                            }
							$output_watcher_check_box ='';
                            // If this user is not notified already, then add watcher check box to add comment form.
                            if ($user_is_notified_already == FALSE) {
                                // If the add comment form has not been submitted yet,
                                // then check watcher check box by default.
                                if (!$liveform->field_in_session('page_id')) {
                                    $liveform->assign_field_value('watcher', '1');
                                }
								$output_watcher_check_box = '<div ' . ($cm_bs ? 'class="form-check mb-3"' : 'style="margin-bottom: 1em"') . '>' . $liveform->output_field(array('type'=>'checkbox', 'name'=>'watcher', 'id'=>'watcher', 'value'=>'1', 'class'=>$cm_check)) . '<label for="watcher"' . ($cm_bs ? ' class="form-check-label"' : '') . '> ' . lang(array('string'=>'Notify me when a {var:1} is added.','vars'=>$output_comment_label_lowercase)) . '</label></div>';
                            }
                        }
                        
                        $output_captcha_fields = '';
                        
                        // if CAPTCHA is enabled then prepare to output CAPTCHA fields
                        if (CAPTCHA == TRUE) {
                            // get captcha fields if there are any
                            $output_captcha_fields = get_captcha_fields($liveform);
                            
                            // if there are captcha fields to be displayed, then output them in a container
                            if ($output_captcha_fields != '') {
                                $output_captcha_fields = '<div ' . ($cm_bs ? 'class="mb-3"' : 'style="margin-bottom: 1em"') . '>' . $output_captcha_fields . '</div>';
                            }
                        }
                        
                        // Who the comment is e-mailed to is read before it is sent.
                        $output_mail_note = $comments_for_search_index ? '' : pg_comment_box_mail_note($system_region_properties, $item_type, $item_id, USER_LOGGED_IN ? (int) USER_ID : 0, USER_LOGGED_IN ? USER_EMAIL_ADDRESS : '');

                        if ($output_mail_note !== '') {
                            $output_mail_note = '<div ' . ($cm_bs ? 'class="small text-body-secondary mb-3"' : 'style="margin-bottom: 1em"') . '>' . h($output_mail_note) . '</div>';
                        }

                        // The page cache may keep the form without its token
                        // and its CAPTCHA question.
                        require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');
                        $output_values_mark = $comments_for_search_index ? '' : pg_form_values_mark('comment:' . (int) $system_region_properties['page_id']);

                        // display the comment form
						$added_form_by_label ='';
						$comment_add_button_value ='';

                        $added_form_by_label =lang('Your Name');
                        $comment_add_button_value = lang(array('string'=>'Add {var:1}','vars'=>$output_comment_label));

                        // The words beside the name field are its label; a name
                        // that is only shown has no field to label.
                        $output_comment_name_label = $added_form_by_label . $output_name_optional_label;
                        if (strpos($output_comment_name_field, '<strong>') !== 0) {
                            $output_comment_name_label = '<label for="comment_name" style="display: inline; ' . $comment_label_style . '">' . $output_comment_name_label . '</label>';
                        }

                        $output_rating_field = '';
                       
                        if($comments_rating != false){
                            // Clipped rather than display:none, which the keyboard skips and
                            // the browser cannot point at when no star is chosen.
                            require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_stars.php');
                            $rating_error = (string) ($liveform->field_error_texts()['rating'] ?? '');
                            $rating_field_attributes = array('class' => 'btn-check', 'required' => 'true', 'feedback_id' => 'comment_rating_note',
                                'style' => 'position:absolute;width:1px;height:1px;margin:0;overflow:hidden;clip:rect(0,0,0,0);pointer-events:none');
                            $output_rating_field = '
                            <style>
                            .rating .btn-check:focus-visible+label{outline: 2px solid currentColor; outline-offset: 2px;}
                            .rating:not(:has(.btn-check:checked)) label,
                            .rating .btn-check:checked+label~label{
                                background-image: url("data:image/svg+xml,<svg xmlns=\'http://www.w3.org/2000/svg\' width=\'16\' height=\'16\' fill=\'currentColor\' class=\'bi bi-star\' viewBox=\'0 0 16 16\'><path d=\'M2.866 14.85c-.078.444.36.791.746.593l4.39-2.256 4.389 2.256c.386.198.824-.149.746-.592l-.83-4.73 3.522-3.356c.33-.314.16-.888-.282-.95l-4.898-.696L8.465.792a.513.513 0 0 0-.927 0L5.354 5.12l-4.898.696c-.441.062-.612.636-.283.95l3.523 3.356-.83 4.73zm4.905-2.767-3.686 1.894.694-3.957a.565.565 0 0 0-.163-.505L1.71 6.745l4.052-.576a.525.525 0 0 0 .393-.288L8 2.223l1.847 3.658a.525.525 0 0 0 .393.288l4.052.575-2.906 2.77a.565.565 0 0 0-.163.506l.694 3.957-3.686-1.894a.503.503 0 0 0-.461 0z\'/></svg>") !important;
                            }
                            </style>
                            <div>' . lang('Rating') . ':</div>
                            <div class="rating btn-group" role="radiogroup" aria-label="' . h(lang('Rating')) . '" aria-required="true"' . (($rating_error !== '') ? ' aria-invalid="true" aria-describedby="comment_rating_note"' : '') . '>
                                ' . $liveform->output_field(array('type'=>'radio', 'name'=>'rating', 'id'=>'comment_rating_1', 'value'=>'1', 'aria-label'=>lang(array('string'=>'{var:1} out of 5', 'vars'=>'1'))) + $rating_field_attributes) . '
                                <label for="comment_rating_1" style="cursor:pointer;min-width: 16px;min-height: 16px;background-image: url(&quot;data: image/svg+xml,<svg xmlns=\'http://www.w3.org/2000/svg\' width=\'16\' height=\'16\' fill=\'currentColor\' class=\'bi bi-star-fill\' viewBox=\'0 0 16 16\'><path d=\'M3.612 15.443c-.386.198-.824-.149-.746-.592l.83-4.73L.173 6.765c-.329-.314-.158-.888.283-.95l4.898-.696L7.538.792c.197-.39.73-.39.927 0l2.184 4.327 4.898.696c.441.062.612.636.282.95l-3.522 3.356.83 4.73c.078.443-.36.79-.746.592L8 13.187l-4.389 2.256z\'/></svg>&quot;);background-repeat: no-repeat;background-position: center;"></label>
                                ' . $liveform->output_field(array('type'=>'radio', 'name'=>'rating', 'id'=>'comment_rating_2', 'value'=>'2', 'aria-label'=>lang(array('string'=>'{var:1} out of 5', 'vars'=>'2'))) + $rating_field_attributes) . '
                                <label for="comment_rating_2" style="cursor:pointer;min-width: 16px;min-height: 16px;background-image: url(&quot;data: image/svg+xml,<svg xmlns=\'http://www.w3.org/2000/svg\' width=\'16\' height=\'16\' fill=\'currentColor\' class=\'bi bi-star-fill\' viewBox=\'0 0 16 16\'><path d=\'M3.612 15.443c-.386.198-.824-.149-.746-.592l.83-4.73L.173 6.765c-.329-.314-.158-.888.283-.95l4.898-.696L7.538.792c.197-.39.73-.39.927 0l2.184 4.327 4.898.696c.441.062.612.636.282.95l-3.522 3.356.83 4.73c.078.443-.36.79-.746.592L8 13.187l-4.389 2.256z\'/></svg>&quot;);background-repeat: no-repeat;background-position: center;"></label>
                                ' . $liveform->output_field(array('type'=>'radio', 'name'=>'rating', 'id'=>'comment_rating_3', 'value'=>'3', 'aria-label'=>lang(array('string'=>'{var:1} out of 5', 'vars'=>'3'))) + $rating_field_attributes) . '
                                <label for="comment_rating_3" style="cursor:pointer;min-width: 16px;min-height: 16px;background-image: url(&quot;data: image/svg+xml,<svg xmlns=\'http://www.w3.org/2000/svg\' width=\'16\' height=\'16\' fill=\'currentColor\' class=\'bi bi-star-fill\' viewBox=\'0 0 16 16\'><path d=\'M3.612 15.443c-.386.198-.824-.149-.746-.592l.83-4.73L.173 6.765c-.329-.314-.158-.888.283-.95l4.898-.696L7.538.792c.197-.39.73-.39.927 0l2.184 4.327 4.898.696c.441.062.612.636.282.95l-3.522 3.356.83 4.73c.078.443-.36.79-.746.592L8 13.187l-4.389 2.256z\'/></svg>&quot;);background-repeat: no-repeat;background-position: center;"></label>
                                ' . $liveform->output_field(array('type'=>'radio', 'name'=>'rating', 'id'=>'comment_rating_4', 'value'=>'4', 'aria-label'=>lang(array('string'=>'{var:1} out of 5', 'vars'=>'4'))) + $rating_field_attributes) . '
                                <label for="comment_rating_4" style="cursor:pointer;min-width: 16px;min-height: 16px;background-image: url(&quot;data: image/svg+xml,<svg xmlns=\'http://www.w3.org/2000/svg\' width=\'16\' height=\'16\' fill=\'currentColor\' class=\'bi bi-star-fill\' viewBox=\'0 0 16 16\'><path d=\'M3.612 15.443c-.386.198-.824-.149-.746-.592l.83-4.73L.173 6.765c-.329-.314-.158-.888.283-.95l4.898-.696L7.538.792c.197-.39.73-.39.927 0l2.184 4.327 4.898.696c.441.062.612.636.282.95l-3.522 3.356.83 4.73c.078.443-.36.79-.746.592L8 13.187l-4.389 2.256z\'/></svg>&quot;);background-repeat: no-repeat;background-position: center;"></label>
                                ' . $liveform->output_field(array('type'=>'radio', 'name'=>'rating', 'id'=>'comment_rating_5', 'value'=>'5', 'aria-label'=>lang(array('string'=>'{var:1} out of 5', 'vars'=>'5'))) + $rating_field_attributes) . '
                                <label for="comment_rating_5" style="cursor:pointer;min-width: 16px;min-height: 16px;background-image: url(&quot;data: image/svg+xml,<svg xmlns=\'http://www.w3.org/2000/svg\' width=\'16\' height=\'16\' fill=\'currentColor\' class=\'bi bi-star-fill\' viewBox=\'0 0 16 16\'><path d=\'M3.612 15.443c-.386.198-.824-.149-.746-.592l.83-4.73L.173 6.765c-.329-.314-.158-.888.283-.95l4.898-.696L7.538.792c.197-.39.73-.39.927 0l2.184 4.327 4.898.696c.441.062.612.636.282.95l-3.522 3.356.83 4.73c.078.443-.36.79-.746.592L8 13.187l-4.389 2.256z\'/></svg>&quot;);background-repeat: no-repeat;background-position: center;"></label>
                            </div>' . pg_comment_stars_note_html('comment_rating_note', $rating_error);
                        }


                        if ($cm_bs) {
                            $output_comment_form .=
                                '<form' . $enctype . ' action="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_comment.php" method="post" class="add_comment_form card card-body mb-4"' . $output_values_mark . '>
                                    ' . get_token_field() . '
                                    ' . $liveform->output_field(array('type'=>'hidden', 'name'=>'send_to', 'value'=>get_request_uri())) . '
                                    ' . $liveform->output_field(array('type'=>'hidden', 'name'=>'page_id', 'value'=>$system_region_properties['page_id'])) . '
                                    ' . $liveform->output_field(array('type'=>'hidden', 'name'=>'item_id', 'value'=>$item_id)) . '
                                    ' . $liveform->output_field(array('type'=>'hidden', 'name'=>'item_type', 'value'=>$item_type)) . '
                                    <div class="mb-3">
                                        <label class="form-label visually-hidden" for="comment_message">' . $add_comment_heading . '</label>
                                        ' . $liveform->output_field(array('type'=>'textarea', 'name'=>'message', 'id'=>'comment_message', 'rows'=>'5', 'class'=>$cm_textarea)) . '
                                    </div>
                                    <div class="mb-3">
                                        ' . ((strpos($output_comment_name_field, '<strong>') === 0) ? '<span class="form-label">' : '<label class="form-label" for="comment_name">') . $added_form_by_label . $output_name_optional_label . ((strpos($output_comment_name_field, '<strong>') === 0) ? '</span>' : '</label>') . '
                                        <div>' . $output_comment_name_field . '</div>
                                    </div>
                                    ' . ($output_rating_field !== '' ? '<div class="mb-3">' . $output_rating_field . '</div>' : '') . '
                                    ' . $output_file_attachment_field . '
                                    ' . str_replace('<div style="margin-bottom: 1em">', '<div class="mb-3 small">', $output_publish) . '
                                    ' . $output_watcher_check_box . '
                                    ' . $output_captcha_fields . '
                                    ' . $output_mail_note . '
                                    <div><input type="submit" id="submit_add_comment" name="submit" value="' . $comment_add_button_value . '" class="software_input_submit_primary add_comment_button btn btn-primary" /></div>
                                </form>
                                <script>software.init_add_comment({comment_label: \'' . escape_javascript($comment_label_lowercase) . '\'})</script>';
                        } else {
                            $output_comment_form .= 
                                '<form' . $enctype . ' action="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_comment.php" method="post" class="add_comment_form"' . $output_values_mark . '>
                                    ' . get_token_field() . '
                                    ' . $liveform->output_field(array('type'=>'hidden', 'name'=>'send_to', 'value'=>get_request_uri())) . '
                                    ' . $liveform->output_field(array('type'=>'hidden', 'name'=>'page_id', 'value'=>$system_region_properties['page_id'])) . '
                                    ' . $liveform->output_field(array('type'=>'hidden', 'name'=>'item_id', 'value'=>$item_id)) . '
                                    ' . $liveform->output_field(array('type'=>'hidden', 'name'=>'item_type', 'value'=>$item_type)) . '

                                    
                                    <div style="margin-bottom: 1em"><label for="comment_message" style="position: absolute; width: 1px; height: 1px; margin: -1px; padding: 0; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap">' . $add_comment_heading . '</label>' . $liveform->output_field(array('type'=>'textarea', 'name'=>'message', 'id'=>'comment_message', 'cols'=>'46', 'rows'=>'8', 'class'=>'software_textarea')) . '</div>
                                    <div style="margin-bottom: 1em">' . $output_comment_name_label . ': ' . $output_comment_name_field . '</div>
                                    ' . $output_rating_field . '

                                    ' . $output_file_attachment_field . '
                                    ' . $output_publish . '
                                    ' . $output_watcher_check_box . '
                                    ' . $output_captcha_fields . '
                                    ' . $output_mail_note . '
                                    <input type="submit" id="submit_add_comment" name="submit" value="'.$comment_add_button_value.'" class="software_input_submit_primary add_comment_button" />
                                </form>
                                <script>software.init_add_comment({comment_label: \'' . escape_javascript($comment_label_lowercase) . '\'})</script>';
                        }
                    }
                    
                // else new comments are not allowed, so if there is a disallow new comment message, then output it
                // (under a product that is not on sale the page has said why already)
                } else if (($comments_item_state === '') && ($system_region_properties['comments_disallow_new_comment_message'] != '')) {
                    $output_disallow_new_comment_message = '<div' . ($cm_bs ? ' class="alert alert-secondary"' : '') . '>' . h($system_region_properties['comments_disallow_new_comment_message']) . '</div>';
                }

                $output_watcher_container = '';
                
                // if comment watching is enabled, then prepare to output area
                if (($system_region_properties['comments_watcher_email_page_id'] != 0) && ($comments_item_state === '')) {
                    $liveform_add_or_remove_watcher = new liveform('add_or_remove_watcher', $system_region_properties['page_id']);
                    
                    // get the number of watchers
                    $query = 
                        "SELECT COUNT(id) as number_of_watchers
                        FROM watchers
                        WHERE page_id = '" . escape($system_region_properties['page_id']) . "'$sql_where_watchers";
                    if ($comments_record !== null) {
                        require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_record_threads.php');
                        $number_of_watchers = pg_comment_record_watcher_count($system_region_properties['page_id'], $comments_record['form'], pg_comment_own_session());
                    } else {
                        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
                        $row = mysqli_fetch_assoc($result);
                        $number_of_watchers = $row['number_of_watchers'];
                    }

                    // If this page is a form item view and there is a form editor,
                    // then check if visitor has access to view form editor in watcher list
                    // in order to know if we should increase watcher count here and
                    // later include form editor in watcher list.
                    if (
                        ($comments_page_type == 'form item view')
                        && ($form_editor_username != '')
                    ) {
                        // Assume that user does not have access to view form editor in watcher list
                        // until we find out otherwise.
                        $form_editor_view_access = false;

                        // If this visitor is logged in and either has edit access to this page
                        // or is the form editor, then increment watcher count and remember
                        // that this visitor has access to view form editor for use later.
                        if (
                            (USER_LOGGED_IN == true)
                            &&
                            (
                                ($edit_access == true)
                                || (USER_ID == $form_editor_user_id)
                            )
                        ) {
                            $number_of_watchers++;
                            $form_editor_view_access = true;
                        }
                    }

                    // If this page is a form item view and it is set to notify the form submitter,
                    // and there is a form submitter, then increase the number of watchers by 1.
                    if (
                        ($comments_page_type == 'form item view')
                        and $system_region_properties['comments_submitter_email_page_id']
                        and $form_submitter_email_address
                    ) {
                        $number_of_watchers++;
                    }
                    
                    $output_watcher_count = '';
                    
                    // One watcher who is not the visitor, or more than one, is told in a sentence.
                    $watcher_count_text = pg_comments_watcher_count_text($number_of_watchers, $visitor_is_a_watcher, $output_comment_label_lowercase);

                    if ($watcher_count_text !== '') {
                        $output_watcher_count = '<div class="watcher_count">' . $watcher_count_text . '</div>';
                    }

                    // Assume that the visitor does not have access to manage watchers, until we find out otherwise.
                    $watcher_management_access = FALSE;

                    // If the visitor is logged in, then continue to check if user has access to manage watchers.
                    if (USER_LOGGED_IN == TRUE) {
                        // If the user has edit access to this page then user has access to manage watchers.
                        if ($edit_access == TRUE) {
                            $watcher_management_access = TRUE;

                        // Otherwise, if this page is a form item view, then check if user has access in a different way
                        } else if ($comments_page_type == 'form item view') {
                            // If this user is the form editor for this submitted form,
                            // then the user has access to manage watchers.
                            if (USER_ID == $form_editor_user_id) {
                                $watcher_management_access = TRUE;

                            // Otherwise this user is not the form editor, so if the submitter is allowed to manage watchers,
                            // then check if this user is the submitter.
                            } else if ($system_region_properties['comments_watchers_managed_by_submitter'] == 1) {
                                // If this user has the same user id as the user that submitted the form,
                                // or if this user's proven email address matches the form submitter email address,
                                // then this user is allowed to manage watchers.
                                if (
                                    (USER_ID == $form_submitter_user_id)
                                    or pg_email_address_matches(pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS), $form_submitter_email_address)
                                ) {
                                    $watcher_management_access = true;
                                }
                            }
                        }
                    }

                    // If the user has access to manage watchers, then output watcher management area.
                    if ($watcher_management_access == TRUE) {
                        $output_watchers = '';

                        // If this is a form item view and there is a form editor for this form
                        // and this visitor has access to view the form editor, then add
                        // form editor to list of watchers.  It will not be removeable.
                        if (
                            ($comments_page_type == 'form item view')
                            && ($form_editor_username != '')
                            && ($form_editor_view_access == true)
                        ) {
                            $output_form_editor_name = h($form_editor_username);

                            // If the e-mail address for the form editor is not the same as the username,
                            // then also output the e-mail address in parenthesis.
                            if (mb_strtolower($form_editor_email_address) != mb_strtolower($form_editor_username)) {
                                $output_form_editor_name .= ' (' . h($form_editor_email_address) . ')';
                            }

                            $output_watchers .= '<div class="form_editor" style="font-style: italic; margin-bottom: .5em; margin-left: 1em">' . $output_form_editor_name . '</div>';
                        }

                        // If a form submitter was found up above,
                        // then we want to add the form submitter to the list of watchers.
                        // It will not be removable.
                        if ($form_submitter_email_address != '') {
                            $output_watchers .= '<div style="margin-bottom: .5em; margin-left: 1em">' . h($form_submitter_email_address) . '</div>';
                        }

                        // Get watchers so we can output a list of them.
                        $query = 
                            "SELECT
                                watchers.id,
                                watchers.email_address,
                                user.user_username AS username,
                                user.user_email AS user_email_address
                            FROM watchers
                            LEFT JOIN user ON watchers.user_id = user.user_id
                            WHERE
                                (watchers.page_id = ?)
                                AND (watchers.item_id = ?)
                                AND (watchers.item_type = ?)
                            ORDER BY watchers.id ASC";
                        if ($comments_record !== null) {
                            $watchers = pg_comment_record_watchers_listed($system_region_properties['page_id'], $comments_record['form']);
                        } else {
                            $result = db_q($query, array((string) $system_region_properties['page_id'], (string) $item_id, (string) $item_type)) or output_error('Query failed.');
                            $watchers = mysqli_fetch_items($result);
                        }

                        // Loop through the watchers in order to output a list of them.
                        foreach ($watchers as $watcher) {
                            // If a user was found for the watcher, then output username and possibly e-mail address for user.
                            if ($watcher['username'] != '') {
                                $output_watcher_name = h($watcher['username']);

                                // If this user is a manager or above and the e-mail address for the watcher is not the same as the username,
                                // then also output the e-mail address for the watcher in parenthesis.
                                // We only want to show the e-mail address for manager and above, because otherwise
                                // a basic user like a form submitter could enter any username and see the user's e-mail address.
                                if (
                                    (USER_ROLE < 3)
                                    && (mb_strtolower($watcher['user_email_address']) != mb_strtolower($watcher['username']))
                                ) {
                                    $output_watcher_name .= ' (' . h($watcher['user_email_address']) . ')';
                                }

                            // Otherwise a user was not found for this watcher, so just output e-mail address.
                            } else {
                                $output_watcher_name = h($watcher['email_address']);
                            }

                            $output_watchers .=
                                '<div style="margin-bottom: .5em; margin-left: 1em">
                                    ' . $output_watcher_name . '
                                    <form action="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_or_remove_watcher.php" method="post" style="display: inline">
                                        ' . get_token_field() . '
                                        ' . $liveform_add_or_remove_watcher->output_field(array('type'=>'hidden', 'name'=>'management', 'value'=>'true')) . '
                                        ' . $liveform_add_or_remove_watcher->output_field(array('type'=>'hidden', 'name'=>'id', 'value'=>$watcher['id'])) . '
                                        ' . $liveform_add_or_remove_watcher->output_field(array('type'=>'hidden', 'name'=>'send_to', 'value'=>get_request_uri())) . '
                                        ' . $liveform_add_or_remove_watcher->output_field(array('type'=>'hidden', 'name'=>'page_id', 'value'=>$system_region_properties['page_id'])) . '
                                        ' . $liveform_add_or_remove_watcher->output_field(array('type'=>'hidden', 'name'=>'item_id', 'value'=>$item_id)) . '
                                        ' . $liveform_add_or_remove_watcher->output_field(array('type'=>'hidden', 'name'=>'item_type', 'value'=>$item_type)) . '
                                        ' . $liveform_add_or_remove_watcher->output_field(array('type'=>'hidden', 'name'=>'action', 'value'=>'remove')) . '
                                        <input type="submit" name="submit" value="x" class="software_input_submit_tiny_secondary' . ($cm_bs ? ' btn btn-sm btn-link text-danger p-0 ms-1' : '') . '" />
                                    </form>
                                </div>';
                        }
						$output_watcher_input = $liveform_add_or_remove_watcher->output_field(array('type'=>'text', 'name'=>'username_or_email_address', 'maxlength'=>'100', 'size'=>'30', 'class'=>'software_input_text mobile_text_width' . ($cm_bs ? ' form-control form-control-sm d-inline-block w-auto me-2' : ''), 'onblur'=> 'if ( this.value == \'\' ) { this.value = \'' . lang('username or email address') . '\'; }', 'onfocus'=> 'if ( this.value == \'' . lang('username or email address') . '\' ) { this.value = \'\'; }', 'value'=>lang('username or email address') ));
						$output_watcher_input_button ='<input type="submit" name="submit" value="' . lang('Add Watcher') . '" class="software_input_submit_small_secondary' . $cm_btn_secondary . '" />';
                        $output_watcher_container =
                            '<div class="watcher_container' . ($cm_bs ? ' small border-top pt-3 mt-4' : '') . '">
                                <a id="software_watcher"></a>
                                ' . $liveform_add_or_remove_watcher->output_errors() . '
                                ' . $liveform_add_or_remove_watcher->output_notices() . '
                                ' . $output_watcher_count . '
                                ' . $output_watchers . '
                                <form action="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_or_remove_watcher.php" method="post">
                                    ' . get_token_field() . '
                                    ' . $liveform_add_or_remove_watcher->output_field(array('type'=>'hidden', 'name'=>'management', 'value'=>'true')) . '
                                    ' . $liveform_add_or_remove_watcher->output_field(array('type'=>'hidden', 'name'=>'send_to', 'value'=>get_request_uri())) . '
                                    ' . $liveform_add_or_remove_watcher->output_field(array('type'=>'hidden', 'name'=>'page_id', 'value'=>$system_region_properties['page_id'])) . '
                                    ' . $liveform_add_or_remove_watcher->output_field(array('type'=>'hidden', 'name'=>'item_id', 'value'=>$item_id)) . '
                                    ' . $liveform_add_or_remove_watcher->output_field(array('type'=>'hidden', 'name'=>'item_type', 'value'=>$item_type)) . '
                                    ' . $liveform_add_or_remove_watcher->output_field(array('type'=>'hidden', 'name'=>'action', 'value'=>'add')) . 
									$output_watcher_input . 
									$output_watcher_input_button . '
                                </form>
                            </div>';

                    // Otherwise the user does not have access to manage watchers, so output standard watcher area.
                    } else {
                        $output_watcher_question = '';
                        $output_watcher_action = '';

                        // If this visitor is not logged in or if this user is not the form submitter that is already going to be notified,
                        // then show form to allow the visitor to add/remove him/herself as a watcher.
                        // We don't want to allow the form submitter that is already going to be e-mailed to add/remove him/herself
                        // from being a watcher, because it might confuse the user.
                        if (
                            (USER_LOGGED_IN == FALSE)
                            || 
                            (
                                !$system_region_properties['comments_submitter_email_page_id']
                                or (mb_strtolower(USER_EMAIL_ADDRESS) != mb_strtolower($form_submitter_email_address))
                            )
                        ) {
                            // If the visitor is logged in and he/she is not a watcher,
                            // or the visitor is not logged in and the login message
                            // was not already shown up above for the add comment area,
                            // then prepare to output question in a certain way
							$output_watcher_question ='';
                            if (
                                (
                                    (isset($_SESSION['sessionusername']) == TRUE)
                                    && ($visitor_is_a_watcher == FALSE)
                                )
                                ||
                                (
                                    (isset($_SESSION['sessionusername']) == FALSE)
                                    && (!$add_comment_login_message_shown)
                                )
                            ) {
								$output_watcher_question = '<div class="watcher_question">' . lang(array('string'=>'Would you like to be notified when a {var:1} is added?','vars'=>$output_comment_label_lowercase)) . '</div>';
                            // else if the visitor is logged in and he/she is a watcher, then prepare to output question in a different way
                            } else if ((isset($_SESSION['sessionusername']) == TRUE) && ($visitor_is_a_watcher == TRUE)) {
								$output_watcher_question = '<div class="watcher_question">' . lang(array('string'=>'Do you no longer want to be notified when a {var:1} is added?','vars'=>$output_comment_label_lowercase)) . '</div>';
                            }
                            
                            // if the visitor is logged in, then prepare to output form that will allow the user to add or remove him/herself from the watch list
                            if (isset($_SESSION['sessionusername']) == TRUE) {
                                // if the visitor is already a watcher, then prepare action and prepare to output remove button
                                if ($visitor_is_a_watcher == TRUE) {
                                    $action = 'remove';
                                    $output_add_or_remove_button_label = lang('Remove Me');
                                    
                                // else the user is not a watcher, so prepare action and prepare to output add button
                                } else {
                                    $action = 'add';
                                    $output_add_or_remove_button_label = lang('Add Me');

                                }
                                
                                $output_watcher_action =
                                    '<div class="watcher_action">
                                        <form action="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_or_remove_watcher.php" method="post">
                                            ' . get_token_field() . '
                                            ' . $liveform_add_or_remove_watcher->output_field(array('type'=>'hidden', 'name'=>'send_to', 'value'=>get_request_uri())) . '
                                            ' . $liveform_add_or_remove_watcher->output_field(array('type'=>'hidden', 'name'=>'page_id', 'value'=>$system_region_properties['page_id'])) . '
                                            ' . $liveform_add_or_remove_watcher->output_field(array('type'=>'hidden', 'name'=>'item_id', 'value'=>$item_id)) . '
                                            ' . $liveform_add_or_remove_watcher->output_field(array('type'=>'hidden', 'name'=>'item_type', 'value'=>$item_type)) . '
                                            ' . $liveform_add_or_remove_watcher->output_field(array('type'=>'hidden', 'name'=>'action', 'value'=>$action)) . '
                                            <input type="submit" name="submit" value="' . $output_add_or_remove_button_label . '" class="software_input_submit_secondary watcher_button' . $cm_btn_secondary . '" /> <span' . ($cm_bs ? ' class="text-body-secondary"' : '') . '>(' . h(USER_EMAIL_ADDRESS) . ')</span>
                                        </form>
                                    </div>';
                                
                            // Otherwise the visitor is not logged in, so if a login message has not already
                            // been shown to the visitor up above in the add comment area, then output login message.
                            } else if (!$add_comment_login_message_shown) {
                                // Same trap as the add-comment link above: the
                                // current page travels in send_to, so this is a
                                // distinct URL on every article.
                                $output_watcher_action = '<div class="watcher_action">' . lang(array('string'=>'Please {var:1} first.','vars'=>array('<a rel="nofollow" href="' . h(pg_comments_widget_login_url($system_region_properties['page_id'], pg_visitor_return_url('#software_watcher'))) . '">' . lang('login or register') . '</a>') )) . '</div>';
							}
                        }
                        
                        $output_watcher_container =
                            '<div class="watcher_container' . ($cm_bs ? ' small border-top pt-3 mt-4 d-flex flex-column gap-2' : '') . '">
                                <a id="software_watcher"></a>
                                ' . $liveform_add_or_remove_watcher->output_notices() . '
                                ' . $output_watcher_count . '
                                ' . $output_watcher_question . '
                                ' . $output_watcher_action . '
                            </div>';
                    }
                    
                    $liveform_add_or_remove_watcher->remove_form();
                }
                
                // A designed product page with no review to show says so
                // before the form or the reason no form is offered.
                if ($comments_product_view && $cm_bs && (count($comments) === 0)) {
                    $output_comments = '<p class="no_comments text-body-secondary">' . lang('No reviews yet.') . '</p>';
                }

                // output comments
                // If a comments_block placeholder exists in the style, redirect comments
                // HTML there so it renders at the designer-chosen position rather than
                // being appended to the system region output.
                $_comments_html = '
                    <div class="software_comments' . ($cm_bs ? ' pg-comments' : '') . '">
                        ' . $output_comments . '
                        <script>software.init_share_comment({comment_label: \'' . escape_javascript($comment_label) . '\'' . ($comments_in_parts ? ', in_parts: true' : '') . '})</script>
                        ' . $output_allow_new_comments_form . '
                        ' . $output_disallow_new_comment_message . '
                        ' . $output_comment_form . '
                        ' . $output_watcher_container . '
                    </div>';
                // A form drawn before this one (a questions widget, another
                // region) has these ids already.
                $_comments_html = pg_comments_page_own_ids($_comments_html, $pg_cw_pages);

                // No product and no product group at the address: no thread.
                if ($comments_item_state === 'missing') {
                    $_comments_html = '';
                }

                if ($has_comments_block && $primary_system_region) {
                    $comments_block_html .= $_comments_html;
                } else {
                    $system_output .= $_comments_html;
                }

                $liveform->remove_form();
            }
            
            // if there is any extra system content (a comment e-mail's fixed comment markup), then output it now,
            // unless a comments widget on this e-mail page drew that comment in its own layout in this pass
            // (widgets_comments.php)
            if ($extra_system_content != '') {
                pg_widget_load('comments');
            }

            if (($extra_system_content != '') && ($primary_system_region == TRUE) && pg_comments_email_keeps_fixed_markup($email, $page_id, $pg_cw_pages)) {
                $system_output .= $extra_system_content;
            }

            // The page type's markup with its Bootstrap 3 names printed as
            // their 5.3.8 names on a Bootstrap 5.3.8 design. A secondary
            // region's header and footer are the page's own content, edited
            // in place in edit mode, and stay as written like every other
            // region; a pass that cannot finish leaves the markup as it came.
            if ($pg_lbs_layout_map) {
                $system_output = pg_lbs_layout_region($system_output, $pg_lbs_from);
            }

            // if this system region is a secondary system region then add system region footer
            if ($primary_system_region == FALSE) {
                $output_system_region_footer = $system_region_properties['system_region_footer'];

                // If the mode is edit and the user has edit access to this system region's page,
                // then add edit button for images and edit button for system region footer.
                if (($mode == 'edit') && ($edit_access == true)) {
                    $inline_editing_region_count++;

                    // If content is empty, then add some default content so inline editor is not collapsed.
                    if ($output_system_region_footer == '') {
                        $output_system_region_footer = '<p>&nbsp;</p>';
                    }

                    $output_system_region_footer =
                        '<div class="edit_mode" style="position: relative; outline: 1px dashed black;">
                            <div id="software_inline_editing_region_' . $inline_editing_region_count . '" class="software_system_region_footer" title="' . lang('System Region Footer') . ': ' . h($system_region_properties['page_name']) . '">
                                ' . $output_system_region_footer . '
                            </div>
                            <script>software.inline_editing.init_region({container_id: "software_inline_editing_region_' . $inline_editing_region_count . '", type: "system_region_footer", id: ' . $system_region_properties['page_id'] . ', count: ' . $inline_editing_region_count . '})</script>
                        </div>';

                // Otherwise the mode is not edit, so just wrap footer with a container.
                } else {
                    $output_system_region_footer = '<div class="software_system_region_footer">' . $output_system_region_footer . '</div>';
                }

                $system_output .= $output_system_region_footer;
            }
            
            // If mode is edit, and user has access to edit this system region's page,
            // then add container around system content with edit button and dashed lines.
            if (($mode == 'edit') && ($edit_access == true)) {
                // Route to the visual editor for system-style pages, otherwise to edit_page.php
                if (!empty($system_region_properties['layout_type']) && $system_region_properties['layout_type'] === 'system' && !empty($system_region_properties['page_style'])) {
                    $_sr_edit_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_system_style.php?id=' . urlencode($system_region_properties['page_style']) . '&amp;send_to=' . h(urlencode(get_request_uri()));
                } else {
                    $_sr_edit_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_page.php?id=' . $system_region_properties['page_id'] . '&amp;send_to=' . h(urlencode(get_request_uri())) . '#interactive_page_feature';
                }
                $system_output =
                    '<div class="edit_mode" style="border: 1px dashed #000; margin: .25em -1px; position: relative">
                        <a href="' . $_sr_edit_url . '" class="software_pinegrap_inline_edit_button system" title="' . lang('System Region') . ': ' . h($system_region_properties['page_name']) . '">' . $edit_label . '</a>
                        <div style="padding: 2em 0 0 0">' . $system_output . '</div>
                    </div>';
            }
        }
        
        // This render fills its own tag: a widget placed twice is rendered
        // once for each place, with its own inline editing ids.
        $content = pg_system_region_fill($content, $system_page_name, $system_output);
    }

    if ($cart_region_placeholder !== '') {
        $content = str_replace($cart_region_placeholder, pg_cart_region_html(), $content);
    }

    // If a comments_block placeholder was used, replace it with the collected comments HTML.
    // Re-detect AFTER system regions have expanded — system widgets (via
    // _render_system_widget_*) can emit comments_block markers from their own
    // tree (e.g. a catalog_item_view's "Reviews" tab). Those markers don't
    // exist in $content at the initial detection point above (line ~1790)
    // because the <system>...</system> placeholders haven't been replaced
    // yet. Without this re-check, comments inside system widgets render empty.
    if (!$has_comments_block && strpos($content, '<!--pg-comments-block-->') !== false) {
        $has_comments_block = true;
    }
    if ($has_comments_block) {
        $content = str_replace('<!--pg-comments-block-->', $comments_block_html, $content);
    }

    // If we injected a synthetic system region above (because the style had
    // a Comments Block but no real <system> tag), strip the synth wrapper
    // and everything the system pipeline emitted into it. The expanded
    // system output sits BETWEEN our marker comments — including a system
    // header, page title elements, edit buttons etc. — none of which the
    // designer asked for. The Comments Block content was already redirected
    // into $comments_block_html and replaced above, so removing the synth
    // wrapper leaves only the comments at the designer-chosen position.
    if ($injected_synth_system) {
        $content = preg_replace(
            '/<!--pg-synth-system-start-->[\s\S]*?<!--pg-synth-system-end-->/',
            '',
            $content
        );
    }

    // replace code with common regions
    preg_match_all('/<cregion>.*?<\/cregion>/i', $content, $regions);

    // Names the designer region pass read are not read again; only a tag that
    // appeared since (PHP, dynamic and system regions) costs a query, and all
    // such tags share one.
    $cregion_rows = pg_common_regions(array_map('strip_tags', $regions[0]));

    // The common regions a user below Manager may edit, read once on the
    // first common region of an edit-mode view.
    $common_regions_user_can_edit = null;

    // A common region made a shared component is drawn by that component
    // (pg_common_region_component()): its row's content is no longer read
    // and it has no inline editor, content people edit it in the designer.
    $common_region_ids = array();
    foreach ($cregion_rows as $row) {
        if (($row !== null) && ($row['cregion_designer_type'] == 'no')) {
            $common_region_ids[] = (int) $row['cregion_id'];
        }
    }
    $common_region_components = $common_region_ids ? pg_common_region_components($common_region_ids) : array();

    // Whether a component was drawn here, after the block scripts' passes:
    // they run again once the page is complete ($pg_block_scripts).
    $pg_block_scripts_again = false;

    foreach ($regions[0] as $region) {
        $row = $cregion_rows[strip_tags($region)];

        // No region by that name: the tag stays as it is.
        if ($row === null) {
            continue;
        }

        $cregion_id = $row['cregion_id'];
        $cregion_content = $row['cregion_content'];
        $cregion_designer_type = $row['cregion_designer_type'];
        $cregion_name = $row['cregion_name'];

        // If this is a common region (not a designer region), then continue to replace it.
        if ($cregion_designer_type == 'no') {
            if (!empty($common_region_components[(int) $cregion_id])) {
                $component_id = $common_region_components[(int) $cregion_id];
                $component_html = pg_common_region_component_html($component_id, $mode, $email);
                $pg_block_scripts_again = true;

                // In edit mode the people who may edit the component get a
                // link that opens it on its own in the designer.
                if ($mode == 'edit') {
                    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
                }

                if (($mode == 'edit') && pg_designer_component_editable($user, $component_id)) {
                    $component_html =
                        '<div class="edit_mode" style="position: relative; outline: 1px dashed #c2185b;">
                            <a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_system_style.php?component=' . (int) $component_id . '&send_to=' . h(urlencode(get_request_uri())) . '" class="software_pinegrap_inline_edit_button design" title="' . lang('Common Region') . ': ' . h($cregion_name) . '">' . $edit_label . '</a>
                            ' . $component_html . '
                        </div>';
                }

                $content = str_replace($region, $component_html, $content);
                continue;
            }

            if (($mode == 'edit') && ($user['role'] >= 3) && ($common_regions_user_can_edit === null)) {
                $common_regions_user_can_edit = get_items_user_can_edit('common_regions', $user['id']);
            }

            // If mode is edit and user has edit access to common region, then add edit container.
            if (
                ($mode == 'edit')
                &&
                (
                    ($user['role'] < 3)
                    || (in_array($cregion_id, $common_regions_user_can_edit) == true)
                )
            ) {
                $inline_editing_region_count++;

                // If content is empty, then add some default content so inline editor is not collapsed.
                if ($cregion_content == '') {
                    $cregion_content = '<p>&nbsp;</p>';
                }

                $cregion_content =
                    '<div class="edit_mode" style="position: relative; outline: 1px dashed #c2185b;">
                        <div id="software_inline_editing_region_' . $inline_editing_region_count . '" title="' . lang('Common Region') . ': ' . h($cregion_name) . '">
                            '. $cregion_content . '
                        </div>
                        <script>software.inline_editing.init_region({container_id: "software_inline_editing_region_' . $inline_editing_region_count . '", type: "common", id: ' . $cregion_id . ', count: ' . $inline_editing_region_count . '})</script>
                    </div>';
            }

            $content = str_replace($region, $cregion_content, $content);
        }
    }
    
    // Insert content for page regions.

    preg_match_all('/<pregion><\/pregion>/i', $content, $regions);
    $number_of_regions = count($regions[0]);

    // If there is at least one page region, then insert content for page regions.
    if ($number_of_regions > 0) {
        // Get page regions for this page.
        $page_regions = db_items(
            "SELECT
                pregion_id AS id,
                pregion_content AS content
            FROM pregion
            WHERE
                (pregion_page = '" . escape($page_id) . "')
                AND (collection = '$collection')
            ORDER BY pregion_order ASC
            LIMIT $number_of_regions");

        // Loop through all of the regions in the content,
        // in order to replace them with the page region content.
        for ($i = 1; $i <= $number_of_regions; $i++) {
            // The query can return fewer regions than the page declares.
            $pregion_id = isset($page_regions[$i - 1]['id']) ? $page_regions[$i - 1]['id'] : '';
            $pregion_content = isset($page_regions[$i - 1]['content']) ? $page_regions[$i - 1]['content'] : '';
            
            // if mode is edit, and the user is able to edit the page then add edit button for images and edit button for region
            if ($mode == 'edit') {
                $inline_editing_region_count++;

                if ($pregion_id == '') {
                    $output_region_id = '0';
                } else {
                    $output_region_id = $pregion_id;
                }

                // If content is empty, then add some default content so inline editor is not collapsed.
                if ($pregion_content == '') {
                    $pregion_content = '<p>&nbsp;</p>';
                }

                $pregion_content =
                    '<div class="edit_mode" id="pregion_' . $pregion_id . '" style="position: relative; outline: 1px dashed #4780C5;">
                        <div id="software_inline_editing_region_' . $inline_editing_region_count . '" title="' . lang('Page Region') . ': #'. $i .'">
                            '. $pregion_content . '
                        </div>
                        <script>software.inline_editing.init_region({container_id: "software_inline_editing_region_' . $inline_editing_region_count . '", type: "page", id: ' . $output_region_id . ', order: ' . $i . ', collection: "' . $collection . '", count: ' . $inline_editing_region_count . '})</script>
                    </div>';
            }
            
            $content = preg_replace('/<pregion><\/pregion>/i', pg_regex_replacement($pregion_content), $content, 1);
        }
    }

    // ── Date and time fields ────────────────────────────────────────────────────
    // A field with a date hook (data-pg-date, data-pg-datetime, data-pg-time,
    // data-pg-date-selects), a bind marker or a native date input carries no
    // script; the page brings the calendar, its stylesheet and the field
    // hooks (pg_site_datetime_inject()). Checked here, once the system
    // regions, common regions and page regions of a classic layout are drawn
    // in: a classic custom form, form view or checkout screen arrives with
    // its <system> region, after the designer content and the widgets above.
    // Before the software's own scripts, which are added below. Not in an
    // e-mail.
    if (!$email && function_exists('pg_site_datetime_inject')) {
        $content = pg_site_datetime_inject($content);
    }

    // The check of a chosen file at a file box, for a page that draws one.
    if (!$email && (strpos($content, ' data-pg-file-box="') !== false)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_box.php');
        $content = pg_file_box_inject($content);
    }

    $item = array();
    $current_product_group_id = '';
    
    // if page is a catalog or a catalog detail page, and if meta data for item exists, then set item meta data for page
    // (while the shop is switched off the page draws no item, so it keeps its own title and description,
    // as it does for an item that is not there or not on sale)
    if ((($page_type == 'catalog') || ($page_type == 'catalog detail')) && !pg_shop_off_page_feed($page_type) && !$pg_item_gone) {
        // if there is a forward slash in the page name then get the items information
        if (isset($_GET['page']) && (mb_strpos($_GET['page'], '/') !== FALSE)) {
            $item = get_catalog_item_from_url();
        }

        // No region drew the catalog: the page's own settings name its group.
        if (empty($item['id']) && ($page_type == 'catalog') && ($catalog_product_group_id === null)) {
            $catalog_product_group_id = (int) db_value("SELECT product_group_id FROM catalog_pages WHERE page_id = '" . e($page_id) . "'");
        }
        
        // if there is an item and if the item type is product, then prepare sql to get meta data for product
        if ((isset($item['id'])) && ($item['id'] != '') && (isset($item['type'])) && ($item['type'] == 'product')) {
            $sql_table = 'products';
        
        // else if there is an item and if the item type is a product group, then use that product group
        } elseif ((isset($item['id'])) && ($item['id'] != '') && (isset($item['type'])) && ($item['type'] == 'product group')) {
            $current_product_group_id = $item['id'];
            
        // else if there is a default product group set, then use that product group
        } elseif ($catalog_product_group_id != 0) {
            $current_product_group_id = $catalog_product_group_id;
            
        // else no product or product group can be found, so get top-level product group
        } else {
            $query = "SELECT id FROM product_groups WHERE parent_id = '0'";
            $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);
            $current_product_group_id = $row['id'];
        }
        
        // if there is a product group id set, then prepare sql to get meta data for product group
        if ($current_product_group_id != '') {
            $item['id'] = $current_product_group_id;
            $sql_table = 'product_groups';
        }
        
        // if there is an item id, then get meta data for item and output it
        if ($item['id'] != '') {
            // get meta data for item
            $query =
                "SELECT
                    title,
                    meta_description,
                    meta_keywords,
                    image_name,
                    enabled
                FROM $sql_table
                WHERE id = ?";
            $result = db_q($query, array((string) $item['id'])) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);
            
            // The head names an item only while it is switched on; else the
            // page keeps its own title, description and picture.
            if ($row && $row['enabled']) {
                // if title was found then override pages title
                if ($row['title'] != '') {
                    $page_title = $row['title'];
                }
            
                // if meta description was found then override pages meta description
                if ($row['meta_description'] != '') {
                    $page_meta_description = $row['meta_description'];
                }
            
                // store image name for open graph code later, none whose file was deleted
                $image_name = pg_shop_picture_given($row['image_name'], ($sql_table == 'products') ? $item['id'] : 0);
            }
        }
    }

    // The product or product group a visual-editor page shows names the
    // page, as the item of a catalog page does above; the share picture of a
    // product page is the product's. A record is named by its fields below.
    if (is_array($pg_sw_item) && ($pg_sw_item['type'] !== 'record')) {
        $pg_sw_item_title = $pg_sw_item['title'];
        $pg_sw_item_description = $pg_sw_item['description'];

        if (defined('FRONTEND_LANGUAGE')) {
            $pg_sw_item_title = pg_tr_text($pg_sw_item_title, 'text', 'seo');
            $pg_sw_item_description = pg_tr_text($pg_sw_item_description, 'text', 'seo');
        }

        // What the shop typed for the title and the meta description stays;
        // what is made from the item's texts leaves the addresses out.
        if (empty($pg_sw_item['title_typed'])) {
            $pg_sw_item_title = pg_head_text_without_email($pg_sw_item_title, $pg_hide_email);
        }

        if (empty($pg_sw_item['description_typed'])) {
            $pg_sw_item_description = pg_head_text_without_email($pg_sw_item_description, $pg_hide_email);
        }

        if ($pg_sw_item_title != '') {
            $page_title = $pg_sw_item_title;
        }

        if ($pg_sw_item_description != '') {
            $page_meta_description = $pg_sw_item_description;
        }

        if (($pg_sw_item['type'] == 'product') && empty($pg_og_sw_product_image_name) && ($pg_sw_item['image_name'] != '')) {
            $pg_og_sw_product_id = (int) ($pg_sw_item['id'] ?? 0);
            $pg_og_sw_product_image_name = pg_shop_picture_given($pg_sw_item['image_name'], $pg_sw_item['id'] ?? 0);
        }

        if ($pg_sw_item['type'] == 'product') {
            $pg_og_sw_product = true;
        }
    }

    // A page built in the visual editor shows a record through its
    // form_item_view widget rather than a page type. The record is the one
    // the widget resolves (?r=, or the form id passed in), and only when the
    // widget's access setting lets this visitor see it.
    $pg_sw_form_item = null;
    $pg_sw_form_item_staff = false;
    if (($page_type == 'standard') && function_exists('pg_sw_record_comment_context')) {
        $pg_sw_form_item_record_id = !empty($dynamic_properties['form_id']) ? (int) $dynamic_properties['form_id'] : 0;
        // The record view's filters are lifted only for an e-mail drawn for
        // the record the server named, never for ?email=true on an address.
        $pg_sw_form_item_context = pg_sw_record_comment_context($page_id, $pg_sw_form_item_record_id, (bool) $email && ($pg_sw_form_item_record_id > 0));
        if (is_array($pg_sw_form_item_context) && !empty($pg_sw_form_item_context['visible'])) {
            $pg_sw_form_item = $pg_sw_form_item_context['form'];
        }
        // A record that is not live, drawn for staff who may edit it: the
        // page takes the record's title, and nothing else of the head.
        $pg_sw_form_item_staff = is_array($pg_sw_form_item_context) && !empty($pg_sw_form_item_context['staff_preview']);
        if ($pg_sw_form_item_staff) {
            $pg_sw_form_item = $pg_sw_form_item_context['form'];
        }
    }

    // If this page is a form item view, or a page with a form item view widget showing a record,
    // then get title and description from submitted form data.
    if (($page_type == 'form item view') || ($pg_sw_form_item !== null)) {
        // If a submitted form id was passed to this function (e.g. for emailing a form item view as a confirmation
        // after a custom form was submitted, then use that id.
        if (!empty($dynamic_properties['form_id'])) {
            $submitted_form['id'] = $dynamic_properties['form_id'];

        // The widget already resolved the record.
        } else if ($pg_sw_form_item !== null) {
            $submitted_form['id'] = (int) $pg_sw_form_item['id'];

        // Otherwise a submitted form id was not passed, so if there is a reference code,
        // then use it to get the form id.
        } else if (!empty($_GET['r']) && is_string($_GET['r'])) {
            $submitted_form['id'] = db_value("SELECT id FROM forms WHERE reference_code = '" . escape($_GET['r']) . "'");
        }

        // If a submitted form was found, then continue to get title and description.
        // Neither branch above runs when there is no form id and no reference code.
        if (!empty($submitted_form['id'])) {
            // The record's title and description as plain text: those of the
            // form's fields with these RSS elements that visitors may read.
            // There can be several title fields (e.g. first name, last name).
            $pg_record_text = pg_sw_submitted_form_rss_text($submitted_form['id']);
            $combined_title = $pg_record_text['title'];

            // A designed page names the record with the widget's own title
            // settings: the field it picks (else the RSS title fields above)
            // and the text after it, such as "| Inbox".
            if ($pg_sw_form_item !== null) {
                $pg_sw_title_widget = pg_sw_page_widget($page_id, 'form_item_view');
                $pg_sw_title_cfg = $pg_sw_title_widget ? $pg_sw_title_widget['cfg'] : array();
                $pg_sw_title_values = array();
                if (!empty($pg_sw_title_cfg['title_field'])) {
                    $pg_sw_title_values['reference_code'] = (string) $pg_sw_form_item['reference_code'];
                    $pg_sw_title_rows = db_items(
                        "SELECT form_fields.name, form_data.data, form_data.type, form_fields.office_use_only
                        FROM form_data
                        LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
                        WHERE form_data.form_id = '" . escape($submitted_form['id']) . "'
                        ORDER BY form_data.id ASC");
                    foreach (pg_form_list_view_search_fields((array) $pg_sw_title_rows, false) as $pg_sw_title_row) {
                        $pg_sw_title_name = strtolower((string) $pg_sw_title_row['name']);
                        if ($pg_sw_title_name === '') {
                            continue;
                        }
                        $pg_sw_title_value = (string) $pg_sw_title_row['data'];
                        if (($pg_sw_title_row['type'] == 'html') && ($pg_sw_title_value != '')) {
                            $pg_sw_title_value = trim(convert_html_to_text($pg_sw_title_value));
                        }
                        if ($pg_sw_title_value === '') {
                            continue;
                        }
                        $pg_sw_title_values[$pg_sw_title_name] = isset($pg_sw_title_values[$pg_sw_title_name])
                            ? $pg_sw_title_values[$pg_sw_title_name] . ', ' . $pg_sw_title_value
                            : $pg_sw_title_value;
                    }
                }
                $combined_title = pg_sw_record_title($pg_sw_title_cfg, $pg_sw_title_values, $combined_title);
            }

            $combined_title = pg_head_text_without_email($combined_title, $pg_hide_email);

            // If submitted form title was found then override page's title.
            if ($combined_title != '') {
                $page_title = $combined_title;
            }

            // The description and the article facts are left out of a staff
            // view of a record that is not live: its head says no more than a
            // hidden record's.
            $pg_record_description = pg_head_text_without_email($pg_sw_form_item_staff ? '' : $pg_record_text['description'], $pg_hide_email);

            // If submitted form description was found then override page's meta description.
            if ($pg_record_description != '') {
                $page_meta_description = $pg_record_description;
            }

            // Facts for the Open Graph article tags and the BlogPosting block
            // further below: when the post went live, when it changed, who
            // wrote it, and its share picture from the RSS media field.
            $pg_blog_form = $pg_sw_form_item_staff ? null : db_item(
                "SELECT page_id, submitted_timestamp, last_modified_timestamp
                FROM forms
                WHERE id = '" . e($submitted_form['id']) . "'");

            if (is_array($pg_blog_form)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_live_time.php');

                // A post planned ahead is dated by the moment this page first
                // showed it, as the RSS feed and the Fediverse date it.
                $pg_blog_published = pg_record_published_at(
                    $submitted_form['id'],
                    $pg_blog_form['page_id'],
                    $pg_blog_form['submitted_timestamp'],
                    pg_sw_record_view_filters($pg_sw_title_cfg ?? null));
                $pg_og_article = array(
                    'published' => $pg_blog_published,
                    // The update time its editor gave, else its last save.
                    'modified'  => pg_record_modified_after(
                        pg_record_modified_time($submitted_form['id'], $pg_blog_form['last_modified_timestamp']),
                        $pg_blog_published),
                );
                $pg_og_image_candidate = pg_resolve_submitted_form_og_image($pg_blog_form['page_id'], $submitted_form['id']);
                $pg_blog_author = pg_submitted_form_author_name($submitted_form['id']);
                $pg_blog_form_id = (int) $submitted_form['id'];
                $pg_blog_schema_type = pg_form_page_schema_type($pg_blog_form['page_id']);
                $pg_blog_sections = pg_record_schema_sections($pg_blog_form['page_id'], $submitted_form['id']);

                if ($pg_hide_email) {
                    $pg_blog_author = pg_text_without_email($pg_blog_author);
                    $pg_blog_sections = pg_jsonld_without_email($pg_blog_sections, true);
                }
            }
        }
    }
    
    // A list page showing the records of a value from its address takes the
    // list's title for that value (filter_title, pg_sw_filter_title()); set
    // only when the list found records for a value compared with "is equal
    // to".
    if (($page_type == 'standard') && ($email == FALSE) && !is_array($pg_sw_item) && ($pg_sw_form_item === null)
        && function_exists('pg_sw_url_filter_state')
    ) {
        $pg_sw_url_filter_title = pg_sw_url_filter_state();

        if ($pg_sw_url_filter_title['title'] !== '') {
            $page_title = pg_head_text_without_email($pg_sw_url_filter_title['title'], $pg_hide_email);
        }
    }

    // The page is drawn as the site's error screen (output_error()): the
    // error may call for a title of its own (maintenance mode).
    if (($pg_error_screen = pg_sw_error_context()) !== null) {
        pg_widget_load('error');
        $page_title = pg_sw_error_title($pg_error_screen['code'], $page_title);
    }

    // If this page has a title then use that for the head's title tag. Only
    // the head's: an inline drawing's <title> in the body is its own name.
    if ($page_title != '') {
        $content = pg_head_title_replace($content, h($page_title));

    // else page does not have a title set, so let's look elsewhere for a title
    } else {
        // look for a title in the style's head
        $pg_style_title = pg_head_title_text($content);

        // if title in style for page does not contain a title, add default title
        // We store the title so we can include it in the open graph tag.
        if ($pg_style_title === '') {
            $content = pg_head_title_replace($content, h(TITLE));
            $page_title = TITLE;
        } else {
            $page_title = unhtmlspecialchars($pg_style_title);
        }
    }

    // A later page of a classic catalog's product group has a title of its own.
    if (!empty($pg_catalog_later_page['page'])) {
        $page_title .= ' - ' . lang(array('string' => 'Page {var:1} of {var:2}', 'vars' => array(pg_format_number($pg_catalog_later_page['page'], 0), pg_format_number($pg_catalog_later_page['pages'], 0))));
        $content = pg_head_title_replace($content, h($page_title));
    }

    // if page does not have a meta description, set meta description to account wide meta description
    if ($page_meta_description == '') {
        $page_meta_description = META_DESCRIPTION;
    }

    $open_graph = '';
    $open_graph_description = '';

    // Resolve the page's share picture and og:type once; the Open Graph block
    // and the Twitter card both read them.
    //
    // og:type tells the platform what kind of card to draw: a product page is
    // a product, a blog post is an article, everything else a plain site
    // link. The picture comes from wherever this page type keeps one, and a
    // page with none falls back to the site-wide default from Settings.
    $og_type = 'website';
    $og_image = null;

    if (($page_type == 'catalog') || ($page_type == 'catalog detail')) {
        if (isset($image_name) && ($image_name != '')) {
            $og_image = pg_shop_share_image(pg_og_image_from_file_name($image_name), ($sql_table == 'products') ? $item['id'] : 0, $image_name);
        }

        if (($page_type == 'catalog detail') && !pg_shop_off_page_feed($page_type) && !$pg_item_gone) {
            $og_item = get_catalog_item_from_url();

            if (($og_item['type'] ?? '') == 'product') {
                $og_type = 'product';
            }
        }

    } else if ($page_type == 'order form') {

        $order_form_image_name = pg_order_form_share_picture($page_id, $order_form_product_group_id);

        if ($order_form_image_name != '') {
            $og_image = pg_og_image_from_file_name($order_form_image_name);
        }

    } else if (($page_type == 'form item view') || !empty($pg_blog_form_id)) {
        // A legacy form item view page, or a visual-editor page whose form
        // item view widget resolved a record: the page is that post's page.
        $og_type = 'article';

        if (!empty($pg_og_image_candidate)) {
            $og_image = $pg_og_image_candidate;
        }

    } else if (!empty($pg_og_sw_product) || !empty($pg_og_sw_product_image_name)) {
        // A visual-designer page whose product detail widget resolved a
        // product: the page IS that product's page, with a picture or not.
        $og_type = 'product';

        if (!empty($pg_og_sw_product_image_name)) {
            $og_image = pg_shop_share_image(pg_og_image_from_file_name($pg_og_sw_product_image_name), $pg_og_sw_product_id, $pg_og_sw_product_image_name);
        }
    }

    // Where the default picture would stand, the page's share card
    // (includes/fn/share_card.php) while Social Sharing's switch is on: a
    // picture of the title as og:title prints it, in the served language.
    // A custom og:image tag of the design or the page wins, and a host that
    // cannot draw the card keeps the default.
    if (($og_image === null) && ($email != TRUE) && pg_schema_has('config_text') && (pg_config_text('share_card') === '1')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/share_card.php');

        $og_image = pg_share_card_og_image(array(
            'on'           => pg_share_card_switch(pg_config_text('share_card')),
            'email'        => false,
            'staff'        => $pg_sw_form_item_staff,
            'custom_image' => pg_share_card_meta_has_image(pg_meta_tags_normalize($style_meta_tags), pg_meta_tags_normalize($page_meta_tags)),
            'page_id'      => (int) $page_id,
            'page_type'    => (string) $page_type,
            'own'          => ($canonical_url === URL_SCHEME . HOSTNAME_SETTING . (($page_home == 'yes') ? PATH : PATH . encode_url_path($page_name))),
            'status'       => function_exists('http_response_code') ? (int) (http_response_code() ?: 200) : 200,
            'record'       => (int) ($pg_blog_form_id ?? 0),
            'product'      => ((($og_item['type'] ?? '') == 'product') ? (int) ($og_item['id'] ?? 0) : 0)
                + ((is_array($pg_sw_item) && ($pg_sw_item['type'] === 'product')) ? (int) ($pg_sw_item['id'] ?? 0) : 0),
            'item'         => is_array($pg_sw_item) || ($page_type == 'catalog') || ($page_type == 'catalog detail')
                || (isset($pg_sw_url_filter_title['title']) && ($pg_sw_url_filter_title['title'] !== ''))
                || (function_exists('pg_sw_item_missing') && pg_sw_item_missing()),
        ), $page_title, defined('FRONTEND_LANGUAGE') ? (string) FRONTEND_LANGUAGE : '', (int) $page_id);
    }

    if ($og_image === null) {
        $og_image = pg_og_default_image();
    }

    // A wide site file goes out at its 1,440 px copy.
    $og_image = pg_og_image_share_copy($og_image);

    // The address the canonical link and og:url name: the page's own
    // canonical address (page.canonical_url) while the page is drawn at its
    // own address and answers 200. An item the page shows (a product, a
    // post, an event), a list page with a page number or a query, an error
    // answer and an address that names nothing keep the automatic one: one
    // address for all of them would make every item a copy of the same page.
    $canonical_link_url = $canonical_url;

    if ($page_canonical_url !== '') {
        $pg_own_url = URL_SCHEME . HOSTNAME_SETTING . (($page_home == 'yes') ? PATH : PATH . encode_url_path($page_name));
        $pg_status = function_exists('http_response_code') ? http_response_code() : false;

        if (($page_type != 'error')
            && ($canonical_url === $pg_own_url)
            && empty($pg_blog_form_id)
            && empty($pg_og_sw_product_image_name)
            && empty($pg_og_sw_product)
            && !(function_exists('pg_sw_item_missing') && pg_sw_item_missing())
            && (($pg_status === false) || ((int) $pg_status === 200))
        ) {
            $pg_canonical_override = pg_page_canonical_href($page_canonical_url, URL_SCHEME . HOSTNAME_SETTING);

            if ($pg_canonical_override !== '') {
                $canonical_link_url = $pg_canonical_override;
            }
        }
    }

    // The language pass finds the page it draws from the canonical link; a
    // page that names another address keeps its own for it.
    if ($email != TRUE) {
        pg_page_own_url(($canonical_link_url !== $canonical_url) ? $canonical_url : '');
    }

    // If open graph tags are not disabled, then prepare them. Not for a
    // record that is not live, drawn for staff who may edit it: its head
    // says no more than a hidden record's.

    if ((!defined('OPEN_GRAPH') or OPEN_GRAPH) && !$pg_sw_form_item_staff) {

        $open_graph ='        <meta property="og:title" content="' . h($page_title) . '">' . "\n" .
            '        <meta property="og:type" content="' . $og_type . '">' . "\n" .
            '        <meta property="og:url" content="' . h($canonical_link_url) . '">' . "\n" .
            '        <meta property="og:site_name" content="' . h(TITLE) . '">' . "\n" .
            '        <meta property="og:locale" content="' . pg_og_locale() . '">' . "\n";

        if (!empty($og_image['url'])) {
            $open_graph .= '        <meta property="og:image" content="' . h($og_image['url']) . '">' . "\n";

            // Width and height let the platform draw the card before it has
            // fetched the picture.
            if (((int) ($og_image['width'] ?? 0) > 0) && ((int) ($og_image['height'] ?? 0) > 0)) {
                $open_graph .= '        <meta property="og:image:width" content="' . (int) $og_image['width'] . '">' . "\n" .
                    '        <meta property="og:image:height" content="' . (int) $og_image['height'] . '">' . "\n";
            }

            if (!empty($og_image['type'])) {
                $open_graph .= '        <meta property="og:image:type" content="' . h($og_image['type']) . '">' . "\n";
            }

            $og_image_alt = pg_head_text_without_email(trim((string) ($og_image['alt'] ?? '')), $pg_hide_email);

            if ($og_image_alt == '') {
                $og_image_alt = $page_title;
            }

            if ($og_image_alt != '') {
                $open_graph .= '        <meta property="og:image:alt" content="' . h($og_image_alt) . '">' . "\n";
            }
        }

        // Article facts for a blog post; platforms show these under the card.
        if (($og_type == 'article') && !empty($pg_og_article)) {
            if ($pg_og_article['published'] > 0) {
                $open_graph .= '        <meta property="article:published_time" content="' . date('c', $pg_og_article['published']) . '">' . "\n";
            }

            if ($pg_og_article['modified'] > 0) {
                $open_graph .= '        <meta property="article:modified_time" content="' . date('c', $pg_og_article['modified']) . '">' . "\n";
            }
        }

        $open_graph_description = 'property="og:description" ';
    }

    $twitter_card = '';

    // If Twitter Card is not disabled, then prepare it.  We don't have to include the other Twitter
    // tags, because Twitter will use the Open Graph tags.

    if ((!defined('TWITTER_CARD') or TWITTER_CARD) && !$pg_sw_form_item_staff) {
        // A page with a share picture gets the large card. The one exception
        // is a picture we KNOW is too narrow for it (the format asks for
        // 600px); an unmeasured picture gets the benefit of the doubt.
        $twitter_card_type = 'summary';

        if (!empty($og_image['url'])
            && !(((int) ($og_image['width'] ?? 0) > 0) && ((int) ($og_image['width'] ?? 0) < 600))
        ) {
            $twitter_card_type = 'summary_large_image';
        }

        $twitter_card = '        <meta name="twitter:card" content="' . $twitter_card_type . '">
        ';
    }


    // We combine the open graph description and meta description into one tag so we don't include
    // two tags with duplicate content.  The open graph description attribute has to appear before
    // the name attribute in the meta tag in order for the description to work with Twitter Cards.

    $robots_content = '';
    $robots_meta_tag = '';

    // A page the operator has taken out of the search engines. The follow half
    // stays open unless the second switch is on as well: a widget page is a
    // duplicate of a page that is already indexed, but the links it lists can
    // still be the shortest route to an item the crawler has not seen.
    //
    // Not emitted for an e-mail body. There is no crawler there, and the tag
    // would only travel to the recipient's mail client as dead markup.
    //
    // An address that names a record or product that is not there answers
    // 404 (pg_sw_item_missing()): it is kept out of the index the same way,
    // and has no canonical address to point at.
    //
    // A page in the index can also ask not to be kept as a cached copy
    // (page.noarchive) and how much text a result may quote from it
    // (page.max_snippet); both apply to every address the page draws, the
    // items it shows included (pg_page_robots_content()).
    // The classic page types answer 404 or 410 the same way ($pg_catalog_gone).
    $pg_item_missing = $pg_catalog_gone || (function_exists('pg_sw_item_missing') && pg_sw_item_missing());
    // A record that is not live, drawn for staff who may edit it, is kept
    // out of the index and has no canonical address either.
    $pg_head_closed = $pg_item_missing || $pg_sw_form_item_staff;
    // An item view page drawn with no item asked for (/blog-detay) shows
    // only its not-found text: noindex, answered 200 (pg_sw_item_view_bare()).
    $pg_item_view_bare = ($page_home != 'yes') && function_exists('pg_sw_item_view_bare') && pg_sw_item_view_bare();

    if ($email != TRUE) {
        // A list page whose address value found nothing, or was compared
        // other than "is equal to", stays out of the index as well
        // (pg_sw_url_filter_noindex()).
        $robots_content = pg_page_robots_content(
            ($page_noindex == 1) || $pg_head_closed || $pg_item_view_bare
                || (function_exists('pg_sw_url_filter_noindex') && pg_sw_url_filter_noindex(pg_sw_url_filter_state())),
            ($page_nofollow == 1) || $pg_sw_form_item_staff,
            ($page_noarchive == 1),
            $page_max_snippet);

        if ($robots_content !== '') {
            $robots_meta_tag = '<meta name="robots" content="' . $robots_content . '">' . "\n" . '        ';
        }

        // noindex as a header too: the page's PDF, or a page that answers
        // JSON or XML, has no tag a crawler reads. Not during the SEO pass,
        // which draws pages inside another request.
        $pg_robots_header = pg_page_robots_header($robots_content);

        if (($pg_robots_header !== '') && !pg_seo_rendering() && !headers_sent()) {
            header($pg_robots_header);
        }
    }

    // The site's Google Search Console verification (search_console.php). Google
    // reads it from the home page, and goes on reading it to keep the site
    // verified, so it is on every page rather than on one the operator might
    // later move. Not in an e-mail body, for the same reason as robots.
    $site_verification_tag = '';

    if (defined('GOOGLE_SITE_VERIFICATION') && (GOOGLE_SITE_VERIFICATION !== '') && ($email != TRUE)) {
        $site_verification_tag = '<meta name="google-site-verification" content="' . h(GOOGLE_SITE_VERIFICATION) . '">';
    }

    // The meta tags the design and the page add themselves (Settings, Design
    // and Page in the visual designer): the page's win over the design's,
    // either over the tag of the same name written here. Not for an e-mail
    // body, for the same reason as robots.
    $custom_meta_tags = array();

    if ($email != TRUE) {
        $custom_meta_tags = pg_meta_tags_merge(
            pg_meta_tags_normalize($style_meta_tags),
            pg_meta_tags_normalize($page_meta_tags));
    }

    // The <meta name="keywords"> tag was removed: no search engine has used it for years.
    // The keyword fields themselves stay in place, they feed site search and the tag cloud.
    $meta_tags = pg_meta_tags_drop_overridden(
            $robots_meta_tag .
            (($site_verification_tag !== '') ? $site_verification_tag . "\n" . '        ' : '') .
            '<meta ' . $open_graph_description . 'name="description" content="' . h($page_meta_description) . '">' . "\n" .
            $open_graph .
            $twitter_card,
            $custom_meta_tags) .
        pg_meta_tags_html($custom_meta_tags) .
        ($pg_head_closed ? '' : '        <link rel="canonical" href="' . h($canonical_link_url) . '">');

    // The placeholder is written into every style the software creates, but a
    // designer editing raw style code can delete it, and then none of this block
    // is emitted. The rest of it degrades quietly. The robots directive does not:
    // the operator threw a switch and the page has to carry the answer, so it is
    // spliced in on its own when the placeholder is gone.
    $meta_tags_placeholder_found = (preg_match('/<meta_tags><\/meta_tags>/i', $content) == 1);

    // embed meta tags in code. The block is a replacement string, where $1
    // or \1 in a title, a description or a tag's content would be read as
    // a back reference.
    $content = preg_replace('/<meta_tags><\/meta_tags>/i', pg_regex_replacement($meta_tags), $content);

    if (($robots_content != '') && ($meta_tags_placeholder_found == FALSE)) {
        $content = preg_replace(
            '/<\/head>/i',
            pg_regex_replacement('        <meta name="robots" content="' . $robots_content . '">' . "\n") . '</head>',
            $content,
            1);
    }

    if (($site_verification_tag !== '') && ($meta_tags_placeholder_found == FALSE)) {
        $content = preg_replace(
            '/<\/head>/i',
            pg_regex_replacement('        ' . $site_verification_tag . "\n") . '</head>',
            $content,
            1);
    }

    // The custom tags were asked for by name, so like robots they still reach
    // the page when its code has lost the placeholder.
    if ($custom_meta_tags && ($meta_tags_placeholder_found == FALSE)) {
        $content = preg_replace(
            '/<\/head>/i',
            pg_regex_replacement('        ' . pg_meta_tags_html($custom_meta_tags, '') . '</head>'),
            $content,
            1);
    }

    // The site's own icon (Site Settings, SEO, Site Icon): favicon sizes,
    // apple-touch-icon and web manifest, unless the page's own head declares
    // them. Nothing while no site icon is set, and nothing in an e-mail or
    // in an output that is not an HTML document.
    if (($email != TRUE) && (stripos($content, '</head>') !== false) && function_exists('pg_site_icon_page_head')) {
        $pg_site_icon_head = pg_site_icon_page_head($content);

        if ($pg_site_icon_head !== '') {
            $content = preg_replace('/<\/head>/i', pg_regex_replacement('        ' . $pg_site_icon_head . "\n") . '</head>', $content, 1);
        }
    }

    // ── Structured data that describes the page itself (2026.4.4) ───────────
    //
    // BlogPosting and breadcrumbs for a blog post, Organization once on the
    // home page, and the operator's own JSON-LD (per page and site-wide). Not
    // for an e-mail body (no crawler reads mail), not in edit mode (the same
    // rule the widget JSON-LD above follows), and silent when Structured Data
    // is disabled in Settings.
    if (($email != TRUE) && ($mode != 'edit')
        && ((defined('STRUTURED_DATA') == FALSE) || (STRUTURED_DATA == TRUE))
    ) {
        $pg_jsonld_out = '';

        // $pg_blog_form_id is set only for a resolved record: a legacy form
        // item view page, or a visual-editor page with the form item view
        // widget. A form whose schema type is None describes its records
        // with nothing but the page's own JSON-LD below.
        if (!empty($pg_blog_form_id) && (($pg_blog_schema_type ?? 'BlogPosting') !== 'none')) {
            // The language pass draws the head's tags and leaves scripts as
            // they are, so the block takes the same words here.
            $pg_jsonld_title = pg_tr_data_text($page_title, 'text', 'seo');
            $pg_jsonld_description = pg_tr_data_text($page_meta_description, 'text', 'seo');
            $pg_jsonld_out .= "\n" . '<script type="application/ld+json">' . pg_jsonld_script_json(pg_build_blogposting_jsonld(array(
                'type'        => $pg_blog_schema_type ?? 'BlogPosting',
                'headline'    => $pg_jsonld_title,
                'description' => $pg_jsonld_description,
                'url'         => $canonical_url,
                'image'       => pg_og_image_share_copy((!empty($pg_og_image_candidate)) ? $pg_og_image_candidate : pg_og_default_image()),
                'published'   => $pg_og_article['published'] ?? 0,
                'modified'    => $pg_og_article['modified'] ?? 0,
                'author'      => $pg_blog_author ?? '',
                'language'    => function_exists('pg_tr_source_language') ? pg_tr_source_language() : '',
                'section'     => $pg_blog_sections ?? array(),
            ))) . '</script>';

            // Home > list page > post. The middle step is the page that lists
            // these records and links them here (pg_record_list_page()), by its
            // title and address; none when no public page does. The post's
            // own address names the record page, not the list.
            $pg_breadcrumb_items = array(
                array('name' => pg_jsonld_site_name(TITLE, HOSTNAME_SETTING), 'url' => URL_SCHEME . HOSTNAME_SETTING . PATH),
            );

            $pg_list_page = pg_record_list_page($page_id, $pg_blog_form_id);

            if ($pg_list_page && !$pg_list_page['home']) {
                $pg_breadcrumb_items[] = array(
                    'name' => pg_tr_data_text($pg_list_page['name'], 'text', 'seo'),
                    'url'  => URL_SCHEME . HOSTNAME_SETTING . PATH . encode_url_path($pg_list_page['page_name']),
                );
            }

            $pg_breadcrumb_items[] = array('name' => $pg_jsonld_title, 'url' => $canonical_url);

            $pg_jsonld_out .= "\n" . '<script type="application/ld+json">' . pg_jsonld_script_json(pg_build_breadcrumb_jsonld($pg_breadcrumb_items)) . '</script>';
        }

        // The parts marked as search sections in the visual editor, named with
        // their anchors (pg_search_sections_jsonld()), so a search engine can
        // point a result straight at the part that answers it.
        if ((strpos($content, 'data-pg-search-section') !== false) && function_exists('pg_search_sections_jsonld')) {
            $pg_sections_ld = pg_search_sections_jsonld($page_id, $canonical_url, $page_title);
            if ($pg_sections_ld) {
                $pg_jsonld_out .= "\n" . '<script type="application/ld+json">' . pg_search_sections_jsonld_json(pg_jsonld_without_email($pg_sections_ld, $pg_hide_email, array((string) $page_title))) . '</script>';
            }
        }

        // The site and its organization introduce themselves once, on the front door.
        if ($page_home == 'yes') {
            $pg_jsonld_out .= "\n" . '<script type="application/ld+json">' . pg_jsonld_script_json(pg_build_organization_jsonld()) . '</script>';
            $pg_jsonld_out .= "\n" . '<script type="application/ld+json">' . pg_jsonld_script_json(pg_build_website_jsonld()) . '</script>';
        }

        // Operator-authored blocks: this page's own, then the site-wide one.
        if (isset($page_custom_jsonld)) {
            $pg_jsonld_out .= pg_custom_jsonld_block($page_custom_jsonld);
        }

        if (defined('SITE_CUSTOM_JSONLD')) {
            $pg_jsonld_out .= pg_custom_jsonld_block(SITE_CUSTOM_JSONLD);
        }

        if ($pg_jsonld_out != '') {
            $content = preg_replace('/<\/head>/i', pg_regex_replacement($pg_jsonld_out) . "\n" . '</head>', $content, 1);
        }
    }

    $theme_id = '';
    $theme_name = '';
    
    // If the user is editing a theme css file, then do not add a stylesheet, just remove the tag.
    if (isset($_GET['edit_theme']) && $_GET['edit_theme'] == 'true') {
        $stylesheet = '';
        
    // else if the user is previewing a theme, then prepare to include that theme
    } elseif (isset($_SESSION['software']['preview_theme_id']) == TRUE) {
        // if user has selected a theme to preview, then prepare to include that theme
        if ($_SESSION['software']['preview_theme_id'] != '') {
            // get theme name in order to output path to theme
            $query = "SELECT id, name FROM files WHERE id = ?";
            $result = db_q($query, array((string) $_SESSION['software']['preview_theme_id'])) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);

            // A theme deleted while it is previewed has no row: the page
            // goes without a theme, as the "-None-" option draws it, instead
            // of linking the site's home page as its stylesheet.
            if ($row) {
                $theme_id = $row['id'];
                $theme_name = $row['name'];

                $stylesheet =
                    '<link rel="stylesheet" type="text/css" href="' . OUTPUT_PATH . h($theme_name) .
                        '?v=' . @filemtime(FILE_DIRECTORY_PATH . '/' . $theme_name) . '">';
            } else {
                $stylesheet = '';
            }
        
        // else the user has selected "-None-" from the theme preview pick list, so don't include a stylesheet
        } else {
            $stylesheet = '';
        }

    // Otherwise if this page's style has an override theme set for it, then use it.
    } elseif ($style_theme_name != '') {
        $stylesheet =
            '<link rel="stylesheet" type="text/css" href="' . OUTPUT_PATH . h($style_theme_name) .
                '?v=' . @filemtime(FILE_DIRECTORY_PATH . '/' . $style_theme_name) . '">';

        $theme_id = $style_theme_id;
        $theme_name = $style_theme_name;
        
    // Otherwise the style has no explicit theme.
    } else {
        // For system styles, do NOT fall back to the globally activated theme —
        // system styles are expected to be self-contained. Leaving $stylesheet
        // empty means no theme CSS is injected. A design moved from a
        // classic style is the exception below.
        if ($style_type == 'system') {
            $stylesheet = '';

            // A visual design moved from a classic style keeps the activated
            // theme its classic head printed here, unless one of its
            // stylesheet rows links that file already.
            if ($style_layout == 'visual_designer') {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_design_theme.php');
                $pg_classic_theme = pg_legacy_design_classic_theme($style_id, $pg_design_fw['key'], $device_type, $page_custom_css, $page_body_id);
                if ($pg_classic_theme) {
                    $theme_id = $pg_classic_theme['id'];
                    $theme_name = $pg_classic_theme['name'];
                    $stylesheet =
                        '<link rel="stylesheet" type="text/css" href="' . OUTPUT_PATH . h($theme_name) .
                            '?v=' . @filemtime(FILE_DIRECTORY_PATH . '/' . $theme_name) . '">';
                }
            }

        // For custom (and any legacy) styles, preserve the original behavior:
        // fall back to the activated desktop/mobile theme so existing sites
        // that rely on an activated global theme keep rendering correctly.
        } else {
            // do things differently based on the device type (i.e. desktop or mobile)
            switch ($device_type) {
                // if the device type is desktop then get the activated desktop theme name
                case 'desktop':
                default:
                    $query = "SELECT id, name FROM files WHERE activated_desktop_theme = '1'";
                    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

                    break;

                // if the device type is mobile, then get the activated mobile theme name
                // and fall back to the activated desktop theme if necessary
                case 'mobile':
                    $query = "SELECT id, name FROM files WHERE activated_mobile_theme = '1'";
                    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');

                    // if an activated mobile theme could not be found, then get activated desktop theme name
                    if (mysqli_num_rows($result) == 0) {
                        $query = "SELECT id, name FROM files WHERE activated_desktop_theme = '1'";
                        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
                    }

                    break;
            }

            // if an activated theme was found, then output it for the stylesheet
            if (mysqli_num_rows($result) != 0) {
                $row = mysqli_fetch_assoc($result);
                $theme_id = $row['id'];
                $theme_name = $row['name'];

                $stylesheet =
                    '<link rel="stylesheet" type="text/css" href="' . OUTPUT_PATH . h($theme_name) .
                        '?v=' . @filemtime(FILE_DIRECTORY_PATH . '/' . $theme_name) . '">';

            // else there is not an activated desktop theme, so do not output stylesheet
            } else {
                $stylesheet = '';
            }
        }
    }

    // If visitor is logged in and is a designer or admin,
    // then check if <stylesheet> tag exists, so later we will know
    // whether we should pass theme info to page designer or not.
    if (
        (USER_LOGGED_IN)
        && (USER_ROLE < 2)
    ) {
        if (stripos($content, '<stylesheet></stylesheet>') !== false) {
            $stylesheet_tag_exists = true;
        } else {
            $stylesheet_tag_exists = false;
        }
    }
    
    // For Visual Pinegrap Editor styles, prepend Bootstrap 5 CSS before the theme stylesheet
    // so the theme can override Bootstrap defaults via cascade.
    // Skip when the page's custom-CSS JSON already contains bootstrap-css /
    // bootstrap-icons sentinels — that path emits the same <link>s at the
    // user-chosen position in the head and double injection would both
    // load Bootstrap twice and undo the chosen ordering.
    // A custom design has no framework to fall back to: it always carries its
    // own asset rows, and a missing Bootstrap row there is the point.
    if ($style_layout == 'visual_designer' && empty($pg_has_bs_css_sentinel) && $pg_design_fw['css'] !== '') {
        $stylesheet =
            '<link rel="stylesheet" href="' . htmlspecialchars($pg_design_fw['css'], ENT_QUOTES, 'UTF-8') . '">'
            . $pg_theme_links
            . (empty($pg_design_own_icons) ? '<link rel="stylesheet" href="' . htmlspecialchars(pg_design_icons_url(), ENT_QUOTES, 'UTF-8') . '">' : '')
            . $stylesheet;
    }

    // On paper a page is its content. A design without the look engine gets
    // the print stylesheet ahead of its theme, whose own print rules win. In a
    // contrast theme its ticks and chosen parts stay seen.
    if (!$email && function_exists('pg_design_print_link')) {
        $stylesheet = pg_design_print_link($pg_theme_links) . $stylesheet;
        $stylesheet = pg_design_contrast_style() . $stylesheet;
    }

    // On a dark page without a palette coloured words get a readable ink.
    if (!$email && $style_layout == 'visual_designer' && function_exists('pg_design_dark_text_place')) {
        list($content, $stylesheet) = pg_design_dark_text_place($content, $stylesheet, $pg_theme_links, $pg_design_fw, $pg_color_mode);
    }

    // embed link to stylesheet
    // Check before replacing so we know whether a fallback injection is needed.
    $has_stylesheet_placeholder = (stripos($content, '<stylesheet></stylesheet>') !== false);
    $content = preg_replace('/<stylesheet><\/stylesheet>/i', pg_regex_replacement($stylesheet), $content);

    // Fallback: if no <stylesheet> placeholder was present (e.g. Visual Pinegrap Editor system
    // styles — the placeholder was intentionally removed) but we still have CSS links to
    // inject (Bootstrap, theme override, etc.), insert them before </head>.
    if (!$has_stylesheet_placeholder && $stylesheet !== '') {
        $content = preg_replace('/(<\/head>)/i', pg_regex_replacement($stylesheet) . "\n" . '$1', $content, 1);
    }

    // If this page is not being prepared for an email, then add JS to bottom of page.
    if (!$email) {
        $output_js = '';
        $auto_dialog_templates = '';

        // If visitor is logged in and is a designer or admin,
        // then output js variables for the page, style, and theme,
        // so if the page designer is open, it will know that info.
        if (
            (USER_LOGGED_IN)
            && (USER_ROLE < 2)
        ) {
            $output_js .=
                'var software_page = {id: ' . $page_id . ', name: "' . escape_javascript($page_name) . '"};
                var software_style = {id: ' . $style_id . ', name: "' . escape_javascript($style_name) . '", layout_type: "' . escape_javascript($layout_type) . '"};' . "\n";

            // If a <stylesheet> tag existed and a theme was outputted for it, then output js for it.
            if (($stylesheet_tag_exists == true) && ($theme_id)) {
                $output_js .= 'var software_theme = {id: ' . $theme_id . ', name: "' . escape_javascript($theme_name) . '"};' . "\n";
            }
        }

        // If auto dialogs are enabled, then determine if we need to show any.
        if (AUTO_DIALOGS) {
            // If the user is previewing an auto dialog, and the user has access to do that
            // (admin, designer, or manager), then just load that one auto dialog for a preview.
            $preview_auto_dialog = pg_auto_dialog_preview_id($_GET['preview_auto_dialog'] ?? null);

            if (
                ($preview_auto_dialog > 0)
                && USER_LOGGED_IN
                && (USER_ROLE < 3)
            ) {
                // Every column: the open settings are read when present
                // (they are added by an upgrade the files land before).
                $auto_dialogs = db_items(
                    "SELECT *
                    FROM auto_dialogs
                    WHERE id = '" . $preview_auto_dialog . "'");

                // An address that would run as script is never opened, nor
                // a designed pop-up whose component is gone.
                $auto_dialogs = pg_auto_dialogs_for_page($auto_dialogs, pg_auto_dialog_components_found($auto_dialogs));

                // A preview opens at once, in its place, whoever its audience.
                $auto_dialogs = array_map(function ($row) {
                    $content = pg_auto_dialog_content($row);

                    return array(
                        'id' => (int) $row['id'],
                        'url' => ($content['content'] === 'url') ? (string) $row['url'] : '',
                        'width' => (int) $row['width'],
                        'height' => (int) $row['height'],
                        'place' => pg_auto_dialog_open_settings($row)['place'],
                    ) + $content;
                }, $auto_dialogs);

                $auto_dialog_templates = pg_auto_dialog_templates($auto_dialogs, function ($component_id) use ($mode, $email) {
                    return pg_common_region_component_html($component_id, $mode, $email);
                });

                // If an auto dialog was found for that id,
                // then continue to init auto dialogs.
                if ($auto_dialogs) {
                    $output_js .=
                        'software.init_auto_dialogs({
                            auto_dialogs: ' . pg_auto_dialogs_script_json($auto_dialogs) . ',
                            preview: true
                        });';
                }

            } elseif (pg_auto_dialogs_open_in_mode($mode)) {
                // Get enabled auto dialogs; none over the page editor.
                // Every column, as above: a site not yet upgraded has no
                // open settings, and its rows read as the defaults.
                $auto_dialogs = db_items(
                    "SELECT *
                    FROM auto_dialogs
                    WHERE enabled = '1'
                    ORDER BY id");

                // An address that would run as script is never opened, nor
                // a designed pop-up whose component is gone.
                $auto_dialogs = pg_auto_dialogs_for_page($auto_dialogs, pg_auto_dialog_components_found($auto_dialogs));

                // The rows for this page, the same for every visitor: the
                // script skips a dialog its cookie says was shown and counts
                // the delay from the visit's first page (sessionStorage), so
                // the session holds nothing and the page stays cacheable.
                if ($auto_dialogs) {
                    // Printed with an empty list too, so the visit's start
                    // is kept from its first page, as the delay counts it.
                    // A row for visitors with a cart is printed only for a
                    // session whose order holds a line; that page is drawn
                    // for this visitor, so no copy of it is kept.
                    $auto_dialogs_cart = pg_auto_dialogs_need_cart($auto_dialogs) && pg_auto_dialog_session_has_cart();
                    $auto_dialogs_page = pg_auto_dialogs_on_page($auto_dialogs, $page_name, $auto_dialogs_cart);

                    if ($auto_dialogs_cart && in_array('cart', array_column($auto_dialogs_page, 'audience'), true)) {
                        pg_page_cache_personal('popup_cart');
                    }

                    // Each row carries today's signature for its counts
                    // beacon (page_view.php); none without the table or a key.
                    $auto_dialogs_page = pg_auto_dialog_count_signed($auto_dialogs_page, pg_auto_dialog_counts_ready() && defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '', date('Y-m-d'));

                    // A designed pop-up's content, drawn once for the script
                    // to copy into its dialog.
                    $auto_dialog_templates = pg_auto_dialog_templates($auto_dialogs_page, function ($component_id) use ($mode, $email) {
                        return pg_common_region_component_html($component_id, $mode, $email);
                    });

                    $output_js .= 'software.init_auto_dialogs({
                        auto_dialogs: ' . pg_auto_dialogs_script_json($auto_dialogs_page) . ',
                        count_url: ' . encode_json(PATH . SOFTWARE_DIRECTORY . '/page_view.php') . '});';
                }
            }
        }

        // If there is JS to output, then output it.
        if ($output_js != '') {
            // Wrap JS in script tags; a designed pop-up's <template> goes
            // before them, so it is there when the script looks for it.
            $output_js = $auto_dialog_templates . '<script>' . $output_js . '</script>';

            // If </body> is in the HTML, place js before </body>.
            if (stripos($content, '</body>') !== false) {
                $content = str_ireplace('</body>', $output_js .'</body>', $content);
                
            // Otherwise if </html> is in the HTML, place js before </html>.
            } elseif (stripos($content, '</html>') !== false) {
                $content = str_ireplace('</html>', $output_js .'</html>', $content);
                
            // Otherwise HTML does not contain </body> or </html>, so just place js at end.
            } else {
                $content .= $output_js ;
            }
        }
    }

    // A common region made a shared component, or a designed pop-up, was
    // drawn after the block scripts' first run: its blocks get their scripts
    // now. A page without either runs nothing more.
    if ($pg_block_scripts_again || (!$email && ($auto_dialog_templates !== ''))) {
        $content = $pg_block_scripts($content, $pg_block_scripts_rich_text);
    }

    // For Visual Pinegrap Editor styles, inject Bootstrap 5 bundle JS before </body>.
    // Placed after all other software JS so Bootstrap is available to components.
    // Same sentinel guard as the CSS path: skip when bootstrap-js already
    // appears in the page's custom-JS JSON.
    if ($style_layout == 'visual_designer' && !$email && empty($pg_has_bs_js_sentinel) && $pg_design_fw['js'] !== '') {
        $bs_bundle = '<script src="' . htmlspecialchars($pg_design_fw['js'], ENT_QUOTES, 'UTF-8') . '"></script>';
        if (stripos($content, '</body>') !== false) {
            $content = str_ireplace('</body>', $bs_bundle . '</body>', $content);
        } else {
            $content .= $bs_bundle;
        }
    }


    // If there is at least one RSS feed on this page, then output its link
    // tags, each address once, before the head's end only (a "</head>" a
    // script further down writes stays as it is).
    if (count($rss_feeds) > 0) {
        $content = preg_replace('/<\/head>/i', pg_regex_replacement(pg_feed_alternate_links_html($rss_feeds)) . '</head>', $content, 1);
    }
    
    // The Fediverse account's link (includes/fn/activitypub.php), loaded
    // only once its settings exist, so a site that never switched it on
    // pays one cached settings read.
    if (!$email && (pg_config_text('ap_settings') !== '')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub.php');

        $output_ap_link = pg_ap_alternate_link();

        if ($output_ap_link !== '') {
            $content = preg_replace('/<\/head>/i', pg_regex_replacement($output_ap_link) . '</head>', $content, 1);
        }
    }

    // replace path placeholders
    $content = preg_replace('/{path}/i', pg_regex_replacement(OUTPUT_PATH), $content);

    // Replace software directory placeholders.
    $content = preg_replace('/{software_directory}/i', pg_regex_replacement(OUTPUT_SOFTWARE_DIRECTORY), $content);

    // If email protection is enabled and this page is not being emailed,
    // and we are not in edit mode, then protect email addresses in email links.
    // We can't protect email addresses if this page is being emailed because JavaScript does
    // not work in emails and protection is not necessary for emails anyway.
    // We don't protect in edit mode, because it is not necessary,
    // and because inline editing with CKEditor has issues with the noscript tag,
    // where it will keep adding additional noscript tags each time a region is edited.
    if ($pg_hide_email) {
        // Get all email links.
        preg_match_all('/<\s*a\s+[^>]*href\s*=\s*["\']mailto:.*?["\'].*?>.*?<\/a>/is', $content, $email_links, PREG_SET_ORDER);

        // Loop through all email links in order to replace them with JavaScript.
        foreach ($email_links as $email_link) {
            // Replace email link with JavaScript.  We rot13 and then base64 encode the email link.
            // The script takes its own tag off the page after it ran (software.output_email_link()),
            // in order to avoid a bug, where a blank white page appears, if this content is located in a dynamic area
            // that is processed by jQuery (e.g. tab content). It carries no id: a page with several
            // addresses would have the same one several times.
            $content = str_replace($email_link[0], '<script>software.output_email_link(\'' . base64_encode(str_rot13($email_link[0])) . '\')</script><noscript>' . lang('You may enable JavaScript to see this email address.') . '</noscript>', $content);
        }
    }

    // ── Smart active state ──────────────────────────────────────────────
    // Navigation elements with the designer's "Smart active state" switch on
    // arrive fenced by <!--pg-active:*--> markers; mark the link to this page
    // inside them. E-mail output only loses the markers.
    if (strpos($content, '<!--pg-active:') !== false) {
        $content = pg_apply_smart_active($content, $email ? null : array(
            'page_name' => $page_name,
            'home'      => ($page_home == 'yes'),
        ));
    }

    // ── Speculation Rules prefetch ───────────────────────────────────────
    // The same-site page addresses of the page's menus and navbars, for
    // Chromium browsers to fetch a moment before they are opened
    // (includes/fn/speculation.php). Never in edit mode or an e-mail.
    if (($mode != 'edit') && ($email == FALSE)) {
        $content = pg_speculation_rules_inject($content, $page_name, ($page_home == 'yes'));
    } else {
        pg_speculation_forget_since($pg_speculation_mark);
    }

    // ── Live chat site bubble ────────────────────────────────────────────
    // Added to every front-end page from this one place. Not emitted in edit
    // mode (the same rule as JSON-LD and RSS) and never in e-mail output. When
    // the module or the schema is not ready, or the switches are off, the
    // output is empty - the chat cannot break a page.
    if (
        ($mode != 'edit')
        && ($email == FALSE)
        && defined('CHAT_ENABLED') && CHAT_ENABLED
        && defined('CHAT_SITE_ENABLED') && CHAT_SITE_ENABLED
        && (stristr($content, '</body>') != FALSE)
        && file_exists(dirname(__FILE__) . '/chat.php')
    ) {
        require_once(dirname(__FILE__) . '/chat.php');

        if (function_exists('pg_chat_render_site_widget')) {
            $_pg_chat_site_widget = pg_chat_render_site_widget();

            if ($_pg_chat_site_widget != '') {
                $content = str_replace('</body>', $_pg_chat_site_widget . "\n</body>", $content);
            }
        }
    }

    // The page's record slot comes back too (opened before the widgets): the
    // converted common regions and the designed pop-ups, drawn after the
    // page conditions, read the record through pg_page_facts_apply().
    pg_page_record_end($pg_pr_prev);

    // The page is drawn: the caller's render context comes back (set at the
    // top of this function).
    if (is_array($pg_render_prev_ctx)) pg_sw_render_context($pg_render_prev_ctx);

    // An e-mail body takes no responsive image markup: the e-mail pass makes
    // src addresses absolute, not srcset ones (pg_img_strip_responsive()).
    if ($email && function_exists('pg_img_strip_responsive')) {
        $content = pg_img_strip_responsive($content);
    }

    // An e-mail's JPEG and PNG pictures ask for the uploaded bytes: a mail
    // program, or the proxy that fetches its pictures, may name WebP and
    // then show or keep the copy get_file.php would send it instead.
    if ($email) {
        require_once(PG_FUNCTIONS_DIR . '/includes/image_negotiation.php');
        $content = pg_image_mail_original_urls($content, HOSTNAME_SETTING);
    }

    // An e-mail body says which language it is written in; a page gets this
    // from pg_tr_finalize(), which an e-mail never passes.
    if ($email && function_exists('pg_tr_mail_html_lang')) {
        $content = pg_tr_mail_html_lang($content, pg_tr_mail_language());
    }

    // The edit chips' stylesheet, once, on a finished page that shows a chip
    // (pg_sw_edit_chip_css_inject()). Not in an e-mail.
    if (!$email && function_exists('pg_sw_edit_chip_css_inject')) {
        $content = pg_sw_edit_chip_css_inject($content);
    }

    // The pictures keep their place before their files arrive
    // (pg_img_place_html()). Not in the page editor, which saves the markup
    // it shows.
    if (!$email && ($mode != 'edit') && function_exists('pg_img_place_html')) {
        $content = pg_img_place_html($content);

        // A moving picture stands still where less motion is asked for
        // (pg_picture_loop_page()). The module loads only for such a page.
        if (stripos($content, '-loop') !== false) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_loop.php');
            $content = pg_picture_loop_page($content);
        }
    }

    // A rich text marked where it is printed stays as wide as its place: the
    // page gets the rules, also for a text the product chooser writes in later.
    if ((strpos($content, 'data-pg-fit=') !== false) || (!$email && (strpos($content, 'default_full_description') !== false))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_fit.php');
        $content = pg_rich_text_fit_page($content, $email);
    }

    // The regions are filled in: the cookie notice is drawn, and what waits
    // for an answer in any of them is held (pg_consent_inject() above).
    $content = pg_consent_finish($content);

    return $content;
}