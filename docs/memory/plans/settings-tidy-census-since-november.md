---
name: settings-tidy-census-since-november
description: Second survey of Site Settings: what was added since 2026-11-21 that stands in two places, outside its group, in an old look or beside a second Save, with the category that mends it
---

## What is this?
- The settings added since development 1c77838b32 (2026-11-21), read against what stays decided (`plans/settings-tidy-census-order.md`); all 21 panes opened on a sandbox at 1440 and 390 px. Paths under `pinegrap/includes/`. The plan that takes a line deletes it.
- No pane has a second Save. No new setting lacks a place to live: they are `config_text` rows or have their column.

## What is open in General?
- Group: "What is this site for?" and "Show the set-up card on the dashboard" stand in Organization (`settings/general.php:48`, `pgset-organization`); the dashboard's settings are Appearance › Dashboard (`pgset-dashboard`). The card "Set up your site" reads and writes the same row (`launch_journey`).
- Group: two switches for a site under development in two panes: Software › "Verbose database errors" (`debug`, `pgset-software`, read by `output_error()`) and Updates and maintenance › "Development mode" (`settings/maintenance.php:944`, `pgset-development`, read by `pg_development_mode()`). Neither names the other.

## What is open in Visitors and privacy?
- Group: Interest score › Advanced › "Keep the journey for" (`settings/privacy.php:298`, `pgset-interest-score`; read by `pg_lead_keep_months()`) is a keep period that "How long we keep data" (`pgset-retention`, `pg_privacy_retention_overview()`) does not show.
- Look: Interest score's number boxes print the required star inside the field's line, after the unit; "Remember a tracking code for" has it on the label.

## What is open in Ecommerce?
- Look: Shipping › "Units of measure" (`settings/commerce.php:271`, `pgset-shipping`) is two plain radios with no help line each, where "Recipient mode" above it is a `pg-seg`. Its pane is the owner's choice (`workflow/decisions-made-schema-60.md`).
- Look: Store › "Legal return period (days)", "Your own return period (days)" (`fn/return_period.php:541`, `pgset-store`) and Proofs › its two reminder numbers (`fn/order_proofs_reminder.php:259`, `pgset-proofs`) are `pg-f-md`, 304 px; a number is `pg-f-xs`, 176 px, with its unit inside (`ui/settings-card-field-widths.md`).

## What is open in Assistants and agents?
- Look: Daily digest (`workspace/digest.php:597`, `pgset-ws-digest`): "Written by", the hour and the channel are stacked selects 1071 px wide.
- Look: Use by person › "Largest context a person may set" (`workspace/assistant_use.php:397`, `pgset-ws-use`) is a number box 1071 px wide, though its class asks for `w-auto`.

## What is open in Maintenance scan?
- Two places: Schedule (`settings/maintenance_scan.php:99`, `pgset-scan-schedule`) says "On · Every day" from its own choice, while the "Maintenance scan" job's switch in Updates and maintenance › Scheduled jobs (`pgset-cron`) can be off, and then nothing scans. `pg_maintenance_scan_schedule_line()` does not read the job. Left by `ui/maintenance-scan-hunt.md`.

## What is open across the panes?
- Look: a switch stands 8 px from its label with 13 px help (`form-text`) in General, Bookings and Visitors and privacy, 16 px with 12 px help (`pg-field-help`) in Ecommerce, Accounting and Updates and maintenance. One task for all.

## Questions for the architect
- Which one is the shop's country? Three places can differ:
  - General › "Organization Country", else the next one: legal return period (`pg_return_shop_country()`).
  - SEO › Structured data › "Merchant Country (2-letter code)" (`pgset-structured`): shipping and return markup (`fn/seo.php:2353`).
  - The Countries list's default country (`countries.default_selected`, no Site Settings field): `pg_erp_store_country()`, so cash rounding and the ERP.

Related: docs/memory/plans/settings-tidy-census.md, docs/memory/plans/settings-tidy-census-order.md
