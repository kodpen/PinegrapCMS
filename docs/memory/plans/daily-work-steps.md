---
name: daily-work-steps
description: Plan daily-work, each step's detail (DW1 to DW4): the functions "Mark as shipped" reuses, the mail test, the product views, how the blog form is found, the new installation's marker and e-mail
---

## Where is the plan?
- `daily-work.md`: what is asked, what it must never do, each screen in words, the order of the steps. Code read 2026-11-28.

## DW1: how is one order marked shipped, and what says the customer is told?
- The button posts the card's tracking numbers and writes that one address as `edit_orders.php` case `mark_shipped` does: `pg_shipping_bulk_mark_skip()`, `pg_shipping_bulk_mark_recipient()` (`includes/fn/shipping_import.php`), then `update_order()`. The order opens again with a notice.
- It is drawn only where the bulk action would not skip the address (cancelled, incomplete, no address, shipped already).
- New `pg_order_shipped_mail_ready()`: true for an enabled `order_shipped` profile with `action_item_id` 0 that `create_auto_email_campaigns()` (`includes/fn/mail.php`) would send. An html profile whose page is gone is skipped there, so it does not count.
- The card's line and the confirmation in `view_orders.php` read that one function. "Set it up" opens `view_email_campaign_profiles.php`.

## DW2: how does "Add stock" reach the stock?
- The column: `pg_product_list_column_codes()` (`includes/fn/product_list.php`) leaves `inventory_quantity` out of `out_of_stock_products` alone.
- The view: `pg_product_list_filters()` and `pg_product_list_view()`, on one condition shared with `pg_dashboard_ops_low_stock_where()` (`includes/dashboard/widgets/widget_9.php`); not offered while `pg_product_stock_threshold()` gives none.
- Quick edit starts off (`assets/js/pg_list_table_edit.js`, `setQuick()`). A list address may ask for it on; the list carries that as a data attribute the script reads. Nothing is remembered for the next visit.
- The two "Add stock" rows of `includes/dashboard/v2/cards/queue.php` open the two views so.

## DW3: which form is the blog's?
- New `includes/fn/blog_form.php`, `pg_blog_form_page_id()`. First: the `config_text` row a design template's installation writes from its page key `blog_new`, while that page is still a custom form. `pg_design_template_install()` returns the key-to-id map; nothing keeps it today.
- Else the custom form named BLOG, the starters' blog (the rule `pg_cf_seed_sample_records()` uses). Else 0.
- `write_post` in `pg_dashboard_v2_shortcuts()` (`includes/dashboard/v2/figures.php`) opens `add_submitted_form.php?page_id=<id>`, gated as that screen is, and is left out at 0.
- `add_submitted_form.php` already opens a form chosen by `page_id`; only its heading changes there.

## DW4: what does a new installation write?
- A `config_text` marker (`pg_config_text_claim()`, `includes/fn/config_text.php`), written by the installer on a new installation only.
- With the marker a person without a `dashboard_layout` row reads the new dashboard as on, and the row first written for a person (`pg_session_sign_in_stamp()`, `pg_dashboard_v2_layout_write()`) carries it. A row that exists is never changed, so the switch stays a person's own.
- One enabled "Order Shipped" profile, once the starter and a design template chosen at setup are in place (that choice removes the starter's pages, `platform/design-template-install-at-setup.md`).
- The starter's own `order_shipped` row is enabled where its page is still there (the Turkish starter has one, disabled). Else a plain-text profile in the installation's language with `^^order_number^^`, `^^tracking_numbers^^` and `^^tracking_url^^` (`commerce/shipment-mail-fields.md`).
- The profile is addressed as the installer addresses the other profiles. The pure parts go to `includes/fn/install_first_day.php` with their tests.

Related: docs/memory/plans/daily-work.md, docs/memory/ui/daily-work-drawing.md, docs/memory/commerce/shipping-today.md, docs/memory/ui/dashboard-v2-overview.md
