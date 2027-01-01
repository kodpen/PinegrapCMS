<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Courses screen's side of courses (view_courses.php, edit_course.php):
 * who may open it, a course's input read and checked, its save with its
 * lessons, the problems a course is named with (a folder that is not
 * private, a lesson whose page left the folder), the learners list with
 * its CSV file, and a member's progress reset.
 *
 * The rules of an open lesson and the progress writers are in
 * includes/fn/courses.php; this file only reads and edits the course rows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The longest number of days a lesson may wait after enrolment (ten years).
const PG_COURSE_OPEN_DAYS_MAX = 3650;

// The most lessons one course holds.
const PG_COURSE_LESSONS_MAX = 500;

/**
 * Whether a panel user may open the Courses screen: managers and above,
 * who already manage folder access and members.
 *
 * @param array $user validate_user()
 * @return bool
 */
function pg_course_staff_allowed(array $user)
{
    return isset($user['role']) && ((int) $user['role'] < 3);
}

/**
 * Reads a course and its lessons from a posted form and checks them. Pure.
 *
 * Lessons come as parallel lists (lesson_id[], lesson_page[],
 * lesson_days[], lesson_quiz[], lesson_score[]) in the order shown; a row
 * without a page is skipped. A quiz lesson needs a score from 1 to 100; a
 * lesson without a quiz keeps 0.
 *
 * @param array $post
 * @return array course (name, folder_id, classroom_page_id, in_order,
 *               certificate), lessons (id, page_id, sort_order, open_days,
 *               quiz_page_id, quiz_pass_score), errors (field => message)
 */
function pg_course_input(array $post)
{
    $name = trim(preg_replace('/\s+/u', ' ', (string) ($post['name'] ?? '')));
    $course = array(
        'name'              => mb_substr($name, 0, 255),
        'folder_id'         => max(0, (int) ($post['folder_id'] ?? 0)),
        'classroom_page_id' => max(0, (int) ($post['classroom_page_id'] ?? 0)),
        'in_order'          => empty($post['in_order']) ? 0 : 1,
        'certificate'       => empty($post['certificate']) ? 0 : 1,
    );
    $errors = array();

    if ($course['name'] === '') {
        $errors['name'] = lang('Give the course a name.');
    }

    if ($course['folder_id'] === 0) {
        $errors['folder_id'] = lang('Choose the private folder the course\'s product opens.');
    }

    $pages = array_values((array) ($post['lesson_page'] ?? array()));
    $ids = array_values((array) ($post['lesson_id'] ?? array()));
    $days = array_values((array) ($post['lesson_days'] ?? array()));
    $quizzes = array_values((array) ($post['lesson_quiz'] ?? array()));
    $scores = array_values((array) ($post['lesson_score'] ?? array()));
    $lessons = array();
    $seen = array();

    foreach ($pages as $i => $page) {
        $page_id = (int) $page;

        if ($page_id <= 0) {
            continue;
        }

        if (isset($seen[$page_id])) {
            $errors['lessons'] = lang('A page can be one lesson only.');
            continue;
        }

        $seen[$page_id] = true;
        $open_days = trim((string) ($days[$i] ?? '0'));
        $quiz_page_id = max(0, (int) ($quizzes[$i] ?? 0));
        $score = trim((string) ($scores[$i] ?? ''));

        if (($open_days !== '') && (!ctype_digit($open_days) || ((int) $open_days > PG_COURSE_OPEN_DAYS_MAX))) {
            $errors['lessons'] = lang(array('string' => 'Days after enrolment are a whole number from 0 to {var:1}.', 'vars' => array(PG_COURSE_OPEN_DAYS_MAX)));
        }

        if (($quiz_page_id > 0) && (!ctype_digit($score) || ((int) $score < 1) || ((int) $score > 100))) {
            $errors['lessons'] = lang('A quiz lesson needs a score from 1 to 100.');
        }

        $lessons[] = array(
            'id'              => max(0, (int) ($ids[$i] ?? 0)),
            'page_id'         => $page_id,
            'sort_order'      => count($lessons) + 1,
            'open_days'       => min(PG_COURSE_OPEN_DAYS_MAX, (int) $open_days),
            'quiz_page_id'    => $quiz_page_id,
            'quiz_pass_score' => ($quiz_page_id > 0) ? min(100, max(0, (int) $score)) : 0,
        );
    }

    if (count($lessons) > PG_COURSE_LESSONS_MAX) {
        $errors['lessons'] = lang(array('string' => 'A course holds at most {var:1} lessons.', 'vars' => array(PG_COURSE_LESSONS_MAX)));
    }

    return array('course' => $course, 'lessons' => $lessons, 'errors' => $errors);
}

/**
 * One row of the course editor's lessons table. Every row posts one value to
 * each of the five parallel lists pg_course_input() reads: a browser leaves a
 * disabled field out of the post, so the score of a lesson without a quiz is
 * read-only and empty, never disabled, or the scores after it would shift onto
 * the wrong rows. Pure but for lang().
 *
 * @param array  $lesson       id, page_id, open_days, quiz_page_id, quiz_pass_score
 * @param string $page_options the page select's options (markup)
 * @param string $quiz_options the quiz select's options (markup)
 * @return string
 */
