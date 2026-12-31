---
name: lead-browser-holder
description: Whose a browser and a visit of the visitor journey are once the contact they were tied to is gone or its number became somebody else's: the tie's day, the next visit, a refusal, the cost
module: lead_journey_store
---

## How long is a browser its contact's?
- Architect (2026-12-31): while the contact is there and the number is still the one's it was tied to. After that it is nobody's: `pg_lead_browser_find()` gives contact 0, the next visit carries none, and the person's next act (`pg_lead_tie()`) ties it again.
- The day compared is the tie's (`lead_browsers.tied_at`, else `created_at`), by `pg_contact_since_holds()` (`core/contact-number-since.md`).
- A refusal of the notice takes the visits no contact holds, so also those made since the contact went.
- Merged: the browsers go with the contact (`core/contact-holders.md`), so the tie holds.
- A person who got their own number back keeps their browser.

## Which contact does a visit or a browser belong to?
- Architect (2026-12-31): a tie counts from the day it was made, as for a channel tied by hand (`core/contact-number-since-lists.md`). A visit goes by the tie its number came with: the last one of its browser before it, else the first after it (tied back). `pg_contact_since_browser_days()` (`contact_number_since.php`).
- The ties are the journey's kind 1 rows and the browser's own `tied_at`. Without one the row's own day counts (`started_at`, `created_at`).
- Every reader of a contact number, the export and the erasure take it: a browser used by two holders of one number gives each of them their own visits.

## What does it cost?
- A page view asks nothing more: whether the contact is there and whether its number was ever let go come with the browser's own row (`contacts` by its key, `audit_log` by `idx_entity`). Only a number let go before is looked up, and a reader asks for the ties only of a number given again.

Test: `tests/lead_browser_holder_test.php`.

Related: docs/memory/visitors/lead-journey-store.md, docs/memory/visitors/lead-journey-rules.md, docs/memory/core/contact-number-since.md
