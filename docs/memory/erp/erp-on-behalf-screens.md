---
name: erp-on-behalf-screens
description: The switch "Paid on the customer's behalf" on the entry screens (document line, product, expense, category): what it shows and sends, when it takes a default, what taking it off gives back
---

## Where is the switch?
- A line of an invoice, a quote, a purchase and a purchase order: under the description, in the line's own row (`erp_invoice_form_line_on_behalf()`). A product: under "Taxable" (`pg_pb_render_on_behalf_row()`). An expense and its category: beside "Tax taken back".
- It is drawn once the site's update has run (`erp_on_behalf_ready()`); before it a form sends nothing.
- One help sentence on every screen, `erp_on_behalf_help()` in `includes/erp/on_behalf_form.php`; the screens that draw the switch load that file themselves.

## What does a marked line show?
- On a sale the tax boxes and the withholding code are emptied and shut, and a sentence under the switch says why. On a purchase they stay as they are; changing the document's direction in the open page follows it (`applyOnBehalf()` in `erp_invoice_editor.js`).
- The server decides the tax again on saving; the editor only shows it.

## What does a line send?
- The hidden box before the switch sends 0, so an unmarked line says "not marked"; a line without the field would keep its stored mark. A quote template saved from the form therefore says every line's mark outright.

## When does a line take the product's mark?
- When the product is picked in the row (the product's JSON carries `on_behalf`) and when a new document opens with a line that does not say (`erp_invoice_form_on_behalf()`: an old template, a line made from a delivery note).
- A stored document's line that does not say is shown unmarked. Nothing on an old document changes by opening and saving it.

## When does an expense take its category's mark?
- A new expense follows the category chosen until the person turns the switch by hand; from then on their choice stays with any category. A written expense keeps its own.
- While marked, "Tax taken back" is off and shut; a change of category then only changes what it goes back to (`data-was-on`).

## What does taking the mark off give back?
- Before the save: the line's tax boxes, the product's "Taxable" with its rate and class, the expense's "Tax taken back", all as they were.
- After the save: nothing. A marked sales line is stored with rate 0, a product untaxed with no rate, an expense not taken back; the tax is typed or switched on again. The product screen says so in its sentence.

Related: docs/memory/erp/erp-on-behalf-writers.md
