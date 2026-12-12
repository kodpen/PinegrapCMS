---
name: erp-accountant-screen-hunt
description: The bug hunt of Accounting › Accountant (2026-12-12): four faults fixed (Packs at phone width, the name limit, the invitation sent again, a refused lock date), what read clean, issue #15290 left
---

## What was fixed?
- Packs tab at 390 px: the table's visually hidden "Actions" heading is absolutely placed; with no positioned box inside the scrolling frame body it widened the page to 934 px. The frame body carries `position-relative`.
- "Send the invitation": the name is refused over 100 characters counted with `mb_strlen()`; `strlen()` counted bytes, so a shorter name with Turkish letters was refused.
- "Send the invitation again" mails with `erp_accountant_access_again_fields()`, the first invitation's fields: without the read-only right its Login line named the panel's front page, not `erp_accountant.php`.
- A refused Lock keeps the typed date in the box (`add_fields_to_session()`, `erp_accountant_lock_field_value()`); it showed the stored lock, so the reason read against another date.

## What was left?
- #15290 (needs a decision): the monthly pack always carries the till sheets and the invitation gives no cash right, so the invited accountant cannot download it on Packs; only the e-mailed link opens it.
- The Packs table lists the latest 36 packs with no word about older ones.

## What read clean?
- Gate and rights: read-only accountant posts only Build; Send link, Make a link, Settings, Lock and the invitation buttons are refused server side as well as hidden; a pack with till sheets is refused by number.
- The period: month, From - to, a bad month or range falls back to last month with a warning; every action returns to its tab with the period.
- Summary against Sales and Purchases: counts, base-currency totals of a foreign document, returns taken off, cancelled listed and left out, the VAT difference.
- Failed saves: an invalid accountant e-mail and an address a user has keep the typed values with the reason under the box; the invitation's mail failure is a warning.
- 1,440 and 390 px, light and dark: empty period, no packs, nobody invited, a 76-character name and a long address, the link window.

Related: docs/memory/erp/erp-accountant-screen.md, docs/memory/erp/erp-accountant-access-row.md, docs/memory/erp/erp-accountant-pack.md
