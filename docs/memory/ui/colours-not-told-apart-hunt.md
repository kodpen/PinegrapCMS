---
name: colours-not-told-apart-hunt
description: Bug hunt as somebody who cannot tell colours apart or uses a Windows contrast theme: which screens were walked in which setting, what was fixed, what read clean, what was left
---

## How was it looked at?
- Chromium on a sandbox with the showcase data and the Online Store, Beauty Salon and Theatre designs published: `forcedColors: 'active'` light and dark, and CDP's `Emulation.setEmulatedVisionDeficiency` (deuteranopia, achromatopsia).
- A probe found most of it: load the page in the ordinary look, switch with `page.emulateMedia({forcedColors: 'active'})`, then list every chosen part whose computed colours, borders, outlines and weights equal those of a sibling that is not chosen, and every floating box whose background is now transparent.

## Which screens were walked?
- Contrast theme, 1,440 px: about 70 panel and Workspace screens with the probe, some 35 by eye; the dark one on about 30. At 390 px six. Site: home, shop, product with colour choices, cart, checkout, booking, calendars, forms with errors, cookie notice, sign-in, the classic starter.
- Colour blindness: dashboard, Visitors, orders, products, bookings, ERP Dashboard, Cash Flow, Customers Report, Performance Log, channel, Planning Board, Work Calendar, Data.

## What was fixed (#24238)?
- Site: `designer/site-contrast-theme.md`. Panel, Page Design Studio, image editor: `panel-forced-colors.md`.

## What read clean?
- For a colour-blind person no state was found that colour alone tells: pills carry words, the second line of a chart is dashed, balances say "owes you" / "you owe", movements have a sign, an offline mark is square, Planning Board cells print the percentage, a disabled row has a word (`list-status-words.md`).
- In a contrast theme: the new dashboard with its map and charts, lists, the offer editor, Add Local Order.

## What was left?
- Planning Board's legend (Has room, Nearly full, Over the day) has empty samples in a contrast theme; the cells' percentages say the same.
- A menu button's small triangle is a bar, as its transparent borders are painted. Nothing is lost by it.
- Today is not marked in a site's month calendar in a contrast theme.
- Not walked: calls, live canvas and block windows, a version comparison with changes, roadmap and timeline with many bars, click heat maps with data, returns and seat plans with data, a guest's conversation, the site chat window, maps, `prefers-contrast: more`, a real Windows machine, Firefox.

Related: docs/memory/ui/secure-screens-forced-colours.md, docs/memory/ui/chart-canvas-text-equivalents.md
