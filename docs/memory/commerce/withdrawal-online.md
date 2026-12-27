---
name: withdrawal-online
description: Online withdrawal from a contract, start here: the function EU law asks of a shop since 19 June 2026, behind a switch that starts off; which file holds what, WD1 to WD5 with PRs, left out
---

## What is it, and why?
- Directive (EU) 2023/2673 adds Article 11a to 2011/83/EU: a shop selling to consumers online offers a function to withdraw from the contract for the whole withdrawal period, with no account asked. Before, only a signed-in buyer could ask for a return, and only where the shop had turned returns on.
- Owner (2026-12-25, agent channel poll 489): built whole, behind a switch that starts off on running and new sites; System Status tells a shop in the EU to turn it on, and every shop in the world may (`workflow/decisions-made-product-341.md`). Poll 492: the tables (`workflow/decisions-made-schema-108.md`).

## Which file holds what?
- `order-withdrawals.md`: the model: which orders and lines, until when, the pieces left, the repeat guard, how a statement is written (WD1, #20780). `product-withdrawal-mark.md`: a product with no right of withdrawal and its reason. `order-withdrawal-deadline.md`: the last day.
- `withdrawal-page.md`: `withdraw.php`, its three doors, two steps and receipt, the switch in Site Settings (WD2, #21481). `withdrawal-page-shop-off.md`: the page while Commerce is off.
- `withdrawal-links.md`: where "Withdraw from contract here" stands by itself, and the line "No right of withdrawal" (WD3, #21623).
- `withdrawal-panel.md`: the tab "Withdrawals" of the Returns screen, a statement's moves, the bell and reminders (WD4, #21622). `withdrawal-return-money-day.md`: the return opened from a statement and the day its money is due.
- `api/api-withdrawals.md`: the Site API, MCP and the events (WD5, #21824).

## What does every part keep?
- Anybody who proves the order states a withdrawal, never an account: a signed link, the order number with its billing e-mail, or the signed-in owner. A counter sale and a marketplace import are left out; a business buyer is served alike and staff answer.
- The link reads "Withdraw from contract here" and the second button "Confirm withdrawal", in each language the directive's own words; neither is a setting. Two steps, never one, never three.
- A statement is evidence: written once, never edited or deleted by staff. It changes no order, stock or money by itself; staff open the return, cancel the order, mark it handled or refuse with a reason.
- It is received whether or not the shop offers returns, and before the goods leave. Where no date is known the period stays open: a late statement is answered by staff, a refused one breaks the law.
- No address of the visitor's device is kept. At most 5 statements an hour for one order.
- Off: the page answers 404 with "This page is not available.", no link is printed anywhere, statements already made stay readable in the panel.
- The setting's text for the shop's terms is pasted by the shop; nothing is written into its documents.

## What was left out?
- Exchanges (poll 490) and a parcel label for the way back beyond what returns give.
- A statement taken back online: the buyer writes to the shop.
- Marketplace orders and counter sales: the first withdraw at the marketplace, the second are not distance contracts.

Related: docs/memory/commerce/order-returns.md, docs/memory/commerce/order-withdrawals.md
