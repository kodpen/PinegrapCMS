---
name: solar-firm-hunt
description: Bug hunt (2026-12-28, #22982) of a firm that sells and fits solar panels on house roofs, from the enquiry with a roof photo to the yearly service visit: no fault found, what was tried, what was left
---

## What was walked?
- Made-up data on a sandbox, the seams between the features: enquiry form with two photos, visit moved, two quotes, signature, invoice in three parts, panels bought in EUR in two deliveries, a crew of three on linked tasks, the house sold, the yearly service, a fault form in the second year. Screens at 1440 and 390 px as administrator, and at 390 px as a salesperson without ERP rights and a crew member.
- Nothing was fixed: no fault was found.

## What was tried and held?
- Enquiry: a flow on the sent form reads the answers, sorts by the district (pick list) and opens the salesperson's task with the consumption and the submission's address. The two photos open for that person once they hold edit rights on the form's folder; before, page and file are refused.
- The look at the house: a flow waiting for the day before the visit follows the booking moved a week earlier.
- Quotes: with and without battery are two quotes; the discount, the run-out state, "Open again", a change request and the other owner's signature by link at 390 px. The expiry follow-up is opened once, closed when the quote is extended or accepted, and opened anew for the new date.
- Invoices of 30, 40 and 30 percent. A receipt is refused without an account; one booked on an account without a sales invoice settles nothing; an over-payment settles the chosen invoice and the rest stays on the account.
- Purchase order in EUR, two deliveries at two rates, one broken panel sent back; the stock is right after each step.
- The work: finishing a task tells the crew that the next can start. The customer card and history of the job's channel agree with the ERP balance; who has no ERP or contact right sees neither amounts nor the contact's name.
- The house sold: the repeating service task tagged to the new owner hands the new tag on to its next copy, and a day passed over while a copy is open is not made twice.
- No page error and no sideways scroll on the nine ERP and eleven Workspace and contact screens opened.

## What looks like a fault and is not?
- A rain day moves one task, not the ones that wait for it (`workspace/building-site-hunt.md`).
- An enquiry or fault form sent signed out makes a new contact though one has the address: staff merge them, see "All Duplicate Contacts" (`core/contact-identity-doors.md`). A fault form therefore does not show in the first contact's history until then.
- The broken panel still reads as received on the purchase order; it is ordered anew (`erp-goods-bought-in-parts-hunt.md`).
- No variants inside one quote, no job on an ERP invoice (so no margin of one job), no freight and duty spread over the goods, no serial number field: features the product does not have.

## What was left, only read?
- A transfer under a name nobody knows, on the "Bank statements" screen, and moving a receipt booked on the wrong account.
- The papers of the electricity company as an approval by somebody outside, and the privacy of guarantee files.
- The month's report, and the ERP's repeating invoice of a service contract whose house changes hands: it goes on to the old account until a person stops it and starts one for the new owner.
- `erp_quote_followup_own()` knows its task by the title in the site's language: after a change of language an open follow-up of before is closed by hand.
