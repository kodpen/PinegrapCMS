---
name: few-rights-after-december-hunt
description: Bug hunt of what was added since 15 December 2026 as staff with few rights meet it (2027-01-01): six accounts on a sandbox, what was walked, fixed (#24139), read clean and left
---

## What was the area?
- What the panel, My Account's staff side and the Workspace got since 15 December 2026, met on a sandbox by six staff: the store with the ERP, the store alone (ERP on: no return invoice), contacts in some groups, the ERP alone, pages of one folder, the Workspace alone; and one with several rights.
- Every link drawn for each was opened; each record screen read; edit forms saved unchanged and the database compared before and after; every result of the search opened; 1,440 and 390 px, light and dark at 390.

## What was fixed (#24139)?
- View Order's Refund and Cancel windows said nothing of the order's invoice to staff without the ERP right (`commerce/order-invoice-kept.md`).
- Orders without an Invoice linked its orders for somebody with the ERP right alone: View Order answers "Access denied." The number is now text, and the line over the list says a manager sets the day the books start.
- View Order's Invoice step offered "Organization" (Site Settings) to staff; below the manager role it now says "A manager can fix this."
- Returns: "Switch it on in Site Settings" was a link that does nothing below the manager role; now "A manager can turn it on."
- A volunteer's profile linked "Open the application" for a coordinator without the right to manage forms (`pg_volunteer_application_opens()`).
- "The test could not be sent" on a campaign sent contacts staff to Site Settings; they read that a manager can check the mail server.

## Which rule follows?
- A link to a record asks the gate of the screen it opens, not the gate of the screen it stands on. A link to Site Settings is drawn for who may open it; anybody else reads who can.
- What a step leaves for another person is said to the one who takes the step, also when the card that offers it is hidden from them.

## What read clean?
- Saving unchanged: a contact in a group the person does not see and with an ERP account, a product with every store field filled, a calendar event in two calendars, an ERP account, a page, a product group, a shipping method. Nothing hidden was emptied.
- The search of every account; notifications and where they lead; View Return in each state; Subscriptions and its Change; the contact card's linked records; the explorer's menus.
- A flow shared with a Workspace member can be seen and not changed, so no box loses a value.

## What was left?
- Issues: #24145 (the accountant after a refund), #24146 ("Open a Till" without the cash right).
- Not tried: an assistant asked by these people (no model on the sandbox), mail boxes, the booking agenda as a member of its staff, the Studio as a content editor, a payment service that answers.

Related: docs/memory/core/limited-role-panel-hunt.md, docs/memory/core/role-gates-hunt.md, docs/memory/commerce/order-invoice-kept.md
