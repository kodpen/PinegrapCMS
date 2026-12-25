---
name: decisions-made-product-364
description: Decisions made, product part 364 (2026-12-25, architect), rules only: a list's address filter, the search index, a hand-written edit form, a folder left behind, more on a customer's own cancel
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-363.md`.
- All of this part is the architect's and is written as rules only (`workflow/access-findings-off-github.md`).

## On which fields does a list's filter from the address work? (architect, 2026-12-25)
- On any field the designer picked for it, a field for office use only included; whoever knows a value finds its records. The designer's choice of the field is the permission.
- A term of the day before, that such a filter reads the address as naming nothing for a visitor who may not see the field, is taken back: where the field is the key itself, it would list every record to everybody. Search and sorting follow #20525.

## What does a field for office use only give to a search? (architect, 2026-12-25)
- Nothing: it gives the site search index no title and no description, and the record takes its page's title. The lists' RSS feeds follow the same rule.
- The update marks the index to be built again, so text already stored leaves it.
- A list's script is sent only what it reads; a test holds the keys it receives against the list.

## When does a field count as offered by an edit form? (architect, 2026-12-25, #20503 and #20565)
- When the texts the page is drawn from print it inside a form: the layout, the style or design, the page's regions and the shared ones. `^^name^^` in the layout counts as before; a control outside a form does not.
- Not told, because the texts are read without running the site's code: a form written by a linked script, names built by code, markup a dynamic region includes, controls gathered by a script, a form on another page. The remedy: write the ids in the form, or name the field in the layout.
- A field sent and refused keeps its stored answer. The visitor is told in one sentence that some answers could not be changed, naming no field. The Site Log gets one line for a page and field in a day.
- Staff who may edit the records are not held by "offered" on their own screens.

## Who may change a right on a folder left behind? (architect, 2026-12-25, #20499)
- Only who may already open its files: the same question its move asks, from the same function; the API and an assistant's proposal ask it too.
- A folder somebody made by hand right inside the Workspace folder, private or with no access type of its own, cannot be told from one left behind: its files are an administrator's from the update on.

## Whose file name does a list print? (architect, 2026-12-25)
- A list that binds "Comment Attachments" prints a file's name only for a message the list would print for that reader. A message held back gives its file's name to nobody.

## What more holds for a customer's own cancel? (architect, 2026-12-25, after #20519)
- Once paid, a product with Email Page set counts as delivered, like a file. A folder open to every buyer of the shop does not: the order did not open it.
- An answer that rests on something the function could not read never refunds by itself. A ticket whose event is gone may be cancelled, but the refund is always staff's to make, whatever the automatic refund switch says.
- A ticket of the line used at the door closes the cancel, event or no event.
