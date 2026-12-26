---
name: plumbing-firm-hunt
description: Bug hunt of a plumbing firm's winter in Canada (#20435): visit requests, fitters' tasks, hours billed, two taxes, a deposit, a care plan; what was fixed, read clean, left
---

## Which way was walked?
- A new Canadian site (dollars, Winnipeg time, GST and PST) on the Home Services template with the shop, the ERP and the Workspace, on a sandbox.
- Seven visit requests from a phone (one household twice, one in French, a landlord), the staff's list, a request made a task by hand, the fitter's phone, a visit moved, handed to somebody else and done.
- Hours billed from the channel, a quote with two taxes to its invoice, a deposit and a part payment, a call-out invoice overdue, a guarantee visit of 0, a landlord's invoice, the yearly care plan up to the checkout.

## What was fixed (#20435)?
- Channel › Summary › Time spent, "Create an invoice draft": the tax box read "VAT rate (%)" and held 20 in every country, so an hour in Winnipeg was drafted with 20 %. It opens with the rate of the channel's account (`erp_account_zone_rate()`, as the invoice editor) under the name the store gives its tax (`ws_task_time_channel_tax()`). A store without a tax zone starts at 0, as in the editor.
- A change card of an invoice or a quote called the first tax "VAT" beside a second one under its own name; it reads "GST 5% · PST 7%" (`ws_change_erp_tax_name()`).
- Edit Contact of a store outside the EU and Turkey asked for "An EU VAT id … DE123456789": the hint says the number is printed on the customer's invoices.
- The page of a visit booking (Home Services) invited "a photo of the job" into messages that take no file; the sentence asks for none. New designs only: an opened design keeps its words.

## What read clean?
- Two requests of one household stay two records and two contacts with one address; accents, `&` and `<b>` in the text; the staff list and the panel's list agree.
- A new task made from a request carries its name and link; Saturday is told as a day off; the person taken off and the one put on are both told.
- Quote, invoice, account, statement, Aging and dashboard agree to the cent with 5 % and 7 % and a discount of 10 % on 7.25 hours; an invoice of 0 is Paid; the deposit is named on every open invoice.
- Contacts are found by the phone number in three spellings. My Account of the template draws My Subscriptions, where the yearly plan is cancelled.

## What was left?
- The hours draft asks for the first tax alone; the second is typed on the draft's line, as on every typed invoice.
- A flow's task is due so many days on, never on the day the visitor chose.
- A task whose day is moved tells its people nothing; they read the new day on it.
- Ctrl+K does not look in an account's address. Submitted Forms reads every answer, so the first visit is found there by its address.
- The accountant's pack and the CSV of the tax report still say VAT: `plans/named-tax-parts.md`.
- Not walked: the French pages, the booking widget, a renewal and its price change, a quote signed on the guest page, reviews, a real mail server.

Tests: `tests/plumbing_firm_hunt_test.php`.

Related: docs/memory/designer/design-template-homeservices-booking.md, docs/memory/workspace/hourly-consultant-hunt.md, docs/memory/erp/erp-tax-names-zones-and-second-tax.md, docs/memory/ui/contact-shared-form.md
