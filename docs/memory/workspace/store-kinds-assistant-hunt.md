---
name: store-kinds-assistant-hunt
description: Bug hunt (2026-12-22) of the store kinds Pinegrap AI proposes (ai_store_kinds.php, ai_store_setting_kinds.php): the eight faults fixed, what read clean, what was left
---

## What was fixed?
- A product attribute change naming only options was always refused as changing nothing; "38" in remove_options took the option with the id 38 instead of the size 38 (`workspace-ai-store-attribute-offer.md`).
- A card for a change to a tax zone, a commission, a return or any other store record did not name it; a refund of a EUR order stood under the base currency's symbol; an approval naming a carrier mailed the customer no return code; an unclear refund read as applied (`pinegrap-ai-store-writes.md`).
- A new cart quote's card gave product numbers only (`pinegrap-ai-store-writes-more.md`); a shipping method's zone written "#4" was written and not shown (`workspace-ai-store-setting-writes.md`).

## What read clean?
- Rights: every kind asks the store's right its panel screen asks, at the proposal, on the card and at the apply; the scopes are the routes'.
- Checked again at the apply: the record gone or changed since (`ws_change_apply_record_check()`), then the kind's own check, then the writers' guards (the return's lock and status_was, the commission's row lock, the quote still open, the gift card's guarded delete).
- An update lays the fields sent over the stored row in every `api_store_*_prepare()`: a field left out is never cleared.
- Money: whole minor units with the column's ceiling; the tax rate and the exchange rate with the column's decimals.
- After the write: the events, the log line and the page cache as the routes and screens make them; none of these tables but offers is in the audit trail.

## What was left?
- The decision posted in the channel still names an updated record that has no tag by nothing (`ws_change_decision_text()`), and an unclear refund's words show a foreign order's amount under the base symbol (`pg_return_refund_unclear_lines()`): both are `bug` issues.
- A partly failed Update Exchange Rates run says so only by the counts of its Site Log line.

Related: pinegrap-ai-store-writes.md, pinegrap-ai-store-writes-more.md, workspace-ai-store-setting-writes.md, workspace-ai-store-attribute-offer.md
