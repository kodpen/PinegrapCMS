<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Courses: a course (course) is a private folder a product already opens,
 * its classroom page and its ordered lessons (course_lesson), each a page of
 * that folder. A member's progress is one row per fact (course_progress): a
 * lesson done, the first open of a course given by hand, the completion.
 * Each fact is written once: the table's key holds it and the writers use
 * INSERT IGNORE, so a second press or a race writes nothing.
 *
 * When a lesson is open is one pure rule (pg_course_lesson_state()): its
 * days since the enrolment day, counted at read, and with "Lessons in
 * order" the lesson before it done; a done lesson stays open and an editor
 * always passes. The enrolment day is read from the member's first counting
 * order that opens the folder (directly or through a parent folder, as
 * check_private_access() walks them), or else from the first-open row: no grant
 * row names its order, and none is kept per grant.
 *
 * The certificate's code names the completion (course, member, moment) and
 * carries a signature made with the site's ENCRYPTION_KEY, so nothing more
 * is stored for it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The kinds of a progress row (course_progress.kind). A query names them
// through these, never as bare numbers.
const PG_COURSE_KIND_DONE = 1;
const PG_COURSE_KIND_FIRST_OPEN = 2;
const PG_COURSE_KIND_COMPLETE = 3;

// How many folders the walk up from a course folder reads at most, so a
// broken parent chain cannot keep it going.
const PG_COURSE_FOLDER_DEPTH = 64;

/**
 * Whether the courses tables exist (2026.11.0, step 11.0.234). Files land
 * before the upgrade runs, so every reader asks this first.
 *
 * @return bool
 */
function pg_course_ready()
{
    return pg_schema_has('course') && pg_schema_has('course_lesson') && pg_schema_has('course_progress');
}

/**
 * The number a kind of progress row is stored under
 * (course_progress.kind): done (a lesson), first_open (a course given by
 * hand, opened for the first time), complete (the course). 0 for any other
 * name. Pure.
 *
 * @param string $name
 * @return int
 */
function pg_course_kind($name)
{
    $kinds = array(
        'done'       => PG_COURSE_KIND_DONE,
        'first_open' => PG_COURSE_KIND_FIRST_OPEN,
        'complete'   => PG_COURSE_KIND_COMPLETE,
    );

    return $kinds[(string) $name] ?? 0;
}

/**
 * Whether an order's status makes it count for the enrolment day: a placed
 * order that was not cancelled. Pure.
 *
 * @param string $status orders.status
 * @return bool
 */
function pg_course_order_counts($status)
{
    return in_array((string) $status, array('complete', 'exported'), true);
}

/**
 * The member's enrolment day: the earlier of the first counting order's day
 * among $orders and the first open's day; either alone gives its own day,
 * neither gives ''. A member who opened lessons before buying keeps the
 * timed lessons already open. Pure.
 *
 * @param array $orders        rows with status and order_date (Unix time)
 * @param int   $first_open_at the first open's time, 0 for none
 * @return string Y-m-d or ''
 */
function pg_course_enrolment_day(array $orders, $first_open_at)
{
    $first = pg_course_enrolment_at($orders, $first_open_at);

    return ($first > 0) ? date('Y-m-d', $first) : '';
}

/**
 * The moment pg_course_enrolment_day() is the day of, 0 for none. Pure.
 *
 * @param array $orders        rows with status and order_date (Unix time)
 * @param int   $first_open_at the first open's time, 0 for none
 * @return int
 */
function pg_course_enrolment_at(array $orders, $first_open_at)
{
    $first = 0;

    foreach ($orders as $order) {
        $at = (int) ($order['order_date'] ?? 0);

        if (($at > 0) && pg_course_order_counts($order['status'] ?? '') && (($first === 0) || ($at < $first))) {
            $first = $at;
        }
    }

    $open = (int) $first_open_at;

    if (($open > 0) && (($first === 0) || ($open < $first))) {
        $first = $open;
    }

    return $first;
}

/**
 * Whether a lesson is open for a member, and if not why. Checked in this
 * order: an editor passes; a lesson that is no lesson of the course is not
 * closed; a done lesson stays open; its days since the enrolment day (a
 * member with no day yet counts from today, the day of the first open); with
 * "Lessons in order" the lesson before it done. Days are counted in calendar
 * days (pg_calendar_days_later()), so a daylight saving change moves no
 * lesson. Pure.
 *
 * @param array  $lessons      the course's lessons: id, sort_order, open_days
 * @param int    $lesson_id
 * @param array  $done_ids     the lessons the member has done
 * @param string $enrolment_day Y-m-d, '' for none yet
 * @param bool   $in_order     the course's "Lessons in order"
 * @param string $today        Y-m-d
 * @param bool   $can_edit     whether the member may edit the page
 * @return array open (bool), reason ('', 'days' or 'order'), opens_on (Y-m-d
 *               for days), before_id (the lesson to finish first for order)
 */
function pg_course_lesson_state(array $lessons, $lesson_id, array $done_ids, $enrolment_day, $in_order, $today, $can_edit)
{
    $open = array('open' => true, 'reason' => '', 'opens_on' => '', 'before_id' => 0);
    $lesson_id = (int) $lesson_id;
    $done = array_map('intval', $done_ids);

    if ($can_edit || in_array($lesson_id, $done, true)) {
        return $open;
    }

    usort($lessons, function ($a, $b) {
        return array((int) $a['sort_order'], (int) $a['id']) <=> array((int) $b['sort_order'], (int) $b['id']);
    });

    $before_id = 0;
    $lesson = null;

    foreach ($lessons as $row) {
        if ((int) $row['id'] === $lesson_id) {
            $lesson = $row;
            break;
        }

        $before_id = (int) $row['id'];
    }

    if ($lesson === null) {
        return $open;
    }

    $start = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $enrolment_day) ? (string) $enrolment_day : (string) $today;
    // Noon keeps the day whatever a daylight saving change does to its length.
    $opens_on = date('Y-m-d', pg_calendar_days_later(max(0, (int) $lesson['open_days']), strtotime($start . ' 12:00:00')));

    if ($opens_on > (string) $today) {
        return array('open' => false, 'reason' => 'days', 'opens_on' => $opens_on, 'before_id' => 0);
    }

    if ($in_order && ($before_id > 0) && !in_array($before_id, $done, true)) {
        return array('open' => false, 'reason' => 'order', 'opens_on' => '', 'before_id' => $before_id);
    }

    return $open;
}

