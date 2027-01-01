<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - what the feature adds to the external API.
 *
 * Merged into the API's own lists by includes/api/modules.php while the
 * translation tables exist: the site's languages, the texts of its pages with
 * their translations, a bulk write and a state change for a translation tool,
 * reading the pages again, the glossary, and the job queue Claude's routine
 * works through (includes/translate/claude.php). Nothing under includes/api/
 * is edited to add a translation endpoint.
 *
 * The job endpoints answer the application Claude works through alone; the
 * rest any application whose owner may run the Translations screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Texts handed to a job's run in one answer, and taken back in one call. */
define('PG_TR_API_JOB_BATCH', 100);

/**
 * The permission row on the Application Access screen.
 *
 * @return array
 */
function translate_scope_groups()
{
    return array(
        'translations' => array(
            'label'       => lang('Translations'),
            'description' => lang('The site\'s languages, the texts of its pages and their translations'),
            'icon'        => 'bi-translate',
            'read'        => 'translations:read',
            'write'       => 'translations:write',
        ),
    );
}

/**
 * Which scopes an application owner may delegate: both to an administrator
 * or a manager, who may run the Translations screen; none to anyone else.
 *
 * @param array $owner
 * @return array
 */
function translate_owner_scopes($owner)
{
    $role = (int) ($owner['role'] ?? 9);

    return ($role <= 2) ? array('translations:read', 'translations:write') : array();
}

/**
 * The events an application may subscribe to: the end of an update, from
 * whichever move closed it (pg_tr_job_announce_finished()).
 *
 * @return array
 */
function translate_webhook_events()
{
    return array(
        'translation.update_finished' => 'A translation update ended: done, failed or cancelled. Carries the scope, the engine and the counts; fallback_update_id names the update opened for its failed texts on the fallback engine',
    );
}

/**
 * The scope that may read each event's data.
 *
 * @return array
 */
function translate_webhook_event_scopes()
{
    return array(
        'translation.update_finished' => 'translations:read',
    );
}

/**
 * The objects the endpoints answer with.
 *
 * @return array
 */
function translate_openapi_objects()
{
    return array(
        'TranslationLanguage'    => 'translate_api_language_schema',
        'TranslationString'      => 'translate_api_string_schema',
        'TranslationPage'        => 'translate_api_page_schema',
        'TranslationWriteResult' => 'translate_api_write_result_schema',
        'TranslationRefreshResult' => 'translate_api_refresh_result_schema',
        'TranslationStatusResult'  => 'translate_api_status_result_schema',
        'TranslationGlossaryTerm'  => 'translate_api_glossary_schema',
        'TranslationUpdate'        => 'translate_api_update_schema',
        'TranslationUpdateDetail'  => 'translate_api_update_detail_schema',
        'TranslationUpdateStart'   => 'translate_api_update_start_schema',
        'TranslationJob'         => 'translate_api_job_schema',
        'TranslationJobItems'    => 'translate_api_job_items_schema',
        'TranslationJobResults'  => 'translate_api_job_results_schema',
    );
}

/**
 * The route rows.
 *
 * The job routes, whose handlers call translate_api_claude_guard(), carry
 * 'mcp' => false: they answer the key of Claude's application alone, never
 * an OAuth connection, and the routine calls them over REST, so as MCP tools
 * they would refuse every client.
 *
 * @return array
 */
