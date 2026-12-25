---
name: studio-assistant-permission
description: An assistant whose application lacks Page design: the picker's line and "Give the permission", the settings rows' warning, who may give it, the Site Log line (SA7b)
module: designer_ai_permission
---

## What is the rule?
- `workflow/decisions-made-product-207.md`: a place that holds an assistant back for a permission its application lacks says so in words, names it by its Application Access label, and offers "Give the permission" to a person who may give it; a confirm names the application; never given without a yes.

## Which functions hold it?
- `includes/fn/designer_ai_permission.php`: `pg_design_ai_scopes()` (design:read, design:write), `pg_design_ai_lacking($scopes)`, `pg_design_ai_lacking_labels($lacking, api_scope_groups())` ("Page design"), `pg_design_ai_may_give($giver_role, $owner_role)`, `pg_design_ai_scopes_given($stored)`, `pg_design_ai_permission($agent, $user)`, `pg_design_ai_give($user, $agent)`.
- They are Page design's wrappers over the one giver, `includes/fn/assistant_permission.php` (`workspace/assistant-permission-card.md`). Test: `tests/designer_ai_permission_test.php`.

## Who may give it?
- Roles 0 and 1 only (only they may hand `design:*` to an application, `api_owner_scopes()`), and never on an application whose owner outranks them (Application Access's `api_app_row_locked()`). So a Designer facing an administrator's application reads "An administrator gives this permission in Application Access."

## What does giving write?
- `api_apps.scopes`: Page design on Write (the write alone, as Application Access stores it), the rest kept; `pg_audit_record()`; the Site Log line "API application (…) was given the permission Page design · Read and write for Claude.".

## Where is it offered?
- The Studio's picker: a pressable row with "Its application cannot change pages yet" under the name; with no assistant ready the tab's note names each one's reason and "Open Assistants and agents" opens that assistant's row (`settingsUrls`). `pg_design_ai_agents()` adds `lacking`, `app_name`, `may_give` to a not ready row; the editor's door `ai_give` (token checked by `includes/panel/designer.php`).
- Site Settings › Assistants and agents, Claude's and Pinegrap AI's rows: the warning line and the button `ws_claude_design_give` / `ws_ai_design_give`, handled in `includes/settings/workspace_assistants.save.php` before the administrator-only buttons.
