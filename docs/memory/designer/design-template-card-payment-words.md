---
name: design-template-card-payment-words
description: What a shop template's page may say about paying by card: how one can pay, never where card details are kept or who processes them; the shared "Ways to pay" sentence, its test
---

## What may a template's page say about card payments?
- Only what is true with and without a connected payment provider: how one can pay. A template's text is written once, when the site opens it; the shop's payment settings change later and the text does not follow.
- Nothing about where card details are kept or encrypted, or who processes the card. Nothing about a secure connection either, unless the text is drawn from the site's own setting.

## Which sentence do Store and Boutique use?
- "Pay by card or bank transfer; you choose at the checkout.", under "Ways to pay" (Store's Benefits, Boutique's Service Notes) and under "Payment" on Store's Shipping & Returns page.
- `tests/design_template_card_payment_words_test.php` reads the texts of every template, the block families, the starter layouts and the legal sample texts, and refuses a sentence that makes the promise again.

## What about a site that already uses the template?
- It keeps its own text: a template is copied when it is opened. Its editor changes the sentence on the page.

Related: docs/memory/designer/design-template-store-pages.md, docs/memory/designer/design-template-boutique-pages.md
