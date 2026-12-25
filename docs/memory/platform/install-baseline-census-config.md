---
name: install-baseline-census-config
description: Census IB1: the starter `config` row column by column, English against Turkish install: the language-bound texts (IB3), the region values (IB4), dump settings and run state
---

## Which `config` columns are bound to the language? (IB3 writes them)
- `title` (liveSite / Web Sitem), `meta_description`, `meta_keywords`, `organization_name` (Our Organization / Müşteri Hizmetleri), `member_id_label`, `opt_in_label`, `ecommerce_tax_exempt_label`, `ecommerce_product_restriction_message`, `ecommerce_no_shipping_methods_message`, `membership_expiration_warning_email_subject`, `ecommerce_custom_product_field_1_label`: 11 columns.
- The site name typed on the screen writes `title` and wins over IB3 (`install-site-name.md`).
- Same text in both dumps, not words a visitor reads: `custom_css` (a CSS comment), `allowed_bots`, `ecommerce_payment_gateway_transaction_type`, `parasut_tc_in_field` ("do not use").

## Which `config` columns are bound to the region? (IB4 writes them)
- `timezone` (US/Central / Europe/Istanbul), `date_format` (month_day / day_month), `time_format` (twelve_hours / twenty_four_hours).
- The sample address: `organization_address_1`, `organization_city` (Anytown / Konak), `organization_state` (Any State / İzmir), `organization_country` (USA / TÜRKİYE). A new site gets only the country (`seller-address-typed.md`).
- `ecommerce_tax_exempt` (1 / 0): the US sales tax exemption box at checkout.
- `software_language` is the language itself; the installer writes it.

## Which differences are neither words nor region?
- Settings the two dumps were left with: `ecommerce_payment_gateway_mode` (live / test), `ecommerce_paypal_express_checkout_mode` (sandbox / live), `ecommerce_paypal_express_checkout_transaction_type`, `ecommerce_address_verification_enforcement_type` (warning / error), `page_editor_font`, `page_editor_font_size`, `ecommerce_legal_documents` (0 / 1), `stats_url`. The baseline keeps the English values, so no site starts differently than an English one today.
- `product_image_code_template`: empty in English, classic HTML in Turkish; the baseline keeps it empty.
- Run state, rewritten by the installer or the jobs: `hostname`, `last_*_timestamp`, `unpublish_event_timestamp`, `visitor_rollup_*`, `sfv_rollup_*`, `last_modified_*`. The baseline zeroes the cursors (`visitor_rollup_max_id` 3221 comes from the Turkish sample visitors).

## Which `config` columns point at rows?
- `registration_`, `membership_`, `affiliate_contact_group_id` (1, 3, 4), `ecommerce_private_folder_id` (284), `affiliate_group_offer_id` (7), `ecommerce_retrieve_order_next_page_id` (256): `install-baseline-census-run.md`, "Which kept rows point at a row that goes?".

Related: docs/memory/platform/install-baseline-census.md, docs/memory/platform/starter-site-defaults.md
