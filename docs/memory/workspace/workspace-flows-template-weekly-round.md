---
name: workspace-flows-template-weekly-round
description: Flow template "The shop's weekly round" (weekly_round): what it gathers with Find records each Monday, how its report is put together and sent, why its boxes stand in one chain
---

## What does "The shop's weekly round" do?
- `weekly_round` in `includes/workspace/flow_templates_ways.php` (#21652): each Monday three Find records boxes look for overdue sales invoices (counted and summed), products running low, and messages of one form two to eight days old.
- Each message found becomes a task. One report is posted in the channel and sent by e-mail to a typed address; it is still mailed when the post fails.
- The setup asks the time, form, person, channel and address.

## Who reads the invoice figures?
- Everybody in the channel, whatever their rights, so the template's help line says so. The e-mail holds the same report and no more. Its address starts as that of the person setting the flow up; it is never a customer's.
- Nobody gets the figures by switching it on: a role-3 member cannot own it (For each and e-mail boxes), and an owner who loses the right later has the run fail at the first list, before the post and the e-mail. Tried on a sandbox with a manager made role 3 (#21652).
- It asks an address, not a person: the box keeps plain addresses, and a colleague's address is shown nowhere in the Workspace.

## Why two to eight days?
- Nothing in the software knows whether a form message was answered. Seven days of ages, read once a week, give each message to one round only, so no task is opened twice; the task says to finish it when the answer has gone. Change the ages and the weekly start together.

## Why one chain and not three branches side by side?
- A report behind a join reads values of boxes the publish check calls skippable (`skippable_reference`), a warning on a flow nobody has touched yet. In one chain there is none; a list that cannot be read fails the run, which says so.

## How do the names get into the report?
- An End box gathers one value of a box of its loop, so each invoice and product is read by a Read a record box: the invoice's number, the product's short description (its `name` is the stock code). `ws_flow_ways_named()` turns the JSON list into "A, B" with value boxes.
- A quotation mark in a title stands as `\"` in that list; one more box writes it as ”.

## Why at most 20 of each?
- `WS_FLOW_WAYS_ROUND_MAX`: a run does at most 20 effects in its loops, and each message opens a task. The counts are of all that were found.

## Why does it say no product runs low?
- "Running low" is the shop's own rule (its low stock threshold or a product's minimum). With neither set the list is empty. By the threshold alone, a product with none left (out of stock) or one sold on backorder is not low (`pg_product_stock_low()`).

## Who sees it?
- Dimmed without the shop or the ERP; left out for a person who may not read invoices, products and forms (fill `round` of `ws_flow_templates_ways_fill()`; `workspace-flows-template-unusable.md`).

## What was walked (#21652)?
- On a sandbox, set up from the gallery and run by its schedule: both lists filled, an empty one, a title with a quotation mark, tasks of the messages, post and mail. Not walked: more than 20 records, a post that fails.

Related: docs/memory/workspace/workspace-flows-template-two-ways.md, docs/memory/workspace/workspace-flows-records-find-box.md