function pg_course_lesson_row_html(array $lesson, $page_options, $quiz_options)
{
    $quiz = (int) $lesson['quiz_page_id'] > 0;

    return '<tr data-pg-course-lesson>
        <td class="pg-text-meta fg-secondary pg-tabular align-middle" data-pg-course-number></td>
        <td class="pg-course-cell-page" data-label="' . h(lang('Lesson page')) . '"><input type="hidden" name="lesson_id[]" value="' . (int) $lesson['id'] . '" />
            <select name="lesson_page[]" class="pg-input pg-input-sm" aria-label="' . h(lang('Lesson page')) . '" data-pg-course-page>' . $page_options . '</select></td>
        <td class="pg-course-cell-days" data-label="' . h(lang('Opens after')) . '"><span class="pg-input pg-input-sm"><input type="text" name="lesson_days[]" inputmode="numeric" maxlength="4" class="text-end" value="' . (int) $lesson['open_days'] . '" aria-label="' . h(lang('Opens after')) . '" /><span class="pg-input-end">' . h(lang('days')) . '</span></span></td>
        <td class="pg-course-cell-quiz" data-label="' . h(lang('Quiz to pass')) . '"><select name="lesson_quiz[]" class="pg-input pg-input-sm" aria-label="' . h(lang('Quiz to pass')) . '" data-pg-course-quiz>' . $quiz_options . '</select></td>
        <td class="pg-course-cell-score" data-label="' . h(lang('Score needed')) . '"><span class="pg-input pg-input-sm"><input type="text" name="lesson_score[]" inputmode="numeric" maxlength="3" class="text-end" value="' . ($quiz ? (int) $lesson['quiz_pass_score'] : '') . '" aria-label="' . h(lang('Score needed')) . '"' . ($quiz ? '' : ' readonly tabindex="-1" aria-disabled="true"') . ' data-pg-course-score /><span class="pg-input-end">%</span></span></td>
        <td class="pg-course-cell-actions text-end text-nowrap">
            <button type="button" class="pg-icon-button pg-icon-button-sm no-submit" data-pg-course-move="-1" aria-label="' . h(lang('Move up')) . '"><i class="bi bi-arrow-up" aria-hidden="true"></i></button>
            <button type="button" class="pg-icon-button pg-icon-button-sm no-submit" data-pg-course-move="1" aria-label="' . h(lang('Move down')) . '"><i class="bi bi-arrow-down" aria-hidden="true"></i></button>
            <button type="button" class="pg-icon-button pg-icon-button-sm no-submit" data-pg-course-remove aria-label="' . h(lang('Remove lesson')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </td>
    </tr>';
}

/**
 * The problems a course is named with on the Courses screen. Pure.
 *
 * @param array  $course       a course row (folder_id, classroom_page_id)
 * @param string $folder_access the folder's access type, '' for a folder that is gone
 * @param array  $lessons      the course's lessons (id, page_id)
 * @param array  $page_folders page_id => its folder id, for the lessons' and the classroom's pages
 * @param array|null $quizzes  page_id => name of the quiz forms (pg_course_quiz_pages()),
 *                             null when they were not read
 * @param array  $off_site     archived (the folder is archived or in the Recycle
 *                             Bin) and drafts (the ids of the pages that are drafts)
 * @return array list of code ('folder_gone', 'folder_not_private',
 *               'folder_archived', 'no_lessons', 'no_classroom',
 *               'classroom_draft', 'classroom_outside', 'lesson_draft',
 *               'lesson_outside', 'quiz_gone', 'quiz_draft') and page_id
 */
function pg_course_problems(array $course, $folder_access, array $lessons, array $page_folders, $quizzes = null, array $off_site = array())
{
    $drafts = array_map('intval', $off_site['drafts'] ?? array());
    $folder_id = (int) ($course['folder_id'] ?? 0);
    $problems = array();

    if ((string) $folder_access === '') {
        $problems[] = array('code' => 'folder_gone', 'page_id' => 0);
    } elseif ((string) $folder_access !== 'private') {
        $problems[] = array('code' => 'folder_not_private', 'page_id' => 0);
    }

    // Every page of such a folder answers "archived" to a member.
    if (((string) $folder_access !== '') && !empty($off_site['archived'])) {
        $problems[] = array('code' => 'folder_archived', 'page_id' => 0);
    }

    if (!$lessons) {
        $problems[] = array('code' => 'no_lessons', 'page_id' => 0);
    }

    $classroom = (int) ($course['classroom_page_id'] ?? 0);

    if ($classroom === 0) {
        $problems[] = array('code' => 'no_classroom', 'page_id' => 0);
    } elseif (in_array($classroom, $drafts, true)) {
        $problems[] = array('code' => 'classroom_draft', 'page_id' => $classroom);
    } elseif (!pg_course_lesson_in_folder($page_folders[$classroom] ?? 0, $folder_id)) {
        $problems[] = array('code' => 'classroom_outside', 'page_id' => $classroom);
    }

    foreach ($lessons as $lesson) {
        $page_id = (int) $lesson['page_id'];

        if (in_array($page_id, $drafts, true)) {
            $problems[] = array('code' => 'lesson_draft', 'page_id' => $page_id);
        } elseif (!pg_course_lesson_in_folder($page_folders[$page_id] ?? 0, $folder_id)) {
            $problems[] = array('code' => 'lesson_outside', 'page_id' => $page_id);
        }

        // A quiz page whose form is no longer a quiz, or that was deleted or
        // sent to the Recycle Bin, never gives a score, so the lesson can never be done.
        $quiz_page_id = (int) ($lesson['quiz_page_id'] ?? 0);

        if (is_array($quizzes) && ($quiz_page_id > 0) && !isset($quizzes[$quiz_page_id])) {
            $problems[] = array('code' => 'quiz_gone', 'page_id' => $page_id);
        } elseif (($quiz_page_id > 0) && in_array($quiz_page_id, $drafts, true)) {
            $problems[] = array('code' => 'quiz_draft', 'page_id' => $page_id);
        }
    }

    return $problems;
}

/**
 * A problem said in a sentence.
 *
 * @param array  $problem   from pg_course_problems()
 * @param string $page_name the page it names, '' for none
 * @return string
 */
function pg_course_problem_text(array $problem, $page_name)
{
    $page_name = ((string) $page_name !== '') ? (string) $page_name : lang('a deleted page');

    switch ($problem['code']) {
        case 'folder_gone':
            return lang('Its folder was deleted: no lesson is closed.');
        case 'folder_not_private':
            return lang('Its folder is not private: no lesson is closed.');
        case 'folder_archived':
            return lang('Its folder is archived or in the Recycle Bin: members cannot open its pages.');
        case 'classroom_draft':
            return lang(array('string' => 'The classroom page "{var:1}" is a draft: members cannot open it.', 'vars' => array($page_name)));
        case 'lesson_draft':
            return lang(array('string' => 'The lesson "{var:1}" is a draft: members cannot open it.', 'vars' => array($page_name)));
        case 'quiz_draft':
            return lang(array('string' => 'The quiz of the lesson "{var:1}" is a draft: members cannot take it.', 'vars' => array($page_name)));
        case 'no_lessons':
            return lang('It has no lessons yet.');
        case 'no_classroom':
            return lang('It has no classroom page: a closed lesson shows its notice on a page of its own.');
        case 'classroom_outside':
            return lang(array('string' => 'The classroom page "{var:1}" is not in the course\'s folder.', 'vars' => array($page_name)));
        case 'lesson_outside':
            return lang(array('string' => 'The lesson "{var:1}" left the course\'s folder: it is not closed.', 'vars' => array($page_name)));
        case 'quiz_gone':
            return lang(array('string' => 'The quiz of the lesson "{var:1}" is no longer a quiz form: no member can complete the lesson.', 'vars' => array($page_name)));
    }

    return '';
}

