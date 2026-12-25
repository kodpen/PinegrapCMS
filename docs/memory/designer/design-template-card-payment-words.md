---
name: design-template-card-payment-words
description: What a design template's page may say about paying: no method by name or icon (footer, FAQ, product texts), the checkout lists them; nothing about where card details are kept; tests
---

## What may a template's page say about card payments?
- Only what is true with and without a connected payment provider: where the buyer reads the ways to pay. A template's text is written once, when the site opens it; the shop's payment settings change later and the text does not follow.
- No list of methods in this sentence: a shop switches each one on or off in the Commerce settings (a new shop starts with cards and offline payments on, PayPal off), so "Pay by card or bank transfer" is not always true either.
- The same for the business's own payment outside the shop ("at the hotel, by card or in cash"), a refund ("the money goes back the way you paid", never "to the card") and a renewal ("you pay each month", never "your card is charged": a recurring order may be paid offline).
- A business that answers a request first says who tells the visitor how to pay, not the way itself, an invoice or a number of days: the Cafe's catering quote, the Clinic's reception (#20130).
- A method may be named where the page itself offers it: a form's own answer, the charity's bank transfer box with its account number. `_test_payment_method_allowed()` in the test lists these.
- Nothing about where card details are kept or encrypted, or who processes the card. Nothing about a secure connection either, unless the text is drawn from the site's own setting.

## What does a template's footer show of the payment methods?
- Nothing: no icon, no words, no text for screen readers. The Boutique, Bookshop and Store footers showed card, PayPal, Apple Pay, Google Pay and bank marks whatever the Commerce settings said (#19285); a new shop starts with PayPal off.
- No function draws the marks of the offered methods for a footer. The nearest is the Payment Methods table of the Catalog Item View widget (`pg_civ_payment_method_rows()`), which reads the settings but only on a product page.

## Which sentence do Store and Boutique use?
- "The checkout lists every way you can pay before you place your order.", under "Ways to pay" (Store's Benefits, Boutique's Service Notes) and under "Payment" on Store's Shipping & Returns page.
- `tests/design_template_card_payment_words_test.php` reads the texts of every template, the block families, the starter layouts and the legal sample texts, and refuses a sentence that makes the promise again. Its `test_payment_method_named_by_no_template` refuses a template text that names a method, and `test_payment_method_marks_in_no_footer` a mark in the three shops' footers.

## What about a site that already uses the template?
- It keeps its own text: a template is copied when it is opened. Its editor changes the sentence on the page.

Related: docs/memory/designer/design-template-store-pages.md, docs/memory/designer/design-template-boutique-pages.md
