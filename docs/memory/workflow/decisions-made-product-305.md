---
name: decisions-made-product-305
description: Decisions made, product part 305 (2026-12-23): a form record's reply e-mail carries the visitor's message and the reference code; a base currency move holds new sales; its catalogue copy
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-304.md`.

## Does the e-mail of a reply to a form record carry the visitor's question? (owner, 2026-12-23, agent channel poll 384, message 5877)
- Owner (2026-12-23): "Soru ve başvuru kodu eklensin". Not chosen: the reference code alone; the e-mail as it was, with the typed text only.
- Why asked: the e-mail held only what the team typed, under the subject `Re: <form name>`; a person answered days later could not see what was answered.
- Order: the typed text, a separator line, the visitor's message, the reference code last. The subject does not change.
- The visitor's message is the answers of the form's 'text area' fields only, in the form's order, each with its label when there are several. No other field's answer is ever added. A form without such a field gets the reference code line alone.
- Plain text, line breaks kept; the quote is cut at 2,000 characters and ends in "…" when cut.
- The labels "Your message" and "Reference code" are in the site's source language, not the panel language of the person replying: the language a form was sent in is not recorded, and no column is added for it (architect, 2026-12-23, #18717).
- The kept reply row holds the typed text only (`data/form-reply-rules.md`); the Reply card shows it as before. The API's reply sends the same e-mail.
- Accepted side effect: when the address was mistyped in the form, the question goes to that address too. No schema.

## Is a sale taken while a base currency move converts the prices? (architect, 2026-12-23)
- No new sale until the move's catalogue part has ended; a payment already started completes. The rule and its limits: `commerce/base-currency-move-sale-held.md`. It narrows the architect's own "no pause of the checkout".
- Not offered: selling on while only the pushes outside wait. The owner had the prices converted at the move's rate (`decisions-made-product-293.md`).

## How does the move tell an old amount from one staff changed meanwhile? (architect, 2026-12-23)
- `pg_base_move_start()` copies the catalogue's amounts into `config_text` rows before the record opens and the new base is written; when the copy cannot be taken the move does not start.
- An amount is converted only while it equals its copy, compared as text. One that differs is already in the new base; a row not in the copy is new. Neither is touched.
- The copy is deleted when the job ends, when the move is given up and when the next one starts. The settings part uses the same copy.
- No schema. Over 3 seconds for 50,000 products the step stops: a table for it is the owner's question.
