---
name: decisions-made-product-342
description: Decisions made, product part 342 (2026-12-25, architect): a firm's second person at the counter, tax-free shipping, states by country, Order again with answers and files, a new shop's shipped mail
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-341.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## Which ERP account is a counter sale to a firm's second person billed to? (architect, 2026-12-25)
- Where staff pick the customer (Create Order, `POST /orders`), a contact with no account whose card's tax number is on exactly one active customer account is sold to that account, with its prices, term and balance. No link is written; the invoice goes to `orders.erp_account_id`.
- It is the default, never forced: staff may open a separate account, as a VAT group shares one number. Web orders are not matched; the order's documents card and the new account say that another account carries the number.

## Does a buyer in a tax zone of 0 % pay tax on shipping? (architect, 2026-12-25)
- No: a zone whose rate is 0 pays no tax for shipping as for goods. One function answers "does this buyer pay tax" for both.

## Which states does a site get? (architect, 2026-12-25)
- A new site gets its own country's list only; the United States has no place of its own elsewhere. A running site gets a country's states only by the button "Add the states of (country)" on the States screen; saved addresses are not rewritten.
- The address data first; ISO 3166-2 where the data has no list and a carrier or a tax paper of the country names the subdivision (Romania, the Emirates). China's list leaves out Taiwan, Hong Kong and Macau, rows of the country table.
- A new Turkish site starts without the US sample (Texas Sales Tax, US Domestic, US Territories and their methods); this corrects the line of 2026-12-11 that kept it.

## What does "Order again" bring along? (architect, 2026-12-25)
- A line's product form answers and files, each file as a copy of its own; the form is read as it is today and one notice asks the buyer to check them. A set's part forms come along. Gift card recipients and a payment schedule are not copied.
- This replaces the earlier behaviour (the cart asked again); it was no owner decision.

## What do a file box and a customer's file tell? (architect, 2026-12-25)
- A file box of any form says which types and what size it takes and checks the size in the browser; the server's check stays.
- A customer's file is downloaded as "order number – field name", in the letters of every script; View Order gives all files of an order as one zip. The stored name stays; the customer's own name is kept in `files.description`.

## Does an ERP account follow its contact's new e-mail address? (architect, 2026-12-25)
- Never by itself: an accountant's address may be meant. Edit Account, the dialogs that send a document, the accounts list's filter and the overdue digest show the difference and offer "Use this address". The separate invoice address is never touched.

## What becomes of a new shop's "Order Shipped" e-mail? (architect, 2026-12-25)
- The installer writes it as a campaign profile and marks the switch due, so the general job turns it into a flow at its first tick; a shop installed from a 2026.11.0 beta gets the same mark once by a data step.
