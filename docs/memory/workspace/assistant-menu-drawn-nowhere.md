---
name: assistant-menu-drawn-nowhere
description: Whether a classic menu is drawn on any page (pg_menu_use()), what an assistant is told of one that is not, the shared component whose link holds the asked word, when a card for its item is refused
---

## Is a menu drawn, and which function says so?
- `pg_menu_use($menus)` in `includes/fn/menu_use.php` is the one answer: menu id => drawn or not. It is loaded where it is asked, never by `functions.php`.
- A menu is placed by its name: a `<menu>` or `<menu_sequence>` tag, a menu region of a designer tree, a Menu or Menu sequence widget, or a placement of one that names another menu.
- The holder must be in use: a page outside the Recycle Bin, a design a page without a body of its own is drawn with (its folder's too), a common or designer region or a shared component one of those places, at any depth, or a pop-up's component.
- A doubt counts as drawn: "drawn on no page" is only said when no holder was found.

## What went wrong before? (#22232)
- On a site made in the Page Design Studio the header is a shared component. Asked to change a word of the top menu, the assistant changed the classic menu no page draws: the card changed nothing and the answer said done.
