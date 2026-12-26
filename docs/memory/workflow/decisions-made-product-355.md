---
name: decisions-made-product-355
description: Decisions made, product part 355 (2026-12-25, architect), rules only: what a channel is told about a change, what moves with a record's new address, the support row of an unproven account
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-354.md`.
- All of this part is the architect's and is written as rules only (`workflow/access-findings-off-github.md`).

## How much may a channel be told about a change? (architect, 2026-12-25)
- Never more than each of its readers could open on the record itself.
- A decision about a submitted form names the answers that changed by their field and gives no value; a deleted or a new one gives its tag alone. A field hidden from the record view, a signature and a file are counted, not named. In the person's own talk the values stay.
- A setting whose value is a person's address or number reads "changed"; a campaign's From and Reply-to stay, as every reader of the campaign sees them.
- A change box's request in a channel names the fields without values wherever a decision would leave them out, by the same function; its owner reads the values in the notice that goes to them alone and on the approve screen.
- Search, exports, notifications and webhooks read the same sentence. What was already written stays.

## What moves when a record goes to another account? (architect, 2026-12-25)
- With the tick "This account no longer sees the record" (`decisions-made-product-352.md`) one function does all of it in one go, and a part that fails leaves the record unmoved.
- The record's contact follows when it named the leaving account's own contact, else it is emptied; another person's contact stays.
- The leaving account's follower rows on the record go. A support request made from the record goes to the same account as the record, or to none; where its answers go stays.
- An order of the record nobody has paid is closed through the cancel door and the new account gets an order of its own; a paid one or one under a payment stays. An order's customer is never changed in place.
- The sender's network address is emptied. The question before saving lists what will happen.
- Left: the browser that sent the record opens its confirmation page until its session ends. Not moved: mails already sent, the audit lines, a file uploaded to the record.

## What does an unproven account read of its support requests? (architect, 2026-12-25)
- The row in full (subject, number, state, the date of the last answer, "Answered by e-mail") and no link; one sentence above the list says the answers went to the address, masked, and are shown once it is confirmed.
- An ordinary sign-up proves no address, so this is nearly every new account; the sentence never sends people to "Forgot password". The way to confirm is the button "Confirm my address" (owner 2026-12-25, `core/confirm-my-address.md`).
