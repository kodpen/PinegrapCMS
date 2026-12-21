---
name: site-complete-legal
description: Plan site-complete, SC4: the legal check of "Describe it" (Turkey first): what Pinegrap already has, what the plan screen asks for each missing part, why no legal text is written by a model
---

## What does Pinegrap already have?
- KVKK notice: a page set in Settings › Visitors and privacy (`ecommerce_kvkk_page_id`), linked at checkout and sign-up with an optional consent box (`commerce/checkout-kvkk-notice.md`).
- Distance sales contract and pre-information form: Settings › Legal Documents, built-in tr and en texts, on by default on a Turkish install (`commerce/order-legal-documents.md`).
- A checkout Terms Page and its box (`commerce/checkout-terms-checkbox.md`); the cookie notice; the accessibility statement widget and block (`platform/accessibility-compliance.md`).
- Missing: no builder for a KVKK notice, privacy, cookie or terms page. Only the forum template writes privacy and terms pages.

## What does SC4 change?
- The plan screen gets "Legal pages", read from the settings and the site's pages. Each row says found (with its page), missing or not needed.
- Every site that collects personal data (a contact form, sign-up): KVKK notice, privacy policy, cookie policy.
- A shop besides: both legal documents on, a returns and withdrawal page, terms on checkout, the seller's details on the site (name, address, MERSİS, tax office), and the accessibility statement (Circular 2025/10, due about June 2027).
- A missing row asks before the run: Make it in this design / It is at … (page picker) / Later.
- A made legal page holds headings and fill-in lines marked for the owner to complete, and Pinegrap's own sentences where it has them. No model writes any of it.
- The run sets the KVKK page in settings and the Terms Page on checkout. A "Later" row stays on the run's last line and on the set-up card.

## What does SC4b change?
- Left by SC7 (#17347), which applied the plan's legal answers but these two: the KVKK page in Settings > Visitors and privacy, and the checkout's Terms Page, for a page made or chosen on the plan screen.
- A made page has no id before the save and Publish's set-up runs before it: the setting is written after the save, as a set-up row of its own.
- Before the Terms Page is set on a designer checkout: `submit_order.php` asks for the old `terms` box (`commerce/checkout-terms-checkbox.md`) while the designer's express order widget draws `agree_terms`. The step makes the two agree first, so an order is not refused for a box the page does not draw.
- About 300 lines. After SC7.

## Tests?
- The rows read from settings and pages; each of a missing row's three answers; no legal text from a model.
