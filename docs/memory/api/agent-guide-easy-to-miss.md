---
name: agent-guide-easy-to-miss
description: The register of features easy to miss: the help line under the File Manager's Upload window and the picker's upload panel, who sees it, the guide's topic "Easy to miss", the count behind the first row
module: easy_to_miss, agent_guide_easy_to_miss
---

## What is the register?
- `pg_easy_to_miss()` (`includes/fn/easy_to_miss.php`): a row is one feature people and browser agents pass by, with the places its line stands, the feature's own test of who sees it, one sentence on what it gives and the guide recipe behind it. Decisions: `workflow/decisions-made-product-477.md`. No table, column, setting or permission.
- First row `translated_picture`: words on a picture belong in the Artifact Canvas as text layers, where the site's translation reaches them.

## Where does a line stand?
- `upload_window`: "Upload Files or Folders" in the File Manager (`view_folders.php`), under the drop area; not in the catalog area, hidden in the backup area.
- `picker_upload`: under the rows of the picker's upload panel, once, after a stored picture: the upload answer's `line` (`ui/picker-upload.md`).
- A place shows the first of its rows whose test says yes: never two lines.

## Who sees it?
- A signed-in user for whom the row's `shown` says yes. `translated_picture`: the site has a target language a picture is drawn in and the user may edit a file in the Artifact Canvas. A site of one language never loads the picture files.
- The link "How it is done" opens the recipe through `agent_guide.php`, only when the panel door lists its topic to the user; a user without it reads the sentence alone.
- `pg_easy_to_miss_listed()` keeps the listed topics in the session for ten minutes, by the account's role and `manage_*` rights, version and modules: `api_schema()` loads about 440 files, and `api_owner_scopes()` loads them too, so neither may run on every load of a screen. Measured 2026-12-31 with a full opcache, File Manager: 56 ms without a line, 197 with the topics worked out each time, 56 with them kept (the first load 205).

## What does the guide's topic say?
- `easy_to_miss`: a section a row the reader sees: the sentence, where the panel shows it, the recipe's topic. No row: one line saying so. `start` names the topic.
- A reader whose guide does not list the recipe's topic gets no recipe line, as it would answer 404 (a User with the edit right on one folder).

## How is a row added?
- A row in `pg_easy_to_miss()`; `shown` calls the feature's own test, never a second list of rights. The line: at most 200 characters, says what the thing gives, orders nobody, in tr, de, es and fr.
- A new place: its id in `pg_easy_to_miss_places()` and `pg_easy_to_miss_line_html('<place>', $user)` on the screen.
- `check_lang.php` does not see `lang($row['line'])`: `tests/easy_to_miss_test.php` checks the four packs.

## Did the line change what an agent does?
- Counted 2026-12-31: twelve fresh readers without tools, given the Upload window's text (four `innerText`, two ARIA an arm) and asked for a cover with the article's title on it on a site that also has German.
- Words kept out of the picture and added in the Artifact Canvas: 0 of 6 without the line, 6 of 6 with it.
- All six without the line also kept the words out: they planned the title as page text over the picture. So the line shows the canvas; it was not seen to stop words in the pixels. The question asked what the file holds and where the title comes from, which may have led both arms there.
