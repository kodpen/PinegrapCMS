---
name: record-write-publish
description: "Publish" in the Preview's record foot bar (RW4 of record-write-on-page, #13730): who sees it, the save before it, the record's own Complete rule it runs, the "Draft" pills
module: record_edit
---

## What is it?
- Board W3 line 5 of `record-write-on-page-drawing.md`: while "Edit content here" is on, a record saved for later (`forms.complete = 0`, as "New post" makes it) shows in the foot bar its title, the "Draft" pill and the green "Publish" after "Discard the changes" and "Save to the record"; the bar's sub-line reads "This record is a draft. Visitors see it after Publish."
- The bar stays for a draft even with no change (`draft()` in `style_designer_recordedit.js`, from the read's `record.complete`).

## Who sees it?
- Whoever gets the switch: `pg_rec_edit_may()`, the rights of Edit Submitted Form. With "Content changes wait for approval" on a role 2 or 3 gets no switch, so no Publish; the server answers `approval` too.

## What does a click do?
- Changes waiting are saved first (`R.pending = publish`, then `save()`); an ask, a conflict or a refusal stops there and Publish is clicked again. A value refused in place disables it.
- Then `api.php` `record_edit_publish` `{item_id}` (`pg_rec_edit_publish()`, under the item's save lock): rights, approval, an item already complete answers `unchanged`.
- The status is written only by `pg_submitted_form_complete()` (`includes/fn/submitted_form_list_edit.php`), the rule of the list's Status and the screen's Convert Complete: every required field filled (else `invalid` 422 with "<Label> is required.", shown red in the bar, nothing written).
- Then `complete = 1` and the modifier, the revision with source `designer`, then `pg_submitted_form_completed_actions()`: the custom form's e-mails and auto campaigns and the open application programme's entry, as the screen sends them.
- Then the log line "submitted form (…) was completed in the Page Design Studio" and `pg_tr_records_saved()`.
- `published`: the answer's record (complete now) takes the pill and the button away, the note line "<title> is published." and the Preview drawn again. `approval`, `missing`, `denied`: the switch leaves, as after a save.

## Where does the "Draft" pill go?
- The bar's at once. The Content tab's row when the tab is read again (the Pages window opened anew).
- A complete record that the record page's view filters still hide is not a draft here: the bar shows no pill, the Content tab still counts it not live (`record-write-content-tab.md`).

## What else did RW4 change?
- `record_edit.php` actions dirty the page cache (`pg_page_cache_panel_dirties()`): before, a record corrected in place left a cached page as it was.

## Which test guards it?
- `tests/record_edit_test.php` (`complete` in the read, the action, the order, the page cache), `tests/record_edit_preview_test.php` (`test_record_edit_preview_publish`), `tests/submitted_form_list_edit_test.php` (`test_submitted_form_complete_is_shared`).

Related: docs/memory/designer/record-edit-in-place-preview.md, docs/memory/designer/record-write-new-post.md, docs/memory/ui/list-table-quick-edit-submitted-forms.md
