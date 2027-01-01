---
name: other-cards-pressed-hunt
description: Bug hunt of the change cards beside orders (ERP, campaigns, flows, store settings, pages, tasks), held against their own screens and pressed: fixed, read clean, left (#24258)
module: assistant_panel
---

## What was walked?
- The kinds of change card other than orders, returns, subscriptions, form records and contacts (#24230 walked those): what the card says before the press against what the screen of the same action asks, and what it says after against what happened. Proposed over the Site API and by the functions behind it, on a sandbox.

## Where is what a screen asks said on a card?
- `ws_change_screen_warning()` in `includes/workspace/change_screen_warning.php`, called at the end of `ws_change_card_warning()`. It takes the screen's own sentence where there is one. A new action whose screen asks goes in there.

## What was fixed? (#24258)
- A campaign made ready went to everybody at one press with no question. The card says how many it e-mails and from when, or that the site sends none by itself.
- A flow run, an e-mail answer sent and a cart quote cancelled asked nothing, though none has a way back.
- The deletion of a shipping zone, a shipping method, a country, a state, a product attribute or a contact group did not say what goes with it or stops: products left without a zone, states, offers.
- A page's deletion did not name the live flows that send it as an e-mail.
- Options removed from an attribute: not how many products lose them.
- A page taken off the site: no question. A draft whose folder is in the Recycle Bin was published into the top folder, said in the Site Log alone; now on the card before and after.
- A task given to somebody on leave: not said to a person who may hand it over all the same.

## What read clean? (confirmed 1, 2027-01-01)
- ERP: an invoice drafted, issued and e-mailed, a second e-mail, a quote made and accepted. A send with no answer is refused, not asked (read only).
- A campaign completed, or a zone deleted, between the proposal and the press; a second press by somebody else; a reader without the right reads no warning.
- Maintenance mode, a menu item, a plan item, an event made, a calendar with events (refused), a gift card.
- A deletion for good is never a step of a chain.
- 1,440 and 390 px, light and dark, English and Turkish: no sentence cut.

## What was left?
- A task's card names who is away, not who would be over their day or off work, which the task window asks about too.
- A cancelled e-mail campaign is marked "Cannot be undone", yet it can be made ready again.
- The card that takes a page off the site is headed "Publish a draft".
- An answer to a product question e-mails who asked; neither the card nor Edit Comment says so.
- Not pressed: bookings, calendar days and events with places reserved, a product taken off sale with carts or listings, comments, users, files, SMS (no card), money received, an e-document, a make, a sent e-mail answer with a real mailbox, a flow inside a chain.

Related: docs/memory/workspace/workspace-change-card-warning-told.md, docs/memory/workspace/task-handover-away.md
