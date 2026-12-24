---
name: application-access-list-tiles
description: Application Access list: seven area tiles per application (No permission, Reads, Writes, Moves money dot), the counts line, details popover, legend, phone cards, search by permission
module: api_app_reach
---

## What does a row of the Application Access list show of the permissions?
- Seven small tiles, one per area in the order of `api_app_permission_areas()` (Store, Storefront, Content, Design, Workspace, Accounting, Site), instead of a pill per permission name: forty pills made a row that could not be read or compared (PR #19956).
- A tile has the level of the area's highest granted row: grey for nothing, light blue for reads, filled blue for writes. An amber dot on its corner says that a granted row of the area moves money. An area with no row (its module is off) has no tile, as in the picker.
- Beside them "{n} permissions · {m} write", or "No permission yet". The legend under the list says the four states in words; colour is never the only sign.
- An OAuth or team devices row says "Acts as: the person who signs in"; its tiles are what it may ask for at most, and the details' heading says so.

## How do the details open?
- The tiles are one button named with every area's state ("Store: writes, moves money; …"). Hover and focus open a popover with an area a line: its level and "{n} of {m}". No permission name is in it.
- Escape closes it. A finger, Enter or Space on the tiles opens it; a mouse click there opens the row's drawer.
- Its HTML waits in a `<template>` beside the button: template content is not in the row's text, which the list search reads.

## What opens the drawer now?
- The application's name is a button (`.api-open`); the row is no control itself, since it holds two. A click elsewhere on the row focuses the name first, so the focus returns there when the drawer closes. The ring is drawn round the row (`.api-row:has(.api-open:focus-visible)`).
- "Search application" still finds an application by a granted permission's name: `data-find` holds the names.

## Which function gives the levels?
- `api_app_reach($granted, $groups, $money_scopes)` (pure): `areas` (level, money, on, total), `permissions`, `writes`. A row counts once, written or read; a scope no row has any more is left out. A read that moves money marks a write too, as the write holds it.
- The groups and `api_app_permission_money_scopes()` are read once before the loop, never per application. The AI agent tab's agents come in one query too (`ws_agent_app_setup_agents()`).

## On a phone, and in the look?
- The list is a size container: under 42rem a row is a card (name and state, tiles, last use and 24 hours) and the head is gone; before, it scrolled sideways.
- The classes (`.pg-area-tiles`, `.pg-area-tile`, `.pg-area-details`, `.pg-area-legend`) are the block "Look A: area tiles" of `backend.src.css`; the sample is "Area tiles" on Design examples, drawn by the same functions.