/**
 * Whether a problem keeps the course from closing any lesson (rather than
 * only one lesson, or nothing). Pure.
 *
 * @param array $problem
 * @return bool
 */
function pg_course_problem_blocks(array $problem)
{
    return in_array($problem['code'], array('folder_gone', 'folder_not_private'), true);
}

/**
 * The folders a course can sit on: every folder whose access, its own or
 * inherited, is private, by name.
 *
 * @return array folder_id => folder name
 */
function pg_course_folder_options()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');
    $out = array();

    foreach ((array) db_items("SELECT folder_id, folder_name FROM folder WHERE folder_id > 0" . pg_folders_hidden_sql('folder_id') . " ORDER BY folder_name ASC") as $row) {
        if (get_access_control_type($row['folder_id']) === 'private') {
            $out[(int) $row['folder_id']] = pg_row_own_name((string) $row['folder_name'], $row['folder_id']);
        }
    }

    return $out;
}

/**
 * The folders the course editor's select offers: the private folders, then
 * the course's stored folder when it still exists but is no longer private
 * (its access was changed after the course was made), named as such, so
 * the select shows the folder the summary speaks of instead of "Choose a
 * folder" and a save of the course is not refused for a folder it never
 * changed. Pure but for lang().
 *
 * @param array       $folders   pg_course_folder_options()
 * @param int         $keep_id   the course's stored folder, 0 for none
 * @param string|null $keep_name its name, null for a folder that is gone
 * @return array folder_id => label
 */
function pg_course_folder_choices(array $folders, $keep_id, $keep_name)
{
    $keep_id = (int) $keep_id;

    if (($keep_id > 0) && ($keep_name !== null) && !isset($folders[$keep_id])) {
        $folders[$keep_id] = lang(array('string' => '{var:1} (not private)', 'vars' => array((string) $keep_name)));
    }

    return $folders;
}

/**
 * The pages a course's lessons are chosen from: the pages right in the
 * private folders, with their folder, and the pages the course already
 * uses wherever they sit now, so a lesson whose page left the folder still
 * shows its page instead of an empty choice that a save would drop.
 *
 * @param array $folder_ids
 * @param array $page_ids pages kept on offer whatever their folder
 * @return array rows: page_id, folder_id, name (title, else page name)
 */
function pg_course_folder_pages(array $folder_ids, array $page_ids = array())
{
    $folder_ids = array_values(array_filter(array_map('intval', $folder_ids)));
    $page_ids = array_values(array_filter(array_map('intval', $page_ids)));
    $where = array();

    if ($folder_ids) {
        $where[] = "(page_folder IN (" . implode(',', $folder_ids) . "))";
    }

    if ($page_ids) {
        $where[] = "(page_id IN (" . implode(',', $page_ids) . "))";
    }

    if (!$where) {
        return array();
    }

    $rows = db_items(
        "SELECT page_id, page_folder AS folder_id, page_name, page_title
        FROM page
        WHERE " . implode(' OR ', $where) . "
        ORDER BY page_name ASC");

    $out = array();

    foreach ((array) $rows as $row) {
        $title = trim((string) $row['page_title']);
        $out[] = array(
            'page_id'   => (int) $row['page_id'],
            'folder_id' => (int) $row['folder_id'],
            'name'      => ($title !== '') ? $title : pg_row_own_name((string) $row['page_name'], $row['page_id']),
        );
    }

    return $out;
}

/**
 * The columns that name the page an e-mail is drawn from, table => columns.
 * No column says so of the page itself.
 *
 * @return array
 */
function pg_course_mail_page_columns()
{
    return array(
        'custom_form_pages'   => array('submitter_email_page_id', 'administrator_email_page_id'),
        'order_preview_pages' => array('order_receipt_email_page_id'),
        'express_order_pages' => array('order_receipt_email_page_id'),
        'products'            => array('email_page', 'gift_card_email_page_id', 'recurring_profile_disabled_email_page_id'),
        'page'                => array('comments_submitter_email_page_id', 'comments_watcher_email_page_id'),
        'config'              => array('membership_expiration_warning_email_page_id', 'ecommerce_reward_program_email_page_id'),
        'email_campaigns'     => array('page_id'),
    );
}

/**
 * The pages a widget's stored settings name as its e-mail pages: the
 * settings that end in "_email_page_id". Pure.
 *
 * @param string $config shared_components.system_region_config
 * @return array page ids
 */
function pg_course_mail_page_ids_of_config($config)
{
    $ids = array();

    foreach ((array) json_decode((string) $config, true) as $key => $value) {
        if ((substr((string) $key, -14) === '_email_page_id') && is_scalar($value) && ((int) $value > 0)) {
            $ids[] = (int) $value;
        }
    }

    return $ids;
}

/**
 * The pages an e-mail is drawn from, as forms, orders, products, comments,
 * the site's settings, campaigns and widgets name them.
 *
 * @return array page ids
 */
function pg_course_mail_page_ids()
{
    $reads = array();

    foreach (pg_course_mail_page_columns() as $table => $columns) {
        foreach ($columns as $column) {
            $reads[] = "SELECT " . $column . " AS page_id FROM " . $table . " WHERE " . $column . " > 0";
        }
    }

    $ids = array_map('intval', (array) db_values(implode(' UNION ', $reads)));

    foreach ((array) db_values("SELECT system_region_config FROM shared_components WHERE system_region_config LIKE '%\\_email\\_page\\_id%'") as $config) {
        $ids = array_merge($ids, pg_course_mail_page_ids_of_config($config));
    }

    return array_values(array_unique($ids));
}

/**
 * The pages offered as a course's classroom page: those of
 * pg_course_folder_pages() without the pages an e-mail is drawn from; the
 * one already chosen stays. Pure.
 *
 * @param array $pages    rows with page_id
 * @param array $mail_ids pg_course_mail_page_ids()
 * @param int   $chosen
 * @return array rows
 */
function pg_course_classroom_pages(array $pages, array $mail_ids, $chosen)
{
    return array_values(array_filter($pages, function ($page) use ($mail_ids, $chosen) {
        return ((int) $page['page_id'] === (int) $chosen) || !in_array((int) $page['page_id'], $mail_ids, true);
    }));
}

/**
 * The quiz form pages a lesson can ask to pass: pages whose custom form has
 * quiz on, those in the Recycle Bin left out.
 *
 * @return array page_id => page name
 */
function pg_course_quiz_pages()
{
    if (!pg_schema_has('custom_form_pages', 'quiz')) {
        return array();
    }

    $out = array();
    $rows = db_items(
        "SELECT page.page_id, page.page_name
        FROM custom_form_pages
        INNER JOIN page ON page.page_id = custom_form_pages.page_id
        WHERE custom_form_pages.quiz = '1'" . (function_exists('pg_designer_not_binned_sql') ? pg_designer_not_binned_sql('page.page_folder') : '') . "
        ORDER BY page.page_name ASC");

    foreach ((array) $rows as $row) {
        $out[(int) $row['page_id']] = pg_row_own_name((string) $row['page_name'], $row['page_id']);
    }

    return $out;
}

/**
 * The quizzes a lesson's select offers: the quiz forms, then each quiz the
 * course's lessons already ask that is not one of them any more (its form's
 * quiz was switched off, or its page deleted), so the select shows the
 * stored quiz instead of "No quiz" and a save does not drop it unseen.
 * Pure but for lang().
 *
 * @param array $quizzes  pg_course_quiz_pages()
 * @param array $pages    page_id => page name of the kept pages that still exist
 * @param array $keep_ids the quiz pages the lessons ask
 * @return array page_id => name
 */
function pg_course_quiz_choices(array $quizzes, array $pages, array $keep_ids)
{
    $out = $quizzes;

    foreach ($keep_ids as $page_id) {
        $page_id = (int) $page_id;

        if (($page_id > 0) && !isset($out[$page_id])) {
            $out[$page_id] = isset($pages[$page_id]) ? (string) $pages[$page_id] : lang('a deleted page');
        }
    }

    return $out;
}

/**
 * The names of pages, for the quizzes kept on offer.
 *
 * @param array $page_ids
 * @return array page_id => page name (a missing page is left out)
 */
function pg_course_page_names(array $page_ids)
{
    $page_ids = array_values(array_unique(array_filter(array_map('intval', $page_ids))));

    if (!$page_ids) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT page_id, page_name FROM page WHERE page_id IN (" . implode(',', $page_ids) . ")") as $row) {
        $out[(int) $row['page_id']] = pg_row_own_name((string) $row['page_name'], $row['page_id']);
    }

    return $out;
}

/**
 * The folder each page sits in.
 *
 * @param array $page_ids
 * @return array page_id => folder id (a missing page is left out)
 */
function pg_course_page_folders(array $page_ids)
{
    $page_ids = array_values(array_unique(array_filter(array_map('intval', $page_ids))));

    if (!$page_ids) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT page_id, page_folder FROM page WHERE page_id IN (" . implode(',', $page_ids) . ")") as $row) {
        $out[(int) $row['page_id']] = (int) $row['page_folder'];
    }

    return $out;
}