function translate_api_routes()
{
    return array(

        array(
            'id'          => 'translations.languages.list',
            'method'      => 'GET',
            'path'        => '/translations/languages',
            'scope'       => 'translations:read',
            'handler'     => 'translate_api_languages_list',
            'returns'     => array('list' => 'TranslationLanguage'),
            'summary'     => 'The site\'s languages',
            'description' => 'The source language the pages are written in, then every target language in display order, each with the address its pages are served under and how far its translation has come: total texts, translated, reviewed, pending. The texts of form records are counted with forms:read only.',
            'params'      => array(),
        ),

        array(
            'id'          => 'translations.strings.list',
            'method'      => 'GET',
            'path'        => '/translations/strings',
            'scope'       => 'translations:read',
            'handler'     => 'translate_api_strings_list',
            'returns'     => array('list' => 'TranslationString'),
            'summary'     => 'The texts and their translations',
            'description' => 'Every text drawn on the site\'s pages, with its translation into the language asked for. The hash is what POST /translations is keyed on; a text that changes gets a new hash, so an old translation is never written over a new wording. The list holds what the pages said when they were last read; POST /translations/refresh reads them again. A text form records use is listed for that use only to an application that may read the form\'s submissions as well (forms:read). Page with next_cursor.',
            'details'     => 'Each text says where it is used first - the page, component, product or form, the kind of field, the texts before and after it - and, when its wording changed, the old wording with its translation.',
            'params'      => array(
                array('name' => 'language', 'in' => 'query', 'type' => 'string', 'max_length' => 16, 'required' => true, 'description' => 'A target language code, from GET /translations/languages.'),
                array('name' => 'status', 'in' => 'query', 'type' => 'enum', 'values' => array('all', 'pending', 'machine', 'reviewed', 'suspicious'), 'default' => 'all', 'description' => 'pending has no translation yet, machine was translated by an engine and not reviewed, reviewed was checked by a person, suspicious was flagged by the check.'),
                array('name' => 'page_id', 'in' => 'query', 'type' => 'int', 'min' => 1, 'description' => 'Only the texts of this page, its title and description included.'),
                array('name' => 'group', 'in' => 'query', 'type' => 'enum', 'values' => array('catalog', 'services', 'events', 'shipping', 'lists', 'mails', 'forms', 'gallery', 'pictures', 'ui'), 'description' => 'Only the products and product groups (catalog), the bookable services (services), the calendar events (events), the shipping methods (shipping), the mailing lists (lists), the automatic e-mails about an order (mails), the forms (forms), the albums and photos of the photo galleries (gallery), the texts of pictures a page in another language has shown (pictures, the screen\'s Images) or the cookie window (ui), which the whole site leaves out.'),
                array('name' => 'search', 'in' => 'query', 'type' => 'string', 'max_length' => 100, 'description' => 'Looks in the source text and the translation.'),
                array('name' => 'cursor', 'in' => 'query', 'type' => 'string', 'max_length' => 200),
                array('name' => 'limit', 'in' => 'query', 'type' => 'int', 'min' => 1, 'max' => 200, 'default' => 100),
            ),
        ),

        array(
            'id'          => 'translations.pages.get',
            'method'      => 'GET',
            'path'        => '/translations/pages/{id}',
            'scope'       => 'translations:read',
            'handler'     => 'translate_api_pages_get',
            'returns'     => 'TranslationPage',
            'summary'     => 'How far a page is translated',
            'description' => 'One page: its name and address, and for every target language the address it is served under there, how many of its texts are translated and reviewed, and whether search engines are let in under that language\'s index policy. The texts themselves are read with GET /translations/strings?page_id=. A page in the Recycle Bin is 404, as on the Translations screen, though GET /pages lists it with recycled true.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id'          => 'translations.write',
            'method'      => 'POST',
            'path'        => '/translations',
            'scope'       => 'translations:write',
            'handler'     => 'translate_api_write',
            'dry_run'     => true,
            'returns'     => 'TranslationWriteResult',
            'summary'     => 'Write translations',
            'description' => 'Writes translations for one language in bulk, keyed on the hash from GET /translations/strings - the way a translation tool hands finished work back. A translation is refused when it drops a tag or a token of its text (rejected names the hash and the reason); a hash GET /translations/strings does not give this application is stale and skipped; an empty text is skipped. What is written is reviewed unless status says machine, and shows on the pages at once. A reviewed translation is kept unless overwrite is true. A dry run answers the same counts, writing none.',
            'params'      => array(
                array('name' => 'language', 'in' => 'body', 'type' => 'string', 'max_length' => 16, 'required' => true, 'description' => 'A target language code.'),
                array('name' => 'items', 'in' => 'body', 'type' => 'list', 'of' => array('hash' => 'string', 'text' => 'string'), 'max_items' => 200, 'required' => true, 'description' => 'Objects of {hash, text}.'),
                array('name' => 'status', 'in' => 'body', 'type' => 'enum', 'values' => array('reviewed', 'machine'), 'default' => 'reviewed'),
                array('name' => 'overwrite', 'in' => 'body', 'type' => 'bool', 'description' => 'Write over a reviewed translation too. Default false.'),
            ),
        ),

        array(
            'id'          => 'translations.refresh',
            'method'      => 'POST',
            'path'        => '/translations/refresh',
            'scope'       => 'translations:write',
            'handler'     => 'translate_api_refresh',
            'dry_run'     => true,
            'returns'     => 'TranslationRefreshResult',
            'summary'     => 'Read the texts off the pages again',
            'description' => 'Reads the texts off the pages again, so GET /translations/strings holds the wording they have now: call it after the pages changed and before reading what is pending. A changed text gets a new hash and the old one becomes stale. Neither page_id nor group reads the whole site, which takes longer. Nothing is sent to an engine. pending says, for every target language, how many texts of the scope have no translation yet; the texts of form records are counted with forms:read only. A dry run checks the scope and reads nothing.',
            'details'     => 'The texts GET /translations/strings lists are the ones read off the site the last time its pages were gone through: by "Update translations" on the Translations screen, by translate-on-save, or by this endpoint.',
            'params'      => array(
                array('name' => 'page_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'Only this page, with its title, description and the components and menus it uses.'),
                array('name' => 'group', 'in' => 'body', 'type' => 'enum', 'values' => array('catalog', 'services', 'events', 'shipping', 'lists', 'mails', 'forms', 'gallery'), 'description' => 'Only the products and product groups (catalog), the bookable services (services), the calendar events (events), the shipping methods (shipping), the mailing lists (lists), the automatic e-mails about an order (mails), the forms (forms) or the albums and photos of the photo galleries (gallery).'),
            ),
        ),

        array(
            'id'          => 'translations.status',
            'method'      => 'POST',
            'path'        => '/translations/status',
            'scope'       => 'translations:write',
            'handler'     => 'translate_api_status',
            'dry_run'     => true,
            'returns'     => 'TranslationStatusResult',
            'summary'     => 'Review translations, or take them back',
            'description' => 'Changes the state of translations without sending their text, keyed on the hash from GET /translations/strings. A hash with no translation is unchanged; one GET /translations/strings does not give this application is stale. all: true with status reviewed marks every machine translation of the language as reviewed - page_id or group narrows it - and leaves out the suspicious ones and, without forms:read, the texts of form records. A dry run answers how many would change and changes none.',
            'details'     => 'all: true with status reviewed is what Approve all on the Translations screen does.',
            'params'      => array(
                array('name' => 'language', 'in' => 'body', 'type' => 'string', 'max_length' => 16, 'required' => true, 'description' => 'A target language code.'),
                array('name' => 'status', 'in' => 'body', 'type' => 'enum', 'values' => array('reviewed', 'machine', 'pending'), 'required' => true, 'description' => 'reviewed marks a translation as checked by a person; machine sends it back to unreviewed; pending takes the translation away, so the source text shows on the pages again and the text waits to be translated.'),
                array('name' => 'hashes', 'in' => 'body', 'type' => 'list', 'of' => 'string', 'max_items' => 200, 'description' => 'The texts to change. Left out with all.'),
                array('name' => 'all', 'in' => 'body', 'type' => 'bool', 'description' => 'Every machine translation of the language; with status reviewed only.'),
                array('name' => 'page_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'With all: only the texts of this page.'),
                array('name' => 'group', 'in' => 'body', 'type' => 'enum', 'values' => array('catalog', 'services', 'events', 'shipping', 'lists', 'mails', 'forms', 'gallery'), 'description' => 'With all: only the catalogue, the bookable services, the calendar events, the shipping methods, the mailing lists, the automatic e-mails about an order, the forms or the photo galleries.'),
            ),
        ),

        array(
            'id'          => 'translations.glossary.list',
            'method'      => 'GET',
            'path'        => '/translations/glossary',
            'scope'       => 'translations:read',
            'handler'     => 'translate_api_glossary_list',
            'returns'     => array('list' => 'TranslationGlossaryTerm'),
            'summary'     => 'The glossary',
            'description' => 'The terms the engines are told to keep as written or to translate one way. With language, the terms of that language and the ones kept in every language - what an engine translating into it is given; without it, every term. A term whose language is empty holds for every language. Longer terms come first, because they are matched first.',
            'params'      => array(
                array('name' => 'language', 'in' => 'query', 'type' => 'string', 'max_length' => 16, 'description' => 'A target language code.'),
            ),
        ),

        array(
            'id'          => 'translations.glossary.save',
            'method'      => 'POST',
            'path'        => '/translations/glossary',
            'scope'       => 'translations:write',
            'handler'     => 'translate_api_glossary_save',
            'dry_run'     => true,
            'returns'     => 'TranslationGlossaryTerm',
            'summary'     => 'Add or change a glossary term',
            'description' => 'With id, changes that term. Without it, the term with the same wording in the same language is changed when there is one and a new term is added otherwise, so a repeated call does not leave two behind. A kept term (keep true) stays as written in every translation and may hold for every language; a translated term needs translation and belongs to one language. It applies to the texts sent to an engine from then on. A dry run makes every check and says whether a term would be added or changed.',
            'details'     => '409 duplicate_term: the term is already in the glossary in another capitalisation, or for every language beside one language; the message names its id.',
            'params'      => array(
                array('name' => 'id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'The term to change.'),
                array('name' => 'language', 'in' => 'body', 'type' => 'string', 'max_length' => 16, 'description' => 'A target language code. Not needed with all_languages.'),
                array('name' => 'term', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'required' => true),
                array('name' => 'translation', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => 'Required unless keep is true; a kept term has none.'),
                array('name' => 'keep', 'in' => 'body', 'type' => 'bool', 'description' => 'Keep the term exactly as written.'),
                array('name' => 'all_languages', 'in' => 'body', 'type' => 'bool', 'description' => 'For a kept term: it holds for every language. Ignored for a translated term.'),
                array('name' => 'case_sensitive', 'in' => 'body', 'type' => 'bool', 'description' => 'Match the term only in this capitalisation.'),
                array('name' => 'note', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => 'A note for the translator.'),
            ),
        ),

        array(
            'id'          => 'translations.glossary.delete',
            'method'      => 'DELETE',
            'path'        => '/translations/glossary/{id}',
            'scope'       => 'translations:write',
            'handler'     => 'translate_api_glossary_delete',
            'dry_run'     => true,
            'returns'     => array('id' => 'integer', 'deleted' => 'boolean'),
            'summary'     => 'Remove a glossary term',
            'description' => 'Removes the term, as Remove on the Glossary tab of the Translations screen does. Texts already translated keep their wording; the texts sent to an engine from then on are no longer given the term. A dry run finds the term and removes nothing.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id'          => 'translations.glossary.delete_post',
            'method'      => 'POST',
            'path'        => '/translations/glossary/{id}/delete',
            'scope'       => 'translations:write',
            'handler'     => 'translate_api_glossary_delete',
            'dry_run'     => true,
            'returns'     => array('id' => 'integer', 'deleted' => 'boolean'),
            'summary'     => 'Remove a glossary term, addressed as a POST',
            'description' => 'The same removal as DELETE /translations/glossary/{id}, for clients and servers that cannot send DELETE.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id'          => 'translations.updates.list',
            'method'      => 'GET',
            'path'        => '/translations/updates',
            'scope'       => 'translations:read',
            'handler'     => 'translate_api_updates_list',
            'returns'     => array('list' => 'TranslationUpdate'),
            'summary'     => 'The updates of a language',
            'description' => 'The updates of one target language, newest first, as the Activity tab of the Translations screen lists them: each with its scope, engine, status, how many texts it holds and how many were translated or failed. status running keeps the open ones, failed the ones that failed or left failed texts. Without forms:read the texts of form records are not counted, and an update of nothing else is not listed. Page with next_cursor.',
            'details'     => 'An update is opened by "Translate pending" or "Translate again" on the Translations screen, by translate-on-save, by POST /translations/updates, or by itself for the texts an update failed on when the language has a fallback engine. Its status is queued, sent or running while open, then done, failed or cancelled; the event translation.update_finished announces the end.',
            'params'      => array(
                array('name' => 'language', 'in' => 'query', 'type' => 'string', 'max_length' => 16, 'required' => true, 'description' => 'A target language code, from GET /translations/languages.'),
                array('name' => 'status', 'in' => 'query', 'type' => 'enum', 'values' => array('all', 'running', 'failed'), 'default' => 'all'),
                array('name' => 'cursor', 'in' => 'query', 'type' => 'string', 'max_length' => 200),
                array('name' => 'limit', 'in' => 'query', 'type' => 'int', 'min' => 1, 'max' => 100, 'default' => 20),
            ),
        ),

        array(
            'id'          => 'translations.updates.get',
            'method'      => 'GET',
            'path'        => '/translations/updates/{id}',
            'scope'       => 'translations:read',
            'handler'     => 'translate_api_updates_get',
            'returns'     => 'TranslationUpdateDetail',
            'summary'     => 'An update and its failed texts',
            'description' => 'One update with the texts it failed on, up to 200, each with its hash, the start of its source text and the reason the engine gave (empty when it gave none), and how many it skipped - what the update\'s drawer on the Activity tab shows. A failed text still pending is sent again with POST /translations/updates for its scope. Without forms:read the texts of form records are left out, and an update of nothing else is 404.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id'          => 'translations.updates.start',
            'method'      => 'POST',
            'path'        => '/translations/updates',
            'scope'       => 'translations:write',
            'handler'     => 'translate_api_updates_start',
            'dry_run'     => true,
            'returns'     => 'TranslationUpdateStart',
            'summary'     => 'Translate what is pending',
            'description' => 'Reads the scope\'s texts off the pages again and sends the pending ones of the language to its engine, as "Translate pending" does. update is null when nothing is pending. Without forms:read the texts of form records are not sent. 409: translated_by_hand, engine_in_browser (runs only on the Translations screen), engine_not_ready, update_running (one of the scope is open; its id is in the message). A dry run makes every check, reads nothing again and counts what is pending now.',
            'details'     => 'Neither page_id nor group sends the whole site, the cookie window left out. A server engine\'s update is worked by the scheduled translation job; Claude\'s waits for its routine. Follow it with GET /translations/updates/{id} or the event translation.update_finished. The engine is the one set for the language under "Automation" on the Translations screen.',
            'params'      => array(
                array('name' => 'language', 'in' => 'body', 'type' => 'string', 'max_length' => 16, 'required' => true, 'description' => 'A target language code.'),
                array('name' => 'page_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'Only this page, with its title, description and the components and menus it uses.'),
                array('name' => 'group', 'in' => 'body', 'type' => 'enum', 'values' => array('catalog', 'services', 'events', 'shipping', 'lists', 'mails', 'forms', 'gallery', 'pictures', 'ui'), 'description' => 'Only the catalogue, the bookable services (services), the calendar events (events), the shipping methods (shipping), the mailing lists (lists), the automatic e-mails about an order (mails), the forms, the albums and photos of the photo galleries (gallery), the pictures\' texts (Images) or the cookie window (ui).'),
            ),
        ),

        array(
            'id'          => 'translations.jobs.list',
            'method'      => 'GET',
            'path'        => '/translations/jobs',
            'scope'       => 'translations:read',
            'handler'     => 'translate_api_jobs_list',
            'mcp'         => false,
            'returns'     => array('list' => 'TranslationJob'),
            'summary'     => 'The translation jobs waiting for Claude',
            'description' => 'For the application chosen for Claude under Site Settings › Assistants and agents only (and, to try it, an administrator\'s API Documentation screen). status open (the default) is what is waiting to be claimed, oldest first; all is every state, latest first; 50 a page. Each job names its source and target language and how many texts it holds.',
            'params'      => array(
                array('name' => 'status', 'in' => 'query', 'type' => 'enum', 'values' => array('open', 'running', 'done', 'failed', 'cancelled', 'all'), 'default' => 'open'),
                array('name' => 'cursor', 'in' => 'query', 'type' => 'string', 'max_length' => 200, 'description' => 'next_cursor from the previous page, with the same status.'),
            ),
        ),

        array(
            'id'          => 'translations.jobs.claim',
            'method'      => 'POST',
            'path'        => '/translations/jobs/{id}/claim',
            'scope'       => 'translations:write',
            'handler'     => 'translate_api_jobs_claim',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'TranslationJob',
            'summary'     => 'Take a job',
            'description' => 'Marks the job as being worked on. 409 already_claimed when another run has it and is still posting, 409 closed when it is finished or cancelled. A run that went quiet for half an hour no longer holds its job. A dry run makes the same checks and takes nothing.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id'          => 'translations.jobs.items',
            'method'      => 'GET',
            'path'        => '/translations/jobs/{id}/items',
            'also_answers' => array('409' => 'closed: this job is already closed.'),
            'scope'       => 'translations:read',
            'handler'     => 'translate_api_jobs_items',
            'mcp'         => false,
            'returns'     => 'TranslationJobItems',
            'summary'     => 'The texts of a job still to translate',
            'description' => 'Up to 100 of the job\'s waiting texts, oldest first, with the languages, the site owner\'s style note and the glossary of the target language. Each item carries the text and its format (inline is HTML whose tags stay as they are), where it stands on the site - the page, the kind of field, the texts before and after it - the translation its previous wording had, the glossary lines that touch it, and the reason its last answer was refused when there was one. Read it again after posting results: it answers no items when the job is done. The texts of form records are given with forms:read only; without it they are closed as skipped.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'limit', 'in' => 'query', 'type' => 'int', 'min' => 1, 'max' => 100, 'default' => 100),
            ),
        ),

        array(
            'id'          => 'translations.jobs.results',
            'method'      => 'POST',
            'path'        => '/translations/jobs/{id}/results',
            'scope'       => 'translations:write',
            'handler'     => 'translate_api_jobs_results',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'TranslationJobResults',
            'summary'     => 'Bring translations back',
            'description' => 'The translations of up to 100 items of the job, keyed on hash. Each is checked against its text - the tags and tokens have to be there - and written as a machine translation that shows on the pages at once. rejected names what was refused and why; a refused item is asked once more and then given up. {hash, skip: true, reason} gives an item up without an answer. A hash that is not in the job is stale. The job closes by itself when every item is answered. A dry run judges every answer and answers the same counts, writing none.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'results', 'in' => 'body', 'type' => 'list', 'of' => array('hash' => 'string', 'text' => 'string', 'skip' => 'boolean', 'reason' => 'string'), 'max_items' => 100, 'required' => true, 'description' => 'Objects of {hash, text} or {hash, skip, reason}.'),
            ),
        ),

        array(
            'id'          => 'translations.jobs.fail',
            'method'      => 'POST',
            'path'        => '/translations/jobs/{id}/fail',
            'scope'       => 'translations:write',
            'handler'     => 'translate_api_jobs_fail',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'TranslationJob',
            'summary'     => 'Give a job up',
            'description' => 'Closes the job as not done with the reason, which the Translations screen shows. What was already written stays. A dry run checks the job is still open and closes nothing.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'reason', 'in' => 'body', 'type' => 'string', 'max_length' => 250, 'required' => true),
            ),
        ),

    );
}

/* ---------------------------------------------------------------------------
   Shared
   --------------------------------------------------------------------------- */

/**
 * The translation files, loaded for a handler.
 */
function translate_api_boot()
{
    if (!function_exists('pg_tr_ready') || !pg_tr_ready()) {
        api_fail(503, 'service_unavailable', lang('These settings arrive with the 2026.4.6 upgrade, which this site has not run yet.'));
    }

    pg_tr_load();
}

/**
 * The texts an account's caller is told of: form records' only with the
 * permission their submissions ask for, and of the forms the account opens.
 *
 * @param array|null $owner
 * @return string pg_tr_reach_where()
 */
function translate_api_reach_for($owner)
{
    return pg_tr_reach_where(api_has_scope(api_current_scopes(), 'forms:read'), $owner);
}

/**
 * translate_api_reach_for() the owner of the calling application.
 */
function translate_api_reach()
{
    $app = api_current_app();

    return translate_api_reach_for($app['owner'] ?? null);
}

/**
 * A target language's row, or a 422 naming the field.
 */
function translate_api_language_or_422($code, $field = 'language')
{
    $code = trim((string) $code);
    $row = ($code !== '') ? pg_tr_language_row($code) : null;

    if (!$row || ($code === pg_tr_source_language())) {
        api_fail_validation(lang('The language is not one of the site\'s target languages.'), $field);
    }

    return $row;
}

/**
 * The address of the site's root under a language.
 */
function translate_api_language_url($code)
{
    $base = URL_SCHEME . HOSTNAME_SETTING . rtrim(PATH, '/') . '/';

    if ($code === pg_tr_source_language()) {
        return $base;
    }

    return $base . pg_tr_prefix($code) . '/';
}

/* ---------------------------------------------------------------------------
   Languages
   --------------------------------------------------------------------------- */

/**
 * The counts of the source language, which has nothing to translate.
 */
function translate_api_zero_stats()
{
    return array('total' => 0, 'translated' => 0, 'reviewed' => 0, 'machine' => 0, 'pending' => 0, 'seen_at' => 0);
}

function translate_api_language_present($code, $row = null, $reach = '')
{
    $known = pg_tr_known_languages();
    $is_source = ($code === pg_tr_source_language());
    $stats = $is_source ? translate_api_zero_stats() : pg_tr_language_stats($code, pg_tr_reach_owner_where(array(), $reach));

    return array(
        'code'         => (string) $code,
        'label'        => ($row && ($row['label'] !== '')) ? (string) $row['label'] : (isset($known[$code]) ? $known[$code][0] : (string) $code),
        'native'       => isset($known[$code]) ? $known[$code][1] : (string) $code,
        'is_source'    => $is_source,
        'enabled'      => $is_source ? true : ($row ? ((int) $row['enabled'] === 1) : false),
        'prefix'       => $is_source ? '' : pg_tr_prefix($code),
        'url'          => translate_api_language_url($code),
        'engine'       => $is_source ? '' : ($row ? (string) $row['engine'] : ''),
        'index_policy' => $is_source ? 'all' : ($row ? (string) $row['index_policy'] : 'reviewed'),
        'rtl'          => isset($known[$code]) ? ((int) $known[$code][5] === 1) : false,
        'counts'       => array(
            'total'      => (int) $stats['total'],
            'translated' => (int) $stats['translated'],
            'reviewed'   => (int) $stats['reviewed'],
            'machine'    => (int) $stats['machine'],
            'pending'    => (int) $stats['pending'],
        ),
    );
}

// What translate_api_language_present() returns.
function translate_api_language_schema()
{
    return array(
        'code'         => 'string',
        'label'        => 'string',
        'native'       => 'string',
        'is_source'    => 'boolean',
        'enabled'      => 'boolean',
        'prefix'       => 'string',
        'url'          => 'string',
        'engine'       => 'string',
        'index_policy' => 'string',
        'rtl'          => 'boolean',
        'counts'       => array('total' => 'integer', 'translated' => 'integer', 'reviewed' => 'integer', 'machine' => 'integer', 'pending' => 'integer'),
    );
}

function translate_api_languages_list($params)
{
    translate_api_languages_list_for(api_current_app()['owner'] ?? null, $params);
}

// translate_api_languages_list() for one owner: the calling application's, or
// the person Pinegrap AI reads for, who has no application.
function translate_api_languages_list_for($owner, $params)
{
    translate_api_boot();

    $reach = translate_api_reach_for($owner);

    $out = array(translate_api_language_present(pg_tr_source_language()));

    foreach (pg_tr_languages(false) as $code => $row) {
        if ($code === pg_tr_source_language()) {
            continue;
        }

        $out[] = translate_api_language_present($code, $row, $reach);
    }

    api_ok_list($out, count($out));
}

/* ---------------------------------------------------------------------------
   Strings
   --------------------------------------------------------------------------- */

function translate_api_string_present($row, $context = null)
{
    $has = ($row['text'] !== null);
    $context = is_array($context) ? $context : array();
    $previous = (isset($context['previous']) && is_array($context['previous'])) ? $context['previous'] : null;

    return array(
        'id'          => (int) $row['id'],
        'hash'        => (string) $row['hash'],
        'format'      => (string) $row['format'],
        'kind'        => (string) $row['kind'],
        'source_text' => (string) $row['source_text'],
        'text'        => $has ? (string) $row['text'] : null,
        'status'      => $has ? (string) $row['status'] : 'pending',
        'engine'      => $has ? (string) $row['engine'] : '',
        'suspicious'  => $has && ((int) $row['suspicious'] === 1),
        'updated_at'  => $has ? api_time($row['updated_at']) : null,
        'where'       => array(
            'owner'      => isset($context['owner']) ? (string) $context['owner'] : '',
            'owner_type' => isset($context['owner_type']) ? (string) $context['owner_type'] : '',
            'from_record' => $context['from_record'] ?? null,
            'field'      => isset($context['field']) ? (string) $context['field'] : '',
            'before'     => isset($context['before']) ? (string) $context['before'] : '',
            'after'      => isset($context['after']) ? (string) $context['after'] : '',
        ),
        'previous'    => array(
            'text'        => $previous ? (string) $previous['source'] : '',
            'translation' => $previous ? (string) $previous['translation'] : '',
        ),
    );
}

// What translate_api_string_present() returns.
function translate_api_string_schema()
{
    return array(
        'id'          => 'integer',
        'hash'        => 'string',
        'format'      => 'string',
        'kind'        => 'string',
        'source_text' => 'string',
        'text'        => 'string?',
        'status'      => 'string',
        'engine'      => 'string',
        'suspicious'  => 'boolean',
        'updated_at'  => 'datetime?',
        'where'       => array('owner' => 'string', 'owner_type' => 'string', 'from_record' => 'boolean?', 'field' => 'string', 'before' => 'string', 'after' => 'string'),
        'previous'    => array('text' => 'string', 'translation' => 'string'),
    );
}

function translate_api_strings_list($params)
{
    translate_api_strings_list_for(api_current_app()['owner'] ?? null, $params);
}

// translate_api_strings_list() for one owner.
function translate_api_strings_list_for($owner, $params)
{
    translate_api_boot();

    $row = translate_api_language_or_422($params['language']);
    $language = (string) $row['code'];
    $limit = (int) ($params['limit'] ?? 100);
    $where = array('u.string_id > 0');
    $reach = translate_api_reach_for($owner);

    if ($reach !== '') {
        $where[] = $reach;
    }

    if (!empty($params['page_id']) && !empty($params['group'])) {
        api_fail_validation(lang('Send page_id or group, not both.'), 'group');
    }

    if (!empty($params['page_id'])) {
        $owner_where = pg_tr_owner_where(pg_tr_page_owners((int) $params['page_id']));
        $where[] = ($owner_where !== '') ? '(' . $owner_where . ')' : '0 = 1';
    }

    if (!empty($params['group'])) {
        $owner_where = pg_tr_owner_where(pg_tr_scope_owners('group:' . (string) $params['group']));
        $where[] = ($owner_where !== '') ? '(' . $owner_where . ')' : '0 = 1';
    }

    // Neither: the whole site, as the Translations screen counts it.
    if (empty($params['page_id']) && empty($params['group'])) {
        $where[] = '(' . pg_tr_owner_where(array()) . ')';
    }

    switch ((string) ($params['status'] ?? 'all')) {
        case 'pending':
            $where[] = 't.id IS NULL';
            break;
        case 'machine':
            $where[] = "t.status = 'machine'";
            break;
        case 'reviewed':
            $where[] = "t.status = 'reviewed'";
            break;
        case 'suspicious':
            $where[] = 't.suspicious = 1';
            break;
    }

    if (!empty($params['search'])) {
        $like = "'%" . e(escape_like($params['search'])) . "%'";
        $where[] = "(s.source_text LIKE $like OR t.text LIKE $like)";
    }

    if (!empty($params['cursor'])) {
        $cursor = api_cursor_decode($params['cursor']);

        if ($cursor === null) {
            api_fail(400, 'invalid_cursor', lang('The cursor could not be read.'), 'cursor');
        }

        $where[] = 's.id > ' . (int) $cursor['i'];
    }

    $rows = db_items("SELECT DISTINCT s.id, s.hash, s.source_text, s.format, s.kind, t.text, t.engine, t.status, t.suspicious, t.updated_at
                      FROM translation_uses u
                      INNER JOIN translation_strings s ON s.id = u.string_id
                      LEFT JOIN translations t ON t.string_id = s.id AND t.language = '" . e($language) . "'
                      WHERE " . implode(' AND ', $where) . "
                      ORDER BY s.id
                      LIMIT " . ($limit + 1));

    $rows = is_array($rows) ? $rows : array();
    $next = null;

    if (count($rows) > $limit) {
        array_pop($rows);
        $last = end($rows);
        $next = api_cursor_encode((int) $last['id'], (int) $last['id']);
    }

    $ids = array();

    foreach ($rows as $string) {
        $ids[] = (int) $string['id'];
    }

    $context = pg_tr_context($ids, $language, $reach);
    $out = array();

    foreach ($rows as $string) {
        $out[] = translate_api_string_present($string, isset($context[(int) $string['id']]) ? $context[(int) $string['id']] : null);
    }

    api_ok_list($out, $limit, $next);
}

/* ---------------------------------------------------------------------------
   Pages
   --------------------------------------------------------------------------- */

/**
 * One page under one target language: where it is served and how far it is
 * translated there.
 */
function translate_api_page_language_present($page, $code, $row)
{
    $page_id = (int) $page['page_id'];
    $stats = pg_tr_page_stats($code);
    $own = isset($stats[$page_id]) ? $stats[$page_id] : translate_api_zero_stats();
    $total = (int) $own['total'];
    $all_reviewed = ($total > 0) && ((int) $own['reviewed'] >= $total);

    switch ((string) $row['index_policy']) {
        case 'none':
            $indexed = false;
            break;
        case 'all':
            $indexed = true;
            break;
        default:
            $indexed = $all_reviewed;
    }

    return array(
        'code'       => (string) $code,
        'url'        => translate_api_language_url($code) . rawurlencode((string) $page['page_name']),
        'total'      => $total,
        'translated' => (int) $own['translated'],
        'reviewed'   => (int) $own['reviewed'],
        'coverage'   => ($total > 0) ? (int) floor(((int) $own['translated'] * 100) / $total) : 0,
        'complete'   => ($total > 0) && ((int) $own['translated'] >= $total),
        'indexed'    => $indexed && ((int) $row['enabled'] === 1),
    );
}

function translate_api_page_present($page)
{
    $page_id = (int) $page['page_id'];
    $languages = array();

    foreach (pg_tr_languages(false) as $code => $row) {
        if ($code !== pg_tr_source_language()) {
            $languages[] = translate_api_page_language_present($page, $code, $row);
        }
    }

    return array(
        'id'        => $page_id,
        'name'      => (string) $page['page_name'],
        'title'     => (string) $page['page_title'],
        'url'       => translate_api_language_url(pg_tr_source_language()) . rawurlencode((string) $page['page_name']),
        'languages' => $languages,
    );
}

// What translate_api_page_present() returns.
function translate_api_page_schema()
{
    return array(
        'id'        => 'integer',
        'name'      => 'string',
        'title'     => 'string',
        'url'       => 'string',
        'languages' => array(array(
            'code'       => 'string',
            'url'        => 'string',
            'total'      => 'integer',
            'translated' => 'integer',
            'reviewed'   => 'integer',
            'coverage'   => 'integer',
            'complete'   => 'boolean',
            'indexed'    => 'boolean',
        )),
    );
}

function translate_api_pages_get($params)
{
    translate_api_boot();

    api_ok(translate_api_page_present(translate_api_page_or_404($params['id'])));
}

/* ---------------------------------------------------------------------------
   Bulk write
   --------------------------------------------------------------------------- */

/**
 * Writes one answer for a string after the checks every engine's answer
 * passes: the text cleaned for its format, tags and tokens in place.
 *
 * @return array('ok' => bool, 'reason' => string, 'suspicious' => bool)
 */
function translate_api_write_one($string, $language, $text, $engine, $status, $user_id, $force)
{
    $checked = translate_api_write_check($string, $language, $text, $status, $force);

    if (!$checked['ok']) {
        return array('ok' => false, 'reason' => $checked['reason'], 'suspicious' => false);
    }

    $written = pg_tr_save_translation((int) $string['id'], $language, $checked['clean'], $engine, $status, $user_id, $checked['suspicious'] ? 1 : 0, $force);

    if ($written === false) {
        return array('ok' => false, 'reason' => 'reviewed_kept', 'suspicious' => false);
    }

    return array('ok' => true, 'reason' => '', 'suspicious' => $checked['suspicious']);
}

/**
 * What translate_api_write_one() would make of an answer, without writing
 * it: empty, refused by the check, a reviewed translation kept, or written.
 *
 * @return array('ok' => bool, 'reason' => string, 'suspicious' => bool, 'clean' => string)
 */
function translate_api_write_check($string, $language, $text, $status, $force)
{
    $clean = pg_tr_sanitize_incoming((string) $text, $string['format']);

    if (trim($clean) === '') {
        return array('ok' => false, 'reason' => 'empty', 'suspicious' => false, 'clean' => '');
    }

    $check = pg_tr_result_check($string['source_text'], $clean, $string['format'], pg_tr_keep_terms($language));

    if (!$check['ok']) {
        return array('ok' => false, 'reason' => (string) $check['error'], 'suspicious' => false, 'clean' => '');
    }

    if (pg_tr_reviewed_kept((int) $string['id'], $language, $status, $force)) {
        return array('ok' => false, 'reason' => 'reviewed_kept', 'suspicious' => false, 'clean' => '');
    }

    return array('ok' => true, 'reason' => '', 'suspicious' => (bool) $check['suspicious'], 'clean' => $clean);
}

// What translate_api_write() answers with.
function translate_api_write_result_schema()
{
    return array(
        'language' => 'string',
        'written'  => 'integer',
        'skipped'  => 'integer',
        'stale'    => 'string[]',
        'rejected' => array(array('hash' => 'string', 'reason' => 'string')),
    );
}

function translate_api_write($params)
{
    translate_api_boot();

    $row = translate_api_language_or_422($params['language']);
    $language = (string) $row['code'];
    $status = ((string) ($params['status'] ?? 'reviewed') === 'machine') ? 'machine' : 'reviewed';
    $force = !empty($params['overwrite']);
    $app = api_current_app();
    $user_id = (int) ($app['owner']['id'] ?? 0);

    $items = array();

    foreach ((array) $params['items'] as $index => $item) {
        if (!is_array($item) || !isset($item['hash']) || !preg_match('/^[0-9a-f]{40}$/', (string) $item['hash'])) {
            api_fail_validation(lang('Each item is an object with a hash and a text.'), 'items[' . $index . ']');
        }

        $items[] = array('hash' => (string) $item['hash'], 'text' => isset($item['text']) ? (string) $item['text'] : '');
    }

    $strings = pg_tr_reach_strings(pg_tr_strings_by_hash(array_map(function ($item) { return $item['hash']; }, $items), true), translate_api_reach());
    $result = array('language' => $language, 'written' => 0, 'skipped' => 0, 'stale' => array(), 'rejected' => array());
    $dry = api_dry_run_requested();

    foreach ($items as $item) {
        if (!isset($strings[$item['hash']])) {
            $result['stale'][] = $item['hash'];
            continue;
        }

        if (trim($item['text']) === '') {
            $result['skipped']++;
            continue;
        }

        // A rehearsal judges each item the way the write does and writes none.
        $one = $dry
            ? translate_api_write_check($strings[$item['hash']], $language, $item['text'], $status, $force)
            : translate_api_write_one($strings[$item['hash']], $language, $item['text'], 'api', $status, $user_id, $force);

        if ($one['ok']) {
            $result['written']++;
        } elseif ($one['reason'] === 'reviewed_kept') {
            $result['skipped']++;
        } else {
            $result['rejected'][] = array('hash' => $item['hash'], 'reason' => $one['reason']);
        }
    }

    api_dry_run_stop('updated', 'translations', $result);

    if ($result['written'] > 0) {
        log_activity(lang(array('string' => 'translations were written through the API ({var:1}, {var:2} text(s))', 'vars' => array($language, $result['written']))), (string) ($app['name'] ?? 'API'));
    }

    api_ok($result);
}

/* ---------------------------------------------------------------------------
   Refresh and status
   --------------------------------------------------------------------------- */

/**
 * A page that may be translated, or a 404.
 */
function translate_api_page_or_404($id)
{
    $page = db_item("SELECT page.page_id, page.page_name, page.page_title FROM page WHERE page.page_id = '" . (int) $id . "'" . pg_designer_not_binned_sql() . " LIMIT 1");

    if (!is_array($page)) {
        api_fail_not_found(lang('Page'));
    }

    return $page;
}

/**
 * The scope page_id and group name, in the spelling the Translations screen
 * uses: 'page:12', 'group:catalog' or 'all'.
 */
function translate_api_scope_of($params)
{
    $page_id = (int) ($params['page_id'] ?? 0);
    $group = (string) ($params['group'] ?? '');

    if (($page_id > 0) && ($group !== '')) {
        api_fail_validation(lang('Send page_id or group, not both.'), 'group');
    }

    if ($page_id > 0) {
        translate_api_page_or_404($page_id);

        return 'page:' . $page_id;
    }

    return ($group !== '') ? 'group:' . $group : 'all';
}

// What translate_api_refresh() answers with.
function translate_api_refresh_result_schema()
{
    return array(
        'scope'     => 'string',
        'pages'     => 'integer',
        'segments'  => 'integer',
        'languages' => array(array('code' => 'string', 'pending' => 'integer')),
    );
}

function translate_api_refresh($params)
{
    translate_api_boot();

    $scope = translate_api_scope_of($params);

    api_dry_run_stop('refreshed', 'translations', array('scope' => $scope));

    $extracted = pg_tr_scope_extract($scope);
    $owners = pg_tr_scope_owners($scope);
    $languages = array();
    $reach = translate_api_reach();

    if (!pg_tr_reach_every($reach)) {
        $extracted['segments'] = db_value('SELECT COUNT(*) FROM translation_uses u WHERE u.string_id > 0 AND ' . pg_tr_reach_owner_where($owners, $reach));
    }

    foreach (pg_tr_languages(false) as $code => $row) {
        if ($code === pg_tr_source_language()) {
            continue;
        }

        $languages[] = array('code' => (string) $code, 'pending' => count(pg_tr_reach_ids(pg_tr_pending_string_ids($code, $owners), $reach, $owners)));
    }

    api_ok(array(
        'scope'     => $scope,
        'pages'     => (int) $extracted['pages'],
        'segments'  => (int) $extracted['segments'],
        'languages' => $languages,
    ));
}

// What translate_api_status() answers with.
function translate_api_status_result_schema()
{
    return array(
        'language'  => 'string',
        'status'    => 'string',
        'changed'   => 'integer',
        'unchanged' => 'integer',
        'stale'     => 'string[]',
    );
}

function translate_api_status($params)
{
    translate_api_boot();

    $row = translate_api_language_or_422($params['language']);
    $language = (string) $row['code'];
    $status = (string) $params['status'];
    $hashes = isset($params['hashes']) ? array_values((array) $params['hashes']) : array();
    $app = api_current_app();
    $user_id = (int) ($app['owner']['id'] ?? 0);
    $result = array('language' => $language, 'status' => $status, 'changed' => 0, 'unchanged' => 0, 'stale' => array());
    $reach = translate_api_reach();

    // Approve all: the machine translations of a scope, the suspicious ones
    // left out, in one statement.
    if (!empty($params['all'])) {
        if ($hashes) {
            api_fail_validation(lang('Send hashes or all, not both.'), 'hashes');
        }

        if ($status !== 'reviewed') {
            api_fail_validation(lang('all only marks translations as reviewed. Send hashes to change other states.'), 'all');
        }

        $scope = translate_api_scope_of($params);

        api_dry_run_stop('updated', 'translations', array('changed' => pg_tr_reach_review_all($language, $scope, $user_id, $reach, true)) + $result);

        $result['changed'] = pg_tr_reach_review_all($language, $scope, $user_id, $reach);

        if ($result['changed'] > 0) {
            log_activity(lang(array('string' => 'machine translations were marked as reviewed ({var:1}, {var:2} text(s))', 'vars' => array($language, $result['changed']))), (string) ($app['name'] ?? 'API'));
        }

        api_ok($result);
    }

    if (!$hashes) {
        api_fail_validation(lang('Send the hashes of the texts to change, or all.'), 'hashes');
    }

    foreach (array('page_id', 'group') as $narrowing) {
        if (!empty($params[$narrowing])) {
            api_fail_validation(lang('page_id and group only narrow all.'), $narrowing);
        }
    }

    foreach ($hashes as $index => $hash) {
        if (!is_string($hash) || !preg_match('/^[0-9a-f]{40}$/', $hash)) {
            api_fail_validation(lang('Each hash is the 40-character hash of a text.'), 'hashes[' . $index . ']');
        }
    }

    $hashes = array_values(array_unique($hashes));
    $strings = pg_tr_reach_strings(pg_tr_strings_by_hash($hashes, true), $reach);
    $ids = array();

    foreach ($strings as $string) {
        $ids[] = (int) $string['id'];
    }

    $current = array();
    $dry = api_dry_run_requested();

    if ($ids) {
        foreach ((array) db_items("SELECT string_id, status FROM translations WHERE language = '" . e($language) . "' AND string_id IN (" . implode(',', $ids) . ")") as $translation) {
            $current[(int) $translation['string_id']] = (string) $translation['status'];
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    foreach ($hashes as $hash) {
        if (!isset($strings[$hash])) {
            $result['stale'][] = $hash;
            continue;
        }

        $string_id = (int) $strings[$hash]['id'];

        // No translation is already pending, and has nothing to review.
        if (!isset($current[$string_id]) || ($current[$string_id] === $status)) {
            $result['unchanged']++;
            continue;
        }

        // A rehearsal counts what the real call would change and changes none.
        if ($dry) {
            $result['changed']++;
            continue;
        }

        if ($status === 'pending') {
            // The same as emptying the box on the Translations screen: the
            // source shows again and the text waits for a translation.
            db("DELETE FROM translations WHERE string_id = '$string_id' AND language = '" . e($language) . "'");
            pg_tr_invalidate_pages($language);
            pg_picture_tr_translations_removed($language);
        } else {
            pg_tr_set_status($string_id, $language, $status, $user_id);
        }

        $result['changed']++;
    }

    api_dry_run_stop('updated', 'translations', $result);

    if ($result['changed'] > 0) {
        log_activity(lang(array('string' => 'translation states were changed through the API ({var:1}, {var:2}, {var:3} text(s))', 'vars' => array($language, $status, $result['changed']))), (string) ($app['name'] ?? 'API'));
    }

    api_ok($result);
}

/* ---------------------------------------------------------------------------
   Glossary
   --------------------------------------------------------------------------- */

function translate_api_glossary_present($row)
{
    return array(
        'id'             => (int) $row['id'],
        'language'       => (string) $row['language'],
        'term'           => (string) $row['term'],
        'translation'    => (string) $row['translation'],
        'keep'           => ((int) $row['keep'] === 1),
        'case_sensitive' => ((int) $row['case_sensitive'] === 1),
        'note'           => (string) $row['note'],
    );
}

// What translate_api_glossary_present() returns.
function translate_api_glossary_schema()
{
    return array(
        'id'             => 'integer',
        'language'       => 'string',
        'term'           => 'string',
        'translation'    => 'string',
        'keep'           => 'boolean',
        'case_sensitive' => 'boolean',
        'note'           => 'string',
    );
}

function translate_api_glossary_list($params)
{
    translate_api_boot();

    $language = trim((string) ($params['language'] ?? ''));

    if ($language !== '') {
        $row = translate_api_language_or_422($language);
        $rows = pg_tr_glossary((string) $row['code']);
    } else {
        $rows = db_items("SELECT * FROM translation_glossary ORDER BY CHAR_LENGTH(term) DESC, id");
    }

    $out = array();

    foreach ((array) $rows as $term) {
        $out[] = translate_api_glossary_present($term);
    }

    api_ok_list($out, count($out));
}

function translate_api_glossary_save($params)
{
    translate_api_boot();

    $id = (int) ($params['id'] ?? 0);
    $existing = null;

    if ($id > 0) {
        $existing = db_item("SELECT * FROM translation_glossary WHERE id = '$id' LIMIT 1");

        if (!is_array($existing)) {
            api_fail_not_found(lang('Term'));
        }
    }

    // The rules of the glossary form (includes/translate/glossary.php).
    $checked = pg_tr_glossary_row($params);
    $row = $checked['row'];

    if ($checked['error'] !== '') {
        api_fail_validation($checked['error'], $checked['field']);
    }

    if (!$row['keep'] || empty($params['all_languages'])) {
        $row['language'] = (string) translate_api_language_or_422($row['language'])['code'];
    }

    // Without an id, the same wording in the same language is the same term.
    // Compared byte for byte: a case-sensitive "Apple" is not "apple".
    if (!is_array($existing)) {
        $existing = db_item("SELECT * FROM translation_glossary WHERE language = '" . e($row['language']) . "' AND BINARY term = '" . e($row['term']) . "' ORDER BY id LIMIT 1");
    }

    $same = pg_tr_glossary_repeat($row, is_array($existing) ? (int) $existing['id'] : 0);

    if ($same !== null) {
        api_fail(409, 'duplicate_term', lang(array('string' => 'The term "{var:1}" is already in the glossary. Edit that term instead.', 'vars' => array($same['term']))) . ' (id ' . (int) $same['id'] . ')');
    }

    api_dry_run_stop(is_array($existing) ? 'updated' : 'created', 'translation_glossary_term', array(
        'id'       => is_array($existing) ? (int) $existing['id'] : null,
        'language' => $row['language'],
        'term'     => $row['term'],
        'keep'     => (bool) $row['keep'],
    ));

    $id = pg_tr_glossary_save($row, is_array($existing) ? (int) $existing['id'] : 0);
    log_activity(pg_tr_glossary_log_text($row), (string) (api_current_app()['name'] ?? 'API'));

    $saved = db_item("SELECT * FROM translation_glossary WHERE id = '$id' LIMIT 1");

    if (!is_array($saved)) {
        api_fail(500, 'server_error', lang('The term could not be saved.'));
    }

    api_ok(translate_api_glossary_present($saved));
}

function translate_api_glossary_delete($params)
{
    translate_api_boot();

    $id = (int) $params['id'];
    $row = db_item("SELECT id, term FROM translation_glossary WHERE id = '$id' LIMIT 1");

    if (!is_array($row)) {
        api_fail_not_found(lang('Term'));
    }

    api_dry_run_stop('deleted', 'translation_glossary_term', array('id' => $id, 'term' => (string) $row['term']));

    pg_tr_glossary_delete($id);
    log_activity(pg_tr_glossary_log_text($row, true), (string) (api_current_app()['name'] ?? 'API'));

    api_ok(array('id' => $id, 'deleted' => true));
}

/* ---------------------------------------------------------------------------
   Updates
   --------------------------------------------------------------------------- */

function translate_api_update_present($job)
{
    return array(
        'id'          => (int) $job['id'],
        'language'    => (string) $job['language'],
        'scope'       => (string) $job['scope'],
        'engine'      => (string) $job['engine'],
        'status'      => (string) $job['status'],
        'open'        => pg_tr_activity_open($job['status']),
        'total'       => (int) $job['total'],
        'translated'  => (int) $job['done_count'],
        'failed'      => (int) $job['failed_count'],
        'error'       => (string) $job['error'],
        'started_by'  => (int) $job['created_by'],
        'created_at'  => api_time($job['created_at']),
        'finished_at' => ((int) $job['finished_at'] > 0) ? api_time($job['finished_at']) : null,
    );
}

// What translate_api_update_present() returns.
function translate_api_update_schema()
{
    return array(
        'id'          => 'integer',
        'language'    => 'string',
        'scope'       => 'string',
        'engine'      => 'string',
        'status'      => 'string',
        'open'        => 'boolean',
        'total'       => 'integer',
        'translated'  => 'integer',
        'failed'      => 'integer',
        'error'       => 'string',
        'started_by'  => 'integer',
        'created_at'  => 'datetime',
        'finished_at' => 'datetime?',
    );
}

// What translate_api_updates_get() answers with.
function translate_api_update_detail_schema()
{
    return translate_api_update_schema() + array(
        'skipped'      => 'integer',
        'failed_texts' => array(array('hash' => 'string', 'source' => 'string', 'error' => 'string')),
    );
}

// What translate_api_updates_start() answers with.
function translate_api_update_start_schema()
{
    return array(
        'scope'   => 'string',
        'engine'  => 'string',
        'pending' => 'integer',
        'update'  => 'TranslationUpdate?',
    );
}

/**
 * An update of a target language as far as it is in reach, or a 404.
 */
function translate_api_update_or_404($id, $reach)
{
    $job = translate_api_job_in_reach((int) $id, $reach);

    if (!$job || ((string) $job['language'] === pg_tr_source_language())) {
        api_fail(404, 'not_found', lang('That language update could not be found.'));
    }

    return $job;
}

/**
 * An update with its texts in reach counted, null for one the caller is not
 * told of.
 */
function translate_api_job_in_reach($id, $reach)
{
    $job = pg_tr_job_get((int) $id);
    $told = $job ? pg_tr_reach_jobs(array($job), $reach) : array();

    return $told ? $told[0] : null;
}

function translate_api_updates_list($params)
{
    translate_api_updates_list_for(api_current_app()['owner'] ?? null, $params);
}

// translate_api_updates_list() for one owner.
function translate_api_updates_list_for($owner, $params)
{
    translate_api_boot();

    $reach = translate_api_reach_for($owner);

    $row = translate_api_language_or_422($params['language']);
    $limit = (int) ($params['limit'] ?? 20);
    $where = "language = '" . e((string) $row['code']) . "'";
    $condition = pg_tr_activity_filter_sql((string) ($params['status'] ?? 'all'));

    if ($condition !== '') {
        $where .= ' AND ' . $condition;
    }

    if (!pg_tr_reach_every($reach)) {
        $where .= ' AND ' . pg_tr_reach_job_where($reach);

        // "failed" looks at the failed texts the caller is told of.
        if (((string) ($params['status'] ?? 'all')) === 'failed') {
            $where .= " AND (status = 'failed' OR " . pg_tr_reach_job_where($reach, 'failed') . ')';
        }
    }

    if (!empty($params['cursor'])) {
        $cursor = api_cursor_decode($params['cursor']);

        if ($cursor === null) {
            api_fail(400, 'invalid_cursor', lang('The cursor could not be read.'), 'cursor');
        }

        $where .= ' AND id < ' . (int) $cursor['i'];
    }

    $rows = db_items("SELECT * FROM translation_jobs WHERE $where ORDER BY id DESC LIMIT " . ($limit + 1));
    $rows = is_array($rows) ? $rows : array();
    $next = null;

    if (count($rows) > $limit) {
        array_pop($rows);
        $last = end($rows);
        $next = api_cursor_encode((int) $last['id'], (int) $last['id']);
    }

    $out = array();

    foreach (pg_tr_reach_jobs($rows, $reach) as $job) {
        $out[] = translate_api_update_present($job);
    }

    api_ok_list($out, $limit, $next);
}

function translate_api_updates_get($params)
{
    translate_api_updates_get_for(api_current_app()['owner'] ?? null, $params);
}

// translate_api_updates_get() for one owner.
function translate_api_updates_get_for($owner, $params)
{
    translate_api_boot();

    $reach = translate_api_reach_for($owner);
    $job = translate_api_update_or_404($params['id'], $reach);
    $detail = pg_tr_activity_job_detail((int) $job['id'], (string) $job['language'], $reach);

    if (!$detail) {
        api_fail(404, 'not_found', lang('That language update could not be found.'));
    }

    $failed = array();

    foreach ($detail['failed'] as $text) {
        $failed[] = array('hash' => $text['hash'], 'source' => $text['source'], 'error' => $text['error']);
    }

    api_ok(translate_api_update_present($job) + array(
        'skipped'      => (int) $detail['skipped'],
        'failed_texts' => $failed,
    ));
}

function translate_api_updates_start($params)
{
    translate_api_boot();

    $row = translate_api_language_or_422($params['language']);
    $language = (string) $row['code'];
    $scope = translate_api_scope_of($params);
    $engine = (string) $row['engine'];
    $refusal = pg_tr_update_refusal($engine, pg_tr_engine($engine));

    if ($refusal !== null) {
        api_fail(409, $refusal[0], $refusal[1]);
    }

    $reach = translate_api_reach();
    $open = pg_tr_update_open($language, $scope);

    // One of texts the caller is not told of holds none this one would send.
    if (($open > 0) && translate_api_job_in_reach($open, $reach)) {
        api_fail(409, 'update_running', lang(array('string' => 'An update of this scope is still open ({var:1}). Follow it with GET /translations/updates/{var:1}.', 'vars' => array($open))));
    }

    // A rehearsal reads nothing off the pages: what is pending as last read.
    if (api_dry_run_requested()) {
        $pending = (($scope === 'group:ui') && pg_tr_ui_has_file($language)) ? array() : pg_tr_pending_string_ids($language, pg_tr_scope_owners($scope));
        $pending = pg_tr_reach_ids($pending, $reach, pg_tr_scope_owners($scope));
    }

    api_dry_run_stop('started', 'translation_update', array(
        'language' => $language,
        'scope'    => $scope,
        'engine'   => $engine,
        'pending'  => isset($pending) ? count($pending) : 0,
    ));

    $app = api_current_app();
    $result = pg_tr_update($language, $scope, (int) ($app['owner']['id'] ?? 0), '', -1, $reach);

    if (!$result['ok']) {
        api_fail(409, 'engine_not_ready', (string) $result['error']);
    }

    if (!empty($result['job_id'])) {
        log_activity(lang(array('string' => 'translations were updated ({var:1}, {var:2} text(s) sent)', 'vars' => array($language, $result['pending']))), (string) ($app['name'] ?? 'API'));
    }

    $job = !empty($result['job_id']) ? translate_api_job_in_reach((int) $result['job_id'], $reach) : null;

    api_ok(array(
        'scope'   => $scope,
        'engine'  => (string) $result['engine'],
        'pending' => (int) $result['pending'],
        'update'  => $job ? translate_api_update_present($job) : null,
    ));
}

/* ---------------------------------------------------------------------------
   Claude's queue
   --------------------------------------------------------------------------- */

/**
 * A 403 for any application but the one Claude works through - and the
 * temporary credential an administrator's API Documentation screen makes for
 * "Try it", so the queue can be tried from there. That credential is the
 * administrator's own and lasts fifteen minutes; what it can do here (claim a
 * job, write machine translations) the same administrator can do on the
 * Translations screen.
 */
function translate_api_claude_guard()
{
    translate_api_boot();

    if (pg_tr_claude_is_caller()) {
        // What Claude may not read is not left waiting for it.
        if (!api_dry_run_requested()) {
            pg_tr_reach_skip_waiting('claude', translate_api_reach());
        }

        return;
    }

    if (translate_api_is_docs_trial()) {
        return;
    }

    api_fail(403, 'forbidden', lang('Only the application Claude works through may use this endpoint.'));
}

/**
 * Whether the call comes from an administrator's documentation-screen
 * credential (api_docs.php names it __test__<user id>).
 */
function translate_api_is_docs_trial()
{
    $app = api_current_app();

    if (!is_array($app) || !isset($app['name']) || (strpos((string) $app['name'], '__test__') !== 0)) {
        return false;
    }

    return isset($app['owner']['role']) && ((int) $app['owner']['role'] === 0)
        && ((string) $app['name'] === '__test__' . (int) ($app['owner_user_id'] ?? -1));
}

/**
 * One of Claude's jobs, or a 404.
 */
function translate_api_job_or_404($id)
{
    $job = translate_api_job_in_reach((int) $id, translate_api_reach());

    if (!$job || ($job['engine'] !== 'claude')) {
        api_fail_not_found(lang('Job'));
    }

    return $job;
}

function translate_api_job_present($job)
{
    // Counted already where the caller is told of a part of the texts.
    $waiting = isset($job['waiting']) ? (int) $job['waiting'] : (int) db_value("SELECT COUNT(*) FROM translation_job_items WHERE job_id = '" . (int) $job['id'] . "' AND status = 'waiting'");

    return array(
        'id'          => (int) $job['id'],
        'status'      => (string) $job['status'],
        'source'      => pg_tr_source_language(),
        'target'      => (string) $job['language'],
        'engine'      => (string) $job['engine'],
        'scope'       => (string) $job['scope'],
        'total'       => (int) $job['total'],
        'done'        => (int) $job['done_count'],
        'failed'      => (int) $job['failed_count'],
        'waiting'     => $waiting,
        'error'       => (string) $job['error'],
        'created_at'  => api_time($job['created_at']),
        'claimed_at'  => ((int) $job['claimed_at'] > 0) ? api_time($job['claimed_at']) : null,
        'finished_at' => ((int) $job['finished_at'] > 0) ? api_time($job['finished_at']) : null,
    );
}

// What translate_api_job_present() returns.
function translate_api_job_schema()
{
    return array(
        'id'          => 'integer',
        'status'      => 'string',
        'source'      => 'string',
        'target'      => 'string',
        'engine'      => 'string',
        'scope'       => 'string',
        'total'       => 'integer',
        'done'        => 'integer',
        'failed'      => 'integer',
        'waiting'     => 'integer',
        'error'       => 'string',
        'created_at'  => 'datetime',
        'claimed_at'  => 'datetime?',
        'finished_at' => 'datetime?',
    );
}

function translate_api_jobs_list($params)
{
    translate_api_claude_guard();

    $status = (string) ($params['status'] ?? 'open');
    $reach = translate_api_reach();
    $told = pg_tr_reach_job_where($reach);

    require_once(PG_FUNCTIONS_DIR . '/includes/api/list_order.php');
    $after = api_list_after_sql($params, $status === 'all', 'id');

    if ($status === 'all') {
        $rows = db_items("SELECT * FROM translation_jobs WHERE engine = 'claude' AND $told $after ORDER BY id DESC LIMIT 51");
    } else {
        $where = ($status === 'open') ? "status IN ('queued', 'sent')" : "status = '" . e($status) . "'";
        $rows = db_items("SELECT * FROM translation_jobs WHERE engine = 'claude' AND $where AND $told $after ORDER BY id ASC LIMIT 51");
    }

    $next = api_list_page_next($rows, 50, $status === 'all');

    $out = array();

    foreach (pg_tr_reach_jobs($rows, $reach) as $job) {
        $out[] = translate_api_job_present($job);
    }

    api_ok_list($out, 50, $next);
}

function translate_api_jobs_claim($params)
{
    translate_api_claude_guard();

    $job = translate_api_job_or_404($params['id']);
    $stale = time() - PG_TR_CLAUDE_STALE;

    if (($job['status'] === 'running') && ((int) $job['claimed_at'] > $stale)) {
        api_fail(409, 'already_claimed', lang('Another run is working on this job.'));
    }

    if (!in_array($job['status'], array('queued', 'sent', 'running'), true)) {
        api_fail(409, 'closed', lang('This job is already closed.'));
    }

    api_dry_run_stop('claimed', 'translation_job', array('id' => (int) $job['id'], 'status' => (string) $job['status']));

    // One run wins when two reach for the same job; a run that went quiet
    // loses it.
    db("UPDATE translation_jobs SET status = 'running', claimed_at = '" . time() . "'
        WHERE id = '" . (int) $job['id'] . "' AND (status IN ('queued', 'sent') OR (status = 'running' AND claimed_at <= '$stale'))");

    if (mysqli_affected_rows(db::$con) < 1) {
        api_fail(409, 'already_claimed', lang('Another run is working on this job.'));
    }

    api_ok(translate_api_job_present(translate_api_job_or_404($job['id'])));
}

// What translate_api_jobs_items() answers with.
function translate_api_job_items_schema()
{
    return array(
        'job'        => 'TranslationJob',
        'source'     => array('code' => 'string', 'label' => 'string'),
        'target'     => array('code' => 'string', 'label' => 'string'),
        'style_note' => 'string',
        'glossary'   => 'string[]',
        'items'      => array(array(
            'hash'       => 'string',
            'format'     => 'string',
            'kind'       => 'string',
            'text'       => 'string',
            'where'      => array('owner' => 'string', 'owner_type' => 'string', 'field' => 'string', 'before' => 'string', 'after' => 'string'),
            'previous'   => array('text' => 'string', 'translation' => 'string'),
            'glossary'   => 'string[]',
            'last_error' => 'string',
        )),
    );
}

function translate_api_jobs_items($params)
{
    translate_api_claude_guard();

    $job = translate_api_job_or_404($params['id']);
    $limit = min(PG_TR_API_JOB_BATCH, max(1, (int) ($params['limit'] ?? PG_TR_API_JOB_BATCH)));
    $known = pg_tr_known_languages();
    $source = pg_tr_source_language();
    $target = (string) $job['language'];
    $items = array();
    $reach = translate_api_reach();

    if (in_array($job['status'], array('queued', 'sent', 'running'), true)) {
        $strings = pg_tr_job_waiting($job['id'], $limit, $reach);
        $errors = array();

        // Nothing left to translate: the job is closed here, as the results
        // endpoint closes it, rather than left running for the next run to
        // find empty again.
        if (!$strings) {
            pg_tr_job_close_if_complete($job['id']);
        }

        if ($strings) {
            $ids = array();

            foreach ($strings as $string) {
                $ids[] = (int) $string['id'];
            }

            foreach ((array) db_items("SELECT string_id, error FROM translation_job_items WHERE job_id = '" . (int) $job['id'] . "' AND string_id IN (" . implode(',', $ids) . ") AND error <> ''") as $row) {
                $errors[(int) $row['string_id']] = (string) $row['error'];
            }
        }

        foreach (pg_tr_package_items($strings, $target, $reach) as $item) {
            $sid = (int) $item['string_id'];

            $items[] = array(
                'hash'       => $item['hash'],
                'format'     => $item['format'],
                'kind'       => $item['kind'],
                'text'       => $item['text'],
                'where'      => $item['where'],
                'previous'   => array(
                    'text'        => is_array($item['previous']) ? (string) $item['previous']['source'] : '',
                    'translation' => is_array($item['previous']) ? (string) $item['previous']['translation'] : '',
                ),
                'glossary'   => $item['glossary'],
                'last_error' => isset($errors[$sid]) ? $errors[$sid] : '',
            );
        }

        // Reading the items counts as activity: the run has the job.
        db("UPDATE translation_jobs SET claimed_at = '" . time() . "' WHERE id = '" . (int) $job['id'] . "' AND status = 'running'");
    }

    api_ok(array(
        'job'        => translate_api_job_present(translate_api_job_or_404($job['id'])),
        'source'     => array('code' => $source, 'label' => isset($known[$source]) ? $known[$source][0] : $source),
        'target'     => array('code' => $target, 'label' => isset($known[$target]) ? $known[$target][0] : $target),
        'style_note' => pg_tr_style_note(),
        'glossary'   => pg_tr_glossary_lines(pg_tr_glossary($target)),
        'items'      => $items,
    ));
}

// What translate_api_jobs_results() answers with.
function translate_api_job_results_schema()
{
    return array(
        'job'      => 'TranslationJob',
        'written'  => 'integer',
        'skipped'  => 'integer',
        'stale'    => 'string[]',
        'rejected' => array(array('hash' => 'string', 'reason' => 'string', 'retry' => 'boolean')),
    );
}

function translate_api_jobs_results($params)
{
    translate_api_claude_guard();

    $job = translate_api_job_or_404($params['id']);

    if (!in_array($job['status'], array('queued', 'sent', 'running'), true)) {
        api_fail(409, 'closed', lang('This job is already closed.'));
    }

    $job_id = (int) $job['id'];
    $language = (string) $job['language'];
    $result = array('written' => 0, 'skipped' => 0, 'stale' => array(), 'rejected' => array());
    $answers = array();

    foreach ((array) $params['results'] as $index => $item) {
        if (!is_array($item) || !isset($item['hash']) || !preg_match('/^[0-9a-f]{40}$/', (string) $item['hash'])) {
            api_fail_validation(lang('Each result is an object with a hash and a text.'), 'results[' . $index . ']');
        }

        $answers[] = array(
            'hash'   => (string) $item['hash'],
            'text'   => isset($item['text']) ? (string) $item['text'] : '',
            'skip'   => !empty($item['skip']),
            'reason' => isset($item['reason']) ? mb_substr((string) $item['reason'], 0, 255) : '',
        );
    }

    $strings = pg_tr_reach_strings(pg_tr_strings_by_hash(array_map(function ($answer) { return $answer['hash']; }, $answers)), translate_api_reach());

    // A rehearsal judges every answer the way the write does and leaves the
    // job, its items and the translations as they are.
    $dry = api_dry_run_requested();

    // The run has the job from here on, whatever its state was.
    if (!$dry) {
        db("UPDATE translation_jobs SET status = 'running', claimed_at = '" . time() . "' WHERE id = '$job_id' AND status IN ('queued', 'sent', 'running')");
    }

    foreach ($answers as $answer) {
        if (!isset($strings[$answer['hash']])) {
            $result['stale'][] = $answer['hash'];
            continue;
        }

        $string = $strings[$answer['hash']];
        $string_id = (int) $string['id'];
        $item = db_item("SELECT status, error FROM translation_job_items WHERE job_id = '$job_id' AND string_id = '$string_id' LIMIT 1");

        if (!is_array($item)) {
            $result['stale'][] = $answer['hash'];
            continue;
        }

        if ($item['status'] !== 'waiting') {
            $result['skipped']++;
            continue;
        }

        if ($answer['skip']) {
            if (!$dry) {
                pg_tr_job_item_done($job_id, $string_id, 'skipped', ($answer['reason'] !== '') ? $answer['reason'] : 'skipped by the run');
            }

            $result['skipped']++;
            continue;
        }

        $accepted = $dry
            ? pg_tr_result_judge($string, $language, $answer['text'])
            : pg_tr_accept_result($string, $language, $answer['text'], 'claude', (int) $job['created_by']);

        if ($accepted['ok']) {
            if (!$dry) {
                pg_tr_job_item_done($job_id, $string_id, 'done');
            }

            $result['written']++;
            continue;
        }

        // A refused answer is asked once more, with the reason beside the
        // item; the second refusal gives the item up.
        if ((string) $item['error'] === '') {
            if (!$dry) {
                db("UPDATE translation_job_items SET error = '" . e(mb_substr((string) $accepted['error'], 0, 255)) . "'
                    WHERE job_id = '$job_id' AND string_id = '$string_id' AND status = 'waiting'");
            }

            $result['rejected'][] = array('hash' => $answer['hash'], 'reason' => (string) $accepted['error'], 'retry' => true);
        } else {
            if (!$dry) {
                pg_tr_job_item_done($job_id, $string_id, 'failed', $accepted['error']);
            }

            $result['rejected'][] = array('hash' => $answer['hash'], 'reason' => (string) $accepted['error'], 'retry' => false);
        }
    }

    api_dry_run_stop('updated', 'translation_job', array('id' => $job_id) + $result);

    pg_tr_job_close_if_complete($job_id);

    api_ok(array('job' => translate_api_job_present(translate_api_job_or_404($job_id))) + $result);
}

function translate_api_jobs_fail($params)
{
    translate_api_claude_guard();

    $job = translate_api_job_or_404($params['id']);

    if (!in_array($job['status'], array('queued', 'sent', 'running'), true)) {
        api_fail(409, 'closed', lang('This job is already closed.'));
    }

    api_dry_run_stop('failed', 'translation_job', array('id' => (int) $job['id']));

    pg_tr_job_fail($job['id'], (string) $params['reason']);

    api_ok(translate_api_job_present(translate_api_job_or_404($job['id'])));
}
