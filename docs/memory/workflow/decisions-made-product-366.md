---
name: decisions-made-product-366
description: Decisions made, product part 366 (2026-12-25, architect), rules only: the schema after an installation, a stored date filter, a form that opens an account, a change told to a channel
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-365.md`.
- All of this part is the architect's and is written as rules only (`workflow/access-findings-off-github.md`).

## What is the schema of a new, a restored and a moved site? (architect, 2026-12-25)
- The same as an upgraded site's, column for column, collation included. One list in code names the columns that are exact (ASCII or binary), the installer and the restore keep to it, and a test compares the two schemas.
- A migration step of the open version brings sites installed before into line from the same list: it changes only a column that differs and merges no rows.
- It follows the owner's sentence of 2026-12-24 that the tables of the open version stand in their final shape, beta databases too; both parts land before the release.

## When does an upgrade step write a date filter into a stored list? (architect, 2026-12-25)
- Only when every public list of that form has the filter too, a list the same step fixes counting, and the form still has the date field.
- A site that shows coming dates on purpose is named in the upgrade notes and is not reported by Site health.

## Which e-mails does a form that opens an account send? (architect, 2026-12-25, #20602)
- To a new address whose copy did not carry the link: a short "New Account" e-mail with the set password link. A next page that draws no link is the same place as a form's message and gets it too.
- To an address that has an account, sent signed out: a short e-mail to that address alone, to sign in and send the form again. The page says nothing about accounts. At most one an hour an address.
- One function answers "did anything this visitor saw carry the link"; every place asks it.

## Who gets the folder of a paid form sent signed out? (architect, 2026-12-25, #20602)
- Never the typed address by itself. The payer's e-mail says the form is paid and carries a signed link: opened by somebody signed in with proof to the account of that address, it gives once what the form gives, through the function that gives it today.
- Signed out it asks for the sign-in first; for any other account it gives nothing and says the same sentence.
- The staff's copy and the submitted form's screen say that the folder waits for the customer's sign-in; staff may give it by hand.

## What does a channel read of a change made from it to a record elsewhere? (architect, 2026-12-25)
- The standing rule (`workspace/workspace-change-names.md`) holds for every kind: the decision gives name and values only where every reader of the channel it is posted in could open the record; elsewhere its kind, its number and which fields changed.
- A channel with a member who is not staff is told whole only that channel's own records and what anybody can open on the site. "Whole" on the site means what a visitor reads there.
- The undo's line, a bulk summary, a scheduled action's message and the API's reading keep to the same functions. Decisions already posted are not rewritten.

Related: docs/memory/core/form-account-shared-device.md, docs/memory/workflow/decisions-made-schema-117.md