/**
 * The names pages have as lessons, as _pg_course_lesson_name() says one: the
 * page's title, else its page name.
 *
 * @param array $page_ids
 * @return array page_id => name (a missing page is left out)
 */
function pg_course_lesson_names(array $page_ids)
{
    $page_ids = array_values(array_unique(array_filter(array_map('intval', $page_ids))));

    if (!$page_ids) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT page_id, page_name, page_title FROM page WHERE page_id IN (" . implode(',', $page_ids) . ")") as $row) {
        $title = trim((string) $row['page_title']);
        $out[(int) $row['page_id']] = ($title !== '') ? $title : pg_row_own_name((string) $row['page_name'], $row['page_id']);
    }

    return $out;
}

/**
 * The pages a course's problems are looked for in: its lessons' pages,
 * their quizzes and the classroom. Pure.
 *
 * @param array $course  a course row
 * @param array $lessons its lessons
 * @return array page ids
 */
function pg_course_problem_pages(array $course, array $lessons)
{
    $page_ids = array_merge(array_column($lessons, 'page_id'), array_column($lessons, 'quiz_page_id'));
    $page_ids[] = (int) $course['classroom_page_id'];

    return array_values(array_unique(array_filter(array_map('intval', $page_ids))));
}

/**
 * What the problems of some courses are found from, read once for all of
 * them.
 *
 * @param array $courses course rows
 * @param array $lessons course id => its lessons
 * @return array folders (folder id => archived, a folder that is gone left
 *               out), page_folders (page id => folder id), drafts (page id =>
 *               true, the pages in the drafts folder)
 */
function pg_course_problem_reads(array $courses, array $lessons)
{
    $folders = array();
    $page_ids = array();

    foreach ($courses as $course) {
        foreach (pg_course_problem_pages($course, $lessons[(int) $course['id']] ?? array()) as $page_id) {
            $page_ids[] = $page_id;
        }
    }

    $folder_ids = array_values(array_unique(array_filter(array_map('intval', array_column($courses, 'folder_id')))));

    if ($folder_ids) {
        foreach ((array) db_items("SELECT folder_id, folder_archived FROM folder WHERE folder_id IN (" . implode(',', $folder_ids) . ")") as $row) {
            $folders[(int) $row['folder_id']] = (bool) $row['folder_archived'];
        }
    }

    $page_folders = pg_course_page_folders($page_ids);

    return array(
        'folders'      => $folders,
        'page_folders' => $page_folders,
        // A draft made in the course's folder and one moved into the drafts by
        // hand are both off the site; where it goes back to is not asked.
        'drafts'       => array_fill_keys(array_keys(pg_course_draft_homes($page_folders)), true),
    );
}

/**
 * A course's problems read from the database.
 *
 * @param array      $course  a course row
 * @param array      $lessons its lessons
 * @param array|null $reads   pg_course_problem_reads() of the courses of a
 *                            list, null to read this course's own
 * @return array from pg_course_problems()
 */
