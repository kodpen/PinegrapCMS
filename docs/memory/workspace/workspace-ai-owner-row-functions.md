---
name: workspace-ai-owner-row-functions
description: A Site API read narrowed by the calling application's owner has a _for row function taking the owner; Pinegrap AI runs it with the asker, never a made-up application (PP3c)
---

## How does Pinegrap AI read a route narrowed by the application's owner? (PP3c #17339)
- A handler that reads `api_current_app()['owner']` or `erp_api_owner()` is split: the handler passes its application's owner to its row function, named the handler with `_for` (`api_forms_list_for($owner, $params)`, `erp_api_quote_templates_list_for()`), which holds the body.
- read_module and read_report run the row function with `api_load_owner()` of the asker (`ws_report_ai_route_for()` in `report_ai.php`); a handler without one runs as it is. A panel request is never given an application.
- Shared helpers take the owner too: `api_form_submission_owned($form, $submission, $owner)`, `api_campaign_load_or_fail($id, $owner)`, `api_campaign_profile_load_or_fail()`, `api_volunteer_programmes_seen($owner, $programme)`, `api_application_program_reached($id, $owner)`.

## Which handlers have one?
- Forms: `api_forms_list`, `api_forms_get`, `api_form_fields`, `api_form_submissions`, `api_form_submission_get`, `api_form_submission_replies`, `api_form_submission_revisions`, `api_form_submission_revision_get`, `api_form_record_view`, `api_application_programs_list`, `api_application_program_entries`.
- Campaigns: `api_campaigns_list`, `_get`, `_recipients`, `_sms_list`, `api_campaign_profiles_list`, `_get`. Volunteers: `api_volunteer_programmes`, `_shifts`, `_hours`.
- ERP: `erp_api_quote_templates_list`, `_get`, `erp_api_dashboard`, `erp_api_reports_cash_forecast`. The cash flow keeps `ws_report_ai_cash_flow()`.

## What does a new owner-narrowed read route do?
- Put the body in `<handler>_for($owner, $params)` and let the handler pass `api_current_app()['owner']`; read the owner only from the parameter. Then read_module or read_report reads it with no special case.

Related: workspace-ai-read-module.md, workspace-ai-read-report.md, api/api-user-role-rows.md
