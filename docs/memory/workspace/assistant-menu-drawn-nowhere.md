---
name: assistant-menu-drawn-nowhere
description: Whether a classic menu is drawn on any page (pg_menu_use()), what an assistant is told of one that is not, the shared component whose link holds the asked word, when a card for its item is refused
module: menu_use
---

## Is a menu drawn, and which function says so?
- `pg_menu_use($menus)` in `includes/fn/menu_use.php` is the one answer: menu id => drawn or not. It is loaded where it is asked, never by `functions.php`.
- A menu is placed by its name: a `<menu>` or `<menu_sequence>` tag, a menu region of a designer tree, a Menu or Menu sequence widget, or a placement of one that names another menu.
- The holder must be in use: a page outside the Recycle Bin, a design a page without a body of its own is drawn with (its folder's too), a common or designer region or a shared component one of those places, at any depth, or a pop-up's component.
- A doubt counts as drawn: "drawn on no page" is only said when no holder was found.

## What went wrong before? (#22232)
- On a site made in the Page Design Studio the header is a shared component. Asked to change a word of the top menu, the assistant changed the classic menu no page draws: the card changed nothing and the answer said done.

## What is an assistant told, and where?
- `includes/workspace/ai_menu_use.php`, loaded only where menus are read or changed. Nothing is in the fixed texts (system text, propose_change), which are full: it stands in the answers of `search_records` / `get_record` (menu_item) and `read_site` (menus).
- A row of such a menu carries `menu_drawn: "on no page"`; `menus_note` says what it means, `seen_header` names at most 3 shared components with `drawn_on_pages`, the matching `link_texts` and `edit_url`.
- A word no menu item holds is looked for in the components' links too. An answer about drawn menus alone does not change.
- A person who may not open the component gets `who_can_edit` and no address (`pg_designer_component_editable()`).

## When is no card made?
- `ws_ai_menu_use_refusal()`, asked in `ws_ai_propose_refusal()` (single changes and chains; a bulk change does not reach menu items): the menu is drawn nowhere and the person did not name it in this request or an earlier line of theirs.
- Named: the name as written (site-menu), the name beside the word menu, or menu and its number. A name made only of general words ("top menu") counts only when written exactly or in quotation marks.
- A waiting card of such a menu says "No page draws this menu.", from whichever assistant it came.

## Can the panel's assistant change the shared component?
- No. Its page job changes one page; a component's screen is Page Design Studio. The answer sends the person there.

## Why does the Menus screen not show it?
- Asking reads the designs of all pages: about 10 queries, and 1.2-1.6 s on 5,000 pages of 40 KB each (12-16 ms on 180 pages). The list would pay that at every opening, so it says nothing.
