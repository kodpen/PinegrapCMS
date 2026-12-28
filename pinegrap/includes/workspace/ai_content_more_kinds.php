<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what an assistant proposes beside ai_campaign_kinds.php: a
 * glossary term saved or removed, a translation update started and a contact
 * group's members put in or taken out. The kinds are joined to ws_change_types() through
 * ws_ai_content_kinds(). Pinegrap AI proposes one with propose_change only
 * while its application holds the kind's permissions
 * (ws_ai_store_scope_refusal()); Claude and an application propose with
 * workspace.changes.propose. The person who asked applies it with their own
 * rights, through the function the Site API's route calls
 * (/translations/glossary, /translations/updates,
 * /contact-groups/{id}/members).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The permissions of the application each kind is read and written under:
 * the scopes of the Site API's routes. Pure.
 *
 * @return array kind => read, write
 */
function ws_ai_cm_scopes()
{
    $translations = array('read' => 'translations:read', 'write' => 'translations:write');

    return array(
        'glossary_term'         => $translations,
        'translation_update'    => $translations,
        'group_members' => array('read' => 'contact_groups:read', 'write' => 'contact_groups:write'),
    );
}

/**
 * The kinds this file adds to ws_change_types(). An update sends the texts
 * to an engine that may charge for them, and members who move are announced
 * and start flows: neither can be taken back, so every field of both is
 * tier 3 and ask_always keeps a channel agent of any tier from having one
 * applied at once.
 *
 * @param bool|null $ready the translation tables are there; null asks pg_tr_ready()
 * @return array kind => as ws_change_types() holds one
 */
function ws_ai_cm_kinds($ready = null)
{
    $kinds = array(
        'group_members' => array(
            'label'      => lang('Members of a Contact Group'),
            'area'       => 'contacts',
            'right'      => 'contacts',
            'tag'        => '',
            'scope'      => 'contact_groups:read',
            'table'      => 'contact_groups',
            'actions'    => array('update'),
            'names'      => array('name'),
            'fields'     => array(
                'add'    => array('ids', 'contact', lang('Into the group'), ''),
                'remove' => array('ids', 'contact', lang('Out of the group'), ''),
                'opt_in' => array('bool', 0, lang('E-mail Subscription'), ''),
            ),
            'tier3'      => array('add', 'remove', 'opt_in'),
            'ask_always' => true,
            'guide'      => 'id is the contact group\'s. add and remove take contact ids (search_records type contact), a contact in one of them only. opt_in goes with add and writes those contacts\' choice for this group\'s e-mail, so an unsubscribe is add with opt_in false; true only for a contact who agreed to it. A group filled by rules is refused',
        ),
    );

    if (($ready === null) ? !pg_tr_ready() : !$ready) {
        return $kinds;
    }

    return array(
        'glossary_term' => array(
            'label'    => lang('Glossary Term'),
            'area'     => 'translations',
            'right'    => '',
            'tag'      => '',
            'scope'    => 'translations:read',
            'table'    => 'translation_glossary',
            'actions'  => array('create', 'update', 'delete'),
            'required' => array('term'),
            'names'    => array('term'),
            'fields'   => array(
                'language'       => array('text', 16, lang('Language'), '__language'),
                'term'           => array('text', 255, lang('Term'), 'term', 'whole'),
                'translation'    => array('text', 255, lang('Translation to use'), 'translation', 'whole'),
                'keep'           => array('bool', 0, lang('Keep as written'), 'keep'),
                'case_sensitive' => array('bool', 0, lang('Match upper and lower case exactly'), 'case_sensitive'),
                'note'           => array('text', 255, lang('Note'), 'note'),
            ),
            'guide'    => 'What the engines follow in the texts sent to them from then on. A new one names language (a target language code) and translation, or keep true for a term left as written, which has no translation and may take language "all" for every language. On an update name keep first, then translation ("" for a term now kept)',
        ),
        'translation_update' => array(
            'label'      => lang('Translation Update'),
            'area'       => 'translations', 'hint' => 'translate the rest',
            'right'      => '',
            'tag'        => '',
            'scope'      => 'translations:read',
            'table'      => 'translation_jobs',
            'actions'    => array('create'),
            'required'   => array('language'),
            'fields'     => array(
                'language' => array('text', 16, lang('Language'), 'language'),
                'page_id'  => array('ids', 'page', lang('Page'), ''),
                'group'    => array('enum', array('catalog', 'services', 'events', 'shipping', 'lists', 'mails', 'forms', 'gallery', 'pictures', 'ui'), lang('Group'), ''),
            ),
            'tier3'      => array('language', 'page_id', 'group'),
            'ask_always' => true,
            'guide'      => 'Starts "Translate pending": reads the texts of a target language again and sends the ones without a translation to its engine. page_id for one page only, or group (catalog, services: bookable services, events: calendar events, shipping: shipping methods, lists: mailing lists, mails: automatic e-mails about an order, forms, gallery: albums and photos of the photo galleries, pictures, ui: the cookie window), not both; neither for the whole site',
        ),
    ) + $kinds;
}

