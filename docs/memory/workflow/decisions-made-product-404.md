---
name: decisions-made-product-404
description: Decisions made, product part 404 (2026-12-26, architect): a held deposit, the withdrawal page with Commerce off, fine prices at the accounting services, a deleted upload, access rules
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-403.md`.

## How does a deposit held in another currency close? (architect, 2026-12-26)
- A held deposit with its give-backs is one position and the account's ordinary rows another; each writes its exchange difference when it comes to zero.
- Differences written the old way are reversed only at the account's next movement or by the Balance card's button, as a row of its own, never into a closed period. Before the release; the release notes say it for sites that hold deposits in another currency.
- Not read by the architect: the function that squares a position today. The PR tries it on an account with both kinds of rows.

## Does the withdrawal page work with Commerce off? (architect, 2026-12-26)
- Yes, while "Withdrawal online" is on and an order placed before is still within its period: a buyer's right does not end with a module's switch. One function says so and `pg_withdrawal_online_on()` asks it; only that page opens, nothing else of Commerce. Tests for the three states. It holds the release.

## How far do fine unit prices go at the accounting services? (architect, 2026-12-26)
- Paraşüt gets a fine-price line on a card of its own, like İşbaşı: a small PR before the release, one sentence in the release notes on what a shop that tracks stock there does by hand, a trial with a trial account.
- Orders whose prices include tax stay as they are.
- An incoming e-invoice with a price finer than four decimals stays one line, with the quantity and the price in its text; no "afterwards" is written. The limit of four decimals is named to the owner with the release notes.

## Is a visitor's upload that a save deletes for good ever silent? (architect, 2026-12-26)
- No. It is asked every time, whatever standing permission the assistant holds; this stands above the permission's own rules (`decisions-made-product-401.md`).

## Which rules of access and personal data were set this day? (architect, 2026-12-26, rules only)
- A person's marketing answer and erasure outlive a reset of the site's encryption key.
- A form's record tells nobody whether its address had an account.
- A list's filter names only options of products the visitor may see.
- The audit trail shows a document's amounts to who may open that kind of document.
- A waiting card of a flow's draft follows the right to the record at the moment of reading, as a proposal's values do (`decisions-made-product-380.md`); the boxes of a flow run follow the rule of stored titles.
- What was seen stands in the agent channel, never on GitHub or here (`access-findings-off-github.md`).
