---
name: assistant-chain-papers-hunt
description: Bug hunt of the changes an assistant proposes on quotes, returns, labels, an order's documents and bookings (#22547): what was read, the six fixes, what was left
---

## What was read?
- The write and the card of a quote's moves and mail, a return opened and its label, an order's documents, label, shipping and stock, a booking or an event reservation moved, cancelled or made, and the PDFs of a chain, with the store and ERP functions they call.

## What was fixed (#22547)?
- A label cancelled since had its PDF linked and could be posted from a finished chain: `assistant-chain-pdfs.md`.
- A chain of a return's label or an ERP invoice was not offered the posting of its PDFs: same file.
- The mail of a quote no longer open offered an online acceptance link its page refuses: `assistant-chain-quote-moves.md`.
- The card of a booking made confirmed, or confirmed, did not say the customer is written to: `assistant-chain-booking.md`.
- The ship and label cards wrote a recipient's name in one order whatever the country; a row of many orders told what waits at every address of the order: `workspace-order-ship-change.md`.

## What read clean?
- A quote's status and its invoice are written guarded on what was read; a label's creation takes a lock; a booking's move asks the free time again at the press; stock of a cancelled order goes back by the units that left.

## What was left?
- The card of one shipped order still names what waits at each of its addresses, each by name: its caller stands in `changes.php` where #22432 works.
- An event's undo writes to nobody: written so in memory. An invoice or a waybill cancelled since keeps its link: its PDF carries the mark.
- Handing a booking to another colleague counts as having a way back: `tests/assistant_card_way_back_test.php` holds it.

Related: docs/memory/workspace/assistant-chains-overview.md, docs/memory/workflow/bug-hunt.md
