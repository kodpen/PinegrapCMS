---
name: shop-off-campaign-profile-import
description: Shop off: Import Campaign Profiles takes a row whose profile keeps its stored order action (#18019); a new profile or a change to an order action is still refused
module: shop_switch
---

## Does Import Campaign Profiles take an order action while the shop is off?
- Only the one the profile already has: the row is written like any other, so an exported file with a changed subject imports. A file with no `action` column keeps the stored action too.
- A new profile with an order, product, subscription or store credit action, and a row that changes a profile to another one, are listed "Line n: Sorry, you do not have access to that action."
- `import_email_campaign_profiles.php` asks `pg_shop_choice_refused()` with the action of the database row, as the edit screen and the API do. A user without the e-commerce right is refused as before, the shop on or off.

## What did it look like before?
- #18019: every row of such a profile was refused while the shop was off, an unchanged export included, because the check read only the shop's switch.

Tests: `tests/campaign_profiles_import_hunt_test.php`. Related: `shop-off-form-choices.md`, `ui/email-campaign-profile-row-rules.md`.
