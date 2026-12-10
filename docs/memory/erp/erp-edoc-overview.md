---
name: erp-edoc-overview
description: Start file of the ERP e-document notes (e-invoice through a provider, GİB): the driver layer, sending and cancelling, incoming invoices, account sync, settings, which note holds what
---

## What is the e-document part of the ERP?
- An ERP invoice goes to the tax office (GİB) as an e-document through one connected provider; incoming e-invoices are read back from the same provider; the provider's customer and supplier cards are kept beside the ERP accounts.

## Which note holds what?
- The driver layer (registry gate, adding a provider, contract, credentials, one active provider): `erp-edoc-driver-layer.md`.
- Shared helpers and the invoice's e-document columns and statuses: `erp-edoc-registry-and-service.md`.
- What the provider would refuse, asked before sending: `erp-edoc-send-readiness.md`.
- Sending, the hand-over to GİB, status, taking a document back: `erp-edoc-send-and-cancel.md`; which cancel or return path an invoice takes: `erp-edoc-cancel-paths.md`.
- What the bug hunt of sending and cancelling fixed and read clean: `erp-edoc-send-cancel-hunt.md`.
- Incoming e-invoices into purchase drafts: `erp-edoc-incoming-invoices.md`.
- Account sync and its one automatic link: `erp-edoc-account-sync.md`, `erp-edoc-account-autolink.md`.
- The E-Invoice card in Site Settings › Accounting: `erp-edoc-settings-card.md`.

## How is a new part added?
- A new provider goes through the driver layer only (`erp-edoc-driver-layer.md`); its note joins this list.