/**
 * A progress row, or null for a visitor or a missing id. Pure.
 *
 * @param string $kind      a name of pg_course_kind()
 * @param int    $user_id
 * @param int    $course_id
 * @param int    $lesson_id 0 for a row about the course
 * @param int    $now
 * @return array|null
 */
function _pg_course_row($kind, $user_id, $course_id, $lesson_id, $now)
{
    if (((int) $user_id <= 0) || ((int) $course_id <= 0)) {
        return null;
    }

    return array(
        'user_id'    => (int) $user_id,
        'course_id'  => (int) $course_id,
        'lesson_id'  => (int) $lesson_id,
        'kind'       => pg_course_kind($kind),
        'created_at' => (int) $now,
    );
}

/**
 * The first-open row of a course: only for a signed-in member who has the
 * folder. Pure.
 *
 * @param int  $user_id    0 for a visitor
 * @param int  $course_id
 * @param bool $has_folder
 * @param int  $now
 * @return array|null
 */
function pg_course_first_open_row($user_id, $course_id, $has_folder, $now)
{
    return $has_folder ? _pg_course_row('first_open', $user_id, $course_id, 0, $now) : null;
}

/**
 * The row of a lesson done. Pure.
 *
 * @param int $user_id
 * @param int $course_id
 * @param int $lesson_id
 * @param int $now
 * @return array|null
 */
function pg_course_done_row($user_id, $course_id, $lesson_id, $now)
{
    return ((int) $lesson_id > 0) ? _pg_course_row('done', $user_id, $course_id, $lesson_id, $now) : null;
}

/**
 * The completion row once every lesson of the course is done, or null: a
 * lesson left, the course already complete, or a course without lessons.
 * Pure.
 *
 * @param int   $user_id
 * @param int   $course_id
 * @param array $lesson_ids the course's lessons
 * @param array $done_ids   the lessons the member has done
 * @param bool  $complete   whether the completion row exists
 * @param int   $now
 * @return array|null
 */
function pg_course_completion_row($user_id, $course_id, array $lesson_ids, array $done_ids, $complete, $now)
{
    $lesson_ids = array_map('intval', $lesson_ids);

    if ($complete || !$lesson_ids || array_diff($lesson_ids, array_map('intval', $done_ids))) {
        return null;
    }

    return _pg_course_row('complete', $user_id, $course_id, 0, $now);
}

/**
 * The statement every progress row is written with. The key (user_id,
 * course_id, kind, lesson_id) holds one row per fact, so IGNORE makes a
 * second write a no-op. Pure.
 *
 * @return string
 */
function pg_course_progress_insert_sql()
{
    return "INSERT IGNORE INTO course_progress (user_id, course_id, lesson_id, kind, created_at) VALUES (?, ?, ?, ?, ?)";
}

/**
 * Writes a progress row once.
 *
 * @param array|null $row from the row builders above
 * @return bool whether a new row was written
 */
function pg_course_write_row($row)
{
    if (!is_array($row) || !pg_course_ready()) {
        return false;
    }

    $values = array();

    foreach (array('user_id', 'course_id', 'lesson_id', 'kind', 'created_at') as $column) {
        $values[] = (string) (int) $row[$column];
    }

    if (!db_q(pg_course_progress_insert_sql(), $values)) {
        return false;
    }

    return mysqli_affected_rows(db::$con) === 1;
}

/**
 * A course row.
 *
 * @param int $course_id
 * @return array|null id, name, folder_id, classroom_page_id, in_order, certificate
 */
function pg_course_get($course_id)
{
    if (((int) $course_id <= 0) || !pg_course_ready()) {
        return null;
    }

    $row = db_item("SELECT id, name, folder_id, classroom_page_id, in_order, certificate FROM course WHERE id = '" . (int) $course_id . "'");

    return is_array($row) && $row ? $row : null;
}

/**
 * A course's lessons in their order.
 *
 * @param int $course_id
 * @return array rows: id, course_id, page_id, sort_order, open_days, quiz_page_id, quiz_pass_score
 *               (the score the lesson needs, 0 with no quiz)
 */
