---
name: decisions-made-product-212
description: Decisions made, product part 212 (2026-12-11): a cancelled order's gift card e-mail that has not gone out is stopped, and set up again when the order is restored; gift_cards.email_campaign_id
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-211.md`.

## Does a cancelled order still mail its gift card? (owner, 2026-12-11, agent channel poll 108, message 1686)
- How it came up: the bug hunt of gift cards (#15052) opened issue #15056. An e-gift card ordered with a delivery date ahead is expired at once when its order is cancelled, but the e-mail with the code still goes out on the delivery date; the code is then refused at checkout.
- Why it needed him: the e-mail campaign of a card names neither the card nor the order, so stopping it takes a column, and what a restored order does is a behaviour of the store.
- Owner (2026-12-11): he chose "İptalde dursun, geri alınınca yeniden kurulsun". Cancelling the order stops the card's e-mail that has not gone out; restoring the order sets it up again, with the card's dates.
- Not chosen: "Yalnız iptalde dursun" (no e-mail after a restore, the store sends the card by hand), "Şimdilik kalsın".
- Schema approved with the answer: `gift_cards.email_campaign_id` (unsigned integer, default 0), added by a step of the open version with `install_add_column()`.

## What did the architect settle around it?
- The card is expired on cancellation as before; it is not deleted.
- A campaign that has already gone out is not touched.
- A restored order makes the stopped campaign ready again; one whose delivery date passed while the order was cancelled goes out at the next run.
- For running sites: a card made before the column holds 0 and behaves as before. No row is changed in bulk and no campaign is matched by recipient and time.
- The stopped state is a state `email_campaigns` already has; a new state value is asked for first.

Related: docs/memory/workflow/decisions-made-product-211.md, docs/memory/commerce/gift-card-order-expiry.md
