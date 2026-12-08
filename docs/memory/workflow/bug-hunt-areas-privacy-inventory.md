---
name: bug-hunt-areas-privacy-inventory
description: Bug hunt of the personal data inventory (privacy_inventory.php): wrong Retention periods of seven tables fixed, the forms rule's SEO rows, what was read clean and left
module: privacy_inventory
---

## What was read?
- `includes/fn/privacy_inventory.php` and `tests/privacy_inventory_test.php`; `privacy_centre.php`, `includes/fn/privacy_centre.php` and `includes/api/resources/privacy.php` as readers; the rule catalogue in `includes/fn/privacy_retention.php` and the erase entries of `includes/fn/privacy.php` to check each line's period.
- Every catalogue table and person column against the install dump and the migrations: all exist.

## What was fixed?
- `order_documents` said "Rule: orders", but no rule reaches it (`pg_privacy_rules_never_entries()`): now "Until erased".
- `ad_conversion_events` said "Rule: orders"; the orders rule does not reach it and a sweep deletes it after 30 days: new key `ad_conversions`.
- `record_revisions` said "Until erased" though the form submissions rule deletes it: now `form_submissions`. `ship_tos` lacked the incomplete carts rule; `order_returns` and `shipment_labels` lacked the Amazon and TikTok Shop rules.
- `consent_log` said "The audit trail's retention", a setting of 1 to 10 years; the consent log keeps a fixed 3 years with the answer in force always: new key `consent_history`.
- The form submissions rule deleted a submission but left the SEO audit of its record page (`seo_record`, `seo_issue`, `seo_link`), which a delete removes: `seo_record` added to the forms rule's entries.
- Guard: `pg_privacy_inventory_rule_retentions()` and `test_privacy_inventory_retention_follows_the_rules`.

## What was left, and why?
- An int person column counts only rows linked to somebody, so guest comments, visitor site notifications and walk-in tickets without a contact are not in Records. Documented design (anonymised rows set the column to 0); changing it is a choice per table, not a fault.
- With no default country set (`pg_erp_store_country()` empty), every service receiving personal data is marked Abroad. Overstating is the safe side for a register; the API gives `site_country` null so a reader can tell.
- Cancelled bookings are swept after a fixed period while the line says "Until erased": the active bookings are kept until erased, so the line is not wrong, only short.
