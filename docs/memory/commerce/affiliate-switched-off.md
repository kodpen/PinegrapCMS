---
name: affiliate-switched-off
description: An affiliate whose Approved switch is off: what My Account still shows of the money owed, how their key codes close and open with the switch, which paths move them, what goes on (#18839)
module: contacts
---

## What does My Account show a switched-off affiliate?
- While the code has a `pending` or `payable` commission, the Affiliate part stays with its totals and list, without the link, and says "Your affiliate account is not active." (`pg_affiliate_account_part()`, `includes/fn/contacts.php`). Without one it goes, as before.
- Due recurring commissions are written first, as for an approved affiliate, so one that falls due today counts.
- A code a second contact also holds (old imports) shows nothing to the one who is off (`pg_affiliate_commissions_are_own()`): the commissions may be the other's.
- Before, the whole part went with the switch, so what was owed could not be seen and nothing said why.

## What about a site's own layout of the My Account page?
- An update never changes it. `$affiliate` is true and `$affiliate_url` is `''`, so the totals show, the link row is empty and the sentence is missing. To have it, the owner puts `<?php if ($affiliate_note !== ''): ?><p><?=h($affiliate_note)?></p><?php endif ?>` under the heading and `<?php if ($affiliate_url !== ''): ?>` around the link, as the two templates and the starter site's file (971) do.

## What happens to the offer code?
- `pg_affiliate_codes_switch($code, $on)`: every `key_codes` row whose code is the affiliate's, for any offer, gets `enabled = 0` when Approved goes off and `1` when it goes on. Architect: one switched off by hand opens too (`workflow/decisions-made-product-314.md`).
- Only when the switch moves (`pg_affiliate_switch_moved()`): a save that leaves it alone touches no code, reading a code never looks at the affiliate, and those already off are left as they were.
- The stored code counts when going off, the saved one when going on. While another approved contact holds the code it stays open: it still earns.
- Before, the link and the code went on giving the offer while an order through them earned nobody a commission.

## Which paths move the switch?
- Edit Contact (both ways), Create Contact, `pg_affiliate_approve()` (Approve Affiliate, `POST /affiliates/{id}/approve`), the sign-up form's automatic approval, Import Contacts and Import Users (an approved row). An import opens codes that exist and makes none, as before.
- The Contacts list's quick and bulk edits, `POST /customers/{id}` and Workspace do not write it. A merge moves an approved registration with its code: no switch.

## What goes on?
- Recurring commissions of earlier sales, as before. Edit Contact says both under the switch.

## What is the shop told before it approves?
- Approve Affiliate, and Edit Contact under a switch that is off, say how many commissions name the contact's code and that approving gives them to this person (`pg_affiliate_approval_commissions_note()`); nothing without commissions. Architect (2026-12-23).

## Which codes may the sign-up form not take?
- A code that commissions already name, unless it is the applicant's own: `affiliate-sign-up-code.md`.

Related: docs/memory/commerce/affiliate-approval-and-commission-edit.md, docs/memory/commerce/affiliate-link-offer-code.md
