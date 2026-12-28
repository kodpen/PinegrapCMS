---
name: shop-prs-trial-mysql8
description: A trial of what the shop's last PRs before 2026.11.0 named as not tried (2026-12-26, MySQL 8.0.46), part one: returns, form fees, erasure mail, yen prices, e-mail preferences
---

Checkouts and renewals: `shop-prs-trial-mysql8-payments.md`. Orders list, mended, not tried: `shop-prs-trial-mysql8-orders.md`.

## What was walked, and on which version?
- The development code of 2026-12-26 (`80eb325b6`, open version 2026.11.0), PHP 8.6, MySQL 8.0.46 in its default strict mode, a sandbox shop with ERP on, two markets, Turkish and English.
- The "could not verify" parts of #21252, #21005, #21262, #21068, #21326, #21251, #21166, #20996, #21267, #21370 and #21359.
- Each result was read on the screen, in the stored rows and in the mail or invoice.

## Returns whose goods were not put back into stock (#21252)?
- Stood. One of two chairs returned as unfit: stock untouched, the refund and its mail once, the return invoice offers that line alone. Profit card, Profitability and Profit and loss gave the same figures as a count by hand: revenue 299.95, goods sold 100.00, goods lost 100.00.
- 23,057 invoices with 5,572 return invoices beside a million orders: sales, returns, net and cost of goods in Profit and loss equal the sums by SQL to the cent. Returns 0.4 s, Invoices 1.6 to 1.9 s, Profit and loss for a year 6.7 s; its time goes into counting the year's orders without an invoice, not into returns.

## A form with a fee and double opt-in (#21005, #21262)?
- Stood, with the shipped PayPal driver against a pretend PayPal service, and with an offline payment recorded by staff: the confirmation link, the form's two mails and the group wait for the payment; the yes, the group and the commercial mails come at the press, once, however often the link is pressed.
- A payment left pending is finished by PayPal's message; the same message sent twice at once and a third time marks and mails once.
- A fee recorded 8 days after the send: the link and the group's own welcome mail go, the form's commercial mail does not.
- A transactional "custom form submitted" profile goes at the send, to somebody who never pays too.

## "Send again" of an erasure's answer (#21068)?
- Stood, in a browser, with a mail server that refused first: the data goes, the request stays open as "Answer not sent" with the address, and the site log names the mail without the address. A double press on a slow server, and two operators pressing in the same second, send one mail; the second operator reads "Another erasure is running now".
- The audit trail has one erase line and one answer line for it; the request then holds "Deleted customer" and a hash.

## A struck price in a yen shop (#21326)?
- Stood, for a product stored at 6,749.10 with 20% off and one stored at 39.95 with 10% off from three pieces: ¥6,749 struck beside ¥5,399 and ¥40 beside ¥36 on a designed order page, the standard receipt and the receipt mail as written to a file (text and HTML). Total ¥5,961 with tax rounded a line.
- A designed event page and a designed collection record that name the product print ¥6,749.
- A counter sale for an account with 20% off strikes ¥6,749 and ¥40 and sells for ¥5,879; its rows and its ERP invoice are the same whole figures.
- The three design templates' own receipt mail strikes no price: it has no such element.

## Step 5: E-mail Preferences and the Excel import (#21251)?
- Stood. The designed widget through a mail's link, signed out: all off, then one list on, on the three contacts of the address, with one answer row a list. Signed in with an unconfirmed address: only a no, only on the own contact. Confirmed, on the Turkish page: all of them, words in Turkish.
- A page in a folder for members asks a visitor with a mail link to sign in; the mail's own link opens the software's screen, which does not.
- Excel, English and Turkish headings: TRUE/FALSE, 1/0, yes, evet, empty, a date, "Unsubscribed" beside a yes, an address that opted out earlier: opted in only by a clear yes, each odd cell named with its line.
