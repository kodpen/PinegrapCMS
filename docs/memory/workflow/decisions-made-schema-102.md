---
name: decisions-made-schema-102
description: Decisions made, schema part 102 (2026-12-24, poll 475), owner: a tax exemption is a certificate on the contact card, by country and state, with a last day; table contact_tax_exemptions
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-101.md`.
- Built by the plan `plans/tax-exemption-certificates.md`.

## On what does a tax exemption rest? (owner, 2026-12-24, agent channel poll 475, message 7469)
- Asked after the hunt "a buyer who pays no tax" (issues #19879, #19878): anybody may tick the tax-exempt box, no certificate or last day is kept, and a subscription that began exempt renews without tax for ever. Asked wider than the issues: a certificate belongs to a place (one state in the United States, a member state in the EU) and runs out.
- Owner (2026-12-24, poll 475): "Belge müşteri kartında, yere göre". Not chosen: "Kartta tek belge, kutu herkese açık" (two columns on the contact), "Bugünkü gibi kalsın".
- Decided by the answer he chose:
  - The contact card gets "Tax exemption": certificate number, last day, the country and state it holds for (empty: everywhere); a contact may hold several.
  - A customer with a valid certificate finds the box ticked; after the last day it is not, and the page says so.
  - An exempt order with no certificate behind it is marked "No certificate on file".
  - A shop may keep the box to customers with a certificate; the setting starts off.
  - A subscription is taxed from the renewal after the certificate's last day, the customer told 14 days ahead.
- Running sites: nothing changes at the update. The box stays open to everybody until the shop turns the setting on.

## Which schema did he approve?
- One new table, `contact_tax_exemptions`. Nothing else: no column on `contacts`, `orders` or `subscriptions`.
- The architect's shape, not his words: `id`, `contact_id` (indexed), `country`, `state`, `certificate_number`, `valid_until` (a date, NULL: no end), `note`, `created_at`, `created_user_id`. Created in this shape by one step (`release/open-version-creates-last-shape.md`).
- The setting is the `config_text` row `ecommerce_tax_exempt_needs_certificate`, not a column (`data/config-table-no-varchar.md`).

## What did the architect read into it? (2026-12-24)
- An order does not store its certificate: whether one stood behind it is read from the contact's rows for the order's day and place, so a certificate that arrives after the order clears the mark. A row is ended by its last day, not deleted, while an exempt order rests on it.
- A certificate for a place exempts the lines taxed in that place, in the way the reverse charge is decided per line (`commerce/eu-vat-reverse-charge-lines.md`).
- A scan of the certificate is not kept: a private place for it is a piece of its own.

Related: docs/memory/plans/tax-exemption-certificates.md, docs/memory/commerce/buyer-pays-no-tax-hunt.md, docs/memory/commerce/eu-vat-checkout.md
