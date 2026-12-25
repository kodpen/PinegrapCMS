---
name: settings-tidy-census-modules
description: Census of settings kept outside Site Settings (store lists, ERP, Workspace, bookings, Connections): what is scattered, what stays, the questions
---

## What is this?

Findings of 2026-12-25, from code and a sandbox, beside `settings-tidy-census.md`. A line is open until its PR lands. SS = Site Settings.

## Which are scattered, by the category that mends them?

Ecommerce
- Closed periods: Customers Report › Rhythm settings (`view_customer_report.php?part=rhythm`, `shop_closed_periods`). The shop's, not a report's; read by the rhythm pass only. No SS card.
- Rhythm settings, same drawer (`customer_rhythm_settings`; hourly pass, report, API); its sister Sales watch is a card (`#pgset-sales-watch`).
- Delivery problems › settings drawer (`view_delivery_problems.php`, `delivery_tower_settings`; hourly pass): no SS line leads to it.
- "Edit Template" of barcode labels: product editor only (`barcode_label_template`; label printing). SS › Store has Default barcode type, no link.
- Image code template: no control; each product or group save rewrites the site's default (`product_image_code_template`; new products). No home.

Accounting
- Period lock: ERP › Accountant › Settings (`erp_accountant.php?tab=settings`, `erp_lock_date`; all ERP documents). Fiscal year is SS (`#pgset-fiscal-year`), with no link.
- Cost rates, target margin: foot of ERP › Profitability (`#erp_profitability_settings`; order profit, loss bell, API). No link.

Integrations
- Allowed browser origins: Application Access (`api_settings.php#api_cors`; `includes/api/cors.php`). Require HTTPS is SS › Application API (`#pgset-api`), linking there for keys only.

Updates and maintenance
- "Run on schedule": Pages › Search and audits (`search_audits.php`) and Scheduled jobs (`#pgset-cron`), one store (`job_dispatch`), decided. One job has two names: "HTML structure", "SEO structure".
- Days in the Recycle Bin: `recycle_retention_days` (30 if unset; the bins read it), no screen writes it. No home.

Visitors and privacy
- "How long we keep data" (`privacy_retention.php`) lacks rows for queue places' keep days (`edit_queue_place.php`), Volunteers, Amazon and TikTok Shop orders, Recycle Bin.

Team and working hours
- Workspace membership has two gates: Edit user's right (`manage_workspace`) and Team members' take-out (`#pgset-ws-people`, `ws_profiles.excluded`); `access.php` needs both. Edit user does not name the second.
- A person's own settings have no one home: signature and away (E-mails), Quiet hours (Channel info, decided), My meeting link, Calendar subscription, My MCP connections.

## What stays, and why?

- One record's: marketplace account drawer, shipping method, product Preparation Time, flow, form, page, mailbox, channel, campaign, survey, queue place, booking staff hours, currencies, supplier feeds, account payment days, saved report drawers.
- End of Day Time: the method's own value wins, else SS › Shipping.
- One staff's: Accountant's monthly pack and invitation; ERP document templates.
- Decided: Privacy centre retention rules; keys, Mailchimp sync and cookieless Analytics on Connections.
- One store, two doors: "May use assistants" (Edit user, `#pgset-ws-use`); Clicks and scrolling (Visitors, Features).
- Design: the designer's Settings.

## Questions for the architect

- Low stock: ERP › Minimum stock, per product (ERP stock, purchase orders, bell), or `ECOMMERCE_LOW_STOCK_THRESHOLD`, by hand in `data/config.php`, no screen (Running low, cart widget, dashboard, `stock.low`)?
- Shipping promise: SS › Structured data's Standard Shipping Rate and Transit Time (`#pgset-structured`; JSON-LD in `seo.php`), or Shipping methods' rates and days (checkout)? Google can show what checkout does not charge.
- Days off: Working calendar (`#pgset-ws-calendar`; tasks, bookings), Excluded Dates per shipping method (checkout), Closed periods (rhythm), a queue place's days off, and Delivery problems' fixed Monday–Friday (`delivery_tower.php`). One list for all?
