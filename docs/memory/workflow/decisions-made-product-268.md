---
name: decisions-made-product-268
description: Decisions made, product part 268 (2026-12-20): a cash-on-delivery order's label with a carrier connection that cannot collect asks for a confirmation first, then is made and says so
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## What happens when a cash-on-delivery order's label is made with a connection that cannot collect? (owner, 2026-12-20, agent channel poll 331, channel message 4633)
- Before (#17119): the label was made, the parcel was delivered without collecting the money and no screen said so; the shop found the missing payment later. Only Geliver collects on delivery; Aras Kargo, Basit Kargo, Kargonomi, Sendcloud and Shippo do not.
- Offered: refuse the label; make it after a warning; leave it as it is. Owner: "Uyarıyla çıksın".
- So: the label is asked for with a confirmation first ("this parcel goes without collection"), then it is made, and the result line says that it went without collection. A shop that takes the money another way keeps working with these carriers.

## What is the architect's, not his?
- Architect (2026-12-20, the answer under the poll):
  - Which connection collects is declared by its driver (`collects` in `info()`, today Geliver only); the core holds no list of names.
  - One place decides, `pg_shipment_label_create_check()`: an amount to collect above 0, a driver that does not collect and no confirmation give the refusal `cod_not_collected` with the amount. A return label and an order's second outbound label are not asked.
  - The confirmation is given only in front of a person: on the order screen's Create Label. Create Labels in bulk, the packing screen and the automatic run never confirm: the address is passed with the sentence and its label is made on the order screen.
  - The Site API and MCP take an optional `confirm_no_collection`; without it the answer is 409 `cod_not_collected`, in a dry run too.
  - The Activity Log line says that the label was made without collection. Nothing is written on the order or the label: no schema change.
  - Geliver stays as in `decisions-made-product-258.md`: with no collecting offer, or in a currency other than lira, the label is refused; no confirmation opens a way without collection there.
  - Real collection through Aras Kargo (`IsCod` and the amount) is a job of its own, once a live account can verify the call; the driver then declares `collects` and the question is no longer asked for it.

## Is it built?
- Not yet (2026-12-20). The PR that builds it fixes #17119, writes the behaviour's file in `commerce/` and corrects the "Not covered" line of `commerce/cash-on-delivery.md`.

Related: docs/memory/workflow/decisions-made-product-258.md, docs/memory/commerce/cash-on-delivery.md, docs/memory/commerce/carrier-label-geliver-cod.md
