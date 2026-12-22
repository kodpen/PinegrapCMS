---
name: assistant-site-add-hunt
description: Bug hunt of what the Studio Assistant adds to the site (#17612): a second plain page, a folder of a taken name, the kit's folders, addresses from accented titles, notes, place_component in capitals
module: designer_ai_site
---

## When is a page the assistant adds "there already"?
- Only a kit page is matched against the pages the design has open and the site has saved. A plain page (`add_page` standard) and a form are the person's own (`pg_design_ai_site_own()`): each is added, and a taken address moves on at the save. Before, the second plain page or form of a design was taken for the first and silently left out.
- When every page is there already, the answer is empty with the note "The site has these pages already; nothing was added." Before, Apply said it was done and nothing appeared.

## What does a kit page added beside saved ones link to?
- Its settings (sign-in page, page after a password reset) take the ids of the saved kit pages (`pg_design_ai_site_held()`). Before, a forgot-password page added after a sign-in page had empty links.

## Which folders are used?
- One set of kit folders: the root folder that holds the kit's published pages is taken again (`pg_design_ai_site_kit_home()`), also when only one of its three folders is in use. Before, a members page added after a public one made a second set, `site-2`.
- A folder `add_folder` names that the site has: with the same access it is taken and the note says so ("The site has this folder already; nothing was added."); with another access the add is refused and the folder keeps who may open it. Before, an empty private folder was made public. A folder in the Recycle Bin does not count.

## How is an address made from a title?
- `pg_design_ai_site_address()` folds letters through `pg_ascii_file_name()`: "Hôtel" gives `hotel` (before, `h-tel`). A plain page whose title and address leave nothing is refused, asking for an address in Latin letters.

## What is read however the model writes it?
- A form field's `required` goes through `pg_design_ai_flag()`: the text "false" is not required.
- `_pg_dai_place_is()` reads the operation's name in any case, as the operation runner does. Before, `PLACE_COMPONENT` skipped the refusal in a shared component and the "apply it in the Studio" one.

## What was clean?
- Rights (a full designer only, asked again at Apply), a photo that cannot be fetched or whose folder cannot be made (the picture stays, the reason is said), a second Apply of one proposal.
- A folder's clash is said at Apply, not on the card: the card is drawn from the proposal alone.

## Tests?
- `tests/designer_ai_site_add_hunt_test.php`.

Related: docs/memory/designer/assistant-site-add.md, docs/memory/designer/assistant-add-capability.md
