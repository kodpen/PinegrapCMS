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
- An invoice typed in the ERP is refused on what the customer owes alone (`erp-credit-owed.md`). The draft's warning names the orders waiting for their invoice and their sum, and the help line says the limit counts what is owed.
- Whether such an invoice should count the waiting orders was product behaviour and went to the owner. Owner (2026-12-29, poll 648): the warning is enough (`decisions-made-product-465.md`).

## How does a marketplace order's line get its share of a discount? (architect, 2026-12-28 and 2026-12-29, #22926)
- One function gives a line its own share of the order's discount and every reader asks it, without a column (`order-discount-donation-callers.md`). A reader that works the share out by itself is a fault, named in the PR that leaves it.
- It lands in the version open then, 2026.11.0 if labelled in time. An order without line amounts comes out to the cent as before.
- The architect's "nothing changes in 2026.11.0" of 2026-12-28 was its own deferral and fell on 2026-12-29: only the owner puts work after a release (`decisions-made-product-464.md`).
