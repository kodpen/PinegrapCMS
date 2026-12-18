---
name: order-cancel-gift-card-email
description: A cancelled order pauses the unsent e-mail of each gift card it expires (gift_cards.email_campaign_id, status paused); restoring the order makes it ready again; old cards (0) untouched
---

## How does a gift card name its e-mail?
- `gift_cards.email_campaign_id` (unsigned int, default 0; migration step 11.0.322, `upgrade_2026_11_0_gift_card_campaign()`). `pg_order_complete_line_gift_cards()` (`includes/fn/order_completion.php`) writes the id of the `gift_card_ordered` campaign it creates onto the card, found by its code.
- Every read and write of the column is behind `pg_schema_has('gift_cards', 'email_campaign_id')`: files land before the upgrade runs, and a failed query is fatal.

## What does cancelling the order do to the e-mail?
- `process_order_cancellation()` runs `pg_gift_card_campaign_stop_sql($gift_card_id)` for each card it expires: the card's campaign goes from `ready` to `paused` (an existing value of the `email_campaigns.status` enum; no new value was added). A sent campaign (`complete`), or one already paused or cancelled, is not touched.
- Symptom it fixed (#15056): the card was expired at once, but on the delivery date the recipient still got the e-mail with a code checkout refused as expired.

## What does restoring the order do?
- `pg_order_restore_gift_cards()` runs `pg_gift_card_campaign_resume_sql($gift_card_id)` for each card whose date it puts back: `paused` becomes `ready`. `start_time` is kept, so a delivery date that passed while the order was cancelled sends the e-mail at the next job run.
- A campaign paused by hand before the cancel is also made ready by the restore; the admin pauses it again if they want (the cancel leaves no mark of which pause was its own). Architect (2026-12-12): kept as is.

## What does deleting the card do to the e-mail?
- Edit Gift Card's Delete and the API's DELETE run `pg_gift_card_campaign_cancel_sql($id)` before the row goes: a `ready` or `paused` campaign becomes `cancelled`. Before the gift cards hunt of 2026-12-18 the e-mail still went out on the delivery date with a code checkout no longer found.

## What about cards sold before the column?
- They have 0 and match no campaign (`email_campaign_id <> 0` in both statements): they behave as before the fix. No rows are rewritten and no campaign is matched by recipient and send time.
- Owner (2026-12-11): stop on cancel, start again on restore; schema approved (channel poll 108).

Related: docs/memory/commerce/order-cancel-gift-cards.md, docs/memory/commerce/order-cancellation-flow.md
