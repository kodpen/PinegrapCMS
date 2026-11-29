---
name: decisions-made-product-123
description: Decisions made, product part 123 (2026-11-28 evening): daily work, six answers: mark an order shipped, the shipping e-mail, reply to a form, Add stock, Write a post, the new dashboard for all
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-122.md`.

## What was asked? (owner, 2026-11-28, agent channel polls 264 to 269, messages 15611 to 15616)
- Asked with the daily-work sheet (message 15609, `ui/daily-work-drawing.md`): five everyday jobs and the screen where each stops, one small change a job, each question with its own picture. He chose the first option of all six. Built: `ui/daily-work-drawing.md` lists each job's file; answering a form is `ui/submitted-form-reply-card.md`.

## How is one order marked shipped? (poll 264)
- Owner: "Evet, eklensin". Not chosen: as today.
- View Order's shipment card gets "Mark as shipped": what "Mark Shipped Selected" writes, for this order (today's ship date, every line shipped, the customer told), with the tracking numbers typed. The order stays open. Save and every field stay.

## Is the customer told, and does the screen say so? (poll 265)
- Owner: "İkisi de". Not chosen: only the screen says so; as today.
- A new installation starts with an enabled "Order Shipped" automatic e-mail, in both starters. A running site is not touched.
- Under "Mark as shipped" and in the confirmation of "Mark Shipped Selected" the screen says whether the customer gets the shipping e-mail; where none is enabled it says so and offers "Set it up".

## Can a form submission be answered from the panel? (poll 266)
- Owner: "Evet, panelden yanıt". Not chosen: only a link to the conversation on the site; as today.
- "Reply" on a submission e-mails the person who wrote, and the reply stays under the submission. Where the submission has a conversation on the site, the button opens that conversation. The list shows "Answered"; the dashboard's "Reply" opens what is not answered.
- Told to him under the poll: if keeping the reply needs a new column or table, that schema step is asked of him on its own, and the step does not start before his answer. Asked with poll 270 (message 15631) and answered: no table, a reply is a `comments` row (`decisions-made-schema-58.md`).

## Where does "Add stock" lead? (poll 267)
- Owner: "Evet". Not chosen: only the column; as today.
- "All Out of Stock Products" gains the Inventory Quantity column and, opened from the dashboard, starts with quick edit on. "Running low" becomes a view of Products, and the dashboard's second "Add stock" opens it.

## Where does "Write a post" lead? (poll 268)
- Owner: "Evet". Not chosen: the shortcut removed; as today.
- The shortcut opens the site's blog form already chosen, and the screen carries the form's name. A site without a blog form is not offered the shortcut. Forms › "Add Form" stays as it is.

## Who starts on the new dashboard? (poll 269)
- Owner: "Evet, yalnız yeni kurulumda". Not chosen: only the installing administrator.
- On a new installation every person added starts with the new dashboard on. The switch stays. On a running site nobody's dashboard changes.
- This widens the entry of part 122 (the installing administrator) and leaves the decision of 2026-11-01 for running sites as it is (`decisions-made-product-17.md`): there the new dashboard is a switch a person, off by default.

## What are the architect's readings, not his words?
- "A new installation" is a site installed with the version that carries the step, not one upgraded to it.
- Which form counts as a site's blog form is read from the code (`ui/write-a-post-blog-form.md`); it was not asked.
- "Answered" and unread (`includes/fn/form_unread.php`) are two states: replied to, and not yet opened by somebody.

Related: docs/memory/ui/daily-work-drawing.md, docs/memory/ui/first-day-drawing.md, docs/memory/commerce/shipping-today.md
