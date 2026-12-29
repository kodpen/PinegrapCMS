---
name: fishmonger-hunt
description: Bug hunt of a fishmonger with a counter, a web shop and restaurants on account (2026-12-29, #23188): four faults of the shop in a second language fixed, what read clean, what is known
---

## Which story was walked?
- A fishmonger's days on a sandbox with the ERP on, in euro, 9 and 21 per cent tax: 37 fish with a content (250 g to 1.2 kg), a set, a knife, two restaurants on account, an auction as supplier, the shop also in German and Dutch, closed on Christmas and New Year's Day.

## What did it fix?
- "Customers who bought this item also bought" named the products in the site's language and its links left the German shop: the script's answer never met the page's language ([[content-translation-product-answers]]).
- The shipping address page and the affiliate form listed the countries in English on a translated page ([[country-names-display]]).
- The customer's order page and the legal documents of an order named the shipping method untranslated ([[content-translation-named-rows]]).
- The German receipt called the buyer's PO number and the order number both "Bestellnummer"; it is "Bestellnummer (PO)".

## What read clean, tried on the sandbox?
- Morning: purchases by the piece, the kilo and the crate; 37 prices raised in one press with a cart open; the price per kilo in lists, page and cart, in dollars and with a restaurant's own price.
- Pick waves: units summed over four and seven addresses in shelf order, a short pick, a cancelled and a shipped order leave the wave.
- Delivery: a day asked for around Christmas and New Year gives a ship date on an open day before it; the same day is refused.
- Counter: two tax rates, on account past the limit, reward points earned, turned into credit and taken back by a return and a cancel, nothing below zero. Create Order at 390 px.
- Web orders on account, the limit, Reorder; returns with their credit notes; receipts over several invoices, one bounced; an opening balance; a stock count; VAT, Aging, Profit and loss.
- A pre-order for one day: the limit held at eight, a cancelled place went to the next buyer, the waves left it out until its day, the goods put in stock went to the waiting orders first.
- German and Dutch: prices, units, dates and amounts on every shop page, in the built mails, on the receipt and the prints.

## What was not walked?
- Sent mails: only their built text was read. The list of verified shipping addresses in a second language: the sandbox has none.

## What was met and is known?
- The cart, the counter and the stock take whole units, so a fish is sold by the pack or the piece with its content, never by a weighed line.
- A fish sold in packs of 500 g and bought by the kilo gets the kilo's price as the cost of a pack (`erp/erp-stock-part-taken-back-cost.md`): enter the purchase in packs.
- An invoice repeats by the month, not every Tuesday and Friday; the store has no pickup hour and no limit of deliveries a day.
- The legal documents drawn during a checkout write their dates in the site's Date Format in every language.

Related: docs/memory/commerce/sale-by-weight-hunt.md, docs/memory/commerce/product-content-unit-price.md, docs/memory/commerce/order-return-on-account.md
