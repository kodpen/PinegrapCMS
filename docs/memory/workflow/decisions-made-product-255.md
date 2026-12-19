---
name: decisions-made-product-255
description: Decisions made, product part 255 (2026-12-19): on an ERP sales invoice or quote a price the system wrote follows a changed account; typed, template and copied prices stay
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## Do the line prices of an invoice or quote follow a changed account? (owner, 2026-12-19, poll of agent channel message 3809, recorded in 3862)
- Before: the line editor applied an account's terms only when a product was picked. A changed account left the lines at the old account's own price or discount; only the tax zone's rate followed. One account's discount could stay unnoticed on a document made out to another (found by `erp/erp-price-terms-hunt.md`).
- Asked with poll 311. Offered: the price the system wrote follows the new account; it stays as it is, the rule of 2026-12-05 (`erp/erp-quote-template-fill.md`). Owner: "Sistemin yazdığı fiyat yeni cariyi izlesin".
- So: on a sales invoice or quote, when the account is changed, a price and a discount the system wrote when the product was picked, and nobody changed by hand since, are written again by the new account's terms. A price typed by hand, or one that came from a template or a copy, stays. A line under the lines says how many lines changed. No schema.
- It changes the rule of 2026-12-05 for a changed account only: a template's "Fill the lines" and a copied quote still do not apply the account's terms.
- The architect's, not his (agent channel messages 3862 and 3867):
  - Only what a pick on the open page wrote follows, by a mark of its own kept on the line during the editing session. A line drawn from a saved document stays like a copy's, whatever mark the form draws on it for another use.
  - The note also counts the product lines left as they were whose price or discount differs from what the new account's terms would write, so an old account's terms do not stay silently. In a document of another currency the price is not compared.
  - The store's campaign follows with the terms; a purchase document is untouched.

Related: docs/memory/workflow/decisions-made.md, docs/memory/erp/erp-account-prices.md, docs/memory/erp/erp-quote-template-fill.md, docs/memory/erp/erp-price-terms-hunt.md
