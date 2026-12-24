---
name: shipping-address-verified-open
description: Shipping Address's verified_addresses opened into elements: labels, pick lists, message, picked address and Use This Address, each found by its data-pg-sa-v
module: widgets_shipping_address
---

## What was opened?
- The Shipping Address widget's section `verified_addresses`, on the model of [[shipping-method-items-open]]: "Convert to design elements" on the section's panel puts a box in its place with the country, state and address pick lists, each in a box of its own with its label, then the message, the picked address and the Use This Address button. Before, a designer could select or style none of them.
- A saved page keeps its section and the same output; nothing converts by itself. A newly placed Shipping Address widget has the box opened inside its Shipping Address Help box.

## How does the script find the elements?
- By the attribute `data-pg-sa-v`, which the tree carries on each piece the script reads: `country-wrap`, `country`, `state-wrap`, `state`, `address-wrap`, `address`, `message`, `summary`, `button-wrap`, `use`. A piece can be moved, styled and renamed; without the attribute the script does not know it.
- `pg_sa_verified_open()` prepares them at each print: ids and `for`, the countries with the site's default chosen, `hidden` on what waits for a choice, and the sample words of the message and the picked address taken out. Those words are for the canvas only.

## What if a designer takes a piece away?
- The three pick lists work together. With one of them gone, or with no verified address, the server prints none of the marked pieces, so a visitor never meets a list that does nothing. Without the button an address is shown and not copied.

## How is a box hidden that carries a layout class?
- For the elements the script also sets `display: none !important` inline and puts the designer's own value back: a Bootstrap class such as `d-flex` on the box beats the `hidden` attribute. The section's script is unchanged.

## How does a click pick the button?
- On its edge, by a double-click or in the Overview tree. A click on its words picks nothing, as on every button of the canvas ([[designer-canvas-controls]]).

## How was it checked?
- On a sandbox site in English, US dollars, verified addresses in Japan and the United States: the saved section and the elements gave the same choices, messages and filled fields, and the same picture at 1,440 and 390 px in light and dark (#20076). In the designer: convert, pick, style, undo, redo, Publish, reopen.

Related: docs/memory/designer/shipping-address-verified-box.md, docs/memory/designer/shipping-address-widget.md, docs/memory/designer/canvas-closed-blocks-widgets.md
