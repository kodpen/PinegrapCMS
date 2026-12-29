---
name: fabric-shop-hunt
description: Bug hunt of a shop selling fabric by the metre and yarn by the dye lot (2026-12-29): returns on account, cut lengths, lots, kits, a remnant, rolls bought in dollars
---

## Which story does the hunt walk?
- A shop sells cloth cut from a roll, wool by the dye lot, swatches, sewing kits and vouchers, on its site, at the counter and to dressmakers on account. Each feature alone was hunted before: the seams between them are the area.
- Quantities in the store are whole numbers, so the cloth is sold in units of 5 cm with a content unit (2.35 m is 47 units, "€18.60 / m" beside the price); a dye lot is a variant with its own stock.

## What did it fix?
- Goods sent back from an order on account that was not paid: View Order never asked for the return invoice, so the customer kept owing them (`order-return-on-account.md`).
- The same at the counter ("Collect later"): View Return said the money went back from the order screen, and no return invoice was asked for (`counter-sale-returns.md`).

## What was read clean?
- Cloth: price steps at 5 m and 10 m, its own VAT rate, page, cart, order, mail, packing slip, invoice and its file, delivery note, stock moves, reports, the API.
- Ten balls of one lot with 6 in stock are refused; ten of the other lot sent in two parcels, each paper naming the lot; Reorder.
- Swatches (five at most, paid shipping); a voucher bought, mailed once paid, spent, its order cancelled; a kit sold when one part fell short, packed short and finished later.
- A remnant from the roll, the count at the year's end with less than the books.
- Return and withdrawal of wool with the cut cloth kept, paid by voucher, to store credit and on account; a kit returned with its cloth kept.
- Rolls bought in dollars and received in two parts; average cost, margin, Stock Planning; 12 bags made from 7.8 m.
- A dressmaker's own prices, balance and My Account, a quote accepted at a changed length, a cart quote link with one lot short (it leaves that line out and says so).
- MCP: only that the tool list answers.

## What was left?
- #23376: a gift card or a download in the order takes a share of the shipping's VAT on the invoice.
- "availabilty" in the text of the notice for a buyer whose goods ran out: spelling only, a key in four language files.
- One invoice a month over several orders is #20545, a decimal quantity #19491.

## What was not walked?
- The assistant's own answer (it needs a model service) and sending an e-document (it needs the provider).