/* ---------------------------------------------------------------------------
   Pure parts
   --------------------------------------------------------------------------- */

/**
 * What the glossary form would post for a term as it would stand: the
 * stored one with the change's fields over it. Pure.
 *
 * @param array|null $record
 * @param array      $values
 * @return array pg_tr_glossary_row() input
 */
function ws_ai_cm_glossary_input($record, $values)
{
    $input = array('language' => (string) ($record['__language'] ?? ''));

    foreach (array('term', 'translation', 'keep', 'case_sensitive', 'note') as $name) {
        $input[$name] = $record[$name] ?? '';
    }

    $input = array_intersect_key((array) $values, $input) + $input;
    $input['all_languages'] = ($input['language'] === 'all');

    return $input;
}

/**
 * Whether a term may take this change: the glossary form's rules, and what
 * the form drops in silence said instead (a kept term's translation, every
 * language for a translated term), so the card shows all that is written.
 * Pure but for lang().
 *
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return string why not, or ''
 */
function ws_ai_cm_glossary_refusal($action, $record, $values)
{
    if ($action === 'delete') {
        return '';
    }

    $input = ws_ai_cm_glossary_input($record, $values);

    if (!empty($input['keep']) && (trim((string) $input['translation']) !== '')) {
        return lang('A term kept as written has no translation. Leave the translation empty in the same change.');
    }

    if ($input['all_languages'] && empty($input['keep'])) {
        return lang('Only a term kept as written holds for every language.');
    }

    if ($input['language'] === '') {
        return lang(array('string' => '{var:1} is required', 'vars' => array('language')));
    }

    return pg_tr_glossary_row($input)['error'];
}

/**
 * Whether a members change does anything, and its choice goes with a contact
 * put in, in a group that keeps one. Pure but for lang().
 *
 * @param array     $changes      who would move (pg_contact_group_member_changes())
 * @param bool|null $opt_in       null when not given
 * @param int       $subscription contact_groups.email_subscription
 * @param int[]     $add
 * @return string why not, or ''
 */
function ws_ai_cm_members_refusal($changes, $opt_in, $subscription, $add)
{
    if (($opt_in !== null) && empty($add)) {
        return lang('opt_in goes with add: it is the choice of the contacts put into the group.');
    }

    if (($opt_in !== null) && ((int) $subscription !== 1)) {
        return lang('This contact group takes no e-mail subscriptions, so it keeps no choice.');
    }

    return (empty($changes['add']) && empty($changes['remove']) && ($opt_in === null))
        ? lang('Nothing in it differs from what the record holds now.')
        : '';
}

/**
 * The scope of an update in the Translations screen's spelling. Pure.
 *
 * @param array $values page_id, group
 * @return string page:<id> | group:<name> | all
 */
function ws_ai_cm_update_scope($values)
{
    $page = (int) (((array) ($values['page_id'] ?? array()))[0] ?? 0);

    if ($page > 0) {
        return 'page:' . $page;
    }

    return ((string) ($values['group'] ?? '') !== '') ? 'group:' . $values['group'] : 'all';
}

/* ---------------------------------------------------------------------------
   Rights and checks
   --------------------------------------------------------------------------- */

/**
 * ws_change_allowed() for this file's kinds (the kind's right is asked
 * before): null for another kind. The translations: roles 0 to 2, as the
 * Translations screen and translate_owner_scopes(); a group's members:
 * whoever may change the group.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $record_id
 * @return bool|null
 */
function ws_ai_cm_allowed($viewer, $type, $record_id = 0)
{
    if (!isset(ws_ai_cm_scopes()[$type])) {
        return null;
    }

    return ($type === 'group_members') ? ws_ai_campaign_allowed($viewer, 'contact_group', $record_id) : ((int) ($viewer['role'] ?? 9) <= 2);
}

/**
 * ws_change_check() for this file's kinds: asked when the change is
 * proposed and again by each writer before it writes.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return string why not, or ''
 */
function ws_ai_cm_check($viewer, $type, $action, $record, $values)
{
    $values = (array) $values;

    if (ws_ai_cm_allowed($viewer, $type, is_array($record) ? (int) $record['id'] : 0) !== true) {
        return lang('Access denied.');
    }

    if (($action !== 'create') && !is_array($record)) {
        return lang('Record not found.');
    }

    if ($type === 'group_members') {
        return ws_ai_cm_members_read($viewer, $record, $values)['error'];
    }

    pg_tr_load();

    if ($type === 'glossary_term') {
        return ws_ai_cm_glossary_check($action, $record, $values);
    }

    return ws_ai_cm_update_check($values);
}

