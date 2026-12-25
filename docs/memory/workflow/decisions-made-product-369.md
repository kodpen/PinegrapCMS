---
name: decisions-made-product-369
description: Decisions made, product part 369 (2026-12-25), rules only: owner poll 524 on a file in a form field for office use only; architect: who reads such a field by its role, a record's address name
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-368.md`.
- The first entry is the owner's; the others are the architect's, settled on a coordinator's question. All of it is written as rules only (`workflow/access-findings-off-github.md`).

## Does a file in a form field for office use only open for a visitor? (owner, 2026-12-25, agent channel poll 524, message 8233)
- The rule it meets: a form's media field counts as shown whenever a public view shows its record (`decisions-made-files.md`, #2483, owner 2026-10-28), because the link preview and the feed publish the file's address. It says nothing of a field for office use only.
- How it came up: the architect had answered that such a file no longer opens; the worker found the owner's rule when writing memory, the architect took the answer back and asked.
- Asked with two choices: an exception for that field, or the rule as it stands.
- Owner: "Açılmasın, kurala istisna".
- Decided: a file in a field for office use only opens for a visitor only where a page prints that field by name; a public view of its record does not count it as shown. The owner's rule stays whole for every other media field.
- Staff, and whoever may read the field in the panel, open the file as before.
- Running sites: a site that marked its picture's field for office use only and shows the picture elsewhere by its address takes the mark off the field. The upgrade notes say so.

## Who reads a form field by its role? (architect, 2026-12-25)
- A field given a role (title, summary, category, media) is taken through one function by every reader: the record page's title, link preview, structured data and breadcrumb, the search index, the feed, the federated article, a flow's post, the comments widget, the cart's and the express order's title, the designer's values, a push text.
- That function never gives a visitor a field for office use only. A test for each reader asks it, so a new reader of a role cannot pass it by.
- The records of a list visitors may not open are not in the public search; they leave it at the next index run.

## What is a new record's address name made from? (architect, 2026-12-25)
- Never from a field for office use only: from the next field with that role a visitor may read, else from the reference code. One function answers it for every writer of an address (the send, staff's add, the import, the API).
- An address that exists stays, since links point to it.

Related: docs/memory/workflow/decisions-made-files.md, docs/memory/workflow/decisions-made-product-370.md
