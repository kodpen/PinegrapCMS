---
name: withdrawal-online
description: Plan (owner 2026-12-25, polls 489 and 492): the online withdrawal function EU law asks of a shop since 19 June 2026, behind a switch that starts off; steps WD1-WD6
---
## What is built, and why?
- Directive (EU) 2023/2673 adds Article 11a to 2011/83/EU: a shop selling to consumers online offers a function to withdraw from the contract for the whole withdrawal period, with no account asked. Before, only a signed-in buyer could ask for a return, and only where the shop had turned returns on.
- Owner (2026-12-25, poll 489): built whole, behind a switch that starts off on running and new sites; System Status tells a shop in the EU to turn it on. Every shop in the world may turn it on.
- The rules every step keeps: `plans/withdrawal-online-rules.md`. Priority 6.

## Which steps?
- **WD1** The schema step (its turn on the migration file is marked in the agent channel) and the model in `includes/fn/withdrawals.php`: which orders and lines, the period, the lines left, the repeat guard, the statement's write in one transaction; all pure parts tested. Edit Product gets the row "Right of withdrawal" (has it, or none with its reason), the products file and the API its field.
- **WD2** The page `withdraw.php` (URL-called, built as `track_shipment.php` is): its three doors, the two steps, the receipt page and mail. Site Settings › Commerce gets the card "Withdrawal online": the switch and the sentence for the shop's own terms; the days are the returns' legal period, a setting of its own. System Status gets its row.
- **WD3** Where the function stands by itself once on: the order view widget and the classic order view, the receipt and shipping mails (signed link), Track Your Shipment, the footer of the shipped design templates, the line "No right of withdrawal" where a marked product is shown and in the cart.
- **WD4** The panel: the tab "Withdrawals" on the Returns screen, one statement's screen, its moves (Open the return, Cancel the order, Mark handled, Refuse), the bell, the staff's mail, the answer's mail, the reminders, the activity log.
- **WD5** The API resource and the MCP tools (list, read, record for a buyer, the moves), the webhook events, a contact's export and erasure.
- **WD6** Close-out by the architect: the lasting lines to `commerce/`, an overview file, this plan deleted.
- Each step waits for the one before it; WD3 and WD4 may run side by side after WD2, as they share no file.

## How is each screen put together?
- `withdraw.php`: the shop's name as a link home, the heading "Withdraw from contract here". Step one is a card: the order (found by the door), the name, the address the confirmation goes to, the lines with a quantity box each and "The whole order" ticked first, an optional note. Step two shows the same read-only above the button "Confirm withdrawal" and a link back. Then the receipt: what was stated, the date and time with the time zone, "Print".
- The card in Site Settings is drawn as the other Commerce cards: a switch row, a line that names the legal period with a link to its setting, a read-only text with "Copy".
- The tab "Withdrawals" is the Returns list's look: columns order, buyer, stated on, lines, state; one statement opens as a return does, the statement read-only on top, the moves below it.

## What is not in it?
- Exchanges (poll 490) and a parcel label for the way back beyond what returns give today.
- A statement taken back online: the buyer writes to the shop.
- Marketplace orders and counter sales: the first withdraw at the marketplace, the second are not distance contracts.