function pg_course_read_problems(array $course, array $lessons, $reads = null)
{
    if ($reads === null) {
        $reads = pg_course_problem_reads(array($course), array((int) $course['id'] => $lessons));
    }

    $folder_id = (int) $course['folder_id'];
    $exists = isset($reads['folders'][$folder_id]);
    $pages = array_fill_keys(pg_course_problem_pages($course, $lessons), true);
    // The quiz forms, read once for the whole Courses list; not read on a
    // site whose forms have no quiz column (no lesson can ask a quiz there).
    static $quizzes = false;

    if ($quizzes === false) {
        $quizzes = pg_schema_has('custom_form_pages', 'quiz') ? pg_course_quiz_pages() : null;
    }

    $off_site = array(
        'archived' => $exists && ($reads['folders'][$folder_id] || pg_folder_binned($folder_id)),
        'drafts'   => array_keys(array_intersect_key($reads['drafts'], $pages)),
    );

    return pg_course_problems($course, $exists ? (string) get_access_control_type($folder_id) : '', $lessons, array_intersect_key($reads['page_folders'], $pages), $quizzes, $off_site);
}

/**
 * The course folders a product gives access to, itself or a folder above
 * it, in one read for all of them. A course without one still works: access
 * can be given by hand.
 *
 * @param array $folder_ids the courses' folders
 * @return array folder id => true
 */
