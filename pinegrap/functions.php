<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The rest of this file moved to includes/fn/ on 2026-09-12: one module per
// subject, loaded here in a fixed order, every function exactly as it was. A
// 3 MB file could not be opened in an FTP editor, read in a diff, or uploaded
// without the site being down for the length of the upload; a module can.
//
// PG_FUNCTIONS_DIR is this directory - the software directory. In this file
// dirname(__FILE__) meant the same thing; in a module it would mean the
// module's own folder, so the modules say PG_FUNCTIONS_DIR wherever the code
// used to say dirname(__FILE__) or __DIR__. New code under includes/fn/ does
// the same.
//
// Order matters only for what is not a function: core.php carries the
// array_key_last() polyfill, mail.php the PHPMailer includes and its two
// "use" aliases (file-scoped, so they no longer reach the rest of the code),
// tour.php its version constant, content.php the image id list.
if (!defined('PG_FUNCTIONS_DIR')) {
    define('PG_FUNCTIONS_DIR', dirname(__FILE__));
}
// A file that is missing or cut ends the request: a 503 page instead of an
// empty 500. The error is taken before another function's silenced one takes
// its place, and answered after what logs it.
register_shutdown_function(function () {
    if (is_array($error = error_get_last()) && ($error['type'] & (E_ERROR | E_PARSE | E_COMPILE_ERROR))) {
        register_shutdown_function(function () use ($error) {
            if (@include_once(PG_FUNCTIONS_DIR . '/includes/files_incomplete.php')) {
                pg_files_incomplete_answer($error);
            }
        });
    }
});
// A PHP setting and the time limit, where the host disabled the function, and
// what the bundled libraries call without asking.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ini_set.php');
// A shown error would send the path and the headers before that page.
$pg_display_errors = pg_ini_set('display_errors', '0');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/library_functions.php');
// The sign-in primitives (token verify / revoke, user row load) are shared
// with get_file.php, which never loads this file - see the header of:
require_once(PG_FUNCTIONS_DIR . '/includes/authentication.php');
// The rules that belong in the web root's web.config / .htaccess. Shared with
// install/index.php, which requires this file: the installer writes them and
// the System Status check looks for them, from one list.
require_once(PG_FUNCTIONS_DIR . '/includes/server_config.php');
// The image engine and its responsive derivatives. Shared with get_file.php,
// which makes a derivative on the first request for it.
require_once(PG_FUNCTIONS_DIR . '/includes/image_engine.php');
// Byte ranges (206 Partial Content). Shared with get_file.php, which answers
// a media player's Range request with them.
require_once(PG_FUNCTIONS_DIR . '/includes/http_range.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/core.php');
// The forwarded-scheme parser and the peer trust check. Shared with
// get_file.php and the router's page cache module, which load it alone.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/request_scheme.php');
// The return address of the sign-in links. Shared with router.php, which loads
// it alone.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/lang.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/software_languages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/lang_pack.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mfa.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/encryption_key.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/reseal.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/qr.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/featured_new_items.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attributes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_several.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_several_options.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/measure_units.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/link_resolve.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_crawlers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/meta_tags.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_letters.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/country_states.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/content.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/editor.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_transport.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contacts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_templates_custom.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_shop.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_likeness.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_migration.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_themes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_variables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_style_guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_previews.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_theme_vars.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_messages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/markdown.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_datetime.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_time_sql.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widget_load.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widget_helpers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_conditions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_finish.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_facts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_audience.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_attrs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_parts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_parts_anywhere.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_fill.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_entity_fields.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_lists.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_lists_product.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_lists_menu.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_lists_tree.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_lists_calendar.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_lists_paging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_lists_data.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/kb_votes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_next_page.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shop_switch.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/google_reviews.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_preview_as.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_preview_render.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_placement.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_row_fit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/custom_form_kind.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_date_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_account.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_option_names.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_video_update.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/custom_form_steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/custom_form_outputs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/signature.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_open.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_copy_gate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/explorer_side.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cron.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/job_parts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/currency_rates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/markets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tour.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/output.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/panel_favicon.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/asset_lists.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/look_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/save_bar.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_period.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/dashboard.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/system_status.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/image.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/photo_location.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_focus.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_load.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/doc_head.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/svg_sanitize.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/update.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/vendor_api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/events.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/automation_flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/data_tables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/workspace_mail_gate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/office_load.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/note_docx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/xlsx_write.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sheet_read.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sheet_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/translate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/text_direction.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/lang_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/lead_journey_store.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/lead_journey_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/lead_touch.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/lead_score.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/lead_tell.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_comments.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_events.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_approval.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_verdicts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/security_scan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/security_scan_content.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/security_scan_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/security_scan_accounts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/security_scan_section.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_review_mails.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/system_info.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/development_mode.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_quota.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legal_documents.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/geo.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/language_redirect.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_queue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_bounces.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_webhook.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_bounce_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_excel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_parse.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_html.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_pass.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_designs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_designs_ready.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_design_copies.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_test_send.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/errors.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/js_errors.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_auto.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_cloud.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_restore.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_gate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/connect.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/unsplash.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cloudflare_connection.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cloudflare_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/github_links.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/object_storage.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/object_storage_health.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_storage.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/signin.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/carrier_api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/charges_untaxed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/country_words.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/carrier_labels.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_labels.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_merge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_rtl.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/payments.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/offline_payment_offer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal_ask.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal_settle.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscriptions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_vat.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_own_currency.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_customer_price.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_payments.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_payment_step.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_mails.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_list_filters.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_card_move.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_card_account.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_skip.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_folder_access.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscriptions_account.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscriptions_operator.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_address_account.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_address_shop.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/innodb.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/db_maintenance.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_retention.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_texts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_partitions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_ip.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_figures.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ops_alerts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sales_watch.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sales_watch_returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/notify_channels.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/waf_notice.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/waf_rescue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/price_history.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_revisions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_schedule.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_base_version.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/collections.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_revisions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_content.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_new.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_site_link.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/reviews.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/comments.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_likes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_likes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_own.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_announce.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_mail_subject.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/data_site.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/data_site_tab.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_questions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/wishlist.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_notify.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_holds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ad_conversions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ad_click_ids.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ad_conversions_log.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/courses.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundles.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_lookup.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_tower.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_tower_passes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_tower_tell.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_scorecard.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_label_chooser.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_mode.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_later.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/feature_pages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_frame.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_kit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_feeds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/merchant_center.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/merchant_center_push.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_write.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/voice_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_prompts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_messages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_messages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_codes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cash_on_delivery.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mailchimp_key.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_autocomplete.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/place_map.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/places.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_lengths.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/captcha.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shop_country.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_period.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_pieces.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_order_switches.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/short_link_redirects.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_old_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_old_file.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/not_found_log.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search_stats.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/auto_dialog_counts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_visibility.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search_tuning.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/unspaced_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_vitals.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_clicks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_review.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_push.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_push_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/experiments.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/experiments_sheet.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_bundles.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_bundles_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_bundles_again.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_versions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/experiments_results.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_insights.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_periods.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_unasked.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/audit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_number_since.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/audit_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_subscription.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_proof.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/passkeys.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_status.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_auto_receipt.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_recovery.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_recovery_figures.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_recovery_weak.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_quotes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/parasut_sheet.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ready_reports.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_inventory.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_connections.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/google_cloud.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/report_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_summary_sheet.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_icon.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/speculation.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_customs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/unit_price.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_day_added.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shop_pictures.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/audiences.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/audience_doors.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_rhythm_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_rhythm.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_rhythm_pass.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_rhythm_tell.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_rhythm_link.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_link_owner.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_reorder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bookings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_messages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_mail_profiles.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_manage.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_deposits.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_deposit_pay.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_retention.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_links.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_link_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/walk_in_queue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/walk_in_queue_store.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/walk_in_queue_places.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/walk_in_queue_screens.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/walk_in_queue_connection.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/walk_in_queue_tickets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/walk_in_queue_desk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/walk_in_queue_arrivals.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_points.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_refunds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_staff.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_account.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_mails.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_events.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/referral.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/referral_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/feedback.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/feedback_sends.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/feedback_followup.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_copy.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_members.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_change.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_group_pictures.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/text_search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tree_search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/graph_canvas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/health_gauge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_zones.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_regions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_currencies.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_lookups.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_profiles.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_writes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/reservation_spots.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_methods.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/vat_check.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/vat_checkout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_exemption.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_eu_rates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_inside.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_tax_inside.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_note.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_oss_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_locations.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_sales.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_web.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_line_cancel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_pickup.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_location_screens.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_bins.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/auto_dialogs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/common_regions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_picker_search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_label_rates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/guarded_frame.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/quiet_hours.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_status.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_review.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_shifts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_programmes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_events.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_programs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_journey.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_journey_site.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_journey_path.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_summary.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/component_overrides.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ws_file_groups.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ws_task_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ws_task_bin.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/panel_entry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/donation_amount.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/print_paper.php');
if ($pg_display_errors !== false) {
    pg_ini_set('display_errors', $pg_display_errors);
}
