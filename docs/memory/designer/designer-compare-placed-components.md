---
name: designer-compare-placed-components
description: Compare and a component placed on the page (#22332): an unsaved change inside a widget, a shared header or footer is listed and drawn; which side takes which tree
module: designer
---

## What does Compare do with a component placed on the page?
- A page's tree holds only the `shared_ref`; what it shows is the component's own tree in the editor's cache (`shared-component-editor-cache.md`). The Publish sheet marks a page "Changed" when a component it places, nested ones included, is changed and not saved, so the window reads those trees too.
- Symptom fixed (#22332): an event widget changed on the canvas, the sheet said "Changed" and offered "Compare", and the window said "Nothing has changed" over one picture. A shared header or footer took the same road.

## Which side takes which tree?
- "Draft" and a proposal's side: the tree the editor holds. The page on the site and a revision: what the row holds, the component's snapshot.
- Only a component placed on both sides is read; one placed on one side only is the page's own row ("Component added: Header").

## How is a change in it listed?
- As the page's own changes, one row each, its place the component: "Heading text changed", in "Component: Upcoming events". The change carries `component`, the component's id.
- A changed component whose stored tree the window does not have is one row, "Upcoming events has changes".
- An element id that the page or another component uses too outlines nothing in the pictures: the row stays.

## When does the window say that nothing shows?
- When the page or a component on it is marked changed and no difference shows on the site (a page setting, a name, a note, a lock): "Nothing that shows on the page has changed." with what may have. "Nothing has changed" stands only where the Publish sheet does not say "Changed".