/**
 * Why a target language's code is refused, or ''.
 *
 * @param string $code
 * @return string
 */
function ws_ai_cm_language_refusal($code)
{
    return (!pg_tr_language_row($code) || ($code === pg_tr_source_language()))
        ? lang('The language is not one of the site\'s target languages.') : '';
}

/**
 * ws_ai_cm_glossary_refusal(), then what the tables say: a language of the
 * site's, and no other row with the same term.
 *
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return string why not, or ''
 */
function ws_ai_cm_glossary_check($action, $record, $values)
{
    $refusal = ws_ai_cm_glossary_refusal($action, $record, $values);

    if (($refusal !== '') || ($action === 'delete')) {
        return $refusal;
    }

    $row = pg_tr_glossary_row(ws_ai_cm_glossary_input($record, $values))['row'];
    $refusal = ($row['language'] !== '') ? ws_ai_cm_language_refusal($row['language']) : '';

    if ($refusal !== '') {
        return $refusal;
    }

    $same = pg_tr_glossary_repeat($row, is_array($record) ? (int) $record['id'] : 0);

    return ($same === null) ? ''
        : lang(array('string' => 'The term "{var:1}" is already in the glossary. Edit that term instead.', 'vars' => array($same['term']))) . ' (#' . (int) $same['id'] . ')';
}

/**
 * Whether an update may be started: a target language whose engine takes
 * texts here, one page of the site or one group, and no update of the same
 * scope still open. Nothing is read off the pages.
 *
 * @param array $values
 * @return string why not, or ''
 */
function ws_ai_cm_update_check($values)
{
    $language = (string) ($values['language'] ?? '');
    $refusal = ws_ai_cm_language_refusal($language);

    if ($refusal !== '') {
        return $refusal;
    }

    if (!empty($values['page_id']) && ((string) ($values['group'] ?? '') !== '')) {
        return lang('Send page_id or group, not both.');
    }

    if (count((array) ($values['page_id'] ?? array())) > 1) {
        return lang('page_id is one page.');
    }

    $engine = (string) pg_tr_language_row($language)['engine'];
    $refusal = pg_tr_update_refusal($engine, pg_tr_engine($engine));

    if ($refusal !== null) {
        return $refusal[1];
    }

    $scope = ws_ai_cm_update_scope($values);

    if ((strpos($scope, 'page:') === 0)
        && !db_value("SELECT page.page_id FROM page WHERE page.page_id = '" . (int) substr($scope, 5) . "'" . pg_designer_not_binned_sql() . " LIMIT 1")) {
        return lang('Record not found.');
    }

    return (pg_tr_update_open($language, $scope) > 0) ? lang('An update of these texts is still running. Wait for it to end.') : '';
}

/**
 * A members change read against the group as it is now.
 *
 * @param array $viewer
 * @param array $record the group
 * @param array $values add, remove, opt_in
 * @return array error, changes, add, opt_in (the column value, null for none)
 */
function ws_ai_cm_members_read($viewer, $record, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/audience_doors.php');

    $add = array_map('intval', (array) ($values['add'] ?? array()));
    $opt_in = $values['opt_in'] ?? null;

    if (pg_audience_group_is_dynamic((int) $record['id'])) {
        return array('error' => pg_audience_door_message());
    }

    $checked = pg_contact_group_members_check($viewer, (int) $record['id'], $add, array_map('intval', (array) ($values['remove'] ?? array())));
    $error = ($checked['error'] !== '') ? $checked['error']
        : ws_ai_cm_members_refusal($checked['changes'], $opt_in, (int) $record['email_subscription'], $add);

    return array('error' => $error, 'changes' => $checked['changes'], 'add' => $add,
        'opt_in' => pg_contact_group_opt_in_choice($opt_in, (int) $record['email_subscription'], $add));
}

/* ---------------------------------------------------------------------------
   Showing
   --------------------------------------------------------------------------- */

/**
 * A stored term as a change reads it: '' in the language column is every
 * language, given as "all". Pure.
 *
 * @param string $type
 * @param array  $row
 * @return array
 */
function ws_ai_cm_record_of($type, $row)
{
    if ($type === 'glossary_term') {
        $row['__language'] = ((string) ($row['language'] ?? '') === '') ? 'all' : (string) $row['language'];
    }

    return $row;
}

/**
 * A language by its name and a group of texts as the Translations screen
 * names it; null for the rest (ws_change_show()).
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @return string|null
 */