function pg_course_folders_with_product(array $folder_ids)
{
    $chains = array();
    $all = array();

    foreach ($folder_ids as $folder_id) {
        $chains[(int) $folder_id] = pg_course_folder_ids($folder_id);
        $all = array_merge($all, $chains[(int) $folder_id]);
    }

    if (!$all) {
        return array();
    }

    $granted = array_map('intval', (array) db_values(
        "SELECT DISTINCT products.private_folder FROM products
        WHERE (products.grant_private_access = '1') AND " . pg_course_grant_folder_sql(array_unique($all))));

    return pg_course_folders_granted($chains, $granted);
}

/**
 * The folders whose chain holds a granted folder. Pure.
 *
 * @param array $chains  folder id => itself and the folders above it
 * @param array $granted folder ids products give access to
 * @return array folder id => true
 */
function pg_course_folders_granted(array $chains, array $granted)
{
    $out = array();

    foreach ($chains as $folder_id => $chain) {
        if (array_intersect($chain, $granted)) {
            $out[$folder_id] = true;
        }
    }

    return $out;
}

/**
 * The gray line under a course no product opens, '' for none: a hint, no
 * problem, so the course's state stays as it is. Not said of a folder that
 * closes nothing, whose problem comes first. Pure but for lang().
 *
 * @param bool  $has_product from pg_course_folders_with_product()
 * @param array $problems    pg_course_problems()
 * @return string plain text
 */
function pg_course_no_product_hint($has_product, array $problems)
{
    return ($has_product || array_filter($problems, 'pg_course_problem_blocks')) ? '' : lang('No product opens this folder.');
}

/**
 * Every course with its figures and problems, for the Courses list.
 *
 * @return array rows: the course's columns, folder_name, lessons, learners,
 *               completions, problems, hint (pg_course_no_product_hint())
 */
function pg_course_list()
{
    if (!pg_course_ready()) {
        return array();
    }

    $courses = db_items(
        "SELECT course.id, course.name, course.folder_id, course.classroom_page_id, course.in_order, course.certificate,
            course.updated_at, folder.folder_name
        FROM course
        LEFT JOIN folder ON folder.folder_id = course.folder_id
        ORDER BY course.name ASC, course.id ASC");

    if (!$courses) {
        return array();
    }

    $completions = array();

    foreach ((array) db_items(
        "SELECT course_id, COUNT(*) AS completions
        FROM course_progress
        WHERE kind = '" . PG_COURSE_KIND_COMPLETE . "'
        GROUP BY course_id") as $row) {
        $completions[(int) $row['course_id']] = (int) $row['completions'];
    }

    // Everything a row needs, one query a table for the whole list.
    $lessons_of = pg_course_lessons_of(array_column($courses, 'id'));
    $learners = pg_course_member_counts($courses);
    $reads = pg_course_problem_reads($courses, $lessons_of);
    $with_product = pg_course_folders_with_product(array_column($courses, 'folder_id'));
    $out = array();

    foreach ($courses as $course) {
        $course_id = (int) $course['id'];
        $lessons = $lessons_of[$course_id] ?? array();
        $course['lessons'] = count($lessons);
        $course['learners'] = $learners[$course_id];
        $course['completions'] = $completions[$course_id] ?? 0;
        $course['problems'] = pg_course_read_problems($course, $lessons, $reads);
        $course['hint'] = pg_course_no_product_hint(isset($with_product[(int) $course['folder_id']]), $course['problems']);
        $out[] = $course;
    }

    return $out;
}

/**
 * The SQL condition matching a private access grant (aclfolder_rights 1)
 * on one of the folders: the course folder or a parent of it, the folders
 * check_private_access() walks. Pure; an empty chain matches nothing.
 *
 * @param array $chain pg_course_folder_chain()
 * @return string
 */
function pg_course_member_acl_sql(array $chain)
{
    $ids = array();

    foreach ($chain as $id) {
        if ((int) $id > 0) {
            $ids[] = "'" . (int) $id . "'";
        }
    }

    return $ids ? "((aclfolder_folder IN (" . implode(', ', $ids) . ")) AND (aclfolder_rights = '1'))" : '(1 = 0)';
}

/**
 * The members a course's learners list shows: every member given the
 * folder or a parent of it (private access, an editor's rights left out)
 * and every member with progress in the course, whose access may have
 * ended.
 *
 * @param int $folder_id
 * @param int $course_id
 * @return array user ids
 */
function pg_course_member_ids($folder_id, $course_id)
{
    $ids = array();

    foreach ((array) db_items("SELECT DISTINCT aclfolder_user FROM aclfolder WHERE " . pg_course_member_acl_sql(pg_course_folder_ids($folder_id))) as $row) {
        $ids[(int) $row['aclfolder_user']] = true;
    }

    foreach ((array) db_items("SELECT DISTINCT user_id FROM course_progress WHERE course_id = '" . (int) $course_id . "'") as $row) {
        $ids[(int) $row['user_id']] = true;
    }

    unset($ids[0]);

    return array_keys($ids);
}

/**
 * How many learners each course of a list has: the members
 * pg_course_member_ids() names, counted from two reads for all the courses.
 *
 * @param array $courses course rows (id, folder_id)
 * @return array course id => count
 */
function pg_course_member_counts(array $courses)
{
    $chains = array();
    $folder_ids = array();

    foreach ($courses as $course) {
        $chains[(int) $course['id']] = pg_course_folder_ids($course['folder_id']);
        $folder_ids += array_fill_keys($chains[(int) $course['id']], true);
    }

    if (!$chains) {
        return array();
    }

    // Each pair is read as one short text, not as a row: a site may have
    // hundreds of thousands of them. Grouped by the two columns in the order
    // of their key; a DISTINCT over the text would sort them all.
    $granted = pg_course_member_pairs($folder_ids ? db_values(
        "SELECT CONCAT(aclfolder_folder, ':', aclfolder_user)
        FROM aclfolder
        WHERE " . pg_course_member_acl_sql(array_keys($folder_ids)) . " AND (aclfolder_user > 0)
        GROUP BY aclfolder_user, aclfolder_folder") : array());
    $started = pg_course_member_pairs(db_values(
        "SELECT CONCAT(course_id, ':', user_id)
        FROM course_progress
        WHERE (course_id IN (" . implode(',', array_keys($chains)) . ")) AND (user_id > 0)
        GROUP BY user_id, course_id"));
    $out = array();

    foreach ($chains as $course_id => $chain) {
        $ids = $started[$course_id] ?? array();

        foreach ($chain as $folder_id) {
            $ids += $granted[$folder_id] ?? array();
        }

        $out[$course_id] = count($ids);
    }

    return $out;
}

/**
 * Pairs written "owner:user" as sets of users. Pure.
 *
 * @param array $pairs
 * @return array owner id => (user id => true)
 */
function pg_course_member_pairs($pairs)
{
    $out = array();

    foreach ((array) $pairs as $pair) {
        $out[(int) $pair][(int) substr($pair, strpos($pair, ':') + 1)] = true;
    }

    return $out;
}

/**
 * When each member's access to a course ends: the latest day of the rights
 * on its folder and the folders above. An editor's right and a staff
 * account's have no end. Pure.
 *
 * @param array $rows user_id, user_role, aclfolder_rights, expiration_date
 *                    (null rights: the account holds none)
 * @return array account id => Y-m-d, '' without an end; no entry: no access
 */
function pg_course_access_ends(array $rows)
{
    $ends = array();

    foreach ($rows as $row) {
        $user_id = (int) $row['user_id'];
        $rights = (int) $row['aclfolder_rights'];
        $day = (string) $row['expiration_date'];

        if (((int) $row['user_role'] < 3) || ($rights === 2) || (($rights === 1) && in_array($day, array('', '0000-00-00'), true))) {
            $ends[$user_id] = '';
        } elseif (($rights === 1) && (($ends[$user_id] ?? $day) !== '')) {
            $ends[$user_id] = max($ends[$user_id] ?? $day, $day);
        }
    }

    return $ends;
}

/**
 * pg_course_access_ends() of a course's members, or null when its folder is
 * not private: a right has no say there.
 *
 * @param array $ids       account ids
 * @param int   $folder_id
 * @return array|null
 */
function pg_course_access_ends_of(array $ids, $folder_id)
{
    if (!$ids || (get_access_control_type((int) $folder_id) !== 'private')) {
        return null;
    }

    $rows = db_items(
        "SELECT user.user_id, user.user_role, aclfolder.aclfolder_rights, aclfolder.expiration_date
        FROM user
        LEFT JOIN aclfolder ON (aclfolder.aclfolder_user = user.user_id)
            AND (aclfolder.aclfolder_folder IN (" . implode(', ', array_map('intval', pg_course_folder_ids($folder_id))) . "))
        WHERE user.user_id IN (" . implode(',', array_map('intval', $ids)) . ")");

    return is_array($rows) ? pg_course_access_ends($rows) : null;
}

/**
 * The Access ends on cell of the learners list.
 *
 * @param string|null|false $ends  access_ends of a learner's row
 * @param string            $today Y-m-d
 * @return array pg_list_cell()
 */
function pg_course_access_cell($ends, $today)
{
    if (($ends === false) || ($ends === null) || ($ends === '')) {
        $text = ($ends === null) ? lang('No access') : (($ends === '') ? lang('No end date') : '');

        return pg_list_cell('<span class="pg-text-meta">' . h($text) . '</span>', 'align-middle', array('data-pg-sort-value' => ($ends === '') ? 99999999 : 0));
    }

    // The short date in the pill: the long one is cut off on a phone.
    $html = ($ends < $today)
        ? '<span class="pg-pill pg-tone-rose">' . h(lang(array('string' => 'Ended on {var:1}', 'vars' => array(prepare_form_data_for_output($ends, 'date', false))))) . '</span>'
        : h(get_absolute_time(array('timestamp' => strtotime($ends . ' 12:00:00'), 'type' => 'date', 'format' => 'plain_text', 'timezone_type' => 'site')));

    return pg_list_cell_export(pg_list_cell(
        $html,
        'align-middle',
        array('data-pg-sort-value' => str_replace('-', '', $ends))), 'date', $ends);
}

/**
 * One learner's row from what was read for the list. Pure.
 *
 * @param array $member         user_id, username, email, and the contact's
 *                              first_name, last_name and home_country
 * @param array $progress       done, first_open_at, completed_at, last_at, since
 *                              (the earliest row of any kind)
 * @param int   $first_order_at the first counting order's time, 0 for none
 * @param int   $lesson_count
 * @param array|null $access_ends   pg_course_access_ends_of()
 * @return array user_id, name, email, enrolled (Y-m-d or ''), access_ends
 *               (Y-m-d, '' without an end, null for no access, false when
 *               the folder is not private), done, lessons, last_at, completed_at
 */
function pg_course_learner_row(array $member, array $progress, $first_order_at, $lesson_count, $access_ends = null)
{
    $orders = ((int) $first_order_at > 0) ? array(array('status' => 'complete', 'order_date' => (int) $first_order_at)) : array();
    $first_open_at = (int) ($progress['first_open_at'] ?? 0);
    $last_at = (int) ($progress['last_at'] ?? 0);

    // A buyer's first-open row carries the time of the order
    // (pg_course_record_first_open()), which is no activity of theirs.
    if (($last_at > 0) && ($last_at === $first_open_at) && ($last_at === (int) $first_order_at)) {
        $last_at = 0;
    }

    $name = pg_person_name($member['first_name'] ?? '', $member['last_name'] ?? '', (string) ($member['home_country'] ?? ''));

    return array(
        'user_id'      => (int) $member['user_id'],
        'name'         => ($name !== '') ? $name : (string) ($member['username'] ?? ''),
        'email'        => (string) ($member['email'] ?? ''),
        'enrolled'     => pg_course_enrolment_day($orders, (int) ($progress['since'] ?? $first_open_at)),
        'access_ends'  => is_array($access_ends) ? ($access_ends[(int) $member['user_id']] ?? null) : false,
        'done'         => min((int) $lesson_count, (int) ($progress['done'] ?? 0)),
        'lessons'      => (int) $lesson_count,
        'last_at'      => $last_at,
        'completed_at' => (int) ($progress['completed_at'] ?? 0),
    );
}

/**
 * The SQL sum of a member's done rows of the lessons that count
 * (pg_course_progress_lessons()): a done row of a lesson whose page left the
 * folder is not counted, as the member's own progress does not count it.
 * Pure; with no counted lesson it is 0.
 *
 * @param array $lesson_ids the counted lessons
 * @return string
 */
function pg_course_learner_done_sql(array $lesson_ids)
{
    $ids = array();

    foreach ($lesson_ids as $id) {
        if ((int) $id > 0) {
            $ids[] = "'" . (int) $id . "'";
        }
    }

    return $ids ? "SUM((kind = '" . PG_COURSE_KIND_DONE . "') AND (lesson_id IN (" . implode(', ', $ids) . ")))" : '0';
}

/**
 * Where the accounts' first orders are read from: their site orders by
 * user_id, and the counter sales made to their contacts, as
 * pg_order_given_orders_sql() matches one account's: without those that gave
 * the account nothing.
 *
 * @param string $in       account ids, comma separated integers
 * @param bool   $has_type whether orders.type exists
 * @param string $merged   pg_order_merged_out_sql() of the accounts' contacts
 * @return array rows: account (the column naming the account), join, where
 */
function pg_course_first_orders_sources($in, $has_type, $merged = '')
{
    $site = '(orders.user_id IN (' . $in . '))';

    if (!$has_type) {
        return array(array('account' => 'orders.user_id', 'join' => '', 'where' => $site));
    }

    return array(
        array('account' => 'orders.user_id', 'join' => '', 'where' => $site . " AND NOT (orders.type <=> 'local')"),
        array(
            'account' => 'user.user_id',
            'join'    => 'INNER JOIN user ON user.user_contact = orders.contact_id',
            'where'   => "(orders.type = 'local') AND (orders.contact_id > 0) AND (user.user_id IN (" . $in . '))' . pg_contact_since_sql('orders', null) . $merged,
        ),
    );
}

/**
 * The earliest first order of each account. Pure.
 *
 * @param array $rows user_id, first_at
 * @return array account id => unix time
 */
function pg_course_first_orders_earliest(array $rows)
{
    $first_orders = array();

    foreach ($rows as $row) {
        $user_id = (int) $row['user_id'];
        $first_at = (int) $row['first_at'];

        if (!isset($first_orders[$user_id]) || ($first_at < $first_orders[$user_id])) {
            $first_orders[$user_id] = $first_at;
        }
    }

    return $first_orders;
}

/**
 * The first counting order of each account that opens a folder, directly or
 * through a parent. A line sold on pre-order counts from the day it opened.
 *
 * @param array $ids       account ids
 * @param int   $folder_id
 * @return array account id => unix time
 */
function pg_course_first_orders(array $ids, $folder_id)
{
    if (!$ids || ((int) $folder_id <= 0)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_orders.php');
    $rows = array();
    $in = implode(',', array_map('intval', $ids));
    $merged = pg_order_merged_out_sql((array) db_values("SELECT user_contact FROM user WHERE (user_contact > 0) AND (user_id IN (" . $in . "))"), 'user.user_id');

    foreach (pg_course_first_orders_sources($in, pg_schema_has('orders', 'type'), $merged) as $source) {
        $found = db_items(
            "SELECT " . $source['account'] . " AS user_id, MIN(" . pg_preorder_access_at_sql() . ") AS first_at
            FROM orders
            " . $source['join'] . "
            INNER JOIN order_items ON order_items.order_id = orders.id
            INNER JOIN products ON products.id = order_items.product_id
            WHERE
                " . $source['where'] . "
                AND (orders.status IN ('complete', 'exported'))
                AND (products.grant_private_access = '1')
                AND " . pg_course_grant_folder_sql(pg_course_folder_ids($folder_id)) . pg_order_gave_sql() . pg_order_item_active_sql() . pg_preorder_access_open_sql() . "
            GROUP BY " . $source['account']);

        $rows = array_merge($rows, is_array($found) ? $found : array());
    }

    return pg_course_first_orders_earliest($rows);
}

/**
 * A course's learners.
 *
 * @param array $course a course row
 * @return array rows from pg_course_learner_row()
 */
function pg_course_learners(array $course)
{
    $course_id = (int) $course['id'];
    $folder_id = (int) $course['folder_id'];
    $ids = pg_course_member_ids($folder_id, $course_id);

    if (!$ids) {
        return array();
    }

    $in = implode(',', array_map('intval', $ids));
    $progress = array();
    // The lessons the member side counts: a lesson whose page left the
    // folder is neither one of the total nor one done; a draft one is both.
    $lesson_ids = array_map('intval', array_column(pg_course_progress_lessons($course), 'id'));

    foreach ((array) db_items(
        "SELECT user_id,
            " . pg_course_learner_done_sql($lesson_ids) . " AS done,
            MAX(IF(kind = '" . PG_COURSE_KIND_FIRST_OPEN . "', created_at, 0)) AS first_open_at,
            MAX(IF(kind = '" . PG_COURSE_KIND_COMPLETE . "', created_at, 0)) AS completed_at,
            MAX(created_at) AS last_at,
            MIN(created_at) AS since
        FROM course_progress
        WHERE course_id = '" . $course_id . "'
        GROUP BY user_id") as $row) {
        $progress[(int) $row['user_id']] = $row;
    }

    // The first counting order of each member that opens the folder,
    // directly or through a parent: the enrolment day, read the way
    // pg_course_member_orders() reads it.
    $first_orders = pg_course_first_orders($ids, $folder_id);

    $access_ends = pg_course_access_ends_of($ids, $folder_id);

    $lesson_count = count($lesson_ids);
    $out = array();

    foreach ((array) db_items(
        "SELECT user.user_id, user.user_username AS username, user.user_email AS email,
            contacts.first_name, contacts.last_name, contacts.home_country
        FROM user
        LEFT JOIN contacts ON contacts.id = user.user_contact
        WHERE user.user_id IN (" . $in . ")
        ORDER BY contacts.last_name, contacts.first_name, user.user_username") as $member) {
        $user_id = (int) $member['user_id'];
        $out[] = pg_course_learner_row($member, $progress[$user_id] ?? array(), $first_orders[$user_id] ?? 0, $lesson_count, $access_ends);
    }

    return $out;
}

/**
 * The learners list as CSV rows, a heading row first; the caller writes
 * each cell through csv_cell(). Pure.
 *
 * @param array $rows from pg_course_learners()
 * @return array lists of cell values
 */
function pg_course_learners_csv_rows(array $rows)
{
    $out = array(array(lang('Member'), lang('E-mail'), lang('Enrolled'), lang('Access ends on'), lang('Lessons done'), lang('Lessons'), lang('Last activity'), lang('Completed')));

    foreach ($rows as $row) {
        $out[] = array(
            $row['name'],
            $row['email'],
            $row['enrolled'],
            ($row['access_ends'] === null) ? lang('No access') : (($row['access_ends'] === '') ? lang('No end date') : (string) $row['access_ends']),
            (string) $row['done'],
            (string) $row['lessons'],
            ($row['last_at'] > 0) ? pg_csv_export_time($row['last_at']) : '',
            ($row['completed_at'] > 0) ? date('Y-m-d', $row['completed_at']) : '',
        );
    }

    return $out;
}

/**
 * The stored row each saved lesson keeps. A lesson is its page: a page that
 * is still in the course keeps its row, and with it every member's done row,
 * whichever line of the form it came back in (two lines whose pages were
 * exchanged, or a lesson removed and added again before the save). A stored
 * row whose page is no longer in the course is in no entry. Pure.
 *
 * @param array $old_pages lesson id => page id, as stored
 * @param array $page_ids  the saved lessons' pages
 * @return array page id => lesson id
 */
function pg_course_lesson_rows(array $old_pages, array $page_ids)
{
    return array_intersect_key(array_flip($old_pages), array_flip(array_map('intval', $page_ids)));
}

/**
 * Saves a course and its lessons. A lesson left out is deleted with its done
 * rows; a page that is another course's lesson is refused and names it.
 *
 * @param int   $course_id 0 for a new course
 * @param array $input     pg_course_input() without errors
 * @param int   $user_id   who saves
 * @return array id (the course), errors (list of messages)
 */
function pg_course_save($course_id, array $input, $user_id)
{
    $course_id = (int) $course_id;
    $course = $input['course'];
    $errors = array();

    foreach ($input['lessons'] as $lesson) {
        $taken = pg_course_page_taken($lesson['page_id']);

        if (($taken !== null) && ((int) $taken['id'] !== $course_id)) {
            $errors[] = lang(array('string' => 'The page "{var:1}" is already a lesson of the course "{var:2}".', 'vars' => array(_pg_course_lesson_name($lesson['page_id']), $taken['name'])));
        }
    }

    if ($errors) {
        return array('id' => $course_id, 'errors' => $errors);
    }

    $values = array($course['name'], (string) $course['folder_id'], (string) $course['classroom_page_id'], (string) $course['in_order'], (string) $course['certificate'], (string) time(), (string) (int) $user_id);

    if ($course_id > 0) {
        $values[] = (string) $course_id;
        $ok = db_q("UPDATE course SET name = ?, folder_id = ?, classroom_page_id = ?, in_order = ?, certificate = ?, updated_at = ?, updated_by = ? WHERE id = ?", $values);
    } else {
        $ok = db_q("INSERT INTO course (name, folder_id, classroom_page_id, in_order, certificate, created_at, created_by, updated_at, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            array_merge($values, array($values[5], $values[6])));
        $course_id = $ok ? (int) mysqli_insert_id(db::$con) : 0;
    }

    if (!$ok || ($course_id <= 0)) {
        return array('id' => $course_id, 'errors' => array(lang('The course could not be saved.')));
    }

    // Rows no posted lesson keeps go first: the page key is unique, so a page
    // must be free before a new row is written for it.
    $old_pages = array();

    foreach (pg_course_lessons($course_id) as $old) {
        $old_pages[(int) $old['id']] = (int) $old['page_id'];
    }

    $row_ids = pg_course_lesson_rows($old_pages, array_column($input['lessons'], 'page_id'));

    foreach (array_diff(array_keys($old_pages), $row_ids) as $old_id) {
        pg_course_lesson_delete($old_id);
    }

    foreach ($input['lessons'] as $lesson) {
        $fields = array((string) $lesson['page_id'], (string) $lesson['sort_order'], (string) $lesson['open_days'], (string) $lesson['quiz_page_id'], (string) $lesson['quiz_pass_score']);

        if (isset($row_ids[$lesson['page_id']])) {
            db_q("UPDATE course_lesson SET page_id = ?, sort_order = ?, open_days = ?, quiz_page_id = ?, quiz_pass_score = ? WHERE id = ?", array_merge($fields, array((string) $row_ids[$lesson['page_id']])));
        } else {
            db_q("INSERT INTO course_lesson (page_id, sort_order, open_days, quiz_page_id, quiz_pass_score, course_id) VALUES (?, ?, ?, ?, ?, ?)", array_merge($fields, array((string) $course_id)));
        }
    }

    return array('id' => $course_id, 'errors' => array());
}

/**
 * Deletes a course with its lessons and every member's progress in it.
 *
 * @param int $course_id
 * @return bool
 */
function pg_course_delete($course_id)
{
    $course_id = (string) (int) $course_id;

    return db_q("DELETE FROM course_progress WHERE course_id = ?", array($course_id))
        && db_q("DELETE FROM course_lesson WHERE course_id = ?", array($course_id))
        && db_q("DELETE FROM course WHERE id = ?", array($course_id));
}

/**
 * Resets a member's progress in a course: the lessons done, the first open
 * and the completion, so the certificate's code no longer checks.
 *
 * @param int $course_id
 * @param int $user_id
 * @return bool
 */
function pg_course_reset_progress($course_id, $user_id)
{
    if (((int) $course_id <= 0) || ((int) $user_id <= 0)) {
        return false;
    }

    return (bool) db_q("DELETE FROM course_progress WHERE (course_id = ?) AND (user_id = ?)", array((string) (int) $course_id, (string) (int) $user_id));
}
