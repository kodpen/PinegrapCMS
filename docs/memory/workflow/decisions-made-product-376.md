---
name: decisions-made-product-376
description: Decisions made, product part 376 (2026-12-25, architect), rules only: who opens a file sent in a chat, what a personal data erasure replaces, deletes, leaves and names on its result screen
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-375.md`.
- All of this part is the architect's and is written as rules only (`workflow/access-findings-off-github.md`).

## Who opens a file sent in a chat? (architect, 2026-12-25)
- The two sides of that chat, whatever its folder allows: the visitor whose session or account owns the conversation, the staff who may read or answer it, and role 0. So for a site chat and for a connected conversation, as for the team's (`platform/chat-attachment-access.md`); the verdict is one function for every door.
- A file staff send out through a connected channel reaches that channel by a signed address that ends, or as bytes; never by a standing open address.
- New stored names carry a random part of 128 bits; old names stay.
- A transcript or notice e-mailed to the visitor names a file without a link that would end dead. A file staff saved into the file library follows its folder from then on.

## What does an erasure replace in texts nobody typed? (architect, 2026-12-25)
- The person's name in what the system copied by itself: a payment's and an account movement's description taken from a bank line, the audit and site log lines that carry it, and a webhook payload still waiting or to be tried again.
- An import's key that is the person's address becomes a keyed one-way hash; the importer looks for both, so the same file does not bring the person back.
- The uploaded file of a finished import goes with the erasure; the import's result rows stay.

## What does an erasure leave, and how is that said? (architect, 2026-12-25)
- The bank's own statement line, a statement's rows whose columns were not chosen yet (changed words would let the same statement in twice), hand-written fields (a product's custom field and notes, accounting notes), accountant packs already handed over, a running import's file, and Site Log lines that go by themselves after six months.
- The result screen names every kind it left, each record with a link and, where it has one, the day it goes. One function lists where a name may still stand, for the screen and the erasure's own record.
- Guest comments that carry exactly the person's name are listed as "may be somebody else with this name"; none is changed by itself. A comment written with the account or the address goes with the erasure.

## What do a screen, a paper and the API show where an erased value was? (architect, 2026-12-25)
- One function gives the words for "erased" to every screen, paper and export; a paper prints nothing where the address was, never the replacement code. The API answers null, and its schema marks those fields as nullable.

Related: docs/memory/platform/chat-attachment-access.md, docs/memory/workflow/access-findings-off-github.md
