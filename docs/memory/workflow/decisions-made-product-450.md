---
name: decisions-made-product-450
description: Decisions made, product part 450 (2026-12-28): the problem report starts ticked at installation; the credit limit's warning names waiting orders; a marketplace line's share of a discount
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-449.md`.

## Does "Send a problem report to Kodpen" start on at installation? (owner, 2026-12-28)
- Owner (2026-12-28): yes. The option starts ticked when a site is installed and the person may untick it: "Kodpen'e sorun raporu gönder de kurulumda işaretli başlasın kullanıcı dilerse kapatsın".
- It replaces "off until a person says yes" for a new installation alone. The installer's Summary step shows the group "Problem report" drawn by the settings' own function: the switch on, "Send it as" on Anonymous, the consent words. Left ticked, the choice is saved as Anonymous; unticked, as off.
- Architect's reading, for the owner to correct: a site already installed keeps the setting it has; hosted and demo mode stay off as before; an installation run from the command line stays off unless a flag asks for it.
- What a report holds and never holds, the 90 days and the one place of the choice after installation stay as decided (`problem-report.md`, `problem-report-question.md`). The start file's "off by default" line is corrected by the change that builds this.

## Does the credit limit count orders that wait for their invoice? (architect, 2026-12-28, #22929)
- Not in 2026.11.0. The refusal stays on what the customer owes (`erp-credit-owed.md`). The draft's warning names the orders waiting for their invoice and their sum, and the help line says the limit counts what is owed.
- Whether an invoice typed in the ERP counts the waiting orders against the limit is product behaviour: the owner is asked after the release is cut.

## How does a marketplace order's line get its share of a discount? (architect, 2026-12-28, #22926)
- Nothing changes in 2026.11.0: every reader that shares an order's discount over its lines goes on as it does (`order-discount-donation-callers.md`).
- The next version starts with one function that gives a line its own share, asked by every reader, first without a column. A reader that works the share out by itself is then a fault.
