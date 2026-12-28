---
name: assistant-side-read-record-fields
description: Where a side read finds a field its list does not show: more_fields come when named, an order's delivery address too, only_in_the_single_record by the ids; the words a side read is not given
---

## Where does the reader find a field its list does not show?
- The list's sheet says one thing. `fields` and `more_fields`: they come with the rows when they are named in `fields` (a product's long texts are read from its record by the site). `only_in_the_single_record` (an order's `items`, `shipments`): read_site or read_module with the id. The names are taken from the first row, read once by its id (`ws_side_read_alone()`).
- Before, the sheet also carried `read_site`'s own sentence "Read them with read_record", so the reader gave up on 125 products (#22194, PR #22200).

## And the ids, once the rows are put away?
- The end of a list tells them in runs, "1725 (5040) to 1686 (5001)", an order by its number too: the notes name the number, and a bare id was taken for another order (`ids_to_open_one`, 600 characters at most), and the notes after a fold as well. While rows lie on the table no record can be opened, so they are told once, at the end.

## How does an order's delivery address come?
- `delivery_addresses` of `GET /orders`, given only when `fields` names it: one query for the page (`api_orders_addresses()`), a list with the shipment's id. The side read asks for it on the first page, for the sheet, and on every page when the reader names it or a part of it (`delivery_addresses.zip`).
- In a row every part stands there although empty, as the missing part is what is looked for; an order without one says whether it has a billing address alone or none. The reader is told to note what is missing, never the address itself.

## What if a guest reads the answer?
- `delivery_addresses` is on the list of contact values (`reading`), as `billing_address` is. The names asked for come back as `not_given_here`, never as `no_such_field`, with the sentence that the site keeps them (`WS_SIDE_READ_OUTSIDE`). The words for who writes the answer (`WS_CONTACT_VALUES_OUTSIDE`, the own-talk sentence) go to the request at the end.

## Which words of an ordinary caller does a side read not get?
- The line on the long texts, "Tell the person" beside the cancelled orders, read_record's note as if it were a field, the minor units (`_minor`) and the seconds (`_unix`) beside what is written in words, and the tool's sentence about them. A new sentence for who speaks to the person or proposes a change asks `whole_rows`.

## What does it cost?
- Measured on 2026-12-27 on a sandbox with a scripted model, characters sent divided by 3.3. 125 products judged by their long texts: 39,100 tokens (before 39,600 for the same calls). 40 orders by their delivery address: 26,700 for all 40; before 42,400 with 14 orders opened one by one. Questions that worked before: 0.5 to 2 % fewer.

Related: docs/memory/workspace/assistant-side-read-lists.md, docs/memory/workspace/assistant-side-read-second-pass.md, docs/memory/workspace/assistant-contact-values.md
