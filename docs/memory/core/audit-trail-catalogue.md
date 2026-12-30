---
name: audit-trail-catalogue
description: Which saves of product groups, product attributes, calendar events, folders, menus, menu items, short links and the design API's pages write audit_log lines, moves and bin, and which have none
---

## What leaves a line (2026.11.0)?
- Product groups, product attributes, calendar events, folders, menus, menu items and short links: created, changed, binned, restored or deleted from their panel screens, the file manager, the API and the Workspace (`ws_change_write()`). Before, none did. Who wrote a text of theirs is read from the trail.
- A product attribute is compared with its options' labels (`options`), as its screen saves them together; an option added from the product screen or by a variant set is an `update` of its attribute.
- The design API (`includes/api/resources/design.php`): a page it creates, `page_text` where it replaces the words of one (the words themselves stay in the page's revisions), and the publish and unpublish times.
- Moves, bin and restore: a group or a folder moved to another parent is an `update`; into the bin `recycle`, out of it `restore`, for good `delete`. A group binned with the groups under it has a line for each. A folder moved out of the bin by hand is a `restore` too.
- A menu put in another order has one `menu` line with `order` (`pg_audit_menu_order()`: `4 Home`, `4 > 6 News` for an item under another), not a line for each item. An order that did not change writes nothing.
- Switching a group on or off writes a line for each group whose switch really changed (`update_product_group_status()`; a caller that records the group itself passes `'audited' => true`). A save of `enabled` with other fields is one line for that group, from the panel, the Workspace and the API; before, `PATCH /product-groups/{id}` left two.

## How do an event's calendars stand in its line?
- As one field, `calendars`: a list of `<id> <name>` (`pg_audit_event_calendars()`, read by `pg_audit_fetch_many()`), so a new event, a change and a deleted one name them from the panel, the API and the Workspace. Before, the line held the event's own row alone: a change of the calendars left none, from the event screen either.
- A writer records the event after its rows in `calendar_events_calendars_xref`, and reads it before them.

## What of a copy?
- A copy has its own `create` line and then an `update` that holds `copied_from` alone (`pg_audit_copied()`): products, product groups, pages (each through `pg_audit_record('create', …)` first), calendar events, folders, menus with their items, short links.
- A page copied in the designer gets it from the save that makes it, which the new tab tells `copied_from`, a deleted original too, with `designer_tab` beside it. A draft that goes live on another page (a release bundle, an experiment's winner) leaves that `update` on the live page (`pg_page_copy_onto_live()`).

## Why does a save that changed nothing write a line on a calendar event?
- `pg_audit_words_saved()`, called by `edit_calendar_event.php` alone: where no line of the trail holds the event's description yet, a person's save writes one with it. An event older than its trail becomes the site's word that way. The next unchanged save writes nothing.

## Which writes leave no line on purpose?
- Short links the software writes itself (address changes, booking, meeting and guest links), and one that goes together with its page, product or group.
- Folders Import My Site makes, folders, groups and attributes of an installer sample, or as a system folder. The bin's own renaming of a folder, and `folder_level` of the folders under a moved one.

## What does a new kind need?
- An entry in `pg_audit_tables()`, its name in `pg_audit_view_labels()`, a line at every writer (panel, file manager, API), and its target in `ws_change_audit_target()`.

Tests: `tests/audit_catalogue_tables_test.php`, `tests/workspace_audit_test.php`.
