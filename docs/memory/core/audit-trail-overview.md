---
name: audit-trail-overview
description: The audit trail (audit_log) as a whole: what it holds, which file has the writers, the screen, the stored values, which memory file answers what
---

## What is it?
- `audit_log`: one line per saved change of a record: who (person, application, job, visitor), when, which record, the changed fields before and after. Written by `includes/fn/audit.php`, read by `includes/fn/audit_view.php`, shown on `view_audit_log.php` and by `GET /audit-log`.
- It is not the Site Log (`log_activity()`, sentences) and not a page's or record's revisions.

## Which file answers what?
- Which save writes a line and how: `audit-trail-writers.md`; product groups, attributes, events, folders, menus, short links, copies: `audit-trail-catalogue.md`; contacts: `audit-trail-contacts.md`; the Workspace and its jobs: `audit-trail-workspace.md`; the Recycle Bin's purge: `audit-trail-recycle-bin.md`.
- When a field counts as changed: `audit-trail-diff.md`; a file's content: `audit-trail-file-content.md`.
- What is left out, masked or cut: `audit-trail-stored-values.md`; the name of a settings category: `audit-trail-settings-name.md`.
- The screen, its filters and export: `audit-trail-screen.md`.

Related: docs/memory/core/consent-log-and-audit-trail.md