function ws_ai_cm_show($type, $name, $value)
{
    if (!in_array($type, array('glossary_term', 'translation_update'), true) || !is_string($value)) {
        return null;
    }

    if ($name === 'language') {
        pg_tr_load();

        return ($value === 'all') ? lang('Every language') : pg_tr_language_label($value);
    }

    if ($name === 'group') {
        pg_tr_load();

        return (string) (pg_tr_owner_groups()[$value]['label'] ?? $value);
    }

    return null;
}

/* ---------------------------------------------------------------------------
   Writers
   --------------------------------------------------------------------------- */

/**
 * A glossary term added, changed or removed, as the Glossary tab and
 * /translations/glossary do it (includes/translate/glossary.php).
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_glossary_term($viewer, $action, $record, $values)
{
    $id = is_array($record) ? (int) $record['id'] : 0;
    $refusal = ws_ai_cm_check($viewer, 'glossary_term', $action, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => $id);
    }

    pg_tr_load();

    if ($action === 'delete') {
        pg_tr_glossary_delete($id);
        ws_change_log(pg_tr_glossary_log_text($record, true));

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    $row = pg_tr_glossary_row(ws_ai_cm_glossary_input($record, $values))['row'];
    $id = pg_tr_glossary_save($row, $id);

    if ($id <= 0) {
        return array('ok' => false, 'error' => lang('The term could not be saved.'), 'id' => 0);
    }

    ws_change_log(pg_tr_glossary_log_text($row));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * A translation update started, as "Translate pending" and
 * POST /translations/updates do it. With nothing left to translate none is
 * made, and the answer says so.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_translation_update($viewer, $action, $record, $values)
{
    $refusal = ws_ai_cm_check($viewer, 'translation_update', $action, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => 0);
    }

    pg_tr_load();
    $started = pg_tr_update((string) $values['language'], ws_ai_cm_update_scope($values), (int) $viewer['id']);

    if (!$started['ok'] || empty($started['job_id'])) {
        return array('ok' => false, 'error' => !$started['ok'] ? (string) $started['error'] : lang('Every text already has a translation: nothing was sent.'), 'id' => 0);
    }

    ws_change_log(lang(array('string' => 'translations were updated ({var:1}, {var:2} text(s) sent)', 'vars' => array((string) $values['language'], $started['pending']))));

    return array('ok' => true, 'error' => '', 'id' => (int) $started['job_id']);
}

/**
 * Contacts put into a group and taken out, as the contact screen and
 * POST /contact-groups/{id}/members do it.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_group_members($viewer, $action, $record, $values)
{
    $id = is_array($record) ? (int) $record['id'] : 0;
    $refusal = ws_ai_cm_check($viewer, 'group_members', $action, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => $id);
    }

    $read = ws_ai_cm_members_read($viewer, $record, $values);

    if (!pg_contact_group_members_write($record, $read['changes'], $read['add'], $read['opt_in'])) {
        return array('ok' => false, 'error' => lang('The contact group could not be saved.'), 'id' => $id);
    }

    ws_change_log(lang(array('string' => 'Members of contact group ({var:1}) were changed in the Workspace.', 'vars' => array((string) $record['name']))));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/* ---------------------------------------------------------------------------
   Reading: search_records and read_record (record_ai_site.php)
   --------------------------------------------------------------------------- */

/**
 * The kinds search_records reads of this file. A contact group is read by
 * ai_campaign_kinds.php; its id stands for its members too
 * (ws_ai_content_rows()).
 *
 * @return array kind => label, scope
 */
function ws_ai_cm_read_kinds()
{
    return pg_tr_ready() ? array('glossary_term' => array('label' => 'Glossary terms', 'scope' => 'translations:read')) : array();
}

/**
 * Glossary terms by a number (the id) or a word of the term or its
 * translation, newest first. Marking them read is the caller's.
 *
 * @param string $try
 * @param int    $id  one row by id
 * @param int    $max
 * @return array[]
 */
function ws_ai_cm_rows($try, $id, $max)
{
    $try = trim((string) $try);
    $like = "'%" . e(escape_like($try)) . "%'";
    $where = ($id > 0) ? "id = '" . (int) $id . "'" : (ctype_digit($try) ? "id = '" . (int) $try . "'"
        : (($try !== '') ? "(term LIKE " . $like . " OR translation LIKE " . $like . ")" : '1 = 1'));

    return array_map(function ($row) {
        return array_merge($row, array('keep' => ((int) $row['keep'] === 1), 'case_sensitive' => ((int) $row['case_sensitive'] === 1)));
    }, (array) db_items("SELECT id, IF(language = '', 'all', language) AS language, term, translation, keep, case_sensitive, note
        FROM translation_glossary WHERE " . $where . " ORDER BY id DESC LIMIT " . (int) $max));
}
