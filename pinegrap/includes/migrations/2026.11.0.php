<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Schema step for version 2026.11.0. Loaded by includes/migrations/runner.php when an
// installation is behind this version; never requested on its own. The function
// must be safe to run twice: every ADD / CREATE asks first and skips what exists.
if (!defined('INSTALL_OR_UPDATE')) {
	exit;
}

// 2026.11.0 - the release that follows 2026.4.10, the first calendar-versioned
// number (docs/memory/release/version-numbering.md).
//
// One entry point, one step per subsystem, called in the order the work was
// done. The numbers in the comments are labels only (general work 11.0.1-11.0.57,
// then from 11.0.120, above every area range; ERP 11.0.58-11.0.69 and from
// 11.0.90, API 11.0.70-11.0.79, the workspace 11.0.80-11.0.89 and
// 11.0.110-11.0.119); the order of the calls is what runs.
function upgrade_to_2026_11_0() {

	upgrade_2026_11_0_legal_documents();        // 11.0.1
	upgrade_2026_11_0_price_history();          // 11.0.2
	upgrade_2026_11_0_meta_tags();              // 11.0.3
	upgrade_2026_11_0_product_feeds();          // 11.0.4
	upgrade_2026_11_0_ops_alerts();             // 11.0.5
	upgrade_2026_11_0_update_backup();          // 11.0.6
	upgrade_2026_11_0_maintenance_mode();       // 11.0.7
	upgrade_2026_11_0_shared_component_content(); // 11.0.8
	upgrade_2026_11_0_image_delivery();         // 11.0.9
	upgrade_2026_11_0_sms_outbox();             // 11.0.10
	upgrade_2026_11_0_shipments();              // 11.0.20
	upgrade_2026_11_0_order_returns();          // 11.0.11
	upgrade_2026_11_0_return_reminders();       // 11.0.25
	upgrade_2026_11_0_short_link_redirects();   // 11.0.12
	upgrade_2026_11_0_page_revisions();         // 11.0.15
	upgrade_2026_11_0_page_schedule();          // 11.0.17
	upgrade_2026_11_0_ai_crawlers();            // 11.0.21
	upgrade_2026_11_0_privacy_logs();           // 11.0.16
	upgrade_2026_11_0_page_canonical_robots();  // 11.0.22
	upgrade_2026_11_0_ai_fields();              // 11.0.23
	upgrade_2026_11_0_erp_auto_invoice();       // 11.0.58
	upgrade_2026_11_0_conversion_pack();        // 11.0.14
	upgrade_2026_11_0_erp_order_item_tax_rate(); // 11.0.59
	upgrade_2026_11_0_stripe_payment_intents(); // 11.0.24
	upgrade_2026_11_0_passkeys();               // 11.0.13
	upgrade_2026_11_0_not_found_log();          // 11.0.30
	upgrade_2026_11_0_erp_invoice_recurring_day(); // 11.0.60
	upgrade_2026_11_0_form_field_translate();   // 11.0.26
	upgrade_2026_11_0_form_protection();        // 11.0.28
	upgrade_2026_11_0_form_double_opt_in();     // 11.0.27
	upgrade_2026_11_0_page_cache_generation();  // 11.0.29
	upgrade_2026_11_0_theme_light_selector();   // 11.0.32
	upgrade_2026_11_0_comment_replies();        // 11.0.31
	upgrade_2026_11_0_workspace_channel_icon(); // 11.0.81
	upgrade_2026_11_0_workspace_flows();        // 11.0.80
	upgrade_2026_11_0_workspace_flow_shares(); // 11.0.83
	upgrade_2026_11_0_comment_record_counts();  // 11.0.33
	upgrade_2026_11_0_order_return_refund();    // 11.0.34
	upgrade_2026_11_0_prototype_links();        // 11.0.35
	upgrade_2026_11_0_comment_author_index();   // 11.0.36
	upgrade_2026_11_0_workspace_note_revision(); // 11.0.84
	upgrade_2026_11_0_workspace_note_deletions(); // 11.0.85
	upgrade_2026_11_0_workspace_note_sources(); // 11.0.86
	upgrade_2026_11_0_workspace_app_commands(); // 11.0.87
	upgrade_2026_11_0_marketplace_columns();    // 11.0.37
	upgrade_2026_11_0_audit_feed_tokens();      // 11.0.38
	upgrade_2026_11_0_erp_efatura_threshold();  // 11.0.61
	upgrade_2026_11_0_contact_iys_status();     // 11.0.39
	upgrade_2026_11_0_marketplace_remote_products(); // 11.0.40
	upgrade_2026_11_0_passkey_signin();        // 11.0.41
	upgrade_2026_11_0_delivered_campaigns();    // 11.0.42
	upgrade_2026_11_0_collections();            // 11.0.43
	upgrade_2026_11_0_marketplace_map_code_bin(); // 11.0.44
	upgrade_2026_11_0_shipment_lookup();        // 11.0.45
	upgrade_2026_11_0_session_passkey();        // 11.0.46
	upgrade_2026_11_0_audit_retention();        // 11.0.47
	upgrade_2026_11_0_kvkk_notice();            // 11.0.48
	upgrade_2026_11_0_reference_price_rule();   // 11.0.49
	upgrade_2026_11_0_paypal_checkout();        // 11.0.50
	upgrade_2026_11_0_max_image_preview();      // 11.0.51
	upgrade_2026_11_0_main_host_redirect();     // 11.0.52
	upgrade_2026_11_0_blogposting_author();     // 11.0.53
	upgrade_2026_11_0_record_schema_type();     // 11.0.55
	upgrade_2026_11_0_workspace_scheduled_anchor(); // 11.0.88
	upgrade_2026_11_0_api_device_pairings();    // 11.0.70
	upgrade_2026_11_0_product_bundles();        // 11.0.54
	upgrade_2026_11_0_workspace_voice();        // 11.0.89
	upgrade_2026_11_0_workspace_mail();          // 11.0.82
	upgrade_2026_11_0_workspace_wtables();      // 11.0.110
	upgrade_2026_11_0_workspace_mcp_preamble(); // 11.0.111
	upgrade_2026_11_0_card_security_codes();   // 11.0.56
	upgrade_2026_11_0_ai_prompt_version();      // 11.0.112
	upgrade_2026_11_0_review_photos();          // 11.0.57
	upgrade_2026_11_0_record_share_image_field(); // 11.0.18
	upgrade_2026_11_0_workspace_thread_follow(); // 11.0.113
	upgrade_2026_11_0_workspace_saved_replies(); // 11.0.114
	upgrade_2026_11_0_order_checkout_page();    // 11.0.120
	upgrade_2026_11_0_order_legal_acceptance(); // 11.0.121
	upgrade_2026_11_0_paytr();                  // 11.0.122
	upgrade_2026_11_0_record_revisions();       // 11.0.123
	upgrade_2026_11_0_cart_quotes();            // 11.0.124
	upgrade_2026_11_0_shipment_labels();        // 11.0.125
	upgrade_2026_11_0_workspace_flow_templates(); // 11.0.115
	upgrade_2026_11_0_workspace_ref_sources();  // 11.0.116
	upgrade_2026_11_0_shipment_label_returns(); // 11.0.126
	upgrade_2026_11_0_speculation_prefetch();   // 11.0.127
	upgrade_2026_11_0_subscriptions();          // 11.0.128
	upgrade_2026_11_0_workspace_personal_ical(); // 11.0.117
	upgrade_2026_11_0_subscription_campaigns(); // 11.0.129
	upgrade_2026_11_0_product_customs();       // 11.0.130
	upgrade_2026_11_0_shipment_label_pickup(); // 11.0.131
	upgrade_2026_11_0_subscription_price_notice(); // 11.0.132
	upgrade_2026_11_0_workspace_visit_contact(); // 11.0.118
	upgrade_2026_11_0_starter_addthis();        // 11.0.133
	upgrade_2026_11_0_tr_district_plate();      // 11.0.134
	upgrade_2026_11_0_erp_auto_invoice_marketplace(); // 11.0.62
	upgrade_2026_11_0_erp_quote_templates();    // 11.0.63
	upgrade_2026_11_0_erp_quote_links();        // 11.0.64
	upgrade_2026_11_0_erp_invoice_public_link(); // 11.0.65
	upgrade_2026_11_0_form_field_rules();       // 11.0.135
	upgrade_2026_11_0_contact_iys_sms_status(); // 11.0.136
	upgrade_2026_11_0_sms_campaigns();           // 11.0.137
	upgrade_2026_11_0_n11_old_address_order(); // 11.0.138
	upgrade_2026_11_0_commission_cancel_marker(); // 11.0.139
	upgrade_2026_11_0_file_versions();           // 11.0.140
	upgrade_2026_11_0_form_field_product_group(); // 11.0.141
	upgrade_2026_11_0_image_upload_cap();        // 11.0.142
	upgrade_2026_11_0_dashboard_layout();        // 11.0.143
	upgrade_2026_11_0_ws_file_edit_redacted();   // 11.0.144
	upgrade_2026_11_0_claude_daily_summary();    // 11.0.145
	upgrade_2026_11_0_mail_bounces();            // 11.0.146
	upgrade_2026_11_0_site_search_daily();      // 11.0.147
	upgrade_2026_11_0_product_questions();       // 11.0.148
	upgrade_2026_11_0_page_vitals_hourly();      // 11.0.149
	upgrade_2026_11_0_ai_fetch_daily();          // 11.0.150
	upgrade_2026_11_0_product_preorder();        // 11.0.151
	upgrade_2026_11_0_file_storage();            // 11.0.152
	upgrade_2026_11_0_page_experiments();        // 11.0.153
	upgrade_2026_11_0_contact_group_rules();     // 11.0.155
	upgrade_2026_11_0_imports();                 // 11.0.156
	upgrade_2026_11_0_bookings();                // 11.0.157
	upgrade_2026_11_0_form_fee();                // 11.0.158
	upgrade_2026_11_0_store_credit();            // 11.0.159
	upgrade_2026_11_0_referral_credit();         // 11.0.245
	upgrade_2026_11_0_user_disabled();           // 11.0.160
	upgrade_2026_11_0_booking_campaigns();       // 11.0.161
	upgrade_2026_11_0_stock_locations();         // 11.0.162
	upgrade_2026_11_0_activitypub();             // 11.0.163
	upgrade_2026_11_0_form_list_view_address();  // 11.0.164
	upgrade_2026_11_0_order_vat_id();            // 11.0.165
	upgrade_2026_11_0_search_engines();          // 11.0.166
	upgrade_2026_11_0_ap_reactions();            // 11.0.167
	upgrade_2026_11_0_return_updated_at();       // 11.0.168
	upgrade_2026_11_0_booking_deposit();         // 11.0.169
	upgrade_2026_11_0_contact_group_joined_campaigns(); // 11.0.170
	upgrade_2026_11_0_credit_campaigns();         // 11.0.171
	upgrade_2026_11_0_api_device_access_scopes(); // 11.0.71
	upgrade_2026_11_0_workspace_note_groups();   // 11.0.119
	upgrade_2026_11_0_ws_agents();               // 11.0.172
	upgrade_2026_11_0_ws_channel_memory();       // 11.0.173
	upgrade_2026_11_0_ws_agent_undo();           // 11.0.174
	upgrade_2026_11_0_ws_channel_links();        // 11.0.175
	upgrade_2026_11_0_bundle_backorder();        // 11.0.176
	upgrade_2026_11_0_shipping_method_label_link(); // 11.0.177
	upgrade_2026_11_0_ws_wtable_bin();           // 11.0.178
	upgrade_2026_11_0_ws_team_replies();         // 11.0.179
	upgrade_2026_11_0_ws_agent_channel();        // 11.0.180
	upgrade_2026_11_0_ws_ai_tokens();            // 11.0.181
	upgrade_2026_11_0_ws_agent_token_limit();     // 11.0.182
	upgrade_2026_11_0_ws_wtable_numbers();       // 11.0.183
	upgrade_2026_11_0_ws_agent_sessions();       // 11.0.184
	upgrade_2026_11_0_ws_mail_send();            // 11.0.185
	upgrade_2026_11_0_design_color_mode();       // 11.0.186
	upgrade_2026_11_0_legacy_design_key();       // 11.0.187
	upgrade_2026_11_0_ws_mail_html();            // 11.0.188
	upgrade_2026_11_0_ws_agent_seen();           // 11.0.189
	upgrade_2026_11_0_ws_canvas_tables();        // 11.0.190
	upgrade_2026_11_0_ws_wtable_channel();       // 11.0.191
	upgrade_2026_11_0_ws_edit_hold();            // 11.0.192
	upgrade_2026_11_0_ws_canvas_consents();      // 11.0.193
	upgrade_2026_11_0_ws_canvas_parts();         // 11.0.194
	upgrade_2026_11_0_ws_agent_profile();        // 11.0.195
	upgrade_2026_11_0_whatsapp_outbox();         // 11.0.196
	upgrade_2026_11_0_whatsapp_templates();      // 11.0.197
	upgrade_2026_11_0_whatsapp_inbox();          // 11.0.198
	upgrade_2026_11_0_ws_mail_phone();           // 11.0.199
	upgrade_2026_11_0_ws_mail_sent_folder();     // 11.0.200
	upgrade_2026_11_0_ws_personal_plans();       // 11.0.201
	upgrade_2026_11_0_ws_mail_blocks();          // 11.0.202
	upgrade_2026_11_0_ws_mail_own_signature();   // 11.0.203
	upgrade_2026_11_0_ws_mail_invitation();      // 11.0.204
	upgrade_2026_11_0_ws_mail_draft_files();     // 11.0.205
	upgrade_2026_11_0_campaign_profile_flows();  // 11.0.206
	upgrade_2026_11_0_ws_mail_send_later();      // 11.0.207
	upgrade_2026_11_0_ws_roadmap_templates();    // 11.0.208
	upgrade_2026_11_0_ws_approval_agents();      // 11.0.210
	upgrade_2026_11_0_ws_personal_plan_repeat(); // 11.0.209
	upgrade_2026_11_0_ws_mail_away();            // 11.0.211
	upgrade_2026_11_0_ws_mail_reminders();       // 11.0.212
	upgrade_2026_11_0_ws_poll_parts();           // 11.0.213
	upgrade_2026_11_0_ws_poll_agent_question();  // 11.0.214
	upgrade_2026_11_0_push_provider();           // 11.0.215
	upgrade_2026_11_0_cart_recovery_touch();     // 11.0.216
	upgrade_2026_11_0_ws_agent_duty();           // 11.0.217
	upgrade_2026_11_0_ws_agent_feedback();       // 11.0.218
	upgrade_2026_11_0_ws_quiet_hours();          // 11.0.219
	upgrade_2026_11_0_ws_link_previews();        // 11.0.220
	upgrade_2026_11_0_auto_dialog_open();        // 11.0.221
	upgrade_2026_11_0_ws_highlights();           // 11.0.222
	upgrade_2026_11_0_auto_dialog_daily();       // 11.0.223
	upgrade_2026_11_0_page_click_daily();        // 11.0.224
	upgrade_2026_11_0_prototype_comments();      // 11.0.225
	upgrade_2026_11_0_courses();                 // 11.0.234
	upgrade_2026_11_0_content_review();          // 11.0.226
	upgrade_2026_11_0_erp_price_account();       // 11.0.235
	upgrade_2026_11_0_site_push();               // 11.0.227
	upgrade_2026_11_0_page_bundle();             // 11.0.228
	upgrade_2026_11_0_site_push_watch();         // 11.0.229
	upgrade_2026_11_0_ws_meeting_url();          // 11.0.232
	upgrade_2026_11_0_file_translation();        // 11.0.231
	upgrade_2026_11_0_ws_memory_project();       // 11.0.236
	upgrade_2026_11_0_whatsapp_inbox_read_drop(); // 11.0.237
	upgrade_2026_11_0_ws_saved_replies_cleanup(); // 11.0.238
	upgrade_2026_11_0_ws_mail_menu_pin();         // 11.0.239
	upgrade_2026_11_0_ws_task_app();             // 11.0.230
	upgrade_2026_11_0_ai_connections();          // 11.0.240
	upgrade_2026_11_0_ai_connections_voice();    // 11.0.241
	upgrade_2026_11_0_auto_dialog_content();     // 11.0.242
	upgrade_2026_11_0_ws_calls();                // 11.0.243
	upgrade_2026_11_0_prototype_link_bundles();  // 11.0.244
	upgrade_2026_11_0_ws_app_command_args();     // 11.0.246
	upgrade_2026_11_0_ws_app_answers();          // 11.0.252
	upgrade_2026_11_0_event_tickets();           // 11.0.247
	upgrade_2026_11_0_event_waiting_list();      // 11.0.248
	upgrade_2026_11_0_erp_stock_days();          // 11.0.249
	upgrade_2026_11_0_erp_order_profit();        // 11.0.250
	upgrade_2026_11_0_erp_stock_plan();          // 11.0.251
	upgrade_2026_11_0_stock_holds();             // 11.0.253
	upgrade_2026_11_0_ad_conversion_events();    // 11.0.254
	upgrade_2026_11_0_supplier_feeds();          // 11.0.255
	upgrade_2026_11_0_marketplace_pricing();     // 11.0.256
	upgrade_2026_11_0_ws_note_app();             // 11.0.257
	upgrade_2026_11_0_application_review();      // 11.0.258
	upgrade_2026_11_0_shipment_problems();       // 11.0.259
	upgrade_2026_11_0_privacy_requests();        // 11.0.260
	upgrade_2026_11_0_marketplace_step_unit();   // 11.0.261
	upgrade_2026_11_0_customer_rhythm();         // 11.0.262
	upgrade_2026_11_0_feedback_surveys();        // 11.0.263
	upgrade_2026_11_0_pick_pack();               // 11.0.264
	upgrade_2026_11_0_lead_journey();            // 11.0.265
	upgrade_2026_11_0_walk_in_queue();           // 11.0.266
	upgrade_2026_11_0_event_ticket_checkins();   // 11.0.267
	upgrade_2026_11_0_stock_taken();             // 11.0.268
	upgrade_2026_11_0_starter_twitter();         // 11.0.269
	upgrade_2026_11_0_volunteer_shifts();        // 11.0.270
	upgrade_2026_11_0_kvkk_switch();             // 11.0.271
	upgrade_2026_11_0_order_cost_supplier();     // 11.0.272
	upgrade_2026_11_0_ws_note_channel();         // 11.0.273
	upgrade_2026_11_0_launch_summary_lines();    // 11.0.274
	upgrade_2026_11_0_ws_share_links();          // 11.0.275
	upgrade_2026_11_0_prototype_approval();      // 11.0.276
	upgrade_2026_11_0_security_finding();        // 11.0.277
	upgrade_2026_11_0_launch_summary_answer_kind(); // 11.0.278
	upgrade_2026_11_0_form_old_address();        // 11.0.279
	upgrade_2026_11_0_ws_agent_context_size();   // 11.0.280
	upgrade_2026_11_0_software_language_codes(); // 11.0.281
	upgrade_2026_11_0_import_site_builder_kinds(); // 11.0.282
	upgrade_2026_11_0_order_charged_currency();  // 11.0.283
	upgrade_2026_11_0_accounting_sync();         // 11.0.284
	upgrade_2026_11_0_product_tax_class();       // 11.0.285
	upgrade_2026_11_0_markets();                 // 11.0.286
	upgrade_2026_11_0_order_item_tax_country();  // 11.0.287
	upgrade_2026_11_0_ws_mail_priority_source(); // 11.0.288
	upgrade_2026_11_0_kb_votes();                // 11.0.289
	upgrade_2026_11_0_ws_person_status();        // 11.0.290
	upgrade_2026_11_0_ws_file_group();           // 11.0.291
	upgrade_2026_11_0_market_prices();           // 11.0.292
	upgrade_2026_11_0_ws_inbox_bell_deleted();   // 11.0.293
	upgrade_2026_11_0_ws_direct_kind();          // 11.0.294
	upgrade_2026_11_0_app_mail_send();           // 11.0.295
	upgrade_2026_11_0_prototype_link_pages();    // 11.0.296
	upgrade_2026_11_0_ws_direct_chat_move();     // 11.0.297
	upgrade_2026_11_0_metric_units();            // 11.0.298
	upgrade_2026_11_0_stock_returned();          // 11.0.299
	upgrade_2026_11_0_rss_field_content();       // 11.0.300
	upgrade_2026_11_0_zones_whole_country();     // 11.0.301
	upgrade_2026_11_0_ws_assist_jobs();          // 11.0.302
	upgrade_2026_11_0_ws_channel_stages();       // 11.0.303
	upgrade_2026_11_0_ws_task_labels();          // 11.0.309
	upgrade_2026_11_0_ws_task_cover();           // 11.0.310
	upgrade_2026_11_0_ws_task_parent();          // 11.0.306
	upgrade_2026_11_0_seo_record();              // 11.0.311
	upgrade_2026_11_0_form_awaits_reply();       // 11.0.312
	upgrade_2026_11_0_order_item_preorder();     // 11.0.313
	upgrade_2026_11_0_ws_wtable_card();          // 11.0.314
	upgrade_2026_11_0_ws_assist_applied_kind(); // 11.0.315
	upgrade_2026_11_0_erp_rate_decimals();       // 11.0.316
	upgrade_2026_11_0_ws_task_fields();          // 11.0.317
	upgrade_2026_11_0_erp_stock_count_scan_stock(); // 11.0.66
	upgrade_2026_11_0_ws_share_links_board();    // 11.0.318
	upgrade_2026_11_0_ws_convert_refused();      // 11.0.319
	upgrade_2026_11_0_page_item_translations(); // 11.0.320
	upgrade_2026_11_0_pi_php_removed();       // 11.0.321
	upgrade_2026_11_0_gift_card_campaign();      // 11.0.322
	upgrade_2026_11_0_user_email_verified();     // 11.0.324
	upgrade_2026_11_0_ws_assistant_talk();       // 11.0.323
	upgrade_2026_11_0_order_gift_card_short();   // 11.0.325
	upgrade_2026_11_0_ws_talk_compact_after();   // 11.0.326
	upgrade_2026_11_0_ws_ai_tokens_cached();     // 11.0.327
	upgrade_2026_11_0_ws_flow_variables();       // 11.0.328
	upgrade_2026_11_0_volunteer_doc_seen_drop(); // 11.0.329
	upgrade_2026_11_0_comment_likes();           // 11.0.330
	upgrade_2026_11_0_ws_wtable_site_access(); // 11.0.331
	upgrade_2026_11_0_ws_channel_owner_gone();   // 11.0.332
	upgrade_2026_11_0_currency_rate_decimals(); // 11.0.333
	upgrade_2026_11_0_bell_rows_record_gone();   // 11.0.334
	upgrade_2026_11_0_bell_rows_reference_gone(); // 11.0.335
	upgrade_2026_11_0_lead_repair();             // 11.0.336
	upgrade_2026_11_0_mp_category_attributes_read(); // 11.0.337
	upgrade_2026_11_0_ws_task_deleted_at();     // 11.0.338
	upgrade_2026_11_0_ws_board_card_order();    // 11.0.339
	upgrade_2026_11_0_block_rule_fixes();       // 11.0.340
	upgrade_2026_11_0_perf_stats_key();         // 11.0.341
	upgrade_2026_11_0_screen_read_indexes();    // 11.0.342
	upgrade_2026_11_0_block_rule_fixes_earlier(); // 11.0.343
	upgrade_2026_11_0_erp_returns_index();      // 11.0.344
	upgrade_2026_11_0_user_number();            // 11.0.345
	upgrade_2026_11_0_address_line_widths();    // 11.0.346
	upgrade_2026_11_0_lost_product_groups();    // 11.0.347
	upgrade_2026_11_0_places_taken();           // 11.0.348
	upgrade_2026_11_0_block_rule_fixes_on_primary(); // 11.0.349
	upgrade_2026_11_0_wtable_row_flow();        // 11.0.350
	upgrade_2026_11_0_erp_waybill_ship_to();    // 11.0.351
	upgrade_2026_11_0_session_kind();           // 11.0.352
	upgrade_2026_11_0_campaign_start_index();   // 11.0.353
	upgrade_2026_11_0_contact_unasked();        // 11.0.354
	upgrade_2026_11_0_session_install();        // 11.0.355
	upgrade_2026_11_0_membership_activations(); // 11.0.356
	upgrade_2026_11_0_order_item_access();      // 11.0.357
	upgrade_2026_11_0_currency_keep_rate();     // 11.0.358
	upgrade_2026_11_0_product_preorder_limit(); // 11.0.359
	upgrade_2026_11_0_order_contact_index();    // 11.0.360
	upgrade_2026_11_0_erp_account_language();   // 11.0.361
	upgrade_2026_11_0_erp_payment_account_copy(); // 11.0.362
	upgrade_2026_11_0_erp_waybill_account_copy(); // 11.0.363
	upgrade_2026_11_0_product_created();        // 11.0.364
	upgrade_2026_11_0_product_access_when_paid(); // 11.0.365
	upgrade_2026_11_0_campaign_action_text();   // 11.0.366
	upgrade_2026_11_0_comment_announced();      // 11.0.367
	upgrade_2026_11_0_order_invoiced_outside(); // 11.0.368
	upgrade_2026_11_0_order_payment_driver();   // 11.0.369
	upgrade_2026_11_0_order_notes();            // 11.0.370
	upgrade_2026_11_0_form_old_file();          // 11.0.371
	upgrade_2026_11_0_order_report_levels();    // 11.0.372
	upgrade_2026_11_0_damaged_stock();          // 11.0.373
	upgrade_2026_11_0_form_list_view_fields();  // 11.0.374
	upgrade_2026_11_0_visitor_ip_match();       // 11.0.375
	upgrade_2026_11_0_stock_changed();          // 11.0.376
	upgrade_2026_11_0_subscription_address();   // 11.0.377
	upgrade_2026_11_0_attribute_several();      // 11.0.378
	upgrade_2026_11_0_order_item_access_gap();  // 11.0.379
	upgrade_2026_11_0_order_prices_with_tax();  // 11.0.380
	upgrade_2026_11_0_returns_choices();        // 11.0.381
	upgrade_2026_11_0_market_price_history();   // 11.0.382
	upgrade_2026_11_0_campaign_base_text();     // 11.0.383
	upgrade_2026_11_0_contact_tax_exemptions(); // 11.0.384
	upgrade_2026_11_0_consent_from_trail();     // 11.0.385
	upgrade_2026_11_0_named_taxes();            // 11.0.386
	upgrade_2026_11_0_order_item_proofs();      // 11.0.387
	upgrade_2026_11_0_index_of_shown_fields();  // 11.0.388
	upgrade_2026_11_0_address_columns_exact();  // 11.0.389
	upgrade_2026_11_0_form_gives_waiting();     // 11.0.390
	upgrade_2026_11_0_attribute_kinds();        // 11.0.391
	upgrade_2026_11_0_exact_columns_put_back(); // 11.0.392
	upgrade_2026_11_0_order_line_title();       // 11.0.393
	upgrade_2026_11_0_held_deposit();           // 11.0.394
	upgrade_2026_11_0_settlement_change_day();  // 11.0.395
	upgrade_2026_11_0_erp_receipt_numbers();    // 11.0.396
	upgrade_2026_11_0_erp_fine_prices();        // 11.0.397
	upgrade_2026_11_0_till_bank_codes();        // 11.0.398
	upgrade_2026_11_0_on_behalf();              // 11.0.399
	upgrade_2026_11_0_product_quantity_scope(); // 11.0.400
	upgrade_2026_11_0_event_ticket_kinds();     // 11.0.401
	upgrade_2026_11_0_order_withdrawals();      // 11.0.402
	upgrade_2026_11_0_email_confirmations();    // 11.0.403
	upgrade_2026_11_0_order_exchanges();        // 11.0.404
	upgrade_2026_11_0_order_key_code();         // 11.0.405
	upgrade_2026_11_0_forms_made_by_order();    // 11.0.406
	upgrade_2026_11_0_order_own_tax_number();   // 11.0.407
	upgrade_2026_11_0_invoice_tax_parts();      // 11.0.408
	upgrade_2026_11_0_ws_agent_hourly_max();    // 11.0.409
	upgrade_2026_11_0_order_line_tax_reason();  // 11.0.410
	upgrade_2026_11_0_refund_attempts();        // 11.0.411
	upgrade_2026_11_0_attribute_option_meaning(); // 11.0.412
	upgrade_2026_11_0_component_unit_price();   // 11.0.413
	upgrade_2026_11_0_return_item_parts();      // 11.0.414
	upgrade_2026_11_0_ws_time_rates();          // 11.0.415
	upgrade_2026_11_0_list_reader_indexes();    // 11.0.416
	upgrade_2026_11_0_opt_in_confirmation();    // 11.0.417
	upgrade_2026_11_0_contact_binding_text();   // 11.0.418
	upgrade_2026_11_0_conversation_parts();     // 11.0.419
	upgrade_2026_11_0_fediverse_addresses_exact(); // 11.0.420
	upgrade_2026_11_0_order_tax_number_fill();  // 11.0.421
	upgrade_2026_11_0_beta_shipping_mail_flow(); // 11.0.422
	upgrade_2026_11_0_erp_account_copy_fill();  // 11.0.423
	upgrade_2026_11_0_detail_date_filter();     // 11.0.424
	upgrade_2026_11_0_booking_resources();      // 11.0.425
	upgrade_2026_11_0_file_version_artifact();  // 11.0.426
	upgrade_2026_11_0_ai_change_chains();       // 11.0.427
	upgrade_2026_11_0_delivered_told();         // 11.0.428
	upgrade_2026_11_0_product_pictures();       // 11.0.429
	upgrade_2026_11_0_order_staff_note();       // 11.0.430
	upgrade_2026_11_0_content_date_index();     // 11.0.431
	upgrade_2026_11_0_order_item_preorder_index(); // 11.0.432
	upgrade_2026_11_0_order_document_source();  // 11.0.433
	upgrade_2026_11_0_form_data_part();         // 11.0.434
	upgrade_2026_11_0_order_pack_parcels();     // 11.0.435
	upgrade_2026_11_0_standing_leaves();        // 11.0.436
	upgrade_2026_11_0_ws_memory_kinds();        // 11.0.437
	upgrade_2026_11_0_form_number_boxes();      // 11.0.438
	upgrade_2026_11_0_ws_poll_agent_votes();    // 11.0.439
	upgrade_2026_11_0_ws_task_note_via();       // 11.0.440
	upgrade_2026_11_0_return_average_before();  // 11.0.441
	upgrade_2026_11_0_booking_without_staff();  // 11.0.442
	upgrade_2026_11_0_ws_site_keepers();        // 11.0.443
	upgrade_2026_11_0_talks_of_gone_accounts();  // 11.0.444
	upgrade_2026_11_0_report_card_numbers();    // 11.0.445
	upgrade_2026_11_0_ws_claude_key_before();   // 11.0.446
	upgrade_2026_11_0_ws_profile_past();        // 11.0.447
	upgrade_2026_11_0_page_trouble_kinds();     // 11.0.448
	upgrade_2026_11_0_booking_service_place();  // 11.0.449
	upgrade_2026_11_0_record_likes();           // 11.0.450
	upgrade_2026_11_0_ws_site_keeper_wakes();   // 11.0.451
	upgrade_2026_11_0_erp_makes();              // 11.0.452
	upgrade_2026_11_0_product_content();        // 11.0.453
	upgrade_2026_11_0_subscription_line();      // 11.0.454
	upgrade_2026_11_0_page_messages_redraw();   // 11.0.455
	upgrade_2026_11_0_erp_opening_lines();      // 11.0.456
	upgrade_2026_11_0_page_click_records();     // 11.0.458
	upgrade_2026_11_0_translation_attribution(); // 11.0.459
	upgrade_2026_11_0_waited_columns();         // 11.0.460
	upgrade_2026_11_0_order_amounts();          // 11.0.461
	upgrade_2026_11_0_subscription_link_room(); // 11.0.462
	upgrade_2026_11_0_order_return_period();    // 11.0.463
	upgrade_2026_11_0_contact_number();         // 11.0.464
	upgrade_2026_11_0_invoice_line_orders();    // 11.0.465
	upgrade_2026_11_0_order_opt_in();           // 11.0.466
	upgrade_2026_11_0_form_widget_fields();     // 11.0.467
	upgrade_2026_11_0_return_paid_units();      // 11.0.468
	upgrade_2026_11_0_campaign_profile_flows_more(); // 11.0.469
	upgrade_2026_11_0_subscription_events_order(); // 11.0.470
	upgrade_2026_11_0_ws_agents_deleted();      // 11.0.471
	upgrade_2026_11_0_ws_note_via();            // 11.0.472
	upgrade_2026_11_0_record_page_access();     // 11.0.473
	upgrade_2026_11_0_version_end();            // 11.0.457

}

// The pre-information form and the distance sales contract a customer accepts
// at checkout. The two templates and the switch live on the config row; every
// accepted copy is kept in order_documents exactly as it was shown, so a later
// template edit never changes what a customer agreed to.
function upgrade_2026_11_0_legal_documents() {

	install_add_column('config', 'ecommerce_legal_documents', "TINYINT(1) NOT NULL DEFAULT 0");
	install_add_column('config', 'ecommerce_preinfo_template', "TEXT NULL");
	install_add_column('config', 'ecommerce_contract_template', "TEXT NULL");

	install_create_table('order_documents', "CREATE TABLE order_documents (
		id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
		order_id            INT UNSIGNED NOT NULL DEFAULT 0,
		type                ENUM('preinfo','contract','kvkk') NOT NULL,
		html                MEDIUMTEXT NULL,
		accepted_at         INT UNSIGNED NULL DEFAULT NULL,
		ip                  VARCHAR(45) NOT NULL DEFAULT '',
		user_agent          VARCHAR(255) NOT NULL DEFAULT '',
		source              VARCHAR(16) NOT NULL DEFAULT '',
		created_at          INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_order_type (order_id, type)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('Checkout can show a pre-information form and a distance sales contract. They stay off until you switch them on under Legal Documents.'));

}

// Product price history (includes/fn/price_history.php).
//
// product_price_history keeps one row each time the price a product sells at
// changes: the product, the sales channel ('web' for products.price, the
// shop's own price), the price in minor units, the base currency it was in,
// when it changed and what changed it (initial, panel, import, api, offer,
// erp). The "price before the discount" is the lowest price of the 10 or 30
// days before a reduction, and this is what it is read from. Rows are
// appended and only removed with their product; KEY idx_product_channel_time
// serves both the newest row of a product (the recorder's comparison) and the
// rows of a period (the reference price). source is a VARCHAR rather than an
// ENUM: a label added later must not turn into '' on servers that have not
// run its step.
//
// products.compare_at_price (NULL: none) is the merchant's own "was" price for
// an article without an offer. It is added without copying the table where
// the server can do that, and copied otherwise: the catalogue is not a table
// that grows with visits, and a shop of a hundred thousand articles copies in
// seconds.
//
// The history starts with one 'initial' row per product: its price at the
// upgrade, stamped with the time of the upgrade (PHP's clock, which the
// recorder uses too). That is all that is known for certain; products.timestamp
// is not proof that the price stood still, since other edits move it too and
// an older writer may have changed the price without it. A product that
// already has a 'web' row is left alone, so a second run adds nothing.
function upgrade_2026_11_0_price_history() {

	install_create_table('product_price_history', "CREATE TABLE product_price_history (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		product_id  INT UNSIGNED NOT NULL DEFAULT 0,
		channel     VARCHAR(64) NOT NULL DEFAULT 'web',
		price       INT NOT NULL DEFAULT 0,
		currency    VARCHAR(3) NOT NULL DEFAULT '',
		changed_at  INT UNSIGNED NOT NULL DEFAULT 0,
		source      VARCHAR(16) NOT NULL DEFAULT '',
		PRIMARY KEY (id),
		KEY idx_product_channel_time (product_id, channel, changed_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	$columns = array(
		'compare_at_price' => "INT NULL DEFAULT NULL",
	);

	if (!install_add_columns_instant('products', $columns)) {

		foreach ($columns as $column => $definition) {

			install_add_column('products', $column, $definition);

		}

	}

	// The base currency, read the way init.php reads it, USD when none is
	// marked. Only capital letters reach the statement.
	$currency = (string) db_value("SELECT code FROM currencies WHERE base = '1' LIMIT 1");
	$currency = substr((string) preg_replace('/[^A-Z]/', '', strtoupper($currency)), 0, 3);

	if ($currency === '') {

		$currency = 'USD';

	}

	db("INSERT INTO product_price_history (product_id, channel, price, currency, changed_at, source)
		SELECT products.id, 'web', products.price, '" . $currency . "', '" . time() . "', 'initial'
		FROM products
		WHERE NOT EXISTS (
			SELECT 1
			FROM product_price_history AS history
			WHERE history.product_id = products.id AND history.channel = 'web'
		)");

	$started = max(0, (int) mysqli_affected_rows(db::$con));

	if ($started > 0) {

		install_ran('product_price_history: the current price of ' . $started . ' product(s) recorded as the start of their history');

	} else {

		install_skipped('product_price_history: every product already has a price history');

	}

	install_note(lang('Every change of a product\'s price is now kept with its date, starting from today\'s prices.'));

}

// Operations alerts (2026.11.0, 11.0.5; includes/fn/ops_alerts.php, the
// Alerts card under Site Settings, General).
//
// A failed or missing backup, a scheduled task that stopped, changed software
// files, a burst of PHP errors, low disk space, failing mail or webhooks and a
// certificate about to run out are told on the panel bell, by e-mail and on
// subscribed devices. On after the upgrade, both channels included, to the
// site's own address while no recipient is typed: the point is that nobody has
// to have thought of it. The four thresholds are per check, 0 switching that
// check off. The alerts themselves are notification rows (action 'ops'), so
// there is no table.
function upgrade_2026_11_0_ops_alerts() {

	install_add_column('config', 'ops_alerts', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 1");

	install_add_column('config', 'ops_alert_email', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 1");

	install_add_column('config', 'ops_alert_push', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 1");

	install_add_column('config', 'ops_alert_recipients', "TEXT NULL");

	install_add_column('config', 'ops_alert_error_rate', "INT UNSIGNED NOT NULL DEFAULT 50");

	install_add_column('config', 'ops_alert_disk_percent', "TINYINT UNSIGNED NOT NULL DEFAULT 10");

	install_add_column('config', 'ops_alert_mail_failures', "INT UNSIGNED NOT NULL DEFAULT 10");

	install_add_column('config', 'ops_alert_cert_days', "TINYINT UNSIGNED NOT NULL DEFAULT 14");

	install_note(lang('A failed backup, a stopped scheduled task, low disk space, failing e-mail and similar trouble are now told on the bell and by e-mail. You choose which under Alerts in Site Settings.'));

}

// The backup an update takes before it replaces the files (2026.11.0, 11.0.6;
// pg_update_backup_create() in includes/fn/update.php, the switch on the
// Update Channel card).
//
// On by default: the files the package replaces and the database go into
// data/backups/pre-update-<version>-<time>.zip, and Repair Software rolls the
// files back from it. Off is for a site too large to back up within one
// request; then the update replaces the files without a backup, as before.
function upgrade_2026_11_0_update_backup() {

	install_add_column('config', 'update_backup', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 1");

	install_note(lang('The files and the database are now backed up before every update, and Repair Software can put the files back.'));

}

// Maintenance mode (2026.11.0, 11.0.7; includes/fn/maintenance_mode.php, the
// Maintenance Mode card under Site Settings, General).
//
// Off: nothing changes for a site that never switches it on. While on, a
// visitor asking for a page gets a 503 with Retry-After until the optional end
// time (0 = none); signed-in managers and above, and the listed addresses,
// see the site.
function upgrade_2026_11_0_maintenance_mode() {

	install_add_column('config', 'maintenance_mode', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 0");

	install_add_column('config', 'maintenance_until', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_add_column('config', 'maintenance_allow_ips', "TEXT NULL");

	install_note(lang('You can show visitors a maintenance page while you and your team still see the site.'));

}

// Custom meta tags in the head (2026.11.0, 11.0.3; includes/fn/meta_tags.php,
// the Meta Tags groups of the visual designer's Settings).
//
// style.style_meta_tags holds the design's list, written on every page of the
// design; page.page_meta_tags a page's own, which wins over the design's for
// the same name. Both are JSON lists of name/content pairs, NULL or '' for
// none. The designer's design-wide list had no column before: what it showed
// was kept in the browser only and never reached the site.
//
// Added without copying the tables where the server can do that; they carry
// the page trees and the generated HTML, so a copy is slow on a big site.
function upgrade_2026_11_0_meta_tags() {

	$tables = array(
		'style' => array('style_meta_tags' => "TEXT NULL"),
		'page'  => array('page_meta_tags' => "TEXT NULL"),
	);

	foreach ($tables as $table => $columns) {

		if (!install_add_columns_instant($table, $columns)) {

			foreach ($columns as $column => $definition) {

				install_add_column($table, $column, $definition);

			}

		}

	}

	install_note('Visual designer: meta tags added under Settings, Design now reach every page of the design, and each page can have meta tags of its own under Settings, Page. A page tag replaces a design tag, and either replaces the Open Graph or Twitter tag of the same name the site writes itself.', 'work');

}

// Product feeds for shopping agents and Merchant Center (2026.11.0, 11.0.4;
// includes/fn/product_feeds.php, product_feed_job.php, feed.php).
//
// config.product_feeds is the setup as JSON: the seller fields and the groups
// left out, and per format (OpenAI JSONL, OpenAI CSV, Google TSV) whether it
// is on, its address token (a hash to find it, the token sealed with the
// site's key to show it again) and how its last build went. The feed files
// themselves are written to data/feeds/ by the daily job.
function upgrade_2026_11_0_product_feeds() {

	install_add_column('config', 'product_feeds', "TEXT NULL");

	install_note('Product feeds: the shop\'s products can be published as an OpenAI product feed (JSONL or CSV) and a Google Merchant Center file (TSV), rebuilt every day at a private address.', 'work');

}

// Shared components a content-level operator may edit, the visual designer's
// counterpart of a common region. content_editable opens a component's text,
// images and editable areas to managers and to the users granted it in
// users_shared_components_xref (the users_common_regions_xref model); every
// other component stays the designer's. A system widget never takes the flag.
// Both start empty: nothing changes until a designer opens a component.
function upgrade_2026_11_0_shared_component_content() {

	install_add_column('shared_components', 'content_editable', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 0");

	install_create_table('users_shared_components_xref', "CREATE TABLE users_shared_components_xref (
		user_id              INT UNSIGNED NOT NULL DEFAULT 0,
		shared_component_id  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (user_id, shared_component_id),
		KEY idx_shared_component (shared_component_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Visual designer: a shared component can now be opened to content editors. Managers edit every opened component, users the ones granted to them; until a designer opens one, nothing changes.', 'work');

}

// How the site's pictures are delivered (2026.11.0, 11.0.9;
// pg_image_delivery_settings() in includes/image_engine.php, the Image
// Optimization card under Site Settings, Features).
//
// image_derivative_formats is a bit set of the modern formats the responsive
// markup offers and get_file.php writes: 1 WebP, 2 AVIF. A number rather than
// a list of names because config takes no VARCHAR (the InnoDB row limit,
// tests/innodb_test.php). Both on by default, which is what the code did
// before there was a setting; a format this server cannot write stays off
// whatever the bit says. The two qualities are the encoder's 1-100 scale of
// each format; JPEG and PNG derivatives keep image_resize_quality (2026.4.4).
function upgrade_2026_11_0_image_delivery() {

	install_add_column('config', 'image_derivative_formats', "TINYINT UNSIGNED NOT NULL DEFAULT 3");

	install_add_column('config', 'image_quality_webp', "TINYINT UNSIGNED NOT NULL DEFAULT 80");

	install_add_column('config', 'image_quality_avif', "TINYINT UNSIGNED NOT NULL DEFAULT 50");

	install_note('Images: which modern formats (WebP, AVIF) pictures are offered in and the quality of each can be set under Site Settings, Features, Image Optimization, where Rebuild Page HTML also gives pages published before this version their responsive images without opening each one in the designer.', 'work');

}

// The queue of outgoing text messages (2026.11.0, 11.0.10; pg_sms_enqueue()
// and pg_sms_queue_run() in includes/fn/sms.php, the SMS tab of the mail
// queue screen).
//
// A request that wants an SMS writes a row here and the general job sends it,
// so no visitor waits on the provider. A row is sent again only when the
// provider's answer shows it never took the message (the driver's retry);
// after a timeout, a 5xx or a run that stopped halfway the provider may have
// it, the row becomes 'uncertain' and is not sent again by itself, since a
// text message sent twice cannot be taken back. status is a VARCHAR rather
// than an ENUM so a state added later (a delivery report) needs no step.
// expires_at (0: none) is the time after which a message is no longer worth
// sending, a sign-in code above all. reference names what a message is about
// ('order:438:received'); it is unique, so a writer that runs twice queues
// one message, and NULL for a message about nothing in particular.
// provider and provider_id say who took the message and under which id, for
// a delivery report or a question to the provider. InnoDB, so the claim
// (UPDATE ... WHERE status = 'queued') is a row lock.
function upgrade_2026_11_0_sms_outbox() {

	install_create_table('sms_outbox', "CREATE TABLE sms_outbox (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		send_after   INT UNSIGNED NOT NULL DEFAULT 0,
		expires_at   INT UNSIGNED NOT NULL DEFAULT 0,
		status       VARCHAR(16) NOT NULL DEFAULT 'queued',
		attempts     TINYINT UNSIGNED NOT NULL DEFAULT 0,
		last_error   VARCHAR(500) NOT NULL DEFAULT '',
		claimed_at   INT UNSIGNED NOT NULL DEFAULT 0,
		sent_at      INT UNSIGNED NOT NULL DEFAULT 0,
		kind         VARCHAR(16) NOT NULL DEFAULT '',
		recipient    VARCHAR(16) NOT NULL DEFAULT '',
		body         TEXT NOT NULL,
		reference    VARCHAR(64) NULL DEFAULT NULL,
		provider     VARCHAR(32) NOT NULL DEFAULT '',
		provider_id  VARCHAR(64) NOT NULL DEFAULT '',
		PRIMARY KEY (id),
		UNIQUE KEY uq_reference (reference),
		KEY idx_due (status, send_after),
		KEY idx_created (created_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('SMS: outgoing text messages wait in a queue that the scheduled general job sends, so no visitor waits on the SMS provider. The queue is on the SMS tab of the mail queue, under Settings, Jobs.', 'work');

}

// The shipment row (2026.11.0, 11.0.20; docs/memory/commerce/shipment-row-schema.md).
//
// shipping_tracking_numbers held one thing per parcel: its number. Which
// carrier took it, how far it has got, when it left and when it arrived were
// worked out again at every read, from the shipping method's code, the
// number's shape and the ship_tos dates - which checkout writes as estimates.
// The parcel row now carries them itself, so a status a carrier reports, a
// carrier a fulfilment system names and the day a number was recorded have a
// place to be written once and read back as they were.
//
//   carrier         a key of pg_shipping_carriers() ('yurtici', 'ups'...),
//                   '' when the carrier is still worked out from the method
//   tracking_url    the carrier's own page for this parcel when its API gives
//                   one; '' builds the address from the carrier's pattern
//   status          one of created, in_transit, out_for_delivery, delivered,
//                   returned, exception (values in code, not an ENUM: the
//                   list grows as carriers report more), status_at its time
//   shipped_at      when the parcel left, delivered_at when it arrived (unix
//                   times; the ship_tos dates stay the estimates they are)
//   created_at      when the row was written
//   source          who wrote it: panel, api, marketplace, carrier, csv
//   format_warning  1 when the number does not look like the carrier's
//                   (a warning only, it never blocks a save)
//
// The same number recorded twice for one address said nothing new, and the
// panel, the external API and the marketplace import each checked for it
// themselves before writing. The pair is unique from now on, so the check is
// the table's; rows that already repeat a pair are reduced to the first one
// written before the key is added, or the ALTER would be refused.
//
// shipped_at is filled from ship_tos.ship_date for the parcels that have a
// number, the way erp_order_shipment() reads it: only a date that is not in
// the future, because a date beyond today is checkout's estimate and not the
// day anything left. The remaining rows keep 0 and the write path fills them
// as they are touched.
//
// shipping_methods.carrier names the carrier a method ships with, so the
// method's code no longer has to spell it; '' keeps today's recognition.
// order_delivered joins the automatic e-mail actions for the campaign a
// parcel's arrival will start.
function upgrade_2026_11_0_shipments() {

	install_add_column('shipping_tracking_numbers', 'carrier', "VARCHAR(20) NOT NULL DEFAULT ''");

	install_add_column('shipping_tracking_numbers', 'tracking_url', "VARCHAR(500) NOT NULL DEFAULT ''");

	install_add_column('shipping_tracking_numbers', 'status', "VARCHAR(20) NOT NULL DEFAULT 'created'");

	install_add_column('shipping_tracking_numbers', 'status_at', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_add_column('shipping_tracking_numbers', 'shipped_at', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_add_column('shipping_tracking_numbers', 'delivered_at', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_add_column('shipping_tracking_numbers', 'created_at', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_add_column('shipping_tracking_numbers', 'source', "VARCHAR(16) NOT NULL DEFAULT 'panel'");

	install_add_column('shipping_tracking_numbers', 'format_warning', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 0");

	// Repeated pairs, the lowest id kept. Done before the key exists, and
	// safe to repeat: the second run finds nothing to join. The collation
	// decides what "the same number" is, so this removes exactly the rows the
	// unique key would refuse, no more.
	if (!install_index_exists('shipping_tracking_numbers', 'uk_parcel')) {

		db("DELETE repeated FROM shipping_tracking_numbers AS repeated
			INNER JOIN shipping_tracking_numbers AS kept
				ON (kept.ship_to_id = repeated.ship_to_id)
				AND (kept.number = repeated.number)
				AND (kept.id < repeated.id)");

	}

	install_add_index('shipping_tracking_numbers', 'uk_parcel', "UNIQUE KEY uk_parcel (ship_to_id, number)");

	upgrade_2026_11_0_shipped_days();

	install_add_column('shipping_methods', 'carrier', "VARCHAR(20) NOT NULL DEFAULT ''");

	// The enum is widened from what is there, never narrowed: reading it first
	// keeps any value a later release may have added.
	$action = install_column_info('email_campaign_profiles', 'action');

	// 11.0.366 made the column plain text, which takes every value.
	if (is_array($action) && upgrade_2026_11_0_action_is_enum($action) && (stripos((string) $action['Type'], "'order_delivered'") === false)) {

		preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", (string) $action['Type'], $matches);
		$values = array();

		foreach ($matches[1] as $value) {
			$values[] = "'" . $value . "'";
		}

		$values[] = "'order_delivered'";

		// The default is kept as it stands too, not rewritten from memory.
		$default = ((string) $action['Default'] !== '') ? (string) $action['Default'] : 'calendar_event_reserved';

		install_modify_column('email_campaign_profiles', 'action', "ENUM(" . implode(',', $values) . ") NOT NULL DEFAULT '" . $default . "'");

	}

	install_note(lang('Each tracking number of an order now keeps its carrier, its status and its dates.'));

}


// The day an old parcel left, as noon in the site's own time zone, the moment
// pg_shipment_day_time() writes for a day. The update screen runs without
// init.php, in the server's time zone: midnight there is the day before on a
// site west of the server, and every screen reads the column in the site's
// zone. The day is therefore counted from the date alone (719528 is
// TO_DAYS('1970-01-01')); an hour of daylight saving time leaves noon on its
// day, so the offset of this moment serves every row.
//
// Written where shipped_at is 0, so a run that was cut off continues where it
// stopped. An earlier build of this version wrote the server's midnight; such
// a row, which no save has touched since (created_at is 0), is put right too.
function upgrade_2026_11_0_shipped_days() {

	try {

		$zone = new DateTimeZone(trim((string) db_value("SELECT timezone FROM config")));

	} catch (Exception $exception) {

		// The site has no zone of its own and uses the server's.
		$zone = new DateTimeZone(date_default_timezone_get());

	}

	$now = time();
	$offset = $zone->getOffset(new DateTime('@' . $now));

	db("UPDATE shipping_tracking_numbers AS parcels
		INNER JOIN ship_tos ON (ship_tos.id = parcels.ship_to_id)
		SET parcels.shipped_at = LEAST((TO_DAYS(ship_tos.ship_date) - 719528) * 86400 + 43200 - (" . $offset . "), " . $now . ")
		WHERE ((parcels.shipped_at = 0)
				OR ((parcels.created_at = 0) AND (parcels.shipped_at = UNIX_TIMESTAMP(ship_tos.ship_date))))
			AND (TRIM(parcels.number) != '')
			AND (ship_tos.ship_date != '0000-00-00')
			AND (ship_tos.ship_date <= '" . gmdate('Y-m-d', $now + $offset) . "')");

}

// Customer returns (2026.11.0, 11.0.11; includes/fn/returns.php).
//
// order_returns is one request to send back goods of a completed order: the
// lines of one delivery (ship_to_id), why (reason, a code of
// pg_return_reasons(), and the customer's own words), and where it stands.
// status is a VARCHAR checked in code rather than an ENUM, so a status added
// later needs no step and an older server never turns one into ''. Each status
// reached has its own time, because the deadlines are read from them: the
// refund is due 14 days after the goods reached the carrier (shipped_at), or
// after they arrived (received_at). decision_note is what staff wrote when
// approving or rejecting, for the customer; carrier and carrier_code say which
// carrier the goods go back with and the code the customer gives it, and
// tracking_number is the parcel's. source says who asked (customer, panel,
// api) and requested_by / decided_by which person.
//
// order_return_items lists how many of each order line go back; one row per
// line and return (uq_return_item). What a line still has to give is its
// quantity less what the open returns hold, worked out from these rows.
//
// Both InnoDB: a request is written in one transaction, so a return without
// its lines is never left behind.
function upgrade_2026_11_0_order_returns() {

	// refund_due_notified_at and refund_overdue_notified_at: when each refund
	// reminder was given, 0 not yet. refund_amount (minor units), refund_method
	// (driver, manual, '' while nothing is known), refund_reference and
	// refund_unclear (1: the payment service gave no clear answer) keep the
	// refund. updated_at: the return's last change. withdrawal_id: the
	// statement of withdrawal the return was opened from, 0 for none.
	// exchange_order_id: the order that sends another variant instead, 0 none.
	install_create_table('order_returns', "CREATE TABLE order_returns (
		id                         INT UNSIGNED NOT NULL AUTO_INCREMENT,
		order_id                   INT UNSIGNED NOT NULL DEFAULT 0,
		ship_to_id                 INT UNSIGNED NOT NULL DEFAULT 0,
		status                     VARCHAR(16) NOT NULL DEFAULT 'requested',
		reason                     VARCHAR(32) NOT NULL DEFAULT '',
		customer_note              TEXT NULL,
		decision_note              TEXT NULL,
		carrier                    VARCHAR(32) NOT NULL DEFAULT '',
		carrier_code               VARCHAR(64) NOT NULL DEFAULT '',
		tracking_number            VARCHAR(100) NOT NULL DEFAULT '',
		source                     VARCHAR(16) NOT NULL DEFAULT '',
		requested_by               INT UNSIGNED NOT NULL DEFAULT 0,
		decided_by                 INT UNSIGNED NOT NULL DEFAULT 0,
		requested_at               INT UNSIGNED NOT NULL DEFAULT 0,
		decided_at                 INT UNSIGNED NOT NULL DEFAULT 0,
		shipped_at                 INT UNSIGNED NOT NULL DEFAULT 0,
		received_at                INT UNSIGNED NOT NULL DEFAULT 0,
		refunded_at                INT UNSIGNED NOT NULL DEFAULT 0,
		closed_at                  INT UNSIGNED NOT NULL DEFAULT 0,
		refund_due_notified_at     INT UNSIGNED NOT NULL DEFAULT 0,
		refund_overdue_notified_at INT UNSIGNED NOT NULL DEFAULT 0,
		refund_amount              BIGINT UNSIGNED NOT NULL DEFAULT 0,
		refund_method              VARCHAR(10) NOT NULL DEFAULT '',
		refund_reference           VARCHAR(255) NOT NULL DEFAULT '',
		refund_unclear             TINYINT UNSIGNED NOT NULL DEFAULT 0,
		updated_at                 INT UNSIGNED NOT NULL DEFAULT 0,
		withdrawal_id              INT UNSIGNED NOT NULL DEFAULT 0,
		exchange_order_id          INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_order (order_id),
		KEY idx_status (status, requested_at),
		KEY idx_updated (updated_at, id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	// fit_quantity: the units found fit for sale when the goods came back, NULL
	// while nobody has said; fit_location_id: the stock location that took them,
	// 0 none. pieces: which pieces of a line with a form a piece come back, as
	// their numbers ("1,3"), NULL while it was not said. exchange_product_id: the
	// variant wished for instead, 0 money back. unsent_quantity: how many of the
	// units had never left the shop when the return was refunded, NULL while that
	// was not written down.
	install_create_table('order_return_items', "CREATE TABLE order_return_items (
		id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
		return_id       INT UNSIGNED NOT NULL DEFAULT 0,
		order_item_id   INT UNSIGNED NOT NULL DEFAULT 0,
		quantity        INT UNSIGNED NOT NULL DEFAULT 0,
		fit_quantity    INT(10) UNSIGNED NULL DEFAULT NULL,
		fit_location_id INT(10) UNSIGNED NOT NULL DEFAULT 0,
		pieces          TEXT NULL,
		exchange_product_id INT UNSIGNED NOT NULL DEFAULT 0,
		unsent_quantity INT(10) UNSIGNED NULL DEFAULT NULL,
		PRIMARY KEY (id),
		UNIQUE KEY uq_return_item (return_id, order_item_id),
		KEY idx_order_item (order_item_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Returns: the tables that will keep customers\' return requests and the order lines they send back are added. Nothing changes on the site with this update.', 'work');

}

// When the refund reminders of a return were given (includes/fn/returns.php,
// pg_return_remind_refunds()): refund_due_notified_at for "due within
// PG_RETURN_REMIND_DAYS days", refund_overdue_notified_at for "overdue", unix
// time, 0 until that stage was rung. The daily job claims a stage with
// UPDATE ... WHERE <column> = 0 and rings the bell only when that claimed a
// row, so a reminder goes out once per return and stage however often staff
// clear the bell; until now the decision read the notification rows, which
// "Delete all notifications" removes for everyone, and the same reminder came
// back the next day. Same pattern as erp_invoices.overdue_notified_at.
function upgrade_2026_11_0_return_reminders() {

	install_add_column('order_returns', 'refund_due_notified_at', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('order_returns', 'refund_overdue_notified_at', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Returns: each return request now records when its refund reminders were given, so a reminder cleared from the panel bell is not sent again the next day.', 'work');

}

// The refund of a return kept on the return itself (2026.11.0, 11.0.34;
// includes/fn/returns.php, pg_return_refund()): refund_amount in minor units
// (0 is a refund recorded as 0), refund_method driver or manual ('' while
// nothing is known), refund_reference (the payment service's refund id, or
// the typed reference of a refund made another way) and refund_unclear (1:
// the service gave no clear answer, the refund is booked unconfirmed). Until
// now they reached only the order.return.refunded event and the audit trail,
// so GET /orders/{id}/returns could not say how much went back.
//
// Returns refunded before the step are filled in from what the refund wrote
// at the time (pg_return_refund_backfill_values()): the return's refund
// audit line, else its order_refunds row, matched by its exact note. Only a
// return with nothing kept yet is read, so a second run finds nothing to do
// and a return neither source knows stays empty for the next one.
// order_returns holds one row per customer request (hundreds in a shop, not
// millions), and only the refunded ones are read, so one pass in chunks of
// 500 ids does it: no cursor and no pause.
function upgrade_2026_11_0_order_return_refund() {

	install_add_column('order_returns', 'refund_amount', "BIGINT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('order_returns', 'refund_method', "VARCHAR(10) NOT NULL DEFAULT ''");
	install_add_column('order_returns', 'refund_reference', "VARCHAR(255) NOT NULL DEFAULT ''");
	install_add_column('order_returns', 'refund_unclear', "TINYINT UNSIGNED NOT NULL DEFAULT 0");

	$returns = array();

	foreach ((array) db_items("SELECT id, order_id FROM order_returns WHERE refund_method = '' AND refunded_at > 0 ORDER BY id") as $row) {
		$returns[(int) $row['id']] = (int) $row['order_id'];
	}

	if (empty($returns)) {

		install_skipped('order_returns: no refunded return without its refund, nothing to fill in');

	} else {

		$audit_ready = install_table_exists('audit_log');
		$refunds_ready = install_column_exists('order_refunds', 'notes');
		$filled = 0;

		foreach (array_chunk(array_keys($returns), 500) as $ids) {

			// The latest refund line of each return; rows come oldest first.
			$audit = array();

			if ($audit_ready) {
				foreach ((array) db_items("SELECT entity_id, after_json FROM audit_log
					WHERE entity_type = 'order_return' AND action = 'update' AND entity_id IN (" . implode(',', $ids) . ")
					ORDER BY id") as $line) {
					$after = json_decode((string) $line['after_json'], true);

					if (is_array($after) && isset($after['refund_method'])) {
						$audit[(int) $line['entity_id']] = $after;
					}
				}
			}

			$refunds = array();

			if ($refunds_ready) {
				$orders = array_values(array_unique(array_intersect_key($returns, array_flip($ids))));

				foreach ((array) db_items("SELECT order_id, amount_cents, refund_type, transaction_id, notes FROM order_refunds
					WHERE refund_type IN ('return', 'return_manual') AND order_id IN (" . implode(',', array_map('intval', $orders)) . ")
					ORDER BY id") as $line) {
					$refunds[(int) $line['order_id']][] = $line;
				}
			}

			foreach ($ids as $id) {
				$values = pg_return_refund_backfill_values(
					isset($audit[$id]) ? $audit[$id] : null,
					isset($refunds[$returns[$id]]) ? $refunds[$returns[$id]] : array(),
					$id);

				if ($values === null) {
					continue;
				}

				db("UPDATE order_returns
					SET refund_amount = '" . (int) $values['amount'] . "',
						refund_method = '" . e($values['method']) . "',
						refund_reference = '" . e(mb_substr($values['reference'], 0, 255)) . "',
						refund_unclear = '" . (int) $values['unclear'] . "'
					WHERE (id = '" . (int) $id . "') AND (refund_method = '')");

				$filled += max(0, (int) mysqli_affected_rows(db::$con));
			}
		}

		$left = count($returns) - $filled;

		if ($filled > 0) {
			install_ran('order_returns: the refund of ' . $filled . ' refunded return(s) filled in from the audit trail and the order refunds');
		}

		if ($left > 0) {
			install_skipped('order_returns: ' . $left . ' refunded return(s) left without their refund: neither the audit trail nor the order refunds hold it');
		}
	}

	install_note('Returns: a refunded return now keeps its refund (amount, how it was made, the reference and whether the payment service answered clearly); returns refunded earlier are filled in from the audit trail and the order refunds.', 'work');

}

// Short links as redirects (router.php, includes/fn/short_link_redirects.php).
//
// redirect_code says how a link answers: 0 as before (a page, product group,
// product or file is shown at the short address; an address off the site is
// sent on with 301 when the link is permanent, 302 otherwise), 301 or 302 to
// send the visitor to the destination's own address with that status, the
// way an old address of a moved page should answer. is_pattern marks a name
// with a * in it ("blog/*"): such a link is tried only when no page answers
// the address, so it can never hide a live page, and its target may reuse
// what each * matched as $1, $2. idx_pattern serves that lookup.
//
// The name was a 100-character slug and the address 255 characters; an old
// address brought over from another site needs more of both. name stops at
// 191 so its index stays within 767 bytes in utf8mb4 (InnoDB without large
// prefixes, MyISAM's 1000-byte key). A column already that wide is left as it
// is, so a second run changes nothing.
function upgrade_2026_11_0_short_link_redirects() {

	install_add_column('short_links', 'redirect_code', "SMALLINT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('short_links', 'is_pattern', "TINYINT(1) NOT NULL DEFAULT 0");
	install_add_index('short_links', 'idx_pattern', "INDEX idx_pattern (is_pattern)");

	$widen = function ($column, $width, $definition) {

		$info = install_column_info('short_links', $column);

		if (is_array($info) && preg_match('/^varchar\((\d+)\)/i', (string) $info['Type'], $type) && ((int) $type[1] < $width)) {
			install_modify_column('short_links', $column, $definition);
		} else {
			install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'short_links.' . $column . ' ' . $width)));
		}
	};

	$widen('name', 191, "VARCHAR(191) NOT NULL DEFAULT ''");
	$widen('url', 2048, "VARCHAR(2048) NOT NULL DEFAULT ''");

	install_note('Short links: a short link can now send visitors on to its destination with a permanent (301) or temporary (302) redirect, its name can be an old address with Turkish letters, and a * in a name stands for any part of an address that no page answers.', 'work');

}

// Page revisions (includes/fn/page_revisions.php).
//
// page_revisions keeps one row for every publish of a visual-designer page:
// the tree as saved, the SHA-1 of the tree and of the HTML drawn from it, the
// page's settings as JSON, who published, when and from where (publish,
// restore, import, ai). revision_no counts up per page; the unique key is what
// makes two saves of one page at the same moment take different numbers. The
// two config columns are the retention rules: the last N revisions of a page
// are kept, and so is every revision younger than D days.
function upgrade_2026_11_0_page_revisions() {

	install_create_table('page_revisions', "CREATE TABLE page_revisions (
		revision_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
		page_id        INT UNSIGNED NOT NULL DEFAULT 0,
		style_id       INT UNSIGNED NOT NULL DEFAULT 0,
		revision_no    INT UNSIGNED NOT NULL DEFAULT 0,
		page_tree_json LONGTEXT NOT NULL,
		tree_hash      CHAR(40) NOT NULL DEFAULT '',
		tree_code_hash CHAR(40) NOT NULL DEFAULT '',
		settings_json  TEXT NOT NULL,
		user_id        INT UNSIGNED NOT NULL DEFAULT 0,
		source         VARCHAR(16) NOT NULL DEFAULT 'publish',
		created_at     INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (revision_id),
		UNIQUE KEY idx_page_revision (page_id, revision_no),
		KEY idx_page_created (page_id, created_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_add_column('config', 'page_revisions_keep', "SMALLINT UNSIGNED NOT NULL DEFAULT 30");

	install_add_column('config', 'page_revisions_days', "SMALLINT UNSIGNED NOT NULL DEFAULT 90");

	install_note(lang('Every publish of a page made in the visual designer is now kept, so an earlier version can be brought back.'));

}

// Scheduled publishing of visual-designer pages (includes/fn/page_schedule.php).
//
// page.publish_at is the moment a draft goes on the site and page.unpublish_at
// the moment a page on the site is taken back off it, both unix times, 0 for
// none. The general job (job.php) makes the move when the time has come and
// clears the column, so a time is a one-off event. Each column has an index:
// the job asks for the due rows on every tick, and nearly every row holds 0.
function upgrade_2026_11_0_page_schedule() {

	$columns = array(
		'publish_at'   => "INT UNSIGNED NOT NULL DEFAULT 0",
		'unpublish_at' => "INT UNSIGNED NOT NULL DEFAULT 0",
	);

	if (!install_add_columns_instant('page', $columns)) {

		foreach ($columns as $column => $definition) {

			install_add_column('page', $column, $definition);

		}

	}

	install_add_index('page', 'idx_publish_at', "INDEX idx_publish_at (publish_at)");

	install_add_index('page', 'idx_unpublish_at', "INDEX idx_unpublish_at (unpublish_at)");

	install_note('Pages: a visual-designer page can be given a time to go on the site and a time to come off it under Settings, Page; the general job makes the move. How many revisions of a page are kept is set under Site Settings, Features, Page Revisions.', 'work');

}

// What the site tells AI crawlers (2026.11.0, 11.0.21; includes/fn/ai_crawlers.php,
// the AI Crawlers card under Site Settings, SEO).
//
// robots_ai_rules writes the AI section of robots.txt: a Content-Signal line
// in the catch-all group and a "Disallow: /" group for each AI crawler that is
// not allowed. robots_ai_training is the one choice of its own there, whether
// pages may be used to train AI models; assistants and AI search follow the
// firewall's two switches. llms_txt publishes /llms.txt, built from the site's
// name, description and pages, with additional_llms_content added to it.
// Everything starts off, so robots.txt stays exactly as it was and /llms.txt
// answers as before (a file of that name, or a missing page) until the
// operator switches them on.
function upgrade_2026_11_0_ai_crawlers() {

	install_add_column('config', 'robots_ai_rules', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 0");

	install_add_column('config', 'robots_ai_training', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 0");

	install_add_column('config', 'llms_txt', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 0");

	install_add_column('config', 'additional_llms_content', "TEXT NULL");

	install_note('AI crawlers: robots.txt can now say how AI tools may use the site (a Content-Signal line, and a group for each AI crawler that is not allowed, in step with the firewall), and the site can publish llms.txt, a short guide to its pages for AI tools. Both are under Site Settings, SEO, AI Crawlers and stay off until switched on.', 'work');

}

// The consent log and the audit trail (2026.11.0, 11.0.16;
// includes/fn/privacy.php, includes/fn/audit.php).
//
// consent_log keeps one row for every consent a person gives or refuses: the
// cookie notice's categories, marketing by e-mail, SMS or phone call, and the
// documents accepted at checkout. Rows are only appended; the person's
// current answer is the newest row of each channel and purpose. person_token
// is a keyed hash of the e-mail address (pg_privacy_person_token()), so a row
// still proves the consent after the person's own records are erased.
//
// audit_log keeps who changed what in the panel, through the API or in a
// job: the action, the record, and the fields that changed with their values
// before and after (only those, secrets masked; pg_audit()). The free-text
// site log (log_activity()) stays as it is.
//
// channel, purpose, status, source and action are VARCHARs rather than
// ENUMs: a label added later must not turn into '' on servers that have not
// run its step. Both tables keep their rows in a backup (they are records of
// who did what, like log and erp_audit_log).
function upgrade_2026_11_0_privacy_logs() {

	install_create_table('consent_log', "CREATE TABLE consent_log (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		created_at    INT UNSIGNED NOT NULL DEFAULT 0,
		person_token  VARCHAR(64) NOT NULL DEFAULT '',
		user_id       INT UNSIGNED NOT NULL DEFAULT 0,
		contact_id    INT UNSIGNED NOT NULL DEFAULT 0,
		channel       VARCHAR(16) NOT NULL DEFAULT '',
		purpose       VARCHAR(32) NOT NULL DEFAULT '',
		status        VARCHAR(16) NOT NULL DEFAULT '',
		source        VARCHAR(32) NOT NULL DEFAULT '',
		ip            VARCHAR(45) NOT NULL DEFAULT '',
		user_agent    VARCHAR(255) NOT NULL DEFAULT '',
		PRIMARY KEY (id),
		KEY idx_person (person_token, created_at),
		KEY idx_user (user_id, created_at),
		KEY idx_contact (contact_id, created_at),
		KEY idx_created (created_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('audit_log', "CREATE TABLE audit_log (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		created_at    INT UNSIGNED NOT NULL DEFAULT 0,
		request_id    VARCHAR(32) NOT NULL DEFAULT '',
		source        VARCHAR(8) NOT NULL DEFAULT '',
		user_id       INT UNSIGNED NOT NULL DEFAULT 0,
		username      VARCHAR(100) NOT NULL DEFAULT '',
		ip            VARCHAR(45) NOT NULL DEFAULT '',
		action        VARCHAR(64) NOT NULL DEFAULT '',
		entity_type   VARCHAR(32) NOT NULL DEFAULT '',
		entity_id     INT UNSIGNED NOT NULL DEFAULT 0,
		label         VARCHAR(255) NOT NULL DEFAULT '',
		before_json   MEDIUMTEXT NULL,
		after_json    MEDIUMTEXT NULL,
		PRIMARY KEY (id),
		KEY idx_created (created_at),
		KEY idx_entity (entity_type, entity_id, created_at),
		KEY idx_user (user_id, created_at),
		KEY idx_request (request_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Privacy: a consent log and an audit trail are created. Both start empty; the screens that write and show them come with later updates.', 'work');

}

// A page's own canonical address and two more robots directives (2026.11.0,
// 11.0.22; includes/fn/seo.php, the page settings of edit_page.php and of the
// visual designer).
//
// page.canonical_url replaces the address the page names as canonical when it
// is drawn at its own address: a full http(s) address, or a path on this site
// starting with "/"; NULL or '' leaves the automatic one. page.noarchive adds
// noarchive to the robots tag. page.max_snippet adds max-snippet: NULL leaves
// the snippet to the search engine, -1 lifts the limit, 0 asks for no text
// snippet, a number caps it at that many characters.
//
// Added without copying the table where the server can do that, like the
// meta tags of 11.0.3.
function upgrade_2026_11_0_page_canonical_robots() {

	$columns = array(
		'canonical_url' => "TEXT NULL",
		'noarchive'     => "TINYINT(1) UNSIGNED NOT NULL DEFAULT 0",
		'max_snippet'   => "INT NULL DEFAULT NULL",
	);

	if (!install_add_columns_instant('page', $columns)) {

		foreach ($columns as $column => $definition) {

			install_add_column('page', $column, $definition);

		}

	}

	install_note('Search engines: a page can now name its own canonical address and ask search engines not to keep a cached copy (noarchive) or to limit the text they show under its title (max-snippet). The fields are in the page settings and stay empty until filled in.', 'work');

}

// The texts written with AI (2026.11.0, 11.0.23; pg_ai_fields_*() in
// includes/fn/ai_write.php, the product screen and the page properties screen).
//
// products.ai_fields and page.ai_fields hold, as a JSON object, the columns of
// the row whose text came from an accepted "Write with AI" draft, each with a
// fingerprint of the text it was put on ({"title":"<16 hex digits>"}); NULL is
// none. A mark holds only while its column still has that text, so a text
// edited by hand, on the screen or through any other way in, has lost it. Both
// start NULL: nothing written before this version is marked.
//
// Added without copying the tables where the server can do that, as 11.0.2 and
// 11.0.3 do: the catalogue and the page trees make a copy slow on a big site.
function upgrade_2026_11_0_ai_fields() {

	$tables = array(
		'products' => array('ai_fields' => "TEXT NULL"),
		'page'     => array('ai_fields' => "TEXT NULL"),
	);

	foreach ($tables as $table => $columns) {

		if (!install_add_columns_instant($table, $columns)) {

			foreach ($columns as $column => $definition) {

				install_add_column($table, $column, $definition);

			}

		}

	}

	install_note('Write with AI: a text that came from an accepted AI draft on the product screen or the page properties screen is now marked beside its field. The mark goes when the text is edited by hand, when it is removed beside the field, or when the field is saved empty.', 'work');

}

// The two filters of the order invoice the ERP issues on its own
// (config.erp_auto_invoice_on, erp_auto_invoice_decision() in
// includes/erp/order_bridge.php): only buyers with a tax number, and the
// smallest order it is issued for. The amount is kept in minor units of the
// base currency, BIGINT like the ERP's other amounts. Both start off, so a
// store that already invoices its orders on its own goes on as before.
function upgrade_2026_11_0_erp_auto_invoice() {

	install_add_column('config', 'erp_auto_invoice_tax_number_only', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('config', 'erp_auto_invoice_min_total', "BIGINT NOT NULL DEFAULT 0");

	install_note(lang('ERP: the automatic invoice of a web order can be limited to buyers with a tax number and to orders from an amount up. Both limits are off.'));

}

// The switch that lets the order invoice the ERP issues on its own
// (config.erp_auto_invoice_on, erp_auto_invoice_decision() in
// includes/erp/order_bridge.php) take marketplace orders too, weighed like a
// web order with the same trigger and filters. It starts off, so a store that
// invoices its marketplace orders somewhere else gets no second invoice.
function upgrade_2026_11_0_erp_auto_invoice_marketplace() {

	install_add_column('config', 'erp_auto_invoice_marketplace', "TINYINT(1) NOT NULL DEFAULT 0");

	install_note('ERP: the invoice the ERP issues on its own for a paid or shipped order can now be issued for marketplace orders (Trendyol, n11) too, under Site Settings, Ecommerce, ERP. It is off until ticked there.', 'work');

}

// Sales quote templates and the switch for the quote expiry follow-up
// (includes/erp/quote_templates.php, includes/erp/quotes.php).
//
// erp_quote_templates keeps the lines of the quote editor under a name, as
// JSON in form_data: never an account, a date or a number. scope is
// 'personal' (seen only by user_id, its owner) or 'site' (seen by everyone
// with the ERP right); a VARCHAR rather than an ENUM, so a later scope needs
// no migration. KEY (scope, user_id) serves the one list the editor reads.
//
// config.erp_quote_expiry_followup is the Settings checkbox for the Workspace
// follow-up of a quote about to run out. It starts at 0, so a site keeps the
// behaviour of the ERP_QUOTE_EXPIRY_FOLLOWUP constant it may already have.
function upgrade_2026_11_0_erp_quote_templates() {

	install_create_table('erp_quote_templates', "CREATE TABLE erp_quote_templates (
		id INT UNSIGNED NOT NULL AUTO_INCREMENT,
		name VARCHAR(100) NOT NULL DEFAULT '',
		scope VARCHAR(16) NOT NULL DEFAULT 'personal',
		user_id INT UNSIGNED NOT NULL DEFAULT 0,
		form_data MEDIUMTEXT NULL,
		created_at INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_scope_user (scope, user_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_add_column('config', 'erp_quote_expiry_followup', "TINYINT(1) NOT NULL DEFAULT 0");

	install_note('ERP: the lines of a sales quote can be kept as a personal or a site-wide template and filled into a new quote. A sales quote about to run out can open a Workspace follow-up, switched on under Site Settings, Ecommerce, ERP.', 'work');

}

// Guest links of sales quotes (includes/erp/quote_links.php, erp_quote.php).
//
// A customer without an account opens a quote by link and accepts it with a
// drawn signature. Only the SHA-256 of the link's token is kept (token_hash,
// unique: one row per token) with its first characters as a hint for the
// screen. expires_at is the end of the quote's valid_until day at issue;
// used_at marks the link that accepted, revoked_at a link a newer one
// replaced or staff took back. Rows are never deleted, so who issued which
// link, and when, stays. Times are unix seconds, 0 for not yet.
function upgrade_2026_11_0_erp_quote_links() {

	install_create_table('erp_quote_links', "CREATE TABLE erp_quote_links (
		id INT UNSIGNED NOT NULL AUTO_INCREMENT,
		quote_id INT UNSIGNED NOT NULL,
		token_hash CHAR(64) NOT NULL DEFAULT '',
		token_hint VARCHAR(8) NOT NULL DEFAULT '',
		expires_at INT UNSIGNED NOT NULL DEFAULT 0,
		used_at INT UNSIGNED NOT NULL DEFAULT 0,
		revoked_at INT UNSIGNED NOT NULL DEFAULT 0,
		created_at INT UNSIGNED NOT NULL DEFAULT 0,
		created_by INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY idx_token_hash (token_hash),
		KEY idx_quote (quote_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('ERP: a sales quote can be sent as a link the customer opens without an account, to read the quote and accept it with a signature. Nothing changes until a link is made on the quote screen.', 'work');

}

// The public address of an invoice's PDF (includes/erp/invoice_public_link.php,
// erp_invoice.php), which a marketplace keeps with the order and the buyer
// opens without signing in. Only the SHA-256 of the address's token is kept;
// empty means the invoice has no public address. A token is made the first
// time one is needed, and clearing the hash takes the address back.
function upgrade_2026_11_0_erp_invoice_public_link() {

	install_add_column('erp_invoices', 'public_token_hash', "CHAR(64) NOT NULL DEFAULT ''");

	install_note('ERP: an issued invoice can have a public address for its PDF, which marketplace orders (Trendyol, n11) receive on their own when Site Settings, Ecommerce, ERP invoices marketplace orders. Nothing changes while that switch is off.', 'work');

}

// The store's stock at each stock count line's last scan or correction
// (includes/erp/stock_counts.php): applying a count keeps the sales and
// purchases booked after the scan instead of undoing them. NULL, not 0, on
// the lines already stored: a stock of 0 at the scan differs from none kept,
// and a line with none kept sets the counted figure as before.
function upgrade_2026_11_0_erp_stock_count_scan_stock() {

	install_add_column('erp_stock_count_items', 'scan_stock', "INT NULL DEFAULT NULL");

	install_note(lang('ERP: applying a stock count now keeps the sales and purchases made after each product was counted.'));

}

// The two e-Fatura thresholds the ERP weighs the calendar year's gross sales
// against (includes/erp/efatura_threshold.php): sales over the internet and
// every sale. A seller that reaches one must join e-Fatura from the seventh
// month of the next year. Settings, not code, because the tax authority moves
// them from year to year. Minor units of the base currency, BIGINT like the
// ERP's other amounts; they start at the amounts in force for 2026 (500 Bin TL
// and 3 Milyon TL), and 0 switches a warning off.
function upgrade_2026_11_0_erp_efatura_threshold() {

	install_add_column('config', 'erp_efatura_web_threshold', "BIGINT UNSIGNED NOT NULL DEFAULT 50000000");
	install_add_column('config', 'erp_efatura_general_threshold', "BIGINT UNSIGNED NOT NULL DEFAULT 300000000");

	install_note(lang('ERP: System Status warns when the year\'s sales come near the e-Fatura limit. You can change the amounts in Site Settings › Accounting › e-Fatura threshold.'));

}

// The storefront's conversion pack (2026.11.0, 11.0.14; includes/fn/reviews.php).
//
// Product reviews stay comments. comments.verified_order_id is the order that
// let a customer review the product (0: not a verified purchase - a comment
// written before this step, a member of staff's note, a page comment), and
// seller_reply / seller_reply_at are the store's answer shown under it.
// products.rating_avg and rating_count are the average stars and the number of
// a product's published reviews from verified purchases, kept on the row so a
// product list can show them without counting; they are worked out again
// whenever such a review changes, and once a day from the comments.
//
// wishlist_items keeps a product saved for later: a customer's by user_id, a
// visitor's by the token of their cookie until they sign in. stock_notify
// keeps a request to be told when a product is back in stock, by e-mail, user
// or phone; sent_at is stamped once the notice went out.
//
// order_review_request, the e-mail that asks a customer to review what they
// received, is added to the action enums of the campaign profiles and of the
// campaigns made from them. Each list is read first and only widened, so a
// value another step added stays; the default and the null rule are kept as
// they are.
function upgrade_2026_11_0_conversion_pack() {

	$comment_columns = array(
		'verified_order_id' => "INT UNSIGNED NOT NULL DEFAULT 0",
		'seller_reply'      => "TEXT NULL",
		'seller_reply_at'   => "INT UNSIGNED NOT NULL DEFAULT 0",
	);

	if (!install_add_columns_instant('comments', $comment_columns)) {

		foreach ($comment_columns as $column => $definition) {

			install_add_column('comments', $column, $definition);

		}

	}

	install_add_index('comments', 'idx_verified_order', "INDEX idx_verified_order (verified_order_id)");

	$product_columns = array(
		'rating_avg'   => "DECIMAL(3,2) NOT NULL DEFAULT 0.00",
		'rating_count' => "INT UNSIGNED NOT NULL DEFAULT 0",
	);

	if (!install_add_columns_instant('products', $product_columns)) {

		foreach ($product_columns as $column => $definition) {

			install_add_column('products', $column, $definition);

		}

	}

	install_create_table('wishlist_items', "CREATE TABLE wishlist_items (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		user_id       INT UNSIGNED NOT NULL DEFAULT 0,
		cookie_token  VARCHAR(64) NOT NULL DEFAULT '',
		product_id    INT UNSIGNED NOT NULL DEFAULT 0,
		added_at      INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_owner_product (user_id, cookie_token, product_id),
		KEY idx_product (product_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	// calendar_event_id and recurrence_number: the event date a request waits
	// for, with product_id 0; both 0 on a product's request.
	install_create_table('stock_notify', "CREATE TABLE stock_notify (
		id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
		product_id        INT UNSIGNED NOT NULL DEFAULT 0,
		email_address     VARCHAR(100) NOT NULL DEFAULT '',
		user_id           INT UNSIGNED NOT NULL DEFAULT 0,
		phone             VARCHAR(50) NOT NULL DEFAULT '',
		created_at        INT UNSIGNED NOT NULL DEFAULT 0,
		sent_at           INT UNSIGNED NOT NULL DEFAULT 0,
		calendar_event_id INT UNSIGNED NOT NULL DEFAULT 0,
		recurrence_number INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_product_sent (product_id, sent_at),
		KEY idx_event_sent (calendar_event_id, recurrence_number, sent_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	foreach (array('email_campaign_profiles', 'email_campaigns') as $table) {

		$action = install_column_info($table, 'action');

		if (!upgrade_2026_11_0_action_is_enum($action)) {

			continue;

		}

		if (strpos((string) $action['Type'], "'order_review_request'") !== false) {

			install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => $table . '.action order_review_request')));

			continue;

		}

		preg_match_all("/'((?:[^']|'')*)'/", (string) $action['Type'], $matches);

		$values = $matches[1];
		$values[] = 'order_review_request';

		$definition = "ENUM('" . implode("','", $values) . "')"
			. ((($action['Null'] ?? '') === 'YES') ? ' NULL' : ' NOT NULL')
			. (($action['Default'] !== null) ? " DEFAULT '" . e((string) $action['Default']) . "'" : '');

		install_modify_column($table, 'action', $definition);

	}

	install_note(lang('Only a customer who bought a product can now write a review of it. Reviews written before stay in Comment Moderation, but are no longer shown on the product page and do not count towards the stars.'));

}

// The VAT rate each order line was charged at (order_items.tax_rate, NULL for
// a line written before this step or by a path that does not set it). The
// checkout writes it with the line's tax (update_order_item_taxes()), the till
// with the sale (includes/local_sale.php). Until now the rate was worked back
// out of the line total and its tax (erp_line_tax_rate()), which only holds
// while every line's tax is its own rate x amount; the order invoice and the
// e-document need the rate itself. DECIMAL(6,3) like the ERP's rate columns.
// Added in place where the server can (the table grows with every order),
// copied otherwise.
function upgrade_2026_11_0_erp_order_item_tax_rate() {

	$columns = array(
		'tax_rate' => "DECIMAL(6,3) NULL DEFAULT NULL",
	);

	if (!install_add_columns_instant('order_items', $columns)) {

		foreach ($columns as $column => $definition) {

			install_add_column('order_items', $column, $definition);

		}

	}

	install_note('Orders: each order line now keeps the VAT rate it was charged at, so the invoice drawn from an order carries the rate itself rather than one worked back from the amounts. Lines of earlier orders keep working as before.', 'work');

}

// The Stripe payment driver on the PaymentIntents API (2026.11.0, 11.0.24;
// includes/payments/stripe.php).
//
// config.ecommerce_payment_gateway is an ENUM and the connection runs without
// strict mode, so a gateway value outside the list is stored as '': selecting
// the driver would quietly switch the card gateway off. 'Stripe PaymentIntents'
// is appended to the list the column already has, as 4.48 appended
// 'Pay With Iyzico' to orders.payment_method; the value 'Stripe' stays the
// classic Charges code. Nullability and default are copied from the column as
// it is. The driver keeps its keys in connect_apps, so no other column is
// needed.
function upgrade_2026_11_0_stripe_payment_intents() {

	$column = install_column_info('config', 'ecommerce_payment_gateway');

	if (!is_array($column)) {

		install_skipped(lang('config.ecommerce_payment_gateway does not exist, skipped'));

	} elseif (stripos((string) $column['Type'], "'Stripe PaymentIntents'") !== false) {

		install_skipped(lang('config.ecommerce_payment_gateway already knows about Stripe PaymentIntents'));

	} elseif (preg_match('/^enum\((.*)\)$/is', trim((string) $column['Type']), $enum_match)) {

		$nullable = (strtoupper((string) $column['Null']) === 'YES');
		$default  = ($column['Default'] === null) ? ($nullable ? 'NULL' : "''") : "'" . e((string) $column['Default']) . "'";

		install_modify_column('config', 'ecommerce_payment_gateway',
			"ENUM(" . $enum_match[1] . ",'Stripe PaymentIntents') " . ($nullable ? 'NULL' : 'NOT NULL') . " DEFAULT " . $default);

	} else {

		install_skipped(lang('config.ecommerce_payment_gateway is not an ENUM, skipped'));

	}

	install_note('Stripe can now take card payments on the PaymentIntents API, with the card, Apple Pay and Google Pay typed into Stripe\'s own fields on the checkout page and 3-D Secure. Choose "Stripe" as the Payment Gateway in the Ecommerce settings; "Stripe (classic)" keeps working as before.', 'work');
}

// Passkeys (2026.11.0, 11.0.13; includes/fn/passkeys.php, passkey.php).
//
// user_passkeys keeps one row per WebAuthn credential an account registered:
// what the verifier (includes/webauthn/) needs to check a later sign-in - the
// credential ID, its public key as PEM with its COSE algorithm, the signature
// counter, the backup eligibility fixed at registration and the user handle
// of the account - and what an account screen shows: a name, the AAGUID that
// says which authenticator made it, the transports the browser reported,
// whether it is backed up now, when it was added and last used.
//
// Binary values are kept as base64url text in ASCII columns, compared as
// bytes (ascii_bin): in base64url "a" and "A" are different values. A
// credential ID may be 1023 bytes, longer than an index of the older InnoDB
// row formats takes (767 bytes), so the unique key is the SHA-256 of the raw
// ID in hex.
// The user handle is 32 random bytes drawn at the account's first passkey and
// copied to the next ones; a handle derived from the site's keys would change
// with them and orphan every passkey made before. Rows go with their account.
function upgrade_2026_11_0_passkeys() {

	install_create_table('user_passkeys', "CREATE TABLE user_passkeys (
		id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
		user_id          INT UNSIGNED NOT NULL,
		credential_hash  CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
		credential_id    VARCHAR(1364) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
		public_key       TEXT CHARACTER SET ascii NOT NULL,
		alg              SMALLINT NOT NULL,
		sign_count       INT UNSIGNED NOT NULL DEFAULT 0,
		transports       VARCHAR(64) CHARACTER SET ascii NOT NULL DEFAULT '',
		aaguid           CHAR(36) CHARACTER SET ascii NOT NULL DEFAULT '',
		backup_eligible  TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
		backup_state     TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
		user_handle      VARCHAR(86) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
		name             VARCHAR(100) NOT NULL DEFAULT '',
		created_at       INT UNSIGNED NOT NULL DEFAULT 0,
		last_used_at     INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uq_credential (credential_hash),
		KEY idx_user (user_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Passkeys: the table that will keep the passkeys of accounts is added. Nothing changes on the site with this update.', 'work');

}

// The 404 log (includes/fn/not_found_log.php). One row per address that
// answered 404 after the short links had their chance
// (pg_short_link_not_found()), in the form a short link name takes, so a row
// can become a redirect as it is: the path without the language prefix and the
// query string, at most 191 characters like short_links.name. A repeat raises
// the counts and adds no row. path_key is the SHA-1 of the path: a unique key
// on the path itself would fold "Old-Page" and "old-page" into one row under
// utf8mb4_unicode_ci. hit_count counts every recorded request, crawler_hits
// those of them from search engine crawlers the firewall verified; other bots
// are not recorded. referrer keeps the first referring address seen (scheme,
// host and path). The general job removes rows not seen for 90 days, and the
// writer keeps the table under its row cap.
function upgrade_2026_11_0_not_found_log() {

	install_create_table('not_found_log', "CREATE TABLE not_found_log (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		path_key      CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
		path          VARCHAR(191) NOT NULL DEFAULT '',
		referrer      VARCHAR(512) NOT NULL DEFAULT '',
		hit_count     INT UNSIGNED NOT NULL DEFAULT 0,
		crawler_hits  INT UNSIGNED NOT NULL DEFAULT 0,
		first_seen    INT UNSIGNED NOT NULL DEFAULT 0,
		last_seen     INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uq_path (path_key),
		KEY idx_last_seen (last_seen)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('Addresses that visitors ask for and the site does not have are now listed, and you can send each one on to a page.'));

}

// Repeating invoices of a month-end day (2026.11.0, 11.0.60;
// includes/erp/invoice_recurring.php, #1074).
//
// Before erp_invoice_recurring_day() a recurrence kept its first date's day.
// The invoice screen proposes the first date one month after the issue date,
// cut to the month end, so an invoice of the 31st started on 28 February and
// kept the 28th for good; 31 March gave 30 April and the 30th. The first
// date is not stored (next_date moves on with every run), so a row is moved
// back to the invoice's own day only when it can be shown to have started on
// that proposal P = issue_date + 1 month: P was cut (its day is the stored day
// and below the invoice's day) and next_date is exactly `occurrences` periods
// after P, which is where every written run leaves it. A first date the
// operator changed, a period skipped by the lock (next_date ahead of the
// count) or a deleted source invoice leaves the row as it is; stopping and
// starting the recurrence again stores the right day.
//
// The pending next_date moves to the right day within its own month (28.11
// becomes 30.11 for an invoice of the 31st), never into another month, so no
// period is written twice or left out; it stays where it is when the moved
// date would pass end_date. Both SET expressions read only the source invoice
// and the old next_date, never day_of_month, so the order MySQL assigns the
// columns of a multi-table UPDATE in does not matter. Re-runnable: a fixed
// row has day_of_month equal to the invoice's day and no longer matches.
function upgrade_2026_11_0_erp_invoice_recurring_day() {

	if (!install_column_exists('erp_invoice_recurrences', 'day_of_month')) {

		install_skipped('erp_invoice_recurrences: the table does not exist, skipped');

		return;

	}

	db("UPDATE erp_invoice_recurrences AS r
		INNER JOIN erp_invoices AS i ON i.id = r.source_invoice_id
		SET r.next_date = IF(
				r.end_date <> '0000-00-00'
				AND DATE_ADD(r.next_date, INTERVAL LEAST(DAY(i.issue_date), DAY(LAST_DAY(r.next_date))) - DAY(r.next_date) DAY) > r.end_date,
				r.next_date,
				DATE_ADD(r.next_date, INTERVAL LEAST(DAY(i.issue_date), DAY(LAST_DAY(r.next_date))) - DAY(r.next_date) DAY)
			),
			r.day_of_month = DAY(i.issue_date),
			r.updated_at = UNIX_TIMESTAMP()
		WHERE r.status = 'active'
			AND r.next_date > '0000-00-00'
			AND i.issue_date > '0000-00-00'
			AND r.day_of_month IN (28, 29, 30)
			AND DAY(i.issue_date) > r.day_of_month
			AND DAY(DATE_ADD(i.issue_date, INTERVAL 1 MONTH)) = r.day_of_month
			AND r.next_date = DATE_ADD(DATE_ADD(i.issue_date, INTERVAL 1 MONTH), INTERVAL r.occurrences * r.every_months MONTH)");

	$fixed = max(0, (int) mysqli_affected_rows(db::$con));

	if ($fixed > 0) {

		install_ran('erp_invoice_recurrences: ' . $fixed . ' repeating invoice(s) moved back to the day of the month of the invoice they repeat');

	} else {

		install_skipped('erp_invoice_recurrences: no repeating invoice kept a month-end day cut from the day of its invoice');

	}

	// A row the statement above left on a day the first short month cut it to: its first
	// date was changed by hand.
	$cut = (int) db_value("SELECT COUNT(*) FROM erp_invoice_recurrences AS r
		INNER JOIN erp_invoices AS i ON i.id = r.source_invoice_id
		WHERE r.status = 'active' AND r.day_of_month IN (28, 29, 30) AND i.issue_date > '0000-00-00' AND DAY(i.issue_date) > r.day_of_month");

	if ($cut > 0) {

		install_note(lang('ERP: a repeating invoice still falls on the 28th, 29th or 30th, though it was started from an invoice of a later day. If that is not what you want, stop it and start it again from the invoice.'), 'do');

	}

	install_note(lang('ERP: a repeating invoice of the 29th, 30th or 31st no longer stays on an earlier day after a short month; it goes back to its own day.'));

}

// Collections (includes/fn/collections.php): a designer form marked as a
// collection, and the kind of each of its fields with the form a reference
// field points into. Pickers, lists, feeds and the API read them without
// loading the form page's design. VARCHAR, not ENUM, so a new kind needs no
// migration. Every existing form and field stays as it was (0 and '').
function upgrade_2026_11_0_collections() {

	install_add_column('custom_form_pages', 'collection', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('form_fields', 'collection_kind', "VARCHAR(32) NOT NULL DEFAULT ''");
	install_add_column('form_fields', 'reference_page_id', "INT(10) UNSIGNED NOT NULL DEFAULT 0");

	install_note('Forms: a designed form can be marked as a collection, and its fields can be given a kind (number, image, reference to another form); existing forms are unchanged.', 'work');

}

// A switch on each text field of a custom form: switched off, the answers
// visitors give in that field (icon names, codes, JSON) are never listed for
// translation nor looked up when a page shows them. Existing fields stay
// included, the way they behaved before.
function upgrade_2026_11_0_form_field_translate() {

	install_add_column('form_fields', 'translate_values', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 1");

	install_note('Forms: each text field can now be left out of translation; existing fields stay included.', 'work');

}

// Custom form submission limits (11.0.28): how many submissions one visitor
// address may make an hour, and one e-mail address a day and one e-mail
// domain an hour where the form mails, subscribes or registers that address
// (the domain limit off by default: one counter for every visitor at that
// domain, so a few submissions could refuse all of gmail.com for the hour);
// and the StopForumSpam switch, off by default because it sends the visitor's
// address to a third party. Read through waf_setting() with these same
// defaults, so the limits apply before the step runs too; the columns make
// them editable under Site Settings, Security.
function upgrade_2026_11_0_form_protection() {

	install_add_column('config', 'form_limit_ip_hour', "SMALLINT UNSIGNED NOT NULL DEFAULT 10");
	install_add_column('config', 'form_limit_recipient_day', "SMALLINT UNSIGNED NOT NULL DEFAULT 3");
	install_add_column('config', 'form_limit_domain_hour', "SMALLINT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('config', 'form_spam_blacklist', "TINYINT(1) NOT NULL DEFAULT 0");

	install_note(lang('A visitor can now send at most 10 forms an hour, and a form that sends a mail takes the same address 3 times a day. You can change the limits under Forms and spam in Site Settings.'));

}

// A per-form switch for double opt-in: with it on, a custom form that adds its
// sender to a contact group mails a signed confirmation link instead, and the
// contact joins the group only when the button behind the link is pressed
// (includes/fn/form_subscription.php). Off on every existing form, so no form
// changes what it does until the switch is turned on.
function upgrade_2026_11_0_form_double_opt_in() {

	install_add_column('custom_form_pages', 'double_opt_in', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 0");

	install_note('Forms: a form that adds its sender to a contact group can now ask for confirmation by e-mail first (double opt-in). The switch is off on every form until it is turned on in the settings of the form.', 'work');

}

// The page cache's generation number (2026.11.0, 11.0.29;
// includes/fn/page_cache.php). Pages kept on disk live in the folder of one
// generation; a change that may alter what pages show raises the number, so
// no copy made before it is served again. The router reads it from the config
// row it reads anyway. The cache itself is off until switched on.
function upgrade_2026_11_0_page_cache_generation() {

	install_add_column('config', 'page_cache_generation', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Page cache: the number that tells which pages kept on disk are current is added. Nothing changes on the site with this update.', 'work');

}

// The Themes panel's old combined light block in stored designs (2026.11.0,
// 11.0.32; no table changes; includes/fn/designer_theme_vars.php).
//
// Until the panel kept its light and shared blocks apart it wrote every
// light value under `:root, [data-bs-theme="light"]`. That `:root` also
// matches an <html> a theme switcher set to dark, and the design's User
// Styles load after bootstrap.css, so a light Background (#fdf6e3) kept a
// "Dark" page light with light grey text. The editor splits the block when a
// design is opened and before every panel write; a design nobody opens kept
// it. This step makes the same split, byte for byte, wherever the old block
// is stored and served without the editor:
//   - the design's asset list, style.style_custom_css (its User Styles entry,
//     meta 'user-styles');
//   - the per-page copy designs saved before 2026.4.4 still render from
//     while the design's own list is empty, page.page_custom_css;
//   - the asset list inside a design template made from a design,
//     design_template.template_json (assets.css), which a new design is
//     installed from;
//   - a theme file the old "Save these colours as a theme" wrote: a design
//     CSS file in exactly that shape, loaded after the User Styles. It is
//     written again as the button writes it now. A stylesheet written or
//     changed by hand is not in that shape and is left alone, and so are
//     the palette files (their unquoted `[data-bs-theme=light]` is not the
//     panel's block, and they set every colour again in their dark block).
// A row that is not a JSON list, has no User Styles entry or holds no old
// block is left as it is, so a second run changes nothing. A pass reads the
// rows from the first one, after a pause, a cut or on a database restored from
// a backup, until a pass has read them all: the config_text row
// theme_light_selector then keeps that they are done. The table is made by a
// later step (11.0.48), so an update from a release reads them in its first
// two passes. No place is kept outside the database.
function upgrade_2026_11_0_theme_light_selector() {

	if (!function_exists('pg_theme_vars_upgrade_assets_json')) {

		install_skipped('Visual designer: the old light colours of the Themes panel were not split, because includes/fn/designer_theme_vars.php is missing. Upload the files of this version again and run the upgrade.');

		return;

	}

	$designs = $pages = $templates = 0;

	if (install_place('theme_light_selector') !== 'done') {

		// The pass's second of its first rewritten row: on a site whose designs take
		// the budget to read, a pass still goes on for a while from there.
		$since = null;

		$designs = upgrade_2026_11_0_theme_light_selector_rows($since, 'style', 'style_id', 'style_custom_css', 'pg_theme_vars_upgrade_assets_json');

		$pages = upgrade_2026_11_0_theme_light_selector_rows($since, 'page', 'page_id', 'page_custom_css', 'pg_theme_vars_upgrade_assets_json');

		$templates = upgrade_2026_11_0_theme_light_selector_rows($since, 'design_template', 'id', 'template_json', 'pg_theme_vars_upgrade_template_json');

		if (install_table_exists('config_text')) {

			install_place_keep('theme_light_selector', 'done');

		}

	}

	$files = upgrade_2026_11_0_theme_light_selector_files();

	if (($designs + $pages + $templates + $files) === 0) {

		install_skipped('Visual designer: no design keeps its Themes panel light colours in the old block that also applied to a dark page.');

		return;

	}

	install_ran('Visual designer: the Themes panel light colours that also applied to a page a theme switcher set to dark were split from the fonts and radii, as the editor does when a design is opened (designs: ' . $designs . ', pages: ' . $pages . ', design templates: ' . $templates . ', theme files: ' . $files . '). A dark page now takes the dark colours; light pages look as before.');

}

// The rows of one table whose column holds a User Styles entry, one at a
// time in id order (a design's assets can be megabytes), each rewritten
// with $rewrite when it gives a new text. Returns how many were rewritten,
// in this pass and the ones before it in the same request. Once the pass has
// used its time budget the version pauses, but only after a row was
// rewritten: such a row is never rewritten again, so the passes come to an
// end, and rows that only had to be read never cause another pass.
function upgrade_2026_11_0_theme_light_selector_rows(&$since, $table, $id_column, $column, $rewrite) {

	static $changed = array();

	if (!install_table_exists($table) || !install_column_exists($table, $column)) {

		return 0;

	}

	$key = $table . '.' . $column;

	if (!isset($changed[$key])) {

		$changed[$key] = 0;

	}

	$last = 0;

	while (true) {

		$row = db_item(
			"SELECT `$id_column` AS id, `$column` AS value FROM `$table`
			WHERE (`$id_column` > '" . $last . "') AND (`$column` LIKE '%user-styles%')
			ORDER BY `$id_column`
			LIMIT 1");

		if (!$row) {

			break;

		}

		$last = (int) $row['id'];

		$value = (string) $row['value'];

		$new = $rewrite($value);

		if (!is_string($new) || ($new === $value)) {

			continue;

		}

		db("UPDATE `$table` SET `$column` = '" . e($new) . "' WHERE `$id_column` = '" . $last . "'");

		$changed[$key]++;

		if ($since === null) {

			$since = install_pass_seconds();

		}

		if (install_slice_spent($since)) {

			install_pause('Visual designer: splitting the old Themes panel light colours, ' . $table . ' up to id ' . $last . '.');

		}

	}

	return $changed[$key];

}

// Theme files the old "Save these colours as a theme" wrote: design CSS
// files in the file manager, in exactly the shape that button wrote
// (pg_theme_vars_is_old_theme_file()), written again as it writes them now.
// Returns how many were rewritten.
function upgrade_2026_11_0_theme_light_selector_files() {

	if (!defined('FILE_DIRECTORY_PATH') || !install_column_exists('files', 'design')) {

		return 0;

	}

	$changed = 0;

	foreach ((array) db_items("SELECT id, name FROM files WHERE (design = '1') AND (type = 'css') ORDER BY id") as $row) {

		$name = (string) $row['name'];

		if (($name === '') || ($name !== basename($name)) || ($name[0] === '.')) {

			continue;

		}

		$path = FILE_DIRECTORY_PATH . '/' . $name;

		// The button refuses a stylesheet over 500 KB.
		if (!is_file($path) || (filesize($path) > 512000)) {

			continue;

		}

		$css = @file_get_contents($path);

		if (!is_string($css) || !pg_theme_vars_is_old_theme_file($css) || !preg_match('//u', $css)) {

			continue;

		}

		$new = pg_theme_vars_theme_css($css);

		if (($new === '') || ($new === pg_theme_vars_trim($css))) {

			continue;

		}

		if (@file_put_contents($path, $new) === false) {

			install_note(lang(array('string' => 'Visual designer: the theme file {var:1} in data/files could not be written, so it still keeps its light colours on a page a theme switcher set to dark. Save the colours as a theme again from the Themes panel.', 'vars' => $name)), 'do');

			continue;

		}

		db("UPDATE files SET size = '" . (int) strlen($new) . "' WHERE id = '" . (int) $row['id'] . "'");

		$changed++;

	}

	return $changed;

}

// Replies to comments (2026.11.0, 11.0.31).
//
// comments.parent_id is the comment a comment answers, 0 for one that answers
// none. Every comment written before this step reads 0 and stays a top-level
// comment, so nothing is migrated; the classic comments block does not read
// the column. idx_parent finds the replies to a comment; idx_thread reads one
// thread (page, item type, item) in the order it was written, which the
// existing page_id key leaves to a sort of every comment on the page.
//
// The column is added in place where the server can, as 11.0.14 does for the
// same table. An index added to an InnoDB table is built in place; on a
// comments table left on MyISAM (2026.4.8 converts it unless it is over the
// size limits, upgrade_2026_4_8_innodb_limits()) the column and each index
// copy the table whole, and on the first run 11.0.14 has already copied it up
// to four times in the same pass. So none of the three is started once this
// pass has run a statement and its budget is spent (install_pass_spent()); it
// waits for the next pass, in the next request when the screen runs one
// version at a time.
function upgrade_2026_11_0_comment_replies() {

	$columns = array(
		'parent_id' => "INT UNSIGNED NOT NULL DEFAULT 0",
	);

	if (!install_add_columns_instant('comments', $columns)) {

		foreach ($columns as $column => $definition) {

			if (install_pass_spent()) {

				install_pause(lang(array('string' => 'comments: replies are being added; {var:1} follows in the next pass', 'vars' => $column)));

			}

			install_add_column('comments', $column, $definition);

		}

	}

	$indexes = array(
		'idx_parent' => "INDEX idx_parent (parent_id)",
		'idx_thread' => "INDEX idx_thread (page_id, item_type, item_id, created_timestamp)",
	);

	foreach ($indexes as $index => $definition) {

		if (install_pass_spent() && !install_index_exists('comments', $index)) {

			install_pause(lang(array('string' => 'comments: replies are being added; {var:1} follows in the next pass', 'vars' => $index)));

		}

		install_add_index('comments', $index, $definition);

	}

	install_note('Comments: a comment can now be stored as a reply to another one. Every comment written before this version stays a comment of its own, and comments are shown as before.', 'work');

}

// A Workspace channel's own icon (2026.11.0, 11.0.81;
// includes/workspace/channel_icons.php). The column holds a Bootstrap Icons
// class from the curated list ws_channel_icon_choices(), empty for none; a
// channel without one keeps the icon its kind gives, so every existing
// channel looks the same after the upgrade.
function upgrade_2026_11_0_workspace_channel_icon() {

	install_add_column('ws_channels', 'icon', "VARCHAR(40) NOT NULL DEFAULT ''");

	install_note('Workspace: a channel can be given an icon of its own, chosen in the channel form. Existing channels keep their icons.', 'work');

}

// A Workspace note's revision (2026.11.0, 11.0.84; includes/workspace/notes.php).
//
// Every write of a note's title, text or pin moves ws_notes.revision on. A
// sync client sends back the revision it read with a change, and a change
// made meanwhile is refused (409 changed_meanwhile): to the change rather
// than to the second, as base (updated_at) does, and also when the person
// changed it on another device. Every note starts at 1.
function upgrade_2026_11_0_workspace_note_revision() {

	install_add_column('ws_notes', 'revision', "INT UNSIGNED NOT NULL DEFAULT 1");

	install_note('Workspace: every note carries a revision, so an app that keeps notes in sync is told when a note changed after it was read.', 'work');

}

// Deleted Workspace notes (2026.11.0, 11.0.85; includes/workspace/notes.php).
//
// A note is deleted for good (ws_note_delete()). ws_note_deletions keeps for
// 30 days which note went and for whom: a row for its owner and for each
// person it was shared with (user_id), and one for each channel it was
// shared in (channel_id, user_id 0). A sync client asks
// GET /workspace/notes?updated_since= and drops the notes listed in deleted.
function upgrade_2026_11_0_workspace_note_deletions() {

	install_create_table('ws_note_deletions', "CREATE TABLE ws_note_deletions (
		id INT UNSIGNED NOT NULL AUTO_INCREMENT,
		note_id INT UNSIGNED NOT NULL DEFAULT 0,
		user_id INT UNSIGNED NOT NULL DEFAULT 0,
		channel_id INT UNSIGNED NOT NULL DEFAULT 0,
		deleted_by INT UNSIGNED NOT NULL DEFAULT 0,
		deleted_at INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_user (user_id, deleted_at),
		KEY idx_channel (channel_id, deleted_at),
		KEY idx_deleted (deleted_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: a deleted note is remembered for 30 days, so an app that keeps notes in sync removes it as well.', 'work');

}

// Where an imported Workspace note came from (2026.11.0, 11.0.86;
// includes/workspace/notes_import.php).
//
// One row a note file a person brought in: the app it came from (provider:
// keep, enex, markdown, html), the id it is known by there (external_id:
// Keep's JSON entry name, Evernote's guid or title and created, a Markdown
// front matter id or path, a web page's address or file name), what the file
// held (hash) and the note it became. The same file brought in again shows
// as "same", or updates that note, instead of adding it once more. A deleted
// note drops its rows. external_id compares byte for byte: under the table's
// case- and accent-blind collation "Günlük.md" and "Gunluk.md" in one vault
// were one source, and the second file overwrote the first file's note.
function upgrade_2026_11_0_workspace_note_sources() {

	install_create_table('ws_note_sources', "CREATE TABLE ws_note_sources (
		id INT UNSIGNED NOT NULL AUTO_INCREMENT,
		user_id INT UNSIGNED NOT NULL DEFAULT 0,
		provider VARCHAR(16) NOT NULL DEFAULT '',
		external_id VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
		hash CHAR(40) NOT NULL DEFAULT '',
		note_id INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY idx_source (user_id, provider, external_id),
		KEY idx_note (note_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: notes brought in from other apps remember where they came from, so importing the same notes again updates them instead of adding them twice.', 'work');

}

// The / commands an application registers for itself (2026.11.0, 11.0.87;
// includes/workspace/app_commands.php).
//
// One row a command: the application that registered it, its name (one word
// of letters, Turkish lower case, without the slash), what it does and the
// arguments after the name as /help shows them. A name is the site's: UNIQUE
// lets the database refuse a second application the name the first one
// holds, even when both register at once. Deleting the application deletes
// its commands; renaming it keeps them. usage_text, since USAGE is a
// reserved word.
// args, the arguments' definition, is added by 11.0.246 on a database that
// ran this step before it; a new install creates it here.
function upgrade_2026_11_0_workspace_app_commands() {

	install_create_table('ws_app_commands', "CREATE TABLE ws_app_commands (
		id INT UNSIGNED NOT NULL AUTO_INCREMENT,
		app_id INT UNSIGNED NOT NULL DEFAULT 0,
		name VARCHAR(20) NOT NULL DEFAULT '',
		description VARCHAR(200) NOT NULL DEFAULT '',
		usage_text VARCHAR(200) NOT NULL DEFAULT '',
		created_at INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at INT UNSIGNED NOT NULL DEFAULT 0,
		args TEXT NULL,
		PRIMARY KEY (id),
		UNIQUE KEY idx_name (name),
		KEY idx_app (app_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: connected applications can add their own / commands to the channels.', 'work');

}

// Workspace flows (2026.11.0, 11.0.80; includes/workspace/flows.php).
//
// A flow is a graph of boxes and arrows drawn on the Workspace canvas: a
// trigger, the tasks it opens one after another, an end. ws_flows keeps one
// row per flow: its owner, an optional home channel whose readers may run it,
// the draft being edited (graph JSON) with draft_rev, which every save raises
// so that a save made against an older draft is refused, and the live
// version. ws_flow_versions keeps every published graph as it was published
// and is never changed afterwards; a run keeps the version it started on.
// ws_flow_runs and ws_flow_run_steps hold the runs and the state of each box
// in them (one row per box and pass, so two requests that finish parallel
// boxes never write over each other). The runner comes later; the tables are
// created together so that it needs no second schema step.
// ws_scheduled_actions.flow_id ties the hidden scheduled action that starts a
// flow on a time or an event to its flow.
//
// Statuses are VARCHAR rather than ENUM, for the reason the price history step
// gives: a status added later must not turn into '' on a server that has not
// run its step. Graphs and contexts are JSON read and written in PHP only; no
// JSON column type or function is used, so the step runs on MySQL 5.7 and
// MariaDB 10.2.
function upgrade_2026_11_0_workspace_flows() {

	install_create_table('ws_flows', "CREATE TABLE ws_flows (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		owner_id    INT UNSIGNED NOT NULL DEFAULT 0,
		channel_id  INT UNSIGNED NOT NULL DEFAULT 0,
		name        VARCHAR(160) NOT NULL DEFAULT '',
		status      VARCHAR(16) NOT NULL DEFAULT 'draft',
		draft       MEDIUMTEXT NULL,
		draft_rev   INT UNSIGNED NOT NULL DEFAULT 0,
		version_id  INT UNSIGNED NOT NULL DEFAULT 0,
		updated_by  INT UNSIGNED NOT NULL DEFAULT 0,
		created_at  INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at  INT UNSIGNED NOT NULL DEFAULT 0,
		binned_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_owner (owner_id, status),
		KEY idx_channel (channel_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('ws_flow_versions', "CREATE TABLE ws_flow_versions (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		flow_id       INT UNSIGNED NOT NULL DEFAULT 0,
		n             INT UNSIGNED NOT NULL DEFAULT 0,
		graph         MEDIUMTEXT NULL,
		published_by  INT UNSIGNED NOT NULL DEFAULT 0,
		published_at  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uq_flow_n (flow_id, n)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('ws_flow_runs', "CREATE TABLE ws_flow_runs (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		flow_id       INT UNSIGNED NOT NULL DEFAULT 0,
		version_id    INT UNSIGNED NOT NULL DEFAULT 0,
		status        VARCHAR(16) NOT NULL DEFAULT 'running',
		started_by    INT UNSIGNED NOT NULL DEFAULT 0,
		actor_id      INT UNSIGNED NOT NULL DEFAULT 0,
		start_key     VARCHAR(64) NOT NULL DEFAULT '',
		subject_type  VARCHAR(32) NOT NULL DEFAULT '',
		subject_id    INT UNSIGNED NOT NULL DEFAULT 0,
		context       MEDIUMTEXT NULL,
		depth         TINYINT UNSIGNED NOT NULL DEFAULT 0,
		boxes_run     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		started_at    INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at    INT UNSIGNED NOT NULL DEFAULT 0,
		finished_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uq_start (flow_id, start_key),
		KEY idx_flow (flow_id, id),
		KEY idx_status (status, updated_at),
		KEY idx_subject (subject_type, subject_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('ws_flow_run_steps', "CREATE TABLE ws_flow_run_steps (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		run_id       INT UNSIGNED NOT NULL DEFAULT 0,
		node_id      VARCHAR(32) NOT NULL DEFAULT '',
		pass         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		status       VARCHAR(16) NOT NULL DEFAULT 'ready',
		outcome      VARCHAR(32) NOT NULL DEFAULT '',
		attempt      TINYINT UNSIGNED NOT NULL DEFAULT 0,
		ready_at     INT UNSIGNED NOT NULL DEFAULT 0,
		claimed_at   INT UNSIGNED NOT NULL DEFAULT 0,
		wait_event   VARCHAR(64) NOT NULL DEFAULT '',
		wait_key     VARCHAR(64) NOT NULL DEFAULT '',
		wake_at      INT UNSIGNED NOT NULL DEFAULT 0,
		effect       VARCHAR(64) NOT NULL DEFAULT '',
		result       TEXT NULL,
		finished_at  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uq_node (run_id, node_id, pass),
		KEY idx_ready (status, ready_at),
		KEY idx_wait (status, wait_event, wait_key),
		KEY idx_wake (status, wake_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_add_column('ws_scheduled_actions', 'flow_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('ws_scheduled_actions', 'idx_flow', "INDEX idx_flow (flow_id)");

	install_note('Workspace: the tables that will keep the flows drawn on the Workspace canvas, their published versions and their runs are added. Nothing changes in the Workspace with this update.', 'work');

}

// Which scheduled actions are a flow's anchor (2026.11.0, 11.0.88;
// includes/workspace/flow_anchors.php).
//
// ws_scheduled_actions.anchor says what a row with a flow_id is: 'hidden'
// is the row a flow's start box writes (at a time, on an event, on a join),
// left out of every list, card, history and report; 'converted' is a
// scheduled action now carried out by a flow, which keeps its id, card,
// history and news; '' is a scheduled action of its own. Every row that
// starts a flow today is a hidden anchor, so the UPDATE marks them; it only
// touches rows still unmarked and runs again harmlessly. The column comes
// after the flows step that added flow_id. The actions themselves are
// converted into flows by the Workspace's scheduled-actions driver right
// after the upgrade (includes/workspace/scheduled_convert.php): the upgrade
// does not load the Workspace code the drawing needs. A VARCHAR, so a later
// value needs no MODIFY.
function upgrade_2026_11_0_workspace_scheduled_anchor() {

	install_add_column('ws_scheduled_actions', 'anchor', "VARCHAR(12) NOT NULL DEFAULT ''");

	db("UPDATE ws_scheduled_actions SET anchor = 'hidden' WHERE flow_id <> 0 AND anchor = ''");

	install_note(lang('Workspace: the scheduled actions of your team become flows in the first minutes after this update. They keep their history and go on running; from now on you change them on the flow canvas.'));

}

// What an item address answered the search engines in a language (2026.11.0,
// 11.0.320; pg_tr_page_verdict_keep() and pg_tr_indexable() in
// includes/translate/seo.php).
//
// page_translations keeps the reviewed policy's answer of a page's own
// address under PRIMARY KEY (page_id, language), so an address below a page
// (a record or a product on its own address, /blog-detay/<item>) had no row,
// got no hreflang alternates and was left out of sitemap.xml's alternates.
// One row per page, language and item: item is the address segment below
// the page, decoded and lower-cased; indexable is 1 when the item drawn in
// the language said index, 0 when it said noindex. Derived data like
// page_translations: dropped with the page's answers and written again on
// the item's next draw in the language. The code probes the table first, so
// a site that has not run this step keeps not offering item addresses.
function upgrade_2026_11_0_page_item_translations() {

	install_create_table('page_item_translations', "CREATE TABLE page_item_translations (
		page_id   INT UNSIGNED NOT NULL,
		language  VARCHAR(16) NOT NULL,
		item      VARCHAR(255) NOT NULL,
		indexable TINYINT(1) UNSIGNED NOT NULL,
		PRIMARY KEY (page_id, language, item)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('A translated product or record page now tells search engines its other languages, and stands in the sitemap with them.'));

}

// PHP's information page removed (2026.11.0, 11.0.321;
// includes/fn/system_info.php).
//
// pi.php printed phpinfo() to anybody. The package no longer carries it and
// the update writes files without deleting any, so an upgraded site would
// keep it open; this step deletes it. si.php shows the same information
// behind the gate of "Public System Info page" (off: Administrators only).
// No schema change: re-running finds the file gone.
function upgrade_2026_11_0_pi_php_removed() {

	$file = dirname(__FILE__) . '/../../pi.php';

	if (!is_file($file)) {

		install_skipped('pi.php is not there, skipped');

	} elseif (@unlink($file)) {

		install_note(lang('The public page that showed the server\'s PHP settings (pi.php) was removed. Administrators see the same under System Info.'));

	} else {

		install_note(lang('The public PHP information page (pi.php) could not be deleted. Delete it by hand or with Clean Up.'), 'do');

	}

}

// When the flow conversion last refused a scheduled action (2026.11.0,
// 11.0.319; includes/workspace/scheduled_convert.php).
//
// ws_scheduled_actions.convert_refused_at is the time
// ws_scheduled_convert() last found the action's drawing refused by the
// flow (ws_flow_problems()); 0 is never refused. The driver tries the rows
// never refused first and a refused row again only once it has changed
// since (updated_at) or a day has passed, so refused rows no longer take
// the 5-second budget on every screen load nor fill its 200-row read. A
// Unix time like the table's other time columns; nothing else reads it.
function upgrade_2026_11_0_ws_convert_refused() {

	install_add_column('ws_scheduled_actions', 'convert_refused_at', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Workspace: scheduled actions that cannot become a flow yet are tried again once a day or after they change, instead of on every screen load. They keep running as they are.', 'work');

}

// Workspace flows shared with the team (2026.11.0, 11.0.83;
// includes/workspace/flow_shares.php).
//
// ws_flow_shares keeps one row per flow and the person or channel it is
// shared with: target_type user (target_id a user id) or channel (a channel
// id), and level view, run or edit. A person shared at edit changes the flow
// only while they are staff in the team, and runs it otherwise; a channel is
// shared at view, for the people who read it. Sharing again with the same
// person or channel changes the level of its row: UNIQUE (flow_id,
// target_type, target_id). idx_target finds the flows shared with a person
// or a channel, flow_id in the index so that the list reads no row.
//
// target_type and level are VARCHAR rather than ENUM, for the reason the
// flows step gives: a value added later must not turn into '' on a server
// that has not run its step.
function upgrade_2026_11_0_workspace_flow_shares() {

	install_create_table('ws_flow_shares', "CREATE TABLE ws_flow_shares (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		flow_id      INT UNSIGNED NOT NULL DEFAULT 0,
		target_type  VARCHAR(16) NOT NULL DEFAULT '',
		target_id    INT UNSIGNED NOT NULL DEFAULT 0,
		level        VARCHAR(16) NOT NULL DEFAULT 'view',
		created_by   INT UNSIGNED NOT NULL DEFAULT 0,
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uq_target (flow_id, target_type, target_id),
		KEY idx_target (target_type, target_id, flow_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: the table that keeps whom a flow is shared with is added. A flow\'s owner may share it with colleagues, to look at, to run or to change, and with a channel whose readers may look at it; nothing is shared until they do.', 'work');

}

// Workflow tables (2026.11.0, 11.0.110; includes/workspace/wtables.php).
//
// ws_wtables is one table a person keeps: its owner, name and description,
// row_count (the 5000-row limit is checked without a COUNT(*)) and revision,
// bumped on every change of its columns so that a row written against an
// older set of columns is answered 409. idx_owner lists "my tables", the
// latest changed first, and counts them for the 500-table limit.
//
// ws_wtable_columns holds a table's typed columns in order: type is one of
// ws_wtable_column_types() and options a JSON object of what that type takes
// (decimals, currency, choices, kinds, expression).
//
// ws_wtable_rows holds the rows in order, their cells one JSON object by
// column id (money in integer minor units), so that a row is written with a
// single UPDATE checked against its own revision. Filtering and sorting are
// done in PHP: MariaDB and MySQL 5.7 read JSON differently.
//
// ws_wtable_shares repeats ws_flow_shares column for column: a person
// (view or edit) or a channel (view) a table is shared with, one row each.
//
// type, target_type and level are VARCHAR rather than ENUM, for the reason
// the flows step gives. There are no foreign keys, as elsewhere: a table's
// columns, rows and shares go with it in its delete path.
function upgrade_2026_11_0_workspace_wtables() {

	// deleted_at and deleted_by put the table in the bin; next_number is the
	// last row number given; channel_id the channel it belongs to, 0 its maker's
	// own; card_message_id the message with its card, 0 none. site_view,
	// site_add, site_update and site_delete are the levels of access from the
	// site's pages, 0 closed, and site_rules their rules.
	install_create_table('ws_wtables', "CREATE TABLE ws_wtables (
		id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
		user_id         INT UNSIGNED NOT NULL DEFAULT 0,
		name            VARCHAR(255) NOT NULL DEFAULT '',
		description     TEXT NULL,
		row_count       INT UNSIGNED NOT NULL DEFAULT 0,
		revision        INT UNSIGNED NOT NULL DEFAULT 0,
		created_at      INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at      INT UNSIGNED NOT NULL DEFAULT 0,
		deleted_at      INT UNSIGNED NOT NULL DEFAULT 0,
		deleted_by      INT UNSIGNED NOT NULL DEFAULT 0,
		next_number     INT UNSIGNED NOT NULL DEFAULT 0,
		channel_id      INT UNSIGNED NOT NULL DEFAULT 0,
		card_message_id INT UNSIGNED NOT NULL DEFAULT 0,
		site_view       TINYINT UNSIGNED NOT NULL DEFAULT 0,
		site_add        TINYINT UNSIGNED NOT NULL DEFAULT 0,
		site_update     TINYINT UNSIGNED NOT NULL DEFAULT 0,
		site_delete     TINYINT UNSIGNED NOT NULL DEFAULT 0,
		site_rules      MEDIUMTEXT NULL,
		PRIMARY KEY (id),
		KEY idx_owner (user_id, updated_at),
		KEY idx_channel (channel_id, updated_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('ws_wtable_columns', "CREATE TABLE ws_wtable_columns (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		table_id     INT UNSIGNED NOT NULL DEFAULT 0,
		name         VARCHAR(255) NOT NULL DEFAULT '',
		type         VARCHAR(16) NOT NULL DEFAULT 'text',
		options      TEXT NULL,
		position     INT UNSIGNED NOT NULL DEFAULT 0,
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_table (table_id, position)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	// number: the row's lasting number in its table; via_message_id: the canvas
	// that wrote it, 0 none; added_by_flow: the flow that added it, 0 none.
	install_create_table('ws_wtable_rows', "CREATE TABLE ws_wtable_rows (
		id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
		table_id       INT UNSIGNED NOT NULL DEFAULT 0,
		position       INT UNSIGNED NOT NULL DEFAULT 0,
		cells          MEDIUMTEXT NULL,
		revision       INT UNSIGNED NOT NULL DEFAULT 0,
		created_by     INT UNSIGNED NOT NULL DEFAULT 0,
		created_at     INT UNSIGNED NOT NULL DEFAULT 0,
		updated_by     INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at     INT UNSIGNED NOT NULL DEFAULT 0,
		number         INT UNSIGNED NOT NULL DEFAULT 0,
		via_message_id INT UNSIGNED NOT NULL DEFAULT 0,
		added_by_flow  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_table (table_id, position),
		KEY idx_number (table_id, number)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('ws_wtable_shares', "CREATE TABLE ws_wtable_shares (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		table_id     INT UNSIGNED NOT NULL DEFAULT 0,
		target_type  VARCHAR(16) NOT NULL DEFAULT '',
		target_id    INT UNSIGNED NOT NULL DEFAULT 0,
		level        VARCHAR(16) NOT NULL DEFAULT 'view',
		created_by   INT UNSIGNED NOT NULL DEFAULT 0,
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uq_target (table_id, target_type, target_id),
		KEY idx_target (target_type, target_id, table_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: the tables for workflow tables are added: a person\'s own tables of typed columns and rows, and whom each is shared with. They stay empty until somebody makes a table.', 'work');

}

// comments.idx_author: a member's own comments, newest first, without a scan
// of the table. The comments widget's recent mode lists "mine" through
// created_user_id ordered by created_timestamp; without the index an account
// with no comments in the chosen pages read every row (about 0.3 s on a large
// site). The ALTER asks the pass first, like 11.0.31 on the same table.
function upgrade_2026_11_0_comment_author_index() {

	if (install_pass_spent() && !install_index_exists('comments', 'idx_author')) {

		install_pause(lang('comments: the index for a member\'s own comments follows in the next pass'));

	}

	install_add_index('comments', 'idx_author', "INDEX idx_author (created_user_id, created_timestamp)");

	install_note('Comments: a member\'s own comments are found faster, for example in a list of their latest replies.', 'work');

}

// The comment counts of form records shown on pages built in the visual
// designer (2026.11.0, 11.0.33; data only, no table changes;
// includes/fn/comments.php).
//
// submitted_form_info keeps, per form record and page, how many published
// comments the record has there and which one is the newest; the form lists
// sort and print by it. A page built in the visual designer that shows
// records through a form_item_view widget has page type 'standard', and until
// moderation rebuilt that row from the comment's own item
// (pg_comment_refresh_record_info()), the comments screen and the API keyed
// the rebuild on page type 'form item view'. Approving, holding, scheduling
// or deleting a comment on such a page left the count at 0 or too high and
// the newest comment stale. This step rebuilds every such pair once, in two
// walks:
//   - every (page, record) pair with record comments on a page that is not a
//     classic form item view page;
//   - every counter row of such a page that still counts comments the record
//     no longer has there (its last comment there was deleted), which the
//     first walk never meets.
// What is done is read from the database: a pair is written only when its
// counter row says something else than the comments do, and a run that finds
// no such pair is done. So the step can run any number of times, after a cut,
// when a later step of this version pauses and the version runs again, or on
// a database restored from a backup, and no marker outside the database says
// what may be skipped. Once a pass has used its time budget it pauses; the
// next one reads from the start again and goes on with what is still wrong.

function upgrade_2026_11_0_comment_record_counts() {

	if (!function_exists('pg_comment_refresh_record_info')) {

		install_skipped('Comments: the comment counts of form records were not counted again, because includes/fn/comments.php is out of date. Upload the files of this version again and run the upgrade.');

		return;

	}

	$progress = &upgrade_2026_11_0_comment_record_counts_progress();

	$progress['pass'] = 0;
	$progress['failed'] = 0;
	$progress['started'] = install_pass_seconds();

	if (upgrade_2026_11_0_comment_record_counts_commented()) {

		upgrade_2026_11_0_comment_record_counts_stale();

	}

	if ($progress['failed'] > 0) {

		install_log('2026.11.0 comment record counts: ' . $progress['failed'] . ' (page, record) pair(s) could not be counted again');

	}

	if (($progress['rebuilt'] + $progress['failed']) === 0) {

		install_note('Comments: the comment counts of the form records shown on pages built in the visual designer are right, none had to be counted again.', 'work');

		return;

	}

	install_note('Comments: the comments of ' . $progress['rebuilt'] . ' form record(s) shown on pages built in the visual designer were counted again for the form lists'
		. (($progress['failed'] > 0) ? ' (' . $progress['failed'] . ' could not be, and each is counted again with its next comment or moderation)' : '') . '.', 'work');

}

// Walk 1: the pairs with record comments on a page that is not a classic
// form item view page, page by page and record by record. The records of one
// page are read in batches through idx_thread's (page_id, item_type, item_id)
// prefix, so a big comments table is not read whole again for every batch.
// What a batch's comments say (the rule of pg_comment_refresh_record_info())
// and what its counter rows say are read with one grouped query each: asked
// record by record, the newest comment makes the server read all comments of
// the page. False when the step has to stop
// (upgrade_2026_11_0_comment_record_counts_one()).
function upgrade_2026_11_0_comment_record_counts_commented() {

	$pages = db_values(
		"SELECT DISTINCT comments.page_id
		FROM comments
		INNER JOIN page ON page.page_id = comments.page_id
		WHERE
			(comments.item_type = 'submitted_form')
			AND (comments.item_id > 0)
			AND (page.page_type <> 'form item view')
		ORDER BY comments.page_id");

	foreach ($pages as $page) {

		$page = (int) $page;

		$after = 0;

		do {

			$items = db_values(
				"SELECT DISTINCT item_id
				FROM comments
				WHERE
					(page_id = '" . $page . "')
					AND (item_type = 'submitted_form')
					AND (item_id > '" . $after . "')
				ORDER BY item_id
				LIMIT 500");

			if (!$items) {

				break;

			}

			$last = (int) end($items);

			$comments = array();

			// The newest comment is the one with the latest time, the higher
			// id where two share it: both padded to one text, its last ten
			// digits are the id.
			foreach (db_items(
				"SELECT
					item_id,
					COUNT(*) AS total,
					MAX(CONCAT(LPAD(created_timestamp, 10, '0'), LPAD(id, 10, '0'))) AS newest
				FROM comments
				WHERE
					(page_id = '" . $page . "')
					AND (item_type = 'submitted_form')
					AND (item_id > '" . $after . "')
					AND (item_id <= '" . $last . "')
					AND (published = '1')
				GROUP BY item_id") as $row) {

				$comments[(int) $row['item_id']] = array((int) $row['total'], (int) substr($row['newest'], 10));

			}

			$stored = array();

			foreach (db_items(
				"SELECT
					submitted_form_id AS item_id,
					COUNT(*) AS total,
					MAX(number_of_comments) AS comments,
					MAX(newest_comment_id) AS newest
				FROM submitted_form_info
				WHERE
					(page_id = '" . $page . "')
					AND (submitted_form_id > '" . $after . "')
					AND (submitted_form_id <= '" . $last . "')
				GROUP BY submitted_form_id") as $row) {

				// Several rows for one record are never right as they are.
				$stored[(int) $row['item_id']] = ((int) $row['total'] === 1) ? array((int) $row['comments'], (int) $row['newest']) : null;

			}

			foreach ($items as $item) {

				$after = (int) $item;

				$right = isset($comments[$after]) ? $comments[$after] : array(0, 0);

				if (isset($stored[$after]) && ($stored[$after] === $right)) {

					continue;

				}

				if (!upgrade_2026_11_0_comment_record_counts_one($page, $after)) {

					return false;

				}

			}

		} while (count($items) === 500);

	}

	return true;

}

// Walk 2: the counter rows of such pages that still count comments the record
// no longer has there. Its last comment there was deleted, so walk 1 never
// meets the pair. In batches, each after the last pair the walk reached, so a
// pair that cannot be rebuilt is met once a pass.
function upgrade_2026_11_0_comment_record_counts_stale() {

	$page = 0;
	$item = 0;

	do {

		$rows = db_items(
			"SELECT DISTINCT
				submitted_form_info.page_id,
				submitted_form_info.submitted_form_id AS item_id
			FROM submitted_form_info
			INNER JOIN page ON page.page_id = submitted_form_info.page_id
			WHERE
				((submitted_form_info.number_of_comments > 0) OR (submitted_form_info.newest_comment_id > 0))
				AND (submitted_form_info.submitted_form_id > 0)
				AND (page.page_type <> 'form item view')
				AND NOT EXISTS (
					SELECT 1
					FROM comments
					WHERE
						(comments.page_id = submitted_form_info.page_id)
						AND (comments.item_type = 'submitted_form')
						AND (comments.item_id = submitted_form_info.submitted_form_id)
				)
				AND (
					(submitted_form_info.page_id > '" . $page . "')
					OR ((submitted_form_info.page_id = '" . $page . "') AND (submitted_form_info.submitted_form_id > '" . $item . "'))
				)
			ORDER BY submitted_form_info.page_id, submitted_form_info.submitted_form_id
			LIMIT 500");

		foreach ($rows as $row) {

			$page = (int) $row['page_id'];
			$item = (int) $row['item_id'];

			if (!upgrade_2026_11_0_comment_record_counts_one($page, $item)) {

				return false;

			}

		}

	} while (count($rows) === 500);

	return true;

}

// Rebuilds one pair. The time is asked after the work, and only a pass that
// put at least one pair right pauses, so the passes come to an end. When this
// step itself has used a whole budget without a single success it answers
// false and the step gives up; the time earlier steps took does not count.
// The rebuild's queries do not raise the runner's statement count, so the
// clock is asked rather than install_pass_spent().
function upgrade_2026_11_0_comment_record_counts_one($page_id, $item_id) {

	$progress = &upgrade_2026_11_0_comment_record_counts_progress();

	if (pg_comment_refresh_record_info($page_id, 'submitted_form', $item_id)) {

		$progress['rebuilt']++;
		$progress['pass']++;

	} else {

		$progress['failed']++;

	}

	if (install_pass_seconds() < install_pause_budget()) {

		return true;

	}

	if ($progress['pass'] === 0) {

		return (install_pass_seconds() - $progress['started']) < install_pause_budget();

	}

	install_pause('Comments: ' . $progress['pass'] . ' form record(s) on designed pages counted again in this pass, up to page ' . (int) $page_id . ', record ' . (int) $item_id . '.');

}

// The counts of the notes: rebuilt in this request, and rebuilt and failed in
// this pass, and the second of the pass the step began at. They never decide
// which records are left to do.
function &upgrade_2026_11_0_comment_record_counts_progress() {

	static $progress = array('rebuilt' => 0, 'pass' => 0, 'failed' => 0, 'started' => 0);

	return $progress;

}

// Share links of a design's prototype (2026.11.0, 11.0.35;
// includes/fn/prototype_links.php, prototype.php?link=...).
//
// prototype_links keeps one row per link: the design (style_id) and the draft
// it opens on (start_page_id, 0 for the design's first draft); token_hash, the
// SHA-256 of the token in the link's address, which a request is looked up by
// (unique); token_secret, the token encrypted with the site's key so that its
// maker can be shown the address again ("<ciphertext>:<iv>", empty on a site
// without a key); token_hint, its first characters for lists and log lines.
// audience is 'anyone' or 'team', VARCHAR rather than ENUM for the reason the
// price history step gives. password_hash is NULL for a link without a
// password; password_failures counts wrong answers in a row and
// password_locked_until is the end of a lock, on the row and not in the
// sign-in throttle, whose address bucket would lock sign-in. expires_at is 0
// for a team link that runs for good; created_*, revoked_* (0: not revoked),
// uses and last_used_at are unix times and counters like the other token
// links. style_id has a key: the editor lists a design's links. bundle_id
// is 0 for a design's link and the release bundle (page_bundle) whose preview
// the link shares otherwise, with style_id 0 (11.0.244 adds it where this
// step already ran).
function upgrade_2026_11_0_prototype_links() {

	// allow_comments, approval and publish_rule are the link's switches;
	// approver_name, approver_email and answer_by whom it asks and until which
	// day; pages_opened the pages opened through it as "<page id>:<unix time>,"
	// pairs, NULL none.
	install_create_table('prototype_links', "CREATE TABLE prototype_links (
		id                     INT UNSIGNED NOT NULL AUTO_INCREMENT,
		style_id               INT UNSIGNED NOT NULL DEFAULT 0,
		start_page_id          INT UNSIGNED NOT NULL DEFAULT 0,
		token_hash             CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		token_secret           TEXT NULL,
		token_hint             VARCHAR(8) NOT NULL DEFAULT '',
		audience               VARCHAR(16) NOT NULL DEFAULT 'team',
		password_hash          VARCHAR(255) NULL DEFAULT NULL,
		password_failures      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		password_locked_until  INT UNSIGNED NOT NULL DEFAULT 0,
		expires_at             INT UNSIGNED NOT NULL DEFAULT 0,
		created_by             INT UNSIGNED NOT NULL DEFAULT 0,
		created_at             INT UNSIGNED NOT NULL DEFAULT 0,
		revoked_at             INT UNSIGNED NOT NULL DEFAULT 0,
		revoked_by             INT UNSIGNED NOT NULL DEFAULT 0,
		uses                   INT UNSIGNED NOT NULL DEFAULT 0,
		last_used_at           INT UNSIGNED NOT NULL DEFAULT 0,
		bundle_id              INT UNSIGNED NOT NULL DEFAULT 0,
		allow_comments         TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
		approval               TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
		publish_rule           TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
		approver_name          VARCHAR(60) NOT NULL DEFAULT '',
		approver_email         VARCHAR(255) NOT NULL DEFAULT '',
		answer_by              DATE NULL DEFAULT NULL,
		pages_opened           TEXT NULL,
		PRIMARY KEY (id),
		UNIQUE KEY uk_token (token_hash),
		KEY idx_style (style_id),
		KEY idx_bundle (bundle_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Designs: the draft pages of a design can be shared as a clickable prototype by a link, for the team or for anyone who has it, with an expiry, an optional password and a way to revoke it, from the Visual Page Editor.', 'work');

}

// Comments on a prototype opened by its share link (2026.11.0, 11.0.225;
// includes/fn/prototype_comments.php, prototype_comment.php).
//
// prototype_comments keeps one row per comment: the link it was written on,
// the design (style_id, deleted with it), the draft page, the node (the page
// tree's _id) and the place inside the node as two percentages in
// hundredths (0-10000). parent_id is 0 for the first comment of a thread and
// the first comment's id for an answer. author_name is the name the guest
// typed, or the staff member's; user_id is 0 for a guest. body is plain
// text. created_at, resolved_at (0: open) and resolved_by are unix times and
// a user id, as on prototype_links. The guest's address is not kept.
// idx_link gives a link's comments and its open count, idx_page a page's
// comments in id order and the newest id the editor's heartbeat compares,
// idx_style the delete with the design, idx_parent a thread's answers.
//
// prototype_links.allow_comments is the link's "Allow comments", off on every
// link there is.
function upgrade_2026_11_0_prototype_comments() {

	install_create_table('prototype_comments', "CREATE TABLE prototype_comments (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		link_id      INT UNSIGNED NOT NULL DEFAULT 0,
		style_id     INT UNSIGNED NOT NULL DEFAULT 0,
		page_id      INT UNSIGNED NOT NULL DEFAULT 0,
		node_id      VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		pos_x        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		pos_y        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		parent_id    INT UNSIGNED NOT NULL DEFAULT 0,
		author_name  VARCHAR(60) NOT NULL DEFAULT '',
		user_id      INT UNSIGNED NOT NULL DEFAULT 0,
		body         TEXT NOT NULL,
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		resolved_at  INT UNSIGNED NOT NULL DEFAULT 0,
		resolved_by  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_link (link_id, resolved_at),
		KEY idx_page (page_id, id),
		KEY idx_style (style_id),
		KEY idx_parent (parent_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_add_column('prototype_links', 'allow_comments', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 0");

	install_note('Designs: a prototype share link can allow comments, so the customer who opens it can pin comments on its pages for the designer.', 'work');

}

// Two marketplace columns (2026.11.0, 11.0.37; includes/api/outbound/).
//
// marketplace_product_map.commission is the commission rate in percent the
// marketplace reports for an approved listing (Trendyol answers it with the
// approved product), NULL until one is read: 0.00 would say the marketplace
// takes nothing. It is shown beside the listing and never enters a price.
//
// marketplace_order_map.invoice_sent is when the marketplace accepted the
// invoice link of an imported package, a unix time, 0 while it has not.
//
// Code that reads either column probes it first (mp_commission_ready(),
// mp_invoice_sent_ready()): the files land before this step runs.
function upgrade_2026_11_0_marketplace_columns() {

	install_add_column('marketplace_product_map', 'commission', "DECIMAL(6,2) NULL DEFAULT NULL");
	install_add_column('marketplace_order_map', 'invoice_sent', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Marketplaces: a listing can keep the commission rate the marketplace reports for it, and an imported order can record when its invoice link was sent to the marketplace.', 'work');

}

// Feed tokens in clear in the audit trail (2026.11.0, 11.0.38;
// pg_audit_remask() in includes/fn/audit.php).
//
// Until JSON text was decoded before masking (#905), a save of the SEO
// settings stored config.product_feeds in its audit_log line as the text it
// was, whole or cut to its start, with the feed tokens inside it in clear.
// Those lines are masked again in place by today's rule; they are kept, so
// the record of who changed the SEO settings stays. A line already masked
// comes back unchanged and is not written, so the step can run again.
function upgrade_2026_11_0_audit_feed_tokens() {

	if (!install_table_exists('audit_log')) {
		install_skipped('audit_log: no table, no feed token to mask');

		return;
	}

	$masked = 0;

	foreach (db_items("SELECT id, before_json, after_json FROM audit_log WHERE (entity_type = 'settings') AND (label = 'seo')") as $row) {
		$before = pg_audit_remask($row['before_json']);
		$after = pg_audit_remask($row['after_json']);

		if (($before === $row['before_json']) && ($after === $row['after_json'])) {
			continue;
		}

		db("UPDATE audit_log SET
			before_json = " . (($before === null) ? 'NULL' : "'" . e($before) . "'") . ",
			after_json = " . (($after === null) ? 'NULL' : "'" . e($after) . "'") . "
			WHERE id = '" . (int) $row['id'] . "'");

		$masked++;
	}

	if ($masked > 0) {
		install_ran('audit_log: the feed tokens of ' . $masked . ' SEO settings line(s) masked');
	} else {
		install_skipped('audit_log: no SEO settings line keeps a feed token in clear');
	}

	install_note('Audit trail: the product feed addresses that early SEO settings lines kept in clear are masked; the lines stay.', 'work');

}

// The İYS e-mail status of a contact (2026.11.0, 11.0.39; includes/iys/).
//
// iys_email_status is what İYS (İleti Yönetim Sistemi) last said about the
// contact's address on the e-mail channel: '' not known, 'approved' or
// 'refused', written by the daily İYS job when it pushes a consent or pulls a
// refusal. A commercial campaign skips a refused address while the İYS e-mail
// switch is on. A VARCHAR, not an ENUM, so a state added later needs no step.
// Added in place where the server can; contacts grows with every form and
// order, so elsewhere the table is copied once (install_heavy_tables()).
function upgrade_2026_11_0_contact_iys_status() {

	$columns = array(
		'iys_email_status' => "VARCHAR(16) NOT NULL DEFAULT ''",
	);

	if (!install_add_columns_instant('contacts', $columns)) {

		foreach ($columns as $column => $definition) {

			install_add_column('contacts', $column, $definition);

		}

	}

	install_note('Contacts: a column keeps what İYS last said about each address on the e-mail channel. It stays empty until an İYS account is set up.', 'work');

}

// A marketplace's own catalogue, kept for matching (2026.11.0, 11.0.40;
// includes/api/outbound/remote_products.php).
//
// One row per product the store sells on the marketplace, read from the
// marketplace a page at a time when the operator asks. remote_code is what a
// marketplace_product_map row for it would carry (n11: the seller's stock
// code), so a match is that row written. The suggestion columns hold which
// shop product the row most likely is, with its score, reason and whether it
// is sure; dismissed says the operator answered that the shop does not sell
// it. fetched_timestamp is the read that last saw the row: a read that ends
// removes the rows it did not see, the products the store took off there.
//
// remote_code compares byte for byte. The seller types these codes, and under
// the table's case- and accent-blind collation "ABC-1" and "abc-1", or
// "ŞAPKA-01" and "SAPKA-01", were one row: the second product's title,
// barcode and price overwrote the first's under the first's code, and a match
// accepted on that row sent a shop product's stock to the wrong listing.
//
// The unique key covers the first 191 characters of the code, for the same
// reason marketplace_product_map.idx_code does: the whole column is past the
// index limit of the older row formats.
function upgrade_2026_11_0_marketplace_remote_products() {

	install_create_table('marketplace_remote_products', "CREATE TABLE marketplace_remote_products (
		id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
		account_id           INT UNSIGNED NOT NULL DEFAULT 0,
		remote_code          VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
		remote_id            VARCHAR(64) NOT NULL DEFAULT '',
		group_code           VARCHAR(255) NOT NULL DEFAULT '',
		barcode              VARCHAR(64) NOT NULL DEFAULT '',
		title                VARCHAR(500) NOT NULL DEFAULT '',
		image_url            TEXT NULL,
		price                INT NOT NULL DEFAULT 0,
		quantity             INT NOT NULL DEFAULT 0,
		remote_status        VARCHAR(60) NOT NULL DEFAULT '',
		suggested_product_id INT UNSIGNED NOT NULL DEFAULT 0,
		suggestion_score     TINYINT UNSIGNED NOT NULL DEFAULT 0,
		suggestion_reason    VARCHAR(20) NOT NULL DEFAULT '',
		suggestion_sure      TINYINT NOT NULL DEFAULT 0,
		dismissed            TINYINT NOT NULL DEFAULT 0,
		fetched_timestamp    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY idx_code (account_id, remote_code(191)),
		KEY idx_suggested (account_id, suggested_product_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Marketplaces: the products a store sells on a marketplace can be read in and matched to this shop\'s products in bulk, with suggestions, on the new Marketplace products screen.', 'work');

}

// Sign-in with a passkey alone (2026.11.0, 11.0.41; includes/fn/passkeys.php).
//
// config.passkey_signin is the Security card's switch for the "Sign in with a
// passkey" button on the sign-in screens (PASSKEY_SIGNIN). Off by default: an
// upgraded site keeps its sign-in screen as it is until a manager turns the
// button on.
// A session opened with a passkey names it (auth_tokens.passkey_id, 0 for any
// other sign-in), so the account page can show it beside the session and
// removing the passkey ends the sessions it opened. No foreign key: a token
// row outlives nothing it points at, and a removed passkey takes its rows
// along itself (pg_passkey_remove()).
function upgrade_2026_11_0_session_passkey() {

	install_add_column('auth_tokens', 'passkey_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('auth_tokens', 'idx_passkey', "INDEX idx_passkey (passkey_id)");

	install_note('My Account › Security names the passkey a session was opened with; removing a passkey signs out the sessions it opened.', 'work');

}

function upgrade_2026_11_0_passkey_signin() {

	install_add_column('config', 'passkey_signin', "TINYINT NOT NULL DEFAULT 0");

	install_note('Site Settings › Accounts and sign-in: a switch offers sign-in with a passkey alone on the sign-in screens. It starts off.', 'work');

}

// A campaign made from an order_delivered profile copies the profile's action
// into email_campaigns.action. 11.0.20 widened only the profiles' enum, so
// such a campaign was stored with action ''. The list is read first and only
// widened, so a value another step added stays; the default and the null rule
// are kept as they are.
function upgrade_2026_11_0_delivered_campaigns() {

	$action = install_column_info('email_campaigns', 'action');

	if (!upgrade_2026_11_0_action_is_enum($action)) {

		return;

	}

	if (strpos((string) $action['Type'], "'order_delivered'") !== false) {

		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'email_campaigns.action order_delivered')));

	} else {

		preg_match_all("/'((?:[^']|'')*)'/", (string) $action['Type'], $matches);

		$values = $matches[1];
		$values[] = 'order_delivered';

		$definition = "ENUM('" . implode("','", $values) . "')"
			. ((($action['Null'] ?? '') === 'YES') ? ' NULL' : ' NOT NULL')
			. (($action['Default'] !== null) ? " DEFAULT '" . e((string) $action['Default']) . "'" : '');

		install_modify_column('email_campaigns', 'action', $definition);

	}

	install_note('E-mail campaigns: a campaign started by an "order delivered" profile now keeps its action, and the order shipped and order delivered e-mails can show ^^tracking_numbers^^, ^^carrier_name^^ and ^^tracking_url^^.', 'work');

}

// marketplace_product_map.remote_code compares byte for byte (2026.11.0,
// 11.0.44; includes/api/outbound/orders.php, product_matches.php).
//
// Under the table's case- and accent-blind collation "ABC-1" and "abc-1" were
// one code: an order line for one was matched to the product mapped under the
// other, and stock went to the wrong listing. utf8mb4_bin, as
// marketplace_remote_products.remote_code already is. The order import still
// falls back to the case-blind match when exactly one mapping answers, and the
// shop view's search names the case-blind collation itself.
//
// The type and default stay as 2026.4.4 made them; idx_code (191 characters)
// is rebuilt by the MODIFY. A column already in utf8mb4_bin is left alone.
function upgrade_2026_11_0_marketplace_map_code_bin() {

	if (install_table_exists('marketplace_product_map')) {

		$column = db_item("SHOW FULL COLUMNS FROM marketplace_product_map WHERE Field = 'remote_code'");

		if (is_array($column) && isset($column['Collation']) && ($column['Collation'] === 'utf8mb4_bin')) {

			install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'marketplace_product_map.remote_code (utf8mb4_bin)')));

		} else {

			install_modify_column('marketplace_product_map', 'remote_code',
				"VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT ''", false);

		}

	}

	install_note(lang('Marketplaces: product codes that differ only in upper and lower case are now told apart, so an order finds the right product.'));

}

// How long the audit trail keeps its lines (2026.11.0, 11.0.47;
// includes/fn/privacy_retention.php, the Security screen's Audit Trail card).
// Years, 2 by default; 0 keeps every line. The general job removes older
// lines once a day, and the consent log's history past three years with
// them (the newest answer of each person, channel and purpose stays).
function upgrade_2026_11_0_audit_retention() {

	install_add_column('config', 'audit_log_retention_years', "TINYINT UNSIGNED NOT NULL DEFAULT 2");

	install_note(lang('The audit trail keeps its lines for 2 years and the consent log for 3; older lines are removed every day. You can change the first one under Audit Trail in Site Settings.'));

}

// Guest parcel lookup (2026.11.0, 11.0.45; track_shipment.php,
// includes/fn/shipment_lookup.php). No schema change: the step only tells the
// operator the page exists and how to put it in front of customers, since no
// menu or page links to it on its own. The "Kargo Yola Çıktı" e-mail of the
// Turkish starter site is left as it is.
function upgrade_2026_11_0_shipment_lookup() {

	install_note(lang('Customers without an account can look up their parcel with the order number and the billing e-mail. The page appears where you link to it.'));

}

// The KVKK notice at checkout (2026.11.0, 11.0.48; includes/fn/legal_documents.php).
// The page holding the store's KVKK notice (0: no notice link) on the config
// row, and the explicit consent sentence (no row: no consent box) in
// config_text, a name/value table for long settings texts
// (includes/fn/config_text.php). The config row has no room left for another
// TEXT column on MySQL 8.0 (tests/innodb_test.php keeps room for ten), and
// the notice itself is a page of the site for the same reason. The answer is
// kept in order_documents as type kvkk, which 11.0.1 created.
function upgrade_2026_11_0_kvkk_notice() {

	install_add_column('config', 'ecommerce_kvkk_page_id', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_create_table('config_text', "CREATE TABLE config_text (
		name                VARCHAR(64) NOT NULL,
		value               TEXT NULL,
		PRIMARY KEY (name)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Checkout legal documents: a link to your KVKK notice page and an optional explicit consent box can be shown at checkout under Site Settings, Ecommerce, Legal Documents. Nothing changes until a page or a consent sentence is chosen there.', 'work');

}

// The rule behind the "price before the discount" (2026.11.0, 11.0.49;
// includes/fn/price_history.php, Settings › Ecommerce › Reference Price).
// TEXT, as every new config column (no VARCHAR on config); NULL reads as the
// 30-day lowest, so the step writes no rows.
function upgrade_2026_11_0_reference_price_rule() {

	install_add_column('config', 'ecommerce_reference_price_rule', "TEXT DEFAULT NULL");

	install_note(lang('You choose which price stands beside a discount as the earlier one: the lowest of the last 30 days, of the last 10 days, or the compare-at price of the product.'));

}

// Large image previews in search results (2026.11.0, 11.0.51;
// includes/fn/seo.php, Site Settings › SEO › Search Engine Optimization).
//
// max_image_preview_large adds max-image-preview:large to the robots meta tag
// of every indexed page (pg_page_robots_content()), which lets Google show a
// page's large picture in Discover and in results; a noindex page never gets
// it. It starts off, so a running site writes exactly what it wrote before
// until the operator switches it on; a new site gets it on from the
// installer, after this step.
function upgrade_2026_11_0_max_image_preview() {

	install_add_column('config', 'max_image_preview_large', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 0");

	install_note('SEO: pages can now let search engines show their pictures large (max-image-preview:large in the robots meta tag), under Site Settings › SEO › Search Engine Optimization. It stays off on this site until switched on.', 'work');

}

// The PayPal Checkout payment driver on the Orders v2 API (2026.11.0, 11.0.50;
// includes/payments/paypal.php).
//
// orders.payment_method is an ENUM and the connection runs without strict
// mode, so a method outside the list is stored as '': an order paid with the
// driver would lose its method, and with it its refund through the driver.
// 'PayPal Checkout' is appended to the list the column already has, as 4.48
// appended 'Pay With Iyzico'; 'PayPal Express Checkout' stays the classic
// code. Nullability and default are copied from the column as it is. The
// driver keeps its keys in connect_apps, so no other column is needed.
function upgrade_2026_11_0_paypal_checkout() {

	$column = install_column_info('orders', 'payment_method');

	if (!is_array($column)) {

		install_skipped(lang('orders.payment_method does not exist, skipped'));

	} elseif (stripos((string) $column['Type'], "'PayPal Checkout'") !== false) {

		install_skipped(lang('orders.payment_method already knows about PayPal Checkout'));

	} elseif (preg_match('/^enum\((.*)\)$/is', trim((string) $column['Type']), $enum_match)) {

		$nullable = (strtoupper((string) $column['Null']) === 'YES');
		$default  = ($column['Default'] === null) ? ($nullable ? 'NULL' : "''") : "'" . e((string) $column['Default']) . "'";

		install_modify_column('orders', 'payment_method',
			"ENUM(" . $enum_match[1] . ",'PayPal Checkout') " . ($nullable ? 'NULL' : 'NOT NULL') . " DEFAULT " . $default);

	} else {

		install_skipped(lang('orders.payment_method is not an ENUM, skipped'));

	}

	install_note('PayPal can now take payments on its Checkout (Orders v2) API: the visitor approves the payment on PayPal\'s page and the store takes it on the way back. Turn on "PayPal Checkout" in the Ecommerce settings with the REST app\'s client ID and secret; "PayPal Express Checkout" keeps working as before.', 'work');

}

// Redirect to the main host (2026.11.0, 11.0.52; pg_main_host_redirect_url()
// in includes/fn/seo.php, get_page.php, Site Settings › SEO).
//
// main_host_redirect answers a page request that arrived on another host name
// (www.example.com for example.com, or the other way round) with a 301 to the
// same path on config.hostname, so search engines see one copy of each page.
// Only GET and HEAD page renders, never an IP address or localhost; the panel,
// the API, health.php, cron, webhooks and file downloads are left alone. It
// starts off on every site, new ones included: a site reached by an
// unexpected name would otherwise send its visitors to a name that may not
// resolve yet.
function upgrade_2026_11_0_main_host_redirect() {

	install_add_column('config', 'main_host_redirect', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 0");

	install_note(lang('Visitors who open the site with another address of yours, such as with or without www, can be sent to the main one. It stays off until you switch it on.'));

}
// The author of a record page's BlogPosting (2026.11.0, 11.0.53;
// includes/fn/seo.php, the custom form's settings). One word per form:
// contact (the record's linked contact, as before), organization (the site
// with its address) or field:<form_field_id> (a field of the form holds the
// name). The default keeps every form's output as it was.
function upgrade_2026_11_0_blogposting_author() {

	install_add_column('custom_form_pages', 'schema_author', "VARCHAR(64) NOT NULL DEFAULT 'contact'");

	install_note('Custom forms: the author named in the structured data of a record page is now chosen per form in the form settings, next to Enable Pretty URLs: the contact of the record as before, the site as an organization, or a field of the form. Nothing changes until a form picks one.', 'work');

}
// The schema type of a custom form's record pages (2026.11.0, 11.0.55;
// includes/fn/seo.php, the custom form's settings): BlogPosting, Article,
// NewsArticle, or none for no record block. The default keeps every form's
// output as it was.
function upgrade_2026_11_0_record_schema_type() {

	install_add_column('custom_form_pages', 'schema_type', "VARCHAR(32) NOT NULL DEFAULT 'BlogPosting'");

	install_note('Custom forms: the structured data type of a record page is now chosen per form in the form settings: BlogPosting as before, Article, NewsArticle, or None to leave the page\'s own structured data as its only description. Nothing changes until a form picks one.', 'work');

}
// Pairing codes for team devices (2026.11.0, 11.0.70; includes/api/pairing.php).
//
// A person signed in to the panel shows a one-time code as a QR; the team app
// scans it and exchanges it at POST /auth/pair for a device session. A code
// lives five minutes and works once. Only its HMAC is kept (code_hash), so a
// copy of the table signs nobody in. Rows are bound to the person and to the
// device application; device_id is the session the exchange made.
function upgrade_2026_11_0_api_device_pairings() {

	install_create_table('api_device_pairings', "CREATE TABLE api_device_pairings (
		id INT UNSIGNED NOT NULL AUTO_INCREMENT,
		app_id INT UNSIGNED NOT NULL DEFAULT 0,
		user_id INT UNSIGNED NOT NULL DEFAULT 0,
		code_hash CHAR(64) NOT NULL DEFAULT '',
		created_timestamp INT UNSIGNED NOT NULL DEFAULT 0,
		expires_timestamp INT UNSIGNED NOT NULL DEFAULT 0,
		used_timestamp INT UNSIGNED NOT NULL DEFAULT 0,
		device_id INT UNSIGNED NOT NULL DEFAULT 0,
		created_ip VARCHAR(45) NOT NULL DEFAULT '',
		PRIMARY KEY (id),
		UNIQUE KEY idx_code_hash (code_hash),
		KEY idx_user (user_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Team devices can now be paired by scanning a code the person shows in the panel, without typing a password on the phone.', 'work');

}

// Incoming e-mail into Workspace channels (2026.11.0, 11.0.82; the parser is
// includes/fn/mail_parse.php, docs/memory/workspace/mail-tables.md).
//
// ws_mail_boxes is a mailbox the site reads (address, transport, its settings
// with the password sealed by pg_connect_seal(), the channel its mail lands
// in, where the IMAP read stopped, the last check). ws_mail_conversations is
// one conversation with one sender: its card message in the channel (the
// thread is that message's replies), the customer it matched, status,
// assignee and the response times. ws_mail_items is every mail in and out of
// a conversation; rfc_message_hash (SHA-256 of the Message-ID, or of the raw
// mail when it has none) is unique per box, so a mail fetched twice is kept
// once. ws_messages and ws_message_forwards learn the sender kind 'mail'
// (sender_id the ws_mail_items row). Nothing is read until a box is added.
function upgrade_2026_11_0_workspace_mail() {

	// transport names WhatsApp and SMS beside the mail transports;
	// sent_uidvalidity and sent_last_uid: where the read of the Sent folder
	// stopped, 0 not read yet.
	install_create_table('ws_mail_boxes', "CREATE TABLE ws_mail_boxes (
		id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
		name             VARCHAR(100) NOT NULL DEFAULT '',
		address          VARCHAR(255) NOT NULL DEFAULT '',
		transport        ENUM('imap','graph','gmail','push','whatsapp','sms') NOT NULL DEFAULT 'imap',
		settings         TEXT NULL,
		folder           VARCHAR(255) NOT NULL DEFAULT 'INBOX',
		after_fetch      ENUM('seen','move') NOT NULL DEFAULT 'seen',
		channel_id       INT UNSIGNED NOT NULL DEFAULT 0,
		reply_via        ENUM('box','site','connection') NOT NULL DEFAULT 'box',
		auto_reply       TINYINT(1) NOT NULL DEFAULT 0,
		auto_reply_text  TEXT NULL,
		enabled          TINYINT(1) NOT NULL DEFAULT 1,
		uidvalidity      INT UNSIGNED NOT NULL DEFAULT 0,
		last_uid         INT UNSIGNED NOT NULL DEFAULT 0,
		checked_at       INT UNSIGNED NOT NULL DEFAULT 0,
		ok_at            INT UNSIGNED NOT NULL DEFAULT 0,
		last_error       VARCHAR(255) NOT NULL DEFAULT '',
		created_by       INT UNSIGNED NOT NULL DEFAULT 0,
		created_at       INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at       INT UNSIGNED NOT NULL DEFAULT 0,
		sent_uidvalidity INT UNSIGNED NOT NULL DEFAULT 0,
		sent_last_uid    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_channel (channel_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	// customer_phone: the number of a WhatsApp or SMS conversation; priority: 1
	// Low, 2 Normal, 3 High, 4 Urgent; source: the door it came in by, source_id
	// that door's row.
	install_create_table('ws_mail_conversations', "CREATE TABLE ws_mail_conversations (
		id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
		box_id          INT UNSIGNED NOT NULL DEFAULT 0,
		channel_id      INT UNSIGNED NOT NULL DEFAULT 0,
		message_id      INT UNSIGNED NOT NULL DEFAULT 0,
		subject         VARCHAR(255) NOT NULL DEFAULT '',
		customer_email  VARCHAR(255) NOT NULL DEFAULT '',
		customer_name   VARCHAR(255) NOT NULL DEFAULT '',
		contact_id      INT UNSIGNED NOT NULL DEFAULT 0,
		user_id         INT UNSIGNED NOT NULL DEFAULT 0,
		status          ENUM('open','waiting','closed') NOT NULL DEFAULT 'open',
		assignee_id     INT UNSIGNED NOT NULL DEFAULT 0,
		first_in_at     INT UNSIGNED NOT NULL DEFAULT 0,
		first_reply_at  INT UNSIGNED NOT NULL DEFAULT 0,
		last_in_at      INT UNSIGNED NOT NULL DEFAULT 0,
		last_out_at     INT UNSIGNED NOT NULL DEFAULT 0,
		closed_at       INT UNSIGNED NOT NULL DEFAULT 0,
		created_at      INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at      INT UNSIGNED NOT NULL DEFAULT 0,
		customer_phone  VARCHAR(20) NOT NULL DEFAULT '',
		priority        TINYINT UNSIGNED NOT NULL DEFAULT 2,
		source          VARCHAR(10) NOT NULL DEFAULT 'mail',
		source_id       INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_box (box_id, status, last_in_at),
		KEY idx_channel (channel_id),
		KEY idx_message (message_id),
		KEY idx_contact (contact_id),
		KEY idx_assignee (assignee_id, status),
		KEY idx_box_phone (box_id, customer_phone),
		KEY idx_user (user_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	// send_state: '' for incoming mail, else queued, sent, failed or later, with
	// send_error the queue's reason, outbox_id the waiting mail_outbox row and
	// send_at the chosen time. body_html: the cleaned HTML part; blocked_at:
	// kept from a blocked sender, 0 not; invitation: the calendar part as JSON;
	// draft_files and draft_app_id: a draft's file ids and the application that
	// kept it; sent_app_id: the application that sent it, 0 a person.
	install_create_table('ws_mail_items', "CREATE TABLE ws_mail_items (
		id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
		box_id           INT UNSIGNED NOT NULL DEFAULT 0,
		conversation_id  INT UNSIGNED NOT NULL DEFAULT 0,
		message_id       INT UNSIGNED NOT NULL DEFAULT 0,
		direction        ENUM('in','out') NOT NULL DEFAULT 'in',
		rfc_message_id   VARCHAR(255) NOT NULL DEFAULT '',
		rfc_message_hash CHAR(64) NOT NULL DEFAULT '',
		in_reply_to      VARCHAR(255) NOT NULL DEFAULT '',
		reference_ids    TEXT NULL,
		from_email       VARCHAR(255) NOT NULL DEFAULT '',
		from_name        VARCHAR(255) NOT NULL DEFAULT '',
		to_list          TEXT NULL,
		cc_list          TEXT NULL,
		subject          VARCHAR(255) NOT NULL DEFAULT '',
		body_text        MEDIUMTEXT NULL,
		auth             ENUM('pass','fail','none') NOT NULL DEFAULT 'none',
		raw_path         VARCHAR(255) NOT NULL DEFAULT '',
		refused_files    TEXT NULL,
		user_id          INT UNSIGNED NOT NULL DEFAULT 0,
		sent_at          INT UNSIGNED NOT NULL DEFAULT 0,
		created_at       INT UNSIGNED NOT NULL DEFAULT 0,
		bcc_list         TEXT NULL,
		send_state       VARCHAR(8) NOT NULL DEFAULT '',
		send_error       VARCHAR(500) NOT NULL DEFAULT '',
		outbox_id        INT UNSIGNED NOT NULL DEFAULT 0,
		body_html        MEDIUMTEXT NULL,
		blocked_at       INT UNSIGNED NOT NULL DEFAULT 0,
		invitation       TEXT NULL,
		draft_files      TEXT NULL,
		draft_app_id     INT UNSIGNED NOT NULL DEFAULT 0,
		send_at          INT UNSIGNED NOT NULL DEFAULT 0,
		sent_app_id      INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uq_box_message (box_id, rfc_message_hash),
		KEY idx_conversation (conversation_id, id),
		KEY idx_sender (box_id, from_email(191), created_at),
		KEY idx_created (created_at),
		KEY idx_later (send_state, send_at),
		KEY idx_conversation_direction (conversation_id, direction, id),
		KEY idx_box_blocked (box_id, blocked_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	// An enum is widened only when it does not carry the value yet, so a
	// second run does not rebuild the tables for nothing.
	$widen = function ($table, $column, $value, $definition) {

		$info = install_column_info($table, $column);

		if (is_array($info) && (strpos((string) $info['Type'], "'" . $value . "'") === false)) {
			install_modify_column($table, $column, $definition);
		} else {
			install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => $table . '.' . $column . ' ' . $value)));
		}
	};

	$widen('ws_messages', 'sender_kind', 'mail', "ENUM('user','app','system','guest','mail') NOT NULL DEFAULT 'user'");
	$widen('ws_message_forwards', 'source_sender_kind', 'mail', "ENUM('user','app','system','guest','mail') NOT NULL DEFAULT 'user'");

	install_note('Workspace: the tables for incoming e-mail are added (mailboxes, conversations and the mails in them). Nothing is read until a mailbox is added in the Workspace settings.', 'work');

}

// Product bundles (2026.11.0, 11.0.54; includes/fn/bundles.php, the product
// screen's contents card).
//
// A bundle is a products row with bundle = 1 whose contents are other
// products in fixed whole quantities (product_bundle_items). Its
// inventory_quantity is a cache of what its components allow, and with
// bundle_pricing = 'sum' its price is the components' sum less
// bundle_discount_bp basis points. order_item_components and
// erp_invoice_item_components keep the contents a sold line had, so a later
// edit of the bundle never changes an old order or invoice. One bundle line
// writes one stock move per component, so the ledger's unique key widens to
// (kind, line_id, product_id): the new key goes in before the old one goes,
// and every existing row stays unique because a line has one product.
function upgrade_2026_11_0_product_bundles() {

	$columns = array(
		'bundle'             => "TINYINT(1) NOT NULL DEFAULT 0",
		'bundle_pricing'     => "ENUM('fixed','sum') NOT NULL DEFAULT 'fixed'",
		'bundle_discount_bp' => "SMALLINT UNSIGNED NOT NULL DEFAULT 0",
	);

	if (!install_add_columns_instant('products', $columns)) {

		foreach ($columns as $column => $definition) {

			install_add_column('products', $column, $definition);

		}

	}

	install_create_table('product_bundle_items', "CREATE TABLE product_bundle_items (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		bundle_id   INT UNSIGNED NOT NULL DEFAULT 0,
		product_id  INT UNSIGNED NOT NULL DEFAULT 0,
		quantity    INT UNSIGNED NOT NULL DEFAULT 1,
		sort_order  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_bundle_product (bundle_id, product_id),
		KEY idx_product (product_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	// stock_taken: the units the sale took from the stock; stock_returned: those
	// a cancel put back. NULL is not recorded. unit_price: the price of the part
	// itself at the sale, 0 not kept. product_title: the name it was sold under,
	// '' not kept.
	install_create_table('order_item_components', "CREATE TABLE order_item_components (
		id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
		order_id       INT UNSIGNED NOT NULL DEFAULT 0,
		order_item_id  INT UNSIGNED NOT NULL DEFAULT 0,
		product_id     INT UNSIGNED NOT NULL DEFAULT 0,
		quantity       INT UNSIGNED NOT NULL DEFAULT 1,
		unit_cost      BIGINT NOT NULL DEFAULT 0,
		stock_taken    INT UNSIGNED NULL DEFAULT NULL,
		stock_returned INT UNSIGNED NULL DEFAULT NULL,
		unit_price     BIGINT NOT NULL DEFAULT 0,
		product_title  VARCHAR(255) NOT NULL DEFAULT '',
		PRIMARY KEY (id),
		KEY idx_order_item (order_item_id),
		KEY idx_order (order_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('erp_invoice_item_components', "CREATE TABLE erp_invoice_item_components (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		invoice_id  INT UNSIGNED NOT NULL DEFAULT 0,
		line_id     INT UNSIGNED NOT NULL DEFAULT 0,
		product_id  INT UNSIGNED NOT NULL DEFAULT 0,
		quantity    INT UNSIGNED NOT NULL DEFAULT 1,
		PRIMARY KEY (id),
		KEY idx_line (line_id),
		KEY idx_invoice (invoice_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	if (install_table_exists('erp_stock_moves')) {

		install_add_index('erp_stock_moves', 'uniq_line_product', "UNIQUE KEY uniq_line_product (kind, line_id, product_id)");

		if (install_index_exists('erp_stock_moves', 'uniq_line_product')) {

			install_drop_index('erp_stock_moves', 'uniq_line');

		}

	}

	install_note('Products: a product can now be a bundle of other products, sold as one item. Its stock follows its contents and its price can be the sum of their prices less a discount.', 'work');

}

// Transcripts of Workspace voice messages (2026.11.0, 11.0.89;
// includes/workspace/voice.php).
//
// ws_voice holds one row per recording, by the file it travels in (a copy of
// the message in a discussion shares the file and reads the same row):
// message_id is the message it was posted with, duration_ms and peaks (the
// waveform levels, one character each) are what the player draws, status is
// '' (never asked), queued, running, done, failed or skipped, transcript the
// machine text kept apart from the person's own words, with the language,
// provider and model that wrote it. ws_channels.voice_access follows
// ai_access: 0 goes with the kind of channel (public yes, private no), 1 a
// manager allowed it, 2 not allowed. config holds whether the site's own
// connection to an OpenAI-compatible /audio/transcriptions endpoint is on and
// the time a failed call holds the queue back to; its texts (base address,
// model, the encrypted key, the last error) are config_text rows, as the
// config row has no room for more long columns.
function upgrade_2026_11_0_workspace_voice() {

	install_create_table('ws_voice', "CREATE TABLE ws_voice (
		id INT UNSIGNED NOT NULL AUTO_INCREMENT,
		file_id INT UNSIGNED NOT NULL DEFAULT 0,
		message_id INT UNSIGNED NOT NULL DEFAULT 0,
		channel_id INT UNSIGNED NOT NULL DEFAULT 0,
		duration_ms INT UNSIGNED NOT NULL DEFAULT 0,
		peaks VARCHAR(255) NOT NULL DEFAULT '',
		status VARCHAR(16) NOT NULL DEFAULT '',
		transcript MEDIUMTEXT NULL,
		language VARCHAR(16) NOT NULL DEFAULT '',
		provider VARCHAR(100) NOT NULL DEFAULT '',
		model VARCHAR(100) NOT NULL DEFAULT '',
		attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
		error VARCHAR(255) NOT NULL DEFAULT '',
		created_at INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at INT UNSIGNED NOT NULL DEFAULT 0,
		transcribed_at INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY idx_file (file_id),
		KEY idx_message (message_id),
		KEY idx_status (status, id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_add_column('ws_channels', 'voice_access', "TINYINT UNSIGNED NOT NULL DEFAULT 0");

	install_add_column('config', 'ws_voice_enabled', "TINYINT(1) NOT NULL DEFAULT 0");
	install_add_column('config', 'ws_voice_hold_until', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Workspace: voice messages can be written out as text by a transcription service with the site\'s own key, once an administrator switches it on in the Workspace settings; private channels only where their manager allows it.', 'work');

}

// The preamble an MCP agent may be sent (2026.11.0, 11.0.111;
// includes/workspace/mcp_agent.php).
//
// A server that is an agent itself (ws_mcp_servers.agent_tool) gets the
// message alone. ws_mcp_servers.agent_preamble, when an administrator turns
// it on for the server, puts a short preamble before it: the site, the time,
// who asked, the channel or task by name, the language of the answer and the
// assistant rules, with the message inside a data block. 0 for every server,
// so nothing an agent is sent changes until somebody turns it on.
function upgrade_2026_11_0_workspace_mcp_preamble() {

	install_add_column('ws_mcp_servers', 'agent_preamble', "TINYINT(1) NOT NULL DEFAULT 0 AFTER agent_tool");

	install_note('Workspace: an MCP server that is an agent itself can be told about the site before each message: the site, who asked, the channel or task by name, the language to answer in and the rules Pinegrap AI follows. It is off for every server until an administrator turns it on.', 'work');

}

// The version of the prompt rules each AI request ran with (2026.11.0,
// 11.0.112; pg_ai_prompt_version(), includes/fn/ai_prompts.php). The version
// is derived from the rules' text, so the text behind it is read from the
// code's history. Rows written before this step keep '' and show as unknown.
function upgrade_2026_11_0_ai_prompt_version() {

	install_add_column('ws_ai_requests', 'prompt_version', "VARCHAR(16) NOT NULL DEFAULT ''");

	install_note('Workspace: every request to an AI assistant now keeps the version of the rules its prompt ran with, shown in Claude\'s settings card and in the assistant requests the API returns. Earlier requests show it as unknown.', 'work');

}

// Card security codes are never stored (2026.11.0, 11.0.56). The checkout
// kept the code in clear on an order placed without a payment gateway, and a
// masked one on a gateway order; both are emptied here. Data only, no schema
// change; WHERE <> '' makes a second run change nothing. Card numbers of
// processed orders are masked by the general job (pg_order_card_data_sweep()),
// which decrypts each one.
function upgrade_2026_11_0_card_security_codes() {

	db("UPDATE orders SET card_verification_number = '' WHERE card_verification_number <> ''");

	$cleared = max(0, (int) mysqli_affected_rows(db::$con));

	install_note(lang(array('string' => 'Orders: card security codes are no longer stored; {var:1} stored code(s) were removed. Card numbers of exported and cancelled orders are cut to their last four digits.', 'vars' => $cleared)), ($cleared > 0) ? 'tell' : 'work');

}

// Photo reviews (2026.11.0, 11.0.57; includes/fn/reviews.php, Site Settings ›
// Commerce). review_photos lets a product review carry one image; a review
// thread asks only this switch, not the page's attachment switch. It starts
// off, so a running site takes no file on a review until it is switched on;
// files already attached stay.
function upgrade_2026_11_0_review_photos() {

	install_add_column('config', 'review_photos', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 0");

	install_note('Commerce: a product review can now carry a photo when Photo Reviews is switched on under Site Settings, Commerce. It is off on this site, and from now on a review takes no other file.', 'work');

}
// The share image field of a custom form's record pages (2026.11.0, 11.0.18;
// pg_resolve_submitted_form_og_image() in includes/fn/seo.php): a file field
// of the form whose upload becomes the page's og:image and BlogPosting image,
// before the RSS media field. 0 keeps every form's output as it was.
function upgrade_2026_11_0_record_share_image_field() {

	install_add_column('custom_form_pages', 'share_image_field_id', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Custom forms: the share picture of a record page can now come from a file field chosen in the form settings, before the RSS media field. Nothing changes until a form picks one.', 'work');

}

// The assistant a discussion follows (2026.11.0, 11.0.113;
// includes/workspace/threads.php). ws_threads.follow_agent names the agent
// that answers every later person's message in the discussion without its
// @name: 'claude', 'ai' or 'mcp:<server id>'; '' follows nobody. 64
// characters leave room for longer agent keys without a MODIFY. Every
// existing discussion starts with '', so nothing answers until an assistant
// is asked there again.
function upgrade_2026_11_0_workspace_thread_follow() {

	install_add_column('ws_threads', 'follow_agent', "VARCHAR(64) NOT NULL DEFAULT ''");

	install_note(lang('Workspace: an assistant you asked in a discussion now answers the later messages there without being named again.'));

}

// Saved replies (2026.11.0, 11.0.114; includes/workspace/saved_replies.php).
// ws_saved_replies holds the texts a person picks with ; in the Workspace
// composer, each under its shortcut. scope is 'personal' for every row this
// release writes; it is there now so that team replies come later without a
// second change to this table or a rebuild of uq_shortcut, which keeps a
// shortcut once per person and scope; its left column user_id also finds a
// person's rows, so the table has no index of user_id alone. body keeps {customer} and {order} as
// typed: they are filled when the reply is put in, so no customer data is
// stored. The rows go with their user (delete_users.php, edit_user.php).
function upgrade_2026_11_0_workspace_saved_replies() {

	install_create_table('ws_saved_replies', "CREATE TABLE ws_saved_replies (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		user_id      INT UNSIGNED NOT NULL DEFAULT 0,
		scope        VARCHAR(16) NOT NULL DEFAULT 'personal',
		shortcut     VARCHAR(32) NOT NULL DEFAULT '',
		title        VARCHAR(100) NOT NULL DEFAULT '',
		body         TEXT NULL,
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uq_shortcut (user_id, scope, shortcut)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: the table for saved replies is added: texts a person keeps under a short word and puts into a message. It stays empty until somebody saves a reply.', 'work');

}

// ws_saved_replies without idx_user (2026.11.0, 11.0.238). A database that
// ran 11.0.114 before the index left that step has KEY idx_user (user_id);
// uq_shortcut (user_id, scope, shortcut) starts with the same column and
// answers every lookup it served, so the duplicate is dropped. Nothing is
// done where the table or the index is absent.
function upgrade_2026_11_0_ws_saved_replies_cleanup() {

	if (install_table_exists('ws_saved_replies') && install_index_exists('ws_saved_replies', 'uq_shortcut')) {
		install_drop_index('ws_saved_replies', 'idx_user');
	}

}

// The checkout page an order was placed from (2026.11.0, 11.0.120;
// includes/fn/order_completion.php). orders.checkout_page_id is written when
// the visitor is sent to the payment service and when the order completes, so
// a payment service's message that completes the order later sends the receipt
// and applies the auto-registration switch of that page. Orders started before
// this step keep 0: a plain-text receipt and no account link.
function upgrade_2026_11_0_order_checkout_page() {

	install_add_column('orders', 'checkout_page_id', "INT UNSIGNED NOT NULL DEFAULT 0");

}

// The legal documents a visitor accepted before being sent to the payment
// service (2026.11.0, 11.0.121; includes/fn/order_completion.php).
// orders.legal_acceptance holds JSON {"types": [...], "ip": "...",
// "user_agent": "...", "at": <unix>}: the ticked boxes, the visitor's address
// and browser and when. A payment service's message that completes the order
// after the visitor left stores the documents with these instead of its own
// request's. NULL (orders started before this step) falls back to the two
// required documents accepted, no KVKK consent, the order's IPv4 address.
function upgrade_2026_11_0_order_legal_acceptance() {

	install_add_column('orders', 'legal_acceptance', "TEXT NULL");

}

// The PayTR payment driver (2026.11.0, 11.0.122; includes/payments/paytr.php).
//
// orders.payment_method is an ENUM and the connection runs without strict
// mode, so a method outside the list is stored as '': 'PayTR' is appended to
// the list the column already has, as 11.0.50 appended 'PayPal Checkout'.
// Nullability and default are copied from the column as it is. The driver
// keeps its keys in connect_apps, so no other column is needed.
function upgrade_2026_11_0_paytr() {

	$column = install_column_info('orders', 'payment_method');

	if (!is_array($column)) {

		install_skipped(lang('orders.payment_method does not exist, skipped'));

	} elseif (stripos((string) $column['Type'], "'PayTR'") !== false) {

		install_skipped(lang('orders.payment_method already knows about PayTR'));

	} elseif (preg_match('/^enum\((.*)\)$/is', trim((string) $column['Type']), $enum_match)) {

		$nullable = (strtoupper((string) $column['Null']) === 'YES');
		$default  = ($column['Default'] === null) ? ($nullable ? 'NULL' : "''") : "'" . e((string) $column['Default']) . "'";

		install_modify_column('orders', 'payment_method',
			"ENUM(" . $enum_match[1] . ",'PayTR') " . ($nullable ? 'NULL' : 'NOT NULL') . " DEFAULT " . $default);

	} else {

		install_skipped(lang('orders.payment_method is not an ENUM, skipped'));

	}

	install_note('PayTR can now take payments: the visitor pays in PayTR\'s payment page, framed in the checkout, and PayTR confirms the payment to the store. Turn on "PayTR" in the Ecommerce settings with the merchant ID, key and salt, and add the webhook address shown there as the Notification URL in the PayTR Merchant Panel.', 'work');

}

// Collection item revisions (includes/fn/record_revisions.php).
//
// record_revisions keeps one row for every save that changed an item of a
// collection form (custom_form_pages.collection = 1): the field values as
// JSON (files by file_id only), the record's own columns (address name and
// the like) as JSON, the SHA-1 that tells two saves apart, who saved, when
// and from where (edit, restore, api, workspace). form_id is the record
// (forms.id), page_id its form; revision_no counts up per record and the
// unique key makes two saves of one record at the same moment take
// different numbers. Retention reuses the page settings
// (config.page_revisions_keep / page_revisions_days).
function upgrade_2026_11_0_record_revisions() {

	install_create_table('record_revisions', "CREATE TABLE record_revisions (
		revision_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
		form_id      INT UNSIGNED NOT NULL DEFAULT 0,
		page_id      INT UNSIGNED NOT NULL DEFAULT 0,
		revision_no  INT UNSIGNED NOT NULL DEFAULT 0,
		values_json  MEDIUMTEXT NOT NULL,
		record_json  TEXT NOT NULL,
		values_hash  CHAR(40) NOT NULL DEFAULT '',
		user_id      INT UNSIGNED NOT NULL DEFAULT 0,
		source       VARCHAR(16) NOT NULL DEFAULT 'edit',
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (revision_id),
		UNIQUE KEY idx_record_revision (form_id, revision_no),
		KEY idx_record_page (page_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Collections: every save that changes an item of a collection form is kept as a revision, with who saved it and when; the page revision settings (how many and for how many days) apply to items too.', 'work');

}

// Shipment labels (includes/fn/shipment_labels.php).
//
// One row for every label a carrier label service opened: the service's
// reference (its own id of the shipment, unique per driver), the barcode,
// the parcel it belongs to by (ship_to_id, number), which stays when the
// parcel row is pruned, the state (active, cancelled; the values live in the
// code) and the document's file name under data/shipping_labels/.
// label_removed_at is set once the daily sweep or an erasure removed the
// file; the row stays with the order.
function upgrade_2026_11_0_shipment_labels() {

	// order_return_id: the return a label was made for, 0 none; pickup_ref and
	// pickup_at: the carrier pickup it is booked into, '' and 0 none.
	install_create_table('shipment_labels', "CREATE TABLE shipment_labels (
		id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
		order_id          INT UNSIGNED NOT NULL DEFAULT 0,
		ship_to_id        INT UNSIGNED NOT NULL DEFAULT 0,
		number            VARCHAR(40) NOT NULL DEFAULT '',
		driver            VARCHAR(32) NOT NULL DEFAULT '',
		reference         VARCHAR(100) NOT NULL DEFAULT '',
		barcode           VARCHAR(100) NOT NULL DEFAULT '',
		label_format      VARCHAR(8) NOT NULL DEFAULT '',
		label_file        VARCHAR(100) NOT NULL DEFAULT '',
		state             VARCHAR(16) NOT NULL DEFAULT 'active',
		is_return         TINYINT(1) NOT NULL DEFAULT 0,
		user_id           INT UNSIGNED NOT NULL DEFAULT 0,
		created_at        INT UNSIGNED NOT NULL DEFAULT 0,
		cancelled_at      INT UNSIGNED NOT NULL DEFAULT 0,
		label_removed_at  INT UNSIGNED NOT NULL DEFAULT 0,
		order_return_id   INT UNSIGNED NOT NULL DEFAULT 0,
		pickup_ref        VARCHAR(64) NOT NULL DEFAULT '',
		pickup_at         INT UNSIGNED NOT NULL DEFAULT 0,
		pack_id           INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uk_shipment_label_reference (driver, reference),
		KEY idx_shipment_label_order (order_id),
		KEY idx_shipment_label_parcel (ship_to_id, number),
		KEY idx_shipment_label_state (state, driver),
		KEY idx_shipment_label_return (order_return_id),
		KEY idx_shipment_label_pack (pack_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Shipping labels: an order\'s address can get a label from a carrier label service switched on in the Shipping settings, printed again from the order; a label document is kept for 30 days after delivery or cancellation and 90 days at most.', 'work');

}

// Cart quotes (2026.11.0, 11.0.124; includes/fn/cart_quotes.php).
//
// A cart quote is a list of products and quantities staff prepare for a
// customer and send as a link; the link puts the lines into the visitor's
// cart at the catalogue's prices of that moment, so no price is kept here.
// Only the SHA-256 of the link's token is stored (token_hash), with its first
// characters (token_hint) to tell links apart in the panel. status is open,
// ordered, expired or cancelled; order_id is the cart the link last filled,
// and the order that completed the quote once status is ordered. valid_until
// and the timestamps are unix seconds. Nothing is read until a quote is made.
function upgrade_2026_11_0_cart_quotes() {

	install_create_table('cart_quotes', "CREATE TABLE cart_quotes (
		id INT UNSIGNED NOT NULL AUTO_INCREMENT,
		token_hash CHAR(64) NOT NULL DEFAULT '',
		token_hint VARCHAR(8) NOT NULL DEFAULT '',
		contact_id INT UNSIGNED NOT NULL DEFAULT 0,
		valid_until INT UNSIGNED NOT NULL DEFAULT 0,
		status VARCHAR(16) NOT NULL DEFAULT 'open',
		order_id INT UNSIGNED NOT NULL DEFAULT 0,
		created_by INT UNSIGNED NOT NULL DEFAULT 0,
		created_at INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY idx_token_hash (token_hash),
		KEY idx_contact (contact_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('cart_quote_items', "CREATE TABLE cart_quote_items (
		id INT UNSIGNED NOT NULL AUTO_INCREMENT,
		cart_quote_id INT UNSIGNED NOT NULL DEFAULT 0,
		product_id INT UNSIGNED NOT NULL DEFAULT 0,
		quantity INT UNSIGNED NOT NULL DEFAULT 1,
		PRIMARY KEY (id),
		KEY idx_cart_quote (cart_quote_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Cart quotes: the tables for cart quote links are in place. Nothing changes on the site until a cart quote is made.', 'work');

}

// Flow templates saved on the site (2026.11.0, 11.0.115;
// includes/workspace/flow_templates_saved.php). A person saves a flow's draft as a
// template; the gallery lists it beside the built-in ones under "Saved on this
// site". template_key is 'site_<id>', so it never meets a built-in key. graph
// is the normalized draft graph with the secrets of its boxes dropped;
// settings is the JSON list of the values the setup panel asks on Use, in the
// built-ins' shape. Box, thread and motion counts are computed on read, never
// stored. created_by, updated_by and binned_at follow ws_flows. Nothing is
// read until somebody saves a template.
function upgrade_2026_11_0_workspace_flow_templates() {

	install_create_table('ws_flow_templates', "CREATE TABLE ws_flow_templates (
		id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
		template_key    VARCHAR(40) NOT NULL DEFAULT '',
		category        VARCHAR(16) NOT NULL DEFAULT '',
		title           VARCHAR(160) NOT NULL DEFAULT '',
		help            VARCHAR(255) NOT NULL DEFAULT '',
		icon            VARCHAR(40) NOT NULL DEFAULT '',
		graph           MEDIUMTEXT NULL,
		settings        TEXT NULL,
		source_flow_id  INT UNSIGNED NOT NULL DEFAULT 0,
		created_by      INT UNSIGNED NOT NULL DEFAULT 0,
		updated_by      INT UNSIGNED NOT NULL DEFAULT 0,
		created_at      INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at      INT UNSIGNED NOT NULL DEFAULT 0,
		binned_at       INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uq_template_key (template_key),
		KEY idx_created_by (created_by)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: the table for flow templates saved on the site is added. It stays empty until somebody saves a flow as a template.', 'work');

}

// Notes and workflow table rows as tag sources (2026.11.0, 11.0.116;
// includes/workspace/refs.php). ws_refs.source_type was ENUM('message','task')
// from 2026.4.4, and a value it does not list is kept as '' under the site's
// non-strict sql_mode, so the column becomes VARCHAR(20), the width of
// ref_type: message and task stay as text, idx_source keeps its definition
// and a later source needs no schema. The table is rebuilt once; it holds one
// narrow row per tag. The type is read first, so a second run, or a column
// that is no enum, changes nothing. The writers of the new sources wait for
// the VARCHAR (ws_ref_sources_ready()); the general job adds the notes and
// rows saved before (ws_ref_sources_backfill_run()).
function upgrade_2026_11_0_workspace_ref_sources() {

	$column = install_column_info('ws_refs', 'source_type');

	if (!is_array($column)) {
		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'ws_refs.source_type')));
	} elseif (stripos(trim((string) $column['Type']), 'enum(') === 0) {
		install_modify_column('ws_refs', 'source_type', "VARCHAR(20) NOT NULL DEFAULT 'message'");
	} else {
		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'ws_refs.source_type varchar')));
	}

	install_note('Workspace: the records a note tags and those a workflow table row links to are now listed in the record\'s Workspace drawer and the customer\'s history, each only to who may read the note or the table. Notes and rows saved before this update are added by the scheduled general job, a few seconds at a time.', 'work');

}

// Return labels made from a customer return (2026.11.0, 11.0.126;
// includes/fn/shipment_labels.php, pg_shipment_label_create_for_return()).
//
// order_return_id is the order_returns row a return label was made for; 0 for
// every label made on the order screen, whose one-active-label rule stays per
// address. A label made from a request is looked up by this column, so one
// request never buys a second label while another request on the same
// address still can get its own.
function upgrade_2026_11_0_shipment_label_returns() {

	install_add_column('shipment_labels', 'order_return_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('shipment_labels', 'idx_shipment_label_return', "KEY idx_shipment_label_return (order_return_id)");

	install_note('Returns: an approved return request can get a return label from the carrier label service that ships with its return carrier; the label\'s code is given to the customer by e-mail and on their order page.', 'work');

}

// Speculation Rules prefetch (2026.11.0, 11.0.127; includes/fn/speculation.php).
//
// The Settings > Features switch of the menu-link prefetch: published pages
// list the same-site page addresses of their menus in a speculationrules
// block, so Chromium browsers fetch a page a moment before the visitor opens
// it. On by default, so running sites get it with the upgrade and may switch
// it off.
function upgrade_2026_11_0_speculation_prefetch() {

	install_add_column('config', 'speculation_prefetch', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 1");

	install_note(lang('A page in your menus now opens at once in Chrome and Edge, as the browser fetches it before the click. You can switch it off in Site Settings.'));

}

// Subscriptions run by the store through the payment drivers (2026.11.0,
// 11.0.128; includes/fn/subscriptions.php). A subscription row is made from a
// paid order line whose driver declares recurring mode 'store'; the cron
// charges card_ref (the PSP's token, sealed) when next_charge_at comes.
// Amounts are minor units, times unix seconds. subscription_events keeps what
// happened to a subscription; a renewal order is marked only there, through
// order_id. remote_event_id is NULL for store-side events, so the unique key
// de-duplicates webhook deliveries only. The three campaign profile actions
// are appended to the enum read first, in the order_delivered shape. No
// driver declares store mode yet, so nothing writes these tables.
function upgrade_2026_11_0_subscriptions() {

	install_create_table('subscriptions', "CREATE TABLE subscriptions (
		id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
		user_id         INT UNSIGNED NOT NULL DEFAULT 0,
		product_id      INT UNSIGNED NOT NULL DEFAULT 0,
		order_id        INT UNSIGNED NOT NULL DEFAULT 0,
		order_item_id   INT UNSIGNED NOT NULL DEFAULT 0,
		driver          VARCHAR(32) NOT NULL DEFAULT '',
		remote_id       VARCHAR(100) NOT NULL DEFAULT '',
		status          VARCHAR(16) NOT NULL DEFAULT 'active',
		period          VARCHAR(16) NOT NULL DEFAULT '',
		amount          BIGINT UNSIGNED NOT NULL DEFAULT 0,
		currency        CHAR(3) NOT NULL DEFAULT '',
		next_charge_at  INT UNSIGNED NOT NULL DEFAULT 0,
		retry_count     TINYINT UNSIGNED NOT NULL DEFAULT 0,
		card_last4      VARCHAR(4) NOT NULL DEFAULT '',
		card_ref        VARCHAR(255) NOT NULL DEFAULT '',
		created_at      INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at      INT UNSIGNED NOT NULL DEFAULT 0,
		cancelled_at    INT UNSIGNED NOT NULL DEFAULT 0,
		ended_at        INT UNSIGNED NOT NULL DEFAULT 0,
		address_book_id INT UNSIGNED NULL DEFAULT NULL,
		quantity        INT UNSIGNED NULL DEFAULT NULL,
		line_answers    MEDIUMTEXT NULL DEFAULT NULL,
		PRIMARY KEY (id),
		KEY idx_user (user_id),
		KEY idx_status_next_charge (status, next_charge_at),
		KEY idx_order (order_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('subscription_events', "CREATE TABLE subscription_events (
		id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
		subscription_id  INT UNSIGNED NOT NULL DEFAULT 0,
		kind             VARCHAR(24) NOT NULL DEFAULT '',
		order_id         INT UNSIGNED NOT NULL DEFAULT 0,
		amount           BIGINT UNSIGNED NOT NULL DEFAULT 0,
		remote_event_id  VARCHAR(100) NULL DEFAULT NULL,
		detail           VARCHAR(2048) NOT NULL DEFAULT '',
		created_at       INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uk_subscription_event_remote (remote_event_id),
		KEY idx_subscription (subscription_id, id),
		KEY idx_order (order_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	// Widened from what is there, never narrowed, and each value only once:
	// a value another step added stays, and the default is kept as it stands.
	$action = install_column_info('email_campaign_profiles', 'action');

	if (is_array($action) && upgrade_2026_11_0_action_is_enum($action)) {

		preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", (string) $action['Type'], $matches);
		$values = array();

		foreach ($matches[1] as $value) {
			$values[] = "'" . $value . "'";
		}

		$added = false;

		foreach (array('subscription_renewed', 'subscription_failed', 'subscription_cancelled') as $value) {

			if (!in_array("'" . $value . "'", $values, true)) {
				$values[] = "'" . $value . "'";
				$added = true;
			}

		}

		if ($added) {

			$default = ((string) $action['Default'] !== '') ? (string) $action['Default'] : 'calendar_event_reserved';

			install_modify_column('email_campaign_profiles', 'action', "ENUM(" . implode(',', $values) . ") NOT NULL DEFAULT '" . $default . "'");

		} else {

			install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'email_campaign_profiles.action subscription_*')));

		}

	}

	install_note('Subscriptions: the tables for subscriptions charged by the store are in place, and automatic e-mails gain the subscription renewed, failed and cancelled actions. Nothing changes on the site until a payment service offers subscriptions.', 'work');

}

// A person's own calendar address as a read-only layer on their Work Calendar
// (2026.11.0, 11.0.117; includes/workspace/personal_ical.php).
//
// ws_holiday_feeds.user_id is the person a calendar address belongs to; 0 for
// every address added on Workspace Settings, which stay the site's public
// holiday calendars exactly as before. A person's row keeps its address and
// the events read from it sealed with the site's key in url, never in
// ws_events, so they reach no other reader, no holiday count and no export.
// KEY idx_user serves the person's own list and the site-wide list (user_id 0).
function upgrade_2026_11_0_workspace_personal_ical() {

	install_add_column('ws_holiday_feeds', 'user_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('ws_holiday_feeds', 'idx_user', "INDEX idx_user (user_id)");

	install_note('Workspace: a person can add the secret address of their own Google, Outlook or Apple calendar under My calendar subscription and see it on their Work Calendar, read-only and only for themselves. The public holiday calendars of the site stay as they were.', 'work');

}

// A campaign made from a subscription profile copies the profile's action into
// email_campaigns.action (create_auto_email_campaigns()). 11.0.128 widened only
// the profiles' enum with the three subscription actions, so such a campaign
// would be stored with action ''. As in upgrade_2026_11_0_delivered_campaigns():
// the list is read first and only widened at its end, each value once, and the
// null rule and the default are kept as they are.
function upgrade_2026_11_0_subscription_campaigns() {

	$action = install_column_info('email_campaigns', 'action');

	if (!upgrade_2026_11_0_action_is_enum($action)) {

		return;

	}

	preg_match_all("/'((?:[^']|'')*)'/", (string) $action['Type'], $matches);

	$values = $matches[1];
	$added = false;

	foreach (array('subscription_renewed', 'subscription_failed', 'subscription_cancelled') as $value) {

		if (!in_array($value, $values, true)) {

			$values[] = $value;
			$added = true;

		}

	}

	if (!$added) {

		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'email_campaigns.action subscription_*')));

		return;

	}

	$definition = "ENUM('" . implode("','", $values) . "')"
		. ((($action['Null'] ?? '') === 'YES') ? ' NULL' : ' NOT NULL')
		. (($action['Default'] !== null) ? " DEFAULT '" . e((string) $action['Default']) . "'" : '');

	install_modify_column('email_campaigns', 'action', $definition);

	install_note('E-mail campaigns: a campaign started by a subscription renewed, failed or cancelled profile keeps its action.', 'work');

}

// Customs data of a product (2026.11.0, 11.0.130; includes/fn/product_customs.php).
//
// hs_code is the Harmonized System code a customs declaration names the
// goods by (digits and dots, a national tariff number of up to 16
// characters), origin_country the ISO 3166-1 alpha-2 code of the country the
// goods were made in. A label service declares each order line of a parcel
// that leaves the customs area with both. Empty means "use the shop default"
// of the label driver's settings, so two empty columns change nothing on a
// running site until a shop fills a default or a product.
function upgrade_2026_11_0_product_customs() {

	install_add_column('products', 'hs_code', "VARCHAR(16) NOT NULL DEFAULT ''");
	install_add_column('products', 'origin_country', "CHAR(2) NOT NULL DEFAULT ''");

	install_note('Products: an HS code and a country of origin can be set in the shipping part of the product screen, for the customs declaration of parcels sent abroad.', 'work');

}

// Carrier pickup of a label (2026.11.0, 11.0.131; includes/fn/shipment_labels.php).
//
// pickup_ref is the carrier's confirmation of the pickup a label was booked
// into, pickup_at the start of the window asked for (unix time). Every label
// a request covered carries the same pair; '' and 0 mean no pickup, so the
// two columns change nothing on existing rows.
function upgrade_2026_11_0_shipment_label_pickup() {

	install_add_column('shipment_labels', 'pickup_ref', "VARCHAR(64) NOT NULL DEFAULT ''");
	install_add_column('shipment_labels', 'pickup_at', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Shipping labels: a carrier pickup can be requested for active labels from the orders list and the order screen; its confirmation is kept on each label.', 'work');

}

// The subscription price change mail (2026.11.0, 11.0.132;
// includes/fn/subscription_renewal.php). A price change is told to the
// customer at least 14 days before it is charged, through the campaign
// profiles of the subscription_price_changed action; the campaign row copies
// the profile's action, so both lists carry it. As in
// upgrade_2026_11_0_subscription_campaigns(): each list is read first and only
// widened at its end, the null rule and the default are kept as they are, and
// a list that has the value already is left alone. The pending amount is a
// subscription_events row (kind price_notice), no column.
function upgrade_2026_11_0_subscription_price_notice() {

	foreach (array('email_campaign_profiles', 'email_campaigns') as $table) {

		$action = install_column_info($table, 'action');

		if (!upgrade_2026_11_0_action_is_enum($action)) {

			continue;

		}

		preg_match_all("/'((?:[^']|'')*)'/", (string) $action['Type'], $matches);

		$values = $matches[1];

		if (in_array('subscription_price_changed', $values, true)) {

			install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => $table . '.action subscription_price_changed')));

			continue;

		}

		$values[] = 'subscription_price_changed';

		$definition = "ENUM('" . implode("','", $values) . "')"
			. ((($action['Null'] ?? '') === 'YES') ? ' NULL' : ' NOT NULL')
			. (($action['Default'] !== null) ? " DEFAULT '" . e((string) $action['Default']) . "'" : '');

		install_modify_column($table, 'action', $definition);

	}

	install_note('Subscriptions: a price change is e-mailed to the customer at least 14 days before it is charged, through campaign profiles of the new subscription price changed action.', 'work');

}

// The customer a Workspace plan item is about (2026.11.0, 11.0.118;
// includes/workspace/schedule.php). A customer visit on the Work Calendar
// may name the contact it is with; it then shows on that customer's card and
// history. 0 for every item made before, and for meetings, leave and
// holidays. The column is a contact holder (pg_contact_holders()), so a merge
// re-points it and an erasure finds it. KEY idx_contact serves the history
// read of one customer.
function upgrade_2026_11_0_workspace_visit_contact() {

	install_add_column('ws_events', 'contact_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('ws_events', 'idx_contact', "INDEX idx_contact (contact_id)");

	install_note('Workspace: a customer visit on the Work Calendar can name the customer, and it shows on that customer\'s card and history.', 'work');

}

// The starter sites' Twitter feeds (2026.11.0, 11.0.269). Three common
// regions of both starter dumps embedded Twitter timelines (platform.twitter.com
// widgets or the theme's twitterFetcher with a widget id). Twitter no longer
// serves them: the regions stayed empty, and every page with the footer got
// a 429, a script error and CSP reports. The dumps now ship a social icons
// widget in the footer column (twitter-feed) and empty the two page regions
// (home-firm-twitter-feed, home-event-twitter-strip), whose rows stay so the
// layouts keep their region tags. On a running site a region changes only
// while its content is still, byte for byte, one of the stock values of the
// two dumps: a region the owner wrote or edited stays. BINARY keeps the
// comparison exact (case, trailing spaces, CR LF). A second run finds no
// stock value and changes nothing.
function upgrade_2026_11_0_starter_twitter() {

	$footer_tr = "<div class=\"widget\">\r\n    <h6 class=\"title\">Bizi Takip Edin</h6>\r\n    <hr>\r\n    <ul class=\"list-inline social-list\">\r\n        <li><a href=\"#\"><i class=\"ti-twitter-alt\"></i></a></li>\r\n        <li><a href=\"#\"><i class=\"ti-facebook\"></i></a></li>\r\n        <li><a href=\"#\"><i class=\"ti-instagram\"></i></a></li>\r\n        <li><a href=\"#\"><i class=\"ti-linkedin\"></i></a></li>\r\n        <li><a href=\"#\"><i class=\"ti-youtube\"></i></a></li>\r\n    </ul>\r\n</div>";
	$footer_en = "<div class=\"widget\">\r\n    <h6 class=\"title\">Follow Us</h6>\r\n    <hr>\r\n    <ul class=\"list-inline social-list\">\r\n        <li><a href=\"#\"><i class=\"ti-twitter-alt\"></i></a></li>\r\n        <li><a href=\"#\"><i class=\"ti-facebook\"></i></a></li>\r\n        <li><a href=\"#\"><i class=\"ti-instagram\"></i></a></li>\r\n        <li><a href=\"#\"><i class=\"ti-linkedin\"></i></a></li>\r\n        <li><a href=\"#\"><i class=\"ti-youtube\"></i></a></li>\r\n    </ul>\r\n</div>";

	$stock_footer = array(
		// Turkish dump: the @TwitterDev timeline.
		"<div class=\"widget\">\n    <h6 class=\"title\">En Son Güncellemeler</h6>\n    <hr>\n<a class=\"twitter-timeline\" \n   data-lang=\"tr\" \n   data-height=\"300\" \n   data-dnt=\"true\" \n   data-theme=\"dark\" \n   data-link-color=\"#2B7BB9\" \n   href=\"https://twitter.com/TwitterDev?ref_src=twsrc%5Etfw\">TwitterDev Tweetleri</a>\n   <script async src=\"https://platform.twitter.com/widgets.js\" charset=\"utf-8\"></script>\n</div>\n\n\n\n" => $footer_tr,
		// English dump: twitterFetcher with a widget id.
		"<div class=\"widget\">\r\n    <h6 class=\"title\">Latest Updates</h6>\r\n    <hr>\r\n    <a href=\"//twitter.com/ilovelivesite\" target=\"_blank\">\r\n    <div class=\"twitter-feed\">\r\n        <div class=\"tweets-feed\" data-widget-id=\"714599501978214400\"></div>\r\n    </div>\r\n    </a>\r\n</div>" => $footer_en,
	);

	$stock_emptied = array(
		// Turkish dump: home-firm-twitter-feed.
		"<section>\n    <div class=\"container\">\n        <div class=\"row\">\n            <div class=\"col-sm-12\">\n                <h6 class=\"uppercase\">Güncellemeler ve Bilgiler</h6>\n                <hr class=\"mb160 mb-xs-24\">\n            </div>\n        </div>\n        <div class=\"row\">\n            <div class=\"col-md-10\">\n                <a class=\"h1 thin color-primary inline-block mb24\" href=\"#\">@ilovePinegrap</a>\n            </div>\n        </div>\n        <div class=\"row mb160 mb-xs-0\">\n            <div class=\"col-md-6 col-sm-8\">\n                <p class=\"lead\">\n                    Katılım ve bilgi paylaşımı başarımızın temel taşlarıdır. Pinegrap ile ilgili görüşler için bizi takip edin.\n                </p>\n            </div>\n        </div>\n        <div class=\"row\">\n           <a class=\"twitter-timeline\" href=\"https://twitter.com/ilovepinegrap?ref_src=twsrc%5Etfw\">ilovepinegrap etiketli twittler</a> \n            <script async src=\"https://platform.twitter.com/widgets.js\" charset=\"utf-8\"></script>\n        </div>\n    </div>\n</section>",
		// English dump: home-firm-twitter-feed.
		"<section>\r\n    <div class=\"container\">\r\n        <div class=\"row\">\r\n            <div class=\"col-sm-12\">\r\n                <h6 class=\"uppercase\">Updates & Insights</h6>\r\n                <hr class=\"mb160 mb-xs-24\">\r\n            </div>\r\n        </div>\r\n        <div class=\"row\">\r\n            <div class=\"col-md-10\">\r\n                <a class=\"h1 thin color-primary inline-block mb24\" href=\"#\">@ilovelivesite</a>\r\n            </div>\r\n        </div>\r\n        <div class=\"row mb160 mb-xs-0\">\r\n            <div class=\"col-md-6 col-sm-8\">\r\n                <p class=\"lead\">\r\n                    Engagement and sharing knowledge are the cornerstones of our success. Follow us for SV related insights.\r\n                </p>\r\n            </div>\r\n        </div>\r\n        <div class=\"row\">\r\n            <div class=\"twitter-feed thirds\">\r\n                <div class=\"tweets-feed\" data-widget-id=\"714599501978214400\">\r\n                </div>\r\n            </div>\r\n        </div>\r\n    </div>\r\n</section>",
		// Turkish dump: home-event-twitter-strip.
		"<section class=\"bg-dark\">\r\n    <div class=\"container\">\r\n        <div class=\"row\">\r\n            <div class=\"col-md-10 col-md-offset-1 text-center\">\r\n                <i class=\"ti-twitter-alt icon icon color-primary mb40 mb-xs-24\"></i>\r\n                <div class=\"twitter-feed tweets-slider large\">\r\n                    <div class=\"tweets-feed\" data-widget-id=\"714599501978214400\">\r\n                    </div>\r\n                </div>\r\n            </div>\r\n        </div>\r\n    </div>\r\n</section>\r\n<section class=\"bg-secondary\">\r\n    <div class=\"container\">\r\n        <div class=\"row mb32 mb-xs-24\">\r\n            <div class=\"col-md-8 col-md-offset-2 text-center\">\r\n                <h2 class=\"uppercase mt8 mb16\">#Pinegrapkon</h2>\r\n                <h6 class=\"uppercase mb0\">Güncellemeler İçin Bizi Takip Edin</h6>\r\n            </div>\r\n        </div>\r\n    </div>\r\n</section>",
		// English dump: home-event-twitter-strip.
		"<section class=\"bg-dark\">\r\n    <div class=\"container\">\r\n        <div class=\"row\">\r\n            <div class=\"col-md-10 col-md-offset-1 text-center\">\r\n                <i class=\"ti-twitter-alt icon icon color-primary mb40 mb-xs-24\"></i>\r\n                <div class=\"twitter-feed tweets-slider large\">\r\n                    <div class=\"tweets-feed\" data-widget-id=\"714599501978214400\">\r\n                    </div>\r\n                </div>\r\n            </div>\r\n        </div>\r\n    </div>\r\n</section>\r\n<section class=\"bg-secondary\">\r\n    <div class=\"container\">\r\n        <div class=\"row mb32 mb-xs-24\">\r\n            <div class=\"col-md-8 col-md-offset-2 text-center\">\r\n                <h2 class=\"uppercase mt8 mb16\">#Pinegrapcon</h2>\r\n                <h6 class=\"uppercase mb0\">Follow Us For Updates</h6>\r\n            </div>\r\n        </div>\r\n    </div>\r\n</section>",
	);

	$changed = 0;

	foreach ($stock_footer as $stock => $replacement) {

		db("UPDATE cregion SET cregion_content = '" . e($replacement) . "'
			WHERE BINARY cregion_content = '" . e($stock) . "'");

		$changed += max(0, (int) mysqli_affected_rows(db::$con));

	}

	db("UPDATE cregion SET cregion_content = ''
		WHERE BINARY cregion_content IN ('" . implode("', '", array_map('e', $stock_emptied)) . "')");

	$changed += max(0, (int) mysqli_affected_rows(db::$con));

	if ($changed > 0) {

		if (function_exists('pg_page_cache_bump')) {
			pg_page_cache_bump();
		}

		install_note(lang('The Twitter feeds that came with the starter site were removed, as Twitter no longer serves them. What you changed yourself stays.'));

	}

}

// An order line's cost may come from a supplier feed's buy price (2026.11.0,
// 11.0.272; includes/erp/order_profit.php): erp_order_costs.source gains
// 'supplier' for a line with no average cost, kept like an average. The
// ENUM is widened only when the value is missing, so a second run rebuilds
// nothing; a value added by another step is kept.
function upgrade_2026_11_0_order_cost_supplier() {

	$info = install_column_info('erp_order_costs', 'source');

	if (!is_array($info)) {
		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'erp_order_costs.source')));

		return;
	}

	if (strpos((string) $info['Type'], "'supplier'") !== false) {
		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'erp_order_costs.source supplier')));

		return;
	}

	preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", (string) $info['Type'], $matches);
	$values = array();

	foreach ($matches[1] as $value) {
		$values[] = "'" . $value . "'";
	}

	$values[] = "'supplier'";

	$default = ((string) $info['Default'] !== '') ? (string) $info['Default'] : 'rate';

	install_modify_column('erp_order_costs', 'source', "ENUM(" . implode(',', $values) . ") NOT NULL DEFAULT '" . $default . "'");

	install_note('Order profit: a product with no average cost can take its supplier feed\'s buy price as an estimate.', 'work');

}

// The sharing code of the starter sites (2026.11.0, 11.0.133). Both starter
// dumps shipped an AddThis script as the advanced sharing code; AddThis closed
// on 2023-05-31, so every page sent a request that only failed. The dumps now
// ship an empty code, and get_page_content.php prints nothing for an empty
// code. On a running site the code is emptied only while it is still, byte
// for byte, one of the two stock scripts: a code the owner wrote or edited
// stays. BINARY keeps the comparison exact (case, trailing spaces, CR LF).
function upgrade_2026_11_0_starter_addthis() {

	$stock = array(
		"<!-- register for a addthis.com account and change the pubid -->\r\n<script type=\"text/javascript\" src=\"//s7.addthis.com/js/300/addthis_widget.js#pubid=ra-577d4f644c7cc90c\"></script>\r\n\r\n",
		"<!-- Go to www.addthis.com/dashboard to customize your tools -->\r\n<script type=\"text/javascript\" src=\"//s7.addthis.com/js/300/addthis_widget.js#pubid=ra-5be52cac894a13b9\"></script>\r\n",
	);

	db("UPDATE config SET social_networking_code = ''
		WHERE BINARY social_networking_code IN ('" . e($stock[0]) . "', '" . e($stock[1]) . "')");

	install_note(lang('The AddThis sharing buttons that came with the starter site were removed, as AddThis has closed. A sharing code you wrote yourself stays.'));

}

// Turkish addresses (2026.11.0, 11.0.134; includes/fn/shipping.php).
//
// ship_tos.district is the recipient's district (ilçe) as typed, free text
// and optional; until now it was squeezed into city, which Turkish carriers
// and marketplaces read as the district while state holds the province.
// states.plate_code is a Turkish province's licence plate number ('34'),
// filled here for the states of every countries row that stands for Turkey
// by matching the province name (pg_state_plate_codes(): accents and case
// folded, older spellings such as Afyon known). A name no province carries
// stays empty, and only empty plate codes are written, so a code the
// operator set by hand survives and a second run changes nothing. Both
// columns default to '', which changes nothing on a running site.
function upgrade_2026_11_0_tr_district_plate() {

	install_add_column('ship_tos', 'district', "VARCHAR(50) NOT NULL DEFAULT ''");
	install_add_column('states', 'plate_code', "VARCHAR(4) NOT NULL DEFAULT ''");

	if (!function_exists('pg_state_plate_codes') || !install_column_exists('states', 'plate_code')) {

		install_skipped('states: the plate codes of the Turkish provinces were not filled in, because includes/fn/shipping.php is out of date. Upload the files of this version again and run the upgrade.');

	} else {

		$country_ids = pg_state_plate_country_ids((array) db_items("SELECT id, name, code FROM countries ORDER BY id"));

		$filled = 0;

		if (!empty($country_ids)) {

			$rows = (array) db_items("SELECT id, name, plate_code FROM states
				WHERE country_id IN (" . implode(', ', array_map('intval', $country_ids)) . ") AND (plate_code = '')
				ORDER BY id");

			foreach (pg_state_plate_codes($rows) as $id => $plate) {

				db("UPDATE states SET plate_code = '" . e($plate) . "'
					WHERE (id = '" . (int) $id . "') AND (plate_code = '')");

				$filled += max(0, (int) mysqli_affected_rows(db::$con));

			}

		}

		if ($filled > 0) {
			install_ran('states: the plate code of ' . $filled . ' Turkish province(s) filled in');
		} else {
			install_skipped('states: no Turkish province without its plate code, nothing to fill in');
		}

	}

	install_note(lang('A delivery address can hold a district.'));

}

// A designed form field can carry visitor rules: a date not before today and a
// field required only for some answers of another field. The rules are a JSON
// object written by the designer sync and checked on site submissions only.
// NULL means no rule, which changes nothing on a running site.
function upgrade_2026_11_0_form_field_rules() {

	install_add_column('form_fields', 'rules', "TEXT NULL");

	install_note('Designed forms: a date field can refuse dates before today and a field can be required only when another field has a given answer.', 'work');

}

// The İYS SMS status of a contact (2026.11.0, 11.0.136; includes/iys/).
//
// iys_sms_status is what İYS last said about the contact's mobile number on
// the MESAJ channel: '' not known, 'approved' or 'refused', written by the
// daily İYS job when it pushes an SMS consent or pulls a change, as
// iys_email_status (11.0.39) is for the address. A VARCHAR, not an ENUM, so a
// state added later needs no step. Added in place where the server can;
// elsewhere contacts is copied once (install_heavy_tables()).
function upgrade_2026_11_0_contact_iys_sms_status() {

	$columns = array(
		'iys_sms_status' => "VARCHAR(16) NOT NULL DEFAULT ''",
	);

	if (!install_add_columns_instant('contacts', $columns)) {

		foreach ($columns as $column => $definition) {

			install_add_column('contacts', $column, $definition);

		}

	}

	install_note('Contacts: a column keeps what İYS last said about each mobile number on the SMS channel. It stays empty until an İYS account is set up.', 'work');

}

// SMS campaigns (2026.11.0, 11.0.137; includes/fn/sms_campaigns.php).
//
// A text sent to the contacts of chosen contact groups, now or at a time,
// beside the e-mail campaigns but not in their tables: every reader of
// email_campaigns mails a ready row. start_at is when the general job queues
// it (epoch, 0 for a draft); status draft, ready, queued or cancelled, a
// VARCHAR so a state added later needs no step. Each message is a sms_outbox
// row whose reference names the campaign and the contact, so the queue's
// unique reference keeps a second run from queueing it again; queued_count
// and refused_count stay after the queue sweeps its rows.
function upgrade_2026_11_0_sms_campaigns() {

	install_create_table('sms_campaigns', "CREATE TABLE sms_campaigns (
		id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
		name           VARCHAR(100) NOT NULL DEFAULT '',
		body           TEXT NOT NULL,
		start_at       INT UNSIGNED NOT NULL DEFAULT 0,
		status         VARCHAR(16) NOT NULL DEFAULT 'draft',
		queued_count   INT UNSIGNED NOT NULL DEFAULT 0,
		refused_count  INT UNSIGNED NOT NULL DEFAULT 0,
		queued_at      INT UNSIGNED NOT NULL DEFAULT 0,
		created_at     INT UNSIGNED NOT NULL DEFAULT 0,
		created_by     INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at     INT UNSIGNED NOT NULL DEFAULT 0,
		updated_by     INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_due (status, start_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('contact_groups_sms_campaigns_xref', "CREATE TABLE contact_groups_sms_campaigns_xref (
		contact_group_id  INT UNSIGNED NOT NULL DEFAULT 0,
		sms_campaign_id   INT UNSIGNED NOT NULL DEFAULT 0,
		type              VARCHAR(16) NOT NULL DEFAULT 'included',
		KEY contact_group_id (contact_group_id),
		KEY sms_campaign_id (sms_campaign_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('SMS campaigns: a text message can be sent to the contacts of chosen contact groups, now or at a time. Nothing is sent until SMS is set up and a campaign is created.', 'work');

}

// n11 orders imported before #2004 kept a Turkish address the other way round
// from the checkout: the province in city and the town in state, with
// ship_tos.district (11.0.134, called before this step) empty. Screens read
// them reversed and a carrier label got the province as the district. Each
// such row is swapped and its empty district takes the town. Only ship_tos
// rows of orders mapped to an n11 account are read; pg_ship_to_reversed_tr_swap()
// decides per row (Turkey, city a province, state none), so a row in the
// checkout's order never matches and a rerun finds nothing to swap. The
// UPDATE repeats the values it read, so an edit made in between is kept.
function upgrade_2026_11_0_n11_old_address_order() {

	if (!function_exists('pg_ship_to_reversed_tr_swap')) {

		install_skipped('ship_tos: the addresses of older n11 orders were not put in the checkout\'s order, because includes/fn/shipping.php is out of date. Upload the files of this version again and run the upgrade.');

		return;

	}

	if (!install_table_exists('marketplace_order_map') || !install_table_exists('marketplace_accounts') || !install_column_exists('ship_tos', 'district')) {

		install_skipped('ship_tos: no n11 order tables or no district column, no n11 address to put in order');

		return;

	}

	$last_id = 0;
	$swapped = 0;

	do {

		$rows = (array) db_items("SELECT DISTINCT ship_tos.id, ship_tos.city, ship_tos.state, ship_tos.district, ship_tos.country
			FROM ship_tos
			INNER JOIN marketplace_order_map ON marketplace_order_map.order_id = ship_tos.order_id
			INNER JOIN marketplace_accounts ON marketplace_accounts.id = marketplace_order_map.account_id
			WHERE (marketplace_accounts.provider = 'n11') AND (marketplace_order_map.order_id > 0) AND (ship_tos.id > '" . (int) $last_id . "')
			ORDER BY ship_tos.id
			LIMIT 500");

		foreach ($rows as $row) {

			$last_id = (int) $row['id'];
			$swap = pg_ship_to_reversed_tr_swap($row);

			if (!$swap) {
				continue;
			}

			$updated = db_q("UPDATE ship_tos SET city = ?, state = ?, district = ?
				WHERE (id = ?) AND (city = ?) AND (state = ?) AND (district = ?)",
				array(mb_substr($swap['city'], 0, 50), mb_substr($swap['state'], 0, 50), mb_substr($swap['district'], 0, 50),
					$last_id, (string) $row['city'], (string) $row['state'], (string) $row['district']));

			if ($updated !== false) {
				$swapped += max(0, (int) mysqli_affected_rows(db::$con));
			}

		}

		// A later pass starts over from the first row: the rows swapped so far
		// no longer match, so it only reads them again. It pauses only after a
		// swap, so every pass gets further and a pass of reads alone never
		// pauses.
		if (($swapped > 0) && (install_pass_seconds() >= install_pause_budget())) {
			install_pause('ship_tos: putting older n11 order addresses in the checkout\'s order, up to id ' . $last_id . '.');
		}

	} while (count($rows) === 500);

	if ($swapped > 0) {

		install_ran('ship_tos: ' . $swapped . ' older n11 order address(es) put in the checkout\'s order (town in city, province in state)');

		install_note(lang('n11: the town and the province of orders brought in before this update were put in the right places.'));

	} else {
		install_skipped('ship_tos: no older n11 order address the other way round, nothing to swap');
	}

}

// Affiliate commissions of a cancelled order (2026.11.0, 11.0.139;
// includes/fn/ecommerce.php). process_order_cancellation() sets the order's
// pending and payable commissions to ineligible and keeps the status each had
// in status_before_cancel; it stops the order's enabled recurring commission
// profiles and marks them with disabled_by_cancel. Restoring the order puts
// back only rows still carrying the marker; a hand edit clears it. Both
// default empty, so a running site's rows are untouched (no backfill).
function upgrade_2026_11_0_commission_cancel_marker() {

	install_add_column('commissions', 'status_before_cancel', "VARCHAR(16) NOT NULL DEFAULT ''");
	install_add_column('recurring_commission_profiles', 'disabled_by_cancel', "TINYINT(1) NOT NULL DEFAULT 0");

	install_note(lang('Affiliates: cancelling an order now takes its unpaid commissions back, and restoring it gives them again.'));

}

// Image versions (2026.11.0, 11.0.140; includes/fn/image_editor.php). One row
// per saved version of a picture edited in the image editor: version_no 1 is
// the original as uploaded, copied before the first save writes over the
// file; later rows keep the result pixels, so restoring needs no render. The
// editor document (layers, texts, crop, adjustments) is doc_json, '' for a
// row that only holds pixels; doc_hash (SHA-1) lets a save equal to the
// newest version write no row. The pixels are a file under
// data/file_versions/ named stored_name, never served by URL. Deleting the
// file deletes its rows and files; the original plus the last 10 saves stay.
// artifact is 1 for a version made in the Artifact Canvas
// (pg_file_version_artifact(); upgrade_2026_11_0_file_version_artifact()).
function upgrade_2026_11_0_file_versions() {

	install_create_table('file_versions', "CREATE TABLE file_versions (
		version_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
		file_id      INT UNSIGNED NOT NULL DEFAULT 0,
		version_no   INT UNSIGNED NOT NULL DEFAULT 0,
		doc_json     MEDIUMTEXT NOT NULL,
		doc_hash     CHAR(40) NOT NULL DEFAULT '',
		stored_name  VARCHAR(100) NOT NULL DEFAULT '',
		format       VARCHAR(8) NOT NULL DEFAULT '',
		width        INT UNSIGNED NOT NULL DEFAULT 0,
		height       INT UNSIGNED NOT NULL DEFAULT 0,
		size         INT UNSIGNED NOT NULL DEFAULT 0,
		redacted     TINYINT UNSIGNED NOT NULL DEFAULT 0,
		user_id      INT UNSIGNED NOT NULL DEFAULT 0,
		source       VARCHAR(16) NOT NULL DEFAULT 'save',
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		artifact     TINYINT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (version_id),
		UNIQUE KEY idx_file_version (file_id, version_no),
		KEY idx_file_created (file_id, created_at),
		KEY idx_artifact (artifact, file_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('Every save in the image editor keeps a version, so you can go back to the original or one of the last 10.'));

}

// Variant set form templates keep their own form type (2026.11.0, 11.0.141;
// add_field.php, edit_field.php, product_builder.php). A template field of a
// variant set's product form is written with form_type 'product_group'
// (product_group_id = the set, product_id 0, template_field_id 0; see
// 2026.4), but the column's enum never carried that value, so a non-strict
// session stored those rows as '': their edit screen matched no kind of form
// and failed, and a read by form_type = 'product_group' found them only when
// MySQL chose the form_type index, so applying the template could clear the
// copies on every variant without writing them back.
//
// The enum is read from the column and only widened, so a value another step
// added stays; the null rule, the default and the form_type index are kept.
// The backfill comes after the MODIFY: before it the value cannot be stored,
// and after it form_type = 'product_group' no longer reaches a row stored as
// ''. Only rows of a template's shape change: a copy on a variant is
// 'product' with a template_field_id, a field added to a variant by hand has
// a product_id, a page form's field a page_id and no product_group_id. A
// second run widens nothing and finds no row to fill, so it writes nothing.
function upgrade_2026_11_0_form_field_product_group() {

	$column = install_column_info('form_fields', 'form_type');

	if (!is_array($column) || !preg_match('/^enum\((.*)\)$/is', (string) $column['Type'], $list)) {

		install_skipped('form_fields.form_type: the column does not read as an enum, left as it is');

		return;

	}

	if (strpos($list[1], "'product_group'") !== false) {

		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'form_fields.form_type product_group')));

	} else {

		preg_match_all("/'((?:[^']|'')*)'/", $list[1], $matches);

		$values = $matches[1];
		$values[] = 'product_group';

		$definition = "ENUM('" . implode("','", $values) . "')"
			. ((isset($column['Null']) && ($column['Null'] === 'YES')) ? ' NULL' : ' NOT NULL')
			. (isset($column['Default']) ? " DEFAULT '" . e((string) $column['Default']) . "'" : '');

		install_modify_column('form_fields', 'form_type', $definition);

	}

	if (install_column_exists('form_fields', 'product_group_id') && install_column_exists('form_fields', 'template_field_id')) {

		$template_rows = "(form_type = '')
			AND (product_group_id <> 0)
			AND (product_id = 0)
			AND (template_field_id = 0)
			AND (page_id = 0)";

		$filled = (int) db_value("SELECT COUNT(*) FROM form_fields WHERE " . $template_rows);

		if ($filled > 0) {

			db("UPDATE form_fields SET form_type = 'product_group' WHERE " . $template_rows);

			install_ran('form_fields: ' . $filled . ' variant set form template field(s) given the product_group form type');

		} else {

			install_skipped('form_fields: no variant set form template field without its form type');

		}

	} else {

		install_skipped('form_fields: no variant set form template columns, no template field to fill');

	}

	install_note('Variant sets: the fields of a variant set\'s form template are stored under a form type of their own, so their edit screen opens again and the template is applied to every variant.', 'work');

}

// The upload size cap (2026.11.0, 11.0.142; pg_image_upload_cap_apply() in
// includes/fn/image.php, the Image Optimization card under Site Settings,
// Features). A picture uploaded to the library whose longest edge is above
// image_upload_max_dimension px is shrunk to it in its own format; 0 is off.
// SMALLINT because the value is a pixel count up to 20000. Off on a running
// site, so an upgrade changes no upload; a new starter site gets 2560 from
// install/index.php after the upgrade.
function upgrade_2026_11_0_image_upload_cap() {

	install_add_column('config', 'image_upload_max_dimension', "SMALLINT UNSIGNED NOT NULL DEFAULT 0");

	install_note(lang('Large pictures can be made smaller as they are uploaded. It stays off until you switch it on.'));

}

// The new dashboard (2026.11.0, 11.0.143; includes/dashboard/v2/). A person's
// row (user_id > 0, role 0) holds their switch, layout and look JSON and the
// last two sign-in times; a role default row (user_id 0, role 0-3 or 9 for
// everyone) holds a layout, a look and the lock. role is never NULL: a NULL
// inside the unique key would let two rows of one person exist.
function upgrade_2026_11_0_dashboard_layout() {

	install_create_table('dashboard_layout', "CREATE TABLE dashboard_layout (
		id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
		user_id           INT UNSIGNED NOT NULL DEFAULT 0,
		role              TINYINT UNSIGNED NOT NULL DEFAULT 0,
		enabled           TINYINT UNSIGNED NOT NULL DEFAULT 0,
		layout            MEDIUMTEXT NULL,
		look              VARCHAR(255) NOT NULL DEFAULT '',
		locked            TINYINT UNSIGNED NOT NULL DEFAULT 0,
		signed_in_at      INT UNSIGNED NOT NULL DEFAULT 0,
		signed_in_before  INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at        INT UNSIGNED NOT NULL DEFAULT 0,
		updated_by        INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY idx_user_role (user_id, role)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('A switch at the top of the dashboard lets each person use the new dashboard.'));

}

// A Workspace picture replaced with a redaction burnt in: its earlier
// version shows what the redaction covers, so ws_file_history() lists it for
// the person who made the edit alone. Existing rows stay 0, listed as before.
function upgrade_2026_11_0_ws_file_edit_redacted() {

	install_add_column('ws_file_edits', 'redacted', "TINYINT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Workspace: when a picture is replaced with redacted areas, its earlier version is listed in the message history only for the person who edited it.', 'work');

}

// The Assistant card's daily summary (2026.11.0, 11.0.145;
// includes/dashboard/v2/cards/ai.php, includes/workspace/claude.php). At the
// chosen hour the hourly job queues one summary request; the routine answers
// it as a message in the chosen channel, and the card reads the latest
// answered summary request's reply_message_id, so no column holds the
// message: config's row has no room to spare (tests/innodb_test.php).
// 255 = off, the default, so an upgrade spends no run until someone turns it
// on.
function upgrade_2026_11_0_claude_daily_summary() {

	install_add_column('config', 'ws_claude_summary_hour', "TINYINT UNSIGNED NOT NULL DEFAULT 255");
	install_add_column('config', 'ws_claude_summary_channel_id', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Assistant card: Claude can write a daily summary into a channel at a chosen hour; off until switched on under the Claude in the channels card.', 'work');

}

// The bounce record and the send gate (2026.11.0, 11.0.146;
// includes/fn/mail_bounces.php). One row per address with its current
// state: kind of the last record, soft bounces counted from first_at, the
// message it came from, and suppressed, which the mail queue and campaigns
// read before every send. mail_outbox.status gains 'suppressed', the queue's
// outcome for a message the gate stopped; it is widened first, because the
// gate only runs once the table exists. Nothing is suppressed on a running
// site until a bounce is recorded.
function upgrade_2026_11_0_mail_bounces() {

	$status = install_column_info('mail_outbox', 'status');

	if ($status) {

		if (strpos((string) $status['Type'], "'suppressed'") !== false) {

			install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'mail_outbox.status suppressed')));

		} else {

			preg_match_all("/'((?:[^']|'')*)'/", (string) $status['Type'], $matches);

			$values = $matches[1];
			$values[] = 'suppressed';

			$definition = "ENUM('" . implode("','", $values) . "')"
				. ((($status['Null'] ?? '') === 'YES') ? ' NULL' : ' NOT NULL')
				. (($status['Default'] !== null) ? " DEFAULT '" . e((string) $status['Default']) . "'" : '');

			install_modify_column('mail_outbox', 'status', $definition);

		}

	}

	install_create_table('mail_bounces', "CREATE TABLE mail_bounces (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		address     VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
		kind        ENUM('hard','soft','complaint','manual') NOT NULL DEFAULT 'hard',
		source      VARCHAR(40) NOT NULL DEFAULT '',
		soft_count  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		first_at    INT UNSIGNED NOT NULL DEFAULT 0,
		last_at     INT UNSIGNED NOT NULL DEFAULT 0,
		message_id  VARCHAR(255) NOT NULL DEFAULT '',
		campaign_id INT UNSIGNED NOT NULL DEFAULT 0,
		suppressed  TINYINT UNSIGNED NOT NULL DEFAULT 0,
		cleared_at  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY idx_address (address)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('An e-mail address that bounces or reports your mail as spam now gets no more mail. The mail queue shows what was held back.'));

}

// The site search rollup (2026.11.0, 11.0.147; includes/fn/site_search_stats.php).
// One row per day and search term, aggregated at write time: id is the SHA-1
// of "day|term", raised by one INSERT ... ON DUPLICATE KEY UPDATE per search
// (a visit counts a term once a day), so a busy search box adds no row per
// request. searches counts the searches, zero_results those that found
// nothing, clicks the result clicks. idx_day serves the report's top terms of
// a period. The general job removes days older than 400.
function upgrade_2026_11_0_site_search_daily() {

	install_create_table('site_search_daily', "CREATE TABLE site_search_daily (
		id            CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
		day           DATE NOT NULL,
		term          VARCHAR(191) NOT NULL DEFAULT '',
		searches      INT UNSIGNED NOT NULL DEFAULT 0,
		zero_results  INT UNSIGNED NOT NULL DEFAULT 0,
		clicks        INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_day (day, searches)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('What visitors search for on your site is now counted, with the searches that found nothing.'));

}

// The real-user page speed rollup (2026.11.0, 11.0.149; includes/fn/page_vitals.php).
// One row per hour, page and width class (desktop, mobile, tablet), aggregated
// at write time: id is the SHA-1 of "day|hour|page_id|device", raised by one
// INSERT ... ON DUPLICATE KEY UPDATE per beacon. views counts the beacons; for
// each of LCP, INP (milliseconds) and CLS (× 1000) the sum of the measured
// values and how many fell into the good, needs-work and poor buckets. A
// figure a beacon did not measure adds to none of its columns. idx_day_page
// serves the reports of a period and of a page. Nothing about a visitor is
// kept; the general job removes days older than 400.
function upgrade_2026_11_0_page_vitals_hourly() {

	install_create_table('page_vitals_hourly', "CREATE TABLE page_vitals_hourly (
		id          CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
		day         DATE NOT NULL,
		hour        TINYINT UNSIGNED NOT NULL DEFAULT 0,
		page_id     INT UNSIGNED NOT NULL DEFAULT 0,
		device      ENUM('desktop','mobile','tablet') NOT NULL DEFAULT 'desktop',
		views       INT UNSIGNED NOT NULL DEFAULT 0,
		lcp_sum     BIGINT UNSIGNED NOT NULL DEFAULT 0,
		inp_sum     BIGINT UNSIGNED NOT NULL DEFAULT 0,
		cls_sum     BIGINT UNSIGNED NOT NULL DEFAULT 0,
		lcp_good    INT UNSIGNED NOT NULL DEFAULT 0,
		lcp_needs   INT UNSIGNED NOT NULL DEFAULT 0,
		lcp_poor    INT UNSIGNED NOT NULL DEFAULT 0,
		inp_good    INT UNSIGNED NOT NULL DEFAULT 0,
		inp_needs   INT UNSIGNED NOT NULL DEFAULT 0,
		inp_poor    INT UNSIGNED NOT NULL DEFAULT 0,
		cls_good    INT UNSIGNED NOT NULL DEFAULT 0,
		cls_needs   INT UNSIGNED NOT NULL DEFAULT 0,
		cls_poor    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_day_page (day, page_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('How fast your pages load in visitors\' browsers is now measured, without keeping anything about the visitor.'));

}

// Product questions (2026.11.0, 11.0.148; includes/fn/product_questions.php).
// A question about a product is a comment of kind 'question' on the product's
// thread, the staff answer a comment of kind 'answer' whose answer_of names
// the question (and whose parent_id names it too, so the threaded widget
// draws it under the question). Every comment written before this step is
// kind 'comment'. idx_answer_of finds a question's answer; the unanswered
// count reads kind with the thread index.
//
// As 11.0.31 for the same table: the columns are added in place where the
// server can; on a copying server neither the columns nor the index is
// started once this pass's budget is spent (install_pass_spent()), they wait
// for the next pass.
function upgrade_2026_11_0_product_questions() {

	$columns = array(
		'kind'      => "ENUM('comment','question','answer') NOT NULL DEFAULT 'comment'",
		'answer_of' => "INT UNSIGNED NOT NULL DEFAULT 0",
	);

	if (!install_add_columns_instant('comments', $columns)) {

		foreach ($columns as $column => $definition) {

			if (install_pass_spent()) {

				install_pause(lang(array('string' => 'comments: product questions are being added; {var:1} follows in the next pass', 'vars' => $column)));

			}

			install_add_column('comments', $column, $definition);

		}

	}

	if (install_pass_spent() && !install_index_exists('comments', 'idx_answer_of')) {

		install_pause(lang(array('string' => 'comments: product questions are being added; {var:1} follows in the next pass', 'vars' => 'idx_answer_of')));

	}

	install_add_index('comments', 'idx_answer_of', "INDEX idx_answer_of (answer_of)");

	install_note('Comments: visitors can ask a question about a product and staff can answer it; every comment written before this version stays a comment.', 'work');

}

// The AI fetch counter (2026.11.0, 11.0.150; waf_ai_fetch_flush() in
// waf.php). One row per day, bot and page, aggregated at write time: id is
// the SHA-1 of "day|bot|page_id", raised by one INSERT ... ON DUPLICATE KEY
// UPDATE per request the firewall let through from an AI user fetcher or
// search indexer. bot is the catalogue name (ChatGPT-User) for a fetcher the
// published ranges proved, 'unverified' for a claim they did not, always on
// page 0; page_id is 0 for anything that is not a page. idx_day_bot serves the
// fetches per bot and day. Derived data: a wrong bucket is truncated and the
// next days fill again.
function upgrade_2026_11_0_ai_fetch_daily() {

	install_create_table('ai_fetch_daily', "CREATE TABLE ai_fetch_daily (
		id       CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
		day      DATE NOT NULL,
		bot      VARCHAR(40) NOT NULL DEFAULT '',
		page_id  INT UNSIGNED NOT NULL DEFAULT 0,
		fetches  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_day_bot (day, bot)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('Visits of AI assistants and AI search engines to your pages are now counted each day.'));

}

// Pre-order of a product (2026.11.0, 11.0.151; includes/fn/preorder.php).
//
// preorder marks a product sold before its stock arrives, preorder_date the
// day it ships from. 0 and NULL mean no pre-order, so the two columns change
// nothing on existing rows.
function upgrade_2026_11_0_product_preorder() {

	install_add_column('products', 'preorder', "TINYINT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('products', 'preorder_date', "DATE NULL DEFAULT NULL");

	install_note('Products: a product can be sold on pre-order until the date its stock is expected; the catalog, the cart and the order mails show the date it ships from.', 'work');

}

// Where a file's bytes are (2026.11.0, 11.0.152; includes/fn/file_storage.php).
// storage 'local' is data/files on the web server, 's3' the object store of
// Site Settings, Storage, under the key in storage_key. Every row is local
// after this step; the general job moves files only once the switch is on.
// No index: the move job walks the primary key, and a count by storage is a
// settings screen's read.
//
// As 11.0.148: in place where the server can; on a copying server a column
// is not started once this pass's budget is spent.
function upgrade_2026_11_0_file_storage() {

	$columns = array(
		'storage'     => "ENUM('local','s3') NOT NULL DEFAULT 'local'",
		'storage_key' => "VARCHAR(255) NOT NULL DEFAULT ''",
	);

	if (!install_add_columns_instant('files', $columns)) {

		foreach ($columns as $column => $definition) {

			if (install_pass_spent()) {

				install_pause(lang(array('string' => 'files: the storage place of files is being added; {var:1} follows in the next pass', 'vars' => $column)));

			}

			install_add_column('files', $column, $definition);

		}

	}

	install_note('Files: each file records whether its bytes are on the web server or in the object store; every existing file stays on the web server.', 'work');

}

// Page experiments (2026.11.0, 11.0.153; includes/fn/experiments.php). An
// experiment names a live designed page, a goal and a status (draft, running,
// paused, ended); idx_page finds a page's running one. Its variants are the
// live page itself (draft_page_id 0) and draft pages, each with a short key
// kept in the visitor's pg_exp cookie and a weight for the draw; idx_key
// keeps a key once per experiment. experiment_hourly is the rollup of views
// and goals per hour and variant, aggregated at write time: id is the SHA-1
// of "day|hour|experiment|variant", raised by one INSERT ... ON DUPLICATE
// KEY UPDATE per event, never a row per visitor.
function upgrade_2026_11_0_page_experiments() {

	install_create_table('experiments', "CREATE TABLE experiments (
		id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
		page_id           INT UNSIGNED NOT NULL DEFAULT 0,
		name              VARCHAR(100) NOT NULL DEFAULT '',
		status            ENUM('draft','running','paused','ended') NOT NULL DEFAULT 'draft',
		goal_kind         ENUM('form','order','click','page') NOT NULL DEFAULT 'form',
		goal_target       VARCHAR(255) NOT NULL DEFAULT '',
		started_at        INT UNSIGNED NOT NULL DEFAULT 0,
		ended_at          INT UNSIGNED NOT NULL DEFAULT 0,
		winner_variant_id INT UNSIGNED NOT NULL DEFAULT 0,
		created_user_id   INT UNSIGNED NOT NULL DEFAULT 0,
		created_at        INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at        INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_page (page_id, status)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('experiment_variants', "CREATE TABLE experiment_variants (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		experiment_id INT UNSIGNED NOT NULL DEFAULT 0,
		draft_page_id INT UNSIGNED NOT NULL DEFAULT 0,
		variant_key   VARCHAR(8) NOT NULL DEFAULT '',
		weight        TINYINT UNSIGNED NOT NULL DEFAULT 50,
		PRIMARY KEY (id),
		UNIQUE KEY idx_key (experiment_id, variant_key)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('experiment_hourly', "CREATE TABLE experiment_hourly (
		id            CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
		day           DATE NOT NULL,
		hour          TINYINT UNSIGNED NOT NULL DEFAULT 0,
		experiment_id INT UNSIGNED NOT NULL DEFAULT 0,
		variant_id    INT UNSIGNED NOT NULL DEFAULT 0,
		views         INT UNSIGNED NOT NULL DEFAULT 0,
		goals         INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_exp_day (experiment_id, day)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Page experiments: a designed page can now be compared with a draft variant; the tables for experiments, their variants and the hourly views and goals are in place.', 'work');

}

// Contact groups filled by rules (2026.11.0, 11.0.155; includes/fn/audiences.php).
// A group of kind 'dynamic' keeps its rules as JSON in rules; the general job
// recomputes it at most once an hour (computed_at) and walks a big one in
// pages of contact ids (compute_cursor). contacts_contact_groups_xref.source
// says who put a contact in a group: every row written before this step is
// 'hand', so a recompute, which removes only 'rule' rows, never touches a
// hand-kept member. idx_group_source serves that removal.
//
// The xref table may be large: as 11.0.148, its column is added in place
// where the server can; on a copying server neither the column nor the
// index is started once this pass's budget is spent.
function upgrade_2026_11_0_contact_group_rules() {

	install_add_column('contact_groups', 'kind', "ENUM('static','dynamic') NOT NULL DEFAULT 'static'");
	install_add_column('contact_groups', 'rules', "TEXT NULL");
	install_add_column('contact_groups', 'computed_at', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('contact_groups', 'compute_cursor', "INT UNSIGNED NOT NULL DEFAULT 0");

	$columns = array(
		'source' => "ENUM('hand','form','product','rule') NOT NULL DEFAULT 'hand'",
	);

	if (!install_add_columns_instant('contacts_contact_groups_xref', $columns)) {

		if (install_pass_spent()) {

			install_pause(lang(array('string' => 'contact groups: who added each member is being recorded; {var:1} follows in the next pass', 'vars' => 'source')));

		}

		install_add_column('contacts_contact_groups_xref', 'source', $columns['source']);

	}

	if (install_pass_spent() && !install_index_exists('contacts_contact_groups_xref', 'idx_group_source')) {

		install_pause(lang(array('string' => 'contact groups: who added each member is being recorded; {var:1} follows in the next pass', 'vars' => 'idx_group_source')));

	}

	install_add_index('contacts_contact_groups_xref', 'idx_group_source', "INDEX idx_group_source (contact_group_id, source)");

	install_note('Contact groups: a group can be filled by rules; every member added so far stays as added by hand.', 'work');

}

// The content import framework (2026.11.0, 11.0.156; includes/fn/importers.php).
// imports holds one row per run of an uploaded export: its kind, the mapping
// chosen on import.php, the counts and the report. import_items lists every
// row a run made by writer kind and source key: idx_source lets a resumed or
// repeated run skip a source key already written, idx_item finds the import
// of a row, and the 30-day undo walks a run's rows. No column is added to the
// tables the rows are written to.
function upgrade_2026_11_0_imports() {

	install_create_table('imports', "CREATE TABLE imports (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		kind        ENUM('wordpress','woocommerce','shopify','squarespace','webflow','wix') NOT NULL DEFAULT 'wordpress',
		file_name   VARCHAR(255) NOT NULL DEFAULT '',
		status      ENUM('uploaded','dry_run','running','done','failed','undone') NOT NULL DEFAULT 'uploaded',
		mapping     TEXT NULL,
		counts      TEXT NULL,
		`cursor`    VARCHAR(255) NOT NULL DEFAULT '',
		report      MEDIUMTEXT NULL,
		user_id     INT UNSIGNED NOT NULL DEFAULT 0,
		created_at  INT UNSIGNED NOT NULL DEFAULT 0,
		started_at  INT UNSIGNED NOT NULL DEFAULT 0,
		finished_at INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('import_items', "CREATE TABLE import_items (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		import_id   INT UNSIGNED NOT NULL DEFAULT 0,
		kind        ENUM('record','page','file','comment','contact','product','redirect','user') NOT NULL DEFAULT 'record',
		item_id     INT UNSIGNED NOT NULL DEFAULT 0,
		source_key  VARCHAR(191) NOT NULL DEFAULT '',
		PRIMARY KEY (id),
		UNIQUE KEY idx_source (import_id, kind, source_key),
		KEY idx_item (kind, item_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Import: exports of WordPress, WooCommerce and Shopify can be brought in from a file; every run keeps the list of what it made, so it can be undone for 30 days.', 'work');

}

// Disabled users and imported authors (2026.11.0, 11.0.160; includes/fn/auth.php,
// includes/import/write_user.php). user.user_disabled_at is 0 for an enabled
// account, else the moment it was disabled: such an account matches no
// credential (password, reset link, provider, passkey, API key) and a live
// session ends at its next request. A stamp, not a flag, so "since when"
// costs nothing. Every account on a running site stays enabled.
// import_items.kind gains 'user' for the authors a WordPress import makes,
// so the undo can remove one that nobody has taken over.
function upgrade_2026_11_0_user_disabled() {

	install_add_column('user', 'user_disabled_at', "INT UNSIGNED NOT NULL DEFAULT 0");

	// Widened only when the value is missing, so a second run rebuilds nothing.
	$info = install_column_info('import_items', 'kind');

	if (is_array($info) && (strpos((string) $info['Type'], "'user'") === false)) {
		install_modify_column('import_items', 'kind', "ENUM('record','page','file','comment','contact','product','redirect','user') NOT NULL DEFAULT 'record'");
	} else {
		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'import_items.kind user')));
	}

	install_note(lang('You can disable a user\'s account instead of deleting it. Every account stays enabled.'));

}

// Appointment bookings (2026.11.0, 11.0.157; includes/fn/bookings.php).
// booking_services are what can be booked (length and buffers in minutes,
// price in minor units), booking_staff the panel users who take bookings with
// their weekly hours and dated exceptions as JSON, bookings the appointments
// with their times in UTC. slot_at is a copy of start_at on every row but a
// cancelled one, where it is NULL; the unique key on (staff_id, lane, slot_at)
// refuses a second live row for one slot (NULLs never collide, so a cancelled
// booking gives its slot back and keeps its real time in start_at). lane is 0
// on a booking of a staff member; one nobody takes has staff_id 0 and as lane
// the id of the first room or device it holds. A
// visitor's hold is a 'held' row until hold_until, and a second visitor's
// INSERT on the same slot is the "just taken" answer.
// manage_token is the sha256 of the manage link's token, never the token.
// New tables only; nothing reads them until a service is created.
function upgrade_2026_11_0_bookings() {

	// deposit: the amount asked in advance in minor units, 0 none;
	// deposit_product_id: the product its order line names. own_hours: NULL
	// while staff members take the service; otherwise nobody does and these are
	// its weekly hours, in the shape of booking_staff.hours. place: where its
	// bookings take place, '' for the organization's address.
	install_create_table('booking_services', "CREATE TABLE booking_services (
		id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
		name               VARCHAR(100) NOT NULL DEFAULT '',
		description        VARCHAR(255) NOT NULL DEFAULT '',
		length_minutes     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		buffer_before      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		buffer_after       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		price              INT UNSIGNED NOT NULL DEFAULT 0,
		capacity           TINYINT UNSIGNED NOT NULL DEFAULT 1,
		enabled            TINYINT UNSIGNED NOT NULL DEFAULT 1,
		sort_order         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		created_at         INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at         INT UNSIGNED NOT NULL DEFAULT 0,
		deposit            INT UNSIGNED NOT NULL DEFAULT 0,
		deposit_product_id INT UNSIGNED NOT NULL DEFAULT 0,
		own_hours          TEXT NULL,
		place              VARCHAR(255) NOT NULL DEFAULT '',
		PRIMARY KEY (id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('booking_staff', "CREATE TABLE booking_staff (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		user_id      INT UNSIGNED NOT NULL DEFAULT 0,
		service_ids  TEXT NULL,
		hours        TEXT NULL,
		exceptions   TEXT NULL,
		enabled      TINYINT UNSIGNED NOT NULL DEFAULT 1,
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY idx_user (user_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	// order_id: the deposit's order, 0 none; paid_at: when it was paid, 0
	// unpaid.
	install_create_table('bookings', "CREATE TABLE bookings (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		service_id    INT UNSIGNED NOT NULL DEFAULT 0,
		staff_id      INT UNSIGNED NOT NULL DEFAULT 0,
		user_id       INT UNSIGNED NOT NULL DEFAULT 0,
		name          VARCHAR(100) NOT NULL DEFAULT '',
		email         VARCHAR(191) NOT NULL DEFAULT '',
		phone         VARCHAR(40) NOT NULL DEFAULT '',
		start_at      INT UNSIGNED NOT NULL DEFAULT 0,
		end_at        INT UNSIGNED NOT NULL DEFAULT 0,
		slot_at       INT UNSIGNED NULL DEFAULT NULL,
		status        ENUM('held','requested','confirmed','cancelled','no_show','done') NOT NULL DEFAULT 'held',
		source        VARCHAR(20) NOT NULL DEFAULT 'site',
		manage_token  CHAR(64) NOT NULL DEFAULT '',
		hold_until    INT UNSIGNED NOT NULL DEFAULT 0,
		notes         TEXT NULL,
		created_at    INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at    INT UNSIGNED NOT NULL DEFAULT 0,
		order_id      INT UNSIGNED NOT NULL DEFAULT 0,
		paid_at       INT UNSIGNED NOT NULL DEFAULT 0,
		lane          INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY idx_staff_slot (staff_id, lane, slot_at),
		KEY idx_start (start_at),
		KEY idx_user (user_id),
		KEY idx_email (email),
		KEY idx_order_id (order_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Bookings: the tables of appointment services, the staff who take them and the bookings are in place; nothing changes until a service is created.', 'work');

}

// The fee of a designed form (2026.11.0, 11.0.158; includes/fn/form_payments.php).
// custom_form_pages.payment holds the form's payment setting as JSON in the
// pg_form_fee_settings_clean() shape; NULL or '' is a form without a fee.
// A record of a form with a fee points at its one-line order through
// forms.order_id; the order carries nothing. forms.paid_at is the time the
// order was completed, 0 while unpaid. idx_order_id serves the completion's
// lookup of the record by its order; the Unpaid list filter reads page_id
// first and needs no index of its own. Every existing row keeps 0 / NULL:
// no form had a fee before this step.
function upgrade_2026_11_0_form_fee() {

	install_add_column('custom_form_pages', 'payment', "TEXT NULL");
	install_add_column('forms', 'order_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('forms', 'paid_at', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('forms', 'idx_order_id', "INDEX idx_order_id (order_id)");

	install_note('Forms: a form made in the visual designer can ask for a fee, charged as a one-line order of a product; every existing form stays free.', 'work');

}

// Store credit (2026.11.0, 11.0.159; includes/fn/store_credit.php): a gift
// card bound to a customer. Every existing card keeps user_id 0 and kind
// 'gift', so it stays a plain gift card. expires_at is the moment the card
// stops (unix time, 0 = never); expiration_date is still what the checkout
// reads, and the writer fills both.
function upgrade_2026_11_0_store_credit() {

	install_add_column('gift_cards', 'user_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('gift_cards', 'kind', "ENUM('gift','points','refund','manual','referral') NOT NULL DEFAULT 'gift'");
	install_add_column('gift_cards', 'reason', "VARCHAR(255) NOT NULL DEFAULT ''");
	install_add_column('gift_cards', 'issued_by', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('gift_cards', 'expires_at', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('gift_cards', 'idx_user', "INDEX idx_user (user_id)");

	install_note('Gift cards: a card can belong to a customer as store credit, with where it came from, why it was issued and when it expires.', 'work');

}

// A referral's reward as store credit (11.0.245, includes/fn/referral.php):
// gift_cards.kind gains 'referral' at the end. A database that ran 11.0.159
// before this release has the four values; a new install gets all five from
// 11.0.159 and skips here. The enum is widened from what is there, never
// narrowed, NOT NULL and its default kept as read.
function upgrade_2026_11_0_referral_credit() {

	$kind = install_column_info('gift_cards', 'kind');

	if (!is_array($kind) || (stripos((string) $kind['Type'], "'referral'") !== false)) {

		install_skipped('gift_cards.kind already holds referral');

		return;

	}

	preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", (string) $kind['Type'], $matches);
	$values = array();

	foreach ($matches[1] as $value) {
		$values[] = "'" . $value . "'";
	}

	$values[] = "'referral'";

	$default = ((string) $kind['Default'] !== '') ? (string) $kind['Default'] : 'gift';

	install_modify_column('gift_cards', 'kind', "ENUM(" . implode(',', $values) . ") NOT NULL DEFAULT '" . $default . "'");

	install_note('Store credit: a customer\'s reward for bringing a friend can be kept as store credit of its own kind.', 'work');

}

// The booking e-mails (2026.11.0, 11.0.161; includes/fn/booking_messages.php).
// Campaign profiles of four new actions mail a booking's customer when it is
// confirmed, before it starts, when it is moved and when it is cancelled. A
// campaign made from such a profile copies the action into
// email_campaigns.action, so both lists are widened, as
// upgrade_2026_11_0_subscription_price_notice() does: the list is read first
// and only appended to, each value once, the null rule and the default kept.
function upgrade_2026_11_0_booking_campaigns() {

	$actions = array('booking_confirmed', 'booking_reminder', 'booking_rescheduled', 'booking_cancelled');

	foreach (array('email_campaign_profiles', 'email_campaigns') as $table) {

		$action = install_column_info($table, 'action');

		if (!upgrade_2026_11_0_action_is_enum($action)) {

			continue;

		}

		preg_match_all("/'((?:[^']|'')*)'/", (string) $action['Type'], $matches);

		$values = $matches[1];
		$added = false;

		foreach ($actions as $value) {

			if (!in_array($value, $values, true)) {

				$values[] = $value;
				$added = true;

			}

		}

		if (!$added) {

			install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => $table . '.action booking_*')));

			continue;

		}

		$definition = "ENUM('" . implode("','", $values) . "')"
			. ((($action['Null'] ?? '') === 'YES') ? ' NULL' : ' NOT NULL')
			. (($action['Default'] !== null) ? " DEFAULT '" . e((string) $action['Default']) . "'" : '');

		install_modify_column($table, 'action', $definition);

	}

	install_note('E-mail campaigns: automatic e-mails gain the booking confirmed, booking reminder, booking rescheduled and booking cancelled actions. Nothing is sent until such a profile is created.', 'work');

}

// Stock per location (2026.11.0, 11.0.162; includes/fn/stock_locations.php).
// stock_locations are the places units are kept (warehouse, shop,
// consignment); product_stock holds a product's quantity at one location,
// one row per pair; stock_moves records every change made through the
// writer (signed delta, quantity left at the location, reason, reference,
// who). products.inventory_quantity stays and is kept as the sum of a
// product's rows by the writer, so every reader of the total is unchanged.
// shipping_methods.stock_location_id and orders.stock_location_id name the
// location an order ships from (0 = the default). New tables and columns
// only; no data moves: rows appear when the operator adds the first location.
function upgrade_2026_11_0_stock_locations() {

	// closed_to_sale: 1 for a location whose units are not for sale.
	install_create_table('stock_locations', "CREATE TABLE stock_locations (
		id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
		name           VARCHAR(100) NOT NULL DEFAULT '',
		address        TEXT NULL,
		enabled        TINYINT UNSIGNED NOT NULL DEFAULT 1,
		is_default     TINYINT UNSIGNED NOT NULL DEFAULT 0,
		sort_order     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		created_at     INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at     INT UNSIGNED NOT NULL DEFAULT 0,
		closed_to_sale TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('product_stock', "CREATE TABLE product_stock (
		product_id   INT UNSIGNED NOT NULL DEFAULT 0,
		location_id  INT UNSIGNED NOT NULL DEFAULT 0,
		quantity     INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (product_id, location_id),
		KEY idx_location (location_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('stock_moves', "CREATE TABLE stock_moves (
		id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
		product_id      INT UNSIGNED NOT NULL DEFAULT 0,
		location_id     INT UNSIGNED NOT NULL DEFAULT 0,
		delta           INT NOT NULL DEFAULT 0,
		quantity_after  INT UNSIGNED NOT NULL DEFAULT 0,
		reason          VARCHAR(32) NOT NULL DEFAULT '',
		ref             VARCHAR(64) NOT NULL DEFAULT '',
		note            VARCHAR(255) NOT NULL DEFAULT '',
		user_id         INT UNSIGNED NOT NULL DEFAULT 0,
		created_at      INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_product (product_id, created_at),
		KEY idx_location (location_id, created_at),
		KEY idx_created (created_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_add_column('shipping_methods', 'stock_location_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('orders', 'stock_location_id', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Stock locations: the tables for stock kept per location and its history are in place; nothing changes until a location is added.', 'work');

}

// The site as a Fediverse actor (2026.11.0, 11.0.163; includes/fn/activitypub.php).
// ap_followers holds one row per remote actor that follows the site, with
// its inbox and shared inbox; ap_outbox the activities queued for delivery,
// one row per inbox, retried with backoff by the general job; ap_blocks the
// actors and domains whose requests are refused. A reply from the Fediverse
// is a comment: comments.remote_actor and remote_id name its sender and its
// note, so a repeated delivery or a Delete finds it; local comments keep ''.
// The actor's settings and key pair are not config columns (the stock
// config row has no room left, data/config-table-no-varchar.md) but two
// config_text rows written by the code: ap_settings (JSON) and ap_keys (the
// private key sealed with the site's key). Everything stays off until
// ap_settings switches it on.
function upgrade_2026_11_0_activitypub() {

	install_create_table('ap_followers', "CREATE TABLE ap_followers (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		actor_id     VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
		inbox        VARCHAR(255) NOT NULL DEFAULT '',
		shared_inbox VARCHAR(255) NOT NULL DEFAULT '',
		name         VARCHAR(100) NOT NULL DEFAULT '',
		avatar       VARCHAR(255) NOT NULL DEFAULT '',
		followed_at  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY idx_actor (actor_id(191))
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('ap_outbox', "CREATE TABLE ap_outbox (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		activity_id VARCHAR(255) NOT NULL DEFAULT '',
		inbox       VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
		body        MEDIUMTEXT NULL,
		attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
		next_at     INT UNSIGNED NOT NULL DEFAULT 0,
		state       ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued',
		created_at  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_due (state, next_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('ap_blocks', "CREATE TABLE ap_blocks (
		id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
		kind       ENUM('actor','domain') NOT NULL DEFAULT 'actor',
		value      VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
		created_at INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY idx_block (kind, value(191))
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	// Instantly where the server can, so a site with many comments does not
	// wait for a copy of the table; copied otherwise.
	$remote = array(
		'remote_actor' => "VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT ''",
		'remote_id'    => "VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT ''",
	);

	if (!install_add_columns_instant('comments', $remote)) {

		foreach ($remote as $column => $definition) {

			install_add_column('comments', $column, $definition);

		}

	}

	install_add_index('comments', 'idx_remote', "INDEX idx_remote (remote_id(191))");

	install_note('Fediverse (ActivityPub): the site can be followed from Mastodon and other Fediverse services. It stays off until it is switched on.', 'work');

}

// The form list view sorts and filters by a submission's address name
// (2026.11.0, 11.0.164; get_standard_fields_for_view() in includes/fn/forms.php),
// but its order-by and filter field columns are ENUMs that never listed
// 'address_name', so a view set to it was saved with ''. Each list is read
// first and only appended to, the null rule and the default kept, so a value
// another step added stays ('random' in order_by_1 included) and a second run
// finds the value and changes nothing.
function upgrade_2026_11_0_form_list_view_address() {

	$columns = array(
		array('form_list_view_pages', 'order_by_1_standard_field'),
		array('form_list_view_pages', 'order_by_2_standard_field'),
		array('form_list_view_pages', 'order_by_3_standard_field'),
		array('form_list_view_filters', 'standard_field'),
	);

	foreach ($columns as $column) {

		list($table, $name) = $column;

		$info = install_column_info($table, $name);

		if (!$info) {

			continue;

		}

		// 11.0.374 made the column plain text, which takes every value.
		if (stripos(trim((string) $info['Type']), 'enum(') !== 0) {

			install_skipped(lang(array('string' => '{var:1} is plain text already', 'vars' => $table . '.' . $name)));

			continue;

		}

		preg_match_all("/'((?:[^']|'')*)'/", (string) $info['Type'], $matches);

		$values = $matches[1];

		if (in_array('address_name', $values, true)) {

			install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => $table . '.' . $name . ' address_name')));

			continue;

		}

		$values[] = 'address_name';

		$definition = "ENUM('" . implode("','", $values) . "')"
			. ((($info['Null'] ?? '') === 'YES') ? ' NULL' : ' NOT NULL')
			. (($info['Default'] !== null) ? " DEFAULT '" . e((string) $info['Default']) . "'" : '');

		install_modify_column($table, $name, $definition);

	}

	install_note('Form list views: the order-by and filter fields can hold the address name. Existing views do not change.', 'work');

}

// EU VAT id on the order (2026.11.0, 11.0.165; includes/fn/vat_checkout.php).
// vat_id is the VAT id VIES confirmed when the order took the reverse charge,
// vat_checked_at the time of that check, vat_request_id the VIES consultation
// number; all empty (0) on an order that was not checked. Written at checkout
// only, never from the contact card. New columns only; no data moves.
function upgrade_2026_11_0_order_vat_id() {

	install_add_column('orders', 'vat_id', "VARCHAR(20) NOT NULL DEFAULT ''");
	install_add_column('orders', 'vat_checked_at', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('orders', 'vat_request_id', "VARCHAR(32) NOT NULL DEFAULT ''");

	install_note(lang('An order keeps the EU VAT number that was checked at the checkout. Earlier orders have none.'));

}

// Today's search engines appended to visitors.referring_search_engine:
// Yandex was counted as a referral and the rest as plain referring sites.
// The type is read first and only missing names are appended, after the
// last value, so the column keeps one byte per row and the table is not
// rewritten; a value a later release added stays.
function upgrade_2026_11_0_search_engines() {

	$info = install_column_info('visitors', 'referring_search_engine');

	if (!is_array($info)) {
		return install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'visitors.referring_search_engine')));
	}

	$type = trim((string)$info['Type']);

	if (preg_match('/^enum\(.*\)$/is', $type) !== 1) {
		return install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'visitors.referring_search_engine')));
	}

	$add = array();

	foreach (array('Yandex', 'DuckDuckGo', 'Ecosia', 'Brave Search', 'Qwant', 'Startpage', 'Baidu', 'Naver', 'Seznam') as $name) {

		if (strpos($type, "'" . $name . "'") === false) {
			$add[] = "'" . $name . "'";
		}

	}

	if (count($add) === 0) {
		return install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'visitors.referring_search_engine')));
	}

	// The column's own collation is kept: another one would rewrite the table.
	$collation = (string)db_value("SELECT COLLATION_NAME FROM information_schema.COLUMNS
		WHERE (TABLE_SCHEMA = DATABASE()) AND (TABLE_NAME = 'visitors') AND (COLUMN_NAME = 'referring_search_engine')");

	$collate = (preg_match('/^[A-Za-z0-9_]+$/', $collation) === 1) ? " COLLATE " . $collation : '';

	return install_modify_column('visitors', 'referring_search_engine', preg_replace('/\)$/', ',' . implode(',', $add) . ')', $type) . $collate . " NOT NULL DEFAULT ''");

}

// Fediverse likes and boosts (2026.11.0, 11.0.167; includes/fn/activitypub_inbox.php).
// One row per remote actor, kind and object: reaction_key is the sha1 of the
// three, so a repeated delivery is ignored by the unique key; an Undo deletes
// by its activity id or the recomputed key, a Delete of the actor by actor.
// object_id is the address of one of the site's own objects; the counts are
// COUNT(*) per object and kind.
function upgrade_2026_11_0_ap_reactions() {

	install_create_table('ap_reactions', "CREATE TABLE ap_reactions (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		kind         ENUM('like','announce') NOT NULL DEFAULT 'like',
		actor_id     VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
		object_id    VARCHAR(255) NOT NULL DEFAULT '',
		activity_id  VARCHAR(255) NOT NULL DEFAULT '',
		reaction_key CHAR(40) NOT NULL DEFAULT '',
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY idx_reaction (reaction_key),
		KEY idx_object (object_id(191), kind),
		KEY idx_activity (activity_id(191)),
		KEY idx_actor (actor_id(191))
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

}

// The last change of a return (2026.11.0, 11.0.168; pg_return_touch_sql() in
// includes/fn/returns.php). The status stamps do not cover every change: a
// refused refund resets refunded_at, a return label changes carrier_code
// without one. GET /returns?modified_since= pages on (updated_at, id). The
// fill reads the latest status stamp of rows still at 0, so a second run
// changes nothing.
function upgrade_2026_11_0_return_updated_at() {

	install_add_column('order_returns', 'updated_at', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('order_returns', 'idx_updated', "INDEX idx_updated (updated_at, id)");

	db("UPDATE order_returns
		SET updated_at = GREATEST(requested_at, decided_at, shipped_at, received_at, refunded_at, closed_at)
		WHERE updated_at = 0");

	install_note('Returns: the time of a return\'s last change is kept, so the external API lists the returns changed since a given moment.', 'work');

}

// Booking deposits (2026.11.0, 11.0.169; includes/fn/booking_deposits.php),
// in the shape of the form fee (11.0.158). booking_services.deposit is the
// amount asked in advance in minor units (0 = none), deposit_product_id the
// product the deposit order's one line names; a service asks for a deposit
// only with both. bookings.order_id points at the deposit order (the order
// carries nothing) and bookings.paid_at is the moment that order was paid,
// written once (0 = unpaid). Every existing service and booking keeps 0.
function upgrade_2026_11_0_booking_deposit() {

	install_add_column('booking_services', 'deposit', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('booking_services', 'deposit_product_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('bookings', 'order_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('bookings', 'paid_at', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('bookings', 'idx_order_id', "INDEX idx_order_id (order_id)");

	install_note('Bookings: a service can ask for a deposit, charged as a one-line order of a product; every existing service asks for none.', 'work');

}

// Campaign-profile action "joined a group" (2026.11.0, 11.0.170;
// pg_contact_group_joined_heard() in includes/fn/mail.php): a profile of
// action contact_group_joined names the group in action_item_id and sends
// one mail to each contact put into it. Both action columns take the value,
// because create_auto_email_campaigns() copies the profile's action into the
// campaign row and an unlisted value is stored as ''. As in
// upgrade_2026_11_0_booking_campaigns(): the list is read first and only
// widened at its end, the null rule and the default kept as they are.
function upgrade_2026_11_0_contact_group_joined_campaigns() {

	foreach (array('email_campaign_profiles', 'email_campaigns') as $table) {

		$action = install_column_info($table, 'action');

		if (!upgrade_2026_11_0_action_is_enum($action)) {

			continue;

		}

		preg_match_all("/'((?:[^']|'')*)'/", (string) $action['Type'], $matches);

		if (in_array('contact_group_joined', $matches[1], true)) {

			install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => $table . '.action contact_group_joined')));

			continue;

		}

		$values = $matches[1];
		$values[] = 'contact_group_joined';

		$definition = "ENUM('" . implode("','", $values) . "')"
			. ((($action['Null'] ?? '') === 'YES') ? ' NULL' : ' NOT NULL')
			. (($action['Default'] !== null) ? " DEFAULT '" . e((string) $action['Default']) . "'" : '');

		install_modify_column($table, 'action', $definition);

	}

	install_note('E-mail campaigns: automatic e-mails gain the joined a contact group action, one e-mail to each contact put into the chosen group. Nothing is sent until such a profile is created.', 'work');

}

// Store credit mails (2026.11.0, 11.0.171; includes/fn/store_credit_mails.php):
// the campaign profile actions credit_issued and credit_expiring appended to
// email_campaign_profiles.action and email_campaigns.action. The values are
// read first and only appended, so a value a later step added is kept. The
// expiring notice goes once per card without a column: the general job sends
// the cards whose notice moment fell since its last pass.
function upgrade_2026_11_0_credit_campaigns() {

	$actions = array('credit_issued', 'credit_expiring');

	foreach (array('email_campaign_profiles', 'email_campaigns') as $table) {

		$action = install_column_info($table, 'action');

		if (!upgrade_2026_11_0_action_is_enum($action)) {

			continue;

		}

		preg_match_all("/'((?:[^']|'')*)'/", (string) $action['Type'], $matches);

		$values = $matches[1];
		$added = false;

		foreach ($actions as $value) {

			if (!in_array($value, $values, true)) {

				$values[] = $value;
				$added = true;

			}

		}

		if (!$added) {

			install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => $table . '.action credit_*')));

			continue;

		}

		$definition = "ENUM('" . implode("','", $values) . "')"
			. ((($action['Null'] ?? '') === 'YES') ? ' NULL' : ' NOT NULL')
			. (($action['Default'] !== null) ? " DEFAULT '" . e((string) $action['Default']) . "'" : '');

		install_modify_column($table, 'action', $definition);

	}

	install_note('E-mail campaigns: automatic e-mails gain the store credit issued and store credit expiring actions. Nothing is sent until such a profile is created.', 'work');

}

// The scopes an OAuth refresh narrowed the new access token to (2026.11.0,
// 11.0.71; RFC 6749 6): a JSON list like scopes, NULL when the token holds the
// whole consent - every existing row, every team device and every refresh
// sent without a scope. Written by api_device_rotate_pair(), read by
// api_device_authenticate(); scopes, the consent, never changes.
function upgrade_2026_11_0_api_device_access_scopes() {

	install_add_column('api_devices', 'access_scopes', "TEXT NULL");

	install_note('OAuth connections: a refresh that asks for fewer permissions now gives an access token limited to them. Existing connections keep working as before.', 'work');

}

// Workspace note groups and the notes lock (2026.11.0, 11.0.119;
// includes/workspace/note_groups.php).
//
// ws_note_groups: a person's own folders in My Notes (color is a ws_palette()
// place, 0 none). ws_note_places: which group a person keeps a note in, one
// row per person and note; a group's notes are its rows, whoever put them
// there. ws_note_group_shares: a group shared with a person (read or edit) or
// in a channel, shaped as ws_note_shares. A group's share is written as
// ordinary ws_note_shares rows whose via_group names the group, so every
// reader of note shares works on them unchanged and taking the group back
// deletes only its own rows. ws_note_locks: a person's notes PIN (hash), how
// long an opened lock stays open (open_minutes: 0 every time, 65535 until
// sign-out) and the wrong tries; ws_notes.locked and ws_note_groups.locked
// mark what is behind it. Running sites change nothing until a person makes
// a group or sets a PIN.
function upgrade_2026_11_0_workspace_note_groups() {

	install_create_table('ws_note_groups', "CREATE TABLE ws_note_groups (
		id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
		user_id    INT UNSIGNED NOT NULL DEFAULT 0,
		name       VARCHAR(100) NOT NULL DEFAULT '',
		color      TINYINT UNSIGNED NOT NULL DEFAULT 0,
		sort       INT UNSIGNED NOT NULL DEFAULT 0,
		locked     TINYINT(1) NOT NULL DEFAULT 0,
		created_at INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_user (user_id, sort)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('ws_note_places', "CREATE TABLE ws_note_places (
		user_id    INT UNSIGNED NOT NULL DEFAULT 0,
		note_id    INT UNSIGNED NOT NULL DEFAULT 0,
		group_id   INT UNSIGNED NOT NULL DEFAULT 0,
		sort       INT UNSIGNED NOT NULL DEFAULT 0,
		created_at INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (user_id, note_id),
		KEY idx_group (group_id, sort)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('ws_note_group_shares', "CREATE TABLE ws_note_group_shares (
		id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
		group_id   INT UNSIGNED NOT NULL DEFAULT 0,
		user_id    INT UNSIGNED NOT NULL DEFAULT 0,
		channel_id INT UNSIGNED NOT NULL DEFAULT 0,
		can_edit   TINYINT(1) NOT NULL DEFAULT 0,
		message_id INT UNSIGNED NOT NULL DEFAULT 0,
		shared_by  INT UNSIGNED NOT NULL DEFAULT 0,
		created_at INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_group (group_id),
		KEY idx_user (user_id, group_id),
		KEY idx_channel (channel_id, group_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('ws_note_locks', "CREATE TABLE ws_note_locks (
		user_id      INT UNSIGNED NOT NULL DEFAULT 0,
		pin_hash     VARCHAR(255) NOT NULL DEFAULT '',
		open_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 5,
		fails        TINYINT UNSIGNED NOT NULL DEFAULT 0,
		wait_until   INT UNSIGNED NOT NULL DEFAULT 0,
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (user_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_add_column('ws_notes', 'locked', "TINYINT(1) NOT NULL DEFAULT 0");
	install_add_column('ws_note_shares', 'via_group', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('ws_note_shares', 'idx_via_group', "INDEX idx_via_group (via_group, user_id)");

	install_note('Workspace: notes can be kept in groups, groups can be shared, and notes and groups can be locked with a PIN. Nothing changes until someone makes a group or sets a PIN.', 'work');

}

// The agent registry and the channel-agent row (2026.11.0, 11.0.172;
// includes/workspace/agents.php).
//
// ws_agents: one row per agent with a door, any number per kind (claude,
// app, model), each called by its own handle (alias shape, never a person's
// user name). The door is how the site wakes it: push (door_url, the sealed
// door_secret) or poll; its failures, last knock and last error show on its
// card. wake_every / wake_next_at / wake_note are its schedule.
// ws_channel_agents: an agent in a channel - allowed (the member row), what
// wakes it, the tier the channel's manager allows and the loop-guard switch.
// It decides waking and the tier only: an application keeps reading with its
// owner's reach. No row means the agent's defaults (Claude: claude_access).
//
// Today's Claude routine becomes the first row: its address and sealed token
// are copied from config, whose columns stay unread for one release (files
// can land before the upgrade runs). A site without a routine gets no row.
function upgrade_2026_11_0_ws_agents() {

	// token_limit: a model assistant's monthly tokens, 0 no limit; seen_at: its
	// last call with its own key; role: a key of ws_agent_roles(); duty: what it
	// is there for; report_model, report_usage (JSON) and report_at: its last
	// report; context_size: its context window in tokens, 0 not entered;
	// hourly_max: how many times it may be woken in an hour, 1 to 999.
	install_create_table('ws_agents', "CREATE TABLE ws_agents (
		id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
		kind               VARCHAR(16) NOT NULL DEFAULT '',
		handle             VARCHAR(32) NOT NULL DEFAULT '',
		name               VARCHAR(100) NOT NULL DEFAULT '',
		avatar             VARCHAR(255) NOT NULL DEFAULT '',
		app_id             INT UNSIGNED NOT NULL DEFAULT 0,
		provider           VARCHAR(32) NOT NULL DEFAULT '',
		model              VARCHAR(100) NOT NULL DEFAULT '',
		key_sealed         TEXT NULL,
		status             VARCHAR(16) NOT NULL DEFAULT 'active',
		door_kind          VARCHAR(8) NOT NULL DEFAULT 'poll',
		door_url           VARCHAR(500) NOT NULL DEFAULT '',
		door_secret_sealed TEXT NULL,
		door_failures      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		door_last_knock    INT UNSIGNED NOT NULL DEFAULT 0,
		door_error         VARCHAR(250) NOT NULL DEFAULT '',
		wake_every         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		wake_next_at       INT UNSIGNED NOT NULL DEFAULT 0,
		wake_note          VARCHAR(250) NOT NULL DEFAULT '',
		created_by         INT UNSIGNED NOT NULL DEFAULT 0,
		created_at         INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at         INT UNSIGNED NOT NULL DEFAULT 0,
		token_limit        INT UNSIGNED NOT NULL DEFAULT 0,
		seen_at            INT UNSIGNED NOT NULL DEFAULT 0,
		role               VARCHAR(32) NOT NULL DEFAULT '',
		report_model       VARCHAR(100) NOT NULL DEFAULT '',
		report_usage       VARCHAR(1000) NOT NULL DEFAULT '',
		report_at          INT UNSIGNED NOT NULL DEFAULT 0,
		duty               TEXT NULL,
		context_size       INT UNSIGNED NOT NULL DEFAULT 0,
		hourly_max         SMALLINT UNSIGNED NOT NULL DEFAULT 30,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_handle (handle),
		KEY idx_app (app_id),
		KEY idx_wake (wake_next_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('ws_channel_agents', "CREATE TABLE ws_channel_agents (
		channel_id  INT UNSIGNED NOT NULL DEFAULT 0,
		agent_id    INT UNSIGNED NOT NULL DEFAULT 0,
		allowed     TINYINT UNSIGNED NOT NULL DEFAULT 1,
		wake_rule   VARCHAR(16) NOT NULL DEFAULT 'mention',
		wake_prefix VARCHAR(32) NOT NULL DEFAULT '',
		tier        TINYINT UNSIGNED NOT NULL DEFAULT 1,
		loop_guard  TINYINT UNSIGNED NOT NULL DEFAULT 1,
		added_by    INT UNSIGNED NOT NULL DEFAULT 0,
		added_at    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (channel_id, agent_id),
		KEY idx_agent (agent_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	// Claude's row, copied once: a second run finds it and leaves it, so a
	// routine changed on the card since is never overwritten from config.
	if ((int) db_value("SELECT COUNT(*) FROM ws_agents WHERE kind = 'claude'") > 0) {

		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'ws_agents claude')));

	} elseif (!install_column_exists('config', 'ws_claude_routine_url') || !install_column_exists('config', 'ws_claude_token')) {

		install_skipped('ws_agents: no Claude routine to copy');

	} else {

		$row = (array) db_item("SELECT ws_claude_routine_url, ws_claude_token FROM config LIMIT 1");
		$url = (string) ($row['ws_claude_routine_url'] ?? '');
		$token = (string) ($row['ws_claude_token'] ?? '');

		if (($url === '') && ($token === '')) {

			install_skipped('ws_agents: no Claude routine to copy');

		} else {

			db("INSERT INTO ws_agents (kind, handle, name, status, door_kind, door_url, door_secret_sealed, created_at, updated_at)
				VALUES ('claude', 'claude', 'Claude', 'active', 'push', '" . e(substr($url, 0, 500)) . "', " . (($token === '') ? 'NULL' : "'" . e($token) . "'") . ", '" . time() . "', '" . time() . "')");

			install_ran('ws_agents: the Claude routine\'s address and token copied into its row');

		}

	}

	install_note(lang('Workspace: agents have a list of their own. Claude\'s routine was moved there and works as before.'));

}

// A channel's memory and an agent's decision mark (2026.11.0, 11.0.173;
// includes/workspace/channel_memory.php).
//
// ws_channel_memory: the entries members and agents keep for a channel (any
// channel, an agent channel or not): a title, a text, tags, pinned, an
// expiry (0 never), who wrote it and who changed it last, each as a kind
// (user, app) and an id like ws_messages.sender_kind / sender_id. An agent's
// brief carries their index; it reads the texts it needs. Expired entries
// leave the index; the workspace job deletes them 30 days later.
// ws_messages.marked_by_kind: whether marked_by is a person or an
// application, so an agent's mark never reads as a person's. Existing marks
// were all made by people and stay 'user'.
function upgrade_2026_11_0_ws_channel_memory() {

	// project: the project a record is filed under, '' none. user_id: the
	// person whose own record it is, 0 a channel's or the general memory's.
	// written_via: the assistant that wrote it for its writer, '' none.
	install_create_table('ws_channel_memory', "CREATE TABLE ws_channel_memory (
		id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
		channel_id      INT UNSIGNED NOT NULL DEFAULT 0,
		user_id         INT UNSIGNED NOT NULL DEFAULT 0,
		project         VARCHAR(80) NOT NULL DEFAULT '',
		title           VARCHAR(150) NOT NULL DEFAULT '',
		text            TEXT NULL,
		tags            VARCHAR(400) NOT NULL DEFAULT '',
		pinned          TINYINT UNSIGNED NOT NULL DEFAULT 0,
		expires_at      INT UNSIGNED NOT NULL DEFAULT 0,
		author_kind     ENUM('user','app') NOT NULL DEFAULT 'user',
		author_id       INT UNSIGNED NOT NULL DEFAULT 0,
		updated_by_kind ENUM('user','app') NOT NULL DEFAULT 'user',
		updated_by_id   INT UNSIGNED NOT NULL DEFAULT 0,
		written_via     VARCHAR(16) NOT NULL DEFAULT '',
		created_at      INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at      INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_channel (channel_id, pinned, updated_at),
		KEY idx_expires (expires_at),
		KEY idx_user (user_id, pinned, updated_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_add_column('ws_messages', 'marked_by_kind', "ENUM('user','app') NOT NULL DEFAULT 'user' AFTER marked_by");

	install_note('Workspace: every channel gets a memory that its members and agents keep, and an agent may mark a message as a decision. Nothing changes until someone writes an entry or an agent marks a message.', 'work');

}


// The general memory and a memory record's project (2026.11.0, 11.0.236;
// includes/workspace/channel_memory.php).
//
// ws_channel_memory.project: the project a record is filed under (80
// characters, '' for none), so the Memory tab can group records under
// project headings. A record with channel_id 0 belongs to no channel: it is
// the general memory every agent channel shares, read and written by whoever
// may post in an agent channel. The channels' records stay where they are,
// with no project.
function upgrade_2026_11_0_ws_memory_project() {

	install_add_column('ws_channel_memory', 'project', "VARCHAR(80) NOT NULL DEFAULT '' AFTER channel_id");

	install_note('Workspace: memory records can be filed under a project, and a general memory is shared by the agent channels. Existing records stay in their channels with no project.', 'work');

}

// The undo journal of an agent's applied change (2026.11.0, 11.0.174;
// includes/workspace/agent_tiers.php).
//
// An agent allowed a tier in a channel (ws_channel_agents.tier) has a change
// within it applied at once; the ws_ai_changes row is its journal line, with
// the before values it already keeps in fields. applied_by_kind says whether
// a person applied the row ('user', every existing row), the agent's tier
// did ('app') or an assistant's job in a flow ('assist'); status gains
// 'undone', and undone_by / undone_at say who put the record back and when. A
// member allowed to change that kind may undo it for 7 days, unless the record
// changed since.
function upgrade_2026_11_0_ws_agent_undo() {

	// The enum is widened from what is there, never narrowed: reading it first
	// keeps any value a later release may have added.
	$status = install_column_info('ws_ai_changes', 'status');

	if (is_array($status) && (stripos((string) $status['Type'], "'undone'") === false)) {

		preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", (string) $status['Type'], $matches);
		$values = array();

		foreach ($matches[1] as $value) {
			$values[] = "'" . $value . "'";
		}

		$values[] = "'undone'";

		// The default is kept as it stands too, not rewritten from memory.
		$default = ((string) $status['Default'] !== '') ? (string) $status['Default'] : 'pending';

		install_modify_column('ws_ai_changes', 'status', "ENUM(" . implode(',', $values) . ") NOT NULL DEFAULT '" . $default . "'");

	}

	install_add_column('ws_ai_changes', 'applied_by_kind', "ENUM('user','app','assist') NOT NULL DEFAULT 'user' AFTER decided_at");
	install_add_column('ws_ai_changes', 'undone_by', "INT UNSIGNED NOT NULL DEFAULT 0 AFTER applied_by_kind");
	install_add_column('ws_ai_changes', 'undone_at', "INT UNSIGNED NOT NULL DEFAULT 0 AFTER undone_by");

	install_note('Workspace: a record change an agent makes within the tier its channel allows is applied at once and can be undone for 7 days. Nothing changes until a channel manager raises an agent\'s tier.', 'work');

}

// ws_channel_links: a repository of an outside service (GitHub first) linked
// to a Workspace channel through a connected account (connection_id). The
// site adds a webhook to the repository (hook_id) signed with a secret of
// the link's own, kept sealed with the site's key; events and labels say
// which lines it writes. One repository is linked to a channel once.
// ws_channel_link_deliveries: the delivery ids a link has written, so a
// delivery the service sends again, or two copies in parallel, write one
// line; rows older than 7 days are deleted.
function upgrade_2026_11_0_ws_channel_links() {

	install_create_table('ws_channel_links', "CREATE TABLE ws_channel_links (
		id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
		channel_id     INT UNSIGNED NOT NULL DEFAULT 0,
		provider       VARCHAR(32) NOT NULL DEFAULT '',
		connection_id  INT UNSIGNED NOT NULL DEFAULT 0,
		repository     VARCHAR(150) NOT NULL DEFAULT '',
		events         VARCHAR(255) NOT NULL DEFAULT '',
		labels         VARCHAR(400) NOT NULL DEFAULT '',
		hook_id        BIGINT UNSIGNED NOT NULL DEFAULT 0,
		secret         TEXT NULL,
		last_error     VARCHAR(255) NOT NULL DEFAULT '',
		last_error_at  INT UNSIGNED NOT NULL DEFAULT 0,
		created_by     INT UNSIGNED NOT NULL DEFAULT 0,
		created_at     INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at     INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_channel_repository (channel_id, provider, repository),
		KEY idx_connection (connection_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('ws_channel_link_deliveries', "CREATE TABLE ws_channel_link_deliveries (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		link_id      INT UNSIGNED NOT NULL DEFAULT 0,
		delivery_id  CHAR(36) NOT NULL DEFAULT '',
		received_at  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_link_delivery (link_id, delivery_id),
		KEY idx_received (received_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: a GitHub repository can be linked to a channel, so its CI results, pull requests and labels are written into the channel. Nothing changes until someone links a repository.', 'work');

}

// A bundle's own back order choice (includes/fn/bundles.php).
//
// products.backorder of a bundle is a cache: the choice only while every
// tracked component takes back orders. Kept in that one column, the choice
// was lost as soon as a component stopped taking them, and the bundle never
// took back orders again. bundle_backorder keeps the choice; the cache is
// worked out from it (pg_bundle_backorder()). The fill copies the cache of
// the bundles once, when the column is added: on a rerun it would overwrite
// choices saved since with the cache.
function upgrade_2026_11_0_bundle_backorder() {

	if (!install_column_exists('products', 'bundle')) {

		install_skipped('products.bundle does not exist, skipped');

		return;

	}

	$existed = install_column_exists('products', 'bundle_backorder');

	if (!install_add_columns_instant('products', array('bundle_backorder' => "TINYINT(1) NOT NULL DEFAULT 0"))) {

		install_add_column('products', 'bundle_backorder', "TINYINT(1) NOT NULL DEFAULT 0");

	}

	if (!$existed && install_column_exists('products', 'bundle_backorder')) {

		db("UPDATE products SET bundle_backorder = 1 WHERE bundle = 1 AND backorder = 1");

	}

	install_note('Product bundles: a bundle keeps its own Backorder choice apart from what its components allow, so it takes back orders again once they do. A bundle that lost the choice already takes it back when it is saved once.', 'work');

}

// A shipping method linked to a carrier label service (includes/fn/shipping_methods.php).
//
// label_driver names the label driver (pg_label_drivers() key) and
// label_service one of its services, '' for the cheapest quote; Create Label
// takes that driver while it is ready, and a method with realtime_rate on
// charges the driver's quote at checkout. shipping_rates is the day cache of
// live rates: its service was an ENUM of the UPS/USPS/FedEx services, so a
// row of a label service (label:<driver>:<service>) could not be kept. The
// ENUM becomes a VARCHAR that holds every old value as it is. MODIFY runs
// only while the column is not a VARCHAR yet, so a rerun changes nothing.
function upgrade_2026_11_0_shipping_method_label_link() {

	install_add_column('shipping_methods', 'label_driver', "VARCHAR(32) NOT NULL DEFAULT ''");
	install_add_column('shipping_methods', 'label_service', "VARCHAR(64) NOT NULL DEFAULT '' AFTER label_driver");

	$service = install_column_info('shipping_rates', 'service');

	if (is_array($service) && (stripos((string) $service['Type'], 'varchar') !== 0)) {

		install_modify_column('shipping_rates', 'service', "VARCHAR(100) NOT NULL DEFAULT ''");

	} elseif (is_array($service)) {

		install_skipped('shipping_rates.service is already a VARCHAR');

	}

	install_note('Shipping methods: a method can be linked to a carrier label service and one of its services, which Create Label then uses. Nothing changes until a method is linked.', 'work');

}

// The bin of workflow tables (includes/workspace/wtable_bin.php).
//
// A deleted table keeps its row in ws_wtables with deleted_at set, so its id
// stays taken and the flows that name it work again after a restore. A
// deleted row leaves ws_wtable_rows for ws_wtable_row_bin, so the statements
// that read rows need no filter. links holds the row's ws_refs tags as JSON.
function upgrade_2026_11_0_ws_wtable_bin() {

	if (!install_table_exists('ws_wtables')) {

		install_skipped('ws_wtables does not exist, skipped');

		return;

	}

	$columns = array(
		'deleted_at' => "INT UNSIGNED NOT NULL DEFAULT 0",
		'deleted_by' => "INT UNSIGNED NOT NULL DEFAULT 0",
	);

	if (!install_add_columns_instant('ws_wtables', $columns)) {

		foreach ($columns as $column => $definition) {

			install_add_column('ws_wtables', $column, $definition);

		}

	}

	// number, via_message_id and added_by_flow are the row's own, kept for a
	// restore.
	install_create_table('ws_wtable_row_bin', "CREATE TABLE ws_wtable_row_bin (
		id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
		row_id         INT UNSIGNED NOT NULL DEFAULT 0,
		table_id       INT UNSIGNED NOT NULL DEFAULT 0,
		position       INT UNSIGNED NOT NULL DEFAULT 0,
		cells          MEDIUMTEXT NULL,
		revision       INT UNSIGNED NOT NULL DEFAULT 0,
		created_by     INT UNSIGNED NOT NULL DEFAULT 0,
		created_at     INT UNSIGNED NOT NULL DEFAULT 0,
		updated_by     INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at     INT UNSIGNED NOT NULL DEFAULT 0,
		links          MEDIUMTEXT NULL,
		deleted_by     INT UNSIGNED NOT NULL DEFAULT 0,
		deleted_at     INT UNSIGNED NOT NULL DEFAULT 0,
		number         INT UNSIGNED NOT NULL DEFAULT 0,
		via_message_id INT UNSIGNED NOT NULL DEFAULT 0,
		added_by_flow  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_table (table_id, deleted_at),
		KEY idx_deleted (deleted_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('Workspace: a deleted table or row goes to the Recycle Bin first and can be brought back.'));

}

// Team saved replies (11.0.179; includes/workspace/saved_replies.php). A team
// reply is a ws_saved_replies row with scope 'team' and user_id 0, so the
// table keeps its shape; the right to add, change and delete them is a column
// of its own, read for role 3 only (roles 0-2 hold it by role).
function upgrade_2026_11_0_ws_team_replies() {

	if (!install_table_exists('user')) {

		install_skipped('user does not exist, skipped');

		return;

	}

	install_add_column('user', 'manage_workspace_replies', "TINYINT UNSIGNED NOT NULL DEFAULT 0");

}

// The agent channel switch (11.0.180; includes/workspace/agent_channel.php).
// A channel a manager turns into an agent channel with /agent-channel keeps
// its decisions apart: the decisions screen, the dashboard and GET
// /workspace/decisions leave them out unless asked. Every existing channel
// starts off, so nothing changes on a running site.
function upgrade_2026_11_0_ws_agent_channel() {

	if (!install_table_exists('ws_channels')) {

		install_skipped('ws_channels does not exist, skipped');

		return;

	}

	install_add_column('ws_channels', 'agent_channel', "TINYINT(1) NOT NULL DEFAULT 0");

	install_note('Workspace: a channel can be made an agent channel with /agent-channel; its decisions stay apart from the team\'s. Every channel starts as before.', 'work');

}

// Token counts of the assistants' requests (11.0.181;
// includes/workspace/agent_activity.php). The shared loop adds each answer's
// usage to its request, for Pinegrap AI and the model assistants; the Agents
// card and the Pinegrap AI card show the sums of 7 and 30 days. Older rows
// keep 0: nothing counted them.
function upgrade_2026_11_0_ws_ai_tokens() {

	if (!install_table_exists('ws_ai_requests')) {

		install_skipped('ws_ai_requests does not exist, skipped');

		return;

	}

	install_add_column('ws_ai_requests', 'tokens_in', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('ws_ai_requests', 'tokens_out', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Workspace: the tokens each request of Pinegrap AI and of a model assistant uses are counted from now on and shown on the Agents and Pinegrap AI cards.', 'work');

}

// A model assistant's monthly token limit (11.0.182;
// includes/workspace/agent_activity.php). Set on the assistant's form, 0 for
// none; ws_model_agent_run() refuses a request once the calendar month's
// tokens (ws_ai_requests.tokens_in + tokens_out) reach it. Every existing
// assistant starts with none, so nothing changes on a running site.
function upgrade_2026_11_0_ws_agent_token_limit() {

	if (!install_table_exists('ws_agents')) {

		install_skipped('ws_agents does not exist, skipped');

		return;

	}

	install_add_column('ws_agents', 'token_limit', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Workspace: a model assistant can be given a monthly token limit on its form; none is set on the existing ones.', 'work');

}

// The stable row numbers of workflow tables (11.0.183;
// includes/workspace/wtable_rows.php). Every table numbers its rows 1, 2, 3
// for good: ws_wtables.next_number is the last number the table gave, a new
// row takes the next one, and a delete shifts and frees none. A row in the
// bin keeps its number for a restore. Rows already there are numbered in
// the order the table lists them (position, then id); a row binned before
// this step has none (0) and takes the next number when it is restored.
// Re-runnable: only rows still at 0 are numbered, after the highest given.
function upgrade_2026_11_0_ws_wtable_numbers() {

	if (!install_table_exists('ws_wtables') || !install_table_exists('ws_wtable_rows')) {

		install_skipped('ws_wtables does not exist, skipped');

		return;

	}

	install_add_column('ws_wtables', 'next_number', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('ws_wtable_rows', 'number', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('ws_wtable_rows', 'idx_number', "KEY idx_number (table_id, number)");

	if (install_table_exists('ws_wtable_row_bin')) {

		install_add_column('ws_wtable_row_bin', 'number', "INT UNSIGNED NOT NULL DEFAULT 0");

	}

	$tables = (array) db_values("SELECT DISTINCT table_id FROM ws_wtable_rows WHERE number = 0");

	foreach ($tables as $table_id) {

		$table_id = (int) $table_id;
		$given = (int) db_value("SELECT GREATEST(
			COALESCE((SELECT next_number FROM ws_wtables WHERE id = '" . $table_id . "'), 0),
			COALESCE((SELECT MAX(number) FROM ws_wtable_rows WHERE table_id = '" . $table_id . "'), 0))");

		db("SET @ws_wtable_number = " . $given);
		db("UPDATE ws_wtable_rows SET number = (@ws_wtable_number := @ws_wtable_number + 1)
			WHERE table_id = '" . $table_id . "' AND number = 0 ORDER BY position, id");

	}

	// The counter of every table at the highest number it gave.
	db("UPDATE ws_wtables t SET t.next_number = GREATEST(t.next_number,
		COALESCE((SELECT MAX(r.number) FROM ws_wtable_rows r WHERE r.table_id = t.id), 0))");

	if (!empty($tables)) {

		install_ran(lang(array('string' => 'workflow table rows numbered in {var:1} tables', 'vars' => count($tables))));

	}

}

// The asker's own session over OAuth and the connection a message was
// written through (11.0.184; includes/workspace/claude.php, agent_queue.php).
// ws_messages.via_client_id is the oauth_clients id a message was written
// through (0: not through a connection); the depth brake counts such a
// message as an agent's. ws_ai_requests.claimed_device_id is the api_devices
// id of the asker's connection that claimed a request to Claude (0: the
// site's routine). No backfill and no index: old rows read 0, as before.
function upgrade_2026_11_0_ws_agent_sessions() {

	if (!install_table_exists('ws_messages') || !install_table_exists('ws_ai_requests')) {

		install_skipped('ws_messages or ws_ai_requests does not exist, skipped');

		return;

	}

	install_add_column('ws_messages', 'via_client_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('ws_ai_requests', 'claimed_device_id', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Workspace: a request to Claude can be taken by the asker\'s own connected session; existing messages and requests are unchanged.', 'work');

}

// Workspace mail learns how a mail it sends went out, its Bcc and each
// person's read marks (11.0.185; the send path and the mail screen).
// ws_mail_items.send_state is '' for mail that came in and for answers
// written before it (read as sent), else queued, sent or failed; a VARCHAR,
// so a later state needs no MODIFY. send_error keeps the queue's reason
// (clipped to 500 there), outbox_id the mail_outbox row while the mail
// waits. ws_mail_reads holds the newest item of a conversation a person has
// read; conversation 0 is the person's floor. A table of its own: the only
// read mark is one position per channel, and opening one mail would mark
// the whole channel read. Additions only: nothing is rewritten.
function upgrade_2026_11_0_ws_mail_send() {

	if (!install_table_exists('ws_mail_items')) {

		install_skipped('ws_mail_items does not exist, skipped');

		return;

	}

	install_add_column('ws_mail_items', 'bcc_list', "TEXT NULL");
	install_add_column('ws_mail_items', 'send_state', "VARCHAR(8) NOT NULL DEFAULT ''");
	install_add_column('ws_mail_items', 'send_error', "VARCHAR(500) NOT NULL DEFAULT ''");
	install_add_column('ws_mail_items', 'outbox_id', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_create_table('ws_mail_reads', "CREATE TABLE ws_mail_reads (
		conversation_id INT UNSIGNED NOT NULL DEFAULT 0,
		user_id         INT UNSIGNED NOT NULL DEFAULT 0,
		item_id         INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (conversation_id, user_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace mail: sent mail can record whether it went out, its Bcc and who has read it; existing mail is unchanged and answers sent earlier count as sent.', 'work');

}

// A design's colour mode (2026.11.0, 11.0.186; includes/fn/design_themes.php):
// '' (none: the page sets no mode, as before), light, dark or auto (follow
// the visitor's system), written on the published page's <html> as
// data-bs-theme. A short VARCHAR beside style_look and style_palette: style
// is not the config table, and the four keys never grow past eight. No
// backfill: every design made before this step keeps today's behaviour.
function upgrade_2026_11_0_design_color_mode() {

	install_add_column('style', 'style_color_mode', "VARCHAR(8) NOT NULL DEFAULT ''");

	install_note('Visual Page Editor: a design can be light, dark or follow the visitor\'s system, chosen under Settings, Theme; existing designs are unchanged.', 'work');

}

// The legacy design key (2026.11.0, 11.0.187; includes/fn/designer.php,
// pg_design_frameworks()). A classic style moved into the Visual Page Editor
// was given the framework key 'custom'; from this version the move writes
// 'legacy', which loads no framework files either and marks the design as a
// moved classic style (the Legacy badge on the Visual Designs screen, the
// activated theme on its pages). This step gives the key to the styles moved
// before it: a custom visual design that still has the shared component
// made from it (category classic_style:<style_id>). A design made custom in
// the editor has no such component and stays custom. Re-runnable: a marked
// row is no longer custom. A copy of a moved style made before this step
// has no component of its own id and stays custom.
function upgrade_2026_11_0_legacy_design_key() {

	db("UPDATE style SET style_framework = 'legacy'
		WHERE style_framework = 'custom'
			AND style_layout = 'visual_designer'
			AND EXISTS (SELECT 1 FROM shared_components
				WHERE shared_components.category = CONCAT('classic_style:', style.style_id))");

	install_note('Visual Page Editor: classic styles moved into the editor are marked Legacy on the Visual Designs screen; they look and work as before.', 'work');

}


// An agent's last seen and an application's tick (11.0.189;
// includes/workspace/agents.php and the checklist routes).
// ws_agents.seen_at is the time of the agent's last call with its own key,
// written at most once a minute, 0 for an agent never seen. ws_checks.app_id
// is the application that set a checklist tick, 0 when a person did
// (user_id). Both default to 0, so existing rows read as never seen and
// ticked by a person.
function upgrade_2026_11_0_ws_agent_seen() {

	if (install_table_exists('ws_agents')) {
		install_add_column('ws_agents', 'seen_at', "INT UNSIGNED NOT NULL DEFAULT 0");
	} else {
		install_skipped('ws_agents does not exist, skipped');
	}

	if (install_table_exists('ws_checks')) {
		install_add_column('ws_checks', 'app_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	} else {
		install_skipped('ws_checks does not exist, skipped');
	}

	install_note('Workspace: the Agents card and a channel\'s agents show when each agent last called the site with its key; a checklist line can say which application ticked it.', 'work');

}

// A mail's HTML and a mailbox kept in no channel (2026.11.0, 11.0.188;
// includes/fn/mail_html.php, includes/workspace/mail.php).
// ws_mail_items.body_html holds the HTML part of a mail after the allowlist
// cleaner, NULL for a mail with no HTML part or one over the 1 MB limit;
// body_text stays what the search, the card and the answer quote read.
// ws_channels.kind gains 'mailbox', the room of a mailbox kept in no
// channel: widened only when the value is missing, as 'guest' (2026.4.5)
// and 'thread' (2026.4.8) were, so a second run rebuilds nothing. Mail that
// came in earlier is filled in by the recurring job from its kept .eml.
function upgrade_2026_11_0_ws_mail_html() {

	if (!install_table_exists('ws_mail_items') || !install_table_exists('ws_channels')) {

		install_skipped('ws_mail_items or ws_channels does not exist, skipped');

		return;

	}

	install_add_column('ws_mail_items', 'body_html', "MEDIUMTEXT NULL");

	$kind = install_column_info('ws_channels', 'kind');

	if (!is_array($kind)) {
		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'ws_channels.kind')));
	} elseif (strpos((string) $kind['Type'], "'mailbox'") === false) {
		install_modify_column('ws_channels', 'kind', "ENUM('public','private','guest','thread','mailbox') NOT NULL DEFAULT 'public'");
	} else {
		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'ws_channels.kind mailbox')));
	}

	install_note('Workspace mail: the HTML of incoming mail is kept, cleaned, beside its text; mail that came in earlier is filled in from its kept copy in the background.', 'work');

}

// A workflow table that belongs to a channel (11.0.191;
// includes/workspace/wtable_channel.php). ws_wtables.channel_id names the
// table's home: 0 for a person's own table, as every table was, else a
// public or private channel, whose readers read the table, whose writers
// change it and whose managers delete, share and move it. user_id stays who
// made it. The index lists a channel's tables, the latest changed first, and
// counts them for the limit. No foreign key: a channel is archived, never
// deleted, and a home that names no such channel leaves the table its
// maker's.
function upgrade_2026_11_0_ws_wtable_channel() {

	if (!install_table_exists('ws_wtables')) {

		install_skipped('ws_wtables does not exist, skipped');

		return;

	}

	$columns = array(
		'channel_id' => "INT UNSIGNED NOT NULL DEFAULT 0",
	);

	if (!install_add_columns_instant('ws_wtables', $columns)) {

		install_add_column('ws_wtables', 'channel_id', $columns['channel_id']);

	}

	install_add_index('ws_wtables', 'idx_channel', "KEY idx_channel (channel_id, updated_at)");

	install_note('Workspace: a table can belong to a channel. Its readers read the table, its writers change it and its managers delete, share and move it. Tables made before stay their owners\' own.', 'work');

}

// The tables bound to a canvas (2026.11.0, 11.0.190;
// includes/workspace/canvas_tables.php). A live page reaches a workflow table
// only through its shell and only when its canvas names the table here, read
// or write, with who bound it. The canvas is the message that carries the
// page. No foreign keys: the table's final delete and the canvas's delete
// remove their rows; at most 20 a canvas, checked in PHP.
function upgrade_2026_11_0_ws_canvas_tables() {

	install_create_table('ws_canvas_tables', "CREATE TABLE ws_canvas_tables (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		message_id    INT UNSIGNED NOT NULL DEFAULT 0,
		table_id      INT UNSIGNED NOT NULL DEFAULT 0,
		access        VARCHAR(8) NOT NULL DEFAULT 'read',
		bound_by_kind VARCHAR(8) NOT NULL DEFAULT 'user',
		bound_by_id   INT UNSIGNED NOT NULL DEFAULT 0,
		created_at    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_canvas_table (message_id, table_id),
		KEY idx_table (table_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: a canvas can name the tables its live page reads or writes; the page reaches no other table.', 'work');

}

// The second part of a canvas (2026.11.0, 11.0.194; includes/workspace/
// canvas_parts.php). A canvas is the message that carries it, and the
// message's own file is its first part: a drawing or a live page. The other
// one, added later, is a file of the channel named here, one row a canvas
// and part, with who made it. No foreign keys: a thread's purge removes the
// rows; the files stay in the channel's folder as its other files do.
function upgrade_2026_11_0_ws_canvas_parts() {

	install_create_table('ws_canvas_parts', "CREATE TABLE ws_canvas_parts (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		message_id   INT UNSIGNED NOT NULL DEFAULT 0,
		part         VARCHAR(8) NOT NULL DEFAULT 'page',
		file_id      INT UNSIGNED NOT NULL DEFAULT 0,
		made_by_kind VARCHAR(8) NOT NULL DEFAULT 'user',
		made_by_id   INT UNSIGNED NOT NULL DEFAULT 0,
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_canvas_part (message_id, part),
		KEY idx_file (file_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: a canvas can hold a drawing and a live page together; an agent adds the second through the API.', 'work');

}

// The edit hold of an agent's request (11.0.192; includes/workspace/edit_hold.php).
// ws_ai_requests.held_until is the time until which a request waits because
// the writer has the edit box of its message open: each beat sets now + 120,
// save and cancel set 0, every picker reads held_until <= now. Existing rows
// get 0, so nothing is held after the upgrade.
function upgrade_2026_11_0_ws_edit_hold() {

	if (!install_table_exists('ws_ai_requests')) {

		install_skipped('ws_ai_requests does not exist, skipped');

		return;

	}

	install_add_column('ws_ai_requests', 'held_until', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note(lang('Workspace: an agent waits while the message that asked it is being edited.'));

}

// A live page's writes with consent (11.0.193; includes/workspace/
// canvas_consents.php). ws_canvas_consents keeps a reader's answer to the
// first-write question of a canvas, for one version of its page: yes or no,
// with the write tables it was asked about (JSON ids). A new page version
// has no row, so the question is asked again. ws_wtable_rows.via_message_id
// names the canvas a row was last written through, 0 for any other write;
// the bin keeps it with the row. Existing rows get 0. No foreign keys: a
// thread's purge removes the canvas's rows.
function upgrade_2026_11_0_ws_canvas_consents() {

	install_create_table('ws_canvas_consents', "CREATE TABLE ws_canvas_consents (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		message_id   INT UNSIGNED NOT NULL DEFAULT 0,
		user_id      INT UNSIGNED NOT NULL DEFAULT 0,
		page_version INT UNSIGNED NOT NULL DEFAULT 0,
		answer       VARCHAR(4) NOT NULL DEFAULT 'no',
		tables       TEXT NULL,
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_canvas_person_version (message_id, user_id, page_version)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	foreach (array('ws_wtable_rows', 'ws_wtable_row_bin') as $table) {

		if (!install_table_exists($table)) {

			install_skipped($table . ' does not exist, skipped');

			continue;

		}

		$columns = array('via_message_id' => "INT UNSIGNED NOT NULL DEFAULT 0");

		if (!install_add_columns_instant($table, $columns)) {

			install_add_column($table, 'via_message_id', $columns['via_message_id']);

		}

	}

	install_note('Workspace: a live page asks each reader once before it writes to a table in their name, and again for a new version of the page; a row it writes shows the canvas it came through.', 'work');

}

// An agent's role and its last report (2026.11.0, 11.0.195;
// includes/workspace/agents.php).
// ws_agents.role holds a key of ws_agent_roles(), '' for none; the list
// lives in code, so a new role needs no schema change and an unknown key
// reads as no role. report_model, report_usage (the usage windows as JSON)
// and report_at hold the last report an application agent sends with its
// own key: the last one only, no history. All empty by default, so a
// running site changes nothing until a role is chosen or a report comes.
function upgrade_2026_11_0_ws_agent_profile() {

	if (!install_table_exists('ws_agents')) {

		install_skipped('ws_agents does not exist, skipped');

		return;

	}

	install_add_column('ws_agents', 'role', "VARCHAR(32) NOT NULL DEFAULT ''");
	install_add_column('ws_agents', 'report_model', "VARCHAR(100) NOT NULL DEFAULT ''");
	install_add_column('ws_agents', 'report_usage', "VARCHAR(1000) NOT NULL DEFAULT ''");
	install_add_column('ws_agents', 'report_at', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Workspace: an agent can be given a role from a fixed list on its form; the role shows beside its name on the Agents card and in a channel\'s members.', 'work');

}

// whatsapp_outbox is the WhatsApp queue: a request only queues a template
// message and the general job sends it (pg_whatsapp_queue_run()), with the
// SMS queue's status, retry and expiry rules. Its own table rather than a
// channel on sms_outbox: every SMS query would need a filter, the body is the
// template's filled components as JSON, and one reference such as
// order:438:received belongs to both channels. wamid is Meta's message id,
// which the webhook's delivery states are matched by; delivery, delivered_at,
// read_at and error_code are written by the webhook, key_code_id by the offer
// code a message carries.
function upgrade_2026_11_0_whatsapp_outbox() {

	install_create_table('whatsapp_outbox', "CREATE TABLE whatsapp_outbox (
		id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
		created_at         INT UNSIGNED NOT NULL DEFAULT 0,
		send_after         INT UNSIGNED NOT NULL DEFAULT 0,
		expires_at         INT UNSIGNED NOT NULL DEFAULT 0,
		status             VARCHAR(16) NOT NULL DEFAULT 'queued',
		attempts           TINYINT UNSIGNED NOT NULL DEFAULT 0,
		last_error         VARCHAR(500) NOT NULL DEFAULT '',
		claimed_at         INT UNSIGNED NOT NULL DEFAULT 0,
		sent_at            INT UNSIGNED NOT NULL DEFAULT 0,
		kind               VARCHAR(16) NOT NULL DEFAULT '',
		recipient          VARCHAR(16) NOT NULL DEFAULT '',
		reference          VARCHAR(64) NULL DEFAULT NULL,
		contact_id         INT UNSIGNED NOT NULL DEFAULT 0,
		template_id        INT UNSIGNED NOT NULL DEFAULT 0,
		template_name      VARCHAR(512) NOT NULL DEFAULT '',
		template_language  VARCHAR(16) NOT NULL DEFAULT '',
		category           VARCHAR(16) NOT NULL DEFAULT '',
		payload            MEDIUMTEXT NOT NULL,
		key_code_id        INT UNSIGNED NOT NULL DEFAULT 0,
		wamid              VARCHAR(128) NOT NULL DEFAULT '',
		delivery           VARCHAR(16) NOT NULL DEFAULT '',
		delivered_at       INT UNSIGNED NOT NULL DEFAULT 0,
		read_at            INT UNSIGNED NOT NULL DEFAULT 0,
		error_code         VARCHAR(16) NOT NULL DEFAULT '',
		PRIMARY KEY (id),
		UNIQUE KEY uq_reference (reference),
		KEY idx_due (status, send_after),
		KEY idx_created (created_at),
		KEY idx_wamid (wamid),
		KEY idx_contact (contact_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('WhatsApp: outgoing template messages wait in a queue that the scheduled general job sends, as text messages do.', 'work');

}

// whatsapp_templates holds the WhatsApp account's templates and, later, the
// drafts made in the panel: a draft is a row without meta_id; the refresh
// from Meta updates rows by meta_id and removes those Meta no longer lists,
// unless they are drafts. One row per name and language, as Meta keeps them.
// The name is ASCII (Meta allows lower-case letters, digits and _ only), so
// the unique key with the language stays within InnoDB's 767-byte limit.
function upgrade_2026_11_0_whatsapp_templates() {

	install_create_table('whatsapp_templates', "CREATE TABLE whatsapp_templates (
		id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
		meta_id           VARCHAR(32) CHARACTER SET ascii NULL DEFAULT NULL,
		name              VARCHAR(512) CHARACTER SET ascii NOT NULL DEFAULT '',
		language          VARCHAR(16) CHARACTER SET ascii NOT NULL DEFAULT '',
		category          VARCHAR(16) NOT NULL DEFAULT '',
		status            VARCHAR(24) NOT NULL DEFAULT 'DRAFT',
		reason            VARCHAR(500) NOT NULL DEFAULT '',
		parameter_format  VARCHAR(16) NOT NULL DEFAULT '',
		components        MEDIUMTEXT NOT NULL,
		samples           MEDIUMTEXT NOT NULL,
		offer             TEXT NOT NULL,
		quality           VARCHAR(16) NOT NULL DEFAULT '',
		synced_timestamp  INT UNSIGNED NOT NULL DEFAULT 0,
		created_user_id   INT UNSIGNED NOT NULL DEFAULT 0,
		created_at        INT UNSIGNED NOT NULL DEFAULT 0,
		updated_user_id   INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at        INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uq_meta (meta_id),
		UNIQUE KEY uq_name_language (name, language),
		KEY idx_status (status)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('WhatsApp: the account\'s message templates are kept on the site and refreshed from Meta by the scheduled general job.', 'work');

}

// whatsapp_inbox keeps the messages customers send to the site's WhatsApp
// number, as the webhook delivers them: one row per Meta message id (wamid
// is UNIQUE because Meta may deliver the same event twice). from_number is
// empty for a user known only by a WhatsApp username; from_user_id is the
// business-scoped user id Meta always sends. contact_id is the contact the
// number matched on arrival. Rows are removed with the contact's erasure and
// after two years.
function upgrade_2026_11_0_whatsapp_inbox() {

	install_create_table('whatsapp_inbox', "CREATE TABLE whatsapp_inbox (
		id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
		wamid             VARCHAR(128) CHARACTER SET ascii NOT NULL DEFAULT '',
		received_at       INT UNSIGNED NOT NULL DEFAULT 0,
		from_number       VARCHAR(16) NOT NULL DEFAULT '',
		from_user_id      VARCHAR(64) NOT NULL DEFAULT '',
		profile_name      VARCHAR(255) NOT NULL DEFAULT '',
		contact_id        INT UNSIGNED NOT NULL DEFAULT 0,
		type              VARCHAR(16) NOT NULL DEFAULT '',
		body              TEXT NOT NULL,
		media_id          VARCHAR(64) NOT NULL DEFAULT '',
		media_mime        VARCHAR(100) NOT NULL DEFAULT '',
		context_wamid     VARCHAR(128) NOT NULL DEFAULT '',
		PRIMARY KEY (id),
		UNIQUE KEY uq_wamid (wamid),
		KEY idx_contact (contact_id, received_at),
		KEY idx_from (from_number),
		KEY idx_received (received_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('WhatsApp: messages customers send to the site\'s WhatsApp number show as a notice and in the contact\'s history.', 'work');

}

// A WhatsApp or SMS conversation lives in the Workspace mail tables
// (includes/workspace/mail_phone.php): a ws_mail_boxes row per WhatsApp
// account or SMS number with its own transport, and the customer's number on
// the conversation, which a new message joins by (box_id, customer_phone).
// The transport is widened only when the value is missing, as ws_channels.kind
// was, so a second run rebuilds nothing.
function upgrade_2026_11_0_ws_mail_phone() {

	if (!install_table_exists('ws_mail_boxes') || !install_table_exists('ws_mail_conversations')) {

		install_skipped('ws_mail_boxes or ws_mail_conversations does not exist, skipped');

		return;

	}

	$transport = install_column_info('ws_mail_boxes', 'transport');

	if (!is_array($transport)) {
		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'ws_mail_boxes.transport')));
	} elseif (strpos((string) $transport['Type'], "'whatsapp'") === false) {
		install_modify_column('ws_mail_boxes', 'transport', "ENUM('imap','graph','gmail','push','whatsapp','sms') NOT NULL DEFAULT 'imap'");
	} else {
		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'ws_mail_boxes.transport whatsapp')));
	}

	install_add_column('ws_mail_conversations', 'customer_phone', "VARCHAR(20) NOT NULL DEFAULT ''");
	install_add_index('ws_mail_conversations', 'idx_box_phone', "INDEX idx_box_phone (box_id, customer_phone)");

	install_note('Workspace: a customer\'s WhatsApp message can open a conversation in a channel, as an e-mail does.', 'work');

}

// A mailbox's Sent folder read by the mail job: its own UID position,
// apart from the box's folder (uidvalidity, last_uid), so mail written in a
// mail program reaches its conversation. 0 means "not read yet": the first
// read starts at the folder's newest mail, never with old sent mail.
function upgrade_2026_11_0_ws_mail_sent_folder() {

	if (!install_table_exists('ws_mail_boxes')) {

		install_skipped('ws_mail_boxes does not exist, skipped');

		return;

	}

	install_add_column('ws_mail_boxes', 'sent_uidvalidity', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('ws_mail_boxes', 'sent_last_uid', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Workspace: a mailbox can read its Sent folder, so an answer written in a mail program shows in its conversation. It stays off until "Read the Sent folder" is switched on for the box.', 'work');

}

// A person's own plans on My calendar (includes/workspace/personal_plans.php):
// closed to everybody else, never rows of ws_events (whose readers do not ask
// whose row it is). Every column the plan's later steps need is added here at
// once; ws_personal_plans_ready() is the one probe. visibility, contact_id,
// mail_conversation_id, the steps and the people stay unused until those steps.
// ws_inbox.plan_id names the plan of a reminder line, as event_id names a
// meeting's.
function upgrade_2026_11_0_ws_personal_plans() {

	// repeat_frequency ('' does not repeat), repeat_interval, repeat_until and
	// repeat_count are the repeat rule; remind_minutes: how long before each
	// time the reminder comes; repeat_of: the plan a changed single time was
	// taken from, 0 none; repeat_day: the day of the month a monthly or yearly
	// plan keeps, 0 the day of its first time.
	install_create_table('ws_personal_plans', "CREATE TABLE ws_personal_plans (
		id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
		user_id              INT UNSIGNED NOT NULL DEFAULT 0,
		title                VARCHAR(255) NOT NULL DEFAULT '',
		note                 TEXT NULL,
		starts_at            INT UNSIGNED NOT NULL DEFAULT 0,
		ends_at              INT UNSIGNED NOT NULL DEFAULT 0,
		all_day              TINYINT(1) NOT NULL DEFAULT 0,
		remind_at            INT UNSIGNED NOT NULL DEFAULT 0,
		reminded_at          INT UNSIGNED NOT NULL DEFAULT 0,
		visibility           VARCHAR(16) NOT NULL DEFAULT 'me',
		contact_id           INT UNSIGNED NOT NULL DEFAULT 0,
		mail_conversation_id INT UNSIGNED NOT NULL DEFAULT 0,
		created_at           INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at           INT UNSIGNED NOT NULL DEFAULT 0,
		repeat_frequency     VARCHAR(8) NOT NULL DEFAULT '',
		repeat_interval      SMALLINT UNSIGNED NOT NULL DEFAULT 1,
		repeat_until         INT UNSIGNED NOT NULL DEFAULT 0,
		repeat_count         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		remind_minutes       INT UNSIGNED NOT NULL DEFAULT 0,
		repeat_of            INT UNSIGNED NOT NULL DEFAULT 0,
		repeat_day           TINYINT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_user_start (user_id, starts_at),
		KEY idx_remind (reminded_at, remind_at),
		KEY idx_contact (contact_id),
		KEY idx_mail_conversation (mail_conversation_id),
		KEY idx_repeat_of (repeat_of)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('ws_personal_plan_steps', "CREATE TABLE ws_personal_plan_steps (
		id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
		plan_id              INT UNSIGNED NOT NULL DEFAULT 0,
		position             SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		title                VARCHAR(255) NOT NULL DEFAULT '',
		day                  DATE NOT NULL DEFAULT '0000-00-00',
		done_at              INT UNSIGNED NOT NULL DEFAULT 0,
		task_id              INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_plan (plan_id),
		KEY idx_task (task_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('ws_personal_plan_people', "CREATE TABLE ws_personal_plan_people (
		plan_id              INT UNSIGNED NOT NULL DEFAULT 0,
		user_id              INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (plan_id, user_id),
		KEY idx_user (user_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	if (install_table_exists('ws_inbox')) {
		install_add_column('ws_inbox', 'plan_id', "INT UNSIGNED NOT NULL DEFAULT 0 AFTER event_id");
	} else {
		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'ws_inbox')));
	}

	install_note('Workspace: a person can add their own private plans to My calendar.', 'work');

}

// One connection per AI provider (11.0.240, includes/fn/ai_connections.php):
// no table or column. Where a provider has no connection yet, the first key
// its model assistants hold (by id) becomes it, kept sealed among the
// connected accounts' service entries (ai_<provider>); an assistant's key
// equal to its provider's connection is emptied, so it calls with the
// connection's key, the same key as before; a key that differs stays and
// goes on working. Run again it finds nothing to move.
function upgrade_2026_11_0_ai_connections() {

	if (!install_table_exists('ws_agents') || !install_column_exists('ws_agents', 'key_sealed')) {

		install_skipped('ws_agents does not exist, skipped');

		return;

	}

	if (!function_exists('pg_ai_connection_move') || !function_exists('pg_connect_schema_ready') || !pg_connect_schema_ready()) {

		install_undone(__FUNCTION__, lang('AI connections: the assistants\' keys were not moved, a file (includes/fn/ai_connections.php) or a table of the connections is missing'));

		return;

	}

	if (!pg_connect_can_seal()) {

		if ((int) db_value("SELECT COUNT(*) FROM ws_agents WHERE kind = 'model' AND key_sealed IS NOT NULL AND key_sealed <> ''") > 0) {

			install_undone(__FUNCTION__, lang('AI connections: the assistants keep their own keys, the site has no encryption key yet'));

		}

		return;

	}

	$moved = 0;
	$emptied = 0;

	$registry = pg_connections_registry();

	foreach (pg_ai_connection_services() as $service => $provider) {

		$agents = array();

		foreach ((array) db_items("SELECT id, key_sealed FROM ws_agents
			WHERE kind = 'model' AND provider = '" . e($provider) . "' AND key_sealed IS NOT NULL AND key_sealed <> ''
			ORDER BY id") as $row) {

			$sealed = (string) $row['key_sealed'];
			$key = '';

			if (strpos($sealed, ':') !== false) {
				list($cipher, $iv) = explode(':', $sealed, 2);
				$key = trim((string) decode_ssl_keys($cipher, $iv));
			}

			$agents[] = array('id' => (int) $row['id'], 'key' => $key);

		}

		$move = pg_ai_connection_move(pg_ai_connection_key($provider), $agents);

		if ($move['store']) {

			if (!pg_ai_connection_save($provider, isset($registry[$service]) ? $registry[$service]['name'] : $provider, $move['connection'])) {

				install_undone(__FUNCTION__, lang('AI connections: a key could not be saved as the connection of its provider'));

				continue;

			}

			$moved++;

		}

		foreach ($move['empty'] as $id) {

			db("UPDATE ws_agents SET key_sealed = NULL WHERE id = '" . (int) $id . "' AND kind = 'model'");
			$emptied++;

		}

	}

	if ($moved > 0) {
		install_note(lang(array('string' => 'Connections: {var:1} AI key(s) became the connection of their provider; {var:2} assistant(s) now use it.', 'vars' => array($moved, $emptied))));
	}

}

// The voice feature's keys join OpenAI's connection (11.0.241,
// includes/fn/ai_connections.php), after the assistants' (11.0.240), by the
// same rule: where OpenAI has no connection yet, the transcripts' key (or
// the spoken answers', when they go to OpenAI too) becomes it; a key equal
// to the connection's is emptied, so the feature calls with the same key
// from the connection; a key that differs, or one of another address, stays.
// Run again it finds nothing to move.
function upgrade_2026_11_0_ai_connections_voice() {

	if (!function_exists('pg_ai_connection_voice_move') || !function_exists('pg_connect_schema_ready') || !pg_connect_schema_ready() || !function_exists('pg_config_text')) {

		install_undone(__FUNCTION__, lang('AI connections: the voice keys were not moved, a file (includes/fn/ai_connections.php) or a table of the connections is missing'));

		return;

	}

	$open = function ($name) {

		$sealed = pg_config_text($name);

		if (strpos($sealed, ':') === false) {
			return '';
		}

		list($cipher, $iv) = explode(':', $sealed, 2);

		return trim((string) decode_ssl_keys($cipher, $iv));

	};

	if ((strpos(pg_config_text('ws_voice_key'), ':') === false) && (strpos(pg_config_text('ws_voice_speech_key'), ':') === false)) {
		return;
	}

	if (!pg_connect_can_seal()) {

		install_undone(__FUNCTION__, lang('AI connections: voice transcripts keep their own key, the site has no encryption key yet'));

		return;

	}

	$move = pg_ai_connection_voice_move(pg_ai_connection_key('openai'), array(
		'url'        => pg_config_text('ws_voice_url'),
		'key'        => $open('ws_voice_key'),
		'speech_url' => pg_config_text('ws_voice_speech_url'),
		'speech_key' => $open('ws_voice_speech_key'),
	));

	if ($move['store'] && !pg_ai_connection_save('openai', 'OpenAI', $move['connection'])) {

		install_undone(__FUNCTION__, lang('AI connections: a key could not be saved as the connection of its provider'));

		return;

	}

	foreach ($move['empty'] as $name) {
		pg_config_text_save($name, '');
	}

	if ($move['store'] || $move['empty']) {
		install_note('Connections: voice transcripts now use OpenAI\'s connection' . ($move['store'] ? ', made from their key' : '') . '.', 'work');
	}

}

// 11.0.293 - Workspace inbox lines whose bell row was deleted unread. Until
// this version deleting a bell row (one, or Delete All Notifications) left
// its ws_inbox line unread, so the Workspace counts went on counting it with
// nothing left to read it by; pg_notification_delete() now marks the line
// read. Every line still unread with no bell row of its own is marked read
// once here. Only where the bell carries addressed rows (target_user_id):
// without them no line ever had a bell row. A data step: a second run finds
// nothing to change.
function upgrade_2026_11_0_ws_inbox_bell_deleted() {

	if (!install_table_exists('ws_inbox') || !install_column_exists('notifications', 'target_user_id')) {
		install_skipped('Workspace: no inbox lines with bell rows, skipped');
		return;
	}

	db(upgrade_2026_11_0_ws_inbox_bell_deleted_sql(time()));

	install_note('Workspace: notifications deleted unread in the bell no longer stay in the Workspace count.', 'work');

}

// The statement of the step above, kept apart so a test can pin it: an
// unread line is left alone while a workspace bell row addressed to its
// person stands for it.
function upgrade_2026_11_0_ws_inbox_bell_deleted_sql($now) {

	return "UPDATE ws_inbox SET read_at = '" . (int) $now . "'
		WHERE read_at = 0
		AND NOT EXISTS (SELECT 1 FROM notifications
			WHERE notifications.action = 'workspace'
			AND notifications.reference_id = ws_inbox.id
			AND notifications.target_user_id = ws_inbox.user_id)";

}


// A mailbox's block list (includes/workspace/mail_blocks.php): an address or
// a whole domain, for one box or, with box_id 0, for every box. A mail from
// a blocked sender is kept as an item with blocked_at set, outside every
// conversation, and swept with its .eml after 30 days. The value is stored in
// lower case; the unique key takes its first 191 characters so a utf8mb4 key
// stays inside the 767-byte limit of older InnoDB row formats.
function upgrade_2026_11_0_ws_mail_blocks() {

	if (!install_table_exists('ws_mail_items')) {

		install_skipped('ws_mail_items does not exist, skipped');

		return;

	}

	install_create_table('ws_mail_blocks', "CREATE TABLE ws_mail_blocks (
		id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
		box_id            INT UNSIGNED NOT NULL DEFAULT 0,
		kind              ENUM('address','domain') NOT NULL DEFAULT 'address',
		value             VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
		created_by        INT UNSIGNED NOT NULL DEFAULT 0,
		created_at        INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uq_block (box_id, kind, value(191))
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_add_column('ws_mail_items', 'blocked_at', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Workspace: a mailbox can block a sender\'s address or domain; their e-mail waits 30 days outside the conversations.', 'work');

}

// A person's own e-mail signature (My e-mail settings on the E-mails screen):
// plain text that stands in place of the writer's name under every mail they
// send from a mailbox, the box's Signature under it. NULL is "none", so the
// mail keeps the writer's name as before.
function upgrade_2026_11_0_ws_mail_own_signature() {

	if (!install_table_exists('ws_profiles')) {

		install_skipped('ws_profiles does not exist, skipped');

		return;

	}

	install_add_column('ws_profiles', 'mail_signature', "TEXT NULL");

	install_note('Workspace: a person can set their own e-mail signature under My e-mail settings.', 'work');

}

// A mail's invitation (its calendar part's first event: uid, method, summary,
// start, end, all_day, location, organiser) kept at ingest as JSON, so the
// invitation card and Add to my calendar outlive the raw mail, which goes
// after WS_MAIL_EML_DAYS (includes/workspace/personal_plan_mail.php). Mail
// taken in before this step shows no card.
function upgrade_2026_11_0_ws_mail_invitation() {

	if (!install_table_exists('ws_mail_items')) {

		install_skipped('ws_mail_items does not exist, skipped');

		return;

	}

	install_add_column('ws_mail_items', 'invitation', "TEXT NULL");

	install_note('Workspace: an invitation that comes by e-mail is drawn as a card under the mail, with Add to my calendar. Mail that came before the upgrade shows no card.', 'work');

}

// The files of an e-mail draft kept on the server: a comma list of files.id
// (a file taken from the File Manager has no message, so message ids would
// not do). NULL on every row that is not a draft with files; Send checks the
// sender's right to each file again and the sent draft goes. draft_app_id is
// the application that kept the draft through the API (ws_api_writer_app_id()),
// written when it is created; 0 for one written in the panel and for every
// row before this step (includes/workspace/mail_drafts.php).
function upgrade_2026_11_0_ws_mail_draft_files() {

	if (!install_table_exists('ws_mail_items')) {

		install_skipped('ws_mail_items does not exist, skipped');

		return;

	}

	install_add_column('ws_mail_items', 'draft_files', "TEXT NULL");
	install_add_column('ws_mail_items', 'draft_app_id', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Workspace: an e-mail draft kept on the server can hold files until it is sent.', 'work');

}

// E-mail campaign profiles turned into flows (includes/fn/campaign_profile_switch.php).
// No schema: the step only marks the conversion due, with the highest profile
// id of this moment, in config_text. The general job converts chain by chain
// within its time budget (publishing a flow needs the Workspace's flow code,
// which the upgrade request does not load) and keeps the report there for the
// E-mail Campaign Profiles screen. The mark is written once, and goes into the
// dump with the profiles: a second run of the steps opens no second
// conversion, a database restored from before the update is marked again. The
// file earlier betas kept the mark in counts only where the flows are there.
function upgrade_2026_11_0_campaign_profile_flows() {

	if (!install_table_exists('email_campaign_profiles') || !install_table_exists('ws_flows') || !install_table_exists('config_text')) {

		install_skipped('email_campaign_profiles, ws_flows or config_text does not exist, skipped');

		return;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');

	// config_text may have been made by this very run.
	pg_schema_forget('config_text');

	$mark = pg_profile_flow_switch_mark(time());

	if ($mark['marked']) {

		install_note(lang(array('string' => 'E-mail campaign profiles: the general job turns the {var:1} profiles into flows over its next runs; the report is on the E-mail Campaign Profiles screen.', 'vars' => (int) $mark['profiles'])));

	} else {

		install_skipped('e-mail campaign profiles already turned into flows, or none, skipped');

	}

}

// Send later (includes/workspace/mail_later.php): an outgoing mail written
// with a time waits as send_state 'later' until send_at, and the general job
// reads the due ones by idx_later. sent_at keeps its one meaning: the time a
// mail left. No backfill: every mail written before this step left at once.
function upgrade_2026_11_0_ws_mail_send_later() {

	if (!install_table_exists('ws_mail_items')) {

		install_skipped('ws_mail_items does not exist, skipped');

		return;

	}

	install_add_column('ws_mail_items', 'send_at', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('ws_mail_items', 'idx_later', "INDEX idx_later (send_state, send_at)");

	install_note('Workspace: an e-mail can be written now and sent at a chosen time.', 'work');

}

// The team's roadmap templates (includes/workspace/roadmap_templates.php): a
// roadmap's title, its time of day and length, and its steps with each day
// counted from the first step's day. A template keeps no note, customer or
// people; user_id is its maker, the only account that changes it.
function upgrade_2026_11_0_ws_roadmap_templates() {

	install_create_table('ws_roadmap_templates', "CREATE TABLE ws_roadmap_templates (
		id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
		user_id              INT UNSIGNED NOT NULL DEFAULT 0,
		title                VARCHAR(255) NOT NULL DEFAULT '',
		all_day              TINYINT(1) NOT NULL DEFAULT 1,
		start_minute         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		length_minutes       INT UNSIGNED NOT NULL DEFAULT 0,
		created_at           INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at           INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_user (user_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('ws_roadmap_template_steps', "CREATE TABLE ws_roadmap_template_steps (
		id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
		template_id          INT UNSIGNED NOT NULL DEFAULT 0,
		position             SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		title                VARCHAR(255) NOT NULL DEFAULT '',
		day_offset           SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		has_day              TINYINT(1) NOT NULL DEFAULT 1,
		PRIMARY KEY (id),
		KEY idx_template (template_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: a roadmap can be saved as a template the whole team can use.', 'work');

}

// Agents asked to approve (includes/workspace/approvals.php). A request a
// person makes by hand may ask the channel's application agents beside its
// people; ws_approval_agents is one row per agent asked, beside
// ws_approval_people's rows for the team and ws_approval_guests' for people
// outside it, so no reader of the people's rows changes. agent is the value
// the agent's requests carry in ws_ai_requests.agent (agent:<id>, model:<id>,
// ai, or Claude's); request_id the request that woke it for this approval.
// The answer is decision, note and decided_at, as a person's. No backfill:
// every request before this step asked people only.
function upgrade_2026_11_0_ws_approval_agents() {

	install_create_table('ws_approval_agents', "CREATE TABLE ws_approval_agents (
		approval_id INT UNSIGNED NOT NULL,
		agent       VARCHAR(32) NOT NULL DEFAULT '',
		request_id  INT UNSIGNED NOT NULL DEFAULT 0,
		decision    ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
		note        VARCHAR(255) NOT NULL DEFAULT '',
		decided_at  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (approval_id, agent),
		KEY idx_agent (agent, decision)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: an approval request asked by hand can ask the channel\'s agents beside its people.', 'work');

}

// Repeating personal plans (11.0.209): the rule on the plan's own row and the
// days a single time was deleted or changed ("This one"). The times are
// worked out on every read, never stored (includes/workspace/personal_plan_repeat.php).
function upgrade_2026_11_0_ws_personal_plan_repeat() {

	if (!install_table_exists('ws_personal_plans')) {

		install_skipped('ws_personal_plans does not exist, skipped');

		return;

	}

	install_add_column('ws_personal_plans', 'repeat_frequency', "VARCHAR(8) NOT NULL DEFAULT ''");
	install_add_column('ws_personal_plans', 'repeat_interval', "SMALLINT UNSIGNED NOT NULL DEFAULT 1");
	install_add_column('ws_personal_plans', 'repeat_until', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('ws_personal_plans', 'repeat_count', "SMALLINT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('ws_personal_plans', 'remind_minutes', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('ws_personal_plans', 'repeat_of', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('ws_personal_plans', 'idx_repeat_of', "INDEX idx_repeat_of (repeat_of)");

	install_create_table('ws_personal_plan_skips', "CREATE TABLE ws_personal_plan_skips (
		plan_id              INT UNSIGNED NOT NULL DEFAULT 0,
		day                  DATE NOT NULL DEFAULT '0000-00-00',
		PRIMARY KEY (plan_id, day)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: a personal plan on My calendar can repeat every day, week, month or year.', 'work');

}

// "I am away" under My e-mail settings (11.0.211): a person's range, text and
// stand-in as JSON beside their own signature (includes/workspace/mail_away.php).
// No backfill: nobody is away until they say so.
function upgrade_2026_11_0_ws_mail_away() {

	if (!install_table_exists('ws_profiles')) {

		install_skipped('ws_profiles does not exist, skipped');

		return;

	}

	install_add_column('ws_profiles', 'mail_away', "TEXT NULL");

	install_note('Workspace: a person can say they are away under My e-mail settings; senders get their text once and a stand-in takes conversations given to them.', 'work');

}

// Remind me later on an e-mail conversation (includes/workspace/mail_remind.php):
// one row per person, conversation and kind. kind 'later' sets the
// conversation aside until due_at; woken_at is when it came back (the time
// or a new mail), and the row goes once the person reads it. The kind
// 'no_answer' (a reminder when no answer comes) shares the table.
function upgrade_2026_11_0_ws_mail_reminders() {

	install_create_table('ws_mail_reminders', "CREATE TABLE ws_mail_reminders (
		id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
		conversation_id INT UNSIGNED NOT NULL DEFAULT 0,
		user_id         INT UNSIGNED NOT NULL DEFAULT 0,
		kind            VARCHAR(10) NOT NULL DEFAULT '',
		item_id         INT UNSIGNED NOT NULL DEFAULT 0,
		due_at          INT UNSIGNED NOT NULL DEFAULT 0,
		woken_at        INT UNSIGNED NOT NULL DEFAULT 0,
		created_at      INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_person (conversation_id, user_id, kind),
		KEY idx_due (woken_at, due_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: an e-mail conversation can be set aside with Remind me later.', 'work');

}

// The widened poll (11.0.213, includes/workspace/poll_parts.php): an
// option's description, picture (a file posted in the channel), links,
// recommended mark and the "Other" row; the voter's own words on that row;
// a poll taken back and the poll a new one asks again. No backfill: every
// column is empty on a poll made before, which draws and counts as it did.
function upgrade_2026_11_0_ws_poll_parts() {

	if (!install_table_exists('ws_polls') || !install_table_exists('ws_poll_options') || !install_table_exists('ws_poll_votes')) {

		install_skipped('ws_polls does not exist, skipped');

		return;

	}

	install_add_column('ws_poll_options', 'description', "VARCHAR(500) NOT NULL DEFAULT ''");
	install_add_column('ws_poll_options', 'file_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('ws_poll_options', 'links', "TEXT NULL");
	install_add_column('ws_poll_options', 'recommended', "TINYINT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('ws_poll_options', 'other', "TINYINT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('ws_poll_votes', 'other_text', "VARCHAR(255) NOT NULL DEFAULT ''");
	install_add_column('ws_polls', 'withdrawn_at', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('ws_polls', 'withdrawn_by', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('ws_polls', 'again_of', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('ws_polls', 'idx_again_of', "INDEX idx_again_of (again_of)");

	install_note('Workspace: a poll\'s options can carry a description, a picture, links, a recommended mark and an "Other" answer in the voter\'s own words.', 'work');

}

// The agent question (11.0.214, includes/workspace/agent_question.php): a
// poll an application agent or an assistant asks is marked by the server,
// asked of named people and settled by its first answer. No backfill: a
// poll an agent asked before stays a poll.
function upgrade_2026_11_0_ws_poll_agent_question() {

	if (!install_table_exists('ws_polls')) {

		install_skipped('ws_polls does not exist, skipped');

		return;

	}

	install_add_column('ws_polls', 'agent_question', "TINYINT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Workspace: a poll an agent asks is an agent question, answered by the people it asks.', 'work');

}

// Native push for team devices (11.0.215, includes/fn/push_broker.php): a
// device's FCM or APNs token is traded at the push broker for an https
// endpoint kept as a push_subscriptions row, so the site never holds the
// token. provider tells such a row from a browser's: '' a browser, 'fcm' or
// 'apns' a broker row. Existing rows are browsers, which the default says.
function upgrade_2026_11_0_push_provider() {

	if (!install_table_exists('push_subscriptions')) {

		install_skipped('push_subscriptions does not exist, skipped');

		return;

	}

	install_add_column('push_subscriptions', 'provider', "VARCHAR(8) NOT NULL DEFAULT ''");

	install_note('Push notifications: a team device can register for native push through the Pinegrap push service.', 'work');

}

// Touches of a left cart (11.0.216): one row per message sent or offer shown
// to an incomplete order. channel is email, whatsapp, sms or page;
// source_type and source_id name what sent it (an email_campaigns row, a
// template, a pop-up). The times are unix seconds, 0 while not reached.
// pg_order_complete() writes completed_at and completed_total (the order's
// total in minor units) on every touch of the order and recovered = 1 on the
// one touch that takes the completion. A left cart completed with no touch
// gets one row with channel '' so it is counted apart, never as recovered.
// No backfill: nothing recorded touches before this step.
function upgrade_2026_11_0_cart_recovery_touch() {

	install_create_table('cart_recovery_touch', "CREATE TABLE cart_recovery_touch (
		id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
		order_id        INT UNSIGNED NOT NULL DEFAULT 0,
		channel         VARCHAR(16) NOT NULL DEFAULT '',
		source_type     VARCHAR(16) NOT NULL DEFAULT '',
		source_id       INT UNSIGNED NOT NULL DEFAULT 0,
		sent_at         INT UNSIGNED NOT NULL DEFAULT 0,
		clicked_at      INT UNSIGNED NOT NULL DEFAULT 0,
		restored_at     INT UNSIGNED NOT NULL DEFAULT 0,
		completed_at    INT UNSIGNED NOT NULL DEFAULT 0,
		completed_total BIGINT NOT NULL DEFAULT 0,
		recovered       TINYINT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_order (order_id, sent_at),
		KEY idx_sent (sent_at, channel),
		KEY idx_completed (completed_at, recovered),
		KEY idx_source (source_type, source_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Store: e-mails sent to left carts and the carts they brought back are recorded.', 'work');

}

// An agent's duty (11.0.217, includes/workspace/agents.php): what the agent
// is there for, in the words of the person who set it up. Its instructions
// carry it as "Your duty" and the agent card shows it. NULL by default and no
// backfill: an agent with no duty works as before.
function upgrade_2026_11_0_ws_agent_duty() {

	if (!install_table_exists('ws_agents')) {

		install_skipped('ws_agents does not exist, skipped');

		return;

	}

	install_add_column('ws_agents', 'duty', 'TEXT NULL');

	install_note('Workspace: an agent can be given a duty on its form; its instructions and its card carry it.', 'work');

}

// Right or Wrong on an agent's reply (11.0.218, includes/workspace/
// agent_feedback.php): one row per marked reply, keyed by the reply's
// message. The person who asked or a manager of the channel marks it; a new
// mark replaces the row, taking it back deletes it. agent is the request's
// ws_ai_requests.agent value (agent:<id>, model:<id>), as ws_approval_agents
// keeps it, so an agent's marks and its 7- and 30-day counts are read by
// (agent, marked_at). No backfill: no reply was marked before this step.
function upgrade_2026_11_0_ws_agent_feedback() {

	install_create_table('ws_agent_feedback', "CREATE TABLE ws_agent_feedback (
		message_id INT UNSIGNED NOT NULL,
		request_id INT UNSIGNED NOT NULL DEFAULT 0,
		channel_id INT UNSIGNED NOT NULL DEFAULT 0,
		agent      VARCHAR(32) NOT NULL DEFAULT '',
		verdict    ENUM('right','wrong') NOT NULL,
		reason     VARCHAR(300) NOT NULL DEFAULT '',
		marked_by  INT UNSIGNED NOT NULL DEFAULT 0,
		marked_at  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (message_id),
		KEY idx_agent (agent, marked_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: a reply of an agent can be marked right or wrong; the agent reads its marks and their counts.', 'work');

}

// A person's quiet hours (11.0.219, includes/fn/quiet_hours.php): the range
// in which no Workspace push wakes their devices, as JSON (start, end as
// HH:MM, off_days) beside their working day. No backfill: an empty value is
// no quiet range, and a push goes at once as before.
function upgrade_2026_11_0_ws_quiet_hours() {

	if (!install_table_exists('ws_profiles')) {

		install_skipped('ws_profiles does not exist, skipped');

		return;

	}

	install_add_column('ws_profiles', 'quiet_hours', 'TEXT NULL');

	install_note(lang('Workspace: each person can set quiet hours, in which their phone gets no notification.'));

}
// The link preview of a Workspace message (11.0.220,
// includes/workspace/link_preview.php): one row per message whose first web
// address is to be read or was read. state: waiting (written at send or edit,
// read by the general job), shown (the card's fields kept), none (read,
// nothing to show; never read again), removed (the writer took the card
// away). An edit that changes the address writes the row again as waiting;
// a deleted message loses it, a discussion purged with its messages loses its
// rows by channel_id. Times are unix seconds, read_at 0 while waiting. No
// backfill: messages sent before this step get no card.
function upgrade_2026_11_0_ws_link_previews() {

	install_create_table('ws_link_previews', "CREATE TABLE ws_link_previews (
		message_id  INT UNSIGNED NOT NULL,
		channel_id  INT UNSIGNED NOT NULL DEFAULT 0,
		url         VARCHAR(2048) NOT NULL DEFAULT '',
		title       VARCHAR(300) NOT NULL DEFAULT '',
		description VARCHAR(500) NOT NULL DEFAULT '',
		site_name   VARCHAR(100) NOT NULL DEFAULT '',
		state       ENUM('waiting','shown','none','removed') NOT NULL DEFAULT 'waiting',
		created_at  INT UNSIGNED NOT NULL DEFAULT 0,
		read_at     INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (message_id),
		KEY idx_state (state, created_at),
		KEY idx_read (read_at),
		KEY idx_channel (channel_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('Workspace: a web address in a new message now shows a preview card. You can switch it off in the Workspace settings.'));

}

// When, to whom and where an auto dialog opens (11.0.221, includes/fn/
// auto_dialogs.php): open_on (delay, scroll, leave), open_scroll (percent of
// the page, read with scroll), audience (all, cart), place (centre, top,
// bottom, corner). Each default reads as an auto dialog always opened:
// after its delay, for everyone, centred. No index and no backfill; the
// readers take an unknown value as the default too.
function upgrade_2026_11_0_auto_dialog_open() {

	if (!install_table_exists('auto_dialogs')) {

		install_skipped('auto_dialogs does not exist, skipped');

		return;

	}

	install_add_column('auto_dialogs', 'open_on', "VARCHAR(10) NOT NULL DEFAULT 'delay' AFTER page");
	install_add_column('auto_dialogs', 'open_scroll', "TINYINT UNSIGNED NOT NULL DEFAULT 50 AFTER open_on");
	install_add_column('auto_dialogs', 'audience', "VARCHAR(10) NOT NULL DEFAULT 'all' AFTER open_scroll");
	install_add_column('auto_dialogs', 'place', "VARCHAR(10) NOT NULL DEFAULT 'centre' AFTER audience");

	install_note('Auto dialogs: a dialog can open on scroll or when the visitor is leaving, only for visitors with a cart, and as a bar or a corner card.', 'work');

}

// What an auto dialog shows (11.0.242, includes/fn/auto_dialogs.php):
// content url (its address in an iframe) or component (a shared component
// designed in the visual designer), and component_id, that component's id
// (0 none). The default reads as an auto dialog always was: an address. A
// row keeps its address while it shows a component, so it can switch back.
// No index (a handful of rows), no foreign key, no backfill.
function upgrade_2026_11_0_auto_dialog_content() {

	if (!install_table_exists('auto_dialogs')) {

		install_skipped('auto_dialogs does not exist, skipped');

		return;

	}

	install_add_column('auto_dialogs', 'content', "VARCHAR(10) NOT NULL DEFAULT 'url' AFTER place");
	install_add_column('auto_dialogs', 'component_id', "INT UNSIGNED NOT NULL DEFAULT 0 AFTER content");

	install_note('Auto dialogs: a dialog can show a pop-up designed in the visual designer instead of a web address.', 'work');

}

// A reader's highlights on a message (11.0.222, includes/workspace/
// highlights.php): one row per marked place, kept by its text (quote) and
// which occurrence of it in the message's plain text it is. scope is 'me'
// (only its maker sees it) or 'all'. No unique key: the quote is too long
// for one, so the same place twice is caught in code. No backfill.
function upgrade_2026_11_0_ws_highlights() {

	install_create_table('ws_highlights', "CREATE TABLE ws_highlights (
		id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
		message_id INT UNSIGNED NOT NULL DEFAULT 0,
		channel_id INT UNSIGNED NOT NULL DEFAULT 0,
		user_id    INT UNSIGNED NOT NULL DEFAULT 0,
		scope      VARCHAR(10) NOT NULL DEFAULT 'me',
		quote      VARCHAR(1000) NOT NULL DEFAULT '',
		occurrence SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		note       VARCHAR(255) NOT NULL DEFAULT '',
		created_at INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_message (message_id),
		KEY idx_user (user_id, id),
		KEY idx_channel (channel_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: a reader can highlight a part of a message for everyone or only for themselves.', 'work');

}

// Pop-up counts (11.0.223, includes/fn/auto_dialog_counts.php): one row per
// auto dialog and site day with how often it was shown, closed and taken
// up, raised by one INSERT ... ON DUPLICATE KEY UPDATE per event. idx_day
// serves the screens' 30-day sum and the 400-day sweep. No visitor data and
// no backfill: nothing was counted before this step.
function upgrade_2026_11_0_auto_dialog_daily() {

	install_create_table('auto_dialog_daily', "CREATE TABLE auto_dialog_daily (
		auto_dialog_id INT UNSIGNED NOT NULL,
		day            DATE NOT NULL,
		shown          INT UNSIGNED NOT NULL DEFAULT 0,
		closed         INT UNSIGNED NOT NULL DEFAULT 0,
		taken          INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (auto_dialog_id, day),
		KEY idx_day (day)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('Pop-ups now count how often they are shown, closed and taken up.'));

}

// Clicks and scroll depth (11.0.224, includes/fn/page_clicks.php): per page,
// site day and device a views row, a row per deepest tenth reached, a row
// per element clicked (its part of the page, link or button, the folded
// address and label), past 200 elements a page and day one "other" row, and
// per element a rage click, a dead click or a form left was counted at a row
// (includes/fn/page_trouble.php); each raised by one INSERT ... ON DUPLICATE KEY UPDATE on the sha1 of
// its parts. The parts compare byte by byte (ascii_bin, utf8mb4_bin), the
// same identity as the key, so two labels differing in case or accent never
// sum into one. idx_kind_day_page serves the period's page list, which reads
// the views and depth rows only, and the sweep kind by kind; idx_page_day
// one page's figures. No visitor data and no backfill.
//
// A page that shows one record (a collection's record, a product, a product
// group) has the same rows once more for the record, item_type and item_id
// beside the page id; the page's own rows hold '' and 0. idx_item_kind_day
// serves one record's figures, and the page's own rows without the records'.
function upgrade_2026_11_0_page_click_daily() {

	install_create_table('page_click_daily', "CREATE TABLE page_click_daily (
		id       CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
		day      DATE NOT NULL,
		page_id  INT UNSIGNED NOT NULL DEFAULT 0,
		device   ENUM('desktop','mobile','tablet') NOT NULL DEFAULT 'desktop',
		kind     ENUM('view','depth','element','other','rage','dead','left') NOT NULL DEFAULT 'view',
		depth    TINYINT UNSIGNED NOT NULL DEFAULT 0,
		area     VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		role     VARCHAR(6) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		url      VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
		label    VARCHAR(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
		hits     INT UNSIGNED NOT NULL DEFAULT 0,
		elements SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		item_type VARCHAR(20) NOT NULL DEFAULT '',
		item_id  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_kind_day_page (kind, day, page_id),
		KEY idx_page_day (page_id, day),
		KEY idx_item_kind_day (item_type, item_id, kind, day, page_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('The site can count which links visitors click and how far they scroll. It stays off until you switch it on in Features.'));

}

// Content review (11.0.226, includes/fn/content_review.php): one row per
// page or collection record that keeps a person, a review date or an
// interval, keyed by kind and id, so no column lands on page or forms. A
// date not set is NULL, never a zero date. announced_on is the review date
// last announced as content.review_due, so the job announces an item once
// per date. idx_review_on serves the due filters and the announce, idx_user
// a person's own items and the sweep. No backfill: nothing kept a person or
// a date before this step. Columns confirmed by the architect.
function upgrade_2026_11_0_content_review() {

	install_create_table('content_review', "CREATE TABLE content_review (
		item_kind       VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		item_id         INT UNSIGNED NOT NULL DEFAULT 0,
		user_id         INT UNSIGNED NOT NULL DEFAULT 0,
		review_on       DATE NULL DEFAULT NULL,
		interval_months TINYINT UNSIGNED NOT NULL DEFAULT 0,
		reviewed_at     INT UNSIGNED NOT NULL DEFAULT 0,
		reviewed_by     INT UNSIGNED NOT NULL DEFAULT 0,
		announced_on    DATE NULL DEFAULT NULL,
		PRIMARY KEY (item_kind, item_id),
		KEY idx_review_on (review_on),
		KEY idx_user (user_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Content review: pages and collection records can keep a responsible person and a date by which they are read again.', 'work');

}

// Courses (11.0.234, includes/fn/courses.php). course: a private folder a
// product already opens, its classroom page, "Lessons in order" (in_order)
// and "Certificate" (certificate); idx_folder finds a folder's courses
// (one folder may hold several).
// course_lesson: a page of that folder, its place (sort_order), the days
// after enrolment it opens (open_days, 0 at once) and an optional quiz form
// page with the score it needs (quiz_pass_score, 0-100, 0 with no quiz;
// forms.quiz_score is the score a member got). idx_page keeps a page a
// lesson of one course only and serves the page's access gate; idx_course
// lists a course's lessons in order. course_progress: one
// row per fact, written once by its key with INSERT IGNORE: kind 1 a lesson
// done, 2 the first open of a course given by hand (lesson_id 0), 3 the
// completion (lesson_id 0); idx_course serves the course's learners list.
// No row names an order: the enrolment day is read from the orders. No
// backfill: no course existed before this step. Columns confirmed by the
// architect.
function upgrade_2026_11_0_courses() {

	install_create_table('course', "CREATE TABLE course (
		id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
		name              VARCHAR(255) NOT NULL DEFAULT '',
		folder_id         INT UNSIGNED NOT NULL DEFAULT 0,
		classroom_page_id INT UNSIGNED NOT NULL DEFAULT 0,
		in_order          TINYINT UNSIGNED NOT NULL DEFAULT 0,
		certificate       TINYINT UNSIGNED NOT NULL DEFAULT 0,
		created_at        INT UNSIGNED NOT NULL DEFAULT 0,
		created_by        INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at        INT UNSIGNED NOT NULL DEFAULT 0,
		updated_by        INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_folder (folder_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('course_lesson', "CREATE TABLE course_lesson (
		id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
		course_id       INT UNSIGNED NOT NULL DEFAULT 0,
		page_id         INT UNSIGNED NOT NULL DEFAULT 0,
		sort_order      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		open_days       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		quiz_page_id    INT UNSIGNED NOT NULL DEFAULT 0,
		quiz_pass_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY idx_page (page_id),
		KEY idx_course (course_id, sort_order)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('course_progress', "CREATE TABLE course_progress (
		user_id    INT UNSIGNED NOT NULL DEFAULT 0,
		course_id  INT UNSIGNED NOT NULL DEFAULT 0,
		lesson_id  INT UNSIGNED NOT NULL DEFAULT 0,
		kind       TINYINT UNSIGNED NOT NULL DEFAULT 0,
		created_at INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (user_id, course_id, kind, lesson_id),
		KEY idx_course (course_id, kind)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Courses: the tables for courses, their lessons and each member\'s progress are ready; nothing changes on the site until a course is made.', 'work');

}

// Visitor notifications (11.0.227, includes/fn/site_push.php): a site
// visitor's browser subscribed to the site's news without an account, the
// messages sent from the panel and one queue row per message and browser.
// Tables of their own, so the panel's push_subscriptions and push_queue
// never hold a visitor's row. site_push_subscription keeps the browser's
// endpoint (unique by its hash), its keys, the push service it belongs to
// (so the sender can hold one service), the page's language and the hash of
// the secret handed back once, by which the worker fetches its message;
// user_id is set only when the visitor was signed in, so the privacy export
// and erasure find the row (the account's contact is reached through it).
// site_push_message keeps the text, the kind (0 news to every subscriber,
// 1 a test, 2 a stock notice, 3 an order's moment: only 0 is listed as sent
// in the panel) and the counts the panel shows; url is a path inside the
// site, without the host, opened by the worker on its own origin. site_push_queue is keyed by message and
// subscription; idx_due serves the sender's pass, idx_subscription the
// worker's fetch. No backfill: nothing kept a visitor's subscription before
// this step. Columns confirmed by the architect.
function upgrade_2026_11_0_site_push() {

	install_create_table('site_push_subscription', "CREATE TABLE site_push_subscription (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		endpoint      VARCHAR(500) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		endpoint_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		p256dh        VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		auth          VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		service       VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		secret_hash   CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		language      VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		user_id       INT UNSIGNED NOT NULL DEFAULT 0,
		created_at    INT UNSIGNED NOT NULL DEFAULT 0,
		last_seen_at  INT UNSIGNED NOT NULL DEFAULT 0,
		fail_count    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uq_endpoint (endpoint_hash),
		UNIQUE KEY uq_secret (secret_hash),
		KEY idx_user (user_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('site_push_message', "CREATE TABLE site_push_message (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		title         VARCHAR(60) NOT NULL DEFAULT '',
		body          VARCHAR(200) NOT NULL DEFAULT '',
		url           VARCHAR(500) NOT NULL DEFAULT '',
		kind          TINYINT UNSIGNED NOT NULL DEFAULT 0,
		created_by    INT UNSIGNED NOT NULL DEFAULT 0,
		created_at    INT UNSIGNED NOT NULL DEFAULT 0,
		queued_count  INT UNSIGNED NOT NULL DEFAULT 0,
		sent_count    INT UNSIGNED NOT NULL DEFAULT 0,
		failed_count  INT UNSIGNED NOT NULL DEFAULT 0,
		removed_count INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_kind_created (kind, created_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('site_push_queue', "CREATE TABLE site_push_queue (
		message_id      INT UNSIGNED NOT NULL DEFAULT 0,
		subscription_id INT UNSIGNED NOT NULL DEFAULT 0,
		status          TINYINT UNSIGNED NOT NULL DEFAULT 0,
		attempts        TINYINT UNSIGNED NOT NULL DEFAULT 0,
		next_at         INT UNSIGNED NOT NULL DEFAULT 0,
		sent_at         INT UNSIGNED NOT NULL DEFAULT 0,
		fetched_at      INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (message_id, subscription_id),
		KEY idx_due (status, next_at),
		KEY idx_subscription (subscription_id, status)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Visitor notifications: the tables for browsers subscribed to the site\'s news and the messages sent to them are ready; nothing is offered to visitors until the switch is turned on in Features.', 'work');

}

// An ERP account that uses another account's prices (11.0.235,
// includes/erp/price_lists.php): price_account_id names the account whose
// rows and discount it buys at instead of its own; 0 uses its own, as every
// account did before. One hop only, checked at the save
// (erp_account_price_pointer_refusal()). idx_price_account finds the
// accounts that use an account's prices, for that check and for the
// refusal to delete an account others point at. No backfill: no account
// uses another's prices until one is chosen.
function upgrade_2026_11_0_erp_price_account() {

	if (!install_table_exists('erp_accounts')) {

		install_skipped('erp_accounts does not exist, skipped');

		return;

	}

	install_add_column('erp_accounts', 'price_account_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('erp_accounts', 'idx_price_account', "INDEX idx_price_account (price_account_id)");

	install_note('ERP: an account can now use another account\'s prices; every account keeps its own until one is chosen.', 'work');

}

// Release bundles (11.0.228, includes/fn/page_bundles.php): several drafts of
// a visual design prepared together, published at one moment and taken back
// together. page_bundle is the named list: its status (open, scheduled,
// published, partial, reverted), an optional publish time for the general
// job and who set it (the job publishes in that person's name), who made,
// published and took it back, and the last failure named on it.
// page_bundle_item is one draft in it: a new page (live_page_id 0) or a
// replacement standing for a live page, with that page's state when the copy
// was made (live_state, the SHA-1 of its tree, title and description) so a
// hand publish since is seen as "changed since". revision_before and
// written_state are filled when the bundle is published, for the take-back.
// A draft is in one open bundle and a live page has one replacement in one
// open bundle; that is checked in code, since a closed bundle keeps its rows.
// idx_status_publish serves the job's pass, idx_draft and idx_live the holds.
// No backfill: nothing was bundled before this step. Columns confirmed by the
// architect.
function upgrade_2026_11_0_page_bundle() {

	install_create_table('page_bundle', "CREATE TABLE page_bundle (
		id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
		name           VARCHAR(100) NOT NULL DEFAULT '',
		status         VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'open',
		publish_at     INT UNSIGNED NOT NULL DEFAULT 0,
		scheduled_by   INT UNSIGNED NOT NULL DEFAULT 0,
		created_by     INT UNSIGNED NOT NULL DEFAULT 0,
		created_at     INT UNSIGNED NOT NULL DEFAULT 0,
		published_by   INT UNSIGNED NOT NULL DEFAULT 0,
		published_at   INT UNSIGNED NOT NULL DEFAULT 0,
		reverted_by    INT UNSIGNED NOT NULL DEFAULT 0,
		reverted_at    INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at     INT UNSIGNED NOT NULL DEFAULT 0,
		failed_page_id INT UNSIGNED NOT NULL DEFAULT 0,
		failed_reason  VARCHAR(500) NOT NULL DEFAULT '',
		PRIMARY KEY (id),
		KEY idx_status_publish (status, publish_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('page_bundle_item', "CREATE TABLE page_bundle_item (
		id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
		bundle_id       INT UNSIGNED NOT NULL DEFAULT 0,
		draft_page_id   INT UNSIGNED NOT NULL DEFAULT 0,
		live_page_id    INT UNSIGNED NOT NULL DEFAULT 0,
		live_state      CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		status          VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'waiting',
		revision_before INT UNSIGNED NOT NULL DEFAULT 0,
		written_state   CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		added_by        INT UNSIGNED NOT NULL DEFAULT 0,
		added_at        INT UNSIGNED NOT NULL DEFAULT 0,
		written_at      INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uq_bundle_draft (bundle_id, draft_page_id),
		KEY idx_draft (draft_page_id),
		KEY idx_live (live_page_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Release bundles: the tables for drafts prepared, published and taken back together are ready; nothing changes on the site until a bundle is made.', 'work');

}

// Visitor notifications for one device (11.0.229, includes/fn/site_push.php):
// a browser that asked to be told about one record waits for it here, a
// back-in-stock request (kind 2, record_id stock_notify.id) or an order's
// address (kind 3, record_id ship_tos.id; an order's rows are found by its
// addresses, so there is no order_id). kind is the message kind the wait
// ends in. moments holds the bits of the moments already sent, so each is
// sent once; the last moment deletes the row, so the table is no history.
// Rows go with the subscription, the record and, after 180 days, the
// sender's tidy-up. idx_subscription serves the delete by subscription.
// No backfill: nothing waited for a record before this step. Columns
// confirmed by the architect.
function upgrade_2026_11_0_site_push_watch() {

	install_create_table('site_push_watch', "CREATE TABLE site_push_watch (
		kind            TINYINT UNSIGNED NOT NULL DEFAULT 0,
		record_id       INT UNSIGNED NOT NULL DEFAULT 0,
		subscription_id INT UNSIGNED NOT NULL DEFAULT 0,
		moments         TINYINT UNSIGNED NOT NULL DEFAULT 0,
		created_at      INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (kind, record_id, subscription_id),
		KEY idx_subscription (subscription_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Visitor notifications: a browser can now wait for one product to come back or one order to ship; nothing changes until the switch is turned on in Features.', 'work');

}

// A booking staff member's meeting address (11.0.232,
// includes/fn/booking_links.php): the one address a member pastes for the
// bookings made through their meeting link, cleaned by
// ws_meeting_url_clean(). NULL is no address; an emptied field is stored as
// NULL. The length is ws_events.meeting_url's. No backfill: until a member
// sets one, nothing changes.
function upgrade_2026_11_0_ws_meeting_url() {

	if (!install_table_exists('ws_profiles')) {

		install_skipped('ws_profiles does not exist, skipped');

		return;

	}

	install_add_column('ws_profiles', 'meeting_url', 'VARCHAR(500) NULL');

	install_note('Bookings: a staff member can keep a meeting address for the bookings made through their meeting link.', 'work');

}

// A language's picture of a Design Canvas picture (11.0.231, includes/fn/
// picture_translation.php): one row per source file and language. state 0
// waiting, 1 drawn, 2 out of date; only a drawn row is shown to a visitor.
// picture_file_id is the language's picture, a files row of its own (0 until
// drawn); fit 1 marks a text that did not fit at the smallest size; doc_hash
// names the source document it was drawn from. idx_picture finds the row of
// a language's picture, idx_state the rows to draw per language. No backfill:
// no picture had a language's version before this step. Columns confirmed by
// the architect.
function upgrade_2026_11_0_file_translation() {

	install_create_table('file_translation', "CREATE TABLE file_translation (
		file_id         INT UNSIGNED NOT NULL DEFAULT 0,
		language        VARCHAR(10) CHARACTER SET ascii NOT NULL DEFAULT '',
		picture_file_id INT UNSIGNED NOT NULL DEFAULT 0,
		state           TINYINT UNSIGNED NOT NULL DEFAULT 0,
		fit             TINYINT UNSIGNED NOT NULL DEFAULT 0,
		doc_hash        CHAR(40) CHARACTER SET ascii NOT NULL DEFAULT '',
		created_at      INT UNSIGNED NOT NULL DEFAULT 0,
		drawn_at        INT UNSIGNED NOT NULL DEFAULT 0,
		drawn_by        INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (file_id, language),
		KEY idx_picture (picture_file_id),
		KEY idx_state (state, language)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Picture texts: the table for a picture\'s versions in the site\'s other languages is ready; nothing changes on the site until one is drawn.', 'work');

}

// whatsapp_inbox.read_user_id and read_at were created by an earlier form of
// 11.0.198 and never written or read; a read mark is added by the step that
// builds one. 11.0.198 no longer creates them; this step drops them from
// databases that ran the earlier form and does nothing where they are absent.
function upgrade_2026_11_0_whatsapp_inbox_read_drop() {

	install_drop_column('whatsapp_inbox', 'read_user_id');
	install_drop_column('whatsapp_inbox', 'read_at');

}

// Incoming e-mail pinned to a person's own main menu (Pin to main menu on
// the tab, includes/workspace/mail_menu.php), as My Notes is with
// notes_pinned: 0 is not pinned, so nobody's menu changes until they pin it.
// The person's ws_profiles row is made on the first pin when they have none.
function upgrade_2026_11_0_ws_mail_menu_pin() {

	if (!install_table_exists('ws_profiles')) {

		install_skipped('ws_profiles does not exist, skipped');

		return;

	}

	install_add_column('ws_profiles', 'mail_pinned', "TINYINT(1) NOT NULL DEFAULT 0");

	install_note('Communication: a person can pin Incoming e-mail to their own main menu.', 'work');

}

// The application that created a task (11.0.230, includes/workspace/tasks.php,
// ws_task_create()): an API key, an OAuth connection, a flow run one started,
// an assistant's proposal; 0 for a person. It only says who created the task,
// never who may read or change it; a deleted application's id stays and reads
// "Made by an application". idx_app serves the "Made by agents" filter, which
// the task lists combine with status, as idx_delegate and idx_department do.
// No backfill: earlier tasks do not know their application.
function upgrade_2026_11_0_ws_task_app() {

	if (!install_table_exists('ws_tasks')) {

		install_skipped('ws_tasks does not exist, skipped');

		return;

	}

	install_add_column('ws_tasks', 'app_id', "INT UNSIGNED NOT NULL DEFAULT 0 AFTER creator_id");
	install_add_index('ws_tasks', 'idx_app', "INDEX idx_app (app_id, status)");

	install_note(lang('Workspace: a task made by an application now says so. Earlier tasks read as made by a person.'));

}

// Voice and video calls in the Workspace (11.0.243, includes/workspace/
// calls.php). Sound and picture go from browser to browser; these tables
// hold only who is in a call and the browsers' connection messages.
// ws_calls: one call of a channel, who started it, voice or video, live or
// ended, start and end time; idx_channel_state finds a channel's live call,
// idx_state the live calls the clean-up looks at, idx_started_by the starts
// of the last minute. ws_call_members: one row per join, a person (user_id)
// or a guest (guest_id), with its join and leave time (0 while in the
// call). ws_call_signals: a connection message from one member to another
// (offer, answer, candidate) or a keep-alive (ping, to nobody), deleted when
// the call ends and after two minutes; idx_to is the addressee's read,
// idx_from the sender's count of the last minute. Tables approved by the
// owner; no backfill, as no call existed before this step.
function upgrade_2026_11_0_ws_calls() {

	install_create_table('ws_calls', "CREATE TABLE ws_calls (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		channel_id  INT UNSIGNED NOT NULL DEFAULT 0,
		started_by  INT UNSIGNED NOT NULL DEFAULT 0,
		kind        ENUM('voice','video') NOT NULL DEFAULT 'voice',
		state       ENUM('live','ended') NOT NULL DEFAULT 'live',
		started_at  INT UNSIGNED NOT NULL DEFAULT 0,
		ended_at    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_channel_state (channel_id, state),
		KEY idx_state (state),
		KEY idx_started_by (started_by, started_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('ws_call_members', "CREATE TABLE ws_call_members (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		call_id     INT UNSIGNED NOT NULL DEFAULT 0,
		user_id     INT UNSIGNED NOT NULL DEFAULT 0,
		guest_id    INT UNSIGNED NOT NULL DEFAULT 0,
		joined_at   INT UNSIGNED NOT NULL DEFAULT 0,
		left_at     INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_call (call_id, left_at),
		KEY idx_user (user_id),
		KEY idx_guest (guest_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('ws_call_signals', "CREATE TABLE ws_call_signals (
		id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		call_id         INT UNSIGNED NOT NULL DEFAULT 0,
		from_member_id  INT UNSIGNED NOT NULL DEFAULT 0,
		to_member_id    INT UNSIGNED NOT NULL DEFAULT 0,
		kind            VARCHAR(16) CHARACTER SET ascii NOT NULL DEFAULT '',
		body            TEXT NULL,
		created_at      INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_to (to_member_id, id),
		KEY idx_from (from_member_id, created_at),
		KEY idx_call (call_id, created_at),
		KEY idx_created (created_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: the tables for voice and video calls are ready; nothing changes on the site until calls are switched on.', 'work');

}

// A release bundle's preview shared by a prototype link (2026.11.0,
// 11.0.244; includes/fn/prototype_links.php, the Bundles screen's Share the
// preview). prototype_links.bundle_id is the bundle (page_bundle.id), 0 for
// a design's link, which stays as it was; idx_bundle gives a bundle's links
// on the Bundles screen and their revoke when the bundle is deleted. The
// table's own step (11.0.35) creates both on a database that has not run it.
function upgrade_2026_11_0_prototype_link_bundles() {

	if (!install_table_exists('prototype_links')) {

		return;

	}

	install_add_column('prototype_links', 'bundle_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('prototype_links', 'idx_bundle', "INDEX idx_bundle (bundle_id)");

}

// An application command's arguments (2026.11.0, 11.0.246;
// includes/workspace/app_commands.php). ws_app_commands.args keeps the
// definition the application registered, as a JSON list in the shape of the
// built-in commands' arguments (at most eight), so the composer offers values
// for them and workspace.app.command carries them by name. NULL is a command
// without a definition, which takes free text as before; existing rows stay
// NULL. A new install has the column from 11.0.87.
function upgrade_2026_11_0_ws_app_command_args() {

	install_add_column('ws_app_commands', 'args', "TEXT NULL");

	install_note('Workspace: an application\'s / command can name its arguments, offered in the channels like a built-in command\'s.', 'work');

}

// An application's answer to a / command, shown to the command's writer alone
// (2026.11.0, 11.0.252; includes/workspace/app_answers.php). The application
// answers with the signed answer_token workspace.app.command carried, at most
// three times; the row is read by ws_sync for the open channel only, deleted
// with its channel, application or account and swept after 24 hours. token
// holds the token's 32-character signature, which counts the answers.
function upgrade_2026_11_0_ws_app_answers() {

	install_create_table('ws_app_answers', "CREATE TABLE ws_app_answers (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		user_id     INT UNSIGNED NOT NULL DEFAULT 0,
		channel_id  INT UNSIGNED NOT NULL DEFAULT 0,
		app_id      INT UNSIGNED NOT NULL DEFAULT 0,
		command     VARCHAR(20) NOT NULL DEFAULT '',
		token       CHAR(32) CHARACTER SET ascii NOT NULL DEFAULT '',
		body        TEXT NULL,
		created_at  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_user_channel (user_id, channel_id, id),
		KEY idx_created (created_at),
		KEY idx_token (token)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: an application can answer a / command so that only the person who typed it sees the answer.', 'work');

}

// Event tickets (11.0.247, includes/fn/event_tickets.php): one event_tickets
// row per unit of a completed order line that gives tickets (a calendar
// event's reservation, or a product marked "Gives tickets"), and that mark
// on the product. A ticket keeps its order line and unit (unique, so a line
// is never ticketed twice), the product, the event and its date, the salt
// its code is drawn from under the tickets' own key and only the code's hash
// (unique, the door's lookup), and its state: valid, used (when, by whom)
// or void (when). products.gives_tickets is added in place where the server
// allows it, so a large catalogue is not copied. No backfill: orders
// completed before the switch is on have no tickets.
function upgrade_2026_11_0_event_tickets() {

	install_create_table('event_tickets', "CREATE TABLE event_tickets (
		id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
		order_id          INT UNSIGNED NOT NULL DEFAULT 0,
		order_item_id     INT UNSIGNED NOT NULL DEFAULT 0,
		unit              SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		product_id        INT UNSIGNED NOT NULL DEFAULT 0,
		calendar_event_id INT UNSIGNED NOT NULL DEFAULT 0,
		recurrence_number INT UNSIGNED NOT NULL DEFAULT 0,
		code_salt         CHAR(32) CHARACTER SET ascii NOT NULL DEFAULT '',
		code_hash         CHAR(64) CHARACTER SET ascii NOT NULL DEFAULT '',
		state             ENUM('valid','used','void') NOT NULL DEFAULT 'valid',
		used_at           INT UNSIGNED NOT NULL DEFAULT 0,
		used_by           INT UNSIGNED NOT NULL DEFAULT 0,
		voided_at         INT UNSIGNED NOT NULL DEFAULT 0,
		created_at        INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY idx_line_unit (order_item_id, unit),
		UNIQUE KEY idx_code (code_hash),
		KEY idx_order (order_id),
		KEY idx_event (calendar_event_id, recurrence_number, state),
		KEY idx_product (product_id, state)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	if (!install_add_columns_instant('products', array('gives_tickets' => "TINYINT UNSIGNED NOT NULL DEFAULT 0"))) {

		install_add_column('products', 'gives_tickets', "TINYINT UNSIGNED NOT NULL DEFAULT 0");

	}

	install_note('Event tickets: the table for tickets with a QR code is ready; nothing changes on the site until Tickets is switched on in Site Settings, Features.', 'work');

}

// The waiting list of a full event date (11.0.248, includes/fn/stock_notify.php):
// a request to be told when a place frees is a stock_notify row with the
// event and its date (recurrence_number, 0 for a single event or shared
// spots) beside product_id 0, so a product's notice never reads it and an
// event's never reads a product's. Both columns default to 0, which every
// existing row is: a product's request. The index is the sender's and the
// "already waiting" read: the date's waiting rows. stock_notify is small,
// so a plain ALTER is fine where an instant one is refused.
function upgrade_2026_11_0_event_waiting_list() {

	$columns = array(
		'calendar_event_id' => "INT UNSIGNED NOT NULL DEFAULT 0",
		'recurrence_number' => "INT UNSIGNED NOT NULL DEFAULT 0",
	);

	if (!install_add_columns_instant('stock_notify', $columns)) {

		foreach ($columns as $column => $definition) {

			install_add_column('stock_notify', $column, $definition);

		}

	}

	install_add_index('stock_notify', 'idx_event_sent', "INDEX idx_event_sent (calendar_event_id, recurrence_number, sent_at)");

}

// The daily stock record behind stock planning (2026.11.0, 11.0.249;
// includes/erp/stock_plan.php, erp_stock_plan_job.php). One row per tracked
// product and site day, written only when it sold or its stock was 0 at the
// night pass: the units sold and that stock, NULL when unknown (the 365 days
// filled from past sales). idx_day serves the nightly pruning of rows older
// than 400 days. The job is added to the general job's list here, so the
// history starts the first night after the upgrade.
function upgrade_2026_11_0_erp_stock_days() {

	install_create_table('erp_stock_days', "CREATE TABLE erp_stock_days (
		product_id  INT UNSIGNED NOT NULL,
		day         DATE NOT NULL,
		sold        INT UNSIGNED NOT NULL DEFAULT 0,
		stock       INT UNSIGNED NULL,
		PRIMARY KEY (product_id, day),
		KEY idx_day (day)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	if (install_column_exists('config', 'job_dispatch') && install_column_exists('config', 'job_dispatch_enabled')) {

		$row = db_item("SELECT job_dispatch_enabled, job_dispatch FROM config LIMIT 1");

		if (!empty($row) && ((int) $row['job_dispatch_enabled'] === 1)) {

			$list = array_values(array_filter(array_map('trim', explode(',', (string) $row['job_dispatch'])), 'strlen'));

			if (!in_array('erp_stock_plan_job', $list, true)) {
				$list[] = 'erp_stock_plan_job';
				db_q("UPDATE config SET job_dispatch = ?", array(implode(',', $list)));
			}

		}

	}

	install_note('Accounting: a daily stock record per product starts tonight, the ground of the coming stock plan.', 'work');

}

// Each order's costs and net profit (2026.11.0, 11.0.250;
// includes/erp/order_profit.php, erp_order_profit_job.php). erp_order_costs
// holds an order's cost rows: kind, amount in minor units, where the figure
// came from and its reference, unique per order, kind and reference so a
// rerun adds no row. erp_order_profit holds one row per order: revenue, the
// costs by kind, net, margin, state, the hash of the order figures it was
// built from and a mark to compute it again. erp_cost_rates holds the typed
// rates (percent plus fixed) per payment method, shipping method and
// marketplace account. The job joins the general job's list here, so the
// first orders are computed after the upgrade.
function upgrade_2026_11_0_erp_order_profit() {

	install_create_table('erp_order_costs', "CREATE TABLE erp_order_costs (
		id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		order_id    INT UNSIGNED NOT NULL DEFAULT 0,
		kind        ENUM('product','payment','marketplace','shipping','other') NOT NULL DEFAULT 'other',
		source      ENUM('invoice','average','bundle','gateway','marketplace','label','rate','estimate','supplier') NOT NULL DEFAULT 'rate',
		source_ref  VARCHAR(100) NOT NULL DEFAULT '',
		amount      BIGINT NOT NULL DEFAULT 0,
		created_at  INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_order_kind_ref (order_id, kind, source_ref)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('erp_order_profit', "CREATE TABLE erp_order_profit (
		order_id          INT UNSIGNED NOT NULL,
		order_date        INT UNSIGNED NOT NULL DEFAULT 0,
		channel           VARCHAR(48) NOT NULL DEFAULT 'web',
		revenue           BIGINT NOT NULL DEFAULT 0,
		cost_product      BIGINT NOT NULL DEFAULT 0,
		cost_payment      BIGINT NOT NULL DEFAULT 0,
		cost_marketplace  BIGINT NOT NULL DEFAULT 0,
		cost_shipping     BIGINT NOT NULL DEFAULT 0,
		cost_other        BIGINT NOT NULL DEFAULT 0,
		net               BIGINT NOT NULL DEFAULT 0,
		margin            DECIMAL(10,1) NULL DEFAULT NULL,
		state             ENUM('final','estimate','incomplete') NOT NULL DEFAULT 'incomplete',
		basis             CHAR(32) CHARACTER SET ascii NOT NULL DEFAULT '',
		stale             TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
		computed_at       INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (order_id),
		KEY idx_stale (stale),
		KEY idx_date (order_date),
		KEY idx_channel_date (channel, order_date),
		KEY idx_net (net)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('erp_cost_rates', "CREATE TABLE erp_cost_rates (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		kind        ENUM('payment','shipping','marketplace') NOT NULL DEFAULT 'payment',
		rate_key    VARCHAR(100) NOT NULL DEFAULT '',
		percent     DECIMAL(6,3) NOT NULL DEFAULT 0.000,
		fixed       BIGINT NOT NULL DEFAULT 0,
		updated_by  INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_kind_key (kind, rate_key)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	if (install_column_exists('config', 'job_dispatch') && install_column_exists('config', 'job_dispatch_enabled')) {

		$row = db_item("SELECT job_dispatch_enabled, job_dispatch FROM config LIMIT 1");

		if (!empty($row) && ((int) $row['job_dispatch_enabled'] === 1)) {

			$list = array_values(array_filter(array_map('trim', explode(',', (string) $row['job_dispatch'])), 'strlen'));

			if (!in_array('erp_order_profit_job', $list, true)) {
				$list[] = 'erp_order_profit_job';
				db_q("UPDATE config SET job_dispatch = ?", array(implode(',', $list)));
			}

		}

	}

	install_note(lang('Accounting: the costs and the net profit of each finished order are now worked out by the scheduled job.'));

}

// The stock plan (2026.11.0, 11.0.251; includes/erp/stock_plan.php). One row
// per tracked product, a cache the night pass rebuilds after the day's row:
// units a day over the last 56 in-stock days, last year's season factor, the
// supplier (latest purchase invoice, else order), the lead time and where it
// came from (measured, typed, none), days left, run-out and order-by days,
// the quantity to order, the state, the last sale and the bell's notice
// stamp, which the rebuild leaves alone. erp_accounts.lead_days is the lead
// time typed on a supplier's card, 0 when none is typed.
function upgrade_2026_11_0_erp_stock_plan() {

	install_create_table('erp_stock_plan', "CREATE TABLE erp_stock_plan (
		product_id    INT UNSIGNED NOT NULL,
		units_day     DECIMAL(10,3) NOT NULL DEFAULT 0.000,
		season        DECIMAL(4,2) NOT NULL DEFAULT 1.00,
		supplier_id   INT UNSIGNED NOT NULL DEFAULT 0,
		lead_days     SMALLINT UNSIGNED NULL,
		lead_source   ENUM('measured','typed','none') NOT NULL DEFAULT 'none',
		days_left     INT UNSIGNED NULL,
		runout_day    DATE NULL,
		order_by_day  DATE NULL,
		quantity      INT UNSIGNED NOT NULL DEFAULT 0,
		state         ENUM('runs_out','order_now','soon','fine','no_history') NOT NULL DEFAULT 'no_history',
		last_sale     DATE NULL,
		notice_at     INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (product_id),
		KEY idx_state (state),
		KEY idx_supplier (supplier_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_add_column('erp_accounts', 'lead_days', "SMALLINT UNSIGNED NOT NULL DEFAULT 0");

	install_note(lang('Accounting: a stock plan for each product is worked out every night. It gets better as the days are recorded.'));

}

// Units held for an order while its payment runs (2026.11.0, 11.0.253;
// includes/fn/stock_holds.php). One row per order, product and stock location
// (0 on a site without locations): the units and when the claim runs out,
// Unix time as the order tables keep it. A row is a claim for minutes, never
// a stock figure: products and product_stock are not touched. The unique key
// lets placing again replace a row; (product, location, expires_at) serves
// the read of a product's live holds, expires_at the general job's sweep.
function upgrade_2026_11_0_stock_holds() {

	install_create_table('stock_holds', "CREATE TABLE stock_holds (
		id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		order_id     INT UNSIGNED NOT NULL DEFAULT 0,
		product_id   INT UNSIGNED NOT NULL DEFAULT 0,
		location_id  INT UNSIGNED NOT NULL DEFAULT 0,
		quantity     INT UNSIGNED NOT NULL DEFAULT 0,
		expires_at   INT UNSIGNED NOT NULL DEFAULT 0,
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_order_product_location (order_id, product_id, location_id),
		KEY idx_product_location_expires (product_id, location_id, expires_at),
		KEY idx_expires (expires_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Checkout: units can be held for an order for a few minutes while its payment runs.', 'work');

}

// The ad services' events (2026.11.0, 11.0.254; includes/fn/ad_conversions.php):
// the send queue, the event log and the buyer's ids until the event is sent.
// One row per event and service. ids holds that service's browser and click
// ids, the address and the browser's name (NULL once sent or given up); no
// plain e-mail or phone is ever kept, the body is built at send time. status:
// 0 waits for the order, 1 due, 2 sent, 3 refused or given up. Rows older
// than 30 days are swept by the general job, whatever their status.
function upgrade_2026_11_0_ad_conversion_events() {

	install_create_table('ad_conversion_events', "CREATE TABLE ad_conversion_events (
		id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		service          VARCHAR(20) NOT NULL DEFAULT '',
		event            VARCHAR(30) NOT NULL DEFAULT '',
		order_id         INT UNSIGNED NOT NULL DEFAULT 0,
		event_id         VARCHAR(64) NOT NULL DEFAULT '',
		ids              TEXT NULL,
		detail           TEXT NULL,
		person           TINYINT NOT NULL DEFAULT 0,
		status           TINYINT NOT NULL DEFAULT 0,
		attempts         TINYINT UNSIGNED NOT NULL DEFAULT 0,
		next_attempt_at  INT UNSIGNED NOT NULL DEFAULT 0,
		last_status_code SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		last_error       VARCHAR(500) NOT NULL DEFAULT '',
		created_at       INT UNSIGNED NOT NULL DEFAULT 0,
		sent_at          INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_service_event (service, event_id),
		KEY idx_status_next (status, next_attempt_at),
		KEY idx_order (order_id),
		KEY idx_service_created (service, created_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Ad conversions: purchases can be queued for the ad services the shop connects.', 'work');

}

// Supplier feeds: the store pulls a supplier's XML, CSV or JSON list and keeps
// price and stock in step (includes/fn/supplier_feed.php). supplier_feeds holds
// one feed: the host shown, one encrypted blob with the address and the
// credentials, the mapping and price rules as JSON, and the running pull's
// cursor in state. supplier_feed_items holds one row per feed and supplier
// record with its buy price (minor units of its currency, net of VAT) and the
// product it matched. supplier_feed_runs logs each pull. No products column.
function upgrade_2026_11_0_supplier_feeds() {

	install_create_table('supplier_feeds', "CREATE TABLE supplier_feeds (
		id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
		name            VARCHAR(150) NOT NULL DEFAULT '',
		host            VARCHAR(255) NOT NULL DEFAULT '',
		secret          TEXT NULL,
		allow_http      TINYINT(1) NOT NULL DEFAULT 0,
		format          VARCHAR(10) NOT NULL DEFAULT '',
		interval_hours  TINYINT UNSIGNED NOT NULL DEFAULT 1,
		currency        VARCHAR(3) NOT NULL DEFAULT '',
		vat_included    TINYINT(1) NOT NULL DEFAULT 0,
		erp_account_id  INT UNSIGNED NOT NULL DEFAULT 0,
		mapping         TEXT NULL,
		rules           TEXT NULL,
		state           TEXT NULL,
		status          TINYINT UNSIGNED NOT NULL DEFAULT 0,
		pause_reason    VARCHAR(500) NOT NULL DEFAULT '',
		next_run_at     INT UNSIGNED NOT NULL DEFAULT 0,
		last_run_at     INT UNSIGNED NOT NULL DEFAULT 0,
		created_at      INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at      INT UNSIGNED NOT NULL DEFAULT 0,
		created_by      INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_status_next_run (status, next_run_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('supplier_feed_items', "CREATE TABLE supplier_feed_items (
		id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		feed_id         INT UNSIGNED NOT NULL DEFAULT 0,
		supplier_key    VARCHAR(100) NOT NULL DEFAULT '',
		product_id      INT UNSIGNED NOT NULL DEFAULT 0,
		barcode         VARCHAR(50) NOT NULL DEFAULT '',
		buy_price       INT UNSIGNED NOT NULL DEFAULT 0,
		currency        VARCHAR(3) NOT NULL DEFAULT '',
		held_price      INT UNSIGNED NOT NULL DEFAULT 0,
		stock           INT NOT NULL DEFAULT 0,
		follow_price    TINYINT(1) NOT NULL DEFAULT 1,
		closed_by_feed  TINYINT(1) NOT NULL DEFAULT 0,
		active          TINYINT(1) NOT NULL DEFAULT 0,
		dismissed       TINYINT(1) NOT NULL DEFAULT 0,
		seen_at         INT UNSIGNED NOT NULL DEFAULT 0,
		changed_at      INT UNSIGNED NOT NULL DEFAULT 0,
		created_at      INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_feed_supplier_key (feed_id, supplier_key),
		KEY idx_product (product_id),
		KEY idx_barcode (barcode),
		KEY idx_feed_seen (feed_id, seen_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('supplier_feed_runs', "CREATE TABLE supplier_feed_runs (
		id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		feed_id         INT UNSIGNED NOT NULL DEFAULT 0,
		kind            TINYINT UNSIGNED NOT NULL DEFAULT 0,
		status          TINYINT UNSIGNED NOT NULL DEFAULT 0,
		started_at      INT UNSIGNED NOT NULL DEFAULT 0,
		ended_at        INT UNSIGNED NOT NULL DEFAULT 0,
		records         INT UNSIGNED NOT NULL DEFAULT 0,
		added           INT UNSIGNED NOT NULL DEFAULT 0,
		changed         INT UNSIGNED NOT NULL DEFAULT 0,
		closed          INT UNSIGNED NOT NULL DEFAULT 0,
		reopened        INT UNSIGNED NOT NULL DEFAULT 0,
		held            INT UNSIGNED NOT NULL DEFAULT 0,
		failed          INT UNSIGNED NOT NULL DEFAULT 0,
		detail          MEDIUMTEXT NULL,
		PRIMARY KEY (id),
		KEY idx_feed_started (feed_id, started_at),
		KEY idx_started (started_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Products: supplier feeds can be kept, ready for price and stock to follow a supplier\'s list.', 'work');

}

// The marketplace repricer's tables (2026.11.0, 11.0.256;
// includes/fn/marketplace_pricing.php). A listing is the pair (account_id,
// product_id), the unique key of marketplace_product_map, so a product
// mapped again keeps its state. Money is integer minor units, 0 for none;
// percents are hundredths of a percent; times are Unix seconds.
//
// marketplace_price_rules: one row per account and scope (0 the account,
// 1 a category by product_groups.id in scope_id, 2 a brand by products.brand
// in scope_key, which has no id). robot, step, min_margin and grow_cap are
// read on the account's row only. No row sends the shop's price as before.
//
// marketplace_price_state: one row per listing: the strategy, a price and a
// floor typed for it, the last buybox read, the robot's last price and when
// a buybox was lost.
//
// marketplace_price_log: one row per price the robot or a rule set, sent or
// only logged (try first); kept 90 days.
function upgrade_2026_11_0_marketplace_pricing() {

	// step_unit: 0 the step is an amount in minor units, 1 hundredths of a
	// percent.
	install_create_table('marketplace_price_rules', "CREATE TABLE marketplace_price_rules (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		account_id  INT UNSIGNED NOT NULL DEFAULT 0,
		scope       TINYINT UNSIGNED NOT NULL DEFAULT 0,
		scope_id    INT UNSIGNED NOT NULL DEFAULT 0,
		scope_key   VARCHAR(100) NOT NULL DEFAULT '',
		percent     INT NOT NULL DEFAULT 0,
		fixed       INT NOT NULL DEFAULT 0,
		rounding    VARCHAR(10) NOT NULL DEFAULT 'none',
		robot       TINYINT UNSIGNED NOT NULL DEFAULT 0,
		step        INT UNSIGNED NOT NULL DEFAULT 100,
		min_margin  INT UNSIGNED NOT NULL DEFAULT 1000,
		grow_cap    INT UNSIGNED NOT NULL DEFAULT 1000,
		updated_at  INT UNSIGNED NOT NULL DEFAULT 0,
		updated_by  INT UNSIGNED NOT NULL DEFAULT 0,
		step_unit   TINYINT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_account_scope (account_id, scope, scope_id, scope_key)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('marketplace_price_state', "CREATE TABLE marketplace_price_state (
		account_id    INT UNSIGNED NOT NULL DEFAULT 0,
		product_id    INT UNSIGNED NOT NULL DEFAULT 0,
		strategy      TINYINT UNSIGNED NOT NULL DEFAULT 0,
		own_price     INT UNSIGNED NOT NULL DEFAULT 0,
		own_floor     INT UNSIGNED NOT NULL DEFAULT 0,
		buybox_price  INT UNSIGNED NOT NULL DEFAULT 0,
		buybox_ours   TINYINT UNSIGNED NOT NULL DEFAULT 0,
		buybox_at     INT UNSIGNED NOT NULL DEFAULT 0,
		robot_price   INT UNSIGNED NOT NULL DEFAULT 0,
		lost_price    INT UNSIGNED NOT NULL DEFAULT 0,
		lost_at       INT UNSIGNED NOT NULL DEFAULT 0,
		state         TINYINT UNSIGNED NOT NULL DEFAULT 0,
		changed_at    INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (account_id, product_id),
		KEY idx_account_buybox (account_id, buybox_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('marketplace_price_log', "CREATE TABLE marketplace_price_log (
		id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		account_id    INT UNSIGNED NOT NULL DEFAULT 0,
		product_id    INT UNSIGNED NOT NULL DEFAULT 0,
		old_price     INT UNSIGNED NOT NULL DEFAULT 0,
		new_price     INT UNSIGNED NOT NULL DEFAULT 0,
		floor         INT UNSIGNED NOT NULL DEFAULT 0,
		buybox_price  INT UNSIGNED NOT NULL DEFAULT 0,
		currency      VARCHAR(3) NOT NULL DEFAULT '',
		reason        VARCHAR(20) NOT NULL DEFAULT '',
		sent          TINYINT UNSIGNED NOT NULL DEFAULT 0,
		at            INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_listing_at (account_id, product_id, at),
		KEY idx_account_at (account_id, at),
		KEY idx_at (at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Marketplaces: an account can sell at its own prices by rules, never under a profit floor.', 'work');

}

// The unit of a marketplace account's repricing step (2026.11.0, 11.0.261;
// includes/fn/marketplace_pricing.php): 0 the step is an amount in minor
// units, 1 hundredths of a percent of the price it moves from. Read on the
// account's row only; every row stored so far is an amount.
function upgrade_2026_11_0_marketplace_step_unit() {

	install_add_column('marketplace_price_rules', 'step_unit', "TINYINT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Marketplaces: the repricing step can be an amount or a percent.', 'work');

}

// The application that changed a Workspace note (2026.11.0, 11.0.257;
// includes/workspace/notes.php).
//
// Every application key acts for a person, so updated_by alone named that
// person for every agent that wrote in a note. ws_notes.updated_app_id keeps
// the application whose key made the last save, ws_note_versions.app_id the
// one that saved each kept state; 0 means a person saved, which is what every
// existing row becomes.
function upgrade_2026_11_0_ws_note_app() {

	install_add_column('ws_notes', 'updated_app_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('ws_note_versions', 'app_id', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Workspace: a note changed by an application, such as an AI agent, now names that application instead of the person its key belongs to.', 'work');

}

// The application review desk (2026.11.0, 11.0.258; includes/fn/application_review.php).
//
// A form becomes an application programme: application_programs holds the
// period, the rounds with their criteria and weights, the eligibility rules,
// the blind fields and the decision texts (JSON in TEXT). Reviewers belong
// to a programme (application_reviewers): a panel user by user_id, an
// outside juror by name and e-mail with only the hash of their link. Each
// submission in a programme is one application_entries row with its
// eligibility, combined score, decision and the hash of its correction link;
// application_reviews holds one reviewer's scores of one entry in one round.
// Scores are stored times 100. No column is added to forms or user.
function upgrade_2026_11_0_application_review() {

	install_create_table('application_programs', "CREATE TABLE application_programs (
		id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
		page_id              INT UNSIGNED NOT NULL DEFAULT 0,
		name                 VARCHAR(150) NOT NULL DEFAULT '',
		status               TINYINT UNSIGNED NOT NULL DEFAULT 0,
		opens_at             INT UNSIGNED NOT NULL DEFAULT 0,
		closes_at            INT UNSIGNED NOT NULL DEFAULT 0,
		category_field_id    INT UNSIGNED NOT NULL DEFAULT 0,
		reviewers_per_entry  TINYINT UNSIGNED NOT NULL DEFAULT 2,
		round                TINYINT UNSIGNED NOT NULL DEFAULT 1,
		blind                TINYINT UNSIGNED NOT NULL DEFAULT 0,
		waitlist_auto        TINYINT UNSIGNED NOT NULL DEFAULT 0,
		rounds               TEXT NULL,
		eligibility          TEXT NULL,
		blind_fields         TEXT NULL,
		texts                TEXT NULL,
		created_by           INT UNSIGNED NOT NULL DEFAULT 0,
		created_at           INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at           INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_page_status (page_id, status)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('application_reviewers', "CREATE TABLE application_reviewers (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		program_id    INT UNSIGNED NOT NULL DEFAULT 0,
		user_id       INT UNSIGNED NOT NULL DEFAULT 0,
		name          VARCHAR(150) NOT NULL DEFAULT '',
		email         VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
		token_hash    CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
		categories    TEXT NULL,
		revoked_at    INT UNSIGNED NOT NULL DEFAULT 0,
		last_seen_at  INT UNSIGNED NOT NULL DEFAULT 0,
		created_at    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_program_person (program_id, user_id, email),
		UNIQUE KEY uniq_token_hash (token_hash),
		KEY idx_user (user_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('application_entries', "CREATE TABLE application_entries (
		id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
		program_id        INT UNSIGNED NOT NULL DEFAULT 0,
		form_id           INT UNSIGNED NOT NULL DEFAULT 0,
		category          VARCHAR(100) NOT NULL DEFAULT '',
		round             TINYINT UNSIGNED NOT NULL DEFAULT 1,
		eligible          TINYINT UNSIGNED NOT NULL DEFAULT 0,
		eligibility_note  TEXT NULL,
		score_raw         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		score_adjusted    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		spread            SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		consensus         TINYINT UNSIGNED NOT NULL DEFAULT 0,
		shortlisted       TINYINT UNSIGNED NOT NULL DEFAULT 0,
		decision          TINYINT UNSIGNED NOT NULL DEFAULT 0,
		decided_at        INT UNSIGNED NOT NULL DEFAULT 0,
		decided_by        INT UNSIGNED NOT NULL DEFAULT 0,
		mailed_at         INT UNSIGNED NOT NULL DEFAULT 0,
		fix_token_hash    CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
		fix_fields        TEXT NULL,
		created_at        INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at        INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_form (form_id),
		UNIQUE KEY uniq_fix_token_hash (fix_token_hash),
		KEY idx_program_round_category (program_id, round, category),
		KEY idx_program_decision (program_id, decision)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('application_reviews', "CREATE TABLE application_reviews (
		id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
		program_id       INT UNSIGNED NOT NULL DEFAULT 0,
		entry_id         INT UNSIGNED NOT NULL DEFAULT 0,
		reviewer_id      INT UNSIGNED NOT NULL DEFAULT 0,
		round            TINYINT UNSIGNED NOT NULL DEFAULT 1,
		status           TINYINT UNSIGNED NOT NULL DEFAULT 0,
		scores           TEXT NULL,
		total            SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		conflict_reason  VARCHAR(500) NOT NULL DEFAULT '',
		assigned_at      INT UNSIGNED NOT NULL DEFAULT 0,
		submitted_at     INT UNSIGNED NOT NULL DEFAULT 0,
		reminded_at      INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_entry_reviewer_round (entry_id, reviewer_id, round),
		KEY idx_reviewer_status (reviewer_id, status),
		KEY idx_program_round_status (program_id, round, status)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Forms: the tables of the application review desk (programmes, reviewers, entries and reviews) were added; nothing changes until a form is made a programme.', 'work');

}

// The problems found on a parcel (2026.11.0, 11.0.259; includes/fn/
// delivery_tower_passes.php): one row per problem a parcel shows over time,
// read by the delivery problem desk. kind: 1 stuck, 2 not handed over,
// 3 delivery problem, 4 returned. closed_at is 0 while the problem is open;
// the unique (shipment_id, kind, closed_at) key refuses a second open row of
// one kind on a parcel, so the hourly pass writes with INSERT IGNORE and can
// run again. close_reason: 0 open, 1 settled by a later status, 2 sent again,
// 3 refunded, 4 found, 5 other; closed_by is the user, 0 when a status closed
// it. No name or address: the desk reads them from the order, and deleting
// the order removes its rows. No column is added to shipping_tracking_numbers.
function upgrade_2026_11_0_shipment_problems() {

	install_create_table('shipment_problems', "CREATE TABLE shipment_problems (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		shipment_id   INT UNSIGNED NOT NULL DEFAULT 0,
		order_id      INT UNSIGNED NOT NULL DEFAULT 0,
		ship_to_id    INT UNSIGNED NOT NULL DEFAULT 0,
		kind          TINYINT UNSIGNED NOT NULL DEFAULT 0,
		found_at      INT UNSIGNED NOT NULL DEFAULT 0,
		assigned_to   INT UNSIGNED NOT NULL DEFAULT 0,
		note          VARCHAR(500) NOT NULL DEFAULT '',
		closed_at     INT UNSIGNED NOT NULL DEFAULT 0,
		closed_by     INT UNSIGNED NOT NULL DEFAULT 0,
		close_reason  TINYINT UNSIGNED NOT NULL DEFAULT 0,
		updated_at    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_shipment_kind_closed (shipment_id, kind, closed_at),
		KEY idx_closed_kind (closed_at, kind),
		KEY idx_order (order_id),
		KEY idx_found (found_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('Parcels that are late, lost on the way or returned are now found every hour and listed as delivery problems.'));

}

// The Privacy centre's request box (2026.11.0, 11.0.260;
// includes/fn/privacy_requests.php).
//
// privacy_requests: one row per request a person makes about their personal
// data (information, correction, erasure, objection, other), from My
// Account, the public form or typed in by staff. The 30 days run from
// received_at, the moment the address is proven; a row never proven is not
// in the box and is swept after 7 days. A request's steps are audit_log
// lines (entity_type = 'privacy_request'), not columns.
function upgrade_2026_11_0_privacy_requests() {

	install_create_table('privacy_requests', "CREATE TABLE privacy_requests (
		id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
		kind              VARCHAR(16) NOT NULL DEFAULT '',
		status            VARCHAR(16) NOT NULL DEFAULT '',
		source            VARCHAR(16) NOT NULL DEFAULT '',
		result            VARCHAR(16) NOT NULL DEFAULT '',
		contact_id        INT UNSIGNED NOT NULL DEFAULT 0,
		user_id           INT UNSIGNED NOT NULL DEFAULT 0,
		assigned_user_id  INT UNSIGNED NOT NULL DEFAULT 0,
		created_by        INT UNSIGNED NOT NULL DEFAULT 0,
		email             VARCHAR(100) NOT NULL DEFAULT '',
		name              VARCHAR(100) NOT NULL DEFAULT '',
		message           TEXT NULL,
		answer            MEDIUMTEXT NULL,
		verified_at       INT UNSIGNED NOT NULL DEFAULT 0,
		received_at       INT UNSIGNED NOT NULL DEFAULT 0,
		due_at            INT UNSIGNED NOT NULL DEFAULT 0,
		closed_at         INT UNSIGNED NOT NULL DEFAULT 0,
		reminded          TINYINT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_status_due (status, due_at),
		KEY idx_contact (contact_id),
		KEY idx_email (email)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Privacy centre: requests about personal data are kept with their 30 days and their answer.', 'work');

}

// Satisfaction surveys (2026.11.0, 11.0.263; includes/fn/feedback.php).
//
// feedback_surveys holds a survey's settings: its kind (1 NPS, 2 CSAT,
// 3 effort), the touchpoint key that sends it, the filter, delay, channel and
// texts as JSON, the people who follow a low score up; a new survey is off
// (enabled 0) and one with answers is archived, never deleted.
// feedback_responses is one row per sent survey: whom it went to (contact,
// the SHA-1 of the folded address or number, the recipient), the record and
// staff member it is about, its state and times, the hash of its answer
// link, the score with its band, the comment and extra answers, "Don't ask
// me again" (stopped) and the follow-up. token_hash is NULL until the link
// is made (the token signs the row id, so it is written after the insert)
// and is unique. No column is added to an existing table.
function upgrade_2026_11_0_feedback_surveys() {

	install_create_table('feedback_surveys', "CREATE TABLE feedback_surveys (
		id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
		name                VARCHAR(150) NOT NULL DEFAULT '',
		kind                TINYINT UNSIGNED NOT NULL DEFAULT 1,
		touchpoint          VARCHAR(30) NOT NULL DEFAULT '',
		filter              TEXT NULL,
		delay_minutes       INT UNSIGNED NOT NULL DEFAULT 0,
		channel             VARCHAR(10) NOT NULL DEFAULT '',
		purpose             TINYINT UNSIGNED NOT NULL DEFAULT 0,
		fallback_user_id    INT UNSIGNED NOT NULL DEFAULT 0,
		escalation_user_id  INT UNSIGNED NOT NULL DEFAULT 0,
		ws_channel_id       INT UNSIGNED NOT NULL DEFAULT 0,
		review_invite       TINYINT UNSIGNED NOT NULL DEFAULT 0,
		texts               TEXT NULL,
		enabled             TINYINT UNSIGNED NOT NULL DEFAULT 0,
		archived_at         INT UNSIGNED NOT NULL DEFAULT 0,
		last_periodic_at    INT UNSIGNED NOT NULL DEFAULT 0,
		created_by          INT UNSIGNED NOT NULL DEFAULT 0,
		created_at          INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at          INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_enabled_touchpoint (enabled, touchpoint)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('feedback_responses', "CREATE TABLE feedback_responses (
		id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
		survey_id      INT UNSIGNED NOT NULL DEFAULT 0,
		contact_id     INT UNSIGNED NOT NULL DEFAULT 0,
		person_hash    CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		recipient      VARCHAR(190) NOT NULL DEFAULT '',
		record_type    VARCHAR(20) NOT NULL DEFAULT '',
		record_id      INT UNSIGNED NOT NULL DEFAULT 0,
		subject_id     INT UNSIGNED NOT NULL DEFAULT 0,
		staff_user_id  INT UNSIGNED NOT NULL DEFAULT 0,
		channel        VARCHAR(10) NOT NULL DEFAULT '',
		status         TINYINT UNSIGNED NOT NULL DEFAULT 0,
		due_at         INT UNSIGNED NOT NULL DEFAULT 0,
		sent_at        INT UNSIGNED NOT NULL DEFAULT 0,
		reminded_at    INT UNSIGNED NOT NULL DEFAULT 0,
		answered_at    INT UNSIGNED NOT NULL DEFAULT 0,
		token_hash     CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
		score          TINYINT UNSIGNED NOT NULL DEFAULT 0,
		band           TINYINT UNSIGNED NOT NULL DEFAULT 0,
		comment        TEXT NULL,
		answers        TEXT NULL,
		stopped        TINYINT UNSIGNED NOT NULL DEFAULT 0,
		owner_user_id  INT UNSIGNED NOT NULL DEFAULT 0,
		task_id        INT UNSIGNED NOT NULL DEFAULT 0,
		escalated_at   INT UNSIGNED NOT NULL DEFAULT 0,
		outcome        TINYINT UNSIGNED NOT NULL DEFAULT 0,
		created_at     INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_token_hash (token_hash),
		KEY idx_person_created (person_hash, created_at),
		KEY idx_status_due (status, due_at),
		KEY idx_survey_answered (survey_id, answered_at),
		KEY idx_record (record_type, record_id),
		KEY idx_contact (contact_id),
		KEY idx_staff_answered (staff_user_id, answered_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Communication: the tables of satisfaction surveys (surveys and their answers) were added; nothing is sent until a survey is made and switched on.', 'work');

}

// Pick and pack (11.0.264; includes/fn/pick_pack.php). A shelf address per
// product and stock location, pick waves and the addresses in each, and one
// pack row per address (orders' ship_to_id) with its scan counts. None of the
// four holds customer data; an order's deletion removes its wave and pack
// rows (delete_order()), a product's deletion its shelf addresses
// (pg_pb_delete_product()). The "Packing only" right is a column of its own,
// read for role 3 only (roles 0-2 and the orders right hold the screens).
function upgrade_2026_11_0_pick_pack() {

	install_create_table('product_bins', "CREATE TABLE product_bins (
		product_id   INT UNSIGNED NOT NULL DEFAULT 0,
		location_id  INT UNSIGNED NOT NULL DEFAULT 0,
		bin          VARCHAR(40) NOT NULL DEFAULT '',
		updated_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (product_id, location_id),
		KEY idx_location_bin (location_id, bin)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('pick_waves', "CREATE TABLE pick_waves (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		name         VARCHAR(100) NOT NULL DEFAULT '',
		location_id  INT UNSIGNED NOT NULL DEFAULT 0,
		status       TINYINT UNSIGNED NOT NULL DEFAULT 0,
		single_item  TINYINT UNSIGNED NOT NULL DEFAULT 0,
		rule         TEXT NULL,
		picked       TEXT NULL,
		created_by   INT UNSIGNED NOT NULL DEFAULT 0,
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		closed_at    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_status_created (status, created_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('pick_wave_orders', "CREATE TABLE pick_wave_orders (
		wave_id      INT UNSIGNED NOT NULL DEFAULT 0,
		ship_to_id   INT UNSIGNED NOT NULL DEFAULT 0,
		order_id     INT UNSIGNED NOT NULL DEFAULT 0,
		ship_by      INT UNSIGNED NOT NULL DEFAULT 0,
		removed_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (wave_id, ship_to_id),
		KEY idx_ship_to (ship_to_id),
		KEY idx_order (order_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('order_packs', "CREATE TABLE order_packs (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		order_id     INT UNSIGNED NOT NULL DEFAULT 0,
		ship_to_id   INT UNSIGNED NOT NULL DEFAULT 0,
		parcel_no    SMALLINT UNSIGNED NOT NULL DEFAULT 1,
		wave_id      INT UNSIGNED NOT NULL DEFAULT 0,
		location_id  INT UNSIGNED NOT NULL DEFAULT 0,
		status       TINYINT UNSIGNED NOT NULL DEFAULT 0,
		packer_id    INT UNSIGNED NOT NULL DEFAULT 0,
		started_at   INT UNSIGNED NOT NULL DEFAULT 0,
		packed_at    INT UNSIGNED NOT NULL DEFAULT 0,
		short_at     INT UNSIGNED NOT NULL DEFAULT 0,
		units        INT UNSIGNED NOT NULL DEFAULT 0,
		scanned      INT UNSIGNED NOT NULL DEFAULT 0,
		refused      INT UNSIGNED NOT NULL DEFAULT 0,
		scan_lines   TEXT NULL,
		missing      TEXT NULL,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_ship_to_parcel (ship_to_id, parcel_no),
		KEY idx_order (order_id),
		KEY idx_status_packed (status, packed_at),
		KEY idx_packer_packed (packer_id, packed_at),
		KEY idx_wave (wave_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	if (install_table_exists('user')) {
		install_add_column('user', 'manage_packing', "TINYINT UNSIGNED NOT NULL DEFAULT 0");
	} else {
		install_skipped('user does not exist, skipped');
	}

	install_note('Orders: the tables for shelf addresses, pick waves and packs, and the "Packing only" user right, were added; nothing changes until they are used.', 'work');

}

// Customer rhythm (2026.11.0, 11.0.262; includes/fn/customer_rhythm_pass.php).
//
// One row per customer, keyed by the Customers Report's customer key
// (pg_customer_value_key(): a hash of the billing e-mail, else c<contact>),
// written by the nightly pass in the general job. The row keeps the own
// interval and the stage as fixed at the last order, so a stage only moves
// forward between orders and each move is seen once. stage: 0 none,
// 1 Regular, 2 Due, 3 Late, 4 Slipping away, 5 Lost, 6 Won back. Amounts are
// minor units of the base currency; chance is a per cent. No name, e-mail or
// address; a marketplace buyer gets no row. No column is added to an
// existing table.
function upgrade_2026_11_0_customer_rhythm() {

	install_create_table('customer_rhythm', "CREATE TABLE customer_rhythm (
		id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
		customer_key        VARCHAR(24) CHARACTER SET ascii NOT NULL DEFAULT '',
		contact_id          INT UNSIGNED NOT NULL DEFAULT 0,
		orders              INT UNSIGNED NOT NULL DEFAULT 0,
		first_order_at      INT UNSIGNED NOT NULL DEFAULT 0,
		last_order_at       INT UNSIGNED NOT NULL DEFAULT 0,
		last_order_id       INT UNSIGNED NOT NULL DEFAULT 0,
		interval_days       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		avg_order           INT UNSIGNED NOT NULL DEFAULT 0,
		stage               TINYINT UNSIGNED NOT NULL DEFAULT 0,
		stage_before        TINYINT UNSIGNED NOT NULL DEFAULT 0,
		stage_at            INT UNSIGNED NOT NULL DEFAULT 0,
		chance              TINYINT UNSIGNED NOT NULL DEFAULT 0,
		expected_value      BIGINT UNSIGNED NOT NULL DEFAULT 0,
		next_due_at         INT UNSIGNED NOT NULL DEFAULT 0,
		reminded_at         INT UNSIGNED NOT NULL DEFAULT 0,
		held_back           TINYINT UNSIGNED NOT NULL DEFAULT 0,
		came_back_order_id  INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at          INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_customer_key (customer_key),
		KEY idx_contact (contact_id),
		KEY idx_stage_at (stage, stage_at),
		KEY idx_next_due (next_due_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Orders: a table for each customer\'s own order rhythm was added; the general job fills it every night.', 'work');

}

// 11.0.265 - The visitor journey's own store (owner, poll 194): a browser
// that said yes to the cookie notice's marketing category (lead_browsers,
// keyed by the sha256 of its cookie's random key), that browser's visits
// (lead_visits, their own copy since visitors is trimmed by month), the
// journey's own rows (contact_journey) and one score row per contact
// (contact_scores). No column on visitors or contacts; no IP, user agent or
// form content in any of the four.
function upgrade_2026_11_0_lead_journey() {

	install_create_table('lead_browsers', "CREATE TABLE lead_browsers (
		id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		key_hash      CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		contact_id    INT UNSIGNED NOT NULL DEFAULT 0,
		consent_at    INT UNSIGNED NOT NULL DEFAULT 0,
		tied_at       INT UNSIGNED NOT NULL DEFAULT 0,
		last_seen_at  INT UNSIGNED NOT NULL DEFAULT 0,
		created_at    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_key_hash (key_hash),
		KEY idx_contact (contact_id),
		KEY idx_last_seen (last_seen_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('lead_visits', "CREATE TABLE lead_visits (
		id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		browser_id     BIGINT UNSIGNED NOT NULL DEFAULT 0,
		contact_id     INT UNSIGNED NOT NULL DEFAULT 0,
		visitor_id     BIGINT UNSIGNED NOT NULL DEFAULT 0,
		started_at     INT UNSIGNED NOT NULL DEFAULT 0,
		channel        VARCHAR(20) NOT NULL DEFAULT '',
		campaign       VARCHAR(100) NOT NULL DEFAULT '',
		referrer_host  VARCHAR(150) NOT NULL DEFAULT '',
		landing_page   VARCHAR(255) NOT NULL DEFAULT '',
		pages          TEXT NULL,
		PRIMARY KEY (id),
		KEY idx_browser_started (browser_id, started_at),
		KEY idx_contact_started (contact_id, started_at),
		KEY idx_started (started_at),
		KEY idx_visitor (visitor_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('contact_journey', "CREATE TABLE contact_journey (
		id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		contact_id      INT UNSIGNED NOT NULL DEFAULT 0,
		kind            TINYINT UNSIGNED NOT NULL DEFAULT 0,
		at              INT UNSIGNED NOT NULL DEFAULT 0,
		visit_id        BIGINT UNSIGNED NOT NULL DEFAULT 0,
		ref_id          INT UNSIGNED NOT NULL DEFAULT 0,
		detail          VARCHAR(255) NOT NULL DEFAULT '',
		first_visit_id  BIGINT UNSIGNED NOT NULL DEFAULT 0,
		last_visit_id   BIGINT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_contact_at (contact_id, at),
		KEY idx_kind_at (kind, at),
		KEY idx_at (at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('contact_scores', "CREATE TABLE contact_scores (
		contact_id     INT UNSIGNED NOT NULL DEFAULT 0,
		interest       TINYINT UNSIGNED NOT NULL DEFAULT 0,
		fit            TINYINT UNSIGNED NOT NULL DEFAULT 0,
		reasons        TEXT NULL,
		topics         TEXT NULL,
		points         TEXT NULL,
		hot            TINYINT UNSIGNED NOT NULL DEFAULT 0,
		hot_at         INT UNSIGNED NOT NULL DEFAULT 0,
		returned_at    INT UNSIGNED NOT NULL DEFAULT 0,
		last_visit_at  INT UNSIGNED NOT NULL DEFAULT 0,
		touched_at     INT UNSIGNED NOT NULL DEFAULT 0,
		scored_at      INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (contact_id),
		KEY idx_hot_interest (hot, interest),
		KEY idx_touched (touched_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Contacts: the visitor journey tables were added; nothing is recorded until a visitor allows marketing cookies.', 'work');

}

// 11.0.266 - The walk-in queue (owner, poll 206; includes/fn/walk_in_queue.php
// and walk_in_queue_store.php). waiting_places is a queue place: its
// services (each with its key, name, letter and starting minutes), hours and
// dated exceptions in the bookings' shapes, and its settings (daily cap,
// closed text, ways to take a number, notices, order rules, staff, keep
// period) as JSON. waiting_desks is a desk of a place: the service keys it
// serves and who has it open. waiting_tickets is one taken number: the
// service's key and letter, the day (YYYYMMDD in the site's zone) and the
// day's count, its state, the desk and staff member that called it, a
// booking's id and time (0 for a walk-in), the times, and the person's name,
// phone (as pg_sms_number() gives it) and e-mail, which the general job
// clears after the place's keep period (cleared_at); the figures stay.
// token_hash is the sha256 of the person's page link (pg_waiting_ticket_token());
// the link carries the number's id and the hash is only compared, so no index.
// No column is added to an existing table.
function upgrade_2026_11_0_walk_in_queue() {

	install_create_table('waiting_places', "CREATE TABLE waiting_places (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		name        VARCHAR(150) NOT NULL DEFAULT '',
		address     VARCHAR(255) NOT NULL DEFAULT '',
		status      VARCHAR(10) CHARACTER SET ascii NOT NULL DEFAULT 'closed',
		services    TEXT NULL,
		hours       TEXT NULL,
		exceptions  TEXT NULL,
		settings    TEXT NULL,
		created_by  INT UNSIGNED NOT NULL DEFAULT 0,
		created_at  INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('waiting_desks', "CREATE TABLE waiting_desks (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		place_id    INT UNSIGNED NOT NULL DEFAULT 0,
		name        VARCHAR(100) NOT NULL DEFAULT '',
		services    TEXT NULL,
		state       VARCHAR(10) CHARACTER SET ascii NOT NULL DEFAULT 'closed',
		user_id     INT UNSIGNED NOT NULL DEFAULT 0,
		opened_at   INT UNSIGNED NOT NULL DEFAULT 0,
		created_at  INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_place (place_id),
		KEY idx_user (user_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('waiting_tickets', "CREATE TABLE waiting_tickets (
		id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
		place_id       INT UNSIGNED NOT NULL DEFAULT 0,
		service        VARCHAR(20) CHARACTER SET ascii NOT NULL DEFAULT '',
		letter         CHAR(1) CHARACTER SET ascii NOT NULL DEFAULT '',
		day            INT UNSIGNED NOT NULL DEFAULT 0,
		number         INT UNSIGNED NOT NULL DEFAULT 0,
		state          VARCHAR(10) CHARACTER SET ascii NOT NULL DEFAULT 'waiting',
		source         VARCHAR(10) CHARACTER SET ascii NOT NULL DEFAULT '',
		priority       VARCHAR(30) NOT NULL DEFAULT '',
		party_size     TINYINT UNSIGNED NOT NULL DEFAULT 0,
		booking_id     INT UNSIGNED NOT NULL DEFAULT 0,
		booking_at     INT UNSIGNED NOT NULL DEFAULT 0,
		desk_id        INT UNSIGNED NOT NULL DEFAULT 0,
		staff_user_id  INT UNSIGNED NOT NULL DEFAULT 0,
		moved_back     TINYINT UNSIGNED NOT NULL DEFAULT 0,
		notices        TINYINT UNSIGNED NOT NULL DEFAULT 0,
		joined_at      INT UNSIGNED NOT NULL DEFAULT 0,
		on_way_at      INT UNSIGNED NOT NULL DEFAULT 0,
		called_at      INT UNSIGNED NOT NULL DEFAULT 0,
		done_at        INT UNSIGNED NOT NULL DEFAULT 0,
		name           VARCHAR(100) NOT NULL DEFAULT '',
		phone          VARCHAR(20) CHARACTER SET ascii NOT NULL DEFAULT '',
		email          VARCHAR(190) NOT NULL DEFAULT '',
		contact_id     INT UNSIGNED NOT NULL DEFAULT 0,
		token_hash     CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		cleared_at     INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_number (place_id, day, service, number),
		KEY idx_place_state (place_id, state, joined_at),
		KEY idx_place_joined (place_id, joined_at),
		KEY idx_desk_called (desk_id, called_at),
		KEY idx_booking (booking_id),
		KEY idx_contact (contact_id),
		KEY idx_phone (phone),
		KEY idx_email (email)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Calendars: the tables of the walk-in queue (places, desks and numbers) were added; nothing changes until a place is made.', 'work');

}

// The entries of a series ticket (11.0.267, includes/fn/event_check_in.php):
// a repeating event whose dates share their places gives a ticket for the
// whole series, kept on date 0, and the door enters it once on each date. One
// row per ticket and date: the unique key makes a second scan on the same
// date change nothing, and undo deletes the date's row. The second key is the
// door's count of a date. The ticket's own row keeps its state; these rows go
// with it when its order is deleted.
function upgrade_2026_11_0_event_ticket_checkins() {

	install_create_table('event_ticket_checkins', "CREATE TABLE event_ticket_checkins (
		id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
		ticket_id         INT UNSIGNED NOT NULL DEFAULT 0,
		calendar_event_id INT UNSIGNED NOT NULL DEFAULT 0,
		recurrence_number INT UNSIGNED NOT NULL DEFAULT 0,
		checked_at        INT UNSIGNED NOT NULL DEFAULT 0,
		checked_by        INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY idx_ticket_date (ticket_id, recurrence_number),
		KEY idx_event_date (calendar_event_id, recurrence_number)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Event tickets: a ticket of a repeating event whose dates share their places is now checked in once on each date.', 'work');

}

// 11.0.268 - What a sale really took from the stock (owner, poll 171):
// order_items.stock_taken and order_item_components.stock_taken, the units
// the line (or the bundle line's component) took when it was sold. A sale
// made with no stock or too little (a back order, a marketplace selling more
// than the shop holds) takes less than its quantity, and a marketplace cancel
// puts back only what was taken. NULL is "not recorded": a line from before
// this step, or a product that does not track stock; such a line puts back
// its whole quantity, as before. No data is moved and no key is added.
function upgrade_2026_11_0_stock_taken() {

	install_add_column('order_items', 'stock_taken', "INT UNSIGNED NULL DEFAULT NULL");
	install_add_column('order_item_components', 'stock_taken', "INT UNSIGNED NULL DEFAULT NULL");

	install_note(lang('Cancelling a marketplace order now puts back only the stock its sale took.'));

}

// Volunteer shifts (2026.11.0, 11.0.270; includes/fn/volunteer_shifts.php).
//
// volunteer_programmes: a programme with its application form (page_id), the
// form's fields it reads, its roles (key => name, skills, trainings, document
// kinds) and coordinators (panel user ids) as JSON, its sign-up rules, call
// settings and message texts. volunteers: one profile per contact and
// programme (state applied, active, paused or left), skills and weekly free
// hours (the bookings' hours shape) as JSON, the "Shift calls" switch and
// channel, and only the sha256 of the signed link's token (NULL when none,
// so the unique key never collides). volunteer_documents: a dated document
// of a volunteer (kind, number, valid until); file_id is
// 0 or a files row with attachment = 1 that get_file.php opens only after
// the document's own check. volunteer_shifts: a shift's place, its start and
// end as the site's wall-clock DATETIME (the rules compare them as written),
// its roles with their counts and the volunteers already called as JSON.
// volunteer_signups: a volunteer's place in one role of a shift, its waitlist
// state, check-in and out, and its hours; hours worked outside a shift are a
// row with shift_id NULL, so the unique (shift_id, volunteer_id) key refuses
// a second sign-up on one shift and never an hours row. No column is added
// to an existing table.
function upgrade_2026_11_0_volunteer_shifts() {

	install_create_table('volunteer_programmes', "CREATE TABLE volunteer_programmes (
		id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
		name           VARCHAR(150) NOT NULL DEFAULT '',
		state          VARCHAR(16) NOT NULL DEFAULT 'open',
		page_id        INT UNSIGNED NOT NULL DEFAULT 0,
		form_fields    TEXT NULL,
		roles          TEXT NULL,
		coordinators   TEXT NULL,
		cutoff_hours   SMALLINT UNSIGNED NOT NULL DEFAULT 24,
		min_age        TINYINT UNSIGNED NOT NULL DEFAULT 0,
		swap_approval  TINYINT UNSIGNED NOT NULL DEFAULT 1,
		call_days      TINYINT UNSIGNED NOT NULL DEFAULT 3,
		call_channels  VARCHAR(30) NOT NULL DEFAULT 'email',
		texts          TEXT NULL,
		created_by     INT UNSIGNED NOT NULL DEFAULT 0,
		created_at     INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at     INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_page (page_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('volunteers', "CREATE TABLE volunteers (
		id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
		programme_id    INT UNSIGNED NOT NULL DEFAULT 0,
		contact_id      INT UNSIGNED NOT NULL DEFAULT 0,
		form_id         INT UNSIGNED NOT NULL DEFAULT 0,
		state           VARCHAR(16) NOT NULL DEFAULT 'applied',
		skills          TEXT NULL,
		hours           TEXT NULL,
		calls           TINYINT UNSIGNED NOT NULL DEFAULT 1,
		call_channel    VARCHAR(10) NOT NULL DEFAULT 'email',
		link_hash       CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
		link_issued_at  INT UNSIGNED NOT NULL DEFAULT 0,
		thanked_hours   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		applied_at      INT UNSIGNED NOT NULL DEFAULT 0,
		approved_at     INT UNSIGNED NOT NULL DEFAULT 0,
		approved_by     INT UNSIGNED NOT NULL DEFAULT 0,
		left_at         INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at      INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_link_hash (link_hash),
		KEY idx_programme_state (programme_id, state),
		KEY idx_contact (contact_id),
		KEY idx_form (form_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('volunteer_documents', "CREATE TABLE volunteer_documents (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		volunteer_id  INT UNSIGNED NOT NULL DEFAULT 0,
		kind          VARCHAR(60) NOT NULL DEFAULT '',
		number        VARCHAR(100) NOT NULL DEFAULT '',
		valid_until   DATE NULL DEFAULT NULL,
		file_id       INT UNSIGNED NOT NULL DEFAULT 0,
		notice_sent   TINYINT UNSIGNED NOT NULL DEFAULT 0,
		added_by      INT UNSIGNED NOT NULL DEFAULT 0,
		created_at    INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_volunteer (volunteer_id),
		KEY idx_valid_until (valid_until),
		KEY idx_file (file_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('volunteer_shifts', "CREATE TABLE volunteer_shifts (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		programme_id  INT UNSIGNED NOT NULL DEFAULT 0,
		place         VARCHAR(100) NOT NULL DEFAULT '',
		start_time    DATETIME NULL DEFAULT NULL,
		end_time      DATETIME NULL DEFAULT NULL,
		roles         TEXT NULL,
		note          VARCHAR(500) NOT NULL DEFAULT '',
		series_id     INT UNSIGNED NOT NULL DEFAULT 0,
		called        TEXT NULL,
		reminded_at   INT UNSIGNED NOT NULL DEFAULT 0,
		created_by    INT UNSIGNED NOT NULL DEFAULT 0,
		created_at    INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_programme_start (programme_id, start_time),
		KEY idx_start (start_time),
		KEY idx_series (series_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('volunteer_signups', "CREATE TABLE volunteer_signups (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		programme_id  INT UNSIGNED NOT NULL DEFAULT 0,
		shift_id      INT UNSIGNED NULL DEFAULT NULL,
		volunteer_id  INT UNSIGNED NOT NULL DEFAULT 0,
		role          VARCHAR(40) NOT NULL DEFAULT '',
		state         VARCHAR(16) NOT NULL DEFAULT 'signed',
		outcome       VARCHAR(16) NOT NULL DEFAULT '',
		offered_at    INT UNSIGNED NOT NULL DEFAULT 0,
		swap_from     INT UNSIGNED NOT NULL DEFAULT 0,
		check_in      DATETIME NULL DEFAULT NULL,
		check_out     DATETIME NULL DEFAULT NULL,
		checked_by    INT UNSIGNED NOT NULL DEFAULT 0,
		worked_on     DATE NULL DEFAULT NULL,
		minutes       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		note          VARCHAR(255) NOT NULL DEFAULT '',
		approved_at   INT UNSIGNED NOT NULL DEFAULT 0,
		approved_by   INT UNSIGNED NOT NULL DEFAULT 0,
		cancelled_at  INT UNSIGNED NOT NULL DEFAULT 0,
		created_at    INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_shift_volunteer (shift_id, volunteer_id),
		KEY idx_volunteer (volunteer_id),
		KEY idx_programme_approved (programme_id, approved_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Contacts: the tables of volunteer programmes, volunteers, their documents, shifts and sign-ups were added; nothing changes until a programme is made.', 'work');

}

// 11.0.271 - The KVKK notice's own switch: the notice page
// and the consent sentence were shown only while the checkout documents were
// on; from now on the config_text row ecommerce_kvkk_enabled ('1' or '0')
// decides (pg_legal_kvkk_enabled()). The row starts as the documents' switch
// is at this moment, so no running site shows more or less than before. A
// row already there is left alone, so a rerun never undoes a later choice.
// No schema: config_text is 11.0.48's.
function upgrade_2026_11_0_kvkk_switch() {

	if (!install_table_exists('config_text') || !install_column_exists('config', 'ecommerce_legal_documents')) {
		return;
	}

	$on = ((int) db_value("SELECT ecommerce_legal_documents FROM config LIMIT 1") === 1) ? '1' : '0';

	db_q("INSERT IGNORE INTO config_text (name, value) VALUES ('ecommerce_kvkk_enabled', ?)", array($on));

	install_note(lang('The KVKK notice at the checkout has a switch of its own. Nothing changes until you use it.'));

}

// 11.0.273 - A note that belongs to a channel (includes/workspace/notes.php).
//
// A note written in a channel ("Write a note", POST
// /workspace/channels/{id}/notes) is the channel's: ws_notes.owner_channel_id
// names that channel, 0 is a person's own note, which every existing row
// stays. user_id keeps who wrote it. Access comes from the channel, and the
// note is left out of every list and limit of a person's notes; the index
// serves the channel's count and its list.
function upgrade_2026_11_0_ws_note_channel() {

	install_add_column('ws_notes', 'owner_channel_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('ws_notes', 'idx_owner_channel', "KEY idx_owner_channel (owner_channel_id)");

	install_note(lang('Workspace: a note written in a channel now belongs to the channel. Earlier notes stay with the people who wrote them.'));

}

// 11.0.274 - The agency summary's "What we need from you" lines (owner, poll
// 206; the launch journey). One row is one line the agency wrote for the
// customer: its text, the customer's text answer and when it was given, and
// its place in the list. The summary link's hash and expiry, the site's
// purpose and the go-live time are one JSON row in config_text, so no column
// is added to an existing table. A line names no person: the customer answers
// through the signed link, not as a user or a contact.
function upgrade_2026_11_0_launch_summary_lines() {

	// answer_kind: 0 a text answer, 1 one file, 2 several files.
	install_create_table('launch_summary_lines', "CREATE TABLE launch_summary_lines (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		line_text    VARCHAR(500) NOT NULL DEFAULT '',
		answer_kind  TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
		answer       TEXT NULL,
		answered_at  INT UNSIGNED NOT NULL DEFAULT 0,
		sort_order   INT UNSIGNED NOT NULL DEFAULT 0,
		created_by   INT UNSIGNED NOT NULL DEFAULT 0,
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_order (sort_order)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Set-up journey: the table for the agency summary\'s lines was added; it stays empty until an agency writes one.', 'work');

}

// 11.0.275 - Share links of an agent channel's items
// (includes/workspace/share_links.php): one row per link to one item of one
// message, read only. The token is kept only as its SHA-256 (token_hash,
// unique), as ws_approval_guests keeps it, so the address is shown once and
// neither the database nor a backup of it opens anything. created_by_kind /
// created_by_id name who made it (a person or an application); expires_at is
// never 0; revoked_at is set when it is taken back; opened_at and opens count
// the opens. kind lists every kind the plan names, so a later step adds no
// schema. Rows ended 30 days ago are swept by the recurring job.
function upgrade_2026_11_0_ws_share_links() {

	// show_people: a shared board shows the faces of the people on its tasks.
	install_create_table('ws_share_links', "CREATE TABLE ws_share_links (
		id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
		token_hash       CHAR(64) CHARACTER SET ascii NOT NULL DEFAULT '',
		channel_id       INT UNSIGNED NOT NULL DEFAULT 0,
		message_id       INT UNSIGNED NOT NULL DEFAULT 0,
		kind             ENUM('file','note','table','list','board') NOT NULL DEFAULT 'file',
		item_id          INT UNSIGNED NOT NULL DEFAULT 0,
		show_people      TINYINT(1) NOT NULL DEFAULT 0,
		created_by_kind  ENUM('user','app') NOT NULL DEFAULT 'user',
		created_by_id    INT UNSIGNED NOT NULL DEFAULT 0,
		created_at       INT UNSIGNED NOT NULL DEFAULT 0,
		expires_at       INT UNSIGNED NOT NULL DEFAULT 0,
		revoked_at       INT UNSIGNED NOT NULL DEFAULT 0,
		opened_at        INT UNSIGNED NOT NULL DEFAULT 0,
		opens            INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_token (token_hash),
		KEY idx_channel (channel_id),
		KEY idx_item (kind, item_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: an item of an agent channel can be shared by a link that ends after 1, 7 or 30 days.', 'work');

}

// 11.0.276 - A prototype share link asking approval (owner, poll 206;
// includes/fn/prototype_verdicts.php, includes/fn/prototype_approval.php).
// Five columns on prototype_links, read with the link on every load of the
// viewer: approval (the link asks for approval), publish_rule (a draft shown
// by the link goes live only after an approval of its current state),
// approver_name and approver_email (typed by the designer; the address is
// used only for this review's service mails and is optional), answer_by (the
// "Answer by" day, NULL for none). Every link there is keeps asking nothing.
// prototype_verdicts keeps one row per verdict: the link, the design
// (style_id, deleted with it), the draft page, verdict ('approved' or
// 'changes_requested', VARCHAR rather than ENUM for the reason the price
// history step gives), the name the guest typed, the note (plain text, ''
// for none), the draft's fingerprint (sha1, the page_revisions.tree_hash
// shape) and the node fingerprints (JSON, node id => sha1) at that moment,
// and when it was given. Older verdicts stay: the standing one of a page per
// link is the newest. idx_link_page gives a link's verdicts by page in id
// order, idx_page a page's verdicts of every link, idx_style the delete with
// the design. The guest's address is not kept.
function upgrade_2026_11_0_prototype_approval() {

	if (install_table_exists('prototype_links')) {

		install_add_column('prototype_links', 'approval', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 0");
		install_add_column('prototype_links', 'publish_rule', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 0");
		install_add_column('prototype_links', 'approver_name', "VARCHAR(60) NOT NULL DEFAULT ''");
		install_add_column('prototype_links', 'approver_email', "VARCHAR(255) NOT NULL DEFAULT ''");
		install_add_column('prototype_links', 'answer_by', "DATE NULL DEFAULT NULL");

	}

	install_create_table('prototype_verdicts', "CREATE TABLE prototype_verdicts (
		id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
		link_id            INT UNSIGNED NOT NULL DEFAULT 0,
		style_id           INT UNSIGNED NOT NULL DEFAULT 0,
		page_id            INT UNSIGNED NOT NULL DEFAULT 0,
		verdict            VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		author_name        VARCHAR(60) NOT NULL DEFAULT '',
		note               TEXT NOT NULL,
		fingerprint        CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		node_fingerprints  MEDIUMTEXT NULL,
		created_at         INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_link_page (link_id, page_id, id),
		KEY idx_page (page_id, id),
		KEY idx_style (style_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Designs: a prototype share link can ask its customer to approve each page or request changes; no link asks it until the designer turns it on.', 'work');

}

// 11.0.277 - The Security Scan's findings (includes/fn/security_scan.php):
// one row per finding. kind names the rule, place the path or the record
// ("page:12") it was found at, fingerprint the sha1 of both, unique, so a
// later scan updates the row instead of adding one. severity 1 low to
// 4 critical; state 0 open, 1 quarantined, 2 ignored, 3 gone. detail is the
// reason in words, note the note given with Ignore, acted_by the user id of
// the last Quarantine, Restore or Ignore. Times are Unix seconds. A finding
// about an account keeps its user id only, no person's data. idx_state
// lists the open findings by severity. Rows gone for 90 days are removed.
function upgrade_2026_11_0_security_finding() {

	install_create_table('security_finding', "CREATE TABLE security_finding (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		kind         VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		place        VARCHAR(500) NOT NULL DEFAULT '',
		fingerprint  CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		severity     TINYINT UNSIGNED NOT NULL DEFAULT 0,
		state        TINYINT UNSIGNED NOT NULL DEFAULT 0,
		detail       TEXT NULL,
		note         VARCHAR(255) NOT NULL DEFAULT '',
		acted_by     INT UNSIGNED NOT NULL DEFAULT 0,
		first_seen   INT UNSIGNED NOT NULL DEFAULT 0,
		last_seen    INT UNSIGNED NOT NULL DEFAULT 0,
		acted_at     INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY fingerprint (fingerprint),
		KEY idx_state (state, severity)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Security: a table for the findings of the Security Scan.', 'work');

}

// 11.0.278 - What a line of the agency summary asks for (owner, 2026-11-24:
// a line can ask the customer for files instead of text). answer_kind is 0
// for a text answer, 1 for one file, 2 for several files; every existing line
// stays a text line. A file line keeps the ids of the files the customer sent
// as a JSON list in answer, so no second table is made: the files are rows of
// the files table in the private "From the customer" folder.
function upgrade_2026_11_0_launch_summary_answer_kind() {

	install_add_column('launch_summary_lines', 'answer_kind', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER line_text");

	install_note('Set-up journey: a line of the agency summary can ask the customer for one file or several files instead of a text answer.', 'work');

}

// 11.0.279 - The earlier address names of a record (includes/fn/
// record_old_address.php): a post or category renamed keeps answering at its
// old pretty address with a 301 to the address of today. One row per earlier
// name: form_id the record (forms.id), page_id its custom form's page
// (forms.page_id), address_name the name it had, in the collation of
// forms.address_name so a lookup compares as the live one does; created_at
// in Unix seconds. idx_lookup finds a name on a form page, idx_form a
// record's rows. Nothing is backfilled: names are kept from the upgrade on.
function upgrade_2026_11_0_form_old_address() {

	install_create_table('form_old_address', "CREATE TABLE form_old_address (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		form_id       INT UNSIGNED NOT NULL DEFAULT 0,
		page_id       INT UNSIGNED NOT NULL DEFAULT 0,
		address_name  VARCHAR(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
		created_at    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_lookup (page_id, address_name(191)),
		KEY idx_form (form_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('A post or category you rename keeps answering at its old address.'));

}

// 11.0.280 - An application agent's context window size in tokens
// (includes/workspace/agent_report.php): typed on the agent's form, 0 when
// not entered. The agent reports only the tokens it uses; the context ring
// and percent are drawn from this size. Every existing agent starts with
// none, so a context stored before reads as it did.
function upgrade_2026_11_0_ws_agent_context_size() {

	if (!install_table_exists('ws_agents')) {

		install_skipped('ws_agents does not exist, skipped');

		return;

	}

	install_add_column('ws_agents', 'context_size', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Workspace: an application agent\'s context window size can be typed on its form.', 'work');

}

// 11.0.281 - The codes config.software_language can hold
// (pg_software_language_codes(), includes/fn/software_languages.php): the
// ENUM is widened from English and Turkish to the panel's further languages,
// English first and still the default, so every stored value stays. An ENUM
// of up to 255 members takes one byte, as before: the config row has no
// room for a VARCHAR (tests/innodb_test.php). A column that already lists
// the codes is left alone, so the step runs twice without a change.
function upgrade_2026_11_0_software_language_codes() {

	$info = install_column_info('config', 'software_language');

	if ($info === false) {

		install_skipped('config.software_language does not exist, skipped');

		return;

	}

	if (strtolower((string) $info['Type']) === "enum('en','tr','de','fr','es','it','pt','nl','pl','ru','uk','ar','fa','he','ja','ko','zh')") {

		install_skipped('config.software_language already lists the panel languages');

		return;

	}

	install_modify_column('config', 'software_language', "ENUM('en','tr','de','fr','es','it','pt','nl','pl','ru','uk','ar','fa','he','ja','ko','zh') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'en'");

	install_note('Settings: the Software Language setting can hold the panel\'s further languages.', 'work');

}

// 11.0.282 - The site-builder exports an import can read
// (includes/fn/importers.php, pg_import_kinds()): imports.kind gains
// 'squarespace', 'webflow' and 'wix' after its three values. Nothing is
// dropped; NOT NULL and the default 'wordpress' stay. The CREATE TABLE of
// 11.0.156 lists the same values, so a new install and an upgraded site end
// with the same column. The MODIFY runs only while a value is missing, with
// every value the column already lists kept, so a second run changes nothing.
function upgrade_2026_11_0_import_site_builder_kinds() {

	$info = install_column_info('imports', 'kind');

	if (!is_array($info)) {

		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'imports.kind')));

		return;

	}

	preg_match_all("/'((?:[^']|'')*)'/", (string) $info['Type'], $matches);
	$values = array();

	foreach ($matches[1] as $value) {
		$values[] = "'" . $value . "'";
	}

	$missing = array_diff(array("'squarespace'", "'webflow'", "'wix'"), $values);

	if (!$missing) {

		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'imports.kind squarespace, webflow, wix')));

		return;

	}

	$values = array_merge($values, array_values($missing));
	$default = trim((string) $info['Default'], "'");
	$default = ($default !== '') ? $default : 'wordpress';

	install_modify_column('imports', 'kind', "ENUM(" . implode(',', $values) . ") NOT NULL DEFAULT '" . $default . "'");

	install_note('Import: Squarespace exports can be imported.', 'work');

}

// 11.0.283 - The currency an order is charged in, and its rate
// (includes/fn/order_currency.php). charged_currency is the order's own
// currency code, '' for the base currency; charged_rate is how many base
// units one charged unit was worth on the order's day, 0 when the order is
// in the base currency or its rate is not known. Every stored total keeps
// the currency it was charged in: no second total is stored, and the sums
// convert with the rate (pg_order_base_sql()). The marketplace orders
// written before this step are given their currency and rate by the general
// job (pg_order_currency_fill_run()), a few hundred rows a run, so the
// upgrade does not walk the orders. The columns are added in place where the
// server can; elsewhere the table is copied, one column a pass once the
// pass's budget is spent. A column that is there is left alone, so the step
// runs twice without a change.
function upgrade_2026_11_0_order_charged_currency() {

	$columns = array(
		'charged_currency' => "CHAR(3) NOT NULL DEFAULT ''",
		'charged_rate'     => "DECIMAL(18,8) NOT NULL DEFAULT 0",
	);

	if (!install_add_columns_instant('orders', $columns)) {

		foreach ($columns as $column => $definition) {

			if (install_pass_spent() && !install_column_exists('orders', $column)) {

				install_pause(lang(array('string' => 'orders: the charged currency is being added; {var:1} follows in the next pass', 'vars' => $column)));

			}

			install_add_column('orders', $column, $definition);

		}

	}

	install_note(lang('An order now keeps the currency it was charged in and that day\'s rate, so your totals are right in your own currency.'));

}

// 11.0.284 - The accounting sync's queue and pairing
// (includes/fn/accounting_sync.php): one row per local record and what it
// became in an accounting service (Xero, later QuickBooks Online), within one
// of its companies (a Xero organisation, a QuickBooks realm). A row is both
// the queue (status, attempts, next_try_at, last_error) and the pairing
// (remote_id, sync_token), as ad_conversion_events is. kind names the record
// in the service: a customer, an item, a tax rate matched to a tax code, a
// sale, a payment or a refund; local_table and local_id name the record on
// the site (orders, order_refunds, erp_invoices, erp_cash_transactions, ...).
// Nothing is added to the records themselves. The table is created only when
// it is missing, so the step runs twice without a change.
function upgrade_2026_11_0_accounting_sync() {

	install_create_table('accounting_sync', "CREATE TABLE accounting_sync (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		service     VARCHAR(20) NOT NULL DEFAULT '',
		company     VARCHAR(64) NOT NULL DEFAULT '',
		kind        ENUM('customer','item','tax','sale','payment','refund') NOT NULL DEFAULT 'sale',
		local_table VARCHAR(40) NOT NULL DEFAULT '',
		local_id    INT UNSIGNED NOT NULL DEFAULT 0,
		remote_id   VARCHAR(64) NOT NULL DEFAULT '',
		sync_token  VARCHAR(64) NOT NULL DEFAULT '',
		status      ENUM('waiting','sent','failed') NOT NULL DEFAULT 'waiting',
		attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
		next_try_at INT UNSIGNED NOT NULL DEFAULT 0,
		last_error  VARCHAR(500) NOT NULL DEFAULT '',
		created_at  INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at  INT UNSIGNED NOT NULL DEFAULT 0,
		sent_at     INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_pair (service, company, kind, local_table, local_id),
		KEY idx_due (service, company, status, next_try_at),
		KEY idx_local (local_table, local_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Accounting sync: sales, payments and refunds can be queued for the accounting service the site connects.', 'work');

}


// 11.0.285 - A product's VAT rate class (products.tax_class): standard,
// reduced or zero. While "Rates by the buyer's country" charges a line its
// EU member state's rate (includes/fn/tax_eu_rates.php), a reduced product
// takes that state's reduced rate and a zero one no tax; a tax zone and a
// product's own rate are not affected. Every product stored today is
// standard, so no charged rate changes. Added in place where the server
// allows it, the step runs twice without a change.
function upgrade_2026_11_0_product_tax_class() {

	$columns = array(
		'tax_class' => "ENUM('standard','reduced','zero') NOT NULL DEFAULT 'standard'",
	);

	if (!install_add_columns_instant('products', $columns)) {

		foreach ($columns as $column => $definition) {

			if (install_pass_spent() && !install_column_exists('products', $column)) {

				install_pause(lang(array('string' => 'products: the tax rate class is being added; {var:1} follows in the next pass', 'vars' => $column)));

			}

			install_add_column('products', $column, $definition);

		}

	}

	install_note('Products: a product can be marked for the reduced or the zero VAT rate, which Rates by the buyer\'s country charges an EU buyer. Every existing product stays at the standard rate.', 'work');

}


// 11.0.286 - Markets (includes/fn/markets.php): a set of countries sold to in
// one currency, with the rule that rounds a converted price. markets holds
// the name, the currency code, the rounding rule (none: to the smallest unit,
// whole: whole amounts, end99: a .99 ending), whether it is on and its place
// in the list; market_countries ties a country to one market, unique on the
// country so a visitor's country picks one market at most.
// orders.market_id names the market that priced an order, 0 for none (every
// order stored before). The tables are created only when missing and the
// column added in place where the server allows it, so the step runs twice
// without a change.
function upgrade_2026_11_0_markets() {

	install_create_table('markets', "CREATE TABLE markets (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		name          VARCHAR(100) NOT NULL DEFAULT '',
		currency_code CHAR(3) NOT NULL DEFAULT '',
		rounding      ENUM('none','whole','end99') NOT NULL DEFAULT 'none',
		enabled       TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
		sort_order    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_order (sort_order)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('market_countries', "CREATE TABLE market_countries (
		market_id  INT UNSIGNED NOT NULL DEFAULT 0,
		country_id INT UNSIGNED NOT NULL DEFAULT 0,
		UNIQUE KEY uniq_country (country_id),
		KEY idx_market (market_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	$columns = array(
		'market_id' => "INT UNSIGNED NOT NULL DEFAULT 0",
	);

	if (!install_add_columns_instant('orders', $columns)) {

		foreach ($columns as $column => $definition) {

			if (install_pass_spent() && !install_column_exists('orders', $column)) {

				install_pause(lang(array('string' => 'orders: the market is being added; {var:1} follows in the next pass', 'vars' => $column)));

			}

			install_add_column('orders', $column, $definition);

		}

	}

	install_note('Markets: a set of countries can be sold to in its own currency, set up under Commerce > Markets. Nothing changes until a market is made.', 'work');

}


// 11.0.287 - The EU member state an order line was taxed in
// (order_items.tax_country), written by the checkout with the line's tax and
// rate (update_order_item_taxes()): the address that taxed the line, the
// recipient's or else the billing one, when it is in an EU member state; ''
// for a line taxed elsewhere, an exempt order or tax switched off. NULL on a
// line stored before this step and on lines of the doors that do not decide a
// buyer's country (counter sale, renewal, marketplace import): the
// one-stop-shop report (includes/fn/tax_oss_report.php) shows those apart,
// their country taken from the addresses. No stored line is rewritten. Added
// in place where the server allows it, the step runs twice without a change.
function upgrade_2026_11_0_order_item_tax_country() {

	$columns = array(
		'tax_country' => "CHAR(2) NULL DEFAULT NULL",
	);

	if (!install_add_columns_instant('order_items', $columns)) {

		foreach ($columns as $column => $definition) {

			if (install_pass_spent() && !install_column_exists('order_items', $column)) {

				install_pause(lang(array('string' => 'order_items: the taxed country is being added; {var:1} follows in the next pass', 'vars' => $column)));

			}

			install_add_column('order_items', $column, $definition);

		}

	}

	install_note('Orders: each order line now keeps the EU member state it was taxed in, for the One-Stop Shop Report under Commerce. Lines of earlier orders are shown apart there.', 'work');

}


// 11.0.288 - A support request's priority and where it came from, on its
// conversation (includes/workspace/mail_priority.php).
// ws_mail_conversations.priority: 1 Low, 2 Normal, 3 High, 4 Urgent, set on
// the Incoming e-mail screen; a box may give each priority its own answer
// hours. source names the door the conversation came in by (mail, whatsapp,
// sms, form, chat, account) and source_id the forms or chat_conversations row
// for the list's label and its link back. Every conversation stored before
// reads as Normal with the source mail; no row is rewritten. Added in place
// where the server allows it, the step runs twice without a change.
function upgrade_2026_11_0_ws_mail_priority_source() {

	if (!install_table_exists('ws_mail_conversations')) {

		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'ws_mail_conversations')));

		return;

	}

	$columns = array(
		'priority'  => "TINYINT UNSIGNED NOT NULL DEFAULT 2",
		'source'    => "VARCHAR(10) NOT NULL DEFAULT 'mail'",
		'source_id' => "INT UNSIGNED NOT NULL DEFAULT 0",
	);

	if (!install_add_columns_instant('ws_mail_conversations', $columns)) {

		foreach ($columns as $column => $definition) {

			install_add_column('ws_mail_conversations', $column, $definition);

		}

	}

	install_note('Workspace: a support request can be given a priority on the Incoming e-mail screen, and shows whether a form, a live chat or My Account opened it.', 'work');

}


// 11.0.289 - "Was this helpful?" on a collection record's page
// (includes/fn/kb_votes.php): one row per Yes or No a visitor gives a
// record, an article of a help centre. form_id is the record's form
// (custom_form_pages.page_id), record_id its forms.id; answer is 1 for Yes
// and 0 for No. No address, IP or user is kept: a cookie stops a second
// vote. The record list counts the two answers per record, hence the key on
// record_id. The table is created only when it is missing, so the step runs
// twice without a change.
function upgrade_2026_11_0_kb_votes() {

	install_create_table('kb_votes', "CREATE TABLE kb_votes (
		id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
		form_id    INT UNSIGNED NOT NULL DEFAULT 0,
		record_id  INT UNSIGNED NOT NULL DEFAULT 0,
		answer     TINYINT UNSIGNED NOT NULL DEFAULT 0,
		created_at INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_record (record_id, answer),
		KEY idx_form (form_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('An article can ask its readers "Was this helpful?", and you see the answers in the record list.'));

}


// 11.0.290 - A person's own status (includes/fn/person_status.php): a kind
// (available, busy, in a meeting, out, sleeping, on leave), a one-line note
// and an optional end, as JSON (kind, note, until, at) beside quiet_hours
// and mail_away on the person's Workspace row. No backfill: NULL is no
// status, and a status past its end reads as none. The column is added only
// when it is missing, so the step runs twice without a change.
function upgrade_2026_11_0_ws_person_status() {

	if (!install_table_exists('ws_profiles')) {

		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'ws_profiles')));

		return;

	}

	install_add_column('ws_profiles', 'status', 'TEXT NULL');

	install_note('Workspace: a person can set a status (available, busy, out, sleeping and more) with a note and an end time.', 'work');

}



// 11.0.291 - Files sent together in a channel (owner, poll 255): a message
// carrying a file may belong to a group, read as one message. file_group is
// the id of the group's first message, the head; the head carries its own
// id and 0 is a message alone (every stored message, which is never grouped
// afterwards). The group is read by idx_file_group. Added instantly where
// the server can, column by column otherwise; both are skipped when there,
// so the step runs twice without a change.
function upgrade_2026_11_0_ws_file_group() {

	if (!install_table_exists('ws_messages')) {

		install_skipped('ws_messages does not exist, skipped');

		return;

	}

	$columns = array('file_group' => "INT UNSIGNED NOT NULL DEFAULT 0");

	if (!install_add_columns_instant('ws_messages', $columns)) {

		install_add_column('ws_messages', 'file_group', $columns['file_group']);

	}

	install_add_index('ws_messages', 'idx_file_group', "KEY idx_file_group (file_group)");

	install_note('Workspace: files sent together in a channel can be kept as one group.', 'work');

}



// 11.0.292 - A product's fixed price in a market (includes/fn/market_prices.php):
// one row per product and market, price in integer minor units of the
// market's currency. A product with no row in a market is sold there at the
// base price converted at the day's rate and rounded by the market's rule.
// Deleting a market or a product drops its rows in code. The table is created
// only when it is missing, so the step runs twice without a change.
function upgrade_2026_11_0_market_prices() {

	install_create_table('market_prices', "CREATE TABLE market_prices (
		market_id  INT UNSIGNED NOT NULL DEFAULT 0,
		product_id INT UNSIGNED NOT NULL DEFAULT 0,
		price      INT NOT NULL DEFAULT 0,
		PRIMARY KEY (market_id, product_id),
		KEY idx_product (product_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Markets: a product can have a fixed price in a market, set on the product form under "Prices by market" or by the product import.', 'work');

}



// 11.0.294 - Direct messages (includes/workspace/direct.php; owner, poll
// 274): a talk between two people of the team is a ws_channels row of kind
// 'direct' whose two members are its people. Nothing else is added: the
// pair, the read cursor and the notify choice are ws_channel_members'. The
// ENUM is widened only when the value is missing, as 'mailbox' (11.0.188)
// was, so a second run rebuilds nothing.
function upgrade_2026_11_0_ws_direct_kind() {

	$kind = install_table_exists('ws_channels') ? install_column_info('ws_channels', 'kind') : null;

	if (!is_array($kind)) {
		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'ws_channels.kind')));
	} elseif (strpos((string) $kind['Type'], "'direct'") === false) {
		install_modify_column('ws_channels', 'kind', "ENUM('public','private','guest','thread','mailbox','direct') NOT NULL DEFAULT 'public'");
		install_note('Workspace: two people of the team can talk in a direct message.', 'work');
	} else {
		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'ws_channels.kind direct')));
	}

}



// 11.0.295 - An application key that may send Workspace e-mail by itself
// (includes/fn/app_mail_send.php): api_apps.mail_send_boxes lists the
// mailboxes it may send from (ws_mail_boxes ids, comma separated; empty: not
// allowed, a key keeps drafts as before) and api_apps.mail_send_daily its
// limit of mails a day. ws_mail_items.sent_app_id names the application an
// outgoing mail was sent by, which the day's count reads. Every existing
// application stays not allowed; the step runs twice without a change.
function upgrade_2026_11_0_app_mail_send() {

	if (!install_table_exists('api_apps')) {

		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'api_apps')));

	} else {

		install_add_column('api_apps', 'mail_send_boxes', 'TEXT NOT NULL');

		install_add_column('api_apps', 'mail_send_daily', 'INT UNSIGNED NOT NULL DEFAULT 0');

	}

	if (!install_table_exists('ws_mail_items')) {

		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'ws_mail_items')));

	} else {

		$columns = array(
			'sent_app_id' => 'INT UNSIGNED NOT NULL DEFAULT 0',
		);

		if (!install_add_columns_instant('ws_mail_items', $columns)) {

			foreach ($columns as $column => $definition) {

				if (install_pass_spent() && !install_column_exists('ws_mail_items', $column)) {

					install_pause(lang(array('string' => 'ws_mail_items: the sending application is being added; {var:1} follows in the next pass', 'vars' => $column)));

				}

				install_add_column('ws_mail_items', $column, $definition);

			}

		}

	}

	install_note('Application Access: an application can be allowed to send Workspace e-mail by itself, from chosen mailboxes and up to a daily limit. No application is allowed until an administrator turns it on.', 'work');

}



// The pages opened through a share link (2026.11.0, 11.0.296;
// includes/fn/prototype_links.php, prototype.php, the Share prototype
// dialog's "12 of 37 pages opened"). prototype_links.pages_opened keeps
// "<page id>:<unix time>," pairs in the order of first opening, at most 200;
// NULL while nothing was opened through the link. No index (read with its
// row only), no backfill: older links show no count until a page is opened.
function upgrade_2026_11_0_prototype_link_pages() {

	if (!install_table_exists('prototype_links')) {

		return;

	}

	install_add_column('prototype_links', 'pages_opened', "TEXT NULL");

}



// 11.0.297 - The team's chat talks move into direct messages
// (includes/workspace/direct_move.php; owner, poll 274). Every
// chat_conversations row of channel 'backend' whose two sides are both of
// the team now, open or closed, oldest first, is written into the pair's
// direct message and deleted from the chat tables, one transaction a
// conversation; a talk with an account outside the team stays the chat's.
// A rerun finds only what has not moved. No column is added: the step only
// moves rows, pausing between talks when the pass's time is used up.
function upgrade_2026_11_0_ws_direct_chat_move() {

	$kind = install_table_exists('ws_channels') ? install_column_info('ws_channels', 'kind') : null;

	if (!install_table_exists('chat_conversations') || !install_table_exists('chat_messages')) {
		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'chat_conversations')));

		return;
	}

	if (!is_array($kind) || (strpos((string) $kind['Type'], "'direct'") === false)) {
		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'ws_channels.kind direct')));

		return;
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/direct_move.php');

	if (!ws_ready(true)) {
		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'ws_messages')));

		return;
	}

	$moved = 0;
	$after = 0;

	while ($rows = ws_direct_move_candidates($after)) {
		foreach ($rows as $row) {
			$after = (int) $row['id'];

			if (($moved > 0) && (install_pass_seconds() >= install_pause_budget())) {
				install_ran(lang(array('string' => 'Workspace: {var:1} chat talks of the team moved to direct messages', 'vars' => $moved)));
				install_pause(lang('Workspace: the team\'s chat talks are being moved to direct messages; the rest follow in the next pass'));
			}

			if (ws_direct_move_conversation($row) === 'moved') {
				$moved++;
			}
		}
	}

	if ($moved > 0) {
		install_ran(lang(array('string' => 'Workspace: {var:1} chat talks of the team moved to direct messages', 'vars' => $moved)));
		install_note(lang('Workspace: the chats between two people of your team are now their direct messages.'));
	} else {
		install_skipped(lang('Workspace: no chat talk of the team left to move to direct messages'));
	}

}

// 11.0.298 - The site's Units choice (Site Settings › Ecommerce › Shipping;
// pg_site_metric_units() in product_builder.php). ecommerce_metric_units is 1
// for kilograms and centimetres, 0 for pounds and inches; the product columns
// keep pounds and inches either way. A running site keeps 0, what its panel
// showed so far; a new installation writes the units of its country as one of
// its last steps (pg_install_owed_step()).
function upgrade_2026_11_0_metric_units() {

	install_add_column('config', 'ecommerce_metric_units', "TINYINT(1) UNSIGNED NOT NULL DEFAULT 0");

	install_note(lang('You choose the units of weight and size in the Shipping settings. Your site keeps pounds and inches until you change them.'));

}

// 11.0.299 - What a cancel put back on the stock (owner, poll 23):
// order_items.stock_returned and order_item_components.stock_returned, beside
// stock_taken. A cancel's put-back lowers stock_taken and adds its units here,
// and a restore of the cancelled order takes them again, never more. NULL is
// "nothing put back": every line until a cancel puts its stock back. No data
// is moved and no key is added.
function upgrade_2026_11_0_stock_returned() {

	install_add_column('order_items', 'stock_returned', "INT UNSIGNED NULL DEFAULT NULL");
	install_add_column('order_item_components', 'stock_returned', "INT UNSIGNED NULL DEFAULT NULL");

	install_note(lang('Restoring a cancelled order now takes back exactly the stock its cancelling had returned.'));

}

// The RSS role "content" of a form field (2026.11.0, 11.0.300;
// pg_feed_item_content_xml() in includes/fn/widgets.php).
//
// form_fields.rss_field is an ENUM and the connection runs without strict
// mode, so a role outside the list is stored as '': a field given the role
// would lose it on save. 'content' is appended to the list the column already
// has; the stored roles, nullability and default are copied from the column
// as it is, so no row changes.
function upgrade_2026_11_0_rss_field_content() {

	$column = install_column_info('form_fields', 'rss_field');

	if (!is_array($column)) {

		install_skipped(lang('form_fields.rss_field does not exist, skipped'));

	} elseif (stripos((string) $column['Type'], "'content'") !== false) {

		install_skipped(lang('form_fields.rss_field already knows about content'));

	} elseif (preg_match('/^enum\((.*)\)$/is', trim((string) $column['Type']), $enum_match)) {

		$nullable = (strtoupper((string) $column['Null']) === 'YES');
		$default  = ($column['Default'] === null) ? ($nullable ? 'NULL' : "''") : "'" . e((string) $column['Default']) . "'";

		install_modify_column('form_fields', 'rss_field',
			"ENUM(" . $enum_match[1] . ",'content') " . ($nullable ? 'NULL' : 'NOT NULL') . " DEFAULT " . $default);

	} else {

		install_skipped(lang('form_fields.rss_field is not an ENUM, skipped'));

	}

	install_note('Forms: a field can now take the RSS role "Content". Its text goes into each item of the form\'s ?rss=true feed as the full text, beside the summary. Feeds stay as they are until a field is given the role.', 'work');

}

// 11.0.301 - A tax or shipping zone that lists a country and none of its
// states covers the whole country (owner, poll 29; pg_zone_address_zones()
// in includes/fn/forms.php). No schema: the rule is in the lookups. The step
// tells the administrators once which zones that changes, the way a changed
// EU VAT rate is told (pg_zone_whole_country_notice_run() in
// includes/fn/store_zones.php); config_text keeps it to once, so a second
// run tells nothing, and a site with no such zone, or a new installation, is
// told nothing.
function upgrade_2026_11_0_zones_whole_country() {

	if (!install_table_exists('states') || !install_table_exists('config_text')) {

		install_skipped(lang('states or config_text does not exist, skipped'));

		return;

	}

	// A new installation from a starter site runs these steps too; its
	// starter zones were never used under the old rule.
	$told = pg_zone_whole_country_notice_run(pg_zone_whole_country_new_site(function_exists('pg_restore_state_read') ? pg_restore_state_read() : null));

	if ($told > 0) {

		install_note(lang(array('string' => 'Commerce: {var:1} tax or shipping zone(s) that list a country and none of its states now cover the whole country; the administrators were told.', 'vars' => array($told))));

	} else {

		install_skipped(lang('Commerce: no zone to tell about a whole country, or already told'));

	}

}

// 11.0.311 - The SEO audit takes records (includes/fn/seo_record.php): a blog
// post or a collection record shown on its record page is audited as a page
// of its own, at its own address.
//
// seo_issue.entity_type, seo_link.from_type and seo_link.to_type get the kind
// 'record' (a submitted form's id). Each enum is widened from the shape it has,
// so a value another step added is kept and a column that already has
// 'record' is left alone. seo_record holds a record's scores: forms holds every
// submission, contact forms included, so the columns page has live in a side
// table, one row per audited record, with the record page it was audited on.
// The rows go with their record (pg_seo_record_delete()). Nothing reads them
// before the audit pass writes them.
function upgrade_2026_11_0_seo_record() {

	foreach (array(array('seo_issue', 'entity_type', "NOT NULL"), array('seo_link', 'from_type', "NOT NULL"), array('seo_link', 'to_type', "NOT NULL")) as $column) {

		$info = install_column_info($column[0], $column[1]);

		if (!is_array($info) || !preg_match('/^enum\((.*)\)$/i', (string) $info['Type'], $type)) {

			install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => $column[0] . '.' . $column[1])));

			continue;

		}

		if (preg_match("/(^|,)'record'(,|$)/", $type[1])) {

			install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => $column[0] . '.' . $column[1] . ' record')));

			continue;

		}

		install_modify_column($column[0], $column[1], "ENUM(" . $type[1] . ",'record') " . $column[2]);

	}

	install_create_table('seo_record', "CREATE TABLE seo_record (
		submitted_form_id     INT UNSIGNED NOT NULL,
		page_id               INT UNSIGNED NOT NULL DEFAULT 0,
		seo_score             TINYINT UNSIGNED NOT NULL DEFAULT 0,
		seo_flags             INT UNSIGNED NOT NULL DEFAULT 0,
		seo_checked_at        INT UNSIGNED NOT NULL DEFAULT 0,
		seo_meta_score        TINYINT UNSIGNED NOT NULL DEFAULT 0,
		seo_struct_score      TINYINT UNSIGNED DEFAULT NULL,
		seo_struct_current    TINYINT UNSIGNED NOT NULL DEFAULT 0,
		seo_struct_checked_at INT UNSIGNED NOT NULL DEFAULT 0,
		seo_link_score        TINYINT UNSIGNED DEFAULT NULL,
		seo_speed_score       TINYINT UNSIGNED DEFAULT NULL,
		PRIMARY KEY (submitted_form_id),
		KEY idx_seo_score (seo_score)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_add_index('seo_record', 'idx_seo_score', "INDEX idx_seo_score (seo_score)");

	install_note('SEO: blog posts and collection records get a place for their own SEO score and findings; they are audited as pages of their own from a later update.', 'work');

}



// 11.0.302 - The "Complete with an assistant" box of the Workspace flows
// (includes/workspace/assist_jobs.php). ws_assist_jobs keeps one row per run
// of a box: the run, flow step and node it belongs to, the work card's
// channel and message, the assistant, its settings for this run (JSON), its
// log (JSON lines), its counts and times. ws_assist_items keeps one row per
// record a job looks at or touches; idx_record finds a record's last look by
// the same box. ws_ai_requests.assist_job_id and ws_ai_changes.assist_job_id
// tie an assistant's request and a change it proposes to their job; existing
// rows get 0, which is no job. Statuses are VARCHAR rather than ENUM, as in
// the flow tables, so a state added later never turns into '' on a server
// that has not run its step. Each table and column is added only when
// missing, so a second run changes nothing.
function upgrade_2026_11_0_ws_assist_jobs() {

	// tokens_cached: the part of tokens_in read from the provider's prompt
	// cache.
	install_create_table('ws_assist_jobs', "CREATE TABLE ws_assist_jobs (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		flow_id       INT UNSIGNED NOT NULL DEFAULT 0,
		run_id        INT UNSIGNED NOT NULL DEFAULT 0,
		step_id       INT UNSIGNED NOT NULL DEFAULT 0,
		node_id       VARCHAR(32) NOT NULL DEFAULT '',
		channel_id    INT UNSIGNED NOT NULL DEFAULT 0,
		message_id    INT UNSIGNED NOT NULL DEFAULT 0,
		actor_id      INT UNSIGNED NOT NULL DEFAULT 0,
		assistant     VARCHAR(16) NOT NULL DEFAULT '',
		mode          VARCHAR(8) NOT NULL DEFAULT 'single',
		status        VARCHAR(16) NOT NULL DEFAULT 'queued',
		outcome       VARCHAR(16) NOT NULL DEFAULT '',
		trial         TINYINT(1) NOT NULL DEFAULT 0,
		error         VARCHAR(255) NOT NULL DEFAULT '',
		config        MEDIUMTEXT NULL,
		log           MEDIUMTEXT NULL,
		summary       TEXT NULL,
		looked        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		skipped       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		proposed      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		applied       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		rejected      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		questions     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		left_over     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		tokens_in     INT UNSIGNED NOT NULL DEFAULT 0,
		tokens_out    INT UNSIGNED NOT NULL DEFAULT 0,
		cursor_from   INT UNSIGNED NOT NULL DEFAULT 0,
		cursor_to     INT UNSIGNED NOT NULL DEFAULT 0,
		decide_until  INT UNSIGNED NOT NULL DEFAULT 0,
		created_at    INT UNSIGNED NOT NULL DEFAULT 0,
		started_at    INT UNSIGNED NOT NULL DEFAULT 0,
		finished_at   INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at    INT UNSIGNED NOT NULL DEFAULT 0,
		tokens_cached INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_step (step_id),
		KEY idx_box (flow_id, node_id, id),
		KEY idx_status (status, updated_at),
		KEY idx_message (message_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('ws_assist_items', "CREATE TABLE ws_assist_items (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		job_id        INT UNSIGNED NOT NULL DEFAULT 0,
		flow_id       INT UNSIGNED NOT NULL DEFAULT 0,
		node_id       VARCHAR(32) NOT NULL DEFAULT '',
		position      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		record_type   VARCHAR(20) NOT NULL DEFAULT '',
		record_id     INT UNSIGNED NOT NULL DEFAULT 0,
		title         VARCHAR(255) NOT NULL DEFAULT '',
		status        VARCHAR(16) NOT NULL DEFAULT 'queued',
		content_hash  CHAR(40) NOT NULL DEFAULT '',
		request_id    INT UNSIGNED NOT NULL DEFAULT 0,
		note          VARCHAR(500) NOT NULL DEFAULT '',
		question      TEXT NULL,
		answer        VARCHAR(500) NOT NULL DEFAULT '',
		tokens        INT UNSIGNED NOT NULL DEFAULT 0,
		started_at    INT UNSIGNED NOT NULL DEFAULT 0,
		finished_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_job (job_id, position),
		KEY idx_record (flow_id, node_id, record_type, record_id, id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	foreach (array('ws_ai_requests', 'ws_ai_changes') as $table) {

		if (!install_table_exists($table)) {

			install_skipped($table . ' does not exist, skipped');

			continue;

		}

		install_add_column($table, 'assist_job_id', "INT UNSIGNED NOT NULL DEFAULT 0");
		install_add_index($table, 'idx_assist_job', "INDEX idx_assist_job (assist_job_id)");

	}

	install_note('Workspace: the tables that will keep the jobs of the "Complete with an assistant" flow box and the records each job looks at are added. Nothing changes in the Workspace with this update.', 'work');

}

// 11.0.303 - A channel's own board columns (includes/workspace/
// channel_stages.php). ws_channel_stages keeps one row per column of a
// channel's board: its name, the task status it stands for, its place, its
// tone and its work limit (0 none). A channel that made no column has no rows
// and its board draws the five statuses. ws_tasks.stage_id is the column a
// task stands in; existing rows get 0, which reads as the first column of the
// task's status. The status is VARCHAR rather than ENUM, as in the flow
// tables. Each table and column is added only when missing, so a second run
// changes nothing.
function upgrade_2026_11_0_ws_channel_stages() {

	install_create_table('ws_channel_stages', "CREATE TABLE ws_channel_stages (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		channel_id  INT UNSIGNED NOT NULL DEFAULT 0,
		name        VARCHAR(60) NOT NULL DEFAULT '',
		status      VARCHAR(12) NOT NULL DEFAULT 'todo',
		position    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		tone        VARCHAR(12) NOT NULL DEFAULT 'gray',
		work_limit  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		created_by  INT UNSIGNED NOT NULL DEFAULT 0,
		created_at  INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_channel (channel_id, position)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_add_column('ws_tasks', 'stage_id', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Workspace channels can keep board columns of their own, each tied to a task status.', 'work');
}

// Task labels (11.0.309; includes/workspace/labels.php). ws_labels holds the
// labels a task may carry: channel_id 0 is a label of the whole team, any
// other a channel's own; tone is one of the look's eight tones; an archived
// label (archived_at > 0) stays on its tasks and leaves the pickers.
// ws_task_labels ties a task to its labels; idx_label finds a label's tasks.
// Both stay empty until somebody makes a label.
function upgrade_2026_11_0_ws_task_labels() {

	install_create_table('ws_labels', "CREATE TABLE ws_labels (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		channel_id   INT UNSIGNED NOT NULL DEFAULT 0,
		name         VARCHAR(40) NOT NULL DEFAULT '',
		tone         VARCHAR(12) NOT NULL DEFAULT '',
		position     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		archived_at  INT UNSIGNED NOT NULL DEFAULT 0,
		created_by   INT UNSIGNED NOT NULL DEFAULT 0,
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_channel (channel_id, position)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('ws_task_labels', "CREATE TABLE ws_task_labels (
		task_id      INT UNSIGNED NOT NULL DEFAULT 0,
		label_id     INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (task_id, label_id),
		KEY idx_label (label_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: the tables for task labels are added: names in a colour that the team, or one channel, puts on its tasks. They stay empty until somebody makes a label.', 'work');

}

/**
 * A task's cover on the Board: the tagged picture chosen in the task
 * drawer's "Files" (its file id), 0 for the first tagged picture by itself,
 * -1 for no cover at all.
 */
function upgrade_2026_11_0_ws_task_cover() {

	install_add_column('ws_tasks', 'cover_file_id', "INT NOT NULL DEFAULT 0");

	install_note('Workspace: tasks get a place for their cover picture; a task shows the first picture it tags until another one is chosen.', 'work');

}

// 11.0.306 - Sub-tasks: an item of a task's own checklist made into a task
// records the task it came from (includes/workspace/subtasks.php).
// ws_tasks.parent_task_id: the parent task, 0 for none; idx_parent reads a
// task's sub-tasks. Column approved by the owner; no backfill, as no task had
// a parent before this step.
function upgrade_2026_11_0_ws_task_parent() {

	if (!install_table_exists('ws_tasks')) {

		install_skipped('ws_tasks does not exist, skipped');

		return;

	}

	install_add_column('ws_tasks', 'parent_task_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('ws_tasks', 'idx_parent', "INDEX idx_parent (parent_task_id)");

	install_note('Workspace: an item of a task\'s own checklist can be made a task of its own, a sub-task; the item then follows that task. Nothing changes in existing tasks.', 'work');

}

// 11.0.312 - Whether a form waits for a reply (includes/fn/custom_form.php,
// pg_cf_awaits_reply_value()). custom_form_pages.awaits_reply: 1 the form's
// submissions wait for a reply, 0 they do not, 2 not chosen, when the form's
// fields decide (a form with a text area waits). The default is 2, so no row
// is rewritten and every form, old or new, starts by that rule. Column
// approved by the owner.
function upgrade_2026_11_0_form_awaits_reply() {

	if (!install_table_exists('custom_form_pages')) {

		install_skipped('custom_form_pages does not exist, skipped');

		return;

	}

	install_add_column('custom_form_pages', 'awaits_reply', "TINYINT NOT NULL DEFAULT 2");

	install_note('Forms: each form gets a place for whether its submissions wait for a reply. Nothing changes yet; every form keeps counting as it does today.', 'work');

}

// 11.0.313 - The pre-order ship date an order line was sold with
// (includes/fn/preorder.php, pg_preorder_line_store()):
// order_items.preorder_date. Checkout writes the product's running
// pre-order date on the line when the order is placed; the order page and
// the receipts read the note from it instead of from today's product. NULL is
// "not sold on pre-order"; lines placed before the step stay NULL (no
// backfill). Column approved by the owner.
function upgrade_2026_11_0_order_item_preorder() {

	install_add_column('order_items', 'preorder_date', "DATE NULL DEFAULT NULL");

	install_note('Orders: each order line now keeps the pre-order date it was sold with, so the order page and receipts keep their pre-order note; earlier orders show none.', 'work');

}

// 11.0.314 - A channel's Data table gets a card in the conversation
// (includes/workspace/wtable_card.php). ws_wtables.card_message_id: the
// message that carries the table's card, 0 none (a table made from the Data
// list, or one whose card message was deleted). No row is rewritten: every
// existing table starts without a card. Column approved by the owner.
function upgrade_2026_11_0_ws_wtable_card() {

	if (!install_table_exists('ws_wtables')) {

		install_skipped('ws_wtables does not exist, skipped');

		return;

	}

	install_add_column('ws_wtables', 'card_message_id', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Workspace: a channel\'s data table can show a card in the conversation. Existing tables keep working as they do.', 'work');

}

// 11.0.315 - A change an assistant's job writes itself
// (includes/workspace/assist_jobs.php, assist_site.php).
// ws_ai_changes.applied_by_kind gains 'assist' beside 'user' and 'app'. The
// enum is widened from what is there, never narrowed, so a value a later
// release added is kept; existing rows keep their value.
function upgrade_2026_11_0_ws_assist_applied_kind() {

	$kind = install_column_info('ws_ai_changes', 'applied_by_kind');

	if (!is_array($kind)) {

		install_skipped('ws_ai_changes.applied_by_kind does not exist, skipped');

	} elseif (stripos((string) $kind['Type'], "'assist'") === false) {

		preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", (string) $kind['Type'], $matches);
		$values = array();

		foreach ($matches[1] as $value) {
			$values[] = "'" . $value . "'";
		}

		$values[] = "'assist'";

		$default = ((string) $kind['Default'] !== '') ? (string) $kind['Default'] : 'user';

		install_modify_column('ws_ai_changes', 'applied_by_kind', "ENUM(" . implode(',', $values) . ") NOT NULL DEFAULT '" . $default . "'");

	}

	install_note('Workspace: the journal of record changes can tell a change an assistant\'s job in a flow wrote. Existing changes keep their value.', 'work');

}

// 11.0.316 - ERP exchange rates keep eight decimals (includes/erp/money.php,
// erp_rate_text()). The exchange_rate column of the six tables that carry a
// document's or a ledger row's rate goes from DECIMAL(15,6) to DECIMAL(18,8),
// the scale of currency_rates.rate and orders.charged_rate, so a weak currency
// against a strong home currency (IDR in USD, 0.00006130) is no longer cut to
// 0.000061. Stored rows keep the six decimals they were saved with; nothing
// is rewritten. A column that is already DECIMAL(18,8) is skipped, so a rerun
// copies no table. A precision change copies the table where the server
// cannot change it in place, so the step pauses before a table once the
// pass's budget is spent.
function upgrade_2026_11_0_erp_rate_decimals() {

	$tables = array('erp_invoices', 'erp_quotes', 'erp_purchase_orders', 'erp_expenses', 'erp_account_transactions', 'erp_cash_transactions');

	foreach ($tables as $table) {

		$column = install_column_info($table, 'exchange_rate');

		if (!is_array($column)) {

			install_skipped($table . '.exchange_rate does not exist, skipped');

			continue;

		}

		if (strtolower(str_replace(' ', '', (string) $column['Type'])) === 'decimal(18,8)') {

			install_skipped($table . '.exchange_rate already keeps eight decimals');

			continue;

		}

		if (install_pass_spent()) {

			install_pause(lang(array('string' => 'ERP: exchange rates are being widened; {var:1} follows in the next pass', 'vars' => $table)));

		}

		install_modify_column($table, 'exchange_rate', "DECIMAL(18,8) NOT NULL DEFAULT 1.00000000");

	}

	install_note(lang('Exchange rates now keep eight decimals. Rates saved before stay as they are.'));

}

// 11.0.317 - A channel's own task fields (includes/workspace/task_fields.php).
// ws_channel_task_fields is shaped as ws_wtable_columns with channel_id for
// table_id: a channel's fields in order, type one of the workflow tables'
// simple types and options a JSON object of what that type takes; "On the
// card" is the key card of options. ws_tasks.fields holds a task's values,
// one JSON object by field id as a workflow table row's cells. Both stay
// empty until a channel defines a field. Table and column approved by the
// owner.
function upgrade_2026_11_0_ws_task_fields() {

	install_create_table('ws_channel_task_fields', "CREATE TABLE ws_channel_task_fields (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		channel_id   INT UNSIGNED NOT NULL DEFAULT 0,
		name         VARCHAR(255) NOT NULL DEFAULT '',
		type         VARCHAR(16) NOT NULL DEFAULT 'text',
		options      TEXT NULL,
		position     INT UNSIGNED NOT NULL DEFAULT 0,
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_channel (channel_id, position)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	if (!install_table_exists('ws_tasks')) {

		install_skipped('ws_tasks does not exist, skipped');

	} else {

		install_add_column('ws_tasks', 'fields', "MEDIUMTEXT NULL");

	}

	install_note('Workspace: a channel can define its own fields for its tasks, such as a budget or a stage. Existing tasks keep working as they do.', 'work');

}

// 11.0.318 - A read-only share link of a channel's board
// (includes/workspace/share_links_board.php). ws_share_links.kind takes the
// value 'board' (channel_id the channel, message_id 0, item_id the channel's
// id), and show_people says whether the shared page carries the faces of the
// people on the tasks, 0 unless the link's switch was on. The enum is read
// first and every value it holds is kept, so a rerun or a later value is
// never lost; a column already there is left alone. Existing links keep
// their kind and read 0.
function upgrade_2026_11_0_ws_share_links_board() {

	$kind = install_column_info('ws_share_links', 'kind');

	if (!is_array($kind)) {

		install_skipped('ws_share_links.kind does not exist, skipped');

	} elseif (stripos((string) $kind['Type'], "'board'") === false) {

		preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", (string) $kind['Type'], $matches);
		$values = array();

		foreach ($matches[1] as $value) {
			$values[] = "'" . $value . "'";
		}

		$values[] = "'board'";

		$default = ((string) $kind['Default'] !== '') ? (string) $kind['Default'] : 'file';

		install_modify_column('ws_share_links', 'kind', "ENUM(" . implode(',', $values) . ") NOT NULL DEFAULT '" . $default . "'");

	}

	install_add_column('ws_share_links', 'show_people', "TINYINT(1) NOT NULL DEFAULT 0 AFTER item_id");

	install_note('Workspace: a channel\'s board can be shared by a read-only link that ends after 1, 7 or 30 days.', 'work');

}

// 11.0.322 - A gift card names the e-mail campaign that delivers it
// (includes/fn/order_completion.php, pg_order_complete_line_gift_cards()):
// gift_cards.email_campaign_id, 0 none. Cancelling the order pauses a campaign
// not yet sent and restoring the order makes it ready again
// (pg_gift_card_campaign_stop_sql() in includes/fn/ecommerce.php). Cards
// issued before the step keep 0 and are not matched to a campaign. Column
// approved by the owner.
function upgrade_2026_11_0_gift_card_campaign() {

	install_add_column('gift_cards', 'email_campaign_id', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note(lang('Cancelling an order now stops its gift card e-mails that were not sent yet.'));

}

// 11.0.324 - When an account's e-mail address was proven
// (includes/fn/signin.php, pg_signin_address_tie_plan()):
// user.user_email_verified_at, 0 not proven, 1 the account existed before
// this step, a later value the time it was proven (a provider vouched for
// it). Added with the default 1, so every account there now reads 1, then
// the default becomes 0, so an account opened afterwards starts unproven. No
// row is updated: a rerun finds the column and the default already 0 and
// leaves accounts opened in between at 0. A change of address sets it back
// to 0 (pg_user_reset_link_clear_sql()). Column approved by the owner.
function upgrade_2026_11_0_user_email_verified() {

	install_add_column('user', 'user_email_verified_at', "INT UNSIGNED NOT NULL DEFAULT 1");

	$column = install_column_info('user', 'user_email_verified_at');

	if (is_array($column) && ((string) $column['Default'] !== '0')) {

		install_modify_column('user', 'user_email_verified_at', "INT UNSIGNED NOT NULL DEFAULT 0");

	}

	install_note('Accounts: each account records when its e-mail address was confirmed by a sign-in provider; existing accounts are counted as they are.', 'work');

}

// 11.0.323 - A person's talk with an assistant
// (includes/workspace/assistant_talk.php). ws_channels.kind takes the value
// 'assistant': a talk is a conversation of that kind whose one member is the
// person, its lines ws_messages rows. ws_channels.assistant names the
// assistant ('ai' Pinegrap AI, 'claude' Claude; '' on every other channel)
// and assistant_compact_tokens the size at which the talk is compressed by
// itself, 0 for the default. ws_messages.asked_place is the short tag of
// the screen or record a line was asked from, '' for none.
// user.use_assistants is the switch "May use assistants", 1 for every
// existing person with no data update. ws_assistant_memory_choices keeps a
// person's choice, for a channel and an assistant, whether the assistant
// may remember their talk there. The enum is read first and every value it
// holds is kept; every other statement is a guarded add, so a rerun changes
// nothing.
function upgrade_2026_11_0_ws_assistant_talk() {

	$kind = install_table_exists('ws_channels') ? install_column_info('ws_channels', 'kind') : null;

	if (!is_array($kind) || !install_table_exists('ws_messages')) {

		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'ws_channels.kind')));

		return;

	}

	if (strpos((string) $kind['Type'], "'assistant'") === false) {

		preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", (string) $kind['Type'], $matches);
		$values = array();

		foreach ($matches[1] as $value) {
			$values[] = "'" . $value . "'";
		}

		$values[] = "'assistant'";

		$default = ((string) $kind['Default'] !== '') ? (string) $kind['Default'] : 'public';

		install_modify_column('ws_channels', 'kind', "ENUM(" . implode(',', $values) . ") NOT NULL DEFAULT '" . $default . "'");

	} else {

		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'ws_channels.kind assistant')));

	}

	install_add_column('ws_channels', 'assistant', "VARCHAR(16) NOT NULL DEFAULT ''");
	install_add_column('ws_channels', 'assistant_compact_tokens', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('ws_messages', 'asked_place', "VARCHAR(100) NOT NULL DEFAULT ''");
	install_add_column('user', 'use_assistants', "TINYINT UNSIGNED NOT NULL DEFAULT 1");

	install_create_table('ws_assistant_memory_choices', "CREATE TABLE ws_assistant_memory_choices (
		channel_id   INT UNSIGNED NOT NULL DEFAULT 0,
		user_id      INT UNSIGNED NOT NULL DEFAULT 0,
		assistant    VARCHAR(16) NOT NULL DEFAULT '',
		remember     TINYINT UNSIGNED NOT NULL DEFAULT 0,
		chosen_at    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (channel_id, user_id, assistant)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: the tables are ready for each person\'s own talk with Pinegrap AI and Claude, which only that person reads. Every person may use the assistants until an administrator switches it off for them.', 'work');

}

// 11.0.325 - The part of an order its gift cards left unpaid
// (includes/fn/order_completion.php, pg_order_complete_gift_cards()):
// orders.gift_card_short, minor units, 0 none. Above 0 the order waits as
// awaiting payment (pg_order_awaiting_payment()) until the store records the
// payment, which sets it back to 0 (pg_order_gift_card_short_paid()). Orders
// placed before the step keep 0. Column approved by the owner.
function upgrade_2026_11_0_order_gift_card_short() {

	install_add_column('orders', 'gift_card_short', "BIGINT UNSIGNED NOT NULL DEFAULT 0");

	install_note(lang('An order whose gift card held less than expected now waits for payment and shows the missing amount.'));

}

// 11.0.326 - The line a talk with an assistant is compressed up to
// (includes/workspace/assistant_talk_told.php, ws_talk_compress()):
// ws_channels.assistant_compact_after, the id of the last message whose
// turns are told to the assistant one line each; 0 when the talk was never
// compressed. A guarded add, so a rerun changes nothing; no data update.
function upgrade_2026_11_0_ws_talk_compact_after() {

	if (!install_table_exists('ws_channels')) {

		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'ws_channels')));

		return;

	}

	install_add_column('ws_channels', 'assistant_compact_after', "INT UNSIGNED NOT NULL DEFAULT 0");

}

// 11.0.327 - The input tokens a provider read from its prompt cache
// (includes/workspace/agent_activity.php, ws_ai_usage_tokens()):
// tokens_cached beside tokens_in and tokens_out in ws_ai_requests and
// ws_assist_jobs. tokens_in keeps holding everything that was sent, the
// cached part included; tokens_cached is that part. Rows that exist read 0.
// Guarded adds, so a rerun changes nothing; no data update.
function upgrade_2026_11_0_ws_ai_tokens_cached() {

	$added = false;

	foreach (array('ws_ai_requests', 'ws_assist_jobs') as $table) {

		if (!install_table_exists($table)) {

			install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => $table)));

			continue;

		}

		install_add_column($table, 'tokens_cached', "INT UNSIGNED NOT NULL DEFAULT 0");
		$added = true;

	}

	if ($added) {

		install_note('Workspace: the tokens an assistant read from the provider\'s cache are counted beside the tokens in and out of each request and job.', 'work');

	}

}

// 11.0.328 - The values of a flow's variables
// (includes/workspace/flow_variables.php; owner, decisions-made-schema-71):
// ws_flow_variables, one row a variable of a published flow: its name and
// kind as the live version declares them, the value now (num_value for a
// number, text_value for a text of up to 255 characters), when it last
// changed and who changed it (changed_by a person, changed_run a run; both 0
// when publishing wrote the start value). A flow declares twenty at most.
// Add and Subtract are one UPDATE of num_value, so two runs at once both
// count. A new table, so a rerun finds it and changes nothing.
function upgrade_2026_11_0_ws_flow_variables() {

	install_create_table('ws_flow_variables', "CREATE TABLE ws_flow_variables (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		flow_id      INT UNSIGNED NOT NULL DEFAULT 0,
		name         VARCHAR(32) NOT NULL DEFAULT '',
		kind         VARCHAR(8) NOT NULL DEFAULT 'number',
		num_value    DECIMAL(24,6) NOT NULL DEFAULT 0,
		text_value   VARCHAR(255) NOT NULL DEFAULT '',
		changed_at   INT UNSIGNED NOT NULL DEFAULT 0,
		changed_by   INT UNSIGNED NOT NULL DEFAULT 0,
		changed_run  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uq_flow_name (flow_id, name)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: flows can keep named values between their runs, which a flow\'s editors see and correct; nothing changes until a flow declares one.', 'work');

}

// volunteer_documents.seen_by and seen_at were created by an earlier form of
// 11.0.270 and never written: an upload leaves them 0 and nothing marks a
// document as seen. 11.0.270 no longer creates them; this step drops them from
// databases that ran the earlier form and does nothing where they are absent.
function upgrade_2026_11_0_volunteer_doc_seen_drop() {

	install_drop_column('volunteer_documents', 'seen_by');
	install_drop_column('volunteer_documents', 'seen_at');

}

// 11.0.330 - A signed-in member's like of a comment (includes/fn/
// comment_likes.php, comment_like.php). comment_likes holds one row a member
// and comment; idx_user finds an account's likes for its data export and its
// deletion. comments.like_count is the number a thread shows, kept with the
// rows so a draw counts nothing. Comments written before this step read 0 and
// no data is moved. The column goes in place where the server can; on a
// comments table left on MyISAM it copies the table, so it waits for the next
// pass once this pass has run a statement and spent its budget, as 11.0.31
// does for the same table.
function upgrade_2026_11_0_comment_likes() {

	install_create_table('comment_likes', "CREATE TABLE comment_likes (
		comment_id        INT UNSIGNED NOT NULL,
		user_id           INT UNSIGNED NOT NULL,
		created_timestamp INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (comment_id, user_id),
		KEY idx_user (user_id, created_timestamp)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	$columns = array(
		'like_count' => "INT UNSIGNED NOT NULL DEFAULT 0",
	);

	if (!install_add_columns_instant('comments', $columns)) {

		foreach ($columns as $column => $definition) {

			if (install_pass_spent() && !install_column_exists('comments', $column)) {

				install_pause(lang(array('string' => 'comments: likes are being added; {var:1} follows in the next pass', 'vars' => $column)));

			}

			install_add_column('comments', $column, $definition);

		}

	}

	install_note('Comments: signed-in members can like comments where a comments widget turns likes on. Existing comments start with no likes.', 'work');

}

// 11.0.331 - A Data table's site access (includes/fn/data_site.php): one
// level per action in site_view, site_add, site_update and site_delete (0
// nobody, 1 named people, 2 every signed-in member, 3 everyone, the last for
// view and add only) and the rules as JSON in site_rules, read in PHP.
// ws_wtable_site_people holds the people chosen by name, one row a table,
// action (1 view, 2 add, 3 update, 4 delete) and account; idx_user finds an
// account's rows when it is deleted. Every table starts closed: the four
// levels 0, the rules NULL, and no data is moved. ws_wtables is one row a
// table, so a copy where the server cannot add in place is short.
function upgrade_2026_11_0_ws_wtable_site_access() {

	$columns = array(
		'site_view'    => "TINYINT UNSIGNED NOT NULL DEFAULT 0",
		'site_add'     => "TINYINT UNSIGNED NOT NULL DEFAULT 0",
		'site_update'  => "TINYINT UNSIGNED NOT NULL DEFAULT 0",
		'site_delete'  => "TINYINT UNSIGNED NOT NULL DEFAULT 0",
		'site_rules'   => "MEDIUMTEXT NULL",
	);

	if (!install_add_columns_instant('ws_wtables', $columns)) {

		foreach ($columns as $column => $definition) {

			install_add_column('ws_wtables', $column, $definition);

		}

	}

	install_create_table('ws_wtable_site_people', "CREATE TABLE ws_wtable_site_people (
		table_id INT UNSIGNED NOT NULL,
		action   TINYINT UNSIGNED NOT NULL,
		user_id  INT UNSIGNED NOT NULL,
		PRIMARY KEY (table_id, action, user_id),
		KEY idx_user (user_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Data tables: each table can be opened to the site for viewing, adding, updating and deleting rows. Every table starts closed to the site.', 'work');

}

// 11.0.332 - The channels of a person who is gone, once for what happened
// before a deleted, disabled or taken out account started to leave its lines
// (includes/workspace/channel_gone.php). Memberships of accounts deleted
// before are taken away without a line; a channel whose owner is gone passes
// to the member of the team in it longest, with the line, and the new owner
// gets the owner notification with no push. No schema changes. A rerun finds
// only the channels nobody of the team could take over and changes nothing.
function upgrade_2026_11_0_ws_channel_owner_gone() {

	if (!install_table_exists('ws_channel_members') || !install_table_exists('ws_profiles')) {
		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'ws_channel_members')));

		return;
	}

	// A channel passes only to one of its members. A new installation has
	// none, and all of the Workspace's files on top of an installation do not
	// fit the 128 MB of a server without OPcache.
	if ((int) db_value("SELECT 1 FROM ws_channel_members LIMIT 1") !== 1) {
		install_skipped(lang('Workspace: no channel whose owner is gone left to pass on'));

		return;
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

	if (!ws_ready(true)) {
		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'ws_messages')));

		return;
	}

	$passed = ws_channels_owner_gone_pass();

	if ($passed > 0) {
		install_ran(lang(array('string' => 'Workspace: {var:1} channels whose owner is gone passed to a member of the team', 'vars' => $passed)));
		install_note(lang('Workspace: channels whose owner has left now belong to the member who has been there longest, and say so.'));
	} else {
		install_skipped(lang('Workspace: no channel whose owner is gone left to pass on'));
	}

}

// 11.0.333 - A store currency's rate keeps eight decimals
// (includes/fn/store_currencies.php, PG_STORE_CURRENCY_RATE_DECIMALS).
// currencies.exchange_rate goes from DECIMAL(10,5) to DECIMAL(18,8), the
// scale of currency_rates.rate and orders.charged_rate, so a strong currency
// on a store whose base is a weak one (EUR on a VND store, 0.0000363) is no
// longer rounded to 0.00004, and a rate under 0.000005 can be kept at all.
// Stored rates are not rewritten: they gain the precision when they are
// saved or refreshed next. A column that is already DECIMAL(18,8) is
// skipped, so a rerun changes nothing. The table holds a handful of rows.
function upgrade_2026_11_0_currency_rate_decimals() {

	$column = install_column_info('currencies', 'exchange_rate');

	if (!is_array($column)) {

		install_skipped('currencies.exchange_rate does not exist, skipped');

		return;

	}

	if (strtolower(str_replace(' ', '', (string) $column['Type'])) === 'decimal(18,8)') {

		install_skipped('currencies.exchange_rate already keeps eight decimals');

		return;

	}

	install_modify_column('currencies', 'exchange_rate', "DECIMAL(18,8) NOT NULL DEFAULT 0");

	install_note('Store: currency exchange rates keep eight decimals. Saved rates gain the precision at their next update.', 'work');

}

// 11.0.334 - The bell rows of a record that was deleted
// (includes/fn/notification_records.php). Every path that deletes a
// submitted form, an order, a comment or a product now deletes its bell rows
// and their read marks; before, they stayed, raised the unread count and
// opened a record that was gone. This removes the rows left by those earlier
// deletes: only a row whose action binds it to a record and whose record no
// longer exists, then the read marks of rows that no longer exist. Data only,
// no schema change; a second run finds nothing.
function upgrade_2026_11_0_bell_rows_record_gone() {

	if (!install_table_exists('notifications')) {
		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'notifications')));

		return;
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');

	$kinds = array('form_id', 'order_id', 'comment_id', 'product_id');
	$tables = array();

	foreach (array_intersect_key(pg_notification_record_kinds(), array_flip($kinds)) as $kind) {
		if (install_table_exists($kind['table'])) {
			$tables[] = $kind['table'];
		}
	}

	$removed = 0;

	foreach (pg_notification_record_orphan_sql($tables, install_table_exists('notification_reads'), $kinds) as $sql) {
		if (db_q($sql) !== false) {
			$removed += max(0, (int) mysqli_affected_rows(db::$con));
		}
	}

	if ($removed > 0) {
		install_ran(lang(array('string' => 'Notifications: {var:1} bell rows and read marks of deleted records removed', 'vars' => $removed)));
		install_note(lang('The bell no longer lists orders, comments and submissions that were deleted.'));
	} else {
		install_skipped(lang('Notifications: no bell row of a deleted record left'));
	}

}

// 11.0.335 - The bell rows whose reference_id names a record that was
// deleted (includes/fn/notification_records.php): a booking (a "move not
// kept" row), a release bundle, a page (a content change waiting), a
// prototype comment or verdict, a launch summary line. Every path that
// deletes one now deletes its rows and their read marks; this removes the
// rows left by earlier deletes, then the read marks of rows that no longer
// exist. Data only, no schema change; a second run finds nothing.
function upgrade_2026_11_0_bell_rows_reference_gone() {

	if (!install_table_exists('notifications') || !install_column_exists('notifications', 'reference_id')) {
		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'notifications.reference_id')));

		return;
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');

	$kinds = array('booking', 'bundle', 'page', 'prototype_comment', 'prototype_verdict', 'launch_line');
	$tables = array();

	foreach (array_intersect_key(pg_notification_record_kinds(), array_flip($kinds)) as $kind) {
		if (install_table_exists($kind['table'])) {
			$tables[] = $kind['table'];
		}
	}

	$removed = 0;

	foreach (pg_notification_record_orphan_sql($tables, install_table_exists('notification_reads'), $kinds) as $sql) {
		if (db_q($sql) !== false) {
			$removed += max(0, (int) mysqli_affected_rows(db::$con));
		}
	}

	if ($removed > 0) {
		install_ran(lang(array('string' => 'Notifications: {var:1} bell rows and read marks of deleted bookings, bundles, pages, prototype comments and summary lines removed', 'vars' => $removed)));
	} else {
		install_skipped(lang('Notifications: no bell row of a deleted booking, bundle, page, prototype comment or summary line left'));
	}

}

// 11.0.336 - The lead and customer rows of the contacts passed over before
// the first act rules were fixed (includes/fn/lead_touch.php): a form a
// staff booking or an unpaid deposit booking had refused, which now counts
// as an earlier act of its own, and the customer whose first order was a
// counter sale or a marketplace order, which never asked. For each contact
// with a tied visit and no lead row or no customer row, its first act of
// that kind is judged as of that act's moment and the row written with it
// (pg_lead_repair_contact()). Rows only, no schema change; a second run
// finds every row in place.
//
// forms and orders have no index on their contact, so each is read once a
// pass by its primary key in windows, keeping every wanted contact's first
// form or order; bookings and invoices are read per batch of contacts by
// their indexes. The contacts are judged in id order, and the config_text row
// lead_repair keeps the last one and the rows written, 'done' at the end: a
// pass goes on after it, and a pass of a later step or a rerun reads nothing.
function upgrade_2026_11_0_lead_repair() {

	if (!install_table_exists('lead_visits') || !install_table_exists('contact_journey') || !install_table_exists('config_text') || !function_exists('pg_lead_repair_contact')) {

		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'lead_visits')));

		return;

	}

	$kept = install_place('lead_repair');

	if ($kept === 'done') {

		install_skipped(lang('Lead sources: every contact with a tied visit before its first act already has its row'));

		return;

	}

	$kept = json_decode($kept, true);
	$place = array('after' => (int) ($kept['after'] ?? 0), 'lead' => (int) ($kept['lead'] ?? 0), 'customer' => (int) ($kept['customer'] ?? 0), 'again' => !empty($kept['again']));

	// The contacts still lacking a row, read in batches of contact ids.
	$wanted = array();
	$after = $place['after'];

	do {

		$batch = pg_lead_repair_wanted($after, 1000);
		$wanted += $batch['wanted'];
		$after = $batch['last'];

	} while ($after > 0);

	$found = $wanted ? upgrade_2026_11_0_lead_repair_found($wanted) : array();

	// Each contact judged and written, in batches of contacts.
	$ids = array_keys($wanted);
	sort($ids);

	$since = install_pass_seconds();
	$judged = false;

	foreach (array_chunk($ids, 200) as $chunk) {

		// A pass that has judged a batch and used its budget stops before
		// the next one.
		if ($judged && install_slice_spent($since)) {

			install_place_keep('lead_repair', json_encode($place));

			install_pause(lang(array('string' => 'Lead sources: writing the rows of the contacts passed over, up to contact {var:1}', 'vars' => $place['after'])));

		}

		$records = pg_lead_repair_rows($chunk);

		foreach ($chunk as $contact_id) {

			foreach (pg_lead_repair_contact($contact_id, $wanted[$contact_id], array_merge($records[$contact_id] ?? array(), array_values($found[$contact_id] ?? array()))) as $kind => $verdict) {

				if ($verdict === 'mark') {

					$place[($kind === PG_LEAD_JOURNEY_LEAD) ? 'lead' : 'customer']++;

				}

				$place['again'] = $place['again'] || in_array($verdict, array('busy', 'not_ready'), true);

			}

			$place['after'] = $contact_id;

		}

		$judged = true;

	}

	// A contact another request held is judged again by the next run.
	install_place_keep('lead_repair', $place['again'] ? '' : 'done');

	if (($place['lead'] + $place['customer']) > 0) {

		install_ran(lang(array('string' => 'Lead sources: {var:1} lead rows and {var:2} customer rows of contacts passed over written', 'vars' => array($place['lead'], $place['customer']))));

		install_note(lang('Lead sources: contacts from staff bookings, counter sales and marketplace orders now count in the report.'));

	} elseif (!$wanted) {

		install_skipped(lang('Lead sources: no contact with a tied visit lacks its lead or customer row'));

	} else {

		install_skipped(lang('Lead sources: every contact with a tied visit before its first act already has its row'));

	}

}

// The first complete form and the first complete order of each wanted contact:
// contact id => form, order => the record as pg_lead_repair_act() reads it.
function upgrade_2026_11_0_lead_repair_found($wanted) {

	$kinds = array('form' => PG_LEAD_JOURNEY_LEAD, 'order' => PG_LEAD_JOURNEY_CUSTOMER);
	$found = array();

	foreach (array('form' => 'forms', 'order' => 'orders') as $act => $table) {

		$max = (int) db_value("SELECT MAX(id) FROM `$table`");

		for ($from = 0; $from < $max; $from += 20000) {

			foreach (pg_lead_repair_slice($act, $from, $from + 20000) as $row) {

				$contact_id = (int) $row['contact_id'];

				if (empty($wanted[$contact_id][$kinds[$act]])) {

					continue;

				}

				$kept = $found[$contact_id][$act] ?? null;

				$first = pg_lead_repair_first($kinds[$act], $kept ? array($kept, $row) : array($row));

				if ($first !== null) {

					$found[$contact_id][$act] = array('act' => $act, 'id' => $first['id'], 'status' => 'complete', 'complete' => 1, 'at' => $first['at']);

				}

			}

		}

	}

	return $found;

}

// When a marketplace category's attribute list was last read. Attributes are
// cached as rows of marketplace_category_attributes, so a category that asks
// for nothing left no row behind and could not be told from one never read:
// its articles waited for answers forever and the marketplace was asked again
// at every listing. 0 means never read; rows cached before this column still
// answer on their own, so running sites start at 0 and lose nothing.
function upgrade_2026_11_0_mp_category_attributes_read() {

	install_add_column('marketplace_categories', 'attributes_read_timestamp', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Marketplaces: a category that asks for no attributes no longer leaves its articles waiting for answers.', 'work');

}

// 11.0.338 - A Workspace task goes to a bin before it is deleted for good
// (includes/fn/ws_task_bin.php). ws_tasks.deleted_at holds when it was
// deleted, 0 for a live task; every reader of the table adds
// ws_task_live_sql(), and the workspace's recurring job deletes a binned
// task for good after the site's Recycle Bin days. Existing tasks read 0 and
// stay live; a column already there is left alone.
function upgrade_2026_11_0_ws_task_deleted_at() {

	if (!install_table_exists('ws_tasks')) {

		install_skipped('ws_tasks does not exist, skipped');

	} else {

		install_add_column('ws_tasks', 'deleted_at', "INT UNSIGNED NOT NULL DEFAULT 0");

	}

	install_note(lang('Workspace: a deleted task can be brought back from the Recycle Bin.'));

}

/**
 * 2026.11.0 step 11.0.339: a Board card keeps the place it is dropped at.
 * ws_tasks.board_position is the card's place in its column on its channel's
 * Board, the same for every reader; ws_task_assignees.position is the
 * assignee's own place for the task under "Mine" on My Tasks. 0 means never
 * placed by hand, so every board looks as before until a card is dropped.
 * No index: a column's cards are ordered in PHP.
 */
function upgrade_2026_11_0_ws_board_card_order() {

	if (!install_table_exists('ws_tasks')) {

		install_skipped('ws_tasks does not exist, skipped');

	} else {

		install_add_column('ws_tasks', 'board_position', "INT UNSIGNED NOT NULL DEFAULT 0");

	}

	if (!install_table_exists('ws_task_assignees')) {

		install_skipped('ws_task_assignees does not exist, skipped');

	} else {

		install_add_column('ws_task_assignees', 'position', "INT UNSIGNED NOT NULL DEFAULT 0");

	}

	install_note('Workspace: a card dropped between two others on a channel\'s Board keeps that place. Existing boards keep their order until a card is dropped.', 'work');

}

// 11.0.340 - Saved designs get the corrected rules of the ready-made blocks
// (Museum, Restaurant, Wedding, Photo): a User Styles rule that is still byte
// for byte the old text becomes the block's rule of today, a rule changed by
// hand stays. Data only; a later correction adds its old text to the list in
// the module and a step like this one with a label of its own.
function upgrade_2026_11_0_block_rule_fixes() {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_block_rule_fixes.php');
	pg_designer_block_rule_fixes_run();

}

// 11.0.341 - The primary key of perf_stats starts with the hour:
// (hour_start, bucket_key) in place of (bucket_key, hour_start). bucket_key is
// a hash, so one hour's buckets lay all over the table and a report of the
// last day read most of its pages; now they lie together. idx_hour goes, the
// key covers it. Both changes are one ALTER, so the table (up to
// PERF_MONITOR_MAX_ROWS rows) is rebuilt once. The two columns are unique
// together as before: no row is changed or lost. The key's present order is
// read first, so a table that already has the new key is not rebuilt.
function upgrade_2026_11_0_perf_stats_key() {

	if (!install_table_exists('perf_stats')) {

		install_skipped(lang(array('string' => 'table {var:1} does not exist, skipped', 'vars' => 'perf_stats')));

		return;

	}

	$key = array();

	foreach ((array) db_items("SHOW INDEX FROM perf_stats WHERE Key_name = 'PRIMARY'") as $row) {

		$key[(int) $row['Seq_in_index']] = (string) $row['Column_name'];

	}

	if (isset($key[1]) && ($key[1] === 'hour_start')) {

		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'perf_stats PRIMARY (hour_start)')));

		// Left behind only where the key was changed by hand.
		install_drop_index('perf_stats', 'idx_hour');

		return;

	}

	if (install_pass_spent()) {

		install_pause(lang('perf_stats: the new key of the performance statistics follows in the next pass'));

	}

	$changes = array();

	if (count($key) > 0) {

		$changes[] = 'DROP PRIMARY KEY';

	}

	$changes[] = 'ADD PRIMARY KEY (hour_start, bucket_key)';

	if (install_index_exists('perf_stats', 'idx_hour')) {

		$changes[] = 'DROP INDEX idx_hour';

	}

	db("ALTER TABLE perf_stats " . implode(', ', $changes));

	install_ran(lang(array('string' => '{var:1} changed', 'vars' => 'perf_stats PRIMARY')));

	install_note(lang('Performance statistics are stored in the order of their hours, so the last days are read from fewer places on the disk. No record is changed.'), 'work');

}

// 11.0.342 - Three indexes for reads that walked a whole table or every mail
// of a conversation. ws_mail_items.idx_conversation_direction finds the newest
// incoming mail of a conversation, the menu's unread count
// (ws_mail_unread_count(), on every panel page of a mail reader);
// idx_conversation stays for the reads that take both directions in order.
// idx_box_blocked serves the Blocked e-mail view (ws_mail_blocked_items()).
// aclfolder.idx_user_folder serves a person's folder rights; the table had no
// index. It is not UNIQUE: two rows for one person and folder may exist. No
// column and no row is changed. An index already there is never waited for;
// one that is missing waits for the next pass once this one's budget is spent.
function upgrade_2026_11_0_screen_read_indexes() {

	$indexes = array(
		array('ws_mail_items', 'idx_conversation_direction', 'INDEX idx_conversation_direction (conversation_id, direction, id)'),
		array('ws_mail_items', 'idx_box_blocked', 'INDEX idx_box_blocked (box_id, blocked_at)'),
		array('aclfolder', 'idx_user_folder', 'INDEX idx_user_folder (aclfolder_user, aclfolder_folder)'),
	);

	foreach ($indexes as $index) {

		if (!install_table_exists($index[0])) {

			install_skipped(lang(array('string' => 'table {var:1} does not exist, skipped', 'vars' => $index[0])));

			continue;

		}

		if (install_pass_spent() && !install_index_exists($index[0], $index[1])) {

			install_pause(lang(array('string' => 'The index {var:1} follows in the next pass', 'vars' => $index[0] . '.' . $index[1])));

		}

		install_add_index($index[0], $index[1], $index[2]);

	}

	install_note(lang('The unread e-mail count, the Blocked e-mail view and the folder rights of a person are read through indexes of their own. No record is changed.'), 'work');

}

// 11.0.343 - The list of 11.0.340 once more, for the sites that ran that step
// before it held the rules corrected earlier: the Campsite marker, plot and
// area, the Construction stages, the Clinic rota, the Film Studio player, the
// Bakery cake and the App Studio switch. Data only, and a rule changed by hand
// stays, as in 11.0.340; where that step has just run, nothing is left to do.
function upgrade_2026_11_0_block_rule_fixes_earlier() {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_block_rule_fixes.php');
	pg_designer_block_rule_fixes_run();

}

// 11.0.344 - The returns of an invoice are found through an index: every read
// of what was given back asks by parent_invoice_id, which had none, so each
// one read the whole table. The index also holds the columns those reads
// filter by and sum (doc_type, status, grand_total), so they never open the
// invoice itself. No column and no row is changed. The index is waited for
// only while it is missing and this pass's budget is spent.
function upgrade_2026_11_0_erp_returns_index() {

	if (!install_table_exists('erp_invoices')) {

		install_skipped(lang(array('string' => 'table {var:1} does not exist, skipped', 'vars' => 'erp_invoices')));

		return;

	}

	if (install_pass_spent() && !install_index_exists('erp_invoices', 'idx_parent_invoice')) {

		install_pause(lang(array('string' => 'The index {var:1} follows in the next pass', 'vars' => 'erp_invoices.idx_parent_invoice')));

	}

	install_add_index('erp_invoices', 'idx_parent_invoice', 'INDEX idx_parent_invoice (parent_invoice_id, doc_type, status, grand_total)');

	install_note(lang('The returns of an ERP invoice are read through an index of their own. No record is changed.'), 'work');

}

// 11.0.345 - A new account never takes a number used before: the highest
// number the database knows is kept in the config_text row
// user_number_highest, which pg_user_insert() (includes/fn/user_number.php)
// raises with every account. Only that row is written, and a value already
// kept stays. The tables are read whole, so the step starts in a pass of its
// own once this one's budget is spent.
function upgrade_2026_11_0_user_number() {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_number.php');

	if (pg_user_number_kept() > 0) {

		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'config_text ' . PG_USER_NUMBER_ROW)));

		return;

	}

	if (install_pass_spent()) {

		install_pause(lang('The highest account number is read in the next pass'));

	}

	$found = pg_user_number_found();

	if (($found > 0) && pg_config_text_save(PG_USER_NUMBER_ROW, (string) $found)) {

		install_ran(lang('A new account never takes a number used before. No account is changed.'));

	}

}

// Makes columns of a table wider in one ALTER, so the table is rebuilt once at
// most. $widths: column => the characters a VARCHAR is to hold, or 'bigint' for
// a whole number. Each column keeps its own collation (and with it its
// character set), sign, NULL, default and comment, read from the table. One
// already that wide, or of another type (a TEXT, a DECIMAL set by hand), is
// passed, so a second run sends nothing.
function upgrade_2026_11_0_widen_columns($table, $widths) {

	if (!install_table_exists($table)) {

		install_skipped(lang(array('string' => 'table {var:1} does not exist, skipped', 'vars' => $table)));

		return;

	}

	$columns = array();

	foreach ((array) db_items("SHOW FULL COLUMNS FROM " . install_quote_name($table) . " WHERE Field IN ('" . implode("', '", array_keys($widths)) . "')") as $row) {

		$columns[(string) $row['Field']] = $row;

	}

	$changes = array();

	foreach ($widths as $name => $width) {

		if (!isset($columns[$name])) {

			install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => $table . '.' . $name)));

			continue;

		}

		$column = $columns[$name];

		$definition = '';

		if ($width === 'bigint') {

			// MySQL 8.0.19 and later give no display width: "int".
			if (preg_match('/^(?:tiny|small|medium)?int(?:\(\d+\))?( unsigned)?$/i', (string) $column['Type'], $match)) {

				$definition = 'BIGINT' . (isset($match[1]) ? ' UNSIGNED' : '');

			}

		} elseif (preg_match('/^varchar\((\d+)\)/i', (string) $column['Type'], $match) && ((int) $match[1] < $width)) {

			$definition = 'VARCHAR(' . $width . ')';

			if ((string) $column['Collation'] !== '') {

				$definition .= ' COLLATE ' . $column['Collation'];

			}

		}

		if ($definition === '') {

			install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => $table . '.' . $name . ' (' . $column['Type'] . ')')));

			continue;

		}

		$nullable = (strtoupper((string) $column['Null']) === 'YES');

		$definition .= $nullable ? ' NULL' : ' NOT NULL';

		// No default on a NOT NULL column stays no default.
		if ($column['Default'] !== null) {

			$definition .= " DEFAULT '" . e($column['Default']) . "'";

		} elseif ($nullable) {

			$definition .= ' DEFAULT NULL';

		}

		if ((string) ($column['Comment'] ?? '') !== '') {

			$definition .= " COMMENT '" . e($column['Comment']) . "'";

		}

		$changes[$name] = 'MODIFY ' . install_quote_name($name) . ' ' . $definition;

	}

	if (count($changes) == 0) {

		return;

	}

	if (install_pass_spent()) {

		install_pause((count(preg_grep('/address_[12]$/', array_keys($changes), PREG_GREP_INVERT)) == 0)
			? lang(array('string' => 'The longer address lines of {var:1} follow in the next pass', 'vars' => $table))
			: lang(array('string' => 'The wider columns of {var:1} follow in the next pass', 'vars' => $table)));

	}

	db("ALTER TABLE " . install_quote_name($table) . " " . implode(', ', $changes));

	install_schema_changed($table);

	install_ran(lang(array('string' => '{var:1} changed', 'vars' => $table . '.' . implode(', ', array_keys($changes)))));

}

// 11.0.346 - Address 1 and Address 2 of the orders, the recipients, the
// address book and the contacts hold 255 characters: a street address longer
// than the old 50 had to be split by hand. Ten columns, one ALTER a table, so
// each table is rebuilt once at most. Each column keeps its own collation (and
// with it its character set), NULL, default and comment, read from the table.
// None of them is in an index. A column already that wide, or made a TEXT, is
// passed. pg_address_line_length() answers 255 once all ten are in place.
// The amounts and the texts of orders and ship_tos that 11.0.460 and 11.0.461
// widen go with them, so a site that comes from a released version copies the
// two tables once for all three steps. A column of a later step is not there
// yet; that step creates it wide.
function upgrade_2026_11_0_address_line_widths() {

	$tables = array(
		'orders'       => array('billing_address_1', 'billing_address_2'),
		'ship_tos'     => array('address_1', 'address_2'),
		'address_book' => array('address_1', 'address_2'),
		'contacts'     => array('business_address_1', 'business_address_2', 'home_address_1', 'home_address_2'),
	);

	$amounts = upgrade_2026_11_0_order_amount_columns();

	$amounts['orders'] += array('subtotal' => 'bigint', 'total' => 'bigint', 'refunded_amount' => 'bigint', 'tax_number' => 32);

	foreach ($tables as $table => $names) {

		$widths = array_fill_keys($names, 255);

		foreach (in_array($table, array('orders', 'ship_tos'), true) ? $amounts[$table] : array() as $column => $width) {

			if (install_column_exists($table, $column)) {

				$widths[$column] = $width;

			}

		}

		upgrade_2026_11_0_widen_columns($table, $widths);

	}

	install_note(lang('Address 1 and Address 2 of the orders, the recipients, the address book and the contacts hold up to 255 characters. No record is changed.'));

}

// 11.0.347 - Live product groups whose own parent is in the Recycle Bin or
// gone are in neither the catalogue tree nor the bin: they go under the root
// group, last in its order, switched on or off as they are. Where they go is
// the restore's answer (pg_catalog_restore_target()), asked only for a group
// whose own parent is not live: asked for one further down it would lift that
// one out of its branch too. The groups below come along; groups in the bin
// are not touched. The maps are kept for the request, so each write asks for
// the parent it read: a second run writes nothing and logs nothing.
function upgrade_2026_11_0_lost_product_groups() {

	if (!install_table_exists('product_groups')) {

		install_skipped(lang(array('string' => 'table {var:1} does not exist, skipped', 'vars' => 'product_groups')));

		return;

	}

	require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

	$live_map = pg_catalog_group_map();

	// Without the bin's columns the filter is empty and both halves are the
	// whole table.
	$binned_map = pg_catalog_recycle_ready() ? pg_catalog_group_map(true) : array();

	$root_id = pg_catalog_group_top_id();

	if (!isset($live_map[$root_id])) {

		install_skipped(lang('No product group had lost its parent group.'));

		return;

	}

	$last = 0;

	foreach ($live_map as $row) {

		if ((int) $row['parent_id'] === $root_id) {

			$last = max($last, (int) $row['sort_order']);

		}

	}

	$names = array();
	$enabled = array();

	foreach ($live_map as $id => $row) {

		$parent_id = (int) $row['parent_id'];

		if (($parent_id === 0) || isset($live_map[$parent_id])) {

			continue;

		}

		$target = pg_catalog_restore_target($id, $live_map, $binned_map, $root_id);

		if ($target['reason'] === '') {

			continue;

		}

		$where = " WHERE id = '" . (int) $id . "' AND parent_id = '" . $parent_id . "'" . pg_catalog_live_filter('product_groups');

		if ((int) db_value("SELECT COUNT(*) FROM product_groups" . $where) === 0) {

			continue;

		}

		// The column's largest number: past it the groups follow by name.
		$last = min(65535, $last + 1);

		db("UPDATE product_groups SET parent_id = '" . (int) $target['id'] . "', sort_order = '" . $last . "', timestamp = UNIX_TIMESTAMP()" . $where);

		$names[] = (string) $row['name'];

		if ((int) $row['enabled'] === 1) {

			$enabled[] = (string) $row['name'];

		}

	}

	if (count($names) == 0) {

		install_skipped(lang('No product group had lost its parent group.'));

		return;

	}

	$root_name = (string) $live_map[$root_id]['name'];

	log_activity(
		lang(array('string' => 'Product groups whose parent group was gone or in the Recycle Bin were put under {var:1}: {var:2} ({var:3}).', 'vars' => array($root_name, count($names), implode(', ', $names))))
		. ' ' . (count($enabled)
			? lang(array('string' => 'Enabled, so each shows in the shop\'s top list: {var:1}.', 'vars' => array(implode(', ', $enabled))))
			: lang('None of them is enabled.')),
		'SYSTEM');

	install_ran(lang(array('string' => 'Product groups whose parent group was gone or in the Recycle Bin are under the root group again: {var:1}. The Site Log names them.', 'vars' => array(count($names)))));

}

// 11.0.348 - The event places an order line got: order_items.places_taken. A
// date can lose its last places while an order waits for its payment, so a
// line may get fewer places than it asked, and a cancel or a refund gives
// back only those. It is the places the line has got so far, those its refunds
// gave back included: a restored order takes its places again and writes the
// figure anew. NULL is "not recorded": a line from before this step, or
// one that takes no place; such a line gives back every place it asked, as
// before. 0 is a line that got none. No row is filled and no key is added.
function upgrade_2026_11_0_places_taken() {

	install_add_column('order_items', 'places_taken', "INT UNSIGNED NULL DEFAULT NULL");

	install_note('Orders: each order line now records how many event places it got, so a cancel or a refund gives back only those; earlier orders are not changed.', 'work');

}

// 11.0.349 - The list of 11.0.340 once more, for the sites that ran 11.0.343
// before it held these texts: the Theatre stage picture keeps its 4 to 3
// shape, and the Campsite marker, the Construction stages and the Courses play
// button read on the primary colour in dark mode without a palette. Data only,
// and a rule changed by hand stays, as in 11.0.340.
function upgrade_2026_11_0_block_rule_fixes_on_primary() {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_block_rule_fixes.php');
	pg_designer_block_rule_fixes_run();

}

// 11.0.350 - The flow that added a Data table row: added_by_flow on
// ws_wtable_rows and on the bin's copy (ws_wtable_row_bin). Only the flow box
// "Add a row to a table" writes it (includes/workspace/steps.php); 0 is every
// other row, and every row from before this step. A form submission deleted by
// its retention rule or by an erasure takes the marked rows that link to it
// (includes/fn/privacy.php). No row is changed and no key is added.
function upgrade_2026_11_0_wtable_row_flow() {

	foreach (array('ws_wtable_rows', 'ws_wtable_row_bin') as $table) {

		if (!install_table_exists($table)) {

			install_skipped(lang(array('string' => 'table {var:1} does not exist, skipped', 'vars' => $table)));

			continue;

		}

		install_add_column($table, 'added_by_flow', "INT UNSIGNED NOT NULL DEFAULT 0");

	}

	install_note(lang('A Data table row that a flow adds for a form submission is deleted with the submission by its retention rule or an erasure. Rows added before are not changed.'), 'work');

}

// 11.0.351 - The shipping address of the order a delivery note is for
// (ship_tos.id): an order sent to several addresses takes a note for each. 0
// is a note bound to no address: typed by hand, for an invoice without an
// order, for an order without an address, or written before this step. No note
// is changed and idx_order serves the look for an order's notes.
function upgrade_2026_11_0_erp_waybill_ship_to() {

	install_add_column('erp_waybills', 'ship_to_id', "INT UNSIGNED NOT NULL DEFAULT 0 AFTER order_id");

	install_note(lang('An order sent to several addresses takes one delivery note for each address. The delivery notes already written are not changed.'));

}

// 11.0.352 - What a sign-in row is for: auth_tokens.kind. 'web' is a website
// session, the only kind so far and the default, so every row there becomes
// one; the storefront API's customer tokens will be rows of another kind. The
// column is no ENUM: a later kind needs no MODIFY on a table every signed-in
// request reads. idx_user_kind serves a person's rows of one kind; idx_user
// stays for ending all of them.
function upgrade_2026_11_0_session_kind() {

	install_add_column('auth_tokens', 'kind', "VARCHAR(16) CHARACTER SET ascii NOT NULL DEFAULT 'web'");
	install_add_index('auth_tokens', 'idx_user_kind', "INDEX idx_user_kind (user_id, kind)");

	install_note(lang('Each sign-in now records that it is a website session. Nobody is signed out.'), 'work');

}

// 11.0.353 - An index on an e-mail campaign's send time
// (email_campaigns.start_time): Communication › Sends reads an automatic
// message with a delay by the day it goes out.
function upgrade_2026_11_0_campaign_start_index() {

	install_add_index('email_campaigns', 'start_time', "INDEX start_time (start_time)");

	install_note(lang('Communication, Sends lists an automatic message with a delay under the day it goes out.'), 'work');

}

// 11.0.354 - A contact nobody asked about campaign e-mail
// (contacts.opt_in_unasked): 1 while the contact's opt_in of 0 was written by
// the code because no screen asked. Such a 0 is no refusal of its address.
// Every row that is there keeps 0 and counts as it did: which of them were
// asked cannot be told.
function upgrade_2026_11_0_contact_unasked() {

	install_add_column('contacts', 'opt_in_unasked', "TINYINT(1) NOT NULL DEFAULT 0 AFTER opt_in");

	install_note(lang('A new contact who has not been asked about campaign e-mail no longer counts as a refusal of its address. The contacts already there are not changed.'));

}

// 11.0.355 - When an install in a subfolder got a session of its own
// (includes/fn/session_install.php): the config_text row
// session_install_since, a UNIX time. For a day after it, a payment started
// before the update is taken over when the visitor comes back from the
// payment service (includes/fn/session_payment_bridge.php). The first time
// stays, so a rerun does not begin the day again. No schema: config_text is
// 11.0.48's.
function upgrade_2026_11_0_session_install() {

	if (!install_table_exists('config_text')) {
		return;
	}

	db_q("INSERT IGNORE INTO config_text (name, value) VALUES ('session_install_since', ?)", array((string) time()));

	install_note(lang('A site in a subfolder now keeps a session of its own: people sign in there once more. A site at the root of its address is not affected.'));

}

// 11.0.356 - A request to activate a membership (membership_activations;
// includes/fn/membership_activation.php), one per contact, until the link of
// its e-mail is pressed: at most 24 hours. user_id is 0, or the account that
// waits for staff because the contact has no address on file; such a row stays
// until they answer. token_hash and refuse_hash are the SHA-256 of the tokens
// in the e-mail's two links, NULL once spent. data is what the form asked
// beside the name and the address, as JSON.
function upgrade_2026_11_0_membership_activations() {

	install_create_table('membership_activations', "CREATE TABLE membership_activations (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		contact_id   INT UNSIGNED NOT NULL DEFAULT 0,
		user_id      INT UNSIGNED NOT NULL DEFAULT 0,
		email        VARCHAR(100) NOT NULL DEFAULT '',
		first_name   VARCHAR(50) NOT NULL DEFAULT '',
		username     VARCHAR(100) NOT NULL DEFAULT '',
		data         TEXT NULL,
		token_hash   CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
		refuse_hash  CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		expires_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_contact (contact_id),
		UNIQUE KEY uniq_token (token_hash),
		UNIQUE KEY uniq_refuse (refuse_hash),
		KEY idx_expires (expires_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('A membership is activated through a link sent to the e-mail address on file. A contact without an address is confirmed on the contact.'));

}

// 11.0.357 - The day the access an order line sold on pre-order gives was
// opened (includes/fn/preorder_access.php): order_items.access_from. NULL on
// such a line is "not out yet"; on every other line it says nothing, the
// access began with the order. The files of pre-orders already sold are open
// since their order, so those lines take the order's day, once, as the
// column is added.
function upgrade_2026_11_0_order_item_access() {

	$new = !install_column_exists('order_items', 'access_from');

	install_add_column('order_items', 'access_from', "DATE NULL DEFAULT NULL");

	if ($new) {

		db("UPDATE order_items
			INNER JOIN orders ON orders.id = order_items.order_id
			SET order_items.access_from = DATE(FROM_UNIXTIME(orders.order_date))
			WHERE (order_items.preorder_date IS NOT NULL) AND (order_items.access_from IS NULL)");

	}

	install_note(lang('A file sold on pre-order opens on the day it is out, and its days of access start on that day. The buyer gets one e-mail then. Files that are open now stay open.'));

}

// 11.0.358 - A currency whose rate the automatic update leaves alone:
// currencies.keep_rate, 1 for a rate the shop keeps by hand. 0 is every
// currency there is, updated as before.
function upgrade_2026_11_0_currency_keep_rate() {

	install_add_column('currencies', 'keep_rate', "TINYINT(3) UNSIGNED NOT NULL DEFAULT 0 AFTER base");

}

// 11.0.359 - How many of a product may be pre-ordered:
// products.preorder_limit. NULL is no limit, as before.
function upgrade_2026_11_0_product_preorder_limit() {

	if (!install_add_columns_instant('products', array('preorder_limit' => "INT UNSIGNED NULL DEFAULT NULL"))) {

		if (install_pass_spent()) {

			install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'products.preorder_limit')));

		}

		install_add_column('products', 'preorder_limit', "INT UNSIGNED NULL DEFAULT NULL");

	}

}

// 11.0.360 - The orders of a contact are found through an index: the
// contact's order list and count, the last order asked about each contact and
// the retention passes read the whole table for them. No row is changed. The
// index is waited for only while it is missing and this pass's budget is
// spent.
function upgrade_2026_11_0_order_contact_index() {

	if (install_pass_spent() && !install_index_exists('orders', 'idx_contact')) {

		install_pause(lang(array('string' => 'The index {var:1} follows in the next pass', 'vars' => 'orders.idx_contact')));

	}

	install_add_index('orders', 'idx_contact', 'INDEX idx_contact (contact_id)');

	install_note(lang('The orders of a contact are read through an index of their own. No record is changed.'), 'work');

}

// 11.0.361 - The language an account's documents are written in:
// erp_accounts.language, a code of site_languages. '' is the site's own
// language, as before.
function upgrade_2026_11_0_erp_account_language() {

	install_add_column('erp_accounts', 'language', "VARCHAR(16) NOT NULL DEFAULT ''");

}

// 11.0.362 - The name and tax number a receipt, a payment, a cheque or a note
// was written to, kept on its own row as an invoice keeps them:
// account_title and account_tax_number on erp_cash_transactions and
// erp_cheques. The columns come empty.
function upgrade_2026_11_0_erp_payment_account_copy() {

	$columns = array(
		'account_title'      => "VARCHAR(255) NOT NULL DEFAULT ''",
		'account_tax_number' => "VARCHAR(32) NOT NULL DEFAULT ''",
	);

	foreach (array('erp_cash_transactions', 'erp_cheques') as $table) {

		if (!install_add_columns_instant($table, $columns)) {

			foreach ($columns as $column => $definition) {

				if (install_pass_spent() && !install_column_exists($table, $column)) {

					install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => $table . '.' . $column)));

				}

				install_add_column($table, $column, $definition);

			}

		}

	}

}

// 11.0.363 - Who a delivery note was written to, kept on the note as an
// invoice keeps it: the columns of erp_invoices under the same names, the
// e-mail address left out. A note from before stays without a copy ('') and
// is read from its account.
function upgrade_2026_11_0_erp_waybill_account_copy() {

	$columns = array(
		'account_title'        => "VARCHAR(255) NOT NULL DEFAULT ''",
		'account_tax_number'   => "VARCHAR(32) NOT NULL DEFAULT ''",
		'account_tax_office'   => "VARCHAR(100) NOT NULL DEFAULT ''",
		'account_address'      => "VARCHAR(255) NOT NULL DEFAULT ''",
		'account_district'     => "VARCHAR(100) NOT NULL DEFAULT ''",
		'account_city'         => "VARCHAR(100) NOT NULL DEFAULT ''",
		'account_state'        => "VARCHAR(100) NOT NULL DEFAULT ''",
		'account_country_code' => "CHAR(2) NOT NULL DEFAULT ''",
		'account_postcode'     => "VARCHAR(20) NOT NULL DEFAULT ''",
	);

	if (!install_add_columns_instant('erp_waybills', $columns)) {

		foreach ($columns as $column => $definition) {

			if (install_pass_spent() && !install_column_exists('erp_waybills', $column)) {

				install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'erp_waybills' . '.' . $column)));

			}

			install_add_column('erp_waybills', $column, $definition);

		}

	}

}

// 11.0.364 - When a product was added: products.created_timestamp, a UNIX
// time. 0 is a product from before this step, whose day nobody recorded.
function upgrade_2026_11_0_product_created() {

	if (!install_add_columns_instant('products', array('created_timestamp' => "INT UNSIGNED NOT NULL DEFAULT 0"))) {

		if (install_pass_spent()) {

			install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'products.created_timestamp')));

		}

		install_add_column('products', 'created_timestamp', "INT UNSIGNED NOT NULL DEFAULT 0");

	}

}

// 11.0.365 - Whether the access a product sells waits for the payment:
// products.access_when_paid. 0 opens it with the order, as before; 1 opens it
// when the order is paid. Every product there is stays at 0; the code that
// makes a new product writes its value.
function upgrade_2026_11_0_product_access_when_paid() {

	if (!install_add_columns_instant('products', array('access_when_paid' => "TINYINT UNSIGNED NOT NULL DEFAULT 0"))) {

		if (install_pass_spent()) {

			install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'products.access_when_paid')));

		}

		install_add_column('products', 'access_when_paid', "TINYINT UNSIGNED NOT NULL DEFAULT 0");

	}

}

// 11.0.366 - The action of a campaign profile and of a campaign is plain
// text: email_campaign_profiles.action and email_campaigns.action, VARCHAR(40)
// with the default each had. The kinds are the list of
// pg_email_campaign_profile_actions(), which the form, the import and the API
// check, so a new kind needs no step. A stored value, '' included, stays as it
// is, and the column keeps its collation and its index. The change copies the
// table, so a spent pass leaves it to the next one. A column that is not an
// ENUM is left alone.
function upgrade_2026_11_0_campaign_action_text() {

	foreach (array('email_campaign_profiles' => 'calendar_event_reserved', 'email_campaigns' => '') as $table => $default) {

		$action = install_table_exists($table) ? db_item("SHOW FULL COLUMNS FROM " . install_quote_name($table) . " WHERE Field = 'action'") : null;

		if (!upgrade_2026_11_0_action_is_enum($action)) {

			install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => $table . '.action VARCHAR')));

			continue;

		}

		if (install_pass_spent()) {

			install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => $table . '.action')));

		}

		$collation = (string) ($action['Collation'] ?? '');

		install_modify_column($table, 'action', "VARCHAR(40)"
			. ((preg_match('/^\w+$/', $collation) === 1) ? ' COLLATE ' . $collation : '')
			. " NOT NULL DEFAULT '" . $default . "'");

	}

}

// Whether the row SHOW COLUMNS gives for a campaign's action column is still a
// list of values. The steps that add a value to the list ask it first: read
// from a text column the list is empty, and a list made from it would turn
// every other stored action to ''.
function upgrade_2026_11_0_action_is_enum($action) {

	return is_array($action) && (stripos((string) ($action['Type'] ?? ''), 'enum(') === 0);

}

// 11.0.367 - When a comment was announced to its topic's author and followers:
// comments.announced_timestamp, 0 for one not announced yet. Every comment
// published at the update takes the time it was written, so an old reply
// hidden and shown again counts as announced; one waiting for approval stays
// 0. The column goes in place where the server can, else it copies the table,
// as 11.0.330 does.
function upgrade_2026_11_0_comment_announced() {

	$columns = array(
		'announced_timestamp' => "INT UNSIGNED NOT NULL DEFAULT 0",
	);

	if (!install_add_columns_instant('comments', $columns)) {

		foreach ($columns as $column => $definition) {

			if (install_pass_spent() && !install_column_exists('comments', $column)) {

				install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'comments.' . $column)));

			}

			install_add_column('comments', $column, $definition);

		}

	}

	upgrade_2026_11_0_comment_announced_fill();

	install_note(lang('The comments already published are recorded as announced to their followers.'), 'work');

}

// Fills the stamp in slices of the primary key, each a short write of its
// own, so the site's comments are never locked as a whole. Only a published
// comment without a stamp is written: a stamp is never changed, and a run
// after a cut one goes on with what is left. It pauses once the time is spent
// and this pass has written something, so every pass moves on; the place is
// kept for the passes of one request, and a new request reads past the
// finished slices without writing. A comment without a writing time takes 1,
// as 0 would read as not announced.
function upgrade_2026_11_0_comment_announced_fill() {

	static $after = 0;

	$last = (int) db_value("SELECT MAX(id) FROM comments");

	$written = 0;

	while ($after < $last) {

		if (($written > 0) && (install_pass_seconds() >= install_pause_budget())) {

			install_pause(lang(array('string' => 'The published comments are being marked as announced, up to number {var:1}', 'vars' => $after)));

		}

		$to = (int) db_value("SELECT id FROM comments WHERE id > '" . $after . "' ORDER BY id LIMIT 4999, 1");

		if ($to === 0) {

			$to = $last;

		}

		db(
			"UPDATE comments
			SET announced_timestamp = GREATEST(created_timestamp, 1)
			WHERE
				(id > '" . $after . "')
				AND (id <= '" . $to . "')
				AND (published = '1')
				AND (announced_timestamp = 0)");

		$written += max(0, (int) mysqli_affected_rows(db::$con));

		$after = $to;

	}

}

// 11.0.368 - An order whose invoice was written outside Pinegrap
// (orders.erp_invoiced_outside): 1 while it is marked so. Every order that is
// there keeps 0. The column goes in place where the server can, else it
// copies the table, as 11.0.286 does.
function upgrade_2026_11_0_order_invoiced_outside() {

	$columns = array(
		'erp_invoiced_outside' => "TINYINT(3) UNSIGNED NOT NULL DEFAULT 0",
	);

	if (!install_add_columns_instant('orders', $columns)) {

		foreach ($columns as $column => $definition) {

			if (install_pass_spent() && !install_column_exists('orders', $column)) {

				install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'orders.' . $column)));

			}

			install_add_column('orders', $column, $definition);

		}

	}

	install_note(lang('An order can record that its invoice was written outside Pinegrap. The orders already there are not changed.'));

}

// 11.0.369 - The payment provider that took an order's card
// (orders.payment_driver): the driver's key, '' while it is not known, as for
// every order from before this step. The column goes in place where the server
// can, else it copies the table, as 11.0.286 does.
function upgrade_2026_11_0_order_payment_driver() {

	$columns = array(
		'payment_driver' => "VARCHAR(32) NOT NULL DEFAULT ''",
	);

	if (!install_add_columns_instant('orders', $columns)) {

		foreach ($columns as $column => $definition) {

			if (install_pass_spent() && !install_column_exists('orders', $column)) {

				install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'orders.' . $column)));

			}

			install_add_column('orders', $column, $definition);

		}

	}

	install_note(lang('An order can record which payment provider took its card. The orders already there are not changed.'), 'work');

}

// 11.0.370 - The note a buyer writes at the checkout (orders.notes), plain
// text, NULL for an order without one. submit_order.php, the order view
// widget, the API and the Workspace use the column where it is; until this
// step only a site that had added it by hand kept the note, and such a column
// stays as it is. The column goes in place where the server can, else it
// copies the table, as 11.0.286 does.
function upgrade_2026_11_0_order_notes() {

	$columns = array(
		'notes' => "TEXT NULL",
	);

	if (!install_add_columns_instant('orders', $columns)) {

		foreach ($columns as $column => $definition) {

			if (install_pass_spent() && !install_column_exists('orders', $column)) {

				install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'orders.' . $column)));

			}

			install_add_column('orders', $column, $definition);

		}

	}

	install_note(lang('An order keeps the note the buyer writes at the checkout. The orders already there have none.'));

}

// 11.0.371 - The earlier file names of a record's upload fields
// (includes/fn/record_old_file.php): one row a name, the record (forms.id) and
// the field (form_fields.id) that had it, so the old address leads to the file
// the field has now. file_name as files.name; created_at in Unix seconds.
// Names are kept from the upgrade on.
function upgrade_2026_11_0_form_old_file() {

	install_create_table('form_old_file', "CREATE TABLE form_old_file (
		id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
		form_id        INT UNSIGNED NOT NULL DEFAULT 0,
		form_field_id  INT UNSIGNED NOT NULL DEFAULT 0,
		file_name      VARCHAR(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
		created_at     INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_name (file_name),
		KEY idx_form (form_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('The address of a replaced picture of a post or a submitted form leads to the new one.'));

}

// 11.0.372 - The levels and the filter fields of a saved order report as
// plain text: order_reports.summarize_by_1 to _3 and order_report_filters.field
// were ENUMs, which store a value outside their list as '' without an error,
// so every new level needed a schema step. The list in the code decides now
// what may be saved. An ENUM becomes VARCHAR(32), which holds every value of
// the lists (21 characters at most) as it is; a column that is no ENUM any
// more is left alone, so the step runs twice without a change.
function upgrade_2026_11_0_order_report_levels() {

	$columns = array(
		array('order_reports', 'summarize_by_1'),
		array('order_reports', 'summarize_by_2'),
		array('order_reports', 'summarize_by_3'),
		array('order_report_filters', 'field'),
	);

	foreach ($columns as $target) {

		list($table, $column) = $target;

		$info = install_column_info($table, $column);

		if (!is_array($info)) {

			install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => $table . '.' . $column)));

		} elseif (stripos(trim((string) $info['Type']), 'enum(') !== 0) {

			install_skipped(lang(array('string' => '{var:1} is plain text already', 'vars' => $table . '.' . $column)));

		} else {

			install_modify_column($table, $column, "VARCHAR(32) NOT NULL DEFAULT ''");

		}

	}

	install_note(lang('Order Reports: a saved report can hold a new kind of grouping or filter without another database step. The saved reports are not changed.'), 'work');

}

// 11.0.373 - Damaged goods in stock. stock_locations.closed_to_sale: 1 for a
// location whose units are not for sale, 0 for every location that is there.
// order_return_items.fit_quantity: the units of a returned line found fit for
// sale when the goods came back, NULL while nobody has said, as for every
// return from before this step; fit_location_id: the location that took them,
// 0 for none. The units not fit are the line's quantity less fit_quantity;
// their location and reason stand in stock_moves. No row is changed.
function upgrade_2026_11_0_damaged_stock() {

	install_add_column('stock_locations', 'closed_to_sale', "TINYINT(3) UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('order_return_items', 'fit_quantity', "INT(10) UNSIGNED NULL DEFAULT NULL");
	install_add_column('order_return_items', 'fit_location_id', "INT(10) UNSIGNED NOT NULL DEFAULT 0");

	install_note(lang('A stock location can be marked as not for sale, and a return can record how many units came back fit for sale. The locations and returns already there are not changed.'));

}

// 11.0.374 - The standard fields a form list view sorts and filters by as
// plain text: form_list_view_pages.order_by_1_standard_field to _3 and
// form_list_view_filters.standard_field were ENUMs, which 11.0.164 had to
// widen for one new field. pg_form_list_view_field_values() (includes/fn/
// forms.php) decides now what is offered, saved and read. An ENUM becomes
// VARCHAR(40), which holds every value of the lists (29 characters at most)
// as it is; a column that is no ENUM any more is left alone, so the step runs
// twice without a change.
function upgrade_2026_11_0_form_list_view_fields() {

	$columns = array(
		array('form_list_view_pages', 'order_by_1_standard_field'),
		array('form_list_view_pages', 'order_by_2_standard_field'),
		array('form_list_view_pages', 'order_by_3_standard_field'),
		array('form_list_view_filters', 'standard_field'),
	);

	foreach ($columns as $target) {

		list($table, $column) = $target;

		$info = install_column_info($table, $column);

		if (!is_array($info)) {

			install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => $table . '.' . $column)));

		} elseif (stripos(trim((string) $info['Type']), 'enum(') !== 0) {

			install_skipped(lang(array('string' => '{var:1} is plain text already', 'vars' => $table . '.' . $column)));

		} else {

			install_modify_column($table, $column, "VARCHAR(40) NOT NULL DEFAULT ''");

		}

	}

	install_note(lang('Form List View: a new field to sort or filter by no longer needs a database step. The lists already set up are not changed.'), 'work');

}

// 11.0.375 - What two visits of one address are matched by: visitors.ip_match,
// eight bytes, NULL on every row from before this step. ip_address holds IPv4
// alone, so every IPv6 visitor is 0 there. idx_ip_match serves the look for a
// visit of the last minutes. The column is added in place where the server
// can; elsewhere it copies the table, and so may the index: neither is
// started once this pass's budget is spent (install_pass_spent()), it waits
// for the next pass. No row is filled.
function upgrade_2026_11_0_visitor_ip_match() {

	$columns = array('ip_match' => "BINARY(8) NULL DEFAULT NULL");

	if (!install_add_columns_instant('visitors', $columns)) {

		if (install_pass_spent()) {

			install_pause(lang(array('string' => 'visitors: {var:1} follows in the next pass', 'vars' => 'ip_match')));

		}

		install_add_column('visitors', 'ip_match', $columns['ip_match']);

	}

	if (install_pass_spent() && !install_index_exists('visitors', 'idx_ip_match')) {

		install_pause(lang(array('string' => 'visitors: {var:1} follows in the next pass', 'vars' => 'idx_ip_match')));

	}

	install_add_index('visitors', 'idx_ip_match', "INDEX idx_ip_match (ip_match, stop_timestamp)");

	install_note(lang('The visitor records have room to tell IPv6 visitors apart. The records already there are not changed.'), 'work');

}

// 11.0.376 - The units a stock move really changed:
// erp_stock_moves.stock_changed. A sale larger than the stock stops it at 0,
// so a cancel or a return may put back only what the move took. NULL is "not
// recorded": every move from before this step, counted by its whole quantity
// as before. No row is filled.
function upgrade_2026_11_0_stock_changed() {

	install_add_column('erp_stock_moves', 'stock_changed', "INT NULL DEFAULT NULL");

	install_note(lang('Each ERP stock move has room for the units it really changed. The moves already there are not changed.'), 'work');

}

// 11.0.377 - The delivery address chosen for a subscription's renewals:
// subscriptions.address_book_id (address_book.id). NULL is no choice: the
// renewal goes to the first order's address. No foreign key and no index: it
// is read with its own row, and an entry deleted since is met at the renewal.
function upgrade_2026_11_0_subscription_address() {

	install_add_column('subscriptions', 'address_book_id', "INT UNSIGNED NULL DEFAULT NULL");

	install_note(lang('A subscription has room for a delivery address of its own. The subscriptions already there keep the first order\'s address.'), 'work');

}

// 11.0.378 - An attribute a product can have several options of (a part that
// fits thirty machines): product_attributes.several. 1 marks a quality of the
// product, never a shopper's choice; 0 is every attribute from before this
// step. The options need no column: products_attributes_xref holds several
// rows of one attribute already.
function upgrade_2026_11_0_attribute_several() {

	install_add_column('product_attributes', 'several', "TINYINT(3) UNSIGNED NOT NULL DEFAULT 0");

	install_note(lang('A product attribute can let a product have several of its options, such as a part that fits many machines.'));

}

// 11.0.379 - A file sold on pre-order between the step that added
// order_items.access_from and the code that reads it is open already: such a
// line takes its order's day once, so that it does not count as "not out yet"
// (includes/fn/preorder_access.php). Only a line whose buyer has the product's
// folder open is taken. No schema: the config_text row
// preorder_access_filled keeps it to once, as every later line without a day
// does wait. Nothing is found where both arrive in one upgrade.
function upgrade_2026_11_0_order_item_access_gap() {

	if (!install_column_exists('order_items', 'access_from') || !install_table_exists('config_text')) {

		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'order_items.access_from')));

		return;

	}

	if ((string) db_value("SELECT value FROM config_text WHERE name = 'preorder_access_filled'") !== '') {

		install_skipped(lang('Commerce: the files already open on a pre-order have their day'));

		return;

	}

	// A counter sale gives its access to the account of its customer.
	$local = install_column_exists('orders', 'type') ? "(orders.type <=> 'local')" : "(1 = 0)";

	$filled = db(
		"UPDATE order_items
		INNER JOIN orders ON orders.id = order_items.order_id
		INNER JOIN products ON products.id = order_items.product_id
		SET order_items.access_from = DATE(FROM_UNIXTIME(orders.order_date))
		WHERE
			(order_items.preorder_date IS NOT NULL)
			AND (order_items.access_from IS NULL)
			AND (orders.status IN ('complete', 'exported'))
			AND (products.grant_private_access = '1')
			AND EXISTS (
				SELECT 1
				FROM aclfolder
				INNER JOIN user ON user.user_id = aclfolder.aclfolder_user
				WHERE
					(aclfolder.aclfolder_folder = products.private_folder)
					AND (aclfolder.aclfolder_rights > 0)
					AND ((NOT " . $local . " AND (user.user_id = orders.user_id))
						OR (" . $local . " AND (orders.contact_id > 0) AND (user.user_contact = orders.contact_id))))");

	if ($filled !== false) {

		db("INSERT IGNORE INTO config_text (name, value) VALUES ('preorder_access_filled', '1')");

	}

	install_note(lang('Commerce: the files already open on a pre-order have their day'), 'work');

}

// 11.0.380 - Whether an order's prices hold their tax:
// orders.prices_include_tax. 0 is the tax added to the price, as every order
// there is was charged; 1 is the tax inside it (includes/fn/tax_inside.php).
// The order keeps the rule it was placed under, so a shop that changes its
// setting later does not change how the order reads. The column goes in place
// where the server can, else it copies the table, as 11.0.370 does.
function upgrade_2026_11_0_order_prices_with_tax() {

	$definition = "TINYINT(3) UNSIGNED NOT NULL DEFAULT 0";

	if (!install_add_columns_instant('orders', array('prices_include_tax' => $definition))) {

		if (install_pass_spent() && !install_column_exists('orders', 'prices_include_tax')) {

			install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'orders.prices_include_tax')));

		}

		install_add_column('orders', 'prices_include_tax', $definition);

	}

}

// 11.0.381 - Two choices about returns.
// order_return_items.pieces: which of several personalised pieces come back
// (includes/fn/return_pieces.php); every return already there stays NULL, not
// said. TEXT: a hundred pieces take 291 characters, and a line from before
// that limit may hold more.
// The config_text rows customer_returns and customer_order_cancel take over
// from two constants of data/config.php, which nothing else reads any more. A
// constant that is true now is copied once; a row already there is the shop's
// own choice ('0' when switched off) and stays, so a rerun changes nothing.
function upgrade_2026_11_0_returns_choices() {

	install_add_column('order_return_items', 'pieces', "TEXT NULL");

	if (install_table_exists('config_text')) {

		foreach (array('customer_returns' => 'ECOMMERCE_ORDER_RETURNS_ALLOWED', 'customer_order_cancel' => 'ECOMMERCE_ORDER_CANCEL_ALLOWED') as $name => $constant) {

			if (defined($constant) && (constant($constant) === true)) {

				db_q("INSERT IGNORE INTO config_text (name, value) VALUES (?, '1')", array($name));

			}

		}

	}

	install_note(lang('Returns: whether customers can ask for a return or cancel an order is now set on Site Settings, E-Commerce, as it was until now. A return can name which personalised pieces come back.'));

}

// 11.0.382 - The fixed prices of the markets start their price history
// (includes/fn/price_history.php): one 'initial' row on the channel
// market:<market id> for each fixed price whose product has no row there yet,
// stamped with the time of the upgrade, as 11.0.2 does for the base price.
// The row is what pg_price_history_market_queue() writes: the market's
// currency, the shop's own when it names none, and whole units in one without
// decimals. A price left behind by a market or a product that is gone and a
// price not above 0 (none, pg_market_prices_changes()) get no row; a product
// in the Recycle Bin does.
//
// Written market by market in slices of the primary key (market_id,
// product_id). It pauses once the time is spent and this pass has written
// something, so every pass moves on; the place is kept for the passes of one
// request, and a new request reads past the finished slices without writing.
function upgrade_2026_11_0_market_price_history() {

	static $market_id = 0;
	static $after = 0;
	static $started = 0;

	foreach (array('product_price_history', 'markets', 'market_prices') as $table) {

		if (!install_table_exists($table)) {

			install_skipped('product_price_history: no ' . $table . ' table, no fixed price to record');

			return;

		}

	}

	$written = 0;

	foreach ((array) db_items("SELECT id, currency_code FROM markets WHERE id >= '" . $market_id . "' ORDER BY id") as $market) {

		if ((int) $market['id'] !== $market_id) {

			$market_id = (int) $market['id'];
			$after = 0;

		}

		$currency = pg_price_history_currency_code($market['currency_code']);

		if ($currency === '') {

			$currency = pg_price_history_currency();

		}

		// ROUND() of an exact decimal rounds a half away from zero, as
		// pg_round_to_step() does.
		$step = (int) pg_currency_minor_step($currency);
		$price = ($step > 1) ? "ROUND(market_prices.price / " . $step . ".0) * " . $step : "market_prices.price";

		$last = (int) db_value("SELECT MAX(product_id) FROM market_prices WHERE market_id = '" . $market_id . "'");

		while ($after < $last) {

			if (($written > 0) && (install_pass_seconds() >= install_pause_budget())) {

				install_pause(lang(array('string' => 'The fixed prices of the markets are starting their price history: market {var:1}, up to product {var:2}', 'vars' => array($market_id, $after))));

			}

			$to = (int) db_value("SELECT product_id FROM market_prices WHERE market_id = '" . $market_id . "' AND product_id > '" . $after . "' ORDER BY product_id LIMIT 4999, 1");

			if ($to === 0) {

				$to = $last;

			}

			db("INSERT INTO product_price_history (product_id, channel, price, currency, changed_at, source)
				SELECT market_prices.product_id, 'market:" . $market_id . "', " . $price . ", '" . $currency . "', '" . time() . "', 'initial'
				FROM market_prices
				INNER JOIN products ON products.id = market_prices.product_id
				WHERE
					(market_prices.market_id = '" . $market_id . "')
					AND (market_prices.product_id > '" . $after . "')
					AND (market_prices.product_id <= '" . $to . "')
					AND (market_prices.price > 0)
					AND NOT EXISTS (
						SELECT 1
						FROM product_price_history AS history
						WHERE (history.product_id = market_prices.product_id) AND (history.channel = 'market:" . $market_id . "')
					)");

			$rows = max(0, (int) mysqli_affected_rows(db::$con));

			$written += $rows;
			$started += $rows;
			$after = $to;

		}

	}

	if ($started === 0) {

		install_skipped('product_price_history: every fixed price of a market already has a price history');

		return;

	}

	install_ran('product_price_history: ' . $started . ' fixed price(s) of the markets recorded as the start of their history');

	install_note(lang('Markets: the price history of the fixed prices starts today. The lowest price of the last days is shown for them once those days have passed.'));

}

// 11.0.383 - What a campaign profile's schedule counts from is plain text:
// email_campaign_profiles.schedule_base, VARCHAR(40) with the default it had.
// The bases are the list of pg_email_campaign_profile_schedule_bases(), which
// the form, the import and the API check, so a new base needs no step. No row
// is written and the column keeps its collation. The change copies the table,
// so a spent pass leaves it to the next one. A column that is not an ENUM is
// left alone.
function upgrade_2026_11_0_campaign_base_text() {

	$base = install_table_exists('email_campaign_profiles') ? db_item("SHOW FULL COLUMNS FROM " . install_quote_name('email_campaign_profiles') . " WHERE Field = 'schedule_base'") : null;

	if (!upgrade_2026_11_0_action_is_enum($base)) {

		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'email_campaign_profiles.schedule_base VARCHAR')));

		return;

	}

	if (install_pass_spent()) {

		install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'email_campaign_profiles.schedule_base')));

	}

	$collation = (string) ($base['Collation'] ?? '');

	install_modify_column('email_campaign_profiles', 'schedule_base', "VARCHAR(40)"
		. ((preg_match('/^\w+$/', $collation) === 1) ? ' COLLATE ' . $collation : '')
		. " NOT NULL DEFAULT 'action'");

}

// 11.0.384 - A contact's tax exemption certificates: contact_tax_exemptions,
// read by pg_contact_tax_exempt() alone (includes/fn/tax_exemption.php). An
// empty country holds everywhere, an empty state in the whole country;
// valid_until is the last day it holds, NULL for no end. The table starts
// empty, and a contact without a row is taxed as before.
function upgrade_2026_11_0_contact_tax_exemptions() {

	install_create_table('contact_tax_exemptions', "CREATE TABLE contact_tax_exemptions (
		id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
		contact_id         INT UNSIGNED NOT NULL DEFAULT 0,
		country            VARCHAR(50) NOT NULL DEFAULT '',
		state              VARCHAR(50) NOT NULL DEFAULT '',
		certificate_number VARCHAR(100) NOT NULL DEFAULT '',
		valid_until        DATE NULL DEFAULT NULL,
		note               VARCHAR(255) NOT NULL DEFAULT '',
		created_at         INT UNSIGNED NOT NULL DEFAULT 0,
		created_user_id    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_contact (contact_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('Contacts: a tax exemption certificate has a place of its own, with the country and state it holds for and its last day. Nobody becomes exempt by the update.'));

}

// 11.0.385 - A marketing refusal belongs to the address and is kept in the
// consent log, whoever wrote it down: the answers staff and applications set on
// contacts and the erasures of personal data that only the audit trail holds go
// into consent_log once, each with its own time (includes/fn/consent_trail.php).
// What is written from this version on goes there at once. No schema change and
// nothing is announced.
//
// The trail is read by its primary key, 5,000 lines at a time. The config_text
// row consent_from_trail keeps the last line read, so a pass or a request cut
// short goes on from there, and 'done' at the end, so a rerun reads nothing.
function upgrade_2026_11_0_consent_from_trail() {

	foreach (array('consent_log', 'audit_log', 'config_text') as $table) {

		if (!install_table_exists($table)) {

			install_undone(__FUNCTION__, lang(array('string' => 'Consent log: the answers of the audit trail were not copied, the table {var:1} is missing', 'vars' => $table)));

			return;

		}

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent_trail.php');

	$place = install_place('consent_from_trail');

	if (($place === 'done') || ((int) db_value("SELECT MAX(id) FROM audit_log") === 0)) {

		install_skipped(lang('Consent log: no marketing answer is left in the audit trail alone'));

		return;

	}

	// Without the site's key no address has a token.
	if (pg_privacy_person_token('a@example.com') === '') {

		install_undone(__FUNCTION__, lang('Consent log: the answers of the audit trail were not copied, the site has no encryption key yet'));

		return;

	}

	$keep = function ($value) {

		return db_q("INSERT INTO config_text (name, value) VALUES ('consent_from_trail', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)", array((string) $value)) !== false;

	};

	static $written = 0;

	$after = (int) $place;
	$last = (int) db_value("SELECT MAX(id) FROM audit_log");
	$read = false;

	while ($after < $last) {

		if ($read && (install_pass_seconds() >= install_pause_budget())) {

			install_pause(lang(array('string' => 'Consent log: the marketing answers of the audit trail are being copied, line {var:1} of {var:2}', 'vars' => array($after, $last))));

		}

		$to = min($last, $after + 5000);
		$rows = pg_consent_trail_copy($after, $to);

		if (($rows === false) || !$keep($to)) {

			install_undone(__FUNCTION__, lang(array('string' => 'Consent log: the answers of the audit trail were not all copied, the database refused from line {var:1} on', 'vars' => $after + 1)));

			return;

		}

		$written += $rows;
		$after = $to;
		$read = true;

	}

	$keep('done');

	if ($written > 0) {

		install_ran(lang(array('string' => 'Consent log: {var:1} marketing answers copied from the audit trail', 'vars' => $written)));

	} else {

		install_skipped(lang('Consent log: no marketing answer is left in the audit trail alone'));

	}

}

// 11.0.386 - The named taxes of a tax zone and what an order was charged under
// each name (includes/fn/tax_parts.php).
// tax_zone_taxes: the taxes of one zone in the order they print;
// tax_zones.tax_rate stays their sum. order_tax_parts: a line's tax, or with
// order_item_id NULL that of the order's charges, by name, as it was named the
// day it was sold; amount in hundredths, below zero where tax is given back.
// No row is written: a zone and an order without one are a single tax without
// a name, as they were.
function upgrade_2026_11_0_named_taxes() {

	install_create_table('tax_zone_taxes', "CREATE TABLE tax_zone_taxes (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		tax_zone_id  INT UNSIGNED NOT NULL DEFAULT 0,
		name         VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
		rate         DECIMAL(6,3) UNSIGNED NOT NULL DEFAULT 0.000,
		position     INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_tax_zone (tax_zone_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('order_tax_parts', "CREATE TABLE order_tax_parts (
		id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
		order_id       INT UNSIGNED NOT NULL DEFAULT 0,
		order_item_id  INT UNSIGNED DEFAULT NULL,
		name           VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
		rate           DECIMAL(6,3) NOT NULL DEFAULT 0.000,
		amount         BIGINT NOT NULL DEFAULT 0,
		position       INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_order (order_id),
		KEY idx_order_item (order_item_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('Tax zones: a zone can hold several taxes, each with its own name and rate. A zone and an order you already have stay as they are.'));

}

// 11.0.387 - The proofs of order lines (includes/fn/order_proofs.php).
// order_item_proofs: one row a version of one line's proof, kept as evidence.
// status is sent, approved, changes or replaced; sent_by and answered_by are
// user ids, answered_by 0 for the buyer; the times are Unix seconds, 0 for
// not yet. products.proof_required marks a product made to order;
// order_items.proof_required is the mark the line was sold with, written when
// its order completes, and what makes it wait for an approved proof. Every
// product and line there is stays at 0, so no order already placed waits.
function upgrade_2026_11_0_order_item_proofs() {

	install_create_table('order_item_proofs', "CREATE TABLE order_item_proofs (
		id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
		order_id       INT UNSIGNED NOT NULL DEFAULT 0,
		order_item_id  INT UNSIGNED NOT NULL DEFAULT 0,
		version        INT UNSIGNED NOT NULL DEFAULT 0,
		file_id        INT UNSIGNED NOT NULL DEFAULT 0,
		note           TEXT COLLATE utf8mb4_unicode_ci NULL,
		status         VARCHAR(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'sent',
		sent_by        INT UNSIGNED NOT NULL DEFAULT 0,
		sent_at        INT UNSIGNED NOT NULL DEFAULT 0,
		answered_by    INT UNSIGNED NOT NULL DEFAULT 0,
		answer_name    VARCHAR(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
		answer_note    TEXT COLLATE utf8mb4_unicode_ci NULL,
		answered_at    INT UNSIGNED NOT NULL DEFAULT 0,
		reminded_at    INT UNSIGNED NOT NULL DEFAULT 0,
		reminders      INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at     INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_line_version (order_item_id, version),
		KEY idx_order (order_id),
		KEY idx_updated (updated_at, id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	foreach (array('products', 'order_items') as $table) {

		if (!install_add_columns_instant($table, array('proof_required' => "TINYINT UNSIGNED NOT NULL DEFAULT 0"))) {

			if (install_pass_spent()) {

				install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => $table . '.proof_required')));

			}

			install_add_column($table, 'proof_required', "TINYINT UNSIGNED NOT NULL DEFAULT 0");

		}

	}

	install_note(lang('Products: a product can be marked as needing a proof before it is made. No product is marked yet.'));

}

// 11.0.388 - The site search's index is written again once, from the next
// scheduled run (pg_search_index_rebuild_soon()).  No schema change.
function upgrade_2026_11_0_index_of_shown_fields() {

	foreach (array('search_items', 'cron_runs', 'config_text') as $table) {

		if (!install_table_exists($table)) {

			install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => $table)));

			return;

		}

	}

	if ((string) db_value("SELECT value FROM config_text WHERE name = 'index_of_shown_fields'") === 'done') {

		install_skipped(lang('Site search: the index has already been set to be built again'));

		return;

	}

	if (!pg_search_index_rebuild_soon()) {

		return;

	}

	db_q("INSERT INTO config_text (name, value) VALUES ('index_of_shown_fields', 'done') ON DUPLICATE KEY UPDATE value = VALUES(value)", array());

	install_ran(lang('Site search: the index is built again at the next scheduled run'));

}

// The address columns of returned mail, of application reviewers and of the
// Workspace's blocked senders (an address or a domain) compare exactly
// (2026.11.0, 11.0.389; includes/fn/mail_bounces.php,
// application_reviewers.php, includes/workspace/mail_blocks.php).
//
// Under the tables' accent-blind collation "josé@" and "jose@" were one
// address: a bounce of one stopped the mail to the other, a juror invited
// under one took the other's row, and the second could not be blocked. Letter
// case is folded in the code. The steps that create the tables have the same
// columns; this one is for a database that ran them before. idx_address,
// uniq_program_person and uq_block (191 characters of the value) are rebuilt
// by the MODIFY; two rows that differed under the looser collation differ
// under the exact one, so no key can refuse a row.
function upgrade_2026_11_0_address_columns_exact() {

	foreach (array('mail_bounces' => array('address', 191), 'application_reviewers' => array('email', 190), 'ws_mail_blocks' => array('value', 255)) as $table => $address) {

		list($name, $length) = $address;

		if (!install_table_exists($table)) {

			continue;

		}

		$column = db_item("SHOW FULL COLUMNS FROM " . $table . " WHERE Field = '" . $name . "'");

		if (is_array($column) && isset($column['Collation']) && ($column['Collation'] === 'utf8mb4_bin')) {

			install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => $table . '.' . $name . ' (utf8mb4_bin)')));

		} else {

			install_modify_column($table, $name, "VARCHAR(" . $length . ") CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT ''");

		}

	}

	install_note(lang('E-mail addresses that differ only in an accent are now told apart in the returned mail record, among application reviewers and among the blocked senders of the Workspace.'), 'work');

}

// 11.0.390 - What a form with a fee gives waits for its payment on the record:
// forms.gives_waiting, JSON of setting ids, days and flags as they stood at
// the send, NULL while nothing waits (includes/fn/form_gives.php). It is
// written at the send and emptied by the payment. The records there are keep
// NULL: they gave at the send. The column goes in place where the server can,
// else it copies the table, as 11.0.158 does.
function upgrade_2026_11_0_form_gives_waiting() {

	if (!install_add_columns_instant('forms', array('gives_waiting' => "TEXT DEFAULT NULL"))) {

		if (install_pass_spent() && !install_column_exists('forms', 'gives_waiting')) {

			install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'forms.gives_waiting')));

		}

		install_add_column('forms', 'gives_waiting', "TEXT DEFAULT NULL");

	}

	install_note(lang('Forms: what a form with a fee gives is given when its payment is recorded. The submissions you already have keep what they were given.'));

}

// 11.0.391 - What a product attribute is (includes/fn/product_attribute_kinds.php):
// how its options are drawn (kind, unit), what it is for (role: a shopper's
// choice, a quality of the product or a way to look at it; view_list and
// view_product say where a view is offered) and what its options are
// (meaning). An option gets two colors as six hex digits, a picture and the
// number its label says; a product's option the picture of the product that
// shows it. The product_attributes columns come last, view_product at the
// end: it is the one the readers ask for. An attribute marked "A product can
// have several of these" is a quality; every other one stays the shopper's
// choice it was. The rows are asked, so a second run changes none.
function upgrade_2026_11_0_attribute_kinds() {

	install_add_column('products_attributes_xref', 'image_name', "VARCHAR(255) NOT NULL DEFAULT ''");

	install_add_column('product_attribute_options', 'color', "CHAR(6) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL DEFAULT ''");
	install_add_column('product_attribute_options', 'color2', "CHAR(6) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL DEFAULT ''");
	install_add_column('product_attribute_options', 'image_name', "VARCHAR(255) NOT NULL DEFAULT ''");
	install_add_column('product_attribute_options', 'amount', "DECIMAL(15,4) NOT NULL DEFAULT 0");

	install_add_column('product_attributes', 'kind', "VARCHAR(16) NOT NULL DEFAULT 'text'");
	install_add_column('product_attributes', 'role', "VARCHAR(16) NOT NULL DEFAULT 'choice'");
	install_add_column('product_attributes', 'meaning', "VARCHAR(24) NOT NULL DEFAULT ''");
	install_add_column('product_attributes', 'unit', "VARCHAR(16) NOT NULL DEFAULT ''");
	install_add_column('product_attributes', 'view_list', "VARCHAR(8) NOT NULL DEFAULT 'switch'");
	install_add_column('product_attributes', 'view_product', "TINYINT(3) UNSIGNED NOT NULL DEFAULT 1");

	db("UPDATE product_attributes SET role = 'quality' WHERE several = 1 AND role = 'choice'");

	install_note(lang('A product attribute has room for a kind, a use and a meaning, and its options for a color, a picture and a number. The attributes already there work as before.'), 'work');

}

// 11.0.392 - The columns with a character set or comparison of their own have
// it on a site that was installed, restored or moved before the installer kept
// it (pg_exact_columns(), includes/fn/exact_columns.php).
//
// A table that is right already is not altered; another gets one ALTER for all
// its columns. A column to become ASCII is looked through first, and one that
// holds another character stays as it is, with a line in the Site Log. The
// statement runs in strict mode: a value written between the look and the
// ALTER stops it (error 1366) instead of becoming "?". Changing a character
// set copies the table, so a pass that has used its time ends before the next
// table; the tables done by then are right and are passed over.
function upgrade_2026_11_0_exact_columns_put_back() {

	upgrade_2026_11_0_iyzipay_state_time();
	upgrade_2026_11_0_text_columns_as_new();

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/exact_columns.php');

	$now = pg_exact_columns_now();
	$types = pg_exact_columns_text_types();
	$left = array();
	$changed = false;

	foreach (pg_exact_columns() as $table => $wanted) {

		if (!isset($now[$table])) {

			continue;

		}

		$plan = pg_exact_columns_put_back_plan(
			$wanted,
			isset($types[$table]) ? $types[$table] : array(),
			$now[$table],
			function ($column) use ($table) { return pg_exact_columns_is_ascii($table, $column); },
			function ($column, $bytes) use ($table) { return pg_exact_columns_fits($table, $column, $bytes); }
		);

		foreach ($plan['left'] as $column) {

			$left[] = $table . '.' . $column;

		}

		if (!$plan['changes']) {

			continue;

		}

		if (install_pass_spent()) {

			install_pause(lang(array('string' => 'The upgrade goes on with {var:1} in the next pass', 'vars' => $table)));

		}

		$create = db_item("SHOW CREATE TABLE " . install_quote_name($table));
		$statement = pg_exact_columns_put_back_statement($table, $plan['changes'], (is_array($create) && isset($create['Create Table'])) ? (string) $create['Create Table'] : '');

		if ($statement === null) {

			throw new InstallUpgradeException(lang(array('string' => 'The columns of the table {var:1} could not be read, so their character set was left as it is.', 'vars' => $table)));

		}

		$sql_mode = (string) db_value("SELECT @@SESSION.sql_mode");

		db("SET SESSION sql_mode = '" . e(ltrim($sql_mode . ',STRICT_ALL_TABLES', ',')) . "'");

		try {

			db($statement);

		} finally {

			db("SET SESSION sql_mode = '" . e($sql_mode) . "'");

		}

		install_ran(lang(array('string' => '{var:1} changed', 'vars' => $table . ' (' . implode(', ', array_keys($plan['changes'])) . ')')));

		$changed = true;

	}

	// Written once: a version that is run again finds its line.
	foreach ($left as $column) {

		$line = lang(array('string' => 'The update left the column {var:1} as it is, because it holds characters outside ASCII.', 'vars' => $column));

		install_note($line, 'work');

		if (!db_value("SELECT 1 FROM log WHERE log_description = '" . e($line) . "' LIMIT 1")) {

			log_activity($line);

		}

	}

	if (!$changed && !$left) {

		install_skipped(lang('The character sets of the columns are already right'));

	}

}

// iyzipay_3ds_state.created_at (part of 11.0.392). "TIMESTAMP DEFAULT
// CURRENT_TIMESTAMP" takes NULL or not by the server's
// explicit_defaults_for_timestamp, so sites had either shape. It is NOT NULL
// everywhere, with the time of the insert and no ON UPDATE: the default is
// named, so no server adds one.
//
// Rows without a time are deleted first. No reader and no clean-up finds them,
// and the MODIFY would give them the time of the update, which reads as a
// payment started this minute. They are asked for only while the column takes
// NULL: on a NOT NULL column "IS NULL" can match a zero date.
function upgrade_2026_11_0_iyzipay_state_time() {

	$column = install_column_info('iyzipay_3ds_state', 'created_at');

	if (!$column) {

		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'iyzipay_3ds_state.created_at')));

		return;

	}

	$takes_null = (strtoupper((string) $column['Null']) === 'YES');

	if (!$takes_null
		&& (stripos((string) $column['Type'], 'timestamp') === 0)
		&& (stripos((string) $column['Default'], 'current_timestamp') === 0)
		&& (stripos((string) $column['Extra'], 'on update') === false)) {

		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'iyzipay_3ds_state.created_at (NOT NULL)')));

		return;

	}

	if (install_pass_spent()) {

		install_pause(lang(array('string' => 'The upgrade goes on with {var:1} in the next pass', 'vars' => 'iyzipay_3ds_state')));

	}

	if ($takes_null) {

		db("DELETE FROM iyzipay_3ds_state WHERE created_at IS NULL");

		$deleted = (int) mysqli_affected_rows(db::$con);

		if ($deleted > 0) {

			install_ran(lang(array('string' => 'iyzico: {var:1} payment records without a time were deleted', 'vars' => $deleted)));

		}

	}

	install_modify_column('iyzipay_3ds_state', 'created_at', "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");

}

// Two text columns that an older site has in another shape than a new one
// (part of 11.0.392): key_codes.notes as MEDIUMTEXT, and
// config.product_image_code_template as TEXT that takes NULL or, on MariaDB,
// has a literal default. MySQL keeps no literal default on a TEXT column and
// refuses one in strict mode, so NOT NULL without a default is the one shape
// every server holds. The type is only ever widened.
function upgrade_2026_11_0_text_columns_as_new() {

	foreach (array('key_codes' => array('notes', 'longtext'), 'config' => array('product_image_code_template', 'text')) as $table => $shape) {

		list($name, $type) = $shape;

		$column = install_column_info($table, $name);

		if (!$column) {

			install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => $table . '.' . $name)));

			continue;

		}

		$type_now = strtolower((string) $column['Type']);

		// a site's own larger type stays
		if (in_array($type_now, array('mediumtext', 'longtext'), true)) {

			$type = (($type_now === 'longtext') || ($type === 'longtext')) ? 'longtext' : 'mediumtext';

		}

		$takes_null = (strtoupper((string) $column['Null']) === 'YES');

		if (!$takes_null && ($type_now === $type) && ($column['Default'] === null)) {

			install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => $table . '.' . $name . ' (' . $type . ')')));

			continue;

		}

		if (install_pass_spent()) {

			install_pause(lang(array('string' => 'The upgrade goes on with {var:1} in the next pass', 'vars' => $table)));

		}

		if ($takes_null) {

			db("UPDATE " . install_quote_name($table) . " SET " . install_quote_name($name) . " = '' WHERE " . install_quote_name($name) . " IS NULL");

		}

		install_modify_column($table, $name, strtoupper($type) . " CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL");

	}

}

// 11.0.393 - The product's name as the buyer saw it on an order line:
// order_items.product_title (includes/fn/order_line_title.php), written when
// an order is placed. A line already there stays empty and shows the
// product's name of today, so nothing is filled. The column goes in place
// where the server can, else it copies the table, as 11.0.380 does.
function upgrade_2026_11_0_order_line_title() {

	$definition = "VARCHAR(255) NOT NULL DEFAULT ''";

	if (!install_add_columns_instant('order_items', array('product_title' => $definition))) {

		if (install_pass_spent() && !install_column_exists('order_items', 'product_title')) {

			install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'order_items.product_title')));

		}

		install_add_column('order_items', 'product_title', $definition);

	}

	install_note(lang('Orders: an order placed from now on keeps the name each product had when it was sold. Earlier orders show the name of today, as before.'));

}

// 11.0.394 - Money held as a deposit: erp_account_transactions.held_deposit.
// 0 is ordinary money, as every movement there is reads until somebody marks
// it; 1 is a receipt or a payment that is to be given back, 2 the movement
// that closes one (includes/erp/held_deposit.php). Nothing guesses which older
// receipts were deposits.
function upgrade_2026_11_0_held_deposit() {

	install_add_column('erp_account_transactions', 'held_deposit', "TINYINT(3) UNSIGNED NOT NULL DEFAULT 0");

}

// 11.0.395 - The day an allocation of a closed period was changed:
// erp_settlements.changed_on, DATE, the zero date on the allocation itself.
// What is taken back or added after the period closed is a row of its own on
// the first open day, so the unique key takes the day in. The new key is
// there before the old one goes: at no moment can a pair be written twice.
// opening_txn_id is the ledger row of the opening line the money was put on,
// where it is no invoice (11.0.456); the key takes it in too. No row is
// changed. The key is built over the whole table, so a spent pass leaves it to
// the next one.
function upgrade_2026_11_0_settlement_change_day() {

	if (!install_table_exists('erp_settlements')) {

		return;

	}

	install_add_column('erp_settlements', 'changed_on', "DATE NOT NULL DEFAULT '0000-00-00' AFTER doc_date");
	install_add_column('erp_settlements', 'opening_txn_id', "BIGINT(20) UNSIGNED NOT NULL DEFAULT 0 AFTER invoice_id");

	if (!install_index_exists('erp_settlements', 'uniq_target_day') && install_pass_spent()) {

		install_pause(lang(array('string' => 'The index {var:1} follows in the next pass', 'vars' => 'erp_settlements.uniq_target_day')));

	}

	install_add_index('erp_settlements', 'uniq_target_day', 'UNIQUE KEY uniq_target_day (invoice_id, opening_txn_id, account_txn_id, changed_on)');
	install_add_index('erp_settlements', 'idx_opening', 'INDEX idx_opening (opening_txn_id)');

	install_drop_index('erp_settlements', 'uniq_pair');

}

// 11.0.396 - The number a receipt and a payment take from the document series:
// series, issue_year and full_number on erp_cash_transactions, typed as
// erp_invoices has them. The count stays in erp_document_series, whose
// doc_kind knows collection and payment since the table was made. A movement
// written before the step keeps no number; nothing is filled in.
function upgrade_2026_11_0_erp_receipt_numbers() {

	$columns = array(
		'series'      => "VARCHAR(10) NOT NULL DEFAULT ''",
		'issue_year'  => "SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0",
		'full_number' => "VARCHAR(32) NOT NULL DEFAULT ''",
	);

	if (!install_add_columns_instant('erp_cash_transactions', $columns)) {

		foreach ($columns as $column => $definition) {

			if (install_pass_spent() && !install_column_exists('erp_cash_transactions', $column)) {

				install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'erp_cash_transactions.' . $column)));

			}

			install_add_column('erp_cash_transactions', $column, $definition);

		}

	}

}

// 11.0.397 - ERP unit prices and stock costs finer than a hundredth:
// erp_invoice_items.unit_price_fine, erp_account_prices.price_fine,
// erp_product_costs.avg_cost_fine and last_cost_fine and
// erp_stock_moves.unit_cost_fine. Each holds the whole price in millionths
// when it is finer than a hundredth, else 0; the column beside it keeps the
// price rounded to hundredths (erp_price_pair(), includes/erp/money.php). No
// row is filled: 0 reads as the price there was. The columns go in place
// where the server can, else each copies its table, as 11.0.380 does.
function upgrade_2026_11_0_erp_fine_prices() {

	$tables = array(
		'erp_invoice_items' => array('unit_price_fine' => "BIGINT NOT NULL DEFAULT 0"),
		'erp_account_prices' => array('price_fine' => "BIGINT NOT NULL DEFAULT 0"),
		'erp_product_costs' => array('avg_cost_fine' => "BIGINT NOT NULL DEFAULT 0", 'last_cost_fine' => "BIGINT NOT NULL DEFAULT 0"),
		'erp_stock_moves' => array('unit_cost_fine' => "BIGINT NOT NULL DEFAULT 0"),
	);

	foreach ($tables as $table => $columns) {

		if (install_add_columns_instant($table, $columns)) {

			continue;

		}

		foreach ($columns as $column => $definition) {

			if (install_pass_spent() && !install_column_exists($table, $column)) {

				install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => $table . '.' . $column)));

			}

			install_add_column($table, $column, $definition);

		}

	}

}

// 11.0.398 - What a bank account of a country without the IBAN is paid to with:
// erp_cash_accounts.swift_code (the BIC, 8 or 11 letters and digits) and
// erp_cash_accounts.routing_code (the bank's local code as written: routing
// number, BSB, IFSC). The account number itself stands in the column iban.
// Both start empty and no row is written.
function upgrade_2026_11_0_till_bank_codes() {

	install_add_column('erp_cash_accounts', 'swift_code', "VARCHAR(11) NOT NULL DEFAULT '' AFTER bank_name");
	install_add_column('erp_cash_accounts', 'routing_code', "VARCHAR(34) NOT NULL DEFAULT '' AFTER swift_code");

}

// 11.0.399 - What the store pays for its customer and passes on without
// earning on it (a fee, a duty, a charge): on_behalf on an invoice line, a
// product, an expense and an expense category, whose value a new expense
// takes (includes/erp/on_behalf.php). Nothing already there is marked. The
// columns go in place where the server can, else each copies its table.
function upgrade_2026_11_0_on_behalf() {

	foreach (array('erp_invoice_items', 'products', 'erp_expenses', 'erp_expense_categories') as $table) {

		if (install_add_columns_instant($table, array('on_behalf' => "TINYINT(1) NOT NULL DEFAULT 0"))) {

			continue;

		}

		if (install_pass_spent() && !install_column_exists($table, 'on_behalf')) {

			install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => $table . '.on_behalf')));

		}

		install_add_column($table, 'on_behalf', "TINYINT(1) NOT NULL DEFAULT 0");

	}

}

// 11.0.400 - What a product's maximum quantity counts:
// products.maximum_quantity_scope, 0 one order as before, 1 the customer's
// earlier orders too, and products.maximum_quantity_days, the days they are
// counted over, 0 for all time.
function upgrade_2026_11_0_product_quantity_scope() {

	$columns = array(
		'maximum_quantity_scope' => "TINYINT(3) UNSIGNED NOT NULL DEFAULT 0",
		'maximum_quantity_days'  => "SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0"
	);

	if (!install_add_columns_instant('products', $columns)) {

		foreach ($columns as $column => $definition) {

			if (install_pass_spent()) {

				install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'products.' . $column)));

			}

			install_add_column('products', $column, $definition);

		}

	}

}

// 11.0.401 - The ticket kinds of a calendar event
// (includes/fn/event_ticket_kinds.php). calendar_event_products: the products
// an event sells, in sort_order; places is how many places of the date one
// piece takes (0 for a child in arms), max_per_date the most pieces of the
// kind on one date, 0 for no limit. calendar_events.product_id stays the first
// of them. calendar_events.reservations_close_minutes: how long before a
// date's start its sale closes, 0 sells until the date ends. No row is
// written: an event without one sells its own product, one place a piece.
function upgrade_2026_11_0_event_ticket_kinds() {

	install_create_table('calendar_event_products', "CREATE TABLE calendar_event_products (
		id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
		calendar_event_id  INT UNSIGNED NOT NULL DEFAULT 0,
		product_id         INT UNSIGNED NOT NULL DEFAULT 0,
		places             SMALLINT UNSIGNED NOT NULL DEFAULT 1,
		sort_order         INT UNSIGNED NOT NULL DEFAULT 0,
		max_per_date       INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_event_product (calendar_event_id, product_id),
		KEY idx_product (product_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_add_column('calendar_events', 'reservations_close_minutes', "INT UNSIGNED NOT NULL DEFAULT 0");

}

// 11.0.402 - The online right of withdrawal (includes/fn/withdrawals.php).
// order_withdrawals holds one row a statement a buyer made, kept unchanged as
// evidence: whole says that it is about the whole order, status is received,
// handled or refused, source where it came from, language the one the buyer
// read, receipt_sent_at when the confirmation went out, 0 not yet.
// order_withdrawal_items holds the pieces of each order line it names, for the
// whole order too. order_returns.withdrawal_id ties a return to the statement
// it was opened from. products.withdrawal_exempt is the code of the reason a
// product has no right of withdrawal, '' for one that has it: no product
// changes with the update.
function upgrade_2026_11_0_order_withdrawals() {

	install_create_table('order_withdrawals', "CREATE TABLE order_withdrawals (
		id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
		order_id        INT UNSIGNED NOT NULL DEFAULT 0,
		user_id         INT UNSIGNED NOT NULL DEFAULT 0,
		name            VARCHAR(150) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
		email           VARCHAR(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
		whole           TINYINT UNSIGNED NOT NULL DEFAULT 0,
		note            TEXT COLLATE utf8mb4_unicode_ci NULL,
		source          VARCHAR(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
		language        VARCHAR(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
		status          VARCHAR(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'received',
		submitted_at    INT UNSIGNED NOT NULL DEFAULT 0,
		receipt_sent_at INT UNSIGNED NOT NULL DEFAULT 0,
		handled_at      INT UNSIGNED NOT NULL DEFAULT 0,
		handled_by      INT UNSIGNED NOT NULL DEFAULT 0,
		staff_note      TEXT COLLATE utf8mb4_unicode_ci NULL,
		updated_at      INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_order (order_id),
		KEY idx_status (status, submitted_at),
		KEY idx_updated (updated_at, id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('order_withdrawal_items', "CREATE TABLE order_withdrawal_items (
		id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
		withdrawal_id INT UNSIGNED NOT NULL DEFAULT 0,
		order_item_id INT UNSIGNED NOT NULL DEFAULT 0,
		quantity      INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uq_withdrawal_item (withdrawal_id, order_item_id),
		KEY idx_order_item (order_item_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_add_column('order_returns', 'withdrawal_id', "INT UNSIGNED NOT NULL DEFAULT 0");

	if (!install_add_columns_instant('products', array('withdrawal_exempt' => "VARCHAR(16) NOT NULL DEFAULT ''"))) {

		if (install_pass_spent()) {

			install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'products.withdrawal_exempt')));

		}

		install_add_column('products', 'withdrawal_exempt', "VARCHAR(16) NOT NULL DEFAULT ''");

	}

}

// 11.0.403 - A request that waits until its e-mail address is confirmed
// (email_confirmations; includes/fn/email_confirmation.php), at most 24
// hours: a sign-up on a site that does not say whether an address has an
// account. kind says what waits, user_id the account that asks, 0 for a
// sign-up. email is the address folded as the sign-in compares it, so its
// letters are compared exactly. data is what the form asked, as JSON, without
// a password. token_hash and refuse_hash are the SHA-256 of the tokens in the
// e-mail's two links, NULL once spent.
function upgrade_2026_11_0_email_confirmations() {

	install_create_table('email_confirmations', "CREATE TABLE email_confirmations (
		id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
		kind         VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
		user_id      INT UNSIGNED NOT NULL DEFAULT 0,
		email        VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
		data         TEXT NULL,
		token_hash   CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
		refuse_hash  CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL,
		created_at   INT UNSIGNED NOT NULL DEFAULT 0,
		expires_at   INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_request (kind, email, user_id),
		UNIQUE KEY uniq_token (token_hash),
		UNIQUE KEY uniq_refuse (refuse_hash),
		KEY idx_expires (expires_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

}

// 11.0.404 - What a buyer wants for a returned line, and which order an order
// follows. order_return_items.exchange_product_id is the variant wished for
// instead (0 = money back; includes/fn/return_exchange.php),
// order_returns.exchange_order_id the order that sends it.
// orders.follows_order_id is the order this one comes after and follows_kind
// why (exchange, resend_broken, resend_lost, resend_wrong, resend_other; the
// code checks it). Every column comes empty: nothing recorded changes.
function upgrade_2026_11_0_order_exchanges() {

	install_add_column('order_return_items', 'exchange_product_id', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_add_column('order_returns', 'exchange_order_id', "INT UNSIGNED NOT NULL DEFAULT 0");

	$columns = array(
		'follows_order_id' => "INT UNSIGNED NOT NULL DEFAULT 0",
		'follows_kind'     => "VARCHAR(16) NOT NULL DEFAULT ''",
	);

	if (!install_add_columns_instant('orders', $columns)) {

		foreach ($columns as $column => $definition) {

			if (install_pass_spent() && !install_column_exists('orders', $column)) {

				install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'orders.' . $column)));

			}

			install_add_column('orders', $column, $definition);

		}

	}

	if (install_pass_spent() && !install_index_exists('orders', 'idx_follows_order')) {

		install_pause(lang(array('string' => 'The index {var:1} follows in the next pass', 'vars' => 'orders.idx_follows_order')));

	}

	install_add_index('orders', 'idx_follows_order', 'INDEX idx_follows_order (follows_order_id)');

}

// 11.0.405 - The key code an order was placed with: orders.key_code, as wide
// as key_codes.code and compared like it, without regard to case. Orders placed
// before the step keep '', and nothing is guessed for them.
function upgrade_2026_11_0_order_key_code() {

	$definition = "VARCHAR(50) NOT NULL DEFAULT ''";

	if (!install_add_columns_instant('orders', array('key_code' => $definition))) {

		if (install_pass_spent() && !install_column_exists('orders', 'key_code')) {

			install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'orders.key_code')));

		}

		install_add_column('orders', 'key_code', $definition);

	}

}

// 11.0.406 - The order line that made a form record
// (includes/fn/order_made_forms.php): order_items.id, written when the order
// completes. 0 for a record no order made and for every record there is: the
// line of an older one is not known, and none is guessed. forms.order_id is
// the order that pays the form's own fee.
function upgrade_2026_11_0_forms_made_by_order() {

	install_add_column('forms', 'made_by_order_item_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('forms', 'idx_made_by_order_item', "INDEX idx_made_by_order_item (made_by_order_item_id)");

}

// 11.0.407 - An order keeps the tax number and the tax office it was placed
// with: orders.tax_number and tax_office, as wide as the ERP account's.
// orders.vat_id, the id VIES confirmed, is another thing and stays. No row is
// written here: '' reads the contact card, as before.
function upgrade_2026_11_0_order_own_tax_number() {

	$columns = array(
		'tax_number' => "VARCHAR(32) NOT NULL DEFAULT ''",
		'tax_office' => "VARCHAR(100) NOT NULL DEFAULT ''",
	);

	if (!install_add_columns_instant('orders', $columns)) {

		foreach ($columns as $column => $definition) {

			if (!install_column_exists('orders', $column) && install_pass_spent()) {

				install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'orders.' . $column)));

			}

			install_add_column('orders', $column, $definition);

		}

	}

}

// 11.0.408 - The named taxes of an ERP document's lines
// (includes/erp/document_taxes.php): a line's tax by name, as the order it was
// made from was charged; amount in hundredths, as the document's own figures.
// An order's shipping and other charges are lines of the invoice, so every row
// has one. No row is written: a document without one has a single tax without
// a name, as it had.
function upgrade_2026_11_0_invoice_tax_parts() {

	install_create_table('erp_invoice_tax_parts', "CREATE TABLE erp_invoice_tax_parts (
		id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
		invoice_id       INT UNSIGNED NOT NULL DEFAULT 0,
		invoice_item_id  INT UNSIGNED NOT NULL DEFAULT 0,
		name             VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
		rate             DECIMAL(6,3) NOT NULL DEFAULT 0.000,
		amount           BIGINT NOT NULL DEFAULT 0,
		position         INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_invoice (invoice_id),
		KEY idx_invoice_item (invoice_item_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

}

// 11.0.409 - How many times an agent may be woken in an hour
// (includes/workspace/agents.php, ws_agent_hourly_max()): typed on the
// agent's form, 1 to 999. Every agent there keeps the 30 that held for all.
function upgrade_2026_11_0_ws_agent_hourly_max() {

	if (!install_table_exists('ws_agents')) {

		install_skipped('ws_agents does not exist, skipped');

		return;

	}

	install_add_column('ws_agents', 'hourly_max', "SMALLINT UNSIGNED NOT NULL DEFAULT 30");

}

// 11.0.410 - Why an order line was sold without tax: order_items.tax_reason, a
// short code of pg_order_tax_reasons() (includes/fn/order_tax_reason.php)
// written with the line's tax and rate. '' says nothing: the line is taxed, or
// older than this step; no stored line is filled, because an order does not
// tell a zone of 0 % from no zone. A code and not an ENUM, so that a further
// reason needs no change of a table this large. The column goes in place where
// the server can, else it copies the table, as 11.0.287 does.
function upgrade_2026_11_0_order_line_tax_reason() {

	$definition = "VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT ''";

	if (!install_add_columns_instant('order_items', array('tax_reason' => $definition))) {

		if (install_pass_spent() && !install_column_exists('order_items', 'tax_reason')) {

			install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'order_items.tax_reason')));

		}

		install_add_column('order_items', 'tax_reason', $definition);

	}

}

// 11.0.411 - The attempts to refund an order through its payment service
// (includes/fn/order_refund_attempts.php). order_refund_attempts: one row a
// request, committed before the service is asked. status is asked, done,
// refused, unclear or checked; amount is in minor units of the order's
// currency; attempt_key is the refund's own name at the service; details, JSON
// of the lines and what the buyer is told, is NULL once the attempt is
// settled; order_refund_id ties it to the row that booked the money. The
// times are Unix seconds, 0 for not yet. Nothing is written for the refunds
// there are.
function upgrade_2026_11_0_refund_attempts() {

	install_create_table('order_refund_attempts', "CREATE TABLE order_refund_attempts (
		id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
		order_id         INT UNSIGNED NOT NULL DEFAULT 0,
		return_id        INT UNSIGNED NOT NULL DEFAULT 0,
		order_refund_id  INT UNSIGNED NOT NULL DEFAULT 0,
		user_id          INT UNSIGNED NOT NULL DEFAULT 0,
		checked_user_id  INT UNSIGNED NOT NULL DEFAULT 0,
		created_at       INT UNSIGNED NOT NULL DEFAULT 0,
		settled_at       INT UNSIGNED NOT NULL DEFAULT 0,
		amount           BIGINT NOT NULL DEFAULT 0,
		payment_service  VARCHAR(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
		status           VARCHAR(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'asked',
		reference        VARCHAR(190) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
		message          VARCHAR(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
		source           VARCHAR(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
		attempt_key      CHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
		details          TEXT COLLATE utf8mb4_unicode_ci NULL,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_attempt_key (attempt_key),
		KEY idx_order_status (order_id, status)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

}

// 11.0.412 - Which of the values a shopping feed knows an attribute's option is:
// product_attribute_options.meaning_value, for an attribute whose meaning is
// gender or age group. '' falls back to the option's label, as before.
function upgrade_2026_11_0_attribute_option_meaning() {

	install_add_column('product_attribute_options', 'meaning_value', "VARCHAR(24) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL DEFAULT ''");

}

// 11.0.413 - What a part of a set cost by itself when the set was sold:
// order_item_components.unit_price, typed as unit_cost beside it. 0 says it was
// not kept, as for every set sold before the step; none is filled.
function upgrade_2026_11_0_component_unit_price() {

	if (install_pass_spent() && install_table_exists('order_item_components') && !install_column_exists('order_item_components', 'unit_price')) {

		install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'order_item_components.unit_price')));

	}

	install_add_column('order_item_components', 'unit_price', "BIGINT NOT NULL DEFAULT 0");

}

// 11.0.414 - The parts of a set that came back on a return:
// order_return_item_parts, one row a part of a returned line. quantity is the
// part's units that the returned sets held when they were sold, kept_quantity
// those the buyer keeps, kept_amount what is held back for them, in minor units
// as order_items.price, fit_quantity those fit for sale, NULL while it was not
// said. refunded_quantity: the units the refund of a kept part's later return
// paid for, NULL without one. A return recorded before the step has no row.
function upgrade_2026_11_0_return_item_parts() {

	install_create_table('order_return_item_parts', "CREATE TABLE order_return_item_parts (
		id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
		return_item_id  INT UNSIGNED NOT NULL DEFAULT 0,
		product_id      INT UNSIGNED NOT NULL DEFAULT 0,
		quantity        INT UNSIGNED NOT NULL DEFAULT 0,
		kept_quantity   INT UNSIGNED NOT NULL DEFAULT 0,
		fit_quantity    INT UNSIGNED NULL DEFAULT NULL,
		kept_amount     BIGINT NOT NULL DEFAULT 0,
		refunded_quantity INT UNSIGNED NULL DEFAULT NULL,
		PRIMARY KEY (id),
		UNIQUE KEY uq_return_item_part (return_item_id, product_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

}

// 11.0.415 - What an hour of tracked time costs: ws_time_rates. user_id 0 is
// everyone, erp_account_id 0 any customer, channel_id 0 any channel. rate is in
// minor units of the currency for one hour; 0 is a rate, not charged, so the
// column has no default and a row always names it. No row is written.
function upgrade_2026_11_0_ws_time_rates() {

	install_create_table('ws_time_rates', "CREATE TABLE ws_time_rates (
		id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
		user_id         INT UNSIGNED NOT NULL DEFAULT 0,
		erp_account_id  INT UNSIGNED NOT NULL DEFAULT 0,
		channel_id      INT UNSIGNED NOT NULL DEFAULT 0,
		rate            BIGINT NOT NULL,
		currency        CHAR(3) NOT NULL DEFAULT '',
		updated_at      INT UNSIGNED NOT NULL DEFAULT 0,
		updated_by      INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_rate (user_id, erp_account_id, channel_id, currency),
		KEY idx_channel (channel_id),
		KEY idx_account (erp_account_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

}

// 11.0.416 - Seven indexes for lists and counts that read a whole table.
// visitor_content_hourly.idx_item_date_views answers the views of one kind of
// content over some days from the index alone; idx_item is its first two
// columns, so it goes, and only once the longer index is there: a run cut off
// between the two leaves both, and the next one drops it. No other index is
// replaced: email_recipients.email_campaign_id also hands out the recipients
// of a campaign in the order of their id, which idx_campaign_complete cannot.
// No column and no row is changed. An ALTER cannot be cut in two, so each is
// one statement and one that is missing waits for the next pass once this
// one's budget is spent.
function upgrade_2026_11_0_list_reader_indexes() {

	$indexes = array(
		array('visitor_content_hourly', 'idx_item_date_views', 'INDEX idx_item_date_views (item_type, item_id, stat_date, views)'),
		array('products', 'idx_seo_stale', 'INDEX idx_seo_stale (seo_analysis_current, timestamp)'),
		array('email_recipients', 'idx_campaign_complete', 'INDEX idx_campaign_complete (email_campaign_id, complete)'),
		array('ws_mail_conversations', 'idx_user', 'INDEX idx_user (user_id)'),
		array('ws_messages', 'idx_created', 'INDEX idx_created (created_at)'),
		array('files', 'idx_folder', 'INDEX idx_folder (folder)'),
		array('page', 'idx_page_style', 'INDEX idx_page_style (page_style)'),
	);

	foreach ($indexes as $index) {

		if (!install_table_exists($index[0])) {

			install_skipped(lang(array('string' => 'table {var:1} does not exist, skipped', 'vars' => $index[0])));

			continue;

		}

		if (install_pass_spent() && !install_index_exists($index[0], $index[1])) {

			install_pause(lang(array('string' => 'The index {var:1} follows in the next pass', 'vars' => $index[0] . '.' . $index[1])));

		}

		install_add_index($index[0], $index[1], $index[2]);

	}

	if (install_table_exists('visitor_content_hourly') && install_index_exists('visitor_content_hourly', 'idx_item_date_views')) {

		install_drop_index('visitor_content_hourly', 'idx_item');

	}

	install_note(lang('Seven lists and counts are read through indexes of their own, among them the page views of a product and the files of a folder. No record is changed.'), 'work');

}

// 11.0.417 - With double opt-in on, a contact's opt-in follows its
// confirmation (includes/fn/opt_in_confirmation.php): the step brings the
// stored contacts to that rule once, refused where the address had refused,
// else not asked. Only a contact that the consent log and the audit trail both
// show is changed, each with one line in the consent log. No schema change;
// nothing is announced or mailed.
//
// The consent log is read by its primary key, 5,000 lines at a time. The
// config_text row opt_in_confirmation keeps the last line read, so a pass or a
// request cut short goes on from there, and 'done' at the end. A site that
// never asked for a confirmation gets no row.
function upgrade_2026_11_0_opt_in_confirmation() {

	foreach (array('consent_log', 'audit_log', 'contacts', 'config_text') as $table) {

		if (!install_table_exists($table)) {

			install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => $table)));

			return;

		}

	}

	$place = (string) db_value("SELECT value FROM config_text WHERE name = 'opt_in_confirmation'");
	$first = 0;

	if (($place !== 'done') && install_column_exists('contacts', 'opt_in_unasked') && (pg_privacy_person_token('a@example.com') !== '')) {

		$first = (int) db_value("SELECT MIN(id) FROM consent_log WHERE (id > '" . (int) $place . "') AND (channel = 'email') AND (status = 'pending') AND (source = 'form')");

	}

	static $changed = 0;

	if (($first <= 0) && (($place === '') || ($place === 'done'))) {

		install_skipped(lang('Contacts: no opt-in waits for a confirmation'));

		return;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/opt_in_confirmation.php');

	$keep = function ($value) {

		return db_q("INSERT INTO config_text (name, value) VALUES ('opt_in_confirmation', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)", array((string) $value)) !== false;

	};

	$after = $first - 1;
	$last = ($first > 0) ? (int) db_value("SELECT MAX(id) FROM consent_log") : 0;
	$read = false;

	while (($first > 0) && ($after < $last)) {

		if ($read && (install_pass_seconds() >= install_pause_budget())) {

			install_pause(lang(array('string' => 'Contacts: the opt-ins are being matched with their confirmations, line {var:1} of {var:2}', 'vars' => array($after, $last))));

		}

		$to = min($last, $after + 5000);
		$count = pg_opt_in_confirmation_apply($after, $to);

		if (($count === false) || !$keep($to)) {

			return;

		}

		$changed += $count;
		$after = $to;
		$read = true;

	}

	$keep('done');

	if ($changed > 0) {

		install_ran(lang(array('string' => 'Contacts: the opt-in of {var:1} contacts is off until they confirm it', 'vars' => $changed)));

	} else {

		install_skipped(lang('Contacts: no opt-in waits for a confirmation'));

	}

}

// 11.0.418 - The contact binding of a form field is plain text:
// form_fields.contact_field, VARCHAR(32) DEFAULT NULL. As a list of values it
// did not hold opt_in_sms and stored it as ''. The bindings are the list of
// pg_cf_contact_fields(), which every save checks. Stored values and the
// collation stay. A designed form saved before has its binding in its layout:
// the rows that lost it get it from there.
function upgrade_2026_11_0_contact_binding_text() {

	$column = install_table_exists('form_fields') ? db_item("SHOW FULL COLUMNS FROM `form_fields` WHERE Field = 'contact_field'") : null;

	if (!is_array($column) || !$column) {

		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'form_fields.contact_field')));

		return;

	}

	if (stripos((string) $column['Type'], 'enum(') !== 0) {

		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'form_fields.contact_field VARCHAR')));

	} else {

		if (install_pass_spent()) {

			install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'form_fields.contact_field')));

		}

		$collation = (string) ($column['Collation'] ?? '');

		install_modify_column('form_fields', 'contact_field', "VARCHAR(32)"
			. ((preg_match('/^\w+$/', $collation) === 1) ? ' COLLATE ' . $collation : '')
			. " DEFAULT NULL");

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_binding_fill.php');

	$filled = pg_form_binding_fill('opt_in_sms');

	if ($filled > 0) {

		install_ran(lang(array('string' => 'Forms: {var:1} question{suffix:1} connected to SMS Opt-In in the design took that connection again. Answers sent before are not recorded as consent.', 'vars' => array($filled), 'suffix' => array(($filled === 1) ? '' : 's'))));

	}

}

// 11.0.419 - A person's conversations with their assistants
// (includes/workspace/assistant_conversations.php): ws_channel_eras.
// continues_id is the kept conversation this one goes on from, in any talk
// of the same person, 0 for none, with an index for "is this one continued";
// pinned_at is when its person pinned it, 0 for not pinned;
// ws_channels.era_continues is what the conversation of now goes on from.
// Every row there stands alone and unpinned, as before: nothing is filled.
function upgrade_2026_11_0_conversation_parts() {

	install_add_column('ws_channel_eras', 'continues_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('ws_channel_eras', 'pinned_at', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('ws_channel_eras', 'idx_continues', 'INDEX idx_continues (continues_id)');

	install_add_column('ws_channels', 'era_continues', "INT UNSIGNED NOT NULL DEFAULT 0");

}

// 11.0.420 - The addresses of Fediverse accounts and notes compare exactly
// (includes/fn/activitypub_inbox.php, activitypub_outbox.php,
// activitypub_moderation.php): ap_blocks.value, ap_followers.actor_id,
// ap_reactions.actor_id, ap_outbox.inbox, comments.remote_actor and
// comments.remote_id.
//
// The host of an address has no letter case and is written in lower case
// (pg_ap_address()); the path is the account's own, so two that differ in a
// letter's case or accent are two accounts. The steps that create the tables
// and add the two columns of comments have the same shape; this one is for a
// database that ran them before. 11.0.392 reads the same columns from
// pg_exact_columns(), so most are exact when this step looks. The keys are
// rebuilt by the MODIFY; rows that differed under the looser collation differ
// under the exact one, so no key can refuse a row.
//
// Rows stored with capitals in the host are written over in lower case, or
// the exact comparison would not find them. A reaction's key is made of its
// actor's address, so it is made again. A row whose lower-case twin is there
// (the same account, kind and object) goes. The second run finds none.
function upgrade_2026_11_0_fediverse_addresses_exact() {

	$columns = array(
		array('ap_followers', 'actor_id'),
		array('ap_reactions', 'actor_id'),
		array('ap_blocks', 'value'),
		array('ap_outbox', 'inbox'),
		array('comments', 'remote_actor'),
		array('comments', 'remote_id'),
	);

	foreach ($columns as $address) {

		list($table, $name) = $address;

		if (!install_table_exists($table)) {

			continue;

		}

		$column = db_item("SHOW FULL COLUMNS FROM " . $table . " WHERE Field = '" . $name . "'");

		if (is_array($column) && isset($column['Collation']) && ($column['Collation'] === 'utf8mb4_bin')) {

			install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => $table . '.' . $name . ' (utf8mb4_bin)')));

		} else {

			if (install_pass_spent()) {

				install_pause(lang(array('string' => 'Fediverse addresses: {var:1} follows in the next pass', 'vars' => $table . '.' . $name)));

			}

			install_modify_column($table, $name, "VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT ''");

		}

		// Scheme, host and port: all before the third slash.
		$host = "SUBSTRING_INDEX(old." . $name . ", '/', 3)";
		$lower = "CONCAT(LOWER(" . $host . "), SUBSTRING(old." . $name . ", CHAR_LENGTH(" . $host . ") + 1))";
		$capitals = "(old." . $name . " LIKE '%://%') AND (" . $host . " NOT LIKE '%?%') AND (BINARY " . $host . " <> BINARY LOWER(" . $host . "))";
		$twin = "new." . $name . " = " . $lower;
		$key = '';

		if ($table === 'ap_reactions') {

			$twin = "new.reaction_key = SHA1(CONCAT(old.kind, '\n', " . $lower . ", '\n', old.object_id))";
			$key = "old.reaction_key = SHA1(CONCAT(old.kind, '\n', " . $lower . ", '\n', old.object_id)), ";

		} elseif ($table === 'ap_blocks') {

			$twin .= " AND new.kind = old.kind";

		}

		db("UPDATE IGNORE " . $table . " AS old SET " . $key . "old." . $name . " = " . $lower . " WHERE " . $capitals);

		// A delivery and a comment have no twin: no unique key holds them.
		if (($table !== 'ap_outbox') && ($table !== 'comments')) {

			db("DELETE old FROM " . $table . " AS old INNER JOIN " . $table . " AS new ON " . $twin . " AND new.id <> old.id WHERE " . $capitals);

		}

	}

}

// 11.0.421 - The orders placed before 11.0.407 get, once, the tax number and
// the tax office their screen shows today, the contact card's
// (pg_order_tax_fill_range(), includes/fn/order_tax_number.php), so a card
// changed later leaves them as they are. A cart takes its number when it is
// placed. No schema change.
//
// Orders are walked by their primary key, 5,000 ids at a time. The config_text
// row order_tax_number_fill keeps the last id done, so a pass or a request cut
// short goes on from there, and 'done' at the end, so a rerun never copies a
// card that changed since. The end is said from that row as it is read back,
// not from what this request counted: another one may have filled the orders.
function upgrade_2026_11_0_order_tax_number_fill() {

	foreach (array('orders.tax_number', 'orders.tax_office', 'config_text.value') as $name) {

		list($table, $column) = explode('.', $name);

		if (!install_table_exists($table) || !install_column_exists($table, $column)) {

			install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => $name)));

			return;

		}

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');

	$place = function () {

		return (string) db_value("SELECT value FROM config_text WHERE name = 'order_tax_number_fill'");

	};

	$keep = function ($value) {

		return db_q("INSERT INTO config_text (name, value) VALUES ('order_tax_number_fill', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)", array((string) $value)) !== false;

	};

	if ($place() === 'done') {

		install_skipped(lang('Orders: every order already keeps its own tax number'));

		return;

	}

	$after = (int) $place();
	$last = (int) db_value("SELECT MAX(id) FROM orders");
	$read = false;

	while ($after < $last) {

		if ($read && (install_pass_seconds() >= install_pause_budget())) {

			install_pause(lang(array('string' => 'Orders: the tax numbers are being copied from the contact cards, order {var:1} of {var:2}', 'vars' => array($after, $last))));

		}

		$to = min($last, $after + 5000);

		if ((pg_order_tax_fill_range($after, $to) === false) || !$keep($to)) {

			return;

		}

		$after = $to;
		$read = true;

	}

	if ($keep('done') && ($place() === 'done')) {

		install_ran(lang('Orders: every order placed until now keeps the tax number of its contact card'));

	}

}

// The "Order Shipped" e-mail of a shop installed from a beta of this
// version becomes a flow, as a new shop's does. Its installer wrote the profile
// after the step for upgraded sites had set its mark, so the profile
// stood above the mark and stayed one. No schema: the step marks the
// conversion due once more and the general job turns the profile
// (includes/fn/campaign_profile_switch.php). Only the installer's own profile
// counts, and only while no person made or changed one since. An upgraded
// site has no new_installation row; with the flow there, or the profile under
// the mark, a second run marks nothing.
function upgrade_2026_11_0_beta_shipping_mail_flow() {

	foreach (array('email_campaign_profiles', 'ws_flows', 'config_text') as $table) {

		if (!install_table_exists($table)) {

			install_skipped($table . ' does not exist, skipped');

			return;

		}

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');

	$mark = pg_profile_flow_switch_mark_beta_site(time());

	if ($mark['error'] !== '') {

		install_note(lang('E-mail campaign profiles: they keep sending as profiles, because the data folder cannot be written; make it writable and run the upgrade steps again to turn them into flows.'), 'do');

	} elseif ($mark['marked']) {

		install_note(lang('The shipping e-mail written at the installation becomes an automation flow at the general job\'s next run.'));

	} else {

		install_skipped('no untouched shipping e-mail of a beta\'s installer left as a profile, skipped');

	}

}

// 11.0.423 - The receipts, payments, cheques and notes written before their
// tables kept a name take the name and tax number their account has now, once
// (erp_cash_transactions, erp_cheques: account_title, account_tax_number; read
// by includes/erp/account_copy.php). Only an empty copy is filled, both columns
// at once; no other column is written. A bounce takes the copy of its cheque
// and a cancellation that of the movement it takes back, so the two sides
// carry one name even when the account was renamed between two passes. A row
// without an account, or whose account is gone or has no name, stays empty.
// The rows go in pieces of 5,000 ids with a pause between them; the rows still
// empty say where the next pass goes on, and a rerun finds none.
function upgrade_2026_11_0_erp_account_copy_fill() {

	foreach (array('erp_cheques', 'erp_cash_transactions') as $table) {

		foreach (array('account_title', 'account_tax_number') as $column) {

			if (!install_table_exists($table) || !install_column_exists($table, $column)) {

				install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => $table . '.' . $column)));

				return;

			}

		}

	}

	// Each: the table walked, the rows still due, the statements of a piece.
	$walks = array(
		array(
			'table'      => 'erp_cheques',
			'due'        => "FROM erp_cheques AS w INNER JOIN erp_accounts AS a ON a.id = w.account_id
				WHERE w.account_title = '' AND TRIM(a.title) <> ''",
			'statements' => array(
				"UPDATE erp_cheques AS w INNER JOIN erp_accounts AS a ON a.id = w.account_id
				SET w.account_title = TRIM(a.title), w.account_tax_number = TRIM(a.tax_number)
				WHERE w.account_title = '' AND TRIM(a.title) <> ''",
			),
		),
		array(
			'table'      => 'erp_cheques',
			'due'        => "FROM erp_cheques AS w INNER JOIN erp_cash_transactions AS c ON c.id = w.close_cash_id
				WHERE w.status = 'bounced' AND c.account_title = '' AND w.account_title <> ''",
			'statements' => array(
				"UPDATE erp_cash_transactions AS c INNER JOIN erp_cheques AS w ON w.close_cash_id = c.id
				SET c.account_title = w.account_title, c.account_tax_number = w.account_tax_number
				WHERE w.status = 'bounced' AND c.account_title = '' AND w.account_title <> ''",
			),
		),
		array(
			'table'      => 'erp_cash_transactions',
			'due'        => "FROM erp_cash_transactions AS w INNER JOIN erp_accounts AS a ON a.id = w.account_id
				WHERE w.account_title = '' AND TRIM(a.title) <> ''",
			'statements' => array(
				"UPDATE erp_cash_transactions AS w INNER JOIN erp_accounts AS a ON a.id = w.account_id
				SET w.account_title = TRIM(a.title), w.account_tax_number = TRIM(a.tax_number)
				WHERE w.doc_type <> 'cancel' AND w.account_title = '' AND TRIM(a.title) <> ''",
				// A cancellation has a higher id than the movement it takes
				// back, so that one was filled in this piece or before it.
				"UPDATE erp_cash_transactions AS w INNER JOIN erp_cash_transactions AS o ON o.id = w.doc_id
				SET w.account_title = o.account_title, w.account_tax_number = o.account_tax_number
				WHERE w.doc_type = 'cancel' AND w.account_title = '' AND o.account_title <> ''",
				// One whose movement is no longer there.
				"UPDATE erp_cash_transactions AS w INNER JOIN erp_accounts AS a ON a.id = w.account_id
				SET w.account_title = TRIM(a.title), w.account_tax_number = TRIM(a.tax_number)
				WHERE w.doc_type = 'cancel' AND w.account_title = '' AND TRIM(a.title) <> ''",
			),
		),
	);

	$filled = 0;

	foreach ($walks as $walk) {

		$due = db_item("SELECT COUNT(*) AS due, MIN(w.id) AS first_id, MAX(w.id) AS last_id " . $walk['due']);

		if (!is_array($due) || ((int) $due['due'] === 0)) {

			continue;

		}

		$after = (int) $due['first_id'] - 1;
		$last = (int) $due['last_id'];

		while ($after < $last) {

			if (($filled > 0) && (install_pass_seconds() >= install_pause_budget())) {

				install_pause(lang(array('string' => 'The older receipts and cheques are taking the name of their account: {var:1}, up to number {var:2}', 'vars' => array($walk['table'], $after))));

			}

			$to = (int) db_value("SELECT id FROM " . $walk['table'] . " WHERE id > '" . $after . "' ORDER BY id LIMIT 4999, 1");

			if (($to === 0) || ($to > $last)) {

				$to = $last;

			}

			foreach ($walk['statements'] as $statement) {

				db($statement . " AND w.id > '" . $after . "' AND w.id <= '" . $to . "'");

			}

			$filled++;
			$after = $to;

		}

		install_ran($walk['table'] . ': ' . (int) $due['due'] . ' row(s) took the name and tax number of their account');

	}

	if ($filled === 0) {

		install_skipped('erp_cash_transactions, erp_cheques: every row with an account already keeps its name');

		return;

	}

	install_note(lang('Accounting: older receipts, payments, cheques and notes now keep the name and tax number their account had at the update. An account renamed later no longer changes them.'));

}

// The settings and layout of a widget as one fingerprint, without what an
// installation fills in itself: the ids of the nodes and pages, the name a
// linked page got ("/episodes-2" reads "episodes"), the sample date, and the
// order of the keys.
function upgrade_2026_11_0_widget_fingerprint($config, $tree) {

	$plain = function ($node) use (&$plain) {

		unset($node['_id']);

		foreach ($node as $key => $value) {

			if (is_array($value)) {

				$node[$key] = $plain($value);

			} elseif (in_array($key, array('page_id', 'custom_form_page_id'), true)) {

				$node[$key] = 'page';

			} elseif (($key === 'href') && is_string($value) && (strpos($value, '/') === 0)) {

				$node[$key] = preg_replace('/-\d+$/', '', substr($value, strrpos($value, '/') + 1));

			}

		}

		if (isset($node['text'], $node['_bindings']['text']) && ($node['_bindings']['text'] === 'aired') && (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $node['text']) === 1)) {

			$node['text'] = 'day';

		}

		if (array_keys($node) !== range(0, count($node) - 1)) {

			ksort($node, SORT_STRING);

		}

		return $node;

	};

	return sha1((string) json_encode(array($plain((array) $config), $plain((array) $tree))));

}

// 11.0.424 - A detail widget keeps back what its list keeps back. The date
// filter is added where the stored widget is still exactly the template's,
// every public list of its form has that filter and the form has the date. A
// widget that was changed is named and left alone. Only the settings are
// written. A rerun finds the filter there.
function upgrade_2026_11_0_detail_date_filter() {

	$origin = 'pinegrap-podcast/episode_detail';
	$field = 'aired';
	$nothing = 'shared_components: every detail widget of the template keeps back what its list keeps back';
	$widgets = array();

	foreach (install_table_exists('shared_components') ? (array) db_items("SELECT id, name, system_region_config FROM shared_components WHERE system_region_config LIKE '%pinegrap-podcast%episode_detail%' ORDER BY id") : array() as $row) {

		$config = json_decode((string) $row['system_region_config'], true);

		// A page that is not published yet is named by its tab.
		if (is_array($config) && (($config['template_origin'] ?? '') === $origin) && (($config['regionType'] ?? '') === 'form_item_view') && is_numeric($config['custom_form_page_id'] ?? '')) {

			$widgets[] = array('id' => (int) $row['id'], 'name' => (string) $row['name'], 'config' => $config);

		}

	}

	// A new installation leaves here, before a file is loaded.
	if (!$widgets) {

		install_skipped($nothing);

		return;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/detail_date_filter.php');

	// The template's widget in each wording and language it was given out in.
	$shipped = array(
		'3792d201df443877dd0034ad0816be587d64cdf4',
		'94581721b3798926e0670b42a0f17108bc751e34',
		'f0f34b17bc37a010b61c1b4214316ab53a6c8565',
		'3b102c032593f0930b545909d2ec8aab3a8786b6',
		'0d2fe65cc9ab7d844e11cba73d3f788044e0c414',
		'3dc9bc3d1fb191f1a2a52662547b11f8a6a83176',
		'61b7539c8ebeebf768146dc043c55e80f62b6ffd',
		'32fd8a127c068d4581b2a8b7b7bafad33ec1285b',
	);

	$types = pg_record_file_widget_types();
	$added = 0;
	$changed = array();

	foreach ($widgets as $widget) {

		$form = (int) $widget['config']['custom_form_page_id'];

		if (!pg_record_file_widget_public($widget['config']) || isset(pg_detail_date_filter_fields($widget['config'])['until'][$field])) {

			continue;

		}

		$lists = array();
		$unheld = 0;

		foreach ((array) db_items("SELECT system_region_config FROM shared_components WHERE system_region_config LIKE '%" . $form . "%'") as $row) {

			$list = json_decode((string) $row['system_region_config'], true);

			if (is_array($list) && (($types[(string) ($list['regionType'] ?? '')] ?? '') === 'form_list_view') && pg_record_file_widget_form_matches($list, $form, '') && pg_record_file_widget_public($list)) {

				$lists[] = $list;
				$unheld += isset(pg_detail_date_filter_fields($list)['until'][$field]) ? 0 : 1;

			}

		}

		if (!in_array($field, pg_detail_date_filter_held($lists), true)) {

			continue;

		}

		$tree = json_decode((string) db_value("SELECT tree_json FROM shared_components WHERE id = '" . $widget['id'] . "'"), true);

		if (($unheld > 0)
			|| !is_array($tree)
			|| !in_array(upgrade_2026_11_0_widget_fingerprint($widget['config'], $tree), $shipped, true)
			|| ((int) db_value("SELECT COUNT(*) FROM form_fields WHERE page_id = '" . $form . "' AND name = '" . $field . "' AND type = 'date'") === 0)) {

			$changed[] = $widget['name'];

			continue;

		}

		$config = $widget['config'];
		unset($config['template_origin']);
		$config['filters'] = array(array('field' => $field, 'operator' => 'is less than or equal to', 'value' => '', 'dynamic_value' => 'current date'));
		$config['template_origin'] = $origin;

		db("UPDATE shared_components SET system_region_config = '" . e(json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "' WHERE id = '" . $widget['id'] . "'");

		$added++;

	}

	if ($added > 0) {

		// Pages kept before the filter are drawn again.
		if (function_exists('pg_page_cache_bump')) {

			pg_page_cache_bump();

		}

		install_ran('shared_components: ' . $added . ' detail widget(s) took the date filter of their list');
		install_note(($added === 1) ? lang('Design: 1 detail widget now keeps back what its list keeps back.') : lang(array('string' => 'Design: {var:1} detail widgets now keep back what their list keeps back.', 'vars' => $added)));

	} elseif (!$changed) {

		install_skipped($nothing);

	}

	if ($changed) {

		$left = (count($changed) === 1)
			? lang(array('string' => 'Design: the detail widget "{var:1}" was changed on this site and is left as it is. A detail widget keeps back what its list keeps back: give it the date filter of the list.', 'vars' => $changed[0]))
			: lang(array('string' => 'Design: these detail widgets were changed on this site and are left as they are: {var:1}. A detail widget keeps back what its list keeps back: give them the date filter of the list.', 'vars' => implode(', ', $changed)));

		if ($added > 0) {

			install_note($left, 'work');

		} else {

			install_skipped($left);

		}

	}

}

// 11.0.425 - The rooms and devices of bookings
// (includes/fn/booking_resources.php). booking_resources: one row a room or
// device; customer_sees 1 names it in the messages to the customer, exceptions
// are its days out of use in the shape of booking_staff.exceptions.
// booking_service_resources: what a service needs, one of each need_group; the
// key keeps a resource in one group of a service. booking_resource_uses: what
// a booking took, kept after it ends or is cancelled. New tables only, no row
// is written, and a site without a resource books as before.
function upgrade_2026_11_0_booking_resources() {

	install_create_table('booking_resources', "CREATE TABLE booking_resources (
		id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
		name           VARCHAR(100) NOT NULL DEFAULT '',
		enabled        TINYINT UNSIGNED NOT NULL DEFAULT 1,
		customer_sees  TINYINT UNSIGNED NOT NULL DEFAULT 1,
		sort_order     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		exceptions     TEXT NULL,
		created_at     INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at     INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('booking_service_resources', "CREATE TABLE booking_service_resources (
		service_id   INT UNSIGNED NOT NULL DEFAULT 0,
		resource_id  INT UNSIGNED NOT NULL DEFAULT 0,
		need_group   TINYINT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (service_id, resource_id),
		KEY idx_resource (resource_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('booking_resource_uses', "CREATE TABLE booking_resource_uses (
		booking_id   INT UNSIGNED NOT NULL DEFAULT 0,
		resource_id  INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (booking_id, resource_id),
		KEY idx_resource (resource_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

}

// 11.0.426 - The versions made in the Artifact Canvas: file_versions.artifact
// and its index. A database made since has both from the table's own step;
// one that ran the earlier shape gets them here. The rows already there take
// their mark from their documents.
function upgrade_2026_11_0_file_version_artifact() {

	if (!install_table_exists('file_versions')) {

		install_skipped(lang(array('string' => 'table {var:1} does not exist, skipped', 'vars' => 'file_versions')));

		return;

	}

	if (install_pass_spent() && !install_column_exists('file_versions', 'artifact')) {

		install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'file_versions.artifact')));

	}

	install_add_column('file_versions', 'artifact', "TINYINT UNSIGNED NOT NULL DEFAULT 0");

	if (install_pass_spent() && !install_index_exists('file_versions', 'idx_artifact')) {

		install_pause(lang(array('string' => 'The index {var:1} follows in the next pass', 'vars' => 'file_versions.idx_artifact')));

	}

	install_add_index('file_versions', 'idx_artifact', 'INDEX idx_artifact (artifact, file_id)');

	upgrade_2026_11_0_file_version_artifact_fill();

	install_note(lang('The pictures, animations, videos and presentations made in the Artifact Canvas are marked as such.'), 'work');

}

// Marks the rows there before the column, whichever run added it: ids in
// slices, one document in memory at a time, the marks of a slice in one
// short write. A document that cannot be read leaves its row at 0, and one
// over the megabyte a save keeps is not loaded. Once the pass's time is
// spent the rows read and found to be no artifact are set to 2, which every
// reader of the column takes as unmarked: the next pass reads only what is
// still 0, so each one moves on however the upgrade is driven. The last pass
// puts them back to 0.
function upgrade_2026_11_0_file_version_artifact_fill() {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_version_rows.php');

	$after = 0;

	do {

		$ids = (array) db_values(
			"SELECT version_id
			FROM file_versions
			WHERE
				(version_id > '" . $after . "')
				AND (artifact = 0)
				AND (redacted = 0)
			ORDER BY version_id
			LIMIT 200");

		$artifacts = array();

		$paused = false;

		foreach ($ids as $id) {

			$after = (int) $id;

			$json = (string) db_value(
				"SELECT doc_json
				FROM file_versions
				WHERE
					(version_id = '" . $after . "')
					AND (LENGTH(doc_json) <= 1048576)");

			if (pg_file_version_artifact($json) === 1) {

				$artifacts[] = $after;

			}

			if (install_pass_seconds() >= install_pause_budget()) {

				$paused = true;

				break;

			}

		}

		if (count($artifacts) > 0) {

			db("UPDATE file_versions SET artifact = 1 WHERE version_id IN (" . implode(', ', $artifacts) . ")");

		}

		if ($paused) {

			db("UPDATE file_versions SET artifact = 2 WHERE (version_id <= '" . $after . "') AND (artifact = 0)");

			install_pause(lang(array('string' => 'The versions made in the Artifact Canvas are being marked, up to number {var:1}', 'vars' => $after)));

		}

	} while (count($ids) > 0);

	db("UPDATE file_versions SET artifact = 0 WHERE artifact = 2");

}

// 11.0.427 - The proposed changes that belong to one chain, applied one after
// the other: chain_id is the same on all of them (0: no chain, a change of its
// own as every row so far) and chain_position is the place of each, from 1.
// No row is changed.
function upgrade_2026_11_0_ai_change_chains() {

	if (!install_table_exists('ws_ai_changes')) {

		install_skipped(lang(array('string' => 'table {var:1} does not exist, skipped', 'vars' => 'ws_ai_changes')));

		return;

	}

	install_add_column('ws_ai_changes', 'chain_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('ws_ai_changes', 'chain_position', "TINYINT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('ws_ai_changes', 'idx_chain', "INDEX idx_chain (chain_id)");

	install_note(lang('The changes an assistant proposes can belong together in one chain, in order. No record is changed.'), 'work');

}

// 11.0.428 - ship_tos.delivered_told_at: the time an address was announced as delivered,
// which is when its last goods arrived; 0 while it was not
// (includes/fn/delivery_told.php). Its return period runs from it, and a spare
// part sent later neither starts the period again nor is announced.
//
// An older address takes the time of its last arrival, so it is not announced
// again, where three things hold: every numbered parcel arrived, no unit is
// left to send, and no parcel left more than PG_SHIPMENT_LATER_DAYS after the
// one before. The return period runs from the last goods: with a part still to
// come it would end before that part arrives, and a repaired piece would open
// the return of an old sale again. The others keep 0 and read as before; one
// that waits for a part is announced when it arrives.
//
// The first statement fills the plain addresses, the loop asks
// pg_delivery_told_older() about the rest (a line marked shipped in part may
// be refunded, a cancelled order waits for nothing). Only a 0 is written, so
// a rerun changes nothing.
function upgrade_2026_11_0_delivered_told() {

	install_add_column('ship_tos', 'delivered_told_at', "INT UNSIGNED NOT NULL DEFAULT 0");

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_told.php');

	$left = "IF(shipped_at > 0, shipped_at, created_at)";

	db("UPDATE ship_tos
		INNER JOIN (
			SELECT ship_to_id, MAX(delivered_at) AS arrived
			FROM shipping_tracking_numbers
			WHERE (ship_to_id > 0) AND (TRIM(number) != '')
			GROUP BY ship_to_id
			HAVING (MIN(delivered_at) > 0) AND (COALESCE(MAX(" . $left . ") - MIN(NULLIF(" . $left . ", 0)), 0) <= " . (PG_SHIPMENT_LATER_DAYS * 86400) . ")
		) AS parcels ON parcels.ship_to_id = ship_tos.id
		SET ship_tos.delivered_told_at = parcels.arrived
		WHERE
			(ship_tos.delivered_told_at = 0)
			AND NOT EXISTS (
				SELECT 1 FROM order_items
				WHERE
					(order_items.ship_to_id = ship_tos.id)
					AND ((order_items.show_shipped_quantity != 0) OR (order_items.shipped_quantity > 0))
					AND (order_items.shipped_quantity < order_items.quantity))");

	$filled = max(0, (int) mysqli_affected_rows(db::$con));
	$last_id = 0;

	do {

		$rows = (array) db_items("SELECT ship_tos.id, ship_tos.order_id
			FROM ship_tos
			WHERE
				(ship_tos.id > '" . $last_id . "')
				AND (ship_tos.delivered_told_at = 0)
				AND EXISTS (
					SELECT 1 FROM shipping_tracking_numbers AS parcel
					WHERE (parcel.ship_to_id = ship_tos.id) AND (TRIM(parcel.number) != '') AND (parcel.delivered_at > 0))
			ORDER BY ship_tos.id
			LIMIT 200");

		foreach ($rows as $row) {

			$last_id = (int) $row['id'];
			$order_id = (int) $row['order_id'];
			$at = pg_delivery_told_older(pg_delivery_told_parcels($last_id), pg_order_address_units($order_id)[$last_id] ?? array(), pg_delivery_told_closed($order_id));

			if ($at > 0) {

				db("UPDATE ship_tos SET delivered_told_at = '" . $at . "' WHERE (id = '" . $last_id . "') AND (delivered_told_at = 0)");

				$filled += max(0, (int) mysqli_affected_rows(db::$con));

			}

		}

		// The next pass starts from the first row again and passes over those
		// filled so far; it pauses only after a write, so every pass gets
		// further.
		if (($filled > 0) && (count($rows) === 200) && (install_pass_seconds() >= install_pause_budget())) {

			install_pause('ship_tos.delivered_told_at: older delivered addresses are being filled, up to id ' . $last_id . '.');

		}

	} while (count($rows) === 200);

	if ($filled === 0) {

		install_skipped('ship_tos.delivered_told_at: no older delivered address to fill');

		return;

	}

	install_ran('ship_tos.delivered_told_at: ' . $filled . ' older delivered address(es) filled with the time of their last arrival');

	install_note(lang('Orders: an order sent in parts is announced as delivered once, when its last goods arrive, and the return period runs from that day. Orders delivered before the upgrade are not announced again.'));

}

// 11.0.429 - A product's pictures have an order and an alt text:
// products_images_xref.id, sort_order and alt, products.image_alt. A picture
// already there keeps the place 0 and is read by its id, so the ids have to
// follow the order the rows are read in today: ALGORITHM=COPY copies them one
// after another, while MySQL 8 builds the table from several threads at once
// and numbers some products' pictures in another order. sort_order comes last
// of the columns: with it there the readers take the others for granted.
function upgrade_2026_11_0_product_pictures() {

	install_add_column('products_images_xref', 'id', "INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST, ALGORITHM=COPY");
	install_add_column('products_images_xref', 'alt', "VARCHAR(255) NOT NULL DEFAULT ''");

	if (install_pass_spent() && !install_column_exists('products', 'image_alt')) {

		install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'products.image_alt')));

	}

	install_add_column('products', 'image_alt', "VARCHAR(255) NOT NULL DEFAULT ''");
	install_add_column('products_images_xref', 'sort_order', "SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER file_name");
	install_add_index('products_images_xref', 'idx_product_sort', 'INDEX idx_product_sort (product, sort_order)');

}

// 11.0.430 - orders.staff_note, what the staff write on an order for each
// other; no buyer reads it. orders.return_paid, what a return paid on the order
// it is exchanged for, in minor units. Both in one ALTER: where the server
// cannot add them in place, the orders are copied once.
function upgrade_2026_11_0_order_staff_note() {

	install_add_columns('orders', array(
		'staff_note'  => "TEXT NULL",
		'return_paid' => "BIGINT UNSIGNED NOT NULL DEFAULT 0",
	));

}

// 11.0.431 - The page views per hour and the pages with a stale SEO score, each read
// through an index of its own. visitor_content_hourly.idx_date_content answers
// the views of some days by page, record or product from the index alone. It
// takes the place of idx_date_views, which no read picks: that one goes once
// the longer index is there, so a run cut off between the two is finished by
// the next one. page.idx_seo_stale is the twin of products.idx_seo_stale. No
// column and no row is changed; each ALTER is one statement and waits for the
// next pass once this one's budget is spent.
function upgrade_2026_11_0_content_date_index() {

	$indexes = array(
		array('visitor_content_hourly', 'idx_date_content', 'INDEX idx_date_content (stat_date, item_type, item_id, page_id, stat_hour, views)'),
		array('page', 'idx_seo_stale', 'INDEX idx_seo_stale (seo_analysis_current, page_timestamp)'),
	);

	foreach ($indexes as $index) {

		if (!install_table_exists($index[0])) {

			install_skipped(lang(array('string' => 'table {var:1} does not exist, skipped', 'vars' => $index[0])));

			continue;

		}

		if (install_pass_spent() && !install_index_exists($index[0], $index[1])) {

			install_pause(lang(array('string' => 'The index {var:1} follows in the next pass', 'vars' => $index[0] . '.' . $index[1])));

		}

		install_add_index($index[0], $index[1], $index[2]);

	}

	if (install_table_exists('visitor_content_hourly') && install_index_exists('visitor_content_hourly', 'idx_date_content')) {

		install_drop_index('visitor_content_hourly', 'idx_date_views');

	}

}

// 11.0.432 - The order lines sold on pre-order are found through an index on
// their day: the dashboard, the pick waves and the automatic labels ask
// whether one is out (includes/fn/preorder.php, pg_preorder_lines_out_sql()),
// and read a year of orders for it. No row is changed. The index is waited
// for only while it is missing and this pass's budget is spent.
function upgrade_2026_11_0_order_item_preorder_index() {

	if (install_pass_spent() && !install_index_exists('order_items', 'idx_preorder_date')) {

		install_pause(lang(array('string' => 'The index {var:1} follows in the next pass', 'vars' => 'order_items.idx_preorder_date')));

	}

	install_add_index('order_items', 'idx_preorder_date', 'INDEX idx_preorder_date (preorder_date)');

	install_note(lang('The order lines sold on pre-order are read through an index of their own. No record is changed.'), 'work');

}

// 11.0.433 - order_documents.source: who accepted the documents kept with an
// order. '' is the buyer, 'panel' staff who acted as the customer to take an
// order on the phone (pg_legal_documents_store()). A fresh table is made with
// the column (11.0.1); a row already there stays as it is and reads as the
// buyer's.
function upgrade_2026_11_0_order_document_source() {

	install_add_column('order_documents', 'source', "VARCHAR(16) NOT NULL DEFAULT '' AFTER user_agent");

}

// 11.0.434 - The answers of a bundle's parts. A part with a product form of
// its own (a cup with a text engraved on it) is asked on the bundle's order
// line, and part_product_id says which of the line's products an answer
// belongs to; 0 is the line's own form, which every row so far is. Not read
// from form_fields.product_id: a product form made again from its template
// has new fields, and the answers given before point to none.
//
// Added last and in place where the server can, else the table is copied
// (install_heavy_tables()). No index: a line's answers are found by
// order_item_id. A second run finds the column and does nothing.
//
// order_item_components.product_title is the name a part was sold under, as
// order_items.product_title is the line's, so its answers and the contents
// keep a name when the product is renamed or deleted. '' says it was not kept,
// as for every bundle sold before the step; none is filled.
function upgrade_2026_11_0_form_data_part() {

	$columns = array(
		'part_product_id' => "INT UNSIGNED NOT NULL DEFAULT 0",
	);

	if (!install_add_columns_instant('form_data', $columns)) {

		foreach ($columns as $column => $definition) {

			if (install_pass_spent() && !install_column_exists('form_data', $column)) {

				install_pause(lang(array('string' => 'form_data: a large table; {var:1} follows in the next pass', 'vars' => $column)));

			}

			install_add_column('form_data', $column, $definition);

		}

	}

	if (install_pass_spent() && install_table_exists('order_item_components') && !install_column_exists('order_item_components', 'product_title')) {

		install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'order_item_components.product_title')));

	}

	install_add_column('order_item_components', 'product_title', "VARCHAR(255) NOT NULL DEFAULT ''");

	install_note(lang('Orders: an answer to a product form can belong to a product inside a bundle, and every page and print of the order shows it under that product. Orders so far stay as they are.'));

}

// 11.0.435 - An address that leaves in several parcels has a pack for each:
// order_packs.parcel_no, unique with the address, in place of one row an
// address. A parcel's number is a name, not the order the parcels leave in.
// order_packs.location_id is the stock location the parcel was packed at (0
// the order's own), shipment_labels.pack_id the pack a label was made for (0
// none). A label of before is tied only where its address has one pack.
function upgrade_2026_11_0_order_pack_parcels() {

	install_add_column('order_packs', 'parcel_no', "SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER ship_to_id");
	install_add_column('order_packs', 'location_id', "INT UNSIGNED NOT NULL DEFAULT 0 AFTER wave_id");

	// The new key stands before the old one goes: an address is never without
	// one that keeps two rows of one parcel apart.
	install_add_index('order_packs', 'uniq_ship_to_parcel', 'UNIQUE KEY uniq_ship_to_parcel (ship_to_id, parcel_no)');
	install_drop_index('order_packs', 'uniq_ship_to');

	install_add_column('shipment_labels', 'pack_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_index('shipment_labels', 'idx_shipment_label_pack', 'INDEX idx_shipment_label_pack (pack_id)');

	db("UPDATE order_packs
		INNER JOIN pick_waves ON pick_waves.id = order_packs.wave_id
		SET order_packs.location_id = pick_waves.location_id
		WHERE (order_packs.location_id = 0) AND (pick_waves.location_id > 0)");

	$placed = max(0, (int) db_value("SELECT ROW_COUNT()"));

	// A label a marketplace made (its driver is the marketplace) and one that
	// brings goods back belong to no pack, nor does the label of goods that
	// left before the pack was begun ("apart", pg_pack_scan_lines_store()).
	$marketplace = install_table_exists('marketplace_accounts')
		? " AND NOT EXISTS (SELECT 1 FROM marketplace_accounts WHERE marketplace_accounts.provider = shipment_labels.driver)"
		: '';

	db("UPDATE shipment_labels
		INNER JOIN (
			SELECT ship_to_id, MIN(id) AS pack_id
			FROM order_packs
			GROUP BY ship_to_id
			HAVING (COUNT(*) = 1) AND (MIN(parcel_no) = 1) AND (COALESCE(MAX(scan_lines), '') NOT LIKE '%\"apart\":%')
		) AS packs ON packs.ship_to_id = shipment_labels.ship_to_id
		SET shipment_labels.pack_id = packs.pack_id
		WHERE (shipment_labels.pack_id = 0) AND (shipment_labels.is_return = 0)" . $marketplace);

	$tied = max(0, (int) db_value("SELECT ROW_COUNT()"));

	if (($placed + $tied) === 0) {

		install_skipped('order_packs, shipment_labels: no earlier pack or label to complete');

		return;

	}

	install_ran('order_packs, shipment_labels: ' . $placed . ' pack(s) got the location of their wave, ' . $tied . ' label(s) their pack');

}

// 11.0.436 - What an assistant was allowed for good. user_id is whose work it
// is for, channel_id the channel of an application working by itself, both 0
// on the whole site's row; assistant is its key ("ai", "claude", "mcp:<id>",
// "agent:<id>", "model:<id>"). Taking it back deletes the row.
function upgrade_2026_11_0_standing_leaves() {

	install_create_table('ws_standing_leaves', "CREATE TABLE ws_standing_leaves (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		user_id     INT UNSIGNED NOT NULL DEFAULT 0,
		channel_id  INT UNSIGNED NOT NULL DEFAULT 0,
		assistant   VARCHAR(16) NOT NULL DEFAULT '',
		kind        VARCHAR(32) NOT NULL DEFAULT '',
		given_by    INT UNSIGNED NOT NULL DEFAULT 0,
		given_at    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uniq_leave (user_id, channel_id, assistant, kind),
		KEY idx_given_by (given_by)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('A person can allow an assistant a change for good, and take it back.'));

}

// 11.0.437 - The three kinds of memory (includes/workspace/channel_memory.php).
//
// ws_channel_memory.user_id: the person whose own record it is, in no channel
// and read by nobody else; 0 a channel's record or, with channel_id 0, the
// general memory's. written_via: the assistant that wrote the record for its
// writer (pinegrap_ai, claude, model), '' when they wrote it themselves. The
// table's creating step holds both; here they reach a database that ran it
// before. ws_profiles.assistant_memory: whether assistants use the person's
// own memory, on for everybody at the start. Every stored record stays as it
// is, a channel's or the general memory's.
function upgrade_2026_11_0_ws_memory_kinds() {

	if (install_table_exists('ws_channel_memory')) {

		install_add_column('ws_channel_memory', 'user_id', "INT UNSIGNED NOT NULL DEFAULT 0 AFTER channel_id");
		install_add_column('ws_channel_memory', 'written_via', "VARCHAR(16) NOT NULL DEFAULT '' AFTER updated_by_id");
		install_add_index('ws_channel_memory', 'idx_user', 'KEY idx_user (user_id, pinned, updated_at)');

	} else {

		install_skipped(lang(array('string' => 'table {var:1} does not exist, skipped', 'vars' => 'ws_channel_memory')));

	}

	if (install_table_exists('ws_profiles')) {

		install_add_column('ws_profiles', 'assistant_memory', "TINYINT UNSIGNED NOT NULL DEFAULT 1");

	} else {

		install_skipped(lang(array('string' => 'table {var:1} does not exist, skipped', 'vars' => 'ws_profiles')));

	}

	install_note(lang('Workspace: a person can have a memory of their own that only they and the assistants working for them read. The stored records stay in their channels and in the general memory.'));

}

// 11.0.438 - A field drawn as a number box keeps the kind `number` in
// form_fields.rules, as the design save writes it: the Summary of submitted
// forms adds up such a field alone. The fields of designs saved before take it
// from their stored design, form by form in id order (pg_form_number_box_page()).
// The place, with the forms whose design cannot be read, is kept in config_text,
// so a pass goes on where the one before it stopped. No column is added and
// nothing else of a field is changed.
function upgrade_2026_11_0_form_number_boxes() {

	$nothing = 'form_fields.rules: every field drawn as a number box says so';

	if (!install_table_exists('shared_components') || !install_column_exists('form_fields', 'rules')
		|| (install_place('form_number_boxes') === 'done')) {

		install_skipped($nothing);

		return;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_number_box.php');

	$place = json_decode(install_place('form_number_boxes'), true);
	$last = (int) ($place['page'] ?? 0);
	$marked = (int) ($place['marked'] ?? 0);
	$unread = (array) ($place['unread'] ?? array());
	$since = install_pass_seconds();
	$variants = array();

	if (install_table_exists('experiments') && install_table_exists('experiment_variants')) {

		foreach ((array) db_items("SELECT experiments.page_id, experiment_variants.draft_page_id
			FROM experiment_variants
			INNER JOIN experiments ON experiments.id = experiment_variants.experiment_id
			WHERE (experiments.status IN ('running', 'paused')) AND (experiment_variants.draft_page_id > 0)
			ORDER BY experiment_variants.id") as $row) {

			$variants[(int) $row['page_id']][] = (int) $row['draft_page_id'];

		}

	}

	do {

		$pages = array_map('intval', (array) db_values("SELECT DISTINCT page_id
			FROM form_fields
			WHERE (form_type = 'custom') AND (type = 'text box') AND (page_id > '" . $last . "')
			ORDER BY page_id
			LIMIT 100"));

		foreach ($pages as $page) {

			$found = pg_form_number_box_page($page, $variants[$page] ?? array());

			foreach ($found['lost'] as $field => $rules) {

				db("UPDATE form_fields SET rules = '" . e($rules) . "' WHERE id = '" . (int) $field . "'");

				$marked++;

			}

			if ($found['unread']) {

				$unread[] = $page;

			}

			$last = $page;

			if (install_slice_spent($since)) {

				install_place_keep('form_number_boxes', json_encode(array('page' => $last, 'marked' => $marked, 'unread' => $unread)));
				install_pause('form_fields.rules: the number boxes of the designed forms are being marked, up to page ' . $last . '.');

			}

		}

	} while (count($pages) === 100);

	install_place_keep('form_number_boxes', 'done');

	if ($marked > 0) {

		install_ran('form_fields.rules: ' . $marked . ' field(s) drawn as a number box marked as one');

	}

	if ($unread) {

		$names = (array) db_values("SELECT page_name FROM page WHERE page_id IN (" . implode(', ', array_map('intval', $unread)) . ") ORDER BY page_id LIMIT 20");

		install_skipped('form_fields.rules: the design of ' . count($unread) . ' form(s) could not be read (' . implode(', ', $names) . '); their number boxes are marked when the design is saved');

	} elseif ($marked === 0) {

		install_skipped($nothing);

	}

}

// 11.0.439 - An agent of an agent channel votes in its polls as itself
// (includes/workspace/poll_agent_votes.php): ws_poll_votes.app_id, 0 for a
// person's and a guest's vote. An agent's row has user_id and guest_id 0, so
// both keys take app_id in; the primary key keeps guest_id, which alone tells
// the guests' votes apart. No vote is changed.
function upgrade_2026_11_0_ws_poll_agent_votes() {

	if (!install_table_exists('ws_poll_votes') || !install_column_exists('ws_poll_votes', 'guest_id')) {

		install_skipped('ws_poll_votes.guest_id does not exist, skipped');

		return;

	}

	install_add_column('ws_poll_votes', 'app_id', "INT UNSIGNED NOT NULL DEFAULT 0 AFTER guest_id");

	foreach (array('PRIMARY' => array('PRIMARY KEY', 'poll_id, option_id, user_id, guest_id, app_id'), 'idx_voter' => array('INDEX idx_voter', 'poll_id, user_id, app_id')) as $name => $key) {

		$columns = array_map(function ($row) {
			return (string) $row['Column_name'];
		}, (array) db_items("SHOW INDEX FROM ws_poll_votes WHERE Key_name = '" . $name . "'"));

		if (implode(', ', $columns) === $key[1]) {

			install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'ws_poll_votes ' . $name . ' (app_id)')));

			continue;

		}

		// One statement, so the table is never without the key.
		db("ALTER TABLE ws_poll_votes " . ((count($columns) > 0) ? 'DROP ' . (($name === 'PRIMARY') ? 'PRIMARY KEY' : 'INDEX ' . $name) . ', ' : '')
			. "ADD " . $key[0] . " (" . $key[1] . ")");

		install_ran(lang(array('string' => '{var:1} changed', 'vars' => 'ws_poll_votes ' . $name)));

	}

}

// 11.0.440 - ws_task_notes.via_client_id: the oauth_clients id a note was
// written through, as ws_messages keeps it (11.0.184); 0: not through a
// connection. That connection alone changes and deletes the note over the API.
// The notes already there read 0 and stay as they are: which connection wrote
// them was never kept.
function upgrade_2026_11_0_ws_task_note_via() {

	if (!install_table_exists('ws_task_notes')) {

		install_skipped('ws_task_notes does not exist, skipped');

		return;

	}

	install_add_column('ws_task_notes', 'via_client_id', "INT UNSIGNED NOT NULL DEFAULT 0");

}

// 11.0.441 - What a return to the supplier found, kept on its stock move, so
// that its cancellation puts the average cost back (erp_stock_average_before(),
// includes/erp/stock.php): erp_stock_moves.average_before_fine, the average in
// millionths, and average_before_units, the units it ran over, typed as
// erp_product_costs.costed_quantity. NULL on every other move and on the
// returns made before the step; no row is filled.
function upgrade_2026_11_0_return_average_before() {

	$columns = array(
		'average_before_fine'  => "BIGINT NULL DEFAULT NULL",
		'average_before_units' => "DECIMAL(15,4) NULL DEFAULT NULL",
	);

	if (!install_add_columns_instant('erp_stock_moves', $columns)) {

		foreach ($columns as $column => $definition) {

			if (install_pass_spent() && !install_column_exists('erp_stock_moves', $column)) {

				install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'erp_stock_moves.' . $column)));

			}

			install_add_column('erp_stock_moves', $column, $definition);

		}

	}

}

// 11.0.442 - A service that no staff member takes (includes/fn/bookings.php):
// booking_services.own_hours holds its weekly hours, NULL while staff members
// take it. bookings.lane is the first room or device such a booking holds, 0
// on every booking there is, and joins the unique key, so two desks can be
// booked for one start. A new site's tables are made in this shape.
function upgrade_2026_11_0_booking_without_staff() {

	if (!install_table_exists('booking_services') || !install_table_exists('bookings')) {

		install_skipped('bookings does not exist, skipped');

		return;

	}

	install_add_column('booking_services', 'own_hours', "TEXT NULL AFTER deposit_product_id");
	install_add_column('bookings', 'lane', "INT UNSIGNED NOT NULL DEFAULT 0 AFTER paid_at");

	$columns = array_map(function ($row) {
		return (string) $row['Column_name'];
	}, (array) db_items("SHOW INDEX FROM bookings WHERE Key_name = 'idx_staff_slot'"));

	if (implode(', ', $columns) === 'staff_id, lane, slot_at') {

		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'bookings idx_staff_slot (lane)')));

		return;

	}

	// One statement, so the table is never without the key.
	db("ALTER TABLE bookings " . ((count($columns) > 0) ? 'DROP INDEX idx_staff_slot, ' : '')
		. "ADD UNIQUE INDEX idx_staff_slot (staff_id, lane, slot_at)");

	install_ran(lang(array('string' => '{var:1} changed', 'vars' => 'bookings idx_staff_slot')));

}

// 11.0.443 - The Site keeper's record (includes/workspace/site_keeper.php).
// living is 1 on the keeper the site has and NULL on one that ended, so the
// unique key lets one in and keeps every ended one. permission and report
// are JSON, NULL until they are given; share is in percent.
function upgrade_2026_11_0_ws_site_keepers() {

	install_create_table('ws_site_keepers', "CREATE TABLE ws_site_keepers (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		living      TINYINT UNSIGNED NULL DEFAULT 1,
		state       VARCHAR(16) NOT NULL DEFAULT 'set_up',
		assistant   VARCHAR(16) NOT NULL DEFAULT '',
		permission  MEDIUMTEXT NULL,
		share       TINYINT UNSIGNED NOT NULL DEFAULT 30,
		report      TEXT NULL,
		allowed_by  INT UNSIGNED NOT NULL DEFAULT 0,
		allowed_at  INT UNSIGNED NOT NULL DEFAULT 0,
		created_by  INT UNSIGNED NOT NULL DEFAULT 0,
		created_at  INT UNSIGNED NOT NULL DEFAULT 0,
		updated_by  INT UNSIGNED NOT NULL DEFAULT 0,
		updated_at  INT UNSIGNED NOT NULL DEFAULT 0,
		ended_at    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uq_living (living)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('The site can keep the record of its Site keeper.'), 'work');

}

// 11.0.444 - The conversations with the assistants whose person's account was
// deleted before a deletion took them along: only counted, for the summary.
// The Workspace's scheduled job deletes them, a few a run
// (pg_privacy_own_talks_sweep(), includes/fn/privacy_own_talks.php).
function upgrade_2026_11_0_talks_of_gone_accounts() {

	if (!install_column_exists('ws_channels', 'assistant')) {
		return;
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_talks.php');

	$count = (int) db_value("SELECT COUNT(*) FROM ws_channels WHERE " . pg_privacy_own_talks_gone_sql());

	if ($count > 0) {
		install_note(lang(array('string' => 'Workspace: the conversations with assistants of deleted accounts are deleted for good by the scheduled job. Conversation spaces found: {var:1}.', 'vars' => $count)));
	}

}

// 11.0.445 - Every Card Number filter of a saved Order Report with more than
// four digits keeps its last four, whatever its operator, by the rule a save
// uses (includes/fn/order_report_saved_filters.php). This cannot be undone:
// the rest of the number is kept nowhere. A second run finds nothing to cut.
function upgrade_2026_11_0_report_card_numbers() {

	if (!install_table_exists('order_report_filters')) {

		install_skipped('order_report_filters does not exist, skipped');

		return;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_report_saved_filters.php');

	$reports = array();

	foreach ((array) db_items("SELECT id, order_report_id, value FROM order_report_filters WHERE field = 'card_number' ORDER BY id") as $row) {

		$value = (string) $row['value'];

		// The rule drops what is not UTF-8, so the digits are counted first: a
		// value with four or fewer stays byte for byte.
		if ((int) preg_match_all('/\p{Nd}/u', mb_convert_encoding($value, 'UTF-8', 'UTF-8')) <= 4) {

			continue;

		}

		try {

			db("UPDATE order_report_filters SET value = '" . e(pg_order_report_card_number_last_four($value)) . "' WHERE id = '" . (int) $row['id'] . "'");

		} catch (InstallQueryException $e) {

			// The statement and the server's message may hold the digits.
			throw new InstallUpgradeException(lang(array('string' => 'MySQL error {var:1}: {var:2}', 'vars' => array($e->errno, 'order_report_filters.value, id ' . (int) $row['id']))));

		}

		$reports[(int) $row['order_report_id']] = true;

	}

	if (!$reports) {

		install_skipped('order_report_filters.value: no card number to cut');

		return;

	}

	install_ran((count($reports) === 1)
		? lang('Order Reports: 1 saved report now keeps only the last four digits of a card number.')
		: lang(array('string' => 'Order Reports: {var:1} saved reports now keep only the last four digits of a card number.', 'vars' => count($reports))));

}

// 11.0.446 - Claude's key works for Claude's requests alone from the moment
// an application is chosen (includes/workspace/claude_key_reach.php). A site
// that has one chosen keeps its key as it was: its application's id goes into
// the config_text row, once. A site without a choice gets no row, and one
// that is there, a later choice or the administrator's button, stays.
function upgrade_2026_11_0_ws_claude_key_before() {

	if (!install_table_exists('config_text') || !install_column_exists('config', 'ws_claude_app_id')) {

		install_skipped('config_text does not exist, skipped');

		return;

	}

	$app_id = (int) db_value("SELECT ws_claude_app_id FROM config LIMIT 1");

	if ($app_id <= 0) {

		install_skipped('no application is chosen for Claude, skipped');

		return;

	}

	if (db_value("SELECT name FROM config_text WHERE name = 'ws_claude_key_before'")) {

		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'config_text ws_claude_key_before')));

		return;

	}

	db("INSERT INTO config_text (name, value) VALUES ('ws_claude_key_before', '" . $app_id . "')");

	install_ran(lang(array('string' => '{var:1} changed', 'vars' => 'config_text ws_claude_key_before')));

	install_note(lang('Claude\'s key reaches what it did before. System Status says how to set it to work for Claude\'s requests alone.'));

}

// 11.0.447 - ws_profiles.assistant_past: whether assistants may look in the
// person's earlier conversations with them when asked about something said
// before (includes/workspace/assistant_past.php), on for everybody at the
// start.
function upgrade_2026_11_0_ws_profile_past() {

	if (install_table_exists('ws_profiles')) {

		install_add_column('ws_profiles', 'assistant_past', "TINYINT UNSIGNED NOT NULL DEFAULT 1");

	} else {

		install_skipped(lang(array('string' => 'table {var:1} does not exist, skipped', 'vars' => 'ws_profiles')));

	}

	install_note(lang('Workspace: an assistant can look in a person\'s earlier conversations when that person asks about something said before. Each person can turn it off in the Assistant column\'s menu.'));

}

// 11.0.448 - page_click_daily.kind takes the three counts of where visitors
// get stuck (includes/fn/page_trouble.php): rage, dead and left. The table's
// own step (11.0.224) creates it so; this one is for a database that ran the
// earlier shape. The values come after the old ones, so no row is rewritten.
function upgrade_2026_11_0_page_trouble_kinds() {

	// Only a site that counts already may have the earlier text on a page of its own.
	if (function_exists('pg_page_clicks_switch_on') && pg_page_clicks_switch_on()) {

		install_note(lang('Clicks and scrolling: renew the copy of the privacy text on your site. The text in Features now names rage clicks, dead clicks and forms left after a field was filled.'), 'do');

	}

	$kind = install_column_info('page_click_daily', 'kind');

	if (!is_array($kind)) {

		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'page_click_daily.kind')));

	} elseif (strpos((string) $kind['Type'], "'left'") !== false) {

		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'page_click_daily.kind left')));

	} else {

		install_modify_column('page_click_daily', 'kind', "ENUM('view','depth','element','other','rage','dead','left') NOT NULL DEFAULT 'view'");

	}

	install_note(lang('Clicks and scrolling: where it is switched on, the site now also counts rage clicks, dead clicks and forms left after a field was filled.'));

}

// 11.0.449 - booking_services.place: where a service's bookings take place,
// for a business with more than one address (pg_booking_place(),
// includes/fn/booking_messages.php). Empty names the organization's address,
// as every booking did before. The table's own step (11.0.157) creates it so;
// this one is for a database that ran the earlier shape.
function upgrade_2026_11_0_booking_service_place() {

	if (!install_table_exists('booking_services')) {

		install_skipped(lang(array('string' => 'table {var:1} does not exist, skipped', 'vars' => 'booking_services')));

		return;

	}

	install_add_column('booking_services', 'place', "VARCHAR(255) NOT NULL DEFAULT ''");

	install_note(lang('Bookings: a service can be given its own place in Settings, Bookings. Its bookings name it in the e-mails, on the booking page and in the calendar file; a service without one names the organization address, as before.'));

}

// 11.0.450 - A signed-in member's like of a record (includes/fn/
// record_likes.php, record_like.php). record_likes holds one row a member and
// record (forms.id); the primary key counts a record's likes, idx_user finds
// an account's for its data export and its deletion. No data is moved.
function upgrade_2026_11_0_record_likes() {

	install_create_table('record_likes', "CREATE TABLE record_likes (
		form_id           INT UNSIGNED NOT NULL,
		user_id           INT UNSIGNED NOT NULL,
		created_timestamp INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (form_id, user_id),
		KEY idx_user (user_id, created_timestamp)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

}

// 11.0.451 - ws_site_keeper_wakes: the single wakes a run of the Site keeper
// sets for its own duty (includes/workspace/site_keeper_single_wakes.php).
// living is 1 while a wake waits and NULL after, so the unique key lets one
// wait for a matter (the md5 of the duty and what it is about) and keeps the
// ended ones. outside says that the note was written after words from outside
// the team; chain counts the single wakes that led to it. status is waiting,
// taken, ran, removed or dropped.
function upgrade_2026_11_0_ws_site_keeper_wakes() {

	install_create_table('ws_site_keeper_wakes', "CREATE TABLE ws_site_keeper_wakes (
		id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
		keeper_id   INT UNSIGNED NOT NULL DEFAULT 0,
		duty        VARCHAR(30) NOT NULL DEFAULT '',
		matter      CHAR(32) NOT NULL DEFAULT '',
		living      TINYINT UNSIGNED NULL DEFAULT 1,
		chain       TINYINT UNSIGNED NOT NULL DEFAULT 0,
		note        VARCHAR(500) NOT NULL DEFAULT '',
		outside     TINYINT UNSIGNED NOT NULL DEFAULT 0,
		due_at      INT UNSIGNED NOT NULL DEFAULT 0,
		status      VARCHAR(12) NOT NULL DEFAULT 'waiting',
		job_id      INT UNSIGNED NOT NULL DEFAULT 0,
		run_id      INT UNSIGNED NOT NULL DEFAULT 0,
		created_at  INT UNSIGNED NOT NULL DEFAULT 0,
		taken_at    INT UNSIGNED NOT NULL DEFAULT 0,
		ended_at    INT UNSIGNED NOT NULL DEFAULT 0,
		ended_by    INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY uq_matter (keeper_id, matter, living),
		KEY idx_due (status, due_at)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note(lang('The Site keeper can remember the times at which it asks to be woken once more.'));

}

// 11.0.452 - a make: goods that go in leave the stock at their average cost
// and the goods that come out enter it with the sum of those
// (erp_stock_record(), includes/erp/stock.php). erp_makes is the entry,
// erp_make_items a row for each product in it: direction 'out' left the stock
// and went into the make, 'in' came out of it; cost_total is in the base
// currency's minor units. The moves are erp_stock_moves rows of three kinds of
// their own whose line_id is the erp_make_items row. The kinds come after the
// old ones, so no row is rewritten. Nothing writes a make yet, so the step
// leaves no note.
function upgrade_2026_11_0_erp_makes() {

	install_create_table('erp_makes', "CREATE TABLE erp_makes (
		id INT UNSIGNED NOT NULL AUTO_INCREMENT,
		make_date DATE NOT NULL DEFAULT '0000-00-00',
		status ENUM('done','cancelled') NOT NULL DEFAULT 'done',
		share_by ENUM('quantity','weight') NOT NULL DEFAULT 'quantity',
		note VARCHAR(255) NOT NULL DEFAULT '',
		cancel_reason VARCHAR(255) NOT NULL DEFAULT '',
		created_by INT UNSIGNED NOT NULL DEFAULT 0,
		created_at INT UNSIGNED NOT NULL DEFAULT 0,
		cancelled_by INT UNSIGNED NOT NULL DEFAULT 0,
		cancelled_at INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_date (make_date, id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_create_table('erp_make_items', "CREATE TABLE erp_make_items (
		id INT UNSIGNED NOT NULL AUTO_INCREMENT,
		make_id INT UNSIGNED NOT NULL DEFAULT 0,
		product_id INT UNSIGNED NOT NULL DEFAULT 0,
		direction ENUM('out','in') NOT NULL DEFAULT 'out',
		product_name VARCHAR(255) NOT NULL DEFAULT '',
		quantity DECIMAL(15,4) NOT NULL DEFAULT 0,
		cost_total BIGINT NOT NULL DEFAULT 0,
		sort SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY idx_make (make_id, sort),
		KEY idx_product (product_id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	$kind = install_column_info('erp_stock_moves', 'kind');

	if (!is_array($kind)) {

		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'erp_stock_moves.kind')));

	} elseif (strpos((string) $kind['Type'], "'make_undo'") !== false) {

		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'erp_stock_moves.kind make_undo')));

	} else {

		install_modify_column('erp_stock_moves', 'kind', "ENUM('purchase','sale','purchase_return','sales_return','cancel','make_out','make_in','make_undo') NOT NULL DEFAULT 'purchase'");

	}

}

// 11.0.453 - products.content_amount and content_unit: what one of a product
// contains, for its price per kilo, litre, metre or piece
// (includes/fn/unit_price.php). NULL and '' are no content, which every
// product there has.
function upgrade_2026_11_0_product_content() {

	$columns = array(
		'content_amount' => "DECIMAL(12,4) NULL DEFAULT NULL",
		'content_unit'   => "VARCHAR(16) NOT NULL DEFAULT ''",
	);

	if (!install_add_columns_instant('products', $columns)) {

		foreach ($columns as $column => $definition) {
			install_add_column('products', $column, $definition);
		}

	}

}

// 11.0.454 - The line of its own a subscription is renewed by once it is
// changed: subscriptions.quantity, and subscriptions.line_answers, the
// product form's answers as JSON. NULL is no change: the first order's line
// holds, as for every row before this step. The product is
// subscriptions.product_id. No row is filled.
function upgrade_2026_11_0_subscription_line() {

	install_add_column('subscriptions', 'quantity', "INT UNSIGNED NULL DEFAULT NULL");
	install_add_column('subscriptions', 'line_answers', "MEDIUMTEXT NULL DEFAULT NULL");

}

// 11.0.455 - The pages with a Messages element on the page itself are drawn
// again from their stored tree. Their bodies held the messages the editor's
// session had waiting at the save, for every visitor to read; drawn again they
// hold the placeholder each request fills (includes/fn/page_messages_redraw.php).
// Data only. The place is kept in config_text, so it pauses on a big site and a
// second run draws nothing.
function upgrade_2026_11_0_page_messages_redraw() {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_messages_redraw.php');

	pg_page_messages_redraw_run();

}

// 11.0.456 - An account's opening balance in lines, one ledger row for each
// document that was open on the day the books start: its number, its date and
// its due date on erp_account_transactions. A due date is what makes a row a
// line; the zero date is an opening in one amount, as every row there is
// today, and no row is filled. erp_settlements.opening_txn_id and its keys are
// in 11.0.395 for a site that has not run it yet; here they reach the one that
// has, whose key without the line goes once the new one stands.
function upgrade_2026_11_0_erp_opening_lines() {

	if (install_table_exists('erp_account_transactions')) {

		install_add_columns('erp_account_transactions', array(
			'opening_number'   => "VARCHAR(32) NOT NULL DEFAULT ''",
			'opening_date'     => "DATE NOT NULL DEFAULT '0000-00-00'",
			'opening_due_date' => "DATE NOT NULL DEFAULT '0000-00-00'",
		));

	}

	upgrade_2026_11_0_settlement_change_day();

	if (install_table_exists('erp_settlements')) {

		install_drop_index('erp_settlements', 'uniq_pair_day');

	}

}

// 11.0.458 - The clicks and the scroll depth by record: page_click_daily
// takes item_type and item_id at its end and one key on them, as the table's
// own step (11.0.224) makes it. The rows there are pages' own and hold ''
// and 0, the columns' defaults, so none is written. The columns go in at once
// where the server can; the key is one statement built over the table, so it
// waits for the next pass once this one's budget is spent.
function upgrade_2026_11_0_page_click_records() {

	if (!install_table_exists('page_click_daily')) {

		install_skipped(lang(array('string' => 'table {var:1} does not exist, skipped', 'vars' => 'page_click_daily')));

		return;

	}

	install_add_columns('page_click_daily', array(
		'item_type' => "VARCHAR(20) NOT NULL DEFAULT ''",
		'item_id' => "INT UNSIGNED NOT NULL DEFAULT 0",
	));

	if (install_pass_spent() && !install_index_exists('page_click_daily', 'idx_item_kind_day')) {

		install_pause(lang(array('string' => 'The index {var:1} follows in the next pass', 'vars' => 'page_click_daily.idx_item_kind_day')));

	}

	install_add_index('page_click_daily', 'idx_item_kind_day', 'INDEX idx_item_kind_day (item_type, item_id, kind, day, page_id)');

	install_note(lang('With Clicks and scrolling on, each article, product and product group is counted by itself too, from the update on. What was counted before stays with its page.'));

}

// 11.0.459 - The "Powered by Google Translate" line. The switch
// config.translation_attribution came on by default and drew nothing; now that
// pages draw the line, a site that is running starts with it off and its
// administrator turns it on. Once: the kept mark leaves what was chosen since
// alone when the steps run again. A new installation runs these steps too and
// keeps the switch on. No schema change; the pages kept in the cache go with
// the version's end.
function upgrade_2026_11_0_translation_attribution() {

	if (!install_table_exists('config_text') || !install_column_exists('config', 'translation_attribution')) {

		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'config.translation_attribution')));

		return;

	}

	if (install_place('translation_attribution_start') !== '') {

		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'config_text translation_attribution_start')));

		return;

	}

	if (pg_zone_whole_country_new_site(function_exists('pg_restore_state_read') ? pg_restore_state_read() : null)) {

		install_place_keep('translation_attribution_start', 'new');

		return;

	}

	db("UPDATE config SET translation_attribution = 0");

	install_place_keep('translation_attribution_start', 'off');

	install_note(lang('Languages: a page with Google translations nobody has reviewed can now show the line "Powered by Google Translate". It is off on this site; turn it on in Settings › Languages.'));

}

// 11.0.460 - Columns that readers and writers to come need, and columns too
// narrow for what is typed into them. No row is filled and no key is added.
// New: erp_invoices.no_tax_charged, 1 for a document issued while the shop
// charges no tax and every line is without tax; order_return_items
// .unsent_quantity, how many of the returned units had never left the shop when
// the return was refunded, NULL for one refunded before; the four reminder
// columns of erp_account_transactions, as erp_invoices has them;
// ws_personal_plans.repeat_day, the day of the month a plan keeps, 0 for the
// day of its first time; order_items.piece_places, how many places of a booking
// one unit of the line takes, NULL for a line sold before.
// Wider: a sum of an order above 2,147,483,647 minor units was stored as that
// number, and a text longer than its column was cut without a word. None of the
// widened columns is in an index. The orders table is rebuilt once.
function upgrade_2026_11_0_waited_columns() {

	$new = array(
		'erp_invoices' => array('no_tax_charged' => "TINYINT(1) NOT NULL DEFAULT 0"),
		'order_return_items' => array('unsent_quantity' => "INT(10) UNSIGNED NULL DEFAULT NULL"),
		'erp_account_transactions' => array(
			'overdue_notified_at' => "INT(10) UNSIGNED NOT NULL DEFAULT 0",
			'overdue_second_notified_at' => "INT(10) UNSIGNED NOT NULL DEFAULT 0",
			'overdue_snoozed_until' => "INT(10) UNSIGNED NOT NULL DEFAULT 0",
			'customer_notified_at' => "INT(10) UNSIGNED NOT NULL DEFAULT 0",
		),
		'ws_personal_plans' => array('repeat_day' => "TINYINT(3) UNSIGNED NOT NULL DEFAULT 0"),
		'order_items' => array('piece_places' => "INT(10) UNSIGNED NULL DEFAULT NULL"),
	);

	foreach ($new as $table => $columns) {

		if (!install_table_exists($table)) {

			install_skipped(lang(array('string' => 'table {var:1} does not exist, skipped', 'vars' => $table)));

			continue;

		}

		install_add_columns($table, $columns);

	}

	$wider = array(
		'orders' => array('subtotal' => 'bigint', 'total' => 'bigint', 'refunded_amount' => 'bigint', 'tax_number' => 32),
		'contacts' => array('company' => 255, 'business_zip_code' => 50, 'tax_number' => 32),
		'form_field_options' => array('label' => 1000, 'value' => 1000, 'email_address' => 255),
		'verified_shipping_addresses' => array('address_1' => 255, 'address_2' => 255),
	);

	foreach ($wider as $table => $widths) {

		upgrade_2026_11_0_widen_columns($table, $widths);

	}

	install_note(lang('Orders, contacts, form options and verified addresses hold longer texts, and the sum columns of an order have room for more than 21,474,836.47. No record is changed.'));

}

// The amounts of an order, its lines, its recipients, its payment and what
// follows from it: 34 columns that take an order's total or a part of it, and
// the two texts that were narrower than what is copied into them.
function upgrade_2026_11_0_order_amount_columns() {

	return array(
		'orders' => array('tax' => 'bigint', 'discount' => 'bigint', 'shipping' => 'bigint', 'commission' => 'bigint', 'gift_card_discount' => 'bigint', 'surcharge' => 'bigint', 'installment_charges' => 'bigint', 'gift_card_short' => 'bigint', 'return_paid' => 'bigint', 'billing_company' => 255),
		'ship_tos' => array('shipping_cost' => 'bigint', 'original_shipping_cost' => 'bigint'),
		'order_items' => array('price' => 'bigint', 'tax' => 'bigint', 'tax_total' => 'bigint', 'shipping' => 'bigint'),
		'order_tax_parts' => array('amount' => 'bigint'),
		'order_refunds' => array('amount_cents' => 'bigint'),
		'order_refund_attempts' => array('amount' => 'bigint'),
		'order_returns' => array('refund_amount' => 'bigint'),
		'order_return_item_parts' => array('kept_amount' => 'bigint'),
		'iyzipay_3ds_state' => array('subtotal_cents' => 'bigint', 'discount_cents' => 'bigint', 'installment_charge_cents' => 'bigint', 'base_total_cents' => 'bigint'),
		'applied_gift_cards' => array('amount' => 'bigint', 'old_balance' => 'bigint', 'new_balance' => 'bigint'),
		'commissions' => array('amount' => 'bigint'),
		'recurring_commission_profiles' => array('amount' => 'bigint'),
		'subscriptions' => array('amount' => 'bigint'),
		'subscription_events' => array('amount' => 'bigint'),
		'cart_recovery_touch' => array('completed_total' => 'bigint'),
		'customer_rhythm' => array('expected_value' => 'bigint'),
		'target_options' => array('value' => 1000),
		'visitors' => array('order_total' => 'bigint'),
	);

}

// 11.0.461 - Those columns made wider. A sum above the end of an int was
// stored as that end, 2,147,483,647 or 4,294,967,295 minor units, without a
// word, and a longer text was cut. Sign, NULL, default and collation stay, no
// row is changed and none of the columns is in an index. One ALTER a table,
// each in a pass of its own where the one before used the pass up; a server
// copies the whole table for it, visitors with every one of its partitions.
function upgrade_2026_11_0_order_amounts() {

	foreach (upgrade_2026_11_0_order_amount_columns() as $table => $widths) {

		upgrade_2026_11_0_widen_columns($table, $widths);

	}

	install_note(lang('Every amount of an order has room for more than 21,474,836.47: its lines, tax, shipping, discounts, refunds, returns, gift cards and commissions. The company on an order holds up to 255 characters. No record is changed.'));

}

// 11.0.462 - subscription_events.detail: room for the whole address on which a
// buyer confirms the payment of a renewal, which a payment service may make
// longer than 255 characters (pg_subscription_confirm_link_limit(),
// includes/fn/subscriptions.php). The table's own step (11.0.128) creates it so;
// a database that ran that step while the column held 255 gets it here. No row
// is changed and the column is in no index.
function upgrade_2026_11_0_subscription_link_room() {

	$detail = install_column_info('subscription_events', 'detail');

	if (!is_array($detail)) {

		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'subscription_events.detail')));

	} elseif (strtolower((string) $detail['Type']) === 'varchar(2048)') {

		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'subscription_events.detail (varchar(2048))')));

	} else {

		install_modify_column('subscription_events', 'detail', "VARCHAR(2048) NOT NULL DEFAULT ''");

	}

	install_note(lang('Subscriptions: the link on which a buyer confirms the payment of a renewal is kept whole, up to 2,048 characters. No record is changed.'));

}

// 11.0.463 - The return period an order was sold under:
// orders.return_period_days, the shop's own period in days on the day the order
// was completed (pg_return_period_keep(), includes/fn/return_period.php). NULL
// is not kept: no period of its own that day, or an order from before the
// column, which follows the setting as it is now; no row is filled. The column
// goes in place where the server can, else it copies the table, as 11.0.380
// does.
function upgrade_2026_11_0_order_return_period() {

	$definition = "SMALLINT UNSIGNED NULL DEFAULT NULL";

	if (!install_add_columns_instant('orders', array('return_period_days' => $definition))) {

		if (install_pass_spent() && !install_column_exists('orders', 'return_period_days')) {

			install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'orders.return_period_days')));

		}

		install_add_column('orders', 'return_period_days', $definition);

	}

	install_note(lang('Returns: an order keeps the return period of the day it was placed, so a shorter period no longer applies to it. The orders already there follow the setting.'));

}

// 11.0.464 - The highest contact number ever given, kept in config_text
// (contact_number_highest), so that a new contact never takes the number of a
// deleted one (includes/fn/contact_number.php). It is found once: the highest
// of the contacts table, its counter, the audit trail and the tables that keep
// a deleted contact's number. No contact is touched; a value already kept
// stays, for pg_contact_insert() raises it from then on.
function upgrade_2026_11_0_contact_number() {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_number.php');

	if (pg_contact_number_kept() > 0) {

		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'config_text ' . PG_CONTACT_NUMBER_ROW)));

		return;

	}

	// The tables are read whole on a large site, so in a pass of its own.
	if (install_pass_spent()) {
		install_pause(lang('The highest contact number is read in the next pass'));
	}

	$found = pg_contact_number_found();

	if (($found > 0) && pg_config_text_save(PG_CONTACT_NUMBER_ROW, (string) $found)) {
		install_ran(lang('A new contact never takes a number used before. No contact is changed.'));
	}

}

// 11.0.465 - The order an invoice's line came from, erp_invoice_items.order_id,
// so one invoice can stand for several orders (includes/erp/invoice_orders.php),
// and a key on it. No row is filled: a line with 0 is read through its
// invoice's header, which names the order. The column goes in place where the
// server can, else it copies the table, as 11.0.399 does; the key is one
// statement built over the table, so it waits for the next pass once this
// one's budget is spent.
function upgrade_2026_11_0_invoice_line_orders() {

	$definition = "INT UNSIGNED NOT NULL DEFAULT 0";

	if (!install_add_columns_instant('erp_invoice_items', array('order_id' => $definition))) {

		if (install_pass_spent() && !install_column_exists('erp_invoice_items', 'order_id')) {

			install_pause(lang(array('string' => 'The column {var:1} follows in the next pass', 'vars' => 'erp_invoice_items.order_id')));

		}

		install_add_column('erp_invoice_items', 'order_id', $definition);

	}

	if (install_pass_spent() && !install_index_exists('erp_invoice_items', 'idx_order')) {

		install_pause(lang(array('string' => 'The index {var:1} follows in the next pass', 'vars' => 'erp_invoice_items.idx_order')));

	}

	install_add_index('erp_invoice_items', 'idx_order', 'INDEX idx_order (order_id)');

}

// 11.0.466 - orders.opt_in, may the shop write marketing mail to the buyer, on
// the orders of a buyer who was at no checkout. The column's default is 1, and
// an exchange order, an order sent again, a renewal and a counter sale were
// written without it. A counter sale says no; the others take the first
// order's answer, and no where their address has refused since
// (includes/fn/order_opt_in.php). An order whose first order is gone, one
// placed at a checkout and what a contact or the consent log says stay as they
// are. No schema change.
//
// Orders are read by their primary key and renewals by their events', 5,000 at
// a time. A first order may itself be one of them (an exchange of a renewal),
// so the no is handed on again until a round changes nothing. It only turns a
// yes into a no. The config_text row order_opt_in keeps the part, the last id
// read and the orders changed, 'done' at the end: a pass goes on after it, and
// a rerun reads nothing.
function upgrade_2026_11_0_order_opt_in() {

	foreach (array('orders', 'subscriptions', 'subscription_events', 'contacts', 'config_text') as $table) {

		if (!install_table_exists($table)) {

			install_undone(__FUNCTION__, lang(array('string' => '{var:1} does not exist, skipped', 'vars' => $table)));

			return;

		}

	}

	$place = install_place('order_opt_in');

	if ($place === 'done') {

		install_skipped(lang('Orders: no order says yes to marketing mail without a question'));

		return;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_opt_in.php');

	// The refusal reads ask for columns that this version added.
	foreach (array('contacts', 'consent_log', 'config_text') as $table) {

		pg_schema_forget($table);

	}

	$place = json_decode($place, true);
	$part = (string) ($place['part'] ?? 'counter');
	$after = (int) ($place['after'] ?? 0);
	$changed = (int) ($place['changed'] ?? 0);
	$round = (int) ($place['round'] ?? 0);

	$next = array('counter' => 'follow', 'follow' => 'renewal', 'renewal' => 'follow_again', 'follow_again' => 'renewal_again', 'renewal_again' => 'follow_again');
	$since = install_pass_seconds();
	$read = false;

	while ($part !== '') {

		$last = (int) db_value("SELECT MAX(id) FROM " . ((strpos($part, 'renewal') === 0) ? 'subscription_events' : 'orders'));

		while ($after < $last) {

			if ($read && install_slice_spent($since)) {

				install_place_keep('order_opt_in', json_encode(array('part' => $part, 'after' => $after, 'changed' => $changed, 'round' => $round)));

				install_pause(lang(array('string' => 'Orders: the answer to marketing mail is being put right, {var:1} orders so far', 'vars' => array($changed))));

			}

			$to = min($last, $after + 5000);

			$rows = ($part === 'counter')
				? pg_order_opt_in_counter_repair($after, $to)
				: pg_order_opt_in_made_from_repair((strpos($part, 'renewal') === 0) ? 'renewal' : 'follow', $after, $to, substr($part, -6) !== '_again');

			$changed += $rows;
			$round += $rows;
			$after = $to;
			$read = true;

		}

		$after = 0;

		// A round ends with the renewals; one that changed nothing is the last.
		if ((strpos($part, 'renewal') === 0) && ($round === 0)) {

			$part = '';

		} else {

			$round = ((strpos($part, 'renewal') === 0) || ($part === 'counter')) ? 0 : $round;
			$part = $next[$part];

		}

	}

	install_place_keep('order_opt_in', 'done');

	if ($changed > 0) {

		install_ran(lang(array('string' => 'Orders: {var:1} orders on which nobody was asked no longer say yes to marketing mail', 'vars' => array($changed))));

	} else {

		install_skipped(lang('Orders: no order says yes to marketing mail without a question'));

	}

	install_note(lang('Orders: an exchange order, an order sent again and a renewal carry the first order\'s answer to marketing mail, and a counter sale says no. The orders you already have were put right the same way; what your contacts answered is unchanged.'));

}

// 11.0.467 - The forms of the pages that show a form widget are completed:
// the form or the field rows the page never got, because the widget stands
// inside another shared component or was changed while the page was not saved,
// are made, and a field nobody draws any more is not required. Nothing that is
// there is deleted or written otherwise. The pages left are kept in
// config_text form_widget_fields, so a pass ends when its time is up and the
// next one goes on; 'done' when every page was read. No schema change.
function upgrade_2026_11_0_form_widget_fields() {

	$place = install_place('form_widget_fields');

	if ($place === 'done') {

		install_skipped(lang('Forms: the fields of the pages showing a form widget are complete'));

		return;

	}

	if (!install_table_exists('shared_components')) {

		install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => 'shared_components')));

		return;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_widget_settle.php');

	if (!pg_multi_page_design_ready() || !pg_cf_page_form_ready()) {

		if (pg_form_widget_rows()) {

			install_undone(__FUNCTION__, lang('The fields of the pages showing a form widget were not completed, the tables of the forms or the pages are not complete'));

		} else {

			install_skipped(lang('Forms: the fields of the pages showing a form widget are complete'));

		}

		return;

	}

	$place = json_decode($place, true);

	if (!is_array($place) || !isset($place['left'])) {

		$place = array('left' => pg_form_widget_site_pages(), 'made' => array(), 'new' => array(), 'eased' => array(), 'fields' => 0);

	}

	$since = install_pass_seconds();
	$read = 0;

	while ($place['left']) {

		// Kept now and then too, for the pages nothing was done on: a pass cut
		// by the server would read them all again.
		if (($read > 0) && (($spent = install_slice_spent($since)) || (($read % 100) === 0))) {

			install_place_keep('form_widget_fields', json_encode($place));

			if ($spent) {

				install_pause(lang(array('string' => 'Forms: the fields of the pages showing a form widget are being completed. Pages left: {var:1}', 'vars' => array(count($place['left'])))));

			}

		}

		$page_id = (int) array_shift($place['left']);

		// A page whole, its place in the list with it, or not at all: cut
		// after a new field's row, the form's e-mail text would never name
		// the field, and cut after the form's, no note would name the page.
		db('START TRANSACTION');

		try {

			$done = pg_cf_reconcile_page_form($page_id, 0, array('__fields_only' => true, '__add_only' => true));

			if (!empty($done['created'])) {

				$place['made'][] = $page_id;

				// A form made here has no notice address yet.
				if (!empty($done['form_made'])) {

					$place['new'][] = $page_id;

				}

			}

			if (!empty($done['eased'])) {

				$place['eased'][] = $page_id;
				$place['fields'] += (int) $done['eased'];

			}

			if (!empty($done['created']) || !empty($done['eased'])) {

				install_place_keep('form_widget_fields', json_encode($place));

			}

			db('COMMIT');

		} catch (Throwable $stopped) {

			db_q('ROLLBACK');

			throw $stopped;

		}

		$read++;

	}

	// All of them by name, fifty a line. A pass cut between two lines leaves
	// the first in the log, so a line that is there is not written again.
	$logged = $place['new'] && install_table_exists('log');

	if ($logged) {

		install_place_keep('form_widget_fields', json_encode($place));

		foreach (array_chunk($place['new'], 50) as $ids) {

			$names = (array) db_values("SELECT page_name FROM page WHERE page_id IN (" . implode(', ', array_map('intval', $ids)) . ") ORDER BY page_name");
			$line = lang(array('string' => 'The update made the form of these pages; it has no notice e-mail address yet: {var:1}.', 'vars' => array(implode(', ', $names))));

			if (!db_value("SELECT 1 FROM log WHERE log_description = '" . e($line) . "' LIMIT 1")) {

				log_activity($line, 'SYSTEM');

			}

		}

	}

	install_place_keep('form_widget_fields', 'done');

	if (!$place['made'] && !$place['eased']) {

		install_skipped(lang('Forms: the fields of the pages showing a form widget are complete'));

		return;

	}

	// How many, and the first few pages by name.
	$told = function ($count, $ids) {

		if (!$ids) {

			return (string) $count;

		}

		$names = (array) db_values("SELECT page_name FROM page WHERE page_id IN (" . implode(', ', array_map('intval', array_slice($ids, 0, 5))) . ") ORDER BY page_name");
		$more = count($ids) - count($names);

		return $count . ' (' . implode(', ', $names) . (($more > 0) ? ' ' . lang(array('string' => 'and {var:1} more', 'vars' => array($more))) : '') . ')';

	};

	install_ran(lang(array('string' => 'Forms completed: {var:1}. Fields no longer required: {var:2}.', 'vars' => array(count($place['made']), (int) $place['fields']))));

	install_note(lang(array('string' => 'Forms that now keep answers lost before: {var:1}; form fields no longer required, as no page shows them: {var:2}.', 'vars' => array($told(count($place['made']), $place['made']), $told((int) $place['fields'], $place['eased'])))));

	if ($place['new']) {

		install_note(lang(array('string' => 'Check in the settings of each new form whom its notice e-mail goes to: {var:1}.', 'vars' => array($told(count($place['new']), $place['new']))))
			. (($logged && (count($place['new']) > 5)) ? ' ' . lang('The whole list is in the Site Log.') : ''), 'do');

	}

}

// 11.0.468 - How many units of a kept part the refund of its later return paid
// for: order_return_item_parts.refunded_quantity. NULL is a return of whole
// sets, one not refunded, or one refunded before the step, whose units are read
// by what arrived. No row is filled. The step that creates the table (11.0.414)
// brings the column; this one adds it where that step had run without it.
function upgrade_2026_11_0_return_paid_units() {

	install_add_column('order_return_item_parts', 'refunded_quantity', "INT UNSIGNED NULL DEFAULT NULL");

	install_note('Returns: when a part the buyer kept of a returned set comes back later, its refund now keeps how many units it paid for, so saying afterwards that one did not arrive does not pay for it twice. The returns already refunded stay as they are.', 'work');

}

// 11.0.469 - E-mail campaign profiles turned into flows once more. The
// conversion of 11.0.206 left the automatic e-mails no flow could start on or
// fill: a cart left, a due review, a product ordered, store credit and bought
// access about to end, a subscription's price or the subscription itself
// changed. They have a start and their fields now. No schema: the step marks
// the conversion due again where such a profile is left, and the general job
// turns it (includes/fn/campaign_profile_switch.php). A site whose conversion
// is still to come or under way needs no second mark, and one done since
// marks nothing, so a second run of the steps opens none.
function upgrade_2026_11_0_campaign_profile_flows_more() {

	foreach (array('email_campaign_profiles', 'ws_flows', 'config_text') as $table) {

		if (!install_table_exists($table)) {

			install_skipped($table . ' does not exist, skipped');

			return;

		}

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');

	pg_schema_forget('config_text');

	$mark = pg_profile_flow_switch_mark_learned(time());

	if ($mark['marked']) {

		install_note(lang(array('string' => 'E-mail campaign profiles: the general job looks again at the {var:1} profiles still left and turns into flows those a flow can now replace; the report is on the Automatic sends tab.', 'vars' => (int) $mark['profiles'])));

	} else {

		install_skipped('no e-mail campaign profile left that a flow can newly replace, skipped');

	}

}

// 11.0.470 - subscription_events.idx_order: a renewal order is marked only there,
// so which subscription an order renews is asked by the order, for each order
// whose access is opened, whose receipt is written or whose review is asked.
// The step that creates the table (11.0.128) brings the index; this one adds it
// where that step had run without it. No row is changed.
function upgrade_2026_11_0_subscription_events_order() {

	install_add_index('subscription_events', 'idx_order', "INDEX idx_order (order_id)");

	install_note('Subscriptions: which subscription an order renews is found at once, however many subscriptions the shop has. No record is changed.', 'work');

}

// 11.0.471 - ws_agents_deleted: the name of an agent deleted under Site
// Settings, for the lines it wrote. One row for each delete, as an application
// may be made an agent again: created_at and deleted_at say which lines of the
// application (app_id) were this agent's. Written by ws_agent_delete() and read
// by includes/workspace/deleted_agents.php. An agent deleted before the step
// has no row.
function upgrade_2026_11_0_ws_agents_deleted() {

	install_create_table('ws_agents_deleted', "CREATE TABLE ws_agents_deleted (
		id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
		app_id     INT UNSIGNED NOT NULL DEFAULT 0,
		kind       VARCHAR(16) NOT NULL DEFAULT '',
		handle     VARCHAR(32) NOT NULL DEFAULT '',
		name       VARCHAR(100) NOT NULL DEFAULT '',
		created_at INT UNSIGNED NOT NULL DEFAULT 0,
		deleted_at INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

	install_note('Workspace: what an agent wrote stays under its name after the agent is deleted, for the team and for a guest the channel is shared with.', 'work');

}

// 11.0.472 - ws_notes.updated_via_client_id and ws_note_versions.via_client_id:
// the oauth_clients id the last save of a note, or of a kept state, came
// through, as ws_messages keeps it (11.0.184); 0: not through a connection.
// The notes and versions already there read 0 and stay as they are: which
// connection wrote them was never kept.
function upgrade_2026_11_0_ws_note_via() {

	if (!install_table_exists('ws_notes') || !install_table_exists('ws_note_versions')) {

		install_skipped('ws_notes or ws_note_versions does not exist, skipped');

		return;

	}

	install_add_column('ws_notes', 'updated_via_client_id', "INT UNSIGNED NOT NULL DEFAULT 0");
	install_add_column('ws_note_versions', 'via_client_id', "INT UNSIGNED NOT NULL DEFAULT 0");

	install_note('Workspace: a note written by an application a person connected by signing in now names that application beside the person. Notes written before this update stay as they are.', 'work');

}

// 11.0.473 - The access setting of a classic form item view page goes over to
// the record widget that draws the page (includes/fn/record_page_access.php).
// Once a site: the config_text row record_page_access keeps the pages, also an
// empty list, and a run that finds it changes nothing, so what a designer sets
// afterwards stays. The widgets, the Site Log and the mark are written
// together. No schema change.
function upgrade_2026_11_0_record_page_access() {

	foreach (array('form_item_view_pages', 'shared_components', 'search_items', 'config_text') as $table) {

		if (!install_table_exists($table)) {

			install_skipped(lang(array('string' => '{var:1} does not exist, skipped', 'vars' => $table)));

			return;

		}

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_page_access.php');

	if (install_place(PG_RECORD_ACCESS_ROW) !== '') {

		install_skipped(lang(array('string' => '{var:1} already exists', 'vars' => 'config_text ' . PG_RECORD_ACCESS_ROW)));

		return;

	}

	$widgets = pg_record_access_find();

	db('START TRANSACTION');

	try {

		$pages = pg_record_access_write($widgets);
		$names = pg_record_access_names(array_keys($pages));

		foreach (pg_record_access_log_lines($pages, $names) as $line) {

			log_activity($line, 'SYSTEM');

		}

		install_place_keep(PG_RECORD_ACCESS_ROW, pg_record_access_mark($pages, time()));

		db('COMMIT');

	} catch (Throwable $stopped) {

		db_q('ROLLBACK');

		throw $stopped;

	}

	if (!$widgets) {

		install_skipped(lang('Record pages: no record widget lacks the access setting of its classic page'));

		return;

	}

	if (function_exists('pg_page_cache_bump')) {

		pg_page_cache_bump();

	}

	if (function_exists('pg_system_status_forget')) {

		pg_system_status_forget();

	}

	install_ran(lang(array('string' => '{var:1} changed', 'vars' => 'shared_components (' . count($widgets) . ')')));

	if ($names) {

		$more = count($names) - 5;

		install_note(lang(array('string' => 'Record pages that now keep the access setting of their classic page: {var:1}. System Status lists them; each can be opened again in its widget.',
			'vars' => array(count($names) . ' (' . implode(', ', array_slice($names, 0, 5)) . (($more > 0) ? ' ' . lang(array('string' => 'and {var:1} more', 'vars' => array($more))) : '') . ')'))));

	}

}

// 11.0.457 - The end of the version: every other step stands before this one.
// The steps 11.0.394 to 11.0.441 that brought the tables and columns of a
// feature before the feature itself told nothing; its notes are here. Then the
// search index is asked for anew and the kept pages are made old, once, after
// all that may change what a page shows (config.page_cache_generation comes
// with 11.0.29). No schema change and no row of the site's own is written: a
// second run asks for one more index and one more drawing of the pages.
function upgrade_2026_11_0_version_end() {

	install_note(lang('Calendar events: an event can sell several kinds of ticket that share its places, and its bookings can close before it starts. The events you already have stay as they are.'));
	install_note(lang('Products: a product can be marked as having no right of withdrawal, with the reason. No product is marked yet.'));
	install_note(lang('Returns: a buyer can ask for another size or colour instead of their money back. The returns already recorded stay money back.'));
	install_note(lang('Orders: cancelling an order lets its one-use key code be used again. Orders placed before this update do not name their key code, so theirs stays used.'));
	install_note(lang('Orders: an order now keeps the tax number and tax office it was placed with. Existing orders took the ones on their contact card, so a card changed later no longer changes an old order.'));
	install_note(lang('Orders and submitted forms: an order names the form record a product made in it, and the record names its order, from the orders completed after this upgrade.'));
	install_note(lang('Workspace: how often an agent may be woken in an hour is typed on its form. The agents already there keep 30.'));
	install_note(lang('Orders: each order line keeps why it was sold without tax. The lines of earlier orders stay as they are.'), 'work');
	install_note(lang('Orders: a refund is written down before the payment service is asked, so none is sent twice after a lost answer. The refunds you already have stay as they are.'));

	// The two services' webhooks are new in this version, so only a site that set
	// one up with an earlier build of it has one without the message.
	$services = install_table_exists('connect_apps')
		? (array) db_values("SELECT provider FROM connect_apps WHERE (provider IN ('payment_stripe', 'payment_paypal')) AND (secret <> '')")
		: array();

	if (in_array('payment_stripe', $services, true)) {

		install_note(lang('Stripe: add the event refund.failed to your webhook if it does not have it yet: open the destination in Webhooks, choose Edit destination, tick the event under All events and press Save destination. Without it the shop is not told when a refund fails later.'), 'do');

		// Stripe sends it for a held payment only.
		if (db_value("SELECT ecommerce_payment_gateway_transaction_type FROM config") === 'Authorize') {

			install_note(lang('Stripe: your Transaction Type is Authorize, so add the event payment_intent.amount_capturable_updated to your webhook if it does not have it yet, in the same place. Without it an order stays open when the shopper approves the payment at the bank and does not come back.'), 'do');

		}

	}

	if (in_array('payment_paypal', $services, true)) {

		install_note(lang('PayPal: add the event Payment refund failed to your webhook if it does not have it yet. Without it the shop is not told when a refund fails later.'), 'do');

	}

	install_note(lang('Each option of a gender or an age group can say which of Google\'s values it is. The options already there go out as before.'));
	install_note(lang('Fediverse accounts whose addresses differ only in a letter\'s case or accent are now told apart among followers, reactions, comments, blocks and deliveries.'));
	install_note(lang('Workspace: an agent can vote in the polls of its agent channel, and the result tells people and agents apart. The votes already there stay as they are.'));
	install_note(lang('Bookings: a service can need a room or a device, and a time is offered only when one is free. The services already there need none.'));
	install_note(lang('Submitted forms: the Summary adds up a number box. For a form whose design could not be read, the totals come when the design is saved.'));
	install_note(lang('Workspace: a connected application changes and deletes the task notes it writes. The notes already there stay as they are.'));
	install_note(lang('ERP: a receipt or a payment can be marked as a deposit that is to be given back; it then covers no open invoice until it is set against one.'));
	install_note(lang('ERP: on an account that holds a deposit in another currency, the deposit and the open invoices each have an exchange difference of their own. One written while both were open is taken back at the account\'s next movement, or on its Balance card.'));
	install_note(lang('ERP allocations of a closed period stay as they were filed. What is taken back or added later is dated the first open day.'));
	install_note(lang('Cash and Bank: a new receipt or payment takes a number of its own. Those recorded before the update stay without one.'));
	install_note(lang('ERP: a unit price can be typed with up to four decimals, and stock costs are kept finer than a hundredth. The prices already there are not changed.'));
	install_note(lang('Cash and Bank: a bank account can hold an account number in place of an IBAN, the bank\'s local code and its SWIFT code. A buyer who pays by transfer reads those that are filled in.'));
	install_note(lang('ERP: money paid on the customer\'s behalf can be marked on products, invoice lines and expenses. Nothing already there is marked.'));
	install_note(lang('Accounting: an invoice made from an order now names each of its taxes. The invoices you already have stay as they are.'));
	install_note(lang('Accounting: while a deposit is held, the reconciliation letter asks for the debt and for each deposit by itself. A letter template you saved tells both in its sentence but keeps its one reply row; reset it to get a reply for each.'));
	install_note(lang('Accounting: cancelling a return to a supplier brings the average cost back to where it stood before the return. For returns made before this update it is worked out as before.'));
	install_note(lang('Likes of a record: with the Likes setting of a Form Item View on, signed-in members can like the record on its page, and the page shows how many do. It is off until you switch it on.'));
	install_note(lang('Accounting: goods can be made from other goods: what goes in leaves the stock at its cost, and what comes out takes that cost. The stock moves you already have stay as they are.'));
	install_note(lang('Products: a product can say what it contains, and its price per kilo, litre, metre or piece then stands beside its price. No product has a content yet.'));

	if (function_exists('pg_search_index_rebuild_soon')) {

		pg_search_index_rebuild_soon();

	}

	if (function_exists('pg_page_cache_bump')) {

		pg_page_cache_bump();

	}

}
