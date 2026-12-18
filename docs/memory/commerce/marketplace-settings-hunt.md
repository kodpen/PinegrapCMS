---
name: marketplace-settings-hunt
description: Bug hunt of the Marketplaces screen (2026-12-18): eBay sandbox pill, a removed account's link, the Pricing tab's tab name, rows Remove left; what read clean
---

## What was fixed?
- The account card's "Test environment" pill showed only for Trendyol (`stage`); an eBay account on `sandbox` read as live. `pg_marketplace_test_environment()` (`includes/fn/marketplace_status.php`) answers for any environment other than `production`.
- A link to an account removed since (`?account=<id>`, a bookmark or another tab) drew the screen with no account chosen and no word. `pg_marketplace_selected_id()` shows the first account instead.
- Settings drawer › Pricing tab on an account that sends no prices said "Switch on Send prices on the Connection tab"; that tab reads "Account" since the ease round (#15039). It names the Account tab now.
- Settings › Remove marketplace left the account's `marketplace_category_map` rows and its catalogue read (`marketplace_remote_products`, thousands of rows for a large shop). Both are deleted with it now; its `marketplace_order_map` rows stay, they record where imported orders came from.

## What read clean?
- Gate: `validate_user()`, `manager`, e-commerce access; every post checks the token (`validate_token_field()`); a field posted as a list is refused before any write (`pg_request_unexpected_lists()`).
- Secrets: a secret box is never drawn back, neither on a refused Connect nor in the drawer (only the `****` + last four hint as placeholder); a blank box keeps the stored value; the webhook key never reaches the page. Errors from the marketplace are escaped.
- One Save for both tabs: the drawer posts the Account and Pricing panes in one form; Pricing is written only when `pr_step` was posted; a refused figure keeps the whole save back and reopens the tab it sits on. Return presses the hidden first button (update), not Remove.
- Name and cargo template capped at 100, days to prepare 1 to 30 (blank keeps the stored); the webhook owner check before a save that changes seller or environment.
- Returns, rejections and answers act only on ids of the session's last read; connectors check the invoice link, invoice number and answer length; the question's product link must be `https://`.

## What is left?
- Remove on the Merchant Center card (`includes/fn/merchant_center_push.php`) still keeps its pricing, category and catalogue rows (outside this screen).
- The Turkish of the old "Connection tab" line stays in `tr/t.json` unused.

Related: docs/memory/ui/marketplace-settings-layout.md, docs/memory/ui/marketplace-settings-ease-round.md, docs/memory/commerce/marketplace-pricing-hunt.md
