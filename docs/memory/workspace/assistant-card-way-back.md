---
name: assistant-card-way-back
description: When a card says "This cannot be undone" (ws_change_no_way_back), what "Apply all" says of deletions for good, the button an answer names, the one name of the Recycle Bin
module: assistant_panel
---

## When does a card say "This cannot be undone"?
- Only where nothing brings back what the change does: `ws_change_no_way_back()` in `includes/workspace/change_way_back.php`. A new record and a new value of a field do not say it: the record is deleted, the old value is written again.
- It feeds `lasting` of `ws_changes_map()`, the mark "Cannot be undone" of a chain's step, the note of a bulk card and the line of a card the job's leave left to the person ("This cannot be undone, so it is asked.", else "This is asked of you each time.").
- The tier is another question (`agent-risk-tiers.md`): tier 3 is what a person decides, and a price is tier 3 and written back in a moment. Never read "cannot be undone" off the tier, nor loosen the tier because a change can be taken back.

## Which changes have no way back?
- A deletion of a kind with no bin (`ws_change_bin_of()` answers ''). A page, a file, a product, a product group and a short link go to the Recycle Bin, a task to Deleted tasks, each where the site has that bin.
- What leaves the site or is issued: an order's documents and its "shipped", a cancelled order (it refunds the payment and e-mails the customer), a submission's reply and its tie to a contact, a move of a return, a booking, a campaign that is sent (a cancelled one is made ready again, #24323), a day closed on the calendars, a cancelled cart quote, a flow that is run, an e-mail answer sent, a call of another service.
- Options removed from a product attribute: the products that came in them are not told apart again.
- A kind or an action the catalogue does not know.
- A new kind that sends or issues something is added to `ws_change_no_way_back_fields()`, or its action to `ws_change_no_way_back_actions()`.

## What does "Apply all" say of a deletion?
- Its question names how many of its cards delete a record for good. `ws_talk_bulk()` answers with `gone`, only when there is one.

## Which button does an answer name?
- The one on its cards: `ws_ai_proposal_buttons()` in `ai_proposal_buttons.php` reads each proposal, and an asked card's word comes from `ws_change_asks_words()` ("Allow"). Cards with different buttons are told together: "until you press the button on each card (“Apply”, “Allow”)." A chain's steps have no button of their own: "until they are applied".
- The question before a card with "Allow" has "Allow" on its button too.

## What is the bin called?
- "Recycle Bin", in Turkish "Geri Dönüşüm Kutusu", with capitals, everywhere the Workspace writes it. The bin of deleted tasks is "Deleted tasks", a different place.

Test: `tests/assistant_card_way_back_test.php`. Related: `assistant-asking-cards.md`, `sale-flags-ask-a-person.md`, `assistant-chain-card.md`