function pg_course_lessons($course_id)
{
    if (((int) $course_id <= 0) || !pg_course_ready()) {
        return array();
    }

    $rows = db_items(
        "SELECT id, course_id, page_id, sort_order, open_days, quiz_page_id, quiz_pass_score
        FROM course_lesson
        WHERE course_id = '" . (int) $course_id . "'
        ORDER BY sort_order ASC, id ASC");

    return is_array($rows) ? $rows : array();
}

/**
 * The lessons of several courses, read in one query.
 *
 * @param array $course_ids
 * @return array course id => its rows, as pg_course_lessons() gives them (a
 *               course with no lesson is left out)
 */
function pg_course_lessons_of(array $course_ids)
{
    $course_ids = array_values(array_unique(array_filter(array_map('intval', $course_ids))));

    if (!$course_ids || !pg_course_ready()) {
        return array();
    }

    $out = array();

    foreach ((array) db_items(
        "SELECT id, course_id, page_id, sort_order, open_days, quiz_page_id, quiz_pass_score
        FROM course_lesson
        WHERE course_id IN (" . implode(',', $course_ids) . ")
        ORDER BY sort_order ASC, id ASC") as $row) {
        $out[(int) $row['course_id']][] = $row;
    }

    return $out;
}

/**
 * The lessons that count for a course: those whose page sits right in the
 * course's folder (pg_course_lesson_in_folder()). A lesson whose page left
 * the folder or was deleted gates nothing (Z17): it does not hold back the
 * lesson after it with "Lessons in order", is not listed to the member and
 * does not keep the course from completing. The Courses screen names it.
 * Pure.
 *
 * @param array $lessons      pg_course_lessons()
 * @param array $page_folders page id => its folder id; a missing page has none
 * @param int   $folder_id    the course's folder
 * @return array the counted lessons, in the order given
 */
function pg_course_lessons_counted(array $lessons, array $page_folders, $folder_id)
{
    $out = array();

    foreach ($lessons as $lesson) {
        if (pg_course_lesson_in_folder($page_folders[(int) $lesson['page_id']] ?? 0, $folder_id)) {
            $out[] = $lesson;
        }
    }

    return $out;
}

/**
 * A course's lessons that count for its members (pg_course_lessons_counted()),
 * in their order: what the gate and the press read.
 *
 * @param array $course a course row
 * @return array rows as pg_course_lessons()
 */
function pg_course_member_lessons(array $course)
{
    return array_values(array_filter(pg_course_progress_lessons($course), function ($lesson) {
        return !$lesson['draft'];
    }));
}

/**
 * The lessons a member's progress is counted over, in their order: those that
 * count (pg_course_lessons_counted()) and, marked "draft", those whose page
 * was taken off the site into the drafts and goes back to the course's
 * folder. A draft lesson cannot be opened and holds back no lesson after it,
 * but it is still part of the course: without it every member who had done
 * the others would be given the completion, for good, the day it was off.
 *
 * @param array $course a course row
 * @return array rows as pg_course_lessons(), with draft (bool)
 */
function pg_course_progress_lessons(array $course)
{
    $lessons = pg_course_lessons($course['id'] ?? 0);
    $page_ids = array_unique(array_map('intval', array_column($lessons, 'page_id')));
    $page_folders = array();

    if ($page_ids) {
        $rows = db_items("SELECT page_id, page_folder FROM page WHERE page_id IN (" . implode(',', $page_ids) . ")");

        foreach (is_array($rows) ? $rows : array() as $row) {
            $page_folders[(int) $row['page_id']] = (int) $row['page_folder'];
        }
    }

    return pg_course_lessons_marked($lessons, $page_folders, pg_course_draft_homes($page_folders), $course['folder_id'] ?? 0);
}

/**
 * pg_course_progress_lessons() over what was read. Pure.
 *
 * @param array $lessons      pg_course_lessons()
 * @param array $page_folders page id => its folder id; a missing page has none
 * @param array $draft_homes  pg_course_draft_homes()
 * @param int   $folder_id    the course's folder
 * @return array rows as pg_course_lessons(), with draft (bool)
 */
function pg_course_lessons_marked(array $lessons, array $page_folders, array $draft_homes, $folder_id)
{
    $out = array();

    foreach ($lessons as $lesson) {
        $draft = isset($draft_homes[(int) $lesson['page_id']]);

        if (pg_course_lessons_counted(array($lesson), $draft ? $draft_homes : $page_folders, $folder_id)) {
            $lesson['draft'] = $draft;
            $out[] = $lesson;
        }
    }

    return $out;
}

/**
 * The folder each draft page goes back to when it is put on the site again.
 *
 * @param array $page_folders page id => the folder it sits in now
 * @return array page id => folder id, the pages in the drafts folder only
 */
function pg_course_draft_homes(array $page_folders)
{
    // Asked once for all the pages: while a site has no drafts folder, each
    // question is a query.
    $draft_folder = ($page_folders && function_exists('pg_page_draft_folder_id')) ? (int) pg_page_draft_folder_id() : 0;

    if ($draft_folder <= 0) {
        return array();
    }

    $drafts = array();

    foreach ($page_folders as $page_id => $folder_id) {
        if ((int) $folder_id === $draft_folder) {
            $drafts[(int) $page_id] = 0;
        }
    }

    if (!$drafts) {
        return array();
    }

    foreach ((array) db_items("SELECT page_id, folder_id FROM page_drafts WHERE page_id IN (" . implode(',', array_keys($drafts)) . ")") as $row) {
        $drafts[(int) $row['page_id']] = (int) $row['folder_id'];
    }

    return $drafts;
}

/**
 * The lesson a page is, with its course, or null for a page that is no
 * lesson.
 *
 * @param int $page_id
 * @return array|null the lesson's columns and course (the course row)
 */
function pg_course_lesson_for_page($page_id)
{
    if (((int) $page_id <= 0) || !pg_course_ready()) {
        return null;
    }

    $lesson = db_item(
        "SELECT id, course_id, page_id, sort_order, open_days, quiz_page_id, quiz_pass_score
        FROM course_lesson
        WHERE page_id = '" . (int) $page_id . "'
        ORDER BY id ASC
        LIMIT 1");

    if (!is_array($lesson) || !$lesson) {
        return null;
    }

    $course = pg_course_get($lesson['course_id']);

    if ($course === null) {
        return null;
    }

    $lesson['course'] = $course;

    return $lesson;
}

/**
 * What a page is to the courses, in one query: its lesson and the course
 * whose classroom page it is (the first one made, as pg_course_for_page()).
 *
 * @param int $page_id
 * @return array lesson (as pg_course_lesson_for_page(), or null) and
 *               classroom (id and folder_id of the course, or null)
 */
function pg_course_page_roles($page_id)
{
    $page_id = (int) $page_id;
    $row = db_item(
        "SELECT course_lesson.id, course_lesson.course_id, course_lesson.page_id, course_lesson.sort_order, course_lesson.open_days,
            course_lesson.quiz_page_id, course_lesson.quiz_pass_score,
            course.id AS classroom_course_id, course.folder_id AS classroom_folder_id
        FROM (SELECT 1 AS one) AS one_row
        LEFT JOIN course_lesson ON course_lesson.page_id = '" . $page_id . "'
        LEFT JOIN course ON course.id = (SELECT MIN(id) FROM course WHERE classroom_page_id = '" . $page_id . "')
        LIMIT 1");

    $roles = array('lesson' => null, 'classroom' => null);

    if (!is_array($row) || !$row) {
        return $roles;
    }

    if ((int) $row['classroom_course_id'] > 0) {
        $roles['classroom'] = array('id' => (int) $row['classroom_course_id'], 'folder_id' => (int) $row['classroom_folder_id']);
    }

    $course = ((int) $row['id'] > 0) ? pg_course_get($row['course_id']) : null;

    if ($course !== null) {
        unset($row['classroom_course_id'], $row['classroom_folder_id']);
        $row['course'] = $course;
        $roles['lesson'] = $row;
    }

    return $roles;
}

/**
 * The part a page plays for the member the gate lets in, or null for none:
 * a lesson or a classroom page counts only in its course's folder. The
 * script fills a page that is a lesson from the lesson's course, so such a
 * page is the classroom of that course only. Pure.
 *
 * @param array|null $lesson    pg_course_page_roles()'s lesson
 * @param array|null $classroom pg_course_page_roles()'s classroom
 * @param int        $folder_id the page's folder
 * @return array|null lesson (bool), classroom (bool)
 */
function pg_course_page_part_of($lesson, $classroom, $folder_id)
{
    $is_lesson = is_array($lesson) && pg_course_lesson_in_folder($folder_id, $lesson['course']['folder_id']);
    $is_classroom = is_array($classroom) && pg_course_lesson_in_folder($folder_id, $classroom['folder_id'])
        && (!is_array($lesson) || ((int) $lesson['course']['id'] === (int) $classroom['id']));

    return ($is_lesson || $is_classroom) ? array('lesson' => $is_lesson, 'classroom' => $is_classroom) : null;
}

/**
 * The part of the page being drawn, kept by the gate once it let the member
 * in and read where the page leaves (get_page.php).
 *
 * @param int        $page_id
 * @param array|null $part    pg_course_page_part_of() to keep it
 * @return array|null null for a page that is no part of a course, and for
 *                    anyone the gate did not let in
 */
function pg_course_page_part($page_id, $part = null)
{
    static $parts = array();

    if ($part !== null) {
        $parts[(int) $page_id] = $part;
    }

    return $parts[(int) $page_id] ?? null;
}

/**
 * A member's progress rows of a course.
 *
 * @param int $user_id
 * @param int $course_id
 * @return array done_ids, first_open_at (0 for none), completed_at (0 for none),
 *               since (the member's earliest row of any kind, 0 for none)
 */
function pg_course_member_progress($user_id, $course_id)
{
    $out = array('done_ids' => array(), 'first_open_at' => 0, 'completed_at' => 0, 'since' => 0);

    if (((int) $user_id <= 0) || ((int) $course_id <= 0) || !pg_course_ready()) {
        return $out;
    }

    $rows = db_items(
        "SELECT lesson_id, kind, created_at
        FROM course_progress
        WHERE (user_id = '" . (int) $user_id . "') AND (course_id = '" . (int) $course_id . "')");

    foreach (is_array($rows) ? $rows : array() as $row) {
        $kind = (int) $row['kind'];
        $at = (int) $row['created_at'];

        if (($at > 0) && (($out['since'] === 0) || ($at < $out['since']))) {
            $out['since'] = $at;
        }

        if ($kind === PG_COURSE_KIND_DONE) {
            $out['done_ids'][] = (int) $row['lesson_id'];
        } elseif ($kind === PG_COURSE_KIND_FIRST_OPEN) {
            $out['first_open_at'] = (int) $row['created_at'];
        } elseif ($kind === PG_COURSE_KIND_COMPLETE) {
            $out['completed_at'] = (int) $row['created_at'];
        }
    }

    return $out;
}

/**
 * A folder and its parents, nearest first: the folders whose private access
 * grant opens it, as check_private_access() walks them. The walk stops at
 * the root, at a parent that names no folder, at a loop in a broken parent
 * chain and after PG_COURSE_FOLDER_DEPTH folders. Pure.
 *
 * @param array $parents   folder_id => folder_parent
 * @param int   $folder_id
 * @return array folder ids (int)
 */
function pg_course_folder_chain(array $parents, $folder_id)
{
    $chain = array();
    $current = (int) $folder_id;

    while (($current > 0) && isset($parents[$current]) && !in_array($current, $chain, true) && (count($chain) < PG_COURSE_FOLDER_DEPTH)) {
        $chain[] = $current;
        $current = (int) $parents[$current];
    }

    return $chain;
}

/**
 * The SQL condition matching a product whose private access grant opens one
 * of the folders: the course folder or a parent of it. Pure; an empty chain
 * matches nothing.
 *
 * @param array $chain pg_course_folder_chain()
 * @return string
 */
function pg_course_grant_folder_sql(array $chain)
{
    $ids = array();

    foreach ($chain as $id) {
        if ((int) $id > 0) {
            $ids[] = "'" . (int) $id . "'";
        }
    }

    return $ids ? '(products.private_folder IN (' . implode(', ', $ids) . '))' : '(1 = 0)';
}

/**
 * pg_course_folder_chain() over the site's folders, the tree read once per
 * request.
 *
 * @param int $folder_id
 * @return array folder ids (int)
 */
function pg_course_folder_ids($folder_id)
{
    static $parents = null;

    if ((int) $folder_id <= 0) {
        return array();
    }

    if ($parents === null) {
        $parents = array();

        foreach ((array) db_items("SELECT folder_id, folder_parent FROM folder") as $row) {
            $parents[(int) $row['folder_id']] = (int) $row['folder_parent'];
        }
    }

    return pg_course_folder_chain($parents, $folder_id);
}

/**
 * The orders the member was given (pg_order_given_orders_sql()) with a line that opens
 * a folder, directly or through a parent: their status and date, for
 * pg_course_enrolment_day().
 *
 * @param int $user_id
 * @param int $folder_id
 * @return array rows: status, order_date (for a line sold on pre-order the
 *               day it opened; none while it waits)
 */
function pg_course_member_orders($user_id, $folder_id)
{
    if (((int) $user_id <= 0) || ((int) $folder_id <= 0)) {
        return array();
    }

    $rows = db_items(
        "SELECT DISTINCT orders.id, orders.status, " . pg_preorder_access_at_sql() . " AS order_date
        FROM orders
        INNER JOIN order_items ON order_items.order_id = orders.id
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            " . pg_order_given_orders_sql($user_id) . "
            AND (products.grant_private_access = '1')
            AND " . pg_course_grant_folder_sql(pg_course_folder_ids($folder_id)) . pg_order_item_active_sql() . pg_preorder_access_open_sql() . "
        ORDER BY order_date ASC");

    return is_array($rows) ? $rows : array();
}

/**
 * The moment a member's enrolment in a course counts from, 0 for none: the
 * earlier of the first counting order and the member's earliest progress row.
 * The orders are read through their products as they are now, so an order
 * whose product no longer opens the folder, or was deleted, is not found; the
 * progress row then still holds the day.
 *
 * @param int   $user_id
 * @param array $course   a course row
 * @param array $progress pg_course_member_progress()
 * @return int
 */
function pg_course_member_enrolment_at($user_id, array $course, array $progress)
{
    return pg_course_enrolment_at(pg_course_member_orders($user_id, $course['folder_id'] ?? 0), $progress['since'] ?? 0);
}

/**
 * A member's enrolment day of a course.
 *
 * @param int   $user_id
 * @param array $course   a course row
 * @param array $progress pg_course_member_progress()
 * @return string Y-m-d or ''
 */
function pg_course_member_enrolment_day($user_id, array $course, array $progress)
{
    $at = pg_course_member_enrolment_at($user_id, $course, $progress);

    return ($at > 0) ? date('Y-m-d', $at) : '';
}

/**
 * Keeps the first open of a course: written once, never for a visitor or a
 * member without the folder. A member who bought the course gets it with the
 * moment their days already count from, so the day stays when the course is
 * later sold through another product.
 *
 * @param int  $user_id
 * @param int  $course_id
 * @param bool $has_folder
 * @param int  $enrolment_at pg_course_member_enrolment_at(), 0 for now
 * @return bool whether the row was written now
 */
function pg_course_record_first_open($user_id, $course_id, $has_folder, $enrolment_at = 0)
{
    return pg_course_write_row(pg_course_first_open_row($user_id, $course_id, $has_folder, ((int) $enrolment_at > 0) ? (int) $enrolment_at : time()));
}

/**
 * Marks a lesson done for a member, once, and completes the course when it
 * was the last lesson left. A completion row is never rewritten, not even
 * when lessons are added later: the certificate's day and code hang on it. The caller has checked the folder access, that
 * the lesson is open and, for a quiz lesson, the score. A new completion
 * is announced as course.completed for webhooks and flows.
 *
 * @param int $user_id
 * @param int $course_id
 * @param int $lesson_id
 * @return array done (a new done row), completed (a new completion row)
 */
function pg_course_mark_done($user_id, $course_id, $lesson_id)
{
    $now = time();
    $out = array('done' => pg_course_write_row(pg_course_done_row($user_id, $course_id, $lesson_id, $now)), 'completed' => false);
    $course = pg_course_get($course_id);

    if ($course !== null) {
        $out['completed'] = pg_course_complete($user_id, $course, pg_course_member_progress($user_id, $course_id), $now);
    }

    return $out;
}

/**
 * Writes a member's completion row once every lesson that counts
 * (pg_course_progress_lessons()) is done, and announces it as
 * course.completed. Called after a press, and by the member's view for a
 * member whose last lesson left was removed or left the folder, which no
 * press can complete any more.
 *
 * @param int   $user_id
 * @param array $course   a course row
 * @param array $progress pg_course_member_progress() read after the last write
 * @param int   $now
 * @return bool whether the completion row was written now
 */
function pg_course_complete($user_id, array $course, array $progress, $now)
{
    $course_id = (int) $course['id'];
    $lesson_ids = array_map('intval', array_column(pg_course_progress_lessons($course), 'id'));
    $completed = pg_course_write_row(pg_course_completion_row($user_id, $course_id, $lesson_ids, $progress['done_ids'], $progress['completed_at'] > 0, $now));

    // Announced only by the write that made the completion row, so a
    // second press or a race announces nothing.
    if ($completed && function_exists('pg_announce')) {
        $contact_id = (int) db_value("SELECT user_contact FROM user WHERE user_id = '" . (int) $user_id . "'");

        pg_announce('course.completed', array(
            'id'           => $course_id,
            'name'         => (string) $course['name'],
            'user_id'      => (int) $user_id,
            'contact_id'   => ($contact_id > 0) ? $contact_id : null,
            'completed_at' => gmdate('Y-m-d\TH:i:s\Z', $now),
        ));
    }

    return $completed;
}

/**
 * The course a page is already a lesson of, for the writer that adds a
 * lesson: a page is a lesson of one course only (course_lesson.idx_page),
 * so the gate has one classroom to send a closed lesson to.
 *
 * @param int $page_id
 * @return array|null the course row, or null when the page is free
 */
function pg_course_page_taken($page_id)
{
    $lesson = pg_course_lesson_for_page($page_id);

    return ($lesson === null) ? null : $lesson['course'];
}

/**
 * Deletes a lesson with its done rows. Used when the lesson is removed, its
 * page is deleted or the page leaves the course's folder. A completion row
 * already written stays.
 *
 * @param int $lesson_id
 * @return bool
 */
function pg_course_lesson_delete($lesson_id)
{
    $lesson_id = (int) $lesson_id;

    if (($lesson_id <= 0) || !pg_course_ready()) {
        return false;
    }

    if (!db_q("DELETE FROM course_progress WHERE (lesson_id = ?) AND (kind = ?)", array((string) $lesson_id, (string) PG_COURSE_KIND_DONE))) {
        return false;
    }

    return (bool) db_q("DELETE FROM course_lesson WHERE id = ?", array((string) $lesson_id));
}

/**
 * Removes every progress row of an account that is being deleted: its
 * lessons done, its first opens and its completions. Called by
 * pg_user_delete(): a new account given the same id must not inherit them,
 * and the Courses screen must not count a deleted member.
 *
 * @param int $user_id
 * @return bool
 */
function pg_course_forget_user($user_id)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || !pg_course_ready()) {
        return false;
    }

    return (bool) db_q("DELETE FROM course_progress WHERE user_id = ?", array((string) $user_id));
}

/**
 * Base 36 of a positive whole number, in capitals. Pure.
 *
 * @param int $number
 * @return string
 */
function _pg_course_base36($number)
{
    return strtoupper(base_convert((string) max(0, (int) $number), 10, 36));
}

/**
 * The signature of a certificate's three parts, 12 capital hex characters.
 * Pure.
 *
 * @param string $body course-member-moment, base 36
 * @param string $key
 * @return string
 */
function _pg_course_certificate_signature($body, $key)
{
    return strtoupper(substr(hash_hmac('sha256', 'course-certificate:' . $body, (string) $key), 0, 12));
}

/**
 * A certificate's code: the course, the member and the moment of completion
 * in base 36, then a signature made with the site's key. Pure.
 *
 * @param int    $user_id
 * @param int    $course_id
 * @param int    $completed_at
 * @param string $key the site's ENCRYPTION_KEY
 * @return string '' without a key or an id
 */
function pg_course_certificate_code($user_id, $course_id, $completed_at, $key)
{
    if (((string) $key === '') || ((int) $user_id <= 0) || ((int) $course_id <= 0) || ((int) $completed_at <= 0)) {
        return '';
    }

    $body = _pg_course_base36($course_id) . '-' . _pg_course_base36($user_id) . '-' . _pg_course_base36($completed_at);

    return $body . '-' . _pg_course_certificate_signature($body, $key);
}

/**
 * Reads a code back, typed in any letter case; null when it is no code or
 * any part was changed. The caller still checks that the completion row
 * exists. Pure.
 *
 * @param string $code
 * @param string $key the site's ENCRYPTION_KEY
 * @return array|null user_id, course_id, completed_at
 */
function pg_course_certificate_parse($code, $key)
{
    $code = strtoupper(trim((string) $code));

    if (((string) $key === '') || !preg_match('/^([0-9A-Z]{1,13})-([0-9A-Z]{1,13})-([0-9A-Z]{1,13})-([0-9A-F]{12})$/', $code, $parts)) {
        return null;
    }

    $body = $parts[1] . '-' . $parts[2] . '-' . $parts[3];

    if (!hash_equals(_pg_course_certificate_signature($body, $key), $parts[4])) {
        return null;
    }

    $out = array(
        'user_id'      => (int) base_convert(strtolower($parts[2]), 36, 10),
        'course_id'    => (int) base_convert(strtolower($parts[1]), 36, 10),
        'completed_at' => (int) base_convert(strtolower($parts[3]), 36, 10),
    );

    return (($out['user_id'] > 0) && ($out['course_id'] > 0) && ($out['completed_at'] > 0)) ? $out : null;
}

/**
 * The settings text of the "Courses" switch (Site Settings, Features): '1'
 * on, missing off, so every site and a new install start off.
 */
define('PG_COURSE_SWITCH', 'courses');

/**
 * Whether the "Courses" switch is on.
 *
 * @return bool
 */
function pg_course_switch_on()
{
    if (!function_exists('pg_config_text')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');
    }

    return pg_config_text(PG_COURSE_SWITCH) === '1';
}

/**
 * Saves the "Courses" switch: '1' on, the row removed when off.
 *
 * @param bool $on
 * @return bool
 */
function pg_course_switch_save($on)
{
    if (!function_exists('pg_config_text_save')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');
    }

    return (bool) pg_config_text_save(PG_COURSE_SWITCH, $on ? '1' : '');
}

/**
 * Whether a lesson's page still counts for its course: it sits right in the
 * course's folder. A page that left the folder gates nothing (Z17). Pure.
 *
 * @param int $page_folder_id   the page's folder, 0 for a page that is gone
 * @param int $course_folder_id
 * @return bool
 */
function pg_course_lesson_in_folder($page_folder_id, $course_folder_id)
{
    return ((int) $course_folder_id > 0) && ((int) $page_folder_id === (int) $course_folder_id);
}

/**
 * The gate's answer for a page a signed-in member may already see: whether
 * the lesson it is stays closed, why, and where the member is sent. Only a
 * lesson of a private folder is ever closed: a lesson in a public folder
 * is a free preview. A classroom page is never sent to itself (0: the
 * caller answers in place). Pure.
 *
 * @param bool       $switch_on     the "Courses" switch
 * @param string     $access_type   the page folder's access control type
 * @param array|null $lesson        pg_course_lesson_for_page(), null for no lesson
 * @param array      $lessons       the course's lessons
 * @param array      $done_ids      the lessons the member has done
 * @param string     $enrolment_day Y-m-d, '' for none yet
 * @param string     $today         Y-m-d
 * @param bool       $can_edit      whether the member may edit the page
 * @return array closed (bool), reason, opens_on, before_id (as
 *               pg_course_lesson_state()), classroom_page_id
 */
function pg_course_gate_answer($switch_on, $access_type, $lesson, array $lessons, array $done_ids, $enrolment_day, $today, $can_edit)
{
    $pass = array('closed' => false, 'reason' => '', 'opens_on' => '', 'before_id' => 0, 'classroom_page_id' => 0);

    if (!$switch_on || ((string) $access_type !== 'private') || !is_array($lesson) || !isset($lesson['course']) || !is_array($lesson['course'])) {
        return $pass;
    }

    $course = $lesson['course'];
    $state = pg_course_lesson_state($lessons, $lesson['id'] ?? 0, $done_ids, $enrolment_day, !empty($course['in_order']), $today, $can_edit);

    if ($state['open']) {
        return $pass;
    }

    $classroom = (int) ($course['classroom_page_id'] ?? 0);

    if ($classroom === (int) ($lesson['page_id'] ?? 0)) {
        $classroom = 0;
    }

    return array(
        'closed'            => true,
        'reason'            => $state['reason'],
        'opens_on'          => $state['opens_on'],
        'before_id'         => (int) $state['before_id'],
        'classroom_page_id' => max(0, $classroom),
    );
}

/**
 * The notice a closed lesson gives, plain text. It is read on the
 * classroom page, where every lesson is listed, so it names the lesson:
 * the closed lesson and the day it opens, or the lesson to finish first
 * and the lesson it opens. Pure but for lang().
 *
 * @param array  $answer      pg_course_gate_answer() of a closed lesson
 * @param string $name        the closed lesson's name
 * @param string $before_name the lesson to finish first, '' for unknown
 * @param string $day         the day it opens, as the site writes a date
 * @return string
 */
function pg_course_gate_notice_text(array $answer, $name, $before_name, $day)
{
    $name = trim((string) $name);
    $before_name = trim((string) $before_name);

    if ($answer['reason'] === 'days') {
        return lang(array('string' => '"{var:1}" opens on {var:2}.', 'vars' => array($name, (string) $day)));
    }

    if ($before_name === '') {
        return lang(array('string' => '"{var:1}" opens when the lesson before it is done.', 'vars' => $name));
    }

    return lang(array('string' => 'Finish "{var:1}" to open "{var:2}".', 'vars' => array($before_name, $name)));
}

/**
 * A lesson's name: its page's title, else its page name.
 *
 * @param int $page_id
 * @return string
 */
function _pg_course_lesson_name($page_id)
{
    $page = db_item("SELECT page_name, page_title FROM page WHERE page_id = '" . (int) $page_id . "'");

    if (!is_array($page) || !$page) {
        return '';
    }

    $title = trim((string) $page['page_title']);

    return ($title !== '') ? $title : pg_row_own_name((string) $page['page_name'], $page_id);
}

/**
 * Where a member sent back from a closed lesson goes on: the page of the
 * lesson to finish first when it is open for them, else the page of their
 * first open lesson not done. A lesson that waits for its day has neither.
 * Pure.
 *
 * @param array  $answer        pg_course_gate_answer() of a closed lesson
 * @param array  $lessons       the course's lessons, in their order
 * @param array  $done_ids      the lessons the member has done
 * @param string $enrolment_day Y-m-d, '' for none yet
 * @param bool   $in_order      the course's "Lessons in order"
 * @param string $today         Y-m-d
 * @return array before (page id, 0 for no link), next (page id, 0 for none)
 */
function pg_course_gate_way_on(array $answer, array $lessons, array $done_ids, $enrolment_day, $in_order, $today)
{
    $way = array('before' => 0, 'next' => 0);

    if ($answer['reason'] !== 'order') {
        return $way;
    }

    $done = array_map('intval', $done_ids);

    foreach ($lessons as $row) {
        if (in_array((int) $row['id'], $done, true)
            || !pg_course_lesson_state($lessons, $row['id'], $done, $enrolment_day, $in_order, $today, false)['open']) {
            continue;
        }

        if ((int) $row['id'] === (int) $answer['before_id']) {
            return array('before' => (int) $row['page_id'], 'next' => 0);
        }

        if ($way['next'] === 0) {
            $way['next'] = (int) $row['page_id'];
        }
    }

    return $way;
}

/**
 * The notice of pg_course_gate_notice_text() as HTML: the lesson to finish
 * first is a link to its page; without one, "Continue" leads to the member's
 * first open lesson. Pure but for lang().
 *
 * @param array  $answer      pg_course_gate_answer() of a closed lesson
 * @param string $name        the closed lesson's name
 * @param string $before_name the lesson to finish first, '' for unknown
 * @param string $day         the day it opens, as the site writes a date
 * @param string $before_url  the address of the lesson to finish first, '' for no link
 * @param string $next_url    the address "Continue" leads to, '' for none
 * @return string
 */
function pg_course_gate_notice_html(array $answer, $name, $before_name, $day, $before_url, $next_url)
{
    $before_name = trim((string) $before_name);

    if (((string) $before_url !== '') && ($before_name !== '')) {
        // The sentence is escaped with a mark in the name's place, so a
        // translation may put the name anywhere.
        $mark = 'pg' . md5($name . "\n" . $before_name);
        $html = h(pg_course_gate_notice_text($answer, $name, $mark, $day));

        return str_replace($mark, '<a href="' . h($before_url) . '">' . h($before_name) . '</a>', $html);
    }

    $html = h(pg_course_gate_notice_text($answer, $name, $before_name, $day));

    return ((string) $next_url !== '') ? $html . ' <a href="' . h($next_url) . '">' . h(lang('Continue')) . '</a>' : $html;
}

/**
 * The notice a closed lesson gives, as HTML, with the names, the addresses
 * and the day read.
 *
 * @param array $answer  pg_course_gate_answer() of a closed lesson
 * @param array $lesson  pg_course_page_roles()'s lesson
 * @param array $lessons the course's lessons
 * @param array $way     pg_course_gate_way_on()
 * @return string
 */
function pg_course_gate_notice(array $answer, array $lesson, array $lessons, array $way)
{
    $day = '';
    $before_name = '';

    if ($answer['reason'] === 'days') {
        $day = get_absolute_time(array(
            'timestamp'     => strtotime($answer['opens_on'] . ' 12:00:00'),
            'type'          => 'date',
            'format'        => 'plain_text',
            'size'          => 'long',
            'timezone_type' => 'site',
        ));
    } else {
        foreach ($lessons as $row) {
            if ((int) $row['id'] === (int) $answer['before_id']) {
                $before_name = _pg_course_lesson_name($row['page_id']);
                break;
            }
        }
    }

    return pg_course_gate_notice_html(
        $answer,
        _pg_course_lesson_name($lesson['page_id']),
        $before_name,
        $day,
        ($way['before'] > 0) ? _pg_course_page_path($way['before']) : '',
        ($way['next'] > 0) ? _pg_course_page_path($way['next']) : ''
    );
}

/**
 * pg_course_notice_box() of a plain text. Pure.
 *
 * @param string $text plain text
 * @return string
 */
function pg_course_notice_html($text)
{
    return pg_course_notice_box(h(trim((string) $text)));
}

/**
 * The notice's markup on the classroom page, '' for nothing to say. Its look
 * is its own, scoped by its class, so it reads on a theme without Bootstrap;
 * a site in dark mode (data-bs-theme on <html> or <body>) gets the dark
 * tones. Pure.
 *
 * @param string $html the sentence as escaped HTML
 * @return string
 */
function pg_course_notice_box($html)
{
    if ((string) $html === '') {
        return '';
    }

    $css = '.pg-course-notice{box-sizing:border-box;margin:0;padding:.75rem 1rem;background:#e8f1fb;color:#0a3a63;border-bottom:1px solid #b9d3ee;font-family:inherit;font-size:1rem;line-height:1.5;text-align:center}'
        . '.pg-course-notice a{color:inherit;font-weight:600;text-decoration:underline}'
        . '[data-bs-theme="dark"] .pg-course-notice,.pg-course-notice[data-bs-theme="dark"]{background:#132a40;color:#d6e8fa;border-bottom-color:#2b4c6d}';

    return '<style>' . pg_style_tag_css($css) . '</style>'
        . '<div class="pg-course-notice" role="status">' . $html . '</div>';
}

/**
 * Puts the notice right after the page's <body> tag, or first in a page
 * without one. Pure.
 *
 * @param string $content the page
 * @param string $html    pg_course_notice_html()
 * @return string
 */
function pg_course_notice_insert($content, $html)
{
    $content = (string) $content;

    if ((string) $html === '') {
        return $content;
    }

    if (preg_match('/<body\b[^>]*>/i', $content, $match, PREG_OFFSET_CAPTURE)) {
        $at = $match[0][1] + strlen($match[0][0]);

        return substr($content, 0, $at) . $html . substr($content, $at);
    }

    return $html . $content;
}

/**
 * The address of a page for a redirect, in the language being drawn. A page
 * that is off the site (a draft, or in the Recycle Bin) has none: a member
 * sent there would read a refusal instead of the notice.
 *
 * @param int $page_id
 * @return string a path from PATH, '' for no page
 */
function _pg_course_page_path($page_id)
{
    $page = db_item("SELECT page_name, page_folder FROM page WHERE page_id = '" . (int) $page_id . "'");
    $name = is_array($page) ? (string) ($page['page_name'] ?? '') : '';

    if (($name === '') || (function_exists('pg_page_off_site_folder_ids') && in_array((int) $page['page_folder'], pg_page_off_site_folder_ids(), true))) {
        return '';
    }

    $path = PATH . encode_url_path($name);

    if (function_exists('pg_tr_active') && pg_tr_active()) {
        pg_tr_load();
        $path = html_entity_decode(pg_tr_rewrite_url($path, pg_tr_prefix(pg_tr_language()), true), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    return $path;
}

/**
 * The gate in the page's access path (get_page.php, after the access
 * switch has let the member in): a closed lesson sends the member to its
 * course's classroom page with a notice that names the day it opens or the
 * lesson to finish first; without a classroom page it answers 403 with the
 * notice. The member's first-open row, the day their days count from, is
 * written here, and the part of a page they may see is kept for
 * pg_course_page_part().
 *
 * @param int    $page_id
 * @param int    $folder_id
 * @param string $access_type the folder's access control type
 * @return void
 */
function pg_course_gate($page_id, $folder_id, $access_type)
{
    if (((string) $access_type !== 'private') || !USER_LOGGED_IN || !pg_course_ready() || !pg_course_switch_on()) {
        return;
    }

    $roles = pg_course_page_roles($page_id);
    $lesson = $roles['lesson'];
    $part = pg_course_page_part_of($lesson, $roles['classroom'], $folder_id);

    // A page that is no part of a course; and a lesson whose page left the
    // course's folder gates nothing, the Courses screen names it.
    if ($part === null) {
        return;
    }

    if (!$part['lesson']) {
        pg_course_page_part($page_id, $part);

        return;
    }

    $course = $lesson['course'];
    $user_id = (int) USER_ID;
    $can_edit = (bool) check_edit_access($folder_id);
    $progress = pg_course_member_progress($user_id, $course['id']);
    $enrolment_at = pg_course_member_enrolment_at($user_id, $course, $progress);
    $enrolment_day = ($enrolment_at > 0) ? date('Y-m-d', $enrolment_at) : '';

    // The first open keeps the day the member's days count from: the day of
    // their order, or today for a member given the folder by hand.
    if (!$can_edit && ($progress['first_open_at'] === 0) && pg_course_record_first_open($user_id, $course['id'], true, $enrolment_at)
        && ($enrolment_day === '')) {
        $enrolment_day = date('Y-m-d');
    }

    $lessons = pg_course_member_lessons($course);
    $answer = pg_course_gate_answer(true, $access_type, $lesson, $lessons, $progress['done_ids'], $enrolment_day, date('Y-m-d'), $can_edit);

    if (!$answer['closed']) {
        pg_course_page_part($page_id, $part);

        return;
    }

    $way = pg_course_gate_way_on($answer, $lessons, $progress['done_ids'], $enrolment_day, !empty($course['in_order']), date('Y-m-d'));
    $notice = pg_course_gate_notice($answer, $lesson, $lessons, $way);
    $path = ($answer['classroom_page_id'] > 0) ? _pg_course_page_path($answer['classroom_page_id']) : '';

    if ($path === '') {
        output_error($notice, 403);
    }

    $_SESSION['software']['course_notice'] = array('page_id' => (int) $answer['classroom_page_id'], 'html' => $notice);

    header('Location: ' . URL_SCHEME . HOSTNAME . $path);
    exit();
}

/**
 * The classroom page with the notice a closed lesson left for it: taken
 * once, on that page only. The page is then drawn for this member alone.
 * get_page.php calls this for every page it draws, so the sentence a site
 * form sent again leaves for its confirmation (form_sent_once.php), said once
 * in the same strip, is put in here too.
 *
 * @param string $content the page
 * @param int    $page_id the page being drawn
 * @return string
 */
function pg_course_notice_inject($content, $page_id)
{
    if (isset($_SESSION['software']['form_sent_again'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_sent_once.php');
        $content = pg_form_sent_again_notice_inject($content);
    }

    $notice = $_SESSION['software']['course_notice'] ?? null;

    if (!is_array($notice) || ((int) ($notice['page_id'] ?? 0) !== (int) $page_id)) {
        return $content;
    }

    unset($_SESSION['software']['course_notice']);

    if (function_exists('pg_page_cache_personal')) {
        pg_page_cache_personal('course_notice');
    }

    return pg_course_notice_insert($content, pg_course_notice_box($notice['html'] ?? ''));
}
