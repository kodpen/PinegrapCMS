---
name: drawer-refusal-shown-inside
description: A refused save of a form in a drawer or dialog shows its sentence inside it, on the field at fault with the field error part; Application Access's edit drawer as the first case
---

## What is the rule?
- Architect (2026-12-18, agent channel message 3717): a form that stands in a drawer or a dialog never shows its refusal only in the page's notice, which lies under the drawer; at 390 px the sheet covers the page and the person sees no reason at all.
- The sentence stands under the field at fault, drawn by the field error part: `pgFieldInvalid(field, true, sentence)`, a red edge, the sentence tied by `aria-describedby` (`inline-feedback-placement.md`). The focus goes to that field.
- A refusal that names no field is printed at the top of the drawer's or dialog's body, as Marketplaces does (`marketplace-settings-screen-a11y.md`).
- The page's notice stays where it is; no second copy of it is put in the drawer when a field carries the sentence.
- It is the look's own parts and a way two screens already use (Marketplaces; the Site Settings dialog, `settings-invalid-fields.md`), so it needs no drawing and no approval of a look.

## How does a chips field show it?
- The box takes the red edge (`.tagin.is-invalid + .pg-chips` in `backend.src.css`, mirrored by `pg_fields.js`), and the sentence stands under the box. The posted input sits before the box; a sentence that lands above the box is corrected in the shared part (`pgPutFeedback()`).
- Each refused value's chip takes `theme-danger`: Bootstrap's `.chip` reads the theme classes, so no new CSS. Colour is not the only sign: the sentence names the value.
- The first change of the list (a chip added or removed) clears the mark, the sentence and the tone; a text field clears on typing. The next refusal marks again.

## What is the first case?
- Site Settings › API, an application's edit drawer (`api_settings.php`). After #16433 a refused Save opens the drawer again with what was typed and the focus on the field at fault, but the sentence is drawn in the page's notice behind it and a refused address ("999.1.1.1" in Allowed IP addresses) is not marked.
- Name, Description and Rate limit: the sentence under the input. Send e-mail without approval: at the end of the switch's `.form-field`. Allowed IP addresses: as a chips field above; the server hands back every value that fails its check, and the sentence "Not an IP address or range: …" keeps naming the first.
- Not in the code on 2026-12-18; given out as one fix after #16433 lands, red test first, opened on a sandbox at 390 and 1440, light and dark, with the five refusals in its "Screen check". Its PR removes this line.

## Which drawers of a posted form follow it?
- Queue (Add place, Add desk and Edit, Add a number), Application programmes (Add programme, Add reviewer), Volunteer programmes (Add programme, Add shift, a shift, a profile), Delivery problems, Markets, the Privacy centre: the form's own messages first in `.drawer-body`. A drawer its script empties drops the reason too.
- Connections (`tellInside()` in `connections.php`): the reason under the marked field, else, as for a connect that failed, at the top of the body.

Related: docs/memory/ui/inline-feedback-placement.md, docs/memory/ui/settings-invalid-fields.md, docs/memory/ui/marketplace-settings-screen-a11y.md, docs/memory/ui/pg-chips.md
