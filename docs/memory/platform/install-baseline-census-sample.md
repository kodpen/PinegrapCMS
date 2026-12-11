---
name: install-baseline-census-sample
description: Census IB1: the starter tables that hold sample data (products, offers, contacts, calendars, orders, visitors, files, saved reports), which the baseline empties; counts English / Turkish install
---

## Which tables hold sample data? (IB2 empties them)
- Shop: `products` 27 / 27, `product_groups` 19 of 20 (the root stays, `install-baseline-census-run.md`), `products_groups_xref` 61 / 59, `products_zones_xref` 64 / 59, `products_attributes_xref` 7, `product_attributes` 2 / 3, `product_attribute_options` 7 / 12, `product_groups_attributes_xref` 3, `product_submit_form_fields` 7.
- Shop, further: `product_price_history` 27 (a version writes one a product), `products_images_xref` 0 / 12, `product_groups_images_xref` 0 / 4, `tag_cloud_keywords` 18 and `tag_cloud_keywords_xref` 16.
- The product forms: `form_fields` 23 / 21 and `form_field_options` 36 rows with `page_id = 0`; the removal keeps them (0 is "no page").
- Offers: `offers` 6 / 5 (all disabled in English; the Turkish green chair sale enabled), `offer_actions` 10, `offer_rules` 4, `offers_offer_actions_xref`, `offer_rules_products_xref`, `offer_actions_shipping_methods_xref`; `key_codes` 0 / 1, `gift_cards` 0 / 4.
- People: `contact_groups` 38 of 41 (one a product, form or topic; Turkish adds Orders), `contacts` 0 / 7, `contacts_contact_groups_xref` 0 / 9, `address_book` 0 / 6.
- Calendars: `calendars` 6, `calendar_event_locations` 5, `calendar_events` 0 / 2 with their two xrefs. Templates make their own calendar by name (`design_template_events.php`).
- Orders: `orders` 0 / 90, `order_items` 0 / 88, `order_item_gift_cards` 0 / 16, `ship_tos` 0 / 55, `shipping_tracking_numbers` 1 / 2 (the English row names order 344, which the dump does not hold).
- Visitors: `visitors` 0 / 3221 and the rollups the versions made of them, `visitor_stats_hourly` 0 / 1714, `visitor_content_hourly` 0 / 2433.
- Form submissions: `submitted_form_info` 0 / 53, `submitted_form_views` 0 / 682, `submitted_form_view_stats` 0 / 234; `comments` 0 / 2.
- Saved reports, named in the language: `order_reports` 1 with `order_report_filters` 2, `visitor_reports` 1.
- `auto_dialogs` 2 (EBook Offer, Ticket Discount, both off; their URLs are classic pages).
- `email_campaign_profiles` 8 "Order Assistance" (abandoned order, off, on classic page 1071); the Turkish dump's own profile 9 sits on classic page 1083. The installer writes its "Order Shipped" profile (`install-baseline-census.md`).
- `files` 206 / 212: 79 design files (the classic styles' CSS, scripts and fonts) and 127 sample media (97 jpg). No template reads one (`plans/install-baseline.md`); IB6 brings the "Sample pictures" folder instead.

## Which language and region do they carry?
- Every name above is in the dump's language and every price in its base currency. None is carried, so neither IB3 nor IB4 needs them.

Related: docs/memory/platform/install-baseline-census.md, docs/memory/platform/new-site-census-leftovers.md
