---
name: school-canteen-hunt
description: "Bug hunt of a firm that cooks lunches for five schools (2026-12-29): menu, orders per child and day, a prepaid balance, a day taken out, the kitchen list; fixed, clean, left"
---

## Which story was walked?
- Lunches for five schools sold to the parents online, on a sandbox: a month's menu from Excel, one order for two children in two schools, a balance spent in small amounts, a day given back, the kitchen's list, the books.
- How it was built: a lunch day is a calendar event with three ticket kinds (the dishes, products); "Reservations close" 16 hours before 12:00 is 20:00 the evening before; a product form per piece asks child, school, class and allergies; each dish's "Submit Form" writes one record a meal into a "Kitchen list" form.

## What was fixed? (#23281)
- No check box of the starter design could be ticked by keyboard, the order's terms neither: [[starter-focus-and-link-names]].
- The calendar page printed the days with no event under them: [[site-printed-pages]].
- The reservation dot lay over the first letters of each event: [[site-calendar-reservation-words]].

## What was tried and is clean?
- 60 dishes from an Excel file, allergens and menu day as product fields; the day page at 390.
- The same dish on two days is two lines; places per date; the closing hour takes the line out of a waiting cart; Reorder keeps the children's answers and leaves closed and past days out.
- Submitted Forms filtered by the lunch day, its Summary per school and allergy, the Excel export for the count of dishes per school; a meal given back is left out.
- One day of five given back as store credit: the place, the mail, the return invoice, the record.
- €10.00 of credit over three orders of €4.50: 4.50, 4.50, 1.00 and €3.50 to pay; covered orders are invoiced by themselves, the last one after its payment. Profit and loss, the VAT report, the till and the account count each meal once.
- Half price for a contact group ("The customer is in the contact group", 50 % off a product group): €2.25 a dish, the tax inside it right.

## What was left?
- The notice of a line taken out of the cart names no event and no date: #23295.
- A correction on View Order leaves the kitchen's record as it was; the screen says so.

## What is no fault here, but not there?
- "Close this day" closes dates of a series; a lunch day made as an event of its own is only listed with a link.
- The form is filled in once a meal.
- The Summary counts one question at a time, no dish by school; of a date it gives the number of answers alone, and of a text the latest five. The export does the rest.
- Submitted Forms prints its own columns, not the answers: the list for the wall by class comes from the export.
- The day page shows no allergens beside a ticket kind.
- The check-in CSV has no form answers but a guest's name; a question named only `child` is not read as one, `child_name` is.
- One invoice a month for many orders: #20545. No top-up by itself; a price per child cannot be set, an offer sees the customer.

## What did the second walk find? (2026-12-29, no fault)
- Kitchen's list: a flow at 20:05 on Mon-Thu mailed tomorrow's rows once, though the job ran three times. A list holds 50 rows.
- Balance paid out: credit voided with a reason; the void writes no ERP entry (read in code).
- Third child: the template "Buy 3 from a group, cheapest is free" at 50 % halves one piece in three.
- A whole class: no screen returns many orders at once, each order is a return of its own. Three walked: refund, mail, ticket and places agree.

Related: docs/memory/commerce/car-wash-prepaid-hunt.md, docs/memory/commerce/calendar-close-a-day.md, docs/memory/erp/erp-profit-gift-card.md
