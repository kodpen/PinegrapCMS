---
name: decisions-made-product-326
description: Decisions made, product part 326 (2026-12-24), architect: a product in no group, how a new page of a design starts, transit days, a typed number, access rules of the night's hunts
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-325.md`.

## What does Create Product tell about a product in no group? (architect, 2026-12-24)
- The form's first section holds "Shown in" beside the name and the price: the shop's product groups, the same value as "Parent Product Groups". It may stay empty: a payment link or a donation is a real use.
- A product saved on sale in no group says so: "It is in no product group, so the shop's lists and its search do not show it.", with one button that adds it to the shop's top group. The Products list has the filter "On sale, in no group".
- Nothing starts ticked; the API and the import write what they wrote. Why: a first product was "created", on sale, and no visitor could find it.

## How does a page added to a design start? (architect, 2026-12-24)
- With the shared components that more than half of the design's pages carry, each where those pages carry it, and an empty main. "Add page" offers "With this design's header and footer" (chosen) and "Blank page"; a design with no such component starts blank and shows no choice.
- Blocks lists the design's own shared header and footer before the generic ones.
- The API's page create starts blank and takes an optional parameter for the frame; the assistants ask for it unless a blank page is wanted.

## Which transit days does a new installation start with? (architect, 2026-12-24)
- 0 for every country in both region files, and the sample method "International" starts with "Adjust Transit for Country" off. Running sites are not touched.
- Why: the figures of a 2021 sample (35 to 99 working days for 237 countries) told a buyer in December that the parcel comes in March.

## How is "250.000" read in a number field where the decimal mark is a comma? (architect, 2026-12-24, #19067)
- A newly typed number with one point and exactly three digits after it is refused, with a line that asks for "250000" or "250,000". A stored value filled into the box still passes. Nothing is guessed: read as a decimal it stored 250 without a word.

## Smaller calls of the night (architect, 2026-12-24)
- "Later" on "What is this site for?" keeps the dialog away until the next sign-in; "Change purpose" stays in the card's menu.
- The shipped templates' pages say how to pay and nothing about what is kept of a card. A site that installed one keeps its own sentence.
- Signature drawings left by form records deleted before #19076 are offered for deletion on Site Settings, Maintenance, with their number; nothing goes by itself.
- The site's classic calendar page draws an event of several days on every day, as the panel's calendar does.

## Which access rules came from the night's hunts? (architect, 2026-12-24; rule only)
- A view right opens nothing of a folder while the folder is in the Recycle Bin.
- When a file, its folder or the folder's access stops being public and the Cloudflare connection is on, the file's addresses are cleared there; without a connection the screen says so.
- Two files stored at one moment never share an address.
- A mailbox moved to another provider no longer trusts the old provider's check of a sender.
- A personal data request answered for one person of a shared address never hands out or erases another person's records: staff tick who is meant.

Related: docs/memory/workflow/decisions-made-product-325.md, docs/memory/workflow/decisions-made-workspace-92.md
