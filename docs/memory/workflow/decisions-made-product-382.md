---
name: decisions-made-product-382
description: Decisions made, product part 382 (2026-12-25, architect), rules only: a record's name by its scope, an assistant's loop, change cards, a support request's link, an ad service in a staff session
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-381.md`.
- All of this part is the architect's and is written as rules only (`workflow/access-findings-off-github.md`).

## Which scope gives an application a record's name? (architect, 2026-12-25)
- A record's name reaches an application only with the scope that reads that record, wherever the name travels: a list of choices leaves the entry out, an answer that carries the name beside other things gives it empty.
- An assist job's token reads as its person at the moment of the answer, not as at the moment the job was made.

## When does an assistant's loop ask for access again? (architect, 2026-12-25)
- A request reads the place it names by that place's own access function, one function for every kind of place. Without access: no text, nothing written in the channel, the request ends as failed with a neutral reason.
- In Site Settings' "The latest requests" an administrator who cannot read a place sees "A channel" and the state, no reason.
- A wake, a flow job and Pinegrap AI's digest are exempt: nobody asked them in the place they name.
- A loop that runs long asks a person's team rights and a note's lock anew before each model call, before a tool round that reads a record and before the answer is written; screens keep one answer for a page. A fresh no ends the request the same way; what was already written stays.
- `ws_rights()` and `ws_note_lock_has()` keep their answer for one PHP process (confirmed 1, 2026-12-25).

## Who reads the card of a proposed change? (architect, 2026-12-25)
- A card's values and its head are read by who may read the record, not by the module's right alone: a person held to some contact groups, campaigns or calendars reads only those.
- The card of a submitted record's translation asks the folder of the form's page. A flow run's job record gives an item's title by the item, not by the kind.
- An event proposed on several calendars names to a reader only the calendars that reader has, with no count or hint of the others.
- A new or deleted record's name in the card's head is a value too: without the right the head says the kind in plain words ("A product was added").
- A review date is read by who may edit the folder and is the item's own person. A bulk card made before the rule is read by managers and by who asked for it.

## Which account gets a support request's link? (architect, 2026-12-25)
- The link in My Account is given request by request, only when the request's address is one the account speaks for: its proven address of today, or an earlier one it had proven. Any other row reads as an unproven account's does: no link, "Answered by e-mail" (`workspace/support-requests-address-not-proven.md`).
- A request follows an account to its new address by itself only when the old address had been proven; else it stays and staff read at the reply box that the account has another address now.
- When staff change the address on a submitted record and the first account loses it, the request is tied to nobody unless its address is the new account's too; staff see it as before. A subject is a value: the other account sees no row.
- The mailed link is unchanged (PR #20429).
- Staff read at the reply box when a request was sent from the site by an account whose address is not proven.

## Whose yes sends a person to an ad service? (architect, 2026-12-25)
- The person's own. In a "Log in as User" session the cookie answer at hand is the staff member's and counts for nobody: the conversion row is written without the person, without the staff browser's click ids, IP address and browser.
- A row the customer's own visit wrote for that order on their own yes stands as it was.
