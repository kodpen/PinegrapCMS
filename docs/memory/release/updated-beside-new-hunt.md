---
name: updated-beside-new-hunt
description: A site updated from 2026.4.10 held against a new 2026.11.0 install, setting by setting and feature by feature (2026-12-28); two silent jobs fixed, every other difference has its reason
---

## How were the two sites compared?
- Same country, language and currency, both on development: every `config` and `config_text` row, row counts of all 504 tables, about 155 panel screens as administrator, 85 pages of two shipped designs, then the same input on both.

## What was fixed? (#22700)
- With "Run the jobs with the general job" off (the usual state after an update) nothing runs the new jobs. Stock Planning, Profitability and Returns say so now: docs/memory/platform/scheduled-job-unkept-note.md.

## Which settings differ, and why?
- Kept as the running site had them: structured data, firewall, unknown bots, strong password, password hint (docs/memory/platform/install-secure-settings.md); the general job's list; legal documents at the checkout; prices with tax; image formats, largest upload size and large previews; units; recipient mode; booking reminder hours; players in the cookie consent.
- Sample content of the older starter: organization, currencies, tax rate, zones, gateway modes, next order number, member number label, country rows (docs/memory/commerce/country-names-display.md).
- Only on a new site: the maintenance page until the first design, and "Order Shipped" as a live flow (docs/memory/commerce/new-site-shipping-mail-flow.md). The older starter's own profile was off, so it becomes a paused flow; resumed, it sent the mail.

## What gave the same outcome on both?
- With legal documents, prices with tax, returns and online withdrawal switched on in Site Settings of the updated site: designed checkout as guest and member, online withdrawal, a return up to the recorded refund, their mails.
- A booking on the salon design; an ERP invoice of an order, its collection and the till; a Workspace channel, a task and a flow started by an order; the member's account; the storefront API from sign-in to the confirmed order.
- English as a second language and the euro as a second currency: pages, order, receipt.
- Firewall, structured data and strong password switched on: same log lines, same JSON-LD, same rules on the form.

## What does an owner have to know?
- Switching on "Run the jobs with the general job" adds no job by itself: each is switched on in its row. A feature switched on while the switch is on adds its own.

## What was not tried?
- E-documents with a provider (no account; only the settings and the invoice screen were compared), a card payment, roles other than administrator and member, a site updated from another release than 2026.4.10.

Related: docs/memory/release/upgrade-changelog-rules.md
